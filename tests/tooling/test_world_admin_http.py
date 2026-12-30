"""World over HTTP: the content editors, and the Players follow-ups (Maintenance task 16; docs/MAINT16-20261203.md).

Direction B's sixth step (docs/MAINT8A-20261201.md, sections 3 and 5): every World list is a staff list (lib/admin_table.php)
with header cells, a caption and one Actions column of named buttons, each page titled as its navigation entry; the
creature levels and the weapon and armor editors' dragon kills are one filter on the page, at the addresses they always
had; the Masters and Taunts help names each code by what lib/substitute.php gives; the mount and companion editors offer
only places this game has, show a stored place it lacks as available nowhere, ask yes or no as a choice, and the mount
list names each mount's owners; the drink editor says "Hard alcohol" and asks before a delete; Nasty words keeps its
lists closed with their counts and finds a word without script. Then task 15's follow-ups (4a to 4j): a quick ban with
its reason emptied is refused, a section's moderation page shows 25, plain names for three buttons and two headings, a
module's comment section by its place's name, and the Message of the day window's plain title and named buttons.

These tests take the staff member's path: they sign in through the home page's form, press the village's Staff home link
and the page's own links, submit the page's own forms, and follow every redirect by its Location header. Each fails at
c9c1152.

They borrow test_staff_home_http.py's fixture and path helpers (taken from its class by name, so that none of its tests
runs twice), as test_players_admin_http.py does: the server runs on a symlinked copy of the tree with its own
configuration file, on the installed test database the shard's install left, with mail going to a capture. The synthetic
rows carry the class's marker, or belong to the class's accounts, and are removed; the modules a test turns on are put
back as they were.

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

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server, link_game_tree  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MEGA, PLAYER = 'WorldMega', 'WorldPlayer'
MARKER = 'w16-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
# The modules these tests turn on, each put back as it was: the two module editors, the Dark Horse tavern (a module that
# names its comment section) and two race modules (which answered the editors' place hooks, stablelocs and camplocs, until
# maintenance task 141 gave those to the villages module, which these tests leave off).
MODULES = ('dag', 'drinks', 'darkhorse', 'racehuman', 'racedwarf')
# Every World page and module editor, by the entry it is under: (entry, the links pressed from Staff home).
WORLD = [('Creatures', ['staff/creatures.php']), ('Masters', ['staff/masters.php']), ('Weapons', ['staff/weaponeditor.php']), ('Armor', ['staff/armoreditor.php']),
         ('Mounts', ['staff/mounts.php']), ('Companions', ['staff/companions.php']), ('Titles', ['staff/titleedit.php']), ('Taunts', ['staff/taunt.php']),
         ('Nasty words', ['staff/badword.php']), ("Dag's Bounty Lists", ['runmodule.php?module=dag&manage=true&admin=true']),
         ("Dag's Bounty Lists", ['runmodule.php?module=dag&manage=true&admin=true',
                                 'runmodule.php?module=dag&manage=true&op=viewbounties&type=1&sort=1&dir=1&admin=true']),
         ('Drink Editor', ['runmodule.php?module=drinks&act=editor&admin=true'])]
# The codes lib/substitute.php replaces, each with what the help must say it gives (maintenance task 16; 1.1.2 called %s
# the subjective pronoun and %o the objective one, the other way round).
CODES = {'%w': "the player's name (also written {goodguy})", '%x': "the player's weapon (also written {weapon})",
         '%a': "the player's armor (also written {armor})",
         '%s': 'him or her: the player as the object of a sentence (the objective pronoun)',
         '%o': 'he or she: the player as the subject of a sentence (the subjective pronoun)',
         '%p': 'his or her: what belongs to the player (the possessive pronoun)'}
CODE = re.compile(r'<dt><code>([^<]*)</code></dt><dd>([^<]*)</dd>')
NOWHERE = '{} is not a place in this game'
QUICK_BAN_REFUSED = ('Nothing was deleted and nobody was banned: a ban needs a reason. Write the reason in the Reason box, then press '
                     'Delete checked and ban again.')

tables, one_table, content, cell_text = players.tables, players.one_table, players.content, players.cell_text


class WorldAdminHttpTests(game_clock.ClockPinned):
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-world-')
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
            # Every staff flag but the translator's, whose T links would stand beside every label.
            every = single & ~(f['SU_DOESNT_GIVE_GROTTO'] | f['SU_ANYONE_CAN_SET'] | f['SU_IS_TRANSLATOR'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: int(row['active']) for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?,?,?,?,?)', list(MODULES))}
            # These tests run without the Villages module switched on (a fresh install leaves it off): the race villages are no place here.
            if cls.query("SELECT modulename FROM modules WHERE modulename='villages' AND active=1"):
                raise AssertionError('the Villages module is active')
            cls.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', ['dag', 'drinks'])
            cls.accounts = {}
            for login, flags in ((MEGA, every), (PLAYER, 0)):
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
        cls.query('DELETE FROM commentary WHERE comment LIKE ?', [like])
        cls.query('DELETE FROM moderatedcomments WHERE comment LIKE ?', [like])
        cls.query('DELETE FROM bans WHERE banreason LIKE ?', [like])
        cls.query('DELETE FROM mounts WHERE mountname LIKE ?', [like])
        cls.query('DELETE FROM companions WHERE name LIKE ?', [like])
        cls.query('DELETE FROM drinks WHERE name LIKE ?', [like])
        cls.query('DELETE FROM nastywords WHERE words LIKE ?', [like])
        cls.query('UPDATE accounts SET hashorse=0 WHERE acctid IN (?,?)', [cls.accounts.get(MEGA, 0), cls.accounts.get(PLAYER, 0)])
        for row in cls.query('SELECT acctid FROM accounts WHERE login LIKE ?', [MARKER + '%']):
            cls.remove_account(int(row['acctid']))

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        try:
            self.remove_rows()
            for name in MODULES[2:]:
                self.query('UPDATE modules SET active=? WHERE modulename=?', [self.modules.get(name, 0), name])
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # Fixtures and paths ---------------------------------------------------------------------------------------------

    def turn_on(self, *names):
        """Turns modules on for this test (tearDown puts them back)."""
        self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(names)) + ')', list(names))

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

    def synthetic_accounts(self, count, uniqueid=None):
        """`count` players, logins MARKER-000 up: their acctids in login order."""
        for n in range(count):
            login = f'{MARKER}-{n:03d}'
            self.query("INSERT INTO accounts (login,name,password,superuser,emailaddress,lastip,uniqueid,regdate,restorepage,badguy,companions,"
                       "allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig,laston,lasthit,lastmotd) VALUES "
                       "(?,?,?,0,?,'198.18.16.9',?,'2026-12-01 00:00:00','village.php','','a:0:{}','a:0:{}','','a:0:{}','a:0:{}','a:0:{}','',NOW(),NOW(),NOW())",
                       [login, 'Farmboy ' + login, self.hash, login + '@example.org', hashlib.md5(login.encode()).hexdigest() if uniqueid is None else uniqueid])
        return [int(row['acctid']) for row in self.query('SELECT acctid FROM accounts WHERE login LIKE ? ORDER BY login', [MARKER + '-%'])]

    def mount(self, name, location='all', active=1):
        """A mount copied from the first one, named `name` (MARKER in it), stored at `location`: its id."""
        self.query("INSERT INTO mounts (mountname,mountdesc,mountcategory,mountbuff,mountcostgems,mountcostgold,mountactive,mountforestfights,"
                   "newday,recharge,partrecharge,mountfeedcost,mountlocation,mountdkcost) SELECT ?,'A synthetic mount.',?,mountbuff,1,100,?,"
                   "mountforestfights,newday,recharge,partrecharge,10,?,0 FROM mounts ORDER BY mountid LIMIT 1",
                   [name, 'World ' + MARKER, active, location])
        return int(self.query('SELECT mountid FROM mounts WHERE mountname=?', [name])[0]['mountid'])

    def companion(self, name, location):
        """A companion copied from the first one, named `name` (MARKER in it), stored at `location`: its id."""
        self.query("INSERT INTO companions (name,category,description,attack,attackperlevel,defense,defenseperlevel,maxhitpoints,maxhitpointsperlevel,"
                   "abilities,cannotdie,cannotbehealed,companionlocation,companionactive,companioncostdks,companioncostgems,companioncostgold,jointext,"
                   "dyingtext,allowinshades,allowinpvp,allowintrain) SELECT ?,?,description,attack,attackperlevel,defense,defenseperlevel,maxhitpoints,"
                   "maxhitpointsperlevel,abilities,cannotdie,cannotbehealed,?,1,0,1,100,jointext,dyingtext,allowinshades,allowinpvp,allowintrain "
                   "FROM companions ORDER BY companionid LIMIT 1", [name, 'World ' + MARKER, location])
        return int(self.query('SELECT companionid FROM companions WHERE name=?', [name])[0]['companionid'])

    def row(self, table, column, ident):
        return self.query(f'SELECT * FROM {table} WHERE {column}=?', [ident])

    @staticmethod
    def select(page, name):
        """A select's options: [(value, label, selected)]."""
        found = re.search(r"<select name='" + re.escape(name) + r"'[^>]*>(.*?)</select>", page, re.S)
        assert found, name
        return [(html.unescape(m[1]), html.unescape(m[3]), bool(m[2])) for m in
                re.finditer(r"<option value=['\"]([^'\"]*)['\"]( selected)?>([^<]*)</option>", found.group(1))]

    def comment(self, words, section='village', author=None, when=0):
        self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)',
                   [section, author or self.accounts[PLAYER], words, self.server_time(when)])
        return int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])

    # TESTS 1: every World page --------------------------------------------------------------------------------------

    def test_every_world_page_is_a_staff_list_titled_as_its_entry(self):
        """TESTS 1: a crawl of every World page and module editor, each reached by its link: every table that is not a
        form's layout is a staff list with a caption and header cells (th scope="col"), no row action is bracketed text,
        each list's actions are in one Actions column, and the page's title is the name of the entry it is under."""
        self.mount(f'Crawled {MARKER}')
        browser, page = self.staff_page([])
        visited = []
        for entry, chain in WORLD:
            page = self.again(browser, page, chain)
            with self.subTest(page=chain[-1]):
                self.assertEqual(entry, shell.title(page))
                self.assertEqual([entry], [e[2] for e in shell.staff_nav(page) if e[5]])
                part = content(page)
                lists = 0
                for t in re.finditer(r'<table(?P<attrs>[^>]*)>(?P<inner>.*?)</table>', part, re.S):
                    if re.search(r"class='rz-(?:showform|form-section|stack)'", t['attrs']):
                        continue
                    self.assertIn("class='rz-admin-table", t['attrs'], t.group(0)[:200])
                    self.assertRegex(t['inner'], r"\A<caption>[^<]+</caption><thead><tr class='trhead'>(?:<th scope='col'>.*?</th>)+</tr></thead>")
                    lists += 1
                # Nasty words holds its two word lists, not a table (TESTS 8).
                self.assertGreaterEqual(lists, 0 if entry == 'Nasty words' else 1)
                for found in tables(page):
                    heads = [label for label, _ in found['heads']]
                    if 'Actions' in heads:
                        self.assertEqual('Actions', heads[-1], found['caption'])
                    # Every button and form is in the Actions column; a link elsewhere only names something (a mount's
                    # owners), never acts.
                    for row in found['rows']:
                        for label, inner in row.items():
                            if label != 'Actions':
                                self.assertNotRegex(inner, r'<(?:button|form)\b', label)
                                self.assertNotRegex(inner, r'>(?:Edit|Del|Delete|Activate|Deactivate|Give|Take)</a>', label)
                words = text(part)
                for bracket in re.findall(r'\[[^\]]{0,40}\]', words):
                    self.assertFalse(re.search(r'\b(Edit|Del|Delete|Activate|Deactivate|Give|Take|Close|Owners?)\b', bracket), bracket)
                self.assertNotRegex(part, r'>\s*\[\s*<(?:a|input|button|form)\b')
                visited.append(chain[-1])
        self.assertEqual(len(WORLD), len(visited))

    # TESTS 2: the filters -------------------------------------------------------------------------------------------

    def chips(self, page):
        return [(html.unescape(href), html.unescape(name)) for href, name in shell.CHIP.findall(page)]

    def test_the_creature_level_filter_counts_and_filters_and_keeps_its_addresses(self):
        """TESTS 2: Creatures has one level filter on the page, each level a chip at 1.1.2's address (staff/creatures.php?level=N)
        that names its count; the chosen level is marked, and pressing a chip lists exactly that level's creatures. The
        Levels links are gone from This page."""
        counts = {int(r['level']): int(r['n']) for r in self.query('SELECT creaturelevel AS level, COUNT(*) AS n FROM creatures GROUP BY creaturelevel')}
        browser, page = self.staff_page(['staff/creatures.php'])
        self.assertEqual([(f'staff/creatures.php?level={level}', f'{level} ({n})') for level, n in sorted(counts.items())], self.chips(page))
        self.assertIn("aria-current='true'>1 (", page)
        self.assertFalse([n for n in shell.page_links(page) if 'level=' in n['address'] and n['label'].startswith('Level')])
        for level in (1, 5, max(counts)):
            path, status, page = self.press(browser, page, f'staff/creatures.php?level={level}')
            self.assertEqual(200, status)
            self.assertIn(f"href=\"staff/creatures.php?level={level}\" aria-current='true'>", page)
            found = one_table(self, page)
            self.assertEqual(f'Creatures of level {level}, by name', found['caption'])
            expected = sorted(int(r['creatureid']) for r in self.query('SELECT creatureid FROM creatures WHERE creaturelevel=?', [level]))
            self.assertEqual(expected, sorted(int(cell_text(row['ID'])) for row in found['rows']))
            self.assertEqual({str(level)}, {cell_text(row['Level']) for row in found['rows']})

    def test_the_weapon_and_armor_filters_by_dragon_kills_keep_their_addresses(self):
        """TESTS 2: the weapon and armor editors each have one dragon kill filter on the page in place of 1.1.2's "Weapons
        for N DKs" and "Armor for N DKs" links, each chip at the old address (?level=N) naming its count, from 0 to one past
        the highest; pressing one lists exactly that level's rows."""
        for script, table, unit in (('staff/weaponeditor.php', 'weapons', 'Weapons'), ('staff/armoreditor.php', 'armor', 'Armor')):
            with self.subTest(editor=script):
                counts = {int(r['level']): int(r['n']) for r in self.query(f'SELECT level, COUNT(*) AS n FROM {table} GROUP BY level')}
                browser, page = self.staff_page([script])
                self.assertEqual([(f'{script}?level={level}', f'{level} ({counts.get(level, 0)})') for level in range(max(counts) + 2)], self.chips(page))
                self.assertFalse([n for n in shell.page_links(page) if re.match(unit + r' for [0-9]+ DK', n['label'])])
                for level in (0, 3, max(counts) + 1):
                    path, status, page = self.press(browser, page, f'{script}?level={level}')
                    self.assertEqual(200, status)
                    self.assertIn(f"href=\"{script}?level={level}\" aria-current='true'>", page)
                    found = one_table(self, page)
                    self.assertEqual(['Name', 'Cost', 'Damage' if table == 'weapons' else 'Defense', 'Dragon kills', 'Actions'], [h for h, _ in found['heads']])
                    names = [r['weaponname' if table == 'weapons' else 'armorname'] for r in
                             self.query(f"SELECT {'weaponname' if table == 'weapons' else 'armorname'} FROM {table} WHERE level=?", [level])]
                    self.assertEqual(sorted(names), sorted(cell_text(row['Name']) for row in found['rows']))
                    if not names:
                        self.assertIn('None for these dragon kills.', text(content(page)))

    # TESTS 3: the substitution help ---------------------------------------------------------------------------------

    def test_the_pronoun_help_names_each_code_by_what_substitute_gives(self):
        """TESTS 3: the Masters and Taunts forms name every code lib/substitute.php replaces by what it gives, and the
        substitution itself is checked: for a male and a female player %s gives him or her (the objective pronoun), %o he or
        she (the subjective), %p his or her (1.1.2's help called %s subjective and %o objective)."""
        given = {}
        for sex in (0, 1):
            given[sex] = self.php_eval(
                "require getenv('ROOT') . '/lib/substitute.php'; $session = ['user' => ['sex' => " + str(sex) + ", 'weapon' => 'Sword', 'armor' => 'Mail',"
                " 'name' => 'Hero']]; $badguy = ['creatureweapon' => 'Club', 'creaturename' => 'Ogre']; echo substitute('%s|%o|%p|%x|%a|%W|%X|{weapon}|{armor}');")
        self.assertEqual('him|he|his|Sword|Mail|Ogre|Club|Sword|Mail', given[0])
        self.assertEqual('her|she|her|Sword|Mail|Ogre|Club|Sword|Mail', given[1])
        for script, chain, other, intro in (('staff/masters.php', ['staff/masters.php', 'staff/masters.php?op=edit&id=0'], 'master',
                                             'The following codes are supported in both speeches (case matters):'),
                                            ('staff/taunt.php', ['staff/taunt.php', 'staff/taunt.php?op=edit'], 'monster', 'The following codes are supported (case matters):')):
            with self.subTest(page=script):
                browser, page = self.staff_page(chain)
                help_ = re.search(r"<div class='rz-codes'><p>([^<]*)</p><dl>(.*?)</dl></div>", page, re.S)
                self.assertIsNotNone(help_)
                self.assertEqual(intro, html.unescape(help_.group(1)))
                codes = {html.unescape(code): html.unescape(meaning) for code, meaning in CODE.findall(help_.group(2))}
                self.assertEqual(dict(CODES, **{'%W': f"the {other}'s name (also written {{badguy}})", '%X': f"the {other}'s weapon (also written {{creatureweapon}})"}), codes)
                for sex in (0, 1):
                    objective, subjective, possessive = given[sex].split('|')[:3]
                    self.assertIn(objective, codes['%s'].split(':')[0].split(' or '))
                    self.assertIn(subjective, codes['%o'].split(':')[0].split(' or '))
                    self.assertIn(possessive, codes['%p'].split(':')[0].split(' or '))
                self.assertNotIn('Subjective pronoun', text(page))
                self.assertNotIn('Objective pronoun', text(page))

    # TESTS 4: places ------------------------------------------------------------------------------------------------

    def test_no_editor_offers_a_place_the_game_lacks_and_a_stored_one_shows_as_available_nowhere(self):
        """TESTS 4: with the race modules on and the Villages module off (it answers the place hooks, so nothing does), the mount and companion
        forms offer only the village and Everywhere (c9c1152 offered Romar and Qexelcrag, which no player can reach); a mount
        stored at Romar and a companion stored at Qexelcrag show as available nowhere with the place named, in the form and
        in the list; viewing them stores nothing, and an unchanged save keeps the place."""
        self.turn_on('racehuman', 'racedwarf')
        village = self.query("SELECT value FROM settings WHERE setting='villagename'")
        village = village[0]['value'] if village else 'Degolburg'
        offered = [('all', 'Everywhere'), (village, f'The Village of {village}')]
        offered.sort()
        mid = self.mount(f'Stored at Romar {MARKER}', 'Romar')
        cid = self.companion(f'Stored at Qexelcrag {MARKER}', 'Qexelcrag')
        before = (self.row('mounts', 'mountid', mid), self.row('companions', 'companionid', cid))
        for script, add, field, ident, place, name in (('staff/mounts.php', 'staff/mounts.php?op=add', 'mount[mountlocation]', mid, 'Romar', 'mountname'),
                                                       ('staff/companions.php', 'staff/companions.php?op=add', 'companion[companionlocation]', cid, 'Qexelcrag', 'name')):
            with self.subTest(editor=script):
                browser, page = self.staff_page([script])
                # A new one is offered only the village and Everywhere.
                path, status, form = self.press(browser, page, add)
                self.assertEqual(offered, sorted((v, label) for v, label, _ in self.select(form, field)))
                # The list names the stored place under the row's name.
                page = self.again(browser, form, [script])
                rows = [r for r in one_table(self, page)['rows'] if MARKER in cell_text(r['Name'])]
                self.assertEqual(1, len(rows))
                self.assertIn('Available nowhere: ' + NOWHERE.format(place), cell_text(rows[0]['Name']))
                form = self.again(browser, form, [script, f'{script}?op=edit&id={ident}'])
                options = self.select(form, field)
                self.assertEqual((place, 'Available nowhere: ' + NOWHERE.format(place), True), options[0])
                self.assertEqual(offered, sorted((v, label) for v, label, _ in options[1:]))
                self.assertIn(f'Stored as {place}, which no player can reach here: choose a place this game has. Saving keeps it until you do.', text(form))
                self.assertNotIn('The Village of Romar', form)
                self.assertNotIn('The Village of Qexelcrag', form)
        self.assertEqual(before, (self.row('mounts', 'mountid', mid), self.row('companions', 'companionid', cid)))
        # A save that leaves Availability as it is keeps the stored place.
        for script, ident, column, table, idcolumn, place in (('staff/mounts.php', mid, 'mountlocation', 'mounts', 'mountid', 'Romar'),
                                                               ('staff/companions.php', cid, 'companionlocation', 'companions', 'companionid', 'Qexelcrag')):
            browser, page = self.staff_page([script, f'{script}?op=edit&id={ident}'])
            path, status, page = self.submit(browser, page, lambda a: a.startswith(f'{script}?op=save&id={ident}'))
            self.assertEqual(200, status, text(page)[:300])
            self.assertEqual(place, self.row(table, idcolumn, ident)[0][column])

    # TESTS 5: yes or no ---------------------------------------------------------------------------------------------

    def test_yes_or_no_fields_are_choices_and_an_unchanged_save_stores_the_same(self):
        """TESTS 5: the mount form asks "Player is invulnerable" as a Yes or No choice (c9c1152 asked for a typed 1 or 0),
        Yes posting 1 and No what the buff stores for no; whether the buff stores 1, 0 or nothing, the form chooses the
        stored answer and an unchanged save stores exactly what was stored. The companion form's yes-or-no fields are
        checkboxes that post 1, and an unchanged save stores the companion as it was."""
        mid = self.mount(f'Yes or no {MARKER}')
        field = 'mount[mountbuff][invulnerable]'
        edit = ['staff/mounts.php', f'staff/mounts.php?op=edit&id={mid}']
        browser, page = self.staff_page(edit)
        # Each answer stored through the form itself (a save in the shape the editor stores), then shown and saved again.
        for answer, chosen in (('1', ('1', 'Yes')), ('0', ('0', 'No')), ('', ('', 'No'))):
            with self.subTest(stored=answer):
                path, status, page = self.submit(browser, page, lambda a: a.startswith(f'staff/mounts.php?op=save&id={mid}'), {field: answer})
                self.assertEqual(200, status, text(page)[:300])
                row = self.row('mounts', 'mountid', mid)
                self.assertEqual(answer, self.php_eval('$b = unserialize(' + json.dumps(row[0]['mountbuff']) + '); echo $b["invulnerable"] ?? "";'))
                page = self.again(browser, page, edit)
                options = self.select(page, field)
                self.assertEqual([chosen], [(v, label) for v, label, selected in options if selected])
                self.assertEqual(['Yes', 'No'], [label for _, label, _ in options])
                self.assertEqual('1', options[0][0])
                named = re.search(r"<label for='mount-mountbuff-invulnerable'>(.*?)</label>", page, re.S)
                self.assertIsNotNone(named)
                self.assertEqual('Player is invulnerable:', text(named.group(1)).strip())
                self.assertNotIn('1 = yes', text(page))
                path, status, saved = self.submit(browser, page, lambda a: a.startswith(f'staff/mounts.php?op=save&id={mid}'))
                self.assertEqual(200, status, text(saved)[:300])
                self.assertEqual(row, self.row('mounts', 'mountid', mid))
                page = self.again(browser, saved, edit)
        cid = self.companion(f'Checkboxes {MARKER}', 'all')
        edit = ['staff/companions.php', f'staff/companions.php?op=edit&id={cid}']
        page = self.again(browser, page, edit)
        for name in ('companion[cannotdie]', 'companion[cannotbehealed]', 'companion[allowinshades]', 'companion[allowinpvp]',
                     'companion[allowintrain]', 'companion[abilities][fight]', 'companion[abilities][defend]'):
            self.assertRegex(page, r"<input (?:id='[a-z]+' )?type='checkbox' name='" + re.escape(name) + r"'[^>]* value='1'", name)
        # The first save stores the companion in the editor's shape; the second, unchanged, stores exactly the same.
        path, status, page = self.submit(browser, page, lambda a: a.startswith(f'staff/companions.php?op=save&id={cid}'))
        self.assertEqual(200, status, text(page)[:300])
        row = self.row('companions', 'companionid', cid)
        page = self.again(browser, page, edit)
        path, status, page = self.submit(browser, page, lambda a: a.startswith(f'staff/companions.php?op=save&id={cid}'))
        self.assertEqual(200, status, text(page)[:300])
        self.assertEqual(row, self.row('companions', 'companionid', cid))

    # TESTS 6: owners and delete -------------------------------------------------------------------------------------

    def test_the_mount_list_names_its_owners_and_says_deactivate_first(self):
        """TESTS 6: a mount's Owners cell names the first five owners by login, each a link to its account, then "and N
        more" (c9c1152: a count linked to the xml address); the xml address still answers with every owner; an active
        mount's row says it must be deactivated before it can be deleted (no Delete button); once deactivated, its Delete
        asks first and deletes it by POST with its token, and a GET of the address deletes nothing. Maintenance task 20: it
        asks on a page from the server, naming what each owner gets back (5386b90 asked in the browser)."""
        mid = self.mount(f'Owned {MARKER}')
        owners = self.synthetic_accounts(7)
        self.query('UPDATE accounts SET hashorse=? WHERE acctid IN (' + ','.join('?' * len(owners)) + ')', [mid, *owners])
        browser, page = self.staff_page(['staff/mounts.php'])
        rows = [r for r in one_table(self, page)['rows'] if MARKER in cell_text(r['Name'])]
        self.assertEqual(1, len(rows))
        named = re.findall(r"<li>\s*<a href='staff/user\.php\?op=edit&userid=([0-9]+)'>(.*?)</a>\s*</li>", rows[0]['Owners'], re.S)
        self.assertEqual([(str(a), f'Farmboy {MARKER}-{n:03d}') for n, a in enumerate(owners[:5])], [(a, text(n).strip()) for a, n in named])
        self.assertIn('and 2 more', cell_text(rows[0]['Owners']))
        self.assertNotIn('staff/mounts.php?op=xml', rows[0]['Owners'])
        actions = rows[0]['Actions']
        self.assertIn('Deactivate first to delete', text(actions))
        self.assertNotRegex(actions, r'op=del&')
        # The first owner's link opens its account.
        path, status, account = self.press(browser, page, f'staff/user.php?op=edit&userid={owners[0]}')
        self.assertEqual((200, 'staff/user.php'), (status, path.split('?')[0]))
        self.assertIn(f'{MARKER}-000', account)
        page = self.again(browser, account, ['staff/mounts.php'])
        status, headers, xml = browser.request(f'staff/mounts.php?op=xml&id={mid}')
        self.assertEqual(200, status)
        self.assertEqual(7, xml.count('<name name='))
        page = self.again(browser, page, ['staff/mounts.php'])
        path, status, page = self.submit(browser, page, lambda a: a == f'staff/mounts.php?op=deactivate&id={mid}')
        self.assertEqual(200, status)
        self.assertEqual(0, int(self.row('mounts', 'mountid', mid)[0]['mountactive']))
        page = self.again(browser, page, ['staff/mounts.php'])
        rows = [r for r in one_table(self, page)['rows'] if MARKER in cell_text(r['Name'])]
        delete = re.search(r'<form method=\'POST\' action="staff/mounts\.php\?op=del&amp;id=' + str(mid) + r'">(.*?)<button type=\'submit\'>Delete</button></form>',
                           rows[0]['Actions'], re.S)
        self.assertIsNotNone(delete)
        self.assertIn('name="action_token"', delete.group(1))
        self.assertNotIn('data-rz-confirm', rows[0]['Actions'])
        self.assertNotIn('Deactivate first to delete', text(rows[0]['Actions']))
        # A GET of the delete address deletes nothing.
        status, headers, body = browser.request(f'staff/mounts.php?op=del&id={mid}')
        self.assertEqual(1, len(self.row('mounts', 'mountid', mid)))
        self.assertNotEqual(200, status)
        browser, page = self.staff_page(['staff/mounts.php'])
        path, status, page = self.submit(browser, page, lambda a: a == f'staff/mounts.php?op=del&id={mid}')
        self.assertEqual(200, status)
        self.assertIn('Each of its 7 owners loses it and gets its full price back: 1 gem and 100 gold to the bank.', text(page))
        self.assertEqual(1, len(self.row('mounts', 'mountid', mid)))
        path, status, page = self.submit(browser, page, lambda a: a == f'staff/mounts.php?op=del&id={mid}')
        self.assertEqual(200, status)
        self.assertEqual([], self.row('mounts', 'mountid', mid))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM accounts WHERE hashorse=?', [mid]))

    # TESTS 7: the drink editor --------------------------------------------------------------------------------------

    def test_the_drink_editor_says_hard_alcohol_and_asks_before_a_delete(self):
        """TESTS 7: the drink editor's list names its column "Hard alcohol" (c9c1152: "Hard Alchohol?"), as its form does;
        every Delete asks first and is a POST with its token, as it was. Maintenance task 20: it asks on a page from the
        server (test_staff_questions_http.py), not in the browser."""
        browser, page = self.staff_page(['runmodule.php?module=drinks&act=editor&admin=true'])
        found = one_table(self, page)
        self.assertEqual('Drinks at the inn, by ID', found['caption'])
        self.assertIn('Hard alcohol', [h for h, _ in found['heads']])
        self.assertNotIn('Alchohol', page)
        self.assertTrue(found['rows'])
        for row in found['rows']:
            delete = re.search(r"<form method='POST' action=\"runmodule\.php\?module=drinks&amp;act=editor&amp;op=del&amp;drinkid=[0-9]+&amp;admin=true\">(.*?)"
                               r"<button type='submit'>Delete</button></form>", row['Actions'], re.S)
            self.assertIsNotNone(delete, row['Actions'])
            self.assertRegex(delete.group(1), r"name=[\"']csrf_token[\"']")
            self.assertRegex(delete.group(1), r"name=[\"']action_token[\"']")
            self.assertNotIn('data-rz-confirm', row['Actions'])
        drink = int(self.query('SELECT drinkid FROM drinks ORDER BY drinkid LIMIT 1')[0]['drinkid'])
        path, status, form = self.press(browser, page, f'runmodule.php?module=drinks&act=editor&op=edit&drinkid={drink}&admin=true')
        self.assertEqual(200, status)
        self.assertIn('Hard alcohol', text(form))
        self.assertNotIn('Alchohol', form)

    # TESTS 8: Nasty words -------------------------------------------------------------------------------------------

    def test_nasty_words_keeps_its_lists_closed_and_finds_a_word_without_script(self):
        """TESTS 8: Nasty words (titled as its entry) shows each list closed, a disclosure that names its count and opens
        without script; its note names the setting by its Settings label and links to it; Find, a plain form, opens the
        lists with only the words that hold what was typed (c9c1152 printed every word on the page)."""
        held = self.query("SELECT words FROM nastywords WHERE type='good'")
        self.query("DELETE FROM nastywords WHERE type='good'")
        try:
            self.query("INSERT INTO nastywords (words,type) VALUES (?, 'good')", [f'{MARKER}alpha {MARKER}beta'])
            nasty = self.query("SELECT words FROM nastywords WHERE type='nasty'")
            total = len([w for w in (nasty[0]['words'] if nasty else '').split(' ') if w.strip() != ''])
            browser, page = self.staff_page(['staff/badword.php'])
            self.assertEqual('Nasty words', shell.title(page))
            lists = re.findall(r"<details class='rz-word-list' id='rz-words-(good|nasty)'( open)?><summary>([^<]*)</summary>", page)
            self.assertEqual([('good', '', '2 words: show them'), ('nasty', '', f'{total} words: show them')], lists)
            self.assertNotIn('<script', content(page))
            setting = re.search(r"<p class='rz-badword-setting'>(.*?)</p>", page, re.S)
            self.assertIsNotNone(setting)
            self.assertEqual('These words are filtered only while Filter bad words is Yes in Settings (Chat and player mail). Open Filter bad words in Settings',
                             re.sub(r'\s+', ' ', text(setting.group(1))).strip())
            self.assertIn("href='staff/configuration.php#rz-row-soap'", setting.group(1))
            path, status, found = self.submit(browser, page, lambda a: a == 'staff/badword.php?op=find', {'find': f'{MARKER}al'})
            self.assertEqual(200, status)
            shown = re.findall(r"<details class='rz-word-list' id='rz-words-(good|nasty)'( open)?><summary>([^<]*)</summary><div class='rz-word-list-body'>(.*?)</div></details>",
                               found, re.S)
            self.assertEqual([('good', ' open'), ('nasty', ' open')], [f[:2] for f in shown])
            self.assertEqual(f'1 of the 2 words hold "{MARKER}al"', html.unescape(shown[0][2]))
            self.assertIn(f'{MARKER}alpha', text(shown[0][3]))
            self.assertNotIn(f'{MARKER}beta', text(shown[0][3]))
            self.assertEqual(f'0 of the {total} words hold "{MARKER}al"', html.unescape(shown[1][2]))
            self.assertIn('No word in this list holds that.', text(shown[1][3]))
            # The note's link opens Settings at the setting's row.
            path, status, settings = self.press(browser, found, 'staff/configuration.php#rz-row-soap')
            self.assertEqual((200, 'staff/configuration.php'), (status, path.split('?')[0]))
            self.assertIn('id="rz-row-soap"', settings)
        finally:
            self.query("DELETE FROM nastywords WHERE type='good'")
            for row in held:
                self.query("INSERT INTO nastywords (words,type) VALUES (?, 'good')", [row['words']])

    # TESTS 9: Players follow-ups (4a to 4j) -------------------------------------------------------------------------

    def test_a_quick_ban_with_its_reason_emptied_is_refused(self):
        """TESTS 9 (4a): Delete checked and ban with both reason boxes emptied deletes nothing and bans nobody (c9c1152 saved
        a ban with no reason): the page says so plainly, with a 400."""
        cid = self.comment(f'Rude {MARKER}')
        uniqueid = self.query('SELECT uniqueid FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0]['uniqueid']
        bans = self.count('SELECT COUNT(*) AS n FROM bans')
        browser, page = self.staff_page(['staff/moderate.php'])
        path, status, page = self.submit(browser, page, lambda a: a.startswith('staff/moderate.php?op=commentdelete'), {'reason': '', 'reason0': ' '},
                                         extra=[(f'comment[{cid}]', 'on'), ('delnban', 'Delete checked and ban (3 days)')])
        self.assertEqual(400, status)
        self.assertIn(QUICK_BAN_REFUSED, text(page))
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM commentary WHERE commentid=?', [cid]))
        self.assertEqual(bans, self.count('SELECT COUNT(*) AS n FROM bans'))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM bans WHERE uniqueid=?', [uniqueid]))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM moderatedcomments WHERE comment LIKE ?', ['%' + MARKER + '%']))

    def test_moderation_pages_and_names(self):
        """TESTS 9 (4b, 4c, 4d, 4i): a section's own moderation page shows 25 comments a page (c9c1152: 100) with a Previous
        link to the rest; "Delete checked comments" in sentence case; the audit's button is Restore, as its column; a module's
        comment section is named by the place its module gives it ("Dark Horse Tavern"), on the overview and in the audit,
        not by its key ("(darkhorse)")."""
        self.turn_on('darkhorse')
        tavern = self.query("SELECT value FROM module_settings WHERE modulename='darkhorse' AND setting='tavernname'")
        tavern = tavern[0]['value'] if tavern else 'Dark Horse Tavern'
        for n in range(30):
            self.comment(f'Paged {n:02d} {MARKER}', when=-120 + n)
        self.comment(f'Etched {MARKER}', section='darkhorse')
        snapshot = self.php_eval("echo serialize(['commentid' => 1, 'section' => 'darkhorse', 'author' => 0, 'comment' => " + json.dumps(f'Deleted {MARKER}')
                                 + ", 'postdate' => '2026-12-01 00:00:00']);")
        self.query('INSERT INTO moderatedcomments (moderator,moddate,comment) VALUES (?,NOW(),?)', [self.accounts[MEGA], snapshot])
        browser, page = self.staff_page(['staff/moderate.php'])
        line = [text(i) for i in re.findall(r"<li class='rz-comment'>(.*?)</li>", content(page), re.S) if f'Etched {MARKER}' in i]
        self.assertEqual(1, len(line))
        self.assertIn(f'({tavern})', line[0])
        self.assertNotIn('(darkhorse)', text(content(page)))
        self.assertIn('value="Delete checked comments"', page)
        self.assertNotIn('Delete Checked Comments', page)
        path, status, page = self.press(browser, page, 'staff/moderate.php?area=village')
        self.assertEqual(200, status)
        items = re.findall(r"<li class='rz-comment'>(.*?)</li>", content(page), re.S)
        self.assertEqual(25, len(items))
        self.assertEqual([f'{n:02d}' for n in range(5, 30)], re.findall(r'Paged ([0-9]{2}) ' + MARKER, content(page)))
        older = re.search(r'<a class=\'button\' href="([^"]*)">&lt; Previous</a>', page)
        self.assertIsNotNone(older)
        page = self.again(browser, page, ['staff/moderate.php?op=audit'])
        self.assertIn("<input type='submit' class='button' value='Restore'>", page)
        self.assertNotIn('Unmoderate', page)
        rows = [r for r in one_table(self, page)['rows'] if f'Deleted {MARKER}' in cell_text(r['Comment'])]
        self.assertEqual(1, len(rows))
        self.assertIn(f'({tavern})', cell_text(rows[0]['Comment']))
        self.assertNotIn('(darkhorse)', cell_text(rows[0]['Comment']))

    def test_plain_names_on_staff_home_the_account_page_and_add_a_ban(self):
        """TESTS 9 (4e, 4f, 4g, 4h): Staff home's petitions line says "Marked In progress." (the status's name); an account's
        page names its third button for what it does, "Allow sign-in without confirmation" (its field kept; its question,
        a browser dialog at 5386b90, is on a page from the server since maintenance task 20);
        Add a ban for an account with no browser ID says it has none instead of listing every such account (c9c1152's "same
        browser ID ()" list), and its IP heading is "Accounts with a similar IP address" (c9c1152: "Similar IP's")."""
        browser, staff = self.staff_page([])
        self.assertIn('Marked In progress.', text(staff))
        self.assertNotIn('In-Progress', staff)
        none, other = self.synthetic_accounts(2, uniqueid='')
        path, status, page = self.press(browser, staff, 'staff/user.php')
        path, status, page = self.submit(browser, page, lambda a: a.startswith('staff/user.php?op=search'), {'q': f'{MARKER}-000'})
        path, status, page = self.press(browser, page, f'staff/user.php?op=edit&userid={none}')
        self.assertEqual(200, status)
        self.assertIn("<button type='submit' class='button' name='clearvalidation' value='Allow sign-in without confirmation'>"
                      "Allow sign-in without confirmation</button>", page)
        self.assertNotIn('Mark Email As Valid', page)
        path, status, page = self.press(browser, page, f'staff/user.php?op=setupban&userid={none}')
        self.assertEqual(200, status)
        words = text(content(page))
        self.assertIn('This account has no browser ID, so no other account can share it.', words)
        self.assertNotIn('same browser ID', words)
        self.assertNotIn(f'{MARKER}-001', words.split('Accounts with a similar IP address')[0])
        self.assertIn('Accounts with a similar IP address', words)
        self.assertNotIn("Similar IP's", words)

    def test_the_message_of_the_day_has_a_plain_title_and_named_buttons(self):
        """TESTS 9 (4j): the Message of the day window is titled as its entry (c9c1152: "LoGD Message of the Day (MoTD)"), and
        its two links are named buttons at the same addresses (c9c1152: " [ Add MoTD | Add Poll ]")."""
        browser, staff = self.staff_page([])
        motd = [e for e in shell.staff_nav(staff) if e[3] == 'motd.php']
        self.assertEqual('Message of the day', motd[0][2])
        path, status, page = self.press(browser, staff, 'motd.php')
        self.assertEqual(200, status)
        self.assertEqual('Message of the day', shell.title(page))
        self.assertIn('<title>Message of the day</title>', page)
        self.assertIn("<div class='rz-motd-admin rz-motd-add'><a href='motd.php?op=add' class='button'>Add a message</a>"
                      "<a href='motd.php?op=addpoll' class='button'>Add a poll</a></div>", page)
        self.assertNotIn('LoGD Message of the Day', page)
        self.assertNotRegex(page, r'\[\s*<a href=\'motd\.php\?op=add')
        for address in ('motd.php?op=add', 'motd.php?op=addpoll'):
            status, headers, body = browser.request(address)
            self.assertEqual(200, status, address)


if __name__ == '__main__':
    unittest.main()
