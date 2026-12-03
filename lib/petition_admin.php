<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/petition_status.php';
require_once __DIR__ . '/admin_table.php';

const RESURRECTION_PETITION_MAX_ID = 4294967295;
const RESURRECTION_PETITION_ZERO_DATE = '0000-00-00 00:00:00';

/** The one-use status intent is bound to the petition and the status it had when the form was shown. */
function resurrection_petition_status_fields(int $id, int $status): string {
    return resurrection_action_fields('petition-status-' . $id, $id . ':' . $status);
}

/**
 * A row's status controls (maintenance task 15), for the list and for a petition's page: a choice of the statuses,
 * named in words and showing the current one, with Set status, and Close, which asks first. Both are POST forms to the
 * same address with the same intent, bound to the petition's current status, and send the status in `setstat` as before.
 * Closed is in the choice only on a closed petition, and Close only on an open one; choosing the current status changes
 * nothing, as in 1.1.2.
 */
function resurrection_petition_status_controls(int $id, int $current): string {
    $action = 'viewpetition.php?op=setstat&id=' . $id;
    addnav('', $action);
    $fields = resurrection_petition_status_fields($id, $current);
    $field = 'petition-status-' . $id;
    $out = "<form method='POST' action='" . $action . "' class='rz-inline rz-petition-status'>" . $fields
        . "<label class='rz-sr' for='" . $field . "'>" . resurrection_admin_text(sprintf_translate('New status for petition %s', $id)) . "</label>"
        . "<select name='setstat' id='" . $field . "'>";
    foreach (resurrection_petition_status_names() as $status => $name) {
        if ($status === RESURRECTION_PETITION_CLOSED && $current !== RESURRECTION_PETITION_CLOSED) continue;
        $out .= "<option value='" . $status . "'" . ($status === $current ? " selected" : "") . ">" . resurrection_admin_text($name) . "</option>";
    }
    $out .= "</select><button type='submit' class='button'>" . resurrection_admin_text(translate_inline('Set status')) . "</button></form>";
    if ($current !== RESURRECTION_PETITION_CLOSED) {
        $out .= "<form method='POST' action='" . $action . "' class='rz-inline'>" . $fields
            . "<button type='submit' class='button' name='setstat' value='" . RESURRECTION_PETITION_CLOSED . "'"
            . resurrection_confirm_attribute(sprintf_translate('Close petition %s? Daily maintenance deletes it, with its staff notes, 7 days after it closes.', $id)) . ">"
            . resurrection_admin_text(translate_inline('Close')) . "</button></form>";
    }
    return $out;
}

/** The plain names of a petition's stored fields (1.1.2's petition form, and the note a visitor's petition carries). */
const RESURRECTION_PETITION_FIELD_NAMES = ['charname' => 'Character name', 'email' => 'Email address',
    'description' => 'Description', 'abuse' => 'Reported mail', 'unverified' => 'Sign-in'];

/**
 * A petition's stored body as its fields (maintenance task 15). The body is 1.1.2's output_array() text, kept as it is
 * stored: a line "[name] = value" starts a field, and the lines after it, up to the next such line, continue its value.
 * Text before the first field line is kept under an empty name. A player's own line in that form starts a field, as it
 * read in 1.1.2.
 * @return list<array{0: string, 1: string}> each field's stored name and its value, in stored order
 */
function resurrection_petition_fields(string $body): array {
    $fields = [];
    $name = null;
    $value = [];
    foreach (preg_split('/\r\n|\n|\r/', rtrim($body, "\r\n")) as $line) {
        if (preg_match('/\A((?:\[[^\]\r\n]*\])+) = (.*)\z/s', $line, $match)) {
            if ($name !== null || $value !== []) $fields[] = [$name ?? '', implode("\n", $value)];
            $name = substr($match[1], 1, -1);
            $value = [$match[2]];
            continue;
        }
        $value[] = $line;
    }
    if ($name !== null || $value !== []) $fields[] = [$name ?? '', implode("\n", $value)];
    return $fields;
}

/** A field's label: its plain name, or the name it was stored under (a module's field). */
function resurrection_petition_field_label(string $name): string {
    if (isset(RESURRECTION_PETITION_FIELD_NAMES[$name])) return translate_inline(RESURRECTION_PETITION_FIELD_NAMES[$name], 'petition');
    return $name === '' ? translate_inline('Text', 'petition') : $name;
}

/**
 * GET never reaches this. Invalid input is rejected before the intent is consumed; the consumed
 * intent cannot be reused after a failure, so a retry needs a freshly displayed form.
 * Setting the current status again is the historical no-op: no write, no cache invalidation.
 */
function resurrection_petition_set_status(int $id, int $target): bool {
    global $session, $dbinfo;
    $rows = db_query('SELECT status FROM ' . db_prefix('petitions') . ' WHERE petitionid=?', true, [$id]);
    if (count($rows) !== 1) throw new OutOfBoundsException('Petition not found.');
    $current = (int)$rows[0]['status'];
    resurrection_consume_action('petition-status-' . $id, $id . ':' . $current);
    if ($target === $current) return false;
    $connection = $dbinfo['connection'];
    if ($connection->inTransaction()) throw new LogicException('Nested petition status change.');
    $connection->beginTransaction();
    try {
        $locked = db_query('SELECT status FROM ' . db_prefix('petitions') . ' WHERE petitionid=? FOR UPDATE', true, [$id]);
        if (count($locked) !== 1 || (int)$locked[0]['status'] !== $current) throw new DomainException('Petition changed.');
        db_query('UPDATE ' . db_prefix('petitions') . ' SET status=?,closeuserid=?,closedate=? WHERE petitionid=?', true,
            [$target, (int)$session['user']['acctid'], date('Y-m-d H:i:s'), $id]);
        $connection->commit();
    } catch (Throwable $error) {
        resurrection_rollback_player_transaction($connection);
        throw $error;
    }
    // The counter cache is invalidated only for a committed change.
    invalidatedatacache('petition_counts');
    return true;
}

/**
 * Historical retention: closed petitions are deleted once closed for 7 days. Each petition's
 * pet-<id> commentary is deleted with it, as 1.1.2's disabled manual delete did. All or nothing;
 * repeating it removes nothing new.
 * @return int Petitions removed.
 */
function resurrection_petition_cleanup(): int {
    global $dbinfo;
    $connection = $dbinfo['connection'];
    if ($connection->inTransaction()) throw new LogicException('Nested petition cleanup.');
    $connection->beginTransaction();
    try {
        $rows = db_query('SELECT petitionid FROM ' . db_prefix('petitions') . ' WHERE status=2 AND closedate<? ORDER BY petitionid FOR UPDATE', true,
            [date('Y-m-d H:i:s', strtotime('-7 days'))]);
        $ids = array_map(static fn($row) => (int)$row['petitionid'], $rows);
        foreach ($ids as $id) {
            db_query('DELETE FROM ' . db_prefix('commentary') . ' WHERE section=?', true, ['pet-' . $id]);
            db_query('DELETE FROM ' . db_prefix('petitions') . ' WHERE petitionid=?', true, [$id]);
        }
        $connection->commit();
    } catch (Throwable $error) {
        resurrection_rollback_player_transaction($connection);
        throw $error;
    }
    if ($ids !== []) {
        invalidatedatacache('petition_counts');
        foreach ($ids as $id) invalidatedatacache('comments-pet-' . $id);
    }
    return count($ids);
}
