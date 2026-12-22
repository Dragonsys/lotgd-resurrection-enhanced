<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic race module for the tests (maintenance task 142, issue #221): a race written the way a race module was before
// the shared race helper (lib/race_helper.php), which answers the race hooks and has no `racelegacy_race()` spec. Before the
// task the game offered, set and kept its race; since it, a race a module does not register through the helper is not a
// race the game knows.

function racelegacy_getmoduleinfo(){
	return array(
		"name"=>"Race - Legacy (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Races",
		"download"=>"core_module",
	);
}

function racelegacy_install(){
	module_addhook("chooserace");
	module_addhook("setrace");
	module_addhook("racenames");
	return true;
}

function racelegacy_uninstall(){
	return true;
}

function racelegacy_dohook($hookname,$args){
	global $session;
	$race = "Legacy";
	switch($hookname){
	case "racenames":
		$args[$race] = $race;
		break;
	case "chooserace":
		output("`0The Legacy folk have always kept to the old ways.`n`n");
		require_once('lib/race_onboarding.php');
		resurrection_race_form($race);
		break;
	case "setrace":
		if ($session['user']['race'] == $race) output("`&You are of the Legacy.`n");
		break;
	}
	return $args;
}

function racelegacy_run(){
}
