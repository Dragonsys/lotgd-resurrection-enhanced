# Release notes: Legend of the Green Dragon - Resurrection Enhanced 1.8.0

2026-12-21, its version commit (maintenance task 135). The tag is `v1.8.0`, on `main`'s merge of `dev`. This is the
fifth release of Resurrection Enhanced, this repository's modified version of Resurrection (`README.md`), and it
follows `1.7.0`. It is a MINOR release by Semantic Versioning 2.0.0 (`docs/VERSIONING.md`), because it brings new
features and changed behavior that upgrade cleanly from `1.7.0` with the upgrade command, in five steps.

Read it together with the [1.7.0 notes](RELEASE-NOTES-1.7.0.md), the [1.6.1 notes](RELEASE-NOTES-1.6.1.md), the
[1.6.0 notes](RELEASE-NOTES-1.6.0.md), the [1.5.0 notes](RELEASE-NOTES-1.5.0.md) and Resurrection's 1.1.0 notes
(https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/blob/v1.1.0/docs/RELEASE-NOTES-1.1.0.md).
Everything there still holds unless this page says otherwise. The public hosting status is under "Status", below.

## What changed since 1.7.0

The changes are grouped by who notices them. [CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md) lists every change from
1.1.2 with the old behavior, the new behavior and the reason, and each task's own record holds its evidence.

### For players

- **Daily contracts.** The village has a Contract Board. Each new day it gives a few goals: win forest fights, win a
  thrillseeking or a suicidal fight, find a forest event, deposit gold in the bank, win a PvP fight, or collect a
  bounty. A finished goal is collected at the board for gold and experience by level, and the last goal of the day adds
  a bonus gem. It is a bundled module, on after an install or an upgrade. More: [task 115](MAINT115-20261218.md).
- **Bounties are collected at Dag Durnick's table.** A PvP win no longer pays a bounty on the spot. It marks the
  bounty as won, and the winner collects it from Dag. Dag also keeps a notoriety score for each player and a board of
  the most wanted, the most notorious, those who attack sleepers in the inn and those who carry a heavy purse. More:
  [task 113](MAINT113-20261218.md).
- **Forest searches with their own odds.** Each way of searching has its own bonus, gem chance and event chance in
  Game Settings. The defaults are 1.1.2's, so a game plays as before until a host changes them. More:
  [task 112](MAINT112-20261218.md).
- **Your last race and specialty first after a Dragon kill.** Both pages list the last choice first and mark it; the
  player still chooses. Preferences can turn it off. More: [task 108](MAINT108-20261216.md).
- **The dragon's cave offers its own two buttons,** Enter the cave and Run away like a baby, in place of the forest's
  search buttons. More: [task 109](MAINT109-20261217.md).
- **A Dark Horse Tavern record that cannot be read can be cleared,** so a player is never stuck in the tavern with no
  way to play or leave. More: [task 110](MAINT110-20261217.md).
- **More pictures.** Dragonsys generated 27 new scene banners, for the mausoleum, the ritual, the Veteran's Club, the
  inn's room and bar, the seance, a clan's hall, the news, the Hall of Fame, mail, the warriors list, the Dark Horse,
  Crazy Audrey, Cedrik, Dag, the outhouse, the four race villages, the Contract Board, the travel pages, the road and
  four places in three race villages. More: [task 110](MAINT110-20261217.md), [task 118](MAINT118-20261219.md).
- **Races beyond the four bundled ones.** A race module that names its races is offered on the race page, the new day
  accepts its races, and a module can bring its own race portrait. More: [task 105](MAINT105-20261216.md).
- **A F.A.Q. page for each module that has questions.** Villages and Contracts answer in their own words, each with a
  table of contents. More: [task 121](MAINT121-20261220.md), [task 125](MAINT125-20261220.md).
- **Past seasons** in the Hall of Fame, once staff have started a new season. More: [task 117](MAINT117-20261218.md).
- **The stats panel works while an upgrade is pending** for a player with a mount, and for a player whose mount was
  deleted. More: [task 116](MAINT116-20261218.md).

### For administrators and hosts

- **Five upgrade steps** (see "Upgrading", below), and three bundled modules that upgrade with them.
- **The Villages module,** bundled and switched off after an install. It does the job the old Cities module did. It
  has the main village and the villages staff add, each with its own texts and what it hides, plus roads between them
  (safe or dangerous), a home village for each player, and journeys that cost one of the day's free journeys or a
  forest fight and may end in an ambush. The Village Editor also holds the four race villages. A game that ran Cities
  has its settings carried over, and the upgrade switches the Villages module on only where Cities was on. More:
  [task 118](MAINT118-20261219.md), [task 122](MAINT122-20261220.md).
- **An upgrade from `setup.php` needs a sign-in, not a token file.** A top administrator signs in on the page and ticks
  the backup box. The one-use file is still needed for a first install and to continue one that stopped. More:
  [task 114](MAINT114-20261218.md).
- **Game Settings** gained the odds of each forest search and "Show the questions modules add to the F.A.Q.". Under
  Updates it has the buttons **Check for an update now** and **Download the list now**, which run daily maintenance's
  checks at once. The save bar watches the settings form again, after its buttons had stayed disabled since those two
  buttons were added. More: [task 124](MAINT124-20261220.md), [task 133](MAINT133-20261220.md).
- **A staff game reset** sits under Staff home, Game, Reset game, for a top administrator. A new season keeps the
  accounts (and, as chosen, the clans) and starts every character again at level 1, while a new game also deletes every
  account without a staff flag. It asks for the administrator's password and the word RESET, runs in one transaction,
  and keeps a record of the season that ended. Back up first. More: [task 117](MAINT117-20261218.md).
- **The base address shown when no `serverurl` is set** follows the request's scheme and leaves out its default port.
  It was always `http://`. More: [task 131](MAINT131-20261220.md).
- **The compatible module list** is copied from Dragonsys/lotgd-modules again at this release. It now has 352 modules
  and 592 versions at `a822154` (`lib/compatible-modules.json`), which is 7 modules and 2 versions fewer than `1.7.0`'s
  list (359 and 594). It gained 106 modules and lost 113, because Dragonsys/lotgd-modules marked low-value modules Not
  Planned and took their conversions off the list. A module that left the list can no longer be installed or activated
  from the Modules page, while one that is active keeps running until it is deactivated.
- **Code hygiene.** SonarQube's findings on the 1.7.0 code were cleared (tasks 129 to 132, issue #198), and the web
  tests hold the game clock steady across a game day's turn (tasks 120, 128 and 134).

### For module authors

- **New hooks.** `faq-entries` carries a module's questions for the F.A.Q., with an optional page of its own and a
  table of contents. `raceportrait` carries a race module's portrait. `forestwin`, `forestevent` and `bankdeposit` tell
  a module about a forest win, a forest event and a bank deposit. `bountyclaimed` and `game-reset` are new too. The
  `scene` hook can also set `file`, a banner of the module's own. A race module's `racenames` races are offered beside
  the four bundled ones, and the `delete_character` hook gets `login` and `name` as well. More:
  [task 105](MAINT105-20261216.md), [task 111](MAINT111-20261217.md), [task 115](MAINT115-20261218.md),
  [task 117](MAINT117-20261218.md), [task 121](MAINT121-20261220.md), [task 125](MAINT125-20261220.md).
- **A module that empties the session and calls `redirect()`,** as Dwellings does to put a player to sleep, now signs
  the player out cleanly. More: [task 104](MAINT104-20261216.md).
- **The module author guide** has a section on what a race module must do, and on the Villages module's hooks and base
  link, `runmodule.php?module=villages`.
- **The bundled set is 26 modules.** They are the 24 of 1.1.2, Daily Contracts (1.2) and Villages (1.3.0). Three of the
  24 rose in version, Dag Durnick Bounties to 1.4, Lovers to 1.1 and Seth the Bard's Songs to 1.2.

### The project

`dev` became `1.8.0-dev` ([task 103](MAINT103-20261216.md)), and the release's documents were read in full again for it
([task 135](MAINT135-20261221.md)). `docs/CONTRIBUTING.md` says how to write a good issue and a good feature request
([task 127](MAINT127-20261220.md)).

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, then upload the new
version.

- **From `1.7.0`:** five upgrade steps run, and the bundled modules whose version rose are upgraded after them.
  - `0017-forest-search-odds` adds the twelve forest search settings, at 1.1.2's values.
  - `0018-daily-contracts-module` installs and activates the Daily Contracts module.
  - `0019-season-summaries` adds the empty `seasons` table.
  - `0020-villages-module` installs the Villages module, switched off, and carries over what the old Cities module held;
    where Cities was on, it switches Cities off and the Villages module on.
  - `0022-race-villages` adds the Villages module's `module` column and the four race villages' rows. (Step number
    0021 is not used.)
  - Dag Durnick Bounties (1.4), Lovers (1.1) and Seth the Bard's Songs (1.2) upgrade with the same run.

  Each step checks before it changes, so one that stopped partway finishes on the next run, a value you set is kept and
  a rerun changes nothing. Copy the whole `upload/` folder over the game, keeping your `dbconnect.php`, then run the
  upgrade, either `setup.php` in the browser (sign in as a top administrator and tick the backup box, with no token
  file) or `php scripts/upgrade.php --backup-confirmed` with a shell (the host guide's section 9). Until it runs,
  players see "Down for Maintenance" and administrators see a link to the upgrade page. If the old files still show,
  restart PHP so it stops serving cached copies.
- **From an earlier version:** upgrade to `1.7.0` first (its notes' "Upgrading" section), since upgrades go one
  release at a time.
- **A fresh install** makes the same settings, tables and modules itself; nothing needs to run.

## Known issues

Resurrection's 1.1.0 notes' known issues still hold (their "Known issues" section).

- **The original Cities module is not on the compatible list,** and the game's own places now come from the Villages
  module. The bundled race modules and the core look for `runmodule.php?module=villages`, so with the original Cities
  module they do not make their villages places. Never turn both on together (the host guide, "Before you turn Cities
  on").
- **A module that left the compatible list** (see above) keeps running while active, but cannot be installed or
  activated again from the Modules page.

## Licenses and credits

The core stays CC BY-NC-SA 2.0 with `LICENSE.txt`, and the original authors' copyright line and license block are on
every page. Resurrection's credit is given under section 4(d) as "based on Resurrection by Phoenix 2:33 LLC and Jim
Lunsford" (`NOTICE`). The art is CC BY-SA 4.0. The SVGs are by Phoenix 2:33 LLC (`assets/LICENSE`), and the custom art
in `assets/custom/` is by Dragonsys ("Art by Dragonsys, CC BY-SA 4.0", `assets/custom/LICENSE`). That includes the 27
scene banners generated for this release. The Villages module is a rewrite for this game. It takes its ideas, not its
code or text, from the Cities and `cityprefs` modules of 1.1.2's archive (by Eric Stevens and Sixf00t4), and the
documents say so ([task 119](MAINT119-20261220.md)).

## Status

- **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md).
  Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game
  to the public. **No independent security review** has been done.
- `project.json` keeps `public_game_hosting_approved` at `true` and `commercial_use_approved` at `false`, as the
  license is noncommercial.
