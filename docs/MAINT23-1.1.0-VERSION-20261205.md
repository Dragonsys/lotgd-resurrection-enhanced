# Maintenance task 23: the `1.1.0` version commit, with the lift of "not certified for public game hosting"

2026-12-05. Made from `29161f1d44460a3e28e973fe0cc0a18751c943a6` (`29161f1`), which matched the remote `main` when the
task began and again before the push. One commit, by `docs/RC-CUT-CHECKLIST.md` sections 0 and 1, in the shape of
`PHASE6-TASK33-1.0.0-VERSION-20261121.md`. It records maintenance task 22f's acceptance, the `1.1.0-rc.3` cut, Jim's
server test of it and his decisions of 2026-12-05; sets the version to `1.1.0`, the release after `1.0.0` and three
test builds (DO 1); lifts "not certified for public game hosting" in Jim's words, word for word, in every living place
that states the status (DO 2); links the live game from the README (DO 3); removes a function nothing called (DO 4);
refreshes the shard timings (DO 5); brings the case study, the changelog and the release notes to `1.1.0` (DO 6 to 8);
writes `1.1.0`'s tag message (DO 9); checks that the release upgrade check now covers `v1.1.0-rc.3` (DO 10); brings the
living notes, the roadmap and `CLAUDE.md` up to date (DO 11); and makes a stand-in cut of the package (DO 12).

This commit makes no tag and no release, does not run the release cut workflow, and touches no tag or release. The cut
of `v1.1.0` follows on Jim's "start it" once CI accepts this commit (the checklist's sections 2 to 5). No gameplay,
balance or art changes, and no page's text but the version it shows. Nothing in the installed schema or rows changes,
so there is no upgrade step: a `1.1.0-rc.3` database needs none. Everything below was measured on local disposable
copies with synthetic data; no mail went anywhere but a local capture.

## Recorded first

In `docs/MAINT22F-20261205.md`, "Acceptance and the 1.1.0-rc.3 cut (recorded in maintenance task 23, 2026-12-05)"
(appended), `ROADMAP.md` (tasks 22e and 22f and the rc.3 cut ticked, Jim's decisions and this task added), the cut
checklist (rc.3's items in sections 0, 2, 3 and 4 ticked, section 5's next commit named) and `CHANGELOG.md` (rc.3's
date):

- **Task 22f accepted** at `29161f1`: Modern core 47536621823, all 21 jobs on their first attempt, the slowest 22:40
  (PHP 8.5 / MySQL 8.4 `http (2)`, over the 21-minute guideline, which is not part of acceptance); the run took 22:50,
  15:30:47Z to 15:53:37Z. On all three legs the release upgrade check upgraded `v1.1.0-rc.2`, `v1.0.0` and `HEAD` to
  "the same schema and data as a fresh install (41 tables)". Baseline integrity 47536621839. Task 22e's `19f355c` is
  accepted through it; its failed run, Modern core 47524115306, stays on record.
- **The `1.1.0-rc.3` cut,** on Jim's "start it" (2026-12-05): release cut run 47540290037. The tag `v1.1.0-rc.3`, tag
  object `ceece1b84de2a2a6cc4c1cbb90ae21d84e599584`, on `29161f1`, its message 1,251 bytes, SHA-256 `6235449c…1875`,
  the checklist's block byte for byte. The release, a pre-release, not a draft, not Latest, published
  2026-12-05T16:09:10Z; `/releases/latest` stays `v1.0.0`. The zip, 4,506,276 bytes, SHA-256 `90544c09…5f3d`, the same
  as task 22f's builds, and its `.sha256`, 121 bytes, which matches.
- **Jim's server test of `1.1.0-rc.3`** (2026-12-05), upgraded from `1.1.0-rc.2`: 27 checks, all passed, the From
  header's sender name among them (the retest before `1.1.0`).
- **The remote at the start:** `main` at `29161f1`, 10 tags and 9 releases, `/releases/latest` `v1.0.0`; the older tags
  unchanged (`v1.1.0-rc.2` `b382629a`, `v1.1.0-rc.1` `341cc6ff`, `v1.0.0` `d096f193`, `historical-source-1.1.2`
  `51cab4fb`).

## Jim's decisions (2026-12-05, in his brief for this task)

1. Nothing else before the `1.1.0-rc.3` cut, which is made at task 22f's commit (done: above).
2. The Dwarf race module's Grizzly Bear stays where the 1.1.2 module puts it, and stays a known issue.
3. The lift of "not certified for public game hosting", in this task, with this status wording, used word for word
   wherever the status is stated:
   **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
   host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
   public. **No independent security review** has been done.
4. `commercial_use_approved` stays false. The license is noncommercial.

Below, "the wording" is decision 3's status, exactly as written there.

## 1. The version (DO 1)

By the checklist's section 1 and `docs/VERSIONING.md`:

| Place | Was | Now |
|---|---|---|
| `src/Version.php`, `CURRENT` | `'1.1.0-rc.3'` | `'1.1.0'`: the footer and the home page show "Resurrection 1.1.0, based on LoGD 1.1.2 Dragonprime Edition", and `Version::docRef()` links the documents at `v1.1.0` |
| `project.json` | `version` `1.1.0-rc.3`, `phase` `release-candidate` | `1.1.0`, `released` (a release, `scripts/validate-project.py`'s `phase_problem()`) |
| `docs/VERSIONING.md` | "Current version: `1.1.0-rc.3`"; the tag paragraph up to rc.3's version commit | "Current version: `1.1.0`"; the rc.3 cut at `29161f1`, and 1.1.0's version commit, whose tag goes on it once CI accepts it; `1.1.0`'s phase `released`; "(today `v1.1.0-rc.3`)" for the newest tag the upgrade check reads |
| `tests/tooling/test_version.py` | pins `1.1.0-rc.3`, `release-candidate` | pins `1.1.0`, `released`; `('1.1.0', 'released')` passes and `('1.1.0', 'release-candidate')` fails |
| `docs/RELEASE-NOTES-1.1.0.md` | the draft | the release's notes, dated by this commit (section 8) |
| `README.md`, `SECURITY.md` | "`main` is `1.1.0-rc.3`", a test build | "`main` is `1.1.0`", the release, with the wording (section 2) |
| `ROADMAP.md`, `docs/CHANGES-FROM-1.1.2.md` | | the version commit recorded (sections 2 and 11) |

The checks of section 1 are in section 15. `docs/RELEASE-NOTES-1.1.0.md` is 39,893 bytes (section 8).

## 2. The lift (DO 2)

`git grep` over the tree, at `29161f1` and again on this commit, for "not certified", "certified for public",
"public_game_hosting_approved", "hosting is not approved", "fit to host", "public hosting" and "gates", and the gap
list's section 7 read place by place. Every living place that states the status now states it in the wording, word for
word: `README.md`, `SECURITY.md`, `docs/SECURITY-STATUS.md`, `ROADMAP.md`, `docs/HOST-GUIDE.md`,
`docs/MODERN-INSTALLATION.md`, `docs/RC-CUT-CHECKLIST.md`, `docs/RELEASE-NOTES-1.1.0.md`, `docs/README.md`,
`CLAUDE.md`, `CHANGELOG.md`, `docs/HOW-IT-WAS-BUILT.md`, the package's `INSTALL.txt` and `1.1.0`'s tag message. No
living file says "not certified for public game hosting" (`test_public_hosting_lists.py`, section 13).

### Every place, old and new

1. **`README.md`, Status.**
   - Old: "**Not certified for public game hosting.** Resurrection has had no independent security review. What stands
     between a server and a public game is in two lists: the project's gates, met or open with their evidence (…), and
     the host checklist that each host completes on their own server (…). Jim's plan lifts "not certified" in the
     `1.1.0` version commit, on his go; "no independent security review" stays ([roadmap](ROADMAP.md#110))."
   - New: the wording as its own bullet, then "The two lists: the project's gates, each met with its evidence (…), and
     the host checklist (…)."; the Version bullet says `main` is `1.1.0`, the release after `1.0.0`, cut once CI accepts
     its version commit and Jim gives the word; and a new bullet links the live game (section 3).
   - "fit to host again" (the gap list's D7) left the README in maintenance task 22; nothing to change there now.
2. **`SECURITY.md`.**
   - The banner. Old: "**NOT CERTIFIED FOR PUBLIC GAME HOSTING.** Resurrection has had no independent security review,
     and the project's public hosting gates are not all met (below)." New: the wording.
   - The supported line. Old: "`1.1.0-rc.3`, the third test build of `1.1.0`: not the release, with no independent
     security review, and not certified for public game hosting." New: "`1.1.0`, the release after `1.0.0`, at its
     version commit: it is cut once CI accepts that commit and Jim gives the word, and until then the latest release is
     `1.0.0`."
   - The scope. Old: "the project's open gates (below)". New: "the independent security review, which has not been done
     (below)".
   - "Public hosting status". Old: "… Two of the project's gates are open: an independent security review, of which
     there has been none, and Jim's decision to lift the restriction. `project.json` keeps
     `public_game_hosting_approved` at `false`." New: "… Every project gate is met, and on Jim's decision of
     2026-12-05 the restriction is lifted in `1.1.0`'s version commit (maintenance task 23): `project.json` sets
     `public_game_hosting_approved` to `true`, and `commercial_use_approved` stays `false`, as the license is
     noncommercial. The independent security review stays undone (Jim's decision J2), and hosting is approved without
     it. The status, in the maintainer's words:", then the wording as its own paragraph.
3. **`docs/SECURITY-STATUS.md`.**
   - The banner. Old: "**NOT CERTIFIED FOR PUBLIC GAME HOSTING.** Resurrection has had no independent security review,
     and `project.json` keeps `public_game_hosting_approved` at `false`. Resurrection is a showcase project, …". New:
     the wording, then "`project.json` sets `public_game_hosting_approved` to `true` from `1.1.0` (Jim's decision of
     2026-12-05, maintenance task 23), and `commercial_use_approved` stays `false`: the license is noncommercial.
     Resurrection is a showcase project, …".
   - The gate rule. Old: "Met: … Open: not done. All must be met, and Jim must decide, before
     `public_game_hosting_approved` changes; lifting the restriction is a later task (the places its wording changes:
     `PUBLIC-HOSTING-GAP-LIST-20261130.md`, section 7)." New: "Met: … Every gate is met, and on Jim's decision of
     2026-12-05 the restriction is lifted as of `1.1.0` (…): `project.json` sets `public_game_hosting_approved` to
     `true`, and `scripts/validate-project.py` holds it true from `1.1.0` and `commercial_use_approved` false. The
     independent security review is not a gate: it stays open, under "Open" below (Jim's decision J2), and hosting is
     approved without it. … The status, word for word wherever it is stated:", then the wording.
   - The gates. Old: two open items, the independent review and "Jim's decision to lift the restriction, and the lift
     task that changes its wording (the gap list's D6 and D7 wait for it)". New: under "The decision:", Jim's decision
     and the lift, each met with this record as evidence; under "Open, and not a gate:", the independent review, its
     line adding "Public hosting is approved without it, by the maintainer, as of `1.1.0` (Jim's decision of
     2026-12-05)"; the documents' D5 item reads "the public hosting status", and a new met item holds D6 and D7.
   - The "updated at" list: the banner, the gates and the rule at this task, and the Modules row at task 22e, which
     that task changed and the list missed (a record fix).
   - The row "Outgoing connections" names the independent review "(below)", not "(gate below)": it is no longer a gate.
     The row's control and status are unchanged.
   - "History (as recorded)" is unchanged.
4. **`ROADMAP.md`.**
   - "Public hosting". Old: "Public hosting is not approved: Resurrection is not certified for public game hosting, and
     it has had no independent security review. Release readiness does not equal hosting. … Lifting the restriction is
     a later task, on Jim's decision; the places its wording changes are in
     `docs/PUBLIC-HOSTING-GAP-LIST-20261130.md`, section 7." New: the wording, then the lift and the two flags, the two
     lists, the review undone (J2), the gap list's section 8, and the sessions' own rule (they never deploy or host).
   - "Where it stands" ends with the wording; the opening line's "makes it run, and fit to host, on today's PHP and
     databases" reads "makes it run on today's PHP and databases, for other people to host" (D7).
   - Jim's decisions of 2026-12-04 that name "not certified for public hosting" are records of those decisions, kept
     as written.
5. **`docs/HOST-GUIDE.md`.**
   - The top. Old: "**Public hosting is yours to decide.** Resurrection is a showcase project, released at `1.0.0`,
     with `1.1.0` to follow. It is not certified for public game hosting, and it has had no independent security
     review. Two lists say … each marked met or open with its evidence …". New: the wording as its own paragraph, then
     "**Opening your game to the public is yours to decide.** Resurrection is a showcase project, released at `1.0.0`,
     with `1.1.0` its next release. Two lists say … each marked met with its evidence …".
   - Section 6, the limits that are not the game's. Old: "Anything beyond these, such as a CAPTCHA or limits at the web
     server, is yours (see the top of this guide)." New: "… is yours: the host checklist's "Abuse control: your part"
     ([section 14](#14-the-host-checklist))."
   - Section 14. Old: "Resurrection is not certified for public game hosting, and it has had no independent security
     review. What stands between … each marked met or open with its evidence …". New: the wording, then "What stands
     between … each marked met with its evidence …".
6. **`docs/MODERN-INSTALLATION.md`.**
   - The opening. Old: "Public hosting is not approved: the project's gates are in …". New: the wording, then "The
     project's gates are in …".
   - "Local use only, not for hosting." Old: "Public hosting is not approved: the project's gates are in …". New: "To
     host a game, follow the host guide instead: the project's gates are in …".
   - The last line. Old: "A successful install does not approve public hosting." New: "A successful install is not the
     host checklist: each host completes that on their own server before opening a game to the public."
7. **`docs/RC-CUT-CHECKLIST.md`.**
   - Section 1's step. Old: "`README.md` and `SECURITY.md`: … still saying it is a test build (or, for a release, the
     release) and not certified for public hosting." New: "… with the public hosting status, since maintenance task 23
     in Jim's words, word for word wherever it is stated (his decision of 2026-12-05):", then the wording.
   - Section 3: `1.1.0`'s tag message is the first block, with the wording (section 9); `1.1.0-rc.3`'s, which says "it
     is not certified for public game hosting", moved under "History" byte for byte, as every earlier message did.
8. **`docs/RELEASE-NOTES-1.1.0.md`, Status.** Old: "**Not released yet.** …", "**No independent security review** has
   been done." and "**Not certified for public game hosting.** `project.json` keeps `public_game_hosting_approved` at
   `false`. What stands between …". New: the wording as the first bullet; "The two lists:" with the flags; "A full
   release, marked Latest, after `1.0.0`; …". The opening paragraph points to "Status" instead of stating it.
9. **`docs/README.md`.** The security record's line. Old: "… the public hosting gates (the host's own are the host
   checklist, `HOST-GUIDE.md`, section 14)." New: "… gates, each met (…). The status, in the maintainer's words:", then
   the wording.
10. **`CLAUDE.md`.** Old: no statement of the status beyond the two lists. New: the status sentence, with the wording,
    the two flags and "The sessions' own rule is unchanged: a session never deploys or hosts (the hard exclusions
    below), and Jim does all server work." The hard exclusion "Deploy, release, tag, or publicly host" stays.
11. **`CHANGELOG.md`.** `1.1.0`'s entry ends with its public hosting status, the wording (old: none).
12. **`docs/HOW-IT-WAS-BUILT.md`.** Task 23's account carries the wording (old: none).
13. **The package's `INSTALL.txt`** (`scripts/build-release-package.py`, `docs/package/INSTALL.txt`; the gap list's
    D6).
    - Old: a test build's line said "A test build: a candidate for hosts and players to try. It is not the release, it
      has had no independent security review, and it is not certified for public game hosting."; a release's said
      "A release of Legend of the Green Dragon - Resurrection." and nothing of the status; a `-dev` build's said "A
      release of …" too.
    - New: the line says only what the build is ("A test build: a candidate for hosts and players to try. It is not
      the release.", "A release of Legend of the Green Dragon - Resurrection.", or, for a `-dev` build, which the
      release cut workflow never builds, "A development build: not a release and not a test build."), and under it, for
      every build, the wording, from `docs/package/INSTALL.txt`, wrapped at 80 columns.
    - In this plain-text file, as in the tag message, the wording keeps its asterisks, as Jim wrote it.
14. **`local/compose.yaml`.** Old: "LOCAL USE ONLY, not for hosting. … Public hosting is not approved (ROADMAP.md,
    "Public hosting")." New: "LOCAL USE ONLY, not for hosting. … To run a game on a web server, follow the host guide
    (docs/HOST-GUIDE.md) instead." It stays for local use only.
15. **`project.json`.** `public_game_hosting_approved`: `false` to `true`. `commercial_use_approved`: `false`,
    unchanged.
16. **`scripts/validate-project.py`.** Old: `require(meta['public_game_hosting_approved'] is False and
    meta['commercial_use_approved'] is False, 'Foundation approval flags must remain false')`. New:
    `approval_problem()`: `commercial_use_approved` must be `false` (the license is noncommercial), and
    `public_game_hosting_approved` must be `true` from `1.1.0` (`HOSTING_APPROVED_FROM`) and `false` before it, by the
    order of `docs/VERSIONING.md` (`-dev`, the test builds, the release). Anything but the JSON booleans is refused.
17. **`docs/CHANGES-FROM-1.1.2.md`.** A new section for this task, with a row "The public hosting status" (1.1.2: none;
    until this commit: the old wording and the flag; now: the wording, word for word, and the flags; why: Jim's
    decision of 2026-12-05). The Phase 6 row "The host guide's hosting note" stays as written.
18. **`1.1.0`'s tag message** carries the wording (section 9).

### Records left as written

Every record that stated the old status stays as it was at `29161f1`, or only gains an appended section: 24 at the
lift, which `test_public_hosting_lists.py` lists from `29161f1` and checks.

- Appended, nothing rewritten: `docs/MAINT22F-20261205.md` (its acceptance, the cut, the server test, the decisions) and
  `docs/PUBLIC-HOSTING-GAP-LIST-20261130.md` (section 8, the lift, place by place against its section 7).
- Unchanged: `MAINT9-20261201.md`, `MAINT18-20261204.md`, `MAINT22C-20261205.md`, `MAINT22D-20261205.md`,
  `MAINT22E-20261205.md`, `PHASE6-RC-READINESS-20261106.md`, `PHASE6-TASK7-RC-MATERIALS-20261107.md`, the Phase 6
  version commit records (tasks 14, 21, 23, 25, 29 and 33), and the notes of all nine published builds,
  `RELEASE-NOTES-1.0.0-rc.1.md` to `RELEASE-NOTES-1.1.0-rc.3.md` with `RELEASE-NOTES-1.0.0.md`, the bodies of their
  GitHub releases.
- Unchanged in living files: `docs/SECURITY-STATUS.md`'s "History (as recorded)"; the cut checklist's tag messages kept
  as history and its done items; the changes ledger's earlier rows; `ROADMAP.md`'s earlier decisions and items.
- Not touched, as the brief says: `docs/BUNDLED-MODULE-CERTIFICATION.json` (its "NOT CERTIFIED" lines are about legacy
  schema upgrades, not hosting); the warnings never to host the historical source (`README.md`, `SECURITY.md`,
  `lab/historical-1.1.2/`); `LICENSE.txt`, `README.txt` and `NOTICE`; every tag and release.

## 3. The live game (DO 3)

`README.md`, Status: "- **Play it:** the live game is at
[legendofthegreendragon.com](https://legendofthegreendragon.com/)." (the command chat's item for this task, recorded in
`MAINT22B-20261204.md`: as Jim's GitHub profile links it, in the commit that lifts the restriction). It is the one place
the README names it. `test_project_documents.py` pins the bullet, and that no other section names the site.

## 4. The unused delete form (DO 4)

`resurrection_content_delete_form()` (`lib/content_editor.php`) built the World editors' old "Del" form. It has had no
caller since maintenance task 20 made each Delete ask on a page from the server (task 21's "found, not changed" items 5
and 6). It is removed with its docblock; nothing else in the file changes, and `php -l` is clean. No living document
named it; `ROADMAP.md`'s task 23 item and the changes ledger say it is gone. The records that name it
(`PHASE6-TASK18-20261114.md`, `MAINT20`, `MAINT21`, `MAINT22`) stay as written.

`test_ui_forms.py` pinned its button markup and its signature (`string $label, string $confirm, bool $tapPhone = false):
string {`), though not its name, so task 21's item 6 ("no test names it") was right in its words and task 20's item 8
right in substance. Those two assertions are replaced by two stricter ones: `lib/content_editor.php` does not name the
function, and no PHP file in the tree (`git ls-files`, over 300 files) holds `content_delete_form`.

## 5. The shard timings (DO 5)

`tests/tooling/shard-durations.json` refreshed with
`python3 scripts/tooling-shards.py --refresh-durations <30 logs>`, from every `http` job log of the last two accepted
Modern core runs, all three legs: 47536621823 (`29161f1`) and 47513367767 (`73df037`). Before: 671 tests, 5,297.5 s in
all; after: 712 tests, 5,559.8 s. The same command over the same 30 logs gives the same bytes. Task 22e's failed run
was left out: its `http (3)` jobs stopped at their first failure.

Each shard's expected time on each leg (`/srv/rz23scripts/shardproj.py`): this commit's 716 tests split by the table
before and after, each test costing its seconds on that leg in that run, read from the run's own logs (a test the leg
did not run costs the leg's median), plus the leg's setup overhead (each job's wall time less the Python time its shard
printed, the median of five):

| Run | Leg | Its slowest job | Slowest shard, table before | Slowest shard, table after |
|---|---|---|---|---|
| 47536621823 | PHP 8.4 / MariaDB 10.11 | 18:43 | 18:22 | 15:20 |
| 47536621823 | PHP 8.4 / MariaDB 11.4 | 16:01 | 15:45 | 12:58 |
| 47536621823 | PHP 8.5 / MySQL 8.4 | 22:40 | 22:19 | 17:22 |
| 47513367767 | PHP 8.4 / MariaDB 10.11 | 17:11 | 16:50 | 14:28 |
| 47513367767 | PHP 8.4 / MariaDB 11.4 | 20:54 | 20:26 | 15:16 |
| 47513367767 | PHP 8.5 / MySQL 8.4 | 19:23 | 18:58 | 16:44 |

With the old table, two jobs of these runs went over the 21-minute guideline and the projection puts one there again;
with the new one every leg's slowest shard is expected at 17:22 or under. The plan: shards 1 to 5 of 104, 102, 104, 103
and 303 tests, each weighing 1,114.2 to 1,114.3 s. A runner's own speed still moves a job by minutes (`CLAUDE.md`, "CI";
`PHASE6-TASK30-20261120.md`); CI on this commit gives the real times (the report, item 9). The table has four entries
for tests that no longer exist (task 22d's trigger test, replaced in 22e, and three renamed in this task), and this
task's eight new tests cost the median until the next refresh: the table only balances shards, and a stale or missing
entry never drops or doubles a test (`weights()`, `test_tooling_shards.py`).

## 6. The case study (DO 6)

`docs/HOW-IT-WAS-BUILT.md`, brought to `1.1.0`, its numbers as of `29161f1` (2026-12-05), the last commit before this
task, each with its command or source:

| What | At `8750686` (task 22) | At `29161f1` |
|---|---|---|
| Commits by Claude, made or co-authored | 130 | 136, the last `29161f1` |
| Commits in all (`git log`) | 271 | 277: December 22 by Claude, 116 to 122 as author |
| PHP in the release package | 389 files, 57,715 lines | 389 files, 58,154 lines |
| PHP in 1.1.2's source | 259 files, 38,139 lines | the same |
| PHPUnit | 599 tests, 157,079 assertions | 614 tests, 157,429 assertions (`MAINT22F-20261205.md`, section 6) |
| Python tests in five shards | 683 | 711 (`python3 scripts/tooling-shards.py --shards 5`) |
| Browser checks | 2 | 3, the event triggers added (`tests/browser/`) |
| SVG art | 357 | 357 |
| Modern core runs | 251: 171 passed, 63 failed, 17 cancelled | 257: 176 passed, 64 failed, 17 cancelled; 97 on `main` |
| Baseline integrity runs | 252: 250 passed, 2 failed | 258: 256 passed, 2 failed |
| Release cut runs | 8 | 9, all passed, one per tag |
| Tags | 9 | 10: three test builds of `1.1.0` |

The runs were read through GitHub's REST API on 2026-12-05 at 18:55 UTC; the counts in Git by the page's own commands
on `29161f1`, which `test_project_documents.py` checks (its `AT` is now `29161f1`). The page also gains the server test
of `1.1.0-rc.3` (27 checks), an account of tasks 19 to 23 (the sender name, the server questions, the account editor,
the documents, tasks 22b to 22f and why the rc.3 cut moved, and this task with the wording), and under "What went
wrong", task 22e's CI failure: the test that passed locally and failed on every CI leg under CI's `display_errors=1`,
the run kept on record, the fix in task 22f (`PHP_STRICT`, every PHP subprocess read strictly), and local runs with
CI's ini values since then.

## 7. The changelog (DO 7)

`CHANGELOG.md`: "## 1.1.0-rc.3 (2026-12-05)", the tag's date in UTC, in place of "not yet cut", and "it was cut at
maintenance task 22f's commit"; "## 1.1.0 (not yet cut)", as `test_project_documents.py` expects while `1.1.0` has no
tag, with what `1.1.0` holds, its notes and its status in the wording. At `29161f1` that test fails, as the checklist's
section 5 says it does on the first commit after a tag until the entry has its date; on this commit it passes.

## 8. The release notes (DO 8)

`docs/RELEASE-NOTES-1.1.0.md`, the release's notes, 39,893 bytes (under the 40,000 `test_release_notes_size.py` holds,
and under the checklist's 51,200):

- The opening: its version commit (this task), cut by the checklist on the maintainer's go, the tag `v1.1.0`; the
  release after `1.0.0` and three test builds, each with its notes and Jim's server test.
- What changed since `1.0.0`, task by task, as the notes have carried it since maintenance task 4.
- Upgrading: from `1.0.0` and every earlier release, and from each test build (`1.1.0-rc.3`: no step; `1.1.0-rc.2`:
  step 0010; `1.1.0-rc.1`: steps 0008 to 0010).
- "Before 1.1.0": all three items done (SMTP on a real mail service, the update check seen on a server, and the From
  header's retest on `1.1.0-rc.3`).
- Known issues carried, the Grizzly Bear among them, now with "it stays where the 1.1.2 module puts it (Jim's decision
  of 2026-12-05)".
- Status: the wording, the two lists with the two flags, and a full release marked Latest.
- Licenses and credits, as before.

## 9. The tag message (DO 9)

The first fenced block of the checklist's section 3, written in this task in `1.0.0`'s and rc.3's shape: its first line
names `1.1.0` (the workflow checks it); the second paragraph is the wording, with its asterisks; then the credits, the
upgrade paths (from `1.1.0-rc.3`: no step; `1.1.0-rc.2`: step 0010; `1.1.0-rc.1`: steps 0008 to 0010; `1.0.0` or
`1.0.0-rc.2` to `1.0.0-rc.5`: steps 0004 to 0010; `1.0.0-rc.1`: steps 0002 to 0010), what is new since `1.0.0`, the
known issues' home and the host guide. Each line checked against the code and the documents at this commit.

By the release cut workflow's recipe (`.github/workflows/release-cut.yml`: from the first fence after "## 3. The tag"
to the next, plus a newline): **1,540 bytes, SHA-256
`531309ee837fc65c8839e1dbefffeabf3a4652dc1f35f9fe7ef2128407ee23aa`**, ASCII, no line over 120 characters. The workflow's
own Python, run on the checklist, gives the same bytes. `1.1.0-rc.3`'s message moved under "History" byte for byte: it
equals the message the tag `v1.1.0-rc.3` holds (`git cat-file -p v1.1.0-rc.3`), and every earlier message is unchanged
(`test_public_hosting_lists.py`).

## 10. The release upgrade check (DO 10)

The check takes the highest release tag that is an ancestor of the commit under test and skips a tag on the commit
itself. At `29161f1`, which `v1.1.0-rc.3` is on, its plan was `v1.1.0-rc.2`, then `v1.0.0` (and in the self-test,
`HEAD`). On this commit `v1.1.0-rc.3` is an ancestor, and the plan (`--plan`) is `v1.1.0-rc.3`, then `v1.0.0`, each to
be installed, upgraded to this commit with `scripts/upgrade.php` and compared with a fresh install of it; with
`--release-ref HEAD`, the commit itself. Run on this commit before the push (section 15), on a fresh MariaDB 10.11 with
PHP 8.4: `v1.1.0-rc.3` needed no step ("The database is current: 10 of 10 upgrade steps applied"), `v1.0.0` took steps
0004 to 0010, and each ended with "the same schema and data as a fresh install (41 tables)"; with `--release-ref HEAD`
the same. The Baseline-style run's throwaway commit on `29161f1` showed the same plan. Once `v1.1.0` is tagged on this
commit, a later commit's check takes `v1.1.0` alone: it is a full release, so no older one is added
(`choose_releases()`; the checklist's section 5).

## 11. The living notes, the roadmap and `CLAUDE.md` (DO 11)

- `ROADMAP.md`: "Where it stands" through the rc.3 cut, Jim's server test and this task; the Phases table's
  Maintenance row at `1.1.0`; "Public hosting" (section 2); under "1.1.0": tasks 22e and 22f ticked with their
  acceptance, the rc.3 cut ticked (run 47540290037, tag object `ceece1b8`, the zip, the 27 checks), the SMTP item's
  retest passed, Jim's decisions of 2026-12-05, this task's item, and a new item for the `1.1.0` cut, both open.
- `CLAUDE.md`: the current phase through the rc.3 cut and this task; the status sentence (section 2); the From retest
  passed on 2026-12-05; the numbering sentence with 22f, the rc.3 cut and 23.
- `docs/VERSIONING.md` (section 1), `docs/README.md` (this record's line, the rc.3 notes' "cut on 2026-12-05", the
  security record's line), and the cut checklist: its intro and section 0 for rc.3's cut and `1.1.0`; section 1's list
  with `1.1.0`; section 2's rc.3 acceptance ticked and `1.1.0`'s added; section 3 (section 9); section 4's rc.3 release
  ticked and `1.1.0`'s added (a full release, marked Latest, its `INSTALL.txt` carrying the wording); section 5's rc.3
  item naming this commit and `1.1.0`'s two items.

## 12. The stand-in cut (DO 12)

The release package, built by `scripts/build-release-package.py` as the release cut workflow builds it: twice from the
working tree and once from a clean clone of this commit, the same bytes each time (`cmp`):

- `legend-of-the-green-dragon-resurrection-1.1.0.zip`, **4,516,352 bytes, 800 files, SHA-256
  `4be3fe5c1efb67075dc0551e528f313c5352182907cfddb2d5d49412a2764a40`**, and its `.sha256`, 116 bytes, which matches. Its
  top folder holds `HOST-GUIDE.md`, `INSTALL.txt`, `LICENSE.txt`, `NOTICE`, `README.txt`, `RELEASE-NOTES-1.1.0.md`,
  `THIRD-PARTY-LICENSES.md`, `hosting/` and `upload/`. `INSTALL.txt` opens with "Legend of the Green Dragon -
  Resurrection 1.1.0", "A release of Legend of the Green Dragon - Resurrection." and the wording (section 16).
- **A fresh install** of its `upload/` by `scripts/install.php` on an empty MariaDB 10.11 database (PHP 8.4, CI's ini
  values): 41 tables, 24 modules installed and 23 active, the ten upgrade steps recorded, the update check on and the
  sender name stored; then `scripts/upgrade.php --dry-run`: "The database is current: 10 of 10 upgrade steps applied,
  and every installed bundled module is at its version."
- **Upgrades, by the host's path** (`pkgupgrade23.sh`): the release installed from its own tree on an empty MariaDB
  10.11 database, then the package's `upload/` in a new folder with the same configuration file (`LOGD_DBCONNECT`
  outside both), `scripts/upgrade.php --dry-run`, `--backup-confirmed` and `--dry-run` again:
  - from `v1.1.0-rc.3`: nothing to apply, "The database is current: 10 of 10 upgrade steps applied" each time;
  - from `v1.1.0-rc.2`: step 0010 applied;
  - from `v1.0.0`: steps 0004 to 0010 applied.

  Each then held 41 tables and the ten steps. Served by PHP's built-in server as `nobody`, its home page set `lgi` and
  `rzform`; a sign-in through the home page's form was answered 303 by `login.php`, and `village.php` sent it on (302)
  to `newday.php`; the footer, before the sign-in and after it, and the About page read "Version: Resurrection 1.1.0";
  PHP's error log stayed empty. Each run also installed the package fresh on a second database, as above.

## 13. Tests

Each new or changed test, and what it holds:

- `tests/tooling/test_public_hosting_lists.py` (static, no PHP):
  - `test_every_living_place_states_the_status_in_jims_words` (new): the wording, word for word, in each of the 13
    living places of section 2 (and in the tag message, below); and where: the first paragraph under the title of
    `SECURITY.md` and `docs/SECURITY-STATUS.md` is the wording; the host guide's top and its section 14; the README's
    and the `1.1.0` notes' Status; the roadmap's "Public hosting"; the checklist's section 1.
  - `test_no_living_file_states_the_old_status` (new): no file in the tree (`git ls-files`, every one that reads as
    UTF-8, over 500) says "not certified for public game hosting", "keeps `public_game_hosting_approved` at `false`"
    or "public hosting is not approved", but the records (the dated documents in `docs/` and the notes of a tagged
    version), the changes ledger's old column, the security record's history, the checklist's history and done items,
    and the tests. The README does not say "not certified" at all.
  - `test_project_json_approves_hosting_from_1_1_0_and_never_commercial_use` (new): `public_game_hosting_approved` is
    `true` and `commercial_use_approved` is `false`, each as a JSON boolean.
  - `test_the_validator_holds_both_flags` (new): `approval_problem()` passes 10 good triples and refuses 13 bad ones
    (either flag the other way, `1` or `"true"` for `true`, `0` or `null` for `false`, hosting before `1.1.0`,
    malformed versions); `validate()` passes on the tree and, with `project.json` read back with either flag turned,
    fails with the rule's message.
  - `test_the_project_gates_are_met_with_their_evidence_and_the_review_stays_open` (was
    `test_the_project_gates_are_met_or_open_with_their_evidence`): one open item, the review, saying hosting is
    approved without it; Jim's decision and the lift met, the lift naming this record; every met item with evidence.
  - `test_the_release_notes_state_the_status_in_a_status_section` (was
    `test_the_release_notes_state_the_restriction_in_a_status_section`): the `1.1.0` notes' Status has the wording as a
    bullet and no "not certified"; the rc.2 and rc.3 notes keep their old Status, as records.
  - `test_the_records_of_the_old_status_stay_as_written` (new): each of the 24 records that stated the old status at
    `29161f1` is unchanged or appended to, the published notes byte for byte; the ledger keeps its rows and has one
    "The public hosting status" row with the old wording and the new; the security record's history is as at
    `29161f1`; the tag message is `1.1.0`'s, with the wording, ASCII, lines of 120 or fewer, its bytes and SHA-256
    recorded under it by the workflow's recipe; every message there at `29161f1` is still there, byte for byte, and
    rc.3's equals its tag's.
  - Replaced: `test_the_restriction_stands_and_is_stated` (it pinned "not certified for public game hosting" and the
    flag `false`); the new tests pin the wording in more places, and the old wording's absence, no less strictly.
- `tests/tooling/test_release_package.py`:
  - `test_install_txt_says_how_to_check_upload_and_read_on` (changed): the built package's `INSTALL.txt` opens with its
    name and version, the line for what it is, and the wording, wrapped as the template has it, and says "not
    certified" nowhere.
  - `test_install_txt_states_the_status_for_a_release_and_a_test_build_alike` (new): the same for `1.1.0`, `1.1.1`,
    `1.2.0`, `1.2.0-rc.1`, `2.0.0-rc.12` and `1.2.0-dev`.
- `tests/tooling/test_version.py`: the pinned version `1.1.0` and phase `released`; `('1.1.0', 'released')` passes and
  `('1.1.0', 'release-candidate')` fails; the "code differs" case now uses `1.0.1`, since replacing `1.1.0` with
  itself would differ in nothing.
- `tests/tooling/test_project_documents.py`: `AT` is `29161f1` (the commit table, the named commits, the PHP and art
  counts); the README's Status has "`main` is `1.1.0`", the wording as a bullet and the live game's bullet; no other
  section names the site or the approval; the README says "not certified" nowhere.
- `tests/tooling/test_ui_forms.py`, `PhoneTablesTest.test_staff_and_translator_links_are_tap_targets_on_a_phone`: the
  removed function's two assertions replaced (section 4).

No test is removed, skipped or weakened; no PHPUnit test changes.

## 14. Fail first

The five changed test files, copied into a `git archive` of `29161f1` (with `.git` for the tags and history), run there
with CI's ini values (`/srv/rzlogs23/failfirst/`): 34 tests, 47 failures (with their subtests) and 1 error. Each new or
changed test fails there and passes here:

| Test | At `29161f1` | Here |
|---|---|---|
| `test_every_living_place_states_the_status_in_jims_words` | FAIL in all 13 places | ok |
| `test_no_living_file_states_the_old_status` | FAIL in 11 files (`README.md`, `SECURITY.md`, `ROADMAP.md`, `docs/SECURITY-STATUS.md`, `docs/HOST-GUIDE.md`, `docs/MODERN-INSTALLATION.md`, `docs/RC-CUT-CHECKLIST.md`, `docs/RELEASE-NOTES-1.1.0.md`, `local/compose.yaml`, `scripts/build-release-package.py`, and the count) | ok |
| `test_project_json_approves_hosting_from_1_1_0_and_never_commercial_use` | FAIL: `True is not False` | ok |
| `test_the_validator_holds_both_flags` | ERROR: the validator has no `HOSTING_APPROVED_FROM` | ok |
| `test_the_project_gates_are_met_with_their_evidence_and_the_review_stays_open` | FAIL: `1 != 2` open items | ok |
| `test_the_release_notes_state_the_status_in_a_status_section` | FAIL: no wording in the `1.1.0` notes | ok |
| `test_the_records_of_the_old_status_stay_as_written` | FAIL: the first tag message is rc.3's | ok |
| `test_install_txt_says_how_to_check_upload_and_read_on` | FAIL: no wording in `INSTALL.txt` | ok |
| `test_install_txt_states_the_status_for_a_release_and_a_test_build_alike` | FAIL for all six versions | ok |
| `test_code_project_and_docs_agree_on_a_valid_version` | FAIL: `1.1.0-rc.3` | ok |
| `test_project_json_names_the_phase_its_version_is_in` | FAIL: `release-candidate` | ok |
| `test_the_readme_has_its_sections_in_order_and_keeps_its_credits` | FAIL: no "`main` is `1.1.0`" | ok |
| `test_the_case_studys_commit_table_is_the_git_history` | FAIL: 2026-12, All and `29161f1` | ok |
| `test_the_case_studys_counts_of_php_and_art_are_the_trees` | FAIL: 57,715 lines, not 58,154 | ok |
| `test_staff_and_translator_links_are_tap_targets_on_a_phone` | FAIL: the function is there | ok |

`test_a_disagreement_or_an_invalid_version_fails` passes at both: its change is the fixture's value, not a new check.
`test_the_changelog_has_every_build_dated_as_its_tag`, unchanged, fails at `29161f1` (rc.3 "not yet cut" though tagged)
and passes here (section 7). The other 17 tests in those files pass at both.

## 15. Local results

On this session's machine (4 CPUs), with setup-php's PHP builds and the databases in Docker, every run with CI's three
`ini-values` (`display_errors=1`, `error_reporting=-1`, `sendmail_path=/bin/false`); scripts and logs copied to
`/mnt/project-files/maint23/local/`. Supporting evidence only: CI is the acceptance.

- **PHP 8.4 / MariaDB 10.11, the full suite** (each of the five shards in its own copy of the working tree, on its own
  fresh database installed by `FreshInstallTest`, Playwright's browsers hidden, as CI's `http` jobs): shard 1, 104
  tests in 1,041 s; shard 2, 102 in 1,052 s; shard 3, 104 in 1,047 s; shard 4, 103 in 1,050 s; shard 5, 303 in 1,038 s
  (shards 2 to 5 each run the prerequisite first): 716 tests, all OK, none skipped. Then, as the `checks` job, on a
  fresh database: the release upgrade check, `v1.1.0-rc.2` and `v1.0.0` each "installed, upgraded to 29161f1, and the
  same schema and data as a fresh install (41 tables)" (the working tree, before the commit: `v1.1.0-rc.3` was the tag
  on `HEAD`, which the check skips), and with `--release-ref HEAD` the same; and PHPUnit, OK (614 tests, 157,429
  assertions, in 128 s). Only this document has changed since those copies were taken.
- **PHP 8.4 / MariaDB 11.4 and PHP 8.5 / MySQL 8.4, this task's new and changed tests** (Jim's rule): on each, a copy
  of the working tree and a fresh database installed by `FreshInstallTest`, then the five changed test files
  (`test_public_hosting_lists`, `test_release_package`, `test_version`, `test_project_documents`, `test_ui_forms`) and
  the document and shard tests the change touches (`test_doc_links`, `test_release_notes_size`, `test_credit_wording`,
  `test_module_author_guide`, `test_host_guide`, `test_tooling_shards`), Playwright's browsers hidden: 99 tests, OK,
  none skipped, on PHP 8.4.28 with MariaDB 11.4.14 and on PHP 8.5.13 with MySQL 8.4.13. No PHPUnit test changes.
- **PHPUnit on PHP 8.5.13** (MySQL 8.4.13, a fresh database): OK (614 tests, 157,429 assertions, in 151 s); on PHP
  8.4.28, leg c's run above.
- **The Baseline-style run** (a clone with this change committed there only, PHP 8.3.6 with CI's ini values, no
  database, no `vendor/`, no browsers): the historical verifier and the project validator pass; 258 tooling tests run
  in 16 s, OK, 46 skipped (task 22f's run: 253 and 46), so this task's five more tests run there too.
- **Static checks:** PHP lint, 523 files, 0 failures, on PHP 8.4.28 and 8.5.13; PHPStan, both gates (`phpstan.neon`,
  `phpstan-new.neon`), no errors on both; `composer validate` valid, `composer audit` no advisories, `composer.json`
  and `composer.lock` unchanged; `scripts/asset-versions.py --check` passes; the historical verifier and the project
  validator pass; `LICENSE.txt` and `README.txt` byte-identical to the tag; `git diff --check` clean.
- **Fail first** (section 14), **the stand-in cut** (section 12) and **the sheet** (section 16).
- **On the commit itself, before the push:** a clean clone of the commit, where the package built twice is byte for
  byte the two builds from the working tree (section 12); then, in a copy of that clone, on a fresh MariaDB 10.11 with
  PHP 8.4 and CI's ini values: the release upgrade check's plan and the check in both modes (section 10), and the
  document tests (`test_doc_links`, `test_project_documents`, `test_public_hosting_lists`, `test_release_notes_size`,
  `test_release_package`, `test_version`, `test_credit_wording`, `test_module_author_guide`): 57 tests, OK.

## 16. The screenshot sheet

One sheet, `/mnt/project-files/maint23/MAINT23-sheet-1.1.0.png`, in Chromium at device scale 2 (`shots23.js` and
`sheet23.py`, with the other scripts and logs, in `/mnt/project-files/maint23/local/`):

1. **The game's footer, from the `1.1.0` package:** its `upload/` after `scripts/upgrade.php` upgraded a `v1.1.0-rc.3`
   install (PHP 8.4, MariaDB 10.11, CI's ini values; section 12), served by PHP's built-in server; the home page at
   1440 wide. The footer reads "Version: Resurrection 1.1.0, based on LoGD 1.1.2", under the credits, the license block
   and the attribution line.
2. **The README's Status, as GitHub renders it:** github.com's page for `README.md` at this commit, 1280 wide, so it is
   taken after the push, with the report. The HTML is GitHub's own rendering. GitHub's stylesheet host is refused from
   this session, so the shot applies the main rules of GitHub's light Markdown style there. The "Play it" bullet links
   https://legendofthegreendragon.com/.
3. **The package's `INSTALL.txt`,** opened in Chromium as text: the name and version, "A release of Legend of the Green
   Dragon - Resurrection." and the wording, asterisks and all (section 17, item 4).

## 17. Found, not changed

None of these is a bug.

1. **The tap-target rule's `button.rz-tap-phone`** (`assets/ui/resurrection.css`, Phase 6 task 18's rule) now matches
   nothing: the removed delete form (section 4) was the one code that put the class on a button; `user.php`'s links
   keep `a.rz-tap-phone`. The comment above the rule tells that history, and `test_ui_forms.py` pins the rule's
   selector list as a whole. Taking the selector out would change a shipped asset, and with it the asset's version in
   every page's address, for no change on any page, so it waits for a task that changes that stylesheet.
2. **Task 21's item 6** ("no test names it") was right in its words, but `test_ui_forms.py` pinned the function's
   markup and signature, so task 20's item 8 was right in substance (section 4). Both records stay as written; this is
   the correction.
3. **The shard table** holds four entries for tests that no longer exist and none for this task's eight new tests
   (section 5). A stale entry is never read, and a missing one costs the median, so no test is dropped or doubled; the
   next refresh, from runs that hold the new tests, settles both.
4. **The wording's asterisks in plain text.** `INSTALL.txt` and the tag message are plain text, where Markdown is not
   rendered, and carry the wording word for word, its two pairs of `**` included, so a reader sees the asterisks. Jim's
   wording is used as written there, as everywhere it is stated.
5. **Task 22f's slowest job took 22:40** (PHP 8.5 / MySQL 8.4 `http (2)`), over the 21-minute guideline, which is not
   part of acceptance. This task's refresh (section 5) projects every leg's slowest shard at 17:22 or under; CI on this
   commit gives the real times.

## 18. Historical integrity

The tag `historical-source-1.1.2`: tag object `51cab4fbe58a234651a3177a56289b18bc152b4d`, commit
`bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`, tree `4013a0ccc5227e87cd7a22de00b7c322d7aa237c`, 417 historical files and 11
preservation commits, unchanged here and on the remote (`git ls-remote`); the historical verifier passes. `LICENSE.txt`
and `README.txt` are byte-identical to the tag, and `NOTICE` is unchanged. No file is labeled AGPL. The credits, the
attribution line with both links, the XOR checks and the safe frame are untouched, and `installer.php` still answers
403. The lift changes the project's status, not the game's behavior; the ledger, `docs/CHANGES-FROM-1.1.2.md`, has its
row with the old wording and the new (section 2); the removed function had no caller, so no page changes. No
serialized-state source changes, so the inventory stays 86 sites, 44 files, 38 serialize writers and checks, 47
`ScalarState` reads and 1 centralized unserialize. No security control changes; `docs/SECURITY-STATUS.md` changes in its
banner, its "updated at" list, its gate rule, its gates and decision items, and one pointer in a row (section 2). No tag
or release was made, moved or deleted, and the release cut workflow was not run: before the push the remote held the
same ten tags as at the start (`historical-source-1.1.2`, `v1.0.0-rc.1` to `v1.0.0-rc.5`, `v1.0.0`, `v1.1.0-rc.1` to
`v1.1.0-rc.3`) and nine releases, `v1.0.0-rc.1` to `v1.1.0-rc.3`, `v1.0.0` marked Latest.

## Next

Inspect CI once. If Modern core is still running, the report says CI PENDING. Then, on Jim's word once CI accepts this
commit: the `1.1.0` cut with the inputs of the report's item 7 (version `1.1.0`, this commit, the tag message's and the
package's SHA-256), by the release cut workflow, as the full GitHub release marked Latest. The first commit after the
`v1.1.0` tag gives `CHANGELOG.md`'s `1.1.0` entry the tag's date and records the cut (`docs/RC-CUT-CHECKLIST.md`,
section 5).

## Acceptance (recorded in maintenance task 23b, 2026-12-05)

- **Accepted** at `075fb1b`: Modern core 47562262049 passed all 21 jobs, every one on its first attempt.
  - PHP 8.4 / MariaDB 10.11: `checks` 2:57; `http` 1 to 5: 11:22, 12:33, 19:02, 21:20, 11:17; `result` 0:02.
  - PHP 8.4 / MariaDB 11.4: `checks` 2:53; `http` 1 to 5: 18:20, 20:15, 11:12, 12:19, 14:56; `result` 0:05.
  - PHP 8.5 / MySQL 8.4: `checks` 3:18; `http` 1 to 5: 12:59, 18:04, 13:04, 12:03, 17:10; `result` 0:04.
  - The slowest job was 21:20 (PHP 8.4 / MariaDB 10.11 `http (4)`), against the refresh's projected 17:22 (section 5):
    runner variance, and the 21-minute guideline is not part of acceptance. The run took 21:28, 19:54:23Z to
    20:15:51Z.
  - On all three legs, the release upgrade check gave three lines: `v1.1.0-rc.3`, `v1.0.0` and `HEAD` installed, each
    "upgraded to 075fb1b, and the same schema and data as a fresh install (41 tables)".
  - Baseline integrity 47562262147 passed.
- **Checked by the command chat** at `075fb1b`:
  - it recomputed the tag message (1,540 bytes, SHA-256
    `531309ee837fc65c8839e1dbefffeabf3a4652dc1f35f9fe7ef2128407ee23aa`);
  - it rebuilt the package from a clean checkout (4,516,352 bytes, 800 files, SHA-256
    `4be3fe5c1efb67075dc0551e528f313c5352182907cfddb2d5d49412a2764a40`), both matching section 12 and section 9;
  - it read the wording in the 15 living files that carry it, and `scripts/validate-project.py`'s approval rule;
  - it found the old wording only in records and in earlier tag messages.
- **The command chat's error:** task 23's brief gave Jim's wording with Markdown bold and asked for it word for word
  wherever the status is stated. So the plain-text places show literal `**`: the `1.1.0` tag message in
  `docs/RC-CUT-CHECKLIST.md`, section 3, and the package's `INSTALL.txt` (section 17, item 4, above). A tag message is
  permanent once cut, so this is fixed before the `1.1.0` cut, in maintenance task 23b (`docs/MAINT23B-20261205.md`).
  `1.1.0` is cut at task 23b's commit, not at `075fb1b`.

## Acceptance and the 1.1.0 cut (recorded in maintenance task 24, 2026-12-05)

- **Accepted** at maintenance task 23b's commit, `91b7b3d`, the one `1.1.0` is cut from: Modern core 47572342057
  passed all 21 jobs, every one on its first attempt (slowest 20:32, PHP 8.4 / MariaDB 10.11 `http (3)`; the run took
  27:43, 21:38:33Z to 22:06:16Z, with jobs waiting for runners), and Baseline integrity 47572342113 passed. On all
  three legs, the release upgrade check gave three lines: `v1.1.0-rc.3`, `v1.0.0` and `HEAD` installed, each "upgraded
  to 91b7b3d, and the same schema and data as a fresh install (41 tables)". Each job's time is in
  `docs/MAINT23B-20261205.md`, "Acceptance".
- **The cut,** on Jim's "start it" (2026-12-05): the command chat dispatched the release cut workflow at 22:08:14Z, run
  47575140154 (`workflow_dispatch` on `main` at `91b7b3d`, 22:08:15Z to 22:08:35Z), success. Its log shows "1.1.0 is a
  release", the message's `sha256sum -c` OK, "Tag object: f132925cf201e264e8abc3db57187b02365e55dd", the two builds'
  matching JSON (800 files, 4,516,277 bytes, SHA-256 `251e0bd8…7094`) and the release's address.
  - **The tag** `v1.1.0`: tag object `f132925cf201e264e8abc3db57187b02365e55dd`, annotated, tagger
    github-actions[bot] (2026-12-05T22:08:25Z), on the commit `91b7b3d4584a4d30e5ef6cb5d721b512e5298311`. Its message,
    read from the tag object, is 1,532 bytes, SHA-256 `9ba8716c…3f2c`, with no `*`: the cut checklist's section 3 block
    at `91b7b3d`, byte for byte, the value `docs/MAINT23B-20261205.md` recorded.
  - **The release** "Legend of the Green Dragon - Resurrection 1.1.0" (release 470693867, published
    2026-12-05T22:08:29Z by github-actions[bot]): a full release, not a pre-release and not a draft; `GET
    /releases/latest` returns `v1.1.0`. Its body is `docs/RELEASE-NOTES-1.1.0.md` at the tag, 39,919 bytes, equal to
    the file.
  - **The assets:** `legend-of-the-green-dragon-resurrection-1.1.0.zip`, 4,516,277 bytes, digest
    `sha256:251e0bd807df6a8b93e426f1f22c2799f15c6b3a17367c35597aa3479f077094`, and its `.sha256`, 116 bytes. Downloaded
    through the REST API (`Accept: application/octet-stream`) into an empty folder: the zip's SHA-256 is that value,
    `sha256sum -c` passes against the `.sha256`, it holds 800 files, and `cmp` finds the zip and its `.sha256`
    identical to the package this session built twice from a clean clone of `91b7b3d`, the command chat's figures.
    Its `INSTALL.txt` states the public hosting status in Jim's words, plain, with no `**`.
  - **The other tags and releases are unchanged:** `v1.0.0` stays a full release (tag object `d096f193`), no longer
    marked Latest. The three test builds of `1.1.0` stay pre-releases, not drafts (`v1.1.0-rc.1` `341cc6ff`,
    `v1.1.0-rc.2` `b382629a`, `v1.1.0-rc.3` `ceece1b8`), as do `v1.0.0-rc.1` to `v1.0.0-rc.5`.
    `historical-source-1.1.2` is still tag object `51cab4fb…` on `bdc29df…`. The remote holds 11 tags and 10
    releases.
- Checked in maintenance task 24 through the REST API: the two runs, every job's time from its start and end, the
  upgrade check lines in the three `checks` job logs, the cut job's log, the tag object, the release and its assets, and
  `/releases/latest`. All match the brief's figures, but for the number of jobs that waited for runners (six, not five;
  `docs/MAINT23B-20261205.md`, "Acceptance").
