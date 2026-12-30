<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
// addnews ready
// mail ready
// translator ready
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/content_editor.php");

tlschema("taunt");

check_su_access(SU_EDIT_CREATURES);

try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'edit', 'save', 'del'], '');
	// An empty tauntid is a new taunt, as in 1.1.2; deleting needs one.
	$tauntid = resurrection_content_id($_GET, 'tauntid', $op != "del");
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the taunt editor'); }
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Taunts");
require_once("lib/superusernav.php");
superusernav();
if ($op=="edit"){
	addnav("Taunts");
	addnav("Return to the taunt editor","staff/taunt.php");
	if ($tauntid > 0){
		$row = resurrection_content_row("taunts", "tauntid", $tauntid);
		if ($row === null) resurrection_content_failure(new OutOfBoundsException('Taunt not found.'), 'the taunt editor');
		rawoutput(resurrection_content_form("staff/taunt.php?op=save&tauntid=$tauntid", "taunt-edit-$tauntid", resurrection_content_context('edit', $row)));
		require_once("lib/substitute.php");
		$badguy=array('creaturename'=>'Baron Munchausen', 'creatureweapon'=>'Bad Puns');
		// A stored taunt with a stray % is fatal in sprintf on PHP 8; show that instead of failing the editor.
		if (resurrection_taunt_formats((string)$row['taunt'])) {
			$taunt = substitute_array($row['taunt']);
			$taunt = call_user_func_array("sprintf_translate", $taunt);
			output("Preview: %s`0`n`n", $taunt);
		} else {
			output("`\$This taunt cannot be previewed: a percent sign that is not one of the codes below must be doubled.`0`n`n");
		}
	} else {
		$row = array('tauntid'=>0, 'taunt'=>"");
		rawoutput(resurrection_content_form("staff/taunt.php?op=save&tauntid=", "taunt-edit-0", resurrection_content_context('add', [])));
	}
	resurrection_label_open('taunt-text');
	output("Taunt: ");
	resurrection_label_close();
	rawoutput("<input name='taunt'".resurrection_control_id('taunt-text')." value=\"".HTMLEntities((string)$row['taunt'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='70'><br>");
	// Maintenance task 16: each code named by what lib/substitute.php gives (1.1.2 called %s "Subjective" and %o
	// "Objective", the wrong way round). The codes themselves are unchanged: the stored taunts depend on them.
	resurrection_substitution_help(translate_inline("The following codes are supported (case matters):"), translate_inline("monster"));
	$save = translate_inline("Save");
	rawoutput("<input type='submit' class='button' value='$save'>");
	rawoutput("</form>");
}else if($op=="del"){
	// Maintenance task 20: Delete asks on a page from the server first.
	require_once("lib/admin_table.php");
	resurrection_content_delete("taunts", "tauntid", "tauntid", "taunt", "the taunt editor", static function (array $row, array $intent): void {
		$tid = (int)$row['tauntid'];
		resurrection_staff_question("staff/taunt.php?op=del&tauntid=$tid", "Taunts", translate_inline("Delete this taunt?"), full_sanitize((string)$row['taunt']),
			[translate_inline("It is deleted for good: the monsters no longer say it when they kill a player.")],
			translate_inline("Delete the taunt"), "staff/taunt.php", $intent);
	});
	$op = "";
	httpset("op", "");
}else if($op=="save"){
	resurrection_taunt_save($tauntid);
	$op = "";
	httpset("op", "");
}
if ($op == "") {
	$sql = "SELECT * FROM " . db_prefix("taunts");
	$result = db_query($sql);
	// Maintenance task 16: a staff list (lib/admin_table.php), its actions named in one column; Delete asks on a page from
	// the server first (maintenance task 20).
	require_once("lib/admin_table.php");
	$t = translate_inline("Taunt");
	$auth = translate_inline("Author");
	$actions = translate_inline("Actions");
	$edit = translate_inline("Edit");
	$del = translate_inline("Delete");
	rawoutput(resurrection_admin_table_open(translate_inline("Taunts the monsters say when they kill a player"), [$t, $auth, $actions]));
	$number=db_num_rows($result);
	if ($number == 0) rawoutput(resurrection_admin_empty(translate_inline("No taunt."), 3));
	for ($i=0;$i<$number;$i++){
		$row=db_fetch_assoc($result);
		$id = (int)$row['tauntid'];
		rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($t));
		output_notl("%s", $row['taunt']);
		rawoutput("</td>" . resurrection_admin_cell($auth, 'rz-cell-wrap'));
		output_notl("%s", $row['editor']);
		rawoutput("</td>" . resurrection_admin_actions($actions) . resurrection_admin_link($edit, "staff/taunt.php?op=edit&tauntid=$id")
			. resurrection_admin_post($del, "staff/taunt.php?op=del&tauntid=$id", resurrection_action_fields("taunt-del-$id", resurrection_content_context('del', $row)))
			. resurrection_admin_actions_close() . "</tr>");
	}
	addnav("","staff/taunt.php?c=".httpget('c'));
	rawoutput(resurrection_admin_table_close());
	addnav("Taunts");
	addnav("Add a new taunt","staff/taunt.php?op=edit");
}
page_footer();
?>