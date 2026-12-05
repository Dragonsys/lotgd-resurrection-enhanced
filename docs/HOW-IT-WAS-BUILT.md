# How Resurrection was built

Resurrection was built with AI tools, directed by one person. Jim Lunsford defined what the game should become and
what each task had to do, made the product decisions, tested each test build on his own server and accepted each
result. The AI tools wrote the code, the documents and the art: ChatGPT (OpenAI) from 2026-09-13 to 2026-10-13, and
Claude (Anthropic) from 2026-10-14.

This page says who did what and when, how a task ran, what the work amounts to, what the checks caught and what went
wrong. Every number has its source. Maintenance task 22 wrote this page, and maintenance task 23, the `1.1.0` version
commit, brought it to `1.1.0`: the numbers are as of `29161f1` (2026-12-05), the last commit before task 23. The
commands that count them are given, and run on any clone.

## Who did what, and when

| When | Who | What |
|---|---|---|
| 2019-07-30 | Jim Lunsford | Uploaded the LoGD 1.1.2 DragonPrime Edition source to GitHub to preserve it: 11 commits, `1a333fe` to `bdc29df`, which the tag `historical-source-1.1.2` keeps ([PROVENANCE.md](../PROVENANCE.md)). The source is 1.1.2's authors' work, not his. |
| 2026-09-13 to 2026-10-13 | ChatGPT (OpenAI), with OpenAI's Codex for the first four commits | The foundation checkpoint, Phases 1 and 2, and Phase 3 to `7e57ed5` (2026-10-04): 129 commits. The first is `5c7397e`, "Establish Resurrection identity, provenance and development policies", by Codex on 2026-09-13. |
| from 2026-10-14 | Claude (Anthropic) | The rest of Phase 3, Phases 4 to 6, the maintenance tasks and the art: 136 commits. The first is `a808579` (2026-10-14), the last before the `1.1.0` version commit `29161f1` (2026-12-05). `CLAUDE.md`, the standing rules, was added on 2026-10-15 (`3517a6c`). |
| 2026-10-23 | Jim Lunsford, on GitHub | Merged PR #1, the modernized game, into `main`: the merge commit `0d078df`. |
| Throughout | Jim Lunsford | The direction, the requirements, the decisions, the server tests and the acceptance of each result. |

Git records an author name with each commit. It is the name the commit was made under, not a record of who wrote the
change. Besides the 2019 uploads and the merge, 139 commits carry Jim's name: the 125 of the ChatGPT era after Codex's
four, and 14 of Claude's, from `a808579` (2026-10-14) to `281fcf0` (2026-11-06), each with a `Co-Authored-By: Claude`
line. Claude's other 122 carry Claude as their author, the first `cbc0cf4` (2026-10-15). Who wrote which era is Jim's
account of the project, recorded as his decision of 2026-12-04 in [ROADMAP.md](../ROADMAP.md) ("1.1.0").

Commits by month, by the date each commit records (`git log --format='%ad' --date=format:%Y-%m 29161f1`):

| Month | 1.1.2 preserved | ChatGPT era: Codex | ChatGPT era: under Jim's name | Claude: as author | Claude: under Jim's name, co-authored | Merge of PR #1 | All |
|---|---|---|---|---|---|---|---|
| 2019-07 | 11 | | | | | | 11 |
| 2026-09 | | 4 | 115 | | | | 119 |
| 2026-10 | | | 10 | 53 | 9 | 1 | 73 |
| 2026-11 | | | | 47 | 5 | | 52 |
| 2026-12 | | | | 22 | | | 22 |
| All | 11 | 4 | 125 | 122 | 14 | 1 | 277 |

The columns, counted on `29161f1`:

```sh
git log --oneline --until=2020-01-01 29161f1 | wc -l                                  # 11
git log --oneline --author=Codex 29161f1 | wc -l                                      # 4
git log --oneline --no-merges --author='Jim Lunsford' --since=2026-09-01 \
    --invert-grep --grep='Co-Authored-By: Claude' 29161f1 | wc -l                     # 125
git log --oneline --author=Claude 29161f1 | wc -l                                     # 122
git log --oneline --no-merges --author='Jim Lunsford' --grep='Co-Authored-By: Claude' 29161f1 | wc -l  # 14
git log --oneline --merges 29161f1 | wc -l                                            # 1
```

## The phases and their tasks

| Phase | Dates | Work | Record |
|---|---|---|---|
| Foundation, Phases 1 and 2 | to 2026-09-13 | The 1.1.2 source preserved with its provenance and manifests; a modern base: PDO, CI, static analysis, a strict fresh install, modern passwords, sessions and CSRF | [FOUNDATION-CHECKPOINT-20260913.md](FOUNDATION-CHECKPOINT-20260913.md), [MODERN-CORE-CHECKPOINT-20260913-PHASE2.md](MODERN-CORE-CHECKPOINT-20260913-PHASE2.md) |
| Phase 3 | 2026-09-13 to 2026-10-23 | Every trust boundary closed, family by family: the 64 items of its "Done" list | [ROADMAP.md](../ROADMAP.md), "Phase 3 checklist"; [PHASE3-MERGE-GATE-20261023.md](PHASE3-MERGE-GATE-20261023.md) |
| Phase 4 | 2026-10-24 to 2026-10-30 | 5 tasks: 1A, 1B, 2, 3 and the output buffering fix | [ROADMAP.md](../ROADMAP.md), "Phase 4" |
| Phase 5 | 2026-10-30 to 2026-11-05 | 15 tasks and the close-out: the new interface and the art | [PHASE5-SUMMARY-20261105.md](PHASE5-SUMMARY-20261105.md) |
| Phase 6 | 2026-11-06 to 2026-11-21 | 37 tasks: 1 to 34, with 5 split into 5a and 5b and 13 into 13a, 13b and 13c | [ROADMAP.md](../ROADMAP.md), "Phase 6"; [docs/README.md](README.md) |
| Maintenance | from 2026-11-30 | 28 tasks before `1.1.0`'s version commit: 1 to 22, 8a and 22b to 22f; that commit is task 23 | [ROADMAP.md](../ROADMAP.md), "Maintenance after 1.0.0" and "1.1.0" |

Test builds and releases: eleven tags. Five test builds of `1.0.0` (`v1.0.0-rc.1` on 2026-11-13 to `v1.0.0-rc.5` on
2026-11-19), the release `v1.0.0` on 2026-11-21, three test builds of `1.1.0` (`v1.1.0-rc.1` on 2026-12-02 UTC,
`v1.1.0-rc.2` on 2026-12-04, `v1.1.0-rc.3` on 2026-12-05) and the release `v1.1.0` on 2026-12-05, each made by the
release cut workflow on Jim's word (10 runs, all successful); the eleventh tag is `historical-source-1.1.2`
(`git tag -l`). [CHANGELOG.md](../CHANGELOG.md) lists them.

From the third test build to `1.1.0`, the maintenance tasks went:

- **Task 19** (2026-12-04) put the sender name beside the address in every mail, after Jim's SMTP test on a real mail
  service, and set the version to `1.1.0-rc.3`. [MAINT19-20261204.md](MAINT19-20261204.md)
- **Task 20** made every staff action that cannot be undone ask first on a page from the server, never in a browser
  dialog, and **task 21** put the account editor in plain words and made a player's own one-way actions ask the same
  way. [MAINT20-20261204.md](MAINT20-20261204.md), [MAINT21-20261204.md](MAINT21-20261204.md)
- **Task 22** wrote the About and License pages' own sections, the README, this page, the changelog and the
  architecture page. [MAINT22-20261204.md](MAINT22-20261204.md)
- **Tasks 22b to 22f** (2026-12-04 to 2026-12-05) fixed what the tasks before them had found and not changed: the
  Debug output staff flag's 500 (22b), a developer's event triggers (22c), the debug lines and the trigger list (22d),
  every turned-off event, the normalized chance, `synctable()` and `debug()`'s arrays (22e), and 22e's CI failure, the
  data cache's shared event entry and `enum` and `set` values' case (22f). Jim's rule: known bugs are fixed before
  `1.1.0`, not deferred, so the third test build's cut moved from task 22's commit to each of these in turn. CI
  accepted 22f's `29161f1`, Jim cut `1.1.0-rc.3` there on 2026-12-05, and his server test of it passed.
  [MAINT22B-20261204.md](MAINT22B-20261204.md) to [MAINT22F-20261205.md](MAINT22F-20261205.md)
- **Task 23** (2026-12-05) is the `1.1.0` version commit, with the lift of the public hosting restriction, in Jim's
  words: **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met
  (docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own
  server before opening a game to the public. **No independent security review** has been done.
  [MAINT23-1.1.0-VERSION-20261205.md](MAINT23-1.1.0-VERSION-20261205.md)
- **Task 23b** (2026-12-05) put the same words, with no Markdown, in the two plain-text places, the tag message and the
  package's `INSTALL.txt`, since a tag message is permanent once cut. CI accepted its commit, and Jim cut `1.1.0` there
  the same day, 2026-12-05: the tag `v1.1.0` and a full release, marked Latest. The commit after the tag, task 24, set
  `main` to `1.1.1-dev`. [MAINT23B-20261205.md](MAINT23B-20261205.md), [MAINT24-20261205.md](MAINT24-20261205.md)

## How a task ran

This is the method `CLAUDE.md` has set down since 2026-10-15. The ChatGPT era worked to
[MODERNIZATION-PRINCIPLES.md](MODERNIZATION-PRINCIPLES.md) (2026-09-13), and its work is in its checkpoints.

1. **Jim decides what the task is.** A planning chat (the records call it the command chat or the project chat) writes
   the brief with him. A brief names the commit `main` must be at, and the session stops and reports if `main` has
   moved. It states the hard rules: never touch the historical tag, the credits or a production server; never weaken
   a test. It lists what to do, the tests, the evidence to record and the report. Decisions that change the goal stay
   Jim's: a session asks him on a card and records his answer.
2. **A coding session does the work**, in a fresh session that follows `CLAUDE.md`. Every new test must fail at the
   old commit and pass at the new one, and the record shows both. A task is one commit on `main`, with an evidence
   record in `docs/` (for example [MAINT21-20261204.md](MAINT21-20261204.md)), and ends with a twelve-item report:
   status, starting commit, findings, files, tests, local results, the commit, `main`'s head, CI, historical integrity,
   the verdicts and the next task.
3. **CI is the bar.** Nothing counts as done on a local run. Every push runs the full suite on three legs, PHP 8.4
   with MariaDB 11.4, PHP 8.5 with MySQL 8.4 and PHP 8.4 with MariaDB 10.11: 21 jobs. On each leg one job runs
   PHPUnit, both static analysis gates, the dependency audit and the release upgrade check, which installs the earlier
   releases, upgrades them and compares each with a fresh install; five jobs run the Python tests in shards. A second
   workflow, Baseline integrity, checks that the 1.1.2 source is unchanged. A task is accepted only when all of it
   passes, and a failed run stays on record (`CLAUDE.md`, "CI").
4. **The planning chat checks the result itself**, not from the report: the CI runs through GitHub's API, and for a
   build to be cut, the tag message recomputed from the checklist and the package rebuilt from the commit, compared
   byte for byte. Examples: Phase 5's records from task 9 on ("Checked by the command chat and confirmed through the
   GitHub Actions API"); [MAINT18-20261204.md](MAINT18-20261204.md) and [MAINT19-20261204.md](MAINT19-20261204.md),
   "Acceptance", where the recomputed tag message and package matched.
5. **Jim tests each test build on his own server**, as a host and a player would, and the next tasks come from what he
   finds. The release cut workflow makes a tag and a release only on his word.
6. **Everything is recorded.** The plan, each decision and each acceptance are in [ROADMAP.md](../ROADMAP.md); each
   task's evidence is in a record in `docs/` that is never rewritten; every change from 1.1.2 is in
   [CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md).

Jim's server tests:

| Build | Date | Result | Record |
|---|---|---|---|
| `1.0.0-rc.1` | 2026-11-13, installed | Nine problems, R1 to R9: the package's layout, links to files not on a server, 1.1.2's icon, a 500 at the Dark Horse Tavern and its cause, a missing level-up hint, letters lost in 1.1.2's text | [ROADMAP.md](../ROADMAP.md), "Found in the rc.1 server test" |
| `1.0.0-rc.2` | 2026-11-16, upgraded from rc.1 | R10: a dead end in the forest after the game day rolled over | [PHASE6-TASK22-20261116.md](PHASE6-TASK22-20261116.md) |
| `1.0.0-rc.3` | 2026-11-17 | R11: a dead end after the new day's Continue | [PHASE6-TASK24-20261117.md](PHASE6-TASK24-20261117.md) |
| `1.0.0-rc.4` | 2026-11-18 | R12 and R13: dead ends at the training yard and after a special ability | [PHASE6-TASK26-20261118.md](PHASE6-TASK26-20261118.md) |
| `1.0.0-rc.5` | 2026-11-19 to 2026-11-20, upgraded from rc.4 | Passed | [PHASE6-TASK31-20261120.md](PHASE6-TASK31-20261120.md) |
| `1.1.0-rc.1` | 2026-12-01 | Passed, on PHP 8.4 with MariaDB 10.11.14 | [MAINT10-20261202.md](MAINT10-20261202.md) |
| `1.1.0-rc.2` | 2026-12-04, upgraded from `1.1.0-rc.1` | All 25 checks passed; SMTP on a real mail service passed, and found no sender name in mail | [MAINT19-20261204.md](MAINT19-20261204.md) |
| `1.1.0-rc.3` | 2026-12-05, upgraded from `1.1.0-rc.2` | All 27 checks passed, the sender name in a test mail's From among them | [MAINT22F-20261205.md](MAINT22F-20261205.md), "Acceptance and the 1.1.0-rc.3 cut" |

## What the work amounts to

| What | Number | Source |
|---|---|---|
| PHP in the release package | 389 files, 58,154 lines | `scripts/build-release-package.py`'s file list at `29161f1`, counted as below |
| PHP in 1.1.2's source | 259 files, 38,139 lines, of its 417 files | the tag `historical-source-1.1.2`, counted as below |
| PHPUnit tests | 614 tests, 157,429 assertions | [MAINT22F-20261205.md](MAINT22F-20261205.md), section 6, "Local results" |
| Python tests (HTTP, static and tooling), in five shards | 711 | `python3 scripts/tooling-shards.py --shards 5` |
| Browser checks, run locally (CI has no browser) | 3: tap targets, the staff shell and the event triggers | `tests/browser/` |
| Original art | 357 SVG files: 20 scenes, 299 creature, 14 master and 5 race portraits, 18 icons and the dragon-eye mark | `assets/` ([assets/README.md](../assets/README.md)) |
| Modern core runs | 257: 176 passed, 64 failed, 17 cancelled; 160 on Phase 3's branch, 97 on `main`; the first 2026-09-13 | GitHub Actions API, read 2026-12-05 at 18:55 UTC |
| Baseline integrity runs | 258: 256 passed, 2 failed | the same |
| Release cut runs | 9, all passed, one per tag | the same |

The PHP counts (lines are newline characters, as `wc -l` counts them):

```sh
python3 -c "import importlib.util as u; s = u.spec_from_file_location('p', 'scripts/build-release-package.py'); \
m = u.module_from_spec(s); s.loader.exec_module(m); f = [x for x in m.package_files() if x.endswith('.php')]; \
print(len(f), sum(open(x, 'rb').read().count(b'\n') for x in f))"
git ls-tree -r --name-only historical-source-1.1.2 | grep '\.php$' | while read -r f; do
  git show "historical-source-1.1.2:$f"; done | wc -l
```

## What the checks caught

Each was found by a check or a test of the method above, and each is in its record.

- **A 500 for every visitor.** Phase 6 task 1's review crawled the game and found the Warriors Online list, linked
  from the home page, answering 500 for everyone while a dead player was online: 1.1.2 read a column its query never
  selected, and PHP 8 turns that warning into an error. Two Stats pages failed on MySQL 8.4 for 1.1.2's `GROUP BY ...
  DESC`. Fixed in task 2. [PHASE6-RC-READINESS-20261106.md](PHASE6-RC-READINESS-20261106.md), 6.7;
  [PHASE6-TASK2-FIXES-20261106.md](PHASE6-TASK2-FIXES-20261106.md), "B1".
- **What only a real server showed.** Jim's tests found R1 to R13 (above). R6 was a 500 on leaving the Dark Horse
  Tavern: the package ships without Composer's `vendor/` folder, which the tests always had, so a class nothing had
  loaded by hand was missing (R7, a class loader, `src/autoload.php`). R10 to R13 were dead ends after the game day
  rolled over or after a special ability. [ROADMAP.md](../ROADMAP.md), "Found in the rc.N server test", and the task
  records named there.
- **A ban reason escaped twice.** The admin area survey (maintenance task 8a) found each comment's Ban link on the
  moderation page carrying the comment into the ban reason escaped twice, so a ban saved from it stored
  `&amp;lt;EMB&amp;gt;` for a clan tag `<EMB>`. Task 9 confirmed it at `v1.0.0` and `73283a4`; task 15 fixed it.
  [MAINT8A-20261201.md](MAINT8A-20261201.md), section 3, "Comment Moderation";
  [MAINT9-20261201.md](MAINT9-20261201.md), "DO 1"; [MAINT15-20261203.md](MAINT15-20261203.md), section 6.
- **A button named for what it did not do.** An account's "Mark Email As Valid" lets the player sign in without
  confirming the address and does not mark it confirmed. Maintenance task 16 named it "Allow sign-in without
  confirmation". [MAINT16-20261203.md](MAINT16-20261203.md), section 9, item g.
- **A question built and never shown.** In 1.1.2 a companion's Delete built its "are you sure" question and never
  printed it, so the companion went at once. Maintenance task 16 made it ask.
  [MAINT16-20261203.md](MAINT16-20261203.md), section 1.
- **Visits from `https://` pages never counted.** Task 17's browser check found that 1.1.2 recorded a referring site
  only when the `Referer` began with `http://`, so a link from an `https://` page, nearly every link today, was never
  recorded. Fixed in task 18. [MAINT18-20261204.md](MAINT18-20261204.md), 1.3.
- **Slow CI jobs come from slow runners, not the split.** Measured from the job logs: on a runner of median speed
  every shard stays well under 21 minutes, and the slowest runner seen would take even an ideal split over it (22:53).
  So 21 minutes is a guideline, not part of acceptance, and there is no sixth shard (Jim's decisions of 2026-11-20).
  [PHASE6-TASK30-20261120.md](PHASE6-TASK30-20261120.md), "Acceptance"; [MAINT17-20261203.md](MAINT17-20261203.md),
  section 9; `CLAUDE.md`, "CI".
- **No sender name in mail.** Jim's SMTP test on a real mail service (a Brevo relay, port 587, STARTTLS) passed SPF,
  DKIM and DMARC, and showed that From carried only the address, as 1.1.2 sent it. Maintenance task 19 added the
  sender name. [MAINT19-20261204.md](MAINT19-20261204.md), "Recorded first".

## What went wrong

- **Tests that ran only on PHP 8.5.** Phase 5 task 10's tests read `Dom\ParentNode::$children`, which PHP 8.5 added.
  Locally they ran only on 8.5; in CI the PHP 8.4 leg failed (Modern core 41222167193), and the run stays on record.
  Since then PHPUnit runs locally on both 8.4 and 8.5 before every push.
  [PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md](PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md).
- **Settings without an upgrade step.** Phase 6 task 18 added three settings that a fresh install writes and an
  upgraded database lacked. The release upgrade check had not been run locally; CI's failed (Modern core
  43598841618), and upgrade step 0002 fixed it. Since then the check runs locally in both modes before every push.
  [PHASE6-TASK18-20261114.md](PHASE6-TASK18-20261114.md), "CI failure and fix".
- **A brief cut off.** Maintenance task 4's brief reached the coding session cut off at "6. Docs:". The session brought
  the documents up to date as earlier tasks had; what slipped was carried by task 5.
  [MAINT4-20261130.md](MAINT4-20261130.md), "The brief's item 6".
- **A brief against a written rule.** Maintenance task 9's brief said the first commit after the cut would set
  `main`'s version back; `docs/VERSIONING.md` says it never goes back to `-dev`. The session recorded the conflict
  instead of choosing, and Jim's brief for task 10 said the earlier one was wrong.
  [MAINT9-20261201.md](MAINT9-20261201.md), "Found, not changed"; [RC-CUT-CHECKLIST.md](RC-CUT-CHECKLIST.md),
  section 5.
- **A brief that named the wrong thing.** Maintenance task 18's brief called Stats' "Top Referers" view "Top referring
  sites"; the view lists the players who referred others. The session asked, and Jim chose "Top referring players".
  [MAINT18-20261204.md](MAINT18-20261204.md), 1.4; [MAINT22-20261204.md](MAINT22-20261204.md).
- **A test that passed locally and failed in CI.** Maintenance task 22e's new test read the output of a `php -r`
  snippet as JSON. CI's PHP shows every message (`error_reporting=-1`, `display_errors=1`), and there a deprecation
  notice came first on that output, so the test failed on all three legs (Modern core 47524115306, `http (3)`);
  locally, the default `php.ini` hid the notice. The run stays on record, task 22e was not accepted, and `1.1.0-rc.3`
  was cut at task 22f's commit instead. Task 22f fixed the test's helper and made every test that reads a PHP
  subprocess fail on any PHP message and show both of its streams (`PHP_STRICT`, `tests/tooling/php_runtime.py`).
  Since then every local run uses CI's ini values (`CLAUDE.md`, "Local toolchain notes").
  [MAINT22E-20261205.md](MAINT22E-20261205.md); [MAINT22F-20261205.md](MAINT22F-20261205.md), section 1.
- **An outside failure, and the one rerun.** In maintenance task 6, Packagist's advisory server answered HTTP 502 at
  `composer audit`, and both `checks` jobs failed. Jim approved rerunning only the failed jobs, once, as an exception
  to the rule against reruns. [MAINT6-20261201.md](MAINT6-20261201.md), "Acceptance".

## Jim's part

Jim Lunsford preserved the 1.1.2 source in 2019. In 2026 he defined what the game should become and what each task
had to do, made the product decisions (each recorded in [ROADMAP.md](../ROADMAP.md) as "Jim's decisions" with its
date), approved the art, tested each test build on his own server, accepted each result and gave the word for each
release cut. He did not write the code: ChatGPT and Claude wrote the code, the documents and the art.
