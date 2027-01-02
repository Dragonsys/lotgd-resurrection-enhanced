"""What the game does for the bundled Villages module (maintenance task 118, issue #173; docs/MAINT118-20261219.md).

The Villages module (modules/villages.php, the clean-room rewrite of the Cities module that task 106 and task 107 tested a
converted copy of) turns the one village into several and leans on core behavior that only it uses: `village.php` for a
village other than the default one, driven by the `villagetext` hook; the `travel` event type, drawn by `module_events()`;
the new day's reset of the day's travels; and a fight on the road, ending in a forest death. These tests run the real
module beside the converted race modules of task 105 (tests/fixtures/race-modules/), which are installed and activated on
the module manager as a host does, and check each of those through the player's own pages. Travel is a POST of the page's
own form with its one-use token, so the tests press forms, and what the old module let a request decide (the road's
danger, the free ride of a Superuser link, a "continue" that skipped the cost) are refusals here. The fixtures are not
part of the package.

As test_race_modules_http.py, the server runs on a symlinked copy of the tree whose modules folder adds the fixtures and
whose lib folder has a compatible list naming them, with its own configuration file, on the installed test database the
shard's install left, with mail going to a capture; the accounts and rows are the class's own and are removed.
"""
import hashlib
import html
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
import urllib.parse

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server, link_game_tree  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

STAFF = 'VillagesCoreStaff'
PLAYER = 'VillagesCorePlayer'
DEVELOPER = 'VillagesCoreDeveloper'
USERS = 'VillagesCoreUsers'
SU_MANAGE_MODULES = 65536
SU_DEVELOPER = 2048
SU_EDIT_USERS = 64
FIXTURES = ROOT / 'tests' / 'fixtures'
SOURCES = {'racegnome': FIXTURES / 'race-modules' / 'racegnome.php',
           'racetestvillage': FIXTURES / 'race-modules' / 'racetestvillage.php'}
MODULES = tuple(SOURCES)
VERSIONS = {'racegnome': '1.34', 'racetestvillage': '1.0'}
# The bundled modules with an event of the travel type: the tests turn on the ones they draw from.
TRAVEL_EVENTS = ('findgold', 'findgem', 'glowingstream')
GNOME = 'Elysombra'
TESTVILLE = 'Testville'
# The page's scene banner: (the scene's file name, its alt text).
SCENE = re.compile(r'class="rz-scene-img" src="[^"]*?/scenes/([a-z]+)\.(?:webp|png|svg)[^"]*" alt="([^"]*)"')


class VillagesCoreHttpTests(game_clock.ClockPinned):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-villages-core-')
        work = Path(cls.work.name)
        os.chmod(work, 0o755)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        link_game_tree(ROOT, cls.tree, leave_out={'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'lib'})
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        # The game checks that an active module's file is in its own modules folder (the real tree's, for the symlinked
        # code), so the fixtures are put there and removed with the class.
        cls.fixtures = [ROOT / 'modules' / (module + '.php') for module in MODULES]
        for path in cls.fixtures:
            if path.exists():
                raise RuntimeError('Refusing to use an existing ' + str(path))
        cls.addClassCleanup(cls.drop_fixtures)
        listed = {}
        for module, path in zip(MODULES, cls.fixtures):
            source = SOURCES[module].read_text(encoding='utf-8')
            path.write_text(source, encoding='utf-8')
            listed[module] = hashlib.sha256(source.replace('\r\n', '\n').encode()).hexdigest()
        lib = cls.tree / 'lib'
        lib.mkdir()
        for entry in (ROOT / 'lib').iterdir():
            if entry.name != 'compatible-modules.json':
                os.symlink(entry, lib / entry.name)
        (lib / 'compatible-modules.json').write_text(json.dumps({'format': 1, 'modules': {
            m: [{'version': VERSIONS[m], 'commit': 'a' * 40, 'min_game': '1.5.0', 'files': {'modules/%s.php' % m: h}}]
            for m, h in sorted(listed.items())}}, indent=2) + '\n')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        cls.accounts = {}
        cls.installed = False
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts[STAFF] = cls.make_account(STAFF, SU_MANAGE_MODULES)
            cls.accounts[PLAYER] = cls.make_account(PLAYER, 0)
            cls.accounts[DEVELOPER] = cls.make_account(DEVELOPER, SU_DEVELOPER)
            cls.accounts[USERS] = cls.make_account(USERS, SU_EDIT_USERS)
            watched = list(TRAVEL_EVENTS) + ['darkhorse', 'villages']
            cls.bundled_active = {row['modulename']: row['active'] for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (' + ','.join('?' * len(watched)) + ')', watched)}
            cls.village = cls.query("SELECT value FROM settings WHERE setting='villagename'")[0]['value']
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
                for module, active in getattr(cls, 'bundled_active', {}).items():
                    cls.query('UPDATE modules SET active=? WHERE modulename=?', [active, module])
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
        self.set_modules(**{m: 0 for m in MODULES}, **{m: 0 for m in TRAVEL_EVENTS}, darkhorse=0, villages=0)
        self.query("DELETE FROM module_settings WHERE modulename IN ('villages','racegnome','racetestvillage') AND setting NOT IN ('villagename')")
        self.query("DELETE FROM module_userprefs WHERE modulename='villages'")
        self.reset_villages()

    def reset_villages(self):
        """The villages a test added are removed again: the main village, and what it hides, stay."""
        main = self.query('SELECT villageid FROM villages_list WHERE capital=1')[0]['villageid']
        for table in ('villages_text', 'villages_block'):
            self.query('DELETE FROM ' + table + ' WHERE villageid<>?', [main])
        self.query('DELETE FROM villages_route')
        self.query('DELETE FROM villages_list WHERE capital=0')
        self.query("DELETE FROM module_objprefs WHERE modulename='villages' AND objtype='village'")

    def add_village(self, name, **columns):
        """A village of the villages module, on the roads unless the columns say otherwise: its id."""
        values = {'name': name, 'capital': 0, 'active': 1, 'author': '', 'chat': 1, 'travel': 1, 'sort': 0}
        values.update(columns)
        self.query('INSERT INTO villages_list (' + ','.join(values) + ') VALUES (' + ','.join('?' * len(values)) + ')', list(values.values()))
        return self.query('SELECT villageid FROM villages_list WHERE name=?', [name])[0]['villageid']

    def tearDown(self):
        self.reset_villages()
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            self.assertEqual([], [line for line in log.read().splitlines() if line.strip()])

    # The module manager: the fixtures are installed as a host does; each test turns on the ones it needs.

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
        cls.installed = True

    def set_modules(self, **states):
        for module, active in states.items():
            self.query('UPDATE modules SET active=? WHERE modulename=?', [int(active), module])

    def setting(self, module, setting, value):
        self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, setting, str(value)])

    def pref(self, login, setting, value=None):
        """The villages module's preference of the player: set it (a value) or read it (None)."""
        acctid = self.accounts[login]
        if value is None:
            rows = self.query("SELECT value FROM module_userprefs WHERE modulename='villages' AND setting=? AND userid=?", [setting, acctid])
            return rows[0]['value'] if rows else None
        self.query("DELETE FROM module_userprefs WHERE modulename='villages' AND setting=? AND userid=?", [setting, acctid])
        self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('villages',?,?,?)", [setting, acctid, str(value)])
        return None

    # Players.

    def now(self):
        return self.query('SELECT NOW() AS n')[0]['n']

    def prepare(self, login, **columns):
        """A character in the village with a race, a specialty and nothing due, or as the columns say."""
        # The game's own specialty, always on offer (maintenance task 171: the specialty modules are off here). The character's race is
        # one no village belongs to: a Human is the game's own race and has Romar as home from the first village page (task 174).
        values = {'race': 'Wayfarer', 'specialty': self.character_specialty, 'dragonkills': 0, 'dragonpoints': 'a:0:{}', 'age': 1, 'level': 1, 'alive': 1, 'hitpoints': 10,
                  'maxhitpoints': 10, 'location': self.village, 'specialinc': '', 'specialmisc': '', 'lastnewday': '', 'lasthit': self.now(),
                  'turns': 10, 'bufflist': 'a:0:{}', 'badguy': '', 'prefs': 'a:0:{}', 'sex': 0, 'locked': 0, 'loggedin': 0, 'gold': 0, 'experience': 0,
                  'attack': 1, 'defense': 1, 'goldinbank': 0, 'weapon': 'Fists', 'armor': 'T-Shirt'}
        values.update(columns)
        names = list(values)
        self.query('UPDATE accounts SET ' + ','.join('`%s`=?' % n for n in names) + ' WHERE acctid=?', [*values.values(), self.accounts[login]])
        self.query('DELETE FROM module_userprefs WHERE modulename=? AND userid=?', ['villages', self.accounts[login]])

    def account(self, login, *columns):
        return self.query('SELECT ' + ','.join(columns or ('race', 'location')) + ' FROM accounts WHERE acctid=?', [self.accounts[login]])[0]

    def player(self, login):
        """A browser signed in as the player, through the home page's form."""
        acctid = self.accounts[login]
        self.query("UPDATE accounts SET restorepage='village.php', allowednavs='a:0:{}' WHERE acctid=?", [acctid])
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
        browser = Browser(self.port)
        status, _, page = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(page, lambda target: target == 'login.php')[1], 'name': login, 'password': home.PASSWORD})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        return browser

    def get(self, browser, login, path):
        """The page, as the one navigation the player's last page allowed."""
        key = path.removeprefix('staff/')  # the stored links are kept by page key
        value = 'a:1:{s:%d:"%s";b:1;}' % (len(key), key)
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', [value, self.accounts[login]])
        hops = self.follow(browser, path)
        return hops[-1][1], hops[-1][3]

    def hrefs(self, body):
        return [html.unescape(h) for h in re.findall(r'<a [^>]*href="([^"]+)"', body)]


    def pages(self, body):
        """The pages the links of a page lead to (the part before the query)."""
        return {href.split('?')[0].split('#')[0] for href in self.hrefs(body)}

    def visit(self, login, **columns):
        """The village page of a player prepared as the columns say: (browser, body)."""
        self.prepare(login, **columns)
        browser = self.player(login)
        status, body = self.get(browser, login, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        return browser, body

    def travel(self, login, **columns):
        """The player at the village, then the Travel page: (browser, the Travel page)."""
        browser, body = self.visit(login, **columns)
        return browser, self.press(browser, body, 'runmodule.php?module=villages&op=travel')[2]

    def road(self, danger=100, special=0, **settings):
        """The villages module with a road on which the player is waylaid every time (a chance of 100 at 31 Dragon Kills, where
        the chance is not scaled down), and the chance of an event on it."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'safechance', danger)
        self.setting('villages', 'dangerchance', danger)
        self.setting('villages', 'travelspecialchance', special)
        self.setting('villages', 'newest-' + GNOME, 0)
        for name, value in settings.items():
            self.setting('villages', name, value)

    def forms(self, body):
        parser = Forms()
        parser.feed(body)
        return [(html.unescape(target), dict(fields)) for target, fields in parser.forms]

    def road_form(self, body, city=GNOME, su=False, dangerous=None):
        """The form of the Travel page that sets out for `city`: (address, fields)."""
        found = []
        for action, fields in self.forms(body):
            query = urllib.parse.parse_qs(urllib.parse.urlparse(action).query)
            if query.get('op') == ['travel'] and query.get('city') == [city] and (query.get('su') == ['1']) == su:
                found.append((action, fields))
        self.assertGreaterEqual(len(found), 1, [a for a, _ in self.forms(body)])
        return found[0]

    def drive(self, browser, body, op, limit=150):
        """Presses the fight's Fight button ('fight'), or its Run button ('run'), until the page has none."""
        want = 'op=flee' if op == 'run' else 'op=fight'
        for _ in range(limit):
            forms = [(a, f) for a, f in self.forms(body) if 'module=villages' in a and want in a]
            if not forms:
                return body
            body = self.follow(browser, *forms[0])[-1][3]
        self.fail('the fight did not end: ' + text(body)[:600])

    def embark(self, browser, body, city=GNOME):
        """Sets out for `city` from the Travel page (a POST of its form): the page the journey ends on."""
        action, fields = self.road_form(body, city)
        return self.follow(browser, action, fields)[-1][3]

    # The village: a location other than the default one, its texts and the features it hides.

    def village_name(self):
        return html.unescape(self.village)

    def visit_capital(self, login, home=GNOME, **columns):
        """A player whose home is another village, in the main village: (browser, body)."""
        self.prepare(login, **columns)
        self.pref(login, 'homecity', home)
        browser = self.player(login)
        status, body = self.get(browser, login, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        return browser, body

    def test_the_main_village_hides_the_forest_training_and_the_shops_from_a_visitor(self):
        """In the main village a visitor (a player whose home is another village) has the forest, training, the weapon shop and
        the armor shop hidden by `blocknav()`; the page that gets the player ready for the forest (which offers the forest and
        the shops itself) goes with them. The main village's own people, and everybody while the module is off, see all of it."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'newest-' + GNOME, 0)
        _, body = self.visit_capital(PLAYER)
        pages = self.pages(body)
        for hidden in ('forest.php', 'train.php', 'weapons.php', 'armor.php', 'getready.php'):
            self.assertNotIn(hidden, pages, hidden)
        for kept in ('runmodule.php', 'healer.php', 'inn.php', 'bank.php', 'stables.php', 'hof.php'):
            self.assertIn(kept, pages, kept)
        self.assertRegex(body, r'href="runmodule\.php\?module=villages&amp;op=travel')
        self.assertIn("Healer's Hut", text(body))
        # A player who lives in the main village has all of it.
        _, body = self.visit(PLAYER)
        self.assertTrue({'forest.php', 'train.php', 'weapons.php', 'armor.php'} <= self.pages(body), self.pages(body))
        # With the module off nothing of this shows.
        self.set_modules(villages=0, racegnome=0)
        _, body = self.visit(PLAYER)
        self.assertIn(self.village_name() + ' Square', text(body))
        self.assertTrue({'forest.php', 'train.php', 'weapons.php', 'armor.php', 'getready.php'} <= self.pages(body), self.pages(body))
        self.assertNotRegex(body, r'module=villages')

    def test_a_home_village_is_named_by_its_module_and_hides_the_inn_the_stables_and_the_rock(self):
        """A player in the village that is the home village of their race: the module's text (racegnome's), and what the
        villages module blocks there (inn, stables, rock, Hall of Fame, mercenary camp), while the forest, training and shops
        stay."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'newest-' + GNOME, 0)
        self.prepare(PLAYER, race='Gnome', location=GNOME)
        self.pref(PLAYER, 'homecity', GNOME)
        browser = self.player(PLAYER)
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertEqual(GNOME, self.account(PLAYER)['location'])
        self.assertIn(GNOME + ' City', text(body))
        self.assertIn('Gem-Encrusted Gates', text(body))
        pages = self.pages(body)
        for hidden in ('inn.php', 'stables.php', 'rock.php', 'hof.php', 'mercenarycamp.php'):
            self.assertNotIn(hidden, pages, hidden)
        for kept in ('forest.php', 'train.php', 'weapons.php', 'armor.php', 'getready.php', 'bank.php'):
            self.assertIn(kept, pages, kept)

    def test_another_village_hides_training_and_the_rest_that_belongs_to_the_home_village(self):
        """A player away from home (in the village of a race that is not theirs): training, the inn, the stables, the rock and
        the Hall of Fame are blocked; the forest and the shops are there."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'newest-' + GNOME, 0)
        self.prepare(PLAYER, location=GNOME)
        browser = self.player(PLAYER)
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertEqual(GNOME, self.account(PLAYER)['location'])
        pages = self.pages(body)
        for hidden in ('train.php', 'inn.php', 'stables.php', 'rock.php', 'hof.php'):
            self.assertNotIn(hidden, pages, hidden)
        for kept in ('forest.php', 'weapons.php', 'armor.php', 'getready.php', 'bank.php'):
            self.assertIn(kept, pages, kept)

    def test_the_get_ready_page_offers_only_what_the_village_does(self):
        """getready.php offers the forest, the healer, the bank and the two shops, and lists the shops' wares. It runs the
        `villagetext` hooks as village.php does, so the main village (no forest, no shops for a visitor) does not offer
        them there, and lists no wares; a village that keeps them does."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'newest-' + GNOME, 0)
        for location, offered in ((GNOME, True), (self.village_name(), False)):
            self.prepare(PLAYER, location=location, lastnewday='')
            self.pref(PLAYER, 'homecity', 'Nowhere Yet' if location == GNOME else GNOME)
            browser = self.player(PLAYER)
            status, body = self.get(browser, PLAYER, 'village.php')
            self.assertEqual(200, status, text(body)[:800])
            if not offered:
                self.assertNotIn('getready.php', self.pages(body))
            status, body = self.get(browser, PLAYER, 'getready.php')
            self.assertEqual(200, status, text(body)[:800])
            pages = self.pages(body)
            for page in ('forest.php', 'weapons.php', 'armor.php'):
                self.assertEqual(offered, page in pages, location + ' ' + page)
            self.assertEqual(offered, 'The shops' in text(body), location)
            for page in ('healer.php', 'bank.php'):
                self.assertIn(page, pages)

    def test_a_village_of_the_module_is_a_place_with_its_own_texts_and_blocks(self):
        """A village an administrator adds (a row of the module) is a place while it is switched on: the title, the headings
        and the text it holds replace the village page's, its blocked navs are gone, and a player left there when it is
        switched off is put back in the main village."""
        self.set_modules(villages=1)
        main = self.query('SELECT villageid FROM villages_list WHERE capital=1')[0]['villageid']
        place = self.add_village('Marshgate')
        self.query("INSERT INTO villages_text (villageid,topic,body) VALUES (?, 'title', 'Marshgate, Town of Reeds')", [place])
        self.query("INSERT INTO villages_text (villageid,topic,body) VALUES (?, 'text', 'The reed-cutters mutter by the dyke.')", [place])
        for target in ('inn.php', 'weapons.php'):
            self.query("INSERT INTO villages_block (villageid,kind,target,visitors) VALUES (?, 'nav', ?, 0)", [place, target])
        _, body = self.visit(PLAYER, location='Marshgate')
        self.assertEqual('Marshgate', self.account(PLAYER)['location'])
        self.assertIn('Marshgate, Town of Reeds', text(body))
        self.assertIn('The reed-cutters mutter by the dyke.', text(body))
        pages = self.pages(body)
        for hidden in ('inn.php', 'weapons.php'):
            self.assertNotIn(hidden, pages, hidden)
        for kept in ('forest.php', 'armor.php', 'bank.php'):
            self.assertIn(kept, pages, kept)
        self.query('UPDATE villages_list SET active=0 WHERE villageid=?', [place])
        _, body = self.visit(PLAYER, location='Marshgate')
        self.assertEqual(self.village, self.account(PLAYER)['location'])
        self.assertNotIn('Marshgate, Town of Reeds', text(body))
        self.assertNotEqual(main, place)

    # The race module with a village of its own (task 105's fixture) with the module on and off.

    def choose_race(self, login, race):
        self.prepare(login, race='0', specialty='', age=0, lasthit='2000-01-01 00:00:00')
        browser = self.player(login)
        status, body = self.get(browser, login, 'newday.php')
        self.assertEqual(200, status, text(body)[:800])
        parser = Forms()
        parser.feed(body)
        forms = {dict(fields)['setrace']: (target, dict(fields)) for target, fields in parser.forms if 'setrace' in dict(fields)}
        self.assertIn(race, forms, text(body)[:600])
        target, fields = forms[race]
        status, _, body = browser.request(html.unescape(target), fields)
        self.assertEqual(200, status, text(body)[:800])
        return browser

    def test_a_race_with_a_village_of_its_own_lands_in_it_with_the_module_and_in_the_main_village_without(self):
        """racetestvillage's setrace moves its player to Testville. With the villages module active that village is a place (the
        module registers it with the villages-register hook, task 141) and its home village is recorded; without it the player is in the main village
        (`resurrection_race_location()`), and is not stranded in a village that is no place. racegnome does the same for its
        village."""
        for race, city in (('Testling', TESTVILLE), ('Gnome', GNOME)):
            self.set_modules(villages=1, racegnome=1, racetestvillage=1)
            self.setting('villages', 'newest-' + GNOME, 0)
            self.choose_race(PLAYER, race)
            self.assertEqual(city, self.account(PLAYER)['location'], race)
            self.assertEqual(city, self.pref(PLAYER, 'homecity'), race)
            self.set_modules(villages=0, racegnome=1, racetestvillage=1)
            self.query("DELETE FROM module_userprefs WHERE modulename='villages' AND userid=?", [self.accounts[PLAYER]])
            self.choose_race(PLAYER, race)
            self.assertEqual(self.village, self.account(PLAYER)['location'], race)
            self.assertIsNone(self.pref(PLAYER, 'homecity'), race)

    def test_a_player_left_in_a_village_that_is_no_place_any_more_is_put_back_in_the_main_village(self):
        """The module switched off with players still out in a village: village.php puts them in the main village and shows its
        navs."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'newest-' + GNOME, 0)
        self.set_modules(villages=0)
        _, body = self.visit(PLAYER, location=GNOME)
        self.assertEqual(self.village, self.account(PLAYER)['location'])
        self.assertTrue({'forest.php', 'train.php', 'inn.php'} <= self.pages(body))

    # The roads: a journey is a POST of the page's own form.

    def test_a_road_asked_for_with_a_get_shows_the_journey_and_moves_nobody(self):
        """The address of a road (the old module's travel link) only shows what the journey costs and the form that makes it:
        nobody is moved, nothing is paid and no ambush is rolled by following a link."""
        self.road(special=0)
        browser, body = self.travel(PLAYER, turns=5)
        link = '/runmodule.php?module=villages&op=travel&city=' + urllib.parse.quote(GNOME)
        status, body = self.get(browser, PLAYER, link.lstrip('/'))
        self.assertEqual(200, status, text(body)[:600])
        self.assertIn('Set out for ' + GNOME, text(body))
        self.assertEqual(self.village, self.account(PLAYER, 'location')['location'])
        self.assertEqual('5', self.account(PLAYER, 'turns')['turns'])
        self.assertIn(self.pref(PLAYER, 'traveltoday'), (None, '0'))
        self.assertEqual('', self.account(PLAYER, 'badguy')['badguy'])

    def test_a_forged_or_replayed_journey_is_refused(self):
        """A journey without the form's one-use token is refused, and so is the same form posted again after it was used or
        with the address of another road: the player stays where they are and pays nothing."""
        self.road(danger=0)
        browser, body = self.travel(PLAYER, turns=5)
        action, fields = self.road_form(body)
        stripped = {name: value for name, value in fields.items() if name != 'action_token'}
        status, _, refused = browser.request(action, stripped)
        self.assertEqual(409, status, text(refused)[:400])
        self.assertEqual(self.village, self.account(PLAYER, 'location')['location'])
        status, hdrs, refused = browser.request(action + '&su=1', fields)
        self.assertTrue(status >= 400 or 'badnav.php' in str(hdrs.get('Location')), str(hdrs.get('Location')) + text(refused)[:400])
        self.assertEqual((self.village, '5'), tuple(self.account(PLAYER, 'location', 'turns').values()))
        self.assertIn(self.pref(PLAYER, 'traveltoday'), (None, '0'))
        hops = self.follow(browser, action, fields)
        self.assertEqual(GNOME, self.account(PLAYER, 'location')['location'], text(hops[-1][3])[:400])
        self.assertEqual('1', self.pref(PLAYER, 'traveltoday'))
        self.query('UPDATE accounts SET location=? WHERE acctid=?', [self.village, self.accounts[PLAYER]])
        status, hdrs, refused = browser.request(action, fields)
        self.assertTrue(status >= 400 or 'badnav.php' in str(hdrs.get('Location')), text(refused)[:400])
        self.assertEqual(self.village, self.account(PLAYER, 'location')['location'])
        self.assertEqual('1', self.pref(PLAYER, 'traveltoday'))

    def test_the_server_decides_how_dangerous_a_road_is(self):
        """The old module took the road's danger from the request (`d`). Here the stored village's own setting and the
        roads' rule decide: a road to a village that is marked dangerous is dangerous whatever the address says, and one
        marked safe is safe."""
        self.road(danger=100)
        self.setting('villages', 'safechance', 0)
        self.add_village('Redroad', travel=2)
        self.add_village('Greenroad', travel=1)
        browser, body = self.travel(PLAYER, dragonkills=31, turns=5)
        for city, address, ambushed in (('Redroad', '', True), ('Greenroad', '&d=1', False)):
            self.query('UPDATE accounts SET location=?, badguy=?, specialinc=? WHERE acctid=?', [self.village, '', '', self.accounts[PLAYER]])
            self.pref(PLAYER, 'trip', '')
            self.query("DELETE FROM module_userprefs WHERE modulename='villages' AND setting='traveltoday' AND userid=?", [self.accounts[PLAYER]])
            browser, body = self.travel(PLAYER, dragonkills=31, turns=5)
            action, fields = self.road_form(body, city)
            hops = self.follow(browser, action, fields)
            body = hops[-1][3]
            if ambushed:
                self.assertIn('You are ambushed', text(body), city)
                self.assertIn('module=villages&op=fight', ' '.join(a for a, _ in self.forms(body)))
            else:
                self.assertNotIn('You are ambushed', text(body), city)
                self.assertEqual(city, self.account(PLAYER, 'location')['location'], repr([h[:2] for h in hops]) + action + repr(fields) + text(body)[:300])

    def test_a_staff_road_is_for_staff_only(self):
        """A Superuser road (`su=1`) costs nothing and rolls no ambush, and is for the staff who edit users: a player's own post
        of it, with a form they were given for the ordinary road, is refused. A staff member's goes through."""
        self.road()
        browser, body = self.travel(PLAYER, dragonkills=31, turns=5)
        self.assertNotIn('Staff: go to', text(body))
        action, fields = self.road_form(body)
        status, hdrs, refused = browser.request(action + '&su=1', fields)
        self.assertTrue(status >= 400 or 'badnav.php' in str(hdrs.get('Location')), str(hdrs.get('Location')) + text(refused)[:400])
        self.assertEqual((self.village, '5'), tuple(self.account(PLAYER, 'location', 'turns').values()))
        browser, body = self.travel(USERS, dragonkills=31, turns=5)
        self.assertIn('Staff: go to ' + GNOME, text(body))
        action, fields = self.road_form(body, GNOME, su=True)
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertEqual((GNOME, '5', '', ''), tuple(self.account(USERS, 'location', 'turns', 'badguy', 'specialinc').values()))
        self.assertIn(self.pref(USERS, 'traveltoday'), (None, '0'))

    def test_a_journey_takes_a_free_journey_and_then_a_forest_fight(self):
        """A journey uses one of the day's free journeys (`allowance`) while any is left, then a forest fight, and a player with
        neither cannot set out."""
        self.road(danger=0, allowance=1)
        browser, body = self.travel(PLAYER, turns=5)
        self.assertIn('1 free journey', text(body))
        self.embark(browser, body)
        self.assertEqual(('1', '5'), (self.pref(PLAYER, 'traveltoday'), self.account(PLAYER, 'turns')['turns']))
        self.query('UPDATE accounts SET location=? WHERE acctid=?', [self.village, self.accounts[PLAYER]])
        browser, body = self.visit(PLAYER, turns=5)
        self.pref(PLAYER, 'traveltoday', 1)
        body = self.press(browser, body, 'runmodule.php?module=villages&op=travel')[2]
        self.assertIn('costs a forest fight', text(body))
        self.embark(browser, body)
        self.assertEqual(('1', '4', GNOME), (self.pref(PLAYER, 'traveltoday'), self.account(PLAYER, 'turns')['turns'], self.account(PLAYER, 'location')['location']))
        browser, body = self.visit(PLAYER, turns=0)
        self.pref(PLAYER, 'traveltoday', 1)
        body = self.press(browser, body, 'runmodule.php?module=villages&op=travel')[2]
        self.assertIn('too worn out to travel', text(body))
        self.assertNotIn('Go to ' + GNOME, text(body))

    def test_continuing_a_journey_that_was_never_started_is_refused(self):
        """The old module's `continue=1` skipped the cost and drew the ambush again. The continue page of this one finishes only
        the journey an ambush or an event left stored: with none stored it is refused, and nobody is moved."""
        self.road()
        browser, body = self.visit(PLAYER, turns=5)
        status, body = self.get(browser, PLAYER, 'runmodule.php?module=villages&op=continue')
        self.assertEqual(409, status, text(body)[:400])
        status, body = self.get(browser, PLAYER, 'runmodule.php?module=villages&op=travel&city=' + urllib.parse.quote(GNOME) + '&continue=1')
        self.assertEqual(200, status, text(body)[:400])
        self.assertEqual((self.village, '5'), tuple(self.account(PLAYER, 'location', 'turns').values()))

    # The travel event type.

    def test_a_travel_event_is_drawn_on_the_road_at_the_chance_the_module_sets(self):
        """On a road with a waylaying chance of 100%, `module_events("travel", travelspecialchance)` draws the event the bundled
        glowingstream offers (its chance forced to 100) when the module's chance is 100, and never at 0, where the road ends
        in the fight. The journey is the player's own choice, so the event runs at once, under the module's own address."""
        self.road(special=100)
        self.set_modules(glowingstream=1)
        self.query("UPDATE module_event_hooks SET event_chance='return 100;' WHERE modulename='glowingstream' AND event_type='travel'")
        browser, body = self.travel(PLAYER, dragonkills=31)
        body = self.embark(browser, body)
        self.assertIn('glowing water', text(body))
        self.assertIn('Drink', text(body))
        self.assertTrue(all('module=villages' in a or 'runmodule.php' in a for a in self.hrefs(body) if 'eventhandler' in a or 'op=' in a), self.hrefs(body))
        self.setting('villages', 'travelspecialchance', 0)
        self.query('UPDATE accounts SET location=?, specialinc=? WHERE acctid=?', [self.village, '', self.accounts[PLAYER]])
        self.pref(PLAYER, 'trip', '')
        browser, body = self.travel(PLAYER, dragonkills=31)
        body = self.embark(browser, body)
        self.assertNotIn('glowing water', text(body))
        self.assertIn('op=fight', ' '.join(a for a, _ in self.forms(body)))

    # The new day.

    def new_day(self, browser, login):
        """A new day that is due: through its page, and its Continue form if the page asks for one."""
        self.query("UPDATE accounts SET lastnewday='', lasthit='2000-01-01 00:00:00' WHERE acctid=?", [self.accounts[login]])
        status, body = self.get(browser, login, 'newday.php')
        self.assertEqual(200, status, text(body)[:800])
        forms = [(t, f) for t, f in self.forms(body) if t.startswith('newday.php?continue=1')]
        if forms:
            status, _, body = browser.request(forms[0][0], dict(forms[0][1]))
            self.assertEqual(200, status, text(body)[:800])
        self.assertNotEqual('', self.account(login, 'lastnewday')['lastnewday'])

    def test_a_new_day_resets_the_days_travels(self):
        """The module's `newday` hook sets `traveltoday` to 0 when the new day rolls over."""
        self.set_modules(villages=1)
        self.prepare(PLAYER, race='Human')  # a new day asks a player with no race on offer to choose one (task 174)
        browser = self.player(PLAYER)
        self.pref(PLAYER, 'traveltoday', 2)
        self.new_day(browser, PLAYER)
        self.assertEqual('0', self.pref(PLAYER, 'traveltoday'))

    def test_a_resurrection_by_ramius_does_not_reset_the_days_travels(self):
        """Early resurrection runs the `newday` hook with `resurrection` set to 'true', which the module's hook reads: it is no
        new day, so the travels already made stay counted."""
        self.set_modules(villages=1)
        self.prepare(PLAYER, race='Human')
        browser = self.player(PLAYER)
        self.new_day(browser, PLAYER)
        self.query("UPDATE accounts SET alive=0, hitpoints=0, deathpower=100, soulpoints=10, gravefights=3 WHERE acctid=?", [self.accounts[PLAYER]])
        self.pref(PLAYER, 'traveltoday', 2)
        status, body = self.get(browser, PLAYER, 'newday.php?resurrection=true')
        self.assertEqual(200, status, text(body)[:800])
        action, fields = self.form(body, lambda target: html.unescape(target) == 'newday.php?resurrection=true')
        status, _, done = browser.request(html.unescape(action), fields)
        self.assertEqual(200, status, text(done)[:800])
        self.assertGreater(int(self.account(PLAYER, 'hitpoints')['hitpoints']), 0)
        self.assertEqual('2', self.pref(PLAYER, 'traveltoday'))

    # The fight on the road: a forest death, running away and a victory under the game's combat.

    def test_a_fight_on_the_road_that_the_player_loses_is_a_forest_death(self):
        """Losing the ambush is the forest's defeat: the player is dead, the gold is gone, a tenth of the experience is lost, the
        death summary names the road, and the Shades and the New Day are not refused by the fight left stored."""
        self.road()
        browser, body = self.travel(PLAYER, dragonkills=31, level=50, hitpoints=1, maxhitpoints=100, gold=77, experience=1000)
        body = self.drive(browser, self.embark(browser, body), 'fight')
        shown = text(body)
        self.assertIn('You died', shown)
        row = self.account(PLAYER, 'alive', 'gold', 'experience', 'hitpoints', 'location')
        self.assertEqual(('0', '0', '900'), (row['alive'], row['gold'], row['experience']))
        self.assertEqual(0, int(row['hitpoints']))
        status, body = self.get(browser, PLAYER, 'shades.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertEqual('', self.account(PLAYER, 'badguy')['badguy'])
        self.assertEqual('', self.pref(PLAYER, 'trip') or '')
        self.assertGreater(int(self.query("SELECT COUNT(*) AS n FROM news WHERE accountid=?", [self.accounts[PLAYER]])[0]['n']), 0)

    def test_running_away_from_the_road_ends_the_fight_and_the_forest_is_open_again(self):
        """Running away (a `fleechance` escape each try, and with `coward` on it costs another of the day's journeys) ends the
        fight: the player is back where they set off, alive."""
        self.road(coward=1, fleechance=40)
        browser, body = self.travel(PLAYER, dragonkills=31, level=50, hitpoints=100, maxhitpoints=100, gold=77, experience=1000, turns=0)
        body = self.drive(browser, self.embark(browser, body), 'run')
        self.assertIn('slip away', text(body))
        self.assertEqual(self.village, self.account(PLAYER, 'location')['location'])
        self.assertEqual('2', self.pref(PLAYER, 'traveltoday'))
        self.assertEqual(('1', '77', '1000'), tuple(self.account(PLAYER, 'alive', 'gold', 'experience').values()))
        self.assertEqual('', self.pref(PLAYER, 'trip') or '')
        self.forest_is_open(browser, body)

    def forest_is_open(self, browser, body):
        """From the page the road ended on: to a village with a forest, the forest, and a search that starts a fight."""
        self.query("UPDATE accounts SET turns=5, location=? WHERE acctid=?", [GNOME, self.accounts[PLAYER]])
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        forest = next(h for h in self.hrefs(body) if h.startswith('forest.php'))
        hops = self.follow(browser, forest)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        search = next(h for h in self.hrefs(hops[-1][3]) if 'op=search' in h and 'type=' not in h)
        hops = self.follow(browser, search)
        action, fields = self.form(hops[-1][3], lambda target: html.unescape(target).startswith('forest.php?op=search'))
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertNotIn('Forest combat unavailable', text(hops[-1][3]))
        self.assertIn('You have encountered', text(hops[-1][3]))

    def test_winning_the_road_fight_continues_the_journey_and_the_forest_is_open(self):
        """A victory pays the creature's experience and offers to continue; the continue form finishes the journey that was
        paid for, with no new cost and no new roll, and the fight left stored does not close the forest."""
        self.road()
        browser, body = self.travel(PLAYER, dragonkills=31, level=1, hitpoints=1000, maxhitpoints=1000, attack=30, defense=30, experience=5, turns=5)
        body = self.drive(browser, self.embark(browser, body), 'fight')
        self.assertIn('Continue your journey', text(body))
        self.assertGreater(int(self.account(PLAYER, 'experience')['experience']), 5)
        self.assertEqual('1', self.account(PLAYER, 'alive')['alive'])
        paid = (self.pref(PLAYER, 'traveltoday'), self.account(PLAYER, 'turns')['turns'])
        self.setting('villages', 'safechance', 0)
        self.setting('villages', 'dangerchance', 0)
        action, fields = next((a, f) for a, f in self.forms(body) if 'op=continue' in a)
        status, _, refused = browser.request(action, {k: v for k, v in fields.items() if k != 'action_token'})
        self.assertEqual(409, status, text(refused)[:400])
        body = self.follow(browser, action, fields)[-1][3]
        self.assertEqual(GNOME, self.account(PLAYER, 'location')['location'])
        self.assertEqual(paid, (self.pref(PLAYER, 'traveltoday'), self.account(PLAYER, 'turns')['turns']))
        self.assertIn('forest.php', self.pages(body))
        self.forest_is_open(browser, body)

    # A fight of another page that waits while the player is on the roads (maintenance task 154, issue #245): Travel answers only
    # for its own ambush, and everything else goes back to the page that owns it.

    def php_value(self, value):
        """A PHP serialize() of a string, an integer, a list or a dict, as the game stores a fight."""
        if isinstance(value, str):
            return 's:%d:"%s";' % (len(value.encode()), value)
        if isinstance(value, int):
            return 'i:%d;' % value
        items = list(value.items()) if isinstance(value, dict) else list(enumerate(value))
        return 'a:%d:{%s}' % (len(items), ''.join(self.php_value(k) + self.php_value(v) for k, v in items))

    def stored_fight(self, login, kind):
        """A fight of the given kind, stored as a page of the game keeps one."""
        foe = {'creaturename': 'A Foe', 'creaturehealth': 10}
        self.query('UPDATE accounts SET badguy=? WHERE acctid=?', [self.php_value({'enemies': [foe], 'options': {'type': kind}}), self.accounts[login]])

    def open_travel(self, browser, login):
        """The Travel page, as the one navigation the player's last page allowed: every hop [(path, status, headers, body)]."""
        path = 'runmodule.php?module=villages&op=travel'
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(path), path), self.accounts[login]])
        return self.follow(browser, path)

    def test_a_training_fight_that_waits_is_reached_from_travel_and_the_visited_village_shows_the_yard(self):
        """The master hunts down a truant (a level 4 Troll) who is a visitor in the main village, a village that hides the yard from visitors. The
        fight stays stored with the player at 5 of 10 hitpoints. The village shows the yard while the fight waits, and the Travel
        page takes the player to the master's fight instead of refusing a fight it does not own, with its Fight button."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'newest-' + GNOME, 0)
        self.prepare(PLAYER, race='Troll', level=4, experience=5000, hitpoints=46, maxhitpoints=46, attack=4, defense=4, turns=5, seenmaster=0)
        self.pref(PLAYER, 'homecity', GNOME)
        browser = self.player(PLAYER)
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertNotIn('train.php', self.pages(body), 'the main village hides the yard from a visitor')
        status, body = self.get(browser, PLAYER, 'train.php?op=autochallenge')
        self.assertEqual(200, status, text(body)[:800])
        action, fields = self.form(body, lambda target: html.unescape(target) == 'train.php?op=autochallenge')
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertIn('train', self.account(PLAYER, 'badguy')['badguy'])
        self.query('UPDATE accounts SET hitpoints=5 WHERE acctid=?', [self.accounts[PLAYER]])
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertIn('train.php', self.pages(body), 'the yard is not hidden while its fight waits')
        self.assertNotIn('forest.php', self.pages(body), 'nothing else the village hides is shown')
        hops = self.open_travel(browser, PLAYER)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertEqual('train.php?op=fight', hops[-1][0])
        self.assertNotIn('Nothing was changed', text(hops[-1][3]))
        action, fields = self.form(hops[-1][3], lambda target: html.unescape(target) == 'train.php?op=fight')
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertNotIn('Nothing was changed', text(hops[-1][3]))
        self.assertEqual(self.village, self.account(PLAYER, 'location')['location'])

    def test_a_forest_fight_that_waits_is_reached_from_travel_and_the_village_shows_the_forest(self):
        """A forest fight waits while the player, now a visitor in a village that hides the forest, opens Travel: it takes them to
        the forest's fight, and the village shows the forest's link while the fight waits."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'newest-' + GNOME, 0)
        self.prepare(PLAYER, level=1, hitpoints=100, maxhitpoints=100, turns=5)
        browser = self.player(PLAYER)
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        hops = self.follow(browser, next(h for h in self.hrefs(body) if h.startswith('forest.php')))
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        hops = self.follow(browser, next(h for h in self.hrefs(hops[-1][3]) if 'op=search' in h and 'type=' not in h))
        action, fields = self.form(hops[-1][3], lambda target: html.unescape(target).startswith('forest.php?op=search'))
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertIn('You have encountered', text(hops[-1][3]))
        self.pref(PLAYER, 'homecity', GNOME)
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertIn('forest.php', self.pages(body))
        self.assertNotIn('train.php', self.pages(body))
        hops = self.open_travel(browser, PLAYER)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertEqual('forest.php?op=fight', hops[-1][0])
        self.assertIn('forest.php?op=fight', [target for target, _ in self.forms(hops[-1][3])])
        self.assertNotIn('Nothing was changed', text(hops[-1][3]))

    def test_a_journey_is_refused_while_another_fight_waits_with_a_way_to_that_fight_and_the_village(self):
        """A road's form pressed while a fight of another page is stored is refused and moves nobody, and the refusal links the
        fight's page and the village. A fight that no page claims has no page to link, so Travel refuses it with the village."""
        self.road()
        browser, body = self.travel(PLAYER, dragonkills=31, level=1, hitpoints=50, maxhitpoints=50)
        action, fields = self.road_form(body)
        self.stored_fight(PLAYER, 'forest')
        before = (self.account(PLAYER, 'location', 'turns', 'badguy'), self.pref(PLAYER, 'traveltoday'), self.pref(PLAYER, 'trip'))
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(action), action), self.accounts[PLAYER]])
        status, _, refused = browser.request(action, fields)
        self.assertEqual(409, status, text(refused)[:600])
        self.assertIn('A fight is waiting, so no journey can begin. Nothing was changed.', text(refused))
        self.assertTrue(any(h.startswith('forest.php?op=fight') for h in self.hrefs(refused)), self.hrefs(refused))
        self.assertIn('village.php', self.pages(refused))
        self.assertEqual(before, (self.account(PLAYER, 'location', 'turns', 'badguy'), self.pref(PLAYER, 'traveltoday'), self.pref(PLAYER, 'trip')))
        self.stored_fight(PLAYER, 'joust')
        hops = self.open_travel(browser, PLAYER)
        self.assertEqual(409, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('A fight is waiting that this page cannot take up. Nothing was changed.', text(hops[-1][3]))
        self.assertIn('village.php', self.pages(hops[-1][3]))

    def test_an_ambush_whose_journey_is_gone_is_fought_and_ends_where_the_player_stands(self):
        """The ambush has no journey record: Travel does not refuse it as 'no ambush is waiting', the fight is fought like any
        other, and its victory leaves the player where they are, with no road left to finish."""
        self.road()
        browser, body = self.travel(PLAYER, dragonkills=31, level=1, hitpoints=1000, maxhitpoints=1000, attack=30, defense=30, experience=5, turns=5)
        body = self.embark(browser, body)
        self.assertIn('ambushed', text(body))
        self.query("DELETE FROM module_userprefs WHERE modulename='villages' AND setting='trip' AND userid=?", [self.accounts[PLAYER]])
        hops = self.open_travel(browser, PLAYER)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('ambushed', text(hops[-1][3]))
        self.assertNotIn('Nothing was changed', text(hops[-1][3]))
        body = self.drive(browser, hops[-1][3], 'fight')
        shown = text(body)
        self.assertIn('you stay where you are', shown)
        self.assertNotIn('Continue your journey', shown)
        self.assertNotIn('Nothing was changed', shown)
        row = self.account(PLAYER, 'location', 'badguy', 'alive', 'experience')
        self.assertEqual((self.village, '', '1'), (row['location'], row['badguy'], row['alive']))
        self.assertGreater(int(row['experience']), 5)

    # The fight's other buttons (the fix after the review on the test site): the automatic rounds and the special abilities,
    # as the forest's fight has them.

    FIGHT_PAGE = 'runmodule.php?module=villages&op=travel'
    SPECIALTY_MODULE = 'specialtydarkarts'
    # The specialty prepare() gives a character: the game's own, always on offer (maintenance task 171); specialty() makes it Dark Arts.
    character_specialty = 'MP'

    def restore_setting(self, setting, value):
        if value is None:
            self.query('DELETE FROM settings WHERE setting=?', [setting])
        else:
            self.query('UPDATE settings SET value=? WHERE setting=?', [value, setting])

    def autofight(self, on, full=0):
        """The game's settings for automatic fighting (`autofight`, and `autofightfull` for the whole fight), put back after the test."""
        for setting, value in (('autofight', int(on)), ('autofightfull', int(full))):
            before = self.query('SELECT value FROM settings WHERE setting=?', [setting])
            self.addCleanup(self.restore_setting, setting, before[0]['value'] if before else None)
            self.query('INSERT INTO settings (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [setting, str(value)])

    def restore_specialty(self, active, prefs):
        self.query('UPDATE modules SET active=? WHERE modulename=?', [active, self.SPECIALTY_MODULE])
        self.query('DELETE FROM module_userprefs WHERE modulename=? AND userid=?', [self.SPECIALTY_MODULE, self.accounts[PLAYER]])

    def specialty(self, skill=3, uses=3):
        """The Dark Arts, on, as the player's specialty with this many skill points and uses left; put back after the test.
        The characters' own specialty is the game's, always on offer (maintenance task 171), so this one gives them Dark Arts."""
        rows = self.query('SELECT active FROM modules WHERE modulename=?', [self.SPECIALTY_MODULE])
        self.assertEqual(1, len(rows), 'the specialty module is not installed')
        self.addCleanup(self.restore_specialty, rows[0]['active'], None)
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [self.SPECIALTY_MODULE])
        self.query('DELETE FROM module_userprefs WHERE modulename=? AND userid=?', [self.SPECIALTY_MODULE, self.accounts[PLAYER]])
        for setting, value in (('skill', skill), ('uses', uses)):
            self.query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', [self.SPECIALTY_MODULE, setting, self.accounts[PLAYER], str(value)])
        self.character_specialty = 'DA'

    def uses_left(self):
        rows = self.query("SELECT value FROM module_userprefs WHERE modulename=? AND setting='uses' AND userid=?", [self.SPECIALTY_MODULE, self.accounts[PLAYER]])
        return rows[0]['value'] if rows else None

    def standing_foe(self, login=PLAYER, health=100000):
        """The player's stored ambush, with a foe that stands through any number of rounds (or this many hitpoints) and strikes no blow."""
        stored = self.account(login, 'badguy')['badguy']
        code = ("$s = unserialize('" + stored.replace('\\', '\\\\').replace("'", "\\'") + "'); $e = &$s['enemies'][0]; "
                "$e['creaturehealth'] = $e['creaturemaxhealth'] = " + str(health) + "; $e['creatureattack'] = 0; echo serialize($s);")
        self.query('UPDATE accounts SET badguy=? WHERE acctid=?', [self.php_eval(code), self.accounts[login]])

    def ambush(self, health=100000, **columns):
        """The player ambushed on the road by a foe that stands: (browser, the fight's page)."""
        self.road()
        values = {'dragonkills': 31, 'level': 1, 'hitpoints': 1000, 'maxhitpoints': 1000, 'turns': 5}
        values.update(columns)
        browser, body = self.travel(PLAYER, **values)
        self.assertIn('You are ambushed', text(self.embark(browser, body)))
        self.standing_foe(PLAYER, health)
        return self.fight_page(browser)

    def fight_page(self, browser):
        """The stored ambush's page, as a GET of the road shows it: (browser, body)."""
        status, body = self.get(browser, PLAYER, self.FIGHT_PAGE)
        self.assertEqual(200, status, text(body)[:600])
        self.assertIn('You are ambushed', text(body))
        return browser, body

    def fight_forms(self, body, op='fight'):
        return [(a, f) for a, f in self.forms(body) if 'module=villages&op=' + op in a]

    def fight_state(self):
        row = self.account(PLAYER, 'badguy', 'hitpoints', 'turns', 'gold', 'experience', 'alive')
        return (tuple(row.values()), self.uses_left(), self.pref(PLAYER, 'trip'))

    def refused(self, browser, action, fields, status=None, page=True):
        """A post that the fight must refuse: the answer, and the fight, the player and the specialty's uses as they were. The
        fight's page is shown first (a refusal's page leaves the player's way on the page to press the forms from)."""
        if page:
            self.get(browser, PLAYER, self.FIGHT_PAGE)
        before = self.fight_state()
        code, hdrs, body = browser.request(action, fields)
        if status is None:
            self.assertTrue(code >= 400 or 'badnav.php' in str(hdrs.get('Location')), str(code) + text(body)[:300])
        else:
            self.assertEqual(status, code, text(body)[:400])
        self.assertEqual(before, self.fight_state())
        return text(body)

    @staticmethod
    def rounds_logged(body):
        """The rounds the page's fight log shows, folded or not (the template's `battleround` item)."""
        raw = body.decode('utf-8', 'replace') if isinstance(body, bytes) else str(body)
        return raw.count('class="rz-battle-round"')

    def test_the_road_fight_offers_the_automatic_rounds_as_the_forest_does(self):
        """With `autofight` on, the road fight shows the Automatic Fighting group beside Fight and Run, as the forest's does: For 5
        Rounds, For 10 Rounds and, when `autofightfull` is 1, Until current enemy dies. Each is a POST of the fight's own form
        with the choice in `rounds`; pressing one runs rounds (five at once here, not one), under the road's banner. With the
        setting off the group is not there."""
        self.autofight(True, full=1)
        browser, body = self.ambush()
        shown = text(body)
        for label in ('Automatic Fighting', 'For 5 Rounds', 'For 10 Rounds', 'Until current enemy dies'):
            self.assertIn(label, shown)
        forms = self.fight_forms(body)
        self.assertEqual(['', 'five', 'ten', 'full'], [f.get('rounds', '') for _, f in forms])
        self.assertEqual(('road', 'The Road'), self.scene_of(body))
        self.query('UPDATE settings SET value=0 WHERE setting=?', ['autofightfull'])
        browser, body = self.fight_page(browser)
        self.assertIn('For 10 Rounds', text(body))
        self.assertNotIn('Until current enemy dies', text(body))
        self.query('UPDATE settings SET value=0 WHERE setting=?', ['autofight'])
        browser, body = self.fight_page(browser)
        self.assertNotIn('Automatic Fighting', text(body))
        self.assertNotIn('For 5 Rounds', text(body))
        self.assertEqual(['fight', 'flee'], [a.rsplit('op=', 1)[1] for a, _ in self.forms(body) if 'module=villages' in a])
        self.query('UPDATE settings SET value=1 WHERE setting=?', ['autofight'])
        browser, body = self.fight_page(browser)
        rounds = {f.get('rounds'): (a, f) for a, f in self.fight_forms(body) if f.get('rounds')}
        self.assertEqual({'five', 'ten'}, set(rounds))
        # One press of Fight is one round; one press of For 5 Rounds runs several, each a round of the fight's log. The log's
        # folded summary is not counted on: a round with a line out of the ordinary (a power move) is never folded.
        single = self.follow(browser, *self.fight_forms(body)[0])[-1][3]
        self.assertEqual(1, self.rounds_logged(single), text(single)[-900:])
        browser, body = self.fight_page(browser)
        rounds = {f.get('rounds'): (a, f) for a, f in self.fight_forms(body) if f.get('rounds')}
        body = self.follow(browser, *rounds['five'])[-1][3]
        self.assertGreaterEqual(self.rounds_logged(body), 2, text(body)[-900:])
        self.assertEqual(('road', 'The Road'), self.scene_of(body))
        self.assertIn('For 5 Rounds', text(body))
        self.assertTrue(self.fight_forms(body, 'specialty') == [] and self.fight_forms(body), 'the fight goes on with its forms')

    def test_the_whole_road_fight_can_be_fought_to_its_end_in_one_press(self):
        """With `autofightfull` on, Until current enemy dies runs the fight to its end: a win offers the way on, as the Fight
        button's win does."""
        self.autofight(True, full=1)
        browser, body = self.ambush(health=3)
        full = [(a, f) for a, f in self.fight_forms(body) if f.get('rounds') == 'full']
        self.assertEqual(1, len(full))
        body = self.follow(browser, *full[0])[-1][3]
        self.assertIn('Continue your journey', text(body))
        self.assertEqual('', self.account(PLAYER, 'badguy')['badguy'])
        self.assertEqual(('road', 'The Road'), self.scene_of(body))
        self.assertGreater(int(self.account(PLAYER, 'experience')['experience']), 0)

    def test_the_road_fight_offers_the_special_abilities_and_an_ability_runs_a_round_and_spends_its_use(self):
        """A player with a specialty and uses left sees the Special Abilities group in the road fight, with the uses left and one
        form for each level the skill and the uses allow, as the forest's fight. Pressing one runs a round of the fight, spends
        the use, and leaves the fight, with its forms, under the road's banner. With no uses left the group is not there."""
        self.specialty(skill=3, uses=3)
        browser, body = self.ambush()
        shown = text(body)
        self.assertIn('Special Abilities', shown)
        self.assertIn('3 uses left', shown)
        forms = self.fight_forms(body, 'specialty')
        self.assertEqual(['1', '2', '3'], [f['level'] for _, f in forms])
        self.assertEqual(('road', 'The Road'), self.scene_of(body))
        action, fields = forms[1]
        before = self.account(PLAYER, 'hitpoints', 'turns')
        body = self.follow(browser, action, fields)[-1][3]
        shown = text(body)
        self.assertEqual('1', self.uses_left())
        self.assertIn('1 use left', shown)
        self.assertIn('You have encountered', shown)
        self.assertEqual(('road', 'The Road'), self.scene_of(body))
        self.assertEqual(['1'], [f['level'] for _, f in self.fight_forms(body, 'specialty')])
        self.assertTrue(self.fight_forms(body), 'the fight goes on with its forms')
        self.assertEqual(before['turns'], self.account(PLAYER, 'turns')['turns'])
        self.assertNotEqual('', self.account(PLAYER, 'badguy')['badguy'])
        # The same form posted again is a replay.
        self.refused(browser, action, fields, 409)
        self.assertEqual('1', self.uses_left())
        # The ability's address, asked for with a GET, shows the fight and moves nothing.
        status, page = self.get(browser, PLAYER, 'runmodule.php?module=villages&op=specialty')
        self.assertEqual(200, status, text(page)[:400])
        self.assertIn('You are ambushed', text(page))
        self.assertEqual(('road', 'The Road'), self.scene_of(page))
        self.assertEqual('1', self.uses_left())
        # Spent: no uses, no group.
        action, fields = self.fight_forms(page, 'specialty')[0]
        body = self.follow(browser, action, fields)[-1][3]
        self.assertEqual('0', self.uses_left())
        self.assertNotIn('Special Abilities', text(body))
        self.assertEqual([], self.fight_forms(body, 'specialty'))
        self.assertTrue(self.fight_forms(body))

    def test_an_ability_can_win_the_road_fight_and_the_way_on_is_offered(self):
        """The same outcome handling as the Fight round: an ability that ends the fight is a win, which pays the creature's
        experience and offers to continue the journey (Voodoo does damage even when it would otherwise miss)."""
        self.specialty(skill=3, uses=3)
        browser, body = self.ambush(health=1)
        action, fields = self.fight_forms(body, 'specialty')[1]
        self.assertEqual('2', fields['level'])
        body = self.follow(browser, action, fields)[-1][3]
        self.assertIn('Continue your journey', text(body))
        self.assertEqual('', self.account(PLAYER, 'badguy')['badguy'])
        self.assertEqual('1', self.uses_left())
        self.assertGreater(int(self.account(PLAYER, 'experience')['experience']), 0)
        self.assertEqual(('road', 'The Road'), self.scene_of(body))
        self.assertEqual([], self.fight_forms(body, 'specialty'))

    def test_the_road_fight_offers_no_ability_with_no_specialty_or_no_uses(self):
        self.specialty(skill=3, uses=3)
        browser, body = self.ambush()
        self.assertIn('Special Abilities', text(body))
        self.assertEqual(3, len(self.fight_forms(body, 'specialty')))
        self.query("UPDATE module_userprefs SET value='0' WHERE modulename=? AND setting='uses' AND userid=?", [self.SPECIALTY_MODULE, self.accounts[PLAYER]])
        browser, body = self.fight_page(browser)
        self.assertNotIn('Special Abilities', text(body))
        self.assertEqual([], self.fight_forms(body, 'specialty'))
        self.query('UPDATE accounts SET specialty=? WHERE acctid=?', ['', self.accounts[PLAYER]])
        self.query("UPDATE module_userprefs SET value='3' WHERE modulename=? AND setting='uses' AND userid=?", [self.SPECIALTY_MODULE, self.accounts[PLAYER]])
        browser, body = self.fight_page(browser)
        self.assertNotIn('Special Abilities', text(body))
        self.assertEqual([], self.fight_forms(body, 'specialty'))
        self.assertTrue(self.fight_forms(body))

    def test_a_forged_or_replayed_post_of_the_road_fight_is_refused(self):
        """The fight's forms are one-use and bound to the fight as the page showed it. A post without the token, with the token of
        another form, with a choice the server did not offer (the rounds or the level), with a field or a query parameter that
        no form has, with automatic fighting off, or for a level the skill or the uses left do not allow, is refused and
        changes nothing: the fight, the hitpoints and the uses stay as they were. A replay is refused too. With no ambush
        stored the ability's route is refused."""
        self.autofight(True, full=0)
        self.specialty(skill=3, uses=3)
        browser, body = self.ambush()

        def fresh(op, rounds=None, level=None):
            page = self.fight_page(browser)[1]
            for action, fields in self.fight_forms(page, op):
                if (rounds is None or fields.get('rounds') == rounds) and (level is None or fields.get('level') == level):
                    return action, dict(fields)
            self.fail('no such form: ' + op)

        # No token, or another form's token.
        for op, rounds, level in (('fight', None, None), ('fight', 'five', None), ('flee', None, None), ('specialty', None, '1')):
            action, fields = fresh(op, rounds, level)
            self.refused(browser, action, {k: v for k, v in fields.items() if k != 'action_token'}, 409)
        action, fields = fresh('specialty', None, '1')
        other = fresh('fight')[1]
        self.refused(browser, action, {**fields, 'action_token': other['action_token']}, 409)
        action, fields = fresh('fight')
        self.refused(browser, action, {**fields, 'action_token': fresh('specialty', None, '1')[1]['action_token']}, 409)
        action, fields = fresh('flee')
        self.refused(browser, action.replace('op=flee', 'op=fight'), fields, 409)
        # A choice that was not offered, or a field that no form has.
        action, fields = fresh('specialty', None, '1')
        for bad in ('9', '4', '0', '', '1 ', 'one', '-1', '10'):
            self.refused(browser, action, {**fields, 'level': bad}, 400)
        self.refused(browser, action, {k: v for k, v in fields.items() if k != 'level'}, 400)
        self.refused(browser, action, {**fields, 'skill': 'DA'}, 400)
        self.refused(browser, action, {**fields, 'rounds': 'five'}, 400)
        action, fields = fresh('fight', 'five')
        for bad in ('all', 'FIVE', 'full', '5', 'ten ', '0'):
            self.refused(browser, action, {**fields, 'rounds': bad}, 400)
        self.refused(browser, action, {**fields, 'level': '1'}, 400)
        self.refused(browser, action, {**fields, 'auto': 'five'}, 400)
        action, fields = fresh('flee')
        self.refused(browser, action, {**fields, 'rounds': 'five'}, 400)
        # A query parameter that no form has: the skill and level of the old specialty link, or the automatic rounds.
        action, fields = fresh('specialty', None, '1')
        self.refused(browser, action + '&skill=MP&l=5', fields)
        self.refused(browser, action + '&l=1', fields)
        action, fields = fresh('fight', 'five')
        self.refused(browser, action + '&auto=five', {k: v for k, v in fields.items() if k != 'rounds'})
        # A level the skill or the uses left do not allow, with a good token: refused under the lock, nothing spent.
        for level in ('5', '3'):
            self.query("UPDATE module_userprefs SET value=? WHERE modulename=? AND setting='uses' AND userid=?", ['1' if level == '3' else '3', self.SPECIALTY_MODULE, self.accounts[PLAYER]])
            action, fields = fresh('specialty', None, '1')
            self.refused(browser, action, {**fields, 'level': level}, 409)
        self.query("UPDATE module_userprefs SET value='3' WHERE modulename=? AND setting='uses' AND userid=?", [self.SPECIALTY_MODULE, self.accounts[PLAYER]])
        # With automatic fighting off, the rounds are refused whatever the token.
        action, fields = fresh('fight', 'five')
        self.query('UPDATE settings SET value=0 WHERE setting=?', ['autofight'])
        self.refused(browser, action, fields, 400)
        self.query('UPDATE settings SET value=1 WHERE setting=?', ['autofight'])
        # A form posted after the fight moved on is a replay: the page's own press works once.
        action, fields = fresh('fight', 'five')
        self.follow(browser, action, fields)
        self.refused(browser, action, fields, 409)
        action, fields = fresh('specialty', None, '1')
        self.follow(browser, action, fields)
        self.assertEqual('2', self.uses_left())
        self.refused(browser, action, fields, 409)
        # A form of an earlier fight state, after anything changed the player's hitpoints, is refused too.
        action, fields = fresh('specialty', None, '1')
        self.query('UPDATE accounts SET hitpoints=hitpoints-1 WHERE acctid=?', [self.accounts[PLAYER]])
        self.refused(browser, action, fields, 409)
        # With no ambush stored, the routes are refused and the ability is not run.
        self.query("UPDATE accounts SET badguy='' WHERE acctid=?", [self.accounts[PLAYER]])
        self.pref(PLAYER, 'trip', '')
        for op in ('specialty', 'fight', 'flee'):
            status, body = self.get(browser, PLAYER, 'runmodule.php?module=villages&op=' + op)
            self.assertEqual(409, status, op + text(body)[:300])
            self.refused(browser, 'runmodule.php?module=villages&op=' + op, {**fields, 'level': '1'}, page=False)
        self.assertEqual('2', self.uses_left())

    def scene_of(self, body):
        """(scene name, alt text) of the page's banner, or None."""
        found = SCENE.search(body)
        return None if found is None else (found.group(1), html.unescape(found.group(2)))

    def test_the_roads_show_the_travel_banner_and_the_pages_on_the_road_the_roads(self):
        """The list of roads and a road's confirmation show the Travel banner; the ambush, its fight and its end, and the page that
        finishes the journey show the road's (the module names it, Art::MODULE_VARIANTS); the village the journey ends in is
        the village's again. The files are the game's own (assets/custom/scenes/)."""
        for name in ('travel', 'road'):
            self.assertTrue((ROOT / 'assets' / 'custom' / 'scenes' / (name + '.webp')).is_file(), name)
        self.road()
        browser, body = self.travel(PLAYER, dragonkills=31, level=1, hitpoints=1000, maxhitpoints=1000, attack=30, defense=30, experience=5, turns=5)
        self.assertEqual(('travel', 'Travel'), self.scene_of(body))
        status, confirm = self.get(browser, PLAYER, 'runmodule.php?module=villages&op=travel&city=' + urllib.parse.quote(GNOME))
        self.assertEqual(200, status, text(confirm)[:600])
        self.assertEqual(('travel', 'Travel'), self.scene_of(confirm))
        ambush = self.embark(browser, body)
        self.assertIn('You are ambushed', text(ambush))
        self.assertEqual(('road', 'The Road'), self.scene_of(ambush))
        won = self.drive(browser, ambush, 'fight')
        self.assertIn('Continue your journey', text(won))
        self.assertEqual(('road', 'The Road'), self.scene_of(won))
        status, onward = self.get(browser, PLAYER, 'runmodule.php?module=villages&op=continue')
        self.assertEqual(200, status, text(onward)[:600])
        self.assertIn('there is only the road left', text(onward))
        self.assertEqual(('road', 'The Road'), self.scene_of(onward))
        # A refusal is not on the road: the page keeps the Travel banner.
        status, refused = self.get(browser, PLAYER, 'runmodule.php?module=villages&op=fight')
        self.assertEqual(409, status, text(refused)[:600])
        self.assertEqual(('travel', 'Travel'), self.scene_of(refused))

    def test_a_roadside_event_is_on_the_road(self):
        """The event a journey draws runs under the module's page and shows the road's banner, with its own links and on the
        way on."""
        self.road(special=100)
        self.set_modules(glowingstream=1)
        self.query("UPDATE module_event_hooks SET event_chance='return 100;' WHERE modulename='glowingstream' AND event_type='travel'")
        browser, body = self.travel(PLAYER, dragonkills=31)
        event = self.embark(browser, body)
        self.assertIn('glowing water', text(event))
        self.assertEqual(('road', 'The Road'), self.scene_of(event))

    # The village editor ------------------------------------------------------------------------------------------------

    EDITOR = 'runmodule.php?module=villages&op=editor&admin=true'

    def editor_form(self, body, fragment):
        """The editor page's form that posts to an address with `fragment` in it: (address, fields)."""
        for action, fields in self.forms(body):
            if fragment in action:
                return action, fields
        self.fail('no form posts to ' + fragment + ': ' + str([a for a, _ in self.forms(body)]))

    def test_the_village_editor_adds_edits_switches_and_deletes_a_village_and_only_for_staff_who_edit_users(self):
        """Staff who edit users add a village (its name, road, texts, hidden links and roads), change it, switch it on and off
        and delete it, each by its own form with a one-use token; a deletion is asked on a page from the server and moves
        the players in the village to the main village. A player has no editor, and a bad name or a form without its token
        changes nothing."""
        self.road()
        browser = self.player(USERS)
        status, body = self.get(browser, USERS, self.EDITOR)
        self.assertEqual(200, status, text(body)[:600])
        # The main village, Romar (the villages module's own since maintenance task 174) and Elysombra, which racegnome registers
        # (task 141) and the editor lists while that module is on.
        self.assertIn('3 villages are stored.', text(body))
        status, body = self.get(browser, USERS, self.EDITOR.replace('&admin=true', '&sub=add&admin=true'))
        self.assertEqual(200, status, text(body)[:600])
        action, fields = self.editor_form(body, 'sub=save')
        self.assertIn('action_token', fields)
        post = {**fields, 'name': 'Newmoor', 'author': 'A host', 'travel': '2', 'sort': '3', 'chat': '1', 'text[title]': 'Newmoor Green',
                'text[text]': 'Mist lies over the moor.', 'block[inn.php]': '2', 'block[train.php]': '1', 'modules': ''}
        # No token: refused, nothing stored. A name that is the main village's: refused, nothing stored.
        status, _, refused = browser.request(action, {k: v for k, v in post.items() if k != 'action_token'})
        self.assertEqual(409, status, text(refused)[:400])
        self.assertEqual(0, len(self.query("SELECT 1 FROM villages_list WHERE name='Newmoor'")))
        status, body = self.get(browser, USERS, self.EDITOR.replace('&admin=true', '&sub=add&admin=true'))
        action, fields = self.editor_form(body, 'sub=save')
        status, _, refused = browser.request(action, {**fields, 'name': self.village_name(), 'travel': '1'})
        self.assertEqual(400, status, text(refused)[:400])
        self.assertEqual(1, int(self.query('SELECT COUNT(*) AS n FROM villages_list WHERE module IS NULL')[0]['n']), 'nothing was added (the race villages are rows of their own, made when the editor opens)')
        # The good one is stored.
        status, body = self.get(browser, USERS, self.EDITOR.replace('&admin=true', '&sub=add&admin=true'))
        action, fields = self.editor_form(body, 'sub=save')
        hops = self.follow(browser, action, {**fields, **{k: v for k, v in post.items() if k not in ('csrf_token', 'action_token')}})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('The village is saved.', text(hops[-1][3]))
        row = self.query("SELECT villageid,active,travel,sort,author FROM villages_list WHERE name='Newmoor'")[0]
        vid = row['villageid']
        self.assertEqual(('0', '2', '3', 'A host'), (row['active'], row['travel'], row['sort'], row['author']), 'a new village starts off')
        self.assertEqual({('title', 'Newmoor Green'), ('text', 'Mist lies over the moor.')},
                         {(r['topic'], r['body']) for r in self.query('SELECT topic,body FROM villages_text WHERE villageid=?', [vid])})
        blocks = {r['target']: r['visitors'] for r in self.query('SELECT target,visitors FROM villages_block WHERE villageid=?', [vid])}
        self.assertEqual(('0', '1'), (blocks['inn.php'], blocks['train.php']), 'hidden from everyone, and from visitors')
        self.assertEqual({'inn.php', 'stables.php', 'rock.php', 'hof.php', 'mercenarycamp.php', 'train.php', 'clan.php'}, set(blocks), 'the form started from the defaults')
        # A player has no editor.
        other, body = self.visit(PLAYER)
        status, body = self.get(other, PLAYER, self.EDITOR)
        self.assertNotIn('Villages, the main village first', text(body))
        # The list offers Switch on and Delete for the village that is off; switching on is its own form.
        status, body = self.get(browser, USERS, self.EDITOR)
        self.assertIn('4 villages are stored.', text(body))
        on, fields = self.editor_form(body, 'sub=activate&id=%s' % vid)
        self.follow(browser, on, fields)
        self.assertEqual('1', self.query('SELECT active FROM villages_list WHERE villageid=?', [vid])[0]['active'])
        status, body = self.get(browser, USERS, self.EDITOR)
        self.assertNotIn('sub=delete', ' '.join(a for a, _ in self.forms(body)), 'a village that is on cannot be deleted')
        off, fields = self.editor_form(body, 'sub=deactivate&id=%s' % vid)
        self.follow(browser, off, fields)
        self.assertEqual('0', self.query('SELECT active FROM villages_list WHERE villageid=?', [vid])[0]['active'])
        # Deleting asks first, and then moves the players there to the main village.
        self.query('UPDATE accounts SET location=? WHERE acctid=?', ['Newmoor', self.accounts[PLAYER]])
        status, body = self.get(browser, USERS, self.EDITOR)
        delete, fields = self.editor_form(body, 'sub=delete&id=%s' % vid)
        hops = self.follow(browser, delete, fields)
        self.assertIn('Delete this village?', text(hops[-1][3]))
        self.assertEqual(1, len(self.query('SELECT 1 FROM villages_list WHERE villageid=?', [vid])), 'asked, not deleted')
        confirm, fields = self.editor_form(hops[-1][3], 'sub=delete&id=%s' % vid)
        hops = self.follow(browser, confirm, fields)
        self.assertIn('The village is deleted', text(hops[-1][3]))
        self.assertEqual([], self.query('SELECT 1 FROM villages_list WHERE villageid=?', [vid]))
        self.assertEqual([], self.query('SELECT 1 FROM villages_text WHERE villageid=?', [vid]))
        self.assertEqual([], self.query('SELECT 1 FROM villages_block WHERE villageid=?', [vid]))
        self.assertEqual(self.village, self.account(PLAYER)['location'])

    # The road monsters (maintenance task 150, issue #174).

    MONSTERS = 'runmodule.php?module=villages&op=editor&sub=monsters&admin=true'
    MONSTER_ADD = 'runmodule.php?module=villages&op=editor&sub=monster-add&admin=true'
    FOE_PICTURE = re.compile(r'<img class="rz-fighter-portrait" src="([^"]*)" alt="([^"]*)" width="(\d+)" height="(\d+)">')

    def restore_monsters(self, rows):
        self.query('DELETE FROM villages_monsters')
        for row in rows:
            self.query('INSERT INTO villages_monsters (' + ','.join(row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))

    def keep_monsters(self):
        """The road monsters as they are now, put back when the test ends."""
        self.addCleanup(self.restore_monsters, self.query('SELECT * FROM villages_monsters ORDER BY monsterid'))

    def only_monster(self, slug, level=1, **columns):
        """Only this monster is on at its level (the others are switched off), with the columns changed as given."""
        self.keep_monsters()
        self.query('UPDATE villages_monsters SET active=0 WHERE creaturelevel=? AND slug<>?', [level, slug])
        for column, value in columns.items():
            self.query('UPDATE villages_monsters SET ' + column + '=? WHERE slug=?', [value, slug])

    def ambushed(self, **columns):
        """A strong player in the village sets out and is ambushed on the road: (browser, the fight's page)."""
        self.road()
        values = {'dragonkills': 31, 'level': 1, 'hitpoints': 1000, 'maxhitpoints': 1000, 'turns': 5, 'attack': 30, 'defense': 30}
        values.update(columns)
        browser, body = self.travel(PLAYER, **values)
        page = self.embark(browser, body)
        self.assertIn('You are ambushed', text(page))
        return browser, page

    def foe(self, login=PLAYER):
        """The foe of the player's stored ambush, as the game stored it."""
        stored = self.account(login, 'badguy')['badguy']
        code = "$s = unserialize('" + stored.replace('\\', '\\\\').replace("'", "\\'") + "'); echo json_encode($s['enemies'][0]);"
        return json.loads(self.php_eval(code))

    def test_an_ambush_meets_a_road_monster_of_the_players_level_and_the_fight_card_shows_its_picture(self):
        """The level has road monsters, so the ambush draws one of them, not a creature of the forest: the card names it and its
        weapon, the stored foe is the module's (an ID no creature has, and its mark), and the card's portrait is the monster's own
        picture from the module's folder, versioned, the file's own size, and served."""
        self.only_monster('ditch-rats')
        browser, page = self.ambushed()
        shown = text(page)
        self.assertIn('Ditch Rat Pack', shown)
        self.assertIn('Gnawing Teeth', shown)
        monster = self.query("SELECT * FROM villages_monsters WHERE slug='ditch-rats'")[0]
        foe = self.foe()
        self.assertEqual(2000000000 + int(monster['monsterid']), int(foe['creatureid']))
        self.assertEqual(('villages-road', 'Ditch Rat Pack', 1), (foe['createdby'], foe['creaturename'], int(foe['creaturelevel'])))
        self.assertEqual((monster['creaturelose'], monster['creaturewin']), (foe['creaturelose'], foe['creaturewin']))
        self.assertEqual([], self.query('SELECT 1 FROM creatures WHERE creatureid=?', [foe['creatureid']]), 'no creature of the game has this ID')
        found = self.FOE_PICTURE.findall(page)
        self.assertEqual(1, len(found), page[:400])
        src, alt, width, height = found[0]
        self.assertRegex(src, r'^assets/villages/monsters/ditch-rats\.webp\?v=[0-9a-f]{12}$')
        self.assertEqual(('Ditch Rat Pack', '600', '657'), (alt, width, height))
        status, headers, _ = Browser(self.port).request(src)
        self.assertEqual((200, 'image/webp'), (status, headers.get_content_type()))

    def test_the_road_monsters_own_lines_end_the_fight_it_wins_or_loses(self):
        """The monster's lines are the ones the fight ends with: the line for beating it when the player wins, and the line for
        losing to it when the player dies."""
        self.only_monster('toll-urchin', creaturehealth=1, creatureattack=0)
        browser, page = self.ambushed()
        self.assertEqual('Toll Urchin', self.foe()['creaturename'])
        page = self.drive(browser, page, 'fight')
        self.assertIn('The urchin flees, shouting that the toll just went up.', text(page))
        self.assertIn('Continue your journey', text(page))
        self.query("UPDATE villages_monsters SET creaturehealth=1000000, creatureattack=1000 WHERE slug='toll-urchin'")
        browser, page = self.ambushed(hitpoints=1, maxhitpoints=100, attack=1, defense=1)
        self.assertEqual('Toll Urchin', self.foe()['creaturename'])
        page = self.drive(browser, page, 'fight')
        self.assertIn('The urchin collects the toll, and your purse along with it.', text(page))
        self.assertIn('You died', text(page))
        self.assertEqual('0', self.account(PLAYER, 'alive')['alive'])

    def test_a_level_with_no_road_monster_that_is_on_goes_to_the_forest_and_then_to_the_players_double(self):
        """The order of the draw: a road monster, then a creature of the forest at that level, then a double of the player."""
        self.keep_monsters()
        self.query('UPDATE villages_monsters SET active=0 WHERE creaturelevel=1')
        forest = [row['creatureid'] for row in self.query('SELECT creatureid FROM creatures WHERE creaturelevel=1 AND forest=1')]
        names = {row['creaturename'] for row in self.query('SELECT creaturename FROM creatures WHERE creaturelevel=1 AND forest=1')}
        self.assertGreaterEqual(len(forest), 2)
        self.addCleanup(lambda: [self.query('UPDATE creatures SET forest=1 WHERE creatureid=?', [i]) for i in forest])
        browser, page = self.ambushed()
        foe = self.foe()
        self.assertIn(foe['creaturename'], names, 'a creature of the forest')
        self.assertNotEqual('villages-road', foe.get('createdby'))
        self.assertIn(int(foe['creatureid']), [int(i) for i in forest])
        self.assertNotIn('Ditch Rat Pack', text(page))
        # With no creature of the forest at the level either, the double of the player is what is left.
        self.query('UPDATE creatures SET forest=0 WHERE creaturelevel=1')
        browser, page = self.ambushed()
        foe = self.foe()
        self.assertTrue(foe['creaturename'].startswith('An evil doppleganger of '), foe['creaturename'])
        self.assertNotIn('creatureid', foe)
        # A level the roster covers has its monsters again once one is switched on.
        self.query("UPDATE villages_monsters SET active=1 WHERE slug='toll-urchin'")
        browser, page = self.ambushed()
        self.assertEqual('Toll Urchin', self.foe()['creaturename'])

    def test_a_monster_staff_added_has_no_picture_and_shows_the_one_of_its_type(self):
        """A monster with no picture file of its own shows the fallback of the creature type staff chose for it, never a broken image."""
        self.keep_monsters()
        self.query('UPDATE villages_monsters SET active=0 WHERE creaturelevel=1')
        self.query("INSERT INTO villages_monsters (creaturename,creaturelevel,creatureweapon,creaturelose,creaturewin,creaturegold,creatureexp,creaturehealth,creatureattack,creaturedefense,type,active,deleted)"
                   " VALUES ('Gate Warden',1,'Oak Staff','','',36,14,10,1,1,'construct',1,0)")
        browser, page = self.ambushed()
        self.assertEqual('Gate Warden', self.foe()['creaturename'])
        found = self.FOE_PICTURE.findall(page)
        self.assertEqual(1, len(found), page[:400])
        self.assertRegex(found[0][0], r'^assets/(custom/portraits/creature/fallback/construct\.(webp|png)(\?v=[0-9a-f]{12})?|portraits/creature/fallback/construct\.svg)$')
        self.assertEqual('Gate Warden', found[0][1])
        status, _, _ = Browser(self.port).request(found[0][0])
        self.assertEqual(200, status)

    def test_the_village_editor_lists_adds_changes_and_deletes_road_monsters_and_asks_before_a_delete(self):
        """Staff who edit users see the monsters by level, add one (empty numbers are the forest's at the level), change it, switch it
        off and delete it, each by a form with a one-use token. A monster that came with the game is marked deleted, a monster staff
        added is removed, and the page asks first. A player has no such page, and forged requests change nothing."""
        self.keep_monsters()
        self.road()
        browser = self.player(USERS)
        status, body = self.get(browser, USERS, self.MONSTERS)
        self.assertEqual(200, status, text(body)[:600])
        shown = text(body)
        for part in ('30 road monsters are stored.', 'Level 1', 'Level 15', 'Ditch Rat Pack', 'Dread Coachman', 'Its own'):
            self.assertIn(part, shown)
        status, body = self.get(browser, USERS, self.EDITOR)
        self.assertIn('sub=monsters', ' '.join(self.hrefs(body)), 'the village list links to the monsters')
        other, _ = self.visit(PLAYER)
        status, body = self.get(other, PLAYER, self.MONSTERS)
        self.assertNotIn('Road monsters, by level', text(body))
        # Adding: a token, and a form that can be used.
        status, body = self.get(browser, USERS, self.MONSTER_ADD)
        self.assertEqual(200, status, text(body)[:600])
        action, fields = self.editor_form(body, 'sub=monster-save')
        self.assertIn('action_token', fields)
        post = {'name': 'Gate Warden', 'weapon': 'Oak Staff', 'level': '4', 'type': 'construct', 'gold': '', 'exp': '', 'health': '', 'attack': '', 'defense': '',
                'lose': 'It sits down.', 'win': '', 'active': '1'}
        status, _, refused = browser.request(action, {k: v for k, v in {**fields, **post}.items() if k != 'action_token'})
        self.assertEqual(409, status, text(refused)[:400])
        for bad in ({'level': '16'}, {'level': '0'}, {'name': ''}, {'type': 'dinosaur'}, {'gold': '-5'}, {'health': '0'}, {'name': 'a' * 51}):
            status, body = self.get(browser, USERS, self.MONSTER_ADD)
            action, fields = self.editor_form(body, 'sub=monster-save')
            status, _, refused = browser.request(action, {**fields, **post, **bad})
            self.assertEqual(400, status, (bad, text(refused)[:400]))
        self.assertEqual([], self.query("SELECT 1 FROM villages_monsters WHERE creaturename IN ('Gate Warden','')"), 'nothing was stored')
        status, body = self.get(browser, USERS, self.MONSTER_ADD)
        action, fields = self.editor_form(body, 'sub=monster-save')
        hops = self.follow(browser, action, {**fields, **post})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('The road monster is saved.', text(hops[-1][3]))
        self.assertIn('31 road monsters are stored.', text(hops[-1][3]))
        row = self.query("SELECT * FROM villages_monsters WHERE creaturename='Gate Warden'")[0]
        mid = row['monsterid']
        self.assertEqual((None, '4', 'construct', '1', '0'), (row['slug'], row['creaturelevel'], row['type'], row['active'], row['deleted']))
        self.assertEqual(('162', '45', '43', '7', '6'), (row['creaturegold'], row['creatureexp'], row['creaturehealth'], row['creatureattack'], row['creaturedefense']),
                         'empty numbers are the forest\'s at level 4')
        # The saved form's replay is refused: its token is used.
        self.assertRefused(browser.request(action, {**fields, **post, 'name': 'Replay'}))
        self.assertEqual([], self.query("SELECT 1 FROM villages_monsters WHERE creaturename='Replay'"))
        # Changing it: the form shows what is stored, and an unticked box switches it off.
        status, body = self.get(browser, USERS, 'runmodule.php?module=villages&op=editor&sub=monster-edit&id=%s&admin=true' % mid)
        self.assertEqual(200, status, text(body)[:600])
        action, fields = self.editor_form(body, 'sub=monster-save&id=%s' % mid)
        self.assertEqual(('Gate Warden', '43'), (fields['name'], fields['health']))
        change = {k: v for k, v in {**fields, **post, 'name': 'Gate Captain', 'health': '77', 'level': '5'}.items() if k != 'active'}
        hops = self.follow(browser, action, change)
        self.assertIn('The road monster is saved.', text(hops[-1][3]))
        row = self.query('SELECT * FROM villages_monsters WHERE monsterid=?', [mid])[0]
        self.assertEqual(('Gate Captain', '5', '77', '0'), (row['creaturename'], row['creaturelevel'], row['creaturehealth'], row['active']))
        # Forged requests: a GET of a change, a number that is no monster's, a field no form has.
        status, refused = self.get(browser, USERS, action)
        self.assertEqual(405, status, text(refused)[:300])
        status, body = self.get(browser, USERS, 'runmodule.php?module=villages&op=editor&sub=monster-edit&id=999999&admin=true')
        self.assertEqual(404, status, text(body)[:300])
        status, body = self.get(browser, USERS, 'runmodule.php?module=villages&op=editor&sub=monster-edit&admin=true')
        self.assertEqual(400, status, text(body)[:300])
        status, body = self.get(browser, USERS, self.MONSTER_ADD)
        action, fields = self.editor_form(body, 'sub=monster-save')
        status, _, refused = browser.request(action, {**fields, **post, 'slug': 'ditch-rats'})
        self.assertEqual(400, status, text(refused)[:300])
        self.assertEqual(1, int(self.query("SELECT COUNT(*) AS n FROM villages_monsters WHERE slug='ditch-rats'")[0]['n']))
        # Deleting one that came with the game asks first; it is marked and stays out of the list and the draw.
        bundled = self.query("SELECT monsterid FROM villages_monsters WHERE slug='hedge-bandit'")[0]['monsterid']
        status, body = self.get(browser, USERS, self.MONSTERS)
        delete, fields = self.editor_form(body, 'sub=monster-delete&id=%s' % bundled)
        hops = self.follow(browser, delete, fields)
        asked = text(hops[-1][3])
        self.assertIn('Delete this road monster?', asked)
        self.assertIn('Hedge Bandit', asked)
        self.assertIn('stays out', asked)
        self.assertEqual('0', self.query('SELECT deleted FROM villages_monsters WHERE monsterid=?', [bundled])[0]['deleted'], 'asked, not deleted')
        confirm, fields = self.editor_form(hops[-1][3], 'sub=monster-delete&id=%s' % bundled)
        self.assertIn('confirmed', fields)
        hops = self.follow(browser, confirm, fields)
        self.assertIn('The road monster is deleted.', text(hops[-1][3]))
        marked = self.query('SELECT slug,deleted,active FROM villages_monsters WHERE monsterid=?', [bundled])[0]
        self.assertEqual(('hedge-bandit', '1', '0'), (marked['slug'], marked['deleted'], marked['active']))
        self.assertNotIn('Hedge Bandit', text(hops[-1][3]))
        self.assertRefused(browser.request(confirm, fields))
        # One staff added is removed for good.
        status, body = self.get(browser, USERS, self.MONSTERS)
        delete, fields = self.editor_form(body, 'sub=monster-delete&id=%s' % mid)
        hops = self.follow(browser, delete, fields)
        self.assertIn('It is deleted for good.', text(hops[-1][3]))
        confirm, fields = self.editor_form(hops[-1][3], 'sub=monster-delete&id=%s' % mid)
        hops = self.follow(browser, confirm, fields)
        self.assertIn('The road monster is deleted.', text(hops[-1][3]))
        self.assertEqual([], self.query('SELECT 1 FROM villages_monsters WHERE monsterid=?', [mid]))
        self.assertIn('29 road monsters are stored.', text(hops[-1][3]))
        # A delete that is not from its form is refused.
        other = self.query("SELECT monsterid FROM villages_monsters WHERE slug='mudlark'")[0]['monsterid']
        status, refused = self.get(browser, USERS, 'runmodule.php?module=villages&op=editor&sub=monster-delete&id=%s&admin=true' % other)
        self.assertEqual(405, status, text(refused)[:300])
        self.assertEqual('0', self.query('SELECT deleted FROM villages_monsters WHERE monsterid=?', [other])[0]['deleted'])

    # Choosing a home village (maintenance task 147, issue #210).

    HOME = 'runmodule.php?module=villages&op=home'

    def home_question(self, browser, body):
        """Presses the village's Make this my home link: (the question page, the address and fields of its form)."""
        _, status, question = self.press(browser, body, self.HOME)
        self.assertEqual(200, status, text(question)[:600])
        forms = [(action, fields) for action, fields in self.forms(question) if 'op=home' in action]
        return question, forms

    def assertRefused(self, response):
        """A request the server did not act on: an error status, or the game's bad-navigation redirect."""
        status, headers, body = response
        self.assertTrue(status >= 400 or 'badnav.php' in str(headers.get('Location')), (status, headers.get('Location'), text(body)[:400]))

    def home_of(self, login):
        """The player's stored home village, None while none is stored (a stored empty value means the main village too)."""
        return self.pref(login, 'homecity') or None

    def test_a_village_that_allows_settling_offers_to_be_a_home_and_asks_before_the_free_change(self):
        """A player standing in a village that staff opened to settlers is offered "Make this my home". The link leads to a
        question from the server that says the first change is free; nothing changes until its form is posted, and the form
        works once: the same form posted again is refused and changes nothing."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'newest-' + GNOME, 0)
        self.add_village('Hostvale', settle=1)
        browser, body = self.visit(PLAYER, location='Hostvale', gold=0)
        self.assertIn(self.HOME, {shell.page_address(href) for href in self.hrefs(body)})
        question, forms = self.home_question(browser, body)
        plain = text(question)
        self.assertIn('Make Hostvale your home?', plain)
        self.assertIn('It costs nothing', plain)
        self.assertIn('Any change after this one costs 1,000 gold and 1 gem', plain)
        self.assertEqual(1, len(forms), [a for a, _ in self.forms(question)])
        action, fields = forms[0]
        self.assertEqual('1', fields['confirmed'])
        self.assertIsNone(self.home_of(PLAYER), 'asked, not changed')
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('Hostvale is now your home.', text(hops[-1][3]))
        self.assertEqual(('Hostvale', '0'), (self.home_of(PLAYER), self.pref(PLAYER, 'freemovekills')))
        # The home is the village now: the link is gone from it, and the page for it is refused.
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertNotIn(self.HOME, {shell.page_address(href) for href in self.hrefs(body)})
        self.assertRefused(browser.request(action, fields))
        self.assertEqual(('Hostvale', '0', '0'), (self.home_of(PLAYER), self.pref(PLAYER, 'freemovekills'), self.account(PLAYER, 'gold')['gold']))

    def test_a_change_after_the_free_one_costs_gold_and_gems_and_is_checked_again_when_it_is_made(self):
        """With the free change used at this dragon kill, going home to the main village costs the host's price. A player who
        cannot pay is told so and given no form; a form asked for while they could pay is refused once they cannot; one
        who can pay loses exactly the price, and keeps the free change used."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'newest-' + GNOME, 0)
        self.add_village('Hostvale', settle=1)
        # Too poor: the price is named, what they have is named, and there is nothing to press.
        self.prepare(PLAYER, gold=999, gems=5)
        self.pref(PLAYER, 'homecity', 'Hostvale')
        self.pref(PLAYER, 'freemovekills', 0)
        browser = self.player(PLAYER)
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:600])
        _, status, page = self.press(browser, body, self.HOME)
        self.assertEqual(200, status)
        self.assertIn('costs 1,000 gold and 1 gem', text(page))
        self.assertIn('You have 999 gold and 5 gems and cannot afford it. Nothing was changed.', text(page))
        self.assertEqual([], [a for a, _ in self.forms(page) if 'op=home' in a])
        # With enough, the question names the price.
        self.query('UPDATE accounts SET gold=1500, gems=2 WHERE acctid=?', [self.accounts[PLAYER]])
        status, body = self.get(browser, PLAYER, 'village.php')
        question, forms = self.home_question(browser, body)
        self.assertIn('It costs 1,000 gold and 1 gem.', text(question))
        action, fields = forms[0]
        # Poorer by the time the answer arrives: the server counts again and refuses.
        self.query('UPDATE accounts SET gold=500 WHERE acctid=?', [self.accounts[PLAYER]])
        self.assertRefused(browser.request(action, fields))
        self.assertEqual(('Hostvale', '500', '2'), (self.home_of(PLAYER), *self.account(PLAYER, 'gold', 'gems').values()))
        # Rich again: a new question, a new form, and the exact price is taken.
        self.query('UPDATE accounts SET gold=1500 WHERE acctid=?', [self.accounts[PLAYER]])
        status, body = self.get(browser, PLAYER, 'village.php')
        question, forms = self.home_question(browser, body)
        hops = self.follow(browser, *forms[0])
        self.assertIn(self.village + ' is now your home.', text(hops[-1][3]).replace('`', ''))
        self.assertIn('It cost you 1,000 gold and 1 gem.', text(hops[-1][3]))
        self.assertEqual((self.village, '0'), (self.home_of(PLAYER), self.pref(PLAYER, 'freemovekills')))
        self.assertEqual(('500', '1'), tuple(self.account(PLAYER, 'gold', 'gems').values()))

    def test_a_player_is_offered_only_the_villages_they_may_choose(self):
        """The link is not offered, and its page refuses, in a village that staff did not open to settlers and in a village of
        another race; a forged request for the page, or its form without its tokens or with an answer the question did not
        offer, changes nothing."""
        self.set_modules(villages=1, racegnome=1)
        self.setting('villages', 'newest-' + GNOME, 0)
        self.add_village('Closedvale', settle=0)
        self.add_village('Hostvale', settle=1)
        for place in ('Closedvale', GNOME):
            browser, body = self.visit(PLAYER, location=place, gold=5000, gems=5)
            self.assertNotIn(self.HOME, {shell.page_address(href) for href in self.hrefs(body)}, place)
            status, refused = self.get(browser, PLAYER, self.HOME)
            self.assertEqual(403, status, (place, text(refused)[:400]))
            self.assertIn('You cannot make this village your home. Nothing was changed.', text(refused))
            self.assertIsNone(self.home_of(PLAYER), place)
        # Forged requests in a village that may be chosen.
        for forged in ('no one-use token', 'no tokens at all', 'an answer the question did not offer', 'a field it does not take'):
            # A refusal ends the player's allowed navigation, so each forgery starts from a fresh question.
            browser, body = self.visit(PLAYER, location='Hostvale', gold=5000, gems=5)
            question, forms = self.home_question(browser, body)
            action, fields = forms[0]
            sent = {'no one-use token': {k: v for k, v in fields.items() if k != 'action_token'},
                    'no tokens at all': {'confirmed': '1'},
                    'an answer the question did not offer': {**fields, 'confirmed': '2'},
                    'a field it does not take': {**fields, 'gold': '0'}}[forged]
            self.assertRefused(browser.request(action, sent))
            self.assertIsNone(self.home_of(PLAYER), forged)
            self.assertEqual('5000', self.account(PLAYER, 'gold')['gold'], forged)
        browser, body = self.visit(PLAYER, location='Hostvale', gold=5000, gems=5)
        # The same village as home already: nothing to choose.
        self.pref(PLAYER, 'homecity', 'Hostvale')
        status, refused = self.get(browser, PLAYER, self.HOME)
        self.assertEqual(409, status, text(refused)[:400])
        self.assertIn('This village is already your home. Nothing was changed.', text(refused))


if __name__ == '__main__':
    unittest.main()
