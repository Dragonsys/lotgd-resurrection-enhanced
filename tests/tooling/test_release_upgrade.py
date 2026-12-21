"""The release upgrade check (scripts/release-upgrade-check.py) picks the release to upgrade from, or says there is none.

Each test builds a throwaway git repository in a temporary directory, with its own tags, and never touches the
project's tags. No database is needed: --plan stops before the install. The comparison's handling of the install's
anonymous form secret (Maintenance task 2) is checked on snapshots built here.
"""
import importlib.util
import io
import json
from contextlib import redirect_stderr, redirect_stdout
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location('release_upgrade_check', ROOT / 'scripts' / 'release-upgrade-check.py')
check = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(check)


class ReleaseUpgradeCheckTests(unittest.TestCase):
    def setUp(self):
        self.scratch = tempfile.TemporaryDirectory(prefix='resurrection-release-tags-')
        self.repo = Path(self.scratch.name)
        self.git('init', '-q')

    def tearDown(self):
        self.scratch.cleanup()

    def git(self, *arguments):
        return subprocess.run(['git', '-C', str(self.repo), '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
                               '-c', 'tag.gpgSign=false', '-c', 'commit.gpgSign=false', *arguments],
                              check=True, capture_output=True, text=True).stdout.strip()

    def commit(self, name):
        (self.repo / 'file.txt').write_text(name)
        self.git('add', 'file.txt')
        self.git('commit', '-q', '-m', name)
        return self.git('rev-parse', 'HEAD')

    def plan(self):
        out = io.StringIO()
        with redirect_stdout(out):
            self.assertEqual(0, check.main(['--plan', '--repo', str(self.repo)]))
        return out.getvalue()

    def test_no_release_tag_means_no_release_yet(self):
        first = self.commit('first')
        # The preservation marker, and tags that are not the versioning rule's release tags.
        self.git('tag', '-a', 'historical-source-1.1.2', '-m', 'Preserved 1.1.2 source', first)
        for tag in ['v1.0', '1.0.0', 'v1.0.0-beta', 'v1.0.0-rc.0', 'v01.0.0', 'v1.0.0-dev', 'release-1.0.0']:
            self.git('tag', tag, first)
        self.commit('second')
        self.assertIsNone(check.choose_release(self.repo))
        self.assertEqual(check.NO_RELEASE + '\n', self.plan())
        self.assertIn('no release yet', check.NO_RELEASE)

    def test_a_release_tag_switches_the_check_on(self):
        first = self.commit('first')
        self.git('tag', '-a', 'historical-source-1.1.2', '-m', 'Preserved 1.1.2 source', first)
        self.git('tag', 'v1.0.0-rc.1', first)
        self.commit('second')
        self.assertEqual('v1.0.0-rc.1', check.choose_release(self.repo))
        head = self.git('rev-parse', '--short', 'HEAD')
        self.assertEqual(f'Release upgrade check: would install v1.0.0-rc.1, upgrade it to {head} with scripts/upgrade.php, '
                         f'and compare it with a fresh install of {head}.\n', self.plan())
        # The highest release among the ancestors, by semantic version: rc.10 after rc.2, the release after its rcs.
        self.git('tag', 'v1.0.0-rc.10', first)
        self.git('tag', 'v1.0.0-rc.2', first)
        self.assertEqual('v1.0.0-rc.10', check.choose_release(self.repo))
        second = self.git('rev-parse', 'HEAD')
        self.git('tag', '-a', 'v1.0.0', '-m', 'Release', second)
        self.commit('third')
        self.assertEqual('v1.0.0', check.choose_release(self.repo))
        # A tag on the commit under test is not a release before it, and a tag off its history is not either.
        self.git('tag', 'v1.0.1', 'HEAD')
        self.assertEqual('v1.0.0', check.choose_release(self.repo))
        self.git('checkout', '-q', '-b', 'other', first)
        self.commit('elsewhere')
        self.git('tag', 'v9.0.0', 'HEAD')
        self.git('checkout', '-q', '-')
        self.assertEqual('v1.0.0', check.choose_release(self.repo))

    def test_a_test_build_brings_the_latest_full_release_with_it(self):
        """Maintenance task 10 (Jim's decision of 2026-12-01): while the newest release tag is a test build, the check
        also installs the latest full release and upgrades it to the commit, so the path every host of that release
        takes is tested on every change. When the newest tag is a full release, it alone; with no release tag, none."""
        first = self.commit('first')
        self.git('tag', '-a', 'historical-source-1.1.2', '-m', 'Preserved 1.1.2 source', first)
        self.commit('second')
        # No release tag: no release, as before.
        self.assertEqual([], check.choose_releases(self.repo))
        self.assertEqual(check.NO_RELEASE + '\n', self.plan())
        # Test builds and no full release before them: the newest test build alone.
        self.git('tag', 'v1.0.0-rc.1', first)
        self.git('tag', 'v1.0.0-rc.2', 'HEAD')
        self.commit('third')
        self.assertEqual(['v1.0.0-rc.2'], check.choose_releases(self.repo))
        # The newest tag a full release: it alone, not its test builds.
        self.git('tag', '-a', 'v1.0.0', '-m', 'Release', 'HEAD')
        self.commit('fourth')
        self.assertEqual(['v1.0.0'], check.choose_releases(self.repo))
        head = self.git('rev-parse', '--short', 'HEAD')
        self.assertEqual(f'Release upgrade check: would install v1.0.0, upgrade it to {head} with scripts/upgrade.php, '
                         f'and compare it with a fresh install of {head}.\n', self.plan())
        # The newest tag a test build: it first, then the latest full release.
        self.git('tag', 'v1.1.0-rc.1', 'HEAD')
        self.commit('fifth')
        self.assertEqual(['v1.1.0-rc.1', 'v1.0.0'], check.choose_releases(self.repo))
        self.assertEqual('v1.1.0-rc.1', check.choose_release(self.repo))
        head = self.git('rev-parse', '--short', 'HEAD')
        self.assertEqual(f'Release upgrade check: would install v1.1.0-rc.1, upgrade it to {head} with scripts/upgrade.php, '
                         f'and compare it with a fresh install of {head}.\n'
                         f'Release upgrade check: would install v1.0.0, upgrade it to {head} with scripts/upgrade.php, '
                         f'and compare it with a fresh install of {head}.\n', self.plan())
        # A run checks both, newest first, each on its own, and --release-ref still checks that ref alone.
        calls = []
        real_check = check.check
        check.check = lambda release, at: calls.append((release, at))
        try:
            with redirect_stdout(io.StringIO()):
                self.assertEqual(0, check.main(['--repo', str(self.repo)]))
                self.assertEqual(0, check.main(['--repo', str(self.repo), '--release-ref', 'HEAD']))
        finally:
            check.check = real_check
        self.assertEqual([('v1.1.0-rc.1', head), ('v1.0.0', head), ('HEAD', head)], calls)
        # A later test build replaces the earlier one; the latest full release is still the one before them, by
        # semantic version (v1.0.10 after v1.0.9), among the ancestors only and never the commit under test.
        self.git('tag', 'v1.0.9', first)
        self.git('tag', 'v1.0.10', first)
        self.git('tag', 'v1.1.0-rc.2', 'HEAD')
        self.commit('sixth')
        self.git('tag', 'v1.1.0', 'HEAD')
        self.assertEqual(['v1.1.0-rc.2', 'v1.0.10'], check.choose_releases(self.repo))
        self.git('checkout', '-q', '-b', 'other', first)
        self.commit('elsewhere')
        self.git('tag', 'v1.0.11', 'HEAD')
        self.git('checkout', '-q', '-')
        self.assertEqual(['v1.1.0-rc.2', 'v1.0.10'], check.choose_releases(self.repo))
        # Once the release is cut, the next commit checks it alone.
        self.commit('seventh')
        self.assertEqual(['v1.1.0'], check.choose_releases(self.repo))

    def test_a_release_ref_that_starts_with_a_dash_is_refused(self):
        # The ref is handed to `git archive`; --release-ref=--output=FILE would otherwise write FILE (pythonsecurity:S8705).
        self.commit('first')
        calls = []
        real_check = check.check
        check.check = lambda release, at: calls.append((release, at))
        try:
            for ref in ('--output=/tmp/release-ref-must-not-be-written', '-v', '--'):
                errors = io.StringIO()
                with redirect_stdout(io.StringIO()), redirect_stderr(errors):
                    self.assertEqual(2, check.main(['--repo', str(self.repo), f'--release-ref={ref}']))
                self.assertIn('refusing --release-ref', errors.getvalue())
            with redirect_stdout(io.StringIO()):
                self.assertEqual(0, check.main(['--repo', str(self.repo), '--release-ref', 'HEAD']))
        finally:
            check.check = real_check
        self.assertEqual([('HEAD', self.git('rev-parse', '--short', 'HEAD'))], calls)

    def test_the_project_check_matches_its_tags(self):
        # The project itself: no release tag yet means "no release yet"; once one exists the plan names it.
        release = check.choose_release(ROOT)
        out = io.StringIO()
        with redirect_stdout(out):
            self.assertEqual(0, check.main(['--plan']))
        if release is None:
            self.assertEqual(check.NO_RELEASE + '\n', out.getvalue())
        else:
            self.assertIn(f'would install {release}, upgrade it to ', out.getvalue())
        # Every release the check picks is in the plan, in its order (maintenance task 10: with v1.1.0-rc.1 the newest
        # tag, v1.0.0 follows it).
        releases = check.choose_releases(ROOT)
        self.assertEqual(release, releases[0] if releases else None)
        planned = [line.split('would install ')[1].split(', upgrade it to ')[0]
                   for line in out.getvalue().splitlines() if 'would install ' in line]
        self.assertEqual(releases, planned)

    def test_the_form_secret_must_be_well_formed_on_both_sides_and_nothing_else_is_spared(self):
        """Maintenance task 2: the anonymous form secret is random per install, so the snapshot prints only whether it
        is well formed, and the check requires that on both sides without comparing the values. Every other row and
        every table definition is still compared."""
        def snapshot(settings, definition='same'):
            return {'tables': {'settings': definition},
                    'rows': {'settings': sorted(json.dumps({'setting': name, 'value': value}) for name, value in settings)}}

        def found(upgraded, fresh):
            return (check.secret_problems(upgraded, 'upgraded') + check.secret_problems(fresh, 'fresh')
                    + check.differences(upgraded, fresh))

        good = [(check.FORM_SECRET, check.WELL_FORMED), ('gamename', 'Resurrection')]
        self.assertEqual([], found(snapshot(good), snapshot(good)))
        # No secret, or one that is not 64 hex characters, on either side fails, even when the sides agree.
        missing = [('gamename', 'Resurrection')]
        malformed = [(check.FORM_SECRET, 'malformed'), ('gamename', 'Resurrection')]
        self.assertEqual(['the upgraded database has no anon_form_secret setting',
                          'the fresh database has no anon_form_secret setting'], found(snapshot(missing), snapshot(missing)))
        self.assertEqual(["the upgraded database's anon_form_secret setting is not 64 hex characters",
                          "the fresh database's anon_form_secret setting is not 64 hex characters"],
                         found(snapshot(malformed), snapshot(malformed)))
        self.assertEqual(['the fresh database has no anon_form_secret setting'], check.secret_problems(snapshot(missing), 'fresh'))
        self.assertIn('the upgraded database has no anon_form_secret setting', found(snapshot(missing), snapshot(good)))
        self.assertIn("the fresh database's anon_form_secret setting is not 64 hex characters",
                      found(snapshot(good), snapshot(malformed)))
        # A raw value, as an unnormalized snapshot would hold it, is not accepted in place of the normalized one.
        self.assertEqual(["the upgraded database's anon_form_secret setting is not 64 hex characters"],
                         check.secret_problems(snapshot([(check.FORM_SECRET, 'ab' * 32)]), 'upgraded'))
        # Every other difference is still found: another setting's value, an extra row, a table's definition.
        self.assertTrue(found(snapshot(good), snapshot([(check.FORM_SECRET, check.WELL_FORMED), ('gamename', 'Other')])))
        self.assertTrue(found(snapshot(good), snapshot(good + [('extra', '1')])))
        self.assertTrue(found(snapshot(good), snapshot(good, 'other')))
        # The names agree with the snapshot that prints the placeholder and the game that reads the setting.
        snapshot_php = (ROOT / 'tests' / 'support' / 'database_snapshot.php').read_text(encoding='utf-8')
        self.assertIn(f"const RESURRECTION_SNAPSHOT_FORM_SECRET = '{check.FORM_SECRET}';", snapshot_php)
        self.assertIn(f"const RESURRECTION_SNAPSHOT_WELL_FORMED = '{check.WELL_FORMED}';", snapshot_php)
        self.assertIn(f"const RESURRECTION_FORM_SECRET_SETTING = '{check.FORM_SECRET}';",
                      (ROOT / 'lib' / 'web_security.php').read_text(encoding='utf-8'))

    def test_modern_core_runs_the_check_before_the_php_tests(self):
        workflow = (ROOT / '.github' / 'workflows' / 'modern-core-leg.yml').read_text()
        checks = workflow[workflow.index('  checks:'):workflow.index('  http:')]
        self.assertLess(checks.index('python3 scripts/release-upgrade-check.py\n'), checks.index('- run: composer test'))
        self.assertLess(checks.index('python3 scripts/release-upgrade-check.py --release-ref HEAD'), checks.index('- run: composer test'))


if __name__ == '__main__':
    unittest.main()
