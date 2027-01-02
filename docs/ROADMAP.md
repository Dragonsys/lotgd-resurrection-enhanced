# Roadmap

The plan for Legend of the Green Dragon: Enhanced, Dragonsys/lotgd-resurrection-enhanced, a modified version of Legend of
the Green Dragon - Resurrection.

Each task's record in `docs/` holds its evidence. This file holds the plan. When they disagree, the record wins and
this file gets corrected.

## Summary

Resurrection took Legend of the Green Dragon 1.1.2 DragonPrime Edition, a browser role-playing game in PHP from the
mid-2000s, and made it run on today's PHP and databases, for other people to host, with one new interface and original
art. Its last release, `1.1.0` (2026-12-05), is where this version starts. Every change from 1.1.2 is recorded in
`docs/CHANGES-FROM-1.1.2.md`.

Where it stands (2026-12-26): **`1.9.0` is the latest release.** It is the sixth release of Legend of the Green Dragon: Enhanced, a
MINOR release tagged `v1.9.0` on `main` (https://github.com/Dragonsys/lotgd-resurrection-enhanced/releases/tag/v1.9.0),
and it follows `1.8.0` (2026-12-21), `1.7.0` (2026-12-16), `1.6.1` (2026-12-14), `1.6.0` (2026-12-12) and `1.5.0`
(2026-12-08). `dev` is `2.0.0-dev` (maintenance task 159). Each change is a pull request into `dev`, tested on my test
game before it is merged, and `main` gets only releases (`docs/VERSIONING.md`).

The public hosting status, which this version keeps from Resurrection's `1.1.0`, is this: **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the public. **No independent security review** has been done. The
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
  installs a module from the compatible module list, but only when its files are exactly a listed version's, checked
  before it is loaded (`lib/module_compatibility.php`). The list was `lib/compatible_modules.php` until maintenance task
  53 (below) removed it, and it held the 211 tested converted modules of Dragonsys/lotgd-modules at `4dc7453`, each with
  its tested version and the SHA-256 of every PHP file. `scripts/build-compatible-modules.py` built it until then.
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
  of "View PHP Source"; the attribution line and the original credits stay. The game's icon is a green L, generated by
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
  `1.5.0-dev`, and my LAN test game is updated from `dev` after each merge.
- [x] Maintenance task 32: the `1.5.0` release (2026-12-08, `docs/MAINT32-20261208.md`), the first of Resurrection
  Enhanced: its version commit on `release/1.5.0`, merged into `dev`, then `dev` into `main` and tagged `v1.5.0`.
- [x] Maintenance task 33: after the `v1.5.0` tag (2026-12-08, `docs/MAINT33-20261208.md`). The cut recorded (pull
  request #4 merged `dev` into `main` as `5eb036f`, tagged `v1.5.0`), with `dev` made again from `main` and set to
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
  `docs/MAINT39-20261208.md`): the README rewritten for Resurrection Enhanced with new screenshots, the original
  project's build records, its release notes up to `1.1.0` and its release checklist removed (they are in Resurrection's
  repository at `v1.1.0`), and the living documents naming this repository, its version and its process.
- [x] Maintenance task 40: the home page's new layout, the welcome beside a sign-in card (2026-12-08,
  `docs/MAINT40-20261208.md`).
- [x] Maintenance task 41: the pages take the window's full width, and the header reads "Resurrection Enhanced"
  (2026-12-08, `docs/MAINT41-20261208.md`).
- [x] Maintenance task 42: the address bar is shown without the links' `c=` counter (2026-12-08,
  `docs/MAINT42-20261208.md`).
- [x] Maintenance task 43: The Reaper's Ledger on the news page (2026-12-08, `docs/MAINT43-20261208.md`).
- [x] Maintenance task 44: the news page as a newspaper, with upgrade step 0012 (2026-12-08,
  `docs/MAINT44-20261208.md`).
- [x] Maintenance task 45: fewer clicks in the forest (2026-12-09, `docs/MAINT45-20261209.md`).
- [x] Maintenance task 46: GitHub Actions on pushes to `dev` and a SonarQube Cloud scan (2026-12-09,
  `docs/MAINT46-20261209.md`).
- [x] Maintenance task 47: the project on GitHub only; Gitea mirrors it (2026-12-09, `docs/MAINT47-20261209.md`).
- [x] Maintenance task 48: the training's menu shows each link once after a fight with your master (issue #15,
  2026-12-09, `docs/MAINT48-20261209.md`).
- [x] Maintenance task 49: custom art by Dragonsys in `assets/custom/`, batch 1, the 14 training masters (issue #47,
  2026-12-09, `docs/MAINT49-20261209.md`).
- [x] Maintenance task 50: custom art batch 2, the race portraits, the creature fallbacks and the scene banners (issue
  #47, 2026-12-09, `docs/MAINT50-20261209.md`).
- [x] Maintenance task 51: custom art batch 3, every creature and the Green Dragon (issue #47, 2026-12-12,
  `docs/MAINT51-20261212.md`).
- [x] Maintenance task 52: every irreversible spend is behind a one-time token (issue #31, 2026-12-09,
  `docs/MAINT52-20261209.md`).
- [x] Maintenance task 54: a player with no kept page gets the corrupted-navs page, not a fatal error (issue #54,
  2026-12-10, `docs/MAINT54-20261210.md`).
- [x] Maintenance task 55: an event started by a staff trigger no longer leaves the place's Refresh refused (issue #55,
  2026-12-10, `docs/MAINT55-20261210.md`).
- [x] Maintenance task 56: PHP 8.6 supported and tested (issue #57, 2026-12-10, `docs/MAINT56-20261210.md`).
- [x] Maintenance task 57: the compatible module list can be updated from GitHub, signed, off by default (issue #20,
  2026-12-10, `docs/MAINT57-20261210.md`).
- [x] Maintenance task 58: setup checks the database server's version (issue #60, 2026-12-10,
  `docs/MAINT58-20261210.md`).
- [x] Maintenance task 59: the Dark Horse Tavern lets you leave in one click (issue #19, 2026-12-10,
  `docs/MAINT59-20261210.md`).
- [x] Maintenance task 60: the weapon and armor shops mark the upgrades within reach (issue #24, 2026-12-10,
  `docs/MAINT60-20261210.md`).
- [x] Maintenance task 61: the daily maintenance goes on past a module's out-of-date record (issue #65, 2026-12-10,
  `docs/MAINT61-20261210.md`).
- [x] Maintenance task 62: the scene banners show the whole picture (issue #67, 2026-12-11,
  `docs/MAINT62-20261211.md`).
- [x] Maintenance task 63: the shops say how much gold an upgrade is short (issue #25, 2026-12-11,
  `docs/MAINT63-20261211.md`).
- [x] Maintenance task 64: the village and the forest warn before forest fights left are lost (issue #27, 2026-12-11,
  `docs/MAINT64-20261211.md`).
- [x] Maintenance task 65: the graveyard shows a favor meter (issue #26, 2026-12-11, `docs/MAINT65-20261211.md`).
- [x] Maintenance task 66: straight to new mail and new posts (issue #30, 2026-12-11, `docs/MAINT66-20261211.md`).
- [x] Maintenance task 67: a Privacy Policy page of the game's own (issue #18, 2026-12-11, `docs/MAINT67-20261211.md`).
- [x] Maintenance task 68: game pages show the whole scene, with blurred sides (issue #80, 2026-12-12,
  `docs/MAINT68-20261212.md`).
- [x] Maintenance task 69: the release cut workflow makes Resurrection Enhanced's releases (issue #16, 2026-12-12,
  `docs/MAINT69-20261212.md`).
- [x] Maintenance task 70: the `1.6.0` release (2026-12-12, `docs/MAINT70-20261212.md`), the second of
  Resurrection Enhanced: its version commit, the documents reviewed against it (issue #45), the compatible module
  list from lotgd-modules, then `dev` into `main`, tagged `v1.6.0` by the release cut workflow.
- [x] Maintenance task 71: after the `v1.6.0` tag (2026-12-12, `docs/MAINT71-20261212.md`): the cut recorded (pull
  request #86 merged `dev` into `main` as `420b3ca`, tagged `v1.6.0`), with `dev` made again from `main` and set to
  `1.6.1-dev`.
- [x] Maintenance task 72: CI drops the leg of PHP 8.4 with MariaDB 11.4 (issue #88, 2026-12-12,
  `docs/MAINT72-20261212.md`).
- [x] Maintenance task 73: web maintenance answers OK to a correct secret in a flood (issue #91, 2026-12-12,
  `docs/MAINT73-20261212.md`).
- [x] Maintenance task 74: the web install runs in parts and continues after a stop (issue #101, 2026-12-13,
  `docs/MAINT74-20261213.md`).
- [x] Maintenance task 75: the staff row's first link opens the Grotto (issue #93, 2026-12-13,
  `docs/MAINT75-20261213.md`).
- [x] Maintenance task 76: each race and specialty button sits under its own description (issue #104, 2026-12-13,
  `docs/MAINT76-20261213.md`).
- [x] Maintenance task 77: sign-up asks for an email only when the game does, and a refused sign-up says what to fix
  (issue #108, 2026-12-13, `docs/MAINT77-20261213.md`).
- [x] Maintenance task 78: a button's text is always the button's colour (issue #109, 2026-12-13,
  `docs/MAINT78-20261213.md`).
- [x] Maintenance task 79: after a torment the next search and the way back are in the menu (issue #107, 2026-12-13,
  `docs/MAINT79-20261213.md`).
- [x] Maintenance task 80: a failed database connection says why (issue #100, 2026-12-13,
  `docs/MAINT80-20261213.md`).
- [x] Maintenance task 81: the `1.6.1` release (2026-12-14, `docs/MAINT81-20261214.md`), a PATCH release of the fixes
  of tasks 72 to 80: its version commit, the documents reviewed against it (issue #116), the compatible module list
  from lotgd-modules, then `dev` into `main`, tagged `v1.6.1` by the release cut workflow.
- [x] Maintenance task 82: after the `v1.6.1` tag (2026-12-14, `docs/MAINT82-20261214.md`): the cut recorded (pull
  request #118 merged `dev` into `main` as `59676eb`, tagged `v1.6.1`), with `dev` made again from `main` and set to
  `1.6.2-dev`.
- [x] Maintenance task 83: every living document read in full against `1.6.1` and what was stale fixed (2026-12-14,
  `docs/MAINT83-20261214.md`, issue #121).
- [x] Maintenance task 84: `dev` to `1.7.0-dev`, the next release being `1.7.0` (2026-12-14, `docs/MAINT84-20261214.md`,
  issue #123).
- [x] Maintenance task 85: a dead player's favor bar in place of Experience, in the character panel and the phone header
  (2026-12-14, `docs/MAINT85-20261214.md`, issue #98).
- [x] Maintenance task 86: the stats as rows like Weapon, Armor and Mount, not tiles (2026-12-14,
  `docs/MAINT86-20261214.md`, issue #94).
- [x] Maintenance task 87: the Superuser menu on every game page, from one helper (2026-12-14,
  `docs/MAINT87-20261214.md`, issue #96).
- [x] Maintenance task 88: forest events with fewer long dry streaks, a per-player count and a rising chance, upgrade
  step 0015 (2026-12-14, `docs/MAINT88-20261214.md`, issue #36).
- [x] Maintenance task 89: a new account signs the player in, through the sign-in's own path shared with `login.php`
  (2026-12-14, `docs/MAINT89-20261214.md`, issue #105).
- [x] Maintenance task 90: automatic fighting stops below a health floor the player sets in Preferences, checked per
  round in `battle.php` (2026-12-14, `docs/MAINT90-20261214.md`, issue #32).
- [x] Maintenance task 91: the character panel totals what the active buffs add up to (combined attack, defense and
  damage modifiers, the enemy's, life drain, damage shield, regeneration, minions, invulnerability, with the rounds
  left) in rows under the buff list (2026-12-14, `docs/MAINT91-20261214.md`, issue #28).
- [x] Maintenance task 92: a female portrait for each race and a female shade, shown by the account's sex and life,
  with the race's portrait as the fallback (2026-12-14, `docs/MAINT92-20261214.md`, issue #106).
- [x] Maintenance task 93: the battle log folds runs of three or more ordinary rounds (plain hits, misses, ripostes)
  into one summary line the player can open, with a preference to turn it off (2026-12-15,
  `docs/MAINT93-20261215.md`, issue #34).
- [x] Maintenance task 94: one summary screen after a death, from every death path (the forest, the Dragon, a player
  attack won or lost, the gold mine and the glowing stream). It shows who killed the player, where, the gold and
  experience lost and the buffs that end, on the death page, once on a killed-away player's next sign-in and in the
  Shades. It keeps one per-player record and needs no upgrade step (2026-12-15, `docs/MAINT94-20261215.md`, issue #29).
- [x] Maintenance task 95: one stop to get ready before the forest, `getready.php` in the village: heal to full,
  deposit the gold carried (or keep some) in one confirmation, and the shops' better items marked as the shops mark
  them (2026-12-15, `docs/MAINT95-20261215.md`, issue #33).
- [x] Maintenance task 96: a player killed by another player now has no hit points left, so they stay dead (in the
  Shades) until the new day instead of being alive again on their first page (2026-12-15,
  `docs/MAINT96-20261215.md`, issue #135).
- [x] Maintenance task 97: the dragon kill chronicle: one row for each Dragon kill (date, game days, forest fights,
  deaths, biggest hit, gold gained) in its own table, shown on the bio and in the Hall of Fame; counts kept per run in
  one player preference; upgrade step `0016-dragon-chronicle` (2026-12-15, `docs/MAINT97-20261215.md`, issue #43).
- [x] Maintenance task 98: the Cities module and `cityprefs` may go on the compatible module list (a host installs them
  from it): the module policy and the author guide say so, and the host guide has "Before you turn
  Cities on". Documents only; the game-side work is issues #71 to #74 (2026-12-15, `docs/MAINT98-20261215.md`,
  issue #70).
- [x] Maintenance task 99: mail, the Message of the Day, Petition for Help with its F.A.Q., the Translator Tool and the
  User Editor's last page hit open inside the game with a way back (Return to the game, the Village, the Forest or the
  Shades; Login Page signed out), not in a pop-up window; no upgrade step (2026-12-15, `docs/MAINT99-20261215.md`,
  issue #97).
- [x] Maintenance task 100: the staff menu's keys are the same on every staff page: the menu's keys are held before the
  page's own links are built, so no page's link takes an entry's key (2026-12-15, `docs/MAINT100-20261215.md`,
  issue #142).
- [x] Maintenance task 101: the `1.7.0` release (2026-12-15, `docs/MAINT101-20261215.md`, issue #145), a MINOR release
  of the changes of tasks 84 to 102 with two upgrade steps (0015 and 0016): its version commit, the documents read in
  full against it, the compatible module list from lotgd-modules, then `dev` into `main`, tagged `v1.7.0` by the
  release cut workflow.
- [x] Maintenance task 102: a stat row's label in the side panel (Damage shield in the Buffs card) keeps its natural
  width and never breaks inside a word; the value takes the rest of the row; no upgrade step (2026-12-16,
  `docs/MAINT102-20261216.md`, issue #146).
- [x] Maintenance task 103: after the `v1.7.0` tag (2026-12-16, `docs/MAINT103-20261216.md`, issue #151): the cut
  recorded (pull request #149 merged `dev` into `main` as `0712bd9`, tagged `v1.7.0`), with `dev` made again from
  `main` and set to `1.8.0-dev`, the next release being `1.8.0`.
- [x] Maintenance task 104: the core behavior Dwellings relies on (2026-12-16, `docs/MAINT104-20261216.md`, issue #73):
  Go to Sleep no longer ends in a server error and the player comes back to the dwelling; the `delete_character` hook
  gets the character's `login` and `name`; commentary sections named while the game runs and mail to an offline
  player already worked; no upgrade step.
- [x] Maintenance task 105: races beyond the four bundled ones (2026-12-16, `docs/MAINT105-20261216.md`, issue #74): a
  race module that names its races (`racenames`) is offered on the race page for a new character and after a Dragon
  Kill, its held-back races cannot be forced, the new day accepts its races, a player whose race module is off or gone
  chooses again, a module may supply a validated portrait (`raceportrait`), a race with a village works without
  Cities, and the module author guide says what a race module must do; no upgrade step.
- [x] Maintenance task 106: the core behavior Cities relies on (2026-12-16, `docs/MAINT106-20261216.md`, issue #72): the
  secured travel events run under Cities' address (a developer's list included), the get-ready page offers only what
  the village does, a travel fight left stored no longer closes the forest or Ramius; per-city village text, the new
  day's reset and a forest death on the road already worked; no upgrade step.
- [x] Maintenance task 107: the bundled modules certified with Cities active (2026-12-16, `docs/MAINT107-20261216.md`,
  issue #71): the race villages' text and newest player (a gone account, none yet), the Dark Horse Tavern's way back on
  Cities' road, the Human module's mounts when its village is removed or renamed; the villages' places, the editors'
  places, the travel chances and the 24 modules' lifecycle with Cities on already worked; no upgrade step.
- [x] Maintenance task 108: a player's choices remembered across Dragon kills (2026-12-16, `docs/MAINT108-20261216.md`,
  issue #37): the race and the specialty the kill resets are listed first, marked "Your last choice", on the new day's
  pages (a Preferences choice turns it off); the mount and the fight preferences are kept by the kill already; no
  upgrade step.
- [x] Maintenance task 109: the dragon's cave shows its own two buttons (2026-12-17, `docs/MAINT109-20261217.md`, issue
  #158): Enter the cave and Run away like a baby replace the forest's searches under the cave's text and in its menu;
  the other forest pages keep their searches; no upgrade step.
- [x] Maintenance task 110: 20 more scenes, in code (2026-12-17, `docs/MAINT110-20261217.md`, issue #95): the
  graveyard's mausoleum and ritual, the Veteran's Club, the inn's room and bar, the seance, a clan's hall, the news, the
  Hall of Fame, the mail, the warriors list, eight modules' pages and the four race villages choose their own scene
  by op, state, module or page. A scene shows when its file is in `assets/custom/scenes/` (the 20 images are there, and
  seven more went with tasks 115 and 118), and otherwise the page keeps its earlier scene. The Dark Horse Tavern in the
  forest shows its own scene on every page, and a tavern record that cannot be read is cleared when the player leaves
  or asks (a follow-up after the test-site review). No upgrade step.
- [x] Maintenance task 111: a module's own scene banner (2026-12-17, `docs/MAINT111-20261217.md`, issue #162): the
  `scene` hook may set `file` to a banner in the module's own `assets/<module>/` folder (WebP or PNG, 400 KB, 600 to
  2400 by 200 to 800 pixels, 2.5:1 to 3.5:1, no link), shown before any other scene with a versioned URL; a bad file
  shows the scene the page would show without it; no upgrade step.
- [x] Maintenance task 112: each forest search has its own odds (2026-12-18, `docs/MAINT112-20261218.md`, issue #35):
  twelve Game Settings, three for each of slumming, the ordinary search, thrillseeking and searching suicidally (the
  gold and experience bonus, the gem chance, the change to the forest event chance), kept with the fight so the win
  reads them; the defaults are 1.1.2's play; upgrade step `0017-forest-search-odds`.
- [x] Maintenance task 113: bounties collected at Dag's, a notoriety score and a bounty board (2026-12-18,
  `docs/MAINT113-20261218.md`, issue #40): a PvP win marks the loser's open bounties won (status 2) and pays nothing,
  the player collects them at Dag Durnick's table with a one-use form, which fires the new `bountyclaimed` hook. Each
  player has a notoriety score and an inn attack count (the Dragon kill resets them), and a board shows Most wanted,
  Most notorious, Inn attackers and Gold hoarders (gold in hand, in bands). Dag Durnick Bounties is now 1.4, with no
  core upgrade step.
- [x] Maintenance task 114: an upgrade from `setup.php` needs a sign-in, not a token file (2026-12-18,
  `docs/MAINT114-20261218.md`, issue #166): while the database is behind, a top administrator's login and password
  typed on the page and the backup box run the upgrade, with the failure limit (10 in 15 minutes, `faillog`), the
  HTTPS rule and the CSRF token as before; a first install still needs the token file; no upgrade step.
- [x] Maintenance task 115: the daily contracts, a new bundled module (2026-12-18, `docs/MAINT115-20261218.md`,
  issue #39):
  each new day a player is given a few goals from a pool (win forest fights, a thrillseeking or a suicidal fight, find
  a forest event, deposit gold, win a PvP fight, collect a bounty at Dag's), counted through the hooks and collected
  one by one at a village board (with a banner of its own, `contracts`) for gold and experience by level, with a bonus
  gem for the whole day. The module's author is Eric Baugh. It brings the new hooks `forestwin`, `forestevent` and
  `bankdeposit`, and it is installed and on after an install and an upgrade (step `0018-daily-contracts-module`).
- [x] Maintenance task 116: the stats panel no longer stops a page when the player's mount is not loaded (2026-12-18,
  `docs/MAINT116-20261218.md`, issue #169): the Mount row is added only when the mount is loaded, so the "Down for
  Maintenance" page works for a player with a mount and a deleted mount row no longer stops a page; the maintenance
  page loads the mount; no upgrade step.
- [x] Maintenance task 117: the staff game reset (2026-12-18, `docs/MAINT117-20261218.md`, issue #99): a top
  administrator starts a new season (the players stay; clans kept or deleted) or a new game (the player accounts go)
  from Staff home, Game, Reset game, with the administrator's password and the typed word RESET, in one transaction
  with the game down for maintenance. A record of each ended season is kept under Hall of Fame, Past seasons. The task
  adds the `game-reset` module hook and upgrade step `0019-season-summaries`.
- [x] Maintenance task 118: the Villages module (2026-12-19, `docs/MAINT118-20261219.md`, issue #173): the Cities
  module's job as a bundled module written again from its behaviour (villages with their own texts and blocks, roads,
  a home village, free journeys and forest fights, a safe and a dangerous road, ambushes, the village editor, the
  carry-over of Cities' settings), the module policy rewritten, and the roads made POSTs with a one-use token, so
  nobody sets the danger or travels free; upgrade step `0020-villages-module`.
- [x] Maintenance task 119: the documents credit the Villages module's ideas to the Cities modules' authors
  (2026-12-20, `docs/MAINT119-20261220.md`, issue #178): Eric Stevens ("Multiple Cities") and Sixf00t4 ("City
  Preferences Addon"); no code or text was taken; documents only, no code or upgrade step.
- [x] Maintenance task 120: the road fight's auto-rounds test made steady (2026-12-20, `docs/MAINT120-20261220.md`,
  issue #181): it counts the fight log's rounds instead of leaning on the log's fold; test only.
- [x] Maintenance task 121: modules add their own F.A.Q. entries (2026-12-20, `docs/MAINT121-20261220.md`, issue
  #176): the `faq-entries` hook takes plain data (title, text, group, order), the game checks it, sorts it into its
  groups and shows it on one more F.A.Q. page; a Game Settings switch hides it; the Villages and Contracts modules
  add their own; no upgrade step.
- [x] Maintenance task 122: the race villages in the Village Editor (2026-12-20, `docs/MAINT122-20261220.md`, issue #183):
  Romar, Qexelcrag, Glorfindal and Glukmoore are rows of the Villages module's list keyed by their race module, edited
  like any village but never renamed, switched off or deleted there; the stables and the mercenary camp can be hidden;
  gone from the editor while the race module is off; upgrade step `0022-race-villages`.
- [x] Maintenance task 123: the Villages module's help on the F.A.Q.'s page of module questions (2026-12-20,
  `docs/MAINT123-20261220.md`, issue #185): its `faq-toc` link never opened (sign-in timeout for a visitor, a bad
  navigation for a player), so the link, the help page and the `faq` op are gone and the help is twelve questions of
  `faq-entries`; Villages 1.2.0; no upgrade step.
- [x] Maintenance task 124: Check for an update now and Download the list now (2026-12-20,
  `docs/MAINT124-20261220.md`, issue #187): two buttons in Game Settings' Updates section run the release check and
  the compatible list's download at once, with the daily run's code and checks and whatever the daily switch says; a
  one-use POST for a top administrator, refused for a minute after the last run and while daily maintenance runs, one
  game log line each; no upgrade step.
- [x] Maintenance task 125: a module can have its own F.A.Q. page (2026-12-20, `docs/MAINT125-20261220.md`, issue #189):
  the `faq-entries` answer may add `page` and `pagetitle`; the page is `petition.php?op=faqmodules&module=<name>`, linked
  from the contents, with a table of contents on every page of questions; 50 questions on an own page; Villages 1.3.0
  has its own page; no upgrade step.
- [x] Maintenance task 126: the Contracts module's F.A.Q. questions are on a page of their own (2026-12-20,
  `docs/MAINT126-20261220.md`, issue #192): Contracts 1.2 asks for it through task 125's `page` and `pagetitle`; no module is
  left on the shared page, so its contents link is absent for now; no upgrade step.
- [x] Maintenance task 127: the contributing guide on how to write a good issue and feature request (2026-12-20,
  `docs/MAINT127-20261220.md`, issue #193): what to search first, the bug report's list, the feature request's list,
  what never to post, an example of each, and what I do with an issue; documents only, no code or upgrade step.
- [x] Maintenance task 128: the account verification test made steady across a game day's turn (2026-12-21,
  `docs/MAINT128-20261220.md`, issue #196): the class pins the game clock (`tests/tooling/game_clock.py`) and puts it
  back, so a new day that begins during the run no longer replaces a page it follows; test only.
- [x] Maintenance task 129: SonarQube clean-up, batch A, arguments a function never reads (2026-12-20,
  `docs/MAINT129-20261220.md`, Part of #198 (batch A)): the 38 `php:S930` findings, 35 `rawoutput(..., true)` calls, one
  `full_sanitize()`, `motd_poll_form()` and `crazyaudrey_baskets()`; no behavior change, no upgrade step.
- [x] Maintenance task 130: small Sonar findings without a behavior change (2026-12-21, `docs/MAINT130-20261221.md`,
  part of #198, batch B): dead code in `bell_rand.php`, `pvpsupport.php` and `datacache.php`, `Number.parseInt` in two
  scripts and `session.cookie_httponly` in the local play ini; no behavior or upgrade step.
- [x] Maintenance task 131: four real defects from SonarQube (2026-12-20, `docs/MAINT131-20261220.md`, part of #198,
  batch C): `urltoarray()` reads its own argument, the shown base URL follows the request's HTTPS, and the Lovers
  and Seth the Bard's Songs installs drop the legacy field from the session; Lovers 1.1, Seth 1.2; no core upgrade
  step.
- [x] Maintenance task 132: the tooling scripts' SonarQube findings (2026-12-21, `docs/MAINT132-20261221.md`,
  issue #198, batch D): `release-upgrade-check.py` refuses a `--release-ref` that starts with `-` (exit 2);
  `build_favicon.py`'s two patterns no longer backtrack (the icons are byte for byte the same);
  `build_creature_portraits.py` writes only inside its output folder; no game change or upgrade step. Part of #198
  (batch D).
- [x] Maintenance task 133: the Game Settings save bar watches the settings form (2026-12-21,
  `docs/MAINT133-20261220.md`, issue #199): the form carries `data-rz-settings-form` and `showform.js` binds to it, not
  to the first form, which since task 124 is the check-now form; no upgrade step.
- [x] Maintenance task 134: every web test steady across a game day's turn (2026-12-21, `docs/MAINT134-20261221.md`,
  issue #209): the web test classes derive from `game_clock.ClockPinned`, which pins the game clock after a class's
  setup and puts it back before its teardown; a check names any class that starts a server without it; test only.
- [x] Maintenance task 135: the `1.8.0` release (2026-12-21, `docs/MAINT135-20261221.md`, issue #213), a MINOR
  release of the changes of tasks 103 to 134 with five upgrade steps (0017 to 0020 and 0022): its version commit, the
  documents read in full against it, the compatible module list from lotgd-modules (352 modules), the screenshots,
  then `dev` into `main`, tagged `v1.8.0` by the release cut workflow.
- [x] Maintenance task 136: after the `v1.8.0` tag (2026-12-21, `docs/MAINT136-20261221.md`, issue #219): the cut
  recorded (pull request #218 merged `dev` into `main` as `7a7ee35`, tagged `v1.8.0`), with `dev` made again from
  `main` and set to `1.9.0-dev`, the next release being `1.9.0`.
- [x] Maintenance task 137: the Game List (2026-12-21, `docs/MAINT137-20261221.md`, issue #163): an administrator can
  list the game on the shared directory at https://games.dragonsys.org. Game, Game list turns it on, takes the
  description, the two player counts as separate choices and the list's address; the game answers
  `/.well-known/game-listing.json` (`game_listing.php`) only while listed, tells the list when it is saved on or off,
  and keeps what the list said; upgrade step 0023; the sample server files route the one address.
- [x] Maintenance task 138: a module's own picture for its own foe (2026-12-21, `docs/MAINT138-20261221.md`, issue
  #212): the `creatureportrait` hook may set `src` to a WebP or PNG its module ships in `assets/<module>/`, and the
  fight page shows it on the foe's card, at the portrait's width and with a versioned address, when it passes the race
  portraits' checks; anything else keeps the type's fallback. No upgrade step.
- [x] Maintenance task 139: a module decides what the stables offer (2026-12-21, `docs/MAINT139-20261221.md`, issue
  #217): the hook `stables-offer` can hide a mount from a player, refuse a purchase with its own words or change the
  price, in the list, on examine, on the purchase screen and in the confirmed purchase (asked once, under lock); a
  trade-in or a sale gives back two-thirds of the price paid, kept as a preference row; no upgrade step.
- [x] Maintenance task 140: images for mounts (2026-12-21, `docs/MAINT140-20261221.md`, issue #216): five generated
  portraits (the three bundled mounts, the Horses category and a neutral one) on the stables' Examine page, in the
  creature portraits' style: a mount's own file, a host's own, a module's (`mountportrait`), its category's, then the
  neutral one; the character panel's Mount row has a category icon (`mount-horses`) like every other row's; no upgrade
  step. The stables' purchase screen is not in this task.
- [x] Maintenance task 141: an API for any module to add a village (2026-12-22, `docs/MAINT141-20261222.md`, issue
  #214): the hook `villages-register` and `villages_register()` let a module add a village with a name, a section, texts,
  the places it keeps open and its road and chat settings; with the Villages module on only a registered village is a
  place, and the Villages module answers the place hooks last; the four race modules register theirs and give up their own
  answers; Villages 1.4.0; no upgrade step.
- [x] Maintenance task 142: a required shared race helper (2026-12-22, `docs/MAINT142-20261222.md`, issue #221):
  `lib/race_helper.php` answers the race hooks for a race module that describes its race as data in `<module>_race()`;
  the four bundled races are written that way, the game offers, sets and keeps only races registered through it, the
  village registers through the Villages API, and a test race built only on the helper gets a race and a village;
  Dwarf 1.3, Elf, Human and Troll 1.2; no upgrade step.
- [x] Maintenance task 143: plainer wording in what I wrote (2026-12-22, `docs/MAINT143-20261222.md`, issue #228). The
  docs, the text players and staff see and the code comments read more plainly now, and "I" replaces "the owner" where
  it meant me. The 1.1.0 and 1.1.2 text, the facts, anything the game stores and the Villages, Contracts and race files
  stay as they were. It lands as two pull requests and needs no upgrade step.
- [x] Maintenance task 144: the new banner in the game header (2026-12-23, `docs/MAINT144-20261223.md`, issue
  #232): `assets/brand/banner.webp` and `banner-2x.webp` replace the text wordmark in the page, pop-up and safe-frame
  headers, 88px tall (72px on a phone), with the game's name as its alt text; no upgrade step.
- [x] Maintenance task 145: plainer wording in the Villages, Contracts and race code (2026-12-23,
  `docs/MAINT145-20261223.md`, part of issue #228): the comments in the Villages module, the race helper, race onboarding
  and the race modules, seven Village Editor messages and the records for tasks 141 and 142 are reworded; the race
  texts players read and everything the game stores stay as they were; no upgrade step.
- [x] Maintenance task 146: the engine's name in the Game List (2026-12-23, `docs/MAINT146-20261223.md`, issue #237):
  the listing now names the engine "Legend of the Green Dragon", fixed in the code, in place of "Legend of the Green
  Dragon - Resurrection Enhanced"; the key `logd` and the project's own name are unchanged; no upgrade step.
- [x] Maintenance task 147: players choose a home village (2026-12-23, `docs/MAINT147-20261223.md`, issue #210): a
  "Make this my home" link in a village a player may choose, the first change after each dragon kill free and any other
  for the gold and gems the host sets, a "Players may settle here" switch in the Village Editor for the villages staff add
  (off by default), and a home the player chose is no longer put back by a race module; Villages 1.5.0, no core upgrade
  step (the module's own install adds the column).
- [x] Maintenance task 148: staff can close the game for maintenance (2026-12-23, `docs/MAINT148-20261223.md`, issue
  #230): Game, Maintenance mode closes the game with the page the upgrade already shows, a 503 and a fixed retry link,
  an optional message, and a reminder for the staff who still get through; replaces the serversuspend module;
  upgrade step 0024 adds the `maintenance_closed` setting.
- [x] Maintenance task 149: scene banners for the Message of the Day and Petition pages (2026-12-23,
  `docs/MAINT149-20261223.md`, issue #241): both pages, the F.A.Q. included, show a banner of their own in place of the
  fallback scene, generated by Dragonsys, and the fallback stays until a file is there; no upgrade step.
- [x] Maintenance task 150: road monsters of their own for the Villages module (2026-12-24,
  `docs/MAINT150-20261224.md`, issue #174): an ambush on a road meets one of thirty monsters that come with the
  module (two for each level from 1 to 15, with the forest creatures' numbers and a picture each) before it falls back
  to a creature of the forest and then the player's double; staff change, add and delete them in the Village Editor;
  Villages 1.6.0, no core upgrade step (the module's own install makes the table and stores the monsters).
- [x] Maintenance task 151: Ironman mode (2026-12-24, `docs/MAINT151-20261224.md`, issue #41): a realm setting (Off,
  Players choose, Everyone) and the days a dead Ironman stays dead (0 is for good); the death holds the character
  against the new day, Ramius and any raising of hitpoints; opt in on sign-up or in Preferences; a new character on the
  same account is the only way out and records the run; a mark in the warrior list and the Hall of Fame, which has an
  Ironman section; module hook `ironman-fallen`; upgrade step 0025 adds the columns, the `ironman_runs` table and the
  two settings.
- [x] Maintenance task 152: no forced master where training is hidden, and a redirect allows its own target (2026-12-25,
  `docs/MAINT152-20261225.md`, issue #244): a truant player away from home with the Villages module on was sent to the
  training yard the village hides from them, refused there and stuck on the corrupted-navs page; the village now keeps
  them on the village page where training is hidden (the master still hunts them down where they can train), the redirect
  allows its own target whatever a module blocks, and a player already stuck gets out; no upgrade step.
- [x] Maintenance task 153: pictures staff upload (2026-12-25, `docs/MAINT153-20261225.md`, issue #223): from the grotto,
  staff who edit creatures, masters, mounts, or users (the Village Editor's road monsters and village banners) upload,
  replace and remove a picture for each; the game re-encodes it as a fresh WebP in `assets/uploads/`, shows it before
  every other picture of the thing, and asks before a replacement or a removal; Villages 1.7.0, no upgrade step.
- [x] Maintenance task 154: Travel no longer refuses a fight that is not its own (2026-12-25,
  `docs/MAINT154-20261225.md`, issue #245): a master's, forest, graveyard, PvP or Dragon fight that waits sends a GET of
  Travel to that fight's page and refuses a journey with a way to it, the village shows the page that owns a waiting
  fight, every Travel refusal has a way back, and an ambush with no journey record can be fought; no upgrade step.
- [x] Maintenance task 155: a better PvP target list (2026-12-25, `docs/MAINT155-20261225.md`, issue #38): the list
  reaches two levels either way, hides players attacked too recently and players with almost no gold (a new `pvpminpurse`
  setting, default 25) unless asked, says how many it hid, never shows another player's gold, and lets a module add a
  column through the `pvplistcolumns` hook; Dag 1.5 shows open bounties with a filter and a sort; upgrade step 0026.
- [x] Maintenance task 156: two realm rule switches (2026-12-26, `docs/MAINT156-20261226.md`, issue #42): a new
  `nointerest` setting turns the bank's interest off for the whole realm (savings and debt stay as they are at a new day
  and in Ramius's resurrection, and the players are told), and a new `resurrectionfavor` setting (10 to 1000, default 100)
  is the favor a resurrection costs everywhere the game says or checks it; both default to the old behavior; upgrade step
  0027.
- [x] Maintenance task 157: the `1.9.0` release (2026-12-26, `docs/MAINT157-20261226.md`, issue #252), a MINOR release
  of the changes of tasks 137 to 156 with five upgrade steps (0023 to 0027): its version commit, the documents read in
  full against it, the compatible module list from lotgd-modules (287 modules), then `dev` into `main`, tagged `v1.9.0`
  by the release cut workflow.
- [x] Maintenance task 158: after the `v1.9.0` tag (2026-12-26, `docs/MAINT158-20261226.md`, issue #255): the cut
  recorded (pull request #254 merged `dev` into `main` as `da50431`, tagged `v1.9.0`), with `dev` made again from
  `main` and set to `1.10.0-dev`, the next release being `1.10.0`.
- [x] Maintenance task 159: `dev` to `2.0.0-dev`, the next release being `2.0.0` (2026-12-26,
  `docs/MAINT159-20261226.md`, issue #257), a MAJOR release in place of the `1.10.0` task 158 set. The `1.10.0`
  milestone on GitHub was removed, and #255 moved to the `1.9.0` milestone.
- [x] Maintenance task 160: the version on a page kept before an upgrade (2026-12-27, `docs/MAINT160-20261227.md`,
  issue #259): the footer and the staff pages showed the old version to a player who signed in after an upgrade,
  because the replayed last page had it written in. The kept copy now holds a marker, filled with the running version.
- [x] Maintenance task 161: downloading enhanced modules from the Modules page (2026-12-27,
  `docs/MAINT161-20261227.md`, issue #21). The game reads the format 2 compatible list (`compatible-modules-2.json`, with its
  own signature), which says where each module came from and gives each enhanced one its zip; with the `module_download`
  setting on (off by default) a press of Download fetches the zip at the listed commit, checks its SHA-256 and unpacks it by
  strict rules, running nothing, and the administrator installs it as usual; installed ones can be updated the same way.
  Upgrade step 0028.
- [x] Maintenance task 162: the game's name (2026-12-29, `docs/MAINT162-20261229.md`, issue #262). The game is "Legend of the Green Dragon: Enhanced"
  in its pages, documents and refusals, and "LoGD: Enhanced" in the footer's version line, the update notice, the release titles
  and the SonarQube project name, in place of "Resurrection Enhanced"; the header banner carries the new name. The
  credit to Resurrection, the code's names, the repository's address and the records of earlier releases keep the old
  name. No upgrade step.
- [x] Maintenance task 163: scene banners (2026-12-29, `docs/MAINT163-20261229.md`, issue #261). Seth's song and the
  lovers' pages have banners of their own, `sethsong`, `violet` and `seth`: a man flirts with Violet and chats with
  Seth, a woman flirts with Seth and gossips with Violet, and the scene follows the player's sex and the page's op, not the
  characters' names. The 49 scene banners that were there are generated again in a softer painted look, 52 in all. No upgrade
  step.
- [x] Maintenance task 164: the game's root folder (2026-12-29, `docs/MAINT164-20261229.md`, issue #102). The 23 staff
  pages answer at `staff/<name>.php`, `common.php` and `battle.php` are in `lib/`, `favicon.png` and `favicon.svg` are
  in `assets/brand/` and `installer.php` is gone, so the top folder holds 43 PHP files. Every page has a `<base href>`
  for the game's folder, and a page's key (the bare file name) and its address (`staff/...`) are kept apart in
  `PageAddress`. Breaking, for `2.0.0`. Upgrade step 0029.
- [x] Maintenance task 165: the wiki page generator (2026-12-29, `docs/MAINT165-20261229.md`, issue #266). `scripts/wiki/`
  builds the LoGD wiki's tables from a fresh install: a page for each of the 288 forest creatures with a level index for
  each level, the weapon and armor tiers, the 14 masters, the mounts, companions, titles and the experience table, with
  their templates and a manifest of the 346 portraits to upload. A separate publish step sends it through the wiki bot.
  Nothing in the game changes. No upgrade step.
- [x] Maintenance task 166: the suicidal search's extra strength (2026-12-30, `docs/MAINT166-20261230.md`, issue #272).
  A misspelt variable (`$extrabuf`, the classic 1.1.2 typo) kept the extra strength from ever reaching foes below level
  14. Foes for levels 1 to 7 now get 1.5 times their strength, as the code meant; levels 8 to 13 stay at 1.25 and level 14
  and up at 1.65. No upgrade step.
- [x] Maintenance task 167: the suicidal search's surprise odds (2026-12-30, `docs/MAINT167-20261230.md`, issue #279).
  The check for a suicidal search in `lib/battle.php` sat inside a branch only slumming and thrillseeking could enter, so
  a suicidal search kept the plain 50/50 chance of the foe striking first (an inherited 1.1.2 slip, found while fixing
  #272). It now gets thrillseeking's odds: the foe strikes first in two fights out of three. No upgrade step.
- [x] Maintenance task 168: Seth's songs and the lovers become part of the inn (2026-12-30, `docs/MAINT168-20261230.md`,
  issue #281). The modules `sethsong` and `lovers` are gone, since the inn depends on them: their pages are
  `inn.php?op=bard`, `op=flirt` and `op=chat`, their nine settings are game settings, and their daily flags are the
  account columns `seenbard` and `seenlover`. The bundled set is 24 modules. Upgrade step `0030-inn-bard-and-lovers`
  carries an existing game's values over and uninstalls the two modules. Gameplay and texts do not change.
- [x] Maintenance task 169: the core names no module (2026-12-30, `docs/MAINT169-20261230.md`, issue #281, part 2). The
  secured forest events, the settings rules, the numbers the new day checks, the preferences a reset keeps and the
  scenes of each module's pages were lists of bundled modules in the game's own code. Each module now declares its part in
  its `_getmoduleinfo()` (`secured_event`, `setting_rules`, `newday_integers`, `keep_prefs` and `art`), and the core reads
  the declarations after checking them, so a third-party module can add a guard but never weaken one. The bundled modules
  declare what the lists held; the game plays the same. No upgrade step.
- [x] Maintenance task 170: the tavern, its games and the potion shop leave the core (2026-12-31,
  `docs/MAINT170-20261231.md`, issue #281, part 3). The Dark Horse Tavern's two `lib` files and state class, the three
  games' classes and Cedrik's Potions' buff class moved into `modules/<name>/`. A module answers its own event chance
  (`_eventchance`) and declares the buffs it checks exactly (`exact_buffs`), so the core runs with any of the five
  uninstalled, off or on. The game plays the same. No upgrade step.
- [x] Maintenance task 171: Mystical Powers is the game's own (2026-12-31, `docs/MAINT171-20261231.md`, issue #281, part 4a).
  It is the default specialty and no module: its skill and uses are the account columns `mysticskill` and `mysticuses`, and
  the game answers its hooks. Dark Arts and Thieving Skills stay bundled modules, and declare their specialty, buffs and
  companions (`specialty`, `exact_buffs`, `exact_companions`), so the core names neither. A player whose specialty module
  is off or gone keeps it until the next Dragon kill. The bundled set is 23 modules. Upgrade step
  `0031-mystical-powers-core` carries an existing game over and uninstalls the module.
- [x] Maintenance task 172: the New Day link for staff with Infinite Days (2026-12-31, `docs/MAINT172-20261231.md`, issue
  #285). Since the once-a-day rule, the New Day link that the Infinite Days flag gives only said the day was already
  complete. An account with the flag now gets the Begin New Day form on every visit, as in 1.1.2, with the action token and
  the state checks unchanged. Everyone else is told the day is done, as before. No upgrade step.
  is off or gone is asked to choose another at their next new day, or made a student of Mystical Powers when it is the only
  one left. The bundled set is 23 modules. Upgrade step `0031-mystical-powers-core` carries an existing game over and
  uninstalls the module.
- [x] Maintenance task 173: Dag's bounty table and the Villages module's road are the modules' own (2027-01-01,
  `docs/MAINT173-20270101.md`, issue #281, part 4b). Dag declares the table a reset empties (`reset_tables`); the Villages
  module declares the fight type it leaves behind (`fight_types`) and the page its travel events run on (`event_links`,
  `villages_eventlink()`); each words its own uninstall step (`<module>_uninstalllosses()`). The game checks every
  declaration, never accepts a table of its own, and asks a module only about its own page. The game plays the same, and
  there is no upgrade step.
- [x] Maintenance task 174: Human is the game's own race, and the other races are true modules (2027-01-01,
  `docs/MAINT174-20270101.md`, issue #281, part 4c). Human is `lib/race_human.php`, with two game settings; Romar and
  Bertold's Bestiary are the Villages module's. The Elf, the Dwarf and the Troll declare their race and the Villages
  module reads it, Gadriel's lines are the Elf module's `master_texts`, and a player whose race module is off or gone
  is asked to choose another at their next new day. The bundled set is 22 modules. Upgrade step `0032-human-race-core`
  carries an existing game over and uninstalls the module.
- [x] Maintenance task 175: the Villages module declares its fight type's shape and its upload folders (2027-01-02,
  `docs/MAINT175-20270102.md`, issue #281, part 4d). The forest's fight schema reads the type a module that is on declares in
  `fight_types`, and the game no longer names `travel`; the folders of the pictures staff upload are declared in
  `upload_kinds` (`<module>-<word>`), and the game keeps, finds and serves only its own three and the declared ones. The
  Villages module is 1.9.0. No upgrade step.

## Next

- The `2.0.0` release, when I say `dev` is ready: a pull request merges `dev` into `main`, the release cut workflow
  tags and publishes it on GitHub with its package, and `dev` is made again from `main`
  (`docs/RELEASE-CHECKLIST.md`). The first change on the new `dev` sets the next `-dev` version, which follows from
  what the open issues need, and there is no `2.0.1`. Later releases follow the same way.
- New tasks are added here as I name them. Issues for later releases wait in their milestones: issue #21 is planned for
  `2.0.0`, the next release, and rotating creature traits are issue #177.

## Supported targets

- PHP 8.5 / MySQL 8.4 (tested in CI)
- PHP 8.4 / MariaDB 10.11 (tested in CI)
- PHP 8.6 / MariaDB 11.4 (tested in CI)
- PHP 8.4 / MariaDB 11.4 (supported; local play, not tested in CI since task 72)

### Public hosting

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done. This roadmap keeps no list of its own: the project's gates,
each with its evidence, are in `docs/SECURITY-STATUS.md`, "Public hosting: the project's gates", and the host checklist
in `docs/HOST-GUIDE.md`, section 14. `project.json`'s `public_game_hosting_approved` is true, and
`commercial_use_approved` stays false (the license is noncommercial).

## Updating this file

Update this file in the same commit that closes or opens a checklist item. Do not copy evidence here; link to it.
