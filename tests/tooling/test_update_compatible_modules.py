"""The release step that copies lotgd-modules's compatible module list into the game (maintenance task 53).

scripts/update-compatible-modules.py copies compatible-modules.json from a named Dragonsys/lotgd-modules commit into
lib/, byte for byte, after the game's own check (resurrection_compatible_list_parse(), run in PHP) accepts it, and
records the commit and the file's SHA-256 in lib/compatible-modules.lock. These tests run it without the network: the
shipped copy matches its lock, a list the game refuses is never written, and a copy from a local checkout writes the
file and its lock.
"""
import hashlib
import importlib.util
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / 'scripts' / 'update-compatible-modules.py'


def load(root):
    """The script as a module, with its paths pointed at root."""
    spec = importlib.util.spec_from_file_location('update_compatible_modules', SCRIPT)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    module.ROOT, module.LIST, module.LOCK = root, root / 'lib' / 'compatible-modules.json', root / 'lib' / 'compatible-modules.lock'
    return module


def git(folder, *arguments):
    return subprocess.run(['git', '-C', str(folder), *arguments], capture_output=True, text=True, check=True).stdout.strip()


class UpdateCompatibleModulesTests(unittest.TestCase):
    def test_the_shipped_copy_matches_its_lock(self):
        result = subprocess.run(['python3', str(SCRIPT), '--check'], capture_output=True, text=True)
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertIn('matches Dragonsys/lotgd-modules at ', result.stdout)
        lock = load(ROOT).read_lock()
        self.assertEqual(hashlib.sha256((ROOT / 'lib' / 'compatible-modules.json').read_bytes()).hexdigest(), lock['sha256'])

    def test_a_list_the_game_refuses_is_not_accepted(self):
        script = load(ROOT)
        for data in [b'not json', json.dumps({'format': 2, 'modules': {}}).encode(),
                     json.dumps({'format': 1, 'modules': {'fairy': [{'version': '1', 'commit': 'a' * 40, 'min_game': '1.5.0',
                                                                     'files': {'modules/fairy.php': '0' * 64}}]}}).encode()]:
            with self.assertRaises(SystemExit):
                script.game_versions(data)
        self.assertEqual({}, script.game_versions(b'{"format": 1, "modules": {}}'))

    def test_a_copy_from_a_checkout_writes_the_file_and_its_lock(self):
        with tempfile.TemporaryDirectory() as folder:
            folder = Path(folder)
            modules = folder / 'lotgd-modules'
            modules.mkdir()
            git(modules, 'init', '-q')
            listed = {'format': 1, 'modules': {'somemodule': [{'version': '1.0', 'commit': 'b' * 40, 'min_game': '1.5.0',
                                                               'files': {'modules/somemodule.php': '1' * 64}}]}}
            text = json.dumps(listed, indent=2) + '\n'
            (modules / 'compatible-modules.json').write_text(text)
            git(modules, 'add', '.')
            git(modules, '-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', 'commit', '-q', '-m', 'list')
            commit = git(modules, 'rev-parse', 'HEAD')
            # A copy of the parts of the game the script reads, so the real lib/ is never written.
            game = folder / 'game'
            (game / 'lib').mkdir(parents=True)
            for name in ['vendor', 'src', 'lib/module_compatibility.php', 'lib/installer']:
                (game / name).symlink_to(ROOT / name, target_is_directory=(ROOT / name).is_dir())
            script = load(game)
            argv = sys.argv
            try:
                sys.argv = ['update-compatible-modules.py', commit, '--from', str(modules)]
                script.main()
            finally:
                sys.argv = argv
            self.assertEqual(text, (game / 'lib' / 'compatible-modules.json').read_text())
            lock = script.read_lock()
            self.assertEqual({'repository': 'Dragonsys/lotgd-modules', 'commit': commit,
                              'sha256': hashlib.sha256(text.encode()).hexdigest()}, lock)
            sys.argv = ['update-compatible-modules.py', '--check']
            try:
                script.main()
                (game / 'lib' / 'compatible-modules.json').write_text(text + ' ')
                with self.assertRaises(SystemExit):
                    script.main()
            finally:
                sys.argv = argv
            shutil.rmtree(modules)


if __name__ == '__main__':
    unittest.main()
