<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
function contracts_run_private(){
	require_once("modules/contracts/misc_functions.php");
	require_once("modules/contracts/board.php");
	global $session;
	$id = (int)$session['user']['acctid'];
	$op = httpget('op');
	if ($op === false) { $op = ''; }
	try {
		if (!is_string($op) || !in_array($op, ['', 'collect'], true)) { throw new InvalidArgumentException(); }
		if (empty($session['user']['alive'])) { contracts_refuse(409, 'The dead take no contracts. Nothing was changed.'); }
		$kind = '';
		if ($op === 'collect') {
			// Collecting pays, so it is a POST with a one-use token of its own for each contract: a repeated form is refused.
			if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'goal']) !== []) { throw new InvalidArgumentException(); }
			$kind = \Resurrection\Http\Input::choice($_POST, 'goal', CONTRACTS_KINDS, '');
			resurrection_consume_action('contracts-collect-' . $kind, (string)$id);
		}
	} catch (InvalidArgumentException $error) { contracts_refuse(400, 'Invalid contract request. Nothing was changed.'); }
	page_header("The Contract Board");
	contracts_ensure_today();
	output("`c`b`&The Contract Board`0`b`c`n");
	output("A weathered board by the well is pinned with notices from the villagers, each wanting something done before nightfall.");
	output("Each new day the board puts up fresh ones, and takes the rest down.`n`n");
	if ($op === 'collect') {
		try { $paid = contracts_collect($kind); }
		catch (DomainException $error) { contracts_refuse(409, 'The contract was not collected. Nothing was changed.'); }
		if ($paid['result'] === 'paid') {
			output("`@You take the notice down and carry it to the clerk, who counts out your reward: `^%s`@ gold and `^%s`@ experience.`0`n", number_format($paid['gold']), number_format($paid['exp']));
			if ($paid['gems'] > 0) {
				if ($paid['gems'] === 1) {
					output("`@That was the last contract of the day, and the clerk adds a bonus: `^1`@ gem.`0`n");
				} else {
					output("`@That was the last contract of the day, and the clerk adds a bonus: `^%s`@ gems.`0`n", number_format($paid['gems']));
				}
			}
			output_notl("`n");
		} elseif ($paid['result'] === 'already') {
			output("`7The clerk shakes his head: that contract was already collected. Nothing more was paid.`0`n`n");
		} else {
			contracts_refuse(409, 'That contract is not finished, or is not on the board today. Nothing was changed.');
		}
	}
	contracts_board_page();
	addnav("Contracts");
	addnav("R?Refresh the board", "runmodule.php?module=contracts");
	require_once("lib/villagenav.php");
	villagenav();
	page_footer();
}

/**
 * A refused contract request in the game's frame (no dead ends): the status and message, and one way out, the contract
 * board, whose GET only shows it; the Shades for the dead.
 */
function contracts_refuse(int $status, string $message): never {
	global $session;
	resurrection_refuse_page($status, $message, "The Contract Board", $message,
		!empty($session['user']['alive']) ? ['Return to the contract board', 'runmodule.php?module=contracts'] : null);
}
?>
