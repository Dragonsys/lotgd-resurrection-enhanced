<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready
// Villages (maintenance task 118, issue #173): the main village, the villages a host adds beside it, the roads between
// them, and the journeys players take on those roads (a few free ones each day, then forest fights, with the chance of an
// ambush on the way, by one of the road monsters of its own, maintenance task 150, issue #174; and since maintenance task 153,
// issue #223, staff upload a picture for a road monster and a banner for a village in the Village Editor). It replaces the Cities module from 1.1.2's archive and is written from how that module behaved:
// docs/MAINT118-20261219.md. Licensed with the core, CC BY-NC-SA 2.0.
// Any module can add a village of its own by answering the villages-register hook (maintenance task 141, issue #214; the
// four race modules do). A place a module adds without registering it is not a place: this module answers the place hooks
// for every village there is, and it answers them last. The helpers are in modules/villages/functions.php.

function villages_getmoduleinfo(){
	$info = array(
		"name"=>"Villages",
		"author"=>"Eric Baugh",
		"version"=>"1.9.0",
		"category"=>"Village",
		"download"=>"core_module",
		"setting_rules"=>array("pairs"=>array(array("safechance","dangerchance"))),
		"fight_types"=>array("travel"),
		"event_links"=>array("travel"),
		// The folders of the pictures staff upload in the Village Editor (maintenance task 175, issue #281): the game names
		// no module's folder, so each module says which ones are its own. Their names start with the module's.
		"upload_kinds"=>array("villages-monster", "villages-village"),
		// The human village and its stables are this module's since maintenance task 174 (issue #281): the game provides the race,
		// and this module brings its village, Romar, and Bertold's Bestiary (modules/villages/races.php).
		"art"=>array(
			"scene"=>"travel", "variant"=>"road", "village"=>"romar", "places"=>array("stables.php"=>"bertoldsbestiary"),
			"names"=>array("travel"=>"Travel", "road"=>"The Road", "romar"=>"Romar", "bertoldsbestiary"=>"Bertold's Bestiary"),
		),
		"settings"=>array(
			"Journeys,title",
			"allowance"=>"Free journeys each player gets every day,range,0,20,1|3",
			"travelspecialchance"=>"Chance in percent that an ambush on the road is an event instead of a fight,range,0,100,1|7",
			"fleechance"=>"Chance in percent of getting away from an ambush by running,range,0,100,1|40",
			"coward"=>"Running from an ambush counts as a journey,bool|1",
			"mastertruancy"=>"A master who hunts down a truant student away from home costs that student a journey,bool|1",
			"Ambush odds,title",
			"safechance"=>"Chance in percent of an ambush on a safe road,range,0,100,1|50",
			"dangerchance"=>"Chance in percent of an ambush on a dangerous road (never lower than the safe road's),range,0,100,1|66",
			"Settling,title",
			"settlegold"=>"Gold a change of home costs once the free change is used,int|1000",
			"settlegems"=>"Gems a change of home costs once the free change is used,int|1",
			"The human village,title",
			"villagename"=>"Name for the human village|Romar"
		),
		"prefs"=>array(
			"Villages User Preferences,title",
			"homecity"=>"Home village (empty means the main village),viewonly|",
			"freemovekills"=>"Dragon kills when the free change of home was last used (-1 means never),viewonly|-1",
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
 * Uninstalling moves every player in one of the module's villages (and in the human village, Romar, which it brings for the
 * game's own race) to the main village, and the mounts stabled in Romar to every stables, and keeps the module's tables, so
 * installing it again finds the villages as they were. The module's settings and the players' preferences for it are
 * removed, as with any uninstall. A road fight a player left behind is cleared too: the game clears a fight of the type
 * `travel` only while this module is installed (its `fight_types` declaration), so with the module gone nothing would.
 */
function villages_uninstall(){
	global $session;
	villages_clear_road_fights();
	if (!db_table_exists(db_prefix('villages_list'))) return true;
	$capital = (string)getsetting('villagename', LOCATION_FIELDS);
	// The villages staff added and the human village are this module's to give up; a race module's own village is its module's.
	$mine = '(module IS NULL OR module=\'villages\')';
	db_query('UPDATE ' . db_prefix('accounts') . ' SET location=? WHERE location IN (SELECT name FROM ' . db_prefix('villages_list') . ' WHERE capital=0 AND ' . $mine . ')', true, [$capital]);
	db_query('UPDATE ' . db_prefix('mounts') . ' SET mountlocation=? WHERE mountlocation IN (SELECT name FROM ' . db_prefix('villages_list') . ' WHERE capital=0 AND module=?)', true, ['all', 'villages']);
	if (isset($session['user']['location'])) {
		$names = array_column(db_query('SELECT name FROM ' . db_prefix('villages_list') . ' WHERE capital=0 AND ' . $mine, true), 'name');
		if (in_array((string)$session['user']['location'], array_map('strval', $names), true)) $session['user']['location'] = $capital;
	}
	return true;
}

/** A stored fight that is this module's road fight: the battle engine's state with the type `travel`. */
function villages_is_road_fight($stored){
	require_once(__DIR__ . '/../src/Security/ScalarState.php');
	$state = \Resurrection\Security\ScalarState::read($stored);
	return is_array($state) && is_array($state['options'] ?? null) && ($state['options']['type'] ?? null) === 'travel';
}

/** Clears the road fight of every account that still holds one, and of the player using the page (maintenance task 173). */
function villages_clear_road_fights(){
	global $session;
	$rows = db_query('SELECT acctid,badguy FROM ' . db_prefix('accounts') . " WHERE badguy LIKE '%travel%'", true);
	foreach (is_array($rows) ? $rows : [] as $row) {
		if (villages_is_road_fight($row['badguy'])) {
			db_query('UPDATE ' . db_prefix('accounts') . " SET badguy='' WHERE acctid=? AND badguy=?", true, [(int)$row['acctid'], $row['badguy']]);
		}
	}
	if (isset($session['user']['badguy']) && villages_is_road_fight($session['user']['badguy'])) $session['user']['badguy'] = '';
}

/**
 * Whether $baseLink is the address of this module's own travel page for an event of $type (the module declares `travel`
 * in `event_links`; the game asks this only of an address under `runmodule.php?module=villages&`, and takes only `true`
 * for a yes). It is exactly the address the module builds from the journey it stored for the player
 * (modules/villages/travel.php), never from the request: the city urlencoded or none, the danger 0, 1 or none, then
 * `continue=1&`. Any other shape is refused, so an address with a parameter of the visitor's own choosing in it never
 * carries a secured event's action.
 */
function villages_eventlink($type, $baseLink){
	return $type === 'travel' && is_string($baseLink)
		&& preg_match('~\Arunmodule\.php\?module=villages&city=[A-Za-z0-9%._+-]{0,100}&d=[01]?&continue=1&\z~', $baseLink) === 1;
}

/**
 * What the module manager tells staff before this module is uninstalled, beyond what every uninstall deletes: its own step
 * moves the players of its villages (and of the human village) to the main village and keeps its tables. One line per change, in plain text.
 *
 * @return list<string>
 */
function villages_uninstalllosses(){
	$n = resurrection_module_table_count('villages_list');
	$away = $n === null ? 0 : (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE location IN (SELECT name FROM ' . db_prefix('villages_list') . ' WHERE capital=0 AND (module IS NULL OR module=\'villages\'))', true)[0]['n'] ?? 0);
	return array('Its own uninstall step moves every player who is in one of its villages (' . resurrection_module_plural($away, 'account', 'accounts') . ' now) to the main village. It keeps the villages themselves, their texts, blocked links and roads' . ($n === null ? '' : ' (' . number_format(max(0, $n - 1)) . ' besides the main village now)') . ', and its road monsters, so installing the module again finds them.');
}

function villages_dohook($hookname, $args){
	require_once("modules/villages/dohook.php");
	return villages_dohook_private($hookname, $args);
}

function villages_run(){
	require_once("modules/villages/run.php");
	villages_run_private();
}
