"""The public hosting gates as two lists, and the host guide's lists that a host reads (maintenance task 18).

Jim's decision J1 (2026-11-30) split the public hosting gates into the project's gates, each met or open with its
evidence (docs/SECURITY-STATUS.md, "Public hosting: the project's gates"), and a host checklist that each host completes
on their own server (docs/HOST-GUIDE.md, section 14). These checks keep that true, read without PHP:

- every living document that speaks of the gates points to those two lists and keeps no list of its own (the gap
  list's D1), and states the restriction as it stands: not certified for public game hosting, no independent security
  review (J2), `public_game_hosting_approved` false;
- the living release notes and the test builds' notes since 1.1.0-rc.2 carry a Status section (D5; rc.3's added in
  maintenance task 19);
- the staff guide (section 16, D10) names each staff page with the section, the address and the flag label the code
  gives it (lib/staff_shell.php, lib/user_editor.php);
- the personal data list (section 15, D8) names only tables the game makes, and every table it names is one.
"""
import json
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
GUIDE = ROOT / 'docs' / 'HOST-GUIDE.md'
STATUS = ROOT / 'docs' / 'SECURITY-STATUS.md'
GATES = "## Public hosting: the project's gates"
# The living documents that speak of the public hosting gates. Records (dated evidence docs, earlier release notes)
# stay as written.
LIVING = ['README.md', 'SECURITY.md', 'ROADMAP.md', 'docs/MODERN-INSTALLATION.md', 'docs/README.md',
          'docs/RELEASE-NOTES-1.1.0.md', 'docs/RELEASE-NOTES-1.1.0-rc.2.md', 'docs/RELEASE-NOTES-1.1.0-rc.3.md',
          'docs/HOST-GUIDE.md']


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

    def test_the_restriction_stands_and_is_stated(self):
        self.assertIs(False, json.loads(read('project.json'))['public_game_hosting_approved'])
        for path in ['README.md', 'SECURITY.md', 'docs/SECURITY-STATUS.md', 'docs/HOST-GUIDE.md',
                     'docs/RELEASE-NOTES-1.1.0.md', 'docs/RELEASE-NOTES-1.1.0-rc.2.md', 'docs/RELEASE-NOTES-1.1.0-rc.3.md']:
            with self.subTest(path):
                text = flat(read(path)).lower()
                self.assertIn('not certified for public game hosting', text)
                self.assertIn('no independent security review', text)

    def test_the_project_gates_are_met_or_open_with_their_evidence(self):
        gates = section(STATUS.read_text(encoding='utf-8'), GATES)
        items = re.findall(r'^- \[( |x)\] (.*(?:\n  .*)*)', gates, re.M)
        self.assertGreaterEqual(len(items), 15)
        for mark, text in items:
            with self.subTest(text[:60]):
                # Each met gate names its evidence: a record, a row of this file, a test or a section of the guide.
                if mark == 'x':
                    self.assertRegex(text, r'`[^`]+\.(md|py|php)`|row "|section \d+')
        open_items = [text for mark, text in items if mark == ' ']
        self.assertEqual(2, len(open_items))
        self.assertIn('An independent security review', open_items[0])
        self.assertIn("Jim's decision to lift the restriction", open_items[1])
        self.assertIn('`HOST-GUIDE.md`, section 14', gates)
        # The host's items are on the host checklist, not here.
        self.assertNotRegex(gates, r'- \[ \] (Production TLS|Isolation|Backup|Monitoring|A supervised)')

    def test_the_release_notes_state_the_restriction_in_a_status_section(self):
        for path in ['docs/RELEASE-NOTES-1.1.0.md', 'docs/RELEASE-NOTES-1.1.0-rc.2.md', 'docs/RELEASE-NOTES-1.1.0-rc.3.md']:
            with self.subTest(path):
                status = flat(section(read(path), '## Status'))
                self.assertIn('**No independent security review** has been done.', status)
                self.assertIn('**Not certified for public game hosting.** `project.json` keeps `public_game_hosting_approved` at `false`.', status)
                self.assertIn('the host guide, section 14', status)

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
