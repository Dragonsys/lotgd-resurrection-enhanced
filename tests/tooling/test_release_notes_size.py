"""The living release notes stay short enough to read (maintenance task 20, Jim's brief, DO 6 and TESTS 7).

By maintenance task 19 Resurrection's 1.1.0 notes had grown to 50,435 bytes, each task told in full. Task 20 made room:
each task kept a short summary that linked to its full record, and nothing a reader needs was dropped. Since maintenance
task 39 (2026-12-08), which removed Resurrection's notes with its other records, the same holds for this version's
latest notes: under 40,000 bytes, with every section a reader needs. Read without PHP, a database or the network.
"""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
LIMIT = 40_000
# What a reader of the notes needs, each a section of its own.
SECTIONS = ['## Upgrading', '## Known issues', '## Licenses and credits', '## Status']


def version_key(path):
    major, minor, patch = re.fullmatch(r'RELEASE-NOTES-(\d+)\.(\d+)\.(\d+)\.md', path.name).groups()
    return int(major), int(minor), int(patch)


def latest_notes():
    """The notes of the newest full release in docs/."""
    notes = [path for path in (ROOT / 'docs').glob('RELEASE-NOTES-*.md')
             if re.fullmatch(r'RELEASE-NOTES-\d+\.\d+\.\d+\.md', path.name)]
    return max(notes, key=version_key)


class ReleaseNotesSizeTests(unittest.TestCase):
    def test_the_latest_notes_are_the_latest_release(self):
        self.assertEqual('RELEASE-NOTES-1.6.0.md', latest_notes().name)

    def test_the_living_notes_are_under_forty_thousand_bytes(self):
        notes = latest_notes()
        size = len(notes.read_bytes())
        self.assertLess(size, LIMIT, f'docs/{notes.name} is {size:,} bytes')

    def test_nothing_a_reader_needs_is_dropped(self):
        text = latest_notes().read_text(encoding='utf-8')
        lines = text.splitlines()
        self.assertTrue([line for line in lines if line.startswith('## What changed since ')])
        for heading in SECTIONS:
            with self.subTest(heading):
                self.assertIn(heading, lines)
        # The staff actions that asked only in the browser ask on a page from the server since task 20.
        self.assertNotIn('ask first only in the browser', text)


if __name__ == '__main__':
    unittest.main()
