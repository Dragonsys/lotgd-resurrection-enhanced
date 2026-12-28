"""The compatible list's download through daily maintenance (maintenance task 57, issue #20). cron.php, as a host's
scheduler runs it, downloads the list and its signature from a local HTTPS server (release_server.py, answering by
path), as it would from GitHub: a list signed with the key the configuration file names, which passes every rule, is
kept for the versions it adds to the bundled list; a bad signature, a missing signature, a list that breaks a rule or an
answer that cannot be trusted is a failed run with its stage, and keeps what an earlier run kept; with the setting off,
daily maintenance makes no connection.

Nothing leaves the machine: the server listens on 127.0.0.1, with a CA and certificates made for the class
(tests/support/smtp_certificates.php) and a signing key made for the class, and the configuration file names all three
(COMPATIBLE_LIST_URL, COMPATIBLE_LIST_CAFILE, COMPATIBLE_LIST_PUBLIC_KEY). The game runs on a symlinked copy of the tree
with its own configuration file, on the installed test database the shard's install left; the class puts back every
setting it changes, empties the compatible_list table it found empty, and the update check stays off throughout.
"""
import base64
import json
import os
from pathlib import Path
import re
import socket
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php, PHP_STRICT, php_json, php_output  # noqa: E402
import mail_capture  # noqa: E402
from release_server import ReleaseTestServer, text_answer  # noqa: E402

PATH = '/Dragonsys/lotgd-modules/master/compatible-modules-2.json'
PREFIX = b'Dragonsys/lotgd-modules compatible-modules-2.json\n'
# The format 1 list's signature is made for that list's own file name; the game, from 2.0.0 on, reads the -2 file.
PREFIX_FORMAT_1 = b'Dragonsys/lotgd-modules compatible-modules.json\n'
SETTINGS = ('modlist_update', 'modlist_update_last', 'update_check', 'update_check_last',
            'maintenance_day', 'maintenance_last_run')
LOG_LINE = re.compile(r'\A\[[^\]]+\] (.*)\Z')
COMMIT = '0123456789abcdef0123456789abcdef01234567'


def entry(module, version, digest='a' * 64):
    return {'version': version, 'commit': COMMIT, 'min_game': '1.5.0', 'files': {f'modules/{module}.php': digest}}


class CompatibleListUpdateHttpTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-compatible-list-')
        work = Path(cls.work.name)
        cls.certs = work / 'certs'
        cls.certs.mkdir()
        made = subprocess.run([cls.php, str(ROOT / 'tests/support/smtp_certificates.php'), str(cls.certs)], capture_output=True, text=True, timeout=60)
        if made.returncode != 0 or made.stdout.strip() != 'ok':
            raise RuntimeError('The test certificates were not made: ' + made.stdout + made.stderr)
        # The class's own signing key (never the shipped one): its secret half signs, the configuration file names the
        # public half.
        pair = php_json(subprocess.run([cls.php, '-r', PHP_STRICT + '$p = sodium_crypto_sign_keypair(); echo json_encode(['
                                        'base64_encode(sodium_crypto_sign_secretkey($p)), base64_encode(sodium_crypto_sign_publickey($p))]);'],
                                       capture_output=True, text=True, timeout=60), 'Key pair')
        cls.secret, cls.public = pair
        cls.database = {'DB_HOST': host, 'DB_USER': os.environ['RESURRECTION_TEST_DB_USER'], 'DB_PASS': os.environ['RESURRECTION_TEST_DB_PASSWORD'],
                        'DB_NAME': 'resurrection_test', 'DB_PREFIX': '', 'DB_USEDATACACHE': 0, 'DB_DATACACHEPATH': ''}
        cls.config = work / 'dbconnect.php'
        # A local port that is bound and never listens: named whenever a test names no server of its own, so a run by
        # mistake could never reach GitHub. The update check, off for the suite, is pointed at it too.
        cls.refusing = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        cls.refusing.bind(('127.0.0.1', 0))
        cls.write_config()
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for item in ROOT.iterdir():
            if item.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'}:
                os.symlink(item, cls.tree / item.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'opcache.enable=0', *cls.mail.args()]
        cls.environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
        if [row['value'] for row in cls.query("SELECT value FROM settings WHERE setting='update_check'")] != ['0']:
            raise RuntimeError('Fixture invalid: the update check is not off (FreshInstallTest turns it off for the suite)')
        if cls.query('SELECT name FROM compatible_list'):
            raise RuntimeError('Fixture invalid: the compatible_list table is not empty, as a fresh install leaves it')
        cls.saved = {row['setting']: row['value'] for row in cls.query(
            'SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))}
        cls.bundled = json.loads((ROOT / 'lib/compatible-modules.json').read_text())

    @classmethod
    def tearDownClass(cls):
        try:
            for name in SETTINGS:
                cls.query('DELETE FROM settings WHERE setting=?', [name])
                if name in cls.saved:
                    cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, cls.saved[name]])
        finally:
            cls.refusing.close()
            cls.mail.cleanup()
            cls.work.cleanup()

    def setUp(self):
        self.setting('modlist_update_last', None)
        self.query("DELETE FROM compatible_list")
        self.setting('modlist_update', '1')
        self.write_config()
        self.mark = len(self.error_log.read_text(errors='replace'))

    def tearDown(self):
        self.setting('modlist_update', '0')
        self.setting('modlist_update_last', None)
        self.query("DELETE FROM compatible_list")
        self.write_config()

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def write_config(cls, **update):
        """The configuration file: the database values, the class's key, then the values given (none: the refusing
        port, never GitHub)."""
        refusing = f'https://127.0.0.1:{cls.refusing.getsockname()[1]}'
        values = {**cls.database, 'UPDATE_CHECK_URL': refusing + '/repos/a/b/releases/latest', 'COMPATIBLE_LIST_URL': refusing + PATH,
                  'COMPATIBLE_LIST_PUBLIC_KEY': cls.public, **update}

        def literal(value):
            if isinstance(value, int):
                return str(value)
            return "'" + str(value).replace('\\', '\\\\').replace("'", "\\'") + "'"
        lines = ['<?php'] + [f'${name} = {literal(value)};' for name, value in values.items()]
        temporary = cls.config.with_name('dbconnect.php.new')
        temporary.write_text('\n'.join(lines) + '\n')
        os.replace(temporary, cls.config)

    def point_at(self, server):
        self.write_config(COMPATIBLE_LIST_URL=f'https://localhost:{server.port}{PATH}', COMPATIBLE_LIST_CAFILE=str(self.certs / 'ca.pem'))

    def server(self, list_body, signature):
        """A local HTTPS server that answers the list's path with `list_body` and the signature's with `signature`
        (bytes; None: 404)."""
        server = ReleaseTestServer('answer', self.certs / 'localhost.pem', self.certs / 'localhost.key')
        server.answers = {PATH: text_answer(list_body)}
        if signature is not None:
            server.answers[PATH + '.sig'] = text_answer(signature)
        self.point_at(server)
        return server

    def sign(self, body, prefix=PREFIX, secret=None):
        code = PHP_STRICT + ("$in = json_decode(stream_get_contents(STDIN), true); echo base64_encode(sodium_crypto_sign_detached("
                             "base64_decode($in[0]), base64_decode($in[1]))), \"\\n\";")
        result = subprocess.run([self.php, '-r', code], input=json.dumps([base64.b64encode(prefix + body).decode(), secret or self.secret]),
                                capture_output=True, text=True, timeout=60)
        return php_output(result, 'Sign').encode()

    def listing(self, modules):
        """A list: the bundled one with `modules` (name -> entries) added, as lotgd-modules would publish it."""
        data = json.loads(json.dumps(self.bundled))
        for name, entries in modules.items():
            data['modules'][name] = entries + data['modules'].get(name, [])
        return json.dumps(data, indent=2).encode()

    @classmethod
    def query(cls, sql, parameters=()):
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME);"
                " $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);"
                " $rows=db_query($input[0],true,$input[1]); echo json_encode(is_array($rows)?$rows:[],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);")
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], input=json.dumps([sql, list(parameters)]), capture_output=True, text=True,
                                timeout=60, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
        return php_json(result, 'Fixture query')

    def setting(self, name, value):
        self.query('DELETE FROM settings WHERE setting=?', [name])
        if value is not None:
            self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)])

    def value(self, name):
        rows = self.query('SELECT value FROM settings WHERE setting=?', [name])
        return rows[0]['value'] if rows else None

    def last(self):
        raw = self.value('modlist_update_last')
        return json.loads(raw) if raw is not None else None

    def kept(self):
        rows = self.query("SELECT value FROM compatible_list WHERE name='extra'")
        return json.loads(rows[0]['value'])['modules'] if rows else None

    def cron(self):
        """Daily maintenance from the command line (cron.php), as a host's scheduler runs it."""
        done = subprocess.run([*self.arguments, 'cron.php'], cwd=self.tree, capture_output=True, text=True, timeout=120,
                              env=dict(self.environment, LOGD_DBCONNECT=str(self.config)))
        self.assertEqual((0, ''), (done.returncode, done.stderr), done.stdout[-2000:])
        self.assertIn(json.loads(done.stdout)['maintenance'], ('complete', 'already-complete'))

    def due(self):
        """Make the next run due: the last one a day ago."""
        last = self.last()
        if last is not None:
            last['time'] = '2000-01-01 00:00:00'
            self.setting('modlist_update_last', json.dumps(last))

    def logged(self):
        content = self.error_log.read_text(errors='replace')
        lines = [LOG_LINE.match(line).group(1) if LOG_LINE.match(line) else line for line in content[self.mark:].splitlines() if line.strip()]
        self.mark = len(content)
        return lines

    def merged(self):
        """The list the game uses, from the game's own code with the stored settings (as a page has them)."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); require 'src/Version.php'; require 'lib/module_compatibility.php';"
                " $GLOBALS['settings'] = array_column(db_query('SELECT setting,value FROM settings', true, []), 'value', 'setting');"
                " echo json_encode(resurrection_compatible_modules(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);")
        result = subprocess.run([self.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60,
                                env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.config)))
        return php_json(result, 'The list the game uses')

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_a_signed_list_adds_its_new_versions_and_nothing_else(self):
        name = sorted(self.bundled['modules'])[0]
        bundled_version = self.bundled['modules'][name][0]
        changed = dict(bundled_version, files={k: 'f' * 64 for k in bundled_version['files']})
        # A new module, a new version of a bundled one, and the bundled version with other files (not taken).
        data = json.loads(self.listing({'rzlistnew': [entry('rzlistnew', '1.0')]}))
        data['modules'][name] = [entry(name, '99.0', 'e' * 64), changed] + [v for v in data['modules'][name] if v['version'] != changed['version']]
        body = json.dumps(data).encode()
        with self.server(body, self.sign(body)) as server:
            self.cron()
        self.assertEqual(2, server.connections)
        self.assertEqual([['GET', PATH, 'HTTP/1.1'], ['GET', PATH + '.sig', 'HTTP/1.1']], [r[0].split(' ') for r in server.requests])
        last = self.last()
        self.assertEqual(('ok', None, None, 2), (last['result'], last.get('stage'), last.get('reason'), last['added']))
        self.assertEqual({'rzlistnew': [entry('rzlistnew', '1.0')], name: [entry(name, '99.0', 'e' * 64)]}, self.kept())
        merged = self.merged()
        self.assertEqual([entry('rzlistnew', '1.0')], merged['rzlistnew'])
        self.assertEqual(self.bundled['modules'][name] + [entry(name, '99.0', 'e' * 64)], merged[name])
        self.assertEqual([], self.logged())
        # Turned off, the game uses the bundled list alone, and the next maintenance connects nowhere.
        self.setting('modlist_update', '0')
        self.assertNotIn('rzlistnew', self.merged())
        self.assertEqual(self.bundled['modules'][name], self.merged()[name])
        with self.server(body, self.sign(body)) as server:
            self.due()
            self.cron()
        self.assertEqual(0, server.connections)

    def test_a_list_that_cannot_be_trusted_is_a_failed_run_that_keeps_what_was_kept(self):
        kept = {'rzlistkept': [entry('rzlistkept', '1.0')]}
        good = self.listing(kept)
        with self.server(good, self.sign(good)):
            self.cron()
        self.assertEqual(kept, self.kept())
        other = subprocess.run([self.php, '-r', 'echo base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));'],
                               capture_output=True, text=True, timeout=60).stdout
        bad_rule = json.dumps({'format': 1, 'modules': {'dag': [entry('dag', '1.0')]}}).encode()
        wrong = self.listing({'rzlistwrong': [entry('rzlistwrong', '1.0')]})
        cases = [
            ('signature', "the list's signature does not verify", wrong, self.sign(good)),
            ('signature', "the list's signature does not verify", wrong, self.sign(wrong, prefix=b'')),
            ('signature', "the list's signature does not verify", wrong, self.sign(wrong, prefix=PREFIX_FORMAT_1)),
            ('signature', "the list's signature does not verify", wrong, self.sign(wrong, secret=other)),
            ('signature', "the list's signature does not verify", wrong, b'not a signature'),
            ('response', 'the server answered HTTP 404, not 200', wrong, None),
            ('list', 'the list breaks a rule of the compatible list', bad_rule, self.sign(bad_rule)),
            ('list', 'the list breaks a rule of the compatible list', b'not json', self.sign(b'not json')),
        ]
        for stage, reason, body, signature in cases:
            with self.subTest(stage=stage, reason=reason, signature=signature[:20] if signature else None):
                self.due()
                with self.server(body, signature):
                    self.cron()
                last = self.last()
                self.assertEqual(('failed', stage, reason, 1), (last['result'], last['stage'], last['reason'], last['added']))
                self.assertEqual(kept, self.kept(), 'A failed run keeps what an earlier run kept')
                self.assertEqual([f"Resurrection: the compatible list's download failed at the {stage} stage: {reason}."], self.logged())
        self.assertNotIn('rzlistwrong', self.merged())
        self.assertIn('rzlistkept', self.merged())

    def listing_2(self, modules):
        """The format 2 list lotgd-modules publishes as compatible-modules-2.json: the bundled versions, each with its
        source ("converted"), and `modules` (name -> entries) added."""
        data = json.loads(self.listing(modules))
        data['format'] = 2
        for entries in data['modules'].values():
            for each in entries:
                each.setdefault('from', 'converted')
        return data

    def test_a_format_2_list_keeps_its_sources_and_zips_and_stores_them_as_format_2(self):
        zipped = dict(entry('rzlistenh', '1.2.1'), **{'from': 'enhanced', 'zip': {'path': 'enhanced/rzlistenh/rzlistenh.zip', 'sha256': 'c' * 64}})
        converted = dict(entry('rzlistconv', '2.1.0'), **{'from': 'converted'})
        body = json.dumps(self.listing_2({'rzlistenh': [zipped], 'rzlistconv': [converted]}), indent=2).encode()
        with self.server(body, self.sign(body)):
            self.cron()
        last = self.last()
        self.assertEqual(('ok', None, None, 2), (last['result'], last.get('stage'), last.get('reason'), last['added']))
        self.assertEqual({'rzlistconv': [converted], 'rzlistenh': [zipped]}, self.kept())
        stored = json.loads(self.query("SELECT value FROM compatible_list WHERE name='extra'")[0]['value'])
        self.assertEqual(2, stored['format'])
        merged = self.merged()
        self.assertEqual([zipped], merged['rzlistenh'])
        self.assertEqual([converted], merged['rzlistconv'])
        self.assertEqual([], self.logged())
        # An entry of the list that breaks a format 2 rule refuses the whole list: no source, or a zip on a converted entry.
        for why, change in (('no source', lambda e: e.pop('from')),
                            ('a zip on a converted entry', lambda e: e.update({'zip': zipped['zip']}))):
            data = self.listing_2({'rzlistconv': [dict(converted)]})
            change(data['modules']['rzlistconv'][0])
            bad = json.dumps(data).encode()
            with self.subTest(why):
                self.due()
                with self.server(bad, self.sign(bad)):
                    self.cron()
                last = self.last()
                self.assertEqual(('failed', 'list', 'the list breaks a rule of the compatible list'), (last['result'], last['stage'], last['reason']))
                self.assertEqual({'rzlistconv': [converted], 'rzlistenh': [zipped]}, self.kept(), 'A failed run keeps what an earlier run kept')
                self.logged()

    def test_an_answer_too_large_or_not_text_is_refused(self):
        big = b' ' * (1048576 + 1)
        with self.server(big, b''):
            self.cron()
        self.assertEqual(('failed', 'response', 'the response is larger than 1024 KB'), tuple(self.last()[k] for k in ('result', 'stage', 'reason')))
        self.due()
        with self.server(b'{}', b'') as server:
            server.answers[PATH] = text_answer(b'{}', 'text/html')
            self.cron()
        self.assertEqual(('failed', 'response', 'the response is not JSON'), tuple(self.last()[k] for k in ('result', 'stage', 'reason')))
        self.assertIsNone(self.kept())

    def test_with_the_setting_off_daily_maintenance_makes_no_connection(self):
        body = self.listing({'rzlistoff': [entry('rzlistoff', '1.0')]})
        for value in (None, '0', 'yes'):
            with self.subTest(value=value):
                self.setting('modlist_update', value)
                with self.server(body, self.sign(body)) as server:
                    self.cron()
                self.assertEqual(0, server.connections)
                self.assertIsNone(self.last())
                self.assertIsNone(self.kept())

    def test_a_run_is_at_most_once_a_day(self):
        body = self.listing({'rzlistdaily': [entry('rzlistdaily', '1.0')]})
        with self.server(body, self.sign(body)) as server:
            self.cron()
            self.cron()
        self.assertEqual(2, server.connections, 'One run: the list and its signature')
        self.assertEqual('ok', self.last()['result'])
