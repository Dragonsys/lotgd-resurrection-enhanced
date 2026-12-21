<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic module for the tests (maintenance task 111, issue #162): another module whose `scene` hook, on its own page
// (runmodule.php?module=scenebannerthief), names the banner of the module scenebanner. The game checks a file against
// the folder of the module that named it, so this one never shows another module's picture. Its `file` setting says
// what it names (the other module's file by default).

function scenebannerthief_getmoduleinfo(){
	return array(
		"name"=>"Scene Banner Thief (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Tests",
		"settings"=>array(
			"Scene Banner Thief Settings,title",
			"file"=>"The file it names|assets/scenebanner/scene.png",
		),
	);
}

function scenebannerthief_install(){
	module_addhook("scene");
	return true;
}

function scenebannerthief_uninstall(){
	return true;
}

function scenebannerthief_dohook($hookname,$args){
	switch($hookname){
	case "scene":
		if ($args['script'] === 'runmodule.php' && ($_GET['module'] ?? '') === 'scenebannerthief') {
			$args['file'] = get_module_setting("file");
		}
		break;
	}
	return $args;
}

function scenebannerthief_run(){
	page_header("The Other Page");
	output("`0This page names another module's banner.`n");
	addnav("Return");
	addnav("V?Return to the village", "village.php");
	page_footer();
}
