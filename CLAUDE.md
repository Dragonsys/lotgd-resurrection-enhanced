# CLAUDE.md

Standing rules for Claude Code sessions in this repository. Read this first. A task prompt overrides this file only where it explicitly says so.

## Project

Legend of the Green Dragon - Resurrection. A modern continuation of LoGD 1.1.2 DragonPrime Edition on supported PHP and databases, in PHP on this codebase so that other people can host it.

Phase 3 is complete, merged into `main` at `0d078dff49e790339e0ab0aefdf5b35478bf6419` (PR #1, normal merge commit, 2026-10-23). Phase 4, Release foundation, is complete: its last item, the output buffering fix, was accepted at `8b33edfc8b9cf2f04661d5023011e704a21b485f` (Modern core 40958421349, all 12 jobs; Baseline integrity 40958422672).

Current phase: Released (1.1.0, 2026-12-05, the latest release; 1.0.0, 2026-11-21). `main` is `1.1.1-dev` since maintenance task 24, the first commit after the `v1.1.0` tag: bug fixes and only the tasks Jim names, with no new gameplay or art. After `1.0.0`, bug fixes only (Jim, 2026-11-13) until Jim reopened the project for `1.1.0` on 2026-11-30. Phase 6, Release readiness (2026-11-06 to 2026-11-21; Jim chose it on 2026-11-05), is complete: five test builds (`v1.0.0-rc.1` to `v1.0.0-rc.5`, pre-releases), then `1.0.0`, which Jim cut on 2026-11-21 with the release cut workflow as a full GitHub release marked Latest (tag `v1.0.0` on `5e97a55`; record in `docs/PHASE6-TASK33-1.0.0-VERSION-20261121.md` and `docs/PHASE6-TASK34-20261121.md`). `main` was `1.1.0-dev` (maintenance task 4) until maintenance task 9 set `1.1.0-rc.1`, the first test build of `1.1.0`, before the admin area overhaul (Jim's decision of 2026-12-01). CI accepted it at `380b0de`, and on Jim's "start it" (2026-12-01) the release cut workflow made the tag `v1.1.0-rc.1` and its pre-release (run 46782206307, 2026-12-02T00:50Z; `/releases/latest` stays `v1.0.0`); Jim's server test of it passed on 2026-12-01, on PHP 8.4 with MariaDB 10.11.14 (record in `docs/MAINT9-20261201.md`, "Acceptance and the 1.1.0-rc.1 cut", and `docs/MAINT10-20261202.md`). `main` stayed `1.1.0-rc.1` until maintenance task 18 set `1.1.0-rc.2` (2026-12-04), the second test build; CI accepted it at `13a8da3`, Jim cut it on 2026-12-04 (release cut run 47306870539, tag `v1.1.0-rc.2`, a pre-release) and his server test of it passed (record in `docs/MAINT18-20261204.md`, "Acceptance and the 1.1.0-rc.2 cut"). Maintenance task 19 set `1.1.0-rc.3` (2026-12-04), the third test build; CI accepted it at `5386b90`, but it is not cut there: it is cut once, at maintenance task 22f's commit, on Jim's "start it" after CI accepts that commit (Jim, 2026-12-04 and 2026-12-05; first planned at task 22's commit, `e9faf7c`, which CI accepted, then moved to 22b so that the Debug output staff flag's fix is in it, to 22c, after CI accepted 22b's `9499a4f`, so that the Developer flag's event triggers work in it, to 22d, after CI accepted 22c's `a7f5775`, so that the three items 22c found and did not change are fixed in it: known items are fixed now, not deferred, to 22e, after CI accepted 22d's `73df037`, so that the four items 22d found and did not change are fixed in it, and to 22f, after CI failed 22e's `19f355c` on its new test's own helper, so that the failure and the two items 22e found and did not change are fixed in it: known bugs are fixed before `1.1.0`). CI accepted that commit, `29161f1`, and on Jim's "start it" (2026-12-05) the release cut workflow made the tag `v1.1.0-rc.3` and its pre-release (run 47540290037; `/releases/latest` stays `v1.0.0`); Jim's server test of it passed the same day, upgraded from `1.1.0-rc.2` (record in `docs/MAINT22F-20261205.md`, "Acceptance and the 1.1.0-rc.3 cut"). Maintenance task 23 set `1.1.0` (2026-12-05), the release after the three test builds, with the lift of the public hosting restriction (Jim's decisions of 2026-12-05; `docs/MAINT23-1.1.0-VERSION-20261205.md`); CI accepted it at `075fb1b`, but it is not cut there: it is cut, as a full GitHub release marked Latest, at maintenance task 23b's commit, on Jim's "start it" after CI accepts that commit (Jim, 2026-12-05: the tag message and the package's `INSTALL.txt` are plain text, so they carry the status in the same words with no Markdown, fixed before the cut because a tag message is permanent; `docs/MAINT23B-20261205.md`, `docs/VERSIONING.md`, `docs/RC-CUT-CHECKLIST.md`). CI accepted that commit, `91b7b3d`, and on Jim's "start it" (2026-12-05) the release cut workflow made the tag `v1.1.0` and its full release, marked Latest (run 47575140154; `/releases/latest` is `v1.1.0`; record in `docs/MAINT23-1.1.0-VERSION-20261205.md`, "Acceptance and the 1.1.0 cut", and `docs/MAINT24-20261205.md`). Maintenance task 24, the first commit after the tag, set `1.1.1-dev` (`docs/VERSIONING.md`). Maintenance task 31 (2026-12-08, the owner's decision) made the `dev` branch and set `1.5.0-dev`, this modified version's own numbers from then on, following SemVer 2.0.0. The public hosting gates are two lists since task 18 (Jim's decision J1): the project's gates in `docs/SECURITY-STATUS.md` and the host checklist in `docs/HOST-GUIDE.md`, section 14; keep no third list. Every project gate is met, and since maintenance task 23 the public hosting status is Jim's wording, word for word wherever it is stated (his decisions of 2026-12-05): **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the public. **No independent security review** has been done. In the plain-text places (a tag message, the package's `INSTALL.txt`) it is the same words in the same order with no Markdown (Jim, 2026-12-05, maintenance task 23b). `project.json`'s `public_game_hosting_approved` is true from `1.1.0`, and `commercial_use_approved` stays false, the license being noncommercial (`scripts/validate-project.py` holds both). The independent security review stays undone (J2). The sessions' own rule is unchanged: a session never deploys or hosts (the hard exclusions below), and Jim does all server work. Before `1.1.0` (Jim, 2026-12-01): SMTP is tested against a real mail service, and the update check's daily result is seen on a server; the update check's was seen on Jim's server on 2026-12-02, and SMTP passed on a real mail service on 2026-12-04 (on `1.1.0-rc.2`). It found no sender name in `From`; maintenance task 19 added it (Jim's decision of 2026-12-04), and Jim's retest of one test mail's From header on `1.1.0-rc.3` passed on 2026-12-05. There is no `1.0.1`: the fixes made since `1.0.0` (maintenance task 2 onward) ship in `1.1.0`, which adds only the tasks Jim names (his plan of 2026-11-30 in `ROADMAP.md`, "1.1.0": the limits on sign-ups, commentary and player mail, the fixes of his decisions J4 to J7, SMTP mail, an "update available" notice for administrators with no self-updater, and an admin area overhaul). No new gameplay or art. Each task is one Jim names; its number comes from his brief. Work after `1.0.0` is numbered "Maintenance task N", and its evidence doc is `docs/MAINT<N>-<YYYYMMDD>.md` (Jim, 2026-11-30; the first is `docs/MAINT1-20261130.md`). Numbering from 8 on (Jim, 2026-12-01): 8a is the read-only admin area survey (`docs/MAINT8A-20261201.md`), 9 is the `1.1.0-rc.1` version commit, 10 is CI coverage (the upgrade from the latest full release and the MariaDB 10.11 leg), 11 is Game Settings, 12 its follow-ups (Jim, 2026-12-02), 13 is the staff shell and navigation, 14 the dashboard, and from 15 the rest of `1.1.0` is merged by staff section (Jim, 2026-12-03): 15 Players (accounts, bans, petitions and moderation), 16 World, 17 Game and Records, 18 Docs and `1.1.0-rc.2` (the docs task, J1, among them), 19 the sender name in mail and `1.1.0-rc.3` (Jim, 2026-12-04), 20 the server questions for one-way staff actions, 21 the account editor, 22 the in-game About and License pages, the documents and the rc.3 notes, 22b the Debug output staff flag's fix and the rc.3 inputs again, 22c the Developer flag's event triggers and the rc.3 inputs again, 22d the debug output's color codes, the trigger table's layout, inactive secured events in the trigger list and the rc.3 inputs again (Jim, 2026-12-05), 22e every turned-off event in the trigger list, the normalized chance, `synctable()`'s needless changes, `debug()`'s arrays and the rc.3 inputs again (Jim, 2026-12-05), 22f task 22e's CI failure, the data cache's shared event entry, `enum` and `set` values' case and the rc.3 inputs again (Jim, 2026-12-05), then the rc.3 cut and Jim's server test (2026-12-05), and 23 the `1.1.0` version commit, with the lift of the public hosting restriction (Jim, 2026-12-04 and 2026-12-05), and 23b the status wording without Markdown in the plain-text places, the unused tap-target selector, the shard table's entries and the `1.1.0` inputs again (Jim, 2026-12-05), then the `1.1.0` cut (2026-12-05), and 24 the first commit after the `v1.1.0` tag: the cut recorded and `main` to `1.1.1-dev` (Jim, 2026-12-05). A release after `1.0.0` is cut the same way, only on Jim's go: the version commit, CI's acceptance, then Jim runs the release cut workflow. The release itself (tag, GitHub release, hosting, deploy) stays excluded until Jim says go. Work only on what a task prompt names.

The admin area overhaul (Jim's decisions of 2026-12-01; `ROADMAP.md`, "1.1.0"): the survey's direction B, one staff shell with side navigation and no character panel, a home dashboard, and Settings grouped by task with search, with direction C's setup checklist on the Settings page. Build order: Game Settings; the shell and navigation; the dashboard; accounts and bans; petitions and moderation; the content editors' lists and row actions; modules, game log, stats and referrers; admin docs. Since 2026-12-03 the steps after the dashboard are merged by staff section, as above. Keep these rules in that work:

- The staff shell's footer is the game's own footer, made by the same code and passing the same checks: the credits and license block, the version line with its source link (since maintenance task 28 the version line links the source, in place of View PHP Source; since task 29 the link is "Resurrection Enhanced" and the version), the credit to Resurrection (in the version line since task 30) and the safe frame.
- Retiring a dead settings row comes with an upgrade step, so a fresh install and an upgraded one hold the same data.
- The dangerous settings (ten in Jim's decision; nine since maintenance task 12 took `permacollect` off the form) are confirmed on a page from the server, never a browser dialog, that shows each change as old to new and what it will do, with counts where they are cheap.
- Every action that cannot be undone, a staff member's or a player's, asks on a page from the server (`resurrection_staff_question()`), never a browser dialog; an action that can be set back asks nothing (Jim, 2026-12-04; maintenance task 20 for staff actions, task 21 for the player's own and the browser question's removal, task 22 for a clan founder's Step down; `docs/UI-DESIGN-SPEC.md`, "Staff screens: the pattern").
- The pronoun help is fixed in its text, never in the codes: existing taunts and master lines depend on the codes.
- The settings search works with JavaScript off (every group shown) and within the content security policy.
- Direction C's queue and player case files are a candidate for a later release, not `1.1.0`.

Phase 5, Resurrection UI (2026-10-30 to 2026-11-05; complete, accepted at `4f66f61`), replaced all 1.1.2 skins with one dark fantasy UI and original art: what it changed, task by task, in `docs/PHASE5-SUMMARY-20261105.md`; tasks and status in `ROADMAP.md`; the design contract any UI change builds to in `docs/UI-DESIGN-SPEC.md`.

Direction (Jim, 2026-10-30; `docs/PHASE5-TASK1-DIRECTION-20261030.md`):

- Gameplay, balance, text and UI change only when a task prompt says so. Record every change from 1.1.2 in docs: old behavior, new behavior, and why. Check the historical tag for the old behavior first.
- Fix security and runtime defects whenever found, recorded the same way.
- One new UI replaces all skins. When it lands, every 1.1.2 skin in `templates/` and skin selection are removed, in the task that says so.
- The game gets original SVG art (scenes, creature portraits, item and stat icons, race portraits), drawn by Claude for Jim / Phoenix 2:33 LLC.
- A clean-room rewrite under AGPL-3.0-or-later is a possible future, not started. Do not start it.

The release itself (hosting, tags, GitHub releases, an image, archive-module rights) stays excluded until Jim says go.

## Licensing

- The core stays CC BY-NC-SA 2.0. The original credits stay, visible on every page (the copyright line and license block the templates must carry). `LICENSE.txt` and `README.txt` stay byte-identical to `historical-source-1.1.2`.
- Jim's original art goes in `assets/` under CC BY-SA 4.0, with its own LICENSE file. That file is created in the art task, not before.
- Jim's standalone code, shipped as a separate work, is AGPL-3.0-or-later.
- **Open question for Jim** (S9 was closed without counsel on 2026-11-12; this question is not decided): AGPL code bundled in this repository and run inside the NC core may leave hosts unable to satisfy both licenses. Until Jim decides, label no file AGPL.
- Fonts and other third-party files keep their own licenses (for example SIL OFL for the UI fonts), recorded in `docs/THIRD-PARTY-LICENSES.md`.
- The credit to Resurrection, "based on Resurrection by Phoenix 2:33 LLC and Jim Lunsford" (links to https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection, https://phoenix233.com and https://jimlunsford.com), stays in the template's `footer`, in the version line, and in its `popupfoot`, on its own line after "Resurrection Enhanced, ", both after the 1.1.2 credit line (maintenance task 30, the owner's decision: it replaced the line "A Phoenix 2:33 LLC Project by Jim Lunsford", whose two names and links it keeps). No task removes, hides, shrinks or weakens it or its links (the project's own rule for its tasks). `NOTICE` ("Resurrection") states the credit as section 4(d) of CC BY-NC-SA 2.0 describes it (S9 closed by Jim's decision, 2026-11-12: no legal counsel).
- `prepare_template()` checks the template on every change of the file: 1.1.2's required tags, its XOR copyright tag enforcement and `common.php`'s `$copyright` / `$license` XOR checks (kept exactly; never weaken or rename them), and the credit to Resurrection with its three exact links in both `footer` and `popupfoot`. A template that is missing, unreadable or fails any check is replaced by the safe frame in `src/Ui/SafeFrame.php`, which carries the credit line, the license block and the credit to Resurrection; the notice goes to superusers and the error log (`docs/PHASE5-CLOSEOUT-20261105.md`). Keep the safe frame in code, not under `templates/`, and keep it passing those checks.

## Working branch

- Work on `dev` (the owner's decision of 2026-12-08, maintenance task 31). Each task is a branch from `dev`
  (`feature/`, `fix/`, `docs/` or `chore/`), one coherent commit, opened as a pull request into `dev` and merged as
  "Merge pull request #<n>: <title>". On Gitea the pull request is an AGit push (`git push origin
  HEAD:refs/for/dev/<branch> -o title=... -o description=...`, a one-line description); check that
  `refs/pull/<n>/head` on origin is the branch's commit before merging.
- `main` gets only releases: when the owner says `dev` is ready, a pull request merges `dev` into `main`, the release
  is tagged, then `dev` is deleted and made again from `main`, its first change setting the next `-dev` version.
- After each merge into `dev`, update the owner's LAN test game at `\\192.168.1.10\web\lotgd` from `dev` (the owner's
  request of 2026-12-08): build the package with `scripts/build-release-package.py` and copy its `upload/` folder over
  the game, keeping the game's `dbconnect.php` and its own files. This is the one deploy a session does.
- PR #1 is merged and closed.
- Keep `modernization/core-modernization` as a historical branch. Do not delete it or push to it.
- Never reset, rebase, squash, force-push, or rewrite published history.
- One task produces at most one coherent commit, unless the task prompt says otherwise.
- Publish with a normal non-force `git push`.

Before publishing:

1. Verify the working tree is clean except for intended changes.
2. Verify the remote `main` head matches the task's expected starting SHA. If it moved, STOP and report. Do not overwrite.

## Historical integrity

These must never change. Verify them in every task that publishes.

- Tag: `historical-source-1.1.2`
- Annotated tag object: `51cab4fbe58a234651a3177a56289b18bc152b4d`
- Source commit: `bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`
- Source tree: `4013a0ccc5227e87cd7a22de00b7c322d7aa237c`
- 417 historical files, 11 preservation commits

Use the historical tag to check original behavior. Never modify it.

## Hard exclusions

Never, in any task:

- Touch `vps1.phoenix233.com`
- Deploy, release, tag, or publicly host
- Perform penetration testing, network scanning, credential discovery, or investigation of external systems
- Import archive-only modules or the Cities module
- Adopt or rewrite in a framework (React, Vue, Laravel, Symfony) unless a task prompt says so
- Re-enable a disabled surface: LoGDnet, SQL/PHP console, historical payments, source viewer, legacy recovery
- Do not build a 1.1.2 database migration; installs are fresh only.

Do not start a subsystem the task prompt does not name.

## Versioning

- Resurrection has its own numbers, `MAJOR.MINOR.PATCH`. They do not continue 1.1.2's.
- The first release is 1.0.0. Test builds are `1.0.0-rc.N`.
- Every release must upgrade cleanly from the one before.
- A new setting written by the fresh install, or any other change to the installed schema or rows, needs an upgrade
  step in `upgrades/` (the rules in `upgrades/README.md`) in the same commit. A released database must upgrade to
  exactly what a fresh install gives (Phase 6 task 18's fix: its three sign-in limit settings shipped without one, and
  `0002-signin-limits.php` added it).
- Before every push, run the release upgrade check locally in both its modes, the same way CI does: on an empty test
  database, `python3 scripts/release-upgrade-check.py` and then `python3 scripts/release-upgrade-check.py --release-ref HEAD`,
  with `RESURRECTION_TEST_DB_HOST`, `RESURRECTION_TEST_DB_USER`, `RESURRECTION_TEST_DB_PASSWORD` and
  `RESURRECTION_TEST_DB_NAME` set. Both must pass.
- No 1.1.2 server will be upgraded. All installs are fresh.
- Do not change a version string unless a task prompt says to, or the rule below needs it.
- Keep the version on track with Semantic Versioning 2.0.0 (the owner's request of 2026-12-08; `docs/VERSIONING.md`,
  "This modified version's numbers and branches"): at each merge into `dev`, weigh the change, and if `dev`'s `-dev`
  version is too small for it, set the larger one in that change and tell the owner.

## Configuration file

Which database configuration file the game, `scripts/install.php` and `scripts/upgrade.php` use (Phase 6 task 3, S12; `src/Configuration/ConfigLocation.php`):

1. `LOGD_DBCONNECT` set (not empty): that absolute path, and only it. A `dbconnect.php` in the game's directory is ignored. Missing: the game shows the not-installed page and the installer writes the file there. Unreadable, damaged, or not an absolute path: the S4 operator page (503). A command given another path is refused.
2. `LOGD_DBCONNECT` unset or empty: `dbconnect.php` in the game's directory, as before. A command's path argument works as before.

Keep this order. Never let a docroot file win over `LOGD_DBCONNECT`.

## Install, upgrade and maintenance services

Since Phase 6 task 5a each operation is one service, and the services are the one code path:

- `resurrection_install_run()` (`lib/installer/install_run.php`)
- `resurrection_upgrade_run()` and `resurrection_upgrade()` (`lib/upgrade.php`)
- `resurrection_maintenance_run()` (`lib/maintenance.php`)

The commands (`scripts/install.php`, `scripts/upgrade.php`, `cron.php`) and the web pages (`webcron.php`, `setup.php`) are thin front ends: they parse arguments or the request, read the environment, print and set exit codes or the response, and call the service. Change the behavior in the service, never in one front end. The commands' locks, lock names, JSON and exit codes stay as they are; their existing tests are the proof. The rule that their refusal texts stay word for word was for task 5a's refactor, whose tests proved it changed no behavior. A message may now change on purpose, in the same commit as the tests that pin it (Jim, 2026-11-13; Phase 6 task 17 made the four that named `docs/MODERN-INSTALLATION.md` link the host guide).

## Web setup page

`setup.php` (Phase 6 task 5b; `docs/PHASE6-TASK5B-SETUP-PAGE-20261106.md`) is the browser front end over the install and upgrade services, for hosts without a shell. Keep these rules:

- It answers only while the game is not installed (no configuration file, or one whose database is empty) or its database is behind. Every other state is the empty 404 with no cookie. The mode is decided again on every request. The one exception is the maintenance choice on the install's last screen, which needs that install's grant.
- It never loads `common.php`. It always sends the enforced CSP, `Cache-Control: no-store` and `X-Robots-Tag: noindex`.
- Every change needs the token file `resurrection-setup.php` and the value it holds typed on the page:
  - The file sits beside the `LOGD_DBCONNECT` file when that is set, else in the game folder, never both.
  - Line 1 is the guard line, line 2 is `rzsetup-` plus 32 base32 characters, and an optional line 3 is exactly `https-terminated-upstream`.
  - It holds at most 128 bytes, is read with a bounded read and is never included.
  - It is refused when it has fewer than 12 distinct characters, is more than 60 minutes old or is more than 5 minutes ahead.
  - The value is compared with `hash_equals()`. The file is used once: it is deleted on success, and its key is recorded in `setup_tokens_used`.
  - Upgrade also needs an `SU_MEGAUSER` login and password and the backup box.
- Plain HTTP is refused unless `REMOTE_ADDR` is the machine itself. `X-Forwarded-Proto` counts only with the file's third line.
- Failures are capped at 10 in 15 minutes per token file: in `faillog` for an upgrade, in the guarded counter file for an install.
- The token, the passwords and the maintenance secret never go in a URL, log, error page, session or saved page. Mark parameters that carry them `#[\SensitiveParameter]`. A page that shows a secret once uses `resurrection_secret_output()` (`lib/pageparts.php`).
- Screens use the operator frame with the full credits. The credits are copied into `lib/setup/credits.php`, and `SetupCreditsTest` keeps them byte-identical to `common.php`'s. Every change is POST plus CSRF, with no inline script or style.

## Account mail

Account mail (S11; Phase 6 task 13a, `docs/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md`, `lib/account_mail.php`,
`account.php`). Keep these rules:

- Every email goes through `resurrection_send_email()` (`lib/systemmail.php`). Nothing else calls `mail()`;
  `MailMessageTest` fails otherwise. Its headers stay fixed, and no player or request value goes into one.
- A link in a mail comes only from `resurrection_server_url()` (the `serverurl` setting), never from `Host`,
  `SERVER_NAME` or any other request value. Account mail needs an `https` server URL.
- A token is 32 random bytes, base64url. Only its SHA-256 hash is stored. Its shape is checked before any lookup; it is
  bound to its purpose, account, address and `authversion`, expires, opens at most 5 times and is used once.
- Every parameter that carries a token, or a mail body that holds one, is `#[\SensitiveParameter]`.
- `account.php` takes the token out of the request before `common.php` runs and exchanges it for a session grant and
  a 303 to a clean address. A token never goes in a page, a log, a session, a saved page or a referer record. Every
  link that cannot be used gets the one fixed 400 page.
- Limits are keyed on `REMOTE_ADDR` only, never a forwarded header, and count every request whether or not an account
  matched.
- The switch turns on only when every condition holds; turning it off is always allowed. `requirevalidemail` reads as
  on only while account mail is effectively on (`resurrection_locked_settings()`, task 13c); never make it hold
  without account mail, or nobody could sign up and confirm.
- Password recovery (task 13b, `lib/account_recovery.php`): every forgot-password request that passes CSRF gets the
  same page, status, headers and cookies, whatever it matched. Its work (limits, lookup, token, mail) runs after the
  page is complete (`resurrection_account_after_response()`), with the 1.5-second floor where the server cannot finish
  a response early. A recovery mail goes only to an address verified for the account. `account.php` pages show no
  time-dependent footer (`RESURRECTION_QUIET_FOOTER`); keep them free of anything that differs per request.
- Verification and the address change (task 13c, `lib/account_verify.php`, `lib/prefs_email.php`): an address is
  verified only while `emailverified` equals `emailaddress`, so any change leaves it unverified. `saveuser()` never
  writes `emailaddress`, `emailverified` or `emailvalidation`; an address changes only through Preferences' section
  (the current password, the anchored check, `blockdupeemail`; while account mail is on only by a confirmed link to
  the new address) or the user editor. Every confirm page acts only on a POST. While account mail is on, notification
  mail goes only to verified addresses (`resurrection_account_mail_notify_allowed()`).
- Tests and CI never send mail. Every test web server runs with a mail capture (`tests/tooling/mail_capture.py`;
  `start_php_server()` refuses one without); PHPUnit runs with `sendmail_path=/bin/false` (CI's `ini-values`;
  `MailCaptureGuardTest` and `test_mail_capture.py` fail otherwise). A test that needs a message uses a capture.

## Tests

- Never remove, skip, or weaken an existing test to get a pass.
- Prefer fast tests: PHPUnit, static/inventory tests, narrow helper tests.
- Add HTTP tests only when needed. Each one adds to a shard's runtime.
- A new test should fail without the fix and pass with it. Show both.
- Do not claim a result you did not run. Local results are supporting evidence only. Supported acceptance comes from CI.
- Never weaken a correct production guard to make a test pass. When a test hits a real 409 or rejection, check the fixture first. Past failures came from fixtures in invalid states, not from bad guards.
- PHPUnit runs the files in name order on an empty database, and `FreshInstallTest` installs it. A PHPUnit test that
  needs the installed database must sort after `FreshInstallTest` (the account mail tests are `Mail*Test` for that).
- Tests and CI never ask GitHub or any other outside host (maintenance task 7's update check). `FreshInstallTest`
  checks that the fresh install has the check on and turns it off for the rest of the suite; a test that installs a
  fresh game and then runs daily maintenance turns it off first (`test_web_ops_http.py`); a test that runs a check
  names its own local HTTPS server and CA in the configuration file (`UPDATE_CHECK_URL`, `UPDATE_CHECK_CAFILE`), as
  `UpdateCheckTest` and `test_update_check_http.py` do.
- The LoGD game day rolls over every 24/`daysperday` hours: with the default 4 and the installer's midnight epoch, at 00:00, 06:00, 12:00 and 18:00 UTC. The web test harness pins the clock (`game_epoch`) when each shard starts, so a shard has a full game day of headroom. Tests that exercise New Day or rollover move the clock explicitly and restore it. Long-running tests must read the authoritative day from the application, not cache it.
- Keep failed CI runs on record. Never present a superseded run as acceptance.
- No test may skip in CI. A check that needs a tool CI lacks is a local script check, recorded in the evidence doc
  (Phase 6 task 17's CI fix: the favicon redraw is `python3 scripts/art/build_favicon.py --check`, not a test). The
  shard runner fails a shard with any skip, and PHPUnit runs with `failOnSkipped`. Baseline integrity is the one
  exception, by design: it runs every tooling test on the runner's PHP 8.3 with no database, so the tests that need
  PHP 8.4 or the database skip there, and each of them runs, unskipped, in its Modern core shard.
- A test that reads a PHP subprocess's output fails on any PHP message and shows both of its streams (maintenance task
  22f): its code throws on a message, as the game's own error handler does (`PHP_STRICT` in
  `tests/tooling/php_runtime.py`), and it reads the output through `php_output()`, `php_json()` or `php_line()` there,
  or, in PHPUnit, asserts the exit code and an empty stderr with both streams in the message.
- Before a push, run the new and changed tests with the local extras hidden, so a skip shows up locally: the shard
  that holds each one (`python3 scripts/tooling-shards.py --shards 5` lists them) as
  `PLAYWRIGHT_BROWSERS_PATH="$(mktemp -d)" python3 scripts/tooling-shards.py --shards 5 --shard N`, which hides
  Playwright's browsers and fails on any skip, and PHPUnit as usual, which fails on any skip.

Local verification, proportionate to the change:

- Focused PHPUnit and HTTP regressions for touched areas
- PHP lint
- Both PHPStan gates (`phpstan.neon`, `phpstan-new.neon`)
- Composer validate, install, audit
- Historical verifier and project validator
- Repository hygiene and whitespace

Local shard runs, through `scripts/tooling-shards.py` (Jim's decision of 2026-12-03, under "Local toolchain notes"): all five shards on PHP 8.4 with MariaDB 10.11; on the other two legs only the task's new and changed tests. CI runs the full suite on every leg, and CI is the acceptance.

## CI

Supported matrix (the third leg since maintenance task 10, Jim's decision of 2026-12-01: production runs MariaDB 10.11, and Debian 12 and Ubuntu 24.04 ship it):

- PHP 8.4 / MariaDB 11.4
- PHP 8.5 / MySQL 8.4
- PHP 8.4 / MariaDB 10.11

Workflows: Modern core, Baseline integrity.

Modern core runs per leg: one `checks` job, five `http` shard jobs, and one `result` job, the same jobs and the same suite on every leg: 21 jobs in all, three legs of 7 (maintenance task 10; 14 before, from Phase 6 task 9; 12 before that). Acceptance is all 21 Modern core jobs plus Baseline integrity. `checks` runs the full PHPUnit suite; an `http` job runs only `FreshInstallTest`, the install its shard needs, then its shard. `scripts/tooling-shards.py` assigns every Python test to exactly one shard, and `tests/tooling/test_tooling_shards.py` fails if a test is dropped or doubled.

- Do not change the 60-minute timeout unless the task prompt says to. Never raise it to fit more tests. Keep every job under 21 minutes where you can: it is a guideline, not part of acceptance, and there is no sixth shard (Jim's decisions of 2026-11-20). When the slowest nears it, refresh `tests/tooling/shard-durations.json` with `scripts/tooling-shards.py --refresh-durations` from every `http` job log of at least two runs, every leg.
- New tests are assigned automatically. Do not hand-edit shard lists.
- Plain `unittest discover` runs tests in name order, so a web test that needs WebPlayer must not rely on running after `test_create_login_rotate_render_logout` unless the shard runner orders it. Run local serial checks through `scripts/tooling-shards.py`.
- Do not rerun old workflows. Do not dispatch duplicates.
- After publishing, inspect each workflow once. Optionally once more later.
- Pushing while the previous Modern core run is still going cancels that run (`cancel-in-progress`). When that happens, the previous candidate is accepted through the first accepted descendant, recorded as such.
- If Modern core is still running, STOP and report CI PENDING. Do not wait for the full suite.
- Acceptance requires all three matrix legs (all 21 Modern core jobs) and Baseline at SUCCESS, with actual totals. Never substitute predecessor totals.
- If a job fails, record the failing test, assertion, expected vs actual, and duration from the logs.
- If the log hosts are blocked, say so and ask Jim to paste the failing step's output. Do not guess.

## Roadmap

`ROADMAP.md` is the high-level plan. When a task closes or opens a checklist item, update `ROADMAP.md` in the same commit.

## Serialized state

Inventory (94 / 48 / 39 / 54 / 1 at `5bdba80`; 91 / 44 / 38 / 52 / 1 at `c00f2d1`; 94 / 45 / 38 / 55 / 1 from `54e22e6`, recounted at the merge gate; see `docs/SERIALIZED-STATE-AUDIT.md`): 86 sites, 44 files, 38 serialize writers/checks, 47 ScalarState reads, 1 centralized unserialize, recounted at maintenance task 22e (2026-12-05), which added one ScalarState read in `lib/output.php` (`debug()`'s arrays, `resurrection_debug_dump()`). It was 85 / 44 / 38 / 46 / 1, recounted at maintenance task 21 (2026-12-04), which added one ScalarState read in `lib/account_stored_values.php` (the account editor's stored values); 84 / 43 / 38 / 45 / 1, recounted at maintenance task 18 (2026-12-04) at `09a380e`; 83 / 43 / 38 / 44 / 1 after `src/Security/PaymentInfo.php` was removed with `paylog.php` (2026-10-24; 84 / 44 / 38 / 45 / 1 after `lib/mail.php` was removed), until Phase 6 task 26 (`8ab8888`) added one ScalarState read in `lib/newday_daily.php`.

Recompute only if serialized-state source changes. Never change counts by assumption.

## Documentation

- Evidence lives in `docs/`.
- Append new evidence. Do not rewrite historical checkpoint entries.
- Update docs only when facts change.
- `docs/SECURITY-STATUS.md` is a living record, one current row per security area, with the public hosting gates as a checklist (Phase 6 task 10, S13). A task that changes a security control updates that control's row, and the checklist if a gate moves, in the same commit. Where the record and the code disagree, the code wins: fix the record and list the fix in the task's evidence doc. Its "History (as recorded)" sections stay as written.
- `docs/MODULE-AUTHOR-GUIDE.md` tells module authors the rules (S10). A task that adds or removes a hook, or changes a helper, class, constant or setting it names, updates it in the same commit; `tests/tooling/test_module_author_guide.py` fails otherwise.
- Any statement of the credit or of what a host must do stays within the licenses (Phase 6 task 11, Jim's decision of 2026-11-12): the credit in the words of section 4(d) of CC BY-NC-SA 2.0 (4(c) is the noncommercial clause), the host's duties quoted from `LICENSE.txt` and the legal code, the template check and the safe frame described as how the software behaves, and no added term, condition or penalty. `tests/tooling/test_credit_wording.py` checks the shipped documents.

## Local toolchain notes

- The ondrej PHP PPA is blocked. Use the GitHub-hosted PHP builds that setup-php uses.
- Composer dist downloads may need GitHub auth. Fall back to source installs.
- Local MariaDB 10.11 works as a disposable test database, and since maintenance task 10 it is a CI leg (the official `mariadb:10.11` image). Supporting evidence only.
- PHPUnit expects an empty database, as in CI. Recreate the disposable DB before a full PHPUnit run.
- Whenever a task adds or changes tests, PHPUnit must pass locally on both supported PHP versions, 8.4 and 8.5, before publishing (install the 8.4 build beside 8.5 and run `php8.4 vendor/bin/phpunit`). Task 10's tests passed on 8.5 and failed on 8.4 in CI: they used `Dom\ParentNode::$children`, which exists only from PHP 8.5.
- Local runs before a push (Jim's decision of 2026-12-03, made during maintenance task 15; it replaces the rule that
  asked for every leg in full):
  - Run the full suite, all five shards, on PHP 8.4 with MariaDB 10.11, the stack Jim's server runs.
  - On PHP 8.4 with MariaDB 11.4 and on PHP 8.5 with MySQL 8.4, run only the task's new and changed tests.
  - Always run PHPUnit on PHP 8.4 and 8.5, the release upgrade check (both modes) and the Baseline-style run.
  - CI runs the full suite on all three legs and is the acceptance.
  For each leg, put a folder first on `PATH` whose `php` is that version (the tests start `php` from `PATH`; Phase 6
  task 13a's fix: a test that passed on 8.5 failed on 8.4 in CI, where PHP 8.4's `mail()` prints no warning), start a
  fresh database of that leg's server, install it with `vendor/bin/phpunit tests/unit/FreshInstallTest.php`, then run
  the shards or the tests:
  `PATH=<folder whose php is 8.4>:$PATH RESURRECTION_TEST_DB_HOST=<MariaDB 10.11 host:port> RESURRECTION_REQUIRE_PHP=1 python3 scripts/tooling-shards.py --shards 5 --shard N`.
- PHPUnit needs `sendmail_path=/bin/false` locally too, and it can only be set at startup: put it in an ini file in a
  folder named by `PHP_INI_SCAN_DIR` (for example `PHP_INI_SCAN_DIR=":/path/to/ini"`). `-d` does not reach the child
  processes the tests start.
- Every local run uses CI's ini values (maintenance task 22f): the same ini file holds `error_reporting=-1` and
  `display_errors=1` beside `sendmail_path=/bin/false`, the three values of CI's setup-php `ini-values`, for PHPUnit,
  the shards, the release upgrade check and every other local run. Task 22e's new test passed locally, where the
  default `php.ini` hid the message, and failed in CI, where PHP printed a deprecation on the subprocess's stdout before
  its JSON.
- Run the Python tooling tests from `tests/tooling` or through `scripts/tooling-shards.py`. As root, the test servers
  run as `nobody`, so a copy of the tree, and the folder put first on `PATH` for a PHP version, must sit where
  `nobody` can read them (not under a mode-700 folder).
- Move temporary fixture/config leftovers out of the repo before lint and commit.
- Remove each local MySQL container's data volume with the container (`docker rm -f -v`). Leftover volumes filled the session disk and stopped MySQL from starting.

## Report format

End every task with a compact report:

1. Status line in caps (for example: CANDIDATE PUBLISHED, CI PENDING)
2. Starting SHA and whether it matched
3. What was found
4. Files changed, or "none"
5. Tests added or changed
6. Local verification results
7. Published SHA, if any
8. Remote main head
9. CI run IDs and states, if any
10. Historical integrity
11. Phase / public hosting verdicts
12. Exact next task

Then STOP.
