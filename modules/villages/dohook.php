<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The module's hooks. Every one returns the arguments it was given (a hook that returns nothing stops the page), and a
 * hook that runs inside another page's transaction (the new day, the master's hunt) writes only preferences and the
 * counters it is asked to and never saves the player.
 */

/** Hides what a village hides from this player: its navs (by prefix) and its modules. @param list<array{0: string, 1: string, 2: int}> $blocks */
function villages_apply_blocks(array $blocks, string $location): void {
	$visitor = villages_home() !== $location;
	foreach ($blocks as [$kind, $target, $visitors]) {
		if ($visitors === 1 && !$visitor) continue;
		if ($kind === 'nav') blocknav($target, true);
		elseif ($kind === 'module') blockmodule($target);
	}
}

/** The hotkey for a destination's nav: its first letter or digit, or none. */
function villages_hotkey(string $name): string {
	$first = mb_substr($name, 0, 1);
	return preg_match('/\A[A-Za-z0-9]\z/', $first) === 1 ? $first : '';
}

function villages_dohook_private($hookname, $args){
	global $session;
	require_once("modules/villages/functions.php");
	if (!is_array($args)) $args = [];
	$loggedin = !empty($session['user']['acctid']);
	switch($hookname){
	case "villagetext":
		$location = (string)($session['user']['location'] ?? '');
		$row = villages_row_by_name($location);
		if ($row === null && $location !== villages_capital_name() && villages_race_module_for($location) !== '') {
			// A race module installed since the rows were made: its village gets its row now.
			require_once("modules/villages/install.php");
			villages_ensure_races();
			$row = villages_row_by_name($location);
		}
		if ($row !== null) {
			$id = (int)$row['villageid'];
			if ((int)$row['capital'] === 0) {
				$texts = villages_texts($id);
				$schema = "module-villages";
				foreach (array_keys(VILLAGES_TEXT_TOPICS) as $topic) {
					$body = (string)($texts[$topic] ?? '');
					if ($body === '') continue;
					if ($topic === 'title') $args['title'] = array('%s', $body);
					elseif ($topic === 'clock') $args['clock'] = str_replace('{time}', '%s', str_replace('%', '%%', $body));
					else $args[$topic] = $body;
					$args['schemas'][$topic] = $schema;
				}
				// A race village keeps its race module's own commentary section.
				if (!villages_is_race($row)) $args['section'] = 'village-v' . $id;
			}
			villages_apply_blocks(villages_blocks($id), $location);
		} elseif ($location !== villages_capital_name()) {
			// A place another module makes and no row holds: the rules a new village gets (less the place a race module keeps open).
			villages_apply_blocks(villages_default_blocks(villages_race_module_for($location)), $location);
		}
		break;
	case "village":
		if (!$loggedin || empty($session['user']['alive'])) break;
		// A journey that was never finished (the player left a fight behind) is not kept.
		if ((string)get_module_pref('trip', 'villages') !== '' && (string)$session['user']['badguy'] === '' && (string)$session['user']['specialinc'] === '') {
			set_module_pref('trip', '', 'villages');
		}
		tlschema($args['schemas']['gatenav'] ?? 'village');
		addnav($args['gatenav'] ?? 'City Gates');
		tlschema();
		addnav("T?Travel", "runmodule.php?module=villages&op=travel");
		if (is_blocked("forest.php")) {
			// A village that hides the forest still lets a visitor heal.
			tlschema($args['schemas']['marketnav'] ?? 'village');
			addnav($args['marketnav'] ?? 'Market Street');
			tlschema();
			addnav("H?Healer's Hut", "healer.php?return=village.php");
		}
		break;
	case "validlocation":
	case "validforestloc":
		// A race village is made a place by its race module, not here.
		foreach (villages_rows() as $id => $row) {
			if ((int)$row['capital'] === 0 && (int)$row['active'] === 1 && !villages_is_race($row)) $args[(string)$row['name']] = 'village-v' . $id;
		}
		break;
	case "moderate":
		tlschema("commentary");
		foreach (villages_rows() as $id => $row) {
			if ((int)$row['capital'] === 0 && (int)$row['active'] === 1 && !villages_is_race($row)) $args['village-v' . $id] = sprintf_translate("Village of %s", (string)$row['name']);
		}
		tlschema();
		break;
	case "stablelocs":
	case "camplocs":
		foreach (villages_rows() as $id => $row) {
			if ((int)$row['capital'] === 0 && (int)$row['active'] === 1 && !villages_is_race($row)) $args[(string)$row['name']] = sprintf_translate("The Village of %s", (string)$row['name']);
		}
		break;
	case "blockcommentarea":
		if (preg_match('/\Avillage-v([0-9]+)\z/', (string)($args['section'] ?? ''), $found) === 1) {
			$row = villages_rows()[(int)$found[1]] ?? null;
			if ($row !== null && (int)$row['chat'] === 0) $args['block'] = 'yes';
		} else {
			// A race village's square is its race module's section (village-Human).
			foreach (villages_rows() as $row) {
				if (villages_is_race($row) && (int)$row['chat'] === 0 && villages_race_section((string)$row['module']) === (string)($args['section'] ?? '')) $args['block'] = 'yes';
			}
		}
		break;
	case "drinks-check":
		// The main village serves the drinks the drink's own setting for it names.
		if (($session['user']['location'] ?? '') === villages_capital_name() && isset($args['drinkid'])) {
			$args['allowdrink'] = (int)get_module_objpref('drinks', (int)$args['drinkid'], 'servedcapital', 'villages');
		}
		break;
	case "newday":
		// Ramius's resurrection runs the new day's hook too, and is not a new day: the day's count stays.
		if (($args['resurrection'] ?? '') !== 'true' && $loggedin) set_module_pref('traveltoday', 0, 'villages');
		break;
	case "charstats":
		if (!$loggedin) break;
		$counts = villages_travel_counts();
		addcharstat("Personal Info");
		addcharstat("Home", htmlspecialchars(villages_home(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
		addcharstat("Free Journeys", (string)$counts['left']);
		break;
	case "travel":
		if (!$loggedin || empty($session['user']['alive'])) break;
		$here = (string)($session['user']['location'] ?? '');
		$staff = (int)$session['user']['superuser'] & SU_EDIT_USERS;
		foreach (villages_rows() as $row) {
			$name = (string)$row['name'];
			// A race module adds its own road to its village.
			if ($name === $here || (int)$row['active'] !== 1 || villages_is_race($row)) continue;
			$link = "runmodule.php?module=villages&op=travel&city=" . urlencode($name);
			$key = villages_hotkey($name);
			$label = $key === '' ? array("Go to %s", $name) : array("%s?Go to %s", $key, $name);
			if ((int)$row['travel'] > 0) {
				$dangerous = villages_danger($here, $name) === 1;
				addnav($dangerous ? "More Dangerous Travel" : "Safer Travel");
				addnav($label, $link . ($dangerous ? "&d=1" : ""));
			}
			if ($staff) {
				addnav("Superuser");
				addnav($label, $link . "&su=1");
			}
		}
		break;
	case "villages-count-travels":
		$args['available'] = (int)($args['available'] ?? 0) + (int)get_module_setting('allowance', 'villages');
		$mount = (int)($session['user']['hashorse'] ?? 0);
		if ($mount > 0) $args['available'] += (int)get_module_objpref('mounts', $mount, 'extratravel', 'villages');
		$args['used'] = (int)($args['used'] ?? 0) + (int)get_module_pref('traveltoday', 'villages');
		break;
	case "villages-usetravel":
		if (($args['type'] ?? '') !== '' || !$loggedin) break;
		$counts = villages_travel_counts();
		if ($counts['left'] > 0) {
			set_module_pref('traveltoday', (int)get_module_pref('traveltoday', 'villages') + 1, 'villages');
			$args['success'] = true;
			$args['type'] = 'travel';
			$args['text'] = (string)($args['traveltext'] ?? '');
		} elseif ((int)$session['user']['turns'] > 0) {
			$session['user']['turns']--;
			$args['success'] = true;
			$args['type'] = 'forest';
			$args['text'] = (string)($args['foresttext'] ?? '');
		} else {
			$args['success'] = false;
			$args['type'] = 'none';
			$args['text'] = (string)($args['nonetext'] ?? '');
		}
		break;
	case "master-autochallenge":
		if (!$loggedin || !get_module_setting('mastertruancy', 'villages')) break;
		if (villages_home() === (string)($session['user']['location'] ?? '')) break;
		$paid = villages_use_travel(
			"`n`7Your master tracked you down far from home, and the long road back to training takes one of your free journeys.`n",
			"`n`7Your master tracked you down far from home, and the long road back to training takes a forest fight from you.`n",
			"`n`7Your master tracked you down far from home. You are too worn out to be sent a long way, so the old warrior walks the road himself.`n");
		if ($paid['text'] !== '') output($paid['text']);
		break;
	case "mountfeatures":
		$extra = (int)get_module_objpref('mounts', (int)($args['id'] ?? 0), 'extratravel', 'villages');
		if ($extra > 0 && isset($args['features']) && is_array($args['features'])) $args['features']['Travel'] = $extra;
		break;
	case "superuser":
		// The Grotto runs this hook for switched-off modules too, and the editor's page opens only while the module is on.
		if ($loggedin && is_module_active("villages") && ((int)$session['user']['superuser'] & SU_EDIT_USERS)) {
			addnav("Module Configurations");
			addnav("Village Editor", "runmodule.php?module=villages&op=editor&admin=true");
		}
		break;
	case "faq-toc":
		if (!$loggedin) break;
		addnav("", "runmodule.php?module=villages&op=faq");
		$label = translate_inline("`@Frequently Asked Questions on Travel and Villages`0", "module-villages");
		output_notl("&#149;<a href='runmodule.php?module=villages&op=faq'>%s</a><br/>", $label, true);
		break;
	case "faq-entries":
		// Maintenance task 121 (issue #176): what the module does, as plain data for the F.A.Q.'s page of module questions.
		require_once("modules/villages/faq.php");
		$args['entries'] = array_merge(is_array($args['entries'] ?? null) ? $args['entries'] : [], villages_faq_entries());
		break;
	case "changesetting":
		if (($args['module'] ?? '') === 'core' && ($args['setting'] ?? '') === 'villagename') {
			$old = (string)($args['old'] ?? '');
			$new = (string)($args['new'] ?? '');
			if ($old === '' || $new === '' || $old === $new) break;
			require_once("modules/villages/editor.php");
			villages_rename_capital($old, $new);
		} elseif (isset(VILLAGES_RACES[(string)($args['module'] ?? '')]) && ($args['setting'] ?? '') === 'villagename') {
			// A race module's village was renamed: its row follows (the race module itself moves the players, mounts and homes).
			require_once("modules/villages/install.php");
			villages_ensure_races();
		}
		break;
	}
	return $args;
}
