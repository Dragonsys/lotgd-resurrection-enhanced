<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

// Original module by Eric Stevens. Rewritten on the shared race helper by Eric Baugh.
// Maintenance task 142 (issue #221): the race is described here as data, and the shared race helper (lib/race_helper.php)
// answers the race hooks for it. The texts stay in this module, so they stay under its translation schema. Only what is
// special to the Dwarves, their ale and their Bestiarium with its Grizzly Bear, is handled here.
function racedwarf_race(){
	require_once("lib/race_helper.php");
	return array(
		"name"=>"Dwarf",
		"info"=>array(
			"name"=>"Race - Dwarf",
			"author"=>"Eric Stevens<br>Rewritten by Eric Baugh",
			"version"=>"1.4",
			"art"=>array(
				"scene"=>"greatkegs", "village"=>"qexelcrag",
				"places"=>array("mercenarycamp.php"=>"bestiarium", "runmodule.php:drinks"=>"greatkegs"),
				"names"=>array("qexelcrag"=>"Qexelcrag", "bestiarium"=>"A Bestiarium", "greatkegs"=>"Great Kegs of Ale"),
			),
			"prefs-drinks"=>array(
				"Dwarven Race Drink Preferences,title",
				"servedkeg"=>"Is this drink served in the dwarven inn?,bool|0",
			),
		),
		"title"=>"Dwarven Race Settings",
		"village"=>array("label"=>"Name for the dwarven village", "default"=>"Qexelcrag"),
		"minedeath"=>array(
			"label"=>"Chance for Dwarves to die in the mine",
			"chance"=>5,
			"save"=>"Fortunately your dwarven skill let you escape unscathed.`n",
		),
		"choose"=>"Deep in the subterranean strongholds of %s, home to the noble and fierce `#Dwarven`0 people whose desire for privacy and treasure bears no resemblance to their tiny stature.`n`n",
		"chosen"=>array(
			"`#As a dwarf, you are more easily able to identify the value of certain goods.`n",
			"`^You gain extra gold from forest fights!",
		),
		"gold"=>1.2,
		"relocate"=>array("companions"),
		"register"=>array(
			"texts"=>array(
				"title"=>array("The Caverns of %s", RESURRECTION_RACE_CITY),
				"text"=>array("`#`c`bCavernous %s, home of the dwarves`b`c`n`3Deep in the heart of Mount %s lie the ancient caverns that the Dwarves have called home for centuries.  Colossal columns, covered with deeply carved geometric shapes, stretch up into the darkness, supporting the massive weight of the mountain above.  All around you, stout dwarves discuss legendary treasures and drink heartily from mighty steins, which they readily fill from tremendous barrels nearby.`n", RESURRECTION_RACE_CITY, RESURRECTION_RACE_CITY),
				"clock"=>"`n`3A cleverly crafted crystal prism allows a beam of light to fall through a crack in the great ceiling.`nIt illuminates age old markings carved into the cavern floor, telling you that on the surface it is `#%s`3.`n",
				"sayline"=>"brags",
				"talk"=>"`n`#Nearby some villagers brag:`n",
				"gatenav"=>"Village Gates",
				"fightnav"=>"Th' Arena",
				"marketnav"=>"Ancient Treasures",
				"tavernnav"=>"Ale Square",
			),
			"open"=>array("mercenarycamp.php"),
		),
		"villagetext"=>array(
			"calendar"=>"`n`3A second prism marks out the date on the calendar as `#Year %4\$s`3, `#%3\$s %2\$s`3.`nYet a third shows the day of the week as `#%1\$s`3.`nSo finely wrought are these displays that you marvel at the cunning and skill involved.`n",
			"newest"=>array(
				"self"=>"`n`3Being rather new to this life, you pound an empty stein against an ale keg in an attempt to get some of the fabulous ale therein.",
				"other"=>"`n`3Pounding an empty stein against a yet unopened barrel of ale, wondering how to get to the sweet nectar inside is `#%s`3.",
			),
			"extras"=>array("mercenarycamp"=>"A Bestiarium"),
		),
		"hooks"=>array("village", "drinks-text", "drinks-check", "mercenarycamptext"),
	);
}

function racedwarf_getmoduleinfo(){
	require_once("lib/race_helper.php");
	return resurrection_race_moduleinfo("racedwarf");
}

function racedwarf_install(){
	require_once("lib/race_helper.php");
	if (!resurrection_race_install("racedwarf")) return false;
	$sql = "SELECT companionid FROM ".db_prefix("companions")." WHERE name = 'Grizzly Bear'";
	$result = db_query($sql);
	if (db_num_rows($result) == 0) {
		$sql = "INSERT INTO " . db_prefix("companions") . " (`companionid`, `name`, `category`, `description`, `attack`, `attackperlevel`, `defense`, `defenseperlevel`, `maxhitpoints`, `maxhitpointsperlevel`, `abilities`, `cannotdie`, `cannotbehealed`, `companionlocation`, `companionactive`, `companioncostdks`, `companioncostgems`, `companioncostgold`, `jointext`, `dyingtext`, `allowinshades`, `allowinpvp`, `allowintrain`) VALUES (0, 'Grizzly Bear', 'Wild Beasts', 'You look at the beast knowing that this Grizzly Bear will provide an effective block against attack with its long curved claws and massive body of silver-tipped fur.', 1, 2, 5, 2, 25, 25, 'a:4:{s:5:\"fight\";s:1:\"0\";s:4:\"heal\";s:1:\"0\";s:5:\"magic\";s:1:\"0\";s:6:\"defend\";s:1:\"1\";}', 0, 0, ?, 1, 0, 4, 600, 'You hear a low, deep belly growl coming from a shadowed corner of the Bestiarium.  Curious you walk over to investigate your purchase. As you approach a large form shuffles on all four legs towards the front of its hewn rock enclosure.`n`nThe hunched shoulders of the largest bear you have ever seen ripple as its front haunches push against the ground causing it to stand on its hind legs.  It makes another low growl before dropping back on all four legs to follow you on your adventure.', 'The grizzly gets scared by the multitude of blows and hits he has to take and flees into the forest.', 1, 0, 0)";
		db_query($sql, true, [(string)get_module_setting("villagename", "racedwarf")]);
		debug("Inserted new companion: Grizzly Bear");
	}
	return true;
}

function racedwarf_uninstall(){
	require_once("lib/race_helper.php");
	return resurrection_race_uninstall("racedwarf");
}

function racedwarf_dohook($hookname,$args){
	require_once("lib/race_helper.php");
	global $session;
	$city = get_module_setting("villagename");
	switch($hookname){
	case "village":
		if ($session['user']['location'] == $city) {
			tlschema($args['schemas']['tavernnav']);
			addnav($args['tavernnav']);
			tlschema();
			addnav("K?Great Kegs of Ale","runmodule.php?module=racedwarf&op=ale");
		}
		break;
	case "drinks-text":
		if ($session['user']['location'] != $city) break;
		$args["title"]="Great Kegs of Ale";
		$args['schemas']['title'] = "module-racedwarf";
		$args["return"]="B?Return to the Bar";
		$args['schemas']['return'] = "module-racedwarf";
		$args['returnlink']="runmodule.php?module=racedwarf&op=ale";
		$args["demand"]="Pounding your fist on the bar, you demand another drink";
		$args['schemas']['demand'] = "module-racedwarf";
		$args['barkeep'] = "`\$G`4argoyle";
		$args['schemas']['barkeep'] = "module-racedwarf";
		$args["toodrunk"]=" but `0{barkeep}`0 the bartender continues to clean the stein he was working on and growls,  \"`qNo more of my drinks for you!`0\"";
		$args['schemas']['toodrunk'] = "module-racedwarf";
		$args["toomany"]="`\$G`4argoyle`0 the bartender furrows his balding head.  \"`qYou're too weak to handle any more of `QMY`q brew.  Begone!`0\"";
		$args['schemas']['toomany'] = "module-racedwarf";
		$args['drinksubs']=array(
				"/Cedrik/"=>$args['barkeep']."`0",
				"/ Violet /"=>translate_inline(" a stranger "),
				"/ Seth /"=>translate_inline(" a stranger "),
				"/ `.Violet`. /"=>translate_inline(" a stranger "),
				"/ `.Seth`. /"=>translate_inline(" a stranger "),
				);
		break;
	case "drinks-check":
		if ($session['user']['location'] == $city) {
			$val = get_module_objpref("drinks", $args['drinkid'], "servedkeg");
			$args['allowdrink'] = $val;
		}
		break;
	case "mercenarycamptext":
		if ($session['user']['location'] == $city) {
			$args['title'] = "A Bestiarium";
			$args['schemas']['title'] = "module-racedwarf";

			$args['desc'] = array(
				"`5You are making your way to the Bestiarium deep in the bowels of the dwarven mountain stronghold.",
				"The sounds of a massive struggle echo off the hewn rock walls of the cavernous passageway.",
				"Scuffling is punctuated with the sounds of snarling and the impact of a heavy body slamming into another.`n`n",

				"As you round the corner you find yourself at the edge of an arena.",
				"Around the walls are carved out stalls which contain beasts of various shapes, sizes and abilities.`n`n",

				"In the arena, a `&white wolf `5whose size equals that of a mountain pony is lunging towards a massive `~black bear`5.",
				"`~The bear`5 on his hind legs stands as tall as an oak.",
				"It raises a paw as `&the wolf `5leaps towards him, then with a movement so quick you nearly miss it, `&the wolf `5is batted away to fall on its side.",
				"Apparently enraged, `&the wolf`5 leaps snarling to its feet to prepare to lunge again.`n`n",

				"At that moment a stocky dwarf standing at the edge of the arena raises his finger and thumb to his mouth.",
				"A piercing whistle cuts through the air.",
				"`~The black bear `5lowers himself to all fours and shakes his body, then yawns.",
				"`&The white wolf `5pauses, then lays down with his tongue hanging in a pant.",
				"Its yellow eyes never leaving you as you walk towards the dwarf.`n`n",

				"\"`tGreetings, Dwalin!`5\" you call out as you approach.",
				"\"`tI am in need of a beast to accompany me on my adventures.",
				"What do you have available this day?`5\"`n`n"
			);
			$args['schemas']['desc'] = "module-racedwarf";

			$args['buynav'] = "Buy a Beast";
			$args['schemas']['buynav'] = "module-racedwarf";

			$args['healnav'] = "";
			$args['schemas']['healnav'] = "";

			$args['healtext'] = "";
			$args['schemas']['healtext'] = "";

			$args['healnotenough'] = "";
			$args['schemas']['healnotenough'] = "";

			$args['healpaid'] = "";
			$args['schemas']['healpaid'] = "";

			// We do not want the healer in this camp.
			blocknav("mercenarycamp.php?op=heal", true);
		}
		break;
	default:
		return resurrection_race_dohook("racedwarf", $hookname, $args);
	}
	return $args;
}

function racedwarf_run(){
	$op = httpget("op");
	switch($op){
	case "ale":
		require_once("lib/villagenav.php");
		page_header("Great Kegs of Ale");
		output("`3You make your way over to the great kegs of ale lined up near by, looking to score a hearty draught from their mighty reserves.");
		output("A mighty dwarven barkeep named `\$G`4argoyle`3 stands at least 4 feet tall, and is serving out the drinks to the boisterous crowd.");
		addnav("Drinks");
		modulehook("ale");
		addnav("Other");
		villagenav();
		page_footer();
		break;
	}
}
?>
