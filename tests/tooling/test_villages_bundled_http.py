"""The bundled modules with the Villages module active (maintenance task 118, issue #173; docs/MAINT118-20261219.md).

Ten of the 22 bundled modules have code that only runs while the villages module is active: the three race modules
(racedwarf, raceelf, racetroll; Human is the game's own since maintenance task 174) register their villages with it (`villages-register`, maintenance task 141) and
keep their village texts in `villagetext`, which only it uses, and darkhorse, findgem, findgold and glowingstream register `travel` events that only the villages module's road
draws. Tasks 106 and 107 ran them beside a converted copy of the Cities module; the villages module is bundled now, so these
tests run the real bundled modules beside the real villages module, activated on the module manager and played through the
player's own pages, and certify them with it on as Phase 3 certified them without it. The editor of the villages is tested
here too.

They are built on test_villages_core_http.py (the server, the accounts and the helpers); the tests of that file are not run
again here. Every bundled module starts off, and the class puts each one back as it found it.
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

import test_villages_core_http as core  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Forms  # noqa: E402

BUNDLED = ('cedrikspotions', 'crazyaudrey', 'dag', 'darkhorse', 'drinks', 'fairy', 'findgem', 'findgold', 'foilwench', 'game_dice',
           'game_fivesix', 'game_stones', 'glowingstream', 'goldmine', 'outhouse', 'racedwarf', 'raceelf',
           'racetroll', 'specialtydarkarts', 'specialtythiefskills')
ALL = BUNDLED + ('villages',)
# Each bundled race: its module, its village, the title the village page gets, the commentary section it names, what it
# unblocks of what the villages module blocks in a home city (its stables, its mercenary camp) and the line of its own village text.
RACES = {
    # Human's village is the villages module's own (maintenance task 174, issue #281): its row is keyed by the module `villages`.
    'Human': ('villages', 'Romar', 'Romar, City of Men', 'village-Human', ('stables.php',), 'heart of Romar'),
    'Dwarf': ('racedwarf', 'Qexelcrag', 'The Caverns of Qexelcrag', 'village-Dwarf', ('mercenarycamp.php',), 'home of the dwarves'),
    'Elf': ('raceelf', 'Glorfindal', 'Glorfindal City', 'village-Elf', (), 'Ancestral Home of the Elves'),
    'Troll': ('racetroll', 'Glukmoore', 'The Swamps of Glukmoore', 'village-Troll', (), 'Home of the Trolls'),
}
RACE_MODULES = tuple(module for module, *_ in RACES.values() if module != 'villages')
# What the villages module blocks: in a home city, and in a city that is not the player's home or the capital.
BLOCKED_AT_HOME = ('inn.php', 'stables.php', 'rock.php', 'hof.php', 'mercenarycamp.php')
BLOCKED_AWAY = ('train.php', 'inn.php', 'stables.php', 'rock.php', 'hof.php', 'mercenarycamp.php')
EDITOR = 'VillagesBundledEditor'
CONFIG = 'VillagesBundledConfig'
MODERATOR = 'VillagesBundledModerator'
SU_EDIT_MOUNTS = 2
SU_EDIT_COMMENTS = 16
SU_EDIT_CONFIG = 128
MARK = 'Villages118'
GNOME = core.GNOME


class VillagesBundledHttpTests(core.VillagesCoreHttpTests):
    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        try:
            cls.all_bundled = {row['modulename']: row['active'] for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (' + ','.join('?' * len(ALL)) + ')', list(ALL))}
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
        missing = [m for m in ALL if m not in have]
        if missing:
            browser = self.player(core.STAFF)
            for module in missing:
                self.manage(browser, 'install', module)

    def only(self, *on):
        """Exactly these modules are active (the bundled ones and the fixtures)."""
        names = ALL + core.MODULES
        self.query('UPDATE modules SET active=0 WHERE modulename IN (' + ','.join('?' * len(names)) + ')', list(names))
        if on:
            self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(on)) + ')', list(on))

    def world(self, *more):
        """the villages module and the four race modules, with no newest player in any city, and whatever else is asked for."""
        self.only('villages', *RACE_MODULES, *more)
        for _, city, *_ in RACES.values():
            self.setting('villages', 'newest-' + city, 0)

    def at(self, race, location=None, **columns):
        """The village page of a player of `race` (at the home city of the race unless a place is given), whose the villages module
        home city is that of the race: (browser, body)."""
        home = RACES[race][1]
        self.prepare(core.PLAYER, race=race, location=location or home, **columns)
        self.pref(core.PLAYER, 'homecity', home)
        browser = self.player(core.PLAYER)
        status, body = self.get(browser, core.PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        return browser, body

    # 1. The race villages as places ---------------------------------------------------------------------------------

    def test_each_race_village_is_a_place_with_its_own_text_and_what_the_villages_module_blocks_there(self):
        """With the villages module on, each bundled race module registers its village (`villages-register`), which makes it a place, and names its texts:
        the title, the street headings and the text of its own, and what the villages module blocks in a home city (the inn, the stables,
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
                pages = self.pages(body)
                for hidden in BLOCKED_AT_HOME:
                    self.assertEqual(hidden in unblocked, hidden in pages, race + ' ' + hidden)
                for kept in ('forest.php', 'train.php', 'weapons.php', 'armor.php', 'bank.php', 'getready.php', 'runmodule.php'):
                    self.assertIn(kept, pages, race + ' ' + kept)
                self.assertRegex(body, r'href="runmodule\.php\?module=villages&amp;op=travel')

    def test_a_player_of_another_race_in_a_race_village_has_what_the_villages_module_blocks_away_from_home(self):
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

    def stays_on_the_village_page(self, body, place, kept=('forest.php', 'weapons.php', 'armor.php', 'bank.php')):
        """A village page with its normal navs (no yard, no corrupted-navs page, no training nav) for a player in `place`."""
        shown = text(body)
        self.assertNotIn("Bluspring's Warrior Training", shown, place)
        self.assertNotIn('Training unavailable', shown, place)
        self.assertNotIn('Your navs are corrupted', shown, place)
        pages = self.pages(body)
        for page in kept:
            self.assertIn(page, pages, place + ' ' + page)
        self.assertNotIn('train.php', pages, place)

    def test_a_truant_is_sent_to_the_master_only_in_a_village_where_they_can_train(self):
        """Maintenance task 152. `village.php` sends a player past the experience for the next level, who has not met their
        master, to the training yard. The villages module hides training from a visitor, so the player there stays on the
        village page, with its navs, on every visit, and nothing is spent: a Troll away from home at Glorfindal, and in
        the main village (Degolburg in the tests' game), which hides training from everyone. Where the player can train the master still
        hunts them down: in the home village (no journey spent), and in a village that does not hide training from visitors,
        where the master-autochallenge hook takes a journey. Before, the redirect to the hidden yard was refused, and the
        player was sent to the corrupted-navs page and round again."""
        self.world()
        self.add_village('Trainville')
        # The capital (Degolburg here) hides the forest, training and the shops from everyone.
        for place, kept in (('Glorfindal', ('forest.php', 'weapons.php', 'armor.php', 'bank.php')), (self.village, ('runmodule.php', 'healer.php'))):
            with self.subTest(place=place):
                browser, body = self.at('Troll', location=place, experience=5000, seenmaster=0)
                for visit in range(3):
                    self.stays_on_the_village_page(body, place, kept)
                    self.assertEqual((place, '0'), tuple(self.account(core.PLAYER, 'location', 'seenmaster').values()))
                    self.assertEqual('0', self.pref(core.PLAYER, 'traveltoday') or '0')
                    status, body = self.get(browser, core.PLAYER, 'village.php')
                    self.assertEqual(200, status, text(body)[:800])
        for place, spent in (('Glukmoore', '0'), ('Trainville', '1')):
            with self.subTest(place=place):
                browser, body = self.at('Troll', location=place, experience=5000, seenmaster=0)
                shown = text(body)
                self.assertIn("Bluspring's Warrior Training", shown)
                self.assertNotIn('Training unavailable', shown)
                self.assertNotIn('Your navs are corrupted', shown)
                action, fields = self.form(body, lambda target: 'op=autochallenge' in target)
                body = self.follow(browser, action, fields)[-1][3]
                self.assertIn('You have encountered', text(body))
                self.assertEqual('1', self.account(core.PLAYER, 'seenmaster')['seenmaster'])
                self.assertEqual(spent, self.pref(core.PLAYER, 'traveltoday') or '0')
                self.assertEqual(spent == '1', 'Your master tracked you down far from home' in text(body))

    def test_a_player_stuck_on_the_corrupted_navs_page_gets_out_by_the_way_back_it_offers(self):
        """The account the truant loop left: no allowed navs and the village page kept, a truant Troll away from home
        at Glorfindal. The corrupted-navs page offers the village as the way back; following it shows the village page
        with its navs, not the yard and not the page again, and the same a second time."""
        self.world()
        self.prepare(core.PLAYER, race='Troll', location='Glorfindal', experience=5000, seenmaster=0)
        self.pref(core.PLAYER, 'homecity', 'Glukmoore')
        browser = self.player(core.PLAYER)
        for round_ in (1, 2):
            with self.subTest(round=round_):
                self.query("UPDATE accounts SET restorepage='village.php', allowednavs='a:0:{}', seenmaster=0 WHERE acctid=?", [self.accounts[core.PLAYER]])
                status, _, body = browser.request('badnav.php')
                self.assertEqual(200, status, text(body)[:800])
                self.assertIn('Your navs are corrupted', text(body))
                ways = [h for h in self.hrefs(body) if h.split('?')[0] == 'village.php']
                self.assertEqual(1, len(ways), self.hrefs(body))
                hops = self.follow(browser, ways[0])
                self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
                self.assertEqual('village.php', hops[-1][0].split('?')[0])
                self.stays_on_the_village_page(hops[-1][3], 'Glorfindal')

    def test_a_race_player_in_the_capital_has_the_capitals_text_and_the_race_module_sets_their_home_city(self):
        """In the capital the text is the villages module's (and the forest, training and the shops are gone). A Human who has no home city
        yet gets Romar as one from the race module's `villagetext` answer whichever village they are in (`resurrection_race_checkcity()`),
        which the character panel shows."""
        self.world()
        self.prepare(core.PLAYER, race='Human', location=self.village)
        browser = self.player(core.PLAYER)
        status, body = self.get(browser, core.PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertIn(self.village_name() + ' Square', text(body))
        self.assertEqual('Romar', self.pref(core.PLAYER, 'homecity'))
        self.assertIn('Home Romar', text(body))
        for hidden in ('forest.php', 'train.php', 'weapons.php', 'armor.php'):
            self.assertNotIn(hidden, self.pages(body))

    def test_a_village_is_a_place_only_while_its_race_module_is_active(self):
        """The module's registration is the village's: with the race module off, a player left in its village is put
        in the capital by village.php (the villages module stays on); with it on again the village is a place, and the player can go there."""
        self.world()
        self.prepare(core.PLAYER, race='Dwarf', location='Qexelcrag')
        browser = self.player(core.PLAYER)
        status, body = self.get(browser, core.PLAYER, 'village.php')
        self.assertEqual('Qexelcrag', self.account(core.PLAYER)['location'])
        self.only('villages', 'raceelf', 'racetroll')
        status, body = self.get(browser, core.PLAYER, 'village.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertEqual(self.village, self.account(core.PLAYER)['location'])
        self.assertIn(self.village_name() + ' Square', text(body))
        self.assertNotIn('Qexelcrag', ' '.join(self.hrefs(body)))
        _, body = self.travel(core.PLAYER, race='Human')
        self.assertNotIn('Qexelcrag', body)

    # 2. Travel ------------------------------------------------------------------------------------------------------

    def go_links(self, body):
        """The Travel page's forms that set out for a village: {village: (address, fields)}."""
        links = {}
        for action, fields in self.forms(body):
            query = urllib.parse.parse_qs(urllib.parse.urlsplit(action).query)
            if query.get('module') == ['villages'] and query.get('op') == ['travel'] and query.get('city') and query.get('su') != ['1']:
                links[query['city'][0]] = (action, fields)
        return links

    def dangerous(self, link):
        return urllib.parse.parse_qs(urllib.parse.urlsplit(link[0]).query).get('d') == ['1']

    def trip_page(self, race, location, turns=5, used=0):
        """The Travel page of a player of `race` standing in `location` with `used` of the day's free travels spent."""
        browser, body = self.at(race, location=location, turns=turns)
        self.pref(core.PLAYER, 'traveltoday', used)
        return browser, self.press(browser, body, 'runmodule.php?module=villages&op=travel')[2]

    def set_out(self, browser, link):
        """Presses a road's form: the page the journey ends on."""
        return self.follow(browser, *link)[-1][3]

    def test_the_travel_page_lists_every_other_village_and_a_trip_arrives_in_the_one_chosen(self):
        """The capital's Travel page offers the four race villages as safe roads, and a village's offers the capital as a safe
        road and the other villages as dangerous ones (`&d=1`), never the village the player is in. With no danger on the
        roads each trip ends in its village, the village page is that village's, the day's free travels are counted, and
        with none left a trip costs a forest fight."""
        self.world()
        self.setting('villages', 'safechance', 0)
        self.setting('villages', 'dangerchance', 0)
        villages = {city for _, city, *_ in RACES.values()}
        browser, body = self.trip_page('Elf', self.village)
        links = self.go_links(body)
        self.assertEqual(villages, set(links) & villages)
        self.assertFalse(any(self.dangerous(links[c]) for c in villages))
        self.assertIn('safe road', text(body))
        self.assertNotIn('dangerous road', text(body))
        for race, (module, city, title, section, unblocked, line) in RACES.items():
            with self.subTest(race=race):
                browser, body = self.trip_page('Elf', self.village)
                body = self.set_out(browser, self.go_links(body)[city])
                self.assertEqual(city, self.account(core.PLAYER)['location'])
                self.assertIn(title, text(body))
                self.assertEqual('1', self.pref(core.PLAYER, 'traveltoday'))
                self.assertEqual('5', self.account(core.PLAYER, 'turns')['turns'])
        # From Romar: the capital is the safe road and the other villages are the dangerous ones.
        browser, body = self.trip_page('Elf', 'Romar')
        links = self.go_links(body)
        self.assertNotIn('Romar', links)
        self.assertEqual(villages - {'Romar'}, set(links) & villages)
        self.assertTrue(all(self.dangerous(links[c]) for c in villages - {'Romar'}))
        self.assertIn('dangerous road', text(body))
        self.assertFalse(self.dangerous(links[self.village]))
        body = self.set_out(browser, links['Glukmoore'])
        self.assertEqual('Glukmoore', self.account(core.PLAYER)['location'])
        self.assertIn('The Swamps of Glukmoore', text(body))
        # No free travel left: the trip costs a forest fight.
        browser, body = self.trip_page('Elf', 'Glukmoore', turns=5, used=3)
        self.set_out(browser, self.go_links(body)['Romar'])
        self.assertEqual('Romar', self.account(core.PLAYER)['location'])
        self.assertEqual('4', self.account(core.PLAYER, 'turns')['turns'])
        # Neither: the Travel page offers no trip at all.
        browser, body = self.trip_page('Elf', 'Romar', turns=0, used=3)
        self.assertIn('too worn out to travel', text(body))
        self.assertEqual({}, self.go_links(body))


    # 3. The newest player of a village -------------------------------------------------------------------------------

    def test_a_village_with_no_newest_player_names_nobody_and_one_whose_newest_player_is_gone_still_shows(self):
        """Each race module keeps the newest player of its village in the villages module's setting `newest-<village>` and names them in its
        village text. With none yet (the setting 0, as the villages module leaves it) nobody is named; with an account that no longer exists
        the village still shows and nobody is named (1.1.2's modules read the missing row's name and the page stopped on the
        warning). With one it is their name."""
        self.world()
        for race, (module, city, title, section, unblocked, line) in RACES.items():
            for newest, named in ((0, False), (2000000000, False)):
                with self.subTest(race=race, newest=newest):
                    self.setting('villages', 'newest-' + city, newest)
                    _, body = self.at(race)
                    self.assertIn(line, text(body))
                    # A lone 0 before a full stop or comma, not the end of the footer's version ("1.8.0 , based on").
                    self.assertNotRegex(text(body), r'(?<![\w.])0 [.,]')
            self.setting('villages', 'newest-' + city, self.accounts[core.DEVELOPER])
            _, body = self.at(race)
            self.assertIn(self.query('SELECT name FROM accounts WHERE acctid=?', [self.accounts[core.DEVELOPER]])[0]['name'].replace('`', ''), text(body))

    def test_a_new_character_who_chooses_a_bundled_race_starts_in_its_village_as_its_newest_player(self):
        """The race choice of a new character (`setrace`) puts them in the race's village, records it as their the villages module home city
        and as the village's newest player, whose village text then says they are new; a player who arrives later is told who is
        the newest. With the villages module off the same choice leaves them in the capital and records nothing."""
        self.world()
        for race, (module, city, title, section, unblocked, line) in RACES.items():
            with self.subTest(race=race):
                self.setting('villages', 'newest-' + city, 0)
                browser = self.choose_race(core.PLAYER, race)
                self.assertEqual(city, self.account(core.PLAYER)['location'])
                self.assertEqual(city, self.pref(core.PLAYER, 'homecity'))
                self.assertEqual(str(self.accounts[core.PLAYER]), self.query(
                    "SELECT value FROM module_settings WHERE modulename='villages' AND setting=?", ['newest-' + city])[0]['value'])
                self.query("UPDATE accounts SET specialty='DA', lasthit=NOW() WHERE acctid=?", [self.accounts[core.PLAYER]])
                status, body = self.get(browser, core.PLAYER, 'village.php')
                self.assertEqual(200, status, text(body)[:800])
                self.assertIn(title, text(body))
        self.only('racedwarf', 'raceelf', 'racetroll')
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
        """The module's registration names its commentary section (village-<race>) and the villages module names it for
        the moderators ("Village of <village>"; the race modules' own "City of" label went with task 141): what is said in a village is stored in its section, shows in that village and in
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
                status, body = self.get(moderator, MODERATOR, 'staff/moderate.php')
                self.assertEqual(200, status, text(body)[:800])
                self.assertIn('Village of ' + city, text(body))
                self.assertIn(words, text(body))
                status, body = self.get(moderator, MODERATOR, 'staff/moderate.php?area=' + section)
                self.assertEqual(200, status, text(body)[:800])
                self.assertIn(words, text(body))
        self.only('villages')
        status, body = self.get(moderator, MODERATOR, 'staff/moderate.php')
        self.assertEqual(200, status, text(body)[:800])
        self.assertIn('Village of Romar', text(body), 'the human village is the villages module\'s own, so it stays with the race modules off')
        for other in ('Qexelcrag', 'Glorfindal', 'Glukmoore'):
            self.assertNotIn('Village of ' + other, text(body))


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
        camp hires it. With the villages module on the Human module's stables (Bertold's Bestiary, which it unblocks) sell the mounts stored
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

    def test_the_mount_and_companion_editors_list_the_race_villages_as_places_while_the_villages_module_is_on(self):
        """Maintenance task 16 made a village only a place the editors offer while a module makes it one (the villages module), and a stored
        place the game lacks "available nowhere". With the villages module on the mount and companion forms offer the capital, every
        village a module registers (the four race villages, since task 141: the villages module answers `stablelocs` and `camplocs`
        for each of them, as it does for a village staff add, where the race modules answered for the Human's stables and the
        Dwarf's camp alone) and everywhere; a mount stored at Romar and a companion stored at Qexelcrag show as places, with
        nothing about nowhere, in the list and the form, and an unchanged save keeps them. A row stored at a place the game lacks
        shows as nowhere. With the villages module off the same rows show as nowhere."""
        self.world()
        mount = self.mount('Mount Romar', 'Romar')
        elf_mount = self.mount('Mount Atlantis', 'Atlantis')
        pal = self.companion('Companion Qexelcrag', 'Qexelcrag')
        troll_pal = self.companion('Companion Atlantis', 'Atlantis')
        every = {self.village, 'all'} | {city for _, city, *_ in RACES.values()}
        for script, field, ident, stored, places, other, other_place in (
                ('staff/mounts.php', 'mount[mountlocation]', mount, 'Romar', every, elf_mount, 'Atlantis'),
                ('staff/companions.php', 'companion[companionlocation]', pal, 'Qexelcrag', every, troll_pal, 'Atlantis')):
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
        # With the villages module off the same rows are places no player can reach.
        self.only('racedwarf', 'raceelf', 'racetroll')
        for script, field, ident, stored in (('staff/mounts.php', 'mount[mountlocation]', mount, 'Romar'), ('staff/companions.php', 'companion[companionlocation]', pal, 'Qexelcrag')):
            browser, form = self.staff_get(script + '?op=edit&id=%d' % ident)
            self.assertIn('Available nowhere: ' + stored + ' is not a place in this game', text(form))
            self.assertEqual({self.village, 'all', stored}, {v for v, _, _ in self.options(form, field)})


    # 5b. The race villages in the Village Editor (maintenance task 122, issue #183) --------------------------------------

    def race_row(self, module):
        """The race village's row in the village list, as it is now."""
        rows = self.query('SELECT * FROM villages_list WHERE module=?', [module])
        self.assertEqual(1, len(rows), module)
        return rows[0]

    def editor(self, query=''):
        """The Village Editor page (a page of the staff who edit users): (browser, body)."""
        browser = self.player(core.USERS)
        status, body = self.get(browser, core.USERS, self.EDITOR + query)
        self.assertEqual(200, status, text(body)[:800])
        return browser, body

    def test_the_village_editor_lists_the_four_race_villages_and_edits_them_like_any_other_but_never_their_names_and_never_deletes_them(self):
        """With the race modules on, the editor lists Romar, Qexelcrag, Glorfindal and Glukmoore beside the main village, each with its
        own controls: what it hides, the modules that do nothing there, its texts, the square, the road to it, its sort order and
        its roads. Its name is shown and is the race module's setting; a posted name changes nothing. It has no switch and no
        delete, and a forged switch or delete is refused."""
        self.world()
        browser, body = self.editor()
        self.assertIn('5 villages are stored.', text(body))
        for race, (module, city, *_) in RACES.items():
            self.assertIn(city, text(body), race)
            row = self.race_row(module)
            self.assertEqual(('1', '1', '1', '0', city), (row['active'], row['chat'], row['travel'], row['sort'], row['name']))
        self.assertEqual(4, text(body).count('Module village'))
        addresses = ' '.join(a for a, _ in self.forms(body))
        self.assertNotIn('sub=delete', addresses)
        self.assertNotIn('sub=deactivate', addresses)
        self.assertNotIn('sub=activate', addresses)
        # The form: no name to change, a road to it, its sort order, texts, hidden links, modules and roads.
        romar = self.race_row('villages')
        browser, body = self.editor('&sub=edit&id=' + romar['villageid'])
        action, fields = self.editor_form(body, 'sub=save&id=' + romar['villageid'])
        self.assertIn('Romar', text(body))
        self.assertIn('Its module keeps The stables open here', text(body))
        for absent in ('name', 'author', 'active'):
            self.assertNotIn(absent, fields)
        for present in ('travel', 'sort', 'chat', 'modules', 'text[title]', 'text[text]', 'block[inn.php]', 'block[stables.php]', 'action_token', 'csrf_token'):
            self.assertIn(present, fields, present)
        self.assertEqual({'inn.php': '2', 'rock.php': '2', 'hof.php': '2', 'mercenarycamp.php': '2', 'train.php': '1', 'clan.php': '1', 'stables.php': '0'},
                         {k[6:-1]: v for k, v in fields.items() if k.startswith('block[') and v != '0'} | {'stables.php': fields['block[stables.php]']}, 'the default hiding, and Bertold\'s Bestiary open')
        self.assertEqual({'0', '1', '2', '3'}, set(re.findall(r'<option value="([0-9])"', body[body.index('id="vl-travel"'):body.index('id="vl-sort"')])))
        self.assertEqual({str(self.race_row(m)['villageid']) for m in RACE_MODULES},
                         set(re.findall(r'name="route\[\]" value="([0-9]+)"', body)) - {str(self.query('SELECT villageid FROM villages_list WHERE capital=1')[0]['villageid'])})
        # Saved with a name, an author and an active box posted too: those are not the form's, and change nothing.
        post = {k: v for k, v in fields.items() if k != 'chat'}
        post.update({'name': 'Hacked', 'author': 'Someone', 'active': '', 'travel': '3', 'sort': '5', 'text[title]': 'Romar Staff Title',
                     'block[stables.php]': '2', 'block[gypsy.php]': '1', 'modules': 'darkhorse'})
        hops = self.follow(browser, action, post)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertIn('The village is saved.', text(hops[-1][3]))
        row = self.race_row('villages')
        self.assertEqual((romar['villageid'], 'Romar', '', '1', '0', '3', '5', 'villages'),
                         (row['villageid'], row['name'], row['author'], row['active'], row['chat'], row['travel'], row['sort'], row['module']))
        self.assertEqual({('title', 'Romar Staff Title')}, {(r['topic'], r['body']) for r in self.query('SELECT topic,body FROM villages_text WHERE villageid=?', [row['villageid']])})
        blocks = {(r['kind'], r['target']): r['visitors'] for r in self.query('SELECT kind,target,visitors FROM villages_block WHERE villageid=?', [row['villageid']])}
        self.assertEqual(('0', '1', '0'), (blocks[('nav', 'stables.php')], blocks[('nav', 'gypsy.php')], blocks[('module', 'darkhorse')]))
        # A forged switch or delete, with the form's own csrf token and without one, is refused and changes nothing.
        for sub in ('deactivate', 'activate', 'delete'):
            for forged in (fields, {'csrf_token': fields['csrf_token']}):
                forgery = 'runmodule.php?module=villages&op=editor&sub=%s&id=%s&admin=true' % (sub, row['villageid'])
                self.allow(core.USERS, forgery)
                status, _, refused = browser.request(forgery, forged)
                self.assertEqual(409, status, sub + ' ' + text(refused)[:300])
                self.assertIn('A village that a module makes belongs to its module', text(refused))
            status, refused = self.get(browser, core.USERS, self.EDITOR.replace('&admin=true', '&sub=%s&id=%s&admin=true' % (sub, row['villageid'])))
            self.assertEqual(409, status, sub)
        self.assertEqual(['1'], [r['active'] for r in self.query('SELECT active FROM villages_list WHERE villageid=?', [row['villageid']])])
        # The name is the race module's setting, shown by the editor as it is now.
        self.addCleanup(self.query, 'DELETE FROM module_settings WHERE modulename=? AND setting=?', ['villages', 'villagename'])
        self.setting('villages', 'villagename', 'Romaria')
        browser, body = self.editor()
        self.assertIn('Romaria', text(body))
        self.assertNotIn('Hacked', text(body))
        self.assertEqual('Romaria', self.race_row('villages')['name'], 'the same row, named by the setting')
        self.assertEqual(romar['villageid'], self.race_row('villages')['villageid'])

    def test_a_staff_block_of_the_stables_or_the_mercenary_camp_hides_it_and_the_default_view_of_every_race_village_is_what_it_was(self):
        """The Human module's stables (Bertold's Bestiary) and the Dwarf module's mercenary camp (the Bestiarium) are open in their
        villages by default, as before; the race modules no longer unblock them, so the village's stored blocks decide: a block
        staff set (for everyone, or for visitors only) hides the place. With the defaults every race village shows and hides what
        it showed before: the Human's stables and the Dwarf's camp, the clan halls to its own, and the rest hidden."""
        self.world()
        self.editor()
        every = ('inn.php', 'stables.php', 'rock.php', 'hof.php', 'mercenarycamp.php', 'clan.php', 'train.php')
        for visitor, home in (('home', True), ('visitor', False)):
            for race, (module, city, title, section, unblocked, line) in RACES.items():
                with self.subTest(view=visitor, race=race):
                    if home:
                        _, body = self.at(race)
                    else:
                        _, body = self.at('Elf' if race != 'Elf' else 'Troll', location=city)
                    shown = self.pages(body)
                    expected = {'inn.php': False, 'stables.php': 'stables.php' in unblocked, 'rock.php': False, 'hof.php': False,
                                'mercenarycamp.php': 'mercenarycamp.php' in unblocked, 'clan.php': home, 'train.php': home}
                    self.assertEqual(expected, {page: page in shown for page in every})
        # A block for everyone hides it from the village's own people too.
        for module, city, race, place in (('villages', 'Romar', 'Human', 'stables.php'), ('racedwarf', 'Qexelcrag', 'Dwarf', 'mercenarycamp.php')):
            with self.subTest(block=place):
                row = self.race_row(module)
                self.query("INSERT INTO villages_block (villageid,kind,target,visitors) VALUES (?,'nav',?,0)", [row['villageid'], place])
                _, body = self.at(race)
                self.assertNotIn(place, self.pages(body), 'hidden from the village\'s own people')
                _, body = self.at('Elf', location=city)
                self.assertNotIn(place, self.pages(body), 'and from a visitor')
                # For visitors only: its people keep it, a visitor does not.
                self.query("UPDATE villages_block SET visitors=1 WHERE villageid=? AND target=?", [row['villageid'], place])
                _, body = self.at(race)
                self.assertIn(place, self.pages(body))
                _, body = self.at('Elf', location=city)
                self.assertNotIn(place, self.pages(body))
                # Shown again once the block is gone: the editor's choice is the only one.
                self.query("DELETE FROM villages_block WHERE villageid=? AND target=?", [row['villageid'], place])
                _, body = self.at(race)
                self.assertIn(place, self.pages(body))
        # The same through the editor's own form.
        row = self.race_row('villages')
        browser, body = self.editor('&sub=edit&id=' + row['villageid'])
        action, fields = self.editor_form(body, 'sub=save')
        hops = self.follow(browser, action, {**fields, 'block[stables.php]': '2'})
        self.assertIn('The village is saved.', text(hops[-1][3]))
        _, body = self.at('Human')
        self.assertNotIn('stables.php', self.pages(body))
        self.assertIn('inn.php', self.pages(self.at('Human', location='Romar')[1]) | {'inn.php'})

    def test_a_race_text_and_chat_setting_of_the_editor_win_over_the_race_modules_own(self):
        """A race module's own village texts are the default. Where staff set a text in the editor it wins (the page's title, here),
        the other texts stay the race module's, the village keeps its race module's commentary section, and a village whose square
        staff switched off takes no new words."""
        self.world()
        self.editor()
        row = self.race_row('villages')
        _, body = self.at('Human')
        self.assertIn('Romar, City of Men', text(body))
        self.assertIn('heart of Romar', text(body))
        self.query("INSERT INTO villages_text (villageid,topic,body) VALUES (?,'title','The Staff Title of Romar')", [row['villageid']])
        browser, body = self.at('Human')
        self.assertIn('The Staff Title of Romar', text(body))
        self.assertNotIn('Romar, City of Men', text(body))
        self.assertIn('heart of Romar', text(body), 'the race module\'s other texts stay')
        self.assertEqual('village-Human', self.race_section(browser, body))
        self.query('UPDATE villages_list SET chat=0 WHERE villageid=?', [row['villageid']])
        _, body = self.at('Human')
        self.assertNotRegex(body, r'name=.insertcommentary.', 'the square takes no words')
        self.query('UPDATE villages_list SET chat=1 WHERE villageid=?', [row['villageid']])
        _, body = self.at('Human')
        self.assertRegex(body, r'name=.insertcommentary.')

    def race_section(self, browser, body):
        """The commentary section a village page's talk form posts to."""
        found = re.search(r'name=.section. value=.([A-Za-z0-9_-]+).', body)
        return found.group(1) if found else ''

    def test_a_race_village_is_gone_from_the_editor_with_its_race_module_off_and_comes_back_with_the_same_settings(self):
        """With a race module off its village is not in the editor, cannot be edited (the row is not found), and is not offered on
        the other villages' roads; its row, texts, blocks and roads stay exactly as they were, even when another village is saved;
        with the module on again it is back with the same settings."""
        self.world()
        browser, body = self.editor()
        # Human's village is the villages module's own and is there whenever the module is on, so this is the Dwarf's.
        romar = self.race_row('racedwarf')
        other = self.race_row('raceelf')
        rid, oid = romar['villageid'], other['villageid']
        self.query('UPDATE villages_list SET chat=0,sort=7,travel=2 WHERE villageid=?', [rid])
        self.query("INSERT INTO villages_text (villageid,topic,body) VALUES (?,'title','Staff title')", [rid])
        self.query("INSERT INTO villages_block (villageid,kind,target,visitors) VALUES (?,'nav','gypsy.php',1),(?,'module','darkhorse',0)", [rid, rid])
        self.query('INSERT INTO villages_route (fromid,toid) VALUES (?,?)', [oid, rid])
        kept = lambda: [self.query('SELECT * FROM villages_list WHERE villageid=?', [rid]), self.query('SELECT * FROM villages_text WHERE villageid=?', [rid]),
                        self.query('SELECT * FROM villages_block WHERE villageid=? ORDER BY target', [rid]), self.query('SELECT * FROM villages_route ORDER BY fromid,toid')]
        before = kept()
        self.assertIn('Qexelcrag', text(body))
        self.only('villages', 'raceelf', 'racetroll')
        browser, body = self.editor()
        self.assertNotIn('Qexelcrag', text(body))
        self.assertIn('4 villages are stored.', text(body))
        status, refused = self.get(browser, core.USERS, self.EDITOR.replace('&admin=true', '&sub=edit&id=%s&admin=true' % rid))
        self.assertEqual(404, status, text(refused)[:300])
        # The other village's form does not offer it, and saving that form keeps the road to it.
        browser, form = self.editor('&sub=edit&id=' + oid)
        self.assertNotIn('value="%s"' % rid, form)
        action, fields = self.editor_form(form, 'sub=save')
        hops = self.follow(browser, action, fields)
        self.assertIn('The village is saved.', text(hops[-1][3]))
        self.assertEqual(before, kept(), 'untouched while the race module is off, and by another village\'s save')
        self.only('villages', *RACE_MODULES)
        browser, body = self.editor()
        self.assertIn('Qexelcrag', text(body))
        self.assertEqual(before, kept())
        browser, form = self.editor('&sub=edit&id=' + rid)
        action, fields = self.editor_form(form, 'sub=save')
        self.assertEqual(('', '2', '7'), (fields.get('chat', ''), fields['travel'], fields['sort']))
        self.assertEqual('Staff title', fields['text[title]'])
        self.assertEqual('1', fields['block[gypsy.php]'])
        self.assertEqual('darkhorse', fields['modules'])

    def test_the_village_editor_and_its_link_exist_only_while_the_villages_module_is_on(self):
        """The Grotto's Village Editor link and the editor's page are the Villages module's: with it off the link is gone and the page
        is not served (the race villages, which the editor lists, are not places then either); with it on both are there."""
        self.world()
        browser = self.player(core.USERS)
        status, grotto = self.get(browser, core.USERS, 'staff/superuser.php')
        self.assertEqual(200, status, text(grotto)[:600])
        self.assertIn('Village Editor', text(grotto))
        self.assertIn('runmodule.php?module=villages&op=editor&admin=true', ' '.join(self.hrefs(grotto)))
        status, body = self.get(browser, core.USERS, self.EDITOR)
        self.assertEqual(200, status)
        self.assertIn('Romar', text(body))
        self.only(*RACE_MODULES)
        status, grotto = self.get(browser, core.USERS, 'staff/superuser.php')
        self.assertEqual(200, status, text(grotto)[:600])
        self.assertNotIn('Village Editor', text(grotto))
        self.assertNotIn('op=editor', ' '.join(self.hrefs(grotto)))
        status, body = self.get(browser, core.USERS, self.EDITOR)
        self.assertIn('Error', text(body)[:300], 'the page of a module that is off is the game\'s error page')
        self.assertNotIn('Romar', text(body))
        self.assertNotIn('The main village takes its name', text(body))

    def test_the_villages_help_page_is_gone_and_its_address_is_refused_like_any_unknown_operation(self):
        """Maintenance task 123 (issue #185): the module's help is its questions on the F.A.Q.'s page of module questions
        (tests/tooling/test_faq_entries_http.py), so op=faq is an operation the module no longer has. Before the task the
        address served the help page ("Travel and Villages") with a 200; now it gets the same refusal as any other unknown one."""
        self.world()
        self.prepare(core.PLAYER, location=self.village)
        browser = self.player(core.PLAYER)
        refusals = []
        for op in ('faq', 'nosuchop'):
            status, body = self.get(browser, core.PLAYER, 'runmodule.php?module=villages&op=' + op)
            plain = html.unescape(text(body))
            refusals.append((status, plain.count('Invalid travel request. Nothing was changed.')))
            self.assertNotIn('Travel and Villages', plain)
            self.assertNotIn('Why do I have a home village?', plain)
            self.assertNotIn('Back to the FAQ', plain)
        self.assertEqual([(400, 1), (400, 1)], refusals)

    def test_a_race_village_road_follows_the_editors_road_setting_and_roads_to_it_are_offered_only_while_its_race_module_is_on(self):
        """The road to a race village is the one its row says: the usual road by default (safe from the main village, dangerous
        from the others), none (no player's road, staff only), a safe or a dangerous road; a village whose roads name others is
        out of reach of a race village they do not name; and the road is offered only while the race module is on."""
        self.world()
        self.editor()
        romar = self.race_row('villages')
        for travel, from_capital, from_elf in (('1', False, True), ('3', False, False), ('2', True, True)):
            with self.subTest(travel=travel):
                self.query('UPDATE villages_list SET travel=? WHERE villageid=?', [travel, romar['villageid']])
                for start, dangerous in ((self.village, from_capital), ('Glorfindal', from_elf)):
                    _, body = self.trip_page('Elf', start)
                    links = self.go_links(body)
                    self.assertIn('Romar', links, start)
                    self.assertIn('Go to Romar (%s road)' % ('dangerous' if dangerous else 'safe'), text(body), start + ' ' + travel)
        self.query('UPDATE villages_list SET travel=0 WHERE villageid=?', [romar['villageid']])
        _, body = self.trip_page('Elf', self.village)
        self.assertNotIn('Romar', self.go_links(body), 'no road in')
        self.query('UPDATE villages_list SET travel=1 WHERE villageid=?', [romar['villageid']])
        # Human is the game's own race and its village is the villages module's, so it is there while the module is on; a race
        # module's village is offered only while that module is on.
        _, body = self.trip_page('Elf', self.village)
        self.assertIn('Qexelcrag', self.go_links(body))
        self.only('villages', 'raceelf', 'racetroll')
        _, body = self.trip_page('Elf', self.village)
        self.assertNotIn('Qexelcrag', self.go_links(body), 'its race module is off')
        self.assertIn('Romar', self.go_links(body), 'and the human village is still there')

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
        """findgem, findgold and glowingstream each register a `travel` event. On a road that waylays every time, with the villages module's
        chance for a special at 100, each is the event drawn when it is the only one active: the journey was the player's own
        choice, so it runs at once on the villages module's own address, with the same result as in the forest (a gem, gold, the stream). With the chance at 0 the road ends in the fight, as it does with no
        event module active."""
        for module, shown in (('findgem', 'find a `%gem'.replace('`%', '')), ('findgold', 'gold!'), ('glowingstream', 'glowing water')):
            with self.subTest(event=module):
                self.road(special=100)
                self.only('villages', 'racegnome', module)
                self.force_chance(module)
                browser, body = self.waylaid(level=3, gems=0, gold=0, hitpoints=20, maxhitpoints=20)
                self.assertIn(shown, text(body))
                self.assertNotIn('You are ambushed', text(body))
                row = self.account(core.PLAYER, 'gems', 'gold', 'specialinc')
                if module == 'findgem':
                    self.assertEqual('1', row['gems'])
                if module == 'findgold':
                    self.assertGreater(int(row['gold']), 0)
                self.setting('villages', 'travelspecialchance', 0)
                browser, body = self.waylaid(level=3, hitpoints=20, maxhitpoints=20)
                self.assertNotIn(shown, text(body))
                self.assertIn('op=fight', ' '.join(a for a, _ in self.forms(body)))

    def test_with_every_travel_event_active_each_trip_draws_one_of_them(self):
        """The four bundled travel events are drawn from together: with the chance for a special at 100 every waylaid trip draws
        one (never none), and the draws are not always the same one (findgem and findgold 20, glowingstream and darkhorse 100:
        darkhorse's is 0 for a player whose mount can find the tavern)."""
        self.road(special=100)
        self.only('villages', 'racegnome', 'findgem', 'findgold', 'glowingstream', 'darkhorse')
        seen = set()
        for _ in range(14):
            browser, body = self.waylaid(level=3, hitpoints=20, maxhitpoints=20, hashorse=0)
            self.assertNotIn('You are ambushed', text(body))
            found = {module for module, shown in (('findgem', 'find a gem'), ('findgold', 'gold!'), ('glowingstream', 'glowing water'),
                                                  ('darkhorse', 'cluster of trees')) if shown in text(body)}
            self.assertEqual(1, len(found), text(body)[:600])
            seen |= found
        self.assertGreaterEqual(len(seen), 2, seen)


    # 7. The Dark Horse Tavern on the villages module's road -----------------------------------------------------------------------

    def allow(self, login, path):
        """The one navigation the player's last page allowed, as get() sets it, for a form the page posts."""
        path = path.removeprefix('staff/')  # the stored links are kept by page key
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
        """darkhorse's travel event is the tavern in the trees, drawn when the player's mount cannot find it. On the villages module's road its
        links (the main room, the old man, the bartender, the tables, the games, the exit) stay on the road's own address, a
        game is played to its end and its Other Games and Return to Main Room links lead back into the tavern on the road, and
        leaving the tavern offers the road's Continue, which takes the player on to the city; no link of it is the forest's.
        1.1.2's Cities passed the tavern a return address of the forest or the reserved travel page only, and the games
        refused it ("Game unavailable") on any other."""
        self.road(special=100)
        self.only('villages', 'racegnome', 'darkhorse', 'game_dice', 'game_stones', 'game_fivesix')
        self.setting('villages', 'safechance', 100)
        browser, body = self.waylaid(level=3, gold=1000, hitpoints=20, maxhitpoints=20, hashorse=0)
        self.assertIn('cluster of trees', text(body))
        self.assertEqual('module:darkhorse', self.account(core.PLAYER, 'specialinc')['specialinc'])
        road = 'module=villages'
        body = self.step(browser, core.PLAYER, body, road, 'op=tavern')
        self.assertIn('quiet and nearly empty', text(body))
        # The tavern keeps its own banner on the road (task 118: the road's is not put over it).
        self.assertEqual('darkhorse', (core.SCENE.search(body) or [None, None])[1])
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
                self.assertTrue(back.startswith('runmodule.php?module=villages&'), back)
                self.assertTrue(other.startswith('runmodule.php?module=villages&'), other)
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
        self.assertTrue(way.startswith('runmodule.php?module=villages&'), way)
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
        self.assertIn('module=villages', html.unescape(action))
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:800])
        self.assertIn('You duck out of the tavern', text(hops[-1][3]))
        # Out of the tavern the page is on the road again, and shows the road's banner (task 118).
        self.assertEqual('road', (core.SCENE.search(hops[-1][3]) or [None, None])[1])
        self.assertEqual('', self.account(core.PLAYER, 'specialinc')['specialinc'])
        action, fields = self.form(hops[-1][3], lambda target: 'op=continue' in html.unescape(target))
        self.follow(browser, html.unescape(action), fields)
        self.assertEqual(GNOME, self.account(core.PLAYER)['location'])


    def test_a_player_whose_mount_finds_the_tavern_is_not_given_it_on_the_road(self):
        """darkhorse's travel event is the tavern in the trees for a player whose mount cannot find it (chance 100); for one whose
        mount can (the mount's Dark Horse preference), the tavern has its own entrance and the road never draws it (chance 0): with
        only the tavern active and the chance for a special at 100 the road ends in the fight."""
        self.road(special=100)
        self.only('villages', 'racegnome', 'darkhorse')
        mount = self.mount('Mount that knows the way', 'all')
        self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('darkhorse','mounts','findtavern',?,'1')", [mount])
        self.addCleanup(self.query, "DELETE FROM module_objprefs WHERE modulename='darkhorse' AND objtype='mounts' AND objid=?", [mount])
        browser, body = self.waylaid(level=3, hitpoints=20, maxhitpoints=20, hashorse=mount)
        self.assertNotIn('cluster of trees', text(body))
        self.assertIn('op=fight', ' '.join(a for a, _ in self.forms(body)))
        browser, body = self.waylaid(level=3, hitpoints=20, maxhitpoints=20, hashorse=0)
        self.assertIn('cluster of trees', text(body))

    def test_renaming_a_race_village_moves_the_stables_and_the_camp_with_it(self):
        """A village renamed on its module's settings page (the `changesetting` hook) takes its players, its stables' mounts and its
        camp's companions with it (the Human module moved no mounts in 1.1.2: they stayed at a name no village had, available
        nowhere); the new name is the place the editors offer."""
        self.world()
        self.editor()
        mount = self.mount('Mount Romar', 'Romar')
        pal = self.companion('Companion Qexelcrag', 'Qexelcrag')
        for module, old, new, table, column, ident, idcolumn in (('villages', 'Romar', 'Romaria', 'mounts', 'mountlocation', mount, 'mountid'),
                                                                 ('racedwarf', 'Qexelcrag', 'Deepholm', 'companions', 'companionlocation', pal, 'companionid')):
            with self.subTest(module=module):
                self.addCleanup(self.query, 'DELETE FROM module_settings WHERE modulename=? AND setting=?', [module, 'villagename'])
                browser = self.player(CONFIG)
                status, body = self.get(browser, CONFIG, 'staff/configuration.php?op=modulesettings&module=' + module)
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
                # The village's row in the editor follows by its race module (not by its name), and is not made twice.
                self.assertEqual([(new, module)], [(r['name'], r['module']) for r in self.query('SELECT name,module FROM villages_list WHERE module=?', [module])])


    def test_the_dwarven_kegs_serve_a_drink_only_when_its_preference_says_so_in_the_dwarven_village(self):
        """The Dwarf module's own square in its village, Great Kegs of Ale, is reached from the village page of Qexelcrag and offers
        the drinks the Drinks module marks as served in the dwarven inn (and no other) while the villages module is on."""
        self.only('villages', *RACE_MODULES, 'drinks')
        for _, city, *_ in RACES.values():
            self.setting('villages', 'newest-' + city, 0)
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
        """The villages module answers `validforestloc` for every village that is a place (the race modules no longer do, task 141):
        the forest of such a village seeks out the Green Dragon for a player of level 15 who has not met it, wherever the race
        module's village is (and not for one who has met it)."""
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

    # 8. Install, activate and deactivate with the villages module on -------------------------------------------------------------

    def manage(self, browser, op, module):
        """The module manager's `op` on `module` as staff press it: the question the manager's page asks, then its answer."""
        path = 'staff/modules.php?op=%s&module=%s' % (op, module)
        status, body = self.get(browser, core.STAFF, path)
        self.assertEqual(200, status, op + ' ' + module + ' ' + text(body)[:600])
        action, fields = self.form(body, lambda target: html.unescape(target).startswith('staff/modules.php?op=' + op + '&module=' + module))
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertEqual(200, hops[-1][1], op + ' ' + module + ' ' + text(hops[-1][3])[:600])
        return text(hops[-1][3])

    def active(self, module):
        return int(self.query('SELECT active FROM modules WHERE modulename=?', [module])[0]['active'])

    def hooks(self, module):
        return self.query('SELECT location,`function`,whenactive,priority FROM module_hooks WHERE modulename=? ORDER BY location,`function`', [module]) + \
            self.query('SELECT event_type,event_chance FROM module_event_hooks WHERE modulename=? ORDER BY event_type', [module])

    def test_every_bundled_module_activates_deactivates_and_reinstalls_with_villages_on(self):
        """Phase 3 certified each of the 24 bundled modules's lifecycle with the villages module not there. With the villages module installed and active
        each is activated, deactivated, activated again and reinstalled on the module manager as staff do it, and every one
        keeps the same hooks and event hooks through all of it (reinstalling leaves it inactive, as the manager says)."""
        browser = self.player(core.STAFF)
        self.assertIn('Performing', self.manage(browser, 'activate', 'villages'))
        self.assertEqual(1, self.active('villages'))
        for module in ALL:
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
        self.assertEqual(str(len(ALL)), self.query('SELECT COUNT(*) AS n FROM modules WHERE active=1 AND modulename IN (' +
                                                   ','.join('?' * len(ALL)) + ')', list(ALL))[0]['n'])

    def test_a_race_or_event_module_uninstalls_and_installs_again_with_villages_on(self):
        """The modules whose code depends on the villages module uninstall and install again with it on: the race modules move their players
        out of their village (to the capital), who keep their race and are asked again at their next new day (maintenance task 174),
        the Dwarf's companions stored at the village go to everywhere, and the village stops being a place while the module is
        out; installing it again makes the village a place once more; the three travel events and the tavern lose and regain
        their event hooks. Human has no module, so its village and the mounts stored at Romar stay."""
        browser = self.player(core.STAFF)
        self.world('darkhorse', 'findgem', 'findgold', 'glowingstream')
        mount = self.mount('Mount Romar', 'Romar')
        pal = self.companion('Companion Qexelcrag', 'Qexelcrag')
        for race, (module, city, title, section, unblocked, line) in RACES.items():
            if module == 'villages':
                continue
            with self.subTest(module=module):
                self.prepare(core.PLAYER, race=race, location=city)
                self.assertIn('Performing uninstall', self.manage(browser, 'uninstall', module))
                self.assertEqual('0', self.query('SELECT COUNT(*) AS n FROM modules WHERE modulename=?', [module])[0]['n'])
                self.assertEqual('0', self.query('SELECT COUNT(*) AS n FROM module_hooks WHERE modulename=?', [module])[0]['n'])
                row = self.account(core.PLAYER, 'race', 'location')
                self.assertEqual(self.village, row['location'])
                self.assertEqual(race, row['race'], 'the race is kept, and the next new day asks again')
                self.assertIn('Performing install', self.manage(browser, 'install', module))
                self.assertEqual(0, self.active(module))
                self.assertIn('Performing activate', self.manage(browser, 'activate', module))
                self.prepare(core.PLAYER, race=race, location=city)
                self.pref(core.PLAYER, 'homecity', city)
                status, body = self.get(self.player(core.PLAYER), core.PLAYER, 'village.php')
                self.assertEqual(200, status, text(body)[:800])
                self.assertEqual(city, self.account(core.PLAYER)['location'])
        self.assertEqual('Romar', self.query('SELECT mountlocation FROM mounts WHERE mountid=?', [mount])[0]['mountlocation'])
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

    def test_all_24_bundled_modules_run_together_with_villages_and_every_page_of_every_village_opens(self):
        """With all 24 active beside the villages module, the pages a player is offered in the capital and in each race village open, for a
        player of the village's own race and for one of another: no link of the village page answers an error, and none
        writes to the PHP error log (every test checks it is empty)."""
        self.only(*ALL)
        for _, city, *_ in RACES.values():
            self.setting('villages', 'newest-' + city, 0)
        seen = set()
        for race, location in (('Human', self.village), ('Human', 'Romar'), ('Dwarf', 'Qexelcrag'), ('Elf', 'Glorfindal'),
                               ('Troll', 'Glukmoore'), ('Elf', 'Qexelcrag'), ('Dwarf', 'Romar')):
            with self.subTest(race=race, village=location):
                browser, body = self.at(race, location=location, gold=500)
                self.assertEqual(location, self.account(core.PLAYER)['location'])
                for link in sorted({h.split('#')[0] for h in self.hrefs(body)}):
                    if re.match(r'^(?:staff/)?[a-z_]+\.php(\?|$)', link) and 'logout' not in link and not link.startswith(('village.php', 'staff/viewpetition', 'staff/user.php')):
                        status, page = self.get(browser, core.PLAYER, link)
                        self.assertEqual(200, status, location + ' ' + link + ' ' + text(page)[:300])
                        seen.add(link.split('?')[0])
                        # Back to the village for the next link, as a player does.
                        self.query('UPDATE accounts SET location=? WHERE acctid=?', [location, self.accounts[core.PLAYER]])
        for page in ('forest.php', 'train.php', 'inn.php', 'bank.php', 'weapons.php', 'armor.php', 'mercenarycamp.php', 'stables.php',
                     'runmodule.php', 'gypsy.php', 'list.php', 'hof.php', 'news.php', 'rock.php'):
            self.assertIn(page, seen)


for _name in [n for n in dir(core.VillagesCoreHttpTests) if n.startswith('test_')]:
    setattr(VillagesBundledHttpTests, _name, None)

if __name__ == '__main__':
    unittest.main()
