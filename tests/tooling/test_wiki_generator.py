"""The wiki page generator (maintenance task 165, issue #266, scripts/wiki/, docs/WIKI-GENERATOR.md).

The generator reads a freshly installed game and writes the LoGD wiki's pages, templates and a portrait upload manifest
into an ignored folder. It never sends anything: scripts/wiki/publish.php does that, when I run it. The unit tests in
tests/unit/WikiWikitextTest.php and WikiPagesTest.php check the builders on small inputs. These tests run the whole
command against the installed test database the shard's install left (RESURRECTION_TEST_DB_HOST; they skip without it,
as the other database tests do) and check what comes out: the counts the seed gives (288 forest creatures, 195 weapons,
195 armor, 14 masters), that the same build twice is the same bytes, that every link, template and file a page uses is
one the build owns, and the licence and wording of the uploads. The checks that need no database (the template files, the
ignored output folder, the publisher's refusal of a foreign title) always run.
"""
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php, php_output  # noqa: E402

WIKI = ROOT / 'scripts' / 'wiki'
# Pages a person writes by hand on the wiki that the generated ones may link to: the front page of the namespace and
# the guides the navbox points at. A link to anything else the build does not write is still a mistake.
HAND_PAGES = {'LoGD:Main Page', 'LoGD:Getting started', 'LoGD:Places', 'LoGD:Races', 'LoGD:Specialties', 'LoGD:Modules'}


def title_of(name):
    prefix, rest = name[:-len('.wiki')].split('_', 1)
    return prefix + ':' + rest.replace('_', ' ')


class TemplateFileTests(unittest.TestCase):
    """The hand-kept wikitext files in scripts/wiki/templates/ (no PHP or database)."""

    def files(self):
        return sorted((WIKI / 'templates').glob('*.wiki'))

    def test_every_file_is_a_template_or_a_category_of_the_game(self):
        names = [title_of(f.name) for f in self.files()]
        self.assertEqual(len(names), len(set(names)))
        for name in names:
            self.assertRegex(name, r'^(Template:LoGD |Category:LoGD)')
        for needed in ['Template:LoGD monster', 'Template:LoGD master', 'Template:LoGD item row', 'Template:LoGD navbox',
                       'Template:LoGD generated', 'Category:LoGD', 'Category:LoGD monsters', 'Category:LoGD generated',
                       'Category:LoGD portraits']:
            self.assertIn(needed, names)

    def test_template_data_is_valid_json_and_the_parts_are_balanced(self):
        for path in self.files():
            text = path.read_text(encoding='utf-8')
            if not path.name.startswith('Template_'):
                continue
            self.assertEqual(1, text.count('<includeonly>'), path.name)
            self.assertEqual(1, text.count('</includeonly>'), path.name)
            self.assertEqual(1, text.count('<noinclude>'), path.name)
            self.assertEqual(1, text.count('</noinclude>'), path.name)
            self.assertEqual(text.count('{{'), text.count('}}'), path.name + ': braces do not pair')
            block = re.search(r'<templatedata>\s*(.*?)\s*</templatedata>', text, re.S)
            self.assertIsNotNone(block, path.name + ' has no TemplateData')
            data = json.loads(block.group(1))
            self.assertIn('params', data)
            # Every parameter the box reads is described.
            used = set(re.findall(r'\{\{\{(\w+)(?:\|[^}]*)?\}\}\}', text.split('<noinclude>')[0]))
            for param in sorted(used):
                self.assertIn(param, data['params'], f'{path.name}: {param} is read but not described')

    def test_no_file_mentions_the_banner_or_a_prompt(self):
        for path in self.files():
            text = path.read_text(encoding='utf-8').lower()
            self.assertNotIn('banner', text)
            self.assertNotIn('prompt', text)

    def test_the_output_folder_is_ignored_and_the_scripts_are_not(self):
        ignored = subprocess.run(['git', '-C', str(ROOT), 'check-ignore', '-q', '--no-index', 'wiki-build/manifest.json']).returncode == 0
        self.assertTrue(ignored, 'wiki-build/ must be ignored by Git')
        for tracked in ['scripts/wiki/build.php', 'scripts/wiki/publish.php', 'scripts/wiki/templates/Template_LoGD_monster.wiki']:
            self.assertNotEqual(0, subprocess.run(['git', '-C', str(ROOT), 'check-ignore', '-q', '--no-index', tracked]).returncode, tracked)

    def test_publish_refuses_a_page_that_is_not_the_games(self):
        php = supported_php()
        with tempfile.TemporaryDirectory(prefix='wiki-publish-') as folder:
            out = Path(folder)
            (out / 'manifest.json').write_text(json.dumps({'game_version': '0', 'uploads': [], 'pages': [{'title': 'BNT:Forest', 'file': 'pages/x.wiki'}]}))
            result = subprocess.run([php, str(WIKI / 'publish.php'), '--out', str(out), '--dry-run'], capture_output=True, text=True, timeout=60)
            self.assertEqual(1, result.returncode)
            self.assertIn('Nothing was published', result.stderr)
            self.assertIn('BNT:Forest', result.stderr)

    def test_publish_needs_the_environment_when_it_is_not_a_dry_run(self):
        php = supported_php()
        environment = {k: v for k, v in os.environ.items() if k not in {'GAMES_LIST_DIR', 'WIKI_BOTS_DIR'}}
        with tempfile.TemporaryDirectory(prefix='wiki-publish-') as folder:
            out = Path(folder)
            (out / 'manifest.json').write_text(json.dumps({'game_version': '0', 'uploads': [], 'pages': []}))
            result = subprocess.run([php, str(WIKI / 'publish.php'), '--out', str(out)], capture_output=True, text=True, env=environment, timeout=60)
            self.assertEqual(2, result.returncode)
            self.assertIn('GAMES_LIST_DIR', result.stderr)


class GeneratorRunTests(unittest.TestCase):
    """The whole command against the installed test database."""

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-wiki-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.out = work / 'out'
        cls.build_output = cls.build(cls.out)
        cls.manifest = json.loads((cls.out / 'manifest.json').read_text(encoding='utf-8'))
        cls.pages = {p['title']: (cls.out / p['file']).read_text(encoding='utf-8') for p in cls.manifest['pages']}

    @classmethod
    def tearDownClass(cls):
        if hasattr(cls, 'work'):
            cls.work.cleanup()

    @classmethod
    def build(cls, out):
        result = subprocess.run([cls.php, '-d', 'error_reporting=-1', '-d', 'display_errors=0', str(WIKI / 'build.php'), '--config', str(cls.config), '--out', str(out)],
                                capture_output=True, text=True, timeout=300)
        return php_output(result, 'wiki build')

    def counts(self):
        return {name: int(value) for name, value in re.findall(r'^(\w+)\s+(\d+)$', self.build_output, re.M)}

    def test_the_seed_gives_the_expected_counts(self):
        counts = self.counts()
        self.assertEqual(288, counts['creatures'])
        self.assertEqual(195, counts['weapons'])
        self.assertEqual(195, counts['armor'])
        self.assertEqual(14, counts['masters'])
        self.assertEqual(3, counts['mounts'])
        self.assertEqual(3, counts['companions'])
        self.assertEqual(32, counts['titles'])
        self.assertEqual(len(self.manifest['pages']), counts['pages'])
        self.assertEqual(len(self.manifest['uploads']), counts['uploads'])

    def test_every_creature_and_master_has_a_page_and_every_level_an_index(self):
        monster_pages = [t for t in self.pages if t.startswith('LoGD:Monsters/') and not t.startswith('LoGD:Monsters/Level ')]
        # 288 creatures, the Green Dragon and the one list of choices for the name that two creatures share (Loneliness).
        self.assertEqual(288 + 1 + 1, len(monster_pages))
        self.assertIn('LoGD:Monsters/Loneliness', self.pages)
        self.assertIn('LoGD:Monsters/Loneliness (level 17)', self.pages)
        self.assertIn('LoGD:Monsters/Loneliness (level 18)', self.pages)
        for level in range(1, 19):
            self.assertIn(f'LoGD:Monsters/Level {level}', self.pages)
        self.assertEqual(14 + 1, len([t for t in self.pages if t.startswith('LoGD:Masters')]))
        self.assertEqual(195, self.pages['LoGD:Weapons'].count('{{LoGD item row|'))
        self.assertEqual(195, self.pages['LoGD:Armor'].count('{{LoGD item row|'))
        self.assertEqual(13, self.pages['LoGD:Weapons'].count('== Tier '))
        self.assertEqual('#REDIRECT [[LoGD:Armor]]\n', self.pages['LoGD:Armour'])
        self.assertEqual(32, len(re.findall(r'^\| \d+ \|\| ', self.pages['LoGD:Titles'], re.M)))
        self.assertEqual(15, len(re.findall(r'^\| \d+ \|\| ', self.pages['LoGD:Experience'], re.M)))
        for title in ['LoGD:Mounts', 'LoGD:Companions', 'LoGD:Titles', 'LoGD:Experience', 'LoGD:Masters']:
            self.assertIn(title, self.pages)
        self.assertIn('Grizzly Bear', self.pages['LoGD:Companions'], 'the dwarf race module adds it at install')

    def test_texts_are_the_players_words_not_the_codes(self):
        for title, text in self.pages.items():
            self.assertNotIn('`', text, title)
            self.assertNotRegex(text, r'%[wWxXasop]\b', title)
            self.assertTrue(text.endswith('\n') and not text.endswith('\n\n'), title)
            self.assertNotIn('\r', text, title)
        master = self.pages['LoGD:Masters/Mireraband']
        self.assertIn('(your name)', master)

    def test_the_same_build_twice_is_the_same_bytes(self):
        again = Path(self.work.name) / 'again'
        self.build(again)
        self.assertEqual((self.out / 'manifest.json').read_bytes(), (again / 'manifest.json').read_bytes())
        for page in self.manifest['pages']:
            self.assertEqual((self.out / page['file']).read_bytes(), (again / page['file']).read_bytes(), page['title'])
        # Rebuilding into the folder of an earlier build is allowed and leaves the same files.
        self.build(again)
        self.assertEqual(len(self.manifest['pages']), len(list((again / 'pages').iterdir())))

    def test_a_folder_that_holds_something_else_is_refused(self):
        folder = Path(self.work.name) / 'something-else'
        folder.mkdir()
        (folder / 'notes.txt').write_text('keep me')
        result = subprocess.run([self.php, str(WIKI / 'build.php'), '--config', str(self.config), '--out', str(folder)], capture_output=True, text=True, timeout=300)
        self.assertEqual(1, result.returncode)
        self.assertIn('not empty', result.stderr)
        self.assertEqual('keep me', (folder / 'notes.txt').read_text())

    def test_every_link_template_file_and_category_is_the_builds_own(self):
        titles = set(self.pages)
        uploads = {u['name'] for u in self.manifest['uploads']}
        for title, text in self.pages.items():
            for target in re.findall(r'\[\[(LoGD:[^\]|#]+)', text) + re.findall(r'\|link=(LoGD:[^\]|]+)', text):
                self.assertTrue(target in titles or target in HAND_PAGES, f'{title} links to {target}, which the build does not write')
            for name in re.findall(r'\{\{(LoGD [^|}\n]+)', text):
                self.assertTrue('Template:' + name in titles, f'{title} uses {{{{{name}}}}}')
            for category in re.findall(r'\[\[Category:([^\]|]+)', text):
                self.assertTrue('Category:' + category in titles, f'{title} is in {category}')
            if title.startswith('Template:'):
                continue
            for image in re.findall(r'\[\[File:([^|\]]+)', text) + re.findall(r'\| image = (.+)', text):
                self.assertTrue(image in uploads, f'{title} shows {image}, which is not uploaded')
        for title in titles:
            self.assertRegex(title, r'^(LoGD:|Template:LoGD |Category:LoGD)')

    def test_every_creature_and_master_page_shows_its_portrait(self):
        for title, text in self.pages.items():
            if re.match(r'LoGD:(Monsters|Masters)/(?!Level )', title) and ('{{LoGD monster' in text or '{{LoGD master' in text):
                self.assertRegex(text, r'\| image = LoGD (creature|master) ', title)

    def test_the_uploads_are_the_games_generated_art_under_cc_by_sa(self):
        uploads = self.manifest['uploads']
        kinds = {}
        for upload in uploads:
            kinds[upload['kind']] = kinds.get(upload['kind'], 0) + 1
            self.assertRegex(upload['name'], r'^LoGD (creature|master|mount|race|road monster) [^/\\#<>\[\]|{}:]+\.webp$')
            self.assertRegex(upload['source'], r'^assets/(custom/portraits|villages/monsters)/')
            self.assertTrue((ROOT / upload['source']).is_file(), upload['source'])
            self.assertEqual('Art by Dragonsys, CC BY-SA 4.0', upload['licence'])
            description = (self.out / upload['description']).read_text(encoding='utf-8')
            self.assertIn('Generated by Dragonsys.', description)
            self.assertIn('CC BY-SA 4.0', description)
            self.assertIn('https://creativecommons.org/licenses/by-sa/4.0/', description)
            self.assertIn('[[Category:LoGD portraits]]', description)
            self.assertNotRegex(description.lower(), r'prompt|banner|drawn|\bmade\b|created')
        # 288 creatures and the Green Dragon, 14 masters, 3 mounts, 10 race pictures and 30 road monsters.
        self.assertEqual({'creature': 289, 'master': 14, 'mount': 3, 'race': 10, 'road monster': 30}, kinds)
        self.assertEqual(len(uploads), len({u['name'].lower() for u in uploads}))
        self.assertFalse([u for u in uploads if 'brand' in u['source']])

    def test_a_dry_run_of_the_publisher_lists_every_command_and_sends_nothing(self):
        result = subprocess.run([self.php, str(WIKI / 'publish.php'), '--out', str(self.out), '--dry-run'], capture_output=True, text=True, timeout=120)
        output = php_output(result, 'wiki publish --dry-run')
        total = len(self.manifest['pages']) + len(self.manifest['uploads'])
        self.assertIn(f'Dry run: {total} commands, nothing sent.', output)
        lines = [line for line in output.splitlines() if re.match(r'^\[\d+/\d+\] ', line)]
        self.assertEqual(total, len(lines))
        # Pictures go first, then categories, templates and pages.
        self.assertTrue(lines[0].startswith(f'[1/{total}] upload File:LoGD '))
        self.assertTrue(lines[-1].startswith(f'[{total}/{total}] put LoGD:'))
        self.assertNotIn('password', output.lower())


if __name__ == '__main__':
    unittest.main()
