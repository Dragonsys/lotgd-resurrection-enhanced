<?php
declare(strict_types=1);
namespace Resurrection\Game;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * What a module declares about itself in the answer of its `_getmoduleinfo()` (maintenance task 169, issue #281): the
 * game's core names no module, so a module that needs the core to treat it in a particular way says so in its own
 * declaration instead. This class checks each declaration before the game uses it, and what it returns is the only
 * thing the game reads. A declaration that is not what it should be is cleaned, never trusted, and none of them can
 * loosen a rule the core keeps: each one only adds a guard (a secured event's choices, a rule between settings, a
 * check of a stored number) or keeps something the game would have thrown away (a preference through a game reset).
 * The art keys are checked by `\Resurrection\Ui\ModuleArt`, which is the only place the pictures are decided.
 */
final class ModuleDeclaration
{
    /** The keys of `_getmoduleinfo()` this class reads (docs/MODULE-AUTHOR-GUIDE.md, "What a module declares"). */
    public const string SECURED_EVENT = 'secured_event';
    public const string SETTING_RULES = 'setting_rules';
    public const string NEWDAY_INTEGERS = 'newday_integers';
    public const string KEEP_PREFS = 'keep_prefs';
    public const string EXACT_BUFFS = 'exact_buffs';

    /** Most choices a secured event may name, and most entries any one list of a declaration may hold. */
    public const int MAX_OPS = 8;
    public const int MAX_ENTRIES = 50;

    /** The bounds of a stored whole number the new day reads (NewDayState::integer()). */
    public const int INTEGER_MIN = -2147483648;
    public const int INTEGER_MAX = 4294967295;

    /** A setting or preference name, as the module tables store it. */
    private const string NAME = '/\A[A-Za-z0-9_]{1,50}\z/';

    /**
     * A module's secured forest event (lib/event_security.php): every action of it asks for a form and a one-use token
     * first. The key holds `ops`, the choices the event offers besides its entrance (the entrance, '' and 'search', is
     * always allowed), and `state`, true when the module answers `<module>_eventstate()` with the state each action
     * is bound to (the gold mine's). A declaration that is present but not an array still secures the event, with no
     * choices of its own: a mistake in it must never leave the event unguarded.
     *
     * @return array{ops: list<string>, state: bool}|null null when the module declares no secured event
     */
    public static function securedEvent(mixed $declared): ?array
    {
        if ($declared === null || $declared === false) { return null; }
        $given = is_array($declared) ? $declared : [];
        $ops = [];
        foreach (is_array($given['ops'] ?? null) ? $given['ops'] : [] as $op) {
            if (is_string($op) && preg_match('/\A[a-z]{1,20}\z/', $op) === 1 && $op !== 'search') { $ops[$op] = $op; }
            if (count($ops) >= self::MAX_OPS) { break; }
        }
        return ['ops' => array_values($ops), 'state' => ($given['state'] ?? false) === true];
    }

    /**
     * The choices a secured event may be asked for: its entrance, then the ones it declared.
     *
     * @param array{ops: list<string>, state: bool} $event
     * @return list<string>
     */
    public static function eventOperations(array $event): array
    {
        return ['', 'search', ...$event['ops']];
    }

    /**
     * The pairs of settings whose first must not be above its second, as declared: `pairs` of a module's
     * `setting_rules`. The names are not checked against the module's settings here (settingRules() does that).
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function settingPairs(mixed $declared): array
    {
        $pairs = [];
        foreach (is_array($declared) && is_array($declared['pairs'] ?? null) ? $declared['pairs'] : [] as $pair) {
            if (is_array($pair) && count($pair) === 2 && isset($pair[0], $pair[1]) && self::name($pair[0]) && self::name($pair[1])) {
                $pairs[] = [(string)$pair[0], (string)$pair[1]];
            }
            if (count($pairs) >= self::MAX_ENTRIES) { break; }
        }
        return $pairs;
    }

    /**
     * A module's rules between its own settings (lib/typed_editor.php), checked when the settings are saved:
     *
     * - `pairs`: [[lowest, highest], ...], the first never above the second;
     * - `minimums`: [setting => the lowest whole number it may hold];
     * - `within`: [['setting' => ..., 'low' => ..., 'high' => ..., 'when' => [setting => value]], ...], the setting kept
     *   between the settings `low` and `high`, only while the setting `when` names holds that value (optional).
     *
     * A rule that names a setting the module does not declare is left out, so a mistake never stops the editor.
     *
     * @param array<string, mixed> $schema the module's declared settings (SettingDescriptor::declare())
     * @return array{pairs: list<array{0: string, 1: string}>, minimums: array<string, int>, within: list<array{setting: string, low: string, high: string, when: array{0: string, 1: string}|null}>}
     */
    public static function settingRules(mixed $declared, array $schema): array
    {
        $known = static fn (mixed $name): bool => self::name($name) && array_key_exists((string)$name, $schema);
        $rules = ['pairs' => [], 'minimums' => [], 'within' => []];
        foreach (self::settingPairs($declared) as [$low, $high]) {
            if ($known($low) && $known($high)) { $rules['pairs'][] = [$low, $high]; }
        }
        $given = is_array($declared) ? $declared : [];
        foreach (is_array($given['minimums'] ?? null) ? $given['minimums'] : [] as $setting => $minimum) {
            if ($known($setting) && is_int($minimum) && count($rules['minimums']) < self::MAX_ENTRIES) { $rules['minimums'][(string)$setting] = $minimum; }
        }
        foreach (is_array($given['within'] ?? null) ? $given['within'] : [] as $rule) {
            if (!is_array($rule) || !$known($rule['setting'] ?? null) || !$known($rule['low'] ?? null) || !$known($rule['high'] ?? null)) { continue; }
            $when = null;
            if (isset($rule['when'])) {
                $condition = is_array($rule['when']) && count($rule['when']) === 1 ? $rule['when'] : [];
                $key = array_key_first($condition);
                if ($key === null || !$known($key) || !is_string($condition[$key])) { continue; }
                $when = [(string)$key, $condition[$key]];
            }
            $rules['within'][] = ['setting' => (string)$rule['setting'], 'low' => (string)$rule['low'], 'high' => (string)$rule['high'], 'when' => $when];
            if (count($rules['within']) >= self::MAX_ENTRIES) { break; }
        }
        return $rules;
    }

    /**
     * The stored whole numbers a module's new day reads (lib/newday_daily.php), `newday_integers`: ['prefs' => [name =>
     * [lowest, highest]], 'settings' => [name => [lowest, highest]]], names of the module's own preferences and settings.
     * The new day refuses a player whose stored value is not a whole number between its bounds. A bound that is not a
     * whole number in range is replaced by the widest one, so the value is still checked.
     *
     * @return array{prefs: array<string, array{0: int, 1: int}>, settings: array<string, array{0: int, 1: int}>}
     */
    public static function newdayIntegers(mixed $declared): array
    {
        $found = ['prefs' => [], 'settings' => []];
        foreach (array_keys($found) as $kind) {
            $names = is_array($declared) && is_array($declared[$kind] ?? null) ? $declared[$kind] : [];
            foreach ($names as $name => $bounds) {
                if (!self::name($name) || count($found[$kind]) >= self::MAX_ENTRIES) { continue; }
                $low = is_array($bounds) ? ($bounds[0] ?? null) : null;
                $high = is_array($bounds) ? ($bounds[1] ?? null) : null;
                $valid = is_int($low) && is_int($high) && $low >= self::INTEGER_MIN && $high <= self::INTEGER_MAX && $low <= $high;
                $found[$kind][(string)$name] = $valid ? [$low, $high] : [0, self::INTEGER_MAX];
            }
        }
        return $found;
    }

    /**
     * The names of the module's own preferences a game reset and an Ironman character's fall leave in place: a staff
     * permission or a player's own choice, not the character's state (`keep_prefs`). Only the module's own names count:
     * the game puts the module's name in front.
     *
     * @return list<string>
     */
    public static function keepPrefs(mixed $declared): array
    {
        $names = [];
        foreach (is_array($declared) ? $declared : [] as $name) {
            if (self::name($name)) { $names[(string)$name] = (string)$name; }
            if (count($names) >= self::MAX_ENTRIES) { break; }
        }
        return array_values($names);
    }

    /**
     * The ids of the buffs whose exact shape a module checks itself (lib/module_declarations.php,
     * resurrection_exact_buff()), `exact_buffs`: the buff list's own check accepts every buff the vocabulary allows, and
     * for a buff named here it also asks the module's `<module>_exactbuff($id, $buff)` for the buff as the module
     * writes it. The declaration only adds a check, and a module that declares an id and does not answer leaves the
     * buff refused.
     *
     * @return list<string>
     */
    public static function exactBuffs(mixed $declared): array
    {
        $ids = [];
        foreach (is_array($declared) ? $declared : [] as $id) {
            if (is_string($id) && preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $id) === 1) { $ids[$id] = $id; }
            if (count($ids) >= self::MAX_ENTRIES) { break; }
        }
        return array_values($ids);
    }

    /** Whether a value is the name of a setting or preference. */
    private static function name(mixed $name): bool
    {
        return (is_string($name) || is_int($name)) && preg_match(self::NAME, (string)$name) === 1;
    }
}
