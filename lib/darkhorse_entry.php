<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__.'/player_mutation.php';

/**
 * Where the tavern's way back may lead (maintenance task 107, issue #71): the forest (`forest.php`), the reserved
 * `travel.php`, and, for the tavern found on the road, the Cities module's travel page, the address Cities gives the
 * event (resurrection_event_base_link_valid(), without its last `&`). The games and the refusals lead back to it, so
 * nothing else may be stored there.
 */
function resurrection_darkhorse_return_valid(mixed $value): bool {
    if (!is_string($value)) return false;
    if (in_array($value, ['forest.php', 'travel.php'], true)) return true;
    require_once __DIR__ . '/event_security.php';
    return str_starts_with($value, 'runmodule.php?') && resurrection_event_base_link_valid('travel', $value . '&');
}

/** The tavern's page `op=<op>` on the way back: the forest's address takes `?`, the road's, which has a query, `&`. */
function resurrection_darkhorse_return_url(string $return, string $op): string {
    return $return . (str_contains($return, '?') ? '&' : '?') . 'op=' . $op;
}

/**
 * A Dark Horse Tavern refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one
 * way out: the tavern's main room while the player is in it (its GET only shows it, through the forest's event), else
 * the forest; the village for the dead.
 */
function resurrection_darkhorse_refuse(int $status, string $message): never {
    global $session;
    $return = resurrection_darkhorse_return_valid($_SESSION['darkhorse_return'] ?? '') ? $_SESSION['darkhorse_return'] : 'forest.php';
    $way = ($session['user']['specialinc'] ?? '') === 'module:darkhorse' ? ['Return to the Main Room', resurrection_darkhorse_return_url($return, 'tavern')] : ['Return to the forest', 'forest.php'];
    resurrection_refuse_page($status, $message, 'The Forest', $message, !empty($session['user']['alive']) ? $way : null);
}

/** Mount and preference identity come exclusively from the authenticated account. */
function resurrection_darkhorse_mount_context(bool $lock=false): string {
    global $session;
    $id=filter_var($session['user']['hashorse'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
    if (empty($session['loggedin']) || $id===false || !is_module_active('darkhorse')) throw new DomainException('Tavern unavailable.');
    if ($lock && !db_query('SELECT modulename FROM '.db_prefix('modules').' WHERE modulename=? AND active=1 FOR UPDATE',true,['darkhorse'])) throw new DomainException('Module unavailable.');
    $mount=db_query('SELECT * FROM '.db_prefix('mounts').' WHERE mountid=?'.($lock?' FOR UPDATE':''),true,[$id]);
    $pref=db_query('SELECT value FROM '.db_prefix('module_objprefs').' WHERE objtype=? AND objid=? AND modulename=? AND setting=?'.($lock?' FOR UPDATE':''),true,['mounts',$id,'darkhorse','findtavern']);
    if (count($mount)!==1 || ($pref[0]['value'] ?? '0')!=='1') throw new DomainException('Tavern unavailable.');
    return hash('sha256',json_encode([(int)$session['user']['acctid'],$mount[0],$pref[0]['value']],JSON_THROW_ON_ERROR));
}

function resurrection_darkhorse_enter(): bool {
    global $session;
    try { $context=resurrection_darkhorse_mount_context(); }
    catch (DomainException $error) { resurrection_darkhorse_refuse(403, 'Tavern unavailable.'); }
    $url='runmodule.php?module=darkhorse&op=enter';
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {
        addnav('',$url);
        rawoutput('<form method="POST" action="'.$url.'">'.resurrection_action_fields('darkhorse-enter',$context).'<button class="button">Enter the tavern</button></form>');
        return false;
    }
    resurrection_consume_action('darkhorse-enter',$context);
    try {
        resurrection_player_mutation(function () use ($context) {
            global $session;
            if (resurrection_darkhorse_mount_context(true)!==$context || !in_array($session['user']['specialinc'],['','module:darkhorse'],true)) throw new DomainException('Entry changed.');
            $session['user']['specialinc']='module:darkhorse';
        });
    } catch (DomainException $error) { resurrection_darkhorse_refuse(409, 'Tavern entry changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_darkhorse_refuse(500, 'Tavern entry was not completed.'); }
    return true;
}

/**
 * The exit's context: the account, the exit's address and the encounter's state, so a form drawn for one state cannot
 * leave from another. An active wager must first be resolved or abandoned (DomainException).
 */
function resurrection_darkhorse_leave_context(string $url): string {
    global $session;
    require_once __DIR__.'/../src/Game/DarkHorseState.php';
    $state=\Resurrection\Game\DarkHorseState::read((string)$session['user']['specialmisc'],(int)$session['user']['acctid']);
    if ($state['active'] ?? false) throw new DomainException('Active wager.');
    return hash('sha256',json_encode([(int)$session['user']['acctid'],$url,$session['user']['specialinc'],$session['user']['specialmisc']],JSON_THROW_ON_ERROR));
}

/**
 * The exit as a form on the page that offers it (maintenance task 59, issue #19): a button posting the exit with its
 * token, and data-rz-nav so the nav link and its hotkey press it, as the forest's choices do (maintenance task 45).
 * Leaving then takes one click; without the script the nav still opens the exit's confirmation. Nothing while a wager
 * is active: that exit is refused until the wager is resolved.
 */
function resurrection_darkhorse_leave_form(string $url, string $label): string {
    try { $context=resurrection_darkhorse_leave_context($url); }
    catch (DomainException) { return ''; }
    addnav('',$url);
    return '<form method="POST" action="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">'.resurrection_action_fields('darkhorse-leave',$context)
        .resurrection_nav_marker($url).'<button class="button">'.htmlspecialchars(full_sanitize(translate_inline($label)),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</button></form>';
}

/** An encounter exit is an explicit mutation; an active wager must first be resolved/abandoned. */
function resurrection_darkhorse_leave(string $url): bool {
    try { $context=resurrection_darkhorse_leave_context($url); }
    catch (DomainException $error) { resurrection_darkhorse_refuse(409, 'Resolve the current wager first.'); }
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {
        addnav('',$url);
        rawoutput('<form method="POST" action="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">'.resurrection_action_fields('darkhorse-leave',$context).'<button class="button">Leave the tavern</button></form>');
        return false;
    }
    resurrection_consume_action('darkhorse-leave',$context);
    try { resurrection_player_mutation(function () { global $session; $session['user']['specialinc']=''; }); }
    catch (DomainException $error) { resurrection_darkhorse_refuse(409, 'Tavern state changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_darkhorse_refuse(500, 'Tavern exit was not completed.'); }
    unset($_SESSION['darkhorse_return']);
    return true;
}
