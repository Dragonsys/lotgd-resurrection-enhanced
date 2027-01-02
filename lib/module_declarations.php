<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/../src/Game/ModuleDeclaration.php';
require_once __DIR__ . '/../src/Ui/ModuleArt.php';

/**
 * What the bundled and the third-party modules declare about themselves in `_getmoduleinfo()` (maintenance task 169,
 * issue #281). The core names no module: where it used to keep a list (the secured forest events, the settings that
 * must stay in order, the scenes and the names of the art, the numbers the new day reads, the preferences a reset
 * keeps), each module now declares its part, and these functions find it. What they return is the module's raw answer;
 * Resurrection\Game\ModuleDeclaration and Resurrection\Ui\ModuleArt check it before the game uses it.
 *
 * A module that is not installed contributes nothing. One that is installed but off contributes only where its
 * declaration can do nothing but guard, keep or clear what the module itself left (which the callers ask for with
 * $installed): a secured event stays secured, a settings form keeps its rules, a reset keeps the module's preferences and
 * empties its tables, and a fight the module left behind is cleared. Every other declaration needs the module on, with
 * its requirements met, as the module's own hooks do.
 */

/**
 * The `_getmoduleinfo()` answer of a module whose row says whether it is $active, or null: it is off (and $installed
 * is false), its requirements are not met (when it must be on), or it has no file or no such function. It loads the
 * module's file, which defines functions only, and calls nothing else of it.
 *
 * @return array<string, mixed>|null
 */
function resurrection_module_info_load(string $module, bool $active, bool $installed): ?array {
    if ((!$active && !$installed) || preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module) !== 1) return null;
    $file = __DIR__ . '/../modules/' . $module . '.php';
    if (!is_file($file)) return null;
    // The answer is the same all request, so a module is asked once.
    static $answers = [];
    if (!array_key_exists($module, $answers)) {
        require_once $file;
        $function = $module . '_getmoduleinfo';
        $answers[$module] = null;
        if (function_exists($function)) {
            tlschema('module-' . $module);
            try { $answer = $function(); } finally { tlschema(); }
            $answers[$module] = is_array($answer) ? $answer : null;
        }
    }
    $info = $answers[$module];
    if ($info === null) return null;
    if (!$installed && !module_check_requirements($info['requires'] ?? [])) return null;
    return $info;
}

/**
 * A module's `_getmoduleinfo()` answer, or null: the module is not installed, or is off (and $installed is false), or
 * resurrection_module_info_load() finds none.
 *
 * @return array<string, mixed>|null
 */
function resurrection_module_info_of(string $module, bool $installed = false): ?array {
    $rows = db_query('SELECT active FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module]);
    return is_array($rows) && $rows !== [] ? resurrection_module_info_load($module, (int)$rows[0]['active'] === 1, $installed) : null;
}

/** One module's declaration under $key of its `_getmoduleinfo()`, or null when it declares none (see resurrection_module_info_of()). */
function resurrection_module_declaration(string $module, string $key, bool $installed = false): mixed {
    return resurrection_module_info_of($module, $installed)[$key] ?? null;
}

/**
 * Every module's declaration under $key, by module name: the installed modules that are on (all of them, with $installed),
 * in module-name order, whose `_getmoduleinfo()` answer holds the key. Each module's file is loaded once, which an
 * active module's own hooks do on most pages anyway; nothing about it is stored, so a game that already has the module
 * installed needs no upgrade step to give it a declaration.
 *
 * @return array<string, mixed>
 */
function resurrection_module_declarations(string $key, bool $installed = false): array {
    $rows = db_query('SELECT modulename,active FROM ' . db_prefix('modules') . ($installed ? '' : ' WHERE active=1') . ' ORDER BY modulename');
    $found = [];
    foreach (is_array($rows) ? $rows : [] as $row) {
        $module = (string)$row['modulename'];
        $info = resurrection_module_info_load($module, (int)$row['active'] === 1, $installed);
        if ($info !== null && array_key_exists($key, $info)) $found[$module] = $info[$key];
    }
    return $found;
}

/**
 * The list of a module's `_getmoduleinfo()` keys that the modules table stores in `infokeys`, "|name|version|...|". The
 * keys the game reads as declarations (`secured_event`, `setting_rules`, `newday_integers`, `keep_prefs`, `exact_buffs`, `exact_companions`,
 * `specialty`, `reset_tables`, `fight_types`, `event_links`, `master_texts`, `upload_kinds` and `art`) are
 * left out: the game asks the module itself for them and never searches the table for them, so a game that is upgraded
 * and one that is installed fresh hold the same row, and a module that adds a declaration needs no upgrade step.
 *
 * @param array<string, mixed> $info
 */
function resurrection_module_infokeys(array $info): string {
    $declarations = [
        Resurrection\Game\ModuleDeclaration::SECURED_EVENT, Resurrection\Game\ModuleDeclaration::SETTING_RULES,
        Resurrection\Game\ModuleDeclaration::NEWDAY_INTEGERS, Resurrection\Game\ModuleDeclaration::KEEP_PREFS, Resurrection\Game\ModuleDeclaration::EXACT_BUFFS,
        Resurrection\Game\ModuleDeclaration::EXACT_COMPANIONS, Resurrection\Game\ModuleDeclaration::SPECIALTY,
        Resurrection\Game\ModuleDeclaration::RESET_TABLES, Resurrection\Game\ModuleDeclaration::FIGHT_TYPES,
        Resurrection\Game\ModuleDeclaration::EVENT_LINKS, Resurrection\Game\ModuleDeclaration::MASTER_TEXTS,
        Resurrection\Game\ModuleDeclaration::UPLOAD_KINDS, Resurrection\Ui\ModuleArt::KEY,
    ];
    return '|' . implode('|', array_keys(array_diff_key($info, array_flip($declarations)))) . '|';
}

/**
 * The installed module, on or off, that checks the exact shape of the buff $id (its `exact_buffs`), or null: the first
 * in module-name order. The answer is kept for the request and dropped when a module is installed, switched or removed
 * (resurrection_invalidate_module_runtime()). Without a database the answer is null and nothing is kept.
 */
function resurrection_exact_buff_owner(string $id): ?string {
    if (!isset($GLOBALS['resurrection_exact_buff_owners'])) {
        $owners = [];
        try {
            foreach (resurrection_module_declarations(Resurrection\Game\ModuleDeclaration::EXACT_BUFFS, true) as $module => $declared) {
                foreach (Resurrection\Game\ModuleDeclaration::exactBuffs($declared) as $buff) { $owners[$buff] ??= (string)$module; }
            }
        } catch (RuntimeException) { return null; }
        $GLOBALS['resurrection_exact_buff_owners'] = $owners;
    }
    return $GLOBALS['resurrection_exact_buff_owners'][$id] ?? null;
}

/**
 * The buff $id as the module that owns its exact shape writes it (`exact_buffs`; maintenance task 170, issue #281: the
 * core kept the exact schema of one potion's buff until then), or null when no module owns the id. The module's
 * `<module>_exactbuff($id, $buff)` is given whatever is stored under the id, and returns the checked buff, in the order
 * it stores it, or throws DomainException. A module that owns the id and does not answer refuses the buff.
 *
 * @return array<string, mixed>|null
 */
function resurrection_exact_buff(string $id, mixed $buff): ?array {
    $module = resurrection_exact_buff_owner($id);
    if ($module === null) return null;
    $function = $module . '_exactbuff';
    $checked = function_exists($function) ? $function($id, $buff) : null;
    if (!is_array($checked)) throw new DomainException('Invalid buff.');
    return $checked;
}

/**
 * A buff list with each buff a module owns replaced by that module's own reading of it (the runtime flags in the order
 * it stores them), and DomainException for one it refuses. Every other buff is left as it is: BuffState checks those.
 *
 * @param array<array-key, mixed> $buffs
 * @return array<array-key, mixed>
 */
function resurrection_exact_buffs(array $buffs): array {
    foreach ($buffs as $id => $buff) {
        $checked = is_string($id) ? resurrection_exact_buff($id, $buff) : null;
        if ($checked !== null) $buffs[$id] = $checked;
    }
    return $buffs;
}

/**
 * The installed module, on or off, that checks the exact shape of the companion $id (its `exact_companions`), or null:
 * the first in module-name order. Kept for the request and dropped with the buff owners (resurrection_invalidate_module_runtime()).
 */
function resurrection_exact_companion_owner(string $id): ?string {
    if (!isset($GLOBALS['resurrection_exact_companion_owners'])) {
        $owners = [];
        try {
            foreach (resurrection_module_declarations(Resurrection\Game\ModuleDeclaration::EXACT_COMPANIONS, true) as $module => $declared) {
                foreach (Resurrection\Game\ModuleDeclaration::exactCompanions($declared) as $companion) { $owners[$companion] ??= (string)$module; }
            }
        } catch (RuntimeException) { return null; }
        $GLOBALS['resurrection_exact_companion_owners'] = $owners;
    }
    return $GLOBALS['resurrection_exact_companion_owners'][$id] ?? null;
}

/**
 * The companion $id as the module that owns its exact shape writes it (`exact_companions`; maintenance task 171, issue
 * #281: the core kept the exact schema of the Dark Arts skeleton warrior until then), or null when no module owns the id.
 * The module's `<module>_exactcompanion($id, $companion)` is given whatever is stored under the id, and returns the
 * checked companion or throws DomainException. A module that owns the id and does not answer refuses the companion.
 *
 * @return array<string, mixed>|null
 */
function resurrection_exact_companion(string $id, mixed $companion): ?array {
    $module = resurrection_exact_companion_owner($id);
    if ($module === null) return null;
    $function = $module . '_exactcompanion';
    $checked = function_exists($function) ? $function($id, $companion) : null;
    if (!is_array($checked)) throw new DomainException('Invalid companion.');
    return $checked;
}

/**
 * The specialties the modules offer (their `specialty` declarations, maintenance task 171, issue #281), by code: the
 * module, the name and the skills of each. The active modules, or every installed one with $installed. A declaration that
 * does not pass Resurrection\Game\ModuleDeclaration::specialty() is left out; of two modules that declare one code the
 * first in module-name order has it. The game's own specialty is not here (lib/specialty_mystic.php).
 *
 * @return array<string, array{module: string, name: string, levels: array<int, string>}>
 */
function resurrection_specialty_declarations(bool $installed = false): array {
    $found = [];
    foreach (resurrection_module_declarations(Resurrection\Game\ModuleDeclaration::SPECIALTY, $installed) as $module => $declared) {
        $specialty = Resurrection\Game\ModuleDeclaration::specialty($declared);
        if ($specialty === null || isset($found[$specialty['code']])) continue;
        $found[$specialty['code']] = ['module' => (string)$module, 'name' => $specialty['name'], 'levels' => $specialty['levels']];
    }
    return $found;
}

/**
 * The words the modules that are on give the masters to a player of a race (their `master_texts` declarations, maintenance
 * task 174, issue #281: the game kept Gadriel the Elven Ranger's lines for the Elves until then), in module-name order. The
 * first entry of the first module that names the master and the race is the one the training yard uses.
 *
 * @return list<array{module: string, master: string, race: string, win: ?string, lose: ?string}>
 */
function resurrection_master_texts(): array {
    $found = [];
    foreach (resurrection_module_declarations(Resurrection\Game\ModuleDeclaration::MASTER_TEXTS) as $module => $declared) {
        foreach (Resurrection\Game\ModuleDeclaration::masterTexts($declared) as $entry) $found[] = ['module' => (string)$module] + $entry;
    }
    return $found;
}

/**
 * The kinds of picture the modules that are on let staff upload (their `upload_kinds` declarations, maintenance task 175,
 * issue #281: the game named the Villages module's two folders until then): the folder names under `assets/uploads/`, in
 * module-name order. Only a kind that passes Resurrection\Game\ModuleDeclaration::uploadKinds() for the module that declares
 * it is here, so each carries its module's own name and none is one of the game's own (creature, master, mount). The
 * answer is kept for the request and dropped when a module is installed, switched or removed
 * (resurrection_invalidate_module_runtime()). Without a database the answer is empty and nothing is kept.
 *
 * @return list<string>
 */
function resurrection_module_upload_kinds(): array {
    if (!isset($GLOBALS['resurrection_upload_kinds'])) {
        $kinds = [];
        try {
            foreach (resurrection_module_declarations(Resurrection\Game\ModuleDeclaration::UPLOAD_KINDS) as $module => $declared) {
                array_push($kinds, ...Resurrection\Game\ModuleDeclaration::uploadKinds($declared, (string)$module));
            }
        } catch (RuntimeException) { return []; }
        $GLOBALS['resurrection_upload_kinds'] = $kinds;
    }
    return $GLOBALS['resurrection_upload_kinds'];
}
