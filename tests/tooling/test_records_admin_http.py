"""Game and Records over HTTP (Maintenance task 17; docs/MAINT17-20261203.md).

Direction B's seventh step (docs/MAINT8A-20261201.md, sections 3 and 5): Modules opens on the installed modules, its
categories and the modules not installed a filter on the page, its counts in the singular where they are one, its row
actions named buttons, Deactivate and Uninstall asking first (Uninstall naming what is lost), and a module's Settings page
linking back to Modules; the Game log's categories, a find and a date range work together, paged, with the old addresses;
Stats shows readable times and sizes, one entry for its totals and a sign-in table with header cells and a caption;
Referring sites shows readable ages and explains Rebuild Sites, which asks first; Untranslated texts says plainly that
nothing waits; the translator's T links show only once turned on, for that session; a translator's Staff home names what
the flag opens. Then the text sweep: the drink editor's "Drunkenness", the Message of the day's forms' link back, the title
editor's reset in plain words that asks first, and the mount form without its stray "Mount Editor:" line.

These tests take the staff member's path: they sign in through the home page's form, press the village's Staff home link
and the page's own links, submit the page's own forms (a GET form as a browser sends it, every field in its query), and
follow every redirect by its Location header. Each fails at 3ae7b2b.

They borrow test_staff_home_http.py's fixture and path helpers (taken from its class by name, so that none of its tests
runs twice), as test_world_admin_http.py does: the server runs on a symlinked copy of the tree with its own configuration
file, on the installed test database the shard's install left, with mail going to a capture. The synthetic rows carry the
class's marker, or belong to the class's accounts, and are removed; the modules a test changes are put back as they were.

Maintenance task 18 (docs/MAINT18-20261204.md) added the tests under "Maintenance task 18" below, each failing at 09a380e:
the list's bulk Deactivate and Uninstall ask first on a page from the server, naming every chosen module (and what
Uninstall loses), with nothing changed until the question is answered; an https:// referer from another site is recorded
and grouped under its site, Rebuild Sites reads both schemes, and a same-site referer is still not recorded; Stats' views
named in plain words; the Game log's ages in the words Referring sites uses; and the drinks module's "Drunkenness" in the
user editor.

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
import unittest
import urllib.error
import urllib.parse
import urllib.request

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

MEGA, TRANSLATOR = 'RecordsMega', 'RecordsTranslator'
MARKER = 'r17-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
# The modules these tests change, each put back as it was: the two whose questions they read (Dag's bounties, with its
# own uninstall step; the drinks, deactivated and activated again) and the one whose editor they open.
MODULES = ('dag', 'drinks')
# Every Game and Records page this task made over, by the entry it is under: (entry, account, the links pressed from Staff
# home). Settings, Web maintenance and Account mail are test_game_settings_http.py's.
PAGES = [('Modules', MEGA, ['staff/modules.php']), ('Modules', MEGA, ['staff/modules.php', 'staff/modules.php?cat=Inn']),
         ('Modules', MEGA, ['staff/modules.php', 'staff/modules.php?show=uninstalled']), ('Game log', MEGA, ['staff/gamelog.php']),
         ('Stats', MEGA, ['staff/stats.php']), ('Stats', MEGA, ['staff/stats.php', 'staff/stats.php?op=referers']),
         ('Stats', MEGA, ['staff/stats.php', 'staff/stats.php?op=graph']), ('Referring sites', MEGA, ['staff/referers.php']),
         ('Untranslated texts', TRANSLATOR, ['staff/untranslated.php']), ('Untranslated texts', TRANSLATOR, ['staff/untranslated.php', 'staff/untranslated.php?op=list'])]
LIST = re.compile(r"\A<caption>[^<]+</caption><thead><tr class='trhead'>(?:<th scope='col'>.*?</th>)+</tr></thead>", re.S)
GAMELOG_DAYS = ('2025-03-01', '2025-03-02', '2025-03-03')

tables, one_table, content, cell_text = players.tables, players.one_table, players.content, players.cell_text


class RecordsAdminHttpTests(game_clock.ClockPinned):
    # The staff home tests' helpers, borrowed by name: no module-level name holds their class, so its tests are not
    # collected here.
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, server_time, count = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.server_time, home.StaffHomeHttpTests.count
    press = players.PlayersAdminHttpTests.press
    submit = players.PlayersAdminHttpTests.submit

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-records-')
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
            cls.flags = f = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            single = 0
            for value in f.values():
                if value & (value - 1) == 0:
                    single |= value
            # Every staff flag but the translator's, whose T links would stand beside every label; the translator alone.
            every = single & ~(f['SU_DOESNT_GIVE_GROTTO'] | f['SU_ANYONE_CAN_SET'] | f['SU_IS_TRANSLATOR'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: int(row['active']) for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?,?)', list(MODULES))}
            if sorted(cls.modules) != sorted(MODULES):
                raise AssertionError('the installed test database lacks ' + ', '.join(sorted(set(MODULES) - set(cls.modules))))
            cls.accounts = {}
            for login, flags in ((MEGA, every), (TRANSLATOR, f['SU_IS_TRANSLATOR'])):
                cls.accounts[login] = cls.make_account(login, flags)
            # The translator translates into English, the language the game ships in.
            cls.query('UPDATE accounts SET prefs=? WHERE acctid=?', ['a:1:{s:8:"language";s:2:"en";}', cls.accounts[TRANSLATOR]])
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

    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']

    @classmethod
    def remove_rows(cls):
        """Removes every synthetic row the class made that is not one of its accounts: they all carry MARKER."""
        like = '%' + MARKER + '%'
        cls.query('DELETE FROM gamelog WHERE message LIKE ? OR category LIKE ?', [like, like])
        cls.query('DELETE FROM referers WHERE uri LIKE ?', [like])
        cls.query('DELETE FROM modules WHERE modulename LIKE ?', ['records%'])
        cls.query('DELETE FROM untranslated WHERE intext LIKE ?', [like])
        cls.query('DELETE FROM translations WHERE outtext LIKE ?', [like])
        cls.query('DELETE FROM module_userprefs WHERE modulename=? AND setting=?', ['dag', MARKER[:20]])

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        try:
            self.remove_rows()
            for name, active in self.modules.items():
                self.query('UPDATE modules SET active=? WHERE modulename=?', [active, name])
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # Paths -----------------------------------------------------------------------------------------------------------

    def staff_page(self, chain, login=MEGA):
        """Signs a staff member in, presses Staff home, then each link of `chain` in turn: (browser, page)."""
        browser, village = self.sign_in(login)
        path, status, page = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual(200, status)
        for address in chain:
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status, f'{address}: ' + text(page)[:300])
        return browser, page

    def again(self, browser, page, chain):
        """Staff home by the shell's entry on `page`, then each link of `chain`: the last page."""
        path, status, page = self.press(browser, page, 'staff/superuser.php')
        for address in chain:
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status, address)
        return page

    def chips(self, page):
        """The filter's chips: [(address, name, chosen)]."""
        return [(html.unescape(m[1]), html.unescape(m[3]), bool(m[2])) for m in
                re.finditer(r"<a class='rz-filter-chip' href=\"([^\"]*)\"( aria-current='true')?>([^<]*)</a>", page)]

    def get_form(self, browser, page, match, changes=None):
        """Submits the page's one GET form whose action `match` accepts as a browser does, every field in the query:
        the final hop's (path, status, body)."""
        action, fields = self.form(page, match)
        fields.update(changes or {})
        # A GET form's fields replace its action's query, as a browser sends them.
        hops = self.follow(browser, action.split('?')[0] + '?' + urllib.parse.urlencode(list(fields.items())))
        return hops[-1][0], hops[-1][1], hops[-1][3]

    def summary(self, page):
        found = re.findall(r"<p class='rz-admin-summary'>([^<]*)</p>", page)
        return [html.unescape(line) for line in found]

    # TESTS 8: every Game and Records page ----------------------------------------------------------------------------

    def test_every_game_and_records_page_is_a_staff_list_titled_as_its_entry(self):
        """TESTS 8: a crawl of every Game and Records page this task made over, each reached by its links: every table
        that is not a form's layout is a staff list with a caption and header cells (th scope="col"), no row action is
        bracketed text, buttons and forms sit only in the Actions column (the last), and the page's title is the name of
        the entry it is under, marked in the navigation."""
        self.query("INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,0)", [f'Crawled {MARKER}', 'records', self.server_time()])
        self.query("INSERT INTO referers (uri,count,last,site,dest,ip) VALUES (?,1,?,?,'home.php','192.0.2.17')",
                   [f'http://{MARKER}.example/crawl', self.server_time(-600), f'{MARKER}.example'])
        self.query("INSERT INTO untranslated (intext,language,namespace) VALUES (?,?,?)", [f'Crawled text {MARKER}', 'en', 'records'])
        visited = []
        for entry, login, chain in PAGES:
            browser, page = self.staff_page(chain[:-1], login)
            path, status, page = self.press(browser, page, chain[-1])
            if chain[-1] == 'staff/untranslated.php?op=list':
                path, status, page = self.get_form(browser, page, lambda target: target == 'staff/untranslated.php?op=list', {'ns': 'records'})
            self.assertEqual(200, status)
            with self.subTest(page=chain[-1]):
                self.assertEqual(entry, shell.title(page))
                self.assertEqual([entry], [e[2] for e in shell.staff_nav(page) if e[5]])
                part = content(page)
                lists = 0
                for t in re.finditer(r'<table(?P<attrs>[^>]*)>(?P<inner>.*?)</table>', part, re.S):
                    self.assertIn("class='rz-admin-table", t['attrs'], t.group(0)[:200])
                    self.assertRegex(t['inner'], LIST)
                    lists += 1
                # Untranslated texts' landing page is one text and its translation, a form with no list.
                self.assertEqual(0 if chain[-1] == 'staff/untranslated.php' else 1, min(lists, 1), chain[-1])
                for found in tables(page):
                    heads = [label for label, _ in found['heads']]
                    if 'Actions' in heads:
                        self.assertEqual('Actions', heads[-1], found['caption'])
                    for row in found['rows']:
                        for label, inner in row.items():
                            if label != 'Actions':
                                self.assertNotRegex(inner, r'<(?:button|form)\b', label)
                                self.assertNotRegex(inner, r'>(?:Edit|Del|Delete|Activate|Deactivate|Install|Uninstall|Reinstall|Settings|Translate)</a>', label)
                for bracket in re.findall(r'\[[^\]]{0,40}\]', text(part)):
                    self.assertFalse(re.search(r'\b(Edit|Del|Delete|Activate|Deactivate|Install|Uninstall|Reinstall|Settings|Translate|Return)\b', bracket), bracket)
                self.assertNotRegex(part, r'>\s*\[\s*<(?:a|input|button|form)\b')
                visited.append(chain[-1])
        self.assertEqual(len(PAGES), len(visited))

    # TESTS 2: Modules ----------------------------------------------------------------------------------------------

    def test_modules_opens_on_the_installed_modules_counting_one_module_in_the_singular(self):
        """TESTS 2: Modules opens on every installed module, active and inactive, in one list grouped by category; the
        filter's first chip, All installed, is chosen and names their number, each category's chip names its own, one as
        "1 module"; the modules not installed are the last chip. A category with one module says so in the singular."""
        self.query("INSERT INTO modules (modulename,formalname,description,moduleauthor,active,filename,installdate,installedby,filemoddate,category,infokeys,version,download)"
                   " VALUES ('records17fixture',?,'','Records',0,'records17fixture.php',NOW(),'Records',NOW(),?,'||','1.0','')",
                   [f'Records {MARKER}', f'Records {MARKER}'])
        # A fresh install's modules are all inactive: one is turned on (put back by tearDown).
        self.query('UPDATE modules SET active=1 WHERE modulename=?', ['drinks'])
        installed = self.count('SELECT COUNT(*) AS n FROM modules')
        active = self.count('SELECT COUNT(*) AS n FROM modules WHERE active=1')
        browser, page = self.staff_page(['staff/modules.php'])
        chips = self.chips(page)
        self.assertEqual(('staff/modules.php', f'All installed ({installed} modules)', True), chips[0])
        self.assertIn((f'staff/modules.php?cat={urllib.parse.quote("Records " + MARKER)}', f'Records {MARKER} (1 module)', False), chips)
        self.assertRegex(chips[-1][1], r'\ANot installed \([0-9]+ modules?\)\Z')
        self.assertEqual(('staff/modules.php?show=uninstalled', False), (chips[-1][0], chips[-1][2]))
        found = one_table(self, page)
        self.assertEqual('Installed modules, by category and name', found['caption'])
        self.assertEqual(installed, len(found['rows']))
        self.assertEqual(['Module', 'Category', 'Status', 'Author', 'Installed', 'Actions'], [label for label, _ in found['heads']])
        self.assertIn(f'{installed} modules installed: {active} active, {installed - active} inactive.', self.summary(page))
        self.assertEqual({'Active', 'Inactive'}, {cell_text(row['Status']) for row in found['rows']})
        self.assertIn(f'Records {MARKER}', found['groups'])
        # The 1.1.2 lists' navigation links are gone: the categories and the modules not installed are the filter.
        self.assertFalse([n for n in shell.page_links(page) if n['address'].startswith('modules.php')])
        path, status, page = self.press(browser, page, f'staff/modules.php?cat={urllib.parse.quote("Records " + MARKER)}')
        self.assertIn(f'1 module in Records {MARKER}: 0 active, 1 inactive.', self.summary(page))
        path, status, page = self.press(browser, page, 'staff/modules.php?show=uninstalled')
        self.assertEqual(200, status)
        self.assertTrue(one_table(self, page)['caption'].startswith('Modules not installed, by file name'))
        self.assertIn(('staff/modules.php?show=uninstalled', chips[-1][1], True), self.chips(page))

    def test_deactivate_and_uninstall_ask_first_and_uninstall_says_what_is_lost(self):
        """TESTS 2: each installed module's actions are named buttons and links in its Actions cell. Deactivate opens a
        question and changes nothing until its button is pressed; Uninstall opens a question that names, with counts,
        what uninstalling deletes (the settings, every player's preferences, its preferences on other things, its hooks)
        and what the module's own uninstall step does (Dag's: the bounty table), says it cannot be undone and offers
        Deactivate instead; its Cancel goes back to the module's category and nothing was deleted."""
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', list(MODULES))
        self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('dag',?,?,'1')", [MARKER[:20], self.accounts[MEGA]])
        browser, page = self.staff_page(['staff/modules.php'])
        rows = {re.search(r"<span class='rz-cell-note'>([a-z0-9_]+)</span>", row['Module']).group(1): row for row in one_table(self, page)['rows']}
        actions = text(rows['drinks']['Actions']).split()
        self.assertEqual(['Deactivate', 'Reinstall', 'Uninstall', 'Settings'], actions)
        self.assertRegex(rows['drinks']['Actions'], r"<form method='POST' action=\"staff/modules\.php\?op=reinstall&amp;module=drinks&amp;cat=Inn\">.*<button type='submit'>Reinstall</button>")
        # Deactivate asks first.
        path, status, question = self.press(browser, page, 'staff/modules.php?op=deactivate&module=drinks&cat=Inn')
        self.assertEqual(200, status)
        self.assertIn('<h2 id=\'rz-module-confirm-title\'>Deactivate this module?</h2>', question)
        self.assertIn('Players stop seeing it at once', text(question))
        self.assertEqual(1, self.count("SELECT active AS n FROM modules WHERE modulename='drinks'"))
        path, status, done = self.submit(browser, question, lambda target: target == 'staff/modules.php?op=deactivate&module=drinks&cat=Inn')
        self.assertEqual(200, status)
        self.assertEqual(0, self.count("SELECT active AS n FROM modules WHERE modulename='drinks'"))
        # Uninstall asks first, and says exactly what is lost.
        counts = {name: self.count(sql, ['dag']) for name, sql in (
            ('settings', 'SELECT COUNT(*) AS n FROM module_settings WHERE modulename=?'),
            ('prefs', 'SELECT COUNT(*) AS n FROM module_userprefs WHERE modulename=?'),
            ('players', 'SELECT COUNT(DISTINCT userid) AS n FROM module_userprefs WHERE modulename=?'),
            ('objprefs', 'SELECT COUNT(*) AS n FROM module_objprefs WHERE modulename=?'),
            ('hooks', 'SELECT (SELECT COUNT(*) FROM module_hooks WHERE modulename=?) + (SELECT COUNT(*) FROM module_event_hooks WHERE modulename=\'dag\') AS n'))}
        bounties = self.count('SELECT COUNT(*) AS n FROM bounty')
        page = self.again(browser, done, ['staff/modules.php'])
        path, status, question = self.press(browser, page, 'staff/modules.php?op=uninstall&module=dag&cat=Inn')
        self.assertEqual(200, status)
        words = text(question)
        plural = lambda n, one, many: f'{n:,} {one if n == 1 else many}'  # noqa: E731
        for line in ('Uninstall this module?', 'Dag Durnick Bounties (dag)', 'Uninstalling deletes, for good:',
                     f"Its settings: {plural(counts['settings'], 'stored value', 'stored values')}.",
                     f"Every player's preferences for it: {plural(counts['prefs'], 'value', 'values')} for {plural(counts['players'], 'account', 'accounts')}.",
                     f"Its preferences on mounts, creatures and other things: {plural(counts['objprefs'], 'value', 'values')}.",
                     f"Its {plural(counts['hooks'], 'hook', 'hooks')} and its entry in this list.",
                     f'Its own uninstall step deletes the bounty table: every bounty, open or closed ({bounties:,} now).',
                     'This cannot be undone: installing it again starts it with its default settings. To take it out of the game for a while and keep all of this, deactivate it instead.'):
            self.assertIn(line, words)
        self.assertGreaterEqual(counts['prefs'], 1)
        self.assertIn('<button type=\'submit\' class=\'button\'>Uninstall Dag Durnick Bounties</button>', question)
        before = (counts, bounties, self.count("SELECT COUNT(*) AS n FROM modules WHERE modulename='dag'"))
        path, status, back = self.press(browser, question, 'staff/modules.php?cat=Inn')
        self.assertEqual(200, status)
        self.assertIn(('staff/modules.php?cat=Inn', 'Inn (' + str(self.count("SELECT COUNT(*) AS n FROM modules WHERE category='Inn'")) + ' modules)', True), self.chips(back))
        self.assertEqual(before[2], 1)
        self.assertEqual(before[1], self.count('SELECT COUNT(*) AS n FROM bounty'))
        self.assertEqual(counts['settings'], self.count("SELECT COUNT(*) AS n FROM module_settings WHERE modulename='dag'"))

    def test_a_modules_settings_open_its_settings_page_which_links_back_to_modules(self):
        """TESTS 2: a module's Settings, pressed in its row, opens its settings page (titled Settings, under Settings),
        which names the module and links back to the module's category on Modules."""
        browser, page = self.staff_page(['staff/modules.php'])
        path, status, settings = self.press(browser, page, 'staff/configuration.php?op=modulesettings&module=dag')
        self.assertEqual(200, status)
        self.assertEqual('Settings', shell.title(settings))
        self.assertIn('Settings of the module Dag Durnick Bounties.', text(settings))
        self.assertIn('<a class="button" href="staff/modules.php?cat=Inn">Back to Modules</a>', settings)
        path, status, back = self.press(browser, settings, 'staff/modules.php?cat=Inn')
        self.assertEqual((200, 'Modules'), (status, shell.title(back)))
        self.assertIn(('staff/modules.php?cat=Inn', True), [(href, chosen) for href, _, chosen in self.chips(back)])

    # TESTS 3: the Game log ------------------------------------------------------------------------------------------

    def gamelog_rows(self):
        """180 entries in one category over three days (every other one holding the find), five in another, one by the
        game, one by an account deleted since, one holding markup: {i: (date, message)}."""
        category = f'records-{MARKER}'
        made, values, parameters = {}, [], []
        for i in range(180):
            day = GAMELOG_DAYS[i % 3]
            when = f'{day} {10 + i // 60:02d}:{i % 60:02d}:00'
            message = f'Entry {i:03d} {MARKER}' + (f' needle-{MARKER}' if i % 2 == 0 else '')
            who = 0 if i == 3 else 2147480000 if i == 6 else self.accounts[MEGA]
            values.append('(?,?,0,?,?)')
            parameters += [message, category, when, who]
            made[i] = (when, message)
        for i in range(5):
            values.append('(?,?,0,?,?)')
            parameters += [f'Other {i} {MARKER}' if i else f'<b>Bold</b> & `4red`0 {MARKER}', f'other-{MARKER}', '2025-03-04 12:00:00', 0]
        self.query('INSERT INTO gamelog (message,category,filed,date,who) VALUES ' + ','.join(values), parameters)
        return made

    def entries(self, page):
        """The listed entries holding MARKER: [(time, category, entry, by)]."""
        return [(cell_text(row['Time']), cell_text(row['Category']), cell_text(row['Entry']), cell_text(row['By']))
                for row in one_table(self, page)['rows'] if MARKER in cell_text(row['Entry'])]

    def test_the_game_log_filters_by_category_find_and_dates_alone_and_together_paged(self):
        """TESTS 3: the Game log's categories are a filter on the page, each chip naming its count; the find and the date
        range are a GET form; each works alone and together with the others, paged by 50 with the filters kept; the
        old addresses (cat=, start=) still work."""
        made = self.gamelog_rows()
        category = f'records-{MARKER}'
        browser, page = self.staff_page(['staff/gamelog.php'])
        chip = (f'staff/gamelog.php?cat={urllib.parse.quote(category)}', f'{category} (180)', False)
        self.assertIn(chip, self.chips(page))
        self.assertEqual(('staff/gamelog.php', True), self.chips(page)[0][::2])
        self.assertEqual('All (', self.chips(page)[0][1][:5])
        # The category alone, paged.
        path, status, page = self.press(browser, page, chip[0])
        self.assertEqual(200, status)
        self.assertEqual(f'Game log entries in {category}, newest first', one_table(self, page)['caption'])
        self.assertIn('180 entries match; showing 1 to 50 (page 1 of 4).', self.summary(page))
        listed = self.entries(page)
        self.assertEqual([made[i][1] for i in sorted(made, key=lambda i: (made[i][0], i), reverse=True)][:50], [e[2] for e in listed])
        path, status, page2 = self.press(browser, page, f'staff/gamelog.php?cat={urllib.parse.quote(category)}&start=50')
        self.assertIn('180 entries match; showing 51 to 100 (page 2 of 4).', self.summary(page2))
        # The find alone (the category cleared by its chip), then the dates alone.
        path, status, page = self.press(browser, page2, 'staff/gamelog.php')
        path, status, found = self.get_form(browser, page, lambda target: target == 'staff/gamelog.php', {'q': f'needle-{MARKER}'})
        self.assertEqual(200, status)
        self.assertEqual(f'Game log entries, containing "needle-{MARKER}", newest first', one_table(self, found)['caption'])
        self.assertIn('90 entries match; showing 1 to 50 (page 1 of 2).', self.summary(found))
        self.assertTrue(all('needle-' + MARKER in e[2] for e in self.entries(found)))
        self.assertIn((f'staff/gamelog.php?cat={urllib.parse.quote(category)}&q={urllib.parse.quote("needle-" + MARKER)}', f'{category} (90)', False), self.chips(found))
        path, status, dated = self.get_form(browser, found, lambda target: target == 'staff/gamelog.php', {'q': '', 'from': '2025-03-02', 'to': '2025-03-02'})
        self.assertEqual('Game log entries, from 2025-03-02 to 2025-03-02, newest first', one_table(self, dated)['caption'])
        days = {e[0] for e in self.entries(dated)}
        self.assertEqual(50, len(self.entries(dated)))
        self.assertTrue(all(row.startswith('Sunday, March 2, 2025') for row in one_table(self, dated)['groups']), one_table(self, dated)['groups'][:3])
        self.assertTrue(days)
        # All three together, paged, each kept on the next page.
        path, status, page = self.press(browser, dated, chip[0] + '&from=2025-03-02&to=2025-03-02')
        path, status, together = self.get_form(browser, page, lambda target: target == 'staff/gamelog.php',
                                               {'q': f'needle-{MARKER}', 'from': '2025-03-02', 'to': '2025-03-01'})
        expected = [i for i in made if i % 2 == 0 and i % 3 in (0, 1)]
        self.assertEqual(f'Game log entries in {category}, containing "needle-{MARKER}", from 2025-03-01 to 2025-03-02, newest first', one_table(self, together)['caption'])
        self.assertIn(f'{len(expected)} entries match; showing 1 to 50 (page 1 of 2).', self.summary(together))
        address = f'staff/gamelog.php?cat={urllib.parse.quote(category)}&q={urllib.parse.quote("needle-" + MARKER)}&from=2025-03-01&to=2025-03-02&start=50'
        path, status, last = self.press(browser, together, address)
        self.assertIn(f'{len(expected)} entries match; showing 51 to {len(expected)} (page 2 of 2).', self.summary(last))
        shown = [e[2] for e in self.entries(together) + self.entries(last)]
        self.assertEqual(sorted(made[i][1] for i in expected), sorted(shown))
        # Clear the find and dates keeps the category.
        path, status, cleared = self.press(browser, last, f'staff/gamelog.php?cat={urllib.parse.quote(category)}')
        self.assertIn('180 entries match; showing 1 to 50 (page 1 of 4).', self.summary(cleared))
        # 1.1.2's addresses, typed or bookmarked: the category, the first entry shown, the Refresh link's start=0.
        for old, line in ((f'staff/gamelog.php?cat={urllib.parse.quote(category)}', '180 entries match; showing 1 to 50 (page 1 of 4).'),
                          (f'staff/gamelog.php?cat={urllib.parse.quote(category)}&start=150', '180 entries match; showing 151 to 180 (page 4 of 4).'),
                          ('staff/gamelog.php?start=0', None)):
            status, _, body = browser.request(old)
            self.assertEqual(200, status, old)
            if line:
                self.assertIn(line, self.summary(body))
        # Values the page does not take are refused.
        for bad in ('staff/gamelog.php?from=2025-02-30', 'staff/gamelog.php?start=-1', 'staff/gamelog.php?q=' + 'x' * 101, 'staff/gamelog.php?to=yesterday'):
            self.assertEqual(400, browser.request(bad)[0], bad)

    def test_the_game_log_names_every_actor_and_shows_markup_as_text(self):
        """TESTS 3: an entry no account wrote says "The game" and one by an account deleted since says so with its
        number, never 1.1.2's "( )"; an entry holding markup shows it as text, its colour codes kept."""
        self.gamelog_rows()
        browser, page = self.staff_page(['staff/gamelog.php'])
        path, status, page = self.press(browser, page, f'staff/gamelog.php?cat={urllib.parse.quote("other-" + MARKER)}')
        path, status, page = self.press(browser, page, 'staff/gamelog.php?cat=' + urllib.parse.quote(f'records-{MARKER}'))
        path, status, page = self.press(browser, page, 'staff/gamelog.php?cat=' + urllib.parse.quote(f'records-{MARKER}') + '&start=150')
        by = {e[2].split(' ')[1]: e[3] for e in self.entries(page)}
        self.assertEqual('The game', by['003'])
        self.assertEqual('Account 2147480000 (deleted)', by['006'])
        self.assertEqual(f'Farmboy {MEGA}', by['000'])
        self.assertNotIn('( )', text(content(page)))
        path, status, page = self.press(browser, page, f'staff/gamelog.php?cat={urllib.parse.quote("other-" + MARKER)}')
        self.assertNotIn('<b>Bold</b>', page)
        self.assertIn("&lt;b&gt;Bold&lt;/b&gt; &amp; <span class='colDkRed'>red</span>", page)
        self.assertNotIn('( )', text(content(page)))

    # TESTS 4: Stats -----------------------------------------------------------------------------------------------

    def test_stats_reads_in_units_with_one_entry_for_its_totals_and_a_sign_in_table(self):
        """TESTS 4: Stats' totals read in units (a time in seconds or minutes, a size in KB or MB), not 1.1.2's
        "0d0h0m0.06s" and bytes; its three views are one filter on the page, the totals the landing page itself, so no
        link opens the same page twice (staff/stats.php?op=stats still opens it); the sign-in table has a caption and header
        cells."""
        browser, page = self.staff_page([])
        # The totals as they stand before Stats is opened: each request adds its own time and size when it ends.
        row = self.query('SELECT SUM(gentimecount) AS c, SUM(gentime) AS t, SUM(gensize) AS s FROM accounts')[0]
        path, status, page = self.press(browser, page, 'staff/stats.php')
        self.assertEqual(200, status)
        # Maintenance task 18: the views named in plain words, as the rest of the game names them (1.1.2's "Totals &
        # Averages", "Top Referers" and "Logon Graph"), at the same addresses.
        self.assertEqual([('staff/stats.php', 'Totals and averages', True), ('staff/stats.php?op=referers', 'Top referring players', False),
                          ('staff/stats.php?op=graph', 'Last sign-ins by day', False)], self.chips(page))
        self.assertFalse([n for n in shell.page_links(page) if n['address'].startswith('stats.php')])
        found = one_table(self, page)
        self.assertEqual('Totals and averages for the accounts that exist now', found['caption'])
        values = {cell_text(line['Measure']): cell_text(line['Value']) for line in found['rows']}
        expected = json.loads(self.php_eval("require getenv('ROOT') . '/lib/dhms.php'; $c=" + str(int(row['c'])) + "; $t=" + str(float(row['t'])) + "; $s=" + str(float(row['s']))
                                            + "; echo json_encode([resurrection_readable_duration($t), resurrection_readable_size($s), resurrection_readable_duration($t/$c), resurrection_readable_size($s/$c)]);"))
        self.assertEqual(expected, [values['Total page generation time'], values['Total page generation size'],
                                    values['Average page generation time'], values['Average page generation size']])
        for value in expected[::2]:
            self.assertRegex(value, r'\A[0-9.,]+ (?:ms|seconds?|minutes?|hours?|days?)(?: [0-9,]+ (?:seconds?|minutes?|hours?))?\Z')
            self.assertNotRegex(value, r'[0-9]d[0-9]+h')
        for value in expected[1::2]:
            self.assertRegex(value, r'\A[0-9.,]+ (?:bytes?|KB|MB|GB|TB)\Z')
        # 1.1.2's address for the totals, from a link a module or a saved page may still carry: the navigation filter
        # opened for it, as the project's other tests of a typed address do, it opens the same totals.
        address = 'staff/stats.php?op=stats'
        key = address.removeprefix('staff/')  # the stored links are kept by page key
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:' + str(len(key)) + ':"' + key + '";b:1;}', self.accounts[MEGA]])
        status, _, old = browser.request(address)
        self.assertEqual(200, status)
        self.assertEqual(found['caption'], one_table(self, old)['caption'])
        path, status, graph = self.press(browser, old, 'staff/stats.php?op=graph')
        found = one_table(self, graph)
        self.assertEqual('Accounts by the day they last signed in, newest first, with the running total', found['caption'])
        self.assertEqual(['Date', 'Accounts', 'Running total'], [label for label, _ in found['heads']])
        self.assertNotIn('Date accounts last logged on', text(graph))

    # TESTS 5: Referring sites ---------------------------------------------------------------------------------------

    def test_referring_sites_reads_ages_and_rebuild_explains_itself_and_asks_first(self):
        """TESTS 5: Referring sites shows each address's age in words ("3 hours 2 minutes ago"), its site's line the same;
        a line says what Rebuild Sites does; Rebuild Sites, which rewrites every row's site, opens a question that changes
        nothing, and its button rebuilds."""
        self.query("INSERT INTO referers (uri,count,last,site,dest,ip) VALUES (?,4,?,?,'home.php','192.0.2.17')",
                   [f'http://{MARKER}.example/forum', self.server_time(-(3 * 3600 + 150)), f'stale-{MARKER}'])
        browser, page = self.staff_page(['staff/referers.php'])
        line = ("Rebuild Sites works out each stored address's site again (the part after http:// or https:// up to the first slash, as this "
                "list groups them) and writes it to every row. No count, address, destination or date changes.")
        self.assertIn(line, text(page))
        found = [t for t in tables(page) if t['caption'].startswith('Referring sites, up to 100')]
        self.assertEqual(1, len(found))
        rows = [(group, row) for group, row in zip(found[0]['groups'], found[0]['rows']) if MARKER in cell_text(row['Address'])]
        self.assertEqual(1, len(rows))
        group, row = rows[0]
        self.assertEqual('3 hours 2 minutes ago', cell_text(row['Last seen']))
        self.assertEqual(f'stale-{MARKER}: 4 visits, last seen 3 hours 2 minutes ago', group)
        path, status, question = self.press(browser, page, 'staff/referers.php?op=rebuild')
        self.assertEqual(200, status)
        stored = self.count('SELECT COUNT(*) AS n FROM referers')
        self.assertIn(f"Rebuild the sites of {stored:,} stored addresses?" if stored != 1 else 'Rebuild the site of 1 stored address?', text(question))
        self.assertIn(line, text(question))
        self.assertEqual(f'stale-{MARKER}', self.query('SELECT site FROM referers WHERE uri=?', [f'http://{MARKER}.example/forum'])[0]['site'])
        path, status, done = self.submit(browser, question, lambda target: target == 'staff/referers.php?op=rebuild')
        self.assertEqual(200, status)
        self.assertEqual(f'{MARKER}.example', self.query('SELECT site FROM referers WHERE uri=?', [f'http://{MARKER}.example/forum'])[0]['site'])

    # TESTS 6: the translator ----------------------------------------------------------------------------------------

    def test_t_links_show_only_once_turned_on_for_that_session(self):
        """TESTS 6: a translator's pages show no T link until the switch on Staff home (a POST with its token) turns them
        on; then Staff home and Untranslated texts show them, the translation tool a T link opens still saves, and the
        switch on Untranslated texts turns them off. A new sign-in starts with them off. A translator's Staff home names
        what the flag opens and shows the switch, in place of "Nothing here"."""
        browser, village = self.sign_in(TRANSLATOR)
        self.assertNotIn('staff/translatortool.php', village)
        path, status, staffhome = self.press(browser, village, 'staff/superuser.php')
        self.assertNotIn('staff/translatortool.php', staffhome)
        self.assertNotIn('Nothing here for your staff flags', text(staffhome))
        for words in ('Your translator flag opens two things:', 'Untranslated texts', 'The translation tool: a T link beside each text on every page opens it',
                      'T links are off.', 'Turn T links on'):
            self.assertIn(words, text(staffhome))
        self.assertIn(('Untranslated texts', 'staff/untranslated.php'), [(text(label).strip(), html.unescape(href)) for href, label in
                                                                    re.findall(r'<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>', content(staffhome), re.S)])
        # The switch is a POST with its token; a GET or a forged token changes nothing.
        action, fields = self.form(staffhome, lambda target: target == 'staff/superuser.php?op=tlinks')
        self.assertEqual(['action_token', 'csrf_token', 'links'], sorted(fields))
        self.assertEqual('on', fields['links'])
        self.assertEqual(403, browser.request(action, {**fields, 'csrf_token': '0' * 64})[0])
        hops = self.follow(browser, action, fields)
        self.assertEqual(['staff/superuser.php?op=tlinks', 'staff/superuser.php'], [hop[0] for hop in hops])
        on = hops[-1][3]
        self.assertIn('T links are on.', text(on))
        self.assertRegex(on, r"<a href='staff/translatortool\.php\?u=[^']+' class='t(?:hot)?'>T</a>")
        path, status, untranslated = self.press(browser, on, 'staff/untranslated.php')
        self.assertIn('staff/translatortool.php?u=', untranslated)
        # The tool a T link opens works as before: it saves a translation.
        tool = html.unescape(re.search(r"<a href='(staff/translatortool\.php\?u=[^']+)'", untranslated).group(1))
        hops = self.follow(browser, tool)
        self.assertEqual(200, hops[-1][1])
        action, fields = self.form(hops[-1][3], lambda target: target == 'staff/translatortool.php?op=save')
        hops = self.follow(browser, action, {**fields, 'trans': f'Translated {MARKER}'})
        self.assertIn(hops[-1][1], (200,))
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM translations WHERE outtext=?', [f'Translated {MARKER}']))
        self.query('DELETE FROM translations WHERE outtext LIKE ?', ['%' + MARKER + '%'])
        # The switch on Untranslated texts turns them off.
        path, status, untranslated = self.press(browser, on, 'staff/untranslated.php')
        action, fields = self.form(untranslated, lambda target: target == 'staff/untranslated.php?op=tlinks')
        self.assertEqual('off', fields['links'])
        hops = self.follow(browser, action, fields)
        self.assertEqual(['staff/untranslated.php?op=tlinks', 'staff/untranslated.php'], [hop[0] for hop in hops])
        self.assertNotIn('staff/translatortool.php', hops[-1][3])
        self.assertIn('T links are off.', text(hops[-1][3]))
        # Turned on again, they last only for that session: a new sign-in starts with them off.
        action, fields = self.form(hops[-1][3], lambda target: target == 'staff/untranslated.php?op=tlinks')
        self.assertEqual('on', fields['links'])
        self.assertIn('staff/translatortool.php?u=', self.follow(browser, action, fields)[-1][3])
        other, village = self.sign_in(TRANSLATOR)
        self.assertNotIn('staff/translatortool.php', village)
        path, status, fresh = self.press(other, village, 'staff/superuser.php')
        self.assertNotIn('staff/translatortool.php', fresh)
        self.assertIn('T links are off.', text(fresh))

    def test_untranslated_texts_says_plainly_that_nothing_waits(self):
        """TESTS 6 (Records' Untranslated texts): with nothing waiting in the translator's language, the page says so and
        that the game ships in English, and counts what waits in other languages; 1.1.2 said "Congratulations!!!" or
        "Please change your language"."""
        waiting = self.count("SELECT COUNT(*) AS n FROM untranslated WHERE language='en'")
        self.assertEqual(0, waiting, 'the installed test database has texts waiting in English')
        self.query("INSERT INTO untranslated (intext,language,namespace) VALUES (?,?,?)", [f'Elsewhere {MARKER}', 'fr', 'records'])
        elsewhere = self.count('SELECT COUNT(*) AS n FROM untranslated')
        browser, page = self.staff_page(['staff/untranslated.php'], TRANSLATOR)
        words = text(content(page))
        # Maintenance task 20: the language by its name (the account chose English, en).
        self.assertIn('Nothing waits for translation in your language, English.', words)
        self.assertIn('The game ships in English. Texts wait here only once the game runs in another language and collects the texts it shows that have no translation in it.', words)
        self.assertIn(f'{elsewhere:,} text waits in another language.' if elsewhere == 1 else f'{elsewhere:,} texts wait in other languages.', words)
        self.assertNotIn('Congratulations', words)

    # TESTS 7: the text sweep ----------------------------------------------------------------------------------------

    def test_the_text_sweep(self):
        """TESTS 7: the drink editor says "Drunkenness" in its column and its form; the Message of the day's add forms end
        with a named link back, not "[ Return ]"; the title editor's reset is in plain words and asks first (its Cancel
        goes back); the mount form has no stray "Mount Editor:" line."""
        self.query("UPDATE modules SET active=1 WHERE modulename='drinks'")
        browser, page = self.staff_page(['runmodule.php?module=drinks&act=editor&admin=true'])
        self.assertIn('Drunkenness', [label for label, _ in one_table(self, page)['heads']])
        self.assertNotIn('Drunkeness', page)
        path, status, form = self.press(browser, page, 'runmodule.php?module=drinks&act=editor&op=add&admin=true')
        self.assertIn('Drunkenness', text(form))
        self.assertNotIn('Drunkeness', form)
        # The Message of the day's two add forms.
        path, status, motd = self.press(browser, form, 'motd.php')
        for add in ('motd.php?op=add', 'motd.php?op=addpoll'):
            path, status, body = self.press(browser, motd, add)
            self.assertEqual(200, status)
            self.assertNotIn('[ Return ]', text(body))
            self.assertIn("<p class='rz-admin-back'><a href='motd.php'>Back to the Message of the day</a></p>", body)
            path, status, motd = self.press(browser, body, 'motd.php')
            self.assertEqual(200, status)
        # The title editor's reset.
        page = self.again(browser, page, ['staff/titleedit.php'])
        reset = [n for n in shell.page_links(page) if n['address'] == 'titleedit.php?op=reset']  # page_links() gives the page's key
        # Its key was E until maintenance task 100 (issue #142): E is the Creatures entry's, which the menu holds first.
        self.assertEqual(['Give players the titles of their dragon kills'], [n['label'] for n in reset])
        self.assertNotIn(reset[0]['key'].lower(), {entry[4].lower() for entry in shell.staff_nav(page) if entry[4]} | {'e'})
        self.assertNotIn('Reset Users Titles', page)
        titles = self.query('SELECT acctid,title,name FROM accounts ORDER BY acctid')
        path, status, question = self.press(browser, page, 'staff/titleedit.php?op=reset')
        self.assertIn('<h2>Give every player the title of their dragon kills?</h2>', question)
        self.assertIn("<input type='submit' class='button' value='Give players the titles of their dragon kills'>", question)
        self.assertEqual(titles, self.query('SELECT acctid,title,name FROM accounts ORDER BY acctid'))
        path, status, back = self.press(browser, question, 'staff/titleedit.php')
        self.assertEqual((200, 'Titles'), (status, shell.title(back)))
        # The mount form.
        page = self.again(browser, back, ['staff/mounts.php', 'staff/mounts.php?op=add'])
        self.assertNotIn('Mount Editor:', text(content(page)))

    # Maintenance task 18 -------------------------------------------------------------------------------------------

    def bulk(self, browser, page, cat, modules, button):
        """Ticks `modules`' boxes in a category's list (they belong to the list's form by their form attribute) and presses
        the button under the list named `button`, as a browser sends them: the final hop's (path, status, body). The
        boxes and the button are checked to be the page's own, with no browser dialog on the button."""
        mass = f'staff/modules.php?op=mass&cat={urllib.parse.quote(cat)}'
        for name in modules:
            self.assertRegex(page, r"<input type='checkbox' form='rz-module-mass' name='module\[\]'[^>]* value='" + re.escape(name) + "'>")
        self.assertIn(f"<button type='submit' form='rz-module-mass' name='{button.lower()}' class='button' value='{button}'>{button}</button>", page)
        action, fields = self.form(page, lambda target: target == mass)
        self.assertEqual(['action_token', 'csrf_token'], sorted(fields))
        hops = self.follow(browser, action, [*fields.items(), *[('module[]', name) for name in modules], (button.lower(), button)])
        return hops[-1][0], hops[-1][1], hops[-1][3]

    def answer(self, question, cat):
        """The bulk question's form, as a browser sends it when its button is pressed: (action, [(name, value)])."""
        mass = f'staff/modules.php?op=mass&cat={urllib.parse.quote(cat)}'
        forms = Forms()
        forms.feed(question)
        found = [fields for target, fields in forms.forms if target == mass]
        self.assertEqual(1, len(found), [target for target, _ in forms.forms])
        button = re.search(r"<form action='" + re.escape(mass.replace('&', '&amp;')) + r"' method='POST'[^>]*>.*?<button type='submit' class='button' name='([a-z]+)' value='([^']*)'>", question, re.S)
        self.assertIsNotNone(button, 'the question has no button')
        return mass, [*found[0], (button.group(1), html.unescape(button.group(2)))]

    def module_rows(self, name):
        """Everything the game holds for one module, as uninstalling it would delete it."""
        return {table: self.query(f'SELECT * FROM {table} WHERE modulename=?', [name]) for table in
                ('modules', 'module_settings', 'module_userprefs', 'module_objprefs', 'module_hooks', 'module_event_hooks')}

    def test_bulk_deactivate_and_uninstall_ask_first_naming_every_chosen_module(self):
        """TESTS 1: with two modules ticked in a category's list, Deactivate under the list answers with a question from
        the server (no browser dialog, so it asks with scripts off too) naming both, and nothing changes until its button
        is pressed; then both are deactivated, and the answer cannot be sent twice. Uninstall under the list asks the same
        way and says, for each module, what is lost (its settings, every player's preferences, its preferences on other
        things and its hooks, with counts, and its own uninstall step: Dag's bounty table, the drinks table); an answer
        for other modules than the question named is refused; Cancel goes back to the category with nothing deleted."""
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', list(MODULES))
        browser, page = self.staff_page(['staff/modules.php', 'staff/modules.php?cat=Inn'])
        # Deactivate asks first.
        path, status, question = self.bulk(browser, page, 'Inn', ['dag', 'drinks'], 'Deactivate')
        self.assertEqual(200, status)
        self.assertEqual('Modules', shell.title(question))
        words = text(question)
        self.assertIn("<h2 id='rz-module-confirm-title'>Deactivate these 2 modules?</h2>", question)
        for line in ('Dag Durnick Bounties (dag)', 'drinks)', 'Players stop seeing them at once: their pages, their events and their links are gone until they are activated again.',
                     "Their settings and every player's preferences for them are kept."):
            self.assertIn(line, words)
        self.assertNotIn('Performing', words)
        self.assertEqual(2, self.count('SELECT COUNT(*) AS n FROM modules WHERE active=1 AND modulename IN (?,?)', list(MODULES)))
        self.assertIn("<a class='button' href='staff/modules.php?cat=Inn'>Cancel</a>", question)
        action, fields = self.answer(question, 'Inn')
        self.assertEqual(['action_token', 'confirmed', 'csrf_token', 'deactivate', 'module[]', 'module[]'], sorted(name for name, _ in fields))
        self.assertEqual(['dag', 'drinks'], sorted(value for name, value in fields if name == 'module[]'))
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1])
        done = hops[-1][3]
        self.assertIn('Performing deactivate on dag', text(done))
        self.assertIn('Performing deactivate on drinks', text(done))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM modules WHERE active=1 AND modulename IN (?,?)', list(MODULES)))
        self.assertEqual(409, browser.request(action, fields)[0])
        # Uninstall asks first, naming what each module loses.
        counts = {name: (self.count('SELECT COUNT(*) AS n FROM module_settings WHERE modulename=?', [name]),
                         self.count('SELECT COUNT(*) AS n FROM module_userprefs WHERE modulename=?', [name])) for name in MODULES}
        bounties, drinks = self.count('SELECT COUNT(*) AS n FROM bounty'), self.count('SELECT COUNT(*) AS n FROM drinks')
        page = self.again(browser, done, ['staff/modules.php', 'staff/modules.php?cat=Inn'])
        path, status, question = self.bulk(browser, page, 'Inn', ['dag', 'drinks'], 'Uninstall')
        self.assertEqual(200, status)
        words = text(question)
        self.assertIn("<h2 id='rz-module-confirm-title'>Uninstall these 2 modules?</h2>", question)
        plural = lambda n, one, many: f'{n:,} {one if n == 1 else many}'  # noqa: E731
        for line in ('Uninstalling deletes, for good, for each of them:', 'Dag Durnick Bounties (dag)',
                     f'Its own uninstall step deletes the bounty table: every bounty, open or closed ({bounties:,} now).',
                     f"Its own uninstall step deletes the drinks table: every drink in the Drink Editor ({drinks:,} now), and every drink's preferences.",
                     'This cannot be undone: installing them again starts each with its default settings. To take them out of the game for a while and keep all of this, deactivate them instead.'):
            self.assertIn(line, words)
        for name, (settings, prefs) in counts.items():
            self.assertIn(f"Its settings: {plural(settings, 'stored value', 'stored values')}.", words, name)
        self.assertEqual(2, len(re.findall(r"<section class=\"rz-module-mass-item\">", question)))
        self.assertNotIn('Performing', words)
        before = {name: self.module_rows(name) for name in MODULES}
        # An answer for other modules than the question named is stale: nothing changes.
        action, fields = self.answer(question, 'Inn')
        self.assertIn(('uninstall', 'Uninstall'), fields)
        forged = [(name, value) for name, value in fields if (name, value) != ('module[]', 'drinks')]
        self.assertEqual(409, browser.request(action, forged)[0])
        self.assertEqual(before, {name: self.module_rows(name) for name in MODULES})
        self.assertEqual((bounties, drinks), (self.count('SELECT COUNT(*) AS n FROM bounty'), self.count('SELECT COUNT(*) AS n FROM drinks')))

    def test_a_bulk_uninstall_acts_only_once_its_question_is_answered(self):
        """TESTS 1: a module ticked in its category's list and Uninstall pressed: the question shows and the module and
        its rows stay; a module that changed since the question was shown makes its answer stale (409); the answer to a
        fresh question uninstalls it, deleting its entry, hooks, settings and preferences."""
        cat, name = 'Forest Specials', 'crazyaudrey'
        saved = self.module_rows(name)
        self.assertTrue(saved['modules'], 'the installed test database lacks crazyaudrey')
        try:
            browser, page = self.staff_page(['staff/modules.php', f'staff/modules.php?cat={urllib.parse.quote(cat)}'])
            path, status, question = self.bulk(browser, page, cat, [name], 'Uninstall')
            self.assertEqual(200, status)
            self.assertIn("<h2 id='rz-module-confirm-title'>Uninstall this module?</h2>", question)
            self.assertIn('Its own uninstall step changes nothing else.', text(question))
            self.assertEqual(saved, self.module_rows(name))
            action, fields = self.answer(question, cat)
            self.query('UPDATE modules SET active=1-active WHERE modulename=?', [name])
            self.assertEqual(409, browser.request(action, fields)[0])
            self.query('UPDATE modules SET active=1-active WHERE modulename=?', [name])
            self.assertEqual(saved, self.module_rows(name))
            # Cancel, back to the category, and the question again.
            path, status, page = self.press(browser, question, f'staff/modules.php?cat={urllib.parse.quote(cat)}')
            self.assertEqual(200, status)
            path, status, question = self.bulk(browser, page, cat, [name], 'Uninstall')
            action, fields = self.answer(question, cat)
            hops = self.follow(browser, action, fields)
            self.assertEqual(200, hops[-1][1])
            self.assertIn(f'Performing uninstall on {name}', text(hops[-1][3]))
            self.assertEqual({table: [] for table in saved}, self.module_rows(name))
        finally:
            for table, rows in saved.items():
                self.query(f'DELETE FROM {table} WHERE modulename=?', [name])
                for row in rows:
                    self.query(f'INSERT INTO {table} (' + ','.join(f'`{c}`' for c in row) + ') VALUES (' + ','.join('?' for _ in row) + ')', list(row.values()))

    def arrive(self, referer):
        """A visitor's first request, home.php, arriving from `referer` (no cookies): its status."""
        request = urllib.request.Request(f'http://127.0.0.1:{self.port}/home.php', headers={'Referer': referer})
        try:
            with urllib.request.urlopen(request, timeout=60) as response:
                return response.status
        except urllib.error.HTTPError as error:
            return error.code

    def test_an_https_referer_is_recorded_grouped_by_its_site_and_rebuilt(self):
        """TESTS 2: a visit from another site's https:// page (as browsers send it today, the origin only) is recorded
        and grouped under its site, as an http:// one is; Rebuild Sites works out the site of both schemes again; a visit
        from the game's own pages, over either scheme, is still not recorded."""
        new, old = f'https://{MARKER}.example/', f'http://{MARKER}-old.example/thread/1'
        for referer in (new, new, old, f'https://127.0.0.1:{self.port}/village.php?{MARKER}', f'http://127.0.0.1:{self.port}/news.php?{MARKER}',
                        f'ftp://{MARKER}-ftp.example/'):
            self.assertEqual(200, self.arrive(referer), referer)
        rows = {row['uri']: row for row in self.query('SELECT uri,site,count FROM referers WHERE uri LIKE ?', ['%' + MARKER + '%'])}
        self.assertEqual({new: (f'{MARKER}.example', 2), old: (f'{MARKER}-old.example', 1)}, {uri: (row['site'], int(row['count'])) for uri, row in rows.items()})
        browser, page = self.staff_page(['staff/referers.php'])
        found = [t for t in tables(page) if t['caption'].startswith('Referring sites, up to 100')][0]
        listed = {cell_text(row['Address']): group for group, row in zip(found['groups'], found['rows']) if MARKER in cell_text(row['Address'])}
        self.assertEqual({new, old}, set(listed))
        self.assertTrue(listed[new].startswith(f'{MARKER}.example: 2 visits, last seen '), listed[new])
        self.assertTrue(listed[old].startswith(f'{MARKER}-old.example: 1 visits, last seen '), listed[old])
        self.assertIn('the part after http:// or https:// up to the first slash', text(page))
        # Rebuild Sites reads both schemes.
        self.query('UPDATE referers SET site=? WHERE uri LIKE ?', [f'stale-{MARKER}', '%' + MARKER + '%'])
        path, status, question = self.press(browser, page, 'staff/referers.php?op=rebuild')
        path, status, done = self.submit(browser, question, lambda target: target == 'staff/referers.php?op=rebuild')
        self.assertEqual(200, status)
        self.assertEqual({new: f'{MARKER}.example', old: f'{MARKER}-old.example'},
                         {row['uri']: row['site'] for row in self.query('SELECT uri,site FROM referers WHERE uri LIKE ?', ['%' + MARKER + '%'])})

    def test_stats_views_game_log_ages_and_the_drinks_label_read_in_plain_words(self):
        """TESTS 3: Stats' views are named as the rest of the game names them (Totals and averages, Top referring players,
        Last sign-ins by day), each opening its view; the Game log's ages read as Referring sites' do ("2 days 7 hours
        ago"), not 1.1.2's "(2d7h)"; the drinks module's preference in the user editor is "Drunkenness"."""
        browser, page = self.staff_page(['staff/stats.php'])
        self.assertEqual(['Totals and averages', 'Top referring players', 'Last sign-ins by day'], [name for _, name, _ in self.chips(page)])
        path, status, referrers = self.press(browser, page, 'staff/stats.php?op=referers')
        self.assertEqual('Players who referred others, most referrals first', one_table(self, referrers)['caption'])
        path, status, graph = self.press(browser, referrers, 'staff/stats.php?op=graph')
        self.assertTrue(one_table(self, graph)['caption'].startswith('Accounts by the day they last signed in'))
        # The game log's ages.
        category = f'ages-{MARKER}'
        for message, ago in ((f'Older {MARKER}', 2 * 86400 + 7 * 3600 + 120), (f'Newer {MARKER}', 3 * 3600 + 5 * 60 + 30)):
            self.query('INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,0)', [message, category, self.server_time(-ago)])
        page = self.again(browser, graph, ['staff/gamelog.php', 'staff/gamelog.php?cat=' + urllib.parse.quote(category)])
        times = {cell_text(row['Entry']): cell_text(row['Time']) for row in one_table(self, page)['rows']}
        self.assertRegex(times[f'Older {MARKER}'], r'\A[0-9]{2}:[0-9]{2}:[0-9]{2} \(2 days 7 hours ago\)\Z')
        self.assertRegex(times[f'Newer {MARKER}'], r'\A[0-9]{2}:[0-9]{2}:[0-9]{2} \(3 hours 5 minutes ago\)\Z')
        # The drinks module's preference, in the user editor of an account (Accounts, a search, its Edit, the module). The
        # account is one not signed in now, so its page carries no "Warning: This user is probably logged in" line.
        self.query("UPDATE modules SET active=1 WHERE modulename='drinks'")
        acctid = self.accounts[TRANSLATOR]
        self.query('UPDATE accounts SET loggedin=0 WHERE acctid=?', [acctid])
        page = self.again(browser, page, ['staff/user.php'])
        path, status, page = self.submit(browser, page, lambda action: action.startswith('staff/user.php?op=search'), {'q': TRANSLATOR})
        path, status, page = self.press(browser, page, f'staff/user.php?op=edit&userid={acctid}')
        path, status, prefs = self.press(browser, page, f'staff/user.php?op=edit&subop=module&userid={acctid}&module=drinks')
        self.assertEqual(200, status)
        self.assertIn('Drunkenness', text(prefs))
        self.assertNotIn('Drunkeness', text(prefs))


if __name__ == '__main__':
    unittest.main()
