"""Forms, buttons and tables in the Resurrection UI (Phase 5 task 9, docs/PHASE5-TASK9-FORMS-20261031.md).

Static: runs wherever the suite runs (Baseline integrity too). It checks that

- no page or bundled module prints presentation inline (<font>, bgcolor=, style=) except the allow-listed places, each
  with its reason (until Phase 5 task 15 resurrection_presentation() in lib/output.php and showform()'s tab script
  kept 1.1.2's markup for the old skins; the skins are gone, and so are those places);
- every input the hand-fixed pages print, and every one showform() prints, has a bound label;
- showform()'s tabs in the Resurrection template carry no inline event handler, and assets/ui/showform.js does the work;
- the stylesheet draws buttons, inputs, tabs and tables as docs/UI-DESIGN-SPEC.md says.

The rendered pages (one primary per form, the tabs' aria-selected) are checked
in tests/unit/FormsRenderTest.php.
"""
from pathlib import Path
import importlib.util
import re
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
CSS = ROOT / 'assets' / 'ui' / 'resurrection.css'
SCRIPT = ROOT / 'assets' / 'ui' / 'showform.js'
INLINE = re.compile(r'<font|bgcolor=|style=', re.I)
# Not game pages: Composer's packages and the tests. (The 1.1.2 skins were skipped too, until task 15 removed them.)
SKIPPED = ('vendor', 'tests', '.git')

# Each place inline presentation may stay, with why. (file, text on the line, reason)
ALLOWED = [
    ('lib/about/about_listmodules.php', "bgcolor='#999999'",
     "the about page's 1.1.2 strings stay verbatim (\"original text from the about page must be preserved\", "
     "test_license_text.py); the stylesheet draws its grid as rz-grid's (table[bgcolor='#999999'])"),
    ('lib/installer/installer_sqlstatements.php', "'Gypsy Bandit'",
     "data: the Gypsy Bandit's stored creature script, which CreatureAi::supported() recognizes by its SHA-256; the "
     "pickpocket's output is printed by lib/extended-battle.php, which uses classes"),
    # The safe frame's bar parts drew their fill width inline until Phase 6 task 3; they use rz-fill-N classes now.
]

# The pages task 9 fixes by hand: every input they print has a bound label (<label for> or a wrapping <label>). The
# commentary's player form only (talkform(); its Add box is labelled in viewcommentary()): the moderation controls in
# viewcommentary() are an operator's, listed for task 11.
HAND_FIXED = [('create.php', None), ('bank.php', None), ('prefs.php', None), ('lib/commentary.php', 'talkform'),
              ('lib/mail/case_write.php', None), ('lib/mail/case_address.php', None), ('lib/petition/petition_default.php', None),
              ('lib/inn/inn_room.php', None), ('healer.php', None), ('lib/equipment_authority.php', None), ('getready.php', None)]
# Operator controls inside a hand-fixed page, left for task 11 (admin and editor forms) with the others it lists. Task 11
# labelled the last one (talkform()'s section chooser, in moderate.php's all-sections view); the admin pages are checked
# in test_ui_popups_admin.py.
OPERATOR = {}
# Controls that need no label of their own: buttons say what they do, hidden inputs show nothing.
UNLABELLED_TYPES = {'hidden', 'submit', 'button', 'reset', 'image'}

# Phase 6 task 8 (S5): the pages whose inputs the readiness review found unlabelled, and the pages whose radio buttons and
# checkboxes were 20px targets.
S5_LABELLED = ['list.php', 'modules/cedrikspotions.php', 'modules/dag/run.php', 'modules/dag/misc_functions.php']
S5_CHOICES = ['create.php', 'modules/cedrikspotions.php', 'modules/dag/misc_functions.php', 'staff/companions.php',
              'staff/modules.php']
# The small links that are 44px tap targets: the write-mail icon (class rz-tap), and the module list's links, each inside
# an rz-tap-wrap span because the about pages keep 1.1.2's markup (test_license_text.py). File => (links, how).
S5_TAP_LINKS = {'list.php': (1, 'class'), 'bio.php': (1, 'class'), 'lib/about/about_listmodules.php': (2, 'wrap')}


def sources():
    for path in sorted(ROOT.rglob('*.php')):
        rel = path.relative_to(ROOT)
        if rel.parts[0] in SKIPPED or rel.parts[0].startswith('.') or rel.name == 'dbconnect.php':
            continue
        yield str(rel), path.read_text(errors='replace')


def function_body(text, name):
    start = text.index('function ' + name + '(')
    return start, text.index('\n}\n', start)


def controls(text):
    """The <input>, <select> and <textarea> tags in a PHP file's strings that need a label, as written."""
    found = []
    for tag in re.finditer(r'<(input|select|textarea)\b([^>]*)>', text):
        kind = re.search(r'''type=["']?([a-z]+)''', tag.group(2))
        if tag.group(1) == 'input' and kind and kind.group(1) in UNLABELLED_TYPES:
            continue
        # Generated tag text (`"<input type='"`) and the old forms' runtime type ('$type') are checked where they render.
        if tag.group(1) == 'input' and re.search(r'''type=["']?\$''', tag.group(2)):
            continue
        found.append(tag.group(0))
    return found


class InlinePresentationTest(unittest.TestCase):
    def test_no_inline_presentation_outside_the_allow_list(self):
        found = []
        used = set()
        for rel, text in sources():
            for number, line in enumerate(text.split('\n'), 1):
                if not INLINE.search(line):
                    continue
                allowed = None
                for n, (path, needle, _) in enumerate(ALLOWED):
                    if path != rel:
                        continue
                    if needle in line:
                        allowed = n
                if allowed is None:
                    found.append(f'{rel}:{number}: {line.strip()[:120]}')
                else:
                    used.add(allowed)
        self.assertEqual([], found)
        # No stale entry: each allowed place is still there.
        self.assertEqual(set(range(len(ALLOWED))), used)

    def test_appoencode_goes_through_the_map_and_the_old_tab_script_is_gone(self):
        # appoencode()'s `c, `> and `< go through the map, one class each. Until Phase 5 task 15 the map kept each entry's
        # 1.1.2 markup for a 1.1.2 skin, and showform() 1.1.2's tab script; the skins are gone, and so are both.
        output = (ROOT / 'lib' / 'output.php').read_text()
        start, end = function_body(output, 'resurrection_presentation')
        self.assertTrue(output[start:end].endswith('\treturn $markup[$key];'))
        self.assertNotIn('function resurrection_ui(', output)
        appo = output[output.index('function appoencode('):]
        for key in ('center', 'float-right', 'float-left'):
            self.assertIn(f'resurrection_presentation("{key}")', appo, key)
        self.assertNotIn("<div align='center'>", appo)
        showform = (ROOT / 'lib' / 'showform.php').read_text()
        for needle in ('function prepare_form(', 'showFormTabClick', "class='trhead' style=", "<div style='display: block;'>",
                       'function increase(', 'case "theme"'):
            self.assertNotIn(needle, showform, needle)


class LabelTest(unittest.TestCase):
    def assertLabelled(self, rel, text):
        missing = []
        for tag in controls(text):
            if (rel, tag) in OPERATOR:
                continue
            # Task 11's helpers (lib/output.php): the id resurrection_control_id() gives and the label naming it.
            helper = re.search(r'''resurrection_control_id\(('[^']*'|"[^"]*")''', tag)
            if helper and (f'resurrection_label_open({helper.group(1)})' in text or f'resurrection_label_for({helper.group(1)},' in text):
                continue
            control = re.search(r'''\bid=["']?([A-Za-z0-9_$\-{}]+)''', tag)
            if control is None:
                # A control wrapped in its label: "<label><input ...".
                if not re.search(r'<label>\s*' + re.escape(tag[:20]), text):
                    missing.append(tag)
                continue
            name = control.group(1)
            # A <label for>, written out or through the mail form's $label() helper.
            if not re.search(r'''for=(\\?["'])''' + re.escape(name) + r'''\1''', text) and f"$label('{name}'," not in text:
                missing.append(tag)
        self.assertEqual([], missing, rel)

    def test_the_hand_fixed_pages_label_every_input(self):
        for rel, function in HAND_FIXED:
            text = (ROOT / rel).read_text()
            if function is not None:
                start, end = function_body(text, function)
                self.assertLabelled(rel, text[start:end])
            else:
                self.assertLabelled(rel, text)

    def test_the_s5_pages_label_every_input(self):
        # Phase 6 task 8 (S5; PHASE6-RC-READINESS-20261106.md, 6.5): the Warriors list's name search, Cedrik's gem wish,
        # and Dag's player and admin bounty forms.
        for rel in S5_LABELLED:
            with self.subTest(rel):
                self.assertLabelled(rel, (ROOT / rel).read_text())

    def test_the_s5_choices_sit_inside_their_labels(self):
        # Phase 6 task 8 (S5, 6.6): each radio button and checkbox on these pages is inside a <label>, which the
        # stylesheet makes its 44px tap target (StylesheetTest.test_tap_targets).
        for rel in S5_CHOICES:
            with self.subTest(rel):
                text = (ROOT / rel).read_text()
                choices = [m for m in re.finditer(r"""<input\b[^>]*?type=['"](radio|checkbox)['"]""", text)]
                self.assertTrue(choices, rel)
                outside = [text[m.start():m.end()] for m in choices if not text[:m.start()].endswith('<label>')]
                self.assertEqual([], outside, rel)

    def test_the_s5_small_links_are_tap_targets(self):
        # Phase 6 task 8 (S5, 6.6): the write-mail icon links carry rz-tap, and the module list's links sit inside an
        # rz-tap-wrap span; the stylesheet makes both 44px each way (StylesheetTest.test_tap_targets).
        for rel, (count, how) in S5_TAP_LINKS.items():
            with self.subTest(rel):
                lines = (ROOT / rel).read_text().splitlines()
                at = [n for n, line in enumerate(lines)
                      if re.search(r"""<a href=(?:\\?["'])(?:mail\.php\?op=write|http|\{\$row\['download'\]\})""", line)]
                self.assertEqual(count, len(at), rel)
                for n in at:
                    if how == 'class':
                        self.assertRegex(lines[n], r"""<a href=[^>]*class=\\?["']rz-tap\\?["']""", rel)
                    else:
                        self.assertEqual('rawoutput("<span class=\'rz-tap-wrap\'>");', lines[n - 1].strip(), rel)
                        self.assertEqual('rawoutput("</a>");', lines[n + 2].strip(), rel)
                        self.assertEqual('rawoutput("</span>");', lines[n + 3].strip(), rel)

    def test_previewfield_inputs_are_labelled_where_they_are_used(self):
        # lib/forms.php's previewfield() prints input$name; each caller labels it.
        forms = (ROOT / 'lib' / 'forms.php').read_text()
        self.assertIn("id='input$name'", forms)
        self.assertIn("<label for='inputinsertcommentary'>", (ROOT / 'lib' / 'commentary.php').read_text())
        self.assertIn("$label('inputbody',", (ROOT / 'lib' / 'mail' / 'case_write.php').read_text())

    def test_showform_labels_every_control(self):
        showform = (ROOT / 'lib' / 'showform.php').read_text()
        # One id per control, its row's <label for>; a group of choices labels each choice.
        self.assertIn('function showform_control_id($form, $key){', showform)
        self.assertIn("<label for='$id'>", showform)
        for tag in controls(showform):
            if 'id=' in tag:
                continue
            # The checklist, radio and bitfield choices: each inside its own <label>.
            self.assertTrue(re.search(r'<label>\s*' + re.escape(tag[:24]), showform), tag)


class TabsTest(unittest.TestCase):
    def test_showform_tabs_without_inline_handlers(self):
        showform = (ROOT / 'lib' / 'showform.php').read_text()
        start, end = function_body(showform, 'showform_tabs')
        tabs = showform[start:end]
        for needle in ("role='tablist'", "role='tab'", "aria-selected='$selected'", "aria-controls='showFormTable$x'",
                       "data-rz-tabs='$form' hidden"):
            self.assertIn(needle, tabs, needle)
        self.assertIsNone(re.search(r'\bon[a-z]+=', tabs, re.I))
        self.assertIn("role='tabpanel' aria-labelledby='showFormButton$title_id'", showform)
        output = (ROOT / 'lib' / 'output.php').read_text()
        script = output[slice(*function_body(output, 'resurrection_form_script'))]
        self.assertIn('if ($done) return "";', script)
        self.assertIn('return "<script src=\\"".\\Resurrection\\Ui\\AssetUrl::versioned(\'assets/ui/showform.js\')."\\" defer></script>";', script)

    def test_game_settings_script_binds_the_marked_form(self):
        """Issue 199: the save bar's form is the one marked data-rz-settings-form, not the first form inside the page (the
        update status above the settings has forms of its own)."""
        script = SCRIPT.read_text()
        start = script.index('function setUpSettings(page) {')
        body = script[start:script.index('\n  }\n', start)]
        self.assertIn("page.querySelector('form[data-rz-settings-form]')", body)
        self.assertNotIn("querySelector('form')", body)
        self.assertNotRegex(body, r"querySelector\(\s*['\"]form['\"]\s*\)")
        settings = (ROOT / 'lib' / 'game_settings.php').read_text()
        self.assertIn("<form method=\"POST\" data-rz-settings-form action=\"", settings)
        self.assertEqual(1, settings.count('data-rz-settings-form'))

    def test_the_form_script(self):
        script = SCRIPT.read_text()
        self.assertTrue(script.isascii())
        for needle in ("querySelectorAll('[data-rz-tabs]')", "setAttribute('aria-selected'", "tab.tabIndex = on ? 0 : -1;",
                       "'ArrowRight'", "'ArrowLeft'", "'Home'", "'End'", "list.hidden = false;", "data-rz-resize",
                       "index.name = 'showFormTabIndex';",
                       "box.rows + step > 3 && box.rows + step < 50"):
            self.assertIn(needle, script, needle)
        for unsafe in ('eval(', 'innerHTML', 'document.write', 'new Function', 'http:', 'https:', 'import '):
            self.assertNotIn(unsafe, script, unsafe)
        # A button's confirmation moved to assets/ui/behaviors.js, on every page, with every other confirmation (Phase 6
        # task 3), so a button is asked once. Maintenance task 21 removed it there too: an action that cannot be undone
        # asks on a page from the server, and no script asks in the browser.
        self.assertNotIn('data-rz-confirm', script.split('*/', 1)[1])
        for name in ('behaviors.js', 'showform.js'):
            code = (ROOT / 'assets' / 'ui' / name).read_text()
            for asking in ('data-rz-confirm', 'confirm(', 'alert(', 'prompt('):
                self.assertNotIn(asking, code.split('*/', 1)[1], (name, asking))


class StylesheetTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.css = CSS.read_text()

    def rule(self, selector):
        found = re.search(r'(?m)^' + re.escape(selector) + r'\s*\{([^}]*)\}', self.css)
        self.assertIsNotNone(found, selector)
        return found.group(1)

    def test_buttons(self):
        button = self.rule('.button, button, input[type="submit"], input[type="button"], input[type="reset"]')
        for value in ('min-height: var(--touch-target);', 'padding: 0 16px;', 'background: transparent;', 'color: var(--text);',
                      'border: 1px solid var(--input-border);', 'border-radius: var(--radius-control);', 'margin: 4px 8px 4px 0;'):
            self.assertIn(value, button, value)
        primary = self.rule('.rz-button-primary, input.rz-button-primary')
        for value in ('background: var(--accent);', 'color: var(--ground);', 'font-weight: var(--weight-ui-bold);'):
            self.assertIn(value, primary, value)

    def test_inputs(self):
        inputs = self.rule('input:not([type]), input[type="text"], input[type="password"], input[type="number"], input[type="email"],\n'
                           'input[type="search"], input[type="url"], input[type="tel"], select, textarea')
        for value in ('min-height: var(--touch-target);', 'background: var(--panel);', 'border: 1px solid var(--input-border);',
                      'border-radius: var(--radius-control);'):
            self.assertIn(value, inputs, value)
        self.assertNotIn('--raised', inputs)
        self.assertIn('color: var(--muted);', self.rule('::placeholder'))
        self.assertIn('min-height: 88px;', self.rule('textarea'))

    def test_tap_targets(self):
        # Phase 6 task 8 (S5): 44px (--touch-target) for the shop item button's own box, the rz-tap links, and each
        # radio button's and checkbox's label.
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        self.assertRegex(tokens, r'--touch-target:\s*44px;')
        # Since maintenance task 60 the same rule covers :hover, so the box holds under the pointer.
        shop = self.rule('.rz-content button.rz-shop-link, .rz-content button.rz-shop-link:hover')
        for value in ('display: inline-flex;', 'min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, shop, value)
        tap = self.rule('.rz-content a.rz-tap, .rz-content .rz-tap-wrap > a')
        for value in ('display: inline-flex;', 'min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, tap, value)
        choice = self.rule('.rz-content label:has(> input[type="checkbox"]), .rz-content label:has(> input[type="radio"])')
        for value in ('display: inline-flex;', 'min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, choice, value)

    def test_tabs(self):
        self.assertIn('flex-wrap: wrap;', self.rule('.rz-tabs'))
        self.assertIn('display: none;', self.rule('.rz-tabs[hidden]'))
        active = self.rule('.rz-tab-button[aria-selected="true"]')
        self.assertIn('background: var(--accent);', active)
        self.assertIn('color: var(--ground);', active)

    def test_tables(self):
        head = self.rule('.trhead, .trhead td, .trhead th')
        for value in ('background: var(--raised);', 'color: var(--muted);', 'font-size: var(--size-label);',
                      'letter-spacing: var(--tracking-label);', 'text-transform: uppercase;'):
            self.assertIn(value, head, value)
        self.assertIn('background: var(--panel);', self.rule('.trlight'))
        self.assertIn('background: var(--header);', self.rule('.trdark'))
        self.assertIn('box-shadow: inset 3px 0 0 var(--accent);', self.rule('.trhilight > td:first-child, .trhilight > th:first-child'))
        scroll = self.rule('.rz-content table')
        self.assertIn('overflow-x: auto;', scroll)
        self.assertIn('max-width: 100%;', scroll)
        self.assertIn('text-align: right;', self.rule('.rz-content td[align="right"], .rz-content th[align="right"]'))

    def test_the_event_trigger_table_sits_its_cells_beside_the_button(self):
        """Maintenance task 22d (TESTS 4, the part CI can check): a developer's "Special event triggers" table
        (module_display_events(), lib/modules.php) is the event-triggers grid, whose cells sit in the middle of each row,
        beside the row's 44px button; the game's other tables set theirs at the top. The rule wins over that one, and no
        other rule names the table. tests/browser/event_triggers.py measures each row in all five places (the result in
        docs/MAINT22D-20261205.md); tests/tooling/test_event_triggers_http.py checks the class in each."""
        modules = (ROOT / 'lib' / 'modules.php').read_text()
        start, end = function_body(modules, 'module_display_events')
        self.assertIn('rawoutput("<table cellspacing=\'1\' cellpadding=\'2\' border=\'0\'".resurrection_presentation("event-triggers").">");',
                      modules[start:end])
        output = (ROOT / 'lib' / 'output.php').read_text()
        self.assertIn('"event-triggers" => " class=\'rz-grid rz-event-triggers\'",', output)
        self.assertEqual('vertical-align: middle;', self.rule('.rz-content table.rz-event-triggers td').strip())
        self.assertIn('vertical-align: top;', self.rule('.rz-content td, .rz-content th'))
        self.assertEqual(1, len(re.findall(r'rz-event-triggers', self.css)))

    def test_the_presentation_classes(self):
        output = (ROOT / 'lib' / 'output.php').read_text()
        start, end = function_body(output, 'resurrection_presentation')
        classes = set()
        for markup in re.findall(r'''\t\t"[a-z-]+" => ("[^"]*"|'[^']*'),''', output[start:end]):
            for names in re.findall(r"""class=['"]([^'"]+)['"]""", markup):
                # The game's own classes (rz-) and the color codes' (col); "button" and "input" are 1.1.2's.
                classes.update(name for name in names.split() if name.startswith(('rz-', 'col')))
        self.assertIn('rz-grid', classes)
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        for name in sorted(classes):
            self.assertTrue(re.search(r'\.' + re.escape(name) + r'\b', self.css + tokens), name)


class PhoneTablesTest(unittest.TestCase):
    """Phase 6 task 9: on a phone a label-and-field table stacks (rz-stack) and a player-facing list fits the screen
    (rz-fit); admin tables keep their own scroll box. The classes are styled under the phone breakpoint only, so the
    desktop layout does not change. The browser check (390 wide, every crawled page) is in docs/PHASE6-TASK9-20261112.md."""

    # Maintenance task 16: the mount and companion forms are grouped under headings, each group a stacking table.
    STACK = {'create.php': 'rawoutput(\'<table class="rz-stack"><tr><td><label for="create-name">',
             'staff/companions.php': "rawoutput(\"</h3><table width='100%' class='rz-stack'>\");",
             'staff/mounts.php': "rawoutput(\"</h3><table class='rz-stack'>\");"}
    FIT = {'list.php': 'resurrection_presentation("grid-fit")', 'modules/dag/run.php': 'resurrection_presentation("grid-fit")',
           'modules/dag/board.php': 'resurrection_presentation("grid-fit")',
           'modules/contracts/board.php': 'resurrection_presentation("grid-fit")',
           'hof.php': "rawoutput(\"<table cellspacing='0' cellpadding='2' align='center' class='rz-fit'>\");"}

    @classmethod
    def setUpClass(cls):
        css = CSS.read_text()
        start = css.index('@media (max-width: 600px) {')
        depth, end = 0, start
        for end in range(css.index('{', start), len(css)):
            depth += {'{': 1, '}': -1}.get(css[end], 0)
            if depth == 0:
                break
        cls.phone, cls.outside = css[start:end], css[:start] + css[end:]

    def phone_rule(self, selector):
        found = re.search(r'(?m)^  ' + re.escape(selector) + r'\s*\{([^}]*)\}', self.phone)
        self.assertIsNotNone(found, selector)
        return found.group(1)

    def test_label_and_field_tables_stack(self):
        for path, line in self.STACK.items():
            self.assertIn(line, (ROOT / path).read_text(), path)
        rule = self.phone_rule('.rz-content table.rz-stack, .rz-stack > tbody, .rz-stack > tbody > tr, .rz-stack > tbody > tr > td')
        self.assertIn('display: block;', rule)
        self.assertIn('width: 100%;', rule)
        self.assertIn('width: 100%;', self.phone_rule('.rz-stack select, .rz-stack textarea'))

    def test_player_lists_fit_the_screen(self):
        for path, text in self.FIT.items():
            self.assertIn(text, (ROOT / path).read_text(), path)
        # The about page's module list: an rz-fit box around the table, whose own markup stays 1.1.2's.
        about = (ROOT / 'lib' / 'about' / 'about_listmodules.php').read_text()
        table = 'rawoutput("<table border=\'0\' cellpadding=\'2\' cellspacing=\'1\' bgcolor=\'#999999\'>");'
        self.assertIn('rawoutput("<div class=\'rz-fit\'>");\n' + table, about)
        self.assertIn('rawoutput("</table>");\nrawoutput("</div>");\n?>', about)
        rule = self.phone_rule('.rz-content table.rz-fit, .rz-content .rz-fit > table')
        for value in ('display: table;', 'max-width: none;', 'overflow: visible;'):
            self.assertIn(value, rule, value)
        self.assertNotIn('anywhere', self.phone_rule('.rz-fit td, .rz-fit th'))

    def test_settings_checklist_and_locked_help_links_are_tap_targets_on_a_phone(self):
        """Maintenance task 17 (Game Settings follow-ups): the setup checklist's links (seven at 390) and the links in a
        locked setting's help ("Require valid email" holds two) are at least 44px tall on a phone. The browser's tap-target
        crawl at 390 measures them (docs/MAINT17-20261203.md); at 3ae7b2b they were text links of the line's height."""
        rule = self.phone_rule('.rz-settings-check-text a, .rz-set-locked .rz-set-help a')
        for value in ('display: inline-flex;', 'min-height: var(--touch-target);'):
            self.assertIn(value, rule, value)
        source = (ROOT / 'lib' / 'game_settings.php').read_text()
        self.assertIn('<span class="rz-settings-check-text">', source)
        self.assertIn('<div class="rz-set rz-set-locked" id="rz-row-', source)

    def test_staff_and_translator_links_are_tap_targets_on_a_phone(self):
        """Phase 6 task 18 (N3, N8): the staff tables' sort headers and Edit, Ban and Log links, and translator mode's T
        links, are at least 44 x 44 on a phone. The browser check measures them at 390 (docs/PHASE6-TASK18-20261114.md);
        the about pages' own markup stays 1.1.2's (test_license_text)."""
        rule = self.phone_rule('.rz-content tr.trhead a, .rz-content a.rz-tap-phone, a.t, a.thot')
        for value in ('display: inline-flex;', 'min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, rule, value)
        self.assertNotRegex(self.outside, r'\.rz-tap-phone\b')
        self.assertNotRegex(self.outside, r'(?m)^\s*a\.t\b')
        links = {'lib/user/user_.php': ("<a class='rz-tap-phone' href='staff/user.php?op=edit&userid=",
                                        "<a class='rz-tap-phone' href='staff/user.php?op=setupban&userid=",
                                        "<a class='rz-tap-phone' href='staff/user.php?op=debuglog&userid="),
                 # Maintenance task 16: the titles and creatures are staff lists (lib/admin_table.php), whose Edit link and
                 # Delete button sit in the Actions cell, 44 x 44 on a phone by the staff list's own rule (below).
                 'staff/titleedit.php': ("resurrection_admin_actions($actions) . resurrection_admin_link($edit, \"staff/titleedit.php?op=edit&id=$id\")",
                                         ". resurrection_admin_post($del, \"staff/titleedit.php?op=delete&id=$id\""),
                 'staff/creatures.php': ("resurrection_admin_actions($actions) . resurrection_admin_link($edit, \"staff/creatures.php?op=edit&creatureid=$cid\")",
                                         ". resurrection_admin_post($del, \"staff/creatures.php?op=del&creatureid=$cid&level=$clevel\"")}
        for path, needles in links.items():
            source = (ROOT / path).read_text()
            for needle in needles:
                self.assertIn(needle, source, path)
        actions = self.phone_rule('.rz-admin-table .rz-actions > a, .rz-admin-table .rz-actions > form > button, .rz-admin-table .rz-actions > button,\n  .rz-filter-chip, .rz-admin-table ul.rz-affects a')
        for value in ('min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, actions, value)
        table = (ROOT / 'lib' / 'admin_table.php').read_text()
        self.assertIn("return resurrection_admin_cell($label, 'rz-row-actions') . \"<div class='rz-actions'>\";", table)
        # Maintenance task 23 (task 21's "found, not changed" items 5 and 6): the delete form that put the class on the
        # editors' Del buttons, resurrection_content_delete_form() in lib/content_editor.php, had no caller since
        # maintenance task 20 (each Delete asks on a page from the server, beside the staff list's own tap targets
        # above). It is gone, and no PHP file names it.
        self.assertNotIn('resurrection_content_delete_form', (ROOT / 'lib' / 'content_editor.php').read_text())
        tracked = subprocess.run(['git', '-C', str(ROOT), 'ls-files', '-co', '--exclude-standard', '*.php'],
                                 check=True, capture_output=True, text=True).stdout.split()
        self.assertGreater(len(tracked), 300)
        self.assertEqual([], [path for path in tracked if (ROOT / path).is_file() and
                              'content_delete_form' in (ROOT / path).read_text(encoding='utf-8', errors='replace')])
        # Maintenance task 23b (task 23's "found, not changed" item 1): with that form gone no code puts the class on a
        # button, so the rule names only the links that carry it. No selector of the stylesheet, outside its comments,
        # names a button with the class, and no PHP file puts it on one.
        css = re.sub(r'/\*.*?\*/', '', (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text(), flags=re.S)
        self.assertIn('a.rz-tap-phone', css)
        self.assertNotRegex(css, r'button\.rz-tap-phone\b')
        self.assertEqual([], [path for path in tracked if (ROOT / path).is_file() and
                              re.search(r'<button[^>]*rz-tap-phone',
                                        (ROOT / path).read_text(encoding='utf-8', errors='replace'))])
        # The T link's class is the translator's (lib/translator.php), the same on every page, the about pages among them.
        self.assertIn('class=\'t".', (ROOT / 'lib' / 'translator.php').read_text())

    def test_a_colour_code_inside_a_button_takes_the_buttons_colour(self):
        # Maintenance task 78 (issue #109): the healer's "Complete Healing" button showed its label's yellow colour code on
        # the gold fill. The colour spans inside a button take the button's colour, and the paid-service form drops a string
        # label's colour codes.
        css = re.sub(r'/\*.*?\*/', '', CSS.read_text(), flags=re.S)
        self.assertIn('.button [class^="col"], button [class^="col"] { color: inherit; }', css)
        service = (ROOT / 'lib' / 'service_authority.php').read_text()
        self.assertIn("else output_notl('%s', sanitize($label));", service)

    def test_every_tap_target_is_44_on_a_phone(self):
        """Phase 6 task 19 (N3, N8 site-wide): every other target the tap-target crawl found under 44 x 44 at 390, by
        selector, under the phone breakpoint only, with running text the one exemption. The crawl itself
        (tests/browser/tap_targets.py) needs a browser, which CI does not have: it is a local check, and its results are
        in docs/PHASE6-TASK19-20261115.md."""
        rule = self.phone_rule('.rz-content td > a, .rz-content li.rz-comment > a, .rz-content a[href^="staff/moderate.php?area="],\n'
                               '  .rz-content a[href^="motd.php"], .rz-content a[data-rz-append],\n'
                               '  .rz-content a[href^="petition.php?op="]:not(form a), .rz-content a[href^="mail.php?op=write"]:has(> img)')
        for value in ('display: inline-flex;', 'min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, rule, value)
        self.assertIn('min-height: var(--touch-target);', self.phone_rule('.rz-content a.rz-mail-subject'))
        label = self.phone_rule('.rz-content li.rz-comment > input[type="checkbox"] + label.rz-sr')
        for value in ('position: static;', 'clip: auto;', 'min-height: var(--touch-target);'):
            self.assertIn(value, label, value)
        for selector in ('td > a', 'li.rz-comment > a', 'staff/moderate.php?area=', 'a[data-rz-append]', 'a.rz-mail-subject {',
                         'petition.php?op=', 'mail.php?op=write', 'label.rz-sr'):
            self.assertNotIn(selector, self.outside, selector)
        # The moderation label is the screen readers' one (lib/output.php), shown only here.
        self.assertIn('resurrection_label_for("comment-{$commentids[$i]}", "Select this comment")', (ROOT / 'lib' / 'commentary.php').read_text())
        # The exemptions: running text only, each with its reason, the same in the check and in the spec.
        spec = importlib.util.spec_from_file_location('tap_targets', ROOT / 'tests' / 'browser' / 'tap_targets.py')
        check = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(check)
        self.assertEqual(['about.php', 'about.php', 'petition.php', 'viewpetition.php'], [page for page, _, _, _ in check.EXEMPT])
        self.assertTrue(all(len(reason) > 40 for _, _, _, reason in check.EXEMPT))
        self.assertEqual(44, check.TOUCH)
        design = (ROOT / 'docs' / 'UI-DESIGN-SPEC.md').read_text()
        self.assertIn('**Tap targets (Phase 6 task 19, N3 and N8 site-wide).**', design)
        for page in ('`about.php`: the links inside its 1.1.2 paragraphs', '`about.php`: the links inside its own sentences since maintenance task 22',
                     '`petition.php`: "FAQ" in the petition form', '`staff/viewpetition.php`: an address'):
            self.assertIn(page, design, page)
        self.assertIn('`python3 tests/browser/tap_targets.py`', design)

    def test_desktop_is_unchanged(self):
        for name in ('rz-stack', 'rz-fit'):
            self.assertIn('.' + name, self.phone, name)
            self.assertNotRegex(self.outside, r'\.' + name + r'\b', name)
        # Admin tables keep their scroll box on a phone.
        self.assertIn('display: block; max-width: 100%; overflow-x: auto;', self.phone_rule('.rz-content table'))


if __name__ == '__main__':
    unittest.main()
