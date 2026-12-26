# Release notes: Legend of the Green Dragon - Resurrection Enhanced 1.9.0

2026-12-26, its version commit (maintenance task 157). The tag is `v1.9.0`, on `main`'s merge of `dev`. This is the
sixth release of Resurrection Enhanced, this repository's modified version of Resurrection (`README.md`), and it
follows `1.8.0`. It is a MINOR release by Semantic Versioning 2.0.0 (`docs/VERSIONING.md`), because it brings new features and
changed behavior that upgrade cleanly from `1.8.0` with the upgrade command, in five steps.

Read it together with the [1.8.0 notes](RELEASE-NOTES-1.8.0.md), the [1.7.0 notes](RELEASE-NOTES-1.7.0.md), the
[1.6.1 notes](RELEASE-NOTES-1.6.1.md), the [1.6.0 notes](RELEASE-NOTES-1.6.0.md), the
[1.5.0 notes](RELEASE-NOTES-1.5.0.md) and Resurrection's 1.1.0 notes
(https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/blob/v1.1.0/docs/RELEASE-NOTES-1.1.0.md).
Everything there still holds unless this page says otherwise. The public hosting status is under "Status", below.

## What changed since 1.8.0

The changes are grouped by who notices them. [CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md) lists every change from
1.1.2 with the old behavior, the new behavior and the reason, and each task's own record holds its evidence.

### For players

- **Ironman mode.** A realm can offer it or require it, and a player chooses it when signing up or in Preferences,
  which asks first. An Ironman who dies stays dead: the new day does not bring them back, Ramius's resurrection is
  closed to them and nothing that heals them lasts, until the days the host set have passed. The only way out is a new
  character on the same account, which lays the old one to rest and records the run. The warrior list and the Hall of
  Fame mark Ironmen, and the Hall of Fame has a section for the fallen runs. More: [task 151](MAINT151-20261224.md).
- **A better list of players to attack.** The list in the fields and upstairs at the inn now reaches two levels either
  way. It leaves out players you attacked a moment ago and players carrying almost no gold, with a line that says how
  many are hidden and links to show them, and it never prints another player's gold. Dag Durnick adds each player's
  open bounties, a "Bounties only" link and "Biggest bounty first". More: [task 155](MAINT155-20261225.md).
- **Choose your home village.** Where the Villages module is on, a player can make the village they stand in their
  home, with a question first. The main village and the village of their own race are always open to them, and any
  village staff open to settlers. The first change after each dragon kill is free, and the others cost what the host
  sets. The race modules no longer undo the choice. More: [task 147](MAINT147-20261223.md).
- **Roads with monsters of their own.** An ambush on a road meets one of thirty road monsters, two for each level from
  1 to 15, each with its own name, lines and picture, in place of a creature of the forest. More:
  [task 150](MAINT150-20261224.md).
- **Mounts have pictures.** The stables' Examine page shows the mount's portrait, and the character panel shows an icon
  for its category. More: [task 140](MAINT140-20261221.md).
- **The game's own banner heads every page,** in place of the name written as text, and the Message of the Day and
  Petition for Help pages have scenes of their own. More: [task 144](MAINT144-20261223.md),
  [task 149](MAINT149-20261223.md).
- **Two fixes for getting stuck.** A village that hides the training yard no longer sends a player to it when the
  master hunts them, which had left some players with a "Your Navs Are Corrupted" page and no way out. The Villages
  module's Travel pages no longer refuse a fight they do not own: a forest or training fight that is waiting now opens
  on its own page. More: [task 152](MAINT152-20261225.md), [task 154](MAINT154-20261225.md).
- **The wording** of what I wrote for the game, its texts and its documents was made plainer. The text that came with
  1.1.0 and 1.1.2 is as it was. More: [task 143](MAINT143-20261222.md), [task 145](MAINT145-20261223.md).

### For administrators and hosts

- **Five upgrade steps** (see "Upgrading", below), and six bundled modules that upgrade with them.
- **Staff can close the game for maintenance.** Game, Maintenance mode, for staff with the Settings flag, closes the
  game with one button. Players get the "Down for Maintenance" page with a "Try again" link and an optional line from
  the staff, while staff who manage modules and top administrators sign in and play as usual. It replaces the old
  serversuspend module. More: [task 148](MAINT148-20261223.md).
- **The game can list itself on the shared Dragonsys game list** (https://games.dragonsys.org). Game, Game list turns
  the listing on or off, takes a description and the choices for the player counts, and registers the game with the
  list. While it is listed the game answers `/.well-known/game-listing.json`, and at any other time that address
  answers 404. The listing is off until a host turns it on, and the three sample server files route the address. The
  engine is named "Legend of the Green Dragon". More: [task 137](MAINT137-20261221.md),
  [task 146](MAINT146-20261223.md).
- **Staff upload pictures.** The Creatures, Masters and Mounts editors, and the Village Editor for road monsters and a
  village's banner, take a PNG or a WebP, decode it and keep a fresh WebP in `assets/uploads/`. Staff tick that they
  have the right to use the image, and replacing or removing a picture asks first. Those pictures are the host's own:
  copy `assets/uploads/` along when upgrading (host guide, sections 6 and 9). The page leaves the form out where PHP has
  no GD with PNG and WebP. The Villages module's road monsters can be edited, added, switched off and deleted in the
  Village Editor. More: [task 153](MAINT153-20261225.md), [task 150](MAINT150-20261224.md).
- **Realm rules in Game Settings.** In the Bank group, "no interest" turns the bank's interest off for the whole realm,
  at the new day and in Ramius's resurrection. In New days and the dead, the favor a resurrection costs can be set from
  10 to 1000 (100 as before), and Ironman mode with the days a dead Ironman stays dead. The PvP section has the gold
  below which the target list hides a player. Each is set to the old behavior until a host changes it. More:
  [task 156](MAINT156-20261226.md), [task 151](MAINT151-20261224.md), [task 155](MAINT155-20261225.md).
- **The compatible module list** is copied from Dragonsys/lotgd-modules again at this release, at `883cc46`
  (`lib/compatible-modules.json`): 287 modules and 495 versions, against 352 and 592 in `1.8.0`'s list. 1 module was
  added (roninoath) and 66 left it when lotgd-modules took them off its list, the holiday modules among
  them. Eight modules that stayed have a newer version (dragonhunt, fountain, lostbean, mapmaker,
  mountswap, questhall, runestones and twinrats). A module that left the list can no longer be installed or activated
  from the Modules page, while one that is active keeps running until it is deactivated.

### For module authors

- **New hooks.** `stables-offer` lets a module hide a mount from a player, refuse the purchase in its own words or
  change the price, wherever the stables decide. `villages-register` lets any module add a village, with texts, roads
  and the places it keeps open. `pvplistcolumns` adds a column of whole numbers to the PvP list, with an optional filter
  and sort. `mountportrait` names a picture for a mount, and `ironman-fallen` tells a module that an Ironman has fallen.
  The `creatureportrait` hook may also set `src`, a picture the module ships for its own foe. More:
  [task 139](MAINT139-20261221.md), [task 141](MAINT141-20261222.md), [task 155](MAINT155-20261225.md),
  [task 140](MAINT140-20261221.md), [task 151](MAINT151-20261224.md), [task 138](MAINT138-20261221.md).
- **A shared race helper.** The four bundled races, and any other race module, describe the race as data in a function
  `<module>_race()` and hand the hooks to `lib/race_helper.php`. A race module without a valid spec is no longer
  offered. The guide lists the keys. More: [task 142](MAINT142-20261222.md).
- **A redirect allows its own target** whatever a module has blocked. More: [task 152](MAINT152-20261225.md).
- **The module author guide** covers each of these, Ironman's effect on a module that revives the player, and the rule
  for who may settle in a village a module registers.
- **The bundled set is still 26 modules.** Six rose in version: Dag Durnick Bounties to 1.5, Dwarf to 1.3, Elf, Human
  and Troll to 1.2, and Villages to 1.7.0.

### The project

`dev` became `1.9.0-dev` ([task 136](MAINT136-20261221.md)), and the release's documents were read in full again for it
([task 157](MAINT157-20261226.md)). The README's five screenshots are taken again from a fresh install, for the banner.

## Upgrading

Follow the host guide's section 9, "Upgrade": back up the database and the configuration file, then upload the new
version.

- **From `1.8.0`:** five upgrade steps run, and the bundled modules whose version rose are upgraded after them.
  - `0023-game-list` adds the Game List's settings, with the listing off.
  - `0024-maintenance-switch` adds the `maintenance_closed` setting, with the game open.
  - `0025-ironman-mode` adds the `accounts` columns `ironman`, `ironmandead` and `ironmandays`, the `ironman_runs`
    table and the settings `ironmanmode` (off) and `ironmanreturndays` (1).
  - `0026-pvp-target-list` adds `pvpminpurse`, at 25 gold.
  - `0027-realm-rule-switches` adds `nointerest` (off) and `resurrectionfavor` (100).
  - Dag Durnick Bounties (1.5), Dwarf (1.3), Elf (1.2), Human (1.2), Troll (1.2) and Villages (1.7.0) upgrade with the
    same run. Villages adds its `settle` column and the `villages_monsters` table, with the thirty road monsters.

  Each step checks before it changes, so one that stopped partway finishes on the next run, a value you set is kept and
  a rerun changes nothing. Copy the whole `upload/` folder over the game, keeping your `dbconnect.php` and, if you
  uploaded pictures, `assets/uploads/`, then run the upgrade, either `setup.php` in the browser (sign in as a top
  administrator and tick the backup box) or `php scripts/upgrade.php --backup-confirmed` with a shell (the host guide's
  section 9). Until it runs, players see "Down for Maintenance" and administrators see a link to the upgrade page. If
  the old files still show, restart PHP so it stops serving cached copies. If the game answers `/.well-known/`
  addresses through your own server rules, add the Game List's rule from the sample files in `docs/hosting/`.
- **From an earlier version:** upgrade to `1.8.0` first (its notes' "Upgrading" section), since upgrades go one
  release at a time.
- **A fresh install** makes the same settings, tables and modules itself; nothing needs to run.

## Known issues

Resurrection's 1.1.0 notes' known issues still hold (their "Known issues" section).

- **The original Cities module is not on the compatible list,** and the game's own places come from the Villages
  module. The bundled race modules and the core look for `runmodule.php?module=villages`, so with the original Cities
  module they do not make their villages places. Never turn both on together (the host guide, "Before you turn Cities
  on").
- **A module that left the compatible list** (see above) keeps running while active, but cannot be installed or
  activated again from the Modules page.
- **Uploaded pictures are not under the game's art license** and are not in the release package, so a host keeps them
  through an upgrade by copying `assets/uploads/`.

## Licenses and credits

The core stays CC BY-NC-SA 2.0 with `LICENSE.txt`, and the original authors' copyright line and license block are on
every page. Resurrection's credit is given under section 4(d) as "based on Resurrection by Phoenix 2:33 LLC and Jim
Lunsford" (`NOTICE`). The art is CC BY-SA 4.0. The SVGs are by Phoenix 2:33 LLC (`assets/LICENSE`), and the custom art
in `assets/custom/`, the banner in `assets/brand/`, the mounts' portraits and icon and the road monsters' portraits in
`assets/villages/` are by Dragonsys ("Art by Dragonsys, CC BY-SA 4.0"). The pictures staff upload are the host's own.

## Status

- **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md).
  Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game
  to the public. **No independent security review** has been done.
- `project.json` keeps `public_game_hosting_approved` at `true` and `commercial_use_approved` at `false`, as the
  license is noncommercial.
