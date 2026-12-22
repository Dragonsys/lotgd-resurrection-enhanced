<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/../src/Security/ScalarState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';

/**
 * A mount row, bound by id. Inside a purchase it is read under lock ($lock), so a mount the editor deactivates or
 * deletes meanwhile is seen as it is once that change commits, not as an earlier snapshot.
 * @return array<string, mixed>|null
 */
function resurrection_stables_mount(int $id, bool $lock = false): ?array {
    if ($id < 1) return null;
    $rows = db_query('SELECT * FROM ' . db_prefix('mounts') . ' WHERE mountid=?' . ($lock ? ' FOR UPDATE' : ''), true, [$id]);
    return count($rows) === 1 ? $rows[0] : null;
}

/**
 * The stables' own rule for a mount, before any module weighs in: the 1.1.2 listing's rule (active, stabled here or
 * everywhere, dragon-kill cost met), which only the listing applied.
 * @param array<string, mixed> $mount
 */
function resurrection_stables_offered(array $mount): bool {
    global $session;
    return (int)$mount['mountactive'] === 1 &&
        in_array((string)$mount['mountlocation'], ['all', (string)$session['user']['location']], true) &&
        (int)$mount['mountdkcost'] <= (int)$session['user']['dragonkills'];
}

/**
 * A mount's stored buff, checked and normalized by the mount buff schema (BuffState::mount()); a malformed one stops
 * the action before anything is charged.
 * @param array<string, mixed> $mount
 * @return array<string, mixed>
 */
function resurrection_stables_buff(array $mount): array {
    global $session;
    try {
        return \Resurrection\Game\BuffState::mount(\Resurrection\Security\ScalarState::read($mount['mountbuff']), $session['user']);
    } catch (DomainException $error) {
        throw new UnexpectedValueException('Invalid stored mount buff.');
    }
}

/** A stables form is bound to its action, the mount, and the player's mount, purse, place, feeding and mount buff. */
function resurrection_stables_context(string $op, int $id = 0): string {
    global $session;
    $state = [$op, $id];
    foreach (['acctid','hashorse','gold','gems','location','dragonkills','level','fedmount'] as $key) $state[] = (string)$session['user'][$key];
    $buff = $session['bufflist']['mount'] ?? null;
    $state[] = is_array($buff) ? (string)($buff['rounds'] ?? '') : null;
    // What the mount fetches (a price paid is kept apart from the account), so a form is not honoured for another sum.
    $mine = $GLOBALS['playermount'] ?? null;
    $state[] = is_array($mine) && isset($mine['mountid']) ? resurrection_stables_tradein($mine) : null;
    return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** The protected POST form for a stables action; its button reads like the 1.1.2 link. */
function resurrection_stables_form(string $op, int $id, string $label): void {
    $url = 'stables.php?op=' . $op . ($id > 0 ? '&id=' . $id : '');
    addnav('', $url);
    rawoutput("<form method='POST' action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'>" .
        resurrection_action_fields('stables-' . $op, resurrection_stables_context($op, $id)) . "<button type='submit' class='button'>");
    output_notl('%s', $label);
    rawoutput('</button></form>');
}

/** The mount id from the URL: a positive integer. */
function resurrection_stables_id(): int {
    $id = \Resurrection\Http\Input::integer($_GET, 'id', 0, 1);
    if ($id < 1) throw new InvalidArgumentException('Missing mount.');
    return $id;
}

/** A stables POST carries only the protected fields. */
function resurrection_stables_fields(): void {
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token']) !== []) throw new InvalidArgumentException('Unexpected field.');
}

/**
 * A stables refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one way out,
 * back to the stables (a GET of stables.php only shows them); the Shades for the dead.
 */
function resurrection_stables_refuse(int $status, string $message): never {
    global $session;
    $title = is_string($GLOBALS['texts']['title'] ?? null) ? $GLOBALS['texts']['title'] : "Merick's Stables";
    resurrection_refuse_page($status, $message, $title, $message, !empty($session['user']['alive']) ? ['Return to the stables', 'stables.php'] : null);
}

function resurrection_stables_failure(Throwable $error): never {
    if ($error instanceof InvalidArgumentException) resurrection_stables_refuse(400, 'Invalid stables request.');
    if ($error instanceof DomainException) resurrection_stables_refuse(409, 'Your stable situation changed. Return to the stables and try again.');
    \Resurrection\Http\FailureLog::record($error); resurrection_stables_refuse(500, 'Nothing was changed. Return to the stables and try again.');
}

/** The longest refusal a module may give, in characters. */
const RESURRECTION_STABLES_REFUSAL_LENGTH = 300;

/** A price a module set: a whole number from 0 to 2147483647, given as an int, a numeric string or a float with no fraction. */
function resurrection_stables_price(mixed $value): ?int {
    if (is_float($value)) {
        if (!is_finite($value) || $value !== floor($value) || abs($value) > 2147483647) return null;
        $value = (int)$value;
    }
    if (is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $value) === 1) $value = (int)$value;
    return is_int($value) && $value >= 0 && $value <= 2147483647 ? $value : null;
}

/** A refusal a module wrote, as one line of plain text for the output to encode; '' when nothing is left of it. */
function resurrection_stables_message(string $message): string {
    $message = preg_replace('/[\x00-\x1f\x7f]+/', ' ', mb_scrub($message, 'UTF-8')) ?? '';
    return trim(mb_substr(trim($message), 0, RESURRECTION_STABLES_REFUSAL_LENGTH, 'UTF-8'));
}

/**
 * What the stables decide about one mount for this player, once: whether it is offered at all, whether this player's
 * purchase is refused (and the module's own words for it), and the price in gold and gems. The stables' own rule comes
 * first (resurrection_stables_offered()); only a mount that passes it is put to the `stables-offer` hook, so a module
 * can hide a mount, refuse a purchase or change a price, never offer what the stables do not. The list, the examine
 * and purchase screens and the confirmed purchase all ask here, so a hidden mount is hidden everywhere and the price
 * shown is the price charged. A hook answer that is not usable (a price that is not a whole number from 0 to
 * 2147483647) refuses the purchase rather than charging something nobody chose.
 * @param array<string, mixed> $mount
 * @return array{offered: bool, refused: bool, message: string, gold: int, gems: int}
 */
function resurrection_stables_decision(array $mount): array {
    global $session;
    $gold = (int)$mount['mountcostgold'];
    $gems = (int)$mount['mountcostgems'];
    $decision = ['offered' => false, 'refused' => false, 'message' => '', 'gold' => $gold, 'gems' => $gems];
    if (!resurrection_stables_offered($mount)) return $decision;
    $answer = modulehook('stables-offer', [
        'mountid' => (int)$mount['mountid'], 'mount' => $mount, 'acctid' => (int)$session['user']['acctid'],
        'hide' => false, 'refuse' => '', 'gold' => $gold, 'gems' => $gems,
    ]);
    if (!empty($answer['hide'])) return $decision;
    $decision['offered'] = true;
    $refuse = $answer['refuse'] ?? '';
    if (is_string($refuse)) {
        $decision['message'] = resurrection_stables_message($refuse);
        $decision['refused'] = $decision['message'] !== '';
    } elseif ($refuse !== false) {
        // Anything else that is not a text (true, a number, a list) is a refusal in Merick's own words.
        $decision['refused'] = true;
    }
    $newGold = resurrection_stables_price($answer['gold'] ?? $gold);
    $newGems = resurrection_stables_price($answer['gems'] ?? $gems);
    if ($newGold === null || $newGems === null) {
        $decision['refused'] = true;
        return $decision;
    }
    $decision['gold'] = $newGold;
    $decision['gems'] = $newGems;
    return $decision;
}

/**
 * The price a player paid for the mount they own is kept as one row of their preferences (module_userprefs, the pseudo
 * module RESURRECTION_STABLES_MODULE, setting 'paid', a JSON value), so no account column and no upgrade step is needed.
 * A trade-in or a sale gives back two-thirds of it. The row names the mount it was paid for and counts only while the
 * player still has that mount, so a mount that came another way (the account editor, a module) or a row left over from
 * a lost mount never lends its price to another one. A player with no row, or one who bought before the price was kept,
 * gets two-thirds of the price stored on the mount, as before.
 */
const RESURRECTION_STABLES_MODULE = 'resurrection_stables';
const RESURRECTION_STABLES_SETTING = 'paid';

/**
 * The price paid for the mount, when one is kept for it and it checks out, else null.
 * @return array{0: int, 1: int}|null gold and gems
 */
function resurrection_stables_paid(int $acctid, int $mountid): ?array {
    $rows = db_query('SELECT value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND userid=?',
        true, [RESURRECTION_STABLES_MODULE, RESURRECTION_STABLES_SETTING, $acctid]);
    if (count($rows) !== 1 || !is_string($rows[0]['value']) || strlen($rows[0]['value']) > 128) return null;
    $paid = json_decode($rows[0]['value'], true);
    if (!is_array($paid) || ($paid['v'] ?? null) !== 1 || ($paid['mount'] ?? null) !== $mountid ||
        !is_int($paid['gold'] ?? null) || !is_int($paid['gems'] ?? null)) return null;
    $gold = resurrection_stables_price($paid['gold']);
    $gems = resurrection_stables_price($paid['gems']);
    return $gold === null || $gems === null ? null : [$gold, $gems];
}

/** Keep what a purchase cost. It runs inside the purchase's transaction, so it commits or rolls back with the charge. */
function resurrection_stables_paid_store(int $acctid, int $mountid, int $gold, int $gems): void {
    $value = json_encode(['v' => 1, 'mount' => $mountid, 'gold' => $gold, 'gems' => $gems], JSON_THROW_ON_ERROR);
    db_query('INSERT INTO ' . db_prefix('module_userprefs') . ' (modulename,setting,userid,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=?',
        true, [RESURRECTION_STABLES_MODULE, RESURRECTION_STABLES_SETTING, $acctid, $value, $value]);
}

/** Forget it: the mount is sold. */
function resurrection_stables_paid_clear(int $acctid): void {
    db_query('DELETE FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND userid=?',
        true, [RESURRECTION_STABLES_MODULE, RESURRECTION_STABLES_SETTING, $acctid]);
}

/**
 * What the player's own mount fetches in a trade-in or a sale: two-thirds of what they paid for it, rounded as 1.1.2
 * rounded two-thirds of the stored price, which stands in where no price paid is kept.
 * @param array<string, mixed> $mount the player's mount row
 * @return array{0: int, 1: int} gold and gems
 */
function resurrection_stables_tradein(array $mount): array {
    global $session;
    $paid = resurrection_stables_paid((int)$session['user']['acctid'], (int)$mount['mountid']);
    [$gold, $gems] = $paid ?? [(int)$mount['mountcostgold'], (int)$mount['mountcostgems']];
    return [(int)round($gold * 2 / 3, 0), (int)round($gems * 2 / 3, 0)];
}
