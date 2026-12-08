"""The front-door documents say what is true and keep what must stay (maintenance task 22).

Jim's decisions of 2026-12-04 (ROADMAP.md, "1.1.0"): the README credits who did what by the Git history and ends with
"About the maintainer"; three new documents, docs/HOW-IT-WAS-BUILT.md, CHANGELOG.md and docs/ARCHITECTURE.md. These
checks read the files and Git's own history and tags, with no PHP, database or network:

- the README's sections stand in the brief's order, with the credits, the provenance and the warning never to host the
  historical source, and the maintainer section in Jim's words; its Status section states the version, the public
  hosting status in Jim's words (maintenance task 23) and the live game's link, and names the newest full release tag
  as the latest release, with its date (maintenance task 24, after the v1.1.0 tag);
- the README and the case study credit the AI tools by the Git history, and neither says Jim wrote code;
- the case study's commit table is the Git history at 29161f1 (maintenance task 23 brought it to 1.1.0; task 22 wrote
  it at 8750686), every commit it names is there on its date, and its counts of PHP and art are the trees';
- the changelog has one entry per release tag, dated as the tag in UTC, and the version in progress, each linking its
  notes; a -dev version, never tagged and with no notes of its own, has none (maintenance task 24);
- every name the architecture page sets in code type is in the code.

Links are checked by test_doc_links.py, and the credit's wording by test_credit_wording.py.
"""
import collections
import datetime
import importlib.util
from pathlib import Path
import re
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
# The commit the case study counts at: the last one before maintenance task 23, the 1.1.0 version commit, which
# brought it to 1.1.0 (maintenance task 22 wrote it, counted at 8750686, the last commit before that task).
AT = '29161f1d44460a3e28e973fe0cc0a18751c943a6'
# Jim's public hosting status (his decisions of 2026-12-05), word for word, and the live game the README links (his
# decisions of 2026-12-04, maintenance task 22b).
WORDING = ('**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met '
           '(docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their '
           'own server before opening a game to the public. **No independent security review** has been done.')
LIVE_GAME = '[legendofthegreendragon.com](https://legendofthegreendragon.com/)'

README_SECTIONS = ['Screenshots', 'Where it comes from', 'What changed from 1.1.2', 'How it was built', 'Run it',
                   'Status', 'Documents', 'Historical source and provenance', 'Licenses and credits',
                   'About the maintainer']
# What the README keeps: the credits, the provenance and the warning (the brief's DO 3).
README_KEEPS = [
    'Eric Stevens and JT Traub', "based on Seth Able's Legend of the Red Dragon", 'DragonPrime Development Team',
    'uploaded the 1.1.2 source to GitHub in 2019', '`historical-source-1.1.2`',
    '`bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`', '417 files', '`ef92e2df4e27ff29eb596b2b27ce3c9ab2c15187`',
    'He is not an original LoGD author', 'is not endorsed by the original authors or by DragonPrime',
    '**Never host the historical source.**', 'Do not deploy it to a server the Internet can reach.',
    '"A Phoenix 2:33 LLC Project by Jim Lunsford"', 'https://phoenix233.com', 'https://jimlunsford.com',
    'section 4(d) of CC BY-NC-SA 2.0', '"Art by Phoenix 2:33 LLC, CC BY-SA 4.0"', '[LICENSE.txt](LICENSE.txt)',
    '[NOTICE](NOTICE)', '[PROVENANCE.md](docs/PROVENANCE.md)', 'Copyright (c) 2026 Phoenix 2:33 LLC',
]
README_BUILT = [
    'ChatGPT (OpenAI)', "OpenAI's Codex for the first four commits", 'from 2026-09-13 to 2026-10-13',
    'Claude (Anthropic)', 'from 2026-10-14', '`a808579`', 'added on 2026-10-15', 'docs/HOW-IT-WAS-BUILT.md',
]
MAINTAINER = ('Jim Lunsford builds web applications, independent publishing systems and open-source software. His '
              'work spans product development and legacy software modernization, using directed AI-assisted '
              'development: he defines the requirements and reviews the output himself.')
# Each featured project: its name, the link its name carries, its description and the website line after it, as Jim's
# GitHub profile gives them (its README, github.com/jimlunsford/jimlunsford, at 8c4af68 of 2026-11-28); this project's
# entry is "this project." (the brief's DO 3).
PROJECTS = [
    ('Only Empowerment', 'https://github.com/jimlunsford/only-empowerment',
     'A free, privacy-focused interactive educational platform built around four original personal development '
     'frameworks. Developed with TypeScript, Preact, and Vite, with an emphasis on accessibility and user privacy.',
     '[Live website](https://onlyempowerment.com/).'),
    ('Bonumark Stream', 'https://github.com/jimlunsford/bonumarkstream',
     'An open-source microblogging and independent publishing platform built with PHP and MariaDB. Features include '
     'content portability, customizable themes, and optional ActivityPub federation.',
     '[Project website](https://bonumark.org/).'),
    ('Legend of the Green Dragon: Resurrection', None, 'this project.', None),
    ('Proof', 'https://github.com/jimlunsford/proof',
     'A custom WordPress theme developed specifically for independent authorship, long-form content, books, and digital '
     'publishing.', '[Live website](https://jimlunsford.com/).'),
    ('Microblog Stream Theme', 'https://github.com/jimlunsford/microblog-stream-theme',
     'A presentation-layer theme for Bonumark Stream built around CSS and declarative configuration, without introducing '
     'application-level dependencies.', None),
]
OPEN_TO_WORK = ('Jim is open to remote roles, or roles near Columbus, Indiana, in web applications, WordPress and '
                'publishing, product implementation, QA and testing, technical support, documentation and technical '
                'operations: [Work With Jim](https://jimlunsford.com/work-with-jim/), or his '
                '[contact page](https://jimlunsford.com/contact-jim-lunsford/).')
# Never said: that Jim wrote the code (the brief's WRITING rule).
WROTE_CODE = re.compile(r'\b(?:Jim|Lunsford|he)\s+(?:also\s+)?(?:wrote|writes|coded|codes|programmed|hand-coded)\b'
                        r'|\bwritten\s+by\s+Jim\b|\bJim(?:\s+Lunsford)?\'s\s+code\b', re.I)
# The commits the case study names, with the author date (in the commit's own time zone) and author it gives them.
NAMED = {
    '1a333fe': ('2019-07-30', 'Jim Lunsford'), 'bdc29df': ('2019-07-30', 'Jim Lunsford'),
    '5c7397e': ('2026-09-13', 'Codex'), '7e57ed5': ('2026-10-04', 'Jim Lunsford'),
    'a808579': ('2026-10-14', 'Jim Lunsford'), '3517a6c': ('2026-10-15', 'Jim Lunsford'),
    'cbc0cf4': ('2026-10-15', 'Claude'), '281fcf0': ('2026-11-06', 'Jim Lunsford'),
    '0d078df': ('2026-10-23', 'Jim Lunsford'), '29161f1': ('2026-12-05', 'Claude'),
}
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


def table(text, first):
    """The rows of the Markdown table whose header row starts with the cell `first`, each a list of its cells."""
    rows, inside = [], False
    for line in text.splitlines():
        cells = [cell.strip() for cell in line.strip().strip('|').split('|')] if line.startswith('|') else None
        if cells and cells[0] == first:
            inside = True
            continue
        if inside and cells is None:
            break
        if inside and not re.match(r'\|\s*-', line):
            rows.append(cells)
    return rows


def commits(at=AT):
    """Every commit reachable from at, oldest first by author time: (short hash, author, author date as the commit
    records it, merge, body)."""
    out = git('log', '--format=%h%x1f%an%x1f%ad%x1f%at%x1f%P%x1f%B%x1e', '--date=format:%Y-%m-%d', '--abbrev=7', at)
    found = []
    for record in out.split('\x1e'):
        record = record.strip('\n')
        if not record:
            continue
        short, author, date, stamp, parents, body = record.split('\x1f', 5)
        found.append((int(stamp), short, author, date, len(parents.split()) > 1, body))
    return [row[1:] for row in sorted(found)]


def era(author, date, merge, body):
    """The column of the case study's table a commit counts in."""
    if date < '2020':
        return '1.1.2 preserved'
    if merge:
        return 'Merge of PR #1'
    if author == 'Codex':
        return 'ChatGPT era: Codex'
    if author == 'Claude':
        return 'Claude: as author'
    if 'Co-Authored-By: Claude' in body:
        return "Claude: under Jim's name, co-authored"
    return "ChatGPT era: under Jim's name"


def blobs(at, names):
    """The contents of the named files at a commit, read with one git cat-file."""
    request = ''.join(f'{at}:{name}\n' for name in names)
    out = subprocess.run(['git', 'cat-file', '--batch'], cwd=ROOT, input=request.encode('utf-8'), check=True,
                         capture_output=True).stdout
    contents, offset = {}, 0
    for name in names:
        header_end = out.index(b'\n', offset)
        size = int(out[offset:header_end].split()[2])
        contents[name] = out[header_end + 1:header_end + 1 + size]
        offset = header_end + 1 + size + 1
    return contents


def package_module():
    spec = importlib.util.spec_from_file_location('build_release_package', ROOT / 'scripts' / 'build-release-package.py')
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def release_tags():
    """Every release and test build tag, without its v, with its date in UTC: {'1.1.0': '2026-12-05', ...}."""
    tags = {}
    for line in git('tag', '-l', 'v*', '--format=%(refname:short) %(creatordate:unix)').splitlines():
        name, stamp = line.split()
        if re.fullmatch(r'v\d+\.\d+\.\d+(?:-rc\.\d+)?', name):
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
        self.assertTrue(readme.startswith('# Legend of the Green Dragon - Resurrection\n\nResurrection is '))
        text = flat(readme)
        self.assertEqual([], [kept for kept in README_KEEPS if kept not in text])
        # The Status section is the one place the version and the public hosting status are stated, so a version
        # commit changes it alone (maintenance task 22's DO 3). Since the 1.1.0 version commit (maintenance task 23)
        # the status is Jim's wording, word for word, and the section links the live game. Since the first commit after
        # the v1.1.0 tag (maintenance task 24) it names the newest full release tag as the latest release, with the
        # tag's date and its notes, and main's own version, and no longer says what holds "until then".
        status = flat(section(readme, 'Status'))
        releases = {version: day for version, day in release_tags().items() if '-' not in version}
        latest = max(releases, key=version_key)
        self.assertIn(f'- **Released:** `{latest}`, the latest release, on {releases[latest]}', status)
        self.assertIn(f'[release notes for {latest}](docs/RELEASE-NOTES-{latest}.md)', status)
        current = re.search(r"CURRENT = '([^']+)'", read('src/Version.php')).group(1)
        # Maintenance task 31: this modified version works on dev, which carries the -dev version.
        self.assertIn(f'- **Version:** `dev` is `{current}`', status)
        self.assertNotIn('until then', status.lower())
        self.assertIn(f'- {WORDING}', status)
        self.assertIn(f'- **Play it:** the live game is at {LIVE_GAME}.', status)
        others = flat('\n'.join(body for heading, body in sections(readme) if heading != 'Status'))
        self.assertNotIn('1.1.0-rc.3', others)
        self.assertNotIn('approved by the maintainer', others)
        self.assertNotIn('legendofthegreendragon.com', others)
        self.assertNotIn('not certified', text.lower())

    def test_the_readme_credits_the_builders_by_the_git_history(self):
        built = flat(section(read('README.md'), 'How it was built'))
        self.assertEqual([], [phrase for phrase in README_BUILT if phrase not in built])
        modern = [row for row in commits() if row[2] >= '2020']
        # Codex made the first four commits of the modernization.
        self.assertEqual(['Codex'] * 4, [row[1] for row in modern[:4]])
        self.assertNotEqual('Codex', modern[4][1])
        # a808579 is the first commit Claude made or co-authored, on 2026-10-14; none came before it.
        claude = [row for row in modern if row[1] == 'Claude' or 'Co-Authored-By: Claude' in row[4]]
        self.assertEqual(('a808579', '2026-10-14'), (claude[0][0], claude[0][2]))
        # Before it, the ChatGPT era: its last commit 7e57ed5, on 2026-10-04.
        before = [row for row in modern if row[2] < '2026-10-14' and not row[3]]
        self.assertEqual(('7e57ed5', '2026-10-04'), (before[-1][0], before[-1][2]))
        # CLAUDE.md was added on 2026-10-15, by 3517a6c.
        added = git('log', '--diff-filter=A', '--format=%h %ad', '--date=format:%Y-%m-%d', '--abbrev=7', AT, '--',
                    'CLAUDE.md').split()
        self.assertEqual(['3517a6c', '2026-10-15'], added[-2:])

    def test_no_document_says_jim_wrote_code(self):
        for name in ['README.md', 'docs/HOW-IT-WAS-BUILT.md', 'docs/CHANGELOG.md', 'docs/ARCHITECTURE.md']:
            with self.subTest(name):
                self.assertEqual([], WROTE_CODE.findall(flat(read(name))))
        self.assertIn('He did not write the code', flat(read('docs/HOW-IT-WAS-BUILT.md')))

    def test_the_maintainer_section_is_in_jims_words(self):
        about = section(read('README.md'), 'About the maintainer')
        paragraphs = [flat(block) for block in re.split(r'\n\s*\n', about.strip())]
        self.assertEqual(MAINTAINER, paragraphs[0])
        self.assertEqual('Featured projects:', paragraphs[1])
        items = []
        for linked, link, plain, text in re.findall(r'^- \*\*(?:\[(.+?)\]\((.+?)\)|(.+?)):\*\* (.*(?:\n  .*)*)', about, re.M):
            text = flat(text)
            website = re.search(r' (\[[^\]]+\]\([^)]+\)\.)\Z', text)
            items.append((linked or plain, link or None, text[:website.start()] if website else text,
                          website.group(1) if website else None))
        self.assertEqual(PROJECTS, items)
        self.assertEqual(OPEN_TO_WORK, paragraphs[-1])
        self.assertNotIn('recover', about.lower())

    def test_the_case_studys_commit_table_is_the_git_history(self):
        study = read('docs/HOW-IT-WAS-BUILT.md')
        counted = collections.Counter()
        for _, author, date, merge, body in commits():
            counted[(date[:7], era(author, date, merge, body))] += 1
        header = None
        for line in study.splitlines():
            if line.startswith('| Month |'):
                header = [cell.strip() for cell in line.strip().strip('|').split('|')]
        self.assertIsNotNone(header)
        columns = header[1:-1]
        self.assertEqual({column for _, column in counted}, set(columns))
        rows = table(study, 'Month')
        months = sorted({month for month, _ in counted})
        self.assertEqual(months + ['All'], [row[0] for row in rows])
        for row in rows:
            month, values, total = row[0], [int(cell or 0) for cell in row[1:-1]], int(row[-1])
            with self.subTest(month):
                if month == 'All':
                    expected = [sum(n for (_, c), n in counted.items() if c == column) for column in columns]
                else:
                    expected = [counted.get((month, column), 0) for column in columns]
                self.assertEqual(expected, values)
                self.assertEqual(sum(expected), total)
        # The commits it names are there, on the dates and under the names it gives.
        found = {short: (date, author) for short, author, date, _, _ in commits()}
        for short, expected in NAMED.items():
            with self.subTest(short):
                self.assertIn(f'`{short}`', study)
                self.assertEqual(expected, found[short])
        named = set(re.findall(r'`([0-9a-f]{7})`', study))
        self.assertEqual(set(), named - set(found), 'a commit the page names is not in Git')

    def test_the_case_studys_counts_of_php_and_art_are_the_trees(self):
        study = flat(read('docs/HOW-IT-WAS-BUILT.md'))
        package = package_module()
        guide = git('show', f'{AT}:docs/HOST-GUIDE.md')
        entries = package.list_entries(guide, package.HEADING)
        tree = git('ls-tree', '-r', '--name-only', AT).splitlines()
        shipped = sorted({path for path in tree for entry in entries if package.selected(entry, path)})
        php = [path for path in shipped if path.endswith('.php')]
        lines = sum(text.count(b'\n') for text in blobs(AT, php).values())
        self.assertIn(f'| PHP in the release package | {len(php)} files, {lines:,} lines |', study)
        historical = [path for path in git('ls-tree', '-r', '--name-only', 'historical-source-1.1.2').splitlines()]
        old_php = [path for path in historical if path.endswith('.php')]
        old_lines = sum(text.count(b'\n') for text in blobs('historical-source-1.1.2', old_php).values())
        self.assertIn(f"| PHP in 1.1.2's source | {len(old_php)} files, {old_lines:,} lines, of its {len(historical)} "
                      'files |', study)
        art = collections.Counter(path.split('/')[1] + ('/' + path.split('/')[2] if path.startswith('assets/portraits/')
                                                         else '') for path in tree
                                  if path.startswith('assets/') and path.endswith('.svg'))
        self.assertIn(f"| Original art | {sum(art.values())} SVG files: {art['scenes']} scenes, "
                      f"{art['portraits/creature']} creature, {art['portraits/master']} master and "
                      f"{art['portraits/race']} race portraits, {art['icons']} icons and the dragon-eye mark |", study)
        self.assertEqual(1, art['brand'])

    def test_the_changelog_has_every_build_dated_as_its_tag(self):
        changelog = read('docs/CHANGELOG.md')
        headings = [heading for heading, _ in sections(changelog)]
        tags = release_tags()
        self.assertGreaterEqual(len(tags), 8)
        current = re.search(r"CURRENT = '([^']+)'", read('src/Version.php')).group(1)
        expected = {version: f'{version} ({day})' for version, day in tags.items()}
        # A -dev version is never tagged and has no notes of its own (docs/VERSIONING.md), so it has no entry: the
        # changelog then lists exactly the tags (maintenance task 24, main at 1.1.1-dev after the v1.1.0 tag).
        if current not in tags and not current.endswith('-dev'):
            expected[current] = f'{current} (not yet cut)'
            release = current.split('-')[0]
            if release != current and release not in tags:
                expected[release] = f'{release} (in progress)'
        order = sorted(expected, key=version_key, reverse=True)
        self.assertEqual([expected[version] for version in order], headings)
        for heading, body in sections(changelog):
            version = heading.split(' ')[0]
            with self.subTest(version):
                # The changelog is in docs/ since maintenance task 37, beside the notes it links.
                notes = f'RELEASE-NOTES-{version}.md'
                self.assertIn(f'[{notes}]({notes})', flat(body))
                self.assertTrue((ROOT / 'docs' / notes).is_file(), notes)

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
                ok = name in tracked or name in folders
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
