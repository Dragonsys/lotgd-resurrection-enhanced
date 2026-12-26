<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Choosing a home village (maintenance task 147, issue #210). A player standing in a village they may choose, and do not
 * call home, follows the link "Make this my home" in the village's navigation to this page. The page says what the change
 * costs and asks before it acts, on a page from the server (resurrection_staff_question(), as every player's action that
 * cannot be undone for free asks). The change is a POST with the page's token and a one-use token bound to the village and
 * to what the change costs, and the server decides everything again: who may choose which village, what it costs and
 * whether the player can pay. The price (or the free change) and the new home are one transaction.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../../lib/player_mutation.php';
require_once __DIR__ . '/../../lib/admin_table.php';

const VILLAGES_HOME_SCOPE = 'villages-home';

/** A refused request in the game's frame, with the village as the way out. */
function villages_home_refuse(int $status, string $message): never {
	resurrection_refuse_page($status, $message, 'Home village', $message);
}

function villages_home_run(): void {
	global $session;
	$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	if (empty($session['user']['alive'])) {
		if ($post) villages_home_refuse(409, 'The dead have no home to move. Nothing was changed.');
		redirect('shades.php');
	}
	// The page's own form posts these and nothing more (a link to the page may carry the navigation's own counter).
	if ($post && (array_diff(array_keys($_GET), ['module', 'op']) !== [] || array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'confirmed']) !== [])) {
		villages_home_refuse(400, 'That request could not be used. Nothing was changed.');
	}
	if ((string)$session['user']['badguy'] !== '' || (string)$session['user']['specialinc'] !== '' || villages_trip() !== null) {
		villages_home_refuse(409, 'You are in the middle of something. Nothing was changed.');
	}
	$here = (string)$session['user']['location'];
	$row = villages_row_by_name($here);
	if ($row === null || !villages_row_is_place($row)) villages_home_refuse(404, 'There is no village here to make your home. Nothing was changed.');
	$home = villages_home();
	if ($here === $home) villages_home_refuse(409, 'This village is already your home. Nothing was changed.');
	if (!villages_may_settle($row, (string)($session['user']['race'] ?? ''), $home)) {
		villages_home_refuse(403, 'You cannot make this village your home. Nothing was changed.');
	}
	$cost = villages_settle_cost((int)$session['user']['dragonkills'], villages_last_free_move());
	$context = (int)$row['villageid'] . '|' . ($cost['usesfree'] ? 'free' : $cost['gold'] . ':' . $cost['gems']);
	if ($post) resurrection_consume_action(VILLAGES_HOME_SCOPE, $context);
	$affordable = (int)$session['user']['gold'] >= $cost['gold'] && (int)$session['user']['gems'] >= $cost['gems'];
	page_header('Home village');
	if (!$affordable) villages_home_too_dear($here, $cost, $post);
	resurrection_staff_question(VILLAGES_HOME_LINK, 'Home village', sprintf_translate('Make %s your home?', $here), $here, villages_home_lines($cost, $home),
		translate_inline('Make it my home'), 'village.php', [VILLAGES_HOME_SCOPE, $context]);
	try {
		resurrection_player_mutation(static function () use ($here) {
			$row = villages_row_by_name($here);
			if ($row === null || !villages_row_is_place($row)) throw new DomainException('That village is no place now.');
			villages_settle_in($row);
		});
	} catch (DomainException $error) {
		villages_home_refuse(409, 'Your home could not be changed: something changed while you were asking. Nothing was changed.');
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		villages_home_refuse(500, 'Your home was not changed.');
	}
	output("`c`b`&%s`0`b`c`n", $here);
	output("`@%s is now your home.`0`n`n", $here);
	if ($cost['usesfree']) output("`7That change cost you nothing. Your next free change comes after you slay the dragon again.`0`n");
	elseif (!$cost['free']) output("`7It cost you %s.`0`n", villages_settle_price_text($cost['gold'], $cost['gems']));
	require_once 'lib/villagenav.php';
	villagenav();
	page_footer();
	exit;
}

/**
 * What the question tells the player besides the village's name: what the change costs, and what it means for them.
 * @param array{usesfree: bool, free: bool, gold: int, gems: int, pricegold: int, pricegems: int} $cost
 * @return list<string>
 */
function villages_home_lines(array $cost, string $oldhome): array {
	$lines = [];
	if ($cost['usesfree']) {
		$lines[] = translate_inline('It costs nothing: the first time you change your home after each dragon you slay is free, and this is your free change.');
		if ($cost['pricegold'] > 0 || $cost['pricegems'] > 0) {
			$lines[] = sprintf_translate('Any change after this one costs %s, until you slay the dragon again.', villages_settle_price_text($cost['pricegold'], $cost['pricegems']));
		}
	} elseif ($cost['free']) {
		$lines[] = translate_inline('It costs nothing.');
	} else {
		$lines[] = sprintf_translate('It costs %s. You have used your free change since your last dragon kill, so this one is paid; the next free change comes after you slay the dragon again.', villages_settle_price_text($cost['gold'], $cost['gems']));
	}
	$lines[] = sprintf_translate('%s stops being your home. Villages hide some places from a visitor, such as the training grounds, and those places close to you there and open to you here. Your race and what it gives you stay as they are.', $oldhome);
	return $lines;
}

/**
 * The page for a player who cannot pay: the price, what they have, and the way back. Nothing can be done from it.
 * @param array{usesfree: bool, free: bool, gold: int, gems: int, pricegold: int, pricegems: int} $cost
 */
function villages_home_too_dear(string $here, array $cost, bool $post): never {
	global $session;
	if ($post) http_response_code(409);
	output("`c`b`&%s`0`b`c`n", $here);
	output("`7Making %s your home costs %s, because you have already used your free change since your last dragon kill.`n", $here, villages_settle_price_text($cost['gold'], $cost['gems']));
	output("`\$You have %s and cannot afford it. Nothing was changed.`0`n`n", villages_settle_price_text((int)$session['user']['gold'], (int)$session['user']['gems']));
	output("`7Your next free change comes after you slay the dragon again.`0`n");
	require_once 'lib/villagenav.php';
	villagenav();
	page_footer();
	exit;
}
