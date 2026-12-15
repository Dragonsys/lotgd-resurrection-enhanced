<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/service_authority.php';
require_once __DIR__ . '/bank_authority.php';
require_once __DIR__ . '/equipment_authority.php';

/*
 * Get ready for the forest (maintenance task 95, issue #33): one page in the village that does what a player used to
 * do in the healer's hut and the bank, with one confirming POST, and shows what the weapon and armor shops have to
 * offer. Nothing here is a second copy of a price or a rule: the heal is the healer's complete potion
 * (resurrection_healer_potion(100), the 1.1.2 price with the healmultiply hook), the deposit is the bank's
 * (resurrection_bank_deposit()), and the shops' reach is resurrection_equipment_upgrades() and
 * resurrection_equipment_mark(). The healer is paid first and the bank is given what is left, because that is the only
 * order in which the player can afford both.
 */

/**
 * What a get-ready run does with these purses, worked out without touching the account: the preview the page shows and
 * the arithmetic the real run must agree with (the HTTP test compares them). The heal is the complete potion; the
 * deposit is the gold in hand after the heal, less $keep. 'refused' is '' when the choices can be carried out, 'full'
 * when a heal is asked for at full hit points, 'short' when the hand cannot pay the healer.
 * @return array{refused:string, healed:int, paid:int, deposited:int, hand:int, bank:int}
 */
function resurrection_getready_outcome(int $gold, int $bank, int $hitpoints, int $maxhitpoints, int $cost, bool $heal, bool $deposit, int $keep): array {
    $result = ['refused'=>'', 'healed'=>0, 'paid'=>0, 'deposited'=>0, 'hand'=>$gold, 'bank'=>$bank];
    if ($heal) {
        if ($hitpoints >= $maxhitpoints) return array_replace($result, ['refused'=>'full']);
        if ($gold < $cost) return array_replace($result, ['refused'=>'short']);
        $result['healed'] = $maxhitpoints - $hitpoints;
        $result['paid'] = $cost;
        $result['hand'] -= $cost;
    }
    if ($deposit) {
        $amount = max(0, $result['hand'] - max(0, $keep));
        $result['deposited'] = $amount;
        $result['hand'] -= $amount;
        $result['bank'] += $amount;
    }
    return $result;
}

/**
 * The form's intent: the service context (the purse, the hit points, the level and the companions that priced it) and
 * the bank balance and the healer's price the form showed. The choices are the POST's own fields.
 */
function resurrection_getready_context(int $cost): string {
    global $session;
    return resurrection_service_context('getready', '', [(int)$session['user']['goldinbank'], $cost]);
}

/**
 * The POST's choices: the protected fields and the three the form has, nothing else; a choice is "1" or absent; the
 * gold to keep is the bank's own amount rule (empty, or digits).
 * @return array{heal:bool, deposit:bool, keep:int}
 */
function resurrection_getready_request(): array {
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'heal', 'deposit', 'keep']) !== []) throw new InvalidArgumentException('Unexpected field.');
    foreach (['heal', 'deposit'] as $key) {
        if (isset($_POST[$key]) && $_POST[$key] !== '1') throw new InvalidArgumentException('Invalid choice.');
    }
    return ['heal'=>isset($_POST['heal']), 'deposit'=>isset($_POST['deposit']), 'keep'=>resurrection_bank_amount('keep')];
}

/**
 * The chosen steps on the locked account, inside resurrection_player_mutation(): the healer first, then the bank. A
 * choice that cannot be carried out (not hurt, the gold short) refuses the whole run, so nothing is half done.
 * @return array{healed:int, paid:int, deposited:int}
 */
function resurrection_getready_run(bool $heal, bool $deposit, int $keep): array {
    global $session;
    $done = ['healed'=>0, 'paid'=>0, 'deposited'=>0];
    if ($heal) {
        [$paid, $healed] = resurrection_healer_potion(100);
        if ($healed === null) throw new DomainException('Not enough gold to heal.');
        $done['healed'] = $healed;
        $done['paid'] = $paid;
    }
    if ($deposit) {
        $amount = max(0, (int)$session['user']['gold'] - $keep);
        if ($amount > 0) {
            $deposited = resurrection_bank_deposit($amount);
            if (isset($deposited['short'])) throw new DomainException('Not enough gold to deposit.');
            $done['deposited'] = $deposited['deposited'];
        }
    }
    return $done;
}

/** The gold a better item needs in hand to be bought now: its price less the trade-in. */
function resurrection_getready_needed(array $row, int $tradein): int {
    return max(0, (int)$row['value'] - $tradein);
}
