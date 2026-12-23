<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The module's four tables and its hooks. It is safe to run again: a table that is there is kept, the main village's row
 * is made once, and the hooks are registered under the module's name each time. The rows of the villages other modules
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
	];
}

/** Makes the tables that are not there. The upgrade step 0020 and the install both call it. */
function villages_make_tables(): void {
	foreach (villages_table_definitions() as $sql) { db_query($sql); }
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
 * off, that holds a `villages-register` hook in `module_hooks`. The four race modules get theirs as they always did, and a
 * third-party module that registers a village gets its row the same way. The function keeps the name it had in task 122,
 * when it made the race villages alone, because the released upgrade step 0022 calls it by that name.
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
	if ($modules === []) return;
	$before = $mostrecentmodule ?? null;
	$registering = $GLOBALS['villages_registering'] ?? false;
	// Whatever the sync reads of villages_registered() sees what was known, and the answer of the request is not set here.
	$GLOBALS['villages_registering'] = true;
	try {
		villages_with_a_session(static function () use ($modules): void {
			global $mostrecentmodule;
			$asked = [];
			foreach ($modules as $row) {
				$module = (string)$row['modulename'];
				$function = (string)$row['function'];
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
			villages_sync_registered($asked);
		});
	} finally {
		$GLOBALS['villages_registering'] = $registering;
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
	// Last, because the question is asked of the other modules' hooks, which sets the module being installed aside while it runs.
	villages_ensure_races();
	return true;
}
