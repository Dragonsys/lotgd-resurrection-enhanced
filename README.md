# Legend of the Green Dragon - Resurrection Enhanced

Resurrection Enhanced is Legend of the Green Dragon 1.1.2's browser game, running on today's PHP and databases, with
its security rebuilt, one dark fantasy interface with original art, account mail, rebuilt staff tools, and modules
from a tested compatible list that install from the game's own Modules page. It installs fresh from a shell or from
the browser, upgrades with numbered steps, and shows players a maintenance page while an upgrade is pending.

> **This is a modified version.** Resurrection Enhanced, Dragonsys/lotgd-resurrection-enhanced, is a modified version
> of Legend of the Green Dragon - Resurrection by Phoenix 2:33 LLC
> (https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection), which is itself an adaptation of Legend of
> the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT Traub and the DragonPrime Development Team. It is
> not endorsed by them. Its own changes start after Resurrection `1.1.0`. It is under the same licenses as the work it
> modifies ([Licenses and credits](#licenses-and-credits), below), and every original credit is kept.

## Screenshots

| The village square | A forest encounter |
|---|---|
| ![The village square of Degolburg at desktop width: the navigation down the left, a painted night scene of the lamplit timber houses with the village description and the villagers' talk in the middle, and the character panel with the elf's portrait, hitpoints, experience, turns, gold and gear on the right](docs/images/village.png) | ![A forest encounter in a misty pine forest: the player's card and the foe's card with the foe's portrait and their health bars, the Fight and Run buttons and the special abilities under them](docs/images/forest-fight.png) |
| **A round of battle** | **The Green Dragon** |
| ![The battle screen after a round: both health bars lower, the round's hits in the log, and the special ability's buff, Lightning Aura, in the side panel](docs/images/battle-screen.png) | ![The fight with the Green Dragon: the dragon's eye glows from its bone-strewn cave in the scene, its portrait is on the foe's card, and the log shows a round](docs/images/green-dragon.png) |

<img src="docs/images/phone.png" alt="Two phone screens side by side: the village square and a forest fight, each with the character summary at the top and the navigation bar at the bottom" width="640">

## What this version adds

Everything Resurrection `1.1.0` has (below), and:

- **Compatible modules install from the Modules page.** The compatible module list holds the tested converted modules
  of [Dragonsys/lotgd-modules](https://github.com/Dragonsys/lotgd-modules), each with the SHA-256 of every file; a
  module installs only when its files are exactly a listed version's, checked before it is loaded.
- **Two core fixes for modules:** the Dragon Point page with a hooked module that declares a requirement, and a
  module's preferences saved from Preferences.
- **"Down for Maintenance" while an upgrade is pending.** Players see a maintenance page that reloads by itself;
  administrators get a link to the upgrade page (`setup.php`: a top administrator's login and a one-time token file).
- **Its own releases.** The staff update check asks this repository's releases, and the footer's version line,
  "Resurrection Enhanced" and the version, links this repository's source; upgrade step `0011-own-source-url` points
  an existing game's source address here.
- **A blue palette,** with the portraits' backdrops and four icons recolored, and a green L icon.
- **Its own version numbers,** from `1.5.0`, following Semantic Versioning 2.0.0 ([versioning](docs/VERSIONING.md)).

Each change has its record in `docs/` (maintenance tasks 25 on, listed in the [documents index](docs/README.md)), and
the [changelog](docs/CHANGELOG.md) lists the releases.

## Where it comes from

Legend of the Green Dragon (LoGD), by Eric Stevens and JT Traub, is in its own words "a browser based role playing
game, based on Seth Able's Legend of the Red Dragon", the BBS door game. Each player keeps a character in a shared
village: they fight creatures in the forest a few turns each game day, train with masters to gain levels, buy weapons
and armor, talk, send mail, join clans, attack other players, and work up to slaying the Green Dragon. Version 1.1.2,
the DragonPrime Edition, was developed further by the DragonPrime Development Team. It was written for PHP 5 and the
old `mysql` extension, which PHP 7 removed.

Resurrection, by Phoenix 2:33 LLC, brought 1.1.2 to modern PHP and databases, from the preserved 1.1.2 source, which
this repository keeps unchanged under the tag `historical-source-1.1.2`
([provenance](#historical-source-and-provenance), below). Its last release, `1.1.0`, is where this version starts.

## What changed from 1.1.2

Every change that a player, an administrator or a host can notice is in
[docs/CHANGES-FROM-1.1.2.md](docs/CHANGES-FROM-1.1.2.md), with 1.1.2's behavior, the new behavior and why.

**Runtime and security.** The game runs on PHP 8.4, 8.5 and 8.6 with MariaDB 10.11 or 11.4, or MySQL 8.4, through PDO with
every value bound. Passwords use `password_hash()`. Every change of state is a POST with a CSRF token and is decided on
the server, every route is inventoried, every `eval()` is gone, pages send an enforced Content Security Policy, and the
internal files are refused. 1.1.2's riskiest surfaces are removed: the SQL and PHP console, LoGDnet, the payments, the
source viewer and the old password recovery. Account mail brings password recovery and email verification, and
sign-in is throttled. The current state of each control: the [security status](docs/SECURITY-STATUS.md).

**One dark fantasy interface and original art.** One template replaces 1.1.2's 18 skins: three columns on a desktop,
and one column with a navigation bar on a phone. The art is original SVG: a scene banner for each place, a portrait for
each creature, master and race, and the character panel's icons ([design spec](docs/UI-DESIGN-SPEC.md),
[the art's notes](assets/README.md)).

**Gameplay fixes.** The rules, creatures and text are 1.1.2's. What changed fixes 1.1.2's defects, or what modern PHP
and strict SQL broke: for example a Green Dragon kill lost under strict SQL when the new title made the name too long,
the forest and the training yard after the game day rolls over, and every page that left a player with no way back
([the ledger's gameplay section](docs/CHANGES-FROM-1.1.2.md#gameplay-and-display)).

**Staff tools.** One staff shell with side navigation, a Staff home dashboard, Game Settings grouped by task with a
search, the account editor in plain words, and the players', world and records pages as tables. Every action that
cannot be undone, a staff member's or a player's, asks first on a page from the server. Limits on sign-ups, comments
and player mail; mail through an SMTP server, with a sender name; a notice for staff when a newer release exists.

**Hosting and upgrades.** The game installs fresh into an empty database, from a shell or, on a host with only a
panel, from the browser (`setup.php`). It upgrades with numbered steps. Daily maintenance runs from a scheduler or from
a web address. A release package holds exactly what to upload ([host guide](docs/HOST-GUIDE.md)).

## Run it

You need:

- PHP 8.4, 8.5 or 8.6, with `ctype`, `filter`, `json`, `mbstring`, `pdo`, `pdo_mysql` and `session`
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
[releases page](https://github.com/Dragonsys/lotgd-resurrection-enhanced/releases), check its SHA-256,
and follow its `INSTALL.txt` and the [host guide](docs/HOST-GUIDE.md), from what you need to backups. A host with a
shell installs with `php scripts/install.php`; a host with only a panel uses `setup.php` in the browser
([host guide, section 5](docs/HOST-GUIDE.md#5-install)). To upgrade, upload the new version and apply its steps with
`setup.php` or `php scripts/upgrade.php` ([host guide, section 9](docs/HOST-GUIDE.md#9-upgrade)).

**Never host the historical source.** The tag `historical-source-1.1.2` keeps 1.1.2 exactly as it was, with known
high-severity security defects and unsupported runtime assumptions. It is kept as a reference. Do not deploy it to a
server the Internet can reach.

## Status

- **Released:** `1.6.0`, the latest release, on 2026-12-12, the second release of Resurrection Enhanced, after
  `1.5.0` (2026-12-08). It is tagged `v1.6.0` on `main`. What is in it and how to upgrade: the
  [release notes for 1.6.0](docs/RELEASE-NOTES-1.6.0.md).
- **Version:** `dev` is `1.6.1`, the third release of Resurrection Enhanced, to be merged into `main` and tagged
  `v1.6.1` ([release notes for 1.6.1](docs/RELEASE-NOTES-1.6.1.md)); `main` gets only releases. A server should run a
  release, not `dev`.
- **Public hosting:** the status Resurrection reached at `1.1.0`, which this version keeps:

  **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md).
  Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game
  to the public. **No independent security review** has been done. The two lists: the project's gates, each met with
  its evidence ([security status](docs/SECURITY-STATUS.md#public-hosting-the-projects-gates)), and the host checklist
  ([host guide, section 14](docs/HOST-GUIDE.md#14-the-host-checklist)).
- **Changes:** each change is a pull request into `dev` on GitHub, merged once its checks pass
  ([contributing](docs/CONTRIBUTING.md)).

## Documents

- [docs/README.md](docs/README.md): the index of every document, living and record
- [Host guide](docs/HOST-GUIDE.md) and [supported platforms](docs/SUPPORTED-PLATFORMS.md)
- [Changes from 1.1.2](docs/CHANGES-FROM-1.1.2.md), the [changelog](docs/CHANGELOG.md) and the [roadmap](docs/ROADMAP.md)
- The [architecture](docs/ARCHITECTURE.md), a map of the code
- [Security policy](docs/SECURITY.md) and [contributing](docs/CONTRIBUTING.md)
- [Module author guide](docs/MODULE-AUTHOR-GUIDE.md) and [module policy](docs/MODULE-POLICY.md)

## Historical source and provenance

- The core: the preserved LoGD 1.1.2 DragonPrime Edition source,
  [jimlunsford/lotgd](https://github.com/jimlunsford/lotgd), commit `bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`, kept
  in this repository under the tag `historical-source-1.1.2`: 417 files, checked by
  `scripts/verify-historical-baseline.py`.
- The module archive: [jimlunsford/lotgd-modules](https://github.com/jimlunsford/lotgd-modules), commit
  `ef92e2df4e27ff29eb596b2b27ce3c9ab2c15187`. Reference only: none of its modules is imported. The compatible modules
  come from [Dragonsys/lotgd-modules](https://github.com/Dragonsys/lotgd-modules).
- The uploader of these files is not an original LoGD author, and the uploads are not the game's development history.
  [PROVENANCE.md](docs/PROVENANCE.md) has the details.

Resurrection Enhanced is not the original LoGD project or an official DragonPrime continuation, and is not endorsed by
the original authors or by DragonPrime.

## Licenses and credits

- **The game's code and text:** Creative Commons Attribution-NonCommercial-ShareAlike 2.0, with the LoGD terms in
  [LICENSE.txt](LICENSE.txt), 1.1.2's own license file, unchanged. The project is noncommercial. Resurrection's
  modifications and additions are Copyright (c) 2026 Phoenix 2:33 LLC; this version's are by Dragonsys; both under the
  same terms.
- **The original authors:** Legend of the Green Dragon is by Eric Stevens and JT Traub, continued by the DragonPrime
  Development Team, with the module authors credited in each module. Their copyright notices and credits stay as they
  are, and the game shows them on every page.
- **The art:** original art by Phoenix 2:33 LLC, under Creative Commons Attribution-ShareAlike 4.0
  ([assets/LICENSE](assets/LICENSE)). Credit: "Art by Phoenix 2:33 LLC, CC BY-SA 4.0". The recolored art and the green
  L icon are marked as such there.
- **Fonts and tools:** the fonts are under the SIL Open Font License 1.1, and the development tools under their own
  licenses ([third-party licenses](docs/THIRD-PARTY-LICENSES.md)).
- **README.txt** is 1.1.2's own readme, unchanged. Its install steps are 1.1.2's and do not apply. It is not uploaded
  to a server: the release package keeps it beside `upload/`.

Resurrection's credit is "A Phoenix 2:33 LLC Project by Jim Lunsford", with "Phoenix 2:33 LLC" linking to
https://phoenix233.com and "Jim Lunsford" to https://jimlunsford.com (`NOTICE`). This version gives it on every page
and popup, after the original authors' credit, as "based on Resurrection by Phoenix 2:33 LLC and Jim Lunsford", with
the same two links and "Resurrection" linking to its repository. This is the credit section 4(d) of CC BY-NC-SA 2.0
describes: anyone who distributes or publicly performs the work keeps its copyright notices intact and gives credit,
with the URI the licensor names "to the extent reasonably practicable", and in a derivative work "at a minimum such
credit will appear where any other comparable authorship credit appears and in a manner at least as prominent as such
other comparable authorship credit". [NOTICE](NOTICE) quotes section 4(d) in full, states the license and the credits,
and adds no term of its own.

The footer's version line, "Resurrection Enhanced" and the version, links the public source; the `sourceurl` setting
changes it, for example to a host's own modified source (`LICENSE.txt` has the terms for a changed game's source).
