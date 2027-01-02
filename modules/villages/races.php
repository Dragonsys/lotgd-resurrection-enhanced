<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The races and the villages (maintenance task 174, issue #281). The game's race helper (lib/race_helper.php) and its race
 * page name no village module any more: this module reads each race module's spec (`village`, `register`, `villagetext`,
 * `gold`), registers the race's village as a place of its own, keeps the players of the race at home, adds the race's lines
 * to its village page, and brings the village of the game's own race, Human: Romar, and Bertold's Bestiary. The race
 * modules' villages keep the rows they had, keyed by the race module; Human's row is keyed by this module, `villages`.
 *
 * Original texts by Eric Stevens, from his race modules, and Human's from his module `racehuman`. Rewritten on the shared
 * race helper by Eric Baugh. Their translations keep the namespace of the module each text came from (`module-racehuman`
 * for Romar's and Bertold's), so translations carry on.
 */

/** The key of Human's village in the village list's `module` column: this module registers the village of the race the game provides. */
const VILLAGES_HUMAN_MODULE = 'villages';

/**
 * What the spec of the game's own race would have said about its village, the way a race module's spec says it
 * (lib/race_helper.php): the village and its texts, the page's extra lines and the stables' name. The race's own part (the
 * fights and the mine) is the game's, lib/race_human.php.
 * @return array<string, mixed>
 */
function villages_human_spec(): array {
	return array(
		"name"=>RESURRECTION_RACE_FALLBACK,
		"village"=>array("label"=>"Name for the human village", "default"=>"Romar"),
		// Maintenance task 107 (issue #71): the mounts the village's stables sold go to every stables, as the Dwarf module's
		// companions go to every camp. A mount stored at a village that is no place any more was available nowhere.
		"relocate"=>array("mounts"),
		"register"=>array(
			"texts"=>array(
				"title"=>array("%s, City of Men", RESURRECTION_RACE_CITY),
				"text"=>array("`7You are standing in the heart of %s.  Though called a city, this stronghold of humans is little more than a fortified village.  The city's low defensive walls are surrounded by rolling plains which gradually turn into thick forest in the distance.  Some residents are engaged in conversation around the well in the village square.`n", RESURRECTION_RACE_CITY),
				"clock"=>"`n`7The great sundial at the heart of the city reads `&%s`7.`n",
				"sayline"=>"says",
				"talk"=>"`n`&Nearby some villagers talk:`n",
				"gatenav"=>"Village Gates",
			),
			"open"=>array("stables.php"),
		),
		"villagetext"=>array(
			"calendar"=>"`n`7A smaller contraption next to it reads `&%s`7, `&%s %s %s`7.`n",
			"newest"=>array(
				"self"=>"`n`7As you wander your new home, you feel your jaw dropping at the wonders around you.",
				"other"=>"`n`7Wandering the village, jaw agape, is `&%s`7.",
			),
			"extras"=>array("stablename"=>"Bertold's Bestiary"),
		),
	);
}

/**
 * The villages the races bring, by the module whose registration holds each: the game's own race (registered by this
 * module, in the translation namespace of the module it was) and every race module that has a valid spec with a village.
 * Only the active race modules, or with $all every installed one, on or off. A race module is one that holds a `chooserace`
 * hook. Each entry is `race`, `city` (the village's name now), `schema` (the namespace of its texts) and `spec`.
 * @return array<string, array{race: string, city: string, schema: string, spec: array<string, mixed>}>
 */
function villages_race_entries(bool $all = false): array {
	require_once __DIR__ . '/../../lib/race_helper.php';
	require_once __DIR__ . '/../../lib/race_human.php';
	$entries = array();
	$spec = villages_human_spec();
	$entries[VILLAGES_HUMAN_MODULE] = array(
		'race'=>RESURRECTION_RACE_FALLBACK,
		'city'=>trim((string)get_module_setting('villagename', VILLAGES_HUMAN_MODULE)),
		'schema'=>RESURRECTION_HUMAN_SCHEMA,
		'spec'=>$spec,
	);
	$rows = db_query('SELECT DISTINCT m.modulename FROM ' . db_prefix('modules') . ' m JOIN ' . db_prefix('module_hooks') . " h ON h.modulename=m.modulename AND h.location='chooserace'"
		. ($all ? '' : ' WHERE m.active=1') . ' ORDER BY m.modulename', true);
	foreach (is_array($rows) ? $rows : array() as $row) {
		$module = (string)$row['modulename'];
		if (preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,39}\z/', $module) !== 1 || !is_file(__DIR__ . '/../' . $module . '.php')) continue;
		require_once __DIR__ . '/../' . $module . '.php';
		$spec = resurrection_race_spec($module);
		if ($spec === null || !isset($spec['village']) || $spec['name'] === RESURRECTION_RACE_FALLBACK) continue;
		$entries[$module] = array(
			'race'=>(string)$spec['name'],
			'city'=>trim((string)get_module_setting('villagename', $module)),
			'schema'=>'module-' . $module,
			'spec'=>$spec,
		);
	}
	return $entries;
}

/**
 * The villages-register answer for the races: each village of villages_race_entries() is registered under its module, with the
 * description the race helper used to make (the village's name, the section village-<Race>, the spec's register texts with the
 * village's name in them). The game's own race's village is registered under this module, with its own translation namespace.
 * @param array<mixed> $args the hook's arguments
 * @return array<mixed>
 */
function villages_race_register(array $args, bool $all = false): array {
	require_once __DIR__ . '/functions.php';
	foreach (villages_race_entries($all) as $module => $entry) {
		$register = $entry['spec']['register'] ?? array();
		if (isset($register['texts']) && is_array($register['texts'])) {
			$register['texts'] = array_map(static fn ($text) => resurrection_race_city_in($text, $entry['city']), $register['texts']);
		}
		$description = array_merge(array('name'=>$entry['city'], 'section'=>'village-' . $entry['race']), $register);
		if ($entry['schema'] !== 'module-' . $module) $description['schema'] = $entry['schema'];
		$args = villages_register($args, $module, $description);
	}
	return $args;
}

/** The race a registered village belongs to (the row's module, for the villages_may_settle() rule), while its module is on, or null for a village no race brings. */
function villages_race_of_module(string $module): ?string {
	$entries = villages_race_entries();
	return isset($entries[$module]) ? $entries[$module]['race'] : null;
}

/** The village of a race, as villages_race_entries() gives it for the modules that are on, or null. @return array{race: string, city: string, schema: string, spec: array<string, mixed>}|null */
function villages_race_entry_of(string $race): ?array {
	if ($race === '') return null;
	foreach (villages_race_entries() as $entry) {
		if ($entry['race'] === $race) return $entry;
	}
	return null;
}

/**
 * Whether a race's village may be set as a player's home now: no home is stored, or the stored one is the village of another
 * race (a village a module registers). A home the player chose (maintenance task 147, issue #210) in the main village or in a
 * village staff added is kept. A race village stays for its own race, so a character who becomes another race after a dragon
 * kill moves to the new race's village. Until maintenance task 147 the race's checks set the village as home on every new
 * day, village page and forest fight, whatever the stored home was.
 */
function villages_race_home_is_open(string $city): bool {
	$home = (string)get_module_pref('homecity', 'villages');
	if ($home === '') return true;
	if ($home === $city) return false;
	require_once __DIR__ . '/functions.php';
	foreach (villages_rows() as $row) {
		if (villages_is_registered_row($row) && (string)$row['name'] === $home) return true;
	}
	return false;
}

/**
 * Gives a player of a race that has a village that village as home when their home is open (see villages_race_home_is_open()).
 * With $gold only a race whose spec has a gold factor does (the dwarves', which checked on every forest fight).
 */
function villages_race_checkcity(bool $gold = false): void {
	global $session;
	if (empty($session['user']['acctid'])) return;
	$entry = villages_race_entry_of((string)($session['user']['race'] ?? ''));
	if ($entry === null || $entry['city'] === '' || ($gold && !isset($entry['spec']['gold']))) return;
	if (villages_race_home_is_open($entry['city'])) set_module_pref('homecity', $entry['city'], 'villages');
}

/**
 * A player has just become a race (the game's `race-chosen` hook, after the race's story): a new character is the newest
 * wanderer of the race's village, the village is their home when their home is open, and a character of age 0 begins there.
 */
function villages_race_chosen(string $race): void {
	global $session;
	if (empty($session['user']['acctid'])) return;
	$entry = villages_race_entry_of($race);
	if ($entry === null || $entry['city'] === '') return;
	$city = $entry['city'];
	if ($session['user']['dragonkills'] == 0 && $session['user']['age'] == 0) {
		// new farmthing, set them to wandering around this city.
		set_module_setting("newest-$city", $session['user']['acctid'], 'villages');
	}
	if (villages_race_home_is_open($city)) set_module_pref('homecity', $city, 'villages');
	if ($session['user']['age'] == 0) $session['user']['location'] = $city;
}

/**
 * The race's lines on its village's page: the calendar (only while the calendar module is on), the newest wanderer and the
 * race's extra texts, in the village the player is in. The player's own race has its village as home first.
 * @param array<mixed> $args the villagetext hook's arguments
 * @return array<mixed>
 */
function villages_race_villagetext(array $args): array {
	global $session;
	villages_race_checkcity();
	foreach (villages_race_entries() as $entry) {
		$city = $entry['city'];
		if ($city === '' || ($session['user']['location'] ?? '') != $city) continue;
		$text = $entry['spec']['villagetext'] ?? array();
		$schema = $entry['schema'];
		if (isset($text['calendar']) && is_module_active('calendar')) {
			$args['calendar'] = $text['calendar'];
			$args['schemas']['calendar'] = $schema;
		}
		if (isset($text['newest'])) {
			$new = get_module_setting("newest-$city", 'villages');
			if ($new != 0) {
				// Bound: 1.1.2 pasted the stored setting in quoted.
				$sql = 'SELECT name FROM ' . db_prefix('accounts') . ' WHERE acctid=?';
				$result = db_query_cached($sql, "newest-$city", 900, [(int)$new]);
				$row = db_fetch_assoc($result);
				// Maintenance task 107: the newest player's account may be gone, and nobody is named then (1.1.2 read the
				// name of a row that is not there, which stopped the village's page).
				$args['newestplayer'] = $row ? $row['name'] : '';
				$args['newestid'] = $row ? $new : '';
			} else {
				// Nobody yet: the stored 0 is no name (maintenance task 107; PHP 8 takes 0 for more than "", so the page told
				// every visitor that "0" was wandering the village).
				$args['newestplayer'] = '';
				$args['newestid'] = '';
			}
			$args['newest'] = $new == $session['user']['acctid'] ? $text['newest']['self'] : $text['newest']['other'];
			$args['schemas']['newest'] = $schema;
		}
		foreach ($text['extras'] ?? array() as $key => $value) {
			$args[$key] = $value;
			$args['schemas'][$key] = $schema;
		}
	}
	return $args;
}

/** Bertold's Bestiary: the stables' texts in the human village (its schema is the text's own, `module-racehuman`). @param array<mixed> $args @return array<mixed> */
function villages_human_stabletext(array $args): array {
	global $session;
	$city = trim((string)get_module_setting('villagename', VILLAGES_HUMAN_MODULE));
	if ($city === '' || ($session['user']['location'] ?? '') != $city) return $args;
	$schema = RESURRECTION_HUMAN_SCHEMA;
	$args['title'] = "Bertold's Bestiary";
	$args['schemas']['title'] = $schema;
	$args['desc'] = array(
		"`6Just outside the outskirts of the village, a training area and riding range has been set up.",
		"Many people from all across the land mingle as Bertold, a strapping man with a wind-weathered face, extols the virtues of each of the creatures in his care.",
		array("As you approach, Bertold smiles broadly, \"`^Ahh! how can I help you today, my %s?`6\" he asks in a booming voice.", translate_inline($session['user']['sex']?'lass':'lad', 'stables'))
	);
	$args['schemas']['desc'] = $schema;
	$args['lad']="friend";
	$args['schemas']['lad'] = $schema;
	$args['lass']="friend";
	$args['schemas']['lass'] = $schema;
	$args['nosuchbeast']="`6\"`^I'm sorry, I don't stock any such animal.`6\", Bertold say apologetically.";
	$args['schemas']['nosuchbeast'] = $schema;
	$args['finebeast']=array(
		"`6\"`^Yes, yes, that's one of my finest beasts!`6\" says Bertold.`n`n",
		"`6\"`^Not even Merick has a finer specimen than this!`6\" Bertold boasts.`n`n",
		"`6\"`^Doesn't this one have fine musculature?`6\" he asks.`n`n",
		"`6\"`^You'll not find a better trained creature in all the land!`6\" exclaims Bertold.`n`n",
		"`6\"`^And a bargain this one'd be at twice the price!`6\" booms Bertold.`n`n",
		);
	$args['schemas']['finebeast'] = $schema;
	$args['toolittle']="`6Bertold looks over the gold and gems you offer and turns up his nose, \"`^Obviously you misheard my price.  This %s will cost you `&%s `^gold  and `%%s`^ gems and not a penny less.`6\"";
	$args['schemas']['toolittle'] = $schema;
	$args['replacemount']="`6Patting %s`6 on the rump, you hand the reins as well as the money for your new creature, and Bertold hands you the reins of a `&%s`6.";
	$args['schemas']['replacemount'] = $schema;
	$args['newmount']="`6You hand over the money for your new creature, and Bertold hands you the reins of a new `&%s`6.";
	$args['schemas']['newmount'] = $schema;
	$args['nofeed']="`6\"`^I'm terribly sorry %s, but I don't stock feed here.  I'm not a common stable after all!  Perhaps you should look elsewhere to feed your creature.`6\"";
	$args['schemas']['nofeed'] = $schema;
	$args['nothungry']="`&%s`6 picks briefly at the food and then ignores it.  Bertold, being honest, shakes his head and hands you back your gold.";
	$args['schemas']['nothungry'] = $schema;
	$args['halfhungry']="`&%s`6 dives into the provided food and gets through about half of it before stopping.  \"`^Well, %s wasn't as hungry as you thought.`6\" says Bertold as he hands you back all but %s gold.";
	$args['schemas']['halfhungry'] = $schema;
	$args['hungry']="`6%s`6 seems to inhale the food provided.  %s`6, the greedy creature that it is, then goes snuffling at Bertold's pockets for more food.`nBertold shakes his head in amusement and collects `&%s`6 gold from you.";
	$args['schemas']['hungry'] = $schema;
	$args['mountfull']="`n`6\"`^Well, %s, your %s`^ is full up now.  Come back tomorrow if it hungers again, and I'll be happy to sell you more.`6\" says Bertold with a genial smile.";
	$args['schemas']['mountfull'] = $schema;
	$args['nofeedgold']="`6\"`^I'm sorry, but that is just not enough money to pay for food here.`6\"  Bertold turns his back on you, and you lead %s away to find other places for feeding.";
	$args['schemas']['nofeedgold'] = $schema;
	$args['confirmsale']="`n`n`6Bertold eyes your mount up and down, checking it over carefully.  \"`^Are you quite sure you wish to part with this creature?`6\"";
	$args['schemas']['confirmsale'] = $schema;
	$args['mountsold']="`6With but a single tear, you hand over the reins to your %s`6 to Bertold's stableboy.  The tear dries quickly, and the %s in hand helps you quickly overcome your sorrow.";
	$args['schemas']['mountsold'] = $schema;
	$args['offer']="`n`n`6Bertold strokes your creature's flank and offers you `&%s`6 gold and `%%s`6 gems for %s`6.";
	$args['schemas']['offer'] = $schema;
	return $args;
}
