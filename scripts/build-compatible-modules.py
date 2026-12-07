#!/usr/bin/env python3
"""Builds lib/compatible_modules.php, the list of modules outside the 24 bundled ones that may be installed.

The list comes from a checkout of Dragonsys/lotgd-modules: every module its docs/README.md marks as converted and
tested for Resurrection (the Conversion column is a tick) and not bundled with Resurrection (the Resurrection column is
a cross). For each one it records the version its file declares and the SHA-256 of every PHP file the module ships, at
the path the file has in a game folder:

- converted/<m>/<m>.php is modules/<m>.php
- converted/<m>/lib/<f>.php is modules/lib/<f>.php
- converted/<m>/<m>/<...>.php is modules/<m>/<...>.php

A file is hashed with CRLF line ends read as LF, so a copy saved with either line end matches. The module manager
installs, activates, reinstalls or uninstalls such a module only when every listed file of one listed version is in
the game folder with that hash (lib/module_compatibility.php), and it checks the files before any of them is loaded.

A version already in the list stays, with the commit it was tested at, while its module is still on the tested list:
a host running an earlier tested version can still install it. Pass --replace to keep only the checkout's versions.

    python3 scripts/build-compatible-modules.py /path/to/lotgd-modules
    python3 scripts/build-compatible-modules.py /path/to/lotgd-modules --check

The checkout must be clean, so the commit named in the list is the code that was hashed.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / 'lib' / 'compatible_modules.php'
REPOSITORY = 'Dragonsys/lotgd-modules'
ROW = re.compile(r'^\| ❌ \| [^|]* \| ✅ \| \[[^\]]*\]\(modules/([A-Za-z][A-Za-z0-9_]*)\.md\)')
VERSION = re.compile(r'''["']version["']\s*=>\s*["']([^"']+)["']''')


def fingerprint(path):
    return hashlib.sha256(path.read_bytes().replace(b'\r\n', b'\n')).hexdigest()


def bundled():
    source = (ROOT / 'lib' / 'installer' / 'bundled_modules.php').read_text(encoding='utf-8')
    body = re.search(r'function resurrection_bundled_modules\(\): array \{\s*return \[(.*?)\];', source, re.S)
    return set(re.findall(r"'([A-Za-z0-9_]+)'", body.group(1)))


def module_files(converted, module):
    """Every PHP file the module ships, by its path in a game folder."""
    base = converted / module
    files = {}
    for path in sorted(base.rglob('*.php')):
        relative = path.relative_to(base).as_posix()
        if relative == module + '.php':
            target = 'modules/' + relative
        elif re.fullmatch(r'lib/[^/]+\.php', relative):
            target = 'modules/' + relative
        elif relative.startswith(module + '/'):
            target = 'modules/' + relative
        else:
            raise SystemExit(f'{module}: {relative} has no place in a game folder')
        files[target] = fingerprint(path)
    if 'modules/' + module + '.php' not in files:
        raise SystemExit(f'{module}: no converted/{module}/{module}.php')
    return files


def read_checkout(checkout, skip):
    status = subprocess.run(['git', '-C', str(checkout), 'status', '--porcelain'], capture_output=True, text=True, check=True).stdout
    if status.strip():
        raise SystemExit('The lotgd-modules checkout has changes; commit or remove them first:\n' + status)
    commit = subprocess.run(['git', '-C', str(checkout), 'rev-parse', 'HEAD'], capture_output=True, text=True, check=True).stdout.strip()
    names = []
    for line in (checkout / 'docs' / 'README.md').read_text(encoding='utf-8').splitlines():
        match = ROW.match(line)
        if match and match.group(1) not in skip:
            names.append(match.group(1))
    if not names:
        raise SystemExit('No converted and tested module found in docs/README.md')
    owners = {}
    modules = {}
    for module in sorted(set(names)):
        files = module_files(checkout / 'converted', module)
        for path in files:
            if path in owners:
                raise SystemExit(f'{path} is shipped by both {owners[path]} and {module}')
            owners[path] = module
        versions = set(VERSION.findall((checkout / 'converted' / module / (module + '.php')).read_text(encoding='utf-8', errors='replace')))
        if len(versions) != 1:
            raise SystemExit(f'{module}: expected one declared version, found {sorted(versions)}')
        modules[module] = {'version': versions.pop(), 'commit': commit, 'files': files}
    return commit, modules


def current():
    """The list as the shipped file has it, read by PHP."""
    if not OUTPUT.exists():
        return {}
    code = "require " + json.dumps(str(OUTPUT)) + "; echo json_encode(resurrection_compatible_modules(), JSON_THROW_ON_ERROR);"
    return json.loads(subprocess.run(['php', '-r', code], capture_output=True, text=True, check=True).stdout or '{}')


def merge(modules, previous, replace):
    merged = {}
    for module, entry in modules.items():
        versions = [entry]
        if not replace:
            versions += [old for old in previous.get(module, []) if old['version'] != entry['version']]
        merged[module] = versions
    return merged


def php_string(value):
    return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"


def render(merged, commit):
    lines = [
        '<?php',
        "if (!\\defined('RESURRECTION_ENTRY') && \\PHP_SAPI !== 'cli') { \\http_response_code(404); exit; }",
        '// Generated by scripts/build-compatible-modules.py from ' + REPOSITORY + ' at ' + commit + '. Do not edit by hand:',
        '// run the script again on a newer checkout instead.',
        '',
        '/**',
        ' * The modules, other than the bundled ones, that may be installed: each tested version, the ' + REPOSITORY + ' commit',
        ' * it was tested at, and the SHA-256 of each of its PHP files (CRLF read as LF), by its path in the game folder.',
        ' * Checked by resurrection_module_compatible() (lib/module_compatibility.php).',
        ' * @return array<string, list<array{version: string, commit: string, files: array<string, string>}>>',
        ' */',
        'function resurrection_compatible_modules(): array {',
        '    return [',
    ]
    for module in sorted(merged):
        lines.append('        ' + php_string(module) + ' => [')
        for entry in merged[module]:
            lines.append('            [\'version\' => ' + php_string(entry['version']) + ", 'commit' => " + php_string(entry['commit']) + ", 'files' => [")
            for path in sorted(entry['files']):
                lines.append('                ' + php_string(path) + ' => ' + php_string(entry['files'][path]) + ',')
            lines.append('            ]],')
        lines.append('        ],')
    lines += ['    ];', '}', '']
    return '\n'.join(lines)


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('checkout', type=Path, help='a clean checkout of ' + REPOSITORY)
    parser.add_argument('--replace', action='store_true', help="keep only the checkout's versions")
    parser.add_argument('--check', action='store_true', help='fail if the shipped list differs from what the checkout gives')
    args = parser.parse_args()
    commit, modules = read_checkout(args.checkout.resolve(), bundled())
    text = render(merge(modules, current(), args.replace), commit)
    if args.check:
        if OUTPUT.read_text(encoding='utf-8') != text:
            raise SystemExit(f'{OUTPUT.relative_to(ROOT)} differs from what {REPOSITORY} at {commit} gives')
        print(f'{OUTPUT.relative_to(ROOT)} matches {REPOSITORY} at {commit}: {len(modules)} modules')
        return
    OUTPUT.write_text(text, encoding='utf-8', newline='\n')
    print(f'Wrote {OUTPUT.relative_to(ROOT)}: {len(modules)} modules from {REPOSITORY} at {commit}')


if __name__ == '__main__':
    sys.exit(main())
