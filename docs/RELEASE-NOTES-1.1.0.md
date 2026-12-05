# Release notes: Legend of the Green Dragon - Resurrection 1.1.0

2026-12-05, its version commit (maintenance task 23); cut at task 23b's commit. Cut by `docs/RC-CUT-CHECKLIST.md` on the maintainer's go; the
tag is `v1.1.0`. The release after `1.0.0`, after three test builds, each tested by Jim on a real server; there is no
`1.0.1` (Jim's decision of 2026-11-30). It holds the fixes made since `1.0.0` and only the tasks Jim named
(`ROADMAP.md`, "1.1.0"), with no new gameplay or art. Its public hosting status is under "Status", below. Read with
the 1.0.0 notes, `docs/RELEASE-NOTES-1.0.0.md`: everything there still holds unless this page says otherwise.

The test builds, each with its own notes:

- **`1.1.0-rc.1`** (cut 2026-12-01), with tasks 2 to 7: `docs/RELEASE-NOTES-1.1.0-rc.1.md`. Jim's server test passed,
  on PHP 8.4 with MariaDB 10.11.
- **`1.1.0-rc.2`** (cut 2026-12-04), with tasks 10 to 18, the admin area overhaul among them:
  `docs/RELEASE-NOTES-1.1.0-rc.2.md`. Jim's server test passed, upgraded from `1.1.0-rc.1`, and so did SMTP through a
  real mail service, which found that mail's From header carried only the address.
- **`1.1.0-rc.3`** (cut 2026-12-05), with the sender name and tasks 20 to 22f: `docs/RELEASE-NOTES-1.1.0-rc.3.md`.
  Jim's server test passed, 27 checks, upgraded from `1.1.0-rc.2`, the sender name among them.

## What changed since 1.0.0

Each task is summarized here, newest first. The full record of every change from 1.1.2, with the old behavior, the new
behavior and why, is in [CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md#maintenance-after-100), one section per task;
each task's own record holds its evidence. Both are linked under each task.

### The trigger list with the data cache on, and `enum` values (maintenance task 22f)

- **With the 1.1.2 data cache on, the trigger list always shows the turned-off events,** from a cache entry of its own.
- **A module's `enum` or `set` column keeps its values' case;** 1.1.2 wrote them in lower case.
- **What stays the same:** nothing in the game's own tables changes.

More: [the task's record](MAINT22F-20261205.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-22f-the-trigger-list-with-the-data-cache-on-and-enum-and-set-values).

### Turned-off events in the trigger list, `synctable()`, debug lists (maintenance task 22e)

- **The trigger list marks every turned-off event "Turned off", with no button,** for staff who also manage modules, and
  refuses a form that names one; to test an event, turn its module on. Its Normalized Chance is the game's own draw.
- **A module's `synctable()` changes a table only where it differs from the module's description,** on MariaDB and MySQL
  alike; a debug list closes each value's colors inside it.
- **What stays the same:** the event checks run first, and nothing is escaped less. Nothing in the database changes.

More: [the task's record](MAINT22E-20261205.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-22e-every-turned-off-event-in-the-trigger-list-its-chances-synctable-debug-lists).

### Debug lines read as text, and the trigger list (maintenance task 22d)

- **With Debug output, a debug line shows its colors and line breaks, not their codes;** a module's table lines keep
  their backticks, and a saved preference's line shows the value as text.
- **The trigger list sits each row beside its button,** and marks an inactive secured event "Turned off".
- **What stays the same:** the event checks and the refusal, and nothing is escaped less. Nothing in the database
  changes.

More: [the task's record](MAINT22D-20261205.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-22d-debug-lines-read-as-text-and-the-trigger-list).

### A developer's event triggers start their events (maintenance task 22c)

- **The staff flag "Developer tools in play" can force an event again.** Its "Special event triggers" in the five
  places with events were 1.1.2's links, refused since the game started events only from a form; each is now a button
  sending the form. The list's third heading reads "Normalized Chance", and with Debug output a slow event's line no
  longer stops the page.
- **What stays the same:** the event checks (a form, its token, the flag). Nothing in the database changes.

More: [the task's record](MAINT22C-20261205.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-22c-a-developers-event-triggers-start-their-events).

### The Debug output staff flag no longer stops pages (maintenance task 22b)

- **With the "Debug output" staff flag on, every page opens.** The flag's note on each module hook, in the page's
  source, stopped the page on an empty value (Accounts and Bans, the bio of a character in no clan, a forest fight).
  Every value is now written as text, an empty one as `null`, and none can end the note early.
- **What stays the same:** the hooks and what they are given. Nothing in the database changes.

More: [the task's record](MAINT22B-20261204.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-22b-the-debug-output-staff-flag-no-longer-stops-pages).

### The About and License pages, and six small fixes (maintenance task 22)

- **The About page says what the game is now and who made it,** above 1.1.2's text, which follows word for word, as
  its authors asked. **The License page starts with the licenses today,** linking `LICENSE.txt`, `NOTICE` and
  `assets/LICENSE` for this version; MightyE's 1.1.2 explanation follows as history.
- **A founder's Step down asks on a page from the server;** a clan's only founder is told it cannot be undone.
- **A buff text holding a word in angle brackets,** such as a name with `<b>`, no longer stops the player's pages: it
  is kept as written, and one debug log line names the buff (`MODULE-AUTHOR-GUIDE.md`).
- **Smaller fixes:** the account editor's Staff flags help is one line, as every row's is, and the page build time
  reads in units; a clan page writes its short name `<Ember>`; `index.php` with no query writes no warning.
- **What stays the same:** every address, form field and token, but Step down's answer, `confirmed`. Nothing in the
  database changes.

More: [the task's record](MAINT22-20261204.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-22-the-about-and-license-pages-and-six-small-fixes).

### The account editor in plain words; a player's one-way actions ask first (maintenance task 21)

- **An account's page in Accounts says what each field is.** Ten tabs in plain words (Account, Character, Stats, While
  dead, Gold and gear, Daily and personal, Clan, Staff flags, Records and stored values, Companions and fight), each
  label plain, with a line of help where the field is not plain; a yes or no field is a Yes and a No to choose.
- **The stored values are shown as text,** decoded by the game's own readers and read-only: the links the player may
  follow, dragon points, buffs, preferences, companions and the fight in progress. One that cannot be read shows
  "Unreadable" and its size. Beside the address, whether the player confirmed it. 1.1.2's beta field, which did
  nothing, is gone.
- **Deleting your own character and removing a clan member ask on a page from the server,** saying what is lost, as
  the staff's one-way actions do since task 20. No page asks in the browser any more. For module authors:
  `resurrection_confirm_attribute()` is gone; use `resurrection_staff_question()`.
- **Smaller fixes:** a clan page's title shows its short name, `<Ember>`; "Updating clan names" only when a name
  changed; the moderation overview lists a full page; Untranslated texts reads the game's default language for an
  account that never chose one; Dag's Cancel goes back to the list Close was pressed on.
- **What stays the same:** every address, form field and token, and a save stores only what you changed. Nothing in
  the database changes, and no upgrade step runs.

More: [the task's record](MAINT21-20261204.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-21-the-account-editor-in-plain-words-and-a-players-one-way-actions-ask-on-a-page-from-the-server).

### One-way staff actions ask on a page from the server (maintenance task 20)

- **Every staff action that cannot be undone asks first, on a page from the server,** as Modules' Uninstall does, and
  never in a browser dialog, which a page with scripts off skips: deleting an account, Grant New Day, Lift ban, every
  Delete on the World lists, Dag's Close and the rest, each listed in the task's record. The question names what it acts
  on and what is lost, with counts where they are cheap; Cancel is a link back.
- **What can be set back asks nothing:** a petition's Close (set its status again), a ban of any length (Lift ban),
  and moderation's Delete checked comments and Delete checked and ban (the audit restores comments). Their browser
  questions are gone.
- **Moderation names a clan's hall,** "Clan hall: Order of the Ember", in place of its key (`clan-3`); a clan deleted
  since is "Clan hall of a clan that no longer exists (clan 3)".
- **Dag's Bounty Lists and Referring sites choose their view and order on the page,** in place of links in the
  navigation. The old addresses still work.
- **Untranslated texts names your language,** "English (the game's default)" for an account that never chose one.
- **What stays the same:** every address, action, form field and token but the answer's one hidden field,
  `confirmed`, and who may open each page. Nothing in the database changes, and no upgrade step runs.

More: [the task's record](MAINT20-20261204.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-20-every-one-way-staff-action-asks-on-a-page-from-the-server).

### The sender name in mail (maintenance task 19)

- **Every mail the game sends names its sender,** beside the address: `From: "Legend of the Green Dragon"
  <game@example.org>`, where it sent the address alone, as 1.1.2 did. It holds for PHP's `mail()` and SMTP, and for
  every mail: account mail, the new-mail notices, the expiry warning and the petition mail.
- **The name is a setting,** "Sender name for game mail" (`mailfromname`), in Settings, Server and mail. Blank, the
  address goes alone, as before. At most 64 characters on one line; a name outside plain ASCII is sent as RFC 2047
  encoded words. The address, its checks and the SMTP envelope's sender are unchanged.
- **Upgrade step `0010-mail-from-name`** stores the default name where none is stored; a stored name is kept.

More: [the task's record](MAINT19-20261204.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-19-the-sender-name-in-mail-and-the-110-rc3-version-commit).

### Bulk module actions ask first, referring sites over https, and the host's lists (maintenance task 18)

- **Modules' bulk Deactivate and Uninstall ask first** on a page from the server, as each row's buttons do, naming
  every module chosen and, for Uninstall, what each loses for good, with counts. With JavaScript off it still asks.
- **Referring sites records visitors from `https://` pages,** as it did those from `http://` (1.1.2 recorded only
  `http://`); Rebuild Sites reads both.
- **Plainer words:** Stats' choices (Totals and averages, Top referring players, Last sign-ins by day), the game log's
  entry ages ("3 hours 5 minutes ago"), and the drinks module's "Drunkenness".
- **Local play starts with the update check off** (`docs/MODERN-INSTALLATION.md`, "Play locally"). The fresh install's
  default settings name `instantexp` once; nothing it stores changes.
- **For hosts:** the host guide's section 14 is the host checklist, with Strict-Transport-Security (the sample rule
  files send it) and the database privileges; section 15 lists the personal data the game keeps; section 16 says which
  flag opens each staff page. No upgrade step runs.

More: [the task's record](MAINT18-20261204.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-18-the-docs-the-loose-ends-of-task-17-and-the-110-rc2-version-commit).

### Modules, the game log, stats, referring sites and the translator (maintenance task 17)

- **Modules opens on every installed module,** grouped by category with a filter, and named buttons on each row.
  **Deactivate and Uninstall ask first;** Uninstall's question says what is deleted for good, with counts, and
  Deactivate keeps everything. A module's settings page names the module and links back to Modules.
- **The game log** filters by category, text and dates, 50 entries a page; its old addresses still work. **Stats** reads
  in units, **Referring sites** gives ages in words, and Rebuild Sites asks first.
- **The translator's T links show only when turned on;** they are off at each sign-in.
- **Plainer text** on the Message of the day forms, the title reset (now asking first) and the mount form. Nothing in
  the database changes.

More: [the task's record](MAINT17-20261203.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-17-game-and-records-the-translator-and-the-game-settings-follow-ups).

### The World pages: creatures, equipment, mounts and the other editors (maintenance task 16)

- **Every World list is a table you can read on a phone,** from Creatures to the Drink Editor, with a caption, named
  columns and one Actions column; each page's title is its name in the staff navigation. Creatures' levels and the
  weapon and armor dragon kills are a filter, each choice naming its count; their old addresses still work.
- **The Masters and Taunts help names the pronoun codes the right way round:** `%s` gives him or her, `%o` gives he or
  she. The codes and every text written with them are unchanged.
- **The mount and companion editors offer only places this game has;** one stored at a Cities-only place says
  "Available nowhere" until you choose another.
- **Also:** Nasty words' lists closed with their counts and a Find, without JavaScript too; Delete checked and ban
  refused with an empty reason; plainer names, such as "Allow sign-in without confirmation" (it was "Mark Email As
  Valid"). Nothing in the database changes.

More: [the task's record](MAINT16-20261203.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-16-world-the-content-editors-and-the-players-follow-ups).

### Accounts, bans, petitions and moderation (maintenance task 15)

- **Every list is a table you can read on a phone:** Accounts, Bans, Petitions and the moderation audit; on a phone
  each row is a card, every target 44px.
- **Accounts opens on every account, most recently on first,** 50 to a page; a search pages through every match.
- **The flags are named by what they open,** in the staff navigation's groups; a save never changes a flag the page
  does not offer, and who may grant a flag is unchanged. Every flag, with its 1.1.2 name, is in the task's record.
- **Bans opens on every ban in force,** soonest ending first; Affects names the accounts a ban matches. **Add a ban
  has no default reason** (Jim's decision of 2026-12-03; it was "Don't mess with me."), and a ban without one is
  refused. The default length stays 14 days.
- **Petitions name their statuses in words,** and a petition's page shows what was sent as text.
- **Moderation:** a comment's Ban link carries the comment into the reason escaped once (it was twice); the staff's own
  place is Staff chat. What stays the same: every address, action, form field and token.

More: [the task's record](MAINT15-20261203.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-15-players-the-accounts-bans-petitions-and-moderation-pages).

### Staff home shows what needs attention (maintenance task 14)

- **Staff home is a dashboard:** four Server health tiles (Daily maintenance, Account mail, the Update check and
  Sign-ups), each with its state in words, why, and a link to where it is fixed; Waiting for staff (petitions, bans
  ending in the next 7 days, today's comments), each count opening its page; and the game log's last ten lines.
- **Each staff member sees only their part,** by the flags that open each page. Staff home only reads what the game
  stores: it makes no connection and shows no secret.
- **The staff chat has its own page, Staff chat,** with the same chat and posting rules.
- **Settings keeps your other changes when it refuses one,** marking the refused setting "Not saved" with the reason,
  and saving nothing.

More: [the task's record](MAINT14-20261203.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-14-staff-home-becomes-a-dashboard-game-settings-polish).

### The staff pages have their own frame and navigation (maintenance task 13)

- **Every staff page is in the staff shell:** the game's header with a Staff mark and the Mail control, a navigation
  down the left side, the page, and the game's own footer; no character panel. Players never see it.
- **One navigation on every staff page:** Staff home; Players, World, Game and Records; Back to the game. Each staff
  member sees only the entries their flags allow, and Petitions says how many wait. On a phone it is a Menu at the top,
  with no script.
- **Each page is named as its entry** (the Grotto is Staff home, the User Editor is Accounts, Game Settings is
  Settings, Referers is Referring sites), and these notes use the new names. Every address and hotkey is kept.

More: [the task's record](MAINT13-20261202.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-13-the-staff-shell-and-its-navigation).

### Settings saves only what you change (maintenance task 12)

- **A save stores only the settings you changed,** compared with what the page showed you; one with nothing changed
  says so. The page shows the value the game uses, and marks a stored value it could not save ("Not a valid choice",
  "Outside the range") and keeps it until you change it.
- **New limits:** the village's and inn's names at most 25 characters; player mail's message size, inbox and days kept
  in ranges (0 days, which deleted all mail, is refused); a smallest value above its largest is refused, naming both;
  the game address must start with `https://` or `http://`.
- **Two settings that nothing applies left the page** (`permacollect`, `tl_maxallowed`; Known issues), so nine settings
  ask first. Upgrade step `0009-instantexp-stored-as-shown` stores `instantexp` as `0` where it was stored empty.

More: [the task's record](MAINT12-20261202.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-12-game-settings-saves-only-what-the-operator-changed).

### Settings, regrouped, explained and guarded (maintenance task 11)

- **Ten groups instead of 28 tabs,** named for what you want to do, each setting with a plain label, a line of help,
  its unit, range and default, and its key in small type. A find box narrows the page; a save bar counts unsaved
  changes. Without JavaScript every group shows, with Save buttons.
- **A setup checklist at the top:** https, the sender address, daily maintenance, the Content Security Policy, the
  source code address, account mail and the update check, each "Passing" or "Needs attention" with a link.
- **The dangerous settings ask first** (nine since task 12), among them the Content Security Policy, the village's name
  and the five that delete data: the next page shows each change from old to new and what it will do, with counts.
- **On the form:** Graveyard fights per day and the seconds a player is safe after an attack. **Off it:** the two beta
  switches and the character set (always UTF-8). The settings' names changed; each key and value is the same, mapped
  in the task's record. Upgrade step `0008-game-settings-cleanup` deletes eight rows nothing reads.

More: [the task's record](MAINT11-20261202.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-11-game-settings-regrouped-explained-and-guarded).

### MariaDB 10.11, tested on every change (maintenance task 10)

- **MariaDB 10.11 is a supported database,** beside MariaDB 11.4 and MySQL 8.4 (`docs/SUPPORTED-PLATFORMS.md`), the
  version Debian 12 and Ubuntu 24.04 ship. Every change is tested on three pairs, with the same tests on each.
- **The upgrade from `1.0.0` is tested on every change,** after the test builds too, each compared with a fresh
  install.

More: [the task's record](MAINT10-20261202.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-10-the-databases-tested-and-the-upgrade-from-the-latest-full-release).

### The update check (maintenance task 7)

- **The game tells its administrators when a newer release is out:** once a day, daily maintenance asks the project's
  GitHub releases for the latest full release, and staff who can edit settings see "Resurrection X.Y.Z is available.
  This server runs A.B.C." on Staff home and Settings, with links to its notes and the upgrade steps. Players never
  see it; test builds are never announced.
- **A notice only:** the game never downloads or installs anything. On by default; off in Settings, Server and mail,
  it makes no connection.
- **What it sends:** one HTTPS request a day, with a User-Agent naming Resurrection and its version. The certificate is
  checked, the check takes at most 10 seconds, and no page a player or staff member opens connects. Settings shows the
  last check and, when it failed, the stage and why.

More: [the task's record](MAINT7-20261201.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-7-the-update-check).

### SMTP mail, the petition FAQ and the staff's points page (maintenance task 6)

- **The game can send its mail through an SMTP server** named in the configuration file: STARTTLS (usually port 587)
  or TLS from the start (usually 465), with a login, or a relay on the same machine without TLS. The certificate is always checked, a login goes
  only over TLS, and a slow server costs a page at most 30 seconds. `mail()` stays the default.
- **The Account mail page shows the mail transport,** read-only, never the login or password. A failed SMTP send is
  logged, naming the stage and the reply code, never the password, the message or a link.
- **The petition FAQ no longer jokes about money,** and the staff's points page is "Contributor points" (1.1.2's
  "Donator's Page").

More: [the task's record](MAINT6-20261201.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-6-smtp-mail-the-petition-faq-and-the-staffs-points-page).

### Deleting a character, daily cleanups, the Lodge, ban reasons and the login banner (maintenance task 5)

- **Deleting a character takes its records with it,** however it is deleted: debug log lines, poll votes, petitions
  and old account mail log rows. What others rely on stays, without the player ("Deleted character"); bans are kept.
- **Daily maintenance cleans up** referers not seen for a month, old news and petitions closed for 7 days, with a game
  log line, where they went only when someone opened a page.
- **The Hunter's Lodge no longer asks for money;** points are granted by the server's staff. **A ban's reason shows as
  text** on the sign-in page. **A new install's login banner is a plain welcome** (upgrade step
  `0006-plain-login-banner` replaces only 1.1.2's exact line).

More: [the task's record](MAINT5-20261201.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-5-data-and-text-fixes-deleting-a-character-scheduled-cleanups-the-lodge-ban-reasons-the-login-banner).

### Limits on sign-ups, comments and player mail (maintenance task 4)

- **Sign-ups:** at most 5 accounts an hour from one network address, in every mode (429 over it, nothing changed).
- **Comments:** at most 6 in 60 seconds per player, across every place; over it, the page keeps what was typed and
  the way back. Comment moderators are not limited.
- **Player mail:** at most 10 messages in 10 minutes; the game's own mail and abuse reports are never limited.
- **Each number is a setting** with a range (Sign-ups and accounts; Chat and player mail), added by upgrade step
  `0005-abuse-limits`. 1.1.2's own controls are unchanged.

More: [the task's record](MAINT4-20261130.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-4-main-to-110-dev-and-the-games-own-limits-on-sign-ups-comments-and-player-mail).

### No session file for a visitor who keeps no cookies (maintenance task 2)

- **A client that keeps no cookies no longer leaves a session file on each visit** (crawlers, link checkers, uptime
  monitors). A page keeps a session only for a visit that needs one; `cron.php` makes none.
- **The forms of a visitor who is not signed in carry a signed token** with a form cookie, `rzform` (HttpOnly,
  SameSite=Lax, Secure over HTTPS, two hours), signed with the install's own secret (upgrade step
  `0004-anonymous-form-secret`). A refused form answers as before: "Invalid form submission." (403).

More: [the task's record](MAINT2-20261130.md) and
[its changes](CHANGES-FROM-1.1.2.md#maintenance-task-2-no-session-file-for-a-visitor-who-keeps-no-cookies).

### For hosts

- **The update check is on after the upgrade** (the host guide, section 9, "The update check"). It needs daily
  maintenance (section 7) and PHP's `openssl` extension, and makes one HTTPS request a day to `api.github.com`. On a
  server with no outgoing connections every check fails at the connect stage: turn it off in Settings, Server and
  mail. A fork can name its own repository (`UPDATE_CHECK_URL`, and `UPDATE_CHECK_CAFILE` for a private CA).
- **SMTP mail is a choice in the configuration file** (the host guide, section 11): `MAIL_TRANSPORT`, `SMTP_HOST`,
  `SMTP_PORT`, `SMTP_SECURITY`, `SMTP_USER`, `SMTP_PASS` and the optional `SMTP_CAFILE`. TLS needs `openssl`. After any
  change, send a new test mail from the Account mail page and confirm it: account mail stays on when the transport
  changes.
- **Mail names its sender,** "Legend of the Green Dragon" by default: set your game's own name in Settings, Server and
  mail, "Sender name for game mail", or empty it to send the address alone (the host guide, section 11).
- **The host checklist** is the host guide's section 14: TLS and the proxy, with Strict-Transport-Security, sessions
  and cookies, internal files, isolation and the database privileges, backup with a tested restore, monitoring, daily
  maintenance, abuse control, mail, logs, staff, what runs, and the license. If you copied an earlier sample rule file,
  add its Strict-Transport-Security line. Section 15 lists the personal data the game keeps; section 16 says which
  flag opens each staff page and what each records.
- **What deleting a character removes** is in the host guide, section 7. Copies outside the database (backups, the web
  server's logs, the session folder) are yours to handle.
- **The sign-up limit counts the connecting address.** Behind a proxy or a CDN, set the visitor's real address (the
  host guide, section 6), or every visitor shares one count of 5 an hour.
- **Keep the session folder's cleanup:** a signed-in player who leaves without signing out still leaves a file (the
  host guide, section 1).
- **A module's staff page joins the staff shell** when it calls `superusernav()`, and its link in the `superuser` hook
  becomes an entry under World, Module editors (the module author guide, section 3). A module's one-way staff action
  asks on a page from the server with `resurrection_staff_question()` (its section 3, "Asking first").
- **The staff flags have new names,** each saying what it opens; every account keeps the flags it holds.
- **The Human and Dwarf race modules offer their villages** to the mount and companion editors only with the Cities
  module active, as their other village hooks did; a module adding places through `stablelocs` or `camplocs` is
  offered as before.
- **Staff home's Daily maintenance tile** says "Late" after a game day and an hour (seven hours with four game days a
  day); a schedule every 15 minutes, as the host guide asks, never gets there.

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, upload the new version
into a new folder beside the old one, then apply the upgrade with a shell or with `setup.php` and a new token file.
Until the steps are done, the game shows "Upgrade Needed".

- **From `1.1.0-rc.3`:** no step runs; the files change.
- **From `1.1.0-rc.2`:** one step runs: `0010-mail-from-name`.
- **From `1.1.0-rc.1`:** three steps run, in order: `0008-game-settings-cleanup`, `0009-instantexp-stored-as-shown` and
  `0010-mail-from-name`.
- **From `1.0.0`, or from `1.0.0-rc.2` to `1.0.0-rc.5`:** seven steps run, in order: `0004-anonymous-form-secret`,
  `0005-abuse-limits`, `0006-plain-login-banner`, `0007-update-check`, `0008-game-settings-cleanup`,
  `0009-instantexp-stored-as-shown` and `0010-mail-from-name`.
- **From `1.0.0-rc.1`:** nine steps run, in order: `0002-signin-limits`, `0003-utf8-seed-text`, then the seven above.
- **See them before they run.** With a shell, in the new folder, with `LOGD_DBCONNECT` set as for the install,
  `php scripts/upgrade.php --dry-run` lists the pending steps by name and changes nothing, and
  `php scripts/upgrade.php --backup-confirmed` applies them. Without a shell, `setup.php` shows what the upgrade
  changes before you press Upgrade.
- **A fresh install** makes the same rows itself and records every step; nothing needs to run.

What each step does:

- `0004-anonymous-form-secret` makes the install's secret for the visitors' form tokens: 32 random bytes, in the setting
  `anon_form_secret`. It is not on the Settings page, and the game never shows or logs it.
- `0005-abuse-limits` adds the five limit settings with their defaults (`signup_hourly`, `comment_post_limit`,
  `comment_post_window`, `mail_send_limit`, `mail_send_window`) and an index on the mail table by sender.
- `0006-plain-login-banner` stores the new login banner only where the stored one is still 1.1.2's default, exactly.
- `0007-update-check` adds the setting `update_check`, on.
- `0008-game-settings-cleanup` deletes eight settings rows nothing reads (`show_notices`, `notify_on_warn`,
  `notify_on_error`, `notify_address`, `notify_every`, `newdaycron`, `dictionary` and `defaultsuperuser`), stores
  `charset` as `UTF-8`, and sets the languages players can choose to English alone only where the list is still
  1.1.2's six-language default, exactly.
- `0009-instantexp-stored-as-shown` stores `instantexp` as `0` where it is stored empty, and changes no other value.
- `0010-mail-from-name` adds the setting `mailfromname`, "Legend of the Green Dragon".

A value already stored is kept by every step: a banner, a list or a name you wrote stays.

## After upgrading, check

1. The "Upgrade Needed" page is gone, and the footer reads "Version: Resurrection 1.1.0, based on LoGD 1.1.2
   Dragonprime Edition".
2. The host guide's section 8 checks pass: the configuration file and the token file give an empty page or a refusal,
   a refused path gives 404 or 403, and the home page sends its security headers.
3. **The staff pages:** sign in as an administrator and open Staff home. The navigation lists Players, World, Game and
   Records; each page opens in the same frame, with the credits in the footer. On a phone the navigation is the Menu.
4. **Staff home's tiles:** Daily maintenance says when maintenance last ran and how; Account mail, the update check
   and Sign-ups each say their state in words.
5. **Settings:** the ten groups, the find box and the setup checklist. Change one setting and save: only that one is
   stored, with a game log line. "Sender name for game mail" reads "Legend of the Green Dragon" or the name you stored.
6. **The staff flags:** each staff account's Staff flags tab names its flags by what they open, and the account
   still has every flag it had.
7. **A question from the server:** on Bans, press a ban's Lift ban. The next page asks, naming the ban and the accounts
   it matches; press Cancel, and the ban is still listed.
8. **A test mail:** on the Account mail page, send a test mail. It arrives from the sender name; with SMTP, SPF, DKIM
   and DMARC still pass.
9. **The host checklist:** work through the host guide's section 14 for your server.

## Before 1.1.0

Jim's decisions of 2026-12-01 and 2026-12-04: before `1.1.0`, SMTP mail is tested against a real mail service, the
update check's daily result is seen on a server, and a test mail's From header carries the sender name. All three are
done, on Jim's server: the update check's result on 2026-12-02 (maintenance task 12); SMTP on 2026-12-04, on
`1.1.0-rc.2`, through a relay on port 587 with STARTTLS, the test mail arriving with SPF, DKIM and DMARC passing, and
account mail's confirmation, verification and password recovery all working; and on 2026-12-05, on `1.1.0-rc.3`, a
test mail from the Account mail page arriving from "Legend of the Green Dragon", with SPF, DKIM and DMARC passing.

## Known issues

Carried from `1.0.0` (its notes, "Known issues"), all still true except where maintenance tasks 4 to 6 changed them:

- **Mail is best effort,** through PHP's `mail()` or an SMTP server the host names (maintenance task 6). A message that
  cannot be handed over is logged and the game goes on; until the host turns account mail on there is no recovery by
  email.
- **Abuse controls:** the game limits sign-ups in every mode, and comments and player mail over time, besides sign-in
  throttling. Anything beyond those, such as a CAPTCHA or limits at the web server, is the operator's.
- **Plain refusals:** the limit refusals in the mail window and for a comment on the MoTD are framed in the window,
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
- **Local play's update check** starts off; turn it on in Settings only if the local game can reach GitHub.

In the staff pages, found by the admin area survey (maintenance task 8a, `docs/MAINT8A-20261201.md`), each placed in a
step of the admin area overhaul:

- **Referring sites holds what browsers send.** A browser following a link from another site usually sends only that
  site's address (`https://example.org/`), not the page, so the list shows sites, each with its home address. A site
  that sends no referrer at all is not recorded.
- **The Dwarf race module's companion, the Grizzly Bear, is stored at the module's village, Qexelcrag,** as 1.1.2's
  module stored it, and without the Cities module that is no place, so no camp offers it. Since maintenance task 16 the
  companion editor says it is available nowhere; choose a place there to offer it. No row is changed for you: it stays
  where the 1.1.2 module puts it (Jim's decision of 2026-12-05).

## Licenses and credits

- **The game's code and text:** Creative Commons Attribution-NonCommercial-ShareAlike 2.0, with the LoGD terms in
  `LICENSE.txt`, 1.1.2's own license file, unchanged. The project is noncommercial. Resurrection's modifications and
  additions are Copyright (c) 2026 Phoenix 2:33 LLC, under the same terms. The original authors' copyright notices and
  credits stay as they are, and the game shows them on every page.
- **The art:** original art by Phoenix 2:33 LLC, under Creative Commons Attribution-ShareAlike 4.0 (`assets/LICENSE`).
- **Fonts and tools:** under their own licenses, the fonts under the SIL Open Font License 1.1
  (`THIRD-PARTY-LICENSES.md`).

The game credits Resurrection on every page and popup, on its own line under the original authors' credit: "A Phoenix
2:33 LLC Project by Jim Lunsford", linking to https://phoenix233.com and https://jimlunsford.com. This is the credit
section 4(d) of CC BY-NC-SA 2.0 describes: in a derivative work "at a minimum such credit will appear where any other
comparable authorship credit appears and in a manner at least as prominent as such other comparable authorship
credit". `NOTICE` quotes section 4(d) in full and adds no term of its own.

## Status

- **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md).
  Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game
  to the public. **No independent security review** has been done.
- **The two lists:** the project's gates, each met with its evidence (`docs/SECURITY-STATUS.md`, "Public hosting: the
  project's gates"), and the host checklist that each host completes on their own server (the host guide, section
  14). `project.json` sets `public_game_hosting_approved` to `true` from `1.1.0` (Jim's decision of 2026-12-05);
  `commercial_use_approved` stays `false`, as the license is noncommercial.
- **A full release,** marked Latest, after `1.0.0`; its test builds stay pre-releases. `1.1.0` adds only the tasks Jim
  named, with no new gameplay or art.
- **Released** on 2026-12-05, the latest release (tag `v1.1.0`).
