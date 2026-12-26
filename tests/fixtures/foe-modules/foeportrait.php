<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic module for the tests (maintenance task 138, issue #212): a page of its own (runmodule.php?module=foeportrait)
// that stores a forest fight with a foe of the module's own and offers the game's fight page, and a `creatureportrait`
// hook that names a picture of the module's own for that foe, the path its settings give, as a module such as the Twin
// Rats does. The tests change the setting to try a good file and the bad ones.

function foeportrait_getmoduleinfo(){
	return array(
		"name"=>"Foe Portrait (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Tests",
		"settings"=>array(
			"Foe Portrait Settings,title",
			"src"=>"The foe's picture|assets/foeportrait/foe.png",
			"type"=>"The foe's creature type|beast",
		),
	);
}

function foeportrait_install(){
	module_addhook("creatureportrait");
	return true;
}

function foeportrait_uninstall(){
	return true;
}

function foeportrait_dohook($hookname,$args){
	switch($hookname){
	case "creatureportrait":
		// Only the module's own foe: it is marked in the stored fight, as the Twin Rats mark theirs.
		if (is_array($args['creature'] ?? null) && ($args['creature']['createdby'] ?? '') === 'foeportrait') {
			$args['type'] = get_module_setting("type");
			if (get_module_setting("src") !== '') $args['src'] = get_module_setting("src");
		}
		break;
	}
	return $args;
}

function foeportrait_run(){
	global $session;
	require_once("lib/forestoutcomes.php");
	page_header("The Foe Page");
	$rows = db_query("SELECT * FROM ".db_prefix('creatures')." WHERE forest=1 AND creatureattack>0 ORDER BY creaturelevel, creatureid LIMIT 1");
	$badguy = buffbadguy($rows[0] + array('playerstarthp' => $session['user']['hitpoints'], 'diddamage' => 0));
	$badguy['creaturename'] = "Fixture Rat";
	$badguy['creatureweapon'] = "yellow teeth";
	$badguy['creaturegold'] = 0;
	// The ID of no creature of the game, so the fight page shows no portrait of a stock creature for it.
	$badguy['creatureid'] = 2000000000;
	$badguy['createdby'] = 'foeportrait';
	$badguy['creaturemaxhealth'] = $badguy['creaturehealth'];
	$session['user']['badguy'] = createstring(array('enemies' => array($badguy), 'options' => array('type' => 'forest', 'encounter' => bin2hex(random_bytes(16)), 'search' => '')));
	output("`0A rat bars the way.`n");
	addnav("Fight");
	addnav("F?Fight the rat", "forest.php?op=fight");
	page_footer();
}
