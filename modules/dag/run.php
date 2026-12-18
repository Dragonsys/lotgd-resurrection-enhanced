<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
function dag_run_private(){
	require_once("modules/dag/misc_functions.php");
	global $session;
    require_once 'modules/dag/security.php';
    require_once 'modules/dag/board.php';
    if (httpget('op') === 'finalize') {
        resurrection_consume_action('dag-place', (string)$session['user']['acctid']);
    }
    // Collecting won bounties (issue #40) pays gold, so it is a POST with its own one-use token: a repeated form is refused.
    if (httpget('op') === 'collect') {
        resurrection_consume_action('dag-collect', (string)$session['user']['acctid']);
    }
	if (httpget('manage')!="true"){
		page_header("Dag Durnick's Table");
		output(resurrection_presentation("violet"),true);
	}else{
		dag_manage();
	}

	$op = httpget('op');

	addnav("Navigation");
	addnav("I?Return to the Inn","inn.php");
	if ($op != '')
		addnav("Talk to Dag Durnick", "runmodule.php?module=dag");

	if ($op=="list"){
		output("Dag fishes a small leather bound book out from under his cloak, flips through it to a certain page and holds it up for you to see.");
		output("\"`7Deese ain't the most recent figgers, I ain't just had time to get th' other numbers put in.`0\"`n`n");
		// ***ADDED***
		// By Andrew Senger
		// Added for new Bounty Code
		output("`c`bThe Bounty List`b`c`n");
		$result = db_query('SELECT bountyid,amount,target,setter,setdate FROM ' . db_prefix('bounty') . ' WHERE status=0 AND setdate<=? ORDER BY bountyid ASC',true,[date('Y-m-d H:i:s')]);
		rawoutput("<table border=0 cellpadding=2 cellspacing=1".resurrection_presentation("grid-fit").">");
		$amount = translate_inline("Amount");
		$level = translate_inline("Level");
		$name = translate_inline("Name");
		$loc = translate_inline("Location");
		$sex = translate_inline("Sex");
		$alive = translate_inline("Alive");
		$last = translate_inline("Last On");
		rawoutput("<tr class='trhead'><td><b>$amount</b></td><td><b>$level</b></td><td><b>$name</b></td><td><b>$loc</b></td><td><b>$sex</b></td><td><b>$alive</b></td><td><b>$last</b></td>");
		$listing = array();
		$totlist = 0;
		for($i=0;$i<db_num_rows($result);$i++){
			$row = db_fetch_assoc($result);
			$amount = (int)$row['amount'];
			$result2 = db_query('SELECT name,alive,sex,level,laston,loggedin,lastip,location FROM ' . db_prefix('accounts') . ' WHERE acctid=?',true,[(int)$row['target']]);
			if (db_num_rows($result2) == 0) {
				/* this person has been deleted, clear bounties */

				continue;
			}
			$row2 = db_fetch_assoc($result2);
			$yesno = 0;
			for($j=0;$j<=$i;$j++){
				if(isset($listing[$j]) &&
						$listing[$j]['Name'] == $row2['name']) {
					$listing[$j]['Amount'] = $listing[$j]['Amount'] + $amount;
					$yesno = 1;
				}
			}

			if ($yesno==0) {
				$loggedin = (date("U")-strtotime($row2['laston'])<getsetting("LOGINTIMEOUT",900) && $row2['loggedin']);
				$listing[] = array('Amount'=>$amount,'Level'=>$row2['level'],'Name'=>$row2['name'],'Location'=>$row2['location'],'Sex'=>$row2['sex'],'Alive'=>$row2['alive'],'LastOn'=>$row2['laston'], 'LoggedIn'=>$loggedin);
				$totlist = $totlist + 1;
			}
		}
		$sort = httpget("sort");
		if ($sort=="level")
			usort($listing, 'dag_sortbountieslevel');
		elseif ($sort != "")
			usort($listing, 'dag_sortbounties');
		else
			usort($listing, 'dag_sortbountieslevel');
		for($i=0;$i<$totlist;$i++) {
			rawoutput("<tr class='".($i%2?"trdark":"trlight")."'><td>");
			output_notl("`^%s`0", $listing[$i]['Amount']);
			rawoutput("</td><td>");
			output_notl("`^%s`0", $listing[$i]['Level']);
			rawoutput("</td><td>");
			output_notl("`^%s`0", $listing[$i]['Name']);
			rawoutput("</td><td>");
			output($listing[$i]['LoggedIn']?"`#Online`0":$listing[$i]['Location']);
			rawoutput("</td><td>");
			output($listing[$i]['Sex']?"`!Female`0":"`!Male`0");
			rawoutput("</td><td>");
			output($listing[$i]['Alive']?"`1Yes`0":"`4No`0");
			rawoutput("</td><td>");
			$laston = relativedate($listing[$i]['LastOn']);
			output_notl("%s", $laston);
			rawoutput("</td></tr>");
		}
		rawoutput("</table>");
		// ***END ADDING***
	}else if ($op=="addbounty"){
		if (get_module_pref("bounties") >= get_module_setting("maxbounties")) {
			output("Dag gives you a piercing look.");
			output("`7\"Ye be thinkin' I be an assassin or somewhat?  Ye already be placin' more than 'nuff bounties for t'day.  Now, be ye gone before I stick a bounty on yer head fer annoyin' me.\"`n`n");
		} else {
			$fee = get_module_setting("bountyfee");
			if ($fee < 0 || $fee > 100) {
				$fee = 10;
				// Invalid configuration uses the historical fallback without a GET write.
			}
			$min = get_module_setting("bountymin");
			$max = get_module_setting("bountymax");
			output("Dag Durnick glances up at you and adjusts the pipe in his mouth with his teeth.`n");
			output("`7\"So, who ye be wantin' to place a hit on? Just so ye be knowing, they got to be legal to be killin', they got to be at least level %s, and they can't be having too much outstandin' bounty nor be getting hit too frequent like, so if they ain't be listed, they can't be contracted on!  We don't run no slaughterhouse here, we run a.....business.  Also, there be a %s%% listin' fee fer any hit ye be placin'.\"`n`n", get_module_setting("bountylevel"), get_module_setting("bountyfee"));
			rawoutput("<form action='runmodule.php?module=dag&op=finalize' method='POST'>");
            rawoutput(resurrection_action_fields('dag-place', (string)$session['user']['acctid']));
			resurrection_label_open('dag-contractname');
			output("`2Target: ");
			resurrection_label_close();
			rawoutput("<input name='contractname'".resurrection_control_id('dag-contractname').">");
			output_notl("`n");
			resurrection_label_open('dag-amount');
			output("`2Amount to Place: ");
			resurrection_label_close();
			rawoutput("<input name='amount'".resurrection_control_id('dag-amount')." width='5'>");
			output_notl("`n`n");
			$final = translate_inline("Finalize Contract");
			rawoutput("<input type='submit' class='button' value='$final'>");
			rawoutput("</form>");
			addnav("","runmodule.php?module=dag&op=finalize");
		}
	}elseif ($op=="finalize") {
        try {
            $contractname = \Resurrection\Http\Input::string($_POST,'contractname');
            $amount = \Resurrection\Http\Input::integer($_POST,'amount',0,1);
            if ($amount < 1 || $amount > 2147483647 || strlen($contractname) > 100 || !mb_check_encoding($contractname,'UTF-8')) throw new InvalidArgumentException();
        } catch (InvalidArgumentException $error) { dag_refuse(400, 'Invalid bounty input. Nothing was changed.'); }
        if (httpget('subfinal') === '1') {
            $result = db_query('SELECT acctid,name,login,level,locked,age,dragonkills,pk,experience FROM ' . db_prefix('accounts') . ' WHERE name=? AND locked=0',true,[$contractname]);
        } else {
            $name = dag_name_pattern($contractname);
            $result = db_query('SELECT acctid,name,login,level,locked,age,dragonkills,pk,experience FROM ' . db_prefix('accounts') . " WHERE name LIKE ? ESCAPE '!' AND locked=0 LIMIT 101",true,[$name]);
        }
		if (db_num_rows($result) == 0) {
			output("Dag Durnick sneers at you, `7\"There not be anyone I be knowin' of by that name.  Maybe ye should come back when ye got a real target in mind?\"");
		} elseif(db_num_rows($result) > 100) {
			output("Dag Durnick scratches his head in puzzlement, `7\"Ye be describing near half th' town, ye fool?  Why don't ye be giving me a better name now?\"");
		} elseif(db_num_rows($result) > 1) {
			output("Dag Durnick searches through his list for a moment, `7\"There be a couple of 'em that ye could be talkin' about.  Which one ye be meaning?\"`n");
			rawoutput("<form action='runmodule.php?module=dag&op=finalize&subfinal=1' method='POST'>");
            rawoutput(resurrection_action_fields('dag-place', (string)$session['user']['acctid']));
			resurrection_label_open('dag-contractname');
			output("`2Target: ");
			resurrection_label_close();
			rawoutput("<select name='contractname'".resurrection_control_id('dag-contractname').">");
			for ($i=0;$i<db_num_rows($result);$i++){
				$row = db_fetch_assoc($result);
				rawoutput("<option value=\"".htmlspecialchars($row['name'],ENT_QUOTES,'UTF-8')."\">".full_sanitize($row['name'])."</option>");
			}
			rawoutput("</select>");
			output_notl("`n`n");
			// Amount was strictly typed before the name search.
			resurrection_label_open('dag-amount');
			output("`2Amount to Place: ");
			resurrection_label_close();
			rawoutput("<input name='amount'".resurrection_control_id('dag-amount')." width='5' value='$amount'>");
			output_notl("`n`n");
			$final = translate_inline("Finalize Contract");
			rawoutput("<input type='submit' class='button' value='$final'>");
			rawoutput("</form>");
			addnav("","runmodule.php?module=dag&op=finalize&subfinal=1");
		} else {
			// Now, we have just the one, so check it.
			$row  = db_fetch_assoc($result);
			if ($row['locked']) {
				output("Dag Durnick sneers at you, `7\"There not be anyone I be knowin' of by that name.  Maybe ye should come back when ye got a real target in mind?\"");
			} elseif ($row['login'] == $session['user']['login']) {
				output("Dag Durnick slaps his knee laughing uproariously, `7\"Ye be wanting to take out a contract on yerself?  I ain't be helping no suicider, now!\"");
			} elseif ($row['level'] < get_module_setting("bountylevel") ||
						($row['age'] < getsetting("pvpimmunity",5) &&
						 $row['dragonkills'] == 0 && $row['pk'] == 0 &&
						 $row['experience'] < getsetting("pvpminexp",1500))) {
				output("Dag Durnick stares at you angrily, `7\"I told ye that I not be an assassin.  That ain't a target worthy of a bounty.  Now get outta me sight!\"");
			} else {
				// All good!
				$amt = $amount;
				$min = get_module_setting("bountymin") * $row['level'];
				$max = get_module_setting("bountymax") * $row['level'];
				$fee = get_module_setting("bountyfee");
				$cost = round($amt*((100+$fee)/100), 0);
				$curbounty = 0;
				$result = db_query('SELECT SUM(amount) AS total FROM ' . db_prefix('bounty') . ' WHERE status=0 AND target=?',true,[(int)$row['acctid']]);
				if (db_num_rows($result) > 0) {
					$nrow = db_fetch_assoc($result);
					$curbounty = $nrow['total'];
				}
				if ($amt < $min) {
					output("Dag Durnick scowls, `7\"Ye think I be workin' for that pittance?  Be thinkin' again an come back when ye willing to spend some real coin.  That mark be needin' at least %s gold to be worth me time.\"", $min);
				} elseif ($session['user']['gold'] < $cost) {
					output("Dag Durnick scowls, `7\"Ye don't be havin enough gold to be settin' that contract.  Wastin' my time like this, I aught to be puttin' a contract on YE instead!");
				} elseif ($amt + $curbounty > $max) {
					if ($curbounty) {
						output("Dag looks down at the pile of coin and just leaves them there.");
						output("`7\"I'll just be passin' on that contract.  That's way more'n `^%s`7 be worth and ye know it.  I ain't no durned assassin. A bounty o' %s already be on their head, what with the bounties I ain't figgered in to th' book already.  I might be willin' t'up it to %s, after me %s%% listin' fee of course\"`n`n",$row['name'], $curbounty, $max, $fee);
					} else {
						output("Dag looks down at the pile of coin and just leaves them there.");
						output("`7\"I'll just be passin' on that contract.  That's way more'n `^%s`7 be worth and ye know it.  I ain't no durned assassin.  I might be willin' t'let y' set one of %s, after me %s%% listin' fee of course\"`n`n", $row['name'], $max, $fee);
					}
				} else {
					output("You slide the coins towards Dag Durnick, who deftly palms them from the table.");
					output("`7\"I'll just be takin' me %s%% listin' fee offa the top.  The word be put out that ye be wantin' `^%s`7 taken care of. Be patient, and keep yer eyes on the news.\"`n`n", $fee, $row['name']);
                    try { $cost = dag_place_bounty((int)$row['acctid'],$amt); }
                    catch (DomainException $error) { dag_refuse(400, 'The bounty was not placed. Nothing was changed.'); }
					debuglog("spent $cost to place a $amt bounty on {$row['name']}");
				}
			}
		}
	}elseif ($op=="owed") {
		// The bounties the player won and has not collected (issue #40), their total, and the form that collects them.
		$owed = dag_uncollected_bounties((int)$session['user']['acctid']);
		if ($owed === []) {
			output("Dag Durnick pats his cloak and shakes his head.");
			output("`7\"Nothin' be waitin' fer ye, friend.  Win th' bounties first, then come see old Dag.\"`0`n");
		} else {
			output("Dag Durnick fishes his leather bound book from under his cloak and runs a finger down the page.");
			output("`7\"Aye, here ye be.  These ones be yours, fair an' square.\"`0`n`n");
			$total = dag_bounty_owed_table($owed);
			output("`n`7\"That be `^%s gold`7 all told.  Say th' word an' it be yours.\"`0`n`n", number_format($total));
			rawoutput("<form action='runmodule.php?module=dag&op=collect' method='POST'>");
			rawoutput(resurrection_action_fields('dag-collect', (string)$session['user']['acctid']));
			$button = sprintf_translate("Collect %s gold", number_format($total));
			rawoutput("<input type='submit' class='button' value=\"" . htmlspecialchars($button, ENT_QUOTES, 'UTF-8') . "\">");
			rawoutput("</form>");
			addnav("","runmodule.php?module=dag&op=collect");
		}
	}elseif ($op=="collect") {
		try { $collected = dag_collect_bounties(); }
		catch (DomainException $error) { dag_refuse(409, 'The bounties were not collected. Nothing was changed.'); }
		if ($collected['gold'] < 1) {
			output("Dag Durnick pats his cloak and shakes his head.");
			output("`7\"Nothin' be waitin' fer ye, friend.  Ye already took what be yours.\"`0`n");
		} else {
			output("Dag Durnick counts the coins out onto the table, one stack for each name.`n`n");
			dag_bounty_owed_table($collected['bounties']);
			output("`n`7\"`^%s gold`7, an' every coin fair.  Pleasure doin' business.\"`0`n", number_format($collected['gold']));
			output("`@You put the gold in your purse.`0`n");
			if ($collected['left'] > 0) {
				output("`7\"Yer purse be full.  Th' rest be stayin' with me until ye've room.\"`0`n");
			}
		}
	}elseif ($op=="board") {
		if (!get_module_setting("boardshow")) {
			dag_refuse(404, 'Dag Durnick has taken the bounty board down. Nothing was changed.');
		}
		dag_board_page();
	}else{
		output("You stroll over to Dag Durnick, who doesn't even bother to look up at you.");
		output("He takes a long pull on his pipe.`n");
		output("`7\"Ye probably be wantin' to know if there's a price on yer head, ain't ye.\"`n`n");
		// ***ADDED***
		// By Andrew Senger
		// Adding for new Bounty Code
		$result = db_query('SELECT SUM(amount) AS total FROM ' . db_prefix('bounty') . ' WHERE status=0 AND setdate<=? AND target=?',true,[date('Y-m-d H:i:s'),(int)$session['user']['acctid']]);
		$curbounty = 0;
		if (db_num_rows($result) != 0) {
			$row = db_fetch_assoc($result);
			$curbounty = $row['total'];
		}
		if ($curbounty == 0) {
			output("\"`3Ye don't have no bounty on ya.  I suggest ye be keepin' it that way.\"");
		} else {
		 output("\"`3Well, it be lookin like ye have `^%s gold`3 on yer head currently. Ye might wanna be watchin yourself.\"", $curbounty);
		}
		// ***END ADD***
		// Bounties won and not yet collected (issue #40): Dag pays them here, not at the win.
		$owed = dag_uncollected_bounties((int)$session['user']['acctid']);
		if ($owed !== []) {
			output("`n`n\"`3An' ye have bounties waitin'.  `^%s gold`3 be sittin' in me book fer ye, whenever ye be wantin' it.\"", number_format(array_sum(array_column($owed, 'amount'))));
		}
		addnav("Bounties");
		addnav("Check the Wanted List","runmodule.php?module=dag&op=list");
		addnav("Set a Bounty","runmodule.php?module=dag&op=addbounty");
		if ($owed !== []) addnav("l?Collect your bounties","runmodule.php?module=dag&op=owed");
		if (get_module_setting("boardshow")) addnav("B?The bounty board","runmodule.php?module=dag&op=board");
	}
	modulehook('dagnav');
	if ($op == "list") {
		addnav("Sort List");
		addnav("View by Bounty",
				"runmodule.php?module=dag&op=list&sort=bounty");
		addnav("View by Level", "runmodule.php?module=dag&op=list&sort=level");
	}
	rawoutput("</span>");
	page_footer();
}

/**
 * A refused bounty in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and one way out,
 * Dag Durnick's table (runmodule.php?module=dag), whose GET only shows it; the Shades for the dead.
 */
function dag_refuse(int $status, string $message): never {
    global $session;
    resurrection_refuse_page($status, $message, "Dag Durnick's Table", $message,
        !empty($session['user']['alive']) ? ['Talk to Dag Durnick', 'runmodule.php?module=dag'] : null);
}
?>
