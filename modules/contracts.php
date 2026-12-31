<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready
// Daily Contracts (maintenance task 115, issue #39): each new day a player is given a few goals (win forest fights, find
// a forest event, deposit gold, win a PvP fight, collect a bounty at Dag's) and collects a reward for each at the
// village's contract board. docs/MAINT115-20261218.md.

function contracts_getmoduleinfo(){
	$info = array(
		"name"=>"Daily Contracts",
		"author"=>"Eric Baugh",
		"version"=>"1.2",
		"category"=>"Village",
		"download"=>"core_module",
		"art"=>array("scene"=>"contracts", "names"=>array("contracts"=>"The Contract Board")),
		"settings"=>array(
			"Daily Contracts,title",
			"goalcount"=>"How many contracts each player is given each new day (fewer when fewer kinds are on),range,1,5,1|3",
			"Rewards,title",
			"goldperlevel"=>"Gold paid for each contract collected per level of the player,int,0,1000|20",
			"expperlevel"=>"Experience paid for each contract collected per level of the player,int,0,1000|8",
			"bonusgems"=>"Gems paid once a day when a player has collected every contract of the day (0 turns the bonus off),int,0,10|1",
			"Win forest fights,title",
			"use_win"=>"Offer this contract,bool|1",
			"target_win"=>"Forest fights to win,int,1,100|5",
			"Win a thrillseeking fight,title",
			"use_thrill"=>"Offer this contract,bool|1",
			"target_thrill"=>"Thrillseeking fights to win,int,1,100|2",
			"Win a fight searching suicidally,title",
			"use_suicide"=>"Offer this contract (only to players who may search suicidally),bool|1",
			"target_suicide"=>"Suicidal fights to win,int,1,100|1",
			"Find a forest event,title",
			"use_event"=>"Offer this contract (only while the forest can draw an event),bool|1",
			"target_event"=>"Forest events to find,int,1,100|1",
			"Deposit gold in the bank,title",
			"use_bank"=>"Offer this contract,bool|1",
			"target_bank"=>"Gold to add to the bank balance in a day for each level of the player,int,1,100000|50",
			"Win a PvP fight,title",
			"use_pvp"=>"Offer this contract (only while PvP is on),bool|1",
			"target_pvp"=>"PvP fights to win,int,1,100|1",
			"Collect a bounty at Dag Durnick's table,title",
			"use_bounty"=>"Offer this contract (only while Dag Durnick's module is active and PvP is on),bool|1",
			"target_bounty"=>"Bounties to collect,int,1,100|1"
		),
		"prefs"=>array(
			"Daily Contracts User Preferences,title",
			"drawn"=>"Contracts drawn for today,viewonly|0",
			"goals"=>"Today's contracts (kind:target; kept by the module),viewonly|",
			"collected"=>"Contracts collected today,viewonly|",
			"bonus"=>"Bonus paid today,viewonly|0",
			"bank0"=>"Bank balance when the contracts were drawn,viewonly|0",
			"p_win"=>"Progress: forest fights won,viewonly|0",
			"p_thrill"=>"Progress: thrillseeking fights won,viewonly|0",
			"p_suicide"=>"Progress: suicidal fights won,viewonly|0",
			"p_event"=>"Progress: forest events found,viewonly|0",
			"p_bank"=>"Progress: gold added to the bank,viewonly|0",
			"p_pvp"=>"Progress: PvP fights won,viewonly|0",
			"p_bounty"=>"Progress: bounties collected,viewonly|0"
		)
	);
	return $info;
}

function contracts_install(){
	require_once("modules/contracts/install.php");
	$args = func_get_args();
	return call_user_func_array("contracts_install_private",$args);
}

function contracts_uninstall(){
	return true;
}

function contracts_dohook($hookname, $args){
	require_once("modules/contracts/dohook.php");
	$args = func_get_args();
	return call_user_func_array("contracts_dohook_private",$args);
}

function contracts_run(){
	require_once("modules/contracts/run.php");
	$args = func_get_args();
	return call_user_func_array("contracts_run_private",$args);
}
?>
