"""The Resurrection UI's template, templates/resurrection.htm (Phase 5 task 3), and from Phase 5 task 15 the one template:
the 1.1.2 skins and skin selection are gone (docs/PHASE5-TASK15-REMOVE-SKINS-20261105.md).

loadtemplate() (lib/pageparts.php) splits a template into parts at each "<!--!name-->" marker, and templatereplace()
(lib/template.php) prints a warning into the page when the code asks for a part, or fills a key, that the template
lacks. prepare_template() rejects a template without its required tags, and the copyright line rides on the
{copyright} tag. So this test reads, from the code itself, every part the game asks for and every required tag, and
checks the new template has them, with {copyright} exactly once in the page footer and once in the popup footer.

Static: runs wherever the suite runs, with or without a supported PHP (Baseline integrity too). The PHP-CLI renders
of real pages are in tests/unit/TemplateRenderTest.php.
"""
from pathlib import Path
import re
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
TEMPLATE = ROOT / 'templates' / 'resurrection.htm'
ASSETS = ROOT / 'assets'
# Maintenance task 144 (issue #232): the header's banner, as the template, the popup header and the safe frame write it.
BANNER_DIV = ('<div class="rz-wordmark">\n   <img src="assets/brand/banner.webp" '
              'srcset="assets/brand/banner.webp 1x, assets/brand/banner-2x.webp 2x" width="287" height="88" '
              'alt="Legend of the Green Dragon: Resurrection Enhanced">\n  </div>')

# The keys each part is filled with, as the code passes them (templatereplace() calls in lib/output.php,
# lib/pageparts.php and home.php). A key missing from its part prints a warning into the page.
PART_KEYS = {
    'statstart': set(), 'statend': set(),
    'stathead': {'title'}, 'statrow': {'title', 'value'}, 'statbuff': {'title', 'value'},
    'navhead': {'title'}, 'navhelp': {'text'},
    # The nav (Phase 5 task 6): private_addnav() passes {key} only to a navitem part that has it (the key badge); the
    # nav column's wrapping parts, resurrection_nav_column() in lib/pageparts.php, take no keys.
    'navitem': {'text', 'link', 'accesskey', 'popup', 'key'}, 'navstart': set(), 'navend': set(),
    'petitioncount': {'petitioncount'}, 'login': {'username', 'password', 'button'}, 'loginfull': set(),
    'adwrapper': {'content'},
    # The art (Phase 5 task 5): resurrection_scene_html() and resurrection_portrait_html() in lib/pageparts.php.
    'scene': {'src', 'alt', 'width', 'height'}, 'portrait': {'src', 'alt', 'width', 'height', 'name', 'race'},
    # The phone (Phase 5 task 8): resurrection_phonehead_html() and resurrection_tabbar_html() in lib/pageparts.php.
    'phonehead': {'portrait', 'name', 'subtitle', 'mail', 'bars'}, 'phoneportrait': {'src', 'alt', 'width', 'height'},
    'phonebar': {'kind', 'icon', 'label', 'value', 'percent'}, 'tabbar': {'tabs'}, 'tab': {'target', 'label'},
    # The character panel's components (Phase 5 task 7) and their icons (Phase 5 task 13): resurrection_charpanel() and
    # resurrection_icon_html() in lib/pageparts.php.
    'statbar': {'kind', 'icon', 'label', 'current', 'max', 'note', 'percent'},
    'statbarcap': {'kind', 'icon', 'label', 'current', 'note', 'percent', 'caption'},
    # Issue #94: the stats are equiprow rows too; the stattile part is gone.
    'equiprow': {'icon', 'label', 'value'},
    'labelicon': {'src', 'width', 'height'},
    # The ready-to-challenge line (Phase 6 task 20, R8): resurrection_levelready_html() in lib/pageparts.php.
    'levelready': {'text'},
    # The battle screen (Phase 5 task 10): lib/battle_view.php; a foe's portrait on its card (Phase 5 task 14).
    'battle': {'screen'}, 'fighters': {'cards'}, 'fighter': {'kind', 'state', 'name', 'sub', 'hp', 'portrait'},
    'fighterportrait': {'src', 'alt', 'width', 'height'},
    # A mount's portrait on the stables' Examine page (maintenance task 140): resurrection_mount_image_html() in lib/pageparts.php.
    'mountportrait': {'src', 'alt', 'width', 'height'},
    'fighterbar': {'label', 'value', 'percent'}, 'fighterhp': {'label', 'value'}, 'battleactions': {'main', 'groups'},
    'battlemain': {'buttons'}, 'battlegroup': {'id', 'title', 'note', 'buttons'}, 'battlenote': {'text'},
    'battlelog': {'label', 'intro', 'rounds'}, 'battleintro': {'lines'}, 'battlerounds': {'rounds'},
    'battleround': {'lines'}, 'battlerun': {'summary', 'hint', 'rounds'}, 'battleline': {'text'}, 'battleresult': {'kind', 'title', 'lines'},
    'battleafter': {'lines'},
    # The staff shell (Maintenance task 13): resurrection_staff_shell_part() in lib/staff_shell.php.
    'staffmark': {'text'}, 'staffnavstart': {'menu', 'label'}, 'staffnavend': set(), 'staffnavhead': {'title'},
    'staffnavsub': {'title'}, 'staffback': {'item'}, 'pagenav': {'title', 'navs'},
    # The home page (Maintenance task 40): home.php.
    'homehero': {'status', 'headline', 'text', 'signin'},
    'homesignin': {'title', 'message', 'form', 'new', 'create'},
    'homefacts': {'facts'}, 'homefact': {'label', 'value', 'note'},
}
# The tags page_header(), page_footer(), popup_header() and popup_footer() fill in the frame parts, and the four ad
# slots modules fill through the footer hooks (1.1.2's {headerad}, {navad}, {verticalad}, {bodyad}).
FRAME_TAGS = {'title', 'headscript', 'script', 'nav', 'stats', 'petition', 'petitiondisplay', 'motd', 'mail', 'paypal',
              'source', 'version', 'pagegen', 'copyright', 'credits', 'newday', 'scene', 'portrait', 'navstart', 'navend',
              'phonehead', 'tabbar', 'bodyclass', 'staffmark', 'pagenav', 'privacy'}
AD_SLOTS = {'headerad', 'navad', 'verticalad', 'bodyad'}
# page_footer() fills these in the footer part only; popup_footer() fills only {copyright} and {privacy}, in popupfoot.
FOOTER_ONLY = {'copyright', 'version', 'pagegen', 'credits', 'newday', 'privacy'}
# The credit to Resurrection (Phase 5 task 4; maintenance task 30): with its three links, in the page footer's version line
# and on its own line in the popup footer.
ATTRIBUTION = ('based on <a href="https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection" target="_blank" rel="noopener">Resurrection</a> by <a href="https://phoenix233.com" target="_blank" rel="noopener">Phoenix 2:33 LLC</a> and <a href="https://jimlunsford.com" target="_blank" rel="noopener">Jim Lunsford</a>')


def parts(text):
    """The template's parts, split as loadtemplate() splits them: {name: content}."""
    found = {}
    for piece in text.split('<!--!'):
        end = piece.find('-->')
        name = piece[:end] if end >= 0 else ''
        if name != '':
            if name in found:
                raise AssertionError(f'Part {name} is defined twice')
            found[name] = piece[end + 3:]
    return found


def tracked_php():
    listed = subprocess.run(['git', 'ls-files', '-z', '--', '*.php'], cwd=ROOT, capture_output=True, check=True).stdout
    names = [name for name in listed.decode().split('\0') if name and not name.startswith(('tests/', 'vendor/'))]
    return {name: (ROOT / name).read_text(errors='replace') for name in names if (ROOT / name).is_file()}


def parts_the_code_uses(sources):
    """Every part named by a templatereplace() call or a $template[...] read, and the template-<part> hooks common.php
    loads: {part: [files]}."""
    used = {}
    for name, text in sources.items():
        for part in re.findall(r'''templatereplace\(\s*["']([A-Za-z0-9_]+)["']''', text):
            used.setdefault(part, set()).add(name)
        for part in re.findall(r'''\$template\[\s*["']([A-Za-z0-9_]+)["']\s*\]''', text):
            used.setdefault(part, set()).add(name)
        for part in re.findall(r'''['"]template-([A-Za-z0-9_]+)['"]''', text):
            used.setdefault(part, set()).add(name)
        # The staff shell's parts, through its helper (Maintenance task 13), which falls back to the safe frame's.
        for part in re.findall(r'''resurrection_staff_shell_part\(\s*["']([A-Za-z0-9_]+)["']''', text):
            used.setdefault(part, set()).add(name)
    return {part: sorted(files) for part, files in used.items()}


def required_tags(source):
    """prepare_template()'s required tags (lib/template.php): (header tags, header-or-footer tags)."""
    lists = re.findall(r'\$templatetags\s*=\s*array\(([^)]*)\)', source)
    if len(lists) != 3:
        raise AssertionError('prepare_template() tag lists not found')
    header, footer, anywhere = ([tag for tag in re.findall(r'"([a-z]+)"', block)] for block in lists)
    if footer:
        raise AssertionError('prepare_template() now requires footer tags; read them here too')
    return header, anywhere


def xor_tag(common):
    """The extra required tag prepare_template() pushes at run time, $y2 ^ $z2 (common.php)."""
    def bytes_of(name):
        literal = re.search(r'\$' + name + r'\s*=\s*"([^"]*)";', common).group(1)
        return bytes(int(h, 16) for h in re.findall(r'\\x([0-9a-fA-F]{1,2})', literal))
    return bytes(a ^ b for a, b in zip(bytes_of('y2'), bytes_of('z2'))).decode()


def contrast(a, b):
    """The WCAG 2.x contrast ratio of two #RRGGBB colors."""
    def luminance(color):
        channels = [int(color[i:i + 2], 16) / 255 for i in (1, 3, 5)]
        r, g, b = (c / 12.92 if c <= 0.03928 else ((c + 0.055) / 1.055) ** 2.4 for c in channels)
        return 0.2126 * r + 0.7152 * g + 0.0722 * b
    high, low = sorted((luminance(a), luminance(b)), reverse=True)
    return (high + 0.05) / (low + 0.05)


def media_block(css, width):
    """The rules inside the stylesheet's one @media (max-width: <width>) block."""
    marker = f'@media (max-width: {width}) {{'
    if css.count(marker) != 1:
        raise AssertionError(f'{marker} found {css.count(marker)} times')
    start = css.index(marker) + len(marker)
    depth = 1
    for at in range(start, len(css)):
        depth += {'{': 1, '}': -1}.get(css[at], 0)
        if depth == 0:
            return css[start:at]
    raise AssertionError(f'{marker} is not closed')


def webp_size(path):
    """A WebP's (width, height) from its first chunk (VP8, VP8L or VP8X), or None."""
    data = path.read_bytes()
    if data[:4] != b'RIFF' or data[8:12] != b'WEBP':
        return None
    chunk = data[12:16]
    if chunk == b'VP8 ':
        return (int.from_bytes(data[26:28], 'little') & 0x3fff, int.from_bytes(data[28:30], 'little') & 0x3fff)
    if chunk == b'VP8L':
        bits = int.from_bytes(data[21:25], 'little')
        return ((bits & 0x3fff) + 1, ((bits >> 14) & 0x3fff) + 1)
    if chunk == b'VP8X':
        return (int.from_bytes(data[24:27], 'little') + 1, int.from_bytes(data[27:30], 'little') + 1)
    return None


def tags(text):
    """The {tags} the clean-up in page_footer() and popup_footer() would remove: {[^} \\t\\n\\r]*}."""
    return re.findall(r'\{([^} \t\n\r]*)\}', text)


class TemplateTests(unittest.TestCase):

    def setUp(self):
        self.text = TEMPLATE.read_text()
        self.parts = parts(self.text)

    def test_every_part_the_code_uses_exists(self):
        used = parts_the_code_uses(tracked_php())
        self.assertGreaterEqual(len(used), 16, used)
        for part, files in sorted(used.items()):
            self.assertIn(part, self.parts, f'{part} is used by {", ".join(files)}')
        # The keys the code fills each part with.
        self.assertTrue(set(PART_KEYS) <= set(used), set(PART_KEYS) - set(used))
        for part, keys in PART_KEYS.items():
            self.assertEqual(keys, set(tags(self.parts[part])), part)

    def test_required_tags_and_the_copyright_line(self):
        header, anywhere = required_tags((ROOT / 'lib' / 'template.php').read_text())
        extra = xor_tag((ROOT / 'common.php').read_text())
        self.assertEqual(['title', 'headscript', 'script'], header)
        for tag in header:
            self.assertIn('{' + tag + '}', self.parts['header'], tag)
        for tag in anywhere + [extra]:
            self.assertTrue('{' + tag + '}' in self.parts['header'] or '{' + tag + '}' in self.parts['footer'], tag)
        # The copyright line: once in the page footer and once in the popup footer, nowhere else.
        self.assertEqual('copyright', extra)
        for part in self.parts:
            expected = 1 if part in ('footer', 'popupfoot') else 0
            self.assertEqual(expected, self.parts[part].count('{copyright}'), part)
        for tag in FOOTER_ONLY:
            # {credits} twice since Phase 5 task 8: the footer's line and the phone's More section.
            self.assertEqual(2 if tag == 'credits' else 1, self.parts['footer'].count('{' + tag + '}'), tag)
            self.assertNotIn('{' + tag + '}', self.parts['header'], tag)
        # The footer's Credits and Source links. Credits is {credits}: page_footer() writes the link only where about.php
        # is a nav the page allows (Phase 5 task 4), so the template has no fixed about.php link that could cause a bad nav.
        self.assertIn('{copyright}{credits}{privacy}</div>', self.parts['footer'])
        # The Privacy Policy (maintenance task 67): {privacy} after the credit line in both footers, and nowhere else.
        self.assertIn('<div class="rz-footer-credits">{copyright}{privacy}</div>', self.parts['popupfoot'])
        for part in self.parts:
            self.assertEqual(1 if part in ('footer', 'popupfoot') else 0, self.parts[part].count('{privacy}'), part)
        self.assertIn('Version: {source}{version}, ' + ATTRIBUTION + '{paypal}', self.parts['footer'])
        self.assertNotIn('about.php', self.text)

    def test_frame_tags_are_ones_the_code_fills(self):
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text()
        for tag in FRAME_TAGS - {'copyright'}:
            self.assertIn('{' + tag + '}', pageparts, tag)
        for part in ('header', 'footer', 'popuphead', 'popupfoot'):
            for tag in tags(self.parts[part]):
                self.assertIn(tag, FRAME_TAGS | AD_SLOTS, f'{{{tag}}} in {part} is filled by nothing, and removed')
        for tag in AD_SLOTS:
            self.assertEqual(1, self.text.count('{' + tag + '}'), tag)

    def test_the_attribution_line(self):
        # The credit to Resurrection, exactly once in the page footer and the popup footer and nowhere else, after the
        # 1.1.2 credit line and outside it (maintenance task 30): the page footer gives it in the version line, after
        # the version, and the popup footer, which has no version line, on its own line after "Resurrection Enhanced, ".
        for part in self.parts:
            expected = 1 if part in ('footer', 'popupfoot') else 0
            self.assertEqual(expected, self.parts[part].count(ATTRIBUTION), part)
            self.assertEqual(expected, self.parts[part].count('Phoenix 2:33 LLC'), part)
        for part in ('footer', 'popupfoot'):
            text = self.parts[part]
            credit = text.index('<div class="rz-footer-credits">{copyright}')
            line = text.index(ATTRIBUTION)
            self.assertLess(credit, line, part)
            # The credit line's own element closes before the credit to Resurrection starts.
            self.assertLess(text.index('</div>', credit), line, part)
            self.assertLess(line, text.index('</footer>'), part)
        self.assertEqual(1, self.parts['footer'].count('<div class="rz-footer-meta">Version: {source}{version}, ' + ATTRIBUTION + '{paypal}<br>'))
        self.assertEqual(1, self.parts['popupfoot'].count('<p class="rz-attribution">Resurrection Enhanced, ' + ATTRIBUTION + '</p>'))
        # Plain links: nothing is requested until a link is clicked.
        for url in ('https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection', 'https://phoenix233.com', 'https://jimlunsford.com'):
            self.assertEqual(2, self.text.count(f'href="{url}"'), url)
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        for selector in (r'\.rz-attribution', r'\.rz-footer-meta'):
            for rule in re.findall(selector + r'\s*\{([^}]*)\}', css):
                for hidden in ('display: none', 'visibility', 'opacity', 'font-size: 0', 'clip', 'position: absolute', 'height: 0'):
                    self.assertNotIn(hidden, rule, selector)
        rule = re.search(r'\.rz-attribution\s*\{([^}]*)\}', css)
        self.assertIsNotNone(rule)
        self.assertIn('font-size: var(--size-small)', rule.group(1))

    def test_the_scene_and_portrait_slots(self):
        # Phase 5 task 5: the scene banner first in the content card; the portrait at the top of the character panel and
        # in the header (shown there on a phone); neither in a popup. Both are <img> with alt text and their size.
        header, footer = self.parts['header'], self.parts['footer']
        self.assertIn('<div class="rz-card rz-content">{scene}', header)
        self.assertIn('<div class="rz-header-portrait">{portrait}</div>', header)
        # Phase 5 task 7: the character panel's portrait is in its header card (the statheader part, through the
        # statportrait part), so the panel's column holds {stats} alone.
        self.assertIn('<div class="rz-character-inner">{stats}</div>', footer)
        self.assertIn('{portrait}', self.parts['statheader'])
        self.assertEqual((1, 0), (header.count('{scene}'), footer.count('{scene}')))
        self.assertEqual((1, 0), (header.count('{portrait}'), footer.count('{portrait}')))
        for part in ('popuphead', 'popupfoot'):
            self.assertNotIn('{scene}', self.parts[part], part)
            self.assertNotIn('{portrait}', self.parts[part], part)
        for part in ('scene', 'portrait', 'statportrait'):
            image = re.findall(r'<img\b[^>]*>', self.parts[part])
            # The scene has two: its blurred fill (maintenance task 68), then the picture itself.
            self.assertEqual(2 if part == 'scene' else 1, len(image), part)
            for attribute in ('src="{src}"', 'alt="{alt}"', 'width="{width}"', 'height="{height}"'):
                self.assertIn(attribute, image[-1], part)
        self.assertIn('class="rz-scene-fill"', re.findall(r'<img\b[^>]*>', self.parts['scene'])[0])
        self.assertIn('alt="" aria-hidden="true"', re.findall(r'<img\b[^>]*>', self.parts['scene'])[0])
        self.assertIn('<div class="rz-scene">', self.parts['scene'])
        self.assertIn('<span class="rz-portrait-name">{name}</span><span class="rz-portrait-race">{race}</span>', self.parts['portrait'])

    def test_the_nav_and_its_key_script(self):
        # Phase 5 task 6: the nav column is wrapped in the navstart and navend parts, which page_footer() leaves out
        # when the page has no nav to show; each item is the key badge, hidden from assistive technology, then the label.
        header = self.parts['header']
        self.assertIn('<div class="rz-columns">\n  {navstart}{navad}{nav}{navend}\n  <main class="rz-main"', header)
        self.assertNotIn('<nav', header)
        # The nav column's id is the phone tab bar's Go target (Phase 5 task 8).
        self.assertEqual('<nav class="rz-nav" id="rz-nav" aria-label="Navigation"><div class="rz-card rz-nav-panel">\n', self.parts['navstart'])
        self.assertEqual('</div></nav>\n', self.parts['navend'])
        self.assertEqual('<a href="{link}" {accesskey} class="rz-navitem nav" {popup}><span class="rz-key" aria-hidden="true">{key}</span>'
                         '<span class="rz-navlabel">{text}</span></a>\n', self.parts['navitem'])
        # No inline script in the template or from the code that fills {script}: the key map is data, the script static.
        self.assertNotIn('<script', self.text)
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text(errors='replace')
        output = (ROOT / 'lib' / 'output.php').read_text(errors='replace')
        for inline in ('onkeypress', 'keyevent', '$quickkeys[$key]="'):
            self.assertNotIn(inline, pageparts, inline)
            self.assertNotIn(inline, output, inline)
        # The map is the key script's data-rz-keys attribute (Phase 6 task 3; until then a JSON script element).
        self.assertNotIn('<script type=\\"application/json\\"', pageparts)
        self.assertIn('return "<script src=\\"".\\Resurrection\\Ui\\AssetUrl::versioned(\'assets/ui/keys.js\')."\\" defer data-rz-keys=\'".$json."\'></script>";', pageparts)
        keys = (ROOT / 'assets' / 'ui' / 'keys.js').read_text()
        self.assertTrue(keys.isascii())
        self.assertIn("document.querySelector('script[data-rz-keys]')", keys)
        self.assertIn("JSON.parse(data.getAttribute('data-rz-keys'))", keys)
        self.assertIn("document.addEventListener('keypress'", keys)
        # 1.1.2's rule: no key while typing in an input or a textarea, or with Alt or Ctrl held.
        self.assertIn("if (name === 'INPUT' || name === 'TEXTAREA' || e.altKey || e.ctrlKey) { return; }", keys)
        # Every key goes to its link in the same window; 1.1.2's 'open' and 'popup' actions went with the pop-up windows
        # (Maintenance task 99).
        self.assertIn("'go'", keys)
        for action in ("'open'", "'popup'", 'window.open'):
            self.assertNotIn(action, keys)
        for unsafe in ('eval(', 'innerHTML', 'document.write', 'new Function', 'http:', 'https:', 'import '):
            self.assertNotIn(unsafe, keys, unsafe)

    def test_the_nav_row_and_badge_styles(self):
        # Phase 5 task 6: 44px rows; hover and focus darken the row, so the badge outline keeps 3:1 or more; the badge
        # sits on the nav's own background, never --raised.
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        tokens = dict(re.findall(r'(--[a-z-]+):\s*(#[0-9A-Fa-f]{6});', (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()))

        def rule(selector):
            found = re.search(r'(?m)^' + re.escape(selector) + r'\s*\{([^}]*)\}', css)
            self.assertIsNotNone(found, selector)
            return found.group(1)

        row = rule('.rz-navitem')
        self.assertIn('min-height: var(--touch-target);', row)
        self.assertIn('width: 100%;', row)
        self.assertIn('border-radius: var(--radius-control);', row)
        fill = re.search(r'background: var\((--[a-z-]+)\)', rule('.rz-navitem:hover, .rz-navitem:focus-visible')).group(1)
        badge = rule('.rz-key')
        for value in ('width: var(--key-badge-size);', 'height: var(--key-badge-size);', 'border: 1px solid var(--input-border);',
                      'border-radius: var(--radius-badge);', 'background: transparent;', 'color: var(--accent);',
                      'font-family: var(--font-ui);', 'font-weight: var(--weight-ui-bold);', 'font-size: var(--size-small);'):
            self.assertIn(value, badge)
        self.assertNotIn('--raised', badge)
        self.assertNotIn('--raised', rule('.rz-navitem:hover, .rz-navitem:focus-visible'))
        self.assertIn('border-color: transparent;', rule('.rz-key:empty'))
        # The badge outline against every fill it sits on: the nav card and the hovered or focused row.
        self.assertEqual('--ground', fill)
        for behind, expected in (('--panel', 3.05), ('--ground', 3.37)):
            ratio = contrast(tokens['--input-border'], tokens[behind])
            self.assertGreaterEqual(ratio, 3.0, behind)
            self.assertEqual(expected, round(ratio, 2), behind)
        # The key and the label stay readable on the row fill.
        self.assertGreaterEqual(contrast(tokens['--accent'], tokens[fill]), 4.5)
        self.assertGreaterEqual(contrast(tokens['--text'], tokens[fill]), 4.5)

    def test_the_phone_tab_bar(self):
        # Phase 5 task 8: the tab bar is in the page footer only, after the footer, never in a popup; each tab an anchor on
        # the page (forced navigation stays whole: no tab is a link to another page). The targets: the nav column, the
        # character panel, the commentary's anchor and the More section, each id in the template or the code once.
        footer = self.parts['footer']
        self.assertEqual(1, self.text.count('{tabbar}'))
        self.assertIn('</footer>\n{tabbar}\n</body>', footer)
        self.assertEqual('<nav class="rz-tabbar" aria-label="Sections">{tabs}</nav>\n', self.parts['tabbar'])
        self.assertEqual('<a class="rz-tab" href="#{target}">{label}</a>\n', self.parts['tab'])
        self.assertEqual(['#{target}'], re.findall(r'href="([^"]*)"', self.parts['tabbar'] + self.parts['tab']))
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text(errors='replace')
        function = pageparts[pageparts.index('function resurrection_tabbar_html('):]
        function = function[:function.index('\n}\n')]
        self.assertEqual([('rz-nav', 'Go'), ('rz-character', 'Character'), ('rz-talk', 'Talk'), ('rz-more', 'More')],
                         re.findall(r'\$tabs\["([a-z-]+)"\] = "([A-Za-z]+)";', function))
        # Go only with the nav column, Character only signed in, Talk only once commentary rendered, More always.
        self.assertIn('if ($navs) $tabs["rz-nav"] = "Go";', function)
        self.assertIn('if (!empty($session[\'loggedin\']) && !empty($session[\'user\'][\'loggedin\'])) $tabs["rz-character"] = "Character";', function)
        self.assertIn('if (!empty($resurrection_talk)) $tabs["rz-talk"] = "Talk";', function)
        # Not on an operator page. (Until Phase 5 task 15 nor in a template without the parts, the 1.1.2 skins; the one
        # template has them, checked above.)
        self.assertNotIn('isset($template', function)
        self.assertIn('if (resurrection_page_kind() === \\Resurrection\\Ui\\Art::OPERATOR) return "";', function)
        # Nor on a staff page, in the staff shell (Maintenance task 13): its Menu is at the top of the page.
        self.assertIn('$footer=str_replace("{tabbar}",$shell ? "" : resurrection_tabbar_html($navcolumn[0] !== ""),$footer);', pageparts)
        self.assertEqual(1, self.parts['navstart'].count('id="rz-nav"'))
        self.assertEqual(1, footer.count('<aside class="rz-character" id="rz-character"'))
        self.assertEqual(1, footer.count('<section class="rz-more" id="rz-more" aria-label="More">'))
        self.assertIn('return "<span class=\\"rz-talk\\" id=\\"rz-talk\\"></span>";', pageparts)
        for target in ('rz-nav', 'rz-character', 'rz-more', 'rz-talk'):
            self.assertEqual(0, sum(self.parts[part].count(f'id="{target}"') for part in ('header', 'popuphead', 'popupfoot')), target)
        # Talk: the anchor is printed by viewcommentary() only, after its check that the commentary is not blocked.
        calls = {}
        for name, text in tracked_php().items():
            for line in text.splitlines():
                if 'resurrection_talk_anchor()' in line and not re.match(r'\s*(\*|//|/\*\*)', line) and 'function resurrection_talk_anchor()' not in line:
                    calls.setdefault(name, []).append(line.strip())
        self.assertEqual({'lib/commentary.php': ['rawoutput(resurrection_talk_anchor());']}, calls)
        commentary = (ROOT / 'lib' / 'commentary.php').read_text(errors='replace')
        view = commentary[commentary.index('function viewcommentary('):]
        self.assertLess(view.index("blockcommentarea"), view.index('rawoutput(resurrection_talk_anchor());'))
        # The More section: MoTD, Petition for Help, and Credits where allowed (the footer's {credits}, filled by the same
        # rule), after the columns.
        self.assertIn('<div class="rz-more-links">{motd}{petition}{credits}</div>', footer)
        self.assertLess(footer.index('</aside>'), footer.index('<section class="rz-more"'))
        self.assertLess(footer.index('<section class="rz-more"'), footer.index('<footer'))
        # Popups: none of the phone's pieces.
        for part in ('popuphead', 'popupfoot'):
            for piece in ('{tabbar}', '{phonehead}', 'rz-more', 'rz-tab'):
                self.assertNotIn(piece, self.parts[part], f'{part}: {piece}')
        # The script that marks the current tab: static, ASCII, no unsafe calls.
        self.assertIn('"<script src=\\"".\\Resurrection\\Ui\\AssetUrl::versioned(\'assets/ui/tabs.js\')."\\" defer></script>"', function)
        tabs = (ROOT / 'assets' / 'ui' / 'tabs.js').read_text()
        self.assertTrue(tabs.isascii())
        for unsafe in ('eval(', 'innerHTML', 'document.write', 'new Function', 'http:', 'https:', 'import ', 'location.'):
            self.assertNotIn(unsafe, tabs, unsafe)

    def test_the_banner_is_the_header_wordmark(self):
        # Maintenance task 144 (issue #232): the banner replaces the text wordmark in the page header, the
        # popup header and both of the safe frame's. One image in two sizes (srcset), its width and height set so the
        # page does not shift, the game's name and subtitle as its alt text, and both files really there.
        one, two = ASSETS / 'brand' / 'banner.webp', ASSETS / 'brand' / 'banner-2x.webp'
        self.assertEqual((287, 88), webp_size(one))
        self.assertEqual((574, 176), webp_size(two))
        self.assertLess(one.stat().st_size, 40 * 1024)
        self.assertLess(two.stat().st_size, 100 * 1024)
        self.assertEqual('<div class="rz-wordmark">\n   <img src="assets/brand/banner.webp" '
                         'srcset="assets/brand/banner.webp 1x, assets/brand/banner-2x.webp 2x" width="287" height="88" '
                         'alt="Legend of the Green Dragon: Resurrection Enhanced">\n  </div>', BANNER_DIV)
        frame_source = (ROOT / 'src' / 'Ui' / 'SafeFrame.php').read_text()
        for name, text in (('the template', self.text), ('the safe frame', frame_source)):
            self.assertEqual(2, text.count('<div class="rz-wordmark">'), name)
            self.assertEqual(2, text.count(BANNER_DIV), name)
            self.assertEqual(2, text.count('alt="Legend of the Green Dragon: Resurrection Enhanced"'), name)
            self.assertNotIn('rz-wordmark-title', text, name)
            self.assertNotIn('rz-wordmark-sub', text, name)
        # Every frame and popup header has it: the main and popup header parts of each.
        frame = parts(re.search(r"private const string TEMPLATE = <<<'HTML'\n(.*?)\nHTML;\n", frame_source, re.S).group(1))
        for name, source in (('template', self.parts), ('frame', frame)):
            self.assertIn(BANNER_DIV, source['header'], name)
            self.assertIn(BANNER_DIV, source['popuphead'], name)
        # The stylesheet sizes it from the two tokens, the phone's below the phone breakpoint, and the old text rules
        # and tokens are gone.
        css = (ASSETS / 'ui' / 'resurrection.css').read_text()
        tokens = (ASSETS / 'ui' / 'tokens.css').read_text()
        self.assertIn('\n.rz-wordmark img {\n  display: block;\n  width: auto;\n  height: var(--height-banner);\n'
                      '  max-width: 100%;', css)
        self.assertIn('\n  .rz-wordmark img { height: var(--height-banner-phone); }\n', media_block(css, '600px'))
        self.assertRegex(tokens, r'--height-banner: 88px;')
        self.assertRegex(tokens, r'--height-banner-phone: 72px;')
        for gone in ('rz-wordmark-title', 'rz-wordmark-sub', '--size-wordmark', '--tracking-wordmark'):
            self.assertNotIn(gone, css + tokens, gone)
        # At the phone height the banner is as wide as the spec says, narrow enough for a 320px screen with its padding.
        self.assertLessEqual(72 * 287 / 88, 320 - 2 * 16)

    def test_the_phone_header(self):
        # Phase 5 task 8: the compact character header is in the page header, signed in only; the stylesheet hides the
        # header's banner row when it is there. Signed out the banner stays.
        header = self.parts['header']
        self.assertEqual(1, self.text.count('{phonehead}'))
        self.assertIn('</div>\n {phonehead}\n</header>', header)
        self.assertIn(BANNER_DIV, header)
        head = self.parts['phonehead']
        for piece in ('<p class="rz-phonehead-name">{name}</p>', '<p class="rz-phonehead-sub">{subtitle}</p>',
                      '<div class="rz-phonehead-mail">{mail}</div>', '<div class="rz-phonehead-bars">{bars}</div>'):
            self.assertIn(piece, head)
        self.assertLess(head.index('{portrait}'), head.index('{name}'))
        # The fill's width is a class, rz-fill-0 to rz-fill-100 (Phase 6 task 3; until then an inline width).
        self.assertIn('<div class="rz-phonebar-fill rz-fill-{percent}"></div>', self.parts['phonebar'])
        self.assertNotIn('style=', self.text)
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text(errors='replace')
        self.assertIn('if (empty($session[\'user\'][\'loggedin\']) || empty($session[\'loggedin\'])) return "";', pageparts)

    def test_the_phone_styles(self):
        # Phase 5 task 8: the phone's pieces are hidden until the phone breakpoint; below 900px the content comes first,
        # then the navs, then the character panel; below 600px the tab bar is fixed to the bottom with its 52px tabs, and
        # the page is padded by the bar's height, its 1px border and the safe area, so the footer is never under it.
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        self.assertIn('\n.rz-phonehead, .rz-more, .rz-tabbar { display: none; }\n', css)
        stack, phone = media_block(css, '900px'), media_block(css, '600px')
        order = {name: int(value) for name, value in re.findall(r'\.rz-(main|nav|character) \{ order: (\d+); \}', stack)}
        self.assertEqual({'main': 1, 'nav': 2, 'character': 3}, order)
        outside = css.replace(stack, '').replace(phone, '')
        for selector in ('.rz-tabbar {', '.rz-tab {', '.rz-phonehead {', '.rz-more {'):
            self.assertNotIn('\n' + selector, outside, selector)
            self.assertIn('\n  ' + selector, phone, selector)
        bar = re.search(r'\n  \.rz-tabbar \{([^}]*)\}', phone).group(1)
        for value in ('display: flex;', 'position: fixed;', 'bottom: 0;', 'padding-bottom: env(safe-area-inset-bottom);',
                      'background: var(--header);', 'border-top: 1px solid var(--border);'):
            self.assertIn(value, bar)
        tab = re.search(r'\n  \.rz-tab \{([^}]*)\}', phone).group(1)
        for value in ('flex: 1 1 0;', 'min-height: var(--tab-height);', 'font-weight: var(--weight-ui-bold);'):
            self.assertIn(value, tab)
        self.assertIn('.rz-tab:hover, .rz-tab-current { color: var(--accent); }', phone)
        self.assertIn('.rz-page:has(.rz-tabbar) { padding-bottom: calc(var(--tab-height) + 1px + env(safe-area-inset-bottom)); }', phone)
        self.assertIn('.rz-header:has(.rz-phonehead) .rz-header-inner { display: none; }', phone)
        tile = re.search(r'\n  \.rz-navitem \{([^}]*)\}', phone).group(1)
        for value in ('min-height: var(--nav-tile-height);', 'background: var(--panel);', 'border: 1px solid var(--border);',
                      'border-radius: var(--radius-control);'):
            self.assertIn(value, tile)
        self.assertIn('.rz-navitem .rz-key { display: none; }', phone)
        self.assertIn('.rz-content table { display: block; max-width: 100%; overflow-x: auto; }', phone)

    def test_the_staff_shell_menu_and_phone_width(self):
        """Maintenance task 13, TESTS 8: the markup and the stylesheet rules the staff shell's phone layout rests on. The
        side navigation is a details element whose summary is the Menu, so it opens with no script, with the labelled
        navigation inside it; the page's own links are a "This page" navigation, labelled by its heading, above the
        content; the header has the Staff mark and the body its class; no part of the shell has a script, an event
        handler or a style attribute, and the safe frame has the same parts. The Menu is a full tap target; on a desktop
        the navigation shows with the Menu closed where the browser can (::details-content), and the Menu stays as the
        way in where it cannot; below 900px the Menu is at the top, full width; below 600px the open Menu's entries are
        tiles and the This page links two columns that shrink to fit; no rule of the shell sets a width that could be
        wider than the screen. The pages themselves, at 390 x 844 with scripts off (none wider than the screen, the Menu
        opening and its entries working), are checked in a browser by tests/browser/staff_shell.py: CI runs no browser,
        so that is a local check, its result in docs/MAINT13-20261202.md."""
        p = self.parts
        self.assertEqual('<div class="rz-staffside"><details class="rz-staffmenu"><summary class="rz-staffmenu-toggle">'
                         '<span class="rz-staffmenu-label">{menu}</span></summary><nav class="rz-staffnav" id="rz-staffnav" aria-label="{label}">\n',
                         p['staffnavstart'])
        self.assertEqual('</nav></details></div>\n', p['staffnavend'])
        self.assertEqual('<h2 class="rz-staffnav-head">{title}</h2>\n', p['staffnavhead'])
        self.assertEqual('<h3 class="rz-staffnav-sub">{title}</h3>\n', p['staffnavsub'])
        self.assertEqual('<div class="rz-staffnav-back">{item}</div>\n', p['staffback'])
        self.assertEqual('<span class="rz-staffmark">{text}</span>\n', p['staffmark'])
        self.assertEqual('<nav class="rz-pagenav" aria-labelledby="rz-pagenav-head"><h2 class="rz-pagenav-head" id="rz-pagenav-head">{title}</h2>'
                         '<div class="rz-pagenav-links">{navs}</div></nav>\n', p['pagenav'])
        header = p['header']
        self.assertIn('<body class="rz-page{bodyclass}">\n<a class="rz-skip" href="#rz-content">Skip to content</a>\n', header)
        self.assertIn(BANNER_DIV + '{staffmark}\n  <div class="rz-header-portrait">', header)
        self.assertIn('<main class="rz-main" id="rz-content">\n   <h1 class="rz-title">{title}</h1>\n   {pagenav}<div class="rz-card rz-content">', header)
        # The side navigation goes where the game's navigation goes: page_footer() fills {navstart} and {navend} with it.
        self.assertIn('{navstart}{navad}{nav}{navend}', header)
        frame_source = (ROOT / 'src' / 'Ui' / 'SafeFrame.php').read_text()
        frame = parts(re.search(r"private const string TEMPLATE = <<<'HTML'\n(.*?)\nHTML;\n", frame_source, re.S).group(1))
        for name in ('staffmark', 'staffnavstart', 'staffnavend', 'staffnavhead', 'staffnavsub', 'staffback', 'pagenav'):
            self.assertNotRegex(p[name], r'<script|\son[a-z]+=|style=', name)
            self.assertEqual(p[name], frame[name], name)
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        toggle = re.search(r'\n\.rz-staffmenu-toggle \{([^}]*)\}', css).group(1)
        for value in ('display: flex;', 'min-height: var(--touch-target);', 'cursor: pointer;', 'list-style: none;'):
            self.assertIn(value, toggle)
        self.assertIn('\n.rz-staffmenu-toggle::-webkit-details-marker { display: none; }\n', css)
        self.assertIn('\n@supports selector(::details-content) {\n  @media (min-width: 901px) {\n    .rz-staffmenu-toggle { display: none; }\n'
                      '    .rz-staffmenu::details-content { display: block; content-visibility: visible; }\n  }\n}\n', css)
        self.assertIn('\n.rz-staffside { flex: 1 1 var(--width-nav-min); max-width: var(--width-nav-max); min-width: 0; }\n', css)
        stack, phone = media_block(css, '900px'), media_block(css, '600px')
        self.assertIn('\n  .rz-staffside { flex: 1 1 100%; max-width: none; order: 0; }\n', stack)
        for rule in ('.rz-staffnav .rz-navitem { min-height: var(--nav-tile-height); background: none; border: 0; }',
                     '.rz-pagenav-links { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }',
                     '.rz-pagenav .rz-navitem { width: 100%; }'):
            self.assertIn('\n  ' + rule + '\n', phone)
        self.assertIn('\n.rz-pagenav .rz-navitem { width: auto; max-width: 100%;', css)
        # No rule of the shell sets a width of its own in pixels beyond the chevron's 8px.
        shell = re.findall(r'(?m)^ *([^{}\n]*\.rz-(?:staff|pagenav)[^{}\n]*)\{([^}]*)\}', css)
        self.assertGreater(len(shell), 20)
        for selector, block in shell:
            for width in re.findall(r'(?<![-a-z])(?:min-|max-)?width:\s*([0-9.]+px)', block):
                self.assertEqual('8px', width, selector)

    def test_page_and_popup_heads(self):
        for part in ('header', 'popuphead'):
            head = self.parts[part]
            # The page starts with the doctype: nothing, not even a newline, before it.
            self.assertTrue(head.startswith('<!DOCTYPE html>\n<html lang="en">\n<head>\n'), part)
            self.assertIn('<meta name="viewport" content="width=device-width, initial-scale=1">', head)
            self.assertIn('<link rel="stylesheet" href="assets/ui/resurrection.css">', head)
            self.assertEqual(2, head.count('{title}'), part)
        for part in ('footer', 'popupfoot'):
            self.assertTrue(self.parts[part].endswith('</body>\n</html>\n'), part)

    def test_ascii_only(self):
        # Pages are sent in the game's charset setting (iso-8859-1 by default): the template stays ASCII, with entities.
        self.assertTrue(TEMPLATE.read_bytes().isascii())

    def test_the_stylesheet_and_what_it_loads(self):
        for href in re.findall(r'<link[^>]*href="([^"]+)"', self.text):
            self.assertTrue((ROOT / href).is_file(), href)
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        # Each import carries its file's version (Phase 6 task 18, N1; scripts/asset-versions.py).
        self.assertEqual(['fonts.css', 'tokens.css'], re.findall(r"@import url\('([^'?]+)\?v=[0-9a-f]{12}'\);", css))
        for name in ('fonts.css', 'tokens.css'):
            self.assertTrue((ROOT / 'assets' / 'ui' / name).is_file(), name)
        self.assertTrue(css.isascii())
        # The breakpoints are literals equal to their tokens (a custom property cannot be used in a media query).
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        for token, width in (('--breakpoint-stack', '900px'), ('--breakpoint-phone', '600px')):
            self.assertIn(f'{token}: {width};', tokens)
            self.assertIn(f'@media (max-width: {width})', css)

    def test_it_is_the_one_template(self):
        # Phase 5 task 15: prepare_template() and loadtemplate() load templates/resurrection.htm and nothing else (1.1.2
        # chose a skin by its template cookie, then the defaultskin setting, then jade.htm; tasks 3 to 14 by the same,
        # with resurrection.htm the default). Until the Phase 5 close-out the fallback for a template with errors was the
        # same file; it is the built-in safe frame now (test_safe_frame.py), and a missing file is never loaded.
        template = (ROOT / 'lib' / 'template.php').read_text()
        self.assertIn('$templatename="resurrection.htm";', template)
        self.assertIn('$template = $readable ? loadtemplate($templatename) : array();', template)
        self.assertIn('$template=\\Resurrection\\Ui\\SafeFrame::parts();', template)
        self.assertNotIn('loadtemplate("', template)
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text(errors='replace')
        self.assertIn('$fulltemplate = file_get_contents("templates/resurrection.htm");', pageparts)
        for name in ('lib/template.php', 'lib/pageparts.php', 'home.php', 'prefs.php', 'lib/installer/installer_default_settings.php'):
            source = code(name)
            for gone in ('defaultskin', 'homeskinselect', "_COOKIE['template']", '"jade.htm"'):
                self.assertNotIn(gone, source, f'{name}: {gone}')
        self.assertEqual([TEMPLATE], sorted((ROOT / 'templates').glob('*.htm')))


def code(name):
    """A PHP file's text without its comments (the comments that tell a removal's history may name what was removed)."""
    text = (ROOT / name).read_text(errors='replace')
    text = re.sub(r'/\*.*?\*/', '', text, flags=re.S)
    return re.sub(r'(?m)(^|[ \t;{}])(//|#).*$', r'\1', text)


class TemplatePartsReaderTests(unittest.TestCase):
    """The readers themselves."""

    def test_parts_split_like_loadtemplate(self):
        self.assertEqual({'a': 'one\n', 'b': '<p>{x}</p>'}, parts('<!--!a-->one\n<!--!b--><p>{x}</p>'))

    def test_the_xor_tag_is_copyright(self):
        self.assertEqual('copyright', xor_tag((ROOT / 'common.php').read_text()))

    def test_contrast(self):
        self.assertEqual(21.0, round(contrast('#FFFFFF', '#000000'), 2))
        self.assertEqual(13.99, round(contrast('#ECE4D4', '#1B1814'), 2))

    def test_tags_match_the_clean_up(self):
        self.assertEqual(['a', 'b'], tags('{a} { not a tag } {b}\n{\nno}'))


if __name__ == '__main__':
    unittest.main()
