"""A module's own scene banner on a real page (maintenance task 111, issue #162; docs/MAINT111-20261217.md).

The `scene` hook could only name a scene the game already has. A module may now set `file` to a banner of its own in
assets/<module>/ (a WebP or PNG of at most 400 KB, 600 to 2400 by 200 to 800 pixels, between 2.5:1 and 3.5:1, a regular
file whose whole path holds no link), and the page shows it, with the hook's alt text or the page's own title. Anything
else, including another module's file, leaves the scene the page would show without it: never a broken image.

The fixtures are two synthetic modules in tests/fixtures/scene-modules/: scenebanner has a page of its own
(runmodule.php?module=scenebanner) whose hook names the file its settings give, and scenebannerthief a page whose hook
names scenebanner's file. As test_race_modules_http.py, the server runs on a symlinked copy of the tree whose lib folder
has a compatible list naming them, with its own configuration file, on the installed test database the shard's install
left; the fixtures are installed and activated on the module manager, as a host does. The game looks for an active
module's file next to its own code and for its assets in its own assets/, so the fixture modules and the folders
assets/scenebanner/ and assets/scenebannerthief/ are made there and removed with the class (the test refuses to start if
one is already there). The accounts and rows are the class's own and are removed.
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

STAFF = 'SceneBannerStaff'
PLAYER = 'SceneBannerPlayer'
SU_MANAGE_MODULES = 65536
FIXTURES = ROOT / 'tests' / 'fixtures' / 'scene-modules'
MODULES = ('scenebanner', 'scenebannerthief')
OWN = 'assets/scenebanner/'
SCENE_IMG = re.compile(r'<img class="rz-scene-img" src="([^"]*)" alt="([^"]*)" width="(\d+)" height="(\d+)">')


def png(width, height, extra=b''):
    """A valid solid-colour PNG of the given size (with bytes after it, for a file that is too big)."""
    def chunk(kind, data):
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data) & 0xffffffff)
    row = b'\x00' + b'\x30\x60\x90' * width
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(row * height)) + chunk(b'IEND', b'')) + extra


class ModuleSceneBannerHttpTests(game_clock.ClockPinned):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-scene-banner-')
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
        cls.fixtures = [ROOT / 'modules' / (module + '.php') for module in MODULES]
        cls.folders = {module: ROOT / 'assets' / module for module in MODULES}
        for path in [*cls.fixtures, *cls.folders.values()]:
            if path.exists() or path.is_symlink():
                raise RuntimeError('Refusing to use an existing ' + str(path))
        cls.addClassCleanup(cls.drop_fixtures)
        listed = {}
        for module, path in zip(MODULES, cls.fixtures):
            source = (FIXTURES / (module + '.php')).read_text(encoding='utf-8')
            path.write_text(source, encoding='utf-8')
            listed[module] = hashlib.sha256(source.replace('\r\n', '\n').encode()).hexdigest()
        for folder in cls.folders.values():
            folder.mkdir()
        lib = cls.tree / 'lib'
        lib.mkdir()
        for entry in (ROOT / 'lib').iterdir():
            if entry.name != 'compatible-modules.json':
                os.symlink(entry, lib / entry.name)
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
        cls.installed = False
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts[STAFF] = cls.make_account(STAFF, SU_MANAGE_MODULES)
            cls.accounts[PLAYER] = cls.make_account(PLAYER, 0)
            cls.village = cls.query("SELECT value FROM settings WHERE setting='villagename'")[0]['value']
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
        for module in MODULES:
            for table in ('module_settings', 'module_hooks', 'module_userprefs', 'module_objprefs', 'modules'):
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
    def drop_fixtures(cls):
        for folder in cls.folders.values():
            shutil.rmtree(folder, ignore_errors=True)
        for path in cls.fixtures:
            path.unlink(missing_ok=True)

    @classmethod
    def tearDownClass(cls):
        try:
            cls.server.terminate()
            cls.server.wait(timeout=10)
        finally:
            cls.cleanup()

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.install_modules()
        for module in MODULES:
            self.query('UPDATE modules SET active=1 WHERE modulename=?', [module])
        self.query("DELETE FROM module_settings WHERE modulename IN ('scenebanner','scenebannerthief')")
        for folder in self.folders.values():
            for entry in folder.iterdir():
                entry.unlink() if entry.is_symlink() or entry.is_file() else shutil.rmtree(entry)

    def tearDown(self):
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            self.assertEqual([], [line for line in log.read().splitlines() if line.strip()])

    # The module manager: the fixtures are installed and activated as a host does.

    def install_modules(self):
        cls = type(self)
        if cls.installed:
            return
        for module in MODULES:
            for table in ('module_settings', 'module_hooks', 'modules'):
                self.query('DELETE FROM ' + table + ' WHERE modulename=?', [module])
        browser, _, staff = self.staff_home(STAFF)
        _, status, page = self.press(browser, staff, 'modules.php')
        self.assertEqual(200, status, text(page)[:600])
        for module in MODULES:
            _, status, page = self.press(browser, page, 'modules.php?show=uninstalled')
            self.assertEqual(200, status, text(page)[:600])
            self.assertIn(module + '.php', page)
            action, fields = self.form(page, lambda target, m=module: 'op=install' in html.unescape(target) and 'module=' + m + '&' in html.unescape(target) + '&')
            hops = self.follow(browser, html.unescape(action), fields)
            self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
            self.assertIn('Module installed. It is not yet active.', text(hops[-1][3]), module)
            page = hops[-1][3]
        for module in MODULES:
            _, status, page = self.press(browser, page, 'modules.php')
            self.assertEqual(200, status)
            action, fields = self.form(page, lambda target, m=module: 'op=activate' in html.unescape(target) and 'module=' + m + '&' in html.unescape(target) + '&')
            hops = self.follow(browser, html.unescape(action), fields)
            self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
            page = hops[-1][3]
        self.assertEqual({m: '1' for m in MODULES},
                         {r['modulename']: str(r['active']) for r in self.query('SELECT modulename,active FROM modules WHERE modulename IN (?,?)', list(MODULES))})
        cls.installed = True

    def setting(self, module, setting, value):
        self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, setting, str(value)])

    # A player on a page.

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

    def scene(self, path):
        """The scene of a page: (src, alt, width, height), or None for no scene image."""
        browser = self.player()
        value = 'a:1:{s:%d:"%s";b:1;}' % (len(path), path)
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', [value, self.accounts[PLAYER]])
        hops = self.follow(browser, path)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        found = SCENE_IMG.findall(hops[-1][3])
        self.assertLessEqual(len(found), 1, found)
        self.page = hops[-1][3]
        return (html.unescape(found[0][0]), found[0][1], int(found[0][2]), int(found[0][3])) if found else None

    def put(self, name, data, module='scenebanner'):
        (self.folders[module] / name).write_bytes(data)
        return 'assets/%s/%s' % (module, name)

    def assertFallback(self, shown, label=''):
        """The scene a module page with no banner shows: the fallback scene, named for the page."""
        self.assertIsNotNone(shown, label)
        self.assertRegex(shown[0], r'^assets/(custom/scenes/fallback\.(webp|png)(\?v=[0-9a-f]{12})?|scenes/fallback\.svg)$', label)
        self.assertEqual('The Banner Page', html.unescape(shown[1]), label)

    # The tests.

    def test_a_module_page_shows_its_own_banner_with_the_alt_text_the_hook_gives_or_the_pages_title(self):
        """The module names a PNG of 1200x400 in its own folder: the page shows it (versioned), at the file's own size, its
        alt text the page's title, or the module's own, escaped. The file is served. Before the task the hook's `file` was
        ignored and the page showed the fallback scene."""
        path = self.put('scene.png', png(1200, 400))
        self.setting('scenebanner', 'file', path)
        shown = self.scene('runmodule.php?module=scenebanner')
        self.assertIsNotNone(shown, text(self.page)[:600])
        self.assertTrue(shown[0].startswith(path + '?v='), shown)
        self.assertEqual(('The Banner Page', 1200, 400), (html.unescape(shown[1]), shown[2], shown[3]))
        status, headers, _ = Browser(self.port).request(shown[0])
        self.assertEqual((200, 'image/png'), (status, headers.get('Content-Type')))
        # The module's own alt text, as text: markup and color codes are not markup in the page.
        self.setting('scenebanner', 'alt', '<i>A "hollow" glade</i> & `4red`0')
        shown = self.scene('runmodule.php?module=scenebanner')
        self.assertEqual('<i>A "hollow" glade</i> & red', html.unescape(shown[1]))
        self.assertNotIn('<i>A "hollow"', self.page)
        # A file of another size and shape in the range, at its own size.
        self.setting('scenebanner', 'file', self.put('wide.png', png(1800, 600)))
        shown = self.scene('runmodule.php?module=scenebanner')
        self.assertEqual((1800, 600), (shown[2], shown[3]))
        # The hook answers on its own page only: the village keeps its scene.
        village = self.scene('village.php')
        self.assertIsNotNone(village)
        self.assertNotIn('assets/scenebanner/', village[0])

    def test_a_bad_file_leaves_the_scene_the_page_would_show(self):
        """Missing, a way out of the folder, a PNG named WebP, too many bytes, too small, too tall, the wrong shape, another
        module's folder, a link and a folder that is a link: each shows the fallback scene, never the file or a broken image."""
        os.symlink(self.folders['scenebannerthief'], self.folders['scenebanner'] / 'dir')
        good = self.put('good.png', png(1200, 400))
        self.put('theirs.png', png(1200, 400), 'scenebannerthief')
        link = self.folders['scenebanner'] / 'link.png'
        os.symlink(self.folders['scenebanner'] / 'good.png', link)
        cases = {
            'a missing file': OWN + 'none.png',
            'an empty setting': '',
            'a way out of the folder': OWN + '../scenebannerthief/theirs.png',
            'a way out of assets': 'assets/../composer.json',
            'a PNG named WebP': self.put('liar.webp', png(1200, 400)),
            'too many bytes': self.put('big.png', png(1200, 400, b'\0' * 420000)),
            'too small': self.put('small.png', png(300, 100)),
            'too tall': self.put('tall.png', png(1200, 1200)),
            'a wrong shape': self.put('flat.png', png(2400, 200)),
            'another module\'s folder': 'assets/scenebannerthief/theirs.png',
            'a link': OWN + 'link.png',
            'a folder that is a link': OWN + 'dir/theirs.png',
            'not an image': self.put('text.png', b'not an image'),
        }
        for label, value in cases.items():
            with self.subTest(label):
                self.setting('scenebanner', 'file', value)
                shown = self.scene('runmodule.php?module=scenebanner')
                self.assertFallback(shown, label)
                self.assertNotIn('assets/scenebanner/', self.page)
        self.setting('scenebanner', 'file', good)
        self.assertEqual(good, self.scene('runmodule.php?module=scenebanner')[0].split('?')[0])

    def test_a_module_never_shows_another_modules_banner(self):
        """scenebannerthief names scenebanner's good file on its own page: the file is scenebanner's, so the page keeps its
        scene; the same module names a file in its own folder and it is shown. The game decides who named a file, not the
        file's folder name alone: a module's answer to the hook is checked against that module's own folder."""
        theirs = self.put('scene.png', png(1200, 400))
        mine = self.put('mine.png', png(1200, 400), 'scenebannerthief')
        self.setting('scenebannerthief', 'file', theirs)
        shown = self.scene('runmodule.php?module=scenebannerthief')
        self.assertIsNotNone(shown)
        self.assertNotIn('assets/scenebanner/', shown[0])
        self.assertEqual('The Other Page', html.unescape(shown[1]))
        self.setting('scenebannerthief', 'file', mine)
        shown = self.scene('runmodule.php?module=scenebannerthief')
        self.assertTrue(shown[0].startswith(mine + '?v='), shown)
        # Both modules' hooks run on every page; each answers only on its own, so each page shows its own module's file.
        self.setting('scenebanner', 'file', theirs)
        self.assertTrue(self.scene('runmodule.php?module=scenebanner')[0].startswith(theirs + '?v='))
        self.assertTrue(self.scene('runmodule.php?module=scenebannerthief')[0].startswith(mine + '?v='))


if __name__ == '__main__':
    unittest.main()
