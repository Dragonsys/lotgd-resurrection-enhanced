"""The game's own name (maintenance task 162, issue #262).

Since 2.0.0 the game is "Legend of the Green Dragon: Enhanced" in page text and documents, and "LoGD: Enhanced" for the
short labels: the footer's version line (src/Version.php NAME), the update notice, the SonarQube project name and the
release titles. "Resurrection Enhanced" was the name before, and it must not come back in a place that names this game.
The credit to Resurrection, the project this one is based on, is not the game's name and stays: the "based on
Resurrection" lines, NOTICE's legal text, the code identifiers and the repository's address.

Static: reads files only, so it runs wherever the suite runs, with or without PHP.
"""
import json
from pathlib import Path
import re
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
LONG = 'Legend of the Green Dragon: Enhanced'
SHORT = 'LoGD: Enhanced'
OLD = 'Resurrection Enhanced'
# Files that carry the name and are not history: the code, the templates, the packaged texts and the front documents.
LIVING_DIRECTORIES = ('lib/', 'src/', 'templates/', 'scripts/', 'docs/package/', 'docs/hosting/', 'local/', '.github/', 'modules/')
LIVING_FILES = ('README.md', 'project.json', 'assets/brand/favicon.svg', 'assets/LICENSE', 'assets/custom/LICENSE',
                'assets/villages/LICENSE', 'assets/brand/enhanced-l.svg', 'upgrades/README.md', 'NOTICE')


def read(path):
    return (ROOT / path).read_text(encoding='utf-8')


def tracked():
    return subprocess.run(['git', 'ls-files', '-z'], cwd=ROOT, capture_output=True, check=True).stdout.decode().split('\0')


class GameNameTests(unittest.TestCase):

    def test_the_short_name_is_one_constant_and_the_long_name_is_the_projects(self):
        self.assertEqual([SHORT], re.findall(r"const string NAME = '([^']*)';", read('src/Version.php')))
        self.assertEqual(LONG, json.loads(read('project.json'))['name'])
        # The project validator checks the same name, exactly.
        self.assertIn(f"meta['name'] == '{LONG}'", read('scripts/validate-project.py'))

    def test_the_banners_alt_text_is_the_long_name_in_the_template_and_the_safe_frame(self):
        # Two banners in each: the page's header and the popup's (the safe frame mirrors the template).
        for path in ('templates/resurrection.htm', 'src/Ui/SafeFrame.php'):
            text = read(path)
            self.assertEqual(2, text.count(f'alt="{LONG}">'), path)
            self.assertEqual([], [alt for alt in re.findall(r'<img[^>]*alt="([^"]*)"', text) if 'Resurrection' in alt], path)

    def test_the_footers_attribution_line_names_the_game_and_keeps_the_credit_to_resurrection(self):
        for path in ('templates/resurrection.htm', 'src/Ui/SafeFrame.php'):
            text = read(path)
            self.assertEqual(1, text.count(f'<p class="rz-attribution">{SHORT}, based on <a href="https://github.com/jimlunsford/'
                                           'legend-of-the-green-dragon-resurrection"'), path)
            self.assertNotIn(f'<p class="rz-attribution">{OLD}', text, path)

    def test_the_icons_title_names_the_game_and_favicon_svg_is_still_its_copy(self):
        for path in ('assets/brand/enhanced-l.svg', 'assets/brand/favicon.svg'):
            self.assertEqual([f'{LONG}, the green L'], re.findall(r'<title>([^<]*)</title>', read(path)), path)
        self.assertEqual(read('assets/brand/enhanced-l.svg'), read('assets/brand/favicon.svg'))

    def test_the_ci_and_release_labels_use_the_short_name(self):
        self.assertIn(f'sonar.projectName={SHORT}\n', read('.github/sonar-project.properties'))
        self.assertIn('sonar.projectKey=Dragonsys_lotgd-resurrection-enhanced\n', read('.github/sonar-project.properties'))
        workflow = read('.github/workflows/release-cut.yml')
        self.assertIn(f'--title "{SHORT} $VERSION"', workflow)
        self.assertNotIn(f'--title "{OLD}', workflow)

    def test_the_package_text_and_the_readme_open_with_the_long_name(self):
        self.assertTrue(read('docs/package/INSTALL.txt').startswith(f'{LONG} @VERSION@\n'))
        self.assertIn(f"build = 'A release of {LONG}.'", read('scripts/build-release-package.py'))
        self.assertTrue(read('README.md').startswith(f'# {LONG}\n\n{LONG} is '))

    def test_the_refusals_and_the_about_page_name_the_game_by_its_long_name(self):
        for path in ('lib/common.php', 'lib/upgrade.php', 'lib/installer/fresh_install.php'):
            text = read(path)
            self.assertIn(f'{LONG} does not upgrade or migrate a 1.1.2 database', text, path)
        about = read('lib/about/about_default.php')
        self.assertIn(f'"About {LONG}"', about)
        self.assertIn(f'"Who made {LONG}"', about)
        self.assertNotIn('About Resurrection', about)
        self.assertNotIn('Who made Resurrection', about)

    def test_no_living_file_names_the_game_resurrection_enhanced(self):
        found = []
        for path in tracked():
            if path.startswith(LIVING_DIRECTORIES) or path in LIVING_FILES:
                try:
                    text = read(path)
                except UnicodeDecodeError:
                    continue
                if OLD in text:
                    found.append(path)
        self.assertEqual([], found)


if __name__ == '__main__':
    unittest.main()
