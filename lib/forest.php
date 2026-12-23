<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// addnews ready
// translator ready
// mail ready
require_once("lib/villagenav.php");

function forest($noshowmessage=false) {
	global $session,$playermount;
	tlschema("forest");
//	mass_module_prepare(array("forest", "validforestloc"));
	addnav("Heal");
	addnav("H?Healer's Hut","healer.php");
	addnav("Fight");
	resurrection_forest_search_navs();
	addnav("Other");
	villagenav();
	// Maintenance task 64 (#27): forest fights left in the last hour before the new day are about to be lost.
	rawoutput(resurrection_fights_left_warning());
	if ($noshowmessage!=true){
		output("The Forest, home to evil creatures and evildoers of all sorts.`n`n");
		output("The thick foliage of the forest restricts your view to only a few yards in most places.");
		output("The paths would be imperceptible except for your trained eye.");
		output("You move as silently as a soft breeze across the thick moss covering the ground, wary to avoid stepping on a twig or any of the numerous pieces of bleached bone that populate the forest floor, lest you betray your presence to one of the vile beasts that wander the forest.`n");
		modulehook("forest-desc");
	}
	if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'forest.php') resurrection_forest_search_buttons();
	modulehook("forest", array());
	module_display_events("forest", "forest.php");
	tlschema();
}

/**
 * The forest's ways to look for a fight (maintenance task 45), in the order 1.1.2's forest() added their navs:
 * [nav label, op, type]. Slumming comes from level 2, Suicidally where the settings allow it, and the Green Dragon at
 * level 15 until the player has seen it, all in a place that has a forest.
 *
 * @return list<array{0: string, 1: string, 2: string}>
 */
function resurrection_forest_searches(): array {
	global $session;
	$list = [["L?Look for Something to Kill", "search", ""]];
	if ($session['user']['level']>1) $list[] = ["S?Go Slumming", "search", "slum"];
	$list[] = ["T?Go Thrillseeking", "search", "thrill"];
	if (getsetting("suicide", 0) && getsetting("suicidedk", 10) <= $session['user']['dragonkills']) {
		$list[] = ["*?Search `\$Suicidally`0", "search", "suicide"];
	}
	if ($session['user']['level']>=15  && $session['user']['seendragon']==0){
		// Only put the green dragon link if we are a location which
		// should have a forest.   Don't even ask how we got into a forest()
		// call if we shouldn't have one.   There is at least one way via
		// a superuser link, but it shouldn't happen otherwise.. We just
		// want to make sure however.
		$isforest = 0;
		$vloc = modulehook('validforestloc', array());
		foreach($vloc as $i=>$l) {
			if ($session['user']['location'] == $i) {
				$isforest = 1;
				break;
			}
		}
		if ($isforest || count($vloc)==0) $list[] = ["G?`@Seek Out the Green Dragon", "dragon", ""];
	}
	return $list;
}

/** A search's link, the URL its nav and its button's data-rz-nav carry. */
function resurrection_forest_search_url(string $op, string $type): string {
	return "forest.php?op=".$op.($type === "" ? "" : "&type=".$type);
}

/** The searches' navs, as 1.1.2's forest() added them. */
function resurrection_forest_search_navs(): void {
	foreach (resurrection_forest_searches() as [$label, $op, $type]) addnav($label, resurrection_forest_search_url($op, $type));
}

/**
 * The searches as buttons on the page (maintenance task 45): one click looks for a fight, where the search link first
 * showed a page with the one button that posts it. Each is that same form, with its action token. None while the day
 * has rolled over (the link begins the new day) or the forest refuses the player (dead, in a fight or an event); the
 * searches need a forest fight left, the Green Dragon does not. The links stay; data-rz-nav lets the menu's link and
 * hotkey press the button. Returns whether any button was shown.
 */
function resurrection_forest_search_buttons(): bool {
	global $session;
	require_once __DIR__ . '/forest_combat.php';
	if (resurrection_forest_day_rolled_over() || is_new_day()) return false;
	try { $context = resurrection_forest_context(true); }
	catch (Throwable) { return false; }
	$shown = false;
	foreach (resurrection_forest_searches() as $index=>[$label, $op, $type]) {
		if ($op === "search" && (int)$session['user']['turns'] <= 0) continue;
		if (!$shown) rawoutput('<div class="rz-forest-search">');
		$shown = true;
		resurrection_forest_form($op, full_sanitize(substr($label, 2)), $context,
			$op === "search" ? '<input type="hidden" name="type" value="'.$type.'">' : '', '', $index === 0,
			resurrection_forest_search_url($op, $type));
	}
	if ($shown) rawoutput('</div>');
	return $shown;
}

?>
