<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/** The fight types a module stores in `accounts.badguy` that the game knows to be a module's: the villages module's travel ambush. */
const RESURRECTION_MODULE_FIGHT_TYPES = ['travel'];

/**
 * A fight a module began and left behind (maintenance task 106, issue #72).
 *
 * A module may fight with the game's battle engine (`lib/battle.php`) and store the fight in `accounts.badguy`, with a type
 * in the fight's options (the villages module's travel ambush stores `travel`). 1.1.2 never read that value outside the
 * module, so a module that did not clear it after the victory, the defeat or the escape left nothing to notice.
 * Resurrection reads `badguy` before the forest, training, the graveyard, the Dragon, PvP and Ramius, and refuses any
 * stored fight that no route continues, so a player was locked out of the forest after a travel fight.
 *
 * The module's own pages are `runmodule.php`, which is where its fight continues. A request for any other page of the
 * game, with the player signed in and the page not one of the pop-up windows, means that the module's fight is over:
 * the stored fight is cleared, in the session and in the account, before the page reads it. Only a fight of a type
 * listed above is cleared; the game's own fights, one in the Dragon's older shape and a value no route reads (which
 * staff repair) are never touched.
 */
function resurrection_discard_left_module_fight(): void {
	global $session, $SCRIPT_NAME;
	if (empty($session['user']['loggedin']) || (int)($session['user']['acctid'] ?? 0) <= 0) return;
	$stored = $session['user']['badguy'] ?? '';
	if (!is_string($stored) || $stored === '' || !str_contains($stored, 'type')) return;
	if (in_array($SCRIPT_NAME, ['runmodule.php', 'badnav.php', 'motd.php', 'mail.php', 'petition.php'], true)) return;
	$state = \Resurrection\Security\ScalarState::read($stored);
	if (!is_array($state) || !is_array($state['enemies'] ?? null) || !is_array($state['options'] ?? null)) return;
	if (!in_array($state['options']['type'] ?? null, RESURRECTION_MODULE_FIGHT_TYPES, true)) return;
	db_query('UPDATE ' . db_prefix('accounts') . " SET badguy='' WHERE acctid=? AND badguy=?", true,
		[(int)$session['user']['acctid'], $stored]);
	$session['user']['badguy'] = '';
}
