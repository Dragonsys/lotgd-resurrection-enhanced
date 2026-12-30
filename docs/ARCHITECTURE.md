# Architecture

A map of the code, for anyone reading or changing it. Legend of the Green Dragon: Enhanced keeps 1.1.2's shape: one
PHP file per page, procedural libraries in `lib/`, modules that hook into the pages, and one template for the frame.
The pages a player opens are in the top folder and the staff's are in `staff/`. What the game added sits in `src/`,
classes under the `Resurrection\` namespace, and in `lib/` files named for what they do. Each part below names the
files and functions to start from; `tests/tooling/test_project_documents.py` checks that every name on this page
exists in the code.

The rules that govern changes are kept outside the repository; what changed from 1.1.2, and why, is in
[CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md).

## The request path

1. **An entry point.** Each page is a file with its own address. The pages a player opens are in the game's top folder
   (`village.php`, `forest.php` and the rest). The 23 pages only staff can open are in `staff/` and answer only there
   (`staff/user.php`, `staff/superuser.php` and the rest); the old addresses in the top folder are gone and nothing
   redirects from them. A page defines `RESURRECTION_ENTRY`, requires `src/autoload.php`, then `lib/common.php`; a
   staff page first changes into the game's folder, so its includes are found from there as a top-folder page's are. A
   page a visitor may see signed out defines `ALLOW_ANONYMOUS` first; `OVERRIDE_FORCED_NAV` exempts a page from forced
   navigation. Every file in `lib/` and `src/` starts by answering an empty 404 when `RESURRECTION_ENTRY` is not
   defined, so a direct request for one runs nothing.
2. **`lib/common.php`** loads the libraries, finds the configuration file (`Resurrection\Configuration\ConfigLocation`:
   `LOGD_DBCONNECT` first, else `dbconnect.php`), connects through PDO (`lib/dbwrapper_pdo.php`, where `db_query()`
   takes its values as bound parameters), and checks the database against the upgrade steps
   (`resurrection_database_state()`): a database that is behind gets the "Down for Maintenance" page (1.1.2's "Upgrade
   Needed" page until maintenance task 36). It sends the security headers (`Resurrection\Http\SecurityHeaders`), starts
   the session and runs forced navigation.
3. **The session** (`lib/web_security.php`). `resurrection_start_session()` resumes a session only for a request that
   carries its cookie; a visitor without one runs on a session in memory until something must be kept.
   `resurrection_rotate_session()` gives a new session identifier at sign-in and when the account's staff flags change;
   `resurrection_end_session()` ends it.
4. **Forms and tokens.** Every change of state is a POST with a CSRF token (`Resurrection\Security\Csrf`,
   `resurrection_csrf_field()`, `resurrection_require_post()`); a form a signed-out visitor sends carries a signed
   token instead (`Resurrection\Security\AnonymousForm`). A game action that must happen once carries an action token,
   bound to the state it was issued for and spent when used (`Resurrection\Security\ActionToken`,
   `resurrection_action_fields()`, `resurrection_consume_action()`). A refused action answers in the game's frame
   with a way out (`resurrection_refuse_action()`; the pages outside forced navigation, such as mail, refuse in the
   same frame with `resurrection_refuse_inline()`).
5. **Forced navigation** (`lib/forcednavigation.php`, `do_forced_nav()`). A signed-in player may open only the
   addresses the last page offered: `allowednavs`, read through `Resurrection\Security\NavigationState` and kept with
   the account. Any other address goes to `badnav.php`, which shows the kept page again (the table `accounts_output`,
   through `Resurrection\Security\KeptPage`). Signing in again sends a player to the village; when the kept page does
   not offer it, `badnav.php` shows that page, so the player comes back to where they were.
6. **The page.** `page_header()` starts it; `output()` and `rawoutput()` add text, `output()` with 1.1.2's colour
   codes (`appoencode()`); `addnav()` adds a link and allows its address. `page_footer()` builds the navigation, fills
   the template and saves the account with `saveuser()`, which keeps the page and its links (`lib/pageparts.php`,
   `lib/output.php`, `lib/saveuser.php`). Text goes through the translator (`translate_inline()`, `tlschema()`,
   `lib/translator.php`).
7. **A page's key and its address** (`src/Http/PageAddress.php`). The game spells a page two ways, on purpose. The key
   is the bare file name and its query, `user.php?op=edit`, with no folder: it is what `$SCRIPT_NAME` and
   `$REQUEST_URI` hold, what names the page's header and footer hooks, what its translation namespace is, and what the
   stored `allowednavs` are keyed by. A staff page kept the key it had when it stood in the top folder, so no stored
   translation, hook or allowed link changed with the move. The address is where a browser is sent,
   `staff/user.php?op=edit`: every link, form action and redirect, and the return page an account stores
   (`accounts.restorepage`). `PageAddress::address()` and `PageAddress::key()` turn either spelling into the one that
   is wanted, and `PageAddress::isStaffPage()` and `PageAddress::STAFF_PAGES` name the staff pages. `addnav()` and
   `redirect()` allow a link by its key, so a link to `staff/user.php?op=edit` is allowed when the request's
   `$REQUEST_URI` is `user.php?op=edit`.

   Every page the game draws gets a `<base href>` for the game's folder right after `<head>`
   (`PageAddress::withBase()`, called from `page_header()` and `popup_header()`). The folder comes from the server's
   `SCRIPT_NAME` with the staff folder and the file name taken off, so a link in a staff page resolves from the game's
   folder like one in any other page, which is why the core's links to staff pages read `staff/user.php?op=edit`. A
   link that is only a fragment (`href="#top"`) would then lead to the game's folder, so `PageAddress::fragmentLinks()`
   puts the page's own address in front of it as the page is sent (`page_footer()`, `popup_footer()` and the kept page
   `badnav.php` shows again). A redirect from a staff page is sent as a path from the site's root, through
   `PageAddress::location()`, because a relative Location header would resolve from `staff/`.

## `lib/` and `src/`

- **`lib/`** holds 1.1.2's libraries, kept procedural and changed where a fix needed it, and this game's own. Its
  folders hold the parts of one page: `lib/user/` (the account editor), `lib/clan/`, `lib/mail/`, `lib/petition/`,
  `lib/inn/`, `lib/graveyard/`, `lib/newday/`, `lib/about/`, `lib/installer/` and `lib/setup/`. Among the files that
  are this game's own:
  - `lib/player_mutation.php`: `resurrection_player_mutation()` runs a player's action and its writes in one
    database transaction, with the account locked and read again first.
  - `lib/admin_table.php`: the staff pages' tables, filters and pager, and `resurrection_staff_question()`, the
    question on a page from the server that every action that cannot be undone asks first.
  - `lib/staff_shell.php`: the staff area's side navigation and its entries.
  - `lib/staff_gamenav.php`: the "Superuser" links (Moderation, Staff home, New Day) that `page_footer()` adds to every
    ordinary game page for a staff member (`resurrection_staff_gamenav_add()`), and where it keeps them off.
  - `lib/forest_event_streak.php`: the forest event's chance after searches with no event
    (`resurrection_forest_event_chance()`), from the count kept in `accounts.forestdry` and the settings
    `foreststreakstart` and `foreststreakstep`.
  - `lib/forest_search_odds.php`: the odds of each forest search (slumming, the ordinary search, thrillseeking,
    searching suicidally): the gold and experience bonus, the gem chance and the change to the event chance, from the
    twelve `forest<search>bonus`, `gem` and `event` settings (maintenance task 112). The search kind is kept with the
    fight (`options.search` of the stored combat state, `src/Game/ForestCombatState.php`), which the win reads.
  - `lib/faq_entries.php`: the questions the active modules add to the F.A.Q. (maintenance task 121): the hook
    `faq-entries` asked module by module, the check of what a module answers (`resurrection_faq_clean_entries()`), the
    game's groups and their order, and the entry's HTML for `lib/petition/petition_faqmodules.php`. Since task 125 it
    also reads the pages of the modules that ask for one of their own (`resurrection_faq_read()`) and builds the table
    of contents and its anchors.
  - `lib/game_settings.php`, `lib/account_mail.php`, `lib/update_check.php`, `lib/compatible_list_update.php`,
    `lib/abuse_limits.php`, `lib/signin_throttle.php`: described below.
  - `lib/check_now.php`: the two buttons of Game Settings' Updates section, Check for an update now and Download the
    list now (maintenance task 124). It shows the button, or the reason a check cannot run. A press
    (`resurrection_check_now_handle()`) takes the two tokens and a lock of its own, refuses to run while maintenance is
    running or within a minute of the last run, calls the daily check's own function and writes one game log line.
  - `lib/death_summary.php`: the one summary of a death (who or what killed the player, where, what it took, the buffs
    that end), recorded by every death path in one preference of the player and shown on the death page, in the
    Shades and, once after the new day, on the village page for a player killed while away.
  - `lib/dragon_chronicle.php`: the dragon kill chronicle: the counters of a run (forest fights, deaths, biggest hit,
    gold gained) kept in one preference of the player and the row a kill writes in the `dragon_chronicle` table, shown
    on the bio and in the Hall of Fame (`hof.php?op=chronicle`).
  - `lib/remembered_choices.php`: the race and the specialty a Dragon kill resets, noted before the reset in two entries
    of the player's preferences (`lastrace`, `lastspecialty`) and listed first, marked "Your last choice", on the race
    page and the specialty page of the new day, unless the player turned `rememberchoices` off in Preferences.
  - `lib/inline_pages.php`: the way back of the pages that were pop-up windows (mail, the Message of the Day,
    petitions, the Translator Tool): Return to the game, the Village, the Forest or the Shades, or the login page for a
    visitor, read from the page the player left (`resurrection_way_back_navs()`).
  - `lib/privacy_policy.php`: the Privacy Policy page's text (`privacy.php`), its default and placeholders, the editor
    on Game, Privacy policy, and the `game_texts` table that keeps an edited text.
  - `lib/game_list.php` and `game_listing.php`: the Game List (maintenance task 137). The library builds the listing
    the shared directory of games reads (format 1), checks it against the protocol's limits, draws and handles the
    staff page on Game, Game list (`op=gamelist` of `staff/configuration.php`), and tells the list about the game
    after a save (`resurrection_game_list_notify()`). `game_listing.php` is the pre-session entry point that answers the
    game-listing.json address under .well-known, the one address the sample server rules send to the game.
    `src/GameList/` holds the small `ListTransport` interface, so the tests can fake the network, and
    `HttpListTransport`, the real one (curl, or PHP's http streams), which allows https only, follows no redirect and
    gives up after ten seconds. The settings are `game_list_enabled` and its neighbours (upgrade step 0023).
  - `lib/maintenance_switch.php`: the maintenance switch (maintenance task 148). It decides which requests the closed
    game turns away (`resurrection_maintenance_blocks()`), draws the Down for Maintenance page with its 503 and fixed
    retry link (and the text the closed home page shows in place of its welcome, `home.php`), adds the reminder staff see
    on every page, and draws and handles the staff page on Game, Maintenance mode (`op=maintenance` of
    `staff/configuration.php`). `lib/common.php` calls it after the reset gate and `login.php` refuses the accounts
    that may not sign in. The setting is `maintenance_closed` (upgrade step 0024), and the optional message is the
    `game_texts` row `maintenance_text`.
  - `lib/ironman.php` and `src/Game/IronmanState.php`: Ironman mode (maintenance task 151). `IronmanState` holds the
    rules as plain decisions (who is an Ironman, when a death holds, how the days count, who may opt in or start over);
    `lib/ironman.php` applies them in the game: the hold `lib/common.php` runs before it works out `alive`
    (`resurrection_ironman_hold()`), the new day's counter, the mark, the Preferences section and its questions, and the
    transaction that lays a character to rest and begins a new one on the same account. `RamiusState::eligible()` throws
    `IronmanLockedException` for a held Ironman. The settings are `ironmanmode` and `ironmanreturndays`, the data is three
    `accounts` columns and the `ironman_runs` table (upgrade step 0025).
  - The realm rules (maintenance task 156): `nointerest` and `resurrectionfavor`. `resurrection_no_interest()` (`lib/settings.php`) and
    `resurrection_resurrection_cost()` (`lib/favor_meter.php`) are where the game asks. The new day
    (`lib/newday_daily_outcomes.php`) and Ramius's resurrection (`lib/ramius_outcomes.php`) take a rate of 1 while the
    switch is on, so `NewDayState::interest()` hands the balance back unchanged; the price reaches `RamiusState::eligible()`
    as its `$favorCost`, and the same two values are part of the page context that the one-use forms are bound to. Upgrade
    step 0027 adds both rows.
  - `lib/pvplist.php`: the list of players to attack, in the fields and at the inn (maintenance task 155).
    `resurrection_pvp_list_select()` leaves out the players attacked a moment ago and the players with almost no gold
    unless the request's plain links ask for them, and never puts anyone's gold on the page (the query only marks a light
    purse, against the setting `pvpminpurse`). A module may add a column of whole numbers, with an optional filter and a
    sort, through the `pvplistcolumns` hook. Upgrade step 0026 adds the setting.
  - `lib/race_helper.php` and `lib/race_onboarding.php`: the shared race helper (maintenance task 142). A race module
    describes its race as data and hands the race hooks to the helper, which does the race page, the choice, the new day's
    buff or extra fights, the village's registration and the uninstall. The game offers, sets and keeps a race only when
    its module has a spec that passes `resurrection_race_spec_error()`; a module that answers `racenames` and `chooserace`
    with no spec is not a race module (`resurrection_race_spec()`, `resurrection_race_dohook()`).
  - `lib/image_upload.php` and `src/Ui/UploadedImage.php`: the pictures staff upload in the Creatures, Masters and Mounts
    editors and in the Village Editor of the Villages module (maintenance task 153). `Resurrection\Ui\UploadedImage` judges
    a PNG or WebP by its contents, decodes it and writes a fresh WebP into a folder of `assets/uploads/`;
    `resurrection_image_panel()` draws the form on the thing's edit page and `resurrection_image_run()` handles the upload
    and the removal, which ask first on a page from the server. `Resurrection\Ui\Art` shows an uploaded picture before any
    other picture of the same thing.
  - `lib/game_reset.php`, `lib/game_reset_lock.php` and `lib/game_reset_page.php`: the staff game reset
    (`staff/gamereset.php`, SU_MEGAUSER; maintenance task 117). The library stores the season record (the `seasons`
    table), runs a reset in one transaction under the maintenance lock and a lock of its own, and runs the `game-reset`
    hook. The lock file holds the settings row that closes the game while it runs (`lib/common.php` shows Down for
    Maintenance to everyone but a top administrator). The page file draws the Reset game page, checks the request
    (action token, password, RESET, a throttle on wrong passwords) and draws Past seasons (`hof.php?op=seasons`).
  - `lib/getready.php`: the get-ready page's choices, preview arithmetic and run (`getready.php`). It calls the
    healer's potion (`lib/service_authority.php`), the bank's deposit (`lib/bank_authority.php`) and the shops' reach
    (`lib/equipment_authority.php`).
  - `lib/village_texts.php`: the village's texts and the navs its `villagetext` hooks block
    (`resurrection_village_texts()`), run by `village.php` and by `getready.php`, so a village that hides the forest or
    a shop hides it on both pages (maintenance task 106).
  - `lib/module_fights.php`: clears a stored fight of a type the game lists as a module's (the Villages module's travel fight)
    when the player opens a page of the game, called from `lib/common.php` (maintenance task 106).
- **`src/`** holds classes under `Resurrection\`, one per file, loaded by `src/autoload.php` (the release package
  ships without the folder of Composer's packages, which the tests use):
  - `src/Configuration/`: where the configuration file is and how it is read.
  - `src/Game/`: each kind of stored game state read and checked before use (`BuffState`, `CompanionState`,
    `ForestCombatState`, `DragonCombatState` and the others), and `Resurrection\Game\Expression`, which evaluates the
    expressions in buffs and events from a fixed vocabulary in place of 1.1.2's `eval()`.
  - `src/Http/`: request input (`Resurrection\Http\Input`), the security headers, and the typed reading of the
    settings' form declarations (`Resurrection\Http\SettingDescriptor`).
  - `src/Installation/`: the refusal of an install (`Resurrection\Installation\InstallRefused`).
  - `src/Mail/`: the mail transports.
  - `src/Security/`: the tokens above, passwords (`Resurrection\Security\Passwords`, over `password_hash()`), and
    `Resurrection\Security\ScalarState`, the one place stored PHP-serialized data is decoded, with no objects allowed.
  - `src/Ui/`: the art's lookups (`Resurrection\Ui\Art`), asset addresses with a version (`Resurrection\Ui\AssetUrl`),
    the pictures staff upload (`Resurrection\Ui\UploadedImage`) and the safe frame (`Resurrection\Ui\SafeFrame`).
  - `src/Update/`, `src/Upgrade/`: the HTTPS client of the update check, of the compatible list's download and of the
    Modules page's module download, their sources, `ModuleZip` (the strict unpacking of a module's zip), and the upgrade
    steps' catalogue.
  - `src/Compatibility/`: 1.1.2 behaviors that stored text and modules rely on, such as PHP 5's `sprintf()` results
    (`Resurrection\Compatibility\LegacySprintf`).
  - `src/Version.php`: the version, `Version::CURRENT`, and its comparison.

## The template and the interface

`templates/resurrection.htm` is the one template. `prepare_template()` (`lib/template.php`) checks it whenever the file
changes: 1.1.2's required parts, the copyright and license checks, and the credit to Resurrection with its three links
in both the footer and the popup footer. A template that is missing or fails a check is replaced by the safe frame in
`src/Ui/SafeFrame.php`, which passes the same checks. The interface's styles and scripts are in `assets/ui/`:
`assets/ui/tokens.css` (colours, type, spacing), `assets/ui/resurrection.css` (layout and components),
`assets/ui/fonts.css`, `assets/ui/safeframe.css`, and the scripts `assets/ui/keys.js` (navigation keys),
`assets/ui/showform.js` (form tabs and the settings search), `assets/ui/tabs.js` (the phone's tab bar) and
`assets/ui/behaviors.js`. The pages run no inline script or style, so they pass the Content Security Policy. The header
shows the banner, one image in two sizes in `assets/brand/` (`assets/brand/banner.webp` and
`assets/brand/banner-2x.webp`), in the template and in the safe frame. The art is SVG in `assets/scenes/`,
`assets/portraits/` and `assets/icons/`, and the custom art generated by Dragonsys in `assets/custom/` is shown in its
place wherever a file exists (`Resurrection\Ui\Art`, [assets/README.md](../assets/README.md)). The pictures staff upload
go in `assets/uploads/`, which the game writes and an upgrade must leave alone. The design contract is
[UI-DESIGN-SPEC.md](UI-DESIGN-SPEC.md).

## Modules and hooks

The 26 bundled modules are in `modules/`, each a file with its info, install and uninstall functions and its hooks, and
a folder for those with more files. `lib/modules.php` runs them: `modulehook()` calls every active module hooked to a
name, `module_addhook()` and `module_addeventhook()` register hooks and events at install, and
`get_module_setting()`, `set_module_setting()`, `get_module_pref()` and `set_module_pref()` keep a module's settings
and each player's preferences. A module's own pages run through `runmodule.php`. Staff install, activate, deactivate
and uninstall modules on the Modules page (`staff/modules.php`, `lib/module_manager.php`). The rules for module authors
are in [MODULE-AUTHOR-GUIDE.md](MODULE-AUTHOR-GUIDE.md); which modules ship is in [MODULE-POLICY.md](MODULE-POLICY.md).
The Villages module (`modules/villages/`) owns the places other than the capital: any module registers a village with
the `villages-register` hook (`villages_register()` in `modules/villages/functions.php`), the four race modules do, and
the module answers the hooks that make it a place. It also keeps the roads and their monsters, and lets a player choose a
home village ("Make this my home", `modules/villages/home.php`). The stables ask the `stables-offer` hook about each
mount and the player looking at it.
A module that is not bundled installs only from the compatible list (`lib/compatible-modules.json`, read by
`lib/module_compatibility.php`, which reads format 1 and format 2 lists), and only when every PHP file of a listed version
is in the game folder with its listed SHA-256 (`resurrection_module_admitted()`). With the Game Setting `module_download`
on, the Modules page can also fetch an enhanced module's zip from the list's own GitHub folder, check its SHA-256 and
unpack it (`lib/module_download.php`, `src/Update/ModuleZip.php`); nothing in it runs, and the administrator installs it.

## Settings and Game Settings

Settings are rows in the `settings` table, read with `getsetting()` and written with `savesetting()`
(`lib/settings.php`). The core settings are declared with their defaults in `lib/configuration_descriptors.php`
(`resurrection_core_layout()`, `resurrection_core_defaults()`), and the fresh install writes them
(`lib/installer/installer_default_settings.php`). Some are held to bounds or locked by others
(`resurrection_bounded_settings()`, `resurrection_locked_settings()`). The Game Settings page
(`staff/configuration.php`, `resurrection_game_settings_page()` in `lib/game_settings.php`) shows them in groups by task
with help and a search that needs no script to show every group. A save stores only what changed; a change to one of the
settings that ask first shows each change as old to new, with what it will do, on a page from the server before anything
is saved (`resurrection_game_settings_asks()`). The setup checklist on the same page is
`resurrection_game_settings_checklist()`.

## Upgrades

The version is in `src/Version.php`. A change to the installed schema or rows comes with a numbered step in `upgrades/`
(`upgrades/0001-account-mail.php` to `upgrades/0029-staff-folder.php`, with no 0021; the rules in
[upgrades/README.md](../upgrades/README.md)). `Resurrection\Upgrade\StepCatalog` lists them, the `upgrade_steps` table
records which have run, and `resurrection_upgrade()` applies the missing ones in order (`lib/upgrade.php`).
`scripts/release-upgrade-check.py` installs the latest release from its tag (and, while that tag is a test build, the
latest full release too), upgrades each to the commit under test and compares the result with a fresh install, table
by table and row by row; it runs before every merge. How versions and upgrades work: [VERSIONING.md](VERSIONING.md).

## Install and setup

Installs are fresh only. One service does the install, `resurrection_install_run()` (`lib/installer/install_run.php`),
and one the upgrade, `resurrection_upgrade_run()`; the front ends only read their input and print the result. From a
shell: `scripts/install.php` and `scripts/upgrade.php`. Without one: `setup.php` (`lib/setup/`), which answers only
while the game is not installed or its database is behind. An install asks for the token file `resurrection-setup.php`
that the host makes (`lib/setup/token.php`). An upgrade asks for a top administrator's login and password instead, and
needs no file (maintenance task 114; failed attempts are counted under `resurrection_setup_signin_key()` in
`lib/setup/guard.php`). 1.1.2's web installer page is gone. How a host installs: [HOST-GUIDE.md](HOST-GUIDE.md).

## Mail

Every email goes through `resurrection_send_email()` (`lib/systemmail.php`), which hands it to
`Resurrection\Mail\MailTransport`: PHP's `mail()`, or SMTP (`Resurrection\Mail\SmtpClient`,
`Resurrection\Mail\SmtpMessage`, `Resurrection\Mail\SmtpSettings`) when the configuration file names a server. The
sender's name in From is the setting `mailfromname` (`resurrection_mail_from_name()`). Player mail inside the game is
`systemmail()` and `mail.php` (`lib/mail/`). Account mail, the links for password recovery and address confirmation,
is `lib/account_mail.php`, `lib/account_recovery.php` and `lib/account_verify.php`, served by `account.php`: a link's
token is stored only as its SHA-256 hash, used once and expires.

## Daily maintenance

Once a game day, `resurrection_maintenance_run()` (`lib/maintenance.php`) runs the day's work under a database lock:
`lib/newday/newday_runonce.php` (expired characters, old comments, news and logs, used tokens, expired bans), then the
update check (`resurrection_update_check_maintenance()`, `lib/update_check.php`), which asks GitHub for the latest
release at most once a day and tells staff when a newer one exists. After that comes the compatible list's download
(`resurrection_compatible_list_update_maintenance()`, `lib/compatible_list_update.php`; off by default), which fetches
Dragonsys/lotgd-modules's signed list of tested modules and keeps the versions it adds. A top administrator can run
either of these two at once with a button on Game Settings (`lib/check_now.php`), but never while maintenance runs. A
scheduler starts the maintenance with `cron.php`, and a host without one calls `webcron.php` with its secret
(`lib/webcron.php`). A player's own new day is `newday.php`.

## Security

Each control's current state is a row in [SECURITY-STATUS.md](SECURITY-STATUS.md). In the code:

- Database values bound, never pasted into SQL (`db_query()`); stored serialized data decoded only by
  `Resurrection\Security\ScalarState`; every `eval()` replaced by `Resurrection\Game\Expression`.
- Passwords hashed with `password_hash()` (`Resurrection\Security\Passwords`); sign-in throttled
  (`resurrection_signin_throttled()`, `lib/signin_throttle.php`); limits on sign-ups, comments and player mail
  (`lib/abuse_limits.php`).
- The session, CSRF and action tokens and forced navigation above; the Content Security Policy and the other headers
  on every response (`Resurrection\Http\SecurityHeaders`, the setting `csp_mode`).
- Staff rights as flags (`SU_MEGAUSER`, `SU_EDIT_USERS` and the others in `lib/constants.php`), checked with
  `check_su_access()`; every action that cannot be undone asks on a page from the server
  (`resurrection_staff_question()`).
- Secrets kept out of addresses, logs and saved pages: the setup token, the web maintenance secret
  (`resurrection_webcron_hash()`) and the account mail tokens; a page that shows a secret once is never kept
  (`resurrection_secret_output()`).

## Tests

- **`tests/unit/`**: PHPUnit, configured by `phpunit.xml`, which fails on any skip, warning or notice. The files run in
  name order on an empty database; `FreshInstallTest` installs it, and a test that needs the installed game sorts
  after it.
- **`tests/tooling/`**: Python tests: HTTP tests that run the game under PHP's built-in server
  (`start_php_server()` in `tests/tooling/loopback_server.py`), each with a mail capture
  (`tests/tooling/mail_capture.py`), and static tests over the code and the documents. `scripts/tooling-shards.py`
  splits them into five shards by measured time (`tests/tooling/shard-durations.json`), and
  `tests/tooling/test_tooling_shards.py` checks that each test runs exactly once.
- **`tests/browser/`**: checks in a real browser, run locally: `tests/browser/tap_targets.py`
  (every link and button at least 44 by 44 pixels on a phone), `tests/browser/staff_shell.py` and
  `tests/browser/event_triggers.py`.
- **`tests/support/`**: PHP helpers the tests run, such as `tests/support/database_snapshot.php`, which the release
  upgrade check uses to compare databases.
- **`tests/fixtures/`**: what the tests read: the test-only upgrade steps (`tests/fixtures/upgrade-steps/`) and the
  account editor's field table (`tests/fixtures/account-editor-fields.md`). `tests/characterization/` holds the static
  inventory of 1.1.2's bundled modules.

## CI, the release and the scripts

The workflows in `.github/workflows/` run on GitHub for every pull request and every push to `main` and `dev`
(maintenance task 46), and a pull request is merged only when they pass (`CONTRIBUTING.md`, "Run the checks"). A
release is tagged and published by the release cut workflow (`VERSIONING.md`). What the workflows do:

- `.github/workflows/modern-core.yml` runs `.github/workflows/modern-core-leg.yml` on three legs: PHP 8.5 with MySQL
  8.4, PHP 8.4 with MariaDB 10.11 and PHP 8.6 with MariaDB 11.4. Per leg: one `checks` job (Composer's validate,
  install and audit, the PHP lint, the release upgrade check in both modes, PHPUnit, both PHPStan gates, the
  historical source's check and the project's validator), five `http` jobs (a fresh install, then one shard) and a
  `result` job that is the leg's verdict.
- `.github/workflows/baseline-integrity.yml` checks the historical tag and the 417 files of the 1.1.2 source
  (`scripts/verify-historical-baseline.py`), the project's metadata (`scripts/validate-project.py`), and runs the Python
  tests on the runner's PHP with no database.
- `.github/workflows/sonarqube.yml` runs a SonarQube Cloud scan with the settings in `.github/sonar-project.properties`;
  while the repository has no SonarQube token secret, the scan is skipped with a notice.
- `.github/workflows/release-cut.yml`, run by hand on `main`, makes a release's annotated tag (v and the version),
  builds the package twice (`scripts/build-release-package.py`) and publishes the GitHub release "LoGD: Enhanced
  X.Y.Z" (maintenance task 69, `docs/RELEASE-CHECKLIST.md`). It never moves or recreates a tag.
- Other scripts: `scripts/local-play.py` (the game on your own computer with Docker, `local/compose.yaml`),
  `scripts/lint-php.py`, `scripts/asset-versions.py`, `scripts/update-compatible-modules.py` (copies the compatible
  list in at each release), `scripts/art/` and `scripts/wiki/` (the generator for the LoGD wiki's pages,
  `docs/WIKI-GENERATOR.md`).
