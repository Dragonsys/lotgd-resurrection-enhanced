<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/charcleanup.php';
require_once __DIR__ . '/maintenance.php';
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/systemmail.php';
require_once __DIR__ . '/gamelog.php';

/**
 * 1.1.2's three expiration rules as one bound condition, each only while its setting is above 0: not logged on for
 * `expireoldacct` days; level 1 with no dragon kills and not logged on for `expirenewacct` days; registered more than
 * `expiretrashacct` days ago and never logged on. Accounts with a NO_ACCOUNT_EXPIRATION flag never match.
 *
 * "Never logged on" is `laston <= regdate`. 1.1.2's create.php wrote laston one day before regdate and tested
 * `laston < regdate`; account creation now writes laston equal to regdate, which `<` never matches.
 * @return array{0: string, 1: list<int|string>}
 */
function resurrection_expire_rules(int $old, int $new, int $trash, int $now): array {
    $rules = '';
    $parameters = [NO_ACCOUNT_EXPIRATION];
    if ($old > 0) {
        $rules .= ' OR (laston < ?)';
        $parameters[] = date('Y-m-d H:i:s', strtotime("-$old days", $now));
    }
    if ($new > 0) {
        $rules .= ' OR (laston < ? AND level=1 AND dragonkills=0)';
        $parameters[] = date('Y-m-d H:i:s', strtotime("-$new days", $now));
    }
    if ($trash > 0) {
        $rules .= ' OR (regdate < ? AND laston <= regdate)';
        $parameters[] = date('Y-m-d H:i:s', strtotime("-$trash days", $now));
    }
    return ['(superuser&?)=0 AND (1=0' . $rules . ')', $parameters];
}

/**
 * The warning email's cutoff: five days before the old-account rule. 1.1.2 subtracted 5 from the setting and wrote
 * `1=0 OR (laston < cutoff) AND ...`, which SQL reads as `1=0 OR (laston < cutoff AND ...)`: accounts past the
 * cutoff when the result is above 0, and nobody otherwise.
 */
function resurrection_expire_warning_cutoff(int $old, int $now): ?string {
    $days = $old - 5;
    return $days > 0 ? date('Y-m-d H:i:s', strtotime("-$days days", $now)) : null;
}

/**
 * The warning email's text. Its address is the configured `serverurl` (resurrection_server_url()), never the request
 * (Phase 6 task 13a, F1): 1.1.2 passed getsetting() a default built from SERVER_NAME, SERVER_PORT and REQUEST_URI, so a
 * stored value went into the mail unchecked, and with no `serverurl` row the request-built default was saved as the
 * setting (from webcron.php, the scheduler's request). Without a valid serverurl the email says so, as the mail and
 * petition notices do.
 */
function resurrection_expire_warning_body(): string {
    require_once __DIR__ . '/server_url.php';
    return sprintf_translate("One or more of your characters in Legend of the Green Dragon at %s is about to expire.  If you wish to keep this character, you should log on to him or her soon!",
        resurrection_server_url() ?? translate_inline("(Server URL not set or not valid)"));
}

/**
 * Delete one selected account in its own transaction, rechecking the rules under the account lock (a player who
 * logged on since the selection is kept). Hook mail is queued and delivered only after commit.
 * @param list<int|string> $parameters
 * @return array{0: string, 1: array<string, mixed>|null} 'deleted' with the row, or 'vetoed', 'skipped', 'failed'.
 */
function resurrection_expire_account(int $id, string $rules, array $parameters): array {
    $connection = $GLOBALS['dbinfo']['connection'];
    if ($connection->inTransaction() || isset($GLOBALS['mail_notifications'])) throw new LogicException('Nested character expiration.');
    $GLOBALS['mail_notifications'] = [];
    $deleted = null;
    $connection->beginTransaction();
    try {
        $rows = db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE acctid=? AND ' . $rules . ' FOR UPDATE', true, [$id, ...$parameters]);
        if (count($rows) === 1) $deleted = resurrection_char_delete($id, CHAR_DELETE_AUTO);
        $connection->commit();
        $status = $deleted === null ? 'skipped' : 'deleted';
    } catch (ResurrectionCharacterDeletionVetoed $error) {
        resurrection_rollback_player_transaction($connection);
        $status = 'vetoed';
    } catch (Throwable $error) {
        resurrection_rollback_player_transaction($connection);
        error_log('Character expiration failed for one account; it was left unchanged.');
        $status = 'failed';
    } finally {
        $notifications = $GLOBALS['mail_notifications'];
        unset($GLOBALS['mail_notifications']);
    }
    if ($status !== 'deleted') {
        $GLOBALS['module_prefs'] = []; $GLOBALS['module_settings'] = [];
        return [$status, null];
    }
    foreach ($notifications as $notification) resurrection_systemmail_notification(...$notification);
    return [$status, $deleted];
}

/**
 * lib/expire_chars.php: at most once per 23 hours, under the maintenance lock. Each account is deleted all or
 * nothing; a vetoed or failed account is skipped and counted and the rest continue. The run is recorded in
 * `last_char_expire` only when no account failed, so failures are retried at the next maintenance run. Warning
 * emails mark `sentnotice` only when the mail transport accepted them.
 */
function resurrection_expire_characters(int $now): void {
    if (!resurrection_maintenance_lock_held()) throw new LogicException('Character expiration runs only under the maintenance lock.');
    $lastexpire = strtotime(getsetting("last_char_expire","0000-00-00 00:00:00"));
    $needtoexpire = strtotime("-23 hours", $now);
    if ($lastexpire >= $needtoexpire) return;
    $old = (int)getsetting("expireoldacct",45);
    $new = (int)getsetting("expirenewacct",10);
    $trash = (int)getsetting("expiretrashacct",1);
    [$rules, $parameters] = resurrection_expire_rules($old, $new, $trash, $now);

    $selected = db_query('SELECT login,acctid,dragonkills,level FROM ' . db_prefix('accounts') . ' WHERE ' . $rules . ' ORDER BY acctid', true, $parameters);
    $deleted = array();
    $outcomes = ['vetoed' => [], 'failed' => [], 'skipped' => []];
    foreach ($selected as $row1) {
        [$status, $row] = resurrection_expire_account((int)$row1['acctid'], $rules, $parameters);
        if ($row === null) {
            $outcomes[$status][] = $row1['login'];
            continue;
        }
        $deleted[] = [(string)$row['login'], (int)$row['dragonkills'], (int)$row['level']];
    }

    // Log which accounts were deleted, and any that were not, in plain words (maintenance task 17; 1.1.2 wrote
    // "[0] with 0 dk avg lvl [0]" lines). Lines already stored stay as they were written.
    gamelog(resurrection_expire_log_message($deleted, $outcomes), "char expiration");
    if (!$outcomes['failed']) savesetting("last_char_expire", date("Y-m-d H:i:s", $now));

    $cutoff = resurrection_expire_warning_cutoff($old, $now);
    if ($cutoff === null) return;
    // While account mail is on, only verified addresses get the warning (decision 7, F3; Phase 6 task 13c).
    require_once __DIR__ . '/account_mail.php';
    $verified = resurrection_account_mail_on() ? " AND emailverified<>'' AND LOWER(emailverified)=LOWER(emailaddress)" : '';
    $rows = db_query('SELECT acctid,emailaddress FROM ' . db_prefix('accounts') .
        " WHERE laston < ? AND emailaddress!='' AND sentnotice=0 AND (superuser&?)=0" . $verified . " ORDER BY acctid", true, [$cutoff, NO_ACCOUNT_EXPIRATION]);
    if (!$rows) return;
    $subject = translate_inline("LoGD Character Expiration");
    $body = resurrection_expire_warning_body();
    $from = getsetting("gameadminemail","postmaster@localhost.com");
    $sent = 0;
    foreach ($rows as $row) {
        if (!resurrection_send_email((string)$row['emailaddress'], $subject, $body, $from)) continue;
        db_query('UPDATE ' . db_prefix('accounts') . ' SET sentnotice=1 WHERE acctid=? AND sentnotice=0', true, [(int)$row['acctid']]);
        $sent++;
    }
    $unsent = count($rows) - $sent;
    gamelog("Sent $sent expiration warning emails." . ($unsent ? " $unsent could not be sent and will be retried." : ""), "char expiration");
}

/**
 * Character expiry's game log line, in plain words (maintenance task 17, docs/MAINT17-20261203.md): how many accounts
 * were deleted, how many of them had no dragon kill and one, with their average levels, the average dragon kills, each
 * account with its level and dragon kills, then any account a module kept, that failed or that was no longer eligible.
 * 1.1.2 wrote the same figures as "[N] with 0 dk avg lvl [L]" lines.
 *
 * @param list<array{0: string, 1: int, 2: int}> $deleted [login, dragon kills, level] of each deleted account
 * @param array<string, list<string>> $outcomes the logins kept ('vetoed'), failed ('failed') and skipped ('skipped')
 */
function resurrection_expire_log_message(array $deleted, array $outcomes): string {
    $plural = static fn (int $n, string $one, string $many): string => $n . ' ' . ($n === 1 ? $one : $many);
    $kills = static fn (int $n): string => $n === 0 ? 'no dragon kills' : $plural($n, 'dragon kill', 'dragon kills');
    if ($deleted === []) {
        $message = 'No expired account was deleted.';
    } else {
        $groups = [0 => [], 1 => []];
        $total = 0;
        foreach ($deleted as [$login, $dk, $level]) {
            if ($dk <= 1) $groups[$dk][] = $level;
            $total += $dk;
        }
        $average = static fn (array $levels): string => (string)round(array_sum($levels) / max(1, count($levels)), 2);
        $parts = [];
        if ($groups[0]) $parts[] = count($groups[0]) . ' with no dragon kills (average level ' . $average($groups[0]) . ')';
        if ($groups[1]) $parts[] = count($groups[1]) . ' with one dragon kill (average level ' . $average($groups[1]) . ')';
        $more = count($deleted) - count($groups[0]) - count($groups[1]);
        if ($more > 0) $parts[] = $more . ' with more';
        $message = 'Deleted ' . $plural(count($deleted), 'expired account', 'expired accounts') . ': ' . implode(', ', $parts) . '. '
            . 'Dragon kills per account: ' . round($total / count($deleted), 2) . ' on average.' . "\n"
            . 'Accounts: ' . implode(', ', array_map(static fn (array $a): string => $a[0] . ' (level ' . $a[2] . ', ' . $kills($a[1]) . ')', $deleted)) . '.';
    }
    $labels = ['vetoed' => 'Kept by a module', 'failed' => 'Failed and left unchanged', 'skipped' => 'No longer eligible, so not deleted'];
    foreach ($labels as $status => $label) {
        $logins = $outcomes[$status] ?? [];
        if ($logins) $message .= "\n" . $label . ': ' . $plural(count($logins), 'account', 'accounts') . ' (' . implode(', ', $logins) . ').';
    }
    return $message;
}
