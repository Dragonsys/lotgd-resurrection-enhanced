<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__.'/../../lib/player_mutation.php';
require_once __DIR__.'/DarkHorseState.php';

/**
 * Where the tavern's way back may lead (maintenance task 107, issue #71): the forest (`forest.php`), the reserved
 * `travel.php`, and, for the tavern found on the road, the villages module's travel page, the address the villages module gives the
 * event (resurrection_event_base_link_valid(), without its last `&`). The games and the refusals lead back to it, so
 * nothing else may be stored there.
 */
function resurrection_darkhorse_return_valid(mixed $value): bool {
    if (!is_string($value)) return false;
    if (in_array($value, ['forest.php', 'travel.php'], true)) return true;
    require_once __DIR__ . '/../../lib/event_security.php';
    return str_starts_with($value, 'runmodule.php?') && resurrection_event_base_link_valid('travel', $value . '&');
}

/**
 * The address the tavern runs on, from the one the event was resumed with: that address while its way back is one
 * resurrection_darkhorse_return_valid() accepts, else the forest's. A player inside the tavern who opens another page
 * that resumes events, such as the village, resumes the tavern there (lib/events.php), and the tavern's links, its games
 * and its way back would then be built from an address the games refuse ("Game unavailable."); 1.1.2 accepted any. The
 * tavern is found in the forest, so the forest is the way back (#281, found on the test game).
 */
function resurrection_darkhorse_base_link(string $link): string {
    return resurrection_darkhorse_return_valid(substr($link, 0, -1)) ? $link : 'forest.php?';
}

/** The tavern's page `op=<op>` on the way back: the forest's address takes `?`, the road's, which has a query, `&`. */
function resurrection_darkhorse_return_url(string $return, string $op): string {
    return $return . (str_contains($return, '?') ? '&' : '?') . 'op=' . $op;
}

/**
 * A Dark Horse Tavern refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one
 * way out: the tavern's main room while the player is in it (its GET only shows it, through the forest's event), else
 * the forest; the village for the dead. $before: ways to put right what was refused, [label, address], that come first
 * while the player is in the tavern (resurrection_darkhorse_refuse_wager()).
 *
 * The page is the tavern's, so it shows the tavern's scene (maintenance task 110, issue #95).
 *
 * @param list<array{0: string, 1: string}> $before
 */
function resurrection_darkhorse_refuse(int $status, string $message, array $before = []): never {
    global $session;
    $return = resurrection_darkhorse_return_valid($_SESSION['darkhorse_return'] ?? '') ? $_SESSION['darkhorse_return'] : 'forest.php';
    $inside = ($session['user']['specialinc'] ?? '') === 'module:darkhorse';
    if ($inside) resurrection_scene_variant('darkhorse');
    $way = $inside ? [...$before, ['Return to the Main Room', resurrection_darkhorse_return_url($return, 'tavern')]] : [['Return to the forest', 'forest.php']];
    resurrection_refuse_page($status, $message, 'The Forest', $message, !empty($session['user']['alive']) ? (count($way) === 1 ? $way[0] : $way) : null);
}

/**
 * The tavern's record of the player's game (specialmisc): the state ([] when there is none), or null when it cannot be
 * read: damaged, another account's, or from an earlier version of the game. Nothing is read from the request.
 *
 * @return array<string,mixed>|null
 */
function resurrection_darkhorse_record(): ?array {
    global $session;
    try { return \Modules\DarkHorse\DarkHorseState::read((string)($session['user']['specialmisc'] ?? ''), (int)($session['user']['acctid'] ?? 0)); }
    catch (DomainException) { return null; }
}

/**
 * A refusal about the player's wager (maintenance task 110, issue #95: the Dark Horse Tavern's wagers were a dead end
 * once the record could not be read). It keeps the status and adds the way out the wager needs, with the Main Room
 * beside it. An unreadable record gets the same message plus a line saying the old man cannot read it, and an offer to
 * clear it (the tavern's op=record). An active wager offers the old man, where it is resumed or abandoned. Any other
 * refusal is resurrection_darkhorse_refuse()'s.
 */
function resurrection_darkhorse_refuse_wager(int $status, string $message): never {
    global $session;
    $before = [];
    if (($session['user']['specialinc'] ?? '') === 'module:darkhorse') {
        $return = resurrection_darkhorse_return_valid($_SESSION['darkhorse_return'] ?? '') ? $_SESSION['darkhorse_return'] : 'forest.php';
        $record = resurrection_darkhorse_record();
        if ($record === null) {
            $message .= ' The old man cannot read the record of your last game.';
            $before[] = ['Clear the old game record', resurrection_darkhorse_return_url($return, 'record')];
        } elseif ($record['active'] ?? false) {
            $before[] = ['Talk to the old man', resurrection_darkhorse_return_url($return, 'oldman')];
        }
    }
    resurrection_darkhorse_refuse($status, $message, $before);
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
 * leave from another. An active wager must first be resolved or abandoned (DomainException). A record that cannot be
 * read is no wager: leaving clears it (maintenance task 110, issue #95; resurrection_darkhorse_leave()).
 */
function resurrection_darkhorse_leave_context(string $url): string {
    global $session;
    $state=resurrection_darkhorse_record();
    if ($state !== null && ($state['active'] ?? false)) throw new DomainException('Active wager.');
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
    catch (DomainException $error) { resurrection_darkhorse_refuse_wager(409, 'Resolve the current wager first: finish the game, or abandon it with the old man.'); }
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {
        addnav('',$url);
        rawoutput('<form method="POST" action="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">'.resurrection_action_fields('darkhorse-leave',$context).'<button class="button">Leave the tavern</button></form>');
        return false;
    }
    resurrection_consume_action('darkhorse-leave',$context);
    try {
        resurrection_player_mutation(function () {
            global $session;
            // Under the account's lock: a wager that became active since the form was drawn is still resolved first; a
            // record that cannot be read is cleared with the exit (nothing paid back or taken), never a reason to stay.
            $record=resurrection_darkhorse_record();
            if ($record !== null && ($record['active'] ?? false)) throw new DomainException('Active wager.');
            if ($record === null) { $session['user']['specialmisc']=''; debuglog('cleared an unreadable Dark Horse game record on leaving'); }
            $session['user']['specialinc']='';
        });
    }
    catch (DomainException $error) {
        if ($error->getMessage() === 'Active wager.') resurrection_darkhorse_refuse_wager(409, 'Resolve the current wager first: finish the game, or abandon it with the old man.');
        resurrection_darkhorse_refuse(409, 'Tavern state changed.');
    }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_darkhorse_refuse(500, 'Tavern exit was not completed.'); }
    unset($_SESSION['darkhorse_return']);
    return true;
}

/**
 * Clearing a record of a game that cannot be read (maintenance task 110, issue #95). The record is the player's only
 * link to a wager. A record that cannot be read (damaged, another account's, or from an earlier version of the game) is
 * refused everywhere (fail closed), so the old man, the games and the exit all turned it away and the player was stuck
 * in the tavern with no way out. A GET only offers the form. Its POST, with its action token, clears the record, and
 * only while it still cannot be read (a record that can be read is a game, resolved with the old man). Nothing is paid
 * back or taken, because what was staked on it cannot be told. Returns whether the record was cleared.
 */
function resurrection_darkhorse_clear_record(string $url): bool {
    global $session;
    if (resurrection_darkhorse_record() !== null) return false;
    $context = hash('sha256', json_encode([(int)$session['user']['acctid'], $url, $session['user']['specialinc'], $session['user']['specialmisc']], JSON_THROW_ON_ERROR));
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        addnav('', $url);
        rawoutput('<form method="POST" action="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">'.resurrection_action_fields('darkhorse-record', $context)
            .'<button class="button">'.htmlspecialchars(full_sanitize(translate_inline('Tear up the old record')), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'</button></form>');
        return false;
    }
    resurrection_consume_action('darkhorse-record', $context);
    try {
        resurrection_player_mutation(function () {
            global $session;
            if (resurrection_darkhorse_record() !== null) throw new DomainException('Record readable.');
            $session['user']['specialmisc'] = '';
            debuglog('cleared an unreadable Dark Horse game record');
        });
    } catch (DomainException $error) { resurrection_darkhorse_refuse(409, 'Tavern state changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_darkhorse_refuse(500, 'The old record was not cleared.'); }
    return true;
}
