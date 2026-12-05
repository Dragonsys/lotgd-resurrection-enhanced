#!/usr/bin/env python3
"""A developer's "Special event triggers" table, laid out (maintenance task 22d, TESTS 4; docs/MAINT22D-20261205.md).

In each of the five places that list the triggers (the forest, the village, the gardens, the inn and the graveyard),
every row of the table is in line: the middle of each chance cell's text is the middle of the row's button, or of the
event's name and its note where an inactive secured event has no button (findgold, turned off for the check), within
2 px, at 1440 x 900 and at 390 x 844. At a7f5775 the chances sat at the top of each row, beside the 44px button.
tests/tooling/test_ui_forms.py checks the stylesheet rule and the table's class this rests on, and
tests/tooling/test_event_triggers_http.py the class in all five places.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. It needs what tests/browser/tap_targets.py needs (Node with Playwright and its Chromium on
NODE_PATH, `php` on PATH, an empty disposable database named by RESURRECTION_TEST_DB_HOST, _USER, _PASSWORD and _NAME)
and uses its harness: a copy of the tree installed with the recommended modules, its crawl accounts and content, served
with `php -S`. Its own seed, in that copy only: a test-only module whose event is listed in the four places no bundled
module has one (as test_event_triggers_http.py's fixture), findgold turned off, and the Developer and Manage modules
flags for the dead crawl account, who opens the graveyard (the installer's administrator, who has both, opens the rest).
tests/browser/event-triggers.js does the measuring; with --shots it also saves the forest's table at 1440, at a device
scale factor of 2.

    python3 tests/browser/event_triggers.py [--tree DIR] [--out FILE] [--results FILE] [--shots DIR]

Exit 0: every row is in line; 1: a row is not, or a place shows no table; 2: it cannot run.
"""

import argparse
import json
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'event-triggers.js'
PLACES = ['forest', 'village', 'gardens', 'inn', 'graveyard']
TOLERANCE = 2.0
SEED = r'''
// The event-trigger layout check (tests/browser/event_triggers.py), in this copy only: a test-only module whose event is
// listed in the four places no bundled module has one, findgold off, and the dead crawl account a developer who manages
// modules, for the graveyard.
file_put_contents("modules/rztriggerfixture.php", '<?php
function rztriggerfixture_getmoduleinfo() { return ["name" => "Event trigger fixture", "version" => "1.0", "author" => "Tests", "category" => "Tests", "download" => ""]; }
function rztriggerfixture_install() { return true; }
function rztriggerfixture_uninstall() { return true; }
function rztriggerfixture_runevent($type, $link) { output("The fixture event begins in %s.", $type); }
');
db_query("INSERT INTO modules (modulename,active,version) VALUES ('rztriggerfixture',1,'1.0')");
foreach (["village","gardens","inn","graveyard"] as $place)
  db_query("INSERT INTO module_event_hooks (event_type,modulename,event_chance) VALUES (?,?,?)", true, [$place,"rztriggerfixture","return 0;"]);
db_query("UPDATE modules SET active=0 WHERE modulename='findgold'");
db_query("UPDATE accounts SET superuser=superuser|? WHERE login='CrawlDead'", true, [SU_DEVELOPER | SU_MANAGE_MODULES]);
'''


def check(result):
    failures = []
    for width in ('1440', '390'):
        for place in PLACES:
            found = result.get(width, {}).get(place)
            if not found or 'error' in found:
                failures.append(f'{width} {place}: not measured: {json.dumps(found)[:300]}')
                continue
            rows = found['rows']
            if not rows:
                failures.append(f'{width} {place}: no "Special event triggers" table ({found.get("url")})')
                continue
            worst = max(max(abs(d) for d in row['offsets']) for row in rows)
            off = [row for row in rows if not row['button']]
            print(f"  {width} x {found['height']} {place}: {len(rows)} rows, {len(off)} without a button "
                  f"({', '.join(r['name'] + ' [' + r['note'] + ']' for r in off) or 'none'}); largest offset {worst:.1f} px; "
                  f"class {found['cls']!r}")
            for row in rows:
                if any(abs(d) > TOLERANCE for d in row['offsets']):
                    failures.append(f"{width} {place}: {row['name']} is out of line: anchor middle {row['anchor']}, "
                                    f"cell middles {row['cells']}, offsets {row['offsets']}")
            if place == 'forest' and not any(r['name'] == 'findgold' and r['note'] for r in off):
                failures.append(f'{width} forest: findgold is not marked turned off without a button')
    for line in failures:
        print('  ' + line)
    print('every row in line' if not failures else f'{len(failures)} finding(s)')
    return 1 if failures else 0


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--results', default=None, help='check a saved run instead of measuring')
    parser.add_argument('--shots', default=None, help='save the forest table at 1440 (device scale factor 2) in this folder')
    args = parser.parse_args()
    if args.results:
        result = json.loads(Path(args.results).read_text())
    else:
        out = args.out or os.path.join(tempfile.gettempdir(), 'rz-event-triggers.json')
        if args.shots:
            Path(args.shots).mkdir(parents=True, exist_ok=True)
            os.environ['RZ_EVENT_SHOTS'] = str(Path(args.shots).resolve())
        result = tap_targets.crawl(Path(args.tree).resolve(), 1440, out, crawler=CRAWLER, seed=SEED)
        print(f'results saved to {out}')
    sys.exit(check(result))


if __name__ == '__main__':
    main()
