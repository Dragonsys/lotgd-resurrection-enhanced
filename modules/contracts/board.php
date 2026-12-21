<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The contract board (maintenance task 115, issue #39): today's contracts as a table that fits a phone's width, each
 * with how far it has got ("2 of 5") and its state in words (Not done yet, Done, Collected), and a Collect button on
 * each finished one. Nothing on the board is told by color alone.
 */

/** A contract in words, with its target. */
function contracts_goal_text(string $kind, int $target): string {
    $number = number_format($target);
    $one = $target === 1;
    switch ($kind) {
        case 'win':
            return $one ? translate_inline('Win a fight in the forest') : sprintf_translate('Win %s fights in the forest', $number);
        case 'thrill':
            return $one ? translate_inline('Win a fight while thrillseeking') : sprintf_translate('Win %s fights while thrillseeking', $number);
        case 'suicide':
            return $one ? translate_inline('Win a fight while searching suicidally') : sprintf_translate('Win %s fights while searching suicidally', $number);
        case 'event':
            return $one ? translate_inline('Find a special event in the forest') : sprintf_translate('Find %s special events in the forest', $number);
        case 'bank':
            return sprintf_translate('Add %s gold to your bank balance', $number);
        case 'pvp':
            return $one ? translate_inline('Win a fight against another player') : sprintf_translate('Win %s fights against other players', $number);
        case 'bounty':
            return $one ? translate_inline("Collect a bounty at Dag Durnick's table") : sprintf_translate("Collect %s bounties at Dag Durnick's table", $number);
    }
    throw new InvalidArgumentException('Unknown contract.');
}

/** One state in words, with a color that only repeats it. */
function contracts_status_text(array $row): string {
    if ($row['collected']) { return translate_inline('Collected'); }
    return $row['done'] ? translate_inline('Done') : translate_inline('Not done yet');
}

/** The board: the table, what a contract pays, the bonus, and what is lost at the new day. */
function contracts_board_page(): void {
    global $session;
    $id = (int)$session['user']['acctid'];
    $rows = contracts_today($id);
    if ($rows === []) {
        output("`7There are no contracts on the board for you today.`0`n");
        return;
    }
    $contract = htmlspecialchars(translate_inline('Contract'), ENT_QUOTES, 'UTF-8');
    $progress = htmlspecialchars(translate_inline('Progress'), ENT_QUOTES, 'UTF-8');
    $status = htmlspecialchars(translate_inline('Status'), ENT_QUOTES, 'UTF-8');
    rawoutput("<table border=0 cellpadding=2 cellspacing=1" . resurrection_presentation("grid-fit") . ">");
    rawoutput("<caption><b>" . htmlspecialchars(translate_inline("Today's contracts"), ENT_QUOTES, 'UTF-8') . "</b></caption>");
    rawoutput("<tr class='trhead'><th scope='col'>$contract</th><th scope='col'>$progress</th><th scope='col'>$status</th></tr>");
    $ready = false;
    foreach ($rows as $i => $row) {
        $text = contracts_goal_text($row['kind'], $row['target']);
        rawoutput("<tr class='" . ($i % 2 ? "trdark" : "trlight") . "'><td>");
        output_notl("`&%s`0", $text);
        rawoutput("</td><td>");
        output_notl("%s", sprintf_translate('%s of %s', number_format($row['progress']), number_format($row['target'])));
        rawoutput("</td><td>");
        $color = $row['collected'] ? '`7' : ($row['done'] ? '`@' : '`4');
        output_notl("%s%s`0", $color, contracts_status_text($row));
        if ($row['done'] && !$row['collected']) {
            $ready = true;
            $kind = $row['kind'];
            rawoutput("<br><form action='runmodule.php?module=contracts&op=collect' method='POST'" . resurrection_presentation("inline-form") . ">");
            rawoutput(resurrection_action_fields('contracts-collect-' . $kind, (string)$id));
            rawoutput("<input type='hidden' name='goal' value='" . htmlspecialchars($kind, ENT_QUOTES, 'UTF-8') . "'>");
            $button = translate_inline('Collect');
            $label = sprintf_translate('Collect the reward for: %s', $text);
            rawoutput("<input type='submit' class='button' value=\"" . htmlspecialchars($button, ENT_QUOTES, 'UTF-8')
                . "\" aria-label=\"" . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . "\">");
            rawoutput("</form>");
        }
        rawoutput("</td></tr>");
    }
    rawoutput("</table>");
    if ($ready) { addnav("", "runmodule.php?module=contracts&op=collect"); }
    $reward = contracts_reward((int)$session['user']['level']);
    output("`n`7Each contract you collect pays `^%s`7 gold and `^%s`7 experience at your level.`0`n", number_format($reward['gold']), number_format($reward['exp']));
    $gems = contracts_setting_int('bonusgems', 0, 10);
    if ($gems > 0) {
        $paid = (string)get_module_pref('bonus', 'contracts', $id) === '1';
        if ($gems === 1) {
            output("`7Collect every contract of the day and the board adds a bonus of `^1`7 gem, once a day.`0 ");
        } else {
            output("`7Collect every contract of the day and the board adds a bonus of `^%s`7 gems, once a day.`0 ", number_format($gems));
        }
        output($paid ? "`@Today's bonus is paid.`0`n" : "`7Today's bonus is not paid yet.`0`n");
    }
    if (isset(contracts_goals($id)['bank'])) {
        output("`7A deposit counts while the gold stays in the bank: gold you take out and put back counts once.`0`n");
    }
    output("`7Contracts you have not collected are lost when your next new day begins.`0`n");
}
