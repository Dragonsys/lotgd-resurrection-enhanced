# Changes from 1.1.2

The ledger of deliberate changes from Legend of the Green Dragon 1.1.2 DragonPrime Edition that a player, an
administrator or an operator can notice. Every such change gets one entry: the area, 1.1.2's
behavior, the new behavior, why, and the source of the evidence. The 1.1.2 behavior is read from the
`historical-source-1.1.2` tag.

Started on 2026-10-30 (Phase 5 task 2). The entries before Phase 5 are seeded from the evidence docs where each change
was recorded at the time; they cite those docs and do not re-derive them. The detail, tests and CI runs are in the
cited doc. The entries up to maintenance task 24 are Resurrection's, and the records they cite (the phase, task and
checkpoint documents) are Resurrection's too: they are in this repository's history and in Resurrection's repository
at the tag `v1.1.0` (`docs/README.md`, "The original project's records"); "Now" in them means as of that task.
This version's entries, from maintenance task 25, cite the records in `docs/`. They follow the entries up to task 24
and run newest first, roughly by task number. From task 34 on, an entry is a short note on what the behavior was before
the task, what it is now, and why. The earlier behavior is this version's own before the task, not always 1.1.2's, and
the closing sentence names the task's record. Changes that only make old behavior work on modern PHP or databases, with the same result for
the player (the many PHP 8 and MySQL 8.4 fatals fixed in Phase 3), are recorded in their docs and not repeated here.

## Removed or disabled surfaces

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| LoGDnet | `logdnet.php` and `images/logdnet.php` registered the server with the LoGDnet network; the footer generated a remote registration script | Removed; a request finds no page (404). The legacy settings are inert | Remote network service with no safe replacement | `SECURITY-STATUS.md` (S03; "2026-10-24: disabled endpoints removed"), `UNNECESSARY-FILES-20261024.md` ("License and dead weight"), `9fb11a6` |
| Raw SQL / PHP console | `rawsql.php` ran SQL and PHP typed by an administrator | Removed (404) | A web console that runs arbitrary code | `SECURITY-STATUS.md` (S09), `UNNECESSARY-FILES-20261024.md`, `9fb11a6` |
| Payments | `payment.php` (PayPal notifications), footer PayPal buttons, `paylog.php` | Removed (404); the PayPal and LoGDnet setting declarations and defaults removed (stored rows kept); the user editor's "Manage Payment Log" flag hidden | Historical payments are disabled; no payment account is connected | `SECURITY-STATUS.md` (S10), `UNNECESSARY-FILES-20261024.md` ("License and dead weight", "Dead weight, round 2"), `9fb11a6`, `2e0c948` |
| Source viewer and the "View PHP Source" link | `source.php` showed the server's PHP files in a popup | `source.php` removed (404). The footer link opens the public source repository named by the `sourceurl` setting (http or https only, escaped) | Showing server files is unsafe; the license is honored by linking the published source | `SECURITY-STATUS.md` ("Source viewer"), `UNNECESSARY-FILES-20261024.md` ("License and dead weight"), `9fb11a6` |
| Password recovery | "Forgotten Password" link and `create.php?op=forgot` / `op=val` reset by a password-derived value | Link removed; `op=forgot` is an unknown op (400), `op=val` answers 410. No recovery until a modern token and email flow exists | The 1.1.2 reset was password-derived and insecure | `MODERN-CORE-CHECKPOINT-20260913-PHASE2.md` ("Recovery"), `SECURITY-STATUS.md` (S05), `UNNECESSARY-FILES-20261024.md` ("Dead weight, round 2"), `2e0c948` |
| Web installer | `installer.php` installed and upgraded the game in the browser, in stages | `installer.php` answers 403; the web stages are removed. Install from the command line (`php scripts/install.php`); the not-installed and "Upgrade Needed" pages name the command | A web installer on a live server is an attack surface | `UNNECESSARY-FILES-20261024.md` ("Dead weight, round 2", "Installer pages"), `MODERN-INSTALLATION.md`, `2e0c948`, `754bf14` |
| Developer notes and unused files | `TODO.txt`, `AFTERUPGRADE.txt`, `BUG FIXES.txt`, `CHANGELOG.txt` and 21 unused files shipped | Removed from the shipped tree; each kept byte for byte at the tag | Dead weight | `UNNECESSARY-FILES-20261024.md`, `acb31f6`, `9fb11a6` |

## Accounts and security

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| Passwords | MD5 hashes, hashed in the browser; the stored hash could be replayed | `password_hash()` / `password_verify()`; a password of 12 to 72 bytes; the stored hash is not accepted as a password; login, password change and logout revoke older sessions | Credential security | `MODERN-CORE-CHECKPOINT-20260913-PHASE2.md` ("Password API" to "Revocation"), `SECURITY-STATUS.md` (S05) |
| Forms and state-changing links | Many actions ran on a GET link and could be replayed | Every state change is a POST with a CSRF token, and most with a one-use intent bound to what was shown; a GET only asks or shows. Examples: the module manager, the MoTD editor and votes, the healer, the mercenary camp, the gypsy's seance, the admin tools | Request forgery and replay | `CORE-ROUTE-SECURITY.md`, `ROUTE-INVENTORY-20261022.md`, `MODULE-MANAGER-AUTHORITY-20261017.md`, `SERIALIZED-SCHEMAS-PART5-20261022.md`, `RESCAN-TASK2-20261022.md` |
| Modules | Any module file could be installed, including by a forced request | Only the 24 bundled modules install; every lifecycle operation is a POST with CSRF and a one-use intent; uninstall reports what it removed | Installed modules are trusted code | `MODULE-MANAGER-AUTHORITY-20261017.md`, `SECURITY-STATUS.md` (S04), `43bcdc4` |
| Player ID cookie | Any `lgi` cookie value became the stored `uniqueid` | Only the generated 32-hex format is stored | Stored value from the client | `BAN-MESSAGE-AND-ID-COOKIE-20261016.md`, `55ec6c2` |
| Bio return link | `bio.php` returned to any page the request named | Only to known on-site pages | Open redirect | `RESCAN-TASK2-20261022.md`, `107ce87` |
| Mail notification link | `http://` plus the request's `Host` header: a forged Host put any address into the recipient's email | The configured, validated `serverurl`; `serverurl` is never saved from a request | Link spoofing | `RESCAN-TASK2-20261022.md`, `COMPLETION-REPORTING-20261017.md` |
| Admin repair | No repair path for a damaged stored value | `user.php?op=repair` shows the stored values that fail their schema and repairs each with a POST, CSRF and a one-use intent, logged | Damaged serialized state stops a page instead of being silently reset | `RESCAN-TASK3-20261023.md`, `54e22e6` |

Later change to the Modules row: since maintenance task 26 a module on the compatible module list installs too, when
its files are exactly the tested ones. The list is copied from Dragonsys/lotgd-modules and can be updated from GitHub
(tasks 53 and 57), and the Cities module and `cityprefs` may be on it (task 98). Since maintenance task 118 the
bundled set has 26 modules, among them the Villages module, which does the Cities module's job.

## Gameplay and display

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| Name after a dragon kill | A name that grew past the 60-character column with its new title was cut short by non-strict MySQL | The old name and title are kept and the kill completes (under strict SQL the cut became a 500 that rolled back the kill) | Strict SQL; the title and user editors' rule | `RESCAN-TASK2-20261022.md`, `107ce87` |
| Referer list | Showed only its first site (the site loop's counter was reused) | Shows every site | 1.1.2 defect | `RESCAN-TASK2-20261022.md`, `107ce87` |
| Copyright line on the not-installed, database error and "Upgrade Needed" pages | Those pages ran before the footer values were set and showed no copyright line | They show the normal footer with the copyright line | The license requires the credit on every page | `UNNECESSARY-FILES-20261024.md` ("Installer pages"), `754bf14` |
| Footer version | "Version: 1.1.2 Dragonprime Edition" | Resurrection's own version (`1.0.0-dev` today), crediting the 1.1.2 base; the shown version is no longer the install marker | Resurrection has its own version numbers | `PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md`, `VERSIONING.md`, `ca4e660` (accepted through `86f8e74`) |

Later change to the Footer version row: the footer and the home page show "Version: Resurrection Enhanced" with the
version, and the name and the version are one link to the source (maintenance tasks 28 and 29). Task 30 added the
credit "based on Resurrection by Phoenix 2:33 LLC and Jim Lunsford". The number is in `src/Version.php`, and
`1.0.0-dev` is long gone.

## Install, upgrade and local play

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| Fresh install | The web installer; modules installed and activated by hand afterwards | `php scripts/install.php` into an empty database only; it activates the 23 recommended bundled modules by default (`--modules=none` opts out), can write the config file (`--write-config`, 0600, outside the served directory unless asked), and creates the administrator | A fresh install ready to play | `PHASE4-TASK1B-FRESH-INSTALL-20261029.md`, `MODERN-INSTALLATION.md`, `504b5aa` |
| A 1.1.2 database | The installer upgraded it in place | Refused: "unsupported", nothing changed. There is no 1.1.2 migration; installs are fresh only | Jim's decision, 2026-10-24 | `PHASE4-TASK1B-FRESH-INSTALL-20261029.md`, `ROADMAP.md` (Phase 4 decisions), `504b5aa` |
| Upgrades | The installer compared `installer_version` and ran its upgrade statements | Numbered steps in `upgrades/` recorded in an `upgrade_steps` ledger, run by `php scripts/upgrade.php` (`--dry-run`, `--backup-confirmed`); "Upgrade Needed" when behind; a downgrade refused; `cron.php` refuses a database that is not current; `installer_version` no longer written | Every release must upgrade cleanly from the one before | `PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md`, `ca4e660`, `86f8e74` |
| Local play | None | `python3 scripts/local-play.py up` runs a local game in Docker (127.0.0.1 only), for play and development, never hosting | One-command local setup | `PHASE4-TASK3-LOCAL-SETUP-20261029.md`, `0c39020` |

## Phase 5: Resurrection UI

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| Color codes (landed in task 3, with the new default template) | Each skin's CSS gave the codes its own colors, mostly saturated web colors for light text on dark or light grounds (jade: `` `1 `` `#0000FF`, `` `~ `` `#000000`, `` `@ `` `#00FF00`) | Same codes, same classes, same meanings; new values from `UI-DESIGN-SPEC.md` in `assets/ui/tokens.css`, each 4.5:1 or better on the panel and raised colors. `` `~ `` (black) becomes a dark warm grey, readable on the dark UI | Jim's new UI (2026-10-30); readable contrast on every code | `UI-DESIGN-SPEC.md` ("Color codes"), `PHASE5-TASK2-TOKENS-20261030.md` |
| Default look of every page | The `jade` skin (`templates/jade.htm`): the installer's `defaultskin` and the fallback in `prepare_template()` and `loadtemplate()`, a table layout with GIF corners, nav at the left and the character table at the right, `HTML 4.01 Transitional` | The Resurrection UI (`templates/resurrection.htm`, `assets/ui/resurrection.css`) is the installer default and both fallbacks, also the skin a template error falls back to and the skin pickers' default: a header bar (wordmark; mail, MoTD and petition as controls), three columns (nav groups, the page title over the page in a card, the character sections as cards), a footer with the original credit line, a Credits link, the Source link, the version and the page time; an HTML5 page in the self-hosted fonts and the spec's colors. The columns stack on a narrow screen without sideways scroll. Every page part and tag the code uses is in it; what pages do is unchanged. The 18 old skins stay selectable (home page and Preferences) until task 15. No release exists yet, so an existing install keeps its stored `defaultskin` and no upgrade step is needed | Jim's new UI (2026-10-30) | `PHASE5-TASK3-TEMPLATE-20261030.md`, `UI-DESIGN-SPEC.md` |
| Color code palette, quieter (task 4) | As above (each skin's saturated colors) | Task 2's values replaced by a quieter set: the same codes, classes and meanings, lower saturation, pulled toward parchment. Jim approved 17 values; the other 24 were retuned by the same rule and kept distinct. Each still clears 4.5:1 on the panel and raised colors | Jim, 2026-10-30, after the task 3 screenshots | `PHASE5-TASK4-HEADER-FOOTER-20261030.md` ("The palette"), `UI-DESIGN-SPEC.md` |
| Character panel values | Gold: `getcharstats()` writes each value as `` `^ `` (light yellow) | `--text` (parchment), bold; the bonus (`` `@ ``) and penalty (`` `$ ``) colors and any other code in a value unchanged. CSS only, scoped to the character panel | Jim, 2026-10-30 | `PHASE5-TASK4-HEADER-FOOTER-20261030.md` |
| Mail link | The text link "Ye Olde Mail: N new, M old" (highlighted with unread mail), opening `mail.php` in a popup window by script | An envelope icon with the label "Mail" and the unread count as a badge (none at zero); the full sentence is its accessible name and tooltip. A real link to `mail.php` in a new tab; on a desktop with a mouse it still opens the popup window. Translation: "Ye Olde Mail: %s new, %s old" (`common`) is still used; "Mail" is a new key in `common` | Readable on a phone, works without script, the count as data | `PHASE5-TASK4-HEADER-FOOTER-20261030.md` ("Header controls") |
| MoTD link and automatic MoTD | An unread MoTD item opened `motd.php` in a popup window on every page load (its exception list for a few pages never applied in 1.1.2: the check read `$nopopup`, not `$nopopups`), and highlighted the "MoTD" link | Never opened automatically; the MoTD link (a scroll icon, label "MoTD") gets a dot badge and the accessible name "MoTD (unread)" until it is read, on every page. Same real-link behavior as mail. Translation: "MoTD (unread)" is a new key in `common` | Popup blockers stop the automatic window anyway, and a phone has none | `PHASE5-TASK4-HEADER-FOOTER-20261030.md` |
| Petition link | Text link "Petition for Help" opening `petition.php` in a popup window by script | A help icon with the same label (same key, `common`); same real-link behavior as mail | One header style | `PHASE5-TASK4-HEADER-FOOTER-20261030.md` |
| Popup pages and the game page's navs | A popup page (mail, MoTD, petition, translator) saved the navs it added (the MoTD commentary's refresh links) into the account's allowed navs, so opening the MoTD changed what the game page allowed | A popup page keeps the game page's allowed navs exactly as they were (`popup_footer()`); popup pages run outside forced navigation and never needed their own | Opening a header link must never change the game page's navigation | `PHASE5-TASK4-HEADER-FOOTER-20261030.md` |
| Footer Credits link | None in 1.1.2's skins; task 3's footer linked "Credits" (`about.php`) on every page, which was a bad nav for a signed-in player outside home and news | Shown only where `about.php` is allowed: always signed out; signed in only on a page that allows it (home, news), using that exact nav. The 1.1.2 credit line stays on every page. Translation: "Credits" is a new key in `common` | Never a bad nav, never a way out of a fight | `PHASE5-TASK4-HEADER-FOOTER-20261030.md` |
| Time to the next new day | Shown only on the home page ("Next new game day in: ...") | Also in every page's footer: "Next new day in 3h 13m", from `secondstonextgameday()`, as text. Translation: "Next new day in %sh %sm" is a new key in `common` | The approved mockup | `PHASE5-TASK4-HEADER-FOOTER-20261030.md` |
| Resurrection attribution | None | "A Phoenix 2:33 LLC Project by Jim Lunsford" (links to phoenix233.com and jimlunsford.com) on its own line under the 1.1.2 credit line, on every page and popup of the Resurrection UI; `NOTICE` and `README.md` state the credit. The 1.1.2 copyright line, its values and its checks are unchanged | Jim, 2026-10-30; the credit section 4 of CC BY-NC-SA 2.0 requires in an adaptation. Wording pending legal review before release | `PHASE5-TASK4-HEADER-FOOTER-20261030.md` ("Attribution") |
| Headings that repeat the page title | 22 pages and modules printed the page title again as a centered bold heading at the top of the text (the village printed "<Village> Square" under the page title "<Village> Square") | Removed; the page title above the text is the heading. The text that follows is unchanged. Translation: the village text (`village`) and Romar's text (`module-racehuman`) are new keys, since the heading was inside them; the others remove a second use of a key the page title still uses | Jim, 2026-10-30 | `PHASE5-TASK4-HEADER-FOOTER-20261030.md` ("Repeated headings", the list) |
| Scene banners | None: no skin showed a picture of the place | A scene banner across the top of the content card on every player page (`src/Ui/Art.php`): the village on the home page and in the village, the forest in the forest and its fights, the fallback night forest on every other player page; none on popups, superuser and editor pages, or the operator pages. Alt text is the place's name (the village's name, "The Forest", the page's title for the fallback). New translation key "The Forest" (namespace `scenes`). Only the Resurrection template has the slot; the 1.1.2 skins show nothing | Jim, Phase 5 (original art, task 5) | `PHASE5-TASK5-IMAGES-20261030.md` |
| Race portraits | None | The signed-in player's race portrait at the top of the character panel beside their name and race (64px), and in the header on a phone (44px): human, elf, dwarf, troll, or the unknown traveller for any other race or none (a race not chosen yet, stored as `''` or `0`, is named "Horrible Gelatinous Blob", `RACE_UNKNOWN`, as the panel names it). The Name and Race rows of the panel are unchanged | Jim, Phase 5 (task 5) | `PHASE5-TASK5-IMAGES-20261030.md` |
| `scene` module hook | None | A new hook: on a player page a module gets `script`, `scene` and `alt` and may name another file in `assets/scenes/` for its pages (with its own alt text) or `''` for no scene; a name with no file is ignored. Not called on popups, superuser, editor or operator pages | Third-party places need not be stuck on the fallback scene | `PHASE5-TASK5-IMAGES-20261030.md` |
| Location scenes (task 12) | None: no skin showed a picture of the place | Each place's page shows its own scene instead of task 5's fallback: the inn, the bank, MightyE's weapons, Pegasus armor, the healer, the gardens, the curious rock (the Veteran's Club too), Bluspring's training, Merick's stables, the mercenary camp, the gypsy tent (the seance too), JCP's lodge, the clan halls, the graveyard, the land of the shades, the dragon's lair (`dragon.php`) and the fields (`pvp.php`). Bundled module pages show the place they happen in: Cedrik's potions, Dag's bounties, the drinks, Violet and Seth, and Seth's song the inn; Crazy Audrey's visit the village; the outhouses the forest; the drink editor none; every other module page the fallback. Alt text is the place's name: the inn's from the `innname` setting (so a renamed inn is named anew, also on the module pages there), the others from the village's nav labels. New translation keys (namespace `scenes`): "Ye Olde Bank", "MightyE's Weaponry", "Pegasus Armor", "Healer's Hut", "The Gardens", "Curious Looking Rock", "Bluspring's Warrior Training", "Merick's Stables", "Mercenary Camp", "Ze Gypsy Tent", "JCP's Hunter Lodge", "Clan Halls", "The Graveyard", "Land of the Shades", "The Green Dragon's Lair", "The Fields". The `scene` hook is unchanged; it is asked with the place's scene. Only the Resurrection template has the slot; the 1.1.2 skins show nothing | Jim, Phase 5 (original art, task 12: the scenes approved 2026-11-01) | `PHASE5-TASK12-SCENES-20261105.md`, `UI-DESIGN-SPEC.md` ("Location scenes") |
| Foe portraits (task 14) | None: a fight named the foe in text alone | In the Resurrection template each foe's fighter card shows its portrait, 80px wide, beside its name and level (`assets/portraits/`, original art drawn from a parts kit): a forest or graveyard creature its own, by `creatureid`, for each of the 288 creatures a fresh install seeds; a training master its own, by `masterid`, for the 14 seeded masters; the Green Dragon its own; a PvP victim the race portrait of their race (task 5's, the unknown one for any other race); with several foes each card its own. A creature that is not seeded (one added in the creature editor, one a module builds, the forest's "evil doppleganger" when no creature fits) and a master added in the editor get the fallback of the creature type a module names (the `creatureportrait` hook), or the unknown fallback. A seeded creature renamed in the editor keeps its id's portrait, and so does an "Elite" or other prefixed forest foe. The alt text is the foe's name as the card shows it (master 5's seeded name holds the replacement character U+FFFD where 1.1.2's file lost a byte, "Un?lith" as shown, and keeps it). The player's card has none. No translation key is added. Only the Resurrection template has the slot; the 1.1.2 skins are unchanged | Jim, Phase 5 (original art, task 14: the portraits approved 2026-11-05) | `PHASE5-TASK14-PORTRAITS-20261105.md`, `UI-DESIGN-SPEC.md` ("Foe portraits") |
| `creatureportrait` module hook (task 14) | None | A new hook: for a foe with no portrait of its own (not a PvP victim, the Green Dragon, a seeded creature or a seeded master) a module gets `creature` (the foe as the fight stores it), `fight` (the fight's type, `forest`, `graveyard`, `train` or a module's) and `type` (`unknown`), and may set `type` to one of humanoid, beast, undead, spirit, monster, demon, construct, plant, dragon; anything else is unknown. Asked only in the Resurrection template, once per card | Third-party creatures need not all be the unknown traveller | `PHASE5-TASK14-PORTRAITS-20261105.md` |
| Home page's newest resident with none stored | Printed nothing: `newestplayer` read as `""`, which PHP 5 compared equal to 0, so the name stayed empty | Printed nothing again. Between `a6957a4` (Phase 2, 2026-09-13) and Phase 5 task 5 the home page printed "The newest resident of the realm is: 0": that commit's `(int)` cast made the empty setting `0`, and the `else` branch printed it as the name | A defect from the cast, found in task 4's screenshots; 1.1.2's behavior restored | `PHASE5-TASK5-IMAGES-20261030.md` |
| Nav hotkeys shown as key badges (task 6) | Each skin marked the hotkey inside the label: the letter highlighted (`` `H ``, class `navhi`), or, when the key was not in the label, "(X) " put before it (or in place of a `__` in the label) | In the Resurrection template every nav with a hotkey shows the key in a 24px badge before a plain label, with no highlight and no "(X) " prefix; the link carries `aria-keyshortcuts` beside `accesskey`, and the badge is hidden from assistive technology, so the link's name is the label alone. A nav without a key shows an empty, outline-free badge space so the labels line up. Which key each nav gets is unchanged (`private_addnav()` decides it on the same text, including the prefix, as 1.1.2 did). The old skins, whose `navitem` part has no `{key}`, render their navs byte for byte as before. A label's color codes are closed at the end of the label instead of running into the next nav | Jim, Phase 5 (task 6, the approved mockup's key badges) | `PHASE5-TASK6-NAVIGATION-20261030.md` |
| Hotkey script (task 6) | `page_footer()` wrote an inline `document.onkeypress` script into `{script}` on every page, one `if` line per key, with each nav's URL inside a JavaScript string | The page carries its key map as JSON data (`<script type="application/json" id="rz-keys">`) and loads the static `assets/ui/keys.js`, which does the same: the same keys, the same targets, the same popup windows; nothing while typing in an input or a textarea, or with Alt or Ctrl held, as in 1.1.2. A page with no hotkey carries neither. All skins get the new script. Every nav is still a plain link, so the game works without JavaScript | No inline executable script for keys; a URL is data, never pasted into code | `PHASE5-TASK6-NAVIGATION-20261030.md` |
| Nav column on a page with no nav (task 6) | Every skin drew its nav area on every page, empty when the page had no nav (a forest fight, whose actions are forms since Phase 3) | In the Resurrection template the nav column is left out when the page has no nav item, heading or help text and nothing in the `{navad}` slot, and the content takes its space. Old skins unchanged | The approved layout: no empty card | `PHASE5-TASK6-NAVIGATION-20261030.md` |
| Nav rows (task 6) | Each skin's own nav links | In the Resurrection template: rows at least 44px tall across the nav card, 8px radius; hover and keyboard focus darken the row to `--ground` (not `--raised`, so the badge outline keeps 3.26:1) and focus keeps the focus ring | The approved mockup and the 3:1 outline rule | `PHASE5-TASK6-NAVIGATION-20261030.md` |
| Character panel layout (task 7) | Label/value rows in titled sections: "Vital Info" (name, level, hitpoints, turns, attack, defense, spirits, race), "Companions", "Personal Info" (gold, gems, experience), "Equipment Info" (weapon, armor, mount), then "Buffs" | In the Resurrection template one card from the top: the race portrait, the name (Cinzel 700, 20px) and "Level 7 Elf · Mystical Powers" (level, race, and the specialty when the player has one, from the `specialtynames` hook); the hitpoints and experience bars; six stat tiles in two columns (turns, spirits, attack, defense, gold, gems); the equipment rows (weapon, armor, the mount when there is one). Then buffs, companions (rows as before) and every row a module added, in its section. The name, level and race rows are gone (they are in the card). Bonus, penalty and temporary-stat notes keep their colors. Phone: stacks as before. The old skins render their panel byte for byte as before | Jim, Phase 5 (task 7, the approved mockup) | `PHASE5-TASK7-CHARACTER-PANEL-20261030.md` |
| Hitpoints and experience as bars (task 7) | Hitpoints as text ("63/70"); experience as a bare number, with no sign of what the next level needs | Two bars, each with its label and "current / max" as text: hitpoints against the maximum (`--health`), experience against what the next level needs, `exp_for_next_level()` (`--accent`). The numbers are the stored ones; the fill stops at 100% (hitpoints above the maximum from buffs or healing, experience past the next level before training) and at 0%. At level 15, where no level follows, the experience bar is full with the experience alone and the game's own words under it: "Seek Out the Green Dragon" (the forest's nav, namespace `forest`) while the dragon can still be sought today, otherwise "None in the land are mightier than you!" (what `train.php` says on reaching level 15, namespace `train`) | The approved mockup; a bar says how far to go, and the cap has no "max" | `PHASE5-TASK7-CHARACTER-PANEL-20261030.md` ("Level cap") |
| The dead's panel (task 7) | Soulpoints ("40/85", maximum level × 5 + 50), torments, psyche and spirit in place of hitpoints, turns, attack and defense; favor in place of gold | The same meanings in the same components: a soulpoints bar, and torments, spirits ("DEAD"), psyche, spirit, favor and gems as tiles | Keep what the dead see; one set of components | `PHASE5-TASK7-CHARACTER-PANEL-20261030.md` |
| Character panel icons (task 13) | None: every skin showed the panel's labels as text alone | In the Resurrection template a 16px line icon (`assets/icons/`, original art) before each standard label: the six tiles (alive turns, spirits, attack, defense, gold, gems; dead torments, spirits, psyche, spirit, favor, gems), the hitpoints bar (soulpoints when dead) and the experience bar, the weapon, armor and mount rows, and the Buffs and Companions headings; the phone header's two bars get the same icons. Each is decorative (`alt=""`, `aria-hidden="true"`): the label stays beside it, as before and translated as before. A row a module adds has none unless its label is a standard stat's ("Gold", say), and a missing file shows nothing. No translation key is added. The 1.1.2 skins render their panel byte for byte as before | Jim, Phase 5 (original art, task 13: the icons approved 2026-11-05) | `PHASE5-TASK13-ICONS-20261105.md`, `UI-DESIGN-SPEC.md` ("Character panel", Icons) |
| Race not chosen yet (task 7) | A stored `RACE_UNKNOWN` showed as "Horrible Gelatinous Blob" (a stored `0`, the column's default, as "0"; task 5 named both "Horrible Gelatinous Blob") | "Not chosen yet", in the panel's subtitle and as the unknown portrait's alt text (panel and phone header). New translation key "Not chosen yet". `RACE_UNKNOWN` itself and what is stored are unchanged | Jim, task 7: say what it means | `PHASE5-TASK7-CHARACTER-PANEL-20261030.md` |
| Mount row label (task 7) | "Creature" | "Mount" in the new panel's equipment rows (new translation key). The row a module reads or sets is still `getcharstat("Equipment Info", "Creature")` | The approved mockup's wording | `PHASE5-TASK7-CHARACTER-PANEL-20261030.md` |
| New panel translation keys (task 7) | None | "Level %s %s" (the subtitle: level, race; the specialty follows after " · "), "Not chosen yet", "Mount", and the two level-cap lines above. The bar, tile and equipment labels are translated as plain words ("Hitpoints", "Soulpoints", "Experience", "Turns", "Torments", "Spirits", "Attack", "Defense", "Psyche", "Spirit", "Gold", "Favor", "Gems", "Weapon", "Armor"), where 1.1.2's rows used "`` `& ``Hitpoints`` `0 ``" and so on, so they are new keys too. Module rows and section titles are translated as `getcharstats()` translates them | Translators see the new strings | `PHASE5-TASK7-CHARACTER-PANEL-20261030.md` |
| Phone order (task 8) | No phone layout: each skin was a fixed table (jade: navs left, text center, character table right), shrunk or scrolled sideways on a phone. The Resurrection template until task 8 stacked its columns in source order below 900px: the navs first, then the text, then the panel | Below 900px (phones and tablets) the page title, scene, story and forms come first, then the page's navs, then the character panel, then (on a phone) the More section, then the footer. The order is the stylesheet's; the page's source order, nav column first with the skip link, is unchanged, so the desktop page and the 1.1.2 skins are as before. Tablets (600 to 900px) keep the desktop header and nav rows | The approved phone mockup: the story first | `PHASE5-TASK8-PHONE-20261031.md` |
| Phone header (task 8) | None (each skin's banner at any width) | Below 600px, signed in, the header is the character: the race portrait, the name on one line, "Level 7 Elf · 14 turns · 1,247 gold" ("· 6 torments · 40 favor" when dead), the mail control with its badge, and compact HP (Soul when dead) and XP bars with their numbers. The wordmark row is hidden then. Signed out and in popups the wordmark stays, on one line, shrunk to fit. The character panel below is unchanged | The approved phone mockup | `PHASE5-TASK8-PHONE-20261031.md` |
| Nav tiles on a phone (task 8) | Each skin's nav links | Below 600px each nav is a tile in a two-column grid (48px or taller, `--panel` fill, 1px border, 8px radius), its key badge hidden (no keyboard); the hotkeys, the links and what each allows are unchanged | The approved phone mockup | `PHASE5-TASK8-PHONE-20261031.md` |
| Phone tab bar (task 8) | None | Below 600px a bar fixed to the bottom with up to four tabs, each an anchor on the same page, never a link to another page: Go (the page's navs, when the page shows them), Character (the panel, signed in), Talk (the page's commentary, only when it rendered), More (the More section). The page is padded so the footer is never under it. None in popups, on operator pages or in a 1.1.2 skin. The mockup's "Village" tab is not used | Jim, 2026-10-31: a fixed "Village" link would break forced navigation (a player may follow only the navs the current page allowed); in-page anchors are safe on every page | `PHASE5-TASK8-PHONE-20261031.md` |
| More section (task 8) | None | After the character panel on a phone, a "More" card with the MoTD and Petition for Help controls, labelled, and the Credits link where the footer's rule (task 4) allows it. The same links stay in the header and footer; above 600px the section is hidden. Not in popups | The More tab's target; the header's labels are hidden on a phone | `PHASE5-TASK8-PHONE-20261031.md` |
| Commentary anchor (task 8) | None | `viewcommentary()` prints an empty `<span id="rz-talk">` before the page's first commentary, once a page and only in the Resurrection template (the Talk tab's target). The commentary itself is unchanged | The Talk tab | `PHASE5-TASK8-PHONE-20261031.md` |
| Tap targets on a phone (task 8) | Each skin's own sizes | Below 600px, 44px or more in both directions: the footer's Credits and source links, the attribution's two links (taller only, never smaller or hidden), a form's buttons, the commentary's paging links (First Unseen, Previous, Refresh, Next, Last Page) and the mail popup's Inbox and Write links. The skip link is 44px tall at every width | The spec's 44px touch targets | `PHASE5-TASK8-PHONE-20261031.md` |
| New phone translation keys (task 8) | None | "%s turns", "%s gold", "%s torments", "%s favor", "HP", "Soul", "XP" (the phone header), and "Go", "Character", "Talk", "More" (the tab bar, `common`) | Translators see the new strings | `PHASE5-TASK8-PHONE-20261031.md` |
| Buttons (task 9) | Each skin's own button look (jade: a grey bevelled box) | In the Resurrection template two kinds, both 44px tall with an 8px radius: primary (gold fill, dark label, bold), at most one per form, and secondary (no fill, outlined). Primary on: log in, create a character, bank deposit, borrow and withdraw, each weapon and armor shop buy, the inn's room, the healer's heal, commentary Add, preferences Save, mail Send; every other button is secondary. Preferences' Delete Character is secondary with a red outline. Buttons side by side keep an 8px gap and wrap. In a 1.1.2 skin every button's markup is unchanged, byte for byte | Jim's task 9 brief: one clear action per form | `PHASE5-TASK9-FORMS-20261031.md`, `UI-DESIGN-SPEC.md` ("Buttons") |
| Shop item buttons (task 9) | The weapon and armor shops listed each item as an underlined link (`<a href='weapons.php?op=buy&id=…'>`; Phase 3 made each a POST form with a link-styled button) | In the Resurrection template each affordable item's button is a primary button; an item the player cannot afford is plain text, as before. The 1.1.2 skins keep the link-styled button | A shop's purchase is its primary action | `PHASE5-TASK9-FORMS-20261031.md` |
| Inputs (task 9) | Each skin's input look | In the Resurrection template text inputs and selects are 44px tall (a textarea taller), on the panel color (never the raised one), with a 3:1 outline, an 8px radius and the focus ring; placeholder text in the muted color (6.76:1). Checkboxes and radios sit in their label, which is the 44px tap target | Jim's task 9 brief | `PHASE5-TASK9-FORMS-20261031.md`, `UI-DESIGN-SPEC.md` ("Inputs") |
| Form labels (task 9) | Most inputs had only the text printed before them, no `<label>`: `showform()` (preferences and every settings form), create a character, the bank, mail, petition and the commentary box | Every input on those pages has a real `<label for>` or sits inside its `<label>`, in every skin: clicking the text focuses the input and screen readers name it. `showform()` gives each control an id (`showform<n>-<key>`) and labels each choice of a checklist, radio or bitfield. The mail address form's label reads "Address: To:" (one translated string, as before). The text and its colors are unchanged; the labels are new elements around them. Admin and editor forms are left for task 11 (listed in the evidence) | Accessibility (the spec: labelled inputs) | `PHASE5-TASK9-FORMS-20261031.md` |
| Preferences tabs (task 9) | `showform()` printed an inline script that drew `<div>` tabs (`onClick`, yellow text for the active one) and hid the other sections; without JavaScript every section showed | In the Resurrection template the server draws the tabs: a tab list of 44px buttons, the chosen one gold with `aria-selected="true"`, each controlling its section; the static `assets/ui/showform.js` shows the list and the chosen section and moves between tabs with a click or Left, Right, Home and End. Without JavaScript every section shows, as before. The section a save returns to (`showFormTabIndex`) works as before. No inline handler or script. A 1.1.2 skin keeps 1.1.2's script. On a phone each label sits above its control | Jim's task 9 brief: no inline handlers; keyboard use | `PHASE5-TASK9-FORMS-20261031.md`, `UI-DESIGN-SPEC.md` ("Tabs") |
| Delete Character confirmation (task 9) | An inline `onClick='return confirm(…)'` on the button, in a cell with a magenta background (`#FF00FF`) | In the Resurrection template the same question is asked by `assets/ui/showform.js` (the button's `data-rz-confirm`), and the cell has no background; the button is secondary with a red outline. A 1.1.2 skin is unchanged | No inline handlers | `PHASE5-TASK9-FORMS-20261031.md` |
| Resizeable textarea buttons (task 9) | Each `textarearesizeable` field printed an inline `increase()` script and `onClick` on its + and - buttons | In the Resurrection template the buttons carry `data-rz-resize` and `assets/ui/showform.js` changes the rows, 4 to 49 as before | No inline handlers | `PHASE5-TASK9-FORMS-20261031.md` |
| Tables (task 9) | Each skin drew `trhead`, `trlight`, `trdark` and `trhilight` rows its own way; admin and module tables drew a grid with `bgcolor='#999999'` behind 1px cell spacing | In the Resurrection template: heading rows raised with small uppercase muted labels; body rows a quiet zebra (panel and header colors); the player's own row a gold marker on its left; grid tables 1px border lines; a wide table scrolls inside its own box, never the page; number columns keep their right alignment | Jim's task 9 brief | `PHASE5-TASK9-FORMS-20261031.md`, `UI-DESIGN-SPEC.md` ("Tables") |
| Inline presentation (task 9) | 63 inline `<font>`, `bgcolor=` and `style=` uses in pages and bundled modules, and `` `c ``/`` `> ``/`` `< `` printed `align='center'` and float styles | Classes in the Resurrection template (each listed in the evidence): centered, floated and indented blocks look as before; the narrators' violet, grey, white and gold spans use the palette's code colors (`` `V ``, `` `) ``, `` `& ``, `` `^ ``); `<font size='+1'>` and the user editor's 20px warning are 1.25em; petition bodies' `font-family: fixed-width` (not a CSS family, so 1.1.2 showed the default font) are monospace. A 1.1.2 skin prints 1.1.2's markup, byte for byte. Kept: the about page's module list `bgcolor` (the about page's text stays verbatim; the stylesheet draws it as the other grids), the Gypsy Bandit's stored creature script (data, recognized by its hash) and `showform()`'s 1.1.2 tab script (1.1.2 skins only) | No inline styles; one place (`resurrection_presentation()`) for the old skins' markup until task 15 | `PHASE5-TASK9-FORMS-20261031.md`, `UI-DESIGN-SPEC.md` ("Presentation as classes") |
| Battle screen: fighter cards (task 10) | Each page of a fight listed the fighters as text before the rounds ("Creature's Hitpoints (Level 5): 63", "YOUR Hitpoints: 500") and again after them under "End of Round:" | In the Resurrection template the fight opens with a card per fighter: the player (name, "Level N", HP bar in the health color with "current / max"), then each foe (name in the damage color, "Level N", its weapon in italics, HP bar in the foe color, a 1px foe-colored border). A dead player and their torment show "Soul". A dead foe reads "0 / max · DEAD" ("DEFEATED" in the graveyard); with several foes the target is marked "Target". The numbers are the stored ones. Every fight that runs `battle.php`: the forest, PvP, graveyard torments, training masters, the Green Dragon and module fights. A 1.1.2 skin prints its text lists byte for byte | Jim, task 10 (the approved fight mockup) | `PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md`, `UI-DESIGN-SPEC.md` ("Fighter cards") |
| Foe's maximum hitpoints (task 10) | Not kept: a forest creature's and the Green Dragon's starting hitpoints were overwritten each round; a master's (`trainingmaxhp`) and a PvP victim's (`pvpmaxhp`) were kept by their routes | When a forest fight or the Green Dragon starts, each foe's starting hitpoints are also stored as `creaturemaxhealth` in the fight's stored state (one more key in each foe's array, accepted by `ForestCombatState` and `DragonCombatState` as an optional number from 1). Nothing reads it but the card. A torment's maximum is the value 1.1.2 always gave it (level × 5 + 50). A fight stored before task 10, or a foe added during the fight, shows its hitpoints as a number with no bar | The bar needs a maximum; the stored state was the only clean place | `PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md` ("Foe maximum"), `SERIALIZED-STATE-AUDIT.md` |
| Battle actions (task 10) | Fight, Run, automatic fighting and the specialty skills were forms printed one under another after the rounds (Phase 3 made them forms; 1.1.2 had them as navs) | In the Resurrection template they sit under the cards: Fight as the one primary button with Run beside it, then labelled groups of secondary buttons: "Automatic Fighting", "Special Abilities" with "N uses left" (new key "%s uses left", `battle`), and a superuser's actions. Each is the same form, field, action token and target as before. Module fights that use `fightnav()` keep their links in the nav column. A 1.1.2 skin prints the forms where it did | Jim, task 10 | `PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md` |
| Battle log (task 10) | The rounds ran together as lines, each round after a "Next round:" line, the page headed "~ ~ ~ Fight ~ ~ ~" | In the Resurrection template the "~ ~ ~ Fight ~ ~ ~" divider, "Next round:" and "End of Round:" are left out; the encounter lines ("You have encountered … which lunges at you with …!" first) open the log, then an ordered list with one item per round fought in this request (Fight one, "For 5 Rounds" up to five), each line its own row in its codes' colors, with a quiet 1px divider between rounds and no round label. The list is named "Battle log" (new key). A 1.1.2 skin is byte for byte as before. (Task 10's first commit, a9901d1, headed each item "Round N"; Jim dropped the label in the task 10 fix, so no "Round %s" key ships.) | Jim, task 10 and its fix | `PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md`, `UI-DESIGN-SPEC.md` ("Battle log") |
| Battle result (task 10) | The victory or defeat text (gold, experience, gems, death) followed the last round as more lines | In the Resurrection template it is a box after the log headed "Victory" or "Defeat" (new keys, `battle`), each line a row. The text is unchanged. A 1.1.2 skin is unchanged | Jim, task 10 | `PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md` |
| Commentary list (task 10) | Comments as lines of text, one after another | In the Resurrection template a list, one item per comment: the moderator's Del, the time stamp, the clan tag and name in their colors, and "says," or the emote exactly as before; a 1px line between items. The `viewcommentary` hook still gets each line. The moderation screen keeps 1.1.2's lines until task 11. A 1.1.2 skin is byte for byte as before | Jim, task 10 | `PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md`, `UI-DESIGN-SPEC.md` ("Commentary") |
| Commentary pager (task 10) | "<< First Unseen < Previous Refresh Next > Last Page >>" as links, a missing page as plain text | In the Resurrection template a row of 44px secondary buttons with the same links, keys and targets; a missing page is the same label marked unavailable. The row is named "Comment pages" (new key, `commentary`). Task 8's phone-only sizing of these links is replaced. A 1.1.2 skin is unchanged | Jim, task 10 | `PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md` |
| Commentary draft script removed (task 10) | `previewfield()` printed a script after the comment input (also in mail's write form) that called `input….addEvent('keyup', …)` to save a draft in `localStorage`. No browser has `addEvent`, so the script threw on every page with a comment box and never saved or restored a draft | Removed, in every skin. No player loses a feature: it never ran. The live preview and characters-left text are unchanged | Jim, task 10 | `PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md` |
| Shop item links (task 10) | 1.1.2: each affordable weapon or armor an underlined link. Task 9 drew each as a primary (gold filled) button | In the Resurrection template each affordable item is a link in the accent color, bold, with no fill; its tap area is the whole row, at least 44px tall. Items the player cannot afford stay plain text. The forms, tokens and targets are unchanged. A 1.1.2 skin keeps the link-styled button | Jim's review of task 9 | `PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md`, `UI-DESIGN-SPEC.md` ("Buy lists") |
| Mail popup in italics (Phase 5 task 11, a fix) | The inbox note ("You currently have 3 messages in your inbox. ...") opens `` `i `` and never closes it, so everything after it, down to the end of the popup, was italic; only `popup_footer()`'s tag closer ended it. With mail, 239 of the inbox's 383 characters of text were italic; with an empty inbox ("`` `i ``Aww, you have no mail, how sad.`` `i ``" then the note) all of it | In the Resurrection template the note is a plain `--muted` paragraph (the same translated text, its codes left out), the heading "Mail Box" an `h2`, and no italics are left in the popup: 0 italic characters. The translation keys are unchanged. A 1.1.2 skin prints 1.1.2's text, byte for byte | A runtime display defect (an unclosed code); fixed at its source, `lib/mail/case_default.php` | `PHASE5-TASK11-POPUPS-ADMIN-20261101.md` ("Italics") |
| Mail tabs and inbox (task 11) | Inbox and Write as links in a table; the inbox a table of rows, each with a checkbox and a `newscroll.GIF` or `oldscroll.GIF` icon, then the subject, the sender and the date, each a link to the letter; Check All an inline `onClick` script | In the Resurrection template Inbox and Write are tabs (real links, 44px, the current one `--accent` and `aria-selected`). The inbox is a list, unread first as before: a labelled checkbox; a New badge (an `--accent` outline) on unread letters instead of the GIF icons; the subject as the link; the sender and date in `--muted` under it (plain text, their color codes left out). Check All (`data-rz-checkall`, `assets/ui/showform.js`) and Delete Checked are secondary buttons; same form, fields and target. Modules' extra mail tabs (`mailfunctions`) are tabs too. A 1.1.2 skin is unchanged | Jim's new UI; no inline handlers | `UI-DESIGN-SPEC.md` ("Tabs in popups", "The inbox") |
| Reading a letter (task 11) | "NEW" in bold while unread, then "From:", "Subject:", "Sent:" lines, the body between `uscroll.GIF` and `lscroll.GIF`, then Reply, Delete, Mark Unread, Report to Admin and Previous / Next in a table (an end with no letter as plain text) | In the Resurrection template: the subject as a heading with a New badge while unread, a `--muted` line with the sender and date, the body between two lines (its color codes kept, every tag it opens closed), then Reply as the one primary (on a player's letter only, as before), Delete, Mark Unread and Report to Admin (not on the game's own letters, as before) as secondary buttons, then Previous and Next (an end with no letter marked unavailable). The same letter is marked read; the same forms and links. A 1.1.2 skin is unchanged | Jim's new UI | `UI-DESIGN-SPEC.md` ("The inbox") |
| MoTD items and polls (task 11) | Each item's title and date in bold colors, the body as text, a `<hr>` after it; staff's Edit and Del as links, Del with an inline `confirm()`; a poll's choices as radios with a `rule.gif` image bar each, its width the choice's share of 400 | In the Resurrection template each item is an article: the title in Cinzel, Edit and Del as secondary buttons for staff (Del asks first through `data-rz-confirm`), the author and date in `--muted`, the body in Alegreya with its line breaks. A poll: "Poll:" before its title, its question the legend of a labelled set of radios, each with its count as before and an `--accent` bar (a `progress` of the same share of 400) instead of `rule.gif`; Vote is the primary. Opening the MoTD clears its unread mark as before. A 1.1.2 skin is unchanged | Jim's new UI; labelled controls; no inline handlers | `UI-DESIGN-SPEC.md` ("MoTD items") |
| Petition and translator buttons (task 11) | Submit (petition) and Save & Close (translator tool) as plain buttons | In the Resurrection template each is its page's one primary action; the translator tool's namespace, text and translation have visible labels. A 1.1.2 skin is unchanged | Jim's new UI (one clear main action) | `UI-DESIGN-SPEC.md` ("MoTD items") |
| Staff petition counts (task 11) | `{petitiondisplay}`: the User Editor and Petitions links, then eight counts separated by bars, in colors and bold or italic (Unhandled bold, Closed italic), with no names | In the Resurrection template the same links, then one compact badge a status in the same order, each count named in its `title` and for screen readers; Unhandled (unread) an `--accent` badge, the others outlined. The counts are the same query's. A 1.1.2 skin is unchanged | Jim's new UI; readable counts | `UI-DESIGN-SPEC.md` ("Petition badges") |
| Game settings tabs (task 11) | 1.1.2's `configuration.php` drew the settings with `showform()`, in sections with its tab script. Phase 3 replaced it with the typed settings editor (`lib/typed_editor.php`), which shows every section in one long page | In the Resurrection template the typed editors show their sections as task 9's tabs, one panel a section, each label above its control; no `showFormTabIndex` field is added (the editor takes only the settings it declares). Save stays secondary. What a save does is unchanged. A 1.1.2 skin is unchanged | Jim's new UI | `UI-DESIGN-SPEC.md` ("Admin tables") |
| Admin and editor labels (task 11) | 105 controls on the admin and editor pages (task 9's count) had no label: the mount and companion editors, the MoTD and poll editors, the ban form, the masters, taunt, bad word, donation, clan rename, module, translator and untranslated text forms, the search boxes and the moderation checkboxes | In the Resurrection template each has a label: the label text the page already prints, bound to its control, or a label for screen readers only where the page prints none (a row's checkbox: "Select this comment", "Select module: name"; a pair's second box). The moderation page's comment box is named "Comment" for screen readers. A 1.1.2 skin prints exactly what it did (the helpers print nothing there) | Accessibility (Phase 5 plan) | `PHASE5-TASK11-POPUPS-ADMIN-20261101.md` ("Labels") |
| Moderation list (task 11) | `moderate.php` printed the comments as lines, each with its checkbox and Ban link | In the Resurrection template the moderation page uses task 10's commentary list: one item a comment, its labelled checkbox and its Ban link first, the same links and forms. A 1.1.2 skin is unchanged | Jim's new UI | `UI-DESIGN-SPEC.md` ("Admin tables") |
| Admin tables on a phone (task 11) | The admin tables were as wide as their columns | In the Resurrection template every admin table scrolls in its own box and no admin page scrolls sideways on a 390px phone (a label for screen readers only could widen the companion editor's page to 474px; the table box now holds it) | Jim's new UI | `UI-DESIGN-SPEC.md` ("Admin tables") |

Later changes to the rows above. The rows stay as written, as the record of their task, and each note below names the
later task that replaced what they say.

Pop-up windows (the rows "Mail link", "MoTD link and automatic MoTD", "Petition link", "Popup pages and the game
page's navs", "Hotkey script (task 6)", "Tap targets on a phone (task 8)", "More section (task 8)", "Mail popup in
italics", "Mail tabs and inbox", "Reading a letter", "MoTD items and polls" and "Petition and translator buttons"):
maintenance task 99 (issue #97) took the windows away. The header's Mail, MoTD and Petition controls are plain links
in the same window. Mail, the MoTD, Petition for Help with its F.A.Q. and, for staff, the Translator Tool are pages
of the game in the middle column, each ending with its way back: "Return to the game", "Return to the Village",
"Return to the Forest" or "Return to the Shades" where the page the player left allows it, and "Login Page" for a
visitor. The page the player left keeps its allowed navs, as the pop-up frame kept them. What these rows say about
the tabs, the inbox, the MoTD articles and polls, the buttons and the 44px targets holds on those pages.
`assets/ui/keys.js` has the one action `go`, and the "open" and "popup" actions are gone. `popup_header()` and
`popup_footer()` stay only for a module's own small-frame page.

Attribution (the row "Resurrection attribution" here and "Attribution line check" in the close-out): maintenance
task 30 replaced the line "A Phoenix 2:33 LLC Project by Jim Lunsford" with the credit "based on Resurrection by
Phoenix 2:33 LLC and Jim Lunsford". It has three links and sits in the footer's version line and, on its own line, in
the popup footer. The template check (`SafeFrame::hasAttribution()`) looks for the new credit in both.

The header (the rows "Default look of every page" and "Phone header (task 8)"):
maintenance task 144 (issue #232) replaced the game's name in text, two lines in the Cinzel face, with the banner, a
picture of the name in gold lettering beside a green dragon around a sword. It is in the page, pop-up and safe-frame
headers, 88px tall (72px on a phone) in a 1x and a 2x size, with the game's name as its alt text. A signed-in phone's
header is still the character and has no banner. A phone that is not signed in shows the banner on a row of its own.

Pictures (the rows "Scene banners", "Race portraits", "Location scenes" and "Foe portraits"): since maintenance
tasks 49 to 51 the scenes, the race portraits, the creature fallbacks and the portraits of every seeded creature,
master and the Green Dragon are images generated by Dragonsys in `assets/custom/` (WebP), and the SVGs these rows
describe are the fallback. The banner shows the whole picture (tasks 62 and 68). Since task 92 a female character
sees her race's female portrait, and the female shade while she is dead, in the header, the character panel and the
phone header, and a player-against-player victim's fight card follows the victim's sex. The mail, MoTD and petition
pages are player pages since task 99 and showed the fallback scene then. The mail has a scene of its own since task
110, and the MoTD and the Petition pages (the F.A.Q. included) have one since task 149, a visitor's view included. A
staff page, the Translator Tool included, shows none.

Twenty more places can show a scene of their own since task 110: the mail, the news, the Hall of Fame and the warriors
list pages, the mausoleum and Ramius's ritual, the Veteran's Club, the inn's room and bar, the seance, a clan's own
hall, the Dark Horse Tavern, Crazy Audrey, Cedrik's potions, Dag, the outhouse and the four race villages, each only
while its file is in `assets/custom/scenes/`. Since task 111 the `scene` hook may also name a banner of the module's
own in `assets/<module>/`, and since task 105 a race module may name a portrait of its own with the `raceportrait`
hook, so "human, elf, dwarf, troll or the unknown" holds for the four bundled races only.

Three more sources of pictures came after those. Since task 138 the `creatureportrait` hook may also set `src` to a
picture a module ships for its own foe. Since task 140 a mount has a portrait on the stables' Examine page, and its
row in the character panel an icon for its category. Since task 153 a picture staff upload for a creature, a master, a
mount, a road monster or a village is shown before every other picture of that thing, and removing it brings back the
one that was there.

The character panel (the rows "Character panel layout (task 7)", "The dead's panel (task 7)", "Character panel
icons (task 13)" and "Phone header (task 8)"): the six stat tiles are rows since maintenance task 86 (issue #94). Each
stat has the icon and the label on the left and the value with its note on the right, in the same parts as the Weapon,
Armor and Mount rows and before them. A dead player's panel has a favor bar ("Favor with" the death overlord,
`deathoverlord`, against what the resurrection costs: 100 by default, and the `resurrectionfavor` setting since task
156) in place of the Experience bar and no Favor stat (task 85, issue #98), and the phone header's second bar is that
favor bar while the player is dead. Under the buff list the panel
adds one row for each effect the active buffs have together (task 91, issue #28).

The battle log (the row "Battle log (task 10)") folds three or more rounds in a row of only plain hits, misses and
ripostes into one closed item, "N rounds: you dealt X damage and took Y damage.", with "Show each round" to open it
(task 93, issue #34; a Preferences yes or no turns the folding off). An automatic fight stops under the health the
player sets in Preferences (task 90, issue #32).

Game settings tabs (the row "Game settings tabs (task 11)"): maintenance task 11 replaced the tabs with ten groups on
one page, each folding away, with a find box and a help line for every setting.

### Phase 5 task 15: the 1.1.2 skins removed

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| The 18 skins (task 15) | 18 skins in `templates/`, each an `.htm` with its stylesheet and most with an image folder: Aware, Classic, Cupertino, Red, ailean, aileans, amber, blarg, desert, jade, mer, mourn, redmond, teksolo, vcpp, volcano, yar2, yarbrough (129 files at the tag; 5 unused skin images were removed in `acb31f6`) | Removed (the remaining 124 files). `templates/resurrection.htm` is the only template. The skins stay byte for byte at `historical-source-1.1.2`; `NOTICE` credits each skin's designer and says where they remain | Jim: one new UI replaces all skins, and the skins go in the task that says so (`PHASE5-TASK1-DIRECTION-20261030.md`, task 15) | `PHASE5-TASK15-REMOVE-SKINS-20261105.md`, `NOTICE` |
| Skin selection by cookie (task 15) | `prepare_template()` and `loadtemplate()` used the skin named by the `template` cookie (set by the home page's chooser and by Preferences, kept 45 days), else the `defaultskin` setting, else `jade.htm` (tasks 3 to 14: `resurrection.htm`). A template with errors fell back to `jade.htm` (tasks 3 to 14: `resurrection.htm`) | Both load `templates/resurrection.htm` and nothing else. No code reads or sets the `template` cookie; a browser that still sends one gets the Resurrection UI. The required-tag checks, the copyright tag enforcement and its XOR check, and the session's check that reruns them when the template file changes are unchanged. A template with errors falls back to the same file, so a template without `{copyright}` prints the refusal and no credit line (until task 15 a skin with errors fell back to a different, valid template) | One template; nothing to choose | `PHASE5-TASK15-REMOVE-SKINS-20261105.md` |
| Home page skin chooser (task 15) | "Choose a different display skin:" with a list of every `templates/*.htm` and a Choose button, under the login form when `homeskinselect` was on (its default); the form posted `template` to `home.php`, which set the cookie (Phase 3: an invalid name answered 400 "Invalid skin.") | Removed. A `template` field posted to `home.php` is ignored (no cookie, no 400). Translation keys no longer used: "Choose a different display skin:" and "Choose" (`home`) | One template | `PHASE5-TASK15-REMOVE-SKINS-20261105.md` |
| Preferences Skin row (task 15) | A "Skin" select (the `theme` type) among the display preferences, its value the cookie or else `defaultskin`; saving set the cookie | Removed; a posted `template` field is ignored and never stored as a preference. The Delete Character button is always the danger button with its `data-rz-confirm` question (in a 1.1.2 skin it kept 1.1.2's inline `onClick` and magenta cell). Translation key no longer used: "Skin" (`prefs`) | One template | `PHASE5-TASK15-REMOVE-SKINS-20261105.md` |
| `defaultskin` and `homeskinselect` settings (task 15) | Game settings "What skin should be the default?" (`theme`) and "Should the skin selection widget be shown?" (`bool`); the installer stored `jade.htm` (tasks 3 to 14: `resurrection.htm`) and 1 | Both declarations and both installer defaults removed: a fresh install stores neither, and the settings editor shows neither. Rows an older install stored are ignored: nothing reads them. No upgrade step deletes them, since no release exists (every install is fresh) | One template; no upgrade path is owed before 1.0.0 | `PHASE5-TASK15-REMOVE-SKINS-20261105.md` |
| `theme` field type (task 15) | `showform()` drew a `theme` field as a select of every `templates/*.htm`; the typed settings editor (`SettingDescriptor`) accepted `theme` as an enum of the same files | Removed. In `showform()` a field declared `theme` falls to the default case (a module's `showform_field` extension if one claims it, else a text input); the typed settings editor rejects a `theme` declaration as unsupported, as any unknown type. Nothing in the bundled modules declares one | Its only use was choosing a skin | `PHASE5-TASK15-REMOVE-SKINS-20261105.md` |
| Old-skin markup paths (task 15) | Until task 15 each Phase 5 component kept 1.1.2's markup in a 1.1.2 skin (every "A 1.1.2 skin is unchanged" above): the nav's in-label hotkey marking and its column, the character panel's `getcharstats()` table, button and label markup, the battle's divider, "Next round:", "End of Round:" and hitpoint listing, the commentary's lines and paging links, the mail table with its scroll images and Check All script, the MoTD's "[ Edit \| Del ]" links and `rule.gif` bars, the staff petition counts as colored text, `showform()`'s tab script and `increase()` buttons, and each `resurrection_presentation()` entry's inline markup | Removed: every page draws the Resurrection components (each branch is listed in the evidence). Kept for modules: `resurrection_presentation()` (each entry its class), `getcharstats()`, `show_enemies()` (now the fighter cards) and `loadtemplate()` (its argument is ignored). Translation keys no longer used: "`` `0`bPetitions:`b ``" and "`` `0`bUser Editor`b ``" (`common`) | No template lacks the parts | `PHASE5-TASK15-REMOVE-SKINS-20261105.md` |
| `resurrection_presentation()` before a template loads (task 15) | 1.1.2 printed inline markup (`<div align='center'>`, `style=`, `<font size='+1'>`, `bgcolor`). Tasks 9 to 14 printed classes in the Resurrection template and that inline markup otherwise, including on an operator page before any template loaded: center `<div align='center'>`; float-right `<div style='float: right; clear: right;'>`; float-left `<div style='float: left; clear: left;'>`; grid ` bgcolor='#999999'`; inline-form ` style='display:inline'` (also double-quoted); inline-form-flush ` style='display:inline;margin:0'`; link-button and shop-button an unstyled underlined button; larger `<font size='+1'>`; violet `#9900FF`, grey `#787878`, white, gold spans; warning 20px; typed `font-family: fixed-width`; pre-wrap `white-space:pre-wrap`; indent `padding-left: 20pt`; clan-motd 15px margin and padding; clan-textarea `width: 66%`; plain-link `text-decoration: none`; danger-cell `background-color:#FF00FF` | Each entry is its class on every page, with or without a template loaded (danger-cell nothing); an unknown key prints nothing | One markup; the classes need no template to be valid HTML | `PHASE5-TASK15-REMOVE-SKINS-20261105.md`, `tests/unit/PresentationTest.php` |

Correction to the row "`theme` field type (task 15)": the hook through which a module claims a field type in
`showform()` is `showformextensions` (1.1.2's, unchanged), not `showform_field`.

### Phase 5 close-out: the safe credit frame

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| A template that fails its checks (close-out) | `prepare_template()` refused a skin that lacked a required tag (`{title}`, `{headscript}`, `{script}` in the header; `{nav}`, `{stats}`, `{petition}`, `{motd}`, `{mail}`, `{paypal}`, `{source}`, `{version}`, `{copyright}` in the header or footer) and rendered another, valid skin, `jade.htm`. From task 15 to the close-out, with one template left, the refused `templates/resurrection.htm` was rendered anyway, with no credit line | The page renders in the safe frame, a minimal template built into the code (`src/Ui/SafeFrame.php`, not a file under `templates/`) with every part the code uses, the required tags, the 1.1.2 credit line and license block, and the attribution line. It links `assets/ui/resurrection.css` and stays readable without it. 1.1.2's checks are kept byte for byte, and still run whenever the template file changes | The original credits, the license block and the attribution line must be on every page; a host must not be able to drop them by editing one file | `PHASE5-CLOSEOUT-20261105.md` |
| Attribution line check (close-out) | None (no attribution line) | A new check: the template's `footer` and `popupfoot` must each carry "A Phoenix 2:33 LLC Project by Jim Lunsford" with both exact links (https://phoenix233.com, https://jimlunsford.com); a template without it, or with a changed link, is refused and the safe frame is used | The attribution line stays on every page and popup (`CLAUDE.md`) | `PHASE5-CLOSEOUT-20261105.md` |
| A missing or unreadable template (close-out) | `loadtemplate()` fell back to `jade.htm`; with that missing too, the page printed PHP warnings around an empty frame | The safe frame, with the reason "The template file templates/resurrection.htm is missing or cannot be read" (from task 15 to the close-out the page failed with an error) | Same as above | `PHASE5-CLOSEOUT-20261105.md` |
| Template error notice (close-out) | "You have one or more errors in your template page!" and each reason were echoed to every visitor, before the page's own markup | Shown only to a superuser (an account with the Grotto), inside the safe frame's page at the top of the content, on game pages and popups; written to the error log once a request. Players and signed-out visitors see a normal page in the safe frame | A broken template is the operator's problem to fix, not the players' to read; markup before the doctype also broke the page | `PHASE5-CLOSEOUT-20261105.md` |
| Credit line under a refused template (close-out) | The refused skin's fallback skipped building the copyright line, so its footer showed the credit line without the license block | The copyright line is built the same way whether the template is used or refused: the safe frame shows the credit line and the license block | The license block must be on every page | `PHASE5-CLOSEOUT-20261105.md` |
| Unused 1.1.2 images (close-out) | `images/headbkg.GIF`, `logindragon.gif`, `lscroll.GIF`, `oldscroll.GIF`, `rule.gif`, `title.gif` and `uscroll.GIF` shipped, used by the 1.1.2 skins and the old-skin markup | Deleted; nothing references them (task 15 listed them, the close-out checked again). They remain byte for byte at `historical-source-1.1.2` | Dead weight once the skins and old-skin markup were gone | `PHASE5-CLOSEOUT-20261105.md`, `PHASE5-TASK15-REMOVE-SKINS-20261105.md` |

## Phase 6: Release readiness

### Phase 6 task 2: crash fixes and the first administrator's flags

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| Warriors Online and Clan Members Online (`list.php`, `op=clan`) | Both queries left out `hitpoints` but the Alive column read it (`list.php` lines 75, 79 and 129): a notice under PHP 5, and a dead or unconscious player online both showed "No". On PHP 8 the read became a 500 for the whole page whenever a dead player was online | Both select `hitpoints`; each player shows "Yes", "Unconscious" (dead with hitpoints left) or "No" (dead), as 1.1.2's full list always did | Runtime defect; the online list is linked from the home page for everyone | `PHASE6-TASK2-FIXES-20261106.md` ("B1: list.php") |
| Top Referers and Logon Graph (`stats.php?op=referers`, `op=graph`) | `GROUP BY accounts.referer DESC ORDER BY c DESC` and `GROUP BY d DESC ORDER BY d DESC` (lines 40 and 61): a syntax error on MySQL 8, so both pages were a 500 on MySQL 8.4 (MariaDB accepts it) | `DESC` dropped from both `GROUP BY` clauses; each `ORDER BY` kept, so the order shown is the same | Runtime defect on a supported database | `PHASE6-TASK2-FIXES-20261106.md` ("B1: stats.php") |
| The first administrator's flags | The installer gave 20 flags (`installer_stage_10.php` lines 19 to 25, 3923967), every editor included. Before this task Resurrection's `scripts/install.php` gave 5 (`SU_MEGAUSER`, `SU_EDIT_USERS`, `SU_EDIT_CONFIG`, `SU_MANAGE_MODULES`, `SU_EDIT_COMMENTS`; 65745), so a new game's administrator saw few editors | 1.1.2's 20 less `SU_EDIT_PAYLOG`, `SU_RAW_SQL` and `SU_VIEW_SOURCE`, whose surfaces (payment log, SQL/PHP console, source viewer) are removed: 17 flags, 2350079. No upgrade step (no release exists) | Jim's decision, 2026-11-06 | `PHASE6-TASK2-FIXES-20261106.md` ("S7"), `ROADMAP.md` (Phase 6 decisions) |

### Phase 6 task 3: hardening

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| Security headers (S1) | None | Every response, game pages, popups, operator pages, the installer's 403 and the safe frame included, sends `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff` and `Referrer-Policy: same-origin`, from one place (`src/Http/SecurityHeaders.php`) | Frame, content-type and referrer protection for public hosts | `PHASE6-TASK3-HARDENING-20261106.md` ("S1") |
| Content Security Policy (S1) | None; pages ran inline scripts and handlers | Every response sends `Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`. A new setting, `csp_mode` (Game Settings, "Security Headers"): enforce (the default), report-only (sends it as `Content-Security-Policy-Report-Only`) or off. The user editor's last hit keeps `sandbox` in every mode | Limits what injected markup can run; report-only and off exist for third-party modules that still print inline script or style | `PHASE6-TASK3-HARDENING-20261106.md` ("S1") |
| Inline scripts and handlers (S1) | Inline `<script>` blocks and `onclick`, `onchange`, `onsubmit`, `onkeyup` handlers on many pages (focus, popups, confirms, previews, counters, toggles) | All moved to `assets/ui/behaviors.js`, driven by `data-rz-*` attributes. Each works as before: the same confirm texts, popups of the same size and name, the same previews and counters. `popup()` still returns its `window.open` text for third-party modules | The policy refuses inline code | `PHASE6-TASK3-HARDENING-20261106.md` (the inventory) |
| Mount editor's player list (S1) | "Show users" loaded the list with `xmldom.load()`, which modern browsers do not have: nothing happened | The list loads in place, as Remove Ban's does | Runtime defect, found while moving the script | `PHASE6-TASK3-HARDENING-20261106.md` ("Also fixed") |
| MoTD poll, Add Poll Item (S1) | Each click rebuilt the area with `innerHTML +=`, clearing the choices already typed | The new field is appended; typed choices stay | Defect, found while moving the handler | `PHASE6-TASK3-HARDENING-20261106.md` ("Also fixed") |
| Bar fills (S1) | Not in 1.1.2's skins as such; until this task the Resurrection bars were drawn with an inline `width` to a tenth of a percent | Width classes `rz-fill-0` to `rz-fill-100`: the nearest whole percent; above 0 and below 1 shows 1, above 99 and below 100 shows 99 | The policy refuses `style` attributes; classes need no script | `PHASE6-TASK3-HARDENING-20261106.md` ("Inline styles") |
| Internal PHP requested directly (S2) | Every file under `lib/` and `modules/`, and `common.php` and `battle.php`, ran when requested: most printed nothing (a blank 200), others bootstrapped the game or stopped with PHP errors. (Before this task Resurrection's `battle.php` already answered 404, with a message) | Every file under `lib/`, `modules/` and `src/`, and `common.php` and `battle.php`, answers a direct request with 404 and an empty body: no bootstrap, database, session or log line. The 62 entry points define `RESURRECTION_ENTRY` | Defense in depth beside the host's rules | `PHASE6-TASK3-HARDENING-20261106.md` ("S2") |
| An unreadable or damaged `dbconnect.php` (S4) | `common.php` line 100: `if (file_exists("dbconnect.php")) require_once("dbconnect.php");`. Unreadable: `require_once` stopped with a PHP fatal error. Damaged: a parse or fatal error, whose message can quote the file. (Before this task Resurrection showed a 200 with the error's remains, and whatever a damaged file printed before it failed reached the page) | A 503 page, "The game cannot read its configuration": what failed, which file, what to check, with the full footer credits; the reason logged once; nothing from the file shown or logged. A missing file still gives the not-installed page | An operator needs to know what to fix; the file holds the database password | `PHASE6-TASK3-HARDENING-20261106.md` ("S4") |
| Configuration file location (S12) | `dbconnect.php` in the game's directory only | `LOGD_DBCONNECT`, when set, is the file's absolute path and wins over any `dbconnect.php`; the installer writes there when the file is missing; unset, nothing changes | Hosts can keep the database password outside the served directory | `PHASE6-TASK3-HARDENING-20261106.md` ("S12"), `CLAUDE.md` ("Configuration file") |
| Declared PHP extensions (S6) | None declared | `composer.json` requires `ext-ctype` and `ext-filter` beside the others; a test fails when shipped code uses an undeclared extension | `composer install` and the host guide name every extension the game needs | `PHASE6-TASK3-HARDENING-20261106.md` ("S6") |

### Phase 6 task 5a: shared services, operator frame, cron fix, web maintenance

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| Install, upgrade and maintenance code (services) | The web installer (`installer.php` and its stages) and `cron.php`'s body; no upgrade command. Before this task Resurrection's bodies lived in `scripts/install.php`, `scripts/upgrade.php` and `cron.php` | One service each: `resurrection_install_run()` (`lib/installer/install_run.php`), `resurrection_upgrade_run()` (`lib/upgrade.php`) and `resurrection_maintenance_run()` (`lib/maintenance.php`). The commands keep their arguments, environment, locks and lock names, refusal texts, JSON and exit codes; the web pages (`webcron.php`, and `setup.php` in task 5b) call the same services. One difference a command user can see: `scripts/upgrade.php` with a missing configuration file names `database_config.php:16` as the failure's location, not `upgrade.php:65` (the text around it is the same) | One code path for the commands and the web pages, so they cannot drift apart | `PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md` ("Item 1") |
| Upgrade time budget | No upgrade | `resurrection_upgrade()` and `resurrection_upgrade_run()` take an optional budget in seconds. Past it, the upgrade stops only between two steps or two module upgrades, after at least one, says what was applied and what remains, and the next run continues (recorded steps are skipped). With no budget, nothing changes; the command passes none | A web request has a time limit (task 5b) | `PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md` ("Item 2") |
| `cron.php` without a configuration, or a game that cannot start (F1) | `cron.php` changed to a hard-coded directory and loaded `common.php`, which printed the not-installed page (or a database error page) and the script ended with status 0. Before this task Resurrection's `cron.php` did the same: the HTML on stdout, exit 0, so a scheduler recorded success | Exit 1, nothing on stdout, one fixed line on stderr: "Maintenance refused: there is no configuration file, so the game is not installed. Nothing was run." with no file, and "Maintenance refused: the game could not start (it is not installed, or its configuration file or database cannot be used). Nothing was run." when `common.php` ends the request with a page. (A configuration file that cannot be used also writes the S4 page's reason to the PHP error log, which a command's PHP prints on stderr first.) `scripts/install.php` and `scripts/upgrade.php` never load `common.php` and did not have the fault | A scheduler must see a failure as a failure | `PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md` ("Item 3") |
| The not-installed, configuration (S4) and "not a completed installation" pages (operator frame) | The not-installed page was drawn in the full game frame: the MoTD and Petition for Help links, the mail link and the Online Characters list | The operator frame: the same template with its credit line, license block and attribution line (checked by `prepare_template()`, the safe frame still the fallback), without the MoTD, Petition for Help, mail, petition counts or Online Characters; an empty character column is not drawn (`.rz-character:has(> .rz-character-inner:empty)`). The pages name the command path only. Upgrade Needed and the other Game Unavailable pages keep the game frame | None of those links can work before the game can read a completed database, and an operator page is not part of the game | `PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md` ("Item 4") |
| Daily maintenance from a URL (`webcron.php`) | The day's maintenance ran on the first player's new day of the game day (`newday.php`, `newdaySemaphore`), or from `cron.php` | A new entry point, off by default (`webcron_enabled` 0). With a secret (32 random bytes, base64url; only its SHA-256 hash stored, in `webcron_secret_hash`) sent as the `X-Resurrection-Maintenance-Key` header, the POST field `key` or the query string `key`, it runs `resurrection_maintenance_run()` as `cron.php` does: the same lock, taken without waiting, and the same day marker. At most one attempt a minute gets past the secret check (`webcron_last_attempt`, claimed atomically); a day already done loads nothing. The answer is 200 `OK` (text/plain, no-store) whatever happened; off, a wrong or missing secret, or any configuration or database problem is the empty 404. No session, cookie or job output | Hosts whose scheduler can only fetch an address (Jim's decisions, 2026-11-06) | `PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md` (section 4 and the decisions), `PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md` ("Item 5") |
| Where maintenance results go | Nowhere | A setting, `maintenance_last_run` (time in UTC, path `cli` or `web`, result `complete`, `already-complete`, `locked` or `failed`), written by both `cron.php` and `webcron.php`; a web run that fails also writes one fixed line to the PHP error log | The web answer is always OK, so the result must be visible somewhere | `PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md` ("Item 5") |
| Game Settings, web maintenance | None | `configuration.php?op=webcron` (`SU_EDIT_CONFIG`): turn on, turn off, make a new address, each a POST with the CSRF token and a game log line. The address is shown once, on the page that made it, with a copy button (`data-rz-copy` in `assets/ui/behaviors.js`); afterwards only when it was made, when it was last used, and the last maintenance result. Turning off clears the hash; a new address stops the old one at once | Jim's decisions, 2026-11-06 (questions 2 and 3) | `PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md` ("Item 5") |

### Phase 6 task 5b: the web setup page

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| Install from the browser (`setup.php`) | The web installer (`installer.php` and its 11 stages): anyone who reached it before the install finished could run it, and it could upgrade or reinstall over an existing database. Resurrection had closed it (403) and offered only `php scripts/install.php` | A new page, `setup.php`, for hosts without a shell. It answers only while the game is not installed (no configuration file, or one whose database is empty) or its database is behind; in every other state it is the empty 404. Every change needs the token file `resurrection-setup.php` (created by the host through the panel's file manager: the guard line, then `rzsetup-` and 32 base32 characters, optionally `https-terminated-upstream`; at most 128 bytes, 60 minutes, used once) and the value it holds typed on the page, compared with `hash_equals()`. The install is the same service the command runs (`resurrection_install_run()`), in one request; the page writes the configuration file (0600) and never empties a database. `installer.php` still answers 403 | A host without a shell could not install the game at all; the token proves control of the site's files, which only the host has | `PHASE6-TASK5B-SETUP-PAGE-20261106.md`, `PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md` (section 3 and the decisions) |
| Upgrade from the browser (`setup.php`) | The web installer upgraded a database in place, with no login and no backup step | While the database is behind: the token, an `SU_MEGAUSER` login and password (checked once, before any step, with failures in `faillog`) and a box confirming a fresh backup. The upgrade is the command's service (`resurrection_upgrade_run()`) in parts of at most 20 seconds (or half of `max_execution_time` when that is lower): "Applied N of M. Continue" until it is current. A step cut off by the host's time limit is not recorded and runs again | A host without a shell could not upgrade | `PHASE6-TASK5B-SETUP-PAGE-20261106.md` ("Upgrade") |
| Failed attempts on the setup page | The installer had none to count | 10 failures in 15 minutes against one token file, then every attempt against it is refused (429) until the window ends; a new token file starts a new count. Upgrade mode counts `faillog` rows (`setup_invalid_token`, `setup_invalid_credentials`); install mode, which has no database yet, counts in `resurrection-setup-failures.php` beside the token file (guard line, 0600) | Caps guessing on a public page | `PHASE6-TASK5B-SETUP-PAGE-20261106.md` ("Failures") |
| HTTPS on the setup page | The installer worked over plain HTTP | Plain HTTP is refused (403) unless the request comes from this machine (`REMOTE_ADDR` 127.0.0.1 or ::1, never the Host header). `X-Forwarded-Proto: https` counts only while the token file carries the third line `https-terminated-upstream`; the refusal says so | Its forms carry the database password and an administrator's password | `PHASE6-TASK5B-SETUP-PAGE-20261106.md` ("HTTPS") |
| Web maintenance offered at install | No web maintenance | The setup page's last install screen offers it: the panel scheduler and `php cron.php` (the default; web maintenance stays off), or the URL, which turns web maintenance on and shows the address once | Decision 3: off unless the host picks it | `PHASE6-TASK5B-SETUP-PAGE-20261106.md` ("Install") |
| A page that shows a secret once (step 0) | 1.1.2 keeps each signed-in player's last page in `accounts_output` (`saveuser()` from `page_footer()`), shown again by `badnav.php` and the user editor's last page hit. Before this task Resurrection's Game Settings web maintenance page left its secret address there | One rule, `resurrection_secret_output()` in `lib/pageparts.php`: the secret part is sent with `Cache-Control: no-store` and the kept copy shows "A secret was shown here once. It is not kept, so it cannot be shown again." in its place (only that note when the secret is anywhere else on the page). Game Settings' address page and the setup page use it | A secret must not be stored where the game shows old pages again | `PHASE6-TASK5B-SETUP-PAGE-20261106.md` ("Step 0") |
| The not-installed and "not a completed installation" pages | The not-installed page linked the web installer | Both name the two paths: `php scripts/install.php` on the command line, or `setup.php` in the browser for a host without a shell. "There is no web installer." is gone | `setup.php` is the web path now | `PHASE6-TASK5B-SETUP-PAGE-20261106.md` ("Wording") |
| Busy forms | None | `data-rz-busy` in `assets/ui/behaviors.js`: a long setup step's form disables its button, shows a note and sends once | Pressing Install twice would only meet a refusal, but should not happen | `PHASE6-TASK5B-SETUP-PAGE-20261106.md` ("Screens") |
| The "Upgrade Needed" page (task 5b fix) | "In order to perform the upgrade, an admin will have to run through the installer", with a link to `installer.php` for admins. Resurrection replaced it with the upgrade commands and "the web installer is no longer available" | One operator line added, worded like the not-installed page's: the operator applies the upgrade with `php scripts/upgrade.php --backup-confirmed` on the command line, or, on a host without a shell, opens `setup.php` in the browser and follows its steps. The page's other text is unchanged | `setup.php` is the upgrade's web path for a host without a shell | `PHASE6-TASK5B-SETUP-PAGE-20261106.md` ("CI failure and fix") |

Later changes to the rows above: the bundled set is 26 modules since tasks 115 and 118 (the daily contracts and the
Villages module), not 24, and a fresh install activates 24 of them, the 23 that 1.1.2 recommended and the daily
contracts (the Five Sixes Dice Game and the Villages module are installed and off). Since maintenance task 74 (issue #101) the install runs in parts of at most 20
seconds, not in one request, and it continues after a stop, in the browser (after the token step) or with `php
scripts/install.php --continue`. Since task 114 (issue #166) an upgrade from `setup.php` asks for a top
administrator's login and password and the backup box, and no token file. Its failed sign-ins are counted under one
fixed key. The token file stays for an install and for continuing one, and for a host whose TLS ends at a proxy its
third line `https-terminated-upstream` stays too. At 1.9.0 the upgrade steps run from `0001` to `0027`, and `0021` was
never used.

### Phase 6 task 6: the host guide

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| A guide for hosts | `README.txt` and the web installer's screens; nothing on the docroot, the files to refuse, the configuration file's owner and mode, HTTPS, cron, mail, logs, backups or upgrades | `docs/HOST-GUIDE.md`: requirements, the exact upload list, the docroot and the deny list, the configuration file and `LOGD_DBCONNECT`, install with and without a shell, maintenance, upgrade, backups, settings, mail, logs, checks and troubleshooting. Sample server rules, not active: `docs/hosting/nginx.conf`, `docs/hosting/apache.conf` and `docs/hosting/htaccess`. `MODERN-INSTALLATION.md` keeps local play and development and links to it | rc.1 serves public hosts, with or without a shell (B2) | `PHASE6-TASK6-HOST-GUIDE-20261107.md` |
| The server URL a fresh install stores (`serverurl`) | `http://`, the server's name, the port unless it is 80, and the install page's folder: an install over HTTPS stored `http://host:443/` | The install request's own scheme (`https://` when PHP sees HTTPS), and no port when it is that scheme's default (443 for HTTPS, 80 for HTTP). Plain HTTP and the command line store what they did before | Runtime fix: a `setup.php` install over HTTPS showed a web maintenance address `http://host:443/webcron.php?key=...` that could not work, and the game's mail carried the same address. Found in the host guide's nginx check | `PHASE6-TASK6-HOST-GUIDE-20261107.md` ("The server URL fix"), `InstallServerUrlTest` |

### Phase 6 task 7: the email-validation lock, rc.1 materials, the release package

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| "Require users to validate their email address" (`requirevalidemail`) | An administrator could turn it on in Game Settings. With it on, a new account was mailed a validation link and could not sign in until it was followed (`create.php` line 174 at the tag), and a player could not change their email in Preferences. Before this task Resurrection, which removed the validation link (S11), answered "Account creation is unavailable." whenever it was on, so turning it on stopped all sign-ups | Locked off. `getsetting()` returns `0` for it whatever the database holds (`resurrection_locked_settings()`, `lib/settings.php`), so account creation and the email change in Preferences work as with it off. Game Settings shows it as a disabled "No" with one line why, and a save that names it is refused (400, nothing changed). It unlocks when S11 ships | S11 is a known limitation for rc.1 and a blocker for 1.0.0 (Jim, 2026-11-07); with the setting on, nobody could create an account | `PHASE6-TASK7-RC-MATERIALS-20261107.md` ("The lock"), `tests/unit/LockedSettingsTest.php`, `test_web_application.test_requirevalidemail_is_locked_off_http` |
| A release package | A zip the authors built by hand, holding the whole tree, the installer included | `scripts/build-release-package.py`: a deterministic zip of exactly the host guide's "Upload these" list, with its SHA-256, written outside the tree. It never uploads, tags or publishes. The script is in the guide's "Do not upload" list | A host uploads only what the game needs; two builds of one commit are the same bytes | `PHASE6-TASK7-RC-MATERIALS-20261107.md` ("The release package"), `tests/tooling/test_release_package.py` |
| `main`'s version after a tag | No rule | After `v1.0.0-rc.N`, `main` keeps `1.0.0-rc.N` until the next cut's version commit; after `v1.0.0`, the next commit sets the next `-dev` number | A `-dev` version sorts before every rc, so going back would make a newer build look older | `docs/VERSIONING.md`, `docs/RC-CUT-CHECKLIST.md` |

Not a change from 1.1.2, recorded here because the cut depends on it: what stands between `main` and the
`v1.0.0-rc.1` tag is task 7's CI acceptance, counsel's answers to `docs/LEGAL-REVIEW-PACKET-20261107.md` (S9) and any
wording change they bring, Jim's go, the version commit and its CI acceptance, and then the tag and the package
(`ROADMAP.md`, Phase 6; `docs/RC-CUT-CHECKLIST.md`).

### Phase 6 task 8: the sign-out timeout's bounds, labels and tap targets (S5)

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| "Seconds of inactivity before auto-logoff" (`LOGINTIMEOUT`) in Game Settings | Any whole number (`configuration.php` line 384 at the tag, `int`) | A whole number from 300 to 86400 (5 minutes to 1 day). The field shows the range and why; a value outside it is refused on the page (status 400) with one line, "Not saved: "Seconds of inactivity before auto-logoff" must be a whole number from 300 to 86400.", and nothing is saved | With 0, or a few seconds, every player was signed out on their next page load (`common.php` line 177 at the tag compares the last hit with now minus the timeout); above a day, a closed browser stays signed in for days | `lib/settings.php` (`resurrection_bounded_settings()`), `lib/configuration_descriptors.php`, `src/Http/SettingDescriptor.php`, `lib/typed_editor.php`, `configuration.php`; `PHASE6-TASK8-20261112.md` |
| A stored `LOGINTIMEOUT` outside 300 to 86400 | Used as stored: a row at 0 signed everyone out | `getsetting()` returns it as the nearest end of the range (a row that is not a number reads as 300), so a row at 0 acts as 300 | Game Settings refuses such a value, but a row can still be written another way (an old dump, the database by hand) | `lib/settings.php` |
| Labels (S5) | The Warriors list's name search (`list.php`), Cedrik's gem count and wishes, Dag's bounty forms (Target, Amount) and Dag's admin search (Setter, Winner, Target, Order by, the two orders) had their text beside the control, not a label | Each text is the control's `<label>`; each radio button sits inside its label. The words are 1.1.2's; Cedrik's "Give him how many gems?" is printed after its two line breaks instead of with them, so the label holds only the question | A screen reader names each control, and the label is part of the tap target | `list.php`, `modules/cedrikspotions.php`, `modules/dag/run.php`, `modules/dag/misc_functions.php` |
| Tap targets at 390 wide (S5) | No size for touch: links at their text's size and native controls. Resurrection before this task (readiness review, 6.6): the shop item buttons 22px tall, the write-mail icons (`list.php`, `bio.php`) 16px, the module list's links (`about.php?op=listmodules`) 16px, radio buttons and checkboxes 20px | Each at least 44px: the shop item button's box (`button.rz-shop-link`), the icon and module links (`rz-tap`), and every radio button and checkbox on the pages found through a label around it (create, Cedrik, Dag's admin search, the companion editor, the module manager) | WCAG 2.5.8 and the UI spec's 44px target | `assets/ui/resurrection.css`, `list.php`, `bio.php`, `lib/about/about_listmodules.php`, `companions.php`, `modules.php` |

### Phase 6 task 9: the page kept for signing in again, the phone layout

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| The copy of the last page (`accounts_output`) that `badnav.php` shows when a player is back on a page they did not choose (signing in again, a timeout) | The page as sent, forms and all (1.1.2 forms had no tokens) | Resurrection before this task: the page as sent, with the session's CSRF token and one-use action tokens in its forms, so after signing in again every button answered "Invalid form submission." (403). Now the copy keeps no token: each is a marker (the CSRF token one fixed marker, each action token its scope and the hash of the state it was issued for, never the token). `badnav.php` fills the markers from the session that shows the page: its own CSRF token, the action token it holds for the same scope and state, and, on the first replay after signing in only, a fresh token for that scope and state. A form from the earlier session is refused (403 for its CSRF token, 409 for its action token) | A player who signs in again in the middle of the new day's questions, a fight or a forest event carries on, as in 1.1.2; the tokens of the earlier session never leave it and stay refused | `src/Security/KeptPage.php`, `lib/pageparts.php`, `badnav.php`, `login.php`; `PHASE6-TASK9-20261112.md` |
| The user editor's "last page" view (`user.php?op=lasthit`) | The stored page | The stored page with the markers left empty: no token is shown | The copy holds no token now; the view never fills one in | `lib/user/user_lasthit.php` |
| The sign-out confirmation page | Kept as the last page like any other | Not kept: after signing in again `badnav.php` shows the page the player left, not "Are you sure you want to log out?" | The confirmation page is Resurrection's own (sign-out is a POST); replaying it would hide the page the player was on | `login.php` |
| The state an action token is issued for (training, the inn room, the dragon and its points, the graveyard, the new day) | No action tokens | The state no longer includes the account's sign-in counter (`authversion`), which changes on every sign-in | Within one session the counter cannot change (a request with a stale counter ends the session), so it added nothing there; it made a page kept before a sign-in unusable after it | `lib/training_combat.php`, `lib/inn_economy.php`, `lib/dragon_combat.php`, `lib/dragon_points.php`, `lib/graveyard_combat.php`, `lib/newday_daily.php` |
| `create.php`, the companion editor and the mount editor at phone width (600px and less) | Label and field side by side in a table | Resurrection before this task: the same, so the labels sat in a narrow column, "Password (12 to 72 bytes):" over three lines. Now each label sits above its field, which takes the full width (`rz-stack`). Desktop is unchanged | A form a player fills in on a phone | `create.php`, `companions.php`, `mounts.php`, `assets/ui/resurrection.css` |
| The Warriors list, the Hall of Fame, Dag's bounty list and the about page's module list at phone width | A table as wide as its content | Resurrection before this task: the table scrolled sideways in its own box, its right columns cut off at the card's edge. Now it fits the screen (`rz-fit`): the full card width, smaller type, tighter cells, words wrapping between them. The module list's table keeps 1.1.2's markup inside an `rz-fit` box. Admin tables still scroll in their own box | The lists players read on a phone | `list.php`, `hof.php`, `modules/dag/run.php`, `lib/about/about_listmodules.php`, `lib/output.php` (`grid-fit`), `assets/ui/resurrection.css` |
| CI's `http` jobs (not part of the game) | n/a | Each runs `FreshInstallTest` (the install its shard needs) and its shard; the full PHPUnit suite runs once per leg, in `checks`. Five shards per leg, 14 jobs, from a durations table of each test's largest time over two runs, both legs | Two PHP 8.5 shards took more than 21 minutes at `3dba4d1` | `.github/workflows/modern-core-leg.yml`, `scripts/tooling-shards.py`, `tests/tooling/shard-durations.json` |

Later changes to this table. Since maintenance task 99 the "last page" view's link, "View last page hit" on an account's
page, opens `user.php?op=lastpage`, a staff page with the account's name, the stored page in a sandboxed frame and "Back
to the account". The frame's source is `user.php?op=lasthit`, with the markers left empty as its row says. The CI row's
14 jobs are 21 since maintenance task 10 (three legs of seven jobs).

Task 7 is accepted at `01cd708` (Modern core 42365272202, Baseline integrity 42365272387). What stands between `main`
and the `v1.0.0-rc.1` tag now: counsel's answers to `docs/LEGAL-REVIEW-PACKET-20261107.md` (S9) and any wording change
they bring, Jim's go, the version commit and its CI acceptance, and then the tag and the package.

### Phase 6 task 10: the security record and the module author guide (S13, S10)

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| The security record | None in the tree. Resurrection before this task: `docs/SECURITY-STATUS.md` held the audit rows as recorded on 2026-09-13 and dated notes after them, the last a short "open today" list from task 7 | One current row per area (sessions and cookies, CSRF and action tokens, passwords, headers and CSP, the internal-file guard, the configuration location, `setup.php`, web maintenance, secrets in kept pages, SQL, output escaping, expression evaluation, the disabled surfaces, mail and recovery, modules, CI integrity), each with its status, the control, the evidence by file and test, and what is left over; the public hosting gates as a checklist. A task that changes a control updates its row in the same commit (`CLAUDE.md`). The earlier sections stay below as history | Hosts and reviewers need one current answer per area; the dated notes had drifted (the "open today" list still listed the stale form tokens task 9 fixed) (S13) | `docs/SECURITY-STATUS.md`, `PHASE6-TASK10-20261112.md` |
| A guide for module authors | None in the tree | `docs/MODULE-AUTHOR-GUIDE.md`, for writing or porting a module: the hooks Resurrection added (`scene`, `creatureportrait`) and every hook that fires, what went with the skins and the console, the presentation classes, the Content Security Policy and how to ship a behavior, the entry guard, POST, CSRF and action tokens with an example, secrets on a page, SQL, module versions and upgrades, admission. `docs/MODULE-POLICY.md` points to it; `tests/tooling/test_module_author_guide.py` fails when a name it gives or an example in it stops matching the code | Module authors face rules 1.1.2 did not have, and nothing told them (S10) | `docs/MODULE-AUTHOR-GUIDE.md`, `PHASE6-TASK10-20261112.md` |
| The module settings hooks `validatesettings` and `mod-dyn-settings` | Saving a module's settings in the module manager called `validatesettings` with the posted values, so a module could change them or refuse the save (`configuration.php` line 93 at the tag); showing the form called `mod-dyn-settings`, so a module could change the settings listed (line 148). No bundled module registered either | Neither fires. A module's settings are checked by their declared types (`SettingDescriptor::declare()`, `resurrection_settings_rules()` in `lib/typed_editor.php`), and a declaration of a type the editor does not know is refused. Not changed in this task: removed on 2026-09-13 with the typed settings editor (`5c16f53`), and missing from this ledger until the guide's hook list found it | The raw save wrote whatever the form sent; the typed editor validates each declared value | `lib/typed_editor.php`, `src/Http/SettingDescriptor.php`, `docs/MODULE-AUTHOR-GUIDE.md` ("What 1.1.2 had that is gone") |

Task 9 is accepted at `2a6e2a7` (Modern core 43181214497, all 14 jobs; Baseline integrity 43181214600). What stands
between `main` and the `v1.0.0-rc.1` tag now: counsel's answers to `docs/LEGAL-REVIEW-PACKET-20261107.md` (S9) and any
wording change they bring, Jim's go, the version commit and its CI acceptance, and then the tag and the package.

### Phase 6 task 11: the credit stated within the license (S9 by decision), the installer's 403 text

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| `installer.php` | The web installer: ten stages, from the license agreement to the first administrator, open to anyone while the game was not installed | Resurrection before this task: a plain 403 saying "Web installation is unavailable. Use the documented local installation command." and that existing databases need a verified migration. Now the same 403, before any include, saying "Web installation is unavailable through installer.php. Install with php scripts/install.php from a shell, or with setup.php on a host without one (docs/HOST-GUIDE.md)." | No migration exists: installs are fresh only (`CLAUDE.md`), and since Phase 6 task 5b `setup.php` is the installer for a host without a shell. The text named neither | `installer.php`; `test_operator_pages.py::test_operator_pages_send_the_security_headers` |
| The `sourceurl` setting's description in Game Settings | No such setting (1.1.2's "View PHP Source" link opened `source.php`) | Resurrection before this task: the description read the license for the operator (that it requires the modified source to be given to anyone the operator lets play). Now: "Point this at your own complete modified source if you change the game; LICENSE.txt has the terms for a changed game's source." The setting, its default and its checks are unchanged | Jim, 2026-11-12: host duties are quoted from the licenses, not interpreted | `lib/configuration_descriptors.php` |
| How the credit is stated (`NOTICE`, `README.md`, `docs/HOST-GUIDE.md`, `docs/RELEASE-NOTES-1.0.0-rc.1.md`, `docs/LICENSING-AND-PROVENANCE.md`, `CLAUDE.md`, `docs/UI-DESIGN-SPEC.md`) | The credits in each page's footer and the license block, with LICENSE.txt; no Resurrection credit | Resurrection before this task: the host guide presented keeping the credits, the attribution line among them, as a term of the license, with an instruction not to remove, hide or shrink them; `NOTICE` called the credit one "the license already requires"; the wording was waiting on the legal review packet (S9; the row "Resurrection attribution" above). Now each statement quotes section 4(d) of CC BY-NC-SA 2.0, the credit clause: keep "A Phoenix 2:33 LLC Project by Jim Lunsford", with its links to https://phoenix233.com and https://jimlunsford.com to the extent reasonably practicable, intact wherever the original authors' credit appears, and at least as prominently. `NOTICE` also quotes section 4(c), the noncommercial clause, and `LICENSE.txt`'s public hosting sentence, says it adds no term, and describes the template check and the built-in frame as how the software behaves, not as a license term | Jim's decision of 2026-11-12: no legal counsel; the project meets the licenses as written, and no document may state the credit as a term beyond section 4(d) (sections 4(a) and 4(b) forbid terms that alter or restrict the license). The rendered line, its text, its links and where it appears are unchanged, and so are the template check, the XOR checks and the safe frame | `NOTICE`; `tests/tooling/test_credit_wording.py` |

Task 10 is accepted at `f1c92b2` (Modern core 43228986117, all 14 jobs; Baseline integrity 43228986075). S9 is closed
by Jim's decision of 2026-11-12, and S11 (account recovery and email verification) is an rc.1 blocker. What stands
between `main` and the `v1.0.0-rc.1` tag now: this task's CI acceptance; the S11 design and threat model, approved by
Jim; the S11 build, accepted by CI, with the `requirevalidemail` lock lifted as the design says and the release notes
and host guide updated; Jim's go; the version commit and its CI acceptance; and then the tag and the package.

### Phase 6 task 13a: account mail's foundation (S11, part 1)

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| The email transport | `mail()` called in five places (`create.php` lines 80 and 216, `lib/expire_chars.php` line 64, `lib/errorhandler.php` line 117, `lib/petition/petition_default.php` line 52), each with its own headers (`"From: "` and the `gameadminemail` setting for the account and expiration mails, none for the petition notice, a MIME set for the error notice) and the subject as given. Resurrection before this task: one function, `resurrection_send_email()`, checked the recipient with `FILTER_VALIDATE_EMAIL` and refused a line break in the subject or sender, but sent any sender text (`Game <game@example.org>`, or two addresses with a comma) and a raw UTF-8 subject | `resurrection_send_email()` (`lib/systemmail.php`) is the only `mail()` call. Recipient and sender must each be one plain address (`resurrection_mail_address_valid()`: anchored, dot-atom, at most 128 bytes, no quotes, comments or IP literals); a subject with CR, LF or NUL is refused. The headers are fixed: `From`, `MIME-Version: 1.0`, `Content-Type: text/plain; charset=UTF-8`, `Content-Transfer-Encoding: 8bit`, `Auto-Submitted: auto-generated`; a subject outside ASCII goes as one RFC 2047 encoded word. A `gameadminemail` that is not one plain address means no mail is sent (mail notifications, petition notices, the expiration warning) | Account mail carries sign-in links; no player or request value may reach a header, and mail clients must read the text and the subject as UTF-8 | `lib/systemmail.php`, `lib/account_mail.php`; `AccountMailAddressTest`, `MailMessageTest`; `PHASE6-TASK13A-20261112.md` |
| The expiration warning's link (F1) | `getsetting("serverurl", "http://" . SERVER_NAME . port . dirname(REQUEST_URI))`: with no `serverurl` row the address built from the request was used and saved as the setting | The configured `serverurl` only (`resurrection_server_url()`); without a valid one the mail reads "(Server URL not set or not valid)", as the mail and petition notices do, and nothing is saved | Maintenance runs from `webcron.php` too, where the request's `Host` is the caller's choice: a forged one went into the mail and became the game's address | `lib/char_expiration.php` (`resurrection_expire_warning_body()`); `CharacterDeletionTest::testExpirationWarningLinkComesFromServerUrl` |
| `account.php` | No such page (1.1.2's links in mail opened `create.php?op=val`, removed in Resurrection) | New. The page a link in an account mail opens: `op=open` takes the token from the address, checks it, exchanges it for a 15-minute grant in a new session and answers 303 to `account.php?op=confirm`; `op=confirm` shows what the link does and acts on a POST with CSRF. Every response sends `Referrer-Policy: no-referrer`, `Cache-Control: no-store` and `X-Robots-Tag: noindex`; no page is kept and no referer recorded. A link that cannot be used, for whatever reason, gets one page: "This link has expired or was already used. Ask for a new one." (400). In this task its one purpose is the test mail | A token in an address must not reach a page, a log, a saved page or another site; one answer for every refusal tells a guesser nothing | `account.php`; `test_account_mail_http.py` |
| Game Settings, Account mail (`configuration.php?op=accountmail`) | No such section | New, for `SU_EDIT_CONFIG`: the status (server URL, sender, test mail, switch), a test mail sent only to the administrator's own address (at most 5 an hour), and the switch. The switch turns on only with an `https` server URL, a sender other than the default, and a confirmed test mail for the same server URL and sender; it reads as off when either changes; off is always allowed. Confirming the test mail's link verifies that administrator's address. The standard settings gain "Account Mail": `account_mail_hourly` (most account mail in an hour, 10 to 1000, default 100) and `account_mail_staff` (default yes). The switch starts off, and nothing a player sees changes in this task: `requirevalidemail` stays locked off | Account mail must not turn on before a host has proved that mail from the game arrives and that its links reach the game (S11 design, decisions 1 and 5) | `configuration.php`, `lib/account_mail_admin.php`, `lib/configuration_descriptors.php`, `lib/settings.php`; `MailSwitchTest`, `test_account_mail_http.py::test_test_mail_round_trip_turns_account_mail_on` |
| The database | n/a | Two tables, `account_tokens` (the token's SHA-256 hash, never the token) and `account_mail_log` (what was asked and when, for the limits), and `accounts.emailverified`. A fresh install creates them; an existing Resurrection database gets them from upgrade step `0001-account-mail`, the project's first, which leaves the same schema | Account mail's state; installs are fresh only, and every release upgrades from the one before (`CLAUDE.md`) | `upgrades/0001-account-mail.php`, `lib/installer/fresh_install.php`; `UpgradeTest::testAccountMailStepMatchesTheFreshInstall`, `UpgradeTest::testAccountMailStepStoppedMidwayFinishesOnRerun` |

Task 12 (the S11 design, no code) is accepted at `ae4bd3b` (Modern core 43245774215, all 14 jobs; Baseline integrity
43245774307), and Jim approved the design with all nine recommendations and the verify prompt on 2026-11-12. What
stands between `main` and the `v1.0.0-rc.1` tag now: this task's CI acceptance; task 13b (account recovery) and task
13c (email verification, the verify prompt and the `requirevalidemail` lock lifted), each accepted by CI, with the
release notes and host guide updated; Jim's go; the version commit and its CI acceptance; and then the tag and the
package.

### Phase 6 task 13b: password recovery (S11, part 2)

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| Password recovery | "Forgotten Password" on the sign-in page and `create.php?op=forgot`: a character name, then a mail to the account's address, verified or not, with a link built from `SERVER_NAME` and carrying `emailvalidation` (an MD5 of the date and the password hash) that signed the player in; "Could not locate a character with that name" or "that account does not have an email address" told anyone which accounts exist and which have an address. Resurrection before this task: no recovery (`create.php?op=forgot` an unknown op, `op=val` 410) | Only while account mail is effectively on. `account.php?op=forgot` takes a login or an email address; every request that passes CSRF gets the same page ("If an account matches and can receive mail here, a message with a link is on its way. It works for 30 minutes. Check your spam folder too."), and the lookup, the token and the mail run after it, with the response held to 1.5 seconds where the server cannot finish it early. A mail goes only to an address verified for the account, never to a locked, banned or pending account, to a staff account only while allowed, and lists every eligible account on the address (at most 5) with its own link from `serverurl`. The link opens `account.php?op=reset` (a 15-minute grant, a 303, opening never uses it up); the new password is set in one transaction that raises `authversion`, ends every session of the account and uses every recovery link up. The player signs in afterwards, and a notice mail (no link, no IP) follows. While account mail is off, `op=forgot` says to use Petition for Help | The 1.1.2 reset was password-derived, went to unverified addresses, built its link from the request, signed the player in from the mail and told a requester which accounts exist (S05; S11 design, section 3, decisions 2 and 6) | `account.php`, `lib/account_recovery.php`; `MailRecoveryTest`, `test_account_recovery_http.py`; `PHASE6-TASK13B-20261112.md` |
| Staff accounts | Recoverable like any account | Recoverable by mail while `account_mail_staff` is on (the default); after a staff reset every other megauser gets a game mail and the game log has a line. Game Settings' Account mail section shows the setting and turns it on or off (POST, CSRF, action token); while it is off, a staff account's request gets the same page and no mail, and a link sent before cannot set a password | A staff account taken over by mail is the most damaging case; the other megausers must know, and a host can exclude staff (decision 3) | `lib/account_recovery.php`, `lib/account_mail_admin.php`, `configuration.php`; `MailRecoveryTest::testStaffResetNotifiesEveryOtherMegauser`, `test_account_recovery_http.py::test_staff_recovery_sends_notices_and_the_switch_excludes_staff` |
| The sign-in page | "Forgotten Password" nav always | "Forgot your password?" under the sign-in form, and "Forgot your password? Ask for a link by email" beside "Error, your login was incorrect", both to `account.php?op=forgot`, only while account mail is on; nothing while it is off | Section 6: a host whose mail does not work shows no recovery link | `home.php`, `login.php`; `test_account_recovery_http.py::test_the_sign_in_page_links_to_recovery_only_while_account_mail_is_on` |
| `account.php`'s footer | n/a (task 13a's page showed the footer's next-new-day time and page-gen timings) | No next-new-day time; of the page-gen line, only the query count | Every forgot-password answer must be the same page byte for byte; a clock or a timing in the footer would differ between requests and could tell one outcome from another | `lib/pageparts.php` (`RESURRECTION_QUIET_FOOTER`), `account.php` |

What stands between `main` and the `v1.0.0-rc.1` tag now: this task's CI acceptance; task 13c (email verification, the
email change, the verify prompt and the `requirevalidemail` lock lifted, with the release notes and host guide
updated), accepted by CI; Jim's go; the version commit and its CI acceptance; and then the tag and the package.

### Phase 6 task 13c: email verification, the address change and the lock lifted (S11, part 3)

Task 13b is accepted at `a4c2ea7` (Modern core 43333363270, all 14 jobs; Baseline integrity 43333363385).

| Area | 1.1.2 | Now | Why | Source |
|---|---|---|---|---|
| Changing the email address (F2) | Preferences' save form had an `email` field: no current password, the unanchored `is_email()`, a value that failed it saved anyway while `requireemail` was off, no `blockdupeemail` check, and no change at all while `requirevalidemail` was on (`prefs.php` lines 124 to 139 at the tag). Resurrection before this task kept that code | Preferences' own "Email address" section, never the save form (`saveuser()` never writes `emailaddress`, `emailverified` or `emailvalidation`). "Change my address" needs POST, CSRF, an action token and the current password, then the anchored address check and `blockdupeemail`. While account mail is on, nothing changes until the link mailed to the new address is confirmed (24 hours, once, on the old address and the `authversion`), a verified old address gets a notice of the request and of the change, without the new address and without a link, and an account may ask 3 times a day. While account mail is off, the change takes effect at once and leaves the address unverified | Anyone at an unlocked screen could point the account at their own address, and a bad value could be saved (task 12, F2; design section 4.2) | `lib/prefs_email.php`, `lib/account_verify.php`, `prefs.php`, `lib/saveuser.php`; `MailEmailChangeTest`, `test_account_verification_http.py::test_email_change_needs_password_and_confirmation` |
| Verifying an address | No verification after sign-up; the sign-up link (`create.php?op=val`) cleared `emailvalidation` | "Verify my address" in Preferences while account mail is on mails a link (24 hours, once; 3 an hour and 6 a day per account); its confirm page is a POST and sets `emailverified` to the address. Any later change of the address, from anywhere, leaves it unverified | Recovery goes only to a verified address (decision 2) | `lib/account_verify.php`, `account.php`; `MailVerificationTest`, `test_account_verification_http.py::test_preferences_verify_and_the_prompt` |
| Sign-up with "Require users to validate their email address" (`requirevalidemail`) | With it on, sign-up mailed a link built from `SERVER_NAME` and carrying `emailvalidation`, and sign-in after the right password said "Error, you must validate your email address before you can log in." (`create.php`, `login.php` line 50 at the tag). Resurrection before this task held it off and locked (task 7) | It reads as on only while account mail is effectively on; Game Settings shows it locked with "Turn on account mail first" otherwise, and accepts it once account mail is on. While it holds: the address is required and must pass the anchored check, sign-ups are limited to 5 an hour per requester, the account is made pending (`emailvalidation` `rz-pending`) and the verify mail goes after the "Check your inbox" page. Sign-in after the right password says "Confirm your email address first" and, behind a 10-minute grant from that sign-in, offers to send the link again; a wrong password gets the usual message. Confirming lets the account sign in. Unconfirmed sign-ups are removed by maintenance through `expiretrashacct`. While account mail is off, a pending account signs in as before. The user editor's existing clear action still lets an account in | With account mail proved, sign-up verification works again without the 1.1.2 link's flaws; with mail off nobody may be locked out (decisions 4 and 5) | `create.php`, `login.php`, `account.php`, `lib/accounts.php`, `lib/settings.php`, `lib/configuration_descriptors.php`, `lib/typed_editor.php`; `MailVerificationTest`, `test_account_verification_http.py::test_signup_verification_and_resend`, `test_requirevalidemail_in_game_settings`, `test_unconfirmed_signup_is_removed_by_maintenance`, `test_web_application.py::test_requirevalidemail_is_locked_off_http` |
| Notification mail: new in-game mail and the expiration warning (F3) | Sent to the account's address whatever it was (`lib/systemmail.php` line 103 and `lib/expire_chars.php` at the tag) | Unchanged while account mail is off. While it is on, only to an address verified for the account | A player could point game mail at a stranger's inbox (task 12, F3; decision 7) | `lib/systemmail.php`, `lib/account_mail.php`, `lib/char_expiration.php`; `MailVerificationTest::testNotificationMailGoesOnlyToVerifiedAddressesWhileAccountMailIsOn`, `MailVerificationTest::testExpirationWarningSkipsUnverifiedAddressesWhileAccountMailIsOn` |
| The verify prompt | None | While account mail is on, a signed-in player whose address is not empty and not verified sees one line on pages with a Preferences link: recovery works only for a verified address, with a link to Preferences. Dismiss (POST, CSRF) hides it until the address changes. Never shown while account mail is off | Players learn why their address matters (the 13c addition to the design) | `lib/account_verify.php`, `lib/pageparts.php`, `lib/prefs_email.php`, `assets/ui/resurrection.css`; `MailVerificationTest::testTheVerifyPromptShowsOnlyWhileAccountMailIsOnAndTheAddressIsUnverified`, `MailVerificationTest::testDismissHidesThePromptForThatAddressOnly` |

What stands between `main` and the `v1.0.0-rc.1` tag now: this task's CI acceptance; Jim's go; the version commit and
its CI acceptance; and then the tag and the package.

### Phase 6 task 14: the `1.0.0-rc.1` version commit

Task 13c is accepted at `0c034db` (Modern core 43369500162, all 14 jobs; Baseline integrity 43369499961); S11 is
complete. On Jim's go of 2026-11-13, the version commit sets the version to `1.0.0-rc.1` (`src/Version.php`,
`project.json` with `phase` `release-candidate`, `docs/VERSIONING.md`), so the footer and the home page show "Version:
Resurrection 1.0.0-rc.1, based on LoGD 1.1.2 Dragonprime Edition". No game behavior changes. The release notes are
dated and no longer a draft (`docs/PHASE6-TASK14-RC1-VERSION-20261113.md`).

What stands between `main` and the `v1.0.0-rc.1` tag now: this commit's CI acceptance; then the tag and the package
(`docs/RC-CUT-CHECKLIST.md`, sections 2 to 5).

### Phase 6 task 15: the `v1.0.0-rc.1` tag and pre-release

Task 14 is accepted at `2bbc69d`. The annotated tag `v1.0.0-rc.1` is on it, and the package is published as a GitHub
pre-release (`docs/PHASE6-TASK15-RC1-CUT-20261113.md`). No game behavior changes. Accepted at `95ae3f3`, Modern core
43461940045 (all 14 jobs; the release upgrade check installed `v1.0.0-rc.1` and upgraded it on both legs), Baseline
integrity 43461939958.

### Phase 6 task 16: rc.1 server-test fixes, part 1 (R1 to R3)

Found while installing `1.0.0-rc.1` on a real server (`ROADMAP.md`, "Found in the rc.1 server test";
`docs/PHASE6-TASK16-20261113.md`). No gameplay, balance or text a player sees changes.

| Area | 1.1.2 | Before (rc.1) | Now | Why | Source |
|---|---|---|---|---|---|
| The release package (R1) | A source archive with `README.txt`'s install steps (copy the files, run `installer.php`) | The zip held exactly the upload list at its top, with 1.1.2's `README.txt` as its only readme | One folder, `legend-of-the-green-dragon-resurrection-<version>/`: `upload/` (the upload list, unchanged), `INSTALL.txt` (check the SHA-256, upload the contents of `upload/`, read the host guide), the host guide, the release notes, `THIRD-PARTY-LICENSES.md`, `hosting/` with the sample rules, and copies of `LICENSE.txt`, `README.txt` and `NOTICE` | A host had no correct install instructions in the zip, and the documents must never land in the docroot, so they ship beside the upload | `scripts/build-release-package.py`, `docs/package/INSTALL.txt`, `tests/tooling/test_release_package.py` |
| Document references in the game's pages (R2) | Pages linked `installer.php` and named no document | The not-installed, "Upgrade Needed" and "Game Unavailable" pages, `setup.php`'s upgrade failures, `installer.php`'s 403 and Game Settings' locked-setting note named `docs/MODERN-INSTALLATION.md` or `docs/HOST-GUIDE.md`, which are not on the server | Each links the host guide's section online at this version's tag (`resurrection_doc_url()`, `resurrection_doc_link()`, built from `RESURRECTION_SOURCE_URL` and `src/Version.php`), opening in place; `installer.php`'s plain-text 403 prints the address. The shell commands' refusal texts are unchanged | The pages sent operators to files that are not on the server; operators read the host guide, not the developer guide | `common.php`, `lib/setup/run.php`, `installer.php`, `lib/typed_editor.php`, `lib/source_link.php`, `tests/unit/DocLinkTest.php` |
| `NOTICE`'s pointer (R3) | 1.1.2 had no `NOTICE` | It named `docs/THIRD-PARTY-LICENSES.md`, which the zip did not hold | It names `THIRD-PARTY-LICENSES.md` in the repository's docs folder and at the package's top level, and the package holds every file `NOTICE` names; the files in `upload/` that are not Resurrection's own are listed in `docs/THIRD-PARTY-LICENSES.md` | Every file the notice names should be where the notice says | `NOTICE`, `docs/THIRD-PARTY-LICENSES.md`, `tests/tooling/test_release_package.py` |

### Phase 6 task 17: rc.1 server-test fixes, part 2 (R4, R5, the provenance note)

Task 16 is accepted at `b932b10` (Modern core 43489858662, all 14 jobs; Baseline integrity 43489858524). On Jim's
decisions of 2026-11-13 (`ROADMAP.md`; `docs/PHASE6-TASK17-20261113.md`). No gameplay, balance or text a player sees
changes; the version stays `1.0.0-rc.1`.

| Area | 1.1.2 | Before (rc.1) | Now | Why | Source |
|---|---|---|---|---|---|
| The shell commands' refusal messages (R4) | 1.1.2 had no shell commands | An unknown option to `scripts/install.php` or `scripts/upgrade.php`, an upgrade without `--backup-confirmed`, and a failed upgrade each named `docs/MODERN-INSTALLATION.md` | Each names the host guide's matching section ("Install", "Upgrade", "Backups and restore") online at the running version's tag, through `resurrection_doc_url()`; exit codes, output streams, locks and JSON are unchanged. `CLAUDE.md`'s rule that the refusal texts stay word for word, which was for task 5a's refactor, now lets a message change on purpose with the tests that pin it | The documents are not on the server, and operators read the host guide | `scripts/install.php`, `scripts/upgrade.php`, `tests/unit/CommandLinkTest.php`, `tests/unit/UpgradeTest.php`, `tests/unit/DocLinkTest.php` |
| The game's icon (R5) | `favicon.ico` (16 px) and `favicon.png`, 1.1.2's, linked by one `<LINK REL="shortcut icon" HREF="favicon.ico" TYPE="image/x-icon"/>` in the template's `{headscript}` | The same | The dragon eye: `favicon.ico` (16, 32 and 48 px), `favicon.png` (32 px), `favicon.svg` and `apple-touch-icon.png` (180 px), built from `assets/brand/resurrection-eye.svg` by `scripts/art/build_favicon.py` (Chromium through Playwright, deterministic, nothing at run time). Every page, popup, the safe frame, the operator frame and `setup.php` carry three relative links in the head (`rel="icon"` `favicon.ico` `sizes="any"`, `rel="icon"` `favicon.svg` `type="image/svg+xml"`, `rel="apple-touch-icon"`) through `resurrection_icon_links()`. CC BY-SA 4.0, Phoenix 2:33 LLC: `assets/LICENSE`, `NOTICE` and `assets/README.md` cover `assets/brand/` and the four icon files. The art palette gains `#12100D` and `#3E6B33` | Jim's choice of 2026-11-13 (option A): the game's own icon | `lib/output.php`, `lib/pageparts.php`, `assets/`, `tests/tooling/test_favicon.py`, `tests/tooling/test_art.py`, `tests/unit/TemplateRenderTest.php` |
| The host guide's hosting note | None | The public hosting gates were the project's | The host guide says at its top that Resurrection is finished as a showcase at `1.0.0` and that the gates the code does not meet belong to whoever runs a public server; its upload and served lists and the sample nginx rules name the icon files | Jim's decision of 2026-11-13 on the finish line | `docs/HOST-GUIDE.md`, `docs/hosting/nginx.conf` |
| The provenance note | None | `THIRD-PARTY-LICENSES.md` called two items "not accounted for" | It and the rc.2 notes say what they are: the authorship of the four images inherited from 1.1.2, and the bundled modules' code by authors other than 1.1.2's own. Both ship as part of the 1.1.2 distribution under its license, as 1.1.2 shipped them. Nothing was removed | State the two open provenance items plainly for hosts | `docs/THIRD-PARTY-LICENSES.md`, `docs/RELEASE-NOTES-1.0.0-rc.2.md` |

Later change to the row "The game's icon (R5)": maintenance task 28 replaced the dragon eye with a green L, built by
`scripts/art/build_favicon.py` into the same four files, from `assets/brand/enhanced-l.svg`.

### Phase 6 task 18: the four known-issue fixes (sign-in throttling, N11, N1, N3 and N8)

Task 17 is accepted at `350a19e` (Modern core 43562699294, all 14 jobs; Baseline integrity 43562699280). The four
known-issue fixes of Jim's finish line (decision 1 of 2026-11-13; `docs/PHASE6-TASK18-20261114.md`). No gameplay or
balance changes; the version stays `1.0.0-rc.1`.

| Area | 1.1.2 | Before (rc.1) | Now | Why | Source |
|---|---|---|---|---|---|
| Failed sign-ins (F4) | No throttle. A failure on an existing login wrote the whole POST, the address, the account and the `lgi` cookie to `faillog`; 10 such failures from one address in a day (a superuser's counting twice) banned the address for 3 hours a failure and mailed the staff | No throttle and no ban: one fixed `invalid_credentials` row (the raw `REMOTE_ADDR`, account 0, no id) | Three limits, each a bounded Game Settings value: one name from one address, 5 in 15 minutes (`signin_fail_pair`, 3 to 100); one address, 20 in 15 minutes (`signin_fail_address`, 5 to 1000); one name from every address, 50 in an hour (`signin_fail_account`, 20 to 1000, high on purpose). Over any limit: "Too many attempts. Try again in N minutes.", no password checked, a `signin_throttled` row that no limit counts. The address is `REMOTE_ADDR` (IPv6: its /64), never `X-Forwarded-For`. A successful sign-in clears nothing; the admin's reset and the user editor are unchanged; no ban and no staff mail | Guessing passwords was unlimited, and a public host needs a limit (the abuse controls gate) | `login.php`, `lib/signin_throttle.php`, `lib/settings.php`, `lib/configuration_descriptors.php`, `lib/typed_editor.php`, `lib/installer/installer_default_settings.php`, `tests/unit/SignInThrottleTest.php`, `tests/tooling/test_signin_throttle_http.py` |
| An unknown sign-in name | An unknown login ran one query and wrote no `faillog` row; an existing one wrote a row, so the log and the time differed | An unknown login skipped the password check: it answered in a small part of a wrong password's time (measured: 0.029 s against 0.268 s) | Every sign-in checks a password: an unknown name, or one that is not 1 to 50 printable ASCII characters (looked up nowhere), is checked against a fixed bcrypt hash of `PASSWORD_DEFAULT`'s cost, and a locked account's own hash is checked too. Status, headers, body, message and `faillog` row are the same (measured: medians within 4 per cent) | The sign-in form showed which logins exist | `lib/accounts.php`, `lib/signin_throttle.php`, `tests/unit/SignInThrottleTest.php`, `tests/tooling/test_signin_throttle_http.py` |
| A `faillog` row's id | The `lgi` cookie | Empty | The sign-in name's key: 32 hex characters of SHA-256 over `signin:` and the name as the database compares logins (case and trailing spaces ignored), the same whether or not an account has it | The limits count by name without storing the name | `lib/signin_throttle.php`, `tests/tooling/test_web_application.py` |
| Keeping `faillog` | Each failure deleted rows older than a quarter of `expirecontent` days (45 by default) | Nothing deleted the rows | Daily maintenance deletes rows older than 30 days, sign-in's and `setup.php`'s (whose own count is 15 minutes) | The table grew without end | `lib/newday/newday_runonce.php`, `lib/signin_throttle.php`, `tests/unit/SignInThrottleTest.php` |
| Game Settings entries that do nothing (N11) | `newdaycron`, read by `newday.php` (on, the daily run waited for a cron job), and the Error Notification section (`show_notices`, `notify_on_warn`, `notify_on_error`, `notify_address`, `notify_every`), read by `lib/errorhandler.php` | Listed, but nothing read them: daily maintenance has its own triggers (`cron.php`, `webcron.php`), `newdaycron`'s notes still cited 1.1.2's cron steps and the DragonPrime wiki, and `lib/errorhandler.php` is gone | Not in Game Settings. A stored row is left alone and the fresh install's defaults are unchanged; no upgrade step | A setting that does nothing misleads the operator | `lib/configuration_descriptors.php`, `tests/unit/GameSettingsDeadTest.php`, `tests/unit/PopupAdminRenderTest.php` |
| `beta`, `betaperplayer` (N11) | "Enable beta features for all players?" and "Enable beta features per player?" | The same; what they gate, `pavilion.php`, is not in the tree | Kept, since code still reads them (`common.php`; `betaperplayer` also `village.php`, `moderate.php`, `lib/commentary.php`), each label ending "(Does nothing in this game: its beta page pavilion.php is not part of it.)" | Say it where the operator reads it: Game Settings shows no notes | `lib/configuration_descriptors.php`, `tests/unit/GameSettingsDeadTest.php` |
| Asset URLs (N1) | Each skin linked its stylesheet and scripts with no version | `assets/ui/` stylesheets and scripts, `resurrection.css`'s `@import` lines and `fonts.css`'s font files with no version | Every stylesheet, script and font URL carries `?v=` and the first 12 hex characters of the file's SHA-256: the game's own links through `\Resurrection\Ui\AssetUrl` (computed once per request; `prepare_template()` versions the template after its checks), the URLs inside the stylesheets written by `scripts/asset-versions.py` (`--check` and `tests/tooling/test_asset_versions.py` fail when one is stale). Relative and same-origin, so the Content Security Policy is unchanged. Images keep plain URLs: the art is fixed at `1.0.0`, a stale image breaks nothing, and the host guide says to let browsers revalidate them | After an upgrade a cached stylesheet or script could outlast the new version | `src/Ui/AssetUrl.php`, `lib/template.php`, `lib/output.php`, `lib/pageparts.php`, `assets/ui/resurrection.css`, `assets/ui/fonts.css`, `scripts/asset-versions.py`, `docs/HOST-GUIDE.md` (section 9), `tests/unit/AssetUrlTest.php`, `tests/tooling/test_asset_versions.py` |
| Phone tap targets (N3, N8) | Small text links | At 390 wide: the sort headers on `modules.php` and `user.php` 13 px high; the Edit links on `user.php`, `titleedit.php` and `creatures.php` about 25 x 16; translator mode's T links 8 to 9 px wide | At most 600 px wide, those links (`tr.trhead a`; the Edit, Ban and Log links, which now carry `rz-tap-phone`; `a.t`, `a.thot`) are at least 44 x 44 (`--touch-target`), from `assets/ui/resurrection.css` only; the desktop is unchanged. The about pages' markup stays 1.1.2's: their T links are the translator's | The review's NICE items N3 and N8 | `assets/ui/resurrection.css`, `lib/user/user_.php`, `titleedit.php`, `creatures.php`, `tests/tooling/test_ui_forms.py` |

### Phase 6 task 18's fix: upgrade step 0002 and the Delete buttons

Task 18's CI at `f198947` failed (Modern core 43598841618, 12 of 14 jobs): an rc.1 database upgraded to it lacked the
three sign-in limit rows a fresh install writes (`docs/PHASE6-TASK18-20261114.md`, "CI failure and fix"). No gameplay
or balance changes; the version stays `1.0.0-rc.1`.

| Area | 1.1.2 | Before (task 18) | Now | Why | Source |
|---|---|---|---|---|---|
| The sign-in limit settings in an upgraded database | n/a (no limits) | A fresh install wrote `signin_fail_pair` = 5, `signin_fail_address` = 20 and `signin_fail_account` = 50; an rc.1 database upgraded to task 18 had no such rows (the game read the same defaults, but the two databases differed) | Upgrade step `upgrades/0002-signin-limits.php` adds each missing row with its default; an existing row, one an administrator changed included, is left alone, and a rerun changes nothing. The fresh install records it as applied. It is the first upgrade step a released game runs | Every release must upgrade to exactly what a fresh install gives | `upgrades/0002-signin-limits.php`, `upgrades/README.md`, `tests/unit/UpgradeTest.php`, `tests/unit/FreshInstallTest.php`, `scripts/release-upgrade-check.py` |
| The Title and Creature Editors' Delete and Del buttons on a phone | Small text links | Already at least 44 x 44 at 390 wide, through the general button rule (task 8), but without the class their Edit links carry | They carry `rz-tap-phone` too, so the staff-table rule makes them whole tap targets beside their Edit links; measured at 390 wide, unchanged in size. The desktop is unchanged | The brief asked for the same class beside the Edit links | `lib/content_editor.php`, `titleedit.php`, `creatures.php`, `assets/ui/resurrection.css`, `tests/tooling/test_ui_forms.py`, `tests/unit/PopupAdminRenderTest.php` |

### Phase 6 task 19: every tap target at 390, site-wide (N3, N8)

Task 18 is accepted at `067c7f8`, through its fix (Modern core 43611915640, all 14 jobs; Baseline integrity
43611915631). Task 18 fixed the tap targets the review named and found five more editors with small Edit links; this
task measures every page once and closes N3 and N8 (`docs/PHASE6-TASK19-20261115.md`). No gameplay, balance or text
changes; the version stays `1.0.0-rc.1`.

| Area | 1.1.2 | Before (task 18) | Now | Why | Source |
|---|---|---|---|---|---|
| Phone tap targets, site-wide | Small text links | At 390 x 844 the tap-target crawl (601 pages, four roles, the popups included) found 459 targets under 44 x 44: links alone in a table cell (315: the weapon, armor, master, taunt, mount, companion and drink editors' Edit links, about 25 x 16; the Module Manager's actions; the Warriors list's names, 13 px high; the superuser's forest and healer event list; the petition list's View), the commentary's speakers (38) and the moderation pages' Ban links (20), checkboxes (20 x 20, their label read by screen readers only) and area links (12), the FAQ's contents and Return to Contents links (36), the MoTD's Add and Return links (10), the inbox's subjects (16 px high) and the petition's write-a-mail icon (16 x 23) | Every one is at least 44 x 44 on a phone, from `assets/ui/resurrection.css` only, under the phone breakpoint, by selector: no page's markup changes. The moderation checkbox's "Select this comment" label shows beside it on a phone as its tap target. The one exemption is running text, a link inside a sentence of game prose: about.php's credit paragraphs (1.1.2's markup), the petition form's "check out the FAQ", and an address inside a petition's own text. The desktop is unchanged at 1440 | The review's N3 and N8, closed site-wide | `assets/ui/resurrection.css`, `docs/UI-DESIGN-SPEC.md` (Accessibility, "Tap targets"), `tests/browser/tap_targets.py`, `tests/browser/tap-targets.js`, `tests/tooling/test_ui_forms.py` |

### Phase 6 task 20: rc.1 server-test fixes, part 3 (R6 to R9)

Task 19 is accepted at `c6a89d7` (Modern core 43744470931, all 14 jobs; Baseline integrity 43744470902). Found in Jim's
rc.1 server test on 2026-11-15 (`ROADMAP.md`, R6 to R9; `docs/PHASE6-TASK20-20261116.md`). One new line a player sees
(R8); no gameplay or balance changes; the Dark Horse games are unchanged; the version stays `1.0.0-rc.1`.

| Area | 1.1.2 | Before (rc.1) | Now | Why | Source |
|---|---|---|---|---|---|
| Leaving the Dark Horse Tavern (R6) | Leaving went back to the forest | After a game of stones, dice or five-six, every page that read the tavern's state (the forest, after "Leave the tavern") answered 500: `Class "Resurrection\Game\StonesState" not found` at `src/Game/DarkHorseState.php:50` (`DiceGame` at :56, `FiveSixGame` at :64), because `lib/darkhorse_entry.php` loaded `DarkHorseState.php` without the classes it reads | The player leaves and lands on the forest after any of the three games | Jim's rc.1 server answered `GET /forest.php` with 500 three times after he left the hut | `src/autoload.php`, `tests/tooling/test_web_application.py` (`test_darkhorse_round_trip_back_to_the_forest_after_every_game_http`) |
| Loading the game's classes (R7) | No classes under a namespace | Each file required the `src/` classes it used by hand; the shipped game has no `vendor/`, so nothing loaded a class a file had missed | `src/autoload.php`: one PSR-4 loader for `Resurrection\` mapped to `src/` (names checked, nothing outside `src/`, no dependency), required by all 65 entry points right after their guard, and by `tests/bootstrap.php` before Composer's. The existing requires stay | One missing require crashed a page on a real server; the loader is the net under them | `src/autoload.php`, every entry point, `tests/bootstrap.php`, `tests/unit/AutoloadTest.php` |
| A failure the game catches and answers with a 5xx | n/a | 43 places (32 `catch (Throwable)` blocks and 11 failure helpers) told the player "Nothing was changed" with a 500 and wrote nothing to any log | Each writes one line first: `Resurrection: <page> failed: <class> at <file>:<line>`, never the message, arguments or trace. Uncaught errors already got PHP's own line with the file and line, and still do | A host saw a 500 and no reason | `src/Http/FailureLog.php`, the 43 sites, `tests/unit/FailureLogTest.php`, `tests/tooling/test_web_application.py` (`test_a_caught_failure_answered_500_leaves_one_log_line_http`) |
| Ready to challenge the master (R8) | The experience bar and Bluspring's answer to "Question Master"; nothing else said the player could level | The same, in the new UI | At the next level's requirement (levels 1 to 14, alive), one line in the character panel and in the phone header's bars: "You are ready to challenge your master at the Warrior Training.", the place a link to `train.php` where the page already offers that navigation (forced navigation is unchanged), plain text elsewhere. Gone below the requirement and after levelling. A template part, `levelready`, styled from `assets/ui/resurrection.css`; no inline script or style | Jim's rc.1 test: nothing told the player what to do when the bar filled | `lib/pageparts.php`, `templates/resurrection.htm`, `src/Ui/SafeFrame.php`, `assets/ui/resurrection.css`, `tests/tooling/test_web_application.py` (`test_ready_to_challenge_line_at_the_requirement_and_gone_after_training`) |
| Seed text with lost letters (R9) | Latin-1 bytes in a Latin-1 game: master 5 "Unélith", `serverlanguages` "Français" and "Español", the nasty word "kyrpä*" | The installer carried U+FFFD (as the historical tag's file does) where those letters were lost, so the pages showed "Un?lith" or "Un�lith"; `prefs.php`'s default language list had the same | The UTF-8 text 1.1.2 meant, in a fresh install and `prefs.php`; upgrade step `upgrades/0003-utf8-seed-text.php` writes it into an rc.1 database, each value only where it is still exactly the rc.1 bytes, so an administrator's edit stays, and a rerun changes nothing | A UTF-8 game showed its own seed data broken | `lib/installer/installer_sqlstatements.php`, `prefs.php`, `upgrades/0003-utf8-seed-text.php`, `tests/unit/UpgradeTest.php`, `tests/unit/FreshInstallTest.php`, `tests/tooling/test_utf8_text.py`, `tests/tooling/test_web_application.py` (`test_master_five_reads_unelith_in_the_training_and_the_masters_editor`) |
| The censor's look-alike letters | Raw Latin-1 bytes in the patterns (`ª`, `À` to `Å`, `ç`, `§` and others) | The same raw bytes, so the file was not valid UTF-8 | The same bytes as PCRE octal escapes (`\252`, `\300`, ...): 184 patterns compare byte for byte with 1.1.2's, and match the same 194 of 81,696 test strings. The file is ASCII | Every shipped text file is valid UTF-8 | `lib/censor.php`, `tests/tooling/test_utf8_text.py` |
| The host guide's logs | n/a | Section 12 named "the host's error log, or `error_log`" | Section 1 sets `error_log` to a file the PHP user can write (with PHP-FPM, `php_admin_value[error_log]` in the pool); section 12 says where PHP's errors go without it (nginx's site error log, lines with `FastCGI sent in stderr`) and lists the new line; the sample nginx rules name the site's `error_log` | Jim found the crash only in nginx's log | `docs/HOST-GUIDE.md`, `docs/hosting/nginx.conf` |

### Phase 6 task 21: the `1.0.0-rc.2` version commit

Task 20 is accepted at `27c3f94` (Modern core 43789198080, all 14 jobs; Baseline integrity 43789198083). On Jim's go of
2026-11-16, the version commit sets the version to `1.0.0-rc.2` (`src/Version.php`, `project.json` with `phase`
`release-candidate`, `docs/VERSIONING.md`), so the footer and the home page show "Version: Resurrection 1.0.0-rc.2,
based on LoGD 1.1.2 Dragonprime Edition", and the links the game prints to the host guide point at the `v1.0.0-rc.2`
tag. No game behavior changes. The rc.2 release notes are dated and no longer a draft, and rc.2's tag message is in
`docs/RC-CUT-CHECKLIST.md`, section 3 (`docs/PHASE6-TASK21-RC2-VERSION-20261116.md`).

What stands between `main` and the `v1.0.0-rc.2` tag now: this commit's CI acceptance; then Jim runs the release cut
workflow, which makes the tag, the package and the pre-release (`docs/RC-CUT-CHECKLIST.md`, sections 2 to 5).

### Phase 6 task 22: R10, the refused-action dead end

Task 21 is accepted at `100103d` (Modern core 43852203138, all 14 jobs; Baseline integrity 43852203104), and
`1.0.0-rc.2` is cut (tag `v1.0.0-rc.2`, `147ad5a`, by the release cut workflow, run 43944843726). Found in Jim's rc.2
server test on 2026-11-16 (`ROADMAP.md`, R10; `docs/PHASE6-TASK22-20261116.md`). No gameplay or balance changes; one
new page a player can see (the refusal); the version stays `1.0.0-rc.2`.

| Area | 1.1.2 | Before (rc.2) | Now | Why | Source |
|---|---|---|---|---|---|
| A forest search after the game day rolled over | The search was a link, and `forest.php?op=search` ran `checkday()`: a due new day sent the player to `newday.php` first | The search link showed a form and never checked the day; its POST spent the form's action token, then refused the search for the new day with a plain 409, "Forest combat unavailable." | Following a search link (Look for Something to Kill, Go Slumming, Go Thrillseeking, Search Suicidally) after the game day rolled over runs `checkday()` again, as 1.1.2 did. A search posted after the rollover is refused before its token is spent, in the game's frame (the next row). Unfinished onboarding (no race or specialty), which Resurrection's `is_new_day()` also counts, keeps the search form and its later refusal as before (`test_ordinary_forest_search_escape_and_event_handoff`) | Jim's game day rolled over while he was in the forest; he came in through the Dark Horse Tavern and never passed the village, whose page starts a due new day | `lib/forest_combat.php`, `tests/tooling/test_web_application.py` (`test_a_forest_search_after_the_day_rolls_over_is_refused_before_it_is_spent_http`) |
| A refused action or form on a game page | No action tokens; a stale form did its action again | A bare text page, "Expired or repeated action." (409) or "Invalid form submission." (403), with no link. The refused request kept nothing, so forced navigation sent every later request to `badnav.php`, which replays the kept page, the refused form, its token spent: refused on every press. Only an administrator got out, through the Grotto | The same status, in the game's frame: the credits, "That action has expired. Nothing was changed." and a way out. A 409 is kept as the player's page in place of the refused form, adds the way back to the village (the Shades for the dead) to the navs the last page allowed, and makes it the return page, writing nothing else; a 403 saves nothing at all and links to `badnav.php`, the player's own page with this session's form. The refused action still does nothing, and a stale token stays refused. Pages outside forced navigation (mail, the MoTD, petitions, the translator, `account.php`, signed-out pages, `setup.php`) and `newday.php` keep their plain text | A refused action trapped every player who was not an administrator | `lib/web_security.php` (`resurrection_refuse_action()`), `lib/player_mutation.php`, `lib/forcednavigation.php`, `lib/saveuser.php`, `lib/user_editor.php`, `tests/tooling/test_web_application.py` (`test_a_refused_action_answers_in_the_game_frame_with_a_way_to_the_village_http`, `test_badnav_never_sends_a_player_back_to_a_refused_form_http`) |

Later change to the row above, its last sentence: since maintenance task 99 the mail, MoTD, petition and Translator Tool
pages are pages of the game, so their refusals (the mail and comment limits, the MoTD's Del question) are framed too,
in the game's frame with a way back (`resurrection_refuse_inline()`). A request with no signed-in player on such a
page still gets plain text.

### Phase 6 task 23: the `1.0.0-rc.3` version commit, and the search link after a rollover

Task 22 is accepted at `088b43c` (Modern core 43971175438, all 14 jobs; Baseline integrity 43971175428). On Jim's go of
2026-11-16, the version commit sets the version to `1.0.0-rc.3` (`src/Version.php`, `project.json` with `phase`
`release-candidate`, `docs/VERSIONING.md`), so the footer and the home page show "Version: Resurrection 1.0.0-rc.3,
based on LoGD 1.1.2 Dragonprime Edition", and the links the game prints to the host guide point at the `v1.0.0-rc.3`
tag. The rc.3 release notes are dated and no longer a draft, and rc.3's tag message is in `docs/RC-CUT-CHECKLIST.md`,
section 3. One behavior change, on Jim's choice of 2026-11-16 to fix it in this commit
(`docs/PHASE6-TASK23-RC3-VERSION-20261117.md`):

| Area | 1.1.2 | Before (task 22) | Now | Why | Source |
|---|---|---|---|---|---|
| The forest search link after the game day rolled over, for a dead, 0 HP or mid-fight player | `forest.php?op=search` ran `checkday()` before anything else: a due new day sent the player to `newday.php` first | Task 22's rollover check ran after the forest state check, so for a player the forest refuses as they are (dead, no hitpoints, or an encounter active) the link still answered the plain 409, "Forest combat unavailable. Stored state was preserved; ..." | The rollover check runs first: the link begins the new day for them as for any player (302 to `newday.php`), and after it the forest works; a search posted after the rollover gets task 22's framed refusal. Without a rollover, those states answer as before | Jim's rc.2 server showed that GET on 2026-11-16 (`forest.php?op=search&c=4-005017`); only those states give it | `lib/forest_combat.php`, `tests/tooling/test_web_application.py` (`test_a_search_link_after_the_rollover_begins_the_new_day_for_a_dead_hurt_or_fighting_player_http`) |

What stands between `main` and the `v1.0.0-rc.3` tag now: this commit's CI acceptance; then Jim runs the release cut
workflow, which makes the tag, the package and the pre-release (`docs/RC-CUT-CHECKLIST.md`, sections 2 to 5).

### Phase 6 task 24: R11, the forest after the new day's Continue

Task 23 is accepted at `0632351` (Modern core 43999468955, all 14 jobs; Baseline integrity 43999469169), and Jim cut
`v1.0.0-rc.3` from it (release cut run 44055317395). On his rc.3 server on 2026-11-17 (level 2, 10 forest fights), the
new day's Continue answered the plain 409 "Forest combat unavailable. Stored state was preserved; reload for a fresh
form, or request operator repair if it remains invalid.", with no link (`ROADMAP.md`, R11;
`docs/PHASE6-TASK24-20261117.md`). He was in a fight when the game day rolled over: the search link began the new day
(task 23) and stayed the return page, so Continue went to it, and a search while a fight is stored was refused,
plainly. No balance changes; the version stays `1.0.0-rc.3`.

| Area | 1.1.2 | Before (rc.3) | Now | Why | Source |
|---|---|---|---|---|---|
| A forest search while a fight is stored | The search link (`forest.php?op=search`) started a new search: the new encounter replaced the stored fight, so a search was a way out of any fight | The search link and a posted search answered the plain 409 "Forest combat unavailable. ..." ("Encounter already active"), with no link | The search link shows the stored fight, the fight page (`forest.php?op=fight`), with nothing spent or reset, and it plays on. A search posted is refused in the game's frame (task 22's refusal, the same 409), with its one way out back to the fight, made the return page | The new day's Continue to the search link left Jim with no way on. The fight stays the player's rather than 1.1.2's replacement, which let any search escape a fight | `lib/forest_combat.php`, `tests/tooling/test_web_application.py` (`test_the_new_days_continue_after_a_search_link_shows_the_kept_fight_http`, `test_the_new_days_continue_shows_the_kept_fight_to_a_player_who_was_dead_or_had_no_hitpoints_http`, `test_a_search_posted_while_a_fight_is_stored_is_refused_with_the_way_back_to_the_fight_http`) |
| A forest search with no forest fights left | "You are too tired to search the forest any longer today.  Perhaps tomorrow you will have more energy.", with the forest (its `forest.php`, line 58) | The search link showed a search form; its POST answered the plain 409 "Forest combat unavailable. ..." | 1.1.2's text, in the game's frame with the forest's own navs, for the link and for a form posted (with its CSRF token); nothing is spent | 1.1.2's page, restored | `lib/forest_combat.php` (`resurrection_forest_tired()`), `tests/tooling/test_web_application.py` (`test_a_search_with_no_forest_fights_left_is_the_tired_page_in_the_forest_http`) |
| The forest's other refusals (400 "Invalid Forest action.", 409 "Forest combat unavailable. ...", 500 "Forest action was not completed. ...", and the specialty round's 400, 409 and 500) | No such refusals | Bare text with no link | The same status and message in the game's frame, with one way out: back to the fight while one is stored and valid, else the forest while the forest works for the player, else the village (the Shades for the dead), made the return page. Only the navigation is written; a 500 is still logged (`FailureLog`). Pages outside forced navigation keep the plain text | The same dead end as R10, for any kept page, `badnav.php` replay or Continue that lands on a refused forest page | `lib/web_security.php` (`resurrection_refuse_page()`), `lib/forest_combat.php`, `lib/specialty_combat.php`, `tests/tooling/test_web_application.py` (`test_a_refused_forest_page_answers_in_the_game_frame_with_a_way_out_http`) |

`forest.php` with no `op` still shows the forest, as 1.1.2's did, while a fight is stored: its search links now lead to
that fight. Other pages that refuse with bare text are listed, not changed, in `docs/PHASE6-TASK24-20261117.md`.

### Phase 6 task 25: the `1.0.0-rc.4` version commit

Task 24 is accepted at `91559fa` (Modern core 44126961634, all 14 jobs; Baseline integrity 44126961852). On Jim's go of
2026-11-17 ("go rc.4"), the version commit sets the version to `1.0.0-rc.4` (`src/Version.php`, `project.json` with
`phase` `release-candidate`, `docs/VERSIONING.md`), so the footer and the home page show "Version: Resurrection
1.0.0-rc.4, based on LoGD 1.1.2 Dragonprime Edition", and the links the game prints to the host guide point at the
`v1.0.0-rc.4` tag. The rc.4 release notes are dated and no longer a draft, and rc.4's tag message is in
`docs/RC-CUT-CHECKLIST.md`, section 3. No behavior change; no stored row changes, so no upgrade step. Jim's decision of
2026-11-17 keeps `forest.php` with no `op` showing the forest menu while a fight is stored, as 1.1.2 did, for `1.0.0`
(`docs/PHASE6-TASK25-RC4-VERSION-20261117.md`).

What stands between `main` and the `v1.0.0-rc.4` tag now: this commit's CI acceptance; then Jim runs the release cut
workflow, which makes the tag, the package and the pre-release (`docs/RC-CUT-CHECKLIST.md`, sections 2 to 5).

### Phase 6 task 26: R12 and R13, dead ends on the training page and after a special ability

Task 25 is accepted at `8aa67b8` (Modern core 44141402100, all 14 jobs; Baseline integrity 44141401926), and Jim cut
`v1.0.0-rc.4` from it (release cut run 44146251504). On his rc.4 server on 2026-11-18 he found two dead ends
(`ROADMAP.md`, R12 and R13; `docs/PHASE6-TASK26-20261118.md`). R12: the game day rolled over at the training yard;
after signing in again the yard showed its Challenge form, and Challenge answered the bare 409 "Training unavailable.
Stored state was preserved. Reload for a fresh form, or request operator repair if state remains invalid.", with no
link. R13: in a forest fight, after a special ability's round, the page had only Continue, and after the day's last use
nothing to press. No balance changes; no stored row changes, so no upgrade step; the version stays `1.0.0-rc.4`.

| Area | 1.1.2 | Before (rc.4) | Now | Why | Source |
|---|---|---|---|---|---|
| The training yard after the game day rolls over | `train.php` called `checkday()` on the yard, its Question page and the level-15 page, so the yard began the new day; the sign-in loaded the return page (`login.php` redirected to `restorepage`), so a yard kept from the old day began it too | No page of the yard began the new day; the sign-in goes to `village.php`, then `badnav.php`, which replayed the kept yard with its Challenge form, and Challenge refused the new day (bare 409) | Every page of the yard a GET shows begins a due new day first, before the training state is checked; nothing is spent, and the new day's Continue returns to the yard. A Challenge (or the truant's autochallenge) posted after the rollover, from a page loaded before it, is refused in the game's frame before its action token is used, with one way out, the yard, whose page begins the new day; `seenmaster` is not set | 1.1.2's order, `checkday()` before the training page, with forced navigation's replay in place of 1.1.2's redirect; a refusal never a dead end (task 22's rule) | `lib/training_combat.php`, `lib/datetime.php` (`resurrection_day_rolled_over()`, `resurrection_checkday_on_rollover()`) |
| A sign-in after the rollover | `login.php` redirected to `restorepage`, whose page called `checkday()` | `badnav.php` replayed the kept page as it was; its own `checkday()` check read the session's copy of the page, which `page_footer()` always clears (dead code, in 1.1.2 too) | `badnav.php` reads the kept page itself: when it carries `checkday()`'s mark (`<!--CheckNewDay()-->`) and the game day has rolled over, the new day begins first, and its Continue returns to that kept page (`checkday()` no longer records `badnav.php` as the return page). Unfinished onboarding is not a rollover; such a page is replayed as before | The sign-in's way back to the kept page is `badnav.php`; it begins the new day where 1.1.2's return page did | `badnav.php`, `lib/datetime.php` |
| A master fight stored when the game day rolls over | The new day reset `seenmaster`; `train.php?op=fight` played the stored fight on anyway (it never checked `seenmaster`), and after a loss another challenge was open the same day | The new day reset `seenmaster`, and Resurrection accepts a stored master fight only while `seenmaster` is set (the challenge sets both in one transaction), so every page of the fight answered the bare 409 | The new day leaves `seenmaster` set while a master fight is stored (`resurrection_newday_master_fight_kept()`): the kept fight is the new day's challenge, shown as it was and played to its end; a victory resets `seenmaster` as before (multimaster), and after a loss no second challenge follows that day | No dead end and nothing unearned: the fight is not lost, and the day gives one challenge, as every other day does; keeping the check that a stored master fight has `seenmaster` set (a fight with `seenmaster` 0 is still refused as invalid stored state) | `lib/newday_daily.php`, `lib/newday_daily_outcomes.php` |
| Training's refusals (400 "Invalid training action.", 409 "Training unavailable. ...", 500 "Training action was not completed. Request a fresh form.", and `train.php`'s 409 "Invalid stored training state. ..." and 500 "Training could not be loaded. ..." while `common.php` loads) | No such refusals | Bare text with no link | The same status and message in the game's frame, with one way out: the fight while a master fight is stored, else the yard while training works for the player (the yard also while the day has rolled over), else the village, or the Shades for the dead; that way out is the return page, so the next sign-in comes back to it. `train.php`'s 400 for an unknown parameter comes before `common.php` and stays plain | A refusal never a dead end (tasks 22 and 24) | `lib/training_combat.php`, `train.php` |
| The graveyard after the rollover | `graveyard.php` called `checkday()` before its search and torments | The torment route (the graveyard's page, its search) came before `checkday()`, so a dead player's graveyard after the rollover offered the search, whose press refused the new day (bare 409 "Graveyard combat unavailable. ...") | The graveyard's GET (its page, the search, a torment's round) begins a due new day first while no torment is stored; its page leaves `checkday()`'s mark, so the sign-in's replay begins it too. A torment stored at the rollover plays to its end, as before | 1.1.2's order | `graveyard.php`, `lib/graveyard_combat.php` |
| Fleeing the Dragon to the inn after the rollover | `inn.php` called `checkday()` before every op | The flight's page (`inn.php?op=fleedragon`) and its refusal came before `checkday()`; with no Dragon to flee (a new sign-in, or the new day) the refusal was the bare 409 "There is no dragon to run from." | The flight's GET begins a due new day first. The new day ends the encounter, so the Continue back to it finds no Dragon: on a GET that refusal keeps its status and message, in the game's frame, with the way into the inn (the Shades for the dead) | 1.1.2's order; a refusal never a dead end | `inn.php` |
| A special ability in a forest fight | `forest.php?op=fight&skill=..&l=..`: the ability ran inside the fight's round, and the page was the fight with its navs (`fightnav()`: Fight, Run, the abilities, autofight) | `forest.php?op=specialty`'s POST ran the round and showed only Continue and the abilities with uses left; Continue's GET showed only those abilities; after the day's last use, nothing to press | The round's page is the forest fight as the Fight round shows it: the enemies, Fight and Run, the abilities with uses left, autofight where the settings allow it; after a win or a loss the fight's outcome and its navs. The GET of `forest.php?op=specialty` shows what `forest.php` shows: the stored fight, or the forest when none is stored; nothing is spent | 1.1.2's page after an ability; no dead end | `lib/specialty_combat.php`, `lib/forest_combat.php` (`resurrection_forest_round_navs()`), `forest.php` |

The other places that offer abilities were checked: the Dragon's round already shows its Fight, autofight and abilities
(and, as in 1.1.2, no Run); PvP, training and the graveyard offer none. The sweep of the other pages a player reaches
for a refusal before `checkday()` found no other (`docs/PHASE6-TASK26-20261118.md`, "The sweep").

### Phase 6 task 27: no dead ends, part 1 (the game's own refusals, the player wording, the forest with no op)

Task 26 is accepted at `8ab8888` (Modern core 44337851502, all 14 jobs; Baseline integrity 44337851494). Jim decided on
2026-11-18 that the after-`1.0.0` items are fixed before `1.0.0` (`ROADMAP.md`); this is the first part. Jim's rc.2 to
rc.4 server tests found three dead ends in a row (R10, R12, R13), each a player path ending on a bare status and text.
The sweep at `8ab8888` found 275 such refusals in the tree: 124 on the game's own player pages, 35 outside forced
navigation (group two), 61 in the staff tools (group three) and 55 in the bundled modules, task 28's
(`docs/PHASE6-TASK27-20261118.md`). No balance changes; no stored row changes, so no upgrade step; the version stays
`1.0.0-rc.4`.

| Area | 1.1.2 | Before (rc.4) | Now | Why | Source |
|---|---|---|---|---|---|
| Refusals on the game's own player pages: the bank, the inn (its rooms, the bartender, the flight from the Dragon), the clan halls, the talk on every page, the Green Dragon and the Dragon Points, the weapon and armor shops, the forest's events, the Dark Horse Tavern's entry and games (the game's own part; the module's are task 28's), the graveyard's torments, the Mausoleum (haunting, soul restoration), the gypsy, the healer and the mercenary camp, the stables, the new day with its race and specialty choices, the preferences and their email section, player fights, Ramius's resurrection, the Hall of Fame, the warrior list and the bios | No such refusals: 1.1.2 accepted these requests (a form sent twice, an old link, a missing choice, a value out of range) or ignored them | 124 answered a bare status and a line of text, with no frame and no link; the next page replayed the player's last page, which sometimes had no way on (R10, R11, R12) | 117 of them: the same status and message in the game's frame, with exactly one way out: a stored fight on its own route (the forest, the Dragon, the graveyard, player fights), else the page the request came from when a GET of it only shows it (the bank, a shop, the inn, the bartender, the clan list, the Mausoleum, the new day, the preferences, the page whose talk was refused), else the village, or the Shades for the dead. That way out is the return page, so the next sign-in comes back to it; the refusal writes only the navigation. Eight stay plain, each for a reason: two include-only 404s, the graveyard's and training's refusals before `common.php`, the load-time fallbacks of training and player fights when the page never reached forced navigation (player fights' replaces its two plain load-time refusals, framed once forced navigation has loaded), and the framed helpers' own two plain fallbacks | A refusal is never a dead end (Jim's decision of 2026-11-18) | `resurrection_refuse_page()` through each page's helper (`lib/bank_authority.php`, `lib/inn_economy.php`, `lib/clan_authority.php`, `lib/commentary.php`, `lib/dragon_combat.php`, `lib/newday_daily.php`, `lib/equipment_authority.php`, `lib/event_security.php`, `lib/darkhorse_entry.php`, `lib/graveyard_combat.php`, `lib/haunt_authority.php`, `lib/service_authority.php`, `lib/stables_authority.php`, `lib/prefs_email.php`, `lib/pvp_combat.php`, `lib/ramius_resurrection.php`), `hof.php`, `list.php`, `bios.php`, `prefs.php`, `pvp.php`, `newday.php`, `inn.php`, `forest.php` |
| The new day's refusals (`newday.php`: an expired form, an old race or specialty link, a Dragon Point allocation, the race and specialty choices, Ramius's resurrection) | 1.1.2 took its race and specialty choices as links (`newday.php?setrace=..`, `?setspecialty=..`) and refused nothing | Plain text: task 22 left `newday.php` out of the framed refusals (`resurrection_refusal_framed()`) because the next request replays its questions with this session's tokens; but a plain page has no link to make that request | In the game's frame with the way back to the new day (`newday.php`, or `newday.php?resurrection=true` for Ramius's), whose GET shows the question again; an expired form's 403 is `resurrection_refuse_action()`'s, "That action has expired. Nothing was changed.", saving nothing | No dead end on the new day either | `lib/web_security.php`, `lib/newday_daily.php`, `lib/dragon_points.php`, `lib/race_onboarding.php`, `lib/specialty_onboarding.php`, `newday.php` |
| What a refusal tells the player | No such refusals | 34 messages told the player to request a fresh form, reload, ask an administrator or request operator repair, or said that stored state was preserved (for example "Training unavailable. Stored state was preserved. Reload for a fresh form, or request operator repair if state remains invalid.") | Each says what did not happen and that nothing was changed ("Training unavailable. Nothing was changed."); the status codes are unchanged. The guidance for the host stays in the host guide: section 12 now says what a 5xx's log line and a 409 that comes back on every try mean, and where the user editor's "Repair stored state" is. The full list is in the evidence doc | A player cannot repair stored state or ask for a form, and the page already offers the way on; the host is the one who can act | the files above, `lib/forest_combat.php`, `lib/specialty_combat.php`, `lib/training_combat.php`, `train.php`, `lib/motd.php`, `mail.php`; `docs/HOST-GUIDE.md` |
| A round refused after it began (the database refusing its write: a 500, rolled back) | No such refusals | Since tasks 24 and 26 the refusal was framed, but above its message stood the battle screen of the round that was rolled back, as if it had happened | Only the message and its way out: the framed refusals drop the battle screen too | A refusal shows nothing of what it undid | `lib/web_security.php` |
| `forest.php` with no `op` while a forest fight is stored | The forest menu (`forest.php` tested `$op==""`, which a missing `op` never matched: `httpget()` gives `false`), whose search links lead into a new search | The forest menu, as in 1.1.2; its search links show the stored fight since task 24 (Jim's decision of 2026-11-17 kept this for `1.0.0`) | The stored fight, as `forest.php?op=fight`'s GET shows it: the enemies, Fight and Run, the abilities, autofight; nothing is spent. With no fight stored, or one the forest's check refuses (another route's fight, a dead player), the forest menu as before | The page a player reaches from the village while a fight waits is that fight (Jim's decision of 2026-11-18) | `forest.php` |

### Phase 6 task 28: no dead ends, part 2 (the bundled modules' refusals, the Dark Horse clicks, two findings of task 27)

Task 27 is accepted at `c45337e` (Modern core 44400078528, all 14 jobs; Baseline integrity 44400078510). This is the
second part of Jim's decision of 2026-11-18 (`ROADMAP.md`). No balance changes; no stored row changes, so no upgrade
step; the version stays `1.0.0-rc.4`. The full tables are in `docs/PHASE6-TASK28-20261119.md`.

| Area | 1.1.2 | Before (rc.4, `c45337e`) | Now | Why | Source |
|---|---|---|---|---|---|
| Refusals in the bundled modules: the Dark Horse Tavern and its dice, stones and five-six games, Cedrik's potions, Crazy Audrey, Dag's bounty office and its staff lists, the drinks and the drink editor, the lovers, the outhouse, Seth's song | No such refusals: 1.1.2 accepted these requests (a form sent twice, an old link, a value typed out of range, a state that changed meanwhile) | 55 bare refusals in 13 files (task 27's sweep): a status and a line of text, no frame and no link; the Dark Horse Tavern's search, a bet over the gold, an old drink link and the rest ended there | In the game's frame (`resurrection_refuse_page()`, through each module's helper) with one way out: the game's own page while the tavern is open (its GET only shows the game's form), else the tavern's Main Room; Cedrik's potions; the bard; the bartender (or a race's bar, the `drinks-text` hook's return link); Dag's table; the inn for the lovers (their page's GET checks the same state and would refuse again); the village for Crazy Audrey; the forest for the outhouse; the Shades for the dead; the staff lists for the staff tools. The status codes are unchanged. Crazy Audrey's 409, already printed in her page, now has the one way out too | No dead ends (Jim's decision of 2026-11-18): a player is never left on a page with nothing to press | the 13 files in `modules/`, `lib/darkhorse_game.php` (`resurrection_darkhorse_game_refuse()`) |
| What a module's refusal tells the player | No such refusals | "Lovers interaction was not completed. Request a fresh form.", "Invalid Stones state. Return to the tavern before starting a new game.", "Bounty cannot be placed.", "This visit is unavailable. Return to the Village and try again.", and 51 messages that did not say whether anything changed | Each says what did not happen and that nothing was changed ("The bounty was not placed. Nothing was changed.") | The wording rule of task 27: never reload, a fresh form, a repair or an operator; the host's guidance is in the host guide | as above |
| A game of stones: the presses | Like Pair or Unlike Pair; the Bet, which drew the first pair; a Continue for each further pair and one more that settled; then Play again | The choice; the Bet, which drew nothing; a Draw for every pair, the first included; the Settle, whose page showed the next game's choice: one press more than 1.1.2 for the same game | The Bet draws the first pair, as 1.1.2's did; the rest as before. A game of `d` pairs takes `d + 2` presses, as 1.1.2's did before its Play again | Jim's decision: no more presses a round than 1.1.2. The per-action token, CSRF and the server's draws are unchanged | `modules/game_stones.php` |
| Dice and five-six: the presses | Dice: Bet (the first roll), Pass for each roll passed, Keep (the result), then Play again; five-six: Roll the Dice (the result), then Play again | Dice: Bet, Pass, Keep, the Keep's page showing the result and the next Bet; five-six: Roll, its page showing the result and the next Roll | Unchanged: already no more presses a round than 1.1.2, one fewer between rounds | | `modules/game_dice.php`, `modules/game_fivesix.php` |
| The Dark Horse Tavern's door | Riding in on a mount and leaving the tavern: one link each | A link to a page with one confirming button, each way (two presses) | Unchanged, recorded for Jim | Entering and leaving change the player (the forest's special event, the wager): Resurrection changes state only by a POST with CSRF and an action token, never by a GET link, and the navigation panel holds only links | `lib/darkhorse_entry.php` |
| A player's name in the character panel, the Hall of Fame and the talk on every page | Printed as HTML (`charstats()`'s `appoencode(..., true)`, the Hall of Fame's and the commentary's raw output) | The same: the test fixture's name, `` `2O'Reilly \ 雪 %_! <img src=x> ``, written straight into the database, showed a broken image there (task 27's screenshots) | As text with its color codes rendered (`resurrection_appoencode_closed()`), as the header, the battle cards, the lists and the bios already showed it | No player-written path can put markup in a name (sign-up takes a letter, then letters and digits; a clan's names are letters; the title and custom title are staff fields, and the titles editor's text reaches names through a Dragon kill), so this is a display fix, not a security one; it closes the staff-written way | `lib/pageparts.php`, `hof.php`, `lib/commentary.php` |
| The new day with every race (or every specialty) module off | "No Races Installed": the player made Human, "So we'll call you a 'human' and get on with it.", a line asking the admin to install races, and Continue (the GET itself set the race); the same for specialties, "a student of the mystical powers" (`MP`) | "No active bundled races are available. Please ask an administrator to activate a race." and nothing to press: the day never came | 1.1.2's page and its fallback, Human or `MP`, set by one Continue (a POST with its action token; the GET changes nothing), then on with the day; no line about an administrator. The host guide (section 13) says what a host sees and how to give the choice back | No dead ends; 1.1.2 let the day go on, so this does the same | `lib/race_onboarding.php`, `lib/specialty_onboarding.php` |

### Phase 6 task 29: the `1.0.0-rc.5` version commit

Tasks 26, 27 and 28 are accepted: task 26 at `8ab8888` (Modern core 44337851502), task 27 at `c45337e` (Modern core
44400078528) and task 28 at `4aaa47a` (Modern core 44453802484, all 14 jobs; Baseline integrity 44453802448). On Jim's
go of 2026-11-18 (rc.5 cut and server-tested, the same way as rc.4, before `1.0.0`), the version commit sets the
version to `1.0.0-rc.5` (`src/Version.php`, `project.json` with `phase` `release-candidate`, `docs/VERSIONING.md`), so
the footer and the home page show "Version: Resurrection 1.0.0-rc.5, based on LoGD 1.1.2 Dragonprime Edition", and the
links the game prints to the host guide point at the `v1.0.0-rc.5` tag. The rc.5 release notes are dated and no longer
a draft, and rc.5's tag message is in `docs/RC-CUT-CHECKLIST.md`, section 3. No behavior change; no stored row changes,
so no upgrade step (`docs/PHASE6-TASK29-RC5-VERSION-20261119.md`).

What stands between `main` and the `v1.0.0-rc.5` tag now: this commit's CI acceptance; then Jim runs the release cut
workflow, which makes the tag, the package and the pre-release (`docs/RC-CUT-CHECKLIST.md`, sections 2 to 5).

### Phase 6 task 32: four small fixes before `1.0.0` (F1 to F4, found in task 31)

Task 31 is accepted at `a2b3208` (Modern core 44805790920, all 14 jobs; Baseline integrity 44805790924). Task 31 found
four defects while polishing the documents (`docs/PHASE6-TASK31-20261120.md`, "Found, not changed"). Jim decided on
2026-11-20 to fix F1, F3 and F4 before `1.0.0`, and to record F2 here without changing gameplay. No balance changes;
no stored row changes, so no upgrade step; the version stays `1.0.0-rc.5`. The tables and tests are in
`docs/PHASE6-TASK32-20261121.md`.

| Area | 1.1.2 | Before (rc.5, `a2b3208`) | Now | Why | Source |
|---|---|---|---|---|---|
| A failed flee in a forest fight (F1) | "You failed to flee your opponent!", centered, bold and red (`` "`c`b`\$You failed to flee your opponent!`0`b`c" ``, in double quotes, `forest.php` line 35 at the tag) | "`` `\$You failed to flee your opponent! ``", in the page's text color: the message was written in single quotes, so the backslash 1.1.2's double quotes needed stayed, and `` `\ `` was a color code the page does not know, printed as text. Since Phase 3 (`bc94205`) | As 1.1.2 showed it: centered, bold and red, with no stray code. A sweep of the game code found no other single-quoted string of its kind | A display defect of Resurrection's own making | `lib/forest_combat.php`; `test_a_failed_flee_shows_its_message_in_red_with_no_stray_code_http` |
| The battle screen's Special Abilities note (F3) | No note: the navs' heading said "(%s points)", "(1 points)" for one | "N uses left" (Phase 5 task 10, key "%s uses left"), so "1 uses left" for one | "1 use left" for one (new key "1 use left", `battle`), "N uses left" for any other number | Plain English; each wording its own string to translate | `lib/specialty_combat.php`; `test_the_special_abilities_note_says_1_use_left_and_2_uses_left_http` |
| The web setup page's PHP check (F4) | No such page (1.1.2's `installer.php` checked no PHP version) | "(8.4 or 8.5 needed)", and OK for every PHP from 8.4 up, 8.6 too, though `composer.json` allows only 8.4 and 8.5 | PHP 8.4 and 8.5: OK, shown as before. Older: fails, as before. Newer: a warning, "untested; Resurrection supports PHP 8.4 and 8.5", and setup may continue | The check said one thing and did another; a host on an untested PHP now hears so without being stopped | `lib/setup/page.php` (`resurrection_setup_php_check()`); `SetupPreflightTest` |
| What a special ability needs (F2, recorded, not changed) | Uses only. Each specialty's `fightnav-specialties` hook offered a level while the day's uses were more than the level less one (levels 1, 2, 3 and 5), and its `apply-specialties` hook ran it while `uses >= l`; skill counted only toward the day's uses (`floor(skill / 3)` plus `specialtybonus` for the chosen specialty) (`modules/specialtydarkarts.php`, `specialtymysticpower.php` and `specialtythiefskills.php` at the tag). A new character, skill 0, could spend its one daily bonus use on its first ability | The same as now | Uses and skill: an ability of level `l` is offered, and runs, only while the skill is at least `l` and the uses at least `l`, in the forest and the Green Dragon's fight. A new character with skill 0 cannot spend its bonus use until it has gained a skill point (training's level-up, the Fairy or the Foil Wench give one); with a `specialtybonus` above 1, skill below a level holds that level back however many uses there are | Made in Phase 3 (`f882c35`, 2026-09-14) with the server-side ability forms: the round "rechecks ... strict stored skill/uses" (`SPECIALTY-AUTHORITY.md`, "Forest specialty transaction implementation"), and the tests reject "insufficient skill" (`SPECIALTY-COMBAT-ACCOUNTING.md`). No record weighed it against 1.1.2's rule or said why, and the same document had warned that a stored-skill check needs tests for the zero-skill daily-bonus case. Found in task 31 and kept for `1.0.0` (Jim's decision of 2026-11-20), so gameplay does not move at the last step | `lib/specialty_combat.php` lines 72 and 99 (71 and 98 at `a2b3208`), `lib/dragon_combat.php` line 178 |

Later change to the row "The web setup page's PHP check (F4)": PHP 8.4, 8.5 and 8.6 are OK, and setup warns "untested"
only from PHP 8.7 (maintenance task 56). The page also shows the database server and its version (task 58).

### Phase 6 task 33: the `1.0.0` version commit

Task 32 is accepted at `3500e44` (Modern core 44851280261, all 14 jobs; Baseline integrity 44851280175). On Jim's
decisions of 2026-11-20 (`1.0.0` a full GitHub release marked Latest, everything polished first, the polish's four
findings handled first), the version commit sets the version to `1.0.0` (`src/Version.php`, `project.json` with
`phase` `released`, `docs/VERSIONING.md`), so the footer and the home page show "Version: Resurrection 1.0.0, based on
LoGD 1.1.2 Dragonprime Edition", and the links the game prints to the host guide point at the `v1.0.0` tag. The `1.0.0`
release notes are finished and dated, and 1.0.0's tag message is in `docs/RC-CUT-CHECKLIST.md`, section 3. The release
cut workflow now publishes a release (`MAJOR.MINOR.PATCH`) as a full GitHub release marked Latest; a test build stays a
pre-release. No game behavior changes; no stored row changes, so no upgrade step
(`docs/PHASE6-TASK33-1.0.0-VERSION-20261121.md`).

What stands between `main` and the `v1.0.0` tag now: this commit's CI acceptance; then Jim runs the release cut
workflow, which makes the tag, the package and the release (`docs/RC-CUT-CHECKLIST.md`, sections 2 to 5).

### Phase 6 task 34: after the `v1.0.0` tag

Task 33 is accepted at `5e97a55` (Modern core 44896133422, all 14 jobs; Baseline integrity 44896133380), and Jim cut
`1.0.0` on 2026-11-21 (release cut run 44904200787): the tag `v1.0.0` on `5e97a55` and the full GitHub release marked
Latest. The first commit after the tag sets the version to `1.0.1-dev` (`docs/VERSIONING.md`), so the footer and the
home page show "Version: Resurrection 1.0.1-dev, based on LoGD 1.1.2 Dragonprime Edition". The project now takes bug
fixes only. No game behavior changes; no stored row changes, so no upgrade step (`docs/PHASE6-TASK34-20261121.md`).

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| Where a `-dev` build links the host guide | 1.1.2 had no such links | Every page that links a document links it at `main` while the version ends in `-dev` (`Version::docRef()`), and at the version's own tag, as before, for a release or a test build | `-dev` versions are never tagged, so a link at `v1.0.1-dev` would never resolve | `PHASE6-TASK34-20261121.md` |

## Maintenance after 1.0.0

### Maintenance task 2: no session file for a visitor who keeps no cookies

Maintenance task 1 is accepted at `4774210` (Modern core 46452958207, all 14 jobs; Baseline integrity 46452957956). On
Jim's decisions of 2026-11-30 (`docs/MAINT2-20261130.md`), the game stops making a session file for every request from
a client that keeps no cookies, and the forms of a visitor who is not signed in are protected by a signed token cookie
instead of a session's token. Upgrade step `0004-anonymous-form-secret` adds the install's secret. The fix goes out in a
1.0.1 test build, `1.0.1-rc.1`, before `1.0.1`; the version stays `1.0.1-dev` in this task.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| Sessions for visitors who are not signed in | `common.php` started a session on every request (`session_start()`, line 92), so each request from a client that keeps no cookies (a crawler, a monitor) left a session file, and so did each `cron.php` run. Resurrection `1.0.0` did the same, with strict mode and cookies only | A request without the session cookie runs on a session kept in memory: no session cookie and no file. The real session starts, with a new ID, only when the request makes state a later request needs: a sign-in (rotated as before), an account page's grant, a failed sign-in's message or a ban's message. A request with the session cookie resumes its session as before. `cron.php` starts no session, as `webcron.php` already did. A cookieless visitor sent from a game page to the sign-in page sees "Your session has timed out, you must log in again." as before, but not the second line, "You are not logged in, this may be because your session timed out.", which only a session could carry | A production server grew past 1.5 million session files (maintenance task 1); Jim's decision of 2026-11-30 | `lib/web_security.php` (`resurrection_start_session()`, `resurrection_session_keep()`), `common.php`, `cron.php`, `login.php`, `lib/checkban.php`; `MAINT2-20261130.md` |
| The form token of a visitor who is not signed in | No form tokens (1.1.2's forms had none) | Resurrection `1.0.0`: the session's CSRF token, so every page with a form made a session. Now a signed token: the `rzform` cookie holds a random nonce (HttpOnly, SameSite=Lax, on `/`, Secure over HTTPS, two hours, kept while valid so two open forms both submit), and the form's field holds the nonce, an expiry and an HMAC-SHA256 under the install's secret over the form's purpose, the nonce and the expiry. A token works only for its own form: sign-in, sign-out, sign-up, the petition, and the account pages' forgot, reset, resend and confirm. A signed-in player's forms keep the session's token, and a visitor's token never passes for a signed-in player. A refused form answers as before, "Invalid form submission." (403) | Every form keeps its protection against cross-site requests without a session for each visitor (Jim's decision of 2026-11-30) | `src/Security/AnonymousForm.php`, `lib/web_security.php`, `home.php`, `login.php`, `create.php`, `lib/petition/petition_default.php`, `account.php`; `MAINT2-20261130.md` |
| The install's form secret | None | The setting `anon_form_secret`: 32 random bytes as 64 hex characters, made by the fresh install and, for an install from before, by upgrade step `0004-anonymous-form-secret`. It is not in Game Settings, and the game never shows, logs or keeps it in a page | One secret per install, so another install's token never works here | `lib/installer/fresh_install.php`, `upgrades/0004-anonymous-form-secret.php`; `MAINT2-20261130.md` |

### Maintenance task 4: `main` to `1.1.0-dev`, and the game's own limits on sign-ups, comments and player mail

Maintenance task 2 is accepted at `5632ba0` (Modern core 46497760172, all 14 jobs; Baseline integrity 46497760379). On
Jim's decisions of 2026-11-30 (`docs/MAINT4-20261130.md`), the project reopens for `1.1.0`, and there is no `1.0.1`:
the `1.0.1-rc.1` test build named for maintenance task 2 will not be made, and its fixes ship in `1.1.0`. The version is
`1.1.0-dev` (`docs/VERSIONING.md`), so the footer and the home page show "Version: Resurrection 1.1.0-dev, based on
LoGD 1.1.2 Dragonprime Edition". By decision J3 the game itself limits sign-ups in every mode and comments and player
mail over time. Five bounded Game Settings values hold the limits; upgrade step `0005-abuse-limits` adds them, with an
index on the mail table, to an install from before.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| Sign-ups from one network address | No limit: `create.php` checked the bans, `allowcreation`, `blockdupeemail` and the `check-create` hook. Resurrection `1.0.0`: at most 5 an hour from one address, but only while `requirevalidemail` was on (Phase 6 task 13c), refused with "Too many accounts were made from here. Try again later." | At most `signup_hourly` (5 by default) accounts an hour from one address, in every mode, counted as before in `account_mail_log` by the connecting address (`REMOTE_ADDR`: the IPv4 address, or the IPv6 /64). Over it: 429 with `Retry-After` and "Your account was not created: too many accounts were made from your address in the last hour. Try again in N minutes. Nothing was changed." on `create.php`'s plain page with its sign-in link; no account is made. The bans, `allowcreation`, `blockdupeemail` and the hook are unchanged | Spam is the likeliest real problem for a public server, and the gap list (maintenance task 3, C1 and D4) found the limit held only while sign-ups had to confirm their address; Jim's decision J3 | `create.php`, `lib/abuse_limits.php`, `lib/account_mail.php`; `MAINT4-20261130.md` |
| Comments over time | No limit over time. 1.1.2's controls: the posting share (`postinglimit`: one player at most half of the comments on show), an identical comment twice in a row dropped, 200 characters, `maxcolors`, the word filter; a module's mute, which moderators skip | At most `comment_post_limit` (6) comments per account in `comment_post_window` (60) seconds, in every section together, counted from the `commentary` table; checked before the module hook and the double-post check, so nothing runs for a refused comment. Over it: 429 with `Retry-After` and "Your comment was not posted: you can post 6 comments in 60 seconds. Try again in N seconds. Nothing was changed.", in the game's frame with the way back to the page (on the MoTD, in the popup's frame), with the comment shown read-only. Moderators (`SU_EDIT_COMMENTS`) are not limited, as 1.1.2 let them past a mute; a game master's `/game` post is the game's own comment (author 0), neither counted nor limited. 1.1.2's controls are unchanged | A flood of comments had no limit over time (C2); Jim's decision J3. Moderators may need several quick notices to calm a flood, and can delete and ban anyway | `lib/commentary.php`, `lib/abuse_limits.php`, `lib/web_security.php`; `MAINT4-20261130.md` |
| Player mail over time | No limit over time: an inbox held at most `inboxlimit` (50) messages and a message at most `mailsizelimit` (1,024) bytes | At most `mail_send_limit` (10) messages per sender in `mail_send_window` (600) seconds, counted from the `mail` table by its sender (`originator`) without the game's own mail (`msgfrom` `0`), inside the send's transaction after the sender's account row is locked, before the inbox check. Over it: 429 with `Retry-After` and "Your message was not sent: you can send 10 messages in 10 minutes. Try again in N minutes. Nothing was changed.", in the mail popup's frame with "Return to the Inbox" and the subject and message shown read-only; nothing is sent. The game's own mail never goes through the mail form and the abuse report is a petition, so neither is limited. The inbox and size limits are unchanged | A flood of player mail had no limit over time (C3); Jim's decision J3 | `lib/player_mail.php`, `mail.php`, `lib/abuse_limits.php`, `lib/web_security.php`; `MAINT4-20261130.md` |
| The limits' settings | None | Five Game Settings values, each read inside its range: **Accounts that can be made from one address in one hour** (`signup_hourly`, Account Creation; 1 to 100), **Comments one player can post in the time below** (`comment_post_limit`; 1 to 100) and **Seconds the comment limit counts back** (`comment_post_window`; 10 to 3,600), both under Commentary/Chat, and **Messages one player can send in the time below** (`mail_send_limit`; 1 to 100) and **Seconds the mail limit counts back** (`mail_send_window`; 60 to 86,400), both under Mail Settings. The fresh install writes the defaults, and upgrade step `0005-abuse-limits` adds a missing row, keeping an existing one, and the mail table's index `originator` (`originator`, `sent`) | An administrator can tune each limit, but never to a value that stops everyone or limits nothing | `lib/settings.php`, `lib/configuration_descriptors.php`, `lib/typed_editor.php`, `lib/installer/installer_default_settings.php`, `lib/installer/fresh_install.php`, `upgrades/0005-abuse-limits.php`; `MAINT4-20261130.md` |

Later change to the rows "Comments over time" and "Player mail over time": since maintenance task 99 their refusals are
in the game's frame, not in a pop-up's. The MoTD's is on the MoTD page, and the mail limit's is on a page of the game
with "Return to the Inbox" and the way back.

### Maintenance task 5: data and text fixes (deleting a character, scheduled cleanups, the Lodge, ban reasons, the login banner)

Maintenance task 4 is accepted at `4cce385` (Modern core 46535991876, all 14 jobs; Baseline integrity 46535991949). On
Jim's decisions J4 to J7 of 2026-11-30 (`docs/MAINT5-20261201.md`), deleting a character removes or anonymizes the rows
1.1.2 left behind, daily maintenance runs three cleanups that ran only when someone opened a page, the Hunter's Lodge no
longer asks for money, a ban's reason is shown as text, and a new install's login banner is a plain welcome. Upgrade
step `0006-plain-login-banner` gives an install from before the new banner only where it still has 1.1.2's. Deleting by
the player, by an administrator in the user editor and by character expiration all take the same path
(`resurrection_char_delete()`), in one transaction, as since Phase 3.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| Deleting a character: what was only about the player | `char_cleanup()` deleted the account's saved page, its comments, its mail sent and received, its news lines and its module preferences (`lib/charcleanup.php` at the tag); Resurrection added its account mail links (`account_tokens`). The rest stayed, keyed to the deleted account: its debug log lines, its poll votes, its petitions with their staff discussion, and Resurrection's account mail log rows | Deleted in the deletion's transaction as well: the player's own debug log lines (those that name no other account), its poll votes, its own petitions, each with its staff discussion (`pet-<id>` comments), and its account mail log rows older than a day. The account mail log's rows from the last day lose the account's ID and still count for the limits that count by address, by mail address or for the whole game (among them the sign-up limit); daily maintenance deletes them at 30 days, as every row | What exists only about the player goes with the player (the gap list's C5; Jim's decision J6). The last day's rows stay, unlinked, so that deleting a character does not hand its address a fresh sign-up allowance | `lib/charcleanup.php`; `MAINT5-20261201.md` |
| Deleting a character: what other players and staff rely on | Kept unchanged, still naming the deleted account: a debug log line about another account (a transfer to it, an administrator's edit of it), a petition the player closed, a deleted comment kept for the moderation history (with the author's name and login), a clan's message of the day or description, a MoTD item, game notices the player's actions sent to others, the game log lines the player's requests wrote, and the creatures, taunts, translations and modules a staff member wrote or installed (recorded by login or name) | Kept, with the deleted account's ID set to 0: debug log lines naming another account, a petition's closer, a moderation entry's moderator, a clan's message and description authors, a MoTD item's author (it then shows 1.1.2's "Green Dragon Staff"), a game notice's originator and the game log. A deleted comment's snapshot keeps the comment, restorable, with the author's name and login replaced by "Deleted character". A creature's, taunt's, translation's or module's author is replaced by "Deleted character" only when the deleted account held the flag that edits it: the shipped creatures and taunts carry their 1.1.2 authors' names in the same columns, and a player who signs up with one of those names must not erase them | The history others rely on stays, without the player in it (J6) | `lib/charcleanup.php`, `src/Security/CommentSnapshot.php`; `MAINT5-20261201.md` |
| Deleting a character: bans and the deletion's own record | Kept | Unchanged: bans are kept whole, so a ban outlives the account it was made for. The game log's line from character expiration that names the logins it deleted is kept and goes after a month, as every game log line does | A ban outliving the account is the point; the expiry record is the staff's (J6) | `MAINT5-20261201.md` |
| Old referers, old news and closed petitions | Deleted only when someone opened a page: `referers.php` deleted referers not seen for `expirecontent` days; one new referer in a hundred deleted up to 300 not seen for a month (`common.php`, line 293 at the tag); `news.php` deleted news older than `expirecontent` days; the staff petition list deleted petitions closed for 7 days. With nobody opening them, the rows stayed | Daily maintenance deletes them as well: referers not seen for a month, or for `expirecontent` days when that is shorter; news older than `expirecontent` days (none while it is 0); petitions closed for 7 days, with their staff discussion. Each writes a game log line (category `maintenance`) when it deleted something. The pages keep their own cleanups. Open petitions and permanent bans are kept, as in 1.1.2 | Retention that depended on a page view (the gap list's C6) | `lib/retention.php`, `lib/newday/newday_runonce.php`; `MAINT5-20261201.md` |
| The petition list's text | "(Closed petitions will automatically delete themselves when they have been closed for 7 days)" and "Closed petitions are for you have dealt with an issue, these will auto delete when they have been closed for 7 days.", though only the list itself deleted them | "(Daily maintenance deletes closed petitions once they have been closed for 7 days)" and "Closed petitions are for you have dealt with an issue, these are deleted by daily maintenance once they have been closed for 7 days." | The text now says what happens (the gap list's D9) | `viewpetition.php`; `MAINT5-20261201.md` |
| The Hunter's Lodge's points page | "For each $1 donated, the account which makes the donation will receive 100 contributor points in the game.", "Donating even one dollar will gain you a membership card to the Hunter's Lodge, an area reserved exclusively for contributors.", "Donations are accepted in whole dollar increments only.", the player's question "But I don't have access to a PayPal account, or I otherwise can't donate to your very wonderful project!", "Well, there is another way that you can obtain points: ..." and "So, don't despair if you cannot send cash, there will always be non-cash ways of gaining contributor points." | "Contributor points are granted by this server's staff." (the `donator_point_messages` hook's default, as before), "Even one contributor point will gain you a membership card to the Hunter's Lodge, an area reserved exclusively for contributors." and "There is another way that you can obtain points: ..."; the referral and "other ways" lines are otherwise unchanged. Entry to the Lodge, its spending of points and its hooks are unchanged | The game takes no payment (1.1.2's payment handling is disabled), so the page asked for money nobody could send (Jim's decision J4) | `lodge.php`; `MAINT5-20261201.md` |
| A ban's reason on the sign-in page | `checkban()` put the reason a staff member typed into the banned visitor's message, which the sign-in page shows as HTML, so markup in it rendered | Escaped first: markup shows as typed, and color codes still work. The staff ban list already showed it as text. The ID ban that clearing the `lgi` cookie evades stays as recorded | A staff-written reason was shown as raw HTML (Jim's decision J5) | `lib/checkban.php`; `MAINT5-20261201.md` |
| The default login banner | "\*BETA\* This is a BETA of this website, things are likely to change now and again, as it is under active development \*BETA\*", stored by the install and used by the home page when no value was stored | "Welcome to the realm. Sign in to continue your adventure, or create a character to begin one.", stored by the fresh install and used by the home page's fallback. Upgrade step `0006-plain-login-banner` stores it where the banner is still exactly 1.1.2's default, byte for byte, or missing; any other banner, an administrator's own, is kept, even one that differs from the default only by case or a space | Every new install told every visitor that the site was a "BETA" (Jim's decision J7) | `lib/installer/installer_default_settings.php`, `home.php`, `upgrades/0006-plain-login-banner.php`; `MAINT5-20261201.md` |

### Maintenance task 6: SMTP mail, the petition FAQ and the staff's points page

Maintenance task 5 is accepted at `b32c7e0` (Modern core 46559909918, all 14 jobs; Baseline integrity 46559909802), and
Jim accepted its two departures on 2026-12-01 (`docs/MAINT5-20261201.md`, "Acceptance"). On Jim's brief of 2026-12-01
(`docs/MAINT6-20261201.md`), a host can send the game's mail through an SMTP server instead of PHP's `mail()`, with a
small client written in the project and no third-party library (his decision of 2026-12-01). `mail()` stays the
default, and without SMTP configured every message goes out exactly as before. The settings live in the configuration
file, so no database row changes and no upgrade step is needed. The petition FAQ's answers about money and the staff's
"Donator's Page" are renamed in the same way as the Hunter's Lodge in maintenance task 5.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| How the game's mail leaves the server | PHP's `mail()`, called in several places, among them `lib/systemmail.php`, the petition, character expiration, sign-up validation and the forgotten password. Resurrection `1.0.0`: one send function, `resurrection_send_email()`, the one `mail()` call, with fixed headers and checked addresses | The configuration file chooses the transport: `MAIL_TRANSPORT` `mail` (the default, also when it is left out: `mail()` exactly as before) or `smtp`, with `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURITY` (`starttls`, `tls`, or `none` for a relay on this machine only), `SMTP_USER`, `SMTP_PASS` and an optional `SMTP_CAFILE`. Every mail, account mail included, still goes through `resurrection_send_email()`, which hands it to SMTP when it is chosen: one connection per message to the one server; the certificate and its host name always verified, with no setting to turn that off; a login only over TLS; 10 seconds to the server's greeting and 30 for a send, and a web request's sends sharing 30 seconds; every reply read, and any error code fails the send. A message has CRLF line ends, dot-stuffing, a quoted-printable UTF-8 body with lines of at most 76 characters, a `Date`, a `Message-ID` and an RFC 2047 subject folded within the line limit; a CR or LF in an address or the subject is refused before anything connects. A failure keeps its best-effort meaning (the game goes on), and the PHP error log gets one line naming the stage (config, connect, TLS, auth or send) and the server's reply code, never the password, the message or a link. `common.php` hands the file's mail values to the transport and drops them, so the password is never a global, a page, a log line or a dump | On many hosts `mail()` lands in spam or never leaves the server, and sign-up confirmation and password recovery need mail that arrives (Jim's brief of 2026-12-01; the client is the project's own, his decision of 2026-12-01) | `src/Mail/MailTransport.php`, `src/Mail/SmtpSettings.php`, `src/Mail/SmtpClient.php`, `src/Mail/SmtpMessage.php`, `src/Mail/SmtpFailure.php`, `lib/systemmail.php`, `common.php`; `MAINT6-20261201.md` |
| Game Settings' mail transport line | None (Resurrection `1.0.0`'s Account mail section said "PHP mail() (the server's own mail program)") | The Account mail section's **Mail transport** line says which transport the configuration file names, read-only: PHP's `mail()`, or "SMTP to" the host, the port, the security and whether a login is used, never the login or the password; or why the file's SMTP lines cannot be used. The test mail's explanation says "the mail transport" for "the server's mail program" | The host sees which transport is in use, and changes it only in the configuration file | `lib/account_mail_admin.php`; `MAINT6-20261201.md` |
| The petition FAQ's answers about money | "3. How do I increase my level? Send us money." / "No, don't send money - you increase your experience by fighting creatures in the forest." / "Well, you can send us money if you want (see PayPal link)."; "5. I used up all my turns. How do I get more? Send money." / "No, put your wallet away."; "8. Something's gone wrong!!! How do I let you know? Send money." | "Ask nicely." / "No, asking won't do it - you increase your experience by fighting creatures in the forest." / "There is no shortcut: every level is earned in the forest."; "Wish really hard." / "No, that won't work either."; "Shout really loudly." The rest of the FAQ, its questions and its other jokes, is unchanged | The game takes no payment, and there is no PayPal link (Jim's brief of 2026-12-01, the same problem as the Lodge's text) | `lib/petition/petition_faq1.php`; `MAINT6-20261201.md` |
| The staff's points page | "Donator's Page" (its title), "Add Donation Points:" and the "Add Donation" button, the "Donations" nav heading, "manual donation entry" as the default reason, "%s donation points added to %s, reason: %s"; the Grotto's "Donator Page", the user editor's "Add donation points" and the petition viewer's "Edit User Donations" | "Contributor Points" (the title, the nav heading and the Grotto's link), "Add Contributor Points:" and the "Add Points" button, "manual entry", "%s contributor points added to %s, reason: %s", "Add contributor points" and "Edit contributor points"; the page's refusals for a malformed request say "contributor points" too. How points are added, removed and spent is unchanged: the same flag, form, checks, columns and hooks. The points mail to the player ("Donation Points Added") and the debug log's lines keep 1.1.2's words | The game takes no payment, and the Lodge calls them contributor points (maintenance task 5; Jim's brief of 2026-12-01) | `donators.php`, `superuser.php`, `lib/user/user_edit.php`, `viewpetition.php`; `MAINT6-20261201.md` |

### Maintenance task 7: the update check

Maintenance task 6 is accepted at `5c3ffc2` (Modern core 46633810392, attempt 2, all 14 jobs; Baseline integrity
46633810368; `docs/MAINT6-20261201.md`, "Acceptance"). On Jim's brief of 2026-12-01 (`docs/MAINT7-20261201.md`), the
game tells its administrators when a newer release is out. His decision of 2026-12-01: the check is on by default, a
host can turn it off in Game Settings, and it is a notice only: the game never downloads or installs anything.
Upgrading stays the host's manual path (the host guide, section 9).

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| Knowing a newer release is out | None: nothing in the game asked whether a newer version was out | Daily maintenance (`cron.php` and `webcron.php`), at most once a day and only while **Check for updates** is on, asks GitHub's API for the project's latest full release (`repos/jimlunsford/legend-of-the-green-dragon-resurrection/releases/latest`, which never returns a pre-release) with one HTTPS GET written with PHP's own streams (`src/Update/`): the certificate and the host name always verified, with no setting that turns that off; 10 seconds in all; at most 64 KB of answer; a User-Agent naming Resurrection and its version, and nothing else about the install. The answer is untrusted: strict JSON naming a `vMAJOR.MINOR.PATCH` tag and that release's own page on the project's GitHub releases, or the check fails, with its stage (configuration, connect, TLS, response or version), a fixed reason and one PHP error log line. No page ever connects. Versions compare by their numbers (`Version::compare()`): a `-dev` or `-rc.N` build is older than the release with the same three numbers. The configuration file may name another HTTPS endpoint in the same form and a CA file (`UPDATE_CHECK_URL`, `UPDATE_CHECK_CAFILE`), for a fork | Hosts need to learn that a new release exists, especially one with fixes (Jim's brief of 2026-12-01) | `lib/update_check.php`, `src/Update/`, `src/Version.php`, `lib/maintenance.php`, `common.php`; `MAINT7-20261201.md` |
| The notice | None | Staff with the Edit Game Configurations flag, and megausers, see "Resurrection X.Y.Z is available. This server runs A.B.C." at the top of the Grotto and of Game Settings, with a link to that release's notes and one to the host guide's upgrade section at that release's tag; players and other staff never see it. Game Settings' new Updates section shows the setting, what the check asks, the last check's time and outcome, and on a failure its stage and reason. With the check off, the Grotto and Game Settings say so, and the game makes no connection for it | The host learns of a newer release where they manage the game; every value from the answer is escaped | `superuser.php`, `configuration.php`, `lib/configuration_descriptors.php`, `assets/ui/resurrection.css`; `MAINT7-20261201.md` |
| The `update_check` setting | None | **Check for updates** (`update_check`, under Updates): on (`1`), written by the fresh install and by upgrade step `0007-update-check`, which keeps a value already stored. The last check's record (`update_check_last`) is written only by a check | Jim's decision of 2026-12-01 (on by default); an upgraded install holds the same data as a fresh one (the release upgrade check) | `lib/installer/installer_default_settings.php`, `upgrades/0007-update-check.php`; `MAINT7-20261201.md` |

### Maintenance task 9: the `1.1.0-rc.1` version commit

Maintenance task 7 is accepted at `73283a4` (Modern core 46684620469, all 14 jobs; Baseline integrity 46684620429). On
Jim's decision of 2026-12-01 (cut `1.1.0-rc.1` before the admin area overhaul, so that maintenance tasks 2 to 7 get a
test on a real server), the version commit sets the version to `1.1.0-rc.1` (`src/Version.php`, `project.json` with
`phase` `release-candidate`, `docs/VERSIONING.md`), so the footer and the home page show "Version: Resurrection
1.1.0-rc.1, based on LoGD 1.1.2 Dragonprime Edition", and the links the game prints to the host guide point at the
`v1.1.0-rc.1` tag. Its notes are `docs/RELEASE-NOTES-1.1.0-rc.1.md`, made from the `1.1.0` draft, and its tag message
is in `docs/RC-CUT-CHECKLIST.md`, section 3. The moderation page's Ban link, reported by the admin area survey as
carrying the comment into the ban reason escaped twice, does the same at `v1.0.0`, so it is not changed here; it is a
known issue for the petitions and moderation step of the admin area overhaul. No game behavior changes; no stored row
changes, so no upgrade step (`docs/MAINT9-20261201.md`).

### Maintenance task 10: the databases tested, and the upgrade from the latest full release

Maintenance task 9 is accepted at `380b0de` (Modern core 46755053728, all 14 jobs; Baseline integrity 46755053656), and
Jim cut `1.1.0-rc.1` on his go of 2026-12-01 (release cut run 46782206307): the tag `v1.1.0-rc.1` on `380b0de` and a
pre-release, not Latest; his server test of it passed on PHP 8.4 with MariaDB 10.11.14. On Jim's decisions of
2026-12-01 (`docs/MAINT10-20261202.md`), MariaDB 10.11 becomes a supported, tested database, and CI tests the upgrade
from the latest full release while the newest tag is a test build. No game behavior changes; no stored row changes, so
no upgrade step.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The databases a host can use | "A MySQL database" (1.1.2's `README.txt`), no version named | MariaDB 10.11 or 11.4, or MySQL 8.4, all three tested on every change (`1.0.0`: MariaDB 11.4 or MySQL 8.4) | Jim's decision of 2026-12-01: production runs MariaDB 10.11, and Debian 12 and Ubuntu 24.04 ship it, so a query that works only on 11.4 must not reach a host unseen | `MAINT10-20261202.md`, `SUPPORTED-PLATFORMS.md` |
| CI (not part of the game) | n/a | Modern core runs three legs, PHP 8.4 with MariaDB 11.4, PHP 8.5 with MySQL 8.4 and PHP 8.4 with MariaDB 10.11, each with the same seven jobs and the same suite: 21 jobs. The release upgrade check, while the newest release tag is a test build, also installs the latest full release and upgrades it to the commit, so after the `v1.1.0-rc.1` tag the upgrade from `1.0.0` is still tested on every change | After the tag the check upgraded only from `v1.1.0-rc.1`, and CI never ran MariaDB 10.11 | `.github/workflows/modern-core.yml`, `scripts/release-upgrade-check.py`, `MAINT10-20261202.md` |

Later change to the row above: Modern core runs PHP 8.5 with MySQL 8.4, PHP 8.4 with MariaDB 10.11 and PHP 8.6 with
MariaDB 11.4, 21 jobs (maintenance tasks 56 and 72). PHP 8.4 with MariaDB 11.4 is still supported but no longer a leg,
and PHP 8.4, 8.5 and 8.6 are all supported.

### Maintenance task 11: Game Settings regrouped, explained and guarded

Maintenance task 10 is accepted at `f79d853` (Modern core 46797129588, all 21 jobs, the first run with three legs;
Baseline integrity 46797129649; `docs/MAINT10-20261202.md`, "Acceptance"). On Jim's brief of 2026-12-02
(`docs/MAINT11-20261202.md`, which maps every setting from its old tab and label to its new group, label and help), Game
Settings is the admin area overhaul's first build task (the survey's direction B, his decision of 2026-12-01). Every
setting keeps its key, its stored value, its bounds and what it does, and the form posts the same keys to the same
save, except where a row below says otherwise. Upgrade step `0008-game-settings-cleanup` makes an upgraded database hold
what a fresh install now writes.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The page | 27 sections drawn as tabs by a script (or one long page, by the player's tab preference), each setting with a terse label and no help. Resurrection `1.0.0`: 28 tabs drawn by the server (High Load Optimization held only a note, so it had none), the same labels, no notes | Ten groups by what an operator wants to do: Server and mail; Sign-in and security; Sign-ups and accounts; Chat and player mail; Home page and names; Game day; Gameplay; Economy; Housekeeping (deletes data); Languages and translation (advanced). Every editable setting is in exactly one, with a plain label, a help line from the code that reads it (its unit, range and default, when a change takes effect, and what else it affects) and its key in small type. Each group is open on the page and folds away (`<details>`, which works with no script), the group list is at the top, and a Save button ends each group and the form. The page's script (`assets/ui/showform.js`, no inline script or style) adds a find box that filters by label, help and key ("No settings match."), a save bar with the number of unsaved changes, Save and Discard, and the browser's warning before leaving with unsaved changes; with no script every group and setting shows. On a phone the group list is two short columns, each control sits under its text and nothing is wider than the screen | The survey's direction B and its section 3: 28 tabs hid where a setting was, and labels such as "Clean user posts" or "Days to keep 1 level (0 dragon) accounts?" did not say what the setting does | `lib/game_settings.php`, `lib/configuration_descriptors.php`, `configuration.php`, `assets/ui/showform.js`, `assets/ui/resurrection.css`; `MAINT11-20261202.md` |
| Settings that moved | `spaceinname`, `allowoddadminrenames` and `selfdelete` under Account Creation; `LOGINTIMEOUT` under Content Expiration; `innfee` under Bank Settings. Resurrection `1.0.0`: the first three under Account Mail, below the section task 13a inserted | The first three under Sign-ups and accounts (the user editor's two under "Staff and the user editor"); `LOGINTIMEOUT` under Sign-in and security; `innfee` under Gameplay, "The inn", with the inn's other settings. By what the code does, also: `officermoderate` (Clans) to Chat and player mail, `maxlistsize` (Miscellaneous Settings) to Home page and names, `edittitles` (Game Setup) to Sign-ups and accounts, and the two account mail settings to Server and mail | The survey found the five misfiled (section 4); the others follow the page or the people their code affects | `MAINT11-20261202.md`, "The full mapping" |
| Notes | Shown where each stands | Every note the layout declares is shown: the Content Security Policy's, the account mail note, the language format (in plain words, with examples), the Multiple Enemies note (in plain words), the companions note ("Modules my alter this value on a per player basis!" becomes "Modules may alter this value on a per player basis.") and the translation note. High Load Optimization's only line, "This has been moved to the dbconnect.php", becomes a note under Server and mail: data caching is set in the configuration file, by `DB_USEDATACACHE` and `DB_DATACACHEPATH`. New notes say how the two comment limits work together and that Housekeeping's settings delete data | Resurrection `1.0.0`'s Game Settings showed no notes at all; the data caching note is still true, and the configuration file may be named by `LOGD_DBCONNECT`, so it no longer names `dbconnect.php` | `lib/configuration_descriptors.php` |
| `gravefightsperday`, `pvptimeout` | Read by the graveyard (`gravefightsperday`, the torments a dead player gets each new day; default 10) and by player fights (`pvptimeout`, the seconds after an attack begins during which nobody else can attack that player; default 600), never on the form | On the form, under Gameplay, as **Graveyard fights per day** (1 to 100) and **Seconds a player is safe after being attacked** (60 to 86,400), with help. Like the other bounded settings, a value outside the range is refused at save, and a stored value outside it is read as the nearest end | The code read both, and an operator could not see or change them | `lib/settings.php` (`resurrection_bounded_settings()`), `lib/configuration_descriptors.php` |
| `beta`, `betaperplayer`, `charset` on the form | "Enable beta features for all players?", "Enable beta features per player?" (Beta Setup) and "Which charset should be used for htmlentities?" (Translation Setup) | Not on the form. Their rows stay, because code still reads them (`common.php`, `village.php`, `moderate.php`, `lib/commentary.php`, `lib/output.php`, `lib/pageparts.php`); what the first two gate, `pavilion.php`, is not in the game. `charset` is stored as `UTF-8`, the only value the game works in, by the fresh install's defaults and by upgrade step `0008` (which adds the row where it is missing) | A choice that does nothing, or one that breaks every page, does not belong on the form | `lib/configuration_descriptors.php`, `lib/installer/installer_default_settings.php`, `upgrades/0008-game-settings-cleanup.php`, `tests/unit/GameSettingsDeadTest.php` |
| Eight rows nothing reads | Written by the installer: `show_notices`, `notify_on_warn`, `notify_on_error`, `notify_address`, `notify_every` (error notification), `newdaycron` (its daily run by cron), `dictionary` (a spell checker's word list) and `defaultsuperuser` (flags for new accounts). Resurrection `1.0.0`: still written, though nothing in the core or the bundled modules read them (Phase 6 task 18 took the first six off the form) | Not written by the fresh install, nor seeded by 1.1.2's upgrade statements, and deleted by upgrade step `0008` | A row that nothing reads only misleads whoever looks at the table; an upgraded database must hold the same as a fresh one (Jim's rule for retiring rows, 2026-12-01) | `lib/installer/installer_default_settings.php`, `lib/installer/installer_sqlstatements.php`, `lib/installer/fresh_install.php`, `upgrades/0008-game-settings-cleanup.php`, `tests/unit/UpgradeTest.php` |
| `serverlanguages` | Six languages: `en,English,fr,Français,dk,Danish,de,Deutsch,es,Español,it,Italian` | `en,English` on a fresh install. Upgrade step `0008` writes `en,English` only where the stored list is still exactly that old default and the default language is English (or not stored); any other list is kept | The game ships in English only; Preferences offered five languages with no translations | `lib/installer/fresh_install.php`, `upgrades/0008-game-settings-cleanup.php` |
| Ten settings that ask first | Saved at once with the rest | `csp_mode`, `villagename`, `daysperday`, `gameoffsetseconds`, `oldmail`, `expirecontent`, `expiretrashacct`, `expirenewacct`, `expireoldacct` and `permacollect` are marked "Asks first". A save that changes any of them saves nothing yet: the server answers with a page (never a browser dialog) that shows each change from old to new and says what it will do, with counts that are cheap and read only: the accounts the next account expiry would delete at the new setting and at the current one, the comments, news lines or mails older than a new limit, when the next new day comes, and the accounts, companions and mounts a village rename moves. Confirm saves the whole submission and logs each change as a save does; Cancel saves nothing and shows the form again with the values sent. Both are a POST with CSRF and a one-use action token bound to the stored settings and exactly those values: a changed or replayed confirmation is refused (409) and changes nothing | A slip in one of these deletes players' data or moves every player's day on a live game (the survey, section 4) | `lib/game_settings.php`, `configuration.php`, `tests/tooling/test_game_settings_http.py` |
| Renaming the village | Moved accounts and companions at the old name | Also moves mounts whose stored location is the old name. Modules are still told through the `changesetting` hook, as before; data a module keeps in other ways is listed in the evidence doc | A mount sold only in the village vanished from its stables after a rename | `lib/typed_editor.php`; `MAINT11-20261202.md` |
| The setup checklist | None | At the top of Game Settings, seven lines read only from what the game already stores (no connection, no secret shown), each "Passing" or "Needs attention" with its reason and a link: the game address is https; the sender address is the operator's own; daily maintenance ran within a day; the Content Security Policy is enforced; the source code address is set; account mail is off, or on with a confirmed test mail; the update check is on, with its last result. Maintenance task 7's Updates section sits beside it | Direction C's checklist on the Settings page (Jim's decision of 2026-12-01) | `lib/game_settings.php` |
| Links at the top | Account mail, Web maintenance and the module settings were links in the side navigation | Also at the top of the page, with each module that has settings | So none hides in a side list | `lib/game_settings.php` |
| `requirevalidemail` while account mail is off | (Resurrection) shown locked, with "Turn on account mail first" and the host guide's mail section | The same, with a link to the Account mail page | The operator can act on the reason | `lib/game_settings.php` |
| The Account mail page's names for the settings | None (the page is Resurrection's, Phase 6 task 13a). Resurrection `1.0.0`: "Server URL", "Sender (Admin Email)", and the hourly limit "(Standard settings, Account Mail)" | "Game address", "Sender address", and "(Game Settings, Server and mail)", in its status lines and its reasons | The same name on both pages | `lib/account_mail_admin.php`, `tests/tooling/test_account_mail_http.py` |
| `permacollect`, `tl_maxallowed` | Turned the collection of untranslated texts on, checked at sign-in and sign-out | Unchanged in what they store. Their help says they have no effect in this version: nothing has called the check since the sign-in and sign-out stopped calling it (`899cf0b`, 2026-09-13). Found, not changed | The help must say what the code does | `lib/game_settings.php`; `MAINT11-20261202.md` |

### Maintenance task 12: Game Settings saves only what the operator changed

Maintenance task 11 is accepted at `4ab2360` (Modern core 46927805344, all 21 jobs; Baseline integrity 46927805345;
`docs/MAINT11-20261202.md`, "Acceptance"). On Jim's brief of 2026-12-02 (`docs/MAINT12-20261202.md`), this task fixes
the Game Settings items of task 11's "found, not changed" list before the page moves into the staff shell. Nothing else
about any setting changes. Upgrade step `0009-instantexp-stored-as-shown` makes an upgraded database hold what a fresh
install now writes.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| What a save stores | Every posted value that differs from its stored row, or has none, is stored and logged: a text box whose line ends the browser turned into CR LF, a stored choice that is not an option (the browser sends the first option) and a setting with no row were all written by any save of the page. Resurrection `1.0.0` and maintenance task 11: every posted value stored, each one that differs logged; the save's one-use token was bound to every setting on the form as stored, so a save made after another staff member changed any of them was refused (409) and changed nothing | Only the settings the operator changed from what the form showed are validated, stored, logged (from the value stored now) and told to modules through `changesetting`. What the form showed is kept in the session, and the form's one-use token is bound to it. A value nobody touched is never written: not one another staff member changed since the page was drawn (that save now goes through and keeps the other change), not a text box sent back with CR LF, not a stored value the form could not take. A save with nothing changed stores and logs nothing and says "No setting was changed, so nothing was saved." The confirmation page lists and sends back only the changes; its note says "Confirm saves only the changes listed here and logs each one; every other setting stays as it is." | A save wrote values the operator never touched (task 11's section 20, items 15, 17 and 18) | `lib/game_settings.php`, `lib/typed_editor.php`, `tests/tooling/test_game_settings_http.py`, `tests/unit/GameSettingsDefaultsTest.php` |
| A setting with no stored row | Shown empty, or a choice as its first option; any save stored what the field sent | (Resurrection `1.0.0` and task 11) the declared default, the first choice or the smallest allowed number: `LOGINTIMEOUT` showed 300 where the game reads 900. Now the default the game's own code reads it with (`resurrection_core_defaults()`); where its readers disagree, the fresh install's value. A save that does not change it leaves it unstored | The form shows the value the game uses (task 11's item 13) | `lib/configuration_descriptors.php`, `lib/game_settings.php` |
| A stored value the form cannot take | A choice that is not an option shows as the first option, and a save stores that option | Shown as it is, marked beside its label ("Not a valid choice", "Outside the range", "Too long" or "Not a valid value") with a line after its help, and kept until the operator changes it; a number outside its range is shown in a plain field | The same items: a save must not change what the operator did not touch | `lib/game_settings.php` |
| `villagename`, `innname` | Any length; every stored location (`accounts.location`, `companions.companionlocation`, `mounts.mountlocation`) is `varchar(25)`, so a longer name was cut where it was stored. Resurrection `1.0.0`: any length up to 255; while anything was at the old name the save failed (strict mode), and task 11's confirmation warned of it | At most 25 characters, the field's `maxlength`; a longer name is refused on the form with one line ("can be at most 25 characters long, all a stored location holds, … Nothing was changed."), status 400, nothing saved. A name of 25 saves and moves accounts, companions and mounts as before | Task 11's item 2 | `lib/game_settings.php`, `lib/all_tables.php` (unchanged) |
| `mailsizelimit`, `inboxlimit` | Any number saved; the mail code took what was stored | Bounded, like the other bounded settings (`resurrection_bounded_settings()`): 1 to 65,535 bytes and 1 to 10,000 messages, the values player mail always worked with (`resurrection_mail_settings()` refused any other, "Invalid mail configuration."). Out of range is refused on the form with the bounds; a stored value outside them is shown marked. Player mail itself is unchanged | Task 11's item 8 | `lib/settings.php`, `lib/configuration_descriptors.php` |
| `oldmail` | 0 deleted all player mail at the next daily run | 1 to 3,650 days: mail is always deleted after this many days. 0 is refused, and a stored 0 is read as 1 (daily maintenance then deletes mail older than a day); above 3,650 is read as 3,650. The help and the confirmation say so | 0 means "keep" for every other housekeeping setting; ten years keeps mail as long as any game runs and keeps the cutoff date well inside what the database stores (task 11's item 9) | `lib/settings.php`, `lib/game_settings.php` |
| `permacollect`, `tl_maxallowed`, and "Collecting untranslated texts now" | On the form (Translation Setup) | Not on the form; their rows stay, as `lib/translator.php` still reads them. Nothing applies them: `translator_check_collect_texts()` has had no caller since `899cf0b` (2026-09-13). So nine settings ask first: `permacollect` was the tenth | A setting that does nothing does not belong on the form (task 11's item 1) | `lib/configuration_descriptors.php`, `tests/unit/GameSettingsDeadTest.php` |
| A smallest value above its largest | Saved | (Resurrection `1.0.0`) refused with the plain 400 page. Now refused on the form with one line that names both settings and both values, status 400, nothing saved, and the form shows the values sent, as Cancel does. Only a pair one of whose settings changes is checked, and the save checks it again against the settings as stored at that moment | Task 11's item 10 | `lib/game_settings.php` |
| `serverurl` | Any text saved; with none, pages built one from the request | (Resurrection `1.0.0`) any text saved; the game ignored one it could not use. Now a value `lib/server_url.php` cannot build mail links from (the full `https://` or `http://` address with a host, no query) is refused on the form with one line, status 400, nothing saved | Task 11's item 6 | `lib/game_settings.php` |
| `instantexp` as stored | `false` in the installer's defaults: stored empty, read as off | `0`, written by the fresh install and by upgrade step `0009` where the row is empty; the form showed it as No, and task 11's first save of the page stored `0` and logged it. Any other value is kept. The game reads it as before | Task 11's item 18 | `lib/installer/installer_default_settings.php`, `upgrades/0009-instantexp-stored-as-shown.php`, `tests/unit/UpgradeTest.php` |

Later change to the row "Ten settings that ask first" (task 11) and the row "permacollect, tl_maxallowed" above: `permacollect` left the list in task 12, and since maintenance task 151 `ironmanmode` is on it, so ten settings ask first again. The page for it counts the characters that would become Ironmen.

### Maintenance task 13: the staff shell and its navigation

Maintenance task 12 is accepted at `b2780d0` (Modern core 46961928433, all 21 jobs; Baseline integrity 46961928225;
`docs/MAINT12-20261202.md`, "Acceptance"). On Jim's brief of 2026-12-02 (`docs/MAINT13-20261202.md`, with the map of
every staff page and op to its entry), the staff shell is the admin area overhaul's second build task (the survey's
direction B, mockup B). Every staff page keeps its address, its ops, its forms, its CSRF and action tokens, its content
and the flag it needs; the popups do not change; nothing in the database changes, so there is no upgrade step.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The frame of a staff page | The player's frame (the chosen skin): the nav column with the page's links and `superusernav()`'s Return to the Grotto and Return to the Mundane, the character panel, the MoTD and petition links and, for petition staff, the petition counts. Resurrection `1.0.0`: the same in the one template | The staff shell, in the same template (`lib/staff_shell.php`; `UI-DESIGN-SPEC.md`, "Staff screens"): the game's header with a Staff mark and the Mail control; a side navigation of every staff page the account's flags allow (Staff home; Players, World, Game, Records; Back to the game), the current page marked; the page's own links under "This page" above its content; no character panel, race portrait, MoTD or petition control, petition counts, phone header or tab bar. On a phone the navigation is a Menu at the top that opens with no script. A page is in the shell when it calls `superusernav()` for an account with a flag that gives the Grotto; a player a module lets open its editor keeps the player frame | The survey's worst problems were structural: the player frame on staff pages and a nav that grew a link for every editor (`MAINT8A-20261201.md`); Jim's decision of 2026-12-01 | `lib/staff_shell.php`, `lib/pageparts.php`, `templates/resurrection.htm`, `src/Ui/SafeFrame.php`; `test_staff_shell_http.py`, `StaffShellTemplateTest.php` |
| The Grotto (`superuser.php`) | "Superuser Grotto": staff chat and the flavour text, then the links to the staff pages in four sections (Actions, Editors, Mechanics, Module Configurations), shown only there | "Staff home": the same chat, flavour text and update notice; its links are the shell's navigation, on every staff page. The `superuser` hook still runs on Staff home as it did, so what a module prints there stays; the links it adds are the navigation's Module editors | One navigation on every page, instead of a return to the Grotto between pages | `superuser.php` |
| The staff pages' titles | Superuser Grotto, User Editor, Petition Viewer, Comment Moderation, User Bios, Donator's Page (Contributor Points since maintenance task 6), Untranslated Texts, Title Editor, Creature Editor, Taunt Editor, Masters Editor, Mount Editor, Companion Editor, Weapon Editor, Armor Editor, Bad word editor, Module Manager, Game Settings, Referers, Stats, Game Log; the object preference pages Creature, Mount and Companion Preferences (Resurrection) | Each page is titled as its entry: Staff home, Accounts (its ban pages Bans), Petitions, Moderation (its audit Moderation audit), Bios, Contributor points, Untranslated texts, Titles, Creatures, Taunts, Masters, Mounts, Companions, Weapons, Armor, Nasty words, Modules, Settings (its Account mail and Web maintenance pages under their own names), Referring sites, Stats, Game log; the preference pages as their editor | A page's title is the entry that opens it | `MAINT13-20261202.md`, the map |
| Return to the Grotto and Return to the Mundane | Navs on every staff page (G and M) | Staff home and Back to the game, entries of the navigation at the same addresses (`superuser.php`, `village.php`), with the same keys where the page's own links leave them free. Back to the game is offered exactly where Return to the Mundane was: a module that handles the `mundanenav` hook replaces it | The shell's own home and exit | `lib/superusernav.php` |
| Hotkeys | Each Grotto link's key, given in the Grotto's order; a page's own links' keys | Each entry keeps its Grotto link's key for the same flags; the entries the Grotto had no link for (Bans, Message of the day, Web maintenance, Account mail, Moderation audit) take keys after them, and Staff home takes G where it is free. A page's own links keep their keys, and an entry whose key one of them took shows none on that page, so no two links on a page share a key | Staff who use the keys keep them | `lib/staff_shell.php`; `test_staff_shell_http.py` |
| What a staff page allows | Its own links and `superusernav()`'s two | Its own links and every entry the navigation shows, nothing else; a request for any other address is still refused (the bad navigation page), and each page still checks its flag (`check_su_access()`) | The navigation must work from every page; forced navigation and the flag checks stay | `lib/pageparts.php`; `test_staff_shell_http.py` |
| The petition counts | In the header of every page for petition staff | Unchanged on game pages (its User Editor link is now Accounts). On staff pages none: the Petitions entry says how many petitions wait, in words ("Petitions, 3 waiting") | Words, not a row of badges, in the navigation | `lib/pageparts.php`, `lib/staff_shell.php` |
| The modules' admin links | Dag's "Dag's Bounties" and the drinks module's "Drinks Editor" in the Grotto's Module Configurations | "Dag's Bounty Lists" and "Drink Editor", under World, Module editors, at the same addresses and keys | Named as the pages they open | `modules/dag/dohook.php`, `modules/drinks/dohook.php` |
| The village's, the news' and the Shades' staff links | "X?Superuser Grotto" and ",?Comment Moderation" | "X?Staff home" and ",?Moderation", the same addresses and keys | The pages' new names | `village.php`, `news.php`, `shades.php` |
| Staff help text that names a place | (Resurrection) "Game Settings, under Web maintenance", "Grotto, Nasty Word Editor", "sent from Game Settings", "(Game Settings, Server and mail)" and the like | The page's new name and place: "the Web maintenance page (in the staff navigation, under Game)", "World, Nasty words", "sent from the Account mail page", "(Settings, Server and mail)" | The text must say where things are now | `lib/game_settings.php`, `lib/account_mail.php`, `lib/account_mail_admin.php`, `lib/update_check.php`, `lib/webcron.php`, `lib/setup/page.php`, `account.php` |
| The footer of a staff page | The player page's | Unchanged: the same footer, made by the same code and checked the same way (the credit line and license block, the View PHP Source link, the attribution line); a template that fails a check gives the safe frame on staff pages too, which carries the shell's parts | Jim's rule for the overhaul (`CLAUDE.md`) | `StaffShellTemplateTest.php` |

Later changes to the rows above. Since maintenance task 100 (issue #142) each entry of the staff menu has the same key,
or none, on every staff page, and no key is on two links of a page. The menu's keys are held before the page's own
links are built, so a page link that asks for one of them takes the next free letter of its label, or none, where the
row said the menu entry lost it.

The village's, the news' and the Shades' staff links changed too. Since task 87 (issue #96) `page_footer()` adds the
"Superuser" section (Moderation, Staff home, New Day, each by the account's flags) to every ordinary game page from
`lib/staff_gamenav.php`, and the three pages no longer carry their own copy. It is not on staff pages, fights, forced
choices or operator pages.

### Maintenance task 14: Staff home becomes a dashboard; Game Settings polish

Maintenance task 13 is accepted at `b23201b` (Modern core 47013831229, all 21 jobs; Baseline integrity 47013831198;
`docs/MAINT13-20261202.md`, "Acceptance"). On Jim's brief and decisions of 2026-12-02 (`docs/MAINT14-20261203.md`), Staff
home is the admin area overhaul's third build task (the survey's direction B, mockup B's `index.html`), and two items
left from task 12 and one from task 13's sheets are fixed. Nothing in the database changes, so there is no upgrade step.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The Grotto's page (`superuser.php`, Staff home since task 13) | The flavour text ("You duck into a secret cave that few know about…") and the staff chat (the `superuser` section); task 7 added the update notice at the top | A dashboard (`lib/staff_home.php`; `UI-DESIGN-SPEC.md`, "Staff home"): the update notice as before; four health tiles (daily maintenance, account mail, the update check, sign-ups), each with its state in words and a link to where it is fixed; "Waiting for staff" (petitions waiting with the oldest one's age, petitions in progress, bans ending in the next 7 days, comments today and in how many sections), each count a link to its page; "Recent changes", the game log's last ten lines, escaped, with a link to the Game log. Each part shows only to staff whose flags open its page (petitions: Handle Petitions; bans and the number of accounts: Edit Users; the tiles and the game log: Edit Game Configurations; comments: Moderate Comments). Its queries only read what the game stores; it makes no connection and shows no secret. Its own link is Staff chat. The `superuser` hook still runs there | Staff home shows what needs attention (direction B's third step; Jim's decision of 2026-12-02) | `superuser.php`, `lib/staff_home.php`, `assets/ui/resurrection.css`; `test_staff_home_http.py` |
| The flavour text and the staff chat | On the Grotto | On their own page, Staff chat (`superuser.php?op=chat`), linked from Staff home: the same text, the same `superuser` section with its comments, and the same posting rules (`addcommentary()` and the comment form, which posts back to Staff chat). In the shell, with Staff home marked | Jim's decision of 2026-12-02: the dashboard replaces the flavour text | `superuser.php`; `test_staff_home_http.py::test_the_staff_chat_has_its_own_page` |
| "Late" daily maintenance | No such notice | Staff home's Daily maintenance tile says "Late" when the last recorded attempt is more than a game day (24 hours / `daysperday`) and an hour old; "Never run" with no record and "Failed" when the last attempt failed. The hour covers an hourly schedule and a run that starts late | A game day's maintenance can have been missed only past that | `lib/staff_home.php` (`RESURRECTION_STAFF_HOME_MAINTENANCE_MARGIN`) |
| A refused save of Game Settings | (Resurrection `1.0.0`, Phase 6 task 8, and task 12) refused with one line at the top and status 400, nothing saved, and the form showed the settings as stored (for a reversed pair, since task 12, the values sent): every other edit in the save was lost | Every refusal shows the form with the values sent, as Cancel does: the operator's other edits are kept; the refused setting (both of a reversed pair) is marked "Not saved" beside its label with the refusal's line under its help, and its field is marked invalid (`aria-invalid`, tied to the line by `aria-describedby`); nothing is stored or logged | Task 12's "found, not changed": a refused value discarded the operator's other edits | `lib/game_settings.php` (`resurrection_game_settings_refused_keys()`); `test_game_settings_http.py::test_a_refused_value_keeps_the_other_edits_and_marks_it` |
| The mail age's confirmation sentence | No confirmation | (Task 11) "At its next run that is 0 messages of the 0 players have now (0 at the current setting)." Now "At its next run that is 0 of the 0 messages players have now (0 at the current setting)." | The sentence was garbled (task 12's "found, not changed") | `lib/game_settings.php`; `test_game_settings_http.py::test_the_mail_confirmation_sentence_reads_correctly` |
| The modules' settings links on Settings | (1.1.2) In the nav column, a heading a category. Task 13: in This page, open, a heading a category, above the settings (15 links on a fresh install) | In This page, after the page's own links, in one disclosure, "Module settings (N)", a `details` element closed by default that opens with no script; inside, the same headings, links and keys (`resurrection_nav_disclose()`, `lib/output.php`) | The settings come first (task 13's sheets) | `lib/game_settings.php`, `lib/output.php`; `test_game_settings_http.py::test_module_settings_are_one_closed_disclosure` |

### Maintenance task 15: Players, the accounts, bans, petitions and moderation pages

Maintenance task 14 is accepted at `affade2` (`docs/MAINT14-20261203.md`, "Acceptance"). On Jim's brief and decisions of
2026-12-03 (`docs/MAINT15-20261203.md`, with the table of every flag), the Players section is the admin area overhaul's
fourth build task (the survey's direction B, mockup B). Every address, op, field name, CSRF and action token and flag
check stays as it is, and the old links (`sort=`, `duration=`, `page=`, `area=`) still work. Nothing in the database
changes, so there is no upgrade step.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The staff lists (Accounts, Bans, Petitions, the moderation audit, Add a ban's similar accounts) | Grids with a `trhead` row of plain cells, no caption; a row's actions bracketed text in its first cell ("[ Edit \| Del \| Ban \| Log ]", "[ View \| Close \| Mark: U/P/E ]") | Tables (`lib/admin_table.php`; `UI-DESIGN-SPEC.md`, "Admin tables"): a caption that says what the list holds and in what order, header cells (`th scope="col"`, group rows `th scope="rowgroup"`), every cell named for its column (`data-label`), and one Actions column, last, of named buttons and links. On a phone a row is a card with every value labelled and 44px targets; nothing is wider than the screen | Lists staff can read, and use on a phone (direction B) | `lib/admin_table.php`, `assets/ui/resurrection.css`; `test_players_admin_http.py::test_every_list_in_this_task_has_header_cells_a_caption_and_no_bracketed_action` |
| Accounts' list (`user.php`) | Ordered by account ID; at most 100 rows, and "Too many results found, narrow your search please." past 100; an empty search found the accounts whose IP, ID or email was empty (one arbitrary account when only one was) | Opens on every account, most recently on first (`laston DESC`), 50 to a page (`page=`), with a line giving the count and the rows shown; a search pages through every match by 1.1.2's matching rules; every order ends on the account ID, so the pages never overlap; a sort keeps the search and the page, and a page link keeps the sort and the search. Columns: Account ID, Login, Name, Level, Last on, Page hits, Last IP, Browser ID, Email, Actions (Edit, Ban, Debug log, Delete) | Staff start from who was on last; nothing is out of reach. Fifty is one short query, a desktop list a few screens long, and on a phone about as far as anyone scrolls before searching | `lib/lookup_user.php`, `lib/account_list.php`, `lib/user/user_.php`; `test_players_admin_http.py::test_the_account_list_opens_on_every_account_most_recently_on_first`, `::test_a_search_pages_through_every_match`, `::test_sort_links_keep_the_search_and_the_page` |
| Accounts' search box | On every page of `user.php` (the ban pages and the editor too), "Search by any field below:" | On the list only, labelled "Find accounts by name, login, account ID, email, IP or browser ID" beside the box (never over it); an account's other pages have "Back to Accounts" in its place. A page number that is not one is refused in the game's frame with the way back | The label ran into its box; the search belongs to the list | `lib/account_list.php`, `user.php` |
| An account's page | Grant New Day, Fix Broken Navs and Mark Email As Valid with no word on what they do; "Last Page Viewed" always shown, empty for an account with no page | Each button has one line saying what it does; Mark Email As Valid asks first; Last Page Viewed shows only when there is a page | Staff press what they understand | `lib/user/user_edit.php`; `test_players_admin_http.py::test_the_three_buttons_say_what_they_do_and_mark_email_as_valid_asks_first` |
| The Superuser Flags tab | 26 of the 27 flags (all but Edit Items) under Editors, Customer Service, Donations and Game Development, named for 1.1.2's pages ("Edit Game Configurations*", "Execute Raw SQL*", "Manage Donations*"); help "For the most part you can only set flags that you yourself possess". Resurrection `1.0.0` hid Manage Payment Log and View source code | Only the 22 flags something checks, in the navigation's groups (Every flag, Players, World, Game and Records, Staff and testing), each labelled by what it opens; not offered: Manage Payment Log and View source code (as since `1.0.0`), Edit Riddles (no riddle editor ships) and See PHP Notices (nothing reads it), nor Edit Items (only a loot editor, which does not ship; 1.1.2 did not offer it either) or the bits no flag defines. A save never changes a bit the tab does not offer. The help states the rule the save applies; the grant rule is 1.1.2's, unchanged (`resurrection_user_editor_superuser()`) | Flags named by what they do; nothing offered that does nothing | `lib/user_editor.php`, `lib/showform.php` (a 0 entry is a group heading), `user.php`; `docs/MAINT15-20261203.md`, the flag table; `test_players_admin_http.py::test_the_flag_editor_offers_only_flags_that_guard_something_by_their_new_names`, `::test_a_save_leaves_a_flag_the_editor_does_not_offer_as_stored`, `::test_a_staff_member_still_cannot_grant_a_flag_the_code_refuses`; `UserEditorTest.php` |
| Bans' list (`user.php?op=removeban`) | Opened on the bans expiring within 2 weeks, hiding permanent and longer ones; 13 "Will Expire Within" links in the nav (1 week to 4 years, and Forever: every ban) | Opens on every ban in force by sign-in's rule (a permanent ban, or one whose end date is today or later: it holds through the whole of its end date), soonest ending first and permanent last. The spans are one filter of chips over the list, All first and the default; each is 1.1.2's address (`duration=1+week` and the rest), and `duration=forever` is All. One function (`resurrection_ban_in_force_from()`) is the rule for the list, every span and Staff home | Staff see every ban that holds; one rule everywhere | `lib/ban_admin.php`, `lib/user/user_removeban.php`; `test_players_admin_http.py::test_the_bans_list_opens_on_every_ban_in_force`, `::test_each_span_filters_and_keeps_its_old_address` |
| Bans' columns | Ops, Ban Author, IP/ID, Duration ("N days", Today, Tomorrow, Never), Message, Affects ("Click to show users", an XML popup), Last | Banned ("IP starting …", "Browser ID …"), Reason, Ends ("Through Dec 05, 2026 (in 2 days)", "Never (permanent)"), Affects (the matched accounts by name, each a link to its account; the first five by login and "and N more"), Banned by, Last refused, Actions. The XML address (`subop=xml`) still answers from the list, which registers each ban's address; no link shows it | Plain names; the accounts a ban catches without a popup | `lib/user/user_removeban.php`; `test_players_admin_http.py::test_affects_names_the_matched_accounts_and_lift_ban_asks_first` |
| Staff home's "Bans ending in the next 7 days" | (Resurrection, task 14) counted bans whose end was from now to 7 days ahead: a ban ending today, earlier than now, was left out though sign-in still refused it | Sign-in's rule: a ban whose end date is today counts; its link opens the 1 week span, which lists the same bans | One rule | `lib/staff_home.php`; `test_staff_home_http.py::test_every_flag_sees_each_tile_count_and_line` |
| Lift ban | Lifted at once | Asks first ("Lift this ban? The accounts it matches can sign in again at once."), the same POST and token | A one-way action | `lib/user/user_removeban.php` |
| Add a ban (`user.php?op=setupban`) | Reason "Don't mess with me." filled in; a ban saved with a blank reason; "recommended IP, though if you have several different users behind a NAT, you can try ID which is easily defeated"; similar accounts as lines "(ip) [id] name - N hits, last: …" | No default reason (Jim's decision of 2026-12-03; a moderator's Ban link still brings the comment); a blank reason is refused (400) with every value sent kept and the box marked "Not saved: write a reason.", and nothing is stored; the length stays 14 days and 0 days (permanent) asks first, as before; one plain line on what an IP ban and an ID ban catch; the similar accounts as captioned tables (Name, Last IP, Browser ID, Last on) | Jim's decision: a ban says why | `lib/user/user_setupban.php`, `lib/user/user_saveban.php`, `lib/ban_admin.php`; `test_players_admin_http.py::test_add_a_ban_needs_a_reason_and_keeps_fourteen_days` |
| Petitions' list (`viewpetition.php`) | Columns Num, Ops, From, Sent, Com, Last Updater, Updated; statuses as coloured names (Top Level, Escalated, Unhandled, In-Progress, Bug, Awaiting Points, Informational, Closed); from the row only Close and Mark U, P or E (single letters); a key of letters under the list with 1.1.2's descriptions ("stuff wot is dun…") | Columns Number, From, Sent, Staff notes, Last updated by, Updated, Actions; statuses in words (Top level, Escalated, Unhandled, In progress, Bug or suggestion, Awaiting points, Informational, Closed); in each row View, then a labelled choice of every status (Closed only on a closed petition) with Set status, and Close, which asks first: POST forms to the same address with the same intent, bound to the status shown, sending `setstat` as before. Under the list, "What each status means", a plain line each. A visitor's petition shows the name it gave, escaped, marked "(not signed in)" | Every status can be set where staff are; words, not letters and a key; nothing cut off at 1440 | `lib/petition_status.php`, `lib/petition_admin.php`, `viewpetition.php`; `test_players_admin_http.py::test_every_status_can_be_set_from_the_list_by_name`, `::test_the_list_names_its_columns_and_statuses_in_words` |
| A petition's page | The stored body as one block of `output_array()` text ("[charname] = …"); status links per status | The petition's record (number, from, sent, status, last updated) and "What was sent": each stored field under its plain label (Character name, Email address, Description, Reported mail, Sign-in; a module's field under its own name), escaped once, line breaks kept, the email a mail link when valid; the same status controls as the list. The staff notes (the `pet-<id>` comments) stay; there is no reply feature | Readable, and markup in a petition shows as text | `lib/petition_admin.php` (`resurrection_petition_fields()`), `viewpetition.php`; `test_players_admin_http.py::test_a_petition_holding_markup_shows_it_as_text_in_labelled_values` |
| The petition counts in the header | (Resurrection, Phase 5 task 11) a badge each status in 1.1.2's header order, its name in `title` and for screen readers | Each badge shows its status's name in words, then the count, in the list's order | Words for every reader | `lib/pageparts.php`; `PopupAdminRenderTest.php` |
| A comment's Ban link (moderation) | "[ x \| Ban ]"; the link's `reason` was the comment escaped twice (`&amp;lt;EMB&amp;gt;` for a clan tag `<EMB>`), and a ban saved from the form stored it so | A named Ban link beside the labelled checkbox; its `reason` is the comment as plain text, colour codes taken out, escaped once where the form shows it | The ban form showed entities in place of the text | `lib/commentary.php`; `test_players_admin_http.py::test_the_ban_link_carries_the_comment_as_plain_text_escaped_once` |
| Delete checked and ban (3 days) | "Delete Checked & Ban (3 days)", reason "Banned for comments you posted.", confirm "Are you sure you wish to ban this user and have you specified the exact reason for the ban, i.e. cut/pasted their offensive comments?" | "Delete checked and ban (3 days)", reason "Banned for 3 days for comments that broke the game's rules." (Jim's decision of 2026-12-03), also `moderate.php`'s when no reason is sent; confirm "Delete the checked comments and ban their authors for 3 days, with the reason given?" | Jim's reason; a plain question | `lib/commentary.php` (`RESURRECTION_QUICK_BAN_REASON`), `moderate.php`; `test_players_admin_http.py::test_the_quick_ban_gives_jims_reason_and_asks_a_plain_question` |
| The moderation overview | The post form first, then the newest 100 comments of every section | 25 comments a page with links to older ones, then "Post as staff" and the form | A batch a moderator reads, checks and deletes at once: about two screens on a desktop and four on a phone | `lib/commentary.php` (`RESURRECTION_MODERATION_PAGE_SIZE`), `moderate.php`; `test_players_admin_http.py::test_the_overview_pages_with_its_post_form_after_the_comments` |
| The staff's section in moderation's list of places | "Grotto" | "Staff chat", the page it is on since task 14; the address (`area=superuser`) and the key (R, shown in capitals, as the name lacks the letter) are unchanged, so every other key in the section is too | The page's name | `lib/commentary.php` |
| The moderation audit | A grid with a plain header row | An admin table, captioned "Deleted comments, latest first (the last 75)", the same Restore forms | As every list | `moderate.php` |
| Bios (`bios.php`) | "Player Bios:" and "Blocked Bios:" over nothing when a list was empty; "[ Block ]" | Plain headings ("Player bios, latest first", "Blocked bios"), each list a list, a line in words when it is empty ("No player has a bio showing.", "No bio is blocked."), Block and Unblock named buttons | Empty states in words | `bios.php`, `lib/admin_authority.php`; `test_players_admin_http.py::test_bios_say_when_a_list_is_empty` |

### Maintenance task 16: World, the content editors, and the Players follow-ups

Maintenance task 15 is accepted at `c9c1152` (`docs/MAINT15-20261203.md`, "Acceptance"). On Jim's brief of 2026-12-03
(`docs/MAINT16-20261203.md`), the World section is the admin area overhaul's sixth build step (the survey's direction B,
`docs/MAINT8A-20261201.md`, sections 3 and 5), with task 15's follow-ups. Every address, op, form field name, CSRF and
action token and flag check stays as it is, and the old links (`level=`, `id=`, `op=`, `area=`) still work. Nothing in
the database changes, so there is no upgrade step: a mount or companion stored with a place the game lacks keeps it.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The World lists (Creatures, Masters, Weapons, Armor, Mounts, Companions, Titles, Taunts, Dag's bounty lists, the Drink Editor) | Grids with a `trhead` row of plain cells, no caption; a row's actions bracketed text in its first or last cell ("[ Edit \| Del ]", "[Edit\|Del]", "[ Edit \| Give \| Del \| Deactivate ]") | Staff lists (`lib/admin_table.php`, task 15's pattern): a caption saying what the list holds and in what order, header cells, a card a row on a phone, and one Actions column, last, of named buttons and links (Edit, Delete, Activate, Deactivate, Give, Take, Close); each Delete asks first, with the words it asked in 1.1.2 (a companion's, which asked nothing, below). Each page's title is its navigation entry's name (Titles' "-=Title Editor=-" and the editors' headings are gone) | Lists staff can read, and use on a phone (direction B) | `creatures.php`, `masters.php`, `weaponeditor.php`, `armoreditor.php`, `mounts.php`, `companions.php`, `titleedit.php`, `taunt.php`, `modules/dag/misc_functions.php`, `modules/drinks/misc_functions.php`; `test_world_admin_http.py::test_every_world_page_is_a_staff_list_titled_as_its_entry` |
| Creatures' levels | "Level N: (M creatures)" links in the nav, one a level; the search box "Search:" over the list | One filter on the page, "Level (creatures):", a chip a level naming its count ("5 (26)"), each at 1.1.2's address (`creatures.php?level=N`), the chosen level marked; the search labelled "Find creatures by name, weapon, death message or author" beside its box; a line over the list gives the count | One filter, as Bans' spans (task 15) | `creatures.php`; `test_world_admin_http.py::test_the_creature_level_filter_counts_and_filters_and_keeps_its_addresses` |
| The weapon and armor editors' dragon kills | "Weapons for N DKs" and "Armor for N DKs" links in the nav, 0 to one past the highest, and a heading "Weapons for N Dragon Kills" | One filter on the page, "Dragon kills (weapons):" and "Dragon kills (pieces of armor):", a chip a number of dragon kills naming its count, at the same addresses (`?level=N`); "Weapon Editor Home" and "Add a weapon" stay in This page; a line over the list gives the count | As the creatures' levels | `weaponeditor.php`, `armoreditor.php`; `test_world_admin_http.py::test_the_weapon_and_armor_filters_by_dragon_kills_keep_their_addresses`; `test_staff_shell_http.py` (`DK_FILTERED`) |
| The Masters and Taunts help | "%s = Subjective pronoun for the player (him her)" and "%o = Objective pronoun for the player (he she)": the names the wrong way round (`lib/substitute.php` gives him or her for %s, he or she for %o) | Each code named by what `lib/substitute.php` gives, as a list: %s "him or her: the player as the object of a sentence (the objective pronoun)", %o "he or she: … (the subjective pronoun)", %p "his or her: … (the possessive pronoun)", and %w, %x, %a, %W, %X as before. The codes, `lib/substitute.php` and every stored taunt and speech are unchanged (Jim's rule: the help is fixed in its text) | Staff writing taunts act on that text (the survey) | `lib/content_editor.php` (`resurrection_substitution_help()`), `masters.php`, `taunt.php`; `test_world_admin_http.py::test_the_pronoun_help_names_each_code_by_what_substitute_gives` |
| Mount and companion Availability | The village, Everywhere, and the race modules' villages through `stablelocs` (the Human module: Romar) and `camplocs` (the Dwarf module: Qexelcrag), which only the Cities module makes places | The race modules answer `stablelocs` and `camplocs` only while the Cities module is active, as their other village hooks (`validlocation`, `moderate`) already did; the Cities module is not part of this game, so the form offers the village and Everywhere. A mount or companion stored with a place the game lacks (the Dwarf module's Grizzly Bear, which its install stores at its village, Qexelcrag) shows "Available nowhere: Qexelcrag is not a place in this game", chosen, with a line under the choice, and the same words under its name in the list; showing it stores nothing, and a save keeps it until staff choose a place. No row changes | Choosing such a place made the mount or companion appear nowhere (the survey) | `modules/racehuman.php`, `modules/racedwarf.php`, `lib/mount_companion_editor.php` (`resurrection_object_location_select()`, `resurrection_object_location_nowhere()`), `mounts.php`, `companions.php`; `test_world_admin_http.py::test_no_editor_offers_a_place_the_game_lacks_and_a_stored_one_shows_as_available_nowhere` |
| The mount form | One long table, 2,967px; "Player is invulnerable (1 = yes, 0 = no):" a text box | Grouped under headings (The mount, Costs, Each new day, The buff in fights, The buff's effects), the same fields, names and saving; "Player is invulnerable:" a Yes or No choice, Yes posting 1 and No what the buff stores for no ("" or "0"; a stored expression is a third choice, "As stored: …"), so an unchanged save stores exactly what was stored | A yes or no asked as one | `mounts.php`, `lib/mount_companion_editor.php` (`resurrection_mount_yes_no()`); `test_world_admin_http.py::test_yes_or_no_fields_are_choices_and_an_unchanged_save_stores_the_same` |
| The companion form | One long table | Grouped under headings (The companion, Strength, Abilities, Rules, Costs), the same fields, names and saving; its yes-or-no fields were already checkboxes and stay so | As the mount form | `companions.php` |
| A mount's owners | Owners a count, a link that loaded the names from the xml address (`mounts.php?op=xml&id=`) into a popup | The Owners column names the first five owners by login, each a link to its account for staff who may open Accounts, then "and N more"; the xml address still answers (the list registers it) | Names without a popup, as Bans' Affects (task 15) | `mounts.php`, `lib/mount_companion_editor.php` (`resurrection_mount_owner_names()`); `test_world_admin_http.py::test_the_mount_list_names_its_owners_and_says_deactivate_first` |
| Deleting an active mount or companion | An active row's "Del" plain text, not a link; "If you wish to delete a mount (a companion), you have to deactivate it first." under the list; an inactive mount's Del asked first ("There are N user(s) who own this mount, …"), a companion's asked nothing | The active row says so in its Actions, "Deactivate first to delete" (the sentence under the list stays); an inactive one has Delete, the same POST and token, which asks first: a mount's with 1.1.2's words, a companion's "Are you sure you wish to delete this companion?" | The reason where the button would be; every delete asks first (Jim's brief) | `mounts.php`, `companions.php` |
| The Drink Editor | "Hard Alchohol?"; Del asked first (`confirm()`). (Resurrection `1.0.0`: Del a POST with its token, which asked nothing) | "Hard alcohol" in the list and the form; Delete asks first again, with 1.1.2's words, the same POST and token | The survey: a delete with no confirmation | `modules/drinks/misc_functions.php`; `test_world_admin_http.py::test_the_drink_editor_says_hard_alcohol_and_asks_before_a_delete` |
| Dag's bounty lists | "The Bounty List" and the bounties as grids; Close a link in the last cell, which asked nothing. (Resurrection: Close and Clean up closed bounties POSTs with their tokens, which asked nothing) | Staff lists; Close (a bounty with no winner) and Clean up closed bounties ask first, the same POSTs and tokens | As every list | `modules/dag/misc_functions.php` |
| Nasty words (`badword.php`) | Titled "Bad word editor" (task 13: "Nasty words"), its nav heading "Bad Word Editor"; "These words are only filtered if bad word filtering is turned on in the game settings page."; both lists printed in full (3,414px), with no search | The nav heading "Nasty words"; the note names the setting by its Settings label and group ("These words are filtered only while Filter bad words is Yes in Settings (Chat and player mail).") and, for staff who may open Settings, links to its row; each list closed, a disclosure (`details`) that names its count and opens without script; Find, a plain form, opens the lists with only the words that hold what was typed; Good words says what the list is for | The survey: the slur list on the page, a setting not named | `badword.php`; `test_world_admin_http.py::test_nasty_words_keeps_its_lists_closed_and_finds_a_word_without_script` |
| A quick ban with its reason emptied | Saved with an empty reason (task 15 kept it) | Refused: nothing deleted, nobody banned, a 400 with "Nothing was deleted and nobody was banned: a ban needs a reason. …" | Add a ban refuses a blank reason (task 15) | `moderate.php`; `test_world_admin_http.py::test_a_quick_ban_with_its_reason_emptied_is_refused` |
| A section's own moderation page (`moderate.php?area=`) | 100 comments | 25 a page, with links to older ones, as the overview (task 15) | One page size | `moderate.php`; `test_world_admin_http.py::test_moderation_pages_and_names` |
| The moderation buttons | "Delete Checked Comments"; the audit's "Unmoderate" | "Delete checked comments"; "Restore", as its column | Sentence case beside its sibling; one name for one action | `lib/commentary.php`, `moderate.php` |
| A comment's section on the moderation pages | Each comment's line began with its section's key, "(darkhorse)", "(village)"; the audit too | The section's name, as the place names it ("(Dark Horse Tavern)", "(Degolburg Square)"): `commentarylocs()`, the game's own sections and each active module's through its `moderate` hook; a section nothing names (a clan hall, a module that is off) keeps its key. The comments are grouped by the key kept beside each line (1.1.2 read it back out of the line) | Places by name | `lib/commentary.php`, `moderate.php`; `test_world_admin_http.py::test_moderation_pages_and_names` |
| Staff home's petitions line | (Resurrection, task 14) "Marked In-Progress." | "Marked In progress.", the status's name since task 15 | One name | `lib/staff_home.php` |
| An account's third button | "Mark Email As Valid" (task 15: with its line and question) | "Allow sign-in without confirmation"; its line, its question and its field (`clearvalidation`) are unchanged | Named for what it does: the address is not marked confirmed | `lib/user/user_edit.php` |
| Add a ban for an account with no browser ID | "Accounts with the same browser ID ()" listed every account with none | "This account has no browser ID, so no other account can share it." | The list matched nothing the account shares | `lib/user/user_setupban.php` |
| Add a ban's IP heading | "Similar IP's" | "Accounts with a similar IP address" | Plain words | `lib/user/user_setupban.php` |
| The Message of the day window | Titled "LoGD Message of the Day (MoTD)"; for staff " [ Add MoTD \| Add Poll ]" | Titled "Message of the day", its staff entry's name; "Add a message" and "Add a poll", named buttons at the same addresses | Plain names | `motd.php`; `test_world_admin_http.py::test_the_message_of_the_day_has_a_plain_title_and_named_buttons` |

Later changes to the rows above. Since maintenance task 99 the Message of the day is a page of the game, not a window,
titled "Message of the day" as before (the staff menu's entry opens it). The "Mount and companion Availability" row's
"not part of this game" means not bundled, because the Cities module and `cityprefs` may be on the compatible module
list since task 98. Since task 118 the race villages are places while the bundled Villages module is active, and then
the forms offer their villages. Since task 141 the Villages module answers `stablelocs` and `camplocs` for them, and the
forms offer every village a module has registered.

### Maintenance task 17: Game and Records, the translator, and the Game Settings follow-ups

Maintenance task 16 is accepted at `3ae7b2b` (`docs/MAINT16-20261203.md`, "Acceptance"). On Jim's brief of 2026-12-03
(`docs/MAINT17-20261203.md`), Modules, the game log, stats, referring sites and the translator are the admin area
overhaul's seventh build step (the survey's direction B, `docs/MAINT8A-20261201.md`, sections 3 and 5), with the Game
Settings follow-ups and a text sweep. Every address, op, form field name, CSRF and action token and flag check stays as
it is, and the old links (`cat=`, `start=`, `op=stats`, `op=referers`, `op=graph`, `op=rebuild`, `op=reset`) still
work. Nothing in the database changes, so there is no upgrade step; game log lines already stored stay as written.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| Modules' landing page | `modules.php` listed the modules not installed; each category was a nav link "Forest - (1 modules)" and the uninstalled list "Uninstalled - (0 modules)" | Opens on every installed module, active and inactive, one staff list grouped by category, sortable (Module, Category, Status, Author, Installed, Actions); a filter on the page: "All installed (N modules)" first, each category ("Forest (1 module)"), and "Not installed (N)" at `modules.php?show=uninstalled`; `modules.php?cat=` keeps its address and its mass form | What staff come to change is the installed modules (the survey) | `modules.php`, `lib/module_manager.php` (`resurrection_module_count()`); `test_records_admin_http.py::test_modules_opens_on_the_installed_modules_counting_one_module_in_the_singular` |
| A module row's actions | Bracketed links "[ Deactivate \| Uninstall \| Reinstall ]" (Resurrection: a question page for each, from the same link) | Named buttons in one Actions column: Activate and Reinstall POST buttons with their tokens; Deactivate and Uninstall links to their question; Settings, or "No settings" | As every list; the two that take something away ask first | `modules.php`; `test_records_admin_http.py::test_deactivate_and_uninstall_ask_first_and_uninstall_says_what_is_lost` |
| Uninstall's question | (Resurrection 1.0.0: "Uninstall this module? game_dice" and a button) | What is deleted for good, with counts: its settings, every player's preferences for it (and for how many accounts), its preferences on mounts and other things, its hooks and its entry; what its own uninstall step does (`RESURRECTION_MODULE_UNINSTALL_STEPS`: Dag's drops the bounty table, the drinks module the drinks table and every drink's preferences, a race module sends its players to choose a race again and its village's residents to the game's village, a specialty module clears it from every player); that it cannot be undone, and that Deactivate keeps it all | Jim's brief: say exactly what is lost | `lib/module_manager.php` (`resurrection_module_uninstall_losses()`); `RecordsHelpersTest::testEveryBundledModulesOwnUninstallStepIsKnown` |
| A module's settings page | The settings form, with the modules' settings links in the nav | A line naming the module ("Settings of the module Dag Durnick Bounties."), and for staff who manage modules "Back to Modules" to its category; the modules' settings links are This page's closed "Module settings (N)", as on Settings, Web maintenance and Account mail; Settings' body no longer lists them a second time | One list of module settings, and a way back | `configuration.php`, `lib/game_settings.php` (`resurrection_settings_pages_navs()`); `test_game_settings_http.py::test_every_settings_page_keeps_one_closed_module_list` |
| A setting refused only because of its pair | (Resurrection, task 14) Marked Not saved, laid out as a plain row | The Unsaved row's layout (`.rz-set-marked`: the inset bar and indent) | It lines up with the edited setting it was refused with | `lib/game_settings.php`, `assets/ui/resurrection.css`; `test_game_settings_http.py::test_a_refused_only_setting_is_laid_out_as_an_unsaved_row` |
| The setup checklist's links and a locked setting's help links on a phone | (Resurrection, task 11) Text links the height of the line | 44px tall below 600px | Tap targets | `assets/ui/resurrection.css`; `test_ui_forms.py::test_settings_checklist_and_locked_help_links_are_tap_targets_on_a_phone` |
| The game log | 500 entries a page, newest first; each category a nav link "View by X"; Next and Previous page links; each line "(category) message (name)", "( )" where no account wrote it | A staff list (Time, Category, Entry, By), grouped by day, 50 a page with a pager; the categories a filter on the page, each naming its count; a find in the entries' text (`q`) and a date range (`from`, `to`), a GET form, all working together and kept on every link; 1.1.2's `cat=` and `start=` addresses still work; By says "The game" where no account wrote it, "Account N (deleted)" for an account deleted since; the page runs outside forced navigation as `untranslated.php` does, so any of its addresses can be linked; each value is checked (400 otherwise) and bound | Find an entry without paging through 500 (the survey) | `gamelog.php`, `lib/gamelog_view.php`; `test_records_admin_http.py::test_the_game_log_filters_by_category_find_and_dates_alone_and_together_paged`, `::test_the_game_log_names_every_actor_and_shows_markup_as_text` |
| Character expiry's game log line | "[3] with 0 dk avg lvl [4.33]", "[1] with 1 dk avg lvl [10]", "[0] with >1 dk", the average dragon kills and the logins in brackets | "Deleted 3 expired accounts: 2 with no dragon kills (average level 4.5), 1 with one dragon kill (average level 10). Dragon kills per account: 0.33 on average." then "Accounts: ann (level 3, no dragon kills), …", and a line each for the accounts a module kept, that failed and that were no longer eligible; lines already stored stay as written | Plain words (the survey) | `lib/char_expiration.php` (`resurrection_expire_log_message()`); `RecordsHelpersTest::testCharacterExpiryLogsInPlainWords`, `test_web_application.py::test_character_expiration_authority_cli` |
| Stats | The nav's "Stats Types": Totals & Averages (`op=stats`, the same page as the landing), Top Referers, Logon Graph; times as `dhms()` ("0d0h0m0.065149542939561s"), sizes in bytes ("6447822b"); with no hits the averages divided by zero | One filter on the page, "Show": Totals & Averages (the landing page, `stats.php`; `op=stats` still opens it), Top Referers, Logon Graph. The totals a two-column list in units ("28.1 seconds", "66 ms", "6.28 MB"; "None yet" without hits); Top Referers a list (Name, Referrals, Players referred) with a line on what white and red mean, each referrer's players read with its id bound; the sign-in graph a list with a caption and header cells (Date, Accounts, Running total) | Readable numbers; one entry for one page | `stats.php`, `lib/dhms.php` (`resurrection_readable_duration()`, `resurrection_readable_size()`); `test_records_admin_http.py::test_stats_reads_in_units_with_one_entry_for_its_totals_and_a_sign_in_table` |
| Referring sites | Ages as `dhms()` ("2d7h16m40s"); Rebuild Sites a nav link that rewrote every row at once (Resurrection: a question page, then a POST) | A staff list grouped by site ("example.org: 7 visits, last seen 2 days 7 hours ago"), each age in words; a line says what the list holds and what Rebuild Sites does; Rebuild Sites' question says how many rows it rewrites and what changes | Readable ages; a rewrite of every row asks first, explained | `referers.php`; `test_records_admin_http.py::test_referring_sites_reads_ages_and_rebuild_explains_itself_and_asks_first` |
| The translator's T links | A "T" beside every text on every page for every account with the translator flag | Shown only while turned on: a switch (a POST with its token, `op=tlinks`) on Untranslated texts and on a translator's Staff home, off at every sign-in, kept for the session; the translation tool works as before | The T links stood beside every label and button (the survey) | `lib/translator.php` (`resurrection_translator_links_on()`), `lib/translator_switch.php`, `superuser.php`, `untranslated.php`; `test_records_admin_http.py::test_t_links_show_only_once_turned_on_for_that_session`, `TranslatorTest` |
| A translator's Staff home | (Resurrection, task 14) "Nothing here for your staff flags." | A "Translation" section naming what the flag opens (Untranslated texts, with how many wait, and the translation tool) and the switch | Say what the flag is for | `lib/staff_home.php`; `test_staff_home_http.py::test_each_account_sees_only_its_own_items` |
| Untranslated texts with nothing waiting | "Congratulations!!!", or "Please change your language to translate these texts." | "Nothing waits for translation in your language (en).", that the game ships in English and texts wait only once it runs in another language, and how many texts wait in other languages; a namespace's texts a staff list (Text, Actions: Translate); the one-text form without its layout table | Plain words | `untranslated.php`; `test_records_admin_http.py::test_untranslated_texts_says_plainly_that_nothing_waits` |
| The drink editor's column and field | "Drunkeness" | "Drunkenness" (the module's preference label in `modules/drinks.php` keeps 1.1.2's spelling: its text is the module's, not the editor's) | Spelling | `modules/drinks/misc_functions.php`; `test_records_admin_http.py::test_the_text_sweep` |
| The Message of the day's add forms | Ended with "[ Return ]" in the message form | Both end with a link "Back to the Message of the day" | Named links | `lib/motd.php` |
| The title editor's reset | "Reset Users Titles", a nav link that ran on GET (Resurrection 1.0.0: a confirmation page with the same name) | "Give players the titles of their dragon kills" (the same key, e), a page that asks "Give every player the title of their dragon kills?" and says what it changes, its button and Cancel | Plain words; it changes every account | `titleedit.php` |
| The mount form | "Mount Editor:" over the form | Gone: the page is titled Mounts | A stray line | `mounts.php` |

Later change to the row "The translator's T links": since maintenance task 99 the Translator Tool opens in the game's
own window, as a staff page in a bare staff frame (no side menu) with its way back. "Save & Close" keeps its name and
now saves and says "The translation is saved."

### Maintenance task 18: the docs, the loose ends of task 17, and the `1.1.0-rc.2` version commit

Maintenance task 17 is accepted at `09a380e` (`docs/MAINT17-20261203.md`, "Acceptance"). On Jim's brief of 2026-12-04
(`docs/MAINT18-20261204.md`), the public hosting gates become two lists (Jim's decision J1 of 2026-11-30): the
project's gates, each met or open with its evidence (`docs/SECURITY-STATUS.md`, "Public hosting: the project's gates"),
and the host checklist that each host completes on their own server (`docs/HOST-GUIDE.md`, section 14), with the
personal data the game keeps (section 15) and what staff find where (section 16). The game stays not certified for
public game hosting, with no independent security review; `project.json` keeps `public_game_hosting_approved` at
`false`. The version commit sets `1.1.0-rc.2` (`src/Version.php`, `project.json`, `docs/VERSIONING.md`), so the footer
and the home page show "Version: Resurrection 1.1.0-rc.2, based on LoGD 1.1.2 Dragonprime Edition", and the links the
game prints to the host guide point at the `v1.1.0-rc.2` tag. Its notes are `docs/RELEASE-NOTES-1.1.0-rc.2.md`; its tag
message is in `docs/RC-CUT-CHECKLIST.md`, section 3. Every address, op, CSRF and action token and flag check stays as it
is. Nothing in the database changes, so there is no upgrade step.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The Modules list's bulk Deactivate and Uninstall | The checked modules' buttons acted at once on the POST, with no question (each row's Uninstall link asked in a browser dialog; Resurrection, task 17: each row asks on a page from the server, the bulk buttons still acted at once) | Bulk Deactivate and Uninstall ask first, on a page from the server: "Deactivate this module?" or "Uninstall these 3 modules?", naming every module chosen and, for Uninstall, what each loses for good, with counts; the answer is a POST with its own one-use token and a new field, `confirmed`, bound to the modules as the question showed them; Cancel goes back to the list. Bulk Activate, Reinstall and Install act at once, as before. Works with scripts off | The bulk buttons took away as much as the rows', without asking (decision of 2026-12-01) | `modules.php`, `lib/module_manager.php` (`resurrection_module_mass_question()`); `test_records_admin_http.py::test_bulk_deactivate_and_uninstall_ask_first_naming_every_chosen_module`, `::test_a_bulk_uninstall_acts_only_once_its_question_is_answered` |
| Referring sites | Counted a visit only when its Referer began with `http://`; an `https://` page's visit was not recorded | `http://` and `https://` both counted, by the same rule (the site is the text after the scheme up to the first slash; the game's own pages, on either scheme, are not counted); Rebuild Sites reads both. A browser now sends another site's page as its origin only ("https://example.org/"), so most rows hold a site's address, not its page | Most sites are served over https, so 1.1.2's list stayed nearly empty (task 17's browser check) | `lib/referer_tracking.php` (`resurrection_referer_scheme()`, `resurrection_referer_site()`), `referers.php`; `RescanTask3Test::testARefererSiteIsReadForBothSchemes`, `test_records_admin_http.py::test_an_https_referer_is_recorded_grouped_by_its_site_and_rebuilt` |
| Stats' choices | The nav's "Totals & Averages", "Top Referers", "Logon Graph" (Resurrection, task 17: the same names in a filter on the page) | "Totals and averages", "Top referring players" (the players who referred others, Jim's choice of 2026-12-04, not the Referring sites page), "Last sign-ins by day"; the addresses are 1.1.2's | Plain words; "Top Referers" read as the Referring sites page | `stats.php`; `test_records_admin_http.py::test_stats_views_game_log_ages_and_the_drinks_label_read_in_plain_words`, `test_staff_shell_http.py` |
| The game log's times | "12:04:05 (1d6h)", `reltime()` | "12:04:05 (1 day 6 hours ago)", the same words as Referring sites; under a second "just now" | Readable ages | `gamelog.php`, `lib/dhms.php` (`resurrection_readable_age()`); `RecordsHelpersTest`, `test_records_admin_http.py::test_stats_views_game_log_ages_and_the_drinks_label_read_in_plain_words` |
| The drinks module's player preference | "Drunkeness" (task 17 kept it in the module's preferences) | "Drunkenness" (the label only; the preference's name, `drunkeness`, and every stored value stay) | Spelling, as the drink editor since task 17 | `modules/drinks.php`; `test_records_admin_http.py::test_stats_views_game_log_ages_and_the_drinks_label_read_in_plain_words` |
| The fresh install's default settings | Named `instantexp` twice, both 0, so PHP kept one | Named once; the install stores the same one row, 0 | A duplicate key | `lib/installer/installer_default_settings.php`; `InstallerDefaultsTest` |
| Local play | (Resurrection, task 7) A new local game started with the daily update check on, though its scheduler has no route out, so the check could only fail | A new local game starts with the update check off (`local/update-check-off.php`, run once by `local/setup.sh` after the install); Game Settings can turn it on. An existing local game is not changed | A check that can only fail | `local/setup.sh`, `local/update-check-off.php`, `docs/MODERN-INSTALLATION.md`; `test_local_play.py` |
| The sample server rules | (Resurrection 1.0.0) No `Strict-Transport-Security` header | `docs/hosting/nginx.conf` and `apache.conf` send it on the HTTPS server only, `htaccess` only on an HTTPS request, one year (`max-age=31536000`), with no `includeSubDomains` or `preload`; the host guide says when to add it and to start with a short `max-age` | A browser that has once reached the game over HTTPS keeps to HTTPS (gap list D2) | `docs/hosting/`, `docs/HOST-GUIDE.md`, sections 1, 8 and 14; `test_host_guide.py::test_the_host_checklist_sends_hsts_and_names_the_database_privileges` |

### Maintenance task 19: the sender name in mail, and the `1.1.0-rc.3` version commit

Maintenance task 18 is accepted at `13a8da3`, and `1.1.0-rc.2` was cut on 2026-12-04 and passed Jim's server test;
his SMTP test on a real mail service passed too and found that the From header carried only the address
(`docs/MAINT18-20261204.md`, "Acceptance and the 1.1.0-rc.2 cut"). On Jim's decision of 2026-12-04
(`docs/MAINT19-20261204.md`), every mail names its sender before `1.1.0`. The version commit sets `1.1.0-rc.3`
(`src/Version.php`, `project.json`, `docs/VERSIONING.md`), so the footer and the home page show "Version: Resurrection
1.1.0-rc.3, based on LoGD 1.1.2 Dragonprime Edition", and the links the game prints to the host guide point at the
`v1.1.0-rc.3` tag. Its notes are `docs/RELEASE-NOTES-1.1.0-rc.3.md`; its tag message is in `docs/RC-CUT-CHECKLIST.md`,
section 3. One settings row is added, by the fresh install and by upgrade step `0010-mail-from-name`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The From header of every mail | `From: ` and the `gameadminemail` address alone (`lib/systemmail.php`, `lib/expire_chars.php`, `create.php`; the petition mail had no From header). Resurrection 1.0.0 kept the bare address, in one send function, and the SMTP transport (maintenance task 6) the same | The sender name, then the address in angle brackets: `From: "Legend of the Green Dragon" <game@example.org>`. A printable ASCII name goes in a quoted string, `"` and `\` escaped; any other name (or one whose quoted string would pass the line) as RFC 2047 encoded words of whole UTF-8 characters (B encoding), folded so that no line passes 78 characters, the address on the last line when it fits there. A blank name sends the bare address exactly as before. A CR, LF or NUL in the name builds nothing and sends nothing. Both transports, every mail (account mail, the new-mail notices, the expiry warning, the petition mail). The SMTP envelope sender (`MAIL FROM`) stays the bare address | A mail program showed the bare address where a sender's name belongs (Jim's SMTP test of `1.1.0-rc.2`) | `src/Mail/SmtpMessage.php` (`from()`), `src/Mail/MailTransport.php`, `lib/systemmail.php` (`resurrection_send_email()`, `resurrection_mail_from_name()`); `MailSenderNameTest`, `MailMessageTest`, `MailSmtpTest`, `test_smtp_mail_http.py::test_the_test_mail_carries_the_sender_name_and_mail_from_stays_the_address`, `test_account_mail_http.py`, `test_web_application.py` |
| The sender name setting | None | "Sender name for game mail" (`mailfromname`) in Settings, Server and mail, under the sender address, with its help: "Legend of the Green Dragon" by default; blank for the address alone. At most 64 characters, one line: a save refuses a line break or any other control character, and a value over 64 characters, with the other changes kept and nothing stored. A stored name that holds a control character (written outside the page) is marked not valid on the page, and one with a CR, LF or NUL sends no mail until another is saved. Stored by the fresh install, and by upgrade step `0010-mail-from-name` where no row exists (a stored one is kept) | The host names the game in its mail | `lib/configuration_descriptors.php`, `lib/game_settings.php`, `lib/installer/installer_default_settings.php`, `upgrades/0010-mail-from-name.php`; `MailSenderNameTest`, `UpgradeTest::testMailFromNameStepAddsTheRowAndKeepsAStoredOne`, `FreshInstallTest`, `test_game_settings_http.py::test_the_sender_name_is_in_server_and_mail_with_its_help`, `::test_a_sender_name_with_a_line_break_or_65_characters_is_refused_keeping_the_other_edits`, `test_smtp_mail_http.py::test_a_blank_sender_name_saved_sends_the_bare_address` |

### Maintenance task 20: every one-way staff action asks on a page from the server

Maintenance task 19 is accepted at `5386b90` (`docs/MAINT19-20261204.md`, "Acceptance"); on Jim's decision of
2026-12-04, `1.1.0-rc.3` is cut only at maintenance task 22's commit. On Jim's brief of 2026-12-04
(`docs/MAINT20-20261204.md`) and his decision the same day ("Apply the rule to all of them"), a staff action that cannot
be taken back asks first on a page the server draws, as Modules has since task 17, and never in a browser dialog; an
action that can be set back asks nothing. The question names the thing and says what is lost; its button posts the
action's own fields back with a fresh CSRF token, a fresh one-use intent where the action has one, and a new field,
`confirmed=1`; Cancel is a link back where the staff member was. A first press changes nothing, and works with scripts
off. Every address, op, form field, CSRF and intent token and flag check stays as it is; `confirmed` is the one new
field. Nothing in the database changes, so there is no upgrade step. The version stays `1.1.0-rc.3`. Each question is
listed in the evidence doc, section 2.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The staff actions that cannot be taken back | Account Delete, the Delete of Creatures, Masters, Weapons, Armor, Titles, Taunts, Mounts and the Drink Editor, and the Message of the day's Del asked in a browser dialog (`confirm()`; Resurrection, Phase 6 task 3 on: `data-rz-confirm`, `assets/ui/behaviors.js`). Lift ban, the Companions' Delete and Dag's Close and Clean up acted on the press (Resurrection, tasks 15 and 16: they asked in the browser). Grant New Day, Fix Broken Navs, Mark Email As Valid, a bio's Block, a clan description's Block and the Daily News' Del acted on the press (Resurrection, task 15: Allow sign-in without confirmation asked in the browser). Web maintenance is Resurrection's (Phase 6 task 5a): its new address and Turn off asked in the browser | Each asks first on a page from the server (`resurrection_staff_question()`): Delete (an account, with what is deleted and kept, as `docs/HOST-GUIDE.md`, section 7, says), Grant New Day, Fix Broken Navs, Allow sign-in without confirmation, Lift ban (naming the ban and how many accounts it matches), Block (a bio), Save & Block public description (a clan), Make a new address and Turn off web maintenance, Delete in Creatures, Masters, Weapons, Armor, Titles, Taunts, Mounts (naming the owners and their refund), Companions and the Drink Editor, the Message of the day's and the Daily News' Del, Dag's Close and Clean up. Only the answer acts; an answer without its CSRF token is refused (403), one with a spent intent too (409), and a `confirmed` value other than 1 (400) | A dialog the browser draws says nothing the server knows (what is lost, how many), can be turned off, and does not show with scripts off (Jim's rule of 2026-12-04) | `lib/admin_table.php` (`resurrection_staff_question()`; `resurrection_admin_post()` lost its question argument), the pages and handlers named in `docs/MAINT20-20261204.md`, section 2; `test_staff_questions_http.py`, `test_staff_shell_http.py::test_every_staff_page_reached_from_staff_home_renders_in_the_shell` |
| The staff actions that can be set back | Delete and ban (moderation) and a permanent ban (Post ban with no end) asked in a browser dialog; Petition Close acted on the press (Resurrection, task 15: it asked in the browser) | They ask nothing: a closed petition can be set back to any status, deleted comments can be restored for 180 days, and a ban can be lifted. Delete checked comments, Unblock, Turn on web maintenance, activate and deactivate ask nothing, as before | Only a one-way action asks (Jim's rule of 2026-12-04) | `lib/petition_admin.php`, `lib/commentary.php`, `lib/user/user_setupban.php`; `test_players_admin_http.py` |
| A clan hall on the moderation pages | Its comments and its deleted comments showed the section's key, "(clan-3)" | "(Clan hall: The Ember Order)", the clan's name as text (a name holding markup shows it); a clan deleted since, "(Clan hall of a clan that no longer exists (clan 3))" | The key named nothing a moderator could find | `lib/commentary.php` (`resurrection_comment_section_name()`), `moderate.php`; `test_staff_questions_http.py::test_moderation_names_each_clan_hall_by_its_clan` |
| Dag's Bounty Lists: the view and the order | The navigation's View All, View Open and View Closed Bounties, and a "Sorting" group of links each named for the direction it would switch to ("By Amount - Asc") | Controls on the page, as every staff list's: "Show:" All, Open or Closed bounties; "Order by:" the columns the list shows; "Direction:" Descending or Ascending. Each keeps the rest of the order; the addresses are 1.1.2's, so an old link still shows its list | One pattern for every staff list's choices (`docs/UI-DESIGN-SPEC.md`, "Staff screens") | `modules/dag/misc_functions.php` (`dag_bounty_view_control()`, `dag_bounty_order_controls()`); `test_staff_questions_http.py::test_dags_lists_view_and_order_are_controls_at_the_old_addresses`, `test_staff_shell_http.py` |
| Referring sites: the order | The navigation's Sort by Count, Sort by URL and Sort by Time, each switching its order's direction | One control on the page, "Order:", holding the six orders by name (most and fewest visits first, most and least recently seen first, by site and address, and Z to A), at the old addresses | The same | `referers.php`; `test_staff_questions_http.py::test_referring_sites_order_is_a_control_at_the_old_addresses`, `test_staff_shell_http.py` |
| Untranslated texts: the language | The language's code ("en"), and "en" for an account that never chose one (Resurrection, task 17) | Its name, as players choose it in Preferences (the `serverlanguages` setting): "English", and "English (the game's default)" for an account that never chose one; a code the list lacks shows as it is | A translator reads the language's name | `untranslated.php` (`resurrection_untranslated_language_name()`); `test_staff_questions_http.py::test_untranslated_texts_names_the_language` |
| The mount editor's Delete on a mount with owners | Asked in the browser, "There are 7 user(s) who own this mount, are you sure you wish to delete it?" | The question names the owners and their refund: "Each of its 7 owners loses it and gets its full price back: 1 gem and 100 gold to the bank." | Says what happens, in the server's words | `lib/mount_companion_editor.php`; `test_world_admin_http.py`, `test_web_application.py` |

### Maintenance task 21: the account editor in plain words, and a player's one-way actions ask on a page from the server

Maintenance task 20 is accepted at `cc15216` (`docs/MAINT20-20261204.md`, "Acceptance"). On Jim's brief of 2026-12-04
(`docs/MAINT21-20261204.md`) the account editor is put in plain words, with its stored values shown as text; a player's
own one-way actions ask on a page from the server, as the staff's do since task 20, and the browser question is gone;
and task 20's leftovers are done. Every address, op, form field name, CSRF and intent token and flag check stays as it
is, but for 1.1.2's `beta` field, which the editor no longer offers or takes, and the list Dag's Close now carries.
Nothing in the database changes, so there is no upgrade step. The version stays `1.1.0-rc.3`. The account editor's
fields, with their 1.1.2 labels, are listed in the evidence doc, section 2.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The account editor's tabs and labels | Eleven tabs (Account info, Basic user info, Stats, Specialty, Grave Fights, Gear, Special, Clan Info, Superuser Flags, Misc Info, Battle Info) and terse labels ("Character Name (Do NOT include ANY title information)", "Has user attacked in pvp?", "Last Badguy") | Ten tabs in plain words: Account, Character, Stats (with Specialty, a tab of one field, beside Race), While dead, Gold and gear, Daily and personal, Clan, Staff flags, Records and stored values, Companions and fight. Each label is plain words, with one line of help under it where the field is not plain, each checked against what the code does | A staff member should not need the code to know what a field does (Jim's brief) | `lib/user_editor.php` (`resurrection_user_editor_layout()`, `resurrection_user_editor_label()`), `user.php`, `lib/showform.php` (help under the label); `test_account_editor_http.py` |
| Yes or no fields | A select, No then Yes | A Yes and a No to choose (`span.rz-yesno`, radios named by the label), posting the same 1 or 0 under the same name | One press, and both choices in sight | `lib/showform.php` (`bool,radio`); `test_account_editor_http.py` |
| The stored values | Allowed Navs, Dragon points spent, Buff List, Preferences, Donation buys, List of companions and Last Badguy were dumps of the decoded arrays ("array(2) { 'key' = 'value' }"), markup printed as HTML (Resurrection, Phase 3: escaped); a value that did not decode was its stored text | Each decoded by the game's own reader and shown as lines of text: "12 links", "Max hitpoints +5: 2 points", "Holy Shield: 3 rounds left", "language: en", "Grizzled Mercenary: 12 of 20 hitpoints", "Forest Troll, level 4 (forest fight)". A value that does not decode is "Unreadable (N bytes)", never its text; colour codes are taken out of names and markup shows as text. None is a field | The dumps showed the storage, not what it means; the stored text of a bad value is not for a page | `lib/account_stored_values.php` (new), `lib/showform.php` (`viewlist`), `lib/user/user_edit.php`; `test_account_editor_http.py::test_stored_values_show_decoded_read_only_and_markup_as_text` |
| Whether the address is confirmed | Not shown | A read-only line beside the address: "Confirmed: the player followed the link mailed to this address", "Not confirmed", "Not confirmed: the sign-up is waiting for the player to follow its confirmation mail" or "No address" (Resurrection, Phase 6 task 13c, made the confirmation) | The editor can change the address; it should say what that means | `lib/account_stored_values.php` (`resurrection_account_email_status()`) |
| Willing to participate in beta | A yes or no field on Misc Info, stored in `accounts.beta`; `common.php` copies it into `$beta` (with the `betaperplayer` setting), which no shipped code uses | Gone from the editor. The column stays; a save never writes it, and one that posts it is refused (400) | It did nothing | `user.php`, `lib/user_editor.php`; `test_account_editor_http.py::test_the_beta_field_is_gone_and_a_save_leaves_its_column` |
| Deleting one's own character (Preferences) | Asked in the browser, "Are you sure you wish to delete your character?" (Resurrection, Phase 6 task 3 on: `data-rz-confirm`) | Asks first on a page from the server, "Delete your character?", naming it and saying what is deleted, what is kept without the player and what is kept as it is, as the host guide's section 7 does; only the answer deletes | A dialog the browser draws says nothing of what is lost and does not show with scripts off (Jim's rule of 2026-12-04, now the whole game's) | `prefs.php`; `test_player_questions_http.py::test_deleting_your_own_character_asks_on_a_page_from_the_server` |
| A clan leader removing a member | Asked in the browser, "Are you sure you wish to remove this member from your clan?" | Asks first on a page from the server, "Remove this member from your clan?", naming the member and saying they must apply again to come back | The same | `lib/clan/clan_membership.php`; `test_player_questions_http.py::test_removing_a_member_from_your_clan_asks_on_a_page_from_the_server` |
| The browser question | `confirm()` in inline handlers (Resurrection, Phase 6 task 3: `data-rz-confirm`, `data-rz-confirm-when-zero` and `resurrection_confirm_attribute()`, read by `assets/ui/behaviors.js`) | Gone: nothing uses it, and no script of the game asks in the browser. A module that used `resurrection_confirm_attribute()` calls `resurrection_staff_question()` (`docs/MODULE-AUTHOR-GUIDE.md`) | Every one-way action asks on a page from the server | `assets/ui/behaviors.js`, `lib/output.php`, `lib/content_editor.php`; `test_ui_forms.py` |
| A clan's page title | "Clan Membership for Name &lt;Short&gt;" (the brackets escaped twice) | "Clan Membership for Name <Short>" | A title is text | `lib/clan/detail.php`; `test_player_questions_http.py` |
| A moderator's save of a clan's names | Said "Updating clan names" on every save | Only when a name changed | It said what did not happen | `lib/clan/detail.php`; `test_player_questions_http.py` |
| The moderation overview | Took the 25 newest comments, then hid the clan halls' and the petitions', so a page could list fewer | Leaves them out of its query, so a page lists its full 25, and says where they are: each clan hall's own page and each petition | The page and its count agree | `lib/commentary.php`, `moderate.php`; `test_player_questions_http.py::test_the_moderation_overview_lists_a_full_page_and_says_where_clan_comments_are` |
| Untranslated texts for an account that never chose a language | Looked up the empty language code, which no text has | Looks up the game's default language (`defaultlanguage`), the one the game plays and collects texts in for that account | On a game whose default is not English, such a translator saw nothing waiting | `untranslated.php`; `test_player_questions_http.py::test_untranslated_texts_reads_the_default_language_for_an_account_without_one` |
| Dag's Close: Cancel | (Resurrection, task 20: the question's Cancel went to Open bounties) | On All, Open or Closed bounties, the Close address carries the list and its order, and Cancel goes back to it; 1.1.2's address still asks and acts, and its Cancel goes to Open bounties | Cancel goes back where the staff member was | `modules/dag/misc_functions.php`; `test_player_questions_http.py::test_dags_close_question_goes_back_to_its_list_and_the_old_address_still_works` |

### Maintenance task 22: the About and License pages, and six small fixes

Maintenance task 21 is accepted at `8750686` (`docs/MAINT21-20261204.md`, "Acceptance"). On Jim's brief of 2026-12-04
(`docs/MAINT22-20261204.md`) the in-game About and License pages say what the game is now and who made it, keeping the
1.1.2 authors' text word for word; and six small fixes are made, four from task 21's "found, not changed" list (its
items 1, 3, 4 and 7) and two more the brief named (the page build time and the clan page's body). Every address, op,
form field name, CSRF and intent token and flag check stays as it is; the one new field is Step down's `confirmed`, the
answer to its question. Nothing in the database changes, so there is no upgrade step. The version stays `1.1.0-rc.3`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The About page (`about.php`) | The authors' text ("Legend of the Green Dragon, By Eric Stevens & JT Traub", MightyE's account of the game and its license, the credits, and the request that the about page's original text be preserved, "though they may be added to"), then the server's own section (the `impressum` setting) | Two sections come first: "About Resurrection" (what the game is now) and "Who made Resurrection" (Jim Lunsford's part, with a link to jimlunsford.com). Then a heading, "The original game, in its authors' words", and the authors' text and the server's section unchanged | The page should say what the game is now; the authors' text asks that it be kept and allows additions (Jim's decision of 2026-12-04) | `lib/about/about_default.php`; `test_about_pages_http.py::test_the_about_page_says_what_the_game_is_now_and_who_made_it_then_keeps_the_authors_text` |
| The License page (`about.php?op=license`) | MightyE's explanation of the CC BY-NC-SA 2.0 license and why it was chosen | "The licenses today" comes first: the code and text under CC BY-NC-SA 2.0 with the authors' terms in `LICENSE.txt`, Resurrection's changes under the same license, the art under CC BY-SA 4.0, the fonts under the SIL Open Font License 1.1, and what `LICENSE.txt` says a public server must do, in its words; links to `LICENSE.txt`, `NOTICE` and `assets/LICENSE` as they stand for this version (at its tag); and that the page is a summary, not legal advice. Then "The 1.1.2 authors' explanation", MightyE's text unchanged, as history | The licenses changed: the art and Resurrection's changes are not in 1.1.2's text (Jim's decision of 2026-12-04) | `lib/about/about_license.php`, `lib/source_link.php` (`RESURRECTION_LICENSE_FILES`); `test_about_pages_http.py::test_the_license_page_leads_with_the_licenses_today_then_keeps_mightyes_explanation`, `DocLinkTest.php::testTheLicenseFilesLinkAtThisVersionsTag` |
| A clan founder's Step down | Asked nothing: the founder became a leader at once | Asks first on a page from the server, "Step down as founder?", naming the founder, giving the new rank and saying whether another founder of the clan can make them founder again ("This cannot be undone" when they are the only one); only the answer steps down, and Cancel goes back to the membership list | Only a founder can make a member founder, so a clan's only founder who steps down can never be founder again: every action that cannot be undone asks on a page from the server (Jim's rule of 2026-12-04) | `lib/clan/clan_membership.php`; `test_player_questions_http.py::test_stepping_down_as_founder_asks_on_a_page_from_the_server`, `test_web_application.py::test_clan_rank_and_removal_authority_http` |
| A buff whose text holds a word in angle brackets, such as a name with `<b>` | Every buff field holding `<word>` ran as PHP (`eval()`); in a text, the parse error printed a PHP error and left the field empty | Such a text is kept as written and shown as that field is shown; the buff's numbers are worked out as before, and one debug log line a session names the buff and the fields. A number field the game cannot read is still refused where the buff is applied or read (Resurrection, Phase 3, `\Resurrection\Game\Expression`). Resurrection before this task: the text was refused and every page the player opened stopped while the buff lasted | A module's or staff member's text should not lock a player out of the game | `lib/buffs.php`; `test_buff_fields_http.py::test_a_buff_whose_name_holds_a_word_in_angle_brackets_no_longer_stops_a_page`, `ModuleCertificationTest.php::testABuffTextHoldingAWordInAngleBracketsKeepsItsTextAndTheBuffWorks` |
| The account editor's Staff flags help | "Superuser Permissions", with no help (Resurrection, task 15: two italic notes under it) | "Staff flags", with one line of help under it, as every other row has: the grant rule and what a flag marked * means | One pattern for every row | `lib/user_editor.php` (`resurrection_user_editor_flag_field()`); `test_account_editor_http.py::test_the_staff_flags_row_has_one_help_line_as_every_other_row` |
| The account editor's page build time | "Sum of page gen times", the stored seconds as a bare number (such as 52.389142036438) | "Page build time", in readable units ("52.4 seconds", "6 minutes 39 seconds"), as Stats shows its totals | Readable, as the staff pages' other times are | `lib/user/user_edit.php`, `lib/dhms.php` (`resurrection_readable_duration()`); `test_account_editor_http.py::test_the_page_build_time_shows_in_readable_units` |
| A clan's page, the membership line | `This is the current clan membership of Name < Short >` | `... of Name <Short>`, as the page's title writes it | One way to write the short name on one page | `lib/clan/detail.php`; `test_player_questions_http.py::test_the_clan_page_body_shows_the_short_name_in_its_brackets` |
| `index.php` with no query | Sent the visitor to `home.php?`; where the web server sets no query string (PHP's built-in server), PHP wrote a warning for the missing value | The same redirect, with no warning | A runtime warning on every such visit (found in maintenance task 21) | `index.php`; `test_anonymous_sessions_http.py::test_index_with_no_query_sends_the_visitor_home_and_logs_nothing` |

### Maintenance task 22b: the Debug output staff flag no longer stops pages

Maintenance task 22 is accepted at `e9faf7c` (`docs/MAINT22-20261204.md`, "Acceptance"). On Jim's brief of 2026-12-04
(`docs/MAINT22B-20261204.md`) the comment `modulehook()` writes for a staff member with the "Debug output" flag
(`SU_DEBUG_OUTPUT`) writes every value as text; it was task 22's "found, not changed" item 1. Which hooks run, what they
are given and what they return stay as they are. Nothing in the database changes, so there is no upgrade step. The
version stays `1.1.0-rc.3`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The comment on each module hook for a staff member with the Debug output flag (`modulehook()`) | Each argument that was not an array or an object went through `substr($val, 0, 25)` and `htmlentities()`; on the PHP of its day a null or `false` printed nothing and `true` printed `1`. The hook's name, an argument's key and the `only` module were written as they were | Each value is written by `resurrection_hook_comment_value()`: an array as `array(N)` and an object as `object(Class)`, as before; a null as `null`, a boolean as `true` or `false`; a number or a string as itself, cut to 25 characters and escaped as before. The hook's name, each key and the `only` module are escaped the same way, so no value can end the comment early (`-->` is written `--&gt;`) | PHP 8.1 and later refuse a null in `substr()`, and the game's error handler stops the page: Accounts and Bans (the `clanranks` hook's `clanid`), the bio of any character in no clan (`biotop`'s `clanname`) and a forest fight (`creatureencounter`'s `creaturewin`) answered 500 for anyone with the flag, so a staff member with it could not open Accounts to turn it off | `lib/modules.php`; `ModuleHookDebugCommentTest.php`, `test_debug_output_http.py` |

### Maintenance task 22c: a developer's event triggers start their events

Maintenance task 22b is accepted at `9499a4f` (`docs/MAINT22B-20261204.md`, "Acceptance"). On Jim's brief of 2026-12-04
(`docs/MAINT22C-20261205.md`) a developer's event triggers, task 22b's "found, not changed" item 1, start their events
again, and the trigger list's third header and the slow-event line in the debug output are fixed. `handle_event()`'s
checks, which events run and what each does stay as they are. Nothing in the database changes, so there is no upgrade
step. The version stays `1.1.0-rc.3`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| A developer's "Special event triggers" (`module_display_events()`), listed for a staff member with the Developer flag (`SU_DEVELOPER`) in the forest, the village, the gardens, the inn and the graveyard | Each event's name was a link, `<script>?eventhandler=module-<name>`, a GET, allowed under forced navigation; `handle_event()` started the event for any request carrying `eventhandler` from a staff member with the flag | Each is a form posting to the same address, allowed as before, with the session's form token (`resurrection_csrf_field()`) and the event's name on its button. `handle_event()`'s checks are unchanged: a POST, a valid token and the flag | Since the event security work of 2026-09-13 (`8ceeb3c`), `handle_event()` calls `resurrection_require_post()` before it starts an event, and the links stayed GETs, so every trigger answered 403 ("That action has expired. Nothing was changed."), in `1.0.0` too | `lib/modules.php`; `test_event_triggers_http.py` |
| A trigger for one of the seven secured forest events (`crazyaudrey`, `fairy`, `findgem`, `findgold`, `foilwench`, `glowingstream` and `goldmine`; `resurrection_secured_event()`) | The trigger ran the event's entrance; 1.1.2's events had no confirmation | The trigger shows the event's confirmation, "Continue this encounter?", as a GET of the forest does for a secured event, and spends nothing; its Continue runs the event with its action token, as in play (`resurrection_event_trigger()`, `lib/event_security.php`) | A trigger is now a POST, and a secured event's POST is its action, which needs the action token the confirmation issues: without this, each of the seven triggers answered 409 | `lib/events.php`, `lib/event_security.php`; `test_event_triggers_http.py` |
| The trigger list's third header | `<td>nchance</td>`: the word "nchance", though `$nchance` held the translated "Normalized Chance" | "Normalized Chance", translated as the other two headers are | 1.1.2's line left out the `$` | `lib/modules.php`; `test_event_triggers_http.py` |
| The slow-event line in the debug output, for a staff member with the Debug output flag (`SU_DEBUG_OUTPUT`) when an event takes a second or more (`handle_event()`) | `Slow Event (1.2s): $hookname - {$row['modulename']}`: neither variable exists in `handle_event()`, so on the PHP of its day the line named nothing | `Slow Event (1.2s): forest - <module>`: the place and the event's module, escaped | PHP 8 warns on an undefined variable, and the game's error handler stops the page on the warning: any event of a second or more answered 500 for a staff member with the flag. PHPStan's baseline loses its two entries for these variables | `lib/events.php`, `phpstan-baseline.neon`; `test_event_triggers_http.py` |

### Maintenance task 22d: debug lines read as text, and the trigger list

Maintenance task 22c is accepted at `a7f5775` (`docs/MAINT22C-20261205.md`, "Acceptance"). On Jim's brief of 2026-12-05
(`docs/MAINT22D-20261205.md`) task 22c's three "found, not changed" items are fixed before the `1.1.0-rc.3` cut: the
color and line codes in the debug output, the trigger list's rows and an inactive secured event in that list. Each
was read against 1.1.2's code at the tag. `handle_event()`'s checks and its refusal of an inactive secured event stay
exactly as they are, and nothing is escaped less than before. Nothing in the database changes, so there is no upgrade
step. The version stays `1.1.0-rc.3`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| A debug line (`debug()`, `lib/output.php`), shown to a staff member with the Debug output flag (`SU_DEBUG_OUTPUT`) | Written as given, in `<div class='debug'>`: a color or line code showed as its characters, so the dragon's four lines when you face it (`dragon.php`) ended in `` `0`n `` or `` `n ``, and markup a caller passed rendered. An array was written through `appoencode(dump_item(), true)` | Codes are written as `output()` writes them, by `appoencode()` with markup kept (`resurrection_debug_html()`): `` `n `` is a line break, a color a span, `` `b `` bold, `` `c `` centred, and whatever a line opens it closes. ` `` ` is one backtick, a lone backtick at the end stays, and `` `w `` stays those two characters, not the player's weapon. Markup a caller passes renders as before, and nothing is escaped that was not. An array is written as before | Task 22c found the codes showing (its slow-event line ends in `` `n ``). All 83 calls were read, 19 with codes; the task's record lists each and what it shows now | `lib/output.php`; `OutputDebugTest.php`, `test_debug_output_http.py`, `test_event_triggers_http.py` |
| The table lines a module's `synctable()` writes to the debug output (`lib/tabledescriptor.php`): the CREATE, each "Old: … New: …" and the ALTER | The SQL as written; 1.1.2's SQL left its names unquoted | The SQL as written, each backtick written as `&#0096;` (`prevent_colors()`), so it shows as a backtick and is not read as a code | Since `7b036ed` the SQL quotes its names in backticks (`db_identifier()`), and with codes read, `` `bounty` `` would start a code | `lib/tabledescriptor.php`; `OutputDebugTest.php` |
| `table_create_descriptor()` reading an existing table's column defaults (`lib/tabledescriptor.php`) | `trim($row['Default'])`; `DESCRIBE` gives NULL for a column with no default, and the PHP of its day trimmed it to "" | `trim((string)$row['Default'])`, the same result | PHP 8.1 deprecates `trim(null)`, and the game's error handler stops on it: `synctable()` stopped on any existing table holding such a column. A runtime defect, found by the new test | `lib/tabledescriptor.php`; `OutputDebugTest.php` |
| The debug line of a preferences save, "Setting <name> to <value>" (`prefs.php`) | The posted name and value written into the line as they came: a `<` typed in a value was read as markup | Both written as text: `htmlspecialchars()`, then `prevent_colors()` for each backtick | The value is what the player typed; with codes now read, its backticks would be read as codes too. The line shows what was typed | `prefs.php`; `test_debug_output_http.py` |
| A developer's trigger list (`module_display_events()`), each row's cells | 1.1.2's skins set no vertical alignment, so the browser set each cell in the middle of its row | Each row's cells sit in the middle, beside the event's button: the table carries `rz-event-triggers` (`resurrection_presentation()`), whose cells have `vertical-align: middle` | The game's stylesheet aligns table cells to the top since Phase 5, and since task 22c each name is a 44px button, so the chances sat at the top of each row, about 15px above the button's middle (task 22c's found item 3), in all five places | `lib/modules.php`, `lib/output.php`, `assets/ui/resurrection.css`; `test_event_triggers_http.py`, `test_ui_forms.py`, `tests/browser/event_triggers.py` (a local check) |
| An inactive secured event in the trigger list, listed for a staff member with the Developer flag who also has Manage modules (`SU_MANAGE_MODULES`) | Every developer's list held the inactive events, each a link that ran it; 1.1.2 had no secured events | Its name with "Turned off" (translated) and no button. Its address stays allowed, and a POST that names it still gets `handle_event()`'s refusal, 403 "Event unavailable.", unchanged. An inactive event that is not secured keeps its button and starts as before | Since Phase 6 task 27 `handle_event()` refuses an inactive secured event, so its button led only to that refusal (task 22c's found item 1) | `lib/modules.php`; `test_event_triggers_http.py` |

### Maintenance task 22e: every turned-off event in the trigger list, its chances, `synctable()`, debug lists

Maintenance task 22d is accepted at `73df037` (`docs/MAINT22D-20261205.md`, "Acceptance"). On Jim's brief of 2026-12-05
(`docs/MAINT22E-20261205.md`) task 22d's four "found, not changed" items are fixed before the `1.1.0-rc.3` cut: every
turned-off event in a developer's trigger list, the list's Normalized Chance, `synctable()`'s needless changes and a
debug list's markup. Each was read against 1.1.2's code at the tag. `handle_event()` only refuses more: its checks run
as before, and then a trigger that names a turned-off event is refused. 1.1.2's way to run an inactive event from its
trigger goes; to test an event, a developer turns its module on (Jim's decision of 2026-12-05). Nothing is escaped less
than before. Nothing in the database changes, so there is no upgrade step. The version stays `1.1.0-rc.3`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| An inactive event in a developer's trigger list (`module_display_events()`), listed for a staff member with the Developer flag who also has Manage modules (`SU_MANAGE_MODULES`) | Every developer's list held the inactive events (`module_collect_events($eventtype, true)`), each a link that started it | Every inactive event, secured or not, shows its name with "Turned off" (translated) and no button, as a secured one has since task 22d. Its address stays allowed, so a POST that names it gets `handle_event()`'s refusal (below) | Task 22d's found item 4: an inactive event that is not secured (`darkhorse`) started from its button, and only its first page ran (below) | `lib/modules.php`; `test_event_triggers_http.py` |
| A developer's trigger that names an inactive event (`handle_event()`, `lib/events.php`) | Any developer's `eventhandler` set `$allowinactive`, and `module_do_event()` loaded the inactive module (`injectmodule($module, true)`) and ran its event's first page; the event's next link came without `eventhandler`, so the module was not loaded and the page showed "Something Special!" with nothing under it | After the checks that run first, unchanged (a POST, a valid form token, the Developer flag), refused: 403 "Event unavailable.", with the way out a turned-off secured event gets (`villagenav()`), and nothing spent. `module_do_event()` is called without `$allowinactive`, so a trigger starts only an active module's event | The trigger could not test an inactive event: only its first page ran. Since 2026-09-13 (`899cf0b`) `injectmodule()` loads an inactive module only for staff who manage modules, so the half-working path was theirs alone. Jim's decision of 2026-12-05: it goes, and a developer turns the module on to test its event | `lib/events.php`; `test_event_triggers_http.py` |
| The trigger list's Normalized Chance | `normchance` from the list itself, worked out over every listed event, the inactive ones included: in a forest of eight events at 100 with two turned off, each read 12.5 | Each active event's chance in the game's own draw: `module_collect_events($eventtype)` without inactive modules, the list `module_events()` draws from, 16.667 each in that forest. A turned-off event's reads "-". The Raw Chance is unchanged | Task 22d's found item 2: the list showed chances the game never gives | `lib/modules.php`; `test_event_triggers_http.py` |
| `synctable()`'s comparison of an existing table with its descriptor (`lib/tabledescriptor.php`) | `table_create_descriptor()` read `DESCRIBE`'s Null column as `if ($row['Null'])`, and "NO" is true, so every column read as nullable; a default was kept as `DESCRIBE` writes it, an empty one dropped, and for a text column that is quoted (MariaDB) or an expression (`_utf8mb4\'it\\\'s\'`, MySQL 8.4); the two lines of SQL were then compared as text. So every NOT NULL column, every column with an empty default, every text column with a default, a `decimal` default (`0.00` for `0`) and on MySQL 8.4 every integer declared with a width (it reports `int`, not `int(11)`) differed on every call, and each was altered to the definition it already had; a NOT NULL `enum` a module made with capitals in its own SQL was altered to its values in lower case, and a stored `Mage` became `mage` | `DESCRIBE`'s Null column is read as "YES" or "NO"; a default as the server stores it, unquoted (`descriptor_reported_default()`); and each column is compared field by field (`descriptor_matches()`): the type without case, an `enum`'s or `set`'s values too (the game writes them in lower case, 1.1.2's `descriptor_sanitize_type()`, so a table a module made with capitals is not changed for their case alone), an integer's display width only where both sides give one, a number's default as a number, an `enum`'s or `set`'s default without case, the rest exactly. Keys are compared as before. On MariaDB 10.11, MariaDB 11.4 and MySQL 8.4, a second call on a table it just made or changed runs no ALTER, and a real difference is still applied | Task 22d's found item 1: each call altered columns of a live table for nothing (15 changes on MariaDB, 16 on MySQL 8.4 for the task's probe table). No shipped code calls it, but `docs/MODULE-AUTHOR-GUIDE.md` tells module authors to | `lib/tabledescriptor.php`; `SyncTableTest.php` |
| `synctable()`'s ALTER statement | `ALTER TABLE $tablename`, its `CHANGE`, `DROP` and `DROP KEY` naming each column and key as written | Each name in backticks (`db_identifier()`), as the CREATE has written them since `7b036ed` | A runtime defect, found by the new test: a column named with a word the server reserves (`order`; `rank` on MySQL 8.4) could be created but not changed or dropped, as the ALTER failed | `lib/tabledescriptor.php`, `docs/RESCAN-TASK3-20261023.md`; `SyncTableTest.php`, `OutputDebugTest.php` |
| A debug list of values (`debug()` with an array, `lib/output.php`) | `appoencode(dump_item($text), true)`: a value's color or `` `c `` stayed open past its line, and `appoencode()`'s record of the page's open codes moved | The lines `dump_item()` writes, each key and value written as a debug text is since task 22d (`resurrection_debug_dump()`, `resurrection_debug_html()`): a value's markup is closed inside it, so the list keeps its indented shape, `` `w `` stays two characters, and nothing is escaped that was not | Task 22d's found item 3: the path could leave a span open | `lib/output.php`; `OutputDebugTest.php` |

### Maintenance task 22f: the trigger list with the data cache on, and `enum` and `set` values

Maintenance task 22e is not accepted at `19f355c` (`docs/MAINT22E-20261205.md`, "CI result"): its new test's own helper
read PHP's messages as its data in CI. On Jim's brief of 2026-12-05 (`docs/MAINT22F-20261205.md`) that failure and task
22e's two "found, not changed" items are fixed before the `1.1.0-rc.3` cut (Jim's rule: known bugs are fixed before
`1.1.0`): the trigger list with the data cache on, and an `enum`'s or a `set`'s values in lower case. Each was read
against 1.1.2's code at the tag. The test fix changes no game code; it is in the task's record. Nothing is escaped less
than before. Nothing in the game's own tables changes, so there is no upgrade step. The version stays `1.1.0-rc.3`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| A place's event rows in the 1.1.2 data cache (`module_collect_events()`, `lib/modules.php`), with the cache on (`$DB_USEDATACACHE` in the configuration file) | `db_query_cached($sql, "event-".$type)`, one entry whether or not inactive modules were asked for: the game's draw (active modules) and a developer's trigger list (inactive modules too, for staff who manage modules) read and wrote it for 15 minutes, whichever ran first. After a player's draw the list held only the active events, so it listed no turned-off event until the entry ran out; after the list, the draw's rows held the inactive modules' events, which `injectmodule()` then skipped. A new event hook (`module_addeventhook()`) cleared the entry | Two entries, named by `resurrection_event_cache_name()`: the draw's `event-<place>`, as 1.1.2 named it, active modules only, and the list's `eventlist-<place>`, inactive ones too (another prefix, not a suffix, so no place's name makes one the other's). A new event hook clears both, and so does a module's lifecycle, turned on or off, installed or uninstalled (`resurrection_invalidate_module_runtime()`, which has cleared the draw's since Phase 3). With the cache on, the list shows every event, the turned-off ones marked, and the draw's entry holds only active events, whichever runs first | Task 22e's found item 1: after a player's draw the list left out the turned-off events. The draw was right either way. The host checklist still says to keep the cache off | `lib/modules.php`; `test_event_triggers_http.py`, `ModuleEventCacheTest.php` |
| An `enum` or `set` column's values in the table code (`descriptor_sanitize_type()`, `lib/tabledescriptor.php`), through `table_create_from_descriptor()`, `table_create_descriptor()` and `synctable()` | `strtolower($type)` lowered the whole type, its quoted values too: `enum('Warrior','Mage')` was made as `enum('warrior','mage')`, and a value stored as `Mage` read back as `mage` | Each word of the type in lower case and each quoted value as written (`descriptor_lower_outside_quotes()`). `synctable()` compares the type exactly, so the values with their case (since task 22e they were compared without it); a default is still compared without case, as the server stores the member it matches. On MariaDB 10.11, MariaDB 11.4 and MySQL 8.4 the values keep their case through create, describe and sync, a second call runs no ALTER, and a stored `Mage` reads back `Mage`. A table made in lower case before this task is changed once to the descriptor's values, and the server reads each stored value as the member it matches (`mage` becomes `Mage`) | Task 22e's found item 2: a module author who wrote capitals got lower case back. No table the game or a module shipped with it makes has such a column; module authors use `synctable()` (`docs/MODULE-AUTHOR-GUIDE.md`) | `lib/tabledescriptor.php`, `docs/MODULE-AUTHOR-GUIDE.md`; `SyncTableTest.php` |

### Maintenance task 23: the `1.1.0` version commit, and the lift of the public hosting restriction

Maintenance task 22f is accepted at `29161f1` (Modern core 47536621823, all 21 jobs; Baseline integrity 47536621839),
and with it task 22e. `1.1.0-rc.3` was cut there on 2026-12-05 (release cut run 47540290037) and passed Jim's server
test (`docs/MAINT22F-20261205.md`, "Acceptance and the 1.1.0-rc.3 cut"). On Jim's decisions of 2026-12-04 and
2026-12-05, the version commit sets the version to `1.1.0` (`src/Version.php`, `project.json` with `phase` `released`,
`docs/VERSIONING.md`), so the footer and the home page show "Version: Resurrection 1.1.0, based on LoGD 1.1.2
Dragonprime Edition", and the links the game prints to the host guide point at the `v1.1.0` tag. Its notes are
`docs/RELEASE-NOTES-1.1.0.md`, finished and dated, and its tag message is in `docs/RC-CUT-CHECKLIST.md`, section 3. The
same commit lifts the public hosting restriction, in Jim's words. An unused function, `resurrection_content_delete_form()`
(`lib/content_editor.php`), which nothing has called since maintenance task 20, is removed. No game behavior changes; no
stored row changes, so no upgrade step (`docs/MAINT23-1.1.0-VERSION-20261205.md`).

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The public hosting status | None: 1.1.2 made no such statement | Until this commit, in every living document, "Not certified for public game hosting" with "no independent security review", and `project.json`'s `public_game_hosting_approved` `false` (since the foundation, 2026-09-13); a test build's `INSTALL.txt` said "it is not certified for public game hosting", and a release's said nothing (the gap list's D6). Now, word for word wherever the status is stated (the README, `SECURITY.md`, the security record, the roadmap, the host guide, the local install guide, the cut checklist, the `1.1.0` notes, the documents' index, `CLAUDE.md`, the package's `INSTALL.txt` for a release and a test build alike, and `1.1.0`'s tag message): **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the public. **No independent security review** has been done. `public_game_hosting_approved` is `true` from `1.1.0`, and `scripts/validate-project.py` holds it there; `commercial_use_approved` stays `false`. The Phase 6 row "The host guide's hosting note" (Jim's decision of 2026-11-13) stays as it was written | Jim's decision of 2026-12-05: every project gate is met, and he approves public hosting as the maintainer, as of `1.1.0`; the independent review stays undone (J2), and the license stays noncommercial | `project.json`, `scripts/validate-project.py`, `scripts/build-release-package.py`, `docs/package/INSTALL.txt`; `test_public_hosting_lists.py`, `test_release_package.py`, `test_project_documents.py`; `docs/MAINT23-1.1.0-VERSION-20261205.md` |

What stands between `main` and the `v1.1.0` tag now: this commit's CI acceptance; then Jim runs the release cut workflow,
which makes the tag, the package and the full GitHub release marked Latest (`docs/RC-CUT-CHECKLIST.md`, sections 2 to 5).

### Maintenance task 23b: the status wording without Markdown in the plain-text places

Maintenance task 23 is accepted at `075fb1b` (Modern core 47562262049, all 21 jobs; Baseline integrity 47562262147;
`docs/MAINT23-1.1.0-VERSION-20261205.md`, "Acceptance"). On Jim's brief of 2026-12-05 (`docs/MAINT23B-20261205.md`), the
two plain-text places that state the public hosting status, where Markdown is not rendered, carry Jim's words without
their asterisks, before the `1.1.0` cut, since a tag message is permanent once cut; `1.1.0` is cut at this commit, not
at `075fb1b`. The tap-target rule's selector that matched nothing is removed. No game behavior changes; no stored row
changes, so no upgrade step. The version stays `1.1.0`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The public hosting status in the plain-text places | None: 1.1.2 made no such statement | At maintenance task 23's commit, the package's `INSTALL.txt` and `1.1.0`'s tag message carried the wording with its two pairs of `**`, which a reader of plain text sees as they are. Now the same words in the same order with no Markdown: "Public hosting: approved by the maintainer as of 1.1.0. Every project gate is met (docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the public. No independent security review has been done." Every Markdown place keeps the bold | Jim's brief for maintenance task 23b: task 23's brief gave the wording with Markdown bold and asked for it word for word wherever the status is stated (task 23's "found, not changed" item 4) | `docs/package/INSTALL.txt`, `docs/RC-CUT-CHECKLIST.md`; `test_public_hosting_lists.py`, `test_release_package.py` |
| The phone tap-target rule's selectors (`assets/ui/resurrection.css`) | None: 1.1.2 had no such rule | `.rz-content button.rz-tap-phone` is no longer among them: maintenance task 23 removed the delete form that was the one code to put the class on a button, so it matched nothing. The links that carry the class (`user.php`'s Edit, Ban and Log) keep their rule; no page changes, only the stylesheet's version in its address | Task 23's "found, not changed" item 1 | `assets/ui/resurrection.css`; `test_ui_forms.py` |

What stands between `main` and the `v1.1.0` tag now: this commit's CI acceptance; then Jim runs the release cut workflow,
which makes the tag, the package and the full GitHub release marked Latest (`docs/RC-CUT-CHECKLIST.md`, sections 2 to 5).

### Maintenance task 24: after the `v1.1.0` tag

Maintenance task 23b is accepted at `91b7b3d` (Modern core 47572342057, all 21 jobs; Baseline integrity 47572342113;
`docs/MAINT23B-20261205.md`, "Acceptance"), and Jim cut `1.1.0` there on 2026-12-05 (release cut run 47575140154): the
tag `v1.1.0` and the full GitHub release marked Latest (`docs/MAINT23-1.1.0-VERSION-20261205.md`, "Acceptance and the
1.1.0 cut"). The first commit after the tag sets the version to `1.1.1-dev` (`docs/VERSIONING.md`), so the footer and
the home page show "Version: Resurrection 1.1.1-dev, based on LoGD 1.1.2 Dragonprime Edition", and the pages link the
documents at `main`, as every `-dev` version does (`Version::docRef()`). The project takes bug fixes and only the tasks
Jim names. No game behavior changes; no stored row changes, so no upgrade step (`docs/MAINT24-20261205.md`).

### Maintenance task 175: the Villages module declares its fight type's shape and its upload folders (this modified version)

- **Old behavior:** the game's code read a stored fight in the forest's shape under two types, `forest` and `travel`, so the
  Villages module's road fight was named in `src/Game/ForestCombatState.php` and in the specialty forms
  (`lib/specialty_combat.php`); a specialty form asked for any other type was read as a forest fight. The folders of the
  pictures staff upload (`assets/uploads/<kind>/`) were any name of lower-case words joined by hyphens, and the game named the
  Villages module's two, `villages-monster` and `villages-village`, in its comments and guides as its own.
- **New behavior:** the forest's fight schema reads `forest` and the type of any module that is on and declares it in
  `fight_types` (the Villages module declares `travel`), and a type nobody declares is refused: the specialty form is then
  unavailable. The game keeps, finds and serves pictures only in `creature`, `master` and `mount` and in the folders a module
  that is on declares in the new `upload_kinds`, each the module's own name, a hyphen and one word of lower-case letters and
  digits (`villages-monster`, `villages-village`). The Villages module is 1.9.0. With the Villages module on, the road, its
  fights and its pictures work as before; with it off its two picture folders are not served until it is switched on again,
  and the files stay. There is no upgrade step.
- **Why:** issue #281 (2027-01-02), part 4d of the rule that the core must not depend on any module
  (`docs/MAINT175-20270102.md`).

### Maintenance task 174: Human is the game's own race, and the other races are true modules (this modified version)

- **Old behavior:** Human was the bundled module `racehuman`, and the game's code named all four race modules: a fixed list
  of bundled races protected their names, Gadriel the Elven Ranger's lines for an Elf were written in
  `lib/training_combat.php`, the race helper (`lib/race_helper.php`) made each race village and its home through the Villages
  module, and the page of a village scene asked whether the Villages module was on. A race module that was switched off
  left its players with their race and the race page did not ask again, and uninstalling a race module reset every player of
  that race to no race without a word.
- **New behavior:** Human is the game's own (`lib/race_human.php`). It is always on offer, cannot be switched off or
  uninstalled, and the extra forest fights it gives and the chance that it dies in the gold mine are two game settings,
  `humanforestbonus` (1 to 3, 2) and `humanminedeathchance` (0 to 100, 90). The Villages module holds Romar, Bertold's
  Bestiary, their art and the setting "Name for the human village". The Elf, the Dwarf and the Troll are true modules: the
  core names none of them, the Villages module reads their `<module>_race()` description to register their villages
  (`modules/villages/races.php`), and Gadriel's lines are the Elf module's `master_texts` declaration. A player whose race
  module is switched off or uninstalled is asked to choose another race at their next new day and told "Your race, X, is no
  longer in this land.", or made Human with the 1.1.2 "No Races Installed" page when it is the only race left. The module
  manager's uninstall question says this, and uninstalling a race module no longer resets its players. The game fires two
  new hooks, `corerace-village` and `race-chosen`. The Human's new-day line now comes after the Dark Arts and Thieving Skills
  line, a module's race name is no longer protected for the Elf, the Dwarf and the Troll (the first module by name keeps a
  name), and the Elf's lines from Gadriel need the Elf module on. A 1.1.2 module that requires `racehuman` no longer installs.
  Upgrade step `0032-human-race-core` carries an existing game's values over and uninstalls the module; a Human stays Human
  and stays in Romar. The settings' labels moved to the game's own translation namespace; the texts kept theirs.
- **Why:** issue #281 (2027-01-01), part 4c of the rule that the core must not depend on any module
  (`docs/MAINT174-20270101.md`).

### Maintenance task 173: Dag's bounty table and the Villages module's road are the modules' own (this modified version)

- **Old behavior:** the game's code named two bundled modules in places of its own. A game reset emptied the table
  `bounty` from a list in `lib/game_reset.php`, and the Reset game page said it emptied "Dag's bounties". A stored fight
  of the type `travel` that a player had walked away from was cleared from a list in `lib/module_fights.php`, and a secured
  forest event could run under the Villages module's travel page because `lib/event_security.php` held that address's exact
  shape. The Modules page's Uninstall question worded what Dag's and the Villages module's own steps do in
  `lib/module_manager.php`.
- **New behavior:** each module says it itself. Dag declares the table a reset empties (`reset_tables`); the Villages module
  declares the fight type it leaves behind (`fight_types`) and the event type it runs on its own page (`event_links`, with
  `villages_eventlink()` holding the address shape); and each defines `<module>_uninstalllosses()`, the lines of the
  Uninstall question. The game checks every declaration. It never accepts a table of its own or a fight type it uses itself,
  asks a module only about an address of the module's own page, and takes nothing but `true` for a yes. The Reset game
  page names the modules that declare a table, where it named Dag. Uninstalling the Villages module clears the road fights
  players have stored, which the game's own list used to do whether or not the module was installed. A third-party module can use the
  same declarations. For a game with both modules, a reset, the clearing of a left fight, the travel events and the
  Uninstall question play and read as before; the one difference is that the travel address carries a secured event only
  while the Villages module is on. There is no upgrade step.
- **Why:** issue #281 (2027-01-01), part 4b of the rule that the core must not depend on any module
  (`docs/MAINT173-20270101.md`).

### Maintenance task 172: the New Day link works again for staff with Infinite Days (this modified version)

- **Old behavior:** a staff account with the Infinite Days flag saw the New Day link on the game's pages, but on a game day
  it had already begun the link led to "Your normal New Day is already complete for this game day." and nothing else. In 1.1.2
  `newday.php` reset the day on every visit, which is what the flag was for, and the once-a-day guard added since had no
  exception for it.
- **New behavior:** an account with the flag is always offered the Begin New Day form, so each click begins a fresh day on
  the same game day: turns restored, the day's resets run, the character a day older. The form's action token and the
  checks on the account's state still apply. Everyone without the flag is told the day is done, as before.
- **Differences a host can notice:** only staff with Infinite Days can begin more than one normal new day in a game day.
  No upgrade step is needed.
- **Why:** issue #285 (2026-12-31), an inherited 1.1.2 behavior the once-a-day rule had taken away
  (`docs/MAINT172-20261231.md`).

### Maintenance task 171: Mystical Powers is the game's own, and the other specialties are true modules (this modified version)

- **Old behavior:** the three specialties were three bundled modules, but the game's own code knew them. A fresh game
  offered `specialtymysticpower` like the others, and a host could switch it off or uninstall it. `src/Game/SpecialtyBuffState.php`
  held the exact shape of every specialty's buffs, `src/Game/SkeletonCompanionState.php` the Dark Arts skeleton, and
  `CompanionState` named the skeleton warrior. The new day, the choice page, the bartender and the combat forms read the
  list of specialty modules and their codes. Uninstalling a specialty module reset the specialty of every player who had
  it, so they chose again at their next new day (1.1.2 did this too).
- **New behavior:** Mystical Powers (`MP`) is part of the game (`lib/specialty_mystic.php`): the default, always offered,
  with its skill and uses kept in the account columns `mysticskill` and `mysticuses`, and the specialty hooks answered from
  inside `modulehook()`. Dark Arts and Thieving Skills stay bundled modules and are true ones. Each declares its specialty
  (`specialty`: code, name, the skills by level) and the buffs and companions it writes (`exact_buffs`, and the new
  `exact_companions`), and keeps its own buff and companion classes in `modules/`. The game lists, names and runs the
  specialties from those declarations and names none of the two modules. A player whose specialty module is off or gone
  is offered no skills for it in combat and is asked to choose another at their next new day, which says which specialty is
  no longer taught; with only Mystical Powers left, the one Continue makes them a student of it. 1.1.2 asked again only
  after an uninstall, whose step cleared the specialty; a module switched off left its players with a specialty they could
  not use. A module's uninstall no longer clears the players' specialty, since the new day sees to it.
- **Upgrade:** step `0031-mystical-powers-core` adds the two columns, carries each account's `skill` and `uses` of the module
  over (a plain whole number only; anything else stays 0), and uninstalls the module with its settings, preferences and
  hooks. A fresh install holds the same columns and no module row.
- **Differences a host can notice:** Mystical Powers cannot be switched off, and a host that had it off gets it back. With it
  the only specialty on offer, the new day shows the 1.1.2 page "No Specialties Installed" with its one Continue where it
  showed one button. A Dark Arts or Thieving Skills buff whose module is not installed (or whose id the module does not
  declare), and a skeleton warrior whose module is gone, are read by the buff vocabulary instead of an exact shape; with the
  module installed, on or off, they are checked as before, except that a Dark Arts or Thieving Skills buff that fails its
  check is answered by the page load with a 400, as the potion's is, where the specialty's action answered a 409. The staff account editor shows the two columns on its Stats tab, where 1.1.2 showed the two preferences under Module settings, and refuses a number over 999999999.
- **Why:** issue #281 (2026-12-31), part 4a of the rule that the core must not depend on any module: Mystical Powers is the
  default specialty and so the game's own, and a specialty module that is not there must not trap its players
  (`docs/MAINT171-20261231.md`).

### Maintenance task 170: the tavern, its games and the potion shop leave the core (this modified version)

- **Old behavior:** the game's own folders held code that existed only for five bundled modules. `lib/darkhorse_entry.php`
  and `lib/darkhorse_game.php` and the state classes `DarkHorseState`, `DiceGame`, `StonesState`, `StonesGame` and
  `FiveSixGame` in `src/Game/` were the Dark Horse Tavern's and its games'; `TransmutationState` in `src/Game/` was Cedrik's
  Potions' buff. The core also knew the tavern's stored chance by name and called the tavern's function for it, and the
  buff list's schema named the potion buff `transmute` and checked it by an exact shape in five core files.
- **New behavior:** all of it is in the modules' own files (`modules/darkhorse/`, `modules/game_dice/`,
  `modules/game_stones/`, `modules/game_fivesix/`, `modules/cedrikspotions/`), so the game runs with any of the five
  uninstalled, installed but off, or on. A module answers `<module>_eventchance($stored)` for a chance of its own, and
  declares the buff ids whose exact shape it checks in a new key, `exact_buffs`, answering `<module>_exactbuff()`. A
  game's page answers a framed 404 where the tavern's files are missing. What a player sees and plays is the same: the
  same texts, odds, links, action tokens and refusals.
- **Differences a host can notice:** a stored buff a module refuses is answered `400 Invalid stored buff state. No game
  action was completed.` (it said `Invalid stored potion state.`); with the potion shop uninstalled, a player's old
  Transmutation Sickness is read by the buff vocabulary like any other buff, not by its exact shape. The tavern resumed on
  another page, such as the village, now runs on the forest's address: its games had refused with `Game unavailable.`
  there, where 1.1.2 let them run on any page. Five Sixes again answers a player who has played their fill for the day,
  or cannot pay, in the old man's words from 1.1.2 on the game's page, where it had refused both with `Invalid or
  unavailable roll.`. No upgrade step is needed, because nothing installed changes.
- **Why:** issue #281 (2026-12-31), part 3 of the owner's rule that the core must not depend on any module
  (`docs/MAINT170-20261231.md`).

### Maintenance task 169: the core names no module; each module declares its part (this modified version)

- **Old behavior:** nine places in the game's own code held a list of bundled modules by name. `lib/event_security.php`
  listed the seven secured forest events and, for each, the choices it offers, and called the gold mine's authority
  directly. `src/Ui/Art.php` listed the modules' scenes, variants, editor pages, encounter scene, race villages, retitled
  race places and the English names of the scenes. `lib/typed_editor.php` listed the settings of four modules that must stay
  in order and held Cedrik's Potions' two other rules. `lib/newday_daily.php` named the three specialties' skill and uses,
  the drinks' drunkenness and the Human's bonus as numbers to check. `lib/game_reset.php` named the two drink preferences
  a reset keeps. So the core depended on modules, which are meant to be removable.
- **New behavior:** a module declares each of these in the array its `_getmoduleinfo()` returns: `secured_event`,
  `setting_rules`, `newday_integers`, `keep_prefs` and `art`. The game reads them and checks them first (types, allowed
  characters, limits, a rule that names a setting the module lacks is dropped), so a third-party module cannot weaken a core
  guard. A secured event whose declaration is present but wrong is still secured, with no choices. A module that is not
  installed adds nothing; one that is installed but off still keeps its event secured, its settings rules and its
  preferences through a reset, and adds art and number checks only while it is on. The bundled modules declare exactly what
  the lists held, so a player sees and plays the same game. The documents for module authors have a new section, "What a
  module declares to the game".
- **Differences a host can notice:** a developer's or a player's pending event of a module that is no longer installed was
  refused with a 403 and is now dropped like any other event that cannot run; the refusal of a choice made on a state
  that cannot be read says "Invalid event state." where it said "Invalid mine state."; the new day no longer refuses a player over a bad stored
  number of a module that is off (it ran its check for every module that was installed); and the Glowing Stream module no
  longer writes a stray line to the debug log each time its file is loaded (a leftover `debug()` call at the top of the
  file). No upgrade step is needed, because nothing installed changes: the declarations are read from the module files.
- **Why:** issue #281 (2026-12-30), part 2 of the owner's rule that the core must not depend on any module
  (`docs/MAINT169-20261230.md`).

### Maintenance task 168: Seth's songs and the lovers are part of the inn (this modified version)

- **Old behavior:** Seth the Bard's Songs (`sethsong`) and Violet and Seth Lovers (`lovers`) were two of the bundled
  modules, 26 with `contracts` and `villages`. Their pages were `runmodule.php?module=sethsong` and
  `runmodule.php?module=lovers&op=flirt|chat`, their nine song settings were module settings, their two daily flags
  (the songs heard today, the visit with the partner) were module preferences, and a host could switch either module off
  on the Modules page, which left the inn without a bard to listen to and without anyone to flirt with, although the inn's
  own text and the partner a player picks (`lib/partner.php`) always name Seth and Violet.
- **New behavior:** the two are the inn's own and are no longer modules. The pages are `inn.php?op=bard` (Listen to the
  bard), `inn.php?op=flirt` (flirt, marry, or visit a partner) and `inn.php?op=chat` (the chats and the gossip). The nine song
  settings are game settings in the inn's group of the Game Settings page, under "The bard's songs" (`bardvisits`,
  `bardhpgain`, `bardburphploss`, `bardstringhploss`, `bardmingold`, `bardmaxgold`, `bardgoldloss`, `bardmingems` and
  `bardmaxgems`, with the module's defaults), and the day's flags are the account columns `seenbard` and `seenlover`, reset
  at each new day as the module preferences were. The marriage's tax on a married player's charm at the new day is
  done by the new day itself. Every text, every number and every outcome is the module's, and the translations keep their
  `module-sethsong` and `module-lovers` namespaces. The two banners, `sethsong` and `violet` and `seth`, are chosen by
  the inn's `op` (`Art::INN_PARTNER_SCENES` replaces `Art::MODULE_PARTNER_SCENES`). The bundled set is 24 modules.
  The links stay under "Things to do" on the inn's page. Because they are not modules, the Villages module's list of
  modules to hide in a village no longer reaches them, and a game cannot switch them off.
- **Upgrade:** step `0030-inn-bard-and-lovers` adds the columns and the nine settings (a value the host chose in the
  module is carried over), copies each account's two preferences into the columns, and uninstalls both modules, with their
  settings, preferences and hooks. A fresh install holds the same rows.
- **Why:** issue #281 (2026-12-30): if the core depends on a module, it is not a module. The inn is the core's, so
  Seth and Violet are too (`docs/MAINT168-20261230.md`).

### Maintenance task 167: the suicidal search's surprise odds (this modified version)

- **Old behavior:** at the start of a fight with one foe, `lib/battle.php` decides who strikes first. Slumming, thrillseeking
  and searching suicidally were each meant to have odds of their own, but the check for the suicidal search sat inside a
  branch only slumming and thrillseeking could enter. A suicidal search kept the plain 50/50 coin flip, like an ordinary
  search. This is an inherited 1.1.2 slip, found while fixing #272.
- **New behavior:** a suicidal search gets thrillseeking's odds: the foe strikes first in two fights out of three. Slumming
  (one in three), the ordinary search (one in two) and every other fight are unchanged. A suicidal search is a little
  harder than before; no setting, no stored row, no upgrade step.
- **Why:** issue #279 (2026-12-30): the suicidal search never got its own surprise odds
  (`docs/MAINT167-20261230.md`).

### Maintenance task 166: the suicidal search's extra strength (this modified version)

- **Old behavior:** searching the forest suicidally multiplies each foe's attack, defense and health by 1.25 plus an extra
  amount that depends on the player's level. A misspelt variable (`$extrabuf`, the classic 1.1.2 typo) meant the extra
  amount was never added below level 14, so foes were 1.25 times as strong for levels 1 to 13 and 1.65 times from level 14.
- **New behavior:** the variable is spelt the same everywhere, so the multiplier is 1.5 for levels 1 to 7, 1.25 for levels
  8 to 13 and 1.65 from level 14, as the code meant. A suicidal search at levels 1 to 7 is harder than it was. Nothing else
  about the search changes: no setting, no stored row, no upgrade step.
- **Why:** issue #272 (2026-12-30): the extra strength was written for this search and never took effect
  (`docs/MAINT166-20261230.md`).

### Maintenance task 165: the wiki page generator (this modified version)

- **Old behavior:** the game's wiki pages (the forest creatures, the shops' stock, the masters) would have been typed by hand
  and left to drift from the data. The game had no tool for them.
- **New behavior:** `scripts/wiki/` reads a freshly installed game and writes those pages as wikitext, with their templates
  and the list of portraits to upload, into the ignored folder `wiki-build/`; `scripts/wiki/publish.php` sends them
  through the wiki bot when I run it. It is a tool for my own computer and is on the host guide's "Do not upload" list. Nothing in
  the game changes: no setting, no stored row, no upgrade step.
- **Why:** issue #266 (2026-12-29): the tables are too long to keep by hand (`docs/WIKI-GENERATOR.md`,
  `docs/MAINT165-20261229.md`).

### Maintenance task 164: the game's root folder (this modified version; breaking, 2.0.0)

- **Old behavior:** the game's top folder held 75 files: the pages a player opens, 23 staff pages
  (`user.php`, `superuser.php`, `configuration.php` and the rest), the two include files `common.php` and `battle.php`,
  a web installer page that only answered 403, and four icons. A page answered at its file name wherever it was linked
  from.
- **New behavior:** the staff pages answer at `staff/<name>.php`; the old addresses are gone, with no redirect. These
  top-folder files moved or were removed, and a host who uploads over an old folder deletes them:
  - moved into `staff/`: `armoreditor.php`, `badword.php`, `bios.php`, `companions.php`, `configuration.php`,
    `creatures.php`, `donators.php`, `gamelog.php`, `gamereset.php`, `masters.php`, `moderate.php`, `modules.php`,
    `mounts.php`, `referers.php`, `stats.php`, `superuser.php`, `taunt.php`, `titleedit.php`, `translatortool.php`,
    `untranslated.php`, `user.php`, `viewpetition.php` and `weaponeditor.php`;
  - moved into `lib/`: `common.php` and `battle.php`;
  - moved into `assets/brand/`: `favicon.png` and `favicon.svg` (`favicon.ico` and `apple-touch-icon.png` stay);
  - removed: `installer.php`.

  Every page now carries a `<base href>` for the game's folder, so links resolve the same from `staff/`. A module that
  links to a staff page uses `staff/<name>.php`, and one that includes the moved files uses `lib/common.php` or
  `lib/battle.php`. Hook names, `$SCRIPT_NAME`, `$REQUEST_URI`, translation namespaces and the keys of an account's
  allowed links keep the bare file name. Upgrade step 0029 clears the saved return pages that name a moved page and the
  kept last pages; the allowed links stay, as their keys did not change.
- **Why:** issue #102 (2026-12-29): a host looking at the top folder could not tell the pages a player opens from the
  staff tools and the files nothing requests (`docs/MAINT164-20261229.md`). This is a breaking change, so it ships in
  the major release.

### Maintenance task 163: scene banners for Violet, Seth and Seth's song (this modified version)

- **Old behavior:** the lovers module's pages (flirting and chatting with Violet or Seth) and Seth's song all showed the
  inn's banner, and the 49 scene banners in `assets/custom/scenes/` were in the look of the first batches.
- **New behavior:** Listen to Seth the Bard shows a banner of its own (`sethsong`), and so do the lovers' pages, which
  show the person the player is talking to: Violet behind the bar (`violet`) or Seth at his table (`seth`). A man flirts
  with Violet and chats with Seth, and a woman flirts with Seth and gossips with Violet. The choice follows the player's
  sex and what the page does, so a barmaid or bard renamed in the game's settings keeps the right banner, and any page
  of the module that is neither keeps the inn's. The 49 banners that were there are generated again with the same
  subjects in a softer painted look, under the same names. Three new files make 52 in all, and a game without one of them shows
  the scene the page showed before. No setting, no stored row and no upgrade step.
- **Why:** issue #261 (2026-12-29): each of the three inn pages should have a banner of its own, and the older banners
  should match the newer ones (`docs/MAINT163-20261229.md`).

### Maintenance task 162: the game's name (this modified version)

- **Old behavior:** the game called itself "Resurrection Enhanced": in the footer's version line, the update notice, the
  release titles and the SonarQube project, and "Legend of the Green Dragon: Resurrection Enhanced" in the header
  banner's alt text. The About page was headed "About Resurrection" and "Who made Resurrection", and the refusals and
  setup warnings that name the game said "Resurrection".
- **New behavior:** the game is "Legend of the Green Dragon: Enhanced" wherever a page, a document or a refusal names it, and "LoGD: Enhanced"
  where a short label is needed: the footer's version line ("Version: LoGD: Enhanced 2.0.0-dev", still linking the
  source), the update notice, the release titles and the SonarQube project name. The About page is headed "About Legend of the Green Dragon: Enhanced"
  and "Who made Legend of the Green Dragon: Enhanced", and the second now says first that Dragonsys maintains the game as a modified version of
  Resurrection, before Jim Lunsford's account of his work. The popup footer's line reads "LoGD: Enhanced, based on Resurrection
  by Phoenix 2:33 LLC and Jim Lunsford", and the credit to Resurrection, its three links and the copyright lines are as
  they were. The header banner carries the new name. The package's `INSTALL.txt`, the release tag message from `2.0.0`
  on, `project.json`'s name and the icon's title use it too. The repository's address, the code's names (the
  `Resurrection` namespace, the `resurrection_` functions, `templates/resurrection.htm`), the error log's
  `Resurrection:` prefix, the User-Agent and every record of an earlier release keep the old name. No setting, no stored
  row and no upgrade step.
- **Why:** issue #262 (2026-12-29): the project is no longer presented as Resurrection's variant; Resurrection stays
  credited as what it is based on (`docs/MAINT162-20261229.md`).

### Maintenance task 161: downloading enhanced modules from the Modules page (this modified version)

- **Old behavior:** 1.1.2's Modules page installs only a module whose files are already in the folder, uploaded by hand,
  and this modified version admitted one that is not bundled only when its files matched a version on the compatible
  module list. Getting the files there was always the host's job.
- **New behavior:** a host can turn on **Download enhanced modules from GitHub on the Modules page**
  (`module_download`, off by default). Staff who manage modules then get a Download button for each enhanced module the
  compatible list has a zip for, and an Update button on an installed one with a newer version. The game fetches the zip
  from Dragonsys/lotgd-modules at the commit the list names, refuses it unless its SHA-256 is the list's, and unpacks it
  by strict rules (only `modules/` and `assets/<module>/`, every PHP file one the list names with its hash, at most 200
  entries and 16 MB, all or nothing). Nothing in the zip runs and the module is not installed: it appears under Modules
  not installed, and the administrator installs it as usual. The game now downloads `compatible-modules-2.json`, format 2,
  which says where each module came from and carries the zips; its signature is made for that file name, so the format 1
  list's never verifies, and the game reads both formats. Upgrade step 0028 adds the setting. PHP's `zip` extension is
  needed for it and is listed as suggested.
- **Why:** issue #21 (2026-12-27): getting a module should not mean unzipping and uploading it by hand, and the check
  that keeps a changed file out already exists (`docs/MAINT161-20261227.md`).

### Maintenance task 160: the version on a page kept before an upgrade (this modified version)

- **Old behavior:** the copy of a player's last page (`accounts_output`), which `badnav.php` shows again after signing
  in, held the footer's version line and the staff pages' "This server runs ..." line as the code of that day drew
  them. After an upgrade a player signing in saw the old version there until they opened another page.
- **New behavior:** the kept copy holds a marker in place of the running version, and the replay (and the user
  editor's last page) writes the version of the code that shows it, as it already did for the form tokens. A page kept
  before this change still shows the old version once. No upgrade step.
- **Why:** issue #259 (2026-12-27), seen on my test site right after `dev` moved to `2.0.0-dev`
  (`docs/MAINT160-20261227.md`).

### Maintenance task 159: `dev` to `2.0.0-dev` (this modified version)

- **Old behavior:** `dev` was `1.10.0-dev`, with `1.10.0` named as the next release.
- **New behavior:** `dev` is `2.0.0-dev`, and the footer and the home page show "Resurrection Enhanced 2.0.0-dev";
  the next release is `2.0.0`. No upgrade step.
- **Why:** issue #257 (2026-12-26): I decided the next release is a MAJOR one, so the version said so from the start
  (`docs/MAINT159-20261226.md`).

### Maintenance task 158: after the `v1.9.0` tag (this modified version)

- **Old behavior:** `dev` was `1.9.0`, the release's version; the changelog's `1.9.0` entry said "not yet cut", and
  the README named `1.8.0` as the latest release.
- **New behavior:** `dev` is `1.10.0-dev`, and the footer and the home page show "Resurrection Enhanced 1.10.0-dev";
  the changelog dates `1.9.0` as its tag (2026-12-26), and the README names it as the latest release. No upgrade
  step.
- **Why:** issue #255 (2026-12-26), the release checklist's first change after a release; the next release is
  `1.10.0`, and there is no `1.9.1` (`docs/MAINT158-20261226.md`).

### Maintenance task 157: the `1.9.0` release (this modified version)

Before the release, `dev` was `1.9.0-dev` and the latest release was `1.8.0`. The compatible module list was the one
copied from Dragonsys/lotgd-modules at `a822154` (352 modules, 592 versions), and the README's five screenshots showed
`1.8.0`, with the text wordmark in the header and a footer that read `1.8.0`.

The version is now `1.9.0`, a MINOR release to be tagged `v1.9.0` on `main`, with five upgrade steps from `1.8.0` (0023
to 0027). The notes are `docs/RELEASE-NOTES-1.9.0.md`. The list is copied at `883cc46`: 287 modules and 495 versions,
with one module added and 66 removed. The screenshots are taken again from a fresh `1.9.0` install, for the banner.

The record is issue #252 (`docs/MAINT157-20261226.md`).

### Maintenance task 156: two realm rule switches (this modified version)

Old behavior: the bank paid interest on savings and charged it on debt at every new day and in Ramius's resurrection,
whatever the realm wanted, and the favor Ramius takes for a resurrection was 100, written into the graveyard's menu, the
button, the check, the deduction and the favor bar. New behavior: two Game Settings entries, both defaulting to the old
behavior. `nointerest` (off by default, in the Bank group) turns interest off for the whole realm: savings and debt stay as
they are at a new day and in Ramius's resurrection, the new day says "The bank pays no interest in this realm" in place of
the day's rate, the banker says it at the counter, and the About page and the new-player primer say it too.
`resurrectionfavor` (10 to 1000, 100 by default, in the New days and the dead group) is the favor a resurrection costs; the
menu, the button, the check, the deduction, the favor meter and the favor bar all use it, a player short of it is not offered
the resurrection and is refused going straight to it, and the graveyard's haunting is now offered on its own 25 favor
instead of on whatever the resurrection needs. A held Ironman is still not offered the resurrection at any price. Upgrade
step `0027-realm-rule-switches` adds both rows without touching a value staff already set. Why: how generous the bank is and
how dear a second life is are the first things a realm's administrator wants to tune (issue #42,
`docs/MAINT156-20261226.md`).

### Maintenance task 155: a better PvP target list (this modified version)

Old behavior: the list of players to attack, in the fields and upstairs at the inn, reached one level below to two above
(the attack allows two below), showed everyone including players just attacked and players with no gold, and had no way
to see a bounty. New behavior: the list reaches two levels either way and leaves out, unless the player asks for them,
the players attacked too recently and the players carrying almost no gold, with a line giving the count and links to show
or hide each kind. It never prints another player's gold. The line for "almost no gold" is a new Game Settings entry in the
PvP section, `pvpminpurse` (default 25, range 0 to 100000, 0 hides nobody), added by upgrade step `0026-pvp-target-list`
without touching a value staff already set. A new module hook, `pvplistcolumns`, lets a module add a column of whole
numbers to the list with an optional "only" filter and a sort; Dag Durnick (now 1.5) uses it to show each player's open
bounties, a "Bounties only" link and "Biggest bounty first", and the core never reads Dag's table. A player's choices are
plain links and are not stored; bad values get a 400. Why: a list that offers fights nobody can take, or hides the ones
the rules allow, wastes the player's time, and the people who set bounties want to see the heads they are after (issue #38,
`docs/MAINT155-20261225.md`).

### Maintenance task 154: Travel no longer refuses a fight that is not its own (this modified version)

Old behavior: the Villages module's Travel pages took any stored fight to be the ambush on the road. A player with another
fight waiting (the master's training fight after a truant hunt, say, or a forest fight) who opened Travel was refused
with "No ambush is waiting on your road. Nothing was changed.", even on a plain GET, and the refusal had no link but the
village. A village that hides training or the forest from visitors also hid the one page that could finish that fight, so
the fight could not be reached at all (issue #245; the case was a level 4 Troll with 5 of 46 hitpoints, visiting the
main village after the master's hunt). New behavior: Travel answers only for its own ambush. A GET of any Travel page
with a forest, training, graveyard, PvP or Dragon fight waiting goes to that fight's own page, as the forest does for its
own stored fight, and a POST (a road's Set out) is refused with links to that fight and the village; no journey begins
while a fight waits. A fight no page claims (another module's, or damaged data) is refused with the village as the way.
The village no longer hides the page that owns the player's waiting fight from them (training for the master's fight,
the forest for a forest fight); everything else it hides stays hidden. Every refusal on the Travel pages now carries a
way back, to the waiting fight and the village. An ambush whose journey record is gone is fought like any other and,
when it is won, leaves the player where they stand, with a line saying so. Why: no stored fight should leave a player
without a way to finish it, and the roads are not the place to decide for the game's other fights. No hook, setting or
table changed, so the Villages module keeps its version and there is no upgrade step (`docs/MAINT154-20261225.md`).

### Maintenance task 153: pictures staff upload for creatures, masters, mounts, road monsters and villages (this modified version)

Old behavior: every picture the game showed for a creature, a training master, a mount, a road monster or a village was
a file in the code, so changing one meant changing the files on the server. New behavior: in the Creatures, Masters and
Mounts editors, and in the Village Editor for road monsters and for a village's banner, staff upload a picture for the
thing they are editing, replace it and remove it. Each editor asks for its own flag and no flag was added. The game
accepts a PNG or a WebP, judged by its contents, decodes it and writes a fresh WebP (600 by 657 for a portrait, cut from
the middle, and 1200 by 400 for a banner), so nothing of the uploaded file but its pixels is kept; the result is stored
as `assets/uploads/<kind>/<number>.webp` under a name the game makes. Staff tick that they have the right to use the
image. The uploaded picture is shown before every other picture of the thing (the game's own, the module's, the type's
fallback), and removing it brings back what was there. A village's banner shows on that village's own page in place of
the shared scene. Replacing and removing ask on a page from the server first, and deleting the creature, master, mount,
road monster or village deletes its picture. Where PHP has no GD with PNG and WebP, or `assets/uploads/` cannot be
written, the editor leaves the form out and says why. Why: the game's own art covers only what shipped with it, and a
host adding a creature or a village had no way to give it a face. The pictures are the host's: not under the game's art
license, not shipped, and kept through an upgrade by copying the folder (`docs/HOST-GUIDE.md`, sections 6 and 9). The
Villages module is 1.7.0 (it listens to the `scene` hook now); no setting, table or upgrade step changed (issue #223,
`docs/MAINT153-20261225.md`).

### Maintenance task 152: no forced master where training is hidden, and a redirect allows its own target (this modified version)

Old behavior: `village.php` sent a player who was past the experience for the next level, and had not met their master, to the training yard, whether or not the village let them train. With the Villages module on, training is hidden from a visitor and in the main village, so that player was sent to a yard the game then refused: it showed "Your Navs Are Corrupted" and offered a way back that sent them to the yard again, for ever and across logins. A redirect allowed its target only through `addnav()`, which allows nothing a module has blocked. New behavior: the village no longer sends the player to the yard where training is hidden from them, so they stay on the village page with its navs; where they can train (their home village, or any village that does not hide training) the master still hunts them down, and a village that is not their home still takes a journey. A redirect also allows its own target whatever a module has blocked, and a player already stuck gets out by the way back the page offers. Why: a village should not force a player to a place it will not let them use, and a page the game itself sends the player to has to load. No setting, no stored row and no upgrade step (issue #244, `docs/MAINT152-20261225.md`).

### Maintenance task 151: Ironman mode (this modified version)

A realm can now play Ironman: Game, Settings, New days and the dead has Ironman mode (Off by default, Players choose, or Everyone) and the number of new days a dead Ironman stays dead (1 by default, 0 for good, up to 30). An Ironman's death holds the character against every way back: the new day does not resurrect it, Ramius's resurrection is closed and the graveyard does not offer it, and anything that raises its hitpoints is put back to 0 until the days are done, counted exactly for any number. A player chooses it on the sign-up page or in Preferences, which asks first and cannot be undone. Saving the mode as Everyone makes every character that exists an Ironman for good, so that change asks first and counts them. The only way out is a new character on the same account, which lays the old one to rest, records the run (and keeps the login, password, email and preferences), and is also offered once a character has fallen for good. The warrior list and the Hall of Fame carry an "Ironman" mark, and the Hall of Fame has its own Ironman section with the fallen runs. Staff lift a hold by raising the character's hitpoints in Accounts, modules hear `ironman-fallen`, the record is `docs/MAINT151-20261224.md`, and the new accounts columns, the `ironman_runs` table and the two settings come from upgrade step 0025 (issue #41, 2026-12-24).

### Maintenance task 150: road monsters of their own for the Villages module (this modified version)

Old behavior: an ambush on a road (the Villages module) drew one of the forest's creatures at the player's level, so a
journey met the same creatures as the forest did, with the forest's picture and lines. New behavior: the module has
thirty road monsters of its own, two for each level from 1 to 15, each with its own name, weapon, a line for winning and
one for losing, and a picture; they have the gold, experience, health, attack and defense of the forest creatures of
their level, and the ambush's scaling by dragon kills applies as before. A level with no road monster that is on gets a
creature of the forest at that level and then the player's double, as before. Staff who edit users change, add, switch
off and delete the monsters in the Village Editor (Road monsters); a delete asks on a page from the server, and a monster
that came with the game stays deleted when the module upgrades. A monster staff add, or one whose picture is not there
yet, shows the picture of its creature type. Why: the roads are the module's own places, and a meeting on them should
feel like the road. The module is 1.6.0; its install makes the `villages_monsters` table and stores the monsters when the
module's version rises, and the game's own tables are untouched (issue #174, `docs/MAINT150-20261224.md`).

### Maintenance task 149: scene banners for the Message of the Day and Petition pages (this modified version)

The Message of the Day and Petition for Help pages (the F.A.Q. included) showed the plain fallback scene, with the
page's title as its alt text. They now have banners of their own, generated by Dragonsys, 1200x400 WebP like the other
scenes: "The Message of the Day" and "The Petition Desk". A visitor who is not signed in sees them too, since both
pages open from the login page. Until a banner's file is there, the page shows the fallback as before. No setting, no
stored row and no upgrade step (issue #241, `docs/MAINT149-20261223.md`).

### Maintenance task 148: staff can close the game for maintenance (this modified version)

Game, Maintenance mode (staff with the Settings flag) closes the game with one button. Players then get the "Down for Maintenance" page the game already showed during an upgrade, with a "Try again" link and an optional line from the staff. The home page keeps its layout and says the same in place of its welcome, with a sign-in card that tells people only staff can sign in, and staff who manage modules, and top administrators, sign in and play as usual with a reminder at the top of every page. It replaces the old serversuspend module, and its retry link is a fixed address, since that module put the page's address into the link unescaped. The game stays open until staff close it, the new setting `maintenance_closed` comes from upgrade step 0024, and the record is `docs/MAINT148-20261223.md` (issue #230, 2026-12-23).

### Maintenance task 147: players choose a home village (this modified version)

In 1.1.2's archive a character's home, which only the Cities module knew, was fixed by their race: the race modules set it when the race was chosen and put it back on every new day, village page and forest fight if it ever differed. A player could not choose one. Now a player standing in a village they may choose sees a "Make this my home" link under the city gates, and the page asks before it changes anything. They can always choose the main village and the village of their own race, and any village staff added and opened to settlers with the new "Players may settle here" box in the Village Editor, which is off for every village until staff tick it. The first change after each dragon the player slays is free, and any other costs the gold and gems the host sets in the Villages module's two new settings (1,000 gold and 1 gem by default); a player who cannot pay is told so and is given nothing to press. The race modules no longer undo a home the player chose: the shared race helper sets the race's village as home only while none is stored or the stored one is another race's village, so a character who becomes another race after a dragon kill moves to the new race's village and a home in the main village or a host village stays. A race's bonuses stay with the race, and the rules that follow home (the places a village hides from visitors and the truant master) follow the village the player chose. The Villages F.A.Q. entry about the home village says how to choose it and what it costs.

Villages is 1.5.0. Its install adds a `settle` column to the village list and its upgrade does the same for a game that has the module, so a fresh install and an upgraded game hold the same data and there is no core upgrade step. The game's version stays `1.9.0-dev`, which already carries the minor bump for a feature. This is issue #210 (2026-12-23), and the record is `docs/MAINT147-20261223.md`.

### Maintenance task 146: the engine's name in the Game List (this modified version)

The Game List's listing gave the engine's name as "Legend of the Green Dragon - Resurrection Enhanced", which is this
project's name and not the game's. I changed it to "Legend of the Green Dragon", still fixed in the code, so the list
groups this game under the name people already know it by. The engine key, `logd`, and the rest of the listing are
unchanged, and so is the project's own name in the README and the release notes. No setting, no stored row and no
upgrade step (issue #237, `docs/MAINT146-20261223.md`).

### Maintenance task 145: plainer wording in the Villages, Contracts and race code (this modified version)

Task 143 gave the rest of the game a wording pass and left the bundled Villages, Contracts and race modules to their own work, so this is that work. The comments and docblocks in the Villages module, the shared race helper, the race onboarding code and the four race modules had the same stiff habits, long chains of clauses held together by colons and semicolons above all, and now read as ordinary sentences. The records for tasks 141 and 142 got the same treatment. Staff see the difference in seven Village Editor messages, which say the same things more plainly, and a typo in the Dwarf module's comments is fixed.

The race modules keep every word a player reads, since those are 1.1.2's texts, and their credit line is unchanged. Nothing the game stores changes, so a fresh install and an upgraded game still match, and the Contracts module already read plainly and is untouched. There is no setting, no stored row, no upgrade step and no version change. This is part of issue #228 (2026-12-23), and the record is `docs/MAINT145-20261223.md`.

### Maintenance task 144: the new banner in the game header (this modified version)

The header used to show the game's name as two lines of text. I have a new banner, a green dragon around a sword and a
gold ring with "Legend of the Green Dragon" and "Resurrection Enhanced" in gold beside it, and the header now shows that
in the page, pop-up and safe-frame headers, 88px tall on a desktop and 72px on a phone, in a 1x and a 2x size, with the
game's name and subtitle as its alt text. The text styles and their four tokens are removed. I wanted the game to look
like itself from the first screen (issue #232, `docs/MAINT144-20261223.md`).

### Maintenance task 143: plainer wording in what I wrote (this modified version)

Much of what I wrote for this version, in the documents, the code comments and the words players and staff read, had grown stiff. Entries kept opening the same way, two short bullets stood where one sentence would do, bold labels sat in front of fragments, and here and there I had called myself "the owner" or "the maintainer". None of it was wrong, but it was harder to read than it needed to be. The text that came with 1.1.0 and 1.1.2 is not mine, so it stays as it was.

Now that text reads the way I would say it, with varied sentences in place of the lists and fragments, plain words in place of stock phrases, and "I" and "my" wherever it meant me. Reference material keeps its tables, lists and headings. The change lands in two parts, as two pull requests. The first is the documents (the README, the guides, the roadmap, this file, the release notes and the maintenance records). The second is the game: the text players and staff see, and the comments in the code and in the upgrade steps. Two tests that checked the exact words of the About page's license text and of the unfinished-install page now check the new words, and nothing else about them changed. A comment on the Privacy Policy link said it opens in a new tab, which it does not, so it now says the link opens in the same tab.

Names, numbers, versions, dates, paths, links, setting keys and defaults, and hook names are all as they were. Nothing the game stores changes: the strings an upgrade step or the installer writes into the database keep their words, so a fresh install and an upgraded game still match, and only the comments in those files are reworded. The upgrade steps a release has already shipped are left exactly as they were released. The Villages, Contracts and race modules are left out, since their own work covers them. There is no setting, no stored row, no upgrade step and no version change. This is issue #228 (2026-12-22), and the record is `docs/MAINT143-20261222.md`.

### Maintenance task 142: a required shared race helper (this modified version)

The four bundled race modules (Dwarf, Elf, Human and Troll) each carried their own copy of the same code: the race page, the choice, the new day's buff or extra fights, the mine, the fights against other players, the village's registration and texts, its renaming and the uninstall. The game also found races by asking each active module's `racenames` hook, so any module that answered it (and had a `chooserace` hook) was offered as a race, however it was written. Now one shared helper, `lib/race_helper.php`, answers those hooks, and a race module describes its race as data in a function `<module>_race()` and hands the hooks to the helper. The four bundled races are written that way: the Troll module went from 212 lines to 71, the Elf's from 249 to 113, the Human's from 264 to 125 and the Dwarf's from 311 to 198 (76, 118, 130 and 200 at 1.9.0, after the wording pass and the home village), which leaves their own texts and what only they have (the Dwarf's ale, its Bestiarium and its Grizzly Bear, the Elf's weapon shop and the Human's stables).

The helper is required. The game offers a race on the race page, accepts it from a form and knows it for a player who holds it only when its module has a valid `<module>_race()`. A race module that answers `racenames`, `chooserace` and `setrace` but has no spec is no longer offered, a form forged for its race is refused, and a player who holds it is shown the race page again at the next new day, as for a race whose module is off. The four races play as before, with the same texts, bonuses, buffs, villages, hooks, settings and preferences, and the same rows in a fresh and an upgraded game, so there is no upgrade step. The game itself no longer asks `racenames`, though the helper still answers it for a module that does. The Elf's village text had written the calendar's translation schema as `modules-raceelf`, a name nothing else uses, and it now uses the module's own schema, `module-raceelf`. The versions are Dwarf 1.3, and Elf, Human and Troll 1.2.

This is issue #221 (2026-12-22), the third step of the villages work after task 141's API. It gives a race module the one door the village has, so a test race built only on the helper gets a race and a village. The record is `docs/MAINT142-20261222.md`.

### Maintenance task 141: any module can add a village (this modified version)

The Villages module used to know the four race villages (Human, Dwarf, Elf and Troll) from a list in its own code. Their race modules made them places themselves, by answering `validlocation`, `validforestloc`, `moderate`, `travel`, `stablelocs` and `camplocs`, and a fresh install made their rows. Any other module that added a name to those hooks made a place the Villages module knew nothing about, so a third-party module had no way to give its village the editor, the road and the texts the races had. 1.1.2 has one village and no such list.

Now a module registers its village with the new `villages-register` hook (`villages_register()` takes a name and, optionally, a commentary section, texts, the places it keeps open, a road setting and a chat setting), and the Villages module makes it a place and answers all those hooks for it. With the Villages module on, a village a module makes is a place only if the module registered it. A place added by hand to `validlocation`, `validforestloc`, `stablelocs` or `camplocs` is dropped by the Villages module, which answers last. The four race modules register theirs and no longer answer those hooks. The Villages module is now version 1.4.0 (Dwarf 1.2, Elf, Human and Troll 1.1), and the race villages' rows are made as before, at install and on or off, only now by asking the installed modules for their registrations.

A few things players and staff can see change with it. The moderators' list says "Village of Romar" where the race modules' own label said "City of Romar". The mount and companion editors offer every registered village as a place, where before they offered only the Human's for stables and the Dwarf's for camps. A race village's road setting "None, staff only" now hides it from the Travel page. The error for a name a module already holds reads "A module already makes a village by that name.", and the editor's "Race village" is now "Module village". There is no new setting, no stored column and no upgrade step.

This came from issue #214 (2026-12-22) and is the second step of the villages' API after the race villages' rows (task 122). The record is `docs/MAINT141-20261222.md`.

### Maintenance task 140: images for mounts (this modified version)

A mount had no image anywhere. 1.1.2 (`historical-source-1.1.2`) shows a mount only by name: the character panel's Mount row (`charstats()` in `lib/pageparts.php`) and the stables (`stables.php`) print text and no image. In this version creatures, masters and races already had portraits, and the Mount row had the one mount icon.

The stables' Examine page (`stables.php?op=examine`) now shows the mount's portrait above the "Creature:" line, 80 pixels wide as a foe's portrait is, with the mount's name as its alt text. The picture comes from the first of these that exists. First is the mount's own file by `mountid`: generated pictures in the style of the creature images for the three bundled mounts (Pony, Gelding and Stallion), shipped as WebPs in `assets/custom/portraits/mount/` over the SVGs of the same names in `assets/portraits/mount/`, which stay as the fallbacks, as for the creatures. A host's own WebP or PNG there replaces them. Next is a file a module names with the new `mountportrait` hook, then the picture of the mount's category (Horses), and last a neutral one, so a mount added in the editor never shows a broken image.

The character panel's Mount row now shows an icon for the mount's category: a new `mount-horses` icon for Horses, and the plain mount icon for a category with none, in the same size and style as every other row's. In all that is five generated portraits (as WebPs, with their SVG fallbacks) and one generated icon, plus a new template part, `mountportrait` (the Mount row reuses `labelicon`). There is no setting, no stored row and no upgrade step. The stables' purchase screen, the other part of the issue, is not in this change.

This is issue #216 (2026-12-21), shaped by my review on the test site (2026-12-22). The record is `docs/MAINT140-20261221.md`.

### Maintenance task 139: a module decides what the stables offer, refuse and charge (this modified version)

A module could add mounts to Merick's stables but could not treat players differently. Every mount that was active, stabled here and within the player's Dragon kills was listed, examined and sold to everyone at the price on the mount, and a trade-in or a sale gave back two-thirds of that stored price.

The new hook `stables-offer` is now asked about a mount and the player looking at it, wherever the stables decide: the list, the examine and purchase screens, and the confirmed purchase inside the player's locked transaction. A module can hide the mount from that player (it is not listed, not examined and not bought, and a form posted by hand is refused), refuse the purchase with words of its own (shown as text on the stables page, with nothing charged), or change the price in gold and gems. The confirmed purchase asks once, and the price shown is the price charged.

A trade-in or a sale now gives back two-thirds of what the player paid, kept as a preference row. A player who bought before, or got the mount another way, still gets two-thirds of the stored price. The list also skips a category heading with no mount under it. With no module on the hook nothing else changes, and there is no upgrade step.

This is issue #217 (2026-12-21), written for the Mount Pack planned in `Dragonsys/lotgd-modules#243`. The record is `docs/MAINT139-20261221.md`.

### Maintenance task 138: a module's own picture for its own foe (this modified version)

A fight page took a foe's picture from the game's own art (by `creatureid`), the owner's custom folder, or the fallback of the creature type the `creatureportrait` hook named. A module that started a fight with a foe of its own could pick a type and nothing more, so its foe looked like any beast or any spirit.

The hook may now also set `src` to a picture the module ships for the foe: a WebP or PNG in `assets/<module>/`, held to the race portraits' rules (a safe path inside `assets/`, a real file, its type judged by its contents, at most 400 KB, 64 to 2048 pixels each way). The foe's card shows it at the portrait's width, with a versioned address, in place of the type's fallback. Anything that fails a check is ignored and the type decides, as before. A foe with a portrait of its own still keeps it and never asks the module. The same checks now also refuse a race portrait whose folder on the way is a link out of `assets/`. There is no setting and no upgrade step, and a game without this change simply ignores `src`.

This is issue #212 (2026-12-21), first wanted for the Twin Rats' black rat Soot (lotgd-modules issue #233). The record is `docs/MAINT138-20261221.md`.

### Maintenance task 137: the Game List (this modified version)

Nothing told the shared Dragonsys game list (https://games.dragonsys.org) about the game, and the game published nothing about itself, so an administrator who wanted the game found there had no way to do it.

Game, Game list (staff, the Settings flag) now turns the listing on or off, takes a description of up to 500 characters, offers two separate choices for the player counts, and holds the list's address. While the game is listed it answers `/.well-known/game-listing.json` (`game_listing.php`, before the session starts) with a small JSON document about itself, and at any other time that address answers a plain 404. Saving with the listing on sends the game's own address to the list's `/register`, and turning it off sends `/unregister`. A failed request never undoes the save, and the page keeps its result, with a Register again button and the Join and Leave links as the manual way. Every page's footer links the list while the game is listed. The listing is off by default, and upgrade step 0023 adds the settings. The three sample server files route that one address to the game.

This is issue #163 (2026-12-21), built on the shared list's protocol (format 1, with its independent player counts and the game's own registration). The record is `docs/MAINT137-20261221.md`.

### Maintenance task 136: after the `v1.8.0` tag (this modified version)

With `1.8.0` tagged, `dev` was still `1.8.0`, the release's version. The changelog's `1.8.0` entry said "not yet cut", and the README named `1.7.0` as the latest release.

Now `dev` is `1.9.0-dev`, and the footer and the home page show "Resurrection Enhanced 1.9.0-dev". The changelog dates `1.8.0` as its tag (2026-12-21), and the README names it as the latest release. There is no upgrade step.

This is issue #219 (2026-12-21), the release checklist's first change after a release. The next release is `1.9.0`, the milestone it has, and there is no `1.8.1` (`docs/MAINT136-20261221.md`).

### Maintenance task 135: the `1.8.0` release (this modified version)

Before the release, `dev` was `1.8.0-dev` and the latest release was `1.7.0`. The compatible module list was the one copied from Dragonsys/lotgd-modules at `abc0e28` (359 modules, 594 versions), and the README's five screenshots showed `1.7.0`, with a footer that read `1.7.0` and a village without the Contract Board.

The version is now `1.8.0`, a MINOR release to be tagged `v1.8.0` on `main`, with five upgrade steps from `1.7.0` (0017 to 0020 and 0022). The notes are `docs/RELEASE-NOTES-1.8.0.md`. The list is copied at `a822154`: 352 modules and 592 versions, which is 106 modules added and 113 removed after lotgd-modules marked low-value modules Not Planned. The screenshots are taken again from a fresh `1.8.0` install.

The record is issue #213 (`docs/MAINT135-20261221.md`).

### Maintenance task 134: every web test steady across a game day's turn (this modified version)

Only the account verification test held the game clock (task 128). The other web test classes that sign in ran on the shard's own clock, so a run that crossed a turn of the game day (00:00, 06:00, 12:00 and 18:00 UTC by default) sent an account to the new day's page and failed. The update check test did that in CI (12:00:05 UTC, pull request #205), and the villages bundled test did it on a local run.

The 32 web test classes that follow accounts through game pages now derive from `game_clock.ClockPinned`. It pins the clock when a class has set up (the day starts a minute ago) and puts the settings back before the class tears down, also when a test failed, and a new class gets the same by deriving from it. Three classes opt out and say why, and a check fails for a web test class that starts a PHP server and neither derives from it nor says why not. This touches tests only: no game page, setting or stored row changes, and there is no upgrade step.

The record is issue #209 (`docs/MAINT134-20261221.md`).

### Maintenance task 133: the Game Settings save bar watches the settings form (this modified version)

Since task 124 the update status above the settings holds forms of its own (Check for an update now, Download the list now). `assets/ui/showform.js` took the first form inside the settings page, so the unsaved-change marks, the save bar's count, Discard and Save, and the warning before leaving all watched the check-now form, and every save-bar button stayed disabled. Saving from the group and form Save buttons still worked.

The settings form now carries `data-rz-settings-form`, and the script binds to that form only, with no fallback to the first form. A changed setting is marked Unsaved, the save bar counts it and its buttons work, and the browser asks before the page is left. No stored row changes, so there is no upgrade step.

The record is issue #199 (`docs/MAINT133-20261220.md`).

### Maintenance task 131: four real defects from SonarQube (this modified version)

Three things were wrong. `urltoarray()` read an undefined variable for a URL with a query, so it returned no arguments. The base URL shown to a player when no `serverurl` is stored was always `http://`, so an HTTPS site showed `http://` and port 443. And dropping the legacy `seenlover` and `seenbard` columns in the Lovers and Seth the Bard's Songs installs did not drop the field from the signed-in player's session.

`urltoarray()` now returns the arguments after the `?`. The shown base URL follows the request's scheme and leaves out its default port, as the install does, and a stored `serverurl` is unchanged. Both installs drop the field from the session as they were meant to. Lovers goes to 1.1 and Seth the Bard's Songs to 1.2, so the game shows maintenance until the upgrade command runs. There is no core upgrade step.

This is issue #198, batch C (`docs/MAINT131-20261220.md`).

### Maintenance task 130: small Sonar findings without a behavior change (this modified version)

SonarQube Cloud reported dead code after a `return` (`lib/bell_rand.php`, `lib/pvpsupport.php`), an empty if/else around `fwrite()` (`lib/datacache.php`), `parseInt` in two scripts, and a missing `session.cookie_httponly` in `local/php.ini`.

The dead code and the empty branches are gone, the scripts call `Number.parseInt` (the same function), and the local play ini sets HttpOnly on PHP's session cookie. No game page, setting or stored row changes, and there is no upgrade step.

This is part of #198, batch B (`docs/MAINT130-20261221.md`).

### Maintenance task 129: arguments a function never reads are dropped (this modified version)

SonarQube Cloud reported 38 calls that passed more arguments than the function takes: 35 calls of `rawoutput(..., true)`, one of `full_sanitize()`, and calls of `motd_poll_form()` and `crazyaudrey_baskets()`. PHP ignored the extra argument.

The calls now pass only what the function reads, after a check that none of the functions reads its arguments with `func_get_args()`. No game page, setting or stored row changes, and there is no upgrade step.

This is part of #198, batch A (`docs/MAINT129-20261220.md`).

### Maintenance task 128: the account verification test steady across a game day's turn (this modified version)

`test_account_verification_http.py` followed accounts through several pages on the shard's own game clock. A run that crossed a game day's turn (06:00 UTC by default) was sent to the new day's page and failed, as CI run 50739300309 did at 05:59:48 to 06:00:02.

The class now pins the game clock for its whole run (the day starts a minute ago) and puts the settings back afterwards, also when a test failed. This is a test-only change: no game page, setting or stored row changes, and there is no upgrade step.

The record is issue #196 (`docs/MAINT128-20261220.md`).

### Maintenance task 124: Check for an update now and Download the list now (this modified version)

The game's release check and the compatible module list's download ran only from daily maintenance, at most once a day. Game Settings showed their last results and nothing to press, so an administrator who had fixed the configuration, or wanted a newly tested module version, waited for the next day's maintenance.

Game Settings' Updates section now has two buttons for a top administrator (the Settings flag): **Check for an update now** and **Download the list now**. Each runs the same check, with the same checks, as daily maintenance, at once and whatever the daily switch says. It stores its result where a daily run does, so "Last check" and "Last download" show it and the next daily run counts a day from it, then shows the answer on the page and writes one game log line.

A button is a POST with its own one-use token, so a link, a reload or a repeated form does nothing. It is refused for a minute after the same check's last run, manual or automatic, and while daily maintenance runs. A game whose configuration cannot run the check shows the reason in place of the button. With the list download switched off, the list is downloaded and verified but the bundled list stays in use until the switch is on. There is no upgrade step.

The record is issue #187 (`docs/MAINT124-20261220.md`).

### Maintenance task 111: a module's own scene banner (this modified version)

The `scene` hook could only name a scene the game already has (a file in `assets/scenes/`), so a module's page with a place of its own showed one of the game's pictures or the fallback.

The hook may now also set `file` to a banner of the module's own, `assets/<module>/<name>.webp` or `.png`. It has to be a regular file (no link on its path) in the folder of the module that named it, at most 400 KB, with contents of the type its extension says, 600 to 2400 pixels wide, 200 to 800 high, and 2.5:1 to 3.5:1. The banner is shown with a versioned URL and the hook's `alt`, or the page's own title, before any other scene, so a module page's own banner wins on its own page. The 20 scenes of task 110 and the page's other scenes apply as before when no valid file is named, and any bad answer shows the scene the page would show without it. To know which module named the file, the game now calls the hook module by module. There is no upgrade step.

This is issue #162 (2026-12-17; `docs/MAINT111-20261217.md`).

### Maintenance task 112: each forest search has its own odds (this modified version)

Thrill seeking gave 10% more gold and experience and seeking suicidally 25% more, fixed in the code, while slumming and the ordinary search gave nothing more. Every forest win found a gem one time in `forestgemchance` (25), and a search drew a forest event with the same chance whichever way it was made (`forest.php`, 1.1.2).

Game Settings, Gameplay, Forest now has three settings for each of the four searches (Slumming, Normal search, Thrillseeking, Suicidal search). One is the gold and experience bonus in percent (-50 to 200; defaults 0, 0, 10 and 25). Another is the gem chance, one win in this many (0 to 1000; 0, the default, uses `forestgemchance`). The third is the points added to the forest event chance (-100 to 100; default 0, and the sum is cut to 0 to 100). The search is kept with the fight, so a win uses the chance of the search that began it. The `alter-gemchance` hook still gets the chance and may change it, and gems are still found only below level 15. With the defaults every search plays as it did. A fresh install stores the twelve settings, and upgrade step `0017-forest-search-odds` adds them to an existing database.

This is issue #35 (2026-12-17), so that a host can tune what each way of searching pays, finds and meets (`docs/MAINT112-20261218.md`).

### Maintenance task 113: bounties collected at Dag's, a notoriety score and a bounty board (this modified version)

A PvP win paid every open bounty on the loser to the winner at once, in the same fight, and closed it (`modules/dag/misc_functions.php`, 1.1.2). Nothing kept a score of a player's PvP wins, and Dag had no board.

Now a win marks each open bounty on the loser as won by the attacker (status 2, "won, not collected") and pays nothing. Dag's table then offers "Collect your bounties", a page with the list, the total and a form with a one-use token. Collecting pays them in one transaction, once, then fires the new `bountyclaimed` hook (the collector, the gold and the bounties) and writes a news line. A won bounty stays collectable if its target later kills the Dragon or is deleted, though open ones still close with no payout, and a deleted winner's uncollected bounties close with no payout.

Dag also keeps a notoriety score for each player: 1 point for each PvP win as the attacker and 2 more for an inn attack (both are settings), plus a count of inn attacks. Both start again at the Dragon kill. A bounty board at his table (setting `boardshow`, default on; `boardsize` 10) shows Most wanted, Most notorious, Inn attackers and Gold hoarders, the last as a band such as "over 10,000 gold" and counting gold in hand only. It leaves out staff and locked accounts. Dag Durnick Bounties is now version 1.4, and there is no core upgrade step because the upgrade command upgrades the module.

The record is issue #40 (`docs/MAINT113-20261218.md`).

### Maintenance task 114: an upgrade from `setup.php` needs a sign-in, not a token file (this modified version)

Applying an upgrade in the browser needed three things: a one-use token file `resurrection-setup.php` that the host made in the panel's file manager (and its value typed on the page), a top administrator's login and password, and the backup box. The "Down for Maintenance" page told administrators about a top administrator's login "and a one-time token file".

While the game is installed and its database is behind the files, `setup.php` now upgrades after a top administrator's login and password (the same `SU_MEGAUSER` check), typed on the page, and the backup box. No token file is asked for, suggested, created, read for the sign-in, recorded as used or deleted. A `resurrection-setup.php` left from the install is not needed, and the finished page says it can be deleted. A wrong login or password is a failure in `faillog` under one fixed key, and after 10 in 15 minutes the page refuses every sign-in, even the right one, until the window passes.

The HTTPS rule, the action token (CSRF), the parts and the log are unchanged. The file's one remaining use is its optional third line `https-terminated-upstream`, for a host whose TLS ends at a proxy. A first install, and the continuing of an install that stopped partway, still need the token file. An installed game that is current still answers the empty 404, so the sign-in route can run nothing then, and `php scripts/upgrade.php` is unchanged. The "Down for Maintenance" line for administrators now says to sign in on the upgrade page. There is no upgrade step.

This was my decision in issue #166 (option 1). The sign-in already proves who is asking, and a host that had to create a file to upgrade could not do it without the panel's file manager (`docs/MAINT114-20261218.md`).

### Maintenance task 115: the daily contracts, a new bundled module (this modified version)

Nothing asked a player to do a particular thing on a game day. The forest, the bank and PvP counted nothing for a module (no hook said a forest fight was won, a special event was drawn or gold was banked), the village had no board, and the game bundled 24 modules.

There is now a 25th bundled module, `contracts` (Daily Contracts 1.0). Each new day a player is given a few goals (3 by default, 1 to 5), different from each other, drawn from the kinds that are on and can be met: win forest fights, win a thrillseeking fight, win a suicidal fight, find a forest event, add gold to the bank, win a PvP fight, or collect a bounty at Dag Durnick's table. Progress is kept for each player and each day. The village's Contract Board lists the goals with "2 of 5" and Not done yet, Done or Collected, and each finished goal has its own Collect form, a POST with a one-use token so a replayed form pays nothing.

A collected goal pays gold and experience for each level of the player (20 and 8 by default), and the last of the day adds a bonus gem, once a day (1 by default, and 0 turns it off). What is not collected is lost at the next new day. Three hooks are new, `forestwin`, `forestevent` and `bankdeposit`, and the module also counts `pvpwin` and `bountyclaimed`.

A fresh install installs and activates the module because it is in the recommended set, and the upgrade step `0018-daily-contracts-module` does the same on an existing game. Staff can deactivate it on the Modules page. The fresh install now keeps its module plan as the word `recommended`, because the names of the recommended modules no longer fit a 255-character settings value. The board has a scene banner of its own, `contracts` (a 1200x400 WebP I generated, `assets/custom/scenes/contracts.webp`), shown on every op of its page while the file is there and replaced by the fallback otherwise. The module's author is `Eric Baugh`.

These were my decisions in issue #39: a board in the village, one Collect for each goal, gold and experience by level, a bonus gem, and bundled and on after an install (`docs/MAINT115-20261218.md`).

### Maintenance task 116: the stats panel no longer stops a page when the mount is not loaded (this modified version)

A signed-in player's stats panel read `$playermount['mountname']` for the Mount row. While the database was behind the code, the "Down for Maintenance" page printed that panel before the player's mount was loaded, and a player who owned a mount got a fatal error instead of the page. A player whose mount row had been deleted got it on every page. 1.1.2 showed a warning, and PHP 8 turns that into a fatal error.

The Mount row is now added only when the mount is loaded, as `getmountname()` does, so a mount with no row shows no row and the page works. A dangling `hashorse` is left as it is. The maintenance page also loads the signed-in player's mount first, so a mounted player sees the Mount row there. There is no upgrade step.

This is issue #169, found in task 115's review (`docs/MAINT116-20261218.md`).

### Maintenance task 120: the road fight's auto-rounds test no longer leans on the fight log's fold (this modified version)

`test_the_road_fight_offers_the_automatic_rounds_as_the_forest_does` looked for the battle log's folded summary ("N rounds: ...") after For 5 Rounds. The log folds only a run of three or more ordinary rounds, so a power move among them left no summary and the test failed by chance, in 2 of 20 runs and once in CI on pull request #179.

The test now counts the log's rounds (one after Fight, two or more after For 5 Rounds), folded or not. This is a test-only change: no game page, setting or stored row changes, and there is no upgrade step.

The record is issue #181 (`docs/MAINT120-20261220.md`).

### Maintenance task 121: modules add their own questions to the F.A.Q. (this modified version)

The F.A.Q. was fixed text, so a module's rules were written nowhere a player looks. A module could add a link and a page of its own to the contents (`faq-toc`), as the Villages module does, each in its own look and none in the same list. 1.1.2's `faq` module let anyone with the settings page run any PHP function to add one.

A module now answers the hook `faq-entries` with plain data: a `title`, a `text` (color codes allowed), and optionally a `section` (Game play, Places, Money and items; any other name is Modules) and an `order`. The game keeps only well-formed entries. A missing or empty title or text, or a non-string or non-UTF-8 value, drops the entry, lengths are capped at 120 and 2000 characters, and a module may add at most 25 entries. The entries are shown as text on a page of the F.A.Q. linked from its contents, with HTML and PHP shown and never run and layout codes removed. They are translated in the module's own schema, sorted by group, `order` and module, and listed only for active modules.

A Game Settings switch (Home page and names, Help pages, "Show the questions modules add to the F.A.Q.", default yes) hides them all. The Villages (1.1.0) and Contracts (1.1) modules add their own entries. There is no upgrade step: the modules' versions rose, so the upgrade command registers the hook for a game that has them.

The record is issue #176 (`docs/MAINT121-20261220.md`).

### Maintenance task 118: the Villages module (this modified version)

The villages of a game (a main village, other villages with their own texts, roads between them, a home village for each player, free journeys and forest fights for a journey, ambushes on the road, a village editor) came from the Cities module of 1.1.2's archive and its `cityprefs` helper, which were not bundled. A road was a link, and the request said how dangerous it was (`d`), whether it was a Superuser road (`su=1`, honoured for anyone) and that the journey was already paid for (`continue=1`, which skipped the cost and rolled the ambush again). A player could therefore travel free, choose the safe odds or reroll an ambush by editing the address. A preference (`paidcost`) and an empty `mountfeatures` key were misused, the help page spoke of a site that no longer exists, and the settings check (`validatesettings`) never ran.

The Villages module (`villages`) is a new bundled module, written again from the old behaviour and switched off after an install, so staff turn it on in the module manager. It keeps what Cities did. That covers the main village and the villages staff add, with their texts, what each hides, a safe or dangerous road and the roads between them, a home village for each player, and the day's free journeys, then forest fights. It also covers the ambush on the road, a travel event or a fight that can be fought, fought on automatically (under the game's automatic-fighting settings), fought with a specialty's special abilities or run from. The race villages stayed the race modules' own at first. Task 122 put them in the editor, and tasks 141 and 142 made them register through the Villages module's API.

How a road works does change. A journey is a POST with the CSRF token and a one-use token for that road, the server decides how dangerous a road is from the village's setting, only staff who edit users may walk a Superuser road, a journey is paid once, and a finished journey is completed by its own form.

A game that ran Cities has its settings, its players' day count and home village, its mounts' extra journeys and its village list carried over by upgrade step `0020-villages-module`. The module is switched off, and Cities is switched off and the Villages module on only where Cities was on. The bundled set is now 26 modules, and `docs/MODULE-POLICY.md` is rewritten. Six scene banners I generated go with it: `travel` for the module's pages, `road` for its pages on the road, and the dwarf village's Bestiarium and Great Kegs of Ale, the elf village's Gadriel's Weapons and the human village's Bertold's Bestiary, in those villages. Each shows only while its file exists, and the page shows what it showed before otherwise (`docs/MAINT118-20261219.md`, section 9).

This is issue #173 (`docs/MAINT118-20261219.md`).

### Maintenance task 122: the race villages in the Village Editor (this modified version)

The Village Editor of the Villages module (task 118) listed the main village and the villages staff added. The four race villages (Human, Dwarf, Elf and Troll) were not in it. Their texts were the race modules' own, and what they hide was the module's default with the race modules' `unblocknav()` of the Human village's stables and the Dwarf village's mercenary camp on top, so staff could not hide those two. Their roads and chat had no setting.

Each of the four is now a row of the module's village list, keyed by its race module, and is edited like any village: what it hides, the modules that do nothing there, texts, chat, road kind, sort order and roads. Its name is its race module's `villagename` setting, which the editor shows and cannot change. It is never switched off or deleted in the editor, only by switching its race module off. That also removes it from the editor and the roads to it, keeping its row and settings for when the module is on again. The stables and the mercenary camp are open by default and staff can hide them. The race modules' own texts stay the default until staff set one. A village a host added under a race village's name becomes the race's row. A fresh install and an upgrade (step `0022-race-villages`) make the same rows, and the default player view is the same as before.

The record is issue #183 (`docs/MAINT122-20261220.md`).

### Maintenance task 123: the Villages module's help moves onto the F.A.Q.'s page of module questions (this modified version)

The Villages module (1.1.0) printed a link, "Frequently Asked Questions on Travel and Villages", on the F.A.Q.'s contents page for a signed-in player (the `faq-toc` hook), to its own page, `runmodule.php?module=villages&op=faq`. The link never worked. A visitor who was not signed in was sent to the sign-in timeout, and a signed-in player's click was refused as a bad navigation, because the F.A.Q. keeps the game's navigations and the link was never saved. Four of the page's five questions were also on the page of module questions (task 121).

The module (1.2.0) now registers no `faq-toc` hook and has no help page, and `op=faq` is refused like any unknown operation. Its help is its twelve questions on `petition.php?op=faqmodules`, in the group Places. Four are those of task 121, one is "What if the way is blocked?" (from the old page), and seven are new, written from the module's code: winning on the road, where to see home and free journeys, how likely an ambush is and how the dragon kills change it, a mount's extra journeys, the master who finds a truant far from home, losing a fight on the road, and the race villages. A visitor and a player both reach them from the contents page's own link. There is no upgrade step: the module's version rose, so the upgrade command runs its install again, which drops the old hook.

The record is issue #185 (`docs/MAINT123-20261220.md`).

### Maintenance task 125: a module can have its own F.A.Q. page, with a table of contents (this modified version)

Every module's questions were on one shared page, "Frequently Asked Questions from the Game's Modules" (task 121), at most 25 from a module and 100 in all, with no table of contents. With many modules, or a module with many questions (Villages has twelve), the page grew long.

A module may now answer `faq-entries` with `page => true` (and a `pagetitle`) to have a page of its own at `petition.php?op=faqmodules&module=<name>`, in the same look, opened by a visitor and a player. Every page of questions starts with a table of contents of links to its questions, grouped as the page is. The F.A.Q.'s contents page links each own page by its title under the shared page's link, which shows only while a module is left on it. A module with its own page may give 50 questions (25 otherwise), and the shared page stays at 100. An unknown, inactive or page-less name shows "no such page", and the Game Settings switch hides the pages and links too. Villages (1.3.0) has its own page, "Frequently Asked Questions on Travel and Villages", while Contracts stays on the shared page. There is no upgrade step.

The record is issue #189 (`docs/MAINT125-20261220.md`).

### Maintenance task 126: the Contracts module's F.A.Q. questions are a page of their own (this modified version)

The bundled Contracts module (1.1) put its two questions, "What is the Contract Board?" and "What do contracts pay?", on the shared page of module questions (task 121), which the F.A.Q.'s contents linked.

Contracts (1.2) now asks for a page of its own through the `faq-entries` hook (task 125): "Frequently Asked Questions on Daily Contracts", at `petition.php?op=faqmodules&module=contracts`, with a table of contents, linked from the F.A.Q.'s contents for a visitor and a player. The two questions and their texts are unchanged and are no longer on the shared page. With Villages and Contracts both on their own pages, no bundled module is left on the shared page, so its contents link shows only while a module that did not ask for a page is active (task 125's design). There is no upgrade step: the module's version rose, so the upgrade command runs its install again, which registers the same hooks.

The record is issue #192 (`docs/MAINT126-20261220.md`).

### Maintenance task 117: the staff game reset, a new season or a new game, with a season record (this modified version)

A game could only be started over by hand in the database. There was no staff page for it, and nothing kept what a finished season looked like.

A top administrator (the `SU_MEGAUSER` flag) can now open Staff home, Game, Reset game, and start either a **new season** or a **new game**. A new season restarts every character at level 1 and keeps the accounts, and the Keep clans tick box keeps the clans or deletes them. A new game does the same and also deletes every account without a staff flag, with its mail, comments, petitions and module data, and deletes the clans. The page asks for the administrator's own password and the typed word RESET, and says to back up first. It runs in one transaction with the game down for maintenance, so a failure leaves the game as it was. The new `game-reset` module hook lets a module clear its own data, the game log records who did it, and the news starts with one new line.

A record of the ending season (dates, the top ten by Dragon kills and by level, the largest clan) is saved before anything changes and shown to players under Hall of Fame, Past seasons. Upgrade step `0019-season-summaries` adds the `seasons` table.

The record is issue #99 (`docs/MAINT117-20261218.md`).

### Maintenance task 110, follow-up: a Dark Horse Tavern record that cannot be read can be cleared (this modified version)

The old man, each of his games and the exit refused a record of a game that could not be read: one from an older version of the game, a damaged one, or another account's (the exit called it a wager to resolve first). Each refusal offered only "Return to the Main Room", whose exit refused it again, so the player could neither play nor leave, and nothing could clear the record. An active wager's refusal named no way to resume or abandon it either.

Leaving the tavern (the Main Room's exit and "Leave this place") now never refuses a record that cannot be read. It clears the record under the account's lock, pays or takes nothing, and the player is back in the forest. The old man's and the games' refusals of such a record say the old man cannot read it and offer "Clear the old game record" beside the Main Room. That is a page with a form (`op=record`) that clears the record only on a POST with its action token. Only an active, readable wager still refuses the exit, and its refusal (like the games') offers "Talk to the old man", where the wager is resumed or abandoned. There is no upgrade step.

I found this reviewing task 110 on the test site (issue #95); see `docs/MAINT110-20261217.md`, section 8.

### Maintenance task 110: 20 more scenes, in code (this modified version)

A page's scene was its script's. The inn's room and bar, the graveyard's mausoleum and Ramius's ritual, the Veteran's Club behind the rock, a clan's own hall and each race's village shared the picture of their script, and the news, the Hall of Fame, the mail, the warriors list and the Dark Horse's pages showed the generic fallback.

A page can now choose among 20 more particular scenes: `mausoleum`, `ritual`, `veteransclub`, `innroom`, `bartender`, `seance`, `clanhall`, `news`, `hof`, `mail`, `warriors`, `darkhorse`, `crazyaudrey`, `cedrikspotions`, `dag`, `outhouse`, and `romar`, `qexelcrag`, `glorfindal` and `glukmoore` for the race villages while Cities is active. The choice goes by the page's op, its state, its module or the page itself. A scene shows only when its file is in `assets/custom/scenes/`. I generate the images separately, and this change adds none. Until a file exists, the page shows the scene it showed before, so nothing is ever a broken image. The race villages' alt text is the village's own name. The Dark Horse Tavern found in the forest or on Cities' road runs inside another page, so it names its scene itself, and all its pages show it (and the forest's page again after the exit). There is no upgrade step.

This is issue #95 (2026-12-17; `docs/MAINT110-20261217.md`).

### Maintenance task 109: the dragon's cave shows its own two buttons (this modified version)

The Green Dragon's cave screen ended on "What do you do?" and offered Enter the cave and Run away like a baby in the menu only. The buttons under the text were the forest's searches (Look for Something to Kill, Go Slumming, Go Thrillseeking), which were also in the menu.

The cave's buttons are now Enter the cave (the primary one, to `dragon.php`) and Run away like a baby (the inn's one-time flight, a form pressed from the cave's page). The searches are neither buttons nor menu entries on that screen, and the menu is the two choices, The Forest and Return to the village. The forest and every other forest page keep their searches. The flight is still once, for this encounter only, with its tokens. There is no upgrade step.

This is issue #158 (2026-12-17; `docs/MAINT109-20261217.md`).

### Maintenance task 108: a player's choices remembered across Dragon kills (this modified version)

A Dragon kill resets the race and the specialty, so the new life began with the race page and the specialty page of the new day, each listing its choices in module name order, whatever the player had been. The mount and the preferences (the health floor for automatic fighting among them) were kept by the reset, and no stored wish for a mount exists.

The kill now notes the race and the specialty the character had, and the two pages list that choice first and mark it "Your last choice", with a line saying so. The player still chooses, and nothing is chosen for them. A race or specialty whose module is off is not listed first. Preferences has "Offer my last race and specialty first after a Dragon kill", on until turned off, and when it is off the notes are dropped and the pages are as before. The mount and the fight preferences needed nothing, since they were kept already, and a test records it. There is no upgrade step, because the notes are two entries of the account's preferences.

This is issue #37 (2026-12-16; `docs/MAINT108-20261216.md`).

### Maintenance task 107: the bundled modules certified with Cities active (this modified version)

With the Cities module active, a race module's village page stopped with a fatal error when the account of the village's newest player was gone, and told every visitor that "0" was wandering through a village nobody had joined yet. The Dark Horse Tavern found on Cities' road answered "Game unavailable." in its games and refusals, under "The Forest", with a link back to the forest, because its way back knew only the forest and the travel page. The Human module left the mounts of its stables at a village that was uninstalled or renamed, so they were available nowhere.

The four race modules now name nobody when the newest player is gone or none joined, and the village page turns a stored `0` into no name for any race module. The tavern accepts Cities' own page, in exactly the shape Cities builds it, as its way back, so its games, its refusals and its way out lead back to the road and on with the journey. The Human module moves its mounts to every stables when it is uninstalled and to the new name when the village is renamed. The villages' texts, navs, travel, squares, stables and camp, the editors' places, the travel events' chances, and each module's install, activate, deactivate and reinstall with Cities on were checked and already worked. There is no upgrade step.

This is issue #71 (2026-12-16; `docs/MAINT107-20261216.md`).

### Maintenance task 106: the core behavior Cities relies on (this modified version)

With the Cities module active, three things went wrong. A secured travel event (`findgem`, `findgold`, `glowingstream`), drawn on the road or started from the travel page by a developer, ended in "Event unavailable." (403), because the event runner knew only two base links. The "Get Ready for the Forest" page did not run the village's text hooks, so in a village that hides the forest and the shops (Cities' capital) the village still linked to it and it offered the forest and both shops. And a travel fight Cities leaves stored in `badguy` after a victory, an escape or a death made the next forest search answer "Forest combat unavailable" and refused a dead player's Ramius resurrection.

The travel event type now also runs under Cities' own address, in exactly the shape Cities builds (`resurrection_event_base_link_valid()`). A drawn event asks to be continued, then runs, and the Developer flag's list works. The get-ready page runs the same hooks as the village (`resurrection_village_texts()`), so what the village blocks is not offered there, and the village does not link to it when the forest is blocked. A stored travel fight (the type Cities stores) is cleared when the player opens a page of the game, not the module's own (`resurrection_discard_left_module_fight()`). Village texts and hidden features, the new day's reset of the day's travels, a forest death and running away were checked and already worked. There is no upgrade step.

This is issue #72 (2026-12-16; `docs/MAINT106-20261216.md`).

### Maintenance task 105: races beyond the four bundled ones (this modified version)

The race page offered Human, Elf, Dwarf and Troll only. A race module that was not bundled could not be offered after a Dragon Kill, and a player whose race was any other name could not take a new day, which refused with "Invalid bundled identity". Only the four bundled races had a portrait, and every other race showed the unknown one. A player whose race module was turned off or uninstalled stayed refused.

A race module that names its races with the `racenames` hook is now offered on the race page beside the bundled ones, for a new character and after a Dragon Kill. A race a module holds back (a minimum of Dragon Kills) cannot be forced with a form made for another race. The new day accepts the module's races, and a player whose race no active module names is shown the race page again instead of being refused. A race module may name a portrait of its own with the new `raceportrait` hook (a WebP or PNG in `assets/<module>/`, validated), and otherwise the unknown portrait stays. A race with a village of its own works without the Cities module, and a player left in a place that is not one is put in the capital. The module author guide has a new section on what a race module must do. Since task 142 a race is offered only when its module describes it through the shared race helper.

This is issue #74 (2026-12-16; `docs/MAINT105-20261216.md`). No stored row changes, so there is no upgrade step.

### Maintenance task 104: the core behavior Dwellings relies on (this modified version)

A module that signs a player out by emptying the session (`$session = array();`, then `redirect()`, as Dwellings' Go to Sleep does) ended in a server error, because `redirect()` read session keys that were gone and the error handler makes that fatal. The player was signed out and saw the 500 page. A `delete_character` hook also got only `acctid`, `deltype` and `dodel`, so a hook that names the deleted character (as Dwellings' does, to mail the heir) threw, and the deletion was rolled back on all three paths.

`redirect()` now gives an emptied session the keys every request starts with, so the sign-out goes to the home page and the player comes back to the stored location and return page at the next sign-in. The hook also gets `login` and `name`. Commentary sections named while the game runs and mail to an offline player were checked and already worked. There is no upgrade step.

The record is issue #73 (`docs/MAINT104-20261216.md`).

### Maintenance task 103: after the `v1.7.0` tag (this modified version)

After the tag, `dev` was still `1.7.0`, the release's version. The changelog's `1.7.0` entry said "not yet cut", and the README named `1.6.1` as the latest release.

`dev` is now `1.8.0-dev`, and the footer and the home page show "Resurrection Enhanced 1.8.0-dev". The changelog dates `1.7.0` as its tag (2026-12-16), and the README names it as the latest release. There is no upgrade step.

This is issue #151 (2026-12-16), the release checklist's first change after a release. The next release is `1.8.0`, the milestone it has, and there is no `1.7.1` (`docs/MAINT103-20261216.md`).

### Maintenance task 102: a stat row's label never breaks inside a word (this modified version)

In the side panel's Buffs card, the total's label (Damage shield with Lightning Aura active, 1200 pixels wide) inherited the card's `overflow-wrap: anywhere`, shrank beside the long value and broke inside a word: "Damag" over "e shield".

A stat row's label now keeps its natural width and its words whole, wrapping at spaces only past 60% of the row. The value takes the rest and wraps at its spaces, right-aligned as before. The other rows look the same, and there is no upgrade step.

The record is issue #146 (`docs/MAINT102-20261216.md`).

### Maintenance task 101: the `1.7.0` release (this modified version)

Before the release, `dev` was `1.7.0-dev` and the latest release was `1.6.1`. The compatible module list was the one copied from Dragonsys/lotgd-modules at `b30b97e` (323 modules, 536 versions). The account editor's "A New Day link" flag said the link is in the village, the Shades and the news, though task 87 put it on every ordinary game page.

The version is now `1.7.0`, a MINOR release to be tagged `v1.7.0` on `main`, and the notes are `docs/RELEASE-NOTES-1.7.0.md`. The compatible module list is copied from Dragonsys/lotgd-modules at `abc0e28` (359 modules, 594 versions). It upgrades from `1.6.1` with two steps, `0015-forest-event-streak` and `0016-dragon-chronicle`. The flag now reads "A New Day link on the game pages".

This is issue #145 (2026-12-15), the release of the changes of tasks 84 to 102 (`docs/MAINT101-20261215.md`).

### Maintenance task 100: the staff menu's keys are the same on every page (this modified version)

A staff page gave the page's own links their keys first and the side menu's entries after them, and an entry whose key one of the page's links had taken showed none on that page. Armor's R was there on one page and gone on the Masters page.

The menu's keys are now held before the page's links are built, so each entry has the same key (or none) on every staff page and no key is on two links of a page. A page's own link that asked for one of the menu's keys takes the next free key of its label, or none, while every other link of the page keeps its key. The entries, their order and their keys are as before, and the player's side menu is unchanged. There is no upgrade step.

The record is issue #142 (`docs/MAINT100-20261215.md`).

### Maintenance task 99: pop-up pages open inside the game (this modified version)

Ye Olde Mail, the Message of the Day, Petition for Help and the F.A.Q. (and, for staff, the Translator Tool and the User Editor's "View last page hit") opened in a small separate window, 550 by 300 on a desktop with a mouse and a new tab elsewhere. The way back was to close the window.

They now open in the game's own window, in the middle column, as the Privacy Policy does. Each ends with its way back: "Return to the game", which shows the page the player left, named "Return to the Forest", "Return to the Village" or "Return to the Shades" where that is the page, and also "Return to the Village" when the page they left allowed it. A fight, an event waiting for a choice or a forced page offers only "Return to the game", so it is never left through them. A visitor who is not signed in can still read the F.A.Q. and send a Petition for Help, and the way back is the login page. The Translator Tool and the last page hit are staff pages. Nothing the page left is changed. Nothing opens a new window any more, and a module that still calls `popup()` gets a link in the same window. There is no upgrade step.

The record is issue #97 (`docs/MAINT99-20261215.md`).

### Maintenance task 98: the Cities module may go on the compatible module list (this modified version)

The module policy and the author guide said the Cities module was never imported and not admitted. No code refused it, but the policy ruled it out, and so `cityprefs` and Dwellings, which need it.

The Cities module and `cityprefs` may now go on the compatible module list like any other module that is not bundled, and a host installs them from the list. Archive-only modules stay excluded. The host guide has a new section, "Before you turn Cities on", covering what changes, what is not yet certified (issues #71 to #74), the backup to take first and what turning it off does. No game behavior changes.

The record is issue #70 (`docs/MAINT98-20261215.md`).

### Maintenance task 97: the dragon kill chronicle (this modified version)

A Dragon kill added one to the character's kill count, lowered their best days if it was fewer, gave a title and wrote a news line. Nothing kept how a single run went.

Each kill now also writes one row in the new table `dragon_chronicle`: the date, the game day and the game days of the run, its forest fights, its deaths, the biggest hit the character dealt and the gold gained. The counts of a run in progress are kept in one preference of the player and written where each thing happens. The bio lists the latest ten kills in a "Dragon chronicle" block under its Dragon Kills line, and the Hall of Fame has "Dragon Kill Chronicle", which lists every kill ranked by game days, then forest fights. A character in the middle of a run when this ships gets partial counts for that run, marked as such in the bio and the Hall of Fame, and earlier kills are not reconstructed. Deleting a character deletes its rows. Upgrade step `0016-dragon-chronicle` adds the table to an existing database, and a fresh install makes it.

The record is issue #43 (`docs/MAINT97-20261215.md`).

### Maintenance task 96: a player killed by another player stays dead (this modified version)

The winner of an attack marked the victim dead (`alive=0`) and took their gold and experience, but left the victim's hit points as they were. Every page sets `alive` from `hitpoints > 0` (`common.php`), so a victim killed while away with health left was alive again on the first page after they signed in, with no Shades and no wait for the new day.

The attack now also sets the victim's hit points to 0, as the forest, the Dragon and a lost attack do. The victim signs in to the Shades ("Your last death" shows who killed them and what it cost), stays dead until the new day or a resurrection, and is told once more in the village after the new day. The mail and the news line are as before. There is no setting, column or upgrade step.

The record is issue #135 (`docs/MAINT96-20261215.md`).

### Maintenance task 95: one stop to get ready before the forest (this modified version)

Before the forest a player visited the healer's hut (linked from the forest only), the bank and the weapon and armor shops, which came to five page loads or more, and worked out for themselves what the gold would buy.

The village's gate section now has "Get Ready for the Forest" (`getready.php`). It shows the gold carried and in the bank and the healer's price for a complete heal. For each shop it shows the best better item the gold in hand buys, the best one the bank's gold would also buy, or the cheapest one when neither is within reach, marked as the shops mark them ("Upgrade", "Upgrade: N gold from the bank", "Upgrade: N gold short"). One form with one button covers "Heal to full", "Deposit the gold you carry" and the gold to keep in hand. The POST pays the healer first, then deposits what is left less the gold kept, both in one transaction or neither. The price and the potion are the healer's (`healmultiply` hook included) and the deposit is the bank's. Both are now shared functions, and the bank's deposit page uses the same one. A shop purchase stays in its shop, and the page links the healer, the bank and the shops. The dead are sent to the Shades. There is no setting, column or upgrade step.

This is issue #33 (2026-12-15): one place to get ready, and a warning to buy before depositing (`docs/MAINT95-20261215.md`).

### Maintenance task 94: one summary screen after a death (this modified version)

A player who died was shown the death text of the place (the foe, "All gold on hand has been lost!", the experience percent), a news line went to the paper, and a victim of another player got a mail. The gold and experience lost, the buffs that end and who killed them were spread over those, and nothing said what happened to the buffs.

Every way to die now writes one record through one helper (`lib/death_summary.php`): the forest, the Dragon, an attack the player started and lost, an attack another player won, and the gold mine's cave-in and the glowing stream's foul water. The player sees one block of labelled facts: who or what killed them, where, when, the gold, gems and experience lost, and the buffs that end (and those that last through the new day). It follows the death text on the death page ("You died"). The Shades show it while the player is dead ("Your last death"), which is what a player killed while away finds on their next sign-in (maintenance task 96), and the village shows it once more after the new day ("While you were away, you were killed"). The record is one preference of the player, so there is no column, setting or upgrade step. The death text, the news line and the mail are as before, and a module that kills its player calls `resurrection_death_note()`.

The record is issue #29 (`docs/MAINT94-20261215.md`).

### Maintenance task 93: the battle log folds runs of ordinary rounds (this modified version)

A multi-round fight ("For 5 Rounds", "For 10 Rounds", "Until End") listed every round, each with its hit lines, in 1.1.2 and in this version until this task. A long fight was a long list of the same two lines.

Three or more rounds in a row that hold only plain hits, misses and ripostes are now one item in the battle log: "9 rounds: you dealt 142 damage and took 98 damage.", closed, with "Show each round" to open it (a `details` element, no script). A power move, a buff's message, a companion, experience, the health-floor stop, a module's line, the blow that ends the fight and the last round are never folded, so those rounds read as before, and one round (Fight) is never folded. Preferences has a new yes or no, "Fold runs of ordinary fight rounds into one summary line", on unless the player turns it off, and off gives the log as before. There is no setting, column or upgrade step.

This is issue #34 (2026-12-15), since long automatic fights are hard to read (`docs/MAINT93-20261215.md`).

### Maintenance task 92: female hero portraits for each race (this modified version)

A hero's portrait was their race's picture (`assets/custom/portraits/race/<race>.webp`: human, elf, dwarf, troll, and unknown), the same for a woman as for a man and for a dead player as for a living one. 1.1.2 had no race portraits at all, since they came with the Resurrection UI (Phase 5 task 5).

There is now a female portrait for each of the four races (`<race>-female.webp`) and a female shade (`shade-female.webp`), generated by Dragonsys, 1146x1372 with a transparent edge, CC BY-SA 4.0. A female character (the account's `sex` is 1) sees her race's female portrait in the page header, the character panel and the phone header, and the female shade while she is dead. A player-against-player victim's fight card follows the victim's sex. A male character, a female character of a race with no female portrait (a module's race, or none chosen yet) and an account with no sex stored keep the race's portrait, and so does a female character if her file is missing. The portrait is chosen on each page, so it changes with the sex or the life. The male elf portrait (`elf.webp`) is also replaced by a new image generated by Dragonsys, because the old one looked female.

A second change came along with it. The art's address carried no version, so a picture replaced under the same name (the male elf) could go on being served from a browser's or a CDN's cache for hours. A custom art file's address now carries `?v=` and the first 12 hex characters of the SHA-256 of its bytes, as the stylesheets' and scripts' already do, so a file replaced under the same name has a new address and an unchanged one keeps its own. The SVG art keeps plain addresses. There is no setting, column or upgrade step.

This is issue #106 (2026-12-14): a female character should not show a male portrait (`docs/MAINT92-20261214.md`).

### Maintenance task 91: the character panel totals what the active buffs add up to (this modified version)

The character panel listed each active buff by name with its rounds left, and showed Attack and Defense with the buffs' difference ("13+2.6"), in 1.1.2 and in this version until this task. It added up nothing else, so a player with several buffs read each one and worked out the combined effect.

Under the buff list the panel now shows one row for each effect the buffs have together, when it is not neutral:

- "Buff attack", "Buff defense" and "Buff damage", the product of the buffs' `atkmod`, `defmod` and `dmgmod`, as a signed percent;
- "Enemy attack", "Enemy defense" and "Enemy damage", the product of `badguyatkmod`, `badguydefmod` and `badguydmgmod`;
- "Life drain" and "Damage shield", the sums of `lifetap` and `damageshield`, as a share of the damage dealt or taken;
- "Regeneration", the sum of `regen`, in hitpoints a round;
- "Minions", with their count and the damage they do a round;
- "Invulnerable".

A total that runs out shows the rounds left ("(12 rounds left)", or "(first ends in 5 rounds)" when several buffs make it). Suspended buffs count for nothing, as in a fight. Not totalled are temporary stats (the stats' own notes show them), companions' modifiers, minions that hurt the player and the rules' flags, and `docs/MAINT91-20261214.md` lists each field and why. Combat, the buffs and the stored buff list are unchanged, and there is no setting, column or upgrade step.

This is issue #28 (2026-12-14): players should see what is boosting them and for how many rounds (`docs/MAINT91-20261214.md`).

### Maintenance task 90: automatic fighting stops below a set health (this modified version)

"For 5 Rounds", "For 10 Rounds" and "Until End" fought every round whatever the player's health, in 1.1.2 and in this version until this task. A long automatic fight went on until the fight ended or the player was dead, and Preferences had no option for it.

Preferences now has "Stop automatic fighting when my health falls below": Off (the default), or 10, 20, 25, 30, 40, 50, 60, 70, 80 or 90 percent of the player's hit points. With it set, `battle.php` checks the player's health after each round of an automatic fight, on the server. When the fight would go on and the health is under the floor, it stops, adds "You stop fighting: your health fell below N percent of your hit points, the limit you set in your preferences. Fight on or run?" to the battle log, and leaves the fight for the player's choice. It covers the forest, the training master, the Green Dragon and player against player. The graveyard's torment is not covered, because the dead fight with soul points. A single Fight is never stopped, and an automatic fight that begins under the floor fights its first round and stops. The preference is in the account's existing `prefs`, so there is no setting, column or upgrade step.

This is issue #32 (2026-12-14): one bad hit late in a long automatic fight should not send the player to the Shades (`docs/MAINT90-20261214.md`).

### Maintenance task 89: a new account signs the player in (this modified version)

After "Create your character" the player was not signed in. 1.1.2 showed a "Click here to log in" button (a form with the name and the password as hidden fields in the page), and this version showed "Your account was created. Return to the login page to sign in." so the player typed the name and password again.

The sign-up now signs the new player in at once and sends them to `village.php`, which for a new character leads to the first New Day. It uses the sign-in's own path (`resurrection_sign_in_establish()`, shared with `login.php`): the sign-in limits, the password check, the bans, a new `authversion` and session ID, and the `check-login` and `player-login` hooks. A requester over a sign-in limit gets the account and the old page with the wait, not a sign-in. A sign-up that must confirm its address (`requirevalidemail`) is unchanged: it shows "Check your inbox" and no sign-in happens until the address is confirmed, and the confirmation link does not sign anyone in. There is no setting, column or upgrade step.

This is issue #105 (2026-12-14): a new player is playing right after pressing Create, with no second sign-in (`docs/MAINT89-20261214.md`).

### Maintenance task 88: forest events with fewer long dry streaks (this modified version)

Each forest search drew a special event with one fixed chance, `forestchance` (15 by default), as in 1.1.2 (`forest.php`), whatever the searches before had drawn. A player could search many times in a row and see none; at 15, one dry run in a hundred is 28 searches or longer.

Each account now counts its searches since its last forest event (the new column `accounts.forestdry`). Past `foreststreakstart` (default 10) searches with no event, each further search adds `foreststreakstep` (default 3) points to the chance, up to 100, and an event sets the count back to 0. Both are in Game Settings, "Random events". A `forestchance` of 0 still means no events, and a step of 0 gives 1.1.2's fixed chance. At the default chance the average goes from 15.0 to 16.1 events per 100 searches, and the dry run that 99 in 100 fit inside shrinks from 28 searches to 19. A fresh install stores the column and the settings, and upgrade step `0015-forest-event-streak` adds them to an existing database.

This is issue #36 (2026-12-14): shorter runs with no event, without making events something to farm (`docs/MAINT88-20261214.md`).

### Maintenance task 87: the Superuser menu on every game page (this modified version)

The Superuser section of the navigation (Moderation, Staff home, New Day, each by the account's flags) was on the village, the Shades and the news only, each page with its own copy, as in 1.1.2 (where Staff home was "Superuser Grotto"). On any other game page a staff member went back to one of them first.

`page_footer()` now adds the section to every ordinary game page from one helper (`lib/staff_gamenav.php`), with the same links for the same flags and a hotkey no other link of the page holds. It is not on staff pages (they have the staff shell's navigation), popups, operator pages, fights, or forced choices (an event in progress, the new day's questions, a refusal page). Staff home is the bold link on the Shades and the news too.

This was my request in issue #96 (2026-12-14): the way into the staff pages from wherever the staff member is, and no way out of a fight or a forced choice through it (`docs/MAINT87-20261214.md`).

### Maintenance task 86: the stats as rows, like Weapon, Armor and Mount (this modified version)

The character panel showed the stats (Turns or Torments, Spirits, Attack or Psyche, Defense or Spirit, Gold, Gems) as two columns of tiles, an uppercase label over the value. In a tile narrower than 110px the icon stood on its own line above the label. 1.1.2 listed them as label/value rows.

The stats are now one row each, in the same parts and style as the equipment rows: the icon and the label on one line on the left, and the value right-aligned, with its bonus, penalty or temporary-stat note. The stats' list comes before the equipment's, and the template's `stattiles` and `stattile` parts and their styles are gone.

This was my request in issue #94 (2026-12-14), so that the rows read like Weapon, Armor and Mount at every width (`docs/MAINT86-20261214.md`).

### Maintenance task 85: a dead player's favor bar in place of Experience (this modified version)

A dead player's character panel showed the Soulpoints bar, then the Experience bar (for example "5025 / 6641"), and favor as a Favor tile, and the phone header showed the Soul and XP bars. 1.1.2 listed Favor and Experience as rows.

While the player is dead, a favor bar now takes the Experience bar's place. It reads "Favor with" and the overlord of death (`deathoverlord`, "Favor with Ramius" by default), with the favor against the resurrection's 100 as the graveyard's favor meter shows it, full past it, and the Favor tile is gone. The phone header's XP bar is the same favor bar while dead. Nothing changes while alive. Since task 156 the 100 is the default of the `resurrectionfavor` setting.

This is issue #98 (2026-12-14): experience means nothing in the Shades, where a dead player works toward favor (`docs/MAINT85-20261214.md`).

### Maintenance task 84: `dev` is `1.7.0-dev` (this modified version)

`dev` was `1.6.2-dev`, and the footer and the home page showed "Resurrection Enhanced 1.6.2-dev". `dev` is now `1.7.0-dev`, and they show "Resurrection Enhanced 1.7.0-dev".

This was my decision in issue #123 (2026-12-14): the next release is `1.7.0`, the milestone it has, and there is no `1.6.2` (`docs/MAINT84-20261214.md`).

### Maintenance task 83: the living documents match `1.6.1` (this modified version)

Some living documents still described earlier behavior: the CI leg task 72 dropped, 42 tables, the update notice's old name, `setup.php` explaining every failed database connection, releases tagged by hand, art credited only to Phoenix 2:33 LLC, the brown palette's contrast ratios, and no `--continue` for an install that stopped partway. Five changes of `1.6.0` also had no entry here.

Every living document was read in full against the code at `1.6.1`, and each statement found stale now says what the code does. No game behavior changes.

This is issue #121 (2026-12-14): the `1.6.1` release's review was not the full one its record claimed (`docs/MAINT83-20261214.md`).

### Maintenance task 82: after the `v1.6.1` tag (this modified version)

After the tag, `dev` was still `1.6.1`, the release's version, and the changelog's `1.6.1` entry said "not yet cut". `dev` is now `1.6.2-dev`, the changelog dates `1.6.1` as its tag (2026-12-14), and the README names it as the latest release.

This is issue #119 (2026-12-14), the release checklist's first change after a release (`docs/MAINT82-20261214.md`).

### Maintenance task 81: the `1.6.1` release (this modified version)

Before the release, `dev` was `1.6.1-dev` and the latest release was `1.6.0`. The compatible module list was the one copied from Dragonsys/lotgd-modules at `6552ad9` (313 modules).

The version is now `1.6.1`, released and tagged `v1.6.1` on `main`, and the notes are `docs/RELEASE-NOTES-1.6.1.md`. The compatible module list is copied from Dragonsys/lotgd-modules at `b30b97e` (323 modules).

This is issue #116 (2026-12-14), the release of the fixes of tasks 72 to 80 (`docs/MAINT81-20261214.md`).

### Maintenance task 80: a failed database connection says why (this modified version)

When the database could not be opened, `setup.php`, `scripts/install.php` and `scripts/upgrade.php` said only "Database connection failed.", whatever the cause.

They now say why, in fixed words chosen from the MySQL error number: the server cannot be reached, the user name or password is wrong, the database does not exist, or the user has no rights on it. Each comes with a link to the host guide's "When the database connection fails" (section 13). The driver's own text, the host, the user and the password are still never shown.

This is issue #100 (2026-12-13), found on the test site (`docs/MAINT80-20261213.md`).

### Maintenance task 79: after a torment, the next search and the way back are in the menu (this modified version)

The graveyard's search was a button on the page only (since its secured form). After a torment, won or run, the menu had neither the search nor a way back to the graveyard.

"Look for Something to Torment" is now in the menu while torments are left, and with the page's script the link and its hotkey press the search form, as the forest's searches do (maintenance task 45). After a torment, Places has "Return to the Graveyard". With no torments left, only the way back is added.

This is issue #107 (2026-12-13), found on the test site (`docs/MAINT79-20261213.md`).

### Maintenance task 78: a button's text is always the button's colour (this modified version)

A button whose label carried a colour code showed it. The healer's "Complete Healing" (the menu link's label, yellow) was yellow on the gold primary button and hard to read.

Colour spans inside any button now take the button's own colour (`assets/ui/resurrection.css`), and the paid-service form (healer, gypsy, mercenary camp) drops a string label's colour codes (`lib/service_authority.php`). The menu link keeps its colour.

This is issue #109 (2026-12-13), found on the test site (`docs/MAINT78-20261213.md`).

### Maintenance task 77: sign-up asks for an email only when the game does, and a refusal says what to fix (this modified version)

The Create a character form always showed an Email field, even with "Ask for an email address at sign-up" (`requireemail`) set to No. Every refused sign-up showed the same line: "Invalid account details. Check the name, email, and matching passwords."

The Email field now shows only when the game asks for an address (`requireemail`, or `requirevalidemail`), and then it is required. Otherwise the account is made with no address. A refused sign-up says what to fix: the name rule, a name that is taken or not allowed, passwords that differ, the password length, or an email that is missing, not valid or already used. The page links back to the form.

This is issue #108 (2026-12-13), found on the test site (`docs/MAINT77-20261213.md`).

### Maintenance task 76: each race and specialty button sits under its own description (this modified version)

On the race choice, each race's description ended with a blank line and its button came after it, so the button sat closer to the next race's description than to its own. The specialty choice had no space at all, so the choices ran together.

Each button now sits right under its own description, and the blank line comes after the button. The game's choice forms do it (`resurrection_output_trim_breaks()` in `lib/output.php`), so it holds for any module's race or specialty, whatever line breaks its text ends with.

This is issue #104 (2026-12-13), found on the test site (`docs/MAINT76-20261213.md`).

### Maintenance task 75: the staff row's first link opens the Grotto (this modified version)

In the staff row at the top of the game's pages, the first link was Accounts, the User Editor (`user.php`), shown only to accounts that can edit users.

It is now Grotto, the staff home (`superuser.php`), shown to every account whose flags give the Grotto. Petitions and the badges are unchanged, and the User Editor stays in the Grotto's navigation (Players, Accounts).

This is issue #93 (2026-12-13): the staff home one click away from any game page (`docs/MAINT75-20261213.md`).

### Maintenance task 74: the web install runs in parts and continues after a stop (this modified version)

`setup.php` installed the game in one request. Behind a proxy that gives up first (Cloudflare, after about 100 seconds) the install was cut off, the database held part of a game, `setup.php` answered 404 and the game was unavailable until the host emptied the database by hand.

The install now runs in parts of at most 20 seconds (or half of `max_execution_time`). Each page says "Installed N of M parts" and sends the next part by itself. The database records the last finished part, so after any stop `setup.php` (after the token step) or `php scripts/install.php --continue` continues the install, with the administrator and modules chosen at the start. The game's page for that state says how to continue.

This is issue #101 (2026-12-13), found on the test site (`docs/MAINT74-20261213.md`).

### Maintenance task 73: web maintenance answers OK to a correct secret in a flood (this modified version)

In a flood of web maintenance requests, a request with the correct secret whose claim of the attempt the database ended with an error (a deadlock or a lock wait timeout) answered the empty 404. It now answers OK, as every request with the correct secret does, and another request has the attempt.

This is issue #91 (2026-12-12), found by a CI run (`docs/MAINT73-20261212.md`).

### Maintenance task 72: CI drops the leg of PHP 8.4 with MariaDB 11.4 (this modified version)

CI tested four pairs, PHP 8.4 with MariaDB 11.4 among them. It now tests three: PHP 8.5 with MySQL 8.4, PHP 8.4 with MariaDB 10.11 and PHP 8.6 with MariaDB 11.4, which together test every supported PHP and database. PHP 8.4 with MariaDB 11.4 stays supported.

This is issue #88 (2026-12-12): the dropped leg tested no version the others do not (`docs/MAINT72-20261212.md`).

### Maintenance task 71: after the `v1.6.0` tag (this modified version)

After the tag, `dev` was still `1.6.0`, the release's version, and the changelog's `1.6.0` entry said "not yet cut". `dev` is now `1.6.1-dev`, the changelog dates `1.6.0` as its tag (2026-12-12), and the README names it as the latest release.

This is issue #87 (2026-12-12), the release checklist's first change after a release (`docs/MAINT71-20261212.md`).

### Maintenance task 70: the `1.6.0` release (this modified version)

Before the release, `dev` was `1.6.0-dev` and the latest release was `1.5.0`. The compatible module list was the one copied from Dragonsys/lotgd-modules at `cac09ca`.

The version is now `1.6.0`, released and tagged `v1.6.0` on `main`, and the notes are `docs/RELEASE-NOTES-1.6.0.md`. The compatible module list is copied from Dragonsys/lotgd-modules at `6552ad9` (313 modules).

This is issue #45 (2026-12-12), the release of tasks 34 to 69 (`docs/MAINT70-20261212.md`).

### Maintenance task 69: the release cut workflow makes Resurrection Enhanced's releases (this modified version)

The release cut workflow was still Resurrection's. It made releases titled "Legend of the Green Dragon - Resurrection <version>", tagged by `github-actions[bot]`, with a tag message from a checklist this repository no longer has, and the package's `INSTALL.txt` called a release "A release of Legend of the Green Dragon - Resurrection."

It now makes releases as `1.5.0` was made: "Resurrection Enhanced <version>" on `v<version>`, tagged by Dragonsys, with the message from `docs/RELEASE-CHECKLIST.md` and the package and its `.sha256` from `scripts/build-release-package.py`, on GitHub only. `INSTALL.txt` says "A release of Resurrection Enhanced."

This is issue #16 (2026-12-12), done before `1.6.0` is cut. `dev` stays `1.6.0-dev` (`docs/MAINT69-20261212.md`).

### Maintenance task 68: game pages show the whole scene, with blurred sides (this modified version)

On a game page whose middle column was wider than 960px, the 3:1 scene banner stayed 320px tall and trimmed its picture top and bottom, by about 15% each on a 1920px screen and about a quarter each on a 2560px screen.

A game page's banner now always shows the whole picture, up to 320px tall and centered. On a wider column the sides show a blurred, darkened copy of the same picture. The home page's full-width banner is unchanged.

This is issue #80 (2026-12-12). `dev` stays `1.6.0-dev`, because this is a changed behavior within the MINOR (`docs/MAINT68-20261212.md`).

### Maintenance task 67: a Privacy Policy page of the game's own (this modified version)

The game showed no privacy notice, and what it stores about a player was only in the host guide.

A Privacy Policy page (`privacy.php`), open to everyone, now says what the game stores, why and for how long. It is linked from every page's footer and from the home page. A signed-in player sees it as a game page, and "Return to the game" shows the page they came from again, its links working. A visitor sees it on the login page, in place of the welcome. The administrator edits it on Game, Privacy policy, in plain text with headings and lists and four placeholders filled from the settings (how long mail, comments and unused characters are kept, and the contact), and a button restores the default text. An edited text is kept in the new `game_texts` table (upgrade step `0014-game-texts`).

This is issue #18 (2026-12-11). `dev` stays `1.6.0-dev`, because this is a new feature within the MINOR (`docs/MAINT67-20261211.md`).

### Maintenance task 66: straight to new mail and new posts (this modified version)

New mail waited in the inbox among the old, and the village's new posts were marked but could be pages back, so a player paged through to find them.

While something is new, the village now shows "You have N new messages. Read the oldest new one" and "N new posts here. Jump to the oldest new one". The inbox offers "Read New Mail (N)", and a message offers "Next New Message". Opening a message marks only that one read, as before, and jumping to the posts marks nothing.

This is issue #30 (2026-12-11). `dev` stays `1.6.0-dev`, because this is a new feature within the MINOR (`docs/MAINT66-20261211.md`).

### Maintenance task 65: the graveyard shows a favor meter (this modified version)

A dead player saw the favor in the character panel and, on Ramius's answer, only the favors already within reach. What restoring the soul, haunting or the resurrection needed, and how far off it was, had to be guessed.

The graveyard, the Mausoleum and Ramius's answer now show the favor as a bar toward the resurrection's 100, and each favor action (restore the soul, haunt a foe, resurrection) with its cost and "Enough favor", "N more needed" or "Not needed". The actions and their costs are unchanged. Since task 156 the resurrection's price is the `resurrectionfavor` setting (100 by default), and haunting costs its own 25.

This is issue #26 (2026-12-11). `dev` stays `1.6.0-dev`, because this is a new feature within the MINOR (`docs/MAINT65-20261211.md`).

### Maintenance task 64: the village and the forest warn before forest fights left are lost (this modified version)

The forest fights a player had not used were lost when the new day set them afresh, with no word beforehand. Only the footer's time to the next new day hinted at it.

In the last hour before the new day, while forest fights are left, the village and the forest now show "You still have N forest fights left. The new day begins in 0h 42m, and fights left then are lost." Nothing else changes, and the fights are still set afresh at the new day.

This is issue #27 (2026-12-11). `dev` stays `1.6.0-dev`, because this is a new feature within the MINOR (`docs/MAINT64-20261211.md`).

### Maintenance task 63: the shops say how much gold an upgrade is short (this modified version)

Since maintenance task 60 an upgrade that the carried gold, the trade-in or the bank's gold could buy was marked. One that all of it together could not buy had no mark, and the player worked out the difference.

Such an upgrade is now marked "Upgrade: N gold short", N being its price less the carried gold, the trade-in and the bank's gold (a debt counts as none). The mark is quieter than the other marks, and buying is unchanged.

This is issue #25 (2026-12-11). `dev` stays `1.6.0-dev`, because this is a new feature within the MINOR (`docs/MAINT63-20261211.md`).

### Maintenance task 62: the scene banners show the whole picture (this modified version)

The scene banner at the top of a page was 240px tall (150px on a phone), and its picture was cropped to fill that strip, so on a wide page much of the picture's top and bottom was cut off.

The banner is now as tall as its picture's own shape needs at the card's width, up to 320px, so the whole picture shows wherever that fits (a card up to 960px wide, which covers phones and most game pages). A wider banner keeps the card's width at 320px tall and trims the picture evenly top and bottom, and is never letterboxed.

This is issue #67 (2026-12-11). `dev` stays `1.6.0-dev`, because this is a changed behavior within the MINOR (`docs/MAINT62-20261211.md`).

### Maintenance task 61: the daily maintenance goes on past a module's out-of-date record (this modified version)

The clean-up of old module settings and preferences (`module_delete_oldvalues()`) loaded every module whose stored record lists the section and read that section from its file. A file replaced without the module's upgrade, so that it no longer declares the section, or a file removed without the uninstall, was an undefined index or a missing file. That is fatal on Resurrection, so the whole daily maintenance stopped there (1.1.2 only warned).

Such a module is now skipped and its values are kept until the Modules page brings its record up to date, while every other module is cleaned as before. A module with nothing to keep no longer adds the previous query's count to the game log's total.

This is issue #65 (2026-12-10), found with the `shadestalk` module in my module test game. `dev` stays `1.6.0-dev`, because this is a fix (`docs/MAINT61-20261210.md`).

### Maintenance task 60: the weapon and armor shops mark the upgrades within reach (this modified version)

The shops listed the offered items. An item the carried gold plus the trade-in could buy was a link, and nothing said which items were better than the player's own or what the bank's gold would buy.

After the name of each offered item with more damage (or defense) than the player's own, there is now a mark: "Upgrade" when the carried gold plus the trade-in buys it now, or "Upgrade: N gold from the bank" when it needs that much of the bank's gold (a debt counts as none). Other items have no mark, and buying is unchanged. A row also no longer shrinks while the pointer is on an item's link, because the link keeps its 44px box on hover.

This is issue #24 (2026-12-10). `dev` stays `1.6.0-dev`, because this is a new feature within the MINOR (`docs/MAINT60-20261210.md`).

### Maintenance task 59: the Dark Horse Tavern lets you leave in one click (this modified version)

"Leave this place" (at the grove) and "Exit the tavern" (in the Main Room) each opened a page that asked again, "Leave the tavern", before the player left.

Both pages now carry the exit's form, and the nav link and its hotkey press it, so leaving takes one click, as the forest's choices do since maintenance task 45. Without the page script the link still opens the confirmation.

This is issue #19 (2026-12-10). `dev` stays `1.6.0-dev`, because this is a changed behavior within the MINOR (`docs/MAINT59-20261210.md`).

### Maintenance task 58: setup checks the database server's version (this modified version)

Setup's checks covered PHP, its settings, the configuration file and HTTPS, but not the database. Setup now also shows the database server and its version. MariaDB 10.11 or 11.4, or MySQL 8.4, is OK, and any other is a warning ("untested"), never a refusal. With no configuration file yet there is no connection, so the line is a note.

This is issue #60 (2026-12-10). `dev` stays `1.6.0-dev`, because this is a feature within the MINOR (`docs/MAINT58-20261210.md`).

### Maintenance task 57: the compatible module list can be updated from GitHub (this modified version)

The Modules page installed only the modules on the list a release bundled (`lib/compatible-modules.json`), so a module tested after the release waited for the next one.

A new setting, **Update the compatible module list from GitHub** (`modlist_update`, Server and mail, off by default), lets daily maintenance download Dragonsys/lotgd-modules's newest list once a day. A list is used only when its Ed25519 signature verifies against the public key the game ships and it passes every rule of the bundled list. It can only add versions the bundled list lacks, and these are kept in the new `compatible_list` table (upgrade step `0013-compatible-list` makes it). Settings' Updates section shows the download's state and last outcome. PHP's `sodium` and `openssl` extensions are needed for it, and are listed as suggested in `composer.json`.

This is issue #20 (2026-12-10): the list moved to lotgd-modules (maintenance task 53) so that it can change without a new game release. `dev` stays `1.6.0-dev`, because this is a feature within the MINOR (`docs/MAINT57-20261210.md`).

### Maintenance task 56: PHP 8.6 is supported (this modified version)

Only PHP 8.4 and 8.5 were supported. On PHP 8.6 every potion purchase at Cedrik's stopped with an HTTP 500 (`is_integer()`, which PHP 8.6 deprecates), and setup called 8.6 untested.

PHP 8.4, 8.5 and 8.6 are now supported and tested, with CI's fourth leg being PHP 8.6 with MariaDB 11.4. Cedrik's potions use `is_int()`, and setup warns only from PHP 8.7.

This is issue #57 (2026-12-10). `dev` stays `1.6.0-dev`, because this is a feature within the MINOR (`docs/MAINT56-20261210.md`).

### Maintenance task 55: an event started by a staff trigger no longer leaves the place's links refused (this modified version)

After a staff member's event trigger, an event that ends at once (chipmunks, for one) left the place drawn with links, Refresh among them, and a return page that repeated the trigger as a GET. Each was refused (403), and every sign-in went back to the refusal.

Once the trigger is accepted, the page's links and return page are now the place's own.

This is issue #55 (2026-12-10). `dev` stays `1.6.0-dev`, because this is a fix (`docs/MAINT55-20261210.md`).

### Maintenance task 54: a player with no kept page gets the corrupted-navs page (this modified version)

When a player had no kept page (no `accounts_output` row, which the user editor and character cleanup delete), `badnav.php` stopped with a fatal error, an HTTP 500 with no way back. The player now gets "Your Navs Are Corrupted" with the way back to the village (or the Shades).

This is issue #54 (2026-12-10). `dev` stays `1.6.0-dev`, because this is a fix (`docs/MAINT54-20261210.md`).

### Maintenance task 53: the compatible module list comes from lotgd-modules, copied in at each release (this modified version)

The compatible module list was PHP in this repository, `lib/compatible_modules.php`, remade by `scripts/build-compatible-modules.py` each time Dragonsys/lotgd-modules shipped modules.

The list is now Dragonsys/lotgd-modules's own `compatible-modules.json`, copied to `lib/compatible-modules.json` when a release is made (`scripts/update-compatible-modules.py`, with the commit and SHA-256 in `lib/compatible-modules.lock`). The game reads it as data and refuses the whole file if it breaks a rule of its format. An entry carries `min_game`, the oldest version of this game it works with, and one for a newer game is left out. The first copy, from lotgd-modules `cac09ca`, adds the 27 modules shipped on 2026-12-09, giving 238 modules and 449 versions.

This is issue #51 (2026-12-09): the list describes the modules, so it changes with them, and as data it can later be downloaded (issue #20). `dev` stays `1.6.0-dev`, because this is a changed behavior within the same MINOR (`docs/MAINT53-20261209.md`).

### Maintenance task 52: a test that every spend is behind a one-time token (this modified version)

Every spend was already a POST with a one-time action token, but nothing stopped a new one being added without it.

The game is unchanged. `tests/tooling/test_spend_guards.py` now lists every write that can lower a player's gold, gems, favor, bank gold, mount, points, turns, fights or charm, with the token that guards each price, and fails on one that is not listed or whose guard is gone.

This is issue #31 (2026-12-09). `dev` stays `1.6.0-dev`, since only a test was added (`docs/MAINT52-20261209.md`).

### Maintenance task 51: custom art, batch 3, every creature and the Green Dragon (this modified version)

Every seeded creature's portrait and the Green Dragon's were SVGs. All 288 seeded creatures and the Green Dragon now show images generated by Dragonsys from `assets/custom/` (WebP, 600x657), and the SVGs stay as the fallback.

This is issue #47, batch 3 (2026-12-12). `dev` stays `1.6.0-dev`, because this is a changed behavior within the same MINOR (`docs/MAINT51-20261212.md`).

### Maintenance task 50: custom art, batch 2, the races, the creature fallbacks and the scenes (this modified version)

The race portraits, the 10 creature fallbacks and the 20 scene banners were SVGs. Each is now art by Dragonsys in `assets/custom/` (WebP). The race portraits and fallbacks have a transparent edge around their arched frames, and the scenes are 1600x533, which the banner crops to fit, centered.

This is issue #47, batch 2 (2026-12-09). `dev` stays `1.6.0-dev`, because this is a changed behavior within the same MINOR (`docs/MAINT50-20261209.md`).

### Maintenance task 49: custom art, the training masters first (this modified version)

Every scene banner and portrait was one of the SVGs in `assets/`. A WebP or PNG by Dragonsys in `assets/custom/`, with the same folder and name, is now shown in place of the SVG, at its own size. The first are the 14 training masters' portraits, and everything else keeps its SVG.

This is issue #47 (2026-12-09): the game's art is to be replaced by Dragonsys's own, in batches. `dev` stays `1.6.0-dev`, because this is a changed behavior within the same MINOR (`docs/MAINT49-20261209.md`).

### Maintenance task 48: the training's menu once after a fight with your master (this modified version)

After a won or lost fight with your master, the menu listed Question Master, Challenge Master and Return to Degolburg twice, because the fight's outcome added them and then the end of the fight added them again.

The end of the fight now adds them only when the menu has none yet, so each shows once, and a challenge refused for want of experience still gets them.

This is issue #15, which I reported (2026-12-09). `dev` stays `1.6.0-dev`, because this is a fix within the same MINOR (`docs/MAINT48-20261209.md`).

### Maintenance task 45: fewer clicks in the forest (this modified version)

Each forest search and each secured event's choice was a link to a page with the one button that posted it. After a win, the next search went through the forest page, and a search that drew an event showed "Continue encounter", then "Continue this encounter?".

The forest page and the victory page now show the searches as buttons, and a menu link or hotkey whose form is on the page presses it (`data-rz-nav`). A search shows the event it draws, a secured event's entrance included, and an event's own choices are buttons too, each with its own action token (`forest-event-<action>`). Every action is still a POST with its tokens.

This was my request (2026-12-09): fewer clicks for a fight in the forest and for special events. `dev` stays `1.6.0-dev`, because this is a changed behavior within the same MINOR (`docs/MAINT45-20261209.md`).

### Maintenance task 44: the news page is a newspaper (this modified version)

The news page listed the day's news lines, newest first, 50 to a page.

Each day is now one issue of a newspaper named in Game Settings (`newspapername`, "The Degolburg Herald" by default), with one edition for each game day: a masthead, the realm's own date, a tally, a lead story and three sections (Front Page, Obituaries, The Training Grounds). A warrior's repeated deaths and level gains are drawn together, with each line in a fold. Each news line keeps when it was stored, in the news table's new `newstime` column, and upgrade step `0012-newspaper` adds it and the setting. Lines from before the step show in the day's first edition.

This was my request (2026-12-08), after lotgd.net's news page. `dev` stays `1.6.0-dev`, because this is a new feature within the same MINOR (`docs/MAINT44-20261208.md`).

### Maintenance task 43: The Reaper's Ledger (this modified version)

The news page listed the news lines, and nothing counted the realm's deaths and victories.

The news page's News section now links "The Reaper's Ledger" (`news.php?op=ledger`, with "Back to the News"), kept by the death overlord (`deathoverlord`, Ramius by default) "from the news of the realm". It has three ranked lists of ten: Killed By (the foes that killed the most warriors, with Slain and Souls), Deadliest Ground (where warriors died) and Champions of the Fields (the most victories over other warriors). It reads the news lines the forest, the Green Dragon and player fights already write (`lib/news_ledger.php`), so it counts only what the news still keeps. Nothing new is stored, and the rows are cached for ten minutes. A death a module reports in its own news line is not counted.

This was my request (2026-12-08), as on lotgd.net. `dev` stays `1.6.0-dev`, because this is a new feature within the same MINOR (`docs/MAINT43-20261208.md`).

### Maintenance task 42: the address bar without `c=` (this modified version)

After following a nav link, the address bar showed the link's `c=<page count>-<time>`.

Once a page has loaded, `assets/ui/behaviors.js` now rewrites the address bar without `c=` (`history.replaceState`: no new history entry, no reload). The links keep it, so a reload or an old address is still refused as before (`badnav.php`), and without the script nothing changes.

This was my request (2026-12-08): the counter is harmless but clutters the address. `dev` stays `1.6.0-dev` (`docs/MAINT42-20261208.md`).

### Maintenance task 41: the full width and the header's name (this modified version)

The header, the page frame and the footer stopped at 1440px and centered (`--width-container`), and the wordmark's second line read "Resurrection".

All three now take the window's width (`--width-container: none` in `assets/ui/tokens.css`), with the same side padding. The nav and character columns keep their widths and the content column takes the rest. The wordmark's second line reads "Resurrection Enhanced" in the page and popup headers and in the safe frame's. Task 144 later replaced the text wordmark with a banner.

These were my requests (2026-12-08). `dev` stays `1.6.0-dev`, because this is a changed behavior within the same MINOR (`docs/MAINT41-20261208.md`).

### Maintenance task 40: the home page's new layout (this modified version)

The sign-in page was a page of the game's frame: its text and the sign-in form in the content column, its links (Create a character among them) in the nav column, and the online list in the character column.

Under the village scene there is now a welcome on the left (the time in the village, "The realm is waiting.", the game in a sentence and the login banner) and a sign-in card on the right. The card has "Enter the realm", any message, the form, the forgot-password link while account mail is on, "New here?" and a Create a character button (access key C), with the server-full notice in the form's place while the realm is full. Below come a row of cards (the next new day, the newest resident, the most recent hero, who is online now), what modules add through the `index` hook, and the version line. The page's other links stay navs with their hotkeys, shown as a row under the content, and the character column is hidden on this page. On a phone everything stacks.

This was my request (2026-12-08): the layout of lotgd.net's home page, not its colors. `dev` stays `1.6.0-dev`, because this is a changed behavior within the same MINOR (`docs/MAINT40-20261208.md`).

### Maintenance task 38: 1.1.2's README.txt leaves the web root (this modified version)

`README.txt`, 1.1.2's own readme, was in the release package's `upload/` and served with the game.

It is no longer uploaded. The package keeps it only beside `upload/`, the host guide lists it under "Do not upload" and "Refused", and the sample server rules refuse `/README.txt`. The file itself is unchanged in the repository. An upgrade does not remove files, so on a server that has it the host deletes it.

This was my request (2026-12-08), since `README.md` already describes the game. `dev` stays `1.6.0-dev` (`docs/MAINT38-20261208.md`).

### Maintenance task 36: "Down for Maintenance" while an upgrade is pending (this modified version)

While the database was behind the files, every page showed 1.1.2's "Upgrade Needed" with three lines of operator instructions (the command, `--dry-run`, `setup.php`) and "just sit tight", to players too.

Every page now shows "Down for Maintenance". Players read that the game is down for maintenance while an upgrade is applied and that the page takes them back when it is done. One line for administrators links the upgrade page, `setup.php`, and names the command and the host guide. The game stays closed until the upgrade is done, as before. `setup.php` still asked for a top administrator's login and a one-time token file, and I kept both (2026-12-08). Since task 114 an upgrade asks for the login and password only, while an install still needs the file. Since task 148 staff can put up the same page on purpose, with the maintenance switch.

This was my request (2026-12-08): the site should hold everyone at a maintenance message until an administrator completes the upgrade. No stored row changes, and `dev` stays `1.6.0-dev` (`docs/MAINT36-20261208.md`).

### Maintenance task 35: the source code address defaults to this version's repository (this modified version)

The source code address (`sourceurl`), which every footer's version line links and which the pages use to link the documents (the host guide, the release notes, the license files), defaulted to Resurrection's repository (`https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection`). That repository holds neither this version's source nor its tags, so the link showed other code and a document link at `v1.5.0` found no page.

The default is now this version's repository (`https://github.com/Dragonsys/lotgd-resurrection-enhanced`). The fresh install stores it, the game reads it when no valid address is stored, and the release package's `INSTALL.txt` links its host guide there. Upgrade step `0011-own-source-url` stores it where a game still holds exactly the old default, or has no row, and an address a host set is kept. The credit to Resurrection keeps its three links.

This was my request (2026-12-08), after maintenance task 34: the links should follow this version's repository. `dev` stays `1.6.0-dev`, because this is a changed behavior within the same MINOR (`docs/MAINT35-20261208.md`).

### Maintenance task 34: the update check asks this version's releases (this modified version)

Daily maintenance asked GitHub for Resurrection's latest release (`/repos/jimlunsford/legend-of-the-green-dragon-resurrection/releases/latest`). Its numbers are upstream's, so this version, ahead of them, never heard of its own releases, and the notice read "Resurrection X.Y.Z is available."

It now asks for this modified version's latest release (`/repos/Dragonsys/lotgd-resurrection-enhanced/releases/latest`), and the notice, Staff home and the Settings checklist name "Resurrection Enhanced X.Y.Z". The answer is checked as before: a full release whose page is in that repository. It is still a notice only, and nothing is downloaded or installed. A configuration file's `UPDATE_CHECK_URL` still wins.

This was my request (2026-12-08): the check should follow this version's repository. `dev` is `1.6.0-dev`, because this is a changed behavior (SemVer MINOR). No stored row changes, and the next check replaces the stored result (`docs/MAINT34-20261208.md`).

### Maintenance task 33: after the `v1.5.0` tag (this modified version)

The `1.5.0` cut is recorded and `dev`, made again from `main`, is `1.5.1-dev` (2026-12-08, `docs/MAINT33-20261208.md`).
The footer and the home page show "Resurrection Enhanced 1.5.1-dev". No game behavior changes; no stored row changes.

### Maintenance task 32: the `1.5.0` release (this modified version)

The version is `1.5.0`, the first release of Resurrection Enhanced, merged from `dev` into `main` and tagged `v1.5.0`
(2026-12-08, `docs/MAINT32-20261208.md`, `docs/RELEASE-NOTES-1.5.0.md`). The footer and the home page show
"Resurrection Enhanced 1.5.0". No game behavior changes; no stored row changes, so no upgrade step.

### Maintenance task 31: `1.5.0-dev` and the `dev` branch (this modified version)

The version moves from `1.1.1-dev` to `1.5.0-dev`, this modified version's own numbers from then on, following SemVer
2.0.0, and work moves to a `dev` branch with a pull request for every change (2026-12-08, `docs/MAINT31-20261208.md`).
The footer and the home page show "Resurrection Enhanced 1.5.0-dev". No game behavior changes; no stored row changes,
so no upgrade step.

### Maintenance task 30: the credit to Resurrection in the version line (this modified version)

The line "A Phoenix 2:33 LLC Project by Jim Lunsford" becomes a credit identifying the use of Resurrection, "based on
Resurrection by Phoenix 2:33 LLC and Jim Lunsford", in the version line (2026-12-08, `docs/MAINT30-20261208.md`). I
asked for it, and it is a change of this modified version, not of Resurrection. Nothing
stored changes, so there is no upgrade step, and the version stays `1.1.1-dev`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The credit to Resurrection (the template, `src/Ui/SafeFrame.php`, `lib/template.php`) | None | Until this task "A Phoenix 2:33 LLC Project by Jim Lunsford", two links, its own line in the footer and the popup footer. Now "based on Resurrection by Phoenix 2:33 LLC and Jim Lunsford", three links: in the footer's version line, and in the popup footer on its own line after "Resurrection Enhanced, " (since maintenance task 99 only a module's own small-frame page uses the popup footer). The template check looks for the new credit and its links in both | My wording: this version is a derivative of Resurrection, and section 4(d) names "a credit identifying the use of the Work in the Derivative Work"; both names and links are kept | `test_ui_template.py`, `test_safe_frame.py`, `TemplateRenderTest.php`, `StaffShellTemplateTest.php`, `PopupAdminRenderTest.php` and the page tests that count the credit |

### Maintenance task 29: the version line linked whole (this modified version)

The footer's version line is the name and the version, one link to the source, without the base (2026-12-08,
`docs/MAINT29-20261208.md`). This was my request and belongs to this modified version, not to
Resurrection. No stored row changes, so there is no upgrade step, and the version stays `1.1.1-dev`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The footer's version line and the home page's (`src/Version.php`, `lib/source_link.php`, `lib/pageparts.php`, the template) | "Version: 1.1.2 Dragonprime Edition" and "View PHP Source" | From task 28 "Version: Resurrection Enhanced 1.1.1-dev, based on LoGD 1.1.2", the name linked. Now "Version: Resurrection Enhanced 1.1.1-dev", the name and the version linked; `{version}` is filled with nothing, as 1.1.2's template check still requires the tag. The credits, the license block and the attribution line unchanged | My wording; the original authors' copyright line on every page and the About page still credit the base | `test_operator_pages.py`, `test_web_application.py`, `test_web_ops_http.py`, `test_ui_template.py`, `test_about_pages_http.py`, `StaffShellTemplateTest.php` |

### Maintenance task 28: the version line and the green L icon (this modified version)

The footer's version line names this modified version and links its source, and the game's icon is a green L
(2026-12-08, `docs/MAINT28-20261208.md`). I asked for both, and they are changes of this
modified version, not of Resurrection. No stored row changes, so there is no upgrade step, and the version stays
`1.1.1-dev`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The footer's version and source link (`src/Version.php`, `lib/source_link.php`, the template) | "Version: 1.1.2 Dragonprime Edition" and "View PHP Source", opening `source.php` | Until this task "Version: Resurrection 1.1.1-dev, based on LoGD 1.1.2 Dragonprime Edition" and "View PHP Source" opening `sourceurl`. Now "Version: Resurrection Enhanced 1.1.1-dev, based on LoGD 1.1.2", the name opening `sourceurl`; the credits, the license block and the attribution line unchanged | My naming; `LICENSE.txt` does not require the source on the source display link | `test_operator_pages.py`, `test_web_application.py`, `StaffShellTemplateTest.php` |
| The game's icon (`favicon.ico` and the rest) | 1.1.2's favicon | Until this task the dragon eye, drawn by Chromium. Now a green L, drawn by `scripts/art/build_favicon.py` itself | My choice | `test_favicon.py` |

### Maintenance task 27: blue palette (this modified version)

The site's colors change from the browns of Phase 5 to midnight blue, the gold accent kept (2026-12-07,
`docs/MAINT27-20261207.md`). This too was my request, and it is a change of this modified version,
not of Resurrection. No stored row changes, so there is no upgrade step, and the version stays `1.1.1-dev`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| The palette (`assets/ui/tokens.css`) | Each skin's own colors | Until this task the warm browns of the one UI. Now the nine surface, border and text tokens are midnight blue, the accent and status colors unchanged, every contrast rule still met | My choice of a blue scheme | `docs/UI-DESIGN-SPEC.md`, "Palette"; `test_ui_tokens.py` |
| The portraits' backdrops and four icons (`assets/portraits/`, `assets/icons/`) | No portraits or icons | A blue arch, blue halos for the six brown creature types, and the icons in the new muted and text colors; the scenes and the tab icon unchanged | To match the palette. Since maintenance tasks 49 to 51 these SVGs are the fallback behind images generated by Dragonsys | `scripts/art/build_creature_portraits.py`, `assets/README.md`; `test_art.py`, `test_portraits.py` |

### Maintenance task 26: compatible modules install (this modified version)

The modules of Dragonsys/lotgd-modules that are converted and tested for Resurrection install from the Modules page
when their files are exactly the tested ones (2026-12-07, `docs/MAINT26-20261207.md`). I
asked for it as a change of this modified version, not of Resurrection. No stored row
changes, so there is no upgrade step, and the version stays `1.1.1-dev`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| Installing a module that is not bundled (`modules.php`, `lib/module_manager.php`) | Any module file in `modules/` could be installed | Until this task only the 24 bundled modules installed. Now a module on the compatible module list (`lib/compatible_modules.php`, made by `scripts/build-compatible-modules.py`; since maintenance task 53 `lib/compatible-modules.json`, copied from lotgd-modules by `scripts/update-compatible-modules.py`) installs, activates, reinstalls and uninstalls too, when every PHP file of a listed version is in the game folder with its listed SHA-256 (`resurrection_module_compatible()`), checked before the module is loaded; installing also checks the version it declares. A module that is not listed, or whose files differ, is listed with the reason and never loaded | Hosts can run the modules converted and tested for Resurrection, and only the code that was tested | `lib/module_compatibility.php`, `lib/compatible_modules.php`, `scripts/build-compatible-modules.py`; `ModuleCompatibilityTest.php`, `test_compatible_modules_http.py` |

### Maintenance task 25: the Dragon Point page with a module's requirement, and a module's preferences in Preferences (this modified version)

Two core defects, found while converting other modules for Resurrection and fixed on 2026-12-07
(`docs/MAINT25-20261207.md`). Each was read against 1.1.2's code at the tag: 1.1.2 had neither, both came with the
modern core (the Dragon Point authority of 2026-10-03, `7c3c127`, and the preference namespace check of 2026-09-13,
`3bc0951`). Nothing is checked less than before. No stored row changes, so no upgrade step. The version stays
`1.1.1-dev`.

| What | 1.1.2 | Resurrection | Why | Record |
|---|---|---|---|---|
| A module hooked on `dkpointlabels` or `pdkpointrecalc` that declares a requirement (`requires` in `_getmoduleinfo()`), on the Dragon Point page (`resurrection_dragon_point_schema()`, `lib/dragon_points.php`) | `newday.php` called the hook as any page does; the module was loaded and its requirement checked | Until this task the schema cleared the record of loaded modules to an empty array before it called the hooks; loading the module checked its requirement through `module_status()`, which reads both halves of the record (`[0]`, ordinary loads, and `[1]`, a module manager's), and the missing half stopped the page ("Undefined array key 0"). Now it clears both halves, as `lib/modules.php` starts the record and New Day's reset (`lib/newday_daily.php`) clears it. A module with no requirement, as every bundled one, was never affected | A defect: no module with a requirement could add a Dragon Point choice or recalculation | `lib/dragon_points.php`; `ModuleDragonPointHookTest.php` |
| A module's `user_` and `check_` preferences on Preferences (`prefs.php`) | Shown under the module's titles (a `check_` one when `checkuserpref` allowed it) and saved as posted with `set_module_pref()`, `notifyuserprefchange` told first; a value was not checked against its type | Until this task every posted one was refused, 400 "Unsupported user preference descriptor.", before anything was written, so the page showed fields no player could save. Now each posted one is checked before anything is written: the module active, the preference declared and shown to this player (the same `checkuserpref` call the page makes), and the value fitting the type the page showed (`SettingDescriptor`, as module settings and the user editor check them); one that does not fit refuses the whole save with the page's "not valid" refusal, a type with no parser is still refused, and a type that is shown but never saved (`viewonly`, `hidden`, ...) is left out. A value equal to the one the player has is not written, as 1.1.2 compared it with the form's old values. The page reads the player's stored values with the module and the account bound, not pasted into the SQL. A `check_` preference with no default no longer stops the page | A defect: the namespace check of 2026-09-13 refused them all until "their value descriptor has a typed parser", and the typed parser came later (`SettingDescriptor`) without being used here | `prefs.php`, `lib/prefs_module.php`, `docs/MODULE-AUTHOR-GUIDE.md`, `docs/SECURITY-STATUS.md`, `docs/RESCAN-TASK3-20261023.md`; `ModulePlayerPrefsTest.php`, `test_module_prefs_http.py` |
