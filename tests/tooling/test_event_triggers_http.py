"""A developer's "Special event triggers" over HTTP (maintenance task 22c; docs/MAINT22C-20261205.md).

With the Developer staff flag (SU_DEVELOPER), the forest, the village, the gardens, the graveyard and the inn list each
module event under "Special event triggers" (module_display_events(), lib/modules.php). Since the event security work of
2026-09-13 (8ceeb3c), handle_event() (lib/events.php) starts one only for a POST with this session's form token, but each
trigger stayed 1.1.2's link, a GET, so every one answered 403 "Invalid form submission." At 9499a4f the table's third
header also read "nchance", and the slow-event line handle_event() writes for a staff member with Debug output named two
variables that do not exist there, so an event that took a second or more answered 500.

Since maintenance task 22d (docs/MAINT22D-20261205.md) the slow-event line's "`n" is a line break (debug() writes a
line's codes as markup), and for a staff member who also manages modules, whose list holds the events of inactive
modules, an inactive secured event is named as turned off with no button: handle_event() refuses it, 403 "Event
unavailable.", as before. Since maintenance task 22e (docs/MAINT22E-20261205.md) every inactive event is: its row is
marked turned off with no button and a dash for its normalized chance, handle_event() refuses a trigger naming any of
them, and an active event's normalized chance is the game's own draw, over active events only.

These tests take the real path: the accounts sign in through the home page's form, press the actual links and the
buttons of the forms the pages offer, and follow every redirect by its Location header. Before each trigger the account
is reset as a player whose tab still shows the place would be: no event pending, and its kept navigation put back to
what the place's page stored when it rendered (test_debug_output_http.py's pattern).

No bundled module has an event outside the forest, so the village, the gardens, the graveyard and the inn list a
test-only module's event (FIXTURE), and the slow event is another test-only module (SLOW). Both are written into the
class's own copy of modules/ and its rows are removed after; neither is shipped. Every installed module is turned on
for the class, so that the forest lists every bundled event; the class puts them back, and removes the accounts it made.
As test_debug_output_http.py, the server runs on a symlinked copy of the tree with its own configuration file, on the
installed test database the shard's install left, with mail going to a capture.
"""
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
from php_runtime import supported_php, PHP_STRICT, php_json, php_output  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms  # noqa: E402
from test_staff_shell_http import DB_LOOP  # noqa: E402

PASSWORD = 'Synthetic event trigger password'
DEVELOPER, SLOWDEV, PLAYER, MANAGER = 'TriggerDeveloper', 'TriggerSlowDeveloper', 'TriggerPlayer', 'TriggerModuleManager'
# The bundled modules with a forest event: every installed module is on for the class, so each is listed.
FOREST_EVENTS = ['crazyaudrey', 'darkhorse', 'fairy', 'findgem', 'findgold', 'foilwench', 'glowingstream', 'goldmine']
# The secured events (resurrection_secured_event(), lib/event_security.php): each asks "Continue this encounter?" with an
# action token before its entrance runs. The choice that ends each one without a risk, where it offers choices.
DECLINE = {'crazyaudrey': 'run', 'fairy': 'dont', 'foilwench': 'dont', 'glowingstream': 'nodrink', 'goldmine': 'no'}
SECURED = ['crazyaudrey', 'fairy', 'findgem', 'findgold', 'foilwench', 'glowingstream', 'goldmine']
# Test-only modules, never shipped: an event in the four places no bundled module has one, with a choice of its own;
# and a forest event that takes more than a second. Each event's chance is 0, so none starts but by its trigger.
FIXTURE, SLOW, QUIET = 'rztriggerfixture', 'rzslowfixture', 'rzquietfixture'
FIXTURE_PLACES = ['village', 'gardens', 'graveyard', 'inn']
FIXTURE_CODE = """<?php
// A test-only module (tests/tooling/test_event_triggers_http.py, maintenance task 22c); never shipped.
function rztriggerfixture_getmoduleinfo() {
    return ['name' => 'Event trigger fixture', 'version' => '1.0', 'author' => 'Tests', 'category' => 'Tests', 'download' => ''];
}
function rztriggerfixture_install() { return true; }
function rztriggerfixture_uninstall() { return true; }
function rztriggerfixture_runevent($type, $link) {
    global $session;
    if (httpget('op') === 'fixturechoice') {
        output('The fixture event ends in %s.', $type);
        $session['user']['specialinc'] = '';
        return;
    }
    $session['user']['specialinc'] = 'module:rztriggerfixture';
    output('The fixture event begins in %s.', $type);
    addnav('Make the fixture choice', $link . 'op=fixturechoice');
}
"""
SLOW_CODE = """<?php
// A test-only module (tests/tooling/test_event_triggers_http.py, maintenance task 22c); never shipped.
function rzslowfixture_getmoduleinfo() {
    return ['name' => 'Slow event fixture', 'version' => '1.0', 'author' => 'Tests', 'category' => 'Tests', 'download' => ''];
}
function rzslowfixture_install() { return true; }
function rzslowfixture_uninstall() { return true; }
function rzslowfixture_runevent($type, $link) {
    global $session;
    usleep(1200000);
    output('The slow fixture event took its time in %s.', $type);
    $session['user']['specialinc'] = '';
}
"""
# A test-only event that ends at once, with no links of its own, as chipmunks does: the place is drawn below it
# (maintenance task 55, issue #55).
QUIET_CODE = """<?php
// A test-only module (tests/tooling/test_event_triggers_http.py, maintenance task 55); never shipped.
function rzquietfixture_getmoduleinfo() {
    return ['name' => 'Quiet event fixture', 'version' => '1.0', 'author' => 'Tests', 'category' => 'Tests', 'download' => ''];
}
function rzquietfixture_install() { return true; }
function rzquietfixture_uninstall() { return true; }
function rzquietfixture_runevent($type, $link) {
    global $session;
    output('The quiet fixture event passes in %s.', $type);
    $session['user']['specialinc'] = '';
}
"""
# The game's own draw for an account in a place, as module_events() draws: module_collect_events() without inactive
# modules, in the class's tree (its modules/ holds the test-only ones), on the test database, with the data cache in the
# folder CACHE names when it names one. {module: normalized chance}. Any PHP message stops it, naming the message, as the
# game's own error handler does (maintenance task 22f: on CI's PHP, display_errors=1, a deprecation printed before the
# JSON made it unreadable). The request is the place's page, as common.php sets it up (php_generic_environment()): the
# translator reads its address.
DRAW = r"""
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
chdir(getenv('TREE')); define('RESURRECTION_ENTRY', true); require 'src/autoload.php'; require getenv('CONFIG');
foreach (['constants', 'dbwrapper_pdo', 'datacache', 'settings', 'modules', 'output', 'translator', 'sanitize', 'holiday_texts', 'http',
          'datetime', 'e_rand', 'buffs', 'tempstat', 'pageparts', 'debuglog', 'addnews', 'arrayutil', 'php_generic_environment'] as $library)
    require_once "lib/$library.php";
$_SERVER['SCRIPT_NAME'] = $_SERVER['REQUEST_URI'] = '/' . getenv('SCRIPT');
php_generic_environment();
$GLOBALS['DB_PREFIX'] = ''; $GLOBALS['settings'] = null;
$GLOBALS['DB_USEDATACACHE'] = getenv('CACHE') ? 1 : 0; $GLOBALS['DB_DATACACHEPATH'] = (string)getenv('CACHE');
db_connect($DB_HOST, $DB_USER, $DB_PASS); db_select_db($DB_NAME);
$user = db_query('SELECT * FROM accounts WHERE acctid=?', true, [(int)getenv('ACCTID')])[0];
$user['prefs'] = []; $user['loggedin'] = true;
$GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'bufflist' => [], 'allowednavs' => []];
foreach (['module_settings', 'module_prefs', 'modulehook_queries', 'module_preload', 'navschema', 'navbysection', 'translation_namespace_stack',
          'blocked_modules', 'unblocked_modules', 'playermount', 'companions'] as $name) $GLOBALS[$name] = [];
$GLOBALS['block_all_modules'] = false; $GLOBALS['injected_modules'] = [0 => [], 1 => []];
$GLOBALS['translation_namespace'] = ''; $GLOBALS['navsection'] = ''; $GLOBALS['output'] = '';
translator_setup();
$draw = [];
foreach (module_collect_events(getenv('PLACE')) as $event) $draw[$event['modulename']] = $event['normchance'];
echo json_encode($draw);
"""
# Each place: its script and the address of the link to it the game offers (the graveyard from the Shades).
PLACES = {'forest': 'forest.php', 'village': 'village.php', 'gardens': 'gardens.php', 'graveyard': 'graveyard.php', 'inn': 'inn.php'}
# A real error page or PHP's own message (display_errors is off, so these come only from the game's own error page).
PHP_ERROR = re.compile(r'(?i)fatal error|uncaught|<b>(?:warning|notice|deprecated)</b>:')
SPECIAL = 'Something Special!'


def offered(body):
    """The game's own links on a page, in order: each href, entities decoded, the c= counter dropped."""
    found = []
    for href in re.findall(r'<a\s[^>]*href=["\']([^"\']+)["\']', body):
        href = html.unescape(href).lstrip('/')
        if href.startswith(('#', 'http:', 'https:', 'mailto:', 'javascript:')) or not href.split('?')[0].endswith('.php'):
            continue
        found.append(href)
    return found


def bare(href):
    """A link's address without the game's c= counter."""
    script, _, query = href.partition('?')
    parts = [part for part in query.split('&') if part and not re.fullmatch(r'c=[0-9]+-[0-9]{6}', part)]
    return script + ('?' + '&'.join(parts) if parts else '')


def trigger_table(body):
    """The "Special event triggers" table: (headers, [(name, control)]). A control is ('POST', action, fields, method) for
    a form, ('GET', href, None, None) for a link, and ('OFF', note, None, None) for a row with neither, an event turned
    off (maintenance task 22d): its name, and the note beside it."""
    at = body.find('Special event triggers:')
    if at < 0:
        return None, []
    start = body.index('<table', at)
    table = body[start:body.index('</table>', start)]
    rows = re.findall(r'<tr[^>]*>(.*?)</tr>', table, re.S)
    headers = [text(cell).strip() for cell in re.findall(r'<td[^>]*>(.*?)</td>', rows[0], re.S)]
    triggers = []
    for row in rows[1:]:
        cell = re.findall(r'<td[^>]*>(.*?)</td>', row, re.S)[0]
        form = re.search(r'<form\b([^>]*)>(.*?)</form>', cell, re.S)
        if form:
            attributes = dict((name.lower(), html.unescape(value)) for name, value in re.findall(r"""(\w+)=['"]([^'"]*)['"]""", form.group(1)))
            fields = Forms()
            fields.feed(form.group(0))
            button = re.search(r'<button\b[^>]*>(.*?)</button>', form.group(2), re.S)
            triggers.append((text(button.group(1)).strip() if button else '',
                             ('POST', attributes.get('action', ''), dict(fields.forms[0][1]), attributes.get('method', '').upper())))
        elif re.search(r'<a\s', cell):
            link = re.search(r"""<a\s[^>]*href=['"]([^'"]+)['"][^>]*>(.*?)</a>""", cell, re.S)
            triggers.append((text(link.group(2)).strip(), ('GET', html.unescape(link.group(1)), None, None)))
        else:
            note = re.search(r"<span class='rz-cell-note'>(.*?)</span>", cell, re.S)
            name = cell[:note.start()] if note else cell
            triggers.append((text(name).strip(), ('OFF', text(note.group(1)).strip() if note else '', None, None)))
    return headers, triggers


def trigger_chances(body):
    """The triggers table's chances: {name: (raw chance, normalized chance)}, each as the page writes it."""
    headers, triggers = trigger_table(body)
    start = body.index('<table', body.index('Special event triggers:'))
    table = body[start:body.index('</table>', start)]
    rows = re.findall(r'<tr[^>]*>(.*?)</tr>', table, re.S)[1:]
    cells = [[text(cell).strip() for cell in re.findall(r'<td[^>]*>(.*?)</td>', row, re.S)] for row in rows]
    return {name: (row[1], row[2]) for (name, _), row in zip(triggers, cells)}


class EventTriggersHttpTests(game_clock.ClockPinned):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-event-triggers-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'modules', 'resurrection-setup.php', 'resurrection-setup-failures.php'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        # The class's own modules/: the tree's modules, and the two test-only ones beside them.
        modules = cls.tree / 'modules'
        modules.mkdir()
        for entry in (ROOT / 'modules').iterdir():
            os.symlink(entry, modules / entry.name)
        (modules / (FIXTURE + '.php')).write_text(FIXTURE_CODE)
        (modules / (SLOW + '.php')).write_text(SLOW_CODE)
        (modules / (QUIET + '.php')).write_text(QUIET_CODE)
        os.chmod(modules, 0o755)
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        for path in (work, cls.tree, cls.sessions):
            os.chmod(path, 0o777 if path == cls.sessions else 0o755)
        os.chmod(cls.error_log, 0o666)
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        try:
            cls.db = subprocess.Popen([cls.php, '-r', DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: row['active'] for row in cls.query('SELECT modulename,active FROM modules')}
            for name in (FIXTURE, SLOW, QUIET):
                cls.query('DELETE FROM module_event_hooks WHERE modulename=?', [name])
                cls.query('DELETE FROM modules WHERE modulename=?', [name])
            cls.query("UPDATE modules SET active=1 WHERE modulename<>'villages'")
            cls.accounts = {}
            for login, flags in ((DEVELOPER, cls.flags['SU_DEVELOPER']), (SLOWDEV, cls.flags['SU_DEVELOPER'] | cls.flags['SU_DEBUG_OUTPUT']),
                                 (PLAYER, 0), (MANAGER, cls.flags['SU_DEVELOPER'] | cls.flags['SU_MANAGE_MODULES'])):
                cls.accounts[login] = cls.make_account(login, flags)
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.arguments, cls.environment = arguments, environment
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                statements = []
                for name in (FIXTURE, SLOW, QUIET):
                    statements += [('DELETE FROM module_event_hooks WHERE modulename=?', [name]), ('DELETE FROM modules WHERE modulename=?', [name])]
                for acctid in getattr(cls, 'accounts', {}).values():
                    statements += [('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid]),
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
        """An account with PASSWORD, seen now (no new day waits), at the village, alive, with a specialty (Foilwench asks
        for one): its acctid."""
        address = login.lower() + '@example.org'
        values = {'login': login, 'name': 'Farmboy ' + login, 'password': cls.hash, 'superuser': flags, 'emailaddress': address,
                  'emailverified': address, 'locked': 0, 'emailvalidation': '', 'lastip': '192.0.2.14', 'uniqueid': hashlib.md5(login.encode()).hexdigest(),
                  'regdate': '2026-12-01 00:00:00', 'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:0:{}',
                  'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': '', 'race': 'Human',
                  'specialty': 'TS', 'turns': 10, 'gems': 0, 'gold': 0}
        cls.query('DELETE FROM accounts WHERE login=?', [login])
        columns = ','.join('`' + k + '`' for k in values)
        cls.query('INSERT INTO accounts (' + columns + ',laston,lasthit,lastmotd) VALUES (' + ','.join('?' * len(values)) + ',NOW(),NOW(),NOW())', list(values.values()))
        acctid = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        cls.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        return acctid

    def install_fixture(self, name, places, active=1, chance='return 0;'):
        """A test-only module's rows: installed, on (or off), its event in `places` with chance 0 (or `chance`); removed
        when the test ends."""
        self.query('INSERT INTO modules (modulename,active,version) VALUES (?,?,?)', [name, active, '1.0'])
        for place in places:
            self.query('INSERT INTO module_event_hooks (event_type,modulename,event_chance) VALUES (?,?,?)', [place, name, chance])

        def remove():
            self.query('DELETE FROM module_event_hooks WHERE modulename=?', [name])
            self.query('DELETE FROM modules WHERE modulename=?', [name])
        self.addCleanup(remove)

    # The player's path ----------------------------------------------------------------------------------------------

    def local(self, base, location, port=None):
        origin = f'http://127.0.0.1:{port or self.port}/'
        absolute = urllib.parse.urljoin(origin + base, location)
        self.assertTrue(absolute.startswith(origin), absolute)
        return absolute[len(origin):]

    def follow(self, browser, path, data=None, method=None):
        """The request, then every redirect by its Location header: the final (path, status, body)."""
        hops = 0
        while True:
            status, headers, body = browser.request(path, data, method)
            if status not in (301, 302, 303, 307, 308):
                return path, status, body
            hops += 1
            self.assertLess(hops, 10, path)
            path, data, method = self.local(path, headers['Location'], browser.port), None, None

    def log_lines(self, start):
        with self.error_log.open(errors='replace') as log:
            log.seek(start)
            return [line for line in log.read().splitlines() if line.strip()]

    def press(self, browser, href, data=None, method=None):
        """Presses a link (or submits a form's fields to its action): the final (path, status, body), and what the PHP
        error log gained."""
        start = self.error_log.stat().st_size
        path, status, body = self.follow(browser, href, data, method)
        return path, status, body, self.log_lines(start)

    def press_control(self, browser, control):
        """Presses a trigger as the page offers it: a form's button posts its fields, a link is a GET."""
        method, address, fields, _ = control
        if method == 'POST':
            return self.press(browser, address, fields, 'POST')
        return self.press(browser, address)

    def sign_in(self, login, alive=True, port=None):
        """Signs `login` in through the home page's form and presses on to the village (the Shades for the dead) by the
        links the game offers, on the class's server or the one at `port`: (browser, path, body)."""
        acctid = self.accounts[login]
        if alive:
            self.query("UPDATE accounts SET alive=1, hitpoints=10, specialinc='', specialmisc='', restorepage='village.php' WHERE acctid=?", [acctid])
        self.query("UPDATE accounts SET allowednavs='a:0:{}', loggedin=0, laston=NOW(), lasthit=NOW() WHERE acctid=?", [acctid])
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
        browser = Browser(port or self.port)
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        forms = Forms()
        forms.feed(home)
        form = [dict(fields) for action, fields in forms.forms if action == 'login.php']
        self.assertEqual(1, len(form))
        path, status, body, errors = self.press(browser, 'login.php', {**form[0], 'name': login, 'password': PASSWORD})
        self.assertEqual((200, []), (status, errors), path)
        for _ in range(3):
            if path.split('?')[0] in ('village.php', 'shades.php'):
                return browser, path, body
            way = [href for href in offered(body) if href.split('?')[0] in ('village.php', 'shades.php')]
            self.assertTrue(way, 'the sign-in did not lead to the village: ' + text(body)[:500])
            path, status, body, errors = self.press(browser, way[0])
            self.assertEqual((200, []), (status, errors), path)
        self.fail('the sign-in did not lead to the village')

    def go(self, browser, body, script):
        """Presses the page's link to `script`: (path, body)."""
        links = [href for href in offered(body) if href.split('?')[0] == script and '?' not in bare(href)]
        self.assertTrue(links, f'no link to {script} on the page: ' + text(body)[:400])
        path, status, body, errors = self.press(browser, links[0])
        self.assertEqual((200, []), (status, errors), text(body)[:400])
        self.assertEqual(script, path.split('?')[0])
        return path, body

    def draw(self, login, place, cache=None):
        """The game's own draw for `login` in `place` (DRAW), with the data cache in `cache` when given: {module:
        normalized chance}. A PHP message, a failure or anything but the JSON fails the test with DRAW's stdout and stderr."""
        result = subprocess.run([self.php, '-r', DRAW], capture_output=True, text=True, timeout=60,
                                env=dict(os.environ, TREE=str(self.tree), CONFIG=str(self.config), ACCTID=str(self.accounts[login]), PLACE=place,
                                         SCRIPT=PLACES[place], CACHE=str(cache or '')))
        return php_json(result, 'DRAW')

    def cached_server(self):
        """A second server on the class's tree, sessions and error log, whose configuration file turns the data cache on
        (DB_USEDATACACHE, as a host sets it), with the cache in a folder of its own: (cache folder, port). Stopped and
        removed when the test ends."""
        work = Path(self.work.name)
        cache = work / 'datacache'
        cache.mkdir()
        os.chmod(cache, 0o777)
        config = work / 'dbconnect-cached.php'
        config.write_text(self.config.read_text().replace('$DB_USEDATACACHE = 0;', '$DB_USEDATACACHE = 1;')
                          .replace("$DB_DATACACHEPATH = '';", '$DB_DATACACHEPATH = ' + json.dumps(str(cache)) + ';'))
        self.assertIn('$DB_USEDATACACHE = 1;', config.read_text())
        tree = work / 'tree-cached'
        tree.mkdir()
        for entry in self.tree.iterdir():
            if entry.name != 'dbconnect.php':
                os.symlink(entry, tree / entry.name)
        os.symlink(config, tree / 'dbconnect.php')
        os.chmod(tree, 0o755)
        server, port = start_php_server(self.arguments, tree, tree, self.environment, work / 'server-cached.out')

        def stop():
            server.terminate()
            server.wait(timeout=10)
        self.addCleanup(stop)
        return cache, port

    @staticmethod
    def cached_events(cache, name):
        """The modules whose event rows the data cache entry `name` holds (a serialized array of module_event_hooks rows,
        lib/datacache.php), sorted; None when there is no such entry."""
        entry = Path(cache) / ('datacache_' + name)
        if not entry.exists():
            return None
        return sorted(re.findall(r's:10:"modulename";s:[0-9]+:"([^"]*)"', entry.read_text(errors='replace')))

    def search_forest(self, port):
        """The player's draw: PLAYER signs in on the server at `port`, presses Forest, then Look for Something to Kill
        and its button (a POST, the form the page offers). The forest's chance of a special event is 100 for the test, so
        the search draws (module_events(), lib/forest_encounter.php): (path, body)."""
        self.query("UPDATE accounts SET badguy='', turns=10 WHERE acctid=?", [self.accounts[PLAYER]])
        browser, path, body = self.sign_in(PLAYER, port=port)
        path, body = self.go(browser, body, 'forest.php')
        search = [href for href in offered(body) if bare(href) == 'forest.php?op=search']
        self.assertTrue(search, text(body)[:400])
        path, status, body, errors = self.press(browser, search[0])
        self.assertEqual((200, []), (status, errors), text(body)[:300])
        forms = Forms()
        forms.feed(body)
        form = [dict(fields) for action, fields in forms.forms if action == 'forest.php?op=search']
        self.assertEqual(1, len(form), text(body)[:400])
        path, status, body, errors = self.press(browser, 'forest.php?op=search', form[0], 'POST')
        self.assertEqual((200, []), (status, errors), text(body)[:300])
        self.assertNotRegex(body, PHP_ERROR)
        return path, body

    def stored(self, login):
        acctid = self.accounts[login]
        row = self.query('SELECT a.allowednavs, a.restorepage, o.output FROM accounts a JOIN accounts_output o ON o.acctid=a.acctid WHERE a.acctid=?', [acctid])[0]
        return row['allowednavs'], row['restorepage'], row['output']

    def reset(self, login, kept):
        """The account as a player whose tab still shows the place: no event pending, and its kept navigation as the
        place's page stored it."""
        acctid = self.accounts[login]
        self.query("UPDATE accounts SET specialinc='', specialmisc='', badguy='', allowednavs=?, restorepage=?, laston=NOW(), lasthit=NOW() "
                   'WHERE acctid=?', [kept[0], kept[1], acctid])
        self.query('UPDATE accounts_output SET output=? WHERE acctid=?', [kept[2], acctid])

    def pending(self, login):
        return self.query('SELECT specialinc FROM accounts WHERE acctid=?', [self.accounts[login]])[0]['specialinc']

    def assertStarted(self, page, label):
        """The event began: 200, nothing in the PHP error log, the game's "Something Special!" and no refusal."""
        path, status, body, errors = page
        self.assertEqual(200, status, f'{label}: ' + text(body)[:300])
        self.assertEqual([], errors, label)
        self.assertIn(SPECIAL, text(body), label)
        self.assertNotIn('Invalid form submission', body, label)
        self.assertNotIn('That action has expired', text(body), label)
        self.assertNotIn('Event unavailable', body, label)
        self.assertNotRegex(body, PHP_ERROR)

    def continue_form(self, body):
        """The secured event's confirmation: its one form, "Continue", posting to the forest with an action token."""
        forms = Forms()
        forms.feed(body)
        found = [(action, dict(fields)) for action, fields in forms.forms if action.startswith('forest.php?op=')]
        self.assertEqual(1, len(found), text(body)[:400])
        self.assertIn('action_token', found[0][1])
        self.assertIn('Continue this encounter?', text(body))
        return found[0]

    def place_triggers(self, body, place):
        """The place's triggers, its table's headers and its class checked (a subtest, so that the triggers are pressed
        either way): since maintenance task 22d the table is the event-triggers grid, whose cells sit in the middle of each
        row, beside its button (tests/tooling/test_ui_forms.py checks the rule, tests/browser/event_triggers.py the rows)."""
        headers, triggers = trigger_table(body)
        at = body.find('Special event triggers:')
        table = re.search(r'<table\b[^>]*>', body[at:]) if at >= 0 else None
        with self.subTest(place=place, headers=headers):
            self.assertEqual(['Name', 'Raw Chance', 'Normalized Chance'], headers, place)
            self.assertIn("class='rz-grid rz-event-triggers'", table.group(0) if table else '', place)
        return triggers

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_every_trigger_starts_its_event_in_all_five_places(self):
        """TESTS 1: a staff account with the Developer flag opens each of the five places by its link and presses every
        listed trigger through its form; each event starts ("Something Special!") without an error, and its own choices
        work after it. The table's headers read Name, Raw Chance and Normalized Chance. At 9499a4f every trigger was a
        link and each answered 403; the third header read "nchance"."""
        self.install_fixture(FIXTURE, FIXTURE_PLACES)
        browser, path, body = self.sign_in(DEVELOPER)
        self.assertEqual('village.php', path.split('?')[0], text(body)[:300])
        village, village_kept = body, self.stored(DEVELOPER)
        record = []
        for place in ('forest', 'village', 'gardens', 'inn', 'graveyard'):
            script = PLACES[place]
            if place == 'graveyard':
                # The graveyard is the dead's: the developer dies, signs in again and goes there from the Shades.
                self.query('UPDATE accounts SET alive=0, hitpoints=0, restorepage=? WHERE acctid=?', ['shades.php', self.accounts[DEVELOPER]])
                browser, path, body = self.sign_in(DEVELOPER, alive=False)
                self.assertEqual('shades.php', path.split('?')[0], text(body)[:300])
                path, body = self.go(browser, body, script)
            elif place == 'village':
                self.reset(DEVELOPER, village_kept)
                path, body = 'village.php', village
            else:
                self.reset(DEVELOPER, village_kept)
                path, body = self.go(browser, village, script)
            kept = self.stored(DEVELOPER)
            triggers = self.place_triggers(body, place)
            names = [name for name, _ in triggers]
            self.assertEqual(FOREST_EVENTS if place == 'forest' else [FIXTURE], names, place)
            for name, control in triggers:
                with self.subTest(place=place, trigger=name):
                    self.reset(DEVELOPER, kept)
                    page = self.press_control(browser, control)
                    self.assertStarted(page, f'{place}: {name}')
                    record.append((place, name, control[0], page[1]))
                    self.follow_the_event(browser, place, name, page)
            # Every trigger is a POST form that carries this session's form token, its address the link's.
            for name, (method, address, fields, form_method) in triggers:
                with self.subTest(place=place, form=name):
                    self.assertEqual(('POST', 'POST'), (method, form_method))
                    self.assertEqual(f'{script}?eventhandler=module-{name}', address)
                    self.assertEqual(['csrf_token'], sorted(fields))
                    self.assertRegex(fields['csrf_token'], r'\A[0-9a-f]{64}\Z')
            with self.subTest(place=place, links='eventhandler='):
                self.assertNotIn('eventhandler=', ' '.join(offered(body)), place)
        self.assertEqual(len(FOREST_EVENTS) + len(FIXTURE_PLACES), len(record))

    def follow_the_event(self, browser, place, name, page):
        """After a trigger: the event's own choices. A secured event's confirmation posts its entrance; its declining
        choice, where it has choices, asks again and ends it. The Dark Horse's entrance offers its tavern; the fixture
        offers its one choice."""
        path, status, body, errors = page
        login = DEVELOPER
        if name in SECURED:
            action, fields = self.continue_form(body)
            self.assertEqual('forest.php?op=', action)
            self.assertEqual(f'module:{name}', self.pending(login))
            path, status, body, errors = self.press(browser, action, fields, 'POST')
            self.assertEqual((200, []), (status, errors), f'{name}: ' + text(body)[:300])
            self.assertNotRegex(body, PHP_ERROR)
            if name in DECLINE:
                decline = [href for href in offered(body) if bare(href) == f'forest.php?op={DECLINE[name]}']
                self.assertEqual(1, len(decline), f'{name}: ' + text(body)[:600])
                path, status, body, errors = self.press(browser, decline[0])
                self.assertEqual((200, []), (status, errors))
                action, fields = self.continue_form(body)
                self.assertEqual(f'forest.php?op={DECLINE[name]}', action)
                path, status, body, errors = self.press(browser, action, fields, 'POST')
                self.assertEqual((200, []), (status, errors), f'{name}: ' + text(body)[:300])
            self.assertEqual('', self.pending(login), name)
            self.assertNotRegex(body, PHP_ERROR)
        elif name == 'darkhorse':
            self.assertIn('A cluster of trees nearby looks familiar', text(body))
            tavern = [href for href in offered(body) if bare(href) == 'forest.php?op=tavern']
            self.assertEqual(1, len(tavern))
            path, status, body, errors = self.press(browser, tavern[0])
            self.assertEqual((200, []), (status, errors))
            self.assertIn('You stand near the entrance of the tavern', text(body))
            self.assertEqual('module:darkhorse', self.pending(login))
        else:
            self.assertIn(f'The fixture event begins in {place}.', text(body))
            self.assertEqual(f'module:{FIXTURE}', self.pending(login))
            choice = [href for href in offered(body) if bare(href) == f'{PLACES[place]}?op=fixturechoice']
            self.assertEqual(1, len(choice), text(body)[:400])
            path, status, body, errors = self.press(browser, choice[0])
            self.assertEqual((200, []), (status, errors), text(body)[:300])
            self.assertIn(f'The fixture event ends in {place}.', text(body))
            self.assertEqual('', self.pending(login))

    def test_the_trigger_checks_hold(self):
        """TESTS 2: the checks handle_event() makes stay as they were. On the developer's forest page, a GET to a trigger's
        address answers 403, and so does a POST without the token or with another one: none starts the event, and each
        answers in the game's frame ("That action has expired. Nothing was changed."). A player without the Developer
        flag sees no triggers, and the same POST, with their own session's token, starts no event: refused by the
        navigation check, and, with the address allowed, the forest as before. At 9499a4f the trigger the page offered
        was a link, not this form."""
        browser, path, body = self.sign_in(DEVELOPER)
        self.assertEqual('village.php', path.split('?')[0], text(body)[:300])
        path, body = self.go(browser, body, 'forest.php')
        kept = self.stored(DEVELOPER)
        triggers = dict(self.place_triggers(body, 'forest'))
        method, address, fields, form_method = triggers['findgold']
        self.assertEqual(('POST', 'POST', 'forest.php?eventhandler=module-findgold'), (method, form_method, address))
        gold = self.query('SELECT gold FROM accounts WHERE acctid=?', [self.accounts[DEVELOPER]])[0]['gold']
        for label, data, call in (('a GET', None, None), ('a POST without the token', {}, 'POST'),
                                  ('a POST with another token', {'csrf_token': '0' * 64}, 'POST')):
            with self.subTest(request=label):
                self.reset(DEVELOPER, kept)
                path, status, page, errors = self.press(browser, address, data, call)
                # On a game page the refusal answers in the game's frame (resurrection_refuse_action(), Phase 6 task
                # 22); its plain text elsewhere is "Invalid form submission.".
                self.assertEqual(403, status, f'{label}: ' + text(page)[:300])
                self.assertIn('That action has expired. Nothing was changed.', text(page))
                self.assertNotIn(SPECIAL, text(page))
                self.assertEqual('', self.pending(DEVELOPER))
        self.assertEqual(gold, self.query('SELECT gold FROM accounts WHERE acctid=?', [self.accounts[DEVELOPER]])[0]['gold'])
        # The form itself starts it.
        self.reset(DEVELOPER, kept)
        self.assertStarted(self.press(browser, address, fields, 'POST'), 'findgold')

        # A player without the flag.
        browser, path, village = self.sign_in(PLAYER)
        self.assertEqual('village.php', path.split('?')[0])
        forms = Forms()
        forms.feed(village)
        token = next(dict(fields)['csrf_token'] for _, fields in forms.forms if 'csrf_token' in dict(fields))
        path, body = self.go(browser, village, 'forest.php')
        self.assertNotIn('Special event triggers', text(body))
        self.assertNotIn('eventhandler', body)
        self.assertEqual((None, []), trigger_table(body))
        kept = self.stored(PLAYER)
        before = self.query('SELECT gold, gems, specialinc FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0]
        path, status, page, errors = self.press(browser, address, {'csrf_token': token}, 'POST')
        self.assertEqual('badnav.php', path.split('?')[0])
        self.assertEqual((200, []), (status, errors))
        self.assertNotIn(SPECIAL, text(page))
        self.assertEqual(before, self.query('SELECT gold, gems, specialinc FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0])
        # With the address allowed in the player's kept navigation, handle_event()'s own check: the forest as before.
        allowed = self.php_eval('echo serialize(unserialize(' + json.dumps(kept[0]) + ', ["allowed_classes" => false]) + ['
                                + json.dumps(address) + ' => true]);')
        self.reset(PLAYER, (allowed, kept[1], kept[2]))
        path, status, page, errors = self.press(browser, address, {'csrf_token': token}, 'POST')
        self.assertEqual(('forest.php', 200, []), (path.split('?')[0], status, errors), text(page)[:300])
        self.assertNotIn(SPECIAL, text(page))
        self.assertIn('The Forest, home to evil creatures', text(page))
        self.assertEqual(before, self.query('SELECT gold, gems, specialinc FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0])

    def test_an_event_that_ends_at_once_leaves_the_place_usable(self):
        """Maintenance task 55 (issue #55): an event that ends at once, with no links of its own (QUIET, test-only, as
        chipmunks), leaves the place drawn below it. Its links and the return page were built from the trigger's address
        (?eventhandler=), so the commentary's Refresh repeated the trigger as a GET and was refused (403, "That action has
        expired"), and the return page led a sign-in back to that refusal. Now none of the page's links carries the
        trigger, the return page is the place, Refresh shows the place again, and badnav.php shows the kept page."""
        self.install_fixture(QUIET, ['village', 'gardens'])
        browser, path, village = self.sign_in(DEVELOPER)
        self.assertEqual('village.php', path.split('?')[0], text(village)[:300])
        village_kept = self.stored(DEVELOPER)
        for place in ('village', 'gardens'):
            script = PLACES[place]
            with self.subTest(place=place):
                self.reset(DEVELOPER, village_kept)
                body = village if place == 'village' else self.go(browser, village, script)[1]
                kept = self.stored(DEVELOPER)
                triggers = dict(self.place_triggers(body, place))
                self.assertIn(QUIET, triggers)
                self.reset(DEVELOPER, kept)
                page = self.press_control(browser, triggers[QUIET])
                self.assertStarted(page, f'{place}: {QUIET}')
                body = page[2]
                self.assertIn(f'The quiet fixture event passes in {place}.', text(body))
                links = offered(body)
                self.assertNotIn('eventhandler=', ' '.join(links), place)
                self.assertEqual(script, self.stored(DEVELOPER)[1])
                refresh = [href for href in links if bare(href).split('?')[0] == script and 'refresh=1' in href]
                self.assertTrue(refresh, f'no Refresh link: ' + ' '.join(links))
                path, status, again, errors = self.press(browser, refresh[0])
                self.assertEqual((script, 200, []), (path.split('?')[0], status, errors), text(again)[:300])
                self.assertNotIn('That action has expired', text(again))
                self.assertNotRegex(again, PHP_ERROR)
                path, status, kept_page, errors = self.press(browser, 'badnav.php')
                self.assertEqual((200, []), (status, errors), text(kept_page)[:300])
                self.assertNotIn('That action has expired', text(kept_page))
                self.assertNotIn('eventhandler=', ' '.join(offered(kept_page)))

    def test_a_slow_event_writes_its_line_and_the_page_answers(self):
        """TESTS 3: a staff member with Debug output and the Developer flag starts an event that takes more than a second
        (SLOW, test-only) by its trigger: the page answers 200 with nothing in the PHP error log, and its debug output
        holds the slow-event line, naming the place and the module, its "`n" a line break: no debug line holds a backtick.
        At 9499a4f the line named two variables that do not exist there, and the page answered 500; at a7f5775 it ended in
        the code itself (maintenance task 22d)."""
        self.install_fixture(SLOW, ['forest'])
        browser, path, body = self.sign_in(SLOWDEV)
        self.assertEqual('village.php', path.split('?')[0])
        path, body = self.go(browser, body, 'forest.php')
        triggers = dict(self.place_triggers(body, 'forest'))
        self.assertIn(SLOW, triggers)
        page = self.press_control(browser, triggers[SLOW])
        self.assertStarted(page, SLOW)
        body = page[2]
        self.assertIn('The slow fixture event took its time in forest.', text(body))
        lines = re.findall(r"<div class='debug'>(.*?)</div>", body, re.S)
        slow = [line for line in lines if line.startswith('Slow Event (')]
        self.assertEqual(1, len(slow), lines)
        # Its "`n" is a line break (maintenance task 22d): at a7f5775 the line ended in the code itself.
        self.assertRegex(slow[0], r'\ASlow Event \(1\.[0-9]+s\): forest - rzslowfixture<br>\n\Z')
        for line in lines:
            self.assertNotIn('`', line)
        self.assertEqual('', self.pending(SLOWDEV))

    def test_every_turned_off_event_is_marked_and_refused_and_the_chances_are_the_draws(self):
        """TESTS 1 (maintenance task 22e): a staff member with the Developer and Manage modules flags, whose list holds the
        events of inactive modules too, opens the forest by its link with one secured event's module off (findgold) and
        one whose event is not secured off (darkhorse). Each is listed by name, marked turned off, with no button and a
        dash for its normalized chance; its raw chance is as before. A POST naming either, with this page's form token,
        answers 403 "Event unavailable." with its way out, the village, and spends nothing. The active events'
        normalized chances, the test-only event's 50 among the bundled events' 100, sum to 100 within rounding and are
        the game's own draw, worked out by the game's code over active events. An active event still starts from its
        button. At 73df037 darkhorse had a button and started; every normalized chance was worked out over every listed
        event, the turned-off ones included (maintenance task 22d's test, which this one replaces, pinned the button)."""
        self.install_fixture(FIXTURE, ['forest'], chance='return 50;')
        off = ['darkhorse', 'findgold']
        for name in off:
            self.query('UPDATE modules SET active=0 WHERE modulename=?', [name])
            self.addCleanup(self.query, 'UPDATE modules SET active=1 WHERE modulename=?', [name])
        browser, path, body = self.sign_in(MANAGER)
        self.assertEqual('village.php', path.split('?')[0], text(body)[:300])
        path, body = self.go(browser, body, 'forest.php')
        kept = self.stored(MANAGER)
        triggers = self.place_triggers(body, 'forest')
        self.assertEqual(sorted(FOREST_EVENTS + [FIXTURE]), [name for name, _ in triggers])
        triggers = dict(triggers)
        chances = trigger_chances(body)
        table = body[body.index('<table', body.index('Special event triggers:')):]
        rows = re.findall(r'<tr[^>]*>(.*?)</tr>', table[:table.index('</table>')], re.S)
        for name in off:
            with self.subTest(turned_off=name):
                # Its name, marked turned off, no button, form or link in its row, and a dash; its raw chance as before.
                self.assertEqual(('OFF', 'Turned off', None, None), triggers[name])
                row = next(r for r in rows if re.search(r'<td>' + name + r'\b', r))
                self.assertNotRegex(row, r'<(?:button|form|a)\b')
                self.assertEqual(('100', '-'), chances[name])
        # Every active event keeps its button: a POST form to its trigger's address.
        active = [name for name in triggers if name not in off]
        for name in active:
            with self.subTest(form=name):
                method, address, fields, form_method = triggers[name]
                self.assertEqual(('POST', 'POST', f'forest.php?eventhandler=module-{name}'), (method, form_method, address))
        # The active events' normalized chances: over the active events only, as the game draws them.
        normalized = {name: float(chances[name][1]) for name in active}
        self.assertAlmostEqual(100, sum(normalized.values()), delta=0.01)
        self.assertEqual({name: round(float(chances[name][0]) / 650 * 100, 3) for name in active}, normalized)
        self.assertEqual(self.draw(MANAGER, 'forest'), normalized)
        self.assertEqual(('50', 7.692), (chances[FIXTURE][0], normalized[FIXTURE]))

        # A POST naming either, with the form token this page's forms carry: refused, with the village as its way out,
        # nothing spent and no event pending.
        token = triggers[FIXTURE][2]['csrf_token']
        before = self.query('SELECT gold, gems, turns, specialinc FROM accounts WHERE acctid=?', [self.accounts[MANAGER]])[0]
        for name in off:
            with self.subTest(refused=name):
                self.reset(MANAGER, kept)
                path, status, page, errors = self.press(browser, f'forest.php?eventhandler=module-{name}', {'csrf_token': token}, 'POST')
                self.assertEqual((403, []), (status, errors), text(page)[:300])
                self.assertIn('Event unavailable.', text(page))
                self.assertNotIn('A cluster of trees nearby looks familiar', text(page))
                self.assertNotIn('Continue this encounter?', text(page))
                self.assertNotRegex(page, PHP_ERROR)
                self.assertEqual(before, self.query('SELECT gold, gems, turns, specialinc FROM accounts WHERE acctid=?', [self.accounts[MANAGER]])[0])
                way = [href for href in offered(page) if href.split('?')[0] == 'village.php']
                self.assertTrue(way, text(page)[:400])
                path, status, village, errors = self.press(browser, way[0])
                self.assertEqual(('village.php', 200, []), (path.split('?')[0], status, errors), text(village)[:300])
        # An active event: its button starts it.
        self.reset(MANAGER, kept)
        page = self.press_control(browser, triggers[FIXTURE])
        self.assertStarted(page, FIXTURE)
        self.assertIn('The fixture event begins in forest.', text(page[2]))

    def test_with_the_data_cache_on_the_list_and_the_draw_keep_their_own_events(self):
        """TESTS 2 (maintenance task 22f): with the data cache on, a developer's trigger list and the game's draw each
        keep their own events, whichever runs first. Two forest events' modules are off (darkhorse, findgold), and the
        forest's chance of a special event is 100, so a player's search draws. The draw first: the player searches the
        forest, and the draw's cache entry holds the active events only; then the staff member with the Developer and
        Manage modules flags opens the forest, and the list shows every event, the two turned off marked so, from an
        entry of its own. The list first, in a cleared cache: the list is shown, then the player searches, and the draw's
        entry still holds the active events only, as the game's own draw with that cache gives them. At 19f355c both
        read one entry, "event-forest", for 15 minutes (module_collect_events(), lib/modules.php): after the draw the list
        left out the turned-off events, and after the list the draw's rows held them, which the draw then skipped
        (injectmodule() starts no inactive module)."""
        off = ['darkhorse', 'findgold']
        for name in off:
            self.query('UPDATE modules SET active=0 WHERE modulename=?', [name])
            self.addCleanup(self.query, 'UPDATE modules SET active=1 WHERE modulename=?', [name])
        found = self.query("SELECT value FROM settings WHERE setting='forestchance'")
        self.query("INSERT INTO settings (setting,value) VALUES ('forestchance','100') ON DUPLICATE KEY UPDATE value='100'")
        if found:
            self.addCleanup(self.query, "UPDATE settings SET value=? WHERE setting='forestchance'", [found[0]['value']])
        else:
            self.addCleanup(self.query, "DELETE FROM settings WHERE setting='forestchance'")
        self.addCleanup(self.query, "UPDATE accounts SET badguy='', specialinc='', specialmisc='' WHERE acctid=?", [self.accounts[PLAYER]])
        active = sorted(set(FOREST_EVENTS) - set(off))
        cache, port = self.cached_server()

        # The draw first, then the list.
        self.search_forest(port)
        self.assertEqual(active, self.cached_events(cache, 'event-forest'))
        browser, path, body = self.sign_in(MANAGER, port=port)
        path, body = self.go(browser, body, 'forest.php')
        triggers = dict(self.place_triggers(body, 'forest'))
        self.assertEqual(sorted(FOREST_EVENTS), sorted(triggers))
        for name in off:
            with self.subTest(after_the_draw=name):
                self.assertEqual(('OFF', 'Turned off', None, None), triggers[name])
        self.assertEqual(sorted(FOREST_EVENTS), self.cached_events(cache, 'eventlist-forest'))
        self.assertEqual(active, self.cached_events(cache, 'event-forest'))

        # The list first, in a cleared cache, then the draw.
        for entry in cache.iterdir():
            entry.unlink()
        path, body = self.go(browser, body, 'village.php')
        path, body = self.go(browser, body, 'forest.php')
        triggers = dict(self.place_triggers(body, 'forest'))
        self.assertEqual(sorted(FOREST_EVENTS), sorted(triggers))
        self.assertEqual(sorted(FOREST_EVENTS), self.cached_events(cache, 'eventlist-forest'))
        self.search_forest(port)
        self.assertEqual(active, self.cached_events(cache, 'event-forest'))
        draw = self.draw(PLAYER, 'forest', cache)
        self.assertEqual(active, sorted(draw))
        self.assertAlmostEqual(100, sum(draw.values()), delta=0.01)


if __name__ == '__main__':
    unittest.main()
