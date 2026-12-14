<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
if (!$skipgraveyardtext) {
	output("Your spirit wanders into a lonely graveyard, overgrown with sickly weeds which seem to grab at your spirit as you float past them.");
	output("Around you are the remains of many broken tombstones, some lying on their faces, some shattered to pieces.");
	output("You can almost hear the wails of the souls trapped within each plot lamenting their fates.`n`n");
	output("In the center of the graveyard is an ancient looking mausoleum which has been worn by the effects of untold years.");
	output("A sinister looking gargoyle adorns the apex of its roof; its eyes seem to follow  you, and its mouth gapes with sharp stone teeth.");
	output("The plaque above the door reads `\$%s`), Overlord of Death`).",$deathoverlord);
	modulehook("graveyard-desc");
}
// Maintenance task 65 (#26): the favor meter.
require_once __DIR__ . '/../favor_meter.php';
rawoutput(resurrection_favor_meter());
modulehook("graveyard");
if ($session['user']['gravefights']) {
	// Maintenance task 79 (issue #107): the search is in the menu too. Its link is the button's: with the page's script
	// the link and its hotkey press the form (data-rz-nav, as the forest's searches since maintenance task 45); without
	// it the link shows the graveyard with the button.
	addnav("Look for Something to Torment","graveyard.php?op=search");
	if (isset($graveyardCombatContext)) resurrection_graveyard_form('search','Look for Something to Torment',$graveyardCombatContext,'','',false,'graveyard.php?op=search');
}
addnav("Places");
if (!empty($graveyardReturn)) addnav("G?Return to the Graveyard","graveyard.php");
addnav("W?List Warriors","list.php");
addnav("S?Return to the Shades","shades.php");
addnav("M?Enter the Mausoleum","graveyard.php?op=enter");
module_display_events("graveyard", "graveyard.php");
?>