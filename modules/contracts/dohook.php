<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
function contracts_dohook_private($hookname,$args){
	require_once("modules/contracts/misc_functions.php");
	global $session;
	// The F.A.Q. may be read by a visitor who is not signed in: its entries do not depend on a player.
	if ($hookname === "faq-entries") {
		if (!is_array($args)) $args = [];
		$args['entries'] = array_merge(is_array($args['entries'] ?? null) ? $args['entries'] : [], contracts_faq_entries());
		// Maintenance task 126 (issue #192): the questions are a page of the F.A.Q. of their own, with a table of contents.
		$args['page'] = true;
		$args['pagetitle'] = contracts_faq_page_title();
		return $args;
	}
	if (empty($session['user']['acctid'])) return $args;
	$id = (int)$session['user']['acctid'];
	switch($hookname){
	case "newday":
		// A new day: fresh contracts, no progress, and whatever was not collected is gone.
		try {
			contracts_draw();
			if (contracts_goals($id) !== []) {
				output("`n`^Contracts for the day are posted on the board in the village.`0`n");
			}
		} catch (Throwable $error) {
			// The new day goes on without them.
			error_log('Daily contracts could not draw the day: ' . get_class($error));
		}
		break;
	case "village":
		if (empty($session['user']['alive'])) break;
		contracts_ensure_today();
		$ready = contracts_ready_count($id);
		tlschema($args['schemas']['infonav']);
		addnav($args['infonav']);
		tlschema();
		if ($ready > 0) {
			addnav(array("K?Contract Board (%s to collect)", $ready), "runmodule.php?module=contracts");
		} else {
			addnav("K?Contract Board", "runmodule.php?module=contracts");
		}
		break;
	case "forestwin":
	case "forestevent":
	case "bankdeposit":
	case "pvpwin":
	case "bountyclaimed":
		// The player whose request this is. A count never undoes the action it follows: a failure is logged only.
		if (isset($args['acctid']) && (int)$args['acctid'] !== $id) break;
		try {
			contracts_on_hook($hookname, $id, is_array($args) ? $args : []);
		} catch (Throwable $error) {
			error_log('Daily contracts could not count ' . $hookname . ': ' . get_class($error));
		}
		break;
	}
	return $args;
}
?>
