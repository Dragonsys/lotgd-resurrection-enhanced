<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
//Author: Lonny Luberts - 3/18/2005
//Heavily modified by JT Traub
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/content_editor.php");

check_su_access(SU_EDIT_USERS);

tlschema("retitle");

try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add', 'edit', 'save', 'delete', 'reset'], '');
	// A save without an ID (1.1.2's add form posts id=0) adds a title.
	$id = in_array($op, ['edit', 'delete'], true) ? resurrection_content_id($_GET, 'id') : ($op == 'save' ? resurrection_content_id($_GET, 'id', true) : 0);
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the title editor'); }
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Titles");
$editarray=array(
	"Titles,title",
	//"titleid"=>"Title Id,hidden",
	"dk"=>"Dragon Kills,int|0",
	// "ref"=>"Arbitrary Tag,int",
	"male"=>"Male Title,text|",
	"female"=>"Female Title,text|",
);
addnav("Other");
require_once("lib/superusernav.php");
superusernav();
addnav("Functions");

if ($op=="save") {
	// Ref is currently unused; it is saved as ''.
	if ($id == 0) {
		$note = "`^New title added.`0";
		$errnote = "`\$Unable to add title.`0";
	}else {
		$note = "`^Title modified.`0";
		$errnote = "`\$Unable to modify title.`0";
	}
	// 1.1.2 reported the affected row count, so saving a title unchanged shows the error note.
	if (resurrection_title_save($id) == 0) {
		output($errnote);
	} else {
		output($note);
	}
	$op = "";
} elseif ($op == "delete") {
	// Maintenance task 20: Delete asks on a page from the server first.
	require_once("lib/admin_table.php");
	resurrection_content_delete("titles", "titleid", "id", "title", "the title editor", static function (array $row, array $intent): void {
		$tid = (int)$row['titleid'];
		resurrection_staff_question("staff/titleedit.php?op=delete&id=$tid", "Titles", translate_inline("Delete this title?"),
			sprintf_translate("%s / %s (%s dragon kills)", full_sanitize((string)$row['male']), full_sanitize((string)$row['female']), $row['dk']),
			[translate_inline("It is deleted for good. Players who hold it keep it until their title next changes; from then on the game picks among the titles left.")],
			translate_inline("Delete the title"), "staff/titleedit.php", $intent);
	});
	output("`^Title deleted.`0");
	$op = "";
}

if ($op == ""){
	$sql = "SELECT * FROM ".db_prefix("titles")." ORDER BY dk, titleid";
	// Maintenance task 16: a staff list (lib/admin_table.php), its actions named in one column; Delete asks on a page from
	// the server first (maintenance task 20).
	// The page's title is its entry's (Titles); 1.1.2 also printed "-=Title Editor=-" over the list.
	require_once("lib/admin_table.php");
	$dks = translate_inline("Dragon kills");
	$mtit = translate_inline("Male title");
	$ftit = translate_inline("Female title");
	$actions = translate_inline("Actions");
	$edit = translate_inline("Edit");
	$del = translate_inline("Delete");
	$result = db_query($sql);
	rawoutput(resurrection_admin_table_open(translate_inline("Titles, by dragon kills"), [$dks, $mtit, $ftit, $actions]));
	if (db_num_rows($result) == 0) rawoutput(resurrection_admin_empty(translate_inline("No title."), 4));
	$i = 0;
	while($row = db_fetch_assoc($result)) {
		$id = (int)$row['titleid'];
		rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($dks));
		output_notl("`&%s`0",$row['dk']);
		rawoutput("</td>" . resurrection_admin_cell($mtit, 'rz-cell-wrap'));
		output_notl("`2%s`0",$row['male']);
		rawoutput("</td>" . resurrection_admin_cell($ftit, 'rz-cell-wrap'));
		output_notl("`6%s`0",$row['female']);
		rawoutput("</td>" . resurrection_admin_actions($actions) . resurrection_admin_link($edit, "staff/titleedit.php?op=edit&id=$id")
			. resurrection_admin_post($del, "staff/titleedit.php?op=delete&id=$id", resurrection_action_fields("title-del-$id", resurrection_content_context('del', $row)))
			. resurrection_admin_actions_close() . "</tr>");
		$i++;
	}
	rawoutput(resurrection_admin_table_close());
	//modulehook("titleedit", array());
	addnav("Functions");
	addnav("Add a Title", "staff/titleedit.php?op=add");
	addnav("Refresh List", "staff/titleedit.php");
	// Maintenance task 17: plain words (1.1.2's "Reset Users Titles"), with the key the link had; it opens the question first.
	addnav("e?Give players the titles of their dragon kills", "staff/titleedit.php?op=reset");
	title_help();
} elseif ($op=="edit" || $op=="add") {
	require_once("lib/showform.php");
	if ($op=="edit"){
		$row = resurrection_content_row("titles", "titleid", $id);
		if ($row === null) resurrection_content_failure(new OutOfBoundsException('Title not found.'), 'the title editor');
		$context = resurrection_content_context('edit', $row);
	} else {
		$row = array('titleid'=>0, 'male'=>'', 'female'=>'', 'dk'=>0);
		$id = 0;
		$context = resurrection_content_context('add', []);
	}
	rawoutput(resurrection_content_form("staff/titleedit.php?op=save&id=$id", "title-edit-$id", $context));
	showform($editarray,$row);
	rawoutput("</form>");
	addnav("Functions");
	addnav("Main Title Editor", "staff/titleedit.php");
	title_help();
} elseif ($op == "reset") {
	// 1.1.2 rebuilt every title on this GET link, in one unguarded pass. The link now shows the protected form;
	// the rebuild runs on its POST (resurrection_title_rebuild()).
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
		try { resurrection_content_fields([]); }
		catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the title editor'); }
		resurrection_consume_action('title-rebuild', resurrection_title_rebuild_context());
		output("`^Rebuilding all titles.`0`n`n");
		$rebuild = resurrection_title_rebuild();
		foreach ($rebuild['skipped'] as $name) {
			output("`\$Not changing `^%s`\$: the new name would be too long.`0`n", $name);
		}
		if ($rebuild['failed']) {
			output("`n`n`\$The rebuild stopped on a failure. %s of %s accounts were checked and %s changed; the rest were not changed.`0`n", $rebuild['checked'], $rebuild['total'], $rebuild['changed']);
			output("`\$Reset the titles again to finish.`0");
		} else {
			output("`n`n`^Done.`0");
		}
	} else {
		// Maintenance task 17: the link asks first, in plain words; nothing changes until the button is pressed.
		rawoutput("<h2>" . htmlspecialchars(translate_inline("Give every player the title of their dragon kills?"), ENT_QUOTES, 'UTF-8') . "</h2>");
		output("`^Every account whose title is not one of the titles for its number of dragon kills gets one of those titles, chosen at random, and its name is rebuilt around it. A custom title stays in the name. Accounts whose title already fits are not changed.`0`n`n");
	}
	if (!isset($rebuild) || $rebuild['failed']) {
		rawoutput(resurrection_content_form("staff/titleedit.php?op=reset", "title-rebuild", resurrection_title_rebuild_context()));
		$reset = translate_inline("Give players the titles of their dragon kills");
		addnav("", "staff/titleedit.php");
		rawoutput("<input type='submit' class='button' value='" . htmlspecialchars($reset, ENT_QUOTES, 'UTF-8') . "'> <a class='button' href='staff/titleedit.php'>" . htmlspecialchars(translate_inline("Cancel"), ENT_QUOTES, 'UTF-8') . "</a></form>");
	}
	addnav("Main Title Editor", "staff/titleedit.php");
}

function title_help()
{
	output("`#You can have multiple titles for a given dragon kill rank.");
	output("If you do, one of those titles will be chosen at random to give to the player when a title is assigned.`n`n");
	output("You can have gaps in the title order.");
	output("If you have a gap, the title given will be for the DK rank less than or equal to the players current number of DKs.`n");
}

page_footer();
?>