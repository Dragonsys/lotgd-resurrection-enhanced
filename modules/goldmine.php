<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
//addnews ready
// mail ready
function goldmine_getmoduleinfo(){
	$info = array(
		"name"=>"Gold Mine",
		"version"=>"1.1",
		"author"=>"Ville Valtokari",
		"category"=>"Forest Specials",
		"download"=>"core_module",
		"secured_event"=>array("ops"=>array("mine","no"), "state"=>true),
		"settings"=>array(
			"Goldmine Event Settings,title",
			"alwaystether"=>"Chance the player will tether their mount automatically,range,0,100,1|10",
			"percentgemloss"=>"Percentage of gems lost on death in mine,range,0,100,1|0",
			"percentgoldloss"=>"Percentage of gold lost on death in mine,range,0,100,1|0",
		),
		"prefs-mounts"=>array(
			"Goldmine Mount Preferences,title",
			"entermine"=>"Chance of entering mine,range,0,100,1|0",
			"dieinmine"=>"Chance of dying in the mine,range,0,100,1|0",
			"saveplayer"=>"Chance of saving player in mine,range,0,100,1|0",
			"tethermsg"=>"Message when mount is tethered|",
			"deathmsg"=>"Message when mount dies|",
			"savemsg"=>"Message when mount saves player|",
		),
	);
	return $info;
}

function goldmine_install(){
	module_addeventhook("forest", "return 100;");
	$sql = "DESCRIBE " . db_prefix("mounts");
	$result = db_query($sql);
	while($row = db_fetch_assoc($result)) {
		if ($row['Field'] == "mine_canenter") {
			debug("Migrating mine_canenter for all mounts");
			$sql = "INSERT INTO " . db_prefix("module_objprefs") . " (modulename,objtype,setting,objid,value) SELECT 'goldmine','mounts','entermine',mountid,mine_canenter FROM " . db_prefix("mounts") . " WHERE mine_canenter>0";
			db_query($sql);
			debug("Dropping mine_canenter field from mounts table");
			$sql = "ALTER TABLE " . db_prefix("mounts") . " DROP mine_canenter";
			db_query($sql);
		}
		if ($row['Field'] == "mine_candie") {
			debug("Migrating mine_candie for all mounts");
			$sql = "INSERT INTO " . db_prefix("module_objprefs") . " (modulename,objtype,setting,objid,value) SELECT 'goldmine','mounts','dieinmine',mountid,mine_candie FROM " . db_prefix("mounts") . " WHERE mine_candie>0";
			db_query($sql);
			debug("Dropping mine_candie field from mounts table");
			$sql = "ALTER TABLE " . db_prefix("mounts") . " DROP mine_candie";
			db_query($sql);
		}
		if ($row['Field'] == "mine_cansave") {
			debug("Migrating mine_cansave for all mounts");
			$sql = "INSERT INTO " . db_prefix("module_objprefs") . " (modulename,objtype,setting,objid,value) SELECT 'goldmine','mounts','saveplayer',mountid,mine_cansave FROM " . db_prefix("mounts") . " WHERE mine_cansave>0";
			db_query($sql);
			debug("Dropping mine_cansave field from mounts table");
			$sql = "ALTER TABLE " . db_prefix("mounts") . " DROP mine_cansave";
			db_query($sql);
		}
		if ($row['Field'] == "mine_tethermsg") {
			debug("Migrating mine_tethermsg for all mounts");
			$sql = "INSERT INTO " . db_prefix("module_objprefs") . " (modulename,objtype,setting,objid,value) SELECT 'goldmine','mounts','tethermsg',mountid,mine_tethermsg FROM " . db_prefix("mounts") . " WHERE mine_tethermsg!=''";
			db_query($sql);
			debug("Dropping mine_tethermsg field from mounts table");
			$sql = "ALTER TABLE " . db_prefix("mounts") . " DROP mine_tethermsg";
			db_query($sql);
		}
		if ($row['Field'] == "mine_deathmsg") {
			debug("Migrating mine_deathmsg for all mounts");
			$sql = "INSERT INTO " . db_prefix("module_objprefs") . " (modulename,objtype,setting,objid,value) SELECT 'goldmine','mounts','deathmsg',mountid,mine_deathmsg FROM " . db_prefix("mounts") . " WHERE mine_deathmsg!=''";
			db_query($sql);
			debug("Dropping mine_deathmsg field from mounts table");
			$sql = "ALTER TABLE " . db_prefix("mounts") . " DROP mine_deathmsg";
			db_query($sql);
		}
		if ($row['Field'] == "mine_savemsg") {
			debug("Migrating mine_savemsg for all mounts");
			$sql = "INSERT INTO " . db_prefix("module_objprefs") . " (modulename,objtype,setting,objid,value) SELECT 'goldmine','mounts','savemsg',mountid,mine_savemsg FROM " . db_prefix("mounts") . " WHERE mine_savemsg!=''";
			db_query($sql);
			debug("Dropping mine_savemsg field from mounts table");
			$sql = "ALTER TABLE " . db_prefix("mounts") . " DROP mine_savemsg";
			db_query($sql);
		}
	}
	return true;
}

function goldmine_uninstall(){
	return true;
}

function goldmine_dohook($hookname,$args){
	return $args;
}

function goldmine_runevent($type)
{
	global $session;
	$authority = goldmine_authority();
	$settings = $authority['settings'];
	$prefs = $authority['prefs'];
	// The only type of event we care about are the forest.
	$from = "forest.php?";

	$hashorse = $session['user']['hashorse'];
	$horsecanenter = 0;
	$horsedead = 0;
	$horsecandie = 0;
	$horsecansave = 0;
	if ($hashorse) {
		$horsecanenter = $prefs['entermine'];
		// See if we automatically tether;
		if (e_rand(1, 100) <= $settings['alwaystether'])
			$horsecanenter = 0;
		if ($horsecanenter) {
			// The mount cannot die or save you if it cannot enter
			$horsecandie = $prefs['dieinmine'];
			$horsecansave = $prefs['saveplayer'];
		}
		require_once("lib/mountname.php");
		list($mountname, $lcmountname) = getmountname();
	}
	$session['user']['specialinc']="module:goldmine";
	$op = httpget('op');
	if ($op == "" || $op == "search") {
		output("`2You found an old abandoned mine in the depths of the forest.");
		output("There is some old mining equipment nearby.`n`n");
		output("`^As you look around you realize that this is going to be a lot of work.");
		output("So much so in fact that you will lose a forest fight for the day if you attempt it.`n`n");
		output("`^Looking around a bit more, you do notice what looks like evidence of occasional cave-ins in the mine.`n`n");
		addnav("Mine for gold and gems", $from . "op=mine");
		addnav("Return to the forest", $from . "op=no");
	} elseif ($op == "no") {
		output("`2You decide you don't have time for this slow way to gain gold and gems, and so leave the old mine behind and go on your way...`n");
		$session['user']['specialinc']="";
	} elseif ($op=="mine") {
		if ($session['user']['turns']<=0) {
			output("`2You are too tired to mine anymore..`n");
			$session['user']['specialinc']="";
	 	} else {
			// Horsecanenter is a percent, so, if rand(1-100) > enterpercent,
			// tether it.  Set enter percent to 0 (the default), to always
			// tether.
			if (e_rand(1, 100) > $horsecanenter && $hashorse) {
				$msg = $prefs['tethermsg'];
				if ($msg) output ($msg);
				else {
					output("`&Seeing that the mine entrance is too small for %s`&, you tether it off to the side of the entrance.`n", $lcmountname);
				}
				// The mount it tethered, so it cannot die nor save the player
				$horsecanenter = 0;
				$horsecandie = 0;
				$horsecansave = 0;
			}
			output("`2You pick up the mining equipment and start mining for gold and gems...`n`n");
			$rand = e_rand(1,20);
			switch ($rand){
			case 1:case 2:case 3:case 4: case 5:
				output("`2After a few hours of hard work you have only found worthless stones and one skull...`n`n");
				output("`^You lose one forest fight while digging.`n`n");
				if ($session['user']['turns']>0) $session['user']['turns']--;
				$session['user']['specialinc']="";
				break;
			case 6: case 7: case 8:case 9: case 10:
				$gold = e_rand($session['user']['level']*5, $session['user']['level']*20);
				output("`^After a few hours of hard work, you find %s gold!`n`n", $gold);
				$session['user']['gold'] += $gold;
				debuglog("found $gold gold in the goldmine");
				output("`^You lose one forest fight while digging.`n`n");
				if ($session['user']['turns']>0) $session['user']['turns']--;
				$session['user']['specialinc']="";
				break;
			case 11: case 12: case 13: case 14: case 15:
				$gems = e_rand(1, round($session['user']['level']/7)+1);
				output("`^After a few hours of hard work, you find `%%s %s`^!`n`n", $gems, translate_inline($gems == 1 ? "gem" : "gems"));
				$session['user']['gems'] += $gems;
				debuglog("found $gems gems in the goldmine");
				output("`^You lose one forest fight while digging.`n`n");
				if ($session['user']['turns']>0) $session['user']['turns']--;
				$session['user']['specialinc']="";
				break;
			case 16: case 17: case 18:
				$gold = e_rand($session['user']['level']*10, $session['user']['level']*40);
				$gems = e_rand(1, round($session['user']['level']/3)+1);
				output("`^You have found the mother lode!`n`n");
				output("`^After a few hours of hard work, you find `%%s %s`^ and %s gold!`n`n", $gems, translate_inline($gems==1?"gem":"gems"), $gold);
				$session['user']['gems'] += $gems;
				$session['user']['gold'] += $gold;
				debuglog("found $gold gold and $gems gems in the goldmine");
				output("`^You lose one forest fight while digging.`n`n");
				if ($session['user']['turns']>0) $session['user']['turns']--;
				$session['user']['specialinc']="";
				break;
			case 19: case 20:
				output("`2After a lot of hard work you believe you have spotted a `&huge`2 `%gem`2 and some `6gold`2.`n");
				output("`2Anxious to be rich, you rear back and slam the pick home, knowing that the harder you hit, the quicker you will be done....`n");
				output("`7Unfortunately, you are quickly done in.`n");
				output("Your over-exuberant hit caused a massive cave in.`n");
				// Find the chance of dying based on race
				$vals = modulehook("raceminedeath");
				$dead = 0;
				$racesave = 1;
				if (isset($vals['racesave']) && $vals['racesave']) {
					if ($vals['schema']) tlschema($vals['schema']);
					$racemsg = translate_inline($vals['racesave']);
					if ($vals['schema']) tlschema();
				}

				if (isset($vals['chance']) && (e_rand(1, 100) < $vals['chance'])) {
					$dead = 1;
					$racesave = 0;
					$racemsg = "";
				}
				if ($dead) {
					// The player has died, see if their horse saves them
					if (isset($horsecansave) && (e_rand(1,100) <= $horsecansave)) {
						$dead = 0;
						$horsesave = 1;
					}
				}
				// If we are still dead, see if the horse dies too.
				$session['user']['specialinc']="";
				if ($dead) {
					if (e_rand(1,100) <= $horsecandie) $horsedead = 1;
					output("You have been crushed under a ton of rock.`n`nPerhaps the next adventurer will recover your body and bury it properly.`n");
					if ($horsedead) {
						$msg = $prefs['deathmsg'];
						if ($msg) output ($msg);
						else {
							output("%s`7's bones were buried right alongside yours.", $mountname);
						}
						global $playermount;
						$debugmount = $playermount['mountname'];
						debuglog("lost their mount, a $debugmount, in a mine collapse.");
						$session['user']['hashorse'] = 0;
						if(isset($session['bufflist']['mount']))
							strip_buff("mount");
					} elseif ($hashorse) {
						if ($horsecanenter) {
							output("%s`7 managed to escape being crushed.", $mountname);
							output("You know that it is trained to return to the village.`n");
						} else {
							output("Fortunately you left %s`7 tethered outside.", $lcmountname);
							output("You know that it is trained to return to the village.`n");
						}
					}
					$exp=round($session['user']['experience']*0.1, 0);
					output("At least you learned something about mining from this experience and have gained %s experience.`n`n", $exp);
					output("`3You may continue to play tomorrow`n");
					$session['user']['experience']+=$exp;
					$session['user']['alive']=false;
					$session['user']['hitpoints']=0;
					$gemlost = round($settings['percentgemloss']/100 * $session['user']['gems'], 0);
					$goldlost = round($settings['percentgoldloss']/100 * $session['user']['gold'], 0);
					debuglog("lost $goldlost gold and $gemlost gems by dying in the goldmine");
					output("`^%s gold `&and `%%s %s`& were lost when you were buried!", $goldlost, $gemlost, translate_inline($gemlost == 1?"gem":"gems"));
					$session['user']['gold'] -= $goldlost;
					$session['user']['gems'] -= $gemlost;
					addnav("Daily News","news.php");
					addnews("%s was completely buried after becoming greedy digging in the mines.",$session['user']['name']);
					// Maintenance task 94 (issue #29): the one summary of a death.
					require_once __DIR__ . '/../lib/death_summary.php';
					rawoutput(resurrection_death_note('event', '', 'A cave-in', 'in the gold mine', '', (int)$goldlost, 0, (int)$gemlost));
				} else {
					if (isset($horsesave) && $horsesave) {
						$msg = $prefs['savemsg'];
						if ($msg) output ($msg);
						else {
							output("%s`7 managed to drag you to safety in the nick of time!`n", $mountname);
						}
					} elseif ($racesave) {
						if (isset($racemsg) && $racemsg) output_notl($racemsg);
						else {
							output("Through sheer luck, you manage to escape the cave-in intact!`n");
						}
					}
					output("`n`&Your close call scared you so badly that you cannot face any more opponents today.`n");
					debuglog("`&has lost all turns for the day due to a close call in the mine.");
					$session['user']['turns']=0;
				}
				break;
			}
		}
	}
}

/**
 * The state the mine's event binds each of its actions to (its `secured_event` declaration's `state`, lib/event_security.php):
 * the mine's settings, the player's mount and its preferences, and the race's mine death chance.
 */
function goldmine_eventstate(bool $lock=false): array {
    return goldmine_authority($lock);
}

/** Read the same declared preference contract used by the shared mount editor.
 * The event transaction locks these rows; no client values select an outcome.
 */
function goldmine_authority(bool $lock=false): array {
    global $session;
    require_once 'lib/typed_editor.php';
    $suffix=$lock?' FOR UPDATE':'';
    $active=db_query('SELECT active FROM '.db_prefix('modules').' WHERE modulename=?'.$suffix,true,['goldmine']);
    if (count($active)!==1 || (int)$active[0]['active']!==1) throw new DomainException('Mine inactive.');
    $info=goldmine_getmoduleinfo();
    $read=static function (array $layout,array $values): array {
        $result=[];
        foreach (\Resurrection\Http\SettingDescriptor::declare($layout) as $key=>$descriptor) {
            try { $result[$key]=\Resurrection\Http\SettingDescriptor::value($descriptor,$values[$key] ?? $descriptor['default']); }
            catch (InvalidArgumentException $error) { throw new DomainException('Invalid mine configuration.'); }
        }
        return $result;
    };
    $settings=$read($info['settings'],resurrection_settings_values('goldmine',$lock));
    $id=filter_var($session['user']['hashorse'],FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]]);
    if ($id===false) throw new DomainException('Invalid mount identity.');
    $mount=[]; $prefs=[];
    if ($id) {
        $rows=db_query('SELECT * FROM '.db_prefix('mounts').' WHERE mountid=?'.$suffix,true,[$id]);
        if (count($rows)!==1) throw new DomainException('Mount no longer exists.');
        $mount=$rows[0];
        foreach (db_query('SELECT setting,value FROM '.db_prefix('module_objprefs').' WHERE modulename=? AND objtype=? AND objid=? ORDER BY setting'.$suffix,true,['goldmine','mounts',$id]) as $row) $prefs[$row['setting']]=$row['value'];
        $prefs=$read($info['prefs-mounts'],$prefs);
    }
    $race=$session['user']['race'];
    $raceModule=['Elf'=>'raceelf','Dwarf'=>'racedwarf','Troll'=>'racetroll'][$race] ?? null;
    $raceState=[];
    if ($race===RESURRECTION_RACE_FALLBACK) {
        // Human is the game's own race (maintenance task 174, issue #281): its chance of dying in the mine is a game setting.
        $raceState['settings']=['minedeathchance'=>resurrection_human_minedeath_checked($lock)];
        // The hook reads the validated, current database value, as the race modules' settings are read above.
        $GLOBALS['settings']['humanminedeathchance']=(string)$raceState['settings']['minedeathchance'];
    } elseif ($raceModule!==null) {
        $raceState['active']=db_query('SELECT active FROM '.db_prefix('modules').' WHERE modulename=?'.$suffix,true,[$raceModule]);
        if (isset($raceState['active'][0]) && (int)$raceState['active'][0]['active']===1) {
            $layout=get_module_info($raceModule)['settings'];
            $values=resurrection_settings_values($raceModule,$lock);
            $raceState['settings']=$read(['minedeathchance'=>$layout['minedeathchance']],$values);
            // The historical hook must read the validated, current database value.
            $GLOBALS['module_settings'][$raceModule]=array_replace($GLOBALS['module_settings'][$raceModule] ?? [],$values);
        }
    }
    return ['settings'=>$settings,'mount'=>$mount,'prefs'=>$prefs,'race'=>$race,'raceState'=>$raceState];
}

function goldmine_run(){
}
?>
