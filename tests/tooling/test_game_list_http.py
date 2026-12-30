"""The Game List over HTTP (maintenance task 137, issue #163; lib/game_list.php, game_listing.php): the listing file the
shared list reads, the staff page that turns it on, and the footer link players see.

The listing answers at game_listing.php here (the web server's one rewrite rule sends /.well-known/game-listing.json to
it; tests/unit/GameListTest.php holds the sample rules to that). While the administrator has opted in it is 200 with the
JSON of the protocol's format 1 (Dragonsys/realmforge docs/GAME_LIST.md), `Access-Control-Allow-Origin: *` and under
16 KB; otherwise, for every reason, the same plain 404. It never starts a session or sets a cookie, never redirects,
takes its address from the serverurl setting alone and makes no request of its own. The staff page (Game, Game list)
changes things only by a POST with the CSRF token and a one-use action token, and answers a refusal in the page's frame.

The server runs on a symlinked copy of the tree with its own configuration file (as test_account_mail_http.py does), on the
installed test database the shard's install left. The class saves every setting, text and account field it changes and
puts them back at the end.
"""
import calendar
import hashlib
import html
import http.server
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import threading
import time
import unittest
import urllib.error
import urllib.request
from urllib.parse import parse_qs

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php, PHP_STRICT, php_json  # noqa: E402
from loopback_server import free_port, link_game_tree, start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import ADMIN, ADMIN_PASSWORD, ATTRIBUTION, COPYRIGHT, CSP, ERROR, INLINE, Client, text  # noqa: E402

VERSION = re.search(r"const string CURRENT = '([^']+)';", (ROOT / 'src/Version.php').read_text()).group(1).split('-')[0]
SERVER_URL = 'https://game.example.org/'
GAME = 'https://game.example.org'
DESCRIPTION = 'A small, friendly realm for a few players.\nNew characters are welcome.'
ICON_VERSION = hashlib.sha256((ROOT / 'assets' / 'brand' / 'favicon.png').read_bytes()).hexdigest()[:8]
SETTINGS = ('game_list_enabled', 'game_list_players', 'game_list_active', 'game_list_address', 'game_list_changed', 'game_list_result',
            'serverurl', 'mailfromname',
            'allowcreation', 'daysperday', 'turns')
FOOTER_LINK = '<a href="https://games.dragonsys.org/logd" class="rz-gamelist-link" target="_blank" rel="noopener">Find other games</a>'
NO_EDIT_CONFIG = 16  # SU_EDIT_COMMENTS: the Grotto, but not the settings


ON = {'enabled': '1', 'show_total': '1', 'show_active': '1'}


def total_of(test):
    return int(test.query('SELECT COUNT(*) AS n FROM accounts')[0]['n'])


def format_one_problems(listing, url):
    """What a listing breaks of format 1's rules (docs/GAME_LIST.md, A game's listing and Limits); none when it is valid."""
    problems = []
    fields = {'format', 'url', 'name', 'description', 'language', 'engine', 'game', 'signup_open', 'players', 'active_players',
              'round', 'icon', 'updated_at', 'extra'}
    required = fields - {'game', 'round', 'icon', 'extra'}
    if not isinstance(listing, dict):
        return ['not an object']
    problems += [f'{name} is missing' for name in sorted(required - set(listing))]
    problems += [f'{name} is not a field of format 1' for name in sorted(set(listing) - fields)]
    if listing.get('format') != 1:
        problems.append('format')
    if listing.get('url') != url or len(str(listing.get('url'))) > 255 or not re.fullmatch(r'https://[^/:?#@\s]+(/[A-Za-z0-9._~%/+-]*)?', str(listing.get('url'))):
        problems.append('url')

    def plain(value, longest, multiline=False):
        if not isinstance(value, str) or not 1 <= len(value) <= longest or not value.strip():
            return False
        controls = r'[\x00-\x08\x0b\x0c\x0e-\x1f\x7f-\x9f]' if multiline else r'[\x00-\x1f\x7f-\x9f]'
        return not re.search(controls + '|[\u061c\u200e\u200f\u202a-\u202e\u2066-\u2069]', value)
    if not plain(listing.get('name'), 80):
        problems.append('name')
    if not plain(listing.get('description'), 500, True):
        problems.append('description')
    if not re.fullmatch(r'[A-Za-z]{2,3}(-[A-Za-z0-9]{1,8})*', str(listing.get('language'))):
        problems.append('language')
    engine = listing.get('engine')
    if not (isinstance(engine, dict) and set(engine) == {'key', 'name', 'version'} and re.fullmatch(r'[a-z0-9][a-z0-9-]{0,39}', str(engine['key']))
            and plain(engine['name'], 80) and re.fullmatch(r'\d+\.\d+\.\d+', str(engine['version']))):
        problems.append('engine')
    if not isinstance(listing.get('signup_open'), bool):
        problems.append('signup_open')
    players, active = listing.get('players'), listing.get('active_players')
    for value in (players, active):
        if value is not None and (isinstance(value, bool) or not isinstance(value, int) or not 0 <= value <= 1_000_000_000):
            problems.append('count')
    if players is not None and active is not None and active > players:
        problems.append('more active players than players')
    if 'icon' in listing and not (isinstance(listing['icon'], str) and re.fullmatch(re.escape(url) + r'/[A-Za-z0-9._~/-]+\.(png|ico|jpg|jpeg|gif|webp)\?v=[A-Za-z0-9._-]+', listing['icon'])
                                  and len(listing['icon']) <= 255):
        problems.append('icon')
    if not re.fullmatch(r'\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ', str(listing.get('updated_at'))):
        problems.append('updated_at')
    extra = listing.get('extra', {})
    if not (isinstance(extra, dict) and len(extra) <= 8 and all(plain(k, 32) and plain(v, 100) for k, v in extra.items())):
        problems.append('extra')
    return problems


class FakeList:
    """A game list on this computer (plain http, which the handout allows for a test list): it records every POST, with what the
    game looked like at that moment (`probe`), and answers as `reply` says."""

    def __init__(self, probe):
        self.calls = []
        self.reply = (200, {'ok': True, 'status': 'updated'}, {})
        outer = self

        class Handler(http.server.BaseHTTPRequestHandler):
            def answer(self, method):
                length = int(self.headers.get('Content-Length') or 0)
                body = self.rfile.read(length).decode('utf-8', 'replace') if length else ''
                call = {'method': method, 'path': self.path, 'headers': {k.lower(): v for k, v in self.headers.items()}, 'body': body}
                call.update(probe())
                outer.calls.append(call)
                status, payload, extra = outer.reply
                data = payload if isinstance(payload, bytes) else json.dumps(payload).encode()
                self.send_response(status)
                self.send_header('Content-Type', 'application/json')
                self.send_header('Content-Length', str(len(data)))
                for name, value in extra.items():
                    self.send_header(name, value)
                self.end_headers()
                self.wfile.write(data)

            def do_POST(self):
                self.answer('POST')

            def do_GET(self):
                self.answer('GET')

            def log_message(self, *args):
                pass

        self.server = http.server.ThreadingHTTPServer(('127.0.0.1', 0), Handler)
        self.address = f'http://127.0.0.1:{self.server.server_address[1]}'
        threading.Thread(target=self.server.serve_forever, daemon=True).start()

    def close(self):
        self.server.shutdown()
        self.server.server_close()


class GameListHttpTests(game_clock.ClockPinned):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-game-list-')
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
        # Several workers, so the listing can answer while the administrator's own request waits for the list to read it.
        environment['PHP_CLI_SERVER_WORKERS'] = '4'
        cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        cls.admin = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [ADMIN])[0]['acctid'])
        cls.saved_settings = {row['setting']: row['value'] for row in cls.query(
            'SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))}
        cls.saved_texts = cls.query("SELECT name,value FROM game_texts WHERE name='game_list_text'")
        cls.saved_account = cls.query('SELECT superuser,laston FROM accounts WHERE acctid=?', [cls.admin])[0]
        cls.saved_log = len(cls.query('SELECT logid FROM gamelog'))

    @classmethod
    def tearDownClass(cls):
        try:
            cls.restore_settings()
            cls.query("DELETE FROM game_texts WHERE name='game_list_text'")
            for row in cls.saved_texts:
                cls.query('INSERT INTO game_texts (name,value) VALUES (?,?)', [row['name'], row['value']])
            cls.query('UPDATE accounts SET superuser=?,laston=? WHERE acctid=?', [cls.saved_account['superuser'], cls.saved_account['laston'], cls.admin])
        finally:
            cls.server.terminate()
            cls.server.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    @classmethod
    def restore_settings(cls):
        for name in SETTINGS:
            cls.query('DELETE FROM settings WHERE setting=?', [name])
            if name in cls.saved_settings:
                cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, cls.saved_settings[name]])

    def setUp(self):
        self.restore_settings()
        self.query("DELETE FROM game_texts WHERE name='game_list_text'")
        self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [self.saved_account['superuser'], self.admin])
        self.setting('serverurl', SERVER_URL)
        self.error_log.write_text('')
        self.fake = FakeList(self.probe)
        self.addCleanup(self.fake.close)

    def probe(self):
        """What the game looks like at the moment the list is asked: the choice stored, and what its listing answers (a worker of
        its own answers while the administrator's request waits)."""
        answer = self.listing()
        return {'enabled': self.stored('game_list_enabled'), 'description': self.description(), 'listing': (answer[0], answer[1]['Set-Cookie'])}

    # Fixtures -------------------------------------------------------------------------------------------------------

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

    def stored(self, name):
        rows = self.query('SELECT value FROM settings WHERE setting=?', [name])
        return rows[0]['value'] if rows else None

    def description(self):
        rows = self.query("SELECT value FROM game_texts WHERE name='game_list_text'")
        return rows[0]['value'] if rows else None

    def listed(self, description=DESCRIPTION, **settings):
        """Opt in, as the page stores it, with settings of the test's own."""
        for name, value in {'game_list_enabled': '1', 'game_list_players': '1', 'game_list_active': '1', 'game_list_address': 'https://games.dragonsys.org',
                            'game_list_changed': '1798000000', **settings}.items():
            self.setting(name, value)
        self.query("DELETE FROM game_texts WHERE name='game_list_text'")
        if description is not None:
            self.query("INSERT INTO game_texts (name,value) VALUES ('game_list_text',?)", [description])

    def listing(self, method='GET', headers=None, data=None):
        """game_listing.php's answer: (status, headers, body bytes). Nothing is followed, and no cookie is kept."""
        class NoRedirect(urllib.request.HTTPRedirectHandler):
            def redirect_request(self, *args): return None
        request = urllib.request.Request(f'http://127.0.0.1:{self.port}/game_listing.php', method=method, headers=dict(headers or {}), data=data)
        try:
            response = urllib.request.build_opener(NoRedirect).open(request, timeout=60)
        except urllib.error.HTTPError as error:
            response = error
        return response.status, response.headers, response.read()

    def assertNotFound(self, answer, label=''):
        status, headers, body = answer
        self.assertEqual(404, status, label)
        self.assertEqual(b'Not found\n', body, label)
        self.assertEqual('text/plain; charset=utf-8', headers['Content-Type'], label)
        self.assertEqual('no-store', headers['Cache-Control'], label)
        self.assertIsNone(headers['Set-Cookie'], label)
        self.assertIsNone(headers['Location'], label)
        self.assertIsNone(headers['Access-Control-Allow-Origin'], label)

    def assertListing(self, answer):
        status, headers, body = answer
        self.assertEqual(200, status, body[:300])
        self.assertEqual('application/json; charset=utf-8', headers['Content-Type'])
        self.assertEqual('*', headers['Access-Control-Allow-Origin'])
        self.assertEqual('no-store', headers['Cache-Control'])
        self.assertIsNone(headers['Set-Cookie'])
        self.assertIsNone(headers['Location'])
        self.assertEqual('nosniff', headers['X-Content-Type-Options'])
        self.assertLess(len(body), 16 * 1024)
        self.assertEqual(len(body), int(headers['Content-Length']) if headers['Content-Length'] else len(body))
        return json.loads(body.decode('utf-8'))

    def noErrors(self):
        self.assertEqual('', self.error_log.read_text(), 'PHP wrote to its error log')

    def allow(self, url):
        # The game keeps a staff page's allowed links by its page key, without the staff/ folder (maintenance task 164, issue #102).
        url = url.removeprefix('staff/')
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:' + str(len(url)) + ':"' + url + '";b:1;}', self.admin])

    def signed_in(self):
        client = Client(self.port)
        _, _, body = client.request('home.php')
        csrf = re.search(r'name=[\'"]csrf_token[\'"] value=[\'"]([a-f0-9]{64})', body).group(1)
        status, _, _ = client.request('login.php', {'csrf_token': csrf, 'name': ADMIN, 'password': ADMIN_PASSWORD})
        self.assertEqual(303, status)
        return client

    def page(self, client, op='gamelist'):
        self.allow('staff/configuration.php?op=' + op)
        return client.request('staff/configuration.php?op=' + op)

    @staticmethod
    def tokens(body, op='gamelist_save'):
        form = re.search(r'<form class="rz-gamelist-form" action="staff/configuration\.php\?op=' + op + '" method="POST">(.*?)</form>', body, re.S).group(1)
        return {name: re.search(r'name="' + name + r'" value="([a-f0-9]{64})"', form).group(1) for name in ('csrf_token', 'action_token')}

    def save(self, client, body, fields):
        """POST the page's form with its tokens and `fields`."""
        self.allow('staff/configuration.php?op=gamelist_save')
        return client.request('staff/configuration.php?op=gamelist_save', {**self.tokens(body), **fields})

    def register_again(self, client, body, expected=200):
        """Press the Register again button of the page `body`: (status, headers, body)."""
        self.allow('staff/configuration.php?op=gamelist_register')
        return client.request('staff/configuration.php?op=gamelist_register', self.tokens(body, 'gamelist_register'))

    def assertPage(self, status, headers, body, expected=200):
        self.assertEqual(expected, status, text(body)[:1500])
        self.assertEqual(CSP, headers['Content-Security-Policy'])
        self.assertNotRegex(body, ERROR)
        self.assertIsNone(INLINE.search(body), INLINE.search(body) and body[INLINE.search(body).start() - 200:][:400])
        self.assertEqual(1, body.count(COPYRIGHT))
        self.assertEqual(1, body.count(ATTRIBUTION))

    # The listing file -----------------------------------------------------------------------------------------------

    def test_the_listing_is_a_plain_404_unless_the_game_is_listed(self):
        answers = {}
        # The install leaves it off: the settings are there and say no.
        self.restore_settings()
        self.setting('serverurl', SERVER_URL)
        for name, value in {'game_list_enabled': '0', 'game_list_players': '1', 'game_list_active': '1', 'game_list_address': 'https://games.dragonsys.org',
                            'game_list_changed': '0'}.items():
            self.setting(name, value)
        answers['off'] = self.listing()
        self.setting('game_list_enabled', None)
        answers['no setting'] = self.listing()
        self.listed(game_list_enabled='0')
        answers['off with a description'] = self.listing()
        self.listed(description=None)
        answers['on without a description'] = self.listing()
        self.listed(description=' \n ')
        answers['on with a blank description'] = self.listing()
        self.listed(serverurl='')
        answers['no game address'] = self.listing()
        self.query("DELETE FROM settings WHERE setting='serverurl'")
        answers['no serverurl row'] = self.listing()
        for label, url in [('http', 'http://game.example.org/'), ('a port', 'https://game.example.org:8443/'), ('not an address', 'game.example.org'),
                           ('user info', 'https://user@game.example.org/'), ('a query', 'https://game.example.org/?a=b'), ('spaces', 'https://game example.org/')]:
            self.listed(serverurl=url)
            answers['serverurl is ' + label] = self.listing()
        self.listed()
        answers['a POST'] = self.listing('POST', data=b'x=1')
        answers['a PUT'] = self.listing('PUT', data=b'x=1')
        for label, answer in answers.items():
            self.assertNotFound(answer, label)
        # Nothing says why: every refusal is the same bytes.
        self.assertEqual(1, len({(a[2], a[1]['Content-Type'], a[1]['Cache-Control'], a[0]) for a in answers.values()}), 'one and the same answer')
        self.noErrors()

    def test_the_listing_is_valid_format_one_json_with_the_headers_the_list_reads(self):
        self.listed(mailfromname='Dragonroost Realm', allowcreation='1', daysperday='4', turns='12')
        before = sorted(p.name for p in self.sessions.iterdir())
        answer = self.listing()
        listing = self.assertListing(answer)
        self.assertEqual([], format_one_problems(listing, GAME))
        self.assertEqual({'format': 1, 'url': GAME, 'name': 'Dragonroost Realm', 'description': DESCRIPTION, 'language': 'en',
                          'engine': {'key': 'logd', 'name': 'Legend of the Green Dragon', 'version': VERSION},
                          'signup_open': True, 'icon': GAME + '/assets/brand/favicon.png?v=' + ICON_VERSION, 'updated_at': '2026-12-23T04:26:40Z',
                          'extra': {'Game days a day': '4', 'Forest fights a day': '12'}},
                         {k: v for k, v in listing.items() if k not in ('players', 'active_players')})
        self.assertNotIn('round', listing)
        self.assertNotIn('game', listing)
        # Key order and compact form: slashes are not escaped, and the body is exactly the JSON.
        self.assertEqual(list(listing), ['format', 'url', 'name', 'description', 'language', 'engine', 'signup_open', 'players', 'active_players', 'icon', 'updated_at', 'extra'])
        self.assertNotIn(b'\\/', answer[2])
        # No session was started and no cookie set: the session folder is as it was.
        self.assertEqual(before, sorted(p.name for p in self.sessions.iterdir()))
        # The listing is a HEAD too, with no body.
        status, headers, body = self.listing('HEAD')
        self.assertEqual((200, b'', 'application/json; charset=utf-8', '*'), (status, body, headers['Content-Type'], headers['Access-Control-Allow-Origin']))
        # A request that brings a cookie or another host name gets the same answer, and the address is still serverurl's.
        other = self.assertListing(self.listing(headers={'Host': 'evil.example', 'Cookie': 'PHPSESSID=abc; lgi=abc', 'X-Forwarded-Host': 'evil.example',
                                                         'X-Forwarded-Proto': 'http'}))
        self.assertEqual(listing['url'], other['url'])
        self.assertEqual(GAME, other['url'])
        self.assertNotIn('evil.example', json.dumps(other))
        self.noErrors()

    def test_the_game_address_is_serverurl_and_a_sub_folder_is_kept(self):
        self.listed(serverurl='https://example.org/lotgd/')
        listing = self.assertListing(self.listing())
        self.assertEqual('https://example.org/lotgd', listing['url'])
        self.assertEqual('https://example.org/lotgd/assets/brand/favicon.png?v=' + ICON_VERSION, listing['icon'])
        self.assertEqual([], format_one_problems(listing, 'https://example.org/lotgd'))

    def test_each_count_is_a_number_or_null_on_its_own(self):
        self.listed()
        # One account long gone, the admin's own seen just now: the active count is below the total.
        self.query("UPDATE accounts SET laston='2000-01-01 00:00:00' WHERE acctid<>?", [self.admin])
        self.query("UPDATE accounts SET laston=? WHERE acctid=?", [self.query('SELECT NOW() AS now')[0]['now'], self.admin])
        total = int(self.query('SELECT COUNT(*) AS n FROM accounts')[0]['n'])
        try:
            listing = self.assertListing(self.listing())
            self.assertEqual((total, 1), (listing['players'], listing['active_players']))
            self.assertEqual([], format_one_problems(listing, GAME))
            # All four choices, as the two switches say: a hidden count is null on its own, and the rest is unchanged.
            for players, active, expected in [('1', '1', (total, 1)), ('1', '0', (total, None)), ('0', '1', (None, 1)), ('0', '0', (None, None))]:
                self.setting('game_list_players', players)
                self.setting('game_list_active', active)
                shown = self.assertListing(self.listing())
                self.assertEqual(expected, (shown['players'], shown['active_players']), (players, active))
                self.assertIn('players', shown)
                self.assertIn('active_players', shown)
                self.assertEqual([], format_one_problems(shown, GAME), (players, active))
                self.assertEqual({k: v for k, v in listing.items() if k not in ('players', 'active_players')},
                                 {k: v for k, v in shown.items() if k not in ('players', 'active_players')})
            # On again; sign-up follows Allow new sign-ups.
            self.setting('game_list_players', '1')
            self.setting('game_list_active', '1')
            self.setting('allowcreation', '0')
            self.assertFalse(self.assertListing(self.listing())['signup_open'])
            self.setting('allowcreation', '1')
            self.assertTrue(self.assertListing(self.listing())['signup_open'])
            # Nobody active: zero is a count.
            self.query('UPDATE accounts SET laston=?', ['2000-01-01 00:00:00'])
            quiet = self.assertListing(self.listing())
            self.assertEqual((total, 0), (quiet['players'], quiet['active_players']))
        finally:
            self.query('UPDATE accounts SET laston=?', ['2000-01-01 00:00:00'])
            self.query('UPDATE accounts SET laston=? WHERE acctid=?', [self.saved_account['laston'], self.admin])

    def test_nothing_personal_is_in_the_listing(self):
        self.listed()
        accounts = self.query('SELECT login,name,emailaddress,lastip FROM accounts')
        body = self.listing()[2].decode('utf-8')
        for row in accounts:
            for value in row.values():
                if value and len(str(value)) > 3:
                    self.assertNotIn(str(value), body)
        self.assertNotIn('@', body)

    # The staff page -------------------------------------------------------------------------------------------------

    def test_the_page_lists_the_game_and_the_listing_follows_it(self):
        admin = self.signed_in()
        status, headers, body = self.page(admin)
        self.assertPage(status, headers, body)
        self.assertEqual(['no-store'], headers.get_all('Cache-Control'))
        said = text(body)
        # Off by default, with the notes and the links the page promises.
        for line in ['Game list', 'Status Not listed.', 'Game address ' + SERVER_URL + ' (usable)', 'The description and the player counts you choose to show are public.',
                     'Last request to the list No request has been sent to the list yet.', 'List this game', 'Description', 'Show the number of players',
                     'Show the number of active players', "The list's address", 'Save', 'Leave the game list',
                     'Turn the listing on and save it, then the Join link appears here.']:
            self.assertIn(line, said)
        self.assertNotIn('rz-gamelist-json', body)
        self.assertNotIn('Join the game list', said)
        self.assertNotIn('Register again', said, 'nothing to register while the listing is off')
        self.assertRegex(body, r'<input type="checkbox" id="rz-gamelist-enabled" name="enabled" value="1">')
        self.assertRegex(body, r'<input type="checkbox" id="rz-gamelist-total" name="show_total" value="1" checked>')
        self.assertRegex(body, r'<input type="checkbox" id="rz-gamelist-active" name="show_active" value="1" checked>')
        self.assertIn('value="https://games.dragonsys.org"', body)
        self.assertIn('href="https://games.dragonsys.org/leave?url=https%3A%2F%2Fgame.example.org"', body)
        self.assertNotIn('/join?url=', body)
        self.assertEqual(404, self.listing()[0])
        # The page is in the staff navigation, under Game, and named for it.
        self.assertRegex(body, r'<h1 class="rz-title">Game list</h1>')
        self.assertIn('staff/configuration.php?op=gamelist', body)
        # Turn it on with a description: saved first, then the game tells the list; the listing answers, the preview is what it answers.
        lst = self.fake.address
        self.fake.reply = (201, {'ok': True, 'status': 'added', 'name': 'Legend'}, {})
        status, headers, saved = self.save(admin, body, {**ON, 'description': DESCRIPTION.replace('\n', '\r\n') + '  \r\n', 'address': lst})
        self.assertPage(status, headers, saved)
        self.assertRegex(text(saved), r'Saved\. Listed on 127\.0\.0\.1 \(added \d{4}-\d\d-\d\d \d\d:\d\d UTC\)\.')
        self.assertEqual(['1', '1', '1', lst], [self.stored(n) for n in ('game_list_enabled', 'game_list_players', 'game_list_active', 'game_list_address')])
        self.assertEqual(DESCRIPTION, self.description())
        self.assertEqual(1, len(self.fake.calls))
        self.assertEqual('/register', self.fake.calls[0]['path'])
        changed = int(self.stored('game_list_changed'))
        self.assertGreater(changed, 1_700_000_000)
        self.assertIn('Turned on the game list listing', [r['message'] for r in self.query("SELECT message FROM gamelog WHERE category='settings' ORDER BY logid DESC LIMIT 3")])
        self.assertIn('Status Listed: the game answers its listing address.', text(saved))
        self.assertRegex(text(saved), r'Last request to the list Listed on 127\.0\.0\.1 \(added')
        self.assertIn('Join the game list', text(saved))
        self.assertIn('Register again', text(saved))
        self.assertIn(f'href="{lst}/join?url=https%3A%2F%2Fgame.example.org"', saved)
        self.assertIn(f'href="{lst}/leave?url=https%3A%2F%2Fgame.example.org"', saved)
        published = self.assertListing(self.listing())
        self.assertEqual(DESCRIPTION, published['description'])
        self.assertEqual(changed, calendar.timegm(time.strptime(published['updated_at'], '%Y-%m-%dT%H:%M:%SZ')))
        preview = html.unescape(re.search(r'<pre class="rz-gamelist-json" tabindex="0">(.*?)</pre>', saved, re.S).group(1))
        self.assertEqual(published, json.loads(preview))
        self.assertIn('\n    "format": 1,', preview, 'pretty-printed')
        self.assertIn(GAME + '/.well-known/game-listing.json', text(saved))
        # The page shows the choices as stored, and the footer of every page now links the list.
        self.assertIn(' checked>', re.search(r'<input type="checkbox" id="rz-gamelist-enabled"[^>]*>', saved).group(0))
        status, headers, home = Client(self.port).request('home.php')
        self.assertEqual(1, home.count(f'<a href="{lst}/logd" class="rz-gamelist-link" target="_blank" rel="noopener">Find other games</a>'), home[-3000:])
        # Saving the same choices again moves nothing in the listing, and tells the list again (it reads the game once more).
        status, headers, again = self.save(admin, saved, {**ON, 'description': DESCRIPTION, 'address': lst + '/'})
        self.assertPage(status, headers, again)
        self.assertEqual(str(changed), self.stored('game_list_changed'))
        self.assertEqual(lst, self.stored('game_list_address'))
        self.assertEqual(['/register', '/register'], [c['path'] for c in self.fake.calls])
        # The number of active players off and the list's address changed: that count goes, the address is the new one.
        other = lst.replace('127.0.0.1', 'localhost')
        status, headers, hidden = self.save(admin, again, {'enabled': '1', 'show_total': '1', 'description': DESCRIPTION, 'address': other + '/'})
        self.assertPage(status, headers, hidden)
        self.assertEqual(['1', '0', other], [self.stored(n) for n in ('game_list_players', 'game_list_active', 'game_list_address')])
        self.assertGreaterEqual(int(self.stored('game_list_changed')), changed)
        self.assertEqual((total_of(self), None), tuple(self.assertListing(self.listing())[k] for k in ('players', 'active_players')))
        self.assertIn(f'href="{other}/leave?url=https%3A%2F%2Fgame.example.org"', hidden)
        self.assertEqual(3, len(self.fake.calls))
        status, headers, home = Client(self.port).request('home.php')
        self.assertEqual(1, home.count(f'<a href="{other}/logd" class="rz-gamelist-link" target="_blank" rel="noopener">Find other games</a>'))
        # Turn it off: saved first, then /unregister; the file is a 404 at once, the footer link is gone, and the Leave link stays.
        self.fake.reply = (200, {'ok': True, 'status': 'removed'}, {})
        status, headers, off = self.save(admin, hidden, {'description': DESCRIPTION, 'address': other})
        self.assertPage(status, headers, off)
        self.assertRegex(text(off), r'Saved\. Taken off localhost \(\d{4}-\d\d-\d\d \d\d:\d\d UTC\)\.')
        self.assertEqual('0', self.stored('game_list_enabled'))
        self.assertEqual(DESCRIPTION, self.description(), 'the description is kept for next time')
        self.assertNotFound(self.listing())
        last = self.fake.calls[-1]
        self.assertEqual(('POST', '/unregister', 'url=https%3A%2F%2Fgame.example.org'), (last['method'], last['path'], last['body']))
        self.assertEqual(('0', 404), (last['enabled'], last['listing'][0]), 'sent after the save, when the listing already answers not found')
        self.assertIn('Turned off the game list listing', [r['message'] for r in self.query("SELECT message FROM gamelog WHERE category='settings' ORDER BY logid DESC LIMIT 3")])
        status, headers, home = Client(self.port).request('home.php')
        self.assertNotIn('rz-gamelist-link', home)
        self.assertNotIn('Find other games', home)
        self.assertIn(f'href="{other}/leave?url=https%3A%2F%2Fgame.example.org"', off)
        self.assertNotIn('rz-gamelist-json', off)
        self.assertNotIn('Register again', text(off))
        # Saved while off, with the listing already off: nothing is sent.
        count = len(self.fake.calls)
        status, headers, quiet = self.save(admin, off, {'description': DESCRIPTION, 'address': other})
        self.assertPage(status, headers, quiet)
        self.assertEqual(count, len(self.fake.calls))
        self.noErrors()

    def test_the_footer_link_only_while_listed_and_the_credits_stay_as_they_are(self):
        visitor = Client(self.port)
        _, _, off = visitor.request('home.php')
        self.assertNotIn('rz-gamelist-link', off)
        self.listed()
        _, _, on = visitor.request('home.php')
        self.assertEqual(1, on.count(FOOTER_LINK))
        # Only the link is added: the footer's credits block and license line are the same bytes with the link taken out.
        credits = re.compile(r'<div class="rz-footer-credits">.*?</div>', re.S)
        self.assertEqual(credits.search(off).group(0), credits.search(on).group(0).replace(FOOTER_LINK, ''))
        self.assertEqual(1, on.count(COPYRIGHT))
        self.assertEqual(1, on.count(ATTRIBUTION))
        self.assertIsNone(INLINE.search(on))
        # Listed means the file answers: no description, no address, off, and the link is gone.
        for label, change in [('no description', lambda: self.query("DELETE FROM game_texts WHERE name='game_list_text'")),
                              ('no valid https address', lambda: (self.listed(), self.setting('serverurl', 'http://game.example.org/'))),
                              ('switched off', lambda: (self.listed(), self.setting('game_list_enabled', '0')))]:
            change()
            _, _, body = visitor.request('home.php')
            self.assertNotIn('rz-gamelist-link', body, label)
            self.assertEqual(404, self.listing()[0], label)
        # A signed-in account's pages carry it too (the same footer slot as the Privacy Policy link).
        self.setting('serverurl', SERVER_URL)
        self.listed()
        admin = self.signed_in()
        _, _, staff = self.page(admin)
        self.assertEqual(1, staff.count(FOOTER_LINK))

    def test_every_change_is_a_post_with_both_tokens_and_a_refusal_changes_nothing(self):
        admin = self.signed_in()
        _, _, body = self.page(admin)
        tokens = self.tokens(body)
        fields = {**ON, 'description': 'A realm.', 'address': self.fake.address}
        self.allow('staff/configuration.php?op=gamelist_save')
        # A GET changes nothing and is refused; so is a POST with no token, a wrong one or only one of the two.
        self.assertEqual(403, admin.request('staff/configuration.php?op=gamelist_save')[0])
        self.assertEqual(403, admin.request('staff/configuration.php?op=gamelist_save', fields)[0])
        self.assertEqual(403, admin.request('staff/configuration.php?op=gamelist_save', {**fields, 'csrf_token': '0' * 64, 'action_token': tokens['action_token']})[0])
        self.assertEqual(409, admin.request('staff/configuration.php?op=gamelist_save', {**fields, 'csrf_token': tokens['csrf_token']})[0])
        self.assertEqual(409, admin.request('staff/configuration.php?op=gamelist_save', {**fields, 'csrf_token': tokens['csrf_token'], 'action_token': '0' * 64})[0])
        self.assertEqual('0', self.stored('game_list_enabled'))
        self.assertIsNone(self.description())
        self.assertEqual(404, self.listing()[0])
        # The refusals answer in the page's frame (the shell, the credits), not as a bare line.
        status, headers, refused = admin.request('staff/configuration.php?op=gamelist_save', fields)
        self.assertPage(status, headers, refused, 403)
        # The good form works once; the same tokens again are a repeated action.
        status, headers, saved = admin.request('staff/configuration.php?op=gamelist_save', {**fields, **tokens})
        self.assertPage(status, headers, saved)
        self.assertEqual('1', self.stored('game_list_enabled'))
        status, headers, replay = admin.request('staff/configuration.php?op=gamelist_save', {**fields, 'description': 'Replayed.', **tokens})
        self.assertPage(status, headers, replay, 409)
        self.assertEqual('A realm.', self.description())
        # A form shown before the choices changed is stale, even with fresh tokens of its own session.
        _, _, current = self.page(admin)
        stale = self.tokens(current)
        self.setting('game_list_players', '0')
        status, headers, old = admin.request('staff/configuration.php?op=gamelist_save', {**fields, 'description': 'Stale.', **stale})
        self.assertPage(status, headers, old, 409)
        self.assertEqual('A realm.', self.description())
        self.noErrors()

    def test_a_bad_value_is_refused_with_its_reason_and_nothing_is_stored(self):
        admin = self.signed_in()
        _, _, body = self.page(admin)
        good = {**ON, 'description': 'A realm.', 'address': self.fake.address}
        cases = [
            ('an empty description while listed', {'description': ' \r\n '}, 'description', 'The description is needed while the game is listed'),
            ('a description of 501 characters', {'description': 'é' * 501}, 'description', 'The description is longer than 500 characters.'),
            ('a control character', {'description': 'Bell \x07 here'}, 'description', 'The description must be plain text'),
            ('a text-direction mark', {'description': 'Reversed \u202e text'}, 'description', 'The description must be plain text'),
            ('an http list', {'address': 'http://games.dragonsys.org'}, 'address', "The list's address must be an https:// address with no path"),
            ('a list address with a path', {'address': 'https://games.dragonsys.org/list'}, 'address', "The list's address must be an https:// address"),
            ('a list address with sign-in details', {'address': 'https://user:pw@games.dragonsys.org'}, 'address', "The list's address must be an https://"),
        ]
        for label, change, field, line in cases:
            _, _, body = self.page(admin)
            status, headers, refused = self.save(admin, body, {**good, **change})
            self.assertPage(status, headers, refused, 400)
            said = text(refused)
            self.assertIn('Not saved: ', said, label)
            self.assertIn(line, said, label)
            self.assertIn('role="alert"', refused, label)
            self.assertIn('aria-invalid="true"', refused, label)
            for tag in re.findall(r"<(?:input|textarea)[^>]*>", refused):
                self.assertLessEqual(tag.count("aria-describedby="), 1, label + ": " + tag)
            self.assertIn(f'id="rz-gamelist-{field}-problem"', refused, label)
            # The values sent are shown again, so nothing typed is lost.
            shown = html.unescape(re.search(r'<textarea id="rz-gamelist-description"[^>]*>(.*?)</textarea>', refused, re.S).group(1))
            self.assertEqual({**good, **change}['description'].strip().replace('\r\n', '\n'), shown, label)
            self.assertEqual({**good, **change}['address'], html.unescape(re.search(r'id="rz-gamelist-address" name="address" value="([^"]*)"', refused).group(1)), label)
            self.assertEqual('0', self.stored('game_list_enabled'), label)
            self.assertIsNone(self.description(), label)
            self.assertNotFound(self.listing(), label)
        # Listing a game that has no usable address is refused, with the reason and where to fix it.
        for url in ('', 'http://game.example.org/', 'https://game.example.org:8443/'):
            self.setting('serverurl', url)
            _, _, body = self.page(admin)
            self.assertIn('not usable: it must be a valid https:// address with no port', text(body))
            status, headers, refused = self.save(admin, body, good)
            self.assertPage(status, headers, refused, 400)
            self.assertIn('The game cannot be listed until its address is a valid https:// address with no port', text(refused))
            self.assertEqual('0', self.stored('game_list_enabled'))
            self.assertNotIn('/join?url=', refused)
            self.assertNotIn('/leave?url=', refused)
        # An empty description is fine while the game is not listed, and so is an empty list address (the default).
        self.setting('serverurl', SERVER_URL)
        _, _, body = self.page(admin)
        status, headers, fine = self.save(admin, body, {'description': '', 'address': ''})
        self.assertEqual([], self.fake.calls, 'a save with the listing off sends nothing')
        self.assertPage(status, headers, fine)
        self.assertEqual('https://games.dragonsys.org', self.stored('game_list_address'))
        self.assertEqual(['0', '0'], [self.stored('game_list_players'), self.stored('game_list_active')], 'an unticked box is off')
        self.assertEqual([], self.fake.calls, 'a refused save tells the list nothing')
        self.noErrors()

    # Telling the list --------------------------------------------------------------------------------------------------

    def test_the_game_sends_one_plain_form_post_and_its_listing_answers_while_the_list_waits(self):
        admin = self.signed_in()
        _, _, body = self.page(admin)
        self.fake.reply = (201, {'ok': True, 'status': 'added', 'name': 'Legend'}, {})
        status, headers, saved = self.save(admin, body, {**ON, 'description': DESCRIPTION, 'address': self.fake.address})
        self.assertPage(status, headers, saved)
        self.assertEqual(1, len(self.fake.calls))
        call = self.fake.calls[0]
        self.assertEqual(('POST', '/register'), (call['method'], call['path']))
        # One form field, the game's own address from serverurl; no cookie, no key, no sign-in.
        self.assertEqual('url=https%3A%2F%2Fgame.example.org', call['body'])
        self.assertEqual({'url': [GAME]}, parse_qs(call['body']))
        self.assertEqual('application/x-www-form-urlencoded', call['headers']['content-type'])
        self.assertRegex(call['headers']['user-agent'], r'\ALoGD-Resurrection-Enhanced/\d+\.\d+\.\d+(-[a-z]+)? \(\+https://game\.example\.org\)\Z')
        for name in ('cookie', 'authorization', 'x-forwarded-for'):
            self.assertNotIn(name, call['headers'])
        # Sent after the save (the choice and the description were stored), and the listing answered 200 with no cookie meanwhile.
        self.assertEqual(('1', DESCRIPTION, (200, None)), (call['enabled'], call['description'], call['listing']))
        stored = json.loads(self.stored('game_list_result'))
        self.assertEqual(('register', True, 201, 'added', ''), (stored['action'], stored['ok'], stored['http'], stored['status'], stored['message']))
        self.assertRegex(stored['time'], r'\A\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\Z')
        # A game in a sub-folder sends that address.
        self.setting('serverurl', 'https://example.org/lotgd/')
        _, _, again = self.page(admin)
        self.save(admin, again, {**ON, 'description': DESCRIPTION, 'address': self.fake.address})
        self.assertEqual('url=https%3A%2F%2Fexample.org%2Flotgd', self.fake.calls[1]['body'])
        self.noErrors()

    def test_a_refusal_or_a_list_that_does_not_answer_never_blocks_the_save(self):
        admin = self.signed_in()
        fields = {**ON, 'description': 'A realm.', 'address': self.fake.address}
        # The list says no, with markup in its reason: it is shown as text, escaped, and the settings are saved.
        self.fake.reply = (422, {'ok': False, 'error': '<b>description</b> is "bad" & <script>alert(1)</script>'}, {})
        _, _, body = self.page(admin)
        status, headers, saved = self.save(admin, body, fields)
        self.assertPage(status, headers, saved)
        self.assertEqual('1', self.stored('game_list_enabled'))
        self.assertEqual('A realm.', self.description())
        self.assertEqual(200, self.listing()[0])
        self.assertNotIn('<script>alert(1)</script>', saved)
        self.assertNotIn('<b>description</b>', saved)
        self.assertIn('&lt;b&gt;description&lt;/b&gt; is &quot;bad&quot; &amp; &lt;script&gt;', saved)
        self.assertIn('The list refused it: ', text(saved))
        self.assertIn('use Register again', text(saved))
        stored = json.loads(self.stored('game_list_result'))
        self.assertEqual((False, 422, 'refused'), (stored['ok'], stored['http'], stored['status']))
        # The result stays on the page, escaped there too.
        _, _, later = self.page(admin)
        self.assertIn('Last request to the list The list refused it: ', text(later))
        self.assertIn('&lt;script&gt;', later)
        self.assertNotIn('<script>alert(1)</script>', later)
        # A list that cannot be reached: saved, and the page says so.
        self.setting('game_list_enabled', '0')
        _, _, body = self.page(admin)
        gone = f'http://127.0.0.1:{free_port()}'
        status, headers, dead = self.save(admin, body, {**fields, 'address': gone})
        self.assertPage(status, headers, dead)
        self.assertEqual(('1', gone), (self.stored('game_list_enabled'), self.stored('game_list_address')))
        self.assertIn('Saved. Could not reach the list: ', text(dead))
        self.assertEqual('unreachable', json.loads(self.stored('game_list_result'))['status'])
        # A redirect is not followed, and an answer that is no JSON is a refusal with the status.
        calls = len(self.fake.calls)
        self.fake.reply = (302, b'', {'Location': self.fake.address + '/elsewhere'})
        _, _, body = self.page(admin)
        status, headers, moved = self.save(admin, body, fields)
        self.assertPage(status, headers, moved)
        self.assertEqual(['/register'], [c['path'] for c in self.fake.calls[calls:]], 'the redirect was not followed')
        self.assertIn('answered with a redirect', text(moved))
        self.fake.reply = (500, b'<html>oops</html>', {})
        _, _, body = self.page(admin)
        status, headers, broken = self.save(admin, body, fields)
        self.assertPage(status, headers, broken)
        self.assertIn('the list answered HTTP 500 without a reason', text(broken))
        self.assertEqual('1', self.stored('game_list_enabled'))
        self.noErrors()

    def test_register_again_sends_once_more_with_both_tokens_and_only_while_the_listing_is_on(self):
        self.listed(game_list_address=self.fake.address)
        admin = self.signed_in()
        _, _, body = self.page(admin)
        self.assertIn('Register again', text(body))
        tokens = self.tokens(body, 'gamelist_register')
        self.allow('staff/configuration.php?op=gamelist_register')
        url = 'staff/configuration.php?op=gamelist_register'
        # A GET, a POST with no token, a wrong one or only one of the two: refused, and nothing is sent.
        self.assertEqual(403, admin.request(url)[0])
        self.assertEqual(403, admin.request(url, {})[0])
        self.assertEqual(403, admin.request(url, {'csrf_token': '0' * 64, 'action_token': tokens['action_token']})[0])
        self.assertEqual(409, admin.request(url, {'csrf_token': tokens['csrf_token']})[0])
        self.assertEqual([], self.fake.calls)
        self.fake.reply = (200, {'ok': True, 'status': 'updated', 'name': 'Legend'}, {})
        status, headers, done = admin.request(url, tokens)
        self.assertPage(status, headers, done)
        self.assertEqual([('POST', '/register', 'url=https%3A%2F%2Fgame.example.org')], [(c['method'], c['path'], c['body']) for c in self.fake.calls])
        self.assertRegex(text(done), r'Listed on 127\.0\.0\.1 \(updated \d{4}-\d\d-\d\d \d\d:\d\d UTC\)\.')
        self.assertEqual('updated', json.loads(self.stored('game_list_result'))['status'])
        # The same tokens again are a repeated action; a form shown before the choices changed is stale.
        self.assertPage(*admin.request(url, tokens), 409)
        _, _, current = self.page(admin)
        stale = self.tokens(current, 'gamelist_register')
        self.setting('game_list_active', '0')
        self.assertPage(*admin.request(url, stale), 409)
        self.assertEqual(1, len(self.fake.calls))
        # While the listing is off there is nothing to register: refused, nothing sent.
        self.setting('game_list_enabled', '0')
        _, _, off = self.page(admin)
        self.assertNotIn('Register again', text(off))
        self.assertEqual(0, len(re.findall('gamelist_register', off)))
        self.setting('game_list_enabled', '1')
        _, _, on = self.page(admin)
        stale = self.tokens(on, 'gamelist_register')
        self.setting('game_list_enabled', '0')
        status, headers, refused = admin.request(url, stale)
        self.assertEqual(409, status)
        self.assertEqual(1, len(self.fake.calls))
        self.noErrors()

    def test_without_a_public_address_nothing_is_sent_and_the_page_says_why(self):
        self.listed(game_list_address=self.fake.address)
        self.setting('serverurl', 'http://game.example.org/')
        admin = self.signed_in()
        _, _, body = self.page(admin)
        self.assertIn('Register again', text(body))
        status, headers, done = self.register_again(admin, body)
        self.assertPage(status, headers, done)
        self.assertIn('Nothing was sent: the game address (Settings, Server and mail) is not a valid https:// address with no port', text(done))
        self.assertEqual([], self.fake.calls)
        self.assertEqual(('not-sent', False), (json.loads(self.stored('game_list_result'))['status'], json.loads(self.stored('game_list_result'))['ok']))
        # Turning it off with no public address sends nothing either, and the save still happens.
        self.fake.reply = (200, {'ok': True, 'status': 'removed'}, {})
        _, _, body = self.page(admin)
        status, headers, off = self.save(admin, body, {'description': DESCRIPTION, 'address': self.fake.address})
        self.assertPage(status, headers, off)
        self.assertEqual('0', self.stored('game_list_enabled'))
        self.assertIn('Nothing was sent: the game address', text(off))
        self.assertEqual([], self.fake.calls)
        self.noErrors()

    def test_the_real_transports_post_a_form_follow_nothing_and_read_at_most_16_kb(self):
        code = ("define('RESURRECTION_ENTRY', true); require getenv('ROOT') . '/src/autoload.php';"
                " $t = new Resurrection\\GameList\\HttpListTransport(getenv('MODE') === 'curl');"
                " echo json_encode($t->post(getenv('URL'), ['url' => 'https://game.example.org'], 'Test/1 (+https://game.example.org)', 5));")

        def post(mode, address):
            result = subprocess.run([self.php, '-r', code], capture_output=True, text=True, timeout=60,
                                    env=dict(os.environ, ROOT=str(ROOT), MODE=mode, URL=address + '/register'))
            self.assertEqual(0, result.returncode, result.stderr)
            return json.loads(result.stdout)
        for mode in ('streams', 'curl'):
            self.fake.calls.clear()
            self.fake.reply = (201, {'ok': True, 'status': 'added'}, {})
            answer = post(mode, self.fake.address)
            if mode == 'curl' and answer['error'] == 'curl is not loaded':
                continue
            self.assertEqual((201, None), (answer['status'], answer['error']), mode)
            self.assertEqual({'ok': True, 'status': 'added'}, json.loads(answer['body']), mode)
            call = self.fake.calls[0]
            self.assertEqual(('POST', '/register', 'url=https%3A%2F%2Fgame.example.org', 'application/x-www-form-urlencoded', 'Test/1 (+https://game.example.org)'),
                             (call['method'], call['path'], call['body'], call['headers']['content-type'], call['headers']['user-agent']), mode)
            self.fake.calls.clear()
            self.fake.reply = (302, b'', {'Location': self.fake.address + '/elsewhere'})
            moved = post(mode, self.fake.address)
            self.assertEqual(302, moved['status'], mode)
            self.assertEqual(['/register'], [c['path'] for c in self.fake.calls], mode + ': no redirect is followed')
            self.fake.reply = (404, {'ok': False, 'error': 'no'}, {})
            self.assertEqual((404, {'ok': False, 'error': 'no'}), (lambda r: (r['status'], json.loads(r['body'])))(post(mode, self.fake.address)), mode)
            self.fake.reply = (200, b'x' * 100_000, {})
            self.assertLessEqual(len(post(mode, self.fake.address)['body']), 16384, mode)
            silent = post(mode, f'http://127.0.0.1:{free_port()}')
            self.assertEqual(0, silent['status'], mode)
            self.assertRegex(silent['error'], r'\A[\x20-\x7e]{1,150}\Z', mode)
            # http to anywhere but this computer is not even tried.
            refused = post(mode, 'http://games.dragonsys.org')
            self.assertEqual(0, refused['status'])
            self.assertIn('https://', refused['error'])

    def test_only_staff_who_may_edit_the_settings_reach_the_page(self):
        self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [NO_EDIT_CONFIG, self.admin])
        staff = self.signed_in()
        status, headers, body = self.page(staff)
        self.assertNotIn('rz-gamelist-form', body)
        self.allow('staff/configuration.php?op=gamelist_save')
        status, _, _ = staff.request('staff/configuration.php?op=gamelist_save', {'enabled': '1', 'description': 'Sneaky.', 'address': ''})
        self.assertNotEqual(200, status)
        self.assertEqual('0', self.stored('game_list_enabled'))
        self.assertIsNone(self.description())
        # Signed out, the form is not there either.
        self.assertNotIn('rz-gamelist-form', Client(self.port).request('staff/configuration.php?op=gamelist')[2])


if __name__ == '__main__':
    unittest.main()
