"""The staff folder, over HTTP (maintenance task 164, issue #102: the game's top folder, tidied).

The 23 staff pages answer at staff/<name>.php and nowhere else: the old address in the top folder (user.php) is a plain
404, with no stub and no redirect. common.php and battle.php are in lib/, favicon.png and favicon.svg in assets/brand/,
and installer.php is gone. Every page the game draws carries a base element for the game's folder, so the staff pages'
links, which read staff/..., lead the same way from any page. These tests run against a running game and show:

- an administrator opens Staff home, Accounts and Moderation at their staff addresses;
- each of the 23 old addresses answers 404, and each of the 23 new ones does not;
- the page head opens with <base href="/"> for a staff page and for a village page;
- every link of the staff shell is a staff/... address, and following each one with the administrator's session lands on
  the page the link names, never on the page that refuses a navigation;
- a redirect sent from a staff page leads, resolved against the staff address, to a page of the game;
- the files that moved or went are not served at their old addresses, and the icons are at their new homes.

They borrow test_staff_home_http.py's fixture and path helpers (taken from its class by name, so that none of its tests
runs twice) and follow test_players_admin_http.py's setup: the server runs on a symlinked copy of the tree with its own
configuration file, on the installed test database the shard's install left. The synthetic account is removed.
"""
import hashlib
import html
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import unittest
import urllib.parse

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import link_game_tree, start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

ADMIN = 'FolderAdmin'
STAFF_PAGES = ['armoreditor', 'badword', 'bios', 'companions', 'configuration', 'creatures', 'donators', 'gamelog', 'gamereset', 'masters',
               'moderate', 'modules', 'mounts', 'referers', 'stats', 'superuser', 'taunt', 'titleedit', 'translatortool', 'untranslated', 'user',
               'viewpetition', 'weaponeditor']
# What a web server does for a path that is no file or folder in the game's folder: answers 404. Without a router, `php -S` answers
# such a path with the folder's index.php, so it could not show that an old staff address is gone.
ROUTER = """<?php
$target = $_SERVER['DOCUMENT_ROOT'] . rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (!file_exists($target)) {
    http_response_code(404);
    header('Content-Type: text/plain');
    echo "Not Found\\n";
    return true;
}
return false;
"""
BASE_FIRST = re.compile(r'<head>\s*<base href="/">')


def title(body):
    found = re.search(r'<h1 class="rz-title">(.*?)</h1>', body, re.S)
    return text(found.group(1)).strip() if found else None


def address_of(href):
    """A staff link as the tests compare it: the game's c= counter and the fragment left off."""
    return re.sub(r'(?<=[?&])c=[0-9]+-[0-9]{6}&?', '', href.split('#')[0]).rstrip('?&')


def staff_links(body):
    """Every link of the page that names one of the 23 staff pages, bare or in staff/, as written (entities decoded)."""
    found = []
    for href in re.findall(r'<a [^>]*href=(?:"([^"]*)"|\'([^\']*)\')', body):
        href = html.unescape(href[0] or href[1])
        # The skip link and the tab bar lead to a place on the same page: a browser makes no request for them.
        if re.search(r'#rz-(?:content|nav|character|more|talk)\Z', href):
            continue
        if re.match(r'(?:staff/)?(?:%s)\.php(?:[?#]|\Z)' % '|'.join(STAFF_PAGES), href):
            found.append(href)
    return found


class StaffFolderHttpTests(game_clock.ClockPinned):
    # The staff home tests' helpers, borrowed by name: no module-level name holds their class, so its tests are not
    # collected here.
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, press = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.press

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-staff-folder-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        link_game_tree(ROOT, cls.tree, {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'})
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.router = work / 'router.php'
        cls.router.write_text(ROUTER)
        cls.db = None
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            single = 0
            for value in flags.values():
                if value & (value - 1) == 0:
                    single |= value
            # Every staff flag but the translator's, whose T links would stand beside every label.
            every = single & ~(flags['SU_DOESNT_GIVE_GROTTO'] | flags['SU_ANYONE_CAN_SET'] | flags['SU_IS_TRANSLATOR'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts = {ADMIN: cls.make_account(ADMIN, every)}
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out', router=cls.router)
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                for acctid in getattr(cls, 'accounts', {}).values():
                    cls.query('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid])
                    for table in ('accounts_output', 'accounts'):
                        cls.query(f'DELETE FROM {table} WHERE acctid=?', [acctid])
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
            lines = [line for line in log.read().splitlines() if line.strip()]
        self.assertEqual([], lines)

    def allow(self, *keys):
        """Lets the administrator open these pages by typing their address: the game keeps the allowed links of a staff page
        by its page key, the file name and query without staff/."""
        entries = ''.join(f's:{len(key)}:"{key}";b:1;' for key in keys)
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', [f'a:{len(keys)}:{{{entries}}}', self.accounts[ADMIN]])

    def staff_home(self):
        """The administrator signed in and on Staff home by the village's link: (browser, village, Staff home)."""
        browser, village = self.sign_in(ADMIN)
        path, status, body = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual((200, 'staff/superuser.php'), (status, path.split('?')[0]))
        return browser, village, body

    # TESTS 1: the pages answer in staff/ ---------------------------------------------------------------------------

    def test_staff_home_accounts_and_moderation_answer_at_their_staff_addresses(self):
        browser, village = self.sign_in(ADMIN)
        for name, heading in (('superuser', 'Staff home'), ('user', 'Accounts'), ('moderate', 'Moderation')):
            self.allow(f'{name}.php')
            status, headers, body = browser.request(f'staff/{name}.php')
            self.assertEqual(200, status, f'staff/{name}.php: ' + text(body)[:300])
            self.assertEqual(heading, title(body), f'staff/{name}.php')
            self.assertIn('<nav', body, f'staff/{name}.php is drawn in the staff shell')

    def test_every_old_address_is_not_found_and_every_staff_address_is_not(self):
        browser, village = self.sign_in(ADMIN)
        self.assertEqual(23, len(STAFF_PAGES))
        old = {}
        new = {}
        for name in STAFF_PAGES:
            status, headers, body = browser.request(f'{name}.php')
            old[name] = status
            self.assertNotIn('Location', headers, f'{name}.php redirects')
            self.assertNotIn('<base href', body, f'{name}.php draws a game page')
            new[name] = browser.request(f'staff/{name}.php')[0]
        self.assertEqual({name: 404 for name in STAFF_PAGES}, old)
        self.assertEqual({}, {name: status for name, status in new.items() if status == 404}, 'a staff page that is not found in staff/')
        # The same for a visitor who is not signed in: the old address is no page, the new one a game redirect.
        visitor = Browser(self.port)
        self.assertEqual({name: 404 for name in STAFF_PAGES}, {name: visitor.request(f'{name}.php')[0] for name in STAFF_PAGES})
        self.assertEqual({}, {name: status for name in STAFF_PAGES if (status := visitor.request(f'staff/{name}.php')[0]) == 404})

    # TESTS 2: the base element ---------------------------------------------------------------------------------------

    def test_the_page_head_opens_with_the_base_element_for_a_staff_page_and_a_village_page(self):
        browser, village = self.sign_in(ADMIN)
        self.assertRegex(village, BASE_FIRST)
        self.assertEqual(1, village.count('<base '))
        path, status, staff = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual(200, status)
        self.assertRegex(staff, BASE_FIRST)
        self.assertEqual(1, staff.count('<base '))
        # A page that is not signed in has it too.
        status, _, anonymous = Browser(self.port).request('home.php')
        self.assertEqual(200, status)
        self.assertRegex(anonymous, BASE_FIRST)

    # TESTS 3: the shell's links ------------------------------------------------------------------------------------

    def test_the_staff_shell_links_are_staff_addresses_and_each_one_opens_its_page(self):
        browser, village, staff_home = self.staff_home()
        found = staff_links(staff_home)
        bare = [href for href in found if not href.startswith('staff/')]
        self.assertEqual([], bare, 'a link to a staff page without its folder')
        addresses = sorted({address_of(href) for href in found})
        self.assertGreaterEqual(len(addresses), 15, addresses)
        opened = []
        body = staff_home
        for address in addresses:
            href = next(h for h in staff_links(body) if address_of(h) == address)
            hops = self.follow(browser, href.split('#')[0])
            self.assertEqual([], [hop[0] for hop in hops if hop[0].startswith('badnav.php')], f'{address} was sent to the refused-navigation page')
            self.assertEqual(1, len(hops), f'{address} redirects: ' + str([hop[:2] for hop in hops]))
            path, status, page = hops[-1][0], hops[-1][1], hops[-1][3]
            self.assertEqual((200, address.split('?')[0]), (status, path.split('?')[0]), address)
            self.assertRegex(page, BASE_FIRST, address)
            opened.append(address)
            # Back to Staff home by the shell of the page just opened, so that the next link is one this page's walk allows.
            path, status, body = self.press(browser, page, 'staff/superuser.php')
            self.assertEqual((200, 'staff/superuser.php'), (status, path.split('?')[0]), f'Staff home from {address}')
        self.assertEqual(addresses, opened)

    # TESTS 4: redirects --------------------------------------------------------------------------------------------

    def resolved(self, request, location):
        """`location`, resolved against the address `request` was made at, as a path of this server: what a browser follows."""
        origin = f'http://127.0.0.1:{self.port}/'
        absolute = urllib.parse.urljoin(origin + request, location)
        self.assertTrue(absolute.startswith(origin), absolute)
        return absolute[len(origin):]

    def test_a_redirect_from_a_staff_page_leads_to_a_game_page(self):
        # A staff address typed by hand, which the game's navigation refuses: the page that says so.
        browser, village = self.sign_in(ADMIN)
        status, headers, body = browser.request('staff/user.php?op=edit&userid=1')
        self.assertIn(status, (302, 303), body[:300])
        target = self.resolved('staff/user.php?op=edit&userid=1', headers['Location'])
        self.assertEqual('badnav.php', target.split('?')[0], headers['Location'])
        status, _, page = browser.request(target)
        self.assertEqual(200, status)
        self.assertRegex(page, BASE_FIRST)
        # A visitor who is not signed in asks for a staff page: sent to the game's front door, in the game's folder.
        visitor = Browser(self.port)
        status, headers, body = visitor.request('staff/configuration.php')
        self.assertIn(status, (302, 303), body[:300])
        target = self.resolved('staff/configuration.php', headers['Location'])
        self.assertEqual('index.php', target.split('?')[0], headers['Location'])
        hops = self.follow(visitor, target)
        self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
        self.assertTrue(hops[-1][0].startswith('home.php'), [hop[:2] for hop in hops])
        # A session that timed out: the sign-in page with its time-out message.
        browser, village = self.sign_in(ADMIN)
        self.query("UPDATE accounts SET laston='2020-01-01 00:00:00' WHERE acctid=?", [self.accounts[ADMIN]])
        self.allow('superuser.php')
        status, headers, body = browser.request('staff/superuser.php')
        self.assertIn(status, (302, 303), body[:300])
        target = self.resolved('staff/superuser.php', headers['Location'])
        self.assertEqual('index.php?op=timeout', target, headers['Location'])
        hops = self.follow(browser, target)
        self.assertTrue(hops[-1][0].startswith('home.php'), [hop[:2] for hop in hops])
        self.assertEqual(200, hops[-1][1])

    # TESTS 5: the files that moved or went --------------------------------------------------------------------------

    def test_the_moved_files_are_not_served_at_their_old_addresses_and_the_icons_are_at_their_homes(self):
        visitor = Browser(self.port)
        for address in ('common.php', 'battle.php', 'installer.php', 'favicon.png', 'favicon.svg'):
            status, headers, body = visitor.request(address)
            self.assertEqual(404, status, address)
            self.assertNotIn('<base href', body, address)
        # Included by the pages, never opened: the guard in each answers an empty 404.
        for address in ('lib/common.php', 'lib/battle.php'):
            self.assertEqual((404, ''), visitor.request(address)[::2], address)
        for address, kind in (('favicon.ico', 'image/'), ('apple-touch-icon.png', 'image/png'), ('assets/brand/favicon.svg', 'image/svg+xml'),
                              ('assets/brand/favicon.png', 'image/png')):
            status, headers, body = visitor.request(address)
            self.assertEqual(200, status, address)
            self.assertTrue(headers['Content-Type'].startswith(kind), (address, headers['Content-Type']))
            self.assertNotEqual('', body, address)
        # The page head names the new homes.
        status, _, page = visitor.request('home.php')
        self.assertIn('<link rel="icon" href="assets/brand/favicon.svg" type="image/svg+xml">', page)
        self.assertNotIn('href="favicon.svg"', page)


if __name__ == '__main__':
    unittest.main()
