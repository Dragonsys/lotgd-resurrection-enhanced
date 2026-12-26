"""The PvP target list (maintenance task 155, issue #38; docs/MAINT155-20261225.md).

The list a player opens from the village's "Slay Other Players" reaches two levels below to two above (what the attack
allows), leaves out the players who were attacked a moment ago and the players carrying almost no gold, says how many it hid
and offers a link for each kind, never prints another player's gold, and, while Dag Durnick's module is active and someone
listed has an open bounty, adds a Bounty column with a link to list only the bounties and one to put the largest first.

The tests take the player's path: they sign in through the home page's form, press the village's link and the list's own
links, and follow every redirect by its Location header. They take test_dag_bounty_board_http.py's fixture: the server runs on
a symlinked copy of the tree with its own configuration file, on the installed test database the shard's install left. The
viewer and the other players stand in a place of their own (PLACE) so no other test's accounts are listed or counted. Every
synthetic row belongs to the class's accounts and is removed; the settings and the module a test changes are put back. Each
test fails at ab78d2d, where the list reached one level below and two above, hid nobody and had no bounty column.
"""
import hashlib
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
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

VIEWER = 'PtlViewer'
PLACE = 'Ptl Test Hold'
FAR = 'Ptl Far Hold'
#: login, level, other columns: who the viewer (level 5) can and cannot see.
TARGETS = (
    ('PtlLowTwo', 3, {}),
    ('PtlLowOne', 4, {}),
    ('PtlTooLow', 2, {}),
    ('PtlHighTwo', 7, {}),
    ('PtlTooHigh', 8, {}),
    ('PtlBusy', 5, {'pvpflag': 'NOW()'}),
    ('PtlPoor', 5, {'gold': 4217}),
    ('PtlRich', 6, {'gold': 99813}),
    ('PtlSameLevel', 5, {}),
    ('PtlFarAway', 5, {'location': FAR}),
)
MARKER = 'ptl155-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
MODULES = ('dag',)
SETTINGS = ('pvp', 'pvpminpurse')
PURSE = '5000'


class PvpTargetListHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, count = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.count
    press = players.PlayersAdminHttpTests.press

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-pvp-list-')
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
        cls.modules, cls.settings, cls.accounts = {}, {}, {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: int(row['active']) for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?)', list(MODULES))}
            cls.query('UPDATE modules SET active=1 WHERE modulename IN (?)', list(MODULES))
            cls.settings = {key: [row['value'] for row in cls.query('SELECT value FROM settings WHERE setting=?', [key])] for key in SETTINGS}
            cls.query('DELETE FROM settings WHERE setting IN (?,?)', list(SETTINGS))
            cls.query("INSERT INTO settings (setting,value) VALUES ('pvp','1'),('pvpminpurse',?)", [PURSE])
            cls.accounts[VIEWER] = cls.make_account(VIEWER, 0)
            for login, level, extra in TARGETS:
                cls.accounts[login] = cls.make_account(login, 0)
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                cls.remove_rows()
                for acctid in cls.accounts.values():
                    cls.query('DELETE FROM mail WHERE msgto=? OR msgfrom=?', [acctid, str(acctid)])
                    cls.remove_account(acctid)
                for name, active in cls.modules.items():
                    cls.query('UPDATE modules SET active=? WHERE modulename=?', [active, name])
                cls.query('DELETE FROM settings WHERE setting IN (?,?)', list(SETTINGS))
                for key, values in cls.settings.items():
                    for value in values:
                        cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [key, value])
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
    def remove_rows(cls):
        """The class's accounts back as a test starts: the viewer and the targets in PLACE, each seen long ago and signed out,
        old enough to be attacked, at the level the TARGETS table gives, not attacked lately, and carrying 6000 gold (above PURSE) unless the
        table says otherwise; no bounty on anyone."""
        mine = list(cls.accounts.values())
        marks = ','.join('?' * len(mine))
        cls.query(f'DELETE FROM bounty WHERE target IN ({marks}) OR setter IN ({marks}) OR winner IN ({marks})', mine * 3)
        cls.query(f"UPDATE accounts SET level=5,age=30,gold=6000,goldinbank=0,alive=1,hitpoints=100,maxhitpoints=100,playerfights=3,"
                  f"location=?,pvpflag='2020-01-01 00:00:00',restorepage='village.php',locked=0,slaydragon=0,clanid=0,loggedin=0 WHERE acctid IN ({marks})",
                  [PLACE] + mine)
        now = cls.php_eval("echo date('Y-m-d H:i:s');")
        for login, level, extra in TARGETS:
            sets, values = ['level=?'], [level]
            for column, value in extra.items():
                sets.append(f'{column}=?')
                values.append(now if value == 'NOW()' else value)
            cls.query('UPDATE accounts SET ' + ','.join(sets) + ' WHERE acctid=?', values + [cls.accounts[login]])
        cls.query('UPDATE modules SET active=1 WHERE modulename=?', ['dag'])

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.remove_rows()

    def tearDown(self):
        try:
            self.remove_rows()
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    def bounty(self, amount, target, status=0, setdate='2020-01-01 00:00:00'):
        self.query("INSERT INTO bounty (amount,target,setter,setdate,status,winner,windate) VALUES (?,?,0,?,?,0,?)",
                   [amount, self.accounts[target], setdate, status, '2020-01-02 00:00:00' if status else None])

    def listing(self):
        """The viewer signs in, opens the village's PvP link, and stands in PLACE for the list: (browser, the list's page)."""
        browser, village = self.sign_in(VIEWER)
        # sign_in puts the account at the village; the list is for the place the player stands in.
        self.query('UPDATE accounts SET location=? WHERE acctid=?', [PLACE, self.accounts[VIEWER]])
        path, status, page = self.press(browser, village, 'pvp.php')
        self.assertEqual(200, status)
        self.assertEqual('pvp.php', path.split('?')[0])
        return browser, page

    def names(self, page):
        """The class's players the list names, as their logins."""
        shown = text(page)
        return {login for login in self.accounts if 'Farmboy ' + login in shown and login != VIEWER}

    def allow(self, login, url):
        """The one address a signed-in player's next request may ask for, as a link on the page would have allowed it."""
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(url), url), self.accounts[login]])

    def test_the_list_reaches_two_levels_below_and_two_above_and_each_can_be_attacked(self):
        browser, page = self.listing()
        shown = self.names(page)
        self.assertIn('PtlLowTwo', shown, 'two levels below')
        self.assertIn('PtlLowOne', shown)
        self.assertIn('PtlHighTwo', shown, 'two levels above')
        self.assertIn('PtlSameLevel', shown)
        self.assertNotIn('PtlTooLow', shown, 'three levels below')
        self.assertNotIn('PtlTooHigh', shown, 'three levels above')
        self.assertNotIn('PtlFarAway', shown, 'another place is counted, never listed')
        self.assertRegex(page, r'There is\s*(?:<[^>]*>\s*)*1\s*(?:<[^>]*>\s*)*person sleeping in ' + FAR)
        # The two levels below are attackable, and the page that offers an attack on them is the attack's own.
        lowest = self.accounts['PtlLowTwo']
        path, status, attack = self.press(browser, page, f'pvp.php?act=attack&name={lowest}')
        self.assertEqual(200, status)
        self.assertRegex(attack, r'<form[^>]*method="POST"')
        self.assertIn('Attack', text(attack))

    def test_players_attacked_just_now_are_hidden_until_the_viewer_asks_and_say_so(self):
        browser, page = self.listing()
        self.assertNotIn('PtlBusy', self.names(page))
        self.assertRegex(text(page), r'\d+ more (?:are|is) hidden\.')
        self.assertIn('Show those attacked too recently (1)', text(page))
        path, status, shown = self.press(browser, page, 'pvp.php?recent=1')
        self.assertEqual(200, status)
        self.assertIn('PtlBusy', self.names(shown))
        self.assertIn('Attacked too recently', text(shown))
        self.assertNotRegex(shown, r'act=attack&amp;name=%d\b' % self.accounts['PtlBusy'], 'nobody can attack them just now')
        self.assertIn('Hide those attacked too recently', text(shown))
        path, status, hidden = self.press(browser, shown, 'pvp.php')
        self.assertNotIn('PtlBusy', self.names(hidden))

    def test_players_with_almost_no_gold_are_hidden_until_the_viewer_asks_and_no_gold_is_printed(self):
        browser, page = self.listing()
        self.assertNotIn('PtlPoor', self.names(page))
        self.assertIn('PtlRich', self.names(page))
        self.assertIn('Show those with almost no gold (1)', text(page))
        path, status, shown = self.press(browser, page, 'pvp.php?purse=1')
        self.assertEqual(200, status)
        self.assertIn('PtlPoor', self.names(shown))
        for body in (page, shown):
            for gold in ('4217', '4,217', '99813', '99,813'):
                self.assertNotIn(gold, body, 'another player\'s gold is never on the page')
        path, status, back = self.press(browser, shown, 'pvp.php')
        self.assertNotIn('PtlPoor', self.names(back))
        # The setting is the line: a purse of exactly the setting is not light, one coin under it is.
        self.query('UPDATE accounts SET gold=? WHERE acctid=?', [int(PURSE), self.accounts['PtlPoor']])
        browser, page = self.listing()
        self.assertIn('PtlPoor', self.names(page))
        self.query('UPDATE accounts SET gold=? WHERE acctid=?', [int(PURSE) - 1, self.accounts['PtlPoor']])
        browser, page = self.listing()
        self.assertNotIn('PtlPoor', self.names(page))

    def test_the_viewer_can_ask_for_both_and_the_links_keep_each_choice(self):
        browser, page = self.listing()
        path, status, one = self.press(browser, page, 'pvp.php?recent=1')
        path, status, both = self.press(browser, one, 'pvp.php?recent=1&purse=1')
        self.assertTrue({'PtlBusy', 'PtlPoor'} <= self.names(both))
        self.assertNotRegex(text(both), r'\d+ more (?:are|is) hidden')
        path, status, only_purse = self.press(browser, both, 'pvp.php?purse=1')
        self.assertIn('PtlPoor', self.names(only_purse))
        self.assertNotIn('PtlBusy', self.names(only_purse))

    def test_dags_open_bounty_shows_with_a_filter_and_a_sort_and_nothing_else_of_it_is_won_or_waiting(self):
        self.bounty(300, 'PtlRich')
        self.bounty(200, 'PtlRich')
        self.bounty(700, 'PtlLowOne')
        self.bounty(4321, 'PtlSameLevel', 2)
        self.bounty(8765, 'PtlHighTwo', 0, '2999-01-01 00:00:00')
        browser, page = self.listing()
        shown = text(page)
        self.assertRegex(page, r'<td>\s*Bounty\s*</td>')
        self.assertIn('Bounties only', shown)
        self.assertIn('Biggest bounty first', shown)
        self.assertRegex(page, r'(?s)Farmboy PtlRich.*?>500<')
        self.assertRegex(page, r'(?s)Farmboy PtlLowOne.*?>700<')
        for number in ('4321', '8765'):
            self.assertNotIn(number, page, 'a bounty already won, or not yet in force, is no price on a head')
        # Usual order: the highest level first, so PtlRich (6) is above PtlLowOne (4).
        self.assertLess(shown.index('Farmboy PtlRich'), shown.index('Farmboy PtlLowOne'))
        path, status, sorted_page = self.press(browser, page, 'pvp.php?sort=bounty')
        self.assertEqual(200, status)
        sorted_text = text(sorted_page)
        self.assertLess(sorted_text.index('Farmboy PtlLowOne'), sorted_text.index('Farmboy PtlRich'), 'the largest bounty (700) first')
        self.assertIn('Back to the usual order', sorted_text)
        # A link works from the page it is on: the earlier page's links are no longer the player's to press.
        browser, page = self.listing()
        path, status, only = self.press(browser, page, 'pvp.php?only=bounty')
        self.assertEqual({'PtlRich', 'PtlLowOne'}, self.names(only))
        self.assertRegex(text(only), r'\d+ more (?:are|is) hidden\.')
        self.assertIn('Show everyone', text(only))
        path, status, everyone = self.press(browser, only, 'pvp.php')
        self.assertIn('PtlSameLevel', self.names(everyone))

    def test_there_is_no_bounty_column_without_dag_or_without_an_open_bounty(self):
        self.bounty(300, 'PtlRich')
        self.query("UPDATE modules SET active=0 WHERE modulename='dag'")
        browser, page = self.listing()
        for word in ('Bounty', 'Bounties only', 'Biggest bounty first', '300'):
            self.assertNotIn(word, text(page))
        self.assertIn('PtlRich', self.names(page))
        # Dag is back, but the only bounty is already won: no column, and a stale link narrows nothing.
        self.query("UPDATE modules SET active=1 WHERE modulename='dag'")
        self.query('DELETE FROM bounty')
        self.bounty(300, 'PtlRich', 2)
        browser, page = self.listing()
        for word in ('Bounty', 'Bounties only', 'Biggest bounty first'):
            self.assertNotIn(word, text(page))
        self.allow(VIEWER, 'pvp.php?only=bounty&sort=bounty')
        hops = self.follow(browser, 'pvp.php?only=bounty&sort=bounty')
        self.assertEqual(200, hops[-1][1])
        self.assertIn('PtlRich', self.names(hops[-1][3]), 'no bounty to narrow to, so everyone')

    def test_a_list_value_of_any_other_shape_or_on_any_other_request_is_refused(self):
        browser, page = self.listing()
        for url in ('pvp.php?recent=2', 'pvp.php?purse=yes', 'pvp.php?only=Bounty!', 'pvp.php?sort=' + 'a' * 21, 'pvp.php?recent[]=1'):
            self.allow(VIEWER, url)
            hops = self.follow(browser, url)
            self.assertEqual(400, hops[-1][1], url)
        # The values belong to the list: an attack or a fight takes none of them.
        url = f"pvp.php?act=attack&name={self.accounts['PtlLowOne']}&recent=1"
        self.allow(VIEWER, url)
        self.assertEqual(400, self.follow(browser, url)[-1][1])
        self.allow(VIEWER, 'pvp.php?op=fight&purse=1')
        self.assertEqual(400, self.follow(browser, 'pvp.php?op=fight&purse=1')[-1][1])


if __name__ == '__main__':
    unittest.main()
