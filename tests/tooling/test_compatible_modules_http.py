"""Modules from the compatible list install from the module manager (maintenance task 26; docs/MAINT26-20261207.md).

Before task 26 only the 24 bundled modules installed: any other file in modules/ was listed as "Not a bundled module"
and refused. Now a module on the compatible list (lib/compatible-modules.json, Dragonsys/lotgd-modules's list of its
tested converted modules, copied in at each release since maintenance task 53) installs when every listed PHP file of a listed version is in the game folder with its listed
SHA-256; the check reads the files before any of them is loaded.

TESTS 1: a staff member with the module manager flag opens Modules from the staff home and its "Not installed" filter.
The listed fixture whose files match has an Install button, and installing it records its listed version, inactive. The
listed fixture whose file was changed (same version, one more line) is shown as not installable with the reason, is
never loaded, and a request that names it anyway is refused (400) with nothing installed. The server runs on a
symlinked copy of the tree whose modules folder adds the two fixtures and whose lib folder has a compatible list naming
them, with its own configuration file, on the installed test database the shard's install left, with mail going to a
capture; the account and the modules' rows are the class's own and are removed. The test fails at ef29235, where the
matching fixture was "Not a bundled module" with no Install button.
"""
import hashlib
import html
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

STAFF = 'CompatibleModulesStaff'
GOOD = 'resurrectioncompatgood'
CHANGED = 'resurrectioncompatchanged'
SU_MANAGE_MODULES = 65536


def fixture(module, signal):
    return ("<?php\nfile_put_contents(%s, %s, FILE_APPEND);\n"
            "function %s_getmoduleinfo(){ return ['name'=>'Compatible fixture %s','version'=>'1.0','author'=>'Synthetic','category'=>'Tests']; }\n"
            "function %s_install(){ return true; }\nfunction %s_uninstall(){ return true; }\n"
            % (json.dumps(str(signal)), json.dumps(module + '\n'), module, module, module, module))


def fingerprint(contents):
    return hashlib.sha256(contents.replace('\r\n', '\n').encode()).hexdigest()


class CompatibleModulesHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form, press = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form, \
        home.StaffHomeHttpTests.press
    sign_in, staff_home = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.staff_home

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-compatible-modules-')
        work = Path(cls.work.name)
        os.chmod(work, 0o755)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'modules', 'lib'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        # The game's modules and lib, with the two fixtures and a compatible list naming them, in the copy only.
        cls.signal = work / 'loaded.txt'
        cls.signal.touch()
        os.chmod(cls.signal, 0o666)
        modules = cls.tree / 'modules'
        modules.mkdir()
        for entry in (ROOT / 'modules').iterdir():
            os.symlink(entry, modules / entry.name)
        good = fixture(GOOD, cls.signal)
        changed = fixture(CHANGED, cls.signal)
        (modules / (GOOD + '.php')).write_text(good)
        (modules / (CHANGED + '.php')).write_text(changed + '// changed after testing\n')
        lib = cls.tree / 'lib'
        lib.mkdir()
        for entry in (ROOT / 'lib').iterdir():
            if entry.name != 'compatible-modules.json':
                os.symlink(entry, lib / entry.name)
        listed = {GOOD: fingerprint(good), CHANGED: fingerprint(changed)}
        (lib / 'compatible-modules.json').write_text(json.dumps({'format': 1, 'modules': {
            m: [{'version': '1.0', 'commit': 'a' * 40, 'min_game': '1.5.0', 'files': {'modules/%s.php' % m: h}}]
            for m, h in sorted(listed.items())}}, indent=2) + '\n')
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
            cls.accounts[STAFF] = cls.make_account(STAFF, SU_MANAGE_MODULES)
            cls.remove_modules()
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def remove_modules(cls):
        for module in (GOOD, CHANGED):
            for table in ('module_settings', 'module_hooks', 'modules'):
                cls.query('DELETE FROM ' + table + ' WHERE modulename=?', [module])

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                cls.remove_modules()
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

    def installed(self, module):
        rows = self.query('SELECT active,version FROM modules WHERE modulename=?', [module])
        return rows[0] if rows else None

    def test_a_listed_module_whose_files_match_installs_and_a_changed_one_does_not(self):
        """The Not installed list offers Install for the matching fixture and names why the changed one cannot be
        installed; the matching one installs as version 1.0, inactive; a request naming the changed one is refused and
        its file never runs. At ef29235 the matching fixture was "Not a bundled module", with no Install button."""
        browser, _, staff = self.staff_home(STAFF)
        _, status, modules = self.press(browser, staff, 'modules.php')
        self.assertEqual(200, status, text(modules)[:600])
        _, status, page = self.press(browser, modules, 'modules.php?show=uninstalled')
        self.assertEqual(200, status, text(page)[:600])
        self.assertIn(CHANGED + '.php', page)
        self.assertIn('On the compatible module list, but its files are not those of the tested version (1.0)', text(page))
        self.assertNotIn("value='" + CHANGED + "'", page)
        self.assertNotIn(CHANGED, self.signal.read_text())
        action, fields = self.form(page, lambda target: 'op=install' in html.unescape(target) and 'module=' + GOOD in html.unescape(target))
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertIn('Module installed. It is not yet active.', text(hops[-1][3]))
        self.assertEqual({'active': '0', 'version': '1.0'}, {k: str(v) for k, v in self.installed(GOOD).items()})
        # The list's own form, naming the changed fixture: refused before anything changes.
        _, status, page = self.press(browser, hops[-1][3], 'modules.php?show=uninstalled')
        self.assertEqual(200, status, text(page)[:600])
        action, fields = self.form(page, lambda target: html.unescape(target).startswith('modules.php?op=mass&cat='))
        status, _, body = browser.request(html.unescape(action), [*fields.items(), ('install', 'Install'), ('module[]', CHANGED)])
        self.assertEqual(400, status, text(body)[:600])
        self.assertIsNone(self.installed(CHANGED))
        self.assertNotIn(CHANGED, self.signal.read_text())


if __name__ == '__main__':
    unittest.main()
