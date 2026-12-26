<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The Village Editor (staff with the "edit users" flag): the list of villages, and adding, editing, switching on and off
 * and deleting one, and, since maintenance task 150 (issue #174), the road monsters (modules/villages/monsters.php). Every change is a POST with the page's token and a one-use token of its own; deleting asks first, on a
 * page from the server. A village's name, texts, blocked navs and modules and its roads are kept in four tables.
 *
 * The villages that other modules register, the four bundled race villages among them, are listed and edited here too while
 * their module is on (race villages since maintenance task 122, issue #183; any module since task 141, issue #214). Their name
 * belongs to the module: it is shown here and never changed. They cannot be switched off or deleted, and while the module is
 * off the village leaves the editor, with its row and settings kept as they were.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../../lib/player_mutation.php';
require_once __DIR__ . '/../../lib/image_upload.php';

const VILLAGES_EDITOR_LINK = 'runmodule.php?module=villages&op=editor&admin=true';
/** The editor's pages for the road monsters (maintenance task 150, issue #174), which modules/villages/monsters.php answers. */
const VILLAGES_MONSTERS_LINK = 'runmodule.php?module=villages&op=editor&sub=monsters&admin=true';
const VILLAGES_MONSTER_ADD_LINK = 'runmodule.php?module=villages&op=editor&sub=monster-add&admin=true';
const VILLAGES_MONSTER_SUBS = ['monsters', 'monster-add', 'monster-edit', 'monster-save', 'monster-delete', 'monster-picture', 'monster-picture-remove'];

/**
 * The slot of a village's banner (maintenance task 153, issue #223; lib/image_upload.php): where its forms post and how it is named.
 * @param array<string, mixed> $row the village's row
 * @return array<string, mixed>
 */
function villages_village_picture_slot(array $row): array {
	$id = (int)$row['villageid'];
	$link = 'runmodule.php?module=villages&op=editor&id=' . $id . '&admin=true&sub=';
	return resurrection_image_slot(VILLAGES_UPLOAD_VILLAGE, $id, \Resurrection\Ui\UploadedImage::BANNER,
		['upload' => $link . 'picture', 'remove' => $link . 'picture-remove', 'back' => $link . 'edit'],
		'Village Editor', 'the village editor', sprintf(translate_inline('%s (ID %s)'), (string)$row['name'], $id), (string)$row['name'],
		translate_inline('Players see the shared village scene on its page.'));
}

/** A refused editor request in the game's frame, with the list as its way out (its GET only shows it). */
function villages_editor_refuse(int $status, string $message): never {
	resurrection_refuse_page($status, $message, 'Village Editor', $message, ['Return to the Village Editor', VILLAGES_EDITOR_LINK]);
}

function villages_editor_run(): void {
	global $session;
	check_su_access(SU_EDIT_USERS);
	$sub = httpget('sub');
	if ($sub === false || $sub === null) $sub = '';
	$idtext = httpget('id');
	$id = (is_string($idtext) && preg_match('/\A[0-9]{1,10}\z/', $idtext) === 1) ? (int)$idtext : 0;
	if (is_string($sub) && in_array($sub, VILLAGES_MONSTER_SUBS, true)) {
		require_once __DIR__ . '/monsters.php';
		villages_monsters_run($sub, $id, $idtext !== false && $idtext !== null && $idtext !== '');
		return;
	}
	if (!is_string($sub) || !in_array($sub, ['', 'add', 'edit', 'save', 'delete', 'activate', 'deactivate', 'picture', 'picture-remove'], true)
		|| (($idtext !== false && $idtext !== '' && $id === 0) || (in_array($sub, ['edit', 'delete', 'activate', 'deactivate', 'picture', 'picture-remove'], true) && $id === 0))) {
		villages_editor_refuse(400, 'Invalid village editor request. Nothing was changed.');
	}
	$rows = villages_editor_rows();
	if ($id > 0 && !isset($rows[$id])) villages_editor_refuse(404, 'That village does not exist. Nothing was changed.');
	// A registered village is neither switched off nor deleted, whatever the request says.
	if ($id > 0 && villages_is_registered_row($rows[$id]) && in_array($sub, ['activate', 'deactivate', 'delete'], true)) {
		villages_editor_refuse(409, 'A village that a module makes belongs to its module: it cannot be switched off or deleted here. Nothing was changed.');
	}
	$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	if (in_array($sub, ['save', 'activate', 'deactivate', 'delete'], true)) {
		if (!$post && $sub !== 'delete') villages_editor_refuse(405, 'That change has to come from its form. Nothing was changed.');
		if ($sub === 'delete' && !$post) villages_editor_refuse(405, 'Deleting has to come from its form. Nothing was changed.');
		resurrection_consume_action('villages-editor-' . $sub . '-' . $id, (string)$id);
	}
	require_once("lib/superusernav.php");
	require_once("lib/admin_table.php");
	page_header("Village Editor");
	superusernav();
	addnav("Village Editor");
	addnav("Add a village", "runmodule.php?module=villages&op=editor&sub=add&admin=true");
	addnav("V?Village list", VILLAGES_EDITOR_LINK);
	addnav("Road monsters");
	addnav("M?Road monster list", VILLAGES_MONSTERS_LINK);
	addnav("Add a road monster", VILLAGES_MONSTER_ADD_LINK);
	if ($sub === 'activate' || $sub === 'deactivate') {
		if ((int)$rows[$id]['capital'] === 1) villages_editor_refuse(409, 'The main village cannot be switched off. Nothing was changed.');
		villages_editor_log(($sub === 'activate' ? 'switched on' : 'switched off') . ' village', $rows[$id]['name']);
		resurrection_player_mutation(static function () use ($id, $sub) {
			db_query('UPDATE ' . db_prefix('villages_list') . ' SET active=? WHERE villageid=?', true, [$sub === 'activate' ? 1 : 0, $id]);
		});
		output("`^The village is %s.`0`n`n", $sub === 'activate' ? translate_inline('on') : translate_inline('off'));
		$sub = '';
	} elseif ($sub === 'delete') {
		villages_editor_delete($id, $rows[$id]);
		$sub = '';
	} elseif ($sub === 'picture' || $sub === 'picture-remove') {
		// Maintenance task 153: the village's own banner, uploaded here. Both are POSTs; removing and replacing ask first.
		resurrection_image_say(resurrection_image_run(villages_village_picture_slot($rows[$id]), $sub === 'picture' ? 'upload' : 'remove'));
		$sub = 'edit';
	} elseif ($sub === 'save') {
		$saved = villages_editor_save($id);
		$id = $saved;
		$sub = 'edit';
		$rows = villages_editor_rows();
	}
	if ($sub === 'add' || $sub === 'edit') villages_editor_form($sub === 'edit' ? $id : 0, $rows);
	else villages_editor_list(villages_editor_rows());
	page_footer();
}

/**
 * The villages the editor shows: every stored village, and the registered villages whose module is on. A registered village
 * whose module is off is not here at all (its row and settings stay as they were, and show again when the module is on).
 * @return array<int, array<string, mixed>> keyed by village ID
 */
function villages_editor_rows(): array {
	return array_filter(villages_rows(), static fn (array $row): bool => !villages_is_registered_row($row) || villages_registered_on($row));
}

/** A debug line for a staff change: who, what and which village. */
function villages_editor_log(string $what, string $name): void {
	global $session;
	debuglog('Village Editor: ' . $what . ' ' . $name);
}

/** @param array<int, array<string, mixed>> $rows */
function villages_editor_list(array $rows): void {
	$labels = ['ID', 'Name', 'State', 'Roads', 'Actions'];
	rawoutput(resurrection_admin_summary(count($rows) === 1 ? 'One village is stored.' : count($rows) . ' villages are stored.'));
	rawoutput(resurrection_admin_table_open(translate_inline("Villages, the main village first"), array_map('translate_inline', $labels)));
	$i = 0;
	foreach ($rows as $id => $row) {
		$name = (string)$row['name'];
		$capital = (int)$row['capital'] === 1;
		$bymodule = villages_is_registered_row($row);
		$active = (int)$row['active'] === 1;
		$roads = ($bymodule ? VILLAGES_RACE_ROADS : VILLAGES_ROADS)[(int)$row['travel']] ?? '';
		rawoutput(resurrection_admin_row($i++) . resurrection_admin_cell(translate_inline('ID')));
		output_notl("%s", $id);
		rawoutput("</td>" . resurrection_admin_cell(translate_inline('Name'), 'rz-cell-wrap') . resurrection_admin_text($name));
		rawoutput("</td>" . resurrection_admin_cell(translate_inline('State')));
		output_notl("%s", $capital ? translate_inline('Main village') : ($bymodule ? translate_inline('Module village') : ($active ? translate_inline('On') : translate_inline('Off'))));
		rawoutput("</td>" . resurrection_admin_cell(translate_inline('Roads')));
		output_notl("%s", $capital ? translate_inline('-') : translate_inline($roads));
		rawoutput("</td>" . resurrection_admin_actions(translate_inline('Actions'))
			. resurrection_admin_link(translate_inline('Edit'), 'runmodule.php?module=villages&op=editor&sub=edit&id=' . $id . '&admin=true'));
		if ($bymodule) {
			rawoutput(resurrection_admin_link(translate_inline('Visit'), VILLAGES_TRAVEL_LINK_STAFF . urlencode($name) . '&su=1'));
			rawoutput(resurrection_admin_note(translate_inline('Its module makes it')));
		} elseif (!$capital) {
			rawoutput(resurrection_admin_link(translate_inline('Visit'), VILLAGES_TRAVEL_LINK_STAFF . urlencode($name) . '&su=1'));
			$sub = $active ? 'deactivate' : 'activate';
			rawoutput(resurrection_admin_post(translate_inline($active ? 'Switch off' : 'Switch on'),
				'runmodule.php?module=villages&op=editor&sub=' . $sub . '&id=' . $id . '&admin=true', resurrection_action_fields('villages-editor-' . $sub . '-' . $id, (string)$id)));
			if ($active) rawoutput(resurrection_admin_note(translate_inline('Switch off to delete')));
			else rawoutput(resurrection_admin_post(translate_inline('Delete'), 'runmodule.php?module=villages&op=editor&sub=delete&id=' . $id . '&admin=true',
				resurrection_action_fields('villages-editor-delete-' . $id, (string)$id)));
		}
		rawoutput(resurrection_admin_actions_close() . "</tr>");
	}
	rawoutput(resurrection_admin_table_close());
	output("`n`7The main village takes its name from the game setting of that name, and a village a module makes (a race village, say) is named by that module. A village that is off is not a place players can be in or travel to, and only such a village can be deleted. A village you add can let players settle in it, which puts a link in the village for making it their home; the main village can always be chosen, and a village a module makes only by players of its race. A village a module makes is never switched off or deleted here, and it is listed only while its module is on.`0`n");
}

const VILLAGES_TRAVEL_LINK_STAFF = 'runmodule.php?module=villages&op=travel&city=';
/** The road kinds the form offers, by the stored value: for the villages staff add, and for a village a module makes (1 is the usual road the race modules always offered). */
const VILLAGES_ROADS = [0 => 'No road in', 1 => 'Safe road', 2 => 'Dangerous road'];
const VILLAGES_RACE_ROADS = [0 => 'No road in', 1 => 'Usual road', 2 => 'Dangerous road', 3 => 'Safe road'];

/**
 * The add and edit form. @param array<int, array<string, mixed>> $rows
 */
function villages_editor_form(int $id, array $rows): void {
	$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$row = $id > 0 ? $rows[$id] : ['name' => '', 'capital' => 0, 'active' => 0, 'author' => '', 'chat' => 1, 'travel' => 1, 'sort' => 0, 'settle' => 0];
	$capital = (int)$row['capital'] === 1;
	$bymodule = $id > 0 && villages_is_registered_row($row);
	$texts = $id > 0 ? villages_texts($id) : [];
	$blocks = $id > 0 ? villages_blocks($id) : VILLAGES_DEFAULT_BLOCKS;
	$navblocks = [];
	$moduleblocks = [];
	foreach ($blocks as [$kind, $target, $visitors]) {
		if ($kind === 'nav') $navblocks[$target] = $visitors === 1 ? 1 : 2;
		else $moduleblocks[] = $target;
	}
	$routes = [];
	if ($id > 0) foreach (db_query('SELECT toid FROM ' . db_prefix('villages_route') . ' WHERE fromid=?', true, [$id]) as $route) $routes[(int)$route['toid']] = true;
	$url = 'runmodule.php?module=villages&op=editor&sub=save' . ($id > 0 ? '&id=' . $id : '') . '&admin=true';
	addnav('', $url);
	output_notl("`&<h3>%s`0</h3>", $id > 0 ? translate_inline("Editing a village") : translate_inline("Adding a village"), true);
	$out = '<form method="POST" action="' . $h($url) . '">' . resurrection_action_fields('villages-editor-save-' . $id, (string)$id);
	if ($bymodule) {
		$out .= '<p>' . $h(sprintf(translate_inline('This village belongs to its module, which names it %s and keeps it a place while the module is on. Rename it there, not here; it cannot be switched off or deleted here.'), (string)$row['name'])) . '</p>';
		foreach (villages_registered()[(string)$row['module']]['open'] ?? [] as $own) {
			$out .= '<p>' . $h(sprintf(translate_inline('Its module keeps %s open here, so it is shown unless you hide it below.'), VILLAGES_BLOCKABLE_NAVS[$own] ?? $own)) . '</p>';
		}
		$out .= '<p><label for="vl-travel">' . $h(translate_inline('The road to this village')) . '</label> <select id="vl-travel" name="travel">';
		foreach ([0 => 'None (staff only)', 1 => 'The usual road: safe from the main village, dangerous from the others', 3 => 'A safe road', 2 => 'A dangerous road'] as $value => $label) {
			$out .= '<option value="' . $value . '"' . ((int)$row['travel'] === $value ? ' selected' : '') . '>' . $h(translate_inline($label)) . '</option>';
		}
		$out .= '</select></p>';
		$out .= '<p><label for="vl-sort">' . $h(translate_inline('Sort order (lower first)')) . '</label> <input id="vl-sort" name="sort" type="number" min="-9999" max="9999" value="' . (int)$row['sort'] . '"></p>';
	} elseif (!$capital) {
		$out .= '<p><label for="vl-name">' . $h(translate_inline('Name (up to 25 characters, no colour codes)')) . '</label> <input id="vl-name" name="name" maxlength="25" value="' . $h((string)$row['name']) . '"></p>';
		$out .= '<p><label for="vl-author">' . $h(translate_inline('Author or credit')) . '</label> <input id="vl-author" name="author" maxlength="60" value="' . $h((string)$row['author']) . '"></p>';
		$out .= '<p><label><input type="checkbox" name="active" value="1"' . ((int)$row['active'] === 1 ? ' checked' : '') . '> ' . $h(translate_inline('On: players can be here and travel here')) . '</label></p>';
		$out .= '<p><label><input type="checkbox" name="settle" value="1"' . ((int)($row['settle'] ?? 0) === 1 ? ' checked' : '') . '> ' . $h(translate_inline('Players may settle here: while the village is on, a player standing in it can choose it as their home')) . '</label></p>';
		$out .= '<p><label for="vl-travel">' . $h(translate_inline('The road to this village')) . '</label> <select id="vl-travel" name="travel">';
		foreach ([0 => 'None (staff only)', 1 => 'A safe road', 2 => 'A dangerous road'] as $value => $label) {
			$out .= '<option value="' . $value . '"' . ((int)$row['travel'] === $value ? ' selected' : '') . '>' . $h(translate_inline($label)) . '</option>';
		}
		$out .= '</select></p>';
		$out .= '<p><label for="vl-sort">' . $h(translate_inline('Sort order (lower first)')) . '</label> <input id="vl-sort" name="sort" type="number" min="-9999" max="9999" value="' . (int)$row['sort'] . '"></p>';
	} else {
		$out .= '<p>' . $h(sprintf(translate_inline('The main village is named %s by the game setting of that name.'), (string)$row['name'])) . '</p>';
	}
	$out .= '<p><label><input type="checkbox" name="chat" value="1"' . ((int)$row['chat'] === 1 ? ' checked' : '') . '> ' . $h(translate_inline('Players can talk in the square')) . '</label></p>';
	if (!$capital) {
		$out .= '<h4>' . $h(translate_inline('Texts (empty keeps the game\'s own)')) . '</h4>';
		foreach (VILLAGES_TEXT_TOPICS as $topic => $label) {
			$value = (string)($texts[$topic] ?? '');
			$out .= '<p><label for="vl-t-' . $topic . '">' . $h(translate_inline($label)) . '</label> ';
			$out .= $topic === 'text' || $topic === 'talk'
				? '<textarea id="vl-t-' . $topic . '" name="text[' . $topic . ']" rows="4" cols="60">' . $h($value) . '</textarea></p>'
				: '<input id="vl-t-' . $topic . '" name="text[' . $topic . ']" maxlength="400" value="' . $h($value) . '"></p>';
		}
	}
	$out .= '<h4>' . $h(translate_inline('What this village hides')) . '</h4>';
	foreach (VILLAGES_BLOCKABLE_NAVS as $target => $label) {
		$mode = $navblocks[$target] ?? 0;
		$out .= '<p><label for="vl-b-' . $h(str_replace('.', '-', $target)) . '">' . $h(translate_inline($label)) . '</label> <select id="vl-b-' . $h(str_replace('.', '-', $target)) . '" name="block[' . $h($target) . ']">';
		foreach ([0 => 'Shown', 1 => 'Hidden from visitors', 2 => 'Hidden from everyone'] as $value => $text) {
			$out .= '<option value="' . $value . '"' . ($mode === $value ? ' selected' : '') . '>' . $h(translate_inline($text)) . '</option>';
		}
		$out .= '</select></p>';
	}
	$out .= '<p><label for="vl-modules">' . $h(translate_inline('Modules that do nothing here (their short names, separated by commas)')) . '</label> <input id="vl-modules" name="modules" maxlength="300" value="' . $h(implode(', ', $moduleblocks)) . '"></p>';
	$others = array_filter($rows, static fn ($other) => (int)$other['villageid'] !== $id);
	if ($others !== []) {
		$out .= '<fieldset><legend>' . $h(translate_inline('Roads out of this village: tick the villages it reaches (none ticked reaches every place)')) . '</legend>';
		foreach ($others as $otherid => $other) {
			$out .= '<p><label><input type="checkbox" name="route[]" value="' . (int)$otherid . '"' . (isset($routes[(int)$otherid]) ? ' checked' : '') . '> ' . $h((string)$other['name']) . '</label></p>';
		}
		$out .= '</fieldset>';
	}
	$out .= '<p><button type="submit" class="' . resurrection_button_class(true) . '">' . $h(translate_inline('Save the village')) . '</button></p></form>';
	rawoutput($out);
	// Maintenance task 153 (issue #223): its own banner, shown on its page in place of the shared scene.
	if ($id > 0) rawoutput(resurrection_image_panel(villages_village_picture_slot($rows[$id])));
	else rawoutput('<p class="rz-form-note">' . $h(translate_inline('Save the village first; its banner is added on its page afterwards.')) . '</p>');
}

/** Saves the form; returns the village's ID. */
function villages_editor_save(int $id): int {
	global $session;
	$allowed = ['csrf_token', 'action_token', 'name', 'author', 'active', 'settle', 'chat', 'travel', 'sort', 'text', 'block', 'modules', 'route'];
	if (array_diff(array_keys($_POST), $allowed) !== [] || array_diff(array_keys($_GET), ['module', 'op', 'sub', 'id', 'admin']) !== []) {
		villages_editor_refuse(400, 'Invalid village fields. Nothing was changed.');
	}
	$rows = villages_editor_rows();
	if ($id > 0 && !isset($rows[$id])) villages_editor_refuse(404, 'That village does not exist. Nothing was changed.');
	$capital = $id > 0 && (int)$rows[$id]['capital'] === 1;
	$bymodule = $id > 0 && villages_is_registered_row($rows[$id]);
	$scalar = static fn (string $key): string => is_string($_POST[$key] ?? '') ? (string)($_POST[$key] ?? '') : "\0";
	foreach (['name', 'author', 'active', 'settle', 'chat', 'travel', 'sort', 'modules'] as $key) {
		if ($scalar($key) === "\0") villages_editor_refuse(400, 'Invalid village fields. Nothing was changed.');
	}
	foreach (['text', 'block', 'route'] as $key) {
		if (isset($_POST[$key]) && !is_array($_POST[$key])) villages_editor_refuse(400, 'Invalid village fields. Nothing was changed.');
	}
	// The main village's name is the game's setting and a registered village's its module's: neither is changed here.
	$name = ($capital || $bymodule) ? (string)$rows[$id]['name'] : trim($scalar('name'));
	if (!$capital && !$bymodule) {
		$error = villages_name_error($name, $id);
		if ($error === '' && strlen(urlencode($name)) > 100) $error = 'The name is too long once written in an address.';
		if ($error !== '') villages_editor_refuse(400, 'The name cannot be used: ' . $error . ' Nothing was changed.');
	}
	$author = $bymodule ? (string)$rows[$id]['author'] : mb_substr(trim($scalar('author')), 0, 60);
	if (preg_match('/[\x00-\x1f\x7f<>]/', $author) === 1) villages_editor_refuse(400, 'The credit has a character a village cannot have. Nothing was changed.');
	$active = ($capital || $bymodule) ? 1 : ($scalar('active') === '1' ? 1 : 0);
	// Only a village staff added can be settled by choice: the main village always can, and a module's village is its race's.
	$settle = ($capital || $bymodule) ? 0 : ($scalar('settle') === '1' ? 1 : 0);
	$chat = $scalar('chat') === '1' ? 1 : 0;
	$travel = $capital ? 1 : (int)$scalar('travel');
	if (!in_array($travel, $bymodule ? [0, 1, 2, 3] : [0, 1, 2], true)) villages_editor_refuse(400, 'The form does not offer that kind of road. Nothing was changed.');
	$sort = max(-9999, min(9999, (int)$scalar('sort')));
	$texts = [];
	foreach (($capital ? [] : (array)($_POST['text'] ?? [])) as $topic => $body) {
		$clean = is_string($topic) && is_string($body) ? villages_clean_text($topic, $body) : false;
		if ($clean === false) villages_editor_refuse(400, 'Invalid village texts. Nothing was changed.');
		if ($clean !== '') $texts[$topic] = $clean;
	}
	$blocks = [];
	foreach ((array)($_POST['block'] ?? []) as $target => $mode) {
		if (!is_string($target) || !isset(VILLAGES_BLOCKABLE_NAVS[$target]) || !in_array($mode, ['0', '1', '2'], true)) villages_editor_refuse(400, 'Invalid blocked links. Nothing was changed.');
		if ($mode !== '0') $blocks[] = ['nav', $target, $mode === '1' ? 1 : 0];
	}
	foreach (preg_split('/\s*,\s*/', trim($scalar('modules')), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $module) {
		if (preg_match('/\A[a-z0-9_]{1,40}\z/', $module) !== 1) villages_editor_refuse(400, 'A module name has a character a module name cannot have. Nothing was changed.');
		$blocks[] = ['module', $module, 0];
	}
	$routes = [];
	foreach ((array)($_POST['route'] ?? []) as $route) {
		if (!is_string($route) || preg_match('/\A[0-9]{1,10}\z/', $route) !== 1 || !isset($rows[(int)$route]) || (int)$route === $id) villages_editor_refuse(400, 'Invalid roads. Nothing was changed.');
		$routes[(int)$route] = true;
	}
	// Roads to a registered village whose module is off are not on the form, and are kept as they were.
	if ($id > 0) {
		foreach (db_query('SELECT toid FROM ' . db_prefix('villages_route') . ' WHERE fromid=?', true, [$id]) as $kept) {
			if (!isset($rows[(int)$kept['toid']])) $routes[(int)$kept['toid']] = true;
		}
	}
	$saved = $id;
	resurrection_player_mutation(static function () use (&$saved, $id, $rows, $name, $author, $active, $settle, $chat, $travel, $sort, $texts, $blocks, $routes, $capital, $bymodule) {
		if ($id === 0) {
			db_query('INSERT INTO ' . db_prefix('villages_list') . ' (name,capital,active,author,chat,travel,sort,settle) VALUES (?,0,?,?,?,?,?,?)', true, [$name, $active, $author, $chat, $travel, $sort, $settle]);
			$saved = (int)db_insert_id();
		} else {
			$old = (string)$rows[$id]['name'];
			if (!$capital && !$bymodule && $old !== $name) villages_move_village($id, $old, $name);
			db_query('UPDATE ' . db_prefix('villages_list') . ' SET name=?,active=?,author=?,chat=?,travel=?,sort=?,settle=? WHERE villageid=?', true, [$name, $active, $author, $chat, $travel, $sort, $settle, $id]);
		}
		db_query('DELETE FROM ' . db_prefix('villages_text') . ' WHERE villageid=?', true, [$saved]);
		foreach ($texts as $topic => $body) {
			db_query('INSERT INTO ' . db_prefix('villages_text') . ' (villageid,topic,body) VALUES (?,?,?)', true, [$saved, $topic, $body]);
		}
		db_query('DELETE FROM ' . db_prefix('villages_block') . ' WHERE villageid=?', true, [$saved]);
		villages_put_blocks($saved, $blocks);
		db_query('DELETE FROM ' . db_prefix('villages_route') . ' WHERE fromid=?', true, [$saved]);
		foreach (array_keys($routes) as $to) {
			db_query('INSERT INTO ' . db_prefix('villages_route') . ' (fromid,toid) VALUES (?,?)', true, [$saved, $to]);
		}
	});
	villages_editor_log($id === 0 ? 'added village' : 'changed village', $name);
	output("`^The village is saved.`0`n`n");
	return $saved;
}

/** The game's village was renamed: the main village's row follows, and the players' homes with it. */
function villages_rename_capital(string $old, string $new): void {
	$rows = db_query('SELECT villageid FROM ' . db_prefix('villages_list') . ' WHERE capital=1 LIMIT 1', true);
	if (count($rows) === 0) return;
	// A village already named like the new name is renamed to keep the names apart.
	foreach (villages_rows() as $id => $row) {
		if (villages_is_registered_row($row)) {
			// A registered village keeps its place in the game (its module names it); only its stored name makes way.
			db_query('UPDATE ' . db_prefix('villages_list') . ' SET name=? WHERE villageid=? AND name=?', true, [mb_substr((string)$row['name'], 0, 20) . ' (' . $id . ')', $id, $new]);
			continue;
		}
		if ((int)$row['capital'] === 0 && mb_strtolower((string)$row['name']) === mb_strtolower($new)) {
			$other = mb_substr((string)$row['name'], 0, 20) . ' (' . $id . ')';
			villages_move_village($id, (string)$row['name'], $other);
			db_query('UPDATE ' . db_prefix('villages_list') . ' SET name=? WHERE villageid=?', true, [$other, $id]);
		}
	}
	db_query('UPDATE ' . db_prefix('villages_list') . ' SET name=? WHERE capital=1', true, [$new]);
	db_query('UPDATE ' . db_prefix('module_userprefs') . ' SET value=? WHERE modulename=? AND setting=? AND value=?', true, [$new, 'villages', 'homecity', $old]);
}

/** @param array<string, mixed> $row */
function villages_editor_delete(int $id, array $row): void {
	if ((int)$row['capital'] === 1 || (int)$row['active'] === 1) villages_editor_refuse(409, 'Only a village that is off, and not the main village, can be deleted. Nothing was changed.');
	$name = (string)$row['name'];
	$here = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE location=?', true, [$name])[0]['n'];
	$homes = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND value=?', true, ['villages', 'homecity', $name])[0]['n'];
	resurrection_staff_question('runmodule.php?module=villages&op=editor&sub=delete&id=' . $id . '&admin=true', 'Village Editor', translate_inline('Delete this village?'),
		sprintf(translate_inline('%s (ID %s)'), $name, $id),
		[sprintf(translate_inline('It is deleted for good, along with its texts, hidden links and roads. %s players are in it now and %s call it home; all of them are moved to the main village.'), $here, $homes)],
		translate_inline('Delete the village'), VILLAGES_EDITOR_LINK, ['villages-editor-delete-' . $id, (string)$id]);
	$moved = 0;
	resurrection_player_mutation(static function () use ($id, $name, &$moved) {
		global $session;
		$capital = villages_capital_name();
		$moved = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE location=?', true, [$name])[0]['n'];
		db_query('UPDATE ' . db_prefix('accounts') . ' SET location=? WHERE location=?', true, [$capital, $name]);
		if ((string)($session['user']['location'] ?? '') === $name) $session['user']['location'] = $capital;
		db_query('UPDATE ' . db_prefix('companions') . ' SET companionlocation=? WHERE companionlocation=?', true, ['all', $name]);
		db_query('UPDATE ' . db_prefix('mounts') . ' SET mountlocation=? WHERE mountlocation=?', true, ['all', $name]);
		db_query('DELETE FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND value=?', true, ['villages', 'homecity', $name]);
		db_query('DELETE FROM ' . db_prefix('module_settings') . ' WHERE modulename=? AND setting=?', true, ['villages', 'newest-' . $name]);
		invalidatedatacache('modulesettings-villages');
		module_delete_objprefs('village', $id);
		db_query('DELETE FROM ' . db_prefix('villages_text') . ' WHERE villageid=?', true, [$id]);
		db_query('DELETE FROM ' . db_prefix('villages_block') . ' WHERE villageid=?', true, [$id]);
		db_query('DELETE FROM ' . db_prefix('villages_route') . ' WHERE fromid=? OR toid=?', true, [$id, $id]);
		db_query('DELETE FROM ' . db_prefix('villages_list') . ' WHERE villageid=?', true, [$id]);
		modulehook('villages-deleted', ['villageid' => $id, 'name' => $name, 'moved' => $moved]);
	});
	resurrection_image_forget(VILLAGES_UPLOAD_VILLAGE, $id);
	villages_editor_log('deleted village', $name);
	output("`^The village is deleted; `&%s`^ players were moved to the main village.`0`n`n", $moved);
}
