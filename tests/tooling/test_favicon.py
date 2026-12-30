"""The game's icons, the green L (maintenance task 28; the dragon eye of Phase 6 task 17 before it).

scripts/art/build_favicon.py draws assets/brand/enhanced-l.svg with its own rasterizer and writes favicon.ico (16, 32
and 48 px), favicon.png (32 px), favicon.svg (a copy of the source) and apple-touch-icon.png (180 px) into the game
folder (favicon.ico and apple-touch-icon.png in its top folder, favicon.png and favicon.svg in assets/brand/), and records each file's name, size in bytes, pixel dimensions and SHA-256 in scripts/art/favicon-manifest.json.
These tests check the four committed files: that they match the manifest exactly and the manifest is the script's own
record of them, their sizes, that the ICO holds the three images and favicon.png is its 32 px one, that favicon.svg is
the source byte for byte and the source is a plain drawing (no script, no external reference), that the script's own
encoder gives the committed bytes again from their pixels, that its redraw check compares every byte, that the redraw
gives the committed files, and that every frame's head gets the three icon links. Plain Python: no PHP, database,
network or browser, so every test runs in CI. Since maintenance task 28 the rasterizer is the script itself, so the
redraw is a test too.
"""
import hashlib
import importlib.util
import json
from pathlib import Path
import os
import re
import shutil
import struct
import subprocess
import sys
import tempfile
import unittest

import test_art

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / 'scripts' / 'art' / 'build_favicon.py'
SOURCE = ROOT / 'assets' / 'brand' / 'enhanced-l.svg'
MANIFEST = ROOT / 'scripts' / 'art' / 'favicon-manifest.json'
# Where each icon file is committed (maintenance task 164, issue #102): the two that no browser looks for by name are
# under assets/brand/, favicon.ico and apple-touch-icon.png stay in the top folder.
HOMES = {'favicon.png': 'assets/brand', 'favicon.svg': 'assets/brand'}
# The green L I chose on 2026-12-08 (maintenance task 28). Its title became "Legend of the Green Dragon: Enhanced, the
# green L" with the rename (maintenance task 162); the drawing and so every icon's pixels are as they were.
SOURCE_SHA256 = '4f7645124c42d3d76e339084b68dfd3011fda5b2e0080c2d5b27609c15be3af4'
ICON_LINKS = ('<link rel="icon" href="favicon.ico" sizes="any">',
              '<link rel="icon" href="assets/brand/favicon.svg" type="image/svg+xml">',
              '<link rel="apple-touch-icon" href="apple-touch-icon.png">')


def icon(name):
    """The committed icon file `name`."""
    return ROOT / HOMES.get(name, '.') / name


def load():
    spec = importlib.util.spec_from_file_location('build_favicon', SCRIPT)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def png_size(data):
    """(width, height, bit depth, color type) from a PNG's IHDR."""
    if data[:8] != b'\x89PNG\r\n\x1a\n' or data[12:16] != b'IHDR':
        raise AssertionError('Not a PNG with IHDR first')
    width, height, depth, color = struct.unpack('>IIBB', data[16:26])
    return width, height, depth, color


def ico_images(data):
    """[(directory width, directory height, image bytes)] from an ICO."""
    reserved, kind, count = struct.unpack('<HHH', data[:6])
    if (reserved, kind) != (0, 1):
        raise AssertionError('Not an icon file')
    images = []
    for index in range(count):
        width, height, _, _, _, _, length, offset = struct.unpack('<BBBBHHII', data[6 + 16 * index:22 + 16 * index])
        images.append((width or 256, height or 256, data[offset:offset + length]))
    return images


class FaviconTests(unittest.TestCase):

    def setUp(self):
        self.build = load()

    def test_the_four_files_exist_with_their_sizes(self):
        for name in self.build.OUTPUTS:
            self.assertTrue(icon(name).is_file(), name)
        # The two moved files are no longer in the top folder.
        for name in HOMES:
            self.assertFalse((ROOT / name).exists(), name)
        self.assertEqual(png_size(icon('favicon.png').read_bytes()), (32, 32, 8, 6))
        self.assertEqual(png_size((ROOT / 'apple-touch-icon.png').read_bytes()), (180, 180, 8, 6))

    def test_the_ico_holds_16_32_and_48_and_favicon_png_is_its_32(self):
        images = ico_images((ROOT / 'favicon.ico').read_bytes())
        self.assertEqual([(w, h) for w, h, _ in images], [(16, 16), (32, 32), (48, 48)])
        for width, height, image in images:
            self.assertEqual(png_size(image), (width, height, 8, 6))
        self.assertEqual(images[1][2], icon('favicon.png').read_bytes())

    def test_favicon_svg_is_the_source_and_a_plain_drawing(self):
        source = SOURCE.read_bytes()
        self.assertEqual(hashlib.sha256(source).hexdigest(), SOURCE_SHA256)
        self.assertEqual(icon('favicon.svg').read_bytes(), source)
        self.assertEqual(test_art.svg_problems('favicon.svg', source.decode('utf-8')), [])

    def test_the_encoder_gives_the_committed_bytes_again(self):
        """The script's PNG and ICO writer, fed the committed images' pixels, writes the committed files byte for byte."""
        pngs = {}
        for name, size in (('favicon.png', 32), ('apple-touch-icon.png', 180)):
            data = icon(name).read_bytes()
            width, height, rows = self.build.read_png(data)
            self.assertEqual((width, height), (size, size), name)
            self.assertEqual(self.build.write_png(rows), data, name)
        for width, _, image in ico_images((ROOT / 'favicon.ico').read_bytes()):
            pngs[width] = self.build.write_png(self.build.read_png(image)[2])
            self.assertEqual(pngs[width], image, f'favicon.ico, {width} px')
        self.assertEqual(self.build.write_ico(pngs), (ROOT / 'favicon.ico').read_bytes())

    def test_every_frame_head_gets_the_three_links(self):
        output = (ROOT / 'lib' / 'output.php').read_text()
        helper = re.search(r'function resurrection_icon_links\(\)\{(.*?)\n\}', output, re.S)
        self.assertIsNotNone(helper)
        for link in ICON_LINKS:
            self.assertIn(link.replace('"', '\\"'), helper.group(1))
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text()
        # page_footer (pages, the safe frame, the operator frame, setup.php) and popup_header fill {headscript}.
        fills = re.findall(r'str_replace\(\s*"\{headscript\}"\s*,\s*([^,]+),', pageparts)
        self.assertEqual(len(fills), 2, fills)
        for fill in fills:
            self.assertTrue(fill.strip().startswith('resurrection_icon_links()'), fill)
        self.assertNotRegex(pageparts, r'(?i)<link\b[^>]*shortcut icon')

    def test_the_committed_files_match_the_manifest(self):
        """Each icon file's name, size in bytes, pixel dimensions and SHA-256 equal the recorded ones, exactly."""
        record = json.loads(MANIFEST.read_text())
        self.assertEqual(sorted(record), ['files', 'rasterizer', 'source'])
        self.assertEqual(record['source'], {'name': 'assets/brand/enhanced-l.svg', 'sha256': SOURCE_SHA256})
        self.assertEqual(record['rasterizer'], {'name': self.build.RASTERIZER})
        self.assertEqual([entry['name'] for entry in record['files']], list(self.build.OUTPUTS))
        expected = {'favicon.ico': [[16, 16], [32, 32], [48, 48]], 'favicon.png': [[32, 32]], 'favicon.svg': [[64, 64]],
                    'apple-touch-icon.png': [[180, 180]]}
        for entry in record['files']:
            name = entry['name']
            self.assertEqual(sorted(entry), ['bytes', 'dimensions', 'name', 'sha256'], name)
            data = icon(name).read_bytes()
            self.assertEqual(len(data), entry['bytes'], name)
            self.assertEqual(hashlib.sha256(data).hexdigest(), entry['sha256'], name)
            self.assertEqual(self.build.dimensions(name, data), entry['dimensions'], name)
            self.assertEqual(entry['dimensions'], expected[name], name)
        # The pixel dimensions read from the files themselves, not only the script's reader.
        self.assertEqual([[w, h] for w, h, _ in ico_images((ROOT / 'favicon.ico').read_bytes())], expected['favicon.ico'])
        for name in ('favicon.png', 'apple-touch-icon.png'):
            self.assertEqual([list(png_size(icon(name).read_bytes())[:2])], expected[name], name)

    def test_the_manifest_is_the_scripts_own_record_of_the_committed_files(self):
        """The script, given the committed files, writes the committed manifest byte for byte, so --check can confirm it."""
        files = {name: icon(name).read_bytes() for name in self.build.OUTPUTS}
        self.assertEqual(self.build.manifest(files), MANIFEST.read_text())
        self.assertEqual(self.build.MANIFEST, MANIFEST)

    def test_the_svg_check_finds_a_script_and_an_external_reference(self):
        """The plain-drawing check is not empty: a script or an external reference added to the icon is caught."""
        source = SOURCE.read_text()
        self.assertNotRegex(source, r'(?i)<\s*script\b')
        self.assertNotRegex(source, r'(?i)\bhref\s*=|url\(|[a-z][a-z0-9+.-]*://(?!www\.w3\.org/2000/svg")')
        planted = {
            'script': source.replace('</svg>', '<script>alert(1)</script></svg>'),
            'external image': source.replace('</svg>', '<image href="https://example.invalid/x.png"/></svg>'),
            'external url()': source.replace('fill="#46863A"', 'fill="url(https://example.invalid/p#a)"'),
        }
        for label, text in planted.items():
            self.assertNotEqual(text, source, label)
            self.assertNotEqual(test_art.svg_problems('favicon.svg', text), [], label)

    def test_the_redraw_check_compares_every_byte(self):
        """--check's comparison reports any one changed byte in any file or the manifest, and a missing file."""
        committed = self.build.committed_paths()
        self.assertEqual(sorted(committed), sorted([*self.build.OUTPUTS, MANIFEST.name]))
        with tempfile.TemporaryDirectory() as folder:
            for name, path in committed.items():
                shutil.copyfile(path, Path(folder) / name)
            self.assertEqual(self.build.differences(folder, committed), [])
            for name in committed:
                target = Path(folder) / name
                original = target.read_bytes()
                changed = bytearray(original)
                changed[len(changed) // 2] ^= 1
                target.write_bytes(bytes(changed))
                found = self.build.differences(folder, committed)
                self.assertEqual([entry[0] for entry in found], [name], name)
                self.assertIn(f'first difference at byte {len(changed) // 2}', found[0][1], name)
                target.write_bytes(original)
            missing = dict(committed, **{'favicon.png': Path(folder) / 'no-such-file.png'})
            self.assertEqual(self.build.differences(folder, missing), [('favicon.png', 'the committed file is missing')])

    def test_the_redraw_gives_the_committed_files(self):
        """--check draws the source again and finds every file and the manifest the same; it writes nothing in the tree."""
        before = {path: path.read_bytes() for path in self.build.committed_paths().values()}
        result = subprocess.run([sys.executable, str(SCRIPT), '--check'], capture_output=True, text=True, timeout=600)
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertIn('build_favicon --check: OK, every file matches', result.stdout)
        self.assertEqual({path: path.read_bytes() for path in before}, before)

    def test_the_rasterizer_refuses_what_it_cannot_draw(self):
        """A source with a curve, a gradient or another element is refused, never drawn wrong."""
        for text in ('<svg viewBox="0 0 64 64"><path d="M0 0 Q4 4 8 0 Z" fill="#000000"/></svg>',
                     '<svg viewBox="0 0 64 64"><rect x="0" y="0" width="4" height="4" fill="url(#g)"/></svg>',
                     '<svg viewBox="0 0 64 64"><circle cx="4" cy="4" r="2" fill="#000000"/></svg>'):
            with self.subTest(text=text), self.assertRaises(ValueError):
                self.build.rasterize(text.encode(), [16])

if __name__ == '__main__':
    unittest.main()
