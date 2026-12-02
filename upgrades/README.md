# Upgrade steps

Each file here is one numbered database upgrade step. `php scripts/upgrade.php` applies the steps a database does not have yet, in number order, and records each in the database's `upgrade_steps` table once it has fully succeeded. A fresh install records every step in this directory as applied, because its schema already has them. The design and its reasons are in `docs/PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md`. A host upgrades by the host guide, `docs/HOST-GUIDE.md`, section 9 ("Upgrade"); `docs/MODERN-INSTALLATION.md`, "Upgrading", covers local play and the command in more depth.

The steps:

- `0001-account-mail.php` (Phase 6 task 13a, before the first release): account mail's two tables, `account_tokens` and `account_mail_log`, and the `accounts.emailverified` column (`docs/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md`, section 7). Each change is checked before it is made, no row is changed, and its definitions are written out in the step, never read from shared code.
- `0002-signin-limits.php` (Phase 6 task 18, before `1.0.0-rc.2`): the three sign-in limit settings (`signin_fail_pair` 5, `signin_fail_address` 20, `signin_fail_account` 50), which the fresh install stores. Each row is added only when it is missing, so a value an administrator already set is kept, and a rerun changes nothing. It is the first step a released game runs (`v1.0.0-rc.1` already has 0001).
- `0003-utf8-seed-text.php` (Phase 6 task 20, before `1.0.0-rc.2`): the UTF-8 text 1.1.2 meant in three seed values that rc.1's install wrote with U+FFFD in place of a lost letter: master 5's name ("Unélith"), `serverlanguages` ("Français", "Español") and the nasty word list ("kyrpä*"). Each value is replaced only where it still equals rc.1's bytes exactly (compared as binary), so an administrator's edit is kept, and a rerun changes nothing.
- `0004-anonymous-form-secret.php` (maintenance task 2, after `1.0.0`): the install's secret for the signed form tokens of visitors who are not signed in, the setting `anon_form_secret`: 32 random bytes as 64 lower-case hex characters, which the fresh install makes too. A well-formed value is kept, so a rerun changes nothing; a missing or malformed one is replaced by a new random value. No other row changes, and the step never prints or logs the value. The value differs on every install, so the release upgrade check requires it, well-formed, on both sides and does not compare the two (`docs/MAINT2-20261130.md`). It is the first step `1.0.0` runs.
- `0005-abuse-limits.php` (maintenance task 4, toward `1.1.0`): the five settings of the game's own limits on sign-ups, comments and player mail (`signup_hourly` 5, `comment_post_limit` 6, `comment_post_window` 60, `mail_send_limit` 10, `mail_send_window` 600; `lib/abuse_limits.php`), which the fresh install stores, and the mail table's index on its sender and time, `originator` (`originator`, `sent`), which the fresh install makes. Each row is added only when it is missing, so a value an administrator already set is kept; the index is added when missing, or put right when an index of that name holds other columns. A rerun changes nothing, and no other row or table changes (`docs/MAINT4-20261130.md`).
- `0006-plain-login-banner.php` (maintenance task 5, toward `1.1.0`): the login banner (`loginbanner`), the line under the sign-in form. 1.1.2's default, which every install up to `1.0.0` stored, called the site a BETA under active development; the fresh install now stores a plain welcome. The step stores the welcome only where the banner is still exactly 1.1.2's default (compared as binary, so a banner that differs only by case or a trailing space is kept) or has no row; any other banner, an administrator's own, is kept. A rerun changes nothing, and no other row or table changes (`docs/MAINT5-20261201.md`).
- `0007-update-check.php` (maintenance task 7, toward `1.1.0`): the update check's setting, `update_check`, on (`1`), which the fresh install stores (Jim's decision of 2026-12-01: on by default; a host turns it off in Game Settings). The row is added only when it is missing, so a value already stored, on, off or anything else, is kept, and a rerun changes nothing. The check's record, `update_check_last`, is written only by a check, never by an install or a step, so a fresh install and an upgraded one hold the same rows. No other row or table changes (`docs/MAINT7-20261201.md`).
- `0008-game-settings-cleanup.php` (maintenance task 11, toward `1.1.0`): the settings rows Game Settings' overhaul changed in the fresh install. Eight rows 1.1.2's installer wrote that nothing in the game or its bundled modules reads (`show_notices`, `notify_on_warn`, `notify_on_error`, `notify_address`, `notify_every`, `newdaycron`, `dictionary`, `defaultsuperuser`) are deleted where stored. `charset` is stored as `UTF-8`, the only value the game uses (compared as binary; a missing row is added). `serverlanguages` becomes `en,English`, as the fresh install now stores it, only where it still equals the old default list exactly (compared as binary) and the default language is English or not stored; any other list, an administrator's own, is kept. A rerun changes nothing, and no other row or table changes (`docs/MAINT11-20261202.md`).

## Writing a step

- Name it `NNNN-what-it-does.php`: the next free four-digit number, then lower-case words joined by hyphens (at most 64 characters without `.php`). The name is the step's ID and is never changed or reused once the step is on `main`.
- The file only returns its definition. Including it, or requesting it over HTTP, changes nothing:

  ```php
  <?php
  return [
      'description' => 'Add the accounts.example column',
      'apply' => static function (): void {
          $columns = array_column(db_query('SHOW COLUMNS FROM ' . db_identifier(db_prefix('accounts'))), 'Field');
          if (!in_array('example', $columns, true)) {
              db_query('ALTER TABLE ' . db_identifier(db_prefix('accounts')) . " ADD COLUMN example int NOT NULL DEFAULT '0'");
          }
      },
  ];
  ```

- **Check before change.** MySQL and MariaDB commit every table change (`CREATE`, `ALTER`, `DROP`, `RENAME`) the moment it runs, so a step that stops partway cannot be rolled back. The next upgrade runs the step again from the start, so each change must first check whether it is already there, as above. A step that only changes rows may use a transaction of its own.
- Change the fresh install in the same commit, so that a fresh install and an upgraded database end up the same (`lib/installer/fresh_install.php`, its seed data, or a bundled module). The equivalence test in `tests/unit/UpgradeTest.php` and the release upgrade check (`scripts/release-upgrade-check.py`) hold the two to that.
- A step throws to fail. It is then not recorded, nothing after it runs, and the command reports the last good step.
- Never edit a step that is on `main`; add a new one. A database that already ran a step will not run it again.
- A bundled module's own changes belong in its install function, as in 1.1.2: raising the version in the module's `getmoduleinfo()` makes the upgrade command run its install function again through the module lifecycle (`lib/upgrade.php`). Raise the same module's entry in `resurrection_bundled_module_versions()` (`lib/installer/bundled_modules.php`) in that commit; `tests/unit/UpgradeTest.php` fails if the two differ.
