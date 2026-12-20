<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A synthetic module for the tests (maintenance task 121, issue #176): it answers the `faq-entries` hook with four entries
// in three groups, given out of order, one of them full of markup, code and layout codes. The tests check that the
// F.A.Q.'s page of module questions sorts them into the game's groups, orders them, shows the markup as text, and that
// they go when the module is switched off.

function faqentriesa_getmoduleinfo(){
	return array(
		"name"=>"F.A.Q. Entries A (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Tests",
	);
}

function faqentriesa_install(){
	module_addhook("faq-entries");
	return true;
}

function faqentriesa_uninstall(){
	return true;
}

function faqentriesa_dohook($hookname,$args){
	switch($hookname){
	case "faq-entries":
		$args['entries'][] = array('title'=>'Where is the Moon Well?', 'text'=>'It is behind the inn, down the cellar stairs.', 'section'=>'Places', 'order'=>20);
		$args['entries'][] = array('title'=>'How do the moons work?', 'text'=>'One moon rises each night.`nThe other is a rumor.', 'section'=>'game play', 'order'=>5);
		$args['entries'][] = array('title'=>'Which way to the Mossy Bridge?', 'text'=>'Over the stream.', 'section'=>'PLACES', 'order'=>'10');
		$args['entries'][] = array('title'=>'<b>Bold</b> & <script>alert(1)</script>',
			'text'=>"<script>alert('x')</script><?php echo 'ran'; ?> <img src=x onerror=alert(2)> `4red`0 `cCENTERED`c `HLIT`H `>RIGHT`> `bBOLD",
			'section'=>'Money and items');
		break;
	}
	return $args;
}
