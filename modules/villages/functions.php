<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The villages module's helpers (maintenance task 118, issue #173). Other modules may call the five named in
 * docs/MODULE-AUTHOR-GUIDE.md: villages_id(), villages_name(), villages_home(), villages_pref() and, to add a village of
 * their own, villages_register().
 *
 * A module that wants a village registers it (maintenance task 141, issue #214): it answers this module's
 * `villages-register` hook with villages_register(), and this module keeps the village as a row of its list, keyed by the
 * module name in the row's `module` column. The four bundled race villages have been rows of that kind since maintenance
 * task 122 (issue #183). The row holds what staff set in the Village Editor, and this module alone answers the place hooks
 * for it. A place a module adds without registering it is not a place.
 */

/** The texts a village may replace, in the order its editor shows them. The key is the stored topic. */
const VILLAGES_TEXT_TOPICS = [
	'title' => 'Page title',
	'text' => 'Description of the village',
	'clock' => 'What the clock says (put {time} where the time goes)',
	'sayline' => 'The word for speaking in the square',
	'talk' => 'Heading over the square\'s talk',
	'gatenav' => 'Heading of the gate links',
	'fightnav' => 'Heading of the fighting links',
	'marketnav' => 'Heading of the shopping links',
	'tavernnav' => 'Heading of the tavern links',
	'infonav' => 'Heading of the information links',
	'othernav' => 'Heading of the other links',
];

/** What a new village hides: [kind, target, visitors only]. Visitors are players whose home is another village. */
const VILLAGES_DEFAULT_BLOCKS = [
	['nav', 'inn.php', 0], ['nav', 'stables.php', 0], ['nav', 'rock.php', 0], ['nav', 'hof.php', 0],
	['nav', 'mercenarycamp.php', 0], ['nav', 'train.php', 1], ['nav', 'clan.php', 1],
];

/** The commentary sections a module may name for its village: village- and up to 40 letters, digits or underscores. */
const VILLAGES_SECTION_PATTERN = '/\Avillage-[A-Za-z0-9_]{1,40}\z/';

/** What the main village hides from visitors. */
const VILLAGES_CAPITAL_BLOCKS = [
	['nav', 'forest.php', 1], ['nav', 'train.php', 1], ['nav', 'weapons.php', 1], ['nav', 'armor.php', 1],
];

/** The page where a player makes the village they stand in their home (maintenance task 147, issue #210). */
const VILLAGES_HOME_LINK = 'runmodule.php?module=villages&op=home';

/** The nav addresses a village may hide: those village.php and the pages it links to offer. */
const VILLAGES_BLOCKABLE_NAVS = [
	'forest.php' => 'The forest', 'train.php' => 'Warrior training', 'weapons.php' => 'The weapon shop',
	'armor.php' => 'The armor shop', 'bank.php' => 'The bank', 'gypsy.php' => 'The gypsy tent', 'inn.php' => 'The inn',
	'stables.php' => 'The stables', 'rock.php' => 'The curious looking rock', 'clan.php' => 'The clan halls',
	'hof.php' => 'The hall of fame', 'mercenarycamp.php' => 'The mercenary camp', 'gardens.php' => 'The gardens',
	'pvp.php' => 'Slaying other players', 'lodge.php' => 'The hunter lodge', 'list.php' => 'The list of warriors',
	'news.php' => 'The daily news',
];

/** The main village's name, as the game setting holds it. */
function villages_capital_name(): string {
	return (string)getsetting('villagename', LOCATION_FIELDS);
}

/**
 * Moves what is kept under a village's old name to its new one: players, homes, companions, mounts and its newest-player
 * setting. (The editor, a rename of the main village and the sync of a registered village all call it.)
 */
function villages_move_village(int $id, string $old, string $new): void {
	global $session;
	db_query('UPDATE ' . db_prefix('accounts') . ' SET location=? WHERE location=?', true, [$new, $old]);
	if ((string)($session['user']['location'] ?? '') === $old) $session['user']['location'] = $new;
	db_query('UPDATE ' . db_prefix('companions') . ' SET companionlocation=? WHERE companionlocation=?', true, [$new, $old]);
	db_query('UPDATE ' . db_prefix('mounts') . ' SET mountlocation=? WHERE mountlocation=?', true, [$new, $old]);
	db_query('UPDATE ' . db_prefix('module_userprefs') . ' SET value=? WHERE modulename=? AND setting=? AND value=?', true, [$new, 'villages', 'homecity', $old]);
	db_query('UPDATE ' . db_prefix('module_settings') . ' SET setting=? WHERE modulename=? AND setting=?', true, ['newest-' . $new, 'villages', 'newest-' . $old]);
	invalidatedatacache('modulesettings-villages');
}

/**
 * What a new village hides, less the places its module keeps open (the registration's `open`), so the stored blocks are the
 * one rule and a module never has to unblock anything itself.
 * @param list<string> $open
 * @return list<array{0: string, 1: string, 2: int}>
 */
function villages_default_blocks_without(array $open): array {
	return array_values(array_filter(VILLAGES_DEFAULT_BLOCKS, static fn (array $block): bool => !in_array($block[1], $open, true)));
}

/** Whether a stored row is a module's village, one that module registered. @param array<string, mixed> $row */
function villages_is_registered_row(array $row): bool {
	return (string)($row['module'] ?? '') !== '';
}

/**
 * Whether a stored row is a registered village whose module registers it right now. That is the only kind of module village
 * that is a place, has a road or shows in the editor. Only a module that is on answers the hook, so it also means the
 * module is on. @param array<string, mixed> $row
 */
function villages_registered_on(array $row): bool {
	return villages_is_registered_row($row) && isset(villages_registered()[(string)$row['module']]);
}

/**
 * The commentary section of a stored village: the main village's own, the one its module named for a registered village, or
 * village-v and the stored ID. @param array<string, mixed> $row
 */
function villages_row_section(array $row): string {
	if ((int)$row['capital'] === 1) return 'village';
	if (villages_is_registered_row($row)) return (string)(villages_registered()[(string)$row['module']]['section'] ?? 'village-v' . (int)$row['villageid']);
	return 'village-v' . (int)$row['villageid'];
}

/** Whether a stored village is a place players can be in: the main village, a staff village that is on, a registered village that is on. @param array<string, mixed> $row */
function villages_row_is_place(array $row): bool {
	if ((int)$row['capital'] === 1) return true;
	return villages_is_registered_row($row) ? villages_registered_on($row) : (int)$row['active'] === 1;
}

/** Why a name is not a valid village name, whoever makes the village, or an empty string. It checks only the form of the name, not the stored villages, so a module may ask it while it registers. */
function villages_name_form_error(string $name): string {
	if ($name === '') return 'The name is empty.';
	if (mb_strlen($name) > 25) return 'The name is longer than 25 characters.';
	if ($name !== trim($name)) return 'The name begins or ends with a space.';
	if (str_contains($name, '`')) return 'The name has a colour code in it.';
	if (preg_match('/[\x00-\x1f\x7f<>%]/', $name) === 1) return 'The name has a character a village cannot have: a control character, <, > or %.';
	$lower = mb_strtolower($name);
	if ($lower === mb_strtolower(villages_capital_name())) return 'That is the main village\'s name.';
	if ($lower === mb_strtolower((string)getsetting('innname', LOCATION_INN))) return 'That is the inn\'s name.';
	return '';
}

/**
 * A registration, cleaned: the village as villages_register() keeps it, or the reason it was refused. Unknown keys and
 * topics are ignored, but a wrong value refuses the whole registration, so a mistake shows up and is never half applied.
 * @param array<mixed> $spec
 * @return array{name: string, section: ?string, texts: array<string, string|list<mixed>>, open: list<string>, travel: int, chat: int, schema?: string}|string
 */
function villages_clean_registration(string $module, array $spec): array|string {
	if (preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,39}\z/', $module) !== 1) return 'the module name is not one a module can have';
	if (!isset($spec['name']) || !is_string($spec['name'])) return 'it has no name';
	$name = trim($spec['name']);
	$error = villages_name_form_error($name);
	if ($error !== '') return 'its name ' . $name . ' is refused: ' . $error;
	$section = null;
	if (isset($spec['section'])) {
		$section = $spec['section'];
		if (!is_string($section) || preg_match(VILLAGES_SECTION_PATTERN, $section) !== 1 || preg_match('/\Avillage-v[0-9]+\z/', $section) === 1) {
			return 'its commentary section is not village- and up to 40 letters, digits or underscores, and may not be village-v and a number';
		}
	}
	$texts = [];
	foreach ((array)($spec['texts'] ?? []) as $topic => $value) {
		if (!isset(VILLAGES_TEXT_TOPICS[(string)$topic])) continue;
		if (is_array($value)) {
			$value = array_values($value);
			if ($value === [] || !is_string($value[0]) || $value[0] === '' || array_filter(array_slice($value, 1), static fn ($part): bool => !is_scalar($part)) !== []) continue;
		} elseif (!is_string($value) || $value === '') {
			continue;
		}
		$texts[(string)$topic] = $value;
	}
	$open = [];
	foreach ((array)($spec['open'] ?? []) as $target) {
		if (is_string($target) && preg_match('/\A[A-Za-z0-9_.\/-]{1,100}\z/', $target) === 1) $open[] = $target;
	}
	$travel = $spec['travel'] ?? 1;
	if (is_string($travel) && preg_match('/\A[0-2]\z/', $travel) === 1) $travel = (int)$travel;
	if (!is_int($travel) || $travel < 0 || $travel > 2) return 'its travel setting is not 0, 1 or 2';
	$chat = $spec['chat'] ?? 1;
	if (is_bool($chat) || (is_string($chat) && preg_match('/\A[01]\z/', $chat) === 1)) $chat = (int)$chat;
	if (!is_int($chat) || $chat < 0 || $chat > 1) return 'its chat setting is not 0 or 1';
	$schema = $spec['schema'] ?? null;
	if ($schema !== null && (!is_string($schema) || preg_match('/\Amodule-[A-Za-z][A-Za-z0-9_]{0,39}\z/', $schema) !== 1)) return 'its translation schema is not module- and a module name';
	return ['name' => $name, 'section' => $section, 'texts' => $texts, 'open' => array_values(array_unique($open)), 'travel' => $travel, 'chat' => $chat] + ($schema === null ? [] : ['schema' => $schema]);
}

/**
 * The call a module makes in its `villages-register` answer to add its village (maintenance task 141, issue #214). It
 * checks the description, keeps it in the hook's arguments under the module's name and returns them. A description that is
 * not valid is left out with a line in the debug output and never stops the page. The keys are `name` (required: the
 * village's name, under the editor's rules), `section` (the commentary section: village- and up to 40 letters, digits or
 * underscores; by default a section of its own made from the village's ID), `texts` (topic => text, for the topics of
 * VILLAGES_TEXT_TOPICS, each a string or a list of a format and its values as the `villagetext` hook takes them, translated
 * under the module's own schema, or under `schema`, a namespace of the form module-<name> that a module may give when its
 * texts are translated under another module's name: the human village's are still under module-racehuman), `open` (the places a new village's default blocks leave open), `travel` (0 no road, 1 the
 * usual road, 2 a dangerous one) and `chat` (1 when players can talk in the square). The texts are the module's defaults,
 * which any text staff set in the Village Editor replaces. `open`, `travel` and `chat` are copied into the row once, when it
 * is made, and from then on the editor's values are used.
 * @param array<mixed> $args the hook's arguments
 * @param array<mixed> $spec
 * @return array<mixed>
 */
function villages_register(array $args, string $module, array $spec): array {
	$clean = villages_clean_registration($module, $spec);
	if (is_string($clean)) {
		debug('The villages-register answer of ' . $module . ' is left out: ' . $clean . '.');
		return $args;
	}
	$args[$module] = $clean;
	return $args;
}

/**
 * The villages the modules register right now, module => the registration (see villages_register()) plus the stored
 * village's `villageid` and its final `section`. The hook is asked once per request, and asking also brings the stored list
 * up to date: a village a module registers for the first time gets its row, one that was renamed has its row renamed, and a
 * village whose module does not answer (it is off, or it no longer registers) is left out of the answer and so hidden,
 * while its row and what staff set stay. Pass true to ask again (a module's village was renamed in this request, or a test
 * wants a fresh look); a test that wants the answer forgotten altogether unsets $GLOBALS['villages_registered'].
 * @return array<string, array{name: string, section: string, texts: array<string, string|list<mixed>>, open: list<string>, travel: int, chat: int, villageid: int}>
 */
function villages_registered(bool $ask = false): array {
	// A call made while the answer is being put together (a sync that reads the list) sees what was known before.
	if (!empty($GLOBALS['villages_registering'])) return $GLOBALS['villages_registered'] ?? [];
	if (isset($GLOBALS['villages_registered']) && !$ask) return $GLOBALS['villages_registered'];
	$GLOBALS['villages_registering'] = true;
	try {
		$GLOBALS['villages_registered'] = villages_with_a_session(static function (): array {
			$asked = modulehook('villages-register', []);
			return villages_sync_registered(is_array($asked) ? $asked : []);
		});
	} finally {
		$GLOBALS['villages_registering'] = false;
	}
	return $GLOBALS['villages_registered'];
}

/**
 * Runs a call that may reach modulehook() with a session that has a staff-rights value to read. The upgrade and install
 * commands ask the modules for their villages too (the module's own install does), and no player is signed in there, so
 * there is either no session or one without that value. For the call the session gets a value of 0, and it is put back as
 * it was afterwards.
 * @template T
 * @param callable(): T $call
 * @return T
 */
function villages_with_a_session(callable $call): mixed {
	$hadSession = array_key_exists('session', $GLOBALS);
	$sessionWas = $GLOBALS['session'] ?? null;
	$patched = !is_array($sessionWas) || !is_array($sessionWas['user'] ?? null) || !isset($sessionWas['user']['superuser']);
	if ($patched) {
		$guest = is_array($sessionWas) ? $sessionWas : [];
		if (!is_array($guest['user'] ?? null)) $guest['user'] = [];
		$guest['user']['superuser'] ??= 0;
		$GLOBALS['session'] = $guest;
	}
	try {
		return $call();
	} finally {
		if ($patched) {
			if ($hadSession) $GLOBALS['session'] = $sessionWas;
			else unset($GLOBALS['session']);
		}
	}
}

/**
 * Cleans what the modules answered, drops a name or a section another module (earlier in the alphabet) already has, and
 * brings the stored list up to date. @param array<mixed> $asked module => registration
 * @return array<string, array{name: string, section: string, texts: array<string, string|list<mixed>>, open: list<string>, travel: int, chat: int, villageid: int}>
 */
function villages_sync_registered(array $asked): array {
	// By module name, with the human village (this module's own) where its old module, racehuman, sorted: a game that was
	// upgraded from before maintenance task 174 and a fresh one number their villages the same.
	uksort($asked, static fn($one, $other): int => strcmp(villages_registration_order((string)$one), villages_registration_order((string)$other)));
	$names = [];
	$sections = [];
	$kept = [];
	foreach ($asked as $module => $spec) {
		$module = (string)$module;
		$clean = is_array($spec) ? villages_clean_registration($module, $spec) : 'it is not a list';
		if (is_string($clean)) {
			debug('The villages-register answer of ' . $module . ' is left out: ' . $clean . '.');
			continue;
		}
		$lower = mb_strtolower($clean['name']);
		if (isset($names[$lower])) {
			debug('The village ' . $clean['name'] . ' of ' . $module . ' is left out: ' . $names[$lower] . ' has a village by that name.');
			continue;
		}
		if ($clean['section'] !== null && isset($sections[$clean['section']])) {
			debug('The village ' . $clean['name'] . ' of ' . $module . ' is left out: ' . $sections[$clean['section']] . ' has the commentary section ' . $clean['section'] . '.');
			continue;
		}
		$names[$lower] = $module;
		if ($clean['section'] !== null) $sections[$clean['section']] = $module;
		$kept[$module] = $clean;
	}
	$registered = [];
	foreach ($kept as $module => $spec) {
		$id = villages_sync_village($module, $spec);
		if ($id <= 0) continue;
		$registered[$module] = $spec + ['villageid' => $id];
		$registered[$module]['section'] = $spec['section'] ?? 'village-v' . $id;
	}
	return $registered;
}

/** The name a registration sorts under: the human village is the one this module makes for the game's own race. */
function villages_registration_order(string $module): string {
	return $module === 'villages' ? 'racehuman' : $module;
}

/**
 * The stored village of a registered module: found by the module, renamed when its name changed, taken over from a staff
 * village of that name, or made. Returns its ID, or 0 when another module's village holds the name.
 * @param array{name: string, section: ?string, texts: array<string, string|list<mixed>>, open: list<string>, travel: int, chat: int} $spec
 */
function villages_sync_village(string $module, array $spec): int {
	$name = $spec['name'];
	$mine = db_query('SELECT villageid,name FROM ' . db_prefix('villages_list') . ' WHERE module=?', true, [$module]);
	$other = db_query('SELECT villageid,name,capital,module FROM ' . db_prefix('villages_list') . ' WHERE name=?', true, [$name]);
	if ($mine !== []) {
		$id = (int)$mine[0]['villageid'];
		$old = (string)$mine[0]['name'];
		if ($old === $name) return $id;
		if ($other !== [] && (int)$other[0]['villageid'] !== $id) {
			// The main village's own row is never moved by a module.
			if ((int)$other[0]['capital'] === 1) return $id;
			// A village already stored under the new name makes way, as the main village's rename does.
			$moved = mb_substr($name, 0, 20) . ' (' . (int)$other[0]['villageid'] . ')';
			villages_move_village((int)$other[0]['villageid'], (string)$other[0]['name'], $moved);
			db_query('UPDATE ' . db_prefix('villages_list') . ' SET name=? WHERE villageid=?', true, [$moved, (int)$other[0]['villageid']]);
		}
		villages_move_village($id, $old, $name);
		db_query('UPDATE ' . db_prefix('villages_list') . ' SET name=? WHERE villageid=?', true, [$name, $id]);
		return $id;
	}
	if ($other !== []) {
		// A village a host added under the module's name (while the module was off) becomes the module's village.
		if ((string)($other[0]['module'] ?? '') !== '' || (int)$other[0]['capital'] === 1) return 0;
		db_query('UPDATE ' . db_prefix('villages_list') . ' SET module=?,active=1 WHERE villageid=?', true, [$module, (int)$other[0]['villageid']]);
		return (int)$other[0]['villageid'];
	}
	db_query('INSERT IGNORE INTO ' . db_prefix('villages_list') . ' (name,capital,active,author,chat,travel,sort,module) VALUES (?,0,1,?,?,?,0,?)', true, [$name, '', $spec['chat'], $spec['travel'], $module]);
	$made = (int)db_affected_rows() === 1;
	$id = (int)(db_query('SELECT villageid FROM ' . db_prefix('villages_list') . ' WHERE module=?', true, [$module])[0]['villageid'] ?? 0);
	if ($made && $id > 0) villages_put_blocks($id, villages_default_blocks_without($spec['open']));
	return $id;
}

/**
 * Every village the module stores, the main village first, then by sort order and name. A registered village is stored too,
 * with its module's name in `module` (an empty string for the others); whether its module registers it now is
 * villages_registered_on(). A registered village is named by its module's registration, a main village by the game setting.
 * @return array<int, array<string, mixed>> keyed by village ID
 */
function villages_rows(): array {
	$registered = villages_registered();
	$rows = db_query('SELECT villageid,name,capital,active,author,chat,travel,sort,module,settle FROM ' . db_prefix('villages_list') . ' ORDER BY capital DESC, sort, name', true);
	$byid = [];
	$capital = villages_capital_name();
	foreach ($rows as $row) {
		$row['module'] = (string)($row['module'] ?? '');
		// The main village is named by the game setting alone; a stored name that fell behind it (a rename that bypassed the settings page) is not used.
		if ((int)$row['capital'] === 1) $row['name'] = $capital;
		// A registered village is named by its module's registration alone, in the same way.
		elseif ($row['module'] !== '' && isset($registered[$row['module']])) $row['name'] = $registered[$row['module']]['name'];
		$byid[(int)$row['villageid']] = $row;
	}
	return $byid;
}

/** The ID of the stored village with this exact name (a registered village's too), 0 when none is. */
function villages_id(string $name): int {
	foreach (villages_rows() as $id => $row) {
		if ((string)$row['name'] === $name) return $id;
	}
	return 0;
}

/** The name of the stored village with this ID, an empty string when none is. */
function villages_name(int $id): string {
	return (string)(villages_rows()[$id]['name'] ?? '');
}

/** The stored village with this exact name, or null. @return array<string, mixed>|null */
function villages_row_by_name(string $name): ?array {
	foreach (villages_rows() as $row) {
		if ((string)$row['name'] === $name) return $row;
	}
	return null;
}

/**
 * Every place the game accepts as a location, name => commentary section: the main village and the villages that are on,
 * which this module's own answer to the validlocation hook leaves, as it drops every other name (maintenance task 141).
 * @return array<string, string>
 */
function villages_places(): array {
	$places = modulehook('validlocation', [villages_capital_name() => 'village']);
	return is_array($places) ? array_map('strval', $places) : [villages_capital_name() => 'village'];
}

/**
 * The places this module itself makes, name => commentary section: the main village, the staff villages that are on and the
 * villages registered right now. They are the only places there are while the module is on.
 * @return array<string, string>
 */
function villages_own_places(): array {
	$places = [villages_capital_name() => 'village'];
	foreach (villages_rows() as $row) {
		if ((int)$row['capital'] === 0 && villages_row_is_place($row)) $places[(string)$row['name']] = villages_row_section($row);
	}
	return $places;
}

/**
 * The name of the village an account calls home: its homecity preference while that is a place the game still has, else
 * the main village.
 */
function villages_home(?int $acctid = null): string {
	global $session;
	$capital = villages_capital_name();
	$acctid ??= (int)($session['user']['acctid'] ?? 0);
	if ($acctid <= 0) return $capital;
	$home = (string)get_module_pref('homecity', 'villages', $acctid);
	if ($home === '' || $home === $capital) return $capital;
	return isset(villages_places()[$home]) ? $home : $capital;
}

/**
 * Whether a player of this race, whose home is $home, may make a stored village their home (maintenance task 147, issue
 * #210). The link in the village and the page that makes the change both ask this, so there is one rule:
 * - never the village that already is their home;
 * - the main village, always;
 * - a village a module makes, only while its module is on and only for a player of the race the module describes (a village
 *   of a module that is not a race is nobody's to choose; the human village, which this module registers for the race the game
 *   provides, is the Humans');
 * - a village staff added, only while it is on and staff have allowed settling there.
 * @param array<string, mixed> $row a stored village, as villages_rows() gives it
 */
function villages_may_settle(array $row, string $race, string $home): bool {
	if ((string)$row['name'] === $home) return false;
	if ((int)$row['capital'] === 1) return true;
	if (villages_is_registered_row($row)) {
		if (!villages_registered_on($row)) return false;
		require_once __DIR__ . '/races.php';
		$mine = villages_race_of_module((string)$row['module']);
		return $mine !== null && $race !== '' && $mine === $race;
	}
	return (int)$row['active'] === 1 && (int)($row['settle'] ?? 0) === 1;
}

/** The player's dragon kill count when they last used their free change of home, or -1 when they never have. */
function villages_last_free_move(?int $acctid = null): int {
	$stored = get_module_pref('freemovekills', 'villages', $acctid ?? false);
	return ($stored === null || $stored === false || $stored === '') ? -1 : (int)$stored;
}

/**
 * What a change of home costs a player with this many dragon kills, who last used the free change at $lastfree: the first
 * change after each dragon kill is free (and so is the first one of a character that has never changed), any other costs
 * the module's gold and gems. `gold` and `gems` are what this change costs, `pricegold` and `pricegems` what a paid change
 * costs (so the page can say what the next one will).
 * @return array{usesfree: bool, free: bool, gold: int, gems: int, pricegold: int, pricegems: int}
 */
function villages_settle_cost(int $dragonkills, int $lastfree): array {
	$usesfree = $lastfree !== $dragonkills;
	$gold = max(0, (int)get_module_setting('settlegold', 'villages'));
	$gems = max(0, (int)get_module_setting('settlegems', 'villages'));
	if ($usesfree) {
		return ['usesfree' => true, 'free' => true, 'gold' => 0, 'gems' => 0, 'pricegold' => $gold, 'pricegems' => $gems];
	}
	return ['usesfree' => false, 'free' => $gold === 0 && $gems === 0, 'gold' => $gold, 'gems' => $gems, 'pricegold' => $gold, 'pricegems' => $gems];
}

/** A price in words: "1,000 gold", "1 gem", "250 gold and 2 gems". */
function villages_settle_price_text(int $gold, int $gems): string {
	$parts = [];
	if ($gold > 0) $parts[] = sprintf_translate('%s gold', number_format($gold));
	if ($gems > 0) $parts[] = sprintf_translate($gems === 1 ? '%s gem' : '%s gems', number_format($gems));
	if ($parts === []) return translate_inline('nothing');
	return count($parts) === 2 ? sprintf_translate('%s and %s', $parts[0], $parts[1]) : $parts[0];
}

/**
 * Makes a stored village the signed-in player's home and takes the price: the free change, or gold and gems. It runs inside
 * the player's transaction (resurrection_player_mutation()) and throws a DomainException, changing nothing, when the player
 * is not standing in that village, may not choose it, or cannot pay. The main village is stored by its name, so a player of a
 * race who moves there keeps it (the race modules reset a home only when none is stored).
 * @param array<string, mixed> $row a stored village
 */
function villages_settle_in(array $row): void {
	global $session;
	if ((string)($session['user']['location'] ?? '') !== (string)$row['name']) throw new DomainException('The player is not in that village.');
	if (!villages_may_settle($row, (string)($session['user']['race'] ?? ''), villages_home())) throw new DomainException('That village cannot be chosen.');
	$kills = (int)($session['user']['dragonkills'] ?? 0);
	$cost = villages_settle_cost($kills, villages_last_free_move());
	if ((int)$session['user']['gold'] < $cost['gold'] || (int)$session['user']['gems'] < $cost['gems']) throw new DomainException('The player cannot pay.');
	$session['user']['gold'] = (int)$session['user']['gold'] - $cost['gold'];
	$session['user']['gems'] = (int)$session['user']['gems'] - $cost['gems'];
	if ($cost['usesfree']) set_module_pref('freemovekills', $kills, 'villages');
	set_module_pref('homecity', (int)$row['capital'] === 1 ? villages_capital_name() : (string)$row['name'], 'villages');
	debuglog('made ' . (string)$row['name'] . ' their home village' . ($cost['usesfree'] ? ' with the free change' : ' for ' . $cost['gold'] . ' gold and ' . $cost['gems'] . ' gems'));
}

/**
 * A module's setting for a village (an object preference of type village), for the village the player is in unless an
 * ID is given. NULL when the village is not stored or the module has no value for it.
 */
function villages_pref(string $module, string $setting, ?int $villageid = null): ?string {
	global $session;
	$villageid ??= villages_id((string)($session['user']['location'] ?? ''));
	if ($villageid <= 0) return null;
	$value = get_module_objpref('village', $villageid, $setting, $module);
	return $value === null ? null : (string)$value;
}

/** The commentary section of the village a player is in: the main village's own, the one a registered village's module named, or village-v and the stored ID. */
function villages_section(string $name): string {
	$row = villages_row_by_name($name);
	return $row === null ? 'village' : villages_row_section($row);
}

/**
 * How much of a road's ambush chance a player meets. A player with a dragon kill or none meets half of it; from the
 * second kill the share grows in a straight line to all of it at the thirtieth.
 */
function villages_danger_scale(int $dragonkills): float {
	if ($dragonkills <= 1) return 0.5;
	if ($dragonkills >= 30) return 1.0;
	return (($dragonkills - 1) * 50 / 29 + 50) / 100;
}

/** The chance in percent that a journey on a safe (0) or dangerous (1) road meets an ambush, for this many dragon kills. */
function villages_ambush_percent(int $dangerous, int $dragonkills): int {
	$safe = max(0, min(100, (int)get_module_setting('safechance', 'villages')));
	$danger = max($safe, min(100, (int)get_module_setting('dangerchance', 'villages')));
	return (int)round(($dangerous === 1 ? $danger : $safe) * villages_danger_scale($dragonkills));
}

/** The road from one place to another: 1 when it is dangerous, 0 when it is safe. The server decides, never the request. */
function villages_danger(string $from, string $to): int {
	$row = villages_row_by_name($to);
	if ($row !== null && (int)$row['capital'] === 0) {
		$travel = (int)$row['travel'];
		// A registered village's usual road (1) is the one the race modules always offered: safe to and from the main village, dangerous between two others.
		if (!(villages_is_registered_row($row) && $travel === 1)) return $travel === 2 ? 1 : 0;
	}
	$capital = villages_capital_name();
	return ($from === $capital || $to === $capital) ? 0 : 1;
}

/**
 * Whether the roads from one stored village reach another. A village with no road rows reaches every place; one with
 * rows reaches only the villages they name, so a place that is not stored (a third-party module's) is out of its reach.
 */
function villages_route_allowed(int $fromid, int $toid): bool {
	if ($fromid <= 0) return true;
	$routes = db_query('SELECT toid FROM ' . db_prefix('villages_route') . ' WHERE fromid=?', true, [$fromid]);
	if (count($routes) === 0) return true;
	foreach ($routes as $route) {
		if ($toid > 0 && (int)$route['toid'] === $toid) return true;
	}
	return false;
}

/**
 * The journeys a player may still take free today: what the module and its mount allow, and what other modules add,
 * less the ones used.
 * @return array{available: int, used: int, left: int}
 */
function villages_travel_counts(): array {
	$args = modulehook('villages-count-travels', ['available' => 0, 'used' => 0]);
	$available = max(0, (int)($args['available'] ?? 0));
	$used = max(0, (int)($args['used'] ?? 0));
	return ['available' => $available, 'used' => $used, 'left' => max(0, $available - $used)];
}

/**
 * Pays for a journey, a ride or a hunt: a free journey while one is left, else a forest fight. Another module may answer
 * the villages-usetravel hook first (it sets type); this module answers only when none has. Call it inside the player's
 * transaction.
 * @return array{success: bool, type: string, text: string}
 */
function villages_use_travel(string $traveltext, string $foresttext, string $nonetext): array {
	$args = modulehook('villages-usetravel', ['traveltext' => $traveltext, 'foresttext' => $foresttext, 'nonetext' => $nonetext,
		'success' => false, 'type' => '', 'text' => '']);
	return ['success' => !empty($args['success']), 'type' => (string)($args['type'] ?? ''), 'text' => (string)($args['text'] ?? '')];
}

/** The journey in progress: ['danger' => 0|1, 'to' => name], or null when none is stored. @return array{danger: int, to: string}|null */
function villages_trip(?int $acctid = null): ?array {
	$stored = (string)get_module_pref('trip', 'villages', $acctid ?? false);
	if (preg_match('/\A([01]):(.{1,100})\z/su', $stored, $found) !== 1) return null;
	return ['danger' => (int)$found[1], 'to' => $found[2]];
}

/**
 * The pages the game's own fights belong to, by the type each stores in `accounts.badguy` (maintenance task 154, issue #245):
 * type => [the page's script, the address that shows the stored fight]. The ambush on the road (`travel`) is this module's own.
 */
const VILLAGES_FIGHT_PAGES = [
	'forest' => ['forest.php', 'forest.php?op=fight'],
	'train' => ['train.php', 'train.php?op=fight'],
	'graveyard' => ['graveyard.php', 'graveyard.php?op=fight'],
	'pvp' => ['pvp.php', 'pvp.php'],
	'dragon' => ['dragon.php', 'dragon.php'],
];

/**
 * Whose fight is stored (maintenance task 154, issue #245). Reads the stored value only through the game's scalar reader and
 * names the owner by the type the fight carries: 'travel' for this module's ambush, a key of VILLAGES_FIGHT_PAGES for the
 * game's own fights (the Dragon's two shapes included), 'unknown' for a value no page of the game or of this module claims
 * (another module's fight, or damaged data). The page and link are empty for 'unknown'. Null when no fight is stored.
 * @return array{type: string, page: string, link: string}|null
 */
function villages_stored_fight(mixed $stored): ?array {
	if (!is_string($stored) || $stored === '') return null;
	try { $state = \Resurrection\Security\ScalarState::read($stored); }
	catch (Throwable $error) { $state = false; }
	$type = 'unknown';
	if (is_array($state)) {
		if (isset($state['creaturename']) || array_key_exists('dragonVictory', $state)) $type = 'dragon';
		elseif (is_array($state['options'] ?? null) && is_string($state['options']['type'] ?? null)) $type = (string)$state['options']['type'];
	}
	if ($type === 'travel') return ['type' => 'travel', 'page' => 'runmodule.php', 'link' => VILLAGES_FIGHT_LINK];
	if (isset(VILLAGES_FIGHT_PAGES[$type])) return ['type' => $type, 'page' => VILLAGES_FIGHT_PAGES[$type][0], 'link' => VILLAGES_FIGHT_PAGES[$type][1]];
	return ['type' => 'unknown', 'page' => '', 'link' => ''];
}

/** The page of this module's own fight on the road: a GET of it shows the stored ambush. */
const VILLAGES_FIGHT_LINK = 'runmodule.php?module=villages&op=travel';

/** The fight the player has stored, as villages_stored_fight() names it. @return array{type: string, page: string, link: string}|null */
function villages_waiting_fight(): ?array {
	global $session;
	return villages_stored_fight($session['user']['badguy'] ?? '');
}

/**
 * The ways back from a fight that waits (maintenance task 154, issue #245): the fight's page, then the village. A fight of
 * this module's own is offered only while its stored state reads, and a fight no page claims has no page to offer. Null when
 * no fight waits, the fight has no page to offer, or the player is dead.
 * @return list<array{0: string, 1: string}>|null
 */
function villages_waiting_way(): ?array {
	global $session;
	if (empty($session['user']['alive'])) return null;
	$fight = villages_waiting_fight();
	if ($fight === null || $fight['link'] === '') return null;
	if ($fight['type'] === 'travel') {
		try { \Resurrection\Game\ForestCombatState::read($session['user']['badguy'], 'travel'); }
		catch (Throwable $error) { return null; }
	}
	return [['Return to the fight', $fight['link']], ['V?Return to ' . (string)($session['user']['location'] ?? ''), 'village.php']];
}

/**
 * The script of the page a waiting game fight belongs to ('train.php' for the master's fight), or an empty string when none
 * waits or it is not one of the game's own. A village that hides that page from the player must not hide it from this fight.
 */
function villages_fight_owner_page(): string {
	$fight = villages_waiting_fight();
	return $fight !== null && $fight['type'] !== 'travel' ? $fight['page'] : '';
}

/** Why a name cannot be a village's, or an empty string when it can. A registered village's name (its module's) is one no other village can have, whether or not its module is on. */
function villages_name_error(string $name, int $exceptid = 0): string {
	$error = villages_name_form_error($name);
	if ($error !== '') return $error;
	$lower = mb_strtolower($name);
	foreach (villages_rows() as $id => $row) {
		if ($id !== $exceptid && mb_strtolower((string)$row['name']) === $lower) return villages_is_registered_row($row) ? 'A module already makes a village by that name.' : 'Another village has that name.';
	}
	return '';
}

/** The blocks of a village: list of [kind, target, visitors]. @return list<array{0: string, 1: string, 2: int}> */
function villages_blocks(int $villageid): array {
	$out = [];
	foreach (db_query('SELECT kind,target,visitors FROM ' . db_prefix('villages_block') . ' WHERE villageid=? ORDER BY kind,target', true, [$villageid]) as $row) {
		$out[] = [(string)$row['kind'], (string)$row['target'], (int)$row['visitors']];
	}
	return $out;
}

/** Gives a village the blocks a new one starts with. @param list<array{0: string, 1: string, 2: int}> $blocks */
function villages_put_blocks(int $villageid, array $blocks): void {
	foreach ($blocks as [$kind, $target, $visitors]) {
		db_query('INSERT IGNORE INTO ' . db_prefix('villages_block') . ' (villageid,kind,target,visitors) VALUES (?,?,?,?)', true, [$villageid, $kind, $target, $visitors]);
	}
}

/**
 * What a texts topic may hold: false for one that is not a topic, else the cleaned text (colour codes allowed, no
 * markup; the headings and the word for speaking may not hold a %).
 */
function villages_clean_text(string $topic, string $body): string|false {
	if (!isset(VILLAGES_TEXT_TOPICS[$topic])) return false;
	$body = trim(str_replace(["\r\n", "\r"], "\n", $body));
	if ($topic === 'text' || $topic === 'talk') return mb_substr($body, 0, 4000);
	$body = mb_substr(str_replace("\n", ' ', $body), 0, $topic === 'clock' ? 400 : 60);
	if ($topic !== 'clock') $body = str_replace('%', '', $body);
	return $body;
}

/** The stored texts of a village, topic => body. @return array<string, string> */
function villages_texts(int $villageid): array {
	$out = [];
	foreach (db_query('SELECT topic,body FROM ' . db_prefix('villages_text') . ' WHERE villageid=?', true, [$villageid]) as $row) {
		$out[(string)$row['topic']] = (string)$row['body'];
	}
	return $out;
}

/**
 * The road monsters (maintenance task 150, issue #174). An ambush on a road draws a monster of the player's level from
 * the module's `villages_monsters` table, one list for every road, and only falls back to the forest's creatures of that
 * level, and then to a double of the player, when the level has none. The monsters that come with the module are listed in
 * modules/villages/roster.php, and staff add, change, switch off and delete them in the Village Editor.
 *
 * The levels a road monster may have: the player levels of the game, 1 to 15.
 */
const VILLAGES_MONSTER_MAX_LEVEL = 15;

/**
 * The gold, experience, health, attack and defense of the game's own forest creatures at each level (the seeded creatures of
 * lib/installer/installer_sqlstatements.php all share them within a level), the stats a bundled road monster has and the
 * ones the editor offers when staff leave a number empty. Level => [gold, experience, health, attack, defense].
 */
const VILLAGES_MONSTER_STATS = [
	1 => [36, 14, 10, 1, 1], 2 => [97, 24, 21, 3, 3], 3 => [148, 34, 32, 5, 4], 4 => [162, 45, 43, 7, 6], 5 => [198, 55, 53, 9, 7],
	6 => [234, 66, 64, 11, 8], 7 => [268, 77, 74, 13, 10], 8 => [302, 89, 84, 15, 11], 9 => [336, 101, 94, 17, 13],
	10 => [369, 114, 105, 19, 14], 11 => [402, 127, 115, 21, 15], 12 => [435, 141, 125, 23, 17], 13 => [467, 156, 135, 25, 18],
	14 => [499, 172, 145, 27, 20], 15 => [531, 189, 155, 29, 21],
];

/**
 * A road monster's foe carries an ID no creature of the game has (this base plus the monster's own number) and this mark in
 * its `createdby`, which is how the `creatureportrait` hook knows the foe is one of the module's, as the Twin Rats'
 * foe is known (maintenance task 138, issue #212). The game's portrait for a foe is looked up by that ID first, so the
 * base keeps it out of the way of every seeded creature.
 */
const VILLAGES_MONSTER_ID_BASE = 2000000000;
const VILLAGES_MONSTER_MARK = 'villages-road';
/** Where the monsters' pictures are: assets/villages/monsters/<slug>.webp. */
const VILLAGES_MONSTER_PICTURES = 'assets/villages/monsters/';
/** The kinds of picture staff upload (maintenance task 153, issue #223): assets/uploads/<kind>/<number>.webp, by the monster's or the village's number. */
const VILLAGES_UPLOAD_MONSTER = 'villages-monster';
const VILLAGES_UPLOAD_VILLAGE = 'villages-village';

/** Whether the module's table of road monsters is there (an upgrade makes it with the module's new version). */
function villages_monsters_ready(): bool {
	return db_table_exists(db_prefix('villages_monsters'));
}

/**
 * A random road monster that is on, for this level, or null when the level has none (or the table is not made yet): the
 * ambush then falls back to the forest. A monster staff deleted is not drawn, nor one that is switched off.
 * @return array<string, mixed>|null
 */
function villages_monster_draw(int $level): ?array {
	if (!villages_monsters_ready()) return null;
	$rows = db_query('SELECT * FROM ' . db_prefix('villages_monsters') . ' WHERE creaturelevel=? AND active=1 AND deleted=0 ORDER BY RAND() LIMIT 1', true, [$level]);
	return $rows === [] ? null : $rows[0];
}

/**
 * The foe a road monster makes: the keys of a creatures row (the game's fight state takes no others), under the monster's own
 * ID and the module's mark. A line the monster has none of is left out, as a creature with none has it, and the game says
 * its own words. The ambush buffs the foe for the player's dragon kills afterwards, as it does a forest creature.
 * @param array<string, mixed> $row a villages_monsters row
 * @return array<string, mixed>
 */
function villages_monster_foe(array $row): array {
	$foe = [
		'creatureid' => VILLAGES_MONSTER_ID_BASE + (int)$row['monsterid'],
		'creaturename' => (string)$row['creaturename'], 'creaturelevel' => (int)$row['creaturelevel'], 'creatureweapon' => (string)$row['creatureweapon'],
		'creaturegold' => (int)$row['creaturegold'], 'creatureexp' => (int)$row['creatureexp'], 'creaturehealth' => (int)$row['creaturehealth'],
		'creatureattack' => (int)$row['creatureattack'], 'creaturedefense' => (int)$row['creaturedefense'],
		'createdby' => VILLAGES_MONSTER_MARK, 'forest' => 0, 'graveyard' => 0,
	];
	foreach (['creaturelose', 'creaturewin'] as $line) {
		if ((string)$row[$line] !== '') $foe[$line] = (string)$row[$line];
	}
	return $foe;
}

/**
 * The monster a stored foe was made from, or null for a foe that is not one of the module's or whose monster staff removed.
 * @param array<array-key, mixed> $foe
 * @return array<string, mixed>|null
 */
function villages_monster_of_foe(array $foe): ?array {
	if (($foe['createdby'] ?? null) !== VILLAGES_MONSTER_MARK || !villages_monsters_ready()) return null;
	$id = $foe['creatureid'] ?? null;
	if (!is_int($id) && !(is_string($id) && preg_match('/\A[0-9]{1,10}\z/', $id) === 1)) return null;
	$monsterid = (int)$id - VILLAGES_MONSTER_ID_BASE;
	if ($monsterid < 1) return null;
	$rows = db_query('SELECT * FROM ' . db_prefix('villages_monsters') . ' WHERE monsterid=?', true, [$monsterid]);
	return $rows === [] ? null : $rows[0];
}

/**
 * The path of a monster's picture, for the game's `creatureportrait` hook: the picture staff uploaded for it
 * (assets/uploads/villages-monster/<monsterid>.webp, maintenance task 153) when there is one, else its slug's file in the module's
 * folder, or null for a monster staff added, which has no slug. The game itself checks that the file is there and is a picture, and
 * shows the creature type's fallback when it is not.
 * @param array<string, mixed> $row
 */
function villages_monster_picture(array $row): ?string {
	$uploaded = \Resurrection\Ui\UploadedImage::find(VILLAGES_UPLOAD_MONSTER, $row['monsterid'] ?? null);
	if ($uploaded !== null) return $uploaded['path'];
	$slug = (string)($row['slug'] ?? '');
	return preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) === 1 ? VILLAGES_MONSTER_PICTURES . $slug . '.webp' : null;
}

/**
 * The path of the banner staff uploaded for a village (assets/uploads/villages-village/<villageid>.webp, maintenance task 153,
 * issue #223), or null when it has none. The village page's `scene` hook gives it to the game, which checks it again.
 */
function villages_village_banner(int $villageid): ?string {
	return \Resurrection\Ui\UploadedImage::find(VILLAGES_UPLOAD_VILLAGE, $villageid)['path'] ?? null;
}
