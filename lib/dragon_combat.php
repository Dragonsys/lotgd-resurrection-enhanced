<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/specialty_combat.php';
require_once __DIR__ . '/dragon_outcomes.php';
require_once __DIR__ . '/death_summary.php';

/** @param array{module:string,skill:int,uses:int}|null $specialty */
function resurrection_dragon_context(?array $specialty = null): string {
    global $session;
    $combat = resurrection_combat_context($specialty ?? ['module'=>'','skill'=>0,'uses'=>0]);
    $state = [];
    // No authversion: it changes on every sign-in, and badnav.php replays a page kept before one after it (Phase 6 task 9).
    foreach (['dragonkills','dragonpoints','slaydragon','gold','gems','experience','charm','age','race','specialmisc','superuser'] as $key) {
        $state[$key] = $session['user'][$key];
    }
    return hash('sha256', json_encode([$combat,$state], JSON_THROW_ON_ERROR));
}

function resurrection_dragon_authority(string $op): void {
    global $session, $companions;
    if (empty($session['loggedin']) ||
        $session['user']['level'] < 15 || $session['user']['specialinc'] !== '') throw new DomainException();
    // The companions the Dragon rounds read, as every other combat route checks them.
    \Resurrection\Game\CompanionState::collection($companions);
    if (in_array($op,['restart','godmode'],true) && !($session['user']['superuser'] & SU_DEVELOPER)) throw new DomainException();
    if ($op === 'prologue1') {
        \Resurrection\Game\DragonCombatState::victory($session['user']['badguy'], (int)$session['user']['dragonkills']);
    } elseif ($op === 'begin') {
        if (empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0 || $session['user']['badguy'] !== '') throw new DomainException();
    } else {
        if (empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0) throw new DomainException();
        \Resurrection\Game\DragonCombatState::read($session['user']['badguy']);
    }
}

/** A Dragon form; a fight's action joins the battle screen's $group (Phase 5 task 10), the same form either way. */
function resurrection_dragon_form(string $op, string $label, string $extra = '', string $group = '', bool $primary = false): void {
    $url = 'dragon.php?op='.$op;
    addnav('', $url);
    $html = '<form method="POST" action="'.$url.'">'.resurrection_action_fields('dragon-'.$op,resurrection_dragon_context()).
        $extra.'<button class="'.resurrection_button_class($primary).'">'.htmlspecialchars(translate_inline($label), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'</button></form>';
    if ($group === '') rawoutput($html); else resurrection_battle_action($group, $html);
}

function resurrection_dragon_forms(): void {
    global $session;
    try {
        resurrection_dragon_authority('prologue1');
        // The Dragon is slain: its epilogue form follows the battle screen.
        resurrection_battle_close();
        addnav('Continue','dragon.php?op=prologue1');
        resurrection_dragon_form('prologue1','Continue');
        return;
    } catch (DomainException) { /* Live combat is a different validated state. */ }
    if (empty($session['user']['alive'])) { addnav('Daily news','news.php'); return; }
    resurrection_dragon_authority('fight');
    resurrection_dragon_form('fight','Fight','','main',true);
    if (getsetting('autofight',0)) {
        foreach (['five'=>'For 5 Rounds','ten'=>'For 10 Rounds'] as $auto=>$label) {
            resurrection_dragon_form('fight',$label,'<input type="hidden" name="auto" value="'.$auto.'">','auto');
        }
        if (getsetting('autofightfull',0)) resurrection_dragon_form('fight','Until End','<input type="hidden" name="auto" value="full">','auto');
    }
    resurrection_combat_forms('dragon');
    if ($session['user']['superuser'] & SU_DEVELOPER) {
        resurrection_dragon_form('godmode','GOD MODE','','other');
        resurrection_dragon_form('restart','Restart encounter','','other');
    }
}

/** Round, terminal message/news and durable outcome are one player transaction. */
function resurrection_dragon_round(string $op, string $level, string $auto): void {
    global $session, $badguy, $newenemies;
    if (in_array($op,['begin','restart'],true)) resurrection_dragon_create();
    $state = \Resurrection\Game\DragonCombatState::read($session['user']['badguy']);
    $state['options']['dragonEncounter'] ??= bin2hex(random_bytes(16));
    $encounter = $state['options']['dragonEncounter'];
    $session['user']['badguy'] = serialize($state);
    $_GET = ['op'=>in_array($op,['begin','restart'],true) ? '' : 'fight'];
    if ($op === 'specialty') $_GET += ['skill'=>$session['user']['specialty'],'l'=>$level];
    if ($op === 'godmode') $_GET['skill'] = 'godmode';
    if ($auto !== '') $_GET['auto'] = $auto;
    if ($op === 'run') output("The creature's tail blocks the only exit to its lair!");
    $GLOBALS['module_prefs'] = [];
    $victory = false; $defeat = false;
    require __DIR__ . '/battle.php';
    /** @var bool $victory */
    /** @var bool $defeat */
    if ($victory) {
        // Shield can kill both combatants. The historical Dragon prologue,
        // unlike Forest's mushroom recovery, restores health at completion.
        $session['user']['alive'] = $session['user']['hitpoints'] > 0;
        $flawless = $newenemies[0]['diddamage'] != 1;
        output('`&With a mighty final blow, `@The Green Dragon`& lets out a tremendous bellow and falls at your feet, dead at last.');
        addnews('`&%s has slain the hideous creature known as `@The Green Dragon`&.  All across the land, people rejoice!', $session['user']['name']);
        $session['user']['badguy'] = serialize(['dragonVictory'=>$flawless,'dragonkills'=>(int)$session['user']['dragonkills'],'dragonEncounter'=>$encounter]);
    } elseif ($defeat) {
        $taunt = select_taunt_array();
        if ($session['user']['sex']) {
            addnews('`%%s`5 has been slain when she encountered `@The Green Dragon`5!!!  Her bones now litter the cave entrance, just like the bones of those who came before.`n%s',$session['user']['name'],$taunt);
        } else {
            addnews('`%%s`5 has been slain when he encountered `@The Green Dragon`5!!!  His bones now litter the cave entrance, just like the bones of those who came before.`n%s',$session['user']['name'],$taunt);
        }
        debuglog("lost {$session['user']['gold']} gold when they were slain");
        // Maintenance task 94 (issue #29): what this death takes, for the summary (the Dragon takes no experience).
        $goldLost = (int)$session['user']['gold'];
        $session['user']['alive'] = false;
        $session['user']['gold'] = 0;
        $session['user']['hitpoints'] = 0;
        $session['user']['badguy'] = '';
        output('`b`&You have been slain by `@The Green Dragon`&!!!`n');
        output('`4All gold on hand has been lost!`n');
        output('You may begin fighting again tomorrow.');
        rawoutput(resurrection_death_note('dragon', 'The Green Dragon', '', "in the Green Dragon's cave", '', $goldLost, 0));
    } else {
        // As the Forest, Training, Graveyard and PvP rounds: the state lib/battle.php wrote must pass before it is committed.
        resurrection_dragon_authority('fight');
    }
    restore_buff_fields();
}

/**
 * The way out of a Dragon refusal (Phase 6 task 27, no dead ends): the slain Dragon's epilogue while it waits, the fight
 * while one is stored and valid, the cave's entrance while the player may begin, else null (the village; the Shades for
 * the dead). Each is a GET that only shows its page.
 * @return array{0: string, 1: string}|null
 */
function resurrection_dragon_way(): ?array {
    global $session;
    // dragon.php with no op shows the stored fight, else the cave's entrance.
    foreach ([['prologue1', 'Continue', 'dragon.php?op=prologue1'], ['fight', 'Return to the fight', 'dragon.php'],
        ['begin', 'Return to the cave', 'dragon.php']] as [$op, $label, $address]) {
        if ($op === 'fight' && ($session['user']['badguy'] ?? '') === '') continue;
        try { resurrection_dragon_authority($op); return [$label, $address]; }
        catch (Throwable) { /* not this state */ }
    }
    return null;
}

/** A Dragon refusal in the game's frame (Phase 6 task 27): the same status and message, with the way out. */
function resurrection_dragon_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, 'The Green Dragon!', $message, resurrection_dragon_way());
}

function resurrection_dragon_controller(): void {
    global $session;
    try {
        $op = \Resurrection\Http\Input::choice($_GET,'op',['','begin','fight','run','specialty','prologue1','godmode','restart'],'');
        if (array_diff(array_keys($_GET),['op','c','nointro']) !== [] ||
            (isset($_GET['nointro']) && !in_array($_GET['nointro'],['0','1'],true))) throw new InvalidArgumentException();
        if ($op === '') $op = $session['user']['badguy'] === '' ? 'begin' : 'fight';
        resurrection_dragon_authority($op);
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            if ($op === 'begin') {
                if (empty($_GET['nointro'])) {
                    output('`$Fighting down every urge to flee, you cautiously enter the cave entrance, intent on catching the great green dragon sleeping, so that you might slay it with a minimum of pain.');
                    output('Sadly, this is not to be the case, for as you round a corner within the cave you discover the great beast sitting on its haunches on a huge pile of gold, picking its teeth with a rib.');
                }
                resurrection_dragon_form('begin','Confront the Green Dragon');
            } else {
                if ($op === 'specialty') resurrection_combat_specialty(false,'dragon');
                resurrection_dragon_forms();
            }
            return;
        }
        $specialty = $op === 'specialty' ? resurrection_combat_specialty(false,'dragon') : null;
        $context = resurrection_dragon_context($specialty);
        resurrection_consume_action('dragon-'.$op,$context);
        $allowed = ['csrf_token','action_token'];
        if ($op === 'specialty') $allowed[] = 'level';
        if ($op === 'fight') $allowed[] = 'auto';
        if (array_diff(array_keys($_POST),$allowed) !== []) throw new InvalidArgumentException();
        $level = $op === 'specialty' ? \Resurrection\Http\Input::choice($_POST,'level',['1','2','3','5'],'') : '';
        if ($op === 'specialty' && $level === '') throw new InvalidArgumentException();
        $auto = $op === 'fight' ? \Resurrection\Http\Input::choice($_POST,'auto',['','five','ten','full'],'') : '';
        if ($auto !== '' && (!getsetting('autofight',0) || ($auto === 'full' && !getsetting('autofightfull',0)))) throw new DomainException();
        resurrection_player_mutation(function () use ($op,$level,$auto,$context) {
            global $session;
            resurrection_dragon_authority($op);
            $locked = $op === 'specialty' ? resurrection_combat_specialty(true,'dragon') : null;
            if (resurrection_dragon_context($locked) !== $context || ($locked !== null &&
                ($locked['skill'] < (int)$level || $locked['uses'] < (int)$level))) throw new DomainException();
            if ($op === 'prologue1') {
                $outcome = \Resurrection\Game\DragonCombatState::victory($session['user']['badguy'],(int)$session['user']['dragonkills']);
                resurrection_dragon_complete($outcome['dragonVictory']);
                restore_buff_fields();
            } else resurrection_dragon_round($op,$level,$auto);
        });
        if ($op !== 'prologue1') resurrection_dragon_forms();
    } catch (InvalidArgumentException) { resurrection_dragon_refuse(400, 'Invalid Dragon action.'); }
    catch (DomainException) { resurrection_dragon_refuse(409, 'Dragon state changed or is unavailable. Nothing was changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_dragon_refuse(500, 'Dragon action was not completed. Nothing was changed.'); }
}
