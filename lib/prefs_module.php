<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * A module's own preferences on the Preferences page (maintenance task 25). A module declares them in
 * `_getmoduleinfo()`'s `prefs` with a name that starts `user_` (shown to every player) or `check_` (shown when the
 * `checkuserpref` hook allows it), as in 1.1.2. Since Phase 3 the page refused every posted one ("Unsupported user
 * preference descriptor"), so a module could show them and no player could save them. Now each posted value is checked
 * against the declaration the page showed, with the typed parser module settings use (`SettingDescriptor`), before
 * anything is written; a declaration with no parser is still refused.
 */
require_once __DIR__ . '/../src/Http/SettingDescriptor.php';

/**
 * A preference's declaration as 1.1.2's prefs.php read it: the form text ("Label,type,...") and the default after
 * `|`. A declaration given as an array is `sprintf()`'s arguments, the default after `|` in its first.
 * @return array{0: string, 1?: string}
 */
function resurrection_prefs_module_declaration(mixed $declared): array {
    if (is_array($declared)) {
        $parts = explode('|', (string)($declared[0] ?? ''));
        $declared[0] = $parts[0];
        $parts[0] = sprintf(...array_map('strval', array_values($declared)));
    } else {
        $parts = explode('|', (string)$declared);
    }
    $result = [(string)$parts[0]];
    if (array_key_exists(1, $parts)) $result[1] = (string)$parts[1];
    return $result;
}

/**
 * A preference as the Preferences page shows it: a `check_` one as the `checkuserpref` hook returns it, or null when
 * the hook hides it; any other as declared.
 * @return array{0: string, 1?: string|null}|null
 */
function resurrection_prefs_module_field(string $module, string $name, mixed $declared): ?array {
    $field = resurrection_prefs_module_declaration($declared);
    if (!str_starts_with($name, 'check_')) return $field;
    // 1.1.2 read the default without checking it was declared; PHP 8 warns, and the game's error handler stops the page.
    $args = modulehook('checkuserpref', ['name' => $name, 'pref' => $field[0], 'default' => $field[1] ?? null], false, $module);
    if (isset($args['allow']) && !$args['allow']) return null;
    return [(string)($args['pref'] ?? $field[0]), isset($args['default']) ? (string)$args['default'] : null];
}

/**
 * The module preferences a Preferences post would save, every one checked before anything is written. A field is
 * `module___name`; the module must be active and loadable, the name declared, `user_` or `check_`, and shown to this
 * player, and the value must fit the type the page showed. A type that is shown but never saved (`title`, `note`,
 * `viewonly`, `invisible`, `hidden`, `bitfield`, `locked`) is left out. Throws a DomainException whose code is the
 * HTTP status and whose message is the page's refusal.
 * @param array<array-key, mixed> $post
 * @return array<string, array<string, string>> module => [preference => value]
 */
function resurrection_prefs_module_patch(array $post): array {
    $patch = [];
    foreach ($post as $field => $value) {
        $field = (string)$field;
        if (!str_contains($field, '___')) continue;
        $parts = explode('___', $field);
        if (count($parts) !== 2 || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $parts[0]) ||
            !preg_match('/\A(?:user_|check_)[A-Za-z0-9_]+\z/', $parts[1])) {
            throw new DomainException('Invalid preference namespace.', 400);
        }
        [$module, $name] = $parts;
        if (!injectmodule($module, false)) throw new DomainException('Preference module unavailable.', 403);
        $info = get_module_info($module);
        if (!is_array($info['prefs'] ?? null) || !array_key_exists($name, $info['prefs'])) {
            throw new DomainException('Unknown user preference.', 400);
        }
        $shown = resurrection_prefs_module_field($module, $name, $info['prefs'][$name]);
        if ($shown === null) throw new DomainException('Preference module unavailable.', 403);
        try {
            $schema = \Resurrection\Http\SettingDescriptor::declare([$name => $shown[0] . (isset($shown[1]) ? '|' . $shown[1] : '')]);
        } catch (DomainException $error) {
            throw new DomainException('Unsupported user preference descriptor.', 400, $error);
        }
        if (!isset($schema[$name])) continue;
        try {
            $patch[$module][$name] = \Resurrection\Http\SettingDescriptor::value($schema[$name], $value);
        } catch (InvalidArgumentException $error) {
            throw new DomainException('Your preferences were not saved: a value is not valid. Nothing was changed.', 400, $error);
        }
    }
    return $patch;
}

/**
 * Saves a checked patch (resurrection_prefs_module_patch()) for the signed-in player: each value that differs from the
 * one the player has (stored, or the declared default), telling the `notifyuserprefchange` hook first, as 1.1.2 did.
 * @param array<string, array<string, string>> $patch
 */
function resurrection_prefs_module_save(array $patch): void {
    foreach ($patch as $module => $values) {
        foreach ($values as $name => $value) {
            $old = get_module_pref($name, $module);
            if ($old !== null && (string)$old === $value) continue;
            debug('Setting ' . prevent_colors(htmlspecialchars($module . '___' . $name, ENT_QUOTES, 'UTF-8')) . ' to '
                . prevent_colors(htmlspecialchars($value, ENT_QUOTES, 'UTF-8')));
            modulehook('notifyuserprefchange', ['name' => $name, 'old' => (string)($old ?? ''), 'new' => $value]);
            set_module_pref($name, $value, $module);
        }
    }
}
