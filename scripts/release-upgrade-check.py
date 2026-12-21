#!/usr/bin/env python3
"""The release upgrade check: install the latest release, upgrade it to the commit under test, compare with a fresh install.

Every release must upgrade cleanly from the one before (docs/VERSIONING.md). Modern core runs this on its empty test
database before the PHP tests. The release tags are the tags matching vMAJOR.MINOR.PATCH or vMAJOR.MINOR.PATCH-rc.N
that are ancestors of the commit under test and not that commit itself. It upgrades from the newest of them (the
highest by semantic version, a release after its own test builds). While that newest tag is a test build
(vMAJOR.MINOR.PATCH-rc.N), it also upgrades from the latest full release among them, the newest vMAJOR.MINOR.PATCH, when
there is one, so the path every host of that release will take is tested on every change too (maintenance task 10,
Jim's decision of 2026-12-01). For each of those releases, newest first, it:

1. installs that release (its own scripts/install.php, from `git archive` of the tag) into the empty database,
2. upgrades it with this commit's scripts/upgrade.php --backup-confirmed,
3. snapshots the database (tests/support/database_snapshot.php --normalized), clears it and installs this commit fresh,
4. fails unless the two snapshots are the same, and unless each holds the install's anonymous form secret, well formed,
   and clears the database again.

The anonymous form secret (the anon_form_secret setting, Maintenance task 2) is random per install, so the two
snapshots can never share its value: --normalized replaces it with whether it is 64 hex characters, and step 4 requires
exactly that on both sides. Every other row and every table definition is compared as before.

Each release that passes prints one line, followed by the upgrade's own report:

    Release upgrade check: <release> installed, upgraded to <commit>, and the same schema and data as a fresh install (<N> tables). Upgrade report:

So while the newest tag is a test build, a run prints two such lines: the test build's first, then the latest full
release's (after the v1.1.0-rc.1 tag: "v1.1.0-rc.1 installed, ..." and then "v1.0.0 installed, ..."). When the newest
tag is a full release, or no full release precedes the test builds, it prints one. The first failure stops the run.

With no release tag it says there is no release yet and passes. `--plan` only prints what it would do, one line per
release. `--release-ref REF` treats REF as the one release, with no tag involved: Modern core runs it with HEAD, so the
install, upgrade and comparison above run on every commit even before a release exists ("HEAD installed, ...").

    python3 scripts/release-upgrade-check.py [--plan] [--release-ref REF]

It exits 0 when every check passes (or there is no release yet), 2 when REF starts with "-" (nothing is run), and a
failed check stops it with a message and exit 1. CI runs it without a REF and with `--release-ref HEAD`.
"""
import argparse
import base64
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tarfile
import tempfile

ROOT = Path(__file__).resolve().parents[1]
RELEASE_TAG = re.compile(r'^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-rc\.([1-9][0-9]*))?$')
NO_RELEASE = ('Release upgrade check: no release yet. No tag matches vMAJOR.MINOR.PATCH or vMAJOR.MINOR.PATCH-rc.N '
              '(historical-source-1.1.2 is a preservation marker, not a release), so there is nothing to upgrade from. Passing.')
ADMIN = {'RESURRECTION_ADMIN_LOGIN': 'ReleaseCheckAdmin', 'RESURRECTION_ADMIN_PASSWORD': 'Synthetic release check password'}
# The install's anonymous form secret, and what database_snapshot.php --normalized prints for it when it is well formed.
FORM_SECRET = 'anon_form_secret'
WELL_FORMED = 'well-formed (64 hex characters)'


def git(repo, *arguments):
    return subprocess.run(['git', '-C', str(repo), *arguments], check=True, capture_output=True, text=True).stdout.strip()


def precedence(tag):
    """Semantic version order: a release sorts after its own test builds."""
    major, minor, patch, rc = RELEASE_TAG.match(tag).groups()
    return (int(major), int(minor), int(patch), 1 if rc is None else 0, int(rc or 0))


def is_test_build(tag):
    """Whether a release tag is a test build (vMAJOR.MINOR.PATCH-rc.N), not a full release (vMAJOR.MINOR.PATCH)."""
    return RELEASE_TAG.match(tag).group(4) is not None


def release_tags(repo, head='HEAD'):
    """The release tags that are ancestors of head, not head itself."""
    head_commit = git(repo, 'rev-parse', head + '^{commit}')
    candidates = []
    for tag in git(repo, 'tag', '--list').splitlines():
        if not RELEASE_TAG.match(tag):
            continue
        commit = git(repo, 'rev-parse', tag + '^{commit}')
        ancestor = subprocess.run(['git', '-C', str(repo), 'merge-base', '--is-ancestor', commit, head_commit]).returncode == 0
        if ancestor and commit != head_commit:
            candidates.append(tag)
    return candidates


def choose_release(repo, head='HEAD'):
    """The newest release to upgrade from, or None: the highest release tag that is an ancestor of head, not head itself."""
    candidates = release_tags(repo, head)
    return max(candidates, key=precedence) if candidates else None


def choose_releases(repo, head='HEAD'):
    """Every release to upgrade from, newest first: none without a release tag; the newest release tag; and, while that
    is a test build, also the latest full release among the same tags, when there is one (maintenance task 10)."""
    candidates = release_tags(repo, head)
    if not candidates:
        return []
    newest = max(candidates, key=precedence)
    releases = [newest]
    full = [tag for tag in candidates if not is_test_build(tag)]
    if is_test_build(newest) and full:
        releases.append(max(full, key=precedence))
    return releases


def php():
    found = shutil.which('php')
    if not found:
        raise SystemExit('Release upgrade check: php is required.')
    return found


def database():
    """The disposable test database's settings; refuses any other database."""
    if not os.environ.get('RESURRECTION_TEST_DB_HOST'):
        raise SystemExit('Release upgrade check: RESURRECTION_TEST_DB_HOST is required (the disposable CI database).')
    if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
        raise SystemExit('Release upgrade check: refusing a database other than resurrection_test.')
    return {'DB_HOST': os.environ['RESURRECTION_TEST_DB_HOST'], 'DB_USER': os.environ['RESURRECTION_TEST_DB_USER'],
            'DB_PASS': os.environ['RESURRECTION_TEST_DB_PASSWORD'], 'DB_NAME': 'resurrection_test', 'DB_PREFIX': '',
            'DB_USEDATACACHE': 0, 'DB_DATACACHEPATH': ''}


# The first statement of the PHP this check runs with `php -r` (maintenance task 22f): any PHP message stops it with an
# ErrorException that names it, as the game's own error handler does. On CI's PHP (display_errors=1) a message would
# otherwise be printed before the JSON the check reads.
PHP_STRICT = ('set_error_handler(static function (int $severity, string $message, string $file, int $line): never {'
              ' throw new ErrorException($message, 0, $severity, $file, $line); }); ')


def run(command, cwd, what, environment=None, json_output=False):
    """The command's stdout, or with json_output its JSON; a failure, or anything but JSON, stops the check with both
    of its streams."""
    result = subprocess.run(command, cwd=cwd, capture_output=True, text=True, timeout=600,
                            env={**os.environ, **(environment or {})})
    if result.returncode != 0:
        raise SystemExit(f'Release upgrade check failed: {what} exited {result.returncode}.\n{result.stdout}{result.stderr}')
    if not json_output:
        return result.stdout
    try:
        return json.loads(result.stdout)
    except json.JSONDecodeError as error:
        raise SystemExit(f'Release upgrade check failed: {what} printed no JSON ({error}).\n{result.stdout}{result.stderr}') from None


def tables(config):
    code = (PHP_STRICT + "require 'lib/dbwrapper_pdo.php'; require $argv[1]; db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME);"
            " echo json_encode(array_map(static fn ($r) => array_values($r)[0], db_query('SHOW TABLES')));")
    return run([php(), '-r', code, str(config)], ROOT, 'listing the tables', json_output=True)


def clear(config):
    """Drop every table of the disposable resurrection_test database (database() refused any other)."""
    code = (PHP_STRICT + "require 'lib/dbwrapper_pdo.php'; require $argv[1]; if ($DB_NAME !== 'resurrection_test') exit(2);"
            " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); db_query('SET FOREIGN_KEY_CHECKS=0');"
            " foreach (db_query('SHOW TABLES') as $r) db_query('DROP TABLE ' . db_identifier(array_values($r)[0]));")
    run([php(), '-r', code, str(config)], ROOT, 'clearing the test database')


def snapshot(config):
    return run([php(), 'tests/support/database_snapshot.php', '--normalized', str(config)], ROOT, 'the snapshot', json_output=True)


def differences(upgraded, fresh):
    found = []
    for table in sorted(set(upgraded['tables']) | set(fresh['tables'])):
        if upgraded['tables'].get(table) != fresh['tables'].get(table):
            found.append(f'table {table}: definition differs' if table in upgraded['tables'] and table in fresh['tables']
                         else f'table {table}: only in the {"upgraded" if table in upgraded["tables"] else "fresh"} database')
        elif upgraded['rows'].get(table) != fresh['rows'].get(table):
            only_upgraded = sorted(set(upgraded['rows'][table]) - set(fresh['rows'][table]))
            only_fresh = sorted(set(fresh['rows'][table]) - set(upgraded['rows'][table]))
            found.append(f'table {table}: rows differ; only upgraded: {only_upgraded[:3]}; only fresh: {only_fresh[:3]}')
    return found


def secret_problems(snapshot, which):
    """The anonymous form secret in a normalized snapshot: exactly one settings row, well formed (its value is never in
    the snapshot). Each problem is a line for the failure message."""
    values = [row.get('value') for row in map(json.loads, snapshot['rows'].get('settings', [])) if row.get('setting') == FORM_SECRET]
    if not values:
        return [f'the {which} database has no {FORM_SECRET} setting']
    if values != [WELL_FORMED]:
        return [f'the {which} database\'s {FORM_SECRET} setting is not 64 hex characters']
    return []


def check(release, head):
    """Install release, upgrade it to the working tree at head, and compare with a fresh install of it."""
    settings = database()
    with tempfile.TemporaryDirectory(prefix='resurrection-release-check-') as scratch:
        scratch = Path(scratch)
        config = scratch / 'dbconnect.php'
        encoded = base64.b64encode(json.dumps(settings).encode()).decode()
        config.write_text("<?php extract(json_decode(base64_decode('" + encoded + "'),true), EXTR_SKIP);\n")
        config.chmod(0o600)
        if tables(config):
            raise SystemExit('Release upgrade check: the test database must start empty.')
        tree = scratch / 'release'
        tree.mkdir()
        archive = scratch / 'release.tar'
        with archive.open('wb') as out:
            subprocess.run(['git', '-C', str(ROOT), 'archive', '--format=tar', release], stdout=out, check=True)
        with tarfile.open(archive) as bundle:
            bundle.extractall(tree, filter='data')
        try:
            run([php(), 'scripts/install.php', str(config)], tree, f'installing {release}', ADMIN)
            report = run([php(), 'scripts/upgrade.php', '--backup-confirmed', str(config)], ROOT, f'upgrading {release} to {head}')
            if not report.rstrip('\n').endswith('The database is current.') and not report.startswith('The database is current:'):
                raise SystemExit('Release upgrade check failed: the upgrade did not report a current database.\n' + report)
            upgraded = snapshot(config)
            clear(config)
            run([php(), 'scripts/install.php', str(config)], ROOT, f'installing {head} fresh', ADMIN)
            fresh = snapshot(config)
        finally:
            clear(config)
        found = secret_problems(upgraded, 'upgraded') + secret_problems(fresh, 'fresh') + differences(upgraded, fresh)
        if found:
            raise SystemExit(f'Release upgrade check failed: {release} upgraded to {head} differs from a fresh install of {head}:\n- ' + '\n- '.join(found))
        print(f'Release upgrade check: {release} installed, upgraded to {head}, and the same schema and data as a fresh install '
              f'({len(fresh["tables"])} tables). Upgrade report:\n{report}', end='')


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument('--plan', action='store_true', help='print what the check would do and change nothing')
    parser.add_argument('--release-ref', help='treat this ref as the release (the self-test; no tag is involved)')
    parser.add_argument('--repo', default=str(ROOT), help=argparse.SUPPRESS)
    options = parser.parse_args(argv)
    if options.release_ref is not None and options.release_ref.startswith('-'):
        # The ref goes to `git archive`: a value such as --output=FILE must never reach it as an option.
        print(f'Release upgrade check: refusing --release-ref {options.release_ref!r}: a ref cannot start with "-".', file=sys.stderr)
        return 2
    head = git(options.repo, 'rev-parse', '--short', 'HEAD')
    releases = [options.release_ref] if options.release_ref else choose_releases(options.repo)
    if not releases:
        print(NO_RELEASE)
        return 0
    if options.plan:
        for release in releases:
            print(f'Release upgrade check: would install {release}, upgrade it to {head} with scripts/upgrade.php, and compare it with a fresh install of {head}.')
        return 0
    for release in releases:
        check(release, head)
    return 0


if __name__ == '__main__':
    sys.exit(main())
