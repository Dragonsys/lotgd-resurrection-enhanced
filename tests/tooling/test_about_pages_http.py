"""The About and License pages say what the game is now and who made it, then keep the 1.1.2 authors' text word for
word (maintenance task 22; docs/MAINT22-20261204.md).

Jim's brief, DO 1 and DO 2, and his decisions of 2026-12-04 (ROADMAP.md, "1.1.0"): the About page (about.php,
lib/about/about_default.php) opens with "About Legend of the Green Dragon: Enhanced", what the game is now, and "Who
made Legend of the Green Dragon: Enhanced", who maintains it and Jim's words about his work, with jimlunsford.com
linked; then a heading, "The original game, in its authors' words", and 1.1.2's text exactly as it was, with its notes that it may not be modified; then the server's own section (the impressum setting)
and the navigation, as in 1.1.2. The License page (about.php?op=license, lib/about/about_license.php) opens with "The
licenses today" in plain words, with LICENSE.txt, NOTICE and assets/LICENSE linked at the tag this version was cut from
(resurrection_doc_url(), lib/source_link.php), and one line saying it is not legal advice; then "The 1.1.2 authors'
explanation" and MightyE's text exactly as it was.

TESTS 1 and 2: a visitor who is not signed in opens the home page and presses About, then License Info, as the pages
offer them, following every redirect by its Location header. Each page's Resurrection sections come first, their text
exactly as written; the 1.1.2 authors' code is the historical tag's, string for string, and the page shows each of its
strings after the heading, in order. The server runs on a symlinked copy of the tree with its own configuration file,
on the installed test database the shard's install left, with mail going to a capture; the one setting a test changes
(impressum) is put back as it was. Each test fails at 8750686, where the pages were 1.1.2's alone.
"""
import hashlib
import html
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import game_clock  # noqa: E402
import doc_urls  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MARKER = 'ab22-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
TAG = 'historical-source-1.1.2'

# Jim's brief, DO 1: what the game is now, and who made it. The headings and the lead sentences carry this game's name
# since maintenance task 162 (issue #262); Jim's sentences about his work follow as he wrote them.
ABOUT_NOW = ("Legend of the Green Dragon: Enhanced runs the game of Legend of the Green Dragon 1.1.2 on today's PHP and "
             "databases. Its security is rebuilt. It has one new interface and original art, account mail for password "
             "recovery and address confirmation, and rebuilt staff tools. The rules, creatures and text are 1.1.2's.")
MAKERS = ("Dragonsys maintains Legend of the Green Dragon: Enhanced, a modified version of Resurrection. Resurrection is "
          "the work of Jim Lunsford, who preserved the 1.1.2 source on GitHub in 2019. In 2026 he led its modernization "
          "as a Phoenix 2:33 LLC project: he defined what the game should become, directed AI-assisted development, and "
          "tested every build on his own server before it shipped. More about his work: jimlunsford.com.")
ABOUT_HEADINGS = ['About Legend of the Green Dragon: Enhanced', 'Who made Legend of the Green Dragon: Enhanced',
                  "The original game, in its authors' words"]

# DO 2: the licenses today, in plain words, each line within the licenses (LICENSE.txt's public hosting sentence quoted).
LICENSE_LINES = [
    "The game's code and text are under the Creative Commons Attribution-NonCommercial-ShareAlike 2.0 license, with the "
    "authors' terms in LICENSE.txt: no commercial use, changes shared under the same license, and the copyright notices and "
    "the authors' credit kept intact. The game shows them on every page.",
    "Resurrection's changes and additions are Copyright (c) 2026 Phoenix 2:33 LLC, under the same license.",
    "The original art (the scenes, portraits and icons) is under the Creative Commons Attribution-ShareAlike "
    "4.0 license, credited \"Art by Phoenix 2:33 LLC, CC BY-SA 4.0\"; this version recolored the portraits' backdrops and "
    "four icons. The game's icon, the green L, is under the same license, credited \"Icon by Dragonsys, CC BY-SA 4.0\".",
    "The fonts are under the SIL Open Font License 1.1.",
    "LICENSE.txt says that a server that lets people \"outside of a normal circle of family and its social acquaintances\" "
    "play the game must make any and all changes made to the game available on request, arrange a special license with the "
    "authors, or remove the code. The version line at the foot of every page, LoGD: Enhanced and its version, links to the address this server gives "
    "for its source. An administrator sets it under Source code address, in Settings, under Server and mail.",
]
LICENSE_HEADINGS = ['The licenses today', "The 1.1.2 authors' explanation"]
LICENSE_FILES = ['LICENSE.txt', 'NOTICE', 'assets/LICENSE']
OUTPUT = re.compile(r'(?<![_a-z])output\("((?:[^"\\]|\\.)*)"')


def at_tag(path):
    return subprocess.run(['git', 'show', f'{TAG}:{path}'], cwd=ROOT, capture_output=True, text=True, check=True).stdout


def shown(literal):
    """What the page shows of one of 1.1.2's output() strings, every space left out: the PHP escapes read, the color and
    layout codes (`@, `n and the like) and the HTML tags dropped, the entities read."""
    value = re.sub(r'\\(.)', r'\1', literal)
    assert '$' not in value, value
    value = re.sub(r'`.', '', value)
    value = re.sub(r'<[^>]+>', '', value)
    return re.sub(r'\s+', '', html.unescape(value))


def literals(code):
    """The first argument of each output() call in `code`, in order; a line commented out (1.1.2 left one) shows nothing."""
    return OUTPUT.findall(re.sub(r'(?m)^[ \t]*//.*$', '', code))


def plain(fragment):
    """A fragment of the page as a reader reads it: its tags dropped (a link's text read in its sentence), its entities
    read, its spaces collapsed."""
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', '', fragment))).strip()


def headings(content):
    return [plain(found) for found in re.findall(r'<h2[^>]*>(.*?)</h2>', content, re.S)]


class AboutPagesHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    local, follow, press, setting = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.press, \
        home.StaffHomeHttpTests.setting

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-about-pages-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.impressum = [row['value'] for row in cls.query("SELECT value FROM settings WHERE setting='impressum'")]
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None and hasattr(cls, 'impressum'):
                cls.query("DELETE FROM settings WHERE setting='impressum'")
                for value in cls.impressum:
                    cls.query("INSERT INTO settings (setting,value) VALUES ('impressum',?)", [value])
        finally:
            if cls.db is not None:
                cls.db.stdin.close()
                cls.db.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    @classmethod
    def tearDownClass(cls):
        try:
            cls.server.terminate()
            cls.server.wait(timeout=10)
        finally:
            cls.cleanup()

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        self.query("DELETE FROM settings WHERE setting='impressum'")
        for value in self.impressum:
            self.query("INSERT INTO settings (setting,value) VALUES ('impressum',?)", [value])
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            self.assertEqual([], [line for line in log.read().splitlines() if line.strip()])

    def visit(self, *chain):
        """A visitor who is not signed in opens the home page and presses each link of `chain` in turn: the last page's
        main content."""
        browser = Browser(self.port)
        hops = self.follow(browser, 'home.php')
        self.assertEqual(200, hops[-1][1])
        page = hops[-1][3]
        for address in chain:
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status, path)
        self.page = page
        return page[page.index('<main'):page.index('</main>')]

    def assertShownInOrder(self, strings, shown_text, start):
        """Each of 1.1.2's strings shows in the page text, every space left out, after `start` and after the one before it:
        the position after the last."""
        at = start
        for literal in strings:
            expected = shown(literal)
            if not expected:
                continue
            found = shown_text.find(expected, at)
            self.assertGreaterEqual(found, 0, f'not shown after the one before it: {expected[:120]}')
            at = found + len(expected)
        return at

    # TESTS 1: the About page ----------------------------------------------------------------------------------------

    def test_the_about_page_says_what_the_game_is_now_and_who_made_it_then_keeps_the_authors_text(self):
        """About: "About Legend of the Green Dragon: Enhanced" and "Who made Legend of the Green Dragon: Enhanced" first, their text exactly as written and jimlunsford.com
        linked; then "The original game, in its authors' words" and 1.1.2's text, its code the historical tag's string
        for string (the "may not be modified" notes kept) and each of its strings shown in order; then the server's own
        section, the impressum; the navigation is 1.1.2's. At 8750686 the page opened with 1.1.2's text."""
        impressum = f'Server notes {MARKER}'
        self.setting('impressum', impressum)
        content = self.visit('about.php')
        self.assertEqual(ABOUT_HEADINGS, headings(content)[:3])
        sections = {}
        for key in ('rz-about-now', 'rz-about-makers'):
            found = re.search(rf"<section class='rz-about-section' aria-labelledby='{key}'><h2 id='{key}'>[^<]*</h2><p>(.*?)</p></section>",
                              content, re.S)
            self.assertIsNotNone(found, key)
            sections[key] = found.group(1)
        self.assertEqual(ABOUT_NOW, plain(sections['rz-about-now']))
        self.assertEqual(MAKERS, plain(sections['rz-about-makers']))
        self.assertEqual([('https://jimlunsford.com', 'jimlunsford.com')],
                         re.findall(r"<a href='([^']*)'[^>]*>([^<]*)</a>", sections['rz-about-makers']))
        self.assertEqual(['https://jimlunsford.com'], re.findall(r"<a href='([^']*)' target='_blank' rel='noopener noreferrer'>",
                                                                 sections['rz-about-makers']))

        # The authors' code: the historical tag's, string for string, both its sections (the authors' text and the
        # server's own) and the navigation after them.
        source = (ROOT / 'lib' / 'about' / 'about_default.php').read_text(encoding='utf-8')
        original = at_tag('lib/about/about_default.php')
        self.assertIn('lib/about/about_default.php', at_tag('about.php').replace('about_$op', ''), 'the 1.1.2 about page is this file')
        block = lambda code: code[code.index('\tswitch($val){'):code.index('addnav("About LoGD");')]
        self.assertEqual(block(original), block(source))
        self.assertEqual(original[original.index('addnav("About LoGD");'):original.rindex('?>')], source[source.index('addnav("About LoGD");'):source.rindex('?>')])
        self.assertIn('This section may not be modified', block(source))
        authors = block(original)
        authors = authors[authors.index('case "1":'):]
        strings = literals(authors)
        self.assertEqual(20, len(strings))
        self.assertIn('We hope you enjoy the game!', strings[-1])

        # The page: Resurrection's sections, the heading, the authors' text in order, then the impressum.
        page = re.sub(r'\s+', '', text(content))
        now, makers = page.index(shown(ABOUT_NOW)), page.index(shown(MAKERS))
        heading = page.index(shown(ABOUT_HEADINGS[2]))
        self.assertLess(now, makers)
        self.assertLess(makers, heading)
        end = self.assertShownInOrder(strings, page, heading)
        self.assertGreaterEqual(page.index(shown(impressum)), end)
        links = {shell.normal(h) for h in re.findall(r'<a [^>]*href="([^"]+)"', self.page)}
        for address in ('about.php?op=setup', 'about.php?op=listmodules', 'about.php?op=license', 'index.php'):
            self.assertIn(address, links)

    # TESTS 2: the License page --------------------------------------------------------------------------------------

    def test_the_license_page_leads_with_the_licenses_today_then_keeps_mightyes_explanation(self):
        """License Info: "The licenses today" first, its five lines exactly as written, LICENSE.txt, NOTICE and
        assets/LICENSE linked at the tag of the running version (at main for a -dev version), and the line that it is
        not legal advice; then "The 1.1.2 authors' explanation" and MightyE's text, its code the historical tag's string
        for string and each string shown in order. At 8750686 the page was MightyE's text alone."""
        content = self.visit('about.php', 'about.php?op=license')
        self.assertEqual(LICENSE_HEADINGS, headings(content)[:2])
        found = re.search(r"<section class='rz-about-section' aria-labelledby='rz-license-today'><h2 id='rz-license-today'>The licenses today</h2>"
                          r"<ul class='rz-about-list'>(.*?)</ul><p>(.*?)</p><p>(.*?)</p></section>", content, re.S)
        self.assertIsNotNone(found)
        items, read, advice = found.groups()
        self.assertEqual(LICENSE_LINES, [plain(item) for item in re.findall(r'<li>(.*?)</li>', items, re.S)])
        self.assertEqual('Read them in full, as they stand for this version: LICENSE.txt, NOTICE and assets/LICENSE.', plain(read))
        # At the running version's tag; a -dev version, never tagged, at main (Version::docRef(), as every document
        # link). Maintenance task 22 wrote this at 1.1.0-rc.3 and pinned the tag; maintenance task 24 set 1.1.1-dev.
        self.assertEqual([(f'{doc_urls.REPOSITORY}/blob/{doc_urls.doc_ref()}/{name}', name) for name in LICENSE_FILES],
                         re.findall(r'<a href="([^"]*)">([^<]*)</a>', read))
        for name in LICENSE_FILES:
            self.assertTrue((ROOT / name).is_file(), name)
        self.assertEqual('This page is a summary, not legal advice: the license texts are what apply.', plain(advice))

        # MightyE's code: the historical tag's, string for string; the page shows each string after the heading, in order.
        source = (ROOT / 'lib' / 'about' / 'about_license.php').read_text(encoding='utf-8')
        original = at_tag('lib/about/about_license.php')
        mighty = lambda code: code[code.index('output("`@MightyE tells you'):]
        self.assertEqual(mighty(original), mighty(source))
        strings = literals(mighty(original))
        self.assertEqual(18, len(strings))
        page = re.sub(r'\s+', '', text(content))
        today = page.index(shown(LICENSE_LINES[0]))
        heading = page.index(shown(LICENSE_HEADINGS[1]))
        self.assertLess(today, heading)
        self.assertShownInOrder(strings, page, heading)


if __name__ == '__main__':
    unittest.main()
