<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../../lib/player_mutation.php';
require_once __DIR__ . '/../../lib/e_rand.php';

/** A literal, Unicode-aware subsequence search; ! is the SQL LIKE escape. */
function dag_name_pattern(string $name): string {
    $characters = preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY);
    if ($characters === false) throw new InvalidArgumentException('Invalid target text.');
    return '%' . implode('%', array_map(static fn(string $character): string =>
        strtr($character, ['!'=>'!!', '%'=>'!%', '_'=>'!_']), $characters)) . '%';
}

/** Trusted game service. HTTP callers must separately consume their one-use form. */
function dag_place_bounty(int $targetId, int $amount, bool $administrator = false): int {
    global $session;
    if (!is_module_active('dag') || !module_check_requirements(get_module_info('dag')['requires'] ?? [])) {
        throw new DomainException('Dag is unavailable.');
    }
    if ($administrator && (empty($session['loggedin']) || !((int)$session['user']['superuser'] & SU_EDIT_USERS))) {
        throw new DomainException('Bounty administration is not authorized.');
    }
    if ($targetId < 1 || $amount < 1 || $amount > 2147483647) { throw new DomainException('Invalid bounty.'); }
    return resurrection_player_mutation(function () use ($targetId, $amount, $administrator): int {
        global $session;
        $target = db_query('SELECT acctid,name,level,locked,age,dragonkills,pk,experience FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$targetId]);
        if (count($target) !== 1 || $target[0]['locked']) { throw new DomainException('Invalid bounty target.'); }
        $target = $target[0];
        $cost = 0;
        if (!$administrator) {
            if ($targetId === (int)$session['user']['acctid'] || $target['level'] < get_module_setting('bountylevel','dag') ||
                ($target['age'] < getsetting('pvpimmunity',5) && $target['dragonkills'] == 0 && $target['pk'] == 0 && $target['experience'] < getsetting('pvpminexp',1500))) {
                throw new DomainException('Ineligible bounty target.');
            }
            unset($GLOBALS['module_prefs'][(int)$session['user']['acctid']]['dag']);
            $count = (int)get_module_pref('bounties','dag');
            if ($count >= (int)get_module_setting('maxbounties','dag')) { throw new DomainException('Daily bounty limit reached.'); }
            $min = (int)get_module_setting('bountymin','dag') * (int)$target['level'];
            $max = (int)get_module_setting('bountymax','dag') * (int)$target['level'];
            $fee = (int)get_module_setting('bountyfee','dag');
            if ($fee < 0 || $fee > 100) $fee = 10;
            $existing = db_query('SELECT COALESCE(SUM(amount),0) AS total FROM ' . db_prefix('bounty') . ' WHERE status=0 AND target=?',true,[$targetId]);
            $cost = (int)round($amount * ((100 + $fee) / 100),0);
            if ($amount < $min || $amount + (int)$existing[0]['total'] > $max || $cost > (int)$session['user']['gold']) {
                throw new DomainException('Bounty amount or funds are invalid.');
            }
            $session['user']['gold'] -= $cost;
            set_module_pref('bounties',$count+1,'dag');
        }
        $date = date('Y-m-d H:i:s', time() + ($administrator ? 0 : e_rand(0,14400)));
        db_query('INSERT INTO ' . db_prefix('bounty') . ' (amount,target,setter,setdate) VALUES (?,?,?,?)',true,
            [$amount,$targetId,$administrator ? 0 : (int)$session['user']['acctid'],$date]);
        return $cost;
    });
}

/** A bounty's states (the status column): open, closed (no winner, or collected), and won but not yet collected. */
const DAG_BOUNTY_OPEN = 0;
const DAG_BOUNTY_CLOSED = 1;
const DAG_BOUNTY_WON = 2;

/**
 * Internal pvpwin hook only (issue #40). A PvP win no longer pays: it marks each open bounty on the loser as won by the
 * attacker, under the same row locks as before, and the attacker collects it from Dag Durnick (dag_collect_bounties()).
 * The setter of a bounty never wins their own: it stays open. A bounty whose date is still ahead is not on the list
 * yet, and stays open too.
 * @return array{int,int} the gold now won and waiting at Dag's, and the gold of the attacker's own bounties left open
 */
function dag_mark_bounties_won(int $targetId): array {
    if ($targetId < 1) { throw new DomainException('Invalid bounty target.'); }
    $mark = function () use ($targetId): array {
        global $session;
        if ($targetId === (int)$session['user']['acctid']) { throw new DomainException('Invalid bounty target.'); }
        $rows = db_query('SELECT bountyid,amount,setter FROM ' . db_prefix('bounty') . ' WHERE status=? AND setdate<=? AND target=? FOR UPDATE', true,
            [DAG_BOUNTY_OPEN,date('Y-m-d H:i:s'),$targetId]);
        $won=0; $own=0;
        foreach ($rows as $row) {
            $amount=(int)$row['amount'];
            if ($amount < 1) { throw new DomainException('Invalid stored bounty.'); }
            if ((int)$row['setter'] === (int)$session['user']['acctid']) { $own += $amount; continue; }
            $won += $amount;
            db_query('UPDATE ' . db_prefix('bounty') . ' SET status=?,winner=?,windate=? WHERE bountyid=? AND status=?',true,
                [DAG_BOUNTY_WON,(int)$session['user']['acctid'],date('Y-m-d H:i:s'),(int)$row['bountyid'],DAG_BOUNTY_OPEN]);
        }
        return [$won,$own];
    };
    // The real PvP route owns the larger combat/result transaction. Standalone
    // internal callers retain the existing account transaction contract.
    return $GLOBALS['dbinfo']['connection']->inTransaction() ? $mark() : resurrection_player_mutation($mark);
}

/**
 * The player's bounties won and not yet collected, oldest first (a read: dag_collect_bounties() locks and pays).
 * @return list<array{id:int,target:int,amount:int}>
 */
function dag_uncollected_bounties(int $playerId): array {
    $rows = db_query('SELECT bountyid,amount,target FROM ' . db_prefix('bounty') . ' WHERE status=? AND winner=? ORDER BY bountyid', true,
        [DAG_BOUNTY_WON,$playerId]);
    return array_map(static fn (array $row): array => ['id'=>(int)$row['bountyid'],'target'=>(int)$row['target'],'amount'=>(int)$row['amount']], $rows);
}

/**
 * Collect the player's won bounties at Dag's (issue #40). In one transaction the rows in the won state whose winner is
 * this player are locked, closed and paid, so a repeated or doubled request finds none and pays nothing more. The
 * caller has consumed the form's one-use token. Gold the purse cannot hold stays won for a later visit. After the
 * commit, once, and never for an empty collection, it writes the log and news lines and fires the bountyclaimed hook
 * (docs/MODULE-AUTHOR-GUIDE.md).
 * @return array{gold:int,bounties:list<array{id:int,target:int,amount:int}>,left:int}
 */
function dag_collect_bounties(): array {
    global $session;
    $result = resurrection_player_mutation(function (): array {
        global $session;
        $me = (int)$session['user']['acctid'];
        $rows = db_query('SELECT bountyid,amount,target FROM ' . db_prefix('bounty') . ' WHERE status=? AND winner=? ORDER BY bountyid FOR UPDATE', true,
            [DAG_BOUNTY_WON,$me]);
        $gold=0; $done=[]; $left=0;
        foreach ($rows as $row) {
            $amount=(int)$row['amount'];
            if ($amount < 1) { throw new DomainException('Invalid stored bounty.'); }
            // Oldest first, and none after one that does not fit.
            if ($left > 0 || $gold + $amount > 2147483647 - (int)$session['user']['gold']) { $left++; continue; }
            $gold += $amount;
            db_query('UPDATE ' . db_prefix('bounty') . ' SET status=? WHERE bountyid=? AND status=? AND winner=?', true,
                [DAG_BOUNTY_CLOSED,(int)$row['bountyid'],DAG_BOUNTY_WON,$me]);
            $done[] = ['id'=>(int)$row['bountyid'],'target'=>(int)$row['target'],'amount'=>$amount];
        }
        $session['user']['gold'] += $gold;
        return ['gold'=>$gold,'bounties'=>$done,'left'=>$left];
    });
    if ($result['gold'] > 0) {
        try {
            debuglog('collected ' . $result['gold'] . ' gold in bounties from Dag Durnick (bounties ' . implode(',', array_column($result['bounties'], 'id')) . ')');
            addnews("`4%s`3 collected `4%s`3 gold in bounties from Dag Durnick!", $session['user']['name'], $result['gold']);
            modulehook('bountyclaimed', ['acctid'=>(int)$session['user']['acctid'],'gold'=>$result['gold'],'bounties'=>$result['bounties']]);
        } catch (Throwable $error) {
            // The gold is paid and committed: a news line or another module's hook failing must not undo or hide that.
            error_log('Dag bounty collection follow-up failed: ' . get_class($error));
        }
    }
    return $result;
}
