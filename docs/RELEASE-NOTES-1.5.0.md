# Release notes: Legend of the Green Dragon - Resurrection Enhanced 1.5.0

2026-12-08, its version commit (maintenance task 32). The tag is `v1.5.0`, on `main`'s merge of `dev`. This is the first
release of Resurrection Enhanced, this repository's modified version of Resurrection (`README.md`), and it follows
Resurrection `1.1.0`. From `1.5.0` on the numbers are its own, following Semantic Versioning 2.0.0
(`docs/VERSIONING.md`, "This modified version's numbers and branches").

Read it together with Resurrection's 1.1.0 notes
(https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/blob/v1.1.0/docs/RELEASE-NOTES-1.1.0.md).
Everything there still holds unless this page says otherwise. The public hosting status is under "Status", below.

## What changed since 1.1.0

Newest first. Every change from 1.1.2, with the old behavior, the new behavior and why, is in
[CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md#maintenance-after-100); each task's own record holds its evidence.

### Its own version numbers and the `dev` branch (maintenance task 31)

- **The version moves to this modified version's own numbers,** `1.5.0` for this release, by SemVer 2.0.0.
- **Work happens on `dev`,** a pull request for every change; `main` gets only releases.
- More: [the task's record](MAINT31-20261208.md).

### The footer's version line and the credit to Resurrection (maintenance tasks 28 to 30)

- **The version line reads "Version: Resurrection Enhanced 1.5.0, based on Resurrection by Phoenix 2:33 LLC and Jim
  Lunsford".** "Resurrection Enhanced 1.5.0" links the source address (`sourceurl`, under Settings, Server and mail),
  "Resurrection" links Resurrection's repository, and the two names link their sites. The separate "View PHP Source"
  link and the line "A Phoenix 2:33 LLC Project by Jim Lunsford" are gone, and a popup's footer gives the credit on
  its own line. The credit is the one section 4(d) of CC BY-NC-SA 2.0 describes, given as a credit identifying the use
  of Resurrection (`NOTICE`), and the page template check looks for it.
- **The game's icon is a green L,** drawn by `scripts/art/build_favicon.py` itself, under CC BY-SA 4.0.
- **The original authors' copyright line and the license block** stay on every page.
- More: [task 28](MAINT28-20261208.md), [task 29](MAINT29-20261208.md), [task 30](MAINT30-20261208.md).

### A blue palette (maintenance task 27)

The site's colors are midnight blue in place of the browns, with the gold accent kept, and the portraits' backdrops and
four icons are recolored to match. More: [the task's record](MAINT27-20261207.md).

### Compatible modules install (maintenance tasks 26 and 26b)

The Modules page installs a module from the compatible module list (`lib/compatible_modules.php`). The list holds the
211 tested converted modules of Dragonsys/lotgd-modules, each with the SHA-256 of every PHP file, and a module installs
only when its files are exactly a listed version's, checked before it is loaded. More: [task 26](MAINT26-20261207.md),
[task 26b](MAINT26B-20261207.md).

### Two core fixes for modules (maintenance task 25)

- **The Dragon Point page no longer stops** when a module hooked on `dkpointlabels` or `pdkpointrecalc` declares a
  requirement.
- **A module's preferences can be saved in Preferences** again, and each is checked against the type the page showed.
- More: [the task's record](MAINT25-20261207.md).

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, then upload the new
version.

- **From `1.1.0`:** no step runs; the files change. Copy the whole `upload/` folder over the game, keeping your
  `dbconnect.php`. If the old files still show, restart PHP so it stops serving cached copies.
- **From an earlier version:** the steps of Resurrection's 1.1.0 notes run first (their "Upgrading" section).
- **A fresh install** makes the same rows itself; nothing needs to run.
- **Point the source address at your own source** if you change the game (Settings, Server and mail).

## Known issues

Resurrection's 1.1.0 notes' known issues still hold (their "Known issues" section). The update check compares
this version with Resurrection's releases on GitHub, which use upstream's numbers, so while this version is ahead of
them it reports no update.

## Licenses and credits

The core stays CC BY-NC-SA 2.0 with `LICENSE.txt`, and the original authors' copyright line and license block are on
every page. Resurrection's credit, "A Phoenix 2:33 LLC Project by Jim Lunsford", is given under section 4(d) as
"based on Resurrection by Phoenix 2:33 LLC and Jim Lunsford", with both links and a link to Resurrection's repository
(`NOTICE`). The art is CC BY-SA 4.0 (`assets/LICENSE`), and the recolored art and the green L are marked as such.

## Status

- **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md).
  Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game
  to the public. **No independent security review** has been done.
- `project.json` keeps `public_game_hosting_approved` at `true` and `commercial_use_approved` at `false`, as the
  license is noncommercial.
