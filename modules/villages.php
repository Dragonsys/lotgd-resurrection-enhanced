<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready
// Villages (maintenance task 118, issue #173): the main village and the villages a host adds beside it, the roads
// between them, and the journey a player takes on those roads (free journeys each day, then forest fights; an ambush
// on the way). It replaces the Cities module of 1.1.2's archive, which was written again from the way it behaved:
// docs/MAINT118-20261219.md. Licensed with the core, CC BY-NC-SA 2.0.
// Any module may add a village of its own by answering the villages-register hook (maintenance task 141, issue #214; the
// four race modules do), and a place a module adds without registering it is no place: the module answers the place hooks
// for every village there is, and answers them last. The helpers are in modules/villages/functions.php.

function villages_getmoduleinfo(){
	$info = array(
		"name"=>"Villages",
		"author"=>"Eric Baugh",
		"version"=>"1.4.0",
		"category"=>"Village",
		"download"=>"core_module",
		"settings"=>array(
			"Journeys,title",
			"allowance"=>"Free journeys each player gets every day,range,0,20,1|3",
			"travelspecialchance"=>"Chance in percent that an ambush on the road is an event instead of a fight,range,0,100,1|7",
			"fleechance"=>"Chance in percent of getting away from an ambush by running,range,0,100,1|40",
			"coward"=>"Running from an ambush counts as a journey,bool|1",
			"mastertruancy"=>"A master who hunts down a truant student away from home costs that student a journey,bool|1",
			"Ambush odds,title",
			"safechance"=>"Chance in percent of an ambush on a safe road,range,0,100,1|50",
			"dangerchance"=>"Chance in percent of an ambush on a dangerous road (never lower than the safe road's),range,0,100,1|66"
		),
		"prefs"=>array(
			"Villages User Preferences,title",
			"homecity"=>"Home village (empty means the main village),viewonly|",
			"traveltoday"=>"Free journeys used today,viewonly|0",
			"trip"=>"Journey in progress (kept by the module),viewonly|"
		),
		"prefs-mounts"=>array(
			"Villages Mount Preferences,title",
			"extratravel"=>"Extra free journeys each day this mount gives its rider,int,0,20|0"
		),
		"prefs-drinks"=>array(
			"Villages Drink Preferences,title",
			"servedcapital"=>"Is this drink served in the main village?,bool|1"
		)
	);
	return $info;
}

function villages_install(){
	require_once("modules/villages/install.php");
	return villages_install_private();
}

/**
 * Uninstalling moves every player who is in one of the module's villages to the main village, and keeps the module's
 * tables, so installing it again finds the villages as they were. The game's own settings and the players' own
 * preferences for the module go as every uninstall removes them.
 */
function villages_uninstall(){
	global $session;
	if (!db_table_exists(db_prefix('villages_list'))) return true;
	$capital = (string)getsetting('villagename', LOCATION_FIELDS);
	db_query('UPDATE ' . db_prefix('accounts') . ' SET location=? WHERE location IN (SELECT name FROM ' . db_prefix('villages_list') . ' WHERE capital=0 AND module IS NULL)', true, [$capital]);
	if (isset($session['user']['location'])) {
		$names = array_column(db_query('SELECT name FROM ' . db_prefix('villages_list') . ' WHERE capital=0 AND module IS NULL', true), 'name');
		if (in_array((string)$session['user']['location'], array_map('strval', $names), true)) $session['user']['location'] = $capital;
	}
	return true;
}

function villages_dohook($hookname, $args){
	require_once("modules/villages/dohook.php");
	return villages_dohook_private($hookname, $args);
}

function villages_run(){
	require_once("modules/villages/run.php");
	villages_run_private();
}
