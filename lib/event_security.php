<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/module_declarations.php';
use Resurrection\Game\ModuleDeclaration;

/**
 * The secured forest event a module declares (maintenance task 169, issue #281; before it this file listed the seven
 * bundled events by name): the module's `secured_event` key in `_getmoduleinfo()`, checked by ModuleDeclaration, with
 * the choices the event offers and whether it binds each action to a state of its own. It is read from any installed
 * module, on or off: a declaration can only add this guard, so an event that is switched off while a player holds it
 * is still refused rather than dropped. A module that is not installed, or declares nothing, has no secured event.
 *
 * @return array{ops: list<string>, state: bool}|null
 */
function resurrection_event_declaration(string $module): ?array {
    return ModuleDeclaration::securedEvent(resurrection_module_declaration($module,ModuleDeclaration::SECURED_EVENT,true));
}

function resurrection_secured_event(string $module): bool {
    return resurrection_event_declaration($module)!==null;
}

/**
 * The state a secured event binds each of its actions to, when its module declares `state` (the gold mine's: the mine,
 * the mount and the race): the module's `<module>_eventstate($lock)`. A module that declares it and does not answer it
 * leaves the event refused, never open.
 *
 * @return array<string, mixed>
 */
function resurrection_event_state(string $module,bool $lock=false): array {
    $function=$module.'_eventstate';
    $state=function_exists($function) ? $function($lock) : null;
    if (!is_array($state)) throw new DomainException('Event state unavailable.');
    return $state;
}

/**
 * Whether handle_event() accepted a developer's event trigger in this request (maintenance task 22c): a POST with this
 * session's form token from a staff member with the Developer flag (`SU_DEVELOPER`), checked there. A trigger starts
 * its event at the entrance, so a secured event shows its confirmation, as a GET of the place does, and spends nothing:
 * its POST without an action token is not the event's action. handle_event() calls it with true after its check.
 */
function resurrection_event_trigger(bool $accepted = false): bool {
    static $trigger = false;
    if ($accepted) $trigger = true;
    return $trigger;
}

/**
 * Whether this request is the forest search that drew the event (maintenance task 45,
 * resurrection_forest_search_event()): its POST was the player's choice, checked by its own form and action tokens, so
 * the event's entrance runs without its confirmation. Only the entrance: the event's later choices keep their forms.
 */
function resurrection_event_from_search(bool $accepted = false): bool {
    static $search = false;
    if ($accepted) $search = true;
    return $search;
}

/** Create only from server-selected module metadata or a persisted current event. */
function resurrection_event_context(string $module,string $type): void {
    $_SESSION['event_action']=['module'=>$module,'type'=>$type,'generation'=>bin2hex(random_bytes(32))];
}

/**
 * A forest event's refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one
 * way out, back to the forest, whose GET shows the event still pending (its confirmation) or the forest; the village
 * for an event outside the forest, the Shades for the dead.
 */
function resurrection_event_refuse(int $status, string $message, string $baseLink = 'forest.php?'): never {
    global $session;
    resurrection_refuse_page($status, $message, $baseLink === 'forest.php?' ? 'The Forest' : 'Something Special!', $message,
        !empty($session['user']['alive']) && $baseLink === 'forest.php?' ? ['Return to the forest', 'forest.php'] : null);
}

/**
 * Whether $baseLink is the address of a place that runs the events of $type: the forest, the reserved `travel.php?`
 * and the page of a module that runs events of that type on a page of its own (maintenance tasks 106, 118 and 173,
 * issues #72, #173 and #281; the villages module's travel page was named here until task 173). Such a module is on and
 * declares the type in `event_links`, and answers `<module>_eventlink($type, $baseLink)` with true for the address it builds
 * itself, from state it stored for the player and never from the request. The game asks only an address of the module's
 * own runmodule page (ModuleDeclaration::ownEventLink()), so a module can vouch for its own page and for nothing else,
 * and it takes nothing but `true` for a yes: no module, no declaration, no such function or any other answer is a refusal.
 * Any other shape is refused: an address with a parameter of the visitor's own choosing in it never carries a secured
 * event's action.
 */
function resurrection_event_base_link_valid(string $type, string $baseLink): bool {
    if (in_array($baseLink,['forest.php?','travel.php?'],true)) return true;
    if (!str_starts_with($baseLink,'runmodule.php?module=')) return false;
    try { $declared=resurrection_module_declarations(ModuleDeclaration::EVENT_LINKS); }
    catch (RuntimeException) { return false; }
    foreach ($declared as $module=>$types) {
        $module=(string)$module;
        if (!in_array($type,ModuleDeclaration::eventLinks($types),true) || !ModuleDeclaration::ownEventLink($module,$baseLink)) continue;
        $function=$module.'_eventlink';
        if (function_exists($function) && $function($type,$baseLink)===true) return true;
    }
    return false;
}

/**
 * Dispatch a single current-event action. GET only presents an explicit confirmation, and so does a developer's trigger
 * (resurrection_event_trigger(), maintenance task 22c).
 */
function resurrection_run_event(string $module,string $type,string $baseLink,callable $run): void {
    global $session;
    $declared=resurrection_event_declaration($module);
    $context=$_SESSION['event_action'] ?? null;
    if (empty($session['loggedin']) || $declared===null || !is_module_active($module) || !is_array($context) ||
        ($context['module'] ?? '')!==$module || ($context['type'] ?? '')!==$type ||
        !resurrection_event_base_link_valid($type,$baseLink)) {
        resurrection_event_refuse(403, 'Event unavailable.', $baseLink);
    }
    $operations=ModuleDeclaration::eventOperations($declared);
    try { $op=\Resurrection\Http\Input::choice($_GET,'op',$operations,''); }
    catch (InvalidArgumentException $error) { resurrection_event_refuse(400, 'Invalid event action.', $baseLink); }
    // Selection can arrive from forest search; the selected event begins at its own entrance.
    if ($op==='search') $op='';
    $url=$baseLink.'op='.rawurlencode($op);
    try { $intent=resurrection_event_intent($module,$context,$op); }
    catch (DomainException $error) { resurrection_event_refuse(409, 'Invalid event state.', $baseLink); }
    $search=resurrection_event_from_search() && $op==='' && ($_SERVER['REQUEST_METHOD'] ?? '')==='POST';
    if (!$search && (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || resurrection_event_trigger())) {
        $session['user']['specialinc']='module:'.$module;
        output('Continue this encounter?');
        addnav('',$url);
        rawoutput('<form method="POST" action="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">'.resurrection_action_fields('forest-event-'.$op,$intent).'<button class="button">Continue</button></form>');
        return;
    }
    if (!$search) resurrection_consume_action('forest-event-'.$op,$intent);
    try {
        resurrection_player_mutation(function () use ($run,$op,$module,$intent,$context,$declared) {
            global $session;
            if ($declared['state']) {
                $locked=resurrection_event_state($module,true);
                if ($intent!==$context['generation'].':'.$op.':'.hash('sha256',json_encode($locked,JSON_THROW_ON_ERROR))) throw new DomainException('Event state changed.');
            }
            $session['user']['specialinc']='';
            httpset('op',$op);
            $run();
        });
    } catch (DomainException $error) { resurrection_event_refuse(409, 'Event state changed.', $baseLink); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_event_refuse(500, 'Event could not be completed. Nothing was changed.', $baseLink); }
    if ($session['user']['specialinc']==='') unset($_SESSION['event_action']);
    else resurrection_event_choices($module,$baseLink,$operations);
}

/**
 * What a secured event's action must match (its action token's context): the event's generation and the action, and
 * for an event that declares a state (the gold mine) that state. Each action has its own token scope,
 * forest-event-<op> (maintenance task 45), so every choice on the page holds a token at once.
 *
 * @param array<string, mixed> $context
 */
function resurrection_event_intent(string $module, array $context, string $op): string {
    $intent=$context['generation'].':'.$op;
    if (resurrection_event_declaration($module)['state'] ?? false) $intent.=':'.hash('sha256',json_encode(resurrection_event_state($module),JSON_THROW_ON_ERROR));
    return $intent;
}

/**
 * A secured event's choices as forms on its page (maintenance task 45): each nav the event added to one of its own
 * actions (Give her a gem, Drink, Play, ...) becomes a button posting that action with its token, and data-rz-nav lets
 * the nav and its hotkey press it. The nav itself still shows the action's confirmation, as before, without the script.
 *
 * @param list<string> $operations
 */
function resurrection_event_choices(string $module, string $baseLink, array $operations): void {
    global $navbysection;
    $context=$_SESSION['event_action'] ?? null;
    if (!is_array($context) || !is_array($navbysection)) return;
    $html=''; $seen=[];
    foreach ($navbysection as $navs) foreach ($navs as $nav) {
        $link=$nav[1] ?? false;
        if (!is_string($link) || !str_starts_with($link,$baseLink.'op=')) continue;
        parse_str(substr($link,strlen($baseLink)),$query);
        $op=$query['op'] ?? null;
        if (array_keys($query)!==['op'] || !is_string($op) || in_array($op,['','search'],true) ||
            !in_array($op,$operations,true) || isset($seen[$op])) continue;
        try { $intent=resurrection_event_intent($module,$context,$op); }
        catch (Throwable) { return; }
        $seen[$op]=true;
        $label=$nav[0];
        $label=is_array($label) ? vsprintf(translate_inline((string)array_shift($label)),$label) : translate_inline((string)$label);
        if (substr($label,1,1)==='?') $label=substr($label,2);
        $url=$baseLink.'op='.rawurlencode($op);
        addnav('',$url);
        $html.='<form method="POST" action="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">'.
            resurrection_action_fields('forest-event-'.$op,$intent).resurrection_nav_marker($link).'<button class="button">'.
            htmlspecialchars(full_sanitize($label),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</button></form>';
    }
    if ($html!=='') rawoutput('<div class="rz-forest-search">'.$html.'</div>');
}
