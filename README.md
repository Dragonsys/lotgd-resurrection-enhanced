# Legend of the Green Dragon - Resurrection

Resurrection is Legend of the Green Dragon 1.1.2's game, running on today's PHP and databases. Its security is
rebuilt. It has one new interface and original art, account mail for password recovery and address confirmation, and
rebuilt staff tools. The rules, creatures and text are 1.1.2's, and every deliberate change from 1.1.2 is recorded. It
installs fresh from a shell or from the browser, upgrades with numbered steps, and is tested on three combinations of
PHP and database on every change.

> **This is a modified version.** This repository, Dragonsys/lotgd-resurrection-enhanced, is a modified version of
> Legend of the Green Dragon - Resurrection by Phoenix 2:33 LLC
> (https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection), which is itself an adaptation of Legend of
> the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime Development Team. It is
> not endorsed by them. Its changes start after Resurrection `1.1.0`: they are listed in [ROADMAP.md](ROADMAP.md),
> under "After 1.1.0", and recorded in `docs/` from maintenance task 25 on. It is under the same licenses as the work
> it modifies ([Licenses and credits](#licenses-and-credits), below), and every original credit is kept.

## Screenshots

| The village square | A forest encounter |
|---|---|
| ![The village square of Degolburg at desktop width: the navigation down the left, a night scene of the village with its description and the villagers' talk in the middle, and the character panel with hitpoints, experience, turns, gold and gear on the right](docs/images/village.png) | ![A forest encounter: the player's card and the foe's card, The Man In Black, with full health bars, the Fight and Run buttons and four special abilities under them](docs/images/forest-fight.png) |
| **A round of battle** | **The Green Dragon** |
| ![The battle screen after a round: both health bars lower, a fist of earth pummeling the foe, the round's hits in the log, and the Earth Fist buff in the side panel](docs/images/battle-screen.png) | ![The fight with the Green Dragon: the dragon's eye fills the scene, its portrait is on the foe's card, and the log shows a round with a riposte](docs/images/green-dragon.png) |

<img src="docs/images/phone.png" alt="Two phone screens side by side: the village square and a forest fight, each with the character summary at the top and the navigation bar at the bottom" width="640">

## Where it comes from

Legend of the Green Dragon (LoGD), by Eric Stevens and JT Traub, is in its own words "a browser based role playing
game, based on Seth Able's Legend of the Red Dragon", the BBS door game. Each player keeps a character in a shared
village: they fight creatures in the forest a few turns each game day, train with masters to gain levels, buy weapons
and armor, talk, send mail, join clans, attack other players, and work up to slaying the Green Dragon. Version 1.1.2,
the DragonPrime Edition, was developed further by the DragonPrime Development Team. It was written for PHP 5 and the
old `mysql` extension, which PHP 7 removed.

Jim Lunsford uploaded the 1.1.2 source to GitHub in 2019 to preserve it. This repository keeps it, unchanged, under the
tag `historical-source-1.1.2`, and Resurrection is built from it ([provenance](#historical-source-and-provenance),
below).

## What changed from 1.1.2

Every change that a player, an administrator or a host can notice is in
[docs/CHANGES-FROM-1.1.2.md](docs/CHANGES-FROM-1.1.2.md), with 1.1.2's behavior, the new behavior and why.

**Runtime and security.** The game runs on PHP 8.4 and 8.5 with MariaDB 10.11 or 11.4, or MySQL 8.4, through PDO with
every value bound. Passwords use `password_hash()`. Every change of state is a POST with a CSRF token and is decided on
the server, every route is inventoried, every `eval()` is gone, pages send an enforced Content Security Policy, and the
internal files are refused. 1.1.2's riskiest surfaces are removed: the SQL and PHP console, LoGDnet, the payments, the
source viewer and the old password recovery. Account mail brings password recovery and email verification, and
sign-in is throttled. Evidence: the [security status](docs/SECURITY-STATUS.md), the
[Phase 3 merge gate](docs/PHASE3-MERGE-GATE-20261023.md) and the [route inventory](docs/ROUTE-INVENTORY-20261022.md).

**One dark fantasy interface and original art.** One template replaces 1.1.2's 18 skins: three columns on a desktop,
and one column with a navigation bar on a phone. The art is original SVG drawn for the project: a scene banner for each
place, a portrait for each creature, master and race, and the character panel's icons. Evidence:
[what Phase 5 changed](docs/PHASE5-SUMMARY-20261105.md), the [design spec](docs/UI-DESIGN-SPEC.md) and the
[art's notes](assets/README.md).

**Gameplay fixes.** The rules, creatures and text are 1.1.2's. What changed fixes 1.1.2's defects, or what modern PHP
and strict SQL broke: for example a Green Dragon kill lost under strict SQL when the new title made the name too long,
the forest and the training yard after the game day rolls over, and every page that left a player with no way back.
Evidence: the ledger's [gameplay](docs/CHANGES-FROM-1.1.2.md#gameplay-and-display) and
[Phase 6](docs/CHANGES-FROM-1.1.2.md#phase-6-release-readiness) sections.

**Hosting and upgrades.** The game installs fresh into an empty database, from a shell or, on a host with only a
panel, from the browser (`setup.php`). It upgrades with numbered steps, and CI installs the earlier releases and
upgrades them on every commit. Daily maintenance runs from a scheduler or from a web address. A release package holds
exactly what to upload. Evidence: the [host guide](docs/HOST-GUIDE.md), [versioning](docs/VERSIONING.md), the
[upgrade system](docs/PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md) and the
[web setup page](docs/PHASE6-TASK5B-SETUP-PAGE-20261106.md).

**What 1.1.0 adds.** Limits on sign-ups, comments and player mail. Mail through an SMTP server, with a sender name.
A notice for staff when a newer release exists, from a daily check. A rebuilt staff area: one shell with side
navigation, a Staff home dashboard, Game Settings grouped by task with a search, the account editor in plain words,
and the players', world and records pages as tables. Every action that cannot be undone, a staff member's or a
player's, asks first on a page from the server. Evidence: the
[release notes for 1.1.0](docs/RELEASE-NOTES-1.1.0.md) and the [changelog](CHANGELOG.md).

## How it was built

Jim Lunsford directed the project: he defined what the game should become and what each task had to do, made the
product decisions, tested each test build on his own server and accepted each result. AI tools wrote the code, the
documents and the art. By the Git history:

- **ChatGPT (OpenAI)**, with OpenAI's Codex for the first four commits, from 2026-09-13 to 2026-10-13: the foundation,
  Phases 1 and 2, and Phase 3 to 2026-10-04 (129 commits).
- **Claude (Anthropic)** from 2026-10-14, the first co-authored commit `a808579`, with [CLAUDE.md](CLAUDE.md), the
  standing rules, added on 2026-10-15: the rest of Phase 3, Phases 4 to 6, the maintenance tasks and the art (136
  commits to 2026-12-05).

Each task ran the same way. A planning chat wrote the brief with Jim: the commit to start from, the hard rules, the
tests (each one failing before the change and passing after) and the report. A separate coding session did the work as
one commit, following `CLAUDE.md`. CI was the bar, with local runs as supporting evidence only: the full suite on
three legs, 21 jobs, and a check that the 1.1.2 source is unchanged. The planning chat then checked each result
itself: the CI runs through GitHub's API and, for a build to be cut, the tag message recomputed and the package
rebuilt from the commit. Jim tested each test build on his own server, and what he found became the next tasks. The
full account, with the numbers and their sources, what the checks caught and what went wrong, is in
[docs/HOW-IT-WAS-BUILT.md](docs/HOW-IT-WAS-BUILT.md); the plan and every decision are in [ROADMAP.md](ROADMAP.md).

## Run it

You need:

- PHP 8.4 or 8.5, with `ctype`, `filter`, `json`, `mbstring`, `pdo`, `pdo_mysql` and `session`
- MariaDB 10.11 or 11.4, or MySQL 8.4: an empty database, and a user allowed only on it
- to host it: HTTPS, and a scheduler for daily maintenance
- to play on your own computer instead: Docker with Compose v2.24 or newer, and Python 3

### Play on your own computer

```sh
python3 scripts/local-play.py up      # start the game; the first time, install it
python3 scripts/local-play.py stop    # stop it; the game is kept
python3 scripts/local-play.py wipe    # delete the game and its data
```

Then open http://127.0.0.1:8080/. This is for play and development only, not for hosting:
[Play locally](docs/MODERN-INSTALLATION.md#play-locally) has the details, upgrades and backups.

### Host it

Download the release package from the
[releases page](https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases), check its SHA-256,
and follow its `INSTALL.txt` and the [host guide](docs/HOST-GUIDE.md), from what you need to backups. A host with a
shell installs with `php scripts/install.php`; a host with only a panel uses `setup.php` in the browser
([host guide, section 5](docs/HOST-GUIDE.md#5-install)).

**Never host the historical source.** The tag `historical-source-1.1.2` keeps 1.1.2 exactly as it was, with known
high-severity security defects and unsupported runtime assumptions. It is kept as a reference. Do not deploy it to a
server the Internet can reach.

## Status

- **Released:** `1.1.0`, the latest release, on 2026-12-05, the release after `1.0.0` (2026-11-21; there is no
  `1.0.1`), after three test builds; the third, `1.1.0-rc.3` (2026-12-05), passed Jim Lunsford's test on a real
  server. Download it from the
  [releases page](https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases). What is in it, how
  to upgrade and the known issues: the [release notes for 1.1.0](docs/RELEASE-NOTES-1.1.0.md).
- **Version:** `dev` is `1.5.0`, this modified version's first release, merged into `main` and tagged `v1.5.0` ([release notes for 1.5.0](docs/RELEASE-NOTES-1.5.0.md)); `main` gets only releases. A server should run a release, not `dev`.
- **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md).
  Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game
  to the public. **No independent security review** has been done. The two lists: the project's gates, each met with
  its evidence ([security status](docs/SECURITY-STATUS.md#public-hosting-the-projects-gates)), and the host checklist
  ([host guide, section 14](docs/HOST-GUIDE.md#14-the-host-checklist)).
- **Play it:** the live game is at [legendofthegreendragon.com](https://legendofthegreendragon.com/).
- **Bug fixes and named tasks only:** after `1.1.0` the project takes bug fixes and only the tasks Jim Lunsford names,
  with no new gameplay or art ([CONTRIBUTING.md](CONTRIBUTING.md)).

## Documents

- [docs/README.md](docs/README.md): the index of every document, living and record
- [Host guide](docs/HOST-GUIDE.md) and [supported platforms](docs/SUPPORTED-PLATFORMS.md)
- [Changes from 1.1.2](docs/CHANGES-FROM-1.1.2.md), the [changelog](CHANGELOG.md) and the [roadmap](ROADMAP.md)
- [How it was built](docs/HOW-IT-WAS-BUILT.md) and the [architecture](docs/ARCHITECTURE.md), a map of the code
- [Security policy](SECURITY.md) and [contributing](CONTRIBUTING.md)
- [Module author guide](docs/MODULE-AUTHOR-GUIDE.md) and [module policy](docs/MODULE-POLICY.md)

## Historical source and provenance

- The core: the preserved LoGD 1.1.2 DragonPrime Edition source,
  [jimlunsford/lotgd](https://github.com/jimlunsford/lotgd), commit `bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`, kept
  in this repository under the tag `historical-source-1.1.2`: 417 files, checked on every CI run.
- The module archive: [jimlunsford/lotgd-modules](https://github.com/jimlunsford/lotgd-modules), commit
  `ef92e2df4e27ff29eb596b2b27ce3c9ab2c15187`. Reference only: none of its modules is imported.
- Jim Lunsford uploaded these files to GitHub in 2019 to preserve them. He is not an original LoGD author, and the
  uploads are not the game's development history. [PROVENANCE.md](PROVENANCE.md) has the details.

Resurrection is not the original LoGD project or an official DragonPrime continuation, and is not endorsed by the
original authors or by DragonPrime.

## Licenses and credits

- **The game's code and text:** Creative Commons Attribution-NonCommercial-ShareAlike 2.0, with the LoGD terms in
  [LICENSE.txt](LICENSE.txt), 1.1.2's own license file, unchanged. The project is noncommercial. Resurrection's
  modifications and additions are Copyright (c) 2026 Phoenix 2:33 LLC, under the same terms.
- **The original authors:** Legend of the Green Dragon is by Eric Stevens and JT Traub, continued by the DragonPrime
  Development Team, with the module authors credited in each module. Their copyright notices and credits stay as they
  are, and the game shows them on every page.
- **The art:** original art by Phoenix 2:33 LLC, under Creative Commons Attribution-ShareAlike 4.0
  ([assets/LICENSE](assets/LICENSE)). Credit: "Art by Phoenix 2:33 LLC, CC BY-SA 4.0".
- **Fonts and tools:** the fonts are under the SIL Open Font License 1.1, and the development tools under their own
  licenses ([third-party licenses](docs/THIRD-PARTY-LICENSES.md)).
- **README.txt** is 1.1.2's own readme, unchanged. Its install steps are 1.1.2's and do not apply to Resurrection.

Resurrection's credit is "A Phoenix 2:33 LLC Project by Jim Lunsford", with "Phoenix 2:33 LLC" linking to
https://phoenix233.com and "Jim Lunsford" to https://jimlunsford.com (`NOTICE`). This modified version gives it on every
page and popup, after the original authors' credit, as "based on Resurrection by Phoenix 2:33 LLC and Jim Lunsford",
with the same two links and "Resurrection" linking to its repository: in each page's version line, and on its own line
in each popup (maintenance task 30). This is the credit section 4(d) of CC BY-NC-SA 2.0 describes: anyone who distributes or
publicly performs the work keeps its copyright notices intact and gives credit, with the URI the licensor names "to the
extent reasonably practicable", and in a derivative work "at a minimum such credit will appear where any other
comparable authorship credit appears and in a manner at least as prominent as such other comparable authorship
credit". [NOTICE](NOTICE) quotes section 4(d) in full, states the license and the credits, and adds no term of its own.

The footer's version line, "Resurrection Enhanced" and the version, links the public source (it replaced the "View PHP Source"
link in maintenance task 28); the `sourceurl` setting changes it, for example to a host's
own modified source (`LICENSE.txt` has the terms for a changed game's source).

## About the maintainer

Jim Lunsford builds web applications, independent publishing systems and open-source software. His work spans
product development and legacy software modernization, using directed AI-assisted development: he defines the
requirements and reviews the output himself.

Featured projects:

- **[Only Empowerment](https://github.com/jimlunsford/only-empowerment):** A free, privacy-focused interactive
  educational platform built around four original personal development frameworks. Developed with TypeScript, Preact,
  and Vite, with an emphasis on accessibility and user privacy. [Live website](https://onlyempowerment.com/).
- **[Bonumark Stream](https://github.com/jimlunsford/bonumarkstream):** An open-source microblogging and independent
  publishing platform built with PHP and MariaDB. Features include content portability, customizable themes, and
  optional ActivityPub federation. [Project website](https://bonumark.org/).
- **Legend of the Green Dragon: Resurrection:** this project.
- **[Proof](https://github.com/jimlunsford/proof):** A custom WordPress theme developed specifically for independent
  authorship, long-form content, books, and digital publishing. [Live website](https://jimlunsford.com/).
- **[Microblog Stream Theme](https://github.com/jimlunsford/microblog-stream-theme):** A presentation-layer theme for
  Bonumark Stream built around CSS and declarative configuration, without introducing application-level dependencies.

Jim is open to remote roles, or roles near Columbus, Indiana, in web applications, WordPress and publishing, product
implementation, QA and testing, technical support, documentation and technical operations:
[Work With Jim](https://jimlunsford.com/work-with-jim/), or his
[contact page](https://jimlunsford.com/contact-jim-lunsford/).
