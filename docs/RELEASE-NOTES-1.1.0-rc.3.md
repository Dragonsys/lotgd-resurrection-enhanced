# Release notes: Legend of the Green Dragon - Resurrection 1.1.0-rc.3

2026-12-04. Cut by `docs/RC-CUT-CHECKLIST.md` on the maintainer's go; the tag is `v1.1.0-rc.3`. The third test build
of `1.1.0`, the release after `1.0.0` (there is no `1.0.1`). Each change is recorded in full in
`docs/CHANGES-FROM-1.1.2.md`, and `docs/RELEASE-NOTES-1.1.0.md` describes every task in more detail. Read with the
`1.1.0-rc.2` notes, `docs/RELEASE-NOTES-1.1.0-rc.2.md`, the `1.1.0-rc.1` notes, `docs/RELEASE-NOTES-1.1.0-rc.1.md`,
and the `1.0.0` notes, `docs/RELEASE-NOTES-1.0.0.md`: everything there still holds unless this page says otherwise.

## What this test build is for

`1.1.0-rc.2` passed Jim's server test on 2026-12-04, upgraded from `1.1.0-rc.1` on PHP 8.4 with MariaDB 10.11. On the
same server SMTP was tested through a real mail service, the last test before `1.1.0`: the test mail arrived with SPF,
DKIM and DMARC passing, and account mail's confirmation, verification and password recovery worked. The test found one
thing: the mail's From header carried only the address, so a mail program showed the bare address where a sender's name
belongs. This build adds that name (maintenance task 19). Jim placed more tasks before its cut (his decisions of
2026-12-04 and 2026-12-05): every action that cannot be undone, a staff member's or a player's, asks on a page from the
server (maintenance tasks 20 and 21); the account editor in plain words (task 21); the in-game About and License pages,
with six small fixes (task 22); the "Debug output" staff flag's fix (task 22b); the developer's event triggers (task
22c); the debug lines' color codes and the trigger list's layout (task 22d); the trigger list's turned-off events and
chances, a module's table check and debug lists (task 22e); and, with known bugs fixed before `1.1.0`, the trigger list
with the data cache on and a module table's `enum` and `set` values (task 22f). It is a candidate for hosts and players
to try, not the release: run it on a test server, or on a server whose backup you have taken and can restore.

## What changed since 1.1.0-rc.2

Newest first. Every address, form field and token stays as it was, but for the one field a question's answer adds,
`confirmed`, the account editor's beta field, which is gone, the list that Dag's Close now carries in its address, and
the form token an event trigger now sends.

### The trigger list with the data cache on, and `enum` and `set` values (maintenance task 22f)

- **With the 1.1.2 data cache on, a developer's trigger list always shows the turned-off events.** The game's draw and
  the list keep a place's events in two cache entries: the draw's holds the active modules' events, as before, and the
  list's holds the turned-off ones too. They shared one entry for 15 minutes, so after a player's draw the list left out
  the turned-off events until it ran out. The host checklist still says to keep the data cache off.
- **A module's table keeps an `enum`'s or a `set`'s values as the module writes them.** `enum('Warrior','Mage')` is
  made as written, not as `enum('warrior','mage')`, so a value stored as `Mage` reads back as `Mage`, and a second table
  check changes nothing. A table made before this build, its values in lower case where the module writes capitals, is
  changed once, at the module's next table check, to the values as the module writes them, with each stored value
  (`mage` becomes `Mage`). No table that the game or a module shipped with it makes has such a column.
- **Tests only:** task 22e's run in CI stopped on its new test's own helper, which read PHP's messages as its data. A
  test now fails on any PHP message its own PHP process prints, and names it. Nothing in the game changed for that.

### Turned-off events and chances in the trigger list, `synctable()`, debug lists (maintenance task 22e)

- **Every turned-off event in a developer's trigger list reads "Turned off", with no button.** For a staff member who
  also manages modules, the list holds the events of modules that are turned off. Each now shows its name and "Turned
  off", secured or not, as the seven secured forest events have since task 22d, and a form that names one is refused:
  "Event unavailable.", with the way back to the village. Until now such a trigger ran only the event's first page, as
  in 1.1.2: its next link found the module off. To test an event, turn its module on.
- **The list's Normalized Chance is the game's own draw.** It is worked out over the active events only, as the draw is,
  so the active events' chances add up to 100: in a forest of eight events of equal chance with two turned off, each
  active event reads 16.667, its chance in play, where the list read 12.5. A turned-off event's Normalized Chance is a
  dash; its Raw Chance reads as before.
- **A module's table check, `synctable()`, changes a table only where it differs from the module's description of it.**
  It read every existing column as allowing NULL, and on MySQL 8.4 an integer column declared with a width, such as
  `int(11)`, as changed, so each call altered those columns to the definitions they already had, and an `enum` column
  a module made with capitals to its values in lower case, the stored values with them. It now reads NULL, a default,
  an integer's type and an `enum`'s values as each server reports them, on MariaDB and MySQL alike: a second call
  changes nothing, and a real difference is still made. Its changes name each column and key in backticks, so a column named with a word
  the server reserves, such as `order`, can be changed. No module shipped with the game calls it.
- **With the "Debug output" staff flag, a debug list of values closes each value's colors inside it,** as a line of text
  does since task 22d: a value's color no longer runs on into the page, and the list keeps its indented shape.

### Debug lines read as text, and the trigger list (maintenance task 22d)

- **With the "Debug output" staff flag, a debug line shows its colors and line breaks, not their codes.** The dragon's
  four lines when you face it, and a slow event's line, ended in `` `n ``, the game's code for a line break; each now
  ends its line. A module's table lines keep their SQL's backticks, and a saved preference's line shows the value as
  text.
- **A developer's trigger list sits each row's name and chances beside its button,** in all five places. For a staff
  member who also manages modules, an inactive secured event (one of the seven forest events that ask first) is listed
  with "Turned off" and no button: the game does not run it, and still refuses a form that names it. An inactive event
  of another kind kept its button until task 22e (above).

### A developer's event triggers start their events (maintenance task 22c)

- **The staff flag "Developer tools in play" can force an event again.** With it, the forest, the village, the
  gardens, the inn and the graveyard list their events under "Special event triggers", each to start that event for a
  test. Each was 1.1.2's link, and the game has started an event only from a form since before `1.0.0`, so every one
  was refused: "That action has expired. Nothing was changed." Each is now a button with the event's name, sending
  the form; an event that asks first ("Continue this encounter?") asks, and nothing is spent until you go on. The
  list's third heading reads "Normalized Chance", and with the "Debug output" flag an event that takes a second or more
  no longer stops the page: its debug line names the place and the event.

### The Debug output staff flag no longer stops pages (maintenance task 22b)

- **With the "Debug output" staff flag on, every page opens.** The flag writes a note on each module hook into the
  page's source, one line for each value the hook is given, and a value with nothing in it stopped the page with an
  error: Accounts and Bans, the bio of a character in no clan, and a forest fight. A staff member with the flag could
  not open Accounts to turn it off. Every value is now written as text (an empty one as `null`, a yes or no as `true`
  or `false`), cut to 25 characters, and none can end the note early. Every staff page and every page a player
  reaches from the village was opened with the flag on.

### The About and License pages, and six small fixes (maintenance task 22)

- **The About page** says what the game is now ("About Resurrection") and who made it ("Who made Resurrection"), then
  1.1.2's text under its own heading, "The original game, in its authors' words", word for word, as its authors asked.
  The server's own section (About the operator, in Settings, Server and mail) is still under it.
- **The License page** starts with "The licenses today", in plain words: the code and text under CC BY-NC-SA 2.0 with
  the terms in `LICENSE.txt`, Resurrection's changes under the same license, the art under CC BY-SA 4.0, the fonts
  under the SIL Open Font License 1.1, and what `LICENSE.txt` asks of a public server, with links to `LICENSE.txt`,
  `NOTICE` and `assets/LICENSE` as they stand for this build. MightyE's 1.1.2 explanation follows as history.
- **A founder's Step down asks on a page from the server,** giving the new rank and saying whether another founder of
  the clan can make them founder again; for a clan's only founder it cannot be undone.
- **A buff text holding a word in angle brackets,** such as a name with `<b>`, no longer stops every page the player
  opens: the text is kept as written, the buff works, and one debug log line names it. A module's buff text should
  not hold `<word>` (`docs/MODULE-AUTHOR-GUIDE.md`).
- **The account editor:** the Staff flags row has one line of help, as every other row has, and the page build time
  reads in units ("52.4 seconds", "6 minutes 39 seconds").
- **A clan's page** writes the short name in its membership line as its title does, `<Ember>`.
- **`index.php`** with no query writes no warning under PHP's built-in server.

### The account editor in plain words; a player's one-way actions ask first (maintenance task 21)

- **An account's page in Accounts says what each field is:** ten tabs in plain words (Account, Character, Stats, While
  dead, Gold and gear, Daily and personal, Clan, Staff flags, Records and stored values, Companions and fight), a line
  of help where a field is not plain, and a Yes and a No for a yes or no field.
- **The stored values show as text,** decoded and read-only: the links the player may follow, dragon points, buffs with
  their rounds left, preferences, companions and the fight in progress. One that cannot be read shows "Unreadable" and
  its size. Beside the address, whether the player confirmed it. 1.1.2's beta field, which did nothing, is gone.
- **Deleting your own character and removing a clan member ask on a page from the server,** saying what is lost. No
  page asks in the browser any more. For module authors: `resurrection_confirm_attribute()` is gone; use
  `resurrection_staff_question()`.
- **Smaller fixes:** a clan page's title shows its short name; "Updating clan names" shows only when a name changed;
  the moderation overview lists a full page; Untranslated texts reads the game's default language for an account that
  never chose one; Dag's Cancel goes back to the list Close was pressed on.

### One-way staff actions ask on a page from the server (maintenance task 20)

- **Every staff action that cannot be undone asks first, on a page from the server,** and never in a browser dialog:
  deleting an account, Grant New Day, Fix Broken Navs, Allow sign-in without confirmation, Lift ban, blocking a bio or
  a clan's description, Web maintenance's new address and Turn off, every Delete on the World lists, the Message of the
  day and the news, and Dag's Close and Clean up. The question names what it acts on and what is lost; nothing changes
  until its button is pressed, and Cancel is a link back. With scripts off these acted without asking before.
- **What can be set back asks nothing:** a petition's Close, a ban of any length, and moderation's Delete checked
  comments and Delete checked and ban (the audit restores comments).
- **Moderation names a clan's hall** ("Clan hall: Order of the Ember") in place of its key. Dag's Bounty Lists and
  Referring sites choose their view and order on the page. Untranslated texts names your language.

### The sender name in mail (maintenance task 19)

- **Every mail the game sends names its sender,** beside the address: `From: "Legend of the Green Dragon"
  <game@example.org>`, where it sent the address alone (`From: game@example.org`), as 1.1.2 did. It holds for both
  transports, PHP's `mail()` and SMTP, and for every mail: account mail, the new-mail notices, the character expiry
  warning and the petition mail.
- **The name is a setting:** "Sender name for game mail" (`mailfromname`), in Settings, Server and mail, under Sender
  address for game mail. Its default is "Legend of the Green Dragon"; a blank name sends the address alone, exactly as
  before. It takes at most 64 characters on one line. A name outside plain ASCII is sent as RFC 2047 encoded words.
- **What stays the same:** the sender address, and with SMTP the envelope sender (`MAIL FROM`), the bare address. SPF,
  DKIM and DMARC check the address and its domain, never the name.
- **Upgrade step `0010-mail-from-name`** stores the default name where no name is stored (Upgrading, below).

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, upload this build into a
new folder beside the old one, then apply the upgrade with a shell or with `setup.php` and a new token file. Until the
steps are done, the game shows "Upgrade Needed".

- **From `1.1.0-rc.2`:** one step runs:
  - `0010-mail-from-name`: adds the setting `mailfromname`, "Legend of the Green Dragon". A value already stored is
    kept. No other row changes. Maintenance tasks 20 to 22f change nothing in the game's own tables.
- **From `1.1.0-rc.1`:** three steps run, in order: `0008-game-settings-cleanup`, `0009-instantexp-stored-as-shown`
  (the `1.1.0-rc.2` notes, "Upgrading", say what each does), then `0010-mail-from-name`.
- **From `1.0.0`, or from `1.0.0-rc.2` to `1.0.0-rc.5`:** seven steps run, in order: `0004-anonymous-form-secret`,
  `0005-abuse-limits`, `0006-plain-login-banner`, `0007-update-check` (the `1.1.0-rc.1` notes, "Upgrading from 1.0.0",
  say what each does), then the three above.
- **From `1.0.0-rc.1`:** nine steps run, in order: `0002-signin-limits`, `0003-utf8-seed-text`, then the seven above.
- **See them before they run.** With a shell, in the new folder, with `LOGD_DBCONNECT` set as for the install,
  `php scripts/upgrade.php --dry-run` lists the pending steps by name and changes nothing.
  `php scripts/upgrade.php --backup-confirmed` then applies them. Without a shell, `setup.php` shows what the upgrade
  changes before you press Upgrade.
- **A fresh install** makes the same rows itself and records all ten steps; nothing needs to run.

Nothing else in the database changes in this build.

## After upgrading, check

1. The "Upgrade Needed" page is gone, and the footer reads "Version: Resurrection 1.1.0-rc.3, based on LoGD 1.1.2
   Dragonprime Edition".
2. The host guide's section 8 checks pass: the configuration file and the token file give an empty page or a refusal,
   a refused path gives 404 or 403, and the home page sends its security headers.
3. **The sender name:** open Settings, Server and mail. "Sender name for game mail" is under Sender address for game
   mail and reads "Legend of the Green Dragon" (or the name you stored).
4. **A test mail's From:** on the Account mail page (Game, Account mail), send a test mail. In the mail program it
   arrives from the sender name, and the message's From header reads `"<the name>" <the sender address>`; with SMTP,
   SPF, DKIM and DMARC still pass.
5. **A question from the server:** on Bans, press a ban's Lift ban. The next page asks, naming the ban and the accounts
   it matches; press Cancel, and the ban is still listed.
6. **The account editor:** in Accounts, open an account's Edit. The ten tabs name each field in plain words; Records
   and stored values shows the stored values as text. Save with nothing changed: nothing is stored.
7. **The About and License pages:** from the home page, About LoGD shows "About Resurrection" and "Who made
   Resurrection" above the original text; License Info shows "The licenses today", and its three links open the
   license files at `v1.1.0-rc.3`.

## Before 1.1.0

Jim's decision of 2026-12-01: before `1.1.0`, SMTP mail is tested against a real mail service, and the update check's
daily result is seen on a server. Both are done: the update check's on 2026-12-02, and SMTP on 2026-12-04, on
`1.1.0-rc.2`. **Jim's test of this build remains** (his decisions of 2026-12-04), on his server, upgraded from
`1.1.0-rc.2`:

- **The From header:** one test mail from the Account mail page, its From header carrying the sender name.
- **The server questions:** a staff action that cannot be undone, and a player's, each asking on a page from the
  server, with Cancel changing nothing.
- **The account editor:** the tabs, the help lines and the stored values as text.
- **The About and License pages:** their new sections above the 1.1.2 authors' text, and the license links.

Then maintenance task 23, the `1.1.0` version commit.

## Known issues

Carried from `1.1.0-rc.2` (its notes, "Known issues"), all still true but the first of its list: since maintenance tasks
20 and 21, no action asks only in the browser. The one maintenance task 22 found, the "Debug output" staff flag stopping
Accounts and Bans, is fixed in this build (maintenance task 22b, above), and so are the three that task 22d listed
here: `synctable()`'s needless changes, the trigger list's Normalized Chance and a turned-off event's first page
(maintenance task 22e, above), and the two that task 22e listed here: the trigger list with the data cache on, and an
`enum`'s or a `set`'s values in lower case (maintenance task 22f, above).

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
- **Mail is best effort:** a message that cannot be handed to the transport is logged, and the game goes on.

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

- **A test build.** `1.1.0-rc.3` is a candidate for `1.1.0`, not the release. It is published as a pre-release; the
  latest release stays `1.0.0`.
- **No independent security review** has been done.
- **Not certified for public game hosting.** `project.json` keeps `public_game_hosting_approved` at `false`. What
  stands between a server and a public game is in two lists: the project's gates, met or open with their evidence
  (`docs/SECURITY-STATUS.md`, "Public hosting: the project's gates"), and the host checklist that each host completes
  on their own server (the host guide, section 14).
