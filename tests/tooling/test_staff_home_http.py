"""Staff home's dashboard and the Staff chat page over HTTP (Maintenance task 14; docs/MAINT14-20261203.md).

Staff home shows what needs attention, in place of 1.1.2's Grotto flavour text: the update notice as before; four health
tiles (daily maintenance, account mail, the update check, sign-ups), each with its state in words and a link to where it
is fixed; "Waiting for staff" (petitions waiting and in progress, bans ending in the next 7 days, comments today), each
count a link to its page; and "Recent changes", the game log's last ten lines, escaped. Each part shows only to staff
whose flags open the page it comes from. The flavour text and the staff chat moved to their own page, Staff chat
(superuser.php?op=chat), reached from Staff home.

These tests take the staff member's path: they sign in through the home page's form, press the village's Staff home link
and the page's own links, and follow every redirect by its Location header. Each fails at b23201b, where Staff home is
the flavour text and the chat.

As test_staff_shell_http.py, whose helpers it borrows (the module, not its test class, so that no test runs twice), the
server runs on a symlinked copy of the tree with its own configuration file, on the installed test database the shard's
install left, with mail going to a capture. The synthetic rows carry the class's marker and are removed; the settings
a test changes are put back. Nothing here runs daily maintenance or the update check: the tiles read what those store,
so the tests store it as they do (lib/maintenance.php, lib/update_check.php), and the page connects nowhere.

The page at 390 wide is checked in a browser locally (the evidence doc); CI runs no browser.
"""
import datetime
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
from loopback_server import start_php_server, link_game_tree  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import ERROR, text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

PASSWORD = 'Synthetic staff home password'
ALL, MODERATOR, NOCONFIG, CONFIG, TRANSLATOR, PLAYER = ('StaffHomeAll', 'StaffHomeModerator', 'StaffHomeNoConfig', 'StaffHomeConfig',
                                                       'StaffHomeTranslator', 'StaffHomePlayer')
MARKER = 'sh14-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
# The settings the tiles read that these tests change, put back after each test.
SETTINGS = ('maintenance_last_run', 'update_check', 'update_check_last', 'allowcreation', 'signup_hourly')
FLAVOUR = 'You duck into a secret cave that few know about.'
CHAT = 'Engage in idle conversation with other gods:'
RELEASES = 'https://github.com/Dragonsys/lotgd-resurrection-enhanced/releases/tag/v'

TILE = re.compile(r'<li class="rz-tile rz-tile-(?P<ok>ok|attention|off)"><h3 class="rz-tile-title">(?P<title>[^<]*)</h3>'
                  r'(?P<flag><p class="rz-tile-flag">Needs attention</p>)?<p class="rz-tile-state">(?P<state>[^<]*)</p>'
                  r'(?P<lines>(?:<p class="rz-tile-line">[^<]*</p>)*)<p class="rz-tile-links">(?P<links>.*?)</p></li>')
QUEUE = re.compile(r'<li><a class="rz-queue-item" href="(?P<href>[^"]*)"><span class="rz-queue-text"><span class="rz-queue-name">(?P<name>[^<]*)</span>'
                   r'<span class="rz-queue-detail">(?P<detail>[^<]*)</span></span><span class="rz-queue-count">(?P<count>[^<]*)</span></a></li>')
RECENT = re.compile(r'<li><span class="rz-recent-when">(?P<when>[^<]*)</span> <span class="rz-recent-cat">(?P<cat>[^<]*)</span> '
                    r'<span class="rz-recent-text">(?P<text>[^<]*)</span>(?: <span class="rz-recent-who">\((?P<who>[^<]*)\)</span>)?</li>')
LINK = re.compile(r'<a href="(?P<href>[^"]*)">(?P<label>[^<]*)</a>')
NOTICE = re.compile(r'<div class="rz-update-notice" role="status">.*?</div>', re.S)


def unescape(value):
    return html.unescape(value)


def duration(seconds):
    """A length of time as the page words it: days and hours from a day up, else hours and minutes."""
    days, hours, minutes = seconds // 86400, seconds % 86400 // 3600, seconds % 3600 // 60
    unit = (lambda n, word: f'{n} {word}' + ('' if n == 1 else 's'))
    parts = ([unit(days, 'day')] if days else []) + ([unit(hours, 'hour')] if hours else []) + ([unit(minutes, 'minute')] if minutes and not days else [])
    return ' '.join(parts) or 'less than a minute'


class StaffHomeHttpTests(game_clock.ClockPinned):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-staff-home-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        link_game_tree(ROOT, cls.tree, leave_out={'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'})
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            f = cls.flags
            # Every staff flag: each single flag, but those that give no staff page (SU_DOESNT_GIVE_GROTTO) and those any
            # player may hold (SU_ANYONE_CAN_SET: debug output, PHP notices).
            single = 0
            for value in f.values():
                if value & (value - 1) == 0:
                    single |= value
            every = single & ~(f['SU_DOESNT_GIVE_GROTTO'] | f['SU_ANYONE_CAN_SET'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts = {}
            for login, flags in ((ALL, every), (MODERATOR, f['SU_EDIT_COMMENTS']), (NOCONFIG, every & ~(f['SU_EDIT_CONFIG'] | f['SU_MEGAUSER'])),
                                 (CONFIG, f['SU_EDIT_CONFIG']), (TRANSLATOR, f['SU_IS_TRANSLATOR']), (PLAYER, 0)):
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
                cls.remove_rows()
                for acctid in getattr(cls, 'accounts', {}).values():
                    cls.query('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid])
                    for table, column in (('commentary', 'author'), ('accounts_output', 'acctid'), ('accounts', 'acctid')):
                        cls.query(f'DELETE FROM {table} WHERE {column}=?', [acctid])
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
        """Removes every synthetic row the class made: they all carry MARKER."""
        like = '%' + MARKER + '%'
        cls.query('DELETE FROM petitions WHERE body LIKE ?', [like])
        cls.query('DELETE FROM bans WHERE banreason LIKE ?', [like])
        cls.query('DELETE FROM commentary WHERE comment LIKE ? OR section LIKE ?', [like, MARKER[:12] + '%'])
        cls.query('DELETE FROM gamelog WHERE message LIKE ?', [like])

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.saved = {row['setting']: row['value'] for row in self.query(
            'SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))}

    def tearDown(self):
        try:
            self.remove_rows()
            for key in SETTINGS:
                self.setting(key, self.saved.get(key))
        finally:
            # Nothing in the PHP error log.
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT)))
        return php_output(result, 'php_eval')

    @classmethod
    def query(cls, sql, parameters=()):
        """One statement on the class's own connection (test_staff_shell_http.DB_LOOP): its rows."""
        cls.db.stdin.write(json.dumps([sql, list(parameters)]) + '\n')
        cls.db.stdin.flush()
        answer = json.loads(cls.db.stdout.readline() or '{"error": "the database helper stopped"}')
        if isinstance(answer, dict):
            raise AssertionError('Fixture query failed: ' + answer['error'])
        return answer

    @classmethod
    def make_account(cls, login, flags):
        """An account with PASSWORD, seen now, at the village: its acctid."""
        address = login.lower() + '@example.org'
        values = {'login': login, 'name': 'Farmboy ' + login, 'password': cls.hash, 'superuser': flags, 'emailaddress': address,
                  'emailverified': address, 'locked': 0, 'emailvalidation': '', 'lastip': '192.0.2.14', 'uniqueid': hashlib.md5(login.encode()).hexdigest(),
                  'regdate': '2026-12-01 00:00:00', 'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:0:{}',
                  'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': ''}
        cls.query('DELETE FROM accounts WHERE login=?', [login])
        columns = ','.join('`' + k + '`' for k in values)
        cls.query('INSERT INTO accounts (' + columns + ',laston,lasthit,lastmotd) VALUES (' + ','.join('?' * len(values)) + ',NOW(),NOW(),NOW())', list(values.values()))
        acctid = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        cls.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        return acctid

    def setting(self, key, value):
        """Stores a setting's row, or removes it (None)."""
        self.query('DELETE FROM settings WHERE setting=?', [key])
        if value is not None:
            self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [key, value])

    def server_time(self, seconds=0):
        """The game server's local time `seconds` from now, as the game stores dates (date('Y-m-d H:i:s'))."""
        return self.php_eval(f"echo date('Y-m-d H:i:s', time() + ({int(seconds)}));")

    @staticmethod
    def utc(seconds=0):
        """UTC `seconds` from now, as daily maintenance records its runs (gmdate('Y-m-d H:i:s'))."""
        return (datetime.datetime.now(datetime.timezone.utc) + datetime.timedelta(seconds=seconds)).strftime('%Y-%m-%d %H:%M:%S')

    def count(self, sql, parameters=()):
        return int(self.query(sql, parameters)[0]['n'])

    # The staff member's path ----------------------------------------------------------------------------------------

    def local(self, base, location):
        origin = f'http://127.0.0.1:{self.port}/'
        absolute = urllib.parse.urljoin(origin + base, location)
        self.assertTrue(absolute.startswith(origin), absolute)
        return absolute[len(origin):]

    def follow(self, browser, path, data=None):
        """The request, then every redirect by its Location header: [(path, status, headers, body)]."""
        hops = []
        while True:
            status, headers, body = browser.request(path, data)
            hops.append((path, status, headers, body))
            if status not in (301, 302, 303, 307, 308):
                self.assertNotRegex(body, ERROR, path)
                return hops
            self.assertLess(len(hops), 10, [hop[:2] for hop in hops])
            path, data = self.local(path, headers['Location']), None

    def form(self, body, match):
        """The fields of the one form whose action `match` accepts: (action, {name: value})."""
        forms = Forms()
        forms.feed(body)
        found = [(target, fields) for target, fields in forms.forms if match(target)]
        self.assertEqual(1, len(found), [target for target, _ in forms.forms])
        return found[0][0], dict(found[0][1])

    def press(self, browser, body, address):
        """Presses the page's link to `address` (its key as shell.normal() gives it, or its address in staff/, which the link
        must be; the fragment kept on the link and left out of the request, as a browser does): the final page's (path, status, body)."""
        hrefs = [html.unescape(h) for h in re.findall(r'<a [^>]*href="([^"]+)"', body)]
        href = next((h for h in hrefs if shell.normal(h) == shell.normal(address)), None)
        self.assertIsNotNone(href, f'no link to {address} on the page: ' + ', '.join(sorted({shell.normal(h) for h in hrefs}))[:1500])
        shell.check_address(self, href, address)
        hops = self.follow(browser, href.split('#')[0])
        return hops[-1][0], hops[-1][1], hops[-1][3]

    def sign_in(self, login):
        """Signs `login` in through the home page's form, on to the village: (browser, village)."""
        # A game-day boundary can pass between the reset and the first hit (the game keeps four days a real day, at 00:00,
        # 06:00, 12:00 and 18:00 UTC, and a slow run crosses one): that hit begins a new day, whose page offers Continue as a
        # form, not a link to the village. The reset puts the last hit past the boundary, so the sign-in is begun again.
        acctid = self.accounts[login]
        for attempt in range(3):
            self.query("UPDATE accounts SET restorepage='village.php', allowednavs='a:0:{}', loggedin=0, laston=NOW(), lasthit=NOW() WHERE acctid=?", [acctid])
            self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
            browser = Browser(self.port)
            status, _, home = browser.request('home.php')
            self.assertEqual(200, status)
            hops = self.follow(browser, 'login.php', {**self.form(home, lambda target: target == 'login.php')[1], 'name': login, 'password': PASSWORD})
            body = hops[-1][3]
            for _ in range(3):
                if re.search(r'href="forest\.php', body):
                    return browser, body
                if attempt < 2 and 'action="newday.php' in body:
                    break
                body = self.press(browser, body, 'village.php')[2]
            else:
                self.fail('the sign-in did not lead to the village: ' + text(body)[:500])

    def staff_home(self, login):
        """Signs a staff member in and presses the village's Staff home: (browser, village, Staff home)."""
        browser, village = self.sign_in(login)
        path, status, body = self.press(browser, village, 'superuser.php')
        self.assertEqual((200, 'staff/superuser.php'), (status, path.split('?')[0]))
        self.assertEqual('Staff home', shell.title(body))
        return browser, village, body

    def again(self, browser, body):
        """Staff home again, by the shell's Staff home entry on `body`, the last page the browser was shown (a link from an
        earlier page is refused by the game's navigation check, which shows the last page again)."""
        path, status, home = self.press(browser, body, 'superuser.php')
        self.assertEqual(200, status)
        return home

    # Reading the page -----------------------------------------------------------------------------------------------

    def dashboard(self, body):
        """Staff home's parts: {'tiles': {title: tile}, 'queue': {name: (count, detail, href)}, 'recent': [(when, category,
        text, who)] or None when the section is not shown, 'notice': the update notice's text or None, 'none': whether the
        nothing-for-your-flags line shows}. A tile is {'ok', 'flag', 'state', 'lines', 'links': [(label, href)]}."""
        start = body.index('<div class="rz-staffhome">')
        part = body[start:body.index('</main>', start)]
        tiles = {}
        for m in TILE.finditer(part):
            tiles[unescape(m['title'])] = {'ok': m['ok'], 'flag': m['flag'] is not None, 'state': unescape(m['state']),
                                           'lines': [unescape(line) for line in re.findall(r'<p class="rz-tile-line">([^<]*)</p>', m['lines'])],
                                           'links': [(unescape(l['label']), unescape(l['href'])) for l in LINK.finditer(m['links'])]}
        self.assertEqual(part.count('<li class="rz-tile '), len(tiles), 'a tile the pattern does not read')
        queue = {unescape(m['name']): (unescape(m['count']), unescape(m['detail']), unescape(m['href'])) for m in QUEUE.finditer(part)}
        self.assertEqual(part.count('class="rz-queue-item"'), len(queue), 'a count the pattern does not read')
        recent = None
        if '<h2 id="rz-log-title" class="rz-staffhome-head">Recent changes</h2>' in part:
            recent = [(unescape(m['when']), unescape(m['cat']), unescape(m['text']), unescape(m['who'] or '')) for m in RECENT.finditer(part)]
            self.assertEqual(part.count('<li><span class="rz-recent-when">'), len(recent), 'a line the pattern does not read')
        notice = NOTICE.findall(body)
        self.assertLessEqual(len(notice), 1)
        return {'tiles': tiles, 'queue': queue, 'recent': recent, 'notice': text(notice[0]).strip() if notice else None,
                'none': 'class="rz-staffhome-none">Nothing here for your staff flags' in part}

    def content_links(self, body):
        """The links in Staff home's content (its tiles, counts and Recent changes), in order: [(label, href)]."""
        start = body.index('<div class="rz-staffhome">')
        part = body[start:body.index('</main>', start)]
        return [(text(label).strip(), html.unescape(href)) for href, label in re.findall(r'<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>', part, re.S)]

    # Synthetic data -------------------------------------------------------------------------------------------------

    def petitions(self):
        """One petition in each of the eight states, and a second waiting one that came in 3000 days and 5 hours ago."""
        player = self.accounts[PLAYER]
        for status in range(8):
            self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,?,?,?,'','192.0.2.14',?)",
                       [player, self.server_time(-600), status, f'[description] {MARKER} state {status}', MARKER[:32]])
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,?,0,?,'','192.0.2.14',?)",
                   [player, self.server_time(-(3000 * 86400 + 5 * 3600 + 600)), f'[description] {MARKER} the oldest', MARKER[:32]])

    def bans(self):
        """Bans ending in 3 days and in 30 days, a permanent one, one that ended yesterday, and one whose end date is today,
        earlier today (maintenance task 15: it holds until midnight, as sign-in treats it, so it counts)."""
        today = self.php_eval("echo date('Y-m-d 00:00:00');")
        for ip, ends in (('192.0.2.141', 3 * 86400), ('192.0.2.142', 30 * 86400), ('192.0.2.143', None), ('192.0.2.144', -86400), ('192.0.2.145', 'today')):
            self.query("INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner,lasthit) VALUES (?,'',?,?,'StaffHomeAll',NOW())",
                       [ip, None if ends is None else today if ends == 'today' else self.server_time(ends), f'{MARKER} ban'])

    def comments(self):
        """Four comments today in three sections, and one before today."""
        sections = [MARKER[:12] + suffix for suffix in ('a', 'b', 'c')]
        for section in (sections[0], sections[0], sections[1], sections[2]):
            self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)', [section, self.accounts[PLAYER], f'{MARKER} today', self.server_time()])
        yesterday = self.php_eval("echo date('Y-m-d 23:00:00', strtotime('yesterday'));")
        self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)', [sections[0], self.accounts[PLAYER], f'{MARKER} yesterday', yesterday])

    def log_lines(self, count):
        """`count` game log lines, oldest first, every other one made by ALL: [(category, message, who)]."""
        made = []
        for n in range(count):
            line = ('staffhome', f'Synthetic change {n} {MARKER}', self.accounts[ALL] if n % 2 else 0)
            self.query("INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,?)", [line[1], line[0], self.server_time(), line[2]])
            made.append(line)
        return made

    def counts(self, home):
        """The page's counts, as numbers, and their details."""
        return {name: (int(count.replace(',', '')), detail, href) for name, (count, detail, href) in self.dashboard(home)['queue'].items()}

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_a_sign_in_a_game_day_boundary_interrupts_is_begun_again(self):
        """The helper every staff page test signs in with: a game-day boundary passing between its reset and the first hit
        (the last hit then lies in the previous game day, and the hit begins a new day, whose page offers Continue as a form,
        not a link to the village; a CI run crossing 00:00 UTC failed on it) leaves the account at the village on the second
        reset."""
        resets = []
        query = self.query

        def interrupted(sql, parameters=()):
            if sql.startswith("UPDATE accounts SET restorepage='village.php'"):
                resets.append(sql)
                if len(resets) == 1:
                    sql = sql.replace('lasthit=NOW()', 'lasthit=NOW() - INTERVAL 7 HOUR')
            return query(sql, parameters)

        self.query = interrupted
        try:
            browser, village = self.sign_in(MODERATOR)
        finally:
            del self.query
        self.assertEqual(2, len(resets))
        self.assertRegex(village, r'href="forest\.php')

    def test_every_flag_sees_each_tile_count_and_line(self):
        """TESTS 1: an account with every staff flag sees the four health tiles, the four counts and the game log's last
        ten lines, each with the right values: petitions in each state, bans ending in 3 and in 30 days, comments today
        across sections, the game log; maintenance never run, then run (on schedule, late, failed); account mail off, with
        the Account mail page's reasons; the update check off, then on (not yet run, a release available, up to date);
        sign-ups open and closed, the hourly limit and the number of accounts."""
        browser, village, home = self.staff_home(ALL)
        before = self.counts(home)
        self.assertEqual(['Petitions waiting', 'Petitions in progress', 'Bans ending in the next 7 days', 'Comments today'], list(before))
        self.petitions()
        self.bans()
        self.comments()
        lines = self.log_lines(11)
        home = self.again(browser, home)
        after = self.counts(home)
        # Each count is what the database holds, and grew by exactly the synthetic rows it counts.
        waiting = self.count('SELECT COUNT(*) AS n FROM petitions WHERE status=0')
        progress = self.count('SELECT COUNT(*) AS n FROM petitions WHERE status=1')
        self.assertEqual((waiting, before['Petitions waiting'][0] + 2), (after['Petitions waiting'][0], after['Petitions waiting'][0]))
        self.assertEqual((progress, before['Petitions in progress'][0] + 1), (after['Petitions in progress'][0], after['Petitions in progress'][0]))
        oldest = self.query('SELECT body FROM petitions WHERE status=0 ORDER BY date LIMIT 1')[0]['body']
        self.assertEqual(f'[description] {MARKER} the oldest', oldest)
        self.assertEqual('Unhandled; the oldest came in 3000 days 5 hours ago.', after['Petitions waiting'][1])
        # Maintenance task 16 (4e): the status's name since task 15, In progress (task 14: "Marked In-Progress.").
        self.assertEqual('Marked In progress.', after['Petitions in progress'][1])
        # Sign-in's rule (maintenance task 15): the 3-day ban and the one whose end date is today, not the others.
        self.assertEqual(before['Bans ending in the next 7 days'][0] + 2, after['Bans ending in the next 7 days'][0],
                         'the 3-day ban and the one ending today, not the others')
        in_force = self.count("SELECT COUNT(*) AS n FROM bans WHERE (banexpire IS NULL OR banexpire>=?) AND banexpire IS NOT NULL AND banexpire<=?",
                              [self.php_eval("echo date('Y-m-d');"), self.server_time(7 * 86400)])
        self.assertEqual(in_force, after['Bans ending in the next 7 days'][0])
        # The first to end is the one ending today, at midnight: hours and minutes from now (a day or more: days and hours).
        self.assertRegex(after['Bans ending in the next 7 days'][1], r'\AThe first ends in (?:[0-9]+ days?(?: [0-9]+ hours?)?|[0-9]+ hours?(?: [0-9]+ minutes?)?|[0-9]+ minutes?|less than a minute)\.\Z')
        self.assertEqual(before['Comments today'][0] + 4, after['Comments today'][0])
        sections = self.count("SELECT COUNT(DISTINCT section) AS n FROM commentary WHERE postdate>=?", [self.php_eval("echo date('Y-m-d 00:00:00');")])
        self.assertEqual(f'In {sections} section{"" if sections == 1 else "s"}, since midnight server time.', after['Comments today'][1])
        self.assertEqual({'Petitions waiting': 'staff/viewpetition.php', 'Petitions in progress': 'staff/viewpetition.php',
                          'Bans ending in the next 7 days': 'staff/user.php?op=removeban&duration=1+week', 'Comments today': 'staff/moderate.php'},
                         {name: href for name, (_, _, href) in after.items()})
        # Recent changes: the last ten lines, newest first, the eleventh gone; who made one, where there is one.
        name = 'Farmboy ' + ALL
        shown = self.dashboard(home)['recent']
        self.assertEqual([(category, message, name if who else '') for category, message, who in reversed(lines[1:])], [line[1:] for line in shown])
        for when, *_ in shown:
            self.assertRegex(when, r'\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\Z')
        self.assertIn(('Open the Game log', 'staff/gamelog.php'), self.content_links(home))

        # Daily maintenance: never run, on schedule, late (a game day and an hour), failed.
        stored = {row['setting']: row['value'] for row in self.query(
            "SELECT setting,value FROM settings WHERE setting IN ('daysperday','webcron_enabled','webcron_secret_hash')")}
        perday = int(stored.get('daysperday') or 4)
        day = 86400 // (perday if 1 <= perday <= 6 else 4)
        web_line = 'Web maintenance is ' + ('on.' if stored.get('webcron_enabled') == '1' and len(stored.get('webcron_secret_hash', '')) == 64 else 'off.')
        link = [('Open Web maintenance', 'staff/configuration.php?op=webcron')]
        self.setting('maintenance_last_run', None)
        home = self.again(browser, home)
        tile = self.dashboard(home)['tiles']['Daily maintenance']
        self.assertEqual({'ok': 'attention', 'flag': True, 'state': 'Never run', 'links': link,
                          'lines': ['Daily maintenance has not run yet: run cron.php on a schedule, or turn on web maintenance.', web_line]}, tile)
        for path, result, age, state, ok, words in [
                ('cli', 'complete', 1800, 'On schedule', 'ok', 'by the scheduler (cron.php): complete.'),
                ('web', 'already-complete', 1800, 'On schedule', 'ok', 'by web maintenance (webcron.php): already done for that game day.'),
                ('cli', 'complete', day + 3600 + 600, 'Late', 'attention', 'by the scheduler (cron.php): complete.'),
                ('web', 'failed', 600, 'Failed', 'attention', 'by web maintenance (webcron.php): failed (see the PHP error log).')]:
            with self.subTest(result=result, age=age):
                ran = self.utc(-age)
                self.setting('maintenance_last_run', json.dumps({'time': ran, 'path': path, 'result': result}))
                home = self.again(browser, home)
                tile = self.dashboard(home)['tiles']['Daily maintenance']
                self.assertEqual((ok, ok == 'attention', state, link, web_line), (tile['ok'], tile['flag'], tile['state'], tile['links'], tile['lines'][1]))
                self.assertRegex(tile['lines'][0], r'\ALast ran ' + re.escape(ran) + r' UTC \((?:[0-9]+ (?:days?|hours?|minutes?) ?)+ ago\) ' + re.escape(words)
                                 + (re.escape(f' That is more than a game day ({duration(day)}) and an hour ago: check its schedule.') if state == 'Late' else '') + r'\Z')
                self.assertEqual(2, len(tile['lines']))

        # Account mail: off, as the shard's install leaves it, with the reasons the Account mail page gives.
        home = self.again(browser, home)
        tile = self.dashboard(home)['tiles']['Account mail']
        self.assertEqual([('Open Account mail', 'staff/configuration.php?op=accountmail')], tile['links'])
        path, status, page = self.press(browser, home, 'configuration.php?op=accountmail')
        self.assertEqual(200, status)
        reasons = [unescape(line) for line in re.findall(r'<li>([^<]*)</li>', (re.search(r'<ul class="rz-accountmail-conditions">(.*?)</ul>', page, re.S) or [None, ''])[1])]
        self.assertIn(tile['state'], ('Off', 'Off, not ready'))
        self.assertEqual(('off', False), (tile['ok'], tile['flag']))
        self.assertEqual(reasons if reasons else ['Every condition holds: it can be turned on.'], tile['lines'])
        self.assertEqual('Off, not ready' if reasons else 'Off', tile['state'])

        # The update check: off, then on with no check yet, a newer release found, and this version up to date.
        self.setting('update_check', '0')
        self.setting('update_check_last', None)
        home = self.again(browser, page)
        board = self.dashboard(home)
        settings_link = [('Open Updates in Settings', 'staff/configuration.php#rz-update-title')]
        self.assertEqual({'ok': 'attention', 'flag': True, 'state': 'Off', 'links': settings_link,
                          'lines': ['This server does not ask for new releases, so a fix can go unnoticed.']}, board['tiles']['Update check'])
        self.assertTrue(board['notice'].startswith('The update check is off'), board['notice'])
        self.setting('update_check', '1')
        home = self.again(browser, home)
        tile = self.dashboard(home)['tiles']['Update check']
        self.assertEqual({'ok': 'ok', 'flag': False, 'state': 'On, not yet run', 'links': settings_link,
                          'lines': ['No check has run yet: the first comes with daily maintenance.']}, tile)
        version = self.php_eval("require getenv('ROOT') . '/src/Version.php'; echo \\Resurrection\\Version::CURRENT;")
        for latest, state, ok, line in [('9.9.9', '9.9.9 available', 'attention', f'The check at 2026-12-03 06:00:00 UTC found LoGD: Enhanced 9.9.9. This server runs {version}.'),
                                         ('1.0.0', 'Up to date', 'ok', f'The check at 2026-12-03 06:00:00 UTC found 1.0.0 the latest release. This server runs {version}.')]:
            with self.subTest(latest=latest):
                self.setting('update_check_last', json.dumps({'time': '2026-12-03 06:00:00', 'result': 'ok', 'latest': latest, 'url': RELEASES + latest}))
                home = self.again(browser, home)
                board = self.dashboard(home)
                self.assertEqual({'ok': ok, 'flag': ok == 'attention', 'state': state, 'links': settings_link, 'lines': [line]}, board['tiles']['Update check'])
                self.assertEqual(latest == '9.9.9', (board['notice'] or '').startswith('LoGD: Enhanced 9.9.9 is available.'), board['notice'])
        self.setting('update_check', '0')

        # Sign-ups: open, then closed; the hourly limit; the number of accounts, linked to Accounts (Edit Users).
        self.setting('signup_hourly', '7')
        for allowed, state, ok, line in [('1', 'Open', 'ok', 'New players can make an account.'), ('0', 'Closed', 'off', 'Nobody can make a new account.')]:
            with self.subTest(allowcreation=allowed):
                self.setting('allowcreation', allowed)
                home = self.again(browser, home)
                accounts = self.count('SELECT COUNT(*) AS n FROM accounts')
                self.assertEqual({'ok': ok, 'flag': False, 'state': state, 'lines': [line, 'At most 7 accounts an hour from one address.'],
                                  'links': [('Open Sign-ups and accounts in Settings', 'staff/configuration.php#rz-group-accounts'),
                                            (f'{accounts:,} accounts in all', 'staff/user.php')]}, self.dashboard(home)['tiles']['Sign-ups'])
        self.assertEqual(['Daily maintenance', 'Account mail', 'Update check', 'Sign-ups'], list(self.dashboard(home)['tiles']))

    def test_each_account_sees_only_its_own_items(self):
        """TESTS 2: a moderator-only account's Staff home shows only Comments today; an account with every flag but Edit
        Game Configurations (and megauser) sees the petitions, bans and comments and no health tile, no game log line and
        no update notice; an account with only Edit Game Configurations sees the tiles and the game log and no count, and
        no number of accounts (Edit Users); a translator sees what its flag opens (since maintenance task 17, in place of
        "nothing here is for your flags"): Untranslated texts and the translation tool, and the T links switch."""
        self.setting('update_check', '0')
        self.log_lines(2)
        expected = {
            MODERATOR: ([], ['Comments today'], False),
            NOCONFIG: ([], ['Petitions waiting', 'Petitions in progress', 'Bans ending in the next 7 days', 'Comments today'], False),
            CONFIG: (['Daily maintenance', 'Account mail', 'Update check', 'Sign-ups'], [], True),
            TRANSLATOR: ([], [], False),
        }
        for login, (tiles, counts, config) in expected.items():
            with self.subTest(login=login):
                browser, village, home = self.staff_home(login)
                board = self.dashboard(home)
                self.assertEqual(tiles, list(board['tiles']))
                self.assertEqual(counts, list(board['queue']))
                self.assertEqual(config, board['recent'] is not None)
                self.assertEqual(config, board['notice'] is not None)
                self.assertFalse(board['none'])
                # The translator's section shows for every account holding the flag: the translator, and the account
                # with every flag but Edit Game Configurations.
                self.assertEqual(login in (NOCONFIG, TRANSLATOR), 'Your translator flag opens two things:' in text(home))
                links = [href for _, href in self.content_links(home)]
                self.assertEqual(config, any(href.startswith('staff/configuration.php') for href in links), links)
                self.assertEqual(config, 'staff/gamelog.php' in links, links)
                self.assertEqual(config, MARKER in home, 'a game log line')
                if login == CONFIG:
                    self.assertEqual([('Open Sign-ups and accounts in Settings', 'staff/configuration.php#rz-group-accounts')], board['tiles']['Sign-ups']['links'])
                    self.assertNotIn('staff/user.php', links)
                if login == NOCONFIG:
                    self.assertNotIn('rz-staffhome-health', home)
                    self.assertNotIn('Recent changes', text(home))
                    self.assertNotIn('rz-update', home)

    def test_game_log_markup_shows_as_text(self):
        """TESTS 3: a game log line holding markup, an entity and the game's colour codes shows on Staff home as its text,
        escaped, never as markup."""
        message = f'<b>Bold</b> <script>alert(1)</script> <img src=x onerror=alert(2)> &amp; `4red`0 {MARKER}'
        self.query("INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,0)", [message, '<i>cat</i>', self.server_time()])
        browser, village, home = self.staff_home(ALL)
        recent = self.dashboard(home)['recent']
        self.assertEqual(('<i>cat</i>', f'<b>Bold</b> <script>alert(1)</script> <img src=x onerror=alert(2)> &amp; red {MARKER}', ''), recent[0][1:])
        for raw in ('<b>Bold</b>', '<script>alert(1)', '<img src=x', '<i>cat</i>'):
            self.assertNotIn(raw, home)
        self.assertIn('&lt;b&gt;Bold&lt;/b&gt; &lt;script&gt;alert(1)&lt;/script&gt; &lt;img src=x onerror=alert(2)&gt; &amp;amp; red ' + MARKER, home)

    def test_each_link_on_the_home_opens_its_page_in_the_shell(self):
        """TESTS 4: every link in Staff home's content, pressed from Staff home, opens its page in the staff shell with its
        entry marked (a link to a part of Settings opens Settings, which holds that part), and Staff chat opens the chat."""
        self.setting('update_check', '0')
        self.petitions()
        self.log_lines(1)
        browser, village, home = self.staff_home(ALL)
        waiting = self.count('SELECT COUNT(*) AS n FROM petitions WHERE status=0')
        expected = {
            'staff/configuration.php?op=webcron': ('Web maintenance', None),
            'staff/configuration.php?op=accountmail': ('Account mail', None),
            'staff/configuration.php#rz-update-title': ('Settings', 'id="rz-update-title"'),
            'staff/configuration.php#rz-group-accounts': ('Settings', 'id="rz-group-accounts"'),
            'staff/user.php': ('Accounts', None),
            'staff/viewpetition.php': (f'Petitions, {waiting} waiting', None),
            'staff/user.php?op=removeban&duration=1+week': ('Bans', 'within 1 week. A ban holds through the whole of its end date'),
            'staff/moderate.php': ('Moderation', None),
            'staff/gamelog.php': ('Game log', None),
            # Maintenance task 17: a translator's Staff home names Untranslated texts, what the translator flag opens.
            'staff/untranslated.php': ('Untranslated texts', None),
        }
        links = self.content_links(home)
        self.assertEqual(sorted(expected), sorted({href for _, href in links}))
        for label, href in links:
            with self.subTest(link=label):
                path, status, page = self.press(browser, home, href)
                self.assertEqual((200, href.split('#')[0].split('?')[0]), (status, path.split('?')[0]))
                self.assertEqual(['rz-page rz-staff'], re.findall(r'<body class="([^"]*)">', page))
                entry, holds = expected[href]
                self.assertEqual([entry], [item[2] for item in shell.staff_nav(page) if item[5]])
                if holds:
                    self.assertIn(holds, page if holds.startswith('id=') else text(page))
                self.assertIsNotNone(shell.footer(page))
                self.assertEqual(shell.footer(village), shell.footer(page))
                home = self.again(browser, page)
        path, status, chat = self.press(browser, home, 'superuser.php?op=chat')
        self.assertEqual((200, 'Staff chat'), (status, shell.title(chat)))
        self.assertEqual(['Staff home'], [item[2] for item in shell.staff_nav(chat) if item[5]])

    def test_the_staff_chat_has_its_own_page(self):
        """TESTS 5: the Grotto's flavour text and the staff chat are on their own page, Staff chat, reached from Staff home
        by its link; Staff home holds neither. A comment posted with the chat's form is stored in the same section as
        before ("superuser"), shows on the page, and the moderator and the administrator both see it."""
        browser, village, home = self.staff_home(ALL)
        self.assertNotIn(FLAVOUR, text(home))
        self.assertNotIn(CHAT, text(home))
        self.assertNotIn('rz-talkform', home)
        self.assertEqual([('', 'Staff chat', 'superuser.php?op=chat')], [(n['key'], n['label'], n['address']) for n in shell.page_links(home)])
        path, status, chat = self.press(browser, home, 'superuser.php?op=chat')
        self.assertEqual((200, 'Staff chat'), (status, shell.title(chat)))
        self.assertEqual(['rz-page rz-staff'], re.findall(r'<body class="([^"]*)">', chat))
        self.assertIn(FLAVOUR, text(chat))
        self.assertIn(CHAT, text(chat))
        self.assertNotIn('rz-staffhome', chat)
        action, fields = self.form(chat, lambda target: 'comment=1' in target)
        self.assertEqual('superuser', fields['section'])
        line = f'Synthetic staff chat line {MARKER}'
        hops = self.follow(browser, action.lstrip('/'), {**fields, 'insertcommentary': line})
        self.assertEqual(200, hops[-1][1])
        self.assertEqual('superuser.php?op=chat', shell.normal(hops[-1][0]).split('&comment=')[0])
        self.assertIn(line, text(hops[-1][3]))
        self.assertEqual([{'section': 'superuser', 'author': str(self.accounts[ALL])}],
                         [{k: str(v) for k, v in row.items()} for row in self.query('SELECT section,author FROM commentary WHERE comment=?', [line])])
        # Another staff member sees it on the same page.
        other, _, other_home = self.staff_home(MODERATOR)
        path, status, other_chat = self.press(other, other_home, 'superuser.php?op=chat')
        self.assertEqual(200, status)
        self.assertIn(line, text(other_chat))
        self.query('DELETE FROM commentary WHERE comment=?', [line])


if __name__ == '__main__':
    unittest.main()
