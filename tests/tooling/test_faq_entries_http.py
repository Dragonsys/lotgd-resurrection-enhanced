"""Modules add their own questions to the F.A.Q. (maintenance task 121, issue #176; docs/MAINT121-20261220.md).

The F.A.Q.'s own pages are fixed text. A module now answers the hook `faq-entries` with plain data (a title, a text, and
optionally a group and an order), and the contents page links a page of module questions (petition.php?op=faqmodules)
while any exist. The game sorts the entries into its own groups (Game play, Places, Money and items, and Modules for a
missing or unknown one), shows only active modules' entries, shows markup and code as text, drops what is malformed
without an error, and lets a Game Settings switch hide them all. The bundled villages and contracts modules add their own.

The fixtures are synthetic modules in tests/fixtures/faq-modules/: faqentriesa gives four good entries, out of order,
one full of HTML, PHP and layout codes; faqentriesb gives entries that are not well formed. Maintenance task 125 (issue
#189) adds faqentriesc, which asks for a page of its own with a title and 56 questions, and faqentriesd, which asks for
one with no title. Task 126 (issue #192) gives the bundled contracts module a page of its own too, so with only the bundled
modules on nothing is left on the shared page. As test_module_scene_http.py,
the server runs on a symlinked copy of the tree whose lib folder has a compatible list naming them, with its own
configuration file, on the installed test database the shard's install left; the fixtures are installed and activated on
the module manager, as a host does, and their files are made in modules/ and removed with the class (the test refuses to
start if one is already there). The bundled villages and contracts modules are switched on and off by their `active`
flag and put back as they were. The class's settings and translation rows are removed.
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
from loopback_server import link_game_tree, start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

STAFF = 'FaqEntriesStaff'
PLAYER = 'FaqEntriesPlayer'
SU_MANAGE_MODULES = 65536
FIXTURES = ROOT / 'tests' / 'fixtures' / 'faq-modules'
MODULES = ('faqentriesa', 'faqentriesb', 'faqentriesc', 'faqentriesd')
BUNDLED = ('villages', 'contracts')
PAGE = 'petition.php?op=faqmodules'
VILLAGES_URL = PAGE + '&module=villages'
CONTRACTS_URL = PAGE + '&module=contracts'
LANTERN_URL = PAGE + '&module=faqentriesc'
FERRY_URL = PAGE + '&module=faqentriesd'
LINK = re.compile(r"<a href='petition\.php\?op=faqmodules(?:[?&]c=[0-9a-z-]+)?'>")
NONE = 'No module has added a question to the F.A.Q.'
MISSING = 'There is no such page of questions.'
# A link that is only a fragment names the page's own address in front of it (maintenance task 164, issue #102), since the base
# element would otherwise send it to the game's folder.
TOC = re.compile(r'<a href="[^"#]*#(faq-[a-z]+-[0-9]+)">([^<]*)</a>')
ANCHOR = re.compile(r"<a id='(faq-[a-z]+-[0-9]+)'></a>")
LANTERN = 'The Lantern Guide'
VILLAGES_PAGE = 'Frequently Asked Questions on Travel and Villages'
CONTRACTS_PAGE = 'Frequently Asked Questions on Daily Contracts'


def own(module):
    """The address of a module's page of its own, as a link in the contents page (the "&" is written as an entity)."""
    return re.compile(r"<a href='petition\.php\?op=faqmodules&amp;module=" + module + r"(?:&amp;c=[0-9a-z-]+)?'>(?:<[^>]*>)*([^<]*)")
# The headings of the groups, in the order the game shows them.
GROUPS = ['Game play', 'Places', 'Money and items', 'Modules']

VILLAGES = [
    ('Why do I have a home village?', 'Your home is the village you were born in or chose. To choose another, stand in it and pick Make this my home. You can always choose the main village '
     'and your own race\'s village, and any village the host has opened to settlers. The first change after each dragon you slay is free; any other costs '
     'gold and gems. Some villages hide the training grounds and the forest from visitors.'),
    ('How do I get to another village?', 'Choose Travel in the village, pick a road and set out. A safe road meets an ambush less often '
     'than a dangerous one. Nothing happens until you press the button that sets out.'),
    ('What does a journey cost?', 'Each day you can make a few journeys free. When they are used up, every journey costs a forest fight, '
     'and with none of those left you stay put. A mount may add free journeys.'),
    ('What happens on the road?', 'You may meet a stranger, an event, or one of the monsters that haunt the roads, tougher the further you have come. You can fight or run. Running may fail; when it '
     'works you are back where you started, and you may have used up a journey for trying. Win the fight and you go on.'),
]
# The rest of the Villages module's help, which was a page of its own until maintenance task 123 (issue #185): the same
# questions, in the same group, after the first four.
VILLAGES_MOVED = [
    ('Do I earn anything for winning on the road?', 'A win pays as in the forest: gold, experience, and now and then a gem. A flawless '
     'fight on the road gives no extra forest fight.'),
    ('What if the way is blocked?', 'A village may allow only some roads out of it, and some places have no road to them. If a road is '
     'not listed, it is not open from where you stand.'),
    ('Where can I see my home and my free journeys?', 'The panel at the side shows your home and the free journeys you have left '
     'today, under Personal Info. Your journeys for the day start over with each new day.'),
    ('How likely is an ambush?', 'The Travel page marks each road safe or dangerous, and a dangerous road meets an ambush more often. '
     'With no dragon killed, or one, you meet only half of a road\'s chance of an ambush; from the second dragon the share grows with '
     'each one you have killed, and at the thirtieth you meet all of it.'),
    ('Does my mount help me travel?', 'A mount may give its rider extra free journeys each day. The host sets how many for each mount; '
     'a mount with none adds nothing.'),
    ('What if my master finds me far from home?', 'A master who hunts you down for being truant while you are away from your home '
     'village takes one of your free journeys for the long road back, or a forest fight when you have none left. With neither left, it '
     'costs you nothing. A host may switch this off.'),
    ('What if I lose the fight on the road?', 'A defeat on the road is a defeat as in the forest: you die, the gold you carry is lost '
     'with a share of your experience, and you may begin fighting again tomorrow. Your journey ends and you go to the Shades.'),
    ('Are the race villages on the roads too?', 'Yes, while the module of their race is on. Unless the host says otherwise, the road '
     'between a race village and the main village is safe, and the road between two other villages is dangerous.'),
]
CONTRACTS_BOARD = ('What is the Contract Board?', 'Each new day the Contract Board in the village posts a few goals, such as winning forest '
                   'fights, finding a forest event, depositing gold at the bank, winning a player fight or collecting a bounty at Dag '
                   'Durnick\'s table. Only goals you can meet are posted. Finish a goal, then collect its reward at the board.')
CONTRACTS_PAY = ('What do contracts pay?', 'Each contract you collect pays gold and experience that grow with your level. Collect every '
                 'contract of the day and the board may add a bonus gem, once a day. Contracts you have not collected when the next '
                 'new day begins are lost.')


class FaqEntriesHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form, press = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form, \
        home.StaffHomeHttpTests.press
    sign_in, staff_home = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.staff_home

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-faq-entries-')
        work = Path(cls.work.name)
        os.chmod(work, 0o755)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        link_game_tree(ROOT, cls.tree, {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'lib'})
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.fixtures = [ROOT / 'modules' / (module + '.php') for module in MODULES]
        for path in cls.fixtures:
            if path.exists() or path.is_symlink():
                raise RuntimeError('Refusing to use an existing ' + str(path))
        cls.addClassCleanup(cls.drop_fixtures)
        listed = {}
        for module, path in zip(MODULES, cls.fixtures):
            source = (FIXTURES / (module + '.php')).read_text(encoding='utf-8')
            path.write_text(source, encoding='utf-8')
            listed[module] = hashlib.sha256(source.replace('\r\n', '\n').encode()).hexdigest()
        lib = cls.tree / 'lib'
        lib.mkdir()
        for entry in (ROOT / 'lib').iterdir():
            if entry.name != 'compatible-modules.json':
                os.symlink(entry, lib / entry.name)
        (lib / 'compatible-modules.json').write_text(json.dumps({'format': 1, 'modules': {
            m: [{'version': '1.0', 'commit': 'a' * 40, 'min_game': '1.4.0', 'files': {'modules/%s.php' % m: h}}]
            for m, h in sorted(listed.items())}}, indent=2) + '\n')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        cls.accounts = {}
        cls.installed = False
        cls.bundled = {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts[STAFF] = cls.make_account(STAFF, SU_MANAGE_MODULES)
            cls.accounts[PLAYER] = cls.make_account(PLAYER, 0)
            cls.village = cls.query("SELECT value FROM settings WHERE setting='villagename'")[0]['value']
            cls.bundled = {row['modulename']: int(row['active']) for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?,?)', list(BUNDLED))}
            assert set(cls.bundled) == set(BUNDLED), 'the villages and contracts modules are installed'
            cls.settings_before = {row['setting']: row['value'] for row in cls.query("SELECT setting,value FROM settings WHERE setting='faqmodules'")}
            cls.remove_modules()
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def remove_modules(cls):
        for module in MODULES:
            for table in ('module_settings', 'module_hooks', 'module_userprefs', 'module_objprefs', 'modules'):
                cls.query('DELETE FROM ' + table + ' WHERE modulename=?', [module])

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                cls.remove_modules()
                for name, active in cls.bundled.items():
                    cls.query('UPDATE modules SET active=? WHERE modulename=?', [active, name])
                cls.query("DELETE FROM settings WHERE setting='faqmodules'")
                for setting, value in getattr(cls, 'settings_before', {}).items():
                    cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [setting, value])
                cls.query("DELETE FROM translations WHERE uri LIKE 'module-faqentries%'")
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
    def drop_fixtures(cls):
        for path in cls.fixtures:
            path.unlink(missing_ok=True)

    @classmethod
    def tearDownClass(cls):
        try:
            cls.server.terminate()
            cls.server.wait(timeout=10)
        finally:
            cls.cleanup()

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.install_modules()
        self.on(*MODULES)
        self.off(*BUNDLED)
        self.query("DELETE FROM settings WHERE setting='faqmodules'")
        self.query("DELETE FROM translations WHERE uri LIKE 'module-faqentries%'")

    def tearDown(self):
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            self.assertEqual([], [line for line in log.read().splitlines() if line.strip()])

    # The module manager: the fixtures are installed and activated as a host does.

    def install_modules(self):
        cls = type(self)
        if cls.installed:
            return
        for module in MODULES:
            for table in ('module_settings', 'module_hooks', 'modules'):
                self.query('DELETE FROM ' + table + ' WHERE modulename=?', [module])
        browser, _, staff = self.staff_home(STAFF)
        _, status, page = self.press(browser, staff, 'staff/modules.php')
        self.assertEqual(200, status, text(page)[:600])
        for module in MODULES:
            _, status, page = self.press(browser, page, 'staff/modules.php?show=uninstalled')
            self.assertEqual(200, status, text(page)[:600])
            self.assertIn(module + '.php', page)
            action, fields = self.form(page, lambda target, m=module: 'op=install' in html.unescape(target) and 'module=' + m + '&' in html.unescape(target) + '&')
            hops = self.follow(browser, html.unescape(action), fields)
            self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
            self.assertIn('Module installed. It is not yet active.', text(hops[-1][3]), module)
            page = hops[-1][3]
        for module in MODULES:
            _, status, page = self.press(browser, page, 'staff/modules.php')
            self.assertEqual(200, status)
            action, fields = self.form(page, lambda target, m=module: 'op=activate' in html.unescape(target) and 'module=' + m + '&' in html.unescape(target) + '&')
            hops = self.follow(browser, html.unescape(action), fields)
            self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
            page = hops[-1][3]
        self.assertEqual({m: '1' for m in MODULES},
                         {r['modulename']: str(r['active']) for r in self.query('SELECT modulename,active FROM modules WHERE modulename IN (?,?,?,?)', list(MODULES))})
        cls.installed = True

    def on(self, *modules):
        for module in modules:
            self.query('UPDATE modules SET active=1 WHERE modulename=?', [module])

    def off(self, *modules):
        for module in modules:
            self.query('UPDATE modules SET active=0 WHERE modulename=?', [module])

    def switch(self, value):
        self.query('INSERT INTO settings (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', ['faqmodules', str(value)])

    # Pages: a visitor who is not signed in, and a player.

    def visitor(self, path):
        status, _, body = Browser(self.port).request(path)
        self.assertEqual(200, status, text(body)[:800])
        return body

    def player(self):
        acctid = self.accounts[PLAYER]
        self.query("UPDATE accounts SET alive=1, location=?, specialinc='', badguy='', prefs='a:0:{}', loggedin=0, restorepage='village.php', "
                   "allowednavs='a:0:{}' WHERE acctid=?", [self.village, acctid])
        browser = Browser(self.port)
        status, _, page = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(page, lambda target: target == 'login.php')[1], 'name': PLAYER, 'password': home.PASSWORD})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        return browser

    def as_player(self, path):
        hops = self.follow(self.player(), path)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        return hops[-1][3]

    def contents(self):
        return self.visitor('petition.php?op=faq')

    def positions(self, body, *titles):
        plain = html.unescape(text(body))
        places = [plain.find(title) for title in titles]
        self.assertNotIn(-1, places, [title for title, place in zip(titles, places) if place < 0])
        return places

    def assertInOrder(self, body, *titles):
        places = self.positions(body, *titles)
        self.assertEqual(sorted(places), places, titles)

    # The tests.

    def test_two_entries_in_two_groups_show_in_place_and_in_order(self):
        """The module gives its entries out of order, in the groups "Places" and "game play" (any case): the page lists
        the game's groups in the game's order (Game play, Places, Money and items), each group's entries by `order`, and
        numbers them from 1 in each group. A visitor who is not signed in and a player see the same, and the contents
        page links the page. Before the task there was no such page: a request for it showed the petition form."""
        for label, get in (('a visitor', self.visitor), ('a player', self.as_player)):
            with self.subTest(label):
                contents = get('petition.php?op=faq')
                self.assertEqual(1, len(LINK.findall(contents)), text(contents)[:800])
                self.assertIn("Frequently Asked Questions from the Game's Modules", html.unescape(contents))
                body = get(PAGE)
                plain = html.unescape(text(body))
                self.assertIn("Questions from the Game's Modules", plain)
                self.assertIn('Return to Contents', plain)
                self.assertNotIn(NONE, plain)
                self.assertInOrder(body, 'Game play', '1. How do the moons work?', 'Places', '1. Which way to the Mossy Bridge?',
                                   '2. Where is the Moon Well?', 'Money and items')
                # The answer follows its question; `n is a line break.
                self.assertIn('One moon rises each night.', plain)
                self.assertRegex(body, r'One moon rises each night\.<br>\s*The other is a rumor\.')
                self.assertIn('It is behind the inn, down the cellar stairs.', plain)

    def test_a_switched_off_module_has_no_entries_and_back_on_they_return(self):
        """Only active modules are asked: with the module off its entries and the contents page's link are gone, and the
        page says no module has added a question; with it on again they return."""
        self.assertEqual(1, len(LINK.findall(self.contents())))
        self.off('faqentriesa', 'faqentriesb')
        self.assertEqual(0, len(LINK.findall(self.contents())))
        plain = html.unescape(text(self.visitor(PAGE)))
        self.assertIn(NONE, plain)
        for title in ('Where is the Moon Well?', 'How do the moons work?', 'Which way to the Mossy Bridge?'):
            self.assertNotIn(title, plain)
        self.on('faqentriesa')
        body = self.visitor(PAGE)
        self.assertIn('Where is the Moon Well?', html.unescape(text(body)))
        self.assertNotIn(NONE, html.unescape(text(body)))
        self.assertEqual(1, len(LINK.findall(self.contents())))
        self.off('faqentriesa')
        self.assertNotIn('Where is the Moon Well?', html.unescape(text(self.visitor(PAGE))))

    def test_the_game_settings_switch_hides_every_modules_entries(self):
        """With no stored setting the entries show (the default is on). Stored 0, the link and every entry are gone, whatever
        the modules say, and the built-in contents are unchanged; stored 1 they show again. The switch is a Game Settings
        row (tests/tooling/test_game_settings_http.py)."""
        self.on(*BUNDLED)
        self.assertEqual([], self.query("SELECT setting FROM settings WHERE setting='faqmodules'"))
        self.assertEqual(1, len(LINK.findall(self.contents())))
        self.switch(0)
        contents = self.contents()
        self.assertEqual(0, len(LINK.findall(contents)))
        plain = html.unescape(text(self.visitor(PAGE)))
        self.assertIn(NONE, plain)
        for title in ('Where is the Moon Well?', VILLAGES[0][0], CONTRACTS_BOARD[0]):
            self.assertNotIn(title, plain)
        for built in ('New Player Primer', 'Frequently Asked Questions on Game Play (General)', 'Frequently Asked Questions on Technical Issues'):
            self.assertIn(built, html.unescape(text(contents)))
        self.switch(1)
        self.assertEqual(1, len(LINK.findall(self.contents())))
        self.assertIn('Where is the Moon Well?', html.unescape(text(self.visitor(PAGE))))

    def test_html_and_php_in_an_entry_are_shown_as_text(self):
        """An entry full of <script>, <img onerror>, <?php ... ?> and the codes that lay out a page: the page shows the markup
        and code as plain text (escaped), runs nothing, keeps the colour and bold codes, removes the layout codes, and
        leaves every tag it opens closed."""
        self.off('faqentriesa')
        baseline = self.visitor(PAGE)
        self.on('faqentriesa')
        body = self.visitor(PAGE)
        plain = html.unescape(text(body))
        self.assertIn('<b>Bold</b> & <script>alert(1)</script>', plain, 'the title is text')
        self.assertIn("<script>alert('x')</script><?php echo 'ran'; ?> <img src=x onerror=alert(2)>", plain)
        for raw in ('<script>alert', '<img src=x', '<?php', '<b>Bold</b>'):
            self.assertNotIn(raw, body, raw)
        self.assertIn('&lt;script&gt;alert(1)&lt;/script&gt;', body)
        self.assertIn('&lt;?php echo', body)
        self.assertIn('&lt;img src=x onerror=alert(2)&gt;', body)
        # `4 is a colour and `b bold, as in any text; `c, `H and `> are removed (their words stay).
        self.assertIn("<span class='colDkRed'>red", body)
        self.assertIn('CENTERED', plain)
        self.assertIn('LIT', plain)
        self.assertIn('RIGHT', plain)
        self.assertIn('<b>BOLD', body)
        # Every tag the text opens is closed, and the layout codes opened none: the page has as many closing tags as
        # opening ones of each kind more than the page without the entry, and no layout class.
        for tag in ('div', 'span', 'b', 'i', 'em'):
            opened = len(re.findall('<' + tag + r'[\s>]', body)) - len(re.findall('<' + tag + r'[\s>]', baseline))
            closed = len(re.findall('</' + tag + '>', body)) - len(re.findall('</' + tag + '>', baseline))
            self.assertEqual(opened, closed, tag)
        for layout in ('navhi', 'float-right'):
            self.assertEqual(baseline.count(layout), body.count(layout), layout)
        # The only centered lines the entry's groups add are their three headings (Game play, Places, Money and items).
        self.assertEqual(3, body.count('rz-center') - baseline.count('rz-center'))

    def test_malformed_entries_are_dropped_without_an_error(self):
        """A module that gives an item that is not an entry, an empty one, one with no title or no text, a number or a list
        for a title or a text, a blank title and a title that is not UTF-8: each is dropped, the page loads (200, nothing in
        the error log), and the one good entry in a group the game does not have is shown in "Modules" (after the entry whose
        order that is not a number is read as 0, ahead of its order of 7); its text is cut to 2000 characters. Nothing else
        the entry said is used."""
        self.off('faqentriesa')
        body = self.visitor(PAGE)
        plain = html.unescape(text(body))
        self.assertNotIn(NONE, plain)
        for dropped in ('No text question', 'No title answer', 'A title that is a number', 'Array text question', 'A blank title',
                        'Bad bytes', 'Not UTF-8', 'a string, not an entry', 'phpinfo'):
            self.assertNotIn(dropped, plain)
        self.assertInOrder(body, 'Modules', '1. Long answer', '2. Unknown group question')
        self.assertIn('It goes to Modules.', plain)
        for heading in GROUPS[:3]:
            self.assertNotIn(heading, re.sub(r'Questions from the Game\'s Modules', '', plain))
        self.assertIn('x' * 2000, plain)
        self.assertNotIn('x' * 2001, plain)

    def test_the_text_is_translated_in_the_modules_own_schema(self):
        """The title and the text are looked up in the translations of the schema `module-<name>`, so a translator can
        give a module's questions in another language without the module doing anything."""
        self.off('faqentriesb')
        self.query('INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)',
                   ['en', 'module-faqentriesa', 'Where is the Moon Well?', 'Where is the Well of Moons?', 'Test', '1.0'])
        self.query('INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)',
                   ['en', 'module-faqentriesa', 'Over the stream.', 'Across the water.', 'Test', '1.0'])
        # A translation in another module's schema does not apply.
        self.query('INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)',
                   ['en', 'module-faqentriesb', 'It is behind the inn, down the cellar stairs.', 'WRONG SCHEMA', 'Test', '1.0'])
        plain = html.unescape(text(self.visitor(PAGE)))
        self.assertIn('Where is the Well of Moons?', plain)
        self.assertNotIn('Where is the Moon Well?', plain)
        self.assertIn('Across the water.', plain)
        self.assertIn('It is behind the inn, down the cellar stairs.', plain)
        self.assertNotIn('WRONG SCHEMA', plain)

    def test_the_villages_and_contracts_modules_add_their_questions_while_they_are_active(self):
        """With the fixtures off and the two bundled modules on, Villages' twelve questions are on its own page under Places
        and Contracts' two on its own page under Game play and Money and items, each with its exact texts and a table of
        contents, and each goes when its module is switched off. Both modules register the hook (the upgrade runs their install
        again, because their versions rose). Since task 125 the Villages module's questions are on its own page, and since
        task 126 (issue #192) the Contracts module's are too: with only the bundled modules on nothing is left on the shared
        page, so the contents carry no link to it (task 125's design) and the page says no module has added a question. Before
        task 126 the Contracts questions were on the shared page, which the contents linked."""
        self.off(*MODULES)
        self.assertEqual(0, len(LINK.findall(self.contents())))
        self.assertIn(NONE, html.unescape(text(self.visitor(PAGE))))
        self.on(*BUNDLED)
        self.assertEqual(0, len(LINK.findall(self.contents())), 'nothing is left on the shared page')
        plain = html.unescape(text(self.visitor(PAGE)))
        self.assertIn(NONE, plain)
        for title in (CONTRACTS_BOARD[0], CONTRACTS_PAY[0], VILLAGES[0][0]):
            self.assertNotIn(title, plain, 'the shared page has none of the bundled modules\' questions')
        contracts = self.visitor(CONTRACTS_URL)
        plain = html.unescape(text(contracts))
        self.assertIn(CONTRACTS_PAGE, plain)
        self.assertNotIn(MISSING, plain)
        for title, answer in [CONTRACTS_BOARD, CONTRACTS_PAY]:
            self.assertIn(title, plain)
            self.assertIn(answer, plain)
        self.assertInOrder(contracts, 'Questions on this page', 'Game play', '1. ' + CONTRACTS_BOARD[0], 'Money and items', '1. ' + CONTRACTS_PAY[0])
        links, anchors = self.toc(contracts)
        self.assertEqual(['1. ' + CONTRACTS_BOARD[0], '1. ' + CONTRACTS_PAY[0]], [html.unescape(title) for _, title in links])
        self.assertEqual(anchors, [anchor for anchor, _ in links], 'each link jumps to the anchor before its question')
        self.assertNotIn(VILLAGES[0][0], plain)
        villages = self.visitor(VILLAGES_URL)
        plain = html.unescape(text(villages))
        for title, answer in VILLAGES:
            self.assertIn(title, plain)
            self.assertIn(answer, plain)
        self.assertInOrder(villages, 'Places', '1. ' + VILLAGES[0][0], '2. ' + VILLAGES[1][0], '3. ' + VILLAGES[2][0], '4. ' + VILLAGES[3][0])
        self.assertNotIn(CONTRACTS_BOARD[0], plain)
        # Signed in or not, the contents link the two own pages and no shared page, and no link of the module's old page.
        for label, get in (('a visitor', self.visitor), ('a player', self.as_player)):
            with self.subTest(label):
                contents = get('petition.php?op=faq')
                self.assertNotIn('module=villages&op=faq', html.unescape(contents))
                self.assertEqual(0, len(LINK.findall(contents)))
                self.assertEqual([VILLAGES_PAGE], own('villages').findall(contents))
                self.assertEqual([CONTRACTS_PAGE], own('contracts').findall(contents))
        # Each module's questions go with it.
        self.off('contracts')
        self.assertIn(MISSING, html.unescape(text(self.visitor(CONTRACTS_URL))))
        self.assertNotIn(CONTRACTS_BOARD[0], html.unescape(text(self.visitor(CONTRACTS_URL))))
        self.assertEqual([], own('contracts').findall(self.contents()))
        self.assertIn(VILLAGES[0][0], html.unescape(text(self.visitor(VILLAGES_URL))))
        self.assertEqual([VILLAGES_PAGE], own('villages').findall(self.contents()))
        self.off('villages')
        self.assertIn(MISSING, html.unescape(text(self.visitor(VILLAGES_URL))))
        self.assertNotIn(VILLAGES[0][0], html.unescape(text(self.visitor(VILLAGES_URL))))
        self.assertEqual(0, len(LINK.findall(self.contents())))
        self.assertEqual([], own('villages').findall(self.contents()))
        self.on('contracts')
        self.assertIn(CONTRACTS_BOARD[0], html.unescape(text(self.visitor(CONTRACTS_URL))))
        self.assertEqual([CONTRACTS_PAGE], own('contracts').findall(self.contents()))
        self.assertNotIn(VILLAGES[0][0], html.unescape(text(self.visitor(PAGE))))
        # With the fixtures that stay on the shared page back on, its link returns and still holds none of Contracts' questions.
        self.on('villages', *MODULES)
        self.assertEqual(1, len(LINK.findall(self.contents())))
        plain = html.unescape(text(self.visitor(PAGE)))
        self.assertIn('Where is the Moon Well?', plain)
        self.assertNotIn(CONTRACTS_BOARD[0], plain)
        self.assertNotIn(CONTRACTS_PAY[0], plain)

    def test_the_villages_help_is_on_the_page_of_module_questions_and_the_contents_link_nothing_of_its_own(self):
        """Maintenance task 123 (issue #185). Villages' contents link led to runmodule.php?module=villages&op=faq, which never
        opened from the F.A.Q.: a visitor was sent to the sign-in timeout, and a player's click was refused as a bad navigation
        (the F.A.Q. keeps the game's navs, so the link was never saved). The help is now Villages' questions on the page of
        module questions, which a visitor and a player both reach from the contents page's own link. Before the task the
        contents carried the Villages link for a signed-in player and the page held four questions. Since task 125 the
        link is the core's, to Villages' own page of questions (the same title, in the F.A.Q.'s frame)."""
        self.on(*BUNDLED)
        for label, get in (('a visitor', self.visitor), ('a player', self.as_player)):
            with self.subTest(label):
                contents = get('petition.php?op=faq')
                self.assertNotIn('module=villages&op=faq', html.unescape(contents))
                self.assertNotIn('runmodule.php', contents)
                links = re.findall(r"<a href='(petition\.php\?op=faqmodules&amp;module=villages(?:&amp;c=[0-9a-z-]+)?)'>", contents)
                self.assertEqual(1, len(links), contents[:800])
                self.assertEqual([VILLAGES_PAGE], own('villages').findall(contents))
                body = get(html.unescape(links[0]))
                plain = html.unescape(text(body))
                for title, answer in [*VILLAGES, *VILLAGES_MOVED]:
                    self.assertIn(title, plain)
                    self.assertIn(answer, plain)
                self.assertInOrder(body, 'Places', *[title for title, _ in [*VILLAGES, *VILLAGES_MOVED]])

    def test_the_old_villages_help_page_is_gone_and_its_hook_is_not_registered(self):
        """The module no longer listens to faq-toc, in the database or in the files, while it still answers faq-entries."""
        hooks = [row['location'] for row in self.query("SELECT location FROM module_hooks WHERE modulename='villages'")]
        self.assertIn('faq-entries', hooks)
        self.assertNotIn('faq-toc', hooks)
        self.assertEqual([], self.query("SELECT location FROM module_hooks WHERE location='faq-toc' AND modulename IN ('villages','contracts')"))
        self.assertEqual('1.8.0', self.query("SELECT version FROM modules WHERE modulename='villages'")[0]['version'])

    def test_the_bundled_modules_listen_to_the_hook_in_the_database(self):
        """The two bundled modules' rows in module_hooks include faq-entries, and a fixture module's does too."""
        for module in (*BUNDLED, *MODULES):
            self.assertEqual([{'location': 'faq-entries'}],
                             self.query("SELECT location FROM module_hooks WHERE modulename=? AND location='faq-entries'", [module]), module)

    # Maintenance task 125 (issue #189): a module's own page, with a table of contents.

    def toc(self, body):
        """The links of the table of contents and the anchors of the questions, in page order."""
        return TOC.findall(body), ANCHOR.findall(body)

    def test_a_module_with_its_own_page_has_it_with_a_table_of_contents(self):
        """faqentriesc asks for a page of its own. A visitor and a player open it from the contents page's link, which
        carries its title; the page is in the shared page's look (a way back above and below, the groups' headings, the
        numbered questions) with a table of contents at the top, grouped as the page is, whose every link jumps to an
        anchor in front of its question. Before the task the hook's answer had no such page: the address showed the shared
        page, and the contents carried no link."""
        for label, get in (('a visitor', self.visitor), ('a player', self.as_player)):
            with self.subTest(label):
                contents = get('petition.php?op=faq')
                self.assertEqual([LANTERN], own('faqentriesc').findall(contents), 'one link, with its title')
                body = get(LANTERN_URL)
                plain = html.unescape(text(body))
                self.assertEqual(2, plain.count('Return to Contents'))
                self.assertIn(LANTERN, plain)
                self.assertNotIn(NONE, plain)
                self.assertNotIn(MISSING, plain)
                links, anchors = self.toc(body)
                # Grouped as the page is: Game play (1 question), then Places; 50 questions are read in all, so 49 of Places' 55.
                self.assertEqual(50, len(links))
                self.assertEqual(['faq-gameplay-1'] + ['faq-places-%d' % n for n in range(1, 50)], [link for link, _ in links])
                self.assertEqual([link for link, _ in links], anchors, 'every link has its anchor, in the same order')
                self.assertEqual(50, len(set(anchors)), 'the anchors are unique')
                self.assertEqual('1. How<i> do lanterns glow? & why', html.unescape(links[0][1]), 'plain text, the markup shown as text')
                self.assertEqual('1. Lantern question 1?', html.unescape(links[1][1]))
                self.assertEqual('49. Lantern question 49?', html.unescape(links[-1][1]))
                self.assertIn('Questions on this page', plain)
                # The table comes first, then the groups' headings and their questions with their answers.
                self.assertInOrder(body, 'Questions on this page', 'Game play', 'Places', '1. Lantern question 1?')
                self.assertLess(body.index('class="faq-toc"'), body.index("<a id='faq-gameplay-1'>"))
                self.assertIn('Lantern answer 49.', plain)
                self.assertIn('With oil.', plain)

    def test_the_markup_in_a_title_is_text_in_the_table_of_contents_too(self):
        """A question title with HTML and color codes: the table of contents shows the plain text, escaped, as the question
        itself does."""
        body = self.visitor(LANTERN_URL)
        self.assertNotIn('<i> do lanterns', body)
        self.assertIn('How&lt;i&gt; do lanterns glow? &amp; why</a>', body)
        self.assertNotIn('`', html.unescape(text(body)).replace('``', ''))

    def test_a_page_of_its_own_keeps_50_questions_and_the_shared_page_has_none_of_them(self):
        """A module with its own page is read for 50 questions (25 on the shared page): the 50th and after are not shown, and
        none of the module's questions is on the shared page, which keeps the other modules' and has its own table of
        contents by group."""
        plain = html.unescape(text(self.visitor(LANTERN_URL)))
        self.assertIn('Lantern question 49?', plain)
        self.assertNotIn('Lantern question 50?', plain)
        self.assertNotIn('Lantern answer 50.', plain)
        body = self.visitor(PAGE)
        shared = html.unescape(text(body))
        self.assertNotIn('Lantern', shared)
        self.assertNotIn(LANTERN, shared)
        self.assertNotIn('Ferry', shared)
        links, anchors = self.toc(body)
        self.assertEqual([link for link, _ in links], anchors)
        self.assertEqual(['faq-gameplay-1', 'faq-places-1', 'faq-places-2', 'faq-money-1', 'faq-modules-1', 'faq-modules-2'],
                         [link for link, _ in links])
        self.assertEqual(['1. How do the moons work?', '1. Which way to the Mossy Bridge?', '2. Where is the Moon Well?'],
                         [html.unescape(title) for _, title in links[:3]])
        self.assertInOrder(body, 'Questions on this page', 'Game play', '1. How do the moons work?', 'Places', '1. Which way to the Mossy Bridge?', 'Money and items', '1. Long answer', '2. Unknown group question')

    def test_the_contents_page_links_each_own_page_under_the_shared_link_which_shows_only_while_needed(self):
        """The contents lists the shared page first and then one link for each module with a page of its own, in the order
        the modules were asked, each by its title. The shared link shows only while some module is left on it."""
        contents = self.contents()
        shared = LINK.search(contents)
        lantern = own('faqentriesc').search(contents)
        ferry = own('faqentriesd').search(contents)
        self.assertTrue(shared and lantern and ferry, text(contents)[:800])
        self.assertLess(shared.start(), lantern.start())
        self.assertLess(lantern.start(), ferry.start())
        self.assertLess(ferry.start(), contents.index('Thank you,'))
        self.assertEqual([LANTERN], own('faqentriesc').findall(contents))
        # Nothing left on the shared page: its link goes, the own pages' links stay.
        self.off('faqentriesa', 'faqentriesb')
        contents = self.contents()
        self.assertEqual(0, len(LINK.findall(contents)))
        self.assertEqual([LANTERN], own('faqentriesc').findall(contents))
        self.assertEqual(1, len(own('faqentriesd').findall(contents)))
        # A module switched off has no link and no page; back on, both return.
        self.off('faqentriesc')
        self.assertEqual([], own('faqentriesc').findall(self.contents()))
        self.assertIn(MISSING, html.unescape(text(self.visitor(LANTERN_URL))))
        self.on('faqentriesc')
        self.assertEqual([LANTERN], own('faqentriesc').findall(self.contents()))
        self.assertIn('Lantern question 1?', html.unescape(text(self.visitor(LANTERN_URL))))

    def test_a_page_with_no_title_is_named_after_the_module_and_a_title_is_translated_in_its_schema(self):
        """faqentriesd gives no title: its page and its link are "Frequently Asked Questions from <the module's name>", and
        its questions are on that page and not on the shared one. faqentriesc's title is looked up in the schema
        `module-faqentriesc`, and a translation in another module's schema does not apply."""
        default = 'Frequently Asked Questions from F.A.Q. Entries D (synthetic)'
        self.assertEqual([default], own('faqentriesd').findall(self.contents()))
        plain = html.unescape(text(self.visitor(FERRY_URL)))
        self.assertIn(default, plain)
        for text_ in ('Where does the Ferry leave from?', 'The east dock.', 'What does the Ferry cost?', 'Two gold.'):
            self.assertIn(text_, plain)
        self.assertInOrder(self.visitor(FERRY_URL), 'Questions on this page', 'Places', '1. Where does the Ferry leave from?',
                           'Money and items', '1. What does the Ferry cost?')
        self.query('INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)',
                   ['en', 'module-faqentriesc', LANTERN, 'The Guide of Lanterns', 'Test', '1.0'])
        self.query('INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)',
                   ['en', 'module-faqentriesd', LANTERN, 'WRONG SCHEMA', 'Test', '1.0'])
        self.assertEqual(['The Guide of Lanterns'], own('faqentriesc').findall(self.contents()))
        plain = html.unescape(text(self.visitor(LANTERN_URL)))
        self.assertIn('The Guide of Lanterns', plain)
        self.assertNotIn(LANTERN, plain)
        self.assertNotIn('WRONG SCHEMA', plain)

    def test_a_name_that_is_not_an_active_module_with_a_page_shows_no_such_page(self):
        """An unknown module, one without a page of its own (a module of the shared page, or a bundled one), an inactive
        one, an empty name, a name with characters other than letters, digits and _, another case, a name that is too long
        and a list: each shows the F.A.Q.'s frame with "no such page" (200, nothing in the error log), for a visitor and a
        player, and none of them shows a question."""
        self.off('villages')
        names = ['nosuchmodule', 'faqentriesa', 'faqentriesb', 'contracts', 'villages', '', 'FAQENTRIESC', 'faqentriesc%20',
                 'faqentriesc%00', 'faqentriesc%27', '..%2f..%2fetc', '%3cscript%3e', 'faq-entriesc', 'x' * 300, 'module', '0', '%E2%82%AC',
                 'faqentriesc/', 'faqentriesc.php', 'faqentriesc%0a', 'FaqEntriesC']
        for label, get in (('a visitor', self.visitor), ('a player', self.as_player)):
            for name in names + ['[]=faqentriesc', '[a]=faqentriesc']:
                with self.subTest(label + ': ' + name[:30]):
                    address = PAGE + ('&module=' + name if not name.startswith('[') else '&module' + name)
                    body = get(address)
                    plain = html.unescape(text(body))
                    self.assertIn(MISSING, plain)
                    self.assertEqual(2, plain.count('Return to Contents'))
                    for question in ('Lantern question', 'Moon Well', 'Ferry', 'Which way', 'Where is'):
                        self.assertNotIn(question, plain)
                    self.assertNotIn('class="faq-toc"', body)

    def test_the_game_settings_switch_hides_the_module_pages_and_their_links_too(self):
        """Stored 0, the contents carry no link to any module's page and every page of its own says there is no such page, the
        built-in pages stay; stored 1 (or no row) they all return."""
        self.on(*BUNDLED)
        contents = self.contents()
        for module in ('faqentriesc', 'faqentriesd', 'villages', 'contracts'):
            self.assertEqual(1, len(own(module).findall(contents)), module)
        self.switch(0)
        contents = self.contents()
        self.assertEqual(0, len(LINK.findall(contents)))
        for module in ('faqentriesc', 'faqentriesd', 'villages', 'contracts'):
            self.assertEqual([], own(module).findall(contents), module)
            self.assertNotIn('module=' + module, contents)
        self.assertNotIn('op=faqmodules', contents)
        for label, get in (('a visitor', self.visitor), ('a player', self.as_player)):
            with self.subTest(label):
                for url in (LANTERN_URL, FERRY_URL, VILLAGES_URL, CONTRACTS_URL):
                    plain = html.unescape(text(get(url)))
                    self.assertIn(MISSING, plain, url)
                    self.assertNotIn('Lantern question', plain)
                    self.assertNotIn(VILLAGES[0][0], plain)
                    self.assertNotIn(CONTRACTS_BOARD[0], plain)
        self.switch(1)
        for module in ('faqentriesc', 'faqentriesd', 'villages', 'contracts'):
            self.assertEqual(1, len(own(module).findall(self.contents())), module)
        self.assertIn(CONTRACTS_BOARD[0], html.unescape(text(self.visitor(CONTRACTS_URL))))
        self.assertIn('Lantern question 1?', html.unescape(text(self.visitor(LANTERN_URL))))
        self.query("DELETE FROM settings WHERE setting='faqmodules'")
        self.assertIn('Lantern question 1?', html.unescape(text(self.visitor(LANTERN_URL))))

    def test_one_module_cannot_add_for_another_or_see_its_entries(self):
        """Each module is asked on its own, with an empty list, and the game says whose entry it is: the fixture that
        names `villages` in an entry's own keys does not make it Villages' (and cannot translate in its schema), and an
        entry set is never seen by the module asked after it."""
        self.off('faqentriesa')
        self.query('INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)',
                   ['en', 'module-villages', 'Unknown group question', 'STOLEN SCHEMA', 'Test', '1.0'])
        try:
            plain = html.unescape(text(self.visitor(PAGE)))
        finally:
            self.query("DELETE FROM translations WHERE uri='module-villages' AND outtext='STOLEN SCHEMA'")
        self.assertIn('Unknown group question', plain)
        self.assertNotIn('STOLEN SCHEMA', plain)


if __name__ == '__main__':
    unittest.main()
