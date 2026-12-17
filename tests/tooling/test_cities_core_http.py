"""What the game does for the Cities module (maintenance task 106, issue #72; docs/MAINT106-20261216.md).

Cities (Dragonsys/lotgd-modules, `modules/cities.php`) turns the one village into several and leans on core behavior that
only it uses: `village.php` for a village other than the default one, driven by the `villagetext` hook; the `travel`
event type, drawn by `module_events()` and started by a developer's trigger; the new day's reset of the day's travels;
and a fight on the road (`op=fight` and `op=run` on a module's page, ending in a forest death). These tests run a
converted copy of Cities (tests/fixtures/cities-module/cities.php, the original with the entry guard, bound SQL and the
variables it left undefined) beside the converted race modules of task 105 (tests/fixtures/race-modules/), installed and
activated on the module manager as a host does, and check each of those through the player's own pages. None of these
modules is part of the package.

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
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

STAFF = 'CitiesCoreStaff'
PLAYER = 'CitiesCorePlayer'
DEVELOPER = 'CitiesCoreDeveloper'
SU_MANAGE_MODULES = 65536
SU_DEVELOPER = 2048
FIXTURES = ROOT / 'tests' / 'fixtures'
SOURCES = {'cities': FIXTURES / 'cities-module' / 'cities.php', 'racegnome': FIXTURES / 'race-modules' / 'racegnome.php',
           'racetestvillage': FIXTURES / 'race-modules' / 'racetestvillage.php'}
MODULES = tuple(SOURCES)
VERSIONS = {'cities': '2.0', 'racegnome': '1.34', 'racetestvillage': '1.0'}
# The bundled modules with an event of the travel type: the tests turn on the ones they draw from.
TRAVEL_EVENTS = ('findgold', 'findgem', 'glowingstream')
GNOME = 'Elysombra'
TESTVILLE = 'Testville'


class CitiesCoreHttpTests(unittest.TestCase):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-cities-core-')
        work = Path(cls.work.name)
        os.chmod(work, 0o755)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'lib'}:
                os.symlink(entry, cls.tree / entry.name)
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
            watched = list(TRAVEL_EVENTS) + ['racehuman', 'darkhorse']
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
        self.set_modules(**{m: 0 for m in MODULES}, **{m: 0 for m in TRAVEL_EVENTS}, racehuman=0, darkhorse=0)
        self.query("DELETE FROM module_settings WHERE modulename IN ('cities','racegnome','racetestvillage') AND setting NOT IN ('villagename')")
        self.query("DELETE FROM module_userprefs WHERE modulename='cities'")

    def tearDown(self):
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
        _, status, page = self.press(browser, staff, 'modules.php')
        self.assertEqual(200, status, text(page)[:600])
        for module in MODULES:
            _, status, page = self.press(browser, page, 'modules.php?show=uninstalled')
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
        """Cities' preference of the player: set it (a value) or read it (None)."""
        acctid = self.accounts[login]
        if value is None:
            rows = self.query("SELECT value FROM module_userprefs WHERE modulename='cities' AND setting=? AND userid=?", [setting, acctid])
            return rows[0]['value'] if rows else None
        self.query("DELETE FROM module_userprefs WHERE modulename='cities' AND setting=? AND userid=?", [setting, acctid])
        self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('cities',?,?,?)", [setting, acctid, str(value)])
        return None

    # Players.

    def now(self):
        return self.query('SELECT NOW() AS n')[0]['n']

    def prepare(self, login, **columns):
        """A character in the village with a race, a specialty and nothing due, or as the columns say."""
        values = {'race': 'Human', 'specialty': 'DA', 'dragonkills': 0, 'dragonpoints': 'a:0:{}', 'age': 1, 'level': 1, 'alive': 1, 'hitpoints': 10,
                  'maxhitpoints': 10, 'location': self.village, 'specialinc': '', 'specialmisc': '', 'lastnewday': '', 'lasthit': self.now(),
                  'turns': 10, 'bufflist': 'a:0:{}', 'badguy': '', 'prefs': 'a:0:{}', 'sex': 0, 'locked': 0, 'loggedin': 0, 'gold': 0, 'experience': 0,
                  'attack': 1, 'defense': 1, 'goldinbank': 0, 'weapon': 'Fists', 'armor': 'T-Shirt'}
        values.update(columns)
        names = list(values)
        self.query('UPDATE accounts SET ' + ','.join('`%s`=?' % n for n in names) + ' WHERE acctid=?', [*values.values(), self.accounts[login]])
        self.query('DELETE FROM module_userprefs WHERE modulename=? AND userid=?', ['cities', self.accounts[login]])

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
        value = 'a:1:{s:%d:"%s";b:1;}' % (len(path), path)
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
        return browser, self.press(browser, body, 'runmodule.php?module=cities&op=travel')[2]

    def road(self, danger=1000, special=0, **settings):
        """Cities with a road on which the player is waylaid every time (a chance of 1000 beats every roll, at 31 Dragon Kills
        where the chance is not scaled down), and the chance of an event on it."""
        self.set_modules(cities=1, racegnome=1)
        self.setting('cities', 'safechance', danger)
        self.setting('cities', 'dangerchance', danger)
        self.setting('cities', 'travelspecialchance', special)
        self.setting('cities', 'newest-' + GNOME, 0)
        for name, value in settings.items():
            self.setting('cities', name, value)

    def drive(self, browser, body, op, limit=150):
        """Follows the fight's `op` link ('fight', or 'run' as the one choice when `op` is 'run') until the page has none."""
        for _ in range(limit):
            links = [h for h in self.hrefs(body) if 'runmodule.php?module=cities' in h and ('op=fight' in h or 'op=run' in h)]
            if op == 'run':
                links = [h for h in links if 'op=run' in h]
            else:
                links = [h for h in links if 'op=fight' in h]
            if not links:
                return body
            body = self.follow(browser, links[0])[-1][3]
        self.fail('the fight did not end: ' + text(body)[:600])

    def embark(self, browser, body, city=GNOME):
        return self.press(browser, body, 'runmodule.php?module=cities&op=travel&city=' + urllib.parse.quote(city))[2]

    # The village (point 1): a location other than the default one, its texts and the features it hides.

    def test_the_capital_is_named_by_cities_and_hides_the_forest_training_and_the_shops(self):
        """In the capital Cities renames the title and the three street headings through `villagetext` and blocks the forest,
        training, the weapon shop and the armor shop through `blocknav()`; the page that gets the player ready for the
        forest (which offers the forest and the shops itself) goes with them. With Cities off nothing of this shows."""
        self.set_modules(cities=1, racegnome=1)
        _, body = self.visit(PLAYER)
        shown = text(body)
        self.assertIn(self.village_name() + ', the Capital City', shown)
        for heading in ('Combat Avenue', 'Store Street', 'Ale Alley'):
            self.assertIn(heading, shown)
        pages = self.pages(body)
        for hidden in ('forest.php', 'train.php', 'weapons.php', 'armor.php', 'getready.php'):
            self.assertNotIn(hidden, pages, hidden)
        for kept in ('runmodule.php', 'healer.php', 'inn.php', 'bank.php', 'stables.php', 'hof.php'):
            self.assertIn(kept, pages, kept)
        self.assertRegex(body, r'href="runmodule\.php\?module=cities&amp;op=travel')
        self.set_modules(cities=0, racegnome=0)
        _, body = self.visit(PLAYER)
        self.assertIn(self.village_name() + ' Square', text(body))
        self.assertTrue({'forest.php', 'train.php', 'weapons.php', 'armor.php', 'getready.php'} <= self.pages(body), self.pages(body))

    def village_name(self):
        return html.unescape(self.village)

    def test_a_home_city_is_named_by_its_module_and_hides_the_inn_the_stables_and_the_rock(self):
        """A player in the city that is the home city of their race: the module's text (racegnome's), and what Cities blocks
        there (inn, stables, rock, Hall of Fame, mercenary camp), while the forest, training and shops stay."""
        self.set_modules(cities=1, racegnome=1)
        self.setting('cities', 'newest-' + GNOME, 0)
        self.pref(PLAYER, 'homecity', GNOME)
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

    def test_another_city_hides_training_and_the_rest_that_belongs_to_the_home_city(self):
        """A player away from home (the city of a race that is not theirs): training, the inn, the stables, the rock, the Hall of
        Fame and the mercenary camp are blocked; the forest and the shops are there."""
        self.set_modules(cities=1, racegnome=1)
        self.setting('cities', 'newest-' + GNOME, 0)
        self.prepare(PLAYER, location=GNOME)
        browser = self.player(PLAYER)
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertEqual(GNOME, self.account(PLAYER)['location'])
        pages = self.pages(body)
        for hidden in ('train.php', 'inn.php', 'stables.php', 'rock.php', 'hof.php', 'mercenarycamp.php'):
            self.assertNotIn(hidden, pages, hidden)
        for kept in ('forest.php', 'weapons.php', 'armor.php', 'getready.php', 'bank.php'):
            self.assertIn(kept, pages, kept)

    def test_the_get_ready_page_offers_only_what_the_village_does(self):
        """getready.php offers the forest, the healer, the bank and the two shops, and lists the shops' wares. It runs the
        `villagetext` hooks as village.php does, so the capital (no forest, no shops) does not offer them there, and
        lists no wares; a city that keeps them does."""
        self.set_modules(cities=1, racegnome=1)
        self.setting('cities', 'newest-' + GNOME, 0)
        for location, offered in ((GNOME, True), (self.village_name(), False)):
            self.prepare(PLAYER, location=location, lastnewday='')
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

    # The race module with a village of its own (task 105's fixture) with Cities on and off.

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

    def test_a_race_with_a_village_of_its_own_lands_in_it_with_cities_and_in_the_capital_without(self):
        """racetestvillage's setrace moves its player to Testville. With Cities active that village is a place (its validlocation
        answer) and its home city is recorded; without Cities the player is in the capital (`resurrection_race_location()`),
        and is not stranded in a village that is no place. racegnome does the same for its city."""
        for race, city in (('Testling', TESTVILLE), ('Gnome', GNOME)):
            self.set_modules(cities=1, racegnome=1, racetestvillage=1)
            self.setting('cities', 'newest-' + GNOME, 0)
            self.choose_race(PLAYER, race)
            self.assertEqual(city, self.account(PLAYER)['location'], race)
            self.assertEqual(city, self.pref(PLAYER, 'homecity'), race)
            self.set_modules(cities=0, racegnome=1, racetestvillage=1)
            self.query("DELETE FROM module_userprefs WHERE modulename='cities' AND userid=?", [self.accounts[PLAYER]])
            self.choose_race(PLAYER, race)
            self.assertEqual(self.village, self.account(PLAYER)['location'], race)
            self.assertIsNone(self.pref(PLAYER, 'homecity'), race)

    def test_a_player_left_in_a_city_that_is_no_place_any_more_is_put_back_in_the_capital(self):
        """Cities switched off with players still out in a city: village.php puts them in the capital and shows its navs."""
        self.set_modules(cities=1, racegnome=1)
        self.setting('cities', 'newest-' + GNOME, 0)
        self.set_modules(cities=0)
        _, body = self.visit(PLAYER, location=GNOME)
        self.assertEqual(self.village, self.account(PLAYER)['location'])
        self.assertTrue({'forest.php', 'train.php', 'inn.php'} <= self.pages(body))

    # The travel event type (point 2).

    def test_a_travel_event_is_drawn_on_the_road_at_the_chance_the_module_sets(self):
        """On a road with a waylaying chance of 100%, `module_events("travel", travelspecialchance)` draws the event the bundled
        glowingstream offers (its chance forced to 100) when the module's chance is 100, and never at 0, where the road ends
        in the fight. The event is secured, so it asks to be continued before it runs (Resurrection's event rules); the
        continue form runs it, on Cities' own address."""
        self.road(special=100)
        self.set_modules(glowingstream=1)
        self.query("UPDATE module_event_hooks SET event_chance='return 100;' WHERE modulename='glowingstream' AND event_type='travel'")
        browser, body = self.travel(PLAYER, dragonkills=31)
        body = self.embark(browser, body)
        self.assertIn('Something Special!', text(body))
        self.assertIn('Continue this encounter?', text(body))
        action, fields = self.form(body, lambda target: 'continue=1' in html.unescape(target))
        self.assertIn('module=cities', html.unescape(action))
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertIn('glowing water', text(hops[-1][3]))
        self.assertIn('Drink', text(hops[-1][3]))
        self.setting('cities', 'travelspecialchance', 0)
        browser, body = self.travel(PLAYER, dragonkills=31)
        body = self.embark(browser, body)
        self.assertNotIn('Something Special!', text(body))
        self.assertIn('op=fight', ' '.join(self.hrefs(body)))

    def forms(self, body):
        parser = Forms()
        parser.feed(body)
        return parser.forms

    def test_the_travel_page_offers_a_developer_the_events_and_nobody_else(self):
        """Developer flag (SU_DEVELOPER): the travel page lists the travel events as forms that start them. A player without the flag
        sees no list, and a forged post of one is refused. A started secured event asks to be continued, then runs."""
        self.road()
        self.set_modules(glowingstream=1)
        browser, body = self.travel(PLAYER)
        self.assertNotIn('eventhandler', body)
        browser, body = self.travel(DEVELOPER)
        forms = [(html.unescape(target), dict(fields)) for target, fields in self.forms(body) if 'eventhandler=module-glowingstream' in html.unescape(target)]
        self.assertEqual(1, len(forms), [t for t, _ in self.forms(body)])
        action, fields = forms[0]
        self.assertIn('module=cities', action)
        # The trigger: a player's own post of the same form is refused whoever it is for.
        player_browser, player_body = self.travel(PLAYER)
        before = self.account(PLAYER, 'specialinc')
        status, _, refused = player_browser.request(action, fields)
        self.assertNotEqual(200, status, text(refused)[:400])
        self.assertEqual(before, self.account(PLAYER, 'specialinc'))
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        shown = text(hops[-1][3])
        self.assertIn('Continue this encounter?', shown)
        action, fields = self.form(hops[-1][3], lambda target: 'continue=1' in html.unescape(target))
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertIn('glowing water', text(hops[-1][3]))

    # The new day (point 3).

    def new_day(self, browser, login):
        """A new day that is due: through its page, and its Continue form if the page asks for one."""
        self.query("UPDATE accounts SET lastnewday='', lasthit='2000-01-01 00:00:00' WHERE acctid=?", [self.accounts[login]])
        status, body = self.get(browser, login, 'newday.php')
        self.assertEqual(200, status, text(body)[:800])
        forms = [(t, f) for t, f in self.forms(body) if html.unescape(t).startswith('newday.php?continue=1')]
        if forms:
            status, _, body = browser.request(html.unescape(forms[0][0]), dict(forms[0][1]))
            self.assertEqual(200, status, text(body)[:800])
        self.assertNotEqual('', self.account(login, 'lastnewday')['lastnewday'])

    def test_a_new_day_resets_the_days_travels(self):
        """Cities' `newday` hook sets `traveltoday` (and the paid-trip mark) to 0 when the new day rolls over."""
        self.set_modules(cities=1, racehuman=1)
        self.prepare(PLAYER)
        browser = self.player(PLAYER)
        self.pref(PLAYER, 'traveltoday', 2)
        self.pref(PLAYER, 'paidcost', 1)
        self.new_day(browser, PLAYER)
        self.assertEqual(('0', '0'), (self.pref(PLAYER, 'traveltoday'), self.pref(PLAYER, 'paidcost')))

    def test_a_resurrection_by_ramius_does_not_reset_the_days_travels(self):
        """Early resurrection runs the `newday` hook with `resurrection` set to 'true', which Cities' hook reads: it is no new day,
        so the travels already made stay counted."""
        self.set_modules(cities=1, racehuman=1)
        self.prepare(PLAYER)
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

    # The fight on the road (point 4): a forest death, running away and a victory under Resurrection's combat.

    def test_a_fight_on_the_road_that_the_player_loses_is_a_forest_death(self):
        """Losing the ambush is the forest's defeat: the player is dead, the gold is gone, a tenth of the experience is lost, the
        death summary names the road, and the Shades and the New Day are not refused by the fight left stored."""
        self.road()
        browser, body = self.travel(PLAYER, dragonkills=31, level=50, hitpoints=1, maxhitpoints=100, gold=77, experience=1000)
        body = self.drive(browser, self.embark(browser, body), 'fight')
        shown = text(body)
        self.assertIn('You died', shown)
        self.assertIn('travelling to ' + GNOME, shown)
        row = self.account(PLAYER, 'alive', 'gold', 'experience', 'hitpoints', 'location')
        self.assertEqual(('0', '0', '900'), (row['alive'], row['gold'], row['experience']))
        self.assertEqual(0, int(row['hitpoints']))
        status, body = self.get(browser, PLAYER, 'shades.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertEqual('', self.account(PLAYER, 'badguy')['badguy'])
        self.assertGreater(int(self.query("SELECT COUNT(*) AS n FROM news WHERE accountid=?", [self.accounts[PLAYER]])[0]['n']), 0)

    def test_running_away_from_the_road_ends_the_fight_and_the_forest_is_open_again(self):
        """Running away (a 40% escape each try, and with `coward` on it costs the day's travel) ends the fight: the player is
        back where they set off, alive. Cities stores the fight as `travel` and never clears it; Resurrection used to answer the
        next forest search with 'Forest combat unavailable', and now clears a fight that no page of the module continues."""
        self.road(coward=1)
        browser, body = self.travel(PLAYER, dragonkills=31, level=50, hitpoints=100, maxhitpoints=100, gold=77, experience=1000, turns=0)
        body = self.drive(browser, self.embark(browser, body), 'run')
        self.assertIn('Escape', text(body))
        self.assertEqual(self.village, self.account(PLAYER, 'location')['location'])
        self.assertEqual('2', self.pref(PLAYER, 'traveltoday'))
        self.assertEqual(('1', '77', '1000'), tuple(self.account(PLAYER, 'alive', 'gold', 'experience').values()))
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
        """A victory pays the creature's experience and offers to continue; with the road clear the journey ends in the city, and
        the fight left stored does not close the forest."""
        self.road()
        browser, body = self.travel(PLAYER, dragonkills=31, level=1, hitpoints=1000, maxhitpoints=1000, attack=30, defense=30, experience=5)
        body = self.drive(browser, self.embark(browser, body), 'fight')
        self.assertIn('Continue your journey', text(body))
        self.assertGreater(int(self.account(PLAYER, 'experience')['experience']), 5)
        self.assertEqual('1', self.account(PLAYER, 'alive')['alive'])
        self.setting('cities', 'safechance', 0)
        self.setting('cities', 'dangerchance', 0)
        link = next(h for h in self.hrefs(body) if 'continue=1' in h and 'op=travel' in h)
        body = self.follow(browser, link)[-1][3]
        self.assertEqual(GNOME, self.account(PLAYER, 'location')['location'])
        self.assertIn('forest.php', self.pages(body))
        self.forest_is_open(browser, body)


if __name__ == '__main__':
    unittest.main()
