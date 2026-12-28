<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/../src/Version.php';
require_once __DIR__ . '/../src/Update/CompatibleListSource.php';
require_once __DIR__ . '/../src/Update/UpdateCheckFailure.php';
require_once __DIR__ . '/../src/Update/ReleaseClient.php';
require_once __DIR__ . '/../src/Update/ModuleDownloadRefusal.php';
require_once __DIR__ . '/../src/Update/ModuleZip.php';
require_once __DIR__ . '/compatible_list_update.php';
require_once __DIR__ . '/module_compatibility.php';

use Resurrection\Update\CompatibleListSource;
use Resurrection\Update\ModuleDownloadRefusal;
use Resurrection\Update\ModuleZip;
use Resurrection\Update\ReleaseClient;
use Resurrection\Update\UpdateCheckFailure;
use Resurrection\Version;

/*
 * Downloading a module's zip from the Modules page (maintenance task 161, issue #21; docs/MAINT161-20261227.md).
 *
 * With the Game Setting "Download enhanced modules from GitHub" on (off by default; module_download is '1'), the Modules
 * page offers each module whose entry on the compatible list says "from": "enhanced" and carries a "zip" (its path in
 * Dragonsys/lotgd-modules and its SHA-256; lib/module_compatibility.php reads them). Only those. A module of the list
 * without them, converted or not, is never offered, and the page shows nothing new while the setting is off or the list
 * has no such entry.
 *
 * Pressing Download (a module that is not on disk and not installed) or Update (an installed module whose files are a
 * listed version older than the newest the list offers for this game) is a POST with the page's one-use token, for staff
 * who may manage modules, and is the only time the game connects out during a page. It
 *   1. fetches https://HOST/OWNER/REPO/<commit>/<zip path> over the update check's HTTPS client (src/Update/ReleaseClient.php:
 *      verified TLS, size and time limits), HOST and the OWNER/REPO folder being those of the compatible list's own address
 *      (src/Update/CompatibleListSource.php), so the zip is read at the entry's commit and never at a branch;
 *   2. refuses the body unless its SHA-256 is the one the list gives (hash_equals), which is the integrity check, and the
 *      list is the signed one when a host has the list's download on;
 *   3. unpacks it by the strict rules of src/Update/ModuleZip.php into the game folder (modules/ and assets/<module>/), all
 *      or nothing.
 * Nothing the zip holds is loaded or run. A new module then shows among the modules that are not installed and the
 * administrator presses Install as usual; an updated one keeps its settings and its row, and its install step runs
 * again only when the administrator presses Reinstall (the game never upgrades a module as a side effect; see
 * lib/modules.php). Every refusal is one plain sentence the administrator sees on the page.
 */

/** Seconds for the zip's download. */
const RESURRECTION_MODULE_DOWNLOAD_SECONDS = 25.0;
/** The content types GitHub's raw files and the tests' server may answer a zip with; the SHA-256 is the check, not the type. */
const RESURRECTION_MODULE_DOWNLOAD_TYPES = '#\Aapplication/(?:zip|x-zip-compressed|octet-stream)[ \t]*(?:;[^\r\n]*)?\z#i';

/** Whether the download of modules is on: '1' only (no row reads as the default, off). */
function resurrection_module_download_enabled(): bool {
    return resurrection_compatible_list_setting('module_download') === '1';
}

/** Two module versions' order, as the module manager reads them (lib/modules.php). */
function resurrection_module_download_compare(string $a, string $b): int {
    return \function_exists('module_compare_versions') ? module_compare_versions($a, $b) : version_compare($a, $b);
}

/**
 * The newest version of each module the list offers as a download: an entry that says "from": "enhanced", has a zip, and
 * whose min_game this game meets. No other entry is ever offered. The setting is not looked at here.
 * @param array<string, list<array<string, mixed>>>|null $list the list in use (resurrection_compatible_modules()) when null
 * @return array<string, array<string, mixed>> module => its entry
 */
function resurrection_module_download_offers(?array $list = null, ?string $game = null): array {
    $list ??= resurrection_compatible_modules();
    $game ??= \Resurrection\Version::CURRENT;
    $offers = [];
    foreach ($list as $module => $entries) {
        $best = null;
        foreach ($entries as $entry) {
            if (($entry['from'] ?? null) !== 'enhanced' || !isset($entry['zip']['path'], $entry['zip']['sha256'])
                || resurrection_semver_compare((string)($entry['min_game'] ?? '0.0.0'), $game) > 0) {
                continue;
            }
            if ($best === null || resurrection_module_download_compare((string)$entry['version'], (string)$best['version']) > 0) $best = $entry;
        }
        if ($best !== null) $offers[(string)$module] = $best;
    }
    ksort($offers, SORT_STRING);
    return $offers;
}

/**
 * The offers the Modules page may show now: none while the setting is off.
 * @return array<string, array<string, mixed>>
 */
function resurrection_module_download_current_offers(): array {
    return resurrection_module_download_enabled() ? resurrection_module_download_offers() : [];
}

/**
 * The offers for modules that are neither installed nor on disk: what Download may fetch.
 * @param array<string, array<string, mixed>> $offers
 * @param list<string> $installed the installed modules' names
 * @return array<string, array<string, mixed>>
 */
function resurrection_module_download_new(array $offers, array $installed, string $root = '.'): array {
    return array_filter($offers, static fn (string $module): bool => !\in_array($module, $installed, true)
        && !file_exists($root . '/modules/' . $module . '.php') && !is_link($root . '/modules/' . $module . '.php'), ARRAY_FILTER_USE_KEY);
}

/**
 * The listed version an installed module's files on disk are (every listed file there with its listed SHA-256), or null
 * when they are no listed version's. Never answered from a cache: an update changes the files within a request.
 * @param array<string, list<array<string, mixed>>> $list
 */
function resurrection_module_download_disk_version(string $module, array $list, string $root = '.'): ?string {
    return resurrection_module_compatible($module, $list, $root);
}

/**
 * The entry Update would install for a module, or null: the module's files are a listed version and the newest offer is
 * newer than it. $offers is resurrection_module_download_current_offers().
 * @param array<string, array<string, mixed>> $offers
 * @param array<string, list<array<string, mixed>>>|null $list
 * @return array<string, mixed>|null
 */
function resurrection_module_download_update(string $module, array $offers, ?array $list = null, string $root = '.'): ?array {
    if (!isset($offers[$module])) return null;
    $disk = resurrection_module_download_disk_version($module, $list ?? resurrection_compatible_modules(), $root);
    return $disk !== null && resurrection_module_download_compare((string)$offers[$module]['version'], $disk) > 0 ? $offers[$module] : null;
}

/**
 * Why a download cannot be made on this server at all, in words that follow "Downloads are not possible here:", or null:
 * PHP's zip extension is missing, the modules folder cannot be written, or the connection's address or its openssl and
 * sodium extensions cannot be used.
 */
function resurrection_module_download_blocker(string $root = '.'): ?string {
    if (!\extension_loaded('zip') || !\class_exists(\ZipArchive::class)) return 'PHP\'s zip extension is not loaded';
    if (!is_dir($root . '/modules') || !is_writable($root . '/modules')) return 'the modules folder is not writable by the web server';
    try {
        CompatibleListSource::current();
    } catch (InvalidArgumentException $refusal) {
        return $refusal->getMessage();
    }
    return null;
}

/**
 * The path a module's zip is fetched at: the list's own folder with its last folder, the branch the list is read at,
 * replaced by the entry's commit, then the zip's path. For the default address
 * (/Dragonsys/lotgd-modules/master/compatible-modules.json) that is /Dragonsys/lotgd-modules/<commit>/enhanced/<m>/<m>.zip.
 */
function resurrection_module_download_path(string $listPath, string $commit, string $zipPath): string {
    if (!preg_match('/\A[0-9a-f]{40}\z/', $commit) || !preg_match('#\Aenhanced/[A-Za-z][A-Za-z0-9_]*/[A-Za-z][A-Za-z0-9_]*\.zip\z#', $zipPath)) {
        throw new ModuleDownloadRefusal('the compatible list\'s entry for it is not usable');
    }
    $parts = explode('/', trim($listPath, '/'));
    array_pop($parts);
    array_pop($parts);
    return '/' . implode('/', [...$parts, $commit, $zipPath]);
}

/** The words for the stage a download failed at. */
function resurrection_module_download_stage(string $stage): string {
    return ['config' => 'configuration', 'tls' => 'TLS'][$stage] ?? $stage;
}

/**
 * The zip at the entry's commit, over HTTPS, within the size and time limits. Throws ModuleDownloadRefusal.
 */
function resurrection_module_download_fetch(string $commit, string $zipPath): string {
    try {
        $source = CompatibleListSource::current();
    } catch (InvalidArgumentException $refusal) {
        throw new ModuleDownloadRefusal('the download address cannot be used: ' . $refusal->getMessage());
    }
    $path = resurrection_module_download_path($source->path, $commit, $zipPath);
    try {
        return ReleaseClient::fetch($source->host, $source->port, $source->hostHeader(), $source->caFile, $path, 'application/zip, application/octet-stream',
            RESURRECTION_MODULE_DOWNLOAD_TYPES, microtime(true) + RESURRECTION_MODULE_DOWNLOAD_SECONDS, ModuleZip::ARCHIVE_BYTES, 'the response is not a zip file');
    } catch (UpdateCheckFailure $failure) {
        throw new ModuleDownloadRefusal('the download failed at the ' . resurrection_module_download_stage($failure->stage) . ' stage: ' . $failure->reason);
    }
}

/**
 * Download (a module that is not on disk) or update (an installed one) $module, now. Returns one sentence saying what was
 * done, and throws ModuleDownloadRefusal with the reason, in a sentence fragment, when nothing was changed. $fetch
 * (commit, zip path) => the zip's bytes stands in for the connection (tests); $root is the game folder; $list the list in
 * use. Nothing is run, and the module's database record is not touched.
 * @param (callable(string, string): string)|null $fetch
 * @param array<string, list<array<string, mixed>>>|null $list
 */
function resurrection_module_download_run(string $op, string $module, ?callable $fetch = null, string $root = '.', ?array $list = null): string {
    if (!in_array($op, ['download', 'update'], true) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module)) throw new InvalidArgumentException('Invalid module request.');
    if (!resurrection_module_download_enabled()) {
        throw new ModuleDownloadRefusal('downloading modules is turned off: Game Settings, "Download enhanced modules from GitHub"');
    }
    $list ??= resurrection_compatible_modules();
    $offers = resurrection_module_download_offers($list);
    $entry = $offers[$module] ?? null;
    if ($entry === null) throw new ModuleDownloadRefusal('the compatible list does not offer a download for this module');
    $present = file_exists($root . '/modules/' . $module . '.php') || is_link($root . '/modules/' . $module . '.php');
    if ($op === 'download' && $present) throw new ModuleDownloadRefusal('the module is already on disk, so it is listed under Modules not installed');
    if ($op === 'update') {
        $disk = resurrection_module_download_disk_version($module, $list, $root);
        if ($disk === null) throw new ModuleDownloadRefusal('its files on disk are not those of a version the compatible list has tested, so they are not replaced');
        if (resurrection_module_download_compare((string)$entry['version'], $disk) <= 0) throw new ModuleDownloadRefusal('it is already at version ' . $disk . ', the newest this game is offered');
    }
    if ($fetch === null) {
        // The zip extension and the folder are checked before a connection is made; a test's stand-in connects to nothing.
        $blocker = resurrection_module_download_blocker($root);
        if ($blocker !== null) throw new ModuleDownloadRefusal($blocker);
    }
    $zip = $entry['zip'];
    $bytes = $fetch !== null ? $fetch((string)$entry['commit'], (string)$zip['path']) : resurrection_module_download_fetch((string)$entry['commit'], (string)$zip['path']);
    if (!hash_equals((string)$zip['sha256'], hash('sha256', $bytes))) {
        throw new ModuleDownloadRefusal('the download\'s SHA-256 is not the one the compatible list gives, so nothing was unpacked');
    }
    $written = ModuleZip::unpack($bytes, $module, $entry['files'], $root, $op === 'update');
    $files = count($written) === 1 ? '1 file' : count($written) . ' files';
    return $op === 'update'
        ? 'Updated ' . $module . ' to version ' . $entry['version'] . ': ' . $files . ' replaced. Nothing was run.'
        : 'Downloaded ' . $module . ' version ' . $entry['version'] . ': ' . $files . ' unpacked. Nothing was run.';
}
