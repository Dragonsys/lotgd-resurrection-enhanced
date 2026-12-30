<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Staff home, the dashboard (Maintenance task 14, docs/MAINT14-20261203.md; direction B's third step, mockup B's
 * index.html; docs/UI-DESIGN-SPEC.md, "Staff screens"). superuser.php shows it in place of 1.1.2's Grotto flavour text,
 * which moved with the staff chat to its own page, Staff chat (superuser.php?op=chat).
 *
 * What it shows, each part only to staff whose flags open the page it comes from (the flag that page's own
 * check_su_access() asks for):
 *
 * - the update notice, as before (lib/update_check.php: Edit Game Configurations or a megauser);
 * - four health tiles, read only from what the game stores (Edit Game Configurations, the flag of Settings, Web
 *   maintenance and Account mail): daily maintenance, account mail, the update check and sign-ups, each with its state
 *   in words, why in a line, and a link to where it is fixed;
 * - "Waiting for staff": petitions waiting and in progress (Handle Petitions), bans ending in the next 7 days (Edit
 *   Users), comments today and in how many sections (Moderate Comments), each count a link to its page; the number of
 *   accounts is on the sign-ups tile, linked to Accounts, for staff who also have Edit Users;
 * - "Recent changes": the last ten game log lines, escaped, with a link to the Game log (Edit Game Configurations).
 *
 * Every query is a read, small and indexed (the settings the page has loaded, petitions by status, bans by banexpire,
 * commentary by postdate, the game log by its key). Nothing is written: the settings are read as stored (never through
 * getsetting(), which stores a default it does not find), with the default the game's own code reads where no row is
 * stored. The page makes no outgoing connection (it only reads what daily maintenance stored) and shows no secret.
 */

require_once __DIR__ . '/configuration_descriptors.php';

/**
 * A daily maintenance run counts as late once its last attempt is older than a game day plus this margin. The game day
 * (24 hours / daysperday, 6 hours by default) is how often maintenance has new work: it runs the day's work once a game
 * day, and records every attempt. The host guide asks for cron.php every 15 minutes, but some hosting panels allow a
 * schedule no more often than hourly, and web maintenance runs as often as the host's outside scheduler asks; an hour
 * covers an hourly schedule and a run that starts late, so the tile warns only when a game day's maintenance can have
 * been missed.
 */
const RESURRECTION_STAFF_HOME_MAINTENANCE_MARGIN = 3600;

/** How many game log lines Recent changes shows. */
const RESURRECTION_STAFF_HOME_LOG_LINES = 10;

/** The days ahead "Bans ending soon" counts. */
const RESURRECTION_STAFF_HOME_BAN_DAYS = 7;

/** Whether the signed-in account has a staff flag (a flag of the page the part comes from). */
function resurrection_staff_home_can(int $flag): bool {
    global $session;
    return (((int)($session['user']['superuser'] ?? 0)) & $flag) !== 0;
}

/** A stored setting's value, or the default the game's code reads where no row is stored; never writes. */
function resurrection_staff_home_setting(string $name): string {
    global $settings;
    if (!is_array($settings)) loadsettings();
    if (isset($settings[$name])) return (string)$settings[$name];
    return (string)(resurrection_core_defaults()[$name] ?? '');
}

/** A length of time in words, to the minute below a day and to the hour above: "1 day 6 hours", "12 minutes". */
function resurrection_staff_home_duration(int $seconds): string {
    $seconds = max(0, $seconds);
    if ($seconds < 60) return 'less than a minute';
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $plural = static fn (int $n, string $unit): string => $n . ' ' . $unit . ($n === 1 ? '' : 's');
    $parts = [];
    if ($days > 0) $parts[] = $plural($days, 'day');
    if ($hours > 0) $parts[] = $plural($hours, 'hour');
    if ($minutes > 0 && $days === 0) $parts[] = $plural($minutes, 'minute');
    return implode(' ', $parts);
}

/** A count with its noun: "1 petition", "3 petitions". */
function resurrection_staff_home_count(int $count, string $one, string $many): string {
    return number_format($count) . ' ' . ($count === 1 ? $one : $many);
}

/** The real length of a game day in seconds: 24 hours / daysperday (1 to 6; anything else reads as the default, 4). */
function resurrection_staff_home_game_day(): int {
    $days = filter_var(resurrection_staff_home_setting('daysperday'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 6]]);
    return intdiv(86400, $days === false ? 4 : $days);
}

/**
 * The daily maintenance tile: when it last ran and how, from maintenance_last_run (as daily maintenance records it), checked as
 * resurrection_maintenance_last_run() checks it; it needs attention when it has never run, its last attempt failed, or
 * that attempt is older than a game day plus RESURRECTION_STAFF_HOME_MAINTENANCE_MARGIN.
 *
 * @return array{title: string, state: string, ok: string, lines: list<string>, links: list<array{0: string, 1: string}>}
 */
function resurrection_staff_home_maintenance_tile(int $now): array {
    $words = ['complete' => 'complete', 'already-complete' => 'already done for that game day',
        'locked' => 'skipped, because another run or an upgrade held the lock', 'failed' => 'failed (see the PHP error log)'];
    $paths = ['cli' => 'by the scheduler (cron.php)', 'web' => 'by web maintenance (webcron.php)'];
    $run = json_decode(resurrection_staff_home_setting('maintenance_last_run'), true);
    $run = is_array($run) && is_string($run['time'] ?? null) && isset($paths[$run['path'] ?? null]) && is_string($run['result'] ?? null)
        && isset($words[$run['result']]) ? $run : null;
    $when = $run === null ? false : strtotime($run['time'] . ' UTC');
    $day = resurrection_staff_home_game_day();
    $limit = $day + RESURRECTION_STAFF_HOME_MAINTENANCE_MARGIN;
    $web = resurrection_staff_home_setting('webcron_enabled') === '1' && strlen(resurrection_staff_home_setting('webcron_secret_hash')) === 64;
    $lines = [];
    if ($run === null || $when === false) {
        $state = 'Never run'; $ok = 'attention';
        $lines[] = 'Daily maintenance has not run yet: run cron.php on a schedule, or turn on web maintenance.';
    } else {
        $age = $now - $when;
        $last = 'Last ran ' . $run['time'] . ' UTC (' . resurrection_staff_home_duration($age) . ' ago) ' . $paths[$run['path']] . ': ' . $words[$run['result']] . '.';
        if ($run['result'] === 'failed') {
            $state = 'Failed'; $ok = 'attention';
        } elseif ($age > $limit) {
            $state = 'Late'; $ok = 'attention';
            $last .= ' That is more than a game day (' . resurrection_staff_home_duration($day) . ') and an hour ago: check its schedule.';
        } else {
            $state = 'On schedule'; $ok = 'ok';
        }
        $lines[] = $last;
    }
    $lines[] = 'Web maintenance is ' . ($web ? 'on.' : 'off.');
    return ['title' => 'Daily maintenance', 'state' => $state, 'ok' => $ok, 'lines' => $lines,
        'links' => [['Open Web maintenance', 'staff/configuration.php?op=webcron']]];
}

/**
 * The account mail tile: off, on, or not ready, with the reasons the Account mail page gives
 * (resurrection_account_mail_admin_reason()).
 *
 * @return array{title: string, state: string, ok: string, lines: list<string>, links: list<array{0: string, 1: string}>}
 */
function resurrection_staff_home_account_mail_tile(): array {
    require_once __DIR__ . '/account_mail.php';
    require_once __DIR__ . '/account_mail_admin.php';
    $switch = resurrection_account_mail_switch();
    $blockers = resurrection_account_mail_blockers();
    $reasons = array_map('resurrection_account_mail_admin_reason', $blockers);
    if ($switch && $blockers === []) {
        [$state, $ok, $lines] = ['On', 'ok', ['Password recovery and address checks by mail are offered.']];
    } elseif ($switch) {
        [$state, $ok, $lines] = ['On, but not ready', 'attention', array_merge(['It is switched on, but no account mail is sent until every condition holds:'], $reasons)];
    } elseif ($blockers === []) {
        [$state, $ok, $lines] = ['Off', 'off', ['Every condition holds: it can be turned on.']];
    } else {
        [$state, $ok, $lines] = ['Off, not ready', 'off', $reasons];
    }
    return ['title' => 'Account mail', 'state' => $state, 'ok' => $ok, 'lines' => $lines,
        'links' => [['Open Account mail', 'staff/configuration.php?op=accountmail']]];
}

/**
 * The update check tile: on or off, and its last result (lib/update_check.php), as Settings' Updates section says it.
 *
 * @return array{title: string, state: string, ok: string, lines: list<string>, links: list<array{0: string, 1: string}>}
 */
function resurrection_staff_home_update_tile(): array {
    require_once __DIR__ . '/update_check.php';
    $stages = ['config' => 'configuration', 'connect' => 'connect', 'tls' => 'TLS', 'response' => 'response', 'version' => 'version'];
    $last = resurrection_update_check_last();
    if (!resurrection_update_check_enabled()) {
        [$state, $ok, $lines] = ['Off', 'attention', ['This server does not ask for new releases, so a fix can go unnoticed.']];
    } elseif ($last === null) {
        [$state, $ok, $lines] = ['On, not yet run', 'ok', ['No check has run yet: the first comes with daily maintenance.']];
    } elseif ($last['result'] !== 'ok') {
        [$state, $ok, $lines] = ['Last check failed', 'attention', ['The check at ' . $last['time'] . ' UTC failed at the ' . $stages[(string)$last['stage']] . ' stage: ' . $last['reason'] . '.']];
    } elseif (\Resurrection\Version::compare((string)$last['latest'], \Resurrection\Version::CURRENT) > 0) {
        [$state, $ok, $lines] = [$last['latest'] . ' available', 'attention', ['The check at ' . $last['time'] . ' UTC found ' . \Resurrection\Version::NAME . ' ' . $last['latest'] . '. This server runs ' . \Resurrection\Version::CURRENT . '.']];
    } else {
        [$state, $ok, $lines] = ['Up to date', 'ok', ['The check at ' . $last['time'] . ' UTC found ' . $last['latest'] . ' the latest release. This server runs ' . \Resurrection\Version::CURRENT . '.']];
    }
    return ['title' => 'Update check', 'state' => $state, 'ok' => $ok, 'lines' => $lines,
        'links' => [['Open Updates in Settings', 'staff/configuration.php#rz-update-title']]];
}

/**
 * The sign-ups tile: open or closed (allowcreation), and the hourly limit for one address (signup_hourly). With Edit
 * Users, the number of accounts, linked to Accounts.
 *
 * @return array{title: string, state: string, ok: string, lines: list<string>, links: list<array{0: string, 1: string}>}
 */
function resurrection_staff_home_signups_tile(): array {
    $open = resurrection_staff_home_setting('allowcreation') !== '0' && resurrection_staff_home_setting('allowcreation') !== '';
    $hourly = (int)resurrection_bounded_setting('signup_hourly', resurrection_staff_home_setting('signup_hourly'));
    $lines = [$open ? 'New players can make an account.' : 'Nobody can make a new account.',
        'At most ' . resurrection_staff_home_count($hourly, 'account', 'accounts') . ' an hour from one address.'];
    $links = [['Open Sign-ups and accounts in Settings', 'staff/configuration.php#rz-group-accounts']];
    if (resurrection_staff_home_can(SU_EDIT_USERS)) {
        $rows = db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts'));
        $links[] = [resurrection_staff_home_count((int)($rows[0]['n'] ?? 0), 'account', 'accounts') . ' in all', 'staff/user.php'];
    }
    return ['title' => 'Sign-ups', 'state' => $open ? 'Open' : 'Closed', 'ok' => $open ? 'ok' : 'off', 'lines' => $lines, 'links' => $links];
}

/**
 * Waiting for staff: each count the account's flags allow, with its page.
 *
 * @return list<array{name: string, count: int, detail: string, href: string}>
 */
function resurrection_staff_home_queue(int $now): array {
    $queue = [];
    if (resurrection_staff_home_can(SU_EDIT_PETITIONS)) {
        $counts = [0 => 0, 1 => 0];
        foreach (db_query('SELECT status, COUNT(*) AS n, MIN(date) AS oldest FROM ' . db_prefix('petitions') . ' WHERE status IN (0,1) GROUP BY status') as $row) {
            $counts[(int)$row['status']] = (int)$row['n'];
            if ((int)$row['status'] === 0) $oldest = strtotime((string)$row['oldest']);
        }
        $queue[] = ['name' => 'Petitions waiting', 'count' => $counts[0], 'href' => 'staff/viewpetition.php',
            'detail' => $counts[0] > 0 && !empty($oldest) ? 'Unhandled; the oldest came in ' . resurrection_staff_home_duration($now - $oldest) . ' ago.' : 'Unhandled: none.'];
        $queue[] = ['name' => 'Petitions in progress', 'count' => $counts[1], 'href' => 'staff/viewpetition.php', 'detail' => 'Marked In progress.'];
    }
    if (resurrection_staff_home_can(SU_EDIT_USERS)) {
        // Maintenance task 15: the Bans list's rule (lib/ban_admin.php): a ban is in force through its end date, as sign-in
        // treats it, so this count is the list's 1 week view. Until then it counted from now and missed a ban that ended
        // earlier today, which the list and sign-in still held (maintenance task 14, item 5).
        require_once __DIR__ . '/ban_admin.php';
        $rows = db_query('SELECT COUNT(*) AS n, MIN(banexpire) AS soonest FROM ' . db_prefix('bans') . ' WHERE ' . RESURRECTION_BAN_IN_FORCE . ' AND banexpire IS NOT NULL AND banexpire<=?', true,
            [resurrection_ban_in_force_from($now), date('Y-m-d H:i:s', (int)strtotime('+1 week', $now))]);
        $count = (int)($rows[0]['n'] ?? 0);
        $soonest = $count > 0 ? resurrection_ban_holds_until((string)$rows[0]['soonest']) : false;
        $queue[] = ['name' => 'Bans ending in the next ' . RESURRECTION_STAFF_HOME_BAN_DAYS . ' days', 'count' => $count,
            'href' => 'staff/user.php?op=removeban&duration=1+week',
            'detail' => $soonest !== false ? 'The first ends in ' . resurrection_staff_home_duration($soonest - $now) . '.' : 'None ends this week.'];
    }
    if (resurrection_staff_home_can(SU_EDIT_COMMENTS)) {
        $rows = db_query('SELECT COUNT(*) AS n, COUNT(DISTINCT section) AS sections FROM ' . db_prefix('commentary') . ' WHERE postdate>=?', true,
            [date('Y-m-d 00:00:00', $now)]);
        $sections = (int)($rows[0]['sections'] ?? 0);
        $queue[] = ['name' => 'Comments today', 'count' => (int)($rows[0]['n'] ?? 0), 'href' => 'staff/moderate.php',
            'detail' => 'In ' . resurrection_staff_home_count($sections, 'section', 'sections') . ', since midnight server time.'];
    }
    return $queue;
}

/**
 * Recent changes: the last game log lines, newest first: [time as stored, category, message, who] with the colour codes
 * taken out, for escaping where they are shown.
 *
 * @return list<array{0: string, 1: string, 2: string, 3: string}>
 */
function resurrection_staff_home_log(): array {
    $rows = db_query('SELECT g.date, g.category, g.message, a.name FROM ' . db_prefix('gamelog') . ' g LEFT JOIN ' . db_prefix('accounts')
        . ' a ON g.who=a.acctid ORDER BY g.logid DESC LIMIT ' . RESURRECTION_STAFF_HOME_LOG_LINES);
    $lines = [];
    foreach ($rows as $row) {
        $lines[] = [(string)$row['date'], full_sanitize((string)$row['category']), full_sanitize((string)$row['message']),
            $row['name'] === null ? '' : full_sanitize((string)$row['name'])];
    }
    return $lines;
}

/**
 * Maintenance task 17: what the translator flag opens, named (task 14's item 8: a translator saw only "Nothing here for
 * your staff flags"): Untranslated texts, with how many wait in the translator's language, and the translation tool,
 * which a T link beside each text opens while T links are on; then the switch that turns them on or off.
 * @param callable(string, string): string $link
 */
function resurrection_staff_home_translator(callable $link): void {
    global $session;
    require_once __DIR__ . '/translator_switch.php';
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $language = (string)($session['user']['prefs']['language'] ?? '');
    $waiting = (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('untranslated') . ' WHERE language=?', true, [$language])[0]['n'] ?? 0);
    rawoutput('<section class="rz-staffhome-translator" aria-labelledby="rz-translator-title"><h2 id="rz-translator-title" class="rz-staffhome-head">Translation</h2>'
        . '<p>Your translator flag opens two things:</p><ul class="rz-staffhome-opens">'
        . '<li>' . $link('Untranslated texts', 'staff/untranslated.php') . ': the texts the game has shown that have no translation in your language ('
        . $h(resurrection_staff_home_count($waiting, 'text waits', 'texts wait')) . '), to translate one at a time or by namespace.</li>'
        . '<li>The translation tool: a T link beside each text on every page opens it, to translate that text where it appears. The T links show only while they are on.</li></ul>'
        . resurrection_translator_switch_form('staff/superuser.php') . '</section>');
}

/** Staff home's body, for the signed-in staff member: what their flags allow, or a line saying there is nothing. */
function resurrection_staff_home_render(?int $now = null): void {
    $now ??= time();
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $link = static function (string $label, string $href) use ($h): string {
        addnav('', explode('#', $href, 2)[0]);
        return '<a href="' . $h($href) . '">' . $h($label) . '</a>';
    };
    $config = resurrection_staff_home_can(SU_EDIT_CONFIG);
    $tiles = $config ? [resurrection_staff_home_maintenance_tile($now), resurrection_staff_home_account_mail_tile(),
        resurrection_staff_home_update_tile(), resurrection_staff_home_signups_tile()] : [];
    $queue = resurrection_staff_home_queue($now);
    $log = $config ? resurrection_staff_home_log() : [];

    // The update notice first, as before (Maintenance task 7): at the top of the page, for staff it is meant for.
    require_once __DIR__ . '/update_check.php';
    resurrection_update_notice_output();
    rawoutput('<div class="rz-staffhome"><p class="rz-staffhome-lead">What needs attention on this server.</p>');
    if ($tiles !== []) {
        rawoutput('<section class="rz-staffhome-health" aria-labelledby="rz-health-title"><h2 id="rz-health-title" class="rz-staffhome-head">Server health</h2><ul class="rz-tiles">');
        foreach ($tiles as $tile) {
            // The state is words; a tile that needs attention also says so, in words, not by its colour alone.
            rawoutput('<li class="rz-tile rz-tile-' . $tile['ok'] . '"><h3 class="rz-tile-title">' . $h($tile['title']) . '</h3>'
                . ($tile['ok'] === 'attention' ? '<p class="rz-tile-flag">Needs attention</p>' : '')
                . '<p class="rz-tile-state">' . $h($tile['state']) . '</p>'
                . implode('', array_map(static fn (string $line): string => '<p class="rz-tile-line">' . $h($line) . '</p>', $tile['lines']))
                . '<p class="rz-tile-links">' . implode(' ', array_map(static fn (array $l): string => $link($l[0], $l[1]), $tile['links'])) . '</p></li>');
        }
        rawoutput('</ul></section>');
    }
    if ($queue !== [] || $config) rawoutput('<div class="rz-staffhome-two">');
    if ($queue !== []) {
        rawoutput('<section class="rz-staffhome-queue" aria-labelledby="rz-queue-title"><h2 id="rz-queue-title" class="rz-staffhome-head">Waiting for staff</h2><ul class="rz-queue">');
        foreach ($queue as $item) {
            addnav('', $item['href']);
            rawoutput('<li><a class="rz-queue-item" href="' . $h($item['href']) . '"><span class="rz-queue-text"><span class="rz-queue-name">' . $h($item['name']) . '</span>'
                . '<span class="rz-queue-detail">' . $h($item['detail']) . '</span></span><span class="rz-queue-count">' . $h(number_format($item['count'])) . '</span></a></li>');
        }
        rawoutput('</ul></section>');
    }
    if ($config) {
        rawoutput('<section class="rz-staffhome-log" aria-labelledby="rz-log-title"><h2 id="rz-log-title" class="rz-staffhome-head">Recent changes</h2>');
        if ($log === []) rawoutput('<p class="rz-staffhome-none">The game log is empty.</p>');
        else {
            rawoutput('<ol class="rz-recent">');
            foreach ($log as [$date, $category, $message, $who]) {
                rawoutput('<li><span class="rz-recent-when">' . $h($date) . '</span> <span class="rz-recent-cat">' . $h($category) . '</span> '
                    . '<span class="rz-recent-text">' . $h($message) . '</span>' . ($who !== '' ? ' <span class="rz-recent-who">(' . $h($who) . ')</span>' : '') . '</li>');
            }
            rawoutput('</ol>');
        }
        rawoutput('<p class="rz-staffhome-more">' . $link('Open the Game log', 'staff/gamelog.php') . '</p></section>');
    }
    if ($queue !== [] || $config) rawoutput('</div>');
    $translator = resurrection_staff_home_can(SU_IS_TRANSLATOR);
    if ($translator) resurrection_staff_home_translator($link);
    if ($tiles === [] && $queue === [] && !$translator) {
        rawoutput('<p class="rz-staffhome-none">Nothing here for your staff flags: the pages this summary watches (petitions, accounts and bans, comments, and the game\'s settings) are not among the pages you can open. The navigation lists the ones you can.</p>');
    }
    rawoutput('</div>');
}
