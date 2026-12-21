<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic module for the tests (maintenance task 125, issue #189): it asks for a page of its own in the F.A.Q. and
// gives no title, so the page is "Frequently Asked Questions from <the module's name>".

function faqentriesd_getmoduleinfo(){
	return array(
		"name"=>"F.A.Q. Entries D (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Tests",
	);
}

function faqentriesd_install(){
	module_addhook("faq-entries");
	return true;
}

function faqentriesd_uninstall(){
	return true;
}

function faqentriesd_dohook($hookname,$args){
	switch($hookname){
	case "faq-entries":
		$args['page'] = true;
		$args['entries'][] = array('title'=>'Where does the Ferry leave from?', 'text'=>'The east dock.', 'section'=>'Places', 'order'=>1);
		$args['entries'][] = array('title'=>'What does the Ferry cost?', 'text'=>'Two gold.', 'section'=>'Money and items', 'order'=>1);
		break;
	}
	return $args;
}
