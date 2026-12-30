<?php
declare(strict_types=1);
namespace Resurrection\Ui;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/AssetUrl.php';
require_once __DIR__ . '/UploadedImage.php';

/**
 * The game's art in assets/ (CC BY-SA 4.0, assets/LICENSE): which scene banner a page shows and which portrait a race
 * gets (Phase 5 task 5, docs/PHASE5-TASK5-IMAGES-20261030.md; the location scenes, Phase 5 task 12,
 * docs/PHASE5-TASK12-SCENES-20261105.md; the foe portraits, Phase 5 task 14, docs/PHASE5-TASK14-PORTRAITS-20261105.md). Every lookup returns a file that exists, with its alt text and size, or null:
 * never a broken URL. The URLs are relative to the game's root, as the stylesheet's is.
 *
 * The owner's own art (maintenance task 49, issue #47) replaces it one file at a time: assets/custom/<folder>/<name>.webp
 * or .png, when there is one, is shown in place of assets/<folder>/<name>.svg, at its own size (CUSTOM_TYPES).
 *
 * Its URL carries ?v= and the first 12 hex characters of the SHA-256 of the file's bytes (maintenance task 92, issue
 * #106; AssetUrl::versioned(), computed once per request), so a file replaced under the same name is fetched again by
 * a browser or a CDN that kept the old one, and an unchanged file keeps its URL and its cached copy. The SVGs keep
 * plain URLs.
 *
 * The pictures staff upload in the grotto (maintenance task 153, issue #223; UploadedImage, assets/uploads/<kind>/<id>.webp) are shown
 * first, wherever the thing's picture shows: a forest creature's, a training master's and a mount's here, a road monster's through
 * the villages module's `creatureportrait` answer, and a village's own banner through its `scene` hook (moduleScene()). Their
 * URLs carry a version too. After them the order is the one it was: the owner's own file, a module's, the type's or category's
 * fallback, the unknown one.
 */
final class Art
{
    public const string ASSETS = __DIR__ . '/../../assets';

    /** A player page: it shows its scene. */
    public const string PLAYER = 'player';
    /**
     * A page in the small popup frame (popup_header(), which no page of the game uses since maintenance task 99; only a
     * module's own page may): no scene. Mail, the MoTD and petitions are player pages with scenes of their own
     * (PAGE_SCENES), and the translator is a staff page.
     */
    public const string POPUP = 'popup';
    /** A superuser or editor page, one that called check_su_access(): no scene. */
    public const string SUPERUSER = 'superuser';
    /** An operator page (not installed, database error, upgrade needed, game unavailable): no scene. */
    public const string OPERATOR = 'operator';

    /** Page script => scene. Every other player page shows the fallback scene. */
    public const array PLACES = [
        'home.php' => 'village', 'village.php' => 'village', 'forest.php' => 'forest',
        'inn.php' => 'inn', 'bank.php' => 'bank', 'weapons.php' => 'weapons', 'armor.php' => 'armor',
        'healer.php' => 'healer', 'getready.php' => 'village', 'gardens.php' => 'gardens', 'rock.php' => 'rock', 'train.php' => 'train',
        'stables.php' => 'stables', 'mercenarycamp.php' => 'mercenarycamp', 'gypsy.php' => 'gypsy', 'lodge.php' => 'lodge',
        'clan.php' => 'clan', 'graveyard.php' => 'graveyard', 'shades.php' => 'shades', 'dragon.php' => 'dragon',
        'pvp.php' => 'fields',
    ];
    public const string FALLBACK = 'fallback';

    /** The script every module page runs under; its scene comes from MODULES by the module that ran. */
    public const string RUNMODULE = 'runmodule.php';

    /**
     * Bundled module => scene, for the module's own pages (runmodule.php): the modules whose pages happen in a place
     * with a scene. Every other module's page shows the fallback; a third-party module names its own scene through the
     * `scene` hook. The forest specials need no entry: they run inside forest.php.
     */
    public const array MODULES = [
        'cedrikspotions' => 'inn', 'dag' => 'inn', 'drinks' => 'inn', 'lovers' => 'inn', 'sethsong' => 'inn',
        'crazyaudrey' => 'village', 'outhouse' => 'forest',
    ];

    /**
     * Module pages that are editors, with the request value that marks them: no scene. The drink editor calls
     * check_su_access() only for a player without the module's own `canedit` preference, so it is not always a
     * superuser page by that test.
     */
    public const array MODULE_EDITORS = ['drinks' => ['act', 'editor']];

    /**
     * The more particular scenes (maintenance task 110, issue #95). Each is shown only while its file exists
     * (assets/custom/scenes/<name>.webp or .png: they have no SVG), and otherwise the page shows the scene it shows
     * without them (place()), so a game never shows a broken image and the art can arrive one file at a time.
     *
     * PAGE_SCENES: a whole page's own scene, by script.
     */
    public const array PAGE_SCENES = [
        'news.php' => 'news', 'hof.php' => 'hof', 'mail.php' => 'mail', 'list.php' => 'warriors',
        // Maintenance task 149 (issue #241): the Message of the Day and Petition for Help, with the F.A.Q., for a visitor not signed in as well.
        'motd.php' => 'motd', 'petition.php' => 'petition',
    ];

    /**
     * OP_SCENES: the scene of some of a page's ops, by script, then by the request's `op`; every other op of the page
     * keeps the script's scene. The graveyard's mausoleum is where the dead enter, are restored and haunt; Ramius's
     * question and resurrection are the ritual.
     */
    public const array OP_SCENES = [
        'graveyard.php' => [
            'enter' => 'mausoleum', 'restore' => 'mausoleum', 'haunt' => 'mausoleum', 'haunt2' => 'mausoleum', 'haunt3' => 'mausoleum',
            'question' => 'ritual', 'resurrection' => 'ritual',
        ],
        'inn.php' => ['room' => 'innroom', 'bartender' => 'bartender'],
        'gypsy.php' => ['talk' => 'seance'],
    ];

    /** Bundled module => its own scene on runmodule.php, in place of the one MODULES gives it (or the fallback). */
    public const array MODULE_SCENES = [
        'darkhorse' => 'darkhorse', 'game_dice' => 'darkhorse', 'game_fivesix' => 'darkhorse', 'game_stones' => 'darkhorse',
        'crazyaudrey' => 'crazyaudrey', 'cedrikspotions' => 'cedrikspotions', 'dag' => 'dag', 'outhouse' => 'outhouse',
        // Maintenance task 115 (issue #39): the contract board's, every op of its page.
        'contracts' => 'contracts',
        // Maintenance task 163 (issue #261): Seth's song, the page where the bard plays and sings by the fireplace.
        'sethsong' => 'sethsong',
        // Maintenance task 118 (issue #173): the villages module's Travel pages, and the dwarf village's Great Kegs of Ale.
        'villages' => 'travel', 'racedwarf' => 'greatkegs',
    ];

    /**
     * MODULE_VARIANTS: the one scene a bundled module's pages choose by state (maintenance task 118, issue #173), in
     * place of MODULE_SCENES' for that module: the villages module's pages on the road (an ambush, the fight, the run,
     * a roadside event and the rest of the way) name 'road' (resurrection_scene_variant()), its list of roads and its
     * confirmation keep 'travel'. Used only on that module's own page; its file is checked as the others (detail()).
     */
    public const array MODULE_VARIANTS = ['villages' => 'road'];

    /**
     * MODULE_PARTNER_SCENES: the scenes a bundled module's pages choose by who the player is talking to (maintenance task 163,
     * issue #261), in place of MODULE_SCENES' for that module: module => [sex => [op => scene]], the sex 'male' or 'female'
     * (isFemale()) and the op the request's `op`, '' for a request with none. The lovers module's visits go to the barmaid or
     * the bard by the player's sex, not by any name: a man flirts with the barmaid and chats with the bard, a woman flirts with
     * the bard and gossips with the barmaid, and both names are settings that staff may change. Every act of a chat is the same
     * person's, so only the op counts. The lovers module's page with no op is its flirt page, as the module reads it; any other
     * op is a refused request and keeps the inn's scene. Used only on that module's own page; the file is checked as the
     * others' (detail()).
     */
    public const array MODULE_PARTNER_SCENES = [
        'lovers' => [
            'male' => ['' => 'violet', 'flirt' => 'violet', 'chat' => 'seth'],
            'female' => ['' => 'seth', 'flirt' => 'seth', 'chat' => 'violet'],
        ],
    ];

    /**
     * STATE_SCENES: the scenes a page chooses by the player's state, each with the scene it replaces: the page says
     * which one it shows (scene()'s $variant: resurrection_scene_variant() in lib/pageparts.php), and the scene is
     * used only on the page whose place it replaces. The Veteran's Club replaces the rock (rock.php), a clan's own hall
     * the Clan Halls (clan.php), a race's village the village (village.php: raceVillage()).
     */
    public const array STATE_SCENES = [
        'veteransclub' => 'rock', 'clanhall' => 'clan',
        'romar' => 'village', 'qexelcrag' => 'village', 'glorfindal' => 'village', 'glukmoore' => 'village',
    ];

    /**
     * EVENT_SCENES: the scenes an encounter chooses wherever it runs (maintenance task 110, issue #95, the follow-up for
     * the Dark Horse Tavern): the tavern is a forest special that runs inside forest.php, on the villages module's road on that
     * module's page and, for a mount that finds it, on its own page, so it names its scene (resurrection_scene_variant())
     * and every page of it shows that scene in place of the page's own. Not a scene of the page's place, so not in
     * STATE_SCENES; and shown only while its file exists, as the others.
     */
    public const array EVENT_SCENES = ['darkhorse'];

    /**
     * The race modules whose village is a scene of its own, and that scene: the village the module's `villagename`
     * setting names, which is where the villages module puts that race. The names are settings, so a renamed village keeps its
     * scene: the scene is the module's, and its default name the scene's name.
     */
    public const array RACE_VILLAGES = ['racehuman' => 'romar', 'racedwarf' => 'qexelcrag', 'raceelf' => 'glorfindal', 'racetroll' => 'glukmoore'];

    /** The module setting that names a race's village. */
    public const string VILLAGE_SETTING = 'villagename';

    /**
     * RACE_PLACE_SCENES: the places a race module retitles inside its own village (maintenance task 118, issue #173), and
     * their scenes: race module => [page => scene], the page being the script, and on runmodule.php the script and the
     * module (runmodule.php:drinks). The dwarf village's Bestiarium (mercenarycamp.php) and its Great Kegs of Ale (the
     * drinks module's pages: racedwarf's own page is MODULE_SCENES'), the elf village's Gadriel's Weapons and the human
     * village's Bertold's Bestiary. Shown only while the player is in that module's village (racePlace()) and its file
     * exists, and otherwise the page shows the scene it shows without it.
     */
    public const array RACE_PLACE_SCENES = [
        'racedwarf' => ['mercenarycamp.php' => 'bestiarium', 'runmodule.php:drinks' => 'greatkegs'],
        'raceelf' => ['weapons.php' => 'gadrielsweapons'],
        'racehuman' => ['stables.php' => 'bertoldsbestiary'],
    ];

    /** The scenes whose alt text is a module's setting (scene => [module, setting]): the race villages' names, the tavern's. */
    public const array MODULE_NAME_SETTINGS = [
        'romar' => ['racehuman', 'villagename'], 'qexelcrag' => ['racedwarf', 'villagename'],
        'glorfindal' => ['raceelf', 'villagename'], 'glukmoore' => ['racetroll', 'villagename'],
        'darkhorse' => ['darkhorse', 'tavernname'],
    ];

    /**
     * The scenes whose place has an English name, translated (schema "scenes") when shown: the alt text. The village
     * and the inn are named by settings (NAME_SETTINGS); the fallback by the page's own title.
     */
    public const array NAMES = [
        'forest' => 'The Forest', 'bank' => 'Ye Olde Bank', 'weapons' => "MightyE's Weaponry", 'armor' => 'Pegasus Armor',
        'healer' => "Healer's Hut", 'gardens' => 'The Gardens', 'rock' => 'Curious Looking Rock',
        'train' => "Bluspring's Warrior Training", 'stables' => "Merick's Stables", 'mercenarycamp' => 'Mercenary Camp',
        'gypsy' => 'Ze Gypsy Tent', 'lodge' => "JCP's Hunter Lodge", 'clan' => 'Clan Halls', 'graveyard' => 'The Graveyard',
        'shades' => 'Land of the Shades', 'dragon' => "The Green Dragon's Lair", 'fields' => 'The Fields',
        // Maintenance task 110 (issue #95): the more particular scenes. The race villages' and the tavern's names are
        // the module's settings (MODULE_NAME_SETTINGS); these are their defaults.
        'mausoleum' => 'The Mausoleum', 'veteransclub' => "The Veteran's Club", 'innroom' => 'A Room at the Inn',
        'bartender' => 'The Bartender', 'ritual' => 'The Ritual of Resurrection', 'seance' => 'The Seance',
        'clanhall' => 'The Clan Hall', 'news' => 'The Daily News', 'hof' => 'The Hall of Fame', 'mail' => 'Ye Olde Poste Office',
        'motd' => 'The Message of the Day', 'petition' => 'The Petition Desk',
        'warriors' => 'Warriors of the Realm', 'darkhorse' => 'The Dark Horse Tavern', 'crazyaudrey' => "Crazy Audrey's Garden",
        'cedrikspotions' => "Cedrik's Potions", 'dag' => "Dag's Bounty Board", 'outhouse' => 'The Outhouse',
        'contracts' => 'The Contract Board',
        // Maintenance task 163 (issue #261): the inn's barmaid and bard, and the bard's song. Their names are settings
        // that staff may change, so the alt text names the part they play, as the bartender's does.
        'violet' => 'The Barmaid', 'seth' => 'The Bard', 'sethsong' => "The Bard's Song",
        // Maintenance task 118 (issue #173): the villages module's pages, and the race villages' own places.
        'travel' => 'Travel', 'road' => 'The Road', 'bestiarium' => 'A Bestiarium', 'greatkegs' => 'Great Kegs of Ale',
        'gadrielsweapons' => "Gadriel's Weapons", 'bertoldsbestiary' => "Bertold's Bestiary",
        'romar' => 'Romar', 'qexelcrag' => 'Qexelcrag', 'glorfindal' => 'Glorfindal', 'glukmoore' => 'Glukmoore',
    ];

    /** The scenes a game setting names: scene => setting. */
    public const array NAME_SETTINGS = ['village' => 'villagename', 'inn' => 'innname'];

    /** The races with their own portrait: the bundled race modules' races, lowercased. Any other race is unknown. */
    public const array RACES = ['human', 'elf', 'dwarf', 'troll'];
    public const string UNKNOWN = 'unknown';
    /**
     * A race module's own portrait (maintenance task 105, issue #74; the `raceportrait` hook): a WebP or PNG file in the
     * game's assets/ folder (a module's files go in assets/<module>/, because the web server refuses modules/), no larger
     * than MODULE_PORTRAIT_BYTES and between MODULE_PORTRAIT_MIN and MODULE_PORTRAIT_MAX pixels each way, as the owner's
     * own portraits are (CUSTOM_TYPES, at most 400 KB). Anything else is ignored and the race keeps the unknown portrait.
     */
    public const array MODULE_PORTRAIT_TYPES = ['webp' => IMAGETYPE_WEBP, 'png' => IMAGETYPE_PNG];
    public const int MODULE_PORTRAIT_BYTES = 409600;
    public const int MODULE_PORTRAIT_MIN = 64;
    public const int MODULE_PORTRAIT_MAX = 2048;
    /**
     * A module's own scene banner (maintenance task 111, issue #162; the `file` key of the `scene` hook): the same
     * kinds of file and the same most bytes as a portrait (MODULE_PORTRAIT_TYPES, MODULE_PORTRAIT_BYTES), but in the
     * module's own folder, assets/<module>/, and the size of a banner. The game's scenes are 1200x400 (3:1), so a
     * banner is 600 to 2400 pixels wide, 200 to 800 high (half to double) and between 2.5:1 and 3.5:1: a shape the
     * banner's slot shows whole on a phone and on a wide card, without a crop or bars at the sides.
     */
    public const int MODULE_SCENE_MIN_WIDTH = 600;
    public const int MODULE_SCENE_MAX_WIDTH = 2400;
    public const int MODULE_SCENE_MIN_HEIGHT = 200;
    public const int MODULE_SCENE_MAX_HEIGHT = 800;
    public const float MODULE_SCENE_MIN_RATIO = 2.5;
    public const float MODULE_SCENE_MAX_RATIO = 3.5;
    /** The game's own folders in assets/: no module's, whatever a module is called. */
    public const array GAME_FOLDERS = ['brand', 'custom', 'fonts', 'icons', 'portraits', 'scenes', 'ui', 'uploads'];
    /** A female portrait's file name is the race's with this suffix (<race>-female); the dead female's is shade-female. */
    public const string FEMALE_SUFFIX = '-female';
    public const string SHADE = 'shade';
    /** The accounts' `sex` value for a female character (SEX_FEMALE). */
    public const int FEMALE_SEX = 1;

    /**
     * The foe portraits (Phase 5 task 14, docs/PHASE5-TASK14-PORTRAITS-20261105.md), drawn from the parts kit
     * assets/portraits/creature/kit.json: assets/portraits/creature/<creatureid>.svg for each seeded creature,
     * assets/portraits/master/<masterid>.svg for each seeded training master (the masters table's creatureid), the Green
     * Dragon's, and one fallback per creature type (assets/portraits/creature/fallback/<type>.svg), unknown the last.
     */
    public const array CREATURE_TYPES = ['humanoid', 'beast', 'undead', 'spirit', 'monster', 'demon', 'construct', 'plant', 'dragon', self::UNKNOWN];
    public const string GREEN_DRAGON = 'green-dragon';
    /**
     * The mounts' portraits (maintenance task 140, issue #216): assets/portraits/mount/<mountid>.svg for each bundled mount
     * (1 Pony, 2 Gelding, 3 Stallion), and the fallbacks of the folder below: one a mount category (horses), unknown the last.
     */
    public const string MOUNT_FALLBACK = 'portraits/mount/fallback';
    /** The fights' types (lib/battle.php's $options['type']) whose foes are not creatures from the creatures table. */
    public const string FIGHT_TRAINING = 'train';
    public const string FIGHT_PVP = 'pvp';
    public const string FIGHT_DRAGON = 'dragon';

    /** The folder of the owner's own art (maintenance task 49): the same folders and names as the SVGs it replaces. */
    public const string CUSTOM = 'custom';
    /** The kinds of file the owner's art may be, the first found is shown. */
    public const array CUSTOM_TYPES = ['webp', 'png'];

    /** The intrinsic sizes, from the files' viewBox: the scenes are 1200x320, the portraits 200x240. A custom file has its own. */
    public const array SCENE_SIZE = [1200, 320];
    public const array PORTRAIT_SIZE = [200, 240];

    /**
     * The character panel's icons (Phase 5 task 13, docs/PHASE5-TASK13-ICONS-20261105.md): assets/icons/<name>.svg.
     * Each name is the English label it stands beside, lowercased: the stat tiles, the bars, the equipment rows and the
     * Buffs and Companions headings.
     */
    public const array ICONS = [
        'turns', 'torments', 'spirits', 'attack', 'defense', 'psyche', 'spirit', 'gold', 'favor', 'gems',
        'hitpoints', 'soulpoints', 'experience', 'weapon', 'armor', 'mount', 'buffs', 'companions',
    ];
    /** The size an icon is drawn at beside a label (the token --icon-size-label); the files are a 24px grid. */
    public const int ICON_SIZE = 16;

    /**
     * The scene a page shows, or null for none. $names gives each scene's alt text, the place's name, and the
     * fallback's (the page's own title): an array (scene => text, 'fallback' required), or a function of the scene,
     * as name() is. On runmodule.php the scene is the running module's (MODULES), and none on a module's editor page
     * (MODULE_EDITORS, by $request). The `scene` module hook gets ['script' => ..., 'scene' => ..., 'alt' => ...]
     * and may name another scene in assets/scenes/ (with its own alt text, or the page's name for that scene), or ''
     * for none; a scene that does not exist is ignored. It may also set `file` to a banner of its own in
     * assets/<module>/ (maintenance task 111, issue #162): moduleScene() checks it against `module`, the name of the
     * module that set it, which the caller adds to the hook's answer. The hook is only asked on player pages.
     *
     * The order, first that applies: a valid `file` (whatever `scene` says, its alt text the hook's `alt`, or the
     * page's own title when it gives none), then the hook's `scene` ('' for none, or another scene that has a file),
     * then the page's more particular scene (maintenance task 110: detail()) when its file exists, then the page's
     * usual one. A `file` that fails any check is as if it were not given.
     *
     * @param array<string, string>|callable(string): string $names
     * @param (callable(array{script: string, scene: string, alt: string}): mixed)|null $hook
     * @param array<array-key, mixed> $request the request's values (the query string), for MODULE_EDITORS, OP_SCENES and MODULE_PARTNER_SCENES
     * @param string $variant the scene the page chose by the player's state (STATE_SCENES), or ''
     * @param bool $female whether the player is a woman (isFemale()), for the module pages that show who she is talking to (MODULE_PARTNER_SCENES)
     * @return array{src: string, alt: string, width: int, height: int}|null
     */
    public static function scene(string $script, string $kind, array|callable $names, ?callable $hook = null, string $module = '', array $request = [], string $variant = '', bool $female = false): ?array
    {
        if ($kind !== self::PLAYER) { return null; }
        $script = basename($script);
        if ($script === self::RUNMODULE && isset(self::MODULE_EDITORS[$module])) {
            [$key, $value] = self::MODULE_EDITORS[$module];
            if (($request[$key] ?? null) === $value) { return null; }
        }
        $scene = self::place($script, $module);
        $detail = self::detail($script, $module, $request, $variant, $female);
        if ($detail !== null && self::file('scenes', $detail) !== null) { $scene = $detail; }
        elseif ($script === self::RUNMODULE && isset(self::MODULE_SCENES[$module]) && self::file('scenes', self::MODULE_SCENES[$module]) !== null) {
            // A state or an event chose a scene whose file is missing: the module's own, before the fallback (maintenance task 118).
            $scene = self::MODULE_SCENES[$module];
        }
        $name = is_array($names)
            ? static fn (string $scene): string => (string)($names[$scene] ?? $names[self::FALLBACK] ?? '')
            : static fn (string $scene): string => (string)$names($scene);
        $alt = $name($scene);
        if ($hook !== null) {
            $asked = $alt;
            $args = $hook(['script' => $script, 'scene' => $scene, 'alt' => $alt]);
            $banner = is_array($args) ? self::moduleScene($args['file'] ?? null, $args['module'] ?? null) : null;
            if ($banner !== null) {
                $given = $args['alt'] ?? null;
                $bannerAlt = is_string($given) && trim($given) !== '' && $given !== $asked ? $given : $name(self::FALLBACK);
                if (trim($bannerAlt) !== '') {
                    return ['src' => $banner['src'], 'alt' => $bannerAlt, 'width' => $banner['width'], 'height' => $banner['height']];
                }
            }
            if (is_array($args) && array_key_exists('scene', $args)) {
                if ($args['scene'] === '' || $args['scene'] === null) { return null; }
                if (is_string($args['scene']) && $args['scene'] !== $scene && self::file('scenes', $args['scene']) !== null) {
                    $scene = $args['scene'];
                    $alt = $name($scene);
                }
                // The module's own alt text, when it gives one; the one it was asked with names the old scene.
                if (isset($args['alt']) && is_string($args['alt']) && trim($args['alt']) !== '' && $args['alt'] !== $asked) { $alt = $args['alt']; }
            }
        }
        $src = self::file('scenes', $scene);
        if ($src === null || trim($alt) === '') { return null; }
        [$width, $height] = self::size($src, self::SCENE_SIZE);
        return ['src' => $src, 'alt' => $alt, 'width' => $width, 'height' => $height];
    }

    /**
     * The scene a player page's place has before the `scene` hook: the script's (PLACES), on runmodule.php the
     * module's (MODULES), otherwise the fallback.
     */
    public static function place(string $script, string $module = ''): string
    {
        $script = basename($script);
        if ($script === self::RUNMODULE) { return self::MODULES[$module] ?? self::FALLBACK; }
        return self::PLACES[$script] ?? self::FALLBACK;
    }

    /**
     * The more particular scene of a player page (maintenance task 110), whether or not its file exists, or null. The
     * first that applies wins: the scene an encounter chose ($variant, when it is one of EVENT_SCENES; on any page), the
     * place a race village's module retitled ($variant, when RACE_PLACE_SCENES names it for this page), and on
     * runmodule.php the module's own scene (MODULE_SCENES, or the one its pages chose by state, MODULE_VARIANTS).
     * Otherwise it is the state the page chose ($variant, when it belongs to this page's place: STATE_SCENES), the
     * script's op (OP_SCENES, by the request's `op`), or the whole page's (PAGE_SCENES). On a module's page the person the
     * player is talking to comes before the module's own scene (MODULE_PARTNER_SCENES, by $female and the request's `op`).
     * scene() shows it only when its file exists. If not, it uses the module's own scene when that file exists (for a module page that an event or a
     * state gave a scene of its own), and place()'s after that.
     *
     * @param array<array-key, mixed> $request
     */
    public static function detail(string $script, string $module = '', array $request = [], string $variant = '', bool $female = false): ?string
    {
        $script = basename($script);
        if ($variant !== '' && in_array($variant, self::EVENT_SCENES, true)) { return $variant; }
        if ($variant !== '' && in_array($variant, array_column(self::RACE_PLACE_SCENES, self::placeKey($script, $module)), true)) { return $variant; }
        if ($script === self::RUNMODULE) {
            if ($variant !== '' && (self::MODULE_VARIANTS[$module] ?? null) === $variant) { return $variant; }
            $byOp = self::MODULE_PARTNER_SCENES[$module][$female ? 'female' : 'male'] ?? null;
            if ($byOp !== null) {
                $op = $request['op'] ?? '';
                if (is_string($op) && isset($byOp[$op])) { return $byOp[$op]; }
            }
            return self::MODULE_SCENES[$module] ?? null;
        }
        if ($variant !== '' && (self::STATE_SCENES[$variant] ?? null) === self::place($script)) { return $variant; }
        $op = $request['op'] ?? null;
        if (is_string($op) && isset(self::OP_SCENES[$script][$op])) { return self::OP_SCENES[$script][$op]; }
        return self::PAGE_SCENES[$script] ?? null;
    }

    /**
     * The scene of the race village a player is in, or '': the race module (RACE_VILLAGES) whose village name,
     * as $villageOf gives it (a function of the module: its `villagename` setting while the module is active, else null),
     * is the player's location. The capital, any other place and a module with no village give ''.
     *
     * @param callable(string): mixed $villageOf
     */
    public static function raceVillage(string $location, callable $villageOf): string
    {
        if ($location === '') { return ''; }
        foreach (self::RACE_VILLAGES as $module => $scene) {
            $village = $villageOf($module);
            if (is_string($village) && $village !== '' && $village === $location) { return $scene; }
        }
        return '';
    }

    /**
     * The key of a page in RACE_PLACE_SCENES: its script, and on runmodule.php the module that ran too.
     */
    private static function placeKey(string $script, string $module): string
    {
        $script = basename($script);
        return $script === self::RUNMODULE && $module !== '' ? $script . ':' . $module : $script;
    }

    /**
     * The scene of a page that a race module retitles in its own village (RACE_PLACE_SCENES), or '': the page is one of
     * that module's places, and the player's location is the village its `villagename` setting names, as $villageOf
     * gives it (as raceVillage(): the setting while the module is active, else null). Any other page or place gives ''.
     *
     * @param callable(string): mixed $villageOf
     */
    public static function racePlace(string $location, callable $villageOf, string $script, string $module = ''): string
    {
        if ($location === '') { return ''; }
        $key = self::placeKey($script, $module);
        foreach (self::RACE_PLACE_SCENES as $race => $places) {
            $village = $villageOf($race);
            if (is_string($village) && $village !== '' && $village === $location) { return $places[$key] ?? ''; }
        }
        return '';
    }

    /**
     * A scene's alt text, the place's name: the setting that names it (read through $setting, as getsetting()), the
     * English name through $translate (as translate_inline() with the "scenes" schema), or for the fallback and any
     * other scene, the page's own title.
     *
     * A race village's and the tavern's name (MODULE_NAME_SETTINGS) is its module's setting, read through $moduleSetting
     * (as get_module_setting()), the scene's own name when that gives nothing.
     *
     * @param callable(string): mixed $setting
     * @param callable(string): mixed $translate
     * @param (callable(string, string): mixed)|null $moduleSetting
     */
    public static function name(string $scene, callable $setting, callable $translate, string $title, ?callable $moduleSetting = null): string
    {
        if (isset(self::NAME_SETTINGS[$scene])) { return (string)$setting(self::NAME_SETTINGS[$scene]); }
        if ($moduleSetting !== null && isset(self::MODULE_NAME_SETTINGS[$scene])) {
            [$module, $key] = self::MODULE_NAME_SETTINGS[$scene];
            $given = $moduleSetting($module, $key);
            if (is_string($given) && trim($given) !== '') { return $given; }
        }
        if (isset(self::NAMES[$scene])) { return (string)$translate(self::NAMES[$scene]); }
        return $title;
    }

    /** The portrait's name for a race: the race lowercased when it has its own portrait, otherwise unknown. */
    public static function portraitName(string $race): string
    {
        $name = strtolower(trim($race));
        return in_array($name, self::RACES, true) ? $name : self::UNKNOWN;
    }

    /** Whether an account's `sex` value is female (SEX_FEMALE, lib/constants.php: 1; 0 is male): the int or its digits. */
    public static function isFemale(mixed $sex): bool
    {
        return $sex === self::FEMALE_SEX || $sex === (string)self::FEMALE_SEX;
    }

    /**
     * A race's portrait, its alt text the race as the character panel shows it, or null when the file is missing.
     *
     * A race with no portrait of its own (any race but the four bundled ones) gets its module's, when $moduleFile gives
     * one (maintenance task 105, issue #74): a function of the race that answers the path the module named, validated
     * by moduleFile(); the unknown portrait otherwise. A female character's own portrait, and the shade, come first.
     *
     * A female character (maintenance task 92, issue #106) gets the female portrait when its file is there:
     * assets/custom/portraits/race/<race>-female.webp, and while dead assets/custom/portraits/race/shade-female.webp
     * first, whatever her race. A race with no female file (a module's race, unknown) and a character who is not
     * female get the race's portrait, as before.
     *
     * @return array{src: string, alt: string, width: int, height: int}|null
     */
    public static function portrait(string $race, string $alt, bool $female = false, bool $dead = false, ?callable $moduleFile = null): ?array
    {
        $name = self::portraitName($race);
        $src = null;
        if ($female && $dead) { $src = self::file('portraits/race', self::SHADE . self::FEMALE_SUFFIX); }
        if ($src === null && $female) { $src = self::file('portraits/race', $name . self::FEMALE_SUFFIX); }
        if ($src === null && $name === self::UNKNOWN && $moduleFile !== null) { $src = self::moduleFile($moduleFile($race)); }
        return self::portraitFile($src ?? self::file('portraits/race', $name), $alt);
    }

    /**
     * The URL (versioned, as the owner's art is) of a portrait file a race module named, or null when it is not one:
     * a path of the form assets/<folder>/.../<name>.webp or .png (letters, digits, - and _; no dots but the extension's, so
     * no way out of assets/), a real file of at most MODULE_PORTRAIT_BYTES whose contents are the image its extension
     * says, MODULE_PORTRAIT_MIN to MODULE_PORTRAIT_MAX pixels each way. Never a broken URL.
     */
    public static function moduleFile(mixed $path): ?string
    {
        return self::moduleImage($path, null)['src'] ?? null;
    }

    /**
     * A scene banner a module named with the `file` key of the `scene` hook (maintenance task 111, issue #162), or null
     * when it is not one: moduleFile()'s checks, with the file in the folder of the module that named it
     * (assets/<module>/.../<name>.webp or .png, no link anywhere on its path, and not one of the game's own folders,
     * GAME_FOLDERS; or a banner staff uploaded for the module, assets/uploads/<module>-<kind>/<id>.webp, maintenance task 153)
     * and the size of a banner (MODULE_SCENE_*: width, height and shape). Never a broken URL; the page
     * then shows the scene it would have shown.
     *
     * @return array{src: string, width: int, height: int}|null
     */
    public static function moduleScene(mixed $path, mixed $module): ?array
    {
        if (!is_string($module) || preg_match('#\A[A-Za-z0-9_-]+\z#', $module) !== 1 || in_array($module, self::GAME_FOLDERS, true)) { return null; }
        return self::moduleImage($path, $module);
    }

    /**
     * The checks of moduleFile() and moduleScene(): $module null is a portrait (any folder under assets/, the
     * portrait's size); otherwise a scene banner of that module (its folder, no linked folder on the way, the
     * banner's size).
     *
     * @return array{src: string, width: int, height: int}|null
     */
    private static function moduleImage(mixed $path, ?string $module): ?array
    {
        $name = '[A-Za-z0-9_-]+';
        $pattern = $module === null
            ? '#\Aassets/' . $name . '(?:/' . $name . ')*\.(webp|png)\z#'
            : '#\Aassets/(?:' . preg_quote($module, '#') . '(?:/' . $name . ')+|uploads/' . preg_quote($module, '#') . '-[a-z0-9]+(?:-[a-z0-9]+)*/[1-9][0-9]{0,9})\.(webp|png)\z#';
        if (!is_string($path) || preg_match($pattern, $path, $match) !== 1) { return null; }
        $relative = substr($path, strlen('assets/'));
        // What staff uploaded is kept in the uploads folder (UploadedImage), which is assets/uploads unless a test names another.
        $uploaded = str_starts_with($path, UploadedImage::FOLDER . '/');
        $file = $uploaded ? UploadedImage::locate($path) : self::ASSETS . '/' . $relative;
        $base = $uploaded ? UploadedImage::root() : self::ASSETS;
        if ($uploaded) { $relative = substr($path, strlen(UploadedImage::FOLDER . '/')); }
        if ($file === null || !is_file($file) || !is_readable($file) || is_link($file)) { return null; }
        // A folder on the way may be a link too. A banner's whole path is real (a link out of its own folder is refused);
        // any other file's real path must still lie inside assets/, so a linked folder cannot lead out of the game's folder.
        $real = realpath($file);
        $root = realpath($base);
        if ($real === false || $root === false) { return null; }
        if ($module !== null ? $real !== $root . '/' . $relative : !str_starts_with($real, $root . '/')) { return null; }
        $size = filesize($file);
        if ($size === false || $size < 1 || $size > self::MODULE_PORTRAIT_BYTES) { return null; }
        // A module's file may be anything: a read problem is a refusal, whether PHP warns or the game's handler throws.
        try { $info = @getimagesize($file); } catch (\Throwable) { return null; }
        if (!is_array($info) || $info[2] !== self::MODULE_PORTRAIT_TYPES[$match[1]]) { return null; }
        [$width, $height] = [$info[0], $info[1]];
        if ($module === null) {
            foreach ([$width, $height] as $side) {
                if ($side < self::MODULE_PORTRAIT_MIN || $side > self::MODULE_PORTRAIT_MAX) { return null; }
            }
        } elseif ($width < self::MODULE_SCENE_MIN_WIDTH || $width > self::MODULE_SCENE_MAX_WIDTH
            || $height < self::MODULE_SCENE_MIN_HEIGHT || $height > self::MODULE_SCENE_MAX_HEIGHT
            || $width / $height < self::MODULE_SCENE_MIN_RATIO || $width / $height > self::MODULE_SCENE_MAX_RATIO) {
            return null;
        }
        return ['src' => $uploaded ? (UploadedImage::findPath($path)['src'] ?? $path) : AssetUrl::versioned($path), 'width' => $width, 'height' => $height];
    }

    /**
     * A creature's portrait: its own, by creatureid, for a seeded creature (a file the kit drew); for any other creature
     * (one added in the editor, a module's, a fight's doppelganger) the picture a module ships for it ($src, issue #212:
     * the path moduleFile() accepts), else the fallback of the type $type names, or the unknown fallback. $src and
     * $type are asked only for a creature with no portrait of its own; $type may name any of CREATURE_TYPES, anything
     * else is unknown. A renamed seeded creature keeps its id's portrait. Null only when the alt text is empty or the
     * files are missing.
     *
     * @param (callable(): mixed)|null $type
     * @param (callable(): mixed)|null $src
     * @return array{src: string, alt: string, width: int, height: int}|null
     */
    public static function creature(mixed $id, string $alt, ?callable $type = null, ?callable $src = null): ?array
    {
        return self::portraitFile(self::uploaded('creature', $id) ?? self::own('portraits/creature', $id) ?? self::foeFile($src) ?? self::fallback($type), $alt);
    }

    /**
     * A training master's portrait, by masterid (the masters table's creatureid), for a seeded master; any other master
     * gets a module's picture or a fallback as any other creature does (creature()).
     *
     * @param (callable(): mixed)|null $type
     * @param (callable(): mixed)|null $src
     * @return array{src: string, alt: string, width: int, height: int}|null
     */
    public static function master(mixed $id, string $alt, ?callable $type = null, ?callable $src = null): ?array
    {
        return self::portraitFile(self::uploaded('master', $id) ?? self::own('portraits/master', $id) ?? self::foeFile($src) ?? self::fallback($type), $alt);
    }

    /**
     * The Green Dragon's portrait.
     * @return array{src: string, alt: string, width: int, height: int}|null
     */
    public static function dragon(string $alt): ?array
    {
        return self::portraitFile(self::file('portraits/creature', self::GREEN_DRAGON), $alt);
    }

    /**
     * A mount's portrait (maintenance task 140, issue #216), its alt text the mount's name, or null when the alt text is
     * empty or no file is there. The first that exists:
     *
     * 0. the picture staff uploaded for it (maintenance task 153: assets/uploads/mount/<mountid>.webp);
     * 1. the mount's own, by mountid (assets/portraits/mount/<mountid>.svg; the three bundled mounts, Pony, Gelding and
     *    Stallion, have one), or the owner's file for it (assets/custom/portraits/mount/<mountid>.webp or .png);
     * 2. the module's, when $moduleFile gives one (a function of the mount that answers the path a module named in the
     *    `mountportrait` hook, validated by moduleFile() as a race module's portrait is);
     * 3. the fallback of the mount's category (MOUNT_FALLBACK/<category>.svg, the `mountcategory` as categorySlug() makes
     *    it: Horses is horses), where there is one;
     * 4. the unknown mount's.
     *
     * A mount an administrator added in the editor, with no file of its own, so gets its category's picture or the
     * unknown one, and never a broken URL. $moduleFile is asked only for a mount with no portrait of its own.
     *
     * @param array<array-key, mixed> $mount the mount's row (mountid, mountcategory)
     * @param (callable(array<array-key, mixed>): mixed)|null $moduleFile
     * @return array{src: string, alt: string, width: int, height: int}|null
     */
    public static function mount(array $mount, string $alt, ?callable $moduleFile = null): ?array
    {
        $src = self::uploaded('mount', $mount['mountid'] ?? null) ?? self::own('portraits/mount', $mount['mountid'] ?? null);
        if ($src === null && $moduleFile !== null) { $src = self::moduleFile($moduleFile($mount)); }
        if ($src === null) {
            $slug = self::categorySlug($mount['mountcategory'] ?? null);
            if ($slug !== '') { $src = self::file(self::MOUNT_FALLBACK, $slug); }
        }
        return self::portraitFile($src ?? self::file(self::MOUNT_FALLBACK, self::UNKNOWN), $alt);
    }

    /**
     * The icon of a mount category, for the Mount row of the character panel (maintenance task 140, issue #216): one
     * icon for each category that has one (assets/icons/mount-<category>.svg, the category as mount() names it; the
     * bundled Horses has mount-horses), drawn at ICON_SIZE like every other row's, decorative like them. A category with
     * none, no category and anything that is not a string get the plain mount icon (assets/icons/mount.svg). A host's
     * own file (assets/custom/icons/...) replaces either, as for every other icon. Null only when both files are missing.
     *
     * @return array{src: string, width: int, height: int}|null
     */
    public static function mountIcon(mixed $category): ?array
    {
        $slug = self::categorySlug($category);
        $src = $slug === '' ? null : self::file('icons', 'mount-' . $slug);
        $src ??= self::file('icons', 'mount');
        return $src === null ? null : ['src' => $src, 'width' => self::ICON_SIZE, 'height' => self::ICON_SIZE];
    }

    /** A mount category as a file name: lowercased, each run of anything but letters and digits one hyphen, trimmed of hyphens; '' when nothing is left or it is not text. */
    private static function categorySlug(mixed $category): string
    {
        return is_string($category) ? trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($category)), '-') : '';
    }

    /**
     * The portrait of a foe on the battle screen's card, by the fight's type ($options['type']): a PvP victim the
     * player's race portrait (portrait(), by the victim's race, the female one when the foe's `sex` is female), the
     * Green Dragon its own, a training master the master's (by its creatureid), every other foe the creature's (by its
     * creatureid). $hook is the `creatureportrait` module hook: for a foe with no portrait of its own it gets
     * ['creature' => the foe, 'fight' => the fight's type, 'type' => 'unknown'], once, and may set `type` to one of
     * CREATURE_TYPES, and `src` (issue #212) to a picture its own module ships for the foe: a WebP or PNG under
     * assets/ that moduleFile() accepts, shown instead of the type's fallback. A `src` that is not such a file is
     * ignored and the type decides, as before.
     *
     * A PvP victim's race may be a race module's: $moduleFile is portrait()'s.
     *
     * @param array<array-key, mixed> $enemy
     * @param (callable(array{creature: array<array-key, mixed>, fight: string, type: string}): mixed)|null $hook
     * @param (callable(string): mixed)|null $moduleFile
     * @return array{src: string, alt: string, width: int, height: int}|null
     */
    public static function foe(array $enemy, string $fight, string $alt, ?callable $hook = null, ?callable $moduleFile = null): ?array
    {
        if ($fight === self::FIGHT_PVP) {
            return self::portrait(is_scalar($enemy['race'] ?? null) ? (string)$enemy['race'] : '', $alt, self::isFemale($enemy['sex'] ?? null), false, $moduleFile);
        }
        if ($fight === self::FIGHT_DRAGON) { return self::dragon($alt); }
        // The hook is asked at most once, and only if the foe has no portrait of its own: its answer serves `src` and `type`.
        $type = $src = null;
        if ($hook !== null) {
            $answer = null;
            $ask = static function () use ($hook, $enemy, $fight, &$answer): array {
                if ($answer === null) {
                    $args = $hook(['creature' => $enemy, 'fight' => $fight, 'type' => self::UNKNOWN]);
                    $answer = is_array($args) ? $args : [];
                }
                return $answer;
            };
            $type = static fn (): mixed => $ask()['type'] ?? null;
            $src = static fn (): mixed => $ask()['src'] ?? null;
        }
        $id = $enemy['creatureid'] ?? null;
        return $fight === self::FIGHT_TRAINING ? self::master($id, $alt, $type, $src) : self::creature($id, $alt, $type, $src);
    }

    /** The creature type a name gives: one of CREATURE_TYPES, or unknown for anything else. */
    public static function creatureType(mixed $type): string
    {
        return is_string($type) && in_array($type, self::CREATURE_TYPES, true) ? $type : self::UNKNOWN;
    }

    /** The URL of the picture staff uploaded for a thing (UploadedImage, maintenance task 153), with its version, or null. */
    private static function uploaded(string $kind, mixed $id): ?string
    {
        return UploadedImage::find($kind, $id)['src'] ?? null;
    }

    /** assets/<folder>/<id>.svg for an id that is a whole number above 0 (as an int or its digits), or null. */
    private static function own(string $folder, mixed $id): ?string
    {
        if (is_int($id)) { $id = (string)$id; }
        if (!is_string($id) || preg_match('/\A[1-9][0-9]{0,9}\z/', $id) !== 1) { return null; }
        return self::file($folder, $id);
    }

    /**
     * The picture a module ships for its own foe: the URL moduleFile() gives for the path $src answers (versioned, a
     * file in assets/ that is a WebP or PNG by its contents and of a portrait's size), or null for no $src or any other
     * answer, which leaves the foe its type's fallback.
     *
     * @param (callable(): mixed)|null $src
     */
    private static function foeFile(?callable $src): ?string
    {
        return $src === null ? null : self::moduleFile($src());
    }

    /** @param (callable(): mixed)|null $type */
    private static function fallback(?callable $type): ?string
    {
        $name = $type === null ? self::UNKNOWN : self::creatureType($type());
        return self::file('portraits/creature/fallback', $name) ?? self::file('portraits/creature/fallback', self::UNKNOWN);
    }

    /** @return array{src: string, alt: string, width: int, height: int}|null */
    private static function portraitFile(?string $src, string $alt): ?array
    {
        if ($src === null || trim($alt) === '') { return null; }
        [$width, $height] = self::size($src, self::PORTRAIT_SIZE);
        return ['src' => $src, 'alt' => $alt, 'width' => $width, 'height' => $height];
    }

    /**
     * A file's size: an SVG's is $default (its viewBox); a custom file's its own, or $default when it cannot be read.
     * $src is the URL file() gave: a custom file's carries a version, which is not part of its path.
     *
     * @param array{int, int} $default
     * @return array{int, int}
     */
    private static function size(string $src, array $default): array
    {
        if (str_ends_with($src, '.svg')) { return $default; }
        $path = explode('?', $src, 2)[0];
        $file = str_starts_with($path, UploadedImage::FOLDER . '/') ? UploadedImage::locate($path) : self::ASSETS . '/' . substr($path, strlen('assets/'));
        $info = $file === null ? false : @getimagesize($file);
        return is_array($info) && $info[0] > 0 && $info[1] > 0 ? [$info[0], $info[1]] : $default;
    }

    /**
     * An icon by its name (ICONS), drawn at ICON_SIZE, or null for any other name or a missing file: never a broken URL.
     * Icons are decorative: the label beside one carries its meaning, so it has no alt text.
     * @return array{src: string, width: int, height: int}|null
     */
    public static function icon(string $name): ?array
    {
        if (!in_array($name, self::ICONS, true)) { return null; }
        $src = self::file('icons', $name);
        return $src === null ? null : ['src' => $src, 'width' => self::ICON_SIZE, 'height' => self::ICON_SIZE];
    }

    /**
     * The icon's name for a label, as the panel shows it (color codes dropped): the label trimmed and lowercased when
     * it is one of the standard stats' (ICONS), otherwise null. A row a module adds gets an icon only this way.
     */
    public static function iconName(string $label): ?string
    {
        $name = strtolower(trim($label));
        return in_array($name, self::ICONS, true) ? $name : null;
    }

    /**
     * The file for a name as a URL: the owner's own (assets/custom/<folder>/<name>.webp or .png, with ?v= and its
     * version: AssetUrl::versioned()) when there is one, else assets/<folder>/<name>.svg, or null when the name is not
     * a plain file name or no file is there.
     */
    private static function file(string $folder, string $name): ?string
    {
        if (preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $name) !== 1) { return null; }
        foreach (self::CUSTOM_TYPES as $type) {
            $path = self::CUSTOM . '/' . $folder . '/' . $name . '.' . $type;
            if (is_file(self::ASSETS . '/' . $path)) { return AssetUrl::versioned('assets/' . $path); }
        }
        $path = $folder . '/' . $name . '.svg';
        return is_file(self::ASSETS . '/' . $path) ? 'assets/' . $path : null;
    }
}
