"""The bundled modules with the Cities module active (maintenance task 107, issue #71; docs/MAINT107-20261216.md).

Eleven of the 24 bundled modules have code that only runs while Cities (Dragonsys/lotgd-modules, `modules/cities.php`, which
may be on the compatible module list since issue #70) is active: the four race modules (racehuman, racedwarf, raceelf,
racetroll) answer `travel`, `validlocation`, `moderate`, `stablelocs` and `camplocs` only then, and darkhorse, findgem,
findgold and glowingstream register `travel` events that only Cities' road draws. These tests run the real bundled modules
beside the converted Cities of task 106 (tests/fixtures/cities-module/cities.php), activated on the module manager and
played through the player's own pages, and certify them with Cities on as Phase 3 certified them without it.

They are built on test_cities_core_http.py (the server, the converted Cities, the accounts and the helpers); the tests of
that file are not run again here. Every bundled module starts off, and the class puts each one back as it found it.
"""
import html
import json
import re
import sys
import unittest
import urllib.parse
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

import test_cities_core_http as core  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Forms  # noqa: E402

BUNDLED = ('cedrikspotions', 'crazyaudrey', 'dag', 'darkhorse', 'drinks', 'fairy', 'findgem', 'findgold', 'foilwench', 'game_dice',
           'game_fivesix', 'game_stones', 'glowingstream', 'goldmine', 'lovers', 'outhouse', 'racedwarf', 'raceelf', 'racehuman',
           'racetroll', 'sethsong', 'specialtydarkarts', 'specialtymysticpower', 'specialtythiefskills')
# Each bundled race: its module, its village, the title the village page gets, the commentary section it names, what it
# unblocks of what Cities blocks in a home city (its stables, its mercenary camp) and the line of its own village text.
RACES = {
    'Human': ('racehuman', 'Romar', 'Romar, City of Men', 'village-Human', ('stables.php',), 'heart of Romar'),
    'Dwarf': ('racedwarf', 'Qexelcrag', 'The Caverns of Qexelcrag', 'village-Dwarf', ('mercenarycamp.php',), 'home of the dwarves'),
    'Elf': ('raceelf', 'Glorfindal', 'Glorfindal City', 'village-Elf', (), 'Ancestral Home of the Elves'),
    'Troll': ('racetroll', 'Glukmoore', 'The Swamps of Glukmoore', 'village-Troll', (), 'Home of the Trolls'),
}
RACE_MODULES = tuple(module for module, *_ in RACES.values())
# What Cities blocks: in a home city, and in a city that is not the player's home or the capital.
BLOCKED_AT_HOME = ('inn.php', 'stables.php', 'rock.php', 'hof.php', 'mercenarycamp.php')
BLOCKED_AWAY = ('train.php', 'inn.php', 'stables.php', 'rock.php', 'hof.php', 'mercenarycamp.php')
EDITOR = 'CitiesBundledEditor'
CONFIG = 'CitiesBundledConfig'
MODERATOR = 'CitiesBundledModerator'
SU_EDIT_MOUNTS = 2
SU_EDIT_COMMENTS = 16
SU_EDIT_CONFIG = 128
MARK = 'Cities107'
GNOME = core.GNOME


class CitiesBundledHttpTests(core.CitiesCoreHttpTests):
    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        try:
            cls.all_bundled = {row['modulename']: row['active'] for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (' + ','.join('?' * len(BUNDLED)) + ')', list(BUNDLED))}
            cls.race_settings = cls.query('SELECT modulename,setting,value FROM module_settings WHERE modulename IN (' +
                                          ','.join('?' * len(RACE_MODULES)) + ')', list(RACE_MODULES))
            cls.places = (cls.query('SELECT mountid,mountlocation FROM mounts'), cls.query('SELECT companionid,companionlocation FROM companions'))
            cls.accounts[EDITOR] = cls.make_account(EDITOR, SU_EDIT_MOUNTS)
            cls.accounts[MODERATOR] = cls.make_account(MODERATOR, SU_EDIT_COMMENTS)
            cls.accounts[CONFIG] = cls.make_account(CONFIG, SU_EDIT_CONFIG)
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                cls.query("DELETE FROM mounts WHERE mountname LIKE '" + MARK + "%'")
                cls.query("DELETE FROM companions WHERE name LIKE '" + MARK + "%'")
                cls.query("DELETE FROM commentary WHERE comment LIKE '" + MARK + "%'")
                for row in cls.places[0]:
                    cls.query('UPDATE mounts SET mountlocation=? WHERE mountid=?', [row['mountlocation'], row['mountid']])
                for row in cls.places[1]:
                    cls.query('UPDATE companions SET companionlocation=? WHERE companionid=?', [row['companionlocation'], row['companionid']])
                cls.query('DELETE FROM module_settings WHERE modulename IN (' + ','.join('?' * len(RACE_MODULES)) + ')', list(RACE_MODULES))
                for row in getattr(cls, 'race_settings', []):
                    cls.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', [row['modulename'], row['setting'], row['value']])
                for module, active in getattr(cls, 'all_bundled', {}).items():
                    cls.query('UPDATE modules SET active=? WHERE modulename=?', [active, module])
        finally:
            super().cleanup()

    def setUp(self):
        super().setUp()
        self.reinstall_missing()
        # What an earlier test stored in the places of the game is not for this one.
        for table in ('mounts', 'companions'):
            self.query('DELETE FROM ' + table + ' WHERE ' + ('mountname' if table == 'mounts' else 'name') + ' LIKE ?', [MARK + '%'])
        self.only()

    def reinstall_missing(self):
        """A module a failed test left uninstalled is installed again on the module manager, so one failure does not hide the rest."""
        have = {row['modulename'] for row in self.query('SELECT modulename FROM modules')}
        missing = [m for m in BUNDLED if m not in have]
        if missing:
            browser = self.player(core.STAFF)
            for module in missing:
                self.manage(browser, 'install', module)

    def only(self, *on):
        """Exactly these modules are active (the bundled ones and the fixtures)."""
        names = BUNDLED + core.MODULES
        self.query('UPDATE modules SET active=0 WHERE modulename IN (' + ','.join('?' * len(names)) + ')', list(names))
        if on:
            self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(on)) + ')', list(on))

    def world(self, *more):
        """Cities and the four race modules, with no newest player in any city, and whatever else is asked for."""
        self.only('cities', *RACE_MODULES, *more)
        for _, city, *_ in RACES.values():
            self.setting('cities', 'newest-' + city, 0)

    def at(self, race, location=None, **columns):
        """The village page of a player of `race` (at the home city of the race unless a place is given), whose Cities
        home city is that of the race: (browser, body)."""
        home = RACES[race][1]
        self.prepare(core.PLAYER, race=race, location=location or home, **columns)
        self.pref(core.PLAYER, 'homecity', home)
        browser = self.player(core.PLAYER)
        status, body = self.get(browser, core.PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        return browser, body

    # 1. The race villages as places ---------------------------------------------------------------------------------

    def test_each_race_village_is_a_place_with_its_own_text_and_what_cities_blocks_there(self):
        """With Cities on, each bundled race module makes its village a place (`validlocation`) and names it (`villagetext`):
        the title, the street headings and the text of its own, and what Cities blocks in a home city (the inn, the stables,
        the rock, the Hall of Fame and the mercenary camp), except what the module unblocks for itself (the Human's stables,
        the Dwarf's mercenary camp); training, the forest, the shops and the bank stay."""
        self.world()
        for race, (module, city, title, section, unblocked, line) in RACES.items():
            with self.subTest(race=race):
                _, body = self.at(race)
                self.assertEqual(city, self.account(core.PLAYER)['location'])
                shown = text(body)
                self.assertIn(title, shown)
                self.assertIn(line, shown)
                self.assertNotIn(self.village_name() + ', the Capital City', shown)
                pages = self.pages(body)
                for hidden in BLOCKED_AT_HOME:
                    self.assertEqual(hidden in unblocked, hidden in pages, race + ' ' + hidden)
                for kept in ('forest.php', 'train.php', 'weapons.php', 'armor.php', 'bank.php', 'getready.php', 'runmodule.php'):
                    self.assertIn(kept, pages, race + ' ' + kept)
                self.assertRegex(body, r'href="runmodule\.php\?module=cities&amp;op=travel')

    def test_a_player_of_another_race_in_a_race_village_has_what_cities_blocks_away_from_home(self):
        """A visitor (their home city is another) has training, the inn, the stables, the rock, the Hall of Fame and the
        mercenary camp blocked, again except what the village's own module unblocks (the stables of Romar, the camp of
        Qexelcrag); the forest, the shops and the bank stay. The village's text is the village's, not the visitor's race's."""
        self.world()
        for visitor, (_, _, _, _, _, _) in RACES.items():
            for race, (module, city, title, section, unblocked, line) in RACES.items():
                if race == visitor:
                    continue
                with self.subTest(visitor=visitor, village=race):
                    _, body = self.at(visitor, location=city)
                    self.assertEqual(city, self.account(core.PLAYER)['location'])
                    self.assertIn(title, text(body))
                    pages = self.pages(body)
                    for hidden in BLOCKED_AWAY:
                        self.assertEqual(hidden in unblocked, hidden in pages, visitor + ' in ' + race + ' ' + hidden)
                    for kept in ('forest.php', 'weapons.php', 'armor.php', 'bank.php'):
                        self.assertIn(kept, pages, kept)

    def test_a_race_player_in_the_capital_has_the_capitals_text_and_the_race_module_sets_their_home_city(self):
        """In the capital the text is Cities' (and the forest, training and the shops are gone). A Human who has no home city
        yet gets Romar as one from the race module's `villagetext` answer whichever village they are in (`racehuman_checkcity`),
        which the character panel shows."""
        self.world()
        self.prepare(core.PLAYER, race='Human', location=self.village)
        browser = self.player(core.PLAYER)
        status, body = self.get(browser, core.PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertIn(self.village_name() + ', the Capital City', text(body))
        self.assertEqual('Romar', self.pref(core.PLAYER, 'homecity'))
        self.assertIn('Home City Romar', text(body))
        for hidden in ('forest.php', 'train.php', 'weapons.php', 'armor.php'):
            self.assertNotIn(hidden, self.pages(body))

    def test_a_village_is_a_place_only_while_its_race_module_is_active(self):
        """The module's `validlocation` answer is the village's: with the race module off, a player left in its village is put
        in the capital by village.php (Cities stays on); with it on again the village is a place, and the player can go there."""
        self.world()
        self.prepare(core.PLAYER, race='Dwarf', location='Qexelcrag')
        browser = self.player(core.PLAYER)
        status, body = self.get(browser, core.PLAYER, 'village.php')
        self.assertEqual('Qexelcrag', self.account(core.PLAYER)['location'])
        self.only('cities', 'racehuman', 'raceelf', 'racetroll')
        status, body = self.get(browser, core.PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertEqual(self.village, self.account(core.PLAYER)['location'])
        self.assertIn(self.village_name() + ', the Capital City', text(body))
        self.assertNotIn('Qexelcrag', ' '.join(self.hrefs(body)))
        _, body = self.travel(core.PLAYER, race='Human')
        self.assertNotIn('Qexelcrag', body)

    # 2. Travel ------------------------------------------------------------------------------------------------------

    def go_links(self, body):
        """The Travel page's links to a city: {city: link}."""
        links = {}
        for href in self.hrefs(body):
            query = urllib.parse.parse_qs(urllib.parse.urlsplit(href).query)
            if href.startswith('runmodule.php?') and query.get('module') == ['cities'] and query.get('op') == ['travel'] and query.get('city'):
                links[query['city'][0]] = href
        return links

    def dangerous(self, link):
        return urllib.parse.parse_qs(urllib.parse.urlsplit(link).query).get('d') == ['1']

    def trip_page(self, race, location, turns=5, used=0):
        """The Travel page of a player of `race` standing in `location` with `used` of the day's free travels spent."""
        browser, body = self.at(race, location=location, turns=turns)
        self.pref(core.PLAYER, 'traveltoday', used)
        return browser, self.press(browser, body, 'runmodule.php?module=cities&op=travel')[2]

    def test_the_travel_page_lists_every_other_village_and_a_trip_arrives_in_the_one_chosen(self):
        """The capital's Travel page offers the four race villages as safer trips, and a village's offers the capital as a
        safer trip and the other villages as more dangerous ones (`&d=1`), never the village the player is in. With no danger
        on the roads each trip ends in its village, the village page is that village's, the day's free travels are counted,
        and with none left a trip costs a forest fight."""
        self.world()
        self.setting('cities', 'safechance', 0)
        self.setting('cities', 'dangerchance', 0)
        cities = {city for _, city, *_ in RACES.values()}
        browser, body = self.trip_page('Elf', self.village)
        links = self.go_links(body)
        self.assertEqual(cities, set(links) & cities)
        self.assertFalse(any(self.dangerous(links[c]) for c in cities))
        self.assertIn('Safer Travel', text(body))
        self.assertNotIn('More Dangerous Travel', text(body))
        for race, (module, city, title, section, unblocked, line) in RACES.items():
            with self.subTest(race=race):
                browser, body = self.trip_page('Elf', self.village)
                status, body = self.get(browser, core.PLAYER, self.go_links(body)[city])
                self.assertEqual(200, status, text(body)[:800])
                self.assertEqual(city, self.account(core.PLAYER)['location'])
                self.assertIn(title, text(body))
                self.assertEqual('1', self.pref(core.PLAYER, 'traveltoday'))
                self.assertEqual('5', self.account(core.PLAYER, 'turns')['turns'])
        # From Romar: the capital is the safer trip and the other villages are the dangerous ones.
        browser, body = self.trip_page('Elf', 'Romar')
        links = self.go_links(body)
        self.assertNotIn('Romar', links)
        self.assertEqual(cities - {'Romar'}, set(links) & cities)
        self.assertTrue(all(self.dangerous(links[c]) for c in cities - {'Romar'}))
        self.assertIn('More Dangerous Travel', text(body))
        self.assertFalse(self.dangerous(links[self.village]))
        status, body = self.get(browser, core.PLAYER, links['Glukmoore'])
        self.assertEqual(200, status, text(body)[:800])
        self.assertEqual('Glukmoore', self.account(core.PLAYER)['location'])
        self.assertIn('The Swamps of Glukmoore', text(body))
        # No free travel left: the trip costs a forest fight.
        browser, body = self.trip_page('Elf', 'Glukmoore', turns=5, used=3)
        status, body = self.get(browser, core.PLAYER, self.go_links(body)['Romar'])
        self.assertEqual('Romar', self.account(core.PLAYER)['location'])
        self.assertEqual('4', self.account(core.PLAYER, 'turns')['turns'])
        # Neither: the Travel page offers no trip at all.
        browser, body = self.trip_page('Elf', 'Romar', turns=0, used=3)
        self.assertIn('far too exhausting', text(body))
        self.assertEqual({}, self.go_links(body))


    # 3. The newest player of a village -------------------------------------------------------------------------------

    def test_a_village_with_no_newest_player_names_nobody_and_one_whose_newest_player_is_gone_still_shows(self):
        """Each race module keeps the newest player of its village in Cities' setting `newest-<village>` and names them in its
        village text. With none yet (the setting 0, as Cities leaves it) nobody is named; with an account that no longer exists
        the village still shows and nobody is named (1.1.2's modules read the missing row's name and the page stopped on the
        warning). With one it is their name."""
        self.world()
        for race, (module, city, title, section, unblocked, line) in RACES.items():
            for newest, named in ((0, False), (2000000000, False)):
                with self.subTest(race=race, newest=newest):
                    self.setting('cities', 'newest-' + city, newest)
                    _, body = self.at(race)
                    self.assertIn(line, text(body))
                    self.assertNotRegex(text(body), r'\b0 [.,]')
            self.setting('cities', 'newest-' + city, self.accounts[core.DEVELOPER])
            _, body = self.at(race)
            self.assertIn(self.query('SELECT name FROM accounts WHERE acctid=?', [self.accounts[core.DEVELOPER]])[0]['name'].replace('`', ''), text(body))

    def test_a_new_character_who_chooses_a_bundled_race_starts_in_its_village_as_its_newest_player(self):
        """The race choice of a new character (`setrace`) puts them in the race's village, records it as their Cities home city
        and as the village's newest player, whose village text then says they are new; a player who arrives later is told who is
        the newest. With Cities off the same choice leaves them in the capital and records nothing."""
        self.world()
        for race, (module, city, title, section, unblocked, line) in RACES.items():
            with self.subTest(race=race):
                self.setting('cities', 'newest-' + city, 0)
                browser = self.choose_race(core.PLAYER, race)
                self.assertEqual(city, self.account(core.PLAYER)['location'])
                self.assertEqual(city, self.pref(core.PLAYER, 'homecity'))
                self.assertEqual(str(self.accounts[core.PLAYER]), self.query(
                    "SELECT value FROM module_settings WHERE modulename='cities' AND setting=?", ['newest-' + city])[0]['value'])
                self.query("UPDATE accounts SET specialty='DA', lasthit=NOW() WHERE acctid=?", [self.accounts[core.PLAYER]])
                status, body = self.get(browser, core.PLAYER, 'village.php')
                self.assertEqual(200, status, text(body)[:800])
                self.assertIn(title, text(body))
        self.only('racehuman', 'racedwarf', 'raceelf', 'racetroll')
        self.choose_race(core.PLAYER, 'Dwarf')
        self.assertEqual(self.village, self.account(core.PLAYER)['location'])
        self.assertIsNone(self.pref(core.PLAYER, 'homecity'))

    # 4. The commentary of a race village ----------------------------------------------------------------------------

    def say(self, browser, page, words):
        """Posts `words` through the page's talk form: the page it answers with."""
        action, fields = self.form(page, lambda target: 'comment=1' in target)
        hops = self.follow(browser, action, {**fields, 'insertcommentary': words})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn(words, text(hops[-1][3]))
        return hops[-1][3]

    def test_each_race_village_has_its_own_square_that_moderators_see_and_the_capitals_does_not_show(self):
        """The module's `villagetext` answer names its commentary section (village-<race>) and its `moderate` answer names it for
        the moderators ("City of <village>"): what is said in a village is stored in its section, shows in that village and in
        the moderators' overview, and not on the capital's square; with the race module off the section is not offered."""
        self.world()
        moderator = self.player(MODERATOR)
        for race, (module, city, title, section, unblocked, line) in RACES.items():
            with self.subTest(race=race):
                words = MARK + ' says hello in ' + city
                browser, body = self.at(race)
                self.say(browser, body, words)
                rows = self.query('SELECT section FROM commentary WHERE comment LIKE ?', ['%' + words + '%'])
                self.assertEqual([section], [row['section'] for row in rows])
                status, body = self.get(browser, core.PLAYER, 'village.php')
                self.assertIn(words, text(body))
                self.prepare(core.PLAYER, race=race, location=self.village)
                browser = self.player(core.PLAYER)
                status, body = self.get(browser, core.PLAYER, 'village.php')
                self.assertNotIn(words, text(body))
                status, body = self.get(moderator, MODERATOR, 'moderate.php')
                self.assertEqual(200, status, text(body)[:800])
                self.assertIn('City of ' + city, text(body))
                self.assertIn(words, text(body))
                status, body = self.get(moderator, MODERATOR, 'moderate.php?area=' + section)
                self.assertEqual(200, status, text(body)[:800])
                self.assertIn(words, text(body))
        self.only('cities')
        status, body = self.get(moderator, MODERATOR, 'moderate.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertNotIn('City of Romar', text(body))


    # 5. The stables and the mercenary camp of a race village -------------------------------------------------------

    def mount(self, name, place):
        self.query("INSERT INTO mounts (mountname,mountdesc,mountcategory,mountcostgold,mountlocation,mountactive) VALUES (?,?,?,?,?,1)",
                   [MARK + ' ' + name, 'A mount of the test.', MARK + ' Horses', 100, place])
        return int(self.query('SELECT LAST_INSERT_ID() AS id')[0]['id'])

    def companion(self, name, place):
        self.query("INSERT INTO companions (name,category,description,dyingtext,companionlocation,companionactive,companioncostgold) VALUES (?,?,?,?,?,1,100)",
                   [MARK + ' ' + name, MARK + ' Friends', 'A companion of the test.', 'It falls.', place])
        return int(self.query('SELECT LAST_INSERT_ID() AS id')[0]['id'])

    def test_the_stables_of_romar_and_the_camp_of_qexelcrag_offer_what_is_stored_for_their_village(self):
        """A mount's Availability is the village whose stables sell it (or everywhere), a companion's the village whose mercenary
        camp hires it. With Cities on the Human module's stables (Bertold's Bestiary, which it unblocks) sell the mounts stored
        at Romar and at everywhere and not the capital's; the capital's stables sell the capital's and not Romar's. The
        Dwarf module's camp (A Bestiarium, which it unblocks) hires the companions stored at Qexelcrag and everywhere, and
        the capital's camp the capital's and not Qexelcrag's. Elves and trolls have neither."""
        self.world()
        for where in ('Romar', self.village, 'all', 'Glorfindal'):
            self.mount('Mount ' + where, where)
        for where in ('Qexelcrag', self.village, 'all', 'Glukmoore'):
            self.companion('Companion ' + where, where)
        for location, offered in (('Romar', {'Romar', 'all'}), (self.village, {self.village, 'all'})):
            browser, body = self.at('Human', location=location)
            _, status, stables = self.press(browser, body, 'stables.php')
            self.assertEqual(200, status, text(stables)[:800])
            if location == 'Romar':
                self.assertIn("Bertold's Bestiary", text(stables))
            self.assertEqual({MARK + ' Mount ' + w for w in offered}, {m for m in (MARK + ' Mount ' + w for w in ('Romar', self.village, 'all', 'Glorfindal')) if m in text(stables)}, location)
        for location, offered in (('Qexelcrag', {'Qexelcrag', 'all'}), (self.village, {self.village, 'all'})):
            browser, body = self.at('Dwarf', location=location)
            _, status, camp = self.press(browser, body, 'mercenarycamp.php')
            self.assertEqual(200, status, text(camp)[:800])
            if location == 'Qexelcrag':
                self.assertIn('A Bestiarium', text(camp))
            self.assertEqual({MARK + ' Companion ' + w for w in offered}, {c for c in (MARK + ' Companion ' + w for w in ('Qexelcrag', self.village, 'all', 'Glukmoore')) if c in text(camp)}, location)
        # The elf's and the troll's villages have no stables and no camp for the player to reach.
        for race, city, _ in (('Elf', 'Glorfindal', 0), ('Troll', 'Glukmoore', 0)):
            _, body = self.at(race, location=city)
            self.assertFalse({'stables.php', 'mercenarycamp.php'} & self.pages(body), race)

    def options(self, body, name):
        """The choices of the select `name`: [(value, label, chosen)]."""
        found = re.search(r"<select name='" + re.escape(name) + r"'[^>]*>(.*?)</select>", body, re.S)
        self.assertIsNotNone(found, name)
        return [(html.unescape(v), html.unescape(label), bool(chosen)) for v, chosen, label in re.findall(
            r"<option value='([^']*)'( selected)?>(.*?)</option>", found.group(1), re.S)]

    def staff_get(self, path):
        browser = self.player(EDITOR)
        status, body = self.get(browser, EDITOR, path)
        self.assertEqual(200, status, text(body)[:800])
        return browser, body

    def test_the_mount_and_companion_editors_list_the_race_villages_as_places_while_cities_is_on(self):
        """Maintenance task 16 made a village only a place the editors offer while a module makes it one (Cities), and a stored
        place the game lacks "available nowhere". With Cities on the mount form offers the capital, Romar (the stables the
        Human module unblocks) and everywhere, the companion form the capital, Qexelcrag (the Dwarf's camp) and everywhere; a
        mount stored at Romar and a companion stored at Qexelcrag show as places, with nothing about nowhere, in the list and
        the form, and an unchanged save keeps them. The villages that have no stables or no camp are not offered, and a row
        stored at one shows as nowhere (the elves' village has neither). With Cities off the same rows show as nowhere."""
        self.world()
        mount = self.mount('Mount Romar', 'Romar')
        elf_mount = self.mount('Mount Glorfindal', 'Glorfindal')
        pal = self.companion('Companion Qexelcrag', 'Qexelcrag')
        troll_pal = self.companion('Companion Glukmoore', 'Glukmoore')
        for script, field, ident, stored, places, other, other_place in (
                ('mounts.php', 'mount[mountlocation]', mount, 'Romar', {self.village, 'all', 'Romar'}, elf_mount, 'Glorfindal'),
                ('companions.php', 'companion[companionlocation]', pal, 'Qexelcrag', {self.village, 'all', 'Qexelcrag'}, troll_pal, 'Glukmoore')):
            with self.subTest(editor=script):
                browser, body = self.staff_get(script + '?op=add')
                options = self.options(body, field)
                self.assertEqual(places, {v for v, _, _ in options})
                labels = {v: label for v, label, _ in options}
                self.assertEqual('The Village of ' + stored, labels[stored])
                self.assertEqual('Everywhere', labels['all'])
                self.assertIn(self.village, labels[self.village])
                self.assertNotIn('nowhere', text(body))
                status, listing = self.get(browser, EDITOR, script)
                self.assertEqual(200, status, text(listing)[:800])
                self.assertNotIn('Available nowhere: ' + stored, text(listing))
                self.assertIn('Available nowhere: ' + other_place + ' is not a place in this game', text(listing))
                status, form = self.get(browser, EDITOR, script + '?op=edit&id=%d' % ident)
                chosen = [v for v, _, c in self.options(form, field) if c]
                self.assertEqual([stored], chosen)
                self.assertNotIn('nowhere', text(form))
                status, form = self.get(browser, EDITOR, script + '?op=edit&id=%d' % other)
                self.assertEqual([other_place], [v for v, _, c in self.options(form, field) if c])
                self.assertIn('Available nowhere: ' + other_place + ' is not a place in this game', text(form))
                self.assertEqual(places | {other_place}, {v for v, _, _ in self.options(form, field)})
        # With Cities off the same rows are places no player can reach.
        self.only('racehuman', 'racedwarf', 'raceelf', 'racetroll')
        for script, field, ident, stored in (('mounts.php', 'mount[mountlocation]', mount, 'Romar'), ('companions.php', 'companion[companionlocation]', pal, 'Qexelcrag')):
            browser, form = self.staff_get(script + '?op=edit&id=%d' % ident)
            self.assertIn('Available nowhere: ' + stored + ' is not a place in this game', text(form))
            self.assertEqual({self.village, 'all', stored}, {v for v, _, _ in self.options(form, field)})


    # 6. The travel events -------------------------------------------------------------------------------------------

    def waylaid(self, **columns):
        """A player on the Travel page of a road that always waylays, with an event at the chance set by road(): (browser, body of
        the page the trip to the Gnome city ends on). The fixtures' Gnome city is the destination; the bundled races are off."""
        browser, body = self.travel(core.PLAYER, dragonkills=31, **columns)
        return browser, self.embark(browser, body)

    def force_chance(self, module, chance=100):
        """The module's travel event at this chance for the test (the engine never gives an event more than its own chance, so a
        chance of 20 is drawn one time in five), put back afterwards."""
        saved = self.query("SELECT event_chance FROM module_event_hooks WHERE modulename=? AND event_type='travel'", [module])
        self.assertEqual(1, len(saved), module)
        self.query("UPDATE module_event_hooks SET event_chance=? WHERE modulename=? AND event_type='travel'", ['return %d;' % chance, module])
        self.addCleanup(self.query, "UPDATE module_event_hooks SET event_chance=? WHERE modulename=? AND event_type='travel'",
                        [saved[0]['event_chance'], module])

    def test_each_bundled_travel_event_is_drawn_on_the_road_and_pays_what_it_pays_in_the_forest(self):
        """findgem, findgold and glowingstream each register a `travel` event. On a road that waylays every time, with Cities'
        chance for a special at 100, each is the event drawn when it is the only one active: it is secured, so the road asks to
        continue the encounter (Resurrection's event rules) and the continue form runs it on Cities' own address, with the same
        result as in the forest (a gem, gold, the stream). With the chance at 0 the road ends in the fight, as it does with no
        event module active."""
        for module, shown in (('findgem', 'find a `%gem'.replace('`%', '')), ('findgold', 'gold!'), ('glowingstream', 'glowing water')):
            with self.subTest(event=module):
                self.road(special=100)
                self.only('cities', 'racegnome', module)
                self.force_chance(module)
                browser, body = self.waylaid(level=3, gems=0, gold=0, hitpoints=20, maxhitpoints=20)
                self.assertIn('Something Special!', text(body))
                self.assertIn('Continue this encounter?', text(body))
                self.assertEqual('module:' + module, self.account(core.PLAYER, 'specialinc')['specialinc'])
                action, fields = self.form(body, lambda target: 'continue=1' in html.unescape(target))
                self.assertIn('module=cities', html.unescape(action))
                hops = self.follow(browser, html.unescape(action), fields)
                self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
                self.assertIn(shown, text(hops[-1][3]))
                row = self.account(core.PLAYER, 'gems', 'gold', 'specialinc')
                if module == 'findgem':
                    self.assertEqual('1', row['gems'])
                if module == 'findgold':
                    self.assertGreater(int(row['gold']), 0)
                self.setting('cities', 'travelspecialchance', 0)
                browser, body = self.waylaid(level=3, hitpoints=20, maxhitpoints=20)
                self.assertNotIn('Something Special!', text(body))
                self.assertIn('op=fight', ' '.join(self.hrefs(body)))

    def test_with_every_travel_event_active_each_trip_draws_one_of_them(self):
        """The four bundled travel events are drawn from together: with the chance for a special at 100 every waylaid trip draws
        one (never none), and the draws are not always the same one (findgem and findgold 20, glowingstream and darkhorse 100:
        darkhorse's is 0 for a player whose mount can find the tavern)."""
        self.road(special=100)
        self.only('cities', 'racegnome', 'findgem', 'findgold', 'glowingstream', 'darkhorse')
        seen = set()
        for _ in range(14):
            browser, body = self.waylaid(level=3, hitpoints=20, maxhitpoints=20, hashorse=0)
            self.assertIn('Something Special!', text(body))
            seen.add(self.account(core.PLAYER, 'specialinc')['specialinc'])
        self.assertGreaterEqual(len(seen), 2, seen)
        self.assertLessEqual(seen, {'module:findgem', 'module:findgold', 'module:glowingstream', 'module:darkhorse'})


    # 7. The Dark Horse Tavern on Cities' road -----------------------------------------------------------------------

    def allow(self, login, path):
        """The one navigation the player's last page allowed, as get() sets it, for a form the page posts."""
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(path), path), self.accounts[login]])

    def link_to(self, body, *needles):
        """The first link of the page that holds all the needles."""
        found = [h for h in self.hrefs(body) if all(n in h for n in needles)]
        self.assertTrue(found, (needles, sorted(set(self.hrefs(body)))[:40]))
        return found[0]

    def step(self, browser, login, body, *needles):
        """Presses the page's link that holds the needles: the page it leads to (200)."""
        status, body = self.get(browser, login, self.link_to(body, *needles))
        self.assertEqual(200, status, text(body)[:800])
        return body

    def test_the_dark_horse_tavern_found_on_the_road_plays_its_games_and_leads_back_to_the_road(self):
        """darkhorse's travel event is the tavern in the trees, drawn when the player's mount cannot find it. On Cities' road its
        links (the main room, the old man, the bartender, the tables, the games, the exit) stay on the road's own address, a
        game is played to its end and its Other Games and Return to Main Room links lead back into the tavern on the road, and
        leaving the tavern offers the road's Continue, which takes the player on to the city; no link of it is the forest's.
        1.1.2's Cities passed the tavern a return address of the forest or the reserved travel page only, and the games
        refused it ("Game unavailable") on any other."""
        self.road(special=100)
        self.only('cities', 'racegnome', 'darkhorse', 'game_dice', 'game_stones', 'game_fivesix')
        self.setting('cities', 'safechance', 1000)
        browser, body = self.waylaid(level=3, gold=1000, hitpoints=20, maxhitpoints=20, hashorse=0)
        self.assertIn('cluster of trees', text(body))
        self.assertEqual('module:darkhorse', self.account(core.PLAYER, 'specialinc')['specialinc'])
        road = 'module=cities'
        body = self.step(browser, core.PLAYER, body, road, 'op=tavern')
        self.assertIn('quiet and nearly empty', text(body))
        for link in self.hrefs(body):
            if link.startswith('runmodule.php'):
                self.assertIn(road, link)
            self.assertFalse(link.startswith('forest.php'), link)
        for game in ('game_dice', 'game_stones', 'game_fivesix'):
            with self.subTest(game=game):
                tavern = body
                body = self.step(browser, core.PLAYER, tavern, road, 'op=oldman')
                self.assertIn('Play', text(body))
                body = self.step(browser, core.PLAYER, body, 'module=' + game)
                self.assertNotIn('Game unavailable', text(body))
                self.assertEqual('module:darkhorse', self.account(core.PLAYER, 'specialinc')['specialinc'])
                back = self.link_to(body, road, 'op=tavern')
                other = self.link_to(body, road, 'op=oldman')
                self.assertTrue(back.startswith('runmodule.php?module=cities&'), back)
                self.assertTrue(other.startswith('runmodule.php?module=cities&'), other)
                body = self.step(browser, core.PLAYER, body, road, 'op=tavern')
                self.assertIn('quiet and nearly empty', text(body))
        # A dice game played to its end on the road: while its wager is active the exit is refused, and the refusal's way is the
        # tavern on the road, not the forest.
        tavern = body
        body = self.step(browser, core.PLAYER, tavern, road, 'op=oldman')
        body = self.step(browser, core.PLAYER, body, 'module=game_dice')
        action, fields = self.form(body, lambda target: html.unescape(target).startswith('runmodule.php?module=game_dice'))
        hops = self.follow(browser, html.unescape(action), {**fields, 'action': 'bet', 'bet': '10'})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertEqual(990, int(self.account(core.PLAYER, 'gold')['gold']))
        status, refused = self.get(browser, core.PLAYER, self.link_to(tavern, road, 'op=leave'))
        self.assertEqual(409, status, text(refused)[:800])
        self.assertIn('Resolve the current wager first', text(refused))
        way = self.link_to(refused, 'Return to the Main Room'.replace('Return to the Main Room', 'op=tavern'))
        self.assertTrue(way.startswith('runmodule.php?module=cities&'), way)
        forms = [(t, dict(f)) for t, f in self.forms(hops[-1][3]) if html.unescape(t).startswith('runmodule.php?module=game_dice')]
        keep = [f for t, f in forms]
        self.allow(core.PLAYER, html.unescape(forms[0][0]))
        hops = self.follow(browser, html.unescape(forms[0][0]), {**keep[0], 'action': 'keep'})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertNotIn('Resolve the current wager', text(hops[-1][3]))
        body = self.step(browser, core.PLAYER, hops[-1][3], road, 'op=tavern')
        self.assertIn('quiet and nearly empty', text(body))
        # The exit: a form, then the road's Continue.
        action, fields = self.form(body, lambda target: html.unescape(target).endswith('op=leave'))
        self.assertIn('module=cities', html.unescape(action))
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertIn('You duck out of the tavern', text(hops[-1][3]))
        self.assertEqual('', self.account(core.PLAYER, 'specialinc')['specialinc'])
        self.setting('cities', 'dangerchance', 0)
        self.setting('cities', 'safechance', 0)
        body = self.step(browser, core.PLAYER, hops[-1][3], 'op=travel', 'continue=1')
        self.assertEqual(GNOME, self.account(core.PLAYER)['location'])


    def test_a_player_whose_mount_finds_the_tavern_is_not_given_it_on_the_road(self):
        """darkhorse's travel event is the tavern in the trees for a player whose mount cannot find it (chance 100); for one whose
        mount can (the mount's Dark Horse preference), the tavern has its own entrance and the road never draws it (chance 0): with
        only the tavern active and the chance for a special at 100 the road ends in the fight."""
        self.road(special=100)
        self.only('cities', 'racegnome', 'darkhorse')
        mount = self.mount('Mount that knows the way', 'all')
        self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('darkhorse','mounts','findtavern',?,'1')", [mount])
        self.addCleanup(self.query, "DELETE FROM module_objprefs WHERE modulename='darkhorse' AND objtype='mounts' AND objid=?", [mount])
        browser, body = self.waylaid(level=3, hitpoints=20, maxhitpoints=20, hashorse=mount)
        self.assertNotIn('Something Special!', text(body))
        self.assertIn('op=fight', ' '.join(self.hrefs(body)))
        browser, body = self.waylaid(level=3, hitpoints=20, maxhitpoints=20, hashorse=0)
        self.assertIn('cluster of trees', text(body))

    def test_renaming_a_race_village_moves_the_stables_and_the_camp_with_it(self):
        """A village renamed on its module's settings page (the `changesetting` hook) takes its players, its stables' mounts and its
        camp's companions with it (the Human module moved no mounts in 1.1.2: they stayed at a name no village had, available
        nowhere); the new name is the place the editors offer."""
        self.world()
        mount = self.mount('Mount Romar', 'Romar')
        pal = self.companion('Companion Qexelcrag', 'Qexelcrag')
        for module, old, new, table, column, ident, idcolumn in (('racehuman', 'Romar', 'Romaria', 'mounts', 'mountlocation', mount, 'mountid'),
                                                                 ('racedwarf', 'Qexelcrag', 'Deepholm', 'companions', 'companionlocation', pal, 'companionid')):
            with self.subTest(module=module):
                self.addCleanup(self.query, 'DELETE FROM module_settings WHERE modulename=? AND setting=?', [module, 'villagename'])
                browser = self.player(CONFIG)
                status, body = self.get(browser, CONFIG, 'configuration.php?op=modulesettings&module=' + module)
                self.assertEqual(200, status, text(body)[:800])
                action, fields = self.form(body, lambda target: 'op=modulesettings' in html.unescape(target) and 'save=1' in html.unescape(target))
                key = [k for k in fields if 'villagename' in k]
                self.assertEqual(1, len(key), sorted(fields))
                fields[key[0]] = new
                self.prepare(core.PLAYER, race='Human', location=old)
                self.allow(CONFIG, html.unescape(action))
                hops = self.follow(browser, html.unescape(action), fields)
                self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
                self.assertEqual(new, self.query('SELECT value FROM module_settings WHERE modulename=? AND setting=?', [module, 'villagename'])[0]['value'])
                self.assertEqual(new, self.query('SELECT ' + column + ' AS place FROM ' + table + ' WHERE ' + idcolumn + '=?', [ident])[0]['place'])
                self.assertEqual(new, self.account(core.PLAYER)['location'])


    def test_the_dwarven_kegs_serve_a_drink_only_when_its_preference_says_so_in_the_dwarven_village(self):
        """The Dwarf module's own square in its village, Great Kegs of Ale, is reached from the village page of Qexelcrag and offers
        the drinks the Drinks module marks as served in the dwarven inn (and no other) while Cities is on."""
        self.only('cities', *RACE_MODULES, 'drinks')
        for _, city, *_ in RACES.values():
            self.setting('cities', 'newest-' + city, 0)
        drink = self.query("SELECT drinkid FROM drinks WHERE name='Ale'")[0]['drinkid']
        self.addCleanup(self.query, "DELETE FROM module_objprefs WHERE modulename='racedwarf' AND objtype='drinks'")
        keg = 'runmodule.php?module=racedwarf&op=ale'
        browser, body = self.at('Dwarf')
        self.assertIn(keg, ' '.join(html.unescape(h) for h in self.hrefs(body)))
        kegs = self.press(browser, body, keg)[2]
        self.assertIn('Great Kegs of Ale', text(kegs))
        self.assertNotIn('act=buy&id=' + drink, ' '.join(self.hrefs(kegs)))
        self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('racedwarf','drinks','servedkeg',?,'1')", [drink])
        browser, body = self.at('Dwarf')
        served = self.press(browser, body, keg)[2]
        self.assertIn('module=drinks&act=buy&id=' + drink, ' '.join(self.hrefs(served)))
    def test_a_level_15_player_finds_the_green_dragon_from_the_forest_of_every_race_village(self):
        """The race modules answer `validforestloc`: the forest of a village that is a place seeks out the Green Dragon for a
        player of level 15 who has not met it, wherever the race module's village is (and not for one who has met it)."""
        self.world()
        for race, (module, city, *_) in RACES.items():
            with self.subTest(race=race):
                browser, body = self.at(race, location=city, level=15, seendragon=0)
                status, forest = self.press(browser, body, 'forest.php')[1:]
                self.assertEqual(200, status, text(forest)[:500])
                self.assertIn('op=dragon', ' '.join(self.hrefs(forest)), text(forest)[:800])
                browser, body = self.at(race, location=city, level=15, seendragon=1)
                status, forest = self.press(browser, body, 'forest.php')[1:]
                self.assertNotIn('op=dragon', ' '.join(self.hrefs(forest)))

    # 8. Install, activate and deactivate with Cities on -------------------------------------------------------------

    def manage(self, browser, op, module):
        """The module manager's `op` on `module` as staff press it: the question the manager's page asks, then its answer."""
        path = 'modules.php?op=%s&module=%s' % (op, module)
        status, body = self.get(browser, core.STAFF, path)
        self.assertEqual(200, status, op + ' ' + module + ' ' + text(body)[:600])
        action, fields = self.form(body, lambda target: html.unescape(target).startswith('modules.php?op=' + op + '&module=' + module))
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], op + ' ' + module + ' ' + text(hops[-1][3])[:600])
        return text(hops[-1][3])

    def active(self, module):
        return int(self.query('SELECT active FROM modules WHERE modulename=?', [module])[0]['active'])

    def hooks(self, module):
        return self.query('SELECT location,`function`,whenactive,priority FROM module_hooks WHERE modulename=? ORDER BY location,`function`', [module]) + \
            self.query('SELECT event_type,event_chance FROM module_event_hooks WHERE modulename=? ORDER BY event_type', [module])

    def test_every_bundled_module_activates_deactivates_and_reinstalls_with_cities_on(self):
        """Phase 3 certified each of the 24 bundled modules's lifecycle with Cities not there. With Cities installed and active
        each is activated, deactivated, activated again and reinstalled on the module manager as staff do it, and every one
        keeps the same hooks and event hooks through all of it (reinstalling leaves it inactive, as the manager says)."""
        browser = self.player(core.STAFF)
        self.assertIn('Performing', self.manage(browser, 'activate', 'cities'))
        self.assertEqual(1, self.active('cities'))
        for module in BUNDLED:
            with self.subTest(module=module):
                before = self.hooks(module)
                self.assertTrue(before, module)
                self.assertIn('Performing activate', self.manage(browser, 'activate', module))
                self.assertEqual(1, self.active(module))
                self.assertIn('Performing deactivate', self.manage(browser, 'deactivate', module))
                self.assertEqual(0, self.active(module))
                self.assertIn('Performing activate', self.manage(browser, 'activate', module))
                self.assertEqual(1, self.active(module))
                self.assertIn('Performing reinstall', self.manage(browser, 'reinstall', module))
                self.assertEqual(before, self.hooks(module))
                self.assertIn('Performing activate', self.manage(browser, 'activate', module))
                self.assertEqual(1, self.active(module))
        self.assertEqual(str(len(BUNDLED)), self.query('SELECT COUNT(*) AS n FROM modules WHERE active=1 AND modulename IN (' +
                                                       ','.join('?' * len(BUNDLED)) + ')', list(BUNDLED))[0]['n'])

    def test_a_race_or_event_module_uninstalls_and_installs_again_with_cities_on(self):
        """The modules whose code depends on Cities uninstall and install again with it on: the race modules move their players
        out of their village (to the capital) and make them choose a race again, the Human's mounts and the Dwarf's companions
        stored at the village go to everywhere, and the village stops being a place while the module is out; installing it
        again makes the village a place once more; the three travel events and the tavern lose and regain their event hooks."""
        browser = self.player(core.STAFF)
        self.world('darkhorse', 'findgem', 'findgold', 'glowingstream')
        mount = self.mount('Mount Romar', 'Romar')
        pal = self.companion('Companion Qexelcrag', 'Qexelcrag')
        for race, (module, city, title, section, unblocked, line) in RACES.items():
            with self.subTest(module=module):
                self.prepare(core.PLAYER, race=race, location=city)
                self.assertIn('Performing uninstall', self.manage(browser, 'uninstall', module))
                self.assertEqual('0', self.query('SELECT COUNT(*) AS n FROM modules WHERE modulename=?', [module])[0]['n'])
                self.assertEqual('0', self.query('SELECT COUNT(*) AS n FROM module_hooks WHERE modulename=?', [module])[0]['n'])
                row = self.account(core.PLAYER, 'race', 'location')
                self.assertEqual(self.village, row['location'])
                self.assertNotEqual(race, row['race'])
                self.assertIn('Performing install', self.manage(browser, 'install', module))
                self.assertEqual(0, self.active(module))
                self.assertIn('Performing activate', self.manage(browser, 'activate', module))
                self.prepare(core.PLAYER, race=race, location=city)
                self.pref(core.PLAYER, 'homecity', city)
                status, body = self.get(self.player(core.PLAYER), core.PLAYER, 'village.php')
                self.assertEqual(200, status, text(body)[:800])
                self.assertEqual(city, self.account(core.PLAYER)['location'])
        self.assertEqual('all', self.query('SELECT mountlocation FROM mounts WHERE mountid=?', [mount])[0]['mountlocation'])
        self.assertEqual('all', self.query('SELECT companionlocation FROM companions WHERE companionid=?', [pal])[0]['companionlocation'])
        for module in ('darkhorse', 'findgem', 'findgold', 'glowingstream'):
            with self.subTest(module=module):
                before = self.hooks(module)
                self.assertTrue(any('event_type' in row for row in before), module)
                self.assertIn('Performing uninstall', self.manage(browser, 'uninstall', module))
                self.assertEqual([], self.hooks(module))
                self.assertIn('Performing install', self.manage(browser, 'install', module))
                self.assertEqual(before, self.hooks(module))
                self.assertIn('Performing activate', self.manage(browser, 'activate', module))

    def test_all_24_bundled_modules_run_together_with_cities_and_every_page_of_every_village_opens(self):
        """With all 24 active beside Cities, the pages a player is offered in the capital and in each race village open, for a
        player of the village's own race and for one of another: no link of the village page answers an error, and none
        writes to the PHP error log (every test checks it is empty)."""
        self.only('cities', *BUNDLED)
        for _, city, *_ in RACES.values():
            self.setting('cities', 'newest-' + city, 0)
        seen = set()
        for race, location in (('Human', self.village), ('Human', 'Romar'), ('Dwarf', 'Qexelcrag'), ('Elf', 'Glorfindal'),
                               ('Troll', 'Glukmoore'), ('Elf', 'Qexelcrag'), ('Dwarf', 'Romar')):
            with self.subTest(race=race, village=location):
                browser, body = self.at(race, location=location, gold=500)
                self.assertEqual(location, self.account(core.PLAYER)['location'])
                for link in sorted({h.split('#')[0] for h in self.hrefs(body)}):
                    if re.match(r'^[a-z_]+\.php(\?|$)', link) and 'logout' not in link and not link.startswith(('village.php', 'viewpetition', 'user.php')):
                        status, page = self.get(browser, core.PLAYER, link)
                        self.assertEqual(200, status, location + ' ' + link + ' ' + text(page)[:300])
                        seen.add(link.split('?')[0])
                        # Back to the village for the next link, as a player does.
                        self.query('UPDATE accounts SET location=? WHERE acctid=?', [location, self.accounts[core.PLAYER]])
        for page in ('forest.php', 'train.php', 'inn.php', 'bank.php', 'weapons.php', 'armor.php', 'mercenarycamp.php', 'stables.php',
                     'runmodule.php', 'gypsy.php', 'list.php', 'hof.php', 'news.php', 'rock.php'):
            self.assertIn(page, seen)


for _name in [n for n in dir(core.CitiesCoreHttpTests) if n.startswith('test_')]:
    setattr(CitiesBundledHttpTests, _name, None)

if __name__ == '__main__':
    unittest.main()
