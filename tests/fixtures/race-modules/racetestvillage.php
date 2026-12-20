<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic race module for the tests (maintenance task 105, issue #74): a race with a village of its own whose setrace
// hook puts the player there whether or not the village is a place. Its validlocation answer is given while the villages
// module is active, as the real race modules' is, or while its `isplace` setting is on (task 105's tests stand for
// the villages module with that setting); maintenance task 106 (issue #72) runs it with the villages module as well.

function racetestvillage_getmoduleinfo(){
	return array(
		"name"=>"Race - Test Village (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Races",
		"settings"=>array(
			"Test Village Settings,title",
			"villagename"=>"Name for the village|Testville",
			"isplace"=>"Is the village a place (stands for the villages module being active),bool|0",
		),
	);
}

function racetestvillage_install(){
	module_addhook("chooserace");
	module_addhook("setrace");
	module_addhook("racenames");
	module_addhook("validlocation");
	return true;
}

function racetestvillage_uninstall(){
	return true;
}

function racetestvillage_dohook($hookname,$args){
	global $session;
	$race = "Testling";
	switch($hookname){
	case "racenames":
		$args[$race] = $race;
		break;
	case "chooserace":
		output("`0In the village of %s, the Testlings keep their records.`n`n", get_module_setting("villagename"));
		require_once('lib/race_onboarding.php');
		resurrection_race_form($race);
		break;
	case "setrace":
		if ($session['user']['race'] == $race) {
			output("`&You are a Testling.`n");
			$session['user']['location'] = get_module_setting("villagename");
			if (is_module_active("villages")) set_module_pref("homecity", get_module_setting("villagename"), "villages");
		}
		break;
	case "validlocation":
		if (get_module_setting("isplace") || is_module_active("villages")) $args[get_module_setting("villagename")] = "village-$race";
		break;
	}
	return $args;
}

function racetestvillage_run(){
}
