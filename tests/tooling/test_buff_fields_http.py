"""A buff text holding a word in angle brackets no longer stops the player's pages (maintenance task 22;
docs/MAINT22-20261204.md).

Jim's brief, DO 8 (task 21's "found, not changed" item 4): calculate_buff_fields() (lib/buffs.php), which page_header()
runs on every page, reads a buff field holding a word in angle brackets only through \\Resurrection\\Game\\Expression, the
expressions the bundled game ships. A text holding one, such as a name with <b>, threw "Unsupported game expression.",
and every page the player opened stopped while the buff lasted. Now such a text keeps its text as written, the buff's
other fields are worked out as before, and one debug log line names the buff. A number field the game cannot read never
gets that far: the buff schema refuses it where a buff is applied or read (tests/unit/ModuleCertificationTest.php shows
both cases from the inside).

TESTS 4: a player whose buff's name holds <b> signs in through the home page's form and presses the village's own links,
the forest and back, following every redirect by its Location header. Each page answers; the character panel shows the
name as written and the defense the buff's expression works out; the debug log has one line naming the buff for the
visit; nothing reaches the error log. The server runs on a symlinked copy of the tree with its own configuration file, on
the installed test database the shard's install left, with mail going to a capture; the account is the class's own and
is removed. The test fails at 8750686, where the sign-in's first page stopped.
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

PLAYER = 'BuffFieldsPlayer'
# The buff: a name holding <b>, the expression the bundled game ships for a defense bonus (1 + (1 + floor(level / 5)) /
# defense: 1.2 at level 5 with defense 10), and plain texts.
EXPRESSION = '(<defense>?(1+((1+floor(<level>/5))/<defense>)):0)'
NAME = '`!Holy Shield <b>bold</b>'


class BuffFieldsHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form, press = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form, \
        home.StaffHomeHttpTests.press
    sign_in = home.StaffHomeHttpTests.sign_in

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-buff-fields-')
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
        cls.accounts = {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts[PLAYER] = cls.make_account(PLAYER, 0)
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
                for acctid in cls.accounts.values():
                    cls.query('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid])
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

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            self.assertEqual([], [line for line in log.read().splitlines() if line.strip()])

    def buff_list(self, buffs):
        """A buff list as the game stores it (PHP's serialize())."""
        return self.php_eval('echo serialize(json_decode(' + json.dumps(json.dumps(buffs)) + ', true));')

    def panel(self, page):
        """The character panel's Defense line, as text, and whether the buff's name shows as written."""
        # A stat row since issue #94 (a tile until then).
        defense = re.search(r'<span class="rz-equiprow-label">(?:<[^>]*>)*Defense</span><span class="rz-equiprow-value">(.*?)</span></div>', page, re.S)
        self.assertIsNotNone(defense, text(page)[:800])
        return re.sub(r'\s+', '', text(defense.group(1))), 'Holy Shield <b>bold</b>' in page

    def test_a_buff_whose_name_holds_a_word_in_angle_brackets_no_longer_stops_a_page(self):
        """The player's buff "Holy Shield <b>bold</b>" (3 rounds, a defense bonus by the bundled expression, a plain round
        message) stays on while they sign in and open the village, the forest and the village again: every page answers,
        the panel shows the name as written and the defense the expression works out (10, +2), one debug log line names
        the buff, and nothing reaches the error log. At 8750686 the sign-in's first page stopped on the name's <b>."""
        acctid = self.accounts[PLAYER]
        buffs = {'shield': {'name': NAME, 'rounds': 3, 'defmod': EXPRESSION, 'roundmsg': 'The shield glows.', 'wearoff': 'The shield fades.',
                            'schema': 'module-test'}}
        self.query("UPDATE accounts SET bufflist=?,level=5,defense=10,attack=10,alive=1,hitpoints=50,maxhitpoints=50,turns=10 WHERE acctid=?",
                   [self.buff_list(buffs), acctid])
        self.query('DELETE FROM debuglog WHERE actor=?', [acctid])
        browser, village = self.sign_in(PLAYER)
        self.assertEqual(('10+2', True), self.panel(village))
        path, status, forest = self.press(browser, village, 'forest.php')
        self.assertEqual(200, status, text(forest)[:600])
        self.assertEqual(('10+2', True), self.panel(forest))
        path, status, village = self.press(browser, forest, 'village.php')
        self.assertEqual(200, status)
        self.assertEqual(('10+2', True), self.panel(village))
        self.assertEqual(['Buff shield (Holy Shield <b>bold</b>): a text holding a word in angle brackets, kept as written: name.'],
                         [row['message'] for row in self.query('SELECT message FROM debuglog WHERE actor=? ORDER BY id', [acctid])])
        # The stored list keeps the buff as written: the name, and the expression the next page works out again.
        stored = self.php_eval('echo json_encode(unserialize(' + json.dumps(self.query('SELECT bufflist FROM accounts WHERE acctid=?', [acctid])[0]['bufflist'])
                               + ', ["allowed_classes" => false]));')
        shield = json.loads(stored)['shield']
        self.assertEqual((NAME, EXPRESSION, 3), (shield['name'], shield['defmod'], shield['rounds']))


if __name__ == '__main__':
    unittest.main()
