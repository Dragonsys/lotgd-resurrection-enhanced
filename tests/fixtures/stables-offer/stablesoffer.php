<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A small module that tries the `stables-offer` hook (maintenance task 139, issue #217). The tests install it to hide a
// mount, refuse a purchase and change a price for one player; a host can install it on a test site to see the hook at
// work. Each setting names mounts by their ID (several, separated by commas), and "Only for this race" limits all of
// it to the players of one race, as the Mount Pack's modules will limit theirs: a blank race means every player.
//   hide     mounts the stables leave out for the player
//   refuse   mounts the player may look at but is refused, with the words in "Refusal text"
//   reprice  mounts that cost the player the gold and gems below instead of the mount's own price
//   badprice mounts for which the module answers with a price that is not a whole number (the stables refuse those)

function stablesoffer_getmoduleinfo(){
	return array(
		"name"=>"Stables Offer (synthetic)",
		"version"=>"1.0",
		"author"=>"Synthetic",
		"category"=>"Tests",
		"settings"=>array(
			"Stables Offer Settings,title",
			"race"=>"Only for this race (blank: every player)|",
			"hide"=>"Mount IDs to hide|",
			"refuse"=>"Mount IDs to refuse|",
			"refusetext"=>"Refusal text|The beast turns its head away from you.",
			"reprice"=>"Mount IDs to reprice|",
			"gold"=>"Price in gold,int|100",
			"gems"=>"Price in gems,int|0",
			"badprice"=>"Mount IDs answered with a bad price|",
		),
	);
}

function stablesoffer_install(){
	module_addhook("stables-offer");
	return true;
}

function stablesoffer_uninstall(){
	return true;
}

function stablesoffer_dohook($hookname,$args){
	global $session;
	if ($hookname !== "stables-offer") return $args;
	$race = get_module_setting("race");
	if ($race !== '' && $session['user']['race'] !== $race) return $args;
	$named = function ($setting) use ($args) {
		return in_array((string)$args['mountid'], array_map('trim', explode(',', (string)get_module_setting($setting))), true);
	};
	if ($named("hide")) $args['hide'] = true;
	if ($named("refuse")) $args['refuse'] = get_module_setting("refusetext");
	if ($named("reprice")) {
		$args['gold'] = (int)get_module_setting("gold");
		$args['gems'] = (int)get_module_setting("gems");
	}
	if ($named("badprice")) $args['gold'] = 'cheap';
	return $args;
}
