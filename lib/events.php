<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// addnews ready
// translator ready
// mail ready
require_once("lib/constants.php");
require_once("lib/http.php");
require_once "lib/event_security.php";

// This file encapsulates all the special event handling for most locations

/**
 * After an accepted trigger, the page's own address without it (maintenance task 55, issue #55). The trigger is a POST
 * to the place's address with ?eventhandler=, and an event that ends at once (no links of its own) leaves the place
 * drawn below it: its commentary's Refresh, pages, comment form and bio links, and the return page lib/common.php stored,
 * were built from that address, so each repeated the trigger as a GET, which handle_event() refuses (403), and a
 * sign-in or badnav.php kept leading back to the refusal. They are built from the place's own address instead.
 */
function resurrection_event_trigger_address(): void {
	global $REQUEST_URI, $session;
	unset($_GET['eventhandler']);
	$REQUEST_URI = resurrection_without_event_trigger((string)$REQUEST_URI);
	if (isset($_SERVER['REQUEST_URI'])) $_SERVER['REQUEST_URI'] = resurrection_without_event_trigger((string)$_SERVER['REQUEST_URI']);
	$address = \Resurrection\Http\PageAddress::address($REQUEST_URI);
	if (\Resurrection\Security\NavigationState::validRestorePage($address)) $session['user']['restorepage'] = $address;
}

/** $address without its eventhandler= parameter; the rest of its query, in order, is kept. */
function resurrection_without_event_trigger(string $address): string {
	$at = strpos($address, '?');
	if ($at === false) return $address;
	$parts = array_filter(explode('&', substr($address, $at + 1)),
		static fn (string $part): bool => $part !== '' && !str_starts_with($part, 'eventhandler='));
	return substr($address, 0, $at) . ($parts ? '?' . implode('&', $parts) : '');
}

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
	$eventhandler = httpget('eventhandler');
	if (($session['user']['superuser'] & SU_DEVELOPER) && $eventhandler!=""){
        resurrection_require_post();
		$array = preg_split("/[:-]/", $eventhandler);
        // A trigger starts only an active event (maintenance task 22e). 1.1.2 let it load an inactive module for the
        // first page alone: the event's next link found the module off and showed nothing. An inactive event's trigger
        // is refused as an inactive secured event's is below, with the same way out; to try an event, a developer
        // turns its module on.
        if ($array[0] == "module" && !is_module_active((string)($array[1] ?? ''))) {
            resurrection_refuse_page(403, 'Event unavailable.', 'Something Special!', 'Event unavailable.');
        }
        // The trigger starts the event at its entrance (maintenance task 22c): a secured event's is its confirmation,
        // as a GET of its place shows it (resurrection_run_event()).
        resurrection_event_trigger(true);
        resurrection_event_trigger_address();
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
			// Only an active module's event runs, a trigger's as the game's own (maintenance task 22e; 1.1.2 passed
			// $allowinactive, true for a trigger).
			module_do_event($location, $array[1], false, $baseLink);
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
