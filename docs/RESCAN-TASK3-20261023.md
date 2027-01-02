# Final rescan task 3: repair path, SQL sweep, referer tracking, 2026-10-23

Candidate pending CI. Starts at `107ce87`. Closes, once CI accepts, the last three lines of the `ROADMAP.md` Final
rescan list: referer tracking (`common.php`), request values reaching SQL unbound (the full sweep), and the admin repair
path for players locked out by stored state. Each line was checked against the source at `107ce87` before the change.

The same commit records rescan task 2 accepted through `107ce87` (`RESCAN-TASK2-20261022.md`, "Acceptance").

## A. Referer tracking (`common.php`)

1.1.2 counted every visit that arrived from an off-site `http://` page: one row per referring URL in `referers`, with
the URL (`uri`, text), the referring host (`site`, varchar(50)), this host and the request path (`dest`,
varchar(255)) and the visitor's address (`ip`, varchar(40)). The visitor chooses the `Referer` header and the path. At
`107ce87` the three statements were already bound, but nothing fitted the values to their columns: under strict SQL a
host over 50 characters or a path over 255 failed the statement, and with it the page the visitor asked for (500).

**Decision: keep the tracking, bind it, and cut each value to its column in characters, as 1.1.2's non-strict MySQL
stored it.** Reasons:

- 1.1.2 ran on non-strict MySQL, which stored a longer value cut to the column (with a warning). Cutting reproduces what
  1.1.2 kept, so the referer list (`referers.php`) shows the same sites it showed then. Skipping the row instead would
  lose visits 1.1.2 counted.
- The columns count characters (utf8mb4), so the cut is in characters (`mb_substr`); the URL is cut to the text
  column's 65,535 bytes on a character boundary (`mb_strcut`). The cut URL is also the one looked up, so a long URL still
  counts on one row.
- A value that is not valid UTF-8 cannot be stored faithfully in a utf8mb4 column (strict SQL refuses it), so that visit
  is **not tracked**: there is no 1.1.2 value to reproduce.
- Any failure while tracking (the database refusing a value, a lost connection) is swallowed: tracking is bookkeeping,
  and the page goes on. Each statement stands alone, as in 1.1.2, so nothing is half written.
- 1.1.2's own rules are kept as written: its own-site test (including its `dirname()` of the request URI), only
  `http://` referers, and the host comparison with `:80` removed. A missing `Referer` or `Host` header reads as empty.

The code is `lib/referer_tracking.php` (`resurrection_referer_row()` builds the fitted row, `resurrection_track_referer()`
writes it); `common.php` calls it where the old block was.

**Also restored: 1.1.2's monthly cleanup.** On one new row in a hundred (`e_rand(1,100)==2`), 1.1.2 deleted up to 300
referers last seen over a month ago and wrote a game log line ("Deleted N records from referers older than ..."). That
cleanup was dropped without a record in `899cf0b`; it is back, bound, before the insert, as in 1.1.2. The expiry on view
in `referers.php` (`expirecontent`) stays as task 2 recorded it. `RESCAN-TASK2-20261022.md` said `referers.php` was "the
only place" expired referers are removed; that was wrong at the time (the 1.1.2 cleanup should have been there), and a
correction is appended to that document.

Tests: `test_referer_tracking_fits_its_columns_http` (a 78-character host, a 60-character multibyte host, a host and path
with quotes and a backslash, a 312-character path: each page 200, the stored row cut as above, a second visit counts on
the same row; a `Referer` that is not UTF-8 is not tracked; the database refusing the row leaves the page 200 and nothing
written) and, in `tests/unit/RescanTask3Test.php`, the row builder for each 1.1.2 rule, the character-boundary cut of a
long URL, the bound write against the database, and the cleanup on a seeded draw of 2.

## B. Request values reaching SQL unbound: the full sweep

### Method

`tests/unit/SqlInterpolationScanner.php` reads every tracked PHP file (`git ls-files '*.php'`) except `tests/`, `scripts/`
and `lab/` (tooling), with PHP's tokenizer. The historical tag is not in the working tree. A string piece is SQL when it
starts with a statement keyword (any case), contains an upper-case clause keyword (`WHERE`, `SET`, `LIMIT`, `VALUES`,
...), or ends in a column comparison (`acctid=`, `name='`) right before a value; text that is HTML or a link (`<tag`,
`href=`, `.php`, `?`, `&`) is not SQL. For each SQL piece the scanner takes the whole expression around it (the
concatenation, or the double-quoted string with its interpolations) and reports every part that is not a literal. A
`db_query()` whose first argument is built only from values reports them too. Bound parameters never appear: they are not
part of the SQL text.

Three kinds of value need no review (the rule in `SqlInterpolationScanner::BY_RULE`): `db_prefix()` of a literal table
name, a named constant, and a number. Every other value is listed below with its class:

- **server**: a value no request chooses: an integer column of the database or the session's own account row, a typed
  integer game setting, the clock, `e_rand()`, a fixed fragment chosen by code, a placeholder list, `db_prefix()` or
  `db_identifier()` of a name from a fixed list, a module or hook name from bundled module code, an installer-time value.
  Each entry says where its value comes from; none was assumed.
- **unreachable**: code no request reaches. The historical web installer's stages (`installer.php` answers 403 before
  any include) and 1.1.2's old `lib/mail.php` (nothing includes it). A direct request to any of these files gets 404:
  `lib/mail.php` had the guard; this commit adds the same guard to `installer_stage_0.php`, `installer_stage_9.php`,
  `installer_stage_10.php` and `installer_functions.php` (`test_unbound_sql_files_are_not_endpoints_http`). The CLI
  installer (`scripts/install.php`, `cron.php`) uses `lib/installer/fresh_install.php`, not these files.
- **not SQL**: a match that is not a query (the `Content-Type` header's `charset=`).

There is no "request" class: every request value found is bound in this commit.

### Counts

| | Values (file, value) | Sites |
|---|---|---|
| At `107ce87` | 249 | 743 (and 1,566 by rule; 2,309 in all) |
| Bound in this commit | 49 | 84 |
| Added (new code and placeholder lists) | 5 | 8 |
| One `$limit` site in `lib/commentary.php` gone (two identical branches merged) | 0 | -1 |
| Now: server | 188 | 630 |
| Now: unreachable | 16 | 35 |
| Now: not SQL | 1 | 1 |
| Now: request | 0 | 0 |
| Now, in all | 205 | 666 (and 1,565 by rule; 2,231 in all) |

`tests/unit/SqlSweepTest.php` scans the tree and compares every value it finds, with its number of sites, against the
table at the end of this document: a new interpolated value, another site of a listed one, or a listed value that is gone
fails the test, so the list cannot drift. Each listed value must carry a class and a reason. A third test runs the
scanner over a small page and checks it finds an interpolated request value and a session value and ignores a bound one.
Run against the code at `107ce87` (with this document), the comparison fails on the 49 values bound here.

### What was bound, by route

Request values (each a 500 before, from a player request):

| Value | Route | 1.1.2 | Now | Test |
|---|---|---|---|---|
| `comscroll` (`lib/commentary.php`) | `village.php` and every page that shows commentary | the page number times the page size pasted into `LIMIT`; past PHP's integer range it became a float in the SQL and the page failed | `LIMIT ?,?`; the offset stops at PHP's largest integer; past the end is an empty page | `test_rescan_task3_bound_request_values_http` |
| `newcount` (`motd.php`) | `motd.php` | pasted into `LIMIT`; a negative value, or one whose sum with the item count passed PHP's integer range, failed the page | `LIMIT ?,?`, never below 0, the sum capped; the 1.1.2 offset and row count kept | same |

Stored text that people wrote (bound; before, a quote failed the query or was escaped by hand):

| Value | Route | 1.1.2 | Now | Test |
|---|---|---|---|---|
| the translated "Unknown" (`hof.php`) | `hof.php` (dragon kills, the default) and `hof.php?op=days` | translator text pasted between quotes: a translation with a quote failed both pages | bound, cast to text so the server keeps it a string beside the integer column | same |
| the location (`lib/pvplist.php`) | `pvp.php` and the inn's bartender (`lib/inn/inn_bartender.php`), the PvP target list | `addslashes()` of the player's stored location (a village name an admin chose) | bound, with the list's integers | the PvP list in `test_pvp_eligibility_and_entry_rollback` |
| the game log message and category (`lib/gamelog.php`) | every route that logs (logins, maintenance, the admin tools) | `addslashes()`; messages can carry a typed login | bound | `RescanTask3Test::testGamelogStoresItsTextAsGiven` |
| the dwarf village name (`modules/racedwarf.php`) | the module's install (its Grizzly Bear companion), from the module manager | an admin's setting pasted between quotes: a quote failed the insert | bound | - |

Server values bound anyway (taken off the list rather than reviewed): the module API in `lib/modules.php` (module, hook,
setting and object names from bundled module code, `(float)` values, account IDs; 1.1.2 pasted some names without
escaping, so a quote in one failed the query: `RescanTask3Test::testModulePreferenceApiBindsNamesAndValues`), the title
lookups in `lib/titles.php` (the kill count and a module's `ref`: `testTitlesBindTheReference`), the newest-player
lookups in the village (`lib/village_texts.php`, bound in maintenance task 106) and the four race modules
(`newestplayer`, an account ID `create.php` writes), and `battle_spawn()` in
`lib/extended-battle.php` (no caller).

The admin pages bound in earlier tasks (`bio.php`, `mounts.php?op=xml`, the task 2 tools) were checked again by the
scanner: none of their request values remains in SQL text.

## C. Admin repair path (`user.php?op=repair`)

The new schemas refuse stored state 1.1.2 accepted, and a refused value can stop a player on every page (409, nothing
written) until an operator repairs it. Fix Navs repairs navigation only. The user editor now has **Repair stored state**
(Operations, on the edit page), for SU_EDIT_USERS, as every user editor op (`check_su_access()` at the top of `user.php`).

### What it shows

For the selected account it judges six stored values, each by the check the game already applies, and shows only those
that fail, with the reason the check gave and the stored text (escaped). A value that passes is not listed. Nothing else
of the account is shown or editable: this is not a raw editor. The code is `lib/stored_state_repair.php`.

| Value | The check (unchanged, reused) | Where the game applies it |
|---|---|---|
| `prefs` | `PreferenceState::read()` | every page (`lib/forcednavigation.php`), login |
| `bufflist` | the potion entry by `TransmutationState::read()`, then `BuffState::read()` | every page, login |
| `companions` | `CompanionState::read()` | every page |
| `restorepage` | `NavigationState::restorePage()` (a 1.1.2 page with a quote fails) | every page, login |
| `dragonpoints` | `DragonPointState::history()` | every page, login |
| `badguy` | the schema of the route that continues the fight (below) | that route |

A stored fight is judged by the route that continues it, chosen from the fight itself: `options.type` names it
(`forest`: `ForestCombatState::read()`; `dragon`: `DragonCombatState::read()`; `pvp`: `PvpState::read()` for this account;
`graveyard`: the Graveyard route's check, `GraveyardCombatState::read()` with the player's state and the creature it names;
`train`: the Training route's check, the master for the player's level, the challenge made and the experience to train,
then `TrainingCombatState::read()`, with its 1.1.2 upgrade). A creature stored without the envelope is 1.1.2's Dragon
shape, which only the Dragon reads; a pending Dragon victory is checked by `DragonCombatState::victory()`. A fight no
route reads fails. The Graveyard and Training checks were already in `lib/graveyard_combat.php` and
`lib/training_combat.php`; they are moved into named functions (`resurrection_graveyard_torment()`,
`resurrection_training_fight()`, and `resurrection_training_masters()` now takes the account), called by the routes as
before and by the repair page. No rule is added.

While the Dragon Point history fails, Training (which sizes its master from the spent points) is judged against the
history the Dragon Point repair would write, which is what Training sees once that repair is made.

### The repairs

Each failing value has one fixed repair, offered as its own form:

| Value | Repair |
|---|---|
| `prefs` | the defaults: an empty preference map, as a new account has |
| `bufflist` | empty |
| `companions` | empty |
| `restorepage` | `village.php` |
| `badguy` | cleared (`''`, no fight) |
| `dragonpoints` | rebuilt so every spent point stays spent (decision below) |

Each repair is a POST with CSRF (403) and a one-use intent bound to the account, the field and the failing value as
shown (409 when the value changed, when the form is repeated, or for another field). Fields other than the tokens are
400; an unknown field is 400; a missing account is 404. It runs in one transaction that locks the administrator's and
the account's rows, reads the account again under the lock, refuses a value that changed (409) or that now passes its
check (409: a passing value is never "repaired", for example a Training fight whose player has since challenged the
master), writes the one column with the bound repair value, and adds a debug log line on the account naming the
administrator and the field ("Administrator <login> repaired the stored <field>: <repair>"). Any later failure rolls the
write and the log line back (500, "Nothing was changed"). No other column of the account changes. An administrator
repairing their own stored fight gets the same value in the session, so the page's own save agrees.

### Dragon Point decision

The history is the ledger of spent points: `unspent = dragonkills - count(history)`, and the New Day makes a player spend
every unspent point before anything else (`lib/dragon_points.php`, `resurrection_dragon_point_boundary()`, line 117). An
empty history, 1.1.2's reset of a history it could not read, would hand every point back, and the player would buy them
all again on top of the attack, defense and hit points the earlier purchases already gave. So the repair keeps the
count of spent points:

- A stored value that still reads as a list (for example one with an entry in the wrong case) keeps its length and every
  valid entry; each other entry becomes `hp`.
- Anything else becomes one spend per dragon kill, all `hp`. Because the New Day forces every point to be spent, a player
  past their first New Day after a kill has spent exactly one point per kill.

So **no point is handed back**: after the repair the player has the same number of points to spend as before the
history broke (none, for a player past a New Day).

Why `hp` for a spend whose kind is lost: it is the only kind whose whole effect already lives in an account column. At
a dragon kill the game sets maximum hit points to `10 + dkpoints + extra`, where `extra = maxhitpoints - dkpoints -
level*10` (`lib/dragon_outcomes.php`, lines 91 to 98 and 191), so the `hp` entries cancel out and the hit points above the
level's base carry over whole. An `hp` entry adds no forest fight (`ff` entries do, each New Day: `lib/newday_daily_outcomes.php` line 71,
`lib/ramius_outcomes.php` line 71), adds nothing to attack or defense at a kill (`at` and `de` entries do,
`lib/dragon_outcomes.php` line 211), and adds nothing to the Dragon's or a master's strength (both count `at` and `de`
entries). So `hp` grants nothing the account does not already hold. The cost falls on the player and is recorded: a lost
spend that was attack or defense does not come back at the next dragon kill, and one that was a forest fight stops adding
its daily forest fight. The administrator can see the history before the repair on the repair page and in the user
editor, and can restore attack and defense in the user editor.

Not chosen: the display-only `unknown` type the Dragon Point page shows for spends it does not recognize. Training refuses
any history entry other than `hp`, `at`, `de` and `ff` (`TrainingCombatState::budget()`, line 17), so an `unknown` entry
would lock the player out of Training, which is what the repair is for.

A history whose repair would not fit its column (over 4,164 spends) is shown without a repair form.

### Tests

`test_user_editor_stored_state_repair_http`:

- Role matrix: anonymous is sent to login, a player and a superuser with every flag except Edit Users and megauser get
  403 on the page and on a repair; Edit Users and megauser see the page. A missing account is 404. The edit page links
  the repair page.
- With every value valid the page offers nothing.
- For each failing value (preferences with a bad flag, a buff list entry that is not a buff, a companion list entry that
  is not a companion, a 1.1.2 `restorepage` with a quote, a Forest fight without enemies, a fight of a type no route
  continues, an unreadable fight, a truncated Dragon Point history at two kills, and a readable history with an invalid
  entry at three): the logged-in player is refused (409) on the page that checks it; the repair page offers that value
  only; a bad CSRF token (403), a missing intent (409), an extra field (400), the form posted for another field (409) and
  an unknown field (400) change nothing; the repair writes the fixed value, changes no other column and adds one log
  line naming the administrator and the field; repeating it is 409; the value is no longer offered; the player loads the
  village (200).
- Fights by route: a 1.1.2 Training fight the upgrade accepts is not offered; one with a boost the budget does not allow
  is; a Graveyard fight for a living player is. A form for a Training fight that passes by the time it is posted (the
  player challenged meanwhile) is refused (409) and changes nothing.
- A stale form (the value changed after the page) is 409. A late failure (a constraint on the write) is 500 with nothing
  written and no log line; the spent intent is then 409 and a fresh form repairs.
- The administrator's own stored fight: repaired, and the session and the database agree on the next page.

Before the fix the repair page does not exist: `user.php?op=repair` shows the account search, every offered-value check
fails, and the locked-out player stays locked out.

## New gaps and records

Found here; recorded on the `ROADMAP.md` Final rescan list in this commit:

- Training refuses a Dragon Point history with any entry other than `hp`, `at`, `de` and `ff`
  (`TrainingCombatState::budget()`), while the history itself accepts any lower-case identifier and the Dragon Point page
  lets a module add kinds through `dkpointlabels`. 1.1.2 counted only `at` and `de` and ignored the rest. No bundled
  module adds a kind, so no shipped game reaches it. Recorded, not changed.
- `increment_module_setting()` on a setting that does not exist yet inserts it, then adds to a cache entry that is not
  set (a PHP warning, which the game's error handler turns into an error). 1.1.2 code; no bundled module calls the
  function. Recorded, not changed.
- The Hall of Fame shows the translated "Unknown" as raw HTML; translators write it, as they write every translated text.
  Recorded, not changed.
- Correction to `RESCAN-TASK2-20261022.md`: 1.1.2's monthly referer cleanup in `common.php` had been dropped in
  `899cf0b`; it is restored here (section A).

Found and fixed in this commit by its own test: binding the Hall of Fame's "Unknown" as a plain parameter let MySQL 8.4
type it from the integer column beside it in `IF()`, so the page showed `0` instead of the text. It is now cast to text.

## Tests

New:

- `tests/tooling/test_web_application.py`: `test_referer_tracking_fits_its_columns_http`,
  `test_rescan_task3_bound_request_values_http`, `test_unbound_sql_files_are_not_endpoints_http`,
  `test_user_editor_stored_state_repair_http`.
- `tests/unit/SqlSweepTest.php` (the reviewed list), `tests/unit/RescanTask3Test.php` (the referer row, tracking against
  the database, the cleanup, the game log, the module API, the title lookups), with the scanner in
  `tests/unit/SqlInterpolationScanner.php`.

No test was removed, skipped or weakened.

## Before the fix

Each new test was run against `107ce87` (a detached worktree with only the new tests, the scanner and this document
copied in) on a fresh MySQL 8.4 database, then against this change.

At `107ce87`:

- `SqlSweepTest::testEveryValueInterpolatedIntoSqlIsOnTheReviewedList` fails: 49 values interpolated into SQL are not on
  the reviewed list (`hof.php` `$unk`, `lib/commentary.php` `$com*$limit`, `motd.php` `$newcount`, `lib/modules.php`
  `$name`, `lib/titles.php` `$ref`, `common.php`'s referer values, among them). The other two sweep tests pass.
- `RescanTask3Test` cannot load (`lib/referer_tracking.php` does not exist): 16 errors. With that one library left out of
  the test's requires, `testModulePreferenceApiBindsNamesAndValues` and `testTitlesBindTheReference` error with
  "Database operation failed" (a quote in a pasted name or reference). `testGamelogStoresItsTextAsGiven` passes at
  `107ce87` too: its `addslashes()` was safe for that text. `gamelog()` is bound anyway, so the text is never part of the
  query.
- `test_referer_tracking_fits_its_columns_http`: the 78-character host and the 60-character multibyte host each fail the
  page (500, "Database operation failed" from `common.php`), and so does a `Referer` that is not UTF-8. The quoted host
  and path pass at `107ce87` (already bound).
- `test_rescan_task3_bound_request_values_http`, each case on its own: `village.php?comscroll=9223372036854775807` and
  `comscroll=1000000000000000000` are 500 (`lib/commentary.php`); `motd.php?newcount=-1` and
  `newcount=9223372036854775807` are 500 (`motd.php`); `hof.php` and `hof.php?op=days` with the translated "Unknown" are
  500 (`hof.php`). `comscroll=0` and `newcount=5` pass.
- `test_unbound_sql_files_are_not_endpoints_http`: `installer.php` is 403 and `lib/mail.php` already refuses a direct
  request, but `installer_stage_0.php` and `installer_stage_10.php` are 500 (undefined `output()`),
  `installer_stage_9.php` is 500 (a missing include) and `installer_functions.php` is 200 with an empty page.
- `test_user_editor_stored_state_repair_http` fails at its first check: `user.php?op=repair` shows the account search,
  not the repair page.

After this change every one of these passes (see "Local verification").

## Local verification

Supporting evidence only (PHP 8.5.12, MySQL 8.4.13 in Docker); CI is the acceptance.

- PHPUnit on a fresh database: OK (265 tests, 141,142 assertions), including `SqlSweepTest` (3) and `RescanTask3Test`
  (17).
- All four shards, because `common.php` runs on every page: each in its own copy of the tree with its own fresh MySQL
  8.4 database, after PHPUnit OK on that database, through `scripts/tooling-shards.py --shards 4 --shard N`. Shard 1 OK
  (51 tests, 1,074 s), shard 2 OK (48 tests, 1,062 s), shard 3 OK (56 tests, 1,117 s), shard 4 OK (50 tests, 1,114 s):
  205 tests, the four new HTTP tests among them. MariaDB was not run locally.
- `test_route_inventory` and `test_tooling_shards` OK. PHP lint (397 files, 0 failures). Both PHPStan gates: no errors.
  `composer validate --strict` valid; `composer audit` no advisories. Historical verifier PASS (417 files, 11
  commits); project validator PASS; `git diff --check` clean.

## The reviewed list

Every value still interpolated into SQL text in shipped PHP, with its number of sites, class and reason. Kept exact by
`tests/unit/SqlSweepTest.php`; values by rule (a literal table name through `db_prefix()`, a named constant, a number)
are not listed.

<!-- sql-sweep-table -->
| File | Value | Sites | Class | Why |
|---|---|---|---|---|
| `bio.php` | `$where` | 1 | server | One of two fixed predicates (`acctid = ?` or `login = ?`); the `char` value is bound. |
| `hof.php` | `$acc` | 4 | server | `db_prefix('accounts')`, a fixed table name (Maintenance task 97: the chronicle list joins the accounts table; task 151 selects the Ironman column through it). |
| `hof.php` | `$chron` | 12 | server | `db_prefix('dragon_chronicle')`, a fixed table name (Maintenance task 97: the chronicle list's columns and join). |
| `hof.php` | `$extra` | 6 | server | Empty or one of three fixed predicates (`dragonkills`, `bestdragonage`, `ironman = 1`) chosen by the checked `op`. |
| `hof.php` | `$limit` | 9 | server | The fixed `?,?`; the offset and page size are bound. |
| `hof.php` | `$meop` | 7 | server | `<=` or `>=`, chosen by the checked `op` and `subop`. |
| `hof.php` | `$order` | 36 | server | `ASC` or `DESC`, chosen by the checked `op` and `subop`. |
| `hof.php` | `$racesel` | 2 | server | Fixed `IF(race ...)` expression with the constant `RACE_UNKNOWN`. |
| `hof.php` | `$session['user']['bestdragonage']` | 1 | server | Integer column of the signed-in account row. |
| `hof.php` | `$session['user']['charm']` | 1 | server | Integer column of the signed-in account row. |
| `hof.php` | `$session['user']['dragonkills']` | 1 | server | Integer column of the signed-in account row. |
| `hof.php` | `$session['user']['gems']` | 1 | server | Integer column of the signed-in account row. |
| `hof.php` | `$session['user']['goldinbank'] + $session['user']['gold']` | 1 | server | Sum of two integer columns of the signed-in account row. |
| `hof.php` | `$session['user']['maxhitpoints']` | 1 | server | Integer column of the signed-in account row. |
| `hof.php` | `$session['user']['resurrections']` | 1 | server | Integer column of the signed-in account row. |
| `hof.php` | `$sexsel` | 1 | server | Fixed `IF(sex, ...)` expression. |
| `hof.php` | `$sql` | 1 | server | The fixed count query above it (only `$standardwhere`). |
| `hof.php` | `$standardwhere` | 18 | server | Fixed predicate built from the constant `SU_HIDE_FROM_LEADERBOARD`. |
| `hof.php` | `$superusermask` | 1 | server | The constant `SU_HIDE_FROM_LEADERBOARD`. |
| `home.php` | `$newplayer` | 1 | server | `(int)` of the `newestplayer` setting. |
| `lib/account_mail.php` | `$log` | 2 | server | `db_identifier(db_prefix('account_mail_log'))`: the Account mail status's last test mail and 24-hour counts; the time is bound. |
| `lib/account_mail.php` | `$tokens` | 2 | server | `db_identifier(db_prefix('account_tokens'))`: a token's lookup by its hash and its open count; the hash, the times and the cap are bound. |
| `lib/account_mail.php` | `$where` | 2 | server | The WHERE clause `resurrection_account_mail_limit_rows()` joins from fixed predicates chosen by the constant `RESURRECTION_ACCOUNT_MAIL_LIMITS` row, for the limit's count and its wait; the times, purposes, keys and account ID are bound. |
| `lib/account_mail.php` | `db_identifier(db_prefix('account_mail_log'))` | 4 | server | `db_identifier()` of a fixed table name (account mail's event log: the record, the limit count, the limit's wait and its cleanup). |
| `lib/account_mail.php` | `db_identifier(db_prefix('account_tokens'))` | 5 | server | `db_identifier()` of a fixed table name (account mail's tokens: issue, claim, spend and cleanup). |
| `lib/account_mail.php` | `db_identifier(db_prefix('accounts'))` | 6 | server | `db_identifier()` of a fixed table name (the token's account, its authversion and email columns). |
| `lib/account_mail.php` | `db_identifier(db_prefix('gamelog'))` | 1 | server | `db_identifier()` of a fixed table name (the once-an-hour notice that the global mail limit was reached). |
| `lib/account_mail.php` | `db_identifier(db_prefix('settings'))` | 3 | server | `db_identifier()` of a fixed table name (account mail's own settings, read and written without the settings cache). |
| `lib/account_mail.php` | `implode(',', array_fill(0, count($mail), '?'))` | 1 | server | Placeholders, one per fixed mail purpose; the purposes are bound. |
| `lib/account_mail.php` | `implode(',', array_fill(0, count($purposes), '?'))` | 1 | server | Placeholders, one per purpose of the constant limit row; the purposes are bound. |
| `lib/account_recovery.php` | `$accounts` | 3 | server | `db_identifier(db_prefix('accounts'))`: the recovery lookup by login or verified address, and the reset's update; the login, the address, the hash and the account ID are bound. |
| `lib/account_recovery.php` | `$columns` | 2 | server | The fixed column list of the recovery lookup, literal in the function. |
| `lib/account_recovery.php` | `db_identifier(db_prefix('account_tokens'))` | 2 | server | `db_identifier()` of a fixed table name (the 5-minute rule's count of live recovery tokens, and the reset using up every recovery token of the account). |
| `lib/account_recovery.php` | `db_identifier(db_prefix('accounts'))` | 2 | server | `db_identifier()` of a fixed table name (the 5-minute rule's account join, and the megausers a staff reset notifies). |
| `lib/account_recovery.php` | `db_identifier(db_prefix('bans'))` | 1 | server | `db_identifier()` of a fixed table name (`checkban()`'s ban query, without its session side effects); the IP, ID and date are bound. |
| `lib/account_verify.php` | `$accounts` | 4 | server | `db_identifier(db_prefix('accounts'))`: the confirmation's reads and updates of the account (task 13c); the account ID, the addresses and `authversion` are bound. |
| `lib/account_verify.php` | `$tokens` | 4 | server | `db_identifier(db_prefix('account_tokens'))`: the change request's companion row and the confirmation's lookup and use of it; the hash, the address, the account ID, the token ID and the times are bound. |
| `lib/account_verify.php` | `db_identifier(db_prefix('account_tokens'))` | 2 | server | `db_identifier()` of a fixed table name (retiring an account's live tokens of fixed purposes, the confirmation page's token lookup). |
| `lib/account_verify.php` | `db_identifier(db_prefix('accounts'))` | 6 | server | `db_identifier()` of a fixed table name (the verify mail's and the change request's account read, the change's lock and update, the duplicate address check). |
| `lib/account_verify.php` | `implode(',', array_fill(0, count($purposes), '?'))` | 1 | server | One `?` placeholder per purpose of a fixed list given in the code; the purposes themselves are bound. |
| `lib/accounts.php` | `implode(',', array_fill(0, count($values), '?'))` | 1 | server | Placeholders; the values are bound. |
| `lib/accounts.php` | `implode(',', array_map('db_identifier', array_keys($values)))` | 1 | server | `db_identifier()` of the fixed column names of the new account array. |
| `lib/admin_authority.php` | `$columns` | 1 | server | Fixed column lists from every caller (`donators.php`, `lib/admin_authority.php`, `lib/user/user_del.php`, `lib/user/user_setupban.php`, `lib/user_editor.php`). |
| `lib/admin_authority.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/ban_admin.php` | `$ban['type'] === 'ip' ? 'ipfilter' : 'uniqueid'` | 1 | server | One of two fixed column names. |
| `lib/char_expiration.php` | `$rules` | 3 | server | Fixed predicates from `resurrection_expire_rules()`; the dates are bound. |
| `lib/char_expiration.php` | `$verified` | 1 | server | A fixed condition literal in the function, added while account mail is on (task 13c, F3): only verified addresses get the expiration warning. |
| `lib/charcleanup.php` | `$column` | 2 | server | A fixed column name: `motdauthor` or `descauthor` from the function's own list for `clans`, or `createdby`, `editor`, `author` or `installedby` from the constant `RESURRECTION_DELETED_AUTHORSHIP` (Maintenance task 5, a deleted account's authorship set to 0 or to the placeholder); the account ID, the login or name and the placeholder are bound. |
| `lib/charcleanup.php` | `$in` | 2 | server | The fixed condition `purpose IN (...) AND acctid=?`, with one placeholder per purpose of the constant `RESURRECTION_ACCOUNT_MAIL_PURPOSE_LIMITS` (a deleted account's account mail log rows); the purposes, the account ID and the date are bound. |
| `lib/charcleanup.php` | `$statement` | 1 | server | `resurrection_char_cleanup_by_key()`'s fixed UPDATE or DELETE head from its callers in the same file (a fixed table through `db_prefix()` and a fixed SET clause); the values it sets are bound. |
| `lib/charcleanup.php` | `$where` | 2 | server | A fixed condition from the callers in the same file (`target=?`, `author=?`, `closeuserid=?`, `moderator=?`, `who=?`, `motdauthor=?`, a fixed authorship column `=?`); the account ID, login or name is bound. |
| `lib/charcleanup.php` | `db_identifier($key)` | 2 | server | `db_identifier()` of a fixed primary key column name from the callers in the same file and `RESURRECTION_DELETED_AUTHORSHIP` (`id`, `resultid`, `petitionid`, `modid`, `clanid`, `motditem`, `logid`, `creatureid`, `tauntid`, `tid`, `modulename`). |
| `lib/charcleanup.php` | `db_identifier(db_prefix('account_mail_log'))` | 2 | server | `db_identifier()` of a fixed table name (a deleted account's account mail log rows: the old ones deleted, the recent ones unlinked); the purposes, the account ID and the date are bound. |
| `lib/charcleanup.php` | `db_prefix($table)` | 2 | server | `db_prefix()` of a fixed table name from the callers in the same file and `RESURRECTION_DELETED_AUTHORSHIP` (`debuglog`, `petitions`, `moderatedcomments`, `clans`, `motd`, `gamelog`, `creatures`, `taunts`, `translations`, `modules`). |
| `lib/charcleanup.php` | `implode(',', array_fill(0, count($chunk), '?'))` | 1 | server | Placeholders, one per primary key of a chunk of at most 500 that a read found; the keys are bound. |
| `lib/charcleanup.php` | `implode(',', array_fill(0, count($purposes), '?'))` | 1 | server | Placeholders, one per purpose of the constant `RESURRECTION_ACCOUNT_MAIL_PURPOSE_LIMITS`; the purposes are bound. |
| `lib/clan_authority.php` | `$lock ? ' FOR UPDATE' : ''` | 2 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/commentary.php` | `$cid` | 2 | server | `(int)` of the session's last comment ID. |
| `lib/commentary.php` | `$limit` | 1 | server | `max(1, min(100, (int)$limit))` of the caller's fixed page size. |
| `lib/commentary.php` | `$sectionWhere` | 4 | server | `1=1` (moderation view) or the fixed `section=?`; the section is bound. |
| `lib/commentary.php` | `max(1, min(100, (int)$limit))` | 1 | server | Integer 1 to 100 from the caller's fixed page size. |
| `lib/common.php` | `$session['user']['clanid']` | 1 | server | Integer `clanid` of the signed-in account row. |
| `lib/common.php` | `getsetting('charset','ISO-8859-1')` | 1 | not SQL | The `Content-Type` header text (`charset=`), not a query. |
| `lib/compatible_list_update.php` | `db_identifier(db_prefix('compatible_list'))` | 2 | server | `db_identifier()` of a fixed table name (Maintenance task 57: the compatible list's download reads its one kept row and replaces it, the row's name and value bound). |
| `lib/configuration_descriptors.php` | `$bounded('oldmail')` | 1 | not SQL | Game Settings' declaration of `oldmail` (Maintenance task 12): its label, "Delete player mail older than this many days", then its bounds from `resurrection_bounded_settings()` (`int,1,3650`), not a query: the scan reads the label's first word as an SQL statement. The file holds no SQL text. |
| `lib/content_editor.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/content_editor.php` | `$shop['id']` | 1 | server | Fixed column (`weaponid` or `armorid`) from `resurrection_equipment_shop()`. |
| `lib/content_editor.php` | `$shop['name']` | 2 | server | Fixed column (`weaponname` or `armorname`) from `resurrection_equipment_shop()`. |
| `lib/content_editor.php` | `$shop['stat']` | 2 | server | Fixed column (`damage` or `defense`) from `resurrection_equipment_shop()`. |
| `lib/content_editor.php` | `$table` | 6 | server | `db_prefix()` of the fixed `creatures` or `masters` table, or of the equipment table from `resurrection_equipment_shop()`. |
| `lib/content_editor.php` | `db_identifier($column)` | 2 | server | Fixed key column names from the same callers. |
| `lib/content_editor.php` | `db_prefix($table)` | 2 | server | Fixed table names from every caller (`weaponeditor.php`, `armoreditor.php`, `masters.php`, `titleedit.php`, `taunt.php`, `lib/mount_companion_editor.php`). |
| `lib/content_editor.php` | `implode(',', array_fill(0, count($values), '?'))` | 1 | server | Placeholders; the values are bound. |
| `lib/content_editor.php` | `implode(',', array_keys($values))` | 1 | server | The creature form's declared columns (`RESURRECTION_CREATURE_TEXT` and fixed names), never request keys. |
| `lib/content_editor.php` | `implode(',', array_map(static fn (string $key) => "$key=?", array_keys($values)))` | 1 | server | The creature form's declared columns with placeholders; the values are bound. |
| `lib/db_optimize.php` | `db_identifier($table)` | 1 | server | `db_identifier()` of a table name from `SHOW TABLES`; a name it refuses is reported, not run. |
| `lib/dbwrapper_pdo.php` | `db_identifier($tablename)` | 1 | server | `db_identifier()` of a caller's table name (letters, digits and `_` only, or an exception). |
| `lib/dragon_points.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/equipment_authority.php` | `$shop['id']` | 1 | server | Fixed column (`weaponid` or `armorid`) from `resurrection_equipment_shop()`. |
| `lib/equipment_authority.php` | `db_prefix($shop['table'])` | 3 | server | Fixed table (`weapons` or `armor`) from `resurrection_equipment_shop()`; the third is the get-ready page's `resurrection_equipment_upgrades()` (task 95). |
| `lib/forest_encounter.php` | `$mintargetlevel` | 3 | server | Integer arithmetic on the account's level and typed integer settings, clamped to 1-17. |
| `lib/forest_encounter.php` | `$multi` | 1 | server | Integer from `e_rand()` and typed integer settings, at least 1. |
| `lib/forest_encounter.php` | `$targetlevel` | 3 | server | Integer arithmetic on the account's level, clamped to 1-17. |
| `lib/forest_encounter.php` | `e_rand()` | 3 | server | Integer from the game's random number generator. |
| `lib/game_list.php` | `$table` | 2 | server | Maintenance task 137: `db_identifier()` of the fixed `game_texts` table name, set once in the save; the DELETE and the INSERT of the description's row bind its name and text. |
| `lib/game_list.php` | `db_identifier(db_prefix('accounts'))` | 1 | server | Maintenance task 137: `db_identifier()` of a fixed table name (the two player counts: the number of accounts, and those seen in the last seven days; the time is bound). |
| `lib/game_list.php` | `db_identifier(db_prefix('game_texts'))` | 2 | server | Maintenance task 137: `db_identifier()` of a fixed table name (the listing's description, read by its bound name). |
| `lib/game_list.php` | `db_identifier(db_prefix('settings'))` | 1 | server | Maintenance task 137: `db_identifier()` of a fixed table name (the Game List's settings and the few the listing reads, read without the settings cache; the names are bound). |
| `lib/game_list.php` | `implode(',', array_fill(0, count($names), '?'))` | 1 | server | Maintenance task 137: placeholders, one per name of the fixed list of settings the listing reads; the names are bound. |
| `lib/game_reset.php` | `$in` | 20 | server | Maintenance task 117: one `?` for each staff account ID (`resurrection_game_reset_marks()`), placeholders only; the staff IDs are bound. |
| `lib/game_reset.php` | `$rule` | 2 | server | Maintenance task 117: fixed `NOT (modulename=? AND setting=?)` terms joined by `AND`, one for each module preference a reset keeps (the `keep_prefs` declarations of the installed modules and the names modules give the `game-reset` hook, each checked as `module:setting` of letters, digits and underscores); the names are bound. |
| `lib/game_reset.php` | `$where` | 1 | server | Maintenance task 117: empty, or ` WHERE acctid IN (` placeholders `)` for the staff accounts of a new game; the IDs are bound. |
| `lib/game_reset.php` | `db_identifier(db_prefix($table))` | 1 | server | Maintenance task 117: `db_identifier()` of a table name from the constant list of the bundled modules' own tables (`RESURRECTION_RESET_MODULE_TABLES`), emptied when it exists. Since maintenance task 173 the names are the installed modules' `reset_tables` declarations, each a plain table name that is not one of the game's own (`ModuleDeclaration::resetTables()`). |
| `lib/game_reset.php` | `db_identifier(db_prefix('accounts'))` | 1 | server | Maintenance task 117: `SHOW COLUMNS` cannot bind a name; the quoted, fixed accounts table name. |
| `lib/game_reset.php` | `implode(',', $assign)` | 1 | server | Maintenance task 117: the `column=?` or `column=DEFAULT` assignments of the account reset; each column name comes from the database's own `SHOW COLUMNS` and is written with `db_identifier()`, and the values are bound. |
| `lib/game_settings.php` | `$rules` | 1 | server | Fixed predicates from `resurrection_expire_rules()`, counted for Game Settings' confirmation page (how many accounts the next account expiry would delete); the dates are bound. |
| `lib/gamelog_view.php` | `$where` | 1 | server | Maintenance task 17: the fixed `WHERE` of `resurrection_game_log_where()` without the category, for the category counts; its values are bound. |
| `lib/gamelog_view.php` | `implode(' AND ', $terms)` | 1 | server | Maintenance task 17: fixed terms (`g.category = ?`, `g.date >= ?`, `g.date < ?`, `g.message LIKE ? ESCAPE '!'`), placeholders only; every value is checked by `resurrection_game_log_filters()` and bound. |
| `lib/graveyard_combat.php` | `e_rand()` | 1 | server | Integer from the game's random number generator. |
| `lib/inn_bard.php` | `$marks` | 1 | server | The fixed run of `?` marks, one for each of the bard's nine settings (maintenance task 168, issue #281); the names are bound. |
| `lib/inn_bard.php` | `e_rand()` | 1 | server | Integer from the game's random number generator (it was `modules/sethsong.php`'s). |
| `lib/installer/bundled_modules.php` | `db_prefix($table)` | 1 | server | One of the fixed module table names in `RESURRECTION_INSTALL_MODULE_TABLES`; the module's name is bound. |
| `lib/installer/fresh_install.php` | `db_identifier(db_prefix('accounts'))` | 1 | server | `db_identifier()` of a fixed table name. |
| `lib/installer/fresh_install.php` | `db_identifier(db_prefix('creatures'))` | 1 | server | `db_identifier()` of a fixed table name (the seed's last statement, checked before it runs again). |
| `lib/installer/fresh_install.php` | `db_identifier(db_prefix('settings'))` | 3 | server | `db_identifier()` of a fixed table name. |
| `lib/installer/installer_sqlstatements.php` | `$creaturefields` | 287 | server | Fixed column list defined at the top of the same file. |
| `lib/installer/installer_sqlstatements.php` | `$creaturefields111` | 1 | server | Fixed column list defined at the top of the same file. |
| `lib/installer/installer_sqlstatements.php` | `getsetting("villagename", LOCATION_FIELDS)` | 2 | server | Read only by the CLI installer on an empty database, where it is the installer's default village name. |
| `lib/ironman.php` | `$order` | 4 | server | Maintenance task 151: `ASC` or `DESC`, made from the checked `op` and `subop` that `hof.php` passes (anything else is `DESC`); the list of ended Ironman runs. |
| `lib/ironman.php` | `$rule` | 1 | server | Maintenance task 151, since task 169 from `resurrection_reset_keep_rule()`: the rule that keeps the module preferences the game reset keeps (the same text `lib/game_reset.php` uses), made of fixed `NOT (modulename=? AND setting=?)` pieces; every name is bound. |
| `lib/ironman.php` | `implode(',', $assign)` | 1 | server | Maintenance task 151: the new character's `SET` list, `column=expression` pieces from `resurrection_game_reset_values()`, column names through `db_identifier()` and every value bound, as the game reset builds it. |
| `lib/lookup_user.php` | `$direction` | 1 | server | `ASC` or `DESC`, matched by the ordering pattern and put in capitals (maintenance task 15: the account ID breaks ties in the same direction). |
| `lib/lookup_user.php` | `$predicate` | 3 | server | Fixed predicate with placeholders, or none for an empty search; the search text is bound. Maintenance task 15: the exact-match check, the count of matches and the page. |
| `lib/lookup_user.php` | `$sort` | 1 | server | `ORDER BY` of an allow-listed column and `ASC`/`DESC`, then the account ID. |
| `lib/lookup_user.php` | `$sql` | 1 | server | Fixed SELECT of the allow-listed columns. |
| `lib/lookup_user.php` | `db_identifier($match[1])` | 1 | server | `db_identifier()` of a column checked against the fixed column list. |
| `lib/lookup_user.php` | `implode(',', array_map('db_identifier', $columns))` | 1 | server | The fixed column list. |
| `lib/mail/case_default.php` | `$accounts` | 3 | server | `db_prefix('accounts')`. |
| `lib/mail/case_default.php` | `$mail` | 2 | server | `db_prefix('mail')`. |
| `lib/mail/case_default.php` | `$session['user']['acctid']` | 1 | server | Integer `acctid` of the signed-in account row. |
| `lib/mail/case_read.php` | `$accounts` | 3 | server | `db_prefix('accounts')`. |
| `lib/mail/case_read.php` | `$mail` | 4 | server | `db_prefix('mail')` (one more site from Phase 5 task 11's read view; two fewer from Phase 5 task 15, which removed 1.1.2's previous and next queries kept for the old skins). |
| `lib/mail/case_read.php` | `$where` | 1 | server | One of two fixed clauses from a literal array (the previous or the next message, Phase 5 task 11's read view); the account and the message ID are bound. |
| `lib/mail_security.php` | `$operation === 'unread' ? 'UPDATE ' . db_prefix('mail') . ' SET seen=0' : 'DELETE FROM ' . db_prefix('mail')` | 1 | server | One of two fixed statements chosen by the checked operation. |
| `lib/mail_security.php` | `implode(',', array_fill(0, count($ids), '?'))` | 1 | server | Placeholders; the checked message IDs are bound. |
| `lib/module_declarations.php` | `$installed ? '' : ' WHERE active=1'` | 1 | server | Maintenance task 169: empty or the fixed ` WHERE active=1`, chosen by the caller's own flag; no value goes in the text. |
| `lib/module_manager.php` | `db_identifier(db_prefix($table))` | 1 | server | Maintenance task 17: `db_identifier()` of a table named in the fixed `RESURRECTION_MODULE_UNINSTALL_STEPS` list (`bounty`, `drinks`), counted for Uninstall's question after `information_schema` (bound) says it exists. |
| `lib/modules.php` | `$Pmodule_hooks` | 9 | server | `db_prefix('module_hooks')`. |
| `lib/modules.php` | `$Pmodule_settings` | 1 | server | `db_prefix('module_settings')`. |
| `lib/modules.php` | `$Pmodule_userprefs` | 1 | server | `db_prefix('module_userprefs')`. |
| `lib/modules.php` | `$Pmodules` | 2 | server | `db_prefix('modules')`. |
| `lib/modules.php` | `$active` | 2 | server | Empty or the fixed `active = 1 AND` condition. |
| `lib/modules.php` | `$modulelist` | 2 | server | Placeholders for the module names, which are bound. |
| `lib/modules.php` | `db_identifier($column)` | 2 | server | `db_identifier()` of the fixed column list of `install_module()`. |
| `lib/modules.php` | `db_prefix($table)` | 1 | server | Fixed table (`module_userprefs` or `module_settings`) from `newday_runonce.php`. |
| `lib/modules.php` | `e_rand()` | 1 | server | Integer from the game's random number generator. |
| `lib/modules.php` | `implode(',', $updates)` | 1 | server | `db_identifier()` of the fixed column list with `VALUES()`. |
| `lib/modules.php` | `implode(',', array_fill(0, count($columns), '?'))` | 1 | server | Placeholders; the values are bound. |
| `lib/modules.php` | `implode(',', array_fill(0, count($keys), '?'))` | 1 | server | Placeholders; the setting names are bound. |
| `lib/modules.php` | `implode(',', array_fill(0, max(1, count($hooknames)), '?'))` | 1 | server | Placeholders; the hook names are bound. |
| `lib/modules.php` | `implode(',', array_map('db_identifier', $columns))` | 1 | server | The fixed column list of `install_module()`. |
| `lib/motd.php` | `$lock ? " FOR UPDATE" : ""` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/motd.php` | `implode(',', $sets)` | 1 | server | Fixed `column=?` assignments; the values are bound. |
| `lib/mount_companion_editor.php` | `$column` | 2 | server | Fixed key column (`mountid` or `companionid`) from every caller. |
| `lib/mount_companion_editor.php` | `$flag` | 1 | server | Fixed column (`mountactive` or `companionactive`) from `mounts.php` and `companions.php`. |
| `lib/mount_companion_editor.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/mount_companion_editor.php` | `$name` | 2 | server | `db_prefix()` of the fixed `mounts` or `companions` table. |
| `lib/mount_companion_editor.php` | `db_prefix($table)` | 1 | server | Fixed table (`mounts` or `companions`) from every caller. |
| `lib/mount_companion_editor.php` | `implode(',', array_fill(0, count($values), '?'))` | 1 | server | Placeholders; the values are bound. |
| `lib/mount_companion_editor.php` | `implode(',', array_keys($values))` | 1 | server | The form's declared columns (`RESURRECTION_MOUNT_*`, `RESURRECTION_COMPANION_*` and fixed names), never request keys. |
| `lib/mount_companion_editor.php` | `implode(',', array_map(static fn (string $key) => "$key=?", array_keys($values)))` | 1 | server | The form's declared columns with placeholders; the values are bound. |
| `lib/newday/newday_runonce.php` | `$timestamp` | 2 | server | `date()` output. |
| `lib/newday/newday_runonce.php` | `date("Y-m-d H:i:s",strtotime("-".getsetting("expirecontent",180)." days"))` | 2 | server | `date()` output. |
| `lib/newday/newday_runonce.php` | `date("Y-m-d H:i:s",strtotime("-".getsetting("oldmail",14)."days"))` | 1 | server | `date()` output. |
| `lib/newday/newday_runonce.php` | `date("Y-m-d")` | 1 | server | `date()` output. |
| `lib/newday_daily.php` | `$suffix` | 6 | server | Empty or the fixed ` FOR UPDATE`. |
| `lib/news_ledger.php` | `implode(",", array_fill(0, count($lines), "?"))` | 1 | server | Maintenance task 43: placeholders for the fixed news texts the ledger reads (`RESURRECTION_LEDGER_LINES`); the texts are bound. |
| `lib/output.php` | `htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8')` | 1 | not SQL | An escaped HTML `id` attribute (`resurrection_control_id()`, Phase 5 task 11), not a query. |
| `lib/pageparts.php` | `$session['user']['acctid']` | 1 | server | Integer `acctid` of the signed-in account row. |
| `lib/pageparts.php` | `date("Y-m-d H:i:s",strtotime("-".getsetting("LOGINTIMEOUT",900)." seconds"))` | 1 | server | `date()` output. |
| `lib/partner.php` | `$session['user']['marriedto']` | 1 | server | Integer `marriedto` column of the signed-in account row. |
| `lib/player_mail.php` | `$draft['settings']['onlyunreadmails'] ? ' AND seen=0' : ''` | 1 | server | Empty or a fixed condition chosen by a setting. |
| `lib/player_mail.php` | `$lock ? ' FOR UPDATE' : ''` | 2 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/player_mail.php` | `$lock ? ' LOCK IN SHARE MODE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/player_mutation.php` | `implode(',', $sets)` | 1 | server | `db_identifier()` of account columns present in the base row, with placeholders; the values are bound. |
| `lib/prefs_email.php` | `db_identifier(db_prefix('account_tokens'))` | 1 | server | `db_identifier()` of a fixed table name (whether an address change is waiting for its link); the account ID and the time are bound. |
| `lib/prefs_email.php` | `db_identifier(db_prefix('accounts'))` | 1 | server | `db_identifier()` of a fixed table name (the same count's account join). |
| `lib/pvpsupport.php` | `$badguy['acctid']` | 1 | server | Cast with `(int)` at the top of `pvpdefeat()`. |
| `lib/pvpsupport.php` | `$winamount` | 1 | server | `round()` of the account's level and gold. |
| `lib/pvpsupport.php` | `$wonexp` | 1 | server | `round()` of the account's experience and a typed integer setting. |
| `lib/pvpsupport.php` | `(int)$badguy['acctid']` | 1 | server | Integer cast. |
| `lib/race_human.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument (maintenance task 174: Human's mine chance is read under the lock the gold mine's secured event takes). |
| `lib/race_onboarding.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/ramius_resurrection.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/referer_tracking.php` | `$table` | 4 | server | `db_prefix('referers')`. |
| `lib/saveuser.php` | `implode(',', $assignments)` | 1 | server | `db_identifier()` of account columns present in the base row, with placeholders; the values are bound. |
| `lib/service_authority.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/setup/guard.php` | `db_identifier(db_prefix('faillog'))` | 2 | server | `db_identifier()` of a fixed table name (the setup page's failed attempts in upgrade mode); the words, IP, key and times are bound. |
| `lib/setup/token.php` | `db_identifier(db_prefix('settings'))` | 2 | server | `db_identifier()` of a fixed table name (the setup page's used tokens); the setting name and value are bound. |
| `lib/specialty_combat.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/specialty_onboarding.php` | `implode(',', array_fill(0, count($names), '?'))` | 1 | server | Maintenance task 171: placeholders, one per specialty module the new day's page asks about (the modules that declare a specialty); the module names are bound. |
| `lib/specialty_onboarding.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/stables_authority.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/stored_state_repair.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/stored_state_repair.php` | `db_identifier($field)` | 1 | server | `$field` is one of the six repair field names (`RESURRECTION_REPAIR_FIELDS` keys), checked before any query. |
| `lib/tabledescriptor.php` | `$tablename` | 2 | server | A table name from the fixed descriptors (`lib/all_tables.php`) during installation. |
| `lib/tabledescriptor.php` | `db_identifier($existing[$key]['name'])` | 1 | server | `db_identifier()` of a column or key name read from the table's own `SHOW COLUMNS`/`SHOW KEYS` (maintenance task 22e; before it, the name unquoted). |
| `lib/tabledescriptor.php` | `db_identifier($tablename)` | 2 | server | `db_identifier()` of a table name from the fixed descriptors (`synctable()`'s ALTER since maintenance task 22e). |
| `lib/tabledescriptor.php` | `db_identifier($val['name'])` | 2 | server | `db_identifier()` of a column or key name read from the table's own `SHOW COLUMNS`/`SHOW KEYS` (maintenance task 22e; before it, the name unquoted). |
| `lib/tabledescriptor.php` | `join(",\n",$changes)` | 1 | server | Column definitions built from the fixed descriptors during installation. |
| `lib/taunt.php` | `e_rand()` | 2 | server | Integer from the game's random number generator. |
| `lib/titles.php` | `$useref` | 1 | server | Empty or the fixed `AND ref=?`; the ref is bound. |
| `lib/titles.php` | `e_rand()` | 1 | server | Integer from the game's random number generator. |
| `lib/training_combat.php` | `$table` | 2 | server | `db_prefix('masters')`. |
| `lib/training_outcomes.php` | `$session['user']['referer']` | 1 | server | Integer `referer` column of the signed-in account row. |
| `lib/training_outcomes.php` | `getsetting("refereraward",25)` | 1 | server | A typed integer setting (`refereraward`, int in the settings descriptors; the typed editor stores only an integer). |
| `lib/translator.php` | `$where` | 1 | server | One of two fixed predicates with placeholders. |
| `lib/typed_editor.php` | `$lock?' FOR UPDATE':''` | 4 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/typed_editor.php` | `$object['id']` | 1 | server | Fixed key column from `resurrection_object_types()`. |
| `lib/typed_editor.php` | `db_prefix($type)` | 1 | server | A table name that is a key of `resurrection_object_types()` (refused otherwise). |
| `lib/upgrade.php` | `db_identifier(db_prefix('modules'))` | 1 | server | `db_identifier()` of a fixed table name. |
| `lib/upgrade.php` | `db_identifier(db_prefix('upgrade_steps'))` | 2 | server | `db_identifier()` of a fixed table name (the upgrade ledger). |
| `lib/upgrade.php` | `implode(',', array_fill(0, count($versions), '?'))` | 1 | server | Placeholders, one per entry of the fixed bundled module version list (`resurrection_bundled_module_versions()`); the module names are bound. |
| `lib/user/user_debuglog.php` | `$accounts` | 4 | server | `db_prefix('accounts')`. |
| `lib/user/user_debuglog.php` | `$debuglog` | 12 | server | `db_prefix('debuglog')`. |
| `lib/user/user_removeban.php` | `$since` | 1 | server | Fixed predicates with placeholders; the dates are bound. |
| `lib/user_editor.php` | `$lock ? ' FOR UPDATE' : ''` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `lib/user_editor.php` | `substr($sql, 0, -1)` | 1 | server | `db_identifier()` of account columns present in the stored row, with placeholders; the values are bound. |
| `lib/webcron.php` | `$table` | 3 | server | `db_identifier(db_prefix('settings'))`: the web maintenance gate's one read and its claim of the attempt time; the times and names are bound. |
| `lib/webcron.php` | `db_identifier(db_prefix('settings'))` | 3 | server | `db_identifier()` of a fixed table name (web maintenance's settings and its failure record). |
| `list.php` | `$limit` | 1 | server | Empty or the fixed ` LIMIT ?,? `; the page is bound. |
| `list.php` | `$search` | 1 | server | Empty or the fixed ` AND name LIKE ? `; the pattern is bound. |
| `list.php` | `date("Y-m-d H:i:s",strtotime("-".getsetting("LOGINTIMEOUT",900)." seconds"))` | 2 | server | `date()` output. |
| `modules/contracts/misc_functions.php` | `implode(',', $marks)` | 1 | server | The fixed placeholder groups `(?,?,?,?)`, one per preference row of the day's draw; every value is bound. |
| `modules/dag/install.php` | `$row1['acctid']` | 1 | server | Integer column read from the accounts table during the module's install migration. |
| `modules/dag/install.php` | `$row1['bounties']` | 1 | server | Integer column read from the accounts table during the module's install migration. |
| `modules/dag/install.php` | `date("Y-m-d H:i:s")` | 1 | server | `date()` output. |
| `modules/dag/misc_functions.php` | `$d` | 1 | server | The fixed ` ASC` or ` DESC`, chosen by a switch. |
| `modules/dag/misc_functions.php` | `$exact ? ' WHERE name=?' : " WHERE name LIKE ? ESCAPE '!'"` | 1 | server | One of two fixed predicates with a placeholder. |
| `modules/dag/misc_functions.php` | `$s` | 1 | server | A fixed ` ORDER BY` column, chosen by a switch. |
| `modules/dag/misc_functions.php` | `$t` | 2 | server | Fixed conditions and lists of `(int)` account IDs read from the database. |
| `modules/dag/misc_functions.php` | `implode(',', array_fill(0, count($ids), '?'))` | 1 | server | Maintenance task 155: one `?` placeholder per account ID the PvP list asks Dag about (`dag_pvplistcolumns()`); the IDs, kept as integers above zero, are bound. |
| `modules/dag/misc_functions.php` | `join(",",$ids)` | 3 | server | `(int)` account IDs read from the database (0 when none). |
| `modules/darkhorse/entry.php` | `$lock?' FOR UPDATE':''` | 2 | server | Fixed lock clause chosen by a boolean argument (it was `lib/darkhorse_entry.php`, moved into the module in maintenance task 170). |
| `modules/drinks/dohook.php` | `$hard` | 1 | server | Empty or the fixed `AND harddrink=0`. |
| `modules/drinks/install.php` | `$row['Field']` | 4 | server | A column name from `SHOW COLUMNS`, used only after matching one of the fixed names. |
| `modules/drinks/misc_functions.php` | `implode(',',$sets)` | 1 | server | `db_identifier()` of the drink form's declared columns with placeholders; the values are bound. |
| `modules/drinks/misc_functions.php` | `implode(',',array_fill(0,count($values),'?'))` | 1 | server | Placeholders; the values are bound. |
| `modules/drinks/misc_functions.php` | `implode(',',array_map('db_identifier',array_keys($values)))` | 1 | server | `db_identifier()` of the drink form's declared columns (`DrinkInput::parse()`). |
| `modules/goldmine.php` | `$suffix` | 4 | server | Empty or the fixed ` FOR UPDATE`. |
| `modules/outhouse.php` | `$row1['acctid']` | 1 | server | Integer column read from the accounts table during the module's install migration. |
| `modules/outhouse.php` | `$row1['usedouthouse']` | 1 | server | Integer column read from the accounts table during the module's install migration. |
| `modules/specialtydarkarts.php` | `$specialty` | 1 | server | The module's fixed specialty code, set in the same function. |
| `modules/specialtythiefskills.php` | `$specialty` | 1 | server | The module's fixed specialty code, set in the same function. |
| `modules/villages.php` | `$mine` | 2 | server | Maintenance task 174: the fixed predicate `(module IS NULL OR module='villages')` that picks the villages the module itself keeps (the main village's own rows and the human village, whose row is the module's own now), built in the same function and bound to nothing from a request. |
| `modules/villages/races.php` | `$all ? '' : ' WHERE m.active=1'` | 1 | server | Maintenance task 174: one of two fixed clauses chosen by a boolean argument (every installed race module, or only the active ones). |
| `news.php` | `date("Y-m-d H:i:s",strtotime("-".getsetting("expirecontent",180)." days"))` | 1 | server | `date()` output. |
| `referral.php` | `$session['user']['acctid']` | 1 | server | Integer `acctid` of the signed-in account row. |
| `src/Mail/SmtpClient.php` | `$from` | 1 | not SQL | The SMTP envelope command `MAIL FROM:<...>` written to the mail server (maintenance task 6), not a query: the scan reads its upper-case `FROM` as a clause. The address has passed `resurrection_mail_address_valid()` and the client's own check (no space, control character, `<` or `>`). |
| `staff/badword.php` | `$lock ? " FOR UPDATE" : ""` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `staff/gamelog.php` | `$where` | 2 | server | Maintenance task 17: empty or the fixed `WHERE` of `resurrection_game_log_where()` (`lib/gamelog_view.php`), placeholders only; the category, the dates and the find are bound, and the page's offset and size are bound in the `LIMIT`. |
| `staff/moderate.php` | `$limit` | 1 | server | The fixed `75`. |
| `staff/moderate.php` | `$session['user']['clanid']` | 1 | server | Integer `clanid` of the signed-in account row. |
| `staff/moderate.php` | `$where` | 1 | server | `1=1` and the fixed `AND moderator=?`; the moderator is bound. |
| `staff/modules.php` | `$order ? "ASC" : "DESC"` | 1 | server | `ASC` or `DESC`. |
| `staff/modules.php` | `$sortby === 'category' ? ($order ? "DESC" : "ASC") : ($order ? "ASC" : "DESC")` | 1 | server | `ASC` or `DESC` (maintenance task 17: the installed list, whose category column sorts A to Z first). |
| `staff/modules.php` | `db_identifier($sortby)` | 2 | server | A column from the fixed five-value choice (`Input::choice()`; maintenance task 17 adds `category` for the installed list), in the category list and the installed list. |
| `staff/referers.php` | `$order` | 1 | server | From the fixed seven-entry sort table, chosen by the checked `sort`. |
| `staff/referers.php` | `$siteorder` | 1 | server | From the fixed seven-entry sort table, chosen by the checked `sort`. |
| `staff/translatortool.php` | `$lock ? " FOR UPDATE" : ""` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `staff/untranslated.php` | `$lock ? " FOR UPDATE" : ""` | 1 | server | Fixed lock clause chosen by a boolean argument. |
| `staff/viewpetition.php` | `$sort` | 1 | server | Repeated fixed ` WHEN ? THEN ?`; the status values are bound. |
| `upgrades/0001-account-mail.php` | `$tail` | 2 | server | The fixed table options (`ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`) of the step's two literal CREATE TABLE statements. |
| `upgrades/0001-account-mail.php` | `db_identifier(db_prefix('account_mail_log'))` | 1 | server | `db_identifier()` of a fixed table name (the step creates it). |
| `upgrades/0001-account-mail.php` | `db_identifier(db_prefix('account_tokens'))` | 1 | server | `db_identifier()` of a fixed table name (the step creates it). |
| `upgrades/0001-account-mail.php` | `db_identifier(db_prefix('accounts'))` | 2 | server | `db_identifier()` of a fixed table name (the step reads its columns and adds `emailverified`). |
| `upgrades/0002-signin-limits.php` | `db_identifier(db_prefix('settings'))` | 2 | server | `db_identifier()` of a fixed table name (the step looks for each sign-in limit row and adds a missing one; the names and values are bound). |
| `upgrades/0003-utf8-seed-text.php` | `db_identifier(db_prefix('masters'))` | 1 | server | `db_identifier()` of a fixed table name (the step rewrites master 5's name only where it still holds the broken seed value; both values are bound). |
| `upgrades/0003-utf8-seed-text.php` | `db_identifier(db_prefix('nastywords'))` | 1 | server | `db_identifier()` of a fixed table name (the step rewrites the nasty word list only where it still holds the broken seed value; both values are bound). |
| `upgrades/0003-utf8-seed-text.php` | `db_identifier(db_prefix('settings'))` | 1 | server | `db_identifier()` of a fixed table name (the step rewrites `serverlanguages` only where it still holds the broken seed value; both values are bound). |
| `upgrades/0004-anonymous-form-secret.php` | `db_identifier(db_prefix('settings'))` | 2 | server | `db_identifier()` of a fixed table name (the step reads the `anon_form_secret` row and writes a new random secret only where it is missing or not 64 hex characters; the name and the value are bound). |
| `upgrades/0005-abuse-limits.php` | `db_identifier(db_prefix('mail'))` | 2 | server | `db_identifier()` of a fixed table name (the step adds the literal `originator` (originator, sent) index, or replaces an index of that name that holds other columns). |
| `upgrades/0005-abuse-limits.php` | `db_identifier(db_prefix('settings'))` | 2 | server | `db_identifier()` of a fixed table name (the step looks for each limit row and adds a missing one; the names and values are bound). |
| `upgrades/0006-plain-login-banner.php` | `$settings` | 3 | server | `db_identifier(db_prefix('settings'))`, a fixed table name (the step looks for the `loginbanner` row, adds it when missing, or replaces 1.1.2's default banner byte for byte; both banners are bound). |
| `upgrades/0007-update-check.php` | `db_identifier(db_prefix('settings'))` | 2 | server | `db_identifier()` of a fixed table name (the step looks for the `update_check` row and adds it, on, when it is missing; the name and the value are bound). |
| `upgrades/0008-game-settings-cleanup.php` | `$settings` | 7 | server | `db_identifier(db_prefix('settings'))`, a fixed table name (the step deletes eight literal setting names where present, stores `charset` as `UTF-8`, and replaces `serverlanguages` only where it still holds the old default list, byte for byte; the names and values are literals or bound). |
| `upgrades/0009-instantexp-stored-as-shown.php` | `db_identifier(db_prefix('settings'))` | 1 | server | `db_identifier()` of a fixed table name (Maintenance task 12: the step stores `0` in the `instantexp` row only where its value is empty; the setting name and both values are literals). |
| `upgrades/0010-mail-from-name.php` | `db_identifier(db_prefix('settings'))` | 2 | server | `db_identifier()` of a fixed table name (Maintenance task 19: the step looks for the `mailfromname` row and adds it, as the game's name, when it is missing; the name and the value are bound). |
| `upgrades/0011-own-source-url.php` | `$settings` | 3 | server | `db_identifier(db_prefix('settings'))`, a fixed table name (Maintenance task 35: the step looks for the `sourceurl` row, adds it when missing, or replaces Resurrection's old address byte for byte; both addresses are bound). |
| `upgrades/0012-newspaper.php` | `$news` | 4 | server | `db_identifier(db_prefix('news'))`, a fixed table name (Maintenance task 44: the step reads the news table's columns and its `newstime` index, and adds the column and the index when missing; no value is interpolated). |
| `upgrades/0012-newspaper.php` | `db_identifier(db_prefix('settings'))` | 2 | server | `db_identifier()` of a fixed table name (Maintenance task 44: the step looks for the `newspapername` row and adds it when missing, the setting name and value bound). |
| `upgrades/0013-compatible-list.php` | `db_identifier(db_prefix('compatible_list'))` | 1 | server | `db_identifier()` of a fixed table name (Maintenance task 57: the step creates the `compatible_list` table when it is missing; its definition is written out, and no value is interpolated). |
| `upgrades/0013-compatible-list.php` | `db_identifier(db_prefix('settings'))` | 2 | server | `db_identifier()` of a fixed table name (Maintenance task 57: the step looks for the `modlist_update` row and adds it when missing, the setting name and value bound). |
| `upgrades/0014-game-texts.php` | `db_identifier(db_prefix('game_texts'))` | 1 | server | `db_identifier()` of a fixed table name (Maintenance task 67: the step creates the `game_texts` table when it is missing; its definition is written out, and no value is interpolated). |
| `upgrades/0015-forest-event-streak.php` | `db_identifier(db_prefix('accounts'))` | 2 | server | `db_identifier()` of a fixed table name (Maintenance task 88: the step reads the accounts table's columns and adds `forestdry` when missing; no value is interpolated). |
| `upgrades/0015-forest-event-streak.php` | `db_identifier(db_prefix('settings'))` | 2 | server | `db_identifier()` of a fixed table name (Maintenance task 88: the step looks for the `foreststreakstart` and `foreststreakstep` rows and adds each when missing, the setting name and value bound). |
| `upgrades/0016-dragon-chronicle.php` | `db_identifier(db_prefix('dragon_chronicle'))` | 1 | server | `db_identifier()` of a fixed table name (Maintenance task 97: the step creates the `dragon_chronicle` table when it is missing; its definition is written out, and no value is interpolated). |
| `upgrades/0017-forest-search-odds.php` | `db_identifier(db_prefix('settings'))` | 2 | server | `db_identifier()` of a fixed table name (Maintenance task 112: the step looks for each of the twelve forest search odds rows and adds it when missing, the setting name and value bound). |
| `upgrades/0018-daily-contracts-module.php` | `db_identifier(db_prefix($table))` | 1 | server | `db_identifier()` of a table name from the fixed list of the install tables (the clean-up when the install fails; the module name is bound). |
| `upgrades/0018-daily-contracts-module.php` | `db_identifier(db_prefix('modules'))` | 2 | server | `db_identifier()` of a fixed table name (the step looks for the contracts module's row and activates the module after its install; the module name is bound). |
| `upgrades/0019-season-summaries.php` | `db_identifier(db_prefix('seasons'))` | 1 | server | Maintenance task 117: `db_identifier()` of a fixed table name, written out in the step's own `CREATE TABLE`. |
| `upgrades/0020-villages-module.php` | `db_identifier(db_prefix($table))` | 1 | server | `db_identifier()` of a table name from the fixed list of the install tables (the clean-up when the install fails; the module name is bound). |
| `upgrades/0020-villages-module.php` | `db_identifier(db_prefix('modules'))` | 2 | server | `db_identifier()` of a fixed table name (the step looks for the villages module's row and switches the module on after its install when the Cities module was on; the module name is bound). |
| `upgrades/0023-game-list.php` | `db_identifier(db_prefix('settings'))` | 2 | server | Maintenance task 137: `db_identifier()` of a fixed table name (the step's SELECT and INSERT of the five `settings` rows, every value bound). |
| `upgrades/0024-maintenance-switch.php` | `db_identifier(db_prefix('settings'))` | 2 | server | Maintenance task 148: `db_identifier()` of a fixed table name (the step's SELECT and INSERT of the one `settings` row, every value bound). |
| `upgrades/0025-ironman-mode.php` | `$accounts` | 2 | server | Maintenance task 151: `db_identifier(db_prefix('accounts'))`, a fixed table name (the step's `SHOW COLUMNS` and `ALTER TABLE`). |
| `upgrades/0025-ironman-mode.php` | `$type` | 1 | server | Maintenance task 151: one of the three fixed column types in the step's own list. |
| `upgrades/0025-ironman-mode.php` | `db_identifier($column)` | 1 | server | Maintenance task 151: a column name from the step's own list of three. |
| `upgrades/0025-ironman-mode.php` | `db_identifier(db_prefix('ironman_runs'))` | 1 | server | Maintenance task 151: `db_identifier()` of a fixed table name, written out in the step's own `CREATE TABLE`. |
| `upgrades/0025-ironman-mode.php` | `db_identifier(db_prefix('settings'))` | 2 | server | Maintenance task 151: `db_identifier()` of a fixed table name (the step's SELECT and INSERT of the two `settings` rows, every value bound). |
| `upgrades/0026-pvp-target-list.php` | `db_identifier(db_prefix('settings'))` | 2 | server | Maintenance task 155: `db_identifier()` of a fixed table name (the step's SELECT and INSERT of the `pvpminpurse` row; the name and value are bound). |
| `upgrades/0027-realm-rule-switches.php` | `db_identifier(db_prefix('settings'))` | 2 | server | Maintenance task 156: `db_identifier()` of a fixed table name (the step's SELECT and INSERT of the `nointerest` and `resurrectionfavor` rows; the names and values are bound). |
| `upgrades/0028-module-download.php` | `db_identifier(db_prefix('settings'))` | 2 | server | Maintenance task 161: `db_identifier()` of a fixed table name (the step's SELECT and INSERT of the `module_download` row; the name and value are bound). |
| `upgrades/0029-staff-folder.php` | `$accounts` | 2 | server | `db_identifier(db_prefix('accounts'))`, a fixed table name (Maintenance task 164: the step reads the saved return pages and empties those that name a moved staff page; the account IDs are bound). |
| `upgrades/0029-staff-folder.php` | `db_identifier(db_prefix('accounts_output'))` | 1 | server | `db_identifier()` of a fixed table name (Maintenance task 164: the step empties the kept last page of every account; no value is put in). |
| `upgrades/0030-inn-bard-and-lovers.php` | `$accounts` | 5 | server | `db_identifier(db_prefix('accounts'))`, a fixed table name (maintenance task 168: the step looks for its two columns, adds the missing ones and carries the days' flags over; every value is bound or fixed). |
| `upgrades/0030-inn-bard-and-lovers.php` | `$moduleSettings` | 1 | server | `db_identifier(db_prefix('module_settings'))`, a fixed table name (maintenance task 168: the step reads the song module's settings; the module's name is bound). |
| `upgrades/0030-inn-bard-and-lovers.php` | `$prefs` | 2 | server | `db_identifier(db_prefix('module_userprefs'))`, a fixed table name (maintenance task 168: the step carries the two daily flags over; the module and setting names are literals in the statements). |
| `upgrades/0030-inn-bard-and-lovers.php` | `$settings` | 2 | server | `db_identifier(db_prefix('settings'))`, a fixed table name (maintenance task 168: the step looks for each of the bard's nine rows and adds a missing one; the names and values are bound). |
| `upgrades/0030-inn-bard-and-lovers.php` | `db_identifier(db_prefix($table))` | 1 | server | `db_identifier()` of one of the six fixed module table names the step loops over (maintenance task 168: it removes the two modules' rows; the module's name is bound). |
| `upgrades/0031-mystical-powers-core.php` | `$accounts` | 3 | server | `db_identifier(db_prefix('accounts'))`, a fixed table name (maintenance task 171: the step looks for its two columns, adds the missing ones and carries the module's skill and uses over; every value is a literal or bound). |
| `upgrades/0031-mystical-powers-core.php` | `$prefs` | 1 | server | `db_identifier(db_prefix('module_userprefs'))`, a fixed table name (maintenance task 171: the step reads the module's two preferences; the module and setting names are literals in the statement). |
| `upgrades/0031-mystical-powers-core.php` | `$setting` | 1 | server | One of the two fixed preference names `skill` and `uses` of the step's own list, a literal word, never a request value. |
| `upgrades/0031-mystical-powers-core.php` | `db_identifier($column)` | 3 | server | A column name from the step's own list of two, `mysticskill` and `mysticuses`, passed through `db_identifier()`. |
| `upgrades/0031-mystical-powers-core.php` | `db_identifier(db_prefix($table))` | 1 | server | `db_identifier()` of one of the six fixed module table names the step loops over (maintenance task 171: it removes the module's rows; the module's name is bound). |
| `upgrades/0032-human-race-core.php` | `$moduleSettings` | 2 | server | `db_identifier(db_prefix('module_settings'))`, a fixed table name (maintenance task 174: the step reads the race module's settings and stores the Villages module's name for the human village). |
| `upgrades/0032-human-race-core.php` | `$settings` | 4 | server | `db_identifier(db_prefix('settings'))`, a fixed table name (maintenance task 174: the step looks for each of the two game settings, stores them and reads the main village's and the inn's names). |
| `upgrades/0032-human-race-core.php` | `db_identifier($list)` | 2 | server | `db_identifier(db_prefix('villages_list'))`, a fixed table name (maintenance task 174: the step hands the human village's row to the Villages module, when the table exists; the module names are bound). |
| `upgrades/0032-human-race-core.php` | `db_identifier(db_prefix($table))` | 1 | server | `db_identifier()` of one of the six fixed module table names the step loops over (maintenance task 174: it removes the race module's rows; the module's name is bound). |
| `upgrades/0032-human-race-core.php` | `db_identifier(db_prefix('modules'))` | 1 | server | `db_identifier(db_prefix('modules'))`, a fixed table name (maintenance task 174: the step asks whether the Villages module is installed; the module's name is bound). |
<!-- /sql-sweep-table -->

## Reviewed list change, 2026-12-24 (Maintenance task 151)

Maintenance task 151 (Ironman mode, issue #41) adds `lib/ironman.php` and upgrade step `upgrades/0025-ironman-mode.php`,
and `SqlSweepTest` failed in the local PHPUnit run for the values they put in SQL text. In the library they are the `ASC` or
`DESC` of the Hall of Fame's list of ended runs, and the two pieces the new character's statements share with the game reset
(the rule that keeps some module preferences, and the `SET` list of columns). In the step they are fixed table names and
column types, and a column name from the step's own list of three. Every request value, and every value in the rows, is
bound. The test and its matching are unchanged.

Maintenance task 169 (issue #281) adds `lib/module_declarations.php`, whose one interpolated piece is the fixed ` WHERE active=1` of the query that lists the modules, and moves the reset's keep rule in `lib/ironman.php` into the `resurrection_reset_keep_rule()` call, so its `$rule` is now the same value `lib/game_reset.php` builds. Nothing a request supplies goes in SQL text.

## Acceptance, 2026-10-23

Rescan task 3 is accepted at its own commit. Checked independently by the merge gate verification task
(`PHASE3-MERGE-GATE-20261023.md`).

At `54e22e6f83fb624eb019e38bb5ffe0e6ddb3668c`, read through the GitHub Actions API:

- Modern core 39950404013: success. All 12 jobs success: for each leg (PHP 8.5 with MySQL 8.4, PHP 8.4 with MariaDB
  11.4) `checks`, `http (1)` to `http (4)` and `result`.
- Baseline integrity 39950404085: success (`provenance`).

The three Final rescan lines this task closed are recorded Done in `ROADMAP.md` in the commit that records this
acceptance: referer tracking on every page, request values reaching SQL unbound, and the admin repair path. With them
every "to fix" line is Done, so the Final rescan item is closed too.

## Reviewed list change, 2026-10-24

`lib/mail.php` was removed from `main` as unused (`UNNECESSARY-FILES-20261024.md`). Its eight rows (`$id`, `$replyto`,
`$row1['acctid']`, `$session['user']['acctid']`, `$to`, `addslashes($string)`, the `oldmail` date expression and
`join("','",$msg)`, all class unreachable) left the reviewed list in the same commit, as `SqlSweepTest` requires for a
value that is no longer interpolated. No other row changed, and the test is unchanged.

## Reviewed list change, 2026-10-24 (license and dead weight)

`paylog.php` was removed from `main` with the other dead weight Jim named (`UNNECESSARY-FILES-20261024.md`, "License and
dead weight"). Its one row (`$lock ? " FOR UPDATE" : ""`, class server) left the reviewed list in the same commit, as
`SqlSweepTest` requires for a value that is no longer interpolated. The five 410 stubs removed with it (`payment.php`,
`source.php`, `rawsql.php`, `logdnet.php` and `images/logdnet.php`) ran no SQL and had no row. No other row changed,
and the test is unchanged.

## Reviewed list change, 2026-10-24 (dead weight, round 2)

The historical web installer's stages that nothing loads were removed from `main` (`UNNECESSARY-FILES-20261024.md`,
"Dead weight, round 2"): `installer_stage_0.php` to `_5.php`, `_7.php` to `_10.php`, `installer_stage_default.php`
and `installer_functions.php`. Their eight rows, all class unreachable, left the reviewed list in the same commit, as
`SqlSweepTest` requires for a value that is no longer interpolated: `installer_functions.php`'s
`db_identifier($dbname)`; `installer_stage_0.php`'s `db_escape(httppost("password"))`, `db_escape(httppost("username"))`
and `md5(md5(stripslashes(httppost("password"))))`; `installer_stage_10.php`'s `$name`, `$pass` and `$su`; and
`installer_stage_9.php`'s `$tablename`. With them the unreachable class has no rows left. `installer_stage_6.php` stays
(`InstallerStage6Test` runs it) and has no row: its only SQL names a literal table. `installer.php` still answers 403.
`test_unbound_sql_files_are_not_endpoints_http` now asserts the removed files are absent and a request gets 404, as it
did for `lib/mail.php`. No other row changed, and `SqlSweepTest` is unchanged; with the rows still listed it fails
("Listed but no longer interpolated", the eight values above).

## Reviewed list change, 2026-10-29 (Phase 4 task 2 fix)

Task 2 (`ca4e660`) added `lib/upgrade.php` with three values put into SQL text, and none was on the list:
Modern core 40855211633 failed `SqlSweepTest` in every job ("Interpolated into SQL and not reviewed"). Each is
server-only, so each was reviewed onto the list rather than bound:

- `db_identifier(db_prefix('upgrade_steps'))`, two sites (`resurrection_upgrade_record()`, `resurrection_upgrade_state()`),
  and `db_identifier(db_prefix('modules'))`, one site (`resurrection_upgrade_state()`): literal table names through the
  configured prefix and `db_identifier()`, the class of the other fixed-table rows. The step ID and its time are bound.
- `implode(',', array_fill(0, count($versions), '?'))` (`resurrection_upgrade_state()`): one `?` per entry of
  `resurrection_bundled_module_versions()`, a literal array of the 24 bundled modules; the module names are bound
  (`array_keys($versions)`).

No request value reaches any of them: `resurrection_upgrade_state()` takes only the step IDs read from `upgrades/`, and
its callers are `common.php` (no arguments from the request), `scripts/upgrade.php` (command line only) and the tests.
The other task 2 files build no SQL by interpolation: `src/Upgrade/*` runs no SQL; `scripts/upgrade.php` calls only
`lib/upgrade.php` (and `scripts/` is outside the scan); `upgrades/` holds no step yet, and a step there will be scanned.

The local run missed it because `SqlInterpolationScanner::shippedFiles()` listed only files git tracks
(`git ls-files`), and `lib/upgrade.php` was still untracked when PHPUnit ran before the commit. It now also lists
untracked files that are not ignored (`--others --exclude-standard`), so a local `composer test` scans a new file before
it is committed. That only adds files: in CI, where every file is tracked, the list is the same. The test and its
matching are unchanged.

## Reviewed list change, 2026-11-06 (Phase 6 task 5b)

Task 5b's web setup page (`setup.php`, `lib/setup/`) put two fixed table names into SQL text, and `SqlSweepTest` failed
locally ("Interpolated into SQL and not reviewed") until they were reviewed onto the list:

- `db_identifier(db_prefix('faillog'))`, two sites in `lib/setup/guard.php` (`resurrection_setup_blocked()`,
  `resurrection_setup_failure()`): the failed-attempt count and record in upgrade mode. The fixed words
  (`setup_invalid_token`, `setup_invalid_credentials`), the IP, the token file's key and the times are bound.
- `db_identifier(db_prefix('settings'))`, two sites in `lib/setup/token.php` (`resurrection_setup_used_tokens()`,
  `resurrection_setup_record_used()`): the used tokens' keys. The setting name and its value are bound.

Both are literal table names through the configured prefix and `db_identifier()`, the class of the other fixed-table
rows; no request value reaches the SQL text. The scan also flagged a user-facing sentence in `lib/setup/page.php` that
began with the word "Delete" followed by a path; it is not SQL, so the sentence was reworded ("PHP could not delete
...") rather than listed. The test and its matching are unchanged.

## Reviewed list change, 2026-11-12 (Phase 6 task 13a)

Task 13a's account mail (`lib/account_mail.php`) and its upgrade step (`upgrades/0001-account-mail.php`, the first real
step, which the scan covers as the 2026-10-29 entry said it would) put fixed table names, fixed predicates and
placeholder lists into SQL text, and `SqlSweepTest` failed locally ("Interpolated into SQL and not reviewed") until they
were reviewed onto the list:

- Fixed table names through the configured prefix and `db_identifier()`: `account_tokens`, `account_mail_log`,
  `accounts`, `settings` and `gamelog` in the library; `account_tokens`, `account_mail_log` and `accounts` in the step.
  `$tokens` and `$log` hold two of them.
- `implode(' AND ', $where)`: the limit count's predicates, each a fixed string chosen by the constant limit row. Every
  value (the window's start, the purposes, the requester key, the address key, the account ID) is bound.
- Two placeholder lists, one per purpose of a fixed list; the purposes are bound.
- `$tail`: the step's fixed table options, literal in the step file.

No request value reaches the SQL text. The token itself never reaches SQL: only its SHA-256 hash, bound, after the
format check. The test and its matching are unchanged.

## Reviewed list change, 2026-11-12 (Phase 6 task 13b)

Task 13b's password recovery (`lib/account_recovery.php`) puts fixed table names and one fixed column list into SQL
text, and `SqlSweepTest` failed locally ("Interpolated into SQL and not reviewed") until they were reviewed onto the
list:

- Fixed table names through the configured prefix and `db_identifier()`: `accounts`, `account_tokens` and `bans`.
  `$accounts` holds the first.
- `$columns`: the recovery lookup's column list, a literal in the function.
- The lookup's `LIMIT` is the constant `RESURRECTION_ACCOUNT_RECOVERY_ACCOUNTS` (5), which the scan does not flag.

No request value reaches the SQL text: the login or address typed on the forgot-password page, the token's hash, the
times and the account IDs are bound. The test and its matching are unchanged.

## Reviewed list change, 2026-11-13 (Phase 6 task 13c)

Task 13c's email verification and email change (`lib/account_verify.php`, `lib/prefs_email.php`) and the expiration
warning's verified-only rule (`lib/char_expiration.php`, F3) put fixed table names, one placeholder list and one fixed
condition into SQL text, and `SqlSweepTest` failed locally ("Interpolated into SQL and not reviewed") until they were
reviewed onto the list:

- Fixed table names through the configured prefix and `db_identifier()`: `accounts` and `account_tokens`. `$accounts`
  and `$tokens` hold them.
- One `?` per purpose for the fixed purpose lists the code passes when it retires an account's live tokens.
- `$verified`: `AND emailverified<>'' AND LOWER(emailverified)=LOWER(emailaddress)`, a literal, or empty while account
  mail is off.

No request value reaches the SQL text: the addresses, the password check's account, the tokens' hashes, the times and
the account IDs are bound. The test and its matching are unchanged.

## Reviewed list change, 2026-11-14 (Phase 6 task 18's fix)

Task 18's fix adds upgrade step `upgrades/0002-signin-limits.php`, which puts one fixed table name into SQL text, and
`SqlSweepTest` failed locally ("Interpolated into SQL and not reviewed") until it was reviewed onto the list:

- A fixed table name through the configured prefix and `db_identifier()`: `settings`, at its two sites (the lookup of
  each row and the insert of a missing one).

No request value reaches the SQL text: the three setting names and their default values are literals in the step,
and they are bound. The test and its matching are unchanged.

## Reviewed list change, 2026-11-16 (Phase 6 task 20)

Task 20 adds upgrade step `upgrades/0003-utf8-seed-text.php` (R9), which puts three fixed table names into SQL text,
and `SqlSweepTest` failed locally ("Interpolated into SQL and not reviewed") until they were reviewed onto the list:

- A fixed table name through the configured prefix and `db_identifier()`: `masters`, `settings` and `nastywords`, one
  site each (an UPDATE of one seed row, only where it still holds the broken value).

No request value reaches the SQL text: the old and new values are literals in the step, and they are bound. The test
and its matching are unchanged.

## Reviewed list change, 2026-11-30 (Maintenance task 2)

Maintenance task 2 adds upgrade step `upgrades/0004-anonymous-form-secret.php`, which puts one fixed table name into
SQL text, and `SqlSweepTest` failed locally ("Interpolated into SQL and not reviewed") until it was reviewed onto the
list:

- A fixed table name through the configured prefix and `db_identifier()`: `settings`, at its two sites (the lookup of
  the `anon_form_secret` row and the insert, or replacement, of the secret).

No request value reaches the SQL text: the setting name is a literal in the step and the secret is made there by
`random_bytes()`, and both are bound. The game's own read of the secret (`lib/web_security.php`) uses `db_prefix()` of
the literal table name, which the test accepts by rule. The test and its matching are unchanged.

## Reviewed list change, 2026-11-30 (Maintenance task 4)

Maintenance task 4 (the limits on sign-ups, comments and player mail) moves the account mail limit's WHERE clause into
its own function, `resurrection_account_mail_limit_rows()`, so that the limit's count and the new wait (how long until
the sign-up limit lets one more through) read the same rows, and adds upgrade step `upgrades/0005-abuse-limits.php`.
`SqlSweepTest` failed locally ("Interpolated into SQL and not reviewed": `lib/account_mail.php` `$where`, and the step's
two table names) until they were reviewed onto the list:

- `$where` in `lib/account_mail.php`, at two sites (the count and the wait): the same fixed predicates that
  `implode(' AND ', $where)` held before, now joined in the function that returns them with their parameters. The
  `implode(' AND ', $where)` row is removed, since that expression is no longer in SQL text.
- `db_identifier(db_prefix('account_mail_log'))` in `lib/account_mail.php`: one more site, the wait's lookup of the
  dates of the rows that count (4 sites, was 3).
- Fixed table names through the configured prefix and `db_identifier()` in the step: `settings` at its two sites (the
  lookup of each limit row and the insert of a missing one) and `mail` at its two sites (adding the index, or replacing
  one of that name that holds other columns).

No request value reaches the SQL text: the window's start, the purposes, the requester key, the address key and the
account ID are bound as before, and the step's setting names and default values are literals in the step, bound. The
comment and mail limits (`lib/abuse_limits.php`) bind every value and use `db_prefix()` of literal table names, which
the test accepts by rule. The test and its matching are unchanged.

## Reviewed list change, 2026-12-01 (Maintenance task 5)

Maintenance task 5 (Jim's decision J6) makes deleting a character remove or anonymize the rows about the account that
1.1.2's cleanup left behind (`lib/charcleanup.php`), and adds upgrade step `upgrades/0006-plain-login-banner.php` (J7).
`SqlSweepTest` failed locally ("Interpolated into SQL and not reviewed": nine values in `lib/charcleanup.php` and the
step's table name) until they were reviewed onto the list:

- `lib/charcleanup.php`: two helpers, `resurrection_char_cleanup_keys()` (a non-locking read of the primary keys that
  match a condition) and `resurrection_char_cleanup_by_key()` (the change by those keys, at most 500 at a time, with the
  condition repeated). Their table, key column, statement head and condition are fixed strings from their callers in the
  same file and from the constant `RESURRECTION_DELETED_AUTHORSHIP` (`$statement`, `$where`, `db_prefix($table)`,
  `db_identifier($key)`, the chunk's placeholders), and the authorship loops put a fixed column name into the SET clause
  (`$column`). The account mail log's two statements put a fixed table name and a fixed condition with one placeholder
  per purpose of a constant into SQL text (`db_identifier(db_prefix('account_mail_log'))`, `$in`, the purposes'
  placeholders).
- The step: `$settings`, the fixed table name through the configured prefix and `db_identifier()`, at its three sites
  (the lookup of the `loginbanner` row, the insert of a missing one, the byte-for-byte replacement of 1.1.2's default).

No request value reaches the SQL text: the account ID, login and name come from the account row the deletion locked,
the placeholder and the banners are literals in the code, and every one of them is bound. The new daily cleanups
(`lib/retention.php`) bind their dates and use `db_prefix()` of literal table names, which the test accepts by rule. The
test and its matching are unchanged.

## Reviewed list change, 2026-12-01 (Maintenance task 6)

Maintenance task 6's SMTP client (`src/Mail/SmtpClient.php`) writes the envelope command `MAIL FROM:<...>` to the mail
server, and `SqlSweepTest` failed in the local PHPUnit run before the commit ("Interpolated into SQL and not reviewed":
`src/Mail/SmtpClient.php`, `$from`): the scanner reads the command's upper-case `FROM` as an SQL clause. It is not SQL,
and nothing in `src/Mail/` runs a query. It is reviewed onto the list with the class "not SQL", as the `Content-Type`
header's `charset=` and the escaped `id` attribute are, rather than written another way to pass the scan. The
`RCPT TO:<...>` command is not flagged (`TO` is not one of the scan's clause words). The test and its matching are
unchanged.

## Reviewed list change, 2026-12-01 (Maintenance task 7)

Maintenance task 7 (the update check) adds upgrade step `upgrades/0007-update-check.php`, and `SqlSweepTest` failed in
the local PHPUnit run before the commit ("Interpolated into SQL and not reviewed": `upgrades/0007-update-check.php`,
`db_identifier(db_prefix('settings'))`) until it was reviewed onto the list: the fixed table name through the configured
prefix and `db_identifier()`, at the step's two sites (the lookup of the `update_check` row and the insert of a missing
one). No request value reaches the SQL text: the setting name and its value are literals in the step, bound. The check
itself (`lib/update_check.php`, `src/Update/`) runs no query of its own; it stores its record with `savesetting()`. The
test and its matching are unchanged.

## Reviewed list change, 2026-12-02 (Maintenance task 11)

Maintenance task 11 (Game Settings) adds `lib/game_settings.php` and upgrade step `upgrades/0008-game-settings-cleanup.php`,
and `SqlSweepTest` failed in the local PHPUnit run before the commit ("Interpolated into SQL and not reviewed":
`lib/game_settings.php` `$rules` and `$where`, and `upgrades/0008-game-settings-cleanup.php` `$settings`). `$where`, one
of three fixed predicates chosen by the setting's key, was written out instead: each of the three counts is now one
literal query with its values bound. `$rules` is reviewed onto the list as `lib/char_expiration.php`'s is: the fixed
predicates of `resurrection_expire_rules()`, with every date bound, for the confirmation page's count of the accounts the
next account expiry would delete (read only). `$settings` in step 0008 is the fixed table name through the configured
prefix and `db_identifier()`, at the step's seven sites; the setting names are literals or bound, and the old
`serverlanguages` list is bound. No request value reaches the SQL text of either file: the confirmation page's counts
take their numbers from the submitted values only after `SettingDescriptor::patch()` has checked them, and bind them. The
test and its matching are unchanged.

## Reviewed list change, 2026-12-02 (Maintenance task 12)

Maintenance task 12 (Game Settings follow-ups) bounds `oldmail` and adds upgrade step
`upgrades/0009-instantexp-stored-as-shown.php`, and `SqlSweepTest` failed in the local PHPUnit run before the commit
("Interpolated into SQL and not reviewed": `lib/configuration_descriptors.php` `$bounded('oldmail')`, and
`upgrades/0009-instantexp-stored-as-shown.php` `db_identifier(db_prefix('settings'))`). The first is not SQL: `oldmail`'s
declaration in Game Settings' layout now ends with its bounds, `$bounded('oldmail')` (`int,1,3650` from
`resurrection_bounded_settings()`), after the label task 11 gave it, "Delete player mail older than this many days", whose
first word the scan reads as an SQL statement. It is reviewed onto the list with the class "not SQL", as
`src/Mail/SmtpClient.php`'s `$from` is; the label is unchanged. The second is the fixed table name through the configured
prefix and `db_identifier()`, at the step's one site, an UPDATE whose setting name and values are literals. No request
value reaches the SQL text of either file. The test and its matching are unchanged.

## Reviewed list change, 2026-12-03 (Maintenance task 17)

Maintenance task 17 (Game and Records) rewrites the Game log's query and Modules' lists, and `SqlSweepTest` failed in the
local PHPUnit run before the commit ("Interpolated into SQL and not reviewed": `gamelog.php` `$where`,
`lib/gamelog_view.php` `$where` and `implode(' AND ', $terms)`, `lib/module_manager.php` `db_prefix($table)`, and
`modules.php`'s two `ASC`/`DESC` choices). The Game log's category, find and date range are checked by
`resurrection_game_log_filters()` (400 otherwise) and bound; the SQL text holds only the fixed terms with their
placeholders, and the page's offset and size are bound in the `LIMIT` (1.1.2 pasted `cat` into the `WHERE` and `start`
into the `LIMIT`). `gamelog.php`'s `$sqlcat` is gone with the old query. Uninstall's question counts the table a bundled
module's own uninstall step drops, a name from a fixed list, now through `db_identifier()` (`db_identifier(db_prefix($table))`).
Modules' installed list sorts by category by default, A to Z first, so its direction is one more fixed `ASC`/`DESC`
choice; the category list's spacing changed (`$order ? "ASC" : "DESC"`), and `db_identifier($sortby)` has two sites. No
request value reaches the SQL text of any of these files. Stats' referers list now binds each referrer's `acctid`, so
`stats.php` `$row['acctid']` is off the list. The test and its matching are unchanged.

## Reviewed list change, 2026-12-04 (Maintenance task 19)

Maintenance task 19 (the sender name in mail) adds upgrade step `upgrades/0010-mail-from-name.php`, and `SqlSweepTest`
failed in the local PHPUnit run before the commit ("Interpolated into SQL and not reviewed":
`upgrades/0010-mail-from-name.php` `db_identifier(db_prefix('settings'))`). It is the fixed table name through the
configured prefix and `db_identifier()`, at the step's two sites, as in step 0007: a SELECT that looks for the
`mailfromname` row and an INSERT that adds it when it is missing, both with the setting name and the value bound. No
request value reaches the SQL text. The test and its matching are unchanged.

## Reviewed list change, 2026-12-08 (Maintenance task 35)

Maintenance task 35 (the source code address) adds upgrade step `upgrades/0011-own-source-url.php`, and `SqlSweepTest`
failed in the local PHPUnit run before the commit ("Interpolated into SQL and not reviewed":
`upgrades/0011-own-source-url.php` `$settings`). It is `db_identifier(db_prefix('settings'))`, the fixed table name
through the configured prefix, at the step's three sites, as in step 0006. They are a SELECT that looks for the `sourceurl` row,
an INSERT that adds it when it is missing, and an UPDATE that replaces Resurrection's old address only where it is
stored byte for byte. Both addresses are bound. No request value reaches the SQL text. The test and its matching are
unchanged.

## Reviewed list change, 2026-12-08 (Maintenance task 44)

Maintenance task 44 (the newspaper) adds upgrade step `upgrades/0012-newspaper.php`, and `SqlSweepTest` failed in the
local PHPUnit run before the commit ("Interpolated into SQL and not reviewed": `upgrades/0012-newspaper.php` `$news`
and `db_identifier(db_prefix('settings'))`). `$news` is `db_identifier(db_prefix('news'))`, the fixed table name through
the configured prefix, at the step's four sites. They are SHOW COLUMNS and SHOW INDEX, and the two ALTER TABLEs that add the
`newstime` column and index when missing (the definitions are written out in the step). The settings table's name is
the same, at a SELECT that looks for the `newspapername` row and an INSERT that adds it, both with the setting name and
value bound. No request value reaches the SQL text. The test and its matching are unchanged.

## Reviewed list change, 2026-12-10 (Maintenance task 57)

Maintenance task 57 (the compatible module list's download, issue #20) adds `lib/compatible_list_update.php` and upgrade
step `upgrades/0013-compatible-list.php`, and `SqlSweepTest` failed in the local PHPUnit run before the commit
("Interpolated into SQL and not reviewed"). Each site is `db_identifier(db_prefix(...))` of a fixed table name. They are the
download's SELECT of its kept row and its REPLACE of that row in `compatible_list`, and the step's CREATE TABLE (the
definition written out) and its SELECT and INSERT of the `modlist_update` settings row. Every value is bound. No request
value reaches the SQL text. The test and its matching are unchanged.

## Reviewed list change, 2026-12-11 (Maintenance task 67)

Maintenance task 67 (the Privacy Policy, issue #18) adds upgrade step `upgrades/0014-game-texts.php`, and
`SqlSweepTest` failed in the local PHPUnit run before the commit ("Interpolated into SQL and not reviewed":
`upgrades/0014-game-texts.php` `db_identifier(db_prefix('game_texts'))`). The site is the step's CREATE TABLE of the
fixed table name, its definition written out. No value is interpolated and no request value reaches the SQL text. The
policy's own queries in `lib/privacy_policy.php` bind the row's name and text. The test and its matching are unchanged.

## Reviewed list change, 2026-12-13 (Maintenance task 74)

Maintenance task 74 (the install in parts, issue #101) made two new sites, and `SqlSweepTest` failed in the full run
before the commit ("Interpolated into SQL and not reviewed"). The first is `lib/installer/bundled_modules.php`
`db_prefix($table)`. A bundled module's install, which is safe to run again, first deletes its rows from each module
table. The table names are the fixed list `RESURRECTION_INSTALL_MODULE_TABLES` and the module's name is bound. The
second is `lib/installer/fresh_install.php` `db_identifier(db_prefix('creatures'))`. Before the seed's last statement
(`ALTER TABLE creatures DROP oldcreatureexp`) runs again, the install reads the table's columns. A third site of
`db_identifier(db_prefix('settings'))` in the same file counts the settings table's rows, because an install stopped
before writing its marker left it empty, and the database still counts as empty. No request value reaches the SQL text. The test and its matching are
unchanged.

## Reviewed list change, 2026-12-14 (Maintenance task 88)

Maintenance task 88 (forest events with fewer long dry streaks, issue #36) adds upgrade step
`upgrades/0015-forest-event-streak.php`, and `SqlSweepTest` failed in the local PHPUnit run before the commit
("Interpolated into SQL and not reviewed": `upgrades/0015-forest-event-streak.php` `db_identifier(db_prefix('accounts'))`
and `db_identifier(db_prefix('settings'))`). Both are fixed table names. The sites are the step's SHOW COLUMNS and ALTER TABLE of
`accounts` (the column's definition written out) and its SELECT and INSERT of the two `settings` rows, with every value bound.
No request value reaches the SQL text. The count's own storage, in `lib/forest_encounter.php`, goes through `saveuser()`'s
bound update. The test and its matching are unchanged.

## Reviewed list change, 2026-12-15 (Maintenance task 97)

Maintenance task 97 (the dragon kill chronicle, issue #43) adds upgrade step `upgrades/0016-dragon-chronicle.php`, whose
`CREATE TABLE` names the table through `db_identifier(db_prefix('dragon_chronicle'))`. It is the fixed table name, with the
definition written out and no value interpolated. The chronicle's own queries in `lib/dragon_chronicle.php`,
`bio.php`, `hof.php` and `lib/charcleanup.php` bind every value. The test and its matching are unchanged.

## Reviewed list change, 2026-12-18 (Maintenance task 112)

Maintenance task 112 (each forest search has its own odds, issue #35) adds upgrade step
`upgrades/0017-forest-search-odds.php`, and `SqlSweepTest` failed in the local PHPUnit run before the commit
("Interpolated into SQL and not reviewed": `db_identifier(db_prefix('settings'))`). It is the fixed table name, at the
step's SELECT and INSERT of the twelve `settings` rows, with every value bound. No request value reaches the SQL text. The
test and its matching are unchanged.

## Reviewed list change, 2026-12-21 (Maintenance task 137)

Maintenance task 137 (the Game List, issue #163) adds `lib/game_list.php` and upgrade step
`upgrades/0023-game-list.php`, and `SqlSweepTest` failed in the local PHPUnit run before the commit ("Interpolated
into SQL and not reviewed"). Every new site is `db_identifier()` of a fixed table name (`settings`, `game_texts`,
`accounts`), or the placeholders for the fixed list of settings the listing reads. No value is interpolated, and no
request value reaches the SQL text. The description, the setting names, the list's address and the time are all bound.
The test and its matching are unchanged.

## Reviewed list change, 2026-12-23 (Maintenance task 148)

Maintenance task 148 (the maintenance switch, issue #230) adds `lib/maintenance_switch.php` and upgrade step
`upgrades/0024-maintenance-switch.php`, and `SqlSweepTest` failed in the local PHPUnit run for the step's two queries.
Both use `db_identifier()` of the fixed table name `settings`, with the setting's name and value bound. The library's
queries on the `game_texts` table put only `db_prefix()` of a fixed name in the text and bind the row's name and the
message, as `lib/privacy_policy.php` does. No request value reaches the SQL text. The test and its matching are unchanged.

## Reviewed list change, 2026-12-27 (Maintenance task 161)

Maintenance task 161 (downloading enhanced modules, issue #21) adds upgrade step `upgrades/0028-module-download.php`, and
`SqlSweepTest` failed in the local full run for the step's two queries. Both use `db_identifier()` of the fixed table name
`settings`, with the setting's name and value bound, as steps 0026 and 0027 do. No request value reaches the SQL text.
The test and its matching are unchanged.

## Reviewed list change, 2026-12-30 (Maintenance task 168)

Maintenance task 168 (the bard and the lovers become part of the inn, issue #281) moves `modules/sethsong.php` and
`modules/lovers.php` into `lib/inn_bard.php`, `lib/inn_lovers.php` and `lib/inn/`, adds upgrade step
`upgrades/0030-inn-bard-and-lovers.php`, and `SqlSweepTest` failed in the local full run. The rows of the two deleted
modules are gone from the list. The bard's library puts a fixed run of `?` marks and the game's own random number in its
SQL text, as the module did, and the step puts `db_identifier()` of fixed table names, with every value bound. No request
value reaches the SQL text. The test and its matching are unchanged.

## Reviewed list change, 2026-12-31 (Maintenance task 171)

Maintenance task 171 (Mystical Powers becomes the game's own, issue #281) adds upgrade step
`upgrades/0031-mystical-powers-core.php`, and `SqlSweepTest` failed in the local run. The step puts `db_identifier()` of
fixed table and column names in its SQL, with every value bound or a literal of the step's own, and the new day's
specialty page puts a fixed run of `?` marks in its SQL text, one per module that declares a specialty, with the module
names bound. No request value reaches the SQL text. The module's own row (`modules/specialtymysticpower.php`, `$specialty`)
is gone from the list with the module. The test and its matching are unchanged.
