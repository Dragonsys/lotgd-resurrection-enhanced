"""The public hosting gates as two lists, the public hosting status in Jim's words, and the host guide's lists that a
host reads (maintenance tasks 18 and 23).

Jim's decision J1 (2026-11-30) split the public hosting gates into the project's gates, each met or open with its
evidence (docs/SECURITY-STATUS.md, "Public hosting: the project's gates"), and a host checklist that each host completes
on their own server (docs/HOST-GUIDE.md, section 14). His decisions of 2026-12-05 (maintenance task 23, the 1.1.0
version commit) lifted the restriction: one status wording, word for word wherever the status is stated, public game
hosting approved by the maintainer as of 1.1.0, and commercial use never, the license being noncommercial. These checks
keep that true, read without PHP:

- every living document that speaks of the gates points to those two lists and keeps no list of its own (the gap
  list's D1);
- every living place that states the status states it in Jim's words, and no living file states the old status;
  project.json's two flags and scripts/validate-project.py hold hosting approved from 1.1.0 and commercial use never;
- the project's gates are all met, with their evidence, and the one open item is the independent review (J2), which is
  not a gate; the changes ledger and the security record's history keep the old status as written, and the v1.1.0 tag
  message states the new one without Markdown (maintenance task 39 removed Resurrection's other records from docs/);
- the living release notes carry a Status section (D5);
- the staff guide (section 16, D10) names each staff page with the section, the address and the flag label the code
  gives it (lib/staff_shell.php, lib/user_editor.php);
- the personal data list (section 15, D8) names only tables the game makes, and every table it names is one.
"""
import importlib.util
import json
from pathlib import Path
import re
import subprocess
import unittest
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
GUIDE = ROOT / 'docs' / 'HOST-GUIDE.md'
STATUS = ROOT / 'docs' / 'SECURITY-STATUS.md'
GATES = "## Public hosting: the project's gates"
# The living documents that speak of the public hosting gates. Records (dated evidence docs, earlier release notes)
# stay as written.
LIVING = ['README.md', 'docs/SECURITY.md', 'docs/ROADMAP.md', 'docs/MODERN-INSTALLATION.md', 'docs/README.md',
          'docs/RELEASE-NOTES-1.5.0.md', 'docs/HOST-GUIDE.md']
# Jim's status wording (his decisions of 2026-12-05, maintenance task 23), word for word wherever the status is stated.
WORDING = ('**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met '
           '(docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their '
           'own server before opening a game to the public. **No independent security review** has been done.')
# The same words in the same order with no Markdown, for the plain-text places, where Markdown is not rendered: the
# package's INSTALL.txt and the tag message (Jim's brief for maintenance task 23b, 2026-12-05). Task 23 put the
# asterisks there too, and a reader saw them as they are.
PLAIN = ('Public hosting: approved by the maintainer as of 1.1.0. Every project gate is met '
         '(docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their '
         'own server before opening a game to the public. No independent security review has been done.')
# The plain-text files that state the status (the tag message is checked where the checklist holds it).
PLAIN_TEXT = ['docs/package/INSTALL.txt']
# The status as it stood until then, in the words the documents used; no living file says any of them now.
OLD = ['not certified for public game hosting', 'keeps `public_game_hosting_approved` at `false`',
       'public hosting is not approved']
# Every living place that states the status (the gap list's section 7, the package's INSTALL.txt for its D6, the
# changelog's entries and the latest release notes).
STATED = ['README.md', 'docs/SECURITY.md', 'docs/SECURITY-STATUS.md', 'docs/ROADMAP.md', 'docs/HOST-GUIDE.md',
          'docs/MODERN-INSTALLATION.md', 'docs/RELEASE-NOTES-1.5.0.md', 'docs/README.md', 'docs/CHANGELOG.md',
          'docs/package/INSTALL.txt']
# The last commit before the lift: maintenance task 22f's, the one 1.1.0-rc.3 was cut from.
BEFORE_LIFT = '29161f1d44460a3e28e973fe0cc0a18751c943a6'
HISTORY = '## History (as recorded)'


def read(path):
    return (ROOT / path).read_text(encoding='utf-8')


def flat(text):
    return ' '.join(text.split())


def section(text, heading):
    level = len(heading) - len(heading.lstrip('#'))
    lines = text.splitlines()
    start = lines.index(heading) + 1
    for index in range(start, len(lines)):
        if lines[index].startswith('#') and len(lines[index]) - len(lines[index].lstrip('#')) <= level:
            return '\n'.join(lines[start:index])
    return '\n'.join(lines[start:])


def git(*arguments):
    return subprocess.run(['git', *arguments], cwd=ROOT, check=True, capture_output=True, text=True).stdout


def links_as_text(text):
    """A text with each Markdown link to a file that is not in docs/ any more written as its words, as maintenance task
    39 wrote them when it removed Resurrection's records."""
    def word(match):
        target = match.group(2).split('#')[0]
        if target.startswith(('http://', 'https://', 'mailto:')) or not target:
            return match.group(0)
        return match.group(0) if (ROOT / 'docs' / target).exists() else match.group(1)
    return re.sub(r'\[([^\]]+)\]\(([^)\s]+)\)', word, text)


def living(path, text=None):
    """The part of a living file that speaks for today. The security record's "History (as recorded)" is a record, kept
    as written."""
    text = read(path) if text is None else text
    if path == 'docs/SECURITY-STATUS.md':
        text = text[:text.index(HISTORY)]
    return text


def records(paths):
    """The records among files: the dated evidence and lists in docs/ and the release notes of a version tagged by the
    lift (its tag on BEFORE_LIFT or an earlier commit). They are kept as written: a later task only appends to them.
    A version tagged after the lift was living at the lift: maintenance task 23 made the 1.1.0 notes state the lift,
    and v1.1.0 was cut after it, so counting it here would compare those notes with their text before the lift, which
    no commit after the v1.1.0 tag could pass (maintenance task 24)."""
    tagged = {name[1:] for name in git('tag', '-l', 'v*', '--merged', BEFORE_LIFT).split()}
    return [path for path in paths if re.fullmatch(r'docs/[^/]+-\d{8}\.md', path) or
            (re.fullmatch(r'docs/RELEASE-NOTES-(.+)\.md', path) and
             re.fullmatch(r'docs/RELEASE-NOTES-(.+)\.md', path).group(1) in tagged)]


def validator():
    spec = importlib.util.spec_from_file_location('validate_project', ROOT / 'scripts' / 'validate-project.py')
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def table_rows(text):
    """The body rows of the Markdown tables in a text, each a list of its cells."""
    rows = []
    for line in text.splitlines():
        if line.startswith('|') and not re.match(r'\|\s*-', line):
            rows.append([cell.strip() for cell in line.strip().strip('|').split(' | ')])
    return rows


class PublicHostingListsTests(unittest.TestCase):
    def test_every_living_document_points_to_the_two_lists(self):
        for path in LIVING:
            with self.subTest(path):
                text = flat(read(path))
                if path != 'docs/HOST-GUIDE.md':
                    self.assertRegex(text, r'HOST-GUIDE\.md(#14-the-host-checklist|`?, section 14|\]\(HOST-GUIDE\.md\), section 14)'
                                     r'|host guide, section 14|the host guide, section 14')
                self.assertIn('SECURITY-STATUS.md', text)
                # No document keeps its own list: the roadmap's "Public hosting" was the list two of them pointed to.
                self.assertNotIn('`ROADMAP.md`, "Public hosting"', text)
                self.assertNotIn('a supervised scheduler', text)
        self.assertIn('[section 14](#14-the-host-checklist)', read('docs/HOST-GUIDE.md'))
        self.assertIn("\"Public hosting: the project's gates\"", flat(read('docs/HOST-GUIDE.md')))

    def test_every_living_place_states_the_status_in_jims_words(self):
        # Maintenance task 23 (Jim's decisions of 2026-12-05): the wording, word for word, wherever the status is stated.
        # The plain-text places state it in the same words with no Markdown (maintenance task 23b), and no other place
        # does: the words are Jim's and only the asterisks go.
        self.assertEqual(WORDING.replace('**', ''), PLAIN)
        for path in STATED:
            with self.subTest(path):
                if path in PLAIN_TEXT:
                    self.assertTrue(PLAIN in flat(read(path)), f"{path} does not state the status in Jim's words")
                    self.assertNotIn('**', read(path))
                else:
                    self.assertTrue(WORDING in flat(living(path)), f"{path} does not state the status in Jim's words")
        # Every file that states the status and is not Markdown is one of the plain-text places (the tests' own
        # constants aside).
        paths = git('ls-files', '-co', '--exclude-standard').splitlines()
        plain = [path for path in paths if not path.endswith('.md') and not path.startswith('tests/') and
                 (ROOT / path).is_file() and 'approved by the maintainer as of 1.1.0' in
                 flat((ROOT / path).read_text(encoding='utf-8', errors='replace')).replace('*', '')]
        self.assertEqual(PLAIN_TEXT, plain)
        # Where each states it: the banners of the security pages, the host guide's top and its section 14, the README's
        # and the latest notes' Status, and the roadmap's "Public hosting".
        for path in ['docs/SECURITY.md', 'docs/SECURITY-STATUS.md']:
            with self.subTest(path):
                paragraphs = read(path).split('\n\n')
                self.assertTrue(paragraphs[0].startswith('# '))
                self.assertEqual(WORDING, flat(paragraphs[1]))
        guide = read('docs/HOST-GUIDE.md')
        self.assertIn(WORDING, flat(guide[:guide.index('\n## 1. ')]))
        self.assertIn(WORDING, flat(section(guide, '## 14. The host checklist')))
        self.assertIn(WORDING, flat(section(read('README.md'), '## Status')))
        self.assertIn(WORDING, flat(section(read('docs/RELEASE-NOTES-1.5.0.md'), '## Status')))
        self.assertIn(WORDING, flat(section(read('docs/ROADMAP.md'), '### Public hosting')))

    def test_no_living_file_states_the_old_status(self):
        # The wording that the lift replaced is in no living file: only in the records, which stay as written, in the
        # changes ledger's old column, in the security record's history, and in these tests.
        paths = git('ls-files', '-co', '--exclude-standard').splitlines()
        kept = set(records(paths)) | {'docs/CHANGES-FROM-1.1.2.md'}
        checked = 0
        for path in paths:
            if path in kept or path.startswith('tests/') or not (ROOT / path).is_file():
                continue
            try:
                text = (ROOT / path).read_text(encoding='utf-8')
            except UnicodeDecodeError:
                continue
            text = flat(living(path, text)).lower()
            checked += 1
            with self.subTest(path):
                self.assertEqual([], [old for old in OLD if old in text])
        self.assertGreater(checked, 400)
        self.assertNotIn('not certified', flat(read('README.md')).lower())

    def test_project_json_approves_hosting_from_1_1_0_and_never_commercial_use(self):
        # Hosting approved by the maintainer as of 1.1.0; commercial use never, the license being noncommercial. main is
        # 1.1.1-dev since maintenance task 24, the first commit after the v1.1.0 tag, and stays approved; dev is 1.5.0-dev
        # since maintenance task 31, and 1.5.0, this modified version's first release, since task 32; dev is 1.5.1-dev since task 33, and 1.6.0-dev since task 34; 1.6.0, the second release, since task 70; 1.6.1-dev since task 71.; 1.6.1, the third release, since task 81; 1.6.2-dev since task 82; 1.7.0-dev since task 84; 1.7.0, the fourth release, since task 101; 1.8.0-dev since task 103; 1.8.0, the fifth release, since task 135; 1.9.0-dev since task 136; 1.9.0, the sixth release, since task 157; 1.10.0-dev since task 158; 2.0.0-dev since task 159
        meta = json.loads(read('project.json'))
        self.assertIs(True, meta['public_game_hosting_approved'])
        self.assertIs(False, meta['commercial_use_approved'])
        self.assertEqual('2.0.0-dev', meta['version'])

    def test_the_validator_holds_both_flags(self):
        meta = json.loads(read('project.json'))
        check = validator()
        self.assertEqual('1.1.0', check.HOSTING_APPROVED_FROM)
        self.assertIsNone(check.approval_problem(meta['version'], meta['public_game_hosting_approved'],
                                                 meta['commercial_use_approved']))
        for version, hosting, commercial in [('1.1.0', True, False), ('1.1.1-dev', True, False), ('1.1.1', True, False), ('1.5.0-dev', True, False), ('1.5.0', True, False), ('1.5.1-dev', True, False), ('1.6.0-dev', True, False),
                                             ('1.2.0-dev', True, False), ('1.2.0-rc.1', True, False), ('1.10.0', True, False),
                                             ('2.0.0', True, False),
                                             ('1.1.0-rc.3', False, False), ('1.1.0-dev', False, False),
                                             ('1.0.0', False, False), ('0.9.9', False, False)]:
            with self.subTest(f'{version} {hosting} {commercial}'):
                self.assertIsNone(check.approval_problem(version, hosting, commercial))
        for version, hosting, commercial in [('1.1.0', False, False), ('1.1.0', True, True), ('1.1.0', False, True),
                                             ('1.1.0', 1, False), ('1.1.0', 'true', False), ('1.1.0', True, 0),
                                             ('1.1.0', True, None), ('1.1.0-rc.3', True, False),
                                             ('1.1.0-dev', True, False), ('1.0.0', True, False),
                                             ('1.0.0', False, True), ('v1.1.0', True, False), ('1.1', True, False)]:
            with self.subTest(f'{version} {hosting} {commercial}'):
                self.assertIsNotNone(check.approval_problem(version, hosting, commercial))
        # The validator itself: project.json passes, and either flag the other way fails it.
        self.assertEqual('PASS', check.validate()['status'])
        real = Path.read_text
        for changes, words in [({'public_game_hosting_approved': False}, 'public_game_hosting_approved must be true'),
                               ({'commercial_use_approved': True}, 'commercial_use_approved must stay false')]:
            def changed(path, *arguments, **keywords):
                text = real(path, *arguments, **keywords)
                return json.dumps({**json.loads(text), **changes}) if path == ROOT / 'project.json' else text
            with self.subTest(words), mock.patch.object(Path, 'read_text', changed):
                with self.assertRaisesRegex(ValueError, words):
                    check.validate()

    def test_the_project_gates_are_met_with_their_evidence_and_the_review_stays_open(self):
        gates = section(STATUS.read_text(encoding='utf-8'), GATES)
        items = re.findall(r'^- \[( |x)\] (.*(?:\n  .*)*)', gates, re.M)
        self.assertGreaterEqual(len(items), 17)
        for mark, text in items:
            with self.subTest(text[:60]):
                # Each met gate names its evidence: a record, a row of this file, a test or a section of the guide.
                if mark == 'x':
                    self.assertRegex(text, r'`[^`]+\.(md|py|php)`|row "|section \d+')
        # Every gate is met (Jim's decisions of 2026-12-05). The one open item is the independent review, which is not
        # a gate (J2): it says hosting is approved without it.
        open_items = [flat(text) for mark, text in items if mark == ' ']
        self.assertEqual(1, len(open_items))
        self.assertIn('An independent security review', open_items[0])
        self.assertIn('Public hosting is approved without it, by the maintainer, as of `1.1.0`', open_items[0])
        self.assertIn('Open, and not a gate:', gates)
        met = [flat(text) for mark, text in items if mark == 'x']
        decision = [text for text in met if text.startswith("Jim's decision to lift the restriction")]
        lift = [text for text in met if text.startswith('The lift:')]
        self.assertEqual(1, len(decision))
        self.assertEqual(1, len(lift))
        self.assertIn('`commercial_use_approved` kept false', decision[0])
        self.assertIn('`MAINT23-1.1.0-VERSION-20261205.md`', lift[0])
        self.assertIn('`HOST-GUIDE.md`, section 14', gates)
        # The host's items are on the host checklist, not here.
        self.assertNotRegex(gates, r'- \[ \] (Production TLS|Isolation|Backup|Monitoring|A supervised)')

    def test_the_release_notes_state_the_status_in_a_status_section(self):
        status = flat(section(read('docs/RELEASE-NOTES-1.5.0.md'), '## Status'))
        self.assertIn(f'- {WORDING}', status)
        self.assertNotIn('not certified', status.lower())

    def test_the_records_of_the_old_status_stay_as_written(self):
        # Maintenance task 39 removed Resurrection's records from docs/ (they are in the history and in Resurrection's
        # repository at v1.1.0), writing each link to one as its words. What stays keeps the old status as written.
        # The changes ledger keeps every row it had at the lift, and adds the lift's, with the old wording and the new.
        ledger = read('docs/CHANGES-FROM-1.1.2.md')
        before = links_as_text(git('show', f'{BEFORE_LIFT}:docs/CHANGES-FROM-1.1.2.md'))
        rows = [line for line in before.splitlines() if line.startswith('| ')]
        self.assertGreater(len(rows), 50)
        self.assertEqual([], [line[:80] for line in rows if line not in ledger])
        row = [line for line in ledger.splitlines() if line.startswith('| The public hosting status |')]
        self.assertEqual(1, len(row))
        self.assertIn('"Not certified for public game hosting"', row[0])
        self.assertIn(WORDING, row[0])
        # The security record's history, as written.
        status = read('docs/SECURITY-STATUS.md')
        then = links_as_text(git('show', f'{BEFORE_LIFT}:docs/SECURITY-STATUS.md'))
        self.assertEqual(then[then.index(HISTORY):], status[status.index(HISTORY):])
        # The v1.1.0 tag message: Jim's words with no Markdown (maintenance task 23b), as in the package's INSTALL.txt.
        message = git('cat-file', '-p', 'v1.1.0').split('\n\n', 1)[1]
        self.assertEqual('Legend of the Green Dragon - Resurrection 1.1.0', message.splitlines()[0])
        self.assertIn(PLAIN, flat(message))
        self.assertNotIn('**', message)
        self.assertTrue(message.isascii())

    def test_the_staff_guide_names_each_page_with_its_section_and_flag(self):
        shell = read('lib/staff_shell.php')
        entries = {label: (head, address, flag) for head, label, address, flag in
                   re.findall(r"^\s+'\w+' => \['(\w*)', '([^']+)', '([^']+)', (SU_\w+|0)\],", shell, re.M)}
        self.assertIn('Accounts', entries)
        editor = read('lib/user_editor.php')
        labels = {flag: label.replace("\\'", "'") for flag, label in
                  re.findall(r"(SU_\w+) => '((?:[^'\\]|\\.)*)'", editor)}
        self.assertIn('SU_EDIT_USERS', labels)
        guide = section(GUIDE.read_text(encoding='utf-8'), '## 16. What staff find where')
        seen = set()
        previous = None
        for heading, pages, flag, _records in [row for row in table_rows(guide) if row[0] != 'Heading']:
            flag = previous if flag == 'the same' else flag
            previous = flag
            names = [name.strip() for name in re.split(r',| and ', re.sub(r'\s*\([^)]*\)', '', pages))]
            for name in names:
                if name not in entries:
                    continue
                with self.subTest(name):
                    head, address, su = entries[name]
                    self.assertEqual(head, heading)
                    self.assertEqual(labels[su], flag)
                    if f'(`{address}`)' not in pages:
                        self.assertNotIn(f'{name} (`', pages)
                    seen.add(name)
        # Every entry with a page is in the guide, except Loot (no loot editor ships) and the two ends.
        self.assertEqual(sorted(set(entries) - {'Staff home', 'Back to the game', 'Loot'}), sorted(seen))
        # The labels the guide names for flags beyond a page are the flag editor's own.
        whole = flat(section(GUIDE.read_text(encoding='utf-8'), '## 16. What staff find where'))
        for su in ['SU_MEGAUSER', 'SU_RAW_SQL', 'SU_DEVELOPER', 'SU_INFINITE_DAYS', 'SU_DEBUG_OUTPUT', 'SU_NEVER_EXPIRE']:
            self.assertIn(f'"{labels[su]}"', whole, su)

    def test_the_personal_data_list_names_the_game_s_own_tables(self):
        tables = set(re.findall(r"^\t'(\w+)'=>array\(", read('lib/all_tables.php'), re.M))
        # The account mail tables are made from their own schema (lib/installer/fresh_install.php).
        mail = read('lib/installer/fresh_install.php')
        mail = mail[mail.index('function resurrection_account_mail_schema()'):]
        tables |= set(re.findall(r"^        '(\w+)' => \[", mail[:mail.index('\n}\n')], re.M))
        self.assertIn('accounts', tables)
        data = section(GUIDE.read_text(encoding='utf-8'), '## 15. Personal data the game keeps')
        named = set()
        for row in table_rows(data):
            if row[0] == 'What':
                continue
            for name in re.findall(r'`(\w+)`', row[1]):
                named.add(name)
        self.assertTrue(named)
        self.assertEqual([], sorted(named - tables))
        for table in ['accounts', 'accounts_output', 'commentary', 'moderatedcomments', 'mail', 'petitions', 'debuglog',
                      'gamelog', 'faillog', 'account_mail_log', 'account_tokens', 'referers', 'news', 'bans',
                      'pollresults', 'module_userprefs']:
            self.assertIn(table, named)
        self.assertIn('section 7, "What deleting a character removes"', flat(data))
        self.assertIn('not legal advice', flat(data))


if __name__ == '__main__':
    unittest.main()
