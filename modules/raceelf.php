<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

// Original module by Eric Stevens. Rewritten on the shared race helper by Eric Baugh.
// Maintenance task 142 (issue #221): the race is described here as data, and the shared race helper (lib/race_helper.php)
// answers the race hooks for it. The texts stay in this module, so they stay under its translation schema. Only the weapon
// shop's text, which no other race has, is handled here.
function raceelf_race(){
	require_once("lib/race_helper.php");
	return array(
		"name"=>"Elf",
		"info"=>array(
			"name"=>"Race - Elf",
			"author"=>"Eric Stevens<br>Rewritten by Eric Baugh",
			"version"=>"1.3",
			// Gadriel the Elven Ranger, the master of the twelfth level, says something else to an Elf than to anyone else
			// (maintenance task 174, issue #281: the game named him and the Elves until then; now the module says it).
			"master_texts"=>array(array(
				"master"=>"Gadriel the Elven Ranger", "race"=>"Elf",
				"win"=>"You call yourself an Elf?? Maybe Half-Elf! Come back when you've been better trained.",
				"lose"=>"It is only fitting that another Elf should best me.  You make good progress.",
			)),
			"art"=>array(
				"village"=>"glorfindal", "places"=>array("weapons.php"=>"gadrielsweapons"),
				"names"=>array("glorfindal"=>"Glorfindal", "gadrielsweapons"=>"Gadriel's Weapons"),
			),
		),
		"title"=>"Elven Race Settings",
		"village"=>array("label"=>"Name for the elven village", "default"=>"Glorfindal"),
		"minedeath"=>array("label"=>"Chance for Elves to die in the mine", "chance"=>90),
		"choose"=>"High among the trees of the %s forest, in frail looking elaborate `^Elvish`0 structures that look as though they might collapse under the slightest strain, yet have existed for centuries.`n`n",
		"chosen"=>array(
			"`^As an elf, you are keenly aware of your surroundings at all times; very little ever catches you by surprise.`n",
			"You gain extra defense!",
		),
		"buff"=>array("name"=>"`@Elvish Awareness`0", "stat"=>"defense"),
		"register"=>array(
			"texts"=>array(
				"title"=>array("%s City", RESURRECTION_RACE_CITY),
				"text"=>array("`^`c`b%s, Ancestral Home of the Elves`b`c`n`6You stand on the forest floor.  %s rises about you, appearing to be one with the forest.  Ancient, frail-looking buildings appear to grow from the forest floor, the tree limbs, and on the very treetops.  The magnificent trees clutch delicately to these homes of elves.  Bright motes of light swirl around you as you move about.`n", RESURRECTION_RACE_CITY, RESURRECTION_RACE_CITY),
				"clock"=>"`n`6Capturing one of the tiny lights, you peer delicately into your hands.`nThe fairy within tells you that it is `^%s`6 before disappearing in a tiny sparkle.`n",
				"sayline"=>"converses",
				"talk"=>"`n`^Nearby some villagers converse:`n",
				"gatenav"=>"Village Gates",
				"fightnav"=>"Honor Avenue",
				"marketnav"=>"Mercantile",
				"tavernnav"=>"Towering Halls",
			),
			"open"=>array(),
		),
		"villagetext"=>array(
			// Until maintenance task 142 the calendar's schema had a typo, an s after "module". It is now the module's own schema,
			// as the other races' are.
			"calendar"=>"`n`6Another fairy whispers in your ear, \"`^Today is `&%3\$s %2\$s`^, `&%4\$s`^.  It is `&%1\$s`^.`6\"`n",
			"newest"=>array(
				"self"=>"`n`6You stare around in wonder at the excessively tall buildings and feel just a bit queasy at the prospect of looking down from those heights.",
				"other"=>"`n`6Looking at the buildings high above, and looking a little queasy at the prospect of such heights is `^%s`6.",
			),
			"extras"=>array("weaponshop"=>"Gadriel's Weapons"),
		),
		"hooks"=>array("weaponstext"),
	);
}

function raceelf_getmoduleinfo(){
	require_once("lib/race_helper.php");
	return resurrection_race_moduleinfo("raceelf");
}

function raceelf_install(){
	require_once("lib/race_helper.php");
	return resurrection_race_install("raceelf");
}

function raceelf_uninstall(){
	require_once("lib/race_helper.php");
	return resurrection_race_uninstall("raceelf");
}

function raceelf_dohook($hookname,$args){
	require_once("lib/race_helper.php");
	global $session;
	if ($hookname != "weaponstext") return resurrection_race_dohook("raceelf", $hookname, $args);
	$city = get_module_setting("villagename");
	$race = "Elf";
	$tradeinvalue = round(($session['user']['weaponvalue']*.75),0);
	if ($session['user']['location'] == $city) {
		$args['schemas']['title'] = "module-raceelf";
		$args['title']="Gadriel's Weapons";
		$args['schemas']['desc'] = "module-raceelf";
		$args['schemas']['tradein'] = "module-raceelf";
		if ($session['user']['race'] == $race) {
			$args['desc'] = array(
				"`7The Elven Ranger pads gracefully towards you as you enter, examining you from head to foot, an expression of piqued interest upon his fine elven features.",
				"The tiny elf has magnificent blond hair reaching almost to his knees, and he spends a long moment memorizing your every facial feature.",
				"His assessment finally concluded, a gleam settles in his eyes, and a small smile graces his expression.`n`n",
				"`5\"You will be richly rewarded for respecting the acquired skill of your own blood,`7\" he says. `5\"Before you lie the greatest feats of workmanship known in all the lands, the grace and power that only the Elves can create. To wield an Elven weapon is an honor unsurpassed.`7\"",
				array("`7You warm to his pride in your shared Elven blood, and proudly display your %s.`n`n",$session['user']['weapon']),
			);
			$args['tradein'] = array(
				array("`5Gadriel`7 looks at you and says, \"`5I'll give you `^%s`5 trade-in value for your `~%s`5.", $tradeinvalue, $session['user']['weapon']),
				array("Tell me which instrument of battle you wish to own.\""),
			);
		}else{
			$args['desc'] = array(
				"`7The Elven Ranger pads gracefully towards you as you enter, examining you from head to foot, an expression of piqued interest upon his fine elven features.",
				"The tiny elf has magnificent blond hair reaching almost to his knees, and he spends a long moment memorizing your every facial feature.",
				"Gleaming eyes narrow as his assessment is concluded, and his face becomes a hardened mask which sets your teeth on edge. Despite his tiny stature, you feel intimidated, and he revels in your discomfort.`n`n",
				"`7Speaking at last, his words are measured and calculated. `5\"You have shown surprising intelligence,`7\" he barks coldly, `5\"for having sought the finest workmanship in all the lands. No other being can hope to posess the grace and pure power of we Elves. No other weapons have one tenth the nobility and quality of what you see here. And no creature shall wield them as well as an Elf would, though you may try as you might.`7\"",
				array("`7You attempt bravado in the face of such arrogance, and thrust forward your %s for inspection.`n`n",$session['user']['weapon']),
			);
			$args['tradein'] = array(
				array("`5Gadriel`7 takes your `5%s`7 and examines it again quitely. After some seconds he gives it back to you with a cold look in his eyes.", $session['user']['weapon']),
				array("`5\"`^%s`5 gold is all I can give you for this.\"`7, he says.`n`n", $tradeinvalue),
			);
		}
		$args['schemas']['payweapon'] = "module-raceelf";
		$args['payweapon'] = "Gadriel takes your `5%s`7 and puts it on a rack behind him. Then, with a flourish, he pick up a new `5%s`7, deftly demonstrating its use, before handing it to you with gallantry and grace.";
	}
	return $args;
}

function raceelf_run(){

}
?>
