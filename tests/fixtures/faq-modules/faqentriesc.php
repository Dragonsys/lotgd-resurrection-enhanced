<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic module for the tests (maintenance task 125, issue #189): it asks for a page of its own in the F.A.Q. with a
// title, and gives 55 questions in "Places" (the page keeps 50) and one in "Game play" whose title has markup and color
// codes. The page must show them with a table of contents, the contents page must link it by its title, and the
// shared page must not show any of them.

function faqentriesc_getmoduleinfo(){
	return array(
		"name"=>"F.A.Q. Entries C (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Tests",
	);
}

function faqentriesc_install(){
	module_addhook("faq-entries");
	return true;
}

function faqentriesc_uninstall(){
	return true;
}

function faqentriesc_dohook($hookname,$args){
	switch($hookname){
	case "faq-entries":
		$args['page'] = true;
		$args['pagetitle'] = 'The Lantern Guide';
		$args['entries'][] = array('title'=>'`4How<i>`0 do lanterns glow? & why', 'text'=>'With oil.', 'section'=>'Game play', 'order'=>1);
		for ($i = 1; $i <= 55; $i++) {
			$args['entries'][] = array('title'=>'Lantern question ' . $i . '?', 'text'=>'Lantern answer ' . $i . '.', 'section'=>'Places', 'order'=>$i);
		}
		break;
	}
	return $args;
}
