<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The module's page, runmodule.php?module=villages. Its operations: the roads (travel), a fight on the road (fight, flee and the player's special abilities, specialty),
 * finishing a journey (continue), and the staff editor (editor). Anything else is refused. The module's help is its questions on the F.A.Q.'s page of module
 * questions (the hook `faq-entries`); the page of its own that this file once served is gone (maintenance task 123).
 */
function villages_run_private(){
	global $session;
	require_once("modules/villages/functions.php");
	$op = httpget('op');
	if ($op === false || $op === null) $op = '';
	// A roadside event runs under this page with operations of its own (op=give and the like), which its module checks.
	if ((string)($session['user']['specialinc'] ?? '') !== '' || (string)httpget('eventhandler') !== '') {
		require_once("modules/villages/travel.php");
		villages_travel_run('travel');
		return;
	}
	if (!is_string($op) || !in_array($op, ['', 'travel', 'fight', 'flee', 'specialty', 'continue', 'editor'], true)) {
		villages_refuse(400, 'Invalid travel request. Nothing was changed.');
	}
	if ($op === 'editor') {
		require_once("modules/villages/editor.php");
		villages_editor_run();
		return;
	}
	require_once("modules/villages/travel.php");
	villages_travel_run($op === '' ? 'travel' : $op);
}

/**
 * A refused request in the game's frame (no dead ends): the status and message, and one way out. Without one, the village
 * (the Shades for the dead).
 * @param array{0: string, 1: string}|null $way
 */
function villages_refuse(int $status, string $message, ?array $way = null): never {
	resurrection_refuse_page($status, $message, "Travel", $message, $way);
}
