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
thing: the mail's From header carried only the address, so a mail program showed the bare address where a sender's
name belongs. This build adds that name (maintenance task 19) and nothing else. It is a candidate for hosts and players
to try, not the release: run it on a test server, or on a server whose backup you have taken and can restore.

Players and staff see no other change.

## What changed since 1.1.0-rc.2

### The sender name in mail (maintenance task 19)

- **Every mail the game sends names its sender,** beside the address: `From: "Legend of the Green Dragon"
  <game@example.org>`, where it sent the address alone (`From: game@example.org`), as 1.1.2 did. It holds for both
  transports, PHP's `mail()` and SMTP, and for every mail: account mail, the new-mail notices, the character expiry
  warning and the petition mail.
- **The name is a setting:** "Sender name for game mail" (`mailfromname`), in Settings, Server and mail, under Sender
  address for game mail, with its help. Its default is "Legend of the Green Dragon"; a blank name sends the address
  alone, exactly as before. It takes at most 64 characters on one line: a save refuses a line break or any other
  control character, and a refused value comes back with the other changes kept, nothing stored. A name outside plain
  ASCII is sent as RFC 2047 encoded words, and mail programs show it as written.
- **What stays the same:** the sender address and its checks, and with SMTP the envelope sender (`MAIL FROM`), which
  stays the bare address. SPF, DKIM and DMARC check the address and its domain, never the name.
- **Upgrade step `0010-mail-from-name`** stores the default name where no name is stored (Upgrading, below).

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, upload this build into a
new folder beside the old one, then apply the upgrade with a shell or with `setup.php` and a new token file. Until the
steps are done, the game shows "Upgrade Needed".

- **From `1.1.0-rc.2`:** one step runs:
  - `0010-mail-from-name`: adds the setting `mailfromname`, "Legend of the Green Dragon". A value already stored is
    kept. No other row changes.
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
   mail and reads "Legend of the Green Dragon" (or the name you stored). Set your game's own name if you like and save.
4. **A test mail's From:** on the Account mail page (Game, Account mail), send a test mail. In the mail program it
   arrives from the sender name, and the message's From header reads `"<the name>" <the sender address>`; with SMTP,
   SPF, DKIM and DMARC still pass.

## Before 1.1.0

Jim's decision of 2026-12-01: before `1.1.0`, SMTP mail is tested against a real mail service, and the update check's
daily result is seen on a server. Both are done: the update check's on 2026-12-02, and SMTP on 2026-12-04, on
`1.1.0-rc.2`. **Jim's retest remains** (his decision of 2026-12-04): on this build, one test mail from the Account mail
page, checking that its From header carries the sender name. Then the `1.1.0` version commit.

## Known issues

Carried from `1.1.0-rc.2` (its notes, "Known issues"), all still true:

- **Some staff actions ask first only in the browser:** lifting a ban, closing a petition, allowing a sign-in without
  confirmation, and every Delete on the staff lists ask in a dialog the browser shows; with JavaScript off they act
  without asking. Modules' Deactivate and Uninstall, the dangerous settings, the title reset and Rebuild Sites ask on a
  page from the server. A server-side question for these comes after `1.1.0`.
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
