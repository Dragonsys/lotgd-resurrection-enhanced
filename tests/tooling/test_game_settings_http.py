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

Maintenance task 12 (docs/MAINT12-20261202.md) adds the tests from test_a_setting_with_no_row_shows_the_games_value on:
the form shows the value the game uses and a save stores and logs only what the operator changed; a stored value the
form cannot take is shown marked and kept; the village's and the inn's names hold no more than a stored location; player
mail's limits and its age are bounded; the two translation settings that do nothing are off the form; a reversed pair, a
name too long and a game address mail links cannot use are refused with one line. Each fails at 4ab2360 and passes with
the task.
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
from php_runtime import supported_php, PHP_STRICT, php_json, php_output  # noqa: E402
from loopback_server import link_game_tree, start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import ADMIN, ERROR, INLINE, SENDER, SERVER_URL, text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms, Links  # noqa: E402

PASSWORD = 'Synthetic game settings password'
STAFF = 'GameSettingsStaff'
SAVE, CONFIRM = 'staff/configuration.php?op=save', 'staff/configuration.php?op=confirm'
EXPIRED = 'That action has expired. Nothing was changed.'
# The game log line a changed setting writes, as 1.1.2's configuration.php wrote it (lib/typed_editor.php).
LOG = '`@Changed core setting `^{key}`@ from `#{old}`@ to `&{new}`0'
GROUPS = [('server', 'Server and mail'), ('security', 'Sign-in and security'), ('accounts', 'Sign-ups and accounts'),
          ('chat', 'Chat and player mail'), ('names', 'Home page and names'), ('day', 'Game day'), ('play', 'Gameplay'),
          ('economy', 'Economy'), ('housekeeping', 'Housekeeping (deletes data)'),
          ('languages', 'Languages and translation (advanced)')]
# Nine since Maintenance task 12, which took permacollect off the form (test_retired_translation_settings_are_off_the_form);
# ten with Ironman mode (Maintenance task 151), whose Everyone value makes every character an Ironman for good.
DANGEROUS = ['csp_mode', 'villagename', 'daysperday', 'gameoffsetseconds', 'oldmail', 'expirecontent', 'expiretrashacct',
             'expirenewacct', 'expireoldacct', 'ironmanmode']
# The stored value each dangerous setting starts from in test_each_dangerous_setting_asks_first (the install's), the
# value a change sends, another value a changed confirmation sends in its place, and words its confirmation must say.
# villagename, daysperday and gameoffsetseconds are left as the shard has them (moving them by hand would move the
# stored locations and the shard's game day); their changes are checked against them.
START = {'csp_mode': 'enforce', 'oldmail': '14', 'expirecontent': '180', 'expiretrashacct': '1', 'expirenewacct': '10',
         'expireoldacct': '45', 'ironmanmode': '0'}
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
    'ironmanmode': ('2', '1', 'Every character becomes an Ironman as soon as this is saved: '),
}
IRONMAN_CHOICES = {'0': 'Off', '1': 'Players choose', '2': 'Everyone'}
CSP_CHOICES = {'enforce': 'Enforce (the default)', 'report-only': 'Report only', 'off': 'Off'}
# A setting's row: its label, its badges, its help, its key, its control.
ROW = re.compile(r'<div class="rz-set( rz-set-locked)?(?: rz-set-marked)?" id="rz-row-([A-Za-z0-9_]+)"><div class="rz-set-text"><label class="rz-set-label" for="rz-set-\2">([^<]+)</label>'
                 r'(.*?)<p class="rz-set-help" id="rz-help-\2">(.*?)</p>(?:<p class="rz-set-refused" id="rz-refused-\2">[^<]*</p>)?<p class="rz-set-key"><code>\2</code></p></div>'
                 r'<div class="rz-set-control">(.*?)</div></div>', re.S)
# A setting a refused save was refused for (Maintenance task 14): its key and the line beside it. Since maintenance task
# 17 its row is marked as the Unsaved row is (.rz-set-marked).
MARKED = re.compile(r'<div class="rz-set rz-set-marked" id="rz-row-([A-Za-z0-9_]+)"><div class="rz-set-text"><label class="rz-set-label" for="rz-set-\1">[^<]+</label>[^\n]*?'
                    r' <span class="rz-set-attention rz-set-notsaved">Not saved</span><p class="rz-set-help" id="rz-help-\1">[^<]*</p>'
                    r'<p class="rz-set-refused" id="rz-refused-\1">([^<]*)</p>')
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


class GameSettingsHttpTests(game_clock.ClockPinned):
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
        link_game_tree(ROOT, cls.tree, {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'cron.php'})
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
        cls.flags = int(cls.query('SELECT superuser FROM accounts WHERE login=?', [ADMIN])[0]['superuser'])
        cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
        cls.staff = cls.make_account(STAFF, superuser=cls.flags)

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
        # Nothing in the PHP error log.
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            lines = [line for line in log.read().splitlines() if line.strip()]
        self.assertEqual([], lines)
        self.assertEqual([], self.mail.raw(), 'Game Settings sent mail')

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT)))
        return php_output(result, 'php_eval')

    @classmethod
    def batch(cls, statements):
        """Run (sql, parameters) statements in one PHP process; the rows of each, as a list."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); $out=[];"
                " foreach (json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR) as [$sql,$parameters]) {"
                " $rows=db_query($sql,true,$parameters); $out[]=is_array($rows)?$rows:[]; }"
                " echo json_encode($out,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);")
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], input=json.dumps([[sql, list(parameters)] for sql, parameters in statements]),
                                capture_output=True, text=True, timeout=120, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
        return php_json(result, 'Fixture query')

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

    def log_marker(self):
        return int(self.query('SELECT COALESCE(MAX(logid),0) AS n FROM gamelog')[0]['n'])

    def logged(self, marker):
        """The settings lines the game log gained after `marker`."""
        return [row['message'] for row in self.query("SELECT message FROM gamelog WHERE logid>? AND category='settings' ORDER BY logid", [marker])]

    def allow(self, url):
        """Opens the 1.1.2 nav filter for one address, as the project's other adversarial tests do, so that what refuses
        a request is the business boundary under test and not the filter. The filter keeps a staff page's links by its page key,
        without the staff/ folder (maintenance task 164, issue #102)."""
        url = url.removeprefix('staff/')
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

    @staticmethod
    def fragment(href):
        """A link to a place on the Settings page, as the bare fragment: the page's own address (staff/configuration.php, and
        the game's c= counter) in front of it is taken off. Any other address is returned as it is."""
        found = re.fullmatch(r'staff/configuration\.php(?:\?c=[0-9A-Za-z-]+)?(#.*)', href)
        return found.group(1) if found else href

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
        if 'href="staff/superuser.php' not in body:
            hops = self.follow(browser, self.link(body, 'village.php'))
            self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
            self.assertTrue(hops[-1][0].startswith('village.php'), [hop[:2] for hop in hops])
            body = hops[-1][3]
        hops = self.follow(browser, self.link(body, 'staff/superuser.php'))
        self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
        hops = self.follow(browser, self.nav(hops[-1][3], 'staff/configuration.php'))
        self.assertEqual((200, 'staff/configuration.php'), (hops[-1][1], hops[-1][0].split('?')[0]))
        self.assertIn('<h2 id="rz-settings-setup-title">Setup checklist</h2>', hops[-1][3])
        return hops[-1][3]

    def open_settings(self, login=STAFF):
        """Signs a staff member in through the home page's form and opens Game Settings by the links: (browser, body)."""
        browser = Browser(self.port)
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(home, 'login.php'), 'name': login, 'password': PASSWORD})
        self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
        return browser, self.to_settings(browser, hops[-1][3])

    def reload(self, browser, body):
        """Game Settings again, by the Standard settings link its pages offer."""
        hops = self.follow(browser, self.nav(body, 'staff/configuration.php'))
        self.assertEqual((200, 'staff/configuration.php'), (hops[-1][1], hops[-1][0].split('?')[0]))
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
            # Maintenance task 14: "that is 0 of the 0 messages players have now" (it read "0 messages of the 0 players").
            return (f'At its next run that is {at_new:,} of the {plural(total, "message", "messages")} players have now'
                    f' ({at_old:,} at the current setting).'), at_new - at_old
        comments, news = older('commentary', 'postdate', new), older('news', 'newsdate', new)
        comments_now, news_now = older('commentary', 'postdate', old), older('news', 'newsdate', old)
        return (f'At its next run that is {plural(comments, "comment", "comments")} and {plural(news, "news line", "news lines")}'
                f' ({comments_now:,} and {news_now:,} at the current setting).'), comments - comments_now

    def shown(self, key, value):
        """A value as the confirmation shows it: a choice's words."""
        if key == 'csp_mode':
            return CSP_CHOICES[value]
        if key == 'ironmanmode':
            return IRONMAN_CHOICES[value]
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
        # A link that is only a fragment names the page's own address in front of it (maintenance task 164, issue #102): the
        # base element would otherwise send it to the game's folder.
        self.assertEqual(['#rz-group-' + anchor for anchor, _ in GROUPS], [self.fragment(href) for href in re.findall(r'<a href="([^"]+)">', toc)])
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
        for address, heading in [('staff/configuration.php?op=accountmail', 'Account mail'), ('staff/configuration.php?op=webcron', 'Web maintenance')]:
            self.assertIn(f'<a href="{address}">', pages)
            hops = self.follow(browser, address)
            self.assertEqual((200, address), (hops[-1][1], hops[-1][0]))
            self.assertIn(heading, text(hops[-1][3]))
            body = self.reload(browser, hops[-1][3])
        # Maintenance task 17: the modules' settings pages are one list, This page's closed "Module settings (N)"
        # (TESTS 8); the body's own list beside it is gone.
        self.assertNotIn('op=modulesettings', pages)
        nav = body[body.index('<nav class="rz-pagenav"'):]
        nav = nav[:nav.index('</nav>')]
        modules = re.findall(r'<a href="(staff/configuration\.php\?op=modulesettings&amp;module=[a-z0-9_]+)&amp;c=[0-9A-Za-z-]+"', nav)
        self.assertTrue(modules, 'no module settings linked')
        self.assertRegex(nav, r'<summary class="rz-navmore-summary">Module settings \(' + str(len(modules)) + r'\)</summary>')
        hops = self.follow(browser, self.link(body, html.unescape(modules[0]) + '&'))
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
        """TESTS 3 and DO 9: each of the ten (nine since Maintenance task 12). A change saves nothing and shows it old to new with what it will do; Cancel
        saves nothing and shows the values sent; Confirm saves and logs; replaying that confirmation is refused, and so is
        one with a changed value; neither changes anything."""
        self.settings(START)
        start = self.snapshot()
        # Everyone makes every account an Ironman (Maintenance task 151): the accounts go back to ordinary after the test.
        self.addCleanup(self.batch, [('UPDATE accounts SET ironman=0', [])])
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
                if key == 'ironmanmode':
                    self.assertEqual(0, int(self.batch([('SELECT COUNT(*) AS n FROM accounts WHERE ironman=0', [])])[0][0]['n']), 'Everyone makes every account an Ironman')
                # Every other setting row exactly as it was: a save stores only what changed (Maintenance task 12; until
                # then the whole form was saved, as 1.1.2 saved it, and this compared the values the game reads).
                self.assertEqual({k: v for k, v in before.items() if k != key}, {k: v for k, v in saved.items() if k != key})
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
        release = 'https://github.com/Dragonsys/lotgd-resurrection-enhanced/releases/tag/v'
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
                ('The source code address is set', 'Needs attention', "It is not set, or not an http or https address, so the footer's source link opens the project's own source."),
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
                ('The source code address is set', 'Passing', "The footer's source link opens https://example.org/source.git."),
                ('Account mail is off, or on with a confirmed test mail', 'Passing', 'Off: password recovery and address checks by mail are not offered.'),
                ('The update check is on', 'Passing', f'The last check, at {stamp(7200)} UTC, found this server up to date.')]),
            ('the other reasons', {
                'serverurl': '', 'gameadminemail': 'not an address', 'maintenance_last_run': json.dumps({'time': stamp(2 * 86400), 'path': 'web', 'result': 'complete'}),
                'csp_mode': 'off', 'sourceurl': 'https://github.com/Dragonsys/lotgd-resurrection-enhanced', 'account_mail': '0', 'update_check': '1',
                'update_check_last': json.dumps({'time': stamp(600), 'result': 'failed', 'stage': 'connect', 'reason': 'The release server could not be reached'})}, [
                ('The game address is https', 'Needs attention', 'No game address is set, so mail can hold no link to the game.'),
                ('The sender address is your own', 'Needs attention', 'It is not a valid address, so account mail refuses it.'),
                ('Daily maintenance ran recently', 'Needs attention', f'The last run was at {stamp(2 * 86400)} UTC, more than a day ago: check its schedule.'),
                ('The Content Security Policy is enforced', 'Needs attention', 'It is Off: pages send no policy.'),
                ('The source code address is set', 'Passing', "The footer's source link opens the project's own source: right while you run the game unchanged."),
                ('Account mail is off, or on with a confirmed test mail', 'Passing', 'Off: password recovery and address checks by mail are not offered.'),
                ('The update check is on', 'Needs attention', f'The last check, at {stamp(600)} UTC, failed: The release server could not be reached.')]),
            ('account mail on, a failed run, a newer release', {
                'serverurl': SERVER_URL, 'gameadminemail': SENDER, 'maintenance_last_run': json.dumps({'time': stamp(300), 'path': 'cli', 'result': 'failed'}),
                'csp_mode': 'enforce', 'account_mail': '1', 'account_mail_proof': json.dumps({'time': '2026-11-12 10:00:00', 'acctid': self.staff, 'fp': fingerprint}),
                'update_check': '1', 'update_check_last': json.dumps({'time': stamp(900), 'result': 'ok', 'latest': '9.9.9', 'url': release + '9.9.9'})}, [
                ('Daily maintenance ran recently', 'Needs attention', f'The last run, at {stamp(300)} UTC, failed (see the PHP error log).'),
                ('Account mail is off, or on with a confirmed test mail', 'Passing', 'On, with a test mail confirmed on 2026-11-12 10:00:00 UTC.'),
                ('The update check is on', 'Passing', f'The last check, at {stamp(900)} UTC, found LoGD: Enhanced 9.9.9, newer than this server (see Updates).')]),
            ('no check yet, a run already done', {
                'maintenance_last_run': json.dumps({'time': stamp(60), 'path': 'web', 'result': 'already-complete'}), 'update_check': '1', 'update_check_last': None}, [
                ('Daily maintenance ran recently', 'Passing', f'The last run, at {stamp(60)} UTC, was already done for that game day.'),
                ('The update check is on', 'Passing', 'No check has run yet: the first comes with daily maintenance.')]),
        ]
        links = {'The game address is https': ('#rz-set-serverurl', 'Set the game address'),
                 'The sender address is your own': ('#rz-set-gameadminemail', 'Set the sender address'),
                 'Daily maintenance ran recently': ('staff/configuration.php?op=webcron', 'Open Web maintenance'),
                 'The Content Security Policy is enforced': ('#rz-set-csp_mode', 'Change the policy'),
                 'The source code address is set': ('#rz-set-sourceurl', 'Set the source code address'),
                 'Account mail is off, or on with a confirmed test mail': ('staff/configuration.php?op=accountmail', 'Open Account mail'),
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
                    href = self.fragment(href)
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
        for address in ('staff/configuration.php?op=webcron', 'staff/configuration.php?op=accountmail'):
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

    def test_the_ironman_settings_are_offered_with_their_choices_and_bounds(self):
        """Maintenance task 151 (issue #41): Ironman mode and the days a dead Ironman stays dead, in Gameplay under the new
        days and the dead. The mode is a choice of Off, Players choose and Everyone, off by default, and asks first; the days are a
        number from 0 to 30, 1 by default, with 0 said to be for good. A value outside the range is refused with one line and
        nothing saved; Players choose asks first like every change of the mode, and leaves the accounts as they are."""
        self.settings({'ironmanmode': None, 'ironmanreturndays': None})
        self.addCleanup(self.batch, [('UPDATE accounts SET ironman=0', [])])
        browser, body = self.open_settings()
        rows = self.rows(body)
        anchor, mode = rows['ironmanmode']
        self.assertEqual('Ironman mode', html.unescape(mode.group(3)))
        self.assertIn('Asks first', mode.group(4))
        for option in ('Off', 'Players choose', 'Everyone'):
            self.assertIn('>' + option + '</option>', mode.group(6))
        self.assertIn('keeps its Ironman flag and its mark', html.unescape(mode.group(5)))
        self.assertEqual('0', self.values(body)['ironmanmode'], 'off with no row stored')
        anchor, days = rows['ironmanreturndays']
        self.assertEqual('New days a dead Ironman stays dead', html.unescape(days.group(3)))
        self.assertEqual('1', self.values(body)['ironmanreturndays'], 'the default is one day, until the next new day')
        self.assertTrue(html.unescape(days.group(5)).startswith('From 0 to 30 '), days.group(5))
        self.assertIn('0 is hard mode', html.unescape(days.group(5)))
        # Players choose asks first, says what it means, and changes no account.
        before = self.stored()
        hops = self.press(browser, body, SAVE, {'ironmanmode': '1'})
        asked = hops[-1][3]
        self.assertEqual(before, self.stored())
        self.assertIn('Players can make their character an Ironman when they sign up or in Preferences, and cannot switch it off.', text(asked))
        hops = self.press(browser, asked, CONFIRM, button=('decision', 'confirm'))
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual(('1', 0), (self.stored()['ironmanmode'], int(self.batch([('SELECT COUNT(*) AS n FROM accounts WHERE ironman=1', [])])[0][0]['n'])))
        body = self.to_settings(browser, hops[-1][3])
        # The days: the ends save, a value outside is refused with nothing stored.
        for value in ('-1', '31'):
            before, marker = self.stored(), self.log_marker()
            hops = self.press(browser, body, SAVE, {'ironmanreturndays': value})
            self.assertEqual(400, hops[-1][1], value)
            self.assertIn('Invalid or stale settings.', text(hops[-1][3]))
            self.assertEqual((before, []), (self.stored(), self.logged(marker)))
            browser, body = self.open_settings()
        for value in ('0', '30', '3'):
            hops = self.press(browser, body, SAVE, {'ironmanreturndays': value})
            self.assertEqual(200, hops[-1][1], value)
            self.assertEqual(value, self.stored()['ironmanreturndays'])
            body = hops[-1][3]

    def test_forest_search_odds_are_offered_with_their_ranges_and_defaults(self):
        """Maintenance task 112 (issue #35): each forest search has a gold and experience bonus, a gem chance and an event
        chance change in Gameplay, under the search's own heading, each a number field with its range; a row with no value
        stored shows the default (the bonuses 0, 0, 10 and 25, the rest 0); a save stores and logs one change; the ends of
        a range save (a negative bonus too) and a value outside it is refused with nothing stored."""
        searches = [('slum', 'Slumming'), ('normal', 'Normal search'), ('thrill', 'Thrillseeking'), ('suicide', 'Suicidal search')]
        defaults = {'bonus': {'slum': '0', 'normal': '0', 'thrill': '10', 'suicide': '25'}, 'gem': {}, 'event': {}}
        ranges = {'bonus': (-50, 200), 'gem': (0, 1000), 'event': (-100, 100)}
        names = [f'forest{search}{kind}' for search, _ in searches for kind in ('bonus', 'gem', 'event')]
        self.settings({name: None for name in names})
        browser, body = self.open_settings()
        shown, rows = self.values(body), self.rows(body)
        for search, label in searches:
            for kind in ('bonus', 'gem', 'event'):
                key = f'forest{search}{kind}'
                with self.subTest(setting=key):
                    low, high = ranges[kind]
                    self.assertEqual(defaults[kind].get(search, '0'), shown[key], key + ' with no row')
                    anchor, match = rows[key]
                    self.assertEqual('play', anchor)
                    self.assertTrue(html.unescape(match.group(3)).startswith(label + ': '), match.group(3))
                    self.assertRegex(match.group(6), rf'<input name="{key}" value="-?\d+" id="rz-set-{key}" aria-describedby="rz-help-{key}"'
                                     rf' type="number" inputmode="numeric" step="1" min="{low}" max="{high}">')
                    self.assertIn(f'From {low} to {high}', html.unescape(match.group(5)))
                    self.assertNotIn(key, self.stored(), key + ' was stored by opening the page')
        # The headings are the searches' own, in the order the forest lists them, inside Gameplay's Forest section.
        play = self.groups(body)['play'][1]
        positions = [play.index('<h3 class="rz-settings-subtitle">' + heading + '</h3>') for heading in
                     ('Slumming', 'Looking for Something to Kill', 'Thrillseeking', 'Searching Suicidally')]
        self.assertEqual(sorted(positions), positions)
        for search, _ in searches:
            self.assertEqual([f'forest{search}bonus', f'forest{search}gem', f'forest{search}event'],
                             re.findall(r'id="rz-row-(forest' + search + r'[a-z]+)"', play[positions[[s for s, _ in searches].index(search)]:]) [:3])
        # One change stores and logs one line (a row with no value logs from nothing); the other eleven stay unstored.
        marker = self.log_marker()
        hops = self.press(browser, body, SAVE, {'forestthrillbonus': '50'})
        self.assertEqual((200, SAVE), (hops[-1][1], hops[-1][0]))
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual('50', self.stored()['forestthrillbonus'])
        self.assertEqual([LOG.format(key='forestthrillbonus', old='', new='50')], self.logged(marker))
        self.assertEqual([], [name for name in names if name != 'forestthrillbonus' and name in self.stored()])
        body = hops[-1][3]
        # The ends of each range, and a value inside, save and are logged as the change they are.
        for search, _ in searches:
            for kind in ('bonus', 'gem', 'event'):
                key = f'forest{search}{kind}'
                low, high = ranges[kind]
                for value in (str(low), str(high), '7' if kind != 'event' else '-7'):
                    with self.subTest(setting=key, value=value):
                        old, marker = self.stored().get(key, ''), self.log_marker()
                        shown = self.values(body)[key]
                        hops = self.press(browser, body, SAVE, {key: value})
                        body = hops[-1][3]
                        self.assertEqual(200, hops[-1][1])
                        if value == shown:
                            # The value the form showed is no change: nothing is stored or logged.
                            self.assertEqual(old, self.stored().get(key, ''))
                            self.assertEqual([], self.logged(marker))
                            continue
                        self.assertEqual(value, self.stored()[key])
                        self.assertEqual([LOG.format(key=key, old=old, new=value)], self.logged(marker))
        # Outside the range, or not a whole number: refused, and nothing is stored or logged.
        for key, bad in [('forestslumbonus', '-51'), ('forestnormalbonus', '201'), ('forestthrillgem', '1001'), ('forestthrillgem', '-1'),
                         ('forestsuicideevent', '101'), ('forestslumevent', '-101'), ('forestsuicidebonus', '10.5'), ('forestnormalgem', 'abc')]:
            with self.subTest(setting=key, value=bad):
                # A range's refusal is the game's plain one (as forestchance's), so each starts from the page again.
                browser, body = self.open_settings()
                before, marker = self.stored(), self.log_marker()
                hops = self.press(browser, body, SAVE, {key: bad})
                self.assertEqual(400, hops[-1][1])
                self.assertEqual((before, []), (self.stored(), self.logged(marker)))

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
        self.assertEqual('staff/configuration.php?op=accountmail', address)
        hops = self.follow(browser, address)
        self.assertEqual((200, address), (hops[-1][1], hops[-1][0]))
        self.assertIn('Account mail is what password recovery and email verification send.', text(hops[-1][3]))

    def test_the_script_binds_the_save_bar_to_the_settings_form_only(self):
        """Issue 199: the update status above the settings holds forms of its own (check now, the list download), and the
        script took the first form inside data-rz-settings, so the save bar watched the wrong one. The form that carries
        the setting controls has data-rz-settings-form, no other form on the page has it, and the script selects it."""
        browser, body = self.open_settings()
        page = body[body.index('<div class="rz-settings" data-rz-settings>'):]
        tags = re.findall(r'<form\b[^>]*>', page)
        self.assertGreaterEqual(len(tags), 2, 'the check-now form must render above the settings form: ' + repr(tags))
        self.assertRegex(page, r'<div class="rz-check-now"><form class="rz-inline"')
        marked = [tag for tag in tags if 'data-rz-settings-form' in tag]
        self.assertEqual(1, len(marked), tags)
        settings = page[page.index(marked[0]):]
        self.assertIn('name="autofight"', settings.split('</form>', 1)[0])
        # The marked form is the one with the setting controls: no other form on the page holds one.
        for other in re.finditer(r'<form\b(?![^>]*data-rz-settings-form)[^>]*>(.*?)</form>', page, re.S):
            self.assertNotIn('name="autofight"', other.group(1))
            self.assertNotIn('rz-set"', other.group(1))
        script = (ROOT / 'assets' / 'ui' / 'showform.js').read_text()
        self.assertIn("page.querySelector('form[data-rz-settings-form]')", script)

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
        hops = self.follow(browser, self.nav(body, 'staff/configuration.php'))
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


    # Maintenance task 12 -------------------------------------------------------------------------------------------

    def row(self, body, key):
        """A setting's row on the page: (badges, help, control), as text where they are text."""
        _, match = self.rows(body)[key]
        return text(match.group(4)).strip(), html.unescape(match.group(5)), match.group(6)

    def unchanged(self, body, before, marker, sent):
        """Nothing changed: no setting row and no game log line; and the refused form shows `sent`, the values the save
        sent, the operator's other edits kept (Maintenance task 14; until then it showed the settings as they are stored,
        a yes or no setting stored empty as No, and every other edit was lost)."""
        self.assertEqual((before, []), (self.stored(), self.logged(marker)))
        self.assertEqual(sent, self.values(body))

    def test_a_setting_with_no_row_shows_the_games_value_and_a_save_leaves_it_unstored(self):
        """TESTS 1: a setting with no stored row shows the default the game reads it with, not the smallest value its
        declaration allows, and a save of another setting neither stores nor logs it. At 4ab2360 the form showed 0 for
        both mail limits and No for the specialty bonus, and saving anything stored them (player mail then stopped).
        LOGINTIMEOUT shows 900. Its row cannot stay missing over HTTP: common.php reads it on every request with
        getsetting('LOGINTIMEOUT', 900), which stores 900 before any page runs, so here it is stored as 900 by the game
        and never by the save, which logs nothing for it (GameSettingsDefaultsTest checks the save leaves it unstored)."""
        unstored = {'mailsizelimit': '1024', 'inboxlimit': '50', 'specialtybonus': '1'}
        self.settings({key: None for key in [*unstored, 'LOGINTIMEOUT']})
        browser, body = self.open_settings()
        shown = self.values(body)
        self.assertEqual({**unstored, 'LOGINTIMEOUT': '900'}, {key: shown[key] for key in [*unstored, 'LOGINTIMEOUT']})
        for key in unstored:
            self.assertNotIn(key, self.stored(), key + ' was stored by opening the page')
        self.assertEqual('900', self.stored().get('LOGINTIMEOUT'), 'common.php stores the default it reads')
        before, marker = self.stored(), self.log_marker()
        value = str(int(shown['motditems']) + 1)
        hops = self.press(browser, body, SAVE, {'motditems': value})
        self.assertEqual((200, SAVE), (hops[-1][1], hops[-1][0]))
        self.assertIn('<p class="rz-settings-notice" role="status">Settings saved.</p>', hops[-1][3])
        self.assertEqual({**before, 'motditems': value}, self.stored(), 'only the change is stored')
        self.assertEqual([LOG.format(key='motditems', old=before['motditems'], new=value)], self.logged(marker))
        self.assertEqual({**shown, 'motditems': value}, self.values(hops[-1][3]))

    def test_a_stored_value_the_form_cannot_take_is_shown_marked_and_kept(self):
        """TESTS 2: a stored choice that is not one of the options, and a number outside its range, are shown as they are
        stored, marked beside the label and in the help, and kept by a save of another setting; picking an option saves
        it. At 4ab2360 a choice not offered showed as the first option, which the next save stored."""
        self.settings({'defaultlanguage': 'xx', 'autofightfull': '9', 'comment_post_limit': '500'})
        browser, body = self.open_settings()
        for key, mark, line in [('defaultlanguage', 'Not a valid choice', 'The stored value is not one of the choices. It is kept until you pick one.'),
                                ('autofightfull', 'Not a valid choice', 'The stored value is not one of the choices. It is kept until you pick one.'),
                                ('comment_post_limit', 'Outside the range', 'The stored value is outside the range. It is kept until you save another.')]:
            with self.subTest(setting=key):
                badges, help_line, control = self.row(body, key)
                self.assertEqual(mark, badges)
                self.assertTrue(help_line.endswith(' ' + line), help_line)
                self.assertEqual(1, html.unescape(control).count('aria-describedby="rz-help-' + key + '"'))
        self.assertEqual('<select name="defaultlanguage" id="rz-set-defaultlanguage" aria-describedby="rz-help-defaultlanguage">'
                         '<option value="xx" selected>xx (not a valid choice)</option><option value="en">English</option></select>', self.row(body, 'defaultlanguage')[2])
        self.assertTrue(self.row(body, 'autofightfull')[2].startswith('<select name="autofightfull" id="rz-set-autofightfull" aria-describedby="rz-help-autofightfull">'
                                                                       '<option value="9" selected>9 (not a valid choice)</option><option value="0">'))
        # A number outside its range goes in a plain field, which a browser sends back whatever it holds.
        self.assertEqual('<input name="comment_post_limit" value="500" id="rz-set-comment_post_limit" aria-describedby="rz-help-comment_post_limit">',
                         self.row(body, 'comment_post_limit')[2])
        shown = self.values(body)
        self.assertEqual(['xx', '9', '500'], [shown['defaultlanguage'], shown['autofightfull'], shown['comment_post_limit']])
        before, marker = self.stored(), self.log_marker()
        value = str(int(shown['motditems']) + 1)
        hops = self.press(browser, body, SAVE, {'motditems': value})
        self.assertEqual(200, hops[-1][1])
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual({**before, 'motditems': value}, self.stored(), 'the three are kept as stored')
        self.assertEqual([LOG.format(key='motditems', old=before['motditems'], new=value)], self.logged(marker))
        body = hops[-1][3]
        self.assertEqual('Not a valid choice', self.row(body, 'autofightfull')[0])
        # Picking one of the options saves it, and the mark goes.
        marker = self.log_marker()
        hops = self.press(browser, body, SAVE, {'autofightfull': '1'})
        self.assertEqual(200, hops[-1][1])
        self.assertEqual('1', self.stored()['autofightfull'])
        self.assertEqual([LOG.format(key='autofightfull', old='9', new='1')], self.logged(marker))
        self.assertEqual('', self.row(hops[-1][3], 'autofightfull')[0])

    def test_a_save_stores_and_logs_only_what_changed(self):
        """TESTS 3: a save with nothing changed stores and logs nothing; a text box stored with bare line feeds, which a
        browser sends back with CR LF, is not rewritten; a yes or no setting stored empty (as instantexp was before upgrade
        step 0009) is not rewritten; and a setting another staff member changed after the page was drawn keeps that
        change when this page saves another one. At 4ab2360 each save stored the whole form, and a save after another
        staff member's change was refused as expired."""
        impressum = 'Run by the realm keeper.\nWrite to the keeper for help.'
        self.settings({'impressum': impressum, 'instantexp': ''})
        browser, body = self.open_settings()
        sent = self.form(body, SAVE)
        self.assertEqual(impressum, sent['impressum'])
        self.assertEqual('0', sent['instantexp'], 'stored empty, shown as No')
        # As a browser submits a text box: its lines end with CR LF.
        before, marker = self.stored(), self.log_marker()
        hops = self.follow(browser, SAVE, {**sent, 'impressum': impressum.replace('\n', '\r\n')})
        self.assertEqual((200, SAVE), (hops[-1][1], hops[-1][0]))
        self.assertIn('<p class="rz-settings-notice" role="status">No setting was changed, so nothing was saved.</p>', hops[-1][3])
        self.assertEqual((before, []), (self.stored(), self.logged(marker)))
        body = hops[-1][3]
        # Another staff member changes turns after this page was drawn; this page then saves motditems only.
        self.account('GsOtherStaff', superuser=self.flags)
        second, other = self.open_settings('GsOtherStaff')
        shown = self.values(body)
        turns = str(int(shown['turns']) + 1)
        hops = self.press(second, other, SAVE, {'turns': turns})
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual(turns, self.stored()['turns'])
        before, marker = self.stored(), self.log_marker()
        value = str(int(shown['motditems']) + 1)
        fields = {**self.form(body, SAVE), 'motditems': value}
        fields['impressum'] = fields['impressum'].replace('\n', '\r\n')
        hops = self.follow(browser, SAVE, fields)
        self.assertEqual((200, SAVE), (hops[-1][1], hops[-1][0]))
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual({**before, 'motditems': value}, self.stored(), "the other staff member's turns, the text box and instantexp are kept")
        self.assertEqual((turns, impressum, ''), (self.stored()['turns'], self.stored()['impressum'], self.stored()['instantexp']))
        self.assertEqual([LOG.format(key='motditems', old=before['motditems'], new=value)], self.logged(marker))
        self.assertEqual({**shown, 'turns': turns, 'motditems': value}, self.values(hops[-1][3]))

    def test_the_confirmation_lists_and_saves_only_the_changes(self):
        """TESTS 3 and DO 1: a save that changes a setting marked Asks first lists only what changed, says that Confirm
        saves only those, sends back only those, and Confirm stores and logs only those. At 4ab2360 Confirm saved the
        whole form again."""
        impressum = 'Run by the realm keeper.\nWrite to the keeper for help.'
        self.settings({'oldmail': '14', 'impressum': impressum, 'instantexp': ''})
        browser, body = self.open_settings()
        shown = self.values(body)
        turns = str(int(shown['turns']) + 1)
        before, marker = self.stored(), self.log_marker()
        fields = {**self.form(body, SAVE), 'oldmail': '13', 'turns': turns}
        fields['impressum'] = fields['impressum'].replace('\n', '\r\n')
        hops = self.follow(browser, SAVE, fields)
        asked = hops[-1][3]
        items, _ = self.confirmation(asked)
        self.assertEqual([('Delete player mail older than this many days', 'oldmail', '14', '13')], [item[:4] for item in items])
        self.assertEqual(['<li>' + php_escape(self.labels['turns']) + f' <code>turns</code>: from {shown["turns"]} to {turns}.</li>'],
                         re.findall(r'<li>[^<]*<code>[a-z]+</code>:[^<]*</li>', asked))
        self.assertIn('Confirm saves only the changes listed here and logs each one; every other setting stays as it is. Cancel saves nothing and shows the settings again with the values you sent.', text(asked))
        self.assertEqual({'oldmail': '13', 'turns': turns}, {name: value for name, value in self.form(asked, CONFIRM).items() if name in self.labels})
        self.assertEqual((before, []), (self.stored(), self.logged(marker)))
        hops = self.press(browser, asked, CONFIRM, button=('decision', 'confirm'))
        self.assertEqual((200, CONFIRM), (hops[-1][1], hops[-1][0]))
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual({**before, 'oldmail': '13', 'turns': turns}, self.stored())
        self.assertEqual(sorted([LOG.format(key='oldmail', old='14', new='13'), LOG.format(key='turns', old=before['turns'], new=turns)]), sorted(self.logged(marker)))

    def test_village_and_inn_names_hold_no_more_than_a_stored_location(self):
        """TESTS 4: a name one character longer than a stored location holds (25) is refused with one line, and nothing
        changes; a name of 25 characters saves and moves accounts, companions and mounts (the inn's, accounts). At
        4ab2360 a longer name saved, and each stored location was cut to 25 characters."""
        browser, body = self.open_settings()
        shown = self.values(body)
        for key in ('villagename', 'innname'):
            self.assertIn('maxlength="25"', self.row(body, key)[2], key)
        long = 'Thornwick-under-the-Mountain'[:26]
        self.assertEqual(26, len(long))
        for key, label in [('villagename', 'Name of the main village'), ('innname', 'Name of the inn')]:
            with self.subTest(setting=key, length=26):
                before, marker, locations = self.stored(), self.log_marker(), self.snapshot()
                sent = {**self.values(body), key: long}
                hops = self.press(browser, body, SAVE, {key: long})
                self.assertEqual((400, SAVE), (hops[-1][1], hops[-1][0]))
                self.assertEqual([php_escape(f'Not saved: "{label}" can be at most 25 characters long, all a stored location holds, and "{long}" has 26. Nothing was changed.')],
                                 REFUSED.findall(hops[-1][3]))
                self.unchanged(hops[-1][3], before, marker, sent)
                self.assertEqual(locations, self.snapshot())
                # The refused form keeps the long name: the next setting is tried from Settings drawn again.
                body = self.reload(browser, hops[-1][3])
        village, inn = shown['villagename'], shown['innname']
        new_village, new_inn = long[:25], 'The Boar and Lantern Inn.'
        self.assertEqual(25, len(new_inn))
        villager, guest = self.account('GsVillager25', location=village), self.account('GsGuest25', location=inn)
        companion = self.query('SELECT MIN(companionid) AS n FROM companions')[0]['n']
        if companion is not None:
            self.query('UPDATE companions SET companionlocation=? WHERE companionid=?', [village, companion])
        mount = int(self.query('SELECT MIN(mountid) AS n FROM mounts')[0]['n'])
        self.query('UPDATE mounts SET mountlocation=? WHERE mountid=?', [village, mount])
        marker = self.log_marker()
        hops = self.press(browser, body, SAVE, {'villagename': new_village})
        self.assertEqual([('Name of the main village', 'villagename', village, new_village)], [item[:4] for item in self.confirmation(hops[-1][3])[0]])
        hops = self.press(browser, hops[-1][3], CONFIRM, button=('decision', 'confirm'))
        self.assertIn('Settings saved.', text(hops[-1][3]))
        hops = self.press(browser, hops[-1][3], SAVE, {'innname': new_inn})
        self.assertEqual(200, hops[-1][1])
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual((new_village, new_inn), (self.stored()['villagename'], self.stored()['innname']))
        self.assertEqual([new_village, new_inn], [self.query('SELECT location FROM accounts WHERE acctid=?', [acctid])[0]['location'] for acctid in (villager, guest)])
        self.assertEqual(new_village, self.query('SELECT mountlocation FROM mounts WHERE mountid=?', [mount])[0]['mountlocation'])
        if companion is not None:
            self.assertEqual(new_village, self.query('SELECT companionlocation FROM companions WHERE companionid=?', [companion])[0]['companionlocation'])
        self.assertEqual([], self.query('SELECT acctid FROM accounts WHERE location IN (?,?)', [village, inn]))
        self.assertEqual([LOG.format(key='villagename', old=village, new=new_village), LOG.format(key='innname', old=inn, new=new_inn)], self.logged(marker))

    def test_player_mail_limits_and_its_age_are_bounded(self):
        """TESTS 5: the longest message 1 to 65535 bytes, the inbox 1 to 10000 messages, and mail kept 1 to 3650 days; a
        value outside is refused with one line and nothing changes, and the ends save. An install that stored oldmail 0
        shows it marked, and the game reads it as 1 day: the inbox says so. At 4ab2360 any whole number saved, and 0 days
        deleted every message at the next daily run."""
        self.settings({'mailsizelimit': '1024', 'inboxlimit': '50', 'oldmail': '14'})
        browser, body = self.open_settings()
        for key, label, low, high in [('mailsizelimit', 'Longest player mail in bytes', 1, 65535), ('inboxlimit', 'Most messages in an inbox', 1, 10000),
                                      ('oldmail', 'Delete player mail older than this many days', 1, 3650)]:
            with self.subTest(setting=key):
                self.assertRegex(self.row(body, key)[2], rf' type="number" inputmode="numeric" step="1" min="{low}" max="{high}">\Z')
                self.assertTrue(self.row(body, key)[1].startswith(f'From {low} to {high} '), self.row(body, key)[1])
                for value in ('0', str(high + 1), '-1'):
                    before, marker = self.stored(), self.log_marker()
                    sent = {**self.values(body), key: value}
                    hops = self.press(browser, body, SAVE, {key: value})
                    self.assertEqual(400, hops[-1][1], value)
                    self.assertEqual([php_escape(f'Not saved: "{label}" must be a whole number from {low} to {high}.')], REFUSED.findall(hops[-1][3]))
                    self.unchanged(hops[-1][3], before, marker, sent)
                    body = hops[-1][3]
                for value in (str(low), str(high)):
                    marker = self.log_marker()
                    hops = self.press(browser, body, SAVE, {key: value})
                    if key == 'oldmail':
                        hops = self.press(browser, hops[-1][3], CONFIRM, button=('decision', 'confirm'))
                    self.assertIn('Settings saved.', text(hops[-1][3]), value)
                    self.assertEqual(value, self.stored()[key])
                    self.assertEqual(1, len(self.logged(marker)))
                    body = hops[-1][3]
        # A stored 0, from an install before this task: marked, kept, and read as 1 day.
        self.settings({'oldmail': '0'})
        body = self.reload(browser, body)
        badges, help_line, control = self.row(body, 'oldmail')
        self.assertTrue(badges.startswith('Asks first') and badges.endswith(' Outside the range'), badges)
        self.assertTrue(help_line.endswith(' The stored value is outside the range. It is kept until you save another.'), help_line)
        self.assertEqual('<input name="oldmail" value="0" id="rz-set-oldmail" aria-describedby="rz-help-oldmail rz-asks-oldmail">', control)
        hops = self.follow(browser, self.link(body, 'mail.php'))
        self.assertEqual(200, hops[-1][1])
        self.assertIn('Messages are automatically deleted (read or unread) after 1 days.', text(hops[-1][3]))
        self.assertEqual('0', self.stored()['oldmail'], 'reading it changed nothing')

    def test_retired_translation_settings_are_off_the_form(self):
        """TESTS 6: permacollect and tl_maxallowed, which nothing applies in this version, and the line that showed
        collecttexts are off the form; their rows stay, and a save keeps them."""
        self.settings({'permacollect': '1', 'tl_maxallowed': '7', 'collecttexts': ''})
        browser, body = self.open_settings()
        for key in ('permacollect', 'tl_maxallowed', 'collecttexts'):
            for needle in (f'name="{key}"', f'id="rz-row-{key}"', f'<code>{key}</code>'):
                self.assertNotIn(needle, body)
        for words in ('Collecting untranslated texts now', 'Always collect untranslated texts', 'Collect untranslated texts while'):
            self.assertNotIn(words, text(body))
        value = str(int(self.values(body)['motditems']) + 1)
        hops = self.press(browser, body, SAVE, {'motditems': value})
        self.assertIn('Settings saved.', text(hops[-1][3]))
        rows = {row['setting']: row['value'] for row in self.query("SELECT setting,value FROM settings WHERE setting IN ('permacollect','tl_maxallowed','collecttexts')")}
        self.assertEqual({'permacollect': '1', 'tl_maxallowed': '7', 'collecttexts': ''}, rows)

    def test_a_reversed_pair_is_refused_naming_it_with_the_values_sent(self):
        """TESTS 7: a smallest value above its largest is refused with one line that names the pair and both values; the
        form shows the values sent again, as Cancel does, and nothing is saved; a save that puts the pair right saves
        them. At 4ab2360 the refusal was the plain 400 page."""
        self.settings({'multibasemin': '2', 'multibasemax': '3'})
        browser, body = self.open_settings()
        shown = self.values(body)
        turns = str(int(shown['turns']) + 1)
        before, marker = self.stored(), self.log_marker()
        hops = self.press(browser, body, SAVE, {'multibasemin': '5', 'turns': turns})
        self.assertEqual((400, SAVE), (hops[-1][1], hops[-1][0]))
        refused = hops[-1][3]
        self.assertEqual([php_escape('Not saved: "Smallest group" (5) must not be above "Largest group" (3). Nothing was changed.')], REFUSED.findall(refused))
        self.assertEqual({**shown, 'multibasemin': '5', 'turns': turns}, self.values(refused))
        # Since Maintenance task 14 both settings of the pair are marked: Not saved, the line beside each, and the field
        # invalid.
        self.assertRegex(self.row(refused, 'multibasemin')[2], r'<input name="multibasemin" value="5" id="rz-set-multibasemin" aria-describedby="rz-help-multibasemin rz-refused-multibasemin" aria-invalid="true" data-rz-stored="2" ')
        self.assertEqual(['multibasemin', 'multibasemax'], self.marked(refused))
        self.assertEqual((before, []), (self.stored(), self.logged(marker)))
        hops = self.press(browser, refused, SAVE, {'multibasemax': '6'})
        self.assertEqual(200, hops[-1][1])
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual({**before, 'multibasemin': '5', 'multibasemax': '6', 'turns': turns}, self.stored())
        self.assertEqual(3, len(self.logged(marker)))

    def test_a_game_address_mail_links_cannot_use_is_refused(self):
        """TESTS 8: a game address the game cannot build the links in its mail from (lib/server_url.php decides) is refused
        with one line, and nothing changes; a usable one saves. At 4ab2360 any text saved."""
        self.settings({'serverurl': SERVER_URL})
        browser, body = self.open_settings()
        line = php_escape('Not saved: "Game address" must be an address the game can build the links in its mail from: the full address players use,'
                          ' starting with https:// or http://, such as https://game.example.org/. Nothing was changed.')
        for value in ('game.example.org', 'ftp://game.example.org/', 'https://game example.org/', 'https://game.example.org/?page=1', ''):
            with self.subTest(sent=value):
                before, marker = self.stored(), self.log_marker()
                sent = {**self.values(body), 'serverurl': value}
                hops = self.press(browser, body, SAVE, {'serverurl': value})
                self.assertEqual((400, SAVE), (hops[-1][1], hops[-1][0]))
                self.assertEqual([line], REFUSED.findall(hops[-1][3]))
                self.unchanged(hops[-1][3], before, marker, sent)
                body = hops[-1][3]
        marker = self.log_marker()
        hops = self.press(browser, body, SAVE, {'serverurl': 'https://play.example.org/game/'})
        self.assertEqual(200, hops[-1][1])
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual('https://play.example.org/game/', self.stored()['serverurl'])
        self.assertEqual([LOG.format(key='serverurl', old=SERVER_URL, new='https://play.example.org/game/')], self.logged(marker))


    # Maintenance task 14 -------------------------------------------------------------------------------------------

    def marked(self, body):
        """The settings the refused form marks Not saved, in its order; each with the refusal's line beside it, its field
        marked invalid and tied to that line, and the line the same as the one at the top of the form."""
        found = MARKED.findall(body)
        self.assertEqual(body.count('rz-set-notsaved'), len(found), 'a mark the pattern does not read')
        top = REFUSED.findall(body)
        for key, line in found:
            self.assertEqual(top, [line], key)
            control = self.row(body, key)[2]
            self.assertIn(f' aria-describedby="rz-help-{key}', control)
            self.assertRegex(control, rf' aria-describedby="[^"]*\brz-refused-{key}" aria-invalid="true"')
        return [key for key, _ in found]

    def test_a_refused_value_keeps_the_other_edits_and_marks_it(self):
        """TESTS 6: a save with a value the game cannot take beside two ordinary edits is refused with one line, nothing
        is stored or logged, and the form comes back with every value sent: the two edits kept and the refused setting
        marked Not saved with the line beside it, its field invalid. Putting that value right and saving stores and logs
        all three. At b23201b the form came back with the settings as stored, and the two edits were lost."""
        self.settings({'mailsizelimit': '1024'})
        browser, body = self.open_settings()
        shown = self.values(body)
        edits = {'motditems': str(int(shown['motditems']) + 1), 'turns': str(int(shown['turns']) + 1)}
        before, marker = self.stored(), self.log_marker()
        hops = self.press(browser, body, SAVE, {**edits, 'mailsizelimit': '0'})
        self.assertEqual((400, SAVE), (hops[-1][1], hops[-1][0]))
        refused = hops[-1][3]
        line = php_escape('Not saved: "Longest player mail in bytes" must be a whole number from 1 to 65535.')
        self.assertEqual([line], REFUSED.findall(refused))
        self.unchanged(refused, before, marker, {**shown, **edits, 'mailsizelimit': '0'})
        self.assertEqual(['mailsizelimit'], self.marked(refused))
        self.assertEqual('Not saved', self.row(refused, 'mailsizelimit')[0])
        for key in edits:
            self.assertEqual('', self.row(refused, key)[0], key)
            self.assertNotIn('aria-invalid', self.row(refused, key)[2], key)
        # Put right, and saved: the two edits and the corrected value, each logged once.
        hops = self.press(browser, refused, SAVE, {'mailsizelimit': '2048'})
        self.assertEqual((200, SAVE), (hops[-1][1], hops[-1][0]))
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual({**before, **edits, 'mailsizelimit': '2048'}, self.stored())
        self.assertEqual(sorted([LOG.format(key=key, old=before[key], new=value) for key, value in edits.items()]
                                + [LOG.format(key='mailsizelimit', old='1024', new='2048')]), sorted(self.logged(marker)))
        self.assertEqual([], self.marked(hops[-1][3]))

    def test_the_mail_confirmation_sentence_reads_correctly(self):
        """TESTS 7: the confirmation of a shorter mail age says how many of the messages players have now daily
        maintenance deletes at its next run: "that is N of the M messages players have now (K at the current setting)",
        "message" for one. At b23201b it read "that is N messages of the M players have now"."""
        tag = f'gs-sentence-{os.getpid()}'
        self.settings({'oldmail': '30'})
        self.batch([("INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES ('0',0,?,'',DATE_SUB(NOW(),INTERVAL ? DAY),0,0)", [tag, days])
                    for days in (40, 20, 20)])
        self.addCleanup(self.batch, [('DELETE FROM mail WHERE subject=?', [tag])])
        browser, body = self.open_settings()
        hops = self.press(browser, body, SAVE, {'oldmail': '10'})
        items, _ = self.confirmation(hops[-1][3])
        self.assertEqual([('Delete player mail older than this many days', 'oldmail', '30', '10')], [item[:4] for item in items])
        total = int(self.query('SELECT COUNT(*) AS n FROM mail')[0]['n'])
        at_new = int(self.query('SELECT COUNT(*) AS n FROM mail WHERE sent<DATE_SUB(NOW(),INTERVAL 10 DAY)')[0]['n'])
        at_old = int(self.query('SELECT COUNT(*) AS n FROM mail WHERE sent<DATE_SUB(NOW(),INTERVAL 30 DAY)')[0]['n'])
        self.assertGreaterEqual((total, at_new, at_old), (3, 3, 1))
        sentence = f'At its next run that is {at_new:,} of the {total:,} messages players have now ({at_old:,} at the current setting).'
        self.assertIn(sentence, items[0][4])
        self.assertFalse([line for line in items[0][4] if ' messages of the ' in line], items[0][4])

    def test_module_settings_are_one_closed_disclosure(self):
        """TESTS 8: on Settings, the modules' settings links in This page are in one disclosure, "Module settings (N)", a
        details element closed by default that a browser opens with no script, after the page's own links; N is the
        number of links in it; every link in it opens that module's settings, in the shell under Settings. At b23201b
        the links were listed open, a heading a category, above the settings."""
        browser, body = self.open_settings()
        nav = body[body.index('<nav class="rz-pagenav"'):]
        nav = nav[:nav.index('</nav>')]
        disclosures = re.findall(r'<details class="rz-navmore"(?P<attributes>[^>]*)><summary class="rz-navmore-summary">([^<]*)</summary>'
                                 r'<div class="rz-navmore-links">(.*?)</div></details>', nav, re.S)
        self.assertEqual(1, len(disclosures), nav[:1500])
        attributes, summary, inside = disclosures[0]
        self.assertEqual('', attributes, 'closed by default, with nothing a script needs')
        links = [html.unescape(href) for href in re.findall(r'<a href="([^"]+)"', inside)]
        self.assertGreater(len(links), 1)
        self.assertEqual(f'Module settings ({len(links)})', summary)
        self.assertTrue(all(href.startswith('staff/configuration.php?op=modulesettings&module=') for href in links), links)
        # Every modules' settings link in This page is inside it, and the page's own links come first.
        everywhere = [html.unescape(href) for href in re.findall(r'<a href="([^"]+)"', nav)]
        self.assertEqual(links, [href for href in everywhere if 'op=modulesettings' in href])
        own = [re.sub(r'[?&]c=[0-9A-Za-z-]+', '', href) for href in everywhere[:3]]
        self.assertEqual(['staff/configuration.php', 'staff/configuration.php?op=webcron', 'staff/configuration.php?op=accountmail'], own)
        self.assertLess(nav.index('op=accountmail'), nav.index('<details class="rz-navmore"'))
        # Each link opens its module's settings in the shell, Settings marked: pressed from Settings, drawn again each time.
        for module in [re.search(r'module=([A-Za-z0-9_]+)', href).group(1) for href in links]:
            with self.subTest(module=module):
                hops = self.follow(browser, self.link(body, f'staff/configuration.php?op=modulesettings&module={module}&'))
                self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
                page = hops[-1][3]
                self.assertEqual(f'staff/configuration.php?op=modulesettings&module={module}', re.sub(r'&c=[0-9A-Za-z-]+', '', hops[-1][0]))
                self.assertEqual(['rz-page rz-staff'], re.findall(r'<body class="([^"]*)">', page))
                self.assertRegex(page, r'<a href="staff/configuration\.php\?c=[0-9A-Za-z-]+"[^>]*aria-current="page"')
                self.assertIn(f'staff/configuration.php?op=modulesettings&amp;module={module}&amp;save=1', page)
                # Back to Settings for the next link, as the staff member would go.
                body = self.reload(browser, page)

    # Maintenance task 17 --------------------------------------------------------------------------------------------

    def disclosure(self, body):
        """This page's one "Module settings (N)" disclosure: (attributes, summary, [links inside]); the page's own links
        outside it."""
        nav = body[body.index('<nav class="rz-pagenav"'):]
        nav = nav[:nav.index('</nav>')]
        found = re.findall(r'<details class="rz-navmore"(?P<attributes>[^>]*)><summary class="rz-navmore-summary">([^<]*)</summary>'
                           r'<div class="rz-navmore-links">(.*?)</div></details>', nav, re.S)
        self.assertEqual(1, len(found), nav[:1500])
        attributes, summary, inside = found[0]
        links = [html.unescape(href) for href in re.findall(r'<a href="([^"]+)"', inside)]
        own = [re.sub(r'[?&]c=[0-9A-Za-z-]+', '', html.unescape(href)) for href in re.findall(r'<a href="([^"]+)"', nav[:nav.index('<details')])]
        return attributes, summary, links, own

    def test_every_settings_page_keeps_one_closed_module_list(self):
        """TESTS 1 (task 17): Settings, Web maintenance, Account mail and a module's settings page each carry the same
        closed "Module settings (N)" disclosure in This page (a details element a browser opens with no script), after
        the same three links; the module list is nowhere else, so Settings' body no longer lists the modules again. At
        3ae7b2b only Settings had it, and its body listed the modules a second time."""
        browser, body = self.open_settings()
        content = body[body.index('<div class="rz-card rz-content">'):]
        self.assertNotIn('op=modulesettings', content[:content.index('</main>')], 'the body lists no module settings')
        self.assertNotIn('rz-settings-modules', body)
        expected = None
        pages = [('Settings', body)]
        # Each page is reached by the link on the page before it, as a staff member would press them in turn.
        for path, title in (('staff/configuration.php?op=webcron', 'Web maintenance'), ('staff/configuration.php?op=accountmail', 'Account mail')):
            hops = self.follow(browser, self.link(pages[-1][1], path + '&'))
            self.assertEqual(200, hops[-1][1])
            pages.append((title, hops[-1][3]))
        module = re.search(r'module=([A-Za-z0-9_]+)', self.disclosure(body)[2][0]).group(1)
        hops = self.follow(browser, self.link(pages[-1][1], f'staff/configuration.php?op=modulesettings&module={module}&'))
        self.assertEqual(200, hops[-1][1])
        pages.append(('Settings', hops[-1][3]))
        for title, page in pages:
            with self.subTest(page=title):
                self.assertEqual([title], re.findall(r'<h1 class="rz-title">([^<]*)</h1>', page))
                attributes, summary, links, own = self.disclosure(page)
                self.assertEqual('', attributes, 'closed, with nothing a script needs')
                self.assertEqual(f'Module settings ({len(links)})', summary)
                self.assertTrue(links and all(href.startswith('staff/configuration.php?op=modulesettings&module=') for href in links), links)
                self.assertEqual(['staff/configuration.php', 'staff/configuration.php?op=webcron', 'staff/configuration.php?op=accountmail'], own)
                expected = expected or links
                self.assertEqual([re.sub(r'&c=[0-9A-Za-z-]+', '', h) for h in expected], [re.sub(r'&c=[0-9A-Za-z-]+', '', h) for h in links])

    def test_a_refused_only_setting_is_laid_out_as_an_unsaved_row(self):
        """TESTS 1 (task 17): a refused pair marks both settings Not saved, the one sent and the one only refused, and
        each row carries .rz-set-marked, the Unsaved row's layout (its inset bar and indent), so the refused-only row
        lines up with the edited one. At 3ae7b2b the refused-only row had the plain row's layout."""
        self.settings({'multibasemin': '2', 'multibasemax': '3'})
        browser, body = self.open_settings()
        hops = self.press(browser, body, SAVE, {'multibasemin': '5'})
        refused = hops[-1][3]
        self.assertEqual(['multibasemin', 'multibasemax'], self.marked(refused))
        for key in ('multibasemin', 'multibasemax'):
            self.assertIn(f'<div class="rz-set rz-set-marked" id="rz-row-{key}">', refused)
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        changed = re.search(r'(?m)^\.rz-set-changed \{([^}]*)\}', css).group(1)
        marked = re.search(r'(?m)^\.rz-set-marked \{([^}]*)\}', css).group(1)
        self.assertIn('padding-left: 12px;', changed)
        self.assertEqual(re.sub(r'var\(--[a-z]+\)', 'COLOUR', changed), re.sub(r'var\(--[a-z]+\)', 'COLOUR', marked))

    # Maintenance task 19 -------------------------------------------------------------------------------------------

    def test_the_sender_name_is_in_server_and_mail_with_its_help(self):
        """TESTS 4 (task 19): the sender name for game mail is in Server and mail, right after the sender address, with
        its label, its help and its key, a field of one line that takes at most 64 characters, showing the name a fresh
        install stores. At 13a8da3 there was no such setting."""
        self.settings({'mailfromname': 'Legend of the Green Dragon'})
        browser, body = self.open_settings()
        rows = self.rows(body)
        self.assertEqual('server', rows['mailfromname'][0])
        server = self.groups(body)['server'][1]
        order = re.findall(r'id="rz-row-([A-Za-z0-9_]+)"', server)
        self.assertEqual('mailfromname', order[order.index('gameadminemail') + 1])
        _, match = rows['mailfromname']
        self.assertEqual('Sender name for game mail', html.unescape(match.group(3)))
        badges, help_line, control = self.row(body, 'mailfromname')
        self.assertEqual('', badges)
        self.assertEqual('The name mail clients show beside the From address, in every mail the game sends. Blank sends the address alone, as before.'
                         ' At most 64 characters on one line: a save refuses a line break or any other control character. Default: Legend of the Green Dragon.', help_line)
        self.assertRegex(control, r'\A<input name="mailfromname" value="Legend of the Green Dragon" id="rz-set-mailfromname" aria-describedby="rz-help-mailfromname" maxlength="64">\Z')
        self.assertEqual('Legend of the Green Dragon', self.values(body)['mailfromname'])

    def test_the_faq_switch_is_in_home_page_and_names_defaults_on_and_saves(self):
        """TESTS (task 121, issue #176): "Show the questions modules add to the F.A.Q." is a yes or no setting in Home page
        and names, in a "Help pages" part after the newspaper's name, with its label, its help and its key. With no
        stored row it shows Yes (the game's default) and opening the page stores nothing; a save of No stores 0 and logs
        it as any change, and the F.A.Q.'s contents page then leaves out the page of module questions. At 105beeb there
        was no such setting."""
        self.settings({'faqmodules': None})
        browser, body = self.open_settings()
        rows = self.rows(body)
        self.assertEqual('names', rows['faqmodules'][0])
        self.assertEqual('Show the questions modules add to the F.A.Q.', html.unescape(rows['faqmodules'][1].group(3)))
        names = self.groups(body)['names'][1]
        order = re.findall(r'id="rz-row-([A-Za-z0-9_]+)"', names)
        self.assertEqual(order.index('newspapername') + 1, order.index('faqmodules'))
        self.assertIn('<h3 class="rz-settings-subtitle">Help pages</h3>', names)
        badges, help_line, control = self.row(body, 'faqmodules')
        self.assertEqual('', badges)
        self.assertIn('questions that the active modules add about themselves', help_line)
        self.assertTrue(help_line.endswith('Default: Yes.'), help_line)
        shown = self.values(body)
        self.assertEqual('1', shown['faqmodules'])
        self.assertNotIn('faqmodules', self.stored(), 'opening the page stored a row')
        before, marker = self.stored(), self.log_marker()
        hops = self.press(browser, body, SAVE, {'faqmodules': '0'})
        self.assertEqual((200, SAVE), (hops[-1][1], hops[-1][0]))
        self.assertIn('<p class="rz-settings-notice" role="status">Settings saved.</p>', hops[-1][3])
        self.assertEqual({**before, 'faqmodules': '0'}, self.stored())
        self.assertEqual(1, sum('`^faqmodules`@' in line for line in self.logged(marker)), self.logged(marker))
        self.assertEqual('0', self.values(hops[-1][3])['faqmodules'])
        status, _, faq = Browser(self.port).request('petition.php?op=faq')
        self.assertEqual(200, status)
        self.assertNotIn('petition.php?op=faqmodules', faq)

    def test_a_sender_name_with_a_line_break_or_65_characters_is_refused_keeping_the_other_edits(self):
        """TESTS 4 (task 19): a sender name with a line break, or one of 65 characters, saved beside two ordinary edits, is
        refused with one line; nothing is stored or logged, and the form comes back with every value sent, the name marked
        Not saved. 64 characters save. At 13a8da3 Game Settings had no such setting, and the save was refused as an
        undeclared field."""
        self.settings({'mailfromname': 'Legend of the Green Dragon'})
        browser, body = self.open_settings()
        shown = self.values(body)
        edits = {'motditems': str(int(shown['motditems']) + 1), 'turns': str(int(shown['turns']) + 1)}
        long = ('The Green Dragon of the Northern Wood and the Southern Marshes, too')[:65]
        self.assertEqual(65, len(long))
        cases = [("Legend of the\nGreen Dragon", 'Not saved: "Sender name for game mail" must be one line of text, with no line break or other control character. Nothing was changed.'),
                 ("Legend of the Green Dragon\r\nBcc: other@example.org", 'Not saved: "Sender name for game mail" must be one line of text, with no line break or other control character. Nothing was changed.'),
                 (long, f'Not saved: "Sender name for game mail" can be at most 64 characters long, and "{long}" has 65. Nothing was changed.')]
        for value, line in cases:
            with self.subTest(sent=value):
                before, marker = self.stored(), self.log_marker()
                hops = self.press(browser, body, SAVE, {**edits, 'mailfromname': value})
                self.assertEqual((400, SAVE), (hops[-1][1], hops[-1][0]))
                refused = hops[-1][3]
                self.assertEqual([php_escape(line)], REFUSED.findall(refused))
                # Nothing stored or logged, and the form shows every value sent: the two edits kept, the name marked.
                self.unchanged(refused, before, marker, {**shown, **edits, 'mailfromname': value})
                self.assertEqual(['mailfromname'], self.marked(refused))
                self.assertEqual('Not saved', self.row(refused, 'mailfromname')[0])
                body = self.reload(browser, refused)
        marker = self.log_marker()
        hops = self.press(browser, body, SAVE, {**edits, 'mailfromname': long[:64]})
        self.assertEqual((200, SAVE), (hops[-1][1], hops[-1][0]))
        self.assertIn('Settings saved.', text(hops[-1][3]))
        self.assertEqual(long[:64], self.stored()['mailfromname'])
        self.assertIn(LOG.format(key='mailfromname', old='Legend of the Green Dragon', new=long[:64]), self.logged(marker))


if __name__ == '__main__':
    unittest.main()
