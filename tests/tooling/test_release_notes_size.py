"""The living 1.1.0 release notes stay short enough to read (maintenance task 20, Jim's brief, DO 6 and TESTS 7).

By maintenance task 19 `docs/RELEASE-NOTES-1.1.0.md` had grown to 50,435 bytes, each task told in full. Task 20 made
room: each task keeps a short summary that links to its full record in `docs/CHANGES-FROM-1.1.2.md` and to the task's
own evidence doc, and nothing a reader needs is dropped. Read without PHP, a database or the network.
"""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
NOTES = ROOT / 'docs' / 'RELEASE-NOTES-1.1.0.md'
LIMIT = 40_000
# What a reader of the notes needs, each a section of its own.
SECTIONS = ['## What changed since 1.0.0', '## Upgrading', '## After upgrading, check', '## Before 1.1.0',
            '## Known issues', '## Licenses and credits', '## Status']


def slug(text):
    """GitHub's anchor for a heading (tests/tooling/test_doc_links.py)."""
    return re.sub(r'[^\w\- ]', '', text.lower()).replace(' ', '-')


class ReleaseNotesSizeTests(unittest.TestCase):
    def test_the_living_notes_are_under_forty_thousand_bytes(self):
        size = len(NOTES.read_bytes())
        self.assertLess(size, LIMIT, f'docs/RELEASE-NOTES-1.1.0.md is {size:,} bytes')

    def test_nothing_a_reader_needs_is_dropped(self):
        text = NOTES.read_text(encoding='utf-8')
        lines = text.splitlines()
        for heading in SECTIONS:
            with self.subTest(heading):
                self.assertIn(heading, lines)
        # Every upgrade path, with its steps by name.
        upgrading = text[text.index('## Upgrading'):text.index('## After upgrading, check')]
        for source in ['1.1.0-rc.3', '1.1.0-rc.2', '1.1.0-rc.1', '1.0.0', '1.0.0-rc.1']:
            self.assertIn(f'**From `{source}`', upgrading)
        # 1.1.0's steps: a later step (0011 on, maintenance task 35) belongs to a later release's notes.
        for step in sorted(path.stem for path in (ROOT / 'upgrades').glob('0*.php')):
            if step != '0001-account-mail' and step <= '0010-mail-from-name':
                self.assertIn(f'`{step}`', upgrading)
        # The staff actions that asked only in the browser ask on a page from the server since task 20.
        self.assertNotIn('ask first only in the browser', text)

    def test_each_task_links_its_record_and_its_changes(self):
        text = NOTES.read_text(encoding='utf-8')
        changes = {slug(line.lstrip('#').strip()): line for line in
                   (ROOT / 'docs' / 'CHANGES-FROM-1.1.2.md').read_text(encoding='utf-8').splitlines()
                   if line.startswith('### Maintenance task ')}
        parts = re.split(r'^### ', text, flags=re.M)[1:]
        tasks = [part for part in parts if re.match(r'.*\(maintenance task \d+\)\n', part)]
        self.assertGreaterEqual(len(tasks), 16)
        for part in tasks:
            number = re.match(r'.*\(maintenance task (\d+)\)\n', part).group(1)
            with self.subTest(task=number):
                records = re.findall(rf'\]\((MAINT{number}-\d{{8}}\.md)\)', part)
                self.assertEqual(1, len(records))
                self.assertTrue((ROOT / 'docs' / records[0]).is_file(), records[0])
                anchors = re.findall(r'\]\(CHANGES-FROM-1\.1\.2\.md#([^)]+)\)', part)
                self.assertEqual(1, len(anchors))
                self.assertIn(anchors[0], changes)
                self.assertTrue(changes[anchors[0]].startswith(f'### Maintenance task {number}:'))


if __name__ == '__main__':
    unittest.main()
