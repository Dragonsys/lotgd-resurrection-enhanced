<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

// Original module by Eric Stevens. Rewritten on the shared race helper by Eric Baugh.
// Maintenance task 142 (issue #221): the race is described here as data, and the shared race helper (lib/race_helper.php)
// answers the race hooks for it. The texts stay in this module, so they stay under its translation schema.
function racetroll_race(){
	require_once("lib/race_helper.php");
	return array(
		"name"=>"Troll",
		"info"=>array(
			"name"=>"Race - Troll",
			"author"=>"Eric Stevens<br>Rewritten by Eric Baugh",
			"version"=>"1.2",
			"art"=>array("village"=>"glukmoore", "names"=>array("glukmoore"=>"Glukmoore")),
		),
		"title"=>"Trollish Race Settings",
		"village"=>array("label"=>"Name for the troll village", "default"=>"Glukmoore"),
		"minedeath"=>array("label"=>"Chance for Trolls to die in the mine", "chance"=>90),
		"choose"=>"In the swamps of %s`2 as a `@Troll`2, fending for yourself from the very moment you crept out of your leathery egg, slaying your yet unhatched siblings, and feasting on their bones.`n`n",
		"chosen"=>array(
			"`@As a troll, and having always fended for yourself, the ways of battle are not foreign to you.`n",
			"`^You gain extra attack!",
		),
		"buff"=>array("name"=>"`@Trollish Strength`0", "stat"=>"attack"),
		"register"=>array(
			"texts"=>array(
				"title"=>array("The Swamps of %s", RESURRECTION_RACE_CITY),
				"text"=>array("`@`b`c%s, Home of the Trolls`c`b`n`2You are standing in a pile of mud, in the heart of a vast swamp.  Around you are the fetid skin-covered hovels that trolls call home.  Well actually, they call them 'ughrrnk', but that's a bit hard on the throats of non-trolls.  Nearby some local peasants squabble over the rapidly decaying remains of the morning's hunt.  Perched atop one of the huts, a badly scarred troll smears indescribable filth over his home's surface in an ill fated attempt to water proof it.`n", RESURRECTION_RACE_CITY),
				"clock"=>"`n`2Based on what's left of the morning's kill, you can tell that it is `@%s`2.`n",
				"sayline"=>"squabbles",
				"talk"=>"`n`@Nearby some villagers squabble:`n",
				"gatenav"=>"Village Gates",
				"fightnav"=>"Barshem Gud",
				"marketnav"=>"Da Gud Stuff",
				"tavernnav"=>"Eatz n' Such",
				"infonav"=>"Da Infoz",
			),
			"open"=>array(),
		),
		"villagetext"=>array(
			"calendar"=>"`n`2Bellows and noises around you let you know that it is `@%1\$s`2, `@%3\$s %2\$s`2, `@%4\$s`2.`n",
			"newest"=>array(
				"self"=>"`n`2You wander the village, picking your teeth with the tiny rib of one of your siblings.  Flicking off a bit of shell that was still stuck to your skin, you watch as it skips several times across the muddy surface of the swamp before a small lizard jumps on it and begins to consume its nutrients.",
				"other"=>"`n`2Picking their teeth with a sliver of bone is `@%s`2, still covered with bits of shell from the hatchery.",
			),
		),
	);
}

function racetroll_getmoduleinfo(){
	require_once("lib/race_helper.php");
	return resurrection_race_moduleinfo("racetroll");
}

function racetroll_install(){
	require_once("lib/race_helper.php");
	return resurrection_race_install("racetroll");
}

function racetroll_uninstall(){
	require_once("lib/race_helper.php");
	return resurrection_race_uninstall("racetroll");
}

function racetroll_dohook($hookname,$args){
	require_once("lib/race_helper.php");
	return resurrection_race_dohook("racetroll", $hookname, $args);
}

function racetroll_run(){

}
?>
