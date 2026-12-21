<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/specialty_combat.php';
require_once __DIR__ . '/forest_encounter.php';
require_once __DIR__ . '/events.php';
require_once __DIR__ . '/event_security.php';
require_once __DIR__ . '/inn_economy.php';
require_once __DIR__ . '/battle-skills.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';
require_once __DIR__ . '/../src/Game/ForestCombatState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';

/** @return array<string,mixed> */
function resurrection_forest_state(bool $entry = false): array {
    global $session, $companions;
    if (empty($session['loggedin']) || empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0 ||
        $session['user']['specialinc'] !== '') throw new DomainException('Forest unavailable.');
    \Resurrection\Game\BuffState::collection($session['bufflist'],$session['user']);
    \Resurrection\Game\CompanionState::collection($companions);
    if ($entry) {
        if ($session['user']['badguy'] !== '') throw new DomainException('Encounter already active.');
        return [];
    }
    return \Resurrection\Game\ForestCombatState::read($session['user']['badguy']);
}

/** Sort maps recursively, preserving enemy indices. Serialization insertion order is not authority. */
function resurrection_forest_canonical(mixed $value): mixed {
    if (!is_array($value)) return $value;
    ksort($value);
    foreach ($value as $key=>$item) $value[$key]=resurrection_forest_canonical($item);
    return $value;
}

function resurrection_forest_context(bool $entry = false): string {
    global $session, $companions;
    $combat=resurrection_forest_state($entry);
    restore_buff_fields();
    $buffs=$session['bufflist'];
    foreach ($buffs as &$buff) unset($buff['fields_calculated'],$buff['tempstats_calculated']);
    unset($buff);
    $player=[];
    foreach (['acctid','hitpoints','maxhitpoints','attack','defense','level','alive','specialinc','location',
        'gold','gems','experience','turns','dragonkills','dragonpoints','seendragon','specialty','lasthit'] as $key) $player[$key]=is_array($session['user'][$key]) ? $session['user'][$key] : (string)$session['user'][$key];
    $settings=[];
    foreach (['enablecompanions'=>true,'instantexp'=>false,'dropmingold'=>0,'forestgemchance'=>25,'forestexploss'=>10,
        'addexp'=>5,'maxattacks'=>4,'autofight'=>0,'autofightfull'=>0,'suicide'=>0,'suicidedk'=>10] as $key=>$default) $settings[$key]=(string)getsetting($key,$default);
    // Effect collection order is gameplay order; only each record's field order is immaterial.
    $orderedBuffs=[]; foreach ($buffs as $id=>$buff) $orderedBuffs[]=[$id,$buff];
    $orderedCompanions=[]; foreach ($companions as $id=>$companion) $orderedCompanions[]=[$id,$companion];
    $context=hash('sha256',json_encode(resurrection_forest_canonical([$combat,$player,$orderedBuffs,$orderedCompanions,$settings]),JSON_THROW_ON_ERROR));
    calculate_buff_fields();
    return $context;
}

/** A Forest form; a fight's action joins the battle screen's $group (Phase 5 task 10), the same form either way. */
function resurrection_forest_form(string $op,string $label,string $context,string $fields='',string $group='',bool $primary=false,string $nav=''): void {
    $url='forest.php?op='.$op; addnav('',$url);
    $html='<form method="POST" action="'.$url.'">'.resurrection_action_fields('forest-'.$op,$context).$fields.resurrection_nav_marker($nav).
        '<button class="'.resurrection_button_class($primary).'">'.htmlspecialchars(translate_inline($label),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</button></form>';
    if ($group==='') rawoutput($html); else resurrection_battle_action($group,$html);
}

function resurrection_forest_forms(): void {
    $context=resurrection_forest_context();
    resurrection_forest_form('fight','Fight',$context,'','main',true,'forest.php?op=fight');
    resurrection_forest_form('run','Run',$context,'','main',false,'forest.php?op=run');
    if (getsetting('autofight',0)) {
        foreach (['five'=>'For 5 Rounds','ten'=>'For 10 Rounds'] as $rounds=>$label) resurrection_forest_form('fight',$label,$context,'<input type="hidden" name="rounds" value="'.$rounds.'">','auto',false,'forest.php?op=fight&auto='.$rounds);
        if (getsetting('autofightfull',0)==1) resurrection_forest_form('fight','Until current enemy dies',$context,'<input type="hidden" name="rounds" value="full">','auto',false,'forest.php?op=fight&auto=full');
    }
    resurrection_combat_forms();
}

/**
 * What follows a forest round, the Fight round's and a special ability's alike (Phase 6 task 26, R13): while the fight
 * goes on, the fight's forms (resurrection_forest_forms()); after its end, the forest and the village; during an event,
 * the event's own navs. After the end, the forest's searches too, as buttons and navs, while the forest has one for the
 * player (task 45): the next fight is one click.
 */
function resurrection_forest_round_navs(): void {
    global $session;
    if ($session['user']['badguy']!=='' && $session['user']['specialinc']==='') resurrection_forest_forms();
    elseif ($session['user']['specialinc']==='') {
        require_once __DIR__ . '/forest.php';
        if (resurrection_forest_search_buttons()) { addnav('Fight'); resurrection_forest_search_navs(); addnav('Other'); }
        addnav('The Forest','forest.php'); addnav('Return to the village','village.php');
    }
}

/**
 * The Green Dragon's cave screen (maintenance task 109, issue #158): the choice its text ends on, "What do you do?", as
 * its two buttons, Enter the cave (the primary one; a link to dragon.php, as its menu entry) and Run away like a baby
 * (the one-time flight to the inn, as inn.php's own page builds it: its form, scope and context, so one press flees, and
 * only while this encounter's offer stands). The forest's searches, which this screen showed as buttons and menu
 * entries after the round, are not offered here: the menu keeps the two entries, whose hotkeys press the buttons, and
 * The Forest and the village. Every other forest page keeps its searches (resurrection_forest_round_navs()).
 */
function resurrection_forest_cave_choices(): void {
    $enter=appendcount('dragon.php');
    rawoutput('<div class="rz-forest-cave"><a class="'.resurrection_button_class(true).'" href="'.htmlspecialchars($enter,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">'.
        htmlspecialchars(translate_inline('Enter the cave'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</a>');
    if (resurrection_inn_flee_offered()) {
        resurrection_inn_form('inn.php?op=fleedragon','inn-fleedragon',resurrection_inn_flee_context(),
            resurrection_nav_marker('inn.php?op=fleedragon').resurrection_inn_button(translate_inline('Run away like a baby')));
    }
    rawoutput('</div>');
    addnav('Other');
    addnav('The Forest','forest.php'); addnav('Return to the village','village.php');
}

/**
 * A search that drew an event (maintenance task 45): the event's entrance on this page, as 1.1.2's search showed it.
 * module_events() defers the event out of the search's transaction; now that it is committed, the event runs as the
 * forest's GET runs a pending one (handle_event()), and a secured event's entrance runs at once: the search's own POST,
 * with its form and action tokens, is the player's choice that its confirmation asked for. Until this task the page
 * showed "Something Special!" and a "Continue encounter" link, whose page then asked "Continue this encounter?".
 * An event that ends on its first page leaves the forest, as forest.php shows it after one.
 */
function resurrection_forest_search_event(): never {
    require_once __DIR__ . '/forest.php';
    resurrection_event_from_search(true);
    $_GET=['op'=>''];
    $skip=handle_event('forest');
    tlschema('forest');
    forest($skip);
    tlschema();
    page_footer(); exit;
}

/** Whether the game day has rolled over since the player's last new day (resurrection_day_rolled_over(), lib/datetime.php). */
function resurrection_forest_day_rolled_over(): bool {
    return resurrection_day_rolled_over();
}

/** GET is presentation only. Invalid state is preserved for the user editor's repair (the host guide, section 12). */
function resurrection_forest_combat(): never {
    global $session, $companions;
    $op=httpget('op');
    if ($op === '') $op='fight';
    try {
        if (!is_string($op) || !in_array($op,['search','fight','run','newtarget','dragon'],true)) throw new InvalidArgumentException();
        if (array_diff(array_keys($_GET),['op','c','type','auto','newtarget']) !== []) throw new InvalidArgumentException();
        $entry=in_array($op,['search','dragon'],true);
        // A search after the game day rolled over begins the new day, as 1.1.2's search link did (checkday()); its form
        // never offers a search the POST then refuses, and a search posted after the rollover is refused before its
        // action is spent, in the game's frame with the way back (Phase 6 task 22, R10). Unfinished onboarding (no race
        // or specialty) is not a rollover: its search keeps the refusal below, as before. The check comes before the
        // forest state's, as 1.1.2's checkday() came first: a dead, 0 HP or mid-fight player's search after the rollover
        // begins the new day too, not the plain refusal (Phase 6 task 23, Jim's rc.2 server, 2026-11-16).
        if ($op==='search' && resurrection_forest_day_rolled_over()) {
            if (($_SERVER['REQUEST_METHOD'] ?? '')==='GET') checkday();
            else resurrection_refuse_action(409,'Forest combat unavailable. Nothing was changed.');
        }
        // A search while a fight is stored (Phase 6 task 24, R11: the new day's Continue to the search link that began
        // it): its link shows that fight, the page forest.php shows, with nothing spent or reset; a search posted is
        // refused in the game's frame with the way back to the fight. 1.1.2's search replaced the fight with a new one,
        // so a search was a way out of any fight; the stored fight stays the player's.
        if ($op==='search' && $session['user']['badguy']!=='' && $session['user']['specialinc']==='') {
            if (($_SERVER['REQUEST_METHOD'] ?? '')==='GET') { $op='fight'; $entry=false; }
            else {
                resurrection_require_post();
                resurrection_refuse_action(409,'Forest combat unavailable. Nothing was changed.',
                    resurrection_forest_way());
            }
        }
        $state=resurrection_forest_state($entry);
        // A search with no forest fights left is 1.1.2's tired page (its forest.php, line 58) with the forest's navs,
        // never a search form or a refusal; nothing is spent (Phase 6 task 24).
        if ($op==='search' && (int)$session['user']['turns']<=0) {
            if (($_SERVER['REQUEST_METHOD'] ?? '')!=='GET') resurrection_require_post();
            resurrection_forest_tired();
        }
        page_header('The Forest');
        $context=resurrection_forest_context($entry);
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            if ($entry) {
                $type=\Resurrection\Http\Input::choice($_GET,'type',['','slum','thrill','suicide'],'');
                resurrection_forest_form($op,$op==='search'?'Look for Something to Kill':'Seek Out the Green Dragon',$context,
                    $op==='search'?'<input type="hidden" name="type" value="'.$type.'">':'');
            } else {
                require_once __DIR__ . '/extended-battle.php';
                $GLOBALS['enemycounter']=count($state['enemies']);
                show_enemies(autosettarget($state['enemies']));
                resurrection_forest_forms();
            }
            page_footer(); exit;
        }
        resurrection_consume_action('forest-'.$op,$context);
        if ($op==='newtarget' || array_diff(array_keys($_GET),['op','c']) !== [] ||
            array_diff(array_keys($_POST),['csrf_token','action_token','type','rounds']) !== []) throw new InvalidArgumentException();
        $type=\Resurrection\Http\Input::choice($_POST,'type',['','slum','thrill','suicide'],'');
        $rounds=\Resurrection\Http\Input::choice($_POST,'rounds',['','five','ten','full'],'');
        if (($type!=='' && $op!=='search') || ($rounds!=='' && ($op!=='fight' || !getsetting('autofight',0))) ||
            ($rounds==='full' && getsetting('autofightfull',0)!=1)) throw new InvalidArgumentException();
        if ($op==='search' && is_new_day()) throw new DomainException('Begin the new day first.');
        $eventBefore=(string)$session['user']['specialinc'];
        resurrection_player_mutation(function () use ($context,$entry,$op,$type,$rounds) {
            global $session,$companions,$options,$newenemies;
            if (resurrection_forest_context($entry)!==$context) throw new DomainException();
            try {
            $_GET=['op'=>$op,'type'=>$type,'auto'=>$rounds];
            if ($op==='dragon') {
                if ($session['user']['level']<15 || $session['user']['seendragon']) throw new DomainException();
                $session['user']['seendragon']=1;
                // This encounter, and only it, may flee to the inn once.
                resurrection_inn_flee_offer();
	require_once("lib/partner.php");
	addnav("Enter the cave","dragon.php");
	addnav("Run away like a baby","inn.php?op=fleedragon");
	output("`\$You approach the blackened entrance of a cave deep in the forest, though the trees are scorched to stumps for a hundred yards all around.");
	output("A thin tendril of smoke escapes the roof of the cave's entrance, and is whisked away by a suddenly cold and brisk wind.");
	output("The mouth of the cave lies up a dozen feet from the forest floor, set in the side of a cliff, with debris making a conical ramp to the opening.");
	output("Stalactites and stalagmites near the entrance trigger your imagination to inspire thoughts that the opening is really the mouth of a great leech.`n`n");
	output("You cautiously approach the entrance of the cave, and as you do, you hear, or perhaps feel a deep rumble that lasts thirty seconds or so, before silencing to a breeze of sulfur-air which wafts out of the cave.");
	output("The sound starts again, and stops again in a regular rhythm.`n`n");
	output("You clamber up the debris pile leading to the mouth of the cave, your feet crunching on the apparent remains of previous heroes, or perhaps hors d'oeuvres.`n`n");
	output("Every instinct in your body wants to run, and run quickly, back to the warm inn, and the even warmer %s`\$.", get_partner());
	output("What do you do?`0");
                return;
            }
            if ($op==='search') {
                if ($session['user']['turns']<=0 || ($type==='slum' && $session['user']['level']<=1) ||
                    ($type==='suicide' && (!getsetting('suicide',0) || $session['user']['dragonkills']<getsetting('suicidedk',10)))) throw new DomainException();
                if (!resurrection_forest_encounter()) return;
                resurrection_forest_state();
            }
            if ($op==='run' && e_rand()%3===0) {
                unsuspend_buffs();
                foreach ($companions as $key=>$companion) if (!empty($companion['expireafterfight'])) unset($companions[$key]);
                $session['user']['badguy']='';
                output('`c`b`&You have successfully fled your opponent!`0`b`c`n');
                return;
            }
            if ($op==='run') output('`c`b`$You failed to flee your opponent!`0`b`c');
            $victory=false; $defeat=false;
            require __DIR__ . '/../battle.php';
            /** @var bool $victory */
            /** @var bool $defeat */
            require_once __DIR__ . '/forestoutcomes.php';
            if ($victory) { forestvictory($newenemies,$options['denyflawless'] ?? false); $session['user']['badguy']=''; }
            elseif ($defeat) { forestdefeat($newenemies,'in the forest',false); $session['user']['badguy']=''; }
            else resurrection_forest_state();
            } finally { restore_buff_fields(); }
        });
        if ($op==='search' && $session['user']['specialinc']!=='') {
            // Maintenance task 115 (issue #39): the search drew an event. The search has committed, so a module that counts
            // it (the daily contracts) never undoes it: a failure there is logged and the event shows as before.
            if ($eventBefore==='') {
                try { modulehook('forestevent',['acctid'=>(int)$session['user']['acctid'],'event'=>(string)$session['user']['specialinc']]); }
                catch (Throwable $error) { error_log('forestevent hook failed: '.get_class($error)); }
            }
            resurrection_forest_search_event();
        }
        if ($op==='dragon') resurrection_forest_cave_choices();
        else resurrection_forest_round_navs();
    } catch (InvalidArgumentException) { resurrection_forest_refuse(400,'Invalid Forest action.'); }
    catch (DomainException) { resurrection_forest_refuse(409,'Forest combat unavailable. Nothing was changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_forest_refuse(500,'Forest action was not completed. Nothing was changed.'); }
    page_footer(); exit;
}

/**
 * The way out of a refused forest page (Phase 6 task 24, R11): back to the stored fight (its page, forest.php?op=fight)
 * while one is stored and valid, the forest while the forest works for the player, else null, the village (the Shades
 * for the dead) of resurrection_refuse_page() and resurrection_refuse_action().
 *
 * @return array{0: string, 1: string}|null
 */
function resurrection_forest_way(): ?array {
    global $session;
    $fight=$session['user']['badguy']!=='';
    try { resurrection_forest_state(!$fight); }
    catch (Throwable) { return null; }
    return $fight ? ['Return to the fight','forest.php?op=fight'] : ['Return to the forest','forest.php'];
}

/** A forest refusal in the game's frame (Phase 6 task 24, R11): the same status and message, with the way out. */
function resurrection_forest_refuse(int $status, string $plain): never {
    resurrection_refuse_page($status,$plain,'The Forest',$plain,resurrection_forest_way());
}

/** 1.1.2's search with no forest fights left: the tired text and the forest, nothing spent (Phase 6 task 24). */
function resurrection_forest_tired(): never {
    require_once __DIR__ . '/forest.php';
    page_header('The Forest');
    tlschema('forest');
    output("`\$`bYou are too tired to search the forest any longer today.  Perhaps tomorrow you will have more energy.`b`0");
    tlschema();
    forest();
    page_footer(); exit;
}
