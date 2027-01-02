<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready
require_once __DIR__ . '/module_declarations.php';
use Resurrection\Game\ModuleDeclaration;

/**
 * The fight types the installed modules declare (`fight_types` in a module's `_getmoduleinfo()`; maintenance task 173,
 * issue #281: the game kept the one type, the villages module's `travel`, in a list of its own until then). A module
 * that is switched off is read too, because a fight it left behind has to be cleared whether or not the module is on;
 * with $installed false only the modules that are on count, which is what the game accepts as a fight to continue
 * (ForestCombatState::read(), maintenance task 175). ModuleDeclaration checks each declaration, and never accepts a
 * type the game uses for its own fights.
 *
 * @return list<string>
 */
function resurrection_module_fight_types(bool $installed = true): array {
	$types = [];
	foreach (resurrection_module_declarations(ModuleDeclaration::FIGHT_TYPES, $installed) as $declared) {
		array_push($types, ...ModuleDeclaration::fightTypes($declared));
	}
	return array_values(array_unique($types));
}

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
 * that a module declares is cleared; the game's own fights, one in the Dragon's older shape and a value no route reads
 * (which staff repair) are never touched. The check is cheap for a player who has no such fight: it looks at the stored
 * value first, and reads the modules' declarations only when the stored fight is of a type the game does not use for
 * its own, so a fight in the forest or at the training yard never loads a module.
 */
function resurrection_discard_left_module_fight(): void {
	global $session, $SCRIPT_NAME;
	if (empty($session['user']['loggedin']) || (int)($session['user']['acctid'] ?? 0) <= 0) return;
	$stored = $session['user']['badguy'] ?? '';
	if (!is_string($stored) || $stored === '' || !str_contains($stored, 'type')) return;
	if (in_array($SCRIPT_NAME, ['runmodule.php', 'badnav.php', 'motd.php', 'mail.php', 'petition.php'], true)) return;
	$state = \Resurrection\Security\ScalarState::read($stored);
	if (!is_array($state) || !is_array($state['enemies'] ?? null) || !is_array($state['options'] ?? null)) return;
	$type = $state['options']['type'] ?? null;
	if (!is_string($type) || $type === '' || in_array($type, ModuleDeclaration::CORE_FIGHT_TYPES, true)) return;
	try {
		if (!in_array($type, resurrection_module_fight_types(), true)) return;
	} catch (RuntimeException) {
		return;
	}
	db_query('UPDATE ' . db_prefix('accounts') . " SET badguy='' WHERE acctid=? AND badguy=?", true,
		[(int)$session['user']['acctid'], $stored]);
	$session['user']['badguy'] = '';
}
