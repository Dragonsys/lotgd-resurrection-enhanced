<?php
declare(strict_types=1);
namespace Resurrection\Ui;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The art a module declares for itself (maintenance task 169, issue #281). Art keeps the game's own scenes, and a module
 * names its part in the `art` key of its `_getmoduleinfo()`, so the core's list names no module. Before the task the
 * lists of Art (MODULES, MODULE_SCENES, MODULE_VARIANTS, EVENT_SCENES, RACE_VILLAGES, RACE_PLACE_SCENES, the module
 * entries of NAMES and MODULE_NAME_SETTINGS and the race villages in STATE_SCENES) held the bundled modules by name.
 *
 * A declaration is a map of these keys, every one optional (docs/MODULE-AUTHOR-GUIDE.md, "What a module declares"):
 *
 * - `place`: the scene of the place the module's own pages (runmodule.php) happen in, one of the game's places
 *   (Art::PLACES' scenes: inn, village, forest and so on);
 * - `scene`: the module's own scene on its pages, shown when its file exists (assets/scenes/<scene>.svg, or the owner's
 *   own art in assets/custom/scenes/), in place of `place`;
 * - `variant`: the one scene its pages choose by state (the road of the Villages module), in place of `scene`;
 * - `event`: the scene its encounter chooses wherever it runs (a tavern the player finds in the forest or on the road);
 * - `editor`: [request key, value] that marks the module's own editor page, which shows no scene;
 * - `village`: the scene of the race village the module's `villagename` setting names, shown on the village page while
 *   the player is in that village;
 * - `places`: [page => scene], the places the module retitles inside its own village; a page is a script
 *   (`weapons.php`), or on runmodule.php the script and the module (`runmodule.php:drinks`);
 * - `names`: [scene => its English name], the alt text of its scenes (translated, schema "scenes");
 * - `namesettings`: [scene => a setting of the module] whose value, when it is not empty, names the scene instead.
 *
 * Only the art of an active module is loaded (lib/module_declarations.php). The game's own scenes always win: a module
 * never changes a scene, a name or a place the game already has, so a declaration cannot take a page over. What it
 * names is a picture file of the art folders (Art::file() checks it), never a path.
 */
final class ModuleArt
{
    public const string KEY = 'art';

    /** A scene's name, as Art::file() accepts it: lower-case words joined by hyphens. */
    private const string SCENE = '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/';
    /** A page of the `places` key: a script, and on runmodule.php the module that ran. */
    private const string PAGE = '/\A[a-z][a-z0-9_]{0,40}\.php(?::[A-Za-z][A-Za-z0-9_]{0,40})?\z/';
    /** A setting or request key. */
    private const string KEYNAME = '/\A[A-Za-z0-9_]{1,50}\z/';
    /** An English name: 1 to 100 characters, no control character. */
    private const string TEXT = '/\A[^\p{C}]{1,100}\z/u';
    private const int MAX_ENTRIES = 20;

    /** @var array<string, array<string, mixed>> the checked declarations by module name, in module order */
    private static array $modules = [];

    /**
     * Takes the declarations of the active modules, by module name (resurrection_module_declarations('art')), and keeps
     * what is valid in module-name order, so a scene two modules both name belongs to the first.
     *
     * @param array<array-key, mixed> $declared
     */
    public static function load(array $declared): void
    {
        self::$modules = [];
        ksort($declared);
        foreach ($declared as $module => $raw) {
            $clean = self::clean($raw);
            if (is_string($module) && preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module) === 1 && $clean !== []) { self::$modules[$module] = $clean; }
        }
    }

    /** Forgets every declaration: no module's art is known. */
    public static function clear(): void
    {
        self::$modules = [];
    }

    /**
     * One declaration, checked: the keys above that hold what they should, and nothing else. A key that does not is
     * left out, and so is a scene the game could not show.
     *
     * @return array<string, mixed>
     */
    public static function clean(mixed $raw): array
    {
        if (!is_array($raw)) { return []; }
        $clean = [];
        $places = array_values(Art::PLACES);
        // The game's own scenes keep their names: a module names its own scenes only.
        $reserved = array_merge(array_keys(Art::NAMES), array_keys(Art::NAME_SETTINGS), [Art::FALLBACK]);
        foreach (['place', 'scene', 'variant', 'event', 'village'] as $key) {
            $value = $raw[$key] ?? null;
            if (is_string($value) && preg_match(self::SCENE, $value) === 1 && ($key !== 'place' || in_array($value, $places, true))
                && ($key !== 'village' || !in_array($value, $reserved, true))) { $clean[$key] = $value; }
        }
        $editor = $raw['editor'] ?? null;
        if (is_array($editor) && count($editor) === 2 && is_string($editor[0] ?? null) && is_string($editor[1] ?? null)
            && preg_match(self::KEYNAME, $editor[0]) === 1 && preg_match(self::KEYNAME, $editor[1]) === 1) {
            $clean['editor'] = [$editor[0], $editor[1]];
        }
        $clean += self::map($raw, 'places', self::PAGE, self::SCENE) + self::map($raw, 'names', self::SCENE, null, $reserved)
            + self::map($raw, 'namesettings', self::SCENE, self::KEYNAME, $reserved);
        return $clean;
    }

    /**
     * A map of the declaration: keys that match $key, values that match $pattern (or, with none, an English name), at
     * most MAX_ENTRIES of them, and none of the keys in $except.
     *
     * @param array<array-key, mixed> $raw
     * @param list<string> $except
     * @return array<string, array<string, string>>
     */
    private static function map(array $raw, string $name, string $key, ?string $pattern, array $except = []): array
    {
        $found = [];
        foreach (is_array($raw[$name] ?? null) ? $raw[$name] : [] as $from => $to) {
            if (count($found) >= self::MAX_ENTRIES) { break; }
            if (is_string($from) && is_string($to) && !in_array($from, $except, true) && preg_match($key, $from) === 1 && preg_match($pattern ?? self::TEXT, $to) === 1) { $found[$from] = $to; }
        }
        return $found === [] ? [] : [$name => $found];
    }

    /** The place scene a module's own pages sit in, or null. */
    public static function place(string $module): ?string
    {
        return self::string($module, 'place');
    }

    /** The module's own scene on its pages, or null. */
    public static function scene(string $module): ?string
    {
        return self::string($module, 'scene');
    }

    /** The scene the module's pages choose by state, or null. */
    public static function variant(string $module): ?string
    {
        return self::string($module, 'variant');
    }

    /**
     * The request key and value that mark the module's editor page, or null.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function editor(string $module): ?array
    {
        $editor = self::$modules[$module]['editor'] ?? null;
        return is_array($editor) ? [(string)$editor[0], (string)$editor[1]] : null;
    }

    /** Whether some module's encounter chooses this scene wherever it runs. */
    public static function isEvent(string $scene): bool
    {
        return in_array($scene, self::collect('event'), true);
    }

    /**
     * The race villages: module => the scene of the village its `villagename` setting names.
     *
     * @return array<string, string>
     */
    public static function villages(): array
    {
        $found = [];
        foreach (self::$modules as $module => $declared) {
            if (isset($declared['village'])) { $found[$module] = (string)$declared['village']; }
        }
        return $found;
    }

    /** Whether the scene is a race village's. */
    public static function isVillage(string $scene): bool
    {
        return in_array($scene, self::villages(), true);
    }

    /**
     * The places the modules retitle inside their own village: module => [page => scene].
     *
     * @return array<string, array<string, string>>
     */
    public static function places(): array
    {
        $found = [];
        foreach (self::$modules as $module => $declared) {
            if (isset($declared['places']) && is_array($declared['places'])) { $found[$module] = $declared['places']; }
        }
        return $found;
    }

    /** Whether some module names this scene for the page ($key: Art::placeKey()). */
    public static function hasPlace(string $key, string $scene): bool
    {
        return in_array($scene, array_column(self::places(), $key), true);
    }

    /** A scene's English name from the module that names it, or null. */
    public static function name(string $scene): ?string
    {
        foreach (self::$modules as $declared) {
            if (isset($declared['names'][$scene])) { return (string)$declared['names'][$scene]; }
        }
        return null;
    }

    /**
     * The module setting whose value names the scene: [module, setting], or null. A race village's name is its module's
     * `villagename` setting (Art::VILLAGE_SETTING).
     *
     * @return array{0: string, 1: string}|null
     */
    public static function nameSetting(string $scene): ?array
    {
        foreach (self::$modules as $module => $declared) {
            if (isset($declared['namesettings'][$scene])) { return [$module, (string)$declared['namesettings'][$scene]]; }
            if (($declared['village'] ?? null) === $scene) { return [$module, Art::VILLAGE_SETTING]; }
        }
        return null;
    }

    private static function string(string $module, string $key): ?string
    {
        $value = self::$modules[$module][$key] ?? null;
        return is_string($value) ? $value : null;
    }

    /** @return list<string> every module's value of a string key */
    private static function collect(string $key): array
    {
        $found = [];
        foreach (self::$modules as $declared) {
            if (isset($declared[$key]) && is_string($declared[$key])) { $found[] = $declared[$key]; }
        }
        return $found;
    }
}
