"""Downloading an enhanced module from the Modules page (maintenance task 161, issue #21; docs/MAINT161-20261227.md).

With the Game Setting "Download enhanced modules from GitHub" on, the Modules page offers a Download button for each module
whose entry on the compatible list says "from": "enhanced" and carries a zip, and an Update button on an installed one the
list has a newer version of. A press is a POST with the page's one-use token. The game fetches the zip from a local HTTPS
server (release_server.py) at the entry's commit, as it would from GitHub's raw files, checks its SHA-256 against the list,
unpacks it into the modules and assets folders and runs nothing: the module then shows under Not installed, where Install
works as before; an update replaces the files and leaves the module's record and settings alone. With the setting off the
page shows nothing new and a form posted anyway makes no connection. A zip that does not match its listed hash, an answer
that is not a zip and a missing file are refused on the page in plain words, with nothing written.

Nothing leaves the machine: the server listens on 127.0.0.1 with a CA and certificates made for the class
(tests/support/smtp_certificates.php), and the configuration file names it (COMPATIBLE_LIST_URL, COMPATIBLE_LIST_CAFILE). The
game runs on a symlinked copy of the tree whose modules, assets and lib folders are real folders of their own (so nothing is
written into the checkout), with its own compatible list naming the fixture, on the installed test database the shard's
install left. The account, the module's rows and the setting are the class's own and are put back.
"""
import hashlib
import html
import io
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
import zipfile

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server, link_game_tree  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from release_server import ReleaseTestServer, text_answer  # noqa: E402
from test_account_mail_http import text  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

STAFF = 'ModuleDownloadStaff'
MODULE = 'rzdlfix'
SU_MANAGE_MODULES = 65536
LIST_PATH = '/Dragonsys/lotgd-modules/master/compatible-modules-2.json'
COMMITS = {'1.0': 'a' * 40, '2.0': 'b' * 40}
# What the list says about the module for the Modules page: the four optional keys after "zip". The description holds
# markup, which the page must print as text.
ABOUT = {'name': 'Fixture Quest', 'author': 'A. Writer', 'category': 'Quests',
         'description': 'Quest <b>bold</b> <script>alert("x")</script> & more'}


def code(version, signal):
    # The Modules page loads a module's file to list it, so only its install step leaves a mark.
    return ("<?php\n"
            "function %s_getmoduleinfo(){ return ['name'=>'Download fixture','version'=>'%s','author'=>'Synthetic','category'=>'Tests']; }\n"
            "function %s_install(){ file_put_contents(%s, %s, FILE_APPEND); return true; }\nfunction %s_uninstall(){ return true; }\n"
            % (MODULE, version, MODULE, json.dumps(str(signal)), json.dumps(MODULE + ' install ' + version + '\n'), MODULE))


def make_zip(version, signal, extra=None):
    buffer = io.BytesIO()
    with zipfile.ZipFile(buffer, 'w', zipfile.ZIP_DEFLATED) as archive:
        archive.writestr(f'modules/{MODULE}.php', code(version, signal))
        archive.writestr(f'assets/{MODULE}/scene.webp', b'RIFF....WEBPfake' + version.encode())
        archive.writestr(f'docs/{MODULE}/README.md', f'# Fixture {version}\n')
        for name, contents in (extra or {}).items():
            archive.writestr(name, contents)
    return buffer.getvalue()


def fingerprint(contents):
    return hashlib.sha256(contents.replace('\r\n', '\n').encode()).hexdigest()


class ModuleDownloadHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form, press = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form, \
        home.StaffHomeHttpTests.press
    sign_in, staff_home = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.staff_home

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-module-download-')
        work = Path(cls.work.name)
        os.chmod(work, 0o755)
        cls.certs = work / 'certs'
        cls.certs.mkdir()
        made = subprocess.run([cls.php, str(ROOT / 'tests/support/smtp_certificates.php'), str(cls.certs)], capture_output=True, text=True, timeout=60)
        if made.returncode != 0 or made.stdout.strip() != 'ok':
            raise RuntimeError('The test certificates were not made: ' + made.stdout + made.stderr)
        cls.signal = work / 'loaded.txt'
        cls.signal.touch()
        os.chmod(cls.signal, 0o666)
        cls.tls = ReleaseTestServer('answer', cls.certs / 'localhost.pem', cls.certs / 'localhost.key')
        cls.tls.answers = {}
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n"
                              + "$COMPATIBLE_LIST_URL = " + json.dumps(f'https://localhost:{cls.tls.port}{LIST_PATH}') + ";\n"
                              + "$COMPATIBLE_LIST_CAFILE = " + json.dumps(str(cls.certs / 'ca.pem')) + ";\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        real = {'modules', 'lib', 'assets'}
        link_game_tree(ROOT, cls.tree, leave_out={'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'} | real)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        for name in real:
            (cls.tree / name).mkdir()
            for entry in (ROOT / name).iterdir():
                if not (name == 'lib' and entry.name == 'compatible-modules.json'):
                    os.symlink(entry, cls.tree / name / entry.name)
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        cls.accounts = {}
        cls.saved = None
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts[STAFF] = cls.make_account(STAFF, SU_MANAGE_MODULES)
            rows = cls.query("SELECT value FROM settings WHERE setting='module_download'")
            cls.saved = rows[0]['value'] if rows else None
            cls.reset()
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def reset(cls):
        """The module as a game that never had it: no files, no rows, the list naming version 1.0, the switch on."""
        for module in (MODULE,):
            for table in ('module_settings', 'module_hooks', 'modules'):
                cls.query('DELETE FROM ' + table + ' WHERE modulename=?', [module])
        for path in (cls.tree / 'modules' / (MODULE + '.php'), cls.tree / 'assets' / MODULE):
            if path.is_dir():
                shutil.rmtree(path)
            elif path.exists():
                path.unlink()
        for old in (cls.tree / 'modules').glob('.rz-download-*'):
            shutil.rmtree(old)
        cls.signal.write_text('')
        cls.publish(['1.0'])
        cls.set_switch('1')

    @classmethod
    def set_switch(cls, value):
        cls.query("DELETE FROM settings WHERE setting='module_download'")
        cls.query("INSERT INTO settings (setting,value) VALUES ('module_download',?)", [value])

    @classmethod
    def publish(cls, versions, about=ABOUT, **bodies):
        """The list names these versions (newest first) of the fixture, each with its zip and its commit, and the server
        answers each zip's path at the commit (or `bodies[version]` instead of the zip, as raw bytes of an answer). Each
        entry says `about` (name, author, category and description) after its zip; {} leaves them out."""
        entries = []
        cls.tls.answers = {}
        for version in sorted(versions, key=lambda v: [int(p) for p in v.split('.')], reverse=True):
            archive = make_zip(version, cls.signal)
            entries.append({'version': version, 'commit': COMMITS[version], 'min_game': '1.5.0',
                            'files': {f'modules/{MODULE}.php': fingerprint(code(version, cls.signal))},
                            'from': 'enhanced', 'zip': {'path': f'enhanced/{MODULE}/{MODULE}.zip', 'sha256': hashlib.sha256(archive).hexdigest()}, **about})
            path = f'/Dragonsys/lotgd-modules/{COMMITS[version]}/enhanced/{MODULE}/{MODULE}.zip'
            if version in bodies:
                if bodies[version] is not None:
                    cls.tls.answers[path] = bodies[version]
            else:
                cls.tls.answers[path] = text_answer(archive, 'application/zip')
        (cls.tree / 'lib' / 'compatible-modules.json').write_text(json.dumps({'format': 2, 'modules': {MODULE: entries}}, indent=2) + '\n')

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                for table in ('module_settings', 'module_hooks', 'modules'):
                    cls.query('DELETE FROM ' + table + ' WHERE modulename=?', [MODULE])
                cls.query("DELETE FROM settings WHERE setting='module_download'")
                cls.query("INSERT INTO settings (setting,value) VALUES ('module_download',?)", [cls.saved if cls.saved is not None else '0'])
                for acctid in cls.accounts.values():
                    cls.query('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid])
                    cls.remove_account(acctid)
        finally:
            if cls.db is not None:
                cls.db.stdin.close()
                cls.db.wait(timeout=10)
            cls.tls.close()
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
        self.reset()
        self.tls.requests.clear()
        self.base = self.tls.connections
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            self.assertEqual([], [line for line in log.read().splitlines() if line.strip()])

    # Helpers --------------------------------------------------------------------------------------------------------

    def installed(self):
        rows = self.query('SELECT active,version FROM modules WHERE modulename=?', [MODULE])
        return {k: str(v) for k, v in rows[0].items()} if rows else None

    def not_installed(self, browser, staff):
        """The Not installed list, from Staff home (staff) or from any Modules page."""
        if 'staff/modules.php?show=uninstalled' not in html.unescape(staff):
            _, status, staff = self.press(browser, staff, 'staff/modules.php')
            self.assertEqual(200, status, text(staff)[:600])
        _, status, page = self.press(browser, staff, 'staff/modules.php?show=uninstalled')
        self.assertEqual(200, status, text(page)[:600])
        return page

    def connections(self):
        return self.tls.connections - self.base

    def press_op(self, browser, page, op, module=MODULE):
        action, fields = self.form(page, lambda target: f'op={op}' in html.unescape(target) and 'module=' + module in html.unescape(target))
        return self.follow(browser, html.unescape(action), fields)[-1][3]

    def requested(self):
        return [request[0].split(' ')[1] for request in self.tls.requests]

    def module_file(self):
        return self.tree / 'modules' / (MODULE + '.php')

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_a_download_unpacks_the_module_and_installing_it_works_as_before(self):
        """The Not installed page offers the fixture for download; pressing it fetches the zip at the entry's commit,
        unpacks the module and its picture, runs nothing, and the module then has an Install button."""
        browser, _, staff = self.staff_home(STAFF)
        page = self.not_installed(browser, staff)
        self.assertIn('Modules you can download', text(page))
        self.assertEqual(0, self.connections(), 'a page makes no connection')
        self.assertFalse(self.module_file().exists())
        after = self.press_op(browser, page, 'download')
        self.assertIn(f'Downloaded {MODULE} version 1.0: 2 files unpacked. Nothing was run.', text(after))
        self.assertEqual([f'/Dragonsys/lotgd-modules/{COMMITS["1.0"]}/enhanced/{MODULE}/{MODULE}.zip'], self.requested(), 'pinned at the commit')
        self.assertEqual(code('1.0', self.signal), self.module_file().read_text())
        self.assertEqual(b'RIFF....WEBPfake1.0', (self.tree / 'assets' / MODULE / 'scene.webp').read_bytes())
        self.assertFalse((self.tree / 'docs' / MODULE).exists())
        self.assertEqual([], list((self.tree / 'modules').glob('.rz-download-*')))
        self.assertEqual('', self.signal.read_text(), 'the download ran no install step')
        self.assertIsNone(self.installed(), 'nothing was installed')
        # It now shows among the modules not installed, with Install; and Download is gone.
        self.assertIn(MODULE + '.php', after)
        # The skip link and the other links to a place on the page carry the page's own address, here the request's (maintenance
        # task 164, issue #102): they are not offers, so the check leaves them out.
        self.assertNotIn('op=download', html.unescape(re.sub(r'href="[^"]*#[^"]*"', 'href="#"', after)))
        action, fields = self.form(after, lambda target: 'op=install' in html.unescape(target) and 'module=' + MODULE in html.unescape(target))
        hops = self.follow(browser, html.unescape(action), fields)
        self.assertIn('Module installed. It is not yet active.', text(hops[-1][3]))
        self.assertEqual({'active': '0', 'version': '1.0'}, self.installed())
        self.assertEqual('rzdlfix install 1.0\n', self.signal.read_text(), 'Install ran the install step, as for any module')

    def test_the_download_list_shows_what_the_installed_list_shows(self):
        """A row has the name in bold with the version beside it, the short name and the description under it, and the
        category, status and author columns; the list's text is printed as text."""
        browser, _, staff = self.staff_home(STAFF)
        page = self.not_installed(browser, staff)
        table = page[page.index('Modules you can download'):]
        table = table[:table.index('</table>')]
        self.assertEqual(['Module', 'Category', 'Status', 'Author', 'Actions'], re.findall(r'<th scope=.col.>(.*?)</th>', table))
        row = table[table.index('<tbody>'):]
        self.assertIn("<td data-label=\"Module\"><b>Fixture Quest</b> 1.0<br><span class='rz-cell-note'>" + MODULE + '</span><br>'
                      'Quest &lt;b&gt;bold&lt;/b&gt; &lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; &amp; more</td>', row)
        self.assertIn('<td data-label="Category">Quests</td>', row)
        self.assertIn('<td data-label="Status">Not downloaded</td>', row)
        self.assertIn('<td data-label="Author"><span class=\'colLtCyan\'>A. Writer</span></td>', row)
        self.assertIn('op=download', html.unescape(row))
        self.assertNotIn('<script>alert', page)
        self.assertNotIn('<b>bold</b>', page)
        words = text(page)
        for shown in ('Fixture Quest', 'A. Writer', 'Quests', 'Not downloaded', 'Quest <b>bold</b>'):
            self.assertIn(shown, words)

    def test_a_list_that_gives_no_name_author_category_or_description_still_shows_the_module(self):
        self.publish(['1.0'], about={})
        browser, _, staff = self.staff_home(STAFF)
        page = self.not_installed(browser, staff)
        table = page[page.index('Modules you can download'):]
        row = table[table.index('<tbody>'):table.index('</table>')]
        self.assertIn("<td data-label=\"Module\"><b>" + MODULE + "</b> 1.0<br><span class='rz-cell-note'>" + MODULE + '</span></td>', row)
        self.assertIn('<td data-label="Category"></td>', row)
        self.assertIn('<td data-label="Status">Not downloaded</td>', row)
        self.assertIn("<td data-label=\"Author\"><span class='colLtCyan'></span></td>", row)
        self.assertIn('op=download', html.unescape(row))

    def test_an_update_replaces_the_files_and_runs_nothing_and_is_offered_only_for_a_newer_version(self):
        browser, _, staff = self.staff_home(STAFF)
        page = self.not_installed(browser, staff)
        after = self.press_op(browser, page, 'download')
        action, fields = self.form(after, lambda target: 'op=install' in html.unescape(target) and 'module=' + MODULE in html.unescape(target))
        self.assertIsNone(self.installed())
        # Only 1.0 is listed: no update.
        hops = self.follow(browser, html.unescape(action), fields)
        _, status, installed = self.press(browser, hops[-1][3], 'staff/modules.php')
        self.assertEqual(200, status)
        self.assertNotIn('op=update', html.unescape(installed))
        # 2.0 is listed: the installed row offers it.
        self.publish(['2.0', '1.0'])
        _, status, installed = self.press(browser, installed, 'staff/modules.php')
        self.assertEqual(200, status)
        self.assertIn('Update to 2.0', text(installed))
        self.signal.write_text('')
        done = self.press_op(browser, installed, 'update')
        self.assertIn(f'Updated {MODULE} to version 2.0: 2 files replaced. Nothing was run.', text(done))
        self.assertEqual(code('2.0', self.signal), self.module_file().read_text())
        self.assertEqual(b'RIFF....WEBPfake2.0', (self.tree / 'assets' / MODULE / 'scene.webp').read_bytes())
        self.assertEqual({'active': '0', 'version': '1.0'}, self.installed(), 'the module\'s record is not touched: Reinstall runs its install step')
        self.assertEqual('', self.signal.read_text(), 'nothing in the zip ran')
        self.assertIn(f'/Dragonsys/lotgd-modules/{COMMITS["2.0"]}/enhanced/{MODULE}/{MODULE}.zip', self.requested())
        # The files are the newest listed version now: no more Update.
        _, status, again = self.press(browser, done, 'staff/modules.php')
        self.assertEqual(200, status)
        self.assertNotIn('Update to', text(again))

    def test_with_the_setting_off_the_page_shows_nothing_and_a_form_posted_anyway_connects_nowhere(self):
        browser, _, staff = self.staff_home(STAFF)
        page = self.not_installed(browser, staff)
        action, fields = self.form(page, lambda target: 'op=download' in html.unescape(target) and 'module=' + MODULE in html.unescape(target))
        self.set_switch('0')
        # The form the page showed while the setting was on, posted after it was turned off: refused, nothing fetched.
        status, _, body = browser.request(html.unescape(action), fields)
        self.assertEqual(200, status, text(body)[:600])
        self.assertIn('Module not downloaded: Downloading modules is turned off', text(body))
        self.assertEqual(0, self.connections(), 'no connection')
        self.assertFalse(self.module_file().exists())
        # And the page itself no longer offers anything.
        page = self.not_installed(browser, page)
        self.assertNotIn('Modules you can download', text(page))
        self.assertNotIn('op=download', html.unescape(page))

    def test_a_zip_that_is_not_the_listed_one_is_refused_and_nothing_is_written(self):
        browser, _, staff = self.staff_home(STAFF)
        page = self.not_installed(browser, staff)
        other = make_zip('1.0', self.signal, {f'assets/{MODULE}/more.png': b'x'})
        self.tls.answers[f'/Dragonsys/lotgd-modules/{COMMITS["1.0"]}/enhanced/{MODULE}/{MODULE}.zip'] = text_answer(other, 'application/zip')
        after = self.press_op(browser, page, 'download')
        self.assertIn('Module not downloaded: The download\'s SHA-256 is not the one the compatible list gives, so nothing was unpacked.', text(after))
        self.assertFalse(self.module_file().exists())
        self.assertFalse((self.tree / 'assets' / MODULE).exists())

    def test_an_answer_that_is_not_a_zip_and_a_missing_file_are_refused_in_words(self):
        browser, _, staff = self.staff_home(STAFF)
        page = self.not_installed(browser, staff)
        path = f'/Dragonsys/lotgd-modules/{COMMITS["1.0"]}/enhanced/{MODULE}/{MODULE}.zip'
        self.tls.answers[path] = text_answer(b'<html>not a zip</html>', 'text/html; charset=utf-8')
        after = self.press_op(browser, page, 'download')
        self.assertIn('Module not downloaded: The download failed at the response stage: the response is not a zip file.', text(after))
        del self.tls.answers[path]
        after = self.press_op(browser, after, 'download')
        self.assertIn('Module not downloaded: The download failed at the response stage: the server answered HTTP 404, not 200.', text(after))
        self.assertFalse(self.module_file().exists())

    def test_a_form_for_a_module_the_list_no_longer_offers_is_refused(self):
        browser, _, staff = self.staff_home(STAFF)
        page = self.not_installed(browser, staff)
        action, fields = self.form(page, lambda target: 'op=download' in html.unescape(target) and 'module=' + MODULE in html.unescape(target))
        (self.tree / 'lib' / 'compatible-modules.json').write_text(json.dumps({'format': 2, 'modules': {}}) + '\n')
        status, _, body = browser.request(html.unescape(action), fields)
        self.assertEqual(400, status, text(body)[:600])
        self.assertEqual(0, self.connections())
        self.assertFalse(self.module_file().exists())

if __name__ == '__main__':
    unittest.main()
