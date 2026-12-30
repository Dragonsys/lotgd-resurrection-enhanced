"""Email verification and the email change over HTTP (Phase 6 task 13c, S11 part 3; docs/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md,
sections 4, 6 and 10, with decisions 4, 5 and 7 and the verify prompt): sign-up with requirevalidemail, the sign-in refusal
and its resend, account.php's confirm page for verify and change links, Preferences' verify and change forms (F2), the
verify prompt and its Dismiss, requirevalidemail in Game Settings, and cleanup of unconfirmed sign-ups by maintenance.

As test_account_recovery_http.py, the server runs on a symlinked copy of the tree with its own configuration file, on the
installed test database the shard's install left, with mail going to a capture (mail_capture.py): nothing leaves the
machine. Every account the class makes is removed, and every setting it changes is put back; account mail's two tables
end empty, as the install left them.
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

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php, PHP_STRICT, php_json, php_output  # noqa: E402
from doc_urls import host_guide_url  # noqa: E402
from loopback_server import link_game_tree, start_php_server  # noqa: E402
import mail_capture  # noqa: E402
import game_clock  # noqa: E402
import page_record  # noqa: E402
from test_account_mail_http import (ADMIN, ADMIN_PASSWORD, ATTRIBUTION, COPYRIGHT, CSP, ERROR, EXPIRED, INLINE, LINK, SENDER, SENDER_NAME, SERVER_URL,  # noqa: E402
                                    Client, sender, text)

PASSWORD = 'Synthetic verification password'
SETTINGS = ('serverurl', 'gameadminemail', 'account_mail', 'account_mail_proof', 'account_mail_pending', 'account_mail_hourly',
            'requirevalidemail', 'requireemail', 'blockdupeemail', 'allowcreation', 'expiretrashacct', 'expireoldacct', 'expirenewacct',
            'last_char_expire', 'signup_hourly')
CSRF = re.compile(r'name=[\'"]csrf_token[\'"] value=[\'"]([a-f0-9]{64})')
PROMPT = 'Password recovery by email works only for a verified address, and yours is not verified.'
OFF = ('Password recovery by email is not available on this game. Use Petition for Help to ask an administrator to reset '
       'your password.')
NO_ACCOUNT_EXPIRATION = 2097152


def said(body):
    """A page's text as a reader sees it: text() less the space it leaves before punctuation after a tag."""
    return re.sub(r'\s+([.,;:])', r'\1', text(body))


def fields(body, action):
    """The hidden fields of the form that posts to `action`: {name: value}."""
    form = re.search(r'<form[^>]*action=[\'"]' + re.escape(action) + r'[\'"][^>]*>(.*?)</form>', body, re.S)
    assert form, 'no form posting to ' + action
    return dict(re.findall(r'<input type="hidden" name="([a-z_]+)" value="([^"]*)"', form.group(1)))


class AccountVerificationHttpTests(game_clock.ClockPinned):
    clock_opt_out = 'pins and restores its own clock: the last step of setUpClass and a finally of tearDownClass (task 128)'

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-account-verification-')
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
        arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                     '-d', 'session.save_path=' + str(cls.sessions), *cls.mail.args()]
        environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
        environment['PHP_CLI_SERVER_WORKERS'] = '2'
        cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        cls.admin = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [ADMIN])[0]['acctid'])
        cls.saved_settings = {row['setting']: row['value'] for row in cls.query(
            'SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))}
        cls.saved_admin = cls.query('SELECT emailaddress,emailverified,superuser FROM accounts WHERE acctid=?', [cls.admin])[0]
        # Maintenance task 20: the whole page record goes back at the end (page_record.py), the kept page with its links.
        cls.saved_record = page_record.keep(cls.query, cls.admin)
        cls.first_log = int(cls.query('SELECT COALESCE(MAX(logid),0) AS n FROM gamelog')[0]['n'])
        cls.first_mail = int(cls.query('SELECT COALESCE(MAX(messageid),0) AS n FROM mail')[0]['n'])
        cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
        if cls.query('SELECT tokenid FROM account_tokens') or cls.query('SELECT eventid FROM account_mail_log'):
            raise RuntimeError('Fixture invalid: account mail tables are not empty')
        cls.made = []
        # Maintenance task 128 (issue #196): the game day turns at 06:00 UTC by default, and a hit that begins a new day shows
        # newday.php where a test expects its page (it did in CI, at 05:59:48 to 06:00:02). The clock is pinned for the whole
        # class, the last step of the setup, and put back in tearDownClass().
        cls.saved_clock = game_clock.pin(cls.query)

    @classmethod
    def tearDownClass(cls):
        try:
            for name in SETTINGS:
                cls.query('DELETE FROM settings WHERE setting=?', [name])
                if name in cls.saved_settings:
                    cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, cls.saved_settings[name]])
            cls.query('UPDATE accounts SET emailaddress=?,emailverified=?,superuser=? WHERE acctid=?',
                      [cls.saved_admin['emailaddress'], cls.saved_admin['emailverified'], cls.saved_admin['superuser'], cls.admin])
            page_record.put_back(cls.query, cls.admin, cls.saved_record)
            cls.query('DELETE FROM mail WHERE messageid>?', [cls.first_mail])
            cls.query("DELETE FROM gamelog WHERE logid>? AND category IN ('account mail','settings','char expiration','maintenance')", [cls.first_log])
            cls.query('DELETE FROM account_tokens')
            cls.query('DELETE FROM account_mail_log')
        finally:
            try:
                game_clock.restore(cls.query, cls.saved_clock)
            finally:
                cls.server.terminate()
                cls.server.wait(timeout=10)
                cls.mail.cleanup()
                cls.work.cleanup()

    def setUp(self):
        self.on()
        self.mail.clear()
        self.mail.answer(0)

    def tearDown(self):
        logins = self.query("SELECT acctid FROM accounts WHERE login LIKE 'Verify%'")
        ids = sorted(set(self.made) | {int(r['acctid']) for r in logins})
        if ids:
            joined = ','.join(str(i) for i in ids)
            self.query(f'DELETE FROM mail WHERE msgto IN ({joined}) OR msgfrom IN ({joined})')
            self.query(f'DELETE FROM accounts_output WHERE acctid IN ({joined})')
            self.query(f'DELETE FROM accounts WHERE acctid IN ({joined})')
        self.made.clear()

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60)
        return php_output(result, 'php_eval')

    @classmethod
    def query(cls, sql, parameters=()):
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME);"
                " $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);"
                " $rows=db_query($input[0],true,$input[1]); echo json_encode(is_array($rows)?$rows:[],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);")
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], input=json.dumps([sql, list(parameters)]), capture_output=True, text=True,
                                timeout=60, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
        return php_json(result, 'Fixture query')

    def query_search(self, needles):
        """Every table and column whose stored text holds one of the needles: {needle: ['table.column', ...]}."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); $needles=json_decode(stream_get_contents(STDIN),true); $found=[];"
                " foreach (db_query('SHOW TABLES') as $t) { $t=(string)array_values($t)[0]; foreach (db_query('SELECT * FROM '.db_identifier($t)) as $row) {"
                " foreach ($row as $column=>$value) { foreach ($needles as $n) { if (is_string($value) && str_contains($value,$n)) $found[$n][]=$t.'.'.$column; } } } }"
                " echo json_encode((object)$found);")
        result = subprocess.run([self.php, '-r', PHP_STRICT + code], input=json.dumps(needles), capture_output=True, text=True, timeout=120,
                                env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.config)))
        return php_json(result, 'query_search')

    def assertNoSecret(self, tokens):
        """No token is stored anywhere (every table, the kept pages, referers, restorepage), in a session file or the error log."""
        self.assertEqual({}, self.query_search(tokens))
        for path in list(self.sessions.iterdir()) + [self.error_log]:
            content = path.read_text(errors='replace')
            for token in tokens:
                self.assertNotIn(token, content, path.name)

    def wait_for_mail(self, count):
        """Mail sent after the page (sign-up's verify mail, the notice after a confirmation) may land a moment after the
        response: wait up to 5 seconds for `count` captured messages."""
        for _ in range(50):
            if len(self.mail.raw()) >= count:
                break
            time.sleep(0.1)

    def setting(self, name, value):
        self.query('DELETE FROM settings WHERE setting=?', [name])
        if value is not None:
            self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)])

    def on(self):
        """Account mail in effect: an https serverurl, a real sender, a confirmed test mail for both, the switch on."""
        proof = json.dumps({'time': '2026-11-12 10:00:00', 'acctid': self.admin,
                            'fp': hashlib.sha256((SERVER_URL + '\n' + SENDER.lower()).encode()).hexdigest()})
        for name, value in [('serverurl', SERVER_URL), ('gameadminemail', SENDER), ('account_mail', '1'), ('account_mail_proof', proof),
                            ('account_mail_pending', None), ('account_mail_hourly', '100'), ('requirevalidemail', '0'), ('allowcreation', '1'),
                            ('blockdupeemail', '0'), ('requireemail', '0'), ('signup_hourly', '5')]:
            self.setting(name, value)
        self.query('DELETE FROM account_tokens')
        self.query('DELETE FROM account_mail_log')

    def account(self, login, **values_):
        """A new account with PASSWORD and an unverified address unless told otherwise; removed in tearDown()."""
        address = login.lower() + '@example.org'
        values = {'emailaddress': address, 'emailverified': '', 'superuser': 0, 'locked': 0, 'emailvalidation': '', **values_}
        values.update({'login': login, 'name': 'Farmboy ' + login, 'password': self.hash, 'laston': '2026-11-12 00:00:00', 'regdate': '2026-11-12 00:00:00',
                       'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:0:{}', 'specialmisc': '', 'bufflist': 'a:0:{}',
                       'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': ''})
        self.query('INSERT INTO accounts (' + ','.join('`' + k + '`' for k in values) + ') VALUES (' + ','.join('?' * len(values)) + ')', list(values.values()))
        acctid = int(self.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        self.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        self.made.append(acctid)
        return acctid

    def address(self, acctid):
        row = self.query('SELECT emailaddress,emailverified,emailvalidation FROM accounts WHERE acctid=?', [acctid])[0]
        return row['emailaddress'], row['emailverified'], row['emailvalidation']

    def allow(self, acctid, url):
        # The game keeps a staff page's allowed links by its page key, without the staff/ folder (maintenance task 164, issue #102).
        url = url.removeprefix('staff/')
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:' + str(len(url)) + ':"' + url + '";b:1;}', acctid])

    def sign_in(self, login, password, client=None):
        client = client or Client(self.port)
        _, _, body = client.request('home.php')
        status, headers, _ = client.request('login.php', {'csrf_token': CSRF.search(body).group(1), 'name': login, 'password': password})
        return client, status, headers.get('Location')

    def page(self, client, acctid, url):
        """A signed-in game page the account is allowed to open."""
        self.query('UPDATE accounts SET lasthit=NOW() WHERE acctid=?', [acctid])
        self.allow(acctid, url)
        return client.request(url)

    def open_link(self, client, token):
        status, headers, body = client.request('account.php?op=open&t=' + token)
        self.assertEqual((303, ''), (status, body), text(body)[:500])
        return headers['Location']

    def assertPage(self, status, headers, body, expected=200):
        """A game page: the status, the enforced policy, no inline script or style, no PHP error, the credits."""
        self.assertEqual(expected, status, text(body)[:1500])
        self.assertEqual(CSP, headers['Content-Security-Policy'])
        self.assertNotRegex(body, ERROR)
        self.assertIsNone(INLINE.search(body), INLINE.search(body) and body[INLINE.search(body).start() - 200:][:400])
        self.assertEqual(1, body.count(COPYRIGHT))
        self.assertEqual(1, body.count(ATTRIBUTION))

    def assertExpired(self, answer, label):
        status, headers, body = answer
        self.assertPage(status, headers, body, 400)
        self.assertIn(EXPIRED, text(body), label)

    def tokens(self):
        return [m for raw in self.mail.raw() for m in LINK.findall(raw)]

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_signup_asks_for_an_email_only_when_the_game_does(self):
        # Maintenance task 77 (issue #108): the Email field shows only when the game asks for an address (requireemail, or
        # requirevalidemail), and then it is required. With neither, there is no field, a sign-up needs no address, and
        # one a stale form sends is not kept.
        visitor = Client(self.port)
        for requireemail, verify, asked in [('0', '0', False), ('1', '0', True), ('0', '1', True)]:
            with self.subTest(requireemail=requireemail, requirevalidemail=verify):
                self.setting('requireemail', requireemail)
                self.setting('requirevalidemail', verify)
                status, headers, form = visitor.request('create.php')
                self.assertPage(status, headers, form)
                if asked:
                    self.assertRegex(form, r'<input type="email" name="email" id="create-email" maxlength="128" required>')
                    self.assertIn('<label for="create-email">Email:</label>', form)
                else:
                    self.assertNotIn('name="email"', form)
                    self.assertNotIn('Email:', said(form))
        self.setting('requireemail', '0')
        self.setting('requirevalidemail', '0')
        for login, extra in [('VerifyNoEmail', {}), ('VerifyStaleEmail', {'email': 'stale@example.org'})]:
            # A sign-up signs the new account in (maintenance task 89, issue #105): each is its own visit.
            visitor = Client(self.port)
            _, _, form = visitor.request('create.php')
            status, headers, body = visitor.request('create.php?op=create', {'csrf_token': CSRF.search(form).group(1), 'name': login,
                                                                             'pass1': PASSWORD, 'pass2': PASSWORD, 'sex': '0', **extra})
            self.assertEqual((303, 'village.php'), (status, headers.get('Location')), text(body)[:500])
            row = self.query('SELECT acctid, emailaddress FROM accounts WHERE login=?', [login])
            self.assertEqual(1, len(row), login)
            self.made.append(int(row[0]['acctid']))
            self.assertEqual('', row[0]['emailaddress'], login)
        # Asked for: a sign-up with no address is refused, and says so.
        self.setting('requireemail', '1')
        visitor = Client(self.port)
        _, _, form = visitor.request('create.php')
        status, headers, body = visitor.request('create.php?op=create', {'csrf_token': CSRF.search(form).group(1), 'name': 'VerifyAsked',
                                                                         'pass1': PASSWORD, 'pass2': PASSWORD, 'email': '', 'sex': '0'})
        self.assertPage(status, headers, body, 400)
        self.assertIn('Your account was not created. Enter an email address: this game asks for one.', said(body))
        self.assertEqual([], self.query("SELECT acctid FROM accounts WHERE login='VerifyAsked'"))

    def test_a_refused_signup_says_what_to_fix(self):
        # Maintenance task 77 (issue #108): until then every refusal said "Invalid account details. Check the name, email,
        # and matching passwords." Each now names its own cause, and links back to the form; no account is made.
        taken = self.account('VerifyTaken')
        self.made.append(taken)
        self.setting('requireemail', '1')
        self.setting('blockdupeemail', '1')
        visitor = Client(self.port)
        good = {'name': 'VerifyReason', 'pass1': PASSWORD, 'pass2': PASSWORD, 'email': 'verifyreason@example.org', 'sex': '0'}
        cases = [
            ({'name': 'Verify Reason'}, 'Use 3 to 25 letters and digits for the character name, starting with a letter (no spaces).'),
            ({'name': '1VerifyReason'}, 'Use 3 to 25 letters and digits for the character name, starting with a letter (no spaces).'),
            ({'name': 'Vr'}, 'Use 3 to 25 letters and digits for the character name, starting with a letter (no spaces).'),
            ({'name': 'VerifyTaken'}, 'Someone already has that character name. Choose another.'),
            ({'name': 'verifytaken'}, 'Someone already has that character name. Choose another.'),
            ({'pass2': PASSWORD + 'x'}, 'The two passwords do not match.'),
            ({'pass1': 'short', 'pass2': 'short'}, 'Use a password of 12 to 72 bytes.'),
            ({'pass1': 'x' * 73, 'pass2': 'x' * 73}, 'Use a password of 12 to 72 bytes.'),
            ({'email': ''}, 'Enter an email address: this game asks for one.'),
            ({'email': 'not an address'}, 'That email address is not valid.'),
            ({'email': 'verifytaken@example.org'}, 'That email address cannot be used for a new account. Use another.'),
        ]
        for change, reason in cases:
            with self.subTest(change=change):
                _, _, form = visitor.request('create.php')
                status, headers, body = visitor.request('create.php?op=create', {'csrf_token': CSRF.search(form).group(1), **good, **change})
                self.assertPage(status, headers, body, 400)
                self.assertIn('Your account was not created. ' + reason, said(body))
                self.assertNotIn('Check the name, email, and matching passwords', said(body))
                self.assertIn('<a href="create.php">Back to the sign-up form</a>', body)
                self.assertEqual([], self.query("SELECT acctid FROM accounts WHERE login='VerifyReason'"))
        # No refusal signed anyone in (maintenance task 89, issue #105): the visit still gets the sign-in form.
        _, _, home = visitor.request('home.php')
        self.assertIn("action='login.php'", home)
        # The form as filled in is made, and signs the new account in.
        _, _, form = visitor.request('create.php')
        status, headers, body = visitor.request('create.php?op=create', {'csrf_token': CSRF.search(form).group(1), **good})
        self.assertEqual((303, 'village.php'), (status, headers.get('Location')), text(body)[:500])
        self.made.append(int(self.query("SELECT acctid FROM accounts WHERE login='VerifyReason'")[0]['acctid']))

    def test_signup_verification_and_resend(self):
        self.setting('requirevalidemail', '1')
        visitor = Client(self.port)
        status, headers, form = visitor.request('create.php')
        self.assertPage(status, headers, form)
        self.assertRegex(form, r'<input type="email" name="email" id="create-email" maxlength="128" required>')
        self.assertIn('A link to confirm your address is mailed to it. You can sign in once it is confirmed.', said(form))
        csrf = CSRF.search(form).group(1)
        base = {'csrf_token': csrf, 'name': 'VerifySignup', 'pass1': PASSWORD, 'pass2': PASSWORD, 'sex': '0'}
        # The address is required, and must pass the account mail address rules.
        for bad in ['', 'x a@bb.cc y']:
            self.assertEqual(400, visitor.request('create.php?op=create', {**base, 'email': bad})[0], bad)
        self.assertEqual([], self.query("SELECT acctid FROM accounts WHERE login='VerifySignup'"))
        status, headers, body = visitor.request('create.php?op=create', {**base, 'email': 'verifysignup@example.org'})
        self.assertPage(status, headers, body)
        self.assertIn('Check your inbox for a link to confirm your address. You can sign in once it is confirmed. Unconfirmed accounts are removed after 1 day.', said(body))
        acctid = int(self.query("SELECT acctid FROM accounts WHERE login='VerifySignup'")[0]['acctid'])
        self.made.append(acctid)
        self.assertEqual(('verifysignup@example.org', '', 'rz-pending'), self.address(acctid))
        self.wait_for_mail(1)
        messages = self.mail.messages()
        self.assertEqual(1, len(messages))
        self.assertEqual(('verifysignup@example.org', (SENDER_NAME, SENDER), 'Confirm your email address'), (messages[0]['To'], sender(messages[0]['From']), messages[0]['Subject']))
        self.assertIn('An account named VerifySignup was made with this address at https://game.example.org/.', self.mail.raw()[0])
        first = LINK.search(self.mail.raw()[0]).group(1)
        # A wrong password gets the usual refusal; the right one, "Confirm your email address first".
        client, status, location = self.sign_in('VerifySignup', 'Not the synthetic password')
        self.assertEqual((303, 'index.php'), (status, location))
        self.assertExpired(client.request('account.php?op=resend'), 'no grant after a wrong password')
        client, status, location = self.sign_in('VerifySignup', PASSWORD)
        self.assertEqual((303, 'account.php?op=resend'), (status, location))
        status, headers, page = client.request('account.php?op=resend')
        self.assertPage(status, headers, page)
        self.assertIn('Confirm your email address first', said(page))
        self.assertIn('The account VerifySignup can sign in once its email address is confirmed.', said(page))
        self.assertEqual('0', self.query('SELECT loggedin FROM accounts WHERE acctid=?', [acctid])[0]['loggedin'])
        # Without the grant (another browser), nothing; with it and CSRF, a new link replaces the first.
        self.assertExpired(Client(self.port).request('account.php?op=resend'), 'another browser')
        self.assertEqual(403, client.request('account.php?op=resend', {})[0])
        status, headers, page = client.request('account.php?op=resend', {'csrf_token': CSRF.search(page).group(1)})
        self.assertPage(status, headers, page)
        self.assertIn('A new link is on its way to the address you signed up with.', said(page))
        self.assertEqual(2, len(self.mail.raw()))
        second = LINK.search(self.mail.raw()[1]).group(1)
        self.assertExpired(Client(self.port).request('account.php?op=open&t=' + first), 'the replaced link')
        # The link: a 303 to the confirm page, which names the account and the address; opening it changes nothing.
        mailbox = Client(self.port)
        self.assertEqual('account.php?op=confirm', self.open_link(mailbox, second))
        status, headers, page = mailbox.request('account.php?op=confirm')
        self.assertPage(status, headers, page)
        self.assertIn('Confirm verifysignup@example.org as the email address of the account VerifySignup. Nothing changes until you press Confirm.', said(page))
        self.assertNotIn(second, page)
        self.assertEqual(('verifysignup@example.org', '', 'rz-pending'), self.address(acctid))
        self.assertEqual(403, mailbox.request('account.php?op=confirm', {})[0])
        status, headers, page = mailbox.request('account.php?op=confirm', {'csrf_token': CSRF.search(page).group(1)})
        self.assertPage(status, headers, page)
        self.assertIn('The address verifysignup@example.org is now verified for the account VerifySignup.', said(page))
        self.assertIn('The account can sign in now.', said(page))
        self.assertEqual(('verifysignup@example.org', 'verifysignup@example.org', ''), self.address(acctid))
        self.assertExpired(mailbox.request('account.php?op=confirm'), 'the grant is gone once confirmed')
        self.assertExpired(Client(self.port).request('account.php?op=open&t=' + second), 'the used link')
        # Now it signs in.
        _, status, location = self.sign_in('VerifySignup', PASSWORD)
        self.assertEqual((303, 'village.php'), (status, location))
        self.assertNoSecret([first, second])
        # T16: sign-ups are limited per requester (5 an hour): the sixth from this address gets 429 and no account. Since
        # maintenance task 4 the refusal says how long to wait (Retry-After too) and that nothing was changed.
        self.query('DELETE FROM account_mail_log')
        for _ in range(5):
            self.query("INSERT INTO account_mail_log (date,purpose,acctid,addresskey,requesterkey,result) VALUES (NOW(),'signup',0,'','127.0.0.1','counted')")
        _, _, form = visitor.request('create.php')
        status, headers, page = visitor.request('create.php?op=create', {'csrf_token': CSRF.search(form).group(1), 'name': 'VerifySignupSix', 'pass1': PASSWORD,
                                                                         'pass2': PASSWORD, 'email': 'verifysignupsix@example.org', 'sex': '0'})
        self.assertEqual(429, status)
        wait = int(headers['Retry-After'])
        self.assertTrue(3000 <= wait <= 3600, wait)
        self.assertIn('Your account was not created: too many accounts were made from your address in the last hour. Try again in '
                      + str((wait + 59) // 60) + ' minutes. Nothing was changed.', said(page))
        self.assertEqual([], self.query("SELECT acctid FROM accounts WHERE login='VerifySignupSix'"))
        self.assertEqual('', self.error_log.read_text(errors='replace').strip())

    def test_signups_are_limited_in_every_mode(self):
        # Maintenance task 4 (Jim's decision J3): sign-ups were limited per requester only while new players had to confirm
        # their address (T16, above). Every sign-up is now counted, and the limit (signup_hourly, 5 an hour from one address)
        # holds in every mode: with account mail off, as the game is installed, and with it on and no confirmation asked.
        # The refusal is create.php's own page with its sign-in link, as before; no account is made and nothing is stored but
        # the refusal's own log row.
        def signup(visitor, login):
            _, _, form = visitor.request('create.php')
            return visitor.request('create.php?op=create', {'csrf_token': CSRF.search(form).group(1), 'name': login, 'pass1': PASSWORD,
                                                            'pass2': PASSWORD, 'email': '', 'sex': '0'})
        def logged():
            return [(r['result'], r['requesterkey'], int(r['acctid'])) for r in self.query(
                "SELECT result,requesterkey,acctid FROM account_mail_log WHERE purpose='signup' ORDER BY eventid")]
        def refused(login):
            accounts = self.query('SELECT COUNT(*) AS n FROM accounts')[0]['n']
            status, headers, body = signup(visitor, login)
            self.assertPage(status, headers, body, 429)
            wait = int(headers['Retry-After'])
            self.assertTrue(3000 <= wait <= 3600, wait)
            self.assertIn('Your account was not created: too many accounts were made from your address in the last hour. Try again in '
                          + str((wait + 59) // 60) + ' minutes. Nothing was changed.', said(body))
            # create.php's own way on, its sign-in link, as before.
            self.assertRegex(body, r'<a href="index\.php(?:\?c=[0-9a-z-]+)?"[^>]*class="rz-navitem nav"')
            self.assertEqual([], self.query('SELECT acctid FROM accounts WHERE login=?', [login]))
            self.assertEqual(accounts, self.query('SELECT COUNT(*) AS n FROM accounts')[0]['n'])
            self.assertEqual(('limited', '127.0.0.1', 0), logged()[-1])
        # Account mail off, as installed: five sign-ups from this address are made, each counted; the sixth is refused.
        self.setting('account_mail', '0')
        visitor = Client(self.port)
        made = []
        for n in range(1, 6):
            # Each sign-up signs its new account in (maintenance task 89, issue #105), so each is its own visit.
            status, headers, body = signup(Client(self.port), f'VerifyLimit{n}')
            self.assertEqual((303, 'village.php'), (status, headers.get('Location')), text(body)[:500])
            made.append(int(self.query('SELECT acctid FROM accounts WHERE login=?', [f'VerifyLimit{n}'])[0]['acctid']))
        self.assertEqual([('counted', '127.0.0.1', acctid) for acctid in made], logged())
        refused('VerifyLimit6')
        # Account mail on, with no confirmation asked: the same limit on the same count.
        self.on()
        self.assertEqual('0', self.query("SELECT value FROM settings WHERE setting='requirevalidemail'")[0]['value'])
        for _ in range(5):
            self.query("INSERT INTO account_mail_log (date,purpose,acctid,addresskey,requesterkey,result) VALUES (NOW(),'signup',0,'','127.0.0.1','counted')")
        refused('VerifyLimit7')
        # The limit is the bounded Game Settings value: at 6 one more is made.
        self.setting('signup_hourly', '6')
        status, headers, body = signup(Client(self.port), 'VerifyLimit7')
        self.assertEqual((303, 'village.php'), (status, headers.get('Location')), text(body)[:500])
        self.assertEqual('counted', logged()[-1][0])
        self.assertEqual('', self.error_log.read_text(errors='replace').strip())

    # Maintenance task 89 (issue #105): a sign-up signs the new player in ------------------------------------------------

    def session_id(self, client):
        return next((cookie.value for cookie in client.jar if cookie.name == 'PHPSESSID'), None)

    def sign_up(self, visitor, login, **extra):
        """The sign-up form, pressed with its own token: (status, headers, body, the POSTed fields)."""
        _, _, form = visitor.request('create.php')
        fields = {'csrf_token': CSRF.search(form).group(1), 'name': login, 'pass1': PASSWORD, 'pass2': PASSWORD, 'email': '', 'sex': '0', **extra}
        return (*visitor.request('create.php?op=create', fields), fields)

    def test_a_signup_signs_the_new_player_in_by_the_sign_in_path(self):
        def files():
            return {path.name[5:] for path in self.sessions.iterdir() if path.name.startswith('sess_')}
        visitor = Client(self.port)
        self.assertIsNone(self.session_id(visitor))
        earlier = files()
        status, headers, body, fields = self.sign_up(visitor, 'VerifySignedIn')
        self.assertEqual((303, 'village.php'), (status, headers.get('Location')), text(body)[:500])
        row = self.query("SELECT acctid,loggedin,authversion,laston FROM accounts WHERE login='VerifySignedIn'")[0]
        acctid = int(row['acctid'])
        self.made.append(acctid)
        # The sign-in's own marks: logged in, a new auth version (which revokes every earlier session), a session of its own.
        self.assertEqual(('1', 1), (str(row['loggedin']), int(row['authversion'])))
        session = self.session_id(visitor)
        self.assertIsNotNone(session)
        self.assertEqual(earlier | {session}, files())
        # The first game page: the village (or the new day a new player starts with), no sign-in form, no error.
        status, headers, page = visitor.request('village.php')
        while status in (301, 302, 303):
            status, headers, page = visitor.request(headers['Location'])
        self.assertEqual(200, status, text(page)[:800])
        self.assertNotRegex(page, ERROR)
        self.assertNotIn("action='login.php'", page)
        self.assertIn('Farmboy VerifySignedIn', text(page))
        # A replayed sign-up signs no one in: from the same visit the signed-in player is sent back (forced navigation) or the form token is refused (403); from
        # a visit that still holds the cookies the form was shown with, the name is taken (400). Nothing changes.
        before = self.query('SELECT loggedin,authversion FROM accounts WHERE acctid=?', [acctid])
        status, headers, _ = visitor.request('create.php?op=create', fields)
        self.assertIn(status, (302, 403))
        self.assertNotEqual('village.php', headers.get('Location'))
        replay = Client(self.port)
        _, _, form = replay.request('create.php')
        status, headers, body = replay.request('create.php?op=create', {**fields, 'csrf_token': CSRF.search(form).group(1)})
        self.assertEqual(400, status)
        self.assertIn('Someone already has that character name.', said(body))
        self.assertNotIn('Location', headers)
        self.assertIsNone(self.session_id(replay))
        self.assertEqual(before, self.query('SELECT loggedin,authversion FROM accounts WHERE acctid=?', [acctid]))
        # A signed-in player cannot sign up another account at all: forced navigation sends the visit back.
        status, headers, _ = visitor.request('create.php')
        self.assertEqual((302, 'badnav.php'), (status, re.sub(r'\?c=[0-9a-z-]+$', '', headers.get('Location', ''))))
        self.assertEqual(session, self.session_id(visitor))

    def test_a_signup_that_must_confirm_its_address_is_not_signed_in(self):
        self.setting('requirevalidemail', '1')
        visitor = Client(self.port)
        status, headers, body, _ = self.sign_up(visitor, 'VerifyConfirmFirst', email='verifyconfirmfirst@example.org')
        self.assertPage(status, headers, body)
        self.assertIn('Check your inbox for a link to confirm your address.', said(body))
        row = self.query("SELECT acctid,loggedin,authversion,emailvalidation FROM accounts WHERE login='VerifyConfirmFirst'")[0]
        self.made.append(int(row['acctid']))
        self.assertEqual(('0', 0, 'rz-pending'), (str(row['loggedin']), int(row['authversion']), row['emailvalidation']))
        self.assertIsNone(self.session_id(visitor))
        status, _, page = visitor.request('village.php')
        self.assertIn(status, (302, 303))
        _, _, home = visitor.request('home.php')
        self.assertIn("action='login.php'", home)
        self.wait_for_mail(1)

    def test_a_signup_over_the_sign_in_limit_is_made_but_not_signed_in(self):
        first = int(self.query('SELECT COALESCE(MAX(eventid),0) AS n FROM faillog')[0]['n'])
        try:
            # The address has failed as often as signin_fail_address (20 by default) lets it in 15 minutes.
            for _ in range(20):
                self.query("INSERT INTO faillog (date,post,ip,acctid,id) VALUES (NOW(),'invalid_credentials','127.0.0.1',0,?)", ['0' * 32])
            visitor = Client(self.port)
            status, headers, body, _ = self.sign_up(visitor, 'VerifyThrottled')
            self.assertPage(status, headers, body)
            self.assertRegex(said(body), r'Your account was created\. Return to the login page to sign in\. You were not signed in\. '
                                         r'Too many attempts\. Try again in 1[45] minutes\.')
            row = self.query("SELECT acctid,loggedin,authversion FROM accounts WHERE login='VerifyThrottled'")[0]
            self.made.append(int(row['acctid']))
            self.assertEqual(('0', 0), (str(row['loggedin']), int(row['authversion'])))
            self.assertIsNone(self.session_id(visitor))
            # The refused sign-in is logged as login.php logs one, with the same word and no account.
            self.assertEqual(['signin_throttled'], [r['post'] for r in self.query(
                "SELECT post FROM faillog WHERE eventid>? AND post='signin_throttled'", [first])])
        finally:
            self.query('DELETE FROM faillog WHERE eventid>?', [first])

    def test_account_mail_off_leaves_today_behavior(self):
        # requirevalidemail stored as 1 reads as off while account mail is off: sign-up makes an ordinary account.
        self.setting('requirevalidemail', '1')
        self.setting('account_mail', '0')
        visitor = Client(self.port)
        _, _, form = visitor.request('create.php')
        # Maintenance task 77 (issue #108): the game does not ask for an address, so the form has no Email field.
        self.assertNotIn('name="email"', form)
        status, headers, body = visitor.request('create.php?op=create', {'csrf_token': CSRF.search(form).group(1), 'name': 'VerifyOffSignup', 'pass1': PASSWORD,
                                                                        'pass2': PASSWORD, 'email': '', 'sex': '0'})
        # The sign-up signs the new account in (maintenance task 89, issue #105).
        self.assertEqual((303, 'village.php'), (status, headers.get('Location')), text(body)[:500])
        acctid = int(self.query("SELECT acctid FROM accounts WHERE login='VerifyOffSignup'")[0]['acctid'])
        self.made.append(acctid)
        self.assertEqual(('', '', ''), self.address(acctid))
        self.assertEqual([], self.mail.raw())
        # A pending sign-up can sign in while account mail is off.
        pending = self.account('VerifyOffPending', emailvalidation='rz-pending')
        client, status, location = self.sign_in('VerifyOffPending', PASSWORD)
        self.assertEqual((303, 'village.php'), (status, location))
        # No prompt, no Verify button; Preferences says recovery is not available, and a change takes effect at once,
        # with the current password only.
        status, headers, village = self.page(client, pending, 'village.php')
        self.assertPage(status, headers, village)
        self.assertNotIn(PROMPT, said(village))
        self.assertNotIn('rz-verify-prompt', village)
        nav = re.search(r'href="(prefs\.php\?c=\d+-\d{6})"', village).group(1)
        status, headers, prefs = client.request(nav)
        self.assertPage(status, headers, prefs)
        self.assertIn(OFF, said(prefs))
        self.assertNotIn('Verify my address', prefs)
        self.assertNotIn('name="email"', prefs)
        hidden = fields(prefs, 'prefs.php?op=changeemail')
        status, headers, page = client.request('prefs.php?op=changeemail', {**hidden, 'newemail': 'verifyoff-new@example.org', 'emailpassword': 'Not the synthetic password'})
        self.assertPage(status, headers, page)
        self.assertIn('Address change rejected. Check your current password.', said(page))
        self.assertEqual(('verifyoffpending@example.org', '', 'rz-pending'), self.address(pending))
        # The old form's email field, posted as 1.1.2's form did, is never read (F2).
        _, _, prefs = self.page(client, pending, 'prefs.php')
        status, _, _ = client.request('prefs.php?op=save', {'csrf_token': CSRF.search(prefs).group(1), 'email': 'verifyoff-stolen@example.org'})
        self.assertEqual(200, status)
        self.assertEqual(('verifyoffpending@example.org', '', 'rz-pending'), self.address(pending))
        _, _, prefs = self.page(client, pending, 'prefs.php')
        hidden = fields(prefs, 'prefs.php?op=changeemail')
        status, headers, page = client.request('prefs.php?op=changeemail', {**hidden, 'newemail': 'verifyoff-new@example.org', 'emailpassword': PASSWORD})
        self.assertPage(status, headers, page)
        self.assertIn('Your email address has been changed. It is not verified.', said(page))
        self.assertEqual(('verifyoff-new@example.org', '', 'rz-pending'), self.address(pending))
        self.assertEqual([], self.mail.raw())
        self.assertEqual('', self.error_log.read_text(errors='replace').strip())

    def test_preferences_verify_and_the_prompt(self):
        acctid = self.account('VerifyPrefs')
        client, status, _ = self.sign_in('VerifyPrefs', PASSWORD)
        self.assertEqual(303, status)
        status, headers, village = self.page(client, acctid, 'village.php')
        self.assertPage(status, headers, village)
        self.assertIn(PROMPT, said(village))
        nav = re.search(r'href="(prefs\.php\?c=\d+-\d{6})"', village).group(1)
        self.assertIn('<a href="' + nav + '">Verify it in Preferences</a>', village)
        # Preferences: the address, not verified, and the Verify button (POST, CSRF, action token).
        status, headers, prefs = client.request(nav)
        self.assertPage(status, headers, prefs)
        self.assertIn('Your address is verifyprefs@example.org, not verified.', said(prefs))
        hidden = fields(prefs, 'prefs.php?op=verifyemail')
        self.assertEqual({'csrf_token', 'action_token'}, set(hidden))
        self.assertEqual(403, client.request('prefs.php?op=verifyemail', {'action_token': hidden['action_token']})[0])
        status, headers, page = client.request('prefs.php?op=verifyemail', hidden)
        self.assertPage(status, headers, page)
        self.assertIn('A link to confirm your address is on its way to it.', said(page))
        self.assertEqual(409, client.request('prefs.php?op=verifyemail', hidden)[0], 'the action token is used once')
        self.assertEqual(1, len(self.mail.raw()))
        token = LINK.search(self.mail.raw()[0]).group(1)
        # Opened in the same browser, signed in as the account: the confirm page, then the address is verified.
        self.assertEqual('account.php?op=confirm', self.open_link(client, token))
        status, headers, page = client.request('account.php?op=confirm')
        self.assertPage(status, headers, page)
        status, headers, page = client.request('account.php?op=confirm', {'csrf_token': CSRF.search(page).group(1)})
        self.assertPage(status, headers, page)
        self.assertIn('Password recovery by email works for it.', said(page))
        self.assertNotIn('The account can sign in now.', said(page))
        self.assertEqual(('verifyprefs@example.org', 'verifyprefs@example.org', ''), self.address(acctid))
        # Verified: no prompt.
        status, headers, village = self.page(client, acctid, 'village.php')
        self.assertPage(status, headers, village)
        self.assertNotIn(PROMPT, said(village))
        # Another account, signed in elsewhere, gets "Sign out first" for a link of this one.
        other = self.account('VerifyPrefsOther')
        client2, _, _ = self.sign_in('VerifyPrefsOther', PASSWORD)
        self.query("UPDATE accounts SET emailverified='' WHERE acctid=?", [acctid])
        status, _, prefs = self.page(client, acctid, 'prefs.php')
        status, _, page = client.request('prefs.php?op=verifyemail', fields(prefs, 'prefs.php?op=verifyemail'))
        token2 = LINK.search(self.mail.raw()[-1]).group(1)
        self.assertEqual('account.php?op=confirm', self.open_link(client2, token2))
        status, headers, page = client2.request('account.php?op=confirm')
        self.assertPage(status, headers, page)
        self.assertIn('Sign out first', said(page))
        self.assertEqual(('verifyprefs@example.org', '', ''), self.address(acctid))
        # Dismiss: POST and CSRF; it stays dismissed for that address, and shows again after the address changes.
        status, headers, village = self.page(client2, other, 'village.php')
        self.assertIn(PROMPT, said(village))
        dismiss = fields(village, 'prefs.php?op=dismissverify')
        self.assertEqual({'csrf_token'}, set(dismiss))
        self.assertEqual(403, client2.request('prefs.php?op=dismissverify', {})[0])
        self.assertEqual(403, client2.request('prefs.php?op=dismissverify')[0], 'GET')
        status, headers, page = client2.request('prefs.php?op=dismissverify', dismiss)
        self.assertPage(status, headers, page)
        self.assertIn('The reminder is hidden until your address changes.', said(page))
        for _ in range(2):
            status, headers, village = self.page(client2, other, 'village.php')
            self.assertPage(status, headers, village)
            self.assertNotIn(PROMPT, said(village))
        self.query("UPDATE accounts SET emailaddress='verifyprefsother-new@example.org' WHERE acctid=?", [other])
        status, headers, village = self.page(client2, other, 'village.php')
        self.assertIn(PROMPT, said(village))
        # Never while account mail is off.
        self.setting('account_mail', '0')
        status, headers, village = self.page(client2, other, 'village.php')
        self.assertPage(status, headers, village)
        self.assertNotIn(PROMPT, said(village))
        self.assertNoSecret([token, token2])
        self.assertEqual('', self.error_log.read_text(errors='replace').strip())

    def test_email_change_needs_password_and_confirmation(self):
        acctid = self.account('VerifyChange', emailverified='verifychange@example.org')
        client, status, _ = self.sign_in('VerifyChange', PASSWORD)
        self.assertEqual(303, status)
        # F2 through 1.1.2's route: the preferences save, with an `email` field and no current password, changes
        # nothing, with account mail off and on.
        for mode in ['0', '1']:
            with self.subTest(account_mail=mode):
                self.setting('account_mail', mode)
                _, _, prefs = self.page(client, acctid, 'prefs.php')
                client.request('prefs.php?op=save', {'csrf_token': CSRF.search(prefs).group(1), 'email': 'verifychange-f2@example.org'})
                self.assertEqual(('verifychange@example.org', 'verifychange@example.org', ''), self.address(acctid))
        self.assertEqual([], self.mail.raw())
        status, headers, prefs = self.page(client, acctid, 'prefs.php')
        self.assertPage(status, headers, prefs)
        self.assertIn('Your address is verifychange@example.org, verified.', said(prefs))
        self.assertNotIn('Verify my address', prefs)
        hidden = fields(prefs, 'prefs.php?op=changeemail')
        # F2: without the current password, nothing is sent and nothing changes.
        for wrong in ['', 'Not the synthetic password']:
            status, headers, page = client.request('prefs.php?op=changeemail', {**hidden, 'newemail': 'verifychange-new@example.org', 'emailpassword': wrong})
            self.assertPage(status, headers, page)
            self.assertIn('Address change rejected. Check your current password.', said(page))
            hidden = fields(page, 'prefs.php?op=changeemail')
        self.assertEqual([], self.mail.raw())
        status, headers, page = client.request('prefs.php?op=changeemail', {**hidden, 'newemail': 'verifychange-new@example.org', 'emailpassword': PASSWORD})
        self.assertPage(status, headers, page)
        self.assertIn('A link to confirm the new address is on its way to it. Your address changes only when you open the link and confirm it.', said(page))
        self.assertIn('A change of address is waiting: open the link mailed to the new address to confirm it.', said(page))
        self.assertEqual(('verifychange@example.org', 'verifychange@example.org', ''), self.address(acctid), 'nothing changes before the confirmation')
        messages = {m['To']: m for m in self.mail.messages()}
        raws = {m['To']: r for m, r in zip(self.mail.messages(), self.mail.raw())}
        self.assertEqual({'verifychange-new@example.org', 'verifychange@example.org'}, set(messages))
        self.assertEqual('Confirm your new email address', messages['verifychange-new@example.org']['Subject'])
        self.assertEqual('A change of your email address was requested', messages['verifychange@example.org']['Subject'])
        token = LINK.search(raws['verifychange-new@example.org']).group(1)
        # The confirmation, from the new address's mailbox in another browser.
        mailbox = Client(self.port)
        self.assertEqual('account.php?op=confirm', self.open_link(mailbox, token))
        status, headers, page = mailbox.request('account.php?op=confirm')
        self.assertPage(status, headers, page)
        self.assertIn('Make verifychange-new@example.org the email address of the account VerifyChange. The address changes only when you press Confirm.', said(page))
        self.mail.clear()
        status, headers, page = mailbox.request('account.php?op=confirm', {'csrf_token': CSRF.search(page).group(1)})
        self.assertPage(status, headers, page)
        self.assertIn('The email address of the account VerifyChange is now verifychange-new@example.org, and it is verified.', said(page))
        self.assertEqual(('verifychange-new@example.org', 'verifychange-new@example.org', ''), self.address(acctid))
        # The second notice goes to the old address after the page.
        self.wait_for_mail(1)
        messages = self.mail.messages()
        self.assertEqual([('verifychange@example.org', 'Your email address was changed')], [(m['To'], m['Subject']) for m in messages])
        notices = [raws['verifychange@example.org'], self.mail.raw()[0]]
        for notice in notices:
            body = notice.split('\n\n', 1)[1] if '\n\n' in notice else notice.split('\r\n\r\n', 1)[1]
            self.assertNotIn('verifychange-new', body)
            self.assertNotIn('http', body)
            self.assertNotIn('op=open', body)
        # A stale authversion kills a change link: a new request, then a sign-in, then the link.
        status, _, prefs = self.page(client, acctid, 'prefs.php')
        self.mail.clear()
        client.request('prefs.php?op=changeemail', {**fields(prefs, 'prefs.php?op=changeemail'), 'newemail': 'verifychange-third@example.org', 'emailpassword': PASSWORD})
        token2 = LINK.search([r for m, r in zip(self.mail.messages(), self.mail.raw()) if m['To'] == 'verifychange-third@example.org'][0]).group(1)
        self.sign_in('VerifyChange', PASSWORD)
        self.assertExpired(Client(self.port).request('account.php?op=open&t=' + token2), 'after a sign-in')
        self.assertEqual(('verifychange-new@example.org', 'verifychange-new@example.org', ''), self.address(acctid))
        self.assertNoSecret([token, token2, PASSWORD])  # and the current password the change needed
        self.assertEqual('', self.error_log.read_text(errors='replace').strip())

    def test_requirevalidemail_in_game_settings(self):
        self.query('UPDATE accounts SET superuser=superuser|? WHERE acctid=?', [1 | 128, self.admin])
        self.setting('account_mail', '0')
        admin, status, _ = self.sign_in(ADMIN, ADMIN_PASSWORD)
        self.assertEqual(303, status)
        status, headers, body = self.page(admin, self.admin, 'staff/configuration.php')
        self.assertPage(status, headers, body)
        # Maintenance task 11: a row of its group, with the reason and a link to the Account mail page in its help.
        locked = re.search(r'<div class="rz-set rz-set-locked" id="rz-row-requirevalidemail"><div class="rz-set-text"><label class="rz-set-label" for="rz-set-requirevalidemail">'
                           r'Sign-ups confirm their address by mail</label><p class="rz-set-help" id="[^"]+">(.+?)</p><p class="rz-set-key"><code>requirevalidemail</code></p></div>'
                           r'<div class="rz-set-control"><select id="rz-set-requirevalidemail" disabled[^>]*><option selected>No</option></select>'
                           r'<span class="rz-set-state">Locked</span></div></div>', body)
        self.assertIsNotNone(locked, 'requirevalidemail is not shown locked while account mail is off')
        self.assertIn('Turn on account mail first', locked.group(1))
        self.assertIn(' <a href="staff/configuration.php?op=accountmail">Open the Account mail page</a>.', locked.group(1))
        # Phase 6 task 16 (R2): the note links "Mail" in the host guide, online at this version's tag (main for a -dev
        # version, Phase 6 task 34).
        self.assertIn('See <a href="' + host_guide_url() + '#11-mail">', locked.group(1))
        self.assertIn('/docs/HOST-GUIDE.md#11-mail">&quot;Mail&quot; in the host guide</a>.', locked.group(1))
        self.assertNotIn('name="requirevalidemail"', body)
        # With account mail on: a setting like any other, which saves.
        self.setting('account_mail', '1')
        status, headers, body = self.page(admin, self.admin, 'staff/configuration.php')
        self.assertPage(status, headers, body)
        self.assertRegex(body, r'<select name="requirevalidemail"[^>]*>')
        self.assertNotIn('rz-locked-requirevalidemail', body)
        self.assertNotIn('rz-set rz-set-locked" id="rz-row-requirevalidemail"', body)
        form = re.search(r'<form method="POST" data-rz-settings-form action="staff/configuration\.php\?op=save">(.*?)</form>', body, re.S).group(1)
        data = dict(re.findall(r'<input type="hidden" name="([a-z_]+)" value="([^"]*)"', form))
        for name, value in re.findall(r'<input name="([^"]+)" value="([^"]*)"', form):
            data[name] = html.unescape(value)
        for select in re.finditer(r'<select name="([^"]+)"[^>]*>(.*?)</select>', form, re.S):
            chosen = re.search(r'<option value="([^"]*)" selected>', select.group(2)) or re.search(r'<option value="([^"]*)"', select.group(2))
            data[select.group(1)] = html.unescape(chosen.group(1))
        # As a browser reads a text box: a new line just after its start tag is not part of the value.
        for name, value in re.findall(r'<textarea name="([^"]+)"[^>]*>(.*?)</textarea>', form, re.S):
            value = html.unescape(value)
            data[name] = value[1:] if value.startswith('\n') else value
        data['requirevalidemail'] = '1'
        self.allow(self.admin, 'staff/configuration.php?op=save')
        status, headers, page = admin.request('staff/configuration.php?op=save', data)
        self.assertPage(status, headers, page)
        self.assertEqual([{'value': '1'}], self.query("SELECT value FROM settings WHERE setting='requirevalidemail'"))
        _, _, form = Client(self.port).request('create.php')
        self.assertIn('A link to confirm your address is mailed to it.', said(form))
        # A new serverurl turns account mail off in effect: requirevalidemail reads off and is locked again.
        self.setting('serverurl', 'https://other.example.org/')
        _, _, form = Client(self.port).request('create.php')
        self.assertNotIn('A link to confirm your address is mailed to it.', said(form))
        status, headers, body = self.page(admin, self.admin, 'staff/configuration.php')
        self.assertRegex(body, r'(?s)Sign-ups confirm their address by mail</label>.*?<select id="rz-set-requirevalidemail" disabled[^>]*><option selected>No</option>')
        self.assertEqual('', self.error_log.read_text(errors='replace').strip())

    def test_unconfirmed_signup_is_removed_by_maintenance(self):
        # Cleanup goes through expiretrashacct: a sign-up never confirmed has never signed in (laston = regdate). The
        # pending account is made the way a player makes one, through the sign-up form with requirevalidemail on.
        self.setting('requirevalidemail', '1')
        visitor = Client(self.port)
        _, _, form = visitor.request('create.php')
        status, headers, body = visitor.request('create.php?op=create', {'csrf_token': CSRF.search(form).group(1), 'name': 'VerifyTrash', 'pass1': PASSWORD,
                                                                        'pass2': PASSWORD, 'email': 'verifytrash@example.org', 'sex': '0'})
        self.assertPage(status, headers, body)
        self.assertIn('Check your inbox', said(body))
        pending = int(self.query("SELECT acctid FROM accounts WHERE login='VerifyTrash'")[0]['acctid'])
        self.made.append(pending)
        self.assertEqual('rz-pending', self.address(pending)[2])
        played = self.account('VerifyTrashPlayed', emailvalidation='rz-pending')
        self.query('UPDATE accounts SET regdate=DATE_SUB(NOW(),INTERVAL 2 DAY), laston=regdate WHERE acctid=?', [pending])
        self.query('UPDATE accounts SET regdate=DATE_SUB(NOW(),INTERVAL 2 DAY), laston=DATE_SUB(NOW(),INTERVAL 1 DAY) WHERE acctid=?', [played])
        protected = self.query('SELECT acctid,superuser FROM accounts WHERE acctid NOT IN (?,?)', [pending, played])
        try:
            self.query('UPDATE accounts SET superuser=superuser|? WHERE acctid NOT IN (?,?)', [NO_ACCOUNT_EXPIRATION, pending, played])
            for name, value in [('last_char_expire', '2000-01-01 00:00:00'), ('expireoldacct', '45'), ('expirenewacct', '10'), ('expiretrashacct', '1')]:
                self.setting(name, value)
            self.query("DELETE FROM settings WHERE setting='maintenance_day' OR setting LIKE 'mh:%'")
            result = subprocess.run([self.php, *self.mail.args(), 'cron.php'], cwd=self.tree, capture_output=True, text=True, timeout=120,
                                    env=dict(os.environ, LOGD_DBCONNECT=str(self.config)))
            self.assertEqual(0, result.returncode, result.stdout[-1000:] + result.stderr[-1000:])
            self.assertEqual([], self.query('SELECT acctid FROM accounts WHERE acctid=?', [pending]))
            self.assertEqual(1, len(self.query('SELECT acctid FROM accounts WHERE acctid=?', [played])))
        finally:
            for row in protected:
                self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [row['superuser'], row['acctid']])
            self.query("DELETE FROM settings WHERE setting='maintenance_day' OR setting LIKE 'mh:%'")


if __name__ == '__main__':
    unittest.main()
