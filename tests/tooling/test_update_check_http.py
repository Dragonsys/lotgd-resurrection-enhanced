"""The update check through daily maintenance and the staff's own pages (maintenance task 7). Daily maintenance
(cron.php, and webcron.php) asks a local HTTPS server (release_server.py) for the latest release, as it would ask
GitHub's API, and a staff member who can edit the game's settings signs in through the form and presses the links to
the Grotto and Game Settings: a newer release shows there, with its release page and the host guide's upgrade section
at its tag; players and other staff never see it. The same version, an older one and a pre-release show nothing; every
answer that cannot be trusted is a failed check, with its stage on Game Settings and no notice; nothing from an answer
reaches a page but the version and its canonical page; with the check off, daily maintenance makes no connection; and
no page makes one, even with a check due.

Nothing leaves the machine: the server listens on 127.0.0.1, with a CA and certificates made for the class
(tests/support/smtp_certificates.php), and the configuration file names it (UPDATE_CHECK_URL, UPDATE_CHECK_CAFILE). The
game runs on a symlinked copy of the tree with its own configuration file, on the installed test database the shard's
install left, where the check is off (FreshInstallTest turns it off so that no test's daily maintenance asks GitHub);
the class turns it on only while its configuration file names a local address, its own server or a local port that
refuses every connection, and puts back every setting and account field it changes.
"""
import hashlib
import html
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
from release_server import ReleaseTestServer, json_answer  # noqa: E402
from test_account_mail_http import ADMIN, ADMIN_PASSWORD, ATTRIBUTION, COPYRIGHT, CSP, ERROR, INLINE, Client, text  # noqa: E402

REPOSITORY = 'jimlunsford/legend-of-the-green-dragon-resurrection'
PAGE = 'https://github.com/' + REPOSITORY + '/releases/tag/'
PATH = '/repos/' + REPOSITORY + '/releases/latest'
GUIDE = 'https://github.com/' + REPOSITORY + '/blob/v{0}/docs/HOST-GUIDE.md#9-upgrade'
VERSION = re.search(r"const string CURRENT = '([^']+)';", (ROOT / 'src/Version.php').read_text()).group(1)
PASSWORD = 'Synthetic update check password'
CSRF = re.compile(r'name=[\'"]csrf_token[\'"] value=[\'"]([a-f0-9]{64})')
NOTICE = re.compile(r'<div class="rz-update-notice" role="status">.*?</div>', re.S)
STATUS = re.compile(r'<section class="rz-update" aria-labelledby="rz-update-title">.*?</section>', re.S)
LOG_LINE = re.compile(r'\A\[[^\]]+\] (.*)\Z')
# Markup in every field of an answer the game does not read; none of it, escaped or not, may reach a page.
MARK = 'rzmark'
MARKUP = '<script>alert("' + MARK + '")</script><img src=x onerror=alert(1)><b>' + MARK + '</b>'
SETTINGS = ('update_check', 'update_check_last', 'maintenance_day', 'maintenance_last_run', 'webcron_enabled', 'webcron_secret_hash',
            'webcron_secret_made', 'webcron_last_attempt')
STAFF = 16  # SU_EDIT_COMMENTS: the Grotto, but not Game Settings
# The kept navigation of a player who last pressed the village's link: the sign-in's own redirect to the village is one.
VILLAGE_NAV = 'a:1:{s:11:"village.php";b:1;}'
# Maintenance task 13: Game Settings is the Settings page, its staff navigation entry.
OFF_NOTICE = ('The update check is off: this server does not ask for new releases. The Settings page can turn it on (Check for new '
              'releases once a day, under Server and mail).')


def said(body):
    """A page's text as a reader sees it: text() less the space it leaves before punctuation after a tag."""
    return re.sub(r'\s+([.,;:])', r'\1', text(body)).strip()


def release(tag, **fields):
    """GitHub's answer for a release named `tag`, with markup in every field the game does not read."""
    return {'url': 'https://api.github.com/repos/' + REPOSITORY + '/releases/1', 'html_url': PAGE + tag, 'id': 1, 'tag_name': tag,
            'target_commitish': MARKUP, 'name': MARKUP, 'draft': False, 'prerelease': False, 'created_at': MARKUP, 'published_at': MARKUP,
            'author': {'login': MARKUP, 'html_url': 'https://evil.example/' + MARK}, 'body': MARKUP,
            'assets': [{'name': MARKUP, 'browser_download_url': 'https://evil.example/' + MARK + '.zip'}], **fields}


class Recording(Client):
    """A browser that keeps every page it was given, for the search for the answer's markup."""
    pages = []

    def request(self, path, data=None, headers=None):
        answer = super().request(path, data, headers)
        Recording.pages.append((path, answer[2]))
        return answer


class UpdateCheckHttpTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-update-check-')
        work = Path(cls.work.name)
        cls.certs = work / 'certs'
        cls.certs.mkdir()
        made = subprocess.run([cls.php, str(ROOT / 'tests/support/smtp_certificates.php'), str(cls.certs)], capture_output=True, text=True, timeout=60)
        if made.returncode != 0 or made.stdout.strip() != 'ok':
            raise RuntimeError('The test certificates were not made: ' + made.stdout + made.stderr)
        cls.database = {'DB_HOST': host, 'DB_USER': os.environ['RESURRECTION_TEST_DB_USER'], 'DB_PASS': os.environ['RESURRECTION_TEST_DB_PASSWORD'],
                        'DB_NAME': 'resurrection_test', 'DB_PREFIX': '', 'DB_USEDATACACHE': 0, 'DB_DATACACHEPATH': ''}
        cls.config = work / 'dbconnect.php'
        # A local port that is bound and never listens, so it refuses every connection: the configuration file names
        # it whenever a test names no server of its own, and a check that ran by mistake could never ask GitHub.
        cls.refusing = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        cls.refusing.bind(('127.0.0.1', 0))
        cls.write_config()
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'opcache.enable=0', *cls.mail.args()]
        cls.environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
        cls.servers = []
        cls.server, cls.port = start_php_server(cls.arguments, cls.tree, cls.tree, cls.environment, work / 'server.out')
        cls.servers.append(cls.server)
        if [row['value'] for row in cls.query("SELECT value FROM settings WHERE setting='update_check'")] != ['0']:
            raise RuntimeError('Fixture invalid: the update check is not off (FreshInstallTest turns it off for the suite)')
        cls.saved_settings = {row['setting']: row['value'] for row in cls.query(
            'SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))}
        cls.admin = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [ADMIN])[0]['acctid'])
        cls.first_log = int(cls.query('SELECT COALESCE(MAX(logid),0) AS n FROM gamelog')[0]['n'])
        cls.admin_fields = ('superuser', 'restorepage', 'allowednavs', 'alive', 'hitpoints', 'race', 'specialty', 'location', 'lasthit', 'laston')
        cls.saved_admin = cls.query('SELECT ' + ','.join(cls.admin_fields) + ' FROM accounts WHERE acctid=?', [cls.admin])[0]
        # The kept page goes back with the navigation it belongs to: an earlier test in a shard may leave either.
        cls.saved_output = cls.query('SELECT output FROM accounts_output WHERE acctid=?', [cls.admin])
        # The administrator as a staff member who plays: alive, seen today, in the village (setUp()).
        cls.query("UPDATE accounts SET alive=1,hitpoints=GREATEST(hitpoints,10),race=IF(race='','Human',race),"
                  "specialty=IF(specialty='','DA',specialty),location='Degolburg',lasthit=UTC_TIMESTAMP(),laston=UTC_TIMESTAMP() WHERE acctid=?", [cls.admin])
        cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
        cls.made = []
        cls.player = cls.account('UpdateCheckPlayer', 0)
        cls.staff = cls.account('UpdateCheckStaff', STAFF)

    @classmethod
    def tearDownClass(cls):
        try:
            for name in SETTINGS:
                cls.query('DELETE FROM settings WHERE setting=?', [name])
                if name in cls.saved_settings:
                    cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, cls.saved_settings[name]])
            saved = cls.saved_admin
            cls.query('UPDATE accounts SET ' + ','.join(f'{field}=?' for field in cls.admin_fields) + ' WHERE acctid=?',
                      [saved[field] for field in cls.admin_fields] + [cls.admin])
            cls.query('DELETE FROM accounts_output WHERE acctid=?', [cls.admin])
            for row in cls.saved_output:
                cls.query('INSERT INTO accounts_output (acctid,output) VALUES (?,?)', [cls.admin, row['output']])
            for acctid in cls.made:
                cls.query('DELETE FROM accounts_output WHERE acctid=?', [acctid])
                cls.query('DELETE FROM accounts WHERE acctid=?', [acctid])
            cls.query("DELETE FROM gamelog WHERE logid>? AND category='settings'", [cls.first_log])
        finally:
            for server in cls.servers:
                server.terminate()
                server.wait(timeout=10)
            cls.refusing.close()
            cls.mail.cleanup()
            cls.work.cleanup()

    def setUp(self):
        self.added = []
        self.changed = {}
        # The check on, with no record of one, and the configuration file naming the refusing port: each test names its
        # own server.
        self.setting('update_check', '1')
        self.setting('update_check_last', None)
        self.write_config()
        # Every sign-in starts in the village, whatever page an earlier test (in this class or before it in a shard) left
        # each account on: the sign-in's redirect to the village is then a link the account may follow.
        self.query('UPDATE accounts SET restorepage=?,allowednavs=? WHERE acctid IN (?,?,?)', ['village.php', VILLAGE_NAV, self.admin, self.player, self.staff])
        self.mark = len(self.error_log.read_text(errors='replace'))
        Recording.pages = []

    def tearDown(self):
        for name in self.added:
            self.query('DELETE FROM settings WHERE setting=?', [name])
        for name, value in self.changed.items():
            self.setting(name, value)
        # The suite's own value: off, so that no later test's daily maintenance asks GitHub.
        self.setting('update_check', '0')
        self.setting('update_check_last', None)
        self.write_config()

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def write_config(cls, **update):
        """The configuration file: the database values, then the update check values given (none: the refusing port, never
        GitHub's API)."""
        def literal(value):
            if isinstance(value, int):
                return str(value)
            return "'" + str(value).replace('\\', '\\\\').replace("'", "\\'") + "'"
        update = update or {'UPDATE_CHECK_URL': f'https://127.0.0.1:{cls.refusing.getsockname()[1]}{PATH}'}
        lines = ['<?php'] + [f'${name} = {literal(value)};' for name, value in {**cls.database, **update}.items()]
        temporary = cls.config.with_name('dbconnect.php.new')
        temporary.write_text('\n'.join(lines) + '\n')
        os.replace(temporary, cls.config)

    def point_at(self, server, scheme='https'):
        """The configuration file names `server` (its port on localhost) and the test CA."""
        self.write_config(UPDATE_CHECK_URL=f'{scheme}://localhost:{server.port}{PATH}', UPDATE_CHECK_CAFILE=str(self.certs / 'ca.pem'))

    def release_server(self, certificate='localhost', mode='answer'):
        return ReleaseTestServer(mode, self.certs / (certificate + '.pem'), self.certs / (certificate + '.key'))

    @classmethod
    def query(cls, sql, parameters=()):
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME);"
                " $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);"
                " $rows=db_query($input[0],true,$input[1]); echo json_encode(is_array($rows)?$rows:[],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);")
        result = subprocess.run([cls.php, '-r', code], input=json.dumps([sql, list(parameters)]), capture_output=True, text=True,
                                timeout=60, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
        if result.returncode != 0:
            raise AssertionError('Fixture query failed: ' + result.stderr[-1000:] + result.stdout[-1000:])
        return json.loads(result.stdout)

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', code], capture_output=True, text=True, timeout=60)
        if result.returncode != 0:
            raise AssertionError(result.stderr)
        return result.stdout

    @classmethod
    def account(cls, login, superuser):
        """A new account with PASSWORD, in the village and seen today; removed in tearDownClass()."""
        values = {'login': login, 'name': 'Farmboy ' + login, 'password': cls.hash, 'superuser': superuser, 'locked': 0,
                  'emailaddress': login.lower() + '@example.org', 'emailverified': login.lower() + '@example.org', 'emailvalidation': '',
                  'regdate': '2026-12-01 00:00:00', 'restorepage': 'village.php', 'race': 'Human', 'specialty': 'DA', 'location': 'Degolburg',
                  'alive': 1, 'hitpoints': 10, 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:0:{}', 'specialmisc': '',
                  'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': ''}
        cls.query('INSERT INTO accounts (' + ','.join('`' + k + '`' for k in values) + ',laston,lasthit) VALUES ('
                  + ','.join('?' * len(values)) + ',UTC_TIMESTAMP(),UTC_TIMESTAMP())', list(values.values()))
        acctid = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        cls.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        cls.made.append(acctid)
        return acctid

    def setting(self, name, value):
        self.query('DELETE FROM settings WHERE setting=?', [name])
        if value is not None:
            self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)])

    def stored(self):
        """The last check as the game stored it (update_check_last), or None."""
        rows = self.query("SELECT value FROM settings WHERE setting='update_check_last'")
        return json.loads(rows[0]['value']) if rows else None

    def cron(self, tree=None):
        """Daily maintenance from the command line, as a host's scheduler runs it (cron.php): (result, seconds)."""
        started = time.monotonic()
        done = subprocess.run([*self.arguments, 'cron.php'], cwd=tree or self.tree, capture_output=True, text=True, timeout=120,
                              env=dict(self.environment, LOGD_DBCONNECT=str(self.config)))
        took = time.monotonic() - started
        self.assertEqual((0, ''), (done.returncode, done.stderr), done.stdout[-2000:])
        result = json.loads(done.stdout)
        self.assertIn(result['maintenance'], ('complete', 'already-complete'))
        return result, took

    def webcron(self):
        """Daily maintenance from the web (webcron.php), on a new game day, as a host's scheduler fetches it."""
        secret = 'Synthetic-update-check-webcron-secret-0123456789ab'
        for name, value in (('webcron_enabled', '1'), ('webcron_secret_hash', hashlib.sha256(secret.encode()).hexdigest()),
                            ('webcron_secret_made', '2026-12-01 00:00:00'), ('webcron_last_attempt', '0000000001'), ('maintenance_day', '')):
            self.setting(name, value)
        status, _, body = Client(self.port).request('webcron.php', headers={'X-Resurrection-Maintenance-Key': secret})
        self.assertEqual((200, 'OK\n'), (status, body))
        self.assertEqual('web', json.loads(self.query("SELECT value FROM settings WHERE setting='maintenance_last_run'")[0]['value'])['path'])

    def logged(self):
        """The PHP error log's lines since the test (or the last call) began, without their time."""
        content = self.error_log.read_text(errors='replace')
        lines = [LOG_LINE.match(line).group(1) if LOG_LINE.match(line) else line for line in content[self.mark:].splitlines() if line.strip()]
        self.mark = len(content)
        return lines

    def sign_in(self, login, password, port=None):
        """A browser signed in through the form and led to the village, as the game leads a player there: (client, page)."""
        client = Recording(port or self.port)
        _, _, home = client.request('home.php')
        status, headers, _ = client.request('login.php', {'csrf_token': CSRF.search(home).group(1), 'name': login, 'password': password})
        self.assertEqual(303, status)
        location = headers['Location']
        for _ in range(8):
            status, headers, body = client.request(location)
            if status not in (302, 303):
                break
            location = headers['Location']
        self.assertPage(status, headers, body)
        # A new day's page first, if one is due: its own link back to the village.
        for _ in range(3):
            if re.search(r'href="forest\.php', body):
                return client, body
            body = self.click(client, body, 'village.php')[2]
        self.fail('the sign-in did not lead to the village')

    def click(self, client, body, page):
        """Press the page's link to `page` (a navigation link carries the game's counter): (status, headers, body)."""
        for href in re.findall(r'<a [^>]*href="([^"]+)"', body):
            href = html.unescape(href)
            if href == page or href.startswith(page + '?'):
                status, headers, answer = client.request(href)
                self.assertPage(status, headers, answer)
                return status, headers, answer
        self.fail(f'no link to {page} on the page: ' + ', '.join(sorted(set(re.findall(r'href="([a-z]+\.php)', body)))))

    def grotto_and_settings(self, port=None):
        """The administrator's own path: sign in, the village, the Grotto, Game Settings: (client, grotto, settings)."""
        admin, village = self.sign_in(ADMIN, ADMIN_PASSWORD, port)
        self.assertNotIn('rz-update-notice', village)
        _, _, grotto = self.click(admin, village, 'superuser.php')
        _, _, settings = self.click(admin, grotto, 'configuration.php')
        return admin, grotto, settings

    def notice(self, body):
        """The notice's text and links, or None."""
        found = NOTICE.findall(body)
        self.assertLessEqual(len(found), 1)
        return (said(found[0]), [html.unescape(link) for link in re.findall(r'href="([^"]+)"', found[0])]) if found else None

    def status(self, body):
        """Game Settings' Updates section, as text {term: description}, and the notice in it."""
        section = STATUS.search(body)
        self.assertIsNotNone(section, 'no Updates section on Game Settings')
        terms = dict((said(term), said(value)) for term, value in re.findall(r'<dt>(.*?)</dt><dd>(.*?)</dd>', section.group(0), re.S))
        # Above the game's own settings, and the setting itself below, under Server and mail.
        self.assertLess(section.start(), body.index('<form method="POST" action="configuration.php?op=save">'))
        return terms, self.notice(section.group(0))

    def save_settings(self, admin, settings, **changes):
        """Game Settings' own form, saved as the browser sends it, with `changes`: the page after."""
        form = re.search(r'<form method="POST" action="configuration\.php\?op=save">(.*?)</form>', settings, re.S).group(1)
        data = dict(re.findall(r'<input type="hidden" name="([a-z_]+)" value="([^"]*)"', form))
        for name, value in re.findall(r'<input name="([^"]+)" value="([^"]*)"', form):
            data[name] = html.unescape(value)
        for name, value in re.findall(r'<textarea name="([^"]+)"[^>]*>(.*?)</textarea>', form, re.S):
            # As a browser reads it: a new line just after the start tag is not part of the value.
            data[name] = html.unescape(value[1:] if value.startswith('\n') else value)
        for select in re.finditer(r'<select name="([^"]+)"[^>]*>(.*?)</select>', form, re.S):
            chosen = re.search(r'<option value="([^"]*)" selected>', select.group(2)) or re.search(r'<option value="([^"]*)"', select.group(2))
            data[select.group(1)] = html.unescape(chosen.group(1))
        self.assertIn('update_check', data)
        data.update(changes)
        status, headers, page = admin.request('configuration.php?op=save', data)
        self.assertPage(status, headers, page)
        return page

    def assertPage(self, status, headers, body, expected=200):
        """A game page: the status, the enforced policy, no inline script or style, no PHP error, the credits."""
        self.assertEqual(expected, status, text(body)[:1500])
        self.assertEqual(CSP, headers['Content-Security-Policy'])
        self.assertNotRegex(body, ERROR)
        self.assertIsNone(INLINE.search(body), INLINE.search(body) and body[INLINE.search(body).start() - 200:][:400])
        self.assertEqual(1, body.count(COPYRIGHT))
        self.assertEqual(1, body.count(ATTRIBUTION))

    def assertNoMarkup(self):
        """Nothing of an answer's other fields reached any page this test was given, escaped or not."""
        self.assertGreater(len(Recording.pages), 3)
        for path, body in Recording.pages:
            self.assertNotIn(MARK, body, path)
            self.assertNotIn('evil.example', body, path)

    def assertNoNoticeForOthers(self):
        """A player's pages and another staff member's Grotto show no notice and no status."""
        for acctid, login in ((self.player, 'UpdateCheckPlayer'), (self.staff, 'UpdateCheckStaff')):
            client, village = self.sign_in(login, PASSWORD)
            news = self.click(client, village, 'news.php')[2]
            pages = [village, news]
            if acctid == self.staff:
                _, _, grotto = self.click(client, self.click(client, news, 'village.php')[2], 'superuser.php')
                # Maintenance task 13: the Grotto is Staff home, titled as its staff navigation entry.
                self.assertIn('<h1 class="rz-title">Staff home</h1>', grotto)
                self.assertNotRegex(grotto, r'href="configuration\.php')
                pages.append(grotto)
            for body in pages:
                self.assertNotIn('rz-update', body, login)
                self.assertNotIn('is available', said(body), login)

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_a_newer_release_shows_in_the_grotto_and_game_settings_after_daily_maintenance(self):
        with self.release_server() as server:
            server.release = release('v9.9.9')
            self.point_at(server)
            # Daily maintenance from the command line: one connection, one request with Resurrection's name and version
            # and nothing else about the install, and the answer stored.
            self.cron()
            self.assertEqual(1, server.connections)
            self.assertEqual([[f'GET {PATH} HTTP/1.1', f'Host: localhost:{server.port}', f'User-Agent: Resurrection/{VERSION}',
                               'Accept: application/vnd.github+json', 'Accept-Encoding: identity', 'Connection: close']], server.requests)
            stored = self.stored()
            self.assertEqual({'result': 'ok', 'stage': None, 'reason': None, 'latest': '9.9.9', 'url': PAGE + 'v9.9.9'},
                             {k: v for k, v in stored.items() if k != 'time'})
            self.assertLess(abs(time.mktime(time.strptime(stored['time'], '%Y-%m-%d %H:%M:%S')) - time.mktime(time.gmtime())), 120)
            # At most once a day: maintenance again the same day asks nothing.
            self.cron()
            self.assertEqual(1, server.connections)
            # From the web too (webcron.php), on a new game day, once the last check is a day old.
            self.setting('update_check_last', json.dumps({**stored, 'time': time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time() - 86400))}))
            self.webcron()
            self.assertEqual(2, server.connections)
            self.assertEqual(server.requests[0], server.requests[1])
            self.assertEqual('ok', self.stored()['result'])
            self.assertEqual([], self.logged())
        # The staff member's own path: the notice at the top of the Grotto, with its two links.
        expected = (f'Resurrection 9.9.9 is available. This server runs {VERSION}. Release notes for 9.9.9 · How to upgrade (the host guide, '
                    'section 9, at 9.9.9)', [PAGE + 'v9.9.9', GUIDE.format('9.9.9')])
        admin, grotto, settings = self.grotto_and_settings()
        self.assertEqual(expected, self.notice(grotto))
        self.assertRegex(grotto, r'(?s)<div class="rz-card rz-content">\s*(?:<!--.*?-->\s*)?<div class="rz-update-notice" role="status">')
        # And in Game Settings, with the check's status and the setting.
        terms, notice = self.status(settings)
        self.assertEqual(expected, notice)
        self.assertEqual(f"On. Daily maintenance asks for the latest release at most once a day, sending only this game's version "
                         f"(Resurrection/{VERSION}). Nothing is ever downloaded or installed.", terms['Check for updates'])
        self.assertEqual(f'https://localhost:{server.port}{PATH} (named in the configuration file)', terms['Asks'])
        self.assertRegex(terms['Last check'], r'\A\d{4}-\d\d-\d\d \d\d:\d\d:\d\d UTC: the latest release is 9\.9\.9, newer than this server\.\Z')
        self.assertEqual(VERSION, terms['This server runs'])
        self.assertRegex(settings, r'<select name="update_check"[^>]*>\s*<option value="0">No</option>\s*<option value="1" selected>Yes</option>\s*</select>')
        # Players never see it, nor staff who cannot edit the game's settings; nothing else of the answer reached a page.
        self.assertNoNoticeForOthers()
        self.assertNoMarkup()

    def test_the_same_release_an_older_one_or_a_pre_release_shows_no_notice(self):
        with self.release_server() as server:
            self.point_at(server)
            # An older release than this server's: up to date.
            server.release = release('v1.0.0')
            self.cron()
            self.assertEqual(('ok', '1.0.0'), (self.stored()['result'], self.stored()['latest']))
            _, grotto, settings = self.grotto_and_settings()
            self.assertIsNone(self.notice(grotto))
            terms, notice = self.status(settings)
            self.assertIsNone(notice)
            self.assertRegex(terms['Last check'], r'UTC: the latest release is 1\.0\.0\. This server is up to date\.\Z')
            # A pre-release, by its tag or by GitHub's flag: a failed check at the version stage, and still no notice.
            for answer, reason in ((release('v9.9.9-rc.1'), "the release's tag is not vMAJOR.MINOR.PATCH"),
                                   (release('v9.9.9', prerelease=True), 'the release is a draft or a pre-release')):
                self.setting('update_check_last', None)
                server.release = answer
                self.cron()
                self.assertEqual(('failed', 'version', reason, None), tuple(self.stored()[k] for k in ('result', 'stage', 'reason', 'latest')))
                self.assertEqual([f'Resurrection: the update check failed at the version stage: {reason}.'], self.logged())
                _, grotto, settings = self.grotto_and_settings()
                self.assertIsNone(self.notice(grotto))
                terms, notice = self.status(settings)
                self.assertIsNone(notice)
                self.assertRegex(terms['Last check'], r'UTC: failed at the version stage: ' + re.escape(reason) + r'\.\Z')
            # The same release as this server runs: a copy of the game that runs 7.7.7 asks, and is told 7.7.7.
            copy = Path(self.work.name) / 'release-tree'
            shutil.copytree(ROOT, copy, symlinks=True, ignore=shutil.ignore_patterns('.git', 'vendor', 'tests', 'docs', 'lab', '__pycache__', '.phpunit.cache',
                                                                                     '.phpstan-cache', 'dbconnect.php', 'resurrection-setup*.php'))
            source = (copy / 'src/Version.php').read_text()
            (copy / 'src/Version.php').write_text(source.replace(f"const string CURRENT = '{VERSION}';", "const string CURRENT = '7.7.7';"))
            os.symlink(self.config, copy / 'dbconnect.php')
            served, port = start_php_server(self.arguments, copy, copy, self.environment, Path(self.work.name) / 'release-server.out')
            self.servers.append(served)
            self.setting('update_check_last', None)
            server.release = release('v7.7.7')
            self.cron(copy)
            self.assertEqual('User-Agent: Resurrection/7.7.7', server.requests[-1][2])
            self.assertEqual(('ok', '7.7.7'), (self.stored()['result'], self.stored()['latest']))
            _, grotto, settings = self.grotto_and_settings(port)
            self.assertIsNone(self.notice(grotto))
            terms, notice = self.status(settings)
            self.assertIsNone(notice)
            self.assertRegex(terms['Last check'], r'UTC: the latest release is 7\.7\.7\. This server is up to date\.\Z')
            self.assertEqual('7.7.7', terms['This server runs'])
            # The same record, read by this server, which runs an older version: the notice.
            _, grotto, _ = self.grotto_and_settings()
            self.assertEqual(f'Resurrection 7.7.7 is available. This server runs {VERSION}.', self.notice(grotto)[0].split(' Release notes')[0])
            self.assertEqual(4, server.connections)
        self.assertNoMarkup()

    def test_an_answer_that_cannot_be_trusted_is_a_failed_check_with_its_stage(self):
        oversized = release('v9.9.9', body='x' * 70000)
        cases = [
            ('not JSON', 'localhost', 'answer', {'answer': json_answer(b'{"tag_name": "v9.9.9", "html_url": "' + (PAGE + 'v9.9.9').encode() + b'",')},
             'response', 'the response is not valid JSON'),
            ('markup in the tag', 'localhost', 'answer', {'release': release('v1.2.3<script>alert("' + MARK + '")</script>')},
             'version', "the release's tag is not vMAJOR.MINOR.PATCH"),
            ('a release page on another host', 'localhost', 'answer', {'release': release('v9.9.9', html_url='https://evil.example/' + REPOSITORY + '/releases/tag/v9.9.9')},
             'version', "the release page is not on this project's GitHub releases"),
            ('an oversized answer', 'localhost', 'answer', {'release': oversized}, 'response', 'the response is larger than 64 KB'),
            ('a server that never answers', 'localhost', 'silent', {}, 'tls', 'the TLS handshake did not finish in time'),
            ('an untrusted certificate', 'untrusted', 'answer', {'release': release('v9.9.9')}, 'tls', 'the certificate is not trusted'),
            ('a certificate for another name', 'wrongname', 'answer', {'release': release('v9.9.9')}, 'tls', 'the certificate does not name the host'),
        ]
        labels = {'connect': 'connect', 'tls': 'TLS', 'response': 'response', 'version': 'version', 'config': 'configuration'}
        self.assertGreater(len(json.dumps(oversized)), 65536)
        for name, certificate, mode, answer, stage, reason in cases:
            with self.subTest(name), self.release_server(certificate, mode) as server:
                for key, value in answer.items():
                    setattr(server, key, value)
                self.setting('update_check_last', None)
                self.point_at(server)
                _, took = self.cron()
                self.assertEqual(1, server.connections)
                self.assertEqual(('failed', stage, reason, None, None), tuple(self.stored()[k] for k in ('result', 'stage', 'reason', 'latest', 'url')))
                self.assertEqual([f'Resurrection: the update check failed at the {labels[stage]} stage: {reason}.'], self.logged())
                if mode == 'silent':
                    # It gave up within its time: the server held the connection for the check's ten seconds, no longer.
                    self.assertTrue(9.0 <= server.durations[0] <= 11.5, server.durations)
                    self.assertLess(took, 30)
                _, grotto, settings = self.grotto_and_settings()
                self.assertIsNone(self.notice(grotto))
                terms, notice = self.status(settings)
                self.assertIsNone(notice)
                self.assertRegex(terms['Last check'], r'\A\d{4}-\d\d-\d\d \d\d:\d\d:\d\d UTC: failed at the ' + labels[stage] + ' stage: ' + re.escape(reason) + r'\.\Z')
                self.assertNotIn('Newest release seen', terms)
        # Nothing listens on the port (the class's refusing port): the connect stage. A plain HTTP endpoint: refused
        # before anything connects.
        self.setting('update_check_last', None)
        self.write_config()
        self.cron()
        self.assertEqual(('failed', 'connect', 'the connection was refused or the host was not found'),
                         tuple(self.stored()[k] for k in ('result', 'stage', 'reason')))
        with self.release_server() as server:
            server.release = release('v9.9.9')
            self.setting('update_check_last', None)
            self.point_at(server, 'http')
            self.cron()
            self.assertEqual(0, server.connections)
            refusal = 'UPDATE_CHECK_URL must be https://HOST/repos/OWNER/REPO/releases/latest, with no user, query or fragment'
            self.assertEqual(('failed', 'config', refusal), tuple(self.stored()[k] for k in ('result', 'stage', 'reason')))
            _, grotto, settings = self.grotto_and_settings()
            self.assertIsNone(self.notice(grotto))
            terms, _ = self.status(settings)
            self.assertEqual(f"nothing: the configuration file's update check settings cannot be used ({refusal})", terms['Asks'])
            self.assertRegex(terms['Last check'], r'UTC: failed at the configuration stage: ' + re.escape(refusal) + r'\.\Z')
        self.logged()
        self.assertNoMarkup()

    def test_markup_in_any_field_of_the_answer_never_reaches_a_page(self):
        with self.release_server() as server:
            self.point_at(server)
            # A release whose every field but its tag and page holds markup: the notice shows the version and the page.
            server.release = release('v9.9.9')
            self.assertEqual(MARKUP, server.release['body'])
            self.cron()
            stored = self.stored()
            self.assertEqual(['latest', 'reason', 'result', 'stage', 'time', 'url'], sorted(stored))
            self.assertNotIn(MARK, json.dumps(stored))
            _, grotto, settings = self.grotto_and_settings()
            self.assertEqual('Resurrection 9.9.9 is available.', self.notice(grotto)[0].split(' This server')[0])
            # Markup in the tag or the page itself: a failed check, with the fixed reason and nothing of the answer.
            for answer in (release('v9.9.9"><script>alert("' + MARK + '")</script>'),
                           release('v9.9.9', html_url=PAGE + 'v9.9.9"><script>alert("' + MARK + '")</script>'),
                           release('v9.9.9', html_url='javascript:alert("' + MARK + '")//' + PAGE + 'v9.9.9')):
                self.setting('update_check_last', None)
                server.release = answer
                self.cron()
                self.assertEqual(('failed', 'version'), (self.stored()['result'], self.stored()['stage']))
                self.assertNotIn(MARK, json.dumps(self.stored()))
                _, grotto, settings = self.grotto_and_settings()
                self.assertIsNone(self.notice(grotto))
                self.assertRegex(self.status(settings)[0]['Last check'], r'UTC: failed at the version stage: ')
            self.logged()
        self.assertNoMarkup()

    def test_with_the_check_off_daily_maintenance_makes_no_connection(self):
        with self.release_server() as server:
            server.release = release('v9.9.9')
            self.point_at(server)
            # The administrator turns the check off in Game Settings (Check for new releases once a day, under Server and mail).
            admin, grotto, settings = self.grotto_and_settings()
            before = {row['setting']: row['value'] for row in self.query('SELECT setting,value FROM settings')}
            page = self.save_settings(admin, settings, update_check='0')
            after = {row['setting']: row['value'] for row in self.query('SELECT setting,value FROM settings')}
            self.assertEqual(('1', '0'), (before['update_check'], after['update_check']))
            # The form stores every value it shows, so it may also store a default for a setting with no row, or write a
            # stored '' as '0'; tearDown() puts those back as they were.
            self.added = sorted(after.keys() - before.keys())
            self.changed = {k: before[k] for k in before if k != 'update_check' and before[k] != after.get(k)}
            self.assertEqual('Off. The game makes no connection to check for updates.', self.status(page)[0]['Check for updates'])
            # Daily maintenance, from the command line and from the web: no connection at all.
            self.cron()
            self.webcron()
            self.assertEqual(0, server.connections)
            self.assertIsNone(self.stored())
            # The notice and the status say the check is off.
            _, grotto, settings = self.grotto_and_settings()
            self.assertEqual((OFF_NOTICE, []), self.notice(grotto))
            terms, notice = self.status(settings)
            self.assertEqual((OFF_NOTICE, []), notice)
            self.assertEqual({'Check for updates': 'Off. The game makes no connection to check for updates.', 'Last check': 'none yet',
                              'This server runs': VERSION}, terms)
            self.assertRegex(settings, r'<select name="update_check"[^>]*>\s*<option value="0" selected>No</option>\s*<option value="1">Yes</option>\s*</select>')
            self.assertNoNoticeForOthers()
            # Turned on again from the same form, the next daily maintenance asks.
            admin, _, settings = self.grotto_and_settings()
            self.save_settings(admin, settings, update_check='1')
            self.cron()
            self.assertEqual(1, server.connections)
            self.assertEqual('ok', self.stored()['result'])
            self.assertEqual([], self.logged())

    def test_a_page_never_checks_even_with_a_check_due(self):
        with self.release_server() as server:
            server.release = release('v9.9.9')
            self.point_at(server)
            # The last check two days ago: one is due. Every page the staff and the players open asks nothing.
            stale = json.dumps({'time': time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time() - 2 * 86400)), 'result': 'ok', 'stage': None,
                                'reason': None, 'latest': '1.0.0', 'url': PAGE + 'v1.0.0'})
            self.setting('update_check_last', stale)
            admin, grotto, settings = self.grotto_and_settings()
            _, _, grotto = self.click(admin, settings, 'superuser.php')
            self.assertIsNone(self.notice(grotto))
            self.assertNoNoticeForOthers()
            self.assertEqual(0, server.connections)
            self.assertEqual([{'value': stale}], self.query("SELECT value FROM settings WHERE setting='update_check_last'"))
            # Daily maintenance is what asks.
            self.cron()
            self.assertEqual(1, server.connections)
            self.assertEqual(('ok', '9.9.9'), (self.stored()['result'], self.stored()['latest']))
            self.assertEqual([], self.logged())


if __name__ == '__main__':
    unittest.main()
