"""The game with the "Debug output" staff flag on, over HTTP (maintenance task 22b; docs/MAINT22B-20261204.md).

With the flag (SU_DEBUG_OUTPUT), modulehook() writes a comment on each hook into the page, one line for each argument.
At e9faf7c it passed every argument that was not an array or an object to substr(), and PHP 8 refuses a null there:
user.php raises the clanranks hook with "clanid" => NULL, so Accounts and Bans answered 500 for a staff member with the
flag, who then could not open Accounts to turn it off.

These tests take the real path: a staff account with every staff flag, Debug output among them, and a player account
with Debug output alone sign in through the home page's form, press the actual links and follow every redirect by its
Location header. Every page answers 200, with nothing in the PHP error log, and still carries the debug output.

The crawl presses every link a page offers whose kind of page it has not opened yet (kind(): the script, its
parameters' names, and the values that choose a view), from that page: before each press the account's kept navigation
is put back to what the page itself stored when it rendered, as the player's own tab still showing the page would send
it (test_staff_shell_http.py's pattern). It never presses a link that changes something (SKIP) or leaves the game.
The staff account crawls every staff page reached from Staff home; both accounts open every page one press from the
village, and the preferences and mail pages and every page their own links open.

Since maintenance task 22d (docs/MAINT22D-20261205.md) debug() writes a line's colour and line codes as markup: a staff
member with the flag kills the Green Dragon by the real path, and no debug line on its pages holds a backtick (at a7f5775
the dragon's lines ended in "`0`n" and "`n"); and the line prefs.php writes for each changed preference shows the posted
value as text.

Every installed module is turned on for the class, so that their hooks run with the flag too; the class puts them
back, and removes the accounts it made. As test_staff_shell_http.py, the server runs on a symlinked copy of the tree with
its own configuration file, on the installed test database the shard's install left, with mail going to a capture.
"""
import collections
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
from php_runtime import supported_php, PHP_STRICT, php_output  # noqa: E402
from loopback_server import link_game_tree, start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms  # noqa: E402
from test_staff_shell_http import DB_LOOP, STAFF  # noqa: E402

PASSWORD = 'Synthetic debug output password'
STAFFER, PLAYER, SLAYER = 'DebugOutputStaff', 'DebugOutputPlayer', 'DebugOutputSlayer'
# Links the crawl never presses: every one that changes something (an op= that saves, deletes, grants, starts a fight
# or a new day, signs out), and the pages that are not the game's (the source viewer, the translator's tool). A
# developer's "Special event triggers" (eventhandler=, SU_DEVELOPER) start an event, an action: since maintenance task 22c
# each is a form, which the crawl does not press, and test_event_triggers_http.py presses every one.
SKIP = re.compile(r'op=(del|delete|save|saveban|delban|special|savemodule|lasthit|activate|deactivate|install|uninstall|mass|'
                  r'reinstall|webcron_|accountmail_|confirm|keepalive|newsdelete|repair|close|mark|status|addbounty|cleanup|'
                  r'closebounty|grant|rebuild|setstat|block|unblock|suicide|search|fight|run|buy|sell|deposit|withdraw|'
                  r'borrow|transfer|train|challenge|question|pay|reset|send|process|leave|apply|remove|resign|'
                  r'stepdown|kick|accept|decline)|logout|setnewday|fixnavs|newday\.php|dragon\.php|source\.php|commentid|'
                  r'removecomment|massmod|translatortool|\bconfirmed=|eventhandler=', re.I)
# A kind of page: its script and its parameters' names, with the values of these, which choose a view.
KEEP = {'op', 'act', 'manage', 'admin', 'module', 'area', 'subop', 'type', 'cat', 'show', 'view'}
# A real error page or PHP's own message (display_errors is off, so these come only from the game's own error page).
PHP_ERROR = re.compile(r'(?i)fatal error|uncaught|<b>(?:warning|notice|deprecated)</b>:')
HOOK = re.compile(r'<!--Module Hook: ([^;\n]*);')


def page_key(script):
    """A page's key, its file name without the staff folder (maintenance task 164, issue #102): STAFF names pages by it."""
    return script[len('staff/'):] if script.startswith('staff/') else script


def kind(address):
    script, _, query = address.partition('?')
    names = []
    for part in query.split('&') if query else []:
        name, _, value = part.partition('=')
        if name == 'c':
            continue
        names.append(f'{name}={value}' if name in KEEP else name)
    return script + '?' + '&'.join(sorted(names))


def offered(body):
    """The game's own links on a page, in order, as the page offers them: (href, popup)."""
    found = []
    for tag, href in re.findall(r'(<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>)', body):
        href = html.unescape(href)
        if href.startswith(('#', '//', 'http:', 'https:', 'mailto:', 'javascript:')):
            continue
        href = href.lstrip('/')
        if not href.split('?')[0].endswith('.php'):
            continue
        found.append((href, 'data-rz-popup' in tag or 'target=' in tag))
    return found


class DebugOutputHttpTests(game_clock.ClockPinned):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-debug-output-')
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
        cls.db = None
        try:
            cls.db = subprocess.Popen([cls.php, '-r', DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            every = 0
            for value in cls.flags.values():
                every |= value
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: row['active'] for row in cls.query('SELECT modulename,active FROM modules')}
            cls.query("UPDATE modules SET active=1 WHERE modulename<>'villages'")
            cls.accounts = {}
            for login, flags in ((STAFFER, every), (PLAYER, cls.flags['SU_DEBUG_OUTPUT']), (SLAYER, every)):
                cls.accounts[login] = cls.make_account(login, flags)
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
                statements = []
                for acctid in getattr(cls, 'accounts', {}).values():
                    statements += [('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid]),
                                   ('DELETE FROM news WHERE accountid=?', [acctid]),
                                   ('DELETE FROM module_userprefs WHERE userid=?', [acctid]),
                                   ('DELETE FROM accounts_output WHERE acctid=?', [acctid]), ('DELETE FROM accounts WHERE acctid=?', [acctid])]
                for name, active in getattr(cls, 'modules', {}).items():
                    statements.append(('UPDATE modules SET active=? WHERE modulename=?', [active, name]))
                for sql, parameters in statements:
                    cls.query(sql, parameters)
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

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT)))
        return php_output(result, 'php_eval')

    @classmethod
    def query(cls, sql, parameters=()):
        cls.db.stdin.write(json.dumps([sql, list(parameters)]) + '\n')
        cls.db.stdin.flush()
        answer = json.loads(cls.db.stdout.readline() or '{"error": "the database helper stopped"}')
        if isinstance(answer, dict):
            raise AssertionError('Fixture query failed: ' + answer['error'])
        return answer

    @classmethod
    def make_account(cls, login, flags):
        """An account with PASSWORD, seen now (no new day waits), at the village: its acctid."""
        address = login.lower() + '@example.org'
        values = {'login': login, 'name': 'Farmboy ' + login, 'password': cls.hash, 'superuser': flags, 'emailaddress': address,
                  'emailverified': address, 'locked': 0, 'emailvalidation': '', 'lastip': '192.0.2.13', 'uniqueid': hashlib.md5(login.encode()).hexdigest(),
                  'regdate': '2026-12-01 00:00:00', 'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:0:{}',
                  'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': '', 'race': 'Human'}
        cls.query('DELETE FROM accounts WHERE login=?', [login])
        columns = ','.join('`' + k + '`' for k in values)
        cls.query('INSERT INTO accounts (' + columns + ',laston,lasthit,lastmotd) VALUES (' + ','.join('?' * len(values)) + ',NOW(),NOW(),NOW())', list(values.values()))
        acctid = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        cls.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        return acctid

    # The player's path ----------------------------------------------------------------------------------------------

    def local(self, base, location):
        origin = f'http://127.0.0.1:{self.port}/'
        absolute = urllib.parse.urljoin(origin + base, location)
        self.assertTrue(absolute.startswith(origin), absolute)
        return absolute[len(origin):]

    def follow(self, browser, path, data=None):
        """The request, then every redirect by its Location header: the final (path, status, body)."""
        hops = 0
        while True:
            status, headers, body = browser.request(path, data)
            if status not in (301, 302, 303, 307, 308):
                return path, status, body
            hops += 1
            self.assertLess(hops, 10, path)
            path, data = self.local(path, headers['Location']), None

    def log_lines(self, start):
        with self.error_log.open(errors='replace') as log:
            log.seek(start)
            return [line for line in log.read().splitlines() if line.strip()]

    def press(self, browser, href):
        """Presses a link: the final (path, status, body), and what the PHP error log gained."""
        start = self.error_log.stat().st_size
        path, status, body = self.follow(browser, href)
        return path, status, body, self.log_lines(start)

    def sign_in(self, login):
        """Signs `login` in through the home page's form and presses on to the village: (browser, village body)."""
        acctid = self.accounts[login]
        self.query("UPDATE accounts SET restorepage='village.php', allowednavs='a:0:{}', loggedin=0, laston=NOW(), lasthit=NOW() WHERE acctid=?", [acctid])
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
        browser = Browser(self.port)
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        forms = Forms()
        forms.feed(home)
        form = [dict(fields) for action, fields in forms.forms if action == 'login.php']
        self.assertEqual(1, len(form))
        path, status, body, errors = self.press_form(browser, 'login.php', {**form[0], 'name': login, 'password': PASSWORD})
        self.assertEqual((200, []), (status, errors), path)
        for _ in range(3):
            if path.split('?')[0] == 'village.php':
                return browser, body
            village = [href for href, popup in offered(body) if href.split('?')[0] == 'village.php']
            self.assertTrue(village, 'the sign-in did not lead to the village: ' + text(body)[:500])
            path, status, body, errors = self.press(browser, village[0])
            self.assertEqual((200, []), (status, errors), path)
        self.fail('the sign-in did not lead to the village')

    def press_form(self, browser, action, data):
        start = self.error_log.stat().st_size
        path, status, body = self.follow(browser, action, data)
        return path, status, body, self.log_lines(start)

    def stored(self, login):
        acctid = self.accounts[login]
        row = self.query('SELECT a.allowednavs, a.restorepage, o.output FROM accounts a JOIN accounts_output o ON o.acctid=a.acctid WHERE a.acctid=?', [acctid])[0]
        return row['allowednavs'], row['restorepage'], row['output']

    def put_back(self, login, kept):
        """The account's kept navigation as the page stored it: its tab still shows the page."""
        acctid = self.accounts[login]
        self.query('UPDATE accounts SET allowednavs=?, restorepage=?, laston=NOW(), lasthit=NOW() WHERE acctid=?', [kept[0], kept[1], acctid])
        self.query('UPDATE accounts_output SET output=? WHERE acctid=?', [kept[2], acctid])

    def crawl(self, login, browser, start, body, follows, depth):
        """From the page at `start` (its `body` shown), presses every link `follows` allows whose kind of page is new, each
        from the page that offers it, to `depth` presses: {kind: (path, status, body, errors, route)} of every page opened."""
        opened = {kind(start): (start, 200, body, [], [start])}
        queue = collections.deque([(start, body, self.stored(login), [start], 0)])
        while queue:
            path, body, kept, route, level = queue.popleft()
            if level >= depth:
                continue
            for href, popup in offered(body):
                if kind(href) in opened or not follows(href):
                    continue
                # A link to a place on the page itself (its skip link, its tabs) names the page's own address in front of its
                # fragment (maintenance task 164, issue #102): a browser makes no request for it, so the crawl presses none.
                if '#' in href and kind(href.partition('#')[0]) == kind(path.partition('#')[0]):
                    continue
                self.put_back(login, kept)
                found = self.press(browser, href)
                opened[kind(href)] = (*found, route + [href])
                if found[1] == 200 and not popup and found[0].split('?')[0] != 'badnav.php':
                    queue.append((found[0], found[2], self.stored(login), route + [href], level + 1))
                elif popup and found[1] == 200:
                    # A window: its own links are pressed from it (the main page's navigation is untouched).
                    queue.append((found[0], found[2], self.stored(login), route + [href], level + 1))
        return opened

    def assertPages(self, opened, login):
        """Every page opened answered 200, is not the navigation check's page (unless its link named that page), wrote
        nothing to the PHP error log and shows no error, and carries the debug output: the comment on its hooks."""
        for key, (path, status, body, errors, route) in opened.items():
            with self.subTest(login=login, page=path, route=' > '.join(route)):
                self.assertEqual(200, status, text(body)[:300])
                self.assertEqual([], errors)
                # Only a link to badnav.php itself (the Privacy Policy's Return to the game, maintenance task 67) may show
                # it, and then as the kept page, never the corrupted-navs page.
                if route[-1].split('?')[0] == 'badnav.php':
                    self.assertNotIn('Your Navs Are Corrupted', body)
                else:
                    self.assertNotEqual('badnav.php', path.split('?')[0])
                self.assertNotRegex(body, PHP_ERROR)
                self.assertRegex(body, HOOK)

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_accounts_and_bans_open_with_the_flag_and_show_the_null_argument(self):
        """TESTS 2: the staff member with the flag presses Staff home, Accounts and Bans; each answers 200 with nothing in
        the PHP error log, and the hook comment writes the clanranks hook's null argument as null. At e9faf7c both
        answered 500 (substr(null) refused)."""
        browser, village = self.sign_in(STAFFER)
        home = [href for href, popup in offered(village) if href.split('?')[0] == 'staff/superuser.php']
        self.assertTrue(home)
        path, status, body, errors = self.press(browser, home[0])
        self.assertEqual((200, []), (status, errors))
        shown = body
        for address in ('staff/user.php', 'staff/user.php?op=removeban'):
            with self.subTest(page=address):
                href = next((h for h, _ in offered(shown) if kind(h) == kind(address)), None)
                self.assertIsNotNone(href, address)
                path, status, body, errors = self.press(browser, href)
                self.assertEqual((200, []), (status, errors), text(body)[:300])
                comment = re.search(r'<!--Module Hook: clanranks;.*?-->', body, re.S)
                self.assertIsNotNone(comment)
                self.assertIn('  arg: clanid = null\n', comment.group(0))
                self.assertIn('  arg: ranks = array(5)\n', comment.group(0))
                shown = body

    def test_every_staff_page_opens_with_the_flag(self):
        """TESTS 3: every staff page a staff member with every flag reaches by links from Staff home opens with the flag
        on: 200, nothing in the PHP error log, and the hook comment in the page."""
        browser, village = self.sign_in(STAFFER)
        home = [href for href, popup in offered(village) if href.split('?')[0] == 'staff/superuser.php']
        self.assertTrue(home)
        path, status, body, errors = self.press(browser, home[0])
        self.assertEqual((200, []), (status, errors))

        def follows(href):
            script = href.split('?')[0]
            return page_key(script) in STAFF and not SKIP.search(href) and (script != 'runmodule.php' or 'admin=true' in href or 'manage=true' in href)
        opened = self.crawl(STAFFER, browser, path, body, follows, 6)
        scripts = {entry[0].split('?')[0] for entry in opened.values()}
        # Every entry of the staff navigation was reached, Accounts and Bans among them.
        for script in ('staff/user.php', 'staff/viewpetition.php', 'staff/moderate.php', 'staff/creatures.php', 'staff/configuration.php', 'staff/modules.php', 'staff/gamelog.php', 'staff/stats.php',
                       'staff/referers.php', 'runmodule.php'):
            self.assertIn(script, scripts)
        self.assertGreater(len(opened), 60)
        self.assertPages(opened, STAFFER)

    def test_every_page_from_the_village_and_the_mail_and_preferences_pages_open_with_the_flag(self):
        """TESTS 4: for the staff member and for a player with only the flag, every page one press from the village opens,
        and the preferences and mail pages and every page their own links open: 200, nothing in the PHP error log, and
        the hook comment in each page."""
        for login in (PLAYER, STAFFER):
            browser, village = self.sign_in(login)
            kept = self.stored(login)
            opened = self.crawl(login, browser, 'village.php', village, lambda href: not SKIP.search(href) and page_key(href.split('?')[0]) not in STAFF, 1)
            scripts = {entry[0].split('?')[0] for entry in opened.values()}
            for script in ('forest.php', 'inn.php', 'prefs.php', 'mail.php', 'list.php', 'news.php', 'hof.php'):
                self.assertIn(script, scripts, login)  # scripts is a set of names
            # The preferences and mail pages, and every page their own links open.
            for script in ('prefs.php', 'mail.php'):
                self.put_back(login, kept)
                href = next(h for h, _ in offered(village) if h.split('?')[0] == script)
                path, status, body, errors = self.press(browser, href)
                self.assertEqual((200, []), (status, errors))
                opened.update(self.crawl(login, browser, path, body, lambda href: not SKIP.search(href) and page_key(href.split('?')[0]) not in STAFF
                                         and href.split('?')[0] != 'village.php', 2))
            self.assertPages(opened, login)
            for page in ('mail.php?op=address', 'mail.php?op=write&to', 'prefs.php?'):
                self.assertIn(page, set(opened), login)


    def test_a_player_with_only_the_flag_sees_the_debug_lines_of_a_forest_fight(self):
        """TESTS 5: the debug output still shows. A player with only the flag presses Forest, then Look for Something to
        Kill and its button (a POST, the form the page offers): the fight answers 200 with nothing in the PHP error log,
        and shows the lines debug() writes for the creature (lib/forestoutcomes.php) and the hook comments. The forest's
        chance of a special event is 0 for the test, so that the search finds a creature; the class puts it back."""
        found = self.query("SELECT value FROM settings WHERE setting='forestchance'")
        self.query("INSERT INTO settings (setting,value) VALUES ('forestchance','0') ON DUPLICATE KEY UPDATE value='0'")
        try:
            browser, village = self.sign_in(PLAYER)
            forest = next(h for h, _ in offered(village) if kind(h) == 'forest.php?')
            path, status, body, errors = self.press(browser, forest)
            self.assertEqual((200, []), (status, errors))
            search = next(h for h, _ in offered(body) if kind(h) == 'forest.php?op=search')
            path, status, body, errors = self.press(browser, search)
            self.assertEqual((200, []), (status, errors))
            forms = Forms()
            forms.feed(body)
            form = [dict(fields) for action, fields in forms.forms if action == 'forest.php?op=search']
            self.assertEqual(1, len(form))
            path, status, body, errors = self.press_form(browser, 'forest.php?op=search', form[0])
            self.assertEqual((200, []), (status, errors), text(body)[:300])
            lines = re.findall(r"<div class='debug'>(.*?)</div>", body)
            self.assertRegex(' '.join(lines), r'DEBUG: [0-9]+ modification points total\.')
            self.assertRegex(body, HOOK)
            self.assertNotRegex(body, PHP_ERROR)
        finally:
            if found:
                self.query("UPDATE settings SET value=? WHERE setting='forestchance'", [found[0]['value']])
            else:
                self.query("DELETE FROM settings WHERE setting='forestchance'")
            self.query("UPDATE accounts SET badguy='', specialinc='' WHERE acctid=?", [self.accounts[PLAYER]])

    def form(self, body, action, without=()):
        """The page's one form posting to `action` (none of whose fields is named in `without`): its fields."""
        forms = Forms()
        forms.feed(body)
        found = [dict(fields) for at, fields in forms.forms if at == action and not set(without) & set(dict(fields))]
        self.assertEqual(1, len(found), f'{action}: ' + text(body)[:600])
        return found[0]

    def assertNoCode(self, body, label):
        """No debug line on the page holds a backtick: each code was written as markup."""
        for line in re.findall(r"<div class='debug'>(.*?)</div>", body, re.S):
            self.assertNotIn('`', line, label)

    def test_a_staff_member_with_the_flag_kills_the_dragon_and_no_debug_line_shows_a_code(self):
        """TESTS 2 (maintenance task 22d): a staff member with the flag, at level 15 and strong enough to win, presses
        Forest, Seek Out the Green Dragon and its button, Enter the cave, Confront the Green Dragon, Fight until the dragon
        falls, and Continue. Every page answers 200 with nothing in the PHP error log; the first page of the fight shows the
        dragon's four debug lines (lib/dragon_outcomes.php), each ending in a line break, and no debug line on any page
        holds a backtick. The dragon is slain: the account's dragon kills count 1. At a7f5775 the four lines ended in
        "`0`n" and "`n"."""
        acctid = self.accounts[SLAYER]
        self.query("UPDATE accounts SET level=15, seendragon=0, dragonkills=0, alive=1, hitpoints=3000, maxhitpoints=150, attack=500, "
                   "defense=500, turns=10, badguy='', specialinc='', specialmisc='' WHERE acctid=?", [acctid])
        browser, village = self.sign_in(SLAYER)
        forest = next(h for h, _ in offered(village) if kind(h) == 'forest.php?')
        path, status, body, errors = self.press(browser, forest)
        self.assertEqual((200, []), (status, errors))
        seek = next(h for h, _ in offered(body) if kind(h) == 'forest.php?op=dragon')
        path, status, body, errors = self.press(browser, seek)
        self.assertEqual((200, []), (status, errors))
        path, status, body, errors = self.press_form(browser, 'forest.php?op=dragon', self.form(body, 'forest.php?op=dragon'))
        self.assertEqual((200, []), (status, errors), text(body)[:300])
        cave = next(h for h, _ in offered(body) if kind(h) == 'dragon.php?')
        path, status, body, errors = self.press(browser, cave)
        self.assertEqual((200, []), (status, errors), text(body)[:300])
        pages = [body]
        path, status, body, errors = self.press_form(browser, 'dragon.php?op=begin', self.form(body, 'dragon.php?op=begin'))
        self.assertEqual((200, []), (status, errors), text(body)[:300])
        pages.append(body)
        lines = re.findall(r"<div class='debug'>(.*?)</div>", body, re.S)
        dragon = [line for line in lines if line.startswith('DEBUG: ')]
        self.assertEqual(['DEBUG: 0 modification points total.<br>\n', 'DEBUG: +0 allocated to attack.<br>\n',
                          'DEBUG: +0 allocated to defense.<br>\n', 'DEBUG: +0*5 to hitpoints.<br>\n'], dragon)
        for _ in range(40):
            if 'dragon.php?op=prologue1' in body:
                break
            path, status, body, errors = self.press_form(browser, 'dragon.php?op=fight', self.form(body, 'dragon.php?op=fight', ('auto',)))
            self.assertEqual((200, []), (status, errors), text(body)[:300])
            pages.append(body)
        self.assertIn('The Green Dragon', text(body))
        path, status, body, errors = self.press_form(browser, 'dragon.php?op=prologue1', self.form(body, 'dragon.php?op=prologue1'))
        self.assertEqual((200, []), (status, errors), text(body)[:300])
        pages.append(body)
        self.assertIn('Victory!', text(body))
        self.assertEqual(1, int(self.query('SELECT dragonkills FROM accounts WHERE acctid=?', [acctid])[0]['dragonkills']))
        for number, page in enumerate(pages):
            self.assertNotRegex(page, PHP_ERROR)
            self.assertNoCode(page, f'page {number}')

    def test_the_preferences_line_shows_a_posted_value_as_text(self):
        """Maintenance task 22d: the debug line prefs.php writes for each changed preference shows the posted value as text.
        A player with only the flag opens Preferences by the village's link and saves its form with a time format that
        holds "<i>" and a color code: the page answers 200 with nothing in the PHP error log, and the line reads "Setting
        timeformat to &lt;i&gt;&#0096;@[m/d h:ia]", each character as typed. At a7f5775 the value was written into the
        page as markup, an italic left open, and the code stayed in the line as its two characters."""
        acctid = self.accounts[PLAYER]
        prefs = self.query('SELECT prefs FROM accounts WHERE acctid=?', [acctid])[0]['prefs']
        try:
            browser, village = self.sign_in(PLAYER)
            href = next(h for h, _ in offered(village) if kind(h) == 'prefs.php?')
            path, status, body, errors = self.press(browser, href)
            self.assertEqual((200, []), (status, errors))
            fields = self.form(body, 'prefs.php?op=save')
            self.assertIn('timeformat', fields)
            path, status, body, errors = self.press_form(browser, 'prefs.php?op=save', {**fields, 'timeformat': '<i>`@[m/d h:ia]'})
            self.assertEqual((200, []), (status, errors), text(body)[:300])
            self.assertIn('Settings Saved', text(body))
            lines = re.findall(r"<div class='debug'>(.*?)</div>", body, re.S)
            self.assertIn('Setting timeformat to &lt;i&gt;&#0096;@[m/d h:ia]', lines)
            self.assertNotIn('<i>`@[m/d', body)
            self.assertNoCode(body, 'prefs.php?op=save')
        finally:
            self.query('UPDATE accounts SET prefs=? WHERE acctid=?', [prefs, acctid])


if __name__ == '__main__':
    unittest.main()
