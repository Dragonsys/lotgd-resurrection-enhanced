"""The maintenance switch over HTTP (Maintenance task 148, issue #230; lib/maintenance_switch.php, docs/MAINT148-20261223.md).

Staff close the game from Game, Maintenance mode. While it is closed every player and visitor gets the Down for Maintenance page
(the one the game shows while an upgrade is waiting) with a 503, a Retry-After header, an optional message from the staff and a
"Try again" link to a fixed address, and the staff who manage modules or are top administrators use the game as usual with a
reminder at the top of every page. These tests take the staff member's and the player's paths: they sign in through the home
page's form, press the staff menu's own link and submit the page's own form. They check:

- the page is in the staff menu for the settings flag only; the form closes the game, logs it, keeps what staff typed, shows it
  escaped on the page and removes it when the game opens; a refused message, a bad token, a stale or repeated form and an
  action the page does not have change nothing; a staff member who could not sign in again is not let close the game;
- a player who is signed in sees the page on the next click, is not signed out and loses nothing, may still sign out, and
  plays on once the game opens; a visitor sees the page on every page (home, create a character, password recovery), with the
  staff sign-in folded away on it; the retry link is the one fixed address whatever the request says, and nothing of the
  request is written into the page;
- staff who manage modules, and a top administrator, sign in through that form and see the reminder on every page, the staff
  pages included; a player's right password, a staff member without the module flag's, and a wrong password do not get in;
- the game list's listing keeps answering and says sign-ups are closed, and web maintenance is not turned away.

They borrow test_staff_home_http.py's fixture and path helpers (taken from its class by name, so that none of its tests runs
twice), as test_game_reset_http.py does. The class saves the settings, the texts and the log lines it changes and puts them back.
"""
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server, link_game_tree  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import ERROR, text  # noqa: E402
from test_anonymous_sessions_http import Browser  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MANAGER, MEGA, CONFIG, USERS, ALICE = 'MaintManager', 'MaintMega', 'MaintConfig', 'MaintUsers', 'MaintAlice'
MARKER = 'm148-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
PAGE = 'staff/configuration.php?op=maintenance'
SAVE = 'staff/configuration.php?op=maintenance_save'
SETTINGS = ('maintenance_closed', 'game_list_enabled', 'game_list_players', 'game_list_active', 'game_list_address', 'game_list_changed',
            'serverurl', 'allowcreation')
HOSTILE = '"><script>alert(1)</script>\'&x=y'
KEPT = 'gold,gems,level,hitpoints,loggedin,authversion'


def apart_from_own_links(test, body, path):
    """The page without its links to a place on itself (the skip link): since maintenance task 164 (issue #102) they carry
    the page's own address, which is the request, written out escaped. Each is checked to be, and the page without them is
    what the request's values are kept out of."""
    for link in re.findall(r'href="([^"]*#[^"]*)"', body):
        test.assertNotRegex(link, r'[<>"\']', path)
    return re.sub(r'href="[^"]*#[^"]*"', 'href="#"', body)


class MaintenanceHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, count = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.count
    press = players.PlayersAdminHttpTests.press
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-maintenance-')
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
            cls.flags = f = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts = {}
            for login, flags in ((MANAGER, f['SU_MANAGE_MODULES'] | f['SU_EDIT_CONFIG']), (MEGA, f['SU_MEGAUSER']), (CONFIG, f['SU_EDIT_CONFIG'] | f['SU_EDIT_USERS']),
                                 (USERS, f['SU_EDIT_USERS']), (ALICE, 0)):
                cls.accounts[login] = cls.make_account(login, flags)
            cls.saved_settings = {row['setting']: row['value'] for row in cls.query(
                'SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))}
            cls.faillog_floor = int(cls.query('SELECT COALESCE(MAX(eventid),0) AS n FROM faillog')[0]['n'])
            cls.saved_texts = cls.query("SELECT name,value FROM game_texts WHERE name IN ('maintenance_text','game_list_text')")
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            environment['PHP_CLI_SERVER_WORKERS'] = '4'
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                cls.restore()
                for acctid in getattr(cls, 'accounts', {}).values():
                    cls.remove_account(acctid)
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
    def restore(cls):
        """Puts back the settings and texts the class changed, and removes its game log lines."""
        for name in SETTINGS:
            cls.query('DELETE FROM settings WHERE setting=?', [name])
            if name in cls.saved_settings:
                cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, cls.saved_settings[name]])
        cls.query("DELETE FROM game_texts WHERE name IN ('maintenance_text','game_list_text')")
        for row in cls.saved_texts:
            cls.query('INSERT INTO game_texts (name,value) VALUES (?,?)', [row['name'], row['value']])
        cls.query('DELETE FROM gamelog WHERE who IN (' + ','.join('?' * len(cls.accounts)) + ')', list(cls.accounts.values()))
        cls.query('DELETE FROM faillog WHERE eventid>?', [cls.faillog_floor])

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.restore()
        self.set_closed(False)
        self.query('UPDATE accounts SET loggedin=0 WHERE acctid IN (' + ','.join('?' * len(self.accounts)) + ')', list(self.accounts.values()))

    def tearDown(self):
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            lines = [line for line in log.read().splitlines() if line.strip()]
        self.assertEqual([], lines)

    # Helpers --------------------------------------------------------------------------------------------------------

    def set_closed(self, closed, message=None):
        """Closes or opens the game as the page stores it, with the message when given."""
        self.query('DELETE FROM settings WHERE setting=?', ['maintenance_closed'])
        self.query('INSERT INTO settings (setting,value) VALUES (?,?)', ['maintenance_closed', '1' if closed else '0'])
        self.query("DELETE FROM game_texts WHERE name='maintenance_text'")
        if message is not None:
            self.query("INSERT INTO game_texts (name,value) VALUES ('maintenance_text',?)", [message])

    def stored(self):
        """(the switch, the message) as stored."""
        rows = self.query("SELECT value FROM settings WHERE setting='maintenance_closed'")
        texts = self.query("SELECT value FROM game_texts WHERE name='maintenance_text'")
        return (rows[0]['value'] if rows else None, texts[0]['value'] if texts else None)

    def log_lines(self):
        return [row['message'] for row in self.query('SELECT message FROM gamelog WHERE who IN (' + ','.join('?' * len(self.accounts)) + ') ORDER BY logid',
                                                     list(self.accounts.values()))]

    def allow(self, *addresses):
        """Lets every account of the class follow these addresses: the staff pages are reached by their links, and a refused form
        leaves the next request without them, as the Game List's tests do."""
        # The stored links are kept by page key (a staff page's address staff/configuration.php is configuration.php there).
        keys = [a.removeprefix('staff/') for a in addresses]
        allowed = 'a:' + str(len(keys)) + ':{' + ''.join('s:' + str(len(a)) + ':"' + a + '";b:1;' for a in keys) + '}'
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid IN (' + ','.join('?' * len(self.accounts)) + ')', [allowed, *self.accounts.values()])

    def request(self, browser, path, data=None):
        status, headers, body = browser.request(path, data)
        self.assertNotRegex(body, ERROR, path)
        return status, headers, body

    def assertClosed(self, status, headers, body, message=None):
        """The Down for Maintenance page, as every player and visitor gets it."""
        self.assertEqual(503, status, text(body)[:400])
        self.assertEqual('300', headers['Retry-After'])
        self.assertIn('no-store', headers['Cache-Control'])
        self.assertEqual('Down for Maintenance', shell.title(body))
        self.assertIn('The game is down for maintenance. Please check back in a little while.', text(body))
        self.assertEqual(1, body.count('<a href="home.php">Try again</a>'))
        self.assertNotRegex(body.lower(), r'http-equiv=.?refresh')
        if message is not None:
            self.assertIn('From the staff: ' + message, text(body))
        self.assertNotIn('The game is closed for maintenance.', body, 'the reminder is for staff')

    def assertClosedHome(self, status, headers, body, message=None):
        """The home page while the game is closed: its own layout with the maintenance text in place of the welcome, a sign-in card
        that works (only staff get in), no way to create a character, and the 503 a closed answer carries."""
        said = text(body)
        self.assertEqual(503, status, said[:400])
        self.assertEqual('300', headers['Retry-After'])
        self.assertIn('no-store', headers['Cache-Control'])
        for layout in ('rz-home-hero', 'rz-home-signin', 'rz-home-facts', 'Enter the realm', 'Online now'):
            self.assertIn(layout, body)
        self.assertIn('<h2 class="rz-home-headline">Down for Maintenance</h2>', body)
        self.assertIn('<p>The game is down for maintenance. Please check back in a little while.</p>', body)
        if message is not None:
            self.assertIn('From the staff: ' + message, said)
        else:
            self.assertNotIn('From the staff:', said)
        for gone in ('The realm is waiting.', 'Welcome to Legend of the Green Dragon', 'Welcome to the realm', 'Create a character', 'New here?'):
            self.assertNotIn(gone, said)
        self.assertNotRegex(body, r'''href=["']create\.php''')
        self.assertIn('Creating a character is closed while the game is down.', said)
        # The card says who can sign in, as the form's description, and the form is an ordinary working one.
        self.assertIn("<p class='rz-closed-signin-note' id='rz-closed-signin-note'>Only staff can sign in while the game is down for maintenance.</p>", body)
        target, fields = self.form(body, lambda t: t == 'login.php')
        self.assertIn('csrf_token', fields)
        self.assertEqual({'name', 'password'}, {name for name in ('name', 'password') if re.search(r'<input name="' + name + '" id="' + name + '"[^>]*>', body)})
        self.assertIn("aria-describedby='rz-closed-signin-note'", body)
        self.assertNotRegex(body, r'<input[^>]*\bdisabled')
        self.assertNotRegex(body, r'aria-disabled|staffsignin|Staff sign in|rz-closed-staff')
        self.assertNotIn('Try again', said)

    def assertReminder(self, body):
        self.assertIn('<div class="rz-closed-notice" role="status"><strong>The game is closed for maintenance.</strong>', body)

    def sign_in_closed(self, login, password=home.PASSWORD, message=None):
        """Signs `login` in through the closed page's own sign-in form: (browser, hops)."""
        self.query("UPDATE accounts SET restorepage='village.php', allowednavs='a:0:{}', loggedin=0, laston=NOW(), lasthit=NOW() WHERE acctid=?", [self.accounts[login]])
        browser = Browser(self.port)
        status, headers, closed = self.request(browser, 'home.php')
        self.assertClosedHome(status, headers, closed, message)
        target, fields = self.form(closed, lambda t: t == 'login.php')
        return browser, self.follow(browser, 'login.php', {**fields, 'name': login, 'password': password})

    def village_of(self, browser, body):
        """The village's page from the page a sign-in ended on: the first hit of a game day offers Continue, which one press passes."""
        for _ in range(3):
            if re.search(r'href="forest\.php', body):
                return body
            body = self.press(browser, body, 'village.php')[2]
        self.fail('no village: ' + text(body)[:400])

    def staff_page(self, login=MANAGER):
        """Signs a staff member in (the game open) and presses Staff home and Maintenance mode: (browser, the page's body)."""
        browser, village = self.sign_in(login)
        _, status, staff_home = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual(200, status)
        _, status, page = self.press(browser, staff_home, PAGE)
        self.assertEqual((200, 'Maintenance mode'), (status, shell.title(page)))
        return browser, page

    def submit(self, browser, body, action, message=None, drop=(), extra=None):
        """Submits the page's form with the button `action` pressed: the final hop's (status, body)."""
        target, fields = self.form(body, lambda t: t == SAVE)
        self.allow(PAGE, SAVE)
        fields['action'] = action
        if message is not None:
            fields['message'] = message
        for name in drop:
            fields.pop(name, None)
        fields.update(extra or {})
        hops = self.follow(browser, target, list(fields.items()))
        return hops[-1][1], hops[-1][3]

    def player(self, login=ALICE):
        """Signs a player in (the game open): (browser, village)."""
        return self.sign_in(login)

    # The staff page -------------------------------------------------------------------------------------------------

    def test_the_page_is_in_the_staff_menu_for_the_settings_flag_only(self):
        browser, village = self.sign_in(MANAGER)
        _, status, staff_home = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual(200, status)
        hrefs = [shell.page_address(h) for h in re.findall(r'<a [^>]*href=["\']([^"\']+)', staff_home)]
        self.assertEqual(1, hrefs.count(PAGE))
        self.assertIn('Maintenance mode', text(staff_home))
        # A staff member without the settings flag does not have the entry and is refused the page and its request.
        other, village = self.sign_in(USERS)
        _, _, staff_home = self.press(other, village, 'staff/superuser.php')
        self.assertNotIn(PAGE, [shell.page_address(h) for h in re.findall(r'<a [^>]*href=["\']([^"\']+)', staff_home)])
        self.allow(PAGE, SAVE)
        status, _, body = other.request(PAGE)
        self.assertNotIn('rz-maintenance-form', body)
        self.allow(PAGE, SAVE)
        status, _, body = other.request(SAVE, {'action': 'close', 'message': 'Sneaky'})
        self.assertNotEqual(200, status)
        self.assertEqual(('0', None), self.stored())
        # A visitor is refused too.
        self.assertNotIn('rz-maintenance-form', Browser(self.port).request(PAGE)[2])

    def test_the_form_closes_the_game_logs_it_and_opens_it_again(self):
        browser, page = self.staff_page()
        said = text(page)
        self.assertIn('The game is open.', said)
        self.assertIn('Message for players (optional)', said)
        self.assertIn('Close the game', said)
        self.assertNotIn('Open the game', said)
        self.assertNotIn('rz-closed-notice', page)
        status, closed = self.submit(browser, page, 'close', '  Back by 6pm,\r\n with new  forest fights.  ')
        self.assertEqual(200, status)
        self.assertEqual(('1', 'Back by 6pm, with new forest fights.'), self.stored())
        self.assertIn('The game is closed. Players see the Down for Maintenance page.', text(closed))
        self.assertEqual('Maintenance mode', shell.title(closed))
        # The page that closes it already carries the reminder, and shows Open the game and the message.
        self.assertReminder(closed)
        self.assertIn('Open the game', text(closed))
        self.assertIn('value="Back by 6pm, with new forest fights."', closed)
        self.assertEqual(['Closed the game for maintenance'], self.log_lines())
        # Change the message: one more log line, and nothing else changes.
        status, changed = self.submit(browser, closed, 'message', 'Back by 8pm')
        self.assertEqual(200, status)
        self.assertEqual(('1', 'Back by 8pm'), self.stored())
        self.assertIn('The message is saved.', text(changed))
        # The same message again logs nothing.
        status, again = self.submit(browser, changed, 'message', 'Back by 8pm')
        self.assertEqual(200, status)
        self.assertEqual(['Closed the game for maintenance', 'Changed the maintenance message'], self.log_lines())
        # Open the game: the switch is off, the message is gone, and the page says so.
        status, opened = self.submit(browser, again, 'open', 'Back by 8pm')
        self.assertEqual(200, status)
        self.assertEqual(('0', None), self.stored())
        self.assertIn('The game is open again.', text(opened))
        self.assertNotIn('rz-closed-notice', opened)
        self.assertEqual(['Closed the game for maintenance', 'Changed the maintenance message', 'Opened the game after maintenance'], self.log_lines())

    def test_a_refused_request_changes_nothing(self):
        browser, page = self.staff_page()
        # A message with a control character or over 200 characters is refused on the page, with the text kept to correct.
        for bad, why in (('Back\x07soon', 'The message has to be plain text.'), ('x' * 201, 'The message is longer than 200 characters.')):
            status, body = self.submit(browser, page, 'close', bad)
            self.assertEqual(400, status, why)
            self.assertIn(why + ' Nothing was saved.', text(body))
            self.assertIn('role="alert"', body)
            self.assertEqual(('0', None), self.stored())
            # The refusal leaves a form with fresh tokens: take the page again for the next try.
            self.allow(PAGE, SAVE)
            _, _, page = browser.request(PAGE)
        # No CSRF token, no action token, a wrong action, a field the page has not: refused, nothing stored.
        for label, drop, extra, action, expected in (('no csrf token', ('csrf_token',), None, 'close', 403), ('no action token', ('action_token',), None, 'close', 409),
                                                     ('an unknown action', (), None, 'delete', 400), ('no action', (), None, '', 400)):
            status, _ = self.submit(browser, page, action, 'Soon', drop, extra)
            self.assertEqual(expected, status, label)
            self.assertEqual(('0', None), self.stored(), label)
            self.allow(PAGE, SAVE)
            _, _, page = browser.request(PAGE)
        # A GET changes nothing either.
        self.allow(PAGE, SAVE)
        browser.request(SAVE)
        self.assertEqual(('0', None), self.stored())
        self.assertEqual([], self.log_lines())

    def test_a_repeated_or_stale_form_is_refused(self):
        browser, page = self.staff_page()
        stale = page
        status, closed = self.submit(browser, page, 'close', 'First')
        self.assertEqual(200, status)
        # The form shown before the change cannot be sent again, and neither can a form sent twice.
        status, _ = self.submit(browser, stale, 'close', 'Second')
        self.assertEqual(409, status)
        status, _ = self.submit(browser, closed, 'message', 'Third')
        self.assertEqual(200, status)
        status, _ = self.submit(browser, closed, 'message', 'Fourth')
        self.assertEqual(409, status)
        self.assertEqual(('1', 'Third'), self.stored())
        # A change made by someone else while the page was open makes the page's form stale.
        self.allow(PAGE, SAVE)
        _, _, page = browser.request(PAGE)
        self.query("UPDATE game_texts SET value='By someone else' WHERE name='maintenance_text'")
        status, _ = self.submit(browser, page, 'message', 'Fifth')
        self.assertEqual(409, status)
        self.assertEqual(('1', 'By someone else'), self.stored())

    def test_a_staff_member_the_closed_game_would_shut_out_may_not_close_it(self):
        browser, page = self.staff_page(CONFIG)
        self.assertIn('This account cannot close the game', text(page))
        self.assertNotIn('Close the game', text(page))
        # The page does not offer the button, and a request made without it is refused with the reason, storing nothing.
        status, body = self.submit(browser, page, 'close', 'Locked out')
        self.assertEqual(400, status)
        self.assertIn('Not closed: this account could not sign in again while the game is closed.', text(body))
        self.assertEqual(('0', None), self.stored())
        self.assertEqual([], self.log_lines())

    # What a player and a visitor see --------------------------------------------------------------------------------

    def test_a_signed_in_player_sees_the_page_keeps_their_session_and_plays_on_when_it_opens(self):
        player, village = self.player()
        before = self.query('SELECT ' + KEPT + ' FROM accounts WHERE acctid=?', [self.accounts[ALICE]])
        message = '<b>Back</b> by "6pm" & \'later\''
        self.set_closed(True, message)
        hops = self.follow(player, 'forest.php')
        status, headers, closed = hops[-1][1], hops[-1][2], hops[-1][3]
        self.assertClosed(status, headers, closed, message)
        self.assertIn('&lt;b&gt;Back&lt;/b&gt; by &quot;6pm&quot; &amp; &#039;later&#039;', closed)
        self.assertNotIn('<b>Back</b>', closed)
        # The staff sign-in is not there for a player who is signed in.
        self.assertNotIn('Staff sign in', text(closed))
        # Every page of the game answers the same, the home page and the village among them.
        for path in ('village.php', 'home.php', 'inn.php', 'mail.php', 'list.php'):
            hops = self.follow(player, path)
            self.assertClosed(hops[-1][1], hops[-1][2], hops[-1][3], message)
        # Nothing of the player's changed: still signed in, the same gold, gems, level and hit points.
        self.assertEqual(before, self.query('SELECT ' + KEPT + ' FROM accounts WHERE acctid=?', [self.accounts[ALICE]]))
        # Once the game opens, the same browser plays on, with no new sign-in.
        self.set_closed(False)
        hops = self.follow(player, 'home.php')
        self.assertEqual(200, hops[-1][1])
        self.assertNotIn('Down for Maintenance', text(hops[-1][3]))
        self.assertEqual('1', self.query('SELECT loggedin FROM accounts WHERE acctid=?', [self.accounts[ALICE]])[0]['loggedin'])

    def test_a_signed_in_player_may_still_sign_out_while_it_is_closed(self):
        player, village = self.player()
        self.set_closed(True)
        status, _, page = self.request(player, 'login.php?op=logout')
        self.assertEqual(200, status)
        self.assertEqual('Log out', shell.title(page))
        target, fields = self.form(page, lambda t: t == 'login.php?op=logout')
        status, headers, _ = self.request(player, target, fields)
        self.assertEqual((303, 'index.php'), (status, headers['Location']))
        self.assertEqual('0', self.query('SELECT loggedin FROM accounts WHERE acctid=?', [self.accounts[ALICE]])[0]['loggedin'])
        # Signed out, they are a visitor: the closed home page, with its sign-in.
        status, headers, body = self.request(player, 'home.php')
        self.assertClosedHome(status, headers, body)

    def test_a_visitor_sees_the_closed_home_page_and_the_plain_page_everywhere_else(self):
        self.set_closed(True, 'Back by 6pm')
        visitor = Browser(self.port)
        # The home page, by its own address and through index.php, is the home page with the maintenance text.
        for path in ('home.php', 'index.php', 'home.php?op=timeout'):
            hops = self.follow(visitor, path)
            self.assertClosedHome(hops[-1][1], hops[-1][2], hops[-1][3], 'Back by 6pm')
        # Every other page, and the home page's Privacy Policy, is the plain Down for Maintenance page, with no sign-in of its own.
        for path in ('home.php?op=privacy', 'create.php', 'account.php?op=forgot', 'about.php', 'list.php', 'privacy.php', 'news.php'):
            hops = self.follow(visitor, path)
            status, headers, body = hops[-1][1], hops[-1][2], hops[-1][3]
            self.assertClosed(status, headers, body, 'Back by 6pm')
            self.assertNotRegex(body, r'<form|Staff sign in|rz-closed-staff|<input')
        # Nothing is signed in or stored by looking.
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM accounts WHERE loggedin=1 AND acctid IN (' + ','.join('?' * len(self.accounts)) + ')', list(self.accounts.values())))

    def test_the_closed_home_page_goes_back_to_the_normal_one_when_the_game_opens(self):
        visitor = Browser(self.port)
        status, headers, normal = self.request(visitor, 'home.php')
        self.assertEqual(200, status)
        self.assertNotIn('Retry-After', headers)
        self.assertIn('<h2 class="rz-home-headline">The realm is waiting.</h2>', normal)
        self.assertIn('Welcome to Legend of the Green Dragon', normal)
        self.assertRegex(normal, r"""href=['"]create\.php""")
        self.assertNotIn('rz-closed-signin-note', normal)
        self.assertNotIn('Down for Maintenance', text(normal))
        self.set_closed(True, '<i>Soon</i> & "later"')
        status, headers, closed = self.request(visitor, 'home.php')
        self.assertClosedHome(status, headers, closed, '<i>Soon</i> & "later"')
        self.assertIn('&lt;i&gt;Soon&lt;/i&gt; &amp; &quot;later&quot;', closed)
        self.assertNotIn('<i>Soon</i>', closed)
        self.set_closed(False)
        status, headers, reopened = self.request(visitor, 'home.php')
        self.assertEqual(200, status)
        self.assertIn('<h2 class="rz-home-headline">The realm is waiting.</h2>', reopened)
        self.assertNotIn('rz-closed-signin-note', reopened)
        self.assertNotIn('Down for Maintenance', text(reopened))
        # The Privacy Policy is the home page's own again.
        self.assertEqual(200, self.request(visitor, 'home.php?op=privacy')[0])

    def test_the_retry_link_is_one_fixed_address_and_nothing_of_the_request_is_in_the_page(self):
        player, village = self.player()
        self.set_closed(True)
        visitor = Browser(self.port)
        for path in ('create.php?x=' + HOSTILE.replace('&', '%26'), 'about.php?a=' + HOSTILE.replace('&', '%26'), 'home.php/"><script>alert(1)</script>'):
            hops = self.follow(visitor, path)
            status, headers, body = hops[-1][1], hops[-1][2], hops[-1][3]
            self.assertClosed(status, headers, body)
            self.assertEqual(['home.php'], re.findall(r'<a href="([^"]*)">Try again</a>', body), path)
            others = apart_from_own_links(self, body, path)
            for never in ('alert(1)', '<script>alert', 'x=y', 'forest.php', 'create.php'):
                self.assertNotIn(never, others, path)
        # The closed home page has no retry link, and still writes nothing of the request into itself. A page a visitor cannot use
        # sends them to it.
        for path in ('home.php?x=' + HOSTILE, 'forest.php?a=' + HOSTILE):
            hops = self.follow(visitor, path)
            self.assertClosedHome(hops[-1][1], hops[-1][2], hops[-1][3])
            others = apart_from_own_links(self, hops[-1][3], path)
            for never in ('alert(1)', '<script>alert', 'x=y'):
                self.assertNotIn(never, others, path)
        # The signed-in player's page keeps their last page in the session, never in the page.
        hops = self.follow(player, 'forest.php?a=' + HOSTILE)
        self.assertClosed(hops[-1][1], hops[-1][2], hops[-1][3])
        self.assertNotIn('alert(1)', apart_from_own_links(self, hops[-1][3], 'forest.php'))

    # Staff get through ----------------------------------------------------------------------------------------------

    def test_staff_who_manage_modules_and_top_administrators_sign_in_and_see_the_reminder_everywhere(self):
        self.set_closed(True, 'Back by 6pm')
        for login in (MANAGER, MEGA):
            browser, hops = self.sign_in_closed(login, message='Back by 6pm')
            self.assertEqual((303, 200), (hops[0][1], hops[-1][1]), login)
            self.assertEqual('village.php', hops[0][2]['Location'], login)
            body = hops[-1][3]
            self.assertNotIn('Only staff can sign in', text(body))
            self.assertReminder(body)
            self.assertNotIn('Down for Maintenance', shell.title(body) or '')
            body = self.village_of(browser, body)
            self.assertReminder(body)
            # A staff page carries it too.
            _, status, staff_home = self.press(browser, body, 'staff/superuser.php')
            self.assertEqual(200, status)
            self.assertReminder(staff_home)
            self.assertEqual('1', self.query('SELECT loggedin FROM accounts WHERE acctid=?', [self.accounts[login]])[0]['loggedin'])
        # The staff page (Game, Maintenance mode) carries it too, and opens the game from there.
        manager, hops = self.sign_in_closed(MANAGER, message='Back by 6pm')
        body = self.village_of(manager, hops[-1][3])
        _, status, staff_home = self.press(manager, body, 'staff/superuser.php')
        _, status, page = self.press(manager, staff_home, PAGE)
        self.assertEqual((200, 'Maintenance mode'), (status, shell.title(page)))
        self.assertReminder(page)
        self.assertIn('The game is closed. Players see the Down for Maintenance page.', text(page))
        self.assertIn('value="Back by 6pm"', page)
        status, opened = self.submit(manager, page, 'open')
        self.assertEqual(200, status)
        self.assertEqual(('0', None), self.stored())
        self.assertNotIn('rz-closed-notice', opened)

    def test_nobody_else_signs_in_while_the_game_is_closed(self):
        self.set_closed(True)
        # A player with the right password and staff without the module flag are sent back to the closed home page, with the one line
        # that says why; nothing is signed in. A wrong password gets the usual message.
        for login in (ALICE, CONFIG, USERS):
            self.query('UPDATE accounts SET loggedin=0 WHERE acctid=?', [self.accounts[login]])
            before = self.query('SELECT loggedin,authversion FROM accounts WHERE acctid=?', [self.accounts[login]])
            browser, hops = self.sign_in_closed(login)
            status, headers, body = hops[-1][1], hops[-1][2], hops[-1][3]
            self.assertClosedHome(status, headers, body)
            self.assertEqual(303, hops[0][1], login)
            self.assertRegex(body, r"<div class='rz-home-message'>.*?Only staff can sign in while the game is down for maintenance\.", login)
            self.assertNotIn('Error, your login was incorrect', text(body), login)
            self.assertEqual(1, body.count("class='rz-home-message'"), login)
            # The message is shown once.
            self.assertNotIn("rz-home-message", self.request(browser, 'home.php')[2], login)
            self.assertEqual(before, self.query('SELECT loggedin,authversion FROM accounts WHERE acctid=?', [self.accounts[login]]), login)
            # Nothing was signed in: the village is not theirs.
            hops = self.follow(browser, 'village.php')
            self.assertNotIn('forest.php', re.findall(r'href="(forest\.php)', hops[-1][3]), login)
        browser, hops = self.sign_in_closed(MANAGER, 'Not the password')
        # A wrong password goes back to the closed home page, and says so once.
        self.assertEqual((303, 503), (hops[0][1], hops[-1][1]))
        self.assertIn('Error, your login was incorrect', text(hops[-1][3]))
        self.assertNotIn('Only staff can sign in while the game is down for maintenance.', re.sub(r"(?s)<p class='rz-closed-signin-note'.*?</p>", '', hops[-1][3]))
        self.assertClosedHome(hops[-1][1], hops[-1][2], hops[-1][3])
        status, headers, again = self.request(browser, 'home.php')
        self.assertNotIn('Error, your login was incorrect', text(again))
        # With the game open again, the player signs in as usual.
        self.set_closed(False)
        player, village = self.player()
        self.assertIn('forest.php', village)

    # Everything else keeps working ----------------------------------------------------------------------------------

    def test_the_listing_keeps_answering_and_says_sign_ups_are_closed_and_web_maintenance_is_not_turned_away(self):
        for name, value in {'serverurl': 'https://game.example.org/', 'game_list_enabled': '1', 'game_list_players': '1', 'game_list_active': '1',
                            'game_list_address': 'https://games.dragonsys.org', 'game_list_changed': '1798000000', 'allowcreation': '1'}.items():
            self.query('DELETE FROM settings WHERE setting=?', [name])
            self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, value])
        self.query("INSERT INTO game_texts (name,value) VALUES ('game_list_text','A small, friendly realm.')")
        visitor = Browser(self.port)
        status, _, open_body = visitor.request('game_listing.php')
        self.assertEqual(200, status, open_body[:300])
        self.assertTrue(json.loads(open_body)['signup_open'])
        webcron = visitor.request('webcron.php')[0]
        self.set_closed(True)
        status, headers, body = visitor.request('game_listing.php')
        self.assertEqual(200, status, body[:300])
        listing = json.loads(body)
        self.assertFalse(listing['signup_open'])
        self.assertEqual('https://game.example.org', listing['url'])
        # Web maintenance answers as it did: it is not a page, so the closed page is never its answer.
        status = visitor.request('webcron.php')[0]
        self.assertEqual(webcron, status)
        self.assertNotEqual(503, status)
        self.set_closed(False)
        self.assertTrue(json.loads(visitor.request('game_listing.php')[2])['signup_open'])


if __name__ == '__main__':
    unittest.main()
