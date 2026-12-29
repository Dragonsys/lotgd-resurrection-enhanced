# Modern local installation and operation

This document is for local play and development: a local, disposable installation, and how the install and upgrade commands behave. To run the game on a web server, with or without a shell, follow the host guide, [`HOST-GUIDE.md`](HOST-GUIDE.md), which is written for hosts; this document does not repeat its steps. The supported PHP and database versions are in [`SUPPORTED-PLATFORMS.md`](SUPPORTED-PLATFORMS.md). **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the public. **No independent security review** has been done. The project's gates are in [`SECURITY-STATUS.md`](SECURITY-STATUS.md#public-hosting-the-projects-gates), and the host checklist is [`HOST-GUIDE.md`, section 14](HOST-GUIDE.md#14-the-host-checklist). Resurrection installs fresh only: a 1.1.2 database is not migrated or upgraded.

## Play locally

**Local use only, not for hosting.** This runs the game on your own computer for play and development. It uses PHP's built-in web server, no TLS and no mail, and publishes the game only on 127.0.0.1. To host a game, follow the host guide instead: the project's gates are in [`SECURITY-STATUS.md`](SECURITY-STATUS.md#public-hosting-the-projects-gates), and what each host completes on their own server is the host checklist, [`HOST-GUIDE.md`, section 14](HOST-GUIDE.md#14-the-host-checklist).

You need Docker with Compose v2.24 or newer, and Python 3. From a clone of the repository:

```sh
python3 scripts/local-play.py up      # start the game; the first time, install it
python3 scripts/local-play.py stop    # stop it; the game is kept
python3 scripts/local-play.py wipe    # delete the game, its data volumes and its credentials
```

Then open http://127.0.0.1:8080/ (set `RESURRECTION_LOCAL_PORT` to use another port; the address stays 127.0.0.1).

**What `up` does.** It runs `local/compose.yaml` with three services: `db` (MariaDB 11.4), `app` (PHP 8.4 with PHP's `php.ini-production`, as CI's setup-php uses, serving the game) and `cron` (`php cron.php` every 15 minutes). The first time, it generates a database password, a database root password and an administrator password into `.local-play/database.env` and `.local-play/admin.env`. The directory is owner-only, the files 0600, and Git ignores them. The database starts empty, and a one-off `setup` container runs `php scripts/install.php --write-config /config/dbconnect.php`: the guided configuration step ("Step 1", below) writes the configuration file (0600, in a Docker volume outside the served directory), then installs with the recommended modules active and creates the administrator. Last, it turns the daily update check off for this game (`local/update-check-off.php`, since maintenance task 18): the containers sit on an internal network with no route out, so the check could only fail, once a day, at the connect stage. Settings (Server and mail, "Check for new releases once a day") can turn it on again, but it still fails while the network has no route out. A game installed before keeps its setting. `up` prints the administrator login once, at that first install; afterwards it says where it is (`.local-play/admin.env`). The database password is never printed or passed on a command line, and the database publishes no port: it sits on an internal Docker network that only the game's containers join.

**Running `up` again** keeps the game. When the configuration file exists, the game is never installed again: `setup` runs `php scripts/upgrade.php --dry-run`, which changes nothing. When the database is current, the game starts. When the code is newer than the database, `up` says so, leaves the game stopped, upgrades nothing, and shows the commands:

```sh
python3 scripts/local-play.py backup                      # write .local-play/backups/resurrection-DATE.sql
python3 scripts/local-play.py upgrade --dry-run           # what the upgrade would change
python3 scripts/local-play.py upgrade --backup-confirmed  # upgrade (scripts/upgrade.php, see "Upgrading")
python3 scripts/local-play.py up                          # play again
```

`upgrade` stops the game while it runs `scripts/upgrade.php` and refuses anything but one of those two options. `backup` checks that the file ends with `-- Dump completed` and keeps it owner-only; it holds every account, so keep it private. A database newer than the code (a downgrade) is refused, as in "Upgrading"; the way back is the backup taken before the upgrade:

```sh
python3 scripts/local-play.py restore .local-play/backups/resurrection-DATE.sql
```

`restore` asks first, then replaces everything in the local game's database with the file. Run it with the version of the game the backup was taken with.

**`stop` and `wipe`.** `stop` removes the containers and keeps the data volumes, so the next `up` continues the same game. `wipe` asks first (or takes `--yes`), then removes the containers and the data volumes (`docker compose down --volumes`) and the generated credentials; backups in `.local-play/backups/` are kept. The next `up` installs a new game. Edits to the code take effect at the next `up`, which rebuilds the image.

## Runtime and database

Use a standard PHP 8.4, 8.5 or 8.6 build with ctype, filter, JSON, mbstring, PDO, PDO MySQL and native sessions (the `ext-*` list in `composer.json`); a PHP built without sessions cannot run the game. The game does not depend on PHP's output buffering: it also runs with `output_buffering` off, PHP's default without a `php.ini` (`PHASE4-OUTPUT-BUFFERING-FIX-20261029.md`). For development, install the locked Composer dependencies (PHPUnit and PHPStan); the game itself loads none of them, and a hosted copy has no `vendor/` (`HOST-GUIDE.md`, "What to upload"). To host the game, start from the release package: its `upload/` folder is exactly what goes into the site's folder, and `INSTALL.txt`, `HOST-GUIDE.md` and the other documents sit beside it, never in the docroot (`HOST-GUIDE.md`, section 2). CI tests PHP 8.5 with MySQL 8.4, PHP 8.4 with MariaDB 10.11 and PHP 8.6 with MariaDB 11.4 (`SUPPORTED-PLATFORMS.md`).

Create a dedicated **empty** database and a dedicated account authorized only for that database. Use utf8mb4 at database creation. Application connections explicitly use utf8mb4 and retain server SQL modes while adding STRICT_TRANS_TABLES, NO_ZERO_DATE, NO_ZERO_IN_DATE, ERROR_FOR_DIVISION_BY_ZERO, and NO_ENGINE_SUBSTITUTION. Fresh tables use InnoDB and utf8mb4_unicode_ci. Do not weaken global SQL modes.

The database configuration file is PHP that sets these variables:

- DB_HOST: hostname or IPv4 address, optionally followed by a TCP port.
- DB_USER, DB_PASS, DB_NAME: the dedicated development database credentials.
- DB_PREFIX: an optional ASCII table prefix (letters, digits and underscores); default empty.
- DB_USEDATACACHE: use 0 for initial validation.
- DB_DATACACHEPATH: empty when caching is disabled.

Supply RESURRECTION_ADMIN_LOGIN, RESURRECTION_ADMIN_PASSWORD and optionally RESURRECTION_ADMIN_EMAIL through the local process environment. Do not put passwords in command arguments, committed files or shell history. Passwords must contain 12 to 72 bytes; the maximum prevents silent bcrypt truncation under the current PASSWORD_DEFAULT implementation.

### Step 1: the configuration file

Either let the install command write it, or write it yourself.

**The command writes it (guided).** Put DB_HOST, DB_USER, DB_PASS, DB_NAME and optionally DB_PREFIX in the local process environment, the same way as the administrator credentials, and give `--write-config` and an absolute path:

```sh
php scripts/install.php --write-config /absolute/private/path/dbconnect.php
```

The file is written through the project's LegacyConfig generator with DB_USEDATACACHE 0 and an empty DB_DATACACHEPATH, created owner-only (0600) from the start. The command never overwrites a file: an existing file or link at that path is refused. A path inside the served directory (the repository root and everything under it) is refused unless you add `--allow-served-path`. Before writing, the command checks the path, the values, the administrator credentials, and that the database is reachable and empty; if any of these refuses, nothing is written. It then installs with the file it wrote, so a successful install proves the file works. Output and errors never contain a credential.

**You write it.** Create an owner-readable file outside the served directory with the variables above, and give its path:

```sh
php scripts/install.php /absolute/private/path/dbconnect.php
```

Use the LegacyConfig generator when writing configuration from code; never interpolate credentials into PHP source. With no path the command reads `dbconnect.php` in the repository root.

The game reads the file `LOGD_DBCONNECT` names when that environment variable is set (an absolute path; the commands then use that file too and refuse another, and when it does not exist yet `scripts/install.php` writes it there, as `--write-config` does), else `dbconnect.php` in the repository root (`HOST-GUIDE.md`, "The configuration file"). For local play, either point to it with `--allow-served-path` (for example `php scripts/install.php --write-config --allow-served-path "$PWD/dbconnect.php"`) or copy the private file there with restrictive permissions; it is ignored by Git. The CI creates this file exclusively and removes it after loopback tests.

### Step 2: the install and its modules

The command runs the supported installation service, creates the historical core schema and chronological fresh seed content, installs the fixed 26 shipped modules and their support data, activates the recommended modules, creates a modern administrator, and records completion only after all of that succeeds. In the same final transaction it records every upgrade step in `upgrades/` as applied in the `upgrade_steps` table, because a fresh schema already has them (see "Upgrading"). Since task 2 the install no longer writes 1.1.2's `installer_version` setting: the shown version is not an install marker. Output contains counts and state, never credentials.

`--modules` chooses what the install activates:

- `--modules=recommended` (the default): the bundled modules 1.1.2 recommends, plus the daily
  contracts (`contracts`, maintenance task 115). That is 24 of the 26: `cedrikspotions`, `contracts`, `crazyaudrey`, `dag`,
  `darkhorse`, `drinks`, `fairy`, `findgem`, `findgold`, `foilwench`, `game_dice`, `game_stones`, `glowingstream`,
  `goldmine`, `lovers`, `outhouse`, `racedwarf`, `raceelf`, `racehuman`, `racetroll`, `sethsong`, `specialtydarkarts`,
  `specialtymysticpower`, `specialtythiefskills`. The two bundled modules that are not on that list, `game_fivesix` and
  `villages`, are installed and inactive. The Villages module (maintenance task 118) brings several villages, so a host
  switches it on on purpose. A new game is playable right away.
- `--modules=none`: all 26 installed and inactive, for an operator who chooses modules one by one on the Modules
  page.

The install runs as a plan of parts, in order (maintenance task 74, issue #101, in `lib/installer/fresh_install.php`). First come the settings table and a marker that says an install is under way, then each table, the seed, the settings and each bundled module (installed inactive), and last the completion. The marker counts each part as it commits, and a part that ran without being counted is safe to run again. Until the last part, the database keeps the first administrator's login, email and password hash (never the password) and the modules to activate. The command runs every part in one go, while `setup.php` runs as many as fit in one request and continues on the next. An install that stopped partway, whether the command's or the page's, is finished with:

```sh
php scripts/install.php --continue /absolute/private/path/dbconnect.php
```

`--continue` uses the configuration file that exists (it takes no `--write-config`), needs no administrator in the environment, and goes on from the last counted part with the administrator and the modules the install started with. It is refused, changing nothing, unless the database holds an install that stopped partway. Opening `setup.php` again, with a token file, continues it the same way.

This follows 1.1.2, whose installer pre-selected its recommended modules for activation on every fresh install (`docs/PHASE4-TASK1B-FRESH-INSTALL-20261029.md` has the evidence). Activation uses the module lifecycle API inside the install's lock. It happens in the install's last part, in the same transaction as the administrator and the completion marker. If any activation fails, none is kept, no administrator exists and the install is not recorded complete. The tables and the installed modules of the earlier parts stay, and `--continue` runs the last part again. The Modules page can change any module afterwards.

The installer uses an advisory database lock. Any existing table causes refusal, including an unrelated populated database, an install that stopped partway, and a previous historical game. A completed Resurrection database is reported as installed. An install that stopped partway is reported as such, because its marker still counts parts, and the report gives the way to finish it, `--continue` or `setup.php`. A recognizable 1.1.2 database (its settings `installer_version` 1.x and an accounts table) is reported as unsupported: the command says that Legend of the Green Dragon: Enhanced does not upgrade or migrate a 1.1.2 database and that a fresh install into an empty database is the only path. Unrelated tables are reported as populated. Each is refused with its reason, without modification, and `--write-config` writes nothing for them. No automatic truncate, drop, retry cleanup or in-place upgrade is performed. When a failed disposable installation cannot be continued, diagnose it first and only then recreate its disposable database on purpose. Never apply that procedure to valuable data.

The historical web installer returns 403 before bootstrap, even if an installation marker is removed. scripts/install.php rejects HTTP with 404. No 1.1.2 database will be migrated; installs are fresh only.

### Without a shell: setup.php

A host with only a hosting panel installs, or upgrades, from the browser with `setup.php`, which runs the same install and upgrade services as the commands above. An install needs the one-use token file `resurrection-setup.php`. An upgrade needs no token file, only a top administrator's login and password typed on the page (maintenance task 114). The steps (the token file, HTTPS, the form, the maintenance choice, a failed install and the upgrade's sign-in) are in the host guide, [`HOST-GUIDE.md`](HOST-GUIDE.md), sections 5.2, 5.3 and 9. The page's rules and tests are in `PHASE6-TASK5B-SETUP-PAGE-20261106.md`.

## Authentication and sessions

Fresh accounts use password_hash(PASSWORD_DEFAULT) and password_verify. Legacy hashes and submitted stored hashes cannot authenticate. 1.1.2's client-side MD5, its password-derived recovery and its email-validation login are gone: its recovery request (`create.php?op=forgot`) is refused (400) and its old validation link (`create.php?op=val`) answers 410. Account mail replaces them (Phase 6 tasks 13a to 13c, `account.php`): password recovery by email, email verification and confirmed address changes. They work only while account mail is on, and it turns on only after the game has proved that its mail arrives (`HOST-GUIDE.md`, "Mail"). Local play sends no mail, so there, as on any game without account mail, an administrator resets a password on the Accounts page. `requirevalidemail` reads as on only while account mail is on. Sign-in is throttled: one name from one address, one address, and one name from every address each have a limit (`SECURITY-STATUS.md`, row "Passwords").

Login, logout, account creation, password changes and the game, administrative, moderation and module actions that change state require POST and a session-bound CSRF token; `ROUTE-INVENTORY-20261022.md` lists every route, who reaches it and whether it changes state. Existing navigation state continues to govern game navigation and is not treated as CSRF protection. The logout link displays a confirmation form; POST destroys the native session and expires its cookie.

Native sessions use strict ID acceptance, cookie-only transport, HttpOnly and SameSite=Lax. Secure is set when the web server reports HTTPS=on. An eventual production proxy must establish that trusted server value; client-supplied forwarding headers must not decide it. Keep display_errors off in production, error_reporting at E_ALL, zend.exception_ignore_args enabled, session files private, and session storage isolated from other applications. Production TLS, headers, authorization review and abuse controls remain separate hosting gates.

A successful login rotates the session ID and CSRF token. A database authentication generation invalidates older sessions after another login, logout or password change. Privileges are reloaded from the database on each authenticated request and a change rotates the session. Authentication diagnostics use a fixed event vocabulary with no password, hash, token, session ID or cookie serialization.

## Scheduler

No install stores 1.1.2's newdaycron setting any more, and nothing read it. Phase 6 task 18 took it out of Game Settings, the fresh install has not seeded it since maintenance task 11, and upgrade step 0008 removes it. Maintenance runs only when a scheduler starts it. Global maintenance is run locally with:

```sh
php cron.php
```

The command must run with the same private configuration and filesystem ownership as the application. Schedule it often enough to cover the configured game-day interval. The project does not install a scheduler or deploy a server.

A database advisory lock serializes maintenance. A completed game-day marker makes repeated invocations skip that day's maintenance. The marker is written after successful maintenance. Player New Day behavior and its turn/economy rules remain separate. Each bundled daily hook commits its writes with a per-day receipt, so a failed run rolls that hook back and a retry skips hooks already done; the core cleanup is not one transaction, and a non-bundled module's filesystem, network or DDL effects would not roll back (`SECURITY-STATUS.md`, S13). On a hosted game, schedule it (or web maintenance, for a scheduler that can only fetch an address) as the host guide describes (`HOST-GUIDE.md`, "Daily maintenance"). HTTP GET and POST to cron.php return 404 before bootstrap.

## Upgrading

A new version of Legend of the Green Dragon: Enhanced can change the database. Each change is a numbered upgrade step in `upgrades/`; a bundled module's change is a raised module version. A database records the steps it has applied in its `upgrade_steps` table. Once the new version's files are in place, the game compares that record and the bundled modules' versions with its own:

- **Behind** (steps or module upgrades pending): every page shows "Down for Maintenance", where 1.1.2 showed "Upgrade Needed" until maintenance task 36. Players are told the game is down for maintenance. A line for administrators links the upgrade page (`setup.php`, where a top administrator signs in and no file is created) and names the command below. Players return to the game once the upgrade is done. `cron.php` refuses to run maintenance.
- **Ahead** (the database has a step this version does not have, or a newer bundled module): "Game Unavailable". This is a downgrade, and it is refused: run the newer version again, or restore the backup taken before it upgraded the database.
- A 1.1.2 database stays unsupported, and an incomplete install stays refused. Neither is upgraded.

Upgrades go one release at a time (`VERSIONING.md`). Without a shell, `setup.php` applies the same upgrade (see "Without a shell: setup.php" above). Run every command below as the same user, with the same private configuration file, as the install and `cron.php`. `scripts/upgrade.php` takes the same optional configuration path as `scripts/install.php` (default `dbconnect.php` in the repository root) and rejects HTTP with 404.

### 1. Back up

Put the new version's files in place first: the game then shows "Down for Maintenance" and no one can play while you work. Take a fresh backup of the whole database and keep it private: it holds every account. A backup is required because MySQL and MariaDB commit a table change the moment it runs: if an upgrade stops partway, the changes it made cannot be rolled back. For local play, `python3 scripts/local-play.py backup` takes it (above); on a hosted game, the host guide gives the `mysqldump` command, the panel and phpMyAdmin ways, and the restore (`HOST-GUIDE.md`, "Upgrade" and "Backups and restore").

### 2. Dry run

```sh
php scripts/upgrade.php --dry-run
```

This lists what is pending, each upgrade step with its description and each bundled module upgrade with its versions, and changes nothing. On a current database it says so, also without changing anything.

### 3. Upgrade

```sh
php scripts/upgrade.php --backup-confirmed
```

Without `--backup-confirmed` the command refuses and says why. It takes the install's and the maintenance's database locks, so it never runs alongside an install or `cron.php`; if one is running, it refuses and changes nothing. It applies the pending steps in number order, recording each in `upgrade_steps` only after it has fully succeeded, then upgrades the bundled modules through the module lifecycle (each module's install function runs again, as 1.1.2 did when a module changed), and reports each one.

If a step fails, the command stops there with exit code 1. It names the failed step and the last good step; the failed step is not recorded and nothing after it runs. Fix the cause and run the command again: recorded steps are skipped, and every step checks for its own changes before it makes them. If the cause cannot be fixed, restore the backup.

### 4. Verify

```sh
php scripts/upgrade.php --dry-run
```

It should now say the database is current, with every step applied. Open the game: the "Down for Maintenance" page is gone, and the footer shows the new version. Run `php cron.php` once to confirm maintenance runs again.

## Validation

The tests install into a truly empty resurrection_test database using a non-root database account. They run the actual CLI install command and check the refusals for a populated database, a 1.1.2 database and a repeated install, along with the strict schema, the seeds, the administrator and player credentials, all 26 bundled module install callbacks and the Dag, Drinks and Villages DDL. The default install writes the configuration file from the environment and ends with 51 tables, 26 installed modules and exactly the 24 recommended modules active. The tests then clear that disposable database and install again with `--modules=none` (26 installed, zero active), the state the later tests start from. An HTTP test plays the recommended module set as a brand-new player through account creation, first New Day onboarding, the village and the forest. Activation, lifecycle and gameplay of the first 24 bundled modules were certified by Resurrection (`MODULE-POLICY.md`). Daily Contracts and Villages have tests of their own in this version. The upgrade tests (`tests/unit/UpgradeTest.php`) run the upgrade command's steps, refusals and lock on that installed database and leave it exactly as they found it. An equivalence test applies temporary test-only steps and compares the result with the same changes made directly. Before the PHP tests, the release upgrade check (`scripts/release-upgrade-check.py`) installs the latest release tag, today `v1.9.0`, a full release. While the newest tag is a test build, it also installs the latest full release. It upgrades the tag to the commit under test and compares the result with a fresh install. A second run treats the commit under test as the release, so the install, upgrade and comparison also run on the commit itself (`VERSIONING.md`). Python smoke tests use a standard PHP server bound only to 127.0.0.1, then run application HTTP requests and CLI maintenance. Tests refuse a differently named database.

Each task's passing runs are in its record (the index, [`README.md`](README.md), lists them), and what is left over in each security area is in `SECURITY-STATUS.md`. A successful install is not the host checklist: each host completes that on their own server before opening a game to the public.

The records this document names that are not in `docs/` (the `PHASE` files and the early `MAINT` files) are in
Resurrection's repository at the tag `v1.1.0`; the index, [`README.md`](README.md), says where.
