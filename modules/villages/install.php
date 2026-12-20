<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The module's four tables and its hooks. It is safe to run again: a table that is there is kept, the main village's row
 * is made once, and the hooks are registered under the module's name each time.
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
 * changes nothing. The definition matches villages_table_definitions() (the column last, then the index).
 */
function villages_upgrade_tables(): void {
	if (!in_array('module', array_column(db_query('SHOW COLUMNS FROM ' . db_prefix('villages_list')), 'Field'), true)) {
		db_query('ALTER TABLE ' . db_prefix('villages_list') . ' ADD COLUMN module varchar(40) default NULL AFTER sort');
	}
	if (!in_array('module', array_column(db_query('SHOW INDEX FROM ' . db_prefix('villages_list')), 'Key_name'), true)) {
		db_query('ALTER TABLE ' . db_prefix('villages_list') . ' ADD UNIQUE KEY module (module)');
	}
}

/**
 * The race villages' rows: one for each bundled race module that is installed (on or off), keyed by the module in the
 * `module` column and never by the name, which is the race module's `villagename` setting. A row is made once, with what a
 * village hides by default less the place its race module keeps open; a row that is there keeps everything staff set and
 * only has its stored name brought up to the setting (a village a host added under that name is taken over as the race's).
 * It is safe to run again, and a race module installed later gets its row the next time it runs.
 */
function villages_ensure_races(): void {
	require_once 'modules/villages/functions.php';
	$installed = array_column(db_query('SELECT modulename FROM ' . db_prefix('modules')), 'modulename');
	$capital = mb_strtolower(villages_capital_name());
	foreach (array_keys(VILLAGES_RACES) as $module) {
		if (!in_array($module, $installed, true)) continue;
		$name = villages_race_setting_name($module);
		if ($name === '' || mb_strlen($name) > 25 || mb_strtolower($name) === $capital) continue;
		$mine = db_query('SELECT villageid,name FROM ' . db_prefix('villages_list') . ' WHERE module=?', true, [$module]);
		$other = db_query('SELECT villageid,name,module FROM ' . db_prefix('villages_list') . ' WHERE name=?', true, [$name]);
		if ($mine !== []) {
			$id = (int)$mine[0]['villageid'];
			$old = (string)$mine[0]['name'];
			if ($old === $name) continue;
			require_once 'modules/villages/editor.php';
			// A village already stored under the new name makes way, as the main village's rename does.
			if ($other !== [] && (int)$other[0]['villageid'] !== $id) {
				$moved = mb_substr($name, 0, 20) . ' (' . (int)$other[0]['villageid'] . ')';
				villages_move_village((int)$other[0]['villageid'], (string)$other[0]['name'], $moved);
				db_query('UPDATE ' . db_prefix('villages_list') . ' SET name=? WHERE villageid=?', true, [$moved, (int)$other[0]['villageid']]);
			}
			villages_move_village($id, $old, $name);
			db_query('UPDATE ' . db_prefix('villages_list') . ' SET name=? WHERE villageid=?', true, [$name, $id]);
			continue;
		}
		if ($other !== []) {
			// A village a host added under the race's name (while its race module was off) becomes the race's village.
			if ((string)($other[0]['module'] ?? '') === '' && (int)db_query('SELECT capital FROM ' . db_prefix('villages_list') . ' WHERE villageid=?', true, [(int)$other[0]['villageid']])[0]['capital'] === 0) {
				db_query('UPDATE ' . db_prefix('villages_list') . ' SET module=?,active=1 WHERE villageid=?', true, [$module, (int)$other[0]['villageid']]);
			}
			continue;
		}
		db_query('INSERT INTO ' . db_prefix('villages_list') . ' (name,capital,active,author,chat,travel,sort,module) VALUES (?,0,1,?,1,1,0,?)', true, [$name, '', $module]);
		villages_put_blocks((int)db_insert_id(), villages_default_blocks($module));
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
	villages_ensure_races();
	// Texts, blocks and where the village's commentary and places show.
	module_addhook("villagetext");
	module_addhook("village");
	module_addhook("validlocation");
	module_addhook("validforestloc");
	module_addhook("moderate");
	module_addhook("stablelocs");
	module_addhook("camplocs");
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
	// The editor, the help page and a village's rename.
	module_addhook("superuser");
	module_addhook("faq-toc");
	module_addhook("faq-entries");
	module_addhook("changesetting");
	return true;
}
