<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/installer/bundled_modules.php';
// Relative, so a test server's copy of the tree can name its own list beside the real code.
require_once 'lib/compatible_modules.php';

/**
 * Maintenance task 26 (docs/MAINT26-20261207.md): a module that is not bundled may be installed when it is on the
 * compatible list (lib/compatible_modules.php, made by scripts/build-compatible-modules.py from the tested converted
 * modules of Dragonsys/lotgd-modules) and its files are exactly a listed version's. This reads the files and never loads
 * them: the version whose every listed file is in the game folder with its listed SHA-256 (CRLF read as LF), or null
 * when the module is bundled, unlisted, or no listed version matches. A list may be given (tests); the shipped one is
 * used otherwise, and its answers are kept for the request.
 * @param array<string, list<array{version: string, commit: string, files: array<string, string>}>>|null $list
 */
function resurrection_module_compatible(string $module, ?array $list = null): ?string {
    static $known = [];
    if (in_array($module, resurrection_bundled_modules(), true)) return null;
    if ($list === null && array_key_exists($module, $known)) return $known[$module];
    $found = null;
    foreach (($list ?? resurrection_compatible_modules())[$module] ?? [] as $entry) {
        $files = $entry['files'];
        if (!isset($files['modules/' . $module . '.php'])) continue;
        foreach ($files as $path => $hash) {
            if (resurrection_module_fingerprint($path) !== $hash) continue 2;
        }
        $found = $entry['version'];
        break;
    }
    if ($list === null) $known[$module] = $found;
    return $found;
}

/** A file's SHA-256 as the compatible list records it (CRLF read as LF), or null when it is not a readable file. */
function resurrection_module_fingerprint(string $path): ?string {
    if (!is_file($path) || !is_readable($path)) return null;
    $contents = file_get_contents($path);
    return $contents === false ? null : hash('sha256', str_replace("\r\n", "\n", $contents));
}

/** Whether the module manager may install and run the module: bundled, or a compatible module whose files match. */
function resurrection_module_admitted(string $module): bool {
    return (in_array($module, resurrection_bundled_modules(), true) && is_file('modules/' . $module . '.php'))
        || resurrection_module_compatible($module) !== null;
}

/**
 * Why a module file that is not bundled cannot be installed, in the module manager's words: not on the list, or on it
 * with files that are not a listed version's. Null when it can be.
 */
function resurrection_module_refusal(string $module): ?string {
    if (resurrection_module_admitted($module)) return null;
    if (!isset(resurrection_compatible_modules()[$module])) return 'Not a bundled module, and not on the compatible module list';
    $versions = array_column(resurrection_compatible_modules()[$module], 'version');
    return 'On the compatible module list, but its files are not those of the tested version (' . implode(', ', $versions) . ')';
}
