# Module admission policy

Which modules ship with Legend of the Green Dragon: Enhanced, and what admitting another one would take. How to write or port a module to the rules every page follows now (hooks, presentation, the Content Security Policy, the entry guard, POST and CSRF, secrets, SQL, versions and upgrades) is in [`MODULE-AUTHOR-GUIDE.md`](MODULE-AUTHOR-GUIDE.md).

## What ships

The bundled set is 22 modules: 20 of the 24 bundled with LoGD 1.1.2 (`cedrikspotions`, `crazyaudrey`, `dag`, `darkhorse`,
`drinks`, `fairy`, `findgem`, `findgold`, `foilwench`, `game_dice`, `game_fivesix`, `game_stones`, `glowingstream`,
`goldmine`, `outhouse`, `racedwarf`, `raceelf`, `racetroll`, `specialtydarkarts`
and `specialtythiefskills`) and two this modified version adds: `contracts`, the daily contracts
(maintenance task 115, issue #39, `MAINT115-20261218.md`), and `villages`, the Villages module, which turns the one
village into several (maintenance task 118, issue #173, `MAINT118-20261219.md`). The list is
`resurrection_bundled_modules()` (`lib/installer/bundled_modules.php`).

The other four of 1.1.2's set are not modules any more. Two are `sethsong` (Seth the Bard's Songs) and `lovers` (Violet and Seth Lovers). The inn has always sent its players to Seth and Violet, and a game's own code that depends on a module makes it
no module, so since maintenance task 168 (issue #281, `MAINT168-20261230.md`) their code is the inn's own
(`lib/inn_bard.php`, `lib/inn_lovers.php` and `lib/inn/`), their settings are game settings, and the day's visit and the
day's songs are columns of the account. Upgrade step `0030-inn-bard-and-lovers` carries an existing game's values over and
uninstalls the two modules. They cannot be switched off, and the game's own tests cover them.

The third is `specialtymysticpower` (Mystical Powers). It is the default specialty, so since maintenance task 171 (issue
#281, `MAINT171-20261231.md`) it is the game's own (`lib/specialty_mystic.php`): it is always offered, its skill points and
uses are the account columns `mysticskill` and `mysticuses`, and the game answers its hooks itself. Upgrade step
`0031-mystical-powers-core` carries an existing game's values over and uninstalls the module. The other two specialties,
`specialtydarkarts` and `specialtythiefskills`, stay modules, and true ones: each declares its specialty, its buffs and its
companion in its `_getmoduleinfo()` (`specialty`, `exact_buffs` and `exact_companions`), the core names neither of them, and
a player whose specialty module is switched off or uninstalled is asked to choose another at their next new day, or made a
student of Mystical Powers when it is the only one left, and told why.

The fourth is `racehuman` (Human). It is the default race, so since maintenance task 174 (issue #281,
`MAINT174-20270101.md`) it is the game's own (`lib/race_human.php`): it is always on offer, the extra forest fights it gives
and the chance that a Human dies in the gold mine are the game settings `humanforestbonus` and `humanminedeathchance`, and the
game answers its hooks itself. Its village, Romar, and its stables, Bertold's Bestiary, belong to the Villages module, with the
setting "Name for the human village" (`villagename`). Upgrade step `0032-human-race-core` carries an existing game's values
over and uninstalls the module. The other three races, `raceelf`, `racedwarf` and `racetroll`, stay modules, and true ones:
each describes its race in `<module>_race()`, the core names none of them (Gadriel's lines for an Elf are the Elf module's
`master_texts`), and a player whose race module is switched off or uninstalled is asked to choose another at their next new
day, or made Human when it is the only race left, and told why. A 1.1.2 module that requires `racehuman` no longer installs.

- All 24 from 1.1.2 were certified (the 20 that are still modules go through it today): install, activate, deactivate, reactivate, reinstall, settings and preferences round trips, their hooks, events and gameplay changes, and all 24 active together (Resurrection's `BUNDLED-MODULE-CERTIFICATION.md`, 24 PASS, Phase 3; removed in maintenance task 39, it is in this repository's history). `contracts` and `villages` go through the same certification test (`tests/unit/ModuleCertificationTest.php`, all 22 modules that are left active together).
- A fresh install activates the 19 of 1.1.2's 23 recommended modules that are still modules, and `contracts`, 20 of the 22. `game_fivesix` and `villages`, the two bundled modules that are not on that list, are installed and inactive (`villages` changes how the whole game plays, so a host switches it on on purpose); `--modules=none` installs all 22 inactive (Resurrection's `PHASE4-TASK1B-FRESH-INSTALL-20261029.md`, removed in task 39).
- Bundled and compatible modules install: the Modules page installs a module only if it is in `resurrection_bundled_modules()`, or it is on the compatible module list and its files are exactly a listed version's (`resurrection_module_admitted()`, below); any other installed module may only be deactivated. Every operation of the Modules page is a POST with CSRF and a one-use intent, and dependencies and activation are enforced (Resurrection's `MODULE-MANAGER-AUTHORITY-20261017.md`, removed in task 39).
- Module code is trusted PHP: it runs with the game's full rights over the database and the server. The certification covers these 23 only.
- The code that existed only for the Dark Horse Tavern, its three games and Cedrik's Potions is in those modules' own
  files, `modules/<name>/` (maintenance task 170, issue #281, `MAINT170-20261231.md`): the core runs with any of them
  uninstalled, installed but off, or on. A module answers its own event chance with `<module>_eventchance()` and declares
  the buffs it checks exactly with `exact_buffs`.
- The game's own code names no module (maintenance task 169, issue #281). What the game once kept as a list of bundled
  modules, a module now declares in its own `_getmoduleinfo()`: the forest event that must be secured, the rules between
  its settings, the stored numbers the new day checks, the preferences a reset keeps, and the scenes of its pages. The
  game checks each declaration before it uses it, so a module can add a guard for itself but cannot weaken one the game
  keeps, and a module that is not installed adds nothing. The keys are described in `MODULE-AUTHOR-GUIDE.md`, "What a
  module declares to the game", and every bundled module stays bundled.
- Dag's bounty table and the Villages module's road are the module's own too (maintenance task 173, issue #281,
  `MAINT173-20270101.md`). Dag declares the table a game reset empties (`reset_tables`); the Villages module declares the type
  of fight it leaves behind (`fight_types`) and the page its travel events run on (`event_links`, with
  `villages_eventlink()`), and each says in its own file what its uninstall step does (`<module>_uninstalllosses()`). The
  game names neither module in those places.

## Other modules

Resurrection certified the 24 and added no other module up to its `1.1.0` release. This modified version added the daily
contracts (task 115) on my decision in issue #39, and the Villages module (task 118) on my decision in issue #173.
Other modules install from the compatible module list (below).

Nothing is imported from the separate module archive (`PROVENANCE.md`, "Module archive") just to raise the module
count. A module from it comes in as a converted, tested module on the compatible list, and I do not import advertising,
mightyblogs, charrestore, TopWebGames or payment modules, remote integrations or developer utilities. The Villages
module is not the archive's Cities module. I wrote it for this game and it carries no code or text of Cities, though it
credits the ideas to Cities and `cityprefs` and their authors (below). The original Cities module (`cities`) and its
companion `cityprefs` may go on the compatible module list like any other module ("Cities, cityprefs and the Villages
module", below).

A host may change their own copy under the license (`LICENSE.txt`). A module added to a copy that way has had none of the review below; whoever adds it takes that on.

## Compatible modules (this repository, maintenance task 26)

This repository, Dragonsys/lotgd-resurrection-enhanced, is a modified version (`README.md`). Since maintenance task 26 (2026-12-07, `docs/MAINT26-20261207.md`) its Modules page also installs the modules on its compatible module list, which ships with the game in `lib/compatible-modules.json` (since maintenance task 53; before it, `lib/compatible_modules.php`). None of them is bundled, none is certified the way the bundled modules are, and none is added to a release of Resurrection.

- **What is on the list.** The modules of Dragonsys/lotgd-modules that its index (`docs/README.md` there) marks as converted and tested for Resurrection, and that are not bundled. There are 287 at its commit `883cc46` (copied at the `1.9.0` release), with their earlier tested versions, 495 versions in all. The copy at `a822154` for `1.8.0` (maintenance task 135) held 352 modules and 592 versions, the one at `abc0e28` for `1.7.0` (task 101) held 359, the one at `b30b97e` for `1.6.1` (task 81) and the one at `6552ad9` for `1.6.0` (task 70) came before it, and the first was at `cac09ca` (task 53). Between `1.8.0`'s copy and this one 1 module was added and 66 left the list. Between `1.7.0`'s copy and `1.8.0`'s, 106 were added and 113 left, because Dragonsys/lotgd-modules marked low-value modules Not Planned and took their conversions off the list. Each is listed as the version it was tested at, with the commit, the oldest version of this game it works with (`min_game`), and the SHA-256 of every PHP file it ships, by its path in the game folder (`modules/<name>.php`, `modules/lib/...`, `modules/<name>/...`; line ends read as LF).
- **The check.** Before a module that is not bundled is listed as installable, installed, activated, reinstalled or uninstalled, `resurrection_module_compatible()` (`lib/module_compatibility.php`) reads its files, without loading them, and admits it only when every file of one listed version is there with its listed hash. A module that is not on the list shows "Not a bundled module, and not on the compatible module list"; one whose files differ from every listed version, even at the same version number, shows that its files are not those of the tested version, and neither is loaded. Installing also checks that the version the loaded module declares is the listed one.
- **Making the list.** Since maintenance task 53 the list belongs to Dragonsys/lotgd-modules. It is rebuilt there, as `compatible-modules.json`, each time modules are marked tested. A version already listed stays while its module is still tested, so an earlier tested version can still be installed, and a module marked Not Planned there leaves the list. This game takes a copy only when a release is made: `scripts/update-compatible-modules.py <commit>` copies the file from that lotgd-modules commit, byte for byte, after the game's own check accepts it, and records the commit and the file's SHA-256 in `lib/compatible-modules.lock`. `--check` verifies the copy against its lock. Since maintenance task 57 (issue #20) a host may also let daily maintenance download the newest list (off by default; since maintenance task 124 a top administrator can also press Download the list now on Game Settings; `docs/HOST-GUIDE.md`, section 9, "The compatible module list's download"). lotgd-modules signs each list it publishes (Ed25519, `compatible-modules.json.sig`) and the game verifies it against the public key it ships. Since maintenance task 161 (issue #21) it publishes a second list for games from 2.0.0 on, `compatible-modules-2.json` (format 2, with its own `.sig`), while the first stays for 1.9.x: each entry of the new one also says where the module came from (`from`, `enhanced` or `converted`), and an enhanced module's gives its zip (`zip`, a path and a SHA-256). Each file's signature is made over a line that names the file and then the file's bytes, so one never verifies for the other, and the game downloads the new one. A list that verifies and passes every rule below can only add versions to the list this release carries, never remove or change one.
- **The game's check of the list.** The list is data, never code. `resurrection_compatible_list_parse()` refuses the whole file if it breaks any rule of its format (format 1 or 2; module names; each entry its version, a 40-hex commit, a SemVer `min_game` and its files, each under `modules/` with a 64-hex SHA-256 and listed for one module only, and nothing more in format 1 while in format 2 a `from` of `enhanced` or `converted`, and a `zip` only on an enhanced entry, exactly `enhanced/<module>/<module>.zip` with a lowercase 64-hex SHA-256; no bundled module; another format number is refused); a refused or missing list lets only the bundled modules install. An entry whose `min_game` is newer than the game is left out.
- **Enhanced modules can be downloaded.** The modules Dragonsys/lotgd-modules has enhanced for this game, in its `enhanced/` folder, are on the list like any other, and since maintenance task 161 a host may let the Modules page fetch them (`docs/HOST-GUIDE.md`, section 9, "Downloading enhanced modules"; off by default). Only an enhanced entry with a zip can be fetched, and no converted module can: those are still uploaded by the host. The game checks the zip's SHA-256 against the list, unpacks it by strict rules (only `modules/` and `assets/<module>/`, every PHP file one the list names with its hash), runs nothing in it, and leaves the install to the administrator, who installs it as any compatible module. Updates to an installed enhanced module are offered the same way, and only over files that are a version the list has tested.
- **What it is not.** The check proves the files are the ones that were tested; it is not a sandbox, and a compatible module is trusted PHP with the game's full rights, as every module is. Once installed and active, a module runs on every request without its files being checked again: a file changed after that runs as changed, until the module is deactivated (it then cannot be activated again until its files match).

## Cities, cityprefs and the Villages module (issues #70 and #173)

I decided on 2026-12-15 that the Cities module (`cities`) and `cityprefs` may go on the compatible module list. Until
then this policy ruled the Cities module out (it said it was never imported), because only Cities makes a race module's
village a place players can travel to, and the game had not certified its modules with it. Maintenance task 98
(`docs/MAINT98-20261215.md`) changed the policy's text; no code refused these modules.

- **How they are admitted.** As any module that is not bundled is. They go on the list when Dragonsys/lotgd-modules has
  converted and tested them, each as a listed version with the SHA-256 of every file, and a host installs them from
  the list on the Modules page. They are not in a release's package and not certified the way the bundled modules
  are. Converting them, and Dwellings (which needs `cityprefs`), is work in Dragonsys/lotgd-modules, not in this game.
  They are not on the list copied at `1.9.0` (`883cc46`), so the Modules page does not install them.
- **What stays excluded.** Archive-only modules that nobody has converted and tested. The list's rules, the bundled
  registry and the Modules page's refusals are unchanged.
- **The game's own work.** Four issues in the milestone for `1.8.0` made the game ready for Cities: #71 certified the
  bundled modules with Cities active (maintenance task 107, `docs/MAINT107-20261216.md`), #72 checked the core game
  behaviour Cities relies on (per-city village text, travel events; task 106, `docs/MAINT106-20261216.md`), #73 checked
  the core game behaviour Dwellings relies on (task 104, `docs/MAINT104-20261216.md`) and #74 added races beyond the
  four bundled ones (task 105, `docs/MAINT105-20261216.md`). Those tasks were run against a converted copy of Cities.
  Since task 118 the game's own places come from the Villages module, below: the race modules and the core look for
  `runmodule.php?module=villages`, and the secured travel events run only under the Villages module's road address
  (`lib/event_security.php`). So a host cannot rely on the bundled modules with the original Cities module on: they do
  not make their villages places for it. The fixes of tasks 104, 105 and 106 that are not about a village address (the
  sign-out, the `delete_character` hook, races beyond the four, the get-ready page's village hooks) hold with either
  module ([`HOST-GUIDE.md`](HOST-GUIDE.md), "Before you turn Cities on").
- **The Villages module (issue #173, maintenance task 118).** The game ships its own module for the same job,
  `villages`, written for this game from the behavior of Cities and sharing no code or text with it
  (`docs/MAINT118-20261219.md`). It is bundled and installed, but off until a host switches it on, so that a game that
  does not want several villages stays as it was. It does not change this section's rules for the original Cities
  module. That one still has to come from the compatible list, and it must not be active together with the Villages
  module, because both answer the `travel` hook and the village texts. The upgrade to the release that adds the
  Villages module carries a game's Cities settings over and, where Cities was on, switches Cities off and the Villages
  module on (upgrade step `0020-villages-module`). The race modules and the other bundled modules answer the Villages
  module's address, `runmodule.php?module=villages`, and test for it with `is_module_active('villages')`.

  Since maintenance task 122 (issue #183, `docs/MAINT122-20261220.md`, upgrade step `0022-race-villages`) the four race
  villages are in its Village Editor while their race modules are on. Since maintenance task 141 (issue #214,
  `docs/MAINT141-20261222.md`) the race modules register them with the Villages module's `villages-register` hook and
  the Villages module makes them places, as it does for any module's village. A place a module adds without
  registering it is no place while the Villages module is on.
  **Credit for the ideas (issue #178, maintenance task 119, my decision of 2026-12-20).** The Villages module takes its
  ideas, not its code or text, from two modules of 1.1.2's archive: "Multiple Cities" (`cities`) by Eric Stevens and
  "City Preferences Addon" (`cityprefs`) by Sixf00t4. I give the credit here and in the other documents named in
  `docs/MAINT119-20261220.md`, not in the module's own files or pages. It stays a clean-room rewrite: that credit does
  not make it a port or a derivative of those modules, and none of their code or text is in it.

## What admitting a module would take

For the record, and for anyone reviewing a module for their own copy. File presence in the historical archive is not Resurrection support: the archive preserves historical material, and Resurrection curates an implementation. Review the module for provenance, licensing, author attribution, dependencies, runtime compatibility, database behavior, security, gameplay behavior and fit with the release, with every support file and asset, never the entrypoint alone. Then certify it as the bundled modules were, register it and meet the rules of the author guide ([`MODULE-AUTHOR-GUIDE.md`](MODULE-AUTHOR-GUIDE.md), section 9), and record every behavior it adds or changes in [`CHANGES-FROM-1.1.2.md`](CHANGES-FROM-1.1.2.md).

## History (as recorded)

The policy as it stood before Phase 3 certified the 24 and before the finish line, kept as written below. Its lab (APPROVED FOR CHARACTERIZATION) was never run: the project read 1.1.2's behavior from the source at the historical tag (`CHARACTERIZATION-PLAN.md` was the plan: one of Resurrection's records, removed in maintenance task 39; it is in this repository's history).

How to write or port a module to the rules every page follows now (hooks, presentation, the Content Security Policy, the entry guard, POST and CSRF, secrets, SQL, versions and upgrades) is in [`MODULE-AUTHOR-GUIDE.md`](MODULE-AUTHOR-GUIDE.md). This policy decides which modules ship.

File presence in the historical archive is not Resurrection support. The archive preserves historical material; Resurrection curates an implementation.

Review every proposed module for provenance, licensing, author attribution, dependencies, runtime compatibility, database behavior, security, gameplay behavior and fit with release goals. Include support files and assets. Never clear a module based on its entrypoint alone.

### Status vocabulary

Use a set of explicit review states because a module may need more than one kind of work:

- HISTORICAL: preserved reference, no support claim.
- UNDER REVIEW: evaluation in progress.
- APPROVED FOR CHARACTERIZATION: permitted only in the isolated synthetic lab.
- COMPATIBILITY WORK REQUIRED: runtime/API/schema changes needed.
- SECURITY WORK REQUIRED: unsafe boundaries unresolved.
- RIGHTS REVIEW REQUIRED: license/provenance questions unresolved.
- DEFERRED: outside the current milestone.
- APPROVED FOR RESURRECTION: a specific version has completed rights, behavior, compatibility and security gates.
- RETIRED / OBSOLETE INTEGRATION: retained historically but not part of current product scope.

Lab approval does not imply public-hosting or release approval. Record tested core/module versions, required assets/tables, result evidence and remaining work. Activation requires separate deliberate selection.

### Foundation scope

Only the 24 entrypoints and 13 supporting module files already in the exact core are present. The initial representative candidates are listed in `tests/characterization/module-set.json`. Most remain historical-only; lab observations must identify which were actually installed/activated/exercised.

Do not import advertising, mightyblogs, charrestore, TopWebGames, payment modules, remote integrations or developer utilities from the separate archive just to increase module coverage.

### Confirmed mismatch

Archived `icecaravan` requires `icetown >= 1.3`, but archived `icetown` reports `1.0`. Do not change its version string to satisfy the dependency checker. Investigate original revision, required API and behavior. Neither module is admitted in this foundation.

### Modern engineering phase

The same 24 bundled entrypoints remain (since maintenance task 168 two of them, `sethsong` and `lovers`, are the inn's own code, not modules). Phase 3 certified all 24: install, activate, deactivate, reactivate, reinstall, settings and preferences round trips, their hooks, events and gameplay changes, and all 24 active together (`BUNDLED-MODULE-CERTIFICATION.md`, 24 PASS). Every module manager operation is a POST with CSRF and a one-use intent, only bundled modules install, and dependencies and activation are enforced (`MODULE-MANAGER-AUTHORITY-20261017.md`). A fresh install activates the 23 recommended modules by default (`PHASE4-TASK1B-FRESH-INSTALL-20261029.md`). Module code is still trusted PHP: the certification covers these 24 only, and any other module needs its own admission review under this policy. The archived module set remains outside the project; none is imported.
