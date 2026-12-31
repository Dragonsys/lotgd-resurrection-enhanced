<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Normal-day historical effects. Included only inside the locked daily mutation.
	$resurrection = '';

	// Ironman mode (Maintenance task 151, issue #41): 1.1.2 brought every dead character back at the new day. A dead Ironman
	// whose death is holding it stays dead until the realm's number of new days have been spent: the day is counted, the
	// player is told how long is left, and the rest of the day's work (the graveyard fights, the interest) is done as for
	// anyone. When the days are done the hold ends here and the character is resurrected as before.
	require_once __DIR__ . '/ironman.php';
	$ironmanStays = resurrection_ironman_new_day();

	if ($session['user']['alive']!=true && !$ironmanStays){
		$session['user']['resurrections']++;
		output("`@You are resurrected!  This is resurrection number %s.`0`n",$session['user']['resurrections']);
		$session['user']['alive']=true;
		invalidatedatacache("list.php-warsonline");
	}
	// The days an Ironman spends dead are not days it lived: its age, which the Hall of Fame records, stays.
	if (!$ironmanStays) $session['user']['age']++;
	// A master fight kept across the rollover is this day's challenge (Phase 6 task 26, R12): seenmaster stays set while
	// it is stored, so the fight shows and plays to its end, and no second challenge follows it today.
	if (!resurrection_newday_master_fight_kept()) $session['user']['seenmaster']=0;
	if (!$ironmanStays) {
		output("You open your eyes to discover that a new day has been bestowed upon you. It is day number `^%s.`0",$session['user']['age']);
		output("You feel refreshed enough to take on the world!`n");
		output("`2Turns for today set to `^%s`2.`n",$turnsperday);
	}

	$turnstoday = "Base: $turnsperday";
	$args = modulehook("pre-newday",
			array("resurrection"=>$resurrection, "turnstoday"=>$turnstoday));
	$turnstoday = $args['turnstoday'];

	$interestrate = e_rand($mininterest*100,$maxinterest*100)/(float)100;
	if (resurrection_no_interest()) {
		$interestrate=1;
		output("`2The bank pays no interest in this realm, and charges none on debt.`n");
	} elseif ($session['user']['turns']>getsetting("fightsforinterest",4) && $session['user']['goldinbank']>=0) {
		$interestrate=1;
		output("`2Today's interest rate: `^0% (Bankers in this village only give interest to those who work for it)`2.`n");
	} elseif (getsetting("maxgoldforinterest", 100000) && $session['user']['goldinbank']>=getsetting("maxgoldforinterest", 100000)) {
		$interestrate=1;
		output("`2Today's interest rate: `^0%% (The bank will not pay interest on accounts equal or greater than %s to retain solvency)`2.`n", getsetting("maxgoldforinterest", 100000));
	}else{
		output("`2Today's interest rate: `^%s%% `n",($interestrate-1)*100);
		if ($session['user']['goldinbank']>=0){
			output("`2Gold earned from interest: `^%s`2.`n",(int)($session['user']['goldinbank']*($interestrate-1)));
		}else{
			output("`2Interest Accrued on Debt: `^%s`2 gold.`n",-(int)($session['user']['goldinbank']*($interestrate-1)));
		}
	}

	//clear all standard buffs
    restore_buff_fields(); // Carry raw effects, not already-applied temporary stat flags.
	$tempbuf = $session['bufflist']; // Already hydrated and business-validated in lib/common.php.
    reset($tempbuf); // Buff calculation may have exhausted the hydrated array cursor.
	$session['user']['bufflist']="";
	strip_all_buffs();
	tlschema("buffs");
	while(list($key,$val)=resurrection_array_next($tempbuf)){
		if (array_key_exists('survivenewday', $val) &&
				$val['survivenewday']==1){
			//$session['bufflist'][$key]=$val;
			if (array_key_exists('schema', $val) && $val['schema'])
				tlschema($val['schema']);
			apply_buff($key,$val);
			if (array_key_exists('newdaymessage', $val) &&
					$val['newdaymessage']) {
				output($val['newdaymessage']);
				output_notl("`n");
			}
			if (array_key_exists('schema', $val) && $val['schema'])
				tlschema();
		}
	}
	tlschema();

	if (!$ironmanStays) output("`2Hitpoints have been restored to `^%s`2.`n",$session['user']['maxhitpoints']);

	reset($session['user']['dragonpoints']);
	$dkff=0;
	while(list($key,$val)=resurrection_array_next($session['user']['dragonpoints'])){
		if ($val=="ff"){
			$dkff++;
		}
	}
	if ($session['user']['hashorse']){
		$buff = \Resurrection\Security\ScalarState::read($playermount['mountbuff']);
		if (!isset($buff['schema']) || $buff['schema'] == "")
			$buff['schema']="mounts";
		apply_buff('mount',$buff);
	}
	if ($dkff>0) {
		output("`n`2You gain `^%s`2 forest %s from spent dragon points!",
				$dkff, translate_inline($dkff == 1?"fight":"fights"));
	}
	$r1 = e_rand(-1,1);
	$r2 = e_rand(-1,1);
	$spirits = $r1+$r2;
	$resurrectionturns=$spirits;

	if (!$ironmanStays) {
		$sp = array((-6)=>"Resurrected", (-2)=>"Very Low", (-1)=>"Low",
				(0)=>"Normal", 1=>"High", 2=>"Very High");
		$sp = translate_inline($sp);
		output("`n`2You are in `^%s`2 spirits today!`n",$sp[$spirits]);
		if (abs($spirits)>0){
			if($resurrectionturns>0){
				$gain=translate_inline("gain");
			}else{
				$gain=translate_inline("lose");
			}
			$sff = abs($resurrectionturns);
			output("`2As a result, you `^%s %s forest %s`2 for today!`n",
					$gain, $sff, translate_inline($sff==1?"fight":"fights"));
		}
	}

	$session['user']['laston'] = date("Y-m-d H:i:s");
	$bgold = $session['user']['goldinbank'];
	$session['user']['goldinbank'] = \Resurrection\Game\NewDayState::interest($bgold, $interestrate);
	$nbgold = $session['user']['goldinbank'] - $bgold;

	if ($nbgold != 0) {
		debuglog(($nbgold >= 0 ? "earned " : "paid ") . abs($nbgold) . " gold in interest");
	}
	$turnstoday .= ", Spirits: $resurrectionturns, DK: $dkff";
	$session['user']['turns']=$turnsperday+$resurrectionturns+$dkff;
	if (!$ironmanStays) $session['user']['hitpoints'] = $session['user']['maxhitpoints'];
	$session['user']['spirits'] = $spirits;
	if ($resurrection != "true")
		$session['user']['playerfights'] = $dailypvpfights;
	$session['user']['transferredtoday'] = 0;
	$session['user']['amountouttoday'] = 0;
	$session['user']['seendragon'] = 0;
	if (!resurrection_newday_master_fight_kept()) $session['user']['seenmaster'] = 0;
	$session['user']['fedmount'] = 0;
	if ($resurrection!="true"){
		$session['user']['soulpoints']=50 + 5 * $session['user']['level'];
		$session['user']['gravefights']=getsetting("gravefightsperday",10);
	}
	$session['user']['boughtroomtoday'] = 0;
	$session['user']['recentcomments']=$session['user']['lasthit'];
	$session['user']['lasthit'] = gmdate("Y-m-d H:i:s");
	if ($session['user']['hashorse']){
		$msg = $playermount['newday'];
		require_once("lib/substitute.php");
		// New Day has no combat target, but the legacy substitution helper reads it.
        $priorTarget = $GLOBALS['badguy'] ?? null;
        $GLOBALS['badguy'] = (is_array($priorTarget) ? $priorTarget : []) + ['creatureweapon'=>'','creaturename'=>''];
        try { $msg = substitute_array("`n`&".$msg."`0`n"); }
        finally { $GLOBALS['badguy'] = $priorTarget; }
		output($msg);
		require_once("lib/mountname.php");
		list($name, $lcname) = getmountname();

		$mff = (int)$playermount['mountforestfights'];
		$session['user']['turns'] += $mff;
		$turnstoday.=", Mount: $mff";
		if ($mff > 0) {
			$state = translate_inline("gain");
			$color = "`^";
		} elseif ($mff < 0) {
			$state = translate_inline("lose");
			$color = "`$";
		}
		$mff = abs($mff);
		if ($mff != 0) {
			output("`n`&Because of %s`&, you %s%s %s`& forest %s for today!`n`0", $lcname, $color, $state, $mff, translate_inline($mff==1?'fight':'fights'));
		}
	}elseif (!$ironmanStays){
		output("`n`&You strap your `%%s`& to your back and head out for some adventure.`0",$session['user']['weapon']);
	}
	if ($session['user']['hauntedby']>""){
		output("`n`n`)You have been haunted by %s`); as a result, you lose a forest fight!",$session['user']['hauntedby']);
		$session['user']['turns']--;
		$session['user']['hauntedby']="";
		$turnstoday.=", Haunted: -1";
	}

	require_once("lib/extended-battle.php");
	unsuspend_companions("allowinshades");

    // Global maintenance is exclusively owned by cron.php and its advisory lock.
    // A legacy setting must never reopen maintenance from a player HTTP request.

	// The inn's part of the day: Seth's songs, a lover's visit and marriage (maintenance task 168, issue #281).
	require_once __DIR__ . '/inn_lovers.php';
	resurrection_inn_new_day();

	$args = modulehook("newday",
			array("resurrection"=>$resurrection, "turnstoday"=>$turnstoday));
	$turnstoday = $args['turnstoday'];
	// What a module's new day hook did to the hitpoints does not bring a held Ironman back.
	if ($ironmanStays) $session['user']['hitpoints'] = 0;
	debuglog("New Day Turns: $turnstoday");
