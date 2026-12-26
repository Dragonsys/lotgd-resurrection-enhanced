<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A small module that adds a village through the Villages module's API (maintenance task 141, issue #214). The tests install
// it to see a registered village get its row, its texts and blocks, a road and a place in the game's lists; a host can install
// it on a test site to see the `villages-register` hook at work. It is a model for a module that makes a village of its own:
// it answers `villages-register` with villages_register() and nothing else about the village. It is not a bundled module.
//   villagename   the village's name (the setting is read each time the Villages module asks, so a rename is a changed setting)
//   section       the village's commentary section; blank takes the one the Villages module makes from the village's ID
//   travel        the road to the village when its row is made: 0 none, 1 the usual road, 2 a dangerous road

function villagesample_getmoduleinfo(){
	return array(
		"name"=>"Village Sample (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Village",
		"settings"=>array(
			"Village Sample Settings,title",
			"villagename"=>"Name for the village|Sampleton",
			"section"=>"Commentary section (blank: the Villages module's own)|village-Sample",
			"travel"=>"The road to the village when it is made,range,0,2,1|1",
		),
	);
}

function villagesample_install(){
	module_addhook("villages-register");
	module_addhook("villagetext");
	return true;
}

function villagesample_uninstall(){
	return true;
}

function villagesample_dohook($hookname,$args){
	global $session;
	$city = trim((string)get_module_setting("villagename"));
	switch($hookname){
	case "villages-register":
		// A count the tests read, to see how often the Villages module asks.
		$GLOBALS['villagesample_asked'] = ($GLOBALS['villagesample_asked'] ?? 0) + 1;
		require_once("modules/villages/functions.php");
		$spec = array(
			"name"=>$city,
			"texts"=>array(
				"title"=>array("The Quiet Streets of %s", $city),
				"text"=>array("`2You stand in %s, a village that was added by a module. Smoke rises from a dozen chimneys.`n", $city),
				"gatenav"=>"Sample Gates",
				"sayline"=>"chirps",
			),
			"open"=>array("stables.php"),
			"travel"=>(int)get_module_setting("travel"),
		);
		$section = (string)get_module_setting("section");
		if ($section !== "") $spec["section"] = $section;
		$args = villages_register($args, "villagesample", $spec);
		break;
	case "villagetext":
		// Something that is not an editor topic stays in the module's own village text hook.
		if ($session['user']['location'] == $city) {
			$args['newest'] = "`2A sparrow lands on the well.";
			$args['schemas']['newest'] = "module-villagesample";
		}
		break;
	}
	return $args;
}

function villagesample_run(){
}
