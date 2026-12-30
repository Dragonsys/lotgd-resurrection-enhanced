"""The front-door documents say what is true and keep what must stay.

Maintenance task 22 wrote these checks for Resurrection's README, changelog, case study and architecture page; task 39
(2026-12-08) rewrote them for this version's own README, with no "How it was built" or "About the maintainer" section,
and its changelog, after the case study and Resurrection's other records were removed. These checks read the files and
Git's own tags, with no PHP, database or network:

- the README's sections stand in order, with the credits, the provenance and the warning never to host the historical
  source; its Status section states the latest release with its date and notes, `dev`'s version and the public hosting
  status in the maintainer's words, and nothing else in it states them;
- the README names no maintainer and links no live game: it is this repository's, and Resurrection is credited, not
  described;
- the changelog has one entry per release of this version, dated as its tag in UTC and linking its notes, then
  Resurrection's releases up to 1.1.0, each dated as its tag;
- every name the architecture page sets in code type is in the code.

Links are checked by test_doc_links.py, and the credit's wording by test_credit_wording.py.
"""
import datetime
from pathlib import Path
import re
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
# The public hosting status (Resurrection's maintainer's decisions of 2026-12-05), word for word.
WORDING = ('**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met '
           '(docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their '
           'own server before opening a game to the public. **No independent security review** has been done.')
# The first release of this version; the tags before it are Resurrection's.
FIRST = '1.5.0'

README_SECTIONS = ['Screenshots', 'What this version adds', 'Where it comes from', 'What changed from 1.1.2', 'Run it',
                   'Status', 'Documents', 'Historical source and provenance', 'Licenses and credits']
# What the README keeps: the credits, the provenance and the warning.
README_KEEPS = [
    'Eric Stevens and JT Traub', 'DragonPrime Development Team', '**This is a modified version.**',
    'Dragonsys/lotgd-resurrection-enhanced', 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection',
    '`historical-source-1.1.2`', '`bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`', '417 files',
    '`ef92e2df4e27ff29eb596b2b27ce3c9ab2c15187`', 'is not an original LoGD author',
    'is not endorsed by the original authors or by DragonPrime', '**Never host the historical source.**',
    '"A Phoenix 2:33 LLC Project by Jim Lunsford"', 'https://phoenix233.com', 'https://jimlunsford.com',
    'section 4(d) of CC BY-NC-SA 2.0', '"Art by Phoenix 2:33 LLC, CC BY-SA 4.0"', '[LICENSE.txt](LICENSE.txt)',
    '[NOTICE](NOTICE)', '[PROVENANCE.md](docs/PROVENANCE.md)', 'Copyright (c) 2026 Phoenix 2:33 LLC',
    "this version's are by Dragonsys",
]
# Never in the README: a maintainer section, the original project's live game or its process.
README_NEVER = ['About the maintainer', 'How it was built', 'legendofthegreendragon.com', 'open to remote roles',
                'HOW-IT-WAS-BUILT', 'Claude', 'ChatGPT', 'Codex']
# The screenshots the README shows.
SCREENSHOTS = ['docs/images/village.png', 'docs/images/forest-fight.png', 'docs/images/battle-screen.png',
               'docs/images/green-dragon.png', 'docs/images/phone.png']
# The PHP functions of PHP itself that the architecture page names.
PHP_FUNCTIONS = {'password_hash', 'eval', 'sprintf', 'mail'}
CODE_SUFFIXES = {'.php', '.py', '.js', '.css', '.htm', '.yml', '.yaml', '.json', '.neon', '.sh', '.ini'}


def read(name):
    return (ROOT / name).read_text(encoding='utf-8')


def flat(text):
    return ' '.join(text.split())


def git(*arguments):
    return subprocess.run(['git', *arguments], cwd=ROOT, check=True, capture_output=True, text=True).stdout


def sections(text, level='## '):
    """The document's sections at one heading level: [(heading, body)], outside fenced code blocks."""
    found, fence = [], False
    for line in text.splitlines():
        if line.startswith('```'):
            fence = not fence
        if not fence and line.startswith(level):
            found.append([line[len(level):].strip(), []])
        elif found:
            found[-1][1].append(line)
    return [(heading, '\n'.join(body)) for heading, body in found]


def section(text, heading, level='## '):
    return dict(sections(text, level))[heading]


def code_spans(text):
    """The code spans of Markdown text outside fenced blocks."""
    text = re.sub(r'^```.*?^```', '', text, flags=re.M | re.S)
    return re.findall(r'`([^`\n]+)`', text)


def release_tags():
    """Every release and test build tag, without its v, with its date in UTC: {'1.1.0': '2026-12-05', ...}.

    A tag on the commit under test itself is left out: that commit is the release's own version commit, written before
    its tag existed, so it still says "not yet cut" (docs/RELEASE-CHECKLIST.md). Without this, the push that moves `dev`
    to `main` after a release fails until the next change records the cut (maintenance task 71)."""
    head = git('rev-parse', 'HEAD').strip()
    tags = {}
    for line in git('tag', '-l', 'v*', '--format=%(refname:short) %(creatordate:unix) %(*objectname) %(objectname)').splitlines():
        name, stamp, *objects = line.split()
        if re.fullmatch(r'v\d+\.\d+\.\d+(?:-rc\.\d+)?', name) and objects[0] != head:
            tags[name[1:]] = datetime.datetime.fromtimestamp(int(stamp), datetime.timezone.utc).date().isoformat()
    return tags


def version_key(version):
    major, minor, patch, rc = re.fullmatch(r'(\d+)\.(\d+)\.(\d+)(?:-rc\.(\d+))?', version).groups()
    return int(major), int(minor), int(patch), 0 if rc else 1, int(rc or 0)


class ProjectDocumentsTest(unittest.TestCase):
    maxDiff = None

    def test_the_readme_has_its_sections_in_order_and_keeps_its_credits(self):
        readme = read('README.md')
        self.assertEqual(README_SECTIONS, [heading for heading, _ in sections(readme)])
        self.assertTrue(readme.startswith('# Legend of the Green Dragon: Enhanced\n\n'
                                          'Legend of the Green Dragon: Enhanced is '))
        text = flat(readme)
        self.assertEqual([], [kept for kept in README_KEEPS if kept not in text])
        self.assertEqual([], [never for never in README_NEVER if never in readme])
        # The Status section is the one place the version and the public hosting status are stated, so a version
        # commit changes it alone. It names the newest full release tag as the latest release, with the tag's date and
        # its notes, and dev's own version.
        status = flat(section(readme, 'Status'))
        releases = {version: day for version, day in release_tags().items() if '-' not in version}
        latest = max(releases, key=version_key)
        self.assertIn(f'- **Released:** `{latest}`, the latest release, on {releases[latest]}', status)
        self.assertIn(f'[release notes for {latest}](docs/RELEASE-NOTES-{latest}.md)', status)
        current = re.search(r"CURRENT = '([^']+)'", read('src/Version.php')).group(1)
        self.assertIn(f'- **Version:** `dev` is `{current}`', status)
        self.assertIn(WORDING, status)
        others = flat('\n'.join(body for heading, body in sections(readme) if heading != 'Status'))
        self.assertNotIn(current, others)
        self.assertNotIn('approved by the maintainer', others)
        self.assertNotIn('not certified', text.lower())

    def test_the_readme_shows_its_screenshots(self):
        readme = read('README.md')
        for path in SCREENSHOTS:
            with self.subTest(path):
                self.assertIn(path, section(readme, 'Screenshots'))
                data = (ROOT / path).read_bytes()
                self.assertTrue(data.startswith(b'\x89PNG\r\n\x1a\n'), path)

    def test_the_changelog_has_every_release_dated_as_its_tag(self):
        changelog = read('docs/CHANGELOG.md')
        tags = release_tags()
        self.assertIn(FIRST, tags)
        ours = sorted((version for version in tags if version_key(version) >= version_key(FIRST)), key=version_key,
                      reverse=True)
        theirs = sorted((version for version in tags if version_key(version) < version_key(FIRST)), key=version_key,
                        reverse=True)
        self.assertGreaterEqual(len(theirs), 10)
        # This version's releases, each linking its notes, then Resurrection's, each dated as its tag. A -dev version
        # is never tagged and has no entry (docs/VERSIONING.md). A release's own version commit comes before its tag:
        # while the current version is a release with no tag yet, its entry comes first, "not yet cut", and the first
        # change after the cut dates it (docs/RELEASE-CHECKLIST.md).
        current = re.search(r"CURRENT = '([^']+)'", read('src/Version.php')).group(1)
        pending = [f'{current} (not yet cut)'] if '-' not in current and current not in tags else []
        self.assertEqual(pending + [f'{version} ({tags[version]})' for version in ours] + ["Resurrection's releases"],
                         [heading for heading, _ in sections(changelog)])
        for heading, body in sections(changelog):
            if heading == "Resurrection's releases":
                continue
            version = heading.split(' ')[0]
            with self.subTest(version):
                notes = f'RELEASE-NOTES-{version}.md'
                self.assertIn(f'[{notes}]({notes})', flat(body))
                self.assertTrue((ROOT / 'docs' / notes).is_file(), notes)
        earlier = section(changelog, "Resurrection's releases")
        self.assertIn('https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases', flat(earlier))
        self.assertEqual([f'{version} ({tags[version]})' for version in theirs],
                         [heading for heading, _ in sections(earlier, '### ')])

    def test_every_name_on_the_architecture_page_is_in_the_code(self):
        # Tracked, and new files not ignored, as test_doc_links.py reads the tree.
        tracked = git('ls-files', '-co', '--exclude-standard').splitlines()
        code = [path for path in tracked if Path(path).suffix in CODE_SUFFIXES and not path.startswith('docs/')]
        texts = {path: (ROOT / path).read_text(encoding='utf-8', errors='replace') for path in code
                 if (ROOT / path).is_file()}
        everything = '\n'.join(texts.values())
        functions = set(re.findall(r'\bfunction\s+&?(\w+)\s*\(', everything)) | set(re.findall(r'^\s*def (\w+)\(',
                                                                                                    everything, re.M))
        folders = {'/'.join(path.split('/')[:depth]) + '/' for path in tracked for depth in range(1, path.count('/') + 1)}
        missing, checked = [], 0
        for name in code_spans(read('docs/ARCHITECTURE.md')):
            checked += 1
            if name.endswith('()'):
                function = name[:-2]
                if '::' in function:
                    cls, method = function.split('::')
                    files = [text for path, text in texts.items() if path.startswith('src/') and
                             Path(path).stem == cls]
                    ok = any(re.search(rf'function\s+{method}\s*\(', text) for text in files)
                else:
                    ok = function in functions or function in PHP_FUNCTIONS
            elif name.startswith('Resurrection\\'):
                rest = name[len('Resurrection\\'):]
                ok = (ROOT / 'src' / (rest.replace('\\', '/') + '.php')).is_file() if rest else name in everything
            elif '::' in name:
                cls, constant = name.split('::')
                ok = any(Path(path).stem == cls and re.search(rf'const\s+(?:\w+\s+)?{constant}\b', text)
                         for path, text in texts.items() if path.startswith('src/'))
            elif '/' in name:
                # A page's address with a query (`staff/user.php?op=edit`, maintenance task 164, issue #102) is a tracked
                # file the code names with that very query.
                page, _, query = name.partition('?')
                ok = name in tracked or name in folders or (query != '' and page in tracked and name in everything)
            elif re.fullmatch(r'[A-Z][A-Za-z]+', name) and not name.isupper():
                ok = any(Path(path).stem == name for path in tracked if path.startswith(('src/', 'tests/unit/')))
            else:
                ok = name in tracked or re.search(rf'(?<![\w-]){re.escape(name)}(?![\w-])', everything) is not None
            if not ok:
                missing.append(name)
        self.assertGreater(checked, 120)
        self.assertEqual([], missing)


if __name__ == '__main__':
    unittest.main()
