#!/usr/bin/env python3
"""Build the game's icons from the green L (maintenance task 28; before it, the dragon eye of Phase 6 task 17, R5).

    python3 scripts/art/build_favicon.py [--out FOLDER]
    python3 scripts/art/build_favicon.py --check

From the source, assets/brand/enhanced-l.svg, it writes into the game's folder (or, all together, FOLDER). favicon.ico and apple-touch-icon.png go in the game's top
folder, where browsers and phones look for them; favicon.png and favicon.svg go in assets/brand/ (maintenance task 164):

- favicon.ico: the L at 16, 32 and 48 px, each a PNG inside the icon file;
- favicon.png: the L at 32 px (the same bytes as the 32 px image in favicon.ico);
- favicon.svg: a byte-for-byte copy of the source;
- apple-touch-icon.png: the L at 180 px;

and the manifest, scripts/art/favicon-manifest.json (or FOLDER/favicon-manifest.json): the source's SHA-256, the
rasterizer, and each icon file's name, size in bytes, pixel dimensions and SHA-256. tests/tooling/test_favicon.py
checks the committed files against the manifest and redraws them.

--check is the redraw check: it draws the source again into a temporary folder, writes nothing in the tree, and
compares every icon file and the manifest with the committed ones byte for byte. It prints one line per file and exits
0 when all match and 1 on any difference.

The rasterizer is this script (below): it draws the small subset of SVG the source uses, so it needs no browser and
the same source gives the same bytes on any machine. Chromium drew the dragon eye, which used curves. Every file is
written here: 8-bit RGBA, each row's PNG filter chosen by the same fixed rule, zlib level 9, no text, time or color
chunks, and the ICO directory in size order. Nothing here runs in the game: the four files are static files the web
server sends.
"""
import argparse
import os
import hashlib
import json
from pathlib import Path
import re
import struct
import sys
import tempfile
import zlib

ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / 'assets' / 'brand' / 'enhanced-l.svg'
ICO_SIZES = (16, 32, 48)
PNG_SIZE = 32
TOUCH_SIZE = 180
OUTPUTS = ('favicon.ico', 'favicon.png', 'favicon.svg', 'apple-touch-icon.png')
MANIFEST = ROOT / 'scripts' / 'art' / 'favicon-manifest.json'
# Where each file lives in the game's folder; a file not named here is in the top folder.
HOMES = {'favicon.png': 'assets/brand', 'favicon.svg': 'assets/brand'}

# The drawing: the subset of SVG the source uses, drawn by this script, so the same source always gives the same pixels
# on any machine (maintenance task 28; Chromium drew the dragon eye before). Elements: <rect> (x, y, width, height, rx)
# and <path> whose d uses only absolute M, L, H, V and Z, each with fill (#RRGGBB), an optional opacity and an optional
# transform="translate(X Y)". Anything else in the source is refused. Each pixel is the average of SAMPLES x SAMPLES
# points; the layers are painted in order over a transparent ground.
SAMPLES = 8
RASTERIZER = f'build_favicon.py, {SAMPLES}x{SAMPLES} samples per pixel'
ELEMENT = re.compile(r'<(rect|path)\b([^>]*?)/>')
ATTRIBUTE = re.compile(r'(?<![a-z-])([a-z-]+)="([^"]*)"')
NUMBER = re.compile(r'-?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)')
SKIPPED = re.compile(r'<\?xml[^>]*\?>|<svg\b[^>]*>|</svg>|<title>[^<]*</title>|\s+')


def shapes(svg):
    """[(kind, geometry, (r, g, b), opacity)] from the source, in order. Raises ValueError on anything else."""
    text = svg.decode('utf-8')
    if SKIPPED.sub('', ELEMENT.sub('', text)) != '':
        raise ValueError('The source holds something other than <rect> and <path>.')
    found = []
    for kind, attributes in ELEMENT.findall(text):
        values = dict(ATTRIBUTE.findall(attributes))
        fill = values.get('fill', '')
        if not re.fullmatch(r'#[0-9A-Fa-f]{6}', fill):
            raise ValueError(f'A <{kind}> has fill {fill!r}, not #RRGGBB.')
        color = tuple(int(fill[i:i + 2], 16) for i in (1, 3, 5))
        opacity = float(values.get('opacity', '1'))
        dx = dy = 0.0
        if 'transform' in values:
            move = re.fullmatch(r'translate\(([-0-9.]+)[ ,]+([-0-9.]+)\)', values['transform'])
            if move is None:
                raise ValueError('Only transform="translate(X Y)" is drawn.')
            dx, dy = float(move.group(1)), float(move.group(2))
        if kind == 'rect':
            x, y, w, h = (float(values[k]) + d for k, d in (('x', dx), ('y', dy), ('width', 0), ('height', 0)))
            found.append(('rect', (x, y, w, h, float(values.get('rx', '0'))), color, opacity))
            continue
        points, x, y = [], 0.0, 0.0
        for command, numbers in re.findall(r'([MLHVZ])([^MLHVZ]*)', values['d']):
            args = [float(n) for n in NUMBER.findall(numbers)]
            if command in 'ML':
                x, y = args
            elif command == 'H':
                (x,) = args
            elif command == 'V':
                (y,) = args
            else:
                continue
            points.append((x + dx, y + dy))
        if re.sub(r'[MLHVZ0-9.\s-]', '', values['d']):
            raise ValueError('A <path> uses a command other than M, L, H, V and Z.')
        found.append(('path', points, color, opacity))
    return found


def covers(kind, geometry, px, py):
    if kind == 'rect':
        x, y, w, h, r = geometry
        if not (x <= px <= x + w and y <= py <= y + h):
            return False
        cx, cy = min(max(px, x + r), x + w - r), min(max(py, y + r), y + h - r)
        return (px - cx) ** 2 + (py - cy) ** 2 <= r * r
    inside = False
    for i in range(len(geometry)):
        (x1, y1), (x2, y2) = geometry[i], geometry[i - 1]
        if (y1 > py) != (y2 > py) and px < (x2 - x1) * (py - y1) / (y2 - y1) + x1:
            inside = not inside
    return inside


def rasterize(svg, sizes):
    """{size: RGBA rows} for the source at each size, in a 64-unit viewBox."""
    view = re.search(rb'viewBox="0 0 ([0-9]+) ([0-9]+)"', svg)
    if view is None or view.group(1) != view.group(2):
        raise ValueError('The source needs a square viewBox "0 0 N N".')
    unit, layers = int(view.group(1)), shapes(svg)
    images = {}
    for size in sizes:
        scale, rows = unit / size, []
        for py in range(size):
            row = bytearray()
            for px in range(size):
                total = [0.0, 0.0, 0.0, 0.0]
                for sy in range(SAMPLES):
                    for sx in range(SAMPLES):
                        x, y = (px + (sx + 0.5) / SAMPLES) * scale, (py + (sy + 0.5) / SAMPLES) * scale
                        r = g = b = a = 0.0
                        for kind, geometry, color, opacity in layers:
                            if covers(kind, geometry, x, y):
                                r, g, b = (color[0] * opacity + r * (1 - opacity), color[1] * opacity + g * (1 - opacity),
                                           color[2] * opacity + b * (1 - opacity))
                                a = opacity + a * (1 - opacity)
                        total[0] += r; total[1] += g; total[2] += b; total[3] += a
                n = SAMPLES * SAMPLES
                alpha = total[3] / n
                row += bytes([round(total[i] / n / alpha) if alpha else 0 for i in range(3)] + [round(alpha * 255)])
            rows.append(bytes(row))
        images[size] = rows
    return images


def chunks(data):
    if data[:8] != b'\x89PNG\r\n\x1a\n':
        raise ValueError('Not a PNG.')
    offset = 8
    while offset < len(data):
        length, kind = struct.unpack('>I4s', data[offset:offset + 8])
        yield kind, data[offset + 8:offset + 8 + length]
        offset += 12 + length


def read_png(data):
    """(width, height, rows of RGBA bytes) from an 8-bit RGBA PNG without interlacing (what write_png() writes)."""
    header, compressed = None, b''
    for kind, body in chunks(data):
        if kind == b'IHDR':
            header = struct.unpack('>IIBBBBB', body)
        elif kind == b'IDAT':
            compressed += body
    width, height, depth, color, _, _, interlace = header
    if depth != 8 or color != 6 or interlace != 0:
        raise ValueError(f'Unsupported PNG: depth {depth}, color type {color}, interlace {interlace}.')
    stride = width * 4
    raw = zlib.decompress(compressed)
    rows, previous = [], bytes(stride)
    for y in range(height):
        kind = raw[y * (stride + 1)]
        line = bytearray(raw[y * (stride + 1) + 1:(y + 1) * (stride + 1)])
        for x in range(stride):
            left = line[x - 4] if x >= 4 else 0
            up = previous[x]
            corner = previous[x - 4] if x >= 4 else 0
            if kind == 1:
                line[x] = (line[x] + left) & 255
            elif kind == 2:
                line[x] = (line[x] + up) & 255
            elif kind == 3:
                line[x] = (line[x] + (left + up) // 2) & 255
            elif kind == 4:
                p = left + up - corner
                pa, pb, pc = abs(p - left), abs(p - up), abs(p - corner)
                line[x] = (line[x] + (left if pa <= pb and pa <= pc else up if pb <= pc else corner)) & 255
            elif kind != 0:
                raise ValueError(f'Bad PNG filter {kind}.')
        rows.append(bytes(line))
        previous = rows[-1]
    return width, height, rows


def filtered(rows, width):
    """Each row with the PNG filter (0 to 4) whose output has the smallest sum of absolute values; ties take the lowest."""
    out, previous, stride = bytearray(), bytes(width * 4), width * 4
    for row in rows:
        best = None
        for kind in range(5):
            line = bytearray(stride)
            for x in range(stride):
                left = row[x - 4] if x >= 4 else 0
                up = previous[x]
                corner = previous[x - 4] if x >= 4 else 0
                if kind == 0:
                    predictor = 0
                elif kind == 1:
                    predictor = left
                elif kind == 2:
                    predictor = up
                elif kind == 3:
                    predictor = (left + up) // 2
                else:
                    p = left + up - corner
                    pa, pb, pc = abs(p - left), abs(p - up), abs(p - corner)
                    predictor = left if pa <= pb and pa <= pc else up if pb <= pc else corner
                line[x] = (row[x] - predictor) & 255
            score = sum(value if value < 128 else 256 - value for value in line)
            if best is None or score < best[0]:
                best = (score, kind, line)
        out.append(best[1])
        out += best[2]
        previous = row
    return bytes(out)


def write_png(rows):
    """An 8-bit RGBA PNG with only IHDR, IDAT and IEND: the same pixels always give the same bytes."""
    width, height = len(rows[0]) // 4, len(rows)
    def chunk(kind, body):
        return struct.pack('>I', len(body)) + kind + body + struct.pack('>I', zlib.crc32(kind + body) & 0xffffffff)
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 6, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(filtered(rows, width), 9)) + chunk(b'IEND', b''))


def write_ico(pngs):
    """An ICO holding each PNG, in size order: {size: PNG bytes}."""
    sizes = sorted(pngs)
    out = struct.pack('<HHH', 0, 1, len(sizes))
    offset = 6 + 16 * len(sizes)
    for size in sizes:
        out += struct.pack('<BBBBHHII', size % 256, size % 256, 0, 0, 1, 32, len(pngs[size]), offset)
        offset += len(pngs[size])
    return out + b''.join(pngs[size] for size in sizes)


def ico_sizes(data):
    """[(width, height)] of each image an ICO holds, in directory order."""
    reserved, kind, count = struct.unpack('<HHH', data[:6])
    if (reserved, kind) != (0, 1):
        raise ValueError('Not an icon file.')
    sizes = []
    for index in range(count):
        width, height = struct.unpack('<BB', data[6 + 16 * index:8 + 16 * index])
        sizes.append((width or 256, height or 256))
    return sizes


def dimensions(name, data):
    """Each image's [width, height] in pixels: the ICO's three, a PNG's one, the SVG's viewBox."""
    if name.endswith('.ico'):
        return [list(size) for size in ico_sizes(data)]
    if name.endswith('.png'):
        if data[:8] != b'\x89PNG\r\n\x1a\n' or data[12:16] != b'IHDR':
            raise ValueError(f'{name} is not a PNG with IHDR first.')
        return [list(struct.unpack('>II', data[16:24]))]
    view = re.search(rb'viewBox="0 0 ([0-9]+) ([0-9]+)"', data)
    if view is None:
        raise ValueError(f'{name} has no viewBox "0 0 W H".')
    return [[int(view.group(1)), int(view.group(2))]]


def manifest(files):
    """The manifest's text for {name: bytes}: the same files always give the same text."""
    source = {'name': SOURCE.relative_to(ROOT).as_posix(), 'sha256': hashlib.sha256(SOURCE.read_bytes()).hexdigest()}
    rows = [json.dumps({'name': name, 'bytes': len(files[name]), 'dimensions': dimensions(name, files[name]),
                        'sha256': hashlib.sha256(files[name]).hexdigest()}) for name in OUTPUTS]
    return ('{\n  "source": ' + json.dumps(source) + ',\n  "rasterizer": '
            + json.dumps({'name': RASTERIZER}) + ',\n  "files": [\n    '
            + ',\n    '.join(rows) + '\n  ]\n}\n')


def placed(out, name):
    """Where `name` is written in `out`: its home in the game's folder, flat in any other folder."""
    out = Path(out)
    return out / HOMES[name] / name if out.resolve() == ROOT.resolve() and name in HOMES else out / name


def writable_folder(out):
    """The real path of `out`, which must be the game folder or a folder inside the system's temporary folder.

    The tool only ever writes the icons into the game itself or into a scratch folder (the tests and --check), so any
    other place is refused rather than written to."""
    folder = os.path.realpath(out)
    for allowed in (os.path.realpath(ROOT), os.path.realpath(tempfile.gettempdir())):
        if folder == allowed or folder.startswith(allowed + os.sep):
            return folder
    raise SystemExit(f'build_favicon writes only into the game folder or a temporary folder, not {out}')


def build(out=ROOT, manifest_path=None):
    """Writes the four files and the manifest into `out`. Returns {name: bytes}.

    The manifest goes to `manifest_path`, else to scripts/art/ when `out` is the game folder, else into `out`."""
    svg = SOURCE.read_bytes()
    images = rasterize(svg, sorted({*ICO_SIZES, PNG_SIZE, TOUCH_SIZE}))
    pngs = {size: write_png(images[size]) for size in images}
    files = {'favicon.ico': write_ico({size: pngs[size] for size in ICO_SIZES}), 'favicon.png': pngs[PNG_SIZE],
             'favicon.svg': svg, 'apple-touch-icon.png': pngs[TOUCH_SIZE]}
    out = Path(writable_folder(out))
    out.mkdir(parents=True, exist_ok=True)
    for name in OUTPUTS:
        target = Path(os.path.realpath(placed(out, name)))
        # The file names and their folders are fixed above; this makes sure nothing written ends up outside `out`.
        if not str(target).startswith(str(out) + os.sep):
            raise SystemExit(f'{name} would be written outside {out}')
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(files[name])
    if manifest_path is None:
        manifest_path = MANIFEST if out.resolve() == ROOT.resolve() else out / MANIFEST.name
    Path(manifest_path).write_text(manifest(files))
    return files


def differences(built, committed):
    """[(name, problem)] between a build folder's icon files and manifest and the committed ones ({name: path}), byte
    for byte; empty when all match."""
    found = []
    for name in (*OUTPUTS, MANIFEST.name):
        left, right = Path(built) / name, Path(committed[name])
        if not right.is_file():
            found.append((name, 'the committed file is missing'))
            continue
        a, b = left.read_bytes(), right.read_bytes()
        if a != b:
            at = next((i for i, (x, y) in enumerate(zip(a, b)) if x != y), min(len(a), len(b)))
            found.append((name, f'differs: redrawn {len(a)} bytes, sha256 {hashlib.sha256(a).hexdigest()}; committed '
                                f'{len(b)} bytes, sha256 {hashlib.sha256(b).hexdigest()}; first difference at byte {at}'))
    return found


def committed_paths():
    """Where the committed icon files and the manifest are."""
    return {**{name: placed(ROOT, name) for name in OUTPUTS}, MANIFEST.name: MANIFEST}


def check():
    """The redraw check: 0 when every redrawn file equals the committed one, 1 on a difference."""
    with tempfile.TemporaryDirectory() as folder:
        build(folder)
        print(f'build_favicon --check: redrawn with {RASTERIZER}')
        found = dict(differences(folder, committed_paths()))
        for name in (*OUTPUTS, MANIFEST.name):
            data = (Path(folder) / name).read_bytes()
            state = 'DIFFERS: ' + found[name] if name in found else 'same'
            print(f'  {name}: {len(data)} bytes, sha256 {hashlib.sha256(data).hexdigest()}: {state}')
    print('build_favicon --check: ' + ('FAILED, ' + str(len(found)) + ' differ' if found else 'OK, every file matches'))
    return 1 if found else 0


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--out', default=str(ROOT), help='the folder to write into (default: the game folder)')
    parser.add_argument('--check', action='store_true',
                        help='redraw into a temporary folder and compare with the committed files; writes nothing')
    arguments = parser.parse_args(argv)
    if arguments.check:
        if arguments.out != str(ROOT):
            parser.error('--check takes no other option: it always compares with the committed files')
        return check()
    files = build(arguments.out)
    print(json.dumps({'rasterizer': RASTERIZER,
                      'files': {name: {'bytes': len(files[name]), 'sha256': hashlib.sha256(files[name]).hexdigest()} for name in OUTPUTS}}))
    return 0


if __name__ == '__main__':
    sys.exit(main())
