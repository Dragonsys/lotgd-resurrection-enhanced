<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic module for the tests (maintenance task 111, issue #162): a page of its own (runmodule.php?module=scenebanner)
// whose `scene` hook names a banner of the module's own, the file and the alt text its settings give. The tests change
// the settings to try a good file and the bad ones; the hook answers on its own page only, as the guide's example does.

function scenebanner_getmoduleinfo(){
	return array(
		"name"=>"Scene Banner (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Tests",
		"settings"=>array(
			"Scene Banner Settings,title",
			"file"=>"The banner's file|assets/scenebanner/scene.png",
			"alt"=>"The banner's alt text|",
		),
	);
}

function scenebanner_install(){
	module_addhook("scene");
	return true;
}

function scenebanner_uninstall(){
	return true;
}

function scenebanner_dohook($hookname,$args){
	switch($hookname){
	case "scene":
		if ($args['script'] === 'runmodule.php' && ($_GET['module'] ?? '') === 'scenebanner') {
			$args['file'] = get_module_setting("file");
			if (get_module_setting("alt") !== '') $args['alt'] = get_module_setting("alt");
		}
		break;
	}
	return $args;
}

function scenebanner_run(){
	page_header("The Banner Page");
	output("`0This page has a banner of its own.`n");
	addnav("Return");
	addnav("V?Return to the village", "village.php");
	page_footer();
}
