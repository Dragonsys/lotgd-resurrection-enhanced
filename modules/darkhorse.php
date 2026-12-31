<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

function darkhorse_getmoduleinfo(){
	$info = array(
		"name"=>"Dark Horse Tavern",
		"version"=>"1.1",
		"author"=>"Eric Stevens",
		"category"=>"Forest Specials",
		"download"=>"core_module",
		"art"=>array("scene"=>"darkhorse", "event"=>"darkhorse", "names"=>array("darkhorse"=>"The Dark Horse Tavern"), "namesettings"=>array("darkhorse"=>"tavernname")),
		"settings"=>array(
			"Dark Horse Tavern Settings,title",
			"tavernname"=>"Name of the tavern|Dark Horse Tavern",
		),
		"prefs-mounts"=>array(
			"Dark Horse Tavern Mount Preferences,title",
			"findtavern"=>"Can this mount find the tavern,bool|0",
		),
	);
	return $info;
}

function darkhorse_tavernmount() {
    require_once __DIR__ . '/darkhorse/entry.php';
    try { resurrection_darkhorse_mount_context(); return true; }
    catch (DomainException $error) { return false; }
}

/**
 * The tavern's chance as an event, which the game asks the module for with the chance the module stored: the tavern is
 * never drawn for a player whose mount finds it by itself, who is offered it on the forest page instead. The stored
 * name (and the line 1.1.2's version of this module stored, which meant the same) is answered here; any other stored
 * chance is left to the game's own reading of it (null).
 */
function darkhorse_eventchance($stored) {
    $legacy = 'require_once("modules/darkhorse.php");return(darkhorse_tavernmount()?0:100);';
    if ($stored !== 'bundled:darkhorse-without-tavern-mount' && preg_replace('/\\s+/', '', $stored) !== $legacy) return null;
    return darkhorse_tavernmount() ? 0 : 100;
}

function darkhorse_install(){
    module_addeventhook('forest', 'bundled:darkhorse-without-tavern-mount');
    module_addeventhook('travel', 'bundled:darkhorse-without-tavern-mount');
	$sql = "DESCRIBE " . db_prefix("mounts");
	$result = db_query($sql);
	while($row = db_fetch_assoc($result)) {
		if ($row['Field'] == "tavern") {
			debug("Migrating tavern for all mounts");
			$sql = "INSERT INTO " . db_prefix("module_objprefs") . " (modulename,objtype,setting,objid,value) SELECT 'darkhorse','mounts','findtavern',mountid,tavern FROM " . db_prefix("mounts");
			db_query($sql);
			debug("Dropping tavern field from mounts table");
			$sql = "ALTER TABLE " . db_prefix("mounts") . " DROP tavern";
			db_query($sql);
		}
	}
	module_addhook("forest");
	module_addhook("mountfeatures");
	module_addhook("moderate");
	return true;
}

function darkhorse_uninstall(){
	return true;
}

function darkhorse_dohook($hookname,$args){
	switch($hookname) {
	case "moderate":
		$args['darkhorse'] = get_module_setting("tavernname");
		break;
	case "mountfeatures":
		$tavern = get_module_objpref("mounts", $args['id'], "findtavern");
		$args['features']['Darkhorse']=$tavern;
		break;
	case "forest":
		if(darkhorse_tavernmount()) {
			// add the nav
			addnav("Other");
			$iname = get_module_setting("tavernname");
			require_once("lib/mountname.php");
			list($name, $lcname) = getmountname();
			addnav(array("D?Take %s`0 to %s", $lcname, $iname),
					"runmodule.php?module=darkhorse&op=enter");
		}
		break;
	}
	return $args;
}

function darkhorse_checkday(){
    global $session;
	// Reset special-in just in case checkday kicks in.
	$session['user']['specialinc']="";
	checkday();
	// And now set it back.
	$session['user']['specialinc']="module:darkhorse";
}

function darkhorse_bartender($from){
	global $session;
    // Internal event-dispatch marker is not a player form field.
    unset($_POST['i_am_a_hack']);
	require_once __DIR__ . '/darkhorse/game.php';
	try { $what = \Resurrection\Http\Input::choice($_GET, 'what', ['', 'colors', 'enemies'], ''); }
    catch (InvalidArgumentException $error) { resurrection_darkhorse_refuse(400, 'Invalid request. Nothing was changed.'); }
	if ($what==""){
		output("The grizzled old man behind the bar reminds you very much of a strip of beef jerky.`n`n");
		$dname = translate_inline($session['user']['sex']?"lasshie":"shon");
		output("\"`7Shay, what can I do for you %s?`0\" inquires the toothless fellow.", $dname);
		output("\"`7Don't shee the likesh of your short too offen 'round theshe partsh.`0\"");
		addnav("Learn about my enemies",$from."op=bartender&what=enemies");
		addnav("Learn about colors",$from."op=bartender&what=colors");
	}elseif($what=="colors"){
		output("The old man leans on the bar.");
		output("\"`%Sho you want to know about colorsh, do you?`0\" he asks.`n`n");
		output("You are about to answer when you realize the question was rhetorical.`n`n");
		output("He continues, \"`%To do colorsh, here'sh what you need to do.  Firsht, you ushe a &#0096; mark (found right above the tab key) followed by 1, 2, 3, 4, 5, 6, 7, !, @, #, $, %, ^, &, ), q or Q.  Each of thoshe correshpondsh with a color to look like this: `n`1&#0096;1 `2&#0096;2 `3&#0096;3 `4&#0096;4 `5&#0096;5 `6&#0096;6 `7&#0096;7 `n`!&#0096;! `@&#0096;@ `#&#0096;# `\$&#0096;\$ `%&#0096;% `^&#0096;^ `&&#0096;& `n `)&#0096;) `q&#0096;q `Q&#0096;Q `n`% got it?`0\"`n  You can practice below:", true);
		rawoutput("<form action=\"".$from."op=bartender&what=colors\" method='POST'>");
		try { $testtext = \Resurrection\Http\Input::string($_POST, 'testtext'); }
        catch (InvalidArgumentException $error) { resurrection_darkhorse_refuse(400, 'Invalid text. Nothing was changed.'); }
        if (strlen($testtext)>4096) resurrection_darkhorse_refuse(400, 'Text too long. Nothing was changed.');
		$try = translate_inline("Try");
		rawoutput("<input name='testtext' id='testtext'><input type='submit' class='button' value='$try'></form>");
		addnav("",$from."op=bartender&what=colors");
		rawoutput(resurrection_focus_marker('testtext'));
		if ($testtext) {
			output("`0You entered %s`n", prevent_colors(HTMLEntities($testtext, ENT_COMPAT, getsetting("charset", "ISO-8859-1"))),true);
			output("It looks like %s`n", $testtext);
		}
		output("`0`n`nThese colors can be used in your name, and in any conversations you have.");
	}else if($what=="enemies"){
		try { $who = \Resurrection\Http\Input::string($_GET, 'who'); }
        catch (InvalidArgumentException $error) { resurrection_darkhorse_refuse(400, 'Invalid name. Nothing was changed.'); }
        if (strlen($who)>25) resurrection_darkhorse_refuse(400, 'Invalid name. Nothing was changed.');
		if ($who==""){
			output("\"`7Sho, you want to learn about your enemiesh, do you?  Who do you want to know about?  Well?  Shpeak up!  It only costs `^100`7 gold per person for information.`0\"");
			$subop = httpget('subop');
			if ($subop!="search"){
				$search = translate_inline("Search");
				rawoutput("<form action='".$from."op=bartender&what=enemies&subop=search' method='POST'><input name='name' id='name'><input type='submit' class='button' value='$search'></form>");
				addnav("",$from."op=bartender&what=enemies&subop=search");
				rawoutput(resurrection_focus_marker('name'));
			}else{
				addnav("Search Again",$from."op=bartender&what=enemies");
				$search = "%";
				try { $name = \Resurrection\Http\Input::string($_POST, 'name'); }
                catch (InvalidArgumentException $error) { resurrection_darkhorse_refuse(400, 'Invalid search. Nothing was changed.'); }
                if (mb_strlen($name, 'UTF-8')>50) resurrection_darkhorse_refuse(400, 'Invalid search. Nothing was changed.');
				for ($i=0;$i<strlen($name);$i++){
					$search.=substr($name,$i,1)."%";
				}
				$sql = "SELECT name,alive,location,sex,level,laston,loggedin,login FROM " . db_prefix("accounts") . " WHERE (locked=0 AND name LIKE ?) ORDER BY level DESC LIMIT 101";
				$result = db_query($sql, true, [$search]);
				$max = db_num_rows($result);
				if ($max > 100) {
					output("`n`n\"`7Hey, whatsh you think yoush doin'.  That'sh too many namesh to shay.  I'll jusht tell you 'bout shome of them.`0`n");
					$max = 100;
				}
				$n = translate_inline("Name");
				$lev = translate_inline("Level");
				rawoutput("<table border=0 cellpadding=0><tr><td>$n</td><td>$lev</td></tr>");
				for ($i=0;$i<$max;$i++){
					$row = db_fetch_assoc($result);
					rawoutput("<tr><td><a href='".$from."op=bartender&what=enemies&who=".rawurlencode($row['login'])."'>");
					output_notl("%s", $row['name']);
					rawoutput("</a></td><td>{$row['level']}</td></tr>");
					addnav("",$from."op=bartender&what=enemies&who=".rawurlencode($row['login']));
				}
				rawoutput("</table>");
			}
		}else{
            $url=$from.'op=bartender&what=enemies&who='.rawurlencode($who);
            $context='information:'.$who;
            if ($_SERVER['REQUEST_METHOD']!=='POST') {
                addnav('', $url);
                rawoutput('<form method="POST" action="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">');
                rawoutput(resurrection_action_fields('darkhorse_information',$context));
                rawoutput('<button class="button">Buy information for 100 gold</button></form>');
                addnav('Return to Main Room',$from.'op=tavern');
                return;
            }
            resurrection_consume_action('darkhorse_information',$context);
            if (array_diff(array_keys($_POST),['csrf_token','action_token'])!==[]) resurrection_darkhorse_refuse(400, 'Unknown field. Nothing was changed.');
            resurrection_player_mutation(function () use ($who) {
                global $session;
			if ($session['user']['gold']>=100){
				$sql = "SELECT name,acctid,alive,location,maxhitpoints,gold,sex,level,weapon,armor,attack,race,defense,charm FROM " . db_prefix("accounts") . " WHERE login=? AND locked=0";
				$result = db_query($sql, true, [$who]);
				if (db_num_rows($result)>0){
					$row = db_fetch_assoc($result);
					$row = modulehook("adjuststats", $row);
					$name = str_replace("s", "sh", $row['name']);
					$name = str_replace("S", "Sh", $name);
					output("\"`7Well... letsh shee what I know about %s`7,`0\" he says...`n`n", $name);
					output("`4`bName:`b`6 %s`n", $row['name']);
					output("`4`bRace:`b`6 %s`n",
							translate_inline($row['race'],"race"));
					output("`4`bLevel:`b`6 %s`n", $row['level']);
					output("`4`bHitpoints:`b`6 %s`n", $row['maxhitpoints']);
					output("`4`bGold:`b`6 %s`n", $row['gold']);
					output("`4`bWeapon:`b`6 %s`n", $row['weapon']);
					output("`4`bArmor:`b`6 %s`n", $row['armor']);
					output("`4`bAttack:`b`6 %s`n", $row['attack']);
					output("`4`bDefense:`b`6 %s`n", $row['defense']);
					output("`n`^%s7 ish alsho ", $row['name']);
					$amt=$session['user']['charm'];
					if ($amt == $row['charm']) {
						output("ash ugly ash you are.`n");
					} else if ($amt-10 > $row['charm']) {
						output("`bmuch`b uglier shan you!`n");
					} else if ($amt > $row['charm']) {
						output("uglier shan you.`n");
					} else if ($amt+10 < $row['charm']) {
						output("`bmuch`b more beautiful shan you!`n");
					} else {
						output("more beautiful shan you.`n");
					}
					$session['user']['gold']-=100;
					debuglog("spent 100 gold to learn about an enemy");
				}else{
					output("\"`7Eh..?  I don't know anyone named that.`0\"");
				}
			}else{
				output("\"`7Well... letsh shee what I know about cheapshkates like you,`0\" he says...`n`n");
				output("`4`bName:`b`6 Get some money`n");
				output("`4`bLevel:`b`6 You're too broke`n");
				output("`4`bHitpoints:`b`6 Probably more than you`n");
				output("`4`bGold:`b`6 Definately richer than you`n");
				output("`4`bWeapon:`b`6 Something good enough to lay the smackdown on you`n");
				output("`4`bArmor:`b`6 Probably something more fashionable than you`n");
				output("`4`bAttack:`b`6 Eleventy billion`n");
				output("`4`bDefense:`b`6 Super Duper`n");
			}
            });
		}
	}
	addnav("Return to the Main Room",$from."op=tavern");
}

// $showname: the tavern's name as a heading over the text. darkhorse_run() passes false: there the page title is
// already the tavern's name (Phase 5 task 4 removed headings that repeat the page title).
function darkhorse_runevent($type, $link, $showname=true){
	global $session;
	// Maintenance task 107 (issue #71): the tavern found on the villages module's road runs on the address that module builds, and its links, its
	// games' and its way back are made from it, so no other address is run (the villages module builds the address from the stored journey).
	if ($type === 'travel') {
		require_once 'lib/event_security.php';
		if (!resurrection_event_base_link_valid($type, $link)) resurrection_event_refuse(403, 'Event unavailable.', $link);
	}
	require_once __DIR__ . '/darkhorse/entry.php';
	// Resumed from any other page (the village's, say), the tavern runs on the forest's address, the only other way back.
	$link = resurrection_darkhorse_base_link($link);
	$from = $link;
	$gameret = substr($link, 0, -1);
	$session['user']['specialinc']="module:darkhorse";
	// Every page of the tavern, found in the forest or on the road, shows the tavern's scene (maintenance task 110, issue
	// #95). Its way back is stored too, for the refusals on the old man's page and the games' pages, which read it.
	$outside = resurrection_scene_variant();	// what the page showed outside the tavern: the forest's, or the villages module's road (task 118)
	if ($outside === 'darkhorse') $outside = '';
	resurrection_scene_variant('darkhorse');
	require_once __DIR__ . '/darkhorse/entry.php';
	if (resurrection_darkhorse_return_valid($gameret)) $_SESSION['darkhorse_return'] = $gameret;

	require_once("lib/sanitize.php");
	$iname = get_module_setting("tavernname");

	rawoutput(resurrection_presentation("grey"));
	if ($showname) output_notl("`c`b%s`b`c",$iname);
	$op = httpget('op');
	switch($op){
	case "":
	case "search":
		darkhorse_checkday();
		output("A cluster of trees nearby looks familiar...");
		output("You're sure you've seen this place before.");
		output("As you approach the grove, a strange mist creeps in around you; your mind begins to buzz, and you're no longer sure exactly how you got here.");
		if(darkhorse_tavernmount()) {
			require_once("lib/mountname.php");
			list($name, $lcname) = getmountname();
			output("%s`0 seems to have known the way, however.", $name);
		}
		output("`n`nThe mist clears, and before you is a log building with smoke trailing from its chimney.");
		output("A sign over the door says `7\"%s.\"`0", $iname);
		addnav("Enter the tavern",$from."op=tavern");
		addnav("Leave this place",$from."op=leaveleave");
		require_once __DIR__ . '/darkhorse/entry.php';
		rawoutput(resurrection_darkhorse_leave_form($from."op=leaveleave","Leave this place"));
		break;
	case "tavern":
		darkhorse_checkday();
		output("You stand near the entrance of the tavern and survey the scene before you.");
		output("Whereas most taverns are noisy and raucous, this one is quiet and nearly empty.");
		output("In the corner, an old man plays with some dice.");
		output("You notice that the tables have been etched on by previous adventurers who have found this place before, and behind the bar, a stick of an old man hobbles around, polishing glasses, as though there were anyone here to use them.");
		addnav("Talk to the old man",$from."op=oldman");
		addnav("Talk to the bartender",$from."op=bartender");

		// Special case here.  go and see if the comment area is blocked and
		// if so, don't put the link in.
		$args = modulehook("blockcommentarea", array("section"=>"darkhorse"));
		if (!isset($args['block']) || $args['block'] != 'yes') {
			addnav("Examine the tables",$from."op=tables");
		}
		addnav("Exit the tavern",$from."op=leave");
		require_once __DIR__ . '/darkhorse/entry.php';
		rawoutput(resurrection_darkhorse_leave_form($from."op=leave","Exit the tavern"));
		break;
	case "tables":
		require_once("lib/commentary.php");
		addcommentary();
		commentdisplay("You examine the etchings in the table:`n`n",
				"darkhorse","Add your own etching:");
		addnav("Return to the Main Room",$from."op=tavern");
		break;
	case "bartender":
		darkhorse_bartender($from);
		break;
	case "oldman":
        require_once __DIR__ . '/darkhorse/game.php';
        // A record that cannot be read is not a wager the old man can resume or abandon: it is cleared (op=record).
        $wager = resurrection_darkhorse_record();
        if ($wager === null) resurrection_darkhorse_refuse_wager(409, 'Invalid or inactive wager. Nothing was changed.');
        try {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                resurrection_consume_action('darkhorse_abandon', hash('sha256', (string)$session['user']['specialmisc']));
                $game = \Resurrection\Http\Input::string($_POST, 'game');
                resurrection_player_mutation(function () use ($wager, $game) {
                    global $session;
                    $state = \Modules\DarkHorse\DarkHorseState::abandon($wager, (int)$session['user']['acctid'], $game);
                    $session['user']['specialmisc'] = \Modules\DarkHorse\DarkHorseState::write($state, (int)$session['user']['acctid']);
                });
                $wager['active'] = false;
            }
            if ($wager['active'] ?? false) {
                $_SESSION['darkhorse_return'] = $gameret;
                addnav('Resume game', 'runmodule.php?module=' . $wager['game']);
                $url = $from . 'op=oldman';
                addnav('', $url);
                output('Your game is still active. Abandoning it forfeits the committed stake of %s gold.', $wager['wager']);
                rawoutput('<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">');
                rawoutput(resurrection_action_fields('darkhorse_abandon', hash('sha256', (string)$session['user']['specialmisc'])));
                rawoutput('<button name="game" value="' . $wager['game'] . '" class="button">Abandon game</button></form>');
                break;
            }
        } catch (DomainException|InvalidArgumentException $error) {
            resurrection_darkhorse_refuse_wager(409, 'Invalid or inactive wager. Nothing was changed.');
        }
		darkhorse_checkday();
		addnav("Old Man");
		modulehook("darkhorsegame", array("return"=>$gameret));
		output("The old man looks up at you, his eyes sunken and hollow.");
		output("His red eyes make it seem that he may have been crying recently so you ask him what is bothering him.");
		if ($session['user']['sex'] == SEX_MALE) {
			output("\"`7Aah, I met an adventurer in the woods, and figured I'd play a little game with her, but she won and took almost all of my money.`0\"`n`n");
		} else {
			output("\"`7Aah, I met an adventurer in the woods, and figured I'd play a little game with him, but he won and took almost all of my money.`0\"`n`n");
		}
		$c = navcount();
		if ($c != 0) {
			output("`0\"`7Say... why not do an old man a favor and let me try to win some of it back from you?");
			if ($c > 1) output(" I can play several games!`0\"");
			else output(" Shall we play a game?`0\"");
		}

		addnav("Return to the Main Room",$from."op=tavern");
		break;
	case "record":
		// The record of a game that cannot be read (maintenance task 110, issue #95): the old man cannot resume or abandon
		// it, so the player clears it here. The refusals of the old man, the games and the exit offer all point to this page.
		require_once __DIR__ . '/darkhorse/entry.php';
		addnav("Return to the Main Room",$from."op=tavern");
		if (resurrection_darkhorse_record() !== null) {
			output("The old man waves a hand.  \"`7Nothing wrong with the tally of your game, shay.  Talk to me about it.`0\"");
			addnav("Talk to the old man",$from."op=oldman");
			break;
		}
		output("The old man squints at a scrap of paper, so creased and smudged that nothing on it can be read.");
		output("\"`7Shay, I can't make out what we wagered on thish one.  Nobody gets paid back, and nobody getsh charged.  Shall I tear it up?`0\"`n`n");
		if (resurrection_darkhorse_clear_record($from."op=record")) {
			output("He tears the scrap in two and drops the pieces behind the bar.  \"`7There, a clean shlate.  Fancy a game?`0\"");
			addnav("Talk to the old man",$from."op=oldman");
		}
		break;
	case "leave":
        require_once __DIR__ . '/darkhorse/entry.php';
        if (!resurrection_darkhorse_leave($from."op=leave")) break;
		output("You duck out of the tavern, and wander into the thick foliage around you.");
		output("That strange mist revisits you, making your mind buzz.");
		output("The mist clears, and you find yourself again where you were before the mist first covered you.");
		if(!darkhorse_tavernmount()) {
			output(" How exactly you got to the tavern is not exactly clear.");
		}
		$session['user']['specialinc']="";
		resurrection_scene_variant($outside);	// out of the tavern: the page is the forest again, or the road
		break;
	case "leaveleave":
        require_once __DIR__ . '/darkhorse/entry.php';
        if (!resurrection_darkhorse_leave($from."op=leaveleave")) break;
		output("You decide that the tavern holds no appeal for you today.");
		$session['user']['specialinc']="";
		resurrection_scene_variant($outside);
		break;
	}
	rawoutput("</span>");
}

function darkhorse_run(){
    global $session;
    require_once __DIR__ . '/darkhorse/entry.php';
    if (($_GET['op'] ?? '')!=='enter') resurrection_darkhorse_refuse(400, 'Invalid tavern action. Nothing was changed.');
    page_header(get_module_setting('tavernname'));
    if (resurrection_darkhorse_enter()) {
        httpset('op','tavern');
        darkhorse_runevent('forest','forest.php?',false);
    }
    page_footer();
}
?>
