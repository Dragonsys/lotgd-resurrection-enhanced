# Versioning

Current version: `2.0.0-dev`

Legend of the Green Dragon: Enhanced has its own version numbers, `MAJOR.MINOR.PATCH`, as Resurrection had. They do not continue Legend of the Green Dragon 1.1.2's. The game it is built from stays "1.1.2 Dragonprime Edition", which the About
page still shows and whose authors the footer's copyright line credits.

## The number

`src/Version.php` sets the version, once. `project.json` and the line above must say the same; `tests/tooling/test_version.py` and `scripts/validate-project.py` fail if they disagree or if the version is not a valid semantic version in one of the forms below. Change it only in a version commit (below).

The footer shows "Version: LoGD: Enhanced 2.0.0-dev", with the version linking the source (`sourceurl`), and the credit to Resurrection. Maintenance tasks 28 to 30 replaced Resurrection's "Version: Resurrection 1.1.1-dev, based on LoGD 1.1.2 Dragonprime Edition" and its separate "View PHP Source" link with these. The home page shows the same text after "Game server running version:". The version is only shown, and it names where the pages link the documents (below). Whether a database needs an upgrade is decided by the upgrade steps it has applied, never by this string (`docs/MODERN-INSTALLATION.md`, "Upgrading").

## What each part means

- **MAJOR**: a change that breaks operators or module authors: a removed or changed setting, command or configuration value an operator relies on; a changed module API, hook or table that a module written for the previous version would break on.
- **MINOR**: a feature or improvement that upgrades cleanly from the previous version, with the upgrade command and no other operator action.
- **PATCH**: fixes only. No new feature and no changed behavior beyond the fix.

Gameplay, balance, text and the interface change only when a task decides it, one recorded change at a time: each change from 1.1.2 is in `docs/CHANGES-FROM-1.1.2.md` with the old behavior, the new behavior and why (Resurrection's direction since 2026-10-30, which this version keeps). A gameplay change takes its number by the rules above, like any other change; the number never decides one.

## Development, test builds and releases

- **`X.Y.Z-dev`** is the version while `dev` works toward the next release. `-dev` sorts before every test build and
  the release of the same number, so a development build never looks newer than them. `-dev` versions are never tagged.
- **`X.Y.Z-rc.N`** is a test build: a candidate to try on a test server, published as a GitHub pre-release, never
  marked Latest.
- **`X.Y.Z`** is a release, published as a full GitHub release with its package and marked Latest.

The version changes only in a version commit. That is either a release's, on my decision, or the first change
on `dev` after a release, which sets the next `-dev` version. A release or test build gets a tag `vX.Y.Z` or
`vX.Y.Z-rc.N` on `main`. The release cut workflow makes it after `dev` is merged into `main`: the tag first, then the
GitHub release with the package from `scripts/build-release-package.py` and its `.sha256` (maintenance task 32 made
`1.5.0` the same way by hand).

Before the release is cut, its change on `dev` takes the latest compatible module list from Dragonsys/lotgd-modules with
`scripts/update-compatible-modules.py <commit>` (maintenance task 53), so the release ships the modules tested by then.
Between releases the list on `dev` does not follow lotgd-modules. Releases are made on GitHub only, and the checks in
`.github/workflows` run there (maintenance task 46). Since maintenance task 69 (issue #16) the release cut workflow
makes this version's releases, titled "LoGD: Enhanced X.Y.Z". The steps are in
[RELEASE-CHECKLIST.md](RELEASE-CHECKLIST.md).

Resurrection numbered its own releases `1.0.0` (2026-11-21) to `1.1.0` (2026-12-05), after five test builds of `1.0.0`
and three of `1.1.0`; `main` was `1.1.1-dev` after them, where this version starts ([CHANGELOG.md](CHANGELOG.md)).

### `project.json`'s phase

`project.json`'s `phase` says what the version is: `release-candidate` for a test build (`-rc.N`), `released` for a
release (`MAJOR.MINOR.PATCH`). A `-dev` version, development after a release, keeps `released`.
`scripts/validate-project.py` defines these two and refuses any other value, or one that does not fit the version.

### Where the pages link the documents

The pages that send an operator to a document (the host guide's install, upgrade, backup and mail sections) link it in
this repository, because the documents are not on the server. A release or test build links its own tag
(`blob/v1.9.0/…`), so the guide matches the running code. A `-dev` version links `main` (`blob/main/…`), because a
`-dev` version is never tagged (`Version::docRef()`).

### Ordering

By SemVer precedence `1.0.0-dev` < `1.0.0-rc.1` < … < `1.0.0-rc.5` < `1.0.0` < `1.1.0-dev` < `1.1.0-rc.1` < `1.1.0-rc.2` < `1.1.0-rc.3` < `1.1.0` < `1.1.1-dev` < `1.5.0-dev` < `1.5.0` < `1.5.1-dev` < `1.6.0-dev` < `1.6.0` < `1.6.1-dev` < `1.6.1` < `1.6.2-dev` < `1.7.0-dev` < `1.7.0` < `1.8.0-dev` < `1.8.0` < `1.9.0-dev` < `1.9.0` < `1.10.0-dev` < `2.0.0-dev`, so a development build after a release never looks older than the release. The project compares versions in two places. The release upgrade check chooses its release tag with `precedence()` in `scripts/release-upgrade-check.py`, where a release sorts after its own test builds and `-dev` is never a tag. Since maintenance task 7, the update check compares the newest release it has seen with the running version with `Version::compare()` (`src/Version.php`): MAJOR, MINOR and PATCH as numbers (`1.10.0` is newer than `1.9.0`), then, with the same three, a `-dev` version before its test builds, the test builds in their order, and the release last, as above. The upgrade itself still decides by applied steps, never by comparing versions.

## This modified version's numbers and branches

Legend of the Green Dragon: Enhanced, this repository's modified version, numbers its own releases from `1.5.0`, by my
decision of 2026-12-08 (maintenance task 31). `1.1.1-dev` moved to `1.5.0-dev`, which SemVer allows, since a version may
skip numbers as long as it only moves forward. Its numbers follow Semantic Versioning 2.0.0 and the meanings above.

Work happens on `dev`. Each change is a branch from `dev` (`feature/`, `fix/`, `docs/` or `chore/`) and reaches `dev`
through a pull request. `main` gets only releases. When `dev` is ready, a pull request merges it into `main` and the
release is tagged. Then `dev` is deleted and made again from `main`, and its first change sets the next `-dev` version.

At each merge into `dev`, the change is weighed against the version `dev` carries. Something that breaks operators or
module authors needs the next MAJOR, a feature or changed behavior the next MINOR, and a fix only the next PATCH. If
`dev`'s `-dev` version is too small for what it now holds (for example a breaking change while it is `1.5.0-dev`), a
change sets the larger one (`2.0.0-dev`). At the release, the number is the `-dev` version without `-dev`, or a smaller
one if only smaller changes came in.

- **Since `1.5.0`.** `1.5.0` was released on 2026-12-08 (tag `v1.5.0`). `dev` was `1.5.1-dev`, then `1.6.0-dev` from
  maintenance task 34, its first changed behavior (the update check asks this version's own releases).
- **`1.6.0`.** Released on 2026-12-12 (tag `v1.6.0`), a MINOR release: the features and changed behavior of
  maintenance tasks 34 to 69, which upgrade from `1.5.0` with four upgrade steps. Its version commit is maintenance
  task 70, and it is the first release cut by the release cut workflow (`RELEASE-CHECKLIST.md`).
- **Since `1.6.0`.** `dev` was made again from `main` at `420b3ca`, the `1.6.0` merge, and is `1.6.1-dev` from
  maintenance task 71. The next number is a PATCH until the first feature or changed behavior moves it to `1.7.0-dev`.
- **`1.6.1`.** Released on 2026-12-14 (tag `v1.6.1`), a PATCH release: the fixes of maintenance tasks 72 to 80, with
  no upgrade step. No feature or changed behavior came in, so `dev` never left `1.6.1-dev`. Its version commit is
  maintenance task 81.
- **Since `1.6.1`.** `dev` was made again from `main` at `59676eb`, the `1.6.1` merge, and is `1.6.2-dev` from
  maintenance task 82. Maintenance task 84 (issue #123, 2026-12-14) set `1.7.0-dev`: the next release is `1.7.0`, my
  milestone for it, and there is no `1.6.2`.
- **`1.7.0`.** Released on 2026-12-16 (tag `v1.7.0`) as a MINOR release, with its version set on 2026-12-15
  (maintenance task 101, issue #145). It holds the features and changed behavior of maintenance tasks 84 to 102, which
  upgrade from `1.6.1` with two upgrade steps (`0015-forest-event-streak` and `0016-dragon-chronicle`). `dev` was
  `1.7.0-dev` from task 84, and task 85 was the first change that was more than a fix.
- **Since `1.7.0`.** `dev` was made again from `main` at `0712bd9`, the `1.7.0` merge, and is `1.8.0-dev` from
  maintenance task 103 (issue #151, 2026-12-16): the next release is `1.8.0`, the milestone for it, and there is no
  `1.7.1`.
- **`1.8.0`.** Released on 2026-12-21 (tag `v1.8.0`) as a MINOR release, with its version set on 2026-12-21
  (maintenance task 135, issue #213). It holds the features and changed behavior of maintenance tasks 103 to 134, which
  upgrade from `1.7.0` with five upgrade steps (`0017-forest-search-odds`, `0018-daily-contracts-module`,
  `0019-season-summaries`, `0020-villages-module` and `0022-race-villages`; `0021` is not used) and the new versions of
  three bundled modules. `dev` was `1.8.0-dev` from task 103.
- **Since `1.8.0`.** `dev` was made again from `main` at `7a7ee35`, the `1.8.0` merge, and is `1.9.0-dev` from
  maintenance task 136 (issue #219, 2026-12-21): the next release is `1.9.0`, the milestone for it, and there is no
  `1.8.1`.
- **`1.9.0`.** Released on 2026-12-26 (tag `v1.9.0`) as a MINOR release, with its version set on 2026-12-26
  (maintenance task 157, issue #252). It holds the features and changed behavior of maintenance tasks 137 to 156,
  which upgrade from `1.8.0` with five upgrade steps (`0023-game-list`, `0024-maintenance-switch`, `0025-ironman-mode`,
  `0026-pvp-target-list` and `0027-realm-rule-switches`) and the new versions of six bundled modules. `dev` was
  `1.9.0-dev` from task 136.
- **Since `1.9.0`.** `dev` was made again from `main` at `da50431`, the `1.9.0` merge, and was `1.10.0-dev` from
  maintenance task 158 (issue #255, 2026-12-26). Maintenance task 159 (issue #257, the same day) set `2.0.0-dev`: I
  decided the next release is `2.0.0`, a MAJOR one, so there is no `1.10.0` and no `1.9.1`.
- **The update check.** Daily maintenance compares this version with this version's own releases on GitHub,
  Dragonsys/lotgd-resurrection-enhanced (`lib/update_check.php`, `src/Update/ReleaseSource.php`; maintenance task 34).
  Before task 34 it asked Resurrection's releases, upstream's numbers, so it reported no update while this version was
  ahead of them. It never downloads or installs anything.

## Upgrades

- Every release upgrades cleanly from the one before it: `php scripts/upgrade.php` brings a database installed by the previous release to the new release's state, the same schema and seed data as a fresh install of the new release.
- Upgrades go one release at a time. Supported is an upgrade from the release directly before; skipping releases is not tested and not supported. An operator further behind upgrades through each release in turn.
- A database newer than the code (a downgrade) is refused, by the game and by the upgrade command. The way back is the backup taken before the upgrade.
- No 1.1.2 database is ever upgraded or migrated. Every install starts fresh.

The upgrade steps, how they are written and how the upgrade path is tested are in `upgrades/README.md`. The release upgrade check (`scripts/release-upgrade-check.py`, run before each merge) installs the latest release tag (`v1.9.0`, a full release, until the next release is tagged) and upgrades it to the commit under test. While that tag is a test build, it also installs the latest full release and upgrades it, so the path every host of that release will take is tested. With no release tag it would report that there is no release yet.

## The historical tag

`historical-source-1.1.2` is an annotated preservation marker for the exact imported 1.1.2 source. It is not a release and not a version of this game: it must not move, must not receive a GitHub Release, and does not match the release tag pattern above, so the release upgrade check never picks it.
