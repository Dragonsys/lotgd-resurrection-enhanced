<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/getready.php");

tlschema("getready");

checkday();
// The village's own rule: the dead are sent to the Shades.
if (!$session['user']['alive']) redirect("shades.php");
// The village the player is in may hide the forest or a shop (the villages module does, for its capital and its other villages): the villagetext
// hooks run here too, so that their blocked navs are blocked on this page as on the village (maintenance task 106, #72).
tlschema("village");
require_once("lib/village_texts.php");
resurrection_village_texts();
tlschema();
page_header("Get Ready for the Forest");

// The healer's price (1.1.2's formula and its healmultiply hook), worked out by the server; a POST is bound to it.
$cost = resurrection_healer_cost();
$done = null;
if (resurrection_service_posted()) {
	try {
		$choice = resurrection_getready_request();
		resurrection_consume_action('getready', resurrection_getready_context($cost));
		$done = $choice + ['healed'=>0, 'paid'=>0, 'deposited'=>0];
		if ($choice['heal'] || $choice['deposit']) {
			$done = $choice + resurrection_player_mutation(fn () => resurrection_getready_run($choice['heal'], $choice['deposit'], $choice['keep']));
		}
	} catch (Throwable $error) { resurrection_service_failure($error, 'the get-ready page'); }
	$cost = resurrection_healer_cost();
}

// Plain text for a label or a button: translated, formatted and escaped, with no colour codes.
$plain = static fn (string $text, ...$args): string =>
	htmlspecialchars(sprintf(translate_inline($text), ...$args), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

output("`@You stop on the square to take stock before you head into the forest.`0`n`n");

if ($done !== null) {
	if (!$done['heal'] && !$done['deposit']) {
		output("`3You chose nothing, so nothing changed.`n");
	}
	if ($done['heal']) {
		output("`3The healer's potion heals you for `^%s`3 hit points, and you pay `^%s`3 gold.`n", $done['healed'], $done['paid']);
	}
	if ($done['deposit']) {
		if ($done['deposited'] > 0 && $session['user']['goldinbank'] >= 0) {
			output("`3You deposit `^%s`3 gold. The bank now holds `^%s`3 gold, and you carry `^%s`3.`n", $done['deposited'], $session['user']['goldinbank'], $session['user']['gold']);
		} elseif ($done['deposited'] > 0) {
			output("`3You pay `^%s`3 gold of your debt. You still owe the bank `\$%s`3 gold, and you carry `^%s`3.`n", $done['deposited'], abs($session['user']['goldinbank']), $session['user']['gold']);
		} else {
			output("`3You had no gold to deposit beyond the `^%s`3 you keep.`n", $done['keep']);
		}
	}
	output_notl("`n");
}

$gold = (int)$session['user']['gold'];
$bank = (int)$session['user']['goldinbank'];
$hitpoints = (int)$session['user']['hitpoints'];
$maxhitpoints = (int)$session['user']['maxhitpoints'];
$hurt = $hitpoints < $maxhitpoints;
$canheal = $hurt && $gold >= $cost;

if ($bank >= 0) {
	output("`3You carry `^%s`3 gold, the bank holds `^%s`3 for you, and you have `^%s`3 of `^%s`3 hit points.`n`n", $gold, $bank, $hitpoints, $maxhitpoints);
} else {
	output("`3You carry `^%s`3 gold, you owe the bank `\$%s`3, and you have `^%s`3 of `^%s`3 hit points.`n`n", $gold, abs($bank), $hitpoints, $maxhitpoints);
}

// One form, one confirmation: the healer is paid first, then the bank is given what is left.
// A village that hides a shop (the capital of the villages module hides both) does not list its wares either.
$shops = [];
foreach ([[['weapon', "Weapon", "Damage"], 'weapons.php'], [['armor', "Armor", "Defense"], 'armor.php']] as [$shop, $link]) {
	if (!is_blocked($link)) $shops[] = $shop;
}
$formopen = $canheal || $gold > 0;
if ($formopen) {
	output_notl("`0");
	addnav("", "getready.php");
	rawoutput("<form method='POST' action='getready.php'>" . resurrection_action_fields('getready', resurrection_getready_context($cost)));
}

output("`^`bThe healer`b`0`n");
if ($canheal) {
	rawoutput("<p><label for='getready-heal'><input type='checkbox' id='getready-heal' name='heal' value='1' checked> "
		. $plain("Heal to full: %s hit points back for %s gold", $maxhitpoints - $hitpoints, $cost) . "</label></p>");
} elseif ($hurt) {
	output("`3A complete heal costs `^%s`3 gold and you carry `^%s`3, which is `^%s`3 short. The healer also sells smaller potions.`n", $cost, $gold, $cost - $gold);
} else {
	output("`3You are at full health, so there is nothing to heal.`n");
}
foreach ($companions as $companion) {
	if (is_array($companion) && resurrection_companion_heal_cost($companion) !== null) {
		output("`3Your companion `&%s`3 is hurt; the healer heals companions one at a time, from the healer's hut below.`n", $companion['name']);
	}
}

output("`n`^`bThe bank`b`0`n");
if ($gold > 0) {
	$preview = resurrection_getready_outcome($gold, $bank, $hitpoints, $maxhitpoints, $cost, $canheal, true, 0);
	$label = $bank >= 0 ? "Deposit the gold you carry" : "Pay off your debt with the gold you carry";
	rawoutput("<p><label for='getready-deposit'><input type='checkbox' id='getready-deposit' name='deposit' value='1' checked> "
		. $plain($label) . "</label></p>");
	rawoutput("<p><label for='getready-keep'>" . $plain("Gold to keep in hand:") . "</label> "
		. "<input id='getready-keep' name='keep' value='0' size='6' maxlength='10' inputmode='numeric' autocomplete='off'></p>");
	if ($canheal) {
		output("`3The healer is paid first: after the potion you carry `^%s`3 gold.`n", $gold - $cost);
	}
	if ($preview['bank'] >= 0) {
		output("`3Depositing all of it would put the bank at `^%s`3 gold. Enter a number to keep some in hand.`n", $preview['bank']);
	} else {
		output("`3Depositing all of it would leave you `\$%s`3 gold in debt to the bank. Enter a number to keep some in hand.`n", abs($preview['bank']));
	}
} else {
	output("`3You carry no gold, so there is nothing to deposit.`n");
}

if ($formopen) {
	output_notl("`0");
	rawoutput("<p><button type='submit' class='" . resurrection_button_class(true) . "'>" . $plain("Get ready") . "</button></p></form>");
} elseif ($shops !== []) {
	output("`n`3There is nothing to do here but to look at the shops, below.`n");
} else {
	output("`n`3There is nothing to do here.`n");
}

// The shops: what each has that is better than your own, as the shop itself marks it. The purchase stays in the shop.
if ($shops !== []) {
	output("`n`^`bThe shops`b`0`n");
	rawoutput("<table border='0' cellpadding='0'>");
	$needs = [];
	$tradeins = [];
	foreach ($shops as [$kind, $kindlabel, $statlabel]) {
		$shop = resurrection_equipment_shop($kind);
		$upgrades = resurrection_equipment_upgrades($shop);
		$tradeins[$kind] = $upgrades['tradein'];
		rawoutput("<tr class='trhead'><td>");
		output_notl("`b%s`b", translate_inline($kindlabel));
		rawoutput("</td><td align='center'>");
		output_notl("`b%s`b", translate_inline($statlabel));
		rawoutput("</td><td align='right'>");
		output_notl("`b%s`b", translate_inline("Cost"));
		rawoutput("</td></tr>");
		$listed = 0;
		foreach (['now', 'bank', 'short'] as $slot) {
			$row = $upgrades[$slot];
			if ($row === null || ($slot === 'short' && $listed > 0)) continue;
			rawoutput("<tr class='" . ($listed % 2 == 1 ? "trlight" : "trdark") . "'><td>");
			output_notl("`&%s`0", $row[$shop['name']]);
			rawoutput(resurrection_equipment_mark($shop, $row, $upgrades['tradein'], true));
			rawoutput("</td><td align='center'>");
			output_notl("`&%s`0", $row[$shop['stat']]);
			rawoutput("</td><td align='right'>");
			if (isset($row['alternatetext']) && $row['alternatetext'] > "") {
				output("`&%s`0", $row['alternatetext']);
			} else {
				output_notl("`&%s`0", $row['value']);
			}
			rawoutput("</td></tr>");
			if ($slot === 'now') $needs[] = [$row[$shop['name']], resurrection_getready_needed($row, $upgrades['tradein'])];
			++$listed;
		}
		if ($listed == 0) {
			rawoutput("<tr class='trdark'><td colspan='3'>");
			output("`3Nothing better is on offer for you.`0");
			rawoutput("</td></tr>");
		}
	}
	rawoutput("</table>");
	if (isset($tradeins['weapon'], $tradeins['armor'])) {
		output("`3Trade-in value: weapon `^%s`3 gold, armor `^%s`3 gold. A shop buys with the gold in your hand, so buy before you deposit.`n", $tradeins['weapon'], $tradeins['armor']);
	} else {
		output("`3A shop buys with the gold in your hand, so buy before you deposit.`n");
	}
	foreach ($needs as [$name, $needed]) {
		output("`3To buy the `&%s`3 after the deposit, keep at least `^%s`3 gold in hand.`n", $name, $needed);
	}
}

tlschema("nav");
villagenav();
addnav("F?Into the Forest", "forest.php");
addnav("Visit");
addnav("H?Healer's Hut", "healer.php?return=village.php");
addnav("B?Ye Olde Bank", "bank.php");
addnav("W?MightyE's Weaponry", "weapons.php");
addnav("A?Pegasus Armor", "armor.php");
tlschema();
output_notl("`0");
page_footer();
