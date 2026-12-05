# Maintenance task 3: the gap list for public hosting

2026-11-30. Read-only: no commit, no push, no file in the repository changed. Checked against `main` at
`5632ba02a24aa06d4db4961e572b69d1185dbe37` (Maintenance task 2). Its CI runs, read once for this list and not recorded
as acceptance here: Modern core 46497760172, all 14 jobs SUCCESS (both legs: `checks`, five `http` shards, `result`);
Baseline integrity 46497760379 SUCCESS.

Facts about the code and the documents only. Where a law may apply, this list says it is a question for a lawyer and
which facts from the game a lawyer would need. It gives no legal conclusion. The operator rows describe what any host
needs, not the state of any particular server.

How it was checked: `git grep` over the tree for every wording of the restriction; the named documents read in full
(the security record, the host guide, both release notes, the changes ledger's open rows, `SECURITY.md`, `ROADMAP.md`)
and every record's "Found, not changed" section from Phase 6 and the maintenance tasks; each claimed control looked up
in the code; every test the security record cites (174 `file::test` references in its current rows) checked to exist
by name; the schema (`lib/all_tables.php`, `upgrades/0001-account-mail.php`) read for personal data; the daily
maintenance (`lib/newday/newday_runonce.php`) and the deletion path (`lib/charcleanup.php`) read for retention.
Nothing was run against a server; no scan, no test against anything but the repository.

---

## 1. Every statement of the restriction (DO 1)

### What `public_game_hosting_approved` does

It is a statement only. No PHP file reads `project.json` (`git grep project.json -- '*.php'` finds only a comment in
`src/Version.php:7`). The one code that reads the flag is the project's own validator, which requires it to stay false:

- `scripts/validate-project.py:42`: `require(meta['public_game_hosting_approved'] is False and meta['commercial_use_approved'] is False, 'Foundation approval flags must remain false')`

`project.json` is on the host guide's "Do not upload" list (`docs/HOST-GUIDE.md:124`) and its "Refused" list
(`docs/HOST-GUIDE.md:164`), so it is not in the release package's `upload/` and a hosted game never sees it. Flipping
it changes nothing the game does; it would fail `validate-project.py` (both CI workflows run it) until line 42 changes.
`commercial_use_approved` is the same: a statement, read only by that line. The core's license restricts commercial
use whatever the flag says (`NOTICE:24-27` quotes section 4(c)).

The game itself shows players no restriction. The nearest thing a player sees is 1.1.2's default login banner, "*BETA*
This is a BETA of this website, things are likely to change now and again, as it is under active development *BETA*"
(`lib/installer/installer_default_settings.php:56`, shown by `home.php:119`), which an operator changes in Game
Settings.

### The statements, file by file

Living documents and code (these change if Jim lifts the restriction):

| Where | Exact wording |
|---|---|
| `project.json:9` | `"public_game_hosting_approved": false,` |
| `project.json:10` | `"commercial_use_approved": false,` |
| `scripts/validate-project.py:42` | quoted above |
| `README.md:4` | "made to run on today's PHP and databases and fit to host again" (a positive claim; see section 3) |
| `README.md:109-111` | "**Not certified for public game hosting.** The project's public hosting gates are not all met. Those the code does not meet, such as abuse controls beyond sign-in throttling, production TLS, monitoring and an independent review, belong to whoever runs a public server ([security status](docs/SECURITY-STATUS.md))." |
| `SECURITY.md:3-4` | "**NOT CERTIFIED FOR PUBLIC GAME HOSTING.** Resurrection has had no independent security review, and the project's public hosting gates are not all met (below)." |
| `SECURITY.md:36-39` | "**What is already recorded as open**: the unticked gates below, and the "Left over" column of the security status record." (scope) |
| `SECURITY.md:41-49` | "## Public hosting status" ... "Open: abuse controls beyond sign-in, production TLS and session settings checked on a real host, isolation and least privilege on that host, a tested restore, monitoring, a supervised scheduler and an independent security review. `project.json` keeps `public_game_hosting_approved` at `false`." |
| `docs/SECURITY-STATUS.md:3-5` | "**NOT CERTIFIED FOR PUBLIC GAME HOSTING.** The project's public hosting gates (below) are not all met, and `project.json` keeps `public_game_hosting_approved` at `false`. Resurrection is a showcase project, finished at `1.0.0`: the gates it does not meet belong to whoever runs a public server (`HOST-GUIDE.md`, at its start)." |
| `docs/SECURITY-STATUS.md:56-93` | "## Public hosting gates" ... "All must be ticked, and Jim must decide, before `public_game_hosting_approved` changes." ... seven ticked, seven open (section 2) |
| `docs/SECURITY-STATUS.md:176-178` | "**The public hosting gates** (`ROADMAP.md`, "Public hosting"): abuse controls beyond sign-in throttling, production TLS, proxy and session configuration on a real host, isolation and least privilege, a restore drill, monitoring, and an independent security review. Public-hosting verdict: still **NO** (`project.json`: `public_game_hosting_approved` is `false`)." (inside "History (as recorded)", which the record keeps as written) |
| `ROADMAP.md:487-489` | "### Public hosting" / "Public hosting is not approved. It has its own gates: modern account recovery and email verification (met in the code by S11 ...), abuse controls (sign-in throttling met in the code by task 18; limits on account creation and posting floods are the operator's), production TLS/proxy/session configuration, internal-file protection, isolation and least privilege, backup and restore testing, monitoring, and independent review. Release readiness does not equal hosting. Since Jim's decision of 2026-11-13, the gates the code does not meet belong to whoever runs a public server (`docs/HOST-GUIDE.md`, at its top)." |
| `docs/HOST-GUIDE.md:19-22` | "**Public hosting is yours to decide.** Resurrection is a showcase project, finished at `1.0.0` (after it, bug fixes only). The project's public hosting gates that the code does not meet belong to whoever runs a public server: abuse controls beyond the game's sign-in limits (section 6), production TLS, proxy and session settings, keeping internal files private, isolation and least privilege, tested backups and restores, monitoring, and an independent review. They are listed in `ROADMAP.md`, "Public hosting"." |
| `docs/HOST-GUIDE.md:355-356` | "Limits on account creation and on posting are not the game's: a public server needs its own (see the top of this guide)." |
| `docs/RELEASE-NOTES-1.0.0.md:11` | "made to run on today's PHP and databases and fit to host again" |
| `docs/RELEASE-NOTES-1.0.0.md:115-116` | "**Abuse controls beyond sign-in throttling are the operator's:** no limit on posting floods; account creation is limited only while sign-ups must confirm their address (5 an hour from one network address)." |
| `docs/RELEASE-NOTES-1.0.0.md:139-142` | "**Not certified for public game hosting.** No independent security review has been done, and the project's public hosting gates are not all met; `project.json` keeps `public_game_hosting_approved` at `false`. The gates the code does not meet, such as abuse controls beyond sign-in throttling, production TLS, monitoring and an independent review, belong to whoever runs a public server (the host guide, at its top)." (also the GitHub release body of `v1.0.0`, which the release cut workflow takes from this file, `.github/workflows/release-cut.yml:137-140`) |
| `docs/RELEASE-NOTES-1.0.1.md:50` | "Carried from `1.0.0` (its notes, "Known issues"), all still true." The 1.0.1 draft has no "Status" section, so it does not itself say "not certified" (section 3, D5) |
| `docs/MODERN-INSTALLATION.md:7` | "**Local use only, not for hosting.** ... Public hosting is not approved and has its own gates (`ROADMAP.md`, "Public hosting")." |
| `docs/MODERN-INSTALLATION.md:163` | "A successful install does not approve public hosting." |
| `docs/RC-CUT-CHECKLIST.md:161-162` | "`README.md` and `SECURITY.md`: their "`main` is `1.0.0-dev`" lines to the new version, still saying it is a test build (or, for a release, the release) and not certified for public hosting." |
| `docs/RC-CUT-CHECKLIST.md:231-232` | The `1.0.0` tag message, "exactly" (the release cut workflow takes the first fenced block of section 3): "The first release of Resurrection. It has had no independent security review, and it is not certified for public game hosting." |
| `scripts/build-release-package.py:137-139` | `INSTALL.txt` for a test build: "A test build: a candidate for hosts and players to try. It is not the release, it has had no independent security review, and it is not certified for public game hosting."; for a release: "A release of Legend of the Green Dragon - Resurrection." (no restriction line; `docs/PHASE6-TASK33-1.0.0-VERSION-20261121.md:524-530` recorded it, "Found, not changed") |
| `docs/package/INSTALL.txt:2` | `@BUILD@`, the marker the line above fills |
| `tests/tooling/test_release_package.py:108-110` | for an `-rc.` version: `assertIn('A test build', text)` and `assertIn('not certified for public game hosting', text)` |
| `local/compose.yaml:4` | "# only on 127.0.0.1. Public hosting is not approved (ROADMAP.md, "Public hosting")." |
| `CLAUDE.md:67` | Hard exclusion for sessions: "Deploy, release, tag, or publicly host" |
| `CLAUDE.md:234` | the living-record rule for `SECURITY-STATUS.md` "with the public hosting gates as a checklist" |
| `CLAUDE.md:275` | report item "11. Phase / public hosting verdicts" |

Records (kept as written; a lift appends, never rewrites): the tag messages of `v1.0.0-rc.1` to `-rc.5` in
`docs/RC-CUT-CHECKLIST.md:258, 284, 310, 336, 361` ("... it has had no independent security review, and it is not
certified for public game hosting."); `docs/RELEASE-NOTES-1.0.0-rc.1.md` to `-rc.5.md` (2 or 3 lines each);
`docs/CHANGES-FROM-1.1.2.md:356` (the host guide's hosting note row); `docs/BUNDLED-MODULE-CERTIFICATION.md:7` ("PASS
covers the named module in supported bundled use, not arbitrary core/editor routes or public hosting.");
`docs/CORE-ROUTE-SECURITY.md` (10 lines), the Phase 1 to 3 checkpoints (31, 3, 3, 2 lines) and about 15 Phase 3
authority records (one "public hosting NO" verdict line each); `docs/LEGAL-REVIEW-PACKET-20261107.md`;
`lab/historical-1.1.2/README.md` and `RUNTIME-INVESTIGATION.md` (about the historical source, which must never be
hosted, whatever is decided). The `v1.0.0` tag object and its GitHub release are published and do not change.

---

## 2. Every gate and open item, with its real status (DO 2 and 3)

### The gates in `docs/SECURITY-STATUS.md:68-93`

| Gate | Record says | Checked in the code and tests |
|---|---|---|
| Every state change a POST with CSRF, authorized on the server, 0 OPEN routes | ticked | Done. `docs/ROUTE-INVENTORY-20261022.md:36-44`: 102 CLOSED, 3 DISABLED, 72 READ-ONLY, 0 OPEN, 177 in all (the row statuses add up to those counts); `test_route_inventory.py::test_every_page_op_and_module_route_is_inventoried` and `::test_rows_have_a_status_and_the_counts_add_up` exist; `setup.php`, `webcron.php` and the six `account.php` entries are in it (lines 52-57, 161, 194). Left over by design: `addnav()` links are allow-listed, not CSRF; `superuser.php?op=keepalive` is a GET (`SECURITY-STATUS.md:40`). |
| Every request value bound in SQL | ticked | Done. `SqlSweepTest.php` (three tests) exists. |
| No `eval()` | ticked | Done. `git grep` finds no `eval(`, `create_function` or `assert($...)` in shipped PHP. |
| Bundled module hooks and daily maintenance certified | ticked | Done for the 24 (`ModuleCertificationTest.php::testEveryBundledLifecycleAndMetadataRoundTrip`). Only bundled modules install (`resurrection_module_bundled()`). |
| Security headers and an enforced CSP | ticked | Done. `src/Http/SecurityHeaders.php:19-22` (`POLICY`, `DEFAULT_MODE = 'enforce'`); installer default `csp_mode` `enforce` (`lib/installer/installer_default_settings.php:109`). An administrator can set report-only or off. No HSTS (see the TLS gate). |
| Internal-file and private configuration denial in the code, with sample server rules | ticked | Done in the code (`EntryGuardTest.php`, two tests; `test_operator_pages.py::test_internal_files_answer_a_direct_request_with_an_empty_404`). The server rules are samples, none active (Jim, 2026-11-07). |
| Modern account recovery and email verification (S11) | ticked | Done in the code (`MailRecoveryTest.php`, `MailVerificationTest.php`, `test_account_recovery_http.py`, `test_account_verification_http.py` exist). Off after install; works only once the host proves mail arrives. Not verified on a real host's mail system (`SECURITY-STATUS.md:52`, last column). |
| Abuse controls | open | Partly. Sign-in throttling done (`lib/signin_throttle.php`; `SignInThrottleTest.php`, `test_signin_throttle_http.py`). Sign-ups limited only while `requirevalidemail` is on (`create.php:33, 52`). More flood control exists than the documents say (section 3, D3): commentary, petitions, mail. No time-based limit on posting or mail; no CAPTCHA. |
| Production TLS, proxy and session configuration on a real host, with HSTS and the server rules active | open | Open. The code: Secure cookies only when `HTTPS` is `on` (`lib/web_security.php:237`; `common.php:372` for `lgi`); only `setup.php` refuses plain HTTP; the game's pages answer over HTTP; no HSTS anywhere, and neither the host guide nor the sample rules mention it (D2). |
| Isolation and least privilege | open | Open (host). The host guide asks for a database user "allowed only on that database" (`HOST-GUIDE.md:35-36`) and private session and config files; it does not name the privileges the game needs (D10). |
| Backup and restore tested by a restore drill | open | Open (host). Steps in `HOST-GUIDE.md` section 10. Local play's `backup` and `restore` ran end to end in Phase 6 task 1 (`PHASE6-RC-READINESS-20261106.md:64, 118`); no drill on a host recorded. |
| Monitoring | open | Open. Nothing in the project. Game Settings' "Last maintenance" status line is the one health signal. |
| A supervised scheduler for maintenance | open | Open (host). `cron.php` and `webcron.php` exist and are tested; the project installs no scheduler. |
| An independent security review | open | Open. None. |

### The other written open items

| Item | Source | Checked |
|---|---|---|
| Mail is `mail()` only, best effort | `RELEASE-NOTES-1.0.0.md:96-98`; `SECURITY-STATUS.md:52`; `HOST-GUIDE.md:14-17` | True: `lib/systemmail.php` is the one `mail()` call. |
| A mail link's token in the web server's access log | `RELEASE-NOTES-1.0.0.md:99-101`; `HOST-GUIDE.md:559-563` | True; the host keeps access logs private. |
| A session for any session cookie, even a made-up one | `SECURITY-STATUS.md:39`; `MAINT2-20261130.md:351-353` | True (strict mode makes a new ID and a file). |
| A visitor's form token bound to the visit's cookie | `RELEASE-NOTES-1.0.1.md:52-55`; `SECURITY-STATUS.md:40` | True; the host does not share the domain. |
| Behind a proxy every visitor shares one address's limits | `SECURITY-STATUS.md:41, 52`; `HOST-GUIDE.md:349-355` | True: the limits key on `REMOTE_ADDR` only. |
| A name can be held from every address by 50 failures an hour | `SECURITY-STATUS.md:41` | True, by design (`signin_fail_account`, 20 to 1000). |
| Output escaping has no static check for `rawoutput()` | `SECURITY-STATUS.md:49` (LIMITED) | True. |
| Installed module code is trusted PHP | `SECURITY-STATUS.md:53`; `RELEASE-NOTES-1.0.0.md:112` | True, by design. |
| Maintenance is not one transaction | `SECURITY-STATUS.md:46`; `RELEASE-NOTES-1.0.0.md:113` | True. |
| Release package has no signed provenance | `SECURITY-STATUS.md:54` | True: a `.sha256` only. |
| The recorded 1.1.2 behaviors (14), among them a ban reason shown as raw HTML and an ID ban that clearing `lgi` evades | `ROADMAP.md:144-159`; `RELEASE-NOTES-1.0.0.md:102-105`; `PHASE6-RC-READINESS-20261106.md:393-414` | Still true; none changed. |
| The 10 NICE items, N2 and N4 to N10 unscheduled (N1, N3, N8 done in tasks 18 and 19) | `PHASE6-RC-READINESS-20261106.md:572-585`; `ROADMAP.md:433` | N7 (compression advice) and N10 (a hosting image) touch hosting; the rest do not. |
| F2: abilities need skill as well as uses | `PHASE6-TASK32-20261121.md:103` | Recorded, not changed (gameplay). Not a hosting item. |
| A yard page kept by rc.4; the first page after an upgrade is the old kept page | `PHASE6-TASK29-RC5-VERSION-20261119.md:381-397` | Not hosting items. |
| Release `INSTALL.txt` has no restriction line | `PHASE6-TASK33-1.0.0-VERSION-20261121.md:524-530` | True (D6). |
| `cron.php` and a `login.php` GET made a session | `MAINT1-20261130.md:431-438` | Closed by maintenance task 2: `test_anonymous_sessions_http.py::test_cron_leaves_no_session_file` and the cookieless page test's `('login.php', 403, False)` row. |
| `index.php` warns on PHP's built-in server only | `MAINT1-20261130.md:439-441`; `MAINT2-20261130.md:372-373` | Not on a real web server. |
| The legal and AGPL items | `PHASE5-SUMMARY-20261105.md:82-89` | S9 closed by Jim's decision (2026-11-12); no file is labeled AGPL. |

`docs/CHANGES-FROM-1.1.2.md` holds changes, not gates; its open-ended rows are the ones above (F2 at line 573, the
host guide's hosting note at 356, the sign-in rows at 367-368). `ROADMAP.md` has no unticked item: its "Public hosting"
paragraph (line 489) is the only open list there.

---

## 3. Documents that claim more than the code does, or disagree with it

| ID | Document | Claim | The code |
|---|---|---|---|
| D4 | `docs/HOST-GUIDE.md:548-550` (section 11, "While account mail is on", Limits) | "each network address at most ... 5 sign-ups an hour" | The sign-up limit holds only while `requirevalidemail` is also on: `create.php:33` sets `$verify` from it, and `create.php:52` checks the limit only when `$verify`. With account mail on and `requirevalidemail` off, sign-ups have no limit. (The release notes at `RELEASE-NOTES-1.0.0.md:115-116` and the record at `SECURITY-STATUS.md:83` say it correctly.) |
| D7 | `README.md:4`, `docs/RELEASE-NOTES-1.0.0.md:11` | "fit to host again" | Not a code claim, but it reads as more than the same documents' "Not certified for public game hosting" (`README.md:109`, `RELEASE-NOTES-1.0.0.md:139`). |
| D9 | `viewpetition.php:224, 247` (in-game text, 1.1.2's) | "Closed petitions will automatically delete themselves when they have been closed for 7 days" | They are deleted only when a staff member opens the petition list (`viewpetition.php:79-82` calls `resurrection_petition_cleanup()`); daily maintenance does not. |
| D1 | The gate lists | Five lists of the open gates | They differ. `SECURITY-STATUS.md:82-93` and `SECURITY.md:46-48`: seven open, including "a supervised scheduler". `ROADMAP.md:489` and `HOST-GUIDE.md:20-22` (which points to the roadmap as "the" list): no scheduler, and "internal-file protection" / "keeping internal files private" listed among the gates the code does not meet, though the record ticks it as done in the code. `README.md:110` and `RELEASE-NOTES-1.0.0.md:141-142` give four "such as". |
| D3 | `RELEASE-NOTES-1.0.0.md:115` ("no limit on posting floods"); `SECURITY-STATUS.md:83-84` ("none in the game"); `HOST-GUIDE.md:355-356` | No posting limits in the game | Claims less than the code: 1.1.2's controls are there and on by default. Commentary: `postinglimit` lets one player hold at most half of the comments shown (`lib/commentary.php:519-521`), an identical consecutive post is dropped (`:162-172`), 200 characters at most (`:107`), `maxcolors` 10, the `soap` word filter. Petitions: 5 a day per IPv4 /24 or per author (`lib/petition/petition_default.php:24-26`). Mail: an inbox holds 50 unread at most, 1,024 bytes a message (`lib/player_mail.php:124`, settings `inboxlimit`, `mailsizelimit`), and a reader can report a mail as abuse into a petition (`lib/mail/case_read.php:26`). None is time-based. Only the inbox limit has a test found by name (`test_web_application.py:5679-5788`). |
| D2 | `SECURITY-STATUS.md:85` | The TLS gate needs `Strict-Transport-Security` | Neither `docs/HOST-GUIDE.md` nor `docs/hosting/*` mentions HSTS (no match), so a host following the guide never meets that part of the gate. |
| D5 | `docs/RELEASE-NOTES-1.0.1.md` | (silence) | The draft has no "Status" section, so `1.0.1`'s notes (and its GitHub release body) would carry no "not certified" line unless the version commit adds one. |

Everything else checked held: every test the record cites exists; the session, CSRF, header, guard, config, setup,
webcron, kept-page, SQL, eval and mail rows match the code read for this list.

---

## 4. What a public game needs that the documents do not name (DO 4)

### Staff and moderation

The flags are 1.1.2's bit field (`lib/constants.php:15-41`); the user editor (`user.php`, `SU_EDIT_USERS`) grants them,
and only an `SU_MEGAUSER` editor may set every bit (`lib/user_editor.php:110`). The first administrator gets 1.1.2's
set less the removed surfaces' flags (`lib/installer/fresh_install.php:201`).

| Tool | Page and flag | What it logs |
|---|---|---|
| Commentary moderation (delete, restore, audit) | `moderate.php`: `SU_EDIT_COMMENTS`; the audit view `SU_AUDIT_MODERATION`; clan talk `SU_MODERATE_CLANS` (`moderate.php:186`) | Each deletion is a `moderatedcomments` row with the moderator, the date and a snapshot of the comment with its author's name and login (`lib/commentary_security.php:42-46`); restorable. Kept 180 days (`expirecontent`). |
| Bad word list | `badword.php`: `SU_EDIT_COMMENTS` | No log line found. |
| Bios (block, unblock) | `bios.php`: `SU_EDIT_COMMENTS` | No log line found. |
| Player mail | No staff reading tool. A reader's "report" files the mail as a petition (`lib/mail/case_read.php:26`). The user editor's "last page" view (`lib/user/user_lasthit.php`, `SU_EDIT_USERS`) shows the last page a player saw, which can be a mail they were reading. | n/a |
| Petitions | `viewpetition.php`: `SU_EDIT_PETITIONS`; status changes POST with CSRF (`lib/petition_admin.php`) | No log line for a status change found. Optional email to the admin (`emailpetitions`). |
| Bans (IP prefix or `lgi` ID, with expiry and reason) | `user.php?op=setupban`, `removeban`: `SU_EDIT_USERS` | Adding a ban: a debug log line with the value, end and reason (`lib/ban_admin.php:70`). Removing one: nothing (`lib/user/user_delban.php:8`). Expired bans are deleted daily; a permanent one stays. Clearing the `lgi` cookie evades an ID ban (recorded 1.1.2 behavior). |
| Account removal | User editor "Del": `SU_EDIT_USERS`, POST, CSRF, one-use intent (`lib/user/user_del.php`); a player's own "Delete Character" only if `selfdelete` is on (off by default, `lib/installer/installer_default_settings.php:150`; `prefs.php:55-72`); automatic expiry (`lib/char_expiration.php`) | A news line "was unmade by the gods" and a debug log line in the deleting administrator's log (`lib/user/user_del.php:19-20`); expiry writes a game log line listing the logins removed (`lib/char_expiration.php:126`). |
| User editor field changes | `user.php`: `SU_EDIT_USERS` | Debug log lines for a password reset, a flag change, a name change and every other changed field (`lib/user_editor.php:242-311`). |
| Game Settings and module settings | `configuration.php`: `SU_EDIT_CONFIG` | A game log line per changed setting (`lib/typed_editor.php:111, 323`), web maintenance on and off (`configuration.php:18-19`). Module activation in `modules.php`: no log line found. |
| Close sign-ups, cap players online | `allowcreation`, `maxonline` (Game Settings) | settings log above |

The audit trail is short by default: the debug log keeps `expirecontent`/10 days (18), the game log one month
(`lib/newday/newday_runonce.php:53-63`). There is no staff moderation guide in the documents.

### Personal data

| Store | What | Kept | Removed by |
|---|---|---|---|
| `accounts` | login, display name, password hash (bcrypt), email address and its verified copy, `lastip` (each request, `common.php:369`), `uniqueid` (the `lgi` ID), `regdate`, `laston`, `bio`, `sex` (a game choice), referring account, donation points, `prefs` | Until the account expires (45 days inactive, 10 for a level-1 character, 1 for never signed in; settings `expireoldacct`, `expirenewacct`, `expiretrashacct`) or is deleted. A `SU_NEVER_EXPIRE` account never expires. | Deletion (`lib/charcleanup.php:97`) |
| `accounts_output` | the last page each player saw, as HTML | until deletion | deletion |
| `lgi` cookie | a random ID, 365 days, set for every visitor, signed in or not (`common.php:370-372`); stored in `accounts.uniqueid` and in ID bans | 365 days in the browser | n/a |
| `commentary` | posts, with author and time | 180 days (`expirecontent`) | daily maintenance; deletion removes the author's |
| `moderatedcomments` | deleted posts, with author name and login | 180 days | daily maintenance only; not by deletion |
| `mail` | player mail | 14 days (`oldmail`) | daily maintenance; deletion removes sent and received |
| `petitions` | the text, the petitioner's email and name as typed, the account, the raw `REMOTE_ADDR` (`lib/petition/petition_default.php:21, 34`) | open ones forever; closed ones 7 days after closing | only when staff open the petition list; not by deletion |
| `debuglog` | per-player game events (gold, gear, admin edits, bans) | 18 days by default | daily maintenance; not by deletion |
| `gamelog` | game events, logins of expired characters | 1 month | daily maintenance |
| `faillog` | failed and throttled sign-ins: the `REMOTE_ADDR` (IPv6 /64) and a hash of the login; `setup.php` failures with the address | 30 days | daily maintenance |
| `account_mail_log` | each account mail event: account, IPv4 address or IPv6 /64 (`lib/account_mail.php:170-180`), the address's SHA-256 | 30 days | daily maintenance; not by deletion |
| `account_tokens` | mail token hashes with the address they went to | 7 days after use or expiry | daily maintenance; deletion |
| `referers` | referring URL, its site, the page, the last visitor's IP | about a month: deleted at random on 1 in 100 new rows (`lib/referer_tracking.php:72-74`) or when staff open `referers.php` (`referers.php:21`) | those two only |
| `news` | lines naming players | 180 days, cleaned when anyone opens `news.php` (`news.php:19`) | deletion removes the account's |
| `bans` | IP prefix or `lgi` ID, reason | until expiry; permanent ones forever | daily maintenance (expired) |
| `pollresults`, `clans` authorship fields, `translations.author`, `module_userprefs` | account IDs | not cleaned by deletion except `module_userprefs` | |
| Host side | PHP session files (signed-in players), the web server's access log (with mail tokens), the PHP error log, backups, the optional 1.1.2 data cache files | the host's | the host |

A player's data can be removed only by deleting the character: staff in the user editor, or the player if `selfdelete`
is on. That leaves the debug log, petitions, deleted-comment snapshots, account mail log rows, game log lines, bans,
poll results and referer IPs until their own expiry, or forever for open petitions and permanent bans. There is no
export of a player's data. The game has no privacy notice, terms page or cookie notice (`git grep -i privacy` finds
only game text).

### Abuse

- Sign-in: done (three bounded limits, `lib/signin_throttle.php`).
- Sign-up: 5 an hour per address only while `requirevalidemail` is on (needs account mail on); otherwise none. No
  CAPTCHA. Other levers: `allowcreation`, `blockdupeemail`, IP and ID bans (checked at sign-up, `create.php:18`), the
  `check-create` module hook (no bundled module uses it).
- Commentary and mail flooding: the 1.1.2 controls in D3; no time-based limit.
- Mail notifications: while account mail is off, new-mail notices go to any address a player typed, so a player can
  point them at a stranger's inbox (`ROADMAP.md:382`, decision 7); while it is on, only to verified addresses.
- Every per-address limit keys on `REMOTE_ADDR`; behind a proxy the host must set the real address.

### Age

The game asks for no age and stores none. Sign-up takes a name, a password twice, an email (optional unless
`requireemail` or `requirevalidemail`) and a sex (`create.php:35-46`). The `accounts.age` column is the character's
game days. Whether children's privacy laws apply to a host is a question for a lawyer; the facts they would need: no
age gate, the personal data table above, email optional by default, free-text player-to-player mail and public chat.

### Licenses

- Core, CC BY-NC-SA 2.0 with `LICENSE.txt`: the original credits and license block on every page (checked by
  `prepare_template()`, with the safe frame as the fallback); the Resurrection line under them; `LICENSE.txt`'s public
  performance term, quoted in `HOST-GUIDE.md:322-326`: "MUST either a) make any and ALL changes which you make to the
  game available on request ..., b) make arrangements privately with the authors ..., or c) remove the code entirely";
  the footer's source link opens `sourceurl`, by default the public repository at the running version's tag
  (`lib/source_link.php`). Noncommercial, section 4(c) (`NOTICE:24-27`). Share-alike: changes under the same license.
- Art, CC BY-SA 4.0 (`assets/LICENSE`): its credit line is "Art by Phoenix 2:33 LLC, CC BY-SA 4.0"
  (`assets/LICENSE:27`, `NOTICE:91`). No page shows it; pages show "A Phoenix 2:33 LLC Project by Jim Lunsford", and
  `NOTICE` and `assets/LICENSE` are served files (`HOST-GUIDE.md:139-145`).
- Fonts, SIL OFL 1.1, with their own `OFL.txt`.
- A fact that touches the noncommercial clause: the Hunter's Lodge, linked from every village (`village.php:182-183`),
  tells every player "For each $1 donated, the account which makes the donation will receive 100 contributor points in
  the game." and "Donating even one dollar will gain you a membership card to the Hunter's Lodge ... But I don't have
  access to a PayPal account" (`lodge.php:62, 73-75`), though payments are removed. Staff with `SU_EDIT_DONATIONS`
  grant points by hand (`donators.php`). No document records this text as a known issue.

Questions for a lawyer, with the facts above: privacy and data protection law where the server and players are
(GDPR and others): the personal data table, the retention, deletion only through the character, no notice; cookies:
`PHPSESSID` (signed-in visits), `rzform` (2 hours, forms), `lgi` (365 days, every visitor), `rzsetup` (setup only);
children's privacy: the age facts; the noncommercial clause for a host that takes donations, with the Lodge text;
whether the art credit as shown meets CC BY-SA 4.0 section 3(a); liability for player-written content (chat, mail,
bios, clan text) and whether a host needs terms of use.

---

## 5. Scope for an independent security review (DO 5)

What a human reviewer should cover. This list does not perform the review.

- **Entry points**: 65 top-level PHP files. 22 check a staff flag at the top (`armoreditor`, `badword`, `bios`,
  `companions`, `configuration`, `creatures`, `donators`, `gamelog`, `masters`, `moderate`, `modules`, `mounts`,
  `referers`, `stats`, `superuser`, `taunt`, `titleedit`, `translatortool`, `untranslated`, `user`, `viewpetition`,
  `weaponeditor`); the rest are player, visitor and operator pages, among them `account.php`, `create.php`,
  `login.php`, `petition.php`, `mail.php`, `runmodule.php` (module routes), `setup.php`, `webcron.php`, `cron.php` and
  `installer.php` (403). Every page, op and module route is in `docs/ROUTE-INVENTORY-20261022.md` (177 entries).
- **Session and form protection**: `lib/web_security.php` (sessions, the deferred session of maintenance task 2,
  rotation, `resurrection_require_post()`), `src/Security/Csrf.php`, `AnonymousForm.php` (the `rzform` cookie and
  `anon_form_secret`), `ActionToken`, `KeptPage`, `lib/forcednavigation.php`, `lib/signin_throttle.php`,
  `src/Security/Passwords.php`, `common.php`'s `lgi` handling.
- **Staff tools**: the user editor and bans, moderation, petitions, Game Settings and the typed settings editor, the
  module manager, the content editors (creatures, masters, mounts, companions, weapons, armor, taunts, titles),
  translator tools, donation points; who can grant which flag.
- **The module surface**: `lib/modules.php` (hooks, loading by name, `require_once($modulefilename)` at line 52),
  `runmodule.php`, `modules.php`, the 24 bundled modules (`modules/`, 39 files, 7,220 lines), `src/Game/Expression.php`.
- **Install, upgrade and setup**: `setup.php` and `lib/setup/` (token file, failure counter, HTTPS rule),
  `lib/installer/`, `lib/upgrade.php`, `src/Upgrade/`, `upgrades/0001` to `0004`, `scripts/install.php`,
  `scripts/upgrade.php`, `src/Configuration/` (`LOGD_DBCONNECT`), `webcron.php` and `lib/maintenance.php`.
- **Mail**: `lib/systemmail.php`, `lib/account_mail.php`, `lib/account_recovery.php`, `lib/account_verify.php`,
  `lib/prefs_email.php`, `account.php`.
- **Output**: `output()`/`rawoutput()` and `appoencode()` (no static check of `rawoutput()`), the template check and
  `src/Ui/SafeFrame.php`, the CSP.
- **File uploads**: none. No `$_FILES`, `move_uploaded_file()` or multipart form in shipped PHP. Also none: outbound
  HTTP (`curl`, sockets), shell execution (`exec`, `system`, `proc_open`). One `unserialize()`, with
  `allowed_classes => false` and `max_depth => 32` (`src/Security/ScalarState.php:18`).
- **Data at rest**: bcrypt passwords; mail tokens and the webcron secret stored as hashes; `anon_form_secret` in the
  `settings` table (and in the 1.1.2 data cache files if a host turns the cache on).

Size (`wc -l`, comments and blank lines included; `git ls-files` at `5632ba0`):

| Area | Files | Lines |
|---|---|---|
| Top-level pages (`*.php`) | 65 | 10,315 |
| `lib/` (top) | 135 | 24,306 |
| `lib/` folders: about 4/312, clan 12/893, graveyard 8/273, inn 3/322, installer 6/1,465, mail 5/155, newday 5/132, petition 6/414, setup 5/1,177, user 12/550 | 66 | 5,693 |
| `src/` (Game 19/1,672, Security 14/879, Ui 3/561, Http 5/306, Configuration 3/204, Compatibility 2/166, Upgrade 3/81, other 3) | 52 | 3,951 |
| `modules/` (24 bundled, with their folders) | 39 | 7,220 |
| `upgrades/*.php` and the two commands | 6 | 316 |
| **Shipped PHP in all** | **363** | **51,767** |
| `templates/resurrection.htm` | 1 | 136 |
| `assets/ui/` scripts and styles | 4 + 4 | 516 + 1,587 |
| Tests (not shipped): `tests/unit/`, `tests/tooling/`, `tests/browser/` | 100, 45, 2 | 15,992, 24,242, 416 |

Read first: `docs/SECURITY-STATUS.md` (current record), `docs/ROUTE-INVENTORY-20261022.md`, `docs/REQUEST-SEMANTICS.md`,
`docs/CORE-ROUTE-SECURITY.md`, `docs/EXPRESSION-EVALUATION-AUDIT.md`, `docs/SERIALIZED-STATE-AUDIT.md`,
`docs/RESCAN-TASK2-20261022.md` and `docs/RESCAN-TASK3-20261023.md` (the reviewed SQL list),
`docs/PHASE6-TASK3-HARDENING-20261106.md`, `docs/PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md`,
`docs/PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md`, `docs/PHASE6-TASK5B-SETUP-PAGE-20261106.md`,
`docs/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md` (the threat model), `docs/PHASE6-TASK18-20261114.md`,
`docs/MAINT2-20261130.md`, `docs/MODULE-AUTHOR-GUIDE.md`, `docs/BUNDLED-MODULE-CERTIFICATION.md`,
`docs/HOST-GUIDE.md`, `docs/CHANGES-FROM-1.1.2.md`, and `docs/PHASE6-RC-READINESS-20261106.md` sections 5 and 8.
The reviewer works on a local install (`docs/MODERN-INSTALLATION.md`), never a live server.

---

## 6. The checklist (DO 6)

Status: **done** (with evidence), **partly**, **open**. Size: S (a day or less), M (one to three days), L (more, or
needs a design). (a) blocks running publicly as a hobby server with the disclaimer standing; (b) blocks removing the
disclaimer. "Yes" in (b) for a written gate follows the record's own rule (`SECURITY-STATUS.md:59-60`: all ticked,
then Jim decides). "Decide" means no document makes it a gate; Jim decides whether it becomes one.

### Jim's decision (8)

| ID | Item | Source | Status | What closes it | Size | (a) | (b) |
|---|---|---|---|---|---|---|---|
| J1 | What lifting means. The rule needs every gate ticked, but five open gates can be met only on a host, and since 2026-11-13 they "belong to whoever hosts", so under the rule as written the flag can never change. | `SECURITY-STATUS.md:59-60, 65-66` | open | Jim restates it: for example, split the gates into project gates (code and docs) and a host checklist in the host guide, and say which must hold before the flag and wording change | S | No | Yes |
| J2 | Commission an independent security review, or keep "no independent review" in the wording | `SECURITY-STATUS.md:93`; `SECURITY.md:3` | open | A human reviewer's report (scope in section 5) and its findings fixed or recorded | L | No | Yes |
| J3 | Whether code-side abuse limits (C1 to C3) are bug fixes the finish line allows, or the operator's for good | `ROADMAP.md:448` (finish line); `HOST-GUIDE.md:355` | open | Decision; then C1 to C3 or a host-guide section on edge rate limits | S | No | Yes |
| J4 | The Hunter's Lodge donation text (PayPal, "$1 donated") | `lodge.php:62, 73-75` | open | Change the text (a text task) or record it as kept 1.1.2 text | S | No | Decide |
| J5 | The 14 recorded 1.1.2 behaviors, the security-relevant two: a ban reason shown as raw HTML, an ID ban evaded by clearing `lgi` | `ROADMAP.md:144-159`; N5 in `PHASE6-RC-READINESS-20261106.md:580` | open | Keep as recorded, or name the ones to change | S (decide), M (fix) | No | Decide |
| J6 | Personal data: whether a deletion must remove everything, a data export, and what retention the project commits to | section 4 | open | Decision; then C5 and D8 | S | No | Decide |
| J7 | The default login banner "*BETA* This is a BETA of this website ..." | `lib/installer/installer_default_settings.php:56`; `PHASE6-TASK33-1.0.0-VERSION-20261121.md:521` | open | Change the default (a text task) or leave it to the operator (O9) | S | No | No |
| J8 | `commercial_use_approved`: the core's section 4(c) applies whatever it says | `project.json:10`; `validate-project.py:42` | done (false, and the validator holds it) | Nothing, unless Jim wants it gone from `project.json` | S | No | No |

### Project code (16)

| ID | Item | Source | Status | What closes it | Size | (a) | (b) |
|---|---|---|---|---|---|---|---|
| C1 | Sign-up limit when `requirevalidemail` is off; no CAPTCHA | `create.php:33, 52`; `SECURITY-STATUS.md:83` | partly | A per-address sign-up limit independent of account mail (bounded setting, counted like `faillog`), with tests; or J3 says operator | M | No | Yes |
| C2 | Commentary: no time-based posting limit | `lib/commentary.php:107, 162-172, 519-521`; `SECURITY-STATUS.md:83-84` | partly | A per-account, per-address rate limit with tests; or J3 | M | No | Yes |
| C3 | Player mail: no per-sender rate limit | `lib/player_mail.php:124` | partly | As C2; or J3 | M | No | Yes |
| C4 | Notification mail to an unverified address while account mail is off | `ROADMAP.md:382` | partly (fixed while account mail is on) | Operator turns account mail on (O7), or the code sends notices only to verified addresses always | S | No | Decide |
| C5 | Deleting a character leaves the debug log, petitions, deleted-comment snapshots, account mail log, game log lines, bans, poll results | `lib/charcleanup.php:51-97` | partly | After J6: delete or anonymize those rows in the deletion transaction, with tests | M | No | Decide |
| C6 | Retention that depends on a page view: referers, closed petitions, news; open petitions and permanent bans forever | `referers.php:21`; `lib/referer_tracking.php:72-74`; `viewpetition.php:79-82`; `news.php:19` | partly | Move those cleanups into daily maintenance; fix the petition page's "automatically" (D9) | S | No | Decide |
| C7 | Staff actions with no log line: ban removal, petition status, bio block, bad word list, module activation; audit trail 18 days (debug log) and 1 month (game log) | section 4, Staff | partly | Log lines for those actions, and a longer retention for staff entries | M | No | Decide |
| C8 | A session file for any session cookie, even a made-up one | `SECURITY-STATUS.md:39`; `MAINT2-20261130.md:351` | open (recorded) | Start a session only for a cookie whose file exists (a design change), or leave it to the folder's cleanup | M | No | Decide |
| C9 | No static check that every `rawoutput()` value is escaped | `SECURITY-STATUS.md:49` | partly (LIMITED) | A static check, or the review's verdict | L | No | Decide |
| C10 | Maintenance is not one transaction | `SECURITY-STATUS.md:46` | open (recorded) | Not a gate; keep recorded | M | No | No |
| C11 | Sign-in throttling | `SECURITY-STATUS.md:41` | done: `SignInThrottleTest.php`, `test_signin_throttle_http.py` | | | No | No |
| C12 | Every state change POST with CSRF, 0 OPEN routes; SQL bound; no `eval()` | `SECURITY-STATUS.md:68-71` | done: `test_route_inventory.py`, `SqlSweepTest.php`, `ExpressionTest.php` | | | No | No |
| C13 | Security headers and enforced CSP; internal-file guard; config outside the docroot and the S4 page | `SECURITY-STATUS.md:74-77` | done: `SecurityHeadersTest.php`, `EntryGuardTest.php`, `test_operator_pages.py`, `ConfigFileTest.php` | | | No | No |
| C14 | `setup.php`, web maintenance, secrets in kept pages | `SECURITY-STATUS.md:45-47` | done: `test_web_ops_http.py`, `WebcronSecretTest.php`, `SecretPageTest.php` | | | No | No |
| C15 | Account mail, recovery, verification (in the code) | `SECURITY-STATUS.md:78-81` | done: `Mail*Test.php`, `test_account_*_http.py` | Host verification is O7 | | No | No |
| C16 | No session file for a cookieless client | `SECURITY-STATUS.md:39` | done: `test_anonymous_sessions_http.py`; CI 46497760172 green at `5632ba0` (acceptance to be recorded by the next committing task) | | | No | No |

### Project docs (10)

| ID | Item | Source | Status | What closes it | Size | (a) | (b) |
|---|---|---|---|---|---|---|---|
| D1 | Five gate lists that disagree (scheduler; internal files) | section 3 | open | One list, in the security record, that the others link to | S | No | Yes |
| D2 | HSTS in the gate but not in the host guide or sample rules | `SECURITY-STATUS.md:85` | open | `Strict-Transport-Security` in the host guide's HTTPS step and the three sample rules, with `test_host_guide.py` checking it | S | No | Yes |
| D3 | "No limit on posting floods" understates the code | `RELEASE-NOTES-1.0.0.md:115`; `SECURITY-STATUS.md:83-84`; `HOST-GUIDE.md:355-356` | open | Say what the game limits (D3's list) and what it does not (time-based limits) | S | No | Yes |
| D4 | Host guide claims 5 sign-ups an hour whenever account mail is on | `HOST-GUIDE.md:548-550` | open | "while new players must confirm their address" | S | No | Yes |
| D5 | 1.0.1 notes have no "Status" section | `RELEASE-NOTES-1.0.1.md` | open | The 1.0.1-rc.1 or 1.0.1 version commit adds it (or the lifted wording) | S | No | No |
| D6 | A release's `INSTALL.txt` has no restriction line | `build-release-package.py:137-139` | open (Jim, task 33: one line, his call) | Add the line for a release, or drop it from the test build's when lifted | S | No | No |
| D7 | "fit to host again" beside "not certified" | `README.md:4`; `RELEASE-NOTES-1.0.0.md:11` | open | Reword in the lift task or now | S | No | Decide |
| D8 | No list for hosts of the personal data the game keeps and for how long | section 4 | open | A host guide section (the table in section 4), and what a host does on a deletion request | S | No | Decide |
| D9 | Petition page says closed petitions delete "automatically" | `viewpetition.php:224, 247` | open | With C6 (in-game text, needs Jim's go) | S | No | No |
| D10 | Least privilege: the guide does not name the database privileges the game needs, nor a staff moderation guide | `HOST-GUIDE.md:35-36` | open | Name the privileges install, upgrade and play need; a short staff guide (flags, tools, logs) | S | No | Yes (privileges); Decide (staff guide) |

### Operator: what any public host needs (13)

| ID | Item | Source | Status | What closes it | Size | (a) | (b) |
|---|---|---|---|---|---|---|---|
| O1 | HTTPS with a real certificate, HTTP redirected, `HTTPS=on` set by the server, HSTS | `HOST-GUIDE.md:37-40`; `SECURITY-STATUS.md:85` | open (not verified on a host) | The host's TLS set up and checked (host guide section 8) | S | Yes | Yes |
| O2 | Server rules active (refused paths), config outside the docroot (`LOGD_DBCONNECT`), the section 8 checks | `HOST-GUIDE.md` sections 3, 4, 8 | open | Done on the host | S | Yes | Yes |
| O3 | Isolation: database user on one database, file owners and modes, a private session folder with its cleanup | `HOST-GUIDE.md:35-36, 56-74`; `SECURITY-STATUS.md:87-88` | open | Done on the host | S | Yes | Yes |
| O4 | A scheduler running `cron.php` every 15 minutes (or `webcron.php`) | `HOST-GUIDE.md` section 7; `SECURITY-STATUS.md:92` | open | Set up and the status line checked | S | Yes | Yes |
| O5 | Backups and a restore drill | `HOST-GUIDE.md` section 10; `SECURITY-STATUS.md:89-90` | open (steps documented) | A restore done once on the host | S | Yes | Yes |
| O6 | Monitoring: uptime, the PHP error log, disk and the session folder's size | `SECURITY-STATUS.md:91` | open | The host's monitoring | S | No (recommended) | Yes |
| O7 | Mail: a working transport, an `https` server URL, account mail on (recovery, verification, notices to verified addresses only, sign-up limit with `requirevalidemail`) | `HOST-GUIDE.md` section 11; `SECURITY-STATUS.md:80-81` | open | Test mail confirmed and account mail on | S | No (recommended) | Yes |
| O8 | Abuse controls at the edge until C1 to C3: rate limits on `create.php`, `login.php` and posts; the proxy's real-address setup | `HOST-GUIDE.md:349-356`; `SECURITY-STATUS.md:82-84` | open | Web server or proxy limits; real-IP module | M | Yes | Yes |
| O9 | Staff set up: flags granted on purpose, the login banner, MoTD, admin email, someone answering petitions | section 4 | open | Done by the host | S | Yes | No |
| O10 | Logs private (access log holds mail tokens), rotated | `HOST-GUIDE.md:559-563`, section 12 | open | Done on the host | S | Yes | Yes |
| O11 | License duties: credits kept, `sourceurl` pointing at the source that runs (changes published), noncommercial | `HOST-GUIDE.md:321-335`; `LICENSE.txt` | open per host | Done by the host | S | Yes | Yes |
| O12 | A domain no other site shares (form and session cookie planting) | `RELEASE-NOTES-1.0.1.md:52-55` | open per host | Done by the host | S | Yes | Yes |
| O13 | Only the 24 bundled modules; `csp_mode` enforce; the 1.1.2 data cache off | `HOST-GUIDE.md:336-340`; `MAINT2-20261130.md:365-370` | open per host | Done by the host | S | Yes | Yes |

### Legal question (6)

Each is a question for a lawyer (Jim's, or each host's own). The project can supply the facts in section 4; it cannot
answer them.

| ID | Question | Facts a lawyer would need | Status | (a) | (b) |
|---|---|---|---|---|---|
| L1 | Privacy and data protection law for a host and its players (GDPR and others) | Section 4's personal data table; IPs stored; deletion only through the character; no export; no privacy notice | open | Host's question | Decide |
| L2 | Cookies and consent | `PHPSESSID`, `rzform` (2 hours), `lgi` (365 days, every visitor), `rzsetup` | open | Host's question | Decide |
| L3 | Children's privacy | No age asked or stored; email optional by default; public chat and private mail | open | Host's question | Decide |
| L4 | The noncommercial clause for a host that takes donations | `NOTICE:24-27`; the Lodge text (`lodge.php:62, 73-75`); donation points granted by staff | open | Host's question | Decide |
| L5 | Whether the art's credit as shown meets CC BY-SA 4.0 | `assets/LICENSE:27`; pages show the Phoenix 2:33 line; `NOTICE` and `assets/LICENSE` served | open (S9 closed the core credit by Jim's decision, not the art credit) | No | Decide |
| L6 | Terms of use and liability for player-written content | commentary, mail, bios, clan text, petitions; the moderation tools in section 4 | open | Host's question | Decide |

### Counts by owner

| Owner | Rows | Done | Partly | Open |
|---|---|---|---|---|
| Jim's decision | 8 | 1 | 0 | 7 |
| Project code | 16 | 6 | 8 | 2 |
| Project docs | 10 | 0 | 0 | 10 |
| Operator | 13 | 0 | 0 | 13 |
| Legal question | 6 | 0 | 0 | 6 |
| **All** | **53** | **7** | **8** | **38** |

Blocking (a), a hobby server with the disclaimer standing: 11 rows, all operator (O1 to O5, O8 to O13). Nothing in the
project's code or docs blocks it; the host guide already says it is the host's to decide.

Blocking (b), removing the disclaimer: 23 rows say Yes (J1 to J3; C1 to C3; D1 to D4 and D10's privileges; O1 to O8
and O10 to O13), and 17 say Decide. J1 comes first: until it is settled, the operator rows can only be met on a
particular server, never by the project.

---

## 7. Every place the wording changes if Jim lifts it (DO 7)

One task can make all of these. Records stay as written; the lift is appended to them.

Code and tests:

1. `project.json:9`: `public_game_hosting_approved` (and `:10` only if Jim decides on `commercial_use_approved`).
2. `scripts/validate-project.py:42`: the rule that both flags stay false.
3. `scripts/build-release-package.py:137-139`: the test build's `INSTALL.txt` line (and whether a release gets one, D6).
4. `tests/tooling/test_release_package.py:108-110`: the assertion on that line.
5. `local/compose.yaml:4`: the comment.

Living documents:

6. `README.md:4` ("fit to host again") and `README.md:109-111` (the Status bullet).
7. `SECURITY.md:3-4` (the banner) and `SECURITY.md:41-49` ("Public hosting status"); `:36-39` (scope) if the open gates
   change.
8. `docs/SECURITY-STATUS.md:3-5` (the banner), `:56-66` (the gate rule and its note) and `:82-93` (the open gates). The
   "History (as recorded)" lines `:176-178` stay as written.
9. `ROADMAP.md:487-489` ("Public hosting"), plus a checklist item for the lift task.
10. `docs/HOST-GUIDE.md:19-22` ("Public hosting is yours to decide") and `:355-356` (limits not the game's).
11. `docs/RELEASE-NOTES-1.0.1.md`: a "Status" section with the new wording (D5). `docs/RELEASE-NOTES-1.0.0.md:11` and
    `:139-142` describe a published release (its GitHub release body); whether to amend them is Jim's call.
12. `docs/MODERN-INSTALLATION.md:7` ("Public hosting is not approved ...") and `:163`.
13. `docs/RC-CUT-CHECKLIST.md:161-162` (the version commit step) and the next tag message, written in the next version
    commit as the first fenced block of section 3 (today `:231-232` holds `1.0.0`'s).
14. `docs/CHANGES-FROM-1.1.2.md`: a new row for the lift (old wording, new wording, why); line 356's row stays.
15. `CLAUDE.md:67` (the sessions' "publicly host" exclusion), `:234` and `:275`, as Jim decides; and the project
    memory's notes.
16. `docs/README.md:34` (the index line "and the public hosting gates") if the gates move.

Not changed whatever is decided: `LICENSE.txt`, `README.txt` (byte-identical to 1.1.2), `NOTICE`, the `v1.0.0` and
rc tag messages and their GitHub releases, and the warnings never to host the historical source (`README.md:97-99`,
`SECURITY.md:30-32`, `lab/historical-1.1.2/`).

## 8. The lift (appended in maintenance task 23, 2026-12-05)

Jim decided on 2026-12-05, in his brief for maintenance task 23, to lift "not certified for public game hosting" in the
`1.1.0` version commit, with this status wording, used word for word wherever the status is stated:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

`commercial_use_approved` stays false: the license is noncommercial. The independent security review stays undone (J2).
Sections 1 to 7 above stay as written. What maintenance task 23 changed at each place section 7 names
(`MAINT23-1.1.0-VERSION-20261205.md` has each old and new wording):

1. `project.json`: `public_game_hosting_approved` is `true`; `commercial_use_approved` stays `false`.
2. `scripts/validate-project.py`: the rule that both flags stay false is replaced by `approval_problem()`: the hosting
   flag is `true` from `1.1.0` and `false` before it, and the commercial flag is always `false`.
3. `scripts/build-release-package.py`: the test build's line is gone. `INSTALL.txt` carries the status in Jim's words
   for a release and a test build alike, from `docs/package/INSTALL.txt` (D6), and its build line says only what the
   build is.
4. `tests/tooling/test_release_package.py`: the wording in every build's `INSTALL.txt`, and the old line in none.
5. `local/compose.yaml`: the comment points a host to the host guide and no longer says hosting is not approved. The
   file stays for local use only.
6. `README.md`: the Status section carries the wording and links the live game. "fit to host again" had already gone,
   in maintenance task 22 (D7).
7. `SECURITY.md`: the banner and "Public hosting status" carry the wording; the scope names the review as not done.
8. `docs/SECURITY-STATUS.md`: the banner, the gate rule and its note, and the gates. Jim's decision and the lift are
   met, with maintenance task 23 as their evidence; the independent review stays open and says hosting is approved
   without it. "History (as recorded)" is unchanged.
9. `ROADMAP.md`: "Public hosting" opens with the wording, and the plan has an item for this task and one for the cut.
   Its opening line's "fit to host" is reworded (D7).
10. `docs/HOST-GUIDE.md`: the top note and section 14's opening carry the wording; section 6's limits that are not the
    game's point to the host checklist.
11. There is no `1.0.1` (Jim, 2026-11-30). The `1.1.0` notes' Status section carries the wording (D5, met since
    maintenance task 18). The `1.0.0` notes and the test builds' notes are records, the bodies of published releases,
    and stay as written.
12. `docs/MODERN-INSTALLATION.md`: line 3 carries the wording, line 7 sends a host to the host guide, and the last line
    names the host checklist.
13. `docs/RC-CUT-CHECKLIST.md`: section 1's version commit step carries the wording; `1.1.0`'s tag message, with the
    wording, is the first block of section 3, and `1.1.0-rc.3`'s moved to its history byte for byte.
14. `docs/CHANGES-FROM-1.1.2.md`: a new row for the lift (old wording, new wording, why). Line 356's row stays.
15. `CLAUDE.md`: its status lines carry the wording. The sessions' own exclusion stays, as Jim's brief says: a session
    never deploys or hosts, and Jim does all server work.
16. `docs/README.md`: the index line carries the wording.

Not changed: `LICENSE.txt`, `README.txt` and `NOTICE`; every tag, its message and its GitHub release; the warnings never
to host the historical source (`README.md`, `SECURITY.md`, `lab/historical-1.1.2/`);
`docs/BUNDLED-MODULE-CERTIFICATION.json`; and every record in `docs/`, this list's sections 1 to 7 among them.
