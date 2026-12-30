"""The battle screen, commentary and shop lists in the Resurrection UI (Phase 5 task 10,
docs/PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md).

Static: runs wherever the suite runs (Baseline integrity too). It checks that

- the stylesheet draws the fighter cards, the action bar, the battle log, the result block, the commentary list, its
  pager and the shops' item links as docs/UI-DESIGN-SPEC.md says;
- every battle form helper puts its button in the battle screen's groups, with Fight the one primary;
- 1.1.2's draft-saving script (the addEvent call) is gone from previewfield() and recorded in CHANGES-FROM-1.1.2.md;
- the spec describes each new component.

The rendered pages (cards with their numbers and bar widths, the log as a list, the result block, the commentary list
and pager) are checked in tests/unit/BattleCommentaryRenderTest.php, and the shops' links
in tests/unit/FormsRenderTest.php.
"""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
CSS = ROOT / 'assets' / 'ui' / 'resurrection.css'


class BattleScreenStyleTests(unittest.TestCase):

    @classmethod
    def setUpClass(cls):
        cls.css = CSS.read_text()

    def rule(self, selector):
        found = re.search(r'(?m)^' + re.escape(selector) + r'\s*\{([^}]*)\}', self.css)
        self.assertIsNotNone(found, selector)
        return found.group(1)

    def test_fighter_cards(self):
        self.assertIn('display: grid;', self.rule('.rz-fighters'))
        self.assertIn('border: 1px solid var(--border);', self.rule('.rz-fighter'))
        self.assertIn('border-color: var(--foe);', self.rule('.rz-fighter-foe'))
        self.assertIn('color: var(--damage);', self.rule('.rz-fighter-foe .rz-fighter-name'))
        self.assertIn('color: var(--text);', self.rule('.rz-fighter-sub i'))

    def test_foe_portrait(self):
        # Phase 5 task 14: a foe's portrait, 80px wide at every width, beside its name and level.
        self.assertIn('display: flex;', self.rule('.rz-fighter-id'))
        portrait = self.rule('.rz-fighter-portrait')
        self.assertIn('width: var(--portrait-width-foe);', portrait)
        self.assertIn('height: auto;', portrait)
        self.assertIn('flex: 0 0 auto;', portrait)
        self.assertEqual(1, self.css.count('.rz-fighter-portrait'), 'no phone rule resizes it')
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        self.assertIn('--portrait-width-foe: 80px;', tokens)
        template = (ROOT / 'templates' / 'resurrection.htm').read_text()
        self.assertIn('<!--!fighter--><section class="rz-fighter rz-fighter-{kind}{state}"><div class="rz-fighter-id">{portrait}'
                      '<div class="rz-fighter-text"><h2 class="rz-fighter-name">{name}</h2><p class="rz-fighter-sub">{sub}</p></div></div>{hp}</section>\n', template)
        self.assertIn('<!--!fighterportrait--><img class="rz-fighter-portrait" src="{src}" alt="{alt}" width="{width}" height="{height}">\n', template)
        self.assertNotIn('assets/portraits/', template)

    def test_fight_bars(self):
        track = self.rule('.rz-fighterbar-track')
        self.assertIn('height: var(--bar-height-fight);', track)
        self.assertIn('background: var(--track);', track)
        self.assertIn('background: var(--health);', self.rule('.rz-fighterbar-fill'))
        self.assertIn('background: var(--foe);', self.rule('.rz-fighter-foe .rz-fighterbar-fill'))
        self.assertIn('justify-content: space-between;', self.rule('.rz-fighterbar-text'))
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        self.assertIn('--bar-height-fight: 10px;', tokens)

    def test_action_bar(self):
        row = self.rule('.rz-battle-buttons')
        self.assertIn('display: flex;', row)
        self.assertIn('flex-wrap: wrap;', row)
        self.assertIn('text-transform: uppercase;', self.rule('.rz-content .rz-battle-grouphead'))

    def test_battle_log_and_result(self):
        self.assertIn('list-style: none;', self.rule('.rz-battle-rounds'))
        self.assertIn('border-top: 1px solid var(--border);', self.rule('.rz-battle-round'))
        # Jim, task 10 fix: no "Round N" label; each round is its own item, a quiet divider between rounds.
        self.assertNotIn('rz-battle-roundlabel', self.css)
        template = (ROOT / 'templates' / 'resurrection.htm').read_text()
        self.assertIn('<!--!battleround--><li class="rz-battle-round">{lines}</li>\n', template)
        self.assertNotIn("'Round %s'", (ROOT / 'lib' / 'battle_view.php').read_text())
        self.assertIn('box-shadow: inset 3px 0 0 var(--accent);', self.rule('.rz-battle-result-victory'))
        self.assertIn('box-shadow: inset 3px 0 0 var(--damage);', self.rule('.rz-battle-result-defeat'))
        self.assertIn('color: var(--accent);', self.rule('.rz-battle-result-victory .rz-battle-resulthead'))
        self.assertIn('color: var(--damage);', self.rule('.rz-battle-result-defeat .rz-battle-resulthead'))

    def test_commentary_and_pager(self):
        self.assertIn('list-style: none;', self.rule('.rz-comments'))
        self.assertIn('font-family: var(--font-display);', self.rule('.rz-comment .rz-plain-link'))
        pager = self.rule('.rz-pager')
        self.assertIn('display: flex;', pager)
        self.assertIn('flex-wrap: wrap;', pager)
        self.assertIn('display: block;', self.rule('.rz-content label[for="inputinsertcommentary"]'))
        self.assertIn('display: flex;', self.rule('.rz-talkform'))
        # Task 8's phone rule for the old paging links is replaced by the pager's buttons (44px at every width).
        self.assertNotIn('a[href*="refresh=1"]', self.css)

    def test_shop_links(self):
        link = self.rule('.rz-content .rz-shop-link, .rz-content .rz-shop-link:hover')
        for value in ('color: var(--accent);', 'font-weight: var(--weight-ui-bold);', 'background: none;', 'border: 0;',
                      'min-height: 0;'):
            self.assertIn(value, link, value)
        self.assertIn('height: var(--touch-target);', self.rule('.rz-content tr:has(.rz-shop-link) > td'))
        self.assertIn('position: relative;', self.rule('.rz-content tr:has(.rz-shop-link)'))
        self.assertIn('inset: 0;', self.rule('.rz-shop-link::after'))
        # Maintenance task 60: the 44px box holds on hover too, so the row keeps its height under the pointer.
        box = self.rule('.rz-content button.rz-shop-link, .rz-content button.rz-shop-link:hover')
        for value in ('display: inline-flex;', 'min-height: var(--touch-target);', 'min-width: var(--touch-target);'):
            self.assertIn(value, box, value)
        output = (ROOT / 'lib' / 'output.php').read_text()
        self.assertIn('"shop-button" => " class=\'rz-shop-link\'",', output)
        self.assertNotIn("rz-button-primary'\", \" style='background:none;border:0;padding:0;margin:0;font:inherit;cursor:pointer", output)

    def test_shop_upgrade_marks(self):
        # Maintenance task 60: the upgrade mark is a badge beside the name; the bank's is outlined, not filled.
        mark = self.rule('.rz-content .rz-shop-mark')
        for value in ('margin-left: 8px;', 'white-space: nowrap;'):
            self.assertIn(value, mark, value)
        bank = self.rule('.rz-content .rz-shop-mark-bank')
        for value in ('background: transparent;', 'border: 1px solid var(--input-border);', 'color: var(--text);'):
            self.assertIn(value, bank, value)
        # Maintenance task 63: gold still short is quieter, a dashed outline with muted text.
        short = self.rule('.rz-content .rz-shop-mark-short')
        for value in ('background: transparent;', 'border: 1px dashed var(--input-border);', 'color: var(--muted);'):
            self.assertIn(value, short, value)
        for page in ('weapons.php', 'armor.php'):
            self.assertIn('rawoutput(resurrection_equipment_mark($shop, $row, (int)$tradeinvalue, $link));', (ROOT / page).read_text(), page)

    def test_fights_left_warning(self):
        # Maintenance task 64 (#27): the village's and forest's warning is a framed note in the accent color.
        rule = self.rule('.rz-content .rz-fights-warning')
        for value in ('border: 1px solid var(--accent);', 'border-radius: var(--radius-control);', 'font-family: var(--font-ui);'):
            self.assertIn(value, rule, value)
        self.assertIn('rawoutput(resurrection_fights_left_warning());', (ROOT / 'village.php').read_text())
        self.assertIn('rawoutput(resurrection_fights_left_warning());', (ROOT / 'lib/forest.php').read_text())

    def test_catch_up(self):
        # Maintenance task 66 (#30): the village's catch-up box is a framed list, its links 44px tall.
        rule = self.rule('.rz-content .rz-catchup')
        for value in ('list-style: none;', 'border: 1px solid var(--border);', 'font-family: var(--font-ui);'):
            self.assertIn(value, rule, value)
        self.assertIn('min-height: 44px;', self.rule('.rz-content .rz-catchup-link'))
        self.assertIn("rawoutput(resurrection_catch_up('village.php', $texts['section'], 25));", (ROOT / 'village.php').read_text())

    def test_favor_meter(self):
        # Maintenance task 65 (#26): the graveyard's favor meter, a bar in the accent color and a list of the costs.
        bar = self.rule('.rz-favor-bar::-webkit-progress-value')
        self.assertIn('background: var(--accent);', bar)
        self.assertIn('list-style: none;', self.rule('.rz-favor-costs'))
        self.assertIn('color: var(--health);', self.rule('.rz-favor-ready .rz-favor-status'))
        for page in ('case_default.php', 'case_enter.php', 'case_question.php'):
            self.assertIn('rawoutput(resurrection_favor_meter());', (ROOT / 'lib/graveyard' / page).read_text(), page)


class BattleActionTests(unittest.TestCase):

    def test_fight_is_the_one_primary_in_each_route(self):
        routes = {
            'lib/forest_combat.php': "resurrection_forest_form('fight','Fight',$context,'','main',true,'forest.php?op=fight');",
            'lib/graveyard_combat.php': "resurrection_graveyard_form('fight','Fight',$context,'','main',true);",
            'lib/training_combat.php': "resurrection_training_form('fight','Fight',$context,'','main',true);",
        }
        for name, call in routes.items():
            text = (ROOT / name).read_text()
            self.assertIn(call, text, name)
            self.assertEqual(1, text.count("'main',true"), name)
        self.assertIn("resurrection_forest_form('run','Run',$context,'','main',false,'forest.php?op=run');", (ROOT / 'lib/forest_combat.php').read_text())
        dragon = (ROOT / 'lib/dragon_combat.php').read_text()
        self.assertIn("'main',true", dragon)
        pvp = (ROOT / 'pvp.php').read_text()
        self.assertIn("'main',true", pvp)
        self.assertIn("resurrection_battle_action('special'", (ROOT / 'lib/specialty_combat.php').read_text())

    def test_battle_php_drops_the_divider(self):
        # The battle screen has no "~ ~ ~ Fight ~ ~ ~" divider, nor 1.1.2's "Next round:" and "End of Round:" lines; until
        # Phase 5 task 15 the 1.1.2 skins kept them (the $rzbattle switch), and the skins are gone.
        battle = (ROOT / 'lib' / 'battle.php').read_text()
        code = '\n'.join(line for line in battle.splitlines() if not line.lstrip().startswith('//'))
        for gone in ('~ ~ ~ Fight ~ ~ ~', '$rzbattle', 'resurrection_battle_ui', 'Next round:', 'End of Round:'):
            self.assertNotIn(gone, code, gone)


class DraftScriptTests(unittest.TestCase):

    def test_the_draft_script_is_removed_and_recorded(self):
        forms = (ROOT / 'lib' / 'forms.php').read_text()
        self.assertNotIn("addEvent('keyup'", forms)
        self.assertNotIn('localStorage', forms)
        changes = (ROOT / 'docs' / 'CHANGES-FROM-1.1.2.md').read_text()
        self.assertIn('addEvent', changes)


class SpecTests(unittest.TestCase):

    def test_the_spec_describes_each_component(self):
        spec = (ROOT / 'docs' / 'UI-DESIGN-SPEC.md').read_text()
        for name in ('**Fighter cards** (Phase 5 task 10', '**Battle action bar** (task 10)', '**Battle log** (task 10)',
                     '**Battle result** (task 10)', '**Commentary** (task 10', '**Commentary pager** (task 10)',
                     '**Buy lists** (task 10', '**Foe portraits** (Phase 5 task 14'):
            self.assertIn(name, spec, name)
        self.assertNotIn('one entry per combat line', spec)
        self.assertNotIn('"Round %s"', spec)
        self.assertIn('with no label (Jim, task 10\n  fix: no "Round N")', spec)


if __name__ == '__main__':
    unittest.main()
