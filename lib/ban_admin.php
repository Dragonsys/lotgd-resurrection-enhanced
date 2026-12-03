<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/admin_authority.php';

/**
 * 1.1.2's "Will Expire Within" spans, now one filter on the page (maintenance task 15). Any other duration, and
 * "forever" (1.1.2's "all bans"), shows All: every ban in force.
 */
const RESURRECTION_BAN_LIST_DURATIONS = ['1 week', '2 weeks', '3 weeks', '4 weeks', '2 months', '3 months', '4 months',
    '5 months', '6 months', '1 year', '2 years', '4 years'];
/** The longest timed ban saveban accepts, in days. */
const RESURRECTION_BAN_MAX_DAYS = 36500;

/** The similar-IP list's prefix for LIKE ... ESCAPE '|': a stored % or _ matches only itself. */
function resurrection_ban_like_prefix(string $prefix): string {
    return strtr($prefix, ['|' => '||', '%' => '|%', '_' => '|_']) . '%';
}

/**
 * A ban in force, by sign-in's rule (lib/checkban.php, unchanged): a permanent ban (no end date), or one whose end date
 * is today or later, so a ban holds through the whole of its end date. The Bans list, every span and Staff home's count
 * use this one rule (maintenance task 15; until then the list's 1 week view and Staff home's count disagreed about a
 * ban that ended earlier today, maintenance task 14's item 5). The bound value is today's date.
 */
const RESURRECTION_BAN_IN_FORCE = '(banexpire IS NULL OR banexpire>=?)';

/** The value RESURRECTION_BAN_IN_FORCE binds: today's date, as sign-in binds it. */
function resurrection_ban_in_force_from(int $now): string {
    return date('Y-m-d', $now);
}

/**
 * The bans list's filter: All (every ban in force, permanent ones included), or the bans in force that end within a
 * span from now (1.1.2's spans; a permanent ban ends within none). Returns the WHERE text and its bound values.
 * @return array{0: string, 1: list<string>}
 */
function resurrection_ban_list_where(string $duration, int $now): array {
    if ($duration === '' || $duration === 'forever') return [' WHERE ' . RESURRECTION_BAN_IN_FORCE, [resurrection_ban_in_force_from($now)]];
    return [' WHERE ' . RESURRECTION_BAN_IN_FORCE . ' AND banexpire IS NOT NULL AND banexpire<=?',
        [resurrection_ban_in_force_from($now), date('Y-m-d H:i:s', (int)strtotime('+' . $duration, $now))]];
}

/** When a ban stops holding: the end of its end date (sign-in's rule), or null for a permanent ban. */
function resurrection_ban_holds_until(?string $banexpire): ?int {
    if ($banexpire === null) return null;
    return (int)strtotime(date('Y-m-d', (int)strtotime($banexpire)) . ' 23:59:59');
}

/** Accounts a ban's Affects cell names before it cuts the list with a count. */
const RESURRECTION_BAN_AFFECTS_MATCH = " WHERE (? <> '' AND SUBSTRING(lastip,1,LENGTH(?))=?) OR (? <> '' AND uniqueid=?)";
const RESURRECTION_BAN_AFFECTS_SHOWN = 5;

/**
 * The accounts a ban matches, as the xml address (1.1.2's "Click to show users") and sign-in match them: an account
 * whose last IP starts with the ban's IP filter, or whose browser ID is the ban's. The first few by name, and how many
 * there are in all.
 * @return array{accounts: list<array{acctid: mixed, name: mixed}>, total: int}
 */
function resurrection_ban_affects(string $ipfilter, string $uniqueid): array {
    $bound = [$ipfilter, $ipfilter, $ipfilter, $uniqueid, $uniqueid];
    $total = (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . RESURRECTION_BAN_AFFECTS_MATCH, true, $bound)[0]['n'] ?? 0);
    $accounts = $total === 0 ? [] : db_query('SELECT acctid,name FROM ' . db_prefix('accounts') . RESURRECTION_BAN_AFFECTS_MATCH . ' ORDER BY login LIMIT ' . RESURRECTION_BAN_AFFECTS_SHOWN, true, $bound);
    return ['accounts' => array_values($accounts), 'total' => $total];
}

/** The list's "Will Expire Within" choice: a listed duration, "forever", or "" (All). */
function resurrection_ban_list_duration(mixed $duration): string {
    return is_string($duration) && ($duration === 'forever' || in_array($duration, RESURRECTION_BAN_LIST_DURATIONS, true)) ? $duration : '';
}

/** The setupban form's one-use intent. */
function resurrection_ban_fields(): string {
    return resurrection_action_fields('user-ban', 'ban');
}

/**
 * The posted ban, validated before the intent is spent. The columns bound the IP filter (15) and the ID
 * (32); 0 days is permanent; a negative or non-integer duration is refused.
 * @return array{type: string, value: string, days: int, reason: string}
 */
function resurrection_ban_posted(): array {
    $type = \Resurrection\Http\Input::choice($_POST, 'type', ['ip', 'id'], 'id');
    $value = \Resurrection\Http\Input::string($_POST, $type);
    // 1.1.2 cast the duration, so an empty field was a permanent ban (the form's confirm treats it as 0).
    $days = \Resurrection\Http\Input::string($_POST, 'duration') === '' ? 0 : \Resurrection\Http\Input::integer($_POST, 'duration');
    $reason = \Resurrection\Http\Input::string($_POST, 'reason');
    if ($days > RESURRECTION_BAN_MAX_DAYS || strlen($reason) > 255 || strlen($value) > ($type === 'ip' ? 15 : 32) || ($type === 'id' && $value === '')) {
        throw new InvalidArgumentException('Invalid ban.');
    }
    return ['type' => $type, 'value' => $value, 'days' => $days, 'reason' => $reason];
}

/**
 * saveban: a blank reason refused (the values sent come back), then 1.1.2's self-ban checks (the request IP as a
 * prefix, the lgi cookie) and texts, then the row and its debug log line in one transaction.
 * @return array{type: string, ip: string, id: string, duration: string, reason: string}|null the values sent, for the
 *     form shown again, when the ban was refused for its blank reason; null otherwise
 */
function resurrection_ban_save(): ?array {
    try { $ban = resurrection_ban_posted(); }
    catch (InvalidArgumentException $error) { resurrection_admin_failure($error, 'the ban form'); }
    // Maintenance task 15 (Jim's decision of 2026-12-03): a ban needs a reason, which its player sees on the sign-in
    // page. A blank one is refused before the intent is spent: the form comes back with the values sent and the reason
    // marked, and nothing is stored. (1.1.2's form filled in "Don't mess with me." and saved any reason, blank too.)
    if (trim($ban['reason']) === '') {
        $sent = static fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
        return ['type' => $ban['type'], 'ip' => $sent('ip'), 'id' => $sent('id'), 'duration' => $sent('duration'), 'reason' => $ban['reason']];
    }
    resurrection_consume_action('user-ban', 'ban');
    $cookie = is_string($_COOKIE['lgi'] ?? null) ? $_COOKIE['lgi'] : '';
    if ($ban['type'] === 'ip' && str_starts_with((string)($_SERVER['REMOTE_ADDR'] ?? ''), $ban['value'])) {
        output("You don't really want to ban yourself now do you??");
        output("That's your own IP address!");
        return null;
    }
    if ($ban['type'] === 'id' && $cookie === $ban['value']) {
        output("You don't really want to ban yourself now do you??");
        output("That's your own ID!");
        return null;
    }
    $expire = $ban['days'] === 0 ? null : date('Y-m-d', strtotime('+' . $ban['days'] . ' days'));
    try {
        $rows = resurrection_player_mutation(function () use ($ban, $expire) {
            global $session;
            db_query('INSERT INTO ' . db_prefix('bans') . ' (banner,' . ($ban['type'] === 'ip' ? 'ipfilter' : 'uniqueid') . ',banexpire,banreason) VALUES (?,?,?,?)', true,
                [$session['user']['name'], $ban['value'], $expire, $ban['reason']]);
            $rows = db_affected_rows();
            // 1.1.2 logged the zero date for a permanent ban.
            debuglog('entered a ban: ' . ($ban['type'] === 'ip' ? 'IP: ' : 'ID: ') . $ban['value'] . ' Ends after: ' . ($expire ?? '0000-00-00') . '  Reason: "' . $ban['reason'] . '"');
            return $rows;
        });
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the ban form'); }
    output("%s ban rows entered.`n`n", $rows);
    return null;
}
