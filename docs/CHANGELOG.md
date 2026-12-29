# Changelog

Every release of Legend of the Green Dragon: Enhanced, newest first, then Resurrection's releases it starts from. The date is the
tag's, in UTC. Each of this version's entries links its release notes, which say in full what changed, how to upgrade
and the known issues; every change from 1.1.2 is in [docs/CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md), and how
versions work is in [docs/VERSIONING.md](VERSIONING.md).

## 1.9.0 (2026-12-26)

The sixth release of Resurrection Enhanced, a MINOR release after `1.8.0`. Players get Ironman mode, a list of players
to attack that hides the fights nobody can take and shows bounties, a home village they choose, roads with monsters of
their own, pictures for mounts, the game's banner in the header and scenes for the Message of the Day and Petition for
Help pages. Hosts can close the game for maintenance, list it on the shared Dragonsys game list, upload pictures for
what they edit, and set two realm rules: no bank interest, and the favor a resurrection costs. Module authors get hooks
for the stables, villages, the PvP list, mount pictures and fallen Ironmen, and a shared race helper. The compatible
module list was taken again (287 modules). Five upgrade steps run from `1.8.0` (0023 to 0027). Tagged `v1.9.0` on `main`'s
merge of `dev` (`da50431`, pull request #254) by the release cut workflow. Notes:
[RELEASE-NOTES-1.9.0.md](RELEASE-NOTES-1.9.0.md). Its public hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## 1.8.0 (2026-12-21)

The fifth release of Resurrection Enhanced, a MINOR release after `1.7.0`. Players get daily contracts at a village
Contract Board, bounties collected at Dag Durnick's table with a notoriety score and a bounty board, forest searches
with their own odds, the last race and specialty listed first after a Dragon kill, and a dragon's cave with its own two
buttons. There are 27 new scene banners, races beyond the four bundled ones, F.A.Q. pages that modules add, and past
seasons in the Hall of Fame. Hosts get the bundled Villages module, which does the old Cities module's job and has a
Village Editor that holds the race villages. An upgrade from `setup.php` now needs a sign-in and no token file, staff
can reset the game for a new season or a new game, and buttons check for an update and download the module list at
once. The list was taken again (352 modules). Five upgrade steps run from `1.7.0` (0017 to 0020 and 0022). The release
cut workflow tagged `v1.8.0` on `main`'s merge of `dev` (`7a7ee35`, pull request #218). Notes:
[RELEASE-NOTES-1.8.0.md](RELEASE-NOTES-1.8.0.md). Its public hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## 1.7.0 (2026-12-16)

The fourth release of Resurrection Enhanced, a MINOR release after `1.6.1`. A new account now signs in at once, and
players get one stop to get ready before the forest and forest events with fewer long dry streaks. Automatic fighting
stops below a set health, the battle log folds runs of ordinary rounds, and the character panel shows buff totals. A
death gets one summary, a player killed by another player stays dead, and the dragon kill chronicle keeps a record.
Mail, the Message of the Day, Petition for Help and the F.A.Q. open inside the game with a way back. The stats are
shown as rows, the dead get a favor bar, there are female hero portraits, and the side panel's totals labels are never
broken inside a word. Hosts get the Superuser menu on every game page, with the staff menu's keys the same on every
staff page, and the Cities module is allowed on the compatible module list. That list was taken again (359 modules).
Two upgrade steps run from `1.6.1` (0015 and 0016). The release cut workflow tagged `v1.7.0` on `main`'s merge of `dev`
(`0712bd9`, pull request #149). Notes: [RELEASE-NOTES-1.7.0.md](RELEASE-NOTES-1.7.0.md). Its public hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## 1.6.1 (2026-12-14)

The third release of Resurrection Enhanced, a PATCH release after `1.6.0`, with fixes only. A web install now runs in
parts and continues after a proxy cuts it off, and setup and the install and upgrade commands say why the database
connection failed. Web maintenance answers OK to a correct secret even in a flood, and sign-up asks for an email only
when the game needs one and says why it refused. The staff row's first link opens the Grotto, and the race and
specialty buttons, the healer's button and the graveyard's menu after a torment are fixed. The compatible module list
was taken again (323 modules). No upgrade step runs from `1.6.0`. The release cut workflow tagged `v1.6.1` on `main`'s
merge of `dev` (`59676eb`, pull request #118). Notes: [RELEASE-NOTES-1.6.1.md](RELEASE-NOTES-1.6.1.md). Its public
hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## 1.6.0 (2026-12-12)

The second release of Resurrection Enhanced, a MINOR release after `1.5.0`. It brought custom art by Dragonsys for
every portrait and scene, with the scene banners showing the whole picture, a new home page, and a news page laid out
as a newspaper with The Reaper's Ledger. The forest takes fewer clicks, the shops mark upgrades within reach, and the
game warns before forest fights are lost. There is a favor meter, links straight to new mail and posts, and a Privacy
Policy page. Compatible modules from Dragonsys/lotgd-modules now come as data, with an optional signed update. The game
shows "Down for Maintenance" while an upgrade is pending, supports PHP 8.6 and has fixes. Four upgrade steps run from
`1.5.0` (0011 to 0014). The release cut workflow tagged `v1.6.0` on `main`'s merge of `dev` (`420b3ca`, pull request
#86). Notes: [RELEASE-NOTES-1.6.0.md](RELEASE-NOTES-1.6.0.md). Its public hosting status:

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

## 1.5.0 (2026-12-08)

The first release of Resurrection Enhanced, this repository's modified version of Resurrection, after `1.1.0`. It has
two core fixes for modules, one for a module's requirement on the Dragon Point page and one for module preferences in
Preferences. Compatible modules from Dragonsys/lotgd-modules install from the Modules page, the art is recolored in a
blue palette, and there is a green L icon. The footer's version line names this version, links its source and credits
Resurrection, and the project has its own version numbers from `1.5.0`, following SemVer 2.0.0. It adds no upgrade
step. Its version was set on 2026-12-08, and it was tagged `v1.5.0` the same day on `main`'s merge of `dev` (pull
request #4). Notes: [RELEASE-NOTES-1.5.0.md](RELEASE-NOTES-1.5.0.md). Its public hosting status:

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
