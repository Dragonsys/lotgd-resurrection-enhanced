"""The staff shell and its navigation over HTTP (Maintenance task 13; docs/MAINT13-20261202.md).

Every page only staff can open renders in one staff shell: the game's header with a Staff mark and the Mail control and
no character panel; a side navigation (Staff home; Players, World, Game and Records; Back to the game) that lists only
the entries the account's flags allow, the current one marked; the page's own links in a "This page" section above its
content; and the game's own footer. Game pages keep the player frame. These tests take the staff member's path: they
sign in through the home page's form, press the actual links (the village's Staff home, the shell's entries, the pages'
own links) and follow every redirect by its Location header. Each fails at b2780d0, where staff pages wear the player
frame and the Grotto holds the links, and passes with the task.

tests/fixtures/staff-links-b2780d0.json is what b2780d0 offered: one page of each kind (kind()) that an administrator and
a moderator reached by links from the Grotto, each with the path of addresses that reached it and its navigation links
(address, hotkey, label), recorded by crawl() on b2780d0 on a fresh install with this class's administrator, moderator
and player, its petition and its modules (docs/MAINT13-20261202.md, "The record of b2780d0's links"). Addresses are
compared as normal() gives them: the game's c= counter dropped and this class's own rows named ({player}, {petition}).

Maintenance task 164 (issue #102) moved the 23 staff pages into staff/. The tests keep naming a page by its key, the bare file
name the record and the stored links use (`user.php?op=edit`), and normal() takes the folder off what a page links to, so the
record still compares. What a browser is sent to is the address, staff_address() (`staff/user.php?op=edit`): every request the
tests make for a staff page uses it, and link() checks that a page links to the address, never to the old bare name.

The test of each entry from each page presses every entry a page shows, one after another, from that page: before each
press the account's kept navigation is put back to what the page itself stored when it rendered, as the staff member's
own tab still showing the page would send it. Every other step is a real request.

As test_game_settings_http.py, the server runs on a symlinked copy of the tree with its own configuration file, on the
installed test database the shard's install left, with mail going to a capture. The class removes the accounts and the
petition it made and puts back the two modules it turned on.

On a phone the navigation is a Menu, a <details> element that opens with no script. CI runs no browser, so the width
of each staff page at 390 and the Menu with scripts off are checked by tests/browser/staff_shell.py, a local check whose
results are in the evidence doc; test_ui_template.py checks the markup and the stylesheet rules it rests on.
"""
import collections
import hashlib
import html
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
import urllib.parse

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php, PHP_STRICT, php_output  # noqa: E402
from loopback_server import start_php_server, link_game_tree  # noqa: E402
import game_clock  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import ADMIN as FIXTURE_ADMIN, ERROR, text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms  # noqa: E402

PASSWORD = 'Synthetic staff shell password'
ADMIN, MODERATOR, PLAYER = 'StaffShellAdmin', 'StaffShellModerator', 'StaffShellPlayer'
# The translator flag, which the installer's administrator (and so ADMIN) lacks, opens the one page of the inventory ADMIN
# cannot: Untranslated texts.
TRANSLATOR = 'StaffShellTranslator'
FIXTURE = ROOT / 'tests' / 'fixtures' / 'staff-links-b2780d0.json'
# Turned on for the class (the fresh install leaves them off): their superuser hook gives the Module editors entries.
MODULES = ('dag', 'drinks')
# Every script only staff can open (MAINT8A's inventory); runmodule.php only for a module's admin pages.
STAFF = {'superuser.php', 'user.php', 'viewpetition.php', 'moderate.php', 'bios.php', 'donators.php', 'untranslated.php',
         'titleedit.php', 'creatures.php', 'taunt.php', 'masters.php', 'mounts.php', 'companions.php', 'weaponeditor.php',
         'armoreditor.php', 'badword.php', 'modules.php', 'configuration.php', 'referers.php', 'stats.php', 'gamelog.php',
         'looteditor.php', 'runmodule.php', 'gamereset.php'}
# Links the crawl never presses: every one that changes something, and the pages that are not a staff page's view.
SKIP = re.compile(r'op=(del|delete|save|saveban|delban|special|savemodule|lasthit|activate|deactivate|install|uninstall|mass|'
                  r'reinstall|webcron_|accountmail_|privacy_|gamelist_|maintenance_|confirm|keepalive|newsdelete|repair|close|mark|status|addbounty|cleanup|'
                  r'closebounty|grant|rebuild|setstat|block|unblock)|logout|setnewday|fixnavs|\bsubop=|commentid|removecomment|'
                  r'massmod|translatortool', re.I)
# Another row's address: only this class's own rows are followed.
OTHER_ROW = re.compile(r'(?:\A|[?&])(?:userid|char|returnpetition)=[0-9]|\Aviewpetition\.php\?(?:.*&)?id=[0-9]')
# A kind of page is its script and its parameters' names, with the values of these (a module's, only for runmodule.php).
KEEP = {'op', 'act', 'manage', 'admin'}
# The shell's entries, in its order (lib/staff_shell.php): (id, group, label, address, flag). No flag: every staff
# account. The Module editors (World) follow World's entries; Loot is listed only where looteditor.php exists.
ENTRIES = [
    ('home', None, 'Staff home', 'superuser.php', None),
    ('accounts', 'Players', 'Accounts', 'user.php', 'SU_EDIT_USERS'),
    ('bans', 'Players', 'Bans', 'user.php?op=removeban', 'SU_EDIT_USERS'),
    ('petitions', 'Players', 'Petitions, {waiting} waiting', 'viewpetition.php', 'SU_EDIT_PETITIONS'),
    ('moderation', 'Players', 'Moderation', 'moderate.php', 'SU_EDIT_COMMENTS'),
    ('donators', 'Players', 'Contributor points', 'donators.php', 'SU_EDIT_DONATIONS'),
    ('bios', 'Players', 'Bios', 'bios.php', 'SU_EDIT_COMMENTS'),
    ('motd', 'Players', 'Message of the day', 'motd.php', 'SU_POST_MOTD'),
    ('creatures', 'World', 'Creatures', 'creatures.php', 'SU_EDIT_CREATURES'),
    ('masters', 'World', 'Masters', 'masters.php', 'SU_EDIT_CREATURES'),
    ('weapons', 'World', 'Weapons', 'weaponeditor.php', 'SU_EDIT_EQUIPMENT'),
    ('armor', 'World', 'Armor', 'armoreditor.php', 'SU_EDIT_EQUIPMENT'),
    ('loot', 'World', 'Loot', 'looteditor.php', 'SU_EDIT_ITEMS'),
    ('mounts', 'World', 'Mounts', 'mounts.php', 'SU_EDIT_MOUNTS'),
    ('companions', 'World', 'Companions', 'companions.php', 'SU_EDIT_MOUNTS'),
    ('titles', 'World', 'Titles', 'titleedit.php', 'SU_EDIT_USERS'),
    ('taunts', 'World', 'Taunts', 'taunt.php', 'SU_EDIT_CREATURES'),
    ('badwords', 'World', 'Nasty words', 'badword.php', 'SU_EDIT_COMMENTS'),
    ('settings', 'Game', 'Settings', 'configuration.php', 'SU_EDIT_CONFIG'),
    ('modules', 'Game', 'Modules', 'modules.php', 'SU_MANAGE_MODULES'),
    ('webcron', 'Game', 'Web maintenance', 'configuration.php?op=webcron', 'SU_EDIT_CONFIG'),
    ('accountmail', 'Game', 'Account mail', 'configuration.php?op=accountmail', 'SU_EDIT_CONFIG'),
    ('privacy', 'Game', 'Privacy policy', 'configuration.php?op=privacy', 'SU_EDIT_CONFIG'),
    ('gamelist', 'Game', 'Game list', 'configuration.php?op=gamelist', 'SU_EDIT_CONFIG'),
    ('maintenance', 'Game', 'Maintenance mode', 'configuration.php?op=maintenance', 'SU_EDIT_CONFIG'),
    ('untranslated', 'Game', 'Untranslated texts', 'untranslated.php', 'SU_IS_TRANSLATOR'),
    ('reset', 'Game', 'Reset game', 'gamereset.php', 'SU_MEGAUSER'),
    ('gamelog', 'Records', 'Game log', 'gamelog.php', 'SU_EDIT_CONFIG'),
    ('stats', 'Records', 'Stats', 'stats.php', 'SU_EDIT_CONFIG'),
    ('referers', 'Records', 'Referring sites', 'referers.php', 'SU_EDIT_CONFIG'),
    ('audit', 'Records', 'Moderation audit', 'moderate.php?op=audit', 'SU_AUDIT_MODERATION'),
    ('back', None, 'Back to the game', 'village.php', None),
]
# Pages titled other than their entry: Staff chat, Staff home's own page since maintenance task 14 (Staff home is marked).
TITLES = {'superuser.php?op=chat': 'Staff chat'}
# The two module admin pages, as their modules' superuser hooks add them (SU_EDIT_USERS), and their pages' titles.
MODULE_EDITORS = [("Dag's Bounty Lists", 'runmodule.php?module=dag&manage=true&admin=true'),
                  ('Drink Editor', 'runmodule.php?module=drinks&act=editor&admin=true')]
# The links superusernav() added at b2780d0, which fold into Staff home and Back to the game, keeping their addresses.
FOLDED = {('superuser.php', 'Return to the Grotto'): 'home', ('village.php', 'Return to the Mundane'): 'back'}
# Links of modules bundled after the record was taken (b2780d0): the Grotto lists a settings page for each module that has one, so
# the record cannot hold these, and the comparison leaves them out. Every other link is still compared as before.
ADDED_AFTER_THE_RECORD = {'configuration.php?op=modulesettings&module=contracts', 'configuration.php?op=modulesettings&module=villages'}
# Links of modules the game no longer has (maintenance task 168, issue #281: Seth's songs and the lovers are part of the inn, and their
# settings are on Game Settings; maintenance task 171: Mystical Powers is the game's own, and the account editor shows its two
# numbers on the Stats tab; maintenance task 174: Human is the game's own, and its settings are on Game Settings): the record holds their settings pages and the user editor's pages for their preferences, and the
# comparison leaves them out.
REMOVED_AFTER_THE_RECORD = re.compile(r'[?&]module=(?:sethsong|lovers|specialtymysticpower|racehuman)\Z')
# Links whose number and labels follow the database's rows (other tests' rows too): the gamelog's pages and categories,
# the creature levels' counts, the module categories' counts, the petition list's pages, Dag's bounty lists.
DATA = re.compile(r'\A(?:gamelog\.php\?(?:cat|start)=|creatures\.php\?level=|modules\.php(?:\?cat=|\Z)|viewpetition\.php\?page=|'
                  r'runmodule\.php\?module=dag&manage=true&op=viewbounties)')
# Links maintenance task 15 moved from This page into the page as its one filter (Jim's brief: the bans list's spans,
# 1.1.2's "Will Expire Within" links): each is a chip of the filter at the same address with the same name, and 1.1.2's
# Forever ("Showing all bans") is the filter's All, the list's own address and its default.
# Maintenance task 17 moved Stats' three views ("Stats Types": Totals & Averages, Top Referers, Logon Graph) into the page
# the same way (Jim's brief: the landing page and Totals & Averages are not two entries for one page): each is a chip with
# the same name, Top Referers and Logon Graph at the same address, Totals & Averages at the landing page's own address,
# stats.php (stats.php?op=stats still opens it).
# Maintenance task 20 moved Referring sites' three sort links ("Sort by Count", "Sort by URL", "Sort by Time"; Jim's brief:
# the order is a control on the page) into the page the same way: each is a chip at the same address, named for the order
# it shows (RENAMED); the Refresh link, referers.php?sort=, stays in This page.
FILTERED = re.compile(r'\A(?:user\.php\?op=removeban&duration=|stats\.php\?op=|referers\.php\?sort=.)')
FILTER_ALL = {'user.php?op=removeban&duration=forever': ('user.php?op=removeban', 'All'), 'stats.php?op=stats': ('stats.php', 'Totals and averages')}
# Pages the record reached at an address no link offers since maintenance task 17, reached at the address that shows them
# now (the old address still opens the same page): Stats' totals, the landing page, and the Game log's first page, whose
# Refresh link is the page's own address without the start=0 1.1.2 put on it.
MOVED = {'stats.php?op=stats': 'stats.php', 'gamelog.php?start=0': 'gamelog.php'}
CHIP = re.compile(r"<a class='rz-filter-chip' href=\"([^\"]*)\"[^>]*>([^<]*)</a>")
# Links maintenance task 16 moved from This page into the page as its filter (Jim's brief: the weapon and armor editors'
# "Weapons for N DKs" and "Armor for N DKs" links): each is a chip of the filter at the same address, named by its number
# of dragon kills and how many the list holds there. (The creature levels' links, under DATA, became their filter the
# same way.) The editors' Home links at the same address stay in This page.
DK_FILTERED = re.compile(r'\A(?:Weapons|Armor) for ([0-9]+) DKs?\Z')
# Links maintenance task 15 renamed in place, at the same address and with the same key (Jim's brief: the staff's own
# section in moderation is named Staff chat, the page it is on since task 14).
RENAMED = {('moderate.php?area=superuser', 'Grotto'): 'Staff chat',
           # Maintenance task 17 (Jim's brief: the title editor's "Reset Users Titles" in plain words; it asks first).
           ('titleedit.php?op=reset', 'Reset Users Titles'): 'Give players the titles of their dragon kills',
           # Maintenance task 18 (Jim's brief: Stats' choices named as the rest of the game names them; Jim chose "Top
           # referring players" on 2026-12-04, as that view lists the players who referred others). Same addresses.
           ('stats.php?op=referers', 'Top Referers'): 'Top referring players',
           ('stats.php?op=graph', 'Logon Graph'): 'Last sign-ins by day',
           # Maintenance task 20 (Jim's brief: Referring sites' sort links become a control on the page): the chips at
           # the addresses the links had, named for the order each shows.
           ('referers.php?sort=count+DESC', 'Sort by Count'): 'Most visits first',
           ('referers.php?sort=uri', 'Sort by URL'): 'By site and address',
           ('referers.php?sort=last+DESC', 'Sort by Time'): 'Most recently seen first'}
# Maintenance task 20 (Jim's brief: Dag's view links become a control on the page): View All, View Open and View Closed
# Bounties, at the addresses b2780d0's links had, are the chips of the bounty lists' Show control on every page of Dag's
# Bounty Lists.
DAG_VIEWS = re.compile(r'\Arunmodule\.php\?module=dag&manage=true&op=viewbounties&type=[123]&sort=1&dir=1&admin=true\Z')

ITEM = (r'<a href="(?P<href>[^"]*)"(?P<pre>[^>]*?)class="rz-navitem nav"(?P<post>[^>]*)><span class="rz-key" aria-hidden="true">'
        r'(?P<key>[^<]*)</span><span class="rz-navlabel">(?P<label>.*?)</span></a>')
STAFFNAV = re.compile(r'<h2 class="rz-staffnav-head">(?P<head>.*?)</h2>|<h3 class="rz-staffnav-sub">(?P<sub>.*?)</h3>|' + ITEM, re.S)
NEWDAY = re.compile(r'<span class="rz-newday">(Next new day in [0-9]+h [0-9]+m)</span>')
PAGEGEN = re.compile(r'<span class="rz-pagegen">(Page gen: [0-9.]+s / [0-9]+ queries \([0-9.]+s\), Ave: [0-9.]+s - [0-9.]+/[0-9.]+)</span>')


# The pages that answer in staff/ (src/Http/PageAddress.php STAFF_PAGES): every script of STAFF but the two that stay in the
# game's folder (the Loot Editor, which the game does not ship, and runmodule.php).
STAFF_FOLDER = STAFF - {'looteditor.php', 'runmodule.php'}


def page_part(link):
    """A link's page: what comes before its query or fragment."""
    return re.split(r'[?#]', link, maxsplit=1)[0]


def staff_address(key):
    """The address a browser is sent to for a page named by its key: a staff page's gets its folder, any other is as it is."""
    return 'staff/' + key if page_part(key) in STAFF_FOLDER else key


def check_address(test, href, address):
    """A page links to a staff page by its address in staff/, never by its old bare name (`address` is the page's key or its
    address)."""
    test.assertEqual(page_part(staff_address(normal(address))), page_part(html.unescape(href)), href)


def normal(href, ids=None, folder=False):
    """A link's address as the tests compare it: entities decoded, a staff page's folder taken off (the page's key; with
    `folder` it stays, the address as the page links it), the game's c= counter dropped (also inside a ret= address, which
    carries the page it came from), and the ids of the class's own rows named: `ids` maps a parameter to {value: name} ('id'
    only on viewpetition.php)."""
    href = html.unescape(href)
    script, _, query = href.partition('?')
    # A ret= address is the request the page was made for: root-relative from a staff page (/staff/viewpetition.php?...).
    inside = re.fullmatch(r'(/?)staff/(.*)', script)
    if not folder and inside and page_part(inside[2]) in STAFF_FOLDER: script = inside[1] + inside[2]
    parts = []
    for part in query.split('&') if query else []:
        name, equals, value = part.partition('=')
        if name == 'c' and re.fullmatch(r'[0-9]+-[0-9]{6}', value):
            continue
        if name == 'ret' and value:
            value = urllib.parse.quote(normal(urllib.parse.unquote_plus(value), ids, folder), safe='')
        elif ids and (name != 'id' or script.endswith('viewpetition.php')) and value in ids.get(name, {}):
            value = ids[name][value]
        parts.append(name + equals + value)
    return script + ('?' + '&'.join(parts) if parts else '')


def unfolded(href):
    """A link or a filter chip as the page shows it, with a staff page's folder taken off: the page's key."""
    return re.sub(r'^staff/(?=[a-z]+\.php)', '', html.unescape(href))


def page_address(href, ids=None):
    """A link as the page shows it: normal() with a staff page's folder kept, for tests that compare addresses."""
    return normal(href, ids, folder=True)


def kind(address):
    """The kind of page an address opens: its script and its parameters' names, with the values that choose a view."""
    script, _, query = address.partition('?')
    names = []
    for part in query.split('&') if query else []:
        name, _, value = part.partition('=')
        names.append(f'{name}={value}' if name in KEEP or (name == 'module' and script == 'runmodule.php') else name)
    return script + '?' + '&'.join(sorted(names))


def follows(address):
    """Whether the crawl presses a link: a staff page's view, never an action, and never another row's page."""
    script = address.split('?')[0]
    if script not in STAFF or SKIP.search(address) or OTHER_ROW.search(address):
        return False
    return script != 'runmodule.php' or 'admin=true' in address or 'manage=true' in address


def section(body, start):
    """The markup of the element that opens with `start` up to its own </nav>, or ''."""
    at = body.find(start)
    return '' if at < 0 else body[at:body.index('</nav>', at) + len('</nav>')]


def items(markup, ids=None):
    """The navigation links in `markup`, in order: {address, href, key, label, current, popup}."""
    return [{'address': normal(m['href'], ids), 'href': html.unescape(m['href']), 'key': m['key'], 'label': text(m['label']).strip(),
             'current': 'aria-current="page"' in m['post'], 'popup': 'data-rz-popup' in m['post']}
            for m in re.finditer(ITEM, markup, re.S)]


def staff_nav(body, ids=None):
    """The shell's navigation: [(group, sub, label, address, key, current)] in order."""
    markup = section(body, '<nav class="rz-staffnav"')
    # Back to the game is in its own block after the groups (a translator's T link before it).
    back = markup.find('<div class="rz-staffnav-back">')
    group, sub, found = None, None, []
    for m in STAFFNAV.finditer(markup):
        if m['head'] is not None:
            group, sub = text(m['head']).strip(), None
        elif m['sub'] is not None:
            sub = text(m['sub']).strip()
        else:
            last = 0 <= back < m.start()
            found.append((None if last else group, None if last else sub, text(m['label']).strip(), normal(m['href'], ids), m['key'],
                          'aria-current="page"' in m['post']))
    return found


def page_links(body, ids=None):
    """The page's own links, in its This page section."""
    return items(section(body, '<nav class="rz-pagenav"'), ids)


def keeps_keys(recorded, found, menu):
    """Whether a page's own links have the keys b2780d0 gave them, as the game now gives them (maintenance task 100, issue
    #142): the staff menu's keys are fixed, held before the page's links are built, so a link that asked for one of them has
    another key of its label, or none, and so can the links after it (each takes the first key still free). `recorded`,
    `found`: the keys of the page's links, in order; `menu`: the page's menu keys. A page that asked for none of the menu's
    keys has every key as recorded; one that did has none of the menu's."""
    recorded, found = [key.lower() for key in recorded], [key.lower() for key in found]
    if not set(recorded) & menu:
        return recorded == found
    return not set(found) & menu


def all_links(body, ids=None):
    """Every navigation link on the page (the shell's, the page's, the game's), in order."""
    return items(body, ids)


def title(body):
    found = re.search(r'<h1 class="rz-title">(.*?)</h1>', body, re.S)
    return text(found.group(1)).strip() if found else None


def footer(body):
    """The page's footer, its two lines that change with every request (the time to the next new day, the page
    generation time) checked and replaced by their names."""
    found = re.findall(r'<footer class="rz-footer">.*?</footer>', body, re.S)
    if len(found) != 1:
        return None
    part = found[0]
    if len(NEWDAY.findall(part)) != 1 or len(PAGEGEN.findall(part)) != 1:
        return None
    return PAGEGEN.sub('<span class="rz-pagegen">{pagegen}</span>', NEWDAY.sub('<span class="rz-newday">{newday}</span>', part))


class StaffShellHttpTests(game_clock.ClockPinned):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-staff-shell-')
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
            cls.db = subprocess.Popen([cls.php, '-r', DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            admin_flags = int(cls.query('SELECT superuser FROM accounts WHERE login=?', [FIXTURE_ADMIN])[0]['superuser'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: row['active'] for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?,?)', list(MODULES))}
            cls.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', list(MODULES))
            cls.accounts = {}
            for login, flags in ((ADMIN, admin_flags), (MODERATOR, cls.flags['SU_EDIT_COMMENTS']), (PLAYER, 0),
                                 (TRANSLATOR, cls.flags['SU_IS_TRANSLATOR'])):
                cls.accounts[login] = cls.make_account(login, flags)
            cls.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,NOW(),0,?,'','192.0.2.13',?)",
                      [cls.accounts[PLAYER], "[charname] StaffShellPlayer\n[email] staffshellplayer@example.org\n[description] I am lost.", 'shell'])
            cls.petition = int(cls.query('SELECT LAST_INSERT_ID() AS id')[0]['id'])
            cls.ids = {name: {str(cls.accounts[login]): '{' + role + '}' for login, role in ((ADMIN, 'admin'), (MODERATOR, 'moderator'), (PLAYER, 'player'),
                                                                                         (TRANSLATOR, 'translator'))}
                       for name in ('userid', 'char', 'acctid')}
            cls.ids['id'] = cls.ids['returnpetition'] = {str(cls.petition): '{petition}'}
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
                statements = [('DELETE FROM petitions WHERE petitionid=?', [getattr(cls, 'petition', 0)])]
                for acctid in getattr(cls, 'accounts', {}).values():
                    statements += [('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid]),
                                   ('DELETE FROM accounts_output WHERE acctid=?', [acctid]), ('DELETE FROM accounts WHERE acctid=?', [acctid])]
                for name, active in getattr(cls, 'modules', {}).items():
                    statements.append(('UPDATE modules SET active=? WHERE modulename=?', [active, name]))
                for sql, parameters in statements:
                    cls.query(sql, parameters)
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
        # Nothing in the PHP error log.
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            lines = [line for line in log.read().splitlines() if line.strip()]
        self.assertEqual([], lines)

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT)))
        return php_output(result, 'php_eval')

    @classmethod
    def query(cls, sql, parameters=()):
        """One statement on the class's own connection (DB_LOOP): its rows."""
        cls.db.stdin.write(json.dumps([sql, list(parameters)]) + '\n')
        cls.db.stdin.flush()
        answer = json.loads(cls.db.stdout.readline() or '{"error": "the database helper stopped"}')
        if isinstance(answer, dict):
            raise AssertionError('Fixture query failed: ' + answer['error'])
        return answer

    @classmethod
    def make_account(cls, login, flags):
        """An account with PASSWORD, seen now (no new day waits), at the village: its acctid."""
        address = login.lower() + '@example.org'
        values = {'login': login, 'name': 'Farmboy ' + login, 'password': cls.hash, 'superuser': flags, 'emailaddress': address,
                  'emailverified': address, 'locked': 0, 'emailvalidation': '', 'lastip': '192.0.2.13', 'uniqueid': hashlib.md5(login.encode()).hexdigest(),
                  'regdate': '2026-12-01 00:00:00', 'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:0:{}',
                  'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': ''}
        cls.query('DELETE FROM accounts WHERE login=?', [login])
        columns = ','.join('`' + k + '`' for k in values)
        cls.query('INSERT INTO accounts (' + columns + ',laston,lasthit,lastmotd) VALUES (' + ','.join('?' * len(values)) + ',NOW(),NOW(),NOW())', list(values.values()))
        acctid = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        cls.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        return acctid

    def waiting(self):
        """The petitions nobody has read yet: the count the Petitions entry says."""
        return int(self.query('SELECT COUNT(*) AS n FROM petitions WHERE status=0')[0]['n'])

    def expected_nav(self, login):
        """The shell's navigation the account's flags allow: [(group, sub, label, address)] in order."""
        flags = int(self.query('SELECT superuser FROM accounts WHERE login=?', [login])[0]['superuser'])
        found = []
        for entry, group, label, address, flag in ENTRIES:
            if flag is not None and not flags & self.flags[flag]:
                continue
            if entry == 'loot' and not (ROOT / 'looteditor.php').exists():
                continue
            if entry == 'settings' and flags & self.flags['SU_EDIT_USERS']:
                found += [('World', 'Module editors', name, link) for name, link in MODULE_EDITORS]
            found.append((group, None, label.format(waiting=self.waiting()), address))
        return found

    def current(self, address):
        """The entry a staff page belongs to, by its address (lib/staff_shell.php, resurrection_staff_shell_current())."""
        script, _, query = address.partition('?')
        values = dict(urllib.parse.parse_qsl(query))
        op = values.get('op', '')
        if script == 'runmodule.php':
            return next(name for name, link in MODULE_EDITORS if f"module={values.get('module')}&" in link)
        if script == 'user.php':
            return 'Bans' if op in ('setupban', 'saveban', 'removeban', 'delban') else 'Accounts'
        if script == 'moderate.php':
            return 'Moderation audit' if op == 'audit' else 'Moderation'
        if script == 'configuration.php':
            return 'Web maintenance' if op.startswith('webcron') else 'Account mail' if op.startswith('accountmail') else 'Privacy policy' if op.startswith('privacy') else 'Game list' if op.startswith('gamelist') else 'Maintenance mode' if op.startswith('maintenance') else 'Settings'
        label = next(label for _, _, label, link, _ in ENTRIES if link == script)
        return label.format(waiting=self.waiting())

    def fixture(self, role):
        return json.loads(FIXTURE.read_text())['roles'][role]

    # The staff member's path ----------------------------------------------------------------------------------------

    def local(self, base, location):
        """A Location header, resolved against the page that sent it, as a path on this server."""
        origin = f'http://127.0.0.1:{self.port}/'
        absolute = urllib.parse.urljoin(origin + base, location)
        self.assertTrue(absolute.startswith(origin), absolute)
        return absolute[len(origin):]

    def follow(self, browser, path, data=None):
        """The request, then every redirect by its Location header: [(path, status, headers, body)]."""
        hops = []
        while True:
            status, headers, body = browser.request(path, data)
            hops.append((path, status, headers, body))
            if status not in (301, 302, 303, 307, 308):
                self.assertNotRegex(body, ERROR, path)
                return hops
            self.assertLess(len(hops), 10, [hop[:2] for hop in hops])
            path, data = self.local(path, headers['Location']), None

    def form(self, body, action):
        forms = Forms()
        forms.feed(body)
        found = [fields for target, fields in forms.forms if target == action]
        self.assertEqual(1, len(found), f'one form posting to {action}')
        return dict(found[0])

    def link(self, body, address):
        """The page's own link to `address` (as normal() gives it), as the page offers it, or None."""
        hrefs = [html.unescape(h) for h in re.findall(r'<a [^>]*href="([^"]+)"', body)] + [html.unescape(h) for h in re.findall(r"<a [^>]*href='([^']+)'", body)]
        found = next((href for href in hrefs if normal(href, self.ids) == address), None)
        if found is not None:
            check_address(self, found, address)
        return found

    def press(self, browser, body, address):
        """Presses the page's link to `address`: the final page's (path, status, body)."""
        href = self.link(body, address)
        self.assertIsNotNone(href, f'no link to {address} on the page: ' + ', '.join(sorted({normal(h, self.ids) for h in re.findall(r'href="([^"]+)"', body)}))[:1500])
        hops = self.follow(browser, href)
        return hops[-1][0], hops[-1][1], hops[-1][3]

    def sign_in(self, login):
        """Signs `login` in through the home page's form, on to the village: (browser, village). The account starts each
        sign-in as a new one does, at the village with no kept page (an earlier test's last page is not replayed)."""
        # A game-day boundary can pass between the reset and the first hit (the game keeps four days a real day, at 00:00,
        # 06:00, 12:00 and 18:00 UTC, and a slow run crosses one): that hit begins a new day, whose page offers Continue as a
        # form, not a link to the village. The reset puts the last hit past the boundary, so the sign-in is begun again.
        acctid = self.accounts[login]
        for attempt in range(3):
            self.query("UPDATE accounts SET restorepage='village.php', allowednavs='a:0:{}', loggedin=0, laston=NOW(), lasthit=NOW() WHERE acctid=?", [acctid])
            self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
            browser = Browser(self.port)
            status, _, home = browser.request('home.php')
            self.assertEqual(200, status)
            hops = self.follow(browser, 'login.php', {**self.form(home, 'login.php'), 'name': login, 'password': PASSWORD})
            body = hops[-1][3]
            for _ in range(3):
                if re.search(r'href="forest\.php', body):
                    return browser, body
                if attempt < 2 and 'action="newday.php' in body:
                    break
                body = self.press(browser, body, 'village.php')[2]
            else:
                self.fail('the sign-in did not lead to the village: ' + text(body)[:500])

    def staff_home(self, login):
        """Signs a staff member in and presses the village's link to Staff home: (browser, village, Staff home)."""
        browser, village = self.sign_in(login)
        # The crawl opens other accounts' editors (from a petition); an account an earlier test signed in is still marked
        # logged in for a quarter of an hour, and its editor says so in a line the pages' error scan takes for a warning.
        others = [str(acctid) for name, acctid in self.accounts.items() if name != login]
        self.query('UPDATE accounts SET loggedin=0 WHERE acctid IN (' + ','.join(others) + ')')
        path, status, body = self.press(browser, village, 'superuser.php')
        self.assertEqual((200, 'staff/superuser.php'), (status, path.split('?')[0]))
        return browser, village, body

    def reach(self, browser, shown, path):
        """The page at `path` (the addresses pressed from Staff home), from the page shown: the deepest step of the path the
        page offers is pressed, then the rest; with none, Staff home first. (path, body) of the page reached."""
        shown_path, body = shown
        moved = []
        for step in path:
            step = MOVED.get(step, step)
            if not moved or moved[-1] != step:
                moved.append(step)
        path = moved
        if path == shown_path:
            return shown
        start = next((i for i in range(len(path) - 1, -1, -1) if self.link(body, path[i]) is not None), None)
        if start is None:
            if shown_path:
                _, status, body = self.press(browser, body, 'superuser.php')
                self.assertEqual(200, status)
            start = 0
        for step in path[start:]:
            _, status, body = self.press(browser, body, step)
            self.assertEqual(200, status, step)
        return path, body

    def crawl(self, browser, home):
        """Every staff page reached by links from Staff home, one of each kind(), in the order reached: {address: {'path',
        'title', 'navs': [[address, key, label], ...]}}. `home` is Staff home's body. Works on b2780d0 (the Grotto) and since."""
        pages = {}
        queue = collections.deque([('superuser.php', [])])
        kinds = {kind('superuser.php')}
        shown = ([], home)
        while queue:
            address, path = queue.popleft()
            shown = self.reach(browser, shown, path)
            body = shown[1]
            found = all_links(body, self.ids)
            pages[address] = {'path': path, 'title': title(body), 'navs': [[n['address'], n['key'], n['label']] for n in found if not n['popup']]}
            content = [normal(h, self.ids) for h in re.findall(r"<a [^>]*href=['\"](staff/viewpetition\.php\?op=view&(?:amp;)?id=[0-9]+)['\"]", body)]
            for link in [n['address'] for n in found if not n['popup']] + content:
                if follows(link) and kind(link) not in kinds:
                    kinds.add(kind(link))
                    queue.append((link, path + [link]))
        return pages

    # Checks ---------------------------------------------------------------------------------------------------------

    def assertShell(self, body, login, address, village):
        """A staff page in the shell: the frame's marks, the account's entries with the page's own marked, the page titled as
        its entry, no character panel and no game navigation, and the footer a player page has."""
        where = address
        self.assertEqual(['rz-page rz-staff'], re.findall(r'<body class="([^"]*)">', body), where)
        self.assertEqual(1, body.count('<span class="rz-staffmark">Staff</span>'), where)
        self.assertIn('rz-control-mail', body, where)
        for absent in ('rz-control-motd', 'rz-control-petition', 'rz-petition-badges', 'rz-statsection', 'rz-statcard', 'rz-tabbar',
                       '<nav class="rz-nav"', 'rz-phonehead'):
            self.assertNotIn(absent, body, f'{where}: {absent}')
        self.assertRegex(body, r'<aside class="rz-character" id="rz-character" aria-label="Character">\s*<div class="rz-character-inner"></div>\s*</aside>', where)
        nav = staff_nav(body, self.ids)
        self.assertEqual(self.expected_nav(login), [entry[:4] for entry in nav], where)
        current = [entry[2] for entry in nav if entry[5]]
        self.assertEqual([self.current(address)], current, where)
        expected_title = 'Petitions' if current[0].startswith('Petitions, ') else current[0]
        # Maintenance task 14: Staff chat, Staff home's own page, is titled as itself.
        self.assertEqual(TITLES.get(address, expected_title), title(body), where)
        self.assertEqual(1, body.count('<details class="rz-staffmenu">'), where)
        self.assertNotIn('<details class="rz-staffmenu" open', body, where)
        self.assertIsNotNone(footer(village), 'the village has no footer')
        self.assertEqual(footer(village), footer(body), where)
        # No two links on the page share a hotkey.
        keys = [n['key'].lower() for n in all_links(body) if n['key']]
        self.assertEqual(sorted(set(keys)), sorted(keys), where)

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_every_staff_page_reached_from_staff_home_renders_in_the_shell(self):
        """TESTS 1: every page of MAINT8A's inventory an administrator reached by links at b2780d0, reached the same way
        now, is in the shell: no character panel, only the entries the account's flags allow, the page's own entry marked
        and its title, and the footer byte for byte a player page's (the time lines aside). The administrator lacks the
        translator flag, as the installer's does: a translator reaches the rest, Untranslated texts, the same way.
        Maintenance task 20 (TESTS 3): no page asks in the browser (data-rz-confirm, assets/ui/behaviors.js): a one-way
        staff action asks on a page from the server (test_staff_questions_http.py). At 5386b90 the content editors' Delete
        buttons, among others, asked in the browser."""
        browser, village, home = self.staff_home(ADMIN)
        pages = self.fixture('admin')
        self.assertGreater(len(pages), 50)
        shown = ([], home)
        for address, page in pages.items():
            shown = self.reach(browser, shown, page['path'])
            with self.subTest(page=address):
                self.assertShell(shown[1], ADMIN, address, village)
                self.assertNotIn('data-rz-confirm', shown[1])
        # The translator: Staff home, Untranslated texts and its namespace list, each reached by its links, in the shell.
        # The entries keep b2780d0's hotkeys for a translator (the Grotto's U?Untranslated Texts, M?Return to the Mundane;
        # Staff home takes G, Return to the Grotto's). Since maintenance task 14 Staff home's own link, Staff chat, is
        # reached too, and is in the shell with Staff home marked.
        browser, village, home = self.staff_home(TRANSLATOR)
        pages = self.crawl(browser, home)
        self.assertEqual(['superuser.php', 'untranslated.php', 'superuser.php?op=chat', 'untranslated.php?op=list'], list(pages))
        shown = ([], home)
        for address, page in pages.items():
            shown = self.reach(browser, shown, page['path'])
            with self.subTest(login=TRANSLATOR, page=address):
                self.assertShell(shown[1], TRANSLATOR, address, village)
                self.assertEqual({'superuser.php': 'g', 'untranslated.php': 'u', 'village.php': 'm'},
                                 {entry[3]: entry[4].lower() for entry in staff_nav(shown[1], self.ids)})

    def test_game_pages_keep_the_player_frame_and_staff_pages_refuse_a_player(self):
        """TESTS 2: a player's game page is the player frame, with nothing of the shell and no staff entry; the same game
        page for a staff member is the player frame too, with Staff home its way in; a player who sends a staff page's
        address, allowed past the navigation check, is refused."""
        player, village = self.sign_in(PLAYER)
        staff, staff_village = self.sign_in(MODERATOR)
        for login, body in ((PLAYER, village), (MODERATOR, staff_village)):
            with self.subTest(login=login):
                self.assertEqual(['rz-page'], re.findall(r'<body class="([^"]*)">', body))
                for present in ('<nav class="rz-nav" id="rz-nav" aria-label="Navigation">', 'rz-statsection', 'rz-tabbar',
                                'rz-control-motd', 'rz-control-petition', 'rz-control-mail'):
                    self.assertIn(present, body, present)
                for absent in ('rz-staffmark', 'rz-staffmenu', 'rz-staffnav', 'rz-pagenav'):
                    self.assertNotIn(absent, body, absent)
                self.assertIsNotNone(footer(body))
        # The player's links lead to no staff page; the staff member's village names the way in as the page is named.
        self.assertEqual([], [n['address'] for n in all_links(village, self.ids) if n['address'].split('?')[0] in STAFF])
        ways_in = [(n['address'], n['key'], n['label']) for n in all_links(staff_village, self.ids) if n['address'] in ('superuser.php', 'moderate.php')]
        self.assertEqual([('moderate.php', ',', 'Moderation'), ('superuser.php', 'X', 'Staff home')], ways_in)
        # Staff home, one press away, is the shell.
        path, status, home = self.press(staff, staff_village, 'superuser.php')
        self.assertShell(home, MODERATOR, 'superuser.php', staff_village)
        # The player is refused every staff page: each address allowed past the navigation check, as a tampered link would
        # be, so that what refuses is the page's own access check.
        acctid = self.accounts[PLAYER]
        for address in sorted({link for _, _, _, link, _ in ENTRIES if link.split('?')[0] in STAFF and (ROOT / staff_address(link).split('?')[0]).exists()}
                              | {link for _, link in MODULE_EDITORS}):
            with self.subTest(address=address):
                self.query('UPDATE accounts SET allowednavs=?, laston=NOW() WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(address), address), acctid])
                status, _, body = player.request(staff_address(address))
                self.assertEqual((403, 'This action is not authorized.'), (status, body))

    def test_every_game_page_offers_a_staff_member_the_superuser_links_and_no_other_page_does(self):
        """TESTS 2b (maintenance task 87, issue #96): the Superuser section was only on the village, the Shades and the
        news (a copy each). Now page_footer() adds it to every game page: a moderator, from the village, presses the way
        to six other game pages and finds Moderation and Staff home on each, the links of the account's flags and no New
        Day (it lacks that flag), in the game's own frame. A player finds none on any of them. A staff page is in
        the staff shell and has no Superuser section of its own.
        The unit tests (StaffGameNavTest) cover the fight, the event and the popup, which need a stored fight or event."""
        for address in ('news.php', 'list.php', 'hof.php', 'prefs.php', 'inn.php', 'clan.php'):
            with self.subTest(address=address, login=MODERATOR):
                staff, village = self.sign_in(MODERATOR)
                path, status, body = self.press(staff, village, address)
                self.assertEqual((200, address), (status, path.split('?')[0]))
                self.assertEqual(['rz-page'], re.findall(r'<body class="([^"]*)">', body))
                ways_in = [(n['address'], n['label']) for n in all_links(body, self.ids) if n['address'] in ('moderate.php', 'superuser.php', 'newday.php')]
                self.assertEqual([('moderate.php', 'Moderation'), ('superuser.php', 'Staff home')], ways_in)
            with self.subTest(address=address, login=PLAYER):
                player, village = self.sign_in(PLAYER)
                path, status, body = self.press(player, village, address)
                self.assertEqual((200, address), (status, path.split('?')[0]))
                self.assertEqual([], [n['address'] for n in all_links(body, self.ids) if n['address'] in ('moderate.php', 'superuser.php', 'newday.php')])
        # A staff page is in the shell, with no "Superuser" navigation heading of the game pages' kind.
        staff, village = self.sign_in(MODERATOR)
        path, status, body = self.press(staff, village, 'moderate.php')
        self.assertEqual(['rz-page rz-staff'], re.findall(r'<body class="([^"]*)">', body))
        self.assertNotIn('<h2 class="rz-navhead">Superuser</h2>', body)

    def test_a_moderator_sees_only_its_entries_and_is_refused_the_rest(self):
        """TESTS 3: an account with only the comment moderation flag sees Staff home, Moderation, Bios, Nasty words and
        Back to the game, each opening its page in the shell with the Grotto's hotkey of b2780d0, and is refused every other
        staff page, its address allowed past the navigation check."""
        browser, village, home = self.staff_home(MODERATOR)
        nav = staff_nav(home, self.ids)
        self.assertEqual([(None, None, 'Staff home', 'superuser.php'), ('Players', None, 'Moderation', 'moderate.php'),
                          ('Players', None, 'Bios', 'bios.php'), ('World', None, 'Nasty words', 'badword.php'),
                          (None, None, 'Back to the game', 'village.php')], [entry[:4] for entry in nav])
        # The Grotto's hotkeys at b2780d0, for the same addresses (Return to the Mundane is Back to the game, M); Staff home
        # takes G, the key of b2780d0's Return to the Grotto, which no entry here uses.
        grotto = {address: key.lower() for address, key, _ in self.fixture('moderator')['superuser.php']['navs']}
        self.assertEqual({**grotto, 'superuser.php': 'g'}, {entry[3]: entry[4].lower() for entry in nav})
        for _, _, label, address, _, _ in nav:
            with self.subTest(entry=label):
                path, status, body = self.press(browser, home, address)
                self.assertEqual(200, status)
                if address == 'village.php':
                    self.assertEqual(['rz-page'], re.findall(r'<body class="([^"]*)">', body))
                else:
                    self.assertShell(body, MODERATOR, address, village)
                # Back on Staff home for the next entry.
                path, status, home = self.press(browser, body, 'superuser.php')
                self.assertEqual(200, status)
        acctid = self.accounts[MODERATOR]
        allowed = {entry[3] for entry in nav}
        refused = sorted({link for _, _, _, link, _ in ENTRIES
                          if link.split('?')[0] in STAFF and (ROOT / staff_address(link).split('?')[0]).exists() and link not in allowed})
        self.assertGreater(len(refused), 15)
        for address in refused:
            with self.subTest(address=address):
                self.query('UPDATE accounts SET allowednavs=?, laston=NOW() WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(address), address), acctid])
                status, _, body = browser.request(staff_address(address))
                self.assertEqual((403, 'This action is not authorized.'), (status, body))

    def each_entry_from_each_page(self, groups):
        """TESTS 4: from the page of each entry in `groups`, every entry the page shows opens its own page (Back to the game
        the village, the Message of the day its page of the game) and an address the page does not offer is refused."""
        browser, village, home = self.staff_home(ADMIN)
        acctid = self.accounts[ADMIN]
        nav = staff_nav(home, self.ids)
        # Staff home is the page of no group; Back to the game leads out of the shell.
        pages = [entry for entry in nav if entry[0] in groups and entry[3] != 'village.php']
        self.assertTrue(pages)
        shown = home
        for _, _, label, address, _, _ in pages:
            if address == 'motd.php':
                continue
            path, status, shown = self.press(browser, shown, address)
            self.assertEqual(200, status)
            stored = self.query('SELECT allowednavs FROM accounts WHERE acctid=?', [acctid])[0]['allowednavs']
            entries = staff_nav(shown, self.ids)
            self.assertEqual(self.expected_nav(ADMIN), [entry[:4] for entry in entries], address)
            for _, _, target, link, _, _ in entries:
                with self.subTest(page=address, entry=target):
                    # The staff member's tab still shows the page: its kept navigation is what it stored. lasthit is
                    # now too, so a game day that begins during this long test does not send Back to the game to
                    # newday.php (it did once, in CI).
                    self.query('UPDATE accounts SET allowednavs=?, laston=NOW(), lasthit=NOW() WHERE acctid=?', [stored, acctid])
                    opened, status, body = self.press(browser, shown, link)
                    self.assertEqual(200, status)
                    if link == 'village.php':
                        self.assertEqual('village.php', opened.split('?')[0])
                        self.assertEqual(['rz-page'], re.findall(r'<body class="([^"]*)">', body))
                        self.assertIn('rz-statsection', body)
                    elif link == 'motd.php':
                        # A page of the game since maintenance task 99 (it was a pop-up window).
                        self.assertEqual('motd.php', opened.split('?')[0])
                        self.assertEqual(['rz-page'], re.findall(r'<body class="([^"]*)">', body))
                        self.assertEqual('Message of the day', title(body))
                    else:
                        self.assertEqual(staff_address(link).split('?')[0], opened.split('?')[0])
                        self.assertEqual(target, [entry[2] for entry in staff_nav(body, self.ids) if entry[5]][0])
            # A staff page's address this page does not offer: the navigation check refuses it (badnav.php shows the page
            # again). The first of these the page neither links nor allows.
            self.query('UPDATE accounts SET allowednavs=?, laston=NOW() WHERE acctid=?', [stored, acctid])
            missing = next(candidate for candidate in ('user.php?op=edit&userid=' + str(self.accounts[PLAYER]), 'titleedit.php?op=add', 'stats.php?op=graph')
                           if self.link(shown, normal(candidate, self.ids)) is None and '"' + candidate + '"' not in stored)
            status, headers, _ = browser.request(staff_address(missing))
            self.assertEqual((302, '/badnav.php'), (status, headers.get('Location')), address)  # root-relative from a staff page
            self.query('UPDATE accounts SET allowednavs=?, laston=NOW() WHERE acctid=?', [stored, acctid])

    def test_each_entry_opens_its_page_from_staff_home_and_the_players_pages(self):
        self.each_entry_from_each_page({None, 'Players'})

    def test_each_entry_opens_its_page_from_the_world_pages(self):
        self.each_entry_from_each_page({'World'})

    def test_each_entry_opens_its_page_from_the_game_and_records_pages(self):
        self.each_entry_from_each_page({'Game', 'Records'})

    def test_every_link_a_staff_page_offered_at_b2780d0_stays_on_it(self):
        """TESTS 5: on every page of the record, for an administrator and a moderator, every link b2780d0 offered is there at
        the same address: the page's own in its This page section (the bans list's spans in its filter since maintenance task
        15, the weapon and armor editors' dragon kill links in theirs since task 16, and moderation's Grotto as Staff chat),
        Return to the Grotto and Return to the Mundane as Staff home and Back to the game, the Grotto's as the shell's
        entries. Each keeps its hotkey wherever the page's links are those of the record (the same rows behind them, less
        the links moved into its filter); Return to the Grotto's G goes to Staff home where no entry uses it."""
        for login, role in ((ADMIN, 'admin'), (MODERATOR, 'moderator')):
            browser, village, home = self.staff_home(login)
            pages = self.fixture(role)
            compared = 0
            shown = ([], home)
            for address, page in pages.items():
                shown = self.reach(browser, shown, page['path'])
                body = shown[1]
                # Hotkeys are compared as the game reads them, in either case (assets/ui/keys.js): a shell entry shows the
                # Grotto's key in capitals where its new name lacks the letter.
                entries = {entry[3]: entry[4].lower() for entry in staff_nav(body, self.ids)}
                own = [n for n in page_links(body, self.ids) if n['address'] not in ADDED_AFTER_THE_RECORD]
                # Links moved into the page's filter (below) are compared as its chips, not as This page's.
                mine = [[n[0], n[1].lower(), RENAMED.get((n[0], n[2]), n[2])] for n in page['navs']
                        if (n[0], n[2]) not in FOLDED and not FILTERED.match(n[0]) and not DK_FILTERED.match(n[2]) and address != 'superuser.php'
                        and not REMOVED_AFTER_THE_RECORD.search(n[0])]
                # The menu's keys on this page (maintenance task 100): a link of the page never has one of them.
                menu = {entry[4].lower() for entry in staff_nav(body, self.ids) if entry[4]}
                same = [[n['address'], n['label']] for n in own] == [[n[0], n[2]] for n in mine]
                compared += same
                with self.subTest(role=role, page=address):
                    if same:
                        self.assertTrue(keeps_keys([n[1] for n in mine], [n['key'] for n in own], menu),
                                        f'{[n[1] for n in mine]} became {[n["key"] for n in own]}, menu {sorted(menu)}')
                    self.assertFalse(menu & {n['key'].lower() for n in own if n['key']}, address)
                    for link, key, label in page['navs']:
                        if address == 'superuser.php' or (link, label) in FOLDED:
                            # A Grotto link, or a link superusernav() added: the shell's entry at that address.
                            self.assertIn(link, entries, label)
                            if (link, label) != ('superuser.php', 'Return to the Grotto'):
                                self.assertEqual(key.lower(), entries[link], label)
                            elif 'modules.php' not in entries:
                                self.assertEqual('g', entries[link])
                            continue
                        if DATA.match(link) or REMOVED_AFTER_THE_RECORD.search(link):
                            continue
                        if FILTERED.match(link):
                            chips = [(unfolded(href), html.unescape(name)) for href, name in CHIP.findall(body)]
                            self.assertIn(FILTER_ALL.get(link, (link, RENAMED.get((link, label), label))), chips, f'{label} ({link}) is not in the page\'s filter')
                            continue
                        if DK_FILTERED.match(label):
                            chips = [(unfolded(href), html.unescape(name).split(' ')[0]) for href, name in CHIP.findall(body)]
                            self.assertIn((link, DK_FILTERED.match(label).group(1)), chips, f'{label} ({link}) is not in the page\'s filter')
                            continue
                        # Two links can share an address (Weapon Editor Home and Weapons for 0 DKs): the one with the label.
                        label = RENAMED.get((link, label), label)
                        found = [n for n in own if n['address'] == link and n['label'] == label] or [n for n in own if n['address'] == link]
                        self.assertTrue(found, f'{label} ({link}) is not in This page')
            # The record's pages hold the same rows nearly everywhere: on most of them every hotkey was compared.
            self.assertGreater(compared, 0.75 * len(pages), role)

    def test_each_entry_has_the_same_key_on_every_staff_page(self):
        """Maintenance task 100 (issue #142): the staff menu's letters are fixed. On every page of the record, for an
        administrator and a moderator, each entry of the side navigation shows the same key as on every other page (or none
        on every other page), and no key is on two links of a page. The pages of the report: the Masters, Weapons, Armor,
        Mounts and Companions editors, whose own links asked for letters the menu's entries had (Armor's R, for one, went
        missing on the Masters page at 6ce8341, where the page's links took their keys before the menu's entries did)."""
        report = ('masters.php', 'weaponeditor.php', 'armoreditor.php', 'mounts.php', 'companions.php')
        for login, role in ((ADMIN, 'admin'), (MODERATOR, 'moderator')):
            browser, village, home = self.staff_home(login)
            pages = self.fixture(role)
            seen = {}
            visited = []
            shown = ([], home)
            for address, page in pages.items():
                shown = self.reach(browser, shown, page['path'])
                body = shown[1]
                visited.append(address)
                with self.subTest(role=role, page=address):
                    keys = [n['key'].lower() for n in all_links(body, self.ids) if n['key']]
                    self.assertEqual(sorted(set(keys)), sorted(keys), 'a key is on two links of the page')
                    for entry in staff_nav(body, self.ids):
                        seen.setdefault(entry[3], {}).setdefault(entry[4].lower(), []).append(address)
            if role == 'admin':
                self.assertTrue(set(report) <= set(visited), set(report) - set(visited))
            for entry, found in seen.items():
                with self.subTest(role=role, entry=entry):
                    self.assertEqual(1, len(found), f'{entry} shows more than one key from page to page: ' + str({k: v[:3] for k, v in found.items()}))
            if role == 'admin':
                # The entries of the report have a key each, on all their pages: Masters, Weapons, Armor and Mounts.
                for entry in report[:4]:
                    self.assertNotIn('', seen[entry], entry)

    def test_module_admin_pages_render_in_the_shell_with_their_own_links(self):
        """TESTS 7: Dag's bounty lists and the drink editor, the module admin pages that call superusernav(), are entries
        under World's Module editors and render in the shell, their own links in This page with b2780d0's hotkeys. Since
        maintenance task 20 Dag's three view links are its Show control's chips, at the same addresses."""
        browser, village, home = self.staff_home(ADMIN)
        recorded = self.fixture('admin')
        body = home
        for name, link in MODULE_EDITORS:
            with self.subTest(module=name):
                self.assertIn(('World', 'Module editors', name, link), [entry[:4] for entry in staff_nav(body, self.ids)])
                path, status, body = self.press(browser, body, link)
                self.assertEqual(200, status)
                self.assertShell(body, ADMIN, link, village)
                own = [[n['address'], n['key'], n['label']] for n in page_links(body, self.ids)]
                self.assertTrue(own)
                wanted = [n for n in recorded[link]['navs'] if (n[0], n[2]) not in FOLDED and not DAG_VIEWS.match(n[0])]
                self.assertEqual([[n[0], n[2]] for n in wanted], [[n[0], n[2]] for n in own])
                # Their keys are b2780d0's, but for one the menu has (maintenance task 100: Refresh List's R is Armor's).
                menu = {entry[4].lower() for entry in staff_nav(body, self.ids) if entry[4]}
                self.assertTrue(keeps_keys([n[1] for n in wanted], [n[1] for n in own], menu),
                                f'{[n[1] for n in wanted]} became {[n[1] for n in own]}, menu {sorted(menu)}')
                chips = [unfolded(href) for href, _ in CHIP.findall(body)]
                for address, key, label in recorded[link]['navs']:
                    if DAG_VIEWS.match(address):
                        self.assertIn(address, chips, label)


# The class's database connection: one PHP process that runs each JSON line [sql, parameters] it is sent and answers with
# the rows as one JSON line ({"error": ...} on a failure), on the game's own database layer and configuration file.
# One line of JSON in, one line of JSON out: the rows, or {"error": message}. Any PHP message is an error that names it
# (maintenance task 22f: on CI's PHP, display_errors=1, a message would otherwise be printed before the answer's line).
DB_LOOP = r"""
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');
    db_connect($DB_HOST, $DB_USER, $DB_PASS); db_select_db($DB_NAME);
} catch (Throwable $error) {
    echo json_encode(['error' => 'the database helper could not start: ' . $error->getMessage()]), "\n";
    exit(1);
}
while (($line = fgets(STDIN)) !== false) {
    try {
        [$sql, $parameters] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $rows = db_query($sql, true, $parameters);
        echo json_encode(is_array($rows) ? $rows : [], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
    } catch (Throwable $error) {
        echo json_encode(['error' => $error->getMessage()]), "\n";
    }
}
"""


if __name__ == '__main__':
    unittest.main()
