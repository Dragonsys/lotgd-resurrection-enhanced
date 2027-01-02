<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The module's five tables and its hooks. It is safe to run again: a table that is there is kept, the main village's row
 * is made once, the road monsters that come with the module are stored if they are missing, and the hooks are registered
 * under the module's name each time. The rows of the villages other modules
 * register are made here by villages_ensure_races() (every installed module, on or off, that answers the module's
 * villages-register hook), and by villages_registered() (functions.php) whenever an active module answers it.
 */

/** The module's tables, in the order they are made. Each is plain DDL with no value in it. @return list<string> */
function villages_table_definitions(): array {
	return [
		'CREATE TABLE IF NOT EXISTS ' . db_prefix('villages_list') . ' (
			villageid int(11) unsigned NOT NULL auto_increment,
			name varchar(25) NOT NULL default \'\',
			capital tinyint(1) unsigned NOT NULL default \'0\',
			active tinyint(1) unsigned NOT NULL default \'1\',
			author varchar(60) NOT NULL default \'\',
			chat tinyint(1) unsigned NOT NULL default \'1\',
			travel tinyint(1) unsigned NOT NULL default \'1\',
			sort int(11) NOT NULL default \'0\',
			module varchar(40) default NULL,
			settle tinyint(1) unsigned NOT NULL default \'0\',
			PRIMARY KEY (villageid),
			UNIQUE KEY name (name),
			UNIQUE KEY module (module)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
		'CREATE TABLE IF NOT EXISTS ' . db_prefix('villages_text') . ' (
			villageid int(11) unsigned NOT NULL default \'0\',
			topic varchar(20) NOT NULL default \'\',
			body text NOT NULL,
			PRIMARY KEY (villageid,topic)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
		'CREATE TABLE IF NOT EXISTS ' . db_prefix('villages_block') . ' (
			villageid int(11) unsigned NOT NULL default \'0\',
			kind varchar(10) NOT NULL default \'nav\',
			target varchar(100) NOT NULL default \'\',
			visitors tinyint(1) unsigned NOT NULL default \'0\',
			PRIMARY KEY (villageid,kind,target)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
		'CREATE TABLE IF NOT EXISTS ' . db_prefix('villages_route') . ' (
			fromid int(11) unsigned NOT NULL default \'0\',
			toid int(11) unsigned NOT NULL default \'0\',
			PRIMARY KEY (fromid,toid)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
		// The road monsters (maintenance task 150, issue #174). The columns that make the foe are named as the creatures
		// table names them. `slug` is the key of a monster that comes with the module (NULL for one staff added) and the name of
		// its picture; `deleted` marks a bundled monster staff deleted, so the install does not bring it back.
		'CREATE TABLE IF NOT EXISTS ' . db_prefix('villages_monsters') . ' (
			monsterid int(11) unsigned NOT NULL auto_increment,
			slug varchar(40) default NULL,
			creaturename varchar(50) NOT NULL default \'\',
			creaturelevel int(11) unsigned NOT NULL default \'1\',
			creatureweapon varchar(50) NOT NULL default \'\',
			creaturelose varchar(120) NOT NULL default \'\',
			creaturewin varchar(120) NOT NULL default \'\',
			creaturegold int(11) unsigned NOT NULL default \'0\',
			creatureexp int(11) unsigned NOT NULL default \'0\',
			creaturehealth int(11) unsigned NOT NULL default \'1\',
			creatureattack int(11) unsigned NOT NULL default \'0\',
			creaturedefense int(11) unsigned NOT NULL default \'0\',
			type varchar(10) NOT NULL default \'humanoid\',
			active tinyint(1) unsigned NOT NULL default \'1\',
			deleted tinyint(1) unsigned NOT NULL default \'0\',
			PRIMARY KEY (monsterid),
			UNIQUE KEY slug (slug),
			KEY creaturelevel (creaturelevel)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
	];
}

/** Makes the tables that are not there. The upgrade step 0020 and the install both call it. */
function villages_make_tables(): void {
	foreach (villages_table_definitions() as $sql) { db_query($sql); }
}

/**
 * Stores the road monsters that come with the module (maintenance task 150, issue #174), each by its slug and only if
 * no row has that slug yet. A monster that is there is never touched, so what staff changed stays changed, and one staff
 * deleted stays a row marked `deleted` (the delete of a bundled monster), so it is not stored again. The stats are those of
 * the game's forest creatures of the monster's level. It is safe to run again, and the install runs it every time.
 */
function villages_seed_monsters(): void {
	require_once 'modules/villages/functions.php';
	$roster = require 'modules/villages/roster.php';
	// Only the missing ones are tried, so a rerun leaves the table's counter alone (an INSERT IGNORE of a row that is there still uses a number).
	$have = array_column(db_query('SELECT slug FROM ' . db_prefix('villages_monsters') . ' WHERE slug IS NOT NULL'), 'slug');
	foreach ($roster as [$slug, $level, $name, $weapon, $type, $lose, $win]) {
		if (in_array($slug, $have, true)) continue;
		[$gold, $exp, $health, $attack, $defense] = VILLAGES_MONSTER_STATS[$level];
		db_query('INSERT IGNORE INTO ' . db_prefix('villages_monsters')
			. ' (slug,creaturename,creaturelevel,creatureweapon,creaturelose,creaturewin,creaturegold,creatureexp,creaturehealth,creatureattack,creaturedefense,type,active,deleted)'
			. ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,0)', true, [$slug, $name, $level, $weapon, $lose, $win, $gold, $exp, $health, $attack, $defense, $type]);
	}
}

/**
 * Puts a village list made before the race villages were stored right (maintenance task 122, issue #183): the `module`
 * column that names a race village's race module, and its unique index. Each change is checked for first, so a rerun
 * changes nothing. The definition matches villages_table_definitions() (the columns in their order, then the index).
 *
 * It also adds the `settle` column (maintenance task 147, issue #210): whether players may choose a village staff added as
 * their home. It is off for every village there is, so an upgraded game changes nothing until staff switch it on.
 */
function villages_upgrade_tables(): void {
	if (!in_array('module', array_column(db_query('SHOW COLUMNS FROM ' . db_prefix('villages_list')), 'Field'), true)) {
		db_query('ALTER TABLE ' . db_prefix('villages_list') . ' ADD COLUMN module varchar(40) default NULL AFTER sort');
	}
	if (!in_array('settle', array_column(db_query('SHOW COLUMNS FROM ' . db_prefix('villages_list')), 'Field'), true)) {
		db_query('ALTER TABLE ' . db_prefix('villages_list') . ' ADD COLUMN settle tinyint(1) unsigned NOT NULL default \'0\' AFTER module');
	}
	if (!in_array('module', array_column(db_query('SHOW INDEX FROM ' . db_prefix('villages_list')), 'Key_name'), true)) {
		db_query('ALTER TABLE ' . db_prefix('villages_list') . ' ADD UNIQUE KEY module (module)');
	}
}

/**
 * The rows of the villages the installed modules register (maintenance task 141, issue #214): one for each module, on or
 * off, that holds a `villages-register` hook in `module_hooks`, and (maintenance task 174, issue #281) one for the game's own
 * race, Human, and for each installed race module that has a village, on or off, which this module registers itself from the
 * race's spec (modules/villages/races.php). A third-party module that registers a village gets its row the same way. The
 * function keeps the name it had in task 122, when it made the race villages alone, because the released upgrade step 0022
 * calls it by that name.
 *
 * A module is asked by calling the function its hook row names, so a module that is switched off is asked too (the hook
 * runner would skip it). The answers go through the same cleaning, ordering and row rules as villages_registered(), in
 * villages_sync_registered(): the first module by name keeps a name, a row is made once with the default blocks less what
 * the module keeps open, an existing row keeps what staff set and follows a rename, and a village that staff added under the
 * name is taken over. The answer that villages_registered() keeps for the request is left alone, so a village of a module
 * that is off has its row but is still not a place, has no road and is not in the editor. It is safe to run again. The
 * Villages module's install, a race module's install and the Cities import all call it.
 */
function villages_ensure_races(): void {
	require_once 'modules/villages/functions.php';
	global $mostrecentmodule;
	// A hook row of a module that is not installed any more (no `modules` row) is left over and is not asked.
	$modules = db_query('SELECT h.modulename,h.`function` FROM ' . db_prefix('module_hooks') . ' h JOIN ' . db_prefix('modules') . " m ON m.modulename=h.modulename WHERE h.location='villages-register' ORDER BY h.modulename,h.`function`", true);
	$before = $mostrecentmodule ?? null;
	$registering = $GLOBALS['villages_registering'] ?? false;
	$ensuring = $GLOBALS['villages_ensuring'] ?? false;
	// Whatever the sync reads of villages_registered() sees what was known, and the answer of the request is not set here.
	$GLOBALS['villages_registering'] = true;
	$GLOBALS['villages_ensuring'] = true;
	try {
		villages_with_a_session(static function () use ($modules): void {
			global $mostrecentmodule;
			require_once __DIR__ . '/races.php';
			$asked = [];
			foreach ($modules as $row) {
				$module = (string)$row['modulename'];
				$function = (string)$row['function'];
				// This module's own answer is the race villages, added below for every installed race module, on or off.
				if ($module === 'villages') continue;
				if (preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module) !== 1 || preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $function) !== 1) continue;
				if (!is_file('modules/' . $module . '.php')) continue;
				require_once 'modules/' . $module . '.php';
				if (!is_callable($function)) continue;
				$mostrecentmodule = $module;
				try {
					$answer = $function('villages-register', $asked);
				} catch (Throwable $error) {
					debug('The villages-register answer of ' . $module . ' stopped: ' . $error->getMessage() . '.');
					continue;
				}
				if (is_array($answer)) $asked = $answer;
			}
			$mostrecentmodule = 'villages';
			villages_sync_registered(villages_race_register($asked, true));
		});
	} finally {
		$GLOBALS['villages_registering'] = $registering;
		$GLOBALS['villages_ensuring'] = $ensuring;
		$mostrecentmodule = $before;
	}
}

/**
 * The main village's row, made once: the name of the game's village setting, with what the main village hides from
 * visitors. Returns its ID.
 */
function villages_ensure_capital(): int {
	require_once 'modules/villages/functions.php';
	$rows = db_query('SELECT villageid FROM ' . db_prefix('villages_list') . ' WHERE capital=1 LIMIT 1', true);
	if (count($rows) > 0) return (int)$rows[0]['villageid'];
	db_query('INSERT INTO ' . db_prefix('villages_list') . ' (name,capital,active,author,chat,travel,sort) VALUES (?,1,1,?,1,1,0)', true, [villages_capital_name(), '']);
	$id = (int)db_insert_id();
	villages_put_blocks($id, VILLAGES_CAPITAL_BLOCKS);
	return $id;
}

function villages_install_private(){
	villages_make_tables();
	villages_upgrade_tables();
	villages_ensure_capital();
	villages_seed_monsters();
	// Texts, blocks and where the village's commentary and places show. The place hooks that name the places there are run
	// last (priority 10000, where the usual hook has 50): the module drops every place it did not make, after the others spoke.
	module_addhook("villagetext");
	module_addhook("village");
	module_addhook_priority("validlocation", 10000);
	module_addhook_priority("validforestloc", 10000);
	module_addhook("moderate");
	module_addhook_priority("stablelocs", 10000);
	module_addhook_priority("camplocs", 10000);
	module_addhook("drinks-check");
	module_addhook("blockcommentarea");
	// The journey: the day's count, the page's own roads, and the truant student.
	module_addhook("newday");
	module_addhook("charstats");
	module_addhook("travel");
	module_addhook("villages-count-travels");
	module_addhook("villages-usetravel");
	module_addhook("master-autochallenge");
	module_addhook("mountfeatures");
	// The editor, the F.A.Q. questions and a village's rename.
	module_addhook("superuser");
	module_addhook("faq-entries");
	module_addhook("changesetting");
	// The pictures of the road monsters (maintenance task 150, issue #174).
	module_addhook("creatureportrait");
	// A village's own banner, uploaded in the Village Editor, on its page (maintenance task 153, issue #223).
	module_addhook("scene");
	// The races and their villages (maintenance task 174, issue #281): the villages the race modules bring and the game's own
	// race's, the race page asking where Humans come from, a race just chosen, the dwarves' forest fights and Bertold's stables.
	module_addhook("villages-register");
	module_addhook("corerace-village");
	module_addhook("race-chosen");
	module_addhook("creatureencounter");
	module_addhook("stabletext");
	// Last, because the question is asked of the other modules' hooks, which sets the module being installed aside while it runs.
	villages_ensure_races();
	return true;
}
