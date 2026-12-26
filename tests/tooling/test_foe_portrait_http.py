"""A module's own picture for its own foe on a real fight page (maintenance task 138, issue #212; docs/MAINT138-20261221.md).

The `creatureportrait` hook could only name one of the fallback types. A module may now set `src` to a picture it ships
itself, a WebP or PNG under assets/ (at most 400 KB, 64 to 2048 pixels each way, an image by its contents), and the
fight page shows it on the foe's card at the portrait's size, with a versioned URL on the game's own origin, which the
Content Security Policy's `img-src 'self'` allows. Anything else leaves the foe the fallback of the type the hook names.

The fixture is a synthetic module in tests/fixtures/foe-modules/: foeportrait has a page of its own
(runmodule.php?module=foeportrait) that stores a forest fight with a foe of the module's own, and a hook that names the
file its settings give. As test_module_scene_http.py, the server runs on a symlinked copy of the tree whose lib folder
has a compatible list naming it, with its own configuration file, on the installed test database the shard's install
left; the fixture is installed and activated on the module manager, as a host does. The folder assets/foeportrait/ and
the module's file are made in the tree and removed with the class (the test refuses to start if one is already there).
The account and rows are the class's own and are removed.
"""
import hashlib
import html
import json
import os
from pathlib import Path
import re
import shutil
import struct
import subprocess
import sys
import tempfile
import unittest
import zlib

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

STAFF = 'FoePortraitStaff'
PLAYER = 'FoePortraitPlayer'
SU_MANAGE_MODULES = 65536
FIXTURES = ROOT / 'tests' / 'fixtures' / 'foe-modules'
MODULE = 'foeportrait'
OWN = 'assets/foeportrait/'
PORTRAIT = re.compile(r'<img class="rz-fighter-portrait" src="([^"]*)" alt="([^"]*)" width="(\d+)" height="(\d+)">')


def png(width, height, extra=b''):
    """A valid solid-colour PNG of the given size (with bytes after it, for a file that is too big)."""
    def chunk(kind, data):
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data) & 0xffffffff)
    row = b'\x00' + b'\x30\x60\x90' * width
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(row * height)) + chunk(b'IEND', b'')) + extra


class FoePortraitHttpTests(game_clock.ClockPinned):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-foe-portrait-')
        work = Path(cls.work.name)
        os.chmod(work, 0o755)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'lib'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.fixture = ROOT / 'modules' / (MODULE + '.php')
        cls.folder = ROOT / 'assets' / MODULE
        for path in (cls.fixture, cls.folder):
            if path.exists() or path.is_symlink():
                raise RuntimeError('Refusing to use an existing ' + str(path))
        cls.addClassCleanup(cls.drop_fixtures)
        source = (FIXTURES / (MODULE + '.php')).read_text(encoding='utf-8')
        cls.fixture.write_text(source, encoding='utf-8')
        cls.folder.mkdir()
        lib = cls.tree / 'lib'
        lib.mkdir()
        for entry in (ROOT / 'lib').iterdir():
            if entry.name != 'compatible-modules.json':
                os.symlink(entry, lib / entry.name)
        (lib / 'compatible-modules.json').write_text(json.dumps({'format': 1, 'modules': {
            MODULE: [{'version': '1.0', 'commit': 'a' * 40, 'min_game': '1.5.0',
                      'files': {'modules/%s.php' % MODULE: hashlib.sha256(source.replace('\r\n', '\n').encode()).hexdigest()}}]}}, indent=2) + '\n')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        cls.accounts = {}
        cls.installed = False
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts[STAFF] = cls.make_account(STAFF, SU_MANAGE_MODULES)
            cls.accounts[PLAYER] = cls.make_account(PLAYER, 0)
            cls.village = cls.query("SELECT value FROM settings WHERE setting='villagename'")[0]['value']
            cls.remove_module()
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def remove_module(cls):
        for table in ('module_settings', 'module_hooks', 'module_userprefs', 'module_objprefs', 'modules'):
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
    def drop_fixtures(cls):
        shutil.rmtree(cls.folder, ignore_errors=True)
        cls.fixture.unlink(missing_ok=True)

    @classmethod
    def tearDownClass(cls):
        try:
            cls.server.terminate()
            cls.server.wait(timeout=10)
        finally:
            cls.cleanup()

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.install_module()
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [MODULE])
        self.query('DELETE FROM module_settings WHERE modulename=?', [MODULE])
        for entry in self.folder.iterdir():
            entry.unlink() if entry.is_symlink() or entry.is_file() else shutil.rmtree(entry)

    def tearDown(self):
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            self.assertEqual([], [line for line in log.read().splitlines() if line.strip()])

    # The module manager: the fixture is installed and activated as a host does.

    def install_module(self):
        cls = type(self)
        if cls.installed:
            return
        for table in ('module_settings', 'module_hooks', 'modules'):
            self.query('DELETE FROM ' + table + ' WHERE modulename=?', [MODULE])
        browser, _, staff = self.staff_home(STAFF)
        _, status, page = self.press(browser, staff, 'modules.php')
        self.assertEqual(200, status, text(page)[:600])
        _, status, page = self.press(browser, page, 'modules.php?show=uninstalled')
        self.assertEqual(200, status, text(page)[:600])
        self.assertIn(MODULE + '.php', page)
        action, fields = self.form(page, lambda target: 'op=install' in html.unescape(target) and 'module=' + MODULE + '&' in html.unescape(target) + '&')
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertIn('Module installed. It is not yet active.', text(hops[-1][3]))
        _, status, page = self.press(browser, hops[-1][3], 'modules.php')
        self.assertEqual(200, status)
        action, fields = self.form(page, lambda target: 'op=activate' in html.unescape(target) and 'module=' + MODULE + '&' in html.unescape(target) + '&')
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertEqual('1', str(self.query('SELECT active FROM modules WHERE modulename=?', [MODULE])[0]['active']))
        cls.installed = True

    def setting(self, setting, value):
        self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [MODULE, setting, str(value)])

    # A player in the module's fight.

    def player(self):
        acctid = self.accounts[PLAYER]
        self.query("UPDATE accounts SET race='Human', specialty='DA', dragonkills=0, level=1, alive=1, hitpoints=10, maxhitpoints=10, location=?, specialinc='', "
                   "lasthit='2000-01-01 00:00:00', turns=10, bufflist='a:0:{}', badguy='', prefs='a:0:{}', sex=0, locked=0, loggedin=0, "
                   "restorepage='village.php', allowednavs='a:0:{}' WHERE acctid=?", [self.village, acctid])
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
        browser = Browser(self.port)
        status, _, page = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(page, lambda target: target == 'login.php')[1], 'name': PLAYER, 'password': home.PASSWORD})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        return browser

    def card(self):
        """The foe's portrait on the fight page: (src, alt, width, height), or None for no portrait. Also keeps the response."""
        browser = self.player()
        for path in ('runmodule.php?module=foeportrait', 'forest.php?op=fight'):
            value = 'a:1:{s:%d:"%s";b:1;}' % (len(path), path)
            self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', [value, self.accounts[PLAYER]])
            hops = self.follow(browser, path)
            self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.page, self.headers = hops[-1][3], hops[-1][2]
        self.assertIn('Fixture Rat', self.page)
        found = PORTRAIT.findall(self.page)
        self.assertEqual(1, len(found), found)
        return (html.unescape(found[0][0]), html.unescape(found[0][1]), int(found[0][2]), int(found[0][3]))

    def put(self, name, data):
        (self.folder / name).write_bytes(data)
        return OWN + name

    def assertFallback(self, shown, kind='beast', label=''):
        self.assertRegex(shown[0], r'^assets/(custom/portraits/creature/fallback/%s\.(webp|png)(\?v=[0-9a-f]{12})?|portraits/creature/fallback/%s\.svg)$' % (kind, kind), label)

    # The tests.

    def test_the_foe_shows_the_picture_its_module_names(self):
        """The module names a PNG of 300x360 in its own folder: the fight's card shows it, versioned, at the file's own size,
        with the foe's name for alt text; the file is served as an image from the game's own origin, and the page's policy
        allows images from there (`img-src 'self'`). Before the task the hook's `src` was ignored and the card showed the
        beast fallback."""
        path = self.put('foe.png', png(300, 360))
        self.setting('src', path)
        shown = self.card()
        self.assertTrue(re.match(re.escape(path) + r'\?v=[0-9a-f]{12}$', shown[0]), shown)
        self.assertEqual(('Fixture Rat', 300, 360), (shown[1], shown[2], shown[3]))
        status, headers, _ = Browser(self.port).request(shown[0])
        self.assertEqual((200, 'image/png'), (status, headers.get('Content-Type')))
        self.assertIn("img-src 'self';", self.headers.get('Content-Security-Policy', ''))
        # A change of the file changes its URL, so a cached copy is not shown.
        self.put('foe.png', png(320, 360))
        again = self.card()
        self.assertNotEqual(shown[0], again[0])
        self.assertEqual((320, 360), (again[2], again[3]))

    def test_without_a_usable_src_the_foe_keeps_the_fallback_of_its_type(self):
        """No `src`, a missing file, a way out of assets/, a PNG named WebP, text named PNG, too many bytes, too small, a
        link and a folder that is a link: each shows the beast fallback the hook names, never the file or a broken image.
        A foe whose module names another type shows that type's fallback."""
        outside = Path(self.work.name) / 'outside'
        outside.mkdir(exist_ok=True)
        (outside / 'out.png').write_bytes(png(100, 120))
        os.symlink(outside, self.folder / 'dir')
        self.put('real.png', png(100, 120))
        os.symlink(self.folder / 'real.png', self.folder / 'link.png')
        cases = {
            'no src': '',
            'a missing file': OWN + 'none.png',
            'a way out of assets': 'assets/../composer.json',
            'a way out of the folder': OWN + '../../composer.json',
            'a leading slash': '/' + OWN + 'real.png',
            'a backslash': 'assets\\foeportrait\\real.png',
            'a scheme': 'https://example.com/real.png',
            'a PNG named WebP': self.put('liar.webp', png(100, 120)),
            'not an image': self.put('text.png', b'not an image'),
            'too many bytes': self.put('big.png', png(100, 120, b'\0' * 420000)),
            'too small': self.put('small.png', png(10, 10)),
            'a link': OWN + 'link.png',
            'a folder that is a link': OWN + 'dir/out.png',
        }
        for label, value in cases.items():
            with self.subTest(label):
                self.setting('src', value)
                shown = self.card()
                self.assertFallback(shown, 'beast', label)
                self.assertNotIn('assets/foeportrait/', self.page)
        self.setting('src', OWN + 'none.png')
        self.setting('type', 'undead')
        self.assertFallback(self.card(), 'undead')
        # And the good file is shown again once it is named.
        self.setting('src', OWN + 'real.png')
        self.assertTrue(self.card()[0].startswith(OWN + 'real.png?v='))


if __name__ == '__main__':
    unittest.main()
