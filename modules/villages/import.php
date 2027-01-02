<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * What the upgrade carries over from a game that ran the old Cities module (1.1.2's archive module `cities`, with its
 * `cityprefs` helper): the settings and preferences that mean the same here, and the villages the helper listed. The old
 * rows are read and never changed or deleted, apart from switching `cities` off in the module list; a value that cannot
 * mean what it did is left behind with a line in the upgrade's report. Every statement reads first and writes only what
 * is not there, so a second run writes nothing new. No serialized value is read.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/install.php';

/** A line for the upgrade's report; nothing when the upgrade's own function is not loaded (a test). */
function villages_import_note(string $line): void {
	if (function_exists('resurrection_upgrade_note')) resurrection_upgrade_note($line);
}

/**
 * Carries the old module's data over. Returns what it did: ['settings' => int, 'userprefs' => int, 'objprefs' => int,
 * 'villages' => int, 'skipped' => list<string>]. The old module's row is switched off, and the result's 'wasactive' says
 * whether it was on.
 * @return array{settings: int, userprefs: int, objprefs: int, villages: int, skipped: list<string>, wasactive: bool}
 */
function villages_import_cities(): array {
	$result = ['settings' => 0, 'userprefs' => 0, 'objprefs' => 0, 'villages' => 0, 'skipped' => [], 'wasactive' => false];
	$old = db_query('SELECT active FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, ['cities']);
	if ($old === []) return $result;
	$result['wasactive'] = (int)$old[0]['active'] === 1;
	villages_make_tables();
	$capitalid = villages_ensure_capital();
	// The registered villages (the race villages) are stored: the helper's rows for them land on those rows, not on new ones.
	require_once 'modules/villages/install.php';
	villages_ensure_races();

	// Settings. The ambush chances are clamped as the settings page would, and the dangerous road's never lower than the safe one's.
	$ranges = ['allowance' => [0, 20], 'travelspecialchance' => [0, 100], 'safechance' => [0, 100], 'dangerchance' => [0, 100], 'coward' => [0, 1]];
	$kept = [];
	foreach (db_query('SELECT setting,value FROM ' . db_prefix('module_settings') . ' WHERE modulename=?', true, ['cities']) as $row) {
		$name = (string)$row['setting'];
		$value = (string)$row['value'];
		if (isset($ranges[$name])) {
			if (preg_match('/\A-?[0-9]{1,6}\z/', $value) !== 1) { $result['skipped'][] = 'setting ' . $name; continue; }
			$kept[$name] = max($ranges[$name][0], min($ranges[$name][1], (int)$value));
		} elseif (str_starts_with($name, 'newest-') && strlen($name) <= 40 && preg_match('/\A[0-9]{1,10}\z/', $value) === 1) {
			$kept[$name] = (int)$value;
		}
	}
	if (isset($kept['safechance'], $kept['dangerchance']) && $kept['dangerchance'] < $kept['safechance']) $kept['dangerchance'] = $kept['safechance'];
	foreach ($kept as $name => $value) {
		// The install stored the module's defaults a moment ago; the old game's value replaces them.
		db_query('INSERT INTO ' . db_prefix('module_settings') . ' (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=?', true, ['villages', $name, (string)$value, (string)$value]);
		$result['settings']++;
	}

	// Players' preferences: the day's journeys used and the home village's name.
	$count = db_query('INSERT IGNORE INTO ' . db_prefix('module_userprefs') . " (modulename,setting,userid,value) SELECT 'villages',setting,userid,value FROM "
		. db_prefix('module_userprefs') . " WHERE modulename='cities' AND setting='traveltoday' AND value REGEXP '^[0-9]{1,6}$'", true);
	$result['userprefs'] += (int)db_affected_rows($count);
	$count = db_query('INSERT IGNORE INTO ' . db_prefix('module_userprefs') . " (modulename,setting,userid,value) SELECT 'villages',setting,userid,value FROM "
		. db_prefix('module_userprefs') . " WHERE modulename='cities' AND setting='homecity' AND value<>'' AND CHAR_LENGTH(value)<=25", true);
	$result['userprefs'] += (int)db_affected_rows($count);

	// Mounts' extra journeys and the drinks the main village serves.
	$count = db_query('INSERT IGNORE INTO ' . db_prefix('module_objprefs') . " (modulename,objtype,setting,objid,value) SELECT 'villages',objtype,setting,objid,value FROM "
		. db_prefix('module_objprefs') . " WHERE modulename='cities' AND ((objtype='mounts' AND setting='extratravel' AND value REGEXP '^[0-9]{1,3}$')"
		. " OR (objtype='drinks' AND setting='servedcapital' AND value IN ('0','1')))", true);
	$result['objprefs'] += (int)db_affected_rows($count);

	villages_import_villages($result, $capitalid);

	db_query('UPDATE ' . db_prefix('modules') . ' SET active=0 WHERE modulename=?', true, ['cities']);
	foreach ($result['skipped'] as $line) villages_import_note('Not carried over from Cities: ' . $line);
	return $result;
}

/**
 * The villages the helper module listed. Its row for the main village (module "none") maps its preferences to this
 * module's main village, and one named like a race village (a stored row, made above) to that row; any other name that no
 * earlier row already holds becomes a village that is switched off, to be looked at and switched on in the editor.
 * @param array{settings: int, userprefs: int, objprefs: int, villages: int, skipped: list<string>, wasactive: bool} $result
 */
function villages_import_villages(array &$result, int $capitalid): void {
	if (!db_table_exists(db_prefix('cityprefs'))) return;
	$races = array_map('strval', array_column(db_query('SELECT value FROM ' . db_prefix('module_settings') . ' WHERE setting=? AND (modulename LIKE ? OR modulename=?)', true, ['villagename', 'race%', 'villages']), 'value'));
	$map = [];
	foreach (db_query('SELECT cityid,module,cityname FROM ' . db_prefix('cityprefs') . ' ORDER BY cityid', true) as $city) {
		$oldid = (int)$city['cityid'];
		$name = (string)$city['cityname'];
		if ((string)$city['module'] === 'none') { $map[$oldid] = $capitalid; continue; }
		$existing = villages_id($name);
		if ($existing > 0) { $map[$oldid] = $existing; continue; }
		if (in_array($name, $races, true)) { $result['skipped'][] = 'village ' . $name . ' (a race module provides it, and its own module keeps it)'; continue; }
		$error = villages_name_error($name);
		if ($error === '' && strlen(urlencode($name)) > 100) $error = 'The name is too long once written in an address.';
		if ($error !== '') { $result['skipped'][] = 'village ' . $name . ' (' . $error . ')'; continue; }
		db_query('INSERT INTO ' . db_prefix('villages_list') . ' (name,capital,active,author,chat,travel,sort) VALUES (?,0,0,?,1,1,0)', true, [$name, '']);
		$newid = (int)db_insert_id();
		villages_put_blocks($newid, VILLAGES_DEFAULT_BLOCKS);
		$map[$oldid] = $newid;
		$result['villages']++;
		villages_import_note('Village ' . $name . ' was carried over switched off; open the Village Editor to look at it and switch it on.');
	}
	foreach ($map as $oldid => $newid) {
		$count = db_query('INSERT IGNORE INTO ' . db_prefix('module_objprefs') . " (modulename,objtype,setting,objid,value) SELECT modulename,'village',setting,?,value FROM "
			. db_prefix('module_objprefs') . " WHERE objtype='city' AND objid=?", true, [$newid, $oldid]);
		$result['objprefs'] += (int)db_affected_rows($count);
	}
}
