"""Every irreversible spend is behind a one-time action token (maintenance task 52, issue #31).

A player's spend (gold, gems, favor, bank gold, a mount, donation or dragon points, turns, forest or grave fights, PvP
fights, charm) must happen only on a POST checked with a one-time action token: resurrection_consume_action() refuses a
GET, a missing token or a used one (409), so a double click or a reload never spends twice. The forest events that
spend go through resurrection_run_event() (lib/event_security.php), which does the same for each choice. Task 52's
audit found every spend already protected; this test keeps it so.

It scans every PHP file in the tree (tests/, vendor/ and .git/ aside) for each write that can lower one of those
balances:
- a decrement: `['gold'] -= ...`, `['turns']--`, `--$session['user']['turns']`;
- a decrement through a variable field: `$session['user'][$field] -= ...`;
- any assignment or `+=` to gold, gems, deathpower, goldinbank, hashorse, donationspent or dragonpoints, because a
  computed value can lower them too (`['gold'] = $result['gold']`, `['gems'] += $gemcost` with a negative cost).

Every file with such writes must be listed, with the exact count, in GUARDED (a price: the token scope that guards it and
the file that consumes it, which must still contain that call), in EVENTS (a secured forest event) or in OUTCOMES (not a
price: a game result, a new-day effect, a staff tool or a loading default, with the reason). A file not listed must have
none. So a new spend, or one more in a listed file, fails here until it is guarded and listed by name.
"""
from pathlib import Path
import os
import re
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SKIP_DIRS = {'.git', 'vendor', 'node_modules', 'tests'}

BALANCE = r"(?:gold|gems|deathpower|donationspent|dragonpoints|hashorse|charm|turns|playerfights|gravefights|goldinbank)"
STORED = r"(?:gold|gems|deathpower|donationspent|dragonpoints|hashorse|goldinbank)"
USER = r"\$session\[\s*['\"]user['\"]\s*\]"
PATTERNS = [
    re.compile(r"\[\s*['\"]" + BALANCE + r"['\"]\s*\]\s*(?:-=|--)"),
    re.compile(r"--\s*" + USER + r"\[\s*['\"]" + BALANCE + r"['\"]\s*\]"),
    re.compile(USER + r"\[\s*\$\w+\s*\]\s*-="),
    re.compile(USER + r"\[\s*['\"]" + STORED + r"['\"]\s*\]\s*(?:=(?![=>])|\+=)"),
]


def consume(scope):
    """The call that guards a price, as it is written in the guard file."""
    return 'resurrection_consume_action(' + scope


# file: (writes, [(guard file, its call), ...], what is spent). Every count is exact.
GUARDED = {
    'bank.php': (5, [('bank.php', consume("'bank-transfer'")), ('bank.php', consume("'bank-deposit'")),
                     ('bank.php', consume("$borrowing ? 'bank-borrow' : 'bank-withdraw'"))],
                 'transfer, withdraw and borrow (the deposit is lib/bank_authority.php\'s, below)'),
    'lib/bank_authority.php': (2, [('bank.php', consume("'bank-deposit'")), ('getready.php', consume("'getready'"))],
                               'a deposit: the bank\'s page and the get-ready page share it'),
    'inn.php': (1, [('inn.php', consume("'inn-fleedragon'"))], 'charm lost fleeing the Dragon'),
    'pvp.php': (1, [('pvp.php', consume('$scope'))], 'the PvP fight an attack uses'),
    'stables.php': (7, [('stables.php', consume("'stables-confirmbuy'")), ('stables.php', consume("'stables-confirmsell'")),
                        ('stables.php', consume("'stables-feed'"))], 'buying, swapping, selling and feeding a mount'),
    'lib/clan/applicant_new.php': (2, [('lib/clan/applicant_new.php', consume("'clan-new'"))], 'the clan founding fee'),
    'lib/equipment_authority.php': (2, [('weapons.php', consume('"weapon-buy-$id"')), ('armor.php', consume('"armor-buy-$id"'))],
                                    'a weapon or armor and its trade-in'),
    'lib/forest_encounter.php': (1, [('lib/forest_combat.php', consume("'forest-'.$op"))], 'the turn a forest search uses'),
    'lib/graveyard/case_haunt3.php': (1, [('lib/graveyard/case_haunt3.php', consume("'graveyard-haunt'"))], 'favor for a haunting'),
    'lib/graveyard_combat.php': (3, [('lib/graveyard_combat.php', consume("'graveyard-'.$op"))],
                                 'a grave fight, favor for tormenting, and its reward'),
    'lib/inn/inn_bartender.php': (1, [('lib/inn/inn_bartender.php', consume("'inn-bribe'"))], 'a bribe in gold or gems'),
    'lib/inn/inn_room.php': (1, [('lib/inn/inn_room.php', consume("'inn-room'"))], 'a room, paid in hand or from the bank'),
    'lib/ramius_outcomes.php': (3, [('lib/ramius_resurrection.php', consume("'ramius-resurrection'"))],
                                '100 favor for the resurrection, and the new day it starts'),
    'lib/restore_authority.php': (1, [('lib/graveyard/case_restore.php', consume("'graveyard-restore'"))], 'favor to restore your soul'),
    'lib/service_authority.php': (5, [('healer.php', consume('"healer-buy-$pct"')), ('healer.php', consume("'healer-companion'")),
                                      ('getready.php', consume("'getready'")),
                                      ('mercenarycamp.php', consume('"mercenary-hire-$id"')),
                                      ('mercenarycamp.php', consume("'mercenary-heal'")), ('gypsy.php', consume("'gypsy-pay'"))],
                                  'healing (the healer\'s page and the get-ready page), companions and the seance'),
    'modules/cedrikspotions.php': (1, [('modules/cedrikspotions.php', consume("'cedrik-purchase'"))], "gems for Cedrik's potions"),
    'modules/crazyaudrey.php': (3, [('modules/crazyaudrey.php', consume('"crazyaudrey-village"'))],
                                "Crazy Audrey's game in the village (the forest one is a secured event)"),
    'modules/dag/security.php': (2, [('modules/dag/run.php', consume("'dag-place'")), ('modules/dag/run.php', consume("'dag-collect'"))],
                                'a bounty, and the gold of the bounties won (issue #40: collected at Dag\'s table, not paid at the win)'),
    'modules/contracts/misc_functions.php': (2, [('modules/contracts/run.php', consume("'contracts-collect-' . $kind"))],
                                             'the gold and the gems of a collected daily contract (issue #39, task 115)'),
    'modules/darkhorse.php': (1, [('modules/darkhorse.php', consume("'darkhorse_information'"))], '100 gold for information'),
    'modules/drinks/security.php': (1, [('modules/drinks/run.php', consume("'drinks-buy'"))], 'a drink'),
    'modules/game_dice.php': (2, [('modules/game_dice.php', consume("'game_dice'"))], 'a dice wager and its payout'),
    'modules/game_fivesix.php': (2, [('modules/game_fivesix.php', consume("'game_fivesix'"))], 'a five-six wager and its payout'),
    'modules/game_stones.php': (1, [('modules/game_stones.php', consume("'game_stones'"))], 'a stones wager'),
    'lib/inn/inn_lovers_seth.php': (2, [('lib/inn/inn_flirt.php', consume("'inn-lovers'"))], "charm and turns at Seth's (the inn's since task 168)"),
    'lib/inn/inn_lovers_violet.php': (2, [('lib/inn/inn_flirt.php', consume("'inn-lovers'"))], "charm and turns at Violet's (the inn's since task 168)"),
    'modules/outhouse.php': (4, [('modules/outhouse.php', consume("'outhouse'"))], 'the outhouse and its tip'),
    'lib/inn_bard.php': (6, [('lib/inn/inn_bard.php', consume("'inn-bard'"))], "Seth's songs (the inn's since task 168)"),
    'modules/villages/dohook.php': (1, [('modules/villages/travel.php', consume('villages_travel_scope($city, $su)')), ('modules/villages/travel.php', consume("'villages-' . $act"))],
                                    'the forest fight a journey costs when no free journey is left, and the one a flight from the ambush costs (the master\'s truancy fine is the same hook; issue #173, task 118)'),
    'modules/villages/functions.php': (2, [('modules/villages/home.php', consume('VILLAGES_HOME_SCOPE'))],
                                       'the gold and gems of a change of home that is not free (issue #210, task 147)'),
}

# Secured forest events (resurrection_secured_event()): every choice goes through resurrection_run_event().
EVENTS = {
    'modules/crazyaudrey.php': 'counted in GUARDED (its village game)',
    'modules/fairy.php': (3, 'a gem given to the fairy, its reward, and a turn'),
    'modules/findgold.php': (1, 'gold found'),
    'modules/foilwench.php': (1, 'a gem for the wench'),
    'modules/glowingstream.php': (1, 'a turn drinking from the stream'),
    'modules/goldmine.php': (11, 'turns mining, its finds and losses, and a mount lost in a cave-in'),
}

STAFF = 'a staff tool, not a player spend'
# file: (writes, reason): not a price the player pays.
OUTCOMES = {
    'lib/common.php': (1, 'a default for a missing field while the account loads'),
    'lib/accounts.php': (1, 'the dragon point history put in order at sign-in (the path login.php and create.php share)'),
    'lib/forcednavigation.php': (1, 'the dragon point history put in order before navigation'),
    'lib/stored_state_repair.php': (1, STAFF + ': the user editor stored-state repair'),
    'lib/mount_companion_editor.php': (4, STAFF + ': deleting a mount refunds its riders; the editor sets a mount'),
    'lib/tempstat.php': (1, 'temporary stats taken back off, not a balance'),
    'lib/dragon_combat.php': (1, 'gold lost when the Green Dragon kills you'),
    'lib/dragon_outcomes.php': (5, 'the fresh start after killing the Dragon'),
    'lib/forestoutcomes.php': (2, 'a forest fight\'s reward, and gold lost on death'),
    'lib/pvpsupport.php': (2, 'a PvP fight\'s reward, and gold lost on death'),
    'lib/inn_lovers.php': (1, 'charm lost at the new day by a player married to Seth or Violet (the inn\'s since task 168, issue #281)'),
    'lib/newday_daily_outcomes.php': (2, 'bank interest and a haunting\'s penalty at the new day'),
    'modules/drinks/dohook.php': (1, 'a hangover\'s turn at the new day'),
    'src/Game/CreatureAi.php': (1, 'a creature stealing gold in a fight'),
}


def spend_writes(text):
    """Line numbers of the writes that can lower a balance, skipping comment lines."""
    hits = []
    for number, line in enumerate(text.splitlines(), 1):
        if line.strip().startswith(('//', '*', '#', '/*')):
            continue
        if any(pattern.search(line) for pattern in PATTERNS):
            hits.append(number)
    return hits


def scan(root):
    """{relative path: write count} for every PHP file under root."""
    found = {}
    for folder, dirs, files in os.walk(root):
        dirs[:] = [d for d in dirs if d not in SKIP_DIRS]
        for name in files:
            if name.endswith('.php'):
                path = Path(folder) / name
                count = len(spend_writes(path.read_text(encoding='utf-8', errors='replace')))
                if count:
                    found[path.relative_to(root).as_posix()] = count
    return found


def listed():
    """{relative path: write count} as GUARDED, EVENTS and OUTCOMES list them."""
    counts = {name: entry[0] for name, entry in GUARDED.items()}
    counts.update({name: entry[0] for name, entry in EVENTS.items() if isinstance(entry, tuple)})
    counts.update({name: entry[0] for name, entry in OUTCOMES.items()})
    return counts


class SpendGuardTests(unittest.TestCase):
    def test_every_spend_is_listed_with_its_exact_count(self):
        self.assertEqual(listed(), scan(ROOT))

    def test_every_guard_still_consumes_its_token(self):
        for name, (_, guards, _) in GUARDED.items():
            self.assertTrue(guards, name)
            for guard, call in guards:
                with self.subTest(file=name, guard=guard):
                    self.assertTrue(call in (ROOT / guard).read_text(encoding="utf-8"), f"{guard} no longer calls {call}")

    def test_every_event_is_secured_and_dispatched_through_its_tokens(self):
        security = (ROOT / 'lib/event_security.php').read_text(encoding='utf-8')
        modules = (ROOT / 'lib/modules.php').read_text(encoding='utf-8')
        # Maintenance task 169 (issue #281): the core lists no event. Each module declares its own in `secured_event`.
        self.assertNotRegex(security, r"'(crazyaudrey|fairy|findgem|findgold|foilwench|glowingstream|goldmine)'")
        self.assertIn('if (resurrection_secured_event($module)) {', modules)
        self.assertIn('resurrection_run_event($module,', modules)
        self.assertIn("resurrection_consume_action('forest-event-'.$op,$intent)", security)
        for name in EVENTS:
            with self.subTest(file=name):
                self.assertRegex((ROOT / name).read_text(encoding='utf-8'), r'"secured_event"\s*=>\s*array\(')

    def test_every_entry_says_why(self):
        for name, (_, _, spent) in GUARDED.items():
            self.assertTrue(spent.strip(), name)
        for name, entry in EVENTS.items():
            self.assertTrue((entry[1] if isinstance(entry, tuple) else entry).strip(), name)
        for name, (_, reason) in OUTCOMES.items():
            self.assertTrue(reason.strip(), name)
        self.assertFalse(set(GUARDED) & set(OUTCOMES))
        self.assertFalse(set(OUTCOMES) & set(EVENTS))

    def test_the_scanner_reads_the_shapes_it_must(self):
        caught = [
            "$session['user']['gold']-=$cost;",
            "$session['user']['gems'] -= 2;",
            "$session['user']['turns']--;",
            "--$session['user']['turns'];",
            '$session["user"]["deathpower"] -= 100;',
            "$session['user'][$field] -= $amt;",
            "$session['user']['gold'] = $result['gold'];",
            "$session['user']['gems']+=$gemcost;",
            "$session['user']['hashorse']=$mount['mountid'];",
            "$player['gold'] -= $gold;",
        ]
        missed = [
            "if ($session['user']['gold'] == 0) {",
            "$cost = $session['user']['gold'] - 10;",
            "$args = ['gold' => 5];",
            "// $session['user']['gold'] -= 5;",
            "$session['user']['hitpoints'] -= 5;",
        ]
        for line in caught:
            self.assertEqual([1], spend_writes(line), line)
        for line in missed:
            self.assertEqual([], spend_writes(line), line)

    def test_a_spend_planted_in_a_new_file_or_a_listed_one_fails(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            (root / 'modules').mkdir()
            (root / 'modules' / 'shop.php').write_text("<?php\n$session['user']['gems'] -= 1;\n", encoding='utf-8')
            (root / 'tests').mkdir()
            (root / 'tests' / 'fixture.php').write_text("<?php\n$session['user']['gems'] -= 1;\n", encoding='utf-8')
            self.assertEqual({'modules/shop.php': 1}, scan(root))
        self.assertNotIn('modules/shop.php', listed())


if __name__ == '__main__':
    unittest.main()
