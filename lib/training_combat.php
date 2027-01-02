<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/forest_combat.php';
require_once __DIR__ . '/module_declarations.php';
require_once __DIR__ . '/experience.php';
require_once __DIR__ . '/increment_specialty.php';
require_once __DIR__ . '/systemmail.php';
require_once __DIR__ . '/substitute.php';
require_once __DIR__ . '/taunt.php';
require_once __DIR__ . '/villagenav.php';
require_once __DIR__ . '/extended-battle.php';
require_once __DIR__ . '/../src/Game/TrainingCombatState.php';

/**
 * The masters for a player's level (the session's player unless another account is named, as the user editor's
 * repair path does).
 * @param array<string,mixed>|null $player
 * @return list<array<string,mixed>>
 */
function resurrection_training_masters(?array $player = null): array {
    global $session;
    $player ??= $session['user'];
    $table=db_prefix('masters');
    $rows=db_query("SELECT * FROM $table WHERE creaturelevel=(SELECT MAX(creaturelevel) FROM $table WHERE creaturelevel<=?) ORDER BY creatureid",true,[(int)$player['level']]);
    $masters=[];
    // What a module that is on says to a player of a race when they fight a master (its `master_texts` declaration).
    $said=$rows===[] ? [] : resurrection_master_texts();
    foreach ($rows as $master) {
        foreach (['creaturename','creaturewin','creaturelose','creatureweapon'] as $key) $master[$key]=stripslashes((string)$master[$key]);
        foreach ($said as $words) {
            if ($master['creaturename']!==$words['master'] || $player['race']!==$words['race']) continue;
            if ($words['win']!==null) $master['creaturewin']=$words['win'];
            if ($words['lose']!==null) $master['creaturelose']=$words['lose'];
            break;
        }
        \Resurrection\Game\TrainingCombatState::master($master);
        $masters[]=$master;
    }
    return $masters;
}

/** @return array{masters:list<array<string,mixed>>,combat:array<string,mixed>} */
function resurrection_training_state(): array {
    global $session,$companions,$baseaccount;
    if (empty($session['loggedin']) || empty($baseaccount['alive']) || empty($session['user']['alive']) ||
        $session['user']['hitpoints']<=0 || $session['user']['level']<1 || $session['user']['level']>14 ||
        $session['user']['specialinc']!=='') throw new DomainException('Training unavailable.');
    // Check persisted roots before bootstrap normalization can conceal a corrupt collection.
    \Resurrection\Game\BuffState::read($baseaccount['bufflist'],$session['user']);
    \Resurrection\Game\BuffState::collection($session['bufflist'],$session['user']);
    foreach ($session['bufflist'] as $buff) {
        foreach (['regen','minioncount','lifetap','damageshield'] as $effect) {
            if (isset($buff[$effect])) foreach (['effectmsg','effectnodmgmsg'] as $key) if (!is_string($buff[$key] ?? null)) throw new DomainException('Invalid training effect message.');
        }
        if (!is_string($buff['name'] ?? null) || !is_string($buff['schema'] ?? null)) throw new DomainException('Invalid training buff presentation.');
    }
    \Resurrection\Game\CompanionState::collection($companions);
    \Resurrection\Game\TrainingCombatState::budget($session['user']);
    $masters=resurrection_training_masters();
    if ($masters===[]) throw new DomainException('No master.');
    $combat=[];
    if ($session['user']['badguy']!=='') $combat=resurrection_training_fight($session['user'],$masters);
    return ['masters'=>$masters,'combat'=>$combat];
}

/**
 * A player's stored Training fight, as the Training route accepts it: against one of the masters for the player's
 * level, after the player has challenged, with the experience to train. The user editor's repair path asks the same.
 * @param array<string,mixed> $player
 * @param list<array<string,mixed>> $masters
 * @return array<string,mixed>
 */
function resurrection_training_fight(array $player, array $masters): array {
    $combat=\Resurrection\Security\ScalarState::read($player['badguy']);
    $id=$combat['enemies'][0]['creatureid'] ?? null;
    if (!is_int($id) && !is_string($id)) throw new DomainException('Invalid master identity.');
    $selected=null;
    foreach ($masters as $master) if ((string)$master['creatureid']===(string)$id) $selected=$master;
    if ($selected===null || !$player['seenmaster'] ||
        $player['experience']<exp_for_next_level($player['level'],$player['dragonkills'])) throw new DomainException('Invalid master.');
    return \Resurrection\Game\TrainingCombatState::read($player['badguy'],$player,$selected);
}

function resurrection_training_context(): string {
    global $session,$companions;
    restore_buff_fields();
    try {
        $state=resurrection_training_state(); $player=[];
        // No authversion: it changes on every sign-in, and badnav.php replays a page kept before one after it (Phase 6 task 9).
        foreach (['acctid','level','experience','hitpoints','maxhitpoints','attack','defense','soulpoints','alive','seenmaster',
            'race','specialty','dragonkills','dragonpoints','gold','gems','turns','location','specialinc','age','sex',
            'name','referer','refererawarded','lasthit'] as $key) $player[$key]=is_array($session['user'][$key])?$session['user'][$key]:(string)$session['user'][$key];
        $buffs=[]; foreach ($session['bufflist'] as $id=>$buff) { unset($buff['fields_calculated'],$buff['tempstats_calculated']); $buffs[]=[$id,$buff]; }
        $ordered=[]; foreach ($companions as $id=>$companion) $ordered[]=[$id,$companion];
        $settings=[]; foreach (['multimaster'=>1,'automaster'=>1,'companionslevelup'=>1,'enablecompanions'=>true,
            'referminlevel'=>4,'refereraward'=>25,'displaymasternews'=>1,'autofight'=>0,'autofightfull'=>0,'maxattacks'=>4] as $key=>$default) $settings[$key]=(string)getsetting($key,$default);
        $prefs=db_query('SELECT modulename,setting,value FROM '.db_prefix('module_userprefs').' WHERE userid=? ORDER BY modulename,setting',true,[(int)$session['user']['acctid']]);
        return hash('sha256',json_encode(resurrection_forest_canonical([$state,$player,$buffs,$ordered,$settings,$prefs]),JSON_THROW_ON_ERROR));
    } finally { calculate_buff_fields(); }
}

/** A Training form; a master fight's action joins the battle screen's $group (Phase 5 task 10), the same form either way. */
function resurrection_training_form(string $op,string $label,string $context,string $rounds='',string $group='',bool $primary=false): void {
    $url='train.php?op='.$op; addnav('',$url);
    $html='<form method="POST" action="'.$url.'">'.resurrection_action_fields('training-'.$op,$context).
        ($rounds!==''?'<input type="hidden" name="rounds" value="'.$rounds.'">':'').
        '<button class="'.resurrection_button_class($primary).'">'.htmlspecialchars(translate_inline($label),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</button></form>';
    if ($group==='') rawoutput($html); else resurrection_battle_action($group,$html);
}

/** GET never heals, starts a fight, spends a daily challenge or settles advancement. */
function resurrection_training(): never {
    global $session,$companions;
    try {
        $op=\Resurrection\Http\Input::choice($_GET,'op',['','question','challenge','autochallenge','fight','run'],'');
        $get=($_SERVER['REQUEST_METHOD'] ?? '')==='GET';
        // Every page of the yard a GET shows begins a due new day first, before the training state is checked, as 1.1.2's
        // train.php called checkday() and as task 23 ordered the forest's search: nothing is spent, and the new day's
        // Continue returns here (Phase 6 task 26, R12: the yard kept as the return page showed the Challenge form on the
        // old game day, and pressing it gave a bare 409). Unfinished onboarding is not a rollover; its yard is shown as
        // before, and its Challenge is refused below.
        // The page leaves checkday()'s mark whatever it shows (a fight's round too), so that a replay after the rollover
        // (badnav.php, as a sign-in does) begins the new day first, and its Continue comes back here.
        if ($get) resurrection_checkday_on_rollover();
        else output_notl('<!--CheckNewDay()-->',true);
        // A Challenge posted after the rollover (from a page loaded before it) is refused before its action is spent,
        // with one way out: the yard, whose GET begins the new day and whose Continue comes back to it. seenmaster is
        // not set.
        if (!$get && in_array($op,['challenge','autochallenge'],true) && resurrection_day_rolled_over()) {
            resurrection_require_post();
            resurrection_training_refuse(409,'Training unavailable. Nothing was changed.');
        }
        page_header("Bluspring's Warrior Training");
        if ($get && $session['user']['level']>=15 && $session['user']['badguy']==='') {
            output('There is nothing left for you here but memories.'); villagenav(); page_footer(); exit;
        }
        $context=resurrection_training_context();
        restore_buff_fields(); $state=resurrection_training_state(); calculate_buff_fields();
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='GET') {
            if (!in_array($op,['challenge','autochallenge','fight','run'],true)) throw new InvalidArgumentException();
            resurrection_consume_action('training-'.$op,$context);
            $rounds=\Resurrection\Http\Input::choice($_POST,'rounds',['','five','ten','full'],'');
            if ($rounds!=='' && (!in_array($op,['fight','run'],true) || !getsetting('autofight',0) ||
                ($rounds==='full' && !getsetting('autofightfull',0)))) throw new InvalidArgumentException();
            $GLOBALS['mail_notifications']=[];
            try {
                resurrection_player_mutation(function () use ($op,$context,$rounds) {
                    global $session,$companions,$badguy;
                    if (resurrection_training_context()!==$context) throw new DomainException('Stale training.');
                    restore_buff_fields(); $state=resurrection_training_state(); calculate_buff_fields();
                    try {
                        if (in_array($op,['challenge','autochallenge'],true)) {
                            if ($state['combat']!==[] || $session['user']['seenmaster'] || is_new_day()) throw new DomainException('Challenge unavailable.');
                            $truant=getsetting('automaster',1) && $session['user']['experience']>exp_for_next_level($session['user']['level']+1,$session['user']['dragonkills']);
                            if ($op==='autochallenge' && !$truant) throw new DomainException('Not truant.');
                            $master=$state['masters'][e_rand(0,count($state['masters'])-1)];
                            if ($op==='autochallenge') {
                                if ($session['user']['hitpoints']<$session['user']['maxhitpoints']) $session['user']['hitpoints']=$session['user']['maxhitpoints'];
                                modulehook('master-autochallenge');
                                if (getsetting('displaymasternews',1)) addnews('`3%s`3 was hunted down by their master, `^%s`3, for being truant.',$session['user']['name'],$master['creaturename']);
                            }
                            $session['user']['seenmaster']=1;
                            debuglog('Challenged master, setting seenmaster to 1');
                            if ($session['user']['experience']<exp_for_next_level($session['user']['level'],$session['user']['dragonkills'])) {
				output("You ready your %s and %s and approach `^%s`0.`n`n",$session['user']['weapon'],$session['user']['armor'],$master['creaturename']);
				output("A small crowd of onlookers has gathered, and you briefly notice the smiles on their faces, but you feel confident. ");
				output("You bow before `^%s`0, and execute a perfect spin-attack, only to realize that you are holding NOTHING!", $master['creaturename']);
				output("`^%s`0 stands before you holding your weapon.",$master['creaturename']);
				output("Meekly you retrieve your %s, and slink out of the training grounds to the sound of boisterous guffaws.",$session['user']['weapon']);
                                return;
                            }
                            restore_buff_fields(); $budget=\Resurrection\Game\TrainingCombatState::budget($session['user']); calculate_buff_fields();
                            $attack=min(e_rand(0,$budget),round($budget*.25));
                            $defense=min(e_rand(0,$budget-$attack),round($budget*.25));
                            $master['creatureattack']+=$attack; $master['creaturedefense']+=$defense;
                            $master['creaturehealth']+=($budget-$attack-$defense)*5;
                            $master['trainingmaxhp']=$master['creaturehealth']; $master['playerstarthp']=$session['user']['hitpoints'];
                            $master['dead']=false; $master['istarget']=true; $master['diddamage']=0;
                            $session['user']['badguy']=serialize(['enemies'=>[$master],'options'=>['type'=>'train',
                                'traininglevel'=>(int)$session['user']['level'],'encounter'=>bin2hex(random_bytes(16))]]);
                        } elseif ($state['combat']===[]) throw new DomainException('No master combat.');
                        // The round continues the fight as read: a 1.1.2 fight is upgraded once here (the same bytes otherwise).
                        else $session['user']['badguy']=serialize($state['combat']);
                        $_GET=['op'=>in_array($op,['challenge','autochallenge'],true)?'challenge':'fight','auto'=>$rounds];
                        if ($op==='run') output('Your pride prevents you from running from this conflict!');
                        suspend_buffs('allowintrain'); suspend_companions('allowintrain');
                        $victory=false; $defeat=false;
                        require __DIR__ . '/battle.php';
                        /** @var bool $victory */
                        /** @var bool $defeat */
                        require __DIR__ . '/training_outcomes.php';
                        if ($victory || $defeat) {
                            unsuspend_buffs('allowintrain'); unsuspend_companions('allowintrain');
                            $session['user']['badguy']='';
                        } else {
                            restore_buff_fields(); resurrection_training_state(); calculate_buff_fields();
                        }
                    } finally { restore_buff_fields(); }
                });
                $notifications=$GLOBALS['mail_notifications'];
            } finally { unset($GLOBALS['mail_notifications']); }
            foreach ($notifications as $notification) {
                try { resurrection_systemmail_notification(...$notification); } catch (Throwable) { /* Committed game state is authoritative. */ }
            }
            if ($session['user']['badguy']==='') {
                // A victory or defeat already added these (lib/training_outcomes.php); only a challenge refused for want
                // of experience ends with none. Adding them again doubled the menu (issue #15).
                if (!resurrection_training_has_nav('train.php?op=question')) {
                    addnav('Question Master','train.php?op=question'); addnav('Challenge Master','train.php?op=challenge'); villagenav();
                }
                page_footer(); exit;
            }
            $context=resurrection_training_context();
            restore_buff_fields(); $state=resurrection_training_state(); calculate_buff_fields();
        }
        if ($state['combat']!==[]) {
            $GLOBALS['enemycounter']=1; show_enemies($state['combat']['enemies']);
            resurrection_training_form('fight','Fight',$context,'','main',true);
            if (getsetting('autofight',0)) {
                foreach (['five'=>'For 5 Rounds','ten'=>'For 10 Rounds'] as $rounds=>$label) resurrection_training_form('fight',$label,$context,$rounds,'auto');
                if (getsetting('autofightfull',0)) resurrection_training_form('fight','Until End',$context,'full','auto');
            }
        } else {
            $required=exp_for_next_level($session['user']['level'],$session['user']['dragonkills']);
            $master=$state['masters'][0];
            if ($op==='question') {
                output("You approach `^%s`0 timidly and inquire as to your standing in the class.",$master['creaturename']);
                if ($session['user']['experience']>=$required) output("`n`n`^%s`0 says, \"Gee, your muscles are getting bigger than mine...\"",$master['creaturename']);
                else output("`n`n`^%s`0 states that you will need `%%s`0 more experience before you are ready to challenge him in battle.",$master['creaturename'],$required-$session['user']['experience']);
            } else {
                output("The sound of conflict surrounds you. The clang of weapons in grisly battle inspires your warrior heart. ");
                output("`n`n`^%s stands ready to evaluate you.`0",$master['creaturename']);
            }
            addnav('Question Master','train.php?op=question');
            if (!$session['user']['seenmaster']) resurrection_training_form($op==='autochallenge'?'autochallenge':'challenge','Challenge Master',$context);
            else output('You have seen enough of your master for today.');
            villagenav();
        }
        page_footer(); exit;
    } catch (InvalidArgumentException) { resurrection_training_refuse(400,'Invalid training action.'); }
    catch (DomainException) { resurrection_training_refuse(409,'Training unavailable. Nothing was changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_training_refuse(500,'Training action was not completed. Nothing was changed.'); }
}

/** Whether the page's menu already has a link to $link (issue #15: the training's way out was added twice). */
function resurrection_training_has_nav(string $link): bool {
    global $navbysection;
    foreach (is_array($navbysection) ? $navbysection : [] as $navs) {
        foreach (is_array($navs) ? $navs : [] as $nav) if (is_array($nav) && ($nav[1] ?? null)===$link) return true;
    }
    return false;
}

/**
 * The way out of a refused training page (Phase 6 task 26, R12): the yard while the game day has rolled over (its GET
 * begins the new day, whose Continue comes back to it); else back to the master fight while one is stored and valid;
 * else the yard while training works for the player; else null, the village (the Shades for the dead) of
 * resurrection_refuse_page().
 *
 * @return array{0: string, 1: string}|null
 */
function resurrection_training_way(): ?array {
    global $session;
    if (empty($session['loggedin'])) return null;
    if (resurrection_day_rolled_over()) return ['Begin the new day','train.php'];
    try {
        restore_buff_fields();
        try { $state=resurrection_training_state(); }
        finally { calculate_buff_fields(); }
    } catch (Throwable) { return null; }
    return $state['combat']!==[] ? ['Return to the fight','train.php?op=fight'] : ['Return to the training yard','train.php'];
}

/** A training refusal in the game's frame (Phase 6 task 26, R12): the same status and message, with the way out. */
function resurrection_training_refuse(int $status, string $plain): never {
    resurrection_refuse_page($status,$plain,"Bluspring's Warrior Training",$plain,resurrection_training_way());
}
