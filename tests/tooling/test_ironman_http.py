"""Ironman mode over HTTP (Maintenance task 151, issue #41; lib/ironman.php, docs/MAINT151-20261224.md).

A realm setting makes characters Ironmen (off, chosen by the player, or everyone), and an Ironman's death holds it among the
dead for a number of new days, or for good. These tests take the player's path: they sign in through the home page's form,
press the game's own links and submit the pages' own forms. They check:

- the sign-up page offers the choice only where players choose, and says so where everyone is an Ironman;
- Preferences offers Ironman to a living character who is not one where players choose, asks first, and cannot be undone; it
  is not offered with the mode off or to a character that already is one, and what it posts is never saved as a preference;
- a dead Ironman stays dead through the new days the realm sets, is told how many are left, comes back on the last one with
  its hitpoints, and is held for good in hard mode; a dead character that is not an Ironman comes back at once as before;
- the graveyard does not offer a held Ironman the resurrection and says why, and still offers it to one who is not held;
- a new character: the question comes first and changes nothing, the answer lays the old character to rest, records the run,
  gives the account a new character at level 1 and keeps the login, and a fallen hard-mode character may start again;
- the warrior list and the Hall of Fame carry the mark, and the Hall of Fame has its Ironman section with the runs.

They borrow test_staff_home_http.py's fixture and path helpers (taken from its class by name, so that none of its tests runs
twice), as test_maintenance_http.py does. The class saves the settings it changes and puts them back.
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
from test_account_mail_http import ERROR, text  # noqa: E402
from test_anonymous_sessions_http import Browser  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

ALICE, BOB, CARL = 'IronAlice', 'IronBob', 'IronCarl'
SETTINGS = ('ironmanmode', 'ironmanreturndays', 'allowcreation', 'deathoverlord')
PREFS_ASK = 'prefs.php?op=ironman'
NEW = 'prefs.php?op=newcharacter'


class IronmanHttpTests(game_clock.ClockPinned):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-ironman-')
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
                cls.query('DELETE FROM ironman_runs WHERE acctid IN (' + ','.join('?' * len(cls.accounts)) + ')', list(cls.accounts.values()))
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
        self.query('DELETE FROM ironman_runs WHERE acctid IN (' + ','.join('?' * len(self.accounts)) + ')', list(self.accounts.values()))
        for login, acctid in self.accounts.items():
            self.alive(login)

    def tearDown(self):
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            lines = [line for line in log.read().splitlines() if line.strip()]
        self.assertEqual([], lines)

    # Helpers --------------------------------------------------------------------------------------------------------

    def mode(self, mode, days=1):
        """The realm's two settings, as the settings page stores them."""
        for name, value in (('ironmanmode', str(mode)), ('ironmanreturndays', str(days)), ('deathoverlord', '`$Ramius'), ('allowcreation', '1')):
            self.query('DELETE FROM settings WHERE setting=?', [name])
            self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, value])

    def alive(self, login, **fields):
        """The account as a living level 5 character who is not an Ironman, with these columns changed."""
        values = {'ironman': 0, 'ironmandead': 0, 'ironmandays': 0, 'alive': 1, 'hitpoints': 50, 'maxhitpoints': 50, 'level': 5, 'dragonkills': 0, 'dragonpoints': 'a:0:{}',
                  'age': 30, 'race': 'Human', 'specialty': 'MP', 'deathpower': 0, 'clanid': 0, 'clanrank': 0, 'restorepage': 'village.php',
                  'location': 'Degolburg', 'lastnewday': '', 'specialinc': '', 'badguy': '', 'gold': 777}
        values.update(fields)
        self.query('UPDATE accounts SET ' + ','.join(k + '=?' for k in values) + ' WHERE acctid=?', [*values.values(), self.accounts[login]])

    def dead(self, login, **fields):
        """The account as a dead Ironman whose death is holding it (or as these columns say), with favor for a resurrection."""
        values = {'ironman': 1, 'ironmandead': 1, 'ironmandays': 0, 'alive': 0, 'hitpoints': 0, 'deathpower': 150, 'restorepage': 'shades.php'}
        values.update(fields)
        self.alive(login, **values)

    def row(self, login):
        return self.query('SELECT * FROM accounts WHERE acctid=?', [self.accounts[login]])[0]

    def allow(self, *addresses):
        """Lets the class's accounts follow these addresses, as the maintenance test does."""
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
            # A dead player signed in at the Shades is sent to the page's own way back, as the game does for a sign-in on a page it cannot follow.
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

    @staticmethod
    def has_form(page, action):
        return re.search(r'''<form[^>]*action=["']''' + re.escape(action) + r'''["']''', page) is not None

    def game_day(self):
        """The game day the pinned clock is in, as the game writes it to lastnewday: read from a new day of an ordinary character."""
        self.alive(CARL)
        browser, _ = self.hits(CARL)
        self.new_day(browser, 'village.php')
        return str(self.row(CARL)['lastnewday'])

    def link(self, body, needle):
        hrefs = [re.sub(r'&amp;', '&', h) for h in re.findall(r'<a [^>]*href="([^"]+)"', body)]
        found = [h for h in hrefs if needle in h]
        self.assertTrue(found, f'no link with {needle} on the page: ' + ', '.join(sorted(set(hrefs)))[:1500])
        return found[0]

    def prefs(self, browser, body):
        _, status, page = self.press(browser, body, 'prefs.php')
        self.assertEqual(200, status)
        return page

    def ask_and_answer(self, browser, page, action, extra=None):
        """Presses the page's button for `action`: the question the first press shows (nothing changed yet), and the page the
        answer shows."""
        target, fields = self.form(page, lambda t: t == action)
        hops = self.follow(browser, target, list(fields.items()))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:400])
        question = hops[-1][3]
        target, fields = self.form(question, lambda t: t == action)
        self.assertEqual('1', fields.get('confirmed'))
        fields.update(extra or {})
        return question, lambda: self.follow(browser, target, list(fields.items()))[-1]

    # The sign-up page -----------------------------------------------------------------------------------------------

    def test_the_sign_up_page_offers_the_choice_only_where_players_choose(self):
        shown = []
        for mode in (0, 1, 2):
            self.mode(mode)
            status, _, body = Browser(self.port).request('create.php')
            self.assertEqual(200, status)
            self.assertNotRegex(body, ERROR)
            shown.append((mode, 'name="ironman"' in body, 'Every character in this realm is an Ironman.' in text(body)))
        self.assertEqual([(0, False, False), (1, True, False), (2, False, True)], shown)
        self.mode(1, 3)
        body = Browser(self.port).request('create.php')[2]
        self.assertIn('Play as an Ironman', text(body))
        self.assertIn('until 3 new days have begun', text(body))
        self.mode(1, 0)
        self.assertIn('for good: there is no way back', text(Browser(self.port).request('create.php')[2]))

    # Preferences ----------------------------------------------------------------------------------------------------

    def test_opting_in_asks_first_and_cannot_be_undone(self):
        self.mode(1, 2)
        browser, village = self.sign_in(ALICE)
        page = self.prefs(browser, village)
        self.assertIn('Become an Ironman', text(page))
        self.assertIn('stays dead until 2 new days have begun', text(page))
        question, answer = self.ask_and_answer(browser, page, PREFS_ASK)
        # The first press changed nothing, and the question says what it means.
        self.assertEqual('0', str(self.row(ALICE)['ironman']))
        self.assertIn('Become an Ironman?', text(question))
        self.assertIn('Ironman cannot be turned off again.', text(question))
        hops = answer()
        self.assertEqual(200, hops[1], text(hops[3])[:500])
        self.assertIn('You are an Ironman now.', text(hops[3]))
        self.assertEqual('1', str(self.row(ALICE)['ironman']))
        # What the question posted (the tokens, the confirmation, the answer's button) is not saved as a preference.
        self.assertNotRegex(self.row(ALICE)['prefs'], r'token|confirmed|ironman')
        # Now the page has no button to turn it on or off, and offers the way out.
        page = hops[3]
        self.assertIn('This character is an Ironman and cannot stop being one.', text(page))
        self.assertFalse(self.has_form(page, PREFS_ASK))
        self.form(page, lambda t: t == NEW)

    def test_ironman_is_offered_only_where_players_choose_and_only_once(self):
        for mode, offered in ((0, False), (1, True), (2, False)):
            self.mode(mode)
            self.alive(ALICE)
            page = self.prefs(*self.sign_in(ALICE))
            self.assertEqual(offered, self.has_form(page, PREFS_ASK), mode)
        # A character that is an Ironman already has no button, and a replayed or hand-made request is refused with nothing changed.
        self.mode(1)
        self.alive(ALICE, ironman=1)
        browser, village = self.sign_in(ALICE)
        page = self.prefs(browser, village)
        self.assertFalse(self.has_form(page, PREFS_ASK))
        self.allow('prefs.php', PREFS_ASK)
        status, _, body = browser.request(PREFS_ASK, {'confirmed': '1'})
        self.assertNotEqual(200, status)
        self.assertEqual('1', str(self.row(ALICE)['ironman']))
        self.alive(ALICE)
        browser, village = self.sign_in(ALICE)
        status, _, body = browser.request(PREFS_ASK)
        self.assertNotEqual(200, status, 'a GET does not turn it on')
        self.assertEqual('0', str(self.row(ALICE)['ironman']))

    # Death, the new days and the way back ---------------------------------------------------------------------------

    def test_a_dead_ironman_stays_dead_for_the_days_the_realm_sets_and_then_returns(self):
        self.mode(1, 3)
        self.dead(ALICE)
        browser, shades = self.hits(ALICE)
        said = text(shades)
        self.assertIn('keeps you among the shades', said, said[:600])
        self.assertIn('An Ironman does not rise until 3 more new days have begun', said)
        # The first new day: counted, told, and still dead with no hitpoints and no resurrection.
        page = text(self.new_day(browser, 'shades.php'))
        self.assertIn('An Ironman does not rise with the new day: 2 more new days must pass', page)
        self.assertNotIn('You are resurrected', page)
        row = self.row(ALICE)
        self.assertEqual(('0', '0', '1', '1', '30'), (str(row['alive']), str(row['hitpoints']), str(row['ironmandays']), str(row['ironmandead']), str(row['age'])), 'age is days lived')
        # The second.
        page = text(self.new_day(browser, 'shades.php'))
        self.assertIn('1 more new day must pass', page)
        row = self.row(ALICE)
        self.assertEqual(('0', '0', '2'), (str(row['alive']), str(row['hitpoints']), str(row['ironmandays'])))
        # The third brings it back, with its hitpoints, and the hold ends.
        page = text(self.new_day(browser, 'shades.php'))
        self.assertIn('You are resurrected!', page)
        row = self.row(ALICE)
        self.assertEqual(('1', '50', '0', '0', '31'), (str(row['alive']), str(row['hitpoints']), str(row['ironmandays']), str(row['ironmandead']), str(row['age'])))

    def die_in_the_forest(self, browser, body):
        """Takes the forest's own buttons from the village until a creature kills the character (it has 1 hitpoint): the page
        the death ends on."""
        _, status, page = self.press(browser, body, 'forest.php')
        self.assertEqual(200, status)
        for address in ['forest.php?op=search'] + ['forest.php?op=fight'] * 12:
            if not self.has_form(page, address):
                break
            forms = home.Forms()
            forms.feed(page)
            target, fields = next((target, dict(fields)) for target, fields in forms.forms if target == address)
            hops = self.follow(browser, target, list(fields.items()))
            self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:400])
            page = hops[-1][3]
        return page

    def test_an_ironman_who_dies_in_the_forest_can_follow_the_death_pages_to_the_shades_and_the_graveyard(self):
        for mode, days, flag in ((1, 1, 1), (2, 3, 0), (1, 0, 1)):
            self.mode(mode, days)
            day = self.game_day()
            self.alive(ALICE, ironman=flag, hitpoints=1, maxhitpoints=1, attack=1, defense=0, turns=10, lastnewday=day)
            browser, village = self.hits(ALICE)
            page = self.die_in_the_forest(browser, village)
            self.assertIn('You died', text(page), (mode, days))
            self.assertEqual(('0', '0'), (str(self.row(ALICE)['alive']), str(self.row(ALICE)['hitpoints'])))
            # The death page's own way on is the Daily news; from it the Shades, and from the Shades the graveyard.
            path, status, news = self.press(browser, page, 'news.php')
            self.assertEqual(200, status, path)
            self.assertNotIn('navs are corrupted', text(news))
            self.assertEqual(('0', '1'), (str(self.row(ALICE)['alive']), str(self.row(ALICE)['ironmandead'])), 'the first page after the death holds the character')
            path, status, shades = self.press(browser, news, 'shades.php')
            self.assertEqual(('shades.php', 200), (path.split('?')[0], status), path)
            self.assertRegex(text(shades), r'keeps you among the shades|holds you for good')
            path, status, graveyard = self.press(browser, shades, 'graveyard.php')
            self.assertEqual(('graveyard.php', 200), (path.split('?')[0], status), path)

    def test_the_corrupted_navs_page_of_a_dead_ironman_leads_to_the_shades_and_stays_there(self):
        self.mode(1, 3)
        self.dead(ALICE)
        browser, shades = self.hits(ALICE)
        for _ in range(2):
            # Nothing is kept for the player (a missing page and no navs): the page that says so offers the Shades, never the village.
            self.query("UPDATE accounts SET allowednavs='a:0:{}' WHERE acctid=?", [self.accounts[ALICE]])
            self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [self.accounts[ALICE]])
            status, _, bad = browser.request('badnav.php')
            self.assertEqual(200, status)
            self.assertIn('navs are corrupted', text(bad))
            self.assertIn('please return to the Shades', text(bad))
            self.assertNotRegex(bad, r'href="village\.php')
            path, status, shades = self.press(browser, bad, 'shades.php')
            self.assertEqual(('shades.php', 200), (path.split('?')[0], status), path)
            self.assertIn('keeps you among the shades', text(shades))
            self.assertEqual(('0', '0', '1'), (str(self.row(ALICE)['alive']), str(self.row(ALICE)['hitpoints']), str(self.row(ALICE)['ironmandead'])))

    def test_a_dead_ironman_whose_death_left_hitpoints_behind_is_held_and_put_back_at_zero(self):
        """The test site's stuck character: dead (alive 0) with 5 hitpoints and no mark, so no request had seen it at 0 hitpoints."""
        for mode, days, flag in ((1, 1, 1), (2, 3, 0), (1, 0, 1)):
            for place in ('Degolburg', 'Glorfindal'):
                with self.subTest(mode=mode, days=days, place=place):
                    self.mode(mode, days)
                    self.dead(ALICE, ironman=flag, ironmandead=0, hitpoints=5, location=place)
                    browser, page = self.hits(ALICE)
                    row = self.row(ALICE)
                    self.assertEqual(('0', '0', '1', '1'), (str(row['alive']), str(row['hitpoints']), str(row['ironmandead']), str(row['ironman'])), page[:300])
                    # Nothing on the way offers the village: the death pages lead on to the Shades, and the Shades keep it.
                    self.assertNotIn('navs are corrupted', text(page))
                    self.assertNotRegex(page, r'href="village\.php')
                    self.assertIn('Land of the Shades', text(page))
                    # And it stays there: the next pages are the news and the Shades again, with the hitpoints at 0.
                    for address in ('news.php', 'shades.php'):
                        path, status, page = self.press(browser, page, address)
                        self.assertEqual((address, 200), (path.split('?')[0], status), path)
                        row = self.row(ALICE)
                        self.assertEqual(('0', '0', '1'), (str(row['alive']), str(row['hitpoints']), str(row['ironmandead'])), address)

    def test_a_character_already_stuck_alive_zero_with_hitpoints_and_no_mark_recovers_at_the_next_page(self):
        self.mode(1, 3)
        # A character the new rule never saw: signed in, a page loaded, and the account is changed under it as the earlier build left it.
        self.alive(ALICE, ironman=1, location='Glorfindal')
        browser, village = self.hits(ALICE)
        self.query('UPDATE accounts SET alive=0, hitpoints=5, ironmandead=0, ironmandays=0 WHERE acctid=?', [self.accounts[ALICE]])
        path, status, page = self.press(browser, village, 'forest.php')
        row = self.row(ALICE)
        self.assertEqual(('0', '0', '1'), (str(row['alive']), str(row['hitpoints']), str(row['ironmandead'])), (path, text(page)[:300]))

    def test_one_day_means_the_next_new_day_and_a_character_that_is_not_an_ironman_returns_as_before(self):
        self.mode(1, 1)
        self.dead(ALICE)
        browser, _ = self.hits(ALICE)
        self.assertIn('You are resurrected!', text(self.new_day(browser, 'shades.php')))
        self.assertEqual(('1', '0'), (str(self.row(ALICE)['alive']), str(self.row(ALICE)['ironmandead'])))
        # Not an Ironman, dead with the same favor: the new day raises it whatever the realm says.
        self.mode(1, 0)
        self.dead(BOB, ironman=0, ironmandead=0)
        browser, _ = self.hits(BOB)
        self.assertIn('You are resurrected!', text(self.new_day(browser, 'shades.php')))
        self.assertEqual(('1', '0', '0'), (str(self.row(BOB)['alive']), str(self.row(BOB)['ironman']), str(self.row(BOB)['ironmandead'])))
        # With the mode off nobody is held, an Ironman included.
        self.mode(0, 5)
        self.dead(CARL)
        browser, _ = self.hits(CARL)
        page = self.new_day(browser, 'shades.php')
        self.assertIn('You are resurrected!', text(page))
        self.assertEqual(('1', '1'), (str(self.row(CARL)['alive']), str(self.row(CARL)['ironman'])))
        # The leftover mark is cleared by the next page, so that turning the mode on again does not hold a living character.
        self.press(browser, page, 'shades.php')
        self.assertEqual('0', str(self.row(CARL)['ironmandead']))

    def test_hard_mode_holds_a_dead_ironman_for_good_and_offers_a_new_character(self):
        self.mode(2, 0)
        self.dead(ALICE, ironmandays=4)
        browser, shades = self.hits(ALICE)
        self.assertIn('holds you for good', text(shades))
        # The way out is in the Shades, and it asks first.
        self.form(shades, lambda t: t == NEW)
        for _ in range(2):
            page = text(self.new_day(browser, 'shades.php'))
            self.assertIn('holds you for good', page)
            self.assertNotIn('You are resurrected', page)
        row = self.row(ALICE)
        self.assertEqual(('0', '0', '1'), (str(row['alive']), str(row['hitpoints']), str(row['ironman'])))
        self.assertEqual(6, int(row['ironmandays']))

    def test_the_graveyard_does_not_offer_a_held_ironman_the_resurrection(self):
        self.mode(1, 3)
        day = self.game_day()
        self.dead(ALICE, lastnewday=day)
        self.dead(BOB, ironman=0, ironmandead=0, lastnewday=day)
        for login, offered in ((ALICE, False), (BOB, True)):
            browser, shades = self.hits(login)
            path, status, graveyard = self.press(browser, shades, 'graveyard.php')
            self.assertEqual(200, status, path)
            path, status, mausoleum = self.press(browser, graveyard, 'graveyard.php?op=enter')
            self.assertEqual(200, status, path)
            path, status, question = self.press(browser, mausoleum, 'graveyard.php?op=question')
            self.assertEqual(200, status, (path, text(question)[:300]))
            self.assertEqual(offered, 'op=resurrection' in question, login)
            self.assertEqual(not offered, 'Ironman oath' in text(question), login)

    # A new character ------------------------------------------------------------------------------------------------

    def test_a_new_character_asks_first_records_the_run_and_keeps_the_account(self):
        self.mode(1, 1)
        self.alive(ALICE, ironman=1, level=9, dragonkills=4, age=55, gold=1234)
        before = self.row(ALICE)
        browser, village = self.sign_in(ALICE)
        before = self.row(ALICE)
        page = self.prefs(browser, village)
        question, answer = self.ask_and_answer(browser, page, NEW, {'newironman': '0'})
        # The question changed nothing and says what goes and what stays.
        self.assertEqual(('9', '1'), (str(self.row(ALICE)['level']), str(self.row(ALICE)['ironman'])))
        self.assertEqual([], self.query('SELECT id FROM ironman_runs WHERE acctid=?', [self.accounts[ALICE]]))
        said = text(question)
        self.assertIn('Lay this character to rest and start a new one?', said)
        self.assertIn('This cannot be undone.', said)
        self.assertIn('an Ironman', said)
        self.assertIn('an ordinary character', said)
        hops = answer()
        self.assertEqual(('prefs.php?op=started', 200), (hops[0], hops[1]), text(hops[3])[:500])
        self.assertIn('The old character is laid to rest, and a new one begins.', text(hops[3]))
        row = self.row(ALICE)
        self.assertEqual(('1', '0', '0', '1', '0'), (str(row['level']), str(row['dragonkills']), str(row['ironman']), str(row['alive']), str(row['age'])))
        self.assertEqual((before['login'], before['password'], before['emailaddress'], before['regdate']),
                         (row['login'], row['password'], row['emailaddress'], row['regdate']))
        self.assertIn('s:12:"ihavenocheer";i:0;', row['prefs'], 'the account keeps its preferences')
        self.assertIsNone(row['lasthit'], 'the first new day, where race and specialty are chosen, is due at once')
        runs = self.query('SELECT name,level,dragonkills,days,how FROM ironman_runs WHERE acctid=?', [self.accounts[ALICE]])
        self.assertEqual([('Farmboy IronAlice', '9', '4', '55', 'left')], [(r['name'], str(r['level']), str(r['dragonkills']), str(r['days']), r['how']) for r in runs])

    def test_where_everyone_is_an_ironman_only_a_fallen_character_may_start_again_and_stays_one(self):
        self.mode(2, 3)
        self.alive(ALICE)
        browser, village = self.sign_in(ALICE)
        page = self.prefs(browser, village)
        self.assertFalse(self.has_form(page, NEW), 'a living Ironman cannot leave where everyone is one')
        # A fall for good, in hard mode: it may start again, and the new character is an Ironman.
        self.mode(2, 0)
        self.dead(ALICE)
        browser, shades = self.hits(ALICE)
        question, answer = self.ask_and_answer(browser, shades, NEW)
        self.assertNotIn('name="newironman"', question, 'no choice where everyone is one')
        self.assertIn('The new character will be an Ironman', text(question))
        hops = answer()
        self.assertEqual(200, hops[1], text(hops[3])[:500])
        row = self.row(ALICE)
        self.assertEqual(('1', '1', '1', '0'), (str(row['level']), str(row['ironman']), str(row['alive']), str(row['ironmandead'])))
        self.assertEqual(['fell'], [r['how'] for r in self.query('SELECT how FROM ironman_runs WHERE acctid=?', [self.accounts[ALICE]])])

    def test_a_new_character_needs_its_own_question_and_a_post(self):
        self.mode(1, 1)
        self.alive(ALICE, ironman=1, level=7)
        browser, village = self.sign_in(ALICE)
        page = self.prefs(browser, village)
        target, fields = self.form(page, lambda t: t == NEW)
        self.allow('prefs.php', NEW)
        status, _, _ = browser.request(NEW)
        self.assertNotEqual(200, status, 'a GET does nothing')
        # The confirmation without the first press's tokens is refused.
        self.allow('prefs.php', NEW)
        status, _, _ = browser.request(NEW, {'confirmed': '1', 'newironman': '0'})
        self.assertNotEqual(200, status)
        self.assertEqual(('7', '1'), (str(self.row(ALICE)['level']), str(self.row(ALICE)['ironman'])))
        self.assertEqual([], self.query('SELECT id FROM ironman_runs WHERE acctid=?', [self.accounts[ALICE]]))

    # The lists ------------------------------------------------------------------------------------------------------

    def test_the_lists_carry_the_mark_and_the_hall_of_fame_has_its_ironman_section(self):
        self.mode(1, 1)
        self.alive(ALICE, ironman=1, level=12, dragonkills=5)
        self.alive(BOB, level=11, dragonkills=4)
        self.query('INSERT INTO ironman_runs (acctid,name,level,dragonkills,days,fell,how) VALUES (?,?,?,?,?,UNIX_TIMESTAMP(),?)',
                   [self.accounts[CARL], 'Farmboy RunnerOne', 14, 6, 80, 'fell'])
        browser, village = self.sign_in(BOB)
        path, status, warriors = self.press(browser, village, 'list.php')
        self.assertEqual(('list.php', 200), (path.split('?')[0], status))
        browser, village = self.sign_in(BOB)
        self.assertEqual(200, status)
        mark = '<span class="rz-badge rz-ironman-mark"'
        rows = re.findall(r'<tr[^>]*>.*?</tr>', warriors, re.S)
        marked = [row for row in rows if mark in row]
        self.assertEqual(1, len(marked), 'only the Ironman is marked')
        self.assertIn('IronAlice', marked[0])
        self.assertIn('>Ironman</span>', marked[0])
        path, status, hall = self.press(browser, village, 'hof.php')
        self.assertEqual(('hof.php', 200), (path.split('?')[0], status), text(hall)[:300])
        ironman = self.link(hall, 'op=ironman')
        hops = self.follow(browser, ironman)
        self.assertEqual(200, hops[-1][1])
        page = hops[-1][3]
        said = text(page)
        self.assertIn('Fallen Ironman runs', said)
        self.assertIn('RunnerOne', said)
        self.assertIn('IronAlice', said)
        self.assertNotIn('IronBob Ironman', said, 'a character that is not an Ironman is not listed')
        self.assertNotIn('IronBob Alive', said, 'a character that is not an Ironman is not listed')
        self.assertIn(mark, page)
        self.assertIn('Fell', said)


if __name__ == '__main__':
    unittest.main()
