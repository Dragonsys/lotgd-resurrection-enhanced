# Host guide

How to run Legend of the Green Dragon: Enhanced on a web server, from an empty hosting account to a game that
runs, upgrades and gets backed up. It is written for a host who has never seen the code. It covers both kinds of
host: one with a shell (SSH) and one with only a hosting panel (cPanel, Plesk or similar).

The steps are short. Where a step depends on your kind of host, it says so. Words in `code font` are file names,
commands, settings or values to type exactly.

This guide is for a web server. To play on your own computer, or to work on the code, use
`docs/MODERN-INSTALLATION.md` in the repository instead: it runs the game locally with Docker and describes the
install and upgrade commands in more depth.

**Known limitations of a hosted game.** The game sends mail through PHP's `mail()`, which needs a working mail
program on the server, or through one SMTP server that you name in the configuration file (section 11). Mail is best
effort. Password recovery by email, email verification and confirmed address changes work only while account mail is
on, and account mail turns on only after the game has proved its mail arrives (section 11); until then an
administrator resets passwords in Accounts (in the staff navigation, under Players).

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

**Opening your game to the public is yours to decide.** Legend of the Green Dragon: Enhanced is a modified version of Resurrection,
whose last release was `1.1.0` (2026-12-05). Its own latest release is `1.9.0` (2026-12-26). Two lists say what
stands between a server and a public game: the project's gates, which its code and documents must meet, each marked
met with its evidence (`docs/SECURITY-STATUS.md`, "Public hosting: the project's gates"), and the host checklist, which
you complete on your own server
([section 14](#14-the-host-checklist)). What the game keeps about its players is in
[section 15](#15-personal-data-the-game-keeps), and what each staff page opens and records in
[section 16](#16-what-staff-find-where).

## 1. What you need

- **PHP 8.4, 8.5 or 8.6.** Nothing older or newer: `composer.json` allows only these three.
- **These PHP extensions:** `ctype`, `filter`, `json`, `mbstring`, `pdo`, `pdo_mysql` and `session` (the list in
  `composer.json`). Most hosts have them all on, and `setup.php` checks them for you. Five more are optional
  (`composer.json`, "suggest"): `openssl`, for HTTPS (SMTP with TLS, the update check and the compatible module list's
  download, and the download of enhanced modules), `sodium`, which checks the downloaded list's signature (section 9),
  `zip`, which unpacks a module's zip when the Modules page downloads one (section 9), `curl`, which the game list uses to
  tell the list about your game (without it PHP's own http streams do the same), and `gd`, which lets staff upload
  pictures for creatures, mounts and other things in the grotto (section 6, "Pictures staff upload"). `gd` has to be
  built with PNG and WebP support, which most current PHP builds are; without it the game plays as before and the
  upload forms say why they are missing. All five ship with PHP and are on at most hosts.
- **A database: MariaDB 10.11 or 11.4, or MySQL 8.4.** All three are tested on every change: PHP 8.5 with MySQL 8.4,
  PHP 8.4 with MariaDB 10.11, the version Debian 12 and Ubuntu 24.04 ship, and PHP 8.6 with MariaDB 11.4
  (`docs/SUPPORTED-PLATFORMS.md`). Other versions may work; they are not tested.
- **Strict SQL mode.** The game turns on `STRICT_TRANS_TABLES`, `NO_ZERO_DATE`, `NO_ZERO_IN_DATE`,
  `ERROR_FOR_DIVISION_BY_ZERO` and `NO_ENGINE_SUBSTITUTION` for its own connection and keeps the server's other modes.
  Do not weaken the server's SQL mode for it.
- **An empty database** with its own user, allowed only on that database. Create it with the `utf8mb4` character set
  (most panels do by default). Note the database server, database name, user and password. The privileges the user
  needs are in [section 14](#14-the-host-checklist), "Isolation and least privilege"; a panel's "all privileges" on
  the one database covers them.
- **HTTPS** for the site, with a real certificate (most panels give a free one). `setup.php` refuses plain HTTP, and
  the game marks its session cookie and its form cookie Secure only when PHP sees `HTTPS` set to `on`. Apache's
  mod_ssl and the sample nginx rules set it. Behind a proxy that ends TLS, set it in the site's server configuration;
  never set it from a header a visitor can send. Once HTTPS works, have the server send the Strict-Transport-Security
  header (section 14, "TLS and the proxy"; the sample rules carry it).
- **A way to run maintenance**: a scheduler that runs a PHP command (best), or one that can fetch an address
  ("Daily maintenance", below).
- **PHP settings** (in `php.ini`, or your panel's PHP settings page):
  - `display_errors` off and `log_errors` on, so errors go to the log and never to a player.
  - `error_log` set to a file the site's PHP user can write, so you know where that log is (section 12). With PHP-FPM,
    set it in the site's pool file, for example
    `php_admin_value[error_log] = /var/log/php/resurrection-error.log` with `php_admin_flag[log_errors] = on`, and
    create the folder with the pool's user as its owner. `log_errors` on its own is not enough: with no `error_log`,
    PHP-FPM hands each error to the web server, and nginx writes it into the site's nginx error log.
  - `memory_limit` 32M or more (the game asks for 64M itself where the host allows it).
  - `expose_php` off, so PHP does not announce its version.
  - `zend.exception_ignore_args` on (the game also sets it).
  - `session.save_path` a folder only this site uses, so other sites on the server cannot read its sessions. Make
    sure something also cleans that folder:
    - The game keeps a small session file only for a visit that needs one: a signed-in player (the file is deleted at
      sign-out or time-out), a failed or unconfirmed sign-in, a link from an account mail, a ban's message, or a
      request that brings a session cookie. A client that keeps no cookies, such as a crawler or a monitor, gets
      none; `1.0.0` made one for each of its requests. Players who leave without signing out leave their files
      behind, so the folder stays only as small as its cleanup keeps it.
    - PHP deletes session files idle longer than `session.gc_maxlifetime` only when its own garbage collection runs:
      when `session.gc_probability` is above 0.
    - Some Linux packages (Debian and Ubuntu among them) set `session.gc_probability` to 0 and, on a timer, clean
      only the folders named in each `php.ini`. A folder set in the site's PHP-FPM pool is never cleaned that way, so
      it needs its own cleanup. Either turn garbage collection on in the same pool file, for example
      `php_admin_value[session.save_path] = /home/you/sessions`, `php_admin_value[session.gc_probability] = 1`,
      `php_admin_value[session.gc_divisor] = 1000` and `php_admin_value[session.gc_maxlifetime] = 1440`, with the
      folder owned by the pool's user and mode 0700. Or run a scheduled job that deletes the folder's `sess_*` files
      older than `session.gc_maxlifetime`, for example
      `find /home/you/sessions -name 'sess_*' -type f -mmin +24 -delete` every 30 minutes (24 minutes is 1440
      seconds).
    - Keep `session.gc_maxlifetime` at or above the game's `LOGINTIMEOUT` (Settings, Sign-in and security, "Sign
      players out after this many idle seconds": 900 seconds unless you change it), or idle players are signed out
      early. `setup.php`'s grant lasts 1,800 seconds and each setup step refreshes it, so a lower value matters only if
      setup sits idle between steps; then start setup again.
  - `output_buffering` may be on or off; the game works either way.

A shell is not required. Every step below has a way through the panel.

## 2. What to upload

Take the files from the release package (or from a clone of the repository). Upload only what the game needs.

A release's package, `legend-of-the-green-dragon-resurrection-<version>.zip`, holds one folder of the same name. In it:

- `upload/`: exactly the list below and nothing else. **Upload the contents of `upload/`** into the empty game folder:
  the files and folders inside it, not the `upload` folder itself.
- `INSTALL.txt`: how to check the zip's SHA-256, what to upload, and this guide's address online for the version.
- This guide (`HOST-GUIDE.md`), the release notes (`RELEASE-NOTES-<version>.md`), `THIRD-PARTY-LICENSES.md`, the sample
  server rules in `hosting/` (section 3), copies of `LICENSE.txt` and `NOTICE`, and `README.txt`, so the terms can be
  read before anything is uploaded. These stay on your computer: documents never go in the docroot. `README.txt` is
  1.1.2's own readme, kept unchanged, and is only here, not in `upload/`; its install steps are 1.1.2's and do not
  apply.

Check the zip before you unzip it: the release page has its `.sha256` file beside it, and `INSTALL.txt` gives the
command. From a clone of the repository, copy the list below yourself.

### Upload these

Into the site's folder (the docroot, the folder the site's address opens, for example public_html):

- `assets/`
- `images/`
- `templates/`
- `lib/`
- `src/`
- `staff/`
- `modules/`
- `upgrades/`
- `scripts/install.php` and `scripts/upgrade.php`, inside a scripts folder: the shell path uses them
- `*.php`: every PHP file in the top folder: the pages a player opens
- `favicon.ico` and `apple-touch-icon.png`: the game's icons that browsers and phones look for in the top folder
  (the other two, `assets/brand/favicon.png` and `assets/brand/favicon.svg`, come with `assets/`)
- `LICENSE.txt` and `NOTICE`: the license and the credits (section 6, "The credits")

### Do not upload

The game does not use these. If one is uploaded by mistake, the server rules in section 3 still refuse it.

- `vendor/`: development tools only. The game never loads it, and it shows every package and version. Never run
  `composer install` in the site's folder.
- `.git/`, `.github/`, `.gitignore`: the project's history and its own automation.
- `tests/`, `lab/`, `local/`, `docs/`: tests, the historical lab, local play and the project's documents.
- `scripts/art/`, `scripts/asset-versions.py`, `scripts/build-release-package.py`, `scripts/lint-php.py`, `scripts/local-play.py`,
  `scripts/release-upgrade-check.py`, `scripts/tooling-shards.py`, `scripts/update-compatible-modules.py`, `scripts/validate-project.py`,
  `scripts/verify-historical-baseline.py`, `scripts/wiki/`: the project's own tools (everything in the scripts folder but the two
  commands above).
- `composer.json`, `composer.lock`, `project.json`, `phpunit.xml`, `phpstan.neon`, `phpstan-new.neon`,
  `phpstan-baseline.neon`: development files.
- `README.txt`: 1.1.2's own readme, kept unchanged in the repository and beside `upload/` in the package. Its install
  steps are 1.1.2's; the credits it gives are in `LICENSE.txt`, `NOTICE` and every page's footer.
- `*.md`: the project's Markdown document in the top folder (`README.md`; the others are in `docs/`).
  The short notes inside `assets/` and `upgrades/` come with their folders. The game needs `upgrades/` and the upgrade
  steps in it (a fresh install records them as applied, and an upgrade runs the ones a database lacks), and the server
  rules refuse Markdown anywhere.

Upload into a new, empty folder. Leaving the files of an older copy beside the new ones mixes two versions.

## 3. The docroot and the paths a server must refuse

The game's folder is the docroot: the folder holding `index.php`. The game can also live in a sub-folder of a larger
site; then that sub-folder is the game's folder.

### Served on purpose

- `*.php`: the pages in the game's folder (each one starts by marking itself as a page)
- `staff/`: the staff pages (the Grotto, the editors, the records), each requested by its own address, such as
  `staff/user.php`. They need a signed-in account with the right staff flag, as they always did; only their folder is new.
- `assets/`: the style sheets, scripts, fonts and art, and the pictures staff upload, which the game writes to
  `assets/uploads/` as `<kind>/<number>.webp` (section 6, "Pictures staff upload"). That folder serves only those files.
- `images/`: the few 1.1.2 images still used
- `templates/`: the page template (harmless to serve)
- `favicon.ico`, `apple-touch-icon.png`: the game's icons in the top folder (the green L);
  `assets/brand/favicon.png` and `assets/brand/favicon.svg` are the other two
- `LICENSE.txt`, `NOTICE`: the license and credits
- `.well-known/`: certificate renewals (your panel may create it)
- `/.well-known/game-listing.json`: the Game List's listing, only when the game sends this one address to
  `game_listing.php` (see "The game list's listing address" below). It answers 404 until an administrator turns the
  listing on.

### Refused

Each of these answers "not found" (404) or "forbidden" (403). Why, in one line each:

- `lib/`, `src/`, `modules/`: the game's internal code, `lib/common.php` and `lib/battle.php` (included by the pages,
  never opened directly) among it. Each file there already answers a direct request with an empty 404; the rule makes
  sure nothing in the folder is ever served.
- `upgrades/`: the upgrade steps, run only by the upgrade, never by a visitor.
- `scripts/`: the install and upgrade commands, for the shell only. They answer 404 over the web anyway.
- `vendor/`, `tests/`, `docs/`, `lab/`, `local/`, `var/`: development material that does not belong on a server.
- Dotfiles and dot folders (`.git/`, `.github/`, `.gitignore`, `.htaccess`, `.env`, `.local-play/`): history,
  automation, server settings and secrets. Except `.well-known/`.
- `dbconnect.php`: the configuration file, with the database password. PHP reads it from the disk; nobody needs to
  request it.
- `prefixes.php`: an optional table prefix map, read the same way.
- `resurrection-setup.php` and `resurrection-setup-failures.php`: the setup token file and its failure counter
  (section 5). `setup.php` reads them from the disk; a request for them is refused.
- `composer.json`, `composer.lock`, `project.json`, `phpunit.xml`, `phpstan.neon`, `phpstan-new.neon`,
  `phpstan-baseline.neon`: development files.
- `README.txt`: 1.1.2's own readme, not uploaded (it stays beside `upload/` in the package).
- `*.md`: Markdown documents anywhere, including `assets/README.md`.

### Sample server rules

Three sample files hold these rules. They are samples, not active: the game never reads them. In the release package
they are in `hosting/`, beside `upload/` (in the repository, in `docs/hosting/`), and neither folder is uploaded. Copy
the one you need, change the lines marked CHANGE, and check it.

- `hosting/nginx.conf`: nginx with PHP-FPM. Check with `nginx -t`.
- `hosting/apache.conf`: an Apache 2.4 virtual host, with mod_php or PHP-FPM. Check with `apachectl -t`.
- `hosting/htaccess`: the same rules for a host where you cannot edit the server's configuration. Upload it into
  the game's folder and rename it `.htaccess`. If every page then answers 500, the host does not allow one of its
  directives: delete it again and ask the host (the file's comments say which directives it needs).

Each of the three has one extra rule for the Game List, described next; a game that never turns the list on is fine
without it, because the listing then has nothing to answer. The three also keep `assets/uploads/` to its `.webp`
pictures (`hosting/nginx.conf` and `hosting/apache.conf` in their own blocks, the `.htaccess` sample through the folder's
own `.htaccess`, which the package ships), so a file put there by any other way is never served or run.

A panel host without either can still run the game: the internal code refuses direct requests itself, the
configuration file and the token file show an empty page, and the files in "Do not upload" are not there. Keep the
configuration file outside the folder when you can (section 4).

### The game list's listing address

The Game List (Game, Game list in the staff navigation) is a public directory of running games at
https://games.dragonsys.org. A game that its administrator lists publishes a short description of itself at one fixed
address under its own site, `/.well-known/game-listing.json`, and the list reads it. That address starts with a dot,
and the server rules above refuse dot paths, so the server has to send just that one address to `game_listing.php`,
before the dot-path rule. The three sample files already hold the rule:

- `hosting/htaccess`: `RewriteRule "^\.well-known/game-listing\.json$" game_listing.php [L]`, inside the
  `RewriteEngine On` block and above the rule that refuses dot paths. In a game's sub-folder it sits in that folder's
  `.htaccess`, and the address is `<folder>/.well-known/game-listing.json`.
- `hosting/apache.conf`: `RewriteRule "^/\.well-known/game-listing\.json$" "/game_listing.php" [PT,L]`, in the HTTPS
  virtual host.
- `hosting/nginx.conf`: `location = /.well-known/game-listing.json { rewrite ^ /game_listing.php last; }`, before the
  location that refuses dot paths.

There are three things to leave alone. Send only that one file to PHP, never the whole of `.well-known/`, because the
acme-challenge folder in it has to keep working or the next certificate renewal fails. Do not put a real file of that
name there either, since a real file would be served even while the listing is off. And `game_listing.php` answers on
its own, before the game's session starts: the list reads the listing while the administrator's own request, the one
that registers the game, is still waiting for its answer. PHP therefore needs two workers at once, which php-fpm and
Apache give by default. A server that runs PHP one request at a time would make the list wait, and the registration
would time out. PHP's built-in test server does this unless its PHP_CLI_SERVER_WORKERS variable is set.

To check it, leave the listing off and run `curl -i https://<game>/.well-known/game-listing.json`. The game should
answer 404 itself, not your host's error page and not 403. Once an administrator turns the listing on, it answers 200
with the JSON. Then check that the acme-challenge folder under .well-known still answers as it did.

The page takes a description of the game, 1 to 500 characters, which is what the list shows. It also offers two
separate choices, whether to show the number of players and whether to show the number of active players, and holds
the list's address (https://games.dragonsys.org unless you change it).

Turning the listing on and saving it, and every later save while it is on, makes the server send one POST to the list's
`/register` address. It carries one form field, the game's own address from the Game address setting (Settings, Server
and mail). Turning the listing off sends one to `/unregister`. Both go out over HTTPS from the server (curl when PHP has
it, PHP's own streams otherwise), wait at most ten seconds and follow no redirect. The game address has to be an
https:// address on the standard port with no query, or nothing is sent and the Game list page says why. If your host
allows no outgoing connections, registering fails and the page shows the reason, and the Join link on the same page
lets you add the game from your browser instead. A request that fails never undoes a save. It is kept as a line on the
page, with a Register again button. This is not LoGDnet, which stays disabled.

## 4. The configuration file

The game keeps its database settings in one PHP file. Where it looks:

1. If the environment variable `LOGD_DBCONNECT` is set, that absolute path, and only it. A `dbconnect.php` in the
   game's folder is then ignored.
2. Otherwise, `dbconnect.php` in the game's folder.

**Use `LOGD_DBCONNECT` when you can**, with the file in a folder outside the docroot, for example a folder named private
beside public_html. The database password then never sits in a folder the web server serves.

How to set it, depending on the server:

- **Apache:** `SetEnv LOGD_DBCONNECT /home/you/private/dbconnect.php` in the virtual host, or in the game's
  `.htaccess` if the host allows it.
- **PHP-FPM:** `env[LOGD_DBCONNECT] = /home/you/private/dbconnect.php` in the site's pool file, or
  `fastcgi_param LOGD_DBCONNECT /home/you/private/dbconnect.php;` in nginx.
- **A hosting panel:** some panels have an environment variables setting for the site or its PHP. If yours has, add
  `LOGD_DBCONNECT` there.
- **The scheduler and the shell** need it too: the commands in sections 5 and 7 show how.

The path must be absolute (start with `/`). If it is not, the game shows the configuration page (below).

**Owner and mode.** The file holds the database password, so only the site's own user, and the web server where it
must, may read it:

- When PHP runs as your own user (most panels): owner you, mode `0600`.
- When PHP runs as the web server's user (for example www-data) and the file is yours: owner you, group the web
  server's group, mode `0640`.
- Never readable by everyone.

The install writes the file `0600`, owned by whoever ran it: you, when you install from the shell, or PHP's user,
when you install through `setup.php`. If PHP runs as another user than the one who wrote it, change its group and
mode as above, or PHP cannot read it.

**The configuration page.** When the file exists but the game cannot use it, every page shows "The game cannot read
its configuration" (status 503) and says which file and why:

- "The file exists, but PHP cannot read it.": owner, mode, or a folder above it that PHP's user cannot enter.
- "The file could not be loaded": the file is damaged, or was changed by hand. The page gives the line PHP stopped at.
- "LOGD_DBCONNECT is set, but it is not an absolute path.": fix the variable.

The same reason goes to the PHP error log once. Nothing from the file is ever shown or logged. A file that does not
exist is not this page: the game shows "The game has not yet been installed".

**Mail settings.** The same file holds the mail transport's settings when you send through SMTP (section 11): its
password sits beside the database's, protected by the same owner and mode. The game reads them on every page; nothing
about them is stored in the database.

**Update check settings.** The file may also name where the daily update check asks for the latest release
(`UPDATE_CHECK_URL`, and a CA file in `UPDATE_CHECK_CAFILE`), for a fork that publishes its own releases. Most hosts
leave both out: the game then asks the project's own GitHub releases (section 9, "The update check").

**Compatible list settings.** Likewise, the file may name where the compatible module list's download fetches the list
(`COMPATIBLE_LIST_URL`), a CA file (`COMPATIBLE_LIST_CAFILE`) and the public key its signature must verify with
(`COMPATIBLE_LIST_PUBLIC_KEY`), for a fork with its own module list. Most hosts leave all three out (section 9, "The
compatible module list's download"). Since 2.0.0 the same address also says where a module's zip is fetched from, if the
host lets the Modules page download enhanced modules (section 9, "Downloading enhanced modules").

## 5. Install

Choose one: with a shell (5.1) or without one (5.2). Both run the same install.

### 5.1 With a shell

1. Upload the files (section 2) and point the site at the game's folder.
2. Sign in to the shell and go to the game's folder.
3. Put the values in the environment, not on the command line, so they stay out of the shell's history (`read -s`
   asks without showing what you type):

   ```bash
   export LOGD_DBCONNECT=/home/you/private/dbconnect.php
   export DB_HOST=localhost DB_NAME=yourdb DB_USER=youruser
   read -s DB_PASS && export DB_PASS
   export RESURRECTION_ADMIN_LOGIN=admin RESURRECTION_ADMIN_EMAIL=you@example.org
   read -s RESURRECTION_ADMIN_PASSWORD && export RESURRECTION_ADMIN_PASSWORD
   php scripts/install.php
   ```

   With `LOGD_DBCONNECT` set and no file there yet, the command writes the configuration file at that path (`0600`)
   and installs. `DB_PREFIX` is optional (letters, digits and underscores). The administrator's password must be 12
   to 72 bytes. The command prints a one-line summary (tables, modules, the administrator) and never a password.

   Without `LOGD_DBCONNECT` the game reads `dbconnect.php` in its own folder, so the command must write it there:
   `php scripts/install.php --write-config --allow-served-path /home/you/public_html/dbconnect.php` (the full path
   of `dbconnect.php` in the game's folder). The server rules in section 3 then refuse requests for it.

4. `--modules=none` installs every bundled module turned off; the default turns on the recommended ones.
5. Check the file's owner and mode (section 4), set the server URL (section 6), and set up maintenance (section 7).
6. Sign in with the administrator account.

### 5.2 Without a shell: `setup.php`

This section is the first install. An upgrade through `setup.php` needs no token file: it asks for a top
administrator's login and password instead (section 9).

1. Turn on HTTPS for the site.
2. Create the database and its user in the panel (section 1).
3. Upload the files (section 2).
4. Optional, if you can set `LOGD_DBCONNECT` (section 4): create the private folder now and set the variable. The
   configuration file and the token file then live there.
5. Open `https://your-site/setup.php`. It checks PHP's version and extensions, `memory_limit`, `max_execution_time`,
   whether the configuration's folder can be written, the database server's version, and HTTPS. Fix anything that
   fails, then reload. A PHP newer than 8.6 is not a failure but a warning: the project does not test it (section 1).
   The same goes for a database other than MariaDB 10.11 or 11.4 or MySQL 8.4. The database line shows a version
   only once setup can connect: when the configuration file already exists, and on every upgrade.
6. The page shows a file of two lines and the folder to put it in: the game's folder, or the `LOGD_DBCONNECT` file's
   folder when that is set. In the panel's file manager, create `resurrection-setup.php` there and paste the two lines.
   - Line 1 makes the file show nothing if anyone requests it.
   - Line 2 is the token: `rzsetup-` and 32 letters and digits. Use the one the page suggests.
   - The folder is the one that holds `dbconnect.php` (the page's "Configuration file" check names it). Some panels
     run PHP in a sandbox that names it differently: on a Synology NAS with Web Station, PHP sees the game's folder as
     `/home/php/src`, which is not the game's own `src` folder inside it.
   - Set the file to `0600` if the file manager allows.
   - It works once, for 60 minutes from when you save it. Create it in the panel's file manager: some FTP programs
     keep your computer's file time, which can make it look too old.
   - **The optional third line.** If TLS ends at a proxy in front of the site and PHP sees plain HTTP, add a third
     line, exactly `https-terminated-upstream`. The page then trusts the proxy's `X-Forwarded-Proto` header for this
     one install. Without that line the header is never trusted.
7. Back on the page, type the token. Then fill in the database values (they are skipped when the configuration file
   already exists and its database is empty), the first administrator's login, password and email, and the modules
   (recommended or none). Press Install. The install runs in parts of at most 20 seconds (or half of
   `max_execution_time` when that is lower), so that no request outlasts the host's limit or a proxy in front of the
   site (Cloudflare gives up after about 100 seconds). Each part's page says "Installed N of M parts" and sends the
   next part by itself. Without JavaScript, press Continue. If the page stops, see section 5.3.
8. The last screen says what was done: where the configuration file was written, the tables and modules, and that the
   token file was deleted. If it says PHP could not delete the token file, delete it now.
9. On the same screen, choose how maintenance runs (section 7).
10. Set the server URL (section 6), then sign in with the administrator account.

**Rules `setup.php` keeps.** It answers only while the game is not installed, or while its database is behind (an
upgrade). Once the game is installed and current it is an empty 404. Plain HTTP is refused, except from the server
itself. What each state needs:

| State | What `setup.php` needs |
|---|---|
| No configuration file, or an empty database (first install) | the token file `resurrection-setup.php` and its value, then the install form |
| An install that stopped partway | the token file again, then it continues from its last finished part |
| Installed, with the database behind the files (an upgrade) | a top administrator's login and password typed on the page, and the backup box; no token file |
| Installed and current, or anything else | nothing: an empty 404 |

For an install, after 10 wrong attempts in 15 minutes against one token file the page refuses that file for the rest
of the 15 minutes ("Too many attempts"); a new token file starts a new count. Install failures are counted in
`resurrection-setup-failures.php` beside the token file, which the install deletes when it succeeds. For an upgrade
the failed sign-ins are counted in the `faillog` table instead (section 9).

### 5.3 If an install fails

Nothing is ever cleared automatically.

- **Refused before it started** ("Installation refused", for example a database that is not empty, a wrong password
  or a weak administrator password): nothing was changed. Fix what it says and try again.
- **Stopped partway** (the page stopped answering, a proxy's timeout or a 500 error, the browser was closed, or
  "Installation failed"): the database records the last part that finished, and the game shows "The game is
  unavailable: its install is not finished yet". Open `setup.php` again: it says the install stopped partway, asks for
  the token (the same token file, if it is still there and less than 60 minutes old; otherwise create a new one), and
  continues from the last finished part, with the administrator and modules chosen when it started. With a shell, run
  `php scripts/install.php --continue` instead. A part cut off in the middle runs again from its start.
- **It stops at the same place every time:** something in the host refuses that part. Check the PHP error log, then
  empty the database in the panel (for example in phpMyAdmin: select every table, then Drop) and install again. A
  configuration file the install already wrote is kept and used.
- **Installed before version 1.6.1, or an older failure:** the database holds part of a game with no record of its
  parts, so `setup.php` answers 404 and the game shows "Game Unavailable: its database is not a completed
  installation". Empty the database as above, then install again.

The PHP error log has one line for a web install that failed: `Resurrection: web install failed (<phase>) at
<file>:<line>`.

## 6. Settings to check after the install

Sign in as the administrator and open Settings (`staff/configuration.php`). Every staff page has the staff navigation: a
column at the left on a computer, and on a phone the Menu at the top of the page. It lists Staff home
(`staff/superuser.php`, 1.1.2's Grotto); then Players (Accounts, Bans, Petitions, Moderation, Contributor points, Bios, Message of the day),
World (the content editors, Nasty words and the modules' editors), Game (Settings, Modules, Web maintenance, Account
mail, Privacy policy, Game list, Maintenance mode, Untranslated texts, Reset game) and Records (Game log, Stats, Referring sites, Moderation audit), each only for staff
whose flags allow it; and last Back to the game. An account's flags are on its Staff flags tab in Accounts, each
named by what it opens (since 1.1.0: the Settings flag is 1.1.2's Edit Game Configurations, the Accounts flag its Edit
Users, the Moderation flag its Moderate Comments). Settings is under Game. Its settings are in ten groups, listed at the
top of the page; each setting shows what it does, its default and its key, and the find box narrows the page to the
settings whose name, help or key match. Above the groups, the setup checklist says, line by line, whether the
game address, the sender address, daily maintenance, the Content Security Policy, the source code address, account
mail and the update check look right, each with its reason and a link to the setting or page. Ten settings are
marked "Asks first": the five that delete data, the game day's length and clock, the main village's name, the
Content Security Policy and Ironman mode. A save that changes one of them saves nothing until you confirm it on the page that follows,
which shows each change from the old value to the new one and what it will do. A save stores only the settings you
changed: one you did not touch keeps its stored value, even one another staff member changed while you had the page
open. A stored value the page could not save, such as a choice that is not one of the options, is shown as it is and
marked, and is kept until you change it. A change the game cannot take (a number outside its range, a smallest value
above its largest, a village or inn name longer than 25 characters, a game address it cannot build links from) is
refused with one line that says why, and nothing is saved: the page comes back with every value you sent, the refused
setting marked "Not saved" with that line beside it, so you put it right and save again without losing your other
changes. The modules' settings are under **Module settings** in This page, closed until you open it. Check these:

- **Game address** (`serverurl`, under Server and mail): the game's own address with `https://` and a trailing
  slash, for example `https://game.example.org/`. The install stores the address of the request it ran in
  (`setup.php` over HTTPS: the right one, as PHP saw it; `scripts/install.php`: `http://localhost/`), so check it. The
  game puts it in its mail and in the web maintenance address, so it must be `https://`. A save refuses an address the
  game cannot build links from: it must be the whole address, starting with `https://` or `http://`, with a host name
  or address and no query.
- **Sender address for game mail** (`gameadminemail`, under Server and mail): a real address you read. It is the
  sender of the game's mail and receives petition notices when **Mail each new petition to the sender address**
  (`emailpetitions`) is on.
- **Sender name for game mail** (`mailfromname`, under Server and mail, since 1.1.0): the name a mail program shows
  beside the sender address, "Legend of the Green Dragon" by default. Set your game's own name, or leave it blank to
  send the address alone (section 11).
- **Source code address** (`sourceurl`, under Server and mail): the version line in every footer, "LoGD: Enhanced"
  and the version, links to it. The default points at this version's public repository,
  https://github.com/Dragonsys/lotgd-resurrection-enhanced, which holds its unchanged source (maintenance task 35; a
  game that still has Resurrection's address moves to it with upgrade step 0011). `LICENSE.txt` says,
  in its own words, that "if you put this game on a web server and allow people 'outside of a normal circle of family
  and its social acquaintances' to play there, then you are publically performing this work and MUST either a) make
  any and ALL changes which you make to the game available on request (...), b) make arrangements privately with the
  authors wherein they grant you a special license, or c) remove the code entirely from the machine." Read it in full.
  If you change the code and publish your changed source, point this setting at it.
- **The credits.** Every page's footer shows the 1.1.2 copyright line and license block and, in the version line under
  them, the credit to Resurrection, "based on Resurrection by Phoenix 2:33 LLC and Jim Lunsford", with its three links
  (the small pop-up frame, which a module may still draw for its own page, shows it on its own line). Section 4(d)
  of CC BY-NC-SA 2.0 (quoted in full in `NOTICE`) covers keeping the work's copyright notices intact and giving credit,
  with the URI the licensor names "to the extent reasonably practicable", and in a derivative work "at a minimum such
  credit will appear where any other comparable authorship credit appears and in a manner at least as prominent as such
  other comparable authorship credit". What follows is how the game behaves, not a license term: if the page template is
  changed so that it lacks these lines, the game draws its built-in frame with them instead. You may change your copy of
  the code under the license.
- **Content Security Policy** (`csp_mode`, under Sign-in and security): leave it at Enforce (`enforce`). Every page
  the game ships works under it. Choose Report only (`report-only`) only for a third-party module that still prints
  inline script or inline style: its pages break under Enforce. Report only blocks nothing and makes the browser
  report what it would block in its console; Off (`off`) sends no policy. The other protections (frame, content type,
  referrer) are sent whatever it says. It asks first: a change is saved only once you confirm it.
- **Sign-in limits** (under Sign-in and security). The game refuses sign-ins for a while after too many failures,
  counted in the database's `faillog` table. Three limits, each a number Settings keeps inside its range:
  - **Failed sign-ins for one name from one address per 15 minutes** (`signin_fail_pair`): default 5, 3 to 100.
  - **Failed sign-ins from one address per 15 minutes** (`signin_fail_address`): default 20, 5 to 1000.
  - **Failed sign-ins for one name from all addresses per hour** (`signin_fail_account`): default 50, 20 to 1000. It
    is high on purpose: lower, anyone could keep a player out by failing on purpose.

  Over a limit, every attempt gets the same "Too many attempts. Try again in N minutes." and no password is checked.
  The waits end by themselves; there is nothing to reset. A wrong password and a name no account has get the same
  answer, so the sign-in form does not show which logins exist. The address is the one PHP sees (`REMOTE_ADDR`; for
  IPv6, its /64), never a header the visitor can send such as `X-Forwarded-For`. **Behind a proxy or a CDN**, PHP sees
  the proxy's address for every visitor, so they all share one address's limit (20 failures in 15 minutes, among
  them). Make the server set the visitor's real address from the proxy's header only for requests that come from the
  proxy (in nginx, its real IP module's set_real_ip_from and real_ip_header; in Apache, mod_remoteip's
  RemoteIPHeader and RemoteIPTrustedProxy), or raise `signin_fail_address`.
- **Sign-up, comment and mail limits.** The game also limits floods of new accounts, comments and player mail, each
  with numbers Settings keeps inside their ranges:
  - **Sign-ups one address can make per hour** (`signup_hourly`, under Sign-ups and accounts): default 5, 1 to
    100. It holds whether or not new players must confirm their address. It counts the same address as the
    sign-in limits, so behind a proxy set the real address as above, or every visitor shares one count.
  - **Comments one player can post in the time below** (`comment_post_limit`), within
    **Seconds the comment limit counts back** (`comment_post_window`), under Chat and player mail: default 6 comments
    in 60 seconds, in every place with comments together; 1 to 100 comments, 10 to 3,600 seconds. Staff with the
    Moderation flag are not limited.
  - **Messages one player can send in the time below** (`mail_send_limit`), within
    **Seconds the mail limit counts back** (`mail_send_window`), under Chat and player mail: default 10 messages in
    600 seconds (10 minutes); 1 to 100 messages, 60 to 86,400 seconds. The game's own mail is never limited, and
    neither is a player's report of an abusive message.

  Over a limit, the player is told what was not done, how long to wait and "Nothing was changed.", and a comment or
  message they typed is shown again so it is not lost. As with the sign-in limits, the waits end by themselves. 1.1.2's
  own controls stay as they were: in each comment section except clan halls, a player who wrote half of the comments
  the section shows from today waits until others post
  (**Limit a player to half of a section's comments today** (`postinglimit`); staff are not limited), the same comment
  twice in a row is dropped, a comment holds at most 200 characters, an inbox holds at most
  **Most messages in an inbox** (`inboxlimit`, 50 by default, 1 to 10,000) messages, a message holds at most
  **Longest player mail in bytes** (`mailsizelimit`, 1,024 by default, 1 to 65,535), and a network address or a player
  may file at most 5 petitions a day. Anything beyond these, such as a CAPTCHA or limits at the web server, is yours:
  the host checklist's "Abuse control: your part" ([section 14](#14-the-host-checklist)).
- **Pictures staff upload** (`assets/uploads/`, since maintenance task 153, issue #223). Staff can upload a picture for a
  forest creature (Creatures), a training master (Masters), a mount (Mounts), a road monster and a village's banner (the
  Village Editor), each with the flag that opens that editor and no other. It needs three things from the server:
  - **GD with PNG and WebP support** in PHP (section 1). Where it is missing the editor leaves the form out and says so.
  - **A folder the web server can write**: `assets/uploads/` and the folders the game makes in it (`creature`, `master` and
    `mount`, and the ones a module that is on declares for its own editor: the Villages module's `villages-monster` and
    `villages-village`). Give the PHP user write permission on `assets/uploads/` only, not
    on `assets/` itself. Where the folder is read-only the editor leaves the form out and says so.
  - **Upload limits that fit**: `upload_max_filesize` and `post_max_size` of at least 3M (the game accepts a file up to 2 MB,
    and PHP's usual default of 2M for `upload_max_filesize` is just short). A file over the server's limit is told so on the
    page, and nothing is changed.

  What the game does with a file: it accepts only PNG and WebP, judged by the contents and never by the name, refuses
  one that is too small or too large (a portrait must be 64 to 2048 pixels each way, a banner 600 to 4096 wide and 200 to
  2048 high), decodes it, cuts the middle to the picture's shape (600 by 657 for a portrait, 1200 by 400 for a banner) and
  writes a fresh WebP of at most 400 KB under a name it makes itself, `assets/uploads/<kind>/<number>.webp`. Nothing of
  the uploaded file is kept, so metadata and anything appended to the file are gone. Staff tick a box saying they have
  the right to use the image. A picture is replaced or removed only after a question on a page from the server, and a new
  picture that was never confirmed is thrown away the next time that editor's page is opened.

  Three things are the host's to do. **Serve only the pictures:** the sample rules do (section 3), and for another server,
  serve only `.webp` files there, as images, and never run code from the folder. **Keep the folder when you upgrade**
  (section 9, step 2) and in your backups (section 10): the pictures are not in the database or in the package. **Know
  the license:** an uploaded picture is not part of the game's own art and is not under its CC BY-SA 4.0 license
  (`assets/LICENSE`); the game shows no credit for it, so you hold the rights to what your staff upload.
- **Check for new releases once a day** (`update_check`, under Server and mail): on by default. Once a day, daily
  maintenance asks the project's GitHub releases whether a newer release is out, and Staff home and Settings tell you
  (section 9, "The update check"). Set it to No and the game makes no connection for it, unless an administrator
  presses **Check for an update now**.
- **Sign-ups confirm their address by mail** (`requirevalidemail`, under Sign-ups and accounts): shown locked off,
  with "Turn on account mail first" and a link to the Account mail page, until account mail is on (section 11). Then
  you may turn it on: a new player must confirm their address by mail before they can sign in. If account mail goes off
  later, the game reads it as off again whatever is stored.
- **Ironman mode** (`ironmanmode`, under Gameplay, New days and the dead): Off by default. **Players choose** lets each
  player make their character an Ironman on the sign-up page or in Preferences, and **Everyone** makes every character
  one, those already playing included, which is why that change asks first. An Ironman who dies is held among the dead
  for **New days a dead Ironman stays dead** (`ironmanreturndays`, 0 to 30, 1 by default): the new day does not raise
  the character, Ramius's resurrection is closed and the graveyard does not offer it, and a character raised any other
  way is put back to 0 hitpoints, until that many new days have begun. 1 means the next new day, 3 means two days of
  waiting and the return on the third, and 0 is hard mode: the character stays dead for good. A held character still
  gets each new day's other work and is told how many days are left, and the days spent dead are not counted in its
  age. No Ironman can switch it off. Its way out is a new character on the same account (Preferences, or the Shades once
  it has fallen for good), which lays the old character to rest, records the run in the Hall of Fame's Ironman section
  and keeps the login, password, email address and preferences. Setting the mode back to Off keeps the flags and the
  marks and stops the hold: a held character then returns at its next new day. To lift one hold by hand, raise the
  character's hitpoints in Accounts. The mark shows in the warrior list and the Hall of Fame, and a module can hear
  `ironman-fallen` (`docs/MODULE-AUTHOR-GUIDE.md`).
- **Realm rules for the bank and Ramius** (under Economy, Bank, and Gameplay, New days and the dead).
  **The bank pays no interest and charges none on debt** (`nointerest`) is No by default. Set it to Yes and a new day,
  and Ramius's resurrection, leave every player's savings and debt exactly as they are; the new day says "The bank pays no interest in
  this realm" in place of the day's rate, the banker says it at the counter, and the About page's setup list and the new
  player's primer say it too. The four interest settings below it simply have no effect while it is on, and nothing is
  lost: turn it off again and the next new day pays and charges as before. **Favor a resurrection costs**
  (`resurrectionfavor`, 10 to 1000, 100 by default) is what Ramius takes to bring a dead player back, and the least favor
  a dead player needs before the offer appears. The graveyard's menu and favor meter, the favor bar, the resurrection
  button and the check all use the same number, a value outside the range is used as the nearest end of it, and a player
  who already has the favor for the old price and not for a new, higher one is simply not offered it (the favor stays
  theirs). Ironman's rules are unchanged: a held Ironman is not offered the resurrection at any price.
- **Gold on hand below which the target list hides a player** (`pvpminpurse`, under Gameplay, Player fights;
  maintenance task 155, issue #38). The list of players to attack, in the fields and at the inn, leaves out, unless a player asks to see them, the players attacked too
  recently (`pvptimeout`, 600 seconds by default) and the players carrying less gold than this setting, which is 25
  by default and runs from 0 to 100000 (0 hides nobody). A line above the list says how many are left out and links
  to show or hide each kind. The list never prints another player's gold, and a player's choices are plain links
  that the game does not store. A module can add a column to the list with the `pvplistcolumns` hook
  (`docs/MODULE-AUTHOR-GUIDE.md`); the bundled Dag Durnick module uses it to show open bounties.

## 7. Daily maintenance

Once per game day (every 6 hours with the default 4 game days a day) the game runs its daily maintenance: cleanups,
character expiration and the modules' daily events. Something must start it. Ask every 15 minutes; it runs at most
once per game day, and the other requests do nothing.

Among the cleanups: referers not seen for a month (or for `expirecontent` days, when that is shorter), news older than
`expirecontent` days (180 by default) and petitions closed for 7 days, each with a line in the game log (Records, Game
log) when it deleted something. Until 1.1.0 these three went only when someone opened their pages. Open petitions and
permanent bans are kept.

Daily maintenance also runs the update check, at most once a day, while **Check for new releases once a day**
(`update_check`) is on (section 9, "The update check"). Nothing else runs it by itself: no page a player or a staff
member opens does. Since 1.8.0 a top administrator can also press **Check for an update now** on Settings (and
**Download the list now** for the compatible module list, section 9), which runs the same check at once.

Staff home's **Daily maintenance** tile (the Settings flag) says when maintenance last ran and how (the
scheduler, `cron.php`, or web maintenance, `webcron.php`), with its result. It says **Needs attention** when it has
never run, when its last run failed, or when the last run is more than a game day and an hour old ("Late"): a
schedule every 15 minutes, or even hourly, never gets there, so "Late" means a game day's maintenance can have been
missed. It links the Web maintenance page.

### Closing the game for maintenance

When you need the game quiet, for a restore or a big upload, close it from Game, Maintenance mode (the Settings flag).
It needs no shell and no file change. Players and visitors then get the same "Down for Maintenance" page the game shows
during an upgrade, as a 503 with `Retry-After: 300`, a "Try again" link to the home page and the line you typed, if you
typed one. The home page, which is the sign-in screen, keeps its layout instead: the "Down for Maintenance" heading, the
explanation and your line take the place of its welcome, and the sign-in card says that only staff can sign in, with no
way to create a character. Its form works as ever, and a player who signs in anyway is sent back to the home page with
that sentence. Staff with the permission to manage modules, and top administrators, sign in there and use the game as
usual, with a reminder at the top of every page. A player who was signed in is
not logged out, and picks up where they were once the game opens. Staff who have only the Settings flag cannot close the
game, because they would be locked out with everyone else.

The daily maintenance in this section keeps running while the game is closed, from the scheduler or from web
maintenance, since neither is a page. The game list's listing keeps answering and says sign-ups are closed. Creating a
character and mail password recovery are pages, so they are closed too. A game reset in progress or a waiting upgrade
show their own pages first. Closing and opening each leave a game log line. The setting is `maintenance_closed` (0 or
1); if every account that could open the game is locked out, set it back with
`UPDATE settings SET value='0' WHERE setting='maintenance_closed'`. It replaces the old serversuspend module, which a
game should uninstall once it has this.

### With a scheduler that runs PHP (best)

Run `cron.php` with the panel's PHP 8.4, 8.5 or 8.6, every 15 minutes. Leave web maintenance off.

- **cPanel**, Cron Jobs, "Once Per Fifteen Minutes", command:

  ```sh
  LOGD_DBCONNECT=/home/you/private/dbconnect.php /usr/local/bin/php /home/you/public_html/cron.php > /dev/null
  ```

- **Plesk**, Scheduled Tasks, "Run a command", every 15 minutes, with the site's PHP:

  ```sh
  LOGD_DBCONNECT=/var/www/vhosts/example.org/private/dbconnect.php /opt/plesk/php/8.4/bin/php /var/www/vhosts/example.org/httpdocs/cron.php > /dev/null
  ```

- **A shell's crontab**, as the site's user:

  ```sh
  */15 * * * * LOGD_DBCONNECT=/home/you/private/dbconnect.php php /home/you/public_html/cron.php > /dev/null
  ```

Change the paths to yours; the PHP path differs between hosts (the panel shows it). Leave out the
`LOGD_DBCONNECT=...` part if the configuration file is `dbconnect.php` in the game's folder. Run it as the site's own
user, so it reads the same configuration file as the pages.

On success `cron.php` prints one line of JSON (`complete` or `already-complete`), which `> /dev/null` discards. Its
errors go to the scheduler's error output, which most panels mail to you: for example "Maintenance refused: there is
no configuration file, so the game is not installed. Nothing was run." It then exits with code 1. Over the web,
`cron.php` answers 404.

### With a scheduler that can only fetch an address

For schedulers such as Plesk's "Fetch a URL", cron-job.org or EasyCron:

1. Open Web maintenance (in the staff navigation, under Game) and press "Turn on web maintenance" (or choose it on
   `setup.php`'s last screen). The page shows the secret address and the key once. Copy them then: the game keeps only
   a fingerprint.
2. **Prefer the header.** If the scheduler can send a request header, ask for `https://your-site/webcron.php` and send
   the key in the `X-Resurrection-Maintenance-Key` header. The key then stays out of address logs.
3. Otherwise use the whole address, `https://your-site/webcron.php?key=...`. It must start with `https://`. If the
   address shown starts with `http://` or names the wrong site, set the server URL (section 6), then press "Make a
   new address".
4. Every 15 minutes.

A request with the right key answers `OK` whatever happened. Any other request is an empty 404. If the address leaks,
press "Make a new address": the old one stops at once. "Turn off web maintenance" stops every address.

### The status line

The Web maintenance page shows "Last maintenance": when it last ran, by which path ("the command (cron.php)"
or "the web address") and how it went (complete, already done for this game day, skipped because another run held
the lock, or failed: see the PHP error log). Check it the day after you set maintenance up.

### With neither

The game still plays: each player's own new day is separate. But the daily cleanups, character expiration and the
modules' daily events never run, and old data piles up.

### What deleting a character removes

A character is deleted by its player (Preferences, while **Players may delete their own character** (`selfdelete`) is
on), by an administrator in Accounts, or by character expiration. All three take the same path, in one database
transaction:

- **Deleted:** the account and what exists only about the player: its saved page, comments, mail sent and received,
  news lines, module preferences, account mail links, debug log lines, poll votes, its petitions with the staff's
  discussion of them, its dragon kill chronicle, the Ironman runs it recorded, and its account mail log rows older than a day. The rows from the
  last day lose the account but still count toward the sign-up and account mail limits, and daily maintenance
  deletes them at 30 days.
- **Kept without the player:** what other players and staff rely on. A deleted comment kept for the moderation history
  shows "Deleted character" as its author, and so do the creatures, taunts, translations and modules a deleted staff
  member wrote or installed. Debug log lines about another account, petitions the player closed, clan and MoTD texts
  the player wrote and game log lines stay, with the account taken out.
- **Kept as they are:** bans, so a ban outlives the account it was made for; and the lines that record the deletion
  and name the player: the Daily News line for a player's own or an administrator's deletion, the administrator's
  debug log line, and the game log line that names the logins character expiration deleted. They go when the news and
  the logs expire.

Copies outside the database are yours to handle: backups, the web server's logs, PHP's error log and the session
folder.

## 8. Checks after the install

Make these checks once the game is installed, and after every upgrade:

1. Open `https://your-site/dbconnect.php` (if the file is in the game's folder) and `https://your-site/resurrection-setup.php`
   (while one exists). Each must give an empty page, or the server's refusal if you added the rules. If you see text
   that starts with `<?php`, the server is showing PHP files as text: stop, and fix the server before anything else.
2. Open a refused path, for example `https://your-site/lib/` or `https://your-site/composer.json`: 404 or 403.
3. Look at the headers of the home page (your browser's developer tools, Network): `Content-Security-Policy`,
   `X-Frame-Options`, `X-Content-Type-Options` and `Referrer-Policy` are there. With `csp_mode` at `report-only` the
   first is `Content-Security-Policy-Report-Only`. The game sends these itself. Strict-Transport-Security comes from
   your server, once you have added it (section 14).
4. The day after: the Web maintenance page shows a maintenance run in its status line (section 7), and the setup
   checklist at the top of Settings says "Passing" for "Daily maintenance ran recently". Staff home shows the same at
   a glance: its health tiles (daily maintenance, account mail, the update check and sign-ups) each give their state
   in words and link the page where it is fixed; what waits for staff (petitions, bans ending this week, today's
   comments); and the game log's last ten lines. Each part shows only to staff whose flags open its page.
5. Sign in as the administrator, and create a player account in a private window, to see the game play.

## 9. Upgrade

New versions can change the database. Upgrades go one release at a time. Read the release notes first.

1. **Back up** the database and the configuration file (section 10). An upgrade that stops partway cannot be rolled
   back: the backup is the way back.
2. **Upload the new version into a new folder** beside the old one. If the configuration file is `dbconnect.php` in
   the game's folder, copy it into the new folder. Copy any `.htaccess` too, and the pictures staff uploaded: the folder
   `assets/uploads/` with everything in it (section 6, "Pictures staff upload"; the package ships only its
   `.htaccess`, so an upgrade that leaves it behind loses every uploaded picture). Then swap the folders' names in the
   file manager (the old folder becomes, for example, public_html_old). If the new version changes the database, the
   game now shows "Down for Maintenance" and no one can play until the upgrade is done. Players see only that the game
   is down for maintenance, and the page links administrators to the upgrade page, `setup.php`.
3. **Apply the upgrade**, one of:
   - **With a shell**, in the new folder, with `LOGD_DBCONNECT` set as for the install:
     `php scripts/upgrade.php --dry-run` lists what is pending and changes nothing;
     `php scripts/upgrade.php --backup-confirmed` applies it. If a step fails, the command stops, names the step and
     changes nothing after it: fix the cause and run it again (applied steps are skipped), or restore the backup.
   - **Without a shell**, open `https://your-site/setup.php`. It shows what the upgrade changes. Sign in on the page:
     type an administrator's login and password (an account with the top administrator flag, as the first
     administrator has), tick the backup box and press Upgrade. No token file is needed or created for an upgrade.
     The login and password are checked once, before any step runs, and are stored nowhere. A wrong login or password
     counts as a failed attempt in the `faillog` table, and after 10 in 15 minutes the page refuses every sign-in, even
     the right one, until the 15 minutes have passed. The command line is not affected. The upgrade runs in parts, so
     no request runs longer than the host allows: press Continue each time the page shows "Applied N of M". A part cut
     off by the host's time limit is not recorded and runs again on the next Continue. When the page says the database
     is current, the upgrade is done.

     If a `resurrection-setup.php` from the install is still in the folder, the page says an upgrade does not use it
     and it can be deleted. The upgrade never reads it for the sign-in and never deletes it. The one use left for that
     file during an upgrade is the optional third line, `https-terminated-upstream` (section 5.2), for a host whose TLS
     ends at a proxy and whose PHP sees plain HTTP. The page offers the file only on its "needs HTTPS" screen.
4. **Check**: the "Down for Maintenance" page is gone, the footer shows the new version, and the checks in section 8 pass.
   Browsers fetch the new style sheets, scripts and fonts by themselves: every one of their addresses carries a
   version (`?v=` and part of the file's hash) that changes when the file changes. So the server may let browsers
   cache `assets/ui/` and `assets/fonts/` for a long time. The custom art in `assets/custom/` carries a version too
   (`?v=` and part of the hash of the file's bytes, since maintenance task 92), so a picture replaced under the same
   name is fetched again, and the server may let browsers and a CDN cache it for a long time. The other images (the
   SVG art, the icons and the site icons) carry no version, so let browsers check them again (the server's default) or
   keep their cache short.
5. When all is well, delete the old folder.

If you upload over your old folder instead of beside it (the steps above advise against it), 2.0.0 left files behind
that nothing uses any more. Delete these from the game's folder, so no stale copy of a page stays reachable:

- the 23 staff pages that moved into `staff/`: `armoreditor.php`, `badword.php`, `bios.php`, `companions.php`,
  `configuration.php`, `creatures.php`, `donators.php`, `gamelog.php`, `gamereset.php`, `masters.php`, `moderate.php`,
  `modules.php`, `mounts.php`, `referers.php`, `stats.php`, `superuser.php`, `taunt.php`, `titleedit.php`,
  `translatortool.php`, `untranslated.php`, `user.php`, `viewpetition.php` and `weaponeditor.php`
- `common.php` and `battle.php`, which moved into `lib/`
- `installer.php`, which the game no longer has (the install is `setup.php` or `scripts/install.php`)
- `favicon.png` and `favicon.svg`, which moved into `assets/brand/` (`favicon.ico` and `apple-touch-icon.png` stay)

A bookmark or a link on another site to one of the staff pages needs the new address, `staff/<name>.php`. The old
address answers "not found": nothing redirects.

### The daily contracts module

Since `1.8.0` the game bundles one more module, Daily Contracts (`contracts`). The village's Contract Board gives each
player a few goals every new day, such as winning forest fights, finding a forest event, depositing gold, winning a PvP
fight or collecting a bounty at Dag Durnick's table. Each goal is collected once at the board for gold and experience by
level, and a whole day done earns a bonus gem. A fresh install installs it and turns it on with the recommended modules
(`--modules=none` installs it off), and the upgrade (step `0018-daily-contracts-module`) installs it and turns it on in
a game from before. To keep it off, deactivate it on the Modules page after the upgrade. The upgrade never turns it on
again. Its settings, which cover how many goals there are, the rewards, and a switch and a target for each kind, are on
the Modules page.

### The Villages module

Since `1.8.0` the game bundles a module that turns the one village into several, Villages (`villages`). It is a module
written for this game (`docs/MAINT118-20261219.md`), not the Cities module of the archive. It is installed and **off**
after a fresh install, and the upgrade (step `0020-villages-module`) installs it off in a game that never had Cities. To
use it, switch it on on the Modules page.

- **What it does.** The village you named in Settings stays the main village. You add more on the module's own page, the
  Village Editor, which is under Module editors in the staff navigation while the module is on, for staff who edit
  users. Each village has its own name, texts, what it hides from visitors, and the roads that lead to it. The four race
  villages (Human, Dwarf, Elf and Troll) are places too while the module is on, and they are in the Village Editor as
  well, while their race module is on (the Human village, which the game's own race lives in, is there whenever the module is
  on). There you edit their texts, what they hide, their chat, their road and its kind
  (none, the usual road, safe or dangerous) and the roads from them. You never edit their names, because a name is a
  setting on the Modules page (the race module's, or for Human the Villages module's own, "Name for the human village"), and a
  race village is never switched off or deleted in the editor. The Human village's stables (Bertold's Bestiary) and the
  Dwarf village's mercenary camp (the Bestiarium) are open unless you hide them there.
- **Villages from other modules.** Another module can add a village of its own the same way the race modules do, by
  registering the village with the Villages module (maintenance task 141, issue #214; the module author's guide
  describes it). Such a village is listed in the Village Editor while its module is on, cannot be switched off or
  deleted there, and is no place at all while the module is off. A module that only adds a name to the game's list of
  places, without registering it, no longer makes a place while the Villages module is on.
- **Journeys and roads.** Each player has a home village and a number of free journeys a day (`allowance`, 3 by
  default), and after those every journey costs a forest fight. A road can be safe or dangerous, and a dangerous road
  may end in an ambush. The settings `safechance` and `dangerchance` (0 to 100) are the chances, and the dangerous one
  may never be lower than the safe one. The Villages module's settings are on the Modules page.
- **Choosing a home village.** A new character's race decides their home village, as before, and a player can change it
  later (maintenance task 147, issue #210) with the Make this my home link under the city gates of a village they may
  choose. They can always choose the main village and the village of their own race, and a village you added only when
  you tick "Players may settle here" in the Village Editor (it is off for every village until you do, and a race village
  or the main village has no such box). The first change after each dragon a player slays is free. Any other change costs
  what the module's settings `settlegold` (1000 by default) and `settlegems` (1 by default) say, and a player who cannot
  pay is told so. The page asks before it takes anything. A village that is switched off is no home while it is off, so its
  settlers count the main village as home until you switch it on again, and a deleted village's settlers have the main
  village as home for good. A race's bonuses stay with the race whatever the home is. After a dragon kill a player picks a race again, and one whose home was the old race's village moves to the new race's village, while a home in the main village or in a village you added stays.
  The rules that follow home (the places a village hides from visitors and the truant master) follow the village the
  player chose.
- **Travel is a button.** A journey is made by the page's own Set out button, one use per page, so following an old
  link or reloading a page never moves a player. Staff who edit users see a "Staff" road to every village that costs
  nothing and is never ambushed.
- **A fight that waits.** The Travel pages answer only for the ambush on the road. When a player has another fight
  stored (the master's after a hunt for truants, the forest's, the graveyard's, a player's or the Dragon's), opening
  Travel takes them to that fight's own page, and no journey can begin until it is over (maintenance task 154, issue
  #245). A village that hides training or the forest from visitors still shows that one page to a player whose fight
  belongs to it, for as long as the fight waits. A stored fight no page of the game claims is refused with a link
  back to the village; staff can repair it in the user editor.
- **A game that ran Cities.** If the Cities module was installed, the upgrade step carries over its settings
  (`allowance`, `coward`, `travelspecialchance`, `safechance`, `dangerchance`, the newest player of each race village),
  each player's home village and journeys used today, the mounts' extra journeys and the drinks served in the main
  village. It also carries over the villages the `cityprefs` module held, which arrive switched off with the default
  hiding for a village, for you to check in the Village Editor. If Cities was **active**, the step switches it off and
  the Villages module on. Nothing of Cities is deleted, and you can remove it on the Modules page when you are
  satisfied. If Cities was off, the Villages module stays off. Do not run both at once. The upgrade's report lists what
  was carried over and what was skipped, such as a village whose name a race module already uses, or one whose name this
  version does not allow.
- **Road monsters.** An ambush on a road (maintenance task 150, issue #174, since Villages 1.6.0) meets one of the
  module's own monsters, not a creature of the forest. Thirty come with the module, two for each level from 1 to 15,
  each with a picture, and they are as strong as the forest's creatures of their level. A level with none that is on
  gets a creature of the forest and then a double of the player, as before. In the Village Editor, under Road monsters,
  staff who edit users change a monster, switch it off, add one of their own (the level, the creature type for its
  picture, the numbers, two lines of text) or delete one; a delete asks first. A monster you delete that came with the
  module stays deleted, also after the module is upgraded or installed again, and the module keeps the list when it is
  uninstalled. A monster you add shows the picture of the creature type you choose until you upload one for it. The
  pictures of the module's monsters are in `assets/villages/monsters/`.
- **Pictures for monsters and villages.** (Maintenance task 153, issue #223, Villages 1.7.0.) In the Village Editor, staff
  who edit users upload a picture for a road monster, which shows in its fight in place of the one that came with the
  module, and a wide banner for a village, which shows on that village's own page in place of the shared scene. The
  rules are those of every picture staff upload (section 6, "Pictures staff upload"). Removing the picture brings back
  the one that was there before. Deleting the monster or the village deletes its picture.
- **Turning it off.** Deactivate it on the Modules page. The roads and the village texts stop, and the next time a
  player opens the village, anyone in another village is moved to the main village. Its tables and what players stored
  are kept, so switching it on again finds them. Uninstalling it moves every player who is in a village of the module to
  the main village and keeps its tables.

### The update check

The game tells its administrators when a newer release is out. It never downloads or installs anything: upgrading
stays the steps above, done by hand.

- **What it asks.** Once a day, daily maintenance (section 7: `cron.php`, or the web address) makes one HTTPS request
  to GitHub's API (`api.github.com`) for this version's latest release: GET
  /repos/Dragonsys/lotgd-resurrection-enhanced/releases/latest. GitHub answers with the newest full
  release; its test builds (pre-releases) are never that answer. No page connects by itself: the pages show what the
  last check stored. Without daily maintenance, no check runs unless an administrator presses **Check for an update
  now** (see "Checking at once", below).
- **What it sends.** That request line, the `Host` header, `User-Agent: Resurrection/` with the game's version after the
  slash (GitHub requires a User-Agent), `Accept: application/vnd.github+json`, `Accept-Encoding: identity` and
  `Connection: close`. Nothing else about your server: not the game's address, its settings, a cookie or a login.
  GitHub sees the request come from your server's network address, as it would for any request.
- **How the answer is checked.** TLS, with the certificate and the host name always verified; there is no setting that
  turns that off, and no plain HTTP. The whole check takes at most 10 seconds (the system's name lookup for the host
  comes before and is not bounded by them, as for SMTP), and an answer of more than 64 KB is refused. The answer must
  name a release whose tag is `vMAJOR.MINOR.PATCH` and whose page is on the project's GitHub releases. Anything else is
  a failed check, never a notice, and nothing else in the answer is kept or shown. TLS needs PHP's `openssl`
  extension, as SMTP does; without it every check fails at the configuration stage.
- **What you see.** Signed in with the Settings flag, or as a megauser, at the top of Staff home and of
  Settings: "LoGD: Enhanced X.Y.Z is available. This server runs A.B.C.", with a link to that release's notes and
  one to this section of the host guide as it reads in that release. Players and other staff never see it. Settings'
  Updates section also says whether the check is on, what it asks, and the last check's time and outcome:
  the latest release, or the stage a failed check stopped at (configuration, connect, TLS, response or version) with
  its reason. A failed check writes one line to the PHP error log (section 12), and the next check is a day later.
- **Checking at once.** Since 1.8.0, Settings' Updates section has the button **Check for an update now**, for a top
  administrator (the Settings flag). It runs the same check as daily maintenance and stores its answer in the same
  place, so "Last check" shows it and the next daily check counts a day from it. Only the wait for the day is skipped.
  It also works with **Check for new releases once a day** set to No, though the answer is then shown and staff get no
  notice while the switch is off. It is a form with the game's one-use token, so a link, a reload or a repeated form
  does nothing. A press is refused for a minute after the last check, whether that was a press or daily maintenance,
  and while daily maintenance is running. Each press is one line in the game log (Settings category). A game whose
  configuration file names an address the check refuses, or whose PHP has no `openssl`, shows the reason in place of the
  button.
- **Versions compare by their numbers.** A `-dev` build or a test build (`-rc.N`) counts as older than the release with
  the same three numbers: a server on `1.1.0-dev` is told about `1.1.0`, not about `1.0.0`.
- **Turning it off.** Settings, Server and mail, **Check for new releases once a day** (`update_check`): Yes,
  the default, or No. With No, the game makes no connection for it by itself, and Staff home and Settings say the
  check is off. On a server that allows no outgoing connections every check fails at the connect stage, so turn it off
  there.
- **A fork's releases.** A fork that publishes its own releases on GitHub names its repository with `UPDATE_CHECK_URL`
  in the configuration file (section 4), in GitHub's form: https://HOST/repos/OWNER/REPO/releases/latest, always
  HTTPS, with no user, query or fragment. A server whose certificate comes from a private CA needs that CA in
  `UPDATE_CHECK_CAFILE`: the absolute path of a CA certificate file (PEM) that PHP can read, then the only CA trusted.
  The notice then links that repository's release pages and host guide. Values that cannot be used make every check
  fail at the configuration stage, before anything connects, and Settings says which rule.

### The compatible module list's download

The Modules page installs the modules on the compatible module list (`docs/MODULE-POLICY.md`, "Compatible modules"):
the modules Dragonsys/lotgd-modules has tested on this game, each with the SHA-256 of every file. Each release bundles
the list as it was then. A host may also let the game fetch the newest list, so that a module tested after the release
can be installed without waiting for the next one. It is off by default.

Dragonsys/lotgd-modules publishes two lists, and which one a game reads depends on its version. compatible-modules.json
is format 1, the one 1.9.x reads, and each entry in it has exactly a version, a commit, the oldest game it works with
and its files. compatible-modules-2.json is format 2, for games from 2.0.0 on: every entry also says where the module
came from (`from`: `enhanced` or `converted`), and an enhanced module's entry gives its zip as well (see "Downloading
enhanced modules" below). Each file has its own signature. The list this release bundles is still the format 1 copy,
which a release refreshes; the list the game downloads is the format 2 one, and the game reads either format.
- **Turning it on.** Settings, Server and mail, **Update the compatible module list from GitHub** (`modlist_update`): No,
  the default, or Yes. With No the game makes no connection for it by itself and uses the bundled list alone.
- **What it asks.** Once a day, daily maintenance (section 7) makes two HTTPS requests to GitHub
  (`raw.githubusercontent.com`): GET /Dragonsys/lotgd-modules/master/compatible-modules-2.json, then the same path with
  `.sig`, the list's signature. It sends what the update check sends (the request line, `Host`, `User-Agent:
  Resurrection/` and the game's version, `Accept`, `Accept-Encoding: identity`, `Connection: close`), nothing else. No
  page ever connects.
- **How the list is checked.** TLS is verified as for the update check. Both requests together take at most 20 seconds,
  and a list of more than 1 MB is refused. The signature (Ed25519) must verify against the public key this game ships,
  over the list's exact bytes with one line in front of them that names the file
  (`Dragonsys/lotgd-modules compatible-modules-2.json`), so the format 1 list's signature, made for its own file name,
  does not verify here. That key never changes when the list does, so a new list needs no new release. Then the
  list must pass every rule the bundled one does, and a list that fails anything is not used.
- **What it changes.** A list that passes can only add tested versions. The game keeps the versions the bundled list
  does not have in the database (the `compatible_list` table) and uses the bundled list with those added. It never
  removes or changes a bundled version, and never runs anything it downloaded. A bundled version that a downloaded
  entry repeats exactly (the same commit, minimum game and files) takes that entry's source and zip and nothing else,
  so an enhanced module's download can be offered before the next release. The list itself fetches no module: you upload
  a module's files yourself, or download an enhanced one (below), and the Modules page installs them only when they match
  a listed version. A failed download keeps what an earlier one kept. Turned off, the game uses the bundled list alone again, and what was kept
  stays stored, unused.
- **What you see.** Settings' Updates section says whether the download is on, where it fetches the list, and the last
  download's time and outcome: how many versions the list adds, or the stage a failed download stopped at
  (configuration, connect, TLS, response, signature or list) with its reason. A failed download writes one line to the
  PHP error log (section 12), and the next one is a day later.
- **Downloading at once.** Since 1.8.0, Settings' Updates section has the button **Download the list now**, for a top
  administrator (the Settings flag). It runs the same download as daily maintenance, with every check above, and
  stores the result in the same place, so "Last download" shows it and the next daily download counts a day from it.
  It also works with the download set to No. The list is then downloaded and verified and its kept versions are
  stored, but the game keeps using the bundled list alone until the setting is Yes, and the page says so. The same rules
  as for **Check for an update now** apply: a one-use form, a refusal for a minute after the last download and while
  daily maintenance runs, one line in the game log, and the reason shown in place of the button when the configuration
  cannot run it.
- **What it needs.** PHP's `openssl` and `sodium` extensions. Without either, every download fails at the configuration
  stage, and the game keeps using the bundled list.
- **A fork's list.** A fork that publishes its own list names it with `COMPATIBLE_LIST_URL` in the configuration file
  (section 4): https://HOST/PATH.json, always HTTPS, with no user, query or fragment. The signature is fetched from the
  same address with `.sig` added. `COMPATIBLE_LIST_PUBLIC_KEY` is its Ed25519 public key in base64, and
  `COMPATIBLE_LIST_CAFILE` a CA file, as for the update check. Values that cannot be used make every download fail at
  the configuration stage, before anything connects. The signature is made over the line naming
  compatible-modules-2.json whatever the address is called, and the list may be format 1 or format 2; only a format 2
  list can offer a download.

### Downloading enhanced modules

Dragonsys/lotgd-modules keeps the modules that were enhanced for this game, as against the ones only converted from the
original, in a folder called enhanced, each with a zip of its own. The format 2 list gives each tested version of one of them its
source (`"from": "enhanced"`) and that zip: its path, always `enhanced/<module>/<module>.zip`, and its SHA-256. With
a setting on, the Modules page can fetch such a module for you, so you do not have to download it and upload its files by
hand. The entry may also carry the module's name, author, category and description (`name`, `author`, `category` and
`description`, after the zip), which the page shows. It is off by default, and nothing else can be fetched: a module the
list calls converted, one with no zip, and anything the list does not name are never offered.

- **Turning it on.** Settings, Server and mail, **Download enhanced modules from GitHub on the Modules page**
  (`module_download`): No, the default, or Yes. With No the page shows nothing new and the game fetches nothing. Upgrade
  step 0028 stores the row as No in a game that is upgraded.
- **What you see.** With it on, the Modules page has a table **Modules you can download**, under the modules that are not
  installed, laid out like the list of installed modules: each module's name in bold with the newest version this game can
use beside it, its short name and its description under that, then its category, its status (**Not downloaded**), its
author and a **Download** button. What the list does not say about a module is left blank, and the name then
reads as the module's short name. All of it is shown as plain text. An installed module whose files
  are a version the list has tested gets an **Update to <version>** button in its row when the list has a newer one. If
  the server cannot do it, the page says why in place of the table: no `zip` extension, a `modules/` folder the web
  server cannot write to, or a download address that cannot be used. Both buttons are for staff who may manage modules,
  are a POST with the page's one-use token, and ask for a confirmation first.
- **What a press does.** One HTTPS request, to the host and folder the list itself comes from, for the zip at the commit
  the list's entry names and never at a branch: with the default address, `/Dragonsys/lotgd-modules/<commit>/enhanced/<module>/<module>.zip`.
  TLS is checked as for the update check, the zip may be 5 MB at most, and the request gets 25 seconds. It is the only
  connection a page ever makes, and only for that press.
- **What is checked.** The zip's SHA-256 must be the list's, or nothing is unpacked. Then the zip is read as the
  untrusted file it is, and refused whole for any of these: more than 200 entries, or more than 16 MB unpacked; a name
  that is not plain (an absolute path, `..`, a backslash, a hidden file); a link, an encrypted entry or the same name
  twice; a file outside `modules/` and `assets/<module>/` (a README under `docs/<module>/` is read and left out); a PHP
  file the list does not name, one it names that the zip lacks, or one whose SHA-256 (line ends read as LF) is not the
  listed one; an asset that is not an image or a text file. It is unpacked into a folder of its own inside `modules/`,
  checked again as it is read, and only then moved into place. An update moves each file it replaces aside first, so a
  failure at any point puts everything back as it was.
- **What it does not do.** It runs nothing from the zip and does not install the module. A downloaded module appears under
  **Modules not installed**, and you install it as any other module; the compatible list admits it because its files are
  a listed version's. An update keeps the module's row, its settings and every player's preferences, and the new
  version's install step runs only when you press **Reinstall**. A download is refused when the module's file is already
  on disk, and an update when the files on disk are not a version the list has tested, so a file you changed yourself is
  never overwritten.
- **What it needs.** PHP's `zip` extension besides `openssl` and `sodium`, and a `modules/` folder the web server can
  write to. A host that keeps its code read-only leaves the setting off, and uploads modules by hand.
- **When it offers anything.** Only a format 2 list names a zip. This release still bundles the format 1 list, so until a
  release copies in the format 2 one, the Modules page has something to offer only while the list's download
  (`modlist_update`, above) is on and has fetched the newer list.

### Before you turn Cities on

The game now bundles its own module for this job, Villages (section 9, "The Villages module"), and I suggest you use
that instead. This section is about the original Cities module (`cities`) and cityprefs, which are not bundled. Since
2026-12-15 (issue #70) they may go on the compatible module list (`docs/MODULE-POLICY.md`, "Cities, cityprefs and the
Villages module"), and you install them from it as any module that is not bundled: you upload the files, and the
Modules page installs them only when they match a listed version. Until Dragonsys/lotgd-modules lists them (that work
is not part of this game), the Modules page does not install them. Never switch Cities and the Villages module on
together: both own the Travel page, the home village and the village texts. Read this first.

- **What changes.** Players travel between villages. Cities adds a daily travel allowance, a travel page, dangers on
  the road and a home city for each player. The game no longer knows it by name, though. Since the Villages module,
  the game's pages and the bundled modules answer the Villages module's address (`runmodule.php?module=villages`)
  and test for that module, never for Cities. With the original Cities module on, the four race modules (Human,
  Dwarf, Elf and Troll) do not make their villages places, and a road event that Cities starts at its own address is
  refused, because the game accepts a road event only at the Villages module's travel address.
- **What a host can rely on.** Little. Earlier in 1.8.0's development the 24 bundled modules were certified with
  Cities installed and active (issue #71, `docs/MAINT107-20261216.md`), and what the game itself does for Cities was
  checked and fixed (issues #72 to #74, `docs/MAINT106-20261216.md`, `docs/MAINT104-20261216.md` and
  `docs/MAINT105-20261216.md`). The Villages module then took over every place in the game and the bundled modules
  that named Cities, and its tests replaced the Cities ones (`docs/MAINT118-20261219.md`), so that certification no
  longer describes the game. What stays, because it names no module: the hook that runs when a character is deleted
  hands a module the account's login and name, which Dwellings (it needs cityprefs) reads (issue #73), and a race
  module beyond the four bundled ones can be added (issue #74).
- **What still needs care.** Cities itself is not bundled: install it only from the compatible module list, as the
  version listed, and read its own settings. It has defects of its own that the game does not hide (for example its
  block of the clan page names a page that does not exist, so the clan page stays offered in every city). Test it on
  a copy of your game first, as the next point says.
- **Back up first.** Take a database backup (section 10) before you install either module, and keep it. cityprefs
  adds a table and Cities stores a home city for each player, so the database changes. Restoring the backup undoes all
  of that, and also everything players did after it was taken. Better: restore the backup into a copy of the game
  (a test site), turn Cities on there, play it through, and only then do it on the live game.
- **Turning it off again.** This is what the code shows; I have not run it with the converted modules, so treat it as
  untested.
  - *Deactivate* (the Modules page): the module's hooks stop running, and its settings and every player's preferences
    stay stored, so activating it later finds them. The next time a player opens the village (`village.php`), anyone
    whose location is no longer a place is moved to the main village. Until that visit a player in another city keeps
    that location, and what the other pages do with it has not been tested. A mount or companion offered only at a
    place that is gone shows in its editor as "Available nowhere", with the place named, and cannot be bought until
    staff choose another place.
  - *Uninstall*: the Modules page asks first and names what it deletes (the module's settings and every player's
    preferences for it). The original Cities module's uninstall step also moves everyone who is not in the inn to the
    main village; cityprefs' uninstall drops its table. Whether the converted versions do the same is untested here.
  - *Dwellings.* Turn Dwellings off before cityprefs, which it needs.

## 10. Backups and restore

Back up the database and the configuration file. The database holds every account, so keep backups private.

**With a shell:**

```sh
mysqldump --single-transaction --default-character-set=utf8mb4 -h HOST -u USER -p DATABASE > resurrection-backup.sql
```

Check that the file ends with a `-- Dump completed` line. To restore: empty the database (drop and create it again),
then `mysql --default-character-set=utf8mb4 -h HOST -u USER -p DATABASE < resurrection-backup.sql`.

**Without a shell:**

- The panel's own backup tool, if it backs up databases (cPanel Backup, Plesk Backup Manager), or
- phpMyAdmin: select the database, Export, method Custom, every table, format SQL, and save the file.

To restore with phpMyAdmin: select the database, select every table and Drop them, then Import the saved file.

**Either way**, keep a copy of the configuration file (`dbconnect.php` or the `LOGD_DBCONNECT` file): without it the
game cannot reach its database. If staff have uploaded pictures, copy the folder `assets/uploads/` as well: the pictures
are files, not database rows, and the database backup does not hold them (section 6, "Pictures staff upload"). Restore a
backup with the version of the game it was taken with: a database from a newer version shows "Game Unavailable" in an
older one.

## 11. Mail

The game sends mail: new in-game mail for players who asked for it, petition notices to the sender address (when
`emailpetitions` is on), warnings before an inactive character expires, and account mail (below). It sends through one
of two transports, which the configuration file chooses (section 4):

- **PHP's `mail()`,** the default, as in every version before. It needs a mail transport on the server (most hosts have
  one; `sendmail_path` in PHP's settings points to it). On many hosts that mail lands in spam or never leaves the server.
- **SMTP:** one mail server you name, such as your mail provider's or your domain's own, over TLS, usually with a
  login. Mail that arrives is what sign-up confirmation and password recovery need, so a public game should use it.

Either way the sender is Settings' **Sender address for game mail** (`gameadminemail`): a real address on the
site's own domain, and with SMTP an address that the SMTP login may send from. Mail from an address that does not
match the site's domain often lands in spam.

Beside the address, every mail names its sender: Settings' **Sender name for game mail** (`mailfromname`, under Server
and mail; since 1.1.0, maintenance task 19). A mail program shows that name in the inbox in place of the bare address:
`From: "Legend of the Green Dragon" <game@example.org>` with the default. Set your game's own name; leave it blank and
mail carries the address alone (`From: game@example.org`), as every version before 1.1.0 sent it. The name takes at
most 64 characters on one line, and a save refuses a line break or any other control character. A name outside plain
ASCII, with accents or in another script, is sent encoded (RFC 2047), and mail programs show it as written. The name
is only shown: with SMTP the envelope sender (`MAIL FROM`) stays the address alone, and SPF, DKIM and DMARC check the
address and its domain, never the name.

Mail is best effort. When a message cannot be handed to the transport, the game goes on:

- An in-game mail is still delivered in the game; the PHP error log gets `Mail notification failed after game mail commit.`
- A petition is still filed; the game log (Records, Game log, petition) says its email notice could not be sent.
- An expiration warning that could not be sent is tried again at the next maintenance; the game log (char expiration)
  counts them.
- With SMTP, each message that was not sent also writes one line to the PHP error log, saying which stage failed
  (section 12).

### SMTP

Add these lines to the configuration file, beside the database settings (section 4: the file `LOGD_DBCONNECT` names,
or `dbconnect.php`). This example sends through a provider's server with STARTTLS on port 587:

```php
$MAIL_TRANSPORT = 'smtp';
$SMTP_HOST = 'smtp.example.org';
$SMTP_PORT = 587;
$SMTP_SECURITY = 'starttls';
$SMTP_USER = 'game@example.org';
$SMTP_PASS = 'the password your mail provider gave you';
```

| Key | Value |
|---|---|
| `MAIL_TRANSPORT` | `smtp` to send through SMTP. `mail`, empty or left out: PHP's `mail()`, as before |
| `SMTP_HOST` | The mail server's host name, or its IP address |
| `SMTP_PORT` | Its port. Empty or left out: 587 for `starttls`, 465 for `tls`, 25 for `none` |
| `SMTP_SECURITY` | `starttls`: the connection starts plain and turns to TLS before anything else is sent (usually port 587). `tls`: TLS from the start (usually port 465). `none`: only to a relay on this machine (below) |
| `SMTP_USER`, `SMTP_PASS` | The login, both set or both left out, at most 255 bytes each. Sent with AUTH PLAIN, or AUTH LOGIN when the server offers only that, and only over TLS |
| `SMTP_CAFILE` | Optional: the absolute path of a CA certificate file (PEM) that PHP can read. When set, it is the only CA trusted. Left out, the system's CAs are trusted |

**Certificates are always checked.** With TLS, the game checks the server's certificate and that it was issued for
`SMTP_HOST`, on every connection; there is no setting that turns this off. A server whose certificate comes from a
private CA needs that CA in `SMTP_CAFILE`. Name the server as its certificate does: a certificate for a host name does
not cover the server's IP address. TLS needs PHP's `openssl` extension, which most builds have; without it every
message fails at the config stage.

**A relay on this machine.** If the server runs its own mail relay (for example Postfix, sending on for you), the game
can hand it mail without TLS:

```php
$MAIL_TRANSPORT = 'smtp';
$SMTP_HOST = '127.0.0.1';
$SMTP_SECURITY = 'none';
```

A connection without TLS goes only to `127.0.0.1`, `::1` or `localhost`, and never with a login. Another host, or a
login, is refused before anything connects, with a line in the error log.

**The password.** `SMTP_PASS` is kept only in the configuration file, which its owner and mode protect (section 4). The
game never shows it in Settings, `setup.php` or any other page, never writes it to a log or to the debug output,
and drops it from the page's variables as soon as the file is read.

**Changing the transport** is an edit to the configuration file: change or remove the lines, and the next page uses
them. There is nothing to change in Settings and nothing to run. Settings that cannot be used (a value the table
above does not allow, a login without its password, a plain connection to another host) do not fall back to `mail()`:
every message fails, each with a line in the PHP error log, until the file is fixed, and the Account mail page says
why.

**Confirm that it works.** On the Account mail page (in the staff navigation, under Game), the **Mail transport** line
says where mail goes and how:
the server, the port, the security and whether a login is used, never the login itself. Press "Send a test mail to my
address" (step 2 below). "The test mail was handed to the mail transport." means the SMTP server accepted it: open it,
and press Confirm on the page its link shows. "The mail transport refused the test mail." means it did not: the PHP
error log's line says which stage failed (section 12). Changing the transport does not turn account mail off, so send
a new test mail after every change to these lines.

**Time limits.** A message waits at most 10 seconds for the server to connect, finish the TLS handshake when it starts
with one, and greet, and at most 30 seconds in all. All the messages one page sends share those 30 seconds, and a
failure to connect, to finish TLS or to log in, or a server that runs out of time, stops the rest of that page's mail,
so a dead server costs a page one wait, not one per message. (The system's name lookup for `SMTP_HOST` is not bounded
by these limits.) A page that sends mail waits for it, so a slow server makes it slow; the sign-up page and the notices
after a password reset send their mail after the page. Web maintenance (`webcron.php`) is a page too: the expiration
warnings it could not send in its 30 seconds are tried again at the next maintenance, while `cron.php` gives each
message its own 30 seconds. The forgot-password page answers before its mail where the server can finish a response
early (PHP-FPM, LiteSpeed). Elsewhere (Apache's mod_php, for one) it sends first and holds every answer to 1.5 seconds,
so a send that takes longer than that makes the answer slower when an account matched: there, use a server that
answers quickly, or a relay on this machine.

### Account mail

Account mail is the mail that carries a link: password recovery, email verification and the confirmation of a new
address. It is off after the install, and it turns on only when the game has proved that its mail arrives. While it is
off, the game works as 1.1.2 did without its recovery and validation mail: players see no recovery link, Preferences
tells them to use Petition for Help to ask an administrator for a new password, and you reset passwords in the user
editor.

To turn it on:

1. In Settings, Server and mail, set **Game address** (`serverurl`) to the game's `https://` address and
   **Sender address for game mail** (`gameadminemail`) to a real address on the site's own domain (not the default
   `postmaster@localhost.com`). Every link in a mail is built from the game address, never from the request, so a
   wrong game address means dead links. The setup checklist at the top of Settings says whether each of the two is
   usable. Add an email address to your own administrator account in Preferences.
2. On the Account mail page (in the staff navigation, under Game), press "Send a test mail to my address". The page
   says whether the mail transport (PHP's `mail()` or the SMTP server) accepted it. Open the mail and press Confirm on
   the page its link shows. If it does not arrive within a few minutes, check the spam folder, then the panel's mail
   log; on a VPS, point PHP's `sendmail_path` at a working relay client, or send through SMTP (above).
3. Press "Turn account mail on". The section lists anything still missing. Changing the game address or the sender
   address later takes account mail out of effect until a new test mail is confirmed for them; turning it off is
   always allowed.

While account mail is on:

- **Password recovery.** The sign-in page links to "Forgot your password?". A recovery link goes only to an address
  the player has verified, works for 30 minutes and once, and every request gets the same answer whatever it matched.
  Staff accounts may recover too, and every other megauser gets a game mail after a staff reset; "Exclude staff
  accounts from recovery" on the Account mail page (`account_mail_staff`) turns that off, and you then reset staff
  passwords in Accounts.
- **Verification.** A player verifies their address from Preferences ("Verify my address"); the link works for 24
  hours. A signed-in player whose address is not verified sees a one-line reminder, which they can dismiss.
- **Address changes.** A player changes their address in Preferences with their current password; the address changes
  only when the link mailed to the new address is confirmed, and a verified old address gets a notice of the request
  and of the change, without the new address or a link. While account mail is off, a change takes effect at once
  (still with the current password) and leaves the address unverified.
- **Notification mail** (new in-game mail and expiration warnings) goes only to verified addresses.
- **Sign-ups confirm their address by mail** (`requirevalidemail`) can be turned on. A new player must then give
  an address and confirm it by mail before they can sign in; after the right password, the sign-in page offers to send
  the link again. Unconfirmed sign-ups are removed by daily maintenance after
  **Delete accounts never signed in to after this many days** (`expiretrashacct`) days, 1 by default; at 0 they stay
  until you delete them, and their names stay taken. In Accounts, clearing an account's email validation lets
  it sign in at once. With it off, a new player is signed in as soon as the account is made (through the same checks
  and limits as the sign-in page, so a player from an address over a sign-in limit gets the account and signs in
  later); the confirmation link of a game that asks for it does not sign anyone in.
- **Limits.** Each account gets at most 3 recovery or verification mails an hour and 6 a day and 3 address change
  requests a day, each address at most 5 mails a day, and each network address at most 10 recovery requests and 30
  link opens an hour. The whole game sends at most **Most account mail sent per hour**
  (`account_mail_hourly`, 100 by default) account mails an hour; the game log (account mail) says when that limit
  was reached.
  The limits count the connecting address only (`REMOTE_ADDR`), so behind a proxy every player shares one. The
  sign-up limit (section 6, 5 an hour from one network address by default) holds whether account mail is on or off.

If mail stops working, the Account mail page shows the mails refused in the last 24 hours, and the game log
(account mail) has a line for each. Turn account mail off: new players can sign up without verification, and players
waiting for a confirmation can sign in.

**Access logs.** A link in account mail carries its one-use token in the address. The game never logs or shows it,
but your web server's access log records the address a player opens, with the token, and keeps it for the link's
life: 30 minutes for a recovery link, 24 hours for a verification, address change or test mail link. Keep access logs
and statistics behind the panel login, as for the setup token.

## 12. Logs

- **The PHP error log**: the file named by `error_log` in PHP's settings (section 1; with PHP-FPM, the pool's
  `php_admin_value[error_log]`). Where `error_log` is not set, PHP-FPM sends each error to the web server: nginx writes
  it into the site's nginx error log, in a line with `FastCGI sent in stderr` and then PHP's message, and Apache with
  PHP-FPM writes it into the site's Apache error log. The sample nginx rules name that log on their `error_log` line,
  `error_log /var/log/nginx/resurrection.error.log;` (`docs/hosting/nginx.conf`); without that line it is nginx's own
  log, often `/var/log/nginx/error.log`. Errors are logged with the file and line, never SQL, passwords or keys. An
  error the game does not catch gets PHP's own line, `PHP Fatal error:  Uncaught <class>: <message> in <file>:<line>`.
  Lines the game writes itself:

  | Line | Means |
  |---|---|
  | `Resurrection: the database configuration file cannot be used (...)` | The configuration page was shown; the reason and the file follow (section 4) |
  | `Resurrection: templates/resurrection.htm was refused; the safe frame is used: ...` | The page template was changed and fails its checks; the game draws its built-in frame. Restore `templates/` from the release |
  | `Resurrection: web install failed (...) at ...` | A `setup.php` install failed partway (section 5.3) |
  | `Resurrection: web upgrade failed (...) at ...` | A `setup.php` upgrade part failed; the page said what was applied |
  | `Resurrection: web maintenance failed at ...` | A web maintenance run failed; the Web maintenance page's status line says failed |
  | `Resurrection: <page> failed: <class> at <file>:<line>` | A page caught a failure and told the player that nothing was changed (a 5xx): report it with the file and line |
  | `Mail notification failed after game mail commit.` | The mail transport refused a new-mail notice (section 11); the game mail itself was delivered |
  | `Resurrection: SMTP mail was not sent: the <stage> stage failed (reply <code>): <reason>.` | An SMTP send failed and nothing was sent (section 11). The stage is `config` (the configuration file's mail lines cannot be used: the reason says which rule), `connect`, `TLS` (the certificate is not trusted, does not name the host, or the handshake failed), `auth` (the login was refused) or `send` (the server refused the sender, the recipient or the message). The code is the server's three-digit reply, or `none`. The line never holds the password, the message or a link |
  | `Resurrection: the update check failed at the <stage> stage: <reason>.` | Daily maintenance's update check failed (section 9, "The update check"); the next one is a day later. The stage is `config` (the configuration file's `UPDATE_CHECK_URL` or `UPDATE_CHECK_CAFILE` cannot be used: the reason says which rule), `connect`, `TLS` (the certificate is not trusted, does not name the host, or the handshake failed or ran out of time), `response` (not HTTP 200, not JSON, more than 64 KB, cut short or out of time) or `version` (the tag is not `vMAJOR.MINOR.PATCH`, the page is elsewhere, or it is a draft or a pre-release). The line holds nothing the server sent but its HTTP status code |
  | `Resurrection: the update check stopped at <file>:<line>.` | Something other than a failed check stopped the update check, such as the database refusing to store its result. Daily maintenance itself had finished and is recorded. Report it with the file and line |
  | `Resurrection: the compatible list's download failed at the <stage> stage: <reason>.` | Daily maintenance's download of the compatible module list failed (section 9, "The compatible module list's download"); the game keeps the list it had, and the next download is a day later. The stage is `config`, `connect`, `TLS`, `response`, `signature` or `list` |
  | `Resurrection: the compatible list's download stopped at <file>:<line>.` | Something other than a failed download stopped the compatible list's download. Daily maintenance itself had finished and is recorded. Report it with the file and line |
  | `Game list: the request to the list failed unexpectedly.` | The request that tells the Game List about your game stopped on an error nobody expected; the save itself is kept, and the Game list page shows the result (section 3) |
  | `Game list: the result of the request could not be stored.` | The request to the list was made, but the database refused to keep its result for the Game list page |
  | `Character expiration failed for one account; it was left unchanged.` | Maintenance could not delete one expired character; it tries again next time |
  | `Runtime error in <file>:<line>` (inside a PHP "Uncaught" line) | A fault in the game or a module: report it with the file and line |

- **A player who keeps meeting the same refusal**: a refusal on the game's own pages says what did not happen and that
  nothing was changed, with one link onward; it never asks the player to repair anything or to contact you. A 5xx writes the `Resurrection: <page> failed` line above. A 409 that comes back on every try means a
  value stored on the account (the preferences, the buff list, the companions, the Dragon Point history, the return
  page or a stored fight) is not one the game accepts: open the player in Accounts (`staff/user.php`, the Accounts
  flag) and use **Repair stored state** (`staff/user.php?op=repair`). It shows only the values that fail, each with one
  fixed repair, and writes a debug log line naming the field and the administrator.
- **`cron.php`'s error output**: the scheduler's mail or log (section 7).
- **In the game**, for administrators: the game log (Records, Game log: `staff/gamelog.php`) for game events such as
  maintenance, settings changes and petitions, with a filter by category, a find in the entries' text and a date range
  that work together; each player's debug log in Accounts; failed sign-ins
  (`invalid_credentials`), sign-ins refused by the limits (`signin_throttled`), the setup page's failed upgrade
  attempts and wrong passwords on the Reset game page (`reset_password_failed`) in the database's `faillog` table.
  Daily maintenance deletes its rows older than 30 days.
- The game does not rotate or trim the server's logs: that is the host's (most panels do it).

## 13. Troubleshooting

**"The game cannot read its configuration" (503).** The configuration file exists but cannot be used. The page says
why (section 4): owner and mode, a folder PHP cannot enter, a damaged file, or a `LOGD_DBCONNECT` that is not an
absolute path. Fix that and reload.

**"The game has not yet been installed".** There is no configuration file where the game looks. A new game: install
it (section 5). A game that ran before: the configuration file is gone, or `LOGD_DBCONNECT` points somewhere else
than before. Put the file back from your backup; never install again over a game you want to keep.

**"Database Connection Error".** The configuration file is read, but the database server or the database cannot be
reached with its values. Check the database server's name, the database, the user and its password in the panel.
The commands say which (below): run `php scripts/upgrade.php --dry-run`, which changes nothing. `setup.php` answers
404 while the configuration file's database cannot be opened.

**"The game is unavailable: its install is not finished yet".** An install through `setup.php` stopped partway.
Open `setup.php` again to continue it, or run `php scripts/install.php --continue` (section 5.3).

**"Game Unavailable: its database is not a completed installation".** An install stopped partway with no record of
its parts (an older version, or the command cut off). Empty the database and install again (section 5.3).

**"Down for Maintenance".** The files are newer than the database. Apply the upgrade (section 9, step 3). Players are
sent back to the game when it is done.

**"Game Unavailable" for another reason.** The page says which:

- A newer version has upgraded this database (a downgrade): put the newer version's files back, or restore the backup
  taken before that upgrade.
- The database's record of upgrade steps is out of order: `php scripts/upgrade.php --dry-run` names the missing step;
  restore the backup taken before the last upgrade.
- The database holds a 1.1.2 game: Legend of the Green Dragon: Enhanced does not upgrade or migrate a 1.1.2 database. Install fresh into an
  empty database.

**"This page needs HTTPS" (`setup.php`, 403).** Open it with `https://`. If HTTPS already ends at a proxy in front of
the site and PHP sees plain HTTP, add the third line `https-terminated-upstream` to the token file (section 5.2; for an
upgrade you do not type the file's value anywhere). For the game itself, make the server tell PHP `HTTPS=on` (the sample
rules do), so the session and form cookies are marked Secure, and never decide it from a header the visitor can send.

**`setup.php` answers an empty page (404).** That is on purpose whenever the game is installed and current, or the
configuration file or database cannot be used. Open the home page to see which.

**The token is refused (an install).** An upgrade asks for no token. The page says why: no file yet, a file PHP
cannot read, lines that are not exactly as shown, older than 60 minutes, more than 5 minutes ahead of the server's
clock, or already used. Create a new file with a new value.

**"Too many failed sign-in attempts on this page" (an upgrade, 429).** Ten wrong logins or passwords were typed on
`setup.php` within 15 minutes. Wait for the window to pass, or apply the upgrade with `php scripts/upgrade.php
--backup-confirmed`, which the limit does not touch.

**"Too many attempts" on sign-in.** A sign-in limit holds (section 6): wait the minutes it
names. If every player gets it at once, the server probably sees one proxy's address for all of them (section 6,
"Behind a proxy or a CDN").

**Every new character is Human and a student of the mystical powers.** Every race module, or every specialty module, is
turned off. Human and the mystical powers are the game's own (they are not modules), so they are always there, and a
player's new day then does what 1.1.2 did: it says no races (or no specialties) were installed, makes the player Human (or a
student of the mystical powers) and goes on with one Continue, so nobody is stuck, but nobody chooses either. A player whose
race module is turned off or uninstalled is told that their race is no longer in this land and asks to choose again at their next
new day. A fresh install turns on the three race modules (Elf, Dwarf and Troll) and both specialty modules; to give players
the choice again, turn at least one race module and one specialty module back on in Modules (`staff/modules.php`; in the
staff navigation, under Game; it opens on every installed module, and each row's Activate turns one on). The extra forest
fights a Human gets and the chance they die in the gold mine are game settings (Game Settings).
The game writes nothing to the error log for this.

**Every page answers 500 right after adding `.htaccess`.** The host does not allow a directive in it. Delete it
(section 3).

**Pages work but look wrong, or buttons do nothing.** A third-party module may print inline script or style; see
`csp_mode` (section 6). The browser's console names what the policy refused.

**The session folder keeps growing.** Nothing cleans the folder named by `session.save_path`. The game leaves a
session file for each signed-in player who goes without signing out and for the other visits
[section 1](#1-what-you-need) lists (`1.0.0` also made one for each request from a client that keeps no cookies), and
some Linux packages turn PHP's own cleanup off and clean only the folders named in `php.ini`, never one set in the
site's PHP-FPM pool. Turn garbage collection on in the pool file, or delete the folder's `sess_*` files older than
`session.gc_maxlifetime` on a schedule, as section 1 shows. With `session.gc_maxlifetime` at or above the game's
`LOGINTIMEOUT`, no file that old holds a player the game would not sign out anyway.

### When the database connection fails

`scripts/install.php` and `scripts/upgrade.php` say why the database could not be opened, in fixed words. `setup.php`
says why only when it opens the database from the values typed into its install form; while an existing configuration
file's database cannot be opened, it answers 404, so use a command (`php scripts/upgrade.php --dry-run`). None of them
ever shows the server name, the user, the password or the database server's own message.

| What it says | What to do |
| --- | --- |
| The database server cannot be reached | Check the server name (host) and port in the configuration. On shared hosting it is often `localhost`; in Docker or on a NAS, the database service's name. Check that the database server is running. |
| The database user name or password is wrong, or that user may not connect from this web server | Check both in the panel. MySQL and MariaDB users are tied to where they connect from: a user made for `localhost` cannot connect from another machine. |
| The database does not exist | Create it first, with the character set `utf8mb4`, or check its name. |
| The database user has no rights on this database, or the database does not exist | Create the database if it is missing, and give the user all rights on it. |
| The database connection failed (error N) | Another error; look the number up in the MySQL or MariaDB documentation. |

## 14. The host checklist

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

What stands between a server and a public game is in two lists. The project's gates are what its code and documents
must meet, each marked met with its evidence: `docs/SECURITY-STATUS.md`, "Public hosting: the project's gates". This
checklist is the other list: what you complete on your own server, because only you can. The project can describe each
item; it cannot do it or check it for you. Work through it before you open the game to the public, and again after you
move the game or change the server.

- [ ] **TLS and the proxy.** The game answers only over HTTPS with a real certificate; plain HTTP moves to HTTPS
  (except certificate renewals); PHP sees `HTTPS` as `on` (section 1). Once HTTPS works, send the
  Strict-Transport-Security header on every HTTPS answer, so a browser that has seen the site never tries plain HTTP
  for it again. The game does not send it, because only the web server knows that the site is HTTPS for good. The
  sample rules carry it, in these lines:

  ```nginx
  add_header Strict-Transport-Security "max-age=31536000" always;
  ```

  ```apache
  <IfModule mod_headers.c>
      Header always set Strict-Transport-Security "max-age=31536000"
  </IfModule>
  ```

  The first goes in the nginx `server` block that listens on 443 (`docs/hosting/nginx.conf`), the second in Apache's
  `<VirtualHost *:443>` (`docs/hosting/apache.conf`); the `.htaccess` sample (`docs/hosting/htaccess`) sends it only
  over HTTPS. nginx drops a server's add_header lines inside any location that has an add_header of its own; the
  sample's locations have none, so if you add one, repeat the line there. `max-age` is in seconds: 31536000 is a year. A browser keeps the rule for that long even if you take the
  header away, so start with a short value, such as 300, and raise it once HTTPS has worked for a while. Add
  `includeSubDomains` only if every site under the domain is HTTPS. Behind a proxy or a CDN that ends TLS, send the
  header from whichever answers the browser, and make the server set the visitor's real address from the proxy's
  header only for requests that come from the proxy (section 6, "Sign-in limits"). To check: section 8, step 3, shows
  the header in the browser's developer tools.
- [ ] **Sessions and cookies.** `session.save_path` is a folder only this site uses, mode 0700, with its cleanup
  (section 1). The game marks its cookies Secure only while PHP sees `HTTPS` as `on`: in the browser's developer tools
  (Application, Cookies) the session cookie, `rzform` and `lgi` show Secure and HttpOnly. The game is the only site on
  its domain: a site that shares the domain could plant a session or form cookie for it.
- [ ] **Internal files.** The paths section 3 refuses are refused by your server (the sample rules, or your panel's
  own), and section 8's steps 1 and 2 pass. The configuration file sits outside the docroot where your host allows it
  (`LOGD_DBCONNECT`, section 4). Only the files section 2's "Upload these" names are on the server.
- [ ] **Isolation and least privilege.** The game runs as its own user, or its own PHP-FPM pool, that no other site
  shares. It can write only where it must: its session folder, its PHP error log, `assets/uploads/` for the pictures staff
  upload (section 6), and while you install, the folder that gets the configuration file (section 5). Other sites on the server cannot read its files, sessions or logs. The database user can reach only the game's database, with
  these privileges:

  | What runs | Privileges on the game's database |
  |---|---|
  | Play, staff pages and daily maintenance | `SELECT`, `INSERT`, `UPDATE`, `DELETE`; daily maintenance's `OPTIMIZE TABLE` needs only `SELECT` and `INSERT` |
  | Install (`setup.php` or `scripts/install.php`) | the above, and `CREATE`, `ALTER`, `INDEX`, `DROP` and `LOCK TABLES`: it makes every table, drops a table of the same name left from a failed install, and installs the bundled modules, which add tables and columns and lock the table of the modules' hooks while they register |
  | Upgrade (`setup.php` or `scripts/upgrade.php`) | the same as install: the upgrade steps add tables, columns and keys |
  | Modules: install, uninstall and reinstall | the same as install: a module adds its own tables or columns when installed and drops them when uninstalled |

  The game uses one configuration file, so one database user, for all four. Give that user these on the game's
  database only (`GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, LOCK TABLES ON game_db.* TO
  ...`, with your names). It needs no privilege on any other database and none of the server-wide ones: not `SUPER`,
  `FILE`, `PROCESS`, `RELOAD`, `GRANT OPTION`, `CREATE USER`, nor routines, triggers, events or views. If you take
  `CREATE`, `ALTER`, `INDEX`, `DROP` and `LOCK TABLES` away after the install, the game plays, but the Modules page
  cannot install, reinstall or uninstall a module, and an upgrade fails until you give them back for it.
- [ ] **Backup with a tested restore.** A backup of the database and the configuration file on a schedule, kept
  private and away from the server, and one restore done into an empty database and played, before you need it
  (section 10).
- [ ] **Monitoring.** Something that tells you when the site is down; a look at the PHP error log (section 12), the
  disk and the session folder's size; and Staff home's health tiles, which say in words when daily maintenance is late
  or has failed, when account mail is held back and when a newer release is out. The project ships no monitoring.
- [ ] **Daily maintenance.** A scheduler runs `cron.php` every 15 minutes, or fetches the web maintenance address
  (section 7), and the status line says it ran.
- [ ] **Abuse control: your part.** The game limits sign-ins, sign-ups, comments and player mail itself (section 6,
  "Sign-in limits" and "Sign-up, comment and mail limits"). Every one of those limits counts the address PHP sees
  (`REMOTE_ADDR`). Behind a proxy or a CDN, make the server set the visitor's real address from the proxy's header,
  only for requests that come from the proxy (section 6 names the nginx and Apache modules), or every visitor shares
  one address's limits. Anything beyond the game's limits, such as a CAPTCHA, limits at the web server or a firewall,
  is yours.
- [ ] **Mail.** For a public game: a transport whose mail arrives (SMTP is best, section 11), a real sender address on
  the site's domain, and account mail turned on, so players can recover their passwords and confirm their addresses.
- [ ] **Logs.** The web server's access logs and the PHP error log are private (behind the panel login or readable
  only by you) and rotated. An access log holds the one-use links from account mail while they work (section 11).
- [ ] **Staff.** Each staff flag granted on purpose, to someone who uses it (section 16); the login banner, the
  Message of the day and the sender address set; someone reads petitions.
- [ ] **What runs.** Only the 22 bundled modules, and any module from the compatible module list that you chose to
  install or, with the download of enhanced modules on, to download (`docs/MODULE-POLICY.md`, "Compatible modules"; for Cities, first read "Before you turn Cities on", section
  9); Content Security Policy at Enforce (`csp_mode`, section 6); the 1.1.2 data cache off.
- [ ] **The license.** The credits stay on every page, the source code address (`sourceurl`) points at the source
  your server runs, and you have read `LICENSE.txt` and `NOTICE` (section 6, "Source code address" and "The credits").

## 15. Personal data the game keeps

What the game stores about the people who play it, where, for how long, and what removes it. It is a list of facts
about the software, for you and for anyone who advises you; it is not legal advice, and what the law asks of you
depends on where you and your players are. The game asks for no age and stores none (a character's age is in game
days) and has no export of a player's data. Its Privacy Policy page (`privacy.php`, linked from every page's footer and
the home page) tells players the same in plain words; edit it on Game, Privacy policy to fit your game and the law that
applies to you (section 6).

| What | Where it is stored | How long it is kept | What removes it |
|---|---|---|---|
| Sign-in name, character name, password (bcrypt hash only), email address and whether it is verified, sign-up date, last time on, the bio, the character's sex (a game choice), who referred the player, contributor points, preferences, and for an Ironman whether its death is holding it and how many days it has spent dead | `accounts` | until the character is deleted or expires: after 45 days without signing in, 10 for a character still at level 1, 1 for an account never signed in to (Settings, Sign-ups and accounts: `expireoldacct`, `expirenewacct`, `expiretrashacct`); an account with the flag "The account never expires" stays | deleting the character; character expiration |
| The last network address the account came from (`lastip`, each request) and its browser ID (`uniqueid`, the `lgi` cookie's value) | `accounts` | as the account | as the account |
| The last page the player saw, as the game drew it | `accounts_output` | as the account | as the account |
| Comments, with author and time | `commentary` | 180 days (`expirecontent`) | daily maintenance; deleting the character deletes its comments |
| Comments staff deleted, kept so staff can see and restore them, with the author's name and sign-in name | `moderatedcomments` | 180 days (`expirecontent`) | daily maintenance; restoring the comment; deleting the character replaces the author with "Deleted character" |
| Player mail, sent and received | `mail` | 14 days (`oldmail`) | daily maintenance; deleting the character deletes what it sent and received |
| Petitions: the text, the name and email typed into the form, the account, the network address, the page the player was on, and the staff's discussion | `petitions`, and `commentary` for the discussion | an open petition until staff close it; a closed one 7 days | daily maintenance (closed for 7 days); deleting the character deletes the petitions it filed |
| The debug log: a player's gold, gems, gear, staff edits to the account and bans entered | `debuglog` | a tenth of `expirecontent`: 18 days by default | daily maintenance; deleting the character deletes its own lines |
| The game log: settings changes, maintenance, the sign-in names of characters that expired | `gamelog` | one month | daily maintenance |
| Failed and throttled sign-ins: the network address (an IPv6 address as its /64) and a hash of the name typed; `setup.php`'s failures and the Reset game page's wrong passwords, each with the address | `faillog` | 30 days | daily maintenance |
| The number of players and of active players, only while the game is listed and an administrator chose to show them (no names, no addresses): counted from `accounts` on each request | not stored | the listing at `/.well-known/game-listing.json` and the list's own copy, which it keeps until the game is taken off | turning the counts or the listing off, then Leave on the list or its next check |
| Account mail events: the account, the network address (IPv6 as its /64) and a hash of the email address | `account_mail_log` | 30 days | daily maintenance; deleting the character deletes its rows older than a day and unlinks the last day's |
| Account mail links: a hash of each link's token, with the address it was sent to | `account_tokens` | 7 days after it is used or expires | daily maintenance; deleting the character |
| Referring sites: the address a visitor came from, its site, the page, and the network address of the last visitor from it | `referers` | until not seen for a month, or for `expirecontent` days when that is shorter | daily maintenance; Rebuild Sites keeps the rows |
| Daily News lines that name players | `news` | `expirecontent` days (180) | daily maintenance; deleting the character deletes its own lines |
| Bans: a network address prefix or a browser ID, the reason, the end date and who entered it | `bans` | until the ban ends; a permanent ban until staff lift it | daily maintenance (ended bans); Lift ban |
| Poll votes | `pollresults` | until the poll or the character is deleted | deleting the character; deleting the poll |
| The modules' data about a player (a module's own preferences), and two records the game keeps in the same table: the summary of the last death and the counts of the Dragon kill run in progress | `module_userprefs` | as the account | deleting the character; daily maintenance deletes a preference an installed module no longer declares; uninstalling a module deletes its preferences |
| Dragon kill chronicle: for each Dragon kill, the character, the kill's number, its real date and game day, and the run's game days, forest fights, deaths, biggest hit and gold; shown on the bio and in the Hall of Fame | `dragon_chronicle` | as the account | deleting the character; character expiration |
| Ironman runs: for each Ironman character that was laid to rest, its name, level, Dragon kills, days lived, the time and whether it fell or its player chose to leave; shown in the Hall of Fame's Ironman section | `ironman_runs` | as the account | deleting the character; a staff game reset |
| Past seasons: for each season a staff game reset ended, its dates, the kind of reset, how many characters it had, the name, Dragon kills and level of the top ten by Dragon kills and by level, and the name of the largest clan; shown in the Hall of Fame under Past seasons | `seasons` | kept: no cleanup deletes it | nothing: the names are stored as text, so deleting a character leaves its name in a past season's record |
| The browser ID cookie (`lgi`), set for every visitor, signed in or not | the visitor's browser, and `accounts` and `bans` | 365 days in the browser | the visitor |
| The session cookie and the form cookie (`rzform`, 2 hours, for a visitor's forms before signing in); `setup.php`'s own session (`rzsetup`) while you install | the visitor's browser; a session file on your server for a signed-in player (section 1) | the session: until sign-out or time-out, and the file until the session folder's cleanup | sign-out; the session folder's cleanup |

The cleanups of comments, deleted comments, the debug log and the game log run only while `expirecontent` is above 0;
at 0 those are kept until someone deletes them. Daily maintenance must run for any of these cleanups (section 7).

**Deleting a player's data.** The game removes a player's data by deleting the character: the player does it in
Preferences while **Players may delete their own character** (`selfdelete`) is on (off after the install), or staff
do it in Accounts (Del, with the Accounts flag). What that deletes, what it keeps without the player and what it keeps
as it is, is section 7, "What deleting a character removes". The rest goes at the times above. There is no tool that
removes a person's data while keeping the character.

**Outside the database.** Your server holds more: the session files, the web server's access logs (with network
addresses, the pages opened and the account mail links), the PHP error log, backups, and the 1.1.2 data cache files
if you turned that cache on. How long these are kept, and who can read them, is yours to set.

## 16. What staff find where

Every staff page is in the staff navigation, under one of four headings, and each opens only for an account whose
flags allow it. You grant flags in Accounts: open the account, then its Staff flags tab, where each flag is named
by what it opens (below, as the tab names them). Only a megauser can grant every flag. Grant each to someone who will
use it: a flag opens everything its line names.

**Staff home** (`staff/superuser.php`) opens for any flag on the tab but three, which give no staff page: "Debug
output at the foot of every page", "A New Day link on the game pages" and "The account never expires". It shows what needs
attention, each part only to staff whose flags open its page: the health tiles (the Settings flag), what waits for staff (petitions, bans ending this week,
today's comments) and the game log's last ten lines. Its This page has **Staff chat**, the staff's own comment section.
**Back to the game** returns to the village. On an ordinary game page, a staff member's navigation also has a
Superuser section with Moderation, Staff home and New Day, each for the flag that opens it, so the way into the
staff pages is on every ordinary game page. It is not on a staff page, in a fight or on a page where the player must
choose how to go on. The staff menu keeps the same hotkey for each entry on every staff page.

| Heading | Page | The flag that opens it (as the Staff flags tab names it) | What it records |
|---|---|---|---|
| Players | Accounts (`staff/user.php`) | Accounts and bans and titles; the ban from moderation; the bounty and drink editors | A debug log line for each change to an account: a new password, the flags, the name and every other field. Deleting an account: a Daily News line and a debug log line |
| Players | Bans (`staff/user.php?op=removeban`) | the same | Entering a ban: a debug log line with the address or ID, the end and the reason. Lifting a ban: nothing |
| Players | Petitions (`staff/viewpetition.php`) | Petitions | The petition's status and the staff's discussion are kept with it; a status change writes no log line |
| Players | Moderation (`staff/moderate.php`) | Moderation and bios and nasty words; delete any comment | Each deleted comment is kept, with who deleted it and when, for 180 days; clan halls need "Moderate the clan halls' comments" as well |
| Players | Contributor points (`staff/donators.php`) | Contributor points | A debug log line for each grant, with its reason |
| Players | Bios (`staff/bios.php`) | Moderation and bios and nasty words; delete any comment | Nothing |
| Players | Message of the day (`motd.php`) | Message of the day | The item itself, with its author and date |
| World | Creatures, Masters, Taunts | Creatures and masters and taunts | A debug log line for each picture uploaded, replaced or removed (creatures and masters); nothing else |
| World | Weapons, Armor | Weapons and armor | Nothing |
| World | Mounts, Companions | Mounts and companions | A debug log line for each mount picture uploaded, replaced or removed; a module's settings for a mount or companion: a game log line |
| World | Titles (`staff/titleedit.php`) | Accounts and bans and titles; the ban from moderation; the bounty and drink editors | Nothing |
| World | Nasty words (`staff/badword.php`) | Moderation and bios and nasty words; delete any comment | Nothing |
| World | Module editors (the bounty, drink and village editors) | Accounts and bans and titles; the ban from moderation; the bounty and drink editors | A debug log line for each change in the Village Editor; nothing for the others |
| Game | Settings (`staff/configuration.php`) and each module's settings | Settings and web maintenance and account mail; game log and stats and referring sites | A game log line for each setting changed, old value to new |
| Game | Modules (`staff/modules.php`) | Modules | Nothing; the page says what each operation did |
| Game | Web maintenance | Settings and web maintenance and account mail; game log and stats and referring sites | A game log line for turning it on or off and for a new address |
| Game | Account mail | the same | A game log line for turning it on or off, for each test mail and its confirmation, and for the staff recovery choice |
| Game | Privacy policy (`staff/configuration.php?op=privacy`) | the same | A game log line for each change and for restoring the default text |
| Game | Game list (`staff/configuration.php?op=gamelist`) | the same | A game log line for turning the listing on or off and for each change to its settings; the page keeps the last request to the list |
| Game | Maintenance mode (`staff/configuration.php?op=maintenance`) | the same | A game log line for closing the game, for opening it and for each change to the message |
| Game | Reset game (`staff/gamereset.php`) | Megauser: may set and clear every flag here and always has Accounts; runs the web upgrade; sees the update notice and fight scripts | A game log line for each reset: who, the kind and what it did with the clans; a record of the ending season (Hall of Fame, Past seasons) |
| Game | Untranslated texts (`staff/untranslated.php`) | Translation tool and untranslated texts (T links while turned on) | Each translation keeps its author |
| Records | Game log (`staff/gamelog.php`), Stats (`staff/stats.php`), Referring sites (`staff/referers.php`) | Settings and web maintenance and account mail; game log and stats and referring sites | Nothing; they show what the game recorded |
| Records | Moderation audit (`staff/moderate.php?op=audit`) | Moderation audit: see and restore deleted comments | Restoring a comment takes it out of the audit |

**Reset game** (Game, `staff/gamereset.php`) is for the megauser flag only and cannot be undone, so take a backup first
(section 10). It starts the game over in one of two ways. A new season keeps every account and starts each character
over at level 1, and the clans stay when Keep clans is ticked. A new game also deletes every account that has no staff
flag, with its mail, comments, petitions and module data, and every clan. Staff accounts start over as characters and
keep their logins and flags. Settings, installed modules, bans, the Privacy Policy and the game log stay in both.
Before it changes anything, the page saves the ending season's record (section 15, Past seasons). It asks for your own
password and the word RESET, and five wrong passwords in 15 minutes refuse the next. The game is down for maintenance
while it runs, and a failure leaves it as it was.

A staff action that cannot be undone asks first, on a page from the server: the first press changes nothing and shows
a question that names what it acts on and says what is lost, with the button that does it and Cancel. It asks the
same with JavaScript off. This covers every Delete (an account's, with the list of what deleting a character removes
and keeps from section 7; a creature, master, weapon, piece of armor, mount, companion, title, taunt, drink, Message
of the day item or news line), Grant New Day, Fix Broken Navs, Allow sign-in without confirmation, Lift ban, Block on
a bio or a clan's description, Close and Clean up in the bounty editor, a new web maintenance address and Turn off,
and, as before, Modules' Deactivate and Uninstall, Rebuild Sites, the title reset and the settings marked Asks first.
What can be set back asks nothing: a petition's Close (set its status again), deleting comments in Moderation, with
or without a ban (restore them from the Moderation audit; lift the ban), entering a ban, Unblock, and turning web
maintenance on. On the moderation pages a clan hall's comments are named by the clan ("Clan hall: " and its name).
The overview leaves the clan halls' and the petitions' comments out, and says so: each clan hall has its own page, and
a petition's comments are on the petition.

A player's own actions that cannot be undone ask the same way: deleting their character in Preferences (while
**Players may delete their own character** is on; the question says what is deleted and kept, as section 7 does) and a
clan leader's or officer's Remove From Clan (the question names the member), and a founder's Step down (the question
gives the new rank and says whether another founder of the clan could make them founder again). No page of the game
asks in the browser.

An account's page in Accounts has ten tabs: Account, Character, Stats, While dead, Gold and gear, Daily and personal,
Clan, Staff flags, Records and stored values, and Companions and fight. Each field is named in plain words, with a line
of help under the name where what it does is not plain, and a yes or no field is a Yes and a No to choose. The values
the game keeps in a stored form (the links the player may follow, dragon points spent, buffs, preferences, contributor
point purchases, companions and the fight in progress) show as lines of text and cannot be changed there; a value that
cannot be read shows as "Unreadable" with its size. Beside the email address, a line says whether the player has
confirmed it. A save stores only the fields you changed, with a debug log line for each; a save with nothing changed
stores and logs nothing.

Two flags reach further than a page. "Megauser: may set and clear every flag here and always has Accounts; runs the
web upgrade; sees the update notice and fight scripts" is for the server's owner. "Creatures' fight scripts (the A.I.
field in the creature editor)" lets its holder write the scripts creatures run in fights. "Developer tools in play:
force an event; abort a fight; god mode and restart in the dragon fight" and "A New Day link on the game
pages" change play for that account, so a game open to the public gives them to nobody who plays.

The debug log keeps 18 days and the game log a month by default (section 15), so the record of what staff did is
short: keep your own notes of what matters. A staff member reads the debug log from an account's page in Accounts and
the game log in Records.

## Where these facts come from

This guide follows the code of the version it ships with: a task that changes what it describes updates it in the
same commit, and each change is in the changelog (`docs/CHANGELOG.md`) and in `docs/CHANGES-FROM-1.1.2.md`. The
records each part was first written from, the evidence docs of Resurrection's tasks, are in Resurrection's repository at
the tag `v1.1.0` (https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/tree/v1.1.0/docs); this
version's own tasks are recorded in `docs/README.md`. Local play and development are in
`docs/MODERN-INSTALLATION.md`.
