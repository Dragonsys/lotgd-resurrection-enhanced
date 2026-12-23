<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/installer/bundled_modules.php';
/** The compatible list, relative so a test server's copy of the tree can name its own list beside the real code. */
const RESURRECTION_COMPATIBLE_LIST = 'lib/compatible-modules.json';

/**
 * Maintenance task 53 (docs/MAINT53-20261209.md): the compatible list is Dragonsys/lotgd-modules's own
 * compatible-modules.json, copied into lib/ at each release by scripts/update-compatible-modules.py (with the commit
 * it came from in lib/compatible-modules.lock). It is data, never code: it is read here, checked strictly and kept for
 * the request. A list that is missing or breaks any rule is refused whole, so no module outside the bundled ones
 * installs, and an entry whose min_game is newer than this game is left out.
 *
 * Maintenance task 57 (issue #20): with the Game Setting "Update the compatible module list from GitHub" on, the
 * versions a signed, checked download adds are used too (lib/compatible_list_update.php); the bundled list's own
 * versions are never changed or taken away. With it off, or before any download, this is the bundled list alone.
 * @return array<string, list<array{version: string, commit: string, min_game: string, files: array<string, string>}>>
 */
function resurrection_compatible_modules(): array {
    static $list = null;
    if ($list === null) {
        $list = resurrection_compatible_modules_bundled();
        // Settings are loaded by every page (common.php) and by daily maintenance; a caller without them, such as a
        // test without a database, gets the bundled list.
        if (is_array($GLOBALS['settings'] ?? null)) {
            require_once __DIR__ . '/compatible_list_update.php';
            if (resurrection_compatible_list_update_enabled()) {
                [$list] = resurrection_compatible_list_merge($list, resurrection_compatible_list_extra());
            }
        }
    }
    return $list;
}

/**
 * The list this release bundles (lib/compatible-modules.json), checked, and kept for the request; [] when it is missing
 * or breaks a rule.
 * @return array<string, list<array{version: string, commit: string, min_game: string, files: array<string, string>}>>
 */
function resurrection_compatible_modules_bundled(): array {
    static $list = null;
    if ($list === null) {
        $text = is_file(RESURRECTION_COMPATIBLE_LIST) ? file_get_contents(RESURRECTION_COMPATIBLE_LIST) : false;
        $list = $text === false ? null : resurrection_compatible_list_parse($text, \Resurrection\Version::CURRENT);
        if ($list === null) {
            error_log('Resurrection: ' . RESURRECTION_COMPATIBLE_LIST . ' is missing or malformed; only the bundled modules can be installed.');
            $list = [];
        }
    }
    return $list;
}

/**
 * A compatible list's text as the game uses it, or null when it breaks a rule of format 1:
 * {"format": 1, "modules": {"<module>": [{"version", "commit", "min_game", "files": {"<path>": "<sha-256>"}}, ...]}}.
 * A module name is a letter then letters, digits or underscores, and not a bundled module; each module has at least one
 * entry and no version twice; an entry has exactly those four keys: a version of 1 to 32 printable characters, a
 * 40-hex commit, a SemVer min_game, and the files, which include modules/<module>.php and are each modules/<module>.php,
 * modules/lib/<file>.php or modules/<module>/<path>.php, with a 64-hex lowercase SHA-256, and listed for one module
 * only. Entries whose min_game is newer than $game (SemVer precedence) are left out, and so is a module left with none.
 * @return array<string, list<array{version: string, commit: string, min_game: string, files: array<string, string>}>>|null
 */
function resurrection_compatible_list_parse(string $text, string $game): ?array {
    try {
        $data = json_decode($text, true, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return null;
    }
    if (!is_array($data) || array_keys($data) !== ['format', 'modules'] || $data['format'] !== 1 || !is_array($data['modules'])
        || ($data['modules'] !== [] && array_is_list($data['modules']))) {
        return null;
    }
    $semver = '/\A(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-[0-9A-Za-z.-]+)?\z/';
    $bundled = resurrection_bundled_modules();
    $owners = [];
    $list = [];
    foreach ($data['modules'] as $module => $entries) {
        $module = (string)$module;
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module) || in_array($module, $bundled, true)
            || !is_array($entries) || $entries === [] || !array_is_list($entries)) {
            return null;
        }
        $versions = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || array_keys($entry) !== ['version', 'commit', 'min_game', 'files']) return null;
            [$version, $commit, $minGame, $files] = array_values($entry);
            if (!is_string($version) || !preg_match('/\A[\x21-\x7e]{1,32}\z/', $version) || isset($versions[$version])
                || !is_string($commit) || !preg_match('/\A[0-9a-f]{40}\z/', $commit)
                || !is_string($minGame) || !preg_match($semver, $minGame)
                || !is_array($files) || !isset($files["modules/$module.php"]) || array_is_list($files)) {
                return null;
            }
            $versions[$version] = true;
            $quoted = preg_quote($module, '#');
            foreach ($files as $path => $hash) {
                $path = (string)$path;
                if (!preg_match('#\Amodules/(' . $quoted . '\.php|lib/[A-Za-z0-9_.-]+\.php|' . $quoted . '/[A-Za-z0-9_./-]+\.php)\z#', $path)
                    || str_contains($path, '..') || !is_string($hash) || !preg_match('/\A[0-9a-f]{64}\z/', $hash)
                    || ($owners[$path] ??= $module) !== $module) {
                    return null;
                }
            }
            if (resurrection_semver_compare($minGame, $game) <= 0) {
                $list[$module][] = ['version' => $version, 'commit' => $commit, 'min_game' => $minGame, 'files' => $files];
            }
        }
    }
    return $list;
}

/**
 * SemVer 2.0.0 precedence of two versions (MAJOR.MINOR.PATCH with an optional pre-release; build metadata is not
 * used here): -1, 0 or 1. A pre-release is lower than its release, so 1.6.0-dev is below 1.6.0.
 */
function resurrection_semver_compare(string $a, string $b): int {
    $split = static function (string $version): array {
        [$core, $pre] = array_pad(explode('-', $version, 2), 2, null);
        return [array_map('intval', explode('.', $core)), $pre === null ? null : explode('.', $pre)];
    };
    [$coreA, $preA] = $split($a);
    [$coreB, $preB] = $split($b);
    if ($coreA !== $coreB) return $coreA <=> $coreB;
    if ($preA === null || $preB === null) return ($preA === null) <=> ($preB === null);
    foreach ($preA as $i => $part) {
        if (!isset($preB[$i])) return 1;
        $numA = ctype_digit($part);
        $numB = ctype_digit($preB[$i]);
        $order = $numA && $numB ? (int)$part <=> (int)$preB[$i] : ($numA !== $numB ? ($numA ? -1 : 1) : strcmp($part, $preB[$i]) <=> 0);
        if ($order !== 0) return $order;
    }
    return count($preA) <=> count($preB);
}

/**
 * Maintenance task 26 (docs/MAINT26-20261207.md): a module that is not bundled may be installed when it is on the
 * compatible list and its files are exactly a listed version's. The list (resurrection_compatible_modules()) is
 * Dragonsys/lotgd-modules's record of its tested converted modules, copied in at each release since maintenance task
 * 53. This reads the files and never loads them. It returns the version whose every listed file is in the game folder
 * with its listed SHA-256 (CRLF read as LF), or null when the module is bundled, unlisted, or matches no listed
 * version. A list may be passed in (tests); otherwise the shipped one is used, and its answers are kept for the
 * request.
 * @param array<string, list<array{version: string, commit: string, min_game?: string, files: array<string, string>}>>|null $list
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
