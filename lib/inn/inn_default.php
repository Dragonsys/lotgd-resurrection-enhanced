<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
if ($com=="" && !$comment && $op!="fleedragon") {
	if (module_events("inn", getsetting("innchance", 0)) != 0) {
		if (checknavs()) {
			page_footer();
		} else {
			$skipinndesc = true;
			$session['user']['specialinc'] = "";
			$session['user']['specialmisc'] = "";
			$op = "";
			httpset("op", "");
		}
	}
}

addnav("Things to do");
$args = modulehook("blockcommentarea", array("section"=>"inn"));
if (!isset($args['block']) || $args['block'] != 'yes') {
	addnav("Converse with patrons","inn.php?op=converse");
}
addnav(array("B?Talk to %s`0 the Barkeep",$barkeep),"inn.php?op=bartender");

addnav("Other");
addnav("Get a room (log out)","inn.php?op=room");


if (!$skipinndesc) {
	if ($op=="strolldown"){
		output("You stroll down the stairs of the inn, once again ready for adventure!`n");
	} elseif ($op=="fleedragon") {
		output("You pelt into the inn as if the Devil himself is at your heels.  Slowly you catch your breath and look around.`n");
		output("%s`0 catches your eye and then looks away in disgust at your cowardice!`n`n",$partner);
		// The charm point was taken by the protected flee in inn.php.
		output("You `\$lose`0 a charm point.`n`n");
	} else {
		output("You duck into a dim tavern that you know well.");
		output("The pungent aroma of pipe tobacco fills the air.`n");
	}

	output("You wave to several patrons that you know.");
	if ($session['user']['sex']) {
		output("You give a special wave and wink to %s`0 who is tuning his harp by the fire.",$partner);
	} else {
		output("You give a special wave and wink to %s`0 who is serving drinks to some locals.",$partner);
	}
	output("%s`0 the innkeep stands behind his counter, chatting with someone.",$barkeep);

	$chats = array(
		translate_inline("dragons"),
		translate_inline(getsetting("bard", "`^Seth")),
		translate_inline(getsetting("barmaid", "`%Violet")),
		translate_inline("`#MightyE"),
		translate_inline("fine drinks"),
		$partner,
	);
	$chats = modulehook("innchatter", $chats);
	$talk = $chats[e_rand(0, count($chats)-1)];
	output("You can't quite make out what he is saying, but it's something about %s`0.`n`n", $talk);
	output("The clock on the mantle reads `6%s`0.`n", getgametime());
	modulehook("inn-desc", array());
}
// The bard's songs and the visits with the barmaid or the bard (maintenance task 168, issue #281): once the modules `sethsong`
// and `lovers`, whose links these are and whose translations they keep.
addnav("Things to do");
tlschema("module-lovers");
if ($session['user']['sex']==SEX_MALE){
	addnav(array("F?Flirt with %s", $partner), "inn.php?op=flirt");
	addnav(array("Chat with %s",translate_inline(getsetting("bard", "`^Seth"))), "inn.php?op=chat");
}else{
	addnav(array("F?Flirt with %s", $partner), "inn.php?op=flirt");
	addnav(array("Gossip with %s",translate_inline(getsetting("barmaid", "`%Violet"))), "inn.php?op=chat");
}
tlschema();
if ($op == "" || $op == "strolldown" || $op == "fleedragon") {
	tlschema("module-sethsong");
	addnav(array("L?Listen to %s`0 the Bard", getsetting("bard", "`^Seth")), "inn.php?op=bard");
	tlschema();
}
modulehook("inn", array());
module_display_events("inn", "inn.php");
?>