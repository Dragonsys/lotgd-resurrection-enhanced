<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/haunt_authority.php';
require_once __DIR__ . '/restore_authority.php';

/** The favor Ramius takes for a resurrection when the realm has not changed it (the setting resurrectionfavor). */
const RESURRECTION_RESURRECTION_COST_DEFAULT = 100;

/**
 * The favor a resurrection costs in this realm (Maintenance task 156, issue #42): the bounded setting resurrectionfavor
 * (range in lib/settings.php), 100 unless an administrator changed it. The button, the check, the deduction, the favor
 * meter and the panel all ask here.
 */
function resurrection_resurrection_cost(): int {
	return (int)getsetting('resurrectionfavor', RESURRECTION_RESURRECTION_COST_DEFAULT);
}

/**
 * Maintenance task 65 (issue #26): the graveyard's favor meter. The dead player's favor with the overlord of death, a
 * bar toward the resurrection's price (100 favor unless the realm changed it, resurrection_resurrection_cost()), and each
 * favor action with its cost and whether the favor covers it: restoring the soul (its price from
 * resurrection_restore_price(), not needed at a full soul), haunting a foe (RESURRECTION_HAUNT_COST) and the resurrection. Only shows what the actions themselves check; it changes nothing.
 *
 * @return string the meter's HTML, empty for the living
 */
function resurrection_favor_meter(): string {
	global $session;
	if (!empty($session['user']['alive'])) return '';
	$resurrectionPrice = resurrection_resurrection_cost();
	$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$favor = max(0, (int)$session['user']['deathpower']);
	$overlord = sanitize((string)getsetting('deathoverlord', '`$Ramius'));
	$restore = resurrection_restore_price((int)$session['user']['level'], (int)$session['user']['soulpoints'])['cost'];
	$actions = [
		[translate_inline('Restore your soul', 'graveyard'), max(0, $restore), $restore <= 0],
		[translate_inline('Haunt a foe', 'graveyard'), RESURRECTION_HAUNT_COST, false],
		[translate_inline('Resurrection', 'graveyard'), $resurrectionPrice, false],
	];
	$rows = '';
	foreach ($actions as [$name, $cost, $unneeded]) {
		if ($unneeded) { $class = 'rz-favor-unneeded'; $status = translate_inline('Not needed', 'graveyard'); }
		elseif ($favor >= $cost) { $class = 'rz-favor-ready'; $status = translate_inline('Enough favor', 'graveyard'); }
		else { $class = 'rz-favor-short'; $status = sprintf(translate_inline('%s more needed', 'graveyard'), $cost - $favor); }
		$price = $unneeded ? '' : sprintf(translate_inline('%s favor', 'graveyard'), $cost);
		$rows .= "<li class='$class'><span class='rz-favor-action'>" . $h($name) . "</span> <span class='rz-favor-cost'>" . $h($price)
			. "</span> <span class='rz-favor-status'>" . $h($status) . '</span></li>';
	}
	$title = sprintf(translate_inline('Favor with %s', 'graveyard'), $overlord);
	return "<div class='rz-favor'><p class='rz-favor-total'>" . $h($title) . ": <strong>$favor</strong></p>"
		. "<progress class='rz-favor-bar' max='" . $resurrectionPrice . "' value='" . min($favor, $resurrectionPrice) . "' aria-hidden='true'></progress>"
		. "<ul class='rz-favor-costs'>$rows</ul></div>";
}
