"""The account editor in plain words, its stored values shown as text (maintenance task 21; docs/MAINT21-20261204.md).

Jim's brief, DO 1: the account editor (user.php?op=edit) keeps its tabs, renamed in plain words; each label is plain
words with one line of help where the field is not obvious; a yes/no field is a Yes and a No to choose from, posting the
same 1 and 0; the stored values (allowednavs, bufflist, prefs, donationconfig, companions, badguy, and dragonpoints) are
shown decoded and read-only, a value that does not decode as unreadable with its size, markup as text; beside the
address, whether it is confirmed; the beta field is gone, and a save never touches its column. Every field that posts
keeps its name; an unchanged save stores exactly what was stored and logs nothing; a changed field is stored and logged
as before.

TESTS 1 to 6:
1. The editor's posted field names are exactly cc15216's, apart from beta.
2. An unchanged save leaves the account row byte-identical and writes no change line; a one-field change, made with a
   yes/no choice, stores and logs that field only.
3. Each tab's name and each field's label and help match the evidence doc's table.
4. The stored values are shown decoded and read-only, with no input that posts them; an undecodable value is unreadable
   with its size; markup shows as text; the address line says whether it is confirmed.
5. The beta field is gone, a save leaves the beta column as it was, and a save that posts beta is refused.
6. At 390 the editor has no sideways scroll: CI runs no browser, so this checks what that rests on (each row stacks on
   a phone, the stored values wrap anywhere, the yes/no choices wrap), and the browser check at 390 is in
   the evidence doc.

Maintenance task 22 (docs/MAINT22-20261204.md; Jim's brief, DO 8, task 21's "found, not changed" item 7 and one more)
changed two rows: the Staff flags row's help is the one help line every other row has, and the page build time shows in
readable units, as Stats shows its totals. TESTS 3 reads task 21's table with the rows task 22's evidence doc lists as
changed in their places; two tests of their own fail at 8750686.

The tests take the staff member's path: they sign in through the home page's form, press the page's own links (Staff
home, Accounts, the search, Edit), submit its own form and follow every redirect by its Location header. They take
test_staff_questions_http.py's fixture: the server runs on a symlinked copy of the tree with its own configuration file,
on the installed test database the shard's install left, with mail going to a capture. Every synthetic account carries
MARKER and is removed. Each test fails at cc15216, where the editor had 1.1.2's labels, selects, stored values dumped as
arrays and the beta field.
"""
import hashlib
from html.parser import HTMLParser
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
from loopback_server import link_game_tree, start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Forms  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MEGA = 'EditorMega'
MARKER = 'ae21-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
EVIDENCE = ROOT / 'tests' / 'fixtures' / 'account-editor-fields.md'
STAFF_FLAGS_HELP = ('You can turn a flag on or off only if you hold it yourself, or if it is one that anyone with this page may set (the New '
                    'Day link, debug output and the staff warning in mail). A megauser can set every flag. The others are greyed out, and a '
                    'save leaves them as they are. * An account that holds a flag marked * is left out of the Hall of Fame and never expires.')
CSS = ROOT / 'assets' / 'ui' / 'resurrection.css'
# The fields the edit form posted at cc15216 for a staff member with every flag (the bitfield's superuser[N] boxes counted
# as superuser), and the form's own two. beta is the one this task takes away.
POSTED_AT_CC15216 = {
    'csrf_token', 'action_token', 'login', 'newpassword', 'emailaddress', 'locked', 'banoverride', 'referer', 'name', 'title',
    'ctitle', 'sex', 'age', 'dragonkills', 'dragonage', 'bestdragonage', 'pk', 'bio', 'level', 'race', 'experience',
    'hitpoints', 'maxhitpoints', 'turns', 'playerfights', 'attack', 'defense', 'spirits', 'resurrections', 'location',
    'specialty', 'deathpower', 'gravefights', 'soulpoints', 'gems', 'gold', 'goldinbank', 'transferredtoday',
    'amountouttoday', 'weapon', 'weapondmg', 'weaponvalue', 'armor', 'armordef', 'armorvalue', 'charm', 'seendragon',
    'seenmaster', 'hashorse', 'fedmount', 'boughtroomtoday', 'marriedto', 'clanid', 'clanrank', 'clanjoindate', 'superuser',
    'beta'}
YES_NO = ('locked', 'banoverride', 'pk', 'seendragon', 'seenmaster', 'fedmount', 'boughtroomtoday')
# Maintenance task 151 (issue #41): the fields added after cc15216 for Ironman mode, so staff can see and lift a hold.
IRONMAN = {'ironman', 'ironmandead', 'ironmandays'}
IRONMAN_YES_NO = ('ironman', 'ironmandead')
# Maintenance task 171 (issue #281): the Mystical Powers numbers, the account's own once the game took the specialty over.
MYSTIC = {'mysticskill', 'mysticuses'}
STORED = ('allowednavs', 'dragonpoints', 'bufflist', 'prefs', 'donationconfig', 'companions', 'badguy')


class EditorRows(HTMLParser):
    """The edit form's tabs and rows: tabs [names], rows [{tab, label, help, names, values}], each row's label its first
    cell's text before any line break or help, its help the rz-form-help line, its names the fields it posts (superuser[N]
    as superuser), its values the lines of an rz-stored-value."""

    def __init__(self):
        super().__init__()
        self.tabs, self.rows, self.section, self.row, self.cell = [], [], 0, None, 0
        self.in_tab = self.in_help = self.after_break = False
        self.value = None
        self.depth = []

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        classes = (a.get('class') or '').split()
        if tag == 'button' and 'rz-tab-button' in classes:
            self.in_tab = True
            self.tabs.append('')
        if tag == 'table' and (a.get('id') or '').startswith('showFormTable'):
            self.section = int(a['id'][len('showFormTable'):])
        if tag == 'tr' and ('trlight' in classes or 'trdark' in classes) and self.section:
            self.row = {'tab': self.section, 'label': '', 'help': '', 'names': set(), 'values': [], 'markup': []}
            self.rows.append(self.row)
            self.cell, self.after_break = 0, False
        if self.row is None:
            return
        if tag == 'td':
            self.cell += 1
        elif tag == 'br' and self.cell == 1:
            self.after_break = True
        elif tag == 'span' and 'rz-form-help' in classes:
            self.in_help = True
        elif tag in ('p', 'ul') and 'rz-stored-value' in classes:
            self.row['markup'].append(tag)
            if tag == 'p':
                self.value = ''
        elif tag == 'li' and 'ul' in self.row['markup']:
            self.value = ''
        if tag in ('input', 'select', 'textarea') and 'name' in a and (a.get('type') or '') not in ('submit', 'button'):
            self.row['names'].add(re.sub(r'\[.*\]\Z', '', a['name']))

    def handle_endtag(self, tag):
        if tag == 'button':
            self.in_tab = False
        if tag == 'span' and self.in_help:
            self.in_help = False
        if tag in ('p', 'li') and self.value is not None and self.row is not None:
            self.row['values'].append(re.sub(r'\s+', ' ', self.value).strip())
            self.value = None
        if tag == 'tr':
            self.row = None

    def handle_data(self, data):
        if self.in_tab:
            self.tabs[-1] += data
        if self.row is None:
            return
        if self.value is not None:
            self.value += data
        elif self.cell == 1 and self.in_help:
            self.row['help'] += data
        elif self.cell == 1 and not self.after_break:
            self.row['label'] += data

    @classmethod
    def read(cls, page):
        parser = cls()
        parser.feed(page)
        for row in parser.rows:
            row['label'] = re.sub(r'\s+', ' ', row['label']).strip()
            row['help'] = re.sub(r'\s+', ' ', row['help']).strip()
        return [re.sub(r'\s+', ' ', t).strip() for t in parser.tabs], parser.rows


def field_table(path, title):
    """The field table in the section of a document whose heading starts with `title`: [{tab, field, old, label, help,
    type, editable}], in its order."""
    lines = path.read_text(encoding='utf-8').split('\n## ')
    section = next(part for part in lines if part.startswith(title))
    rows = []
    for line in section.splitlines():
        cells = [cell.strip() for cell in line.strip().strip('|').split('|')] if line.startswith('| ') else []
        if len(cells) != 7 or cells[0] in ('Tab', '---'):
            continue
        tab, field, old, label, help_, kind, editable = cells
        rows.append({'tab': tab, 'field': field.strip('`'), 'old': old, 'label': label, 'help': '' if help_ == '' else help_,
                     'type': kind, 'editable': editable})
    return rows


def evidence_table():
    """The account editor's field table (tests/fixtures/account-editor-fields.md): task 21's table with the rows task 22
    changed in their place."""
    return field_table(EVIDENCE, 'The account editor')


class AccountEditorHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, count = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.count
    press, submit = players.PlayersAdminHttpTests.press, players.PlayersAdminHttpTests.submit

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-account-editor-')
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
            f = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            single = 0
            for value in f.values():
                if value & (value - 1) == 0:
                    single |= value
            # Every staff flag but the translator's, whose T links would stand beside every label.
            every = single & ~(f['SU_DOESNT_GIVE_GROTTO'] | f['SU_ANYONE_CAN_SET'] | f['SU_IS_TRANSLATOR'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts = {MEGA: cls.make_account(MEGA, every)}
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
    def remove_rows(cls):
        for row in cls.query('SELECT acctid FROM accounts WHERE login LIKE ?', [MARKER + '%']):
            cls.remove_account(int(row['acctid']))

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

    def target(self, **columns):
        """A synthetic player (login MARKER-...), with `columns` set: its acctid."""
        login = f'{MARKER}-{len(self.query("SELECT acctid FROM accounts WHERE login LIKE ?", [MARKER + "%"])):03d}'
        self.query("INSERT INTO accounts (login,name,password,superuser,emailaddress,emailverified,lastip,uniqueid,regdate,restorepage,badguy,"
                   "companions,allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig,laston,lasthit,lastmotd) VALUES "
                   "(?,?,?,0,?,?,'198.18.21.9',?,'2026-12-01 00:00:00','village.php','','a:0:{}','a:0:{}','','a:0:{}','a:0:{}','a:0:{}','',"
                   "'2026-12-03 10:00:00','2026-12-03 11:00:00','2026-12-03 12:00:00')",
                   [login, 'Farmboy ' + login, self.hash, login + '@example.org', login + '@example.org', hashlib.md5(login.encode()).hexdigest()])
        acctid = int(self.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        if columns:
            self.query('UPDATE accounts SET ' + ','.join(f'`{k}`=?' for k in columns) + ' WHERE acctid=?', [*columns.values(), acctid])
        return acctid

    def edit_page(self, acctid):
        """The edit page of `acctid`, reached from Staff home, Accounts, a search for its login and its Edit link:
        (browser, page)."""
        login = self.query('SELECT login FROM accounts WHERE acctid=?', [acctid])[0]['login']
        browser, village = self.sign_in(MEGA)
        path, status, page = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual(200, status)
        path, status, page = self.press(browser, page, 'staff/user.php')
        self.assertEqual(200, status)
        path, status, page = self.submit(browser, page, lambda action: action.startswith('staff/user.php?op=search'), {'q': login})
        path, status, page = self.press(browser, page, f'staff/user.php?op=edit&userid={acctid}')
        self.assertEqual(200, status, text(page)[:500])
        return browser, page

    def save(self, browser, page, acctid, changes=None, drop=(), extra=()):
        return self.submit(browser, page, lambda action: action.startswith(f'staff/user.php?op=save&userid={acctid}'), changes, drop, extra)

    def row(self, acctid):
        return {k: (None if v is None else str(v)) for k, v in self.query('SELECT * FROM accounts WHERE acctid=?', [acctid])[0].items()}

    def logged(self, acctid):
        return [r['message'] for r in self.query('SELECT message FROM debuglog WHERE target=? ORDER BY id', [acctid])]

    @staticmethod
    def save_fields(page, acctid):
        """The names the save form posts, superuser[N] counted as superuser, and its fields: (names, [(name, value)])."""
        forms = Forms()
        forms.feed(page)
        found = [fields for action, fields in forms.forms if action.startswith(f'staff/user.php?op=save&userid={acctid}')]
        assert len(found) == 1, [action for action, _ in forms.forms]
        return {re.sub(r'\[.*\]\Z', '', name) for name, _ in found[0]}, found[0]

    # TESTS 1: the posted names --------------------------------------------------------------------------------------

    def test_the_editor_posts_the_same_field_names_apart_from_beta(self):
        """TESTS 1: the save form posts exactly the names it posted at cc15216 for a staff member with every flag, apart
        from beta; each yes/no field is a Yes and a No (radios) posting 1 or 0 under its name, the stored value checked.
        At cc15216 the form also posted beta, and each yes/no field was a select."""
        acctid = self.target(locked=0, pk=1, seendragon=1)
        browser, page = self.edit_page(acctid)
        names, fields = self.save_fields(page, acctid)
        self.assertEqual((POSTED_AT_CC15216 - {'beta'}) | IRONMAN | MYSTIC, names)
        posted = dict(fields)
        for name in YES_NO + IRONMAN_YES_NO:
            choices = re.findall(r"<input type='radio' name='" + name + r"' value='([01])'( checked)?>", page)
            self.assertEqual(['1', '0'], [value for value, _ in choices], name)
            self.assertNotIn(f"<select name='{name}'", page)
            self.assertEqual(str(self.row(acctid)[name]), posted[name], name)
        self.assertEqual(('1', '0', '1'), (posted['pk'], posted['locked'], posted['seendragon']))

    def test_the_editor_shows_the_ironman_fields_and_raising_the_hitpoints_of_a_held_character_lifts_the_hold(self):
        """Maintenance task 151 (issue #41): a dead Ironman's three fields are on the page, and bringing it back with hitpoints
        brings its alive and the hold with it, so the next request does not put it back at 0."""
        acctid = self.target(ironman=1, ironmandead=1, ironmandays=2, alive=0, hitpoints=0)
        browser, page = self.edit_page(acctid)
        names, fields = self.save_fields(page, acctid)
        self.assertTrue(IRONMAN <= names)
        self.assertEqual(('1', '1', '2'), tuple(dict(fields)[name] for name in ('ironman', 'ironmandead', 'ironmandays')))
        path, status, page = self.save(browser, page, acctid, {'hitpoints': '30'})
        self.assertEqual(200, status)
        self.assertIn('The Ironman hold on this character is lifted.', text(page))
        row = self.row(acctid)
        self.assertEqual(('30', '1', '0', '0', '1'), (row['hitpoints'], row['alive'], row['ironmandead'], row['ironmandays'], row['ironman']))

    def test_the_ironman_fields_save_as_the_editor_changes_them(self):
        acctid = self.target(ironman=1, ironmandead=1, ironmandays=2, alive=0, hitpoints=0)
        browser, page = self.edit_page(acctid)
        path, status, page = self.save(browser, page, acctid, {'ironmandays': '5'})
        self.assertEqual(200, status)
        row = self.row(acctid)
        self.assertEqual(('1', '1', '5', '0', '0'), (row['ironman'], row['ironmandead'], row['ironmandays'], row['alive'], row['hitpoints']))

    def test_the_mystical_powers_fields_save_and_refuse_more_than_the_new_day_takes(self):
        """Maintenance task 171 (issue #281): the skill points and uses of Mystical Powers are on the page with what the
        account holds and save as the editor changes them; a number over 999999999, which the new day would refuse, is
        refused and changes nothing."""
        acctid = self.target(mysticskill=7, mysticuses=2)
        browser, page = self.edit_page(acctid)
        names, fields = self.save_fields(page, acctid)
        self.assertTrue(MYSTIC <= names)
        self.assertEqual(('7', '2'), tuple(dict(fields)[name] for name in ('mysticskill', 'mysticuses')))
        before = self.row(acctid)
        status = self.save(browser, page, acctid, {'mysticskill': '1000000000'})[1]
        self.assertEqual(400, status)
        self.assertEqual(before, self.row(acctid))
        browser, page = self.edit_page(acctid)
        path, status, page = self.save(browser, page, acctid, {'mysticskill': '999999999', 'mysticuses': '5'})
        self.assertEqual(200, status)
        row = self.row(acctid)
        self.assertEqual(('999999999', '5'), (row['mysticskill'], row['mysticuses']))

    # TESTS 2: saving ------------------------------------------------------------------------------------------------

    def test_an_unchanged_save_changes_nothing_and_a_one_field_change_stores_and_logs_it_alone(self):
        """TESTS 2: the form saved as shown leaves the account's row byte-identical and writes no change line ("No fields
        were changed"); then Yes chosen for "Has attacked another player" (pk, a yes/no choice) stores pk=1 and logs that
        change alone, every other column as it was. At cc15216 the yes/no fields were selects, with no Yes to choose."""
        acctid = self.target(gold=123, goldinbank=-40, marriedto=4294967295, clanjoindate=None, pk=0)
        before, logged = self.row(acctid), self.logged(acctid)
        browser, page = self.edit_page(acctid)
        path, status, page = self.save(browser, page, acctid)
        self.assertEqual(200, status)
        self.assertIn("No fields were changed in the user's record.", text(page))
        self.assertEqual(before, self.row(acctid))
        self.assertEqual(logged, self.logged(acctid))
        self.assertRegex(page, r"<input type='radio' name='pk' value='1'>")
        path, status, page = self.save(browser, page, acctid, {'pk': '1'})
        self.assertEqual(200, status)
        self.assertIn('1 fields in the user\'s record were updated.', text(page))
        after = self.row(acctid)
        self.assertEqual({'pk': '1'}, {k: v for k, v in after.items() if v != before[k]})
        new = self.logged(acctid)[len(logged):]
        self.assertEqual(1, len(new), new)
        self.assertTrue(new[0].endswith(' changed pk to 1'), new)

    # TESTS 3: tabs, labels and help ---------------------------------------------------------------------------------

    def test_each_tab_label_and_help_matches_the_evidence_table(self):
        """TESTS 3: the tabs, in order, are the evidence doc's; each row of each tab, in order, has the table's label and
        help, posts its field when the table says it can be edited and posts nothing when it says not. At cc15216 the tabs
        and labels were 1.1.2's ("Account info", "Character Name (Do NOT include ANY title information)")."""
        table = evidence_table()
        self.assertGreater(len(table), 60)
        # The Race row's help lists the races on offer (maintenance task 174, issue #281): Human, which the game provides, and the
        # race of each module that is on. The table's line is the four bundled ones, so they are on for this page and put back.
        race_modules = ('raceelf', 'racedwarf', 'racetroll')
        was = {row['modulename']: row['active'] for row in self.query(
            'SELECT modulename,active FROM modules WHERE modulename IN (?,?,?)', list(race_modules))}
        self.assertEqual(set(race_modules), set(was), 'the three race modules are installed')
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?,?)', list(race_modules))
        try:
            acctid = self.target()
            browser, page = self.edit_page(acctid)
        finally:
            for module, active in was.items():
                self.query('UPDATE modules SET active=? WHERE modulename=?', [active, module])
        tabs, rows = EditorRows.read(page)
        expected_tabs = list(dict.fromkeys(row['tab'] for row in table if row['tab'] != '(gone)'))
        self.assertEqual(expected_tabs, tabs)
        shown = [row for row in table if row['tab'] != '(gone)']
        self.assertEqual(len(shown), len(rows), [r['label'] for r in rows])
        for want, got in zip(shown, rows):
            with self.subTest(field=want['field']):
                self.assertEqual(want['tab'], tabs[got['tab'] - 1])
                self.assertEqual(want['label'], got['label'])
                self.assertEqual(want['help'], got['help'])
                if want['editable'] == 'No':
                    self.assertEqual(set(), got['names'])
                else:
                    self.assertEqual({want['field']}, got['names'])
        for old in ('Account info', 'Basic user info', 'Character Name (Do NOT include ANY title information)', 'Has user attacked in pvp?',
                    'Willing to participate in beta', 'Last Badguy', 'Superuser Flags'):
            self.assertNotIn(old, text(page))

    def test_the_staff_flags_row_has_one_help_line_as_every_other_row(self):
        """Maintenance task 22: the Staff flags row's first cell is its label and its one line of help (rz-form-help), as
        every other row's is, the rule the editor applies and what * means in it; no italic note. At 8750686 the rule and
        the * line were two italic notes under the label, and the row had no help line."""
        acctid = self.target()
        browser, page = self.edit_page(acctid)
        tabs, rows = EditorRows.read(page)
        flags = [row for row in rows if row['names'] == {'superuser'}]
        self.assertEqual(1, len(flags))
        self.assertEqual(('Staff flags', STAFF_FLAGS_HELP), (flags[0]['label'], flags[0]['help']))
        cell = re.search(r"<td[^>]*>\s*(Staff flags.*?)</td>", page, re.S)
        self.assertIsNotNone(cell)
        self.assertRegex(cell.group(1).strip(), r"\AStaff flags\s*<span class='rz-form-help'>[^<]+</span>\Z")
        self.assertNotIn('<i>', cell.group(1))

    def test_the_page_build_time_shows_in_readable_units(self):
        """Maintenance task 22: Records and stored values' Page build time shows the account's total in readable units, as
        Stats shows its totals (resurrection_readable_duration(), lib/dhms.php): 3,725.5 seconds as "1 hour 2 minutes",
        52.389 as "52.4 seconds", 0.358 as "358 ms". At 8750686 it showed the stored number of seconds, such as
        52.389142036438."""
        for seconds, shown in ((3725.5, '1 hour 2 minutes'), (52.38914203643799, '52.4 seconds'), (0.358, '358 ms')):
            with self.subTest(seconds=seconds):
                acctid = self.target(gentime=seconds, gentimecount=40)
                browser, page = self.edit_page(acctid)
                tabs, rows = EditorRows.read(page)
                row = next(row for row in rows if row['label'] == 'Page build time')
                cell = re.search(r"<td[^>]*>\s*Page build time\s*<span class='rz-form-help'>[^<]*</span>\s*</td>\s*<td[^>]*>(.*?)</td>", page, re.S)
                self.assertIsNotNone(cell, row)
                self.assertEqual(shown, text(cell.group(1)).strip())
                self.assertEqual(set(), row['names'])

    # TESTS 4: stored values -----------------------------------------------------------------------------------------

    def serialized(self, php):
        return self.php_eval('echo serialize(' + php + ');')

    def test_stored_values_show_decoded_read_only_and_markup_as_text(self):
        """TESTS 4: allowednavs, dragonpoints, bufflist, prefs, donationconfig, companions and badguy show as labelled
        text (a count of links, points by kind, each buff by name with its rounds left, each preference as name and
        value, each companion by name with its hitpoints, the foe by name and level), markup in them as text, colour codes
        taken out; none is a field that posts; the address says whether it is confirmed. At cc15216 each was a dump of
        its decoded array ("array(2) { 'shield' = ...}"), and an undecodable one its stored text."""
        navs = self.serialized('array_fill_keys(array_map(fn($i) => "page$i.php", range(1, 12)), true)')
        values = {
            'allowednavs': navs,
            'dragonpoints': self.serialized("['hp','hp','at']"),
            'bufflist': self.serialized("['shield'=>['name'=>'`!Holy <b>Shield</b>','rounds'=>3,'defmod'=>1.5,'schema'=>'module-test'],"
                                        "'blessing'=>['name'=>'`@Blessing','rounds'=>-1,'atkmod'=>1.1,'schema'=>'module-test']]"),
            'prefs': self.serialized("['language'=>'en','timeformat'=>'<i>markup</i>','emailonmail'=>'1']"),
            'donationconfig': self.serialized("['healer'=>'1']"),
            'companions': self.serialized("['m'=>['name'=>'`^Grizzled <i>Mercenary</i>','hitpoints'=>12,'maxhitpoints'=>20,'attack'=>5,'defense'=>4,"
                                          "'abilities'=>['fight'=>true,'defend'=>false,'heal'=>0,'magic'=>0]]]"),
            'badguy': self.serialized("['enemies'=>[['creatureid'=>7,'creaturename'=>'`2Forest Troll','creaturelevel'=>4,'creatureweapon'=>'Club',"
                                      "'creaturehealth'=>30,'creatureattack'=>6,'creaturedefense'=>5,'creaturegold'=>40,'creatureexp'=>50,"
                                      "'playerstarthp'=>60,'diddamage'=>0,'istarget'=>1]],'options'=>['type'=>'forest']]"),
        }
        acctid = self.target(**values)
        browser, page = self.edit_page(acctid)
        tabs, rows = EditorRows.read(page)
        by_label = {row['label']: row for row in rows}
        expected = {
            'Allowed links': ['12 links'],
            'Dragon points spent': ['Max hitpoints +5: 2 points', 'Attack +1: 1 point'],
            'Buffs': ['Holy <b>Shield</b>: 3 rounds left', 'Blessing: no round limit'],
            'Preferences': ['language: en', 'timeformat: <i>markup</i>', 'emailonmail: 1'],
            'Contributor point purchases': ['healer: 1'],
            'Companions': ['Grizzled <i>Mercenary</i>: 12 of 20 hitpoints'],
            'Fight in progress': ['Forest Troll, level 4 (forest fight)'],
            'Address confirmed': ['Confirmed: the player followed the link mailed to this address'],
        }
        for label, lines in expected.items():
            with self.subTest(label=label):
                self.assertEqual(lines, by_label[label]['values'])
                self.assertEqual(set(), by_label[label]['names'])
        self.assertIn('Holy &lt;b&gt;Shield&lt;/b&gt;: 3 rounds left', page)
        self.assertNotIn('<b>Shield</b>', page)
        self.assertNotIn('<i>Mercenary</i>', page)
        names, _ = self.save_fields(page, acctid)
        self.assertEqual(set(), names & set(STORED))
        for stored in values.values():
            self.assertNotIn(stored, page)

        # Values that do not decode: an object (never made) and text that is not serialized; a pending sign-up.
        broken = {'bufflist': 'O:8:"stdClass":0:{}', 'badguy': 'not serialized', 'prefs': 'a:1:{s:1:"x";O:8:"stdClass":0:{}}'}
        self.query('UPDATE accounts SET bufflist=?, badguy=?, prefs=?, emailvalidation=? WHERE acctid=?',
                   [broken['bufflist'], broken['badguy'], broken['prefs'], 'rz-pending', acctid])
        browser, page = self.edit_page(acctid)
        by_label = {row['label']: row for row in EditorRows.read(page)[1]}
        self.assertEqual([f"Unreadable ({len(broken['bufflist'])} bytes)"], by_label['Buffs']['values'])
        self.assertEqual([f"Unreadable ({len(broken['badguy'])} bytes)"], by_label['Fight in progress']['values'])
        self.assertEqual([f"Unreadable ({len(broken['prefs'])} bytes)"], by_label['Preferences']['values'])
        self.assertEqual(['Not confirmed: the sign-up is waiting for the player to follow its confirmation mail'], by_label['Address confirmed']['values'])
        for stored in broken.values():
            self.assertNotIn(stored, page)
        self.assertNotIn('stdClass', page)

    # TESTS 5: beta --------------------------------------------------------------------------------------------------

    def test_the_beta_field_is_gone_and_a_save_leaves_its_column(self):
        """TESTS 5: an account with beta=1: the form has no beta field; a save that changes the gold leaves beta 1; a save
        that posts beta anyway is refused and changes nothing. At cc15216 the form had "Willing to participate in beta"."""
        acctid = self.target(beta=1, gold=10)
        browser, page = self.edit_page(acctid)
        self.assertNotIn("name='beta'", page)
        self.assertNotIn('beta', {name for name in self.save_fields(page, acctid)[0]})
        before = self.row(acctid)
        status = self.save(browser, page, acctid, extra=[('beta', '0')])[1]
        self.assertEqual(400, status)
        self.assertEqual(before, self.row(acctid))
        browser, page = self.edit_page(acctid)
        path, status, page = self.save(browser, page, acctid, {'gold': '25'})
        self.assertEqual(200, status)
        after = self.row(acctid)
        self.assertEqual(('25', '1'), (after['gold'], after['beta']))

    # TESTS 6: phone width -------------------------------------------------------------------------------------------

    def test_at_390_every_row_stacks_and_long_values_wrap(self):
        """TESTS 6: what "no sideways scroll at 390" rests on: on a phone (the 600px breakpoint) each row of the form
        stacks, label over a full-width control; the stored values wrap anywhere, so a long link, buff name or preference
        never widens the page; the help is at most 60 characters wide; the yes/no choices wrap; and the editor's rows carry those classes. The
        browser check at 390 (each tab's scroll width) is in docs/MAINT21-20261204.md. At cc15216 none of the classes
        existed."""
        css = CSS.read_text()
        start = css.index('@media (max-width: 600px) {')
        phone = css[start:]
        self.assertIn('.rz-content table.rz-form-section, .rz-form-section > tbody, .rz-form-section > tbody > tr, .rz-form-section > tbody > tr > td {', phone)
        rules = dict(re.findall(r'(?m)^(\.rz-[\w-]+(?: > label)?|ul\.rz-stored-value) \{([^}]*)\}', css[:start]))
        self.assertIn('overflow-wrap: anywhere;', rules['.rz-stored-value'])
        self.assertIn('flex-wrap: wrap;', rules['.rz-yesno'])
        self.assertIn('min-height: var(--touch-target);', rules['.rz-yesno > label'])
        self.assertIn('max-width: 60ch;', rules['.rz-form-help'])
        acctid = self.target(allowednavs=self.serialized("['" + 'x' * 300 + ".php'=>true]"))
        browser, page = self.edit_page(acctid)
        self.assertGreaterEqual(page.count("class='rz-stored-value'"), 18)
        self.assertEqual(len(YES_NO) + len(IRONMAN_YES_NO), page.count("<span class='rz-yesno' role='radiogroup'"))
        self.assertGreaterEqual(page.count("<span class='rz-form-help'>"), 40)


if __name__ == '__main__':
    unittest.main()
