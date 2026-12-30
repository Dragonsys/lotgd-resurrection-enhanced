<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/equipment_authority.php");

tlschema("weapon");

checkday();
$tradeinvalue = round(($session['user']['weaponvalue']*.75),0);
$basetext=array(
	"title"			=>	"MightyE's Weapons",
	"desc"			=>	array(
		"`!MightyE `7stands behind a counter and appears to pay little attention to you as you enter, but you know from experience that he has his eye on every move you make.",
		array("He may be a humble weapons merchant, but he still carries himself with the grace of a man who has used his weapons to kill mightier %s than you.`n`n",translate_inline($session['user']['sex']?"women":"men")),
		"The massive hilt of a claymore protrudes above his shoulder; its gleam in the torch light not much brighter than the gleam off of `!MightyE's`7 bald forehead, kept shaved mostly as a strategic advantage, but in no small part because nature insisted that some level of baldness was necessary.`n`n",
		"`!MightyE`7 finally nods to you, stroking his goatee and looking like he wished he could have an opportunity to use one of these weapons.",
	),
	"tradein"		=>	array(
		"`7You stroll up the counter and try your best to look like you know what most of these contraptions do.",
		array("`!MightyE`7 looks at you and says, \"`#I'll give you `^%s`# trade-in value for your `5%s`#.",$tradeinvalue,$session['user']['weapon']),
		"Just click on the weapon you wish to buy, what ever 'click' means`7,\" and looks utterly confused.",
		"He stands there a few seconds, snapping his fingers and wondering if that is what is meant by \"click,\" before returning to his work: standing there and looking good.`n`n",
	),
	"nosuchweapon"	=>	"`!MightyE`7 looks at you, confused for a second, then realizes that you've apparently taken one too many bonks on the head, and nods and smiles.",
	"tryagain"		=>	"Try again?",
	"notenoughgold"	=>	"Waiting until `!MightyE`7 looks away, you reach carefully for the `5%s`7, which you silently remove from the rack upon which it sits. Secure in your theft, you turn around and head for the door, swiftly, quietly, like a ninja, only to discover that upon reaching the door, the ominous `!MightyE`7 stands, blocking your exit. You execute a flying kick. Mid flight, you hear the \"SHING\" of a sword leaving its sheath.... your foot is gone. You land on your stump, and `!MightyE`7 stands in the doorway, claymore once again in its back holster, with no sign that it had been used, his arms folded menacingly across his burly chest.  \"`#Perhaps you'd like to pay for that?`7\" is all he has to say as you collapse at his feet, lifeblood staining the planks under your remaining foot.`n`nYou wake up some time later, having been tossed unconscious into the street.",
	"payweapon"		=>	"`!MightyE`7 takes your `5%s`7 and promptly puts a price on it, setting it out for display with the rest of his weapons.`n`nIn return, he hands you a shiny new `5%s`7 which you swoosh around the room, nearly taking off `!MightyE`7's head, which he deftly ducks; you're not the first person to exuberantly try out a new weapon.",
);

$schemas = array(
	"title"=>"weapon",
	"desc"=>"weapon",
	"tradein"=>"weapon",
	"nosuchweapon"=>"weapon",
	"tryagain"=>"weapon",
	"notenoughgold"=>"weapon",
	"payweapon"=>"weapon",
);

$basetext['schemas'] = $schemas;
$texts = modulehook("weaponstext",$basetext);
$schemas = $texts['schemas'];

tlschema($schemas['title']);
page_header($texts['title']);
tlschema();

$op = httpget("op");
$shop = resurrection_equipment_shop("weapon");
// Only the protected POST buys; a GET of the old buy link (a restored page, the New Day "Continue") shows the shop.
if ($op=="buy" && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $op = "";

if ($op==""){
  	tlschema($schemas['desc']);
  	if (is_array($texts['desc'])) {
  		foreach ($texts['desc'] as $description) {
  			output_notl(sprintf_translate($description));
  		}
  	} else {
  		output($texts['desc']);
  	}
  	tlschema();


	// The offered tier: the highest level at or below the dragon kills, as 1.1.2 listed it; bound.
	$tier = resurrection_equipment_tier($shop, (int)$session['user']['dragonkills']);
	$result = db_query("SELECT * FROM " . db_prefix("weapons") . " WHERE level=? ORDER BY damage ASC", true, [$tier]);

 	tlschema($schemas['tradein']);
  	if (is_array($texts['tradein'])) {
  		foreach ($texts['tradein'] as $description) {
  			output_notl(sprintf_translate($description));
  		}
  	} else {
  		output($texts['tradein']);
  	}
  	tlschema();

	$wname=translate_inline("`bName`b");
	$wdam=translate_inline("`bDamage`b");
	$wcost=translate_inline("`bCost`b");
	rawoutput("<table border='0' cellpadding='0'>");
	rawoutput("<tr class='trhead'><td>");
	output_notl($wname);
	rawoutput("</td><td align='center'>");
	output_notl($wdam);
	rawoutput("</td><td align='right'>");
	output_notl($wcost);
	rawoutput("</td></tr>");
	$i=0;
	while($row = db_fetch_assoc($result)) {
		$link = true;
		$row = modulehook("modify-weapon", $row);
		if (isset($row['skip']) && $row['skip'] === true) {
			continue;
		}
		if (isset($row['unavailable']) && $row['unavailable'] == true) {
			$link = false;
		}
		rawoutput("<tr class='".($i%2==1?"trlight":"trdark")."'><td>");
		$color = "`)";
		if ($row['value']<=($session['user']['gold']+$tradeinvalue)){

			if ($link) {
				$color = "`&";
				// 1.1.2 drew a GET link here; the purchase is now this item's protected POST form.
				resurrection_equipment_form_open($shop, (int)$row['weaponid'], $tier);
			} else {
				$color = "`7";
			}
			output_notl("%s%s`0",$color,$row['weaponname']);
			if ($link) {
				resurrection_equipment_form_close();
			}
		}else{
			output_notl("%s%s`0",$color,$row['weaponname']);
		}
		// Maintenance task 60: an upgrade within reach is marked after its name.
		rawoutput(resurrection_equipment_mark($shop, $row, (int)$tradeinvalue, $link));
		rawoutput("</td><td align='center'>");
		output_notl("%s%s`0",$color,$row['damage']);
		rawoutput("</td><td align='right'>");
		if (isset($row['alternatetext']) && $row['alternatetext'] > "") {
			output("%s%s`0", $color, $row['alternatetext']);
		} else {
			output_notl("%s%s`0",$color,$row['value']);
		}
		rawoutput("</td></tr>");
		++$i;
	}
	rawoutput("</table>");
	villagenav();
}else if ($op=="buy"){
	// POST + CSRF + the one-use intent issued with this item's form; the purchase runs on the locked account.
	try {
		$id = resurrection_equipment_request();
	} catch (InvalidArgumentException $error) { resurrection_equipment_failure($error); }
	resurrection_consume_action("weapon-buy-$id", resurrection_equipment_context($shop, $id, resurrection_equipment_tier($shop, (int)$session['user']['dragonkills'])));
	try {
		$purchase = resurrection_player_mutation(fn () => resurrection_equipment_purchase($shop, $id));
	} catch (Throwable $error) { resurrection_equipment_failure($error); }
	if ($purchase['outcome']=='missing'){
		tlschema($schemas['nosuchweapon']);
		output($texts['nosuchweapon']);
		tlschema();
		tlschema($schemas['tryagain']);
		addnav($texts['tryagain'],"weapons.php");
		tlschema();
		villagenav();
	}elseif ($purchase['outcome']=='short'){
		// Text only, as in 1.1.2: nothing about the account changes.
		tlschema($schemas['notenoughgold']);
		output($texts['notenoughgold'],$purchase['row']['weaponname']);
		tlschema();
		villagenav();
	}else{
		tlschema($schemas['payweapon']);
		output($texts['payweapon'],$purchase['old'],$purchase['row']['weaponname']);
		tlschema();
		villagenav();
	}
}

page_footer();
?>