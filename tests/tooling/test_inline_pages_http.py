"""Pages that were pop-up windows are pages of the game, each with its way back (maintenance task 99; issue #97;
docs/MAINT99-20261215.md).

Mail, the Message of the Day, Petition for Help with the F.A.Q., the Translator Tool and the User Editor's "View last page
hit" opened in a separate pop-up window. They now open in the game's own window, as the Privacy Policy does: outside forced
navigation, keeping the page the player came from (its allowed navigation, restore page and kept page stay as they were),
and each ends with its way back: Return to the game (badnav.php, which shows the page they left again) and, where the page
they left allowed it and no fight or forced choice is in progress, Return to the Village or Return to the Forest.

TESTS: the header's links are plain links; as a signed-in player each page is a game page with its way back, the way back
works, and nothing the page left changes (TESTS 1); a page in a fight, an event or a forced choice offers Return to the game
only and returns to that page (TESTS 2); mail, petitions and the MoTD still send, with the counts in the header (TESTS 3); a
visitor who is not signed in uses the F.A.Q. and Petition for Help from the login page (TESTS 4); the staff pages are in the
staff frame (TESTS 5); a mail limit refusal is framed in the game (TESTS 6).

Each test fails at da1959c, where these pages were pop-up windows. The tests take the player's path: they sign in through
the home page's form, press the page's own links, submit its own forms and follow every redirect. They take
test_staff_home_http.py's fixture: the server runs on a symlinked copy of the tree with its own configuration file, on the
installed test database the shard's install left, with mail going to a capture. Every synthetic row carries MARKER or
belongs to the class's accounts, and is removed.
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
from loopback_server import link_game_tree, start_php_server  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

PLAYER, OTHER, TRANSLATOR, EDITOR = 'InlinePlayer', 'InlineOther', 'InlineTranslator', 'InlineEditor'
MARKER = 'ip99-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
NAV = re.compile(r'<a href="([^"]*)"[^>]*class="rz-navitem nav"[^>]*><span class="rz-key"[^>]*>[^<]*</span><span class="rz-navlabel">(.*?)</span></a>', re.S)
# The header's three controls, as the game prints them: plain links, no window.
CONTROL = r"<a href='%s\.php' class='rz-control rz-control-%s (?:hotmotd|motd)' aria-label='[^']*' title='[^']*'>"
PAGES = (('mail.php', 'Ye Olde Poste Office'), ('motd.php', 'Message of the day'), ('petition.php', 'Petition for Help'))
FIGHT = 'a:1:{s:12:"creaturename";s:4:"Boar";}'


def navs(body):
    """The page's navigation items: [(address, label)]."""
    return [(html.unescape(href), text(label).strip()) for href, label in NAV.findall(body)]


def way(body):
    """The way back the page offers: the Return links, and the login page."""
    return [(shell.normal(href), label) for href, label in navs(body) if label.startswith('Return to') or label == 'Login Page']


def windows(page):
    """The page's links that open a window or a tab of their own and lead into the game (the credits' links to other
    sites open a tab and are not the game's)."""
    return [tag for tag in re.findall(r'<a [^>]*>', page)
            if re.search(r'target=|data-rz-popup', tag) and not re.search(r'href=["\']https?://', tag)]


def nav_state(*keys):
    """A stored allowednavs value allowing `keys`."""
    return 'a:%d:{' % len(keys) + ''.join('s:%d:"%s";b:1;' % (len(key.encode()), key) for key in keys) + '}'


def allowed(stored):
    """The links a stored allowednavs column allows."""
    return re.findall(r's:\d+:"([^"]*)";b:1;', stored or '')


class InlinePagesHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, count, setting = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.count, home.StaffHomeHttpTests.setting
    press, submit = players.PlayersAdminHttpTests.press, players.PlayersAdminHttpTests.submit

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-inline-pages-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        link_game_tree(ROOT, cls.tree, {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'})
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
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            f = cls.flags
            cls.accounts = {}
            for login, flags in ((PLAYER, 0), (OTHER, 0), (TRANSLATOR, f['SU_IS_TRANSLATOR']),
                                 (EDITOR, f['SU_EDIT_USERS'] | f['SU_POST_MOTD'] | f['SU_EDIT_PETITIONS'])):
                cls.accounts[login] = cls.make_account(login, flags)
            cls.motd = [row['value'] for row in cls.query("SELECT value FROM settings WHERE setting='mailsizelimit'")]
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
                for acctid in getattr(cls, 'accounts', {}).values():
                    cls.query('DELETE FROM mail WHERE msgto=? OR msgfrom=?', [acctid, acctid])
                    cls.remove_account(acctid)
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

    @classmethod
    def remove_rows(cls):
        like = '%' + MARKER + '%'
        cls.query('DELETE FROM petitions WHERE body LIKE ?', [like])
        cls.query('DELETE FROM motd WHERE motdtitle LIKE ?', [like])
        cls.query('DELETE FROM translations WHERE outtext LIKE ?', [like])
        for acctid in getattr(cls, 'accounts', {}).values():
            cls.query('DELETE FROM mail WHERE msgto=? OR msgfrom=?', [acctid, acctid])
            cls.query("UPDATE accounts SET badguy='', specialinc='', restorepage='village.php', allowednavs='a:0:{}', loggedin=0 WHERE acctid=?", [acctid])

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        try:
            self.remove_rows()
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # Reading the page ---------------------------------------------------------------------------------------------

    def state(self, login):
        """What the page a player left keeps: its allowed navigation, restore page and kept copy."""
        acctid = self.accounts[login]
        row = self.query('SELECT allowednavs,restorepage FROM accounts WHERE acctid=?', [acctid])[0]
        return row['allowednavs'], row['restorepage'], self.query('SELECT output FROM accounts_output WHERE acctid=?', [acctid])[0]['output']

    def assertGamePage(self, page, heading, signed_in=True):
        """A page of the game: the game's frame, not a pop-up's."""
        self.assertEqual(heading, shell.title(page))
        self.assertIn('<body class="rz-page">', page)
        self.assertNotIn('rz-popup', page)
        self.assertNotIn('data-rz-popup', page)
        self.assertEqual([], windows(page))
        self.assertIn('<main class="rz-main"', page)
        if signed_in:
            self.assertIn('rz-statsection', page)

    def assertKept(self, login, before):
        """The page the player left is as it was: restore page and kept copy exactly; the allowed navigation only as it was
        (the way back adds none), so Return to the game and the links of that page work."""
        after = self.state(login)
        self.assertEqual(before[0], after[0])
        self.assertEqual(before[1:], after[1:])

    # TESTS 1: a signed-in player ------------------------------------------------------------------------------------

    def test_the_header_links_open_game_pages_with_their_way_back(self):
        """The header's Mail, MoTD and Petition for Help are plain links: no new tab, no window. Each opens a page of the game
        (the frame with the character panel, never the pop-up's), whose navigation is Return to the game; the allowed
        navigation, restore page and kept copy of the village are unchanged, and Return to the game shows the village again.
        At da1959c each link carried target="_blank" and data-rz-popup, and each page was a pop-up's frame."""
        browser, village = self.sign_in(PLAYER)
        for kind in ('mail', 'motd', 'petition'):
            self.assertRegex(village, CONTROL % (kind, kind))
        self.assertEqual([], windows(village))
        before = self.state(PLAYER)
        for address, heading in PAGES:
            with self.subTest(page=address):
                path, status, page = self.press(browser, village, address)
                self.assertEqual((200, address), (status, path.split('?')[0]))
                self.assertGamePage(page, heading)
                # From the village the way back is the village itself: one link, named for it, no second one to the same page.
                self.assertEqual([('badnav.php', 'Return to the Village')], way(page))
                self.assertKept(PLAYER, before)
                path, status, back = self.press(browser, page, 'badnav.php')
                self.assertEqual(200, status)
                self.assertIn('href="forest.php', back)
                self.assertNotIn('Your navs are corrupted', back)
                self.assertKept(PLAYER, before)
        # The pages inside them stay game pages with the way back: the F.A.Q. and its contents, the mail's Write.
        path, status, faq = self.press(browser, village, 'petition.php')
        for op, heading in (('faq', 'Frequently Asked Questions (FAQ)'), ('primer', 'New Player Primer'), ('faq1', 'General Questions'),
                            ('faq2', 'General Questions with Spoilers'), ('faq3', 'Specific and Technical Questions')):
            with self.subTest(faq=op):
                status, headers, faq = browser.request(f'petition.php?op={op}')
                self.assertEqual(200, status)
                self.assertGamePage(faq, heading)
                self.assertEqual([('badnav.php', 'Return to the Village')], way(faq))
        self.assertIn('Where are the pop-up windows?', browser.request('petition.php?op=faq3')[2])
        mail = self.follow(browser, 'mail.php?op=address')[-1][3]
        self.assertGamePage(mail, 'Ye Olde Poste Office')
        self.assertKept(PLAYER, before)

    def test_the_way_back_names_the_village_and_the_forest_where_they_were_allowed(self):
        """From the forest the page offers Return to the Forest, Return to the Village and Return to the game, each as the
        forest page allowed it: following Return to the Village is no bad nav and Return to the Forest shows the forest. From a
        shop it offers the village. At da1959c the pop-up had no way back."""
        browser, village = self.sign_in(PLAYER)
        path, status, forest = self.press(browser, village, 'forest.php')
        self.assertEqual((200, 'forest.php'), (status, path.split('?')[0]))
        kept_forest = forest
        before = self.state(PLAYER)
        stored = allowed(before[0])
        for address, heading in PAGES:
            with self.subTest(page=address):
                page = self.follow(browser, address)[-1][3]
                self.assertGamePage(page, heading)
                self.assertEqual([('badnav.php', 'Return to the Forest'), ('village.php', 'Return to the Village')], way(page))
                # Each named link is a nav the forest page allowed, exactly: nothing was added to the allowed navigation.
                for href, label in navs(page):
                    if label == 'Return to the Village':
                        self.assertIn(href, stored, label)
                self.assertKept(PLAYER, before)
        page = self.follow(browser, 'motd.php')[-1][3]
        path, status, back = self.press(browser, page, 'village.php')
        self.assertEqual((200, 'village.php'), (status, path.split('?')[0]))
        self.assertIn('href="forest.php', back)
        self.assertNotIn('Your navs are corrupted', back)
        # The forest again, from a page that left the forest's navigation as it was: Return to the Forest shows it.
        path, status, forest = self.press(browser, back, 'forest.php')
        page = self.follow(browser, 'mail.php')[-1][3]
        path, status, back = self.press(browser, page, 'badnav.php')
        self.assertEqual(200, status)
        self.assertEqual(shell.title(kept_forest), shell.title(back))
        self.assertNotIn('Your navs are corrupted', back)
        # A shop: the village only.
        path, status, shop = self.press(browser, back, 'village.php')
        path, status, shop = self.press(browser, shop, 'weapons.php')
        self.assertEqual(200, status)
        page = self.follow(browser, 'petition.php')[-1][3]
        self.assertEqual([('badnav.php', 'Return to the game'), ('village.php', 'Return to the Village')], way(page))
        path, status, back = self.press(browser, page, 'village.php')
        self.assertEqual((200, 'village.php'), (status, path.split('?')[0]))

    # TESTS 2: a fight, an event or a forced choice cannot be left -------------------------------------------------------

    def test_a_fight_or_a_forced_page_offers_only_return_to_the_game(self):
        """A player in a fight, in an event waiting for a choice, or on a page that allows no village or forest link has
        the header links like any page; the pages open, offer Return to the game and no named page, and Return to the game
        shows that page again, its links working. Nothing the page left changes. At da1959c the pop-ups offered no way
        back at all."""
        acctid = self.accounts[PLAYER]
        for label, columns in (('a fight', {'badguy': FIGHT}), ('an event', {'specialinc': 'forest/test'}), ('a forced page', {})):
            with self.subTest(case=label):
                browser, village = self.sign_in(PLAYER)
                kept = f'<html><head><title>{MARKER}</title></head><body><h1>{MARKER} {label}</h1><a href="forest.php?op=fight&amp;c=1-123456">Fight</a></body></html>'
                # The page they were on: only its own links allowed (a fight's buttons, an event's choices, a forced page's Continue).
                navs_only = nav_state('forest.php?op=fight&c=1-123456')
                self.query('UPDATE accounts SET badguy=?, specialinc=?, allowednavs=?, restorepage=? WHERE acctid=?',
                           [columns.get('badguy', ''), columns.get('specialinc', ''), navs_only, 'forest.php?op=fight', acctid])
                self.query('UPDATE accounts_output SET output=? WHERE acctid=?', [kept, acctid])
                before = self.state(PLAYER)
                self.assertEqual(kept, before[2])
                for address, heading in PAGES:
                    page = self.follow(browser, address)[-1][3]
                    self.assertGamePage(page, heading)
                    self.assertEqual([('badnav.php', 'Return to the game')], way(page), address)
                    self.assertNotIn('Return to the Village', page)
                    self.assertNotIn('Return to the Forest', page)
                    self.assertEqual(before, self.state(PLAYER), address)
                status, headers, back = browser.request('badnav.php')
                self.assertEqual(200, status)
                self.assertIn(f'{MARKER} {label}', back)
                self.assertEqual(before[:2] + (kept,), self.state(PLAYER))
        # A fight stored while the page they left still allowed the village (a stale link): the page still offers no way off.
        browser, village = self.sign_in(PLAYER)
        self.query('UPDATE accounts SET badguy=? WHERE acctid=?', [FIGHT, acctid])
        before = self.state(PLAYER)
        self.assertIn('village.php', before[0])
        page = self.follow(browser, 'mail.php')[-1][3]
        self.assertEqual([('badnav.php', 'Return to the game')], way(page))
        self.assertEqual(before, self.state(PLAYER))

    # TESTS 3: mail, petitions and the MoTD still work ---------------------------------------------------------------

    def test_mail_still_sends_and_the_header_counts_it(self):
        """Mail sent from the game page arrives; the recipient's header counts it on every page, the mail page too, and
        reading it there counts it read at once. Write, the send form and the message's own page keep their way back. At
        da1959c the mail page was a pop-up."""
        sender, village = self.sign_in(PLAYER)
        page = self.follow(sender, f'mail.php?op=write&to={OTHER}')[-1][3]
        self.assertGamePage(page, 'Ye Olde Poste Office')
        action, fields = self.form(page, lambda target: target == 'mail.php?op=send')
        fields.update({'subject': MARKER + ' hello', 'body': 'A message ' + MARKER})
        hops = self.follow(sender, action, fields)
        self.assertEqual(200, hops[-1][1])
        sent = hops[-1][3]
        self.assertIn('Your message was sent!', sent)
        self.assertGamePage(sent, 'Ye Olde Poste Office')
        self.assertEqual([('badnav.php', 'Return to the Village')], way(sent))
        rows = self.query('SELECT msgto,msgfrom,subject,seen FROM mail WHERE subject LIKE ?', ['%' + MARKER + '%'])
        self.assertEqual([(str(self.accounts[OTHER]), str(self.accounts[PLAYER]), MARKER + ' hello', '0')],
                         [(str(r['msgto']), str(r['msgfrom']), r['subject'], str(r['seen'])) for r in rows])
        receiver, village = self.sign_in(OTHER)
        self.assertIn('Ye Olde Mail: 1 new, 0 old', village)
        path, status, inbox = self.press(receiver, village, 'mail.php')
        self.assertGamePage(inbox, 'Ye Olde Poste Office')
        self.assertIn('Ye Olde Mail: 1 new, 0 old', inbox)
        self.assertIn(MARKER + ' hello', inbox)
        message = self.query('SELECT messageid FROM mail WHERE subject LIKE ?', ['%' + MARKER + '%'])[0]['messageid']
        read = self.follow(receiver, f'mail.php?op=read&id={message}')[-1][3]
        self.assertGamePage(read, 'Ye Olde Poste Office')
        self.assertIn('A message ' + MARKER, read)
        self.assertIn('Ye Olde Mail: 0 new, 1 old', read)
        self.assertEqual([('badnav.php', 'Return to the Village')], way(read))
        # The message page's links stay in the window: Report to Admin is the petition page.
        self.assertNotIn('target=', re.search(r'<a href="petition\.php\?[^"]*abuse=yes"[^>]*>', read).group(0))
        path, status, back = self.press(receiver, read, 'badnav.php')
        self.assertEqual(200, status)
        self.assertIn('href="forest.php', back)

    def test_a_petition_sends_from_the_game_page_and_staff_see_the_counts(self):
        """Petition for Help sends from the game page, with the player's own name and address and the CSRF token; the
        staff member's header counts the petition on the MoTD page, the mail page and the petition page. At da1959c the
        petition page was a pop-up."""
        browser, village = self.sign_in(PLAYER)
        page = self.follow(browser, 'petition.php')[-1][3]
        self.assertGamePage(page, 'Petition for Help')
        action, fields = self.form(page, lambda target: target == 'petition.php?op=submit')
        fields.update({'description': MARKER + ' something is wrong'})
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1])
        self.assertGamePage(hops[-1][3], 'Petition for Help')
        self.assertIn('Your petition has been sent to the server admin.', hops[-1][3])
        self.assertEqual([('badnav.php', 'Return to the Village')], way(hops[-1][3]))
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM petitions WHERE body LIKE ?', ['%' + MARKER + '%']))
        # A post without the token is refused, and sends nothing.
        status, _, body = browser.request('petition.php?op=submit', {'description': MARKER + ' no token'})
        self.assertEqual(403, status)
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM petitions WHERE body LIKE ?', ['%' + MARKER + '%']))
        staff, village = self.sign_in(EDITOR)
        for address, heading in PAGES:
            with self.subTest(page=address):
                page = self.follow(staff, address)[-1][3]
                self.assertGamePage(page, heading)
                self.assertIn('rz-petition-badges', page)
                self.assertRegex(page, r'<span class=\'rz-petition-badge-name\'>Unhandled</span> [1-9]')

    def test_the_message_of_the_day_reads_and_the_staff_posts_it_in_the_game_frame(self):
        """The MoTD reads as a game page, and marks itself read at once (no unread dot on the page that shows it); a staff
        member with the MoTD flag posts a message and deletes it on the same page, the question for the deletion asked on a
        page of the game with its way back. At da1959c both were in the pop-up's frame."""
        staff, village = self.sign_in(EDITOR)
        page = self.follow(staff, 'motd.php?op=add')[-1][3]
        self.assertGamePage(page, 'Message of the day')
        action, fields = self.form(page, lambda target: target.startswith('motd.php?op=add'))
        fields.update({'subject': MARKER + ' news', 'body': 'Hear ye ' + MARKER})
        hops = self.follow(staff, action, fields)
        self.assertEqual((200, 'motd.php'), (hops[-1][1], hops[-1][0].split('?')[0]))
        listing = hops[-1][3]
        self.assertGamePage(listing, 'Message of the day')
        self.assertIn(MARKER + ' news', listing)
        self.assertIn('Hear ye ' + MARKER, listing)
        self.assertNotRegex(listing, r"rz-control-motd hotmotd")
        item = int(self.query('SELECT motditem FROM motd WHERE motdtitle LIKE ?', ['%' + MARKER + '%'])[0]['motditem'])
        # The player sees it, unread in the header on a game page, read on the MoTD page itself.
        reader, village = self.sign_in(PLAYER)
        self.query("UPDATE accounts SET lastmotd='2000-01-01 00:00:00' WHERE acctid=?", [self.accounts[PLAYER]])
        page = self.follow(reader, 'motd.php')[-1][3]
        self.assertGamePage(page, 'Message of the day')
        self.assertIn(MARKER + ' news', page)
        self.assertNotRegex(page, r"rz-control-motd hotmotd")
        # Deleting asks first, on a page of the game with its way back, and the answer deletes.
        action, fields = self.form(listing, lambda target: target == f'motd.php?op=del&id={item}')
        hops = self.follow(staff, action, fields)
        asked = hops[-1][3]
        self.assertEqual(200, hops[-1][1])
        self.assertGamePage(asked, 'Message of the day')
        self.assertIn('Delete this message?', asked)
        self.assertIn(('badnav.php', 'Return to the Village'), way(asked))
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM motd WHERE motditem=?', [item]))
        action, fields = self.form(asked, lambda target: target == f'motd.php?op=del&id={item}')
        hops = self.follow(staff, action, fields)
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM motd WHERE motditem=?', [item]))
        self.assertGamePage(hops[-1][3], 'Message of the day')

    # TESTS 4: a visitor who is not signed in ------------------------------------------------------------------------

    def test_a_visitor_uses_the_faq_and_petition_for_help_from_the_login_page(self):
        """Signed out, the login page's Petition for Help and MoTD links open the pages in the game's frame, with the way
        back to the login page; the F.A.Q. and its contents read; a petition from a visitor sends with the visitor's token and
        the character name and address they give; mail needs a sign-in. At da1959c these were pop-up windows."""
        visitor = Browser(self.port)
        status, headers, login = visitor.request('home.php')
        self.assertEqual(200, status)
        for kind in ('motd', 'petition'):
            self.assertRegex(login, CONTROL % (kind, kind))
        page = self.follow(visitor, 'petition.php')[-1][3]
        self.assertGamePage(page, 'Petition for Help', signed_in=False)
        self.assertEqual([('index.php', 'Login Page')], way(page))
        self.assertNotIn('rz-statsection', page)
        faq = self.follow(visitor, 'petition.php?op=faq')[-1][3]
        self.assertGamePage(faq, 'Frequently Asked Questions (FAQ)', signed_in=False)
        self.assertEqual([('index.php', 'Login Page')], way(faq))
        for op, heading in (('primer', 'New Player Primer'), ('faq1', 'General Questions'), ('faq2', 'General Questions with Spoilers'),
                            ('faq3', 'Specific and Technical Questions')):
            with self.subTest(faq=op):
                status, headers, body = visitor.request(f'petition.php?op={op}')
                self.assertEqual(200, status)
                self.assertGamePage(body, heading, signed_in=False)
        action, fields = self.form(page, lambda target: target == 'petition.php?op=submit')
        fields.update({'charname': 'A Visitor', 'email': 'visitor@example.org', 'description': MARKER + ' cannot sign in'})
        hops = self.follow(visitor, action, fields)
        self.assertEqual(200, hops[-1][1])
        self.assertIn('Your petition has been sent to the server admin.', hops[-1][3])
        self.assertEqual([('index.php', 'Login Page')], way(hops[-1][3]))
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM petitions WHERE body LIKE ?', ['%' + MARKER + '%']))
        motd = self.follow(visitor, 'motd.php')[-1][3]
        self.assertGamePage(motd, 'Message of the day', signed_in=False)
        self.assertEqual([('index.php', 'Login Page')], way(motd))
        self.assertNotEqual(200, visitor.request('mail.php')[0])
        # The login page link leads back to the sign-in.
        path, status, back = self.press(visitor, faq, 'index.php')
        self.assertEqual(200, status)
        self.assertIn('login.php', back)

    # TESTS 5: staff pages are in the staff frame ----------------------------------------------------------------------

    def test_the_translator_tool_is_a_staff_page_with_its_way_back(self):
        """A translator opens the Translator Tool (from a T link, whatever page they are on) in the game's window in the staff
        frame: the Staff mark, no side navigation, no character panel, and the way back; saving shows that it is saved and
        the way back; the page they left is untouched. Someone who is not a translator is refused. At da1959c the tool was
        a pop-up window of its own frame, closing itself after a save."""
        browser, village = self.sign_in(TRANSLATOR)
        path, status, forest = self.press(browser, village, 'forest.php')
        before = self.state(TRANSLATOR)
        namespace, line = 'village', 'The village square hustles and bustles.'
        tool = f'staff/translatortool.php?u={namespace}&t={line.replace(" ", "+")}'
        hops = self.follow(browser, tool)
        page = hops[-1][3]
        self.assertEqual(200, hops[-1][1])
        self.assertEqual('Translator Tool', shell.title(page))
        self.assertIn('<body class="rz-page rz-staff">', page)
        self.assertNotIn('rz-popup', page)
        self.assertNotIn('<nav class="rz-staffnav"', page)
        self.assertNotIn('rz-statsection', page)
        self.assertIn('rz-staffmark', page)
        forest_way = [('badnav.php', 'Return to the Forest'), ('village.php', 'Return to the Village')]
        self.assertEqual(forest_way, way(page))
        self.assertKept(TRANSLATOR, before)
        action, fields = self.form(page, lambda target: target == 'staff/translatortool.php?op=save')
        fields['trans'] = MARKER + ' translated'
        saved = self.follow(browser, action, fields)[-1][3]
        self.assertEqual('Updated', shell.title(saved))
        self.assertIn('<body class="rz-page rz-staff">', saved)
        self.assertIn('The translation is saved.', saved)
        self.assertNotIn('data-rz-close-window', saved)
        self.assertEqual(forest_way, way(saved))
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM translations WHERE outtext LIKE ?', ['%' + MARKER + '%']))
        listing = self.follow(browser, f'staff/translatortool.php?op=list&u={namespace}')[-1][3]
        self.assertEqual('Translation List', shell.title(listing))
        self.assertIn('<body class="rz-page rz-staff">', listing)
        self.assertIn(MARKER + ' translated', listing)
        self.assertEqual(forest_way, way(listing))
        path, status, back = self.press(browser, listing, 'badnav.php')
        self.assertEqual(200, status)
        self.assertIn('href="forest.php', back)
        self.assertKept(TRANSLATOR, before)
        plain, village = self.sign_in(PLAYER)
        self.assertEqual(403, plain.request(tool)[0])

    def test_the_translator_tool_of_a_player_in_a_fight_returns_to_the_fight_only(self):
        """The Translator Tool, opened in a fight: its only way back is Return to the game, which shows the fight page; the
        tool never offers a way out of the fight."""
        browser, village = self.sign_in(TRANSLATOR)
        acctid = self.accounts[TRANSLATOR]
        kept = f'<html><head><title>{MARKER}</title></head><body><h1>{MARKER} fight</h1></body></html>'
        self.query('UPDATE accounts SET badguy=?, allowednavs=?, restorepage=? WHERE acctid=?',
                   [FIGHT, nav_state('forest.php?op=fight&c=1-123456'), 'forest.php?op=fight', acctid])
        self.query('UPDATE accounts_output SET output=? WHERE acctid=?', [kept, acctid])
        before = self.state(TRANSLATOR)
        page = self.follow(browser, 'staff/translatortool.php?u=village&t=Hello')[-1][3]
        self.assertEqual('Translator Tool', shell.title(page), text(page)[:600])
        self.assertEqual([('badnav.php', 'Return to the game')], way(page))
        self.assertEqual(before, self.state(TRANSLATOR))
        self.assertIn(f'{MARKER} fight', self.follow(browser, 'badnav.php')[-1][3])

    def test_view_last_page_hit_is_a_page_of_the_staff_area(self):
        """The User Editor's View last page hit opens in the staff frame, in the staff member's own window: the account's
        name, the stored page in a sandboxed frame and the way back to the account; the raw stored page is still served as the
        frame's source. At da1959c the link opened the raw document in a pop-up window."""
        staff, village = self.sign_in(EDITOR)
        player = self.accounts[PLAYER]
        kept = f'<html><head><title>{MARKER}</title></head><body><h1>{MARKER} stored</h1></body></html>'
        self.query('UPDATE accounts_output SET output=? WHERE acctid=?', [kept, player])
        path, status, home_page = self.press(staff, village, 'staff/superuser.php')
        path, status, users = self.press(staff, home_page, 'staff/user.php')
        path, status, found = self.submit(staff, users, lambda action: action.startswith('staff/user.php?op=search'), {'q': PLAYER})
        path, status, edit = self.press(staff, found, f'staff/user.php?op=edit&userid={player}')
        self.assertEqual(200, status)
        # The page's key is what normal() gives; the link itself is the address in staff/.
        self.assertIn(f'user.php?op=lastpage&userid={player}', [shell.normal(href) for href, _ in navs(edit)])
        self.assertTrue(any(href.startswith(f'staff/user.php?op=lastpage&userid={player}') for href, _ in navs(edit)))
        self.assertEqual([], windows(edit))
        path, status, page = self.press(staff, edit, f'staff/user.php?op=lastpage&userid={player}')
        self.assertEqual(200, status)
        self.assertEqual('Accounts', shell.title(page))
        self.assertIn('<body class="rz-page rz-staff">', page)
        self.assertIn('<nav class="rz-staffnav"', page)
        self.assertRegex(page, r"<iframe src='staff/user\.php\?op=lasthit&userid=%d' width='100%%' height='600'" % player)
        self.assertIn('Back to the account', [label for _, label in navs(page)])
        path, status, back = self.press(staff, page, f'staff/user.php?op=edit&userid={player}')
        self.assertEqual(200, status)
        raw = self.follow(staff, f'staff/user.php?op=lasthit&userid={player}')[-1]
        self.assertEqual(200, raw[1])
        self.assertIn(f'{MARKER} stored', raw[3])
        self.assertNotIn('<body class="rz-page', raw[3])
        # An account with no stored page says so.
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [player])
        path, status, edit = self.press(staff, page, f'staff/user.php?op=edit&userid={player}')
        path, status, none = self.press(staff, edit, f'staff/user.php?op=lastpage&userid={player}')
        self.assertEqual(200, status)
        self.assertIn('This account has no stored page.', none)
        self.assertNotIn('<iframe', none)

    # TESTS 6: a refusal is framed in the game -----------------------------------------------------------------------

    def test_a_mail_limit_refusal_is_framed_in_the_game_with_its_way_back(self):
        """The mail limit's 429 answers in the game's frame (the mail page's own title, not a pop-up's), with what the player
        wrote kept read-only, the button back to the inbox and Return to the game. At da1959c it was the pop-up's frame."""
        sender, village = self.sign_in(PLAYER)
        keys = ('mail_send_limit', 'mail_send_window')
        saved = {key: self.query('SELECT value FROM settings WHERE setting=?', [key]) for key in keys}
        try:
            for key, value in (('mail_send_limit', '1'), ('mail_send_window', '600')):
                self.query('DELETE FROM settings WHERE setting=?', [key])
                self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [key, value])
            refused = None
            for index in range(3):
                page = self.follow(sender, f'mail.php?op=write&to={OTHER}')[-1][3]
                action, fields = self.form(page, lambda target: target == 'mail.php?op=send')
                fields.update({'subject': MARKER + f' limit {index}', 'body': 'Body ' + MARKER})
                status, headers, body = sender.request(action, fields)
                if status == 429:
                    refused = body
                    break
            self.assertIsNotNone(refused, 'the mail limit never refused a send')
            self.assertEqual('Ye Olde Poste Office', shell.title(refused))
            self.assertIn('<body class="rz-page">', refused)
            self.assertNotIn('rz-popup', refused)
            self.assertIn('Return to the Inbox', text(refused))
            self.assertIn('Body ' + MARKER, refused)
            self.assertEqual([('badnav.php', 'Return to the Village')], way(refused))
        finally:
            for key, rows in saved.items():
                self.query('DELETE FROM settings WHERE setting=?', [key])
                for row in rows:
                    self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [key, row['value']])


if __name__ == '__main__':
    unittest.main()
