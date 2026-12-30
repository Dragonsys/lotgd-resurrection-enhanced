"""Sessions for visitors who keep no cookies, and the signed form token of a visitor who is not signed in, over HTTP
(Maintenance task 2; docs/MAINT2-20261130.md).

A request without the session cookie runs on an in-memory session: no session cookie is sent and no session file is
left, unless the request makes state a later request needs (a sign-in and its rotation, an account grant, a failed
sign-in's message, a ban's message). The forms a visitor who is not signed in can get (sign-in, sign-out, sign-up,
petition, and account.php's forgot, reset, resend and confirm) carry a token signed with the install's secret, bound to
the visit's form cookie and to the form, in place of a session's token.

As test_account_recovery_http.py, the server runs on a symlinked copy of the tree with its own configuration file and
its own session folder, on the installed test database the shard's install left, with mail going to a capture:
nothing leaves the machine. Each test follows the visitor's path: it presses the link or the form the page offers and
follows every redirect by its Location header. The class removes every account, petition, token and row it makes, and
puts back every setting it changes.
"""
import hashlib
import hmac
from html.parser import HTMLParser
import html
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import subprocess
import sys
import tempfile
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php, PHP_STRICT, php_json, php_line, php_output  # noqa: E402
from loopback_server import link_game_tree, start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import ADMIN, ERROR, LINK, SENDER, SERVER_URL, text  # noqa: E402

SESSION = 'PHPSESSID'
FORM = 'rzform'
LABEL = 'resurrection-anonymous-form-v1'
CRAWLER = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'
PASSWORD = 'Synthetic anonymous session password'
REFUSED = (403, 'Invalid form submission.')
CSRF = re.compile(r'name=[\'"]csrf_token[\'"] value=[\'"]([a-f0-9]{64})')
SETTINGS = ('serverurl', 'gameadminemail', 'account_mail', 'account_mail_proof', 'account_mail_pending', 'account_mail_hourly',
            'account_mail_staff', 'requirevalidemail', 'requireemail', 'blockdupeemail', 'allowcreation', 'newestplayer',
            'maintenance_last_run')
# The rows a refused form must leave as they were.
TABLES = ('accounts', 'accounts_output', 'petitions', 'account_tokens', 'account_mail_log', 'faillog', 'mail', 'bans', 'news')
INCORRECT = 'Error, your login was incorrect'


def signed(secret, purpose, nonce, expires):
    """An anonymous form token as src/Security/AnonymousForm.php makes one, worked out here from its documented format:
    the nonce, the expiry as 8 hex characters, and the first 128 bits of HMAC-SHA256 under the secret."""
    message = f'{LABEL}\n{purpose}\n{nonce}\n{expires}'.encode()
    return nonce + format(expires, '08x') + hmac.new(bytes.fromhex(secret), message, hashlib.sha256).hexdigest()[:32]


class Forms(HTMLParser):
    """The fields a browser submits for each form: its hidden and text inputs, checked boxes and radios, each select's
    chosen option and each textarea. Submit buttons and disabled fields are left out."""

    def __init__(self):
        super().__init__()
        self.forms, self.current, self.select, self.textarea = [], None, None, None

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'form':
            self.current = [html.unescape(a.get('action') or ''), []]
            return
        if self.current is None or 'disabled' in a:
            return
        kind = (a.get('type') or 'text').lower()
        if tag == 'input' and 'name' in a and kind not in ('submit', 'button', 'image', 'reset'):
            if kind in ('checkbox', 'radio') and 'checked' not in a:
                return
            self.current[1].append((a['name'], a.get('value') or ''))
        elif tag == 'select' and 'name' in a:
            self.select = [a['name'], None, None]
        elif tag == 'option' and self.select is not None:
            if self.select[1] is None:
                self.select[1] = a.get('value', '')
            if 'selected' in a:
                self.select[2] = a.get('value', '')
        elif tag == 'textarea' and 'name' in a:
            self.textarea = [a['name'], '']

    def handle_data(self, data):
        if self.textarea is not None:
            self.textarea[1] += data

    def handle_endtag(self, tag):
        if tag == 'select' and self.select is not None and self.current is not None:
            self.current[1].append((self.select[0], self.select[2] if self.select[2] is not None else self.select[1]))
            self.select = None
        elif tag == 'textarea' and self.textarea is not None and self.current is not None:
            self.current[1].append(tuple(self.textarea))
            self.textarea = None
        elif tag == 'form' and self.current is not None:
            self.forms.append(self.current)
            self.current = None


class Links(HTMLParser):
    """Every address a page points to: links, stylesheets and icons, scripts and images."""

    def __init__(self):
        super().__init__()
        self.found = []

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        for name in ('href', 'src'):
            if a.get(name):
                self.found.append(html.unescape(a[name]))


class Browser:
    """One browser: the cookies the game sets are kept and sent back until the game expires them. With keep=False, a
    client that keeps no cookies (a crawler, a monitor): every request goes out without any. Requests return (status,
    headers, body) and never follow a redirect. `set` records every cookie a response set: (path, name, value)."""

    def __init__(self, port, keep=True, agent=None):
        self.port, self.keep, self.agent, self.cookies, self.set = port, keep, agent, {}, []

        class NoRedirect(urllib.request.HTTPRedirectHandler):
            def redirect_request(self, *args):
                return None
        self.opener = urllib.request.build_opener(NoRedirect)

    def request(self, path, data=None, method=None, cookies=None):
        """`cookies`, when given, is sent in place of the kept cookies for this one request."""
        headers = {'User-Agent': self.agent} if self.agent else {}
        sent = self.cookies if cookies is None else cookies
        if self.keep and sent:
            headers['Cookie'] = '; '.join(f'{name}={value}' for name, value in sent.items())
        body = None if data is None else urllib.parse.urlencode(data).encode()
        request = urllib.request.Request(f'http://127.0.0.1:{self.port}/{path}', data=body, headers=headers, method=method)
        try:
            response = self.opener.open(request, timeout=60)
        except urllib.error.HTTPError as error:
            response = error
        for line in response.headers.get_all('Set-Cookie') or []:
            name, _, rest = line.partition('=')
            value = rest.split(';', 1)[0]
            attributes = [part.strip().lower() for part in rest.split(';')[1:]]
            self.set.append((path, name, value))
            if self.keep:
                if value == 'deleted' or 'max-age=0' in attributes:
                    self.cookies.pop(name, None)
                else:
                    self.cookies[name] = value
        return response.status, response.headers, response.read().decode('utf-8', errors='replace')


class AnonymousSessionsHttpTests(game_clock.ClockPinned):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-anonymous-sessions-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        link_game_tree(ROOT, cls.tree, {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'cron.php'})
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        # cron.php changes to its own directory, which for a link would be the real tree: it is copied.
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
        cls.server_out = work / 'server.out'
        cls.admin, cls.staff_flags = (int(v) for v in cls.query('SELECT acctid,superuser FROM accounts WHERE login=?', [ADMIN])[0].values())
        cls.saved_settings = {row['setting']: row['value'] for row in cls.query(
            'SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))}
        cls.first = cls.query('SELECT (SELECT COALESCE(MAX(petitionid),0) FROM petitions) AS petitions, (SELECT COALESCE(MAX(eventid),0) FROM faillog) AS faillog,'
                              ' (SELECT COALESCE(MAX(messageid),0) FROM mail) AS mail, (SELECT COALESCE(MAX(newsid),0) FROM news) AS news,'
                              ' (SELECT COALESCE(MAX(logid),0) FROM gamelog) AS gamelog, (SELECT COALESCE(MAX(id),0) FROM debuglog) AS debuglog')[0]
        cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
        if cls.query('SELECT tokenid FROM account_tokens') or cls.query('SELECT eventid FROM account_mail_log'):
            raise RuntimeError('Fixture invalid: account mail tables are not empty')

    @classmethod
    def tearDownClass(cls):
        try:
            cls.restore_settings()
            cls.batch([('DELETE FROM account_tokens', []), ('DELETE FROM account_mail_log', [])])
        finally:
            cls.server.terminate()
            cls.server.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    def setUp(self):
        self.made = []
        for path in self.sessions.iterdir():
            path.unlink()
        self.mail.clear()
        self.mail.answer(0)
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        statements = []
        if self.made:
            ids = ','.join(str(i) for i in self.made)
            statements += [(f'DELETE FROM mail WHERE msgto IN ({ids}) OR msgfrom IN ({ids})', []), (f'DELETE FROM accounts_output WHERE acctid IN ({ids})', []),
                           (f'DELETE FROM accounts WHERE acctid IN ({ids})', [])]
        statements += [('DELETE FROM petitions WHERE petitionid>?', [self.first['petitions']]), ('DELETE FROM faillog WHERE eventid>?', [self.first['faillog']]),
                       ('DELETE FROM mail WHERE messageid>?', [self.first['mail']]), ('DELETE FROM news WHERE newsid>?', [self.first['news']]),
                       ('DELETE FROM gamelog WHERE logid>?', [self.first['gamelog']]), ('DELETE FROM debuglog WHERE id>?', [self.first['debuglog']]),
                       ('DELETE FROM account_tokens', []), ('DELETE FROM account_mail_log', [])]
        self.batch(statements)
        self.restore_settings()
        # Nothing in the PHP error log. Until maintenance task 22 the tests let one line through: PHP's built-in server
        # leaves QUERY_STRING unset when an address has none, and index.php's 1.1.2 line then warned (docs/MAINT1-20261130.md,
        # "Found, not changed"); index.php reads an unset query as an empty one since.
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            lines = [line for line in log.read().splitlines() if line.strip()]
        self.assertEqual([], lines)

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60)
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
    def restore_settings(cls):
        statements = [('DELETE FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))]
        statements += [('INSERT INTO settings (setting,value) VALUES (?,?)', [name, value]) for name, value in cls.saved_settings.items()]
        cls.batch(statements)

    def settings(self, values):
        statements = []
        for name, value in values.items():
            statements.append(('DELETE FROM settings WHERE setting=?', [name]))
            if value is not None:
                statements.append(('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)]))
        self.batch(statements)

    def on(self, **more):
        """Account mail in effect (as the account mail tests set it): an https server URL, a real sender, a confirmed test
        mail for both, the switch on."""
        proof = json.dumps({'time': '2026-11-12 10:00:00', 'acctid': self.admin,
                            'fp': hashlib.sha256((SERVER_URL + '\n' + SENDER.lower()).encode()).hexdigest()})
        self.settings({'serverurl': SERVER_URL, 'gameadminemail': SENDER, 'account_mail': '1', 'account_mail_proof': proof, 'account_mail_pending': None,
                       'account_mail_hourly': '100', 'account_mail_staff': '1', 'requirevalidemail': '0', 'allowcreation': '1', 'blockdupeemail': '0',
                       'requireemail': '0', **more})

    def secret(self):
        """The install's anonymous form secret: a fresh install has it from the start, 64 hex characters."""
        rows = self.query("SELECT value FROM settings WHERE setting='anon_form_secret'")
        self.assertEqual(1, len(rows), 'the install has no anonymous form secret')
        self.assertRegex(rows[0]['value'], r'\A[a-f0-9]{64}\Z')
        return rows[0]['value']

    def account(self, login, **fields):
        """A new account with PASSWORD and a verified address unless told otherwise, seen today (no new day waits);
        removed in tearDown()."""
        address = login.lower() + '@example.org'
        values = {'emailaddress': address, 'emailverified': address, 'superuser': 0, 'locked': 0, 'emailvalidation': '',
                  'lastip': '192.0.2.10', 'uniqueid': hashlib.md5(login.encode()).hexdigest(), **fields}
        values.update({'login': login, 'name': 'Farmboy ' + login, 'password': self.hash, 'regdate': '2026-11-12 00:00:00',
                       'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:0:{}', 'specialmisc': '', 'bufflist': 'a:0:{}',
                       'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': ''})
        columns = ','.join('`' + k + '`' for k in values)
        rows = self.batch([('INSERT INTO accounts (' + columns + ',laston,lasthit) VALUES (' + ','.join('?' * len(values)) + ',NOW(),NOW())', list(values.values())),
                           ('SELECT acctid FROM accounts WHERE login=?', [login])])
        acctid = int(rows[1][0]['acctid'])
        self.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        self.made.append(acctid)
        return acctid

    def made_by_form(self, login):
        """An account the sign-up form made: removed in tearDown()."""
        rows = self.query('SELECT acctid FROM accounts WHERE login=?', [login])
        self.assertEqual(1, len(rows), 'the sign-up made no account ' + login)
        self.made.append(int(rows[0]['acctid']))
        return int(rows[0]['acctid'])

    def files(self):
        """The session IDs whose files are in the server's session folder."""
        return sorted(path.name[5:] for path in self.sessions.iterdir() if path.name.startswith('sess_'))

    def dump(self):
        """The rows of TABLES, each table's rows sorted."""
        found = self.batch([('SELECT * FROM ' + table, []) for table in TABLES])
        return {table: sorted(json.dumps(row, sort_keys=True) for row in rows) for table, rows in zip(TABLES, found)}

    def state(self):
        """What a refused form must leave as it was: the rows, the session files and the mail sent."""
        return {'rows': self.dump(), 'sessions': self.files(), 'mail': len(self.mail.raw())}

    def wait_for_mail(self, count):
        """Mail sent after the page (account.php's work runs once the page is complete) may land a moment after the
        response: wait up to 5 seconds for `count` captured messages."""
        for _ in range(50):
            if len(self.mail.raw()) >= count:
                break
            time.sleep(0.1)
        self.assertEqual(count, len(self.mail.raw()))

    def local(self, base, location):
        """A Location header, resolved against the page that sent it, as a path on this server."""
        origin = f'http://127.0.0.1:{self.port}/'
        absolute = urllib.parse.urljoin(origin + base, location)
        self.assertTrue(absolute.startswith(origin), absolute)
        return absolute[len(origin):]

    def follow(self, client, path, data=None, method=None):
        """The request, then every redirect by its Location header, as a browser follows them: [(path, status, headers, body)]."""
        hops = []
        while True:
            status, headers, body = client.request(path, data, method)
            hops.append((path, status, headers, body))
            if status not in (301, 302, 303, 307, 308):
                return hops
            self.assertLess(len(hops), 10, [hop[:2] for hop in hops])
            path, data = self.local(path, headers['Location']), None
            if method == 'HEAD' and status in (301, 302, 303):
                method = 'HEAD'

    def form(self, body, action):
        """The fields a browser submits with the form that posts to `action`: {name: value}."""
        forms = Forms()
        forms.feed(body)
        found = [fields for target, fields in forms.forms if target == action]
        self.assertEqual(1, len(found), f'one form posting to {action}: ' + str([target for target, _ in forms.forms]))
        return dict(found[0])

    def link(self, body, prefix):
        """The address of the first link on the page that starts with `prefix`, as the page offers it."""
        parser = Links()
        parser.feed(body)
        found = next((address for address in parser.found if address.startswith(prefix)), None)
        self.assertIsNotNone(found, 'no link to ' + prefix + ': ' + text(body)[:800])
        return found

    def cookies_set(self, browser, name):
        return [value for _, cookie, value in browser.set if cookie == name]

    def sign_in(self, browser, login, password=PASSWORD):
        """home.php's sign-in form, pressed: the hops from login.php to the page it ends on."""
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        return self.follow(browser, 'login.php', {**self.form(home, 'login.php'), 'name': login, 'password': password})

    def assertSignedIn(self, hops, acctid):
        """The last hop is a page of the signed-in game: 200, no error, the character panel names the player and no sign-in
        form; the account is marked signed in."""
        path, status, headers, body = hops[-1]
        self.assertEqual(200, status, [hop[:2] for hop in hops])
        self.assertNotRegex(body, ERROR)
        row = self.query('SELECT loggedin,name FROM accounts WHERE acctid=?', [acctid])[0]
        self.assertEqual('1', str(row['loggedin']))
        self.assertIn('<h2 class="rz-statname">' + re.sub('`.', '', row['name']) + '</h2>', body, 'the character panel names the player')
        forms = Forms()
        forms.feed(body)
        self.assertNotIn('login.php', [target for target, _ in forms.forms], 'a signed-in page holds no sign-in form')

    def village(self, browser, body):
        """The village, by the link the page offers (a fixture account, with no kept page, signs in to "Your Navs Are
        Corrupted", whose way on is the village): its body."""
        hops = self.follow(browser, self.link(body, 'village.php'))
        self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
        self.assertTrue(hops[-1][0].startswith('village.php'), [hop[:2] for hop in hops])
        return hops[-1][3]

    def sign_out(self, browser, body):
        """The sign-out, from a signed-in page: the village by the page's link, its "Quit to the fields" link, and the
        form that page shows, pressed. The hops of the POST."""
        _, _, page = browser.request(self.link(self.village(browser, body), 'login.php?op=logout'))
        return self.follow(browser, 'login.php?op=logout', self.form(page, 'login.php?op=logout'))

    def assertNoSessionCookie(self, browser, label=''):
        self.assertEqual([], self.cookies_set(browser, SESSION), label)
        self.assertNotIn(SESSION, browser.cookies, label)

    def assertRefusesEveryBadToken(self, browser, action, fields, purpose, token, other):
        """POST `action` with `fields` and each bad token of the brief: each gets the page's refusal (403, "Invalid form
        submission.") and changes nothing. `token` is the form's own, `other` a token another form gave this visit."""
        nonce = browser.cookies[FORM]
        self.assertTrue(token.startswith(nonce), 'the form carries an anonymous token for the visit\'s cookie')
        self.assertTrue(other.startswith(nonce) and other != token)
        secret, now = self.secret(), int(time.time())
        flipped = token[:-1] + ('1' if token[-1] == '0' else '0')
        without = {name: value for name, value in browser.cookies.items() if name != FORM}
        cases = [
            ('no cookie', token, without),
            ('no field', None, None),
            ('a cookie and a field that do not match', token, {**browser.cookies, FORM: secrets.token_hex(12)}),
            ('a changed signature', flipped, None),
            ('an expired token', signed(secret, purpose, nonce, now - 60), None),
            ('a token for a different form', other, None),
            ("a token signed with another install's secret", signed(secrets.token_hex(32), purpose, nonce, now + 3600), None),
        ]
        before = self.state()
        for label, submitted, cookies in cases:
            data = dict(fields)
            data.pop('csrf_token', None)
            if submitted is not None:
                data['csrf_token'] = submitted
            status, headers, body = browser.request(action, data, cookies=cookies)
            self.assertEqual(REFUSED, (status, body), f'{action}: {label}')
            self.assertEqual(['no-store'], headers.get_all('Cache-Control'), label)
            self.assertEqual(before, self.state(), f'{action}: {label} changed something')
        # The form's own token, with its cookie, still works: each refusal used nothing up.
        return browser.request(action, {**fields, 'csrf_token': token})

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_cookieless_get_and_head_of_every_page_a_visitor_can_reach_leave_no_session(self):
        # Jim's test 1: Maintenance task 1's list of pages a visitor reaches without signing in, with account.php's entry
        # points. Each GET and HEAD from a client that keeps no cookies: no session cookie, no session file. A page
        # with a form for the visitor sends the form cookie, whose nonce leads the form's token; any other sends none.
        self.on()
        pages = [  # (address, status, whether it holds a visitor's form)
            ('index.php', 302, False), ('home.php', 200, True), ('news.php', 200, False), ('list.php', 200, False),
            ('about.php', 200, False), ('about.php?op=setup', 200, False), ('motd.php', 200, False), ('petition.php', 200, True),
            ('create.php', 200, True), ('referral.php', 200, False), ('login.php', 403, False), ('login.php?op=logout', 200, True),
            ('account.php?op=forgot', 200, True), ('account.php?op=reset', 400, False), ('account.php?op=resend', 400, False),
            ('account.php?op=confirm', 400, False), ('account.php?op=open&t=' + 'A' * 43, 400, False), ('account.php', 400, False),
        ]
        for path, expected, has_form in pages:
            for method in ('GET', 'HEAD'):
                with self.subTest(path=path, method=method):
                    crawler = Browser(self.port, keep=False, agent=CRAWLER)
                    status, headers, body = crawler.request(path, method=method)
                    self.assertEqual(expected, status, text(body)[:500])
                    self.assertNoSessionCookie(crawler, path)
                    self.assertEqual([], self.files(), f'{method} {path} left a session file')
                    forms = self.cookies_set(crawler, FORM)
                    self.assertEqual(1 if has_form else 0, len(forms), f'{method} {path}: form cookies {forms}')
                    if method == 'GET' and has_form:
                        self.assertTrue(CSRF.search(body).group(1).startswith(forms[0]))
                    if method == 'GET' and status == 200:
                        self.assertNotRegex(body, ERROR)

    def test_index_with_no_query_sends_the_visitor_home_and_logs_nothing(self):
        """Maintenance task 22 (task 21's "found, not changed" item 3): index.php with no query sends the visitor to
        home.php? as 1.1.2's did, and writes nothing to the PHP error log under PHP's built-in server, which sets no
        QUERY_STRING then (Apache and nginx always set it); a query goes along. At 8750686 the address with no query wrote
        "Undefined array key "QUERY_STRING"" (tearDown reads the log)."""
        for path, location in (('index.php', 'home.php?'), ('index.php?op=timeout', 'home.php?op=timeout')):
            with self.subTest(path=path):
                status, headers, body = Browser(self.port).request(path)
                self.assertEqual((302, location), (status, headers['Location']))

    def test_a_crawler_following_every_link_home_offers_leaves_no_session(self):
        # Jim's test 2: a crawler that keeps no cookies opens home.php and every address it points to, and every address
        # those pages point to (same site, once each), following each redirect: no session cookie and no file. With
        # account mail on, home.php also offers the forgot-password page.
        for mail in (False, True):
            with self.subTest(account_mail=mail):
                if mail:
                    self.on()
                crawler = Browser(self.port, keep=False, agent=CRAWLER)
                status, _, home = crawler.request('home.php')
                self.assertEqual(200, status)
                seen, queue, opened = set(), [('home.php', home, 0)], []
                while queue:
                    page, body, depth = queue.pop(0)
                    if depth == 2:
                        continue
                    parser = Links()
                    parser.feed(body)
                    for address in parser.found:
                        target = urllib.parse.urljoin(f'http://127.0.0.1:{self.port}/' + page, address)
                        if not target.startswith(f'http://127.0.0.1:{self.port}/'):
                            continue
                        path = urllib.parse.urldefrag(target)[0][len(f'http://127.0.0.1:{self.port}/'):]
                        # The same page with another cache-busting c= value is the same page.
                        key = re.sub(r'([?&])c=[^&]*&?', r'\1', path).rstrip('?&')
                        if not path or key in seen or len(seen) >= 150:
                            continue
                        seen.add(key)
                        hops = self.follow(crawler, path)
                        opened.append((path, [hop[1] for hop in hops]))
                        for hop_path, hop_status, _, hop_body in hops:
                            self.assertLess(hop_status, 500, hop_path)
                            if hop_path.split('?')[0].endswith('.php'):
                                self.assertNotRegex(hop_body, ERROR, hop_path)
                        final_path, final_status, final_headers, final_body = hops[-1]
                        if final_status == 200 and 'text/html' in (final_headers.get('Content-Type') or ''):
                            queue.append((final_path, final_body, depth + 1))
                self.assertNoSessionCookie(crawler)
                self.assertEqual([], self.files(), opened)
                for core in ['create.php', 'list.php', 'news.php', 'about.php', 'about.php?op=setup', 'petition.php', 'motd.php']:
                    self.assertTrue(any(path.split('&c=')[0].split('?c=')[0] == core for path, _ in opened), core + ' was not opened')
                self.assertEqual(mail, any(path.startswith('account.php?op=forgot') for path, _ in opened))

    def test_a_cookieless_game_page_leads_to_the_sign_in_form_without_a_session(self):
        # Jim's test 3: a client that keeps no cookies opens village.php and follows every redirect. It ends on home.php
        # with the sign-in form, and no hop sent a session cookie or left a file.
        crawler = Browser(self.port, keep=False, agent=CRAWLER)
        hops = self.follow(crawler, 'village.php')
        self.assertIn(hops[0][1], (302, 303))
        path, status, _, body = hops[-1]
        self.assertEqual(200, status, [hop[:2] for hop in hops])
        self.assertTrue(path.startswith('home.php'), [hop[:2] for hop in hops])
        self.assertEqual({'name', 'password', 'csrf_token'}, set(self.form(body, 'login.php')))
        self.assertNoSessionCookie(crawler)
        self.assertEqual([], self.files())

    def test_sign_in_through_the_form_makes_exactly_one_session_with_an_id_the_visitor_did_not_choose(self):
        # Jim's test 4: the sign-in page makes no session; pressing its form signs in, and from then on there is exactly
        # one session file, under an ID the server made. A visitor who brings an ID of its own choosing never gets it:
        # strict mode refuses it, and the sign-in rotates the session again.
        acctid = self.account('AnonSignIn')
        browser = Browser(self.port)
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        self.assertIn(FORM, browser.cookies)
        self.assertNoSessionCookie(browser)
        self.assertEqual([], self.files())
        hops = self.follow(browser, 'login.php', {**self.form(home, 'login.php'), 'name': 'AnonSignIn', 'password': PASSWORD})
        self.assertEqual((303, 'village.php'), (hops[0][1], hops[0][2]['Location']))
        self.assertSignedIn(hops, acctid)
        session = browser.cookies[SESSION]
        self.assertEqual([session], self.cookies_set(browser, SESSION), 'one session cookie, from the sign-in')
        self.assertEqual([session], self.files())
        # A visitor who sends an ID it chose.
        other = self.account('AnonChosenId')
        chosen = 'chosen' + secrets.token_hex(10)
        planted = Browser(self.port)
        planted.cookies[SESSION] = chosen
        status, _, home = planted.request('home.php')
        self.assertEqual(200, status)
        before = planted.cookies[SESSION]
        self.assertNotEqual(chosen, before)
        hops = self.follow(planted, 'login.php', {**self.form(home, 'login.php'), 'name': 'AnonChosenId', 'password': PASSWORD})
        self.assertSignedIn(hops, other)
        after = planted.cookies[SESSION]
        self.assertNotIn(after, (chosen, before))
        self.assertEqual(sorted([session, after]), self.files())

    def test_sign_up_petition_and_the_account_pages_work_end_to_end_for_a_visitor_with_no_cookies(self):
        # Jim's test 5: each form, from the link that leads to it, for a visitor who starts with no cookies. Sign-up and
        # the petition keep no session; the account pages keep one only from the link's grant on.
        self.on()
        # Sign-up, which signs the new account in (maintenance task 89, issue #105): the one session of the new sign-in.
        visitor = Browser(self.port)
        _, _, home = visitor.request('home.php')
        _, _, page = visitor.request(self.link(home, 'create.php'))
        self.assertEqual([], self.files())
        hops = self.follow(visitor, 'create.php?op=create', {**self.form(page, 'create.php?op=create'), 'name': 'AnonSignUp',
                                                             'pass1': PASSWORD, 'pass2': PASSWORD, 'email': 'anonsignup@example.org'})
        self.assertEqual((303, 'village.php'), (hops[0][1], hops[0][2]['Location']))
        acctid = self.made_by_form('AnonSignUp')
        self.assertSignedIn(hops, acctid)
        self.assertEqual([visitor.cookies[SESSION]], self.files())
        # A petition.
        for path in self.sessions.iterdir():
            path.unlink()
        petitioner = Browser(self.port)
        _, _, home = petitioner.request('home.php')
        _, _, page = petitioner.request(self.link(home, 'petition.php'))
        fields = {**self.form(page, 'petition.php?op=submit'), 'charname': 'Anon Petitioner', 'email': 'anonpetitioner@example.org',
                  'description': 'Synthetic petition from a visitor with no cookies.'}
        status, _, sent = petitioner.request('petition.php?op=submit', fields)
        self.assertEqual(200, status, text(sent)[:800])
        self.assertIn('Your petition has been sent to the server admin.', text(sent))
        self.assertEqual(1, len(self.query("SELECT petitionid FROM petitions WHERE petitionid>? AND body LIKE ?",
                                           [self.first['petitions'], '%Synthetic petition from a visitor with no cookies.%'])))
        self.assertNoSessionCookie(petitioner)
        self.assertEqual([], self.files())
        # Forgot and reset: the request page from home.php's link, the mail's link, the new password, then sign-in. (The
        # petition may have mailed its notice to the admin address.)
        self.mail.clear()
        player = self.account('AnonRecover')
        reader = Browser(self.port)
        _, _, home = reader.request('home.php')
        _, _, page = reader.request(self.link(home, 'account.php?op=forgot'))
        status, _, answer = reader.request('account.php?op=forgot', {**self.form(page, 'account.php?op=forgot'), 'who': 'AnonRecover'})
        self.assertEqual(200, status)
        self.assertIn('If an account matches and can receive mail here', text(answer))
        self.wait_for_mail(1)
        self.assertEqual([], self.files(), 'asking for a link keeps no session')
        self.assertNoSessionCookie(reader)
        token = LINK.search(self.mail.raw()[0]).group(1)
        hops = self.follow(reader, 'account.php?op=open&t=' + token)
        self.assertEqual([303, 200], [hop[1] for hop in hops])
        self.assertEqual('account.php?op=reset', hops[1][0])
        self.assertEqual([reader.cookies[SESSION]], self.files(), 'the link\'s grant keeps a session')
        new = 'Synthetic recovered anonymous password'
        status, _, done = reader.request('account.php?op=reset', {**self.form(hops[1][3], 'account.php?op=reset'), 'pass1': new, 'pass2': new})
        self.assertEqual(200, status, text(done)[:800])
        self.assertIn('Your password was changed. Sign in with it now.', text(done))
        self.wait_for_mail(2)  # the link, then the notice that the password changed, sent once the page is complete
        hops = self.sign_in(reader, 'AnonRecover', new)
        self.assertSignedIn(hops, player)
        self.assertEqual([reader.cookies[SESSION]], self.files())
        # Resend: a sign-up that has not confirmed its address signs in with the right password, asks for the link
        # again, opens it and confirms; then it signs in.
        for path in self.sessions.iterdir():
            path.unlink()
        self.mail.clear()
        self.settings({'requirevalidemail': '1'})
        pending = Browser(self.port)
        _, _, home = pending.request('home.php')
        _, _, page = pending.request(self.link(home, 'create.php'))
        status, _, done = pending.request('create.php?op=create', {**self.form(page, 'create.php?op=create'), 'name': 'AnonPending',
                                                                    'pass1': PASSWORD, 'pass2': PASSWORD, 'email': 'anonpending@example.org'})
        self.assertEqual(200, status, text(done)[:800])
        self.assertIn('Check your inbox for a link to confirm your address.', text(done))
        acctid = self.made_by_form('AnonPending')
        self.wait_for_mail(1)
        self.assertEqual([], self.files())
        hops = self.sign_in(pending, 'AnonPending')
        self.assertEqual(['login.php', 'account.php?op=resend'], [hop[0] for hop in hops])
        self.assertEqual(200, hops[-1][1])
        self.assertEqual([pending.cookies[SESSION]], self.files(), 'the resend grant keeps a session')
        status, _, again = pending.request('account.php?op=resend', self.form(hops[-1][3], 'account.php?op=resend'))
        self.assertEqual(200, status, text(again)[:800])
        self.assertIn('A new link is on its way to the address you signed up with.', text(again))
        self.wait_for_mail(2)
        token = LINK.search(self.mail.raw()[1]).group(1)
        mailbox = Browser(self.port)
        hops = self.follow(mailbox, 'account.php?op=open&t=' + token)
        self.assertEqual(['account.php?op=open&t=' + token, 'account.php?op=confirm'], [hop[0] for hop in hops])
        status, _, confirmed = mailbox.request('account.php?op=confirm', self.form(hops[-1][3], 'account.php?op=confirm'))
        self.assertEqual(200, status, text(confirmed)[:800])
        self.assertIn('is now verified for the account AnonPending', text(confirmed))
        hops = self.sign_in(pending, 'AnonPending')
        self.assertSignedIn(hops, acctid)

    def test_every_visitor_form_refuses_each_bad_token_and_changes_nothing(self):
        # Jim's test 6: every form a visitor who is not signed in can get, and its POST: with no cookie, no field, a cookie
        # and a field that do not match, a changed signature, an expired token, a token for a different form, or a token
        # signed with another install's secret, each answers the page's refusal as before (403, "Invalid form
        # submission.") and changes nothing: no row, no session file, no mail. Then the form's own token still works.
        self.on()
        player = self.account('AnonRefusals')
        # Sign-in (home.php), with sign-up's token as the other form's.
        browser = Browser(self.port)
        _, _, home = browser.request('home.php')
        _, _, create = browser.request('create.php')
        signin, signup = self.form(home, 'login.php'), self.form(create, 'create.php?op=create')
        status, headers, _ = self.assertRefusesEveryBadToken(browser, 'login.php', {**signin, 'name': 'AnonRefusals', 'password': PASSWORD}, 'sign-in',
                                                             signin['csrf_token'], signup['csrf_token'])
        self.assertEqual((303, 'village.php'), (status, headers['Location']))
        # Sign-up (create.php), with sign-in's token as the other form's.
        browser = Browser(self.port)
        _, _, home = browser.request('home.php')
        _, _, create = browser.request('create.php')
        signin, signup = self.form(home, 'login.php'), self.form(create, 'create.php?op=create')
        status, _, body = self.assertRefusesEveryBadToken(browser, 'create.php?op=create', {**signup, 'name': 'AnonRefusedSignUp', 'pass1': PASSWORD,
                                                          'pass2': PASSWORD, 'email': 'anonrefusedsignup@example.org'}, 'sign-up', signup['csrf_token'], signin['csrf_token'])
        # The good form signs the new account in (maintenance task 89, issue #105).
        self.assertEqual(303, status)
        self.made_by_form('AnonRefusedSignUp')
        # The sign-out form a visitor gets (login.php?op=logout), from a visitor who is not signed in.
        browser = Browser(self.port)
        _, _, home = browser.request('home.php')
        signin = self.form(home, 'login.php')
        _, _, logout = browser.request('login.php?op=logout')
        signout = self.form(logout, 'login.php?op=logout')
        status, headers, _ = self.assertRefusesEveryBadToken(browser, 'login.php?op=logout', signout, 'sign-out', signout['csrf_token'], signin['csrf_token'])
        self.assertEqual((303, 'index.php'), (status, headers['Location']))
        # The petition.
        _, _, page = browser.request('petition.php')
        petition = {**self.form(page, 'petition.php?op=submit'), 'charname': 'Anon Refused', 'email': 'anonrefused@example.org', 'description': 'Synthetic refused petition.'}
        status, _, body = self.assertRefusesEveryBadToken(browser, 'petition.php?op=submit', petition, 'petition', petition['csrf_token'], signin['csrf_token'])
        self.assertEqual(200, status)
        self.assertIn('Your petition has been sent to the server admin.', text(body))
        # Forgot-password. (The petition may have mailed its notice to the admin address.)
        self.mail.clear()
        _, _, page = browser.request('account.php?op=forgot')
        forgot = {**self.form(page, 'account.php?op=forgot'), 'who': 'AnonRefusals'}
        status, _, body = self.assertRefusesEveryBadToken(browser, 'account.php?op=forgot', forgot, 'forgot-password', forgot['csrf_token'], signin['csrf_token'])
        self.assertEqual(200, status)
        self.wait_for_mail(1)
        # Reset, behind the link's grant.
        hops = self.follow(browser, 'account.php?op=open&t=' + LINK.search(self.mail.raw()[0]).group(1))
        self.assertEqual('account.php?op=reset', hops[-1][0])
        reset = {**self.form(hops[-1][3], 'account.php?op=reset'), 'pass1': 'Synthetic refused reset password', 'pass2': 'Synthetic refused reset password'}
        _, _, home = browser.request('home.php')
        signin = self.form(home, 'login.php')
        status, _, body = self.assertRefusesEveryBadToken(browser, 'account.php?op=reset', reset, 'reset-password', reset['csrf_token'], signin['csrf_token'])
        self.assertEqual(200, status)
        self.assertIn('Your password was changed. Sign in with it now.', text(body))
        self.wait_for_mail(2)  # the link, then the notice that the password changed, sent once the page is complete
        # Resend and confirm: a sign-up that has not confirmed its address.
        self.mail.clear()
        self.settings({'requirevalidemail': '1'})
        browser = Browser(self.port)
        _, _, home = browser.request('home.php')
        _, _, create = browser.request('create.php')
        status, _, _ = browser.request('create.php?op=create', {**self.form(create, 'create.php?op=create'), 'name': 'AnonRefusedPending', 'pass1': PASSWORD,
                                                                 'pass2': PASSWORD, 'email': 'anonrefusedpending@example.org'})
        self.assertEqual(200, status)
        self.made_by_form('AnonRefusedPending')
        self.wait_for_mail(1)
        hops = self.sign_in(browser, 'AnonRefusedPending')
        self.assertEqual('account.php?op=resend', hops[-1][0])
        resend = self.form(hops[-1][3], 'account.php?op=resend')
        _, _, home = browser.request('home.php')
        signin = self.form(home, 'login.php')
        status, _, body = self.assertRefusesEveryBadToken(browser, 'account.php?op=resend', resend, 'resend-link', resend['csrf_token'], signin['csrf_token'])
        self.assertEqual(200, status)
        self.assertIn('A new link is on its way', text(body))
        self.wait_for_mail(2)
        hops = self.follow(browser, 'account.php?op=open&t=' + LINK.search(self.mail.raw()[1]).group(1))
        self.assertEqual('account.php?op=confirm', hops[-1][0])
        confirm = self.form(hops[-1][3], 'account.php?op=confirm')
        _, _, home = browser.request('home.php')
        signin = self.form(home, 'login.php')
        status, _, body = self.assertRefusesEveryBadToken(browser, 'account.php?op=confirm', confirm, 'confirm-link', confirm['csrf_token'], signin['csrf_token'])
        self.assertEqual(200, status)
        self.assertIn('is now verified for the account AnonRefusedPending', text(body))

    def test_a_signed_in_post_with_an_anonymous_token_is_refused(self):
        # Jim's test 7: an anonymous token never authorizes a signed-in action. The player got the sign-out form's
        # anonymous token before signing in; after it, that token, and tokens signed with the real secret for the
        # visit's cookie, are refused on the sign-out form, Preferences and the petition. The player stays signed in
        # and nothing changes; the session's own token still works.
        acctid = self.account('AnonTokenPlayer')
        browser = Browser(self.port)
        _, _, logout = browser.request('login.php?op=logout')
        early = self.form(logout, 'login.php?op=logout')['csrf_token']
        nonce = browser.cookies[FORM]
        self.assertTrue(early.startswith(nonce), 'the visitor\'s sign-out form carries an anonymous token')
        hops = self.sign_in(browser, 'AnonTokenPlayer')
        self.assertSignedIn(hops, acctid)
        session = browser.cookies[SESSION]
        _, _, prefs = browser.request(self.link(self.village(browser, hops[-1][3]), 'prefs.php'))
        fields = self.form(prefs, 'prefs.php?op=save')
        secret, later = self.secret(), int(time.time()) + 3600
        stored = lambda: self.query('SELECT prefs,emailaddress,loggedin FROM accounts WHERE acctid=?', [acctid])[0]  # noqa: E731
        before = stored()
        for action, data, token in [('login.php?op=logout', {}, early), ('login.php?op=logout', {}, signed(secret, 'sign-out', nonce, later)),
                                    ('prefs.php?op=save', fields, signed(secret, 'form', nonce, later)),
                                    ('petition.php?op=submit', {'charname': 'x', 'email': 'x@example.org', 'description': 'Synthetic signed-in petition.'},
                                     signed(secret, 'petition', nonce, later))]:
            with self.subTest(action=action, token=token[:8]):
                status, _, body = browser.request(action, {**data, 'csrf_token': token})
                self.assertEqual(403, status, text(body)[:500])
                self.assertEqual(before, stored())
                self.assertEqual([session], self.files())
                self.assertEqual(session, browser.cookies[SESSION])
        self.assertEqual([], self.query("SELECT petitionid FROM petitions WHERE petitionid>?", [self.first['petitions']]))
        # Still signed in: badnav.php shows the last page again. The sign-out form now carries the session's own token,
        # not one bound to the form cookie, and signs out; the file goes.
        hops = self.follow(browser, 'badnav.php')
        self.assertSignedIn(hops, acctid)
        _, _, logout = browser.request(self.link(self.village(browser, hops[-1][3]), 'login.php?op=logout'))
        own = self.form(logout, 'login.php?op=logout')
        self.assertFalse(own['csrf_token'].startswith(nonce), 'a signed-in form carries the session token')
        status, headers, _ = browser.request('login.php?op=logout', own)
        self.assertEqual((303, 'index.php'), (status, headers['Location']))
        self.assertEqual([], self.files())

    def test_two_tabs_home_then_create_both_forms_submit(self):
        # Jim's test 8: home.php in one tab, then create.php in another. The second page keeps the visit's form cookie,
        # so both forms submit: the sign-up, which signs the new account in (maintenance task 89, issue #105; no session
        # until then), and, in another visit's two tabs, the sign-in with a fixture account.
        def two_tabs():
            browser = Browser(self.port)
            _, _, home = browser.request('home.php')
            nonce = browser.cookies[FORM]
            _, _, create = browser.request('create.php')
            self.assertEqual(nonce, browser.cookies[FORM])
            self.assertEqual({nonce}, set(self.cookies_set(browser, FORM)), 'the second page sends the same nonce, if any')
            return browser, self.form(home, 'login.php'), self.form(create, 'create.php?op=create')
        browser, _, signup = two_tabs()
        self.assertEqual([], self.files())
        hops = self.follow(browser, 'create.php?op=create', {**signup, 'name': 'AnonTwoTabs', 'pass1': PASSWORD, 'pass2': PASSWORD,
                                                             'email': 'anontwotabs@example.org'})
        self.assertEqual((303, 'village.php'), (hops[0][1], hops[0][2]['Location']))
        acctid = self.made_by_form('AnonTwoTabs')
        self.assertSignedIn(hops, acctid)
        self.assertEqual([browser.cookies[SESSION]], self.files())
        first = browser.cookies[SESSION]
        player = self.account('AnonTwoTabsPlayer')
        other, signin, _ = two_tabs()
        hops = self.follow(other, 'login.php', {**signin, 'name': 'AnonTwoTabsPlayer', 'password': PASSWORD})
        self.assertSignedIn(hops, player)
        self.assertEqual(sorted([first, other.cookies[SESSION]]), self.files())
    def test_a_signed_in_players_play_is_unchanged(self):
        # Jim's test 9: navigation by the page's own links (and forced navigation for any other address), staff pages,
        # the time-out and the sign-out. A signed-in player has exactly one session file; the time-out and the sign-out
        # delete it, and the pages after them make none.
        acctid = self.account('AnonPlayer')
        player = Browser(self.port)
        hops = self.sign_in(player, 'AnonPlayer')
        self.assertSignedIn(hops, acctid)
        session = player.cookies[SESSION]
        hops = self.follow(player, self.link(self.village(player, hops[-1][3]), 'forest.php'))
        self.assertEqual(200, hops[-1][1])
        self.assertTrue(hops[-1][0].startswith('forest.php'), [hop[:2] for hop in hops])
        self.assertIn('The Forest', text(hops[-1][3]))
        hops = self.follow(player, 'graveyard.php')
        self.assertEqual('badnav.php', hops[-1][0], 'an address the page did not offer goes to badnav.php')
        self.assertSignedIn(hops, acctid)
        self.assertIn('The Forest', text(hops[-1][3]), 'badnav.php shows the last page again')
        self.assertEqual([session], self.files())
        # Staff pages: the grotto and Game Settings, by their links.
        staff_id = self.account('AnonStaff', superuser=self.staff_flags)
        staff = Browser(self.port)
        hops = self.sign_in(staff, 'AnonStaff')
        self.assertSignedIn(hops, staff_id)
        hops = self.follow(staff, self.link(self.village(staff, hops[-1][3]), 'staff/superuser.php'))
        self.assertEqual(200, hops[-1][1])
        hops = self.follow(staff, self.link(hops[-1][3], 'staff/configuration.php'))
        self.assertEqual(200, hops[-1][1])
        # Maintenance task 13: Game Settings is titled Settings, as its entry in the staff navigation.
        self.assertIn('<h1 class="rz-title">Settings</h1>', hops[-1][3])
        settings = hops[-1][3]
        self.assertEqual(sorted([session, staff.cookies[SESSION]]), self.files())
        # The time-out: the player's last page was an hour ago. The next page ends the session and sends the player to
        # home.php's time-out message, without a new session.
        self.query('UPDATE accounts SET laston=DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE acctid=?', [acctid])
        hops = self.follow(player, 'village.php')
        self.assertEqual((303, 'index.php?op=timeout'), (hops[0][1], hops[0][2]['Location']))
        self.assertTrue(hops[-1][0].startswith('home.php?op=timeout'), [hop[:2] for hop in hops])
        self.assertIn('Your session has timed out, you must log in again.', text(hops[-1][3]))
        self.assertNotIn(SESSION, player.cookies)
        self.assertEqual([staff.cookies[SESSION]], self.files())
        hops = self.follow(player, 'village.php')
        self.assertTrue(hops[-1][0].startswith('home.php'), [hop[:2] for hop in hops])
        self.assertEqual({'name', 'password', 'csrf_token'}, set(self.form(hops[-1][3], 'login.php')))
        self.assertEqual([staff.cookies[SESSION]], self.files())
        # The sign-out from Game Settings: back to the village by its link, "Quit to the fields", and the form. The file
        # is deleted, and the pages after it make none.
        hops = self.sign_out(staff, settings)
        self.assertEqual((303, 'index.php'), (hops[0][1], hops[0][2]['Location']))
        self.assertTrue(hops[-1][0].startswith('home.php'), [hop[:2] for hop in hops])
        self.assertNotIn(SESSION, staff.cookies)
        self.assertEqual([], self.files())
        self.assertEqual('0', str(self.query('SELECT loggedin FROM accounts WHERE acctid=?', [staff_id])[0]['loggedin']))

    def test_a_failed_sign_in_still_shows_its_message(self):
        # Jim's test 10: the sign-in page makes no session; a failed sign-in makes one, for its message, which home.php
        # shows once after the redirect.
        self.account('AnonWrongPassword')
        browser = Browser(self.port)
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        self.assertEqual([], self.files())
        hops = self.follow(browser, 'login.php', {**self.form(home, 'login.php'), 'name': 'AnonWrongPassword', 'password': 'Not the password at all'})
        self.assertEqual((303, 'index.php'), (hops[0][1], hops[0][2]['Location']))
        self.assertEqual([browser.cookies[SESSION]], self.files())
        self.assertTrue(hops[-1][0].startswith('home.php'))
        self.assertIn(INCORRECT, text(hops[-1][3]))
        status, _, again = browser.request('home.php')
        self.assertNotIn(INCORRECT, text(again))
        self.assertEqual([browser.cookies[SESSION]], self.files())

    def test_cron_leaves_no_session_file(self):
        # Jim's test 11: cron.php on the command line, with its own session folder. Another connection holds the
        # maintenance lock, so the command loads the game, finds maintenance running and runs nothing.
        folder = Path(self.work.name) / 'cron-sessions'
        folder.mkdir(exist_ok=True)
        holder = subprocess.Popen([self.php, '-r', PHP_STRICT + "chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php';"
                                   " require 'lib/maintenance.php'; require getenv('CONFIG'); db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME);"
                                   " echo db_query('SELECT GET_LOCK(?,0) AS a', true, [resurrection_maintenance_lock_name()])[0]['a'], \"\\n\"; fgets(STDIN);"],
                                  stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.config)))
        try:
            self.assertEqual('1', php_line(holder, 'The maintenance lock holder').strip())
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            result = subprocess.run([self.php, '-d', 'session.save_path=' + str(folder), '-d', 'sendmail_path=/bin/false', 'cron.php'], cwd=self.tree,
                                    env=environment, capture_output=True, text=True, timeout=60)
        finally:
            holder.stdin.close()
            holder.wait(timeout=10)
            holder.stdout.close()
        self.assertEqual(1, result.returncode, result.stdout + result.stderr)
        self.assertRegex(result.stderr, r'\AMaintenance refused or failed at cron\.php:\d+ \.\n\Z')
        last = json.loads(self.query("SELECT value FROM settings WHERE setting='maintenance_last_run'")[0]['value'])
        self.assertEqual(('cli', 'locked'), (last['path'], last['result']))
        self.assertEqual([], [path.name for path in folder.iterdir()])

    def test_the_secret_is_never_shown_logged_or_kept(self):
        # Jim's test 12: the anonymous form secret is in its settings row and nowhere else: not in Game Settings or any
        # page a visitor or the staff open, not in a cookie, the kept page, a session file, the database's logs or the
        # PHP error log. (A fresh install has it from the start; UpgradeTest and the release upgrade check cover the
        # upgrade from v1.0.0.)
        secret = self.secret()
        self.on()
        pages = []
        visitor = Browser(self.port)
        for path in ['home.php', 'create.php', 'petition.php', 'login.php?op=logout', 'account.php?op=forgot', 'about.php?op=setup']:
            status, headers, body = visitor.request(path)
            self.assertEqual(200, status, path)
            pages.append((path, str(headers), body))
        staff_id = self.account('AnonSecretStaff', superuser=self.staff_flags)
        staff = Browser(self.port)
        hops = self.sign_in(staff, 'AnonSecretStaff')
        self.assertSignedIn(hops, staff_id)
        pages += [(hop[0], str(hop[2]), hop[3]) for hop in hops]
        # The staff's way: the village, the grotto, Game Settings and its two other pages, the grotto again and the user
        # editor, each by the link the page before offers.
        for prefix, expected in [('village.php', 'village.php'), ('staff/superuser.php', 'staff/superuser.php'), ('staff/configuration.php', 'staff/configuration.php'),
                                 ('staff/configuration.php?op=webcron', 'staff/configuration.php?op=webcron'),
                                 ('staff/configuration.php?op=accountmail', 'staff/configuration.php?op=accountmail'), ('staff/superuser.php', 'staff/superuser.php'),
                                 ('staff/user.php', 'staff/user.php')]:
            hops = self.follow(staff, self.link(hops[-1][3], prefix))
            self.assertEqual(200, hops[-1][1], prefix)
            self.assertTrue(hops[-1][0].startswith(expected), [hop[:2] for hop in hops])
            pages += [(hop[0], str(hop[2]), hop[3]) for hop in hops]
            if prefix == 'staff/configuration.php':
                # Maintenance task 13: Game Settings is titled Settings, as its entry in the staff navigation.
                self.assertIn('<h1 class="rz-title">Settings</h1>', hops[-1][3])
        for path, headers, body in pages:
            self.assertNotIn(secret, headers + body, path)
        for _, name, value in visitor.set + staff.set:
            self.assertNotIn(secret, value, name)
        # Stored only in its settings row: every table and column of the database (the kept page, the game's logs,
        # the mail, the petitions) is searched.
        found = self.batch([("SELECT CONCAT(TABLE_NAME,'.',COLUMN_NAME) AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()"
                             " AND DATA_TYPE IN ('char','varchar','text','tinytext','mediumtext','longtext','blob','mediumblob','longblob')", [])])[0]
        statements = [('SELECT COUNT(*) AS n FROM `' + c['c'].split('.')[0] + '` WHERE INSTR(`' + c['c'].split('.')[1] + '`, ?) > 0', [secret]) for c in found]
        hits = [c['c'] for c, rows in zip(found, self.batch(statements)) if int(rows[0]['n'])]
        self.assertEqual(['settings.value'], hits)
        self.assertEqual(1, int(self.query('SELECT COUNT(*) AS n FROM settings WHERE INSTR(value, ?) > 0', [secret])[0]['n']))
        for path in list(self.sessions.iterdir()) + [self.error_log, self.server_out]:
            self.assertNotIn(secret, path.read_text(errors='replace'), path.name)


if __name__ == '__main__':
    unittest.main()
