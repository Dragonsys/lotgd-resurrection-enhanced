<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';

/**
 * The two near-mirror shops (weapons.php, armor.php): table, columns and the player fields each sets.
 * @return array{kind:string, table:string, id:string, name:string, stat:string, item:string, itemstat:string, itemvalue:string, total:string, hook:string, page:string}
 */
function resurrection_equipment_shop(string $kind): array {
    if ($kind === 'weapon') {
        return ['kind'=>'weapon', 'table'=>'weapons', 'id'=>'weaponid', 'name'=>'weaponname', 'stat'=>'damage', 'item'=>'weapon',
            'itemstat'=>'weapondmg', 'itemvalue'=>'weaponvalue', 'total'=>'attack', 'hook'=>'modify-weapon', 'page'=>'weapons.php'];
    }
    return ['kind'=>'armor', 'table'=>'armor', 'id'=>'armorid', 'name'=>'armorname', 'stat'=>'defense', 'item'=>'armor',
        'itemstat'=>'armordef', 'itemvalue'=>'armorvalue', 'total'=>'defense', 'hook'=>'modify-armor', 'page'=>'armor.php'];
}

/**
 * The tier the shop offers: the highest item level at or below the player's dragon kills (1.1.2).
 * @param array<string, string> $shop
 */
function resurrection_equipment_tier(array $shop, int $dragonkills): int {
    $rows = db_query('SELECT max(level) AS level FROM ' . db_prefix($shop['table']) . ' WHERE level<=?', true, [$dragonkills]);
    return (int)($rows[0]['level'] ?? 0);
}

/**
 * 75% of the stored value of the current item, rounded (1.1.2).
 * @param array<string, string> $shop
 */
function resurrection_equipment_tradein(array $shop): int {
    global $session;
    return (int)round($session['user'][$shop['itemvalue']] * .75, 0);
}

/**
 * A purchase form is bound to the item, the offered tier and the player's purse, current item and stats.
 * @param array<string, string> $shop
 */
function resurrection_equipment_context(array $shop, int $id, int $tier): string {
    global $session;
    $state = [$shop['kind'], $id, $tier];
    foreach (['acctid', 'dragonkills', 'gold', $shop['item'], $shop['itemstat'], $shop['itemvalue'], $shop['total']] as $key) {
        $state[] = (string)$session['user'][$key];
    }
    return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * The item as this shop offers it now: it exists, is in the offered tier, and the shop's item hook neither
 * skips nor withholds it (the listing hid or unlinked those).
 * @param array<string, string> $shop
 * @return array<string, mixed>|null
 */
function resurrection_equipment_offered(array $shop, int $id, int $tier): ?array {
    $rows = db_query('SELECT * FROM ' . db_prefix($shop['table']) . ' WHERE ' . $shop['id'] . '=?', true, [$id]);
    if (count($rows) !== 1 || (int)$rows[0]['level'] !== $tier) return null;
    $row = modulehook($shop['hook'], $rows[0]);
    if ((isset($row['skip']) && $row['skip'] === true) || (isset($row['unavailable']) && $row['unavailable'] == true)) return null;
    return $row;
}

/**
 * The 1.1.2 purchase, on the locked account inside resurrection_player_mutation(): funds count the trade-in;
 * gold, item, item stat, item value and the attack or defense total change together.
 * @param array<string, string> $shop
 * @return array{outcome:string, old?:string, row?:array<string, mixed>}
 */
function resurrection_equipment_purchase(array $shop, int $id): array {
    global $session;
    $row = resurrection_equipment_offered($shop, $id, resurrection_equipment_tier($shop, (int)$session['user']['dragonkills']));
    if ($row === null) return ['outcome'=>'missing'];
    $tradeinvalue = resurrection_equipment_tradein($shop);
    if ($row['value'] > ($session['user']['gold'] + $tradeinvalue)) return ['outcome'=>'short', 'row'=>$row];
    $old = (string)$session['user'][$shop['item']];
    debuglog("spent " . ($row['value'] - $tradeinvalue) . " gold on the " . $row[$shop['name']] . " " . $shop['kind']);
    $session['user']['gold'] -= $row['value'];
    $session['user'][$shop['item']] = $row[$shop['name']];
    $session['user']['gold'] += $tradeinvalue;
    $session['user'][$shop['total']] -= $session['user'][$shop['itemstat']];
    $session['user'][$shop['itemstat']] = $row[$shop['stat']];
    $session['user'][$shop['total']] += $session['user'][$shop['itemstat']];
    $session['user'][$shop['itemvalue']] = $row['value'];
    return ['outcome'=>'bought', 'old'=>$old, 'row'=>$row];
}

/**
 * One buy form per offered, affordable item, shown where 1.1.2 drew the item's link.
 * @param array<string, string> $shop
 */
function resurrection_equipment_form_open(array $shop, int $id, int $tier): void {
    $url = $shop['page'] . '?op=buy&id=' . $id;
    addnav('', $url);
    rawoutput("<form method='POST' action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'" . resurrection_presentation('inline-form-flush') . ">" .
        resurrection_action_fields($shop['kind'] . '-buy-' . $id, resurrection_equipment_context($shop, $id, $tier)) .
        "<button type='submit'" . resurrection_presentation('shop-button') . ">");
}

function resurrection_equipment_form_close(): void {
    rawoutput('</button></form>');
}

/**
 * The mark after an item's name (maintenance task 60, issue #24). An item the shop offers that is better than the
 * player's own (more damage or defense) is an "Upgrade" when the carried gold plus the trade-in buys it now; when it
 * also needs the bank's gold (a debt counts as none), the mark says how much to take out; when even that is not enough,
 * it says how much gold is still missing (maintenance task 63, issue #25). Any other item has none.
 * @param array<string, string> $shop
 * @param array<string, mixed> $row the item as the shop's item hook left it
 */
function resurrection_equipment_mark(array $shop, array $row, int $tradein, bool $offered): string {
    global $session;
    if (!$offered || (int)$row[$shop['stat']] <= (int)$session['user'][$shop['itemstat']]) return '';
    $carried = (int)$session['user']['gold'] + $tradein;
    $value = (int)$row['value'];
    if ($value <= $carried) {
        $text = translate_inline('Upgrade');
        $class = 'rz-badge rz-shop-mark';
    } elseif ($value <= $carried + max(0, (int)$session['user']['goldinbank'])) {
        $text = sprintf(translate_inline('Upgrade: %s gold from the bank'), $value - $carried);
        $class = 'rz-badge rz-shop-mark rz-shop-mark-bank';
    } else {
        $text = sprintf(translate_inline('Upgrade: %s gold short'), $value - $carried - max(0, (int)$session['user']['goldinbank']));
        $class = 'rz-badge rz-shop-mark rz-shop-mark-short';
    }
    return " <span class='" . $class . "'>" . htmlspecialchars(full_sanitize($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
}

/**
 * What a shop offers that is better than the player's own, for the get-ready page (maintenance task 95, issue #33): the
 * same items the shop lists (the tier, the shop's item hook, its skip and unavailable flags) and the same reach as
 * resurrection_equipment_mark(), sorted into three. 'now' is the best item (the most damage or defense) the carried gold
 * plus the trade-in buys; 'bank' the best one that needs the bank's gold too (a debt counts as none); 'short' the
 * cheapest better item when neither exists, so the player sees how far off the next step is. Each is the item's row as
 * the hook left it, or null.
 * @param array<string, string> $shop
 * @return array{tradein:int, now:?array<string, mixed>, bank:?array<string, mixed>, short:?array<string, mixed>}
 */
function resurrection_equipment_upgrades(array $shop): array {
    global $session;
    $tradein = resurrection_equipment_tradein($shop);
    $found = ['tradein'=>$tradein, 'now'=>null, 'bank'=>null, 'short'=>null];
    $tier = resurrection_equipment_tier($shop, (int)$session['user']['dragonkills']);
    $carried = (int)$session['user']['gold'] + $tradein;
    $banked = max(0, (int)$session['user']['goldinbank']);
    $rows = db_query('SELECT * FROM ' . db_prefix($shop['table']) . ' WHERE level=?', true, [$tier]);
    foreach ($rows as $row) {
        $row = modulehook($shop['hook'], $row);
        if ((isset($row['skip']) && $row['skip'] === true) || (isset($row['unavailable']) && $row['unavailable'] == true)) continue;
        if ((int)$row[$shop['stat']] <= (int)$session['user'][$shop['itemstat']]) continue;
        $value = (int)$row['value'];
        $slot = $value <= $carried ? 'now' : ($value <= $carried + $banked ? 'bank' : 'short');
        $kept = $found[$slot];
        if ($slot === 'short') {
            if ($kept === null || $value < (int)$kept['value']) $found[$slot] = $row;
        } elseif ($kept === null || (int)$row[$shop['stat']] > (int)$kept[$shop['stat']] ||
            ((int)$row[$shop['stat']] === (int)$kept[$shop['stat']] && $value < (int)$kept['value'])) {
            $found[$slot] = $row;
        }
    }
    return $found;
}

/** A purchase POST carries only the protected fields; the item is the URL's id. */
function resurrection_equipment_request(): int {
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token']) !== []) throw new InvalidArgumentException('Unexpected field.');
    $id = \Resurrection\Http\Input::integer($_GET, 'id', 0, 1);
    if ($id < 1) throw new InvalidArgumentException('Missing item.');
    return $id;
}

/**
 * A shop refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one way out,
 * back to the shop the request came from (weapons.php or armor.php; a GET only shows it); the Shades for the dead.
 */
function resurrection_equipment_refuse(int $status, string $message): never {
    global $session, $SCRIPT_NAME;
    $shop = ($SCRIPT_NAME ?? '') === 'armor.php' ? 'armor.php' : 'weapons.php';
    $title = is_string($GLOBALS['texts']['title'] ?? null) ? $GLOBALS['texts']['title'] : ($shop === 'armor.php' ? 'Pegasus Armor' : "MightyE's Weapons");
    resurrection_refuse_page($status, $message, $title, $message, !empty($session['user']['alive']) ? ['Return to the shop', $shop] : null);
}

function resurrection_equipment_failure(Throwable $error): never {
    if ($error instanceof InvalidArgumentException) resurrection_equipment_refuse(400, 'Invalid purchase request.');
    if ($error instanceof DomainException) resurrection_equipment_refuse(409, 'Your purchase changed. Return to the shop and try again.');
    \Resurrection\Http\FailureLog::record($error); resurrection_equipment_refuse(500, 'Nothing was changed. Return to the shop and try again.');
}
