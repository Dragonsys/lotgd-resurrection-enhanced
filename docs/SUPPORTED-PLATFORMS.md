# Supported platforms

The PHP and database versions Legend of the Green Dragon: Enhanced supports, and what the project tests on them. To run the game on a web
server, follow the host guide, [`HOST-GUIDE.md`](HOST-GUIDE.md); to play on your own computer, see
[`MODERN-INSTALLATION.md`](MODERN-INSTALLATION.md).

## PHP

PHP 8.4, 8.5 or 8.6, nothing older or newer: `composer.json` allows only these three (`~8.4.0 || ~8.5.0 || ~8.6.0`).
The web setup page's check (`setup.php`) fails a PHP older than 8.4 and warns on one newer than 8.6 ("untested;
Legend of the Green Dragon: Enhanced supports PHP 8.4, 8.5 and 8.6"); after the warning, setup may continue.

| Version | Tested with | PHP's active support | PHP's security support |
|---|---|---|---|
| 8.6 | MariaDB 11.4 | Through 2028-12-31 | Through 2030-12-31 |
| 8.5 | MySQL 8.4 | Through 2027-12-31 | Through 2029-12-31 |
| 8.4 | MariaDB 10.11 (CI); MariaDB 11.4 (local play, not CI) | Through 2026-12-31 | Through 2028-12-31 |

The dates are from PHP's [supported versions](https://www.php.net/supported-versions.php) page (checked 2026-12-26, against endoflife.date).
PHP 8.6 is supported since maintenance task 56 (issue #57).

The game needs the extensions `composer.json` lists: `ctype`, `filter`, `json`, `mbstring`, `pdo`, `pdo_mysql` and
`session`. A PHP built without sessions cannot run it. Five more are optional (`composer.json`, "suggest"):
`openssl`, for HTTPS (SMTP with TLS, the update check, the compatible module list's download and the download of enhanced
modules); `sodium`, which checks that list's signature; `zip`, which unpacks a module's zip when the Modules page downloads
one (off by default); `curl`, which the Game List uses to tell the list about the game (PHP's own http streams
do the same without it); and `gd`, built with PNG and WebP support, which lets staff upload pictures for creatures,
masters, mounts, road monsters and villages (without it the game plays as before and the upload forms say why they
are missing). It loads no Composer package when it runs, so a hosted copy has no `vendor/` folder,
and it does not depend on PHP's output buffering.

Development also needs Composer 2, the `dom`, `xml`, `xmlwriter` and `tokenizer` extensions, Python 3 and Git. The
development tools are locked in `composer.lock`: PHPUnit 12.5.35 and PHPStan 2.2.14.

## Databases

MariaDB 10.11 or 11.4, or MySQL 8.4. All three are long-term support series: MariaDB 11.4 is maintained through May
2029 and MariaDB 10.11 through February 2028 under the
[MariaDB maintenance policy](https://mariadb.org/about/#maintenance-policy) (both dates checked on endoflife.date,
2026-12-26), and MySQL 8.4 is an LTS series under the [MySQL release model](https://dev.mysql.com/doc/refman/8.4/en/mysql-releases.html).
MariaDB 10.11 is the version Debian 12 and Ubuntu 24.04 ship; Legend of the Green Dragon: Enhanced added it to its tested pairs on
2026-12-01.

`setup.php` shows the database server's version once it can connect: MariaDB 10.11 or 11.4, or MySQL 8.4 is "ok"; any
other server or version is a warning, not a failure, and setup may continue.

What the game expects of the database:

- An empty database, created with the `utf8mb4` character set, and a user allowed only on that database (never root).
  A fresh install creates 51 tables, InnoDB, `utf8mb4_unicode_ci`: 44 core tables and the 7 that the bundled Dag,
  Drinks and Villages modules make (50 until maintenance task 151 added the Ironman runs table, 49 until maintenance task 150 added the Villages module's `villages_monsters`, 45
  until maintenance task 118 added the Villages module's four, 44 until
  maintenance task 117 added `seasons`, 43 until maintenance task 97 added `dragon_chronicle`, 42 until maintenance
  task 67 added `game_texts`, 41 until maintenance task 57 added `compatible_list`).
- Its connection uses PDO with `utf8mb4`, native prepared statements, every value bound, and multi-statement execution
  off.
- It adds `STRICT_TRANS_TABLES`, `NO_ZERO_DATE`, `NO_ZERO_IN_DATE`, `ERROR_FOR_DIVISION_BY_ZERO` and
  `NO_ENGINE_SUBSTITUTION` to the server's SQL mode for its own connection, and keeps the server's other modes. Do not
  weaken the server's SQL mode for it.

## What is tested

CI (`.github/workflows/modern-core.yml`) tests three pairs on every pull request and on every merge into `dev` and
`main`, the same suite on each:

- PHP 8.5 with MySQL 8.4
- PHP 8.4 with MariaDB 10.11
- PHP 8.6 with MariaDB 11.4

That suite: Composer's checks (`validate --strict`, `audit`), PHP lint, both PHPStan gates, the release upgrade check
(the latest release installed, upgraded to the commit under test and compared with a fresh install), the PHPUnit suite,
and the HTTP tests in five shards, which play the game through PHP's built-in web server, with no test skipped.

Together they test every supported PHP version and every supported database. Resurrection's CI tested PHP 8.4 with
MariaDB 11.4, PHP 8.5 with MySQL 8.4 and PHP 8.4 with MariaDB 10.11 up to its `1.1.0` release. This version has run the
same workflows on GitHub since 2026-12-09, with PHP 8.6 added by maintenance task 56 (issue #57).

Maintenance task 72 (issue #88) dropped the leg of PHP 8.4 with MariaDB 11.4. PHP 8.4 is tested with MariaDB 10.11 and
MariaDB 11.4 with PHP 8.6, the two meet only through PDO, and local play runs that pair, so it stays supported. Each
change also runs the full suite locally before it is merged and is tried on the test game, and the change's record
names the exact versions. The supported pairs are the ones in the table above. Other pairings of the same versions may
work, but they are not supported.

## Not supported

- Any other PHP version or database server.
- A 1.1.2 database. Installs are fresh only: Legend of the Green Dragon: Enhanced never migrates or upgrades a 1.1.2 database.
- Weakened SQL modes, a shared database or a database user with rights beyond the game's database.
