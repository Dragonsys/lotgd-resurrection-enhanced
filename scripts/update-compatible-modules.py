#!/usr/bin/env python3
"""Copies Dragonsys/lotgd-modules's compatible module list into this game, for a release (maintenance task 53).

lotgd-modules publishes compatible-modules.json, the modules outside the bundled ones that may be installed: each tested
version, the commit it was tested at, the oldest game version it works with (min_game) and the SHA-256 of each of its
PHP files. It is rebuilt there each time modules are marked tested. This game keeps a copy in lib/, taken only when a
release is made, from a named commit:

    python3 scripts/update-compatible-modules.py <commit>
    python3 scripts/update-compatible-modules.py <commit> --from /path/to/lotgd-modules
    python3 scripts/update-compatible-modules.py --check

<commit> is the full 40-hex lotgd-modules commit. The file is read from GitHub at that commit, or with --from from a
local checkout (`git show <commit>:compatible-modules.json`). It must pass the game's own check
(resurrection_compatible_list_parse() in lib/module_compatibility.php, run in PHP), or nothing is written. Then
lib/compatible-modules.json is the file byte for byte, and lib/compatible-modules.lock records the repository, the
commit and the file's SHA-256. --check only verifies that lib/compatible-modules.json still matches its lock.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
LIST = ROOT / 'lib' / 'compatible-modules.json'
LOCK = ROOT / 'lib' / 'compatible-modules.lock'
REPOSITORY = 'Dragonsys/lotgd-modules'
RAW = 'https://raw.githubusercontent.com/' + REPOSITORY + '/{commit}/compatible-modules.json'
COMMIT = re.compile(r'\A[0-9a-f]{40}\Z')
CHECK = r"""
define('RESURRECTION_ENTRY', true);
chdir($argv[1]);
require 'vendor/autoload.php';
require 'lib/module_compatibility.php';
$list = resurrection_compatible_list_parse(stream_get_contents(STDIN), $argv[2]);
if ($list === null) { fwrite(STDERR, "The list breaks a rule of format 1.\n"); exit(1); }
echo json_encode((object)array_map(static fn (array $versions): array => array_column($versions, 'version'), $list), JSON_THROW_ON_ERROR);
"""


def read_lock():
    """{'repository', 'commit', 'sha256'} from lib/compatible-modules.lock."""
    fields = {}
    for line in LOCK.read_text(encoding='utf-8').splitlines():
        if line and not line.startswith('#'):
            key, _, value = line.partition(' ')
            fields[key] = value
    return fields


def lock_text(commit, digest):
    return ('# The compatible module list in lib/compatible-modules.json, copied by scripts/update-compatible-modules.py.\n'
            '# Do not edit by hand: run the script again with a newer lotgd-modules commit instead.\n'
            f'repository {REPOSITORY}\ncommit {commit}\nsha256 {digest}\n')


def fetch(commit, checkout):
    if checkout:
        return subprocess.run(['git', '-C', str(checkout), 'show', f'{commit}:compatible-modules.json'],
                              capture_output=True, check=True).stdout
    with urllib.request.urlopen(RAW.format(commit=commit), timeout=60) as response:
        return response.read()


def game_versions(data):
    """The list as this game would use it, {module: [versions]}, or an exit when it is refused."""
    version = re.search(r"CURRENT = '([^']+)'", (ROOT / 'src' / 'Version.php').read_text(encoding='utf-8')).group(1)
    result = subprocess.run(['php', '-r', CHECK, '--', str(ROOT), version], input=data, capture_output=True)
    if result.returncode != 0:
        raise SystemExit('Refused: ' + (result.stderr.decode() or result.stdout.decode()).strip())
    return json.loads(result.stdout)


def check():
    lock = read_lock()
    digest = hashlib.sha256(LIST.read_bytes()).hexdigest()
    if lock.get('repository') != REPOSITORY or not COMMIT.match(lock.get('commit', '')) or lock.get('sha256') != digest:
        raise SystemExit('lib/compatible-modules.json does not match lib/compatible-modules.lock')
    game_versions(LIST.read_bytes())
    print(f"lib/compatible-modules.json matches {REPOSITORY} at {lock['commit']}")


def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument('commit', nargs='?', help='the full lotgd-modules commit to copy the list from')
    parser.add_argument('--from', dest='checkout', type=Path, help='a local lotgd-modules checkout to read it from')
    parser.add_argument('--check', action='store_true', help='only verify the copy against its lock')
    options = parser.parse_args()
    if options.check:
        return check()
    if not options.commit or not COMMIT.match(options.commit):
        raise SystemExit('Give the full 40-hex lotgd-modules commit')
    data = fetch(options.commit, options.checkout)
    new = game_versions(data)
    old = game_versions(LIST.read_bytes()) if LIST.exists() else {}
    LIST.write_bytes(data)
    LOCK.write_text(lock_text(options.commit, hashlib.sha256(data).hexdigest()), encoding='utf-8')
    added = sorted(set(new) - set(old))
    removed = sorted(set(old) - set(new))
    changed = sorted(m for m in set(new) & set(old) if new[m] != old[m])
    print(f'Copied {REPOSITORY} at {options.commit}: {len(new)} modules, {sum(map(len, new.values()))} versions this game uses.')
    for label, names in (('Added', added), ('Removed', removed), ('Changed versions', changed)):
        if names:
            print(f'{label} ({len(names)}): ' + ', '.join(names))


if __name__ == '__main__':
    sys.exit(main())
