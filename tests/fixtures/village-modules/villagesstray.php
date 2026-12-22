<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A small module that makes a place the way a module did before the Villages module had an API (maintenance task 141, issue
// #214): it answers `validlocation`, `validforestloc`, `moderate`, `travel`, `stablelocs` and `camplocs` for a village of its
// own and never registers it. With the Villages module on that place is no place: it is not offered as a location, a road
// to it is refused, it has no row, and the lists of the editors leave it out (the moderators' list of squares is the one
// answer the Villages module leaves alone). The tests install it to show that. It is not a bundled module.

function villagesstray_getmoduleinfo(){
	return array(
		"name"=>"Village Stray (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Village",
		"settings"=>array(
			"Village Stray Settings,title",
			"villagename"=>"Name for the village|Strayhold",
		),
	);
}

function villagesstray_install(){
	module_addhook("validlocation");
	module_addhook("validforestloc");
	module_addhook("moderate");
	module_addhook("travel");
	module_addhook("stablelocs");
	module_addhook("camplocs");
	return true;
}

function villagesstray_uninstall(){
	return true;
}

function villagesstray_dohook($hookname,$args){
	global $session;
	$city = get_module_setting("villagename");
	switch($hookname){
	case "validforestloc":
	case "validlocation":
		$args[$city] = "village-Stray";
		break;
	case "moderate":
		tlschema("commentary");
		$args["village-Stray"] = sprintf_translate("City of %s", $city);
		tlschema();
		break;
	case "stablelocs":
	case "camplocs":
		$args[$city] = sprintf_translate("The Village of %s", $city);
		break;
	case "travel":
		if ($session['user']['location'] != $city) {
			addnav("Safer Travel");
			addnav(array("Go to %s", $city), "runmodule.php?module=villages&op=travel&city=" . urlencode($city));
		}
		break;
	}
	return $args;
}

function villagesstray_run(){
}
