"""A player's one-way actions ask on a page from the server; task 20's leftovers (maintenance task 21;
docs/MAINT21-20261204.md).

Jim's brief, DO 2: deleting one's own character (Preferences, while Players may delete their own character is on) and
a clan leader removing a member ask on a page from the server (resurrection_staff_question(), lib/admin_table.php), as
the staff actions do since maintenance task 20, and no page asks in the browser: the browser question
(assets/ui/behaviors.js) is gone. The self-delete question says what is deleted and what is kept, as docs/HOST-GUIDE.md
("What deleting a character removes") states it; the clan question names the member.

TESTS 7, for each: the first press shows the question and changes nothing; Cancel changes nothing and the page offers
the action again; an answer without its CSRF token is refused (403), and one carrying the intent the press spent is
refused (409), neither changing anything; the answer acts; no page on the way asks in the browser, and no script of the
game's asks there. test_staff_questions_http.py's asks() does each step.

DO 3, TESTS 8: the clan page's title shows the short name as text, and "Updating clan names" shows only when a name
changed; the moderation overview lists a full page (clan hall and petition comments are left out of its query, as they
were always left out of its list) and says where the clan hall comments are; Untranslated texts reads the game's
default language for an account that never chose one; Dag's Close question's Cancel goes back to the list it was pressed
on (All, Open or Closed, in its order), and 1.1.2's Close address, without the list, still works and goes back to Open
bounties.

Maintenance task 22 (docs/MAINT22-20261204.md; Jim's brief, DO 8, task 21's "found, not changed" items 1 and 7) adds
two: a founder's Step down as founder asks on a page from the server too (TESTS 4: its question, its Cancel, an answer
without its token refused), and the clan page's body shows the short name in its brackets as the title does. Each fails
at 8750686, where Step down acted on the press and the body said "< short >".

The tests take the player's and the staff member's path: they sign in through the home page's form, press the page's
own links, submit its own forms and follow every redirect by its Location header. They take test_staff_questions_http.py's
fixture: the server runs on a symlinked copy of the tree with its own configuration file, on the installed test database
the shard's install left, with mail going to a capture. Every synthetic row carries MARKER, or belongs to the class's
accounts, and is removed; the settings and modules a test changes are put back as they were. Each test fails at
cc15216, where the two player actions asked in the browser and the leftovers were as task 20 left them.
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
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_questions_http as questions  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MEGA, LEADER, MEMBER, TRANSLATOR = 'PlayerQMega', 'PlayerQLeader', 'PlayerQMember', 'PlayerQTranslator'
MARKER = 'pq21-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
# MARKER in letters and dashes, as a clan's name must be.
LETTERS = MARKER.translate(str.maketrans('0123456789', 'abcdefghij'))
MODULES = ('dag',)
# The settings the tests change, put back as they were.
SETTINGS = ('selfdelete', 'defaultlanguage', 'serverlanguages')


class PlayerQuestionsHttpTests(game_clock.ClockPinned):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, count, setting = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.count, home.StaffHomeHttpTests.setting
    press, submit = players.PlayersAdminHttpTests.press, players.PlayersAdminHttpTests.submit
    pick, asks = questions.StaffQuestionsHttpTests.__dict__['pick'], questions.StaffQuestionsHttpTests.asks

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-player-questions-')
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
        cls.modules, cls.settings = {}, {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            f = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            single = 0
            for value in f.values():
                if value & (value - 1) == 0:
                    single |= value
            # Every staff flag but the translator's, whose T links would stand beside every label.
            every = single & ~(f['SU_DOESNT_GIVE_GROTTO'] | f['SU_ANYONE_CAN_SET'] | f['SU_IS_TRANSLATOR'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: int(row['active']) for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?)', list(MODULES))}
            cls.query('UPDATE modules SET active=1 WHERE modulename IN (?)', list(MODULES))
            cls.settings = {key: [row['value'] for row in cls.query('SELECT value FROM settings WHERE setting=?', [key])] for key in SETTINGS}
            cls.accounts = {}
            for login, flags in ((MEGA, every), (LEADER, 0), (MEMBER, 0), (TRANSLATOR, f['SU_IS_TRANSLATOR'])):
                cls.accounts[login] = cls.make_account(login, flags)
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
                for name, active in cls.modules.items():
                    cls.query('UPDATE modules SET active=? WHERE modulename=?', [active, name])
                for key, values in cls.settings.items():
                    cls.query('DELETE FROM settings WHERE setting=?', [key])
                    for value in values:
                        cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [key, value])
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
        """Removes every synthetic row the class made that is not one of its accounts, and puts its accounts and the
        settings back."""
        like = '%' + MARKER + '%'
        for table, column in (('commentary', 'comment'), ('moderatedcomments', 'comment'), ('untranslated', 'namespace'), ('clans', 'clanname'),
                              ('news', 'newstext')):
            cls.query(f'DELETE FROM {table} WHERE {column} LIKE ?', [like])
        cls.query('DELETE FROM clans WHERE clanname LIKE ?', ['%' + LETTERS + '%'])
        ids = [int(row['acctid']) for row in cls.query('SELECT acctid FROM accounts WHERE login LIKE ?', [MARKER + '%'])]
        mine = [cls.accounts.get(login, 0) for login in (MEGA, LEADER, MEMBER, TRANSLATOR)]
        for acctid in ids + mine:
            cls.query('DELETE FROM bounty WHERE target=? OR setter=?', [acctid, acctid])
            cls.query('DELETE FROM mail WHERE msgto=?', [acctid])
        cls.query("UPDATE accounts SET clanid=0,clanrank=0,clanjoindate=NULL,prefs='a:0:{}' WHERE acctid IN (?,?,?,?)", mine)
        for acctid in ids:
            cls.remove_account(acctid)
        for key, values in cls.settings.items():
            cls.query('DELETE FROM settings WHERE setting=?', [key])
            for value in values:
                cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [key, value])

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

    def staff_page(self, chain, login=MEGA):
        """Signs a staff member in, presses Staff home, then each link of `chain` in turn: (browser, page)."""
        return questions.StaffQuestionsHttpTests.staff_page(self, chain, login)

    def clan(self, name, short):
        """A clan named `name` (MARKER in it), LEADER its founder and MEMBER a member: its id."""
        self.query("INSERT INTO clans (clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (?,?,'','A hall.',0,0,'')", [name, short])
        clan = int(self.query('SELECT clanid FROM clans WHERE clanname=?', [name])[0]['clanid'])
        self.query('UPDATE accounts SET clanid=?,clanrank=31,clanjoindate=NOW() WHERE acctid=?', [clan, self.accounts[LEADER]])
        self.query('UPDATE accounts SET clanid=?,clanrank=10,clanjoindate=NOW() WHERE acctid=?', [clan, self.accounts[MEMBER]])
        return clan

    # TESTS 7: a player's one-way actions ask on a page from the server ----------------------------------------------

    def test_deleting_your_own_character_asks_on_a_page_from_the_server(self):
        """Preferences' Delete Character, with Players may delete their own character on: the press asks "Delete your
        character?" on a page from the server, naming the character and saying what is deleted, what is kept without the
        player and what is kept as it is (docs/HOST-GUIDE.md, "What deleting a character removes"); Cancel goes back to
        Preferences; the answer deletes the account and signs the player out. No script of the game asks in the browser.
        At cc15216 the button asked in the browser (data-rz-confirm) and the press deleted at once."""
        for name in ('behaviors.js', 'showform.js'):
            code = (ROOT / 'assets' / 'ui' / name).read_text().split('*/', 1)[1]
            self.assertNotIn('data-rz-confirm', code, name)
            self.assertNotIn('confirm(', code, name)
        self.setting('selfdelete', '1')
        login = f'{MARKER}-self'
        self.accounts[login] = acctid = self.make_account(login, 0)
        try:
            self.query('UPDATE accounts SET level=3,dragonkills=2 WHERE acctid=?', [acctid])
            browser, village = self.sign_in(login)
            path, status, page = self.press(browser, village, 'prefs.php')
            self.assertEqual(200, status)
            exists = lambda: self.count('SELECT COUNT(*) AS n FROM accounts WHERE acctid=?', [acctid])
            before, page = self.asks(browser, page, f'prefs.php?op=suicide&userid={acctid}', 'Delete your character?', exists,
                                     thing=f'Farmboy {login}, level 3, 2 dragon kills', lines=[
                'Deleted: your account and what exists only about you: your saved page, comments, mail sent and received, news lines, module '
                'preferences, account mail links, debug log lines, poll votes, your petitions with the staff\'s discussion of them, and your '
                'account mail log rows older than a day.',
                'Kept without you: what other players and staff rely on. A comment kept for the moderation history shows "Deleted character" as '
                'its author. Debug log lines about another account, petitions you closed, clan and Message of the day texts you wrote and game '
                'log lines stay, with your account taken out.',
                'Kept as they are: bans, and the Daily News line that records the deletion and names you.',
                'This cannot be undone: you are signed out, and the character cannot be brought back.'])
            self.assertEqual((1, 0), (before, exists()))
            self.assertRegex(page, r"name=['\"]password['\"]", 'the answer signs the player out, back to the home page')
            self.assertEqual(1, self.count("SELECT COUNT(*) AS n FROM news WHERE newstext LIKE '%quietly passed from this world%' AND arguments LIKE ?",
                                           ['%' + login + '%']))
        finally:
            self.query("DELETE FROM news WHERE newstext LIKE '%quietly passed from this world%' AND arguments LIKE ?", ['%' + login + '%'])
            del self.accounts[login]

    def test_removing_a_member_from_your_clan_asks_on_a_page_from_the_server(self):
        """The clan leader's Remove From Clan, on View Membership: the press asks "Remove this member from your clan?" on
        a page from the server, naming the member; Cancel goes back to the membership list; the answer removes the member,
        who keeps their account. Promote and Demote can be set back and ask nothing. At cc15216 Remove asked in the
        browser."""
        clan = self.clan(f'Hearth Keepers {MARKER}', 'PQH')
        member = self.accounts[MEMBER]
        browser, village = self.sign_in(LEADER)
        path, status, page = self.press(browser, village, 'clan.php')
        path, status, page = self.press(browser, page, 'clan.php?op=membership')
        self.assertEqual(200, status)
        state = lambda: tuple(self.query('SELECT clanid,clanrank FROM accounts WHERE acctid=?', [member])[0].values())
        before, page = self.asks(browser, page, f'clan.php?op=membership&member={member}', 'Remove this member from your clan?', state,
                                 extra=[('clanaction', 'remove')], thing=f'Farmboy {MEMBER}', lines=[
            'They leave the clan at once and lose their rank. Their unread application notices to the officers are deleted.',
            'This cannot be undone: to come back they must apply again, and an officer must accept them.'])
        self.assertEqual((str(clan), '10'), tuple(str(v) for v in before))
        self.assertEqual(('0', '0'), tuple(str(v) for v in state()))
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM accounts WHERE acctid=?', [member]))
        # Promote can be set back (Demote), so it acts on the press.
        self.query('UPDATE accounts SET clanid=?,clanrank=10 WHERE acctid=?', [clan, member])
        path, status, page = self.press(browser, page, 'clan.php')
        path, status, page = self.press(browser, page, 'clan.php?op=membership')
        target, sent = self.pick(page, f'clan.php?op=membership&member={member}')
        hops = self.follow(browser, target, list(sent.items()) + [('clanaction', 'promote')])
        self.assertEqual(200, hops[-1][1])
        self.assertIsNone(questions.QUESTION.search(hops[-1][3]))
        self.assertEqual('20', str(state()[1]))

    def test_stepping_down_as_founder_asks_on_a_page_from_the_server(self):
        """Maintenance task 22: the founder's Step down as founder, on View Membership, asks "Step down as founder?" on a
        page from the server, naming the founder and the rank it leaves them; a clan's only founder is told it cannot be
        undone (only a founder can make a member founder). Cancel goes back to the membership list; an answer without its
        CSRF token is refused (403), and one carrying the intent the press spent (409); the answer makes them Leader. With
        a second founder, the question says that founder can make them founder again. At 8750686 the press acted at once."""
        clan = self.clan(f'Hearth Keepers {MARKER}', 'PQS')
        leader, member = self.accounts[LEADER], self.accounts[MEMBER]
        browser, village = self.sign_in(LEADER)
        path, status, page = self.press(browser, village, 'clan.php')
        path, status, page = self.press(browser, page, 'clan.php?op=membership')
        self.assertEqual(200, status)
        rank = lambda: str(self.query('SELECT clanrank FROM accounts WHERE acctid=?', [leader])[0]['clanrank'])
        before, page = self.asks(browser, page, f'clan.php?op=membership&member={leader}', 'Step down as founder?', rank,
                                 extra=[('clanaction', 'stepdown')], thing=f'Farmboy {LEADER}', lines=[
            'Your rank becomes Leader. You stay in the clan.',
            "This cannot be undone: only a founder can make a member founder, and you are this clan's only founder."])
        self.assertEqual(('31', '30'), (before, rank()))
        self.assertEqual(clan, int(self.query('SELECT clanid FROM accounts WHERE acctid=?', [leader])[0]['clanid']))
        # Two founders: the question says the other one can make them founder again; Cancel leaves both founders.
        self.query('UPDATE accounts SET clanrank=31 WHERE acctid IN (?,?)', [leader, member])
        path, status, page = self.press(browser, page, 'clan.php')
        path, status, page = self.press(browser, page, 'clan.php?op=membership')
        target, sent = self.pick(page, f'clan.php?op=membership&member={leader}')
        hops = self.follow(browser, target, list(sent.items()) + [('clanaction', 'stepdown')])
        asked = questions.QUESTION.search(hops[-1][3])
        self.assertIsNotNone(asked, text(hops[-1][3])[:600])
        self.assertEqual(['Your rank becomes Leader. You stay in the clan.',
                          'Only a founder can make a member founder: another founder of this clan can make you founder again.'],
                         [html.unescape(line) for line in re.findall(r'<p>([^<]*)</p>', asked['lines'])])
        self.assertEqual(200, self.follow(browser, html.unescape(asked['cancel']))[-1][1])
        self.assertEqual('31', rank())

    # TESTS 8: task 20's leftovers -----------------------------------------------------------------------------------

    def test_the_clan_page_body_shows_the_short_name_in_its_brackets(self):
        """Maintenance task 22: a clan's page says "This is the current clan membership of <name> <<short>>:", the short
        name in its brackets as the title shows it since task 21. At 8750686 the body said "< short >"."""
        name = f'Hearth Keepers {MARKER}'
        clan = self.clan(name, 'PQB')
        browser, page = self.staff_page(['village.php', 'clan.php', 'clan.php?op=list', f'clan.php?detail={clan}'])
        self.assertIn(f'This is the current clan membership of {name} <PQB>:', text(page))
        self.assertNotIn('< PQB >', text(page))

    def test_the_clan_page_title_shows_the_short_name_and_says_updating_only_on_a_change(self):
        """The clan page's title is "Clan Membership for <name> <<short>>", the brackets as text (escaped once in the
        page); the moderator's Save with the names as they are says nothing about updating them; a changed name says
        "Updating clan names" and is saved. At cc15216 the title showed "&lt;" and every Save said "Updating clan names"."""
        name = f'Hearth Keepers {MARKER}'
        clan = self.clan(name, 'PQT')
        browser, page = self.staff_page(['village.php', 'clan.php', 'clan.php?op=list', f'clan.php?detail={clan}'])
        self.assertEqual(f'Clan Membership for {name} <PQT>', shell.title(page))
        self.assertIn(f'<title>Clan Membership for {name} &lt;PQT&gt;</title>', page)
        self.assertNotIn('&amp;lt;', page)
        path, status, page = self.submit(browser, page, lambda a: a == f'clan.php?detail={clan}')
        self.assertEqual(200, status)
        self.assertNotIn('Updating clan names', text(page))
        self.assertEqual(f'Clan Membership for {name} <PQT>', shell.title(page))
        renamed = f'Hearth Wardens {LETTERS}'
        path, status, page = self.submit(browser, page, lambda a: a == f'clan.php?detail={clan}', {'clanname': renamed})
        self.assertEqual(200, status)
        self.assertIn('Updating clan names', text(page))
        self.assertEqual(renamed, self.query('SELECT clanname FROM clans WHERE clanid=?', [clan])[0]['clanname'])
        self.assertEqual(f'Clan Membership for {renamed} <PQT>', shell.title(page))

    def test_the_moderation_overview_lists_a_full_page_and_says_where_clan_comments_are(self):
        """The moderation overview's page is its full 25 comments when the newest comments are in a clan hall: the clan
        halls' (and petitions') comments are left out of its query, as they were always left out of its list; a line
        says where they are. At cc15216 the 10 clan hall comments took 10 of the 25 places and were then hidden, so the
        page listed 15."""
        clan = self.clan(f'Hearth Keepers {MARKER}', 'PQM')
        author = self.accounts[MEGA]
        for n in range(30):
            self.query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('village',?,?,NOW())", [author, f'Village {n} {MARKER}'])
        for n in range(10):
            self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,NOW())', [f'clan-{clan}', author, f'Hall {n} {MARKER}'])
        village = {r['commentid'] for r in self.query('SELECT commentid FROM commentary WHERE comment LIKE ?', ['Village % ' + MARKER])}
        newest = sorted(village, key=int, reverse=True)[:25]
        browser, page = self.staff_page(['moderate.php'])
        listed = re.findall(r"name='comment\[([0-9]+)\]'", page)
        self.assertEqual(sorted(newest), sorted(listed))
        self.assertNotIn('Hall 0 ' + MARKER, text(page))
        self.assertIn("Clan hall comments are not in this list: each clan hall has its own page (Clan Halls, in this page's navigation, for staff "
                      "who moderate them). Petition comments are on each petition.", text(page))
        path, status, hall = self.press(browser, page, f'moderate.php?area=clan-{clan}')
        self.assertEqual(200, status)
        self.assertEqual(10, len(re.findall(r"name='comment\[([0-9]+)\]'", hall)))

    def test_untranslated_texts_reads_the_default_language_for_an_account_without_one(self):
        """A translator who never chose a language plays in the game's default (Default language, defaultlanguage), and
        the texts the game collects wait under that code: with the default French, Untranslated texts lists the text
        waiting in French. At cc15216 the page looked up no language at all and said nothing waits."""
        self.assertEqual(0, self.count("SELECT COUNT(*) AS n FROM untranslated WHERE language IN ('','fr')"),
                         'the untranslated texts this test reads are in no other test')
        self.setting('serverlanguages', 'en,English,fr,Français')
        self.setting('defaultlanguage', 'fr')
        self.query("INSERT INTO untranslated (intext,language,namespace) VALUES ('A text waiting in French','fr',?)", [MARKER])
        browser, page = self.staff_page(['untranslated.php'], TRANSLATOR)
        self.assertIn('Target Language: Français', text(page))
        self.assertIn('A text waiting in French', text(page))
        self.assertNotIn('Nothing waits for translation', text(page))

    def test_dags_close_question_goes_back_to_its_list_and_the_old_address_still_works(self):
        """Dag's Close, pressed on All bounties sorted by amount, ascending: its address carries that list, so the
        question's Cancel goes back to All bounties in that order. A search's list has no such list: its Close has 1.1.2's
        address, which still asks, and its Cancel goes to Open bounties. At cc15216 every Cancel went to Open bounties."""
        target = self.make_account(f'{MARKER}-tgt', 0)
        self.query("INSERT INTO bounty (amount,target,setter,setdate,status,winner,windate) VALUES (250,?,0,NOW(),0,0,NULL)", [target])
        bounty = int(self.query('SELECT bountyid FROM bounty WHERE target=?', [target])[0]['bountyid'])
        base = 'runmodule.php?module=dag&manage=true'
        browser, page = self.staff_page([f'{base}&admin=true', f'{base}&op=viewbounties&type=1&sort=1&dir=1&admin=true',
                                         f'{base}&op=viewbounties&type=1&sort=2&dir=1&admin=true', f'{base}&op=viewbounties&type=1&sort=2&dir=2&admin=true'])
        close = f'{base}&op=closebounty&id={bounty}&admin=true'
        open_ = lambda: str(self.query('SELECT status FROM bounty WHERE bountyid=?', [bounty])[0]['status'])
        for at, back in (('&type=1&sort=2&dir=2', f'{base}&op=viewbounties&type=1&sort=2&dir=2&admin=true'), ('', None)):
            with self.subTest(list=at or 'search'):
                if not at:
                    path, status, page = self.submit(browser, page, lambda a: a == f'{base}&op=viewbounties&type=search&admin=true',
                                                     {'target': f'Farmboy {MARKER}-tgt'})
                    self.assertEqual(200, status)
                    back = f'{base}&op=viewbounties&type=2&sort=1&dir=1&admin=true'
                target_at, sent = self.pick(page, close + at)
                hops = self.follow(browser, target_at, list(sent.items()))
                asked = questions.QUESTION.search(hops[-1][3])
                self.assertIsNotNone(asked, text(hops[-1][3])[:600])
                self.assertEqual('Close this bounty with no winner?', html.unescape(asked['question']))
                self.assertEqual(close + at, html.unescape(asked['action']))
                self.assertEqual(back, html.unescape(asked['cancel']))
                self.assertEqual('0', open_())
                hops = self.follow(browser, html.unescape(asked['cancel']))
                self.assertEqual(200, hops[-1][1])
                page = hops[-1][3]
                self.assertEqual('0', open_())
                view = questions.StaffQuestionsHttpTests.chips(self, page, 'Bounty lists')
                self.assertEqual([back], [chip[1] for chip in view if chip[2]])
                self.pick(page, close + (at or '&type=2&sort=1&dir=1'))
        # The old address's answer closes the bounty: the search again, its Close, the answer.
        path, status, page = self.submit(browser, page, lambda a: a == f'{base}&op=viewbounties&type=search&admin=true', {'target': f'Farmboy {MARKER}-tgt'})
        target_at, sent = self.pick(page, close)
        body = self.follow(browser, target_at, list(sent.items()))[-1][3]
        asked = questions.QUESTION.search(body)
        answer_at, answer = self.pick(body, html.unescape(asked['action']), lambda f: f.get('confirmed') == '1')
        self.assertEqual(close, answer_at)
        self.assertEqual(200, self.follow(browser, answer_at, list(answer.items()))[-1][1])
        self.assertEqual('1', open_())


if __name__ == '__main__':
    unittest.main()
