<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic race module for the tests (maintenance task 142, issue #221): a race with a village of its own, written the way
// the bundled races are, as data for the shared race helper (lib/race_helper.php) and nothing else. The helper answers every
// race hook it registers: the race page, the choice, the new day's buff, the mine, the player's fights, the village's
// registration, its texts and its renaming.

function racepixie_race(){
	require_once("lib/race_helper.php");
	return array(
		"name"=>"Pixie",
		"info"=>array("name"=>"Race - Pixie (helper test)", "version"=>"1.0", "author"=>"Synthetic"),
		"title"=>"Pixie Race Settings",
		"village"=>array("label"=>"Name for the pixie village", "default"=>"Pixiehollow"),
		"minedeath"=>array("label"=>"Chance for Pixies to die in the mine", "chance"=>30, "save"=>"A pixie slips between the falling stones.`n"),
		"choose"=>"In the glades of %s the `^Pixie`0 folk keep a moonlit court.`n`n",
		"chosen"=>array("`^As a pixie, you flit past blows that would catch a heavier foe.`n", "You gain extra defense!"),
		"buff"=>array("name"=>"`@Pixie Quickness`0", "stat"=>"defense"),
		"register"=>array(
			"texts"=>array(
				"title"=>array("The Court of %s", RESURRECTION_RACE_CITY),
				"text"=>array("`^`c`b%s`b`c`n`2Lanterns of glow-worms hang between the toadstools of %s.`n", RESURRECTION_RACE_CITY, RESURRECTION_RACE_CITY),
				"sayline"=>"chimes",
			),
			"open"=>array(),
		),
		"villagetext"=>array(
			"newest"=>array(
				"self"=>"`n`2You hover, wide-eyed, above the nearest toadstool.",
				"other"=>"`n`2Hovering above a toadstool, wide-eyed, is `^%s`2.",
			),
		),
	);
}

function racepixie_getmoduleinfo(){
	require_once("lib/race_helper.php");
	return resurrection_race_moduleinfo("racepixie");
}

function racepixie_install(){
	require_once("lib/race_helper.php");
	return resurrection_race_install("racepixie");
}

function racepixie_uninstall(){
	require_once("lib/race_helper.php");
	return resurrection_race_uninstall("racepixie");
}

function racepixie_dohook($hookname,$args){
	require_once("lib/race_helper.php");
	return resurrection_race_dohook("racepixie", $hookname, $args);
}

function racepixie_run(){
}
