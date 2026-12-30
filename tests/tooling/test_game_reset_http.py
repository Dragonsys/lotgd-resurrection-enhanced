"""The staff game reset and the Past seasons page over HTTP (Maintenance task 117, issue #99; docs/MAINT117-20261218.md).

A top administrator (SU_MEGAUSER) starts the game over from Staff home, Game, Reset game: as a new season that keeps the
players (with the option to keep the clans) or as a new game that deletes every player account. These tests take the
administrator's path: they sign in through the home page's form, press Staff home and the page's own links, and submit
the page's own forms, with every redirect followed by its Location header. They check:

- the entry is in Staff home for a top administrator only, and a staff member without the flag, a player and a visitor
  are refused the page and the request (nothing changes);
- the request refuses, and changes nothing, for a wrong password (and five of them lock the account out for a while),
  a missing or lower-case RESET, a spent action token, a missing CSRF token, an unknown kind and a field the page does
  not have;
- a new season keeping the clans, and then one that does not, restart every character, keep the accounts and the clan or
  delete it, keep the administrator signed in, and save a record that the Hall of Fame's Past seasons page shows; a new
  game deletes the player accounts and keeps the staff; both write to the game log and give the news one line;
- a reset that fails (a trigger refuses the news line) leaves the game exactly as it was and says so;
- while a reset runs, players see the Down for Maintenance page and a top administrator does not; a sign left by a dead
  process (older than fifteen minutes) closes nothing;
- Past seasons says plainly when no season has ended, links from the Hall of Fame, and shows a hostile name as text.

They borrow test_staff_home_http.py's fixture and path helpers (taken from its class by name, so that none of its tests
runs twice), as test_records_admin_http.py does: the server runs on a symlinked copy of the tree with its own
configuration file, on the installed test database the shard's install left, with mail going to a capture. A reset
changes the whole database, so each test that runs one saves every table first and puts them back exactly after it
(tests/support/database_save.php), and the rows the others make carry the class's marker or belong to the class's accounts.
The pages at 1440 and 390 wide are checked in a browser locally (the evidence doc); CI runs no browser.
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
import time
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import PHP_STRICT, supported_php  # noqa: E402
from loopback_server import link_game_tree, start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MEGA, STAFF, ALICE, BOB = 'ResetMega', 'ResetStaff', 'ResetAlice', 'ResetBob'
MARKER = 'r117-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
CLAN = 91117
PAGE = 'staff/gamereset.php'
RUN = 'staff/gamereset.php?op=run'

# One PHP process that saves every table of the test database to a file, or puts them back from it.
DB_SAVE = PHP_STRICT + r"""
chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');
db_connect($DB_HOST, $DB_USER, $DB_PASS); db_select_db($DB_NAME); require 'tests/support/database_save.php';
if (getenv('MODE') === 'save') file_put_contents(getenv('FILE'), serialize(resurrection_database_save()));
else resurrection_database_restore(unserialize(file_get_contents(getenv('FILE'))));
"""


class GameResetHttpTests(game_clock.ClockPinned):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-reset-')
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
        cls.db = None
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = f = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts = {}
            for login, flags in ((MEGA, f['SU_MEGAUSER']), (STAFF, f['SU_EDIT_USERS'] | f['SU_EDIT_CONFIG'] | f['SU_POST_MOTD']), (ALICE, 0), (BOB, 0)):
                cls.accounts[login] = cls.make_account(login, flags)
            cls.query('DELETE FROM clans WHERE clanid=?', [CLAN])
            cls.query("INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (?,?,?,'','',0,0,'')",
                      [CLAN, 'Reset Clan', 'RSC'])
            cls.query("UPDATE accounts SET name='Champion ResetAlice', level=9, dragonkills=2, gold=500, gems=7, clanid=?, clanrank=30 WHERE acctid=?", [CLAN, cls.accounts[ALICE]])
            cls.query("UPDATE accounts SET name='Champion ResetBob', level=5, dragonkills=0, gold=90, clanid=?, clanrank=10 WHERE acctid=?", [CLAN, cls.accounts[BOB]])
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                cls.remove_rows()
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
    def drop_fault(cls):
        """Removes the CHECK constraint that makes the reset fail on its news line, when it is there."""
        if int(cls.query('SELECT COUNT(*) AS n FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()'
                         " AND TABLE_NAME='news' AND CONSTRAINT_NAME='rsetfail117'")[0]['n']):
            cls.query('ALTER TABLE news DROP CONSTRAINT rsetfail117')

    @classmethod
    def remove_rows(cls):
        """Removes every row the class made that is not one of its accounts."""
        cls.query('DELETE FROM clans WHERE clanid=?', [CLAN])
        cls.query('DELETE FROM seasons WHERE summary LIKE ?', ['%' + MARKER + '%'])
        cls.query("DELETE FROM faillog WHERE post='reset_password_failed'")
        cls.query("DELETE FROM settings WHERE setting='game_reset_running'")
        cls.query("DELETE FROM gamelog WHERE category='reset' AND who IN (?,?)", [cls.accounts[MEGA], cls.accounts[STAFF]])
        cls.drop_fault()

    def setUp(self):
        # Every test starts with the class's players as setUpClass made them, no season, no wrong password and no sign.
        self.query("UPDATE accounts SET level=9, dragonkills=2, gold=500, gems=7, clanid=?, clanrank=30 WHERE acctid=?", [CLAN, self.accounts[ALICE]])
        self.query("UPDATE accounts SET level=5, dragonkills=0, gold=90, clanid=?, clanrank=10 WHERE acctid=?", [CLAN, self.accounts[BOB]])
        self.remove_rows()
        self.query("INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (?,?,?,'','',0,0,'')",
                   [CLAN, 'Reset Clan', 'RSC'])
        self.query('DELETE FROM seasons')

    # Helpers --------------------------------------------------------------------------------------------------------

    def database(self, mode, file):
        subprocess.run([self.php, '-r', DB_SAVE], check=True, capture_output=True, text=True, timeout=300,
                       env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.config), MODE=mode, FILE=str(file)))

    def saved(self):
        """A context that saves every table now and puts them back exactly on leaving, whatever happened."""
        test = self
        file = Path(self.work.name) / 'saved.bin'

        class Saved:
            def __enter__(self):
                test.database('save', file)

            def __exit__(self, *exc):
                test.database('restore', file)
                file.unlink()
                return False
        return Saved()

    def reset_page(self, login=MEGA):
        """Signs in, presses Staff home and Reset game: (browser, the page's body)."""
        browser, village = self.sign_in(login)
        _, status, body = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual(200, status)
        path, status, body = self.press(browser, body, PAGE)
        self.assertEqual((200, PAGE), (status, path.split('?')[0]))
        self.assertEqual('Reset game', shell.title(body))
        return browser, body

    def to_reset(self, browser, body):
        """From a page with the village link, back to Staff home and Reset game: the page's body."""
        _, status, village = self.press(browser, body, 'village.php')
        self.assertEqual(200, status)
        _, status, staff_home = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual((200, 'Staff home'), (status, shell.title(staff_home)))
        _, status, page = self.press(browser, staff_home, PAGE)
        self.assertEqual((200, 'Reset game'), (status, shell.title(page)))
        return page

    def forms(self, body):
        parser = Forms()
        parser.feed(body)
        return {dict(fields).get('kind'): (target, dict(fields)) for target, fields in parser.forms if target == RUN}

    def post(self, browser, body, kind, password=home.PASSWORD, confirm='RESET', keepclans=None, drop=(), extra=None):
        """Submits one kind's form of the page with the fields filled in: the final hop's (status, body)."""
        target, fields = self.forms(body)[kind]
        fields.update({'password': password, 'confirm': confirm})
        if kind == 'season':
            if keepclans is False:
                fields.pop('keepclans', None)
            elif keepclans is True:
                fields['keepclans'] = '1'
        for name in drop:
            fields.pop(name, None)
        fields.update(extra or {})
        hops = self.follow(browser, target, list(fields.items()))
        return hops[-1][1], hops[-1][3]

    def level(self, login):
        return int(self.query('SELECT level FROM accounts WHERE acctid=?', [self.accounts[login]])[0]['level'])

    def nothing_changed(self):
        self.assertEqual(9, self.level(ALICE))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM seasons'))
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM clans WHERE clanid=?', [CLAN]))
        self.assertEqual(0, self.count("SELECT COUNT(*) AS n FROM settings WHERE setting='game_reset_running'"))

    # Who may ------------------------------------------------------------------------------------------------------

    def test_only_a_top_administrator_has_the_entry_and_may_ask(self):
        browser, village = self.sign_in(MEGA)
        _, status, mega_home = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual(200, status)
        entries = [html.unescape(h) for h in re.findall(r'<a [^>]*href=["\']([^"\']+)', mega_home)]
        # normal() gives a staff page's key; the link itself is the address in staff/ (maintenance task 164, issue #102).
        self.assertEqual(1, [shell.normal(h) for h in entries].count(shell.normal(PAGE)))
        self.assertEqual([PAGE], [re.split(r'[?#]', h)[0] for h in entries if shell.normal(h) == shell.normal(PAGE)])
        self.assertIn('Reset game', text(mega_home))
        # A staff member with most of the other flags has no such entry, and the page and its request are refused.
        staff, village = self.sign_in(STAFF)
        _, status, staff_home = self.press(staff, village, 'staff/superuser.php')
        self.assertEqual(200, status)
        self.assertNotIn('staff/gamereset.php', html.unescape(staff_home))
        self.assertNotIn('Reset game', text(staff_home))
        post = {'kind': 'season', 'password': home.PASSWORD, 'confirm': 'RESET'}
        # Typed by hand, the address is turned away by the game's navigation (a redirect), and nothing changes.
        self.assertEqual([302, 302], [staff.request(PAGE)[0], staff.request(RUN, post)[0]])
        # Even when the navigation lets the address through (a stale tab, a bookmark), the page itself refuses: 403.
        # The game keeps the allowed links of a staff page by its page key, without the staff/ folder (maintenance task 164, issue #102).
        allowed = {'village.php': True, PAGE.removeprefix('staff/'): True, RUN.removeprefix('staff/'): True}
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?',
                   ['a:3:{' + ''.join(f's:{len(k)}:"{k}";b:1;' for k in allowed) + '}', self.accounts[STAFF]])
        self.assertEqual(403, staff.request(PAGE)[0])
        self.assertEqual(403, staff.request(RUN, post)[0])
        # A player and a visitor too.
        player, _ = self.sign_in(ALICE)
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?',
                   ['a:3:{' + ''.join(f's:{len(k)}:"{k}";b:1;' for k in allowed) + '}', self.accounts[ALICE]])
        self.assertEqual(403, player.request(PAGE)[0])
        self.assertEqual(403, player.request(RUN, {**post, 'kind': 'newgame'})[0])
        self.assertIn(Browser(self.port).request(PAGE)[0], (302, 401, 403))
        self.assertIn(Browser(self.port).request(RUN, {'kind': 'newgame'})[0], (302, 401, 403, 405))
        self.nothing_changed()

    def test_the_page_says_what_goes_and_what_stays_and_to_back_up_first(self):
        _, body = self.reset_page()
        words = text(body)
        for sentence in ('It cannot be undone', 'make a backup of the database first', 'New season, keep the players', 'Start a new game',
                         'What goes', 'What stays', 'Keep clans', 'Your password', 'Type RESET to confirm', 'Past seasons',
                         'Start a new season', 'The game is down for maintenance while it runs'):
            self.assertIn(sentence, words)
        forms = self.forms(body)
        self.assertEqual(['newgame', 'season'], sorted(forms))
        # Keep clans is ticked in the season form and is not in the new game's; both forms carry the tokens.
        self.assertEqual('1', forms['season'][1].get('keepclans'))
        self.assertNotIn('keepclans', forms['newgame'][1])
        for _, fields in forms.values():
            self.assertTrue(fields.get('csrf_token') and fields.get('action_token'))
        self.assertRegex(body, r'type="password"[^>]*autocomplete="current-password"')
        self.assertNotIn(home.PASSWORD, body)

    # Refusals -------------------------------------------------------------------------------------------------------

    def test_a_refused_request_changes_nothing(self):
        browser, body = self.reset_page()
        # A wrong password, in the game's frame, with a fresh form.
        status, answer = self.post(browser, body, 'season', password='not the password')
        self.assertEqual(403, status)
        self.assertIn('That is not your password. Nothing was changed.', text(answer))
        self.assertEqual('Reset game', shell.title(answer))
        self.assertNotIn('not the password', answer)
        self.nothing_changed()
        # RESET must be typed in capitals; empty and lower-case are refused.
        for confirm in ('', 'reset', 'RESET now', 'Reset'):
            status, answer = self.post(browser, answer, 'newgame', confirm=confirm)
            self.assertEqual(400, status, confirm)
            self.assertIn('Type RESET in capital letters to confirm. Nothing was changed.', text(answer))
        # A field this page does not have, and a kind it does not offer.
        status, answer = self.post(browser, answer, 'season', extra={'sneaky': '1'})
        self.assertEqual(400, status)
        status, answer = self.post(browser, answer, 'season', extra={'kind': 'everything'})
        self.assertEqual(400, status)
        self.assertIn('Nothing was changed.', text(answer))
        # A missing CSRF token, and an action token already spent: refused, as every game form is.
        status, _ = self.post(browser, answer, 'season', drop=('csrf_token',))
        self.assertEqual(403, status)
        old = self.forms(answer)['season'][1]
        status, answer = self.post(browser, answer, 'season', password='wrong again')
        self.assertEqual(403, status)
        target = self.forms(answer)['season'][0]
        hops = self.follow(browser, target, list({**old, 'password': home.PASSWORD, 'confirm': 'RESET'}.items()))
        self.assertEqual(409, hops[-1][1])
        self.assertIn('That action has expired', text(hops[-1][3]))
        self.nothing_changed()
        # The page still works and its forms are fresh.
        answer = self.to_reset(browser, hops[-1][3])
        self.assertEqual(['newgame', 'season'], sorted(self.forms(answer)))

    def test_five_wrong_passwords_lock_the_page_for_a_while(self):
        browser, body = self.reset_page()
        for attempt in range(5):
            status, body = self.post(browser, body, 'season', password=f'wrong {attempt}')
            self.assertEqual(403, status, attempt)
        self.assertEqual(5, self.count("SELECT COUNT(*) AS n FROM faillog WHERE post='reset_password_failed' AND acctid=?", [self.accounts[MEGA]]))
        # Even the right password is refused now, with the way to wait.
        status, body = self.post(browser, body, 'season')
        self.assertEqual(429, status)
        self.assertIn('Too many wrong passwords.', text(body))
        self.nothing_changed()
        # The failures expire: a password right after the window works the way it does for a new account.
        self.query("UPDATE faillog SET date=DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE post='reset_password_failed'")
        with self.saved():
            status, body = self.post(browser, body, 'season')
            self.assertEqual(200, status)
            self.assertIn('A new season has begun.', text(body))

    # The two kinds ---------------------------------------------------------------------------------------------------

    def test_a_new_season_restarts_everyone_and_the_record_shows_in_the_hall_of_fame(self):
        with self.saved():
            browser, body = self.reset_page()
            gold = self.query("SELECT value FROM settings WHERE setting='newplayerstartgold'")
            status, answer = self.post(browser, body, 'season', keepclans=True)
            self.assertEqual(200, status)
            words = text(answer)
            self.assertIn('A new season has begun.', words)
            self.assertIn('The record of season 1 is saved.', words)
            self.assertIn('The clans stayed.', words)
            self.assertIn('You are still signed in.', words)
            self.assertNotIn(home.PASSWORD, answer)
            # Everyone is level 1 again with nothing owned; the accounts and the clan stay; staff flags stay.
            alice = self.query('SELECT level,dragonkills,gold,gems,clanid,clanrank,name,login,superuser FROM accounts WHERE acctid=?', [self.accounts[ALICE]])[0]
            self.assertEqual(('1', '0', '0', str(CLAN), '30', 'Farmboy ResetAlice', ALICE, '0'),
                             (str(alice['level']), str(alice['dragonkills']), str(alice['gems']), str(alice['clanid']), str(alice['clanrank']), alice['name'], alice['login'], str(alice['superuser'])))
            self.assertEqual(str(int(gold[0]['value']) if gold else 50), str(alice['gold']))
            self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM clans WHERE clanid=?', [CLAN]))
            self.assertEqual(1, self.level(BOB))
            self.assertEqual(1, self.level(MEGA))
            self.assertEqual(4, self.count("SELECT COUNT(*) AS n FROM accounts WHERE login IN (?,?,?,?)", [MEGA, STAFF, ALICE, BOB]))
            # The news starts with one line; the game log says who did it.
            self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM news'))
            self.assertIn('A new season has begun', self.query('SELECT newstext FROM news')[0]['newstext'])
            log = self.query("SELECT message,who FROM gamelog WHERE category='reset'")
            self.assertEqual([str(self.accounts[MEGA])], [str(row['who']) for row in log])
            self.assertIn('clans kept', log[0]['message'])
            # Past seasons, linked from the Hall of Fame, shows the record: the names as they were, newest first.
            _, hof_status, hof_body = self.press(browser, answer, 'hof.php?op=seasons')
            self.assertEqual(200, hof_status)
            self.assertEqual('Hall of Fame', shell.title(hof_body))
            seasons = text(hof_body)
            self.assertIn('Past seasons', seasons)
            self.assertIn('Season 1', seasons)
            self.assertIn('Champion ResetAlice', seasons)
            self.assertIn('Largest clan: Reset Clan <RSC>, with 2 members.', seasons)
            self.assertIn('A new season began.', seasons)
            # The administrator is still signed in: Staff home opens from the village, and so does Reset game.
            body = self.to_reset(browser, hof_body)
            # Then a second season that does not keep the clans: the clan and every membership go, season 2 is on top.
            status, answer = self.post(browser, body, 'season', keepclans=False)
            self.assertEqual(200, status)
            self.assertIn('The record of season 2 is saved.', text(answer))
            self.assertIn('1 clan was deleted.', text(answer))
            self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM clans'))
            self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM accounts WHERE clanid<>0'))
            _, hof_status, hof_body = self.press(browser, answer, 'hof.php?op=seasons')
            seasons = text(hof_body)
            self.assertLess(seasons.index('Season 2'), seasons.index('Season 1'))
            self.assertRegex(hof_body, r'<h3>Season 2</h3>')

    def test_a_new_game_deletes_the_player_accounts_and_keeps_the_staff(self):
        with self.saved():
            self.query("INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES (?,?,?,?,NOW(),0,0)",
                       [str(self.accounts[ALICE]), self.accounts[BOB], 'Between players', 'b'])
            browser, body = self.reset_page()
            status, answer = self.post(browser, body, 'newgame')
            self.assertEqual(200, status)
            words = text(answer)
            self.assertIn('A new game has begun.', words)
            self.assertRegex(words, r'\d+ player accounts? (?:was|were) deleted\.')
            self.assertIn('1 clan was deleted.', words)
            self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM accounts WHERE login IN (?,?)', [ALICE, BOB]))
            self.assertEqual(2, self.count('SELECT COUNT(*) AS n FROM accounts WHERE login IN (?,?)', [MEGA, STAFF]))
            self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM accounts WHERE superuser=0'))
            self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM mail WHERE subject=?', ['Between players']))
            self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM clans'))
            self.assertEqual(1, self.level(MEGA))
            self.assertEqual(1, self.level(STAFF))
            self.assertIn('A new game has begun', self.query('SELECT newstext FROM news')[0]['newstext'])
            self.assertEqual('newgame', self.query('SELECT kind FROM seasons')[0]['kind'])
            # The record of the ended season shows, with the players that are gone; the administrator is still signed in.
            _, status, hof_body = self.press(browser, answer, 'hof.php?op=seasons')
            self.assertIn('Champion ResetAlice', text(hof_body))
            self.assertIn('A new game began.', text(hof_body))
            self.to_reset(browser, hof_body)

    def test_a_failed_reset_leaves_the_game_as_it_was(self):
        with self.saved():
            browser, body = self.reset_page()
            # The reset's last write is the news line ("... has begun ..."): a CHECK constraint that refuses it fails the reset after
            # every other change, and needs no SUPER privilege (a trigger does on MySQL with binary logging).
            self.query("ALTER TABLE news ADD CONSTRAINT rsetfail117 CHECK (newstext NOT LIKE '%has begun%')")
            try:
                status, answer = self.post(browser, body, 'newgame')
            finally:
                self.drop_fault()
            self.assertEqual(500, status)
            self.assertIn('The reset failed, and the game is exactly as it was.', text(answer))
            self.nothing_changed()
            self.assertEqual(2, self.count('SELECT COUNT(*) AS n FROM accounts WHERE login IN (?,?)', [ALICE, BOB]))
            # The game is open again: a player's page works, and the administrator may try again.
            player, village = self.sign_in(ALICE)
            self.assertNotIn('down for maintenance', text(village).lower())

    # Closed while it runs, and Past seasons -------------------------------------------------------------------------

    def test_players_see_down_for_maintenance_while_a_reset_runs_but_not_the_administrator(self):
        player, village = self.sign_in(ALICE)
        mega, village_of_mega = self.sign_in(MEGA)
        try:
            self.query("INSERT INTO settings (setting,value) VALUES ('game_reset_running',?)", [str(int(time.time()))])
            _, status, closed = self.press(player, village, 'forest.php')
            self.assertEqual(200, status)
            self.assertIn('The game is down for maintenance while the staff start a new season.', text(closed))
            self.assertEqual('Down for Maintenance', shell.title(closed))
            # The administrator is not shut out (they may be the one who runs it).
            _, status, staff_home = self.press(mega, village_of_mega, 'staff/superuser.php')
            self.assertEqual((200, 'Staff home'), (status, shell.title(staff_home)))
            # A sign a dead process left (older than fifteen minutes) closes nothing.
            self.query("UPDATE settings SET value=? WHERE setting='game_reset_running'", [str(int(time.time()) - 1000)])
            self.assertNotIn('down for maintenance', text(self.press(player, village, 'forest.php')[2]).lower())
            self.query("DELETE FROM settings WHERE setting='game_reset_running'")
            self.assertNotIn('down for maintenance', text(self.press(player, village, 'forest.php')[2]).lower())
        finally:
            self.query("DELETE FROM settings WHERE setting='game_reset_running'")

    def test_past_seasons_says_plainly_when_nothing_has_ended_and_shows_names_as_text(self):
        player, village = self.sign_in(ALICE)
        _, status, hof = self.press(player, village, 'hof.php')
        self.assertEqual(200, status)
        self.assertIn('hof.php?op=seasons', html.unescape(hof))
        _, status, empty = self.press(player, hof, 'hof.php?op=seasons')
        self.assertEqual(200, status)
        self.assertEqual('Hall of Fame', shell.title(empty))
        self.assertIn('Past seasons', text(empty))
        self.assertIn('No season has ended yet.', text(empty))
        self.assertNotIn('<table class="rz-fit rz-season-table"', empty)
        summary = {'kills': [{'name': '<script>alert(1)</script>' + MARKER, 'dragonkills': 3, 'level': 14}], 'levels': [],
                   'clan': {'name': '<b>Clan</b>', 'short': 'X<Y', 'members': 3}}
        self.query("INSERT INTO seasons (season,started,ended,kind,keepclans,players,summary) VALUES (1,'2026-01-01 00:00:00','2026-06-01 12:00:00','season',0,4,?)",
                   [json.dumps(summary)])
        self.query("INSERT INTO seasons (season,started,ended,kind,keepclans,players,summary) VALUES (2,'2026-06-01 12:00:00','2026-12-01 12:00:00','newgame',0,1,'not json')")
        # Another request, from the page's own link (a repeated link shows the page it showed before).
        _, status, shown = self.press(player, empty, 'hof.php?op=seasons')
        self.assertEqual(200, status)
        self.assertNotIn('<script>alert', shown)
        self.assertNotIn('<b>Clan</b>', shown)
        self.assertIn('&lt;script&gt;alert(1)&lt;/script&gt;' + MARKER, shown, shown[shown.find('rz-season'):][:1200])
        words = text(shown)
        self.assertLess(words.index('Season 2'), words.index('Season 1'))
        self.assertIn('2026-01-01 - 2026-06-01', words)
        self.assertIn('Nobody.', words)
        self.assertIn('A new game began.', words)
        self.assertIn('There was no clan.', words)
        self.assertEqual(2, len(re.findall(r'<article class="rz-season">', shown)))


if __name__ == '__main__':
    unittest.main()
