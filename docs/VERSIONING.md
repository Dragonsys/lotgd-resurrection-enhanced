# Resurrection versioning

Current version: `1.6.0-dev`

Resurrection has its own version numbers, `MAJOR.MINOR.PATCH`. They do not continue Legend of the Green Dragon 1.1.2's: the game it is built from stays "1.1.2 Dragonprime Edition", which the about page and the footer still credit.

## The number

`src/Version.php` sets the version, once. `project.json` and the line above must say the same; `tests/tooling/test_version.py` and `scripts/validate-project.py` fail if they disagree or if the version is not a valid semantic version in one of the forms below. Change it only when a task or release decision says to.

The footer shows "Version: Resurrection Enhanced 1.6.0-dev" (the version linking the source) and the credit to Resurrection (`sourceurl`; maintenance task 29: before it, from task 28, "Version: Resurrection Enhanced 1.1.1-dev, based on LoGD 1.1.2" with only the name linked, and before that "Version: Resurrection 1.1.1-dev, based on LoGD 1.1.2 Dragonprime Edition" and a separate "View PHP Source" link), and the home page shows the same text after "Game server running version:". The version is only shown, and it names where the pages link the documents (below). Whether a database needs an upgrade is decided by the upgrade steps it has applied, never by this string (`docs/MODERN-INSTALLATION.md`, "Upgrading").

## What each part means

- **MAJOR**: a change that breaks operators or module authors: a removed or changed setting, command or configuration value an operator relies on; a changed module API, hook or table that a module written for the previous version would break on.
- **MINOR**: a feature or improvement that upgrades cleanly from the previous version, with the upgrade command and no other operator action.
- **PATCH**: fixes only. No new feature and no changed behavior beyond the fix.

Gameplay, balance, text and the interface change only when a task decides it, one recorded change at a time: each change from 1.1.2 is in `docs/CHANGES-FROM-1.1.2.md` with the old behavior, the new behavior and why (the direction since 2026-10-30, `docs/PHASE5-TASK1-DIRECTION-20261030.md`). A gameplay change takes its number by the rules above, like any other change; the number never decides one.

## Development, test builds and releases

- **`1.0.0-dev`** is the version while development leads toward the first release. `-dev` sorts before every `-rc` of the same number, so a development build never looks newer than a test build of its own release. It stays `1.0.0-dev` until the first test build.
- **`1.0.0-rc.N`** is a test build of 1.0.0 (`rc.1`, `rc.2`, ...). Each one is a candidate for the release.
- **`1.0.0`** is the first release. After it, development moves to the next number with `-dev` (for example `1.1.0-dev`).

### `main`'s version after a tag

- **After a test build's tag** (`v1.0.0-rc.N`), `main` keeps `1.0.0-rc.N`. It never goes back to `1.0.0-dev`, which sorts before every rc and would make a newer build look older than the tagged one. Only the tagged commit is the test build: a build from a later commit says `1.0.0-rc.N` too, and the footer is not proof of which commit runs. The next cut's version commit sets `1.0.0-rc.(N+1)`, or `1.0.0` for the release.
- **After the release's tag** (`v1.0.0`), the first commit on `main` sets the next number with `-dev` (`1.1.0-dev`, or `1.0.1-dev` when only fixes are planned), as above.
- The version changes only in a version commit: a cut's, on an explicit release decision, or the one right after a release's tag (`docs/RC-CUT-CHECKLIST.md`).

A test build or release gets a tag `vMAJOR.MINOR.PATCH` or `vMAJOR.MINOR.PATCH-rc.N` (for example `v1.0.0-rc.1`), only on an explicit release decision. The version commit for `1.0.0-rc.1` was made on 2026-11-13 (Jim's go), and its tag, `v1.0.0-rc.1`, is on it. The version commit for `1.0.0-rc.2` was made on 2026-11-16 (Jim's go), and its tag, `v1.0.0-rc.2`, is on it. The version commit for `1.0.0-rc.3` was made on 2026-11-16 (Jim's go), and its tag, `v1.0.0-rc.3`, is on it. The version commit for `1.0.0-rc.4` was made on 2026-11-17 (Jim's go), and its tag, `v1.0.0-rc.4`, is on it. The version commit for `1.0.0-rc.5` was made on 2026-11-19 (Jim's go of 2026-11-18), and its tag, `v1.0.0-rc.5`, is on it. The version commit for `1.0.0` was made on 2026-11-21 (Jim's decisions of 2026-11-20), and its tag, `v1.0.0`, is on it: Jim cut it the same day with the release cut workflow, a full GitHub release marked Latest. The first commit after it set `1.0.1-dev` (Phase 6 task 34). On 2026-11-30 Jim reopened the project for `1.1.0` (maintenance task 4): there is no `1.0.1`, the fixes made since `1.0.0` ship in `1.1.0`, and `main` was `1.1.0-dev` until the version commit of `1.1.0`'s first test build. The version commit for `1.1.0-rc.1` was made on 2026-12-01 (Jim's decision of 2026-12-01: the test build before the admin area overhaul, maintenance task 9); its tag, `v1.1.0-rc.1`, is on it: Jim cut it on 2026-12-01 with the release cut workflow, a pre-release. The version commit for `1.1.0-rc.2` was made on 2026-12-04 (maintenance task 18, on Jim's merged plan of 2026-12-03: the test build after the admin area overhaul); its tag, `v1.1.0-rc.2`, is on it: Jim cut it on 2026-12-04 with the release cut workflow, a pre-release. The version commit for `1.1.0-rc.3` was made on 2026-12-04 (maintenance task 19, on Jim's decision of 2026-12-04: the sender name in mail before `1.1.0`, then a third test build); its tag, `v1.1.0-rc.3`, does not go on it: on Jim's decision of 2026-12-04 the third test build is cut once, at maintenance task 22f's commit (first planned at maintenance task 22's, then at maintenance task 22b's, 22c's, 22d's and 22e's; Jim's decisions of 2026-12-05, the last after CI did not accept 22e's), once CI accepts that commit, on Jim's "start it". CI accepted it (`29161f1`), and Jim cut it there on 2026-12-05 with the release cut workflow, a pre-release. The version commit for `1.1.0` was made on 2026-12-05 (maintenance task 23, on Jim's decisions of 2026-12-04 and 2026-12-05: the release after the third test build, with the lift of the public hosting restriction); its tag, `v1.1.0`, went on maintenance task 23b's commit, not on it (Jim, 2026-12-05: the tag message and the package's `INSTALL.txt` state the public hosting status with no Markdown first). CI accepted that commit (`91b7b3d`), and Jim cut `1.1.0` there on 2026-12-05 with the release cut workflow, a full GitHub release marked Latest. The first commit after it set `1.1.1-dev` (maintenance task 24), and `main` stays `1.1.1-dev` until the next version commit, with bug fixes and only the tasks Jim names. `-dev` versions are never tagged.

The release cut workflow (`.github/workflows/release-cut.yml`), which Jim runs from the Actions tab, publishes each test build (`-rc.N`) as a GitHub pre-release, never marked Latest, and a release (`MAJOR.MINOR.PATCH`, `1.0.0` the first) as a full GitHub release marked Latest (Jim's decision of 2026-11-20; the workflow does both since the `1.0.0` version commit). It refuses any other version before it writes anything. The first commit after the `v1.0.0` tag set `1.0.1-dev`: after `1.0.0` the project took bug fixes only (Jim's decision of 2026-11-13). Jim's decision of 2026-11-30 reopened it for `1.1.0`, which adds only the tasks he names, and maintenance task 4 set `1.1.0-dev`. The first commit after the `v1.1.0` tag set `1.1.1-dev` (maintenance task 24): bug fixes and only the tasks Jim names, as after `1.0.0`.

### `project.json`'s phase

`project.json`'s `phase` says what the version is: `release-candidate` for a test build (`-rc.N`), `released` for a release (`MAJOR.MINOR.PATCH`). A `-dev` version, development after a release, keeps either. `scripts/validate-project.py` defines these two and refuses any other value, or one that does not fit the version (Phase 6 task 33, when the first release made `released` needed). `1.1.0-dev` kept `released` (maintenance task 4), as `1.0.1-dev` did (Phase 6 task 34): the project is released, and `1.1.0` adds only the tasks Jim names. `1.1.0-rc.1`, a test build, has `release-candidate` (maintenance task 9), and so do `1.1.0-rc.2` (maintenance task 18) and `1.1.0-rc.3` (maintenance task 19). `1.1.0`, a release, has `released` (maintenance task 23), and `1.1.1-dev` keeps it (maintenance task 24).

### Where the pages link the documents

The pages that send an operator to a document (the host guide's install, upgrade, backup and mail sections) link it in the public repository, because the documents are not on the server. A release or test build links its own tag (`blob/v1.0.0/…`), so the guide matches the running code. A `-dev` version links `main` (`blob/main/…`), because a `-dev` version is never tagged (`Version::docRef()`, Phase 6 task 34).

### Ordering

By SemVer precedence `1.0.0-dev` < `1.0.0-rc.1` < … < `1.0.0-rc.5` < `1.0.0` < `1.1.0-dev` < `1.1.0-rc.1` < `1.1.0-rc.2` < `1.1.0-rc.3` < `1.1.0` < `1.1.1-dev` < `1.5.0-dev` < `1.5.0` < `1.5.1-dev` < `1.6.0-dev`, so a development build after a release never looks older than the release. The project compares versions in two places. The release upgrade check chooses its release tag with `precedence()` in `scripts/release-upgrade-check.py`, where a release sorts after its own test builds and `-dev` is never a tag. Since maintenance task 7, the update check compares the newest release it has seen with the running version with `Version::compare()` (`src/Version.php`): MAJOR, MINOR and PATCH as numbers (`1.10.0` is newer than `1.9.0`), then, with the same three, a `-dev` version before its test builds, the test builds in their order, and the release last, as above. The upgrade itself still decides by applied steps, never by comparing versions.

## This modified version's numbers and branches

Resurrection Enhanced, this repository's modified version, numbers its own releases from `1.5.0` (its owner's
decision of 2026-12-08, maintenance task 31): `1.1.1-dev` moved to `1.5.0-dev`, which SemVer allows, since a version may
skip numbers as long as it only moves forward. Its numbers follow Semantic Versioning 2.0.0 and the meanings above.

- **Branches.** Work happens on `dev`. Each change is a branch from `dev` (`feature/`, `fix/`, `docs/` or `chore/`) and
  reaches `dev` through a pull request. `main` gets only releases: when `dev` is ready, it is merged into `main` by a
  pull request, the release is tagged, and `dev` is deleted and made again from `main`, its first change setting the
  next `-dev` version.
- **Keeping the number right.** At each merge into `dev`, the change is weighed against the version `dev` carries:
  something that breaks operators or module authors needs the next MAJOR, a feature or changed behavior the next
  MINOR, a fix only the next PATCH. If `dev`'s `-dev` version is too small for what it now holds (for example a
  breaking change while it is `1.5.0-dev`), a change sets the larger one (`2.0.0-dev`). At the release, the number is
  the `-dev` version without `-dev`, or a smaller one if only smaller changes came in.
- **Since `1.5.0`.** `1.5.0` was released on 2026-12-08 (tag `v1.5.0`); `dev` was `1.5.1-dev`, then
  `1.6.0-dev` from maintenance task 34, its first changed behavior (the update check asks this version's own releases).
- **The update check.** Daily maintenance compares this version with this version's own releases on GitHub,
  Dragonsys/lotgd-resurrection-enhanced (`lib/update_check.php`, `src/Update/ReleaseSource.php`; maintenance task 34).
  Before task 34 it asked Resurrection's releases, upstream's numbers, so it reported no update while this version was
  ahead of them. It never downloads or installs anything.

## Upgrades

- Every release upgrades cleanly from the one before it: `php scripts/upgrade.php` brings a database installed by the previous release to the new release's state, the same schema and seed data as a fresh install of the new release.
- Upgrades go one release at a time. Supported is an upgrade from the release directly before; skipping releases is not tested and not supported. An operator further behind upgrades through each release in turn.
- A database newer than the code (a downgrade) is refused, by the game and by the upgrade command. The way back is the backup taken before the upgrade.
- No 1.1.2 database is ever upgraded or migrated. Every Resurrection install starts fresh.

The upgrade steps, how they are written and how the upgrade path is tested are in `upgrades/README.md` and `docs/PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md`. The release upgrade check (`scripts/release-upgrade-check.py`, in Modern core) installs the latest release tag (today `v1.1.0`, a full release) and upgrades it to the commit under test. While that tag is a test build, it also installs the latest full release and upgrades it, so the path every host of that release will take is tested on every change (maintenance task 10, Jim's decision of 2026-12-01); from `1.1.0-rc.1` to `1.1.0-rc.3` that was `v1.0.0`. With no release tag it would report that there is no release yet.

## The historical tag

`historical-source-1.1.2` is an annotated preservation marker for the exact imported 1.1.2 source. It is not a release and not a Resurrection version: it must not move, must not receive a GitHub Release, and does not match the release tag pattern above, so the release upgrade check never picks it.
