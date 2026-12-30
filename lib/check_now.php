<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/update_check.php';
require_once __DIR__ . '/compatible_list_update.php';
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/maintenance.php';
require_once __DIR__ . '/gamelog.php';

use Resurrection\Update\CompatibleListSource;
use Resurrection\Update\ReleaseSource;
use Resurrection\Version;

/*
 * "Check for an update now" and "Download the list now" (maintenance task 124, issue #187; docs/MAINT124-20261220.md).
 * Game Settings' Updates section has two buttons, so that an administrator need not wait for daily maintenance: the
 * game's release check (lib/update_check.php) and the compatible list's download (lib/compatible_list_update.php).
 * Each runs the very code daily maintenance runs (resurrection_update_check_run(),
 * resurrection_compatible_list_update_run()) and stores its result in the same setting (update_check_last,
 * modlist_update_last), so "Last check" and "Last download" show it and the next daily run counts a day from it. Only
 * the "is a run due?" test is skipped, and the switches ('Check for new releases once a day', 'Update the compatible
 * module list from GitHub') do not matter: a press asks once, whatever they say.
 *
 * Each button is a POST with the CSRF token and a one-use action token of its own (configuration.php, SU_EDIT_CONFIG,
 * the right to change Game Settings): a link, a reload or a replayed form does nothing. A press is refused while the
 * last run of the same check, manual or automatic, is under a minute old, while another press holds the presses' lock
 * (so two administrators cannot run one check at the same moment) and while daily maintenance holds its own lock (it
 * makes both checks itself; a press only looks at that lock and never takes it). A game whose
 * configuration cannot run the check (an address or key it refuses, a PHP without openssl or sodium) shows why where the
 * button would be. Each run is one line in the game log, in the category settings.
 */

/** Seconds after a run (manual or automatic) before the same check may be run by hand again. */
const RESURRECTION_CHECK_NOW_COOLDOWN = 60;

/**
 * The two checks: the op of the form, the scope of its action token, the label of its button, what the page calls it,
 * and the stages it can fail at, by their names for a reader.
 * @return array<string, array{op: string, scope: string, label: string, name: string, stages: array<string, string>}>
 */
function resurrection_check_now_kinds(): array {
    return [
        'update' => ['op' => 'updatecheck_now', 'scope' => 'update-check-now', 'label' => 'Check for an update now', 'name' => 'update check',
            'stages' => ['config' => 'configuration', 'connect' => 'connect', 'tls' => 'TLS', 'response' => 'response', 'version' => 'version']],
        'list' => ['op' => 'modlist_now', 'scope' => 'compatible-list-now', 'label' => 'Download the list now', 'name' => 'list download',
            'stages' => ['config' => 'configuration', 'connect' => 'connect', 'tls' => 'TLS', 'response' => 'response', 'signature' => 'signature', 'list' => 'list']],
    ];
}

/** The check an op asks for ('update' or 'list'), or null. */
function resurrection_check_now_kind(string $op): ?string {
    foreach (resurrection_check_now_kinds() as $kind => $spec) {
        if ($spec['op'] === $op) return $kind;
    }
    return null;
}

/** The context of a button's action token: the account that presses it. */
function resurrection_check_now_context(int $acctid): string {
    return 'account-' . $acctid;
}

/** The lock the presses of this database share (never daily maintenance's own, which a press only looks at). */
function resurrection_check_now_lock_name(): string {
    $rows = db_query('SELECT DATABASE() AS db', true, []);
    return 'resurrection-check-now-' . substr(hash('sha256', (string)($rows[0]['db'] ?? '')), 0, 32);
}

/**
 * The last run of a check as stored (manual or automatic), or null.
 * @return array<string, mixed>|null
 */
function resurrection_check_now_last(string $kind): ?array {
    return $kind === 'update' ? resurrection_update_check_last() : resurrection_compatible_list_update_last();
}

/**
 * Why a check cannot run at all in this game (the configuration file's address, CA file or key is refused, or a PHP
 * extension it needs is missing), in the fixed words of the refusal; null when it can.
 */
function resurrection_check_now_blocker(string $kind): ?string {
    try {
        if ($kind === 'update') ReleaseSource::current();
        else CompatibleListSource::current();
        return null;
    } catch (InvalidArgumentException $refusal) {
        return $refusal->getMessage();
    }
}

/**
 * The seconds a press must still wait, 0 when it may run: the last run is under RESURRECTION_CHECK_NOW_COOLDOWN seconds
 * old at $now (a Unix time). No run, an unreadable one, or one stamped in the future (a clock put back) never waits.
 * @param array{time: string}|null $last
 */
function resurrection_check_now_wait(?array $last, int $now): int {
    if ($last === null) return 0;
    $then = strtotime($last['time'] . ' UTC');
    if ($then === false) return 0;
    $age = $now - $then;
    return $age >= 0 && $age < RESURRECTION_CHECK_NOW_COOLDOWN ? RESURRECTION_CHECK_NOW_COOLDOWN - $age : 0;
}

/**
 * A run's result in one sentence, from the state it stored.
 * @param array<string, mixed> $state the stored last run (resurrection_update_check_last() or resurrection_compatible_list_update_last())
 */
function resurrection_check_now_result_line(string $kind, array $state, bool $automatic): string {
    $spec = resurrection_check_now_kinds()[$kind];
    if ($state['result'] !== 'ok') {
        return 'The ' . $spec['name'] . ' failed at the ' . $spec['stages'][(string)$state['stage']] . ' stage: ' . $state['reason'] . '.'
            . ($kind === 'list' ? ' The game keeps the list it had.' : '');
    }
    if ($kind === 'update') {
        $latest = (string)$state['latest'];
        $line = Version::compare($latest, Version::CURRENT) > 0
            ? 'The update check found ' . Version::NAME . ' ' . $latest . ', newer than this server (' . Version::CURRENT . ').'
            : 'The update check found ' . $latest . ' as the latest release. This server is up to date.';
        return $line . ($automatic ? '' : ' The daily check is off, so no notice is shown to staff until it is switched on (under Server and mail).');
    }
    $added = (int)$state['added'];
    return 'The list was downloaded and its signature verified. It adds ' . ($added === 0 ? 'no module version' : $added . ' module version' . ($added === 1 ? '' : 's'))
        . ' to the bundled list.' . ($automatic ? '' : ' The download is switched off, so the game keeps using the bundled list until it is switched on (under Server and mail).');
}

/**
 * What a button stores in the game log for one run: a fixed line with the result and nothing else.
 * @param array<string, mixed> $state
 */
function resurrection_check_now_log_line(string $kind, array $state): string {
    $spec = resurrection_check_now_kinds()[$kind];
    $subject = $kind === 'update' ? 'the update check' : 'the compatible module list\'s download';
    if ($state['result'] === 'ok') {
        return 'Ran ' . $subject . ' now from Game Settings: ok' . ($kind === 'update' ? ', latest release ' . $state['latest'] : ', ' . (int)$state['added'] . ' version(s) added');
    }
    return 'Ran ' . $subject . ' now from Game Settings: failed at the ' . $spec['stages'][(string)$state['stage']] . ' stage';
}

/**
 * Whether the page may offer a button: a signed-in account with a session that holds action tokens.
 */
function resurrection_check_now_offered(): bool {
    global $session;
    return is_array($_SESSION ?? null) && (int)($session['user']['acctid'] ?? 0) > 0;
}

/**
 * The button of one check, under its lines on Game Settings: a form with the CSRF token and an action token of its own,
 * and a line on what it does; or, when the game's configuration cannot run the check, the reason instead.
 */
function resurrection_check_now_render(string $kind): void {
    global $session;
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $spec = resurrection_check_now_kinds()[$kind];
    $blocker = resurrection_check_now_blocker($kind);
    if ($blocker !== null) {
        rawoutput('<p class="rz-check-now-blocked" role="status">' . $h($spec['label']) . ' is not available: the ' . $h($spec['name']) . ' cannot run in this game ('
            . $h($blocker) . ').</p>');
        return;
    }
    if (!resurrection_check_now_offered()) return;
    $url = 'staff/configuration.php?op=' . $spec['op'];
    addnav('', $url);
    $note = $kind === 'update'
        ? 'Asks for the latest release now, whatever the daily check is set to, and stores the answer as the daily check does. At most once a minute.'
        : 'Downloads the newest list now, whatever the daily download is set to, and checks its signature as the daily download does; a list that does not verify is not used. The game uses the downloaded list only while the download is on. At most once a minute.';
    rawoutput('<div class="rz-check-now"><form class="rz-inline" action="' . $h($url) . '" method="POST">'
        . resurrection_action_fields($spec['scope'], resurrection_check_now_context((int)$session['user']['acctid']))
        . '<button type="submit" class="button" aria-describedby="rz-check-now-' . $kind . '">' . $h($spec['label']) . '</button></form>'
        . '<p class="rz-check-now-note" id="rz-check-now-' . $kind . '">' . $h($note) . '</p></div>');
}

/**
 * A press of one of the two buttons (configuration.php, op updatecheck_now or modlist_now; the page checked SU_EDIT_CONFIG):
 * the CSRF and one-use action tokens, then one run under the presses' lock, unless daily maintenance is running or the
 * same check ran less than a minute ago.
 * @return array{notice: string, refused: ?string, status: int, retry: int} the line to show, a refusal's line instead,
 *   the status of the page and the seconds to wait (0 for none)
 */
function resurrection_check_now_handle(string $op): array {
    global $session;
    $kind = resurrection_check_now_kind($op);
    if ($kind === null) throw new InvalidArgumentException('Unknown check.');
    $spec = resurrection_check_now_kinds()[$kind];
    resurrection_consume_action($spec['scope'], resurrection_check_now_context((int)$session['user']['acctid']));
    $refuse = static fn (string $line, int $status, int $retry = 0): array => ['notice' => '', 'refused' => $line, 'status' => $status, 'retry' => $retry];
    $blocker = resurrection_check_now_blocker($kind);
    if ($blocker !== null) return $refuse('The ' . $spec['name'] . ' cannot run in this game: ' . $blocker . '.', 409);
    // The presses take a lock of their own, so that two administrators cannot run one check together, and never daily
    // maintenance's: a press must not make a scheduler's run report 'locked' and skip the day's work. While maintenance
    // holds its lock it makes both checks itself, so a press waits for it.
    $lock = resurrection_check_now_lock_name();
    $rows = db_query('SELECT GET_LOCK(?,0) AS acquired', true, [$lock]);
    if ((string)($rows[0]['acquired'] ?? '') !== '1') {
        return $refuse('Another administrator is running a check now. Wait a minute, then look at the last result below.', 429, 60);
    }
    try {
        $free = db_query('SELECT IS_FREE_LOCK(?) AS free', true, [resurrection_maintenance_lock_name()]);
        if ((string)($free[0]['free'] ?? '') !== '1') {
            return $refuse('Daily maintenance is running now, and it makes this check itself. Wait a minute, then look at the last result below.', 429, 60);
        }
        // What an earlier request of this page hit read is not what is stored now: read it again under the lock.
        $GLOBALS['settings'] = null;
        invalidatedatacache('game-settings');
        $wait = resurrection_check_now_wait(resurrection_check_now_last($kind), time());
        if ($wait > 0) {
            return $refuse('The ' . $spec['name'] . ' ran less than a minute ago. Wait ' . $wait . ' second' . ($wait === 1 ? '' : 's') . ', then press the button again.', 429, $wait);
        }
        $automatic = $kind === 'update' ? resurrection_update_check_enabled() : resurrection_compatible_list_update_enabled();
        try {
            if ($kind === 'update') resurrection_update_check_run(resurrection_update_check_last());
            else resurrection_compatible_list_update_run();
        } catch (Throwable $error) {
            error_log('Resurrection: the ' . $spec['name'] . ' stopped at ' . basename($error->getFile()) . ':' . $error->getLine() . '.');
            gamelog('Ran the ' . $spec['name'] . ' now from Game Settings: stopped before it finished', 'settings');
            return $refuse('The ' . $spec['name'] . ' stopped before it finished. The PHP error log says where.', 500);
        }
        $state = resurrection_check_now_last($kind);
        if ($state === null) return $refuse('The ' . $spec['name'] . ' ran, but its result could not be read.', 500);
        gamelog(resurrection_check_now_log_line($kind, $state), 'settings');
        return ['notice' => resurrection_check_now_result_line($kind, $state, $automatic), 'refused' => null, 'status' => 200, 'retry' => 0];
    } finally {
        db_query('SELECT RELEASE_LOCK(?)', false, [$lock]);
    }
}
