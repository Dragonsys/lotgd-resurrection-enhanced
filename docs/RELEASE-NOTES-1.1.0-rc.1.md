# Release notes: Legend of the Green Dragon - Resurrection 1.1.0-rc.1

2026-12-01. Cut by `docs/RC-CUT-CHECKLIST.md` on the maintainer's go; the tag is `v1.1.0-rc.1`. The first test build
of `1.1.0`, the release after `1.0.0` (there is no `1.0.1`). Each change is recorded in full in
`docs/CHANGES-FROM-1.1.2.md`. Read with the `1.0.0` notes, `docs/RELEASE-NOTES-1.0.0.md`: everything there still holds
unless this page says otherwise.

## What this test build is for

Maintenance tasks 2 to 7 changed how the game keeps sessions, how it protects the forms of visitors who are not signed
in, how it limits sign-ups, comments and player mail, what deleting a character removes, how it sends mail, and it
added a daily check for new releases. All of them have run only on local test installs so far. This build puts them on
a real server, upgraded from `1.0.0`, before the admin area overhaul begins. It is a candidate for hosts and players
to try, not the release: run it on a test server, or on a server whose backup you have taken and can restore.

The admin area overhaul is not in this build. The staff pages look and work as in `1.0.0`, with the known issues below.

## What changed since 1.0.0

Maintenance tasks 2 to 7, newest first. Maintenance task 9 checked one more report, the moderation page's Ban
link, and changed nothing (Known issues, below).

### The update check (maintenance task 7)

- **The game tells its administrators when a newer release is out.** Once a day, daily maintenance asks the project's
  GitHub releases for the latest full release. When it is newer than the running version, staff who can edit the
  game's settings see "Resurrection X.Y.Z is available. This server runs A.B.C." at the top of the Grotto and of Game
  Settings, with links to that release's notes and to the host guide's upgrade steps as they read in that release.
  Players never see it. Test builds (pre-releases) are never announced, and a `-dev` or test build counts as older
  than its release: a server on `1.1.0-dev` is told about `1.1.0`.
- **It is a notice only.** The game never downloads or installs anything; upgrading stays the host guide's section 9,
  done by hand.
- **On by default, and a host can turn it off:** Game Settings, Updates, "Check for updates". Off, the game makes no
  connection for it at all, and the Grotto and Game Settings say the check is off.
- **What it sends:** one HTTPS request a day, to GitHub's API, with a User-Agent naming Resurrection and its version,
  and nothing else about the server. The certificate and the host name are always checked, the whole check takes at
  most 10 seconds, and no page a player or a staff member opens ever connects: only daily maintenance does.
- **Game Settings shows the last check:** its time and outcome, and when it failed, the stage it stopped at
  (configuration, connect, TLS, response or version) and why. A failed check also writes one line to the PHP error log,
  and the next check is a day later.

### SMTP mail, the petition FAQ and the staff's points page (maintenance task 6)

- **The game can send its mail through an SMTP server.** Until now it sent every mail with PHP's `mail()`, which on
  many hosts lands in spam or never leaves the server, and sign-up confirmation and password recovery need mail that
  arrives. A host can now name one SMTP server in the configuration file, beside the database settings: STARTTLS
  (usually port 587) or TLS from the start (usually port 465), with a login, or a relay on the same machine without
  TLS. The server's certificate and host name are always checked, a login is sent only over TLS, and a slow or silent
  server costs a page at most 30 seconds. The host guide's section 11 shows how, with the test mail in Game Settings to
  confirm it. `mail()` stays the default: with no SMTP lines in the file, mail goes out exactly as before.
- **Game Settings shows the mail transport.** The Account mail section's "Mail transport" line says which transport is
  in use and where it sends, read-only; it never shows the login or the password. Changing it is an edit to the
  configuration file.
- **A failed SMTP send is logged.** Mail stays best effort: the game goes on, as before. The PHP error log gets one
  line for each message that was not sent, naming the stage that failed (config, connect, TLS, auth or send) and the
  server's reply code, never the password, the message or a link.
- **The petition FAQ no longer jokes about money.** Its answers "Send us money", "see PayPal link", "Send money" and
  "put your wallet away" are other jokes now ("Ask nicely.", "Wish really hard.", "Shout really loudly."), and "There is
  no shortcut: every level is earned in the forest.".
- **The staff's points page is "Contributor Points".** 1.1.2's "Donator's Page" and its "Add Donation Points" form, and
  the links to them in the Grotto, the user editor and the petition viewer, now name contributor points, as the Hunter's
  Lodge does. Adding and spending points works as before.

### Deleting a character, daily cleanups, the Lodge, ban reasons and the login banner (maintenance task 5)

- **Deleting a character takes its records with it.** Whether the player deletes it, an administrator deletes it or it
  expires, the game now also deletes what was only about that player: their debug log lines, poll votes, petitions
  (with the staff's discussion of them) and account mail log rows older than a day. What others rely on stays,
  without the player: a deleted comment kept for the moderation history shows "Deleted character" as its author, and
  so do the creatures, taunts, translations and modules a deleted staff member wrote or installed; other records keep
  their place with the account taken out. Bans are kept, so a ban outlives the account it was made for.
- **Old referers, old news and closed petitions are cleaned up every day.** Until now they went only when someone
  opened the referers page, the news or the staff's petition list. Daily maintenance now deletes referers not seen
  for a month, news older than Game Settings' "Days to keep comments and news" (180 by default; that number too for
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
- **Each number is a Game Settings value** with a range the game keeps it in: **Accounts that can be made from one
  address in one hour** (Account Creation; 1 to 100), the comment count and its seconds (Commentary/Chat; 1 to 100
  comments, 10 to 3,600 seconds), and the message count and its seconds (Mail Settings; 1 to 100 messages, 60 to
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

## Upgrading from 1.0.0

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, upload this build into a
new folder beside the old one, then apply the upgrade with a shell or with `setup.php` and a new token file. Until the
steps are done, the game shows "Upgrade Needed".

- **From `1.0.0`, or from `1.0.0-rc.2` to `1.0.0-rc.5`:** four steps run, in order:
  - `0004-anonymous-form-secret`: makes the install's secret for the visitors' form tokens, 32 random bytes, in the
    setting `anon_form_secret`. It is not in Game Settings, and the game never shows or logs it.
  - `0005-abuse-limits`: adds the five limit settings with their defaults (`signup_hourly` 5, `comment_post_limit` 6,
    `comment_post_window` 60, `mail_send_limit` 10, `mail_send_window` 600) and an index on the mail table by sender.
    A value already stored is kept.
  - `0006-plain-login-banner`: stores the new login banner only where the stored one is still 1.1.2's default,
    exactly. A banner you wrote is kept.
  - `0007-update-check`: adds the setting `update_check`, on. A value already stored is kept.
- **From `1.0.0-rc.1`:** six steps run, in order: `0002-signin-limits`, `0003-utf8-seed-text`, then the four above.
- **See them before they run.** With a shell, in the new folder, with `LOGD_DBCONNECT` set as for the install,
  `php scripts/upgrade.php --dry-run` lists the pending steps by name and changes nothing; on a `1.0.0` database it
  lists the four above. `php scripts/upgrade.php --backup-confirmed` then applies them. Without a shell, `setup.php`
  shows what the upgrade changes before you press Upgrade.
- **A fresh install** makes the same settings itself and records all seven steps; nothing needs to run.

## Mail: SMTP is optional

`mail()` stays the default. With no SMTP lines in the configuration file, mail goes out exactly as in `1.0.0`, and
nothing in the database changes for SMTP. To send through an SMTP server instead, add these keys to the configuration
file, beside the database settings (the host guide, section 11, "SMTP", has the examples and the rules):

- `MAIL_TRANSPORT`: `smtp` to send through SMTP; `mail`, empty or left out for PHP's `mail()`.
- `SMTP_HOST` and `SMTP_PORT`: the server, and its port (left out: 587 for `starttls`, 465 for `tls`, 25 for `none`).
- `SMTP_SECURITY`: `starttls`, `tls`, or `none` for a relay on the same machine only, never with a login.
- `SMTP_USER` and `SMTP_PASS`: the login, both or neither, sent only over TLS.
- `SMTP_CAFILE`: optional, a CA certificate file (PEM) for a server whose certificate comes from a private CA.

The certificate and the host name are always checked, and TLS needs PHP's `openssl` extension. After any change, send
a test mail from Game Settings, Account mail, and confirm it arrives. Game Settings shows the transport in use,
read-only, never the login or the password.

## The update check

- **On by default.** After the upgrade, daily maintenance (the host guide, section 7) asks GitHub once a day for the
  project's latest full release. Test builds are pre-releases, which that answer never names, so a server on this
  build sees `1.0.0` as the latest release and is told it is up to date; once `1.1.0` is out, it is told about it.
- **What it sends:** one HTTPS GET to `api.github.com`,
  `/repos/jimlunsford/legend-of-the-green-dragon-resurrection/releases/latest`, with the `Host` header,
  `User-Agent: Resurrection/1.1.0-rc.1`, `Accept: application/vnd.github+json`, `Accept-Encoding: identity` and
  `Connection: close`. Nothing else about the server: not its address, its settings, a cookie or a login. GitHub sees
  the request come from the server's network address, as for any request. The certificate and the host name are always
  checked, the whole check takes at most 10 seconds, and no page a player or a staff member opens ever connects.
- **What staff see:** with the Edit Game Configurations flag, or as a megauser, a notice at the top of the Grotto and of
  Game Settings when a newer release is out, with links to its notes and to the host guide's upgrade section at its
  tag. Game Settings' Updates section shows the last check's time and outcome. It is a notice only: the game never
  downloads or installs anything.
- **How to turn it off:** Game Settings, Updates, **Check for updates**: No. Off, the game makes no connection for it
  at all. Turn it off on a server that allows no outgoing connections, where every check would fail at the connect
  stage, with one line in the PHP error log a day.

## After upgrading, check

1. The "Upgrade Needed" page is gone, and the footer reads "Version: Resurrection 1.1.0-rc.1, based on LoGD 1.1.2
   Dragonprime Edition".
2. The host guide's section 8 checks pass: the configuration file and the token file give an empty page or a refusal,
   a refused path gives 404 or 403, and the home page sends its security headers.
3. **Sessions:** open the home page in a private window and look at its cookies: the form cookie `rzform`, and no
   session cookie before signing in. Sign in, play a page or two and sign out; the sign-in, sign-up, petition and
   forgot-password forms all submit. The session folder still needs its cleanup (the host guide, section 1).
4. **Limits:** Game Settings shows the five limit settings at their defaults (Account Creation, Commentary/Chat, Mail
   Settings). Behind a proxy or a CDN, the game must see each visitor's real address (the host guide, section 6), or
   every visitor shares one sign-up count of 5 an hour.
5. **Mail:** if account mail is on, send a test mail from Game Settings, Account mail, and confirm it arrives; with
   SMTP, read the PHP error log for a line starting "Resurrection: SMTP mail was not sent" if it does not.
6. **The login banner:** the home page shows the plain welcome if the old banner was still 1.1.2's default; a banner
   you wrote is unchanged.
7. **The update check:** the day after the upgrade, Game Settings, Updates, shows a check at the time daily
   maintenance ran: "the latest release is 1.0.0. This server is up to date.", or the stage it failed at. If your
   server allows no outgoing connections, turn it off there.
8. **Deleting a character:** if you test it, the host guide's section 7, "What deleting a character removes", lists
   what goes, what stays without the player and what stays as it is.

## Known issues

Carried from the `1.1.0` draft notes, `docs/RELEASE-NOTES-1.1.0.md`, as they stand at this build:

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

In the staff pages, found by the admin area survey (maintenance task 8a, `docs/MAINT8A-20261201.md`) and placed in the
admin area overhaul, which comes after this build:

- **The moderation page's Ban link carries the comment into the ban form's reason escaped twice.** A comment that holds
  markup, or its author's clan tag such as `<EMB>`, arrives in the reason box as `&amp;lt;EMB&amp;gt;`, and a ban saved
  from that form stores it so. Since maintenance task 5 shows a ban's reason as text on the sign-in page, the banned
  visitor sees it that way too, where `1.0.0` showed `&lt;EMB&gt;`. `1.0.0` builds the link and the form the same way.
  Edit the reason in the box before saving the ban. Fixed in the petitions and moderation step.
- **The bans list opens on bans ending within 2 weeks,** so permanent and longer bans are not shown until another range
  is chosen. Fixed in the accounts and bans step.
- **The companion and mount editors offer villages that only the excluded Cities module provides.** Fixed in the
  content editors step.
- **Some one-way staff actions ask for no confirmation:** deleting a drink, lifting a ban, closing a petition and
  deactivating a module. Each is fixed in its own step.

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

- **A test build.** `1.1.0-rc.1` is a candidate for `1.1.0`, not the release. It is published as a pre-release; the
  latest release stays `1.0.0`.
- **No independent security review** has been done.
- **Not certified for public game hosting.** The project's public hosting gates are not all met; `project.json` keeps
  `public_game_hosting_approved` at `false`. The gates the code does not meet, such as abuse controls beyond the game's
  own limits, production TLS, monitoring and an independent review, belong to whoever runs a public server (the host
  guide, at its top).
