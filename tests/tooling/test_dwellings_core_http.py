"""The game's core behavior Dwellings relies on (maintenance task 104, issue #73; docs/MAINT104-20261216.md).

Dwellings (Dragonsys/lotgd-modules, modules/dwellings.php) needs four things of the game, none of them in its own code:

1. Logging out inside a dwelling ("Go to Sleep") sets the player's location and return page by its own SQL, empties the
   session and redirects to the home page; the player must come back to that dwelling on the next sign-in.
2. Commentary sections named while the game runs: each dwelling has `dwellings-<id>` and `coffers-<id>`, up to 20
   characters with the largest ID. Posting, moderating from the overview and from the section's own page, deleting and
   restoring from the audit must all accept them.
3. Mail reaches a sleeper who was turned out of a dwelling (it is sent while the sleeper is signed out) and shows when the
   sleeper signs in again.
4. The `delete_character` hook (the deletion paths are in test_web_application.py, whose deletion tests end with a hook
   that does what Dwellings' does).

The module is not ported (its entry in lotgd-modules is Not Converted), so the tests use a stand-in, the fixture
tests/fixtures/dwellings-core-module.php, that makes the calls Dwellings makes on the game's core in the same order and
with the same arguments (each function names the Dwellings file it copies). As test_module_prefs_http.py, the server runs on a
symlinked copy of the tree whose modules folder adds the fixture, with its own configuration file, on the installed test
database the shard's install left, with mail going to a capture; the accounts, comments and module rows are the class's
own and are removed. Nothing may reach the PHP error log.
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

from php_runtime import supported_php  # noqa: E402
from loopback_server import link_game_tree, start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
import page_record  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MODULE = 'rzdwellingcore'
FIXTURE = (ROOT / 'tests' / 'fixtures' / 'dwellings-core-module.php').read_text().replace('MODULE', MODULE)
OWNER, SLEEPER, MODERATOR = 'DwellCoreOwner', 'DwellCoreSleeper', 'DwellCoreModerator'
LARGEST = '4294967295'
ENTER = f'runmodule.php?module={MODULE}&op=enter&dwid=7'
LOGOUT = f'runmodule.php?module={MODULE}&op=logout&dwid=7'
HAMLET = f'runmodule.php?module={MODULE}'
MARKER = 'dw104-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]


class DwellingsCoreHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form, press = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form, \
        home.StaffHomeHttpTests.press
    sign_in = home.StaffHomeHttpTests.sign_in
    staff_home = home.StaffHomeHttpTests.staff_home

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-dwellings-core-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        link_game_tree(ROOT, cls.tree, {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'modules'})
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        # The game's modules, and the stand-in beside them, in the copy only.
        modules = cls.tree / 'modules'
        modules.mkdir()
        for entry in (ROOT / 'modules').iterdir():
            os.symlink(entry, modules / entry.name)
        (modules / (MODULE + '.php')).write_text(FIXTURE)
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        cls.accounts = {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            flags = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; echo SU_EDIT_COMMENTS | SU_AUDIT_MODERATION;")
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts[OWNER] = cls.make_account(OWNER, 0)
            cls.accounts[SLEEPER] = cls.make_account(SLEEPER, 0)
            cls.accounts[MODERATOR] = cls.make_account(MODERATOR, int(flags))
            cls.start = cls.query('SELECT location,race,specialty,lastnewday FROM accounts WHERE acctid=?', [cls.accounts[OWNER]])[0]
            cls.village = cls.start['location']
            cls.remove_module()
            cls.query('INSERT INTO modules (modulename,formalname,active,version,infokeys) VALUES (?,?,1,?,?)',
                      [MODULE, 'Dwellings core fixture', '1.0', '|name|version|author|category|settings|prefs|'])
            for hook in ('village', 'player-login'):
                cls.query("INSERT INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES (?,?,?,'',50)", [MODULE, hook, MODULE + '_dohook'])
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def remove_module(cls):
        for table in ('module_userprefs', 'module_settings', 'module_hooks', 'modules'):
            cls.query('DELETE FROM ' + table + ' WHERE modulename=?', [MODULE])

    @classmethod
    def remove_rows(cls):
        """The comments the class's accounts posted or the fixture logged, the audit rows made from them and the mail."""
        ids = list(cls.accounts.values())
        cls.query("DELETE FROM commentary WHERE section LIKE 'dwellings-%' OR section LIKE 'coffers-%'")
        cls.query("DELETE FROM moderatedcomments WHERE comment LIKE '%dwellings-%' OR comment LIKE '%coffers-%'")
        for acctid in ids:
            cls.query('DELETE FROM mail WHERE msgto=? OR msgfrom=?', [acctid, str(acctid)])
            cls.query('DELETE FROM module_userprefs WHERE userid=? AND modulename=?', [acctid, MODULE])

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                cls.remove_rows()
                cls.remove_module()
                for acctid in cls.accounts.values():
                    cls.query('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid])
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

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        try:
            self.remove_rows()
            for acctid in self.accounts.values():
                self.query("UPDATE accounts SET loggedin=0, location=?, race=?, specialty=?, lasthit=NOW(), lastnewday=? WHERE acctid=?",
                           [self.village, self.start['race'], self.start['specialty'], self.start['lastnewday'], acctid])
                page_record.start_in_village(self.query, acctid)
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # Helpers --------------------------------------------------------------------------------------------------------

    def sign_in(self, login):
        """Signs `login` in through the home page's form, on to the village: (browser, village)."""
        return home.StaffHomeHttpTests.sign_in(self, login)

    def sign_in_again(self, login):
        """Signs `login` in as a player who left earlier does: the stored state is not touched. The page the sign-in ends on:
        (browser, path, status, body)."""
        browser = Browser(self.port)
        status, _, page = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(page, lambda target: target == 'login.php')[1], 'name': login, 'password': home.PASSWORD})
        return browser, hops[-1][0], hops[-1][1], hops[-1][3]

    def account(self, login):
        return self.query('SELECT loggedin,location,restorepage FROM accounts WHERE acctid=?', [self.accounts[login]])[0]

    def pref(self, login, setting):
        rows = self.query('SELECT value FROM module_userprefs WHERE modulename=? AND setting=? AND userid=?', [MODULE, setting, self.accounts[login]])
        return rows[0]['value'] if rows else None

    def enter(self, login, owner=False):
        """Signs `login` in and walks to dwelling 7 through the village's Local Dwellings link: (browser, enter page)."""
        browser, village = self.sign_in(login)
        _, status, hamlet = self.press(browser, village, HAMLET)
        self.assertEqual(200, status, text(hamlet)[:600])
        _, status, page = self.press(browser, hamlet, ENTER)
        self.assertEqual(200, status, text(page)[:600])
        return browser, page

    def sleep(self, login):
        """`login` enters dwelling 7 and goes to sleep there."""
        browser, page = self.enter(login)
        hops = self.follow(browser, self.link(page, LOGOUT))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertEqual('home.php', hops[-1][0].split('?')[0])
        return browser

    @staticmethod
    def link(page, address):
        """The page's link to `address` (the game's c= counter and the fragment left out), as it is in the page."""
        hrefs = [html.unescape(h) for h in re.findall(r'<a [^>]*href=["\']([^"\']+)["\']', page)]
        for href in hrefs:
            # `address` is the page's address, staff/ in front for a staff page; normal() gives a page's key.
            if shell.normal(href) == shell.normal(address):
                if re.split(r'[?#]', href)[0] != re.split(r'[?#]', address)[0]:
                    raise AssertionError(f'the link {href} is not the address {address}')
                return href.split('#')[0]
        raise AssertionError(f'no link to {address}: ' + ', '.join(sorted({shell.normal(h) for h in hrefs}))[:1500])

    # 1. Logging out inside a dwelling -------------------------------------------------------------------------------

    def test_a_player_who_sleeps_in_a_dwelling_comes_back_to_it(self):
        """The owner walks from the village to the dwelling (its page sets the location to "Inside dwelling") and presses
        Go to Sleep: the page logs the player out by its own SQL, empties the session and redirects to the home page, which
        shows the sign-in form. The account is signed out, in "Inside dwelling", its return page the dwelling's. Signing in
        again shows the dwelling's page, with its Go to Sleep and Return to Hamlet links; the location is still the
        dwelling's until the player leaves, and Return to Hamlet puts it back to the village."""
        browser, page = self.enter(OWNER)
        self.assertIn('Dwelling 7', text(page))
        stored = self.account(OWNER)
        self.assertEqual(('1', 'Inside dwelling'), (stored['loggedin'], stored['location']))
        self.assertEqual(self.village, self.pref(OWNER, 'location_saver'))
        self.assertEqual('7', self.pref(OWNER, 'dwelling_saver'))
        hops = self.follow(browser, self.link(page, LOGOUT))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertEqual('home.php', hops[-1][0].split('?')[0])
        self.assertIn("name='password'", hops[-1][3].replace('"', "'"))
        stored = self.account(OWNER)
        self.assertEqual(('0', 'Inside dwelling', ENTER), (stored['loggedin'], stored['location'], stored['restorepage']))
        # The next sign-in: the dwelling.
        browser, path, status, page = self.sign_in_again(OWNER)
        self.assertEqual(200, status, text(page)[:600])
        self.assertIn('Dwelling 7', text(page))
        self.assertIn('The walls echo past comments', text(page))
        self.assertEqual('1', self.account(OWNER)['loggedin'])
        self.assertEqual('Inside dwelling', self.account(OWNER)['location'])
        # Leaving: the hamlet puts the location back to the village the player came from.
        _, status, hamlet = self.press(browser, page, HAMLET)
        self.assertEqual(200, status, text(hamlet)[:600])
        self.assertEqual(self.village, self.account(OWNER)['location'])
        self.assertEqual('0', self.pref(OWNER, 'dwelling_saver'))

    def test_a_new_day_while_asleep_continues_in_the_dwelling(self):
        """The player sleeps in dwelling 7 and signs in again on a later game day: the dwelling's page (it called checkday())
        begins the new day as any kept page does, and the new day's Continue goes to the return page the logout stored, the
        dwelling."""
        browser = self.sleep(OWNER)
        # The game's own specialty, always on offer (maintenance task 171: the specialty modules are off here).
        self.query("UPDATE accounts SET race='Human', specialty='MP', lasthit='2026-12-01 00:00:00', lastnewday='2026-12-01' WHERE acctid=?", [self.accounts[OWNER]])
        browser, path, status, page = self.sign_in_again(OWNER)
        self.assertEqual(('newday.php', 200), (path.split('?')[0], status))
        self.assertIn('A new day awaits you', text(page))
        action, fields = self.form(page, lambda target: target.startswith('newday.php'))
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('It is a new day!', text(hops[-1][3]))
        hops = self.follow(browser, self.link(hops[-1][3], ENTER))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('Dwelling 7', text(hops[-1][3]))
        self.assertEqual('Inside dwelling', self.account(OWNER)['location'])

    # 3. Mail to a sleeper turned out ---------------------------------------------------------------------------------

    def test_mail_reaches_a_sleeper_who_was_turned_out_of_a_dwelling(self):
        """The sleeper goes to sleep in dwelling 7 and is signed out. The owner opens the dwelling, whose page lists the
        sleepers with a Kick out link; pressing it (Dwellings' kickout: the sleeper's return page and location are set by SQL,
        and systemmail() is called with a subject and a message that carry the owner's name) stores the system mail for
        the sleeper. The sleeper signs in again and finds it in the mailbox, unread."""
        self.sleep(SLEEPER)
        sleeper = self.accounts[SLEEPER]
        self.assertEqual('7', self.pref(SLEEPER, 'dwelling_saver'))
        browser, page = self.enter(OWNER)
        self.assertIn('The following people are sleeping here', text(page))
        kick = f'runmodule.php?module={MODULE}&op=kickout&who={sleeper}&dwid=7'
        hops = self.follow(browser, self.link(page, kick))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('You woke this person up', text(hops[-1][3]))
        stored = self.account(SLEEPER)
        self.assertEqual(('0', self.village, 'village.php'), (stored['loggedin'], stored['location'], stored['restorepage']))
        self.assertEqual('0', self.pref(SLEEPER, 'dwelling_saver'))
        mails = self.query('SELECT msgfrom,subject,body,seen FROM mail WHERE msgto=?', [sleeper])
        self.assertEqual(1, len(mails))
        self.assertEqual('0', mails[0]['msgfrom'])
        self.assertIn('kicked out by', mails[0]['subject'])
        self.assertIn('woke you up while you were sleeping', mails[0]['body'])
        self.assertEqual('0', mails[0]['seen'])
        # The sleeper signs in: the mailbox lists it.
        browser, path, status, page = self.sign_in_again(SLEEPER)
        self.assertEqual(200, status, text(page)[:600])
        hops = self.follow(browser, self.link(page, 'mail.php'))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('You were kicked out by', text(hops[-1][3]))

    # 2. Commentary sections named while the game runs ---------------------------------------------------------------

    def say(self, browser, page, words):
        """Posts `words` through the page's comment form: the page it answers with."""
        action, fields = self.form(page, lambda target: 'comment=1' in target)
        hops = self.follow(browser, action, {**fields, 'insertcommentary': words})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn(words, text(hops[-1][3]))
        return hops[-1][3]

    def comment_rows(self):
        return self.query("SELECT commentid,section,author,comment FROM commentary WHERE section LIKE 'dwellings-%' OR section LIKE 'coffers-%' ORDER BY commentid")

    def test_dwelling_and_coffer_commentary_is_posted_and_moderated(self):
        """A dwelling's section is `dwellings-<id>` and its coffers' `coffers-<id>`, named by the page when it runs; with the
        largest ID (4294967295) the first is 20 characters, the longest a section may be. The owner posts in the
        dwelling's section through its talk form and the coffers log a deposit (injectrawcomment()); the largest ID works too. A
        moderator finds all of them in the overview, each under its section's key, opens one section from its heading and
        sees only its comments, posts in it, deletes one comment with the overview's form (it goes to the audit), and
        restores it from the audit: the comment is back in its section with its own ID."""
        owner = self.accounts[OWNER]
        browser, page = self.enter(OWNER)
        page = self.say(browser, page, 'Hello from dwelling 7 ' + MARKER)
        hops = self.follow(browser, self.link(page, f'runmodule.php?module={MODULE}&op=coffers&dwid=7'))
        coffers = hops[-1][3]
        hops = self.follow(browser, self.link(coffers, f'runmodule.php?module={MODULE}&op=coffers&subop=dep&dwid=7'))
        self.assertIn('You deposited 5 gold', text(hops[-1][3]))
        self.assertIn('deposited', text(hops[-1][3]))
        hops = self.follow(browser, self.link(hops[-1][3], HAMLET))
        hops = self.follow(browser, self.link(hops[-1][3], f'runmodule.php?module={MODULE}&op=enter&dwid={LARGEST}'))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.say(browser, hops[-1][3], 'Hello from the largest dwelling ' + MARKER)
        stored = [(row['section'], row['author']) for row in self.comment_rows()]
        self.assertEqual([('dwellings-7', str(owner)), ('coffers-7', str(owner)), ('dwellings-' + LARGEST, str(owner))], stored)
        self.assertEqual(20, len('dwellings-' + LARGEST))
        # The moderator's overview lists them all, each under its section's key.
        browser, village, staff = self.staff_home(MODERATOR)
        hops = self.follow(browser, self.link(staff, 'staff/moderate.php'))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        overview = hops[-1][3]
        for section, words in (('dwellings-7', 'Hello from dwelling 7'), ('coffers-7', 'deposited'), ('dwellings-' + LARGEST, 'Hello from the largest dwelling')):
            self.assertIn(f'({section})', text(overview))
            self.assertIn(words, text(overview))
        # One section's own page lists its comments alone, and staff can post in it.
        hops = self.follow(browser, self.link(overview, 'staff/moderate.php?area=dwellings-7'))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('Hello from dwelling 7', text(hops[-1][3]))
        self.assertNotIn('deposited', text(hops[-1][3]))
        self.assertNotIn('Hello from the largest dwelling', text(hops[-1][3]))
        self.assertEqual('dwellings-7', self.form(hops[-1][3], lambda target: 'comment=1' in target)[1]['section'])
        section_page = self.say(browser, hops[-1][3], 'A note from staff ' + MARKER)
        self.assertEqual(('dwellings-7', str(self.accounts[MODERATOR])), tuple(self.comment_rows()[-1][k] for k in ('section', 'author')))
        # Deleting the owner's comment from the overview: it goes to the audit with its section.
        hops = self.follow(browser, self.link(section_page, 'staff/moderate.php'))
        action, fields = self.form(hops[-1][3], lambda target: target.startswith('staff/moderate.php?op=commentdelete'))
        victim = next(row for row in self.comment_rows() if 'Hello from dwelling 7' in row['comment'])
        hops = self.follow(browser, action, {**fields, f"comment[{victim['commentid']}]": 'on'})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertNotIn(victim['commentid'], [row['commentid'] for row in self.comment_rows()])
        audited = self.query('SELECT modid,moderator,comment FROM moderatedcomments WHERE comment LIKE ?', ['%Hello from dwelling 7%'])
        self.assertEqual(1, len(audited))
        self.assertEqual(str(self.accounts[MODERATOR]), audited[0]['moderator'])
        self.assertIn('dwellings-7', audited[0]['comment'])
        # The audit lists it under its section and restores it.
        hops = self.follow(browser, self.link(hops[-1][3], 'staff/moderate.php?op=audit'))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('(dwellings-7', text(hops[-1][3]))
        self.assertIn('Hello from dwelling 7', text(hops[-1][3]))
        action, fields = self.form(hops[-1][3], lambda target: target == 'staff/moderate.php?op=audit&subop=undelete')
        hops = self.follow(browser, action, {**fields, f"mod[{audited[0]['modid']}]": '1'})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        back = [row for row in self.comment_rows() if row['commentid'] == victim['commentid']]
        self.assertEqual([('dwellings-7', str(owner))], [(row['section'], row['author']) for row in back])
        self.assertEqual([], self.query('SELECT modid FROM moderatedcomments WHERE modid=?', [audited[0]['modid']]))

    def test_the_comments_of_a_sold_dwelling_go_to_the_audit_and_can_come_back(self):
        """Selling a dwelling with its comments set to Moderate (Dwellings' commwhat = 0) copies each comment of its two
        sections to the audit (the commentary row and the author's name, login, clan rank and clan tag, serialized, as
        moderate.php writes them) and deletes them. The audit lists them and restores one of them."""
        owner = self.accounts[OWNER]
        browser, page = self.enter(OWNER)
        page = self.say(browser, page, 'Sold with the dwelling ' + MARKER)
        hops = self.follow(browser, self.link(page, f'runmodule.php?module={MODULE}&op=coffers&dwid=7'))
        hops = self.follow(browser, self.link(hops[-1][3], f'runmodule.php?module={MODULE}&op=coffers&subop=dep&dwid=7'))
        self.assertEqual(2, len(self.comment_rows()))
        hops = self.follow(browser, self.link(hops[-1][3], f'runmodule.php?module={MODULE}&op=enter&dwid=7'))
        hops = self.follow(browser, self.link(hops[-1][3], f'runmodule.php?module={MODULE}&op=sell&dwid=7'))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('You sold the dwelling', text(hops[-1][3]))
        self.assertEqual([], self.comment_rows())
        audited = self.query('SELECT modid,comment FROM moderatedcomments WHERE comment LIKE ? OR comment LIKE ? ORDER BY modid', ['%dwellings-7%', '%coffers-7%'])
        self.assertEqual(2, len(audited))
        browser, village, staff = self.staff_home(MODERATOR)
        hops = self.follow(browser, self.link(staff, 'staff/moderate.php'))
        hops = self.follow(browser, self.link(hops[-1][3], 'staff/moderate.php?op=audit'))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        audit = hops[-1][3]
        for words in ('Sold with the dwelling', 'deposited', '(dwellings-7', '(coffers-7'):
            self.assertIn(words, text(audit))
        action, fields = self.form(audit, lambda target: target == 'staff/moderate.php?op=audit&subop=undelete')
        for row in audited:
            self.assertIn(f"name='mod[{row['modid']}]'", audit.replace('"', "'"))
        chosen = next(row for row in audited if 'dwellings-7' in row['comment'])
        hops = self.follow(browser, action, {**fields, f"mod[{chosen['modid']}]": '1'})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        back = self.comment_rows()
        self.assertEqual(1, len(back))
        self.assertEqual((str(owner), 'dwellings-7'), (back[0]['author'], back[0]['section']))
        self.assertIn('Sold with the dwelling', back[0]['comment'])


if __name__ == '__main__':
    unittest.main()
