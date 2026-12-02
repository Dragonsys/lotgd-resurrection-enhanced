"""Game Settings over HTTP, as a staff member uses it (Maintenance task 11; docs/MAINT11-20261202.md).

The page shows the core settings in ten groups in place of 1.1.2's 28 tabs, each setting with a plain label, a help line
and its key; every note its layout declares; the setup checklist; and, for the ten settings that delete data, move the
game day or change what every page sends, a confirmation page from the server before anything is saved. These tests
take the staff member's path: they sign in through the home page's form, press the Grotto's link and Game Settings'
link, press the page's own buttons with the fields a browser sends, and follow every redirect by its Location header.
Each fails at f79d853 (the tabbed page) and passes with the task.

As test_anonymous_sessions_http.py, the server runs on a symlinked copy of the tree with its own configuration file, on
the installed test database the shard's install left, with mail going to a capture: nothing leaves the machine. Each test
puts back every setting row, stored location and game log line it changes, and removes every account it makes.

The find box and the save bar are script (assets/ui/showform.js), and CI runs no browser (tests/browser/ holds local
checks only). So the page is checked here as a browser without script gets it: every group open, the find box and the
save bar hidden until the script shows them, a Save at the end of each group and of the form, and the save working. The
script's own check in a browser is recorded in the task's evidence doc.
"""
import hashlib
import html
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import time
import unittest
import urllib.parse

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import ADMIN, ERROR, INLINE, SENDER, SERVER_URL, text  # noqa: E402
from test_anonymous_sessions_http import BUILT_IN_SERVER_WARNING, Browser, Forms, Links  # noqa: E402

PASSWORD = 'Synthetic game settings password'
STAFF = 'GameSettingsStaff'
SAVE, CONFIRM = 'configuration.php?op=save', 'configuration.php?op=confirm'
EXPIRED = 'That action has expired. Nothing was changed.'
# The game log line a changed setting writes, as 1.1.2's configuration.php wrote it (lib/typed_editor.php).
LOG = '`@Changed core setting `^{key}`@ from `#{old}`@ to `&{new}`0'
GROUPS = [('server', 'Server and mail'), ('security', 'Sign-in and security'), ('accounts', 'Sign-ups and accounts'),
          ('chat', 'Chat and player mail'), ('names', 'Home page and names'), ('day', 'Game day'), ('play', 'Gameplay'),
          ('economy', 'Economy'), ('housekeeping', 'Housekeeping (deletes data)'),
          ('languages', 'Languages and translation (advanced)')]
DANGEROUS = ['csp_mode', 'villagename', 'daysperday', 'gameoffsetseconds', 'oldmail', 'expirecontent', 'expiretrashacct',
             'expirenewacct', 'expireoldacct', 'permacollect']
# The stored value each dangerous setting starts from in test_each_dangerous_setting_asks_first (the install's), the
# value a change sends, another value a changed confirmation sends in its place, and words its confirmation must say.
# villagename, daysperday and gameoffsetseconds are left as the shard has them (moving them by hand would move the
# stored locations and the shard's game day); their changes are checked against them.
START = {'csp_mode': 'enforce', 'oldmail': '14', 'expirecontent': '180', 'expiretrashacct': '1', 'expirenewacct': '10',
         'expireoldacct': '45', 'permacollect': '0'}
CHANGES = {
    'csp_mode': ('report-only', 'off', 'Every page will send the policy as Content-Security-Policy-Report-Only'),
    'villagename': ('Mossgrove', 'Fernhollow', ' moves to the new name: '),
    'daysperday': ('5', '3', 'A game day will last 4 hours 48 minutes (now 6 hours).'),
    'gameoffsetseconds': ('3600', '7200', 'The next new day will begin at '),
    'oldmail': ('13', '1', 'Daily maintenance will delete player mail, read or unread, older than 13 days.'),
    'expirecontent': ('179', '1', 'Daily maintenance will delete comments, moderated comments and news older than 179 days'),
    'expiretrashacct': ('2', '3', 'Account expiry will delete accounts made more than 2 days ago that have never signed in: '),
    'expirenewacct': ('5', '1', 'Account expiry will delete level 1 accounts with no dragon kills that have not signed in for 5 days: '),
    'expireoldacct': ('15', '1', 'Account expiry will delete accounts that have not signed in for 15 days: '),
    'permacollect': ('1', '0', 'it has no effect in this version'),
}
CSP_CHOICES = {'enforce': 'Enforce (the default)', 'report-only': 'Report only', 'off': 'Off'}
# A setting's row: its label, its badges, its help, its key, its control.
ROW = re.compile(r'<div class="rz-set( rz-set-locked)?" id="rz-row-([A-Za-z0-9_]+)"><div class="rz-set-text"><label class="rz-set-label" for="rz-set-\2">([^<]+)</label>'
                 r'(.*?)<p class="rz-set-help" id="rz-help-\2">(.*?)</p><p class="rz-set-key"><code>\2</code></p></div><div class="rz-set-control">(.*?)</div></div>', re.S)
CHECK = re.compile(r'<li class="rz-settings-check rz-settings-check-(ok|attention)"><span class="rz-settings-check-word">(Passing|Needs attention)</span> '
                   r'<span class="rz-settings-check-text"><strong>([^<]+)\.</strong> (.*?) <a href="([^"]+)">([^<]+)</a></span></li>')
ITEM = re.compile(r'<li class="rz-confirm-item"><h3>([^<]+) <code>([A-Za-z0-9_]+)</code></h3><p class="rz-confirm-change">From <span class="rz-confirm-old">(.*?)</span>'
                  r' to <strong class="rz-confirm-new">(.*?)</strong>\.</p>(.*?)</li>', re.S)
REFUSED = re.compile(r'<p class="rz-setting-refused" role="alert">([^<]*)</p>')


def php_escape(value):
    """htmlspecialchars() with ENT_QUOTES, as the page escapes its text."""
    return value.replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;').replace('"', '&quot;').replace("'", '&#039;')


def declarations():
    """The core settings as lib/configuration_descriptors.php declares them: [(key, label, kind)], the group titles, the
    subtitles and the notes, in order. The label ends at the first comma (or at a "|" default), and the kind is the word
    after it (bool, int, locked, viewonly and so on); a note's text is everything before ",note"."""
    source = (ROOT / 'lib' / 'configuration_descriptors.php').read_text()
    start = source.index('$setup = array(')
    body = source[start:source.index('\n\t);', start)]
    settings = []
    for key, declaration in re.findall(r'^\s*"([A-Za-z0-9_]+)"=>"([^"]*)"', body, re.M):
        parts = declaration.split('|', 1)[0].split(',')
        settings.append((key, parts[0].strip(), parts[1].strip() if len(parts) > 1 else 'string'))
    titles = re.findall(r'^\s*"([^"]+),title",\s*$', body, re.M)
    subtitles = re.findall(r'^\s*"([^"]+),subtitle",\s*$', body, re.M)
    notes = re.findall(r'^\s*"(.*),note",\s*$', body, re.M)
    return settings, titles, subtitles, notes


class BrowserForms(Forms):
    """Forms, read as a browser reads a text box: a new line just after its start tag is not part of its value."""

    def handle_endtag(self, tag):
        if tag == 'textarea' and self.textarea is not None and self.textarea[1].startswith('\n'):
            self.textarea[1] = self.textarea[1][1:]
        super().handle_endtag(tag)


class GameSettingsHttpTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-game-settings-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'cron.php'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        shutil.copy(ROOT / 'cron.php', cls.tree / 'cron.php')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                     '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
        environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
        cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        cls.declared, cls.titles, cls.subtitles, cls.notes = declarations()
        cls.keys = [key for key, _, kind in cls.declared if kind != 'viewonly']
        cls.labels = {key: label for key, label, _ in cls.declared}
        cls.kinds = {key: kind for key, _, kind in cls.declared}
        cls.exempt = int(cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; echo NO_ACCOUNT_EXPIRATION;"))
        flags = int(cls.query('SELECT superuser FROM accounts WHERE login=?', [ADMIN])[0]['superuser'])
        cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
        cls.staff = cls.make_account(STAFF, superuser=flags)

    @classmethod
    def tearDownClass(cls):
        try:
            cls.batch([('DELETE FROM accounts_output WHERE acctid=?', [cls.staff]), ('DELETE FROM accounts WHERE acctid=?', [cls.staff])])
        finally:
            cls.server.terminate()
            cls.server.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    def setUp(self):
        self.made = []
        self.saved = self.snapshot()
        self.first_log = self.log_marker()
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        statements = []
        for acctid in self.made:
            statements += [('DELETE FROM accounts_output WHERE acctid=?', [acctid]), ('DELETE FROM accounts WHERE acctid=?', [acctid])]
        statements.append(('DELETE FROM gamelog WHERE logid>?', [self.first_log]))
        self.batch(statements)
        self.restore(self.saved)
        # Nothing in the PHP error log but the one line PHP's built-in server makes index.php write.
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            lines = [line for line in log.read().splitlines() if line.strip() and not BUILT_IN_SERVER_WARNING.match(line)]
        self.assertEqual([], lines)
        self.assertEqual([], self.mail.raw(), 'Game Settings sent mail')

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT)))
        if result.returncode != 0:
            raise AssertionError(result.stderr)
        return result.stdout

    @classmethod
    def batch(cls, statements):
        """Run (sql, parameters) statements in one PHP process; the rows of each, as a list."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); $out=[];"
                " foreach (json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR) as [$sql,$parameters]) {"
                " $rows=db_query($sql,true,$parameters); $out[]=is_array($rows)?$rows:[]; }"
                " echo json_encode($out,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);")
        result = subprocess.run([cls.php, '-r', code], input=json.dumps([[sql, list(parameters)] for sql, parameters in statements]),
                                capture_output=True, text=True, timeout=120, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
        if result.returncode != 0:
            raise AssertionError('Fixture query failed: ' + result.stderr[-1000:] + result.stdout[-1000:])
        return json.loads(result.stdout)

    @classmethod
    def query(cls, sql, parameters=()):
        return cls.batch([(sql, parameters)])[0]

    @classmethod
    def make_account(cls, login, **fields):
        """An account with PASSWORD, seen now (no new day waits): its acctid."""
        address = login.lower() + '@example.org'
        values = {'emailaddress': address, 'emailverified': address, 'superuser': 0, 'locked': 0, 'emailvalidation': '',
                  'lastip': '192.0.2.10', 'uniqueid': hashlib.md5(login.encode()).hexdigest(), 'regdate': '2026-11-12 00:00:00', **fields}
        values.update({'login': login, 'name': 'Farmboy ' + login, 'password': cls.hash, 'restorepage': 'village.php', 'badguy': '',
                       'companions': 'a:0:{}', 'allowednavs': 'a:0:{}', 'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}',
                       'prefs': 'a:0:{}', 'donationconfig': ''})
        columns = ','.join('`' + k + '`' for k in values)
        rows = cls.batch([('INSERT INTO accounts (' + columns + ',laston,lasthit) VALUES (' + ','.join('?' * len(values)) + ',NOW(),NOW())', list(values.values())),
                          ('SELECT acctid FROM accounts WHERE login=?', [login])])
        acctid = int(rows[1][0]['acctid'])
        cls.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        return acctid

    def account(self, login, **fields):
        """An account made for one test, removed in tearDown()."""
        acctid = self.make_account(login, **fields)
        self.made.append(acctid)
        return acctid

    def snapshot(self):
        """What the tests change: every settings row, and each account's, companion's and mount's stored location."""
        settings, accounts, companions, mounts = self.batch([('SELECT setting,value FROM settings', []), ('SELECT acctid,location FROM accounts', []),
                                                             ('SELECT companionid,companionlocation FROM companions', []),
                                                             ('SELECT mountid,mountlocation FROM mounts', [])])
        return {'settings': {row['setting']: row['value'] for row in settings}, 'accounts': {row['acctid']: row['location'] for row in accounts},
                'companions': {row['companionid']: row['companionlocation'] for row in companions},
                'mounts': {row['mountid']: row['mountlocation'] for row in mounts}}

    def restore(self, saved):
        """Puts back a snapshot(): the settings table as it was, and every stored location that moved."""
        now = self.snapshot()
        statements = []
        if now['settings'] != saved['settings']:
            statements.append(('DELETE FROM settings', []))
            statements += [('INSERT INTO settings (setting,value) VALUES (?,?)', [name, value]) for name, value in saved['settings'].items()]
        for table, column, key in [('accounts', 'location', 'acctid'), ('companions', 'companionlocation', 'companionid'), ('mounts', 'mountlocation', 'mountid')]:
            for row, value in saved[table].items():
                if row in now[table] and now[table][row] != value:
                    statements.append((f'UPDATE {table} SET {column}=? WHERE {key}=?', [value, row]))
        if statements:
            self.batch(statements)

    def settings(self, values):
        """Stores (or, for None, removes) settings rows directly, as the fixture of a test."""
        statements = []
        for name, value in values.items():
            statements.append(('DELETE FROM settings WHERE setting=?', [name]))
            if value is not None:
                statements.append(('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)]))
        self.batch(statements)

    def stored(self):
        """The core settings' rows, as stored: {key: value}."""
        rows = self.query('SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(self.keys)) + ')', self.keys)
        return {row['setting']: row['value'] for row in rows}

    def effective(self, rows):
        """Stored rows as the game reads them: a yes or no setting stored empty (a fresh install stores instantexp so) is No."""
        return {key: '0' if value == '' and self.kinds.get(key) == 'bool' else value for key, value in rows.items()}

    def log_marker(self):
        return int(self.query('SELECT COALESCE(MAX(logid),0) AS n FROM gamelog')[0]['n'])

    def logged(self, marker):
        """The settings lines the game log gained after `marker`."""
        return [row['message'] for row in self.query("SELECT message FROM gamelog WHERE logid>? AND category='settings' ORDER BY logid", [marker])]

    def allow(self, url):
        """Opens the 1.1.2 nav filter for one address, as the project's other adversarial tests do, so that what refuses
        a request is the business boundary under test and not the filter."""
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:' + str(len(url)) + ':"' + url + '";b:1;}', self.staff])

    # The staff member's path ----------------------------------------------------------------------------------------

    def local(self, base, location):
        """A Location header, resolved against the page that sent it, as a path on this server."""
        origin = f'http://127.0.0.1:{self.port}/'
        absolute = urllib.parse.urljoin(origin + base, location)
        self.assertTrue(absolute.startswith(origin), absolute)
        return absolute[len(origin):]

    def follow(self, browser, path, data=None):
        """The request, then every redirect by its Location header, as a browser follows them: [(path, status, headers, body)]."""
        hops = []
        while True:
            status, headers, body = browser.request(path, data)
            hops.append((path, status, headers, body))
            if status not in (301, 302, 303, 307, 308):
                self.assertNotRegex(body, ERROR, path)
                return hops
            self.assertLess(len(hops), 10, [hop[:2] for hop in hops])
            path, data = self.local(path, headers['Location']), None

    def form(self, body, action):
        """The fields a browser submits with the one form that posts to `action`: {name: value}."""
        forms = BrowserForms()
        forms.feed(body)
        found = [fields for target, fields in forms.forms if target == action]
        self.assertEqual(1, len(found), f'one form posting to {action}: ' + str([target for target, _ in forms.forms]))
        return dict(found[0])

    def values(self, body):
        """The values the settings form shows: {key: value}, its one-use fields left out."""
        return {name: value for name, value in self.form(body, SAVE).items() if name in self.labels}

    def link(self, body, prefix, exact=False):
        """The first address on the page that starts with `prefix` (or is `prefix`, with exact=True)."""
        parser = Links()
        parser.feed(body)
        found = next((address for address in parser.found if (address == prefix if exact else address.startswith(prefix))), None)
        self.assertIsNotNone(found, 'no link to ' + prefix + ': ' + text(body)[:800])
        return found

    def nav(self, body, path):
        """The page's own link to `path` (a nav link carries only the game's c= counter after it), as the page offers it."""
        parser = Links()
        parser.feed(body)
        found = next((address for address in parser.found if re.fullmatch(re.escape(path) + r'(?:\?c=[0-9A-Za-z-]+)?', address)), None)
        self.assertIsNotNone(found, 'no link to ' + path + ': ' + text(body)[:800])
        return found

    def press(self, browser, body, action, changes=None, button=None):
        """Presses a button of the form that posts to `action`, after typing `changes`: the hops of the POST."""
        fields = {**self.form(body, action), **(changes or {})}
        if button:
            fields[button[0]] = button[1]
        return self.follow(browser, action, fields)

    def to_settings(self, browser, body):
        """Game Settings from a game page, by its links: the village first when the page offers no Grotto (a refusal
        offers only the village), then the Grotto's link, then Game Settings' link. The page's body."""
        if 'href="superuser.php' not in body:
            hops = self.follow(browser, self.link(body, 'village.php'))
            self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
            self.assertTrue(hops[-1][0].startswith('village.php'), [hop[:2] for hop in hops])
            body = hops[-1][3]
        hops = self.follow(browser, self.link(body, 'superuser.php'))
        self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
        hops = self.follow(browser, self.nav(hops[-1][3], 'configuration.php'))
        self.assertEqual((200, 'configuration.php'), (hops[-1][1], hops[-1][0].split('?')[0]))
        self.assertIn('<h2 id="rz-settings-setup-title">Setup checklist</h2>', hops[-1][3])
        return hops[-1][3]

    def open_settings(self):
        """Signs the staff member in through the home page's form and opens Game Settings by the links: (browser, body)."""
        browser = Browser(self.port)
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(home, 'login.php'), 'name': STAFF, 'password': PASSWORD})
        self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
        return browser, self.to_settings(browser, hops[-1][3])

    def reload(self, browser, body):
        """Game Settings again, by the Standard settings link its pages offer."""
        hops = self.follow(browser, self.nav(body, 'configuration.php'))
        self.assertEqual((200, 'configuration.php'), (hops[-1][1], hops[-1][0].split('?')[0]))
        return hops[-1][3]

    # Reading the page -----------------------------------------------------------------------------------------------

    def groups(self, body):
        """The groups in the page's order: {anchor: (title, the group's markup)}."""
        starts = list(re.finditer(r'<details class="rz-settings-group" id="rz-group-([a-z]+)" open><summary><h2 class="rz-settings-group-title">([^<]+)</h2>', body))
        end = body.index('<p class="rz-settings-save">')
        found = {}
        for index, start in enumerate(starts):
            stop = starts[index + 1].start() if index + 1 < len(starts) else end
            found[start.group(1)] = (html.unescape(start.group(2)), body[start.start():stop])
        return found

    def rows(self, body):
        """Each setting's row: {key: (group anchor, match)}; a key shown twice fails."""
        rows = {}
        for anchor, (_, markup) in self.groups(body).items():
            for match in ROW.finditer(markup):
                self.assertNotIn(match.group(2), rows, match.group(2) + ' is shown twice')
                rows[match.group(2)] = (anchor, match)
        return rows

    def checklist(self, body):
        """The setup checklist: [(title, word, reason, href, link text)], in order."""
        section = re.search(r'<section class="rz-settings-setup" aria-labelledby="rz-settings-setup-title">(.*?)</section>', body, re.S).group(1)
        lines = CHECK.findall(section)
        self.assertEqual(section.count('<li'), len(lines), section)
        for state, word, *_ in lines:
            self.assertEqual({'ok': 'Passing', 'attention': 'Needs attention'}[state], word)
        return [(html.unescape(title), word, html.unescape(reason), html.unescape(href), html.unescape(label)) for _, word, title, reason, href, label in lines]

    def confirmation(self, body):
        """The confirmation page's changes: [(label, key, old, new, [what it will do])], and the page's other lines."""
        self.assertIn('<h2 id="rz-settings-confirm-title">Confirm these changes</h2>', body)
        self.assertIn('Nothing has been saved yet.', text(body))
        items = [(html.unescape(label), key, html.unescape(old), html.unescape(new), [html.unescape(line) for line in re.findall(r'<p>(.*?)</p>', rest)])
                 for label, key, old, new, rest in ITEM.findall(body)]
        totals = [html.unescape(line) for line in re.findall(r'<p class="rz-confirm-total">(.*?)</p>', body)]
        return items, totals

    def age_count(self, key, new, old):
        """The count line the confirmation of `oldmail` or `expirecontent` must show, counted here as daily maintenance
        deletes (lib/newday/newday_runonce.php, lib/retention.php): what is older than the new limit, and than the current
        one. Also how many more the new limit deletes."""
        def older(table, column, days):
            return int(self.query(f'SELECT COUNT(*) AS n FROM {table} WHERE {column}<DATE_SUB(NOW(),INTERVAL ? DAY)', [days])[0]['n'])
        plural = (lambda n, one, many: f'{n:,} ' + (one if n == 1 else many))
        if key == 'oldmail':
            total = int(self.query('SELECT COUNT(*) AS n FROM mail')[0]['n'])
            at_new, at_old = older('mail', 'sent', new), older('mail', 'sent', old)
            return (f'At its next run that is {plural(at_new, "message", "messages")} of the {total:,} players have now'
                    f' ({at_old:,} at the current setting).'), at_new - at_old
        comments, news = older('commentary', 'postdate', new), older('news', 'newsdate', new)
        comments_now, news_now = older('commentary', 'postdate', old), older('news', 'newsdate', old)
        return (f'At its next run that is {plural(comments, "comment", "comments")} and {plural(news, "news line", "news lines")}'
                f' ({comments_now:,} and {news_now:,} at the current setting).'), comments - comments_now

    def shown(self, key, value):
        """A value as the confirmation shows it: a choice's words."""
        if key == 'csp_mode':
            return CSP_CHOICES[value]
        if key == 'permacollect':
            return 'Yes' if value == '1' else 'No'
        return value

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_every_setting_once_in_its_group_with_label_help_and_key(self):
        """TESTS 1 and DO 1 to 3, 9, 14, 15: ten groups, each editable setting once with a label, a help line tied to its
        control and its key; the retired three gone; the five moved ones in their new groups; every declared note."""
        self.settings({'account_mail': '0'})
        browser, body = self.open_settings()
        self.assertEqual([title for _, title in GROUPS], self.titles, 'the layout declares the ten groups')
        groups = self.groups(body)
        self.assertEqual(GROUPS, [(anchor, title) for anchor, (title, _) in groups.items()])
        toc = re.search(r'<nav class="rz-settings-toc" aria-label="Setting groups"><ol>(.*?)</ol></nav>', body, re.S).group(1)
        self.assertEqual(['#rz-group-' + anchor for anchor, _ in GROUPS], re.findall(r'<a href="([^"]+)">', toc))
        rows = self.rows(body)
        self.assertEqual(sorted(self.keys), sorted(rows), 'every editable setting, and nothing else, has a row')
        for key, label, kind in self.declared:
            if kind == 'viewonly':
                continue
            with self.subTest(setting=key):
                anchor, match = rows[key]
                self.assertEqual(1, body.count(f'id="rz-row-{key}"'))
                self.assertEqual(label, html.unescape(match.group(3)))
                self.assertTrue(text(match.group(5)).strip(), key + ' has no help line')
                control = match.group(6)
                self.assertEqual(1, body.count(f'id="rz-set-{key}"'), 'the label names one control')
                self.assertIn(f'id="rz-set-{key}"', control)
                self.assertIn('rz-help-' + key, re.search(r'aria-describedby="([^"]+)"', control).group(1).split(), 'the help describes the control')
                if kind == 'locked':
                    self.assertIsNotNone(match.group(1))
                    self.assertNotIn('name=', control)
                    self.assertIn('<span class="rz-set-state">Locked</span>', control)
                else:
                    self.assertEqual(1, len(re.findall(r'\sname="' + key + '"', body)))
                self.assertEqual(key in DANGEROUS, 'Asks first' in match.group(4), 'only the ten ask first')
        # Retired from the form: their rows stay, because code still reads them.
        for key in ('beta', 'betaperplayer', 'charset'):
            for needle in (f'name="{key}"', f'id="rz-row-{key}"', f'<code>{key}</code>'):
                self.assertNotIn(needle, body)
        # Moved: three to Sign-ups and accounts, the idle sign-out to Sign-in and security, the inn's fee beside the inn's
        # other settings.
        for key, anchor in [('spaceinname', 'accounts'), ('allowoddadminrenames', 'accounts'), ('selfdelete', 'accounts'),
                            ('LOGINTIMEOUT', 'security'), ('innfee', 'play')]:
            self.assertEqual(anchor, rows[key][0], key)
        inn = re.search(r'<section class="rz-settings-sub"><h3 class="rz-settings-subtitle">The inn</h3>(.*?)</section>', groups['play'][1], re.S).group(1)
        self.assertEqual(['innchance', 'innfee', 'allowspecialswitch'], re.findall(r'id="rz-row-([A-Za-z0-9_]+)"', inn))
        for subtitle in self.subtitles:
            self.assertEqual(1, body.count('<h3 class="rz-settings-subtitle">' + php_escape(subtitle) + '</h3>'), subtitle)
        # Every note the layout declares is shown, where it stands, and no other.
        self.assertEqual(len(self.notes), body.count('<p class="rz-settings-note">'))
        for note in self.notes:
            self.assertEqual(1, body.count('<p class="rz-settings-note">' + php_escape(note) + '</p>'), note)
        self.assertNotIn('Modules my alter', body)
        for needle in ('Content-Security-Policy-Report-Only', 'turned on on the Account mail page', 'two-letter code and its name',
                       'A group\'s size is a random number', 'Modules may alter this value on a per player basis.',
                       'It is strongly recommended to leave this feature turned on.', 'DB_USEDATACACHE'):
            self.assertIn(needle, html.unescape(' '.join(self.notes)))
        # DO 15: the other settings pages, linked at the top, each of which opens.
        pages = re.search(r'<nav class="rz-settings-pages" aria-label="Other settings pages">(.*?)</nav>', body, re.S).group(1)
        for address, heading in [('configuration.php?op=accountmail', 'Account mail'), ('configuration.php?op=webcron', 'Web maintenance')]:
            self.assertIn(f'<a href="{address}">', pages)
            hops = self.follow(browser, address)
            self.assertEqual((200, address), (hops[-1][1], hops[-1][0]))
            self.assertIn(heading, text(hops[-1][3]))
            body = self.reload(browser, hops[-1][3])
        modules = re.findall(r'<a href="(configuration\.php\?op=modulesettings&amp;module=[a-z0-9_]+)">', pages)
        self.assertTrue(modules, 'no module settings linked')
        self.assertRegex(pages, r'<summary>Module settings \(' + str(len(modules)) + r'\)</summary>')
        hops = self.follow(browser, html.unescape(modules[0]))
        self.assertEqual(200, hops[-1][1])
        self.assertIn('Save', text(hops[-1][3]))

    def test_an_ordinary_change_saves_and_logs_as_before(self):
        """TESTS 2: a setting that does not ask first saves at once and is logged as Game Settings logged it."""
        browser, body = self.open_settings()
        shown = self.values(body)
        old = self.stored().get('turns', '')
        new = '11' if shown['turns'] != '11' else '12'
        marker = self.log_marker()
        hops = self.press(browser, body, SAVE, {'turns': new})
        path, status, _, page = hops[-1]
        self.assertEqual((200, SAVE), (status, path))
        self.assertNotIn('Confirm these changes', page)
        self.assertIn('<p class="rz-settings-notice" role="status">Settings saved.</p>', page)
        self.assertEqual(new, self.stored()['turns'])
        self.assertEqual(1, sum('`^turns`@' in line for line in self.logged(marker)))
        self.assertIn(LOG.format(key='turns', old=old, new=new), self.logged(marker))
        self.assertEqual({**shown, 'turns': new}, self.values(page), 'nothing else the form shows changed')

    def test_each_dangerous_setting_asks_first(self):
        """TESTS 3 and DO 9: each of the ten. A change saves nothing and shows it old to new with what it will do; Cancel
        saves nothing and shows the values sent; Confirm saves and logs; replaying that confirmation is refused, and so is
        one with a changed value; neither changes anything."""
        self.settings(START)
        start = self.snapshot()
        # Two player messages and two comments between the current age limits (14 and 180 days) and the new ones (13 and
        # 179), and two news lines well past both and well inside both, so that the counts the confirmation pages show
        # differ between the limits; removed after the test.
        tag = f'gs-age-{os.getpid()}'
        self.batch([("INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES ('0',0,?,'',DATE_SUB(NOW(),INTERVAL 324 HOUR),0,0)", [tag])] * 2
                   + [("INSERT INTO commentary (section,author,comment,postdate) VALUES ('gs-age',0,?,DATE_SUB(NOW(),INTERVAL 4308 HOUR))", [tag])] * 2
                   + [("INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES (?,DATE(DATE_SUB(NOW(),INTERVAL ? DAY)),0,'','news')", [tag, days])
                      for days in (200, 100)])
        self.addCleanup(self.batch, [('DELETE FROM mail WHERE subject=?', [tag]), ('DELETE FROM commentary WHERE comment=?', [tag]),
                                     ('DELETE FROM news WHERE newstext=?', [tag])])
        browser, body = self.open_settings()
        for key in DANGEROUS:
            with self.subTest(setting=key):
                # Each from the start, on a page drawn for it.
                self.restore(start)
                body = self.to_settings(browser, body)
                new, other, says = CHANGES[key]
                shown = self.values(body)
                old = shown[key]
                self.assertNotEqual(old, new, 'the fixture starts from another value')
                stored_old = self.stored().get(key, '')
                before, marker = self.stored(), self.log_marker()
                # A change: the confirmation page, from the server, and nothing saved.
                hops = self.press(browser, body, SAVE, {key: new})
                self.assertEqual((200, SAVE), (hops[-1][1], hops[-1][0]))
                asked = hops[-1][3]
                self.assertEqual('no-store', hops[-1][2]['Cache-Control'])
                items, _ = self.confirmation(asked)
                self.assertEqual([(self.labels[key], key, self.shown(key, old), self.shown(key, new))], [item[:4] for item in items])
                self.assertTrue(any(says in line for line in items[0][4]), items[0][4])
                if key in ('oldmail', 'expirecontent'):
                    # The count, read only: what daily maintenance would delete at the new limit and at the current one.
                    line, more = self.age_count(key, int(new), int(old))
                    self.assertIn(line, items[0][4])
                    self.assertGreaterEqual(more, 2, 'the synthetic rows lie between the two limits')
                self.assertEqual((before, []), (self.stored(), self.logged(marker)))
                # Cancel: nothing saved, and the form again with the value sent.
                hops = self.press(browser, asked, CONFIRM, button=('decision', 'cancel'))
                self.assertEqual((200, CONFIRM), (hops[-1][1], hops[-1][0]))
                cancelled = hops[-1][3]
                self.assertIn('Nothing was saved. The settings show the values you sent', text(cancelled))
                self.assertEqual({**shown, key: new}, self.values(cancelled))
                self.assertEqual((before, []), (self.stored(), self.logged(marker)))
                # Save again from there, then Confirm: saved and logged.
                hops = self.press(browser, cancelled, SAVE)
                asked = hops[-1][3]
                self.assertEqual([key], [item[1] for item in self.confirmation(asked)[0]])
                sent = self.form(asked, CONFIRM)
                hops = self.press(browser, asked, CONFIRM, button=('decision', 'confirm'))
                self.assertEqual((200, CONFIRM), (hops[-1][1], hops[-1][0]))
                self.assertIn('<p class="rz-settings-notice" role="status">Settings saved.</p>', hops[-1][3])
                saved = self.stored()
                self.assertEqual(new, saved[key])
                # Every other setting the game reads as before (the whole form is saved, as 1.1.2 saved it).
                self.assertEqual({k: v for k, v in self.effective(before).items() if k != key},
                                 {k: v for k, v in self.effective(saved).items() if k in before and k != key})
                self.assertEqual([LOG.format(key=key, old=stored_old, new=new)], [line for line in self.logged(marker) if f'`^{key}`@' in line])
                marker = self.log_marker()
                # The same confirmation again: refused, nothing changed.
                self.allow(CONFIRM)
                hops = self.follow(browser, CONFIRM, {**sent, 'decision': 'confirm'})
                self.assertEqual(409, hops[-1][1])
                self.assertIn(EXPIRED, text(hops[-1][3]))
                self.assertEqual((saved, []), (self.stored(), self.logged(marker)))
                # Back to the start, then a confirmation whose value was changed: refused, nothing changed.
                self.restore(start)
                body = self.to_settings(browser, hops[-1][3])
                before = self.stored()
                hops = self.press(browser, body, SAVE, {key: new})
                hops = self.press(browser, hops[-1][3], CONFIRM, {key: other}, ('decision', 'confirm'))
                self.assertEqual(409, hops[-1][1])
                self.assertIn(EXPIRED, text(hops[-1][3]))
                self.assertEqual((before, []), (self.stored(), self.logged(marker)))
                body = hops[-1][3]

    def test_expiry_confirmation_counts_the_accounts_it_would_delete(self):
        """TESTS 3: with synthetic accounts idle past the new expiry and not the current one, each expiry's confirmation
        shows how many accounts it would delete now and at the current setting, and the total."""
        self.settings({'expireoldacct': '45', 'expirenewacct': '10', 'expiretrashacct': '1'})
        made = {'old': [], 'new': [], 'never': []}
        for index in range(3):
            made['old'].append(self.account(f'GsIdleOld{index}', level=5, dragonkills=1))
        for index in range(2):
            made['new'].append(self.account(f'GsIdleNew{index}', level=1, dragonkills=0))
        for index in range(4):
            made['never'].append(self.account(f'GsNever{index}', level=1, dragonkills=0))
        self.batch([(f'UPDATE accounts SET laston=DATE_SUB(NOW(),INTERVAL 20 DAY), regdate=DATE_SUB(NOW(),INTERVAL 60 DAY) WHERE acctid IN ({",".join("?" * 3)})', made['old']),
                    (f'UPDATE accounts SET laston=DATE_SUB(NOW(),INTERVAL 7 DAY), regdate=DATE_SUB(NOW(),INTERVAL 30 DAY) WHERE acctid IN ({",".join("?" * 2)})', made['new']),
                    (f'UPDATE accounts SET regdate=DATE_SUB(NOW(),INTERVAL 36 HOUR), laston=regdate WHERE acctid IN ({",".join("?" * 4)})', made['never'])])
        rules = {'expireoldacct': 'laston < DATE_SUB(NOW(),INTERVAL ? DAY)',
                 'expirenewacct': 'laston < DATE_SUB(NOW(),INTERVAL ? DAY) AND level=1 AND dragonkills=0',
                 'expiretrashacct': 'regdate < DATE_SUB(NOW(),INTERVAL ? DAY) AND laston <= regdate'}

        def count(where, parameters, only=None):
            sql = 'SELECT COUNT(*) AS n FROM accounts WHERE (superuser&?)=0 AND (' + where + ')'
            if only:
                sql += ' AND acctid IN (' + ','.join('?' * len(only)) + ')'
            return int(self.query(sql, [self.exempt, *parameters, *(only or [])])[0]['n'])

        def total(days):
            parts = [(f'({rules[key]})', [days[key]]) for key in rules if int(days[key]) > 0]
            return count(' OR '.join(part for part, _ in parts), [value for _, values in parts for value in values])

        def accounts(n):
            return f'{n:,} account' + ('' if n == 1 else 's')
        # The synthetic accounts are where they should be: past each new expiry, not the current one.
        self.assertEqual((3, 0), (count(rules['expireoldacct'], [15], made['old']), count(rules['expireoldacct'], [45], made['old'])))
        self.assertEqual((2, 0), (count(rules['expirenewacct'], [5], made['new']), count(rules['expirenewacct'], [10], made['new'])))
        self.assertEqual((0, 4), (count(rules['expiretrashacct'], [2], made['never']), count(rules['expiretrashacct'], [1], made['never'])))
        browser, body = self.open_settings()
        what = {'expireoldacct': ('15', 'accounts that have not signed in for 15 days'),
                'expirenewacct': ('5', 'level 1 accounts with no dragon kills that have not signed in for 5 days'),
                'expiretrashacct': ('2', 'accounts made more than 2 days ago that have never signed in')}
        current = {'expireoldacct': '45', 'expirenewacct': '10', 'expiretrashacct': '1'}
        for key, (new, words) in what.items():
            with self.subTest(setting=key):
                before = self.stored()
                hops = self.press(browser, body, SAVE, {key: new})
                items, totals = self.confirmation(hops[-1][3])
                self.assertEqual([key], [item[1] for item in items])
                line = f'Account expiry will delete {words}: {accounts(count(rules[key], [int(new)]))} now ({count(rules[key], [int(current[key])]):,} at the current setting).'
                self.assertIn(line, items[0][4])
                after = {**current, key: new}
                self.assertEqual([f'In all, the next account expiry (during daily maintenance, at most once every 23 hours) would delete {accounts(total(after))}'
                                  f' at these settings, {total(current):,} at the current ones. Accounts marked never to expire are kept.'], totals)
                hops = self.press(browser, hops[-1][3], CONFIRM, button=('decision', 'cancel'))
                self.assertEqual(before, self.stored())
                body = self.reload(browser, hops[-1][3])
        # All three in one save: each line, and the total at all three.
        hops = self.press(browser, body, SAVE, {key: new for key, (new, _) in what.items()})
        items, totals = self.confirmation(hops[-1][3])
        self.assertEqual(['expiretrashacct', 'expirenewacct', 'expireoldacct'], [item[1] for item in items])
        after = {key: new for key, (new, _) in what.items()}
        self.assertEqual([f'In all, the next account expiry (during daily maintenance, at most once every 23 hours) would delete {accounts(total(after))}'
                          f' at these settings, {total(current):,} at the current ones. Accounts marked never to expire are kept.'], totals)
        self.assertGreaterEqual(total(after) - total(current), 3 + 2 - 4)

    def test_village_rename_moves_accounts_companions_and_mounts(self):
        """TESTS 4 and DO 10: a new name for the main village moves every account, companion and mount stored at the old
        one; the confirmation says how many of each."""
        browser, body = self.open_settings()
        old = self.values(body)['villagename']
        new = 'Mossgrove' if old != 'Mossgrove' else 'Fernhollow'

        def at(name):
            rows = self.batch([('SELECT COUNT(*) AS n FROM accounts WHERE location=?', [name]), ('SELECT COUNT(*) AS n FROM companions WHERE companionlocation=?', [name]),
                               ('SELECT COUNT(*) AS n FROM mounts WHERE mountlocation=?', [name])])
            return tuple(int(found[0]['n']) for found in rows)
        villager = self.account('GsVillager', location=old)
        mount = int(self.query('SELECT MIN(mountid) AS n FROM mounts')[0]['n'])
        self.query('UPDATE mounts SET mountlocation=? WHERE mountid=?', [old, mount])
        moved = at(old)
        self.assertEqual((0, 0, 0), at(new))
        self.assertTrue(all(moved), moved)
        hops = self.press(browser, body, SAVE, {'villagename': new})
        items, _ = self.confirmation(hops[-1][3])
        self.assertEqual([('Name of the main village', 'villagename', old, new)], [item[:4] for item in items])
        plural = (lambda n, word: f'{n:,} {word}' + ('' if n == 1 else 's'))
        self.assertIn(f'Everything stored at {old} moves to the new name: {plural(moved[0], "account")}, {plural(moved[1], "companion")} and {plural(moved[2], "mount")}.', items[0][4])
        self.assertEqual(moved, at(old), 'nothing moved before the confirmation')
        marker = self.log_marker()
        hops = self.press(browser, hops[-1][3], CONFIRM, button=('decision', 'confirm'))
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual(new, self.stored()['villagename'])
        self.assertEqual(((0, 0, 0), moved), (at(old), at(new)))
        self.assertEqual(new, self.query('SELECT location FROM accounts WHERE acctid=?', [villager])[0]['location'])
        self.assertEqual(new, self.query('SELECT mountlocation FROM mounts WHERE mountid=?', [mount])[0]['mountlocation'])
        self.assertIn(LOG.format(key='villagename', old=old, new=new), self.logged(marker))

    def test_setup_checklist_says_passing_or_needs_attention_and_why(self):
        """TESTS 5 and DO 11: each line from what the game stores, passing or needing attention for the right reason,
        linking its setting or page; the update check's status beside it."""
        browser, body = self.open_settings()
        now = time.time()
        stamp = (lambda seconds_ago: time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(now - seconds_ago)))
        release = 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v'
        fingerprint = hashlib.sha256((SERVER_URL + '\n' + SENDER.lower()).encode()).hexdigest()
        cases = [
            ('everything needs attention', {
                'serverurl': 'http://game.example.org/', 'gameadminemail': 'postmaster@localhost.com', 'maintenance_last_run': None,
                'csp_mode': 'report-only', 'sourceurl': 'ftp://example.org/source', 'account_mail': '1', 'account_mail_proof': None,
                'update_check': '0', 'update_check_last': None}, [
                ('The game address is https', 'Needs attention', 'It is http://game.example.org/: account mail needs an https:// address, and every link in mail would use this one.'),
                ('The sender address is your own', 'Needs attention', 'It is still the shipped default, postmaster@localhost.com: account mail refuses it, and mail from it is likely refused or lost.'),
                ('Daily maintenance ran recently', 'Needs attention', 'Daily maintenance has not run yet: run cron.php on a schedule, or turn on web maintenance.'),
                ('The Content Security Policy is enforced', 'Needs attention', 'It is Report only: browsers block nothing and only report what Enforce would block.'),
                ('The source code address is set', 'Needs attention', "It is not set, or not an http or https address, so View PHP Source opens the project's own source."),
                ('Account mail is off, or on with a confirmed test mail', 'Needs attention',
                 'Switched on but stopped: the game address is not https; the sender address is the default or not valid; no test mail has been confirmed.'),
                ('The update check is on', 'Needs attention', 'It is off: this server does not ask for new releases, so a fix can go unnoticed.')]),
            ('everything passes', {
                'serverurl': SERVER_URL, 'gameadminemail': SENDER, 'maintenance_last_run': json.dumps({'time': stamp(3600), 'path': 'cli', 'result': 'complete'}),
                'csp_mode': 'enforce', 'sourceurl': 'https://example.org/source.git', 'account_mail': '0', 'update_check': '1',
                'update_check_last': json.dumps({'time': stamp(7200), 'result': 'ok', 'latest': '1.0.0', 'url': release + '1.0.0'})}, [
                ('The game address is https', 'Passing', f'It is {SERVER_URL}, and every link in mail uses it.'),
                ('The sender address is your own', 'Passing', f'Mail from the game is sent from {SENDER}.'),
                ('Daily maintenance ran recently', 'Passing', f'The last run, at {stamp(3600)} UTC, was complete.'),
                ('The Content Security Policy is enforced', 'Passing', "Browsers run only the game's own script and style files."),
                ('The source code address is set', 'Passing', 'View PHP Source opens https://example.org/source.git.'),
                ('Account mail is off, or on with a confirmed test mail', 'Passing', 'Off: password recovery and address checks by mail are not offered.'),
                ('The update check is on', 'Passing', f'The last check, at {stamp(7200)} UTC, found this server up to date.')]),
            ('the other reasons', {
                'serverurl': '', 'gameadminemail': 'not an address', 'maintenance_last_run': json.dumps({'time': stamp(2 * 86400), 'path': 'web', 'result': 'complete'}),
                'csp_mode': 'off', 'sourceurl': 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection', 'account_mail': '0', 'update_check': '1',
                'update_check_last': json.dumps({'time': stamp(600), 'result': 'failed', 'stage': 'connect', 'reason': 'The release server could not be reached'})}, [
                ('The game address is https', 'Needs attention', 'No game address is set, so mail can hold no link to the game.'),
                ('The sender address is your own', 'Needs attention', 'It is not a valid address, so account mail refuses it.'),
                ('Daily maintenance ran recently', 'Needs attention', f'The last run was at {stamp(2 * 86400)} UTC, more than a day ago: check its schedule.'),
                ('The Content Security Policy is enforced', 'Needs attention', 'It is Off: pages send no policy.'),
                ('The source code address is set', 'Passing', "View PHP Source opens the project's own source: right while you run the game unchanged."),
                ('Account mail is off, or on with a confirmed test mail', 'Passing', 'Off: password recovery and address checks by mail are not offered.'),
                ('The update check is on', 'Needs attention', f'The last check, at {stamp(600)} UTC, failed: The release server could not be reached.')]),
            ('account mail on, a failed run, a newer release', {
                'serverurl': SERVER_URL, 'gameadminemail': SENDER, 'maintenance_last_run': json.dumps({'time': stamp(300), 'path': 'cli', 'result': 'failed'}),
                'csp_mode': 'enforce', 'account_mail': '1', 'account_mail_proof': json.dumps({'time': '2026-11-12 10:00:00', 'acctid': self.staff, 'fp': fingerprint}),
                'update_check': '1', 'update_check_last': json.dumps({'time': stamp(900), 'result': 'ok', 'latest': '9.9.9', 'url': release + '9.9.9'})}, [
                ('Daily maintenance ran recently', 'Needs attention', f'The last run, at {stamp(300)} UTC, failed (see the PHP error log).'),
                ('Account mail is off, or on with a confirmed test mail', 'Passing', 'On, with a test mail confirmed on 2026-11-12 10:00:00 UTC.'),
                ('The update check is on', 'Passing', f'The last check, at {stamp(900)} UTC, found Resurrection 9.9.9, newer than this server (see Updates).')]),
            ('no check yet, a run already done', {
                'maintenance_last_run': json.dumps({'time': stamp(60), 'path': 'web', 'result': 'already-complete'}), 'update_check': '1', 'update_check_last': None}, [
                ('Daily maintenance ran recently', 'Passing', f'The last run, at {stamp(60)} UTC, was already done for that game day.'),
                ('The update check is on', 'Passing', 'No check has run yet: the first comes with daily maintenance.')]),
        ]
        links = {'The game address is https': ('#rz-set-serverurl', 'Set the game address'),
                 'The sender address is your own': ('#rz-set-gameadminemail', 'Set the sender address'),
                 'Daily maintenance ran recently': ('configuration.php?op=webcron', 'Open Web maintenance'),
                 'The Content Security Policy is enforced': ('#rz-set-csp_mode', 'Change the policy'),
                 'The source code address is set': ('#rz-set-sourceurl', 'Set the source code address'),
                 'Account mail is off, or on with a confirmed test mail': ('configuration.php?op=accountmail', 'Open Account mail'),
                 'The update check is on': ('#rz-set-update_check', 'Change the update check')}
        for name, values, expected in cases:
            with self.subTest(case=name):
                self.settings(values)
                body = self.reload(browser, body)
                lines = self.checklist(body)
                self.assertEqual(list(links), [line[0] for line in lines])
                found = {title: (word, reason) for title, word, reason, _, _ in lines}
                for title, word, reason in expected:
                    self.assertEqual((word, reason), found[title], title)
                for title, word, _, href, label in lines:
                    self.assertEqual(links[title], (href, label))
                    if href.startswith('#'):
                        # The line's setting is on the page, and says in words, beside its label, that it needs attention.
                        anchor, match = self.rows(body)[href[len('#rz-set-'):]]
                        self.assertEqual(word == 'Needs attention', '<span class="rz-set-attention">Needs attention</span>' in match.group(4), title)
                # Task 7's update status stays, beside the checklist, above the find box and the groups.
                self.assertLess(body.index('class="rz-settings-setup"'), body.index('<section class="rz-update"'))
                self.assertLess(body.index('<section class="rz-update"'), body.index('class="rz-settings-find"'))
                status = text(re.search(r'<section class="rz-update".*?</section>', body, re.S).group(0))
                if 'update_check_last' in values and values['update_check_last'] and '9.9.9' in values['update_check_last']:
                    self.assertIn('the latest release is 9.9.9, newer than this server.', status)
        # The two pages the checklist links open from it.
        for address in ('configuration.php?op=webcron', 'configuration.php?op=accountmail'):
            hops = self.follow(browser, self.link(body, address, exact=True))
            self.assertEqual((200, address), (hops[-1][1], hops[-1][0]))
            body = self.reload(browser, hops[-1][3])

    def test_graveyard_fights_and_attack_timeout_are_offered_and_bounded(self):
        """TESTS 6 and DO 5: on the form, in Gameplay, with their bounds on the field and in the help; a value outside
        them is refused with one line and nothing saved; the ends and a value inside save and are logged."""
        browser, body = self.open_settings()
        for key, label, low, high, inside in [('gravefightsperday', 'Graveyard fights per day', 1, 100, '12'),
                                              ('pvptimeout', 'Seconds a player is safe after being attacked', 60, 86400, '900')]:
            with self.subTest(setting=key):
                anchor, match = self.rows(body)[key]
                self.assertEqual(('play', label), (anchor, html.unescape(match.group(3))))
                self.assertRegex(match.group(6), rf'\A<input name="{key}" value="\d+" id="rz-set-{key}" aria-describedby="rz-help-{key}"'
                                 rf' type="number" inputmode="numeric" step="1" min="{low}" max="{high}">\Z')
                self.assertTrue(html.unescape(match.group(5)).startswith(f'From {low} to {high} '), match.group(5))
                for value in (str(low - 1), str(high + 1), '-5'):
                    before, marker = self.stored(), self.log_marker()
                    hops = self.press(browser, body, SAVE, {key: value})
                    self.assertEqual(400, hops[-1][1], value)
                    self.assertEqual([f'Not saved: &quot;{label}&quot; must be a whole number from {low} to {high}.'], REFUSED.findall(hops[-1][3]))
                    self.assertEqual((before, []), (self.stored(), self.logged(marker)))
                    body = hops[-1][3]
                for value in (str(low), str(high), inside):
                    old, marker = self.stored().get(key, ''), self.log_marker()
                    hops = self.press(browser, body, SAVE, {key: value})
                    self.assertEqual(200, hops[-1][1], value)
                    self.assertIn('Settings saved.', text(hops[-1][3]))
                    self.assertEqual(value, self.stored()[key])
                    self.assertIn(LOG.format(key=key, old=old, new=value), self.logged(marker))
                    body = hops[-1][3]

    def test_requirevalidemail_says_why_it_is_locked_and_links_account_mail(self):
        """TESTS 7 and DO 4: while account mail is off, the setting is shown locked, says why, and links the Account mail
        page, which opens."""
        self.settings({'account_mail': '0', 'requirevalidemail': '1'})
        browser, body = self.open_settings()
        anchor, match = self.rows(body)['requirevalidemail']
        self.assertEqual(('accounts', ' rz-set-locked', 'Sign-ups confirm their address by mail'), (anchor, match.group(1), html.unescape(match.group(3))))
        reason = match.group(5)
        self.assertTrue(reason.startswith('Locked off. Turn on account mail first: a sign-up confirms its address by a link the game mails, and the game sends account mail only while it is on.'), reason)
        self.assertEqual('<select id="rz-set-requirevalidemail" disabled aria-describedby="rz-help-requirevalidemail"><option selected>No</option></select><span class="rz-set-state">Locked</span>', match.group(6))
        self.assertNotIn('name="requirevalidemail"', body)
        address = re.search(r'<a href="([^"]+)">Open the Account mail page</a>', reason).group(1)
        self.assertEqual('configuration.php?op=accountmail', address)
        hops = self.follow(browser, address)
        self.assertEqual((200, address), (hops[-1][1], hops[-1][0]))
        self.assertIn('Account mail is what password recovery and email verification send.', text(hops[-1][3]))

    def test_without_javascript_every_group_shows_and_saving_works(self):
        """TESTS 8 and DO 12, 13: as a browser without script gets the page: every group open with every setting, the find
        box and the save bar hidden until the script shows them, a Save ending each group and the form, no inline script
        or style, and a save from a group's Save button that works."""
        browser, body = self.open_settings()
        groups = self.groups(body)
        self.assertEqual(len(GROUPS), len(re.findall(r'<details class="rz-settings-group" id="rz-group-[a-z]+" open>', body)))
        self.assertEqual(sorted(self.keys), sorted(self.rows(body)))
        for anchor, (title, markup) in groups.items():
            self.assertTrue(markup.rstrip().endswith('<p class="rz-settings-group-save"><button class="button">Save</button></p></div></details>'), anchor)
        self.assertIn('<p class="rz-settings-save"><button class="button">Save</button></p>', body)
        self.assertRegex(body, r'<div class="rz-settings-find" data-rz-settings-find hidden><label for="rz-settings-find">Find a setting</label>')
        self.assertRegex(body, r'<div class="rz-savebar" data-rz-savebar hidden>')
        self.assertRegex(body, r'<p class="rz-settings-nomatch" data-rz-settings-nomatch role="status" hidden>No settings match\.</p>')
        self.assertRegex(body, r'<script src="assets/ui/showform\.js\?v=[^"]+" defer></script>')
        self.assertNotRegex(body, INLINE)
        hops = self.follow(browser, self.nav(body, 'configuration.php'))
        self.assertEqual(200, hops[-1][1])
        policy, body = hops[-1][2]['Content-Security-Policy'], hops[-1][3]
        self.assertIn("script-src 'self';", policy)
        self.assertIn("style-src 'self';", policy)
        self.assertNotIn('unsafe-inline', policy)
        shown = self.values(body)
        value = str(int(shown['motditems']) + 1)
        marker = self.log_marker()
        hops = self.press(browser, body, SAVE, {'motditems': value})
        self.assertEqual(200, hops[-1][1])
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual(value, self.stored()['motditems'])
        self.assertTrue(any('`^motditems`@' in line for line in self.logged(marker)))
        self.assertEqual({**shown, 'motditems': value}, self.values(hops[-1][3]))


if __name__ == '__main__':
    unittest.main()
