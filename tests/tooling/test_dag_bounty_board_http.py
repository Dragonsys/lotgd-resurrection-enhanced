"""Bounties are collected at Dag Durnick's table, and Dag keeps a bounty board (maintenance task 113, issue #40;
docs/MAINT113-20261218.md).

A PvP win marks the loser's open bounties as won and pays nothing: the player collects them at Dag's table. His page
offers "Collect your bounties" only when the player has something to collect; that page lists the bounties and their
total and holds a POST form with a one-use token, so a replayed form is refused in the game's frame and pays nothing.
The bounty board, reached from Dag's table, shows Most wanted, Most notorious, Inn attackers and Gold hoarders (gold in
hand only, as a band), leaves out staff and locked accounts, says so when a section is empty, and is switched off by a
setting.

The tests take the player's path: they sign in through the home page's form, press the village's Inn, Dag's link and the
pages' own links, submit the page's own form and follow every redirect by its Location header. They take
test_player_questions_http.py's fixture: the server runs on a symlinked copy of the tree with its own configuration file,
on the installed test database the shard's install left, with mail going to a capture. Every synthetic row carries MARKER,
or belongs to the class's accounts, and is removed; the settings and modules a test changes are put back. Each test fails
at 684d22c, where a win paid the bounty and Dag had no board.
"""
import contextlib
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

HUNTER, PREY, RICH, STAFFER, LOCKED = 'DagBoardHunter', 'DagBoardPrey', 'DagBoardRich', 'DagBoardStaffer', 'DagBoardLocked'
MARKER = 'db113-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
MODULES = ('dag',)
SETTINGS = ('pvp', 'innname')
SECTIONS = ('Most wanted', 'Most notorious', 'Inn attackers', 'Gold hoarders')
EMPTY = ('Nobody has a price on their head right now.', 'Nobody has made a name for themselves yet.',
         'Nobody has crept into a room at night.', 'Nobody is carrying a heavy purse.')


class DagBountyBoardHttpTests(game_clock.ClockPinned):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-dag-board-')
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
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: int(row['active']) for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?)', list(MODULES))}
            cls.query('UPDATE modules SET active=1 WHERE modulename IN (?)', list(MODULES))
            cls.settings = {key: [row['value'] for row in cls.query('SELECT value FROM settings WHERE setting=?', [key])] for key in SETTINGS}
            for login, flags in ((HUNTER, 0), (PREY, 0), (RICH, 0), (STAFFER, cls.flags['SU_EDIT_USERS']), (LOCKED, 0)):
                cls.accounts[login] = cls.make_account(login, flags)
            cls.query('UPDATE accounts SET locked=1 WHERE acctid=?', [cls.accounts[LOCKED]])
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
                cls.query("DELETE FROM module_settings WHERE modulename='dag' AND setting='boardshow'")
                for key, values in cls.settings.items():
                    cls.query('DELETE FROM settings WHERE setting=?', [key])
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
        """Puts the class's accounts and the rows the tests made back as they were."""
        mine = list(cls.accounts.values())
        marks = ','.join('?' * len(mine))
        cls.query(f'DELETE FROM bounty WHERE target IN ({marks}) OR setter IN ({marks}) OR winner IN ({marks})', mine * 3)
        cls.query(f"DELETE FROM module_userprefs WHERE modulename='dag' AND userid IN ({marks})", mine)
        cls.query("DELETE FROM news WHERE newstext LIKE '%gold in bounties from Dag%'")
        cls.query(f"UPDATE accounts SET gold=50,goldinbank=0,locked=0,restorepage='village.php' WHERE acctid IN ({marks}) AND acctid<>?", mine + [cls.accounts[LOCKED]])
        cls.query('UPDATE accounts SET locked=1 WHERE acctid=?', [cls.accounts[LOCKED]])
        cls.query("DELETE FROM module_settings WHERE modulename='dag' AND setting='boardshow'")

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

    def bounty(self, amount, target, status=0, winner=0, setter=0):
        self.query("INSERT INTO bounty (amount,target,setter,setdate,status,winner,windate) VALUES (?,?,?,'2020-01-01 00:00:00',?,?,?)",
                   [amount, target, setter, status, winner, '2020-01-02 00:00:00' if status else None])

    def gold(self, login):
        return int(self.query('SELECT gold FROM accounts WHERE acctid=?', [self.accounts[login]])[0]['gold'])

    def dag(self, login=HUNTER):
        """Signs the player in and walks to Dag Durnick's table through the village's Inn: (browser, Dag's page)."""
        browser, village = self.sign_in(login)
        path, status, inn = self.press(browser, village, 'inn.php')
        self.assertEqual(200, status)
        path, status, page = self.press(browser, inn, 'runmodule.php?module=dag')
        self.assertEqual(200, status)
        return browser, page

    def test_dags_table_offers_the_collection_only_when_something_waits(self):
        """Without a won bounty Dag's page has no "Collect your bounties"; with one it names the gold waiting, and the
        page behind the choice lists the bounties and their total."""
        hunter, prey = self.accounts[HUNTER], self.accounts[PREY]
        browser, page = self.dag()
        self.assertNotIn('Collect your bounties', text(page))
        self.assertIn('The bounty board', text(page))
        # Another player's won bounty, and an open one, are not the hunter's to collect.
        self.bounty(900, prey, 2, self.accounts[RICH])
        self.bounty(400, prey)
        path, status, inn = self.press(browser, page, 'inn.php')
        path, status, page = self.press(browser, inn, 'runmodule.php?module=dag')
        self.assertNotIn('Collect your bounties', text(page))
        self.bounty(300, prey, 2, hunter)
        self.bounty(200, prey, 2, hunter)
        path, status, inn = self.press(browser, page, 'inn.php')
        path, status, page = self.press(browser, inn, 'runmodule.php?module=dag')
        self.assertIn('Collect your bounties', text(page))
        self.assertIn('500 gold', text(page))
        path, status, owed = self.press(browser, page, 'runmodule.php?module=dag&op=owed')
        self.assertEqual(200, status)
        listing = text(owed)
        self.assertRegex(owed, r'<input type=.submit. class=.button. value="Collect 500 gold">')
        for expected in ('Bounties you won', 'Farmboy ' + PREY, '300', '200', '500 gold'):
            self.assertIn(expected, listing)
        self.assertNotIn('900', listing)
        self.assertEqual(50, self.gold(HUNTER))

    def test_collecting_pays_once_and_a_replayed_form_is_refused_in_the_frame(self):
        hunter, prey = self.accounts[HUNTER], self.accounts[PREY]
        self.bounty(300, prey, 2, hunter)
        self.bounty(200, prey, 2, hunter)
        self.bounty(900, prey, 2, self.accounts[RICH])
        browser, page = self.dag()
        path, status, owed = self.press(browser, page, 'runmodule.php?module=dag&op=owed')
        action, fields = self.form(owed, lambda target: target == 'runmodule.php?module=dag&op=collect')
        self.assertIn('action_token', fields)
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1])
        paid = text(hops[-1][3])
        self.assertIn('500 gold', paid)
        self.assertEqual(550, self.gold(HUNTER))
        self.assertEqual(('1', '1'), tuple(r['status'] for r in self.query('SELECT status FROM bounty WHERE winner=? ORDER BY bountyid', [hunter])))
        self.assertEqual(['2'], [r['status'] for r in self.query('SELECT status FROM bounty WHERE winner=?', [self.accounts[RICH]])])
        self.assertEqual(1, self.count("SELECT COUNT(*) AS n FROM news WHERE newstext LIKE '%gold in bounties from Dag%'"))
        # The same form again, as a browser sends it: the page it came from is gone, so the game's navigation check turns it back
        # to the game's own page, and nothing is paid.
        hops = self.follow(browser, action, fields)
        self.assertEqual('badnav.php', hops[-1][0])
        self.assertEqual(550, self.gold(HUNTER))
        # The same form again before the navigation moved on (a double press): its token is spent, so it is refused in the frame
        # with the way back, and pays nothing.
        url = 'runmodule.php?module=dag&op=collect'
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(url), url), hunter])
        hops = self.follow(browser, action, fields)
        self.assertEqual(409, hops[-1][1])
        self.assertIn('That action has expired', text(hops[-1][3]))
        self.assertRegex(hops[-1][3], r'href="(?:village|badnav)\.php')
        self.assertEqual(550, self.gold(HUNTER))
        self.assertEqual(1, self.count("SELECT COUNT(*) AS n FROM news WHERE newstext LIKE '%gold in bounties from Dag%'"))
        # Nothing was marked collected twice.
        self.assertEqual(['1', '1'], [r['status'] for r in self.query('SELECT status FROM bounty WHERE winner=? ORDER BY bountyid', [hunter])])
        # Signed in again, nothing waits: no choice to collect, and nothing more is paid.
        browser, page = self.dag()
        self.assertNotIn('Collect your bounties', text(page))
        self.assertEqual(550, self.gold(HUNTER))

    @contextlib.contextmanager
    def empty_board(self):
        """The rows other tests may have left that the board lists (open bounties, notoriety and inn attack counts, gold in hand of
        a thousand or more) put aside for the block, and back after it."""
        mine = list(self.accounts.values())
        marks = ','.join('?' * len(mine))
        bounties = [r['bountyid'] for r in self.query(f'SELECT bountyid FROM bounty WHERE status=0 AND target NOT IN ({marks})', mine)]
        prefs = self.query("SELECT setting,userid,value FROM module_userprefs WHERE modulename='dag' AND setting IN ('notoriety','innattacks')")
        golds = self.query(f'SELECT acctid,gold FROM accounts WHERE gold>=1000 AND acctid NOT IN ({marks})', mine)
        try:
            for bounty in bounties:
                self.query('UPDATE bounty SET status=1 WHERE bountyid=?', [bounty])
            self.query("DELETE FROM module_userprefs WHERE modulename='dag' AND setting IN ('notoriety','innattacks')")
            for row in golds:
                self.query('UPDATE accounts SET gold=0 WHERE acctid=?', [row['acctid']])
            yield
        finally:
            for bounty in bounties:
                self.query('UPDATE bounty SET status=0 WHERE bountyid=?', [bounty])
            for row in prefs:
                self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('dag',?,?,?)", [row['setting'], row['userid'], row['value']])
            for row in golds:
                self.query('UPDATE accounts SET gold=? WHERE acctid=?', [row['gold'], row['acctid']])

    def test_the_board_names_every_section_and_says_when_one_is_empty(self):
        with self.empty_board():
            browser, page = self.dag()
            path, status, board = self.press(browser, page, 'runmodule.php?module=dag&op=board')
        self.assertEqual(200, status)
        shown = text(board)
        for section in SECTIONS:
            self.assertIn(section, shown)
        for line in EMPTY:
            self.assertIn(line, shown)
        self.assertRegex(board, r"class='rz-grid rz-fit'")
        # The way back to Dag's table.
        self.assertRegex(board, r'href="runmodule\.php\?module=dag[&"]')

    def test_the_board_lists_players_by_bounty_notoriety_inn_attacks_and_gold_in_hand_only(self):
        prey, rich, staffer, locked = self.accounts[PREY], self.accounts[RICH], self.accounts[STAFFER], self.accounts[LOCKED]
        self.bounty(500, prey)
        self.bounty(5000, staffer)
        self.bounty(5000, locked)
        self.bounty(700, rich, 2, prey)
        for who, notoriety, attacks in ((prey, 6, 0), (rich, 3, 2), (staffer, 99, 99), (locked, 99, 99)):
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('dag','notoriety',?,?),('dag','innattacks',?,?)",
                       [who, str(notoriety), who, str(attacks)])
        self.query('UPDATE accounts SET gold=12345,goldinbank=0 WHERE acctid=?', [rich])
        self.query('UPDATE accounts SET gold=300,goldinbank=9000000 WHERE acctid=?', [prey])
        self.query('UPDATE accounts SET gold=900000 WHERE acctid IN (?,?)', [staffer, locked])
        browser, page = self.dag()
        path, status, board = self.press(browser, page, 'runmodule.php?module=dag&op=board')
        shown = text(board)
        section = lambda name, following: shown[shown.index(name):shown.index(following)] if following else shown[shown.index(name):]
        wanted = section('Most wanted', 'Most notorious')
        notorious = section('Most notorious', 'Inn attackers')
        inn = section('Inn attackers', 'Gold hoarders')
        hoarders = section('Gold hoarders', None)
        self.assertIn('Farmboy ' + PREY, wanted)
        self.assertIn('500', wanted)
        self.assertNotIn('Farmboy ' + RICH, wanted, 'a bounty already won is no price on a head')
        self.assertLess(notorious.index(PREY), notorious.index(RICH))
        self.assertIn(RICH, inn)
        self.assertNotIn(PREY, inn, 'no inn attacks: not listed')
        self.assertIn('Farmboy ' + RICH, hoarders)
        self.assertIn('over 10,000 gold', hoarders)
        self.assertNotIn('12,345', shown)
        self.assertNotIn('12345', shown)
        self.assertRegex(board, r'<th scope=.col.>Rank</th>')
        self.assertNotIn(PREY, hoarders, 'bank gold is not gold in hand, and 300 is below the lowest band')
        self.assertNotIn('9,000,000', shown)
        for hidden in (STAFFER, LOCKED):
            self.assertNotIn(hidden, shown)
        for line in EMPTY:
            self.assertNotIn(line, shown)

    def test_the_board_can_be_switched_off(self):
        self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('dag','boardshow','0') ON DUPLICATE KEY UPDATE value='0'")
        browser, page = self.dag()
        self.assertNotIn('The bounty board', text(page))
        self.assertNotRegex(page, r'op=board')
        self.query("DELETE FROM module_settings WHERE modulename='dag' AND setting='boardshow'")
        browser, page = self.dag()
        self.assertIn('The bounty board', text(page))


if __name__ == '__main__':
    unittest.main()
