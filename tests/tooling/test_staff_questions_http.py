"""Every one-way staff action asks on a page from the server (maintenance task 20; docs/MAINT20-20261204.md).

Jim's brief, DO 1, and his decision of 2026-12-04 ("Apply the rule to all of them"): a staff action that cannot be taken
back asks first on a page the server draws, in the Modules pattern (resurrection_staff_question(), lib/admin_table.php),
and never in the browser (data-rz-confirm). The question names the thing and what is lost; its button posts the action's
own fields back with a fresh CSRF token, a fresh one-use intent where the action has one, and confirmed=1; Cancel goes
back where the staff member was.

TESTS 1, for each action: the first press shows the question and changes nothing; Cancel changes nothing; an answer
without its CSRF token, or with the spent intent, is refused and changes nothing; the answer acts; and no page on the way
asks in the browser. The actions: Delete (an account), Grant New Day, Fix Broken Navs, Allow sign-in without
confirmation, Lift ban, Block (a bio), Save & Block public description (a clan), web maintenance's new address and Turn
off, every content editor's Delete, the Message of the day's and the Daily News' Del, and Dag's Close and Clean up.
TESTS 2 (a petition's Close acts at once and can be set back) is test_players_admin_http.py's
test_every_status_can_be_set_from_the_list_by_name; TESTS 3 (no staff page asks in the browser) is
test_staff_shell_http.py's crawl, with each page these tests press from.

Then DO 2 to DO 5: the moderation pages name a clan hall by its clan (TESTS 4); Dag's lists and Referring sites' order
are controls on the page, at the addresses the navigation's links had (TESTS 5); Untranslated texts names the language
(TESTS 6).

These tests take the staff member's path: they sign in through the home page's form, press the page's own links, submit
its own forms and follow every redirect by its Location header. They take test_world_admin_http.py's fixture, with
test_staff_home_http.py's and test_players_admin_http.py's helpers taken by name (so that none of their tests runs twice):
the server runs on a symlinked copy of the tree with its own configuration file, on the installed test database the shard's install left, with mail going to a capture. Every
synthetic row carries MARKER, or belongs to the class's accounts, and is removed; the settings and modules a test
changes are put back as they were. Each test fails at 5386b90, where the press acted at once (or asked in the browser).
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

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server, link_game_tree  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Forms  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MEGA, PLAYER, TRANSLATOR = 'QuestionsMega', 'QuestionsPlayer', 'QuestionsTranslator'
MARKER = 'q20-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
MODULES = ('dag', 'drinks')
QUESTION = re.compile(r"<section class='rz-module-confirm rz-staff-question' aria-labelledby='rz-staff-question-title'>"
                      r"<h2 id='rz-staff-question-title'>(?P<question>[^<]*)</h2><p class='rz-module-confirm-name'><strong>(?P<thing>[^<]*)</strong></p>"
                      r"(?P<lines>(?:<p>[^<]*</p>)*)<form action=\"(?P<action>[^\"]*)\" method='POST' class='rz-module-confirm-form'>.*?"
                      r"<a class='button' href=\"(?P<cancel>[^\"]*)\">Cancel</a></form></section>", re.S)
# The tables whose synthetic rows these tests make, each by the column that carries MARKER.
ROWS = (('creatures', 'creaturename'), ('masters', 'creaturename'), ('weapons', 'weaponname'), ('armor', 'armorname'),
        ('titles', 'male'), ('taunts', 'taunt'), ('mounts', 'mountname'), ('companions', 'name'), ('drinks', 'name'),
        ('motd', 'motdtitle'), ('news', 'newstext'), ('bans', 'banreason'), ('commentary', 'comment'), ('moderatedcomments', 'comment'),
        ('referers', 'site'), ('untranslated', 'namespace'), ('clans', 'clanname'))


class StaffQuestionsHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, server_time, count = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.server_time, home.StaffHomeHttpTests.count
    press, submit = players.PlayersAdminHttpTests.press, players.PlayersAdminHttpTests.submit

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-questions-')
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
        cls.modules = {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            f = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            single = 0
            for value in f.values():
                if value & (value - 1) == 0:
                    single |= value
            # Every staff flag but the translator's, whose T links would stand beside every label.
            every = single & ~(f['SU_DOESNT_GIVE_GROTTO'] | f['SU_ANYONE_CAN_SET'] | f['SU_IS_TRANSLATOR'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: int(row['active']) for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?,?)', list(MODULES))}
            cls.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', list(MODULES))
            cls.accounts = {}
            for login, flags in ((MEGA, every), (PLAYER, 0), (TRANSLATOR, f['SU_IS_TRANSLATOR'])):
                cls.accounts[login] = cls.make_account(login, flags)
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
                    cls.query('DELETE FROM mail WHERE msgto=? OR msgfrom=?', [acctid, acctid])
                    cls.remove_account(acctid)
                for name, active in cls.modules.items():
                    cls.query('UPDATE modules SET active=? WHERE modulename=?', [active, name])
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
    def remove_rows(cls):
        """Removes every synthetic row the class made that is not one of its accounts: they all carry MARKER, or name one
        of the class's synthetic accounts."""
        like = '%' + MARKER + '%'
        for table, column in ROWS:
            cls.query(f'DELETE FROM {table} WHERE {column} LIKE ?', [like])
        ids = [int(row['acctid']) for row in cls.query('SELECT acctid FROM accounts WHERE login LIKE ?', [MARKER + '%'])]
        for acctid in ids + [cls.accounts.get(PLAYER, 0)]:
            cls.query('DELETE FROM bounty WHERE target=?', [acctid])
            cls.query('DELETE FROM mail WHERE msgto=?', [acctid])
        cls.query("UPDATE accounts SET clanid=0,clanrank=0,clanjoindate=NULL,bio='',biotime=NULL,prefs='a:0:{}' WHERE acctid IN (?,?,?)",
                  [cls.accounts.get(MEGA, 0), cls.accounts.get(PLAYER, 0), cls.accounts.get(TRANSLATOR, 0)])
        for acctid in ids:
            cls.remove_account(acctid)

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        try:
            self.remove_rows()
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # Fixtures and paths ---------------------------------------------------------------------------------------------

    def staff_page(self, chain, login=MEGA):
        """Signs a staff member in, presses Staff home, then each link of `chain` in turn: (browser, page)."""
        browser, village = self.sign_in(login)
        path, status, page = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual(200, status)
        for address in chain:
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status, f'{address}: ' + text(page)[:300])
        return browser, page

    def found(self, login, acctid):
        """Accounts, its search for `login`'s own login, as the staff member sees it: (browser, the search's results)."""
        name = self.query('SELECT login FROM accounts WHERE acctid=?', [acctid])[0]['login']
        browser, page = self.staff_page(['staff/user.php'], login)
        path, status, page = self.submit(browser, page, lambda action: action.startswith('staff/user.php?op=search'), {'q': name})
        self.assertEqual(200, status)
        return browser, page

    def synthetic_accounts(self, count):
        """`count` players, logins MARKER-000 up: their acctids in login order."""
        for n in range(count):
            login = f'{MARKER}-{n:03d}'
            self.query("INSERT INTO accounts (login,name,password,superuser,emailaddress,lastip,uniqueid,regdate,restorepage,badguy,companions,"
                       "allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig,laston,lasthit,lastmotd) VALUES "
                       "(?,?,?,0,?,'198.18.19.9',?,'2026-12-01 00:00:00','village.php','','a:0:{}','a:0:{}','','a:0:{}','a:0:{}','a:0:{}','',NOW(),NOW(),NOW())",
                       [login, 'Farmboy ' + login, self.hash, login + '@example.org', hashlib.md5(login.encode()).hexdigest()])
        return [int(row['acctid']) for row in self.query('SELECT acctid FROM accounts WHERE login LIKE ? ORDER BY login', [MARKER + '-%'])]

    def copy(self, table, key, changes):
        """A row copied from the table's first one, with `changes` (MARKER in one of them): its id."""
        columns = [row['Field'] for row in self.query(f'SHOW COLUMNS FROM {table}') if row['Field'] != key]
        values = [('?' if column in changes else f'`{column}`') for column in columns]
        self.query(f'INSERT INTO {table} (' + ','.join(f'`{c}`' for c in columns) + ') SELECT ' + ','.join(values)
                   + f' FROM {table} ORDER BY {key} LIMIT 1', [changes[c] for c in columns if c in changes])
        return int(self.query(f'SELECT MAX({key}) AS n FROM {table}')[0]['n'])

    @staticmethod
    def pick(page, action, fields=None):
        """The one form on `page` whose action is `action` (or that `action` accepts) and whose fields `fields` accepts:
        (its action, {name: value})."""
        forms = Forms()
        forms.feed(page)
        found = [(target, dict(values)) for target, values in forms.forms
                 if (action(target) if callable(action) else target == action) and (fields is None or fields(dict(values)))]
        assert len(found) == 1, (action, [target for target, _ in forms.forms])
        return found[0]

    def asks(self, browser, page, action, question, state, *, fields=None, extra=(), intent=True, lines=(), thing=None):
        """TESTS 1 for the action whose form on `page` posts to `action` (`fields` and `extra` as for pick() and submit()):

        - The page asks nothing in the browser.
        - The press shows `question` on a page from the server, naming `thing` and saying each of `lines`, and changes
          nothing (`state()` stays); the question page asks nothing in the browser either.
        - Cancel, a link back where the staff member was, changes nothing, and that page offers the action again.
        - Pressed again: an answer without its CSRF token is refused (403), and, where the action has a one-use intent,
          an answer carrying the intent the press spent is refused (409); neither changes anything.
        - The answer acts. Returns (state before, the page the answer leads to)."""
        before = state()
        for attempt in ('cancel', 'answer'):
            self.assertNotIn('data-rz-confirm', page)
            target, sent = self.pick(page, action, fields)
            hops = self.follow(browser, target, list(sent.items()) + list(extra))
            self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
            body = hops[-1][3]
            asked = QUESTION.search(body)
            self.assertIsNotNone(asked, f'{target}: no question on a page from the server: ' + text(body)[:800])
            self.assertEqual(question, html.unescape(asked['question']))
            if thing is not None:
                self.assertEqual(thing, html.unescape(asked['thing']))
            said = [html.unescape(line) for line in re.findall(r'<p>([^<]*)</p>', asked['lines'])]
            for line in lines:
                self.assertIn(line, said)
            self.assertNotIn('data-rz-confirm', body)
            self.assertEqual(before, state(), f'{target}: the press changed something')
            if attempt == 'cancel':
                hops = self.follow(browser, html.unescape(asked['cancel']))
                self.assertEqual(200, hops[-1][1])
                self.assertEqual(before, state())
                page = hops[-1][3]
                continue
            answer_at, answer = self.pick(body, html.unescape(asked['action']), lambda f: f.get('confirmed') == '1')
            self.assertEqual(403, self.follow(browser, answer_at, [(k, v) for k, v in answer.items() if k != 'csrf_token'])[-1][1])
            self.assertEqual(before, state())
            if intent:
                self.assertNotEqual(sent['action_token'], answer['action_token'])
                self.assertEqual(409, self.follow(browser, answer_at, list({**answer, 'action_token': sent['action_token']}.items()))[-1][1])
                self.assertEqual(before, state())
            else:
                self.assertNotIn('action_token', answer)
            hops = self.follow(browser, answer_at, list(answer.items()))
            self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
            self.assertNotEqual(before, state(), f'{target}: the answer changed nothing')
            return before, hops[-1][3]

    # TESTS 1: each action asks on a page from the server ------------------------------------------------------------

    def test_the_account_actions_ask_on_a_page_from_the_server(self):
        """Delete (with docs/HOST-GUIDE.md section 7's account of what is deleted and kept), Grant New Day, Fix Broken
        Navs and Allow sign-in without confirmation, from the account's edit page, and Lift ban, naming the accounts it
        matches. At 5386b90 the first three acted on the press, and the others asked in the browser."""
        doomed, special = self.synthetic_accounts(2)
        browser, page = self.found(MEGA, doomed)
        login = self.query('SELECT login,name FROM accounts WHERE acctid=?', [doomed])[0]
        _, page = self.asks(browser, page, f'staff/user.php?op=del&userid={doomed}', 'Delete this account?',
                            lambda: self.count('SELECT COUNT(*) AS n FROM accounts WHERE acctid=?', [doomed]),
                            thing=f"{login['name']} (login {login['login']}, account {doomed}, level 1, 0 dragon kills)",
                            lines=['This cannot be undone.', 'Kept as they are: bans, so a ban outlives the account it was made for; and the lines '
                                   'that record the deletion and name the player: the Daily News line and your debug log line.'])
        self.assertIn('1 user deleted.', text(page))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM accounts WHERE acctid=?', [doomed]))

        self.query("UPDATE accounts SET lasthit='2026-12-01 01:02:03',allowednavs='a:1:{s:10:\"forest.php\";b:1;}',restorepage='forest.php',"
                   "specialinc='module:x',emailvalidation='abc' WHERE acctid=?", [special])
        row = lambda: self.query('SELECT lasthit,allowednavs,restorepage,specialinc,emailvalidation FROM accounts WHERE acctid=?', [special])[0]
        browser, page = self.found(MEGA, special)
        path, status, page = self.press(browser, page, f'staff/user.php?op=edit&userid={special}')
        for name, button, question in (('newday', 'Grant New Day', 'Grant this account a new day?'),
                                       ('fixnavs', 'Fix Broken Navs', "Fix this account's navigation?"),
                                       ('clearvalidation', 'Allow sign-in without confirmation',
                                        'Let this account sign in without confirming its email address?')):
            with self.subTest(action=name):
                before, page = self.asks(browser, page, f'staff/user.php?op=special&userid={special}', question, row, extra=[(name, button)])
                after = row()
                changed = {'newday': {'lasthit': None}, 'fixnavs': {'allowednavs': '', 'restorepage': '', 'specialinc': ''},
                           'clearvalidation': {'emailvalidation': ''}}[name]
                self.assertEqual({**before, **changed}, after)

        self.query("UPDATE accounts SET lastip='198.18.20.9' WHERE acctid=?", [special])
        self.query("INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner,lasthit) VALUES ('198.18.20.','',NULL,?,?,NOW())",
                   [f'{MARKER} lift', MEGA])
        browser, page = self.staff_page(['staff/user.php?op=removeban'])
        bans = lambda: self.count("SELECT COUNT(*) AS n FROM bans WHERE ipfilter='198.18.20.'")
        self.asks(browser, page, 'staff/user.php?op=delban', 'Lift this ban?', bans, fields=lambda f: f.get('ipfilter') == '198.18.20.', intent=False,
                  thing='IP starting 198.18.20.', lines=[f'Reason: {MARKER} lift', 'It is permanent.', 'It matches 1 account, which can sign in again at once.'])
        self.assertEqual(0, bans())

    def test_the_moderation_blocks_ask_on_a_page_from_the_server(self):
        """Block (a bio) and Save & Block public description (a clan): each replaces the text and does not keep it. At
        5386b90 both acted on the press."""
        player = self.accounts[PLAYER]
        self.query("UPDATE accounts SET bio=?,biotime='2026-12-01 02:03:04' WHERE acctid=?", [f'A bio {MARKER}', player])
        bio = lambda: tuple(self.query('SELECT bio,biotime FROM accounts WHERE acctid=?', [player])[0].values())
        browser, page = self.staff_page(['staff/bios.php'])
        self.asks(browser, page, f'staff/bios.php?op=block&userid={player}', 'Block this bio?', bio, thing=f'Farmboy {PLAYER}',
                  lines=[f'Its text, "A bio {MARKER}", is replaced by "Blocked for inappropriate usage" and is not kept: unblocking leaves the bio empty.'])
        self.assertEqual(('`iBlocked for inappropriate usage`i', '9999-12-31 23:59:59'), bio())

        self.query("INSERT INTO clans (clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (?,'QBLK','',?,0,?,'')",
                   [f'Hall {MARKER}', 'A description to block.', player])
        clan = int(self.query('SELECT clanid FROM clans WHERE clanname=?', [f'Hall {MARKER}'])[0]['clanid'])
        self.query("UPDATE accounts SET clanid=?,clanrank=30,clanjoindate=NOW() WHERE acctid=?", [clan, player])
        described = lambda: tuple(self.query('SELECT clandesc,descauthor FROM clans WHERE clanid=?', [clan])[0].values())
        browser, village = self.sign_in(MEGA)
        page = village
        for address in ['clan.php', 'clan.php?op=list', f'clan.php?detail={clan}']:
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status)
        self.asks(browser, page, f'clan.php?detail={clan}', "Block this clan's public description?", described,
                  extra=[('block', 'Save & Block public description')], thing=f'Hall {MARKER} <QBLK>',
                  lines=['Its description is replaced by "Description blocked for inappropriate usage." and is not kept: unblocking leaves it empty.'])
        self.assertEqual(('Description blocked for inappropriate usage.', '4294967295'), described())

    def test_web_maintenance_new_address_and_turn_off_ask(self):
        """Game Settings' web maintenance: a new address and Turn off each stop the address in use at once, so each asks;
        Turn on does not. At 5386b90 both asked in the browser."""
        kept = self.query("SELECT setting,value FROM settings WHERE setting LIKE 'webcron%'")
        try:
            self.query("UPDATE settings SET value='0' WHERE setting='webcron_enabled'")
            self.query("UPDATE settings SET value='' WHERE setting IN ('webcron_secret_hash','webcron_secret_made')")
            stored = lambda: tuple(r['value'] for r in self.query(
                "SELECT value FROM settings WHERE setting IN ('webcron_enabled','webcron_secret_hash') ORDER BY setting"))
            browser, page = self.staff_page(['staff/configuration.php', 'staff/configuration.php?op=webcron'])
            path, status, page = self.submit(browser, page, lambda a: a == 'staff/configuration.php?op=webcron_on')
            self.assertEqual(200, status)
            self.assertEqual('1', stored()[0])
            self.assertIn('rz-webcron-key', page)
            hops = self.follow(browser, 'staff/configuration.php?op=webcron')
            before, page = self.asks(browser, hops[-1][3], 'staff/configuration.php?op=webcron_new', 'Make a new maintenance address?', stored, intent=False,
                                     lines=['The new address is shown once, on the next page. Put it in your scheduler.'])
            self.assertEqual('1', stored()[0])
            self.assertIn('rz-webcron-key', page)
            hops = self.follow(browser, 'staff/configuration.php?op=webcron')
            self.asks(browser, hops[-1][3], 'staff/configuration.php?op=webcron_off', 'Turn off web maintenance?', stored, intent=False)
            self.assertEqual(('0', ''), stored())
        finally:
            self.query("DELETE FROM settings WHERE setting LIKE 'webcron%'")
            for row in kept:
                self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [row['setting'], row['value']])

    def test_every_content_editor_delete_asks(self):
        """World's content editors: Creatures, Masters, Weapons, Armor, Titles, Taunts, Mounts, Companions and the Drink
        Editor. At 5386b90 each asked in the browser."""
        editors = [
            ('staff/creatures.php', 'creatures', 'creatureid', {'creaturename': f'Creature {MARKER}', 'creaturelevel': 1},
             lambda i: f'staff/creatures.php?op=del&creatureid={i}&level=1', 'Delete this creature?'),
            ('staff/masters.php', 'masters', 'creatureid', {'creaturename': f'Master {MARKER}'}, lambda i: f'staff/masters.php?op=del&id={i}', 'Delete this master?'),
            ('staff/weaponeditor.php', 'weapons', 'weaponid', {'weaponname': f'Weapon {MARKER}', 'level': 0},
             lambda i: f'staff/weaponeditor.php?op=del&id={i}&level=0', 'Delete this weapon?'),
            ('staff/armoreditor.php', 'armor', 'armorid', {'armorname': f'Armor {MARKER}', 'level': 0},
             lambda i: f'staff/armoreditor.php?op=del&id={i}&level=0', 'Delete this piece of armor?'),
            ('staff/titleedit.php', 'titles', 'titleid', {'male': f'Sir {MARKER}', 'female': f'Dame {MARKER}'},
             lambda i: f'staff/titleedit.php?op=delete&id={i}', 'Delete this title?'),
            ('staff/taunt.php', 'taunts', 'tauntid', {'taunt': f'Taunt {MARKER}', 'editor': MEGA}, lambda i: f'staff/taunt.php?op=del&tauntid={i}', 'Delete this taunt?'),
            ('staff/companions.php', 'companions', 'companionid', {'name': f'Companion {MARKER}', 'companionactive': 0},
             lambda i: f'staff/companions.php?op=del&id={i}', 'Delete this companion?'),
            ('runmodule.php?module=drinks&act=editor&admin=true', 'drinks', 'drinkid', {'name': f'Drink {MARKER}', 'active': 0},
             lambda i: f'runmodule.php?module=drinks&act=editor&op=del&drinkid={i}&admin=true', 'Delete this drink?'),
        ]
        browser, page = self.staff_page([])
        for listing, table, key, changes, action, question in editors:
            with self.subTest(editor=listing):
                ident = self.copy(table, key, changes)
                page = self.again(browser, page, listing)
                rows = lambda: self.count(f'SELECT COUNT(*) AS n FROM {table} WHERE {key}=?', [ident])
                self.asks(browser, page, action(ident), question, rows)
                self.assertEqual(0, rows())
        # A mount: its owners get its price back, and the question says so.
        mount = self.copy('mounts', 'mountid', {'mountname': f'Mount {MARKER}', 'mountactive': 0, 'mountcostgems': 1, 'mountcostgold': 100})
        self.query('UPDATE accounts SET hashorse=? WHERE acctid=?', [mount, self.accounts[PLAYER]])
        try:
            page = self.again(browser, page, 'staff/mounts.php')
            rows = lambda: self.count('SELECT COUNT(*) AS n FROM mounts WHERE mountid=?', [mount])
            self.asks(browser, page, f'staff/mounts.php?op=del&id={mount}', 'Delete this mount?', rows,
                      lines=['Its 1 owner loses it and gets its full price back: 1 gem and 100 gold to the bank.'])
            self.assertEqual(0, rows())
        finally:
            self.query('UPDATE accounts SET hashorse=0,gems=0,goldinbank=0 WHERE acctid=?', [self.accounts[PLAYER]])

    def again(self, browser, page, address):
        """Staff home by the shell's entry on `page`, then the link to `address`: the page."""
        path, status, page = self.press(browser, page, 'staff/superuser.php')
        path, status, page = self.press(browser, page, address)
        self.assertEqual(200, status, address)
        return page

    def test_the_message_of_the_day_and_news_deletes_ask(self):
        """The Message of the day's Del, in its window, and the Daily News' Del: each deletes for good. At 5386b90 the
        first asked in the browser and the second acted on the press."""
        self.query("INSERT INTO motd (motdtitle,motdbody,motddate,motdtype,motdauthor) VALUES (?,'A synthetic message.',NOW(),0,?)",
                   [f'News {MARKER}', self.accounts[MEGA]])
        item = int(self.query('SELECT motditem FROM motd WHERE motdtitle=?', [f'News {MARKER}'])[0]['motditem'])
        browser, village = self.sign_in(MEGA)
        path, status, page = self.press(browser, village, 'motd.php')
        self.assertEqual(200, status)
        rows = lambda: self.count('SELECT COUNT(*) AS n FROM motd WHERE motditem=?', [item])
        self.asks(browser, page, f'motd.php?op=del&id={item}', 'Delete this message?', rows,
                  lines=['It is deleted for good: players no longer see it in the Message of the day.'])
        self.assertEqual(0, rows())

        today = self.php_eval("echo date('Y-m-d');")
        self.query("INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES (?,?,0,'','news')", [f'A line {MARKER}', today])
        news = int(self.query('SELECT newsid FROM news WHERE newstext=?', [f'A line {MARKER}'])[0]['newsid'])
        browser, village = self.sign_in(MEGA)
        path, status, page = self.press(browser, village, 'news.php')
        self.assertEqual(200, status)
        rows = lambda: self.count('SELECT COUNT(*) AS n FROM news WHERE newsid=?', [news])
        self.asks(browser, page, lambda a: a.startswith(f'staff/superuser.php?op=newsdelete&newsid={news}&'), 'Delete this news line?', rows,
                  lines=['It is deleted for good: nobody sees it in the Daily News again.'])
        self.assertEqual(0, rows())

    def test_dags_close_and_clean_up_ask(self):
        """Dag's Bounty Lists: Close (the bounty's gold is never collected) and Clean up (closed bounties are deleted).
        At 5386b90 both asked in the browser."""
        target = self.synthetic_accounts(1)[0]
        self.query("INSERT INTO bounty (amount,target,setter,setdate,status,winner,windate) VALUES (250,?,0,NOW(),0,0,NULL)", [target])
        bounty = int(self.query('SELECT bountyid FROM bounty WHERE target=?', [target])[0]['bountyid'])
        browser, page = self.staff_page(['runmodule.php?module=dag&manage=true&admin=true',
                                         'runmodule.php?module=dag&manage=true&op=viewbounties&type=2&sort=1&dir=1&admin=true'])
        status = lambda: self.query('SELECT status FROM bounty WHERE bountyid=?', [bounty])[0]['status']
        # Maintenance task 21: the Close address carries the list it is on, so the question's Cancel goes back to it.
        self.asks(browser, page, f'runmodule.php?module=dag&manage=true&op=closebounty&id={bounty}&admin=true&type=2&sort=1&dir=1',
                  'Close this bounty with no winner?', status, thing=f'Bounty {bounty}: 250 gold on Farmboy {MARKER}-000',
                  lines=['Nobody collects its gold, and a closed bounty cannot be opened again.'])
        self.assertEqual('1', status())

        self.query("UPDATE bounty SET windate='2020-01-01 00:00:00' WHERE bountyid=?", [bounty])
        page = self.follow(browser, 'runmodule.php?module=dag&manage=true&admin=true')[-1][3]
        rows = lambda: self.count('SELECT COUNT(*) AS n FROM bounty WHERE bountyid=?', [bounty])
        self.asks(browser, page, 'runmodule.php?module=dag&manage=true&op=cleanup', 'Clean up closed bounties?', rows)
        self.assertEqual(0, rows())

    # TESTS 4: clan halls by name ------------------------------------------------------------------------------------

    def test_moderation_names_each_clan_hall_by_its_clan(self):
        """A clan hall's comments are named "Clan hall: " and the clan's name, as text (a name holding markup shows it,
        escaped), on its moderation page and in the deleted comments; once the clan is gone, "Clan hall of a clan that no
        longer exists (clan N)". At 5386b90 the key showed ("clan-3")."""
        member = self.synthetic_accounts(1)[0]
        name = f'<b>Bold</b> & Co {MARKER}'
        self.query("INSERT INTO clans (clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (?,'QMOD','','',0,0,'')", [name])
        clan = int(self.query('SELECT clanid FROM clans WHERE clanname=?', [name])[0]['clanid'])
        self.query('UPDATE accounts SET clanid=?,clanrank=30,clanjoindate=NOW() WHERE acctid=?', [clan, member])
        self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,NOW())', [f'clan-{clan}', member, f'Hello {MARKER}'])
        comment = int(self.query('SELECT commentid FROM commentary WHERE comment=?', [f'Hello {MARKER}'])[0]['commentid'])
        browser, page = self.staff_page(['staff/moderate.php', f'staff/moderate.php?area=clan-{clan}'])
        self.assertNotIn('<b>Bold</b>', page)
        self.assertIn(f'(Clan hall: {name})', text(page))
        path, status, page = self.submit(browser, page, lambda a: a.startswith('staff/moderate.php?op=commentdelete'), extra=[(f'comment[{comment}]', 'on')])
        self.assertEqual(200, status)
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM commentary WHERE commentid=?', [comment]))
        path, status, page = self.press(browser, page, 'staff/moderate.php?op=audit')
        self.assertEqual(200, status)
        self.assertNotIn('<b>Bold</b>', page)
        self.assertIn(f'(Clan hall: {name})', text(page))
        self.query('UPDATE accounts SET clanid=0,clanrank=0 WHERE acctid=?', [member])
        self.query('DELETE FROM clans WHERE clanid=?', [clan])
        # The audit again, by its links (an address typed on the page itself would only replay the page kept).
        path, status, page = self.press(browser, page, 'staff/moderate.php')
        path, status, page = self.press(browser, page, 'staff/moderate.php?op=audit')
        self.assertEqual(200, status)
        self.assertIn(f'(Clan hall of a clan that no longer exists (clan {clan}))', text(page))
        self.assertNotIn(f'(clan-{clan})', text(page))

    # TESTS 5: the order and view are controls on the page -----------------------------------------------------------

    def chips(self, page, label):
        """The filter control whose legend is `label`: [(its text, its address, chosen)]."""
        part = re.search(r"<nav class='rz-filter' aria-label=\"" + re.escape(label) + r"\">(.*?)</nav>", page, re.S)
        self.assertIsNotNone(part, label + ': ' + text(page)[:600])
        return [(html.unescape(t), shell.page_address(h), 'aria-current' in a) for h, a, t in
                re.findall(r"<a class='rz-filter-chip' href=\"([^\"]*)\"([^>]*)>([^<]*)</a>", part.group(1))]

    def test_dags_lists_view_and_order_are_controls_at_the_old_addresses(self):
        """Dag's View All, Open and Closed links and its Sorting links (1.1.2's navigation) are controls on the page, each
        at the address its link had; each order sorts as its link did. An address typed in goes through forced navigation, as
        1.1.2's did, so each is pressed as its link was."""
        targets = self.synthetic_accounts(3)
        for target, amount in zip(targets, (300, 100, 200)):
            self.query("INSERT INTO bounty (amount,target,setter,setdate,status,winner,windate) VALUES (?,?,0,NOW(),0,0,NULL)", [amount, target])
        amounts = {row['bountyid']: int(row['amount']) for row in self.query(
            'SELECT bountyid,amount FROM bounty WHERE target IN (?,?,?)', targets)}
        base = 'runmodule.php?module=dag&manage=true&op=viewbounties'
        listed = lambda page: [amounts[i] for i in re.findall(r'op=closebounty&(?:amp;)?id=([0-9]+)', page) if i in amounts]
        browser, page = self.staff_page(['runmodule.php?module=dag&manage=true&admin=true'])
        self.assertEqual([('All bounties', f'{base}&type=1&sort=1&dir=1&admin=true', False), ('Open bounties', f'{base}&type=2&sort=1&dir=1&admin=true', False),
                          ('Closed bounties', f'{base}&type=3&sort=1&dir=1&admin=true', False)], self.chips(page, 'Bounty lists'))
        path, status, page = self.press(browser, page, f'{base}&type=2&sort=1&dir=1&admin=true')
        self.assertEqual(200, status)
        self.assertEqual([200, 100, 300], listed(page))
        order = self.chips(page, 'Order of the bounties')
        self.assertEqual(['ID', 'Amount', 'Target', 'Setter', 'Set date'], [chip[0] for chip in order])
        self.assertEqual([f'{base}&type=2&sort={n}&dir=1&admin=true' for n in range(1, 6)], [chip[1] for chip in order])
        path, status, page = self.press(browser, page, f'{base}&type=2&sort=2&dir=1&admin=true')
        self.assertEqual([300, 200, 100], listed(page))
        self.assertEqual([('Descending', f'{base}&type=2&sort=2&dir=1&admin=true', True), ('Ascending', f'{base}&type=2&sort=2&dir=2&admin=true', False)],
                         self.chips(page, 'Direction of the order'))
        path, status, page = self.press(browser, page, f'{base}&type=2&sort=2&dir=2&admin=true')
        self.assertEqual([100, 200, 300], listed(page))
        # The view keeps the order; All lists Status as a column to sort by, Closed lists the winner's.
        self.assertIn(('Open bounties', f'{base}&type=2&sort=2&dir=2&admin=true', True), self.chips(page, 'Bounty lists'))
        path, status, page = self.press(browser, page, f'{base}&type=1&sort=2&dir=2&admin=true')
        self.assertEqual(['ID', 'Amount', 'Target', 'Setter', 'Set date', 'Status', 'Winner', 'Win date'], [c[0] for c in self.chips(page, 'Order of the bounties')])
        self.assertEqual([100, 200, 300], listed(page))
        # 1.1.2's Sorting link by target, descending, at its address, pressed as its link was (Dag's pages keep forced
        # navigation, as in 1.1.2): ORDER BY target, the account's ID.
        for address in (f'{base}&type=2&sort=2&dir=2&admin=true', f'{base}&type=2&sort=2&dir=1&admin=true', f'{base}&type=2&sort=3&dir=1&admin=true'):
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status)
        self.assertEqual(sorted(targets, key=int, reverse=True), [{300: targets[0], 100: targets[1], 200: targets[2]}[a] for a in listed(page)])

    def test_referring_sites_order_is_a_control_at_the_old_addresses(self):
        """Referring sites' Sort by Count, URL and Time links (1.1.2's navigation, each switching its direction) are one
        control on the page holding the six orders by name, at the old addresses; each sorts as its link did."""
        sites = {'a': (5, 3600), 'b': (50, 3 * 3600), 'c': (20, 2 * 3600)}
        for name, (visits, age) in sites.items():
            self.query('INSERT INTO referers (uri,count,last,site,dest,ip) VALUES (?,?,?,?,?,?)',
                       [f'https://{name}-{MARKER}.example/page', visits, self.server_time(-age), f'{name}-{MARKER}.example', 'village.php', '198.18.20.1'])
        browser, page = self.staff_page(['staff/referers.php'])
        order = lambda page: [m for m in re.findall(r'([abc])-' + re.escape(MARKER) + r'\.example: ', text(page))]
        self.assertEqual([('Most visits first', 'staff/referers.php?sort=count+DESC', True), ('Fewest visits first', 'staff/referers.php?sort=count', False),
                          ('Most recently seen first', 'staff/referers.php?sort=last+DESC', False), ('Least recently seen first', 'staff/referers.php?sort=last', False),
                          ('By site and address', 'staff/referers.php?sort=uri', False), ('By site and address, Z to A', 'staff/referers.php?sort=uri+DESC', False)],
                         self.chips(page, 'Order of the referring sites'))
        self.assertEqual(['b', 'c', 'a'], order(page))
        for address, expected in (('staff/referers.php?sort=count', ['a', 'c', 'b']), ('staff/referers.php?sort=last+DESC', ['a', 'c', 'b']),
                                  ('staff/referers.php?sort=last', ['b', 'c', 'a']), ('staff/referers.php?sort=uri', ['a', 'b', 'c']),
                                  ('staff/referers.php?sort=uri+DESC', ['c', 'b', 'a']), ('staff/referers.php?sort=count+DESC', ['b', 'c', 'a'])):
            with self.subTest(order=address):
                path, status, page = self.press(browser, page, address)
                self.assertEqual(200, status)
                self.assertEqual(expected, order(page))
                self.assertEqual([address], [chip[1] for chip in self.chips(page, 'Order of the referring sites') if chip[2]])

    # TESTS 6: Untranslated texts names the language -----------------------------------------------------------------

    def test_untranslated_texts_names_the_language(self):
        """Untranslated texts names the translator's language as players choose it in Preferences: an account that never
        chose one plays in the game's default, "English (the game's default)"; one that chose English, "English"; a text
        waiting in French shows "Français". At 5386b90 the page showed the code ("en", or "en" for no choice)."""
        translator = self.accounts[TRANSLATOR]
        kept = self.query("SELECT value FROM settings WHERE setting='serverlanguages'")
        self.assertEqual(0, self.count("SELECT COUNT(*) AS n FROM untranslated WHERE language IN ('','en','fr')"),
                         'the untranslated texts this test reads are in no other test')
        try:
            browser, page = self.staff_page(['staff/untranslated.php'], TRANSLATOR)
            self.assertIn("Nothing waits for translation in your language, English (the game's default).", text(page))
            self.query('UPDATE accounts SET prefs=? WHERE acctid=?', ['a:1:{s:8:"language";s:2:"en";}', translator])
            path, status, page = self.press(browser, page, 'staff/untranslated.php')
            self.assertIn('Nothing waits for translation in your language, English.', text(page))
            self.query("INSERT INTO settings (setting,value) VALUES ('serverlanguages','en,English,fr,Français') ON DUPLICATE KEY UPDATE value=VALUES(value)")
            self.query("INSERT INTO untranslated (intext,language,namespace) VALUES ('A text to translate','fr',?)", [MARKER])
            self.query('UPDATE accounts SET prefs=? WHERE acctid=?', ['a:1:{s:8:"language";s:2:"fr";}', translator])
            path, status, page = self.press(browser, page, 'staff/untranslated.php')
            self.assertEqual(200, status)
            self.assertIn('Target Language: Français', text(page))
        finally:
            self.query("DELETE FROM settings WHERE setting='serverlanguages'")
            for row in kept:
                self.query("INSERT INTO settings (setting,value) VALUES ('serverlanguages',?)", [row['value']])


if __name__ == '__main__':
    unittest.main()
