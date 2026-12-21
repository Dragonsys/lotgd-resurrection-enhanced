<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic module for the tests (maintenance task 121, issue #176): it answers the `faq-entries` hook with entries that
// are not well formed, among them one good entry in a group the game does not have. The F.A.Q. must drop what is
// malformed without an error, put the good one in "Modules" and cut the long text.

function faqentriesb_getmoduleinfo(){
	return array(
		"name"=>"F.A.Q. Entries B (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Tests",
	);
}

function faqentriesb_install(){
	module_addhook("faq-entries");
	return true;
}

function faqentriesb_uninstall(){
	return true;
}

function faqentriesb_dohook($hookname,$args){
	switch($hookname){
	case "faq-entries":
		$args['entries'] = array(
			'a string, not an entry',
			array(),
			array('title'=>'No text question'),
			array('text'=>'No title answer'),
			array('title'=>123, 'text'=>'A title that is a number'),
			array('title'=>'Array text question', 'text'=>array('not', 'a', 'string')),
			array('title'=>"   \t  ", 'text'=>'A blank title'),
			array('title'=>"Bad bytes \xff\xfe", 'text'=>'Not UTF-8'),
			null,
			array('title'=>'Unknown group question', 'text'=>'It goes to Modules.', 'section'=>'Secret Lair', 'order'=>'7', 'module'=>'villages', 'code'=>'phpinfo();'),
			array('title'=>'Long answer', 'text'=>str_repeat('x', 5000), 'order'=>'not a number'),
		);
		break;
	}
	return $args;
}
