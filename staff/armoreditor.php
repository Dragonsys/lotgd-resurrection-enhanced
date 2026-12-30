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

tlschema("armor");

$shop = resurrection_equipment_shop('armor');
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add', 'edit', 'save', 'del'], '');
	$armorlevel = resurrection_content_level();
	$id = $op == "edit" || $op == "del" ? resurrection_content_id($_GET, 'id') : 0;
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the armor editor'); }
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Armor");
require_once("lib/superusernav.php");
superusernav();
addnav("Armor Editor");
addnav("Armor Editor Home","staff/armoreditor.php?level=$armorlevel");

addnav("Add armor","staff/armoreditor.php?op=add&level=$armorlevel");
$values = array(1=>48,225,585,990,1575,2250,2790,3420,4230,5040,5850,6840,8010,9000,10350);
// Maintenance task 16: the list's caption and the form say which dragon kills; 1.1.2 printed a heading here.

$armorarray=array(
	"Armor,title",
	"armorid"=>"Armor ID,hidden",
	"armorname"=>"Armor Name",
	"defense"=>"Defense,range,1,15,1");
if($op=="edit" || $op=="add"){
	require_once("lib/admin_table.php");
	rawoutput(resurrection_admin_summary($armorlevel == 1 ? translate_inline("Armor for 1 dragon kill.") : sprintf_translate("Armor for %s dragon kills.", $armorlevel)));
	if ($op=="edit"){
		$row = resurrection_content_row("armor", "armorid", $id);
		if ($row === null) resurrection_content_failure(new OutOfBoundsException('Armor not found.'), 'the armor editor');
		$context = resurrection_content_context('edit', $row);
	}else{
		$rows = db_query("SELECT max(defense+1) AS defense FROM " . db_prefix("armor") . " WHERE level=?", true, [$armorlevel]);
		$row = $rows[0];
		$context = resurrection_content_context('add', [$armorlevel]);
	}
	// 1.1.2 posted to this URL with the hidden armor ID (none for an add); the form now carries the intent for
	// that row as shown, or for an add at this level.
	rawoutput(resurrection_content_form("staff/armoreditor.php?op=save&level=$armorlevel", 'armor-edit-' . $id, $context));
	showform($armorarray,$row);
	rawoutput("</form>");
}else if($op=="del"){
	// Maintenance task 20: Delete asks on a page from the server first; Cancel goes back to its dragon kills.
	require_once("lib/admin_table.php");
	resurrection_content_delete("armor", "armorid", "id", "armor", "the armor editor", static function (array $row, array $intent) use ($armorlevel): void {
		$rid = (int)$row['armorid'];
		resurrection_staff_question("staff/armoreditor.php?op=del&id=$rid&level=$armorlevel", "Armor", translate_inline("Delete this piece of armor?"),
			sprintf_translate("%s (defense %s, %s dragon kills, cost %s)", full_sanitize((string)$row['armorname']), $row['defense'], $row['level'], $row['value']),
			[translate_inline("It is deleted for good: the shop no longer sells it. Players who own it keep it."),
			translate_inline("To sell it again, add it anew.")],
			translate_inline("Delete the piece of armor"), "staff/armoreditor.php?level=" . (int)$row['level'], $intent);
	});
	$op = "";
	httpset("op", $op);
}else if($op=="save"){
	resurrection_equipment_editor_save($shop, $armorlevel, $values);
	$op = "";
	httpset("op", $op);
}
if ($op==""){
	// Maintenance task 16: 1.1.2's "Armor for N DKs" links are one filter on the page, each with its count;
	// level=N still works. A staff list (lib/admin_table.php), its actions named in one column; Delete asks on a
	// page from the server first (maintenance task 20).
	require_once("lib/admin_table.php");
	$sql = "SELECT max(level+1) AS level FROM " . db_prefix("armor");
	$res = db_query($sql);
	$row = db_fetch_assoc($res);
	$max = (int)$row['level'];
	$counts = [];
	foreach (db_query("SELECT level, count(*) AS n FROM " . db_prefix("armor") . " GROUP BY level") as $row) $counts[(int)$row['level']] = (int)$row['n'];
	$chips = [];
	for ($i=0;$i<=$max;$i++){
		$chips[] = [sprintf_translate("%s (%s)", $i, $counts[$i] ?? 0), "staff/armoreditor.php?level=$i", $i === $armorlevel];
	}
	rawoutput(resurrection_admin_filter(translate_inline("Armor by dragon kills"), translate_inline("Dragon kills (pieces of armor):"), $chips));
	$result = db_query("SELECT * FROM " . db_prefix("armor") . " WHERE level=? ORDER BY defense", true, [$armorlevel]);
	$name = translate_inline("Name");
	$cost = translate_inline("Cost");
	$defense = translate_inline("Defense");
	$level = translate_inline("Dragon kills");
	$actions = translate_inline("Actions");
	$edit = translate_inline("Edit");
	$del = translate_inline("Delete");
	$number=db_num_rows($result);
	rawoutput(resurrection_admin_summary($armorlevel == 1 ? sprintf_translate("%s pieces of armor for 1 dragon kill.", $number) : sprintf_translate("%s pieces of armor for %s dragon kills.", $number, $armorlevel)));
	rawoutput(resurrection_admin_table_open($armorlevel == 1 ? translate_inline("Armor for 1 dragon kill, by defense") : sprintf_translate("Armor for %s dragon kills, by defense", $armorlevel),
		[$name, $cost, $defense, $level, $actions]));
	if ($number == 0) rawoutput(resurrection_admin_empty(translate_inline("None for these dragon kills."), 5));
	for ($i=0;$i<$number;$i++){
		$row = db_fetch_assoc($result);
		$rowid = (int)$row['armorid'];
		rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($name, 'rz-cell-wrap'));
		output_notl("%s", $row['armorname']);
		rawoutput("</td>" . resurrection_admin_cell($cost));
		output_notl("%s", $row['value']);
		rawoutput("</td>" . resurrection_admin_cell($defense));
		output_notl("%s", $row['defense']);
		rawoutput("</td>" . resurrection_admin_cell($level));
		output_notl("%s", $row['level']);
		rawoutput("</td>" . resurrection_admin_actions($actions) . resurrection_admin_link($edit, "staff/armoreditor.php?op=edit&id=$rowid&level=$armorlevel")
			. resurrection_admin_post($del, "staff/armoreditor.php?op=del&id=$rowid&level=$armorlevel", resurrection_action_fields("armor-del-$rowid", resurrection_content_context('del', $row)))
			. resurrection_admin_actions_close() . "</tr>");
	}
	rawoutput(resurrection_admin_table_close());
}
page_footer();
?>