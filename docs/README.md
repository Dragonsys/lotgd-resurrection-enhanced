# Documents

The documents for Legend of the Green Dragon - Resurrection. There are two kinds:

- **Living documents** are guides and references that describe the game and the project as they are now. A change to
  what they describe updates them in the same commit.
- **Records** are evidence of a task, a phase or a checkpoint, written when the work was done. They are kept as
  written: later facts are added to the end, never rewritten. They link to each other by path, so no file here is moved
  or renamed.

The project's overview is the [README](../README.md); the plan and its progress are in [ROADMAP.md](ROADMAP.md);
every release and test build, with its date and notes, is in [CHANGELOG.md](CHANGELOG.md). Since maintenance task 37
these two, [SECURITY.md](SECURITY.md) (how to report a security problem), [CONTRIBUTING.md](CONTRIBUTING.md) (how to
report a bug or send a change) and [PROVENANCE.md](PROVENANCE.md) (where the code came from) are in this folder; they
were in the repository's root before.
`tests/tooling/test_doc_links.py` checks that every file in this folder is listed here exactly once and that the links
in the living documents resolve.

## Start here

- [HOST-GUIDE.md](HOST-GUIDE.md): how to run the game on a web server, with a shell or with only a hosting panel.
- [RELEASE-NOTES-1.0.0.md](RELEASE-NOTES-1.0.0.md): the first release, `1.0.0`, released on 2026-11-21: what
  Resurrection is, what changed from 1.1.2 and since rc.5, how to install and upgrade, and the known issues.
- [RELEASE-NOTES-1.1.0.md](RELEASE-NOTES-1.1.0.md): the notes for `1.1.0`, the latest release, released on
  2026-12-05, the release after `1.0.0` (there is no `1.0.1`): what changed since `1.0.0`, how to upgrade from `1.0.0`
  and from the test builds, the known issues and the public hosting status.
- [CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md): every deliberate change from LoGD 1.1.2 that a player, administrator
  or host can notice: the old behavior, the new behavior and why.
- [HOW-IT-WAS-BUILT.md](HOW-IT-WAS-BUILT.md): who did what and when, by the Git history; how a task ran; the numbers
  with their sources; what the checks caught and what went wrong.

## Reference

Living documents.

- [ARCHITECTURE.md](ARCHITECTURE.md): a map of the code: the request path, `lib/` and `src/`, the template, modules,
  settings, upgrades, install, mail, daily maintenance, security, tests and CI.
- [MODERN-INSTALLATION.md](MODERN-INSTALLATION.md): play on your own computer with Docker, and how the install and
  upgrade commands behave, for development.
- [SUPPORTED-PLATFORMS.md](SUPPORTED-PLATFORMS.md): the PHP and database versions the project supports and tests.
- [VERSIONING.md](VERSIONING.md): the version number, test builds, releases and upgrades between them.
- [RC-CUT-CHECKLIST.md](RC-CUT-CHECKLIST.md): how a test build or release is cut, with the record of each cut.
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
the repository's page. They show the game's text and interface (`LICENSE.txt`) and Resurrection's art (CC BY-SA 4.0,
`assets/LICENSE`); the social preview is made from that art.

- [images/village.png](images/village.png): the village square, at desktop width.
- [images/forest-fight.png](images/forest-fight.png): a forest encounter.
- [images/battle-screen.png](images/battle-screen.png): the battle screen after a round, with special abilities.
- [images/green-dragon.png](images/green-dragon.png): the fight with the Green Dragon.
- [images/phone.png](images/phone.png): the village and a fight on a phone.
- [images/social-preview.png](images/social-preview.png): the 1280 x 640 social preview.

## Records

Kept as written. Dates are when the work was done.

Some records have no date in their name, because they were written to be kept up to date while their work went on.
That work is over, so they are records now, among them `COMPATIBILITY-STATUS.md`, `CHARACTERIZATION-PLAN.md`, `DESCENDANT-RESEARCH.md` and
`ENGINEERING-VALIDATION.md`, and the Phase 3 audit and authority documents. One record still grows:
`SERIALIZED-STATE-AUDIT.md` gets new inventory rows when the code it counts changes (`CLAUDE.md`).

### Foundation (2026-09-13)

- [FOUNDATION-CHECKPOINT-20260913.md](FOUNDATION-CHECKPOINT-20260913.md): the foundation checkpoint: the 1.1.2 source
  preserved with its provenance, historical tag and manifests (2026-09-13).
- [CHARACTERIZATION-PLAN.md](CHARACTERIZATION-PLAN.md): the plan for characterizing 1.1.2's behavior in a private lab
  (2026-09-13). The lab was never needed; the plan is a record.
- [DESCENDANT-RESEARCH.md](DESCENDANT-RESEARCH.md): research into later LoGD versions and forks (2026-09-13).
- [MODERNIZATION-PRINCIPLES.md](MODERNIZATION-PRINCIPLES.md): the principles of Phases 1 to 4, with the direction
  changes of 2026-10-30 and 2026-11-05 added at the end (2026-09-13 to 2026-11-05).
- [COMPATIBILITY-STATUS.md](COMPATIBILITY-STATUS.md): the compatibility ledger for modern PHP and databases
  (2026-09-13 to 2026-10-29). Superseded by the phase records and the security status record under Reference.

### Phases 1 and 2: a modern base (2026-09-13)

- [MODERN-CORE-CHECKPOINT-20260913.md](MODERN-CORE-CHECKPOINT-20260913.md): Phase 1, the first modern engineering
  base: PHP and database compatibility, PDO, CI and static analysis (2026-09-13).
- [MODERN-CORE-CHECKPOINT-20260913-PHASE2.md](MODERN-CORE-CHECKPOINT-20260913-PHASE2.md): Phase 2, strict fresh
  install, modern credentials, sessions and CSRF, all 24 bundled modules installable (2026-09-13).
- [ENGINEERING-VALIDATION.md](ENGINEERING-VALIDATION.md): the validation tooling and its limits, as of Phases 1 to 3
  (2026-09-13 to 2026-10-15).
- [REQUEST-SEMANTICS.md](REQUEST-SEMANTICS.md): the raw HTTP request contract that replaced 1.1.2's magic quotes and
  global escaping (2026-09-13 to 2026-10-24).

### Phase 3: every trust boundary closed (2026-09-13 to 2026-10-23)

- [MODERN-CORE-CHECKPOINT-20260913-PHASE3.md](MODERN-CORE-CHECKPOINT-20260913-PHASE3.md): the Phase 3 checkpoint
  (2026-09-13).
- [MODERN-CORE-CHECKPOINT-20260913-PHASE3-CLOSURE.md](MODERN-CORE-CHECKPOINT-20260913-PHASE3-CLOSURE.md): the Phase 3
  security closure continuation (2026-09-13 onward).
- [CORE-ROUTE-SECURITY.md](CORE-ROUTE-SECURITY.md): core route security, route by route (2026-09-14 to 2026-10-24).
- [SPECIALTY-EXECUTION-REPORT-20260914.md](SPECIALTY-EXECUTION-REPORT-20260914.md): the specialty execution report
  (2026-09-14).
- [SPECIALTY-COMBAT-ACCOUNTING.md](SPECIALTY-COMBAT-ACCOUNTING.md): specialty combat accounting (2026-09-14).
- [SPECIALTY-AUTHORITY.md](SPECIALTY-AUTHORITY.md): the shipped specialties' authority (2026-09-14).
- [SPECIALTY-ADVERSE-ACCOUNTING-20260915.md](SPECIALTY-ADVERSE-ACCOUNTING-20260915.md): specialty adverse accounting
  (2026-09-15).
- [DRAGON-AUTHORITY-20260926.md](DRAGON-AUTHORITY-20260926.md): the Green Dragon fight and the progression after it
  (2026-09-26).
- [DARK-ARTS-COMPANION-20260927.md](DARK-ARTS-COMPANION-20260927.md): the Dark Arts companion boundary (2026-09-27).
- [GRAVEYARD-COMBAT-AUTHORITY-20260927.md](GRAVEYARD-COMBAT-AUTHORITY-20260927.md): graveyard torment combat
  (2026-09-27).
- [MYSTICAL-POWERS-20260927.md](MYSTICAL-POWERS-20260927.md): Mystical Powers (2026-09-27).
- [ORDINARY-FOREST-COMBAT-20260927.md](ORDINARY-FOREST-COMBAT-20260927.md): ordinary forest combat (2026-09-27).
- [PHASE3-RECOVERY-20260927.md](PHASE3-RECOVERY-20260927.md): recovery and specialty evidence (2026-09-27).
- [PVP-COMBAT-AUTHORITY-20260927.md](PVP-COMBAT-AUTHORITY-20260927.md): player-versus-player combat (2026-09-27).
- [TRAINING-MASTER-AUTHORITY-20260927.md](TRAINING-MASTER-AUTHORITY-20260927.md): training and master combat
  (2026-09-27).
- [DRAGON-POINT-AUTHORITY-20261003.md](DRAGON-POINT-AUTHORITY-20261003.md): New Day Dragon Point allocation
  (2026-10-03).
- [NEWDAY-DAILY-RESET-AUTHORITY-20261003.md](NEWDAY-DAILY-RESET-AUTHORITY-20261003.md): the New Day daily reset
  (2026-10-03).
- [NEWDAY-GRAVEYARD-CI-CORRECTION-20261003.md](NEWDAY-GRAVEYARD-CI-CORRECTION-20261003.md): a New Day graveyard fixture
  correction (2026-10-03).
- [MAIL-AUTHORITY-20261004.md](MAIL-AUTHORITY-20261004.md): player mail (2026-10-04).
- [RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md](RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md): Ramius's early
  resurrection (2026-10-04).
- [BANK-AUTHORITY-20261015.md](BANK-AUTHORITY-20261015.md): the bank (2026-10-15).
- [CLAN-MEMBERSHIP-AUTHORITY-20261015.md](CLAN-MEMBERSHIP-AUTHORITY-20261015.md): clan membership (2026-10-15).
- [CLAN-TEXT-MODERATION-AUTHORITY-20261015.md](CLAN-TEXT-MODERATION-AUTHORITY-20261015.md): clan text and moderation
  (2026-10-15).
- [EQUIPMENT-PURCHASE-AUTHORITY-20261015.md](EQUIPMENT-PURCHASE-AUTHORITY-20261015.md): weapon and armor purchases
  (2026-10-15).
- [INN-ECONOMY-AUTHORITY-20261015.md](INN-ECONOMY-AUTHORITY-20261015.md): the inn's economy (2026-10-15).
- [PETITION-ADMIN-AUTHORITY-20261015.md](PETITION-ADMIN-AUTHORITY-20261015.md): petition administration
  (2026-10-15).
- [BUNDLED-MODULE-CERTIFICATION.md](BUNDLED-MODULE-CERTIFICATION.md) and
  [BUNDLED-MODULE-CERTIFICATION.json](BUNDLED-MODULE-CERTIFICATION.json): the certification of the 24 bundled
  modules, 24 PASS, and its data (2026-09-13 to 2026-10-15).
- [BAN-ADMIN-AUTHORITY-20261016.md](BAN-ADMIN-AUTHORITY-20261016.md): ban administration (2026-10-16).
- [BAN-MESSAGE-AND-ID-COOKIE-20261016.md](BAN-MESSAGE-AND-ID-COOKIE-20261016.md): the ban message and the player ID
  cookie (2026-10-16).
- [BIO-DONATION-ADMIN-AUTHORITY-20261016.md](BIO-DONATION-ADMIN-AUTHORITY-20261016.md): bio moderation and donation
  administration (2026-10-16).
- [CI-ROLLOVER-STABILITY-20261016.md](CI-ROLLOVER-STABILITY-20261016.md): CI stability across the game-day rollover
  (2026-10-16).
- [CONTENT-EDITORS-PART1-AUTHORITY-20261016.md](CONTENT-EDITORS-PART1-AUTHORITY-20261016.md): content editors, part 1:
  weapons, armor, taunts and titles (2026-10-16).
- [CONTENT-EDITORS-PART2-AUTHORITY-20261016.md](CONTENT-EDITORS-PART2-AUTHORITY-20261016.md): content editors, part 2:
  creatures and masters (2026-10-16).
- [HAUNT-AUTHORITY-20261016.md](HAUNT-AUTHORITY-20261016.md): haunting (2026-10-16).
- [RESTORE-PREFS-AUTHORITY-20261016.md](RESTORE-PREFS-AUTHORITY-20261016.md): soul restoration and new-account
  preferences (2026-10-16).
- [STABLES-AUTHORITY-20261016.md](STABLES-AUTHORITY-20261016.md): the stables (2026-10-16).
- [USER-EDITOR-AUTHORITY-20261016.md](USER-EDITOR-AUTHORITY-20261016.md): the user editor, part 1 (2026-10-16).
- [COMPLETION-REPORTING-20261017.md](COMPLETION-REPORTING-20261017.md): truthful completion reporting (2026-10-17).
- [CONTENT-EDITORS-PART3-AUTHORITY-20261017.md](CONTENT-EDITORS-PART3-AUTHORITY-20261017.md): content editors, part 3:
  mounts, companions and the bio page (2026-10-17).
- [DELETION-EXPIRATION-AUTHORITY-20261017.md](DELETION-EXPIRATION-AUTHORITY-20261017.md): account deletion and
  expiration cleanup (2026-10-17).
- [MODULE-MANAGER-AUTHORITY-20261017.md](MODULE-MANAGER-AUTHORITY-20261017.md): the module manager and the remaining
  preference editors (2026-10-17).
- [SERIALIZED-SCHEMAS-PART1-20261017.md](SERIALIZED-SCHEMAS-PART1-20261017.md): serialized business schemas, part 1
  (2026-10-17).
- [SERIALIZED-SCHEMAS-PART2-20261018.md](SERIALIZED-SCHEMAS-PART2-20261018.md): part 2, buffs and mount buffs
  (2026-10-18).
- [SERIALIZED-SCHEMAS-PART3-20261022.md](SERIALIZED-SCHEMAS-PART3-20261022.md): part 3, suspended buffs and
  companions (2026-10-22).
- [SERIALIZED-SCHEMAS-PART4-20261022.md](SERIALIZED-SCHEMAS-PART4-20261022.md): part 4, general combat state
  (2026-10-22).
- [SERIALIZED-SCHEMAS-PART5-20261022.md](SERIALIZED-SCHEMAS-PART5-20261022.md): part 5, news arguments, other state,
  MoTD, payment log and comment moderation (2026-10-22).
- [SERIALIZED-STATE-AUDIT.md](SERIALIZED-STATE-AUDIT.md): the serialized-state audit; its inventory rows are updated
  when that code changes (`CLAUDE.md`) (2026-09-14 onward).
- [EXPRESSION-EVALUATION-AUDIT.md](EXPRESSION-EVALUATION-AUDIT.md): the audit that replaced every `eval()`
  (2026-09-13).
- [RESCAN-TASK2-20261022.md](RESCAN-TASK2-20261022.md): the final rescan, task 2: admin tools and small leftovers
  (2026-10-22).
- [ROUTE-INVENTORY-20261022.md](ROUTE-INVENTORY-20261022.md): every route, who reaches it and whether it changes
  state (2026-10-22).
- [RESCAN-TASK3-20261023.md](RESCAN-TASK3-20261023.md): the final rescan, task 3: the repair path, the SQL sweep and
  referer tracking (2026-10-23).
- [PHASE3-MERGE-GATE-20261023.md](PHASE3-MERGE-GATE-20261023.md): the merge gate for PR #1 (2026-10-23).

### Phase 4: release foundation (2026-10-24 to 2026-10-30)

- [UNNECESSARY-FILES-20261024.md](UNNECESSARY-FILES-20261024.md): the unnecessary files removed, with the license and
  dead-weight work (2026-10-24).
- [PHASE4-TASK1B-FRESH-INSTALL-20261029.md](PHASE4-TASK1B-FRESH-INSTALL-20261029.md): a fresh install ready to play
  (2026-10-29).
- [PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md](PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md): the version number and the
  upgrade system (2026-10-29).
- [PHASE4-TASK3-LOCAL-SETUP-20261029.md](PHASE4-TASK3-LOCAL-SETUP-20261029.md): one-command local play (2026-10-29).
- [PHASE4-OUTPUT-BUFFERING-FIX-20261029.md](PHASE4-OUTPUT-BUFFERING-FIX-20261029.md): the game no longer depends on
  PHP's output buffering (2026-10-29).

### Phase 5: Resurrection UI (2026-10-30 to 2026-11-05)

- [PHASE5-SUMMARY-20261105.md](PHASE5-SUMMARY-20261105.md): what Phase 5 changed, task by task (2026-11-05). Start
  here for Phase 5.
- [PHASE5-TASK1-DIRECTION-20261030.md](PHASE5-TASK1-DIRECTION-20261030.md): the new direction, governance and UI plan
  (2026-10-30).
- [PHASE5-UI-PLAN-20261030.md](PHASE5-UI-PLAN-20261030.md): the UI plan (2026-10-30).
- [PHASE5-TASK2-TOKENS-20261030.md](PHASE5-TASK2-TOKENS-20261030.md): design tokens, fonts and color codes
  (2026-10-30).
- [PHASE5-TASK3-TEMPLATE-20261030.md](PHASE5-TASK3-TEMPLATE-20261030.md): the new template and base layout
  (2026-10-30).
- [PHASE5-TASK4-HEADER-FOOTER-20261030.md](PHASE5-TASK4-HEADER-FOOTER-20261030.md): header, footer and the
  attribution line (2026-10-30).
- [PHASE5-TASK5-IMAGES-20261030.md](PHASE5-TASK5-IMAGES-20261030.md): the image pipeline and the first art
  (2026-10-30).
- [PHASE5-TASK6-NAVIGATION-20261030.md](PHASE5-TASK6-NAVIGATION-20261030.md): navigation (2026-10-30).
- [PHASE5-TASK7-CHARACTER-PANEL-20261030.md](PHASE5-TASK7-CHARACTER-PANEL-20261030.md): the character panel
  (2026-10-30).
- [PHASE5-TASK8-PHONE-20261031.md](PHASE5-TASK8-PHONE-20261031.md): the phone layout (2026-10-31).
- [PHASE5-TASK9-FORMS-20261031.md](PHASE5-TASK9-FORMS-20261031.md): forms, buttons and tables (2026-10-31).
- [PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md](PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md): the battle screen,
  commentary and shop lists (2026-10-31).
- [PHASE5-TASK11-POPUPS-ADMIN-20261101.md](PHASE5-TASK11-POPUPS-ADMIN-20261101.md): popups and the admin screens
  (2026-11-01).
- [PHASE5-TASK12-SCENES-20261105.md](PHASE5-TASK12-SCENES-20261105.md): location scenes (2026-11-05).
- [PHASE5-TASK13-ICONS-20261105.md](PHASE5-TASK13-ICONS-20261105.md): icons, date-proof tests and shard balance
  (2026-11-05).
- [PHASE5-TASK14-PORTRAITS-20261105.md](PHASE5-TASK14-PORTRAITS-20261105.md): creature and master portraits
  (2026-11-05).
- [PHASE5-TASK15-REMOVE-SKINS-20261105.md](PHASE5-TASK15-REMOVE-SKINS-20261105.md): the 1.1.2 skins and skin selection
  removed (2026-11-05).
- [PHASE5-CLOSEOUT-20261105.md](PHASE5-CLOSEOUT-20261105.md): the close-out: the safe credit frame and the unused
  images (2026-11-05).

### Phase 6: release readiness (2026-11-06 to 2026-11-21)

- [PHASE6-RC-READINESS-20261106.md](PHASE6-RC-READINESS-20261106.md): task 1, the readiness review and its ranked gap
  list (2026-11-06).
- [PHASE6-TASK2-FIXES-20261106.md](PHASE6-TASK2-FIXES-20261106.md): task 2, crash fixes, the CI pin and the first
  administrator's flags (2026-11-06).
- [PHASE6-TASK3-HARDENING-20261106.md](PHASE6-TASK3-HARDENING-20261106.md): task 3, security headers, the Content
  Security Policy, internal files refused and the configuration file's place (2026-11-06).
- [PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md](PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md): task 4, the design and threat
  model for web install, upgrade and maintenance (2026-11-06).
- [PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md](PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md): task 5a, the shared
  services, the operator frame and web maintenance (2026-11-06).
- [PHASE6-TASK5B-SETUP-PAGE-20261106.md](PHASE6-TASK5B-SETUP-PAGE-20261106.md): task 5b, the web setup page,
  `setup.php` (2026-11-06).
- [PHASE6-TASK6-HOST-GUIDE-20261107.md](PHASE6-TASK6-HOST-GUIDE-20261107.md): task 6, the host guide (2026-11-07).
- [PHASE6-TASK7-RC-MATERIALS-20261107.md](PHASE6-TASK7-RC-MATERIALS-20261107.md): task 7, the front-door documents,
  the cut materials and the release package script (2026-11-07).
- [LEGAL-REVIEW-PACKET-20261107.md](LEGAL-REVIEW-PACKET-20261107.md): the legal review packet, not sent by Jim's
  decision of 2026-11-12 (2026-11-07).
- [PHASE6-TASK8-20261112.md](PHASE6-TASK8-20261112.md): task 8, shard balance, the sign-out timeout's bounds, labels
  and tap targets (2026-11-12).
- [PHASE6-TASK9-20261112.md](PHASE6-TASK9-20261112.md): task 9, CI shard time, stale form tokens after signing in
  again, the phone layout (2026-11-12).
- [PHASE6-TASK10-20261112.md](PHASE6-TASK10-20261112.md): task 10, the security status record and the module author
  guide (2026-11-12).
- [PHASE6-TASK11-20261112.md](PHASE6-TASK11-20261112.md): task 11, the credit stated within the license (2026-11-12).
- [PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md](PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md): task 12, the design
  and threat model for mail, password recovery and email verification (2026-11-12).
- [PHASE6-TASK13A-20261112.md](PHASE6-TASK13A-20261112.md): task 13a, account mail's foundation (2026-11-12).
- [PHASE6-TASK13B-20261112.md](PHASE6-TASK13B-20261112.md): task 13b, password recovery (2026-11-12).
- [PHASE6-TASK13C-20261113.md](PHASE6-TASK13C-20261113.md): task 13c, email verification and the address change
  (2026-11-13).
- [PHASE6-TASK14-RC1-VERSION-20261113.md](PHASE6-TASK14-RC1-VERSION-20261113.md): task 14, the `1.0.0-rc.1` version
  commit (2026-11-13).
- [PHASE6-TASK15-RC1-CUT-20261113.md](PHASE6-TASK15-RC1-CUT-20261113.md): task 15, the `v1.0.0-rc.1` tag, the package
  and the pre-release (2026-11-13).
- [RELEASE-NOTES-1.0.0-rc.1.md](RELEASE-NOTES-1.0.0-rc.1.md): the notes for `1.0.0-rc.1` (2026-11-13).
- [PHASE6-TASK16-20261113.md](PHASE6-TASK16-20261113.md): task 16, rc.1 server-test fixes, part 1 (2026-11-13).
- [PHASE6-TASK17-20261113.md](PHASE6-TASK17-20261113.md): task 17, rc.1 server-test fixes, part 2, and the dragon-eye
  icon (2026-11-13).
- [PHASE6-TASK18-20261114.md](PHASE6-TASK18-20261114.md): task 18, sign-in throttling, settings that did nothing,
  versioned asset URLs and phone tap targets (2026-11-14).
- [PHASE6-TASK19-20261115.md](PHASE6-TASK19-20261115.md): task 19, every tap target at phone width, site-wide
  (2026-11-15).
- [PHASE6-TASK20-20261116.md](PHASE6-TASK20-20261116.md): task 20, rc.1 server-test fixes, part 3 (2026-11-16).
- [PHASE6-TASK21-RC2-VERSION-20261116.md](PHASE6-TASK21-RC2-VERSION-20261116.md): task 21, the `1.0.0-rc.2` version
  commit (2026-11-16).
- [RELEASE-NOTES-1.0.0-rc.2.md](RELEASE-NOTES-1.0.0-rc.2.md): the notes for `1.0.0-rc.2` (2026-11-16).
- [PHASE6-TASK22-20261116.md](PHASE6-TASK22-20261116.md): task 22, the rc.2 cut recorded and the refused-action dead
  end (2026-11-16).
- [PHASE6-TASK23-RC3-VERSION-20261117.md](PHASE6-TASK23-RC3-VERSION-20261117.md): task 23, the `1.0.0-rc.3` version
  commit (2026-11-17).
- [RELEASE-NOTES-1.0.0-rc.3.md](RELEASE-NOTES-1.0.0-rc.3.md): the notes for `1.0.0-rc.3` (2026-11-17).
- [PHASE6-TASK24-20261117.md](PHASE6-TASK24-20261117.md): task 24, the forest after the new day's Continue
  (2026-11-17).
- [PHASE6-TASK25-RC4-VERSION-20261117.md](PHASE6-TASK25-RC4-VERSION-20261117.md): task 25, the `1.0.0-rc.4` version
  commit (2026-11-17).
- [RELEASE-NOTES-1.0.0-rc.4.md](RELEASE-NOTES-1.0.0-rc.4.md): the notes for `1.0.0-rc.4` (2026-11-17).
- [PHASE6-TASK26-20261118.md](PHASE6-TASK26-20261118.md): task 26, dead ends on the training page and after a special
  ability (2026-11-18).
- [PHASE6-TASK27-20261118.md](PHASE6-TASK27-20261118.md): task 27, no dead ends, part 1 (2026-11-18).
- [PHASE6-TASK28-20261119.md](PHASE6-TASK28-20261119.md): task 28, no dead ends, part 2 (2026-11-19).
- [PHASE6-TASK29-RC5-VERSION-20261119.md](PHASE6-TASK29-RC5-VERSION-20261119.md): task 29, the `1.0.0-rc.5` version
  commit (2026-11-19).
- [RELEASE-NOTES-1.0.0-rc.5.md](RELEASE-NOTES-1.0.0-rc.5.md): the notes for `1.0.0-rc.5` (2026-11-19).
- [PHASE6-TASK30-20261120.md](PHASE6-TASK30-20261120.md): task 30, the Dragon specialty test split so the CI shards
  can balance (2026-11-20).
- [PHASE6-TASK31-20261120.md](PHASE6-TASK31-20261120.md): task 31, release polish: this index, the README and the
  living documents brought up to date (2026-11-20).
- [PHASE6-TASK32-20261121.md](PHASE6-TASK32-20261121.md): task 32, four small fixes before `1.0.0`: the failed-flee
  message, "1 use left", the setup page's PHP check, and the skill rule for abilities recorded (2026-11-21).
- [PHASE6-TASK33-1.0.0-VERSION-20261121.md](PHASE6-TASK33-1.0.0-VERSION-20261121.md): task 33, the `1.0.0` version
  commit and the release cut workflow's full release, with its acceptance and the `1.0.0` cut (2026-11-21).
- [PHASE6-TASK34-20261121.md](PHASE6-TASK34-20261121.md): task 34, after the `v1.0.0` tag: the cut recorded, `main` to
  `1.0.1-dev`, and Phase 6 closed (2026-11-21).

### Maintenance after 1.0.0 (from 2026-11-30)

- [MAINT1-20261130.md](MAINT1-20261130.md): maintenance task 1, anonymous session files: the investigation, and the
  host guide's cleanup for the session folder; task 34's acceptance recorded (2026-11-30).
- [MAINT2-20261130.md](MAINT2-20261130.md): maintenance task 2, no session file for a visitor who keeps no cookies: the
  session put off until a request needs one, the signed form token for visitors, upgrade step 0004, the release
  upgrade check, the tests and the measurements; maintenance task 1's acceptance recorded (2026-11-30).
- [PUBLIC-HOSTING-GAP-LIST-20261130.md](PUBLIC-HOSTING-GAP-LIST-20261130.md): maintenance task 3, the read-only list
  of what stood between the project and public hosting (2026-11-30), added unchanged in maintenance task 18; what each
  row became is in `MAINT18-20261204.md`.
- [MAINT4-20261130.md](MAINT4-20261130.md): maintenance task 4, `main` to `1.1.0-dev` and the game's own limits on
  sign-ups, comments and player mail: the design, upgrade step 0005, the refusals, the tests and what was found but not
  changed; maintenance task 2's acceptance, maintenance task 3 and Jim's decisions of 2026-11-30 recorded (2026-11-30);
  with its acceptance and Jim's answers to its questions, recorded in maintenance task 5 (2026-12-01).
- [MAINT5-20261201.md](MAINT5-20261201.md): maintenance task 5, data and text fixes: what deleting a character now
  deletes, anonymizes and keeps, table by table; the page-only cleanups run by daily maintenance; the Hunter's Lodge
  text; ban reasons shown as text; the plain login banner and upgrade step 0006; the tests and what was found but not
  changed (2026-12-01); with its acceptance and Jim's decisions of 2026-12-01, recorded in maintenance task 6
  (2026-12-01).
- [MAINT6-20261201.md](MAINT6-20261201.md): maintenance task 6, SMTP mail: the client and its rules, the configuration
  file's keys, the one send function and the log line; the petition FAQ text and the staff's Contributor Points page;
  the tests and what was found but not changed; maintenance task 5's acceptance recorded (2026-12-01); with its
  acceptance (attempt 2, after the one-time rerun of the failed jobs Jim approved) and Jim's decision on the update
  check, recorded in maintenance task 7 (2026-12-01).
- [MAINT7-20261201.md](MAINT7-20261201.md): maintenance task 7, the update check: what daily maintenance asks and
  sends, how the answer is checked, the notice in the Grotto and Game Settings, the setting and upgrade step 0007, the
  tests with their local HTTPS server, the refreshed shard times and what was found but not changed; maintenance task
  6's acceptance recorded (2026-12-01); with its acceptance, recorded in maintenance task 9 (2026-12-01).
- [MAINT8A-20261201.md](MAINT8A-20261201.md): maintenance task 8a, the admin area survey (read-only, no commit): every
  staff page and operation, the ten worst problems, all 129 Game Settings, and three design directions (2026-12-01;
  added unchanged in maintenance task 9).
- [MAINT9-20261201.md](MAINT9-20261201.md): maintenance task 9, the `1.1.0-rc.1` version commit: the moderation Ban
  link checked at `v1.0.0` and `73283a4`, the version, the notes and the tag message, the release cut workflow against
  stand-ins, the package built twice and the upgrade checks; maintenance task 7's acceptance, maintenance task 8a and
  Jim's decisions of 2026-12-01 recorded (2026-12-01); with its acceptance and the `1.1.0-rc.1` cut, recorded in
  maintenance task 10 (2026-12-02).
- [MAINT10-20261202.md](MAINT10-20261202.md): maintenance task 10, CI coverage: the release upgrade check's second
  release (the latest full release while the newest tag is a test build), the third Modern core leg (PHP 8.4 with
  MariaDB 10.11) and the documents that name the legs, with the full suite run locally on all three legs; maintenance
  task 9's acceptance, the `1.1.0-rc.1` cut, Jim's server test of it and his decisions of 2026-12-01 recorded
  (2026-12-02); with its acceptance, recorded in maintenance task 11 (2026-12-02).
- [MAINT11-20261202.md](MAINT11-20261202.md): maintenance task 11, Game Settings regrouped, explained and guarded: the
  full mapping of every setting from its old tab and label to its new group, label and help, the ten groups, the setup
  checklist, the confirmation page for the ten settings that ask first, the village rename's mounts, upgrade step
  `0008-game-settings-cleanup`, the tests and the items found and not changed; maintenance task 10's acceptance recorded
  (2026-12-02); with its acceptance and Jim's decisions of 2026-12-02, recorded in maintenance task 12 (2026-12-02).
- [MAINT12-20261202.md](MAINT12-20261202.md): maintenance task 12, Game Settings follow-ups: a save stores only what the
  operator changed, the value the game uses shown for a setting with no row, a stored value the form cannot take shown
  and kept, the village's and the inn's names bounded by a stored location, player mail's limits and its age bounded,
  the two translation settings off the form, the refusals of a reversed pair and of an unusable game address, upgrade
  step `0009-instantexp-stored-as-shown`, the tests and the items found and not changed; maintenance task 11's
  acceptance, Jim's server's first daily update check and his decisions of 2026-12-02 recorded (2026-12-02); with its
  acceptance, recorded in maintenance task 13 (2026-12-02).
- [MAINT13-20261202.md](MAINT13-20261202.md): maintenance task 13, the staff shell and its navigation: the map of every
  staff page and op to its entry and title, the keys, what each page allows, the footer and the template checks, the
  module admin pages, the phone Menu, the tests (each failing at `b2780d0`), the record of the links every staff page
  offered at `b2780d0`, the local runs and the items found and not changed; maintenance task 12's acceptance recorded
  (2026-12-02); with its acceptance and Jim's decisions of 2026-12-02, recorded in maintenance task 14 (2026-12-03).
- [MAINT14-20261203.md](MAINT14-20261203.md): maintenance task 14, Staff home becomes a dashboard (health tiles, the
  waiting counts, recent changes, each shown only to the staff flags of its page), the Grotto's flavour text and staff
  chat moved to their own Staff chat page, a refused value that keeps the operator's other edits, the mail
  confirmation's sentence, the Settings page's module settings in one closed disclosure, the CI shards rebalanced from
  measured times with the before and after projections, the tests (each failing at `b23201b`), the local runs and the
  items found and not changed; maintenance task 13's acceptance recorded (2026-12-03); with its acceptance and Jim's
  decisions of 2026-12-03, recorded in maintenance task 15 (2026-12-03).
- [MAINT15-20261203.md](MAINT15-20261203.md): maintenance task 15, the players' staff pages: every list a table with
  a caption, header cells and one Actions column, cards on a phone; Accounts paged with a search through every match;
  the flag editor's table (every flag, what checks it, offered or not, its new label); Bans by sign-in's rule of "in
  force", one filter, Affects and Add a ban's reason; Petitions' statuses in words, set from the row; Moderation's Ban
  link, quick ban, paging and Staff chat; Bios; the tests (each failing at `affade2`), the browser check, the local
  runs and the items found and not changed; maintenance task 14's acceptance recorded (2026-12-03); with its acceptance,
  the shard 4 correction and Jim's decision on local runs, recorded in maintenance task 16 (2026-12-03).
- [MAINT16-20261203.md](MAINT16-20261203.md): maintenance task 16, the World staff pages: every list a table with a
  caption and one Actions column, every Delete asking first; the creature levels and the dragon kills as filters on the
  page; the pronoun help named by what each code gives; the mount and companion places (the race modules' hooks need
  Cities; a stored place the game lacks shown as available nowhere; every user of the place source recorded); the
  grouped forms and the Yes or No choice; a mount's owners; the Drink Editor and Dag's lists; Nasty words' closed lists
  and Find; task 15's follow-ups; the tests (each failing at `c9c1152`), the browser check, the local runs and the
  items found and not changed; maintenance task 15's acceptance recorded (2026-12-03); with its acceptance, recorded in
  maintenance task 17 (2026-12-03).
- [MAINT17-20261203.md](MAINT17-20261203.md): maintenance task 17, the Game and Records staff pages: Modules opening on
  the installed modules, Deactivate and Uninstall asking first and what uninstalling removes; the game log's category,
  find and date range and what its queries cost; Stats and Referring sites in readable units; Untranslated texts' empty
  state; the translator's T links switch; the Game Settings follow-ups; the text sweep; the shard timings refreshed,
  with the projections; the tests (each new one failing at `3ae7b2b`), the browser check, the local runs and the items
  found and not changed; maintenance task 16's acceptance recorded (2026-12-03); with its acceptance, recorded in
  maintenance task 18 (2026-12-04).
- [MAINT18-20261204.md](MAINT18-20261204.md): maintenance task 18, the docs and `1.1.0-rc.2`: the public hosting gates
  as two lists, the project's gates and the host checklist (Jim's decision J1); the gap list's rows D1 to D10 and how
  each closed; the personal data list and the staff guide; HSTS in the sample server rules; the serialized-state
  recount; the code loose ends from task 17; the version commit, the tag message and the stand-in release cut; the
  tests (each new one failing at `09a380e`), the local runs and the items found and not changed; maintenance task 17's
  acceptance recorded (2026-12-04); with its acceptance, the `1.1.0-rc.2` cut, Jim's server test and the SMTP test on a
  real mail service, recorded in maintenance task 19 (2026-12-04).
- [MAINT19-20261204.md](MAINT19-20261204.md): maintenance task 19, the sender name in mail and `1.1.0-rc.3`: the From
  header in both transports (the raw header of each case), the setting and its refusals, upgrade step
  `0010-mail-from-name`, the version commit, the tag message and the stand-in release cut; the tests (each new one
  failing at `13a8da3`), the local runs and the items found and not changed; maintenance task 18's acceptance recorded
  (2026-12-04).
- [MAINT20-20261204.md](MAINT20-20261204.md): maintenance task 20, the server questions for one-way staff actions:
  every action with its question, button and Cancel, the actions that ask nothing, clan hall names in moderation, Dag's
  and Referring sites' controls, the language in Untranslated texts, the release notes' size, the tests that left a
  stale page record and the new-day title checked; the tests (each new one failing at `5386b90`), the local runs and
  the items found and not changed; maintenance task 19's acceptance and Jim's decisions recorded (2026-12-04).
- [MAINT21-20261204.md](MAINT21-20261204.md): maintenance task 21, the account editor: every field with its 1.1.2
  label, new label, help, type and whether it posts, the tabs, what each stored value shows, the player questions and
  the browser question's removal, task 20's leftovers, the shard durations and the serialized-state recount; the tests
  (each new one failing at `cc15216`), the local runs and the items found and not changed; maintenance task 20's
  acceptance recorded (2026-12-04); with its acceptance, recorded in maintenance task 22 (2026-12-04).
- [MAINT22-20261204.md](MAINT22-20261204.md): maintenance task 22, the in-game About and License pages, the README and
  the new documents (how it was built, the changelog, the architecture), every living document checked against the
  code, six small fixes, the `1.1.0-rc.3` notes, tag message and stand-in release cut; the case study's numbers and
  sources, the catches and mistakes confirmed or dropped; the tests (each new one failing at `8750686`), the local runs
  and the items found and not changed; maintenance task 21's acceptance and Jim's decisions recorded (2026-12-04); with
  its acceptance, recorded in maintenance task 22b (2026-12-04).
- [MAINT22B-20261204.md](MAINT22B-20261204.md): maintenance task 22b, the "Debug output" staff flag's fix in the
  module hook comment, every page crawled with the flag on and the pages it stopped at `e9faf7c`, the `1.1.0-rc.3`
  notes, checklist and stand-in release cut at this commit; the tests (each new one failing at `e9faf7c`), the local
  runs and the items found and not changed; maintenance task 22's acceptance and Jim's decisions recorded (2026-12-04);
  with its acceptance, recorded in maintenance task 22c (2026-12-05).
- [MAINT22C-20261205.md](MAINT22C-20261205.md): maintenance task 22c, a developer's "Special event triggers" as forms
  that post with the form token, in all five places with events, the trigger list's third header and the slow-event
  line in the debug output, the `1.1.0-rc.3` notes, checklist and stand-in release cut at this commit; the cause, read
  in `8ceeb3c`, and every trigger pressed with its result; the tests (each new one failing at `9499a4f`), the local
  runs and the items found and not changed; maintenance task 22b's acceptance and Jim's decision recorded (2026-12-05);
  with its acceptance, recorded in maintenance task 22d (2026-12-05).
- [MAINT22D-20261205.md](MAINT22D-20261205.md): maintenance task 22d, the debug output's color and line codes written
  as markup, every `debug()` call checked and what it shows now, the trigger list's rows beside their buttons and an
  inactive secured event listed as turned off, the `1.1.0-rc.3` notes, checklist and stand-in release cut at this
  commit; the tests (each new one failing at `a7f5775`), the layout check, the local runs and the items found and not
  changed; maintenance task 22c's acceptance and Jim's decision recorded (2026-12-05); with its acceptance, recorded in
  maintenance task 22e (2026-12-05).
- [MAINT22E-20261205.md](MAINT22E-20261205.md): maintenance task 22e, every turned-off event in a developer's trigger
  list marked and refused, the list's Normalized Chance from the game's draw, `synctable()` comparing each column as the
  server reports it on all three databases, a debug list's markup closed inside each value, the `1.1.0-rc.3` notes,
  checklist and stand-in release cut at this commit; each cause read in 1.1.2's code, the tests (each new one failing at
  `73df037`), the local runs and the items found and not changed; maintenance task 22d's acceptance and Jim's decision
  recorded (2026-12-05); with its CI result, not accepted, recorded in maintenance task 22f (2026-12-05).
- [MAINT22F-20261205.md](MAINT22F-20261205.md): maintenance task 22f, task 22e's CI failure found in its test's own
  helper (`DRAW`'s stdout as CI's PHP printed it) and every test that reads a PHP subprocess's output checked, the game's
  draw and a developer's trigger list in their own data cache entries, an `enum`'s or a `set`'s values kept in their
  case on all three databases, the `1.1.0-rc.3` notes, checklist and stand-in release cut at this commit; the tests
  (each new one failing at `19f355c`), the local runs with CI's ini values and the items found and not changed; task
  22e's CI result and Jim's rule recorded (2026-12-05); with its acceptance, the `1.1.0-rc.3` cut and Jim's server test
  of it recorded in maintenance task 23 (2026-12-05).
- [MAINT23-1.1.0-VERSION-20261205.md](MAINT23-1.1.0-VERSION-20261205.md): maintenance task 23, the `1.1.0` version
  commit with the lift of the public hosting restriction: every place the status wording changed, old and new, and
  every record left as written; the live game linked; an unused delete form removed; the shard timings before and
  after; the case study, changelog and notes brought to `1.1.0`; the tag message and the stand-in release cut; the
  tests (each new one failing at `29161f1`), the local runs and the items found and not changed (2026-12-05); with its
  acceptance recorded in maintenance task 23b, and the `1.1.0` cut, made at task 23b's commit, in maintenance task 24
  (2026-12-05).
- [MAINT23B-20261205.md](MAINT23B-20261205.md): maintenance task 23b, Jim's status wording without Markdown in the
  plain-text places (`1.1.0`'s tag message and the package's `INSTALL.txt`) before the `1.1.0` cut, before and after;
  the tap-target selector that matched nothing removed; the shard table's entries before and after; the tag message,
  the notes and the stand-in release cut at this commit, the one `1.1.0` is cut from; the tests (each changed one
  failing at `075fb1b`), the local runs and the items found and not changed (2026-12-05); with its acceptance recorded
  in maintenance task 24 (2026-12-05).
- [MAINT24-20261205.md](MAINT24-20261205.md): maintenance task 24, after the `v1.1.0` tag: task 23b's acceptance and
  the `1.1.0` cut recorded, each checked through the API and the zip downloaded back; the changelog's `1.1.0` entry
  dated; `main` to `1.1.1-dev`; each living line that said `1.1.0` waited for its cut, old and new; the release upgrade
  check's lines with `v1.1.0` installed; the tests (each changed one failing at `91b7b3d` with the tag), the local runs
  and the items found and not changed (2026-12-05).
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
- [RELEASE-NOTES-1.5.0.md](RELEASE-NOTES-1.5.0.md): the notes for `1.5.0`, the first release of Resurrection
  Enhanced (2026-12-08).
- [MAINT33-20261208.md](MAINT33-20261208.md): maintenance task 33, after the `v1.5.0` tag: the cut recorded, `dev`
  made again from `main` and set to `1.5.1-dev` (2026-12-08).
- [MAINT34-20261208.md](MAINT34-20261208.md): maintenance task 34, the update check asks this version's own releases
  on GitHub and its notice names Resurrection Enhanced; `dev` to `1.6.0-dev` (2026-12-08).
- [MAINT35-20261208.md](MAINT35-20261208.md): maintenance task 35, the source code address defaults to this version's
  repository, with upgrade step `0011-own-source-url` (2026-12-08).
- [MAINT36-20261208.md](MAINT36-20261208.md): maintenance task 36, "Down for Maintenance" while an upgrade is pending,
  with a link for administrators to the upgrade page (2026-12-08).
- [MAINT37-20261208.md](MAINT37-20261208.md): maintenance task 37, the root documents move into `docs/` and the
  AI tools' rules file leaves the repository (2026-12-08).
- [MAINT38-20261208.md](MAINT38-20261208.md): maintenance task 38, 1.1.2's `README.txt` leaves the web root: not
  uploaded, refused by the sample server rules, kept in the repository and beside `upload/` in the package (2026-12-08).
- [MAINT27-20261207.md](MAINT27-20261207.md): maintenance task 27, the blue palette: nine tokens, the portraits' arch
  and halos and four icons recolored, the contrast checks, the scenes and the tab icon left as they are (2026-12-07).
- [MAINT26B-20261207.md](MAINT26B-20261207.md): maintenance task 26b, the compatible module list regenerated for
  Dragonsys/lotgd-modules `43d8398`, whose tested modules gained a GitHub zip download link and a version bump; the
  earlier tested versions stay listed (2026-12-07).
- [MAINT26-20261207.md](MAINT26-20261207.md): maintenance task 26, compatible modules install: the compatible module
  list made from the tested converted modules of Dragonsys/lotgd-modules, the fingerprint check before a module is
  loaded, the tests (each new one failing at `ef29235`) and the local runs (2026-12-07).
- [MAINT25-20261207.md](MAINT25-20261207.md): maintenance task 25, two core fixes found while converting other modules:
  the Dragon Point page with a hooked module that declares a requirement, and a module's `user_` and `check_`
  preferences saved from Preferences by their declared types; before and after, 1.1.2's behavior, the tests (each new
  one failing at `6d7b2f0`), the local runs and the items found and not changed (2026-12-07).
- [RELEASE-NOTES-1.1.0-rc.1.md](RELEASE-NOTES-1.1.0-rc.1.md): the notes for `1.1.0-rc.1`, the first test build of
  `1.1.0` (2026-12-01).
- [RELEASE-NOTES-1.1.0-rc.2.md](RELEASE-NOTES-1.1.0-rc.2.md): the notes for `1.1.0-rc.2`, the second test build of
  `1.1.0` (2026-12-04).
- [RELEASE-NOTES-1.1.0-rc.3.md](RELEASE-NOTES-1.1.0-rc.3.md): the notes for `1.1.0-rc.3`, the third test build of
  `1.1.0` (its version set on 2026-12-04; cut on 2026-12-05).
