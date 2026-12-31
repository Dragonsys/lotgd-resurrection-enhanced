<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Flirting with, or visiting, the player's partner in the inn (inn.php?op=flirt): GET shows the choices, or for a married
// player asks whether to visit; a protected POST does the visit, once a day. The visit is in lib/inn_lovers.php and
// lib/inn/inn_lovers_violet.php and inn_lovers_seth.php. The text keeps the translation schema the module had.
require_once __DIR__ . '/../inn_lovers.php';

tlschema("module-lovers");
try {
	if (array_diff(array_keys($_GET), ['op','act','c']) !== []) throw new InvalidArgumentException('Unexpected query.');
	if (isset($_GET['act'])) throw new InvalidArgumentException('Unexpected path.');
	$loverState = resurrection_lovers_state();
	$loverContext = hash('sha256', json_encode($loverState, JSON_THROW_ON_ERROR));
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		resurrection_consume_action('inn-lovers', $loverContext);
		// handle_event() marks every request it sees; it is not a field the player sent.
		unset($_POST['i_am_a_hack']);
		if (array_diff(array_keys($_POST), ['csrf_token','action_token','action','flirt']) !== []) throw new InvalidArgumentException('Unexpected form field.');
		// PHP collapses repeated scalar form keys; reject ambiguity before choosing an effect.
		$loverKeys = [];
		foreach (explode('&', file_get_contents('php://input')) as $field) {
			$key = urldecode(explode('=', $field, 2)[0]);
			if (isset($loverKeys[$key])) throw new InvalidArgumentException('Repeated form field.');
			$loverKeys[$key] = true;
		}
		$married = (int)$session['user']['marriedto'] === INT_MAX;
		\Resurrection\Http\Input::choice($_POST, 'action', [$married ? 'visit' : 'flirt'], '');
		$loverChoice = null;
		if ($married) {
			if (isset($_POST['flirt'])) throw new InvalidArgumentException('Married visit has no flirt choice.');
		} else {
			$loverChoice = \Resurrection\Http\Input::integer($_POST, 'flirt', 0, 1);
			if ($loverChoice < 1 || $loverChoice > 7) throw new InvalidArgumentException('Invalid flirt choice.');
		}
		resurrection_player_mutation(function () use ($loverState, $loverChoice) {
			if (resurrection_lovers_state() !== $loverState) throw new DomainException('Lovers state changed.');
			resurrection_lovers_story($loverChoice);
		});
	} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
		if ((int)$session['user']['marriedto'] === INT_MAX) {
			output('Spend some time with %s`0?', get_partner());
			resurrection_lovers_form('Visit', null);
		} else {
			resurrection_lovers_story(null);
		}
	} else {
		resurrection_require_post();
	}
} catch (InvalidArgumentException $error) {
	resurrection_lovers_refuse(400, 'Invalid Lovers action. Nothing was changed.');
} catch (DomainException $error) {
	resurrection_lovers_refuse(409, 'Lovers is unavailable. Nothing was changed.');
} catch (Throwable $error) {
	\Resurrection\Http\FailureLog::record($error); resurrection_lovers_refuse(500, 'Lovers interaction was not completed. Nothing was changed.');
}
tlschema();
