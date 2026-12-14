# Roadmap

The plan for Resurrection Enhanced, Dragonsys/lotgd-resurrection-enhanced, a modified version of Legend of the Green
Dragon - Resurrection.

Each task's record in `docs/` holds its evidence. This file holds the plan. When they disagree, the record wins and
this file gets corrected.

## Summary

Resurrection took Legend of the Green Dragon 1.1.2 DragonPrime Edition, a browser role-playing game in PHP from the
mid-2000s, and made it run on today's PHP and databases, for other people to host, with one new interface and original
art. Its last release, `1.1.0` (2026-12-05), is where this version starts. Every change from 1.1.2 is recorded in
`docs/CHANGES-FROM-1.1.2.md`.

Where it stands (2026-12-14): **`1.6.1` is released,** the third release of Resurrection Enhanced, a PATCH
release tagged `v1.6.1` on `main` (https://github.com/Dragonsys/lotgd-resurrection-enhanced/releases/tag/v1.6.1),
after `1.6.0` (2026-12-12) and `1.5.0` (2026-12-08).
`dev` works toward the next release: each change is a pull request into it, tested on the owner's test game before it is merged; `main` gets only releases
(`docs/VERSIONING.md`). The public hosting status, which this version keeps from Resurrection's `1.1.0`: **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the public. **No independent security review** has been done. The
project's gates are in `docs/SECURITY-STATUS.md`, and the host checklist in `docs/HOST-GUIDE.md`, section 14.

## Before this version

Resurrection's plan and its record, phase by phase up to `1.1.0`, are in Resurrection's repository
(https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/blob/v1.1.0/ROADMAP.md). In short:

| Phase | What it built |
|---|---|
| Foundation | The exact 1.1.2 source preserved, with its provenance, the historical tag and the manifests. |
| Phases 1 and 2 | A modern base: PHP 8.4 and 8.5 with MariaDB and MySQL through PDO, static analysis, a strict fresh install, modern passwords, sessions and CSRF. |
| Phase 3 | Every game and application trust boundary closed: combat, the economy, mail, clans, the admin editors and the modules; every route inventoried; every `eval()` replaced; all 24 bundled modules certified. |
| Phase 4 | Release foundation: a fresh install ready to play, its own version number with upgrade steps, and one-command local play. |
| Phase 5 | One dark fantasy interface in place of 1.1.2's 18 skins, with a phone layout and original SVG art. |
| Phase 6 | Release readiness: security headers and a Content Security Policy, web install and maintenance, the host guide, account mail, sign-in throttling; then `1.0.0` (2026-11-21). |
| `1.1.0` | Limits on sign-ups, comments and player mail, SMTP mail, the update notice for staff, the rebuilt staff area, and every action that cannot be undone asking first on a page from the server (2026-12-05). |

## Done

- [x] Maintenance task 25: two core fixes found while converting other modules for Resurrection (2026-12-07,
  `docs/MAINT25-20261207.md`). The Dragon Point page cleared the record of loaded modules to an empty array, so a
  module hooked on `dkpointlabels` or `pdkpointrecalc` that declares a requirement stopped the page ("Undefined array
  key 0" in `module_status()`); it now clears both halves, as `lib/modules.php` starts it. Preferences refused every
  posted module preference ("Unsupported user preference descriptor."), so a module's `user_` and `check_`
  preferences showed and could not be saved; each is now checked against the type the page showed and saved
  (`lib/prefs_module.php`), and the page reads the player's stored values with the values bound.
- [x] The test certificate helper (task 25's found item 4, the same day): `tests/support/smtp_certificates.php` names
  `default_bits` in its OpenSSL configuration, so PHP builds that check it for an EC key (8.5.4 with OpenSSL 3.5.5)
  make the SMTP and update check tests' certificates (`docs/MAINT25-20261207.md`, "Found item 4 fixed").
- [x] Maintenance task 26: compatible modules install (2026-12-07, `docs/MAINT26-20261207.md`). The Modules page
  installs a module from the compatible module list (`lib/compatible_modules.php`: the 211 tested converted modules of
  Dragonsys/lotgd-modules at `4dc7453`, each with its tested version and the SHA-256 of every PHP file), but only when
  its files are exactly a listed version's, checked before it is loaded (`lib/module_compatibility.php`). The list is
  made by `scripts/build-compatible-modules.py` (until maintenance task 53, below).
- [x] Maintenance task 26b: the compatible module list regenerated for Dragonsys/lotgd-modules `43d8398` (2026-12-07,
  `docs/MAINT26B-20261207.md`): each of the 211 modules adds its new version (a GitHub zip download link and a version
  bump), and its version tested at `4dc7453` stays listed.
- [x] Maintenance task 53: the compatible module list moves to Dragonsys/lotgd-modules (2026-12-09,
  `docs/MAINT53-20261209.md`): it is that repository's `compatible-modules.json`, copied to
  `lib/compatible-modules.json` at each release by `scripts/update-compatible-modules.py` and read as data.
- [x] Maintenance task 27: blue palette (2026-12-07, `docs/MAINT27-20261207.md`). The surface, border and text tokens
  are midnight blue in place of the browns, with the gold accent kept; the portraits' arch and brown halos and four
  icons are recolored to match. The scenes and the browser tab icon are unchanged.
- [x] Maintenance task 28: the footer's version line and the green L icon (2026-12-08, `docs/MAINT28-20261208.md`).
  The footer reads "Version: Resurrection Enhanced 1.1.1-dev, based on LoGD 1.1.2", the name linking the source in place
  of "View PHP Source"; the attribution line and the original credits stay. The game's icon is a green L, drawn by
  `scripts/art/build_favicon.py` itself.
- [x] Maintenance task 29: the version line linked whole (2026-12-08, `docs/MAINT29-20261208.md`). The footer reads
  "Version: Resurrection Enhanced 1.1.1-dev", the name and the version one link to the source, without "based on LoGD
  1.1.2"; the original credits and the attribution line stay.
- [x] Maintenance task 30: the credit to Resurrection in the version line (2026-12-08, `docs/MAINT30-20261208.md`).
  The footer reads "Version: Resurrection Enhanced 1.1.1-dev, based on Resurrection by Phoenix 2:33 LLC and Jim
  Lunsford", with links to Resurrection's repository and the two sites, in place of the line "A Phoenix 2:33 LLC
  Project by Jim Lunsford"; a popup shows the credit on its own line. The template check looks for the new credit.
- [x] Maintenance task 31: `1.5.0-dev` and the `dev` branch (2026-12-08, `docs/MAINT31-20261208.md`). Work moves to
  `dev`, each change a pull request into it; `main` gets only releases. The version follows SemVer 2.0.0 from
  `1.5.0-dev`, and the owner's LAN test game is updated from `dev` after each merge.
- [x] Maintenance task 32: the `1.5.0` release (2026-12-08, `docs/MAINT32-20261208.md`), the first of Resurrection
  Enhanced: its version commit on `release/1.5.0`, merged into `dev`, then `dev` into `main` and tagged `v1.5.0`.
- [x] Maintenance task 33: after the `v1.5.0` tag (2026-12-08, `docs/MAINT33-20261208.md`). The cut recorded (pull
  request #4 merged `dev` into `main` as `513a824`, tagged `v1.5.0`); `dev` made again from `main`, and set to
  `1.5.1-dev`.
- [x] Maintenance task 34: the update check asks this version's own releases (2026-12-08,
  `docs/MAINT34-20261208.md`), Dragonsys/lotgd-resurrection-enhanced on GitHub, and its notice names Resurrection
  Enhanced; `dev` to `1.6.0-dev`.
- [x] Maintenance task 35: the source code address defaults to this version's repository (2026-12-08,
  `docs/MAINT35-20261208.md`), with upgrade step `0011-own-source-url`; the pages link the documents there.
- [x] Maintenance task 36: "Down for Maintenance" while an upgrade is pending (2026-12-08, `docs/MAINT36-20261208.md`):
  players see a maintenance message, administrators a link to the upgrade page (login and token file kept).
- [x] Maintenance task 37: the root documents move into `docs/` (2026-12-08, `docs/MAINT37-20261208.md`):
  `CHANGELOG.md`, `CONTRIBUTING.md`, `PROVENANCE.md`, `ROADMAP.md` and `SECURITY.md`; only `README.md` stays in the root.
- [x] Maintenance task 38: 1.1.2's `README.txt` leaves the web root (2026-12-08, `docs/MAINT38-20261208.md`): not
  uploaded and refused by the sample server rules; kept in the repository and beside `upload/` in the package.
- [x] Maintenance task 39: the documents brought up to date for this repository (2026-12-08,
  `docs/MAINT39-20261208.md`): the README rewritten for Resurrection Enhanced with new screenshots; the original
  project's build records, its release notes up to `1.1.0` and its release checklist removed (they are in Resurrection's
  repository at `v1.1.0`); the living documents name this repository, its version and its process.
- [x] Maintenance task 70: the `1.6.0` release (2026-12-12, `docs/MAINT70-20261212.md`), the second of
  Resurrection Enhanced: its version commit, the documents reviewed against it (issue #45), the compatible module
  list from lotgd-modules, then `dev` into `main`, tagged `v1.6.0` by the release cut workflow.
- [x] Maintenance task 71: after the `v1.6.0` tag (2026-12-12, `docs/MAINT71-20261212.md`): the cut recorded (pull
  request #86 merged `dev` into `main` as `420b3ca`, tagged `v1.6.0`); `dev` made again from `main`, and set to
  `1.6.1-dev`.
- [x] Maintenance task 81: the `1.6.1` release (2026-12-14, `docs/MAINT81-20261214.md`), a PATCH release of the fixes
  of tasks 72 to 80: its version commit, the documents reviewed against it (issue #116), the compatible module list
  from lotgd-modules, then `dev` into `main`, tagged `v1.6.1` by the release cut workflow.
- [x] Maintenance task 82: after the `v1.6.1` tag (2026-12-14, `docs/MAINT82-20261214.md`): the cut recorded (pull
  request #118 merged `dev` into `main` as `59676eb`, tagged `v1.6.1`); `dev` made again from `main`, and set to
  `1.6.2-dev`.

## Next

- The next release, when the owner says `dev` is ready: a pull request merges `dev` into `main`, the release cut
  workflow tags and publishes it on GitHub with its package, and `dev` is made again from `main`
  (`docs/RELEASE-CHECKLIST.md`).
- New tasks are added here as the owner names them.

## Supported targets

- PHP 8.4 / MariaDB 11.4
- PHP 8.5 / MySQL 8.4
- PHP 8.4 / MariaDB 10.11
- PHP 8.6 / MariaDB 11.4

### Public hosting

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done. This roadmap keeps no list of its own: the project's gates,
each with its evidence, are in `docs/SECURITY-STATUS.md`, "Public hosting: the project's gates", and the host checklist
in `docs/HOST-GUIDE.md`, section 14. `project.json`'s `public_game_hosting_approved` is true, and
`commercial_use_approved` stays false (the license is noncommercial).

## Updating this file

Update this file in the same commit that closes or opens a checklist item. Do not copy evidence here; link to it.
