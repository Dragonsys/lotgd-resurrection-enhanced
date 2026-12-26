<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic race module for the tests (maintenance task 105, issue #74): a race with a village of its own whose setrace
// hook puts the player there whether or not the village is a place. Its validlocation answer is given while the villages
// module is off and its `isplace` setting is on (task 105's tests stand for the villages module with that setting);
// maintenance task 106 (issue #72) runs it with the villages module on, where, since maintenance task 141 (issue #214),
// the village is a place because the module registers it with the villages-register hook.

// Maintenance task 142 (issue #221): the race a module registers. The hooks below are the module's own.
function racetestvillage_race(){
	return array("name"=>"Testling");
}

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
	module_addhook("villages-register");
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
		if (get_module_setting("isplace")) $args[get_module_setting("villagename")] = "village-$race";
		break;
	case "villages-register":
		require_once("modules/villages/functions.php");
		$args = villages_register($args, "racetestvillage", array("name"=>get_module_setting("villagename"), "section"=>"village-$race"));
		break;
	}
	return $args;
}

function racetestvillage_run(){
}
