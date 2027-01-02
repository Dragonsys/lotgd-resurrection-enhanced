# Module author guide

For anyone writing a module for Legend of the Green Dragon: Enhanced, or porting one from LoGD 1.1.2. A 1.1.2
module's shape is unchanged: one file `modules/<name>.php` with its `_getmoduleinfo()`, `_install()`, `_uninstall()`,
`_dohook()` and `_run()` functions, the same settings and preferences, and nearly all of the same hooks. What is new
are the rules every page now follows: a Content Security Policy, an entry guard on every internal file, POST and CSRF
for every change, one-use action tokens for game actions, and no secret in a kept page. This guide says what each rule
asks of a module, with the helper to use.

Words in `code font` are functions, hooks, classes, constants, settings or files exactly as the code names them
(`tests/tooling/test_module_author_guide.py` checks that each one exists). `mymodule` stands for your module's name.

**The 22 bundled modules and the compatible modules install.** The Modules page installs a module only if it is in
`resurrection_bundled_modules()` (`resurrection_module_bundled()`), or it is on the compatible module list
(`resurrection_compatible_modules()`) and every one of its PHP files is exactly as listed for a tested version
(`resurrection_module_compatible()`, maintenance task 26 of this modified version). Any other installed module may only
be deactivated. A module you write runs on a server of this game only after it is admitted into a release (section 9)
or added to the compatible list. The game bundles these 22 modules (`docs/MODULE-POLICY.md`).

A module converted and tested in Dragonsys/lotgd-modules is added to that repository's compatible list
(`compatible-modules.json`) when it is marked tested, and the game copies the list into `lib/compatible-modules.json`
at each release (maintenance task 53). A changed file, even at the same version number, is refused until a list naming
the changed code is copied in. A server whose host turned on the `modlist_update` setting (off by default; maintenance
task 57) accepts a signed list that adds it instead, once it has been downloaded (`lib/compatible_list_update.php`). A module in the
enhanced folder of Dragonsys/lotgd-modules, with a zip on that list, can also be downloaded from the Modules page of a
server that turned on `module_download` (maintenance task 161); the page checks the zip against the list's SHA-256 and
the PHP files against their listed hashes, as it does for files you upload.

Module code is trusted PHP. It runs with the game's full rights over the database and the server, so these rules are
what keeps a module from undoing the game's protections. They are not a sandbox.

## 1. The entry guard

Every PHP file under `modules/` (the module and any support file in `modules/mymodule/`) must start with this line,
right after `<?php` (and after `declare` and `namespace`, if the file has them):

```php
<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
```

The game's pages (`runmodule.php`, `village.php` and the others) define `RESURRECTION_ENTRY` before anything else, so
the guard passes when the game loads the module. A browser that asks for the module's file directly gets an empty 404:
nothing runs and nothing is printed. The sample server rules (`docs/hosting/nginx.conf`, `docs/hosting/apache.conf`,
`docs/hosting/htaccess`) also refuse `modules/` entirely; the guard protects a host that did not install them.

`tests/unit/EntryGuardTest.php::testEveryInternalFileChecksTheConstantFirst` fails on any file under `modules/`,
`lib/` or `src/` whose first statement is not this check, and
`tests/tooling/test_operator_pages.py::test_internal_files_answer_a_direct_request_with_an_empty_404` asks for them
directly.

## 2. Hooks

A module still registers hooks with `module_addhook()` or `module_addhook_priority()` in its `_install()`, and gets
them in `mymodule_dohook($hookname, $args)`, which returns `$args`. `modulehook()` calls them as in 1.1.2.

### Hooks Resurrection added

- **The `scene` hook.** Each player page shows a scene picture above its text (Phase 5). The hook gets
  `['script' => ..., 'scene' => ..., 'alt' => ...]`: the page's script (such as `runmodule.php`), the scene it will
  show and that scene's alt text. Set `scene` to another scene in `assets/scenes/` (by its file name without the
  extension, such as `forest`), with your own `alt` if you like, or to `''` for no scene. A scene that does not exist is ignored. The
  hook is asked only on player pages. A module's own page shows the fallback scene unless the module declares a scene of its own in its `art` key (see
  "What a module declares to the game") or this hook names one. Since maintenance task 110 (issue #95) the scene you are given is the one
  that will be shown: a page's more particular scene (the mausoleum, the inn's room, a race village, and so on) when
  its file is in `assets/custom/scenes/`, otherwise the page's usual one; you may name any scene that has a file.
- **Your own banner: `file`.** (Maintenance task 111, issue #162.) A module with a place of its own can show a banner
  picture of its own instead of a scene the game has. In the same hook set `file` to the path of the picture, such as
  `assets/mymodule/scene.webp`, and `alt` to its alt text. The game shows it only if all of this holds:
  - the path is `assets/<yourmodule>/<name>.webp` or `<name>.png`, where `<yourmodule>` is your module's own name (the
    name of its file in `modules/`, exactly), with any folders below it. Names use letters, digits, `_` and `-`, and
    the only dot is the extension's, in lower case. A path with `..`, a URL, a query or another folder is refused. The
    folder is `assets/`, not `modules/`, because the server rules refuse `modules/`. The game's own folders in
    `assets/` (`Art::GAME_FOLDERS`) are never a module's, whatever it is called. The one other path is a banner staff
    uploaded for your module's own editor, `assets/uploads/<yourmodule>-<kind>/<number>.webp` (see "A picture staff can
    upload", below);
  - the file is yours: the game calls the hook module by module, and `file` must be in the folder of the module that
    last changed it. Another module's file, even one that is valid, is refused;
  - it is a regular file the game can read, and neither it nor a folder on its path is a link;
  - it is at most 400 KB (`Art::MODULE_PORTRAIT_BYTES`), and its contents are the image its extension says (a PNG
    renamed .webp is refused);
  - it is 600 to 2400 pixels wide and 200 to 800 high (`Art::MODULE_SCENE_MIN_WIDTH` and the constants beside it), and
    its width divided by its height is from 2.5 to 3.5 (`Art::MODULE_SCENE_MIN_RATIO`, `Art::MODULE_SCENE_MAX_RATIO`).
    The game's scenes are 1200 by 400 (3 to 1). Half to double that size works, in a shape the banner's slot shows
    whole on a phone and on a wide card.

  The banner is shown at the file's own size, with a version stamp on its URL (`?v=`, the first 12 hex characters of
  the SHA-256 of the file, as the custom art's addresses have), so a file you replace is fetched again. Its alt text is
  your `alt` (escaped on the page, color codes removed), or the page's own title when you give none. Anything that fails
  a check is treated as if you had not named a file. The page shows the scene it would show without it, never a broken
  image, and nothing else about the page changes.

  For one page the game picks, in order, a valid `file`, then the `scene` you name (`''` for none), then the page's more
  particular scene (task 110) when its file is there, and last the page's usual scene. A valid `file` wins over a
  `scene` named beside it, and over a more particular scene of the page, so your page's own banner shows on your own
  page. The hook is asked on every player page, so answer only where the page is yours, by `script` and
  `$_GET['module']`, as the example does. A module's editor page, a pop-up and the superuser and operator pages have no
  scene, whatever the hook says. `assets/LICENSE` does not cover your folder, so give it its own license file, and say
  that a picture you generated is generated. Give `alt` already translated, as any text a player reads.
- **The `faq-entries` hook.** (Maintenance task 121, issue #176.) Your module's rules, written where players read
  them: the F.A.Q.'s contents link a page of the questions the active modules add. The hook gets
  `['entries' => []]`. Append your entries to `entries` and return the arguments. An entry is plain data, never code,
  with `title` (the question, required), `text` (the answer, required), `section` (optional) and `order` (optional).
  - `section` is one of the game's groups: `Game play`, `Places` or `Money and items` (any case, `game-play` is
    `Game play`). A missing or unknown name, or anything that is not text, puts the entry in `Modules`. A module cannot
    make a group.
  - `order` is a whole number from -1000 to 1000 (a number, or a string of digits): the lowest comes first inside the
    group. Anything else is 0. Entries with the same order stay in the order you gave them, and your module's come
    after those of a module the game asked first (the hook's priority, then the module's name).
  - Write `title` and `text` in English. The game translates both in your module's schema, `module-mymodule`, the one
    your own `output()` calls use, so a translator can give your questions in another language without your doing
    anything. Do not translate them yourself. A `title` is plain text on one line, at most 120 characters, its color
    codes removed. A `text` is at most 2000 characters and may use color codes, `` `n ``, `` `b `` and `` `i ``. The
    codes that lay out the page (`` `c ``, `` `H ``, `` `< ``, `` `> ``, `` `w `` and `` `h ``) are removed, and a color
    or style you leave open is closed at the end of the entry.
  - The text is shown as text, so HTML and PHP in it are escaped and run nothing. Put no link or markup in an entry. A
    module with many questions asks for a page of its own (next but one point).
  - What is not well formed is dropped without an error: an entry that is not an array, or has no `title` or no `text`
    that is a non-empty UTF-8 string. The game reads at most 25 entries from your module and shows at most 100 on the
    shared page (50 from a module with a page of its own, below).
  - **A page of your own.** (Maintenance task 125, issue #189.) Beside `entries`, set `$args['page'] = true` (exactly
    `true`) to have your own page instead of a place on the shared page, "Frequently Asked Questions from the Game's
    Modules". Optionally set `$args['pagetitle']` to its title: plain text on one line, at most 120 characters, written
    in English and translated by the game in your module's schema like the entries. Without one the page is "Frequently
    Asked Questions from" and your module's name. The page is `petition.php?op=faqmodules&module=<yourmodule>`, in the
    shared page's look, and a visitor and a player alike open it with their navigation. The F.A.Q.'s contents page links
    it by its title under the link to the shared page. Its questions are not on the shared page, and it is read for 50
    entries, not 25, while the shared page keeps its 100 whatever the own pages hold. Every page of questions, the shared
    page too, has a table of contents at the top with your groups' names and a link to each question. The address takes
    only a name of letters, digits and `_`, and an unknown, inactive or page-less module name shows "no such page". The
    switch `faqmodules` hides your page and its link too. A module with no usable entry has no page. Do not use
    `runmodule.php` for these questions, because the F.A.Q. keeps the game's navigation, which a module page's link
    would not pass.
  - Each module is asked on its own with an empty list, so you cannot see or change another module's entries. The hook
    is asked for a visitor who is not signed in too, so an entry is the same for every reader; do not read the
    player. Only an active module is asked, and the Game Settings switch `faqmodules` ("Show the questions modules
    add to the F.A.Q.", default yes) hides every module's entries.
  - The bundled `villages` and `contracts` modules answer it from `villages_faq_entries()` and
    `contracts_faq_entries()`, and both ask for a page of their own (`villages_faq_page_title()` and
    `contracts_faq_page_title()` give the titles), so with only the bundled modules on nothing is on the shared page. A
    module that already registered its hooks needs its version raised so that the upgrade
    command registers `faq-entries` (section 8).
    The `villages` module (1.3.0) has no `faq-toc` page of its own any more (maintenance task 123, issue #185): a link
    printed by `faq-toc` led to a page of the module's, and the F.A.Q. keeps the game's navigations, so that link was
    never saved and the page never opened from there. Its help is its entries. A module whose page must open from
    the F.A.Q. cannot rely on `faq-toc`; put what the page says into `faq-entries`, with `page` if you want a page of
    your own (Villages does since 1.3.0, with the title "Frequently Asked Questions on Travel and Villages"). A hook you
    stop registering is dropped by the same version rise: the upgrade removes a module's hooks before its install
    registers them again.
- **The `creatureportrait` hook.** A foe's card shows a portrait. A creature with no portrait of its own (any creature a
  module adds) gets the portrait of its type. The hook gets `['creature' => ..., 'fight' => ..., 'type' => 'unknown']`;
  set `type` to one of `Art::CREATURE_TYPES`: humanoid, beast, undead, spirit, monster, demon, construct, plant,
  dragon or unknown. Anything else is unknown.

  A module that has a picture for its own foe (maintenance task 138, issue #212, since 1.9.0) can also set `src`: the
  path of a file of its own in `assets/<module>/` (not `modules/`, which the server rules refuse, and not the game's
  `images/` folder, which is left to the 1.1.2 files), such as `assets/<module>/<name>.webp`. The rules are the race
  portrait's (`raceportrait`, below): it ends in .webp or .png, its folder and file names hold only letters, digits,
  `_` and `-`, and the game uses it only if it is a regular file in `assets/` (a folder that is a link out of
  `assets/` is refused), its contents are the image its extension says, it is at most 400 KB and each side is 64 to
  2048 pixels. The card shows it 80 pixels wide, the height from the file's own, with a version stamp on its address
  so a changed file is fetched again. Anything else (a path outside `assets/`, a missing file, another type, a file
  too large, a value that is not text) is ignored and the foe shows the picture of its `type`, so a bad answer never
  breaks the fight page. Name a `type` as well, because a game without this change ignores `src`. The bundled Villages
  module does this for its road monsters (maintenance task 150): it knows its foe by `createdby` and a `creatureid`
  far above any creature's, and sets `src` to `assets/villages/monsters/<slug>.webp` (or to the picture staff uploaded
  for the monster, since maintenance task 153) and `type` to the monster's type.

  The hook is asked once for each card, and only for a foe with no portrait of its own. A seeded creature or master
  keeps its own, and so does a creature or master that staff gave a picture in its editor (maintenance task 153).
  Neither reaches the module, and a PvP victim and the Green Dragon never ask it. Mark your foe in the
  stored fight (the Twin Rats set `createdby`) and answer only for that mark, and give the foe a `creatureid` that no
  creature of the game has, so the card has no portrait of a stock creature in the way.
- **The `bountyclaimed` hook.** (Maintenance task 113, issue #40.) Dag Durnick's bounties are collected at his table
  and no longer paid when a player wins a PvP fight. A win marks the loser's open bounties as won, and the winner
  collects them from Dag. The hook fires once for each collection, after the collection has committed and the gold is
  in the player's purse, so a module can count it (the daily contracts' "collect a bounty" goal does). It gets
  `['acctid' => ..., 'gold' => ..., 'bounties' => ...]`, and nothing it returns is used. `acctid` is the collecting
  player's account ID, `gold` the total paid (a whole number above 0), and `bounties` the list of what was paid, each
  `['id' => ..., 'target' => ..., 'amount' => ...]` with the bounty's ID, the account ID of the player it was on and its
  gold. It never fires for a collection that paid nothing (a refused form, a repeated one, or nothing waiting), and a
  module that fails inside it does not undo the payment. The bundled `dag` module fires it from
  `dag_collect_bounties()`, which a module should not call itself, because the player's form, with its one-use action
  token, is the only way to collect. The bundled `contracts` module listens to it for its "collect a bounty" contract
  and counts each bounty in `bounties`.
- **The `forestwin`, `forestevent` and `bankdeposit` hooks.** (Maintenance task 115, issue #39.) Three events a
  module can count, each fired once for the player whose request it is, with nothing the hook returns used.
  `forestwin` fires at the end of a forest fight that the player won (`forestvictory()` in `lib/forestoutcomes.php`),
  with `['acctid' => ..., 'search' => ..., 'foes' => ...]`. `search` is the kind of search that began the fight,
  `normal`, `slum`, `thrill` or `suicide`, read from the fight's stored options and never from the request, and `foes`
  is the number of creatures beaten. `forestevent` fires when a forest search draws a special event, before the
  event's page is shown, with `['acctid' => ..., 'event' => ...]`, where `event` is the event's `specialinc` value such
  as `module:fairy`. It does not fire again when the player returns to an event that is already waiting. `bankdeposit`
  fires when gold is deposited at the bank (`resurrection_bank_deposit()` in `lib/bank_authority.php`), with
  `['acctid' => ..., 'amount' => ..., 'balance' => ...]`, the gold deposited and the balance after it. A refused
  deposit does not fire it.

  `forestwin` and `bankdeposit` fire inside the player's locked transaction, so a handler must not start another
  `resurrection_player_mutation()`. What it writes with `db_query()` is kept or rolled back with the win or the
  deposit, and a handler that throws makes the win or the deposit fail, so catch what your handler can throw.
  `forestevent` fires outside it, and a failure there is logged and ignored. The bundled `contracts` module counts all
  three, and `pvpwin` and `bountyclaimed` too.

```php
<?php
function mymodule_dohook($hookname, $args){
	switch ($hookname) {
	case "scene":
		// Your page shows a banner of your own (a 1200 by 400 file you ship); on another page do nothing.
		if ($args['script'] === 'runmodule.php' && ($_GET['module'] ?? '') === 'mymodule') {
			$args['file'] = 'assets/mymodule/scene.webp';
			$args['alt'] = 'The Haunted Glade';
		}
		// Or name a scene the game has, such as the forest: $args['scene'] = 'forest';
		break;
	case "creatureportrait":
		if (($args['creature']['creaturename'] ?? '') === 'Lantern Wisp') {
			$args['type'] = 'spirit';
			$args['src'] = 'assets/haunted/wisp.webp'; // Optional: a picture of the module's own, for the card.
		}
		break;
	case "mountportrait":
		if (($args['mount']['mountname'] ?? '') === 'Dune Camel') $args['portrait'] = 'assets/mymodule/camel.webp';
		break;
	case "faq-entries":
		// Plain data for the F.A.Q.'s page of module questions; the game checks, sorts and shows it as text.
		$args['entries'][] = ['title' => 'Where is the Haunted Glade?', 'text' => 'North of the forest. Bring a lantern.',
			'section' => 'Places', 'order' => 10];
		// Optional, for a module with many questions: a page of its own, with a table of contents.
		$args['page'] = true;
		$args['pagetitle'] = 'The Haunted Glade Guide';
		break;
	}
	return $args;
}
```

The `header-graveyard` hook fires as it did in 1.1.2 (where `page_header()` called it as the graveyard's
`header-{script}`); the graveyard's code now names it itself. The hooks `camplocs` and `stablelocs` still fire, through
`resurrection_object_locations()`: they give the places the companion and mount editors offer under Availability, each a
place where the camps or stables offer it, keyed by the stored value. Since maintenance task 141 (issue #214) the Villages
module (`villages`) answers them, for every village that is a place and that a module registered or staff added, and drops
every other village a module tries to add (the module runs its answer last). A module that adds a village registers it
(see "A module that makes more villages" in section 2) and does not answer these hooks for it. A mount or companion
stored with a place no hook gives shows in the editors as available nowhere, with the place named, and a save keeps it
until staff choose another.

- **The `stables-offer` hook.** (Maintenance task 139, issue #217.) A module can treat players differently at Merick's
  stables: leave a mount out for one player, refuse one player's purchase with words of its own, or charge one player
  another price. The hook gets, for one mount and the player who is looking, `['mountid' => ..., 'mount' => ...,
  'acctid' => ..., 'hide' => false, 'refuse' => '', 'gold' => ..., 'gems' => ...]`: the mount's ID and its whole
  row from the `mounts` table, the player's account ID (the player is `$session['user']`) and the answers, set to
  the usual: the mount's own price and no objection. Change what you want and return the arguments.
  - `hide` set to `true` leaves the mount out for this player everywhere: it is not in the stables' list, it cannot
    be examined or bought, and a purchase form posted by hand for it is refused as for a mount that does not exist.
  - `refuse` set to a text, or to `true` for Merick's own words, keeps the mount in the list and lets the player look
    at it, but refuses the purchase: nothing is charged and nothing changes, and the stables page shows the text.
    The text is plain: it is cut at 300 characters, line breaks and control characters become spaces, the colour
    codes work, and anything that looks like HTML is shown as written, never run. Say it the way the module's
    other texts are said, through the module's own translation.
  - `gold` and `gems` set to the price this player pays instead. A price is a whole number from 0 to 2147483647,
    given as an integer, a float with no fraction (what PHP's rounding returns) or a string of digits. An answer that
    is not one refuses the purchase rather than charging a price nobody chose.
  - The hook is asked only about a mount the stables offer anyway (active, stabled in the player's village or
    everywhere, within the player's Dragon kills), so it can take a mount away, refuse it or change its price, and
    never add a mount the stables do not offer. `hide` wins over `refuse`. Several modules answer one after another,
    each getting the answer before it.
  - It runs wherever the stables decide: for every mount in the list, on examining a mount, on the purchase screen and
    again, inside the player's locked purchase, when the purchase is confirmed. The confirmed purchase asks once, and
    that one answer decides whether the mount is offered, whether it is refused, whether the player can afford it, what
    is charged and what is kept as the price paid. The price shown and the price charged therefore cannot drift apart,
    and a form posted straight to `stables.php` gets no further than a module allows. The hook may be asked several
    times in one page view, so it only answers: it prints nothing, saves nothing and changes no player. Ask for what
    you need in the player's `$session['user']` and your own preferences.
  - A trade-in or a sale gives back two-thirds of what the player paid, not of the price on the mount. The stables
    keep the price paid for the mount the player owns (one preference row, `resurrection_stables`/`paid`, which names
    the mount and counts only while the player still has it), so a mount bought cheaply cannot be sold back at the
    mount's own price. A player who bought before the price was kept, or got the mount some other way, gets
    two-thirds of the mount's own price, as before.

  ```php
  function mymodule_dohook($hookname, $args) {
      global $session;
      if ($hookname !== 'stables-offer') return $args;
      $id = (int)$args['mountid'];
      if ($id === (int)get_module_setting('beastid') && $session['user']['name'] !== 'Gharn') {
          $args['hide'] = true;                       // only Gharn may buy the Bloodbound Beast
      } elseif ($id === (int)get_module_setting('horseid') && get_module_pref('shunned', 'mymodule') > 0) {
          $args['refuse'] = translate_inline('The Truehorse snorts and turns away from you.');
      } elseif ($id === (int)get_module_setting('wagonid') && $session['user']['race'] === 'Dwarf') {
          $args['gold'] = (int)round($args['gold'] * 0.8);   // a fifth off for the dwarves
      }
      return $args;
  }
  ```
  `tests/fixtures/stables-offer/stablesoffer.php` is a small module that does all three, from its settings.

- **The `mountportrait` hook.** (Maintenance task 140, issue #216.) The stables' Examine page shows a portrait of the
  mount above its name, in the style of a foe's card portrait. It sits beside `stables-offer` (above) but is
  independent of it: `stables-offer` decides whether this player is offered the mount, and the portrait is shown only
  for a mount that is offered. The game picks the first file that exists. That is the picture staff uploaded for the mount in the Mount Editor
  (maintenance task 153, "A picture staff can upload", below), then the mount's own, by `mountid` (the
  three bundled mounts, Pony, Gelding and Stallion, have one, and a host's own WebP or PNG in
  `assets/custom/portraits/mount/<mountid>.webp` replaces it), then the file your module names, then the picture of the
  mount's category (`mountcategory` lowercased, with anything but letters and digits between words turned into one
  hyphen; the bundled one is `horses`), and last the neutral mount's.

  The hook is asked only for a mount that has no file of its own and no uploaded picture, once for each mount in a request. It gets
  `['mount' => ..., 'portrait' => '']`, where `mount` is the mount's row from the mounts table (`mountid`, `mountname`,
  `mountcategory` and the rest). When the mount is yours, set `portrait` to the path of a file of your own in
  `assets/<module>/`, under the same rules as the `raceportrait` hook's (below): it ends in .webp or .png, the folder
  and file names hold only letters, digits, `_` and `-`, and it is a regular file of at most 400 KB with each side 64 to
  2048 pixels and the type its extension says. The page shows it 80 pixels wide, with the mount's name as its alt text.
  Anything else is ignored and the category's picture shows, so a bad answer never breaks a page.

  The character panel's Mount row does not use the portrait. Its icon comes from the category alone:
  `assets/custom/icons/mount-<category>.webp`, or the same name as a PNG, else `assets/icons/mount-<category>.svg`, else
  the plain mount icon (the category lowercased, each run of anything but letters and digits one hyphen). A mount pack
  that adds a category can ship its icon in its zip at one of those paths, as a square image that reads at 16 pixels. A
  portrait you generated is said to be generated.
- **The `pvplistcolumns` hook.** (Maintenance task 155, issue #38.) The PvP target list, in the fields and in the inn's
  list of who is upstairs, asks once for a value to show beside each player at the place, such as the bounty on them.
  The hook gets `['targets' => [...], 'columns' => []]`: `targets` is the account IDs (whole numbers) of the players the
  list could show at this place, and `columns` holds what modules asked earlier added. Add a column under a key of your
  own (lower case letters, digits and `_`, starting with a letter, at most 20 characters) and return the arguments. A
  column is `['title' => ..., 'values' => [...], 'only' => ..., 'sort' => ...]`:
  - `title` is the header, already translated (`translate_inline()` in your hook is in your module's schema), at most 40
    characters.
  - `values` maps an account ID from `targets` to a whole number above 0, shown in the cell. A player with no value has
    no entry. An ID that was not in `targets`, and any value that is not a whole number above 0, is dropped.
  - `only` and `sort` are the optional texts of two links the list adds: one that narrows the list to the players with
    a value, and one that puts the largest value first. Leave one out for a column that should not offer it. A text is
    translated already and at most 40 characters.

  The list shows a column only when a player it lists has a value in it, and the two links come with it, so a module
  that has nothing to say for these players should add nothing, as the `dag` module does when nobody listed has an open
  bounty. The list keeps at most three columns, and the narrowing and the order apply to the players at the place, not
  to the count of people sleeping elsewhere. Do not put a value in a column that players should not see: the column is
  shown to everyone who can open the list, and the game's own list never shows another player's gold. The bundled `dag`
  module answers with the sum of each player's open bounties, `dag_pvplistcolumns()` in `modules/dag/misc_functions.php`,
  and `pvpmodifytargets`, which receives the same rows before this hook, stays as it was.
- **A sign-up signs the player in.** Since maintenance task 89 a sign-up that need not confirm its address
  (`requirevalidemail` off) signs the new player in by the code `login.php` runs, so the hooks `check-login` and
  `player-login` also fire in the request that makes the account (`create.php`), after the hook `process-create`, and
  the request then redirects to `village.php`. A sign-up that must confirm its address does not sign in: neither
  hook fires for it until the player signs in. A player held by a sign-in limit stays signed out: the account stands,
  neither hook fires, and the page tells the player to sign in by hand.

### What a module declares to the game

The game's own code names no module (maintenance task 169, issue #281: if the core depends on a module, it is not a
module). Where the game has to treat a module in a particular way, the module says so in the array its
`mymodule_getmoduleinfo()` returns, under one of the keys below, and the game reads it from there. The keys are checked
by `\Resurrection\Game\ModuleDeclaration` and `\Resurrection\Ui\ModuleArt`, and `resurrection_module_declarations()`
finds them. Every key is optional, and these rules hold for all of them:

- A key that is not what it should be (the wrong type, a name with a character outside the allowed ones, more entries
  than the limit, a rule that names a setting the module does not declare) is cleaned, never trusted: the part that is
  wrong is dropped. The one exception is the guard of `secured_event`, which a mistake can never remove (below).
- A declaration can add a guard, keep something the game would throw away, or clear what only the module left behind. It
  cannot loosen a rule the game keeps, and it cannot name another module's data: every name is the module's own, and the
  game puts the module's name in front. Two keys name something that has no module name in front of it, and the game
  checks them harder: `reset_tables` names a table, so the game refuses every table of its own, and `event_links` names an
  address, so the game asks the module only about the runmodule page that is its own.
- A module that is not installed contributes nothing. The seven keys that only guard, keep or clear (`secured_event`,
  `setting_rules`, `keep_prefs`, `exact_buffs`, `exact_companions`, `reset_tables` and `fight_types`) are read for an installed module whether it is on or off, so a module that is switched
  off loses no protection and leaves nothing behind. `art`, `newday_integers`, `event_links`, `master_texts`, `upload_kinds` and `specialty` are read only for a module that is on, with its requirements met
  (`specialty` is also read for an installed module that is off, only to put a name to a specialty a player still has).
- Nothing is stored: the game asks the module on the page that needs it. A module that adds a key to a game that already
  has it installed needs no upgrade step.

```php
function mymodule_getmoduleinfo() {
    return array(
        "name"=>"My Module",
        "version"=>"1.0",
        "author"=>"Me",
        "category"=>"Forest Specials",
        "download"=>"core_module",
        "secured_event"=>array("ops"=>array("give", "dont")),
        "setting_rules"=>array("pairs"=>array(array("lowest", "highest"))),
        "keep_prefs"=>array("canedit"),
        "exact_buffs"=>array("mybuff"),
        "exact_companions"=>array("mycompanion"),
        "reset_tables"=>array("mymodule_rows"),
        "fight_types"=>array("myambush"),
        "event_links"=>array("travel"),
        "upload_kinds"=>array("mymodule-lantern"),
        "master_texts"=>array(array("master"=>"Gadriel the Elven Ranger", "race"=>"Elf", "win"=>"Well fought.", "lose"=>"A worthy foe.")),
        "settings"=>array(
            "lowest"=>"The smallest amount,range,1,100,1|10",
            "highest"=>"The largest amount,range,1,100,1|50",
        ),
        "prefs"=>array("canedit"=>"Can edit,bool|0"),
    );
}
```

The longer shapes, as the bundled modules write them:

```php
function mymodule_getmoduleinfo() {
    return array(
        "name"=>"My Module",
        "version"=>"1.0",
        "author"=>"Me",
        "category"=>"Inn",
        "download"=>"core_module",
        "setting_rules"=>array(
            "pairs"=>array(array("lowest", "highest")),
            "minimums"=>array("gain"=>0),
            "within"=>array(array("setting"=>"cost", "low"=>"lowest", "high"=>"highest", "when"=>array("random"=>"1"))),
        ),
        "newday_integers"=>array(
            "prefs"=>array("skill"=>array(0, 999999999)),
            "settings"=>array("bonus"=>array(0, 4294967295)),
        ),
        "art"=>array(
            "place"=>"inn",
            "scene"=>"mymodule",
            "names"=>array("mymodule"=>"My Module's Room"),
        ),
    );
}
```

- **`secured_event`: a forest event that spends something.** A module's event that changes the player's state (gold,
  gems, hit points, a fight) is secured: each choice it offers is a POST with the form's token and a one-use action token,
  and a request without them is refused (`lib/event_security.php`, the part of the guide on action tokens in section 5).
  The value is an array with `ops` and `state`. `ops` are|false)`. `ops` are the choices the event offers besides its
  entrance, each a lower-case word of up to 20 letters (up to eight; `search` is the entrance's own and is ignored). The
  entrance, the page that asks "Continue this encounter?", is always allowed. `state` set to `true` (only the boolean)
  binds each choice to the state the event had when its page was drawn, which the module gives in
  `mymodule_eventstate($lock)`: it returns an array, and with `$lock` true it reads the rows under lock. An event whose
  module declares `state` and has no such function is refused, not left open. A declaration that is present but is not an
  array still secures the event, with no choices of its own: a mistake in it must never leave the event unguarded. An
  event that declares nothing needs no more than 1.1.2 asked.
- **`setting_rules`: how a module's settings must agree.** Settings are checked when the module's settings form is
  saved (`lib/typed_editor.php`). `pairs` is a list of two names of the module's own settings, the lowest and then the highest, the first never above
  the second. `minimums` maps a setting to the whole number it must never be below. `within` is a list of rules with
  `setting`, `low` and `high` (the setting is kept between the two others) and an optional `when`, a setting and a text
  value, which makes the rule hold only while that setting has that value (the second example below). A rule that names a setting the
  module does not declare is dropped. The game's own settings (`core`) cannot be given rules here.
- **`newday_integers`: a stored number the new day reads.** It has `prefs` and `settings`, each mapping the name of one of
  the module's own preferences or settings to its lowest and highest value. The new day (`lib/newday_daily.php`) refuses to run for a player
  whose stored value of one of these is not a whole number between its bounds, which is what keeps a damaged value from
  reaching the day's arithmetic. The bounds are whole numbers from -2147483648 to 4294967295, the first not above the
  second; bounds that are not are replaced by 0 and 4294967295, so the value is still checked.
- **`keep_prefs`: preferences a reset keeps.** A list of names of the module's own preferences. A game reset and an
  Ironman character's fall (`lib/game_reset.php`, `lib/ironman.php`) delete every module preference but these: a staff
  permission or a player's own choice rather than the character's state. A module can also add to the list at run time
  through `keepprefs` in the arguments of the game reset's hook.
- **`exact_buffs`: a buff only your module writes.** A list of buff ids (letters, digits and underscores, up to 64
  characters; up to 50). The buff list the game reads back from a player (`src/Game/BuffState.php`) accepts any buff
  made of the game's vocabulary; a buff your module writes can have a stricter shape that only you know. Declare its id,
  and define `mymodule_exactbuff($id, $buff)`: it returns the buff as your module stores it (the keys in your order, the
  numbers as numbers), or throws `DomainException` for a buff that is not exactly yours. The game asks it wherever it
  reads a stored buff (`resurrection_exact_buff()` for one, `resurrection_exact_buffs()` for the list, which the page load
  runs first and answers with a 400 when a buff is refused). It is read for an installed module whether it is on or off,
  so the buff stays checked while the module is switched off; a module that is not installed owns nothing, and its old
  buffs are read by the vocabulary like any other. Cedrik's Potions declares `transmute` this way, and the two specialty
  modules the ids of their skills' buffs (`da1` to `da5` and `da0`, `ts1` to `ts5` and `ts0`). An id you do not declare is
  read by the vocabulary, never refused for being exact.
- **`exact_companions`: a companion only your module writes.** The same for the list of companions a player has
  (`src/Game/CompanionState.php`): a list of companion ids (the key the companion has in the list), up to 50, and
  `mymodule_exactcompanion($id, $companion)`, which returns the companion as your module stores it or throws
  `DomainException`. The game asks it through `resurrection_exact_companion()` wherever it reads the list, for an installed
  module whether it is on or off, and reads the companion by the vocabulary when no installed module owns the id. The Dark
  Arts module declares its `skeleton_warrior` this way.
- **`reset_tables`: tables of your own that a game reset empties.** A list of plain table names (letters, digits and
  underscores, up to 50 of them, up to 50 characters each) without the database prefix. A game reset, a new season or a new
  game, empties each of these tables that exists with a plain delete of every row, inside the reset's one transaction (`lib/game_reset.php`),
  so use it for the rows your module keeps per player, as Dag Durnick's bounties do (`"reset_tables"=>array("bounty")`). It
  is read for an installed module whether it is on or off, so the old rows do not wait for a new character when the module is
  switched on again. The game never accepts the name of a table of its own (`resurrection_reset_core_tables()` lists them: the
  settings, the accounts, the mail and the rest, in any case), so a declaration cannot make a reset empty what the game keeps,
  and the reset page names the modules that declare a table. Data that needs more than deleting rows is what the `game-reset`
  hook is for.
- **`fight_types`: the kinds of fight your module leaves behind.** A list of short lower-case words (up to 20 letters), the
  `type` your module gives the options of a fight it stores in `accounts.badguy` (see "A fight on the road" below). The game
  clears a stored fight of such a type, in the session and in the account, when the player opens any page of the game that is
  not `runmodule.php` or a pop-up, so a fight the player walked away from does not lock them out of the forest
  (`resurrection_discard_left_module_fight()`). It is read for an installed module whether it is on or off. A type the game
  keeps for its own fights (`forest`, `dragon`, `train`, `graveyard` and `pvp`) is refused. The game clears the fight only
  while your module is installed, because nothing else declares the type, so clear the stored fights of your type in your
  `_uninstall()` too, as the Villages module does. The type is also how the game reads a fight that your module stores in the
  forest's shape (maintenance task 175, issue #281): `\Resurrection\Game\ForestCombatState::read($session['user']['badguy'], 'myambush')`
  checks it as the forest fight's schema with your own type and no search kind, and `resurrection_combat_specialty(false, 'myambush')`
  asks the same. The game names no type of its own for this: the type counts only while a module that is on declares it, so with your
  module off, or without the declaration, the read throws `InvalidArgumentException` (the specialty is then unavailable), and a type
  the game keeps for its own fights is never yours.
- **`event_links`: the page your module runs events on.** A list of event types (short lower-case words such as `travel`;
  see "The `travel` event type" below) for which your module runs secured events on a page of its own. For an event of such a
  type the game asks your `mymodule_eventlink($type, $baseLink)` whether an address is the page your module built for it, and a
  secured event runs under that address only when the answer is `true` (any other answer, or no such function, refuses the
  event). The game asks only about an address that starts with `runmodule.php?module=mymodule&`, ends with `&`, is no longer
  than 200 characters and is made of letters, digits and `% . _ + = & ? ~ -`, so a module can vouch for its own page and for
  nothing else, and never for the forest or another module's page. Build the address from what you stored for the player,
  never from the request, and accept exactly that shape. It is read only while your module is on. The Villages module
  declares `travel` and answers for its travel page.
- **`master_texts`: what a master says to a player of a race.** (Maintenance task 174, issue #281.) A list of entries, up to 50,
  each with a `master` (the master's name as the masters table holds it, up to 50 bytes), a `race` (the race as the player's
  account stores it, up to 25 bytes) and a `win` and a `lose` text (the words the master speaks when they win and when
  they lose, up to 120 bytes each; leave one out to keep the master's own). The training yard applies the first entry of
  the first module, by module name, that names the master and the race of the player who fights, and only while your module
  is on (`resurrection_master_texts()`); the page translates the words in its own schema, as it does the master's own.
  Plain text only: an entry with a control character or a text that is too long is dropped. The Elf module says Gadriel
  the Elven Ranger's lines to an Elf this way.
- **`upload_kinds`: the folders of the pictures staff upload for your module.** (Maintenance task 175, issue #281.) A list of
  folder names under `assets/uploads/`, the kinds your editors pass to `resurrection_image_slot()` and
  `UploadedImage::find()` (see "A picture staff can upload", below). Each must be your module's own name, a hyphen and one
  word of lower-case letters and digits: `mymodule-lantern`, 40 bytes at most with the word up to 20. A module whose name is
  not lower-case letters and digits cannot declare one, and the game refuses a kind of its own (`creature`, `master` and
  `mount`) and a kind with another module's name in front (`ModuleDeclaration::uploadKinds()`). The game keeps, finds and
  serves a picture only for a kind that one of its own three or a module that is on declares (`UploadedImage::validKind()`,
  `resurrection_module_upload_kinds()`), so a kind you forget to declare, or one read while your module is off, is refused at
  every door and nothing is written. The Villages module declares `villages-monster` and `villages-village`.
- **`mymodule_uninstalllosses()`: what your uninstall step does.** This one is a function, not a key. Before a module is
  uninstalled, the Modules page says what is deleted, for good, with counts: what every uninstall deletes (settings,
  preferences, hooks), then what the module's own `_uninstall()` does on top of that. If yours changes more (drops a
  table, moves players), define `mymodule_uninstalllosses()`: it returns a list of lines in plain English, one for each
  change, with the counts that are cheap to read. The page shows them as text, escaped. `resurrection_module_table_count()`
  gives the rows of a table, or null when the table is not there, and `resurrection_module_plural()` words a count ("1
  account", "5 accounts"). The game reads the function from the file of an installed module, on or off, and ignores an answer
  that is not a list of text lines. Dag's and the Villages module's are the bundled examples.
- **`specialty`: the specialty your module offers.** An array with the `code` (two to ten letters, which the account
  stores in its `specialty`; `MP` is the game's own and is refused for a module), the `name` (up to 40 characters, text to
  translate) and `levels`, the names of the skills your module offers, keyed by the level that gives each, which is 1, 2, 3 or 5
  (up to four). The game lists the specialties by this: the page where a character chooses one, the bartender's offer of a
  new one, the combat skill forms and the module manager's count of the players who have it. Two modules that declare the
  same code do not both count: the first by module name has it. A declaration that is not valid is dropped, so the module
  offers no specialty, with no other harm. See "A specialty module" below.
- **`art`: the scenes and names of the module's pages.** The scene each page shows (`src/Ui/Art.php`) comes from the
  active modules' declarations, loaded by `\Resurrection\Ui\ModuleArt`. Every scene name is lower-case words joined by
  hyphens and names a picture of the art folders, never a path. The keys: `place` (the game's scene the module's pages sit
  in: `village`, `inn`, `forest` and the other places `Art::PLACES` lists), `scene` (its own scene on its pages),
  `variant` (the scene its pages choose by state with `resurrection_scene_variant()`), `event` (the scene an encounter of
  the module chooses wherever it runs), `village` (a race module's village: the name is the module's own `villagename`
  setting), `editor` (a request key and the value that marks the module's editor page, which shows no scene),
  `places` (a page such as `stables.php`, or `runmodule.php:drinks` for another module's page, mapped to the scene the
  module gives it inside its own village), `names` (a scene mapped to its English name, up to 100 characters with no
  control character, translated by the game) and `namesettings` (a scene mapped to a setting of the module that holds its
  name).
  The game's own scenes always win: a module cannot rename a scene the game names, give one a setting or claim one as a
  village. A scene without a picture shows what the page showed before it, so a module can declare a scene before its
  art exists.

### A specialty module

The game's own specialty, Mystical Powers, is part of the game (maintenance task 171, issue #281; `lib/specialty_mystic.php`):
it is the default, it is always offered, and it keeps the player's skill points and uses in two account columns, so it is no
module and cannot be switched off. Every other specialty is a module, as `modules/specialtydarkarts.php` and
`modules/specialtythiefskills.php` are. A specialty module does these things:

- **Declare it** with `specialty`, and the buffs and companions it writes with `exact_buffs` and `exact_companions` (above).
- **Answer the specialty hooks.** `choose-specialty` prints the player's offer, with `resurrection_specialty_form('XX')`, and
  `set-specialty` the story once it is chosen. `specialtynames` and `specialtycolor` add the module's code to the arrays the
  pages ask for. `incrementspecialty` adds a skill point (and every third a use) for a player who has the specialty,
  `newday` gives the day's uses, `fightnav-specialties` lists the skills a fight offers (the forest, the Dragon and the road
  list them through `resurrection_combat_forms()`), and `apply-specialties` applies the skill the request names, checking the level
  against 1, 2, 3 and 5. A `dragonkill` hook clears the module's own preferences. The skill points and the uses are the
  module's preferences `skill` and `uses`; a module that has them declares them in `newday_integers` so the new day checks them.
- **Leave the player their specialty.** A module that is switched off or uninstalled keeps no one from the game: combat
  offers the players who have its specialty no skills, and their next new day asks them to choose another, saying which one
  is no longer taught (`resurrection_specialty_missing()`). So a specialty module's `_uninstall()` must not clear the players'
  specialty, or the new day could not tell them which one went away, and it has nothing of the player's to take away.
- **Use the game's own for the rest.** The page, the form (`resurrection_specialty_form()`), the buff text in the module's
  own translation schema (`module-<module>`) and the shape of what it writes are the module's; the game names none of them.

### A race module

A race module adds a race to the choice on a new character's race page and after a Dragon Kill (maintenance task
105, issue #74). Since maintenance task 142 (issue #221) the race is registered through the shared race helper,
`lib/race_helper.php`: the module describes its race as data, and the helper answers the race hooks for it. Human is not
a module: the game provides it (`lib/race_human.php`, maintenance task 174, issue #281), so it is always on offer and
cannot be switched off. The three bundled race modules, the Elf, the Dwarf and the Troll, are the model (`modules/racetroll.php` is the smallest, `modules/racedwarf.php` shows a race with extras
of its own, and `tests/fixtures/race-modules/racepixie.php` is a race that is nothing but its data). The helper is
required: the game offers, sets and keeps only the races registered through it. A module has to do these things:

- **Register the race: `<module>_race()`.** The module defines the function `<module>_race()`, which
  returns a list. Its one required key is `name`, the race's name; every other key switches on what it describes. The
  game finds a module's race by calling that function, not by asking a hook: a module with no such function, or whose
  list is not valid (`resurrection_race_spec_error()` says why), is not a race module. Its race is not on the race page,
  a form forged for it is refused, the race is not one the game knows, and a player who holds it is shown the race page
  again at the next new day, as for a race whose module is off. A name is accepted when it is text of 1 to 25
  characters with no control character, is not "0" or "Horrible Gelatinous Blob" (the "no race yet" names) and is not
  Human, which the game provides itself; when two modules name the same race, the first by module name keeps it (the Elf,
  the Dwarf and the Troll have no claim on their names any more: they are modules like yours). The name is the
  key stored in the player's `race` and the text to translate (below). Before task 142 the game asked every module for
  its `racenames` answer; the helper still gives that answer to a module that asks for it, but the game no longer asks.
- **Describe it.** The keys the helper reads, all optional but `name`:
  - `info`: what `_getmoduleinfo()` answers besides the settings (`name`, `version`, and any key of your own, such as
    `prefs`); `author`, `category` and `download` default to the bundled races' values.
  - `title`: the heading of the module's settings.
  - `village`: the race's own village, a `label` (the setting's text) and a `default` name. It adds the `villagename`
    setting. The Villages module registers the village for the race (below), from this spec, and keeps the race's players
    at home.
  - `register`: the `villages_register()` description of that village besides its name and its commentary section
    (`village-<Race>`): `texts`, `open`, `travel` and `chat`, which the Villages module reads. A text argument that is
    exactly `RESURRECTION_RACE_CITY` is the village's name.
  - `villagetext`: what the race adds to the village page: a `calendar` text, the two `newest` texts (`self` and
    `other`, about the newest player), and `extras`, a map of keys of the hook's arguments to their texts (the Dwarf's
    Bestiarium, the Elf's weapon shop). The Villages module answers `villagetext` with them for the race's village.
  - `choose` (the text on the race page, with the village's name as its one argument), `chosen` (the texts printed,
    one by one, when the race is chosen), `minedeath` (the mine's `label`, its default `chance` and an optional `save`
    text), `buff` (a `name` and a `stat`, `defense` or `attack`: the buff of every new day and the same gain in player
    fights and in the stats other modules ask for), `turns` (a bonus of 1 to 3 extra forest fights a day: `label`,
    `default`, `setrace`, `newday` and `tag`), `gold` (a factor for the gold the race finds in the forest), `relocate`
    (a list of the places that name the village, `companions` for a camp and `mounts` for stables: they follow the
    village when it is renamed and are open to all when the module is uninstalled), `settings` (more settings) and
    `hooks` (more hooks the module answers itself). A spec cannot have both a `buff` and `turns`, and `register`,
    `villagetext` and `relocate` need a `village`; `resurrection_race_spec_error()` refuses the spec otherwise.
- **Hand the hooks to the helper.** The module's `_getmoduleinfo()`, `_install()`, `_uninstall()` and `_dohook()` are
  one line each: `resurrection_race_moduleinfo()`, `resurrection_race_install()`, `resurrection_race_uninstall()` and
  `resurrection_race_dohook()`. The helper registers exactly the hooks the description needs, answers them (`racenames`,
  `chooserace`, `setrace`, `newday`, `raceminedeath`, `pvpadjust`, `adjuststats`, `creatureencounter` and `changesetting`,
  each only where the description asks for it), moves the players and the places when the village is renamed, and asks
  the Villages module to make the village's row at install. The village's own hooks (`villagetext`, `villages-register`)
  are the Villages module's, which reads the description. A module with
  hooks of its own lists them under `hooks`, answers them in its own `_dohook()` and passes every other hook on, as
  `modules/racedwarf.php` does for its ale and its Bestiarium. The texts stay in the module, so they stay in the
  module's own translation schema, `module-<module>`.
- **Or answer the race hooks yourself.** A race that does not fit the helper (one held back by a minimum of Dragon
  Kills or a cost, one that lives in another race's village) may answer the race hooks in its own `_dohook()`. It still
  registers its race with `<module>_race()`, which can be nothing but the name, and it uses the pieces below. The game fires
  `race-chosen` (with `race`, the race just chosen) after every race is set, the game's own Human too, so a module that
  keeps something for a newly chosen race (a home, a place to start) answers it, whichever module the race came from.
- **Offer the race: `chooserace`.** Print the race's description and its form with
  `resurrection_race_form('Gnome')`, once, and print nothing when the player may not take the race yet (a minimum of
  Dragon Kills, a cost). Never print a link or a form of your own for it: the form carries the action token the game
  checks. The game asks the hook once for each race to see the form and again when the player presses it, so a race
  you hold back cannot be forced by a forged form. The helper's own answer prints the `choose` text and the form.
- **Set the race: `setrace`.** Set `$session['user']['race']` to the name, add your own settings (a bonus, a
  village), and set `$session['user']['location']` to a place that exists (below). The helper's answer prints the
  `chosen` texts, and for a race with a village sets the newest player, the home village and the location.
- **Show the portrait: `raceportrait`.** A race with no portrait shows the unknown one. A module may name its own:
  the hook gets `['race' => 'Gnome', 'portrait' => '']` and sets `portrait` to the path of a file of its own in
  `assets/<module>/` (not `modules/`, because the server rules refuse that folder), ending in .webp or .png, with
  letters, digits, `_` and `-` in the folder and file names. The game uses the file only if it is a regular file the
  game can read, its type matches its extension, it is at most 400 KB and each side is 64 to 2048 pixels (the
  bundled races' portraits are 200 by 240). The panel shows it 64 pixels wide and the phone header 44, with the height
  from the file's own. Anything else (another type, a path outside `assets/`, a missing or too large file, a path
  with `..`) is ignored and the unknown portrait shows, so a bad answer never breaks a page. A female character's own
  portrait or the shade's, where the game has one for the race, is unchanged. A player sees the module's file, with a
  version stamp, in the character panel, the phone header and a PvP foe card. Give your assets folder its own
  license file, and say that a portrait you generated is generated.
- **Name the race for players.** Every page that shows a race (the character panel, the bio, the warrior list, the
  Hall of Fame) prints the stored name through `translate_inline()` in the `race` schema, so a
  translation row with that schema and the name as its text translates it, and with none the name shows as it is.
  Never store a language key or a markup in the name.
- **A place for the race to live.** Without the Villages module the game has one village. If your race has a village of
  its own, say so with `village` (and `register`) and the Villages module registers it, with the texts of your module; a
  race that answers the hooks itself answers the `villages-register` hook with `villages_register()`. The
  Villages module asks that hook only while it is active, so with it off your village is not a place, and a player
  found there is put back in the capital by `village.php`. (Human, which the game provides, has its village, Romar, from the
  Villages module itself, under the setting `villagename` of `villages`; the game asks for its name with the
  `corerace-village` hook, with `race` and `name`, and the Villages module answers it.) Do not answer
  `validlocation`, `validforestloc`, `moderate`, `stablelocs`, `camplocs` or `travel` for the village yourself. With the
  Villages module on, a place it did not register is no place (since maintenance task 141, issue #214), and its own
  answers cover every registered village. After `setrace` the game itself checks the location, and a player left in a
  place no `validlocation` answer names is moved to the capital, so a race that sets its village without checking
  still works, in the one village (`resurrection_race_location()`). The race's own village navigation belongs behind an
  `is_module_active('villages')` test. The registration, and the Villages module's own hooks and helpers, are in
  section 2, "A module that makes more villages".
- **When the module goes.** A module turned off, or uninstalled without resetting its players, does not leave them
  stuck: a player whose race is a race that no active module registers (and is not Human) is shown the race page again at the
  next new day, told "Your race, ..., is no longer in this land.", and chooses a race that exists; if Human is the only
  race left, the page is 1.1.2's "No Races Installed" with one Continue, and they become Human. Nothing in the module's
  uninstall changes the players' race, so the new day can name the race that is gone (maintenance task 174). The helper's
  `resurrection_race_uninstall()` gives the village's players back to the capital; a race that answers the hooks itself may
  do the same in its own `_uninstall()`.

```php
<?php
function mygnome_race(){
	require_once("lib/race_helper.php");
	return array(
		"name"=>"Gnome",
		"info"=>array("name"=>"Race - Gnome", "version"=>"1.0", "author"=>"A. Author"),
		"title"=>"Gnome Race Settings",
		"village"=>array("label"=>"Name for the gnome village", "default"=>"Gemhollow"),
		"minedeath"=>array("label"=>"Chance for Gnomes to die in the mine", "chance"=>20),
		"choose"=>"In the burrows of %s the `^Gnome`0 folk count their gems.`n`n",
		"chosen"=>array("`^You are a Gnome.`0`n"),
		"buff"=>array("name"=>"`^Gnomish Cunning`0", "stat"=>"defense"),
		"register"=>array("texts"=>array("title"=>array("The Burrows of %s", RESURRECTION_RACE_CITY))),
		"hooks"=>array("raceportrait"),
	);
}

function mygnome_getmoduleinfo(){
	require_once("lib/race_helper.php");
	return resurrection_race_moduleinfo("mygnome");
}

function mygnome_install(){
	require_once("lib/race_helper.php");
	return resurrection_race_install("mygnome");
}

function mygnome_uninstall(){
	require_once("lib/race_helper.php");
	return resurrection_race_uninstall("mygnome");
}

function mygnome_dohook($hookname, $args){
	require_once("lib/race_helper.php");
	if ($hookname == "raceportrait") {
		if ($args['race'] === 'Gnome') $args['portrait'] = 'assets/mygnome/portrait.png';
		return $args;
	}
	return resurrection_race_dohook("mygnome", $hookname, $args);
}

function mygnome_run(){
}
```

### What a module no longer gets

- **No install or upgrade on load.** 1.1.2's `injectmodule()` reinstalled a module whenever its file's date changed.
  Now loading a module never installs or upgrades it: that happens only through the Modules page, the upgrade
  command or `setup.php` (section 8).
- **Module settings are checked by their declared types.** Settings and preferences are declared in
  `_getmoduleinfo()` as in 1.1.2, and `SettingDescriptor::declare()` reads them. A saved value must fit its type
  (`string`, `text`, `textarea`, `bool`, `int`, a bounded `int,LOW,HIGH`, `range`, `floatrange`, `amount`, `enum`,
  `enumpretrans`); `title`, `note`, `viewonly`, `invisible`, `hidden`, `bitfield` and `locked` are shown but never
  saved. Any other type is refused, so a module that declares one cannot be configured.
- **A player's own preferences save from Preferences by the same types.** A preference whose name starts `user_`, or
  `check_` while the `checkuserpref` hook allows it, shows on the player's Preferences page under the module's
  `title` rows, as in 1.1.2. When the player saves, every posted one is checked against the type the page showed before
  anything is written, and the whole save is refused if one does not fit. A changed value then tells
  `notifyuserprefchange` and is stored with `set_module_pref()`. This works since maintenance task 25
  (`lib/prefs_module.php`). Before it the page refused every one, so a module that declared them could not have them
  saved. Any other preference is not shown there, so give it a page of the module's own (section 5's forms) if players
  must change it.
- **No session for a visitor without its cookie.** 1.1.2 started a session for every request. Since maintenance task
  2 a request without the session cookie keeps nothing between pages unless something calls
  `resurrection_session_keep()` (section 5).
- **No PHP in a buff, and no `<word>` in its text.** 1.1.2 ran any buff field holding `<word>` as PHP code.
  Now `calculate_buff_fields()` reads such a field only through `\Resurrection\Game\Expression`, which knows the
  expressions the bundled game ships and nothing else. So a buff's text (its name, its messages and every other text
  field) must not hold `<word>`, a word in angle brackets such as an HTML tag. Since maintenance task 22 such a text
  keeps its text as written and no longer stops the player's pages, and one debug log line names the buff; a number
  field holding an expression the game cannot read is refused by `apply_buff()` (`\Resurrection\Game\BuffState`).
- **No inactive event from a developer's trigger.** 1.1.2's "Special event triggers" started any event in the list, an
  inactive module's too, though only its first page ran. Since maintenance task 22e a trigger starts only an active
  module's event: an inactive one is listed "Turned off" with no button, and a form that names it is refused, 403. Turn
  your module on to test its event from the list.
- **The email address is not saved from the session.** Since Phase 6 task 13c `saveuser()` never writes
  `emailaddress`, `emailverified` or `emailvalidation`: a module that sets `$session['user']['emailaddress']` changes
  nothing in the database. A player changes the address in Preferences (with the current password, and while account
  mail is on only through a link mailed to the new address); an administrator on the Accounts page.

### Every hook that fires

Every hook name the game, its pages and the bundled modules call at this commit. A name in braces is filled in when
it fires (`header-{script}` is `header-village` on `village.php` and `header-user` on `staff/user.php`,
`village-{location}` uses the player's location).
A hook not in this list never fires, and a module that registers it is never called.

`about`, `addpetition`, `adjuststats`, `ale`, `alter-companion`, `alter-gemchance`, `apply-specialties`, `armortext`,
`bankdeposit`, `battle`, `battle-defeat`, `battle-victory`, `bio-mount`, `bioend`, `bioinfo`, `biostat`, `biotop`,
`blockcommentarea`, `boughtmount`, `bountyclaimed`, `buffbadguy`, `buffdragon`, `camplocs`, `censor`,
`changesetting`, `charstats`,
`check-create`, `check-login`, `check_su_access`, `checkuserpref`, `choose-specialty`, `chooserace`,
`clan-applymember`, `clan-delete`, `clan-enter`, `clan-setrank`, `clan-withdraw`, `clanhall`, `clanranks`,
`collapse-nav{`, `collapse{`, `collect-events`, `commentary`, `companionsallowed`, `corerace-village`, `create-form`,
`creatureencounter`, `creatureportrait`, `dagnav`, `darkhorsegame`, `delete_character`, `dk-preserve`,
`dkpointlabels`, `donation`, `donation_adjustments`, `donator_point_messages`, `dragonkill`, `dragonkilltext`,
`drinks-check`, `drinks-text`, `everyfooter`, `everyfooter-loggedin`, `everyheader`, `everyheader-loggedin`,
`everyhit`, `everyhit-loggedin`, `faq-entries`,
`faq-posttoc`, `faq-pretoc`, `faq-toc`, `fightnav`, `fightnav-specialties`,
`fightoptions`, `footer-popup`, `footer-{module}`, `footer-{script}`, `forest`, `forest-desc`, `forestevent`,
`forestsearch`, `forestwin`, `game-reset`,
`gardens`, `graveyard`, `graveyard-desc`, `grottonav`, `gypsy`, `header-graveyard`, `header-popup`,
`header-{script}`, `healmultiply`, `holiday`, `hprecalc`, `incrementspecialty`, `index`, `inn`, `inn-desc`,
`innchatter`, `innrooms`, `insertcomment`, `ironman-fallen`, `lodge`, `mailfunctions`, `master-autochallenge`, `mausoleum`,
`mercenarycamptext`, `moderate`, `modify-armor`, `modify-buff`, `modify-weapon`, `modifyuserview`, `mountfeatures`,
`mountportrait`, `mundanenav`, `newday`, `newday-intercept`, `newday-runonce`, `news-intercept`, `notifyuserprefchange`,
`onlinecharlist`, `pdkpointrecalc`, `petitionform`, `petitions-descriptions`, `player-login`,
`player-logout`, `pointsdesc`, `potion`, `pre-newday`, `pre-travel`, `process-create`, `process-createclan`, `pvpadjust`,
`pvpcount`, `pvplistcolumns`, `pvploss`, `pvpmodifytargets`, `pvpstart`, `pvpwarning`, `pvpwin`, `raceminedeath`,
`race-chosen`, `raceportrait`, `ramiusfavors`,
`rock`, `runevent_{module}`, `scene`, `set-specialty`, `setrace`, `shades`, `showformextensions`, `showsettings`,
`soberup`, `soldmount`, `specialtycolor`, `specialtynames`, `stable-mount`, `stablelocs`, `stables-desc`,
`stables-nav`, `stables-offer`, `stabletext`, `superuser`, `template-{fieldname}`, `titleedit`, `training-defeat`,
`training-victory`, `travel`, `validateprefs`, `validforestloc`, `validlocation`, `viewcommentary`, `village`, `village-desc`,
`village-desc-{location}`, `village-{location}`, `villagenav`, `villages-blocked`, `villages-count-travels`, `villages-deleted`,
`villages-register`, `villages-usetravel`, `villagetext`, `villagetext-{location}`,
`weaponstext`, `}collapse`, `}collapse-nav`

## 3. Presentation

Legend of the Green Dragon: Enhanced has one UI (`templates/resurrection.htm`, styled by `assets/ui/resurrection.css`). A module prints
classes the stylesheet styles, never inline style: no `style` attribute, no `<style>` element, no `<font>` or
`bgcolor` (the policy in section 4 blocks inline style).

- Text goes through `output()` and `output_notl()`, which escape HTML and turn 1.1.2's color and format codes into
  classes (`appoencode()`: `` `2 `` prints `.colDkGreen`, `` `^ `` prints `.colLtYellow`). Markup a module builds goes
  through `rawoutput()`, and the module escapes every value in it (`resurrection_attribute_value()` or
  `htmlspecialchars()`).
- Buttons: `class="button"`, or `resurrection_button_class()` (`resurrection_button_class(true)` gives the primary
  button, `.button` and `.rz-button-primary`).
- Table rows as in 1.1.2: `.trhead`, `.trlight`, `.trdark`, `.trhilight`.
- Labels: `resurrection_control_id()` on the control, and `resurrection_label_open()` / `resurrection_label_close()`
  around its label text.
- `resurrection_presentation()` returns the attribute or tag for each of 1.1.2's inline looks:

| Call | Prints |
| --- | --- |
| `resurrection_presentation('grid')` | `.rz-grid`: an admin or module table drawn as a grid; on a phone it scrolls inside its own box |
| `resurrection_presentation('grid-fit')` | `.rz-grid` and `.rz-fit`: a player-facing list that fits a phone's width |
| `resurrection_presentation('inline-form')` | `.rz-inline`: a form inside a line of text or a table cell |
| `resurrection_presentation('link-button')` | `.rz-link-button`: a button drawn as a link |
| `resurrection_presentation('larger')`, `resurrection_presentation('larger-end')` | `.rz-larger` around a heading-like line |
| `resurrection_presentation('violet')`, `resurrection_presentation('grey')`, `resurrection_presentation('white')`, `resurrection_presentation('gold')` | a narrator's colored line (`.colBlueViolet`, `.colLtBlack`, `.colLtWhite`, `.colLtYellow`) |
| `resurrection_presentation('typed')`, `resurrection_presentation('pre-wrap')` | `.rz-typed`: text shown as the player typed it |
| `resurrection_presentation('indent')` | `.rz-indent` |
| `resurrection_presentation('plain-link')` | `.rz-plain-link`: a link without its underline |

A label-and-field table that should stack on a phone (each label above its field) takes `.rz-stack`.
`tests/unit/PresentationTest.php` lists every key.

### A module that ends the player's life

A module that kills its player (it sets `$session['user']['alive']` to false and the hitpoints to 0) gives the player
the one summary of the death that every other death shows (maintenance task 94, `lib/death_summary.php`). It loads the
file with `require_once __DIR__ . '/../lib/death_summary.php'` and prints what
`resurrection_death_note($kind, $by, $cause, $where, $place, $goldLost, $expLost, $gemsLost)` returns with
`rawoutput()`. `$kind` is `event` for a module, `$by` the killer's name (empty when nothing killed the player), `$cause`
and `$where` short texts (`'A cave-in'`, `'in the gold mine'`; the game translates them), and the last three the
gold, experience and gems the death takes, as numbers. Call it where the death is final, after the module has worked
out what is lost; it stores the record and returns the block, and a failure to store it never stops the death.
`modules/goldmine.php` and `modules/glowingstream.php` do so.

The death helper also counts the death in the player's dragon kill chronicle (maintenance task 97,
`lib/dragon_chronicle.php`), so a module needs nothing more for a death. A module that takes gold from a foe the player
beat may call `resurrection_chronicle_gold($gold)` (an integer, after it adds the gold) to count it in the run's gold
gained; gold from an event or a shop is not counted.

A module that brings the dead back by raising their hitpoints meets one exception, Ironman mode (maintenance task 151,
issue #41; Game Settings, New days and the dead). A dead Ironman whose death still holds it is put back to 0 hitpoints
at the start of the next request (`resurrection_ironman_hold()`), so a revival your module gives it does not last. The
hold ends when the new days the host chose have passed (never, when the host chose 0) or when staff raise the
character's hitpoints in Accounts. A module that keeps rows for each player hears the `ironman-fallen` hook when the
player starts a new character ("The hooks staff pages call", below).

### A module that owns things: signing out, sections, mail and deletion

A module that lets a player leave something behind (Dwellings: a player sleeps in a dwelling and owns it) can rely on
this (maintenance task 104, issue #73, `tests/tooling/test_dwellings_core_http.py`):

- **Signing the player out.** Write `loggedin=0`, the `location` and the `restorepage` by SQL, call the `player-logout`
  hook if you want one, then empty `$session` (assign it an empty array) and call `redirect("index.php")`. `redirect()`
  copes with the emptied session and the visitor lands on the home page. At the next sign-in the game sends the player
  to the stored `restorepage` (a page of the game with a printable query, at most 128 characters), through a new day
  first if one began; the new day's Continue goes to it too. `location` holds at most 25 characters (a column of that
  size, in strict SQL mode): keep a setting that feeds it to 25 characters or fewer.
- **Comment sections.** Any name of 1 to 20 letters, digits, `_` or `-` is a section (`dwellings-<id>`, `coffers-<id>`);
  there is no list to add it to. A post is accepted only after the page drew the section's form (`talkform()`), and
  the stored comment is at most 200 characters. Add the names and links to Moderation with the `moderate` hook. When a
  module deletes comments it keeps for the audit, it writes them to `moderatedcomments` in the shape the game's own
  deletions use (the commentary columns plus `name`, `login`, `clanrank` and `clanshort`), and the audit restores them.
- **Mail.** `systemmail($to, [$format, ...], [$format, ...])` reaches a player who is not signed in; it is in the
  mailbox at the next sign-in. It returns false for an account that does not exist.
- **Deleting a character.** `delete_character` runs once on every path, with the account row still there, inside the
  deletion's transaction: what the hook writes is rolled back with it if anything fails or a module vetoes. It may
  call `systemmail()` (to tell an heir) and delete or move the module's own rows. `db_query()` returns an empty array
  for a SELECT with no rows, so ask whether the result has rows; never end the query with an "or stop" on it.

### A module that makes more villages: what the Villages module relies on

A module that turns the one village into several (the bundled Villages module, `villages`: a travel page, a home village
for each player, a town's own text; and the original Cities module before it) can rely on this (maintenance tasks 106 and
118, issues #72 and #173, `tests/tooling/test_villages_core_http.py`):

- **A village other than the default one.** A location is a place when a `validlocation` answer names it (with the
  Villages module on, only its own answer counts: see "Registering a village" below), and `village.php` puts a player
  whose location is none in the capital. Then `villagetext` and `villagetext-<location>` change the texts
  (`text`, `title`, `clock`, the nav headings `gatenav`, `fightnav`, `marketnav`, `tavernnav`, `infonav`, `othernav`,
  the names of the inn, the stables, the mercenary camp and the two shops, `section` for the village's commentary), each
  with its translation schema in `$args['schemas']`. The same hook is the place to hide features with `blocknav()`
  (`forest.php`, `train.php`, `weapons.php`, `armor.php`, `inn.php`, `stables.php`, `rock.php`, `hof.php`,
  `mercenarycamp.php`, `clan.php`), and a blocked nav is not drawn on the village. A block never stops the game's own
  redirect: `redirect()` allows its own target whatever a module has blocked (maintenance task 152, issue #244). The get-ready page (`getready.php`)
  runs the same hooks, so what you block there is not offered by it either, and hiding the forest takes its link from
  the village too. The `village` hook adds the village's links (a Travel link, say) after those.
- **A chance that depends on the player.** A module's event hook normally stores an expression the game evaluates (the
  game's own small vocabulary, never PHP). When a chance has to look at the player or the game, define
  `mymodule_eventchance($stored)`: where it exists, the game calls it first with the text the module stored, and a number
  it returns is the chance (0 to 100). Return `null` for anything it does not answer, and the game reads the stored text as
  usual. The module's file is already loaded when the chance is read, and the game never builds a function name from a
  stored string. The Dark Horse Tavern answers 0 while the player is riding a mount that can enter the tavern, and 100
  otherwise.
- **The `travel` event type.** `module_events("travel", $chance, $baseLink)` draws a travel event by the same rules as
  the forest's: the chance is a percentage, and a module's event gives its own with
  `module_addeventhook('travel', 'return 20;')`. The bundled secured events that also happen on the road (`findgem`,
  `findgold` and `glowingstream`; a module's `secured_event` declaration makes its event one, and
  `resurrection_secured_event()` says whether an event is) ask the player
  to continue with an action token before they run, and only under a base link the game knows. That is the forest's
  (`forest.php?`), the game's travel page (`travel.php?`) and the page of a module that declares the type in its
  `event_links` (above): for the `travel` type, the Villages module's own,
  `runmodule.php?module=villages&city=<urlencoded city>&d=<empty, 0 or 1>&continue=1&`. Any other (another module's
  travel page, say) is refused with "Event unavailable." The check is `resurrection_event_base_link_valid()`; a module
  that runs events on a page of its own adds the page with `event_links` and `mymodule_eventlink()`, with a test, and
  changes nothing in the game's code. A staff member with the Developer flag sees a form for every travel event from
  `module_display_events()` where a page calls it (the Villages module's does not), and a post of one from anybody
  else is refused. An event of your own that is not secured needs no more than 1.1.2 asked.
- **The new day.** The `newday` hook has `$args['resurrection']`, `''` for a new day and `'true'` for Ramius's early
  resurrection, which is not one: reset the day's counters (`traveltoday`) only when it is not `'true'`.
- **A fight on the road.** A module may fight a creature it makes with `lib/battle.php`: store the fight in
  `$session['user']['badguy']` as `['enemies'=>[...], 'options'=>['type'=>'<yours>', ...]]`. End it the forest's way:
  `forestvictory()` and `forestdefeat($enemies, ['travelling to %s', $city])` give the same death and victory as the
  forest's (the death summary, the news, the gold and experience loss; the player lands in the Shades), and a
  successful run is yours to end. The game clears a stored fight of the type `travel` (the Villages module declares it
  in `fight_types`, above, and reads it with `ForestCombatState::read()`; a type of your own is declared the same way, with a test) when the
  player next opens a page of the game that is not `runmodule.php`, so the forest is not locked after the fight. Still
  set `badguy` to `''` when your fight ends, because `runmodule.php` pages of other modules do not clear it. The
  `fightnav()` links of a page that is not the forest's are plain links to your page. The player is limited to the
  links the page drew (forced navigation), but they carry no action token. If your fight spends something, put it
  behind a POST form with an action token as the forest's do (`lib/forest_combat.php`).
- **Not given.** `validatesettings` does not fire, so a rule between two of your settings (a danger chance not below a
  safe chance) must be checked where you read them, or be declared in the `pairs` of its `setting_rules` key (see "What a module declares to the game"), as the Villages
  module's two chances are. The bundled modules were certified with a Cities module active (issue #71,
  `docs/MAINT107-20261216.md`) and with the Villages module (issue #173, `docs/MAINT118-20261219.md`): the Dark Horse
  Tavern's way back accepts the forest, the travel page and the road's own page in the shape the module builds it
  (`resurrection_darkhorse_return_valid()`), and nothing else. A race module
  names the newest player in `villagetext` as `""` when there is none: the village page turns a stored `0` into no name
  too, and a gone account must not stop the page.

#### The Villages module's own hooks and helpers

The bundled Villages module (`modules/villages.php`, `modules/villages/`) gives a module that works with villages these
(maintenance task 118; its author, hooks and helpers are written for this game, not taken from Cities). A module that
uses any of them should ask `is_module_active('villages')` first.

- **Hooks it fires.** `pre-travel` and `travel` run on the Travel page. Add a road with
  `addnav("Go to Somewhere", "runmodule.php?module=villages&op=travel&city=Somewhere")`, with `&d=1` for a dangerous
  road and `&su=1` only for staff. The page is the only judge: it removes a road nav that leads nowhere the player may
  go and shows each road that stays as a form, and a journey is a POST with a one-use token, so a link in a nav or in a
  page of yours cannot move a player. The danger in the address is ignored, because the road's own setting and the
  capital rule decide. `villages-blocked` (arguments `from`, `to`, `blocked`) lets a module close a road: set `blocked`
  to true. `villages-count-travels` (`available`, `used`) lets a module add free journeys (the Villages module adds its
  allowance and a mount's extra). `villages-usetravel` (`traveltext`, `foresttext`, `nonetext`, `type`, `success`,
  `text`) pays for an action that costs a journey or a forest fight, and you call it through `villages_use_travel()`,
  not by hand. `villages-deleted` (`villageid`, `name`, `moved`) tells a module that a village of the module was
  deleted and its players moved to the capital, so it can remove its own rows for that village.
- **Registering a village: the `villages-register` hook.** (Maintenance task 141, issue #214.) A module that makes a
  village of its own tells the Villages module so, and does not make the village a place itself. The Villages module
  asks the hook once in a request, with `[]`, the first time it needs the list of villages. A module answers with
  `villages_register($args, 'mymodule', $spec)` (`require_once 'modules/villages/functions.php';` first), which returns
  the arguments with the module's registration added. `$spec` is an array with these keys:
  - `name` (required): the village's name, text of 1 to 25 characters with no colour code, no control character, no `<`,
    `>` or `%`, no space at either end, and neither the main village's name nor the inn's. It is read each time the
    Villages module asks, so changing the setting that holds it renames the village's row (the module's `changesetting`
    hook asks again when a module's `villagename` setting changes).
  - `section` (optional): the village's commentary section, `village-` and 1 to 40 letters, digits or `_`; not `village`
    and not `village-v<digits>`, which are the main village's and the ones the Villages module makes for staff's
    villages. Left out, the village's section is `village-v<its number>`.
  - `texts` (optional): the village's own texts as the editor stores them, keyed by topic (the topics the Village
    Editor offers: `title`, `text`, `clock`, `gatenav` and the rest of `VILLAGES_TEXT_TOPICS`), each a string or a list
    that is a `sprintf`-style format with its arguments, as `output()` takes it. They are the village's defaults, under the
    schema `module-<yourmodule>`; a text staff set in the editor wins. A topic that is not an editor topic (the newest player,
    a calendar line) stays in your `villagetext` answer.
  - `open` (optional): places the village's default blocks leave open (`['stables.php']` for a village that has its own
    stables), instead of the blocks every new village gets. They are copied into the village's blocks once, when its row is
    made, and the Village Editor tells staff you keep them open.
  - `travel` (optional, 1 by default): the road to the village when its row is made, 0 none (staff only), 1 the usual road,
    2 a dangerous road. `chat` (optional, 1 by default): 1 when the village's square takes new words, 0 when not.
  - `schema` (optional): the translation namespace of the village's texts, `module-` and the name of a module, when the
    texts are translated under another module's name. It defaults to `module-<yourmodule>`. The human village's texts, which
    the Villages module registers on behalf of the game's own race, keep the namespace `module-racehuman` they had as a
    module's (maintenance task 174).
  A spec that does not pass is dropped, with a line in the debug output and nothing else, and it never stops the page.
  When two modules register the same name (in any capitals) or the same section, the first by module name keeps it and
  the later module's village is left out.

  The Villages module keeps a row for a registered village in `villages_list`, keyed by the module. The row is made when
  the module is installed (or when the Villages module is, if it comes later) and the module's install ends with
  `require_once 'modules/villages/install.php'; villages_ensure_races();` once the Villages module is installed. That
  call asks every installed module that holds a `villages-register` hook, on or off, as the bundled races do, and it
  runs again whenever the module is on and answers. So a village keeps its settings and its roads while its module is
  off, and it is simply not a place and not in the editor then. `travel`, `chat` and the blocks come from the spec only
  when the row is made, and after that staff's choices in the Village Editor are the village's. A village staff made
  with the same name before the module registered it becomes the module's and keeps what staff set. A registered
  village cannot be switched off or deleted in the editor, so switch its module off instead. Register only a village
  of your own: the Villages module's `validlocation`, `validforestloc`, `stablelocs` and `camplocs` answers (it answers
  last, so they are final) name every registered village that is a place and drop any other village a module added,
  apart from the capital and the rows staff made and switched on.
- **Helpers.** `villages_id()` is the number of the village the module stores under a name (the capital's too, and each
  race module's village since maintenance task 122; 0 for a place the module does not store, such as a third-party
  module's), `villages_name()` is the name of a number, `villages_home()` is the home village of a player (the capital
  where none is stored or the stored one is no place any more), and `villages_pref()` reads another module's setting
  for a village of the module (an object preference of the type `village`, keyed by the village's number). A race
  module that sets a player's home sets the `homecity` preference of `villages` to the village's name, as the bundled
  races do, but only when the player picks the race (`setrace`) or has no home stored. Since maintenance task 147 (issue
  #210) a player may choose another home in the village, so never set a stored home back on a new day or a page view. A village a module registers can be chosen as a home only
  by a player of the race that module describes with `<module>_race()`, so a village of a module that is not a race
  module is nobody's to choose, and a village staff added only once they tick "Players may settle here" for it (the
  `settle` column of `villages_list`).
  A race village stays for its own race: the Villages module's `villages_race_home_is_open()` says the race's village may
  be set when no home is stored or the stored one is another race's village, so a character who becomes another race after
  a dragon kill moves to the new race's village, and a home in the main village or a host village is kept
  (`villages_race_chosen()` does it when the game fires `race-chosen`, and `villages_race_checkcity()` keeps a race's players
  at home). It was the race helper's work until maintenance task 174; the helper no longer touches the Villages module, so
  a race module that sets its own home uses these.
- **What a module may count on.** The module keeps each village in the `villages_list` table (the capital is the one
  row with `capital` 1, named after the game's village setting and renamed with it), its texts in `villages_text`,
  what it hides in `villages_block` and its roads in `villages_route`. Its road monsters are in `villages_monsters`: a row
  with a `slug` came with the module and is only marked deleted (`deleted` 1) when staff delete it, so the install, which
  stores a monster only when its slug is missing, never brings it back; a row with no slug was added in the Village
  Editor. The module's tables are kept when it is uninstalled.
  A village of the module is a place only while its row is active and the module is on. The four race villages (Human,
  Dwarf, Elf and Troll) are rows too, keyed by their race module in the `module` column of `villages_list` (NULL for every
  other village); Human, which the game provides, is keyed by the Villages module, `villages`. The race module's
  `villagename` setting is the village's name (the editor shows it and never changes it; Human's is the Villages module's
  own `villagename`), the Villages module registers the village for the race (`villages-register`, above; it reads the
  race's `<module>_race()` description) and makes the place and draws its road, and the village is in the Village Editor
  only while its race module is on. A module that keeps one of
  its own places open in its village must not `unblocknav()` it. Name it in the registration's `open` instead, so the
  village's default blocks leave it out, and staff may block it. The travel fight is stored as the type `travel` and the
  module clears it itself, and the journey itself is stored in the `trip` preference and ends at the Continue form.


### A picture staff can upload

(Maintenance task 153, issue #223.) The game's editors for creatures, masters and mounts, and the Villages module's Village
Editor (its road monsters and its villages' banners), let staff upload a picture for what they edit. A module with an editor
of its own can offer the same, and does not write the upload itself: `lib/image_upload.php` is the one code path, so every
picture is checked and stored the same way.

- **What the game does with a file.** `\Resurrection\Ui\UploadedImage` checks that the file is a PNG or a WebP by its contents,
  reads its size from its header before decoding it, decodes it with GD and writes a fresh WebP, so no byte of the upload
  reaches the disk. A portrait (`UploadedImage::PORTRAIT`) is cut from the middle to 600 by 657, a banner
  (`UploadedImage::BANNER`) to 1200 by 400, and the stored file is at most 400 KB. The name is `assets/uploads/<kind>/<id>.webp`,
  made from your own kind and the thing's number, never from the file's name. `UploadedImage::available()` says whether
  this server's PHP has GD with PNG and WebP, and `UploadedImage::writable()` whether the folder can be written; the panel
  leaves the form out and says why when either is no.
- **The editor's side.** Build a slot with `resurrection_image_slot()`, show `resurrection_image_panel()` on the thing's edit
  page, send the two forms' addresses to a page of yours that calls `resurrection_image_run()` (with `'upload'` or
  `'remove'`) after the editor's own `check_su_access()`, and say what it returns with `resurrection_image_say()`. The
  panel adds the one-use tokens, the box the staff member ticks for the right to use the image, and the question that
  replacing or removing asks first (`resurrection_staff_question()`). Call `resurrection_image_forget()` when the thing
  itself is deleted, so its file goes with it. The permission is your editor's own: the helper adds none.
- **Showing it.** Name your kind after your module and a dash, such as `mymodule-lantern`, declare it in `upload_kinds` (see
  "What a module declares to the game"; an undeclared kind is refused by `UploadedImage::validKind()`), and ask for the file with
  `UploadedImage::find('mymodule-lantern', $id)`, which gives the path and its versioned address or null. The game accepts
  the file as your module's picture only under that name: a `creatureportrait` answer's `src` and a scene's `file` may be
  `assets/uploads/mymodule-lantern/<id>.webp`, and nothing under `assets/uploads/` that does not start with your module's
  name is yours. A picture staff uploaded is not under the game's art license (`assets/LICENSE`) and the page shows no credit
  for it; the host keeps `assets/uploads/` when the game is upgraded.

```php
<?php
function mymodule_lantern_picture_slot(array $lantern){
	require_once("lib/image_upload.php");
	$link = "runmodule.php?module=mymodule&op=editor&admin=true&id=" . (int)$lantern['id'] . "&sub=";
	return resurrection_image_slot("mymodule-lantern", (int)$lantern['id'], \Resurrection\Ui\UploadedImage::PORTRAIT,
		['upload' => $link . "picture", 'remove' => $link . "picture-remove", 'back' => $link . "edit"],
		"Lantern Editor", "the lantern editor", (string)$lantern['name'], (string)$lantern['name']);
}

function mymodule_lantern_picture(array $lantern, string $sub){
	check_su_access(SU_EDIT_USERS);
	$slot = mymodule_lantern_picture_slot($lantern);
	resurrection_image_say(resurrection_image_run($slot, $sub === "picture" ? "upload" : "remove"));
	rawoutput(resurrection_image_panel($slot));
}
```

### A staff page of your own: the staff shell

Since maintenance task 13 every page only staff can open renders in the staff shell (`lib/staff_shell.php`; the design
is in `docs/UI-DESIGN-SPEC.md`, "Staff screens"): the game's header with a Staff mark and the Mail control, a side
navigation in place of the nav column (Staff home; Players, World, Game and Records; Back to the game), the page's own
links under "This page" above its content, no character panel, and the game's own footer. 1.1.2's Grotto is gone: its
links are that navigation, on every staff page. A module's admin page gets the shell as the game's own staff pages do:

- **Call `superusernav()`** (`require_once "lib/superusernav.php";`) after `page_header()` and before the page's own
  `addnav()` links. For a signed-in account with a staff flag that gives the Grotto (any flag but debug output,
  infinite days, view source and never expire), that call puts the page in the shell, and the page's own links go under
  "This page" with their keys and headings. For anyone else, such as a player your module lets open its editor, the
  page keeps the player frame and the link `superusernav()` always gave such an account, Return to the Mundane.
- **List the page in the navigation** by adding its link in the `superuser` hook under the "Module Configurations"
  heading, as in 1.1.2. The shell runs the hook once a page and shows each link it adds under World, "Module editors",
  with the key the Grotto gave it, marked as the current entry on any page of the module it names. Every key of the
  menu is held on every staff page (maintenance task 100), so a link of your own page that asks for one of them
  (`R?Return...`) takes another letter of its label, or none: do not rely on a letter the menu uses. Name the link as
  the page's title (the text you give `page_header()`), so the entry and the page match, as Dag's Bounty Lists and the
  Drink Editor do. Put `admin=true` in its address when the page must open while the module is inactive (`runmodule.php`
  then runs it). What the hook prints shows only on Staff home.
- **Check the account's flag on the page itself**, with `check_su_access()` or your own check, as before. The shell
  only chooses which entries to show; it guards no page.
- **Print no frame of your own and no Return link.** Staff home (`staff/superuser.php`) and Back to the game
  (`village.php`) are in the shell on every staff page, at the addresses `superusernav()` gave. The `grottonav` and
  `mundanenav` hooks still run: a module that handles the `mundanenav` hook replaces Back to the game, as it replaced
  Return to the Mundane; one that handles the `grottonav` hook adds its own link, which goes under "This page", and
  Staff home stays.
- Popups (`popup_header()`) never use the shell. Since maintenance task 99 no page of the game is a popup window (mail,
  the MoTD, petitions and the translator tool are pages of the game with a way back, `lib/inline_pages.php`); the
  popup frame stays only for a module page that still calls `popup_header()` and `popup_footer()`.
- A page that should end as those pages do (a page the player opens from anywhere and comes back from) defines
  `OVERRIDE_FORCED_NAV`, `RESURRECTION_NO_KEPT_PAGE` and `RESURRECTION_KEEP_GAME_NAVS`, requires `lib/inline_pages.php`
  and calls `resurrection_way_back_navs();` just before `page_footer();`. It adds Return to the game and, where the page
  the player left allowed it, Return to the Village, the Forest or the Shades; for a visitor, the login page.
- Since maintenance task 87 `page_footer()` adds a "Superuser" section (Moderation, Staff home, New Day, each by the
  account's flags) to the navigation of every ordinary game page, your module's pages included
  (`lib/staff_gamenav.php`). It stays off staff pages (any page that called `superusernav()` or `check_su_access()`),
  popups, operator pages, a fight (the battle screen, or a fight stored for the player) and an event in progress
  (`specialinc` set), and a refusal page and the new day's pages. If your page is a choice the player must make and
  none of these covers it, call `resurrection_staff_gamenav_opt_out('forced')` before `page_footer()` and the section
  is not added. A link of yours that is already in a "Superuser" section of the page is not added twice.

```php
<?php
function mymodule_dohook($hookname, $args){
	if ($hookname == "superuser") {
		addnav("Module Configurations");
		addnav("Lantern Editor", "runmodule.php?module=mymodule&op=editor&admin=true");
	}
	return $args;
}

function mymodule_run(){
	check_su_access(SU_EDIT_CONFIG);
	page_header("Lantern Editor");
	require_once("lib/superusernav.php");
	superusernav();
	addnav("Lanterns");
	addnav("Add a lantern", "runmodule.php?module=mymodule&op=editor&sub=add&admin=true");
	output("`2The lanterns of the village.`n");
	page_footer();
}
```

### A staff list: the admin table

Since maintenance task 15 every staff list is built with `lib/admin_table.php` (the design is in
`docs/UI-DESIGN-SPEC.md`, "Admin tables"), and a module's admin page uses the same helpers, so its list reads as the
game's do: a caption, header cells, one Actions column of named buttons and links, and a card a row on a phone. Each
helper returns markup for `rawoutput()`; a value from the database goes through `output_notl()` (colour codes) or
`resurrection_admin_text()` (escaped once), as before.

- `resurrection_admin_summary()`: the line over the list, its count in words.
- `resurrection_admin_filter()`: a filter on the page, a row of chips, each a link to an address the page always
  answers, the chosen one marked. It takes the place of a row of `addnav()` links that chose rows. Every chip is offered
  to the navigation check.
- `resurrection_admin_table_open()`: the table, its caption (what the list holds and in what order) and its header row;
  a column given as `[label, address]` is a sort link.
- `resurrection_admin_row()` and `resurrection_admin_cell()`: a row in the game's zebra, and a cell named for its column,
  which is the label a phone shows above the value. `resurrection_admin_group()` heads a group of rows.
- `resurrection_admin_actions()` and `resurrection_admin_actions_close()` around the row's actions:
  `resurrection_admin_link()` for a link, `resurrection_admin_post()` for a POST button with the fields its page checks
  (since maintenance task 20 it never asks in the browser: a one-way action asks in its handler, "Asking first" below),
  and `resurrection_admin_note()` where an action is missing, saying why ("Deactivate first to delete").
- `resurrection_admin_empty()` for an empty list, `resurrection_admin_table_close()`, and `resurrection_admin_pager()`
  for a long list.

```php
<?php
function mymodule_lanterns(array $rows){
	require_once("lib/admin_table.php");
	rawoutput(resurrection_admin_summary(count($rows) . " lanterns."));
	rawoutput(resurrection_admin_table_open("Every lantern, by name", ["Name", "Actions"]));
	if ($rows === []) rawoutput(resurrection_admin_empty("No lantern yet.", 2));
	foreach ($rows as $i => $row) {
		$url = "runmodule.php?module=mymodule&op=editor&sub=del&id=" . (int)$row['id'] . "&admin=true";
		rawoutput(resurrection_admin_row($i) . resurrection_admin_cell("Name"));
		output_notl("%s", $row['name']);
		rawoutput("</td>" . resurrection_admin_actions("Actions")
			. resurrection_admin_post("Delete", $url, resurrection_action_fields("mymodule-del-" . (int)$row['id'], (string)$row['name']))
			. resurrection_admin_actions_close() . "</tr>");
	}
	rawoutput(resurrection_admin_table_close());
}
```

### Asking first

An action that cannot be undone asks first, on a page from the server, and nowhere else; an action that can be set back
asks nothing. The rule is in `docs/UI-DESIGN-SPEC.md`, "Asking first": maintenance task 20 made it every staff page's,
and maintenance task 21 the whole game's, a player's own actions too (deleting one's character in Preferences, a clan
leader removing a member).

Its handler checks the request (its CSRF token, and its one-use intent with `resurrection_consume_action()`) and then,
before it changes anything, calls `resurrection_staff_question()`. The first press shows the question and ends the
page, having changed nothing: the question names the thing and what is lost, its button posts the same address again
with `confirmed=1`, a fresh token and a fresh one-use intent bound to what the question showed, and Cancel is a link
back. Only that answer returns from the call, and the handler goes on to do the work. It asks with JavaScript off, and a
stale or replayed answer is refused (409), as the Modules page, Rebuild Sites, the title reset, the dangerous Game
Settings and every Delete on the game's own staff lists do.

```php
<?php
function mymodule_delete(int $id){
	require_once("lib/admin_table.php");
	$rows = db_query("SELECT name FROM " . db_prefix("mymodule_lanterns") . " WHERE id=?", true, [$id]);
	if (count($rows) !== 1) return;
	$name = (string)$rows[0]['name'];
	resurrection_consume_action("mymodule-del-" . $id, $name);
	resurrection_staff_question("runmodule.php?module=mymodule&op=editor&sub=del&id=$id&admin=true", "Lantern Editor",
		"Delete this lantern?", $name, ["It is deleted for good."], "Delete the lantern",
		"runmodule.php?module=mymodule&op=editor&admin=true", ["mymodule-del-" . $id, $name]);
	db_query("DELETE FROM " . db_prefix("mymodule_lanterns") . " WHERE id=?", true, [$id]);
}
```

The question's helper is named for the staff pages it was made for, and a player's page uses it the same way. There is
no question in the browser any more: 1.0.0's browser dialog (the data-rz-confirm attribute and its PHP helper) was
removed in maintenance task 21, because with JavaScript off there was no dialog and the action ran without asking. A
module that used it calls `resurrection_staff_question()` instead.

### The hooks staff pages call

Besides `header-{script}` and `footer-{script}` on every page, the staff pages call these. Each is in the list of every
hook that fires (above):

- The `superuser` hook: on every staff page, as the shell builds the navigation's Module editors; what a module prints
  in it shows only on Staff home.
- The `grottonav` hook and the `mundanenav` hook: from `superusernav()` (above).
- The `check_su_access` hook: from `check_su_access()`, after the flag check passed, with `enabled` and `level`; set
  `enabled` to false to refuse the page (403).
- The `changesetting` hook: when Settings, or a module's settings page, saves a setting that changed, with `module`,
  `setting`, `old` and `new`; the save logs the change in the game log first.
- The `modifyuserview` hook: Accounts' edit form, with the form's fields and the account, before it is drawn.
- The `validateprefs` hook: when staff save a module's preferences for a player in Accounts; set `validation_error` to
  refuse the save with that text.
- The `delete_character` hook: when an account is deleted, by staff in Accounts, by the player or by expiry, inside
  the deletion's transaction, with `acctid`, `deltype`, `login` and `name` (as stored, with colour codes); set `dodel`
  to false to stop it, and nothing is deleted. "A module that owns things" (above) says what a hook can rely on.
- The `game-reset` hook: when a top administrator starts a new season or a new game (Staff home, Game, Reset game),
  inside the reset's one transaction, before the core clears anything. The arguments are `kind` (`season` or
  `newgame`), `keepclans`, `staff` (the IDs of the staff accounts, who stay) and `keepprefs`, a list you may append to:
  `module:setting` names of your per-player preferences that must stay (a player's own choice, a staff permission).
  The core already empties every module's per-player preferences, the module objects of clans when the clans go, and
  the tables that modules declare in `reset_tables`; use the hook to clear your own tables with plain SQL (no DDL, which would end the transaction, and
  no call that commits), and throw to refuse the reset, which rolls back everything. For a new game the accounts of
  players are deleted without `delete_character`, so a module that kept rows per account clears them here.
- The `ironman-fallen` hook: when a player lays an Ironman character to rest and starts a new one (Preferences, or the Shades
  and the graveyard once the character has fallen for good), inside the one transaction that records the run and resets the
  account, while the old character's row is still there to read. The arguments are `acctid`, `login`, `name` (as stored,
  with colour codes), `level`, `dragonkills`, `days` (the days the character lived), `how` (`fell` when its death was
  for good, `left` when the player chose to leave) and `keepprefs`, a list you may append to: `module:setting` names of
  your per-player preferences that must stay. The core already clears every module's per-player preferences for the
  account, except those the game reset keeps and these. Clear your own tables for the account with plain SQL (no DDL, which
  would end the transaction, and no call that commits), and throw to refuse, which rolls back everything. The account
  itself stays, so `delete_character` does not run.
- The `specialtynames` hook and the `clanranks` hook: Accounts' edit form, for the names it shows.
- The `moderate` hook: Moderation's list of places, to add a module's own comment sections.
- The `petitions-descriptions` hook: under the Petitions list's lines on what each status is for.
- The `mountfeatures` hook: the mount editor's form, to add a module's own fields.
- The `stablelocs` hook and the `camplocs` hook: the mount and companion editors' places (section 2).
- The `donation` hook and the `donation_adjustments` hook: when staff add contributor points.

### Staff page addresses, includes and the base address

Since maintenance task 164 (issue #102, release 2.0.0) the game's top folder holds only the pages a player opens. The 23
pages only staff can open (Staff home, Accounts, Moderation, Modules, Settings and the rest, listed in
`PageAddress::STAFF_PAGES`) answer only in `staff/`, and the two files that pages include are in `lib/` now:
`lib/common.php`, which every page loads, and `lib/battle.php`, which every fight does. The old addresses and includes
are gone, and nothing redirects from them: a request for a staff page in the top folder is a 404 from the web server,
and an include of the old path finds no file. For a module that means a few things.

- **Link a staff page by its new address.** Use `staff/user.php?op=edit`, `staff/superuser.php` and so on in `addnav()`,
  in a form's action, in `redirect()`, in a `Location` header and in any link you print yourself. A module's own pages
  stay where they were, at `runmodule.php?module=mymodule&...`.
- **Include the libraries from `lib/`.** A module file is loaded by a page that already has `lib/common.php`, so it
  seldom needs either. One that runs a fight includes the battle code as the Villages module does, with
  `require __DIR__ . '/../../lib/battle.php';`.
- **A page's key stays the bare file name.** What names a page, rather than leads to it, is unchanged for a staff page.
  On a request for `staff/user.php?op=edit`, `$SCRIPT_NAME` holds the bare file name and `$REQUEST_URI` holds
  `user.php?op=edit`; the page's header and footer hook names are `header-user` and `footer-user`; the `script` argument
  of the `everyheader` hook is the page's bare name; its translation namespace is unchanged; and so are the keys of
  `$session['allowednavs']`. A module that tests the script or handles one of those hooks needs no change. Only a link,
  a form action or a redirect is an address. `\Resurrection\Http\PageAddress::address()` turns either spelling into the
  address and `\Resurrection\Http\PageAddress::key()` turns either into the key. `addnav()` and `redirect()` allow a
  link by its key, so a link made with `addnav("Edit", "staff/user.php?op=edit")` is allowed on the request for
  `user.php?op=edit`.
- **Every page the game draws has a `<base href>` for the game's folder** right after `<head>`, staff pages and popups
  included. A relative address in a page therefore resolves from the game's folder, whichever page it is on, which is
  why `staff/user.php?op=edit` is the right link from anywhere. Write the page's name in every link, as `addnav()`
  links always did: a link that is only a query string (`?op=list`) now leads to the game's folder and not to the page
  it was written on, and a script that builds an address from a relative path resolves it from the game's folder too.
  A link that is only a fragment (`href="#top"`) is given the page's own address as the page is sent, so it still
  jumps within the page; print it as you always did.

```php
<?php
function mymodule_run(){
	check_su_access(SU_EDIT_USERS);
	page_header("Lantern Owners");
	require_once("lib/superusernav.php");
	superusernav();
	addnav("Lanterns");
	addnav("Edit the owner's account", "staff/user.php?op=edit&userid=" . (int)httpget('owner'));
	page_footer();
}
```

## 4. The Content Security Policy

Every page is sent with this policy (`SecurityHeaders::POLICY`):

```
default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
```

A browser runs only the game's own script files, loads only its own stylesheets, images and fonts, and sends forms
only to the game. So a module must not print:

- an inline script (`<script>` without `src`), an event handler attribute (`onclick`, `onchange`, `onsubmit` and the
  others) or a `javascript:` URL;
- inline style (section 3);
- anything from another site: images, fonts, scripts, frames or a form that posts elsewhere.

`tests/unit/InlineContentTest.php::testNoShippedSourcePrintsWhatThePolicyRefuses` scans every shipped PHP file,
modules included, for each of these.

**Behaviors.** 1.1.2's inline scripts became data attributes that `assets/ui/behaviors.js` reads on every page
(`resurrection_behaviors_script()` loads it). Use the helper where there is one:

| What | Attribute | Helper |
| --- | --- | --- |
| Give a field the focus when the page loads | `data-rz-focus` | `resurrection_focus_marker()` |
| Send a form when its select changes | `data-rz-autosubmit` | |
| Copy a field's value to another field | `data-rz-copy-to` | |
| Show a hidden part when a link is clicked | `data-rz-reveal`, `data-rz-reveal-area` | |

`assets/ui/behaviors.js` documents the others at its top. Every behavior is an enhancement: the page must still work
without it.

**No popup windows.** 1.1.2 opened some links in a small window (`data-rz-popup`, `resurrection_popup_attributes()`, the
pop-up arguments of `addnav()`, `popup()`). Since maintenance task 99 nothing opens a window: the attribute and its
script are gone, `resurrection_popup_attributes()` returns an empty string, and `popup()` and the pop-up arguments of
`addnav()` open the page in the same window, so a module that still uses them keeps working. Link the page with a plain
link or `addnav()`, and end a page the player opens from anywhere with `resurrection_way_back_navs()` (see the staff
shell notes above), so the player can get back to where they were.

**A behavior of your own** goes in a static script file, loaded with `<script src="..." defer></script>` and driven by
data attributes on your markup. Put the file under `assets/` in its own folder (`assets/<module>/`), not under
`modules/`: the sample server rules refuse every request for `modules/`, so a browser would never get it. Give the
folder its own license file: `assets/LICENSE` covers only the game's art and icon (`assets/scenes/`,
`assets/portraits/`, `assets/icons/`, `assets/brand/` and the two icon files in the game's top folder,
`favicon.ico` and `apple-touch-icon.png`).

**`csp_mode` is the host's call.** The `csp_mode` setting (Settings, "Content Security Policy") is `enforce` by
default. `report-only` sends the same policy as `Content-Security-Policy-Report-Only`: the browser blocks nothing and
writes each violation to its own console (the policy names no report address, so nothing is sent anywhere). `off`
sends no policy. A host may use report-only for a while to see what a module breaks. A module must work under
`enforce`, must not ask hosts to change the setting, and must not send its own policy header.

## 5. State changes: POST, CSRF and action tokens

A request that changes anything (gold, a preference, a table row, a setting) must be a POST with a valid form token:
the session's CSRF token while a player is signed in, and for a visitor who is not signed in a token signed for that
form and bound to the visit's form cookie, `rzform` (maintenance task 2). `resurrection_csrf_field()` and
`resurrection_require_post()` choose the right one, so the same form works for both. A GET page shows a form and
changes nothing. A game action also carries a one-use action token, so a repeated or replayed form is refused.

| Helper | What it does |
| --- | --- |
| `resurrection_csrf_field()` | the hidden CSRF field for a form: the session's token for a signed-in player, else a visitor's token for the form it names, as in `resurrection_csrf_field('mymodule-form')` (with no name, `AnonymousForm::DEFAULT_PURPOSE`). A name is 1 to 64 lower-case letters, digits and hyphens, starting with a letter |
| `resurrection_require_post()` | stops the request with 403 unless it is a POST with a valid token: the session's while a player is signed in, and a visitor's token never passes for a signed-in player; else a visitor's token for the form named, the name the form gave, as in `resurrection_require_post('mymodule-form')`, whose cookie matches. Refused: on a game page, the game's frame with "That action has expired. Nothing was changed." and a link back to the player's own page, saving nothing; elsewhere the plain text "Invalid form submission." (`resurrection_refuse_action()`) |
| `resurrection_action_fields()` | the CSRF field and a one-use action token for a scope and a context |
| `resurrection_content_form()` | the opening `<form method='POST'>` tag with both, the action allowed as a navigation target (`addnav('', $url)`) |
| `resurrection_consume_action()` | checks both and uses the token up; 409 if it is gone or does not match: on a game page, the same framed message with a way back to the village (or the Shades), kept as the player's last page; elsewhere the plain text "Expired or repeated action." |
| `resurrection_refuse_page()` | refuses your page's request with a status and message: on a game page, the game's frame with your title, your message and one way out (your `[label, address]`, or the village, the Shades for the dead), kept as the player's page and made the return page, writing only the navigation; elsewhere your plain text. Use it in place of a bare status and text on a page a player can come back to. Its last argument, optional, is what the player typed into the refused form, a list of `[label, text]`, shown under the message read-only so it is not lost (maintenance task 4) |
| `resurrection_refuse_inline()` | the same for a page that keeps the page the player left (`OVERRIDE_FORCED_NAV`, `RESURRECTION_NO_KEPT_PAGE` and `RESURRECTION_KEEP_GAME_NAVS`), as `mail.php` and `motd.php` do (maintenance tasks 4 and 99): the game's frame with your title, your message, what the player typed, one way out, your `[label, address]`, and the way back (`resurrection_way_back_navs()`); nothing else is written. Without a signed-in player, your plain text. `resurrection_refuse_popup()` is the same function under its old name |
| `resurrection_checkday_on_rollover()` | on the GET of a page whose form a new day would refuse: begins the due new day first (`checkday()`, whose Continue comes back to your page), else leaves `checkday()`'s mark, so a replay of the page after the rollover (`badnav.php`, as a sign-in does) begins it first. `resurrection_day_rolled_over()` says whether the game day has rolled over since the player's new day (unfinished race or specialty choices are not a rollover); refuse a POST that arrives after it with `resurrection_refuse_page()`, before your action token is used |
| `resurrection_player_mutation()` | runs your change in one transaction with the player's account locked and checked again; a `DomainException` rolls it back |

**Spending.** Anything a player pays (gold, gems, favor, bank gold, a mount, donation or dragon points, turns, fights,
charm) is a game action: show a form with `resurrection_action_fields()`, and spend only after
`resurrection_consume_action()`, inside `resurrection_player_mutation()`, so a double click or a reload never pays
twice. In this repository `tests/tooling/test_spend_guards.py` lists every such write, bundled modules included, with
the token that guards it (maintenance task 52), and fails on a new one until it is guarded and listed.

**A visitor who is not signed in.** Since maintenance task 2 a request without the session cookie (every request from
a crawler or a monitor, and a visitor's first page) runs on a session kept in memory: `$session` and `$_SESSION` work
as usual while the page runs, but nothing in them reaches the next request, and the game sends no session cookie and
leaves no session file. Do not count on them to carry a visitor's state from one page to the next. If a later request
truly needs it (a message to show after a redirect, as a failed sign-in's), call `resurrection_session_keep()` first:
it starts the real session with what the request has put in `$session`, sends the cookie, and returns whether a session
is open (false only where the game keeps none, as in `webcron.php` and `cron.php`). A session file for every
crawler is what this change removed, so keep one only when the visitor needs it. A signed-in player's session is real,
as before. A form a module prints on a page a visitor sees (the `index`, `create-form` and `petitionform` hooks) gets
the visitor's token from `resurrection_csrf_field()`; fields added inside the sign-up form share that form's token. An
action token (`resurrection_action_fields()`) is kept in the session, so a form that carries one on such a page needs
`resurrection_session_keep()` on the page that prints it, or the POST is refused with 409. No bundled module prints a
form on such a page.

**The game's limits on comments and mail** (maintenance task 4). A comment a player posts through the comment form
(`addcommentary()`) is refused, with nothing stored, once the player has posted the number the `comment_post_limit`
setting allows within the seconds the `comment_post_window` setting gives; a comment your module stores for the
player with `injectcommentary()` is not checked, but it is counted among them. A message a player sends from the mail
form is refused over the `mail_send_limit` setting within the `mail_send_window` setting's seconds; mail your module
sends with `systemmail()` is never refused by that limit, but unless it is the game's own mail (sender 0) it is counted
for the player whose request sent it. Either way, what your module posts or sends for a player uses up that player's
allowance.

**Email** (maintenance task 6). A module that sends an email sends it through `resurrection_send_email()`
(`lib/systemmail.php`), the game's one send function, which `systemmail()` uses for a player's new-mail notice. It
checks both addresses and the subject, sets the fixed headers and sends through the transport the host chose in the
configuration file: PHP's `mail()` or SMTP. Since maintenance task 19, `From` names the sender beside the address: the
host's "Sender name for game mail" (`mailfromname`), unless a fifth argument names another (`''` sends the address
alone); a CR, LF or NUL in it sends nothing. Never call `mail()` yourself or open a connection of your own: such mail
would skip the host's transport and the address checks, and `tests/unit/MailMessageTest.php::testNoPlayerValueInHeaders`
and `tests/unit/MailSmtpTest.php::testTheSmtpClientAndTheUpdateCheckAreTheGamesOnlyNetworkConnections` fail on it. The
function returns true only when the transport accepted the message; mail is best effort, so treat false as "not sent"
and go on, and the PHP error log says why. Build a link in a mail only from `resurrection_server_url()`, never from the
request, and never put a secret in a mail.

**How a module refuses.** Never answer a player with a bare status and text (a status code set, then an exit with a
line of text): the page has no frame and no link, so the player is stuck (Jim's rc.2 to rc.4 server tests found three
such dead ends). Refuse with `resurrection_refuse_page()`, or, for an expired or repeated form, let
`resurrection_require_post()` and `resurrection_consume_action()` answer. Give exactly one way out, chosen in this order (Phase 6 task 27):

1. While a fight your module stored is waiting on its own route, that fight.
2. Else the page the request came from, when a GET of it only shows it (a form page, never an address that acts).
3. Else pass `null`: the village, or the Shades for the dead.

The message says what did not happen and that nothing was changed ("You did not buy a lantern. Nothing was
changed."). It never tells the player to reload, to ask for a fresh form, to repair stored state or to ask an
administrator; that guidance is the host's (host guide, section 12). In this repository,
`tests/tooling/test_no_bare_refusals.py` finds every bare status and text in every PHP file, bundled modules included,
and fails on one outside its listed exceptions.

Every bundled module refuses this way (Phase 6 task 28), and none is listed as an exception; a module file listed there
would need a reason of its own. Their ways out show the order at work:

- The Dark Horse games (`game_dice`, `game_stones`, `game_fivesix`): the game's own page while the tavern is open, since
  its GET only shows the game's form (`resurrection_darkhorse_game_refuse()`); a stored wager the game cannot read goes
  to the tavern's Main Room instead, as do the tavern's own refusals (`resurrection_darkhorse_refuse()`), or the
  forest once the player has left it. A refusal about the wager itself (`resurrection_darkhorse_refuse_wager()`)
  also offers what puts it right, before the Main Room: the old man for an active wager, and for a record that
  cannot be read the tavern's `op=record`, which clears it (task 110, issue #95). The tavern's exit clears such a
  record itself and refuses only an active one. `resurrection_refuse_page()` takes a list of ways for that.
- Cedrik's potions: their own page. A drink: the bartender, or the bar a race module's `drinks-text`
  hook names. Each goes through `resurrection_inn_refuse()`, whose title is the inn's name.
- Dag's bounty office: Dag's table. Crazy Audrey: the village. The outhouse: the forest.
- For the dead, each of those passes `null`: the Shades.
- The staff editors a module adds (Dag's bounty lists, the drink editor): their own list, dead or alive, as the game's
  own staff pages are.

The **scope** names the action (your module's name, or `mymodule-buy`). The **context** binds the token to the state
it was shown for: the account and what the form does, such as the player's id and the step. Never put `authversion` or
anything else that changes on every sign-in in a context, or a page kept from before a new sign-in can never be sent
(Phase 6 task 9). The callback of `resurrection_player_mutation()` may change the player and the database rows. It
must not call `page_footer()` or `saveuser()`, exit, flush output, or change a table's structure.

```php
<?php
function mymodule_run(){
	global $session;
	require_once 'lib/content_editor.php';
	$url = 'runmodule.php?module=mymodule&op=buy';
	$context = (string)$session['user']['acctid'] . ':buy';
	page_header('The Lantern Seller');
	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
		output('A lantern costs %s gold.`n', get_module_setting('cost', 'mymodule'));
		rawoutput(resurrection_content_form($url, 'mymodule', $context)
			. '<button class="' . resurrection_button_class(true) . '">'
			. htmlspecialchars(translate_inline('Buy a lantern'), ENT_QUOTES, 'UTF-8') . '</button></form>');
		addnav('Return to the Forest', 'forest.php');
		page_footer();
	}
	resurrection_consume_action('mymodule', $context);
	try {
		resurrection_player_mutation(function () {
			global $session;
			$cost = (int)get_module_setting('cost', 'mymodule');
			if ($session['user']['gold'] < $cost) throw new DomainException('Not enough gold.');
			$session['user']['gold'] -= $cost;
			set_module_pref('lanterns', (int)get_module_pref('lanterns', 'mymodule') + 1, 'mymodule');
			output('You buy a lantern.`n');
		});
	} catch (DomainException $error) {
		// The way out is the seller's page: its GET only shows the form.
		resurrection_refuse_page(409, 'You did not buy a lantern. Nothing was changed.', 'The Lantern Seller',
			'You did not buy a lantern. Nothing was changed.', ['Return to the Lantern Seller', $url]);
	}
	addnav('Return to the Forest', 'forest.php');
	page_footer();
}
```

`page_footer()` ends the request, so the GET branch stops there. Read request values through `\Resurrection\Http\Input`
(`Input::choice()`, `Input::integer()`, `Input::string()`, `Input::boolean()`) and answer 400 to a value it refuses.
Settings and preferences saved from the Settings page (its module settings) and the Accounts page are already POSTs
with CSRF and an action token; a module needs none of this for them.

Every `Resurrection\` class under `src/` loads itself: every page and command requires `src/autoload.php` first, so a
module needs no `require` for `\Resurrection\Http\Input` or any other of them. A module that catches a failure and
answers it with a 5xx writes one line to PHP's error log first, `\Resurrection\Http\FailureLog::record($error)`: it
names the page, the class and the file and line, never the message, which can carry SQL or a submitted value
(`tests/unit/FailureLogTest.php` checks every shipped module).

A module with more code than one file keeps it in its own folder, `modules/mymodule/`, and requires it by path from
`modules/mymodule.php` (`require_once __DIR__ . '/mymodule/Thing.php';`). Give a class there a namespace of its own,
`Modules\MyModule`, never `Resurrection\`: the `Resurrection\` namespace is the game's and loads from `src/`. Every file
in the folder starts with the entry guard (section 1). The Dark Horse Tavern, its three games and Cedrik's Potions work
this way, which is why the game's own folders hold none of their code (maintenance task 170, issue #281).

## 6. Secrets on a page

1.1.2 keeps each signed-in player's last page in the database (`accounts_output`): `badnav.php` shows it again, and the
Accounts page shows it to administrators. Two rules keep secrets out of that copy:

- **Form tokens are handled for you.** `KeptPage::keep()` replaces the CSRF token and every action token in the kept
  copy with a marker, and `KeptPage::replay()` fills the markers from the session that shows the page again. Use the
  helpers in section 5 and print no token any other way.
  The game's own version (`Version::CURRENT`) is handled the same way, so a kept page shows the version that is running
  when it is shown again.
- **A secret goes through `resurrection_secret_output()`.** A password, a key, a one-time code or anything else the
  player or an administrator must see once: print that part of the page with
  `resurrection_secret_output($html, $secret)`, naming every secret value in it. The page is sent with
  `Cache-Control: no-store`, and the kept copy (`resurrection_secret_kept_copy()`) has the part replaced by a note.

```php
<?php
function mymodule_show_code(string $code){
	resurrection_secret_output('<p>' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</p>', $code);
}
```

Mark every parameter that carries a secret `#[\SensitiveParameter]`, so it never shows in a stack trace. Never put a
secret in a URL, a navigation link, `debuglog()`, mail or a module preference.

## 7. SQL

Every value goes into a query as a bound parameter, never into the SQL text:

```php
<?php
function mymodule_lanterns_of(int $acctid){
	$rows = db_query('SELECT value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND userid=?',
		true, ['mymodule', 'lanterns', $acctid]);
	return (int)($rows[0]['value'] ?? 0);
}
```

- `db_query()` takes the SQL, whether a failure stops the page, and the values for its `?` placeholders.
- `db_prefix()` gives a table's name with the server's prefix; pass it a literal table name.
- A name that is not a literal (a column chosen from a list) goes through `db_identifier()`, which allows only letters,
  digits and underscores, and must be on the reviewed list in `docs/RESCAN-TASK3-20261023.md`.
- `tests/unit/SqlSweepTest.php::testEveryValueInterpolatedIntoSqlIsOnTheReviewedList` scans every shipped PHP file,
  modules included, and fails on any value written into SQL text that is not on that list.
- Create your tables in `_install()` with `synctable()` or after checking that the table is missing: the bundled `dag`
  module looks the table up in `SHOW TABLES`, the `drinks` module calls `db_table_exists()`, and each creates the
  table only when it is not there. `synctable()` changes a table only where it differs from your descriptor, each
  column read as the server reports it, so a call on a table that already matches changes nothing, on MariaDB and
  MySQL alike (maintenance task 22e; until then each call altered every column declared NOT NULL, and on MySQL 8.4
  every integer declared with a width, and a NOT NULL `enum` you made with capitals got its values in lower case, the
  stored ones with them). An `enum`'s or a `set`'s values keep the case you write them in, when the game makes, reads
  or changes a column (maintenance task 22f; until then it wrote them in lower case, so a stored `Mage` read back as
  `mage`). A table the game made in lower case before then is changed once, at your next `synctable()`, to your
  descriptor's values, each stored value with them. Name each key `key-<name>`, as 1.1.2 asked.

## 8. Versions and upgrades

A module's version is the `version` in its `_getmoduleinfo()`. Raise it with every release of the module that changes
anything it installs: hooks, tables, settings, preferences or the data it keeps. For a bundled module also raise it in
`resurrection_bundled_module_versions()`; `tests/unit/UpgradeTest.php::testBundledModuleVersionsMatchTheModuleFiles`
fails when the two disagree.

When an installed bundled module's stored version is older than the code's, `resurrection_upgrade_state()` reports the
database as behind and the game stops for an upgrade. `scripts/upgrade.php` or `setup.php` then calls
`resurrection_upgrade_module()`, which wipes the module's hooks with `module_wipehooks()`, runs its `_install()` again
and stores the new version. So:

- `_install()` must be safe to run again on a database that already has the module: register every hook, create a table
  only if it is missing, change a table with `synctable()`, and never reset the players' data.
- The upgrade also stores the default (the part after `|` in a setting's descriptor) of each setting that has no row
  yet, and leaves a stored value as it is, so a setting a new version adds is in the table as after a fresh install
  (maintenance task 113).
- A version never goes down. A stored version newer than the code's makes the database "ahead": the game and the
  upgrade command refuse to run on it, and `setup.php` does not answer.
- Every release must upgrade cleanly from the one before (`docs/VERSIONING.md`).

## 9. Admission

`docs/MODULE-POLICY.md` decides which modules ship. Before a module ships in a release:

- **The review.** Its provenance, licensing, author attribution, dependencies, runtime compatibility, database
  behavior, security, gameplay behavior and fit with the release goals are reviewed, with every support file and asset.
  A module is admitted as a specific version, "APPROVED FOR RESURRECTION". Archive-only modules are not admitted. The
  Cities module and `cityprefs` are not bundled either, but may go on the compatible module list like any other module
  (`docs/MODULE-POLICY.md`, "Cities, cityprefs and the Villages module"). The Villages module is the one bundled module
  that does the Cities module's job; I wrote it for this game.
- **Certification.** It is certified as the 24 were: install, activate, deactivate, reactivate, reinstall, its settings
  and preferences, its hooks, events and gameplay, and all modules active together, with tests in
  `tests/unit/ModuleCertificationTest.php`.
- **Registration.** It is added to `resurrection_bundled_modules()` and `resurrection_bundled_module_versions()`, and
  the rules in this guide hold: the entry guard, no inline script or style, POST and CSRF for every change, no secret
  in a kept page and no unreviewed SQL. The tests named in each section must pass.
- **The record.** Every behavior it adds or changes is recorded in `docs/CHANGES-FROM-1.1.2.md`.

## What 1.1.2 had that is gone

These went with the surfaces and skins Resurrection removed. A ported module that relies on one gets nothing.

- **Hooks that no longer fire:** `rawsql-execphp`, `rawsql-execsql`, `rawsql-modphp`, `rawsql-modsql` (with the SQL and
  PHP console), `validatesettings` and `mod-dyn-settings` (with 1.1.2's raw module settings save, replaced by the typed
  settings editor on 2026-09-13).
- **With the skins (Phase 5 task 15):** the `template` cookie and skin selection, the `defaultskin` and `homeskinselect`
  settings, the `theme` setting type, and every 1.1.2 skin in `templates/`. A module that printed markup for a skin
  prints the classes in section 3 instead.
