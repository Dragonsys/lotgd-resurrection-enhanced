<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/content_editor.php");

check_su_access(SU_EDIT_CREATURES);

// Creature object preferences are dispatched before the editor, as for mounts: an installed module, its declared
// preferences and typed values (lib/typed_editor.php). 1.1.2 wrote every posted key into the requested module.
if (($_GET['subop'] ?? '') === 'module') {
    require_once 'lib/typed_editor.php';
    try {
        $editorOp=\Resurrection\Http\Input::choice($_GET,'op',['edit','save'],'edit');
        $editorId=\Resurrection\Http\Input::integer($_GET,'creatureid',0,1);
        $editorModule=\Resurrection\Http\Input::string($_GET,'module');
        if (isset($_GET['objtype']) || isset($_GET['objid'])) throw new InvalidArgumentException();
        // In the staff shell, titled as its entry (Maintenance task 13).
        page_header('Creatures');
        require_once 'lib/superusernav.php';
        superusernav();
        resurrection_object_editor('creatures',$editorModule,$editorId,$editorOp==='save');
        page_footer();
    } catch (InvalidArgumentException|DomainException $error) { http_response_code(400); exit('Invalid or stale object preferences.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); http_response_code(500); exit('Preferences were not saved.'); }
    exit;
}

tlschema("creatures");

$creaturestats = array();

/**
 * The slot of a creature's picture (maintenance task 153, issue #223; lib/image_upload.php): where its forms post, how it is named in the
 * questions, and what players see while it has none of its own.
 * @param array<string, mixed> $row the creature's row
 * @return array<string, mixed>
 */
function creature_picture_slot(array $row): array {
	$cid = (int)$row['creatureid'];
	$name = full_sanitize((string)$row['creaturename']);
	return resurrection_image_slot('creature', $cid, \Resurrection\Ui\UploadedImage::PORTRAIT,
		['upload' => "staff/creatures.php?op=picture&creatureid=$cid", 'remove' => "staff/creatures.php?op=picturedel&creatureid=$cid", 'back' => "staff/creatures.php?op=edit&creatureid=$cid"],
		"Creatures", "the creature editor", sprintf_translate("%s (level %s, ID %s)", $name, $row['creaturelevel'], $cid), trim($name),
		translate_inline("Players see the picture the game has for it, or the one for its kind of creature."));
}

require_once 'lib/creatures.php';
for ($i=1;$i<18;$i++){
	$creaturestats[$i] = creature_stats($i);
}

try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'search', 'add', 'edit', 'save', 'del', 'picture', 'picturedel'], '');
	// 1.1.2's "Creature properties" link on an add form has an empty creatureid: it shows the add form again.
	$id = in_array($op, ['edit', 'del', 'picture', 'picturedel'], true) ? resurrection_content_id($_GET, 'creatureid', $op == 'edit') : 0;
	$level = resurrection_content_level();
	if (!$level) $level = 1;
	$q = $op == 'search' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? resurrection_content_text('q', RESURRECTION_TAUNT_BYTES, true) : '';
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the creature editor'); }

// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Creatures");

require_once("lib/superusernav.php");
superusernav();
require_once("lib/image_upload.php");

if ($op == "save"){
	[$id, $affected] = resurrection_creature_save($creaturestats);
	if ($affected) {
		output("`^Creature saved!`0`n");
	} else {
		output("`^Creature `\$not`^ saved!`0`n");
	}
	// Drop back into the editor for the saved creature.
	$op = "edit";
}elseif ($op=="del"){
	// Maintenance task 20: Delete asks on a page from the server first; Cancel goes back to the creature's level.
	require_once("lib/admin_table.php");
	resurrection_content_delete("creatures", "creatureid", "creatureid", "creature", "the creature editor", static function (array $row, array $intent) use ($level): void {
		$cid = (int)$row['creatureid'];
		resurrection_staff_question("staff/creatures.php?op=del&creatureid=$cid&level=$level", "Creatures", translate_inline("Delete this creature?"),
			sprintf_translate("%s (level %s, ID %s)", full_sanitize((string)$row['creaturename']), $row['creaturelevel'], $cid),
			[translate_inline("It is deleted for good, with its weapon and its messages. Players stop meeting it in the forest; a fight with it already under way ends as usual."),
			translate_inline("To have it in the game again, add it anew.")],
			translate_inline("Delete the creature"), "staff/creatures.php?level=" . (int)$row['creaturelevel'], $intent);
	});
	// Its picture goes with it (maintenance task 153).
	resurrection_image_forget('creature', $id);
	output("Creature deleted`n`n");
	$op="";
}elseif ($op=="picture" || $op=="picturedel"){
	// Maintenance task 153: a picture of the creature's own, uploaded here. Both are POSTs; removing and replacing ask first.
	$pictured = resurrection_content_row("creatures", "creatureid", $id);
	if ($pictured === null) resurrection_content_failure(new OutOfBoundsException('Creature not found.'), 'the creature editor');
	resurrection_image_say(resurrection_image_run(creature_picture_slot($pictured), $op == "picture" ? 'upload' : 'remove'));
	$op = "edit";
}
if ($op=="" || $op=="search"){
	if ($q > "") {
		// As in 1.1.2, % and _ in the search text match anything.
		$like = "%$q%";
		$rows = db_query("SELECT * FROM " . db_prefix("creatures") . " WHERE creaturename LIKE ? OR creatureweapon LIKE ? OR creaturelose LIKE ? OR createdby LIKE ? ORDER BY creaturelevel,creaturename", true, [$like, $like, $like, $like]);
	} else {
		$rows = db_query("SELECT * FROM " . db_prefix("creatures") . " WHERE creaturelevel=? ORDER BY creaturelevel,creaturename", true, [$level]);
	}
	// Maintenance task 16: the search above the list, as Accounts' (lib/account_list.php); the same form, field and address.
	require_once("lib/admin_table.php");
	addnav("","staff/creatures.php?op=search");
	rawoutput("<form action='staff/creatures.php?op=search' method='POST' class='rz-admin-search' role='search'><label for='q'>"
		. resurrection_admin_text(translate_inline("Find creatures by name, weapon, death message or author")) . "</label>"
		. "<span class='rz-admin-search-row'><input name='q' id='q' type='search' value=\"" . resurrection_admin_text($q) . "\">"
		. "<button type='submit' class='button'>" . resurrection_admin_text(translate_inline("Search")) . "</button></span></form>");
	rawoutput(resurrection_focus_marker('q'));

	// 1.1.2's "Level N: (M creatures)" links are one filter on the page, each level with its count; level=N still works.
	$levels = [];
	$sql1 = "SELECT count(creatureid) AS n,creaturelevel FROM " . db_prefix("creatures") . " group by creaturelevel order by creaturelevel";
	$result1 = db_query($sql1);
	while ($row = db_fetch_assoc($result1)) {
		$levels[] = [sprintf_translate("%s (%s)", $row['creaturelevel'], $row['n']), "staff/creatures.php?level={$row['creaturelevel']}", $q === '' && (int)$row['creaturelevel'] === $level];
	}
	rawoutput(resurrection_admin_filter(translate_inline("Creatures by level"), translate_inline("Level (creatures):"), $levels));
	// There is no reason to allow players to add creatures to level 17 and 18.
	// Players aren't supposed to stay at level 15 at all.
	if ($level <= 16) {
		addnav("Edit");
		addnav("Add a creature","staff/creatures.php?op=add&level=$level");
	}
	$idhead = translate_inline("ID");
	$name = translate_inline("Name");
	$lev = translate_inline("Level");
	$weapon = translate_inline("Weapon");
	$winmsg = translate_inline("Win message");
	$diemsg = translate_inline("Death message");
	$author = translate_inline("Author");
	$actions = translate_inline("Actions");
	$edit = translate_inline("Edit");
	$del = translate_inline("Delete");

	$count = count($rows);
	if ($q !== '') {
		$caption = sprintf_translate("Creatures matching %s, by level and name", $q);
		rawoutput(resurrection_admin_summary($count == 1 ? translate_inline("1 creature matches.") : sprintf_translate("%s creatures match.", $count)));
	} else {
		$caption = sprintf_translate("Creatures of level %s, by name", $level);
		rawoutput(resurrection_admin_summary($count == 1 ? sprintf_translate("1 creature at level %s.", $level) : sprintf_translate("%s creatures at level %s.", $count, $level)));
	}
	rawoutput(resurrection_admin_table_open($caption, [$idhead, $name, $lev, $weapon, $winmsg, $diemsg, $author, $actions]));
	addnav("","staff/creatures.php");
	if ($count === 0) rawoutput(resurrection_admin_empty($q !== '' ? translate_inline("No creature matches.") : translate_inline("No creature at this level."), 8));
	foreach ($rows as $i=>$row){
		$cid = (int)$row['creatureid'];
		$clevel = (int)$row['creaturelevel'];
		rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($idhead));
		output_notl("%s", $row['creatureid']);
		rawoutput("</td>" . resurrection_admin_cell($name, 'rz-cell-wrap'));
		output_notl("%s", $row['creaturename']);
		rawoutput("</td>" . resurrection_admin_cell($lev));
		output_notl("%s", $row['creaturelevel']);
		rawoutput("</td>" . resurrection_admin_cell($weapon, 'rz-cell-wrap'));
		output_notl("%s", $row['creatureweapon']);
		rawoutput("</td>" . resurrection_admin_cell($winmsg));
		output_notl("%s", $row['creaturewin']);
		rawoutput("</td>" . resurrection_admin_cell($diemsg));
		output_notl("%s", $row['creaturelose']);
		rawoutput("</td>" . resurrection_admin_cell($author, 'rz-cell-wrap'));
		output_notl("%s", $row['createdby']);
		rawoutput("</td>");
		// Edit, and Delete: the same protected POST, bound to the creature as listed; it asks on a page from the server first
		// (maintenance task 20).
		rawoutput(resurrection_admin_actions($actions) . resurrection_admin_link($edit, "staff/creatures.php?op=edit&creatureid=$cid")
			. resurrection_admin_post($del, "staff/creatures.php?op=del&creatureid=$cid&level=$clevel", resurrection_action_fields("creature-del-$cid", resurrection_content_context('del', $row)))
			. resurrection_admin_actions_close() . "</tr>");
	}
	rawoutput(resurrection_admin_table_close());
}else{
	require_once("lib/showform.php");
	if ($op=="edit" && $id){
		$row = resurrection_content_row("creatures", "creatureid", $id);
		if ($row === null) resurrection_content_failure(new OutOfBoundsException('Creature not found.'), 'the creature editor');
		$level = (int)$row['creaturelevel'];
		$context = resurrection_content_context('edit', $row);
		// showform() reads its text fields as strings; the columns are nullable.
		foreach (array_keys(RESURRECTION_CREATURE_TEXT) as $key) $row[$key] = (string)$row[$key];
	} else {
		$id = 0;
		$row = array("creatureid"=>0,"creaturelevel"=>$level);
		$context = resurrection_content_context('add', []);
	}
	addnav("Edit");
	addnav("Creature properties", "staff/creatures.php?op=edit&creatureid=".($id ?: ""));
	addnav("Add");
	addnav("Add Another Creature", "staff/creatures.php?op=add&level=$level");
	module_editor_navs("prefs-creatures", "staff/creatures.php?op=edit&subop=module&creatureid=$id&module=");
	$form = array(
		"Creature Properties,title",
		"creatureid"=>"Creature id,hidden",
		"creaturename"=>"Creature Name",
		"creatureweapon"=>"Weapon",
		"creaturewin"=>"Win Message (Displayed when the creature kills the player)",
		"creaturelose"=>"Death Message (Displayed when the creature is killed by the player)",
		// 18 to make a non-forest available monster
		// (ie, graveyard only)_
		"creaturelevel"=>"Level,range,1,18,1",
		"forest"=>"Creature is in forest?,bool",
		"graveyard"=>"Creature is in graveyard?,bool",
	);
	if ($session['user']['superuser'] & SU_MEGAUSER || $session['user']['superuser'] & SU_RAW_SQL) {
		$form["creatureaiscript"] = "Creature's A.I.,textarearesizeable";
	}
	rawoutput(resurrection_content_form("staff/creatures.php?op=save", "creature-edit-$id", $context));
	showform($form, $row);
	rawoutput("</form>");
	if ($id > 0) {
		rawoutput(resurrection_image_panel(creature_picture_slot($row)));
	} else {
		rawoutput("<p class='rz-form-note'>" . resurrection_admin_text(translate_inline("Save the creature first; its picture is added on its page afterwards.")) . "</p>");
	}
	addnav("Navigation");
	addnav("Return to the creature editor","staff/creatures.php?level=$level");
}
page_footer();
?>