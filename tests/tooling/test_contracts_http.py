"""The daily contracts: a board in the village, collected one by one (maintenance task 115, issue #39;
docs/MAINT115-20261218.md).

The village offers a Contract Board while the module is on, and not while it is off. The board lists the day's contracts
in a table that fits a phone, each with how far the player has got ("3 of 3") and its state in words, and a Collect button
only on a finished one that is not yet collected. Collecting pays gold and experience by level and, on the last contract
of the day, the bonus gem, once. The form is a POST with a one-use token of its own for each contract: a replayed form,
and a form changed to collect another contract, are refused in the game's frame and pay nothing. The dead take no
contracts. A player who has none drawn gets the day's on the first visit to the village.

The tests take the player's path: they sign in through the home page's form, press the village's own link and the
pages' own links, submit the page's own form and follow every redirect by its Location header. They take
test_dag_bounty_board_http.py's fixture: the server runs on a symlinked copy of the tree with its own configuration file,
on the installed test database the shard's install left, with mail going to a capture. The accounts belong to the class
and are removed; the settings and modules a test changes are put back. Each test fails without the module and the three
hooks (forestwin, forestevent, bankdeposit) it listens to beside the ones the game had.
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

PLAYER, DEAD = 'ContractsPlayer', 'ContractsDead'
MODULES = ('contracts', 'dag')
PREFS = ('drawn', 'goals', 'collected', 'bonus', 'bank0', 'p_win', 'p_thrill', 'p_suicide', 'p_event', 'p_bank', 'p_pvp', 'p_bounty')
NAV = r'href="runmodule\.php\?module=contracts(?:&amp;c=[^"]*)?"'
BOARD = 'runmodule.php?module=contracts'
COLLECT = BOARD + '&op=collect'


class ContractsHttpTests(game_clock.ClockPinned):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-contracts-')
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
        cls.modules, cls.accounts = {}, {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: int(row['active']) for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?,?)', list(MODULES))}
            assert set(cls.modules) == set(MODULES), 'the contracts and Dag modules are installed'
            cls.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', list(MODULES))
            for login in (PLAYER, DEAD):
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
        """The class's accounts as a test starts: alive, level 5, 50 gold, no experience and no gems, no contracts drawn."""
        mine = list(cls.accounts.values())
        marks = ','.join('?' * len(mine))
        cls.query(f"DELETE FROM module_userprefs WHERE modulename='contracts' AND userid IN ({marks})", mine)
        cls.query(f"UPDATE accounts SET gold=50,gems=0,experience=100,level=5,alive=1,hitpoints=100,maxhitpoints=100,goldinbank=0,"
                  f"restorepage='village.php' WHERE acctid IN ({marks})", mine)
        cls.query("UPDATE modules SET active=1 WHERE modulename IN ('contracts','dag')")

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

    def day(self, login=PLAYER, **values):
        """Today's contracts for the player as the new day leaves them: goals such as 'win:3,bank:100', the counts p_<kind>."""
        values = {'drawn': '1', 'collected': '', 'bonus': '0', 'bank0': '0', **values}
        for name, value in values.items():
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('contracts',?,?,?)"
                       " ON DUPLICATE KEY UPDATE value=VALUES(value)", [name, self.accounts[login], str(value)])

    def pref(self, name, login=PLAYER):
        rows = self.query("SELECT value FROM module_userprefs WHERE modulename='contracts' AND setting=? AND userid=?", [name, self.accounts[login]])
        return rows[0]['value'] if rows else None

    def purse(self, login=PLAYER):
        row = self.query('SELECT gold,experience,gems FROM accounts WHERE acctid=?', [self.accounts[login]])[0]
        return int(row['gold']), int(row['experience']), int(row['gems'])

    def visit(self, browser, address):
        """Opens a page of the game by its address, as a link on a page the player had open would: the page body."""
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(address), address), self.accounts[PLAYER]])
        hops = self.follow(browser, address)
        self.assertEqual(200, hops[-1][1], address)
        return hops[-1][3]

    def collect_form(self, board, kind):
        """The Collect form of one contract: (action, fields). Each finished contract has its own, with its own token."""
        forms = home.Forms()
        forms.feed(board)
        found = [(target, dict(fields)) for target, fields in forms.forms if target == COLLECT and dict(fields).get('goal') == kind]
        self.assertEqual(1, len(found), [(target, dict(fields).get('goal')) for target, fields in forms.forms])
        return found[0]

    def board(self, login=PLAYER):
        """Signs the player in and walks to the board from the village: (browser, village, board)."""
        browser, village = self.sign_in(login)
        path, status, board = self.press(browser, village, BOARD)
        self.assertEqual(200, status)
        return browser, village, board

    def test_the_village_offers_the_board_only_while_the_module_is_on(self):
        self.day(goals='win:3', p_win='0')
        browser, village = self.sign_in(PLAYER)
        self.assertRegex(village, NAV)
        self.assertIn('Contract Board', text(village))
        self.assertNotIn('to collect', text(village))
        self.query("UPDATE modules SET active=0 WHERE modulename='contracts'")
        browser, village = self.sign_in(PLAYER)
        self.assertNotIn('module=contracts', village)
        self.assertNotIn('Contract Board', text(village))
        self.query("UPDATE modules SET active=1 WHERE modulename='contracts'")
        browser, village = self.sign_in(PLAYER)
        self.assertIn('Contract Board', text(village))

    def test_the_nav_says_how_many_contracts_wait_to_be_collected(self):
        self.day(goals='win:1,pvp:1,event:2', p_win='1', p_pvp='1', p_event='1')
        browser, village = self.sign_in(PLAYER)
        self.assertIn('Contract Board (2 to collect)', text(village))
        self.assertRegex(village, NAV)

    def test_the_first_visit_to_the_village_draws_the_days_contracts(self):
        self.assertIsNone(self.pref('drawn'))
        browser, village = self.sign_in(PLAYER)
        self.assertEqual('1', self.pref('drawn'))
        goals = self.pref('goals').split(',')
        self.assertEqual(3, len(goals), goals)
        self.assertEqual(3, len({goal.split(':')[0] for goal in goals}), 'three different contracts')
        path, status, board = self.press(browser, village, BOARD)
        self.assertEqual(200, status)
        self.assertEqual(3, len(re.findall(r'\d+ of \d+', text(board))), text(board)[-1500:])
        # The next visit does not draw again.
        before = self.pref('goals')
        browser, village = self.sign_in(PLAYER)
        self.assertEqual(before, self.pref('goals'))

    def test_the_board_lists_each_contract_with_its_progress_and_state(self):
        self.day(goals='win:3,bank:100,pvp:1', p_win='3', p_bank='40', p_pvp='0')
        browser, village, board = self.board()
        shown = text(board)
        for expected in ('Win 3 fights in the forest', 'Add 100 gold to your bank balance', 'Win a fight against another player',
                         '3 of 3', '40 of 100', '0 of 1', 'Not done yet', 'Done'):
            self.assertIn(expected, shown)
        self.assertNotIn('Collected', shown)
        self.assertRegex(board, r"class='rz-grid rz-fit'")
        self.assertRegex(board, r"<th scope='col'>Contract</th><th scope='col'>Progress</th><th scope='col'>Status</th>")
        self.assertRegex(board, r"<caption><b>Today(?:'|&#0?39;|&apos;)s contracts</b></caption>")
        # One Collect button, for the finished contract, and it names the contract for a screen reader.
        self.assertEqual(1, len(re.findall(r'<form action=.runmodule\.php\?module=contracts&(?:amp;)?op=collect.', board)), board[-2500:])
        self.assertRegex(board, r'value="Collect" aria-label="Collect the reward for: Win 3 fights in the forest"')
        self.assertIn('Each contract you collect pays 100 gold and 40 experience at your level.', shown)
        self.assertIn('lost when your next new day begins', shown)
        self.assertIn('bonus of 1 gem', shown)
        # The way back to the village.
        self.assertRegex(board, r'href="village\.php(?:\?c=[^"]*)?"')

    def test_a_player_with_no_contract_that_can_be_met_sees_a_plain_board(self):
        self.day(goals='')
        browser, village, board = self.board()
        self.assertIn('There are no contracts on the board for you today.', text(board))
        self.assertNotIn('<table', board.split('There are no contracts')[0].rsplit('The Contract Board', 1)[-1])

    def test_collecting_pays_by_level_once_and_the_last_one_adds_the_bonus_gem(self):
        self.day(goals='win:1,pvp:1,event:2', p_win='1', p_pvp='1', p_event='1')
        browser, village, board = self.board()
        action, fields = self.collect_form(board, 'win')
        self.assertIn('action_token', fields)
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1])
        paid = text(hops[-1][3])
        self.assertIn('100 gold and 40 experience', paid)
        self.assertEqual((150, 140, 0), self.purse())
        self.assertEqual('win', self.pref('collected'))
        self.assertIn('Collected', paid)
        # The same form again (a double press or a replay): its token is spent, so it is refused in the frame with the way
        # back, and pays nothing.
        hops = self.follow(browser, action, fields)
        self.assertEqual(409, hops[-1][1])
        self.assertIn('That action has expired', text(hops[-1][3]))
        self.assertRegex(hops[-1][3], r'href="(?:village|badnav|runmodule)\.php')
        self.assertEqual((150, 140, 0), self.purse())
        self.assertEqual('win', self.pref('collected'))
        # The pvp contract: its own form, its own token.
        board = self.visit(browser, BOARD)
        action, fields = self.collect_form(board, 'pvp')
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1])
        self.assertEqual((250, 180, 0), self.purse(), 'no bonus yet: one contract is not finished')
        # Finish the last one and collect it: the bonus gem comes with it, once.
        self.query("UPDATE module_userprefs SET value='2' WHERE modulename='contracts' AND setting='p_event' AND userid=?", [self.accounts[PLAYER]])
        board = self.visit(browser, BOARD)
        action, fields = self.collect_form(board, 'event')
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1])
        paid = text(hops[-1][3])
        self.assertIn('bonus: 1 gem', paid)
        self.assertEqual((350, 220, 1), self.purse())
        self.assertEqual('1', self.pref('bonus'))
        self.assertEqual({'win', 'pvp', 'event'}, set(self.pref('collected').split(',')))
        # Nothing is left to collect: no button, and the bonus is marked paid.
        board = self.visit(browser, BOARD)
        self.assertNotIn('op=collect', board)
        self.assertIn("Today's bonus is paid.", text(board))
        self.assertEqual((350, 220, 1), self.purse())

    def test_a_form_for_one_contract_cannot_collect_another(self):
        self.day(goals='win:1,pvp:1', p_win='1', p_pvp='1')
        browser, village, board = self.board()
        action, fields = self.collect_form(board, 'win')
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(COLLECT), COLLECT), self.accounts[PLAYER]])
        hops = self.follow(browser, action, dict(fields, goal='pvp'))
        self.assertEqual(409, hops[-1][1])
        self.assertIn('That action has expired', text(hops[-1][3]))
        self.assertEqual((50, 100, 0), self.purse())
        self.assertEqual('', self.pref('collected'))
        # A field the form never had is refused too.
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(COLLECT), COLLECT), self.accounts[PLAYER]])
        hops = self.follow(browser, action, dict(fields, gold='99999'))
        self.assertEqual(400, hops[-1][1])
        self.assertEqual((50, 100, 0), self.purse())

    def test_the_bonus_is_off_when_the_setting_is_zero(self):
        self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('contracts','bonusgems','0') ON DUPLICATE KEY UPDATE value='0'")
        try:
            self.day(goals='win:1', p_win='1')
            browser, village, board = self.board()
            self.assertNotIn('bonus of', text(board))
            action, fields = self.form(board, lambda target: target == COLLECT)
            hops = self.follow(browser, action, fields)
            self.assertEqual(200, hops[-1][1])
            self.assertEqual((150, 140, 0), self.purse())
        finally:
            self.query("DELETE FROM module_settings WHERE modulename='contracts' AND setting='bonusgems'")

    def test_the_dead_take_no_contracts(self):
        self.day(DEAD, goals='win:1', p_win='1')
        browser, village = self.sign_in(DEAD)
        self.query('UPDATE accounts SET alive=0,hitpoints=0 WHERE acctid=?', [self.accounts[DEAD]])
        for path in (BOARD, COLLECT):
            self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(path), path), self.accounts[DEAD]])
            hops = self.follow(browser, path, {'goal': 'win'} if path == COLLECT else None)
            self.assertEqual(409, hops[-1][1], path)
            self.assertIn('The dead take no contracts', text(hops[-1][3]))
            self.assertRegex(hops[-1][3], r'href="shades\.php')
        self.assertEqual((50, 100, 0), self.purse(DEAD))
        self.assertEqual('', self.pref('collected', DEAD))

    def test_a_deposit_at_the_bank_counts_for_the_bank_contract(self):
        """The bank's own deposit page fires bankdeposit: the contract counts the gold, up to the balance's rise."""
        self.day(goals='bank:100', p_bank='0')
        self.query('UPDATE accounts SET gold=500,goldinbank=0 WHERE acctid=?', [self.accounts[PLAYER]])
        browser, village = self.sign_in(PLAYER)
        path, status, bank = self.press(browser, village, 'bank.php')
        self.assertEqual(200, status)
        path, status, page = self.press(browser, bank, 'bank.php?op=deposit')
        self.assertEqual(200, status)
        action, fields = self.form(page, lambda target: target == 'bank.php?op=depositfinish')
        hops = self.follow(browser, action, dict(fields, amount='60'))
        self.assertEqual(200, hops[-1][1])
        self.assertEqual((440, 60), tuple(int(v) for v in self.query('SELECT gold,goldinbank FROM accounts WHERE acctid=?',
                                                                      [self.accounts[PLAYER]])[0].values()))
        self.assertEqual('60', self.pref('p_bank'))
        # The board shows it.
        browser, village = self.sign_in(PLAYER)
        path, status, board = self.press(browser, village, BOARD)
        self.assertIn('60 of 100', text(board))

    def test_a_forest_search_that_draws_an_event_counts_for_the_event_contract(self):
        """forestevent fires when the search draws the event, and not when the player returns to the event waiting."""
        self.day(goals='event:3,win:2', p_event='0', p_win='0')
        saved = {row['setting']: row['value'] for row in self.query("SELECT setting,value FROM settings WHERE setting='forestchance'")}
        before = {row['modulename']: int(row['active']) for row in self.query("SELECT modulename,active FROM modules WHERE modulename='darkhorse'")}
        self.query("UPDATE modules SET active=1 WHERE modulename='darkhorse'")
        self.query("INSERT INTO settings (setting,value) VALUES ('forestchance','100') ON DUPLICATE KEY UPDATE value='100'")
        self.query("UPDATE accounts SET specialinc='',specialmisc='',badguy='',turns=10,forestdry=0 WHERE acctid=?", [self.accounts[PLAYER]])
        try:
            browser, village = self.sign_in(PLAYER)
            path, status, forest = self.press(browser, village, 'forest.php')
            self.assertEqual(200, status)
            path, status, page = self.press(browser, forest, 'forest.php?op=search')
            action, fields = self.form(page, lambda target: target == 'forest.php?op=search')
            hops = self.follow(browser, action, fields)
            self.assertEqual(200, hops[-1][1])
            self.assertEqual('module:darkhorse', self.query('SELECT specialinc FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0]['specialinc'])
            self.assertEqual(('1', '0'), (self.pref('p_event'), self.pref('p_win')))
            # Back to the forest while the event waits: no new search, so no new count.
            self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:10:"forest.php";b:1;}', self.accounts[PLAYER]])
            hops = self.follow(browser, 'forest.php')
            self.assertEqual(200, hops[-1][1])
            self.assertEqual('1', self.pref('p_event'))
        finally:
            for name, active in before.items():
                self.query('UPDATE modules SET active=? WHERE modulename=?', [active, name])
            self.query("DELETE FROM settings WHERE setting='forestchance'")
            for value in saved.values():
                self.query("INSERT INTO settings (setting,value) VALUES ('forestchance',?)", [value])
            self.query("UPDATE accounts SET specialinc='',specialmisc='',badguy='',turns=10,forestdry=0 WHERE acctid=?", [self.accounts[PLAYER]])


if __name__ == '__main__':
    unittest.main()
