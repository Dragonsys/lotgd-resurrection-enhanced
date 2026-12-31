<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

// Original module by Eric Stevens. Rewritten on the shared race helper by Eric Baugh.
// Maintenance task 142 (issue #221): the race is described here as data, and the shared race helper (lib/race_helper.php)
// answers the race hooks for it. The texts stay in this module, so they stay under its translation schema. Only the stables'
// text, which no other race has, is handled here.
function racehuman_race(){
	require_once("lib/race_helper.php");
	return array(
		"name"=>"Human",
		"info"=>array(
			"name"=>"Race - Human",
			"author"=>"Eric Stevens<br>Rewritten by Eric Baugh",
			"version"=>"1.2",
			"newday_integers"=>array("settings"=>array("bonus"=>array(0, 4294967295))),
			"art"=>array(
				"village"=>"romar", "places"=>array("stables.php"=>"bertoldsbestiary"),
				"names"=>array("romar"=>"Romar", "bertoldsbestiary"=>"Bertold's Bestiary"),
			),
		),
		"title"=>"Human Race Settings",
		"village"=>array("label"=>"Name for the human village", "default"=>"Romar"),
		"minedeath"=>array("label"=>"Chance for Humans to die in the mine", "chance"=>90),
		"choose"=>"`0On the plains in the city of %s, the city of `&men`0; always following your father and looking up to his every move, until he sought out the `@Green Dragon`0, never to be seen again.`n`n",
		"turns"=>array(
			"label"=>"How many extra forest fights for humans?",
			"default"=>2,
			"tag"=>"Race (human)",
			"setrace"=>"`&As a human, your size and strength permit you the ability to effortlessly wield weapons, tiring much less quickly than other races.`n`^You gain %s extra forest %s each day!",
			"newday"=>"`n`&Because you are human, you gain `^%s extra`& forest fights for today!`n`0",
		),
		// Maintenance task 107 (issue #71): the mounts the village's stables sold go to every stables, as the Dwarf module's
		// companions go to every camp. A mount stored at a village that is no place any more was available nowhere.
		"relocate"=>array("mounts"),
		"register"=>array(
			"texts"=>array(
				"title"=>array("%s, City of Men", RESURRECTION_RACE_CITY),
				"text"=>array("`7You are standing in the heart of %s.  Though called a city, this stronghold of humans is little more than a fortified village.  The city's low defensive walls are surrounded by rolling plains which gradually turn into thick forest in the distance.  Some residents are engaged in conversation around the well in the village square.`n", RESURRECTION_RACE_CITY),
				"clock"=>"`n`7The great sundial at the heart of the city reads `&%s`7.`n",
				"sayline"=>"says",
				"talk"=>"`n`&Nearby some villagers talk:`n",
				"gatenav"=>"Village Gates",
			),
			"open"=>array("stables.php"),
		),
		"villagetext"=>array(
			"calendar"=>"`n`7A smaller contraption next to it reads `&%s`7, `&%s %s %s`7.`n",
			"newest"=>array(
				"self"=>"`n`7As you wander your new home, you feel your jaw dropping at the wonders around you.",
				"other"=>"`n`7Wandering the village, jaw agape, is `&%s`7.",
			),
			"extras"=>array("stablename"=>"Bertold's Bestiary"),
		),
		"hooks"=>array("stabletext"),
	);
}

function racehuman_getmoduleinfo(){
	require_once("lib/race_helper.php");
	return resurrection_race_moduleinfo("racehuman");
}

function racehuman_install(){
	require_once("lib/race_helper.php");
	return resurrection_race_install("racehuman");
}

function racehuman_uninstall(){
	require_once("lib/race_helper.php");
	return resurrection_race_uninstall("racehuman");
}

function racehuman_dohook($hookname,$args){
	require_once("lib/race_helper.php");
	global $session;
	if ($hookname != "stabletext") return resurrection_race_dohook("racehuman", $hookname, $args);
	$city = get_module_setting("villagename");
	if ($session['user']['location'] != $city) return $args;
	$args['title'] = "Bertold's Bestiary";
	$args['schemas']['title'] = "module-racehuman";
	$args['desc'] = array(
		"`6Just outside the outskirts of the village, a training area and riding range has been set up.",
		"Many people from all across the land mingle as Bertold, a strapping man with a wind-weathered face, extols the virtues of each of the creatures in his care.",
		array("As you approach, Bertold smiles broadly, \"`^Ahh! how can I help you today, my %s?`6\" he asks in a booming voice.", translate_inline($session['user']['sex']?'lass':'lad', 'stables'))
	);
	$args['schemas']['desc'] = "module-racehuman";
	$args['lad']="friend";
	$args['schemas']['lad'] = "module-racehuman";
	$args['lass']="friend";
	$args['schemas']['lass'] = "module-racehuman";
	$args['nosuchbeast']="`6\"`^I'm sorry, I don't stock any such animal.`6\", Bertold say apologetically.";
	$args['schemas']['nosuchbeast'] = "module-racehuman";
	$args['finebeast']=array(
		"`6\"`^Yes, yes, that's one of my finest beasts!`6\" says Bertold.`n`n",
		"`6\"`^Not even Merick has a finer specimen than this!`6\" Bertold boasts.`n`n",
		"`6\"`^Doesn't this one have fine musculature?`6\" he asks.`n`n",
		"`6\"`^You'll not find a better trained creature in all the land!`6\" exclaims Bertold.`n`n",
		"`6\"`^And a bargain this one'd be at twice the price!`6\" booms Bertold.`n`n",
		);
	$args['schemas']['finebeast'] = "module-racehuman";
	$args['toolittle']="`6Bertold looks over the gold and gems you offer and turns up his nose, \"`^Obviously you misheard my price.  This %s will cost you `&%s `^gold  and `%%s`^ gems and not a penny less.`6\"";
	$args['schemas']['toolittle'] = "module-racehuman";
	$args['replacemount']="`6Patting %s`6 on the rump, you hand the reins as well as the money for your new creature, and Bertold hands you the reins of a `&%s`6.";
	$args['schemas']['replacemount'] = "module-racehuman";
	$args['newmount']="`6You hand over the money for your new creature, and Bertold hands you the reins of a new `&%s`6.";
	$args['schemas']['newmount'] = "module-racehuman";
	$args['nofeed']="`6\"`^I'm terribly sorry %s, but I don't stock feed here.  I'm not a common stable after all!  Perhaps you should look elsewhere to feed your creature.`6\"";
	$args['schemas']['nofeed'] = "module-racehuman";
	$args['nothungry']="`&%s`6 picks briefly at the food and then ignores it.  Bertold, being honest, shakes his head and hands you back your gold.";
	$args['schemas']['nothungry'] = "module-racehuman";
	$args['halfhungry']="`&%s`6 dives into the provided food and gets through about half of it before stopping.  \"`^Well, %s wasn't as hungry as you thought.`6\" says Bertold as he hands you back all but %s gold.";
	$args['schemas']['halfhungry'] = "module-racehuman";
	$args['hungry']="`6%s`6 seems to inhale the food provided.  %s`6, the greedy creature that it is, then goes snuffling at Bertold's pockets for more food.`nBertold shakes his head in amusement and collects `&%s`6 gold from you.";
	$args['schemas']['hungry'] = "module-racehuman";
	$args['mountfull']="`n`6\"`^Well, %s, your %s`^ is full up now.  Come back tomorrow if it hungers again, and I'll be happy to sell you more.`6\" says Bertold with a genial smile.";
	$args['schemas']['mountfull'] = "module-racehuman";
	$args['nofeedgold']="`6\"`^I'm sorry, but that is just not enough money to pay for food here.`6\"  Bertold turns his back on you, and you lead %s away to find other places for feeding.";
	$args['schemas']['nofeedgold'] = "module-racehuman";
	$args['confirmsale']="`n`n`6Bertold eyes your mount up and down, checking it over carefully.  \"`^Are you quite sure you wish to part with this creature?`6\"";
	$args['schemas']['confirmsale'] = "module-racehuman";
	$args['mountsold']="`6With but a single tear, you hand over the reins to your %s`6 to Bertold's stableboy.  The tear dries quickly, and the %s in hand helps you quickly overcome your sorrow.";
	$args['schemas']['mountsold'] = "module-racehuman";
	$args['offer']="`n`n`6Bertold strokes your creature's flank and offers you `&%s`6 gold and `%%s`6 gems for %s`6.";
	$args['schemas']['offer'] = "module-racehuman";
	return $args;
}

function racehuman_run(){

}
?>
