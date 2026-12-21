"""A module's own preferences save from Preferences (maintenance task 25; docs/MAINT25-20261207.md).

A module declares preferences in `_getmoduleinfo()`'s `prefs` with names that start `user_` (or `check_`), as in 1.1.2,
and Preferences shows them under the module's title. Since Phase 3 prefs.php refused every posted one with "Unsupported
user preference descriptor.", so the page showed a form that could not be saved: a player pressing Save got the 400
page and nothing was kept. Now each value is checked against the type the page showed (lib/prefs_module.php) and saved.

TESTS 1: a player signs in, opens Preferences from the village, and finds the fixture module's two preferences with
their defaults. Saving the form with new values keeps them, and the page shows them again; a value outside its declared
range is refused with the page's "not valid" refusal and changes nothing; nothing reaches the error log. The server runs
on a symlinked copy of the tree whose modules folder adds the fixture, with its own configuration file, on the installed
test database the shard's install left, with mail going to a capture; the account and the module's rows are the class's
own and are removed. The test fails at 6d7b2f0, where the first save was refused.
"""
import json
import os
from pathlib import Path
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

PLAYER = 'ModulePrefsPlayer'
MODULE = 'resurrectionprefshttp'
FIXTURE = """<?php
function %(m)s_getmoduleinfo(){ return ["name"=>"Prefs fixture","version"=>"1.0","author"=>"Synthetic","category"=>"Tests","prefs"=>[
    "Fixture preferences,title",
    "user_flag"=>"Show the fixture banner,bool|0",
    "user_count"=>"How many lines,int,1,10|3",
    "internal"=>"Internal counter,int|0",
]]; }
function %(m)s_install(){ return true; }
""" % {'m': MODULE}


class ModulePrefsHttpTests(game_clock.ClockPinned):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-module-prefs-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'modules'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        # The game's modules, and the fixture beside them, in the copy only.
        modules = cls.tree / 'modules'
        modules.mkdir()
        for entry in (ROOT / 'modules').iterdir():
            os.symlink(entry, modules / entry.name)
        (modules / (MODULE + '.php')).write_text(FIXTURE)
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
            cls.remove_module()
            cls.query('INSERT INTO modules (modulename,formalname,active,version,infokeys) VALUES (?,?,1,?,?)',
                      [MODULE, 'Prefs fixture', '1.0', '|name|version|author|category|prefs|'])
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def remove_module(cls):
        for table in ('module_userprefs', 'module_hooks', 'modules'):
            cls.query('DELETE FROM ' + table + ' WHERE modulename=?', [MODULE])

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                cls.remove_module()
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

    def stored(self):
        rows = self.query('SELECT setting,value FROM module_userprefs WHERE modulename=? AND userid=? ORDER BY setting', [MODULE, self.accounts[PLAYER]])
        return {row['setting']: row['value'] for row in rows}

    def module_fields(self, page):
        """The save form's action and fields, and the fixture's fields among them."""
        action, fields = self.form(page, lambda target: target == 'prefs.php?op=save')
        return action, fields, {name: value for name, value in fields.items() if name.startswith(MODULE + '___')}

    def test_a_player_saves_a_modules_preferences(self):
        """The player opens Preferences from the village: the fixture's title and its two user_ preferences show with their
        defaults (No, 3) and its internal counter does not. Saving Yes and 7 keeps both, and Preferences shows them again.
        Saving 11, outside 1 to 10, is refused as not valid and keeps 7. At 6d7b2f0 the first save was the 400 page
        "Unsupported user preference descriptor." and nothing was kept."""
        browser, village = self.sign_in(PLAYER)
        path, status, prefs = self.press(browser, village, 'prefs.php')
        self.assertEqual(200, status, text(prefs)[:600])
        self.assertIn('Fixture preferences', prefs)
        action, fields, mine = self.module_fields(prefs)
        self.assertEqual({MODULE + '___user_flag': '0', MODULE + '___user_count': '3'}, mine)
        hops = self.follow(browser, action, {**fields, MODULE + '___user_flag': '1', MODULE + '___user_count': '7'})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertIn('Settings Saved', text(hops[-1][3]))
        self.assertEqual({'user_count': '7', 'user_flag': '1'}, self.stored())
        _, _, again = self.module_fields(hops[-1][3])
        self.assertEqual({MODULE + '___user_flag': '1', MODULE + '___user_count': '7'}, again)
        action, fields, _ = self.module_fields(hops[-1][3])
        hops = self.follow(browser, action, {**fields, MODULE + '___user_count': '11'})
        self.assertEqual(400, hops[-1][1])
        self.assertIn('Your preferences were not saved: a value is not valid. Nothing was changed.', text(hops[-1][3]))
        self.assertEqual({'user_count': '7', 'user_flag': '1'}, self.stored())


if __name__ == '__main__':
    unittest.main()
