<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// addnews ready
// translator ready
// mail ready
require_once("lib/constants.php");
require_once("lib/http.php");
require_once "lib/event_security.php";

// This file encapsulates all the special event handling for most locations

// Returns whether or not the description should be skipped
function handle_event($location, $baseLink=false, $needHeader=false)
{
	if ($baseLink === false){
		global $PHP_SELF;
		$script = $_SERVER['SCRIPT_NAME'] ?? '';
        $baseLink = basename($script) . '?';
	}else{
		//debug("Base link was specified as $baseLink");
		//debug(debug_backtrace());
	}
	global $session, $playermount, $badguy;
	$skipdesc = false;

	tlschema("events");
	$allowinactive = false;
	$eventhandler = httpget('eventhandler');
	if (($session['user']['superuser'] & SU_DEVELOPER) && $eventhandler!=""){
        resurrection_require_post();
        // The trigger starts the event at its entrance (maintenance task 22c): a secured event's is its confirmation,
        // as a GET of its place shows it (resurrection_run_event()).
        resurrection_event_trigger(true);
        $allowinactive = true;
		$array = preg_split("/[:-]/", $eventhandler);
		if ($array[0] == "module") {
			$session['user']['specialinc'] = "module:" . $array[1];
		} else {
			$session['user']['specialinc'] = "";
		}
	}

	$_POST['i_am_a_hack'] = 'true';

	if ($session['user']['specialinc']!=""){
		$specialinc = $session['user']['specialinc'];
        // A disabled secured encounter must not silently consume its persisted state.
        if (str_starts_with($specialinc,'module:')) {
            $pending=substr($specialinc,7);
            // In the game's frame (Phase 6 task 27, no dead ends). Its way out is the village (the Shades for the
            // dead): the forest would refuse the same pending event again.
            if (resurrection_secured_event($pending) && !is_module_active($pending)) {
                resurrection_refuse_page(403, 'Event unavailable.', 'Something Special!', 'Event unavailable.');
            }
        }
		$session['user']['specialinc'] = "";
		if ($needHeader !== false) {
			page_header($needHeader);
		}

		output("`^`c`bSomething Special!`c`b`0");
		if (strchr($specialinc, ":")) {
			//$array = split(":", $specialinc);
			$array = explode(":", $specialinc);
            if (resurrection_secured_event($array[1])) {
                $context=$_SESSION['event_action'] ?? [];
                if (($context['module'] ?? '')!==$array[1] || ($context['type'] ?? '')!==$location) {
                    // Persisted event recovery issues a fresh intent; POST must first obtain its form.
                    resurrection_event_context($array[1],$location);
                }
            }
            $starttime = getmicrotime();
			module_do_event($location, $array[1], $allowinactive,$baseLink);
			$endtime = getmicrotime();
			if (($endtime - $starttime >= 1.00 && ($session['user']['superuser'] & SU_DEBUG_OUTPUT))){
				// The place and the event's module (maintenance task 22c): 1.1.2's line named $hookname and $row, which
				// do not exist here, and the game's error handler stops the page on the warning.
				debug("Slow Event (".round($endtime-$starttime,2)."s): " . htmlspecialchars("$location - {$array[1]}", ENT_QUOTES, 'UTF-8') . "`n");
			}
		}
		if (checknavs()) {
			// The page rendered some linkage, so we just want to exit.
			page_footer();
		} else {
			$skipdesc=true;
			$session['user']['specialinc'] = "";
			$session['user']['specialmisc'] = "";
			httpset("op", "");
		}
	}
	tlschema();
	return $skipdesc;
}
?>
