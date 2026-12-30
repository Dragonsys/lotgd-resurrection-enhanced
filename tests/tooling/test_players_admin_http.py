"""Players over HTTP: accounts, bans, petitions and moderation (Maintenance task 15; docs/MAINT15-20261203.md).

Direction B's fourth and fifth steps (docs/MAINT8A-20261201.md): each staff list is a table with header cells, a caption and
one Actions column of named buttons and links; the account list opens on every account, most recently on first, and a
search pages through every match; the flag editor offers only the flags something checks, each named by what it opens,
and a save never changes a flag it does not offer; the bans list opens on every ban in force by sign-in's rule, its spans
one filter, its Affects column the matched accounts by name; a ban needs a reason; every petition status can be set from
the list by name, and a petition's fields show as labelled, escaped values; the moderation Ban link carries the comment as
plain text; the quick ban gives Jim's reason; the moderation overview pages, its post form after the comments; Bios say
when a list is empty.

These tests take the staff member's path: they sign in through the home page's form, press the village's Staff home link
and the page's own links, submit the page's own forms, and follow every redirect by its Location header. Each fails at
affade2.

They borrow test_staff_home_http.py's fixture and path helpers (taken from its class by name, so that none of its tests
runs twice): the server runs on a symlinked copy of the tree with its own configuration file, on the installed test
database the shard's install left, with mail going to a capture. The synthetic rows carry the class's marker, or belong
to the class's accounts, and are removed.

The pages at 390 wide are checked in a browser locally (the evidence doc); CI runs no browser.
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
from loopback_server import start_php_server, link_game_tree  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MEGA, EDITOR, PLAYER = 'PlayersMega', 'PlayersEditor', 'PlayersPlayer'
MARKER = 'pl15-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
QUICK_BAN = "Banned for 3 days for comments that broke the game's rules."

# The flags the editor offers, each with its label (docs/MAINT15-20261203.md, the flag table); * marks the flags that
# keep an account out of the Hall of Fame.
OFFERED = {
    1: 'Megauser: may set and clear every flag here and always has Accounts; runs the web upgrade; sees the update notice and fight scripts *',
    64: 'Accounts and bans and titles; the ban from moderation; the bounty and drink editors *',
    8: 'Petitions',
    16: 'Moderation and bios and nasty words; delete any comment',
    16384: "Moderate the clan halls' comments",
    131072: 'Moderation audit: see and restore deleted comments',
    32: 'Contributor points *',
    4096: 'Message of the day',
    67108864: 'Post comments and send mail as the game master',
    4: 'Creatures and masters and taunts',
    524288: "Creatures' fight scripts (the A.I. field in the creature editor) *",
    512: 'Weapons and armor',
    2: 'Mounts and companions',
    128: 'Settings and web maintenance and account mail; game log and stats and referring sites *',
    65536: 'Modules',
    262144: 'Translation tool and untranslated texts (T links while turned on)',
    8388608: 'Staff home and Staff chat for an account with no other staff flag',
    256: 'A New Day link on the game pages *',
    2048: 'Developer tools in play: force an event; abort a fight; god mode and restart in the dragon fight *',
    8192: 'Debug output at the foot of every page',
    16777216: 'No staff warning for players who write to this account',
    2097152: 'The account never expires',
}
# The evidence doc's "not offered" list: SU_EDIT_PAYLOG, SU_EDIT_RIDDLES, SU_VIEW_SOURCE, SU_EDIT_ITEMS, SU_SHOW_PHPNOTICE.
NOT_OFFERED = {1024: 'Edit Payment Log', 32768: 'Edit Riddles', 1048576: 'View PHP Source', 4194304: 'Edit Items',
               33554432: 'See PHP Notices in debug output'}
STATUSES = ['Top level', 'Escalated', 'Unhandled', 'In progress', 'Bug or suggestion', 'Awaiting points', 'Informational', 'Closed']
STATUS_NUMBER = dict(zip(STATUSES, (5, 4, 0, 1, 6, 7, 3, 2)))
SPANS = ['1 week', '2 weeks', '3 weeks', '4 weeks', '2 months', '3 months', '4 months', '5 months', '6 months', '1 year', '2 years', '4 years']

TABLE = re.compile(r"<table class='rz-admin-table(?P<cls>[^']*)'><caption>(?P<caption>.*?)</caption><thead><tr class='trhead'>(?P<head>.*?)</tr></thead>"
                   r"(?P<body>.*?)</table>", re.S)
HEAD = re.compile(r"<th scope='col'>(?:<a href=\"(?P<href>[^\"]*)\">)?(?P<label>[^<]*)(?:</a>)?</th>")
ROW = re.compile(r"<tr class='(?P<cls>trlight|trdark|rz-admin-group)[^']*'>(?P<inner>.*?)</tr>", re.S)
CELL = re.compile(r'<td data-label="(?P<label>[^"]*)"[^>]*>(?P<inner>.*?)</td>', re.S)


def tables(body):
    """The page's staff lists: [{'caption', 'heads': [(label, href)], 'rows': [{label: inner html}], 'groups': [name per
    row]}]."""
    found = []
    for t in TABLE.finditer(body):
        rows, groups, group = [], [], None
        for row in ROW.finditer(t['body']):
            if row['cls'] == 'rz-admin-group':
                group = text(row['inner']).strip()
                continue
            cells = {html.unescape(c['label']): c['inner'] for c in CELL.finditer(row['inner'])}
            if cells:
                rows.append(cells)
                groups.append(group)
        found.append({'caption': html.unescape(t['caption']), 'heads': [(html.unescape(h['label']), html.unescape(h['href'] or ''))
                                                                         for h in HEAD.finditer(t['head'])], 'rows': rows, 'groups': groups})
    return found


def one_table(test, body):
    found = tables(body)
    test.assertEqual(1, len(found), [t['caption'] for t in found])
    return found[0]


def content(body):
    """The page's content card."""
    start = body.index('<div class="rz-card rz-content">')
    return body[start:body.index('</main>', start)]


def cell_text(inner):
    return text(inner).strip()


class PlayersAdminHttpTests(game_clock.ClockPinned):
    # The staff home tests' helpers, borrowed by name: no module-level name holds their class, so its tests are not
    # collected here.
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, server_time, count = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.server_time, home.StaffHomeHttpTests.count

    def press(self, browser, body, address):
        """Presses the page's link to `address` (as shell.page_address() gives it, with the staff folder), its href in double or single quotes (the
        staff lists print 1.1.2's single-quoted links): the final page's (path, status, body)."""
        hrefs = [html.unescape(h) for _, h in re.findall(r'<a [^>]*href=(["\'])(.*?)\1', body)]
        href = next((h for h in hrefs if shell.page_address(h) == address), None)
        self.assertIsNotNone(href, f'no link to {address} on the page: ' + ', '.join(sorted({shell.page_address(h) for h in hrefs}))[:1500])
        hops = self.follow(browser, href.split('#')[0])
        return hops[-1][0], hops[-1][1], hops[-1][3]

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-players-')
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
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = f = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            single = 0
            for value in f.values():
                if value & (value - 1) == 0:
                    single |= value
            # Every staff flag but the translator's, whose T links would stand beside every label.
            every = single & ~(f['SU_DOESNT_GIVE_GROTTO'] | f['SU_ANYONE_CAN_SET'] | f['SU_IS_TRANSLATOR'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts = {}
            for login, flags in ((MEGA, every), (EDITOR, f['SU_EDIT_USERS']), (PLAYER, 0)):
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
    def remove_account(cls, acctid):
        uniqueid = cls.query('SELECT uniqueid FROM accounts WHERE acctid=?', [acctid])
        if uniqueid and uniqueid[0]['uniqueid']:
            cls.query('DELETE FROM bans WHERE uniqueid=?', [uniqueid[0]['uniqueid']])
        cls.query('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid])
        for table, column in (('commentary', 'author'), ('moderatedcomments', 'moderator'), ('petitions', 'author'), ('accounts_output', 'acctid'), ('accounts', 'acctid')):
            cls.query(f'DELETE FROM {table} WHERE {column}=?', [acctid])

    @classmethod
    def remove_rows(cls):
        """Removes every synthetic row the class made that is not an account's: they all carry MARKER."""
        like = '%' + MARKER + '%'
        cls.query('DELETE FROM petitions WHERE body LIKE ?', [like])
        cls.query('DELETE FROM bans WHERE banreason LIKE ? OR ipfilter LIKE ?', [like, '198.18.%'])
        cls.query('DELETE FROM commentary WHERE comment LIKE ?', [like])
        cls.query('DELETE FROM moderatedcomments WHERE comment LIKE ?', [like])
        for row in cls.query('SELECT acctid FROM accounts WHERE login LIKE ?', [MARKER + '%']):
            cls.remove_account(int(row['acctid']))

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

    # Fixtures -------------------------------------------------------------------------------------------------------

    def synthetic_accounts(self, count, prefix=None, lastip='198.18.15.1'):
        """`count` players, logins MARKER-000 up, in one statement: their acctids in login order."""
        prefix = prefix or MARKER
        rows, values = [], []
        for n in range(count):
            login = f'{prefix}-{n:03d}'
            rows.append("(?,?,?,0,?,?,0,'',?,?,'2026-12-01 00:00:00','village.php','','a:0:{}','a:0:{}','','a:0:{}','a:0:{}','a:0:{}','',NOW(),NOW(),NOW())")
            values += [login, 'Farmboy ' + login, self.hash, login + '@example.org', login + '@example.org', lastip, hashlib.md5(login.encode()).hexdigest()]
        self.query('INSERT INTO accounts (login,name,password,superuser,emailaddress,emailverified,locked,emailvalidation,lastip,uniqueid,regdate,'
                   'restorepage,badguy,companions,allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig,laston,lasthit,lastmotd) VALUES '
                   + ','.join(rows), values)
        return [int(row['acctid']) for row in self.query('SELECT acctid FROM accounts WHERE login LIKE ? ORDER BY login', [prefix + '-%'])]

    def staff_page(self, login, address):
        """Signs a staff member in, presses Staff home, then the shell's entry for `address`: (browser, page)."""
        browser, village = self.sign_in(login)
        path, status, staff = self.press(browser, village, 'staff/superuser.php')
        self.assertEqual(200, status)
        path, status, page = self.press(browser, staff, address)
        self.assertEqual(200, status, text(page)[:300])
        return browser, page

    def submit(self, browser, page, match, changes=None, drop=(), extra=()):
        """Submits the page's one form whose action `match` accepts, with `changes` made to its fields, `drop` left out and
        `extra` (name, value) pairs added (a pressed button): the final hop's (path, status, body)."""
        action, fields = self.form(page, match)
        fields.update(changes or {})
        for name in drop:
            fields.pop(name, None)
        data = list(fields.items()) + list(extra)
        hops = self.follow(browser, action, data)
        return hops[-1][0], hops[-1][1], hops[-1][3]

    def bans(self):
        """Bans by IP, each carrying MARKER: {name: ipfilter}. Permanent; ending in 3, 20, 75, 400 and 1000 days; ending
        earlier today (its end date is today, so it holds until midnight); ended yesterday."""
        today = self.php_eval("echo date('Y-m-d 00:00:00');")
        made = {}
        for name, ip, ends in (('permanent', '198.18.16.1', None), ('3 days', '198.18.16.2', 3), ('20 days', '198.18.16.3', 20),
                               ('75 days', '198.18.16.4', 75), ('400 days', '198.18.16.5', 400), ('1000 days', '198.18.16.6', 1000),
                               ('earlier today', '198.18.16.7', 'today'), ('yesterday', '198.18.16.8', -1)):
            expire = None if ends is None else today if ends == 'today' else self.server_time(ends * 86400)
            self.query("INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner,lasthit) VALUES (?,'',?,?,'PlayersMega',NOW())",
                       [ip, expire, f'{MARKER} {name}'])
            made[name] = ip
        return made

    def in_force(self, span=None):
        """The bans in force, by sign-in's rule (lib/checkban.php: banexpire IS NULL OR banexpire >= today's date), in the
        list's order; with a span, only those ending within it: ['IP starting x' or 'Browser ID y', ...]."""
        today, until = json.loads(self.php_eval("echo json_encode([date('Y-m-d'), date('Y-m-d H:i:s', strtotime('+" + (span or '1 day') + "'))]);"))
        sql = 'SELECT ipfilter,uniqueid FROM bans WHERE (banexpire IS NULL OR banexpire>=?)'
        parameters = [today]
        if span:
            sql += ' AND banexpire IS NOT NULL AND banexpire<=?'
            parameters.append(until)
        rows = self.query(sql + ' ORDER BY banexpire IS NULL, banexpire, ipfilter, uniqueid', parameters)
        return ['\n'.join(([f"IP starting {r['ipfilter']}"] if r['ipfilter'] else []) + ([f"Browser ID {r['uniqueid']}"] if r['uniqueid'] else [])) for r in rows]

    @staticmethod
    def banned(table):
        return [re.sub(r'\s*\n\s*', '\n', text(re.sub(r'<br\s*/?>', '\n', row['Banned'])).strip()) for row in table['rows']]

    def petition(self, status=0, body=None, age=400 * 86400):
        """A petition by PLAYER, MARKER in its body, older than the other petitions so it heads its status's group: its id."""
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,?,?,?,'','192.0.2.14',?)",
                   [self.accounts[PLAYER], self.server_time(-age), status, body or f'[description] {MARKER} petition', MARKER[:32]])
        return int(self.query('SELECT MAX(petitionid) AS n FROM petitions WHERE body LIKE ?', ['%' + MARKER + '%'])[0]['n'])

    def petition_row(self, page, pid):
        rows = [(row, group) for row, group in zip(*(lambda t: (t['rows'], t['groups']))(one_table(self, page))) if cell_text(row['Number']) == str(pid)]
        self.assertEqual(1, len(rows), f'petition {pid} on the list')
        return rows[0]

    # TESTS 1: Accounts ----------------------------------------------------------------------------------------------

    def test_the_account_list_opens_on_every_account_most_recently_on_first(self):
        """TESTS 1: Accounts opens on a page of every account, most recently on first (1.1.2's empty search showed one
        arbitrary account): five accounts last on in the coming hours head it in that order, the rest follow by last on,
        and the line over it counts every account."""
        ids = self.synthetic_accounts(5)
        for n, acctid in enumerate(ids):
            self.query('UPDATE accounts SET laston=DATE_ADD(NOW(), INTERVAL ? HOUR) WHERE acctid=?', [n + 1, acctid])
        browser, page = self.staff_page(MEGA, 'staff/user.php')
        table = one_table(self, page)
        self.assertEqual('Accounts', table['caption'])
        self.assertEqual(['Account ID', 'Login', 'Name', 'Level', 'Last on', 'Page hits', 'Last IP', 'Browser ID', 'Email', 'Actions'],
                         [label for label, _ in table['heads']])
        total = self.count('SELECT COUNT(*) AS n FROM accounts')
        shown = [int(cell_text(row['Account ID'])) for row in table['rows']]
        self.assertEqual(min(50, total), len(shown))
        self.assertEqual(list(reversed(ids)), shown[:5])
        stamps = {int(r['acctid']): r['laston'] for r in self.query('SELECT acctid,laston FROM accounts WHERE acctid IN (' + ','.join('?' * len(shown)) + ')', shown)}
        others = [stamps[a] for a in shown[5:] if a != self.accounts[MEGA]]
        self.assertEqual(sorted(others, reverse=True), others)
        self.assertIn(f'{total} accounts, most recently on first. Showing 1 to {len(shown)}.', text(page))
        # Each row's actions, named, in one Actions column.
        for row, acctid in zip(table['rows'], shown):
            self.assertEqual(['Edit', 'Ban', 'Debug log', 'Delete'], re.findall(r'>([^<>]+)</(?:a|button)>', row['Actions']))

    def test_a_search_pages_through_every_match(self):
        """TESTS 1: a search with more than 100 matches (1.1.2 and affade2 answered "Too many results") pages through every
        one, 50 a page, by the list's Next link; the line over it counts the matches."""
        ids = self.synthetic_accounts(120)
        browser, page = self.staff_page(MEGA, 'staff/user.php')
        path, status, page = self.submit(browser, page, lambda action: action.startswith('staff/user.php?op=search'), {'q': MARKER})
        self.assertEqual(200, status)
        seen, pages = [], 0
        while True:
            pages += 1
            table = one_table(self, page)
            seen += [int(cell_text(row['Account ID'])) for row in table['rows']]
            self.assertIn(f'120 accounts match "{MARKER}". Showing {(pages - 1) * 50 + 1} to {len(seen)}.', text(page))
            following = re.search(r'<a class=\'button\' href="([^"]*)">Next</a>', page)
            if not following:
                break
            self.assertLess(pages, 5)
            path, status, page = self.press(browser, page, shell.page_address(following.group(1)))
            self.assertEqual(200, status)
        self.assertEqual(3, pages)
        self.assertEqual(sorted(ids), sorted(seen))
        self.assertEqual(len(seen), len(set(seen)))

    def test_sort_links_keep_the_search_and_the_page(self):
        """TESTS 1: on a search's second page, each column's sort link keeps the search and the page; pressed, Login sorts
        the matches by login and shows their second page, and the page links keep the sort and the search."""
        self.synthetic_accounts(120)
        logins = [r['login'] for r in self.query('SELECT login FROM accounts WHERE login LIKE ? ORDER BY login, acctid', [MARKER + '-%'])]
        browser, page = self.staff_page(MEGA, 'staff/user.php')
        path, status, page = self.submit(browser, page, lambda action: action.startswith('staff/user.php?op=search'), {'q': MARKER})
        second = f'staff/user.php?q={MARKER}&page=2'
        path, status, page = self.press(browser, page, second)
        heads = one_table(self, page)['heads']
        sorts = {'Account ID': 'acctid', 'Login': 'login', 'Name': 'name', 'Level': 'level', 'Last on': 'laston', 'Page hits': 'gentimecount',
                 'Last IP': 'lastip', 'Browser ID': 'uniqueid', 'Email': 'emailaddress'}
        self.assertEqual({label: f'staff/user.php?sort={column}&q={MARKER}&page=2' for label, column in sorts.items()},
                         {label: href for label, href in heads if href})
        path, status, page = self.press(browser, page, f'staff/user.php?sort=login&q={MARKER}&page=2')
        self.assertEqual(200, status)
        self.assertEqual(logins[50:100], [cell_text(row['Login']) for row in one_table(self, page)['rows']])
        pager = {html.unescape(h) for h in re.findall(r'<nav class=\'rz-pager rz-admin-pager\'[^>]*>(.*?)</nav>', page, re.S)[0:1] for h in re.findall(r'href="([^"]*)"', h)}
        self.assertEqual({f'staff/user.php?sort=login&q={MARKER}', f'staff/user.php?sort=login&q={MARKER}&page=2', f'staff/user.php?sort=login&q={MARKER}&page=3'},
                         {shell.page_address(h) for h in pager})

    # TESTS 2: the flag editor ---------------------------------------------------------------------------------------

    def edit_page(self, login, acctid):
        """The edit page of `acctid`, reached from Accounts by searching its login and pressing its Edit link."""
        login_of = self.query('SELECT login FROM accounts WHERE acctid=?', [acctid])[0]['login']
        browser, page = self.staff_page(login, 'staff/user.php')
        path, status, page = self.submit(browser, page, lambda action: action.startswith('staff/user.php?op=search'), {'q': login_of})
        path, status, page = self.press(browser, page, f'staff/user.php?op=edit&userid={acctid}')
        self.assertEqual(200, status)
        return browser, page

    @staticmethod
    def flag_boxes(page):
        """The flag editor's boxes: {bit: (label, disabled, checked)}."""
        boxes = {}
        for m in re.finditer(r"<label><input type='checkbox' name='superuser\[(?P<bit>[0-9]+)\]'(?P<attrs>[^>]*)> (?P<label>.*?)</label>", page, re.S):
            boxes[int(m['bit'])] = (text(m['label']).strip(), ' disabled' in m['attrs'], ' checked' in m['attrs'])
        return boxes

    def test_the_flag_editor_offers_only_flags_that_guard_something_by_their_new_names(self):
        """TESTS 2: the Staff flags tab (Superuser Flags until maintenance task 21) offers exactly the flags on the
        evidence doc's offered list, each labelled by what it opens now, in groups; none on its "not offered" list; and
        its help states the rule the code applies."""
        target = self.synthetic_accounts(1)[0]
        browser, page = self.edit_page(MEGA, target)
        boxes = self.flag_boxes(page)
        self.assertEqual(OFFERED, {bit: label for bit, (label, _, _) in boxes.items()})
        for bit, old in NOT_OFFERED.items():
            self.assertNotIn(bit, boxes)
            self.assertNotIn(old, text(content(page)))
        # 1.1.2's labels for the flags still offered are gone too ("Manage Donations" guards Contributor points).
        for old in ('MEGA USER', 'Manage Donations', 'Execute Raw SQL', 'Edit Game Configurations', 'Grotto access', 'Infinite Days'):
            self.assertNotIn(old, text(content(page)))
        self.assertEqual(['Every flag', 'Players', 'World', 'Game and Records', 'Staff and testing'],
                         [text(g).strip() for g in re.findall(r"<span class='rz-bitfield-group'>(.*?)</span>", page, re.S)])
        words = text(page)
        self.assertIn('You can turn a flag on or off only if you hold it yourself, or if it is one that anyone with this page may set '
                      '(the New Day link, debug output and the staff warning in mail). A megauser can set every flag. The others are greyed '
                      'out, and a save leaves them as they are.', words)
        self.assertIn('* An account that holds a flag marked * is left out of the Hall of Fame and never expires.', words)
        self.assertNotIn('For the most part you can only set flags that you yourself possess', words)

    def test_a_save_leaves_a_flag_the_editor_does_not_offer_as_stored(self):
        """TESTS 2: an account holds Edit Riddles (offered by affade2, not now) and Petitions; a megauser clears every box
        and saves: Petitions goes, the riddle bit stays as stored."""
        target = self.synthetic_accounts(1)[0]
        riddles, petitions = self.flags['SU_EDIT_RIDDLES'], self.flags['SU_EDIT_PETITIONS']
        self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [riddles | petitions, target])
        browser, page = self.edit_page(MEGA, target)
        self.assertTrue(self.flag_boxes(page)[petitions][2])
        action, fields = self.form(page, lambda a: a.startswith(f'staff/user.php?op=save&userid={target}'))
        cleared = [name for name in fields if re.fullmatch(r'superuser\[[1-9][0-9]*\]', name)]
        path, status, page = self.submit(browser, page, lambda a: a.startswith(f'staff/user.php?op=save&userid={target}'), drop=cleared)
        self.assertEqual(200, status)
        self.assertEqual(riddles, int(self.query('SELECT superuser FROM accounts WHERE acctid=?', [target])[0]['superuser']))

    def test_a_staff_member_still_cannot_grant_a_flag_the_code_refuses(self):
        """TESTS 2: a staff member with only Edit Users sees Settings (Edit Game Configurations) greyed out under its new
        name, and a save that sends it anyway leaves it off, as the code refused it before; the flags anyone may set
        (the New Day link here) still save."""
        target = self.synthetic_accounts(1)[0]
        browser, page = self.edit_page(EDITOR, target)
        boxes = self.flag_boxes(page)
        config, days = self.flags['SU_EDIT_CONFIG'], self.flags['SU_INFINITE_DAYS']
        self.assertEqual((OFFERED[config], True, False), boxes[config])
        self.assertEqual((OFFERED[days], False, False), boxes[days])
        self.assertTrue(boxes[self.flags['SU_MEGAUSER']][1])
        path, status, page = self.submit(browser, page, lambda a: a.startswith(f'staff/user.php?op=save&userid={target}'),
                                         extra=[(f'superuser[{config}]', '1'), (f'superuser[{self.flags["SU_MEGAUSER"]}]', '1'), (f'superuser[{days}]', '1')])
        self.assertEqual(200, status)
        self.assertEqual(days, int(self.query('SELECT superuser FROM accounts WHERE acctid=?', [target])[0]['superuser']))

    def test_a_save_changes_the_sex_of_another_account(self):
        """Issue #106 review: a normal edit of Sex saves and says one field was updated, and so does each save made from the
        form the last one returned (female, male, female)."""
        target = self.synthetic_accounts(1)[0]
        self.query('UPDATE accounts SET sex=0 WHERE acctid=?', [target])
        browser, page = self.edit_page(MEGA, target)
        for sex in ('1', '0', '1'):
            path, status, page = self.submit(browser, page, lambda a: a.startswith(f'staff/user.php?op=save&userid={target}'), {'sex': sex})
            self.assertEqual(200, status, text(page)[:300])
            self.assertNotIn('This changed', text(page))
            self.assertEqual(int(sex), int(self.query('SELECT sex FROM accounts WHERE acctid=?', [target])[0]['sex']))
            self.assertIn('1 fields in the user', text(page))

    def test_a_save_changes_the_editors_own_characters_sex(self):
        """Issue #106 review: the same for the staff member's own character (its page says it is probably logged in, which
        the shared helpers take for an error, so the requests are made directly)."""
        own = self.accounts[MEGA]
        self.query('UPDATE accounts SET sex=0 WHERE acctid=?', [own])
        browser, page = self.staff_page(MEGA, 'staff/user.php')
        path, status, page = self.submit(browser, page, lambda action: action.startswith('staff/user.php?op=search'), {'q': MEGA})
        edit = f'staff/user.php?op=edit&userid={own}'
        href = next(html.unescape(h) for _, h in re.findall(r'<a [^>]*href=(["\'])(.*?)\1', page) if shell.page_address(html.unescape(h)) == edit)
        status, headers, page = browser.request(href)
        self.assertEqual(200, status, text(page)[:300])
        for sex in ('1', '0', '1'):
            action, fields = self.form(page, lambda a: a.startswith(f'staff/user.php?op=save&userid={own}'))
            fields['sex'] = sex
            status, headers, page = browser.request(action, list(fields.items()))
            self.assertEqual(200, status, text(page)[:300])
            self.assertNotIn('This changed', text(page))
            self.assertEqual(int(sex), int(self.query('SELECT sex FROM accounts WHERE acctid=?', [own])[0]['sex']))
            self.assertIn('1 fields in the user', text(page))

    def test_a_save_that_finds_the_account_changed_is_refused_in_the_games_frame_with_the_way_back(self):
        """Issue #106 review: a field the editor changed that someone else changed since the form was shown is still refused
        (409, nothing written), as before; the answer is the game's page, naming the field and giving the way back to the
        account, not a bare line of text."""
        target = self.synthetic_accounts(1)[0]
        self.query('UPDATE accounts SET sex=0 WHERE acctid=?', [target])
        browser, page = self.edit_page(MEGA, target)
        self.query('UPDATE accounts SET sex=1, gold=77 WHERE acctid=?', [target])
        path, status, page = self.submit(browser, page, lambda a: a.startswith(f'staff/user.php?op=save&userid={target}'), {'sex': '1', 'gold': '5'})
        self.assertEqual(409, status)
        self.assertEqual(('1', '77'), tuple(str(v) for v in self.query('SELECT sex, gold FROM accounts WHERE acctid=?', [target])[0].values()))
        self.assertIn('<div class="rz-card rz-content">', page, text(page)[:200])
        words = text(content(page))
        self.assertIn('Sex changed after you opened this account, so nothing was saved. Open the account again and make the change again.', words)
        self.assertNotIn('This changed. Reload the user editor before acting.', words)
        self.assertEqual(200, self.press(browser, page, f'staff/user.php?op=edit&userid={target}')[1])

    # TESTS 3: the edit page's three buttons -------------------------------------------------------------------------

    def test_the_three_buttons_say_what_they_do_and_mark_email_as_valid_asks_first(self):
        """TESTS 3: Grant New Day, Fix Broken Navs and Mark Email As Valid each have one line saying what they do; Mark
        Email As Valid asks first (it lets the account in without the confirmation mail); the other two do not.
        Maintenance task 16 (4g) named the third for what it does, "Allow sign-in without confirmation"; its line and its
        field (clearvalidation) are unchanged. Maintenance task 20: none of the three asks in the browser; each asks on a
        page from the server (test_staff_questions_http.py)."""
        target = self.synthetic_accounts(1)[0]
        browser, page = self.edit_page(MEGA, target)
        found = re.findall(r"<li><button type='submit' class='button' name='(\w+)' value='[^']*'(?: data-rz-confirm=\"([^\"]*)\")?>([^<]*)</button> "
                           r"<span class='rz-user-special-what'>([^<]*)</span></li>", page)
        self.assertEqual([
            ('newday', '', 'Grant New Day', 'Starts a new game day for this account on its next page: its turns and daily events reset.'),
            ('fixnavs', '', 'Fix Broken Navs', "Clears the account's saved navigation and the page it was on, for a player stuck on a page with no way out."),
            ('clearvalidation', '', 'Allow sign-in without confirmation',
             'Lets the account sign in without following its confirmation mail. The address is not marked confirmed, so notices are still not sent to it.'),
        ], [tuple(html.unescape(v) for v in row) for row in found])
        # The account has never been seen on a page: no empty "Last Page Viewed" frame.
        self.assertNotIn('Last Page Viewed', text(page))
        self.assertNotIn("<iframe src='staff/user.php?op=lasthit", page)

    # TESTS 4 and 5: the bans list -----------------------------------------------------------------------------------

    def test_the_bans_list_opens_on_every_ban_in_force(self):
        """TESTS 4: Bans opens on every ban in force by sign-in's rule, permanent ones included, soonest ending first and
        permanent last; one that ended yesterday is not there, one that ends earlier today is (it holds until midnight)."""
        made = self.bans()
        browser, page = self.staff_page(MEGA, 'staff/user.php?op=removeban')
        table = one_table(self, page)
        self.assertEqual('Every ban in force, soonest ending first and permanent last', table['caption'])
        self.assertEqual(['Banned', 'Reason', 'Ends', 'Affects', 'Banned by', 'Last refused', 'Actions'], [label for label, _ in table['heads']])
        self.assertEqual(self.in_force(), self.banned(table))
        mine = [cell_text(row['Reason']).replace(MARKER + ' ', '') for row in table['rows'] if MARKER in row['Reason']]
        self.assertEqual(['earlier today', '3 days', '20 days', '75 days', '400 days', '1000 days', 'permanent'], mine)
        ends = {cell_text(row['Reason']).replace(MARKER + ' ', ''): cell_text(row['Ends']) for row in table['rows'] if MARKER in row['Reason']}
        self.assertEqual('Never (permanent)', ends['permanent'])
        self.assertRegex(ends['earlier today'], r'\AThrough [A-Z][a-z]{2} [0-9]{2}, [0-9]{4} \(today\)\Z')
        self.assertIn('aria-current=\'true\'>All</a>', page)

    def test_a_ban_ending_earlier_today_counts_on_the_list_and_on_staff_home(self):
        """TESTS 4: a ban whose end date is today holds until midnight, as sign-in treats it: Staff home's "Bans ending in
        the next 7 days" counts it, and its link opens the list's 1 week span, which shows the same bans."""
        self.bans()
        browser, village = self.sign_in(MEGA)
        path, status, staff = self.press(browser, village, 'staff/superuser.php')
        queue = {html.unescape(m['name']): (int(m['count'].replace(',', '')), html.unescape(m['href'])) for m in home.QUEUE.finditer(staff)}
        week = self.in_force('1 week')
        self.assertIn('IP starting 198.18.16.7', week)
        self.assertEqual((len(week), 'staff/user.php?op=removeban&duration=1+week'), queue['Bans ending in the next 7 days'])
        path, status, page = self.press(browser, staff, 'staff/user.php?op=removeban&duration=1+week')
        table = one_table(self, page)
        self.assertEqual(week, self.banned(table))
        self.assertEqual('Bans in force ending within 1 week, soonest first', table['caption'])

    def test_each_span_filters_and_keeps_its_old_address(self):
        """TESTS 4: the spans are one filter on the page, All first and chosen; each is 1.1.2's address (duration=1+week and
        the rest, so old links still work) and shows the bans in force that end within it, permanent ones in none."""
        self.bans()
        browser, page = self.staff_page(MEGA, 'staff/user.php?op=removeban')
        chips = re.findall(r"<a class='rz-filter-chip' href=\"([^\"]*)\"(?: aria-current='true')?>([^<]*)</a>", page)
        self.assertEqual([('staff/user.php?op=removeban', 'All')] + [('staff/user.php?op=removeban&amp;duration=' + s.replace(' ', '+'), s) for s in SPANS], chips)
        self.assertNotIn('<a href="staff/user.php?op=removeban&amp;duration=', page)
        for span in SPANS:
            with self.subTest(span=span):
                address = 'staff/user.php?op=removeban&duration=' + span.replace(' ', '+')
                path, status, page = self.press(browser, page, address)
                self.assertEqual(200, status)
                table = one_table(self, page)
                self.assertEqual(self.in_force(span), self.banned(table))
                self.assertIn(f"aria-current='true'>{span}</a>", page)
                self.assertNotIn('IP starting 198.18.16.1', self.banned(table))

    def test_affects_names_the_matched_accounts_and_lift_ban_asks_first(self):
        """TESTS 5: Affects names the accounts a ban matches, each linking to its account, the first five by login and a
        count of the rest (affade2: "Click to show users"); Lift ban asks first and lifts the ban by POST. Maintenance task
        20: it asks on a page from the server, naming how many accounts the ban matches (5386b90 asked in the browser), and
        only the answer lifts the ban."""
        ids = self.synthetic_accounts(7, lastip='198.18.15.9')
        self.query("INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner,lasthit) VALUES ('198.18.15.','',"
                   "NULL,?,'PlayersMega',NOW())", [f'{MARKER} range'])
        browser, page = self.staff_page(MEGA, 'staff/user.php?op=removeban')
        row = [r for r in one_table(self, page)['rows'] if MARKER in r['Reason']][0]
        links = [(html.unescape(h), text(n).strip()) for h, n in re.findall(r"<li><a href='([^']*)'>(.*?)</a></li>", row['Affects'], re.S)]
        names = {int(r['acctid']): r['name'] for r in self.query('SELECT acctid,name FROM accounts WHERE acctid IN (' + ','.join('?' * len(ids)) + ')', ids)}
        self.assertEqual([(f'staff/user.php?op=edit&userid={a}', names[a]) for a in ids[:5]], links)
        self.assertIn('and 2 more', cell_text(row['Affects']))
        self.assertNotIn('Click to show users', page)
        self.assertRegex(row['Actions'], r'<button class="button" type="submit">\s*Lift ban\s*</button>')
        self.assertNotIn('data-rz-confirm', row['Actions'])
        status, _, refused = browser.request('staff/user.php?op=delban')
        self.assertNotEqual(200, status)
        self.assertEqual(1, self.count("SELECT COUNT(*) AS n FROM bans WHERE ipfilter='198.18.15.'"))
        forms = [f for f in re.findall(r'<form action="staff/user.php\?op=delban".*?</form>', page, re.S) if 'value="198.18.15."' in f]
        self.assertEqual(1, len(forms))
        fields = dict(re.findall(r'name="([^"]+)" value="([^"]*)"', forms[0]))
        hops = self.follow(browser, 'staff/user.php?op=delban', list(fields.items()))
        self.assertEqual(200, hops[-1][1])
        question = text(hops[-1][3])
        self.assertIn('Lift this ban?', question)
        self.assertIn('It matches 7 accounts, which can sign in again at once.', question)
        self.assertEqual(1, self.count("SELECT COUNT(*) AS n FROM bans WHERE ipfilter='198.18.15.'"))
        action, fields = self.form(hops[-1][3], lambda a: a == 'staff/user.php?op=delban')
        self.assertEqual('1', fields['confirmed'])
        hops = self.follow(browser, action, list(fields.items()))
        self.assertEqual(200, hops[-1][1])
        self.assertEqual(0, self.count("SELECT COUNT(*) AS n FROM bans WHERE ipfilter='198.18.15.'"))

    # TESTS 6: Add a ban ---------------------------------------------------------------------------------------------

    def test_add_a_ban_needs_a_reason_and_keeps_fourteen_days(self):
        """TESTS 6: the Add a ban form has no reason filled in and 14 days; a save with a blank reason is refused (400), the
        form back with the values sent, the reason marked, nothing stored; with a reason written, the ban is stored for
        14 days with that reason."""
        browser, page = self.staff_page(MEGA, 'staff/user.php?op=removeban')
        path, status, page = self.press(browser, page, 'staff/user.php?op=setupban')
        action, fields = self.form(page, lambda a: a == 'staff/user.php?op=saveban')
        self.assertEqual(('', '14', 'ip'), (fields['reason'], fields['duration'], fields['type']))
        self.assertIn('An IP ban refuses every account that signs in from an address starting with the text you give', text(page))
        path, status, page = self.submit(browser, page, lambda a: a == 'staff/user.php?op=saveban', {'ip': '198.18.17.1', 'duration': '9', 'reason': '  '})
        self.assertEqual(400, status)
        self.assertEqual(0, self.count("SELECT COUNT(*) AS n FROM bans WHERE ipfilter='198.18.17.1'"))
        self.assertIn('Not saved: a ban needs a reason. The player sees it on the sign-in page. Nothing was stored.', text(page))
        action, fields = self.form(page, lambda a: a == 'staff/user.php?op=saveban')
        self.assertEqual(('198.18.17.1', '9', 'ip'), (fields['ip'], fields['duration'], fields['type']))
        self.assertRegex(page, r"<input name='reason' id='ban-reason' size=50 maxlength='255' value=\"  \" aria-invalid='true' aria-describedby='ban-reason-refused'")
        path, status, page = self.submit(browser, page, lambda a: a == 'staff/user.php?op=saveban', {'duration': '14', 'reason': f'{MARKER} written'})
        self.assertEqual(200, status)
        rows = self.query("SELECT banexpire,banreason FROM bans WHERE ipfilter='198.18.17.1'")
        self.assertEqual([(self.php_eval("echo date('Y-m-d 00:00:00', strtotime('+14 days'));"), f'{MARKER} written')],
                         [(r['banexpire'], r['banreason']) for r in rows])

    # TESTS 7: Petitions ---------------------------------------------------------------------------------------------

    def test_every_status_can_be_set_from_the_list_by_name(self):
        """TESTS 7: from the list, a petition is set to each status in turn by its name: the choice holds every status but
        Closed, the current one chosen, and Close closes it; a closed petition's choice reopens it. Maintenance task 20:
        Close asks nothing (5386b90 asked in the browser), since a closed petition can be set back."""
        pid = self.petition()
        browser, page = self.staff_page(MEGA, 'staff/viewpetition.php')
        action = f'staff/viewpetition.php?op=setstat&id={pid}'
        for name in ['Top level', 'Escalated', 'In progress', 'Bug or suggestion', 'Awaiting points', 'Informational', 'Closed', 'Unhandled']:
            with self.subTest(status=name):
                row, group = self.petition_row(page, pid)
                current = [s for s in STATUSES if STATUS_NUMBER[s] == int(self.query('SELECT status FROM petitions WHERE petitionid=?', [pid])[0]['status'])][0]
                self.assertEqual(current, group)
                options = re.findall(r"<option value='([0-9]+)'( selected)?>([^<]*)</option>", row['Actions'])
                self.assertEqual([s for s in STATUSES if s != 'Closed' or current == 'Closed'], [label for _, _, label in options])
                self.assertEqual([current], [label for _, chosen, label in options if chosen])
                if name == 'Closed':
                    self.assertIn("<button type='submit' class='button' name='setstat' value='2'>Close</button>", row['Actions'])
                    self.assertNotIn('data-rz-confirm', row['Actions'])
                    forms = re.findall(r"<form method='POST' action='" + re.escape(action) + r"' class='rz-inline'>(.*?)</form>", row['Actions'], re.S)
                    fields = dict(re.findall(r'name="([^"]+)" value="([^"]*)"', forms[0]))
                    hops = self.follow(browser, action, list(fields.items()) + [('setstat', '2')])
                else:
                    value = [v for v, _, label in options if label == name][0]
                    form = re.search(r"<form method='POST' action='" + re.escape(action) + r"' class='rz-inline rz-petition-status'>(.*?)</form>", row['Actions'], re.S)
                    fields = dict(re.findall(r'name="([^"]+)" value="([^"]*)"', form.group(1)))
                    hops = self.follow(browser, action, list(fields.items()) + [('setstat', value)])
                page = hops[-1][3]
                self.assertEqual(200, hops[-1][1])
                self.assertEqual(STATUS_NUMBER[name], int(self.query('SELECT status FROM petitions WHERE petitionid=?', [pid])[0]['status']))

    def test_the_list_names_its_columns_and_statuses_in_words(self):
        """TESTS 7: the list's columns are words (1.1.2's Num, Ops and Com), no action is a single letter, the statuses are
        named in words, and the key's single letters and its flippant line are gone; what each status means is plain."""
        for status in STATUS_NUMBER.values():
            self.petition(status)
        browser, page = self.staff_page(MEGA, 'staff/viewpetition.php')
        table = one_table(self, page)
        self.assertEqual(['Number', 'From', 'Sent', 'Staff notes', 'Last updated by', 'Updated', 'Actions'], [label for label, _ in table['heads']])
        self.assertEqual(STATUSES, list(dict.fromkeys(group for group in table['groups'])))
        words = text(content(page))
        for gone in ('stuff wot is dun', 'needz teh points', 'Key:', 'T = Top Level', 'U = Unhandled', 'Num ', 'Ops ', ' Com '):
            self.assertNotIn(gone, words)
        for label in re.findall(r'<(?:button|a)[^>]*>([^<]*)</(?:button|a)>', ''.join(row['Actions'] for row in table['rows'])):
            self.assertGreater(len(label.strip()), 1, label)
        self.assertIn('Awaiting points Dealt with, and waiting for contributor points to be added.', words)

    def test_a_petition_holding_markup_shows_it_as_text_in_labelled_values(self):
        """TESTS 7: a visitor's petition whose name and description hold markup shows each field under its name, as text,
        escaped once (affade2 printed the stored "[charname] = ..." lines)."""
        body = (f'[charname] = <b>Aldric</b> & "co"\n[email] = aldric@example.org\n[description] = <script>alert(1)</script> & `4red\n'
                f'second line {MARKER}\n[abuse] = \n[unverified] = Character is not logged in.\n')
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (0,?,0,?,'','198.18.18.1',?)",
                   [self.server_time(-400 * 86400), body, MARKER[:32]])
        pid = int(self.query('SELECT MAX(petitionid) AS n FROM petitions WHERE body LIKE ?', ['%' + MARKER + '%'])[0]['n'])
        browser, page = self.staff_page(MEGA, 'staff/viewpetition.php')
        row, _ = self.petition_row(page, pid)
        self.assertEqual('<b>Aldric</b> & "co" (not signed in)', cell_text(row['From']))
        path, status, page = self.press(browser, page, f'staff/viewpetition.php?op=view&id={pid}')
        self.assertEqual(200, status)
        sent = re.search(r"<dl class='rz-fields rz-petition-sent'>(.*?)</dl>", page, re.S).group(1)
        fields = [(text(dt).strip(), text(re.sub(r'<br>', '\n', dd)).strip()) for dt, dd in re.findall(r'<dt>(.*?)</dt><dd>(.*?)</dd>', sent, re.S)]
        self.assertEqual([('IP address', '198.18.18.1'), ('Character name', '<b>Aldric</b> & "co"'), ('Email address', 'aldric@example.org'),
                          ('Description', f'<script>alert(1)</script> & `4red second line {MARKER}'), ('Reported mail', 'None'),
                          ('Sign-in', 'Character is not logged in.')], fields)
        for raw in ('<b>Aldric', '<script>alert(1)'):
            self.assertNotIn(raw, page)
        self.assertIn('&lt;b&gt;Aldric&lt;/b&gt; &amp; &quot;co&quot;', page)
        self.assertNotIn('[charname] =', text(page))
        self.assertNotIn('[ipaddress]', text(page))

    # TESTS 8: Moderation --------------------------------------------------------------------------------------------

    def comment(self, words, author=None, section='village', when=0):
        self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)',
                   [section, author or self.accounts[PLAYER], words, self.server_time(when)])
        return int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])

    def test_the_ban_link_carries_the_comment_as_plain_text_escaped_once(self):
        """TESTS 8: a comment holding & < > " ' and colour codes reaches the ban form's reason, by its Ban link, as plain text
        (the colour codes taken out), escaped once in the field (affade2 escaped it twice: &amp;amp; and &amp;lt;)."""
        words = f"""Tom & Jerry <b>bold</b> > "q" 'single' `4red`0 end {MARKER}"""
        self.comment(words)
        browser, page = self.staff_page(MEGA, 'staff/moderate.php')
        player = self.accounts[PLAYER]
        bans = [h for h in re.findall(r"<a class='rz-comment-ban' href='([^']*)'>Ban</a>", page) if h.startswith(f'staff/user.php?op=setupban&userid={player}&')]
        self.assertTrue(bans)
        path, status, form = self.press(browser, page, shell.page_address(bans[0]))
        self.assertEqual(200, status)
        expected = f"""Farmboy {PLAYER} says, "Tom & Jerry <b>bold</b> > "q" 'single' red end {MARKER}\""""
        self.assertEqual(expected, self.form(form, lambda a: a == 'staff/user.php?op=saveban')[1]['reason'])
        self.assertIn('value="' + html.escape(expected, quote=True).replace('&#x27;', '&#039;') + '"', form)
        self.assertNotIn('&amp;amp;', form)
        self.assertNotIn('&amp;lt;', form)

    def test_the_quick_ban_gives_jims_reason_and_asks_a_plain_question(self):
        """TESTS 8: "Delete checked and ban (3 days)" shows Jim's reason in both reason fields; sent with no reason at all,
        staff/moderate.php's own fallback is the same reason. Maintenance task 20 (Jim's decision of 2026-12-04): it asks
        nothing, as a ban can be lifted and the comments restored (5386b90 asked a plain question in the browser)."""
        cid = self.comment(f'Rude words {MARKER}')
        browser, page = self.staff_page(MEGA, 'staff/moderate.php')
        action, fields = self.form(page, lambda a: a.startswith('staff/moderate.php?op=commentdelete'))
        self.assertEqual((QUICK_BAN, QUICK_BAN), (fields['reason0'], fields['reason']))
        buttons = re.findall(r"<input type='submit' class='button' name='delnban' value=\"([^\"]*)\">", page)
        self.assertEqual(['Delete checked and ban (3 days)'] * 2, [html.unescape(b) for b in buttons])
        self.assertNotIn('data-rz-confirm', page)
        path, status, page = self.submit(browser, page, lambda a: a.startswith('staff/moderate.php?op=commentdelete'), drop=('reason', 'reason0'),
                                         extra=[(f'comment[{cid}]', 'on'), ('delnban', 'Delete checked and ban (3 days)')])
        self.assertEqual(200, status)
        uniqueid = self.query('SELECT uniqueid FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0]['uniqueid']
        self.assertEqual([QUICK_BAN], [r['banreason'] for r in self.query('SELECT banreason FROM bans WHERE uniqueid=?', [uniqueid])])
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM commentary WHERE commentid=?', [cid]))

    def test_the_overview_pages_with_its_post_form_after_the_comments(self):
        """TESTS 8: the moderation overview shows the newest 25 comments (affade2: 100), oldest first within the page as
        everywhere in the game, the "Post as staff" form after them; its Previous link shows the older ones; the section
        list names the staff's section "Staff chat", with the Grotto link's key."""
        made = [self.comment(f'Paged {n:02d} {MARKER}', when=-60 + n) for n in range(30)]
        browser, page = self.staff_page(MEGA, 'staff/moderate.php')
        items = re.findall(r"<li class='rz-comment'>(.*?)</li>", content(page), re.S)
        self.assertEqual(25, len(items))
        # A section's comments read oldest first, as in the game.
        self.assertEqual([f'Paged {n:02d} {MARKER}' for n in range(5, 30)], [re.search(r'Paged [0-9]{2} ' + MARKER, i).group(0) for i in items])
        self.assertLess(page.rindex("<li class='rz-comment'>"), page.index('class=\'rz-talkform\''))
        self.assertLess(page.index('<h3 class=\'rz-moderate-post\'>Post as staff</h3>'), page.index('class=\'rz-talkform\''))
        # Its key was the Grotto link's R until maintenance task 100 (issue #142): R is Armor's in the menu, which holds its keys first.
        chat = [item for item in shell.page_links(page) if (item['label'], item['address']) == ('Staff chat', 'moderate.php?area=superuser')]  # page_links() gives the page's key
        self.assertEqual(1, len(chat))
        self.assertNotIn(chat[0]['key'].lower(), {entry[4].lower() for entry in shell.staff_nav(page) if entry[4]} | {'r'})
        self.assertNotIn('Grotto', text(content(page)))
        older = re.search(r'<a class=\'button\' href="([^"]*)">&lt; Previous</a>', page)
        path, status, page = self.press(browser, page, shell.page_address(older.group(1)))
        self.assertEqual(200, status)
        self.assertEqual(['00', '01', '02', '03', '04'], re.findall(r'Paged ([0-9]{2}) ' + MARKER, content(page)))
        self.assertLessEqual(len(re.findall(r"<li class='rz-comment'>", content(page))), 25)
        self.assertEqual(30, len(made))

    # TESTS 9: Bios --------------------------------------------------------------------------------------------------

    def test_bios_say_when_a_list_is_empty(self):
        """TESTS 9: Bios has a plain heading over each list, and a line in words when a list is empty (affade2 printed
        "Player Bios:" and "Blocked Bios:" over nothing); a bio and a blocked one show with named buttons, no brackets."""
        held = self.query("SELECT acctid,bio,biotime FROM accounts WHERE bio>''")
        try:
            self.query("UPDATE accounts SET bio='' WHERE bio>''")
            browser, page = self.staff_page(MEGA, 'staff/bios.php')
            words = text(content(page))
            self.assertIn('Player bios, latest first No player has a bio showing. Blocked bios No bio is blocked.', words)
            self.assertNotIn('Player Bios:', words)
            one, two = self.synthetic_accounts(2)
            self.query("UPDATE accounts SET bio=?, biotime=NOW() WHERE acctid=?", [f'My bio {MARKER}', one])
            self.query("UPDATE accounts SET bio=?, biotime='9999-12-31 23:59:59' WHERE acctid=?", [f'Blocked {MARKER}', two])
            path, status, page = self.press(browser, page, 'staff/bios.php')
            words = text(content(page))
            self.assertNotIn('No player has a bio showing.', words)
            self.assertNotIn('No bio is blocked.', words)
            self.assertNotIn('[', words)
            for op, acctid, label in (('block', one, 'Block'), ('unblock', two, 'Unblock')):
                self.assertRegex(page, r"<li>\s*(?:<img[^>]*>\s*)?<form method='POST' action='staff/bios\.php\?op=" + op + r"&amp;userid=" + str(acctid)
                                 + r"'[^>]*>(?:(?!</form>).)*<button type='submit' class='button'>" + label + r'</button></form>')
        finally:
            for row in held:
                self.query('UPDATE accounts SET bio=?, biotime=? WHERE acctid=?', [row['bio'], row['biotime'], row['acctid']])

    # TESTS 10: every page of this task ------------------------------------------------------------------------------

    def test_every_list_in_this_task_has_header_cells_a_caption_and_no_bracketed_action(self):
        """TESTS 10: a crawl of every page in this task, each reached by its link: every table that is not a form's layout
        (showform()'s) is a staff list with a caption and header cells (th scope="col"), and no row action is bracketed
        text."""
        target = self.synthetic_accounts(1)[0]
        self.bans()
        pid = self.petition()
        self.comment(f'Crawled {MARKER}')
        snapshot = self.php_eval("echo serialize(['commentid' => 1, 'section' => 'village', 'author' => 0, 'comment' => " + json.dumps(f'Deleted {MARKER}')
                                 + ", 'postdate' => '2026-12-01 00:00:00']);")
        self.query('INSERT INTO moderatedcomments (moderator,moddate,comment) VALUES (?,NOW(),?)', [self.accounts[MEGA], snapshot])
        login = self.query('SELECT login FROM accounts WHERE acctid=?', [target])[0]['login']
        browser, village = self.sign_in(MEGA)
        path, status, page = self.press(browser, village, 'staff/superuser.php')
        visited = []
        routes = [['staff/user.php'], ['staff/user.php', ('search', login), f'staff/user.php?op=edit&userid={target}'],
                  ['staff/user.php', ('search', login), f'staff/user.php?op=setupban&userid={target}'],
                  ['staff/user.php', ('search', login), f'staff/user.php?op=debuglog&userid={target}'],
                  ['staff/user.php?op=removeban'], ['staff/user.php?op=removeban', 'staff/user.php?op=setupban'],
                  ['staff/viewpetition.php'], ['staff/viewpetition.php', f'staff/viewpetition.php?op=view&id={pid}'],
                  ['staff/moderate.php'], ['staff/moderate.php', 'staff/moderate.php?area=village'], ['staff/moderate.php', 'staff/moderate.php?op=audit'], ['staff/bios.php']]
        for route in routes:
            for step in route:
                if isinstance(step, tuple):
                    path, status, page = self.submit(browser, page, lambda a: a.startswith('staff/user.php?op=search'), {'q': step[1]})
                else:
                    path, status, page = self.press(browser, page, step)
                self.assertEqual(200, status, step)
            with self.subTest(page=route[-1]):
                part = content(page)
                visited.append(route[-1])
                for t in re.finditer(r'<table(?P<attrs>[^>]*)>(?P<inner>.*?)</table>', part, re.S):
                    if re.search(r"class='rz-(?:showform|form-section)'", t['attrs']):
                        continue
                    self.assertIn("class='rz-admin-table", t['attrs'], t.group(0)[:200])
                    self.assertRegex(t['inner'], r"\A<caption>[^<]+</caption><thead><tr class='trhead'>(?:<th scope='col'>.*?</th>)+</tr></thead>")
                words = text(part)
                for bracket in re.findall(r'\[[^\]]{0,40}\]', words):
                    self.assertFalse(re.search(r'\b(View|Close|Edit|Del|Ban|Block|Unblock|Lift|Mark|Debug|Delete)\b', bracket), bracket)
                self.assertNotRegex(part, r'>\s*\[\s*<(?:a|input|button|form)\b')
            path, status, page = self.press(browser, page, 'staff/superuser.php')
        self.assertEqual(len(routes), len(visited))


if __name__ == '__main__':
    unittest.main()
