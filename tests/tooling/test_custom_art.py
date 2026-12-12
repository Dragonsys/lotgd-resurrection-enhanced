"""The owner's own art in assets/custom/ (maintenance task 49, issue #47).

src/Ui/Art.php shows assets/custom/<folder>/<name>.webp or .png in place of assets/<folder>/<name>.svg. Every file
there must be listed, with its SHA-256, in assets/custom/SHA256SUMS; be a real WebP or PNG of at most 400 KB; replace an
SVG the game has (so it is shown, and the SVG stays as the fallback); and sit under assets/custom/LICENSE, credited in
NOTICE and assets/README.md.

Static: runs wherever the suite runs, with or without a supported PHP (Baseline integrity too).
"""
import hashlib
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
ASSETS = ROOT / 'assets'
CUSTOM = ASSETS / 'custom'
SIZE_LIMIT = 400 * 1024
CREDIT = 'Art by Dragonsys, CC BY-SA 4.0'


def sums():
    """assets/custom/SHA256SUMS as {path under assets/custom/: checksum}."""
    found = {}
    for line in (CUSTOM / 'SHA256SUMS').read_text().splitlines():
        match = re.fullmatch(r'([0-9a-f]{64})  \./((?:portraits|scenes)/[a-z0-9/-]+\.(?:webp|png))', line)
        if match is None:
            raise AssertionError('Not a SHA256SUMS line: ' + line)
        found[match.group(2)] = match.group(1)
    return found


def webp_size(data):
    """A WebP's (width, height) from its first chunk (VP8, VP8L or VP8X), or None."""
    chunk = data[12:16]
    if chunk == b'VP8 ':
        return (int.from_bytes(data[26:28], 'little') & 0x3fff, int.from_bytes(data[28:30], 'little') & 0x3fff)
    if chunk == b'VP8L':
        bits = int.from_bytes(data[21:25], 'little')
        return ((bits & 0x3fff) + 1, ((bits >> 14) & 0x3fff) + 1)
    if chunk == b'VP8X':
        return (int.from_bytes(data[24:27], 'little') + 1, int.from_bytes(data[27:30], 'little') + 1)
    return None


def kind(data):
    """'webp' or 'png' by the file's own first bytes, or None."""
    if data[:4] == b'RIFF' and data[8:12] == b'WEBP':
        return 'webp'
    if data[:8] == b'\x89PNG\r\n\x1a\n':
        return 'png'
    return None


class CustomArtTests(unittest.TestCase):

    def test_every_file_is_listed_and_unchanged(self):
        listed = sums()
        on_disk = sorted(str(p.relative_to(CUSTOM)) for p in CUSTOM.rglob('*') if p.is_file()
                         and p.name not in ('LICENSE', 'SHA256SUMS'))
        self.assertEqual(sorted(listed), on_disk)
        for name, expected in listed.items():
            self.assertEqual(expected, hashlib.sha256((CUSTOM / name).read_bytes()).hexdigest(), name)
        # Batch 1, the training masters (2026-12-09).
        self.assertEqual([f'portraits/master/{n}.webp' for n in range(1, 15)],
                         sorted((n for n in listed if n.startswith('portraits/master/')), key=lambda n: int(Path(n).stem)))
        # Batch 3 (maintenance task 51): every seeded creature and the Green Dragon, one WebP for each SVG, 600x657.
        svgs = sorted(p.stem for p in (ASSETS / 'portraits/creature').glob('*.svg'))
        self.assertEqual(289, len(svgs))
        self.assertEqual(sorted(f'portraits/creature/{n}.webp' for n in svgs),
                         sorted(n for n in listed if str(Path(n).parent) == 'portraits/creature'))
        for n in svgs:
            self.assertEqual((600, 657), webp_size((CUSTOM / f'portraits/creature/{n}.webp').read_bytes()), n)
        # Batch 2 (maintenance task 50): every race portrait, every creature fallback and every scene.
        for folder in ('portraits/race', 'portraits/creature/fallback', 'scenes'):
            svgs = sorted(p.stem for p in (ASSETS / folder).glob('*.svg'))
            self.assertEqual([f'{folder}/{n}.webp' for n in svgs],
                             sorted(n for n in listed if str(Path(n).parent) == folder), folder)

    def test_every_file_is_an_image_that_replaces_an_svg(self):
        for name in sums():
            path = CUSTOM / name
            data = path.read_bytes()
            self.assertEqual(path.suffix[1:], kind(data), name)
            self.assertLessEqual(len(data), SIZE_LIMIT, name)
            self.assertTrue((ASSETS / Path(name).with_suffix('.svg')).is_file(), name + ' replaces no SVG')
            # Not both kinds for one name: the WebP would hide the PNG.
            self.assertFalse(path.with_suffix('.png' if path.suffix == '.webp' else '.webp').exists(), name)

    def test_the_kinds_match_the_code(self):
        art = (ROOT / 'src' / 'Ui' / 'Art.php').read_text()
        self.assertIn("public const string CUSTOM = 'custom';", art)
        self.assertIn("public const array CUSTOM_TYPES = ['webp', 'png'];", art)

    def test_the_license_and_credit(self):
        text = (CUSTOM / 'LICENSE').read_text()
        self.assertIn('Copyright (c) 2026 Dragonsys', text)
        self.assertIn('Creative Commons', text)
        self.assertIn('Attribution-ShareAlike 4.0 International license (CC BY-SA 4.0)', text)
        self.assertIn(CREDIT, text)
        for name in ('NOTICE', 'assets/README.md'):
            flat = re.sub(r'\s+', ' ', (ROOT / name).read_text())
            self.assertIn(CREDIT, flat, name)
            self.assertIn('assets/custom/', flat, name)


if __name__ == '__main__':
    unittest.main()
