<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/commentary.php");
require_once("lib/http.php");
require_once("lib/events.php");
require_once("lib/experience.php");
require_once("lib/village_texts.php");

tlschema('village');
$texts = resurrection_village_texts();
$schemas = $texts['schemas'];

tlschema($schemas['title']);
page_header($texts['title']);
tlschema();

addcommentary();
$skipvillagedesc = handle_event("village");
checkday();

if ($session['user']['slaydragon'] == 1) {
	$session['user']['slaydragon'] = 0;
}


if ($session['user']['alive']){ }else{
	redirect("shades.php");
}

if (getsetting("automaster",1) && $session['user']['seenmaster']!=1){
	//masters hunt down truant students
	$level = $session['user']['level']+1;
	$dks = $session['user']['dragonkills'];
	$expreqd = exp_for_next_level($level, $dks);
	// A village that hides training from this player (the villages module does for a visitor) has no yard to send them
	// to: the village's texts above have already set what it blocks, and the player stays on the village page.
	if ($session['user']['experience']>$expreqd &&
			$session['user']['level']<15 &&
			!is_blocked("train.php") && !is_blocked("train.php?op=autochallenge")){
		redirect("train.php?op=autochallenge");
	}
}

$op = httpget('op');
$com = httpget('comscroll');
$refresh = httpget("refresh");
$commenting = httpget("commenting");
$comment = httppost('insertcommentary');
// Don't give people a chance at a special event if they are just browsing
// the commentary (or talking) or dealing with any of the hooks in the village.
if (!$op && $com=="" && !$comment && !$refresh && !$commenting) {
	// The '1' should really be sysadmin customizable.
	if (module_events("village", getsetting("villagechance", 0)) != 0) {
		if (checknavs()) {
			page_footer();
		} else {
			// Reset the special for good.
			$session['user']['specialinc'] = "";
			$session['user']['specialmisc'] = "";
			$skipvillagedesc=true;
			$op = "";
			httpset("op", "");
		}
	}
}

tlschema($schemas['gatenav']);
addnav($texts['gatenav']);
tlschema();

addnav("F?Forest","forest.php");
// Maintenance task 95 (#33): the healer, the bank and the shops' reach on one page, before the forest.
// A village that hides the forest (the capital of the villages module) does not offer the page that gets the player ready for it (task 106, #72).
if (!is_blocked("forest.php")) addnav("Y?Get Ready for the Forest","getready.php");
if (getsetting("pvp",1)){
	addnav("S?Slay Other Players","pvp.php");
}
addnav("Q?`%Quit`0 to the fields","login.php?op=logout",true);
if (getsetting("enablecompanions",true)) {
	tlschema($schemas['mercenarycamp']);
	addnav($texts['mercenarycamp'], "mercenarycamp.php");
	tlschema();
}

tlschema($schemas['fightnav']);
addnav($texts['fightnav']);
tlschema();
addnav("u?Bluspring's Warrior Training","train.php");
if (@file_exists("lodge.php")) {
	addnav("J?JCP's Hunter Lodge","lodge.php");
}

tlschema($schemas['marketnav']);
addnav($texts['marketnav']);
tlschema();
tlschema($schemas['weaponshop']);
addnav("W?".$texts['weaponshop'],"weapons.php");
tlschema();
tlschema($schemas['armorshop']);
addnav("A?".$texts['armorshop'],"armor.php");
tlschema();
addnav("B?Ye Olde Bank","bank.php");
addnav("Z?Ze Gypsy Tent","gypsy.php");
if (getsetting("betaperplayer", 1) == 1 && @file_exists("pavilion.php")) {
	addnav("E?Eye-catching Pavilion","pavilion.php");
}

tlschema($schemas['tavernnav']);
addnav($texts['tavernnav']);
tlschema();
tlschema($schemas['innname']);
addnav("I?".$texts['innname']."`0","inn.php",true);
tlschema();
tlschema($schemas['stablename']);
addnav("M?".$texts['stablename']."`0","stables.php");
tlschema();

addnav("G?The Gardens", "gardens.php");
addnav("R?Curious Looking Rock", "rock.php");
if (getsetting("allowclans",1)) addnav("C?Clan Halls","clan.php");

tlschema($schemas['infonav']);
addnav($texts['infonav']);
tlschema();
addnav("??F.A.Q. (newbies start here)", "petition.php?op=faq");
addnav("N?Daily News","news.php");
addnav("L?List Warriors","list.php");
addnav("o?Hall o' Fame","hof.php");

tlschema($schemas['othernav']);
addnav($texts['othernav']);
tlschema();
addnav("P?Preferences","prefs.php");
if (!file_exists("lodge.php")) {
	addnav("Refer a Friend", "referral.php");
}

// The superuser links (Moderation, Staff home, New Day) are added by page_footer() on every game page
// (lib/staff_gamenav.php, maintenance task 87).
//let users try to cheat, we protect against this and will know if they try.
addnav("","staff/superuser.php");
addnav("","staff/user.php");
addnav("","staff/taunt.php");
addnav("","staff/creatures.php");
addnav("","staff/configuration.php");
addnav("","staff/badword.php");
addnav("","staff/armoreditor.php");
addnav("","staff/bios.php");
addnav("","staff/badword.php");
addnav("","staff/donators.php");
addnav("","staff/referers.php");
addnav("","retitle.php");
addnav("","staff/stats.php");
addnav("","staff/viewpetition.php");
addnav("","staff/weaponeditor.php");

// Maintenance task 94 (issue #29): a player killed while away is told how, once.
require_once __DIR__ . '/lib/death_summary.php';
rawoutput(resurrection_death_unseen_html());
// Maintenance task 64 (#27): forest fights left in the last hour before the new day are about to be lost.
rawoutput(resurrection_fights_left_warning());
// Maintenance task 66 (#30): links straight to the oldest new message and the oldest new post here.
require_once __DIR__ . '/lib/catch_up.php';
rawoutput(resurrection_catch_up('village.php', $texts['section'], 25));
if (!$skipvillagedesc) {
	modulehook("collapse{", array("name"=>"villagedesc-".$session['user']['location']));
	tlschema($schemas['text']);
	output($texts['text']);
	tlschema();
	modulehook("}collapse");
	modulehook("collapse{", array("name"=>"villageclock-".$session['user']['location']));
	tlschema($schemas['clock']);
	output($texts['clock'],getgametime());
	tlschema();
	modulehook("}collapse");
	modulehook("village-desc",$texts);
	//support for a special village-only hook
	modulehook("village-desc-{$session['user']['location']}",$texts);
	if ($texts['newestplayer'] > "" && $texts['newest']) {
		modulehook("collapse{", array("name"=>"villagenewest-".$session['user']['location']));
		tlschema($schemas['newest']);
		output($texts['newest'], $texts['newestplayer']);
		tlschema();
		$id = $texts['newestid'];
		if ($session['user']['superuser'] & SU_EDIT_USERS && $id) {
			$edit = translate_inline("Edit");
			rawoutput(" [<a href='staff/user.php?op=edit&userid=$id'>$edit</a>]");
			addnav("","staff/user.php?op=edit&userid=$id");
		}
		output_notl("`n");
		modulehook("}collapse");
	}
}
modulehook("village",$texts);
//special hook for all villages... saves queries...
modulehook("village-{$session['user']['location']}",$texts);

if ($skipvillagedesc) output("`n");

$args = modulehook("blockcommentarea", array("section"=>$texts['section']));
if (!isset($args['block']) || $args['block'] != 'yes') {
		tlschema($schemas['talk']);
		output($texts['talk']);
		tlschema();
		commentdisplay("",$texts['section'],"Speak",25,$texts['sayline'], $schemas['sayline']);
}

module_display_events("village", "village.php");
page_footer();
?>