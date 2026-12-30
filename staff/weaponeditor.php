<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/showform.php");
require_once("lib/http.php");
require_once("lib/content_editor.php");

check_su_access(SU_EDIT_EQUIPMENT);

tlschema("weapon");

$shop = resurrection_equipment_shop('weapon');
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add', 'edit', 'save', 'del'], '');
	$weaponlevel = resurrection_content_level();
	$id = $op == "edit" || $op == "del" ? resurrection_content_id($_GET, 'id') : 0;
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the weapon editor'); }
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Weapons");
require_once("lib/superusernav.php");
superusernav();

addnav("Editor");
addnav("Weapon Editor Home","staff/weaponeditor.php?level=$weaponlevel");

addnav("Add a weapon","staff/weaponeditor.php?op=add&level=$weaponlevel");
$values = array(1=>48,225,585,990,1575,2250,2790,3420,4230,5040,5850,6840,8010,9000,10350);
// Maintenance task 16: the list's caption and the form say which dragon kills; 1.1.2 printed a heading here.

$weaponarray=array(
	"Weapon,title",
	"weaponid"=>"Weapon ID,hidden",
	"weaponname"=>"Weapon Name",
	"damage"=>"Damage,range,1,15,1");
if($op=="edit" || $op=="add"){
	require_once("lib/admin_table.php");
	rawoutput(resurrection_admin_summary($weaponlevel == 1 ? translate_inline("Weapons for 1 dragon kill.") : sprintf_translate("Weapons for %s dragon kills.", $weaponlevel)));
	if ($op=="edit"){
		$row = resurrection_content_row("weapons", "weaponid", $id);
		if ($row === null) resurrection_content_failure(new OutOfBoundsException('Weapon not found.'), 'the weapon editor');
		$context = resurrection_content_context('edit', $row);
	}else{
		$rows = db_query("SELECT max(damage+1) AS damage FROM " . db_prefix("weapons") . " WHERE level=?", true, [$weaponlevel]);
		$row = $rows[0];
		$context = resurrection_content_context('add', [$weaponlevel]);
	}
	// 1.1.2 posted to this URL with the hidden weapon ID (none for an add); the form now carries the intent for
	// that row as shown, or for an add at this level.
	rawoutput(resurrection_content_form("staff/weaponeditor.php?op=save&level=$weaponlevel", 'weapon-edit-' . $id, $context));
	showform($weaponarray,$row);
	rawoutput("</form>");
}else if($op=="del"){
	// Maintenance task 20: Delete asks on a page from the server first; Cancel goes back to its dragon kills.
	require_once("lib/admin_table.php");
	resurrection_content_delete("weapons", "weaponid", "id", "weapon", "the weapon editor", static function (array $row, array $intent) use ($weaponlevel): void {
		$rid = (int)$row['weaponid'];
		resurrection_staff_question("staff/weaponeditor.php?op=del&id=$rid&level=$weaponlevel", "Weapons", translate_inline("Delete this weapon?"),
			sprintf_translate("%s (damage %s, %s dragon kills, cost %s)", full_sanitize((string)$row['weaponname']), $row['damage'], $row['level'], $row['value']),
			[translate_inline("It is deleted for good: the shop no longer sells it. Players who own it keep it."),
			translate_inline("To sell it again, add it anew.")],
			translate_inline("Delete the weapon"), "staff/weaponeditor.php?level=" . (int)$row['level'], $intent);
	});
	$op = "";
	httpset("op", $op);
}else if($op=="save"){
	resurrection_equipment_editor_save($shop, $weaponlevel, $values);
	$op = "";
	httpset("op", $op);
}
if ($op==""){
	// Maintenance task 16: 1.1.2's "Weapons for N DKs" links are one filter on the page, each with its count;
	// level=N still works. A staff list (lib/admin_table.php), its actions named in one column; Delete asks on a
	// page from the server first (maintenance task 20).
	require_once("lib/admin_table.php");
	$sql = "SELECT max(level+1) AS level FROM " . db_prefix("weapons");
	$res = db_query($sql);
	$row = db_fetch_assoc($res);
	$max = (int)$row['level'];
	$counts = [];
	foreach (db_query("SELECT level, count(*) AS n FROM " . db_prefix("weapons") . " GROUP BY level") as $row) $counts[(int)$row['level']] = (int)$row['n'];
	$chips = [];
	for ($i=0;$i<=$max;$i++){
		$chips[] = [sprintf_translate("%s (%s)", $i, $counts[$i] ?? 0), "staff/weaponeditor.php?level=$i", $i === $weaponlevel];
	}
	rawoutput(resurrection_admin_filter(translate_inline("Weapons by dragon kills"), translate_inline("Dragon kills (weapons):"), $chips));
	$result = db_query("SELECT * FROM " . db_prefix("weapons") . " WHERE level=? ORDER BY damage", true, [$weaponlevel]);
	$name = translate_inline("Name");
	$cost = translate_inline("Cost");
	$damage = translate_inline("Damage");
	$level = translate_inline("Dragon kills");
	$actions = translate_inline("Actions");
	$edit = translate_inline("Edit");
	$del = translate_inline("Delete");
	$number=db_num_rows($result);
	rawoutput(resurrection_admin_summary($weaponlevel == 1 ? sprintf_translate("%s weapons for 1 dragon kill.", $number) : sprintf_translate("%s weapons for %s dragon kills.", $number, $weaponlevel)));
	rawoutput(resurrection_admin_table_open($weaponlevel == 1 ? translate_inline("Weapons for 1 dragon kill, by damage") : sprintf_translate("Weapons for %s dragon kills, by damage", $weaponlevel),
		[$name, $cost, $damage, $level, $actions]));
	if ($number == 0) rawoutput(resurrection_admin_empty(translate_inline("None for these dragon kills."), 5));
	for ($i=0;$i<$number;$i++){
		$row = db_fetch_assoc($result);
		$rowid = (int)$row['weaponid'];
		rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($name, 'rz-cell-wrap'));
		output_notl("%s", $row['weaponname']);
		rawoutput("</td>" . resurrection_admin_cell($cost));
		output_notl("%s", $row['value']);
		rawoutput("</td>" . resurrection_admin_cell($damage));
		output_notl("%s", $row['damage']);
		rawoutput("</td>" . resurrection_admin_cell($level));
		output_notl("%s", $row['level']);
		rawoutput("</td>" . resurrection_admin_actions($actions) . resurrection_admin_link($edit, "staff/weaponeditor.php?op=edit&id=$rowid&level=$weaponlevel")
			. resurrection_admin_post($del, "staff/weaponeditor.php?op=del&id=$rowid&level=$weaponlevel", resurrection_action_fields("weapon-del-$rowid", resurrection_content_context('del', $row)))
			. resurrection_admin_actions_close() . "</tr>");
	}
	rawoutput(resurrection_admin_table_close());
}
page_footer();
?>