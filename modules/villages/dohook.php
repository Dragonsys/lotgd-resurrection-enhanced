<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The module's hooks. Each one returns the arguments it was given, because a hook that returns nothing stops the page. A
 * hook that runs inside another page's transaction (the new day, the master's hunt) writes only preferences and the
 * counters it was asked to keep, and never saves the player.
 */

/**
 * Hides what a village hides from this player: its navs (by prefix) and its modules. The one page that owns a fight the
 * player has stored (the training yard for the master's fight, the forest for a forest fight) is never hidden while that
 * fight waits (maintenance task 154, issue #245), or the village would hide the only way to finish it.
 * @param list<array{0: string, 1: string, 2: int}> $blocks
 */
function villages_apply_blocks(array $blocks, string $location): void {
	$visitor = villages_home() !== $location;
	$owner = villages_fight_owner_page();
	foreach ($blocks as [$kind, $target, $visitors]) {
		if ($visitors === 1 && !$visitor) continue;
		if ($kind === 'nav' && $owner !== '' && $target === $owner) continue;
		if ($kind === 'nav') blocknav($target, true);
		elseif ($kind === 'module') blockmodule($target);
	}
}

/** The hotkey for a destination's nav: its first letter or digit, or none. */
function villages_hotkey(string $name): string {
	$first = mb_substr($name, 0, 1);
	return preg_match('/\A[A-Za-z0-9]\z/', $first) === 1 ? $first : '';
}

/**
 * Trims a late validlocation, validforestloc, stablelocs or camplocs answer to the places there are: every key that is not
 * the main village or a village that is on is dropped. The "all" key (everywhere, for a mount's or a companion's place) may
 * stay.
 * @param array<mixed> $args
 * @param array<string, string> $places the places, name => section
 * @return array<mixed>
 */
function villages_keep_places(array $args, array $places, bool $keepall): array {
	foreach (array_keys($args) as $key) {
		if (isset($places[(string)$key]) || ($keepall && (string)$key === 'all')) continue;
		unset($args[$key]);
	}
	return $args;
}

function villages_dohook_private($hookname, $args){
	global $session;
	require_once("modules/villages/functions.php");
	require_once("modules/villages/races.php");
	if (!is_array($args)) $args = [];
	$loggedin = !empty($session['user']['acctid']);
	switch($hookname){
	case "villagetext":
		// A player of a race that has a village has it as home first, so what the village hides from visitors is hidden from them
		// (the race modules' villagetext answer came before this module's, so it was so before maintenance task 174 too).
		if ($loggedin) villages_race_checkcity();
		$location = (string)($session['user']['location'] ?? '');
		$row = villages_row_by_name($location);
		// A registered village whose module is off is hidden: its row says nothing about the page.
		if ($row !== null && (!villages_is_registered_row($row) || villages_registered_on($row))) {
			$id = (int)$row['villageid'];
			if ((int)$row['capital'] === 0) {
				if (villages_is_registered_row($row)) {
					// What the module registered is the default: its texts under its own schema, and the section it named.
					$module = (string)$row['module'];
					$registered = villages_registered()[$module];
					foreach ($registered['texts'] as $topic => $value) {
						$args[$topic] = $value;
						$args['schemas'][$topic] = $registered['schema'] ?? "module-" . $module;
					}
					$args['section'] = $registered['section'];
				} else {
					$args['section'] = 'village-v' . $id;
				}
				// Whatever staff set in the editor wins over it.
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
			}
			villages_apply_blocks(villages_blocks($id), $location);
		}
		// The lines of the races that have a village here, on that village's page (maintenance task 174).
		if ($loggedin) $args = villages_race_villagetext($args);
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
		// Maintenance task 147 (issue #210): a village the player may choose, and does not call home, offers to be their home.
		$standing = villages_row_by_name((string)($session['user']['location'] ?? ''));
		if ($standing !== null && villages_row_is_place($standing) && villages_may_settle($standing, (string)($session['user']['race'] ?? ''), villages_home())) {
			addnav("Make this my home", VILLAGES_HOME_LINK);
		}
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
		// This module makes the places. It adds its villages and, because it runs last (a late hook priority), drops every
		// name that is not the main village or a village that is on (maintenance task 141, issue #214).
		$places = villages_own_places();
		foreach ($places as $name => $section) {
			if ((string)$name !== villages_capital_name()) $args[$name] = $section;
		}
		$args = villages_keep_places($args, $places, false);
		break;
	case "moderate":
		tlschema("commentary");
		foreach (villages_rows() as $row) {
			if ((int)$row['capital'] === 0 && villages_row_is_place($row)) $args[villages_row_section($row)] = sprintf_translate("Village of %s", (string)$row['name']);
		}
		tlschema();
		break;
	case "stablelocs":
	case "camplocs":
		foreach (villages_rows() as $row) {
			if ((int)$row['capital'] === 0 && villages_row_is_place($row)) $args[(string)$row['name']] = sprintf_translate("The Village of %s", (string)$row['name']);
		}
		// This runs last. A place the game does not have is no place to keep a mount or a companion, but "everywhere" stays.
		$args = villages_keep_places($args, villages_own_places(), true);
		break;
	case "blockcommentarea":
		$section = (string)($args['section'] ?? '');
		if (!str_starts_with($section, 'village-')) break;
		foreach (villages_rows() as $row) {
			if ((int)$row['capital'] === 0 && (int)$row['chat'] === 0 && villages_row_is_place($row) && villages_row_section($row) === $section) $args['block'] = 'yes';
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
		// A player of a race with a village has it as home when their home is open (maintenance task 174: the race modules did).
		villages_race_checkcity();
		break;
	case "creatureencounter":
		// The dwarves checked their home on every forest fight, as they found gold.
		villages_race_checkcity(true);
		break;
	case "villages-register":
		// The race villages: each race module's and the game's own race's (maintenance task 174). A call that asks for every
		// installed race module, on or off, is the one that makes the village list's rows (villages_ensure_races()).
		$args = villages_race_register($args, !empty($GLOBALS['villages_ensuring']));
		break;
	case "race-chosen":
		if ($loggedin) villages_race_chosen((string)($args['race'] ?? ''));
		break;
	case "corerace-village":
		// The race page of the game's own race asks where its people come from.
		if (($args['race'] ?? '') === RESURRECTION_RACE_FALLBACK) {
			$name = trim((string)get_module_setting('villagename', 'villages'));
			if ($name !== '') $args['name'] = $name;
		}
		break;
	case "stabletext":
		$args = villages_human_stabletext($args);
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
			if ($name === $here || !villages_row_is_place($row)) continue;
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
	case "faq-entries":
		// Maintenance task 121 (issue #176): what the module does, as plain data for the F.A.Q.'s page of module questions.
		require_once("modules/villages/faq.php");
		$args['entries'] = array_merge(is_array($args['entries'] ?? null) ? $args['entries'] : [], villages_faq_entries());
		// Maintenance task 125 (issue #189): twelve questions are a page of their own, with a table of contents.
		$args['page'] = true;
		$args['pagetitle'] = villages_faq_page_title();
		break;
	case "creatureportrait":
		// Maintenance task 150 (issue #174): the picture of a road monster's foe, by the monster's slug, and its creature
		// type for the fallback. Only a foe the module made is answered, and only the game's own checks decide whether the
		// picture is shown (Art::moduleFile()): a monster with no picture file, or none of its own, shows its type's.
		$monster = is_array($args['creature'] ?? null) ? villages_monster_of_foe($args['creature']) : null;
		if ($monster !== null) {
			$args['type'] = (string)$monster['type'];
			$picture = villages_monster_picture($monster);
			if ($picture !== null) $args['src'] = $picture;
		}
		break;
	case "scene":
		// Maintenance task 153 (issue #223): the banner staff uploaded for a village, on that village's page in place of the shared
		// scene. The game checks the file as it does any module's banner (Art::moduleScene()); a village with none keeps its scene.
		if ($loggedin && basename((string)($args['script'] ?? '')) === 'village.php') {
			$row = villages_row_by_name((string)($session['user']['location'] ?? ''));
			if ($row !== null && (!villages_is_registered_row($row) || villages_registered_on($row))) {
				$banner = villages_village_banner((int)$row['villageid']);
				if ($banner !== null) {
					$args['file'] = $banner;
					$args['alt'] = (string)$row['name'];
				}
			}
		}
		break;
	case "changesetting":
		if (($args['module'] ?? '') === 'core' && ($args['setting'] ?? '') === 'villagename') {
			$old = (string)($args['old'] ?? '');
			$new = (string)($args['new'] ?? '');
			if ($old === '' || $new === '' || $old === $new) break;
			require_once("modules/villages/editor.php");
			villages_rename_capital($old, $new);
		} elseif (($args['setting'] ?? '') === 'villagename' && db_query('SELECT 1 FROM ' . db_prefix('villages_list') . ' WHERE module=?', true, [(string)($args['module'] ?? '')]) !== []) {
			// A registered village's module renamed it: ask again, and its row follows (the module itself moves the players, mounts and homes).
			villages_registered(true);
		}
		break;
	}
	return $args;
}
