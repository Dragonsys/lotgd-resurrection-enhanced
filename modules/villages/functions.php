<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The villages module's helpers (maintenance task 118, issue #173). Other modules may call the four named in
 * docs/MODULE-AUTHOR-GUIDE.md: villages_id(), villages_name(), villages_home() and villages_pref().
 *
 * The four bundled race villages are stored too (maintenance task 122, issue #183), each keyed by its race module in the
 * row's `module` column: the race module still makes the place (its validlocation, moderate, travel and village text
 * hooks), and the row holds what staff set in the Village Editor for it.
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

/**
 * The bundled race villages, in the order their rows are made: the race module => [the race, the place the race module
 * keeps open in its own village]. The race's name is also the commentary section's ('village-Human'). The village's name is
 * the race module's `villagename` setting, never the stored name. The place a race module keeps open is left out of the
 * village's default blocks, so the stored blocks are the one rule (the race modules used to unblock it themselves).
 */
const VILLAGES_RACES = [
	'racedwarf' => ['Dwarf', 'mercenarycamp.php'],
	'raceelf' => ['Elf', ''],
	'racehuman' => ['Human', 'stables.php'],
	'racetroll' => ['Troll', ''],
];

/**
 * What a new village hides, for a race village without the place its race module keeps open.
 * @return list<array{0: string, 1: string, 2: int}>
 */
function villages_default_blocks(string $module = ''): array {
	$own = VILLAGES_RACES[$module][1] ?? '';
	return array_values(array_filter(VILLAGES_DEFAULT_BLOCKS, static fn (array $block): bool => $own === '' || $block[1] !== $own));
}

/** What the main village hides from visitors. */
const VILLAGES_CAPITAL_BLOCKS = [
	['nav', 'forest.php', 1], ['nav', 'train.php', 1], ['nav', 'weapons.php', 1], ['nav', 'armor.php', 1],
];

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

/** The race module's own name for its village: its setting, or the module's default while none is stored (an empty string when it has neither). */
function villages_race_setting_name(string $module): string {
	return trim((string)get_module_setting('villagename', $module));
}

/** Whether a stored row is a race module's village. @param array<string, mixed> $row */
function villages_is_race(array $row): bool {
	return (string)($row['module'] ?? '') !== '';
}

/** Whether a stored row is a race village whose race module is active: the only race villages the editor and the roads offer. @param array<string, mixed> $row */
function villages_race_on(array $row): bool {
	return villages_is_race($row) && (bool)is_module_active((string)$row['module']);
}

/** The commentary section a race module gives its village, or an empty string for a module that is not a race. */
function villages_race_section(string $module): string {
	return isset(VILLAGES_RACES[$module]) ? 'village-' . VILLAGES_RACES[$module][0] : '';
}

/** The race module whose village has this name (by its setting), or an empty string. */
function villages_race_module_for(string $name): string {
	foreach (array_keys(VILLAGES_RACES) as $module) {
		if (villages_race_setting_name($module) === $name) return $module;
	}
	return '';
}

/**
 * Every village the module stores, the main village first, then by sort order and name. A race village is stored too, with
 * its race module's name in `module` (an empty string for the others); whether its race module is on is villages_race_on().
 * @return array<int, array<string, mixed>> keyed by village ID
 */
function villages_rows(): array {
	$rows = db_query('SELECT villageid,name,capital,active,author,chat,travel,sort,module FROM ' . db_prefix('villages_list') . ' ORDER BY capital DESC, sort, name', true);
	$byid = [];
	$capital = villages_capital_name();
	foreach ($rows as $row) {
		$row['module'] = (string)($row['module'] ?? '');
		// The main village is named by the game setting alone; a stored name that fell behind it (a rename that bypassed the settings page) is not used.
		if ((int)$row['capital'] === 1) $row['name'] = $capital;
		// A race village is named by its race module's setting alone, in the same way.
		elseif ($row['module'] !== '' && villages_race_setting_name($row['module']) !== '') $row['name'] = villages_race_setting_name($row['module']);
		$byid[(int)$row['villageid']] = $row;
	}
	return $byid;
}

/** The ID of the stored village with this exact name (a race village's too), 0 when none is. */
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
 * Every place the game accepts as a location, name => commentary section: the main village, the stored villages that
 * are on (this module's own answer to the validlocation hook) and the places other modules add (the race villages).
 * @return array<string, string>
 */
function villages_places(): array {
	$places = modulehook('validlocation', [villages_capital_name() => 'village']);
	return is_array($places) ? array_map('strval', $places) : [villages_capital_name() => 'village'];
}

/**
 * The places other modules add, name => section: every valid place that is neither the main village nor a stored row (the
 * race villages are stored; what is left is a place a third-party module makes).
 * @return array<string, string>
 */
function villages_race_places(): array {
	$own = [villages_capital_name() => true];
	foreach (villages_rows() as $row) { $own[(string)$row['name']] = true; }
	$races = [];
	foreach (villages_places() as $name => $section) {
		if (!isset($own[(string)$name])) $races[(string)$name] = $section;
	}
	return $races;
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

/** The commentary section of the village a player is in: the main village's own, or village-v and the stored ID. */
function villages_section(string $name): string {
	$row = villages_row_by_name($name);
	if ($row === null || (int)$row['capital'] === 1) return 'village';
	return villages_is_race($row) ? villages_race_section((string)$row['module']) : 'village-v' . (int)$row['villageid'];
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
		// A race village's usual road (1) is the one the race modules always offered: safe to and from the main village, dangerous between two others.
		if (!(villages_is_race($row) && $travel === 1)) return $travel === 2 ? 1 : 0;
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

/** Why a name cannot be a village's, or an empty string when it can. */
function villages_name_error(string $name, int $exceptid = 0): string {
	if ($name === '') return 'The name is empty.';
	if (mb_strlen($name) > 25) return 'The name is longer than 25 characters.';
	if ($name !== trim($name)) return 'The name begins or ends with a space.';
	if (str_contains($name, '`')) return 'The name has a colour code in it.';
	if (preg_match('/[\x00-\x1f\x7f<>%]/', $name) === 1) return 'The name has a character a village cannot have: a control character, <, > or %.';
	$lower = mb_strtolower($name);
	if ($lower === mb_strtolower(villages_capital_name())) return 'That is the main village\'s name.';
	if ($lower === mb_strtolower((string)getsetting('innname', LOCATION_INN))) return 'That is the inn\'s name.';
	foreach (villages_rows() as $id => $row) {
		if ($id !== $exceptid && mb_strtolower((string)$row['name']) === $lower) return villages_is_race($row) ? 'A race already has a village by that name.' : 'Another village has that name.';
	}
	foreach (villages_race_places() as $place => $section) {
		if (mb_strtolower($place) === $lower) return 'A race already has a village by that name.';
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
