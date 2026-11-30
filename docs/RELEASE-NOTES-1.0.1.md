# Release notes: Legend of the Green Dragon - Resurrection 1.0.1

**Draft** (started in maintenance task 2, 2026-11-30). `1.0.1` is a bug-fix release after `1.0.0`. It goes out first as
a test build, `1.0.1-rc.1` (Jim's decision of 2026-11-30); the version commits for the test build and for `1.0.1` are
later tasks, which finish this page: the date, what those tasks change, and the release itself. Each change is recorded
in full in `docs/CHANGES-FROM-1.1.2.md`. Read with the 1.0.0 notes, `docs/RELEASE-NOTES-1.0.0.md`: everything there
still holds unless this page says otherwise.

## What changed since 1.0.0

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

- **The upgrade from `1.0.0` runs one step,** `0004-anonymous-form-secret`. It makes the install's secret for those
  tokens: 32 random bytes, in the setting `anon_form_secret`. It is not in Game Settings, and the game never shows or
  logs it. A fresh install makes its own.
- **Keep the session folder's cleanup.** A signed-in player who leaves without signing out still leaves a file, as
  before; the host guide's section 1 says what cleans the folder and how.

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, upload the new version
into a new folder beside the old one, then run `php scripts/upgrade.php --dry-run` and
`php scripts/upgrade.php --backup-confirmed`, or the upgrade on `setup.php` with a new token file. Until the steps are
done, the game shows "Upgrade Needed".

- **From `1.0.0`, or from `1.0.0-rc.2` to `1.0.0-rc.5`:** one step runs, `0004-anonymous-form-secret`.
- **From `1.0.0-rc.1`:** three steps run, in order: `0002-signin-limits`, `0003-utf8-seed-text` and
  `0004-anonymous-form-secret`.

## Known issues

Carried from `1.0.0` (its notes, "Known issues"), all still true. New in this release:

- **A visitor's form token is bound to the visit's cookie, not to a session.** A site that can set cookies for the
  game's domain, such as another site on a sibling subdomain, could plant a form cookie it holds a token for, as it
  could plant a session cookie before. Host the game on a domain no other site shares.
