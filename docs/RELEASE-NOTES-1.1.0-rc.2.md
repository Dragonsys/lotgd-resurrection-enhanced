# Release notes: Legend of the Green Dragon - Resurrection 1.1.0-rc.2

2026-12-04. Cut by `docs/RC-CUT-CHECKLIST.md` on the maintainer's go; the tag is `v1.1.0-rc.2`. The second test build
of `1.1.0`, the release after `1.0.0` (there is no `1.0.1`). Each change is recorded in full in
`docs/CHANGES-FROM-1.1.2.md`, and `docs/RELEASE-NOTES-1.1.0.md` describes every task in more detail. Read with the
`1.1.0-rc.1` notes, `docs/RELEASE-NOTES-1.1.0-rc.1.md`, and the `1.0.0` notes, `docs/RELEASE-NOTES-1.0.0.md`:
everything there still holds unless this page says otherwise.

## What this test build is for

`1.1.0-rc.1` put maintenance tasks 2 to 7 on a real server. Since then the admin area overhaul rebuilt every staff
page (maintenance tasks 11 to 17), CI gained a third database (task 10), and task 18 closed the overhaul's loose ends
and wrote the host's lists. All of it has run only on local test installs and in CI so far. This build puts it on a
real server, upgraded from `1.1.0-rc.1` and from `1.0.0`. It is a candidate for hosts and players to try, not the
release: run it on a test server, or on a server whose backup you have taken and can restore.

Players see almost no change: the game itself is as in `1.1.0-rc.1`. Staff see new pages throughout.

## What changed since 1.1.0-rc.1

Maintenance tasks 10 to 18, newest first, in short. Every address, action, form field and token stayed as it was in
each task, and so did who may open each page; the one new form field is named below.

### Bulk module actions, referring sites over https, and the host's lists (maintenance task 18)

- **The Modules list's bulk Deactivate and Uninstall ask first** on a page from the server, naming every module chosen
  and, for Uninstall, what each loses for good, with counts. Nothing changes until its button is pressed, and with
  JavaScript off it still asks. The answer carries one new hidden form field, `confirmed`.
- **Referring sites records visitors from `https://` pages,** grouped by site with those from `http://` pages, and
  Rebuild Sites reads both. A link from the game's own site is still not recorded.
- **Stats' choices:** Totals and averages, Top referring players, Last sign-ins by day. **The game log** gives ages in
  words ("3 hours 5 minutes ago"). **The drinks module's preference** says "Drunkenness".
- **The fresh install's defaults name `instantexp` once;** what it stores is unchanged. **Local play** starts with the
  update check off.
- **The host guide's new sections:** the host checklist (section 14), with the Strict-Transport-Security header, which
  the sample rules now send, and the database privileges install, upgrade and play need; the personal data the game
  keeps (section 15); and what staff find where, with the flag that opens each page and what it records (section 16).

### Modules, the game log, stats, referring sites and the translator (maintenance task 17)

- **Modules opens on every installed module,** grouped by category, with the categories and "Not installed" a filter
  on the page and named row buttons. A module's Deactivate and Uninstall ask first; Uninstall says what is deleted for
  good, with counts and the module's own uninstall step.
- **The game log** has a category filter, a find and a date range, 50 entries a page. **Stats** reads in units.
  **Referring sites** gives ages in words, and Rebuild Sites explains itself and asks first.
- **The translator's T links show only when turned on,** with a switch on Untranslated texts and Staff home.
- **Plainer text** in the drink, Message of the day, title and mount editors; the title reset asks first.

### The World pages (maintenance task 16)

- **Every World list is a table you can read on a phone,** with a caption, named columns and one Actions column; every
  Delete asks first. The creature levels and the weapon and armor dragon kills are one filter on the page.
- **The Masters and Taunts help names the pronoun codes the right way round** (text only; the codes are unchanged).
- **The mount and companion editors offer only places this game has;** one stored at a place that needs the Cities
  module says "Available nowhere" and keeps it until you choose another.
- **Moderation, accounts and bans:** a quick ban with its reason emptied is refused; plainer names for several buttons.

### Accounts, bans, petitions and moderation (maintenance task 15)

- **Every list is a table,** with cards on a phone and 44px targets. Accounts opens on every account, most recently on
  first, 50 a page. **Bans** opens on every ban in force, soonest ending first; Lift ban asks first; Add a ban has no
  default reason and refuses one left empty.
- **The staff flags are named by what they open** on an account's Superuser Flags tab. Every account keeps the flags
  it holds.
- **Petitions** name their statuses in words, each settable from the list; Close asks first. **Moderation:** the Ban
  link's reason is escaped once; 25 comments a page; the staff's place is Staff chat.

### Staff home (maintenance task 14)

- **Staff home is a dashboard:** health tiles for daily maintenance, account mail, the update check and sign-ups; what
  waits for staff; and the game log's last ten lines, each part only for staff whose flags open its page. The staff
  chat has its own page, Staff chat.

### The staff shell (maintenance task 13)

- **Every staff page has one frame and one navigation:** Staff home; Players, World, Game and Records; Back to the
  game; only the entries an account's flags allow. Each page is named as its entry and keeps its address and keys. The
  footer is the game's own, with the credits, the license and the attribution line.

### Settings (maintenance tasks 11 and 12)

- **Ten groups instead of 28 tabs,** with a find box, plain labels and help, a setup checklist and a save bar. Nine
  settings ask first on a page that shows each change from old to new and what it will do.
- **A save stores only the settings you changed,** and a refused value comes back with your other changes kept.
- **Upgrade steps `0008-game-settings-cleanup` and `0009-instantexp-stored-as-shown`** delete eight settings rows
  nothing reads and store `instantexp` as `0` where it was empty (Upgrading, below).

### MariaDB 10.11 (maintenance task 10)

- **MariaDB 10.11 is supported and tested on every change,** beside MariaDB 11.4 and MySQL 8.4, and CI upgrades the
  latest full release as well as the newest test build on every change.

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, upload this build into a
new folder beside the old one, then apply the upgrade with a shell or with `setup.php` and a new token file. Until the
steps are done, the game shows "Upgrade Needed".

- **From `1.1.0-rc.1`:** two steps run, in order:
  - `0008-game-settings-cleanup`: deletes eight settings rows nothing reads (`show_notices`, `notify_on_warn`,
    `notify_on_error`, `notify_address`, `notify_every`, `newdaycron`, `dictionary` and `defaultsuperuser`), stores
    `charset` as `UTF-8`, and sets the languages players can choose to English alone only where the list is still
    1.1.2's six-language default, exactly. A list you wrote is kept.
  - `0009-instantexp-stored-as-shown`: stores `instantexp` as `0` where it is stored empty, and changes no other value.
- **From `1.0.0`, or from `1.0.0-rc.2` to `1.0.0-rc.5`:** six steps run, in order: `0004-anonymous-form-secret`,
  `0005-abuse-limits`, `0006-plain-login-banner`, `0007-update-check` (the `1.1.0-rc.1` notes, "Upgrading from 1.0.0",
  say what each does), then the two above.
- **From `1.0.0-rc.1`:** eight steps run, in order: `0002-signin-limits`, `0003-utf8-seed-text`, then the six above.
- **See them before they run.** With a shell, in the new folder, with `LOGD_DBCONNECT` set as for the install,
  `php scripts/upgrade.php --dry-run` lists the pending steps by name and changes nothing.
  `php scripts/upgrade.php --backup-confirmed` then applies them. Without a shell, `setup.php` shows what the upgrade
  changes before you press Upgrade.
- **A fresh install** makes the same rows itself and records all nine steps; nothing needs to run.

Nothing else in the database changes in this build: tasks 13 to 18 changed no table or row.

## After upgrading, check

1. The "Upgrade Needed" page is gone, and the footer reads "Version: Resurrection 1.1.0-rc.2, based on LoGD 1.1.2
   Dragonprime Edition".
2. The host guide's section 8 checks pass: the configuration file and the token file give an empty page or a refusal,
   a refused path gives 404 or 403, and the home page sends its security headers.
3. **The staff pages:** sign in as an administrator and open Staff home. The navigation lists Players, World, Game and
   Records; each page opens in the same frame, with the credits in the footer. On a phone the navigation is the Menu at
   the top.
4. **Staff home's tiles:** Daily maintenance says when maintenance last ran and how; Account mail, the update check
   and Sign-ups each say their state in words.
5. **Settings:** the ten groups, the find box and the setup checklist. Change one setting and save: only that one is
   stored, with a game log line. A change to one of the nine marked "Asks first" shows its confirmation page first.
6. **The staff flags:** each staff account's Superuser Flags tab names its flags by what they open, and the account
   still has every flag it had.
7. **Modules:** the list opens on the installed modules. Tick two and press Deactivate: the next page names both and
   changes nothing until you press its button (press Cancel).
8. **Referring sites:** after a visit from a link on another `https://` site, Records, Referring sites lists that site.
9. **The host checklist:** work through the host guide's section 14 for your server, Strict-Transport-Security among it.

## Before 1.1.0

Jim's decision of 2026-12-01: before `1.1.0`, SMTP mail is tested against a real mail service, and the update check's
daily result is seen on a server. The update check's was seen on Jim's server on 2026-12-02. **SMTP on a real mail
service remains:** on this build, with the configuration file's SMTP lines (the host guide, section 11), send a test
mail from Settings' Account mail page and confirm it through its link.

## Known issues

Carried from `1.1.0-rc.1` (its notes, "Known issues"), all still true except where the admin area overhaul fixed them:
the moderation Ban link's reason (task 15), the bans list's first view (task 15), the editors' Cities villages (task
16), and the one-way staff actions without a confirmation (tasks 15 to 18).

New in this build:

- **Some staff actions ask first only in the browser:** lifting a ban, closing a petition, allowing a sign-in without
  confirmation, and every Delete on the staff lists ask in a dialog the browser shows; with JavaScript off they act
  without asking. Modules' Deactivate and Uninstall, the dangerous settings, the title reset and Rebuild Sites ask on a
  page from the server.
- **Referring sites holds what browsers send.** A browser following a link from another site usually sends only that
  site's address (`https://example.org/`), not the page, so the list shows sites, each with its home address. A site
  that sends no referrer at all is not recorded.
- **Untranslated texts are not collected:** nothing has turned collection on since before `1.0.0`; the two settings for
  it are off the Settings page, and their rows stay.
- **Renaming the village** moves what the game stores at the old name and tells modules through the `changesetting`
  hook; a third-party module that keeps the name in its own settings and ignores the hook keeps the old one.
- **The staff navigation beside the page needs the browser's `::details-content` selector.** Without it, the
  navigation is the Menu at every width, closed until clicked; it works the same way.
- **Mail sent while the game address is not set** says "(Server URL not set or not valid)" where its link would be.
- **The Dwarf race module's Grizzly Bear** is stored at Qexelcrag, a place that needs the Cities module; the companion
  editor says it is available nowhere. Choose a place there to offer it.
- **Local play's update check** starts off; turn it on in Settings only if the local game can reach GitHub.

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

- **A test build.** `1.1.0-rc.2` is a candidate for `1.1.0`, not the release. It is published as a pre-release; the
  latest release stays `1.0.0`.
- **No independent security review** has been done.
- **Not certified for public game hosting.** `project.json` keeps `public_game_hosting_approved` at `false`. What
  stands between a server and a public game is in two lists: the project's gates, met or open with their evidence
  (`docs/SECURITY-STATUS.md`, "Public hosting: the project's gates"), and the host checklist that each host completes
  on their own server (the host guide, section 14).
