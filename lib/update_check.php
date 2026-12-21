<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/../src/Version.php';
require_once __DIR__ . '/../src/Update/ReleaseSource.php';
require_once __DIR__ . '/../src/Update/UpdateCheckFailure.php';
require_once __DIR__ . '/../src/Update/ReleaseClient.php';

use Resurrection\Update\ReleaseClient;
use Resurrection\Update\ReleaseSource;
use Resurrection\Update\UpdateCheckFailure;
use Resurrection\Version;

/*
 * The update check (maintenance task 7; Jim's decision of 2026-12-01: on by default, a host can turn it off in Game
 * Settings, and it is a notice only: the game never downloads or installs anything). Once a day, daily maintenance
 * (resurrection_maintenance_run(), so cron.php and webcron.php) asks the project's GitHub releases for the latest full
 * release (src/Update/ReleaseClient.php) and keeps the answer; staff who can edit the game's settings (SU_EDIT_CONFIG, or
 * a megauser) see "Resurrection Enhanced X.Y.Z is available." at the top of Staff home (1.1.2's Grotto) and of Settings when it is
 * newer than the running version, with links to its release page and to the host guide's upgrade section at its tag.
 * Upgrading stays the host's own manual path (the host guide, section 9). No page ever connects anywhere: a page only
 * reads what the last check stored.
 *
 * Two settings rows: update_check ('1' on, the default the fresh install and upgrades/0007-update-check.php store; '0'
 * off), and update_check_last, which only a check writes: JSON with the check's time (UTC), its result ('ok' or
 * 'failed'), on a failure its stage and fixed reason, and the newest release seen with its page (kept from the last
 * check that succeeded when a later one fails). Every value read back is checked again, and escaped where it is shown.
 */

/** Seconds between two checks: at most one a day. */
const RESURRECTION_UPDATE_CHECK_INTERVAL = 86400;

/** A setting's stored value, or null; never getsetting(), which would store its default while a page renders. */
function resurrection_update_check_setting(string $name): ?string {
    global $settings;
    if (!is_array($settings)) loadsettings();
    return isset($settings[$name]) ? (string)$settings[$name] : null;
}

/** Whether the check is on: anything but '0' (no row reads as the default, on). */
function resurrection_update_check_enabled(): bool {
    return resurrection_update_check_setting('update_check') !== '0';
}

/**
 * The last check as stored, checked again, or null when there is none or it cannot be read.
 * @return array{time: string, result: string, stage: ?string, reason: ?string, latest: ?string, url: ?string}|null
 */
function resurrection_update_check_last(): ?array {
    $raw = resurrection_update_check_setting('update_check_last');
    if ($raw === null || strlen($raw) > 2048) return null;
    try { $stored = json_decode($raw, true, 4, JSON_THROW_ON_ERROR); } catch (JsonException) { return null; }
    if (!is_array($stored)) return null;
    $time = $stored['time'] ?? null;
    $result = $stored['result'] ?? null;
    if (!is_string($time) || preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $time) !== 1 || !in_array($result, ['ok', 'failed'], true)) return null;
    $stage = $stored['stage'] ?? null;
    $reason = $stored['reason'] ?? null;
    // A failure's reason is one of the check's fixed texts (src/Update/), which name no value: letters, digits, spaces and
    // a little punctuation, the configuration stage's (UPDATE_CHECK_URL must be https://HOST/...) among them.
    if ($result === 'failed' && (!in_array($stage, UpdateCheckFailure::STAGES, true) || !is_string($reason) || preg_match('#\A[A-Za-z0-9][A-Za-z0-9 ,.\'()_:/-]{0,200}\z#', $reason) !== 1)) return null;
    if ($result === 'ok') { $stage = null; $reason = null; }
    $latest = $stored['latest'] ?? null;
    $url = $stored['url'] ?? null;
    // The newest release seen: a release version and its page on GitHub, or neither.
    if (!is_string($latest) || !Version::isRelease($latest) || !is_string($url)
        || preg_match('#\Ahttps://github\.com/[A-Za-z0-9][A-Za-z0-9-]{0,38}/[A-Za-z0-9._-]{1,100}/releases/tag/v' . preg_quote($latest, '#') . '\z#', $url) !== 1) {
        $latest = null;
        $url = null;
    }
    if ($result === 'ok' && $latest === null) return null;
    return ['time' => $time, 'result' => $result, 'stage' => $stage, 'reason' => $reason, 'latest' => $latest, 'url' => $url];
}

/**
 * Whether a check is due at $now (a Unix time): none yet, the last one unreadable, or a day or more ago. A last check
 * stamped a day or more in the future (a clock put back) is due too, so a wrong clock cannot stop the checks for good.
 * @param array{time: string}|null $last
 */
function resurrection_update_check_due(?array $last, int $now): bool {
    if ($last === null) return true;
    $then = strtotime($last['time'] . ' UTC');
    if ($then === false) return true;
    return $now - $then >= RESURRECTION_UPDATE_CHECK_INTERVAL || $then - $now >= RESURRECTION_UPDATE_CHECK_INTERVAL;
}

/**
 * Daily maintenance's part (lib/maintenance.php calls it under the maintenance lock, after the day's work): nothing
 * when the check is off ('off'; no connection at all) or not due ('not-due'); otherwise one check ('ok' or 'failed').
 */
function resurrection_update_check_maintenance(): string {
    if (!resurrection_update_check_enabled()) return 'off';
    $last = resurrection_update_check_last();
    if (!resurrection_update_check_due($last, time())) return 'not-due';
    return resurrection_update_check_run($last);
}

/**
 * One check, now: ask the configured source for its latest release, within $seconds (ReleaseClient::TOTAL_SECONDS;
 * the tests give less), and store the result in update_check_last. A failure keeps the newest release the last good
 * check saw and writes one fixed line to the PHP error log. Returns 'ok' or 'failed'.
 * @param array{latest: ?string, url: ?string}|null $last
 */
function resurrection_update_check_run(?array $last, ?float $seconds = null): string {
    $time = gmdate('Y-m-d H:i:s');
    try {
        try {
            $source = ReleaseSource::current();
        } catch (InvalidArgumentException $refusal) {
            throw new UpdateCheckFailure('config', $refusal->getMessage());
        }
        $release = ReleaseClient::latest($source, microtime(true) + ($seconds ?? ReleaseClient::TOTAL_SECONDS));
        $state = ['time' => $time, 'result' => 'ok', 'stage' => null, 'reason' => null, 'latest' => $release['version'], 'url' => $release['url']];
    } catch (UpdateCheckFailure $failure) {
        error_log($failure->line());
        $state = ['time' => $time, 'result' => 'failed', 'stage' => $failure->stage, 'reason' => $failure->reason,
            'latest' => $last['latest'] ?? null, 'url' => $last['url'] ?? null];
    }
    savesetting('update_check_last', json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    return $state['result'];
}

/**
 * The newer release to tell staff about: the newest release the checks have seen, while the check is on and it is newer
 * than the running version ($running, Version::CURRENT but in the tests). Null otherwise.
 * @return array{version: string, url: string}|null
 */
function resurrection_update_check_newer(string $running = Version::CURRENT): ?array {
    if (!resurrection_update_check_enabled()) return null;
    $last = resurrection_update_check_last();
    if ($last === null || $last['latest'] === null || $last['url'] === null || Version::parse($running) === null) return null;
    return Version::compare($last['latest'], $running) > 0 ? ['version' => $last['latest'], 'url' => $last['url']] : null;
}

/** Whether the signed-in staff member sees the notice: SU_EDIT_CONFIG or a megauser. Players never do. */
function resurrection_update_check_viewer(): bool {
    global $session;
    return (((int)($session['user']['superuser'] ?? 0)) & (SU_EDIT_CONFIG | SU_MEGAUSER)) !== 0;
}

/**
 * The notice, as HTML: "Resurrection Enhanced X.Y.Z is available. This server runs A.B.C." with links to the release page and
 * to the host guide's upgrade section at that release's tag; or, with the check off, a line that says so; or '' when
 * there is nothing to say. Every value is escaped.
 */
function resurrection_update_notice_html(): string {
    require_once __DIR__ . '/source_link.php';
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if (!resurrection_update_check_enabled()) {
        return '<div class="rz-update-notice" role="status"><p>The update check is off: this server does not ask for new releases. The Settings page can turn it on (Check for new releases once a day, under Server and mail).</p></div>';
    }
    $newer = resurrection_update_check_newer();
    if ($newer === null) return '';
    $repository = substr($newer['url'], 0, (int)strpos($newer['url'], '/releases/tag/'));
    $guide = resurrection_doc_url('docs/HOST-GUIDE.md', '9-upgrade', $newer['version'], $repository);
    return '<div class="rz-update-notice" role="status"><p><strong>' . $h(Version::NAME) . ' ' . $h($newer['version']) . ' is available.</strong> This server runs '
        . $h(Version::CURRENT) . '.</p><p><a href="' . $h($newer['url']) . '">Release notes for ' . $h($newer['version']) . '</a> · <a href="'
        . $h($guide) . '">How to upgrade (the host guide, section 9, at ' . $h($newer['version']) . ')</a></p></div>';
}

/** Staff home's notice (superuser.php, 1.1.2's Grotto), at the top of the page, for the staff who may see it. */
function resurrection_update_notice_output(): void {
    if (!resurrection_update_check_viewer()) return;
    $html = resurrection_update_notice_html();
    if ($html !== '') rawoutput($html);
}

/**
 * Game Settings' Updates section (lib/game_settings.php, beside the setup checklist since Maintenance task 11): the
 * notice, whether the check is on, what it asks, and the last check's time and outcome; on a failure its stage and fixed
 * reason, never anything else.
 */
function resurrection_update_status_render(): void {
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $enabled = resurrection_update_check_enabled();
    $last = resurrection_update_check_last();
    rawoutput('<section class="rz-update" aria-labelledby="rz-update-title"><h2 id="rz-update-title">Updates</h2>');
    rawoutput(resurrection_update_notice_html());
    try {
        $source = ReleaseSource::current();
        $asks = $source->url() . (ReleaseSource::configured() ? ' (named in the configuration file)' : '');
    } catch (InvalidArgumentException $refusal) {
        $asks = 'nothing: the configuration file\'s update check settings cannot be used (' . $refusal->getMessage() . ')';
    }
    rawoutput('<dl class="rz-update-status">');
    rawoutput('<dt>Check for updates</dt><dd>' . ($enabled
        ? 'On. Daily maintenance asks for the latest release at most once a day, sending only this game\'s version (' . $h(ReleaseClient::userAgent()) . '). Nothing is ever downloaded or installed.'
        : 'Off. The game makes no connection to check for updates.') . '</dd>');
    if ($enabled) rawoutput('<dt>Asks</dt><dd>' . $h($asks) . '</dd>');
    $stages = ['config' => 'configuration', 'connect' => 'connect', 'tls' => 'TLS', 'response' => 'response', 'version' => 'version'];
    $outcome = match (true) {
        $last === null => 'none yet',
        $last['result'] === 'ok' => $last['time'] . ' UTC: the latest release is ' . $last['latest'] . (Version::compare((string)$last['latest'], Version::CURRENT) > 0 ? ', newer than this server.' : '. This server is up to date.'),
        default => $last['time'] . ' UTC: failed at the ' . $stages[(string)$last['stage']] . ' stage: ' . $last['reason'] . '.',
    };
    rawoutput('<dt>Last check</dt><dd>' . $h($outcome) . '</dd>');
    if ($last !== null && $last['result'] === 'failed' && $last['latest'] !== null) {
        rawoutput('<dt>Newest release seen</dt><dd>' . $h((string)$last['latest']) . '</dd>');
    }
    rawoutput('<dt>This server runs</dt><dd>' . $h(Version::CURRENT) . '</dd>');
    rawoutput('</dl><p>Turn the check on or off with Check for new releases once a day, under Server and mail in the settings below. Upgrading is always done by hand, as the host guide\'s section 9 describes.</p>');
    // Maintenance task 124: a button that runs the check at once, whatever the daily check is set to.
    require_once __DIR__ . '/check_now.php';
    resurrection_check_now_render('update');
    // Maintenance task 57: the compatible module list's download, turned on or off under Server and mail too.
    require_once __DIR__ . '/compatible_list_update.php';
    resurrection_compatible_list_status_render();
    rawoutput('</section>');
}
