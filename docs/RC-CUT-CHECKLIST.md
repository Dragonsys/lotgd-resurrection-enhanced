# Cutting a test build or a release: the checklist

How `1.0.0-rc.1` (and any later `1.0.0-rc.N` or `1.0.0`) is cut. Written in Phase 6 task 7 (2026-11-07). For `1.0.0-rc.1`, section 0 is done and section 1 is
made in Phase 6 task 14 (2026-11-13, `docs/PHASE6-TASK14-RC1-VERSION-20261113.md`), which also brought section 3's tag
message up to date. Sections 2 to 4 are done in Phase 6 task 15 (2026-11-13,
`docs/PHASE6-TASK15-RC1-CUT-20261113.md`): the tag `v1.0.0-rc.1` is on the accepted version commit and the package is
published as a GitHub pre-release. `main` is `1.0.0-rc.1` from the version commit on.

For `1.0.0-rc.2` (Jim's go of 2026-11-16, "the same as rc.1"): section 0 is done, section 1 is made in Phase 6 task 21
(2026-11-16, `docs/PHASE6-TASK21-RC2-VERSION-20261116.md`), which also writes rc.2's tag message in section 3 and runs
the release cut workflow against a stand-in `origin`. Sections 2 to 4 are done (recorded in Phase 6 task 22,
`docs/PHASE6-TASK22-20261116.md`): CI accepted the version commit `100103d`, and the release cut workflow, run on Jim's
request with task 21's inputs, made the tag `v1.0.0-rc.2`, built the package and published the pre-release. rc.1's
record below stays as history.

For `1.0.0-rc.3` (Jim's go of 2026-11-16, "same as rc.2"): section 0 is done, section 1 is made in Phase 6 task 23
(`docs/PHASE6-TASK23-RC3-VERSION-20261117.md`), which also writes rc.3's tag message in section 3 and runs the release
cut workflow against a stand-in `origin`. Sections 2 to 4 are done (recorded in Phase 6 task 24,
`docs/PHASE6-TASK24-20261117.md`): CI accepted the version commit `0632351`, and the release cut workflow, run on Jim's
request with task 23's inputs, made the tag `v1.0.0-rc.3`, built the package and published the pre-release. rc.1's and
rc.2's records stay as history.

For `1.0.0-rc.4` (Jim's go of 2026-11-17, "go rc.4"): section 0 is done, section 1 is made in Phase 6 task 25
(`docs/PHASE6-TASK25-RC4-VERSION-20261117.md`), which also writes rc.4's tag message in section 3 and runs the release
cut workflow against a stand-in `origin`. Sections 2 to 4 are done (recorded in Phase 6 task 26,
`docs/PHASE6-TASK26-20261118.md`): CI accepted the version commit `8aa67b8`, and the release cut workflow, run on Jim's
request with task 25's inputs, made the tag `v1.0.0-rc.4`, built the package and published the pre-release. rc.1's,
rc.2's and rc.3's records stay as history.

For `1.0.0-rc.5` (Jim's go of 2026-11-18: rc.5 is cut and server-tested, the same way as rc.4, before `1.0.0`):
section 0 is done, section 1 is made in Phase 6 task 29 (`docs/PHASE6-TASK29-RC5-VERSION-20261119.md`), which also
writes rc.5's tag message in section 3 and runs the release cut workflow against a stand-in `origin`. Sections 2 to 4
are done (recorded in Phase 6 task 30, `docs/PHASE6-TASK30-20261120.md`): CI accepted the version commit `0dfdb1d`, and
the release cut workflow, run on Jim's request with task 29's inputs, made the tag `v1.0.0-rc.5`, built the package and
published the pre-release. rc.1's to rc.4's records stay as history. Jim's server test of rc.5 passed on 2026-11-20
(recorded in Phase 6 task 31).

For `1.0.0` (Jim's decisions of 2026-11-20, recorded in Phase 6 tasks 31 and 32): section 0 is done, section 1 is
made in Phase 6 task 33 (`docs/PHASE6-TASK33-1.0.0-VERSION-20261121.md`), which also writes 1.0.0's tag message in
section 3 and runs the release cut workflow against a stand-in `origin` and a stand-in `gh`. `1.0.0` is a full GitHub
release, marked Latest; the test builds stay pre-releases. Task 33 changed the release cut workflow
(`.github/workflows/release-cut.yml`) for it: a test build (`MAJOR.MINOR.PATCH-rc.N`) is published as a pre-release,
not marked Latest, as before; a release (`MAJOR.MINOR.PATCH`) as a full release marked Latest, checked to be not a
pre-release, not a draft, and what `/releases/latest` returns; any other version is refused before anything is
written. Where a section below says "pre-release", that is what a test build gets; a release gets the full release
instead. Sections 2 to 4 follow on Jim's go; task 34 is the first commit after the tag (section 5). Sections 2 to 4
are done: Jim cut `1.0.0` on 2026-11-21 (release cut run 44904200787), recorded in Phase 6 task 34
(`docs/PHASE6-TASK34-20261121.md`), which also sets `main` to `1.0.1-dev`.

For `1.1.0-rc.1` (Jim's decision of 2026-12-01, in his brief for maintenance task 9: cut `1.1.0-rc.1` now, before the
admin area overhaul, so that maintenance tasks 2 to 7 get a test on a real server): section 0 is done, section 1 is
made in maintenance task 9 (`docs/MAINT9-20261201.md`), which also writes `1.1.0-rc.1`'s tag message in section 3 and
runs the release cut workflow against a stand-in `origin` and a stand-in `gh`. It is a test build, so the workflow
publishes it as a pre-release, not marked Latest, and the latest release stays `1.0.0`. Sections 2 to 4 are done
(recorded in maintenance task 10, `docs/MAINT10-20261202.md`): CI accepted the version commit `380b0de`, and the
release cut workflow, run on Jim's "start it" (2026-12-01) with task 9's inputs, made the tag `v1.1.0-rc.1`, built the
package and published the pre-release (run 46782206307). Jim's server test of it passed on 2026-12-01, on PHP 8.4 with
MariaDB 10.11.14. 1.0.0's records stay as history.

For `1.1.0-rc.2` (Jim's merged plan of 2026-12-03, in his brief for maintenance task 15: maintenance task 18 is the docs
task and `1.1.0-rc.2`; the cut waits for his "start it"): section 0 is below, section 1 is made in maintenance task 18
(`docs/MAINT18-20261204.md`), which also writes `1.1.0-rc.2`'s tag message in section 3 and runs the release cut
workflow against a stand-in `origin` and a stand-in `gh`. It is a test build: a pre-release, not marked Latest, and the
latest release stays `1.0.0`. Sections 2 to 4 are done (recorded in maintenance task 19, `docs/MAINT18-20261204.md`,
"Acceptance and the 1.1.0-rc.2 cut"): CI accepted the version commit `13a8da3`, and the release cut workflow, run on
Jim's "start it" (2026-12-04) with task 18's inputs, made the tag `v1.1.0-rc.2`, built the package and published the
pre-release (run 47306870539). Jim's server test of it passed on 2026-12-04, upgraded from `1.1.0-rc.1` on PHP 8.4 with
MariaDB 10.11, and so did his SMTP test on a real mail service, which found that the From header carried no sender
name. `1.1.0-rc.1`'s records stay as history.

For `1.1.0-rc.3` (Jim's decision of 2026-12-04, in his brief for maintenance task 19: the sender name in mail before
`1.1.0`, then a third test build; the cut waits for his "start it"): section 0 is below, section 1 is made in
maintenance task 19 (`docs/MAINT19-20261204.md`), which also writes `1.1.0-rc.3`'s tag message in section 3 and builds
the package as the release cut workflow does. It is a test build: a pre-release, not marked Latest, and the latest
release stays `1.0.0`. Sections 2 to 4 follow on Jim's go. `1.1.0-rc.2`'s records stay as history. On Jim's decision of
2026-12-04 (his brief for maintenance task 20) the build is cut once, at maintenance task 22's commit, not at the
version commit: task 22 brings its notes and tag message up to date and builds that commit's package
(`docs/MAINT22-20261204.md`), and sections 2 to 4 apply to that commit. On Jim's decision of 2026-12-04 (his brief for
maintenance task 22b) it is cut at maintenance task 22b's commit instead, so that the Debug output staff flag's fix is
in it: task 22b brings the notes and the checklist up to that commit and builds its package
(`docs/MAINT22B-20261204.md`), and sections 2 to 4 apply to that commit. On Jim's decision of 2026-12-04 (his brief for
maintenance task 22c) it is cut at maintenance task 22c's commit instead, so that the Developer flag's event triggers
work in it: task 22c brings the notes and the checklist up to that commit and builds its package
(`docs/MAINT22C-20261205.md`), and sections 2 to 4 apply to that commit. On Jim's decision of 2026-12-05 (his brief for
maintenance task 22d) it is cut at maintenance task 22d's commit instead, so that the three items task 22c found and did
not change are fixed in it: task 22d brings the notes and the checklist up to that commit and builds its package
(`docs/MAINT22D-20261205.md`), and sections 2 to 4 apply to that commit. On Jim's decision of 2026-12-05 (his brief for
maintenance task 22e) it is cut at maintenance task 22e's commit instead, so that the four items task 22d found and did
not change are fixed in it: task 22e brings the notes and the checklist up to that commit and builds its package
(`docs/MAINT22E-20261205.md`), and sections 2 to 4 apply to that commit. CI did not accept task 22e's commit
(`19f355c`: Modern core 47524115306 failed, on its new test's own helper). On Jim's rule of 2026-12-05 (his brief for
maintenance task 22f), known bugs are fixed before `1.1.0`, so it is cut at maintenance task 22f's commit instead, with
that failure and the two items task 22e found and did not change fixed in it: task 22f brings the notes and the
checklist up to that commit and builds its package (`docs/MAINT22F-20261205.md`), and sections 2 to 4 apply to that
commit. Sections 2 to 4 are done (recorded in maintenance task 23, `docs/MAINT22F-20261205.md`, "Acceptance and the
1.1.0-rc.3 cut"): CI accepted maintenance task 22f's commit `29161f1`, and the release cut workflow, run on Jim's "start
it" (2026-12-05) with task 22f's inputs, made the tag `v1.1.0-rc.3`, built the package and published the pre-release
(run 47540290037). Jim's server test of it passed on 2026-12-05, upgraded from `1.1.0-rc.2`, and so did his retest of a
test mail's From header.

For `1.1.0` (Jim's decisions of 2026-12-04 and 2026-12-05, in his briefs for maintenance tasks 20 and 23: the `1.1.0`
version commit after the `1.1.0-rc.3` cut and Jim's server test, with the lift of the public hosting restriction):
section 0 is below, section 1 is made in maintenance task 23 (`docs/MAINT23-1.1.0-VERSION-20261205.md`), which also
writes `1.1.0`'s tag message in section 3 and builds the package as the release cut workflow does. It is a release: the
workflow publishes it as a full GitHub release marked Latest, as it did `1.0.0`, and the test builds stay
pre-releases. Sections 2 to 4 follow on Jim's go. `1.1.0-rc.3`'s records stay as history.

A cut happens only on the maintainer's explicit go (Jim). Every step that tags, publishes or attaches anything waits for
that go, and a session never does them on its own. The steps are in order; a step that fails stops the cut.

## 0. Before the cut starts

- [x] Jim has said go for this cut, naming the version (`1.0.0-rc.1`): on 2026-11-13, "cut 1.0.0-rc.1, tag first,
      then test it on a server" (recorded in `ROADMAP.md`, Jim's decisions of 2026-11-13).
- [x] S11 (mail, account recovery and email verification) has landed and been accepted by CI on both legs and
      Baseline, before the version commit: its design and threat model approved by Jim first, then the build, with the
      `requirevalidemail` lock lifted as the design says and the release notes and host guide updated (Jim,
      2026-11-12: an rc.1 blocker). Built: the design approved (task 12, accepted at `ae4bd3b`), 13a and 13b accepted,
      13c (verification, address changes, the lock lifted, the host guide and release notes) committed in
      `PHASE6-TASK13C-20261113.md` and accepted at `0c034db` (Modern core 43369500162, all 14 jobs; Baseline integrity
      43369499961), recorded in Phase 6 task 14.
- [x] The release notes no longer list S11 as a known issue (Phase 6 task 13c: S11 moved into the changes; the
      known issues keep that mail is `mail()` only and best effort, and that a link's token reaches the access log).
- [x] Every task before the cut is accepted: both Modern core legs and Baseline integrity at SUCCESS on its commit.
      Checked in Phase 6 task 14: every Phase 6 task from 1 to 13c is ticked in `ROADMAP.md` with its accepted runs,
      the last being 13c at `0c034db`.
- [x] The release notes (`docs/RELEASE-NOTES-<version>.md`) list every open item a host or player can hit, checked
      against `ROADMAP.md` at the cut's starting commit. Checked in Phase 6 task 14 against `ROADMAP.md` at
      `0c034db`: the open items N1, N3, N8 and N11 and the missing abuse controls were added to the known issues.

For `1.0.0-rc.2`:

- [x] Jim has said go, naming the version: on 2026-11-16, "cut 1.0.0-rc.2, same as rc.1": the version commit first,
      then, after CI accepts it, the tag and the GitHub pre-release from the release cut workflow, which Jim runs
      (recorded in `ROADMAP.md`, Jim's decisions of 2026-11-16).
- [x] Every task before the cut is accepted: the rc.1 server-test fixes (tasks 16, 17 and 20, R1 to R9) and the four
      known-issue fixes (tasks 18 and 19), the last being task 20 at `27c3f94` (Modern core 43789198080, all 14 jobs;
      Baseline integrity 43789198083), recorded in Phase 6 task 21.
- [x] The release notes (`docs/RELEASE-NOTES-1.0.0-rc.2.md`) list every open item a host or player can hit, checked
      in Phase 6 task 21 against `ROADMAP.md` at `27c3f94`: master 5's broken name left the known issues (R9 fixed it),
      and the Dark Horse games' many Continue clicks (the one open item, after `1.0.0`) joined them. They name the two
      upgrade steps an rc.1 database runs, 0002 and 0003.

For `1.0.0-rc.3`:

- [x] Jim has said go, naming the version: on 2026-11-16, "cut 1.0.0-rc.3, same as rc.2": the version commit first,
      then, after CI accepts it, the tag and the GitHub pre-release from the release cut workflow, which Jim runs
      (recorded in `ROADMAP.md`, Jim's decisions of 2026-11-16).
- [x] Every task before the cut is accepted: the rc.2 server-test fix (task 22, R10) at `088b43c` (Modern core
      43971175438, all 14 jobs; Baseline integrity 43971175428), recorded in Phase 6 task 23.
- [x] The release notes (`docs/RELEASE-NOTES-1.0.0-rc.3.md`) list every open item a host or player can hit, checked
      in Phase 6 task 23 against `ROADMAP.md` at `088b43c`: R10 is done and listed as the change, with the search
      link's plain refusal Jim also saw; the one open item, the Dark Horse games' many Continue clicks (after
      `1.0.0`), stays a known issue. They say an rc.2 database runs no upgrade step and an rc.1 database runs 0002 and
      0003.

For `1.0.0-rc.4`:

- [x] Jim has said go, naming the version: on 2026-11-17, "go rc.4": the version commit first, then, after CI accepts
      it, the tag and the GitHub pre-release from the release cut workflow, which Jim runs (recorded in `ROADMAP.md`,
      Jim's decisions of 2026-11-17).
- [x] Every task before the cut is accepted: the rc.3 server-test fix (task 24, R11) at `91559fa` (Modern core
      44126961634, all 14 jobs; Baseline integrity 44126961852), recorded in Phase 6 task 25.
- [x] The release notes (`docs/RELEASE-NOTES-1.0.0-rc.4.md`) list every open item a host or player can hit, checked
      in Phase 6 task 25 against `ROADMAP.md` at `91559fa` with Jim's decision of 2026-11-17: R11 is done and listed as
      the change; the three open items, all after `1.0.0` (the Dark Horse games' many Continue clicks, the forest menu
      while a fight is stored, the other bare refusals on player pages), are known issues. They say an rc.3 or rc.2
      database runs no upgrade step and an rc.1 database runs 0002 and 0003.

For `1.0.0-rc.5`:

- [x] Jim has said go, naming the version: on 2026-11-18, R12 and R13 fixed before `1.0.0` and "`1.0.0-rc.5` is cut
      and server-tested, the same way as rc.4, before `1.0.0`", with the no dead ends tasks before it and rc.5's
      version commit as task 29, then his server test: the version commit first, then, after CI accepts it, the tag and
      the GitHub pre-release from the release cut workflow, which Jim runs (recorded in `ROADMAP.md`, Jim's decisions
      of 2026-11-18, recorded in tasks 26 and 27).
- [x] Every task before the cut is accepted: the rc.4 server-test fixes (task 26, R12 and R13) at `8ab8888` (Modern
      core 44337851502, all 14 jobs; Baseline integrity 44337851494), no dead ends, part 1 (task 27) at `c45337e`
      (Modern core 44400078528, all 14 jobs; Baseline integrity 44400078510), and part 2 (task 28) at `4aaa47a`
      (Modern core 44453802484, all 14 jobs; Baseline integrity 44453802448), the last recorded in Phase 6 task 29.
- [x] The release notes (`docs/RELEASE-NOTES-1.0.0-rc.5.md`) list every open item a host or player can hit, checked
      in Phase 6 task 29 against `ROADMAP.md` at `4aaa47a`: R12 and R13 and the four items that were after `1.0.0` are
      done and listed as the changes; the after-`1.0.0` list is empty, and no box in `ROADMAP.md` a host or player can
      hit is open; the tavern door's one extra press each way (task 28) is a known issue, and so are the refusals kept
      plain on purpose. They say an rc.4, rc.3 or rc.2 database runs no upgrade step and an rc.1 database runs 0002
      and 0003.

For `1.0.0`:

- [x] Jim has said go, naming the version: on 2026-11-20, "`1.0.0` is a full GitHub release, marked Latest; the rc
      builds stay pre-releases", with everything polished before it (task 31) and the polish's four findings handled
      first (task 32), and `1.0.0`'s version commit as task 33: the version commit first, then, after CI accepts it,
      the tag and the GitHub release from the release cut workflow, which Jim runs (recorded in `ROADMAP.md`, Jim's
      decisions of 2026-11-20, recorded in tasks 31 and 32).
- [x] Every task before the cut is accepted: the matrix test split (task 30) at `deee4e6` (Modern core 44723370052,
      all 14 jobs; Baseline integrity 44723369995), release polish (task 31) at `a2b3208` (Modern core 44805790920,
      all 14 jobs; Baseline integrity 44805790924), and the four small fixes (task 32) at `3500e44` (Modern core
      44851280261, all 14 jobs; Baseline integrity 44851280175), the last recorded in Phase 6 task 33.
- [x] The release notes (`docs/RELEASE-NOTES-1.0.0.md`) list every open item a host or player can hit, checked in
      Phase 6 task 33 against `ROADMAP.md` at `3500e44`: the after-`1.0.0` list is empty, and the only open boxes left
      are task 33 itself, task 34 and the checklist's steps after the tag, none of which a host or player can hit; F1,
      F3 and F4 are done and listed as changes, and F2 is listed as recorded, not changed; rc.5's known issues are all
      still true and carried. They say an rc.5, rc.4, rc.3 or rc.2 database runs no upgrade step and an rc.1 database
      runs 0002 and 0003.

For `1.1.0-rc.1`:

- [x] Jim has said go, naming the version: on 2026-12-01, in his brief for maintenance task 9, "Cut 1.1.0-rc.1 now,
      before the admin work, so tasks 2 to 7 get a real-server test": the version commit first, then, after CI accepts
      it, the tag and the GitHub pre-release from the release cut workflow, which the command chat runs on Jim's word
      (recorded in `ROADMAP.md`, Jim's decisions of 2026-12-01).
- [x] Every task before the cut is accepted: maintenance task 2 at `5632ba0` (Modern core 46497760172, all 14 jobs;
      Baseline integrity 46497760379), task 4 at `4cce385` (Modern core 46535991876, all 14 jobs; Baseline integrity
      46535991949), task 5 at `b32c7e0` (Modern core 46559909918, all 14 jobs; Baseline integrity 46559909802), task 6
      at `5c3ffc2` (Modern core 46633810392, attempt 2, all 14 jobs; Baseline integrity 46633810368) and task 7 at
      `73283a4` (Modern core 46684620469, all 14 jobs; Baseline integrity 46684620429), the last recorded in
      maintenance task 9. Tasks 3 and 8a were read-only, with no commit.
- [x] The release notes (`docs/RELEASE-NOTES-1.1.0-rc.1.md`, built from the living draft
      `docs/RELEASE-NOTES-1.1.0.md`) list every open item a host or player can hit, checked in maintenance task 9
      against `ROADMAP.md` at `73283a4` and Jim's decisions of 2026-12-01: the draft's known issues, and the four staff
      page problems the admin area survey found and Jim placed in the overhaul (the moderation Ban link's reason escaped
      twice, the bans list's two-week view, the companion and mount editors' Cities villages, the one-way actions with
      no confirmation). They say a `1.0.0` database, or an rc.2 to rc.5 one, runs steps 0004 to 0007, and an rc.1
      database runs 0002 to 0007.

For `1.1.0-rc.2`:

- [x] The version is named: Jim's merged plan of 2026-12-03 (maintenance task 15's brief) makes task 18 "Docs and
      `1.1.0-rc.2`", and his brief for maintenance task 18 (2026-12-04) asks for the version commit, "no tag; the cut
      waits for Jim's 'start it'".
- [x] Every task before the cut is accepted: maintenance task 10 at `f79d853` (Modern core 46797129588, all 21 jobs;
      Baseline integrity 46797129649), task 11 at `4ab2360` (46927805344; 46927805345), task 12 at `b2780d0`
      (46961928433; 46961928225), task 13 at `b23201b` (47013831229; 47013831198), task 14 at `affade2`
      (47113602397; 47113602298), task 15 at `c9c1152` (47142065704; 47142065693), task 16 at `3ae7b2b`
      (47170166266; 47170166286) and task 17 at `09a380e` (47203140818; 47203140813), each with all 21 Modern core
      jobs, the last recorded in maintenance task 18.
- [x] The release notes (`docs/RELEASE-NOTES-1.1.0-rc.2.md`, built from the living draft
      `docs/RELEASE-NOTES-1.1.0.md`) list every open item a host or player can hit, checked in maintenance task 18
      against `ROADMAP.md` at `09a380e` and the "found, not changed" lists of tasks 10 to 17. They say a `1.1.0-rc.1`
      database runs steps 0008 and 0009, a `1.0.0` or rc.2 to rc.5 one 0004 to 0009, and a `1.0.0-rc.1` one 0002 to
      0009; and "Before 1.1.0": SMTP on a real mail service.
- [x] Jim says "start it" for `1.1.0-rc.2`, after CI accepts the version commit. CI accepted `13a8da3` (section 2),
      and Jim said "start it" on 2026-12-04 (release cut run 47306870539, dispatched 09:28:40Z; recorded in maintenance
      task 19).

For `1.1.0-rc.3`:

- [x] The version is named: Jim's decision of 2026-12-04, after his SMTP test on `1.1.0-rc.2` found no sender name in
      the From header, is to add it before `1.1.0` and then cut `1.1.0-rc.3`; his brief for maintenance task 19 asks
      for the version commit, with no tag, release or cut.
- [x] Every task before the cut is accepted: maintenance task 18 at `13a8da3` (Modern core 47245153319, all 21 jobs;
      Baseline integrity 47245153336), recorded in maintenance task 19. For the cut at maintenance task 22's commit,
      tasks 19 to 21 too: 19 at `5386b90` (Modern core 47350464119, Baseline integrity 47350464200), 20 at `cc15216`
      (47376970266, 47376970193) and 21 at `8750686` (47403773093, 47403772690), each all 21 jobs, recorded in
      maintenance tasks 20 to 22. For the cut at maintenance task 22b's commit, task 22 too: at `e9faf7c` (Modern core
      47429800420, all 21 jobs; Baseline integrity 47429800488), recorded in maintenance task 22b. For the cut at
      maintenance task 22c's commit, task 22b too: at `9499a4f` (Modern core 47443190499, all 21 jobs; Baseline
      integrity 47443190457), recorded in maintenance task 22c. For the cut at maintenance task 22d's commit, task 22c
      too: at `a7f5775` (Modern core 47462869085, all 21 jobs; Baseline integrity 47462869007), recorded in
      maintenance task 22d. For the cut at maintenance task 22e's commit, task 22d too: at `73df037` (Modern core
      47513367767, all 21 jobs; Baseline integrity 47513367734), recorded in maintenance task 22e. For the cut at
      maintenance task 22f's commit, task 22e is accepted only through that commit (section 2): at `19f355c` Modern core
      47524115306 failed (`http (3)` on all three legs; the other 15 jobs passed) and Baseline integrity 47524115300
      passed, recorded in maintenance task 22f.
- [x] The release notes (`docs/RELEASE-NOTES-1.1.0-rc.3.md`, built from the living draft
      `docs/RELEASE-NOTES-1.1.0.md`) list every open item a host or player can hit, checked in maintenance task 19
      against `ROADMAP.md` at `13a8da3` and `1.1.0-rc.2`'s known issues, all carried. They say a `1.1.0-rc.2` database
      runs step 0010, a `1.1.0-rc.1` one 0008 to 0010, a `1.0.0` or rc.2 to rc.5 one 0004 to 0010, and a `1.0.0-rc.1`
      one 0002 to 0010; and "Before 1.1.0": Jim's retest of one test mail's From header. Brought up to date in
      maintenance task 22, at its commit: tasks 19 to 22, the same upgrade steps (tasks 20 to 22 add none), the known
      issue that tasks 20 and 21 closed taken out and the one task 22 found added, and in "Before 1.1.0" Jim's server
      test of this build: the From header, the server questions, the account editor and the About and License pages.
      Brought up to date again in maintenance task 22b, at its commit: task 22b added to what changed, and the known
      issue task 22 found (the Debug output staff flag) taken out, as it is fixed; the upgrade steps are the same.
      Brought up to date again in maintenance task 22c, at its commit: task 22c added to what changed; the upgrade
      steps and the known issues are the same. Brought up to date again in maintenance task 22d, at its commit: task
      22d added to what changed, and the three items it found and did not change added to the known issues; the
      upgrade steps are the same. Brought up to date again in maintenance task 22e, at its commit: task 22e added to
      what changed, the three items task 22d found taken out of the known issues, as they are fixed, and the two items
      task 22e found and did not change added; the upgrade steps are the same. Brought up to date again in maintenance
      task 22f, at its commit: task 22f added to what changed, and the two items task 22e found taken out of the known
      issues, as they are fixed; the upgrade steps are the same.
- [x] Jim says "start it" for `1.1.0-rc.3`, after CI accepts maintenance task 22f's commit. CI accepted `29161f1`
      (section 2), and Jim said "start it" on 2026-12-05 (release cut run 47540290037, dispatched 16:08:54Z; recorded
      in maintenance task 23).

For `1.1.0`:

- [x] The version is named: Jim's decisions of 2026-12-04 (his brief for maintenance task 20: task 23 is the `1.1.0`
      version commit, after the `1.1.0-rc.3` cut and his server test) and of 2026-12-05 (his brief for maintenance task
      23: the version commit, with the lift; no tag, no release, the cut on his word).
- [x] Every task before the cut is accepted: maintenance task 22f at `29161f1` (Modern core 47536621823, all 21 jobs;
      Baseline integrity 47536621839), and through it task 22e, recorded in maintenance task 23; tasks 18 to 22d as
      listed for `1.1.0-rc.3`, above; and maintenance task 23 at `075fb1b` (Modern core 47562262049, all 21 jobs;
      Baseline integrity 47562262147), recorded in maintenance task 23b.
- [x] The release notes (`docs/RELEASE-NOTES-1.1.0.md`, the living notes, finished at the version commit) list every
      open item a host or player can hit, checked in maintenance task 23 against `ROADMAP.md` at `29161f1`, the
      `1.1.0-rc.3` notes' known issues (all carried, the Grizzly Bear among them, by Jim's decision of 2026-12-05) and
      the "found, not changed" list of task 22f. They say a `1.1.0-rc.3` database runs no step, a `1.1.0-rc.2` one step
      0010, a `1.1.0-rc.1` one 0008 to 0010, a `1.0.0` or rc.2 to rc.5 one 0004 to 0010, and a `1.0.0-rc.1` one 0002 to
      0010; "Before 1.1.0" is done; and their Status is the public hosting status in Jim's words.
- [x] Jim says "start it" for `1.1.0`, after CI accepts maintenance task 23b's commit, the one it is cut from (Jim's
      brief for maintenance task 23b, 2026-12-05: the tag message and the package's `INSTALL.txt` carry the status
      without Markdown, so the cut moves from task 23's version commit, `075fb1b`, to task 23b's). He did on
      2026-12-05, after CI accepted `91b7b3d` (recorded in maintenance task 24).

## 1. The version commit

One commit on `main`, made from the expected starting SHA, that changes the version and nothing else of substance:

- `src/Version.php`: `CURRENT` to the new version (`'1.0.0-rc.1'`; `'1.0.0-rc.2'` in task 21; `'1.0.0-rc.3'` in
  task 23; `'1.0.0-rc.4'` in task 25; `'1.0.0-rc.5'` in task 29; `'1.0.0'` in task 33; `'1.1.0-rc.1'` in maintenance
  task 9; `'1.1.0-rc.2'` in maintenance task 18; `'1.1.0-rc.3'` in maintenance task 19; `'1.1.0'` in maintenance
  task 23).
- `project.json`: `version` to the same, and `phase` to what the version is: `release-candidate` for a test build,
  `released` for a release (`scripts/validate-project.py` defines both since task 33).
- `docs/VERSIONING.md`: the "Current version:" line to the same, and "No such tag exists yet" to what will be true
  after the tag.
- `tests/tooling/test_version.py`: the pinned value in `test_code_project_and_docs_agree_on_a_valid_version` to the
  new version. That assertion exists so the version changes only on purpose; updating it here is that purpose.
- `docs/RELEASE-NOTES-<version>.md`: drop the "Draft. This test build has not been cut." paragraph and give the date.
  Since `1.0.0`, a release's notes are drafted in `docs/RELEASE-NOTES-<MAJOR.MINOR.PATCH>.md`, and each test build's
  notes are made from that draft (for `1.1.0-rc.1`, from `docs/RELEASE-NOTES-1.1.0.md`), which stays the draft until
  the release's own version commit.
- `README.md` and `SECURITY.md`: their "`main` is `1.0.0-dev`" lines to the new version, still saying it is a test
  build (or, for a release, the release), with the public hosting status, since maintenance task 23 in Jim's words,
  word for word wherever it is stated (his decision of 2026-12-05):
  **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md).
  Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game
  to the public. **No independent security review** has been done.
- `ROADMAP.md` and `docs/CHANGES-FROM-1.1.2.md`: record the version commit.

Checks before pushing it (each must pass; record the output in the cut's evidence doc):

- [ ] Remote `main` is at the expected starting SHA. If it moved, stop.
- [ ] The working tree holds only the version commit's changes.
- [ ] `python3 scripts/verify-historical-baseline.py` passes and `historical-source-1.1.2` is unchanged (tag object
      `51cab4fbe58a234651a3177a56289b18bc152b4d`, commit `bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`).
- [ ] `python3 scripts/validate-project.py` passes.
- [ ] `python3 -m unittest tests/tooling/test_version.py -v` passes with the new version.
- [ ] `composer check`, both PHPStan gates, PHPUnit on PHP 8.4 and 8.5.
- [ ] `python3 scripts/build-release-package.py --out <absolute folder outside the tree>` twice, into two folders:
      the two `.zip.sha256` files must be the same, and the zip's name must carry the new version.
- [ ] `git diff --check` is clean.
- [ ] `docs/RELEASE-NOTES-<version>.md` is under 50 KB (51,200 bytes). The release cut workflow posts it as the GitHub
      release's notes, and GitHub's answer for a release carries them; the update check (maintenance task 7) reads
      that answer and refuses one larger than 64 KB, which notes of about 58 KB would reach, so every server's check
      would then fail at the response stage (maintenance task 7, "Found, not changed", item 4). Added in maintenance
      task 9; `1.1.0-rc.1`'s notes are 22,909 bytes, `1.1.0-rc.2`'s 14,175 bytes, `1.1.0-rc.3`'s 9,422 bytes at its
      version commit, 14,976 bytes as maintenance task 22 brought them up to date, 15,463 bytes as maintenance task
      22b did, 16,389 bytes as maintenance task 22c did, 18,060 bytes as maintenance task 22d did, 20,385 bytes as
      maintenance task 22e did, and 21,399 bytes as maintenance task 22f did; `1.1.0`'s, the living notes, are under
      40,000 bytes (`test_release_notes_size.py`; 39,893 bytes at maintenance task 23's version commit, and 39,919
      bytes at maintenance task 23b's commit, the one it is cut from).

Push with a normal, non-force `git push`. No tag yet.

For `1.0.0-rc.2` these checks ran in Phase 6 task 21, for `1.0.0-rc.3` in Phase 6 task 23, for `1.0.0-rc.4` in
Phase 6 task 25, for `1.0.0-rc.5` in Phase 6 task 29, for `1.0.0` in Phase 6 task 33, for `1.1.0-rc.1` in
maintenance task 9, for `1.1.0-rc.2` in maintenance task 18, and for `1.1.0-rc.3` in maintenance task 19, again at
maintenance task 22's commit, again at maintenance task 22b's commit, again at maintenance task 22c's commit, again
at maintenance task 22d's commit, again at maintenance task 22e's commit, and again at maintenance task 22f's commit,
the one it is cut from, and for `1.1.0` in maintenance task 23 and again at maintenance task 23b's commit, the one it
is cut from; their output is in each task's evidence doc.

## 2. CI acceptance of the version commit

The version commit is accepted only when, on that exact commit:

- [x] Modern core is SUCCESS on both legs (PHP 8.4 with MariaDB 11.4, PHP 8.5 with MySQL 8.4): every `checks`, `http`
      shard and `result` job, with the actual totals recorded. For `1.0.0-rc.1`: run 43449051336 on `2bbc69d`, all 14
      jobs, on `ubuntu-24.04` (PHP 8.4 shards 14:44, 10:29, 15:24, 14:50, 13:37; PHP 8.5 shards 17:33, 16:58, 17:46,
      17:59, 10:32).
- [x] Baseline integrity is SUCCESS. For `1.0.0-rc.1`: run 43449051323 on `2bbc69d`.
- [x] For `1.0.0-rc.2`: both of the above on task 21's version commit, `100103d`: Modern core 43852203138, all 14
      jobs (PHP 8.4 shards 9:51, 9:18, 10:43, 15:46, 14:36; PHP 8.5 shards 14:09, 11:15, 17:46, 14:05, 11:23);
      Baseline integrity 43852203104.
- [x] For `1.0.0-rc.3`: both of the above on task 23's version commit, `0632351`: Modern core 43999468955, all 14
      jobs (PHP 8.4 checks 2:23, shards 13:28, 14:16, 9:46, 16:17, 16:14; PHP 8.5 checks 2:37, shards 12:41, 12:03,
      16:53, 10:58, 10:44; on both legs the release upgrade check installed `v1.0.0-rc.2` and upgraded it to `0632351`,
      41 tables, and `--release-ref HEAD` matched too); Baseline integrity 43999469169 (recorded in task 24).
- [x] For `1.0.0-rc.4`: both of the above on task 25's version commit, `8aa67b8`: Modern core 44141402100, all 14
      jobs (PHP 8.4 checks 2:19, shards 10:50, 10:03, 16:31, 10:25, 10:22; PHP 8.5 checks 2:43, shards 12:00, 11:41,
      16:08, 10:45, 16:49; on both legs the release upgrade check installed `v1.0.0-rc.3` and upgraded it to `8aa67b8`,
      41 tables, and `--release-ref HEAD` matched too); Baseline integrity 44141401926 (recorded in task 26).
- [x] For `1.0.0-rc.5`: both of the above on task 29's version commit, `0dfdb1d`: Modern core 44513763444, all 14
      jobs (PHP 8.4 checks 2:21, shards 9:00, 11:23, 10:28, 13:25, 16:35; PHP 8.5 checks 2:49, shards 11:39, 20:25,
      12:05, 11:18, 11:09; on both legs the release upgrade check installed `v1.0.0-rc.4` and upgraded it to `0dfdb1d`,
      41 tables, and `--release-ref HEAD` matched too); Baseline integrity 44513763427 (recorded in task 30).
- [x] For `1.0.0`: both of the above on task 33's version commit, `5e97a55`: Modern core 44896133422, all 14 jobs
      (PHP 8.4 checks 2:20, shards 14:09, 10:58, 10:22, 10:20, 10:21; PHP 8.5 checks 2:39, shards 12:21, 11:47,
      12:47, 10:59, 11:18; on both legs the release upgrade check installed `v1.0.0-rc.5` and upgraded it to
      `5e97a55`, 41 tables, and `--release-ref HEAD` matched too); Baseline integrity 44896133380 (recorded in task
      34).
- [x] For `1.1.0-rc.1`: both of the above on maintenance task 9's version commit, `380b0de`: Modern core 46755053728,
      all 14 jobs (PHP 8.4 checks 3:34, shards 16:43, 11:24, 10:10, 14:53, 16:38; PHP 8.5 checks 3:51, shards 10:47,
      12:13, 19:39, 14:14, 13:23; on both legs the release upgrade check installed `v1.0.0` and upgraded it to
      `380b0de`, 41 tables, and `--release-ref HEAD` matched too); Baseline integrity 46755053656 (recorded in
      maintenance task 10).

From maintenance task 10 on, Modern core has a third leg, PHP 8.4 with MariaDB 10.11 (Jim's decision of 2026-12-01),
so a version commit is accepted only with all 21 Modern core jobs (three legs of 7) and Baseline integrity. Each leg's
`checks` job prints the release upgrade check's lines, one for each release it upgrades from, each followed by the
upgrade's report:

- `Release upgrade check: <release> installed, upgraded to <commit>, and the same schema and data as a fresh install (<N> tables). Upgrade report:`
  for the newest release tag; and, while that tag is a test build, a second such line for the latest full release
  (after `v1.1.0-rc.1`: `v1.1.0-rc.1` first, then `v1.0.0`);
- then, from the `--release-ref HEAD` step, `Release upgrade check: HEAD installed, upgraded to <commit>, …`.

Record each line's release on every leg.

- [x] For `1.1.0-rc.2`: both on maintenance task 18's version commit, `13a8da3`: Modern core 47245153319, all 21 jobs,
      each on its first attempt (PHP 8.4 with MariaDB 10.11: checks 2:51, shards 11:36, 10:24, 10:51, 10:17, 13:57,
      result 0:04; PHP 8.4 with MariaDB 11.4: checks 3:59, shards 19:32, 15:43, 18:03, 16:27, 14:05, result 0:03; PHP
      8.5 with MySQL 8.4: checks 4:34, shards 13:23, 20:37, 17:05, 14:43, 12:11, result 0:06; the slowest 20:37; the run
      took 21:17, 01:38:23Z to 01:59:40Z). On every leg the release upgrade check installed `v1.1.0-rc.1`, `v1.0.0` and
      `HEAD`, each "upgraded to 13a8da3, and the same schema and data as a fresh install (41 tables)". Baseline
      integrity 47245153336 (recorded in maintenance task 19).

- [x] For `1.1.0-rc.3`: both on maintenance task 22f's commit, the one it is cut from (Jim's decisions of
      2026-12-04 and 2026-12-05); `5386b90`, its version commit, was accepted too (Modern core 47350464119, Baseline
      integrity 47350464200), and so were maintenance task 22's `e9faf7c` (Modern core 47429800420, Baseline integrity
      47429800488), maintenance task 22b's `9499a4f` (Modern core 47443190499, Baseline integrity 47443190457),
      maintenance task 22c's `a7f5775` (Modern core 47462869085, Baseline integrity 47462869007) and maintenance task
      22d's `73df037` (Modern core 47513367767, Baseline integrity 47513367734). Maintenance task 22e's `19f355c` was
      not: Modern core 47524115306 failed, `http (3)` on all three legs (its new test's own helper), and Baseline
      integrity 47524115300 passed. That run stays on record, and task 22e is accepted through task 22f's commit.
      Done: Modern core 47536621823 on `29161f1`, all 21 jobs, each on its first attempt (PHP 8.4 with MariaDB 10.11:
      checks 2:56, shards 10:10, 18:27, 11:32, 18:43, 12:48, result 0:03; PHP 8.4 with MariaDB 11.4: checks 2:56, shards
      16:01, 11:44, 10:52, 11:45, 12:08, result 0:03; PHP 8.5 with MySQL 8.4: checks 3:07, shards 19:35, 22:40, 11:42,
      13:58, 17:38, result 0:04; the slowest 22:40, over the 21-minute guideline, which is not part of acceptance; the
      run took 22:50, 15:30:47Z to 15:53:37Z). On every leg the release upgrade check installed `v1.1.0-rc.2`,
      `v1.0.0` and `HEAD`, each "upgraded to 29161f1, and the same schema and data as a fresh install (41 tables)".
      Baseline integrity 47536621839 (recorded in maintenance task 23).
- [x] For `1.1.0`: both on maintenance task 23b's commit, the one it is cut from (Jim's brief for maintenance task
      23b, 2026-12-05), all 21 Modern core jobs and Baseline integrity. On every leg the release upgrade check installs
      `v1.1.0-rc.3`, then the latest full release, `v1.0.0`, then `HEAD`. Maintenance task 23's version commit,
      `075fb1b`, was accepted: Modern core 47562262049, all 21 jobs, each on its first attempt (PHP 8.4 with MariaDB
      10.11: checks 2:57, shards 11:22, 12:33, 19:02, 21:20, 11:17, result 0:02; PHP 8.4 with MariaDB 11.4: checks 2:53,
      shards 18:20, 20:15, 11:12, 12:19, 14:56, result 0:05; PHP 8.5 with MySQL 8.4: checks 3:18, shards 12:59, 18:04,
      13:04, 12:03, 17:10, result 0:04; the slowest 21:20, over the 21-minute guideline, which is not part of
      acceptance; the run took 21:28, 19:54:23Z to 20:15:51Z). On every leg the release upgrade check installed
      `v1.1.0-rc.3`, `v1.0.0` and `HEAD`, each "upgraded to 075fb1b, and the same schema and data as a fresh install
      (41 tables)". Baseline integrity 47562262147 (recorded in maintenance task 23b). Done: Modern core 47572342057 on
      `91b7b3d`, all 21 jobs, each on its first attempt (PHP 8.4 with MariaDB 10.11: checks 2:52, shards 12:05, 18:30,
      20:32, 13:18, 10:56, result 0:03; PHP 8.4 with MariaDB 11.4: checks 2:51, shards 13:22, 12:15, 14:59, 15:41,
      15:02, result 0:03; PHP 8.5 with MySQL 8.4: checks 3:48, shards 18:11, 20:11, 20:15, 13:43, 11:26, result 0:03;
      the slowest 20:32; the run took 27:43, 21:38:33Z to 22:06:16Z, with jobs waiting for runners). On every leg the
      release upgrade check installed `v1.1.0-rc.3`, `v1.0.0` and `HEAD`, each "upgraded to 91b7b3d, and the same
      schema and data as a fresh install (41 tables)". Baseline integrity 47572342113 (recorded in maintenance task
      24).

A run that a later push cancelled is not acceptance, and no earlier commit's run stands in for it. A failed run stays on
record. If anything fails, fix it in a new commit and start this section again on that commit; the tag goes on the
commit CI accepted.

## 3. The tag (only on Jim's go)

An annotated tag on the accepted version commit, named `v<version>` (`v1.1.0` for this cut). It matches the release
tag pattern the release upgrade check reads (`scripts/release-upgrade-check.py`, `vMAJOR.MINOR.PATCH` or
`vMAJOR.MINOR.PATCH-rc.N`), so from the next commit on every Modern core run installs it and upgrades it to the commit
under test; while it is a test build, the run also installs the latest full release and upgrades it (maintenance task
10).

The tag message for `1.1.0`, exactly. The release cut workflow takes the first fenced block after this section's
heading, so this block stays first:

```
Legend of the Green Dragon - Resurrection 1.1.0

The second release of Resurrection, after 1.0.0 and three test builds of 1.1.0, 1.1.0-rc.1 to 1.1.0-rc.3, each tested
on a real server.

Public hosting: approved by the maintainer as of 1.1.0. Every project gate is met (docs/SECURITY-STATUS.md). Each host
completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the public.
No independent security review has been done.

Based on Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime
Development Team. Licensed under CC BY-NC-SA 2.0 (LICENSE.txt). Resurrection's changes: Phoenix 2:33 LLC (NOTICE).

Fresh installs, or an upgrade from 1.1.0-rc.3 (no step), 1.1.0-rc.2 (step 0010), 1.1.0-rc.1 (steps 0008 to 0010), 1.0.0
or 1.0.0-rc.2 to 1.0.0-rc.5 (steps 0004 to 0010) or 1.0.0-rc.1 (steps 0002 to 0010); no 1.1.2 database is upgraded.
New since 1.0.0: limits on sign-ups, comments and player mail; optional SMTP mail, and a sender name in every mail; a
daily update check that tells staff of a newer release; the rebuilt staff area (one staff shell with Staff home,
Settings in ten groups with a setup checklist, every staff list rebuilt, the account editor in plain words); every
action that cannot be undone asks first on a page from the server; About and License pages that say what the game is
now; and MariaDB 10.11 supported. Known issues, among them mail best effort: docs/RELEASE-NOTES-1.1.0.md. Hosting:
docs/HOST-GUIDE.md.
```

(Written in maintenance task 23, 2026-12-05, in 1.0.0's and rc.3's shape, with the public hosting status in Jim's
wording of 2026-12-05, word for word, its two bold phrases marked with asterisks as he wrote them. Each line checked
against the code and the documents at the version commit in its evidence doc,
`docs/MAINT23-1.1.0-VERSION-20261205.md`: 1,540 bytes with SHA-256
`531309ee837fc65c8839e1dbefffeabf3a4652dc1f35f9fe7ef2128407ee23aa` by the release cut workflow's recipe. Never used:
the tag message is plain text, where Markdown is not rendered, so the asterisks would have shown as they are. In
maintenance task 23b, 2026-12-05, the status is the same words in the same order with no Markdown, as in the package's
`INSTALL.txt`, and the rest of the message is unchanged: 1,532 bytes with SHA-256
`9ba8716ccbb1808755c21ac3245fb75a16706f28f4360f546e0436430ed03f2c` by the release cut workflow's recipe
(`docs/MAINT23B-20261205.md`).)

- [x] For `1.1.0`: the tag, made by the release cut workflow on Jim's "start it", on maintenance task 23b's commit
      once CI accepts it (not task 23's version commit, `075fb1b`), with the message above byte for byte. Made on
      2026-12-05 by release cut run 47575140154 on Jim's "start it": `v1.1.0`, tag object
      `f132925cf201e264e8abc3db57187b02365e55dd`, annotated, by github-actions[bot] (2026-12-05T22:08:25Z), on
      `91b7b3d4584a4d30e5ef6cb5d721b512e5298311`; its message, read from the tag object, is the block above, 1,532
      bytes, SHA-256 `9ba8716c…3f2c`, with no `*` (recorded in maintenance task 24).

History: the tag message for `1.1.0-rc.3`, exactly as tagged:

```
Legend of the Green Dragon - Resurrection 1.1.0-rc.3

The third test build of Resurrection 1.1.0: a candidate for hosts and players to try. It is not the release, it has
had no independent security review, and it is not certified for public game hosting.

Based on Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime
Development Team. Licensed under CC BY-NC-SA 2.0 (LICENSE.txt). Resurrection's changes: Phoenix 2:33 LLC (NOTICE).

Fresh installs, or an upgrade from 1.1.0-rc.2 (step 0010), 1.1.0-rc.1 (steps 0008 to 0010), 1.0.0 or 1.0.0-rc.2 to
1.0.0-rc.5 (steps 0004 to 0010) or 1.0.0-rc.1 (steps 0002 to 0010); no 1.1.2 database is upgraded. New since
1.1.0-rc.2: every mail the game sends names its sender beside the address, "Legend of the Green Dragon" by default, a
setting in Settings, Server and mail; every action that cannot be undone, a staff member's or a player's, asks on a
page from the server, never in the browser; the account editor in plain words, its stored values shown as text; and
About and License pages that say what the game is now and keep the 1.1.2 authors' text. Known issues, among them mail
best effort: docs/RELEASE-NOTES-1.1.0-rc.3.md. Hosting: docs/HOST-GUIDE.md.
```

(Written in maintenance task 19, 2026-12-04, in rc.2's shape, with its byte count and SHA-256 in
`docs/MAINT19-20261204.md`. Never used: on Jim's decision of 2026-12-04 the build is cut at maintenance task 22's
commit, not at task 19's. Brought up to date in maintenance task 22, 2026-12-04: tasks 20 to 22 added to "New since
1.1.0-rc.2", and the known issue they closed, some staff actions asking only in the browser, taken out. Each line
checked against the code and the documents at that commit in its evidence doc, `docs/MAINT22-20261204.md`, with the
message's byte count and SHA-256. Checked again in maintenance task 22b, 2026-12-04, at its commit, the one the build
is cut from: every line still holds, so the message is unchanged, with the same byte count and SHA-256
(`docs/MAINT22B-20261204.md`). Not used at that commit: on Jim's decision of 2026-12-04 the build is cut at maintenance
task 22c's commit. Checked again in maintenance task 22c, 2026-12-05, at its commit, the one the build is cut from:
every line still holds, so the message is unchanged, 1,251 bytes with SHA-256
`6235449c6631ded6c422262debcfad9b7beb1bd733ef134196a291cc82901875` by the release cut workflow's recipe
(`docs/MAINT22C-20261205.md`). Not used at that commit: on Jim's decision of 2026-12-05 the build is cut at maintenance
task 22d's commit. Checked again in maintenance task 22d, 2026-12-05, at its commit, the one the build is cut from:
every line still holds, so the message is unchanged, 1,251 bytes with SHA-256
`6235449c6631ded6c422262debcfad9b7beb1bd733ef134196a291cc82901875` by the release cut workflow's recipe
(`docs/MAINT22D-20261205.md`). Not used at that commit: on Jim's decision of 2026-12-05 the build is cut at maintenance
task 22e's commit. Checked again in maintenance task 22e, 2026-12-05, at its commit, the one the build is cut from:
every line still holds, so the message is unchanged, 1,251 bytes with SHA-256
`6235449c6631ded6c422262debcfad9b7beb1bd733ef134196a291cc82901875` by the release cut workflow's recipe
(`docs/MAINT22E-20261205.md`). Not used at that commit: CI did not accept it, and on Jim's rule of 2026-12-05 the
build is cut at maintenance task 22f's commit. Checked again in maintenance task 22f, 2026-12-05, at its commit, the
one the build is cut from: every line still holds, so the message is unchanged, 1,251 bytes with SHA-256
`6235449c6631ded6c422262debcfad9b7beb1bd733ef134196a291cc82901875` by the release cut workflow's recipe
(`docs/MAINT22F-20261205.md`). Moved here byte for byte in maintenance task 23.)

- [x] For `1.1.0-rc.3`: the tag, made by the release cut workflow on Jim's "start it", on maintenance task 22f's
      commit once CI accepts it, with the message above byte for byte. Made on Jim's "start it" (2026-12-05) by release
      cut run 47540290037: `v1.1.0-rc.3`, tag object `ceece1b84de2a2a6cc4c1cbb90ae21d84e599584`, annotated, by
      github-actions[bot] (2026-12-05T16:09:05Z), on `29161f1d44460a3e28e973fe0cc0a18751c943a6`; its message is the
      block above, 1,251 bytes, SHA-256 `6235449c…1875`, unsigned as the earlier tags are (recorded in maintenance task
      23).

History: the tag message for `1.1.0-rc.2`, exactly as tagged:

```
Legend of the Green Dragon - Resurrection 1.1.0-rc.2

The second test build of Resurrection 1.1.0: a candidate for hosts and players to try. It is not the release, it has
had no independent security review, and it is not certified for public game hosting.

Based on Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime
Development Team. Licensed under CC BY-NC-SA 2.0 (LICENSE.txt). Resurrection's changes: Phoenix 2:33 LLC (NOTICE).

Fresh installs, or an upgrade from 1.1.0-rc.1 (steps 0008 and 0009), 1.0.0 or 1.0.0-rc.2 to 1.0.0-rc.5 (steps 0004
to 0009) or 1.0.0-rc.1 (steps 0002 to 0009); no 1.1.2 database is upgraded. New since 1.1.0-rc.1: the admin area
overhaul (one staff shell and navigation, Staff home, Settings in ten groups with a setup checklist, and every staff
list rebuilt), MariaDB 10.11 supported, and the host checklist and the personal data list in the host guide. Known
issues, among them mail best effort, some staff actions asking only in the browser, and SMTP still to be tested on a
real mail service before 1.1.0: docs/RELEASE-NOTES-1.1.0-rc.2.md. Hosting: docs/HOST-GUIDE.md.
```

(Written in maintenance task 18, 2026-12-04, in rc.1's shape. Each line checked against the code and the documents at
the version commit in its evidence doc, `docs/MAINT18-20261204.md`, with the message's byte count and SHA-256. Moved
here byte for byte in maintenance task 19.)

- [x] For `1.1.0-rc.2`: the tag, made by the release cut workflow on Jim's "start it", on maintenance task 18's version
      commit once CI accepts it, with the message above byte for byte. Made on Jim's "start it" (2026-12-04) by release
      cut run 47306870539: `v1.1.0-rc.2`, tag object `b382629ab9584d7aeae467ed79973a372da847a4`, annotated, by
      github-actions[bot] (2026-12-04T09:28:54Z), on `13a8da3fb790afdc71ffe11b19546aca21525282`; its message is the
      block above, 1,156 bytes, SHA-256 `fe7fd21d…7a29`, unsigned as the earlier tags are (recorded in maintenance task
      19).

History: the tag message for `1.1.0-rc.1`, exactly as tagged:

```
Legend of the Green Dragon - Resurrection 1.1.0-rc.1

The first test build of Resurrection 1.1.0: a candidate for hosts and players to try. It is not the release, it has
had no independent security review, and it is not certified for public game hosting.

Based on Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime
Development Team. Licensed under CC BY-NC-SA 2.0 (LICENSE.txt). Resurrection's changes: Phoenix 2:33 LLC (NOTICE).

Fresh installs, or an upgrade from 1.0.0 or 1.0.0-rc.2 to 1.0.0-rc.5 (steps 0004 to 0007) or 1.0.0-rc.1 (steps 0002 to
0007); no 1.1.2 database is upgraded. New since 1.0.0: no session file for visitors who keep no cookies, limits on
sign-ups, comments and player mail, a deleted character's records removed, optional SMTP mail, and a daily update
check, on by default. Known issues, among them mail best effort, abuse controls beyond the game's own limits left to
the operator, and staff pages unchanged until the admin overhaul: docs/RELEASE-NOTES-1.1.0-rc.1.md. Hosting:
docs/HOST-GUIDE.md.
```

(Written in maintenance task 9, 2026-12-01, in 1.0.0's and rc.5's shape. Each line checked against the code and the
documents at the version commit in its evidence doc. Moved here byte for byte in maintenance task 18.)

- [x] For `1.1.0-rc.1`: the tag, made by the release cut workflow on Jim's go, on maintenance task 9's version commit
      once CI accepts it, with the message above byte for byte. Made on Jim's "start it" (2026-12-01) by release cut
      run 46782206307: `v1.1.0-rc.1`, tag object `341cc6ff44b1a5f0bd3a9b45799bcddcb5817595`, annotated, by
      github-actions[bot] (2026-12-02T00:50:06Z), on `380b0def8a3052deff58902b0d0c98d44c16cf47`; its message is the
      block above, 1,077 bytes, SHA-256 `cc1f2f3c…5357`, unsigned as the earlier tags are (recorded in maintenance task
      10).

History: the tag message for `1.0.0`, exactly as tagged:

```
Legend of the Green Dragon - Resurrection 1.0.0

The first release of Resurrection. It has had no independent security review, and it is not certified for public
game hosting.

Based on Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime
Development Team. Licensed under CC BY-NC-SA 2.0 (LICENSE.txt). Resurrection's changes: Phoenix 2:33 LLC (NOTICE).

Fresh installs, or an upgrade from 1.0.0-rc.5, 1.0.0-rc.4, 1.0.0-rc.3 or 1.0.0-rc.2 (no step) or 1.0.0-rc.1 (steps
0002 and 0003); no 1.1.2 database is upgraded. Known issues, among them mail only through PHP's mail(), best effort,
mail links in the web server's access log, abuse controls beyond sign-in throttling left to the operator, and 1.1.2
behaviors kept as recorded: docs/RELEASE-NOTES-1.0.0.md. Hosting: docs/HOST-GUIDE.md.
```

(Written in Phase 6 task 33, 2026-11-21, in rc.5's shape. Each line checked against the code and the documents at the
version commit in its evidence doc. Moved here byte for byte in maintenance task 9.)

- [x] For `1.0.0`: the tag, made by the release cut workflow on Jim's go, on task 33's version commit once CI accepts
      it, with the message above byte for byte. Made on 2026-11-21 by release cut run 44904200787 on Jim's "start
      it": `v1.0.0`, tag object `d096f19302233f29a4b1ecc134f2badfd96ce28d`, annotated, by github-actions[bot], on
      `5e97a55afd08735cbe6da58458cc6e06a87d5f13`; its message is the block above, 838 bytes, SHA-256
      `75be9c44…1b0a` (recorded in task 34).

History: the tag message for `1.0.0-rc.5`, exactly as tagged:

```
Legend of the Green Dragon - Resurrection 1.0.0-rc.5

The fifth test build of Resurrection 1.0.0: a candidate for hosts and players to try. It is not the release, it has
had no independent security review, and it is not certified for public game hosting.

Based on Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime
Development Team. Licensed under CC BY-NC-SA 2.0 (LICENSE.txt). Resurrection's changes: Phoenix 2:33 LLC (NOTICE).

Fresh installs, or an upgrade from 1.0.0-rc.4, 1.0.0-rc.3 or 1.0.0-rc.2 (no step) or 1.0.0-rc.1 (steps 0002 and
0003); no 1.1.2 database is upgraded. Known issues, among them mail only through PHP's mail(), best effort, mail links
in the web server's access log, abuse controls beyond sign-in throttling left to the operator, and 1.1.2 behaviors
kept as recorded: docs/RELEASE-NOTES-1.0.0-rc.5.md. Hosting: docs/HOST-GUIDE.md.
```

(Written in Phase 6 task 29, 2026-11-19, in rc.4's shape. Each line checked against the code and the documents at the
version commit in its evidence doc. Moved here byte for byte in task 33.)

- [x] For `1.0.0-rc.5`: the tag, made by the release cut workflow (run 44597371544, started with task 29's four inputs
      on Jim's request, 2026-11-19): tag object `5498b1c4efff4f3dc1f565d90197181f4cf8f598`, annotated, by
      `github-actions[bot]`, on `0dfdb1d76c3ab4a0e00db695b32f66108b70c332`, with the message above byte for byte (910
      bytes, SHA-256 `df9dbfac…7f0b`). `v1.0.0-rc.1` to `v1.0.0-rc.4` and `historical-source-1.1.2` are unchanged
      (recorded in task 30).

History: the tag message for `1.0.0-rc.4`, exactly as tagged:

```
Legend of the Green Dragon - Resurrection 1.0.0-rc.4

The fourth test build of Resurrection 1.0.0: a candidate for hosts and players to try. It is not the release, it has
had no independent security review, and it is not certified for public game hosting.

Based on Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime
Development Team. Licensed under CC BY-NC-SA 2.0 (LICENSE.txt). Resurrection's changes: Phoenix 2:33 LLC (NOTICE).

Fresh installs, or an upgrade from 1.0.0-rc.3 or 1.0.0-rc.2 (no step) or 1.0.0-rc.1 (steps 0002 and 0003); no 1.1.2
database is upgraded. Known issues, among them mail only through PHP's mail(), best effort, mail links in the web
server's access log, abuse controls beyond sign-in throttling left to the operator, and 1.1.2 behaviors kept as
recorded: docs/RELEASE-NOTES-1.0.0-rc.4.md. Hosting: docs/HOST-GUIDE.md.
```

(Written in Phase 6 task 25, 2026-11-17, in rc.3's shape. Each line checked against the code and the documents at the
version commit in its evidence doc.)

- [x] For `1.0.0-rc.4`: the tag, made by the release cut workflow (run 44146251504, started with task 25's four inputs
      on Jim's request, 2026-11-17): tag object `f3de19861d76bdd4f8526c70af0a69d614217af7`, annotated, by
      `github-actions[bot]`, on `8aa67b8429e433a3f1b3b8b997ef5d2d3233b918`, with the message above byte for byte (899
      bytes, SHA-256 `c61d49fb…22b8`). `v1.0.0-rc.1`, `v1.0.0-rc.2`, `v1.0.0-rc.3` and `historical-source-1.1.2` are
      unchanged (recorded in task 26).

History: the tag message for `1.0.0-rc.3`, exactly as tagged:

```
Legend of the Green Dragon - Resurrection 1.0.0-rc.3

The third test build of Resurrection 1.0.0: a candidate for hosts and players to try. It is not the release, it has
had no independent security review, and it is not certified for public game hosting.

Based on Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime
Development Team. Licensed under CC BY-NC-SA 2.0 (LICENSE.txt). Resurrection's changes: Phoenix 2:33 LLC (NOTICE).

Fresh installs, or an upgrade from 1.0.0-rc.2 (no step) or 1.0.0-rc.1 (steps 0002 and 0003); no 1.1.2 database is
upgraded. Known issues, among them mail only through PHP's mail(), best effort, mail links in the web server's access
log, abuse controls beyond sign-in throttling left to the operator, and 1.1.2 behaviors kept as recorded:
docs/RELEASE-NOTES-1.0.0-rc.3.md. Hosting: docs/HOST-GUIDE.md.
```

(Written in Phase 6 task 23, 2026-11-16, in rc.2's shape. Each line checked against the code and the documents at the
version commit in its evidence doc.)

- [x] For `1.0.0-rc.3`: the tag, made by the release cut workflow (run 44055317395, started with task 23's four inputs
      on Jim's request, 2026-11-17): tag object `dec02e9ff601fb445b577d870602aaae6ee91a4a`, annotated, by
      `github-actions[bot]`, on `0632351b9ca410e09971fe79b93992d66b8a658b`, with the message above byte for byte (884
      bytes, SHA-256 `8bd23545…e027de`). `v1.0.0-rc.1`, `v1.0.0-rc.2` and `historical-source-1.1.2` are unchanged
      (recorded in task 24).

History: the tag message for `1.0.0-rc.2`, exactly as tagged:

```
Legend of the Green Dragon - Resurrection 1.0.0-rc.2

The second test build of Resurrection 1.0.0: a candidate for hosts and players to try. It is not the release, it has
had no independent security review, and it is not certified for public game hosting.

Based on Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime
Development Team. Licensed under CC BY-NC-SA 2.0 (LICENSE.txt). Resurrection's changes: Phoenix 2:33 LLC (NOTICE).

Fresh installs, or an upgrade from 1.0.0-rc.1 (steps 0002 and 0003); no 1.1.2 database is upgraded. Known issues,
among them mail only through PHP's mail(), best effort, mail links in the web server's access log, abuse controls
beyond sign-in throttling left to the operator, and 1.1.2 behaviors kept as recorded:
docs/RELEASE-NOTES-1.0.0-rc.2.md. Hosting: docs/HOST-GUIDE.md.
```

(Written in Phase 6 task 21, 2026-11-16, in rc.1's shape. Each line checked against the code and the documents at the
version commit in its evidence doc.)

- [x] For `1.0.0-rc.2`: the tag, made by the release cut workflow (run 43944843726, started with task 21's four inputs
      on Jim's request, 2026-11-16): tag object `147ad5a2800ccff279b8e35f5b56ae1fe877c2d2`, annotated, on
      `100103d76f3e1903e006e0503920054b285040f1`, with the message above byte for byte (861 bytes, SHA-256
      `4b5b7465…b2ed`). `v1.0.0-rc.1` and `historical-source-1.1.2` are unchanged.

History: the tag message for `1.0.0-rc.1`, exactly as tagged:

```
Legend of the Green Dragon - Resurrection 1.0.0-rc.1

The first test build of Resurrection 1.0.0: a candidate for hosts and players to try. It is not the release, it has
had no independent security review, and it is not certified for public game hosting.

Based on Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime
Development Team. Licensed under CC BY-NC-SA 2.0 (LICENSE.txt). Resurrection's changes: Phoenix 2:33 LLC (NOTICE).

Fresh installs only; no 1.1.2 database is upgraded. Known issues, among them mail only through PHP's mail(), best
effort, mail links in the web server's access log, no abuse controls yet, and 1.1.2 behaviors kept as recorded:
docs/RELEASE-NOTES-1.0.0-rc.1.md. Hosting: docs/HOST-GUIDE.md.
```

(Brought up to date in Phase 6 task 14, 2026-11-13: until then the message listed "no account recovery or email
verification" among the known issues, which S11 closed.)

- [x] Done for `1.0.0-rc.1` in Phase 6 task 15 (2026-11-13): tag object `522be1c1dfbbb3fe020ebd6586c7b756372d233b`,
      type commit, on `2bbc69dd50cb62ba3126bc05390b1f84ce34e507`, with the message above byte for byte. The session's
      network refuses tag pushes, so `.github/workflows/release-cut.yml` made and pushed it (run 43458915150, started
      by Jim from the Actions tab); the remote tag resolves to `2bbc69d`.

Never move or delete the tag once pushed. `historical-source-1.1.2` is never touched.

## 4. The release package (only on Jim's go)

What the package holds (since Phase 6 task 16, R1; the `1.0.0-rc.1` zip held only the upload): one folder,
`legend-of-the-green-dragon-resurrection-<version>/`, with `upload/` (exactly the host guide's "Upload these" list, what
goes into the site's folder), `INSTALL.txt` (made from `docs/package/INSTALL.txt`: check the SHA-256, upload the
contents of `upload/`, read the host guide, online at the tag), and beside them `HOST-GUIDE.md`,
`RELEASE-NOTES-<version>.md`, `THIRD-PARTY-LICENSES.md`, `hosting/` with the three sample rule files, and copies of
`LICENSE.txt`, `README.txt` and `NOTICE`. Check `INSTALL.txt` in the built zip before the release goes out. The
release cut workflow (`.github/workflows/release-cut.yml`) builds the same package with the same script.

- [x] From a clean checkout of the tag: `python3 scripts/build-release-package.py --out <absolute folder outside the
      tree>`. It writes `legend-of-the-green-dragon-resurrection-1.0.0-rc.1.zip` and its `.zip.sha256`, and prints the
      file count, size and SHA-256. Record all three. For `1.0.0-rc.1`: 753 files, 3,626,284 bytes,
      `f8b0a1d4f0bb153f649ff849972bb4a8649efd216ed0fec22bb88001cb4a7857`, the same as task 14's builds.
- [x] Build it a second time into another folder; the SHA-256 must match. It matched, in the session and on the runner.
- [x] Unzip it, copy the contents of `upload/` into an empty docroot (before task 16, the whole zip), install through
      `setup.php`, and play to the village and one forest fight (the run recorded in
      `docs/PHASE6-TASK7-RC-MATERIALS-20261107.md` is the pattern). Done in task 15: 41 tables, 24
      modules with 23 active, the village and one forest fight, the footer showing `1.0.0-rc.1`.
- [x] For `1.0.0-rc.2`: the same, by the release cut workflow from the tag. Task 21 built the version commit's package
      twice (its SHA-256 is the workflow's `package_sha256` input), installed it fresh through `setup.php`, and
      upgraded the rc.1 package's install to it. The workflow's build, 3,867,683 bytes, is `sha256:133625b3…e439`, the
      same.
- [x] Attach the zip and its `.sha256` nowhere until Jim says where. The script itself never uploads, tags or publishes,
      and it is not in the package (`docs/HOST-GUIDE.md`, "Do not upload"). For `1.0.0-rc.1` Jim said a GitHub
      pre-release: https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.0.0-rc.1
      (not latest; the zip downloaded back has the same SHA-256). For `1.0.0-rc.2`, the same way:
      https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.0.0-rc.2 (a pre-release,
      not latest; the zip's digest equals the build). For `1.0.0-rc.3`, the same way:
      https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.0.0-rc.3 (a pre-release,
      not latest; the zip's digest equals the build). For `1.0.0-rc.4`, the same way:
      https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.0.0-rc.4 (a pre-release,
      not a draft, not latest; the zip's digest equals the build). For `1.0.0-rc.5`, the same way:
      https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.0.0-rc.5 (a pre-release,
      not a draft, not latest; the zip's digest equals the build).
- [x] For `1.0.0-rc.3`: the same, by the release cut workflow from the tag. Task 23 built the version commit's package
      twice (its SHA-256 is the workflow's `package_sha256` input), installed it fresh through `setup.php`, and
      upgraded the rc.2 and rc.1 packages' installs to it. The workflow's build, 3,868,683 bytes, is
      `sha256:6fe8b132…3569`, the same; the zip downloaded back has that SHA-256, as its `.sha256` says (recorded in
      task 24).
- [x] For `1.0.0-rc.4`: the same, by the release cut workflow from the tag. Task 25 built the version commit's package
      twice (its SHA-256 is the workflow's `package_sha256` input), installed it fresh through `setup.php`, and
      upgraded the rc.3, rc.2 and rc.1 packages' installs to it. The workflow's build,
      `legend-of-the-green-dragon-resurrection-1.0.0-rc.4.zip`, 3,874,626 bytes, is `sha256:cb56e85e…97df`, the same;
      the zip downloaded back through the REST API has that SHA-256, as its `.sha256` says (recorded in task 26).
- [x] For `1.0.0-rc.5`: the same, by the release cut workflow from the tag. Task 29 built the version commit's package
      twice (its SHA-256 is the workflow's `package_sha256` input), installed it fresh through `setup.php`, and
      upgraded the rc.4, rc.3, rc.2 and rc.1 packages' installs to it. The workflow's build,
      `legend-of-the-green-dragon-resurrection-1.0.0-rc.5.zip`, 3,919,931 bytes, is `sha256:2d8e135e…a800`, the same;
      the zip downloaded back through the REST API has that SHA-256, as its `.sha256` says (recorded in task 30).
- [x] For `1.0.0`: the same, by the release cut workflow from the tag, published as the full GitHub release marked
      Latest, not a pre-release and not a draft (the workflow checks all three, and that `/releases/latest` returns
      `v1.0.0`). Task 33 built the version commit's package twice (its SHA-256 is the workflow's `package_sha256`
      input), installed it fresh through `setup.php`, and upgraded the rc.5, rc.4, rc.3, rc.2 and rc.1 packages'
      installs to it.
- [x] Done for `1.0.0` by release cut run 44904200787 (2026-11-21):
      https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.0.0, a full release, not a
      pre-release and not a draft, and `/releases/latest` returns `v1.0.0`. The workflow's build,
      `legend-of-the-green-dragon-resurrection-1.0.0.zip`, 3,913,079 bytes, is `sha256:bf51607d…3c6f`, the same as
      task 33's builds; the zip downloaded back through the REST API has that SHA-256, as its `.sha256` says. The rc
      releases stay pre-releases (recorded in task 34).
- [x] For `1.1.0-rc.1`: the same, by the release cut workflow from the tag, published as a pre-release, not a draft and
      not marked Latest (the workflow checks all three; `/releases/latest` stays `v1.0.0`). Maintenance task 9 built
      the version commit's package twice (its SHA-256 is the workflow's `package_sha256` input); its `INSTALL.txt`
      carries the test build's "not certified for public game hosting" line.
- [x] Done for `1.1.0-rc.1` by release cut run 46782206307 (2026-12-02T00:50Z, on Jim's "start it" of 2026-12-01):
      https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.1.0-rc.1, a pre-release,
      not a draft and not Latest, and `/releases/latest` still returns `v1.0.0`. Its body is
      `docs/RELEASE-NOTES-1.1.0-rc.1.md` at the tag, 22,909 bytes. The workflow's build,
      `legend-of-the-green-dragon-resurrection-1.1.0-rc.1.zip`, 4,092,853 bytes, is `sha256:a7de1325…8ace`, the same as
      task 9's builds; the zip downloaded back through the REST API has that SHA-256, as its `.sha256` says (recorded
      in maintenance task 10).
- [x] For `1.1.0-rc.2`: the same, by the release cut workflow from the tag, published as a pre-release, not a draft and
      not marked Latest. Maintenance task 18 built the version commit's package twice (its SHA-256 is the workflow's
      `package_sha256` input), installed it fresh and upgraded the `v1.1.0-rc.1` and `v1.0.0` installs to it.
- [x] Done for `1.1.0-rc.2` by release cut run 47306870539 (2026-12-04T09:28Z, on Jim's "start it" of 2026-12-04):
      https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.1.0-rc.2, "Legend of the
      Green Dragon - Resurrection 1.1.0-rc.2", a pre-release, not a draft and not Latest (published
      2026-12-04T09:28:59Z), and `/releases/latest` still returns `v1.0.0`. The workflow's build,
      `legend-of-the-green-dragon-resurrection-1.1.0-rc.2.zip`, 4,404,993 bytes, is `sha256:4379357e…40c5`, the same as
      task 18's builds; the zip downloaded back is byte-identical, and its `.sha256` asset matches (recorded in
      maintenance task 19).
- [x] For `1.1.0-rc.3`: maintenance task 19 built the version commit's package twice (its SHA-256 is the workflow's
      `package_sha256` input), installed it fresh and upgraded the `v1.1.0-rc.2`, `v1.1.0-rc.1` and `v1.0.0` installs
      to it. The cut itself follows on Jim's "start it". Maintenance tasks 22, 22b and 22c did the same for their own
      commits (`docs/MAINT22-20261204.md`, `docs/MAINT22B-20261204.md`, `docs/MAINT22C-20261205.md`,
      `docs/MAINT22D-20261205.md`, `docs/MAINT22E-20261205.md`; CI did not accept task 22e's), and maintenance task
      22f for its own, the one the build is cut from: its package is the workflow's `package_sha256` input
      (`docs/MAINT22F-20261205.md`).
- [x] Done for `1.1.0-rc.3` by release cut run 47540290037 (2026-12-05T16:08:55Z, on Jim's "start it" of 2026-12-05):
      https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.1.0-rc.3, "Legend of the
      Green Dragon - Resurrection 1.1.0-rc.3", a pre-release, not a draft and not Latest (published
      2026-12-05T16:09:10Z), and `/releases/latest` still returns `v1.0.0`. The workflow's build,
      `legend-of-the-green-dragon-resurrection-1.1.0-rc.3.zip`, 4,506,276 bytes, is `sha256:90544c09…5f3d`, the same as
      task 22f's builds; the zip downloaded back is byte-identical, and its `.sha256` asset, 121 bytes, matches
      (recorded in maintenance task 23).
- [x] For `1.1.0`: the same, by the release cut workflow from the tag, published as the full GitHub release marked
      Latest, not a pre-release and not a draft (the workflow checks all three, and that `/releases/latest` returns
      `v1.1.0`). Maintenance task 23 built the version commit's package twice and once from a clean clone of the commit
      (its SHA-256 is the workflow's `package_sha256` input), installed it fresh and upgraded the `v1.1.0-rc.3`,
      `v1.1.0-rc.2` and `v1.0.0` installs to it. Its `INSTALL.txt` carries the public hosting status in Jim's words
      (`docs/MAINT23-1.1.0-VERSION-20261205.md`). Maintenance task 23b did the same for its own commit, the one
      `1.1.0` is cut from: its package is the workflow's `package_sha256` input, and its `INSTALL.txt` carries the
      status in the same words with no Markdown (`docs/MAINT23B-20261205.md`).
- [x] Done for `1.1.0` by release cut run 47575140154 (2026-12-05T22:08:15Z, on Jim's "start it" of 2026-12-05):
      https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.1.0, "Legend of the Green
      Dragon - Resurrection 1.1.0", a full release, not a pre-release and not a draft (published 2026-12-05T22:08:29Z),
      and `/releases/latest` returns `v1.1.0`. Its body is `docs/RELEASE-NOTES-1.1.0.md` at the tag, 39,919 bytes. The
      workflow's build, `legend-of-the-green-dragon-resurrection-1.1.0.zip`, 4,516,277 bytes, is
      `sha256:251e0bd8…7094`, the same as task 23b's builds; the zip downloaded back is byte-identical to a build from
      a clean checkout of `91b7b3d`, and its `.sha256` asset, 116 bytes, matches. `v1.0.0` stays a full release, no
      longer Latest, and the test builds stay pre-releases (recorded in maintenance task 24).
## 5. After the tag

- [x] The next commit's Modern core shows the release upgrade check installing `v1.0.0-rc.1` and upgrading it, instead
      of "no release yet". For `1.0.0-rc.1`: Modern core 43461940045 on `95ae3f3`, both legs ("v1.0.0-rc.1 installed,
      upgraded to 95ae3f3, and the same schema and data as a fresh install (41 tables)").
- [x] `main` kept `1.0.0-rc.1` (`docs/VERSIONING.md`, "`main`'s version after a tag") until the next cut's version
      commit set `1.0.0-rc.2` (task 21). It never goes back to `1.0.0-dev`. After `v1.0.0-rc.2`, `main` keeps
      `1.0.0-rc.2` until the next cut's version commit set `1.0.0-rc.3` (task 23). After `v1.0.0-rc.3`, `main` keeps
      `1.0.0-rc.3` until the next cut's version commit set `1.0.0-rc.4` (task 25). After `v1.0.0-rc.4`, `main` keeps
      `1.0.0-rc.4` until the next cut's version commit set `1.0.0-rc.5` (task 29). After `v1.0.0-rc.5`, `main` keeps
      `1.0.0-rc.5` until the next cut's version commit set `1.0.0` (task 33).
- [x] For `1.0.0-rc.2`: the next commit's Modern core installs `v1.0.0-rc.2` and upgrades it. Modern core
      43971175438 on Phase 6 task 22's commit, `088b43c`, both legs ("v1.0.0-rc.2 installed, upgraded to 088b43c, and
      the same schema and data as a fresh install (41 tables)"; recorded in task 23).
- [x] For `1.0.0-rc.3`: the next commit's Modern core installs `v1.0.0-rc.3` and upgrades it. Modern core
      44126961634 on Phase 6 task 24's commit, `91559fa`, both legs ("v1.0.0-rc.3 installed, upgraded to 91559fa, and
      the same schema and data as a fresh install (41 tables)"; recorded in task 25).
- [x] For `1.0.0-rc.4`: the next commit's Modern core installs `v1.0.0-rc.4` and upgrades it. Modern core
      44337851502 on Phase 6 task 26's commit, `8ab8888`, both legs ("v1.0.0-rc.4 installed, upgraded to 8ab8888, and
      the same schema and data as a fresh install (41 tables)"; recorded in task 27).
- [x] For `1.0.0-rc.5`: the next commit's Modern core installs `v1.0.0-rc.5` and upgrades it. Modern core
      44723370052 on Phase 6 task 30's commit, `deee4e6`, both legs ("v1.0.0-rc.5 installed, upgraded to deee4e6, and
      the same schema and data as a fresh install (41 tables)"; recorded in task 31).
- [x] For `1.0.0`: the next commit's Modern core installs `v1.0.0` and upgrades it. Modern core 44908839563 on
      Phase 6 task 34's commit, `871415c`, both legs ("v1.0.0 installed, upgraded to 871415c, and the same schema and
      data as a fresh install (41 tables)"; recorded in maintenance task 1).
- [x] After `v1.0.0`, the first commit on `main` sets the next number with `-dev` (`1.1.0-dev`, or `1.0.1-dev` when only
      fixes are planned). For `1.0.0` that is `1.0.1-dev`, in task 34 (Jim's decision of 2026-11-20: after `1.0.0`,
      bug fixes only). Done in Phase 6 task 34 (2026-11-21).
- [x] Record the tag, the accepted runs and the package's SHA-256 in `ROADMAP.md` and the cut's evidence doc. For
      `1.0.0`: in `ROADMAP.md`, `docs/PHASE6-TASK33-1.0.0-VERSION-20261121.md` ("Acceptance and the 1.0.0 cut") and
      `docs/PHASE6-TASK34-20261121.md` (task 34).
- [x] For `1.1.0-rc.1`: the next commit's Modern core installs `v1.1.0-rc.1` and upgrades it: the release upgrade check
      takes the highest release tag that is an ancestor of the commit under test, and `v1.1.0-rc.1` sorts after
      `v1.0.0` (`scripts/release-upgrade-check.py`, `precedence()`; shown with `--plan` on the stand-in origin in
      maintenance task 9). Its steps are then already applied, so the upgrade applies none. Since maintenance task 10
      (Jim's decision of 2026-12-01), while the newest tag is a test build the check also installs the latest full
      release, `v1.0.0`, and upgrades it, so every leg's `checks` job prints two lines, in this order: "Release upgrade
      check: v1.1.0-rc.1 installed, upgraded to <commit>, and the same schema and data as a fresh install (41 tables)"
      and "Release upgrade check: v1.0.0 installed, upgraded to <commit>, …" (steps 0004 to 0007), then the `--release-ref
      HEAD` line. Maintenance task 10's commit is that next commit. Done: Modern core 46797129588 on `f79d853`, all three
      legs, "v1.1.0-rc.1 installed, upgraded to f79d853, and the same schema and data as a fresh install (41 tables)",
      then "v1.0.0 installed, upgraded to f79d853, …" (recorded in maintenance task 11).
- [x] After `v1.1.0-rc.1`, `main`'s version: `main` keeps `1.1.0-rc.1` until the next version commit (`1.1.0-rc.2` or
      `1.1.0`) and never goes back to `1.1.0-dev`, as `docs/VERSIONING.md`, "`main`'s version after a tag", says. Jim's
      brief for maintenance task 9 said the first commit after the cut sets `main`'s version; his brief for maintenance
      task 10 says that was wrong. Maintenance task 10, the first commit after the cut, keeps `1.1.0-rc.1`.
- [x] Record the tag, the accepted runs and the package's SHA-256 in `ROADMAP.md` and `docs/MAINT9-20261201.md`. Done in
      maintenance task 10: `ROADMAP.md`, `docs/MAINT9-20261201.md` ("Acceptance and the 1.1.0-rc.1 cut") and
      `docs/MAINT10-20261202.md`.
- [x] For `1.1.0-rc.2`: the next commit's Modern core installs `v1.1.0-rc.2` and upgrades it, then the latest full
      release, `v1.0.0`, as for `1.1.0-rc.1`. Maintenance task 19's commit is that next commit; its upgrade from
      `v1.1.0-rc.2` runs step 0010. `main` keeps `1.1.0-rc.2` until that commit sets `1.1.0-rc.3`, and never goes back.
      Done: Modern core 47350464119 on `5386b90`, all three legs: `v1.1.0-rc.2`, `v1.0.0` and `HEAD` installed, each
      "upgraded to 5386b90, and the same schema and data as a fresh install (41 tables)" (recorded in maintenance task
      20, `docs/MAINT19-20261204.md`, "Acceptance"; ticked in maintenance task 22).
- [x] For `1.1.0-rc.3`: the next commit's Modern core installs `v1.1.0-rc.3` and upgrades it, then the latest full
      release, `v1.0.0`, as for `1.1.0-rc.2`. That commit also gives `CHANGELOG.md`'s `1.1.0-rc.3` entry the tag's
      date in place of "not yet cut": `test_project_documents.py` checks every release tag's entry and date, so it
      fails on the first commit after the tag until the entry has it. Maintenance task 23's commit is that next
      commit: it gives the entry its date, 2026-12-05, and its Modern core run is the check. `main` kept `1.1.0-rc.3`
      until that commit set `1.1.0`, and never went back. Done: Modern core 47562262049 on `075fb1b`, all three legs:
      `v1.1.0-rc.3`, `v1.0.0` and `HEAD` installed, each "upgraded to 075fb1b, and the same schema and data as a fresh
      install (41 tables)" (recorded in maintenance task 23b).
- [ ] For `1.1.0`: the next commit's Modern core installs `v1.1.0` and upgrades it. `v1.1.0` is a full release, so the
      newest tag is the latest full release and the check prints one release line, then the `--release-ref HEAD` line
      (`scripts/release-upgrade-check.py`, `choose_releases()`). Maintenance task 24's commit is that next commit: on
      every leg its `checks` job prints "Release upgrade check: v1.1.0 installed, upgraded to <commit>, and the same
      schema and data as a fresh install (41 tables)", then "Release upgrade check: HEAD installed, upgraded to
      <commit>, …" (both shown locally in maintenance task 24, `docs/MAINT24-20261205.md`). Its Modern core run is the
      check, recorded in the task after it.
- [x] For `1.1.0`: that commit also gives `CHANGELOG.md`'s `1.1.0` entry the tag's date in place of "not yet cut", as
      above: 2026-12-05, the tag's date in UTC. Done in maintenance task 24.
- [x] After `v1.1.0`, the first commit on `main` sets the next number with `-dev` (`docs/VERSIONING.md`, "After the
      release's tag"), in a task Jim names. For `1.1.0` that is `1.1.1-dev`, in maintenance task 24 (Jim's brief of
      2026-12-05: bug fixes and named tasks only, as after `1.0.0`); `project.json`'s phase stays `released` and its
      public hosting flag stays true. Done in maintenance task 24 (2026-12-05).
- [x] For `1.1.0`: record the tag, the accepted runs and the package's SHA-256 in `ROADMAP.md` and
      `docs/MAINT23B-20261205.md`, the evidence doc of the commit it is cut from, in the task after the cut. Done in
      maintenance task 24: `ROADMAP.md`, `docs/MAINT23B-20261205.md` ("Acceptance"),
      `docs/MAINT23-1.1.0-VERSION-20261205.md` ("Acceptance and the 1.1.0 cut", the cut recorded in its version
      commit's record, as `1.0.0`'s was) and `docs/MAINT24-20261205.md`.
