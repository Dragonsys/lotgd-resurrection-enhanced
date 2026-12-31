"""The Dark Horse Tavern walked from the forest special through its games (maintenance task 110, issue #95, the
follow-up after the test-site review; docs/MAINT110-20261217.md).

The player signs in through the home page's form, presses the forest, searches (the forest's chance of a special event is
100 for the class, and the tavern is the one forest event that is on), and plays on through the links and forms the pages
offer, as the tests of test_event_triggers_http.py do, whose class this one builds on (its own tests are not run again here).

1. Every game is played through from the forest special, then left: the old man, the game, a full round, the way back and
   the exit. These held before the follow-up.
2. The scene: every page of the tavern, found in the forest, and of its games shows the tavern's scene when its file exists,
   and the scene the page showed before when it does not; the other forest specials keep the forest's. In task 110's first version the
   tavern in the forest showed the forest's scene on every page: its scene was chosen by module, and the forest special
   runs inside forest.php.
3. A record of a game that cannot be read (damaged, another account's, or from an earlier version of the game) is refused
   everywhere, by design (fail closed): the old man ("Invalid or inactive wager."), the games and the exit ("Resolve the
   current wager first."), each with only "Return to the Main Room", so the player could neither play nor leave. The
   refusals now offer to clear it (the tavern's `op=record`), and an active wager's refusal offers the old man.

Each test takes its own scene file: the real one, if the art has been added, is moved aside for the test and put back
after, and the test makes its own from the fallback's art, as tests/unit/SceneFiles.php does; no image is kept for a test.
"""
import json
import re
import shutil
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_event_triggers_http as base  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Forms  # noqa: E402
from test_event_triggers_http import offered, bare, FOREST_EVENTS, PLAYER, DEVELOPER, PHP_ERROR  # noqa: E402

SCENES = base.ROOT / 'assets' / 'custom' / 'scenes'
ASIDE = '.aside-by-test'
SCENE = re.compile(r'class="rz-scene-img" src="[^"]*?/scenes/([a-z]+)\.(?:webp|png|svg)[^"]*" alt="([^"]*)"')
GAMES = ('game_dice', 'game_stones', 'game_fivesix')


class SceneFile:
    """A scene's file for one test, as tests/unit/SceneFiles.php: the real file moved aside, and a copy of the fallback's art
    put in its place only when the test asks (put()). restore() puts everything back."""

    def __init__(self, name):
        self.real = SCENES / (name + '.webp')
        self.aside = SCENES / (name + '.webp' + ASIDE)
        self.made = False
        if self.aside.exists():
            self.aside.rename(self.real)  # what a crashed run left aside
        if self.real.exists():
            self.real.rename(self.aside)

    def put(self):
        shutil.copyfile(SCENES / 'fallback.webp', self.real)
        self.made = True

    def restore(self):
        if self.made and self.real.exists():
            self.real.unlink()
        if self.aside.exists():
            self.aside.rename(self.real)


class DarkHorseForestHttpTests(base.EventTriggersHttpTests):
    def setUp(self):
        self.scene = SceneFile('darkhorse')
        self.addCleanup(self.scene.restore)
        # The tavern is the one forest event on, and the forest's chance of an event is 100: a search draws it.
        for name in FOREST_EVENTS:
            if name != 'darkhorse':
                self.query('UPDATE modules SET active=0 WHERE modulename=?', [name])
                self.addCleanup(self.query, 'UPDATE modules SET active=1 WHERE modulename=?', [name])
        found = self.query("SELECT value FROM settings WHERE setting='forestchance'")
        self.query("INSERT INTO settings (setting,value) VALUES ('forestchance','100') ON DUPLICATE KEY UPDATE value='100'")
        if found:
            self.addCleanup(self.query, "UPDATE settings SET value=? WHERE setting='forestchance'", [found[0]['value']])
        else:
            self.addCleanup(self.query, "DELETE FROM settings WHERE setting='forestchance'")
        self.addCleanup(self.query, "UPDATE accounts SET badguy='', specialinc='', specialmisc='' WHERE acctid=?", [self.accounts[PLAYER]])

    # The player's path ----------------------------------------------------------------------------------------------

    @staticmethod
    def forms_of(body):
        forms = Forms()
        forms.feed(body)
        return [(action, dict(fields)) for action, fields in forms.forms]

    @staticmethod
    def scene_of(body):
        """(scene name, alt text) of the page's banner, or None."""
        found = SCENE.search(body)
        return (found.group(1), found.group(2)) if found else None

    def link(self, body, query):
        links = [href for href in offered(body) if bare(href) == query]
        self.assertTrue(links, f'no link to {query} on the page: ' + text(body)[:500] + ' ' + ' '.join(offered(body)))
        return links[0]

    def view(self, browser, href, status=200):
        """Presses a link: the page's body, with the status, an empty error log and no PHP message asserted."""
        path, got, body, errors = self.press(browser, href)
        self.assertEqual((status, []), (got, errors), href + ': ' + text(body)[:500])
        self.assertNotRegex(body, PHP_ERROR)
        return body

    def go_to(self, browser, body, query, status=200):
        return self.view(browser, self.link(body, query), status)

    def game_link(self, body, module):
        links = [href for href in offered(body) if f'module={module}' in href and href.startswith('runmodule.php')]
        self.assertTrue(links, f'no link to {module}: ' + text(body)[:500])
        return links[0]

    def post(self, browser, body, target, status=200, **fields):
        """Submits the page's form that posts to `target`, with `fields` added: the body."""
        forms = [data for found, data in self.forms_of(body) if found == target]
        self.assertTrue(forms, f'no form to {target} on the page: ' + text(body)[:500])
        path, got, page, errors = self.press(browser, target, {**forms[0], **fields}, 'POST')
        self.assertEqual((status, []), (got, errors), target + ': ' + text(page)[:500])
        self.assertNotRegex(page, PHP_ERROR)
        return page

    def allow(self, login, href):
        """The page's kept navigation holds `href`, as a page that offered it left it."""
        value = 'a:1:{s:' + str(len(href)) + ':"' + href + '";b:1;}'
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', [value, self.accounts[login]])

    def arrive(self, login=PLAYER, gold=1000):
        """The player signs in, presses Forest and Look for Something to Kill and its button: the tavern in the trees."""
        acctid = self.accounts[login]
        self.query("UPDATE accounts SET gold=?, turns=10, hashorse=0, badguy='', specialinc='', specialmisc='' WHERE acctid=?", [gold, acctid])
        browser, path, body = self.sign_in(login)
        path, forest = self.go(browser, body, 'forest.php')
        confirm = self.go_to(browser, forest, 'forest.php?op=search')
        body = self.post(browser, confirm, 'forest.php?op=search')
        self.assertIn('A cluster of trees nearby looks familiar', text(body))
        self.assertEqual('module:darkhorse', self.pending(login))
        return browser, forest, body

    def state(self, login=PLAYER):
        raw = self.query('SELECT specialmisc FROM accounts WHERE acctid=?', [self.accounts[login]])[0]['specialmisc']
        return json.loads(raw) if raw.startswith('{') else {'raw': raw}

    def gold(self, login=PLAYER):
        return int(self.query('SELECT gold FROM accounts WHERE acctid=?', [self.accounts[login]])[0]['gold'])

    def play_round(self, browser, body, game):
        """A game played to its end from its page: the page after its last step."""
        action = 'runmodule.php?module=' + game
        if game == 'game_dice':
            body = self.post(browser, body, action, action='bet', bet='10')
            self.assertEqual('play', self.state()['stage'])
            body = self.post(browser, body, action, action='keep')
            self.assertIn('Result:', text(body))
        elif game == 'game_stones':
            body = self.post(browser, body, action, action='choose', side='likepair')
            self.assertEqual('choose', self.state()['stage'])
            body = self.post(browser, body, action, action='bet', bet='10')
            for _ in range(30):
                if self.state()['stage'] == 'complete':
                    break
                step = re.search(r'name="action" value="(draw|settle)"', body)
                self.assertIsNotNone(step, text(body)[:500])
                body = self.post(browser, body, action, action=step.group(1))
        else:
            body = self.post(browser, body, action, action='roll')
            self.assertIn('Your dice:', text(body))
        self.assertEqual(('complete', False, True), (self.state()['stage'], self.state()['active'], self.state()['settled']))
        return body

    def tavern_exit(self, browser, tavern):
        """The exit, as the page offers it: a form, then the forest."""
        body = self.post(browser, tavern, 'forest.php?op=leave')
        self.assertIn('You duck out of the tavern', text(body))
        self.assertEqual('', self.pending(PLAYER))
        return body

    # 1. Every game, played through and left --------------------------------------------------------------------------

    def test_each_game_is_played_through_from_the_forest_special_and_the_tavern_left(self):
        """From the forest special: the main room, the old man, each game to the end of a round (a wager settled), Other Games and
        the Main Room back, and the exit. No page is refused, and the tavern's record ends settled, never active."""
        for game in GAMES:
            with self.subTest(game=game):
                browser, forest, body = self.arrive()
                tavern = self.go_to(browser, body, 'forest.php?op=tavern')
                self.assertIn('quiet and nearly empty', text(tavern))
                old_man = self.go_to(browser, tavern, 'forest.php?op=oldman')
                self.assertIn('Play', text(old_man))
                page = self.view(browser, self.game_link(old_man, game))
                self.assertIn('A Game of', text(page))
                page = self.play_round(browser, page, game)
                self.assertNotIn('Nothing was changed', text(page))
                # The record is settled, so the old man has no game to resume, and the others can be played in turn.
                old_man = self.go_to(browser, page, 'forest.php?op=oldman')
                self.assertNotIn('Your game is still active', text(old_man))
                for other in GAMES:
                    self.game_link(old_man, other)
                tavern = self.go_to(browser, old_man, 'forest.php?op=tavern')
                self.assertIn('quiet and nearly empty', text(tavern))
                self.tavern_exit(browser, tavern)

    def test_five_sixes_answers_in_the_old_mans_words_when_the_player_cannot_play(self):
        """Issue #281, found on the test game: a player who has played their fill today, or who cannot pay for a roll, is
        answered on the game's page in 1.1.2's words, with nothing changed. The game had refused both with "Invalid or
        unavailable roll."."""
        acctid = self.accounts[PLAYER]
        def plays(value):
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('game_fivesix','playstoday',?,?) "
                       "ON DUPLICATE KEY UPDATE value=VALUES(value)", [acctid, str(value)])
        self.addCleanup(self.query, "DELETE FROM module_userprefs WHERE modulename='game_fivesix' AND setting='playstoday' AND userid=?", [acctid])
        for played, gold, words in ((10, 1000, "I think you've had enough for today"), (0, 4, 'nothing but moths and dust')):
            with self.subTest(played=played, gold=gold):
                plays(played)
                browser, forest, body = self.arrive(gold=gold)
                tavern = self.go_to(browser, body, 'forest.php?op=tavern')
                old_man = self.go_to(browser, tavern, 'forest.php?op=oldman')
                page = self.view(browser, self.game_link(old_man, 'game_fivesix'))
                before = self.state()
                page = self.post(browser, page, 'runmodule.php?module=game_fivesix', action='roll')
                self.assertIn(words, text(page))
                self.assertNotIn('Invalid or unavailable roll', text(page))
                self.assertEqual((gold, before), (self.gold(), self.state()))
                self.assertEqual(str(played), self.query("SELECT value FROM module_userprefs WHERE modulename='game_fivesix' "
                                                         "AND setting='playstoday' AND userid=?", [acctid])[0]['value'])
                # The game goes on from its page: Other Games and the Main Room are offered.
                self.link(page, 'forest.php?op=oldman')
                self.link(page, 'forest.php?op=tavern')

    def test_a_wager_that_was_interrupted_is_resumed_or_abandoned_and_the_tavern_left(self):
        """A dice wager is placed and the player goes back to the main room and tries the exit: refused, with the old man beside
        the main room as the way (the main room alone led round in a circle, as its exit stays refused until the wager is
        resolved), and there the wager is abandoned (its stake forfeited) and the tavern left. At f921f20 the refusal offered
        only "Return to the Main Room"."""
        browser, forest, body = self.arrive()
        tavern = self.go_to(browser, body, 'forest.php?op=tavern')
        old_man = self.go_to(browser, tavern, 'forest.php?op=oldman')
        page = self.view(browser, self.game_link(old_man, 'game_dice'))
        page = self.post(browser, page, 'runmodule.php?module=game_dice', action='bet', bet='10')
        self.assertEqual((1000 - 10, True), (self.gold(), self.state()['active']))
        tavern = self.go_to(browser, page, 'forest.php?op=tavern')
        refused = self.go_to(browser, tavern, 'forest.php?op=leave', 409)
        self.assertIn('Resolve the current wager first', text(refused))
        self.link(refused, 'forest.php?op=tavern')
        old_man = self.go_to(browser, refused, 'forest.php?op=oldman')
        self.assertIn('Your game is still active', text(old_man))
        self.link(old_man, 'runmodule.php?module=game_dice')
        page = self.post(browser, old_man, 'forest.php?op=oldman', game='game_dice')
        self.assertEqual(('abandoned', False), (self.state()['stage'], self.state()['active']))
        self.assertEqual(1000 - 10, self.gold())
        tavern = self.go_to(browser, page, 'forest.php?op=tavern')
        self.tavern_exit(browser, tavern)

    # 2. The scene --------------------------------------------------------------------------------------------------------

    def walk_every_page(self, browser, forest, body):
        """Every page of the tavern a player can reach from the special, with the page's scene: ([(label, scene)], the exit's
        page). A player's page offers the links of that page only, so each step presses a link of the page before it: the
        arrival, the main room, the tables, the bartender and what he tells, the old man, each game's page and a round of it
        (and a refused request of it), a refusal of the tavern's own, and the exit's confirmation."""
        seen = [('the forest', self.scene_of(forest)), ('the arrival', self.scene_of(body))]
        room = 'forest.php?op=tavern'
        page = self.go_to(browser, body, room)
        seen.append(('the main room', self.scene_of(page)))
        for label, query in (('the tables', 'forest.php?op=tables'), ('the bartender', 'forest.php?op=bartender')):
            page = self.go_to(browser, page, query)
            seen.append((label, self.scene_of(page)))
            if label == 'the bartender':
                page = self.go_to(browser, page, 'forest.php?op=bartender&what=colors')
                seen.append(('the bartender: colors', self.scene_of(page)))
                page = self.go_to(browser, page, room)
                page = self.go_to(browser, page, 'forest.php?op=bartender')
                page = self.go_to(browser, page, 'forest.php?op=bartender&what=enemies')
                seen.append(('the bartender: enemies', self.scene_of(page)))
            page = self.go_to(browser, page, room)
        # A refusal of the tavern's own: a request the bartender does not take.
        self.allow(PLAYER, 'forest.php?op=bartender&what=nothing')
        refused = self.view(browser, 'forest.php?op=bartender&what=nothing', 400)
        seen.append(('a refused tavern request', self.scene_of(refused)))
        page = self.go_to(browser, refused, room)
        page = self.go_to(browser, page, 'forest.php?op=oldman')
        seen.append(('the old man', self.scene_of(page)))
        for game in GAMES:
            page = self.view(browser, self.game_link(page, game))
            seen.append((game, self.scene_of(page)))
            page = self.play_round(browser, page, game)
            seen.append((game + ' after a round', self.scene_of(page)))
            # A request the game refuses, in the game's frame (403: a value on the address).
            self.allow(PLAYER, 'runmodule.php?module=' + game + '&bet=10')
            refused = self.view(browser, 'runmodule.php?module=' + game + '&bet=10', 403)
            seen.append(('a refused game request', self.scene_of(refused)))
            page = self.view(browser, self.link(refused, 'runmodule.php?module=' + game))
            page = self.go_to(browser, page, 'forest.php?op=oldman')
        page = self.go_to(browser, page, room)
        leave = self.go_to(browser, page, 'forest.php?op=leave')
        seen.append(('the exit', self.scene_of(leave)))
        return seen, leave

    def test_every_page_of_the_tavern_in_the_forest_shows_the_taverns_scene(self):
        """With darkhorse.webp there, every page of the forest special and its games shows it, named for the tavern; the plain
        forest keeps the forest's, and after the exit the forest page does as well. In task 110's first version the tavern in the forest (and
        its refusals) showed the forest's scene on every page."""
        self.scene.put()
        browser, forest, body = self.arrive()
        seen, leave = self.walk_every_page(browser, forest, body)
        self.assertEqual('forest', seen[0][1][0], seen[0])
        for label, scene in seen[1:]:
            with self.subTest(page=label):
                self.assertIsNotNone(scene, label)
                self.assertEqual('darkhorse', scene[0], label)
                self.assertEqual('Dark Horse Tavern', scene[1], label)
        # Leaving the tavern, the player is in the forest again.
        out = self.tavern_exit(browser, leave)
        self.assertEqual('forest', self.scene_of(out)[0])

    def test_with_no_file_the_pages_show_the_scene_they_showed_before(self):
        """Without darkhorse.webp: the forest special's pages show the forest's scene (its own page's) and the games' pages the
        fallback's (the module's page, which had none of its own): never a broken image."""
        browser, forest, body = self.arrive()
        seen, leave = self.walk_every_page(browser, forest, body)
        for label, scene in seen:
            with self.subTest(page=label):
                self.assertIsNotNone(scene, label)
                self.assertEqual('fallback' if label.startswith('game_') or label == 'a refused game request' else 'forest', scene[0], label)
                self.assertNotEqual('darkhorse', scene[0])

    def test_the_other_forest_specials_keep_the_forests_scene(self):
        """With the tavern's scene there, a developer's trigger of another special (a gem and gold found: findgold) shows the
        forest's scene, and the tavern's trigger the tavern's."""
        self.scene.put()
        self.query('UPDATE modules SET active=1 WHERE modulename=?', ['findgold'])
        browser, path, body = self.sign_in(DEVELOPER)
        path, forest = self.go(browser, body, 'forest.php')
        kept = self.stored(DEVELOPER)
        triggers = dict(self.place_triggers(forest, 'forest'))
        for name, scene in (('findgold', 'forest'), ('darkhorse', 'darkhorse')):
            with self.subTest(special=name):
                self.reset(DEVELOPER, kept)
                page = self.press_control(browser, triggers[name])
                self.assertStarted(page, name)
                self.assertEqual(scene, self.scene_of(page[2])[0], name)

    # 3. A record that cannot be read -------------------------------------------------------------------------------------

    def bad_records(self):
        acctid = self.accounts[PLAYER]
        envelope = {'version': 1, 'id': '0' * 32, 'owner': acctid, 'game': 'game_dice', 'wager': 10, 'stage': 'play', 'active': True,
                    'result': 'pending', 'settled': False, 'data': '{"roll":3,"tries":1,"opponent":0}'}
        return {
            'a record from the old game': 'a:3:{s:3:"bet";i:10;s:4:"side";s:8:"likepair";s:3:"won";b:0;}',
            'text that is no record': 'bet=10',
            "another account's record": json.dumps({**envelope, 'owner': acctid + 999}),
            'a record that contradicts itself': json.dumps({**envelope, 'stage': 'complete'}),
        }

    def record_of(self):
        return self.query('SELECT specialmisc FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0]['specialmisc']

    def test_a_record_that_cannot_be_read_is_cleared_by_the_player_and_the_tavern_goes_on(self):
        """The old man refuses a record that cannot be read and the refusal offers to clear it beside the main room. The link is
        pressed as the page offers it (with its counter), and the page of the clearing only offers its form (a GET changes
        nothing); its POST needs the form's action token, and with it the record is cleared, with the gold as it was (nothing
        is paid back or taken). The old man then deals, a game is played through and the tavern left. At f921f20 the refusal
        offered only the main room, whose exit refused the same record."""
        for label, record in self.bad_records().items():
            with self.subTest(record=label):
                browser, forest, body = self.arrive()
                tavern = self.go_to(browser, body, 'forest.php?op=tavern')
                self.query('UPDATE accounts SET specialmisc=? WHERE acctid=?', [record, self.accounts[PLAYER]])
                refused = self.go_to(browser, tavern, 'forest.php?op=oldman', 409)
                self.assertIn('cannot read the record of your last game', text(refused))
                self.link(refused, 'forest.php?op=tavern')
                self.assertEqual(record, self.record_of())
                gold = self.gold()
                # The clearing's page, by the link the refusal offers: the form, and nothing changed by looking at it.
                page = self.go_to(browser, refused, 'forest.php?op=record')
                self.assertIn('Shall I tear it up?', text(page))
                self.assertEqual(record, self.record_of())
                # Its POST without the action token, with the session's form token: refused, nothing changed.
                token = [data for found, data in self.forms_of(page) if found == 'forest.php?op=record'][0]
                self.allow(PLAYER, 'forest.php?op=record')
                path, status, refused_post, errors = self.press(browser, 'forest.php?op=record', {'csrf_token': token['csrf_token']}, 'POST')
                self.assertEqual((409, []), (status, errors), text(refused_post)[:400])
                self.assertEqual(record, self.record_of())
                # With the token the page's form carries: cleared, nothing paid or taken.
                self.allow(PLAYER, 'forest.php?op=record')
                page = self.view(browser, 'forest.php?op=record')
                page = self.post(browser, page, 'forest.php?op=record')
                self.assertIn('He tears the scrap in two', text(page))
                self.assertEqual(('', gold), (self.record_of(), self.gold()))
                self.assertEqual('module:darkhorse', self.pending(PLAYER))
                # And the tavern goes on: the old man deals, a game is played through, and the exit works.
                old_man = self.go_to(browser, page, 'forest.php?op=oldman')
                self.assertIn('Play', text(old_man))
                game = self.play_round(browser, self.view(browser, self.game_link(old_man, 'game_dice')), 'game_dice')
                tavern = self.go_to(browser, game, 'forest.php?op=tavern')
                self.tavern_exit(browser, tavern)

    def test_the_games_refuse_a_record_that_cannot_be_read_and_offer_to_clear_it(self):
        """Each game's own page refuses such a record (409), naming the old man's trouble, with the clearing and the main room as
        ways; nothing is changed by the refusal."""
        for label, record in self.bad_records().items():
            with self.subTest(record=label):
                browser, forest, body = self.arrive()
                self.go_to(browser, body, 'forest.php?op=tavern')
                self.query('UPDATE accounts SET specialmisc=? WHERE acctid=?', [record, self.accounts[PLAYER]])
                for game in GAMES:
                    with self.subTest(game=game):
                        self.allow(PLAYER, 'runmodule.php?module=' + game)
                        page = self.view(browser, 'runmodule.php?module=' + game, 409)
                        self.assertIn('cannot read the record of your last game', text(page))
                        self.link(page, 'forest.php?op=record')
                        self.link(page, 'forest.php?op=tavern')
                        self.assertEqual(record, self.record_of())

    def test_a_player_whose_record_cannot_be_read_can_always_leave_the_tavern(self):
        """The exit never refuses a record that cannot be read: it clears it and leaves, in one click from the main room's button,
        by the Exit link and its confirmation, and by Leave this place at the entrance, each landing in the forest with nothing
        pending, the record gone and the gold as it was. Only an active, readable wager is refused, and offers the old man. At
        f921f20 the exit refused such a record as if it were a wager ("Resolve the current wager first"), and the player was
        stuck in the tavern."""
        for label, record in self.bad_records().items():
            for way in ('button', 'link', 'entrance'):
                with self.subTest(record=label, way=way):
                    browser, forest, body = self.arrive()
                    gold = self.gold()
                    self.query('UPDATE accounts SET specialmisc=? WHERE acctid=?', [record, self.accounts[PLAYER]])
                    if way == 'entrance':
                        self.allow(PLAYER, 'forest.php?op=leaveleave')
                        page = self.view(browser, 'forest.php?op=leaveleave')
                        page = self.post(browser, page, 'forest.php?op=leaveleave')
                        self.assertIn('no appeal for you today', text(page))
                    else:
                        tavern = self.go_to(browser, body, 'forest.php?op=tavern')
                        if way == 'link':
                            tavern = self.go_to(browser, tavern, 'forest.php?op=leave')
                        page = self.post(browser, tavern, 'forest.php?op=leave')
                        self.assertIn('You duck out of the tavern', text(page))
                    self.assertNotIn('Nothing was changed', text(page))
                    self.assertEqual(('', '', gold), (self.pending(PLAYER), self.record_of(), self.gold()))
                    self.link(page, 'forest.php?op=search')

    def test_the_clearing_page_leaves_a_record_that_can_be_read_alone(self):
        """A record that can be read is a game, resolved with the old man: the clearing's page, pressed anyway, offers no form and
        changes nothing, for an active wager and for a settled one alike, and points to the old man."""
        browser, forest, body = self.arrive()
        tavern = self.go_to(browser, body, 'forest.php?op=tavern')
        for label in ('no record', 'an active wager', 'a settled wager'):
            with self.subTest(record=label):
                if label == 'an active wager':
                    old_man = self.go_to(browser, tavern, 'forest.php?op=oldman')
                    page = self.view(browser, self.game_link(old_man, 'game_dice'))
                    self.post(browser, page, 'runmodule.php?module=game_dice', action='bet', bet='10')
                elif label == 'a settled wager':
                    settled = {**self.state(), 'stage': 'abandoned', 'active': False, 'result': 'abandoned', 'settled': True}
                    self.query('UPDATE accounts SET specialmisc=? WHERE acctid=?', [json.dumps(settled), self.accounts[PLAYER]])
                before = self.query('SELECT gold,specialmisc FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0]
                self.allow(PLAYER, 'forest.php?op=record')
                page = self.view(browser, 'forest.php?op=record')
                self.assertIn('Nothing wrong with the tally', text(page))
                self.assertEqual([], [found for found, _ in self.forms_of(page) if found == 'forest.php?op=record'])
                self.assertEqual(before, self.query('SELECT gold,specialmisc FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0])
                tavern = self.go_to(browser, page, 'forest.php?op=tavern')


for _name in dir(base.EventTriggersHttpTests):
    if _name.startswith('test_'):
        setattr(DarkHorseForestHttpTests, _name, None)

if __name__ == '__main__':
    unittest.main()
