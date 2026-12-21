# Changelog

Every release of Resurrection Enhanced, newest first, then Resurrection's releases it starts from. The date is the
tag's, in UTC. Each of this version's entries links its release notes, which say in full what changed, how to upgrade
and the known issues; every change from 1.1.2 is in [docs/CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md), and how
versions work is in [docs/VERSIONING.md](VERSIONING.md).

## 1.8.0 (2026-12-21)

The fifth release of Resurrection Enhanced, a MINOR release after `1.7.0`. For players: daily contracts at a village
Contract Board, bounties collected at Dag Durnick's table with a notoriety score and a bounty board, forest searches
with their own odds, the last race and specialty listed first after a Dragon kill, the dragon's cave with its own two
buttons, 27 new scene banners, races beyond the four bundled ones, F.A.Q. pages that modules add, and past seasons in
the Hall of Fame. For hosts: the bundled Villages module (it does the old Cities module's job, with a Village Editor
that holds the race villages), an upgrade from `setup.php` that needs a sign-in and no token file, a staff game reset
(a new season or a new game), buttons to check for an update and download the module list at once, and the list taken
again (352 modules). Five upgrade steps from `1.7.0` (0017 to 0020 and 0022). Tagged `v1.8.0` on `main`'s merge of
`dev` (`7a7ee35`, pull request #218) by the release cut workflow. Notes:
[RELEASE-NOTES-1.8.0.md](RELEASE-NOTES-1.8.0.md). Its public hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## 1.7.0 (2026-12-16)

The fourth release of Resurrection Enhanced, a MINOR release after `1.6.1`. For players: a new account signs in at
once; one stop to get ready before the forest; forest events with fewer long dry streaks; automatic fighting that stops
below a set health, a battle log that folds runs of ordinary rounds and buff totals in the character panel; one summary
after a death, and a player killed by another player stays dead; the dragon kill chronicle; mail, the Message of the
Day, Petition for Help and the F.A.Q. open inside the game with a way back; the stats as rows, a favor bar for the dead
and female hero portraits, and the side panel's totals labels never broken inside a word. For hosts: the Superuser
menu on every game page, the staff menu's keys the same on every staff page, the Cities module allowed on the
compatible module list, and the list taken again (359 modules). Two upgrade steps from `1.6.1` (0015 and 0016). Tagged
`v1.7.0` on `main`'s merge of `dev` (`0712bd9`, pull request #149) by the release cut workflow. Notes:
[RELEASE-NOTES-1.7.0.md](RELEASE-NOTES-1.7.0.md). Its public hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## 1.6.1 (2026-12-14)

The third release of Resurrection Enhanced, a PATCH release after `1.6.0`, fixes only: a web install runs in parts and
continues after a proxy cuts it off; setup and the install and upgrade commands say why the database connection
failed; web maintenance answers OK to a correct secret in a flood; sign-up asks for an email only when the game needs
one and says why it refused; the staff row's first link opens the Grotto; the race and specialty buttons, the healer's
button and the graveyard's menu after a torment are fixed; and the compatible module list is taken again (323
modules). No upgrade step from `1.6.0`. Tagged `v1.6.1` on `main`'s merge of `dev` (`59676eb`, pull request #118) by the
release cut workflow.
Notes: [RELEASE-NOTES-1.6.1.md](RELEASE-NOTES-1.6.1.md). Its public hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## 1.6.0 (2026-12-12)

The second release of Resurrection Enhanced, a MINOR release after `1.5.0`: custom art by Dragonsys for every portrait
and scene, the scene banners showing the whole picture; a new home page; the news page as a newspaper with The
Reaper's Ledger; fewer clicks in the forest; the shops marking upgrades within reach; warnings before forest fights are
lost, a favor meter and links straight to new mail and posts; a Privacy Policy page; compatible modules from
Dragonsys/lotgd-modules as data, with an optional signed update; "Down for Maintenance" while an upgrade is pending;
PHP 8.6 support; and fixes. Four upgrade steps from `1.5.0` (0011 to 0014). Tagged `v1.6.0` on `main`'s merge of `dev`
(`420b3ca`, pull request #86) by the release cut workflow. Notes: [RELEASE-NOTES-1.6.0.md](RELEASE-NOTES-1.6.0.md). Its public hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## 1.5.0 (2026-12-08)

The first release of Resurrection Enhanced, this repository's modified version of Resurrection, after `1.1.0`: two
core fixes for modules (a module's requirement on the Dragon Point page, and module preferences in Preferences);
compatible modules from Dragonsys/lotgd-modules install from the Modules page; a blue palette with the art recolored;
a green L icon; the footer's version line names this version, links its source and credits Resurrection; and its own
version numbers from `1.5.0`, following SemVer 2.0.0. No new upgrade step. Its version was set on 2026-12-08, and
it was tagged `v1.5.0` the same day on `main`'s merge of `dev` (pull request #4). Notes:
[RELEASE-NOTES-1.5.0.md](RELEASE-NOTES-1.5.0.md). Its public hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## Resurrection's releases

The releases of Resurrection, by Phoenix 2:33 LLC, up to `1.1.0`, where this version starts. A test build
(`MAJOR.MINOR.PATCH-rc.N`) was a candidate to try on a test server, not a release. Their release notes are on
Resurrection's releases page (https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases).

### 1.1.0 (2026-12-05)

The release after `1.0.0`, after three test builds; there is no `1.0.1`. It holds the fixes made since `1.0.0`, the
limits on sign-ups, comments and player mail, SMTP mail with a sender name, the update notice for staff, the rebuilt
staff area, and every action that cannot be undone asking first on a page from the server, with no new gameplay or art.
Its version was set on 2026-12-05, and it was cut the same day at maintenance task 23b's commit, a full release marked
Latest. Its public hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

### 1.1.0-rc.3 (2026-12-05)

The third test build of `1.1.0`: the sender's name in mail; every action that cannot be undone, a staff member's or a
player's, asks first on a page from the server; the account editor in plain words; the About and License pages and the
documents; the "Debug output" staff flag no longer stops pages, and its lines show their colors, not their codes; a
developer's event triggers start their events again, each row beside its button. Its version was set on 2026-12-04,
and it was cut at maintenance task 22f's commit.

### 1.1.0-rc.2 (2026-12-04)

The second test build of `1.1.0`: the rebuilt staff area (Game Settings, the staff shell and Staff home, then the
Players, World, and Game and Records pages), MariaDB 10.11 tested in CI, and the host checklist.

### 1.1.0-rc.1 (2026-12-02)

The first test build of `1.1.0`: the limits on sign-ups, comments and player mail; SMTP mail; the update check; no
session file for a visitor who keeps no cookies; data and text fixes.

### 1.0.0 (2026-11-21)

The first release, after five test builds: Legend of the Green Dragon 1.1.2 on PHP 8.4 and 8.5 and today's databases,
its security rebuilt, one new interface with original art, install from a shell or the browser, and account mail.

### 1.0.0-rc.5 (2026-11-19)

What the rc.4 server test found, R12 and R13 (dead ends at the training yard and after a special ability), and a
refused request answering with a way out on every page, the bundled modules' included.

### 1.0.0-rc.4 (2026-11-17)

What the rc.3 server test found, R11: the forest after the new day's Continue.

### 1.0.0-rc.3 (2026-11-17)

What the rc.2 server test found, R10: a refused action left a player with no way out; every refused action now answers
in the game's frame.

### 1.0.0-rc.2 (2026-11-16)

What the rc.1 server test found, R1 to R9 (the package, links to files not on a server, the icon, a class loader, the
level-up hint, letters lost in 1.1.2's text), and four known issues fixed: sign-in throttling, settings that did
nothing, versioned asset addresses and phone tap targets.

### 1.0.0-rc.1 (2026-11-13)

The first test build: 1.1.2's game on today's PHP and databases with its security rebuilt, the new interface and art,
web setup, the host guide, password recovery and email verification.
