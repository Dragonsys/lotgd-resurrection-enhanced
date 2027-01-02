<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/specialty_onboarding.php';
require_once __DIR__ . '/battle_view.php';
require_once __DIR__ . '/../src/Game/ForestCombatState.php';
require_once __DIR__ . '/../src/Game/DragonCombatState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/module_declarations.php';
require_once __DIR__ . '/module_fights.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';

/**
 * The player's specialty for a fight of this type: 'forest', 'dragon' or the type of a fight a module that is on stores in
 * the Forest's schema under its own type (its `fight_types` declaration; the Villages module's road). Any other type is a
 * specialty unavailable.
 * @return array{module:string,skill:int,uses:int}
 */
function resurrection_combat_specialty(bool $lock = false, string $type = 'forest'): array {
    global $session, $companions;
    if (empty($session['loggedin']) || empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0 ||
        $session['user']['specialinc'] !== '') throw new DomainException('Specialty unavailable.');
    // The companions this round reads, as every other combat route checks them.
    \Resurrection\Game\CompanionState::collection($companions);
    // The same contract as the route that owns the value: a Forest fight is one Forest value whichever action reads it.
    if ($type === 'dragon') \Resurrection\Game\DragonCombatState::read($session['user']['badguy']);
    else {
        try { \Resurrection\Game\ForestCombatState::read($session['user']['badguy'], $type); }
        catch (InvalidArgumentException) { throw new DomainException('Specialty unavailable.'); }
    }
    $choices = resurrection_specialty_choices($lock);
    $selected = $session['user']['specialty'];
    // A player whose specialty module is off or gone is offered no skills for it, since it is not among the choices, and
    // chooses another at their next new day (my decision of 2026-12-31).
    if (!isset($choices[$selected])) throw new DomainException('Specialty unavailable.');
    $module = $choices[$selected];
    // A registered, unconditional bundled handler is part of combat authority.
    // Otherwise modulehook can silently skip it while battle still advances. The game's own specialty has none to find:
    // modulehook() answers it (lib/specialty_mystic.php).
    if ($module !== RESURRECTION_SPECIALTY_CORE) {
        $hooks = db_query('SELECT `function`,whenactive FROM ' . db_prefix('module_hooks') .
            ' WHERE modulename=? AND location=?' . ($lock ? ' FOR UPDATE' : ''), true, [$module,'apply-specialties']);
        if (count($hooks) !== 1 || $hooks[0]['function'] !== $module . '_dohook' ||
            $hooks[0]['whenactive'] !== '' || !is_callable($module . '_dohook')) {
            throw new DomainException('Specialty handler unavailable.');
        }
    }
    $prefs = resurrection_specialty_preferences([$selected=>$module],$lock)[$selected];
    return ['module'=>$module,'skill'=>$prefs['skill'],'uses'=>$prefs['uses']];
}

/** @param array{module:string,skill:int,uses:int} $specialty */
function resurrection_combat_context(array $specialty): string {
    global $session;
    restore_buff_fields();
    // Match lib/common.php hydration, including runtime-flag order, before signing.
    // A battle appends flags in execution order; the schema of a buff a module owns canonicalizes them.
    $session['bufflist'] = resurrection_exact_buffs($session['bufflist']);
    $session['user']['bufflist'] = \Resurrection\Game\BuffState::encode($session['bufflist'], $session['user']);
    $state = [];
    foreach (['acctid','specialty','badguy','companions','bufflist','hitpoints','maxhitpoints','attack','defense','level','alive','lasthit','specialinc','location'] as $key) $state[$key]=(string)$session['user'][$key];
    $context = hash('sha256',json_encode([$state,$specialty,(bool)getsetting('enablecompanions',true)], JSON_THROW_ON_ERROR));
    calculate_buff_fields();
    return $context;
}

/**
 * The battle screen's Special Abilities group: the uses left and one form for each level the player may use. The fight's
 * type says which state is read; the Forest's and the Dragon's forms post to their own route, scope and context. A fight
 * on another route (the Villages module's road) passes its own: the address its handler is at, the action token's scope,
 * and the function that binds the form to the fight as the page shows it (it gets the specialty).
 * @param null|callable(array{module:string,skill:int,uses:int}):string $bind
 */
function resurrection_combat_forms(string $type = 'forest', ?string $action = null, ?string $scope = null, ?callable $bind = null): void {
    global $session;
    try { $specialty = resurrection_combat_specialty(false, $type); }
    catch (DomainException) { return; }
    // The skills' names: the game's own specialty's, or what the module that offers the player's specialty declares.
    $labels = [resurrection_mystic_code() => resurrection_mystic_levels()];
    foreach (resurrection_specialty_declarations() as $code => $declared) $labels[$code] = $declared['levels'];
    // Bind the committed-form state, after battle has serialized buffs/companions.
    if ($bind !== null) $context = $bind($specialty);
    else $context = $type === 'dragon' ? resurrection_dragon_context($specialty) : resurrection_combat_context($specialty);
    $scope ??= $type . '-specialty';
    $url = $action ?? $type . '.php?op=specialty'; addnav('',$url);
    // The battle screen's Special Abilities group says how many uses are left (Phase 5 task 10): "1 use left", else
    // "N uses left", each its own string to translate (Phase 6 task 32, F3).
    tlschema('battle');
    resurrection_battle_note('special', (int)$specialty['uses'] === 1 ? translate_inline('1 use left') : sprintf_translate('%s uses left', $specialty['uses']));
    tlschema();
    foreach ($labels[$session['user']['specialty']] ?? [] as $level=>$label) {
        if ($specialty['skill'] < $level || $specialty['uses'] < $level) continue;
        resurrection_battle_action('special', '<form method="POST" action="'.htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">'.resurrection_action_fields($scope,$context).
            '<input type="hidden" name="level" value="'.$level.'"><button class="'.resurrection_button_class().'">'.
            htmlspecialchars(translate_inline($label),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').' ('.$level.')</button></form>');
    }
}

/**
 * Forest owns the round AND its outcome; do not nest this inside PvP's transaction. Only the POST runs here: the GET of
 * forest.php?op=specialty is the forest's own page (forest.php, Phase 6 task 26, R13).
 */
function resurrection_forest_specialty(): never {
    global $session;
    // The round's page is the forest fight, as the ordinary Fight round shows it (Phase 6 task 26, R13; 1.1.2 ran an
    // ability inside the fight, forest.php?op=fight&skill=..&l=..).
    page_header('The Forest');
    try {
        $specialty = resurrection_combat_specialty();
        $context = resurrection_combat_context($specialty);
        resurrection_consume_action('forest-specialty',$context);
        if (array_diff(array_keys($_POST),['csrf_token','action_token','level']) !== [] ||
            array_diff(array_keys($_GET),['op','c']) !== []) throw new InvalidArgumentException();
        $level = \Resurrection\Http\Input::choice($_POST,'level',['1','2','3','5'],'');
        if ($level === '') throw new InvalidArgumentException();
        resurrection_player_mutation(function () use ($context,$level) {
            global $session, $options, $newenemies;
            $locked = resurrection_combat_specialty(true);
            if (resurrection_combat_context($locked) !== $context || $locked['skill'] < (int)$level || $locked['uses'] < (int)$level) throw new DomainException();
            // Legacy handlers receive only server-selected identity and typed level.
            $_GET = ['op'=>'fight','skill'=>$session['user']['specialty'],'l'=>$level];
            $GLOBALS['module_prefs'] = [];
            $victory = false; $defeat = false;
            require __DIR__ . '/battle.php';
            // lib/battle.php assigns these include-scope result flags.
            /** @var bool $victory */
            /** @var bool $defeat */
            require_once __DIR__ . '/forestoutcomes.php';
            if ($victory) {
                forestvictory($newenemies,$options['denyflawless'] ?? false);
                $session['user']['badguy']='';
            } elseif ($defeat) {
                forestdefeat($newenemies,'in the forest',false);
                $session['user']['badguy']='';
            } else {
                // As the ordinary Forest round, with its helper: the state lib/battle.php wrote must pass before it is committed.
                require_once __DIR__ . '/forest_combat.php';
                resurrection_forest_state();
            }
            restore_buff_fields();
        });
        // While the fight goes on: the enemies (lib/battle.php), the Fight and Run forms, the abilities with uses left and the
        // autofight forms where the settings allow them; after a win or a loss, the forest's outcome and its navs. Never a
        // Continue to a page with nothing to press (Phase 6 task 26, R13).
        require_once __DIR__ . '/forest_combat.php';
        resurrection_forest_round_navs();
    } catch (InvalidArgumentException) { resurrection_forest_specialty_refuse(400,'Invalid specialty action.'); }
    catch (DomainException) { resurrection_forest_specialty_refuse(409,'Specialty combat is unavailable. Nothing was changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_forest_specialty_refuse(500,'Specialty combat was not completed. Nothing was changed.'); }
    page_footer(); exit;
}

/**
 * A refused Forest specialty round in the game's frame (Phase 6 task 24, R11: forest.php?op=specialty is a kept page,
 * badnav.php's and the new day's Continue): the same status and message, with the forest's way out (lib/forest_combat.php).
 */
function resurrection_forest_specialty_refuse(int $status, string $plain): never {
    require_once __DIR__ . '/forest_combat.php';
    resurrection_forest_refuse($status,$plain);
}
