"""Resurrection's one version number: src/Version.php sets it, project.json and docs/VERSIONING.md must say the same.

Static: runs wherever the suite runs, with or without a supported PHP (Baseline integrity too).
"""
import importlib.util
import json
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
# The SemVer 2.0.0 grammar (semver.org).
SEMVER = re.compile(r'^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)'
                    r'(?:-((?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?'
                    r'(?:\+([0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*))?$')
# This project's forms of it (docs/VERSIONING.md): a release, development toward it, or a test build.
PROJECT = re.compile(r'^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-dev|-rc\.[1-9]\d*)?$')
CODE = re.compile(r"const string CURRENT = '([^']*)';")
DOC = re.compile(r'^Current version: `([^`]*)`', re.M)


def problems(code, project, doc):
    """What is wrong with the three texts' version: an empty list when they agree on a valid version."""
    found = []
    versions = {}
    for name, text, pattern in [('src/Version.php', code, CODE), ('docs/VERSIONING.md', doc, DOC)]:
        matches = pattern.findall(text)
        if len(matches) != 1:
            found.append(f'{name} must state the version exactly once')
        else:
            versions[name] = matches[0]
    versions['project.json'] = json.loads(project).get('version')
    if len(set(map(str, versions.values()))) != 1:
        found.append('The versions disagree: ' + ', '.join(f'{name} {value!r}' for name, value in versions.items()))
    for name, value in versions.items():
        if not isinstance(value, str) or not SEMVER.match(value):
            found.append(f'{name}: {value!r} is not a valid semantic version')
        elif not PROJECT.match(value):
            found.append(f'{name}: {value!r} is not MAJOR.MINOR.PATCH, -dev or -rc.N')
    return found


def current():
    return [(ROOT / 'src' / 'Version.php').read_text(), (ROOT / 'project.json').read_text(), (ROOT / 'docs' / 'VERSIONING.md').read_text()]


class VersionTests(unittest.TestCase):
    def test_code_project_and_docs_agree_on_a_valid_version(self):
        self.assertEqual([], problems(*current()))
        self.assertEqual('2.0.0-dev', CODE.search(current()[0]).group(1))

    def test_a_disagreement_or_an_invalid_version_fails(self):
        code, project, doc = current()
        version = CODE.search(code).group(1)
        meta = json.loads(project)
        def with_project(value):
            return json.dumps({**meta, 'version': value})
        cases = {
            'project.json differs': (code, with_project('1.0.1'), doc),
            'project.json unset': (code, with_project(None), doc),
            'the doc differs': (code, project, doc.replace(f'Current version: `{version}`', 'Current version: `1.0.1`')),
            'the doc does not say': (code, project, doc.replace(f'Current version: `{version}`', 'The version is in src/Version.php.')),
            'the code differs': (code.replace(f"'{version}'", "'1.0.1'"), project, doc),
        }
        for bad in ['1.0', 'v1.0.0', '01.0.0', '1.0.0-rc.0', '1.0.0-beta', '1.0.0+build.1', '1.1.2 Dragonprime Edition']:
            cases['invalid ' + bad] = (code.replace(f"'{version}'", f"'{bad}'"), with_project(bad), doc.replace(f'Current version: `{version}`', f'Current version: `{bad}`'))
        for name, texts in cases.items():
            with self.subTest(name):
                self.assertNotEqual([], problems(*texts))
        # The project's forms all pass, and only those.
        for good in ['1.0.0', '1.0.0-dev', '1.0.0-rc.1', '1.0.0-rc.12', '2.3.4']:
            with self.subTest(good):
                self.assertEqual([], problems(code.replace(f"'{version}'", f"'{good}'"), with_project(good), doc.replace(f'Current version: `{version}`', f'Current version: `{good}`')))

    def test_the_base_version_stays_1_1_2(self):
        # The about page's "LoGD version" line and the footer's credit read it; 1.1.2's common.php set this string.
        self.assertIn("const string BASE = '1.1.2 Dragonprime Edition';", current()[0])
        common = (ROOT / 'lib' / 'common.php').read_text()
        self.assertIn('$logd_version = \\Resurrection\\Version::BASE;', common)
        # The version shown is no longer the install marker: lib/common.php does not compare it with a stored setting.
        self.assertNotRegex(common, r'getsetting\(\s*["\']installer_version')
        self.assertNotRegex(common, r'\$logd_version\s*[!=]=')

    def test_project_json_names_the_phase_its_version_is_in(self):
        # Phase 6 task 33: scripts/validate-project.py defines the phases. A release is "released", a test build
        # "release-candidate"; a -dev version (development after a release) may keep either; nothing else passes.
        # Phase 6 task 34: main after the v1.0.0 tag is 1.0.1-dev, still "released" (bug fixes only). Maintenance task 4:
        # 1.1.0-dev (Jim's decision of 2026-11-30: there is no 1.0.1), still "released". Maintenance task 9: 1.1.0-rc.1,
        # the first test build of 1.1.0, "release-candidate". Maintenance task 18: 1.1.0-rc.2, the second, the same.
        # Maintenance task 19: 1.1.0-rc.3, the third, the same. Maintenance task 23: 1.1.0, the release, "released".
        # Maintenance task 24: main after the v1.1.0 tag is 1.1.1-dev, still "released" (bug fixes and named tasks only).
        # Maintenance task 31: this modified version's dev is 1.5.0-dev, still "released". Maintenance task 32: 1.5.0, its
        # first release, "released". Maintenance task 33: dev after the v1.5.0 tag is 1.5.1-dev, still "released".
        # Maintenance task 34: the update check asks this version's own releases, a changed behavior, so 1.6.0-dev.
        # Maintenance task 70: 1.6.0, the second release, "released". Task 71: dev is 1.6.1-dev. Task 81: 1.6.1, the third.
        # Task 82: dev is 1.6.2-dev. Task 84: dev is 1.7.0-dev, the next release being 1.7.0. Task 101: 1.7.0, the fourth.
        # Task 103: dev is 1.8.0-dev, the next release being 1.8.0. Task 135: 1.8.0, the fifth.
        # Task 136: dev is 1.9.0-dev, the next release being 1.9.0. Task 157: 1.9.0, the sixth.
        # Task 158: dev is 1.10.0-dev, the next release being 1.10.0. Task 159: dev is 2.0.0-dev, the next release being 2.0.0.
        spec = importlib.util.spec_from_file_location('validate_project', ROOT / 'scripts' / 'validate-project.py')
        validator = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(validator)
        meta = json.loads(current()[1])
        self.assertEqual('released', meta['phase'])
        self.assertIsNone(validator.phase_problem(meta['version'], meta['phase']))
        for version, phase in [('1.0.0', 'released'), ('2.3.4', 'released'), ('1.0.0-rc.1', 'release-candidate'),
                               ('1.0.0-rc.12', 'release-candidate'), ('1.0.1-dev', 'released'), ('1.1.0-dev', 'released'),
                               ('1.1.0-dev', 'release-candidate'),
                               ('1.1.0-rc.1', 'release-candidate'), ('1.1.0-rc.2', 'release-candidate'),
                               ('1.1.0-rc.3', 'release-candidate'), ('1.1.0', 'released'), ('1.1.1-dev', 'released'),
                               ('1.5.0-dev', 'released'), ('1.5.0', 'released'),
                               ('1.5.1-dev', 'released'), ('1.6.0-dev', 'released'), ('1.6.0', 'released'), ('1.6.1-dev', 'released'),
                               ('1.6.1', 'released'), ('1.6.2-dev', 'released'), ('1.7.0-dev', 'released'),
                               ('1.7.0', 'released'), ('1.8.0-dev', 'released'),
                               ('1.8.0', 'released'), ('1.9.0-dev', 'released'),
                               ('1.9.0', 'released'), ('1.10.0-dev', 'released'),
                               ('2.0.0-dev', 'released')]:
            with self.subTest(f'{version} {phase}'):
                self.assertIsNone(validator.phase_problem(version, phase))
        for version, phase in [('1.0.0', 'release-candidate'), ('1.0.0-rc.6', 'released'), ('1.0.0', 'release'),
                               ('1.0.0', 'modern-core-engineering-in-progress'), ('1.0.1-dev', ''),
                               ('1.0.0', None), ('1.1.0-rc.1', 'released'), ('1.1.0-rc.2', 'released'),
                               ('1.1.0-rc.3', 'released'), ('1.1.0', 'release-candidate')]:
            with self.subTest(f'{version} {phase}'):
                self.assertIsNotNone(validator.phase_problem(version, phase))


if __name__ == '__main__':
    unittest.main()
