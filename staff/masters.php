<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
// Initially written as a module by Chris Vorndran.
// Moved into core by JT Traub

require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/content_editor.php");

check_su_access(SU_EDIT_CREATURES);

tlschema("masters");

try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'edit', 'save', 'del', 'picture', 'picturedel'], '');
	// id 0 is a new master, as in 1.1.2; deleting and the picture's changes need one.
	$id = in_array($op, ['edit', 'save', 'del', 'picture', 'picturedel'], true) ? resurrection_content_id($_GET, 'id', !in_array($op, ['del', 'picture', 'picturedel'], true)) : 0;
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the masters editor'); }

// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Masters");
require_once("lib/superusernav.php");
superusernav();
require_once("lib/image_upload.php");

/**
 * The slot of a master's picture (maintenance task 153, issue #223; lib/image_upload.php), by the masters table's creatureid.
 * @param array<string, mixed> $row the master's row
 * @return array<string, mixed>
 */
function master_picture_slot(array $row): array {
	$mid = (int)$row['creatureid'];
	$name = full_sanitize(stripslashes((string)$row['creaturename']));
	return resurrection_image_slot('master', $mid, \Resurrection\Ui\UploadedImage::PORTRAIT,
		['upload' => "staff/masters.php?op=picture&id=$mid", 'remove' => "staff/masters.php?op=picturedel&id=$mid", 'back' => "staff/masters.php?op=edit&id=$mid"],
		"Masters", "the masters editor", sprintf_translate("%s (level %s, ID %s)", $name, $row['creaturelevel'], $mid), trim($name),
		translate_inline("Players see the picture the game has for it, or the one for its kind of creature."));
}

if ($op == "picture" || $op == "picturedel") {
	// Maintenance task 153: a picture of the master's own, uploaded here. Both are POSTs; removing and replacing ask first.
	$pictured = resurrection_content_row("masters", "creatureid", $id);
	if ($pictured === null) resurrection_content_failure(new OutOfBoundsException('Master not found.'), 'the masters editor');
	resurrection_image_say(resurrection_image_run(master_picture_slot($pictured), $op == "picture" ? 'upload' : 'remove'));
	$op = "edit";
}

if ($op == "del") {
	// Maintenance task 20: Delete asks on a page from the server first.
	require_once("lib/admin_table.php");
	resurrection_content_delete("masters", "creatureid", "id", "master", "the masters editor", static function (array $row, array $intent): void {
		$mid = (int)$row['creatureid'];
		resurrection_staff_question("staff/masters.php?op=del&id=$mid", "Masters", translate_inline("Delete this master?"),
			sprintf_translate("%s (level %s, ID %s)", full_sanitize(stripslashes((string)$row['creaturename'])), $row['creaturelevel'], $mid),
			[translate_inline("It is deleted for good, with its weapon and its lines."),
			translate_inline("If it is the only master at its level, players of that level find no master to challenge until another is added.")],
			translate_inline("Delete the master"), "staff/masters.php", $intent);
	});
	// Its picture goes with it (maintenance task 153).
	resurrection_image_forget('master', $id);
	output("`^Master deleted.`0");
	$op = "";
} elseif ($op == "save") {
	$name = resurrection_master_save($id);
	if ($id == 0) {
		output("`^Master %s`^ added.", $name);
	} else {
		output("`^Master %s`^ updated.", $name);
	}
	$op = "";
} elseif ($op == "edit") {
	addnav("Functions");
	addnav("Return to Masters Editor", "staff/masters.php");
	if ($id == 0) {
		$row = array(
			'creaturelevel'=>1,
			'creaturename'=>'',
			'creatureweapon'=>'',
			'creaturewin'=>'',
			'creaturelose'=>''
		);
		$context = resurrection_content_context('add', []);
	} else {
		// 1.1.2 drew an empty form for an unknown ID, whose save then updated nothing and said "updated".
		$row = resurrection_content_row("masters", "creatureid", $id);
		if ($row === null) resurrection_content_failure(new OutOfBoundsException('Master not found.'), 'the masters editor');
		$context = resurrection_content_context('edit', $row);
		foreach (['creaturelevel', 'creaturename', 'creatureweapon', 'creaturewin', 'creaturelose'] as $key) $row[$key] = (string)$row[$key];
	}
	rawoutput(resurrection_content_form("staff/masters.php?op=save&id=$id", "master-edit-$id", $context));
	resurrection_label_open('master-level');
	output("`^Master's level:`n");
	resurrection_label_close();
	rawoutput("<input".resurrection_control_id('master-level')." name='level' value='".htmlentities($row['creaturelevel'], ENT_QUOTES, getsetting("charset", "ISO-8859-1"))."' SIZE=5>");
	output_notl("`n");
	resurrection_label_open('master-name');
	output("`^Master's name:`n");
	resurrection_label_close();
	rawoutput("<input".resurrection_control_id('master-name')." name='name' value='".htmlentities($row['creaturename'], ENT_QUOTES, getsetting("charset", "ISO-8859-1"))."'>");
	output_notl("`n");
	resurrection_label_open('master-weapon');
	output("`^Master's weapon:`n");
	resurrection_label_close();
	rawoutput("<input".resurrection_control_id('master-weapon')." name='weapon' value='".htmlentities($row['creatureweapon'], ENT_QUOTES, getsetting("charset", "ISO-8859-1"))."'>");
	output_notl("`n");
	resurrection_label_open('master-lose');
	output("`^Master's speech when player wins:`n");
	resurrection_label_close();
	rawoutput("<textarea name='lose'".resurrection_control_id('master-lose')." rows='5' cols='30' class='input'>".htmlentities($row['creaturelose'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."</textarea>");
	output_notl("`n");
	resurrection_label_open('master-win');
	output("`^Master's speech when player loses:`n");
	resurrection_label_close();
	rawoutput("<textarea name='win'".resurrection_control_id('master-win')." rows='5' cols='30' class='input'>".htmlentities($row['creaturewin'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."</textarea>");
	output_notl("`n");
	$submit = translate_inline("Submit");
	rawoutput("<input type='submit' class='button' value='$submit'>");
	rawoutput("</form>");
	if ($id > 0) {
		rawoutput(resurrection_image_panel(master_picture_slot($row + ['creatureid' => $id])));
	} else {
		rawoutput("<p class='rz-form-note'>" . resurrection_admin_text(translate_inline("Save the master first; its picture is added on its page afterwards.")) . "</p>");
	}
	output_notl("`n`n");
	// Maintenance task 16: each code named by what lib/substitute.php gives (1.1.2 called %s "Subjective" and %o
	// "Objective", the wrong way round). The codes themselves are unchanged: the stored speeches depend on them.
	resurrection_substitution_help(translate_inline("The following codes are supported in both speeches (case matters):"), translate_inline("master"));
}

if ($op == "") {
	addnav("Functions");
	addnav("Refresh list", "staff/masters.php");
	addnav("Add master", "staff/masters.php?op=edit&id=0");
	$res = db_query("SELECT * FROM ".db_prefix("masters")." ORDER BY creaturelevel", true);
	// Maintenance task 16: a staff list (lib/admin_table.php), its actions named in one column; Delete asks on a page from
	// the server first (maintenance task 20).
	require_once("lib/admin_table.php");
	$actions = translate_inline("Actions");
	$edit = translate_inline("Edit");
	$del = translate_inline("Delete");
	$name = translate_inline("Name");
	$level = translate_inline ("Level");
	$lose = translate_inline("Speech when the player loses");
	$win = translate_inline("Speech when the player wins");
	$weapon = translate_inline("Weapon");
	rawoutput(resurrection_admin_table_open(translate_inline("Training masters, by level"), [$level, $name, $weapon, $win, $lose, $actions]));
	if (count($res) === 0) rawoutput(resurrection_admin_empty(translate_inline("No master."), 6));
	foreach ($res as $i=>$row) {
		$id = (int)$row['creatureid'];
		rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($level));
		output_notl("`%%s`0",$row['creaturelevel']);
		rawoutput("</td>" . resurrection_admin_cell($name, 'rz-cell-wrap'));
		output_notl("`#%s`0",stripslashes($row['creaturename']));
		rawoutput("</td>" . resurrection_admin_cell($weapon, 'rz-cell-wrap'));
		output_notl("`!%s`0",stripslashes($row['creatureweapon']));
		rawoutput("</td>" . resurrection_admin_cell($win));
		output_notl("`&%s`0",stripslashes($row['creaturelose']));
		rawoutput("</td>" . resurrection_admin_cell($lose));
		output_notl("`^%s`0",stripslashes($row['creaturewin']));
		rawoutput("</td>" . resurrection_admin_actions($actions) . resurrection_admin_link($edit, "staff/masters.php?op=edit&id=$id")
			. resurrection_admin_post($del, "staff/masters.php?op=del&id=$id", resurrection_action_fields("master-del-$id", resurrection_content_context('del', $row)))
			. resurrection_admin_actions_close() . "</tr>");
	}
	rawoutput(resurrection_admin_table_close());
	output("`n`#You can change the names, weapons and messages of all of the Training Masters.");
	output("It is suggested, that you do not toy around with this, unless you know what you are doing.`0`n");
}
page_footer();
?>