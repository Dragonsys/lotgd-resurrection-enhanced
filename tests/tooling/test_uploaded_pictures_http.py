"""The pictures staff upload for creatures, masters, mounts, road monsters and villages (maintenance task 153, issue #223).

The pages of docs/MAINT153-20261225.md, pressed as staff do. Two editors are checked end to end, the creature editor for the
game's own and the Village Editor for the Villages module's (a road monster and a village's banner): the editor's page offers
the upload only to staff who hold its flag; an upload is a POST of the page's form with its tokens and the box about the
rights ticked, and anything else is refused and keeps nothing; the file the game stores is a fresh WebP of the right size;
a replacement and a removal ask on a page from the server and change nothing until answered; the picture shows where the
game shows the thing; and deleting the thing deletes the file. The helper's own rules (what is refused, the re-encode, the
folder) are PHPUnit's: tests/unit/UploadedImageTest.php.

As test_villages_core_http.py, the server runs on a symlinked copy of the tree with its own configuration file, on the
installed test database the shard's install left, with mail going to a capture. The game's own folder for uploads is
used (the code finds it from its files), so each file a test makes is removed again, and so are the accounts and rows.
"""
import hashlib
import html
import json
import os
from pathlib import Path
import re
import struct
import subprocess
import sys
import tempfile
import unittest
import urllib.error
import urllib.parse
import urllib.request
import zlib

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server, link_game_tree  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

CREATURES = 'PicturesCreatures'
USERS = 'PicturesUsers'
PLAYER = 'PicturesPlayer'
SU_EDIT_CREATURES = 4
SU_EDIT_USERS = 64
MARKER = 'p153-' + hashlib.sha256(os.urandom(16)).hexdigest()[:8]
UPLOADS = ROOT / 'assets' / 'uploads'
QUESTION = re.compile(r"<h2 id='rz-staff-question-title'>(?P<question>[^<]*)</h2>")
SCENE = re.compile(r'class="rz-scene-img" src="([^"]*)" alt="([^"]*)"')


def png(width, height, seed=0):
    """A PNG of the size, a gradient the seed shifts, written by hand: no image library is needed."""
    rows = b''.join(b'\x00' + b''.join(bytes(((x + seed) % 256, (y * 2) % 256, (x + y) % 256)) for x in range(width)) for y in range(height))

    def chunk(kind, data):
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(rows)) + chunk(b'IEND', b'')


class UploadedPicturesHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-pictures-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        link_game_tree(ROOT, cls.tree, leave_out={'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'})
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        cls.accounts = {}
        cls.made = []
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts[CREATURES] = cls.make_account(CREATURES, SU_EDIT_CREATURES)
            cls.accounts[USERS] = cls.make_account(USERS, SU_EDIT_USERS)
            cls.accounts[PLAYER] = cls.make_account(PLAYER, 0)
            cls.villages_active = cls.query("SELECT active FROM modules WHERE modulename='villages'")[0]['active']
            cls.query("UPDATE modules SET active=1 WHERE modulename='villages'")
            cls.monsters = cls.query('SELECT * FROM villages_monsters ORDER BY monsterid')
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
            if cls.db is not None and cls.db.poll() is None:
                cls.remove_rows()
                cls.query('UPDATE modules SET active=? WHERE modulename=?', [getattr(cls, 'villages_active', 0), 'villages'])
                for acctid in cls.accounts.values():
                    cls.query('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid])
                    cls.remove_account(acctid)
        finally:
            cls.forget_files()
            if cls.db is not None:
                cls.db.stdin.close()
                cls.db.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    @classmethod
    def forget_files(cls):
        """Removes every picture the tests stored (the game's own folder), and a kind's folder they emptied."""
        for kind, number in cls.made:
            for path in (UPLOADS / kind).glob('%s*.webp' % number):
                path.unlink(missing_ok=True)
            try:
                (UPLOADS / kind).rmdir()
            except OSError:
                pass

    @classmethod
    def remove_rows(cls):
        cls.query('DELETE FROM creatures WHERE creaturename LIKE ?', ['%' + MARKER + '%'])
        cls.query('DELETE FROM villages_list WHERE name LIKE ?', ['%' + MARKER + '%'])
        cls.query('DELETE FROM villages_monsters')
        for row in cls.monsters:
            cls.query('INSERT INTO villages_monsters (' + ','.join(row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))

    @classmethod
    def tearDownClass(cls):
        try:
            cls.server.terminate()
            cls.server.wait(timeout=10)
        finally:
            cls.cleanup()

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.query("UPDATE modules SET active=1 WHERE modulename='villages'")

    def tearDown(self):
        try:
            self.remove_rows()
            self.forget_files()
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # Helpers ---------------------------------------------------------------------------------------------------------

    def player(self, login):
        """A browser signed in as the account, through the home page's form."""
        acctid = self.accounts[login]
        self.query("UPDATE accounts SET restorepage='village.php', allowednavs='a:0:{}', loggedin=0, laston=NOW(), lasthit=NOW() WHERE acctid=?", [acctid])
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
        browser = Browser(self.port)
        status, _, page = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(page, lambda target: target == 'login.php')[1], 'name': login, 'password': home.PASSWORD})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        return browser

    def get(self, browser, login, path):
        """The page, as the one navigation the account's last page allowed: (status, body)."""
        key = path.removeprefix('staff/')  # the stored links are kept by page key
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(key), key), self.accounts[login]])
        hops = self.follow(browser, path)
        return hops[-1][1], hops[-1][3]

    def forms(self, body):
        parser = Forms()
        parser.feed(body)
        return [(html.unescape(target), dict(fields)) for target, fields in parser.forms]

    def pick(self, body, fragment):
        """The one form of the page that posts to an address with `fragment` in it (ending in it, when it ends in a $): (address, fields)."""
        found = [(action, fields) for action, fields in self.forms(body)
                 if (action.endswith(fragment[:-1]) if fragment.endswith('$') else fragment in action)]
        self.assertEqual(1, len(found), (fragment, [a for a, _ in self.forms(body)]))
        return found[0]

    def send(self, browser, path, fields, picture=None, filename='picture.png'):
        """A POST of the form, multipart when a file goes with it: (status, headers, body). Redirects are not followed."""
        boundary = '----rz' + os.urandom(8).hex()
        parts = [('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (boundary, name, value)).encode() for name, value in fields.items()]
        if picture is not None:
            parts.append(('--%s\r\nContent-Disposition: form-data; name="picture"; filename="%s"\r\nContent-Type: application/octet-stream\r\n\r\n'
                          % (boundary, filename)).encode() + picture + b'\r\n')
        body = b''.join(parts) + ('--%s--\r\n' % boundary).encode()
        headers = {'Content-Type': 'multipart/form-data; boundary=' + boundary, 'Cookie': '; '.join('%s=%s' % c for c in browser.cookies.items())}
        request = urllib.request.Request('http://127.0.0.1:%d/%s' % (browser.port, path), data=body, headers=headers, method='POST')
        try:
            response = browser.opener.open(request, timeout=60)
        except urllib.error.HTTPError as error:
            response = error
        return response.status, response.headers, response.read().decode('utf-8', errors='replace')

    def stored(self, kind, number):
        """The file the game stored: (its bytes, or None)."""
        path = UPLOADS / kind / ('%s.webp' % number)
        return path.read_bytes() if path.is_file() else None

    def assertRefused(self, status, headers, body):
        self.assertTrue(status >= 400 or 'badnav.php' in str(headers.get('Location')), (status, headers.get('Location'), text(body)[:400]))

    def note(self, kind, number):
        type(self).made.append((kind, number))

    def creature(self):
        """A creature of the game's own, copied from its first and named with MARKER: its ID."""
        columns = [row['Field'] for row in self.query('SHOW COLUMNS FROM creatures') if row['Field'] != 'creatureid']
        values = [('?' if column == 'creaturename' else '`%s`' % column) for column in columns]
        self.query('INSERT INTO creatures (' + ','.join('`%s`' % c for c in columns) + ') SELECT ' + ','.join(values)
                   + ' FROM creatures ORDER BY creatureid LIMIT 1', ['Picture creature ' + MARKER])
        number = int(self.query('SELECT creatureid FROM creatures WHERE creaturename=?', ['Picture creature ' + MARKER])[0]['creatureid'])
        self.note('creature', number)
        return number

    def upload(self, browser, login, page, fragment, data, ticked=True, **more):
        """Presses the page's upload form (the one posting to `fragment`) with a picture: (status, headers, body)."""
        action, fields = self.pick(page, fragment)
        fields.pop('picture', None)
        fields.pop('rights', None)
        if ticked:
            fields['rights'] = '1'
        return self.send(browser, action, fields, data, **more)

    # The creature editor ------------------------------------------------------------------------------------------------

    def test_a_creature_picture_is_uploaded_replaced_and_removed_by_staff_who_edit_creatures_and_only_by_them(self):
        """The creature editor offers the upload to staff who edit creatures; a refusal keeps nothing; a replacement and a removal ask
        first; the stored file is a WebP of the portrait's size; deleting the creature deletes it."""
        number = self.creature()
        edit = 'staff/creatures.php?op=edit&creatureid=%d' % number
        browser = self.player(CREATURES)
        status, page = self.get(browser, CREATURES, edit)
        self.assertEqual(200, status, text(page)[:600])
        self.assertIn('No picture has been uploaded.', text(page))
        self.assertIn('I have the right to use this image in this game.', text(page))
        # Staff who edit users, not creatures, have no creature editor, and a request of theirs for the upload is refused.
        other = self.player(USERS)
        status, refused = self.get(other, USERS, edit)
        self.assertNotIn('I have the right to use this image', refused)
        action, fields = self.pick(page, 'op=picture&')
        self.assertIn('action_token', fields)
        self.assertRefused(*self.send(other, action, {**{k: v for k, v in fields.items() if k != 'picture'}, 'rights': '1'}, png(300, 400)))
        self.assertIsNone(self.stored('creature', number))
        # A GET of the upload is refused like the editor's other changes.
        status, refused = self.get(browser, CREATURES, action)
        self.assertEqual(405, status, text(refused)[:300])
        # Refusals keep nothing: the box not ticked, a file that is no picture, one that is too small, a token that was used.
        status, headers, body = self.upload(browser, CREATURES, page, 'op=picture&', png(300, 400), ticked=False)
        self.assertIn('Tick the box to say you have the right', text(body))
        self.assertIsNone(self.stored('creature', number))
        status, page = self.get(browser, CREATURES, edit)
        status, headers, body = self.upload(browser, CREATURES, page, 'op=picture&', b'This is text, not a picture.\n' * 40)
        self.assertEqual(200, status, text(body)[:400])
        self.assertIn('PNG or WebP', text(body))
        self.assertIsNone(self.stored('creature', number))
        status, page = self.get(browser, CREATURES, edit)
        status, headers, body = self.upload(browser, CREATURES, page, 'op=picture&', png(20, 20))
        self.assertIsNone(self.stored('creature', number))
        # The upload: a fresh WebP, 600 by 657, and the editor shows it.
        status, page = self.get(browser, CREATURES, edit)
        action, fields = self.pick(page, 'op=picture&')
        status, headers, body = self.upload(browser, CREATURES, page, 'op=picture&', png(300, 400))
        self.assertEqual(200, status, text(body)[:600])
        self.assertIn('The picture is saved.', text(body))
        first = self.stored('creature', number)
        self.assertIsNotNone(first)
        self.assertEqual(b'RIFF', first[:4])
        self.assertEqual(b'WEBP', first[8:12])
        self.assertLessEqual(len(first), 409600)
        size = self.php_eval("echo implode('x', array_slice(getimagesize(" + json.dumps(str(UPLOADS / 'creature' / ('%d.webp' % number))) + "), 0, 2));")
        self.assertEqual('600x657', size)
        self.assertRegex(body, r'assets/uploads/creature/%d\.webp\?v=[0-9a-f]{12}' % number)
        # The spent form's token does not work twice.
        self.assertRefused(*self.send(browser, action, {k: v for k, v in {**fields, 'rights': '1'}.items() if k != 'picture'}, png(300, 400, 9)))
        self.assertEqual(first, self.stored('creature', number))
        # The picture is served, as an image.
        status, headers, served = Browser(self.port).request('assets/uploads/creature/%d.webp' % number)
        self.assertEqual(200, status)
        self.assertEqual('image/webp', headers.get_content_type())
        # Replacing asks first, showing both pictures; nothing changes until it is answered.
        status, page = self.get(browser, CREATURES, edit)
        status, headers, body = self.upload(browser, CREATURES, page, 'op=picture&', png(500, 500, 40))
        self.assertEqual(200, status, text(body)[:600])
        self.assertEqual('Replace this picture?', html.unescape(QUESTION.search(body)['question']))
        self.assertIn('In use now', text(body))
        self.assertIn('The new picture', text(body))
        self.assertEqual(first, self.stored('creature', number), 'asked, not replaced')
        action, fields = self.pick(body, 'op=picture&')
        self.assertIn('confirmed', fields)
        self.assertRefused(*self.send(browser, action, {k: v for k, v in fields.items() if k not in ('csrf_token',)}))
        self.assertEqual(first, self.stored('creature', number))
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:600])
        self.assertIn('The picture is replaced.', text(hops[-1][3]))
        second = self.stored('creature', number)
        self.assertNotEqual(first, second)
        self.assertEqual([], [p.name for p in (UPLOADS / 'creature').glob('*pending*')], 'nothing is left waiting')
        # Removing asks first, and Cancel keeps the picture.
        page = hops[-1][3]
        action, fields = self.pick(page, 'op=picturedel&')
        hops = self.follow(browser, action, fields)
        self.assertEqual('Remove this picture?', html.unescape(QUESTION.search(hops[-1][3])['question']))
        self.assertEqual(second, self.stored('creature', number), 'asked, not removed')
        action, fields = self.pick(hops[-1][3], 'op=picturedel&')
        hops = self.follow(browser, action, fields)
        self.assertIn('The picture is removed.', text(hops[-1][3]))
        self.assertIsNone(self.stored('creature', number))
        self.assertIn('No picture has been uploaded.', text(hops[-1][3]))
        # Deleting the creature deletes a picture it has.
        status, page = self.get(browser, CREATURES, edit)
        self.assertEqual(200, self.upload(browser, CREATURES, page, 'op=picture&', png(300, 400))[0])
        self.assertIsNotNone(self.stored('creature', number))
        status, page = self.get(browser, CREATURES, 'staff/creatures.php?level=1')
        action, fields = self.pick(page, 'op=del&creatureid=%d' % number)
        hops = self.follow(browser, action, fields)
        action, fields = self.pick(hops[-1][3], 'op=del&creatureid=%d' % number)
        hops = self.follow(browser, action, fields)
        self.assertIn('Creature deleted', text(hops[-1][3]))
        self.assertIsNone(self.stored('creature', number), 'the picture went with the creature')

    # The Village Editor -------------------------------------------------------------------------------------------------

    def test_the_village_editor_uploads_a_road_monsters_picture_and_a_villages_banner_for_staff_who_edit_users(self):
        """A road monster's page and a village's page in the Village Editor take the upload; the banner shows on that village's own
        page in place of the shared scene; staff who edit creatures, not users, are refused."""
        monster = int(self.query("SELECT monsterid FROM villages_monsters WHERE slug='ditch-rats'")[0]['monsterid'])
        self.note('villages-monster', monster)
        edit = 'runmodule.php?module=villages&op=editor&sub=monster-edit&id=%d&admin=true' % monster
        browser = self.player(USERS)
        status, page = self.get(browser, USERS, edit)
        self.assertEqual(200, status, text(page)[:600])
        self.assertIn('I have the right to use this image in this game.', text(page))
        other = self.player(CREATURES)
        status, refused = self.get(other, CREATURES, edit)
        self.assertNotIn('I have the right to use this image', refused)
        action, fields = self.pick(page, 'sub=monster-picture$')
        self.assertRefused(*self.send(other, action, {**{k: v for k, v in fields.items() if k != 'picture'}, 'rights': '1'}, png(300, 400)))
        self.assertIsNone(self.stored('villages-monster', monster))
        status, headers, body = self.upload(browser, USERS, page, 'sub=monster-picture$', png(300, 400))
        self.assertEqual(200, status, text(body)[:600])
        self.assertIn('The picture is saved.', text(body))
        self.assertIsNotNone(self.stored('villages-monster', monster))
        status, listing = self.get(browser, USERS, 'runmodule.php?module=villages&op=editor&sub=monsters&admin=true')
        self.assertIn('Uploaded', text(listing))
        # Removing asks, then removes.
        status, body = self.get(browser, USERS, edit)
        action, fields = self.pick(body, 'sub=monster-picture-remove$')
        hops = self.follow(browser, action, fields)
        self.assertEqual('Remove this picture?', html.unescape(QUESTION.search(hops[-1][3])['question']))
        action, fields = self.pick(hops[-1][3], 'sub=monster-picture-remove$')
        hops = self.follow(browser, action, fields)
        self.assertIn('The picture is removed.', text(hops[-1][3]))
        self.assertIsNone(self.stored('villages-monster', monster))
        # A village's banner: a wide picture, 1200 by 400, shown on the village's own page.
        self.query('INSERT INTO villages_list (name,capital,active,author,chat,travel,sort) VALUES (?,0,1,?,1,1,0)', ['Bannerton ' + MARKER, ''])
        village = int(self.query('SELECT villageid FROM villages_list WHERE name=?', ['Bannerton ' + MARKER])[0]['villageid'])
        self.note('villages-village', village)
        edit = 'runmodule.php?module=villages&op=editor&sub=edit&id=%d&admin=true' % village
        status, page = self.get(browser, USERS, edit)
        self.assertEqual(200, status, text(page)[:600])
        self.assertIn('Banner', text(page))
        status, headers, body = self.upload(browser, USERS, page, 'sub=picture$', png(1500, 600))
        self.assertEqual(200, status, text(body)[:600])
        self.assertIn('The picture is saved.', text(body))
        size = self.php_eval("echo implode('x', array_slice(getimagesize(" + json.dumps(str(UPLOADS / 'villages-village' / ('%d.webp' % village))) + "), 0, 2));")
        self.assertEqual('1200x400', size)
        # A player in that village sees it as the page's banner, and a player in the main village sees the shared scene.
        self.query("UPDATE accounts SET location=?,restorepage='village.php',alive=1,hitpoints=10,maxhitpoints=10,age=1,specialinc='',badguy='',allowednavs='a:0:{}' WHERE acctid=?",
                   ['Bannerton ' + MARKER, self.accounts[PLAYER]])
        player = self.player(PLAYER)
        status, here = self.get(player, PLAYER, 'village.php')
        self.assertEqual(200, status, text(here)[:600])
        scene = SCENE.search(here)
        self.assertIsNotNone(scene, here[:600])
        self.assertRegex(html.unescape(scene[1]), r'^assets/uploads/villages-village/%d\.webp\?v=[0-9a-f]{12}$' % village)
        self.assertEqual('Bannerton ' + MARKER, html.unescape(scene[2]))
        main = self.query("SELECT value FROM settings WHERE setting='villagename'")[0]['value']
        self.query('UPDATE accounts SET location=?,allowednavs=? WHERE acctid=?', [main, 'a:0:{}', self.accounts[PLAYER]])
        status, there = self.get(player, PLAYER, 'village.php')
        self.assertNotIn('villages-village', there)
        # Deleting the village (it is off, and asks first) deletes its banner.
        self.query('UPDATE villages_list SET active=0 WHERE villageid=?', [village])
        status, page = self.get(browser, USERS, 'runmodule.php?module=villages&op=editor&admin=true')
        action, fields = self.pick(page, 'sub=delete&id=%d' % village)
        hops = self.follow(browser, action, fields)
        action, fields = self.pick(hops[-1][3], 'sub=delete&id=%d' % village)
        hops = self.follow(browser, action, fields)
        self.assertEqual([], self.query('SELECT 1 FROM villages_list WHERE villageid=?', [village]))
        self.assertIsNone(self.stored('villages-village', village), 'the banner went with the village')


if __name__ == '__main__':
    unittest.main()
