<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/../src/Version.php';
require_once __DIR__ . '/../src/Update/CompatibleListSource.php';
require_once __DIR__ . '/../src/Update/UpdateCheckFailure.php';
require_once __DIR__ . '/../src/Update/ReleaseClient.php';
require_once __DIR__ . '/module_compatibility.php';

use Resurrection\Update\CompatibleListSource;
use Resurrection\Update\ReleaseClient;
use Resurrection\Update\UpdateCheckFailure;
use Resurrection\Version;

/*
 * The compatible list's download (maintenance task 57, issue #20; docs/MAINT57-20261210.md). The game bundles
 * Dragonsys/lotgd-modules's compatible-modules.json, copied in at each release (maintenance task 53). With the Game
 * Setting "Update the compatible module list from GitHub" on (off by default), daily maintenance also downloads the
 * newest list and its signature (src/Update/CompatibleListSource.php), at most once a day, never during a page. A
 * download is used only when its Ed25519 signature verifies against the public key the game ships and the list passes
 * every rule the bundled copy must (resurrection_compatible_list_parse()). Then the versions it lists that the bundled
 * list does not are kept, and the game uses the bundled list with those added: a download can only add tested
 * versions, never take one away or change one. Any failure keeps what was kept before, and the bundled list stays in
 * use. Nothing downloaded is ever run: the list is data that names the SHA-256 of module files a host uploads.
 *
 * The download keeps two settings rows and one table row. modlist_update is '1' when the download is on (the fresh
 * install and upgrade step 0013 store '0'; no row, or anything else, means off). modlist_update_last is JSON holding the
 * run's time in UTC, its result, on a failure its stage and fixed reason, and how many versions the list adds. The table
 * row is the compatible_list table's 'extra': the versions kept, as a format 1 list, checked again each time it is read.
 * A settings row holds at most 255 characters, too few for them, so upgrade step 0013 makes the table.
 */

/** Seconds between two downloads: at most one a day. */
const RESURRECTION_COMPATIBLE_LIST_INTERVAL = 86400;
/** The most a list may be (1 MB; the list was 124 KB at maintenance task 57), and its signature. */
const RESURRECTION_COMPATIBLE_LIST_BYTES = 1048576;
const RESURRECTION_COMPATIBLE_LIST_SIGNATURE_BYTES = 1024;
/** Seconds for both downloads together. */
const RESURRECTION_COMPATIBLE_LIST_SECONDS = 20.0;
/** The content types GitHub's raw files and the tests' server answer with. */
const RESURRECTION_COMPATIBLE_LIST_TYPES = '#\A(?:text/plain|application/json|application/octet-stream)(?:[ \t]*;[ \t]*charset=(?:"utf-8"|utf-8))?\z#i';

/** A setting's stored value, or null; never getsetting(), which would store its default while a page renders. */
function resurrection_compatible_list_setting(string $name): ?string {
    global $settings;
    if (!is_array($settings)) loadsettings();
    return isset($settings[$name]) ? (string)$settings[$name] : null;
}

/** Whether the download is on: '1' only (no row reads as the default, off). */
function resurrection_compatible_list_update_enabled(): bool {
    return resurrection_compatible_list_setting('modlist_update') === '1';
}

/**
 * The last run as stored, checked again, or null when there is none or it cannot be read.
 * @return array{time: string, result: string, stage: ?string, reason: ?string, added: int}|null
 */
function resurrection_compatible_list_update_last(): ?array {
    $raw = resurrection_compatible_list_setting('modlist_update_last');
    if ($raw === null || strlen($raw) > 2048) return null;
    try { $stored = json_decode($raw, true, 4, JSON_THROW_ON_ERROR); } catch (JsonException) { return null; }
    if (!is_array($stored)) return null;
    $time = $stored['time'] ?? null;
    $result = $stored['result'] ?? null;
    $added = $stored['added'] ?? null;
    if (!is_string($time) || preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $time) !== 1 || !in_array($result, ['ok', 'failed'], true)
        || !is_int($added) || $added < 0) return null;
    $stage = $stored['stage'] ?? null;
    $reason = $stored['reason'] ?? null;
    if ($result === 'failed' && (!in_array($stage, UpdateCheckFailure::LIST_STAGES, true) || !is_string($reason) || preg_match('#\A[A-Za-z0-9][A-Za-z0-9 ,.\'()_:/-]{0,200}\z#', $reason) !== 1)) return null;
    if ($result === 'ok') { $stage = null; $reason = null; }
    return ['time' => $time, 'result' => $result, 'stage' => $stage, 'reason' => $reason, 'added' => $added];
}

/**
 * The versions the downloads added, as stored, checked again by every rule of the bundled list
 * (resurrection_compatible_list_parse(), for this game's version); [] when there are none or they cannot be used.
 * @return array<string, list<array{version: string, commit: string, min_game: string, files: array<string, string>}>>
 */
function resurrection_compatible_list_extra(): array {
    try {
        $rows = db_query('SELECT value FROM ' . db_identifier(db_prefix('compatible_list')) . ' WHERE name=?', true, ['extra']);
    } catch (Throwable) {
        return [];
    }
    return is_array($rows) && isset($rows[0]['value']) ? resurrection_compatible_list_extra_parse((string)$rows[0]['value']) : [];
}

/**
 * The kept versions' stored text, checked by every rule of the bundled list; [] when it cannot be used. They can never
 * be more than a whole list (RESURRECTION_COMPATIBLE_LIST_BYTES).
 * @return array<string, list<array{version: string, commit: string, min_game: string, files: array<string, string>}>>
 */
function resurrection_compatible_list_extra_parse(string $raw): array {
    if ($raw === '' || strlen($raw) > RESURRECTION_COMPATIBLE_LIST_BYTES) return [];
    return resurrection_compatible_list_parse($raw, Version::CURRENT) ?? [];
}

/**
 * $base with $other's versions added: for each module, each version $base does not list, unless one of its files is
 * another module's in either list. A version that both lists have stays exactly $base's. Returns the list and what was added.
 * @param array<string, list<array{version: string, commit: string, min_game: string, files: array<string, string>}>> $base
 * @param array<string, list<array{version: string, commit: string, min_game: string, files: array<string, string>}>> $other
 * @return array{0: array<string, list<array{version: string, commit: string, min_game: string, files: array<string, string>}>>, 1: array<string, list<array{version: string, commit: string, min_game: string, files: array<string, string>}>>}
 */
function resurrection_compatible_list_merge(array $base, array $other): array {
    $owners = [];
    foreach ($base as $module => $entries) {
        foreach ($entries as $entry) {
            foreach (array_keys($entry['files']) as $path) $owners[$path] = $module;
        }
    }
    $merged = $base;
    $added = [];
    foreach ($other as $module => $entries) {
        $known = array_column($base[$module] ?? [], 'version');
        foreach ($entries as $entry) {
            if (in_array($entry['version'], $known, true)) continue;
            foreach (array_keys($entry['files']) as $path) {
                if (($owners[$path] ?? $module) !== $module) continue 2;
            }
            foreach (array_keys($entry['files']) as $path) $owners[$path] = $module;
            $merged[$module][] = $entry;
            $added[$module][] = $entry;
            $known[] = $entry['version'];
        }
    }
    ksort($merged, SORT_STRING);
    ksort($added, SORT_STRING);
    return [$merged, $added];
}

/**
 * How many versions a list holds.
 * @param array<string, list<array<string, mixed>>> $list
 */
function resurrection_compatible_list_count(array $list): int {
    return array_sum(array_map('count', $list));
}

/**
 * Whether a download is due at $now (a Unix time): none yet, the last one unreadable, or a day or more ago, or a day
 * or more in the future (a clock put back).
 * @param array{time: string}|null $last
 */
function resurrection_compatible_list_update_due(?array $last, int $now): bool {
    if ($last === null) return true;
    $then = strtotime($last['time'] . ' UTC');
    if ($then === false) return true;
    return $now - $then >= RESURRECTION_COMPATIBLE_LIST_INTERVAL || $then - $now >= RESURRECTION_COMPATIBLE_LIST_INTERVAL;
}

/**
 * Daily maintenance's part (lib/maintenance.php calls it under the maintenance lock, after the update check): nothing
 * when the download is off ('off'; no connection at all) or not due ('not-due'); otherwise one run ('ok' or 'failed').
 */
function resurrection_compatible_list_update_maintenance(): string {
    if (!resurrection_compatible_list_update_enabled()) return 'off';
    if (!resurrection_compatible_list_update_due(resurrection_compatible_list_update_last(), time())) return 'not-due';
    return resurrection_compatible_list_update_run();
}

/**
 * One run, now: download the list and its signature within $seconds (RESURRECTION_COMPATIBLE_LIST_SECONDS; the tests
 * give less), check both, keep the versions it adds to the bundled list, and store the result. A failure keeps the
 * versions kept before and writes one fixed line to the PHP error log. Returns 'ok' or 'failed'.
 */
function resurrection_compatible_list_update_run(?float $seconds = null): string {
    $time = gmdate('Y-m-d H:i:s');
    $before = resurrection_compatible_list_extra();
    try {
        try {
            $source = CompatibleListSource::current();
        } catch (InvalidArgumentException $refusal) {
            throw new UpdateCheckFailure('config', $refusal->getMessage());
        }
        $deadline = microtime(true) + ($seconds ?? RESURRECTION_COMPATIBLE_LIST_SECONDS);
        $list = ReleaseClient::fetch($source->host, $source->port, $source->hostHeader(), $source->caFile, $source->path,
            'application/json, text/plain', RESURRECTION_COMPATIBLE_LIST_TYPES, $deadline, RESURRECTION_COMPATIBLE_LIST_BYTES);
        $signature = ReleaseClient::fetch($source->host, $source->port, $source->hostHeader(), $source->caFile, $source->path . '.sig',
            'text/plain', RESURRECTION_COMPATIBLE_LIST_TYPES, $deadline, RESURRECTION_COMPATIBLE_LIST_SIGNATURE_BYTES);
        if (!$source->verifies($list, $signature)) throw new UpdateCheckFailure('signature', 'the list\'s signature does not verify');
        $downloaded = resurrection_compatible_list_parse($list, Version::CURRENT);
        if ($downloaded === null) throw new UpdateCheckFailure('list', 'the list breaks a rule of the compatible list');
        [, $added] = resurrection_compatible_list_merge(resurrection_compatible_modules_bundled(), $downloaded);
        db_query('REPLACE INTO ' . db_identifier(db_prefix('compatible_list')) . ' (name,value) VALUES (?,?)', true,
            ['extra', json_encode(['format' => 1, 'modules' => (object)$added], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)]);
        $state = ['time' => $time, 'result' => 'ok', 'stage' => null, 'reason' => null, 'added' => resurrection_compatible_list_count($added)];
    } catch (UpdateCheckFailure $failure) {
        error_log('Resurrection: the compatible list\'s download failed at the ' . ($failure->stage === 'tls' ? 'TLS' : $failure->stage) . ' stage: ' . $failure->reason . '.');
        $state = ['time' => $time, 'result' => 'failed', 'stage' => $failure->stage, 'reason' => $failure->reason, 'added' => resurrection_compatible_list_count($before)];
    }
    savesetting('modlist_update_last', json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    return $state['result'];
}

/**
 * Game Settings' part of its Updates section: whether the download is on, what it asks, the last run's time and outcome
 * (on a failure its stage and fixed reason, never anything else) and how many versions it adds.
 */
function resurrection_compatible_list_status_render(): void {
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $enabled = resurrection_compatible_list_update_enabled();
    $last = resurrection_compatible_list_update_last();
    rawoutput('<dl class="rz-update-status">');
    rawoutput('<dt>Compatible module list</dt><dd>' . ($enabled
        ? 'Downloaded from GitHub. Daily maintenance fetches the newest list at most once a day; a list is used only when its signature verifies and it passes every check, and it can only add tested module versions to the one this release bundles.'
        : 'The list this release bundles. The game makes no connection for it.') . '</dd>');
    if ($enabled) {
        try {
            $source = CompatibleListSource::current();
            $asks = $source->url() . (CompatibleListSource::configured() ? ' (named in the configuration file)' : '');
        } catch (InvalidArgumentException $refusal) {
            $asks = 'nothing: ' . $refusal->getMessage();
        }
        rawoutput('<dt>Downloads</dt><dd>' . $h($asks) . '</dd>');
    }
    // Maintenance task 124: a download made by hand (Download the list now) is shown with the download off too, and says
    // that the game then keeps using the bundled list.
    if ($enabled || $last !== null) {
        $stages = ['config' => 'configuration', 'connect' => 'connect', 'tls' => 'TLS', 'response' => 'response', 'signature' => 'signature', 'list' => 'list'];
        $kept = $enabled ? '' : ' The download is off, so the game uses the bundled list alone.';
        $outcome = match (true) {
            $last === null => 'none yet',
            $last['result'] === 'ok' => $last['time'] . ' UTC: the list verified. ' . ($last['added'] === 0 ? 'It adds no version to the bundled list.' : 'It adds ' . $last['added'] . ' module version' . ($last['added'] === 1 ? '' : 's') . ' to the bundled list.') . $kept,
            !$enabled => $last['time'] . ' UTC: failed at the ' . $stages[(string)$last['stage']] . ' stage: ' . $last['reason'] . '.' . $kept,
            default => $last['time'] . ' UTC: failed at the ' . $stages[(string)$last['stage']] . ' stage: ' . $last['reason'] . '. The game uses the bundled list' . ($last['added'] > 0 ? ' and the ' . $last['added'] . ' version' . ($last['added'] === 1 ? '' : 's') . ' an earlier download added.' : '.'),
        };
        rawoutput('<dt>Last download</dt><dd>' . $h($outcome) . '</dd>');
    }
    rawoutput('</dl>');
    require_once __DIR__ . '/check_now.php';
    resurrection_check_now_render('list');
}
