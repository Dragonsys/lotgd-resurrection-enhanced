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
			PRIMARY KEY (villageid),
			UNIQUE KEY name (name)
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
	villages_ensure_capital();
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
	module_addhook("changesetting");
	return true;
}
