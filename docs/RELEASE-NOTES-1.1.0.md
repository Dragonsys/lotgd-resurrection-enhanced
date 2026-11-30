# Release notes: Legend of the Green Dragon - Resurrection 1.1.0

**Draft** (started in maintenance task 2, 2026-11-30, as the notes for `1.0.1`; moved here in maintenance task 4).
`1.1.0` is the release after `1.0.0`: Jim's decision of 2026-11-30 reopened the project for it, and there is no
`1.0.1`. It holds the fixes made since `1.0.0` and only the tasks Jim names (`ROADMAP.md`, "1.1.0"), with no new
gameplay or art. Its version commits are later tasks, which finish this page: the date, what the later tasks change,
and the release itself. Each change is recorded in full in `docs/CHANGES-FROM-1.1.2.md`. Read with the 1.0.0 notes,
`docs/RELEASE-NOTES-1.0.0.md`: everything there still holds unless this page says otherwise.

## What changed since 1.0.0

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

### For hosts

- **The upgrade from `1.0.0` runs two steps,** `0004-anonymous-form-secret` and `0005-abuse-limits`. The first makes
  the install's secret for the visitors' form tokens: 32 random bytes, in the setting `anon_form_secret`. It is not in
  Game Settings, and the game never shows or logs it. The second adds the five limit settings with their defaults
  (`signup_hourly`, `comment_post_limit`, `comment_post_window`, `mail_send_limit`, `mail_send_window`) and an index
  on the mail table by sender; a value already stored is kept. A fresh install makes its own.
- **The sign-up limit counts the connecting address.** Behind a proxy or a CDN, set the visitor's real address (the
  host guide, section 6), or every visitor shares one count of 5 an hour.
- **Keep the session folder's cleanup.** A signed-in player who leaves without signing out still leaves a file, as
  before; the host guide's section 1 says what cleans the folder and how.

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, upload the new version
into a new folder beside the old one, then run `php scripts/upgrade.php --dry-run` and
`php scripts/upgrade.php --backup-confirmed`, or the upgrade on `setup.php` with a new token file. Until the steps are
done, the game shows "Upgrade Needed".

- **From `1.0.0`, or from `1.0.0-rc.2` to `1.0.0-rc.5`:** two steps run, in order: `0004-anonymous-form-secret` and
  `0005-abuse-limits`.
- **From `1.0.0-rc.1`:** four steps run, in order: `0002-signin-limits`, `0003-utf8-seed-text`,
  `0004-anonymous-form-secret` and `0005-abuse-limits`.

## Known issues

Carried from `1.0.0` (its notes, "Known issues"), all still true except two, which maintenance task 4 changed:

- **Abuse controls:** the game now limits sign-ups in every mode, and comments and player mail over time, besides
  sign-in throttling. Anything beyond those, such as a CAPTCHA or limits at the web server, is still the operator's.
- **Plain refusals:** the new limit refusals in the mail window and for a comment on the MoTD are framed in the window,
  with the way back. The other refusals on those pages stay plain, a line of text, as before.

New in this release:

- **A visitor's form token is bound to the visit's cookie, not to a session.** A site that can set cookies for the
  game's domain, such as another site on a sibling subdomain, could plant a form cookie it holds a token for, as it
  could plant a session cookie before. Host the game on a domain no other site shares.
- **Two requests at the same moment can both pass the sign-up or the comment limit,** since each checks and then
  stores, so a burst can pass it by the number of requests sent at once. The mail limit counts one send at a time.
- **A comment or message deleted since no longer counts** toward its limit.
- **People who share one network address share its sign-up count:** a school, an office or a carrier's network can
  make 5 accounts an hour among all of them. An administrator can raise the number.
