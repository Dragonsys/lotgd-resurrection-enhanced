<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/installer/bundled_modules.php';
require_once __DIR__ . '/module_compatibility.php';
require_once __DIR__ . '/module_download.php';
require_once __DIR__ . '/module_declarations.php';

/**
 * The module manager's single-module operations; "mass" applies one of them to the boxes ticked in a list. Download and
 * update (maintenance task 161) fetch a module's zip from GitHub and unpack it; they are single-module only, and run
 * nothing (lib/module_download.php).
 */
const RESURRECTION_MODULE_OPS = ['install', 'uninstall', 'activate', 'deactivate', 'reinstall', 'download', 'update'];
/** The buttons each list offers: an installed category, or the uninstalled list. */
const RESURRECTION_MODULE_CATEGORY_BUTTONS = ['activate', 'deactivate', 'reinstall', 'uninstall'];
const RESURRECTION_MODULE_UNINSTALLED_BUTTONS = ['install'];

/** A module name as the lifecycle API accepts it. */
function resurrection_module_name(mixed $module): string {
    if (!is_string($module) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module)) throw new InvalidArgumentException('Invalid module name.');
    return $module;
}

/** Only the shipped modules can be installed or run from here; archive-only files are never loaded. */
function resurrection_module_bundled(string $module): bool {
    return in_array($module, resurrection_bundled_modules(), true) && is_file('modules/' . $module . '.php');
}

/**
 * A module's install state: null when it is not installed.
 * @return array<string, mixed>|null
 */
function resurrection_module_state(string $module): ?array {
    $rows = db_query('SELECT modulename,active,version,installdate,filemoddate FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module]);
    return $rows[0] ?? null;
}

/**
 * Whether $op may run on the module in this state: a name that is neither bundled nor a compatible module whose files
 * match (resurrection_module_admitted(), maintenance task 26) is a bad request (only an installed module that is neither
 * may still be deactivated), and the wrong install state for the operation is a conflict.
 * Download and update (maintenance task 161) are for a module the compatible list offers a zip for, whatever is on disk:
 * download for one that is not installed, update for one that is. What is on disk, and the setting, are checked as they
 * run, so the page can say in words why nothing was done.
 * @param array<string, mixed>|null $state
 */
function resurrection_module_allowed(string $op, string $module, ?array $state): void {
    if ($op === 'download' || $op === 'update') {
        if (!isset(resurrection_module_download_offers()[$module])) throw new InvalidArgumentException('Not an offered module.');
        if (($op === 'download') !== ($state === null)) throw new DomainException('Module state changed.');
        return;
    }
    if (!resurrection_module_admitted($module) && ($op !== 'deactivate' || $state === null)) throw new InvalidArgumentException('Not an admitted module.');
    if (($op === 'install') !== ($state === null)) throw new DomainException('Module state changed.');
}

/**
 * The states a form was shown with.
 * @param array<string, mixed> $states
 */
function resurrection_module_context(string $op, string $target, array $states): string {
    ksort($states);
    return hash('sha256', json_encode([$op, $target, $states], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * The modules a mass form lists: an installed category's rows, or the bundled and compatible modules not installed whose
 * files are in the game folder (a compatible one only when they match).
 * @return array<string, array<string, mixed>|null>
 */
function resurrection_module_list(string $cat): array {
    $states = [];
    if ($cat !== '') {
        foreach (db_query('SELECT modulename,active,version,installdate,filemoddate FROM ' . db_prefix('modules') . ' WHERE category=?', true, [$cat]) as $row) {
            $states[$row['modulename']] = $row;
        }
    } else {
        $installed = array_column(db_query('SELECT modulename FROM ' . db_prefix('modules')), 'modulename');
        foreach ([...resurrection_bundled_modules(), ...array_keys(resurrection_compatible_modules())] as $module) {
            if (!in_array($module, $installed, true) && resurrection_module_admitted($module)) $states[$module] = null;
        }
    }
    ksort($states);
    return $states;
}

/** The single operation's confirmation page and its form; GET never changes anything. */
function resurrection_module_confirm_url(string $op, string $module, string $cat): string {
    return 'staff/modules.php?op=' . $op . '&module=' . rawurlencode($module) . '&cat=' . rawurlencode($cat);
}

/** One manager request at a time, so a form's state is checked and acted on without another request between. */
function resurrection_module_lock(): void {
    $rows = db_query('SELECT GET_LOCK(?, 10) AS held', true, ['resurrection-module-manager']);
    if ((string)($rows[0]['held'] ?? '') !== '1') throw new RuntimeException('Module manager busy.');
}

function resurrection_module_unlock(): void {
    db_query('SELECT RELEASE_LOCK(?) AS released', true, ['resurrection-module-manager']);
}

function resurrection_module_failure(Throwable $error): never {
    if ($error instanceof InvalidArgumentException) { http_response_code(400); exit('Invalid module request.'); }
    if ($error instanceof DomainException) { http_response_code(409); exit('This module changed. Reload the module manager before acting.'); }
    \Resurrection\Http\FailureLog::record($error); http_response_code(500); exit('Nothing was changed. Reload the module manager and try again.');
}

/**
 * Only the named query parameters, each a plain string.
 * @param list<string> $allowed
 */
function resurrection_module_query(array $allowed): void {
    foreach ($_GET as $key => $value) {
        if (!in_array($key, $allowed, true) || !is_string($value)) throw new InvalidArgumentException('Unexpected parameter.');
    }
}

/** The list's operations that ask first on a page from the server (maintenance task 18), as the row's own buttons do. */
const RESURRECTION_MODULE_MASS_ASKS_FIRST = ['deactivate', 'uninstall'];

/**
 * A mass request's shape: one button of the list's own, and a list of distinct module names. The third value is true
 * when the request is the answer to the question Deactivate and Uninstall ask first (its form adds `confirmed`, 1);
 * the list's own form never sends it.
 * @return array{0: string, 1: list<string>, 2: bool}
 */
function resurrection_module_mass_request(string $cat): array {
    $buttons = $cat === '' ? RESURRECTION_MODULE_UNINSTALLED_BUTTONS : RESURRECTION_MODULE_CATEGORY_BUTTONS;
    $pressed = array_values(array_intersect(array_keys($_POST), $buttons));
    if (count($pressed) !== 1 || !is_string($_POST[$pressed[0]])) throw new InvalidArgumentException('Choose one operation.');
    $fields = ['csrf_token', 'action_token', 'module', $pressed[0]];
    if (in_array($pressed[0], RESURRECTION_MODULE_MASS_ASKS_FIRST, true)) $fields[] = 'confirmed';
    if (array_diff(array_keys($_POST), $fields) !== []) throw new InvalidArgumentException('Unexpected field.');
    $confirmed = array_key_exists('confirmed', $_POST);
    if ($confirmed && ($_POST['confirmed'] ?? null) !== '1') throw new InvalidArgumentException('Unexpected field.');
    $posted = $_POST['module'] ?? [];
    if (!is_array($posted) || !array_is_list($posted)) throw new InvalidArgumentException('Invalid module list.');
    $modules = array_map('resurrection_module_name', $posted);
    if (count(array_unique($modules)) !== count($modules)) throw new InvalidArgumentException('Repeated module.');
    return [$pressed[0], $modules, $confirmed];
}

/**
 * The one-use intent of a bulk question's answer: bound to the operation, the list and the chosen modules' states as the
 * question showed them, so a module that changed since makes the answer stale (409) before anything changes.
 * @param list<string> $modules
 * @param array<string, array<string, mixed>|null> $shown
 * @return array{0: string, 1: string}
 */
function resurrection_module_mass_answer_intent(string $op, string $cat, array $modules, array $shown): array {
    return ['module-mass-' . $op . '-' . $cat, resurrection_module_context('mass-' . $op, $cat, array_intersect_key($shown, array_flip($modules)))];
}

/**
 * Every ticked box must be a module the (unchanged) list showed that the operation may run on; one that is not refuses
 * the whole request before anything changes.
 * @param list<string> $modules
 * @param array<string, array<string, mixed>|null> $shown
 */
function resurrection_module_mass_allowed(string $op, array $modules, array $shown): void {
    foreach ($modules as $module) {
        if (!array_key_exists($module, $shown)) throw new InvalidArgumentException('Module not in this list.');
        resurrection_module_allowed($op, $module, $shown[$module]);
    }
}

/**
 * Run one operation, with 1.1.2's page lines. Returns false only when an uninstall did not complete (the page says
 * what it removed); a mass request stops there. Other failures print 1.1.2's lines and the list continues, as in 1.1.2.
 */
function resurrection_module_run(string $op, string $module): bool {
    output("`2Performing `^%s`2 on `%%s`0`n", translate_inline($op), $module);
    // Maintenance task 161: a module's zip, fetched, checked and unpacked, never run. A refusal changed nothing.
    if ($op === 'download' || $op === 'update') {
        try {
            output("`^%s`n", resurrection_module_download_run($op, $module));
        } catch (\Resurrection\Update\ModuleDownloadRefusal $refusal) {
            output("`\$Module not %s: %s.`n", $op === 'update' ? 'updated' : 'downloaded', ucfirst($refusal->getMessage()));
        }
        return true;
    }
    // Maintenance task 26: a compatible module installs only as the listed version its files matched, and it must
    // declare that version. Its files were checked before it was loaded (resurrection_module_allowed()).
    if (($op === 'install' || $op === 'reinstall') && !resurrection_module_bundled($module)
        && (string)(get_module_info($module)['version'] ?? '') !== resurrection_module_compatible($module)) {
        output("`\$Module not installed: the version it declares is not the one on the compatible module list.`n");
        return true;
    }
    if ($op === 'install') {
        if (install_module($module)) {
            output("`^Module installed.  It is not yet active.`n");
            return true;
        }
        $info = get_module_info($module);
        if (!module_check_requirements($info['requires'] ?? [])) output("`\$Module could not installed -- it did not meet its prerequisites.`n");
        httpset('cat', '');
        return true;
    }
    if ($op === 'uninstall') {
        if (!injectmodule($module, true)) {
            output("Unable to inject module.  Module not uninstalled.`n");
            return true;
        }
        return uninstall_module($module);
    }
    if ($op === 'activate') {
        if (activate_module($module)) return true;
        $info = get_module_info($module);
        if (!module_check_requirements($info['requires'] ?? [])) output("`n`3Module `#%s`3 does not meet its prerequisites.`n", $module);
        return true;
    }
    if ($op === 'deactivate') {
        deactivate_module($module);
        return true;
    }
    install_module($module, true);
    return true;
}

/*
 * Maintenance task 17 (docs/MAINT17-20261203.md, "Modules"): the Modules page's words. A count names one module in the
 * singular; Deactivate and Uninstall ask first, on their confirmation page, and Uninstall's page says exactly what is
 * lost: what uninstall_module() (lib/modules.php) deletes for every module, with how many rows each holds now, and what
 * the module's own uninstall step does (each bundled module's below, read from its file).
 */

/** "1 module", "N modules". */
function resurrection_module_count(int $count): string {
    return number_format($count) . ($count === 1 ? ' module' : ' modules');
}

/**
 * What each bundled module's own uninstall step (MODULE_uninstall() in its file) changes, beyond what every uninstall
 * deletes. RecordsHelpersTest checks that every bundled module is named here, or says in its own file what its step does
 * (below).
 *
 * Human is the game's own race since maintenance task 174 (issue #281) and has no module. A race module's own step is worded from its
 * race (its spec), whoever wrote the module.
 *
 * A module that says so itself does not appear: since maintenance task 173 (issue #281) a module whose uninstall step
 * changes more than the game knows of defines `<module>_uninstalllosses()`, which returns the lines the question shows
 * (resurrection_module_own_losses()), so the game names neither Dag's bounty table nor the villages module's step.
 */
const RESURRECTION_MODULE_UNINSTALL_STEPS = [
    'cedrikspotions' => '', 'contracts' => '', 'crazyaudrey' => '', 'darkhorse' => '', 'fairy' => '', 'findgem' => '', 'findgold' => '',
    'foilwench' => '', 'game_dice' => '', 'game_fivesix' => '', 'game_stones' => '', 'glowingstream' => '', 'goldmine' => '',
    'outhouse' => '',
    'drinks' => 'drinks',
    'racedwarf' => 'race:Dwarf', 'raceelf' => 'race:Elf', 'racetroll' => 'race:Troll',
    'specialtydarkarts' => '', 'specialtythiefskills' => '',
];

/** "1 account", "5 accounts": a count with the word for it, for the lines a module says about what its uninstall step changes. */
function resurrection_module_plural(int $n, string $one, string $many): string {
    return number_format($n) . ' ' . ($n === 1 ? $one : $many);
}

/** A table's row count, or null when the table is not there (a module's own table before it is installed). */
function resurrection_module_table_count(string $table): ?int {
    $exists = db_query('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix($table)]);
    if ((int)($exists[0]['n'] ?? 0) === 0) return null;
    return (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_identifier(db_prefix($table)), true)[0]['n'] ?? 0);
}

/**
 * What a module says its own uninstall step changes (`<module>_uninstalllosses()`, maintenance task 173, issue #281), as
 * lines of plain text, or [] when the module says nothing (it is not installed, its file has no such function, or the
 * function answers anything but a list of strings). The function is the module's own, read from its file whether the
 * module is on or off, and it runs nothing but the reads it needs for its counts. Its name is made from the module's
 * name as the modules table holds it, in the shape of a module's name, never from the name the request gave.
 *
 * @return list<string>
 */
function resurrection_module_own_losses(string $module): array {
    $rows = db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module]);
    $installed = is_array($rows) && $rows !== [] ? (string)$rows[0]['modulename'] : '';
    if (preg_match('/\A[A-Za-z0-9_]{1,50}\z/D', $installed) !== 1 || resurrection_module_info_of($installed, true) === null) return [];
    $function = $installed . '_uninstalllosses';
    $lines = function_exists($function) ? $function() : [];
    if (!is_array($lines)) return [];
    return array_values(array_filter($lines, static fn (mixed $line): bool => is_string($line) && $line !== ''));
}

/**
 * The race an installed module registers (its `<module>_race()` spec, lib/race_helper.php), or null: it is not installed, has no
 * file or function, or its spec is not valid. The module's name is taken from the modules table, never from the request.
 *
 * @return array<string, mixed>|null
 */
function resurrection_module_race_spec(string $module): ?array {
    $rows = db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module]);
    $installed = is_array($rows) && $rows !== [] ? (string)$rows[0]['modulename'] : '';
    if (preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,39}\z/D', $installed) !== 1 || resurrection_module_info_of($installed, true) === null) return null;
    require_once __DIR__ . '/race_helper.php';
    return resurrection_race_spec($installed);
}

/**
 * Uninstall's question for one module, in plain words: [the question, what is deleted (lines), what its own step does
 * (lines), what stays].
 * @return array{0: string, 1: list<string>, 2: list<string>, 3: string}
 */
function resurrection_module_uninstall_losses(string $module): array {
    $count = static fn (string $sql, array $parameters = []): int => (int)(db_query($sql, true, $parameters)[0]['n'] ?? 0);
    $settings = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('module_settings') . ' WHERE modulename=?', [$module]);
    $prefs = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=?', [$module]);
    $players = $count('SELECT COUNT(DISTINCT userid) AS n FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=?', [$module]);
    $objprefs = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('module_objprefs') . ' WHERE modulename=?', [$module]);
    $hooks = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('module_hooks') . ' WHERE modulename=?', [$module])
        + $count('SELECT COUNT(*) AS n FROM ' . db_prefix('module_event_hooks') . ' WHERE modulename=?', [$module]);
    $plural = static fn (int $n, string $one, string $many): string => resurrection_module_plural($n, $one, $many);
    $deleted = [
        'Its settings: ' . $plural($settings, 'stored value', 'stored values') . '.',
        'Every player\'s preferences for it: ' . $plural($prefs, 'value', 'values') . ' for ' . $plural($players, 'account', 'accounts') . '.',
        'Its preferences on mounts, creatures and other things: ' . $plural($objprefs, 'value', 'values') . '.',
        'Its ' . $plural($hooks, 'hook', 'hooks') . ' and its entry in this list.',
    ];
    $step = RESURRECTION_MODULE_UNINSTALL_STEPS[$module] ?? '';
    // A module says what its own step changes itself (`<module>_uninstalllosses()`); the game words the steps of the two kinds
    // of module it still knows: the drinks table and the race modules' players (from their spec).
    $own = resurrection_module_own_losses($module);
    $race = $own === [] ? resurrection_module_race_spec($module) : null;
    if ($own === []) {
        if ($step === 'drinks') {
            $n = resurrection_module_table_count('drinks');
            $own[] = 'Its own uninstall step deletes the drinks table: every drink in the Drink Editor' . ($n === null ? '' : ' (' . number_format($n) . ' now)') . ', and every drink\'s preferences.';
        } elseif ($race !== null) {
            // A module that offers a race (its spec, maintenance task 174): the players of the race keep it in their account,
            // and their next new day tells them it is gone and asks them to choose another.
            $n = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE race=?', [(string)$race['name']]);
            $own[] = $plural($n, 'account is', 'accounts are') . ' ' . full_sanitize((string)$race['name']) . ' now. Without the module that race is gone from the game, and each is asked to choose another at their next new day.';
            $village = isset($race['village']) ? (string)(db_query('SELECT value FROM ' . db_prefix('module_settings') . ' WHERE modulename=? AND setting=?', true, [$module, 'villagename'])[0]['value'] ?? '') : '';
            if ($village !== '') {
                $own[] = 'Anyone in its village, ' . full_sanitize($village) . ', is moved to ' . full_sanitize((string)getsetting('villagename', LOCATION_FIELDS)) . '.';
                if (in_array('companions', (array)($race['relocate'] ?? []), true)) $own[] = 'Companions offered only in ' . full_sanitize($village) . ' are offered everywhere.';
            }
        } elseif (resurrection_module_bundled($module)) {
            $own[] = 'Its own uninstall step changes nothing else.';
        }
    }
    // A module that offers a specialty (its `specialty` declaration, maintenance task 171): the players who have it keep it.
    foreach (resurrection_specialty_declarations(true) as $code => $specialty) {
        if ($specialty['module'] !== $module) continue;
        $n = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE specialty=?', [$code]);
        $own[] = $plural($n, 'account has', 'accounts have') . ' this specialty now. They have no skills to use while the module is gone, and each is asked to choose another at their next new day.';
    }
    return ['Uninstall this module?', $deleted, $own,
        'This cannot be undone: installing it again starts it with its default settings. To take it out of the game for a while and keep all of this, deactivate it instead.'];
}

/**
 * Maintenance task 18: the question the list's bulk Deactivate and Uninstall ask first, on a page from the server, as the
 * row's own buttons do (with scripts off too). It names every chosen module and, for Uninstall, what each one loses
 * (resurrection_module_uninstall_losses()); its form sends the same fields again with `confirmed` and a one-use intent
 * bound to the modules' states (resurrection_module_mass_answer_intent()). Nothing changes until it is answered.
 * @param list<string> $modules
 * @param array<string, array<string, mixed>|null> $shown
 */
function resurrection_module_mass_question(string $op, string $cat, array $modules, array $shown, string $label): string {
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $count = count($modules);
    $names = [];
    foreach ($modules as $module) {
        $names[$module] = full_sanitize((string)(db_query('SELECT formalname FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module])[0]['formalname'] ?? $module));
    }
    $what = $count === 1 ? 'this module' : 'these ' . number_format($count) . ' modules';
    $named = static fn (string $module): string => '<strong>' . $h($names[$module]) . '</strong> (' . $h($module) . ')';
    if ($op === 'uninstall') {
        $question = 'Uninstall ' . $what . '?';
        $body = '<p>' . $h($count === 1 ? 'Uninstalling deletes, for good:' : 'Uninstalling deletes, for good, for each of them:') . '</p>';
        foreach ($modules as $module) {
            [, $deleted, $own] = resurrection_module_uninstall_losses($module);
            $body .= '<section class="rz-module-mass-item"><h3 class="rz-module-confirm-name">' . $named($module) . '</h3><ul class="rz-module-losses">'
                . implode('', array_map(static fn (string $line): string => '<li>' . $h($line) . '</li>', $deleted)) . '</ul>'
                . implode('', array_map(static fn (string $line): string => '<p>' . $h($line) . '</p>', $own)) . '</section>';
        }
        $body .= '<p>' . $h($count === 1
            ? 'This cannot be undone: installing it again starts it with its default settings. To take it out of the game for a while and keep all of this, deactivate it instead.'
            : 'This cannot be undone: installing them again starts each with its default settings. To take them out of the game for a while and keep all of this, deactivate them instead.') . '</p>';
    } else {
        $question = 'Deactivate ' . $what . '?';
        $body = '<ul class="rz-module-mass-names">' . implode('', array_map(static fn (string $module): string => '<li>' . $named($module) . '</li>', $modules)) . '</ul>'
            . '<p>' . $h($count === 1 ? 'Players stop seeing it at once: its pages, its events and its links are gone until it is activated again.'
                : 'Players stop seeing them at once: their pages, their events and their links are gone until they are activated again.') . '</p>'
            . '<p>' . $h($count === 1 ? 'Its settings and every player\'s preferences for it are kept.' : 'Their settings and every player\'s preferences for them are kept.') . '</p>';
    }
    $url = 'staff/modules.php?op=mass&cat=' . rawurlencode($cat);
    $back = 'staff/modules.php?cat=' . rawurlencode($cat);
    addnav('', $url);
    addnav('', $back);
    [$scope, $context] = resurrection_module_mass_answer_intent($op, $cat, $modules, $shown);
    $hidden = implode('', array_map(static fn (string $module): string => '<input type="hidden" name="module[]" value="' . $h($module) . '">', $modules));
    $button = ucfirst($op) . ' ' . ($count === 1 ? $names[$modules[0]] : number_format($count) . ' modules');
    return "<section class='rz-module-confirm' aria-labelledby='rz-module-confirm-title'><h2 id='rz-module-confirm-title'>" . $h($question) . '</h2>' . $body
        . "<form action='" . $h($url) . "' method='POST' class='rz-module-confirm-form'>" . resurrection_action_fields($scope, $context) . $hidden
        . '<input type="hidden" name="confirmed" value="1">'
        . "<button type='submit' class='button' name='" . $h($op) . "' value='" . $h($label) . "'>" . $h($button) . '</button> '
        . "<a class='button' href='" . $h($back) . "'>Cancel</a></form></section>";
}

/**
 * The confirmation page's question and explanation for an operation other than Uninstall.
 *
 * @return array{0: string, 1: list<string>}
 */
function resurrection_module_confirm_lines(string $op): array {
    return match ($op) {
        'deactivate' => ['Deactivate this module?', ['Players stop seeing it at once: its pages, its events and its links are gone until it is activated again.',
            'Its settings and every player\'s preferences for it are kept.']],
        'activate' => ['Activate this module?', ['Players see it at once: its pages, its events and its links.']],
        'reinstall' => ['Reinstall this module?', ['Its install step runs again and registers its hooks again. Its settings and every player\'s preferences for it are kept, and it is left inactive.']],
        'download' => ['Download this module?', ['The game fetches the module\'s zip from GitHub, checks it against the SHA-256 on the compatible module list and unpacks it into the modules folder. Nothing in it runs: the module then appears under Modules not installed, and you install it as usual.']],
        'update' => ['Update this module?', ['The game fetches the newer version\'s zip from GitHub, checks it against the SHA-256 on the compatible module list and unpacks it over the module\'s files. Nothing in it runs, and its settings and every player\'s preferences are kept. Press Reinstall afterwards to run the new version\'s install step.']],
        default => ['Install this module?', ['It is installed with its default settings and left inactive; activate it to let players see it.']],
    };
}

/**
 * The top of a module's settings page (configuration.php?op=modulesettings): whose settings these are, and for staff who
 * manage modules a link back to the module's category on Modules.
 */
function resurrection_module_settings_heading(string $module): void {
    global $session;
    $row = db_query('SELECT formalname,category FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module])[0] ?? null;
    if ($row === null) return;
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $out = '<p class="rz-admin-summary">Settings of the module ' . $h(full_sanitize((string)$row['formalname'])) . '.</p>';
    if (((int)($session['user']['superuser'] ?? 0)) & SU_MANAGE_MODULES) {
        $back = 'staff/modules.php?cat=' . rawurlencode((string)$row['category']);
        addnav('', $back);
        $out .= '<p class="rz-admin-back"><a class="button" href="' . $h($back) . '">Back to Modules</a></p>';
    }
    rawoutput($out);
}
