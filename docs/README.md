# Documents

The documents for Legend of the Green Dragon: Enhanced, Dragonsys/lotgd-resurrection-enhanced, a modified version of Legend of
the Green Dragon - Resurrection. There are two kinds:

- **Living documents** are guides and references that describe the game and the project as they are now. A change to
  what they describe updates them in the same commit.
- **Records** are evidence of one task, written when the work was done and kept as written. Later facts are added to
  the end.

The project's overview is the [README](../README.md). The plan and its progress are in [ROADMAP.md](ROADMAP.md), and
every release, with its date and notes, is in [CHANGELOG.md](CHANGELOG.md). [SECURITY.md](SECURITY.md) says how to
report a security problem, [CONTRIBUTING.md](CONTRIBUTING.md) covers how to write a good bug report or feature request
and how to send a change, and [PROVENANCE.md](PROVENANCE.md) tells where the code came from.

Resurrection's own build records are gone from this repository. They covered its phases, its maintenance tasks 1 to 24,
its checkpoints and audits, its release notes up to `1.1.0` and its release checklist, and maintenance task 39 removed
them because they describe that project's process, not this one. The living documents still name some of them
(`PHASE6-TASK18-20261114.md`, `MAINT11-20261202.md` and so on) as the evidence for a change. You can find them in this
repository's history, and in Resurrection's repository at the tag `v1.1.0`
(https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/tree/v1.1.0/docs). Four of them stay here
(below): the serialized-state audit, the route inventory and the two final rescans.

`tests/tooling/test_doc_links.py` checks that every file in this folder is listed here exactly once and that the links
in the living documents resolve.

## Start here

- [HOST-GUIDE.md](HOST-GUIDE.md): how to run the game on a web server, with a shell or with only a hosting panel.
- [RELEASE-NOTES-1.9.0.md](RELEASE-NOTES-1.9.0.md): the notes for `1.9.0`, the latest release (2026-12-26):
  what it adds to `1.8.0`, what changes for module authors, how to upgrade (five upgrade steps).
- [RELEASE-NOTES-1.8.0.md](RELEASE-NOTES-1.8.0.md): the notes for `1.8.0` (2026-12-21): what it
  adds to `1.7.0`, what changes for module authors, how to upgrade (five upgrade steps).
- [RELEASE-NOTES-1.7.0.md](RELEASE-NOTES-1.7.0.md): the notes for `1.7.0` (2026-12-16): what it adds to `1.6.1`, what
  changes for module authors, how to upgrade (two upgrade steps).
- [RELEASE-NOTES-1.6.1.md](RELEASE-NOTES-1.6.1.md): the notes for `1.6.1` (2026-12-14), fixes only: what it fixes
  since `1.6.0`, how to upgrade.
- [RELEASE-NOTES-1.6.0.md](RELEASE-NOTES-1.6.0.md): the notes for `1.6.0` (2026-12-12): what it adds to `1.5.0`, how
  to upgrade.
- [RELEASE-NOTES-1.5.0.md](RELEASE-NOTES-1.5.0.md): the notes for `1.5.0`, the first release of
  Resurrection Enhanced (2026-12-08): what it adds to Resurrection `1.1.0`, how to install and upgrade.
- [CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md): every deliberate change from LoGD 1.1.2 that a player, administrator
  or host can notice: the old behavior, the new behavior and why.

## Reference

Living documents.

- [ARCHITECTURE.md](ARCHITECTURE.md): a map of the code: the request path, `lib/` and `src/`, the template, modules,
  settings, upgrades, install, mail, daily maintenance, security and tests.
- [MODERN-INSTALLATION.md](MODERN-INSTALLATION.md): play on your own computer with Docker, and how the install and
  upgrade commands behave, for development.
- [WIKI-GENERATOR.md](WIKI-GENERATOR.md): how the LoGD wiki's generated pages are built from a fresh install and
  published with the bot, and which pages the generator owns.
- [SUPPORTED-PLATFORMS.md](SUPPORTED-PLATFORMS.md): the PHP and database versions the project supports and tests.
- [VERSIONING.md](VERSIONING.md): the version number, the branches, releases and upgrades between them.
- [RELEASE-CHECKLIST.md](RELEASE-CHECKLIST.md): how a release is cut, from the release's change on `dev` to the tag,
  the package and the GitHub release (maintenance task 69).
- [SECURITY-STATUS.md](SECURITY-STATUS.md): each security control's current state, and the project's public hosting
  gates, each met (the host's own are the host checklist, `HOST-GUIDE.md`, section 14). The status, in the maintainer's
  words: **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met
  (docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server
  before opening a game to the public. **No independent security review** has been done.
- [MODULE-AUTHOR-GUIDE.md](MODULE-AUTHOR-GUIDE.md): the rules a module follows, for anyone writing or porting one.
- [MODULE-POLICY.md](MODULE-POLICY.md): which modules ship, and what admitting another one takes.
- [UI-DESIGN-SPEC.md](UI-DESIGN-SPEC.md): the interface's design contract: palette, type, layout, components, art and
  accessibility.
- [THIRD-PARTY-LICENSES.md](THIRD-PARTY-LICENSES.md): the fonts and development packages that are not the project's
  own, with their licenses.
- [LICENSING-AND-PROVENANCE.md](LICENSING-AND-PROVENANCE.md): the project's licensing position, with its history.
- [hosting/nginx.conf](hosting/nginx.conf), [hosting/apache.conf](hosting/apache.conf) and
  [hosting/htaccess](hosting/htaccess): sample web server rules for the host guide, section 3. Samples, not active.
- [package/INSTALL.txt](package/INSTALL.txt): the template for `INSTALL.txt` in the release package.
- [provenance/baseline.json](provenance/baseline.json) and
  [provenance/historical-core-manifest.sha256](provenance/historical-core-manifest.sha256): the historical 1.1.2
  source's identity and the hash of each of its 417 files, which `scripts/verify-historical-baseline.py` checks.

### Images

Screenshots of the game for the README, taken from a local install of this tree, and the social preview image for
the repository's page. The screenshots show the game's text and interface (`LICENSE.txt`) and the custom art and
the header banner by Dragonsys (CC BY-SA 4.0, `assets/custom/LICENSE`, `assets/LICENSE`). The social preview uses Resurrection's SVG art (CC BY-SA 4.0,
`assets/LICENSE`).

- [images/village.png](images/village.png): the village square, at desktop width.
- [images/forest-fight.png](images/forest-fight.png): a forest encounter.
- [images/battle-screen.png](images/battle-screen.png): the battle screen after a round, with special abilities.
- [images/green-dragon.png](images/green-dragon.png): the fight with the Green Dragon.
- [images/phone.png](images/phone.png): the village and a fight on a phone.
- [images/social-preview.png](images/social-preview.png): the 1280 x 640 social preview, for the repository's settings on GitHub.

## Records

Kept as written. Dates are when the work was done.

### This version's maintenance tasks (from 2026-12-07)

- [MAINT25-20261207.md](MAINT25-20261207.md): maintenance task 25, two core fixes found while converting other modules:
  the Dragon Point page with a hooked module that declares a requirement, and a module's `user_` and `check_`
  preferences saved from Preferences by their declared types. The record gives the before and after, 1.1.2's
  behavior, the tests (each new one failing at `6d7b2f0`), the local runs and the items found and not changed
  (2026-12-07).
- [MAINT26-20261207.md](MAINT26-20261207.md): maintenance task 26, compatible modules install: the compatible module
  list made from the tested converted modules of Dragonsys/lotgd-modules, the fingerprint check before a module is
  loaded, the tests (each new one failing at `ef29235`) and the local runs (2026-12-07).
- [MAINT26B-20261207.md](MAINT26B-20261207.md): maintenance task 26b, the compatible module list regenerated for
  Dragonsys/lotgd-modules `43d8398`, whose tested modules gained a GitHub zip download link and a version bump, with the
  earlier tested versions still listed (2026-12-07).
- [MAINT27-20261207.md](MAINT27-20261207.md): maintenance task 27, the blue palette: nine tokens, the portraits' arch
  and halos and four icons recolored, the contrast checks, the scenes and the tab icon left as they are (2026-12-07).
- [MAINT28-20261208.md](MAINT28-20261208.md): maintenance task 28, the footer's version line names Resurrection Enhanced
  and links the source in place of View PHP Source, the licenses' reading behind it, and the green L icon with its own
  rasterizer (2026-12-08).
- [MAINT29-20261208.md](MAINT29-20261208.md): maintenance task 29, the version line linked whole, "Resurrection
  Enhanced 1.1.1-dev", without "based on LoGD 1.1.2", and why the attribution line stays (2026-12-08).
- [MAINT30-20261208.md](MAINT30-20261208.md): maintenance task 30, the credit to Resurrection moves into the version
  line as "based on Resurrection by Phoenix 2:33 LLC and Jim Lunsford", the licenses' reading behind it, and the
  template check that now looks for it (2026-12-08).
- [MAINT31-20261208.md](MAINT31-20261208.md): maintenance task 31, the version to `1.5.0-dev`, the `dev` branch with a
  pull request for every change, the SemVer rules for this modified version and the LAN test game (2026-12-08).
- [MAINT32-20261208.md](MAINT32-20261208.md): maintenance task 32, the `1.5.0` release, its version commit, the pull
  requests into `dev` and `main`, the tag and the package (2026-12-08).
- [MAINT33-20261208.md](MAINT33-20261208.md): maintenance task 33, after the `v1.5.0` tag: the cut recorded, `dev`
  made again from `main` and set to `1.5.1-dev` (2026-12-08).
- [MAINT34-20261208.md](MAINT34-20261208.md): maintenance task 34, the update check asks this version's own releases
  on GitHub and its notice names Resurrection Enhanced; `dev` to `1.6.0-dev` (2026-12-08).
- [MAINT35-20261208.md](MAINT35-20261208.md): maintenance task 35, the source code address defaults to this version's
  repository, with upgrade step `0011-own-source-url` (2026-12-08).
- [MAINT36-20261208.md](MAINT36-20261208.md): maintenance task 36, "Down for Maintenance" while an upgrade is pending,
  with a link for administrators to the upgrade page (2026-12-08).
- [MAINT37-20261208.md](MAINT37-20261208.md): maintenance task 37, the root documents move into `docs/` and the
  coding tools' rules file leaves the repository (2026-12-08).
- [MAINT38-20261208.md](MAINT38-20261208.md): maintenance task 38, 1.1.2's `README.txt` leaves the web root: not
  uploaded, refused by the sample server rules, kept in the repository and beside `upload/` in the package (2026-12-08).
- [MAINT39-20261208.md](MAINT39-20261208.md): maintenance task 39, the documents brought up to date for this
  repository: the README rewritten with new screenshots, the original project's build records removed (2026-12-08).
- [MAINT40-20261208.md](MAINT40-20261208.md): maintenance task 40, the home page's new layout: the
  welcome beside a sign-in card, a row of cards about the realm and the page's links in a row (2026-12-08).
- [MAINT41-20261208.md](MAINT41-20261208.md): maintenance task 41, the pages take the window's full width and the
  header reads "Resurrection Enhanced" (2026-12-08).
- [MAINT42-20261208.md](MAINT42-20261208.md): maintenance task 42, the address bar is shown without the links' `c=`
  counter, which the links keep (2026-12-08).
- [MAINT43-20261208.md](MAINT43-20261208.md): maintenance task 43, The Reaper's Ledger on the news page: the foes,
  places and warriors of the realm's deaths and victories, counted from the news (2026-12-08).
- [MAINT44-20261208.md](MAINT44-20261208.md): maintenance task 44, the news page as a newspaper with an edition for each
  game day, the realm's calendar and the paper's name in Game Settings; upgrade step 0012 (2026-12-08).
- [MAINT45-20261209.md](MAINT45-20261209.md): maintenance task 45, fewer clicks in the forest: the searches as buttons
  on the forest and victory pages, with the menu's links and keys pressing them, and events shown by the search with
  their choices as buttons (2026-12-09).
- [MAINT46-20261209.md](MAINT46-20261209.md): maintenance task 46, GitHub Actions on pushes to `dev` and a SonarQube Cloud
  scan (2026-12-09).
- [MAINT47-20261209.md](MAINT47-20261209.md): maintenance task 47, the project on GitHub only; Gitea mirrors it
  (2026-12-09).
- [MAINT48-20261209.md](MAINT48-20261209.md): maintenance task 48, the training's menu shows each link once after a
  fight with your master (issue #15, 2026-12-09).
- [MAINT49-20261209.md](MAINT49-20261209.md): maintenance task 49, custom art by Dragonsys in `assets/custom/`, shown
  in place of the SVGs; batch 1, the 14 training masters (issue #47, 2026-12-09).
- [MAINT50-20261209.md](MAINT50-20261209.md): maintenance task 50, custom art batch 2: the five race portraits, the
  10 creature fallbacks and the 20 scene banners (issue #47, 2026-12-09).
- [MAINT52-20261209.md](MAINT52-20261209.md): maintenance task 52, every irreversible spend is behind a one-time
  token, checked by an audit and kept so by `tests/tooling/test_spend_guards.py` (issue #31, 2026-12-09).
- [MAINT53-20261209.md](MAINT53-20261209.md): maintenance task 53, the compatible module list comes from
  Dragonsys/lotgd-modules as data, copied in at each release (issue #51, 2026-12-09).
- [MAINT54-20261210.md](MAINT54-20261210.md): maintenance task 54, a player with no kept page gets the corrupted-navs
  page from `badnav.php`, not a fatal error (issue #54, 2026-12-10).
- [MAINT55-20261210.md](MAINT55-20261210.md): maintenance task 55, an event started by a staff trigger no longer
  leaves the place's Refresh and return page refused (issue #55, 2026-12-10).
- [MAINT56-20261210.md](MAINT56-20261210.md): maintenance task 56, PHP 8.6 is supported and tested; Cedrik's potions
  no longer use `is_integer()` (issue #57, 2026-12-10).
- [MAINT57-20261210.md](MAINT57-20261210.md): maintenance task 57, the compatible module list can be updated from
  GitHub, signed, off by default (issue #20, 2026-12-10).
- [MAINT58-20261210.md](MAINT58-20261210.md): maintenance task 58, setup checks the database server's version
  (issue #60, 2026-12-10).
- [MAINT59-20261210.md](MAINT59-20261210.md): maintenance task 59, the Dark Horse Tavern lets you leave in one click
  (issue #19, 2026-12-10).
- [MAINT60-20261210.md](MAINT60-20261210.md): maintenance task 60, the weapon and armor shops mark the upgrades within
  reach (issue #24, 2026-12-10).
- [MAINT61-20261210.md](MAINT61-20261210.md): maintenance task 61, the daily maintenance goes on past a module's
  out-of-date record (issue #65, 2026-12-10).
- [MAINT62-20261211.md](MAINT62-20261211.md): maintenance task 62, the scene banners show the whole picture (issue #67,
  2026-12-11).
- [MAINT63-20261211.md](MAINT63-20261211.md): maintenance task 63, the shops say how much gold an upgrade is short
  (issue #25, 2026-12-11).
- [MAINT64-20261211.md](MAINT64-20261211.md): maintenance task 64, the village and the forest warn before forest fights
  left are lost (issue #27, 2026-12-11).
- [MAINT65-20261211.md](MAINT65-20261211.md): maintenance task 65, the graveyard shows a favor meter (issue #26,
  2026-12-11).
- [MAINT66-20261211.md](MAINT66-20261211.md): maintenance task 66, straight to new mail and new posts (issue #30,
  2026-12-11).
- [MAINT67-20261211.md](MAINT67-20261211.md): maintenance task 67, a Privacy Policy page of the game's own (issue #18,
  2026-12-11).
- [MAINT68-20261212.md](MAINT68-20261212.md): maintenance task 68, game pages show the whole scene, with blurred sides
  (issue #80, 2026-12-12).
- [MAINT51-20261212.md](MAINT51-20261212.md): maintenance task 51, custom art batch 3: every creature and the Green
  Dragon (issue #47, started 2026-12-09, finished 2026-12-12).
- [MAINT69-20261212.md](MAINT69-20261212.md): maintenance task 69, the release cut workflow makes Resurrection
  Enhanced's releases (issue #16, 2026-12-12).
- [MAINT70-20261212.md](MAINT70-20261212.md): maintenance task 70, the `1.6.0` release: its version commit, the
  documents reviewed (issue #45), the compatible module list, the tag and the package (2026-12-12).
- [MAINT71-20261212.md](MAINT71-20261212.md): maintenance task 71, after the `v1.6.0` tag: the cut recorded, `dev` to
  `1.6.1-dev` (issue #87, 2026-12-12).
- [MAINT72-20261212.md](MAINT72-20261212.md): maintenance task 72, CI drops the leg of PHP 8.4 with MariaDB 11.4
  (issue #88, 2026-12-12).
- [MAINT73-20261212.md](MAINT73-20261212.md): maintenance task 73, web maintenance answers OK to a correct secret in a
  flood (issue #91, 2026-12-12).
- [MAINT74-20261213.md](MAINT74-20261213.md): maintenance task 74, the web install runs in parts and continues after a
  stop (issue #101, 2026-12-13).
- [MAINT75-20261213.md](MAINT75-20261213.md): maintenance task 75, the staff row's first link opens the Grotto (issue
  #93, 2026-12-13).
- [MAINT76-20261213.md](MAINT76-20261213.md): maintenance task 76, each race and specialty button sits under its own
  description (issue #104, 2026-12-13).
- [MAINT77-20261213.md](MAINT77-20261213.md): maintenance task 77, sign-up asks for an email only when the game does,
  and a refused sign-up says what to fix (issue #108, 2026-12-13).
- [MAINT78-20261213.md](MAINT78-20261213.md): maintenance task 78, a button's text is always the button's colour
  (issue #109, 2026-12-13).
- [MAINT79-20261213.md](MAINT79-20261213.md): maintenance task 79, after a torment the next search and the way back
  are in the menu (issue #107, 2026-12-13).
- [MAINT80-20261213.md](MAINT80-20261213.md): maintenance task 80, a failed database connection says why (issue #100,
  2026-12-13).
- [MAINT81-20261214.md](MAINT81-20261214.md): maintenance task 81, the `1.6.1` release: its version commit, the
  documents reviewed (issue #116), the compatible module list, the tag and the package (2026-12-14).
- [MAINT82-20261214.md](MAINT82-20261214.md): maintenance task 82, after the `v1.6.1` tag: the cut recorded, `dev` to
  `1.6.2-dev` (issue #119, 2026-12-14).
- [MAINT83-20261214.md](MAINT83-20261214.md): maintenance task 83, every living document read in full against
  `1.6.1` and what was stale fixed (issue #121, 2026-12-14).
- [MAINT84-20261214.md](MAINT84-20261214.md): maintenance task 84, `dev` to `1.7.0-dev`, the next release (issue #123,
  2026-12-14).
- [MAINT85-20261214.md](MAINT85-20261214.md): maintenance task 85, a dead player's favor bar in place of Experience
  (issue #98, 2026-12-14).
- [MAINT86-20261214.md](MAINT86-20261214.md): maintenance task 86, the stats as rows like Weapon, Armor and Mount
  (issue #94, 2026-12-14).
- [MAINT87-20261214.md](MAINT87-20261214.md): maintenance task 87, the Superuser menu on every game page
  (issue #96, 2026-12-14).
- [MAINT88-20261214.md](MAINT88-20261214.md): maintenance task 88, forest events with fewer long dry streaks
  (issue #36, 2026-12-14).
- [MAINT89-20261214.md](MAINT89-20261214.md): maintenance task 89, a new account signs the player in
  (issue #105, 2026-12-14).
- [MAINT90-20261214.md](MAINT90-20261214.md): maintenance task 90, automatic fighting stops below a set health
  (issue #32, 2026-12-14).
- [MAINT91-20261214.md](MAINT91-20261214.md): maintenance task 91, the character panel totals what the active buffs
  add up to (issue #28, 2026-12-14).
- [MAINT92-20261214.md](MAINT92-20261214.md): maintenance task 92, female hero portraits for each race
  (issue #106, 2026-12-14).
- [MAINT93-20261215.md](MAINT93-20261215.md): maintenance task 93, the battle log folds runs of ordinary rounds
  (issue #34, 2026-12-15).
- [MAINT94-20261215.md](MAINT94-20261215.md): maintenance task 94, one summary screen after a death
  (issue #29, 2026-12-15).
- [MAINT95-20261215.md](MAINT95-20261215.md): maintenance task 95, one stop to get ready before the forest
  (issue #33, 2026-12-15).
- [MAINT96-20261215.md](MAINT96-20261215.md): maintenance task 96, a player killed by another player stays dead
  (issue #135, 2026-12-15).
- [MAINT97-20261215.md](MAINT97-20261215.md): maintenance task 97, the dragon kill chronicle
  (issue #43, 2026-12-15).
- [MAINT98-20261215.md](MAINT98-20261215.md): maintenance task 98, the Cities module may go on the compatible module
  list (issue #70, 2026-12-15).
- [MAINT99-20261215.md](MAINT99-20261215.md): maintenance task 99, pop-up pages open inside the game with a way back
  (issue #97, 2026-12-15).
- [MAINT100-20261215.md](MAINT100-20261215.md): maintenance task 100, the staff menu's keys are the same on every
  page (issue #142, 2026-12-15).
- [MAINT101-20261215.md](MAINT101-20261215.md): maintenance task 101, the `1.7.0` release: its version commit, the
  documents read in full (issue #145), the compatible module list, the tag and the package (2026-12-15).
- [MAINT102-20261216.md](MAINT102-20261216.md): maintenance task 102, a stat row's label never breaks inside a word
  (issue #146, 2026-12-16).
- [MAINT103-20261216.md](MAINT103-20261216.md): maintenance task 103, after the `v1.7.0` tag: the cut recorded, `dev`
  to `1.8.0-dev` (issue #151, 2026-12-16).
- [MAINT104-20261216.md](MAINT104-20261216.md): maintenance task 104, the core behavior Dwellings relies on: the
  sign-out, commentary sections, mail to a sleeper and the `delete_character` hook (issue #73, 2026-12-16).
- [MAINT105-20261216.md](MAINT105-20261216.md): maintenance task 105, races beyond the four bundled ones: the race
  page, the new day, portraits, names and the home village for a race module (issue #74, 2026-12-16).
- [MAINT106-20261216.md](MAINT106-20261216.md): maintenance task 106, the core behavior Cities relies on: the village
  and the get-ready page, the travel events, the new day and the fight on the road (issue #72, 2026-12-16).
- [MAINT107-20261216.md](MAINT107-20261216.md): maintenance task 107, the bundled modules certified with Cities active:
  the race villages, the editors' places, the travel events, the Dark Horse Tavern's way back and the lifecycle of
  the 24 (issue #71, 2026-12-16).
- [MAINT108-20261216.md](MAINT108-20261216.md): maintenance task 108, a player's choices remembered across Dragon
  kills: the last race and specialty listed first on the new day's pages, and what the kill already keeps (issue #37,
  2026-12-16).
- [MAINT109-20261217.md](MAINT109-20261217.md): maintenance task 109, the dragon's cave shows its own two buttons, Enter
  the cave and Run away like a baby, not the forest's searches (issue #158, 2026-12-17).
- [MAINT110-20261217.md](MAINT110-20261217.md): maintenance task 110, 20 more scenes in code: a page's op, state or
  module chooses its own scene, which shows once its file is in `assets/custom/scenes/` and falls back to the earlier
  scene until then. The follow-up covers the Dark Horse Tavern's scene in the forest and its unreadable records
  (issue #95, 2026-12-17).
- [MAINT111-20261217.md](MAINT111-20261217.md): maintenance task 111, a module's own scene banner: the `scene` hook's
  `file` key, its checks, its order and its tests (issue #162, 2026-12-17).
- [MAINT112-20261218.md](MAINT112-20261218.md): maintenance task 112, each forest search has its own gold and
  experience bonus, gem chance and event chance change in Game Settings, kept with the fight, and the defaults are
  1.1.2's play; upgrade step 0017 (issue #35, 2026-12-18).
- [MAINT113-20261218.md](MAINT113-20261218.md): maintenance task 113, Dag Durnick's bounties are collected at his
  table with a one-use form, since a PvP win marks them won and pays nothing. It adds a notoriety score and a bounty
  board with Most wanted, Most notorious, Inn attackers and Gold hoarders, and the `bountyclaimed` hook. Dag 1.4, no
  core upgrade step (issue #40, 2026-12-18).
- [MAINT114-20261218.md](MAINT114-20261218.md): maintenance task 114, an upgrade from `setup.php` needs a top
  administrator's sign-in and no token file; what each `setup.php` mode needs, the failure limit, the tests (issue #166,
  2026-12-18).
- [MAINT115-20261218.md](MAINT115-20261218.md): maintenance task 115, the daily contracts, a new bundled module: a
  contract board in the village with goals drawn at each new day, counted by the forest, bank, PvP and bounty hooks and
  collected once each for gold and experience by level, plus a bonus gem for a whole day. It adds the hooks `forestwin`,
  `forestevent` and `bankdeposit`; upgrade step 0018 (issue #39, 2026-12-18).
- [MAINT116-20261218.md](MAINT116-20261218.md): maintenance task 116, the stats panel no longer stops a page when the
  player's mount is not loaded (the maintenance page, a deleted mount row); the tests; no upgrade step (issue #169,
  2026-12-18).
- [MAINT117-20261218.md](MAINT117-20261218.md): maintenance task 117, the staff game reset: a new season keeping the
  players (with or without the clans) or a new game, from Staff home, Game, Reset game. The record covers what goes and
  what stays, the password and RESET confirmation, the one transaction and the closed game, the `game-reset` hook, the
  season record and Past seasons, and the tests; upgrade step 0019 (issue #99, 2026-12-18).
- [MAINT118-20261219.md](MAINT118-20261219.md): maintenance task 118, the Villages module, a new bundled module that
  does the Cities module's job: villages with their own texts, a home village, journeys paid as free journeys or forest
  fights with ambushes, a village editor, the carry-over of Cities' settings, and the module policy rewritten; upgrade
  step 0020 (issue #173, 2026-12-19).
- [MAINT119-20261220.md](MAINT119-20261220.md): maintenance task 119, the documents credit the Villages module's ideas
  to the Cities modules' authors (Eric Stevens, "Multiple Cities"; Sixf00t4, "City Preferences Addon") and say no code
  or text was taken; documents only (issue #178, 2026-12-20).
- [MAINT120-20261220.md](MAINT120-20261220.md): maintenance task 120, the road fight's auto-rounds test counts the
  rounds of the fight log instead of leaning on its fold, which a power move breaks; test only (issue #181, 2026-12-20).
- [MAINT121-20261220.md](MAINT121-20261220.md): maintenance task 121, modules add their own questions to the F.A.Q.:
  the `faq-entries` hook, the groups, what the game keeps and how it shows a text, the Game Settings switch, the
  Villages and Contracts entries; the tests; no upgrade step (issue #176, 2026-12-20).
- [MAINT122-20261220.md](MAINT122-20261220.md): maintenance task 122, the four race villages in the Village Editor of the
  Villages module: rows keyed by their race module, names from the race module's setting, no delete, the stables and the
  mercenary camp open by default and blockable, gone while the race module is off; upgrade step 0022 (issue #183,
  2026-12-20).
- [MAINT123-20261220.md](MAINT123-20261220.md): maintenance task 123, the Villages module's help is its questions on the
  F.A.Q.'s page of module questions: its contents link, which never opened, and its help page are gone; module 1.2.0; no
  upgrade step (issue #185, 2026-12-20).
- [MAINT124-20261220.md](MAINT124-20261220.md): maintenance task 124, Check for an update now and Download the list
  now: two buttons in Game Settings that run the release check and the compatible list's download at once, the one-use
  POST, the minute between runs, the lock shared with daily maintenance, the game log line, the words; no upgrade step
  (issue #187, 2026-12-20).
- [MAINT125-20261220.md](MAINT125-20261220.md): maintenance task 125, a module can have its own F.A.Q. page
  (`petition.php?op=faqmodules&module=<name>`) with a table of contents, and the shared page has one too; 50 questions on
  an own page; Villages 1.3.0 uses it; no upgrade step (issue #189, 2026-12-20).
- [MAINT126-20261220.md](MAINT126-20261220.md): maintenance task 126, the bundled Contracts module's two F.A.Q.
  questions are on a page of its own, "Frequently Asked Questions on Daily Contracts", and no module is left on the shared
  page; Contracts 1.2; no upgrade step (issue #192, 2026-12-20).
- [MAINT127-20261220.md](MAINT127-20261220.md): maintenance task 127, the contributing guide says how to write a good
  bug report and a good feature request, what to check first, what never to post and what happens to an issue next;
  documents only (issue #193, 2026-12-20).
- [MAINT128-20261220.md](MAINT128-20261220.md): maintenance task 128, the account verification test pins the game
  clock for the whole class, so a game day that turns during the run no longer sends an account to the new day's
  page; `tests/tooling/game_clock.py`; test only (issue #196, 2026-12-21).
- [MAINT129-20261220.md](MAINT129-20261220.md): maintenance task 129, SonarQube clean-up batch A: 38 calls that passed
  an argument the function never reads (`rawoutput(..., true)` and three others) now pass only what it reads; no
  behavior change (Part of #198, batch A, 2026-12-20).
- [MAINT130-20261221.md](MAINT130-20261221.md): maintenance task 130, six small Sonar findings cleared without a
  behavior change (dead code, `Number.parseInt`, `session.cookie_httponly` in the local play ini); part of #198
  (batch B, 2026-12-21).
- [MAINT131-20261220.md](MAINT131-20261220.md): maintenance task 131, four real defects from SonarQube (batch C of
  issue #198): `urltoarray()`, the base URL's scheme, and the session field in the Lovers and Seth the Bard's Songs
  installs; their new versions; the four tests; no core upgrade step (2026-12-20).
- [MAINT132-20261221.md](MAINT132-20261221.md): maintenance task 132, the SonarQube findings in the tooling scripts: a
  `--release-ref` starting with `-` is refused, two favicon patterns no longer backtrack, the portrait build writes only
  inside its output folder; tooling only (issue #198, batch D, 2026-12-21).
- [MAINT133-20261220.md](MAINT133-20261220.md): maintenance task 133, the Game Settings save bar, unsaved marks and
  leave warning watch the settings form (`data-rz-settings-form`), not the check-now form above it (issue #199,
  2026-12-21).
- [MAINT134-20261221.md](MAINT134-20261221.md): maintenance task 134, every web test class pins the game clock through
  one base class (`game_clock.ClockPinned`), so a game day that turns during a run no longer replaces the page a test
  follows; a check names any class that starts a server without it; test only (issue #209, 2026-12-21).
- [MAINT135-20261221.md](MAINT135-20261221.md): maintenance task 135, the `1.8.0` release: its version commit, the
  documents read in full (issue #213), the compatible module list, the screenshots and the package (2026-12-21).
- [MAINT136-20261221.md](MAINT136-20261221.md): maintenance task 136, after the `v1.8.0` tag: the cut recorded, `dev`
  to `1.9.0-dev` (issue #219, 2026-12-21).
- [MAINT137-20261221.md](MAINT137-20261221.md): maintenance task 137, the Game List: listing the game on the shared
  directory of games, the listing file, telling the list, the staff page and the server rules; upgrade step 0023
  (issue #163, 2026-12-21).
- [MAINT138-20261221.md](MAINT138-20261221.md): maintenance task 138, a module's own picture for its own foe: the
  `creatureportrait` hook's `src`, the checks, the tests and the Twin Rats as the first user (issue #212, 2026-12-21).
- [MAINT139-20261221.md](MAINT139-20261221.md): maintenance task 139, the `stables-offer` hook: a module hides a
  mount, refuses a purchase or changes the price at the stables, and a trade-in is based on the price paid
  (issue #217, 2026-12-21).
- [MAINT140-20261221.md](MAINT140-20261221.md): maintenance task 140, images for mounts: five generated portraits shown
  on the stables' Examine page, a host's own file, the `mountportrait` module hook, the category's fallback and the
  unknown mount's, and a category icon in the character panel's Mount row; no upgrade step (issue #216, 2026-12-21).
- [MAINT141-20261222.md](MAINT141-20261222.md): maintenance task 141, an API for any module to add a village: the
  `villages-register` hook and `villages_register()`, only registered villages are places, the four race modules use it,
  Villages 1.4.0; no upgrade step (issue #214, 2026-12-22).
- [MAINT142-20261222.md](MAINT142-20261222.md): maintenance task 142, a required shared race helper: `lib/race_helper.php`
  answers the race hooks for a race module described as data, the four bundled races use it, only races registered through
  it are offered, and the Elf's calendar schema is fixed; Dwarf 1.3, Elf, Human and Troll 1.2; no upgrade step
  (issue #221, 2026-12-22).
- [MAINT143-20261222.md](MAINT143-20261222.md): maintenance task 143, plainer wording in what I wrote. The docs, the
  words players and staff read and the code comments are reworded in two parts, with what was left alone and why. No
  upgrade step (issue #228, 2026-12-22).
- [MAINT144-20261223.md](MAINT144-20261223.md): maintenance task 144, the new banner in the game header: a
  transparent WebP in two sizes replaces the text wordmark in the page, pop-up and safe-frame headers, 88px tall (72px
  on a phone); no upgrade step (issue #232, 2026-12-23).
- [MAINT145-20261223.md](MAINT145-20261223.md): maintenance task 145, plainer wording in the Villages, Contracts and
  race code: comments, seven Village Editor messages and the records for tasks 141 and 142, with the race texts and
  stored rows unchanged; no upgrade step (part of issue #228, 2026-12-23).
- [MAINT146-20261223.md](MAINT146-20261223.md): maintenance task 146, the engine's name in the Game List: the listing
  says "Legend of the Green Dragon", not the project's longer name; no upgrade step (issue #237, 2026-12-23).
- [MAINT147-20261223.md](MAINT147-20261223.md): maintenance task 147, players choose a home village: a Make this my
  home link in the village, the first change after each dragon kill free and any other for gold and gems, a "Players may
  settle here" switch for the villages staff add, Villages 1.5.0; no core upgrade step (issue #210, 2026-12-23).
- [MAINT148-20261223.md](MAINT148-20261223.md): maintenance task 148, staff can close the game for maintenance: the
  Down for Maintenance page with a 503, a fixed retry link and an optional message, staff who manage modules still in,
  a reminder for them, and upgrade step 0024 for the `maintenance_closed` setting (issue #230, 2026-12-23).
- [MAINT149-20261223.md](MAINT149-20261223.md): maintenance task 149, scene banners for the Message of the Day and
  Petition for Help pages in place of the fallback scene; no upgrade step (issue #241, 2026-12-23).
- [MAINT150-20261224.md](MAINT150-20261224.md): maintenance task 150, road monsters of their own for the
  Villages module: thirty that come with it, a Road monsters section in the Village Editor, a picture for each; no core
  upgrade step (issue #174, 2026-12-24).
- [MAINT151-20261224.md](MAINT151-20261224.md): maintenance task 151, Ironman mode: the two settings, the death that
  holds a character against the new day, Ramius and raised hitpoints, opting in, a new character on the same account as
  the only way out, the mark and the Hall of Fame section, and upgrade step 0025 (issue #41, 2026-12-24).

- [MAINT152-20261225.md](MAINT152-20261225.md): maintenance task 152, no forced master where training is hidden, and a
  redirect allows its own target: the cause of the corrupted-navs loop a truant visitor fell into, the changes in
  `village.php` and `redirect()` and their tests; no upgrade step (issue #244, 2026-12-25).
- [MAINT153-20261225.md](MAINT153-20261225.md): maintenance task 153, pictures staff upload for creatures, masters,
  mounts, road monsters and villages, in a folder of their own; Villages 1.7.0, no upgrade step (issue #223,
  2026-12-25).
- [MAINT154-20261225.md](MAINT154-20261225.md): maintenance task 154, Travel answers only for its own ambush: another
  fight that waits (the master's, the forest's) goes back to its own page, the village no longer hides that page, and
  every Travel refusal has a way back; no core upgrade step (issue #245, 2026-12-25).
- [MAINT155-20261225.md](MAINT155-20261225.md): maintenance task 155, a better PvP target list: two levels either way,
  players attacked too recently or with almost no gold hidden unless asked (new `pvpminpurse` setting), no gold shown,
  and a `pvplistcolumns` hook that Dag 1.5 uses for open bounties; upgrade step 0026 (issue #38, 2026-12-25).
- [MAINT156-20261226.md](MAINT156-20261226.md): maintenance task 156, two realm rule switches: `nointerest` turns the
  bank's interest off for the whole realm, and `resurrectionfavor` (10 to 1000, default 100) sets the favor a resurrection
  costs everywhere the game says or checks it; upgrade step 0027 (issue #42, 2026-12-26).
- [MAINT157-20261226.md](MAINT157-20261226.md): maintenance task 157, the `1.9.0` release: its version commit, the
  documents read in full (issue #252), the compatible module list, the screenshots, the package and the cut
  (2026-12-26).
- [MAINT158-20261226.md](MAINT158-20261226.md): maintenance task 158, after the `v1.9.0` tag: the cut recorded, `dev`
  to `1.10.0-dev` (issue #255, 2026-12-26).
- [MAINT159-20261226.md](MAINT159-20261226.md): maintenance task 159, `dev` from `1.10.0-dev` to `2.0.0-dev`, the next
  release being `2.0.0` (issue #257, 2026-12-26).
- [MAINT160-20261227.md](MAINT160-20261227.md): maintenance task 160, the version on a page kept before an upgrade (issue
  #259, 2026-12-27).
- [MAINT161-20261227.md](MAINT161-20261227.md): maintenance task 161, downloading enhanced modules from the Modules page:
  the game reads the new format 2 compatible list (`compatible-modules-2.json`, signed for that file name), offers a zip for
  each enhanced module, checks its SHA-256 and unpacks it by strict rules without running anything; the `module_download`
  setting, off by default; upgrade step 0028 (issue #21, 2026-12-27).
- [MAINT162-20261229.md](MAINT162-20261229.md): maintenance task 162, the game's name: "Legend of the Green Dragon:
  Enhanced" in pages and documents, "LoGD: Enhanced" in the footer's version line, the update notice and the release
  titles, the credit to Resurrection unchanged (issue #262, 2026-12-29).
- [MAINT163-20261229.md](MAINT163-20261229.md): maintenance task 163, scene banners: Violet, Seth and Seth's song have
  their own, the lovers' pages choosing between the first two by the player's sex and what they do, and the 49 older ones
  generated again in a softer painted look (issue #261, 2026-12-29).
- [MAINT164-20261229.md](MAINT164-20261229.md): maintenance task 164, the game's root folder: the 23 staff pages in
  `staff/`, `common.php` and `battle.php` in `lib/`, the icons in `assets/brand/`, `installer.php` removed, a base
  address on every page and a page's key kept apart from its address; upgrade step 0029 (issue #102, 2026-12-29).
- [MAINT165-20261229.md](MAINT165-20261229.md): maintenance task 165, the wiki page generator: the creatures, shops,
  masters, mounts, companions, titles and experience table of a fresh install as wiki pages, with their templates and
  the portrait upload list, and a publish step I run myself (issue #266, 2026-12-29).
- [MAINT166-20261230.md](MAINT166-20261230.md): maintenance task 166, the suicidal search's extra strength: a misspelt
  variable (the classic 1.1.2 typo) kept the extra amount from reaching foes below level 14; levels 1 to 7 now meet foes
  at 1.5 times strength, as intended (issue #272, 2026-12-30).
- [MAINT167-20261230.md](MAINT167-20261230.md): maintenance task 167, the suicidal search's surprise odds: a check that
  could never run left a suicidal search at the plain 50/50 chance of the foe striking first; it now gets thrillseeking's
  two in three, as 1.1.2 meant (issue #279, 2026-12-30).
- [MAINT168-20261230.md](MAINT168-20261230.md): maintenance task 168, Seth's songs and the lovers become part of the inn:
  the `sethsong` and `lovers` modules are gone, their pages are `inn.php?op=bard`, `op=flirt` and `op=chat`, their settings
  and daily flags are the game's own, and upgrade step 0030 carries an existing game over (issue #281, 2026-12-30).
- [MAINT169-20261230.md](MAINT169-20261230.md): maintenance task 169, the core names no module: five declarations in a
  module's `_getmoduleinfo()` (`secured_event`, `setting_rules`, `newday_integers`, `keep_prefs`, `art`) replace the lists of
  bundled modules in `lib/event_security.php`, `src/Ui/Art.php`, `lib/typed_editor.php`, `lib/newday_daily.php` and
  `lib/game_reset.php` (issue #281, part 2, 2026-12-30).
- [MAINT170-20261231.md](MAINT170-20261231.md): maintenance task 170, the Dark Horse Tavern, its three games and Cedrik's
  Potions leave the core: their code is in `modules/<name>/`, and a module declares the buffs it checks exactly
  (`exact_buffs`) and answers its own event chance (`_eventchance`) (issue #281, part 3, 2026-12-31).
- [MAINT171-20261231.md](MAINT171-20261231.md): maintenance task 171, Mystical Powers becomes the game's own (two account
  columns, upgrade step 0031) and Dark Arts and Thieving Skills become true modules: they declare their specialty, buffs and
  companions (`specialty`, `exact_buffs`, `exact_companions`), and a player keeps a specialty whose module is gone until
  the next Dragon kill (issue #281, part 4a, 2026-12-31).
- [MAINT172-20261231.md](MAINT172-20261231.md): maintenance task 172, the New Day link for staff with Infinite Days: the
  once-a-day guard now lets an account with the flag begin a fresh day on every click, as 1.1.2 did (issue #285,
  2026-12-31).
  companions (`specialty`, `exact_buffs`, `exact_companions`), and a player whose specialty module is off or gone is asked to
  choose another at their next new day, or made a student of Mystical Powers when it is the only one left (issue #281,
  part 4a, 2026-12-31).
- [MAINT173-20270101.md](MAINT173-20270101.md): maintenance task 173, Dag's bounty table and the Villages module's road are
  the modules' own: they declare the table a reset empties (`reset_tables`), the fight type they leave behind
  (`fight_types`) and the page their events run on (`event_links`), and word their own uninstall step
  (`<module>_uninstalllosses()`), so the core names neither module there (issue #281, part 4b, 2027-01-01).
- [MAINT174-20270101.md](MAINT174-20270101.md): maintenance task 174, Human is the game's own race (`lib/race_human.php`, the
  settings `humanforestbonus` and `humanminedeathchance`) and the Elf, the Dwarf and the Troll are true modules: the
  Villages module holds Romar and registers the race villages, Gadriel's lines for an Elf are the Elf module's
  `master_texts`, and a player whose race module is off or gone is asked to choose another at their next new day (issue
  #281, part 4c, 2027-01-01).
- [MAINT175-20270102.md](MAINT175-20270102.md): maintenance task 175, the forest's fight schema reads the type a module that
  is on declares (`fight_types`) and the folders of the pictures staff upload are the game's three and the ones modules declare
  (`upload_kinds`), so the core no longer names the Villages module's road type or folders; what else in the core names villages
  and why it stays (issue #281, part 4d, 2027-01-02).

### Kept from the original project

These stay because the tests read the route inventory and the two rescans, and because the serialized-state audit
gets a note whenever the code it counts changes.

- [SERIALIZED-STATE-AUDIT.md](SERIALIZED-STATE-AUDIT.md): the serialized-state audit of 2026-09-14, with a note added
  when a later change touched that code, and recounts at `1.8.0` and `1.9.0`; its inventory table keeps the line numbers of the day
  each row was written.
- [RESCAN-TASK2-20261022.md](RESCAN-TASK2-20261022.md): the final rescan, task 2: admin tools and small leftovers
  (2026-10-22).
- [ROUTE-INVENTORY-20261022.md](ROUTE-INVENTORY-20261022.md): every route, who reaches it and whether it changes
  state (2026-10-22).
- [RESCAN-TASK3-20261023.md](RESCAN-TASK3-20261023.md): the final rescan, task 3: the repair path, the SQL sweep and
  referer tracking (2026-10-23).
