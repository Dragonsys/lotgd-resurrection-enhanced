<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Daily Contracts (maintenance task 115, issue #39): the drawing, the counting and the collecting.
 *
 * A player's day is kept in the module's user preferences: `goals` (the kinds drawn today with their targets, such as
 * "win:5,bank:250", targets fixed at the draw), one progress count for each kind (`p_win` ...), `collected` (the kinds
 * already paid), `bonus` (1 once the day's bonus was paid) and `drawn`. The new day writes all of it afresh, so what was
 * not collected is gone. A count is one atomic statement (no read and write), and a collection runs in one locked
 * player transaction, so a doubled or replayed request finds the contract already paid and pays nothing more.
 */
require_once __DIR__ . '/../../lib/player_mutation.php';
require_once __DIR__ . '/../../lib/e_rand.php';

/**
 * The title of the module's own page of questions (maintenance task 126, issue #192), which the core translates in the
 * module's schema.
 */
function contracts_faq_page_title(): string {
    return 'Frequently Asked Questions on Daily Contracts';
}

/**
 * The questions the module adds to the F.A.Q. (the hook `faq-entries`, maintenance task 121, issue #176): plain data, what
 * the board is and what a contract pays. Since task 126 (issue #192) the hook also asks for a page of its own in the F.A.Q.,
 * `petition.php?op=faqmodules&module=contracts`.
 *
 * @return list<array{title: string, text: string, section: string, order: int}>
 */
function contracts_faq_entries(): array {
    return [
        ['title' => 'What is the Contract Board?', 'section' => 'Game play', 'order' => 10,
            'text' => 'Each new day the Contract Board in the village posts a few goals, such as winning forest fights, finding a forest event, depositing gold at the bank, winning a player fight or collecting a bounty at Dag Durnick\'s table. Only goals you can meet are posted. Finish a goal, then collect its reward at the board.'],
        ['title' => 'What do contracts pay?', 'section' => 'Money and items', 'order' => 10,
            'text' => 'Each contract you collect pays gold and experience that grow with your level. Collect every contract of the day and the board may add a bonus gem, once a day. Contracts you have not collected when the next new day begins are lost.'],
    ];
}

/** The kinds of contract, in the order the board lists them. */
const CONTRACTS_KINDS = ['win', 'thrill', 'suicide', 'event', 'bank', 'pvp', 'bounty'];
/** The largest whole number the game stores in a column. */
const CONTRACTS_MAX = 2147483647;

/** A whole-number module setting, kept to its range. */
function contracts_setting_int(string $name, int $min, int $max): int {
    return max($min, min($max, (int)get_module_setting($name, 'contracts')));
}

/** A contract's target for a player of this level: the setting, and for the bank, the setting for each level. */
function contracts_target(string $kind, int $level): int {
    if ($kind === 'bank') {
        return (int)min(CONTRACTS_MAX, contracts_setting_int('target_bank', 1, 100000) * max(1, $level));
    }
    return contracts_setting_int('target_' . $kind, 1, 100);
}

/** Whether a forest search can draw an event now: a chance above 0 (or points added to one) and an active module with one. */
function contracts_forest_events_possible(): bool {
    require_once __DIR__ . '/../../lib/forest_search_odds.php';
    $points = false;
    foreach (RESURRECTION_FOREST_SEARCHES as $search) {
        if (resurrection_forest_search_event_shift($search) > 0) { $points = true; }
    }
    if ((int)getsetting('forestchance', 15) <= 0 && !$points) { return false; }
    $rows = db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('module_event_hooks') . ' h INNER JOIN ' . db_prefix('modules')
        . ' m ON m.modulename=h.modulename WHERE m.active=1 AND h.event_type=?', true, ['forest']);
    return (int)($rows[0]['n'] ?? 0) > 0;
}

/**
 * Whether a kind of contract can be met in the game's state now, for this player: it is never drawn otherwise. The
 * bounty contract needs Dag Durnick's module active, the suicidal one a player who may search suicidally.
 * @param array<string, mixed> $user
 */
function contracts_possible(string $kind, array $user): bool {
    switch ($kind) {
        case 'suicide':
            return (bool)getsetting('suicide', 0) && (int)($user['dragonkills'] ?? 0) >= (int)getsetting('suicidedk', 10);
        case 'event':
            return contracts_forest_events_possible();
        case 'pvp':
            return (bool)getsetting('pvp', 1);
        case 'bounty':
            return (bool)getsetting('pvp', 1) && (bool)is_module_active('dag');
        default:
            return true;
    }
}

/**
 * The kinds the player may be drawn: each one that is turned on in the module's settings and can be met now.
 * @param array<string, mixed> $user
 * @return list<string>
 */
function contracts_available(array $user): array {
    $kinds = [];
    foreach (CONTRACTS_KINDS as $kind) {
        if ((int)get_module_setting('use_' . $kind, 'contracts') !== 1) { continue; }
        if (contracts_possible($kind, $user)) { $kinds[] = $kind; }
    }
    return $kinds;
}

/**
 * Draw $count different kinds from the list at random: all of them when the list is shorter.
 * @param list<string> $kinds
 * @return list<string>
 */
function contracts_pick(array $kinds, int $count): array {
    $kinds = array_values(array_unique($kinds));
    $count = max(0, min($count, count($kinds)));
    $picked = [];
    while (count($picked) < $count) {
        $picked[] = array_splice($kinds, e_rand(0, count($kinds) - 1), 1)[0];
    }
    return $picked;
}

/** Write one of a player's contract preferences (a direct write, so a locked transaction sees and keeps it). */
function contracts_pref_set(int $id, array $values): void {
    $marks = []; $parameters = [];
    foreach ($values as $name => $value) {
        $marks[] = '(?,?,?,?)';
        array_push($parameters, 'contracts', (string)$name, $id, (string)$value);
    }
    if ($marks === []) { return; }
    db_query('INSERT INTO ' . db_prefix('module_userprefs') . ' (modulename,setting,userid,value) VALUES ' . implode(',', $marks)
        . ' ON DUPLICATE KEY UPDATE value=VALUES(value)', true, $parameters);
    unset($GLOBALS['module_prefs'][$id]['contracts']);
}

/**
 * The player's contracts for today: draw them and start the day with no progress. The new day calls it for the player
 * whose day begins; the village and the board call it once for a player who has none yet (the module was turned on
 * during the day). It acts on the signed-in player only.
 * @return array<string, int> kind => target, in the order the board lists them
 */
function contracts_draw(): array {
    global $session;
    $id = (int)$session['user']['acctid'];
    $level = max(1, (int)$session['user']['level']);
    $picked = contracts_pick(contracts_available($session['user']), contracts_setting_int('goalcount', 1, 5));
    $goals = [];
    foreach (CONTRACTS_KINDS as $kind) {
        if (in_array($kind, $picked, true)) { $goals[$kind] = contracts_target($kind, $level); }
    }
    $values = ['drawn' => '1', 'goals' => contracts_goals_string($goals), 'collected' => '', 'bonus' => '0',
        'bank0' => (string)(int)$session['user']['goldinbank']];
    foreach (CONTRACTS_KINDS as $kind) { $values['p_' . $kind] = '0'; }
    contracts_pref_set($id, $values);
    return $goals;
}

/** Draw the day's contracts for a player who has had none drawn. */
function contracts_ensure_today(): void {
    global $session;
    if ((string)get_module_pref('drawn', 'contracts', (int)$session['user']['acctid']) !== '1') { contracts_draw(); }
}

/** @param array<string, int> $goals */
function contracts_goals_string(array $goals): string {
    $parts = [];
    foreach ($goals as $kind => $target) { $parts[] = $kind . ':' . $target; }
    return implode(',', $parts);
}

/**
 * The player's contracts today as stored: kind => target. A stored value that does not read is ignored.
 * @return array<string, int>
 */
function contracts_goals(int $id): array {
    $goals = [];
    foreach (explode(',', (string)get_module_pref('goals', 'contracts', $id)) as $part) {
        if (!preg_match('/\A([a-z]+):([1-9][0-9]{0,9})\z/', $part, $found)) { continue; }
        if (!in_array($found[1], CONTRACTS_KINDS, true) || isset($goals[$found[1]])) { continue; }
        $goals[$found[1]] = (int)min(CONTRACTS_MAX, (int)$found[2]);
    }
    return $goals;
}

/** @return list<string> the kinds already collected today */
function contracts_collected(int $id): array {
    $kinds = [];
    foreach (explode(',', (string)get_module_pref('collected', 'contracts', $id)) as $kind) {
        if (in_array($kind, CONTRACTS_KINDS, true) && !in_array($kind, $kinds, true)) { $kinds[] = $kind; }
    }
    return $kinds;
}

/**
 * Today's contracts with their state, in the board's order.
 * @return list<array{kind:string,target:int,progress:int,done:bool,collected:bool}>
 */
function contracts_today(int $id): array {
    $collected = contracts_collected($id);
    $rows = [];
    foreach (contracts_goals($id) as $kind => $target) {
        $progress = max(0, (int)get_module_pref('p_' . $kind, 'contracts', $id));
        $rows[] = ['kind' => $kind, 'target' => $target, 'progress' => min($progress, $target),
            'done' => $progress >= $target, 'collected' => in_array($kind, $collected, true)];
    }
    return $rows;
}

/** How many contracts are finished and not yet collected. */
function contracts_ready_count(int $id): int {
    $ready = 0;
    foreach (contracts_today($id) as $row) { if ($row['done'] && !$row['collected']) { $ready++; } }
    return $ready;
}

/**
 * Add to a count: one statement, never a read and then a write, so two requests at once both count. Only a kind drawn
 * today counts; the count is kept to what a column holds.
 */
function contracts_count(int $id, string $kind, int $amount = 1): void {
    if ($amount < 1 || !isset(contracts_goals($id)[$kind])) { return; }
    $amount = min($amount, CONTRACTS_MAX);
    db_query('INSERT INTO ' . db_prefix('module_userprefs') . ' (modulename,setting,userid,value) VALUES (?,?,?,?)'
        . ' ON DUPLICATE KEY UPDATE value=LEAST(CAST(value AS UNSIGNED)+?,?)', true,
        ['contracts', 'p_' . $kind, $id, (string)$amount, $amount, CONTRACTS_MAX]);
    unset($GLOBALS['module_prefs'][$id]['contracts']);
}

/**
 * Count a deposit. The goal is a rise of the bank balance, so a deposit counts only up to the balance's rise since the
 * contracts were drawn: gold taken out and put back in again counts once, and the count never goes down.
 */
function contracts_count_deposit(int $id, int $amount, int $balance): void {
    if ($amount < 1 || !isset(contracts_goals($id)['bank'])) { return; }
    $room = max(0, min(CONTRACTS_MAX, $balance - (int)get_module_pref('bank0', 'contracts', $id)));
    $amount = min($amount, CONTRACTS_MAX);
    db_query('INSERT INTO ' . db_prefix('module_userprefs') . ' (modulename,setting,userid,value) VALUES (?,?,?,?)'
        . ' ON DUPLICATE KEY UPDATE value=GREATEST(CAST(value AS UNSIGNED),LEAST(CAST(value AS UNSIGNED)+?,?))', true,
        ['contracts', 'p_bank', $id, (string)min($amount, $room), $amount, $room]);
    unset($GLOBALS['module_prefs'][$id]['contracts']);
}

/**
 * What a hook counts. forestwin: any win, and the thrillseeking or suicidal one by the search the fight began with;
 * forestevent: an event found; bankdeposit: the gold deposited and the balance after it; pvpwin: a PvP win;
 * bountyclaimed: each bounty collected.
 * @param array<string, mixed> $args
 */
function contracts_on_hook(string $hook, int $id, array $args): void {
    switch ($hook) {
        case 'forestwin':
            contracts_count($id, 'win');
            $search = (string)($args['search'] ?? '');
            if ($search === 'thrill' || $search === 'suicide') { contracts_count($id, $search); }
            break;
        case 'forestevent':
            contracts_count($id, 'event');
            break;
        case 'bankdeposit':
            contracts_count_deposit($id, (int)($args['amount'] ?? 0), (int)($args['balance'] ?? 0));
            break;
        case 'pvpwin':
            contracts_count($id, 'pvp');
            break;
        case 'bountyclaimed':
            $bounties = isset($args['bounties']) && is_array($args['bounties']) ? count($args['bounties']) : 0;
            contracts_count($id, 'bounty', $bounties);
            break;
    }
}

/**
 * What one collected contract pays a player of this level: gold and experience, a number for each level.
 * @return array{gold:int,exp:int}
 */
function contracts_reward(int $level): array {
    $level = max(1, $level);
    return ['gold' => (int)min(CONTRACTS_MAX, contracts_setting_int('goldperlevel', 0, 1000) * $level),
        'exp' => (int)min(CONTRACTS_MAX, contracts_setting_int('expperlevel', 0, 1000) * $level)];
}

/**
 * Collect one finished contract, in one locked player transaction: it is marked collected and paid together, so a
 * repeated or doubled request finds it collected and pays nothing more. The caller has consumed the form's one-use
 * token. When it is the last of the day's contracts, the day's bonus gems are paid, once.
 * @return array{result:string,gold:int,exp:int,gems:int}
 *   result: paid, already (collected before), notdone (not finished yet) or none (not one of today's contracts)
 */
function contracts_collect(string $kind): array {
    if (!in_array($kind, CONTRACTS_KINDS, true)) { throw new DomainException('Unknown contract.'); }
    return resurrection_player_mutation(static function () use ($kind): array {
        global $session;
        $id = (int)$session['user']['acctid'];
        // Read the day from the database, under the account's lock, never from what this request loaded first.
        unset($GLOBALS['module_prefs'][$id]['contracts']);
        $result = ['result' => 'none', 'gold' => 0, 'exp' => 0, 'gems' => 0];
        $goals = contracts_goals($id);
        if (!isset($goals[$kind])) { return $result; }
        $collected = contracts_collected($id);
        if (in_array($kind, $collected, true)) { $result['result'] = 'already'; return $result; }
        if ((int)get_module_pref('p_' . $kind, 'contracts', $id) < $goals[$kind]) { $result['result'] = 'notdone'; return $result; }
        $collected[] = $kind;
        $values = ['collected' => implode(',', $collected)];
        $reward = contracts_reward((int)$session['user']['level']);
        $gold = max(0, min($reward['gold'], CONTRACTS_MAX - (int)$session['user']['gold']));
        $exp = max(0, min($reward['exp'], CONTRACTS_MAX - (int)$session['user']['experience']));
        $session['user']['gold'] += $gold;
        $session['user']['experience'] += $exp;
        $gems = 0;
        $bonus = contracts_setting_int('bonusgems', 0, 10);
        if ($bonus > 0 && array_diff(array_keys($goals), $collected) === [] && (string)get_module_pref('bonus', 'contracts', $id) !== '1') {
            $gems = max(0, min($bonus, CONTRACTS_MAX - (int)$session['user']['gems']));
            $session['user']['gems'] += $gems;
            $values['bonus'] = '1';
        }
        contracts_pref_set($id, $values);
        debuglog('collected the daily contract ' . $kind . ': ' . $gold . ' gold, ' . $exp . ' experience' . ($gems > 0 ? ', ' . $gems . ' gems' : ''));
        return ['result' => 'paid', 'gold' => $gold, 'exp' => $exp, 'gems' => $gems];
    });
}
