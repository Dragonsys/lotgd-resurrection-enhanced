"""Races beyond the four bundled ones (maintenance task 105, issue #74; docs/MAINT105-20261216.md).

Until this task only Human, Elf, Dwarf and Troll could be chosen, and a player whose race was any other could not get a
new day ("Invalid bundled identity"). A race module that is not bundled now works as the bundled ones do: it is offered
on the race page of a new character and after a Dragon Kill, a race it holds back (a minimum of Dragon Kills) cannot be
forced, its race is a race the new day accepts, a player whose race module is off or gone is asked to choose again,
its portrait can be the module's own, the race shows by its translated name in the panel, the bio, the warrior list and
the Hall of Fame, and its village is only a place while a module makes it one (the Villages module).

The fixtures are converted copies of Dragonsys/lotgd-modules's racecat (a race built the way its racebuilder builds
them), raceorc (a race-pack race) and racegnome (a race with a village of its own) in tests/fixtures/race-modules/, and
a synthetic racetestvillage that always moves its player to its village, a synthetic racepixie that is nothing but a spec for
the shared race helper (maintenance task 142) and a synthetic racelegacy that answers the race hooks with no spec, which the
game does not take for a race. As test_compatible_modules_http.py, the server
runs on a symlinked copy of the tree whose modules folder adds the fixtures and whose lib folder has a compatible list
naming them, with its own configuration file, on the installed test database the shard's install left, with mail going
to a capture; the fixtures are installed and activated on the module manager, as a host does. The accounts and rows are
the class's own and are removed.
"""
import hashlib
import html
import json
import os
from pathlib import Path
import re
import shutil
import struct
import subprocess
import sys
import tempfile
import unittest
import zlib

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

STAFF = 'RaceModulesStaff'
PLAYER = 'RaceModulesPlayer'
OTHER = 'RaceModulesOther'
SU_MANAGE_MODULES = 65536
FIXTURES = ROOT / 'tests' / 'fixtures' / 'race-modules'
MODULES = ('racecat', 'raceorc', 'racegnome', 'racetestvillage', 'racepixie', 'racelegacy')
VERSIONS = {'racecat': '1.0', 'raceorc': '1.2', 'racegnome': '1.34', 'racetestvillage': '1.0', 'racepixie': '1.0', 'racelegacy': '1.0'}
# racelegacy answers the race hooks and has no race spec (maintenance task 142): it is installed and active, and no race.
RACES = {'Felyne': 'racecat', 'Orc': 'raceorc', 'Gnome': 'racegnome', 'Testling': 'racetestvillage', 'Pixie': 'racepixie'}
# Human is the game's own race since maintenance task 174 (issue #281) and has no module; the other three are bundled modules.
BUNDLED = {'Elf': 'raceelf', 'Dwarf': 'racedwarf', 'Troll': 'racetroll'}
UNSET = '0'


def png(width, height):
    """A valid solid-colour PNG of the given size."""
    def chunk(kind, data):
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data) & 0xffffffff)
    row = b'\x00' + b'\x30\x60\x90' * width
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(row * height)) + chunk(b'IEND', b''))


class RaceModulesHttpTests(game_clock.ClockPinned):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-race-modules-')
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
        # code), so the fixtures are put there, with the portrait below, and removed with the class.
        cls.fixtures = [ROOT / 'modules' / (module + '.php') for module in MODULES]
        cls.portrait = ROOT / 'assets' / 'racegnome' / 'portrait.png'
        for path in [*cls.fixtures, cls.portrait.parent]:
            if path.exists():
                raise RuntimeError('Refusing to use an existing ' + str(path))
        cls.addClassCleanup(cls.drop_fixtures)
        listed = {}
        for module, path in zip(MODULES, cls.fixtures):
            source = (FIXTURES / (module + '.php')).read_text(encoding='utf-8')
            path.write_text(source, encoding='utf-8')
            listed[module] = hashlib.sha256(source.replace('\r\n', '\n').encode()).hexdigest()
        # The game reads a module's portrait from the assets folder next to its own code (Art::ASSETS, the real tree's),
        # so the file is made there, in a folder of its own that is removed with the class.
        cls.portrait.parent.mkdir()
        cls.portrait.write_bytes(png(100, 120))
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
            cls.accounts[OTHER] = cls.make_account(OTHER, 0)
            cls.bundled_active = {row['modulename']: row['active'] for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?,?,?)', list(BUNDLED.values()))}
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
        cls.query("DELETE FROM translations WHERE uri='race' AND intext IN (?,?)", ['Gnome', 'Felyne'])
        # The villages the modules registered (racepixie's is made when it is installed, with the Villages module installed).
        mine = '(SELECT villageid FROM villages_list WHERE module IN (%s))' % ','.join('?' * len(MODULES))
        for table, column in (('villages_route', 'fromid'), ('villages_route', 'toid'), ('villages_block', 'villageid'), ('villages_text', 'villageid')):
            cls.query('DELETE FROM ' + table + ' WHERE ' + column + ' IN ' + mine, list(MODULES))
        cls.query('DELETE FROM villages_list WHERE module IN (%s)' % ','.join('?' * len(MODULES)), list(MODULES))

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
        shutil.rmtree(cls.portrait.parent, ignore_errors=True)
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
        self.set_modules(**{m: 1 for m in MODULES}, **{m: 1 for m in BUNDLED.values()})
        self.query("DELETE FROM module_settings WHERE modulename IN ('racecat','racegnome') AND setting IN ('mindk','cost')")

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
                         {r['modulename']: str(r['active']) for r in self.query('SELECT modulename,active FROM modules WHERE modulename IN (%s)' % ','.join('?' * len(MODULES)), list(MODULES))})
        cls.installed = True

    def set_modules(self, **states):
        for module, active in states.items():
            self.query('UPDATE modules SET active=? WHERE modulename=?', [int(active), module])

    def setting(self, module, setting, value):
        self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, setting, str(value)])

    # Players.

    def now(self):
        return self.query('SELECT NOW() AS n')[0]['n']

    def prepare(self, login, **columns):
        """The account as a new character (no race, no specialty), or as the columns say."""
        values = {'race': UNSET, 'specialty': '', 'dragonkills': 0, 'dragonpoints': 'a:0:{}', 'age': 0, 'level': 1, 'alive': 1, 'hitpoints': 10,
                  'maxhitpoints': 10, 'location': self.village, 'specialinc': '', 'lastnewday': '', 'lasthit': '2000-01-01 00:00:00', 'turns': 10,
                  'bufflist': 'a:0:{}', 'badguy': '', 'prefs': 'a:0:{}', 'sex': 0, 'locked': 0, 'loggedin': 0}
        values.update(columns)
        names = list(values)
        self.query('UPDATE accounts SET ' + ','.join('`%s`=?' % n for n in names) + ' WHERE acctid=?', [*values.values(), self.accounts[login]])

    def account(self, login):
        return self.query('SELECT race,specialty,location,dragonkills,lastnewday,bufflist FROM accounts WHERE acctid=?', [self.accounts[login]])[0]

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

    def race_forms(self, body):
        parser = Forms()
        parser.feed(body)
        return {dict(fields)['setrace']: (target, dict(fields)) for target, fields in parser.forms if 'setrace' in dict(fields)}

    def race_page(self, browser, login):
        status, body = self.get(browser, login, 'newday.php')
        self.assertEqual(200, status, text(body)[:800])
        return body, self.race_forms(body)

    def choose(self, browser, forms, race):
        target, fields = forms[race]
        status, _, body = browser.request(html.unescape(target), fields)
        return status, body

    def offered(self):
        return {'Human'} | set(BUNDLED) | set(RACES)

    # The tests.

    def test_a_new_character_chooses_a_module_race_and_gets_a_new_day(self):
        """Every active race is on the race page, the module's races with the bundled ones; choosing Felyne sets the race
        and leaves the player in the village; the new day then runs with the module's own buff. Before the task only the
        four bundled races were offered, and a race of any other module made the new day refuse the player."""
        self.prepare(PLAYER)
        browser = self.player(PLAYER)
        body, forms = self.race_page(browser, PLAYER)
        self.assertEqual(self.offered(), set(forms), text(body)[:500])
        self.assertIn('the city of men', text(body))
        status, body = self.choose(browser, forms, 'Felyne')
        self.assertEqual(200, status, text(body)[:800])
        row = self.account(PLAYER)
        self.assertEqual(('Felyne', self.village), (row['race'], row['location']))
        # The same form again is refused: the race is chosen.
        before = self.account(PLAYER)
        self.assertIn(self.choose(browser, forms, 'Felyne')[0], (302, 303, 403, 409))
        self.assertEqual(before, self.account(PLAYER))
        # The specialty is the player's next question; the new day follows it.
        self.query("UPDATE accounts SET specialty='MP' WHERE acctid=?", [self.accounts[PLAYER]])
        status, body = self.get(browser, PLAYER, 'newday.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertIn('Begin New Day', text(body))
        action, fields = self.form(body, lambda target: html.unescape(target).startswith('newday.php?continue=1'))
        status, _, done = browser.request(html.unescape(action), fields)
        self.assertEqual(200, status, text(done)[:800])
        row = self.account(PLAYER)
        self.assertNotEqual('', row['lastnewday'])
        self.assertIn('Cat-like Reflexes', row['bufflist'])

    def test_each_module_race_can_be_chosen(self):
        for race in RACES:
            with self.subTest(race=race):
                self.prepare(PLAYER)
                browser = self.player(PLAYER)
                body, forms = self.race_page(browser, PLAYER)
                self.assertIn(race, forms)
                self.assertEqual(200, self.choose(browser, forms, race)[0])
                self.assertEqual(race, self.account(PLAYER)['race'])

    def test_a_race_a_module_holds_back_is_not_offered_and_cannot_be_forced(self):
        """racecat's `mindk` holds Felyne back from a character with no Dragon Kill; a form forged for it (the token of
        another race's form with Felyne in it) is refused and nothing changes. After a Dragon Kill (race reset, age 0, one
        Dragon Point) the race is offered and chosen."""
        self.setting('racecat', 'mindk', 1)
        self.prepare(PLAYER)
        browser = self.player(PLAYER)
        body, forms = self.race_page(browser, PLAYER)
        self.assertNotIn('Felyne', forms)
        self.assertEqual(self.offered() - {'Felyne'}, set(forms))
        target, fields = forms['Orc']
        before = self.account(PLAYER)
        status, _, refused = browser.request(html.unescape(target), {**fields, 'setrace': 'Felyne'})
        self.assertEqual(409, status, text(refused)[:600])
        self.assertEqual(before, self.account(PLAYER))
        # After a Dragon Kill.
        self.prepare(PLAYER, dragonkills=1, dragonpoints='a:1:{i:0;s:2:"at";}')
        browser = self.player(PLAYER)
        body, forms = self.race_page(browser, PLAYER)
        self.assertEqual(self.offered(), set(forms))
        self.assertEqual(200, self.choose(browser, forms, 'Felyne')[0])
        row = self.account(PLAYER)
        self.assertEqual(('Felyne', self.village, '1'), (row['race'], row['location'], str(row['dragonkills'])))

    def test_a_race_written_without_the_race_helpers_spec_is_not_offered_known_or_kept(self):
        """racelegacy answers `racenames`, `chooserace` and `setrace` as a race module did before the shared race helper and has
        no `racelegacy_race()` spec (maintenance task 142, issue #221): its race is not on the race page, a form forged for it is
        refused, and a player who holds it is asked to choose again at the next new day. racepixie, which is only a spec for the
        helper, is offered, chosen and kept like the others."""
        self.prepare(PLAYER)
        browser = self.player(PLAYER)
        body, forms = self.race_page(browser, PLAYER)
        self.assertNotIn('Legacy', forms)
        self.assertNotIn('Legacy folk', text(body))
        self.assertIn('Pixie', forms)
        self.assertIn('the Pixie folk keep a moonlit court', text(body))
        self.assertEqual(self.offered(), set(forms))
        target, fields = forms['Orc']
        before = self.account(PLAYER)
        status, _, refused = browser.request(html.unescape(target), {**fields, 'setrace': 'Legacy'})
        self.assertIn(status, (400, 409), text(refused)[:600])
        self.assertEqual(before, self.account(PLAYER))
        # A player who holds the race is asked again, as for a race whose module is off, and chooses one the game knows.
        self.prepare(PLAYER, race='Legacy', specialty='MP')
        browser = self.player(PLAYER)
        body, forms = self.race_page(browser, PLAYER)
        self.assertEqual(self.offered(), set(forms))
        self.assertEqual(200, self.choose(browser, forms, 'Pixie')[0])
        self.assertEqual('Pixie', self.account(PLAYER)['race'])
        status, body = self.get(browser, PLAYER, 'newday.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertIn('Begin New Day', text(body))
        action, fields = self.form(body, lambda target: html.unescape(target).startswith('newday.php?continue=1'))
        self.assertEqual(200, browser.request(html.unescape(action), fields)[0])
        self.assertIn('Pixie Quickness', self.account(PLAYER)['bufflist'])

    def test_a_race_whose_module_is_off_or_gone_asks_the_player_to_choose_again(self):
        """A player of a module race (a specialty, a new day due) whose module is turned off, or gone without having
        reset its players, is not refused: the new day shows the race page, without the race, and the player chooses.
        Before the task the new day answered 409 "New Day is unavailable" for that player, for good."""
        for how in ('off', 'gone'):
            with self.subTest(how=how):
                self.prepare(PLAYER, race='Orc', specialty='MP')
                if how == 'off':
                    self.set_modules(raceorc=0)
                else:
                    for table in ('module_hooks', 'module_settings', 'modules'):
                        self.query('DELETE FROM ' + table + ' WHERE modulename=?', ['raceorc'])
                browser = self.player(PLAYER)
                body, forms = self.race_page(browser, PLAYER)
                self.assertEqual(self.offered() - {'Orc'}, set(forms))
                self.assertEqual(200, self.choose(browser, forms, 'Gnome')[0])
                self.assertEqual('Gnome', self.account(PLAYER)['race'])
                # And on with the new day.
                status, body = self.get(browser, PLAYER, 'newday.php')
                self.assertEqual(200, status, text(body)[:800])
                self.assertIn('Begin New Day', text(body))
                if how == 'gone':
                    type(self).installed = False
                    self.install_modules()

    def test_a_player_of_a_race_nothing_offers_is_not_stuck_when_no_race_module_is_active(self):
        """With every race module off, a player of a module race gets 1.1.2's one Continue (Human) and goes on."""
        self.prepare(PLAYER, race='Gnome', specialty='MP')
        self.set_modules(**{m: 0 for m in MODULES}, **{m: 0 for m in BUNDLED.values()})
        browser = self.player(PLAYER)
        status, body = self.get(browser, PLAYER, 'newday.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertIn('No races were installed', text(body))
        action, fields = self.form(body, lambda target: html.unescape(target).startswith('newday.php?continue=1'))
        self.assertIn(browser.request(html.unescape(action), fields)[0], (200, 302, 303))
        self.assertEqual('Human', self.account(PLAYER)['race'])

    def test_a_race_with_a_village_of_its_own_stays_in_the_village_without_the_villages_module(self):
        """racetestvillage moves its player to Testville whether or not it is a place; without a module that makes it
        one (here its `isplace` setting, standing for the Villages module) the player stays in the village, and a player already out
        in a village that is no place is put back by village.php. With it a place, the player is in Testville."""
        self.setting('racetestvillage', 'isplace', 0)
        self.prepare(PLAYER)
        browser = self.player(PLAYER)
        _, forms = self.race_page(browser, PLAYER)
        self.assertEqual(200, self.choose(browser, forms, 'Testling')[0])
        self.assertEqual(('Testling', self.village), (self.account(PLAYER)['race'], self.account(PLAYER)['location']))
        self.setting('racetestvillage', 'isplace', 1)
        self.prepare(PLAYER)
        browser = self.player(PLAYER)
        _, forms = self.race_page(browser, PLAYER)
        self.assertEqual(200, self.choose(browser, forms, 'Testling')[0])
        self.assertEqual('Testville', self.account(PLAYER)['location'])
        # The village is no place any more (the Villages module off): village.php is the village, with its navs.
        self.setting('racetestvillage', 'isplace', 0)
        self.query("UPDATE accounts SET specialty='MP', lasthit=NOW() WHERE acctid=?", [self.accounts[PLAYER]])
        browser = self.player(PLAYER)
        status, body = self.get(browser, PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertEqual(self.village, self.account(PLAYER)['location'])
        self.assertRegex(body, r'href="forest\.php')
        self.assertRegex(body, r'href="inn\.php')

    def test_a_module_races_portrait_is_its_own_or_the_unknown_one(self):
        """Gnome's module names assets/racegnome/portrait.png: the panel's and the phone header's portrait is that file
        (versioned). A race with no portrait of its own (Orc) shows the unknown portrait; so does a Gnome whose file is
        not a valid portrait (too small, not a PNG, too big)."""
        def portraits(body):
            body = html.unescape(body)
            return sorted(set(re.findall(r'<img[^>]*src="(assets/[^"]+)"[^>]*alt="(?:Gnome|Orc)"', body)
                              + re.findall(r'<img[^>]*alt="(?:Gnome|Orc)"[^>]*src="(assets/[^"]+)"', body)))

        def village(race):
            self.prepare(PLAYER, race=race, specialty='MP', lasthit=self.now())
            browser = self.player(PLAYER)
            status, body = self.get(browser, PLAYER, 'village.php')
            self.assertEqual(200, status, text(body)[:800])
            return body
        own = portraits(village('Gnome'))
        self.assertTrue(own and all(p.startswith('assets/racegnome/portrait.png?v=') for p in own), own)
        unknown = portraits(village('Orc'))
        self.assertTrue(unknown and all(p.startswith('assets/custom/portraits/race/unknown.webp') or p == 'assets/portraits/race/unknown.svg' for p in unknown), unknown)
        original = self.portrait.read_bytes()
        try:
            for label, data in (('too small', png(10, 10)), ('not a png', b'GIF89a' + b'\0' * 40), ('too big', png(100, 120) + b'\0' * 420000),
                                ('too large a side', png(3000, 8))):
                with self.subTest(label):
                    self.portrait.write_bytes(data)
                    shown = portraits(village('Gnome'))
                    self.assertTrue(shown and all('racegnome' not in p for p in shown), (label, shown))
        finally:
            self.portrait.write_bytes(original)

    def test_a_module_races_name_shows_translated_in_the_panel_the_bio_the_warrior_list_and_the_hall_of_fame(self):
        """The race's name is the translation of its name in the "race" schema (a raw key, or nothing, shows nowhere)."""
        self.query("INSERT INTO translations (language, uri, intext, outtext, author, version) VALUES ('es','race','Gnome','Gnomo de las Cumbres','test','1')")
        id_ = self.accounts[PLAYER]
        self.prepare(PLAYER, race='Gnome', specialty='MP', lasthit=self.now(), laston=self.now(), loggedin=1, prefs='a:1:{s:8:"language";s:2:"es";}')
        self.prepare(OTHER, race='Felyne', specialty='MP', lasthit=self.now())
        browser = self.player(PLAYER)
        for url in ('village.php', 'bio.php?char=%d' % id_, 'list.php', 'hof.php?op=tough&subop=most', 'hof.php?op=charm&subop=most'):
            with self.subTest(url=url):
                status, body = self.get(browser, PLAYER, url)
                self.assertEqual(200, status, text(body)[:800])
                self.assertIn('Gnomo de las Cumbres', text(body))
        # In a language with no translation the race shows by its name.
        self.prepare(PLAYER, race='Gnome', specialty='MP', lasthit=self.now(), laston=self.now(), loggedin=1)
        browser = self.player(PLAYER)
        for url in ('village.php', 'bio.php?char=%d' % id_, 'list.php', 'hof.php?op=tough&subop=most'):
            with self.subTest(url=url, language='en'):
                status, body = self.get(browser, PLAYER, url)
                self.assertEqual(200, status, text(body)[:800])
                self.assertIn('Gnome', text(body))
                self.assertNotIn('Gnomo', text(body))


if __name__ == '__main__':
    unittest.main()
