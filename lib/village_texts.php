<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/**
 * The texts and navigation names of the village the player is in, after the `villagetext` hooks (`villagetext-<place>`
 * too) have changed them, and with the navs those hooks blocked (`blocknav()`) blocked. This is the first half of
 * village.php (maintenance task 106, issue #72), which a page that offers links the village may hide, such as the
 * get-ready page, runs too, so that a village that hides the forest hides it there as well.
 *
 * A location no `validlocation` answer names is put back in the main village first, as village.php always did. The caller
 * sets its own translation schema ('village' on village.php) before calling.
 *
 * @return array<string, mixed> the texts, each with its translation schema under `schemas`
 */
function resurrection_village_texts(): array {
	global $session;
	// See if the user is in a valid location and if not, put them back to
	// a place which is valid
	$valid_loc = array();
	$vname = getsetting("villagename", LOCATION_FIELDS);
	$iname = getsetting("innname", LOCATION_INN);
	$valid_loc[$vname]="village";
	$valid_loc = modulehook("validlocation", $valid_loc);
	if (!isset($valid_loc[$session['user']['location']])) {
		$session['user']['location']=$vname;
	}

	$newestname = "";
	$newestplayer = getsetting("newestplayer", "");
	if ($newestplayer == $session['user']['acctid']) {
		$newtext = "`nYou're the newest member of the village.  As such, you wander around, gaping at the sights, and generally looking lost.";
		$newestname = $session['user']['name'];
	} else {
		$newtext = "`n`2Wandering near the inn is `&%s`2, looking completely lost.";
		if ((int)$newestplayer != 0) {
			$sql = "SELECT name FROM " . db_prefix("accounts") . " WHERE acctid=?";
			$result = db_query_cached($sql, "newest", 900, [(int)$newestplayer]);
			if (db_num_rows($result) == 1) {
				$row = db_fetch_assoc($result);
				$newestname = $row['name'];
			} else {
				$newestplayer = "";
			}
		} else {
			if ($newestplayer > "") {
				$newestname = $newestplayer;
			} else {
				$newestname = "";
			}
		}
	}

	$basetext = array(
		"`@The village of %s hustles and bustles.  No one really notices that you're standing there.  ".
		"You see various shops and businesses along main street.  There is a curious looking rock to one side.  ".
		"On every side the village is surrounded by deep dark forest.`n`n",$vname
		);
	$origtexts = array(
		"text"=>$basetext,
		"clock"=>"The clock on the inn reads `^%s`@.`n",
		"title"=>array("%s Square", $vname),
		"talk"=>"`n`%`@Nearby some villagers talk:`n",
		"sayline"=>"says",
		"newest"=>$newtext,
		"newestplayer"=>$newestname,
		"newestid"=>$newestplayer,
		"gatenav"=>"City Gates",
		"fightnav"=>"Blades Boulevard",
		"marketnav"=>"Market Street",
		"tavernnav"=>"Tavern Street",
		"infonav"=>"Info",
		"othernav"=>"Other",
		"section"=>"village",
		"innname"=>$iname,
		"stablename"=>"Merick's Stables",
		"mercenarycamp"=>"Mercenary Camp",
		"armorshop"=>"Pegasus Armor",
		"weaponshop"=>"MightyE's Weaponry"
		);
	$schemas = array(
		"text"=>"village",
		"clock"=>"village",
		"title"=>"village",
		"talk"=>"village",
		"sayline"=>"village",
		"newest"=>"village",
		"newestplayer"=>"village",
		"newestid"=>"village",
		"gatenav"=>"village",
		"fightnav"=>"village",
		"marketnav"=>"village",
		"tavernnav"=>"village",
		"infonav"=>"village",
		"othernav"=>"village",
		"section"=>"village",
		"innname"=>"village",
		"stablename"=>"village",
		"mercenarycamp"=>"village",
		"armorshop"=>"village",
		"weaponshop"=>"village"
		);
	// Now store the schemas
	$origtexts['schemas'] = $schemas;

	// don't hook on to this text for your standard modules please, use "village"
	// instead.
	// This hook is specifically to allow modules that do other villages to create
	// ambience.
	$texts = modulehook("villagetext",$origtexts);
	//and now a special hook for the village
	$texts = modulehook("villagetext-{$session['user']['location']}",$texts);
	// A race module with no newest player yet answers the 0 it stored: nobody, not a name (maintenance task 107, issue #71;
	// PHP 8 takes 0 for more than "", so village.php told every visitor that "0" was wandering the village).
	if (in_array($texts['newestplayer'] ?? '', [0, '0', null, false], true)) $texts['newestplayer'] = '';
	return $texts;
}
