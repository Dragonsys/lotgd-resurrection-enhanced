# Release notes: Legend of the Green Dragon - Resurrection Enhanced 1.6.1

2026-12-14, its version commit (maintenance task 81). The tag is `v1.6.1`, on `main`'s merge of `dev`. This is the
third release of Resurrection Enhanced, this repository's modified version of Resurrection (`README.md`), and it
follows `1.6.0`. It is a PATCH release by Semantic Versioning 2.0.0 (`docs/VERSIONING.md`), so it holds fixes only and
has no upgrade step.

Read it together with the [1.6.0 notes](RELEASE-NOTES-1.6.0.md), the [1.5.0 notes](RELEASE-NOTES-1.5.0.md) and
Resurrection's 1.1.0 notes
(https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/blob/v1.1.0/docs/RELEASE-NOTES-1.1.0.md).
Everything there still holds unless this page says otherwise. The public hosting status is under "Status", below.

## What changed since 1.6.0

The changes are grouped by who notices them. [CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md) lists every change from
1.1.2 with the old behavior, the new behavior and the reason, and each task's own record holds its evidence.

### For players

- **Sign-up asks for an email only when the game needs one,** that is, when it requires an email or verifies accounts,
  and then the field is required. A refused sign-up now says what to fix, whether that is the name, the passwords, the
  email, or a name already taken. More: [task 77](MAINT77-20261213.md).
- **Each race and specialty button sits under its own description,** with no blank line between the description and
  its button. More: [task 76](MAINT76-20261213.md).
- **A button's text is always the button's colour,** so the healer's "Complete Healing" is as readable as the others.
  More: [task 78](MAINT78-20261213.md).
- **After a torment in the graveyard,** the next search and the way back to the graveyard are in the menu.
  More: [task 79](MAINT79-20261213.md).

### For administrators and hosts

- **A web install runs in parts and continues after a stop.** `setup.php` installs a part at a time, so a proxy's
  time limit (Cloudflare's 100 seconds) no longer cuts it off. An install that stopped partway continues from where it
  was, through `setup.php` or `php scripts/install.php --continue`. More: [task 74](MAINT74-20261213.md).
- **A failed database connection says why.** `setup.php`, `scripts/install.php` and `scripts/upgrade.php` now say
  whether the server cannot be reached, the user name or password is wrong, the database does not exist, or the user
  has no rights on it, and they link the host guide's "When the database connection fails". They still never show the
  host, the user, the password or the database server's own message. More: [task 80](MAINT80-20261213.md).
- **Web maintenance answers OK to a correct secret in a flood** of requests, where one could answer 404 when the
  database refused its claim. More: [task 73](MAINT73-20261212.md).
- **The staff row's first link opens the Grotto** (`superuser.php`) for every staff member who may enter it.
  More: [task 75](MAINT75-20261213.md).
- **The compatible module list** is copied from Dragonsys/lotgd-modules again at this release. It now has 323 modules
  at `b30b97e`, 10 more than `1.6.0` (`lib/compatible-modules.json`).

### The project

CI tests three pairs on every change: PHP 8.5 with MySQL 8.4, PHP 8.4 with MariaDB 10.11 and PHP 8.6 with MariaDB 11.4.
PHP 8.4 with MariaDB 11.4 stays supported. More: [task 72](MAINT72-20261212.md).

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, then upload the new
version.

- **From `1.6.0`:** no upgrade step. Copy the whole `upload/` folder over the game, keeping your `dbconnect.php`. If
  the old files still show, restart PHP so it stops serving cached copies.
- **From an earlier version:** upgrade to `1.6.0` first (its notes' "Upgrading" section), since upgrades go one
  release at a time.
- **A fresh install** needs nothing more. If a web install of an earlier version was cut off and left a database
  holding part of a game, the host guide's section 5.3, "If an install fails", says what to do.

## Known issues

Resurrection's 1.1.0 notes' known issues still hold (their "Known issues" section).

## Licenses and credits

The core stays CC BY-NC-SA 2.0 with `LICENSE.txt`, and the original authors' copyright line and license block are on
every page. Resurrection's credit is given under section 4(d) as "based on Resurrection by Phoenix 2:33 LLC and Jim
Lunsford" (`NOTICE`). The art is CC BY-SA 4.0. The SVGs are by Phoenix 2:33 LLC (`assets/LICENSE`), and the custom art
in `assets/custom/` is by Dragonsys ("Art by Dragonsys, CC BY-SA 4.0", `assets/custom/LICENSE`).

## Status

- **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md).
  Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game
  to the public. **No independent security review** has been done.
- `project.json` keeps `public_game_hosting_approved` at `true` and `commercial_use_approved` at `false`, as the
  license is noncommercial.
