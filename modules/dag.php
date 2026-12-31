<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
//addnews ready
// mail ready
// translator ready
require_once("lib/sanitize.php");
require_once("lib/datetime.php");
require_once("lib/http.php");

function dag_getmoduleinfo(){
	$info = array(
		"name"=>"Dag Durnick Bounties",
		"author"=>"Darrel Morrone<br>Updates by Andrew Senger, JT Traub, and Eric Stevens",
		"version"=>"1.5",
		"category"=>"Inn",
		"download"=>"core_module",
		"setting_rules"=>array("pairs"=>array(array("bountymin","bountymax"))),
		"art"=>array("place"=>"inn", "scene"=>"dag", "names"=>array("dag"=>"Dag's Bounty Board")),
		"settings"=>array(
			"Dag Durnick Bounty Settings,title",
			"bountymin"=>"Minimum amount per level of target for bounty,int|50",
			"bountymax"=>"Maximum amount per level of target for bounty,int|200",
			"bountylevel"=>"Minimum player level for being a bounty target,int|3",
			"bountyfee"=>"Percentage of bounty kept by Dag Durnick,int|10",
			"maxbounties"=>"How many bounties can a person set per day,int|5",
			"Dag Durnick Notoriety and Bounty Board Settings,title",
			"notorietywin"=>"Notoriety points for each PvP win as the attacker (0 turns notoriety off),int,0,100|1",
			"notorietyinn"=>"Extra notoriety points when the win was an inn attack on a sleeping player,int,0,100|2",
			"boardshow"=>"Show the bounty board at Dag Durnick's table,bool|1",
			"boardsize"=>"How many players each section of the bounty board lists,int,1,50|10"
		),
		"prefs"=>array(
			"Dag Durnick Bounty User Preferences,title",
			"bounties"=>"Bounties set today,int|0",
			"notoriety"=>"Notoriety (PvP wins as the attacker and inn attacks; starts again at a Dragon kill),int|0",
			"innattacks"=>"Inn attacks won (starts again at a Dragon kill),int|0"
		)
	);
	return $info;
}

function dag_install(){
	require_once("modules/dag/install.php");
	$args = func_get_args();
	return call_user_func_array("dag_install_private",$args);
}

function dag_uninstall(){
	output("Dropping bounty table");
	$sql = "DROP TABLE IF EXISTS " . db_prefix("bounty");
	db_query($sql);
	return true;
}

function dag_dohook($hookname, $args){
	require_once("modules/dag/dohook.php");
	$args = func_get_args();
	return call_user_func_array("dag_dohook_private",$args);
}

function dag_run(){
	require_once("modules/dag/run.php");
	$args = func_get_args();
	return call_user_func_array("dag_run_private",$args);
}
?>
