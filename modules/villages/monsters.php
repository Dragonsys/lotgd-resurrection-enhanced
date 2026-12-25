<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The road monsters in the Village Editor (maintenance task 150, issue #174; staff with the "edit users" flag): the list
 * by level, and adding, changing, switching on and off and deleting a monster. Every change is a POST with the page's token
 * and a one-use token of its own, and deleting asks first, on a page from the server. The monsters are kept in the
 * `villages_monsters` table: one list for every road.
 *
 * A monster that comes with the module (it has a slug, which is also the name of its picture) is never removed from the table
 * when staff delete it: it is marked deleted instead, so the install that runs with each new version of the module does not
 * store it again. A monster staff added is deleted for good.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../../lib/player_mutation.php';
require_once __DIR__ . '/../../lib/image_upload.php';
require_once __DIR__ . '/../../src/Ui/Art.php';

/** The numbers a monster has, with the column, the smallest and the largest a form may give (the position in the level's stats). */
const VILLAGES_MONSTER_NUMBERS = [
	'gold' => ['creaturegold', 0, 1000000, 0], 'exp' => ['creatureexp', 0, 1000000, 1], 'health' => ['creaturehealth', 1, 1000000, 2],
	'attack' => ['creatureattack', 0, 100000, 3], 'defense' => ['creaturedefense', 0, 100000, 4],
];

/** The monsters the editor shows, by their number: those staff have not deleted, by level. @return array<int, array<string, mixed>> */
function villages_monster_rows(): array {
	$rows = [];
	foreach (db_query('SELECT * FROM ' . db_prefix('villages_monsters') . ' WHERE deleted=0 ORDER BY creaturelevel,monsterid') as $row) {
		$rows[(int)$row['monsterid']] = $row;
	}
	return $rows;
}

/**
 * The form's values, cleaned, or the reason they cannot be used. A number left empty is what the game's forest creatures of the
 * monster's level have. The names and lines may hold colour codes, and no control character, markup or line break (only
 * spaces are trimmed, so a null byte or a line break at the end is refused, not dropped).
 * @param array<array-key, mixed> $post
 * @return array<string, int|string>|string the columns to store, or a sentence that says what is wrong
 */
function villages_monster_clean(array $post): array|string {
	foreach (['name', 'weapon', 'level', 'type', 'gold', 'exp', 'health', 'attack', 'defense', 'lose', 'win', 'active'] as $key) {
		if (!is_string($post[$key] ?? '')) return 'The form has a field a road monster does not have.';
	}
	$text = static function (string $key, int $limit, bool $required) use ($post): string|array {
		$value = trim((string)($post[$key] ?? ''), ' ');
		if (preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x1f\x7f<>]/', $value) === 1) return ['has a character a road monster cannot have'];
		if ($value === '' && $required) return ['is empty'];
		if (mb_strlen($value, 'UTF-8') > $limit) return ['is longer than ' . $limit . ' characters'];
		return $value;
	};
	$labels = ['name' => 'The name', 'weapon' => 'The weapon', 'lose' => 'The line shown when the player wins', 'win' => 'The line shown when the monster wins'];
	$values = [];
	foreach (['name' => ['creaturename', 50, true], 'weapon' => ['creatureweapon', 50, false], 'lose' => ['creaturelose', 120, false], 'win' => ['creaturewin', 120, false]] as $key => [$column, $limit, $required]) {
		$clean = $text($key, $limit, $required);
		if (is_array($clean)) return $labels[$key] . ' ' . $clean[0] . '.';
		$values[$column] = $clean;
	}
	$level = trim((string)($post['level'] ?? ''), ' ');
	if (preg_match('/\A[0-9]{1,2}\z/', $level) !== 1 || (int)$level < 1 || (int)$level > VILLAGES_MONSTER_MAX_LEVEL) {
		return 'The level has to be a whole number from 1 to ' . VILLAGES_MONSTER_MAX_LEVEL . '.';
	}
	$values['creaturelevel'] = (int)$level;
	$type = (string)($post['type'] ?? '');
	if (!in_array($type, \Resurrection\Ui\Art::CREATURE_TYPES, true)) return 'The creature type is not one of the types the game has.';
	$values['type'] = $type;
	foreach (VILLAGES_MONSTER_NUMBERS as $key => [$column, $min, $max, $position]) {
		$number = trim((string)($post[$key] ?? ''), ' ');
		if ($number === '') {
			$values[$column] = VILLAGES_MONSTER_STATS[$values['creaturelevel']][$position];
		} elseif (preg_match('/\A[0-9]{1,7}\z/', $number) !== 1 || (int)$number < $min || (int)$number > $max) {
			return 'The ' . $key . ' has to be a whole number from ' . $min . ' to ' . $max . ', or empty.';
		} else {
			$values[$column] = (int)$number;
		}
	}
	$values['active'] = (string)($post['active'] ?? '') === '1' ? 1 : 0;
	return $values;
}

/**
 * Stores a monster: a new one when $id is 0 (it has no slug), else changes the one that is there and keeps its slug and
 * whether it is deleted. Returns its number, or 0 when the one to change is not there. Call it inside the transaction.
 * @param array<string, int|string> $values villages_monster_clean()'s answer
 */
function villages_monster_save(int $id, array $values): int {
	$bound = [$values['creaturename'], $values['creatureweapon'], $values['creaturelose'], $values['creaturewin'], $values['creaturelevel'], $values['type'],
		$values['creaturegold'], $values['creatureexp'], $values['creaturehealth'], $values['creatureattack'], $values['creaturedefense'], $values['active']];
	if ($id === 0) {
		db_query('INSERT INTO ' . db_prefix('villages_monsters') . ' (creaturename,creatureweapon,creaturelose,creaturewin,creaturelevel,type,creaturegold,creatureexp,creaturehealth,creatureattack,creaturedefense,active)'
			. ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', true, $bound);
		return (int)db_insert_id();
	}
	if (db_query('SELECT monsterid FROM ' . db_prefix('villages_monsters') . ' WHERE monsterid=? AND deleted=0 FOR UPDATE', true, [$id]) === []) return 0;
	db_query('UPDATE ' . db_prefix('villages_monsters') . ' SET creaturename=?,creatureweapon=?,creaturelose=?,creaturewin=?,creaturelevel=?,type=?,creaturegold=?,creatureexp=?,creaturehealth=?,creatureattack=?,creaturedefense=?,active=? WHERE monsterid=?',
		true, [...$bound, $id]);
	return $id;
}

/**
 * Deletes a monster. One staff added is removed for good; one that comes with the module stays in the table, marked deleted
 * and switched off, so the install does not store it again. Returns whether there was a monster to delete. Call it inside
 * the transaction.
 */
function villages_monster_delete(int $id): bool {
	$rows = db_query('SELECT slug FROM ' . db_prefix('villages_monsters') . ' WHERE monsterid=? AND deleted=0 FOR UPDATE', true, [$id]);
	if ($rows === []) return false;
	if ($rows[0]['slug'] === null) db_query('DELETE FROM ' . db_prefix('villages_monsters') . ' WHERE monsterid=?', true, [$id]);
	else db_query('UPDATE ' . db_prefix('villages_monsters') . ' SET deleted=1,active=0 WHERE monsterid=?', true, [$id]);
	return true;
}

/** A debug line for a staff change to the monsters: what and which. */
function villages_monster_log(string $what, string $name): void {
	debuglog('Village Editor: ' . $what . ' road monster ' . $name);
}

/** The pages of the road monsters: `monsters` (the list), `monster-add`, `monster-edit`, `monster-save` and `monster-delete`. */
function villages_monsters_run(string $sub, int $id, bool $idgiven): void {
	check_su_access(SU_EDIT_USERS);
	$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	if (($idgiven && $id === 0) || (in_array($sub, ['monster-edit', 'monster-delete', 'monster-picture', 'monster-picture-remove'], true) && $id === 0) || (in_array($sub, ['monsters', 'monster-add'], true) && $id !== 0)) {
		villages_editor_refuse(400, 'Invalid village editor request. Nothing was changed.');
	}
	$rows = villages_monster_rows();
	if ($id > 0 && !isset($rows[$id])) villages_editor_refuse(404, 'That road monster does not exist. Nothing was changed.');
	if ($sub === 'monster-save' || $sub === 'monster-delete') {
		if (!$post) villages_editor_refuse(405, $sub === 'monster-delete' ? 'Deleting has to come from its form. Nothing was changed.' : 'That change has to come from its form. Nothing was changed.');
		resurrection_consume_action('villages-editor-' . $sub . '-' . $id, (string)$id);
	}
	require_once __DIR__ . '/../../lib/superusernav.php';
	require_once __DIR__ . '/../../lib/admin_table.php';
	page_header('Village Editor');
	superusernav();
	addnav('Village Editor');
	addnav('Add a village', 'runmodule.php?module=villages&op=editor&sub=add&admin=true');
	addnav('V?Village list', VILLAGES_EDITOR_LINK);
	addnav('Road monsters');
	addnav('M?Road monster list', VILLAGES_MONSTERS_LINK);
	addnav('Add a road monster', VILLAGES_MONSTER_ADD_LINK);
	if ($sub === 'monster-delete') {
		villages_monster_delete_page($id, $rows[$id]);
	} elseif ($sub === 'monster-save') {
		villages_monster_save_page($id);
	} elseif ($sub === 'monster-picture' || $sub === 'monster-picture-remove') {
		// Maintenance task 153 (issue #223): the monster's own picture, uploaded here. Both are POSTs; removing and replacing ask first.
		resurrection_image_say(resurrection_image_run(villages_monster_picture_slot($rows[$id]), $sub === 'monster-picture' ? 'upload' : 'remove'));
		$sub = 'monster-edit';
	}
	if ($sub === 'monster-add' || $sub === 'monster-edit') villages_monster_form($id > 0 ? $rows[$id] : null);
	else villages_monster_list(villages_monster_rows());
	page_footer();
}

/**
 * The slot of a road monster's picture (maintenance task 153, issue #223; lib/image_upload.php): where its forms post and how it is named.
 * @param array<string, mixed> $row the monster's row
 * @return array<string, mixed>
 */
function villages_monster_picture_slot(array $row): array {
	$id = (int)$row['monsterid'];
	$link = 'runmodule.php?module=villages&op=editor&id=' . $id . '&admin=true&sub=';
	return resurrection_image_slot(VILLAGES_UPLOAD_MONSTER, $id, \Resurrection\Ui\UploadedImage::PORTRAIT,
		['upload' => $link . 'monster-picture', 'remove' => $link . 'monster-picture-remove', 'back' => $link . 'monster-edit'],
		'Village Editor', 'the village editor', sprintf(translate_inline('%s (level %s, ID %s)'), (string)$row['creaturename'], (int)$row['creaturelevel'], $id),
		trim((string)$row['creaturename']), translate_inline('Players see the picture that came with it, or the one for its creature type.'));
}

/** @param array<int, array<string, mixed>> $rows */
function villages_monster_list(array $rows): void {
	$labels = ['ID', 'Name', 'Weapon', 'Type', 'Picture', 'State', 'Actions'];
	rawoutput(resurrection_admin_summary(count($rows) === 1 ? 'One road monster is stored.' : count($rows) . ' road monsters are stored.'));
	rawoutput(resurrection_admin_table_open(translate_inline('Road monsters, by level'), array_map('translate_inline', $labels)));
	$i = 0;
	$level = 0;
	foreach ($rows as $id => $row) {
		if ((int)$row['creaturelevel'] !== $level) {
			$level = (int)$row['creaturelevel'];
			rawoutput(resurrection_admin_group(sprintf_translate('Level %s', $level), count($labels)));
		}
		$picture = villages_monster_picture($row);
		$active = (int)$row['active'] === 1;
		rawoutput(resurrection_admin_row($i++) . resurrection_admin_cell(translate_inline('ID')));
		output_notl('%s', $id);
		rawoutput('</td>' . resurrection_admin_cell(translate_inline('Name'), 'rz-cell-wrap') . resurrection_admin_text((string)$row['creaturename']));
		rawoutput('</td>' . resurrection_admin_cell(translate_inline('Weapon'), 'rz-cell-wrap') . resurrection_admin_text((string)$row['creatureweapon']));
		rawoutput('</td>' . resurrection_admin_cell(translate_inline('Type')));
		output_notl('%s', translate_inline((string)$row['type']));
		rawoutput('</td>' . resurrection_admin_cell(translate_inline('Picture')));
		$uploaded = \Resurrection\Ui\UploadedImage::find(VILLAGES_UPLOAD_MONSTER, $id) !== null;
		output_notl('%s', translate_inline($uploaded ? 'Uploaded' : ($picture !== null && \Resurrection\Ui\Art::moduleFile($picture) !== null ? 'Its own' : 'By type')));
		rawoutput('</td>' . resurrection_admin_cell(translate_inline('State')));
		output_notl('%s', translate_inline($active ? 'On' : 'Off'));
		rawoutput('</td>' . resurrection_admin_actions(translate_inline('Actions'))
			. resurrection_admin_link(translate_inline('Edit'), 'runmodule.php?module=villages&op=editor&sub=monster-edit&id=' . $id . '&admin=true')
			. resurrection_admin_post(translate_inline('Delete'), 'runmodule.php?module=villages&op=editor&sub=monster-delete&id=' . $id . '&admin=true',
				resurrection_action_fields('villages-editor-monster-delete-' . $id, (string)$id))
			. resurrection_admin_actions_close() . '</tr>');
	}
	rawoutput(resurrection_admin_table_close());
	output("`n`7An ambush on a road meets one of the monsters that are on for the player's level, drawn by chance, the same for every road. A level with none that is on gets a creature of the forest of that level, and when there is none of those, a double of the player. A monster that came with the game stays deleted once you delete it, and a monster you add has no picture of its own until you upload one on its page, and shows the picture of its creature type until then.`0`n");
}

/**
 * The add and edit form. $row is the monster to change, or null for a new one.
 * @param array<string, mixed>|null $row
 */
function villages_monster_form(?array $row): void {
	$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$id = $row === null ? 0 : (int)$row['monsterid'];
	$row ??= ['creaturename' => '', 'creatureweapon' => '', 'creaturelevel' => 1, 'type' => 'humanoid', 'creaturelose' => '', 'creaturewin' => '', 'active' => 1];
	$url = 'runmodule.php?module=villages&op=editor&sub=monster-save' . ($id > 0 ? '&id=' . $id : '') . '&admin=true';
	addnav('', $url);
	output_notl('`&<h3>%s`0</h3>', $id > 0 ? translate_inline('Editing a road monster') : translate_inline('Adding a road monster'), true);
	$out = '<form method="POST" action="' . $h($url) . '">' . resurrection_action_fields('villages-editor-monster-save-' . $id, (string)$id);
	$out .= '<p><label for="vm-name">' . $h(translate_inline('Name (up to 50 characters)')) . '</label> <input id="vm-name" name="name" maxlength="50" value="' . $h((string)$row['creaturename']) . '"></p>';
	$out .= '<p><label for="vm-weapon">' . $h(translate_inline('Weapon (up to 50 characters)')) . '</label> <input id="vm-weapon" name="weapon" maxlength="50" value="' . $h((string)$row['creatureweapon']) . '"></p>';
	$out .= '<p><label for="vm-level">' . $h(translate_inline('Level')) . '</label> <select id="vm-level" name="level">';
	for ($level = 1; $level <= VILLAGES_MONSTER_MAX_LEVEL; $level++) {
		$out .= '<option value="' . $level . '"' . ((int)$row['creaturelevel'] === $level ? ' selected' : '') . '>' . $level . '</option>';
	}
	$out .= '</select></p>';
	$out .= '<p><label for="vm-type">' . $h(translate_inline('Creature type (its picture, when it has none of its own)')) . '</label> <select id="vm-type" name="type">';
	foreach (\Resurrection\Ui\Art::CREATURE_TYPES as $type) {
		$out .= '<option value="' . $h($type) . '"' . ((string)$row['type'] === $type ? ' selected' : '') . '>' . $h(translate_inline($type)) . '</option>';
	}
	$out .= '</select></p>';
	foreach (['gold' => 'Gold', 'exp' => 'Experience', 'health' => 'Health', 'attack' => 'Attack', 'defense' => 'Defense'] as $key => $label) {
		[$column, $min, $max] = VILLAGES_MONSTER_NUMBERS[$key];
		$out .= '<p><label for="vm-' . $key . '">' . $h(translate_inline($label)) . '</label> <input id="vm-' . $key . '" name="' . $key . '" type="number" min="' . $min . '" max="' . $max . '" value="'
			. ($id > 0 ? (int)$row[$column] : '') . '"></p>';
	}
	$out .= '<p>' . $h(translate_inline('Leave a number empty and the monster gets what the game\'s forest creatures of its level have; the table below lists them.')) . '</p>';
	$out .= '<p><label for="vm-lose">' . $h(translate_inline('The line the player reads after beating it (up to 120 characters)')) . '</label> <input id="vm-lose" name="lose" maxlength="120" value="' . $h((string)$row['creaturelose']) . '"></p>';
	$out .= '<p><label for="vm-win">' . $h(translate_inline('The line the player reads when it beats them (up to 120 characters)')) . '</label> <input id="vm-win" name="win" maxlength="120" value="' . $h((string)$row['creaturewin']) . '"></p>';
	$out .= '<p><label><input type="checkbox" name="active" value="1"' . ((int)$row['active'] === 1 ? ' checked' : '') . '> ' . $h(translate_inline('On: an ambush can meet it')) . '</label></p>';
	$out .= '<p><button type="submit" class="' . resurrection_button_class(true) . '">' . $h(translate_inline('Save the road monster')) . '</button></p></form>';
	rawoutput($out);
	// Maintenance task 153 (issue #223): its own picture, shown in the fight in place of its creature type's.
	if ($id > 0) rawoutput(resurrection_image_panel(villages_monster_picture_slot($row)));
	else rawoutput('<p class="rz-form-note">' . $h(translate_inline('Save the road monster first; its picture is added on its page afterwards.')) . '</p>');
	rawoutput(resurrection_admin_table_open(translate_inline('What the forest\'s creatures have, by level'), array_map('translate_inline', ['Level', 'Gold', 'Experience', 'Health', 'Attack', 'Defense'])));
	$i = 0;
	foreach (VILLAGES_MONSTER_STATS as $level => $stats) {
		rawoutput(resurrection_admin_row($i++) . resurrection_admin_cell(translate_inline('Level')));
		output_notl('%s', $level);
		foreach (['Gold', 'Experience', 'Health', 'Attack', 'Defense'] as $position => $label) {
			rawoutput('</td>' . resurrection_admin_cell(translate_inline($label)));
			output_notl('%s', $stats[$position]);
		}
		rawoutput('</td></tr>');
	}
	rawoutput(resurrection_admin_table_close());
}

/** Saves the form. It ends the request with a refusal when the values cannot be used. */
function villages_monster_save_page(int $id): void {
	$allowed = ['csrf_token', 'action_token', 'name', 'weapon', 'level', 'type', 'gold', 'exp', 'health', 'attack', 'defense', 'lose', 'win', 'active'];
	if (array_diff(array_keys($_POST), $allowed) !== [] || array_diff(array_keys($_GET), ['module', 'op', 'sub', 'id', 'admin']) !== []) {
		villages_editor_refuse(400, 'Invalid road monster fields. Nothing was changed.');
	}
	$values = villages_monster_clean($_POST);
	if (is_string($values)) villages_editor_refuse(400, 'The road monster cannot be saved: ' . $values . ' Nothing was changed.');
	$saved = 0;
	try {
		resurrection_player_mutation(static function () use (&$saved, $id, $values) {
			$saved = villages_monster_save($id, $values);
		});
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		villages_editor_refuse(500, 'The road monster was not saved. Nothing was changed.');
	}
	if ($saved === 0) villages_editor_refuse(409, 'That road monster is gone. Nothing was changed.');
	villages_monster_log($id === 0 ? 'added' : 'changed', (string)$values['creaturename']);
	output("`^The road monster is saved.`0`n`n");
}

/**
 * Deletes a monster once staff have said yes on a page from the server.
 * @param array<string, mixed> $row
 */
function villages_monster_delete_page(int $id, array $row): void {
	$bundled = $row['slug'] !== null;
	resurrection_staff_question('runmodule.php?module=villages&op=editor&sub=monster-delete&id=' . $id . '&admin=true', 'Village Editor', translate_inline('Delete this road monster?'),
		sprintf(translate_inline('%s (level %s, ID %s)'), (string)$row['creaturename'], (int)$row['creaturelevel'], $id),
		[$bundled
			? translate_inline('It came with the game. It is taken out of the list of road monsters and stays out: a later upgrade of the module does not bring it back.')
			: translate_inline('It is deleted for good.')],
		translate_inline('Delete the road monster'), VILLAGES_MONSTERS_LINK, ['villages-editor-monster-delete-' . $id, (string)$id]);
	$gone = false;
	try {
		resurrection_player_mutation(static function () use ($id, &$gone) {
			$gone = villages_monster_delete($id);
		});
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		villages_editor_refuse(500, 'The road monster was not deleted. Nothing was changed.');
	}
	if (!$gone) villages_editor_refuse(409, 'That road monster is gone. Nothing was changed.');
	resurrection_image_forget(VILLAGES_UPLOAD_MONSTER, $id);
	villages_monster_log('deleted', (string)$row['creaturename']);
	output("`^The road monster is deleted.`0`n`n");
}
