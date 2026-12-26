"""The realm's two rule switches over HTTP (Maintenance task 156, issue #42; docs/MAINT156-20261226.md).

Two settings in Game Settings change rules the game used to fix: nointerest turns the bank's interest off (savings and debt
both stay as they are), and resurrectionfavor sets the favor Ramius takes for a resurrection (100 until changed). These
tests take the player's path: they sign in through the home page's form, press the game's own links and submit the pages'
own forms. They check:

- at a new day interest is paid on savings and charged on debt as before, and with the switch on neither moves and the
  new day says the bank pays no interest instead of quoting a rate; the bank's counter says it too, and the About page
  lists both settings;
- the same through Ramius's resurrection;
- the price: a dead player with one favor too few is not offered the resurrection and is refused when going straight to
  it, a player with exactly the price is offered it with the price on the button, and the resurrection takes that much
  and no more; at the default it is still 100; a stored value outside 10 to 1000 is used as the nearest end;
- the favor meter and the graveyard's menu follow the price, a held Ironman is still not offered the resurrection, and a
  price below the haunting's 25 does not offer a haunting the favor cannot pay.

They borrow test_staff_home_http.py's fixture and path helpers (taken from its class by name, so that none of its tests runs
twice), as test_ironman_http.py does. The class saves the settings it changes and puts them back.
"""
import html
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

ALICE, BOB, CARL = 'RuleAlice', 'RuleBob', 'RuleCarl'
SETTINGS = ('nointerest', 'resurrectionfavor', 'mininterest', 'maxinterest', 'fightsforinterest', 'maxgoldforinterest',
            'deathoverlord', 'ironmanmode', 'ironmanreturndays')
NO_INTEREST = 'The bank pays no interest in this realm, and charges none on debt.'


class RealmRulesHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, count = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.count
    press = players.PlayersAdminHttpTests.press
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-realm-rules-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts = {}
            for login in (ALICE, BOB, CARL):
                cls.accounts[login] = cls.make_account(login, 0)
            cls.saved_settings = {row['setting']: row['value'] for row in cls.query(
                'SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))}
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            environment['PHP_CLI_SERVER_WORKERS'] = '4'
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                cls.restore()
                for acctid in getattr(cls, 'accounts', {}).values():
                    cls.remove_account(acctid)
        finally:
            if cls.db is not None:
                cls.db.stdin.close()
                cls.db.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    @classmethod
    def tearDownClass(cls):
        try:
            cls.server.terminate()
            cls.server.wait(timeout=10)
        finally:
            cls.cleanup()

    @classmethod
    def restore(cls):
        """Puts back the settings the class changed."""
        for name in SETTINGS:
            cls.query('DELETE FROM settings WHERE setting=?', [name])
            if name in cls.saved_settings:
                cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, cls.saved_settings[name]])

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.restore()
        for login in self.accounts:
            self.alive(login)

    def tearDown(self):
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            lines = [line for line in log.read().splitlines() if line.strip()]
        self.assertEqual([], lines)

    # Helpers --------------------------------------------------------------------------------------------------------

    def setting(self, name, value):
        self.query('DELETE FROM settings WHERE setting=?', [name])
        if value is not None:
            self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)])

    def realm(self, nointerest=0, favor=None, rate=5):
        """The realm's rules: interest on or off at a fixed rate (the lowest and the highest alike), and the price of a
        resurrection (no stored row when `favor` is None)."""
        for name, value in (('nointerest', str(nointerest)), ('mininterest', str(rate)), ('maxinterest', str(rate)),
                            ('fightsforinterest', '4'), ('maxgoldforinterest', '100000'), ('deathoverlord', '`$Ramius'),
                            ('ironmanmode', '0'), ('ironmanreturndays', '1')):
            self.setting(name, value)
        self.setting('resurrectionfavor', favor)

    def alive(self, login, **fields):
        """The account as a living level 5 character with these columns changed."""
        values = {'ironman': 0, 'ironmandead': 0, 'ironmandays': 0, 'alive': 1, 'hitpoints': 50, 'maxhitpoints': 50, 'level': 5, 'dragonkills': 0, 'dragonpoints': 'a:0:{}',
                  'age': 30, 'race': 'Human', 'specialty': 'MP', 'deathpower': 0, 'clanid': 0, 'clanrank': 0, 'restorepage': 'village.php',
                  'location': 'Degolburg', 'lastnewday': '', 'specialinc': '', 'badguy': '', 'gold': 777, 'goldinbank': 0, 'turns': 0}
        values.update(fields)
        self.query('UPDATE accounts SET ' + ','.join(k + '=?' for k in values) + ' WHERE acctid=?', [*values.values(), self.accounts[login]])

    def dead(self, login, favor, day, **fields):
        """The account as a dead player of the game day `day` with this much favor."""
        values = {'alive': 0, 'hitpoints': 0, 'deathpower': favor, 'restorepage': 'shades.php', 'lastnewday': day}
        values.update(fields)
        self.alive(login, **values)

    def row(self, login):
        return self.query('SELECT * FROM accounts WHERE acctid=?', [self.accounts[login]])[0]

    def state(self, login):
        """What a resurrection would change, as the account holds it now."""
        row = self.row(login)
        return {key: str(row[key]) for key in ('alive', 'hitpoints', 'deathpower', 'age', 'resurrections', 'gold', 'goldinbank', 'turns', 'lastnewday')}

    def allow(self, *addresses):
        allowed = 'a:' + str(len(addresses)) + ':{' + ''.join('s:' + str(len(a)) + ':"' + a + '";b:1;' for a in addresses) + '}'
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid IN (' + ','.join('?' * len(self.accounts)) + ')', [allowed, *self.accounts.values()])

    def hits(self, login):
        """Signs `login` in as the game does, whatever its page: (browser, the last page's body)."""
        acctid = self.accounts[login]
        self.query("UPDATE accounts SET allowednavs='a:0:{}', loggedin=0, laston=NOW(), lasthit=NOW() WHERE acctid=?", [acctid])
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
        browser = Browser(self.port)
        status, _, page = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(page, lambda target: target == 'login.php')[1], 'name': login, 'password': home.PASSWORD})
        body = hops[-1][3]
        if 'Your navs are corrupted' in body:
            body = self.press(browser, body, 'village.php' if str(self.row(login)['alive']) == '1' else 'shades.php')[2]
        return browser, body

    def new_day(self, browser, address):
        """The player's next page begins a new game day: the final page, which is the new day's."""
        self.query("UPDATE accounts SET lasthit=NOW() - INTERVAL 7 HOUR, lastnewday='' WHERE acctid IN (" + ','.join('?' * len(self.accounts)) + ')', list(self.accounts.values()))
        self.allow(address)
        hops = self.follow(browser, address)
        self.assertEqual('newday.php', hops[-1][0].split('?')[0], [hop[0] for hop in hops])
        action, fields = self.form(hops[-1][3], lambda target: html.unescape(target).startswith('newday.php?continue=1'))
        hops = self.follow(browser, html.unescape(action), list(fields.items()))
        self.assertEqual(200, hops[-1][1])
        return hops[-1][3]

    def game_day(self):
        """The game day the pinned clock is in, as the game writes it to lastnewday: read from a new day of an ordinary character."""
        self.alive(CARL)
        browser, _ = self.hits(CARL)
        self.new_day(browser, 'village.php')
        return str(self.row(CARL)['lastnewday'])

    def question(self, login):
        """The dead player's way to Ramius's question: (browser, the question page)."""
        browser, shades = self.hits(login)
        path, status, graveyard = self.press(browser, shades, 'graveyard.php')
        self.assertEqual(200, status, path)
        path, status, mausoleum = self.press(browser, graveyard, 'graveyard.php?op=enter')
        self.assertEqual(200, status, path)
        path, status, question = self.press(browser, mausoleum, 'graveyard.php?op=question')
        self.assertEqual(200, status, (path, text(question)[:300]))
        return browser, question

    def resurrect(self, login):
        """Walks the whole ritual: the question, the offer, the page with the one-use form and the form itself.
        (the form's button text, the page after the form)."""
        browser, question = self.question(login)
        path, status, ritual = self.press(browser, question, 'graveyard.php?op=resurrection')
        self.assertEqual(200, status, (path, text(ritual)[:400]))
        action, fields = self.form(ritual, lambda target: html.unescape(target).startswith('newday.php?resurrection=true'))
        button = re.search(r'<button[^>]*>([^<]*)</button>', ritual[ritual.index('newday.php?resurrection=true'):])
        hops = self.follow(browser, html.unescape(action), list(fields.items()))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:500])
        return html.unescape(button.group(1)), hops[-1][3]

    # The bank at a new day ------------------------------------------------------------------------------------------

    def test_interest_is_paid_and_charged_at_a_new_day_as_before(self):
        self.realm(nointerest=0)
        for login, balance, rate_line, money_line in ((ALICE, 1000, "Today's interest rate: 5%", 'Gold earned from interest: 50'),
                                                      (BOB, -1000, "Today's interest rate: 5%", 'Interest Accrued on Debt: 50')):
            self.alive(login, goldinbank=balance, turns=0)
            browser, _ = self.hits(login)
            page = text(self.new_day(browser, 'village.php'))
            self.assertIn(rate_line, page)
            self.assertIn(money_line, page)
            self.assertNotIn('pays no interest', page)
        self.assertEqual(('1050', '-1050'), (str(self.row(ALICE)['goldinbank']), str(self.row(BOB)['goldinbank'])))

    def test_with_the_switch_on_savings_and_debt_stay_and_the_new_day_says_so(self):
        self.realm(nointerest=1)
        for login, balance in ((ALICE, 1000), (BOB, -1000)):
            self.alive(login, goldinbank=balance, turns=0)
            browser, _ = self.hits(login)
            page = text(self.new_day(browser, 'village.php'))
            self.assertIn(NO_INTEREST, page)
            self.assertNotIn("Today's interest rate", page)
            self.assertNotIn('Gold earned from interest', page)
            self.assertNotIn('Interest Accrued', page)
            self.assertEqual(str(balance), str(self.row(login)['goldinbank']), login)
        # Switched off again, the very next new day pays and charges as before.
        self.realm(nointerest=0)
        self.alive(ALICE, goldinbank=1000, turns=0)
        browser, _ = self.hits(ALICE)
        self.assertIn("Today's interest rate: 5%", text(self.new_day(browser, 'village.php')))
        self.assertEqual('1050', str(self.row(ALICE)['goldinbank']))

    def test_a_new_day_with_the_switch_on_never_writes_an_interest_line_to_the_ledger(self):
        self.realm(nointerest=1)
        self.alive(ALICE, goldinbank=5000, turns=0)
        browser, _ = self.hits(ALICE)
        self.new_day(browser, 'village.php')
        lines = self.query("SELECT message FROM debuglog WHERE actor=? AND message LIKE '%interest%'", [self.accounts[ALICE]])
        self.assertEqual([], lines)

    def test_the_bank_counter_and_the_about_page_say_it(self):
        for nointerest in (0, 1):
            self.realm(nointerest=nointerest)
            self.alive(ALICE, goldinbank=250)
            browser, village = self.hits(ALICE)
            path, status, bank = self.press(browser, village, 'bank.php')
            self.assertEqual(200, status, path)
            self.assertIn('250 gold', text(bank))
            self.assertEqual(bool(nointerest), 'pays no interest on savings, and charges none on debt' in text(bank), nointerest)
        self.realm(nointerest=1, favor=150)
        status, _, about = Browser(self.port).request('about.php?op=setup')
        self.assertEqual(200, status)
        shown = text(about)
        self.assertIn('The bank pays no interest and charges none on debt (1 = yes)', shown)
        self.assertIn('Favor needed to resurrect a dead player', shown)

    def test_the_primer_tells_a_player_what_the_bank_does(self):
        for nointerest, expected in ((0, 'interest on gold you have in the bank'), (1, 'The bank in this realm pays no interest')):
            self.realm(nointerest=nointerest)
            status, _, body = Browser(self.port).request('petition.php?op=primer')
            self.assertEqual(200, status)
            self.assertIn(expected, text(body), nointerest)

    # Ramius ---------------------------------------------------------------------------------------------------------

    def test_ramius_resurrection_pays_and_charges_interest_as_before_and_not_with_the_switch_on(self):
        day = self.game_day()
        for nointerest in (0, 1):
            self.realm(nointerest=nointerest)
            for login, balance, paid in ((ALICE, 1000, '1050'), (BOB, -1000, '-1050')):
                self.dead(login, 100, day, goldinbank=balance, turns=0)
                button, page = self.resurrect(login)
                row = self.row(login)
                self.assertEqual(('1', '0'), (str(row['alive']), str(row['deathpower'])), (login, nointerest))
                self.assertEqual(str(balance) if nointerest else paid, str(row['goldinbank']), (login, nointerest))
                shown = text(page)
                if nointerest:
                    self.assertIn(NO_INTEREST, shown)
                    self.assertNotIn("Today's interest rate", shown)
                else:
                    self.assertIn("Today's interest rate: 5%", shown)

    # The price ------------------------------------------------------------------------------------------------------

    def test_the_default_price_is_still_a_hundred(self):
        day = self.game_day()
        self.realm(favor=None)
        self.dead(ALICE, 99, day)
        browser, question = self.question(ALICE)
        self.assertNotIn('op=resurrection', question)
        self.assertNotIn('Resurrection (', text(question))
        self.dead(BOB, 100, day)
        browser, question = self.question(BOB)
        self.assertIn('Resurrection (100 favor)', text(question))
        button, _ = self.resurrect(BOB)
        self.assertEqual('Continue (100 favor)', button)
        self.assertEqual(('1', '0'), (str(self.row(BOB)['alive']), str(self.row(BOB)['deathpower'])))
        self.dead(CARL, 340, day)
        self.resurrect(CARL)
        self.assertEqual('240', str(self.row(CARL)['deathpower']), 'only the price is taken')

    def test_a_raised_price_refuses_a_player_one_favor_short_and_takes_exactly_that_much_from_one_who_has_it(self):
        day = self.game_day()
        self.realm(favor=250)
        # One short: not offered, and going straight to it is refused with nothing changed.
        self.dead(ALICE, 249, day)
        browser, question = self.question(ALICE)
        self.assertNotIn('op=resurrection', question)
        self.assertIn('1 more needed', text(question))
        self.allow('graveyard.php?op=resurrection', 'newday.php?resurrection=true')
        before = self.state(ALICE)
        hops = self.follow(browser, 'graveyard.php?op=resurrection')
        self.assertEqual(409, hops[-1][1], text(hops[-1][3])[:300])
        self.assertEqual(before, self.state(ALICE))
        # The same player after the price is lowered to what they have.
        self.setting('resurrectionfavor', 249)
        browser, question = self.question(ALICE)
        self.assertIn('op=resurrection', question)
        button, _ = self.resurrect(ALICE)
        self.assertEqual('Continue (249 favor)', button)
        self.assertEqual(('1', '0'), (str(self.row(ALICE)['alive']), str(self.row(ALICE)['deathpower'])))
        # Exactly the price: offered, the button names it, and 250 are taken.
        self.setting('resurrectionfavor', 250)
        self.dead(BOB, 250, day)
        browser, question = self.question(BOB)
        self.assertIn('Resurrection (250 favor)', text(question))
        button, page = self.resurrect(BOB)
        self.assertEqual('Continue (250 favor)', button)
        self.assertEqual(('1', '0'), (str(self.row(BOB)['alive']), str(self.row(BOB)['deathpower'])))
        self.assertIn('Resurrected', text(page))
        # More than the price: the rest stays.
        self.dead(CARL, 400, day)
        self.resurrect(CARL)
        self.assertEqual('150', str(self.row(CARL)['deathpower']))

    def test_a_price_below_the_default_is_taken_in_full_too(self):
        day = self.game_day()
        self.realm(favor=40)
        self.dead(ALICE, 39, day)
        _, question = self.question(ALICE)
        self.assertNotIn('op=resurrection', question)
        self.dead(BOB, 55, day)
        _, question = self.question(BOB)
        self.assertIn('Resurrection (40 favor)', text(question))
        # The haunting still costs its own 25.
        self.assertIn('Haunt a foe (25 favor)', text(question))
        button, _ = self.resurrect(BOB)
        self.assertEqual('Continue (40 favor)', button)
        self.assertEqual('15', str(self.row(BOB)['deathpower']))

    def test_a_price_below_the_hauntings_does_not_offer_a_haunting_the_favor_cannot_pay(self):
        day = self.game_day()
        self.realm(favor=10)
        self.dead(ALICE, 15, day)
        _, question = self.question(ALICE)
        self.assertIn('Resurrection (10 favor)', text(question))
        self.assertNotIn('op=haunt', question)
        self.dead(BOB, 30, day)
        _, question = self.question(BOB)
        self.assertIn('op=haunt', question)
        self.assertIn('op=resurrection', question)

    def test_the_price_is_held_between_ten_and_a_thousand(self):
        day = self.game_day()
        # Below the range the nearest end, 10, is the price.
        self.realm(favor=3)
        self.dead(ALICE, 9, day)
        _, question = self.question(ALICE)
        self.assertNotIn('op=resurrection', question)
        self.dead(BOB, 10, day)
        _, question = self.question(BOB)
        self.assertIn('Resurrection (10 favor)', text(question))
        # Above it, 1000.
        self.realm(favor=250000)
        self.dead(CARL, 999, day)
        _, question = self.question(CARL)
        self.assertNotIn('op=resurrection', question)
        self.assertIn('Favor with Ramius: 999', text(question))
        self.dead(CARL, 1000, day)
        _, question = self.question(CARL)
        self.assertIn('Resurrection (1000 favor)', text(question))
        button, _ = self.resurrect(CARL)
        self.assertEqual('Continue (1000 favor)', button)
        self.assertEqual('0', str(self.row(CARL)['deathpower']))

    def test_the_favor_meter_and_the_panel_follow_the_price(self):
        day = self.game_day()
        self.realm(favor=250)
        self.dead(ALICE, 100, day)
        _, question = self.question(ALICE)
        self.assertIn("<progress class='rz-favor-bar' max='250' value='100' aria-hidden='true'></progress>", question)
        self.assertRegex(question, r"rz-favor-short'><span class='rz-favor-action'>Resurrection</span> <span class='rz-favor-cost'>250 favor</span> <span class='rz-favor-status'>150 more needed")
        self.assertIn('100 / 250', text(question))
        self.dead(BOB, 400, day)
        _, question = self.question(BOB)
        self.assertIn("max='250' value='250'", question)
        self.assertRegex(question, r"rz-favor-ready'><span class='rz-favor-action'>Resurrection</span> <span class='rz-favor-cost'>250 favor</span> <span class='rz-favor-status'>Enough favor")

    def test_a_held_ironman_is_not_offered_the_resurrection_whatever_the_price(self):
        day = self.game_day()
        self.realm(favor=250)
        self.setting('ironmanmode', 1)
        self.setting('ironmanreturndays', 3)
        self.dead(ALICE, 600, day, ironman=1, ironmandead=1)
        _, question = self.question(ALICE)
        self.assertNotIn('op=resurrection', question)
        self.assertIn('Ironman oath', text(question))
        # Not held: the same favor buys the resurrection at the realm's price.
        self.dead(BOB, 600, day)
        _, question = self.question(BOB)
        self.assertIn('Resurrection (250 favor)', text(question))
        self.resurrect(BOB)
        self.assertEqual('350', str(self.row(BOB)['deathpower']))


if __name__ == '__main__':
    unittest.main()
