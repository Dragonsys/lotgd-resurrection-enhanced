"""SMTP mail through the game's own pages (maintenance task 6). With the configuration file naming an SMTP server, Game
Settings shows the transport, and the admin test mail, a sign-up's confirmation and a password recovery each reach a
loopback SMTP server (smtp_server.py), over STARTTLS and over TLS from the start, with a CA and certificates made for the
class (tests/support/smtp_certificates.php): the right envelope, From, subject and body, and each link in them works. A
certificate the CA does not trust, and one for another name, are refused at the TLS stage with nothing sent; a relay on
this machine works without TLS or a login, and nothing else does; a server that never answers costs the page its
connect time and no more. The password is in no page, kept page, debug output, session, table or log line, on any of
these paths.

Nothing leaves the machine: the SMTP servers listen on 127.0.0.1 (and on 127.0.0.2, which a plain connection may not
go to), and the game server's mail() goes to a capture that must stay empty while SMTP is configured. The server runs
on a symlinked copy of the tree with its own configuration file, which the tests rewrite as a host edits it (opcache
off, so that every request reads it), on the installed test database the shard's install left. The class puts back
every setting and account field it changes and removes the accounts it made.
"""
import base64
import email
import email.policy
import json
import os
from pathlib import Path
import re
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
from smtp_server import SmtpTestServer  # noqa: E402
from test_account_mail_http import (ADDRESS, ADMIN, ADMIN_PASSWORD, ATTRIBUTION, COPYRIGHT, CSP, ERROR, INLINE, LINK, SENDER,  # noqa: E402
                                    SERVER_URL, Client, text)

SMTP_USER = 'game-mailer'
SMTP_PASSWORD = 'Synthetic SMTP password 7c2e'
PLAYER_PASSWORD = 'Synthetic SMTP player password'
NEW_PASSWORD = 'Synthetic SMTP new password'
CSRF = re.compile(r'name=[\'"]csrf_token[\'"] value=[\'"]([a-f0-9]{64})')
SETTINGS = ('serverurl', 'gameadminemail', 'account_mail', 'account_mail_proof', 'account_mail_pending', 'account_mail_hourly',
            'account_mail_staff', 'requirevalidemail', 'allowcreation', 'blockdupeemail', 'requireemail', 'signup_hourly')
REFUSED = 'The mail transport refused the test mail. Nothing was sent.'
LOG_LINE = re.compile(r'\A\[[^\]]+\] (.*)\Z')


def said(body):
    """A page's text as a reader sees it: text() less the space it leaves before punctuation after a tag."""
    return re.sub(r'\s+([.,;:])', r'\1', text(body))


class Recording(Client):
    """A browser that keeps every page it was given, for the search for the password at the end."""
    pages = []

    def request(self, path, data=None, headers=None):
        answer = super().request(path, data, headers)
        Recording.pages.append((path, answer[2]))
        return answer


class SmtpMailHttpTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-smtp-mail-')
        work = Path(cls.work.name)
        cls.certs = work / 'certs'
        cls.certs.mkdir()
        made = subprocess.run([cls.php, str(ROOT / 'tests/support/smtp_certificates.php'), str(cls.certs)], capture_output=True, text=True, timeout=60)
        if made.returncode != 0 or made.stdout.strip() != 'ok':
            raise RuntimeError('The test certificates were not made: ' + made.stdout + made.stderr)
        cls.database = {'DB_HOST': host, 'DB_USER': os.environ['RESURRECTION_TEST_DB_USER'], 'DB_PASS': os.environ['RESURRECTION_TEST_DB_PASSWORD'],
                        'DB_NAME': 'resurrection_test', 'DB_PREFIX': '', 'DB_USEDATACACHE': 0, 'DB_DATACACHEPATH': ''}
        cls.config = work / 'dbconnect.php'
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
        arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                     '-d', 'session.save_path=' + str(cls.sessions), '-d', 'opcache.enable=0', *cls.mail.args()]
        environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
        cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        cls.admin = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [ADMIN])[0]['acctid'])
        cls.saved_settings = {row['setting']: row['value'] for row in cls.query(
            'SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))}
        cls.saved_admin = cls.query('SELECT emailaddress,emailverified,superuser,allowednavs,restorepage FROM accounts WHERE acctid=?', [cls.admin])[0]
        cls.first_log = int(cls.query('SELECT COALESCE(MAX(logid),0) AS n FROM gamelog')[0]['n'])
        cls.first_mail = int(cls.query('SELECT COALESCE(MAX(messageid),0) AS n FROM mail')[0]['n'])
        if cls.query('SELECT tokenid FROM account_tokens') or cls.query('SELECT eventid FROM account_mail_log'):
            raise RuntimeError('Fixture invalid: account mail tables are not empty')
        # The administrator sees the debug output, so that it is searched too.
        cls.query('UPDATE accounts SET superuser=superuser|8192 WHERE acctid=?', [cls.admin])

    @classmethod
    def tearDownClass(cls):
        try:
            for name in SETTINGS:
                cls.query('DELETE FROM settings WHERE setting=?', [name])
                if name in cls.saved_settings:
                    cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, cls.saved_settings[name]])
            saved = cls.saved_admin
            cls.query('UPDATE accounts SET emailaddress=?,emailverified=?,superuser=?,allowednavs=?,restorepage=? WHERE acctid=?',
                      [saved['emailaddress'], saved['emailverified'], saved['superuser'], saved['allowednavs'], saved['restorepage'], cls.admin])
            cls.query('DELETE FROM mail WHERE messageid>?', [cls.first_mail])
            cls.query("DELETE FROM gamelog WHERE logid>? AND category IN ('account mail','settings')", [cls.first_log])
            cls.query('DELETE FROM account_tokens')
            cls.query('DELETE FROM account_mail_log')
        finally:
            cls.server.terminate()
            cls.server.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    def setUp(self):
        self.made = []
        self.ready()
        self.mail.clear()
        self.write_config()
        self.mark = len(self.error_log.read_text(errors='replace'))

    def tearDown(self):
        for acctid in self.made:
            self.query('DELETE FROM mail WHERE msgto=? OR msgfrom=?', [acctid, acctid])
            self.query('DELETE FROM accounts_output WHERE acctid=?', [acctid])
            self.query('DELETE FROM accounts WHERE acctid=?', [acctid])
        self.write_config()

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def write_config(cls, **mail):
        """The configuration file: the database values, then the mail values given (none: PHP's mail(), as before)."""
        def literal(value):
            if isinstance(value, int):
                return str(value)
            return "'" + str(value).replace('\\', '\\\\').replace("'", "\\'") + "'"
        lines = ['<?php'] + [f'${name} = {literal(value)};' for name, value in {**cls.database, **mail}.items()]
        temporary = cls.config.with_name('dbconnect.php.new')
        temporary.write_text('\n'.join(lines) + '\n')
        os.replace(temporary, cls.config)

    def smtp_config(self, security, port, **extra):
        """SMTP through the loopback server with TLS (STARTTLS or from the start), the login, and the test CA."""
        self.write_config(MAIL_TRANSPORT='smtp', SMTP_HOST='localhost', SMTP_PORT=port, SMTP_SECURITY=security, SMTP_USER=SMTP_USER,
                          SMTP_PASS=SMTP_PASSWORD, SMTP_CAFILE=str(self.certs / 'ca.pem'), **extra)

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

    def query_search(self, needles):
        """Every table and column whose stored text holds one of the needles: {needle: ['table.column', ...]}."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); $needles=json_decode(stream_get_contents(STDIN),true); $found=[];"
                " foreach (db_query('SHOW TABLES') as $t) { $t=(string)array_values($t)[0]; foreach (db_query('SELECT * FROM '.db_identifier($t)) as $row) {"
                " foreach ($row as $column=>$value) { foreach ($needles as $n) { if (is_string($value) && str_contains($value,$n)) $found[$n][]=$t.'.'.$column; } } } }"
                " echo json_encode((object)$found);")
        result = subprocess.run([self.php, '-r', code], input=json.dumps(needles), capture_output=True, text=True, timeout=120,
                                env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.config)))
        self.assertEqual(0, result.returncode, result.stderr[-2000:])
        return json.loads(result.stdout or '{}')

    def setting(self, name, value):
        self.query('DELETE FROM settings WHERE setting=?', [name])
        if value is not None:
            self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)])

    def ready(self):
        """A game that can send a test mail and has none confirmed; account mail off; sign-ups open."""
        for name, value in [('serverurl', SERVER_URL), ('gameadminemail', SENDER), ('account_mail', '0'), ('account_mail_proof', None),
                            ('account_mail_pending', None), ('account_mail_hourly', '100'), ('account_mail_staff', '1'), ('requirevalidemail', '0'),
                            ('allowcreation', '1'), ('blockdupeemail', '0'), ('requireemail', '0'), ('signup_hourly', '5')]:
            self.setting(name, value)
        self.query("UPDATE accounts SET emailaddress=?,emailverified='' WHERE acctid=?", [ADDRESS, self.admin])
        self.query('DELETE FROM account_tokens')
        self.query('DELETE FROM account_mail_log')

    def client(self):
        return Recording(self.port)

    def allow(self, url):
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:' + str(len(url)) + ':"' + url + '";b:1;}', self.admin])

    def signed_in(self):
        client = self.client()
        _, _, body = client.request('home.php')
        status, _, _ = client.request('login.php', {'csrf_token': CSRF.search(body).group(1), 'name': ADMIN, 'password': ADMIN_PASSWORD})
        self.assertEqual(303, status)
        return client

    def sign_in(self, login, password):
        client = self.client()
        _, _, body = client.request('home.php')
        status, headers, _ = client.request('login.php', {'csrf_token': CSRF.search(body).group(1), 'name': login, 'password': password})
        return status, headers.get('Location')

    def section(self, client):
        """Game Settings, Account mail: (status, headers, body)."""
        self.allow('configuration.php?op=accountmail')
        return client.request('configuration.php?op=accountmail')

    def post(self, client, op, body):
        """POST one of the section's forms with the tokens from `body`, the page that showed it."""
        form = re.search(r'<form class="rz-inline" action="configuration\.php\?op=[a-z_]+" method="POST">(.*?)</form>', body, re.S).group(1)
        data = {name: re.search(r'name="' + name + r'" value="([a-f0-9]{64})"', form).group(1) for name in ('csrf_token', 'action_token')}
        self.allow('configuration.php?op=' + op)
        return client.request('configuration.php?op=' + op, data)

    def send_test_mail(self, admin):
        """The test mail from the section's form: (status, headers, page, seconds the POST took)."""
        _, _, body = self.section(admin)
        started = time.monotonic()
        status, headers, page = self.post(admin, 'accountmail_test', body)
        return status, headers, page, time.monotonic() - started

    def received(self, smtp, count):
        """The SMTP server's messages, once it has `count` (mail sent after a page may land a moment later)."""
        for _ in range(100):
            if len(smtp.messages) >= count:
                break
            time.sleep(0.1)
        self.assertEqual(count, len(smtp.messages))
        return smtp.messages

    def opened(self, message, to, subject, security):
        """One message as the server took it: over TLS with the login, the envelope, CRLF lines of a sane length, and
        the headers and text as a mail program reads them. Returns the token of its one link."""
        self.assertEqual((SENDER, [to], security != 'none'), (message['from'], message['to'], message['tls']))
        self.assertEqual(('PLAIN', SMTP_USER, SMTP_PASSWORD) if security != 'none' else None, message['login'])
        data = message['data']
        self.assertTrue(data.endswith(b'\r\n.\r\n'))
        self.assertIsNone(re.search(rb'(?<!\r)\n|\r(?!\n)', data))
        self.assertLessEqual(max(len(line) for line in data.split(b'\r\n')), 78)
        parsed = email.message_from_bytes(message['message'], policy=email.policy.default)
        self.assertEqual((to, SENDER, subject, 'auto-generated'), (parsed['To'], parsed['From'], parsed['Subject'], parsed['Auto-Submitted']))
        self.assertEqual(('text/plain', 'utf-8'), (parsed.get_content_type(), parsed.get_content_charset()))
        self.assertTrue(parsed['Message-ID'].endswith('@example.org>'))
        self.assertIsNotNone(parsed['Date'].datetime)
        links = LINK.findall(parsed.get_content())
        self.assertEqual(1, len(links), parsed.get_content())
        return links[0]

    def logged(self):
        """The PHP error log's lines since the test (or the last call) began, without their time."""
        content = self.error_log.read_text(errors='replace')
        lines = [LOG_LINE.match(line).group(1) if LOG_LINE.match(line) else line for line in content[self.mark:].splitlines() if line.strip()]
        self.mark = len(content)
        return lines

    def assertPage(self, status, headers, body, expected=200):
        """A game page: the status, the enforced policy, no inline script or style, no PHP error, the credits."""
        self.assertEqual(expected, status, text(body)[:1500])
        self.assertEqual(CSP, headers['Content-Security-Policy'])
        self.assertNotRegex(body, ERROR)
        self.assertIsNone(INLINE.search(body), INLINE.search(body) and body[INLINE.search(body).start() - 200:][:400])
        self.assertEqual(1, body.count(COPYRIGHT))
        self.assertEqual(1, body.count(ATTRIBUTION))

    def assertNoPassword(self):
        """The SMTP password (and its base64 forms) in no page this class was given, the setup page, Game Settings, the
        PHP error log, a session file or any table (the kept pages and debug log among them)."""
        secrets = [SMTP_PASSWORD, base64.b64encode(('\0' + SMTP_USER + '\0' + SMTP_PASSWORD).encode()).decode(),
                   base64.b64encode(SMTP_PASSWORD.encode()).decode()]
        admin = self.signed_in()
        self.allow('configuration.php')
        status, _, settings = admin.request('configuration.php')
        self.assertEqual(200, status)
        self.assertEqual((404, ''), Recording(self.port).request('setup.php')[0::2])
        self.assertGreater(len(Recording.pages), 5)
        for path, body in Recording.pages:
            for secret in secrets:
                self.assertNotIn(secret, body, path)
        log = self.error_log.read_text(errors='replace')
        for secret in secrets:
            self.assertNotIn(secret, log)
            for session in self.sessions.iterdir():
                self.assertNotIn(secret, session.read_text(errors='replace'), session.name)
        self.assertEqual({}, self.query_search(secrets))

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_test_mail_sign_up_and_recovery_reach_the_smtp_server(self):
        for security, label in (('starttls', 'STARTTLS'), ('tls', 'TLS from the start')):
            with self.subTest(security=security), \
                    SmtpTestServer(security, self.certs / 'localhost.pem', self.certs / 'localhost.key', users={SMTP_USER: SMTP_PASSWORD}) as smtp:
                self.ready()
                self.smtp_config(security, smtp.port)
                admin = self.signed_in()
                # Game Settings shows the transport the configuration file names, read-only, and nothing of the login.
                status, headers, body = self.section(admin)
                self.assertPage(status, headers, body)
                self.assertIn(f'Mail transport SMTP to localhost, port {smtp.port}, {label}, with a login, trusting only the CA file the '
                              'configuration file names (set in the configuration file)', text(body))
                self.assertIn('A confirmed test mail proves that the mail transport accepted a message from this sender', text(body))
                self.assertNotIn(SMTP_USER, body)
                # The admin test mail, from the section's form: the server has it, and its link confirms it.
                status, headers, page = self.post(admin, 'accountmail_test', body)
                self.assertPage(status, headers, page)
                self.assertIn('The test mail was handed to the mail transport.', text(page))
                token = self.opened(self.received(smtp, 1)[0], ADDRESS, 'Test mail from the game', security)
                reader = self.client()
                status, headers, _ = reader.request('account.php?op=open&t=' + token)
                self.assertEqual((303, 'account.php?op=confirm'), (status, headers['Location']))
                _, _, confirm = reader.request('account.php?op=confirm')
                status, headers, done = reader.request('account.php?op=confirm', {'csrf_token': CSRF.search(confirm).group(1)})
                self.assertPage(status, headers, done)
                self.assertIn('Test mail confirmed', text(done))
                # Account mail on, from the section; a new player must confirm their address.
                _, _, body = self.section(admin)
                status, headers, on = self.post(admin, 'accountmail_on', body)
                self.assertPage(status, headers, on)
                self.assertIn('Account mail is on.', text(on))
                self.setting('requirevalidemail', '1')
                # Sign-up: the confirmation mail reaches the server, and its link verifies the address.
                login = 'SmtpSignup' + security.capitalize()
                address = login.lower() + '@example.org'
                visitor = self.client()
                _, _, form = visitor.request('create.php')
                status, headers, body = visitor.request('create.php?op=create', {'csrf_token': CSRF.search(form).group(1), 'name': login, 'pass1': PLAYER_PASSWORD,
                                                                                 'pass2': PLAYER_PASSWORD, 'sex': '0', 'email': address})
                self.assertPage(status, headers, body)
                self.assertIn('Check your inbox for a link to confirm your address.', said(body))
                acctid = int(self.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
                self.made.append(acctid)
                token = self.opened(self.received(smtp, 2)[1], address, 'Confirm your email address', security)
                mailbox = self.client()
                status, headers, _ = mailbox.request('account.php?op=open&t=' + token)
                self.assertEqual((303, 'account.php?op=confirm'), (status, headers['Location']))
                _, _, page = mailbox.request('account.php?op=confirm')
                status, headers, page = mailbox.request('account.php?op=confirm', {'csrf_token': CSRF.search(page).group(1)})
                self.assertPage(status, headers, page)
                self.assertIn(f'The address {address} is now verified for the account {login}.', said(page))
                self.assertEqual((303, 'village.php'), self.sign_in(login, PLAYER_PASSWORD))
                # Recovery: the link reaches the server, the reset works, and the notice after it goes the same way.
                forgot = self.client()
                _, _, form = forgot.request('account.php?op=forgot')
                status, headers, page = forgot.request('account.php?op=forgot', {'csrf_token': CSRF.search(form).group(1), 'who': login})
                self.assertPage(status, headers, page)
                self.assertIn('a message with a link is on its way', said(page))
                token = self.opened(self.received(smtp, 3)[2], address, 'Choose a new password', security)
                player = self.client()
                status, headers, _ = player.request('account.php?op=open&t=' + token)
                self.assertEqual((303, 'account.php?op=reset'), (status, headers['Location']))
                _, _, form = player.request('account.php?op=reset')
                status, headers, done = player.request('account.php?op=reset', {'csrf_token': CSRF.search(form).group(1), 'pass1': NEW_PASSWORD, 'pass2': NEW_PASSWORD})
                self.assertPage(status, headers, done)
                self.assertIn('Your password was changed. Sign in with it now.', said(done))
                notice = email.message_from_bytes(self.received(smtp, 4)[3]['message'], policy=email.policy.default)
                self.assertEqual((address, 'Your password was changed'), (notice['To'], notice['Subject']))
                self.assertEqual((303, 'village.php'), self.sign_in(login, NEW_PASSWORD))
                # Every message went over TLS with the login; mail() was never called; nothing was logged.
                self.assertTrue(all(m['tls'] and m['login'] == ('PLAIN', SMTP_USER, SMTP_PASSWORD) for m in smtp.messages))
                self.assertEqual([], self.mail.raw())
                self.assertEqual([], self.logged())
        self.assertNoPassword()

    def test_an_untrusted_certificate_or_one_for_another_name_is_refused(self):
        admin = self.signed_in()
        for security in ('starttls', 'tls'):
            for certificate, reason in (('untrusted', 'the certificate is not trusted'), ('wrongname', 'the certificate does not name the host')):
                with self.subTest(security=security, certificate=certificate), \
                        SmtpTestServer(security, self.certs / (certificate + '.pem'), self.certs / (certificate + '.key'), users={SMTP_USER: SMTP_PASSWORD}) as smtp:
                    self.smtp_config(security, smtp.port)
                    status, headers, page, _ = self.send_test_mail(admin)
                    self.assertPage(status, headers, page)
                    self.assertIn(REFUSED, text(page))
                    # Nothing was sent: no message, and no command after STARTTLS (no login, no MAIL FROM).
                    self.assertEqual([], smtp.messages)
                    self.assertEqual(['EHLO [127.0.0.1]', 'STARTTLS'] if security == 'starttls' else [], smtp.commands)
                    self.assertEqual([f'Resurrection: SMTP mail was not sent: the TLS stage failed (reply none): {reason}.'], self.logged())
        self.assertEqual([], self.mail.raw())
        self.assertNoPassword()

    def test_a_relay_on_this_machine_works_without_tls_and_nothing_else_does(self):
        admin = self.signed_in()
        with SmtpTestServer('plain') as relay:
            self.write_config(MAIL_TRANSPORT='smtp', SMTP_HOST='localhost', SMTP_PORT=relay.port, SMTP_SECURITY='none')
            _, _, body = self.section(admin)
            self.assertIn(f'Mail transport SMTP to localhost, port {relay.port}, no TLS (a relay on this machine), without a login (set in the configuration '
                          'file)', text(body))
            status, headers, page, _ = self.send_test_mail(admin)
            self.assertPage(status, headers, page)
            self.assertIn('The test mail was handed to the mail transport.', text(page))
            self.opened(self.received(relay, 1)[0], ADDRESS, 'Test mail from the game', 'none')
            self.assertEqual([], self.logged())
            # With a login, even to this machine: the settings cannot be used, and nothing connects.
            self.write_config(MAIL_TRANSPORT='smtp', SMTP_HOST='localhost', SMTP_PORT=relay.port, SMTP_SECURITY='none', SMTP_USER=SMTP_USER,
                              SMTP_PASS=SMTP_PASSWORD)
            _, _, body = self.section(admin)
            self.assertIn("Mail transport SMTP, but the configuration file's mail settings cannot be used: a connection without TLS never sends a login. "
                          'No mail is sent until they are fixed.', text(body))
            status, headers, page, _ = self.send_test_mail(admin)
            self.assertPage(status, headers, page)
            self.assertIn(REFUSED, text(page))
            self.assertEqual(1, relay.connections)
            self.assertEqual(['Resurrection: SMTP mail was not sent: the config stage failed (reply none): a connection without TLS never sends a login.'],
                             self.logged())
        # To any other host, 127.0.0.2 here: refused before connecting, with a login or without.
        with SmtpTestServer('plain', host='127.0.0.2') as other:
            for login in ({}, {'SMTP_USER': SMTP_USER, 'SMTP_PASS': SMTP_PASSWORD}):
                self.write_config(MAIL_TRANSPORT='smtp', SMTP_HOST='127.0.0.2', SMTP_PORT=other.port, SMTP_SECURITY='none', **login)
                status, headers, page, _ = self.send_test_mail(admin)
                self.assertPage(status, headers, page)
                self.assertIn(REFUSED, text(page))
                self.assertEqual(['Resurrection: SMTP mail was not sent: the config stage failed (reply none): a connection without TLS may go only to '
                                  '127.0.0.1, ::1 or localhost.'], self.logged())
            self.assertEqual(0, other.connections)
        self.assertEqual([], self.mail.raw())
        self.assertNoPassword()

    def test_a_server_that_never_answers_costs_the_page_its_connect_time(self):
        admin = self.signed_in()
        with SmtpTestServer('silent') as silent:
            self.smtp_config('starttls', silent.port)
            status, headers, page, took = self.send_test_mail(admin)
            self.assertPage(status, headers, page)
            self.assertIn(REFUSED, text(page))
            self.assertTrue(9.5 <= took < 15, took)
            self.assertEqual(1, silent.connections)
            self.assertEqual(['Resurrection: SMTP mail was not sent: the connect stage failed (reply none): no greeting in time.'], self.logged())
        # The game goes on: the next page answers at once.
        started = time.monotonic()
        status, headers, body = self.section(admin)
        self.assertPage(status, headers, body)
        self.assertLess(time.monotonic() - started, 5)
        self.assertIn('Last test mail ', text(body))
        self.assertIn('refused by the mail transport', text(body))
        self.assertEqual([], self.mail.raw())
        self.assertNoPassword()


if __name__ == '__main__':
    unittest.main()
