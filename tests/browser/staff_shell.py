#!/usr/bin/env python3
"""The staff shell at phone width with scripts off (Maintenance task 13, TESTS 8; docs/MAINT13-20261202.md).

At 390 x 844 with JavaScript off, every staff page an administrator reaches by links from Staff home is no wider than
the screen and is in the shell, its Menu closed (a 44 px tap target) with the navigation inside it hidden; the Menu
opens with a tap and its entries work (Staff home, then Settings, then Back to the game, by the real links); and at
1440 x 900 Staff home shows its navigation with the Menu closed. tests/tooling/test_ui_template.py checks the markup
and the stylesheet rules this rests on.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. It needs what tests/browser/tap_targets.py needs (Node with Playwright and its Chromium on
NODE_PATH, `php` on PATH, an empty disposable database named by RESURRECTION_TEST_DB_HOST, _USER, _PASSWORD and _NAME)
and uses its harness: a copy of the tree installed with the recommended modules, its crawl accounts and content,
served with `php -S` (tests/browser/staff-shell.js does the crawl).

    python3 tests/browser/staff_shell.py [--tree DIR] [--out FILE] [--results FILE]

Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import json
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'staff-shell.js'
WIDTH = 390
# The crawl's administrator is the installer's, which lacks the translator flag: with it, the crawl reaches every staff
# page of the inventory, Untranslated texts too.
SEED = 'db_query("UPDATE accounts SET superuser=superuser|? WHERE login=\'CrawlAdmin\'", true, [SU_IS_TRANSLATOR]);\n'
# Pages of the staff scripts that are not in the shell by design: none. (Popups, the MoTD window and the translator
# tool, are not staff scripts here.)


def check(result):
    failures = []
    pages = result['pages']
    errors = [p for p in pages if 'error' in p]
    shown = [p for p in pages if 'error' not in p]
    wide = [p for p in shown if p['scrollWidth'] > WIDTH]
    outside = [p for p in shown if not p['staff']]
    menu = [p for p in shown if p['staff'] and not (p['open'] is False and p['summary'] and p['summary']['shown'] and p['summary']['h'] >= 44
                                                    and p['entriesShown'] == 0 and p['entries'] > 0)]
    print(f"at {WIDTH} x 844, scripts off: staff pages {len(shown)}, widest {max((p['scrollWidth'] for p in shown), default=0)} px; "
          f"wider than the screen: {len(wide)}; not in the shell: {len(outside)}; Menu not closed or not a 44 px target: {len(menu)}; "
          f"not loaded: {len(errors)}")
    for label, found in (('wider than the screen', wide), ('not in the shell', outside), ('the Menu', menu), ('not loaded', errors)):
        for p in found:
            failures.append(f"{label}: {p['path']} {json.dumps({k: p.get(k) for k in ('final', 'title', 'scrollWidth', 'open', 'summary', 'error')})}")
    for step in result['menu']:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']} ({step['url']}, scroll width {step['scrollWidth']})")
        if not step['ok']:
            failures.append(f"the Menu: {step['step']}")
    if len(result['menu']) != 7:
        failures.append(f"the Menu: {len(result['menu'])} of 7 steps ran")
    desktop = result['desktop']
    print(f"  {'ok ' if desktop['ok'] else 'FAIL'} at 1440 x 900, Staff home shows its {desktop['entriesShown']} entries with the Menu closed")
    if not desktop['ok']:
        failures.append('the desktop: ' + json.dumps(desktop))
    for line in failures:
        print('  ' + line)
    return 1 if failures else 0


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--results', default=None, help='check a saved crawl instead of crawling')
    args = parser.parse_args()
    if args.results:
        result = json.loads(Path(args.results).read_text())
    else:
        out = args.out or os.path.join(tempfile.gettempdir(), 'rz-staff-shell.json')
        result = tap_targets.crawl(Path(args.tree).resolve(), WIDTH, out, crawler=CRAWLER, seed=SEED)
        print(f'crawl saved to {out}')
    sys.exit(check(result))


if __name__ == '__main__':
    main()
