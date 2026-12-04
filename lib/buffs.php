<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/ScalarState.php';
require_once __DIR__ . '/../src/Game/Expression.php';
require_once __DIR__ . '/../src/Game/SpecialtyBuffState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
// addnews ready
// translator ready
// mail ready

$buffreplacements = array();
$debuggedbuffs = array();
function calculate_buff_fields(){
	global $session, $badguy, $buffreplacements, $debuggedbuffs;
	// The whole list must pass the buff schema before any field is evaluated (a check; the list is not rewritten here).
	\Resurrection\Game\BuffState::collection($session['bufflist'], $session['user']);
	if (!$session['bufflist']) return;

	//run temp stats
	reset($session['bufflist']);
	while (list($buffname,$buff)=resurrection_array_next($session['bufflist'])){
		if (!isset($buff['tempstats_calculated'])){
			while (list($property,$value)=resurrection_array_next($buff)){
				if (substr($property,0,9)=='tempstat-'){
					apply_temp_stat(substr($property,9),$value);
				}
			}//end while
			$session['bufflist'][$buffname]['tempstats_calculated']=true;
		}//end if
	}//end while

	// Only the fixed bundled numeric vocabulary is interpreted. Text and
    // scalar metadata retain their type and never pass through PHP execution.
    // Maintenance task 22: a text field holding a word in angle brackets, such as a name with <b>, no longer stops the
    // page (until then Expression's DomainException ended every page while the buff lasted). It keeps its text as
    // written, and the page shows it as it shows that field; the buff's other fields are worked out as before, and one
    // debug log line names the buff and its fields, once a session (docs/MAINT22-20261204.md). Only a text field can
    // get here: the schema check above refuses a number the vocabulary cannot read, as it is refused where a buff is
    // applied or the stored list is read. 1.1.2 ran the text as PHP with eval(): the parse error left the field empty.
    foreach ($session['bufflist'] as $buffname => $buff) {
        if (isset($buff['fields_calculated'])) continue;
        $unread = [];
        foreach ($buff as $property => $value) {
            if (!is_string($value) || !preg_match('/<[A-Za-z][A-Za-z0-9_|]*>/', $value)) continue;
            try {
                $calculated = \Resurrection\Game\Expression::evaluate($value, $session['user']);
            } catch (DomainException $error) {
                $unread[] = (string)$property;
                continue;
            }
            $buffreplacements[$buffname][$property] = $value;
            $session['bufflist'][$buffname][$property] = $calculated;
        }
        $session['bufflist'][$buffname]['fields_calculated'] = true;
        if ($unread !== []) resurrection_buff_fields_unread((string)$buffname, $buff, $unread);
    }

}//end function

/**
 * The one debug log line for a buff with a text the game could not read as a value (maintenance task 22): its key, its
 * name without color codes, and each such field, kept as written. Written once a session for each buff and its fields,
 * so a buff that is worked out on every page logs one line, not one a page.
 * @param array<string,mixed> $buff
 * @param list<string> $unread
 */
function resurrection_buff_fields_unread(string $buffname, array $buff, array $unread): void {
	static $noted = [];
	$key = $buffname . "\0" . implode(',', $unread);
	if (session_status() === PHP_SESSION_ACTIVE) {
		if (isset($_SESSION['buff_field_notes'][$key])) return;
		$_SESSION['buff_field_notes'][$key] = true;
	} elseif (isset($noted[$key])) {
		return;
	}
	$noted[$key] = true;
	require_once __DIR__ . '/sanitize.php';
	require_once __DIR__ . '/debuglog.php';
	$name = is_string($buff['name'] ?? null) ? full_sanitize($buff['name']) : '';
	debuglog("Buff $buffname" . ($name !== '' ? " ($name)" : '') . ': a text holding a word in angle brackets, kept as written: ' . implode(', ', $unread) . '.');
}

function restore_buff_fields(){
	global $session, $buffreplacements;
	if (is_array($buffreplacements)){
		reset($buffreplacements);
		while (list($buffname,$val)=resurrection_array_next($buffreplacements)){
			reset($val);
			while (list($property,$value)=resurrection_array_next($val)){
				if (isset($session['bufflist'][$buffname])){
					$session['bufflist'][$buffname][$property] = $value;
					unset($session['bufflist'][$buffname]['fields_calculated']);
				}//end if
			}//end while
			unset($buffreplacements[$buffname]);
		}//end while
	}//end if

	//restore temp stats
	if (!is_array($session['bufflist'])) $session['bufflist'] = array();
	reset($session['bufflist']);
	while (list($buffname,$buff)=resurrection_array_next($session['bufflist'])){
		if (array_key_exists("tempstats_calculated",$buff) && $buff['tempstats_calculated']){
			reset($buff);
			while (list($property,$value)=resurrection_array_next($buff)){
				if (substr($property,0,9)=='tempstat-'){
					apply_temp_stat(substr($property,9),-$value);
				}
			}//end while
			unset($session['bufflist'][$buffname]['tempstats_calculated']);
		}//end if
	}//end while
}//end function

function apply_buff($name,$buff){
	global $session,$buffreplacements, $translation_namespace;

	if (!isset($buff['schema']) || $buff['schema'] == "") {
		$buff['schema'] = $translation_namespace;
	}

	if (isset($buffreplacements[$name])) unset($buffreplacements[$name]);
	if (isset($session['bufflist'][$name])){
		//we'll need to unapply buff fields before applying this buff since
		//it's already set.
		restore_buff_fields();
	}
	$buff = modulehook("modify-buff", array("name"=>$name, "buff"=>$buff));
	// Only a valid buff is applied, normalized into the types combat uses.
	$session['bufflist'][$name] = \Resurrection\Game\BuffState::buff($name, $buff['buff'], $session['user']);
	calculate_buff_fields();
}

/**
 * Add a companion, as 1.1.2 did. The companion and the resulting list must pass the companion schema
 * (src/Game/CompanionState.php): a refused companion throws DomainException before anything changes, and the
 * caller's transaction (or page) writes nothing.
 */
function apply_companion($name,$companion,$ignorelimit=false){
	global $session, $companions;
	if (!is_string($name) && !is_int($name)) throw new DomainException('Invalid companion name.');
	\Resurrection\Game\CompanionState::companion((string)$name, $companion);
	if (!is_array($companions)) {
		$companions = \Resurrection\Game\CompanionState::read($session['user']['companions']);
	}
	$companionsallowed = getsetting("companionsallowed", 1);
	$args = modulehook("companionsallowed", array("maxallowed"=>$companionsallowed));
	$companionsallowed = $args['maxallowed'];
	$current = 0;
	foreach ($companions as $thisname=>$thiscompanion) {
		if (isset($companion['ignorelimit']) && $companion['ignorelimit'] == true) {
		} else {
			if ($thisname != $name)
			++$current;
		}
	}
	if ($current < $companionsallowed || $ignorelimit == true) {
		$added = $companions;
		if (isset($added[$name])) {
			unset($added[$name]);
		}
		if (!isset($companion['ignorelimit']) && $ignorelimit == true) {
			$companion['ignorelimit'] = true;
		}
		$added[$name] = $companion;
		$encoded = \Resurrection\Game\CompanionState::encode($added);
		$companions = \Resurrection\Game\CompanionState::collection($added);
		$session['user']['companions'] = $encoded;
		return true; // success!
	} else {
		debug("Failed to add companion due to restrictions regarding the maximum amount of companions allowed.");
		return false;
	}
}


function strip_buff($name){
	global $session, $buffreplacements;
	restore_buff_fields();
	if (isset($session['bufflist'][$name]))
		unset($session['bufflist'][$name]);
	if (isset($buffreplacements[$name]))
		unset($buffreplacements[$name]);
	calculate_buff_fields();
}

function strip_all_buffs(){
	global $session;
	$thebuffs = $session['bufflist'];
	reset($thebuffs);
	while (list($buffname,$buff)=resurrection_array_next($thebuffs)){
		strip_buff($buffname);
	}
}

function has_buff($name){
	global $session;
	if (isset($session['bufflist'][$name])) return true;
	return false;
}

?>
