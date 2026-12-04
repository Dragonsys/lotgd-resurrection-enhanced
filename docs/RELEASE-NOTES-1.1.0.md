# Release notes: Legend of the Green Dragon - Resurrection 1.1.0

**Draft** (started in maintenance task 2, 2026-11-30, as the notes for `1.0.1`; moved here in maintenance task 4).
`1.1.0` is the release after `1.0.0`: Jim's decision of 2026-11-30 reopened the project for it, and there is no
`1.0.1`. It holds the fixes made since `1.0.0` and only the tasks Jim names (`ROADMAP.md`, "1.1.0"), with no new
gameplay or art. Its version commits are later tasks, which finish this page: the date, what the later tasks change,
and the release itself. Each change is recorded in full in `docs/CHANGES-FROM-1.1.2.md`. Read with the 1.0.0 notes,
`docs/RELEASE-NOTES-1.0.0.md`: everything there still holds unless this page says otherwise.

The first test build, `1.1.0-rc.1`, was made from this page in maintenance task 9 (2026-12-01), with maintenance tasks
2 to 7 and before the admin area overhaul: its notes are `docs/RELEASE-NOTES-1.1.0-rc.1.md`. Jim cut it on 2026-12-01,
and his server test of it passed the same day, on PHP 8.4 with MariaDB 10.11. Before `1.1.0` (Jim's decision of
2026-12-01), SMTP mail is tested against a real mail service, and the update check's daily result is seen on a server.
The update check's was seen on Jim's server on 2026-12-02 (maintenance task 12), and SMTP was tested on a real mail
service on 2026-12-04, on `1.1.0-rc.2` (below).

The second test build, `1.1.0-rc.2`, was made from this page in maintenance task 18 (2026-12-04), with maintenance
tasks 10 to 18, the admin area overhaul among them: its notes are `docs/RELEASE-NOTES-1.1.0-rc.2.md`. Jim cut it on
2026-12-04, and his server test of it passed the same day, upgraded from `1.1.0-rc.1` on PHP 8.4 with MariaDB 10.11.
On that server he tested SMTP through a real mail service (a relay on port 587 with STARTTLS): the test mail arrived
with SPF, DKIM and DMARC passing, and account mail's confirmation, verification and password recovery all worked. The
test found that the mail's From header carried only the address, with no name beside it.

The third test build, `1.1.0-rc.3`, was made from this page in maintenance task 19 (2026-12-04), with the sender name
that test asked for (Jim's decision of 2026-12-04): its notes are `docs/RELEASE-NOTES-1.1.0-rc.3.md`. It is cut on
Jim's go, for his retest of one test mail's From header before `1.1.0`.

## What changed since 1.0.0

### The sender name in mail (maintenance task 19)

- **Every mail the game sends names its sender,** beside the address: `From: "Legend of the Green Dragon"
  <game@example.org>`, where it sent the address alone (`From: game@example.org`), as 1.1.2 did. A mail program shows
  the name in the inbox in place of the bare address. It holds for both transports, PHP's `mail()` and SMTP, and for
  every mail: account mail (the test mail, address confirmation, verification and password recovery), the new-mail
  notices, the character expiry warning and the petition mail.
- **The name is a setting,** "Sender name for game mail" (`mailfromname`), in Settings, Server and mail, under Sender
  address for game mail, with its help. Its default is "Legend of the Green Dragon"; a blank name sends the address
  alone, exactly as before. It takes at most 64 characters on one line: a save refuses a line break or any other
  control character, and a refused value comes back with the other changes kept, nothing stored. A name outside plain
  ASCII (accents, other scripts) is sent as RFC 2047 encoded words, so every mail program shows it as written.
- **What stays the same:** the address itself (Sender address for game mail, `gameadminemail`), the checks on it
  (account mail refuses the shipped default), and the SMTP envelope's sender (`MAIL FROM`), which stays the bare
  address. A line break in the name, an address or the subject still sends nothing.
- **Upgrade step `0010-mail-from-name`** stores the default name on an upgraded install where no name is stored; a
  stored name is kept. A fresh install stores it itself.

### Bulk module actions ask first, referring sites over https, and the host's lists (maintenance task 18)

- **The Modules list's bulk Deactivate and Uninstall ask first,** on a page from the server, as each row's buttons do
  since maintenance task 17: the page names every module chosen and, for Uninstall, what each loses for good, with
  counts. Nothing changes until its button is pressed, and with JavaScript off it still asks (it asked only in the
  browser, which a page with scripts off skips). The answer carries one new hidden form field, `confirmed`; every
  address, action, other field and token is as before.
- **Referring sites records visitors who come from an `https://` page,** as it recorded those from `http://` pages: 1.1.2
  recorded only `http://`, so on today's web the list stayed nearly empty. Both are grouped by their site, and Rebuild
  Sites reads both. A link from the game's own site is still not recorded. What a browser sends from another site is
  usually only that site's address, not the page (Known issues).
- **Stats' choices are named in plain words:** Totals and averages, Top referring players (the players who referred
  others) and Last sign-ins by day, in place of "Totals & Averages", "Top Referers" and "Logon Graph". The addresses are
  the same.
- **The game log gives each entry's age in words,** as Referring sites does: "(3 hours 5 minutes ago)", in place of
  "(3h5m)".
- **The drinks module's preference says "Drunkenness"** (it said "Drunkeness"), as the Drink Editor does since
  maintenance task 17. The stored key is unchanged.
- **The fresh install's default settings name `instantexp` once.** 1.1.2's list named it twice, both `0`, so the
  install stored the same row either way; nothing it stores changes.
- **Local play starts with the update check off** (`docs/MODERN-INSTALLATION.md`, "Play locally"): its scheduler has no
  route out, so the daily check could only fail. Settings can turn it on.
- **For hosts, the host guide holds the host checklist** (section 14): what each host completes on their own server
  before a public game, with the Strict-Transport-Security header, which the three sample rule files now send, and the
  database privileges that install, upgrade and play need. Section 15 lists the personal data the game keeps, where,
  for how long and what removes it; section 16 says which flag opens each staff page and what each records. The
  project's own gates are in `docs/SECURITY-STATUS.md` (Status, below).
- **What stays the same:** every address, action, form field and token but the one above, and who may open each page.
  Nothing in the database changes, and no upgrade step runs.

### Modules, the game log, stats, referring sites and the translator (maintenance task 17)

- **Modules opens on every installed module,** active and inactive, in one list grouped by category, in place of the
  modules not installed. Each category and "Not installed" is a choice of one filter on the page, naming how many
  modules it holds ("Forest (1 module)"). Each row's actions are named buttons: Deactivate, Activate, Reinstall,
  Uninstall, Settings.
- **Deactivate and Uninstall ask first.** Uninstall's question says exactly what is deleted for good, with counts: the
  module's settings, every player's preferences for it, its preferences on mounts and other things, its hooks, and
  what its own uninstall step does (Dag's deletes every bounty; a race module makes its players choose a race again; a
  specialty module clears that specialty). It cannot be undone; Deactivate keeps everything.
- **A module's settings page names the module and links back to Modules.** On Settings, Web maintenance, Account mail
  and every module's settings page, the module settings are one closed "Module settings (N)" list in This page; the
  Settings page no longer lists them twice.
- **The game log has a filter by category, a find in the entries' text and a date range,** which work together, 50
  entries a page. Its old addresses still work. An entry no account wrote says "The game", and one by an account
  deleted since says so, in place of "( )". Character expiry's line in the game log reads in plain words from now on
  ("Deleted 3 expired accounts: ..."); lines already stored stay as they are.
- **Stats reads in units** ("28.1 seconds", "6.28 MB") in place of "0d0h0m28.1s" and bytes; its three views are a
  filter on the page, the totals being the page itself, so the totals are no longer two entries; the sign-in list has
  named columns and a caption.
- **Referring sites gives each age in words** ("2 days 7 hours ago"), says what Rebuild Sites does, and Rebuild Sites
  asks first.
- **The translator's T links show only when turned on,** with a switch on Untranslated texts and on a translator's Staff
  home; it is off at each sign-in and stays on until you turn it off or sign out. A translator's Staff home names what
  the flag opens. Untranslated texts says plainly when nothing waits, and that the game ships in English.
- **Settings:** a setting refused only because of its pair is laid out as the edited one, and the setup checklist's
  links are large enough to tap on a phone.
- **Plainer text:** the drink editor says "Drunkenness"; the Message of the day's add forms end with "Back to the
  Message of the day"; the title editor's "Reset Users Titles" is "Give players the titles of their dragon kills" and
  asks first; the mount form loses a stray "Mount Editor:" line.
- **What stays the same:** every address, action, form field and token, and who may open each page. Nothing in the
  database changes, and no upgrade step runs.

### The World pages: creatures, equipment, mounts and the other editors (maintenance task 16)

- **Every World list is a table you can read on a phone,** as the players' pages became in task 15: Creatures,
  Masters, Weapons, Armor, Mounts, Companions, Titles, Taunts, Dag's bounty lists and the Drink Editor. Each has a
  caption saying what it holds and in what order, named columns, and one Actions column of named buttons (Edit,
  Delete, Activate, Deactivate, Give, Take, Close) in place of bracketed links. Every Delete asks first. Each page's
  title is its name in the staff navigation.
- **Creatures' levels and the weapon and armor dragon kills are one filter on the page,** each choice naming how many
  rows it holds, in place of a column of links in the navigation. Their old addresses still work. The creature search
  says what it searches.
- **The Masters and Taunts help names the pronoun codes the right way round:** `%s` gives him or her, `%o` gives he or
  she, as the game has always substituted them; 1.1.2's help had the two names swapped. The codes, and every taunt and
  speech already written, are unchanged.
- **The mount and companion editors offer only places this game has** for Availability: the village and everywhere. The
  Human and Dwarf race modules offered their villages, Romar and Qexelcrag, which only the Cities module (not part of
  this game) makes places, so a mount or companion placed there could be found nowhere. One already stored at such a
  place says "Available nowhere", naming the place, in the editor and the list, and keeps it until you choose another.
- **The mount form is grouped under headings,** and "Player is invulnerable" is a Yes or No choice in place of a 1 or 0
  to type; saving without a change stores exactly what was stored. The companion form is grouped the same way.
- **The mount list names each mount's owners,** the first five, each a link to the account, and how many more.
- **A mount or companion in use says "Deactivate first to delete"** where its Delete would be.
- **The Drink Editor says "Hard alcohol"** (it said "Hard Alchohol?"), and deleting a drink asks first again.
- **Nasty words** keeps both lists closed until you open one, each naming how many words it holds, and has a Find that
  shows only the words holding what you type; both work without JavaScript. Its note names the setting that turns the
  filter on, as Settings names it, with a link to it.
- **Moderation:** Delete checked and ban is refused when its reason box is emptied (nothing is deleted and nobody is
  banned). A place's own page shows 25 comments a page, as the overview. Each comment names its place as the game
  does ("Dark Horse Tavern"), not by its internal key ("darkhorse"). The buttons are "Delete checked comments" and, in
  the audit, "Restore".
- **Plainer names:** an account's third button is "Allow sign-in without confirmation" (it was "Mark Email As Valid":
  it lets the player sign in without confirming the address, and does not mark it confirmed); Add a ban says when an
  account has no browser ID, and heads the IP list "Accounts with a similar IP address"; the Message of the day window
  is titled so, with "Add a message" and "Add a poll" buttons; Staff home says "Marked In progress."
- **What stays the same:** every address, action, form field and token, and who may open each page. Nothing in the
  database changes.

### Accounts, bans, petitions and moderation (maintenance task 15)

- **Every list is a table you can read on a phone.** Accounts, Bans, Petitions and the moderation audit each have a
  caption saying what the list holds and in what order, named columns, and one Actions column of named buttons and
  links ("Edit", "Lift ban", "Set status"). On a phone each row is a card with every value labelled, nothing is wider
  than the screen, and every button and link is a 44px target.
- **Accounts opens on every account, most recently on first,** 50 to a page, in place of the first 100 by account ID.
  A search pages through every match, in place of "Too many results found". The search box is on the list only; an
  account's other pages link back to it. A sort keeps the search and the page.
- **An account's page explains its buttons:** Grant New Day, Fix Broken Navs and Mark Email As Valid (since maintenance
  task 16, Allow sign-in without confirmation) each have a line saying what they do, and the third asks first. Last Page Viewed shows only when there is a page.
- **The flags are named by what they open,** in the staff navigation's groups. Two flags that open nothing leave the
  tab, Edit Riddles and See PHP Notices, as Manage Payment Log and View source code did before 1.0.0 (Edit Items, which
  opens only a loot editor that does not ship, was never on it). A save never changes a flag the page does not offer, and who may grant a flag is unchanged: a flag you hold,
  or one anyone may set, or any flag for a megauser. Every flag, with its 1.1.2 name, is in `docs/MAINT15-20261203.md`.
- **Bans opens on every ban in force,** soonest ending first and permanent last, by the rule sign-in uses: a ban holds
  through the whole of its end date. It opened on the bans ending within 2 weeks, hiding permanent and longer ones.
  The spans (1 week to 4 years) are one filter over the list, All first, and their old addresses still work. Staff
  home's "Bans ending in the next 7 days" counts by the same rule, so a ban ending today counts.
- **Affects names the accounts a ban matches,** each a link to its account: the first five, and a count of the rest.
  It was a "Click to show users" link.
- **Lift ban asks first.**
- **Add a ban has no default reason** (Jim's decision of 2026-12-03; it was "Don't mess with me."), and a ban without
  one is refused, with what you typed kept. The default length stays 14 days, and 0 days (permanent) asks first. The
  page says plainly what an IP ban and an ID ban catch, and the similar accounts are labelled tables.
- **Petitions name their statuses in words:** Top level, Escalated, Unhandled, In progress, Bug or suggestion,
  Awaiting points, Informational and Closed, in place of coloured names and single letters decoded by a key. Every
  status can be set from the list and from a petition's page, and Close asks first. Under the list, each status has a
  plain line on what it is for.
- **A petition's page shows what was sent as labelled fields** (Character name, Email address, Description and the
  rest), each as text: a petition holding markup shows it, never runs it.
- **The petition counts in the header name each status** in words, beside its number.
- **Moderation:**
  - A comment's Ban link carries the comment into the ban form's reason as plain text, escaped once. It carried it
    escaped twice (`&amp;lt;EMB&amp;gt;` for a clan tag `<EMB>`), and a ban saved from it stored it so.
  - **Delete checked and ban (3 days)** gives the reason "Banned for 3 days for comments that broke the game's rules."
    when you write none (Jim's decision of 2026-12-03; it was "Banned for comments you posted.") and asks a plain
    question first.
  - The overview shows 25 comments a page, with links to the older ones, and the staff post form after them. It showed
    100, with the form above them.
  - The staff's own place is named Staff chat in the list of places (it was "Grotto").
  - The audit is a table with a caption; Bios have plain headings and say when a list is empty.
- **What stays the same:** every address, action, form field and token, who may open each page, and the staff notes on
  a petition (there is no reply feature).

### Staff home shows what needs attention (maintenance task 14)

- **Staff home is a dashboard,** in place of the Grotto's flavour text. Under the update notice, as before:
  - **Server health,** four tiles, each with its state in words, a line on why, and a link to the page where it is
    fixed: **Daily maintenance** (when it last ran and how, by the scheduler or by web maintenance; it needs attention
    when it has never run, failed, or is more than a game day and an hour old), **Account mail** (off, on, or not
    ready, with the reasons the Account mail page gives), the **Update check** (on or off, and its last result) and
    **Sign-ups** (open or closed, the hourly limit for one address, and how many accounts there are). A tile that needs
    attention says so in words, not by its colour alone.
  - **Waiting for staff:** the petitions waiting, with how long the oldest has waited, and those in progress; the bans
    ending in the next 7 days; and today's comments, and in how many places. Each count opens its page.
  - **Recent changes:** the game log's last ten lines, with a link to the Game log.
- **Each staff member sees only their part.** A tile, count or line shows only to staff whose flags open the page it
  comes from: a comment moderator sees only today's comments, and staff without the Settings flag (1.1.2's Edit Game Configurations) see no tile
  and no game log line. Staff home only reads what the game already stores: it makes no connection and shows no secret.
- **The staff chat has its own page, Staff chat,** reached from Staff home: the Grotto's flavour text and the same
  chat, with the same posting rules. Its earlier comments are all there.
- **Settings keeps your other changes when it refuses one.** A value the game cannot take comes back with every value
  you sent, the refused setting marked "Not saved" with the reason beside it, and nothing saved: put it right and save
  again. Before, the page came back with the settings as stored, and your other changes were lost.
- **The mail age's confirmation reads correctly:** "At its next run that is 3 of the 120 messages players have now"
  (it read "3 messages of the 120 players have now").
- **The modules' settings links are one "Module settings" list,** closed at first, in This page on Settings, so the
  settings come first. It opens with a tap or a click, with no script.

### The staff pages have their own frame and navigation (maintenance task 13)

- **Every staff page is in the staff shell.** The pages only staff can open (Staff home, the editors, Settings with
  Account mail and Web maintenance, and the modules' admin pages such as Dag's Bounty Lists and the Drink Editor) share
  one frame: the game's header with a Staff mark and the Mail control, a navigation down the left side, the page itself,
  and the game's own footer. There is no character panel on them. Players never see the shell.
- **One navigation on every staff page,** in place of the Grotto's list of links. It lists Staff home; then Players
  (Accounts, Bans, Petitions, Moderation, Contributor points, Bios, Message of the day), World (Creatures, Masters,
  Weapons, Armor, Mounts, Companions, Titles, Taunts, Nasty words, and Module editors with an entry for each module's
  editor), Game (Settings, Modules, Web maintenance, Account mail, Untranslated texts) and Records (Game log,
  Stats, Referring sites, Moderation audit); and last Back to the game. Each staff member sees only the entries their
  flags allow, and the current page is marked. Petitions says how many wait, in words: "Petitions, 3 waiting".
- **Each page is named as its entry.** The Grotto is Staff home, the User Editor is Accounts (its ban pages are Bans),
  the Petition Viewer is Petitions, Comment Moderation is Moderation, Game Settings is Settings, the Module Manager is
  Modules, the Game Log is Game log, Referers is Referring sites, and each content editor is named for what it edits
  (the Creature Editor is Creatures, the Bad word editor is Nasty words, and so on). Every page keeps its address, so
  bookmarks still work, and these notes use the new names.
- **The same keys.** Each entry keeps the hotkey the Grotto gave its link, and a page's own links keep theirs, under
  "This page" above the page. Return to the Grotto and Return to the Mundane are Staff home and Back to the game, at
  the same addresses.
- **On a phone** the navigation is a Menu at the top of the page: a tap opens it, with no script, and nothing is wider
  than the screen.
- **What stays the same:** every staff page's address, actions, forms and content, who may open it, and the footer's
  credits, license and attribution line; the mail, petition and MoTD windows.

### Settings saves only what you change (maintenance task 12)

- **A save stores only the settings you changed.** The Settings page compares what you send with what the page showed
  you, and saves and logs only the settings that differ. A setting you did not touch is never written: not one that
  another staff member changed while you had the page open, and not a text box whose line ends your browser changed
  when it sent the form. A save with nothing changed says so and saves nothing. The confirmation page lists only the
  real changes, and Confirm saves only those.
- **The page shows the value the game uses.** A setting with no stored row shows the default the game reads it with:
  the sign-in timeout shows 900 seconds, where it showed 300.
- **A stored value the page could not save is shown as it is, and marked:** a choice that is not one of the options
  ("Not a valid choice"), or a number outside its range ("Outside the range"), with a line that says so. It is kept
  until you change it.
- **The village's and the inn's names hold at most 25 characters,** all that a stored location holds. A longer name is
  refused with a line that says why, and nothing changes.
- **Player mail's settings have ranges:** the longest message 1 to 65,535 bytes and an inbox 1 to 10,000 messages, the
  values player mail always worked with (it stopped working with any other), and mail kept 1 to 3,650 days. Mail is
  always deleted after that many days: 0, which deleted all player mail at the next run, is refused, and a stored 0 is
  used as 1 day.
- **Two more settings left the page:** "Always collect untranslated texts" and the player count below it
  (`permacollect`, `tl_maxallowed`), with the line "Collecting untranslated texts now". Nothing applies them in this
  version (Known issues). Their rows stay. So nine settings ask first.
- **A smallest value above its largest** (for example a smallest foe group above the largest) is refused with a line
  that names both settings and both values, and the page shows the values you sent, as Cancel does. Before, the save
  got the plain error page.
- **A game address the game cannot build the links in its mail from** is refused, with a line that says why: it must
  be the full address players use, starting with `https://` or `http://`. Before, any text saved.
- **"Give each foe's experience as it falls"** (`instantexp`) is stored as `0` by a fresh install and by upgrade step
  `0009-instantexp-stored-as-shown`, where it was stored empty; the page showed it as No, and the first save of the
  page stored `0`. It works as before.

### Settings, regrouped, explained and guarded (maintenance task 11)

- **Ten groups instead of 28 tabs,** named for what you want to do: Server and mail, Sign-in and security, Sign-ups
  and accounts, Chat and player mail, Home page and names, Game day, Gameplay, Economy, Housekeeping (deletes data), and
  Languages and translation (advanced). The groups are listed at the top and each folds away. Every setting is in one
  of them with a plain label, a line of help that says what it does, its unit, range and default, when a change takes
  effect and what else it affects, and its key in small type. The notes the page always declared are shown at last.
- **A find box and a save bar.** Typing in the find box narrows the page to the settings whose label, help or key
  match. The save bar counts unsaved changes and offers Save and Discard, and leaving the page with unsaved changes
  asks first. Without JavaScript every group and setting shows, with a Save button at the end of each group and of the
  page. On a phone the controls sit under their text and nothing is wider than the screen.
- **A setup checklist at the top:** whether the game address is https, the sender address is your own, daily
  maintenance ran in the last day, the Content Security Policy is enforced, the source code address is set, account
  mail is off or proven by a confirmed test mail, and the update check is on, with its last result. Each line says
  "Passing" or "Needs attention", why, and links to its setting or page. It reads only what the game stores. The
  update notice and the update check's status sit beside it, and links to Account mail, Web maintenance and every
  module's settings are at the top.
- **Nine settings ask first** (ten in maintenance task 11, until maintenance task 12 took the setting that always
  collects untranslated texts off the page). A save that changes the Content Security Policy, the village's name, the
  game days per real day, the start of the game day or one of the five that delete data (old mail, old comments and
  news, and the three account expiries) saves nothing yet. The next page shows each change from old to new and what it
  will do, with counts: for example how many accounts the next account expiry would delete at the new setting, or how
  many accounts, companions and mounts a village rename moves. Confirm saves; Cancel saves nothing and shows your
  values again.
- **Renaming the village also moves the mounts** sold only there, as it already moved accounts and companions.
- **Two settings the game always read are on the form:** Graveyard fights per day (1 to 100, default 10) and Seconds a
  player is safe after being attacked (60 to 86,400, default 600).
- **Three settings left the form:** the two beta switches, whose page is not in the game, and the character set,
  which is always UTF-8. Their rows stay, because code still reads them.
- **Sign-ups confirm their address by mail** says why it is locked while account mail is off, with a link to the
  Account mail page.
- **The settings' names changed,** and the host guide uses the new ones: for example Server URL is now Game address,
  Admin Email is Sender address for game mail, and "Check for updates" is "Check for new releases once a day". Each
  key and stored value is the same. `docs/MAINT11-20261202.md` maps every setting from its old tab and label to its new
  group, label and help.

### MariaDB 10.11, tested on every change (maintenance task 10)

- **MariaDB 10.11 is a supported database,** beside MariaDB 11.4 and MySQL 8.4. It is the version Debian 12 and Ubuntu
  24.04 ship. Every change is now tested on three pairs, with the same tests on each: PHP 8.4 with MariaDB 11.4, PHP
  8.5 with MySQL 8.4, and PHP 8.4 with MariaDB 10.11 (`docs/SUPPORTED-PLATFORMS.md`).
- **The upgrade from `1.0.0` is tested on every change,** after the `1.1.0` test builds too: while the newest tag is a
  test build, CI installs the latest full release as well as that test build, upgrades each to the change, and
  compares each with a fresh install.

### The update check (maintenance task 7)

- **The game tells its administrators when a newer release is out.** Once a day, daily maintenance asks the project's
  GitHub releases for the latest full release. When it is newer than the running version, staff who can edit the
  game's settings see "Resurrection X.Y.Z is available. This server runs A.B.C." at the top of Staff home and of
  Settings, with links to that release's notes and to the host guide's upgrade steps as they read in that release.
  Players never see it. Test builds (pre-releases) are never announced, and a `-dev` or test build counts as older
  than its release: a server on `1.1.0-dev` is told about `1.1.0`.
- **It is a notice only.** The game never downloads or installs anything; upgrading stays the host guide's section 9,
  done by hand.
- **On by default, and a host can turn it off:** Settings, Server and mail, "Check for new releases once a day". Off,
  the game makes no connection for it at all, and Staff home and Settings say the check is off.
- **What it sends:** one HTTPS request a day, to GitHub's API, with a User-Agent naming Resurrection and its version,
  and nothing else about the server. The certificate and the host name are always checked, the whole check takes at
  most 10 seconds, and no page a player or a staff member opens ever connects: only daily maintenance does.
- **Settings shows the last check:** its time and outcome, and when it failed, the stage it stopped at
  (configuration, connect, TLS, response or version) and why. A failed check also writes one line to the PHP error log,
  and the next check is a day later.

### SMTP mail, the petition FAQ and the staff's points page (maintenance task 6)

- **The game can send its mail through an SMTP server.** Until now it sent every mail with PHP's `mail()`, which on
  many hosts lands in spam or never leaves the server, and sign-up confirmation and password recovery need mail that
  arrives. A host can now name one SMTP server in the configuration file, beside the database settings: STARTTLS
  (usually port 587) or TLS from the start (usually port 465), with a login, or a relay on the same machine without
  TLS. The server's certificate and host name are always checked, a login is sent only over TLS, and a slow or silent
  server costs a page at most 30 seconds. The host guide's section 11 shows how, with the test mail on the Account mail
  page to confirm it. `mail()` stays the default: with no SMTP lines in the file, mail goes out exactly as before.
- **The Account mail page shows the mail transport.** Its "Mail transport" line says which transport is in use and
  where it sends, read-only; it never shows the login or the password. Changing it is an edit to the
  configuration file.
- **A failed SMTP send is logged.** Mail stays best effort: the game goes on, as before. The PHP error log gets one
  line for each message that was not sent, naming the stage that failed (config, connect, TLS, auth or send) and the
  server's reply code, never the password, the message or a link.
- **The petition FAQ no longer jokes about money.** Its answers "Send us money", "see PayPal link", "Send money" and
  "put your wallet away" are other jokes now ("Ask nicely.", "Wish really hard.", "Shout really loudly."), and "There is
  no shortcut: every level is earned in the forest.".
- **The staff's points page is "Contributor points".** 1.1.2's "Donator's Page" and its "Add Donation Points" form, and
  the links to them in the staff pages, now name contributor points, as the Hunter's Lodge does. Adding and spending
  points works as before.

### Deleting a character, daily cleanups, the Lodge, ban reasons and the login banner (maintenance task 5)

- **Deleting a character takes its records with it.** Whether the player deletes it, an administrator deletes it or it
  expires, the game now also deletes what was only about that player: their debug log lines, poll votes, petitions
  (with the staff's discussion of them) and account mail log rows older than a day. What others rely on stays,
  without the player: a deleted comment kept for the moderation history shows "Deleted character" as its author, and
  so do the creatures, taunts, translations and modules a deleted staff member wrote or installed; other records keep
  their place with the account taken out. Bans are kept, so a ban outlives the account it was made for.
- **Old referers, old news and closed petitions are cleaned up every day.** Until now they went only when someone
  opened the referers page, the news or the staff's petition list. Daily maintenance now deletes referers not seen
  for a month, news older than the setting "Days to keep comments and news" (180 by default; that number too for
  referers, when it is shorter than a month) and petitions closed for 7 days, with a line in the game log. Open
  petitions and permanent bans are kept, as before. The petition list now says "Daily maintenance deletes closed
  petitions once they have been closed for 7 days".
- **The Hunter's Lodge no longer asks for money.** Its points page said each dollar donated gave 100 points and named
  PayPal, though the game takes no payment. It now says "Contributor points are granted by this server's staff.".
  Earning points by referrals, entering the Lodge and spending points there are unchanged.
- **A ban's reason is shown as text.** Markup a staff member types into a ban's reason now shows as typed on the
  banned visitor's sign-in page, as it already did on the staff ban list. Color codes still work.
- **A new install's login banner is a plain welcome:** "Welcome to the realm. Sign in to continue your adventure, or
  create a character to begin one." in place of 1.1.2's "\*BETA\* This is a BETA of this website ..." line. An
  install from before gets it only if it still shows that exact line; a banner the administrator wrote is kept.

### Limits on sign-ups, comments and player mail (maintenance task 4)

- **Sign-ups are limited in every mode.** At most 5 accounts an hour can be made from one network address. In `1.0.0`
  that limit held only while new players had to confirm their address by mail. Over it, the sign-up page says "Your
  account was not created: too many accounts were made from your address in the last hour. Try again in N minutes.
  Nothing was changed." (429).
- **Comments are limited over time.** A player can post at most 6 comments in 60 seconds, in every place with comments
  together. Over it, the page says "Your comment was not posted: you can post 6 comments in 60 seconds. Try again in N
  seconds. Nothing was changed.", with the way back to where they were and the comment they typed, so it is not lost.
  Players with the Moderate Comments flag are not limited.
- **Player mail is limited over time.** A player can send at most 10 messages in 10 minutes. Over it, the mail window
  says so in the same way, with the way back to the inbox and the subject and message they wrote. The game's own mail
  and a player's report of an abusive message are never limited.
- **Each number is a setting on the Settings page** with a range the game keeps it in: **Sign-ups one address can make
  per hour** (Sign-ups and accounts; 1 to 100), the comment count and its seconds (Chat and player mail; 1 to 100
  comments, 10 to 3,600 seconds), and the message count and its seconds (Chat and player mail; 1 to 100 messages, 60 to
  86,400 seconds). 1.1.2's own controls (the posting share, the double-post check, the comment length, the inbox and
  message size limits, 5 petitions a day) are unchanged.

### No session file for a visitor who keeps no cookies (maintenance task 2)

- **A client that keeps no cookies no longer leaves a session file on each visit.** Crawlers, link checkers and uptime
  monitors keep no cookies. `1.0.0` started a PHP session on every page, so each of their requests left a file in the
  session folder, and on a server with no cleanup the folder grew past a million files (`docs/MAINT1-20261130.md`).
  Now a page keeps a session only for a visit that needs one: a signed-in player, a failed or unconfirmed sign-in, a
  link from an account mail, or a ban's message. A request that brings a session cookie resumes its session as
  before. `cron.php` makes none either.
- **The forms of a visitor who is not signed in carry a signed token.** The sign-in, sign-up, sign-out, petition and
  account pages' forms are still protected against requests from other sites, now by a form cookie, `rzform`
  (HttpOnly, SameSite=Lax, Secure over HTTPS, two hours), and a token signed with the install's own secret, instead of
  a session's token. Each form's token works only for that form. A signed-in player's forms keep the session's token,
  as before. A refused form answers as before: "Invalid form submission." (403).
- **What a visitor sees is the same,** except that the pages before signing in no longer set the session cookie, and a
  browser that opens a game page with no session at all is told "Your session has timed out, you must log in again."
  on the sign-in page without the second line, "You are not logged in, this may be because your session timed out.".
  The sign-in page and the sign-up page open in two tabs both still submit.

### For hosts

- **The update check is on after the upgrade** (the host guide, section 9, "The update check"). It needs daily
  maintenance (section 7) and PHP's `openssl` extension, and it makes one HTTPS request a day to `api.github.com`. On a
  server that allows no outgoing connections every check fails at the connect stage: turn it off in Settings, Server
  and mail. A fork that publishes its own releases can name its repository in the configuration file
  (`UPDATE_CHECK_URL`, and `UPDATE_CHECK_CAFILE` for a private CA).
- **SMTP mail is a choice in the configuration file** (the host guide, section 11): `MAIL_TRANSPORT`, `SMTP_HOST`,
  `SMTP_PORT`, `SMTP_SECURITY`, `SMTP_USER`, `SMTP_PASS` and the optional `SMTP_CAFILE`. Nothing in the database
  changes, and no upgrade step is needed. TLS needs PHP's `openssl` extension. After any change, send a new test mail
  from the Account mail page and confirm it: account mail stays on when the transport changes.
- **Mail names its sender** (maintenance task 19): "Legend of the Green Dragon" by default, beside the sender
  address. Set your game's own name in Settings, Server and mail, "Sender name for game mail", or empty it to send the
  address alone (the host guide, section 11).
- **The upgrade from `1.0.0` runs seven steps,** `0004-anonymous-form-secret`, `0005-abuse-limits`,
  `0006-plain-login-banner`, `0007-update-check`, `0008-game-settings-cleanup`, `0009-instantexp-stored-as-shown` and
  `0010-mail-from-name`.
  The first makes the install's secret for the visitors' form tokens: 32 random bytes, in the setting
  `anon_form_secret`. It is not on the Settings page, and the game never shows or logs it. The second adds the five
  limit settings with their defaults (`signup_hourly`, `comment_post_limit`, `comment_post_window`, `mail_send_limit`,
  `mail_send_window`) and an index on the mail table by sender; a value already stored is kept. The third stores the new
  login banner only where the stored one is still 1.1.2's default, exactly; a banner you wrote is kept. The fourth adds
  the setting `update_check`, on; a value already stored is kept. The fifth deletes eight settings rows nothing reads
  (`show_notices`, `notify_on_warn`, `notify_on_error`, `notify_address`, `notify_every`, `newdaycron`, `dictionary` and
  `defaultsuperuser`), stores `charset` as `UTF-8`, and sets the languages players can choose to English alone only
  where the list is still 1.1.2's six-language default, exactly; a list you wrote is kept. The sixth stores `instantexp`
  as `0` where it is stored empty, and changes no other value. The seventh adds the setting `mailfromname`, "Legend of
  the Green Dragon"; a value already stored is kept. A fresh install makes its own.
- **The host checklist** is the host guide's section 14 (maintenance task 18): TLS and the proxy, with
  Strict-Transport-Security, sessions and cookies, internal files, isolation and the database privileges, backup with
  a tested restore, monitoring, daily maintenance, your part of abuse control, mail, logs, staff, what runs, and the
  license. The sample rules in `hosting/` send Strict-Transport-Security; if you copied an earlier sample, add its line
  (the host guide shows it). Section 15 is the list of the personal data the game keeps.
- **What deleting a character removes** is in the host guide, section 7: what is deleted, what is kept without the
  player, and what is kept as it is. Copies outside the database (backups, the web server's logs, the session folder)
  are yours to handle.
- **The sign-up limit counts the connecting address.** Behind a proxy or a CDN, set the visitor's real address (the
  host guide, section 6), or every visitor shares one count of 5 an hour.
- **Keep the session folder's cleanup.** A signed-in player who leaves without signing out still leaves a file, as
  before; the host guide's section 1 says what cleans the folder and how.
- **A module's staff page joins the staff shell** when it calls `superusernav()`, as the bundled modules' pages do, and
  its link in the `superuser` hook becomes an entry under World, Module editors. The module author guide's section 3
  says how. Nothing in the database changes for the shell, and no upgrade step runs for it.
- **The staff flags have new names** on an account's Superuser Flags tab (Accounts), each saying what it opens, and two
  more flags that open nothing are no longer offered; every account keeps the flags it holds. Nothing in the database changes
  for the players' pages (maintenance task 15), and no upgrade step runs for them.
- **The Human and Dwarf race modules no longer offer their villages** to the mount and companion editors unless the
  Cities module is active (it is not part of this game), as their other village hooks already did. A mount or companion
  already stored at one of those places keeps it; the editors say it is available nowhere. Nothing in the database
  changes for the World pages (maintenance task 16), and no upgrade step runs for them. A third-party module that adds
  places through the `stablelocs` or `camplocs` hooks is offered as before (the module author guide, section 2).
- **Staff home's Daily maintenance tile** says "Late" when the last maintenance run is more than a game day and an hour
  old (seven hours with the default four game days a day). A schedule every 15 minutes, as the host guide asks, or
  even every hour, never gets there. Nothing in the database changes for Staff home, and no upgrade step runs for it.

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, upload the new version
into a new folder beside the old one, then run `php scripts/upgrade.php --dry-run` and
`php scripts/upgrade.php --backup-confirmed`, or the upgrade on `setup.php` with a new token file. Until the steps are
done, the game shows "Upgrade Needed".

- **From `1.1.0-rc.2`:** one step runs: `0010-mail-from-name`.
- **From `1.1.0-rc.1`:** three steps run, in order: `0008-game-settings-cleanup`, `0009-instantexp-stored-as-shown` and
  `0010-mail-from-name`.
- **From `1.0.0`, or from `1.0.0-rc.2` to `1.0.0-rc.5`:** seven steps run, in order: `0004-anonymous-form-secret`,
  `0005-abuse-limits`, `0006-plain-login-banner`, `0007-update-check`, `0008-game-settings-cleanup`,
  `0009-instantexp-stored-as-shown` and `0010-mail-from-name`.
- **From `1.0.0-rc.1`:** nine steps run, in order: `0002-signin-limits`, `0003-utf8-seed-text`,
  `0004-anonymous-form-secret`, `0005-abuse-limits`, `0006-plain-login-banner`, `0007-update-check`,
  `0008-game-settings-cleanup`, `0009-instantexp-stored-as-shown` and `0010-mail-from-name`.

## Known issues

Carried from `1.0.0` (its notes, "Known issues"), all still true except four, which maintenance tasks 4 to 6
changed:

- **Mail is best effort,** but no longer through PHP's `mail()` only: a host can name an SMTP server in the
  configuration file (maintenance task 6). A message that cannot be handed over is still logged and the game goes on,
  and until the host turns account mail on there is still no recovery by email.
- **Abuse controls:** the game now limits sign-ups in every mode, and comments and player mail over time, besides
  sign-in throttling. Anything beyond those, such as a CAPTCHA or limits at the web server, is still the operator's.
- **Plain refusals:** the new limit refusals in the mail window and for a comment on the MoTD are framed in the window,
  with the way back. The other refusals on those pages stay plain, a line of text, as before.
- **1.1.2 behaviors kept as they were:** a ban's reason is now shown as text (maintenance task 5). The others are
  unchanged: clearing the `lgi` cookie evades an ID ban; weapon, armor and title text allows color codes; the
  clan-delete hook is not called on disband; the healer resets hitpoints above the maximum on view; the Graveyard views
  sober a dead player; the MoTD archive skips its first month.

New in this release:

- **SMTP and the forgot-password page.** Where the server cannot finish a response early (anything but PHP-FPM or
  LiteSpeed, such as Apache's mod_php), the forgot-password page sends its mail before it answers and holds every
  answer to 1.5 seconds. An SMTP send slower than that makes the answer slower when an account matched. With PHP-FPM or
  LiteSpeed the page answers first, as before.
- **The name lookups for the SMTP server and for the update check's host are not bounded by their time limits;** the
  connection, the TLS handshake and the conversation are.
- **A visitor's form token is bound to the visit's cookie, not to a session.** A site that can set cookies for the
  game's domain, such as another site on a sibling subdomain, could plant a form cookie it holds a token for, as it
  could plant a session cookie before. Host the game on a domain no other site shares.
- **Two requests at the same moment can both pass the sign-up or the comment limit,** since each checks and then
  stores, so a burst can pass it by the number of requests sent at once. The mail limit counts one send at a time.
- **A comment or message deleted since no longer counts** toward its limit.
- **People who share one network address share its sign-up count:** a school, an office or a carrier's network can
  make 5 accounts an hour among all of them. An administrator can raise the number.
- **Untranslated texts are not collected:** nothing has turned collection on since the sign-in and sign-out stopped
  calling its check before `1.0.0` (`899cf0b`, 2026-09-13), so the two settings for it, "Always collect untranslated
  texts" and the player count below it (`permacollect`, `tl_maxallowed`), had no effect. Found in maintenance task 11;
  maintenance task 12 took them off the Settings page, and their rows stay.
- **Renaming the village moves what the game stores at the old name** (accounts, companions, mounts) and tells modules
  through the `changesetting` hook. A third-party module that keeps the name in its own settings and does not answer
  the hook keeps the old one, and news and log lines already written keep the old name in their text.
- **The staff navigation beside the page needs the browser's `::details-content` selector.** In a browser without it,
  the navigation is the Menu at every width, closed until clicked; it works the same way.
- **Mail sent while the game address is not set** says "(Server URL not set or not valid)" where its link would be;
  the setting is now called Game address (Settings, Server and mail). The setup checklist says when it is not
  set. Found in maintenance task 11, not changed: the text of the game's mail is outside that task.

In the staff pages, found by the admin area survey (maintenance task 8a, `docs/MAINT8A-20261201.md`), each placed in a
step of the admin area overhaul:

- **Some staff actions ask first only in the browser:** lifting a ban, closing a petition, allowing a sign-in without
  confirmation, and every Delete on the staff lists ask in a dialog the browser shows; with JavaScript off they act
  without asking. Modules' Deactivate and Uninstall (tasks 17 and 18), the dangerous settings, the title reset and
  Rebuild Sites ask on a page from the server.
- **Referring sites holds what browsers send.** A browser following a link from another site usually sends only that
  site's address (`https://example.org/`), not the page, so the list shows sites, each with its home address. A site
  that sends no referrer at all is not recorded.
- **The Dwarf race module's companion, the Grizzly Bear, is stored at the module's village, Qexelcrag,** as 1.1.2's
  module stored it, and without the Cities module that is no place, so no camp offers it. Since maintenance task 16 the
  companion editor says it is available nowhere; choose a place there to offer it. No row is changed for you.

## Status

- **Not released yet.** `1.1.0` is the release after `1.0.0`; its test builds are pre-releases, and the latest release
  stays `1.0.0` until `1.1.0` is cut.
- **No independent security review** has been done.
- **Not certified for public game hosting.** `project.json` keeps `public_game_hosting_approved` at `false`. What
  stands between a server and a public game is in two lists: the project's gates, met or open with their evidence
  (`docs/SECURITY-STATUS.md`, "Public hosting: the project's gates"), and the host checklist that each host completes
  on their own server (the host guide, section 14).
