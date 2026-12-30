<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
require_once dirname(__DIR__) . '/src/Security/ScalarState.php';
require_once dirname(__DIR__) . '/src/Compatibility/array_cursor.php';
// addnews ready
// mail ready
// translator ready

// hilarious copy of mounts.php
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/showform.php");

check_su_access(SU_EDIT_MOUNTS);

// Companion object preferences are dispatched before the editor, as for mounts and creatures: an installed module,
// its declared preferences and typed values (lib/typed_editor.php). 1.1.2 wrote every posted key into the module named
// in the URL.
if (($_GET['subop'] ?? '') === 'module') {
    require_once 'lib/typed_editor.php';
    try {
        $editorOp=\Resurrection\Http\Input::choice($_GET,'op',['edit','save'],'edit');
        $editorId=\Resurrection\Http\Input::integer($_GET,'id',0,1);
        $editorModule=\Resurrection\Http\Input::string($_GET,'module');
        if (isset($_GET['objtype']) || isset($_GET['objid'])) throw new InvalidArgumentException();
        // In the staff shell, titled as its entry (Maintenance task 13).
        page_header('Companions');
        require_once 'lib/superusernav.php';
        superusernav();
        resurrection_object_editor('companions',$editorModule,$editorId,$editorOp==='save');
        page_footer();
    } catch (InvalidArgumentException|DomainException $error) { http_response_code(400); exit('Invalid or stale object preferences.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); http_response_code(500); exit('Preferences were not saved.'); }
    exit;
}
require_once("lib/mount_companion_editor.php");

tlschema("companions");

try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add', 'edit', 'save', 'del', 'take', 'activate', 'deactivate'], '');
	// The list and the add form need no companion; a save without one adds (1.1.2's add form posts id=).
	$id = resurrection_content_id($_GET, 'id', in_array($op, ['', 'add', 'save'], true));
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the companion editor'); }

// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Companions");

require_once("lib/superusernav.php");
superusernav();

addnav("Companion Editor");
addnav("Add a companion","staff/companions.php?op=add");

// Every change is its protected POST form's (lib/mount_companion_editor.php); GET only displays.
if ($op=="deactivate"){
	// 1.1.2 dropped the cache entry "companionsdata-$id" here, a typo for the edit page's "companiondata-$id".
	resurrection_object_set_active('companions', 'companionid', 'companion', 'companionactive', $id, 0, 'the companion editor');
	$op="";
	httpset("op", "");
} elseif ($op=="activate"){
	resurrection_object_set_active('companions', 'companionid', 'companion', 'companionactive', $id, 1, 'the companion editor');
	$op="";
	httpset("op", "");
} elseif ($op=="del") {
	//drop the companion.
	resurrection_companion_delete($id);
	$op = "";
	httpset("op", "");
} elseif ($op=="take"){
	$taken = resurrection_companion_take($id);
	output("`\$Succesfully taken `^%s`\$ as companion.", $taken);
	$op = "";
	httpset("op", "");
} elseif ($op=="save"){
	$editing = $id > 0;
	[$id, $affected] = resurrection_companion_save($id);
	if ($affected>0){
		output("`^Companion saved!`0`n`n");
	}else{
		// 1.1.2 printed the SQL here.
		output("`^Companion `\$not`^ saved!`0`n`n");
	}
	if ($editing) {
		$op="edit";
	} else {
		$op = "";
	}
	httpset("op", $op);
}

if ($op==""){
	$sql = "SELECT * FROM " . db_prefix("companions") . " ORDER BY category, name";
	$result = db_query($sql);

	// Maintenance task 16: a staff list (lib/admin_table.php), one group a category, its actions named in one column.
	require_once("lib/admin_table.php");
	$name = translate_inline("Name");
	$cost = translate_inline("Cost");
	$actions = translate_inline("Actions");

	$edit = translate_inline("Edit");
	$del = translate_inline("Delete");
	$take = translate_inline("Take");
	$deac = translate_inline("Deactivate");
	$act = translate_inline("Activate");
	$first = translate_inline("Deactivate first to delete");

	rawoutput(resurrection_admin_table_open(translate_inline("Companions by category, then name"), [$name, $cost, $actions]));
	$cat = null;
	$count=0;
	if (db_num_rows($result) == 0) rawoutput(resurrection_admin_empty(translate_inline("No companion."), 3));
	$locs = resurrection_object_locations("camplocs");

	// 1.1.2 also counted into $companions here, copied from the mount list's owner count: that is the acting
	// superuser's own companion list, which the page then shows and saves (PHP 8 fails on it), and the delete
	// confirmation it fed was never shown.
	while ($row=db_fetch_assoc($result)) {
		$cid = (int)$row['companionid'];
		if ($cat!==$row['category']){
			rawoutput(resurrection_admin_group(sprintf_translate("Category: %s", full_sanitize((string)$row['category'])), 3));
			$cat = $row['category'];
			$count=0;
		}
		rawoutput(resurrection_admin_row($count) . resurrection_admin_cell($name, 'rz-cell-wrap'));
		output_notl("`&%s`0", $row['name']);
		// Maintenance task 16: a stored place the game lacks is named under the name, as the form shows it.
		$nowhere = resurrection_object_location_nowhere($locs, (string)$row['companionlocation']);
		if ($nowhere !== '') rawoutput("<span class='rz-cell-note'>" . resurrection_admin_text($nowhere) . "</span>");
		rawoutput("</td>" . resurrection_admin_cell($cost));
		output("`%%s gems`0, `^%s gold`0",$row['companioncostgems'], $row['companioncostgold']);
		rawoutput("</td>");
		// The 1.1.2 links, as protected forms bound to the companion as listed. Delete asks on a page from the server first
		// (maintenance task 20); an active companion
		// says in its row that it must be deactivated first.
		rawoutput(resurrection_admin_actions($actions) . resurrection_admin_link($edit, "staff/companions.php?op=edit&id=$cid"));
		if ($row['companionactive']) {
			rawoutput(resurrection_admin_post($deac, "staff/companions.php?op=deactivate&id=$cid", resurrection_action_fields("companion-deactivate-$cid", resurrection_object_action_context('deactivate', $row)))
				. resurrection_admin_note($first));
		} else {
			rawoutput(resurrection_admin_post($act, "staff/companions.php?op=activate&id=$cid", resurrection_action_fields("companion-activate-$cid", resurrection_object_action_context('activate', $row)))
				. resurrection_admin_post($del, "staff/companions.php?op=del&id=$cid", resurrection_action_fields("companion-del-$cid", resurrection_object_action_context('del', $row))));
		}
		rawoutput(resurrection_admin_post($take, "staff/companions.php?op=take&id=$cid", resurrection_action_fields("companion-take-$cid", resurrection_object_action_context('take', $row, resurrection_companion_take_state()))));
		rawoutput(resurrection_admin_actions_close() . "</tr>");
		$count++;
	}
	rawoutput(resurrection_admin_table_close());
	output("`nIf you wish to delete a companion, you have to deactivate it first.");
}elseif ($op=="add"){
	output("Add a companion:`n");
	addnav("Companion Editor Home","staff/companions.php");
	companionform(array(), resurrection_content_context('add', []));
}elseif ($op=="edit"){
	addnav("Companion Editor Home","staff/companions.php");
	$sql = "SELECT * FROM " . db_prefix("companions") . " WHERE companionid=?";
	$result = db_query_cached($sql, "companiondata-$id", 3600, [$id]);
	if (db_num_rows($result)<=0){
		output("`iThis companion was not found.`i");
	}else{
		addnav("Companion properties", "staff/companions.php?op=edit&id=$id");
		// Object preferences (subop=module) are the shared typed editor's, dispatched above.
		module_editor_navs("prefs-companions", "staff/companions.php?op=edit&subop=module&id=$id&module=");
		output("Companion Editor:`n");
		$row = db_fetch_assoc($result);
		$context = resurrection_content_context('edit', $row);
		// Stored abilities the abilities schema refuses are shown empty for repair; PHP 8 refused to turn their false into
		// the form's array.
		try { $row['abilities'] = \Resurrection\Game\CompanionState::abilities(\Resurrection\Security\ScalarState::read($row['abilities'])); }
		catch (DomainException $error) { $row['abilities'] = array(); }
		companionform($row, $context);
	}
}

function companionform($companion, $context){
	// Let's sanitize the data
	// 1.1.2 posted an empty flag for a new companion, which non-strict MySQL stored as 0 and strict SQL refuses.
	if (!isset($companion['companionactive'])) $companion['companionactive'] = 0;
	if (!isset($companion['name'])) $companion['name'] = "";
	if (!isset($companion['companionid'])) $companion['companionid'] = "";
	if (!isset($companion['description'])) $companion['description'] = "";
	if (!isset($companion['dyingtext'])) $companion['dyingtext'] = "";
	if (!isset($companion['jointext'])) $companion['jointext'] = "";
	if (!isset($companion['category'])) $companion['category'] = "";
	if (!isset($companion['companionlocation'])) $companion['companionlocation']  = 'all';
	if (!isset($companion['companioncostdks'])) $companion['companioncostdks']  = 0;

	if (!isset($companion['companioncostgems'])) $companion['companioncostgems']  = 0;
	if (!isset($companion['companioncostgold'])) $companion['companioncostgold']  = 0;

	if (!isset($companion['attack'])) $companion['attack'] = "";
	if (!isset($companion['attackperlevel'])) $companion['attackperlevel'] = "";
	if (!isset($companion['defense'])) $companion['defense'] = "";
	if (!isset($companion['defenseperlevel'])) $companion['defenseperlevel'] = "";
	if (!isset($companion['hitpoints'])) $companion['hitpoints'] = "";
	if (!isset($companion['maxhitpoints'])) $companion['maxhitpoints'] = "";
	if (!isset($companion['maxhitpointsperlevel'])) $companion['maxhitpointsperlevel'] = "";

	if (!isset($companion['abilities']['fight'])) $companion['abilities']['fight'] = 0;
	if (!isset($companion['abilities']['defend'])) $companion['abilities']['defend'] =  0;
	if (!isset($companion['abilities']['heal'])) $companion['abilities']['heal'] =  0;
	if (!isset($companion['abilities']['magic'])) $companion['abilities']['magic'] =  0;

	if (!isset($companion['cannotdie'])) $companion['cannotdie'] = 0;
	if (!isset($companion['cannotbehealed'])) $companion['cannotbehealed'] = 1;
	if (!isset($companion['allowinshades'])) $companion['allowinshades'] = 0;
	if (!isset($companion['allowinpvp'])) $companion['allowinpvp'] = 0;
	if (!isset($companion['allowintrain'])) $companion['allowintrain'] = 0;

	rawoutput(resurrection_content_form("staff/companions.php?op=save&id={$companion['companionid']}", "companion-edit-".(int)$companion['companionid'], $context));
	rawoutput("<input type='hidden' name='companion[companionactive]' value=\"".(int)$companion['companionactive']."\">");
	// Maintenance task 16: the form in groups under headings (the companion; strength; abilities; rules; costs), each a
	// label-and-field table (on a phone each label sits above its field, Phase 6 task 9). The same fields, names and save;
	// the yes-or-no fields were already checkboxes, each inside a label of its own, its tap target (Phase 6 task 8, S5).
	$charset = getsetting("charset", "ISO-8859-1");
	$group = static function (string $heading, string $id): void {
		rawoutput("<h3 class='rz-form-group' id='" . $id . "'>");
		output_notl("%s", translate_inline($heading));
		rawoutput("</h3><table width='100%' class='rz-stack'>");
	};
	$field = static function (string $label, string $id, string $control): void {
		rawoutput("<tr><td nowrap>");
		resurrection_label_open($id);
		output($label);
		resurrection_label_close();
		rawoutput("</td><td>" . $control . "</td></tr>");
	};
	$input = static fn (string $key, string $more = ''): string => "<input name='companion[$key]'".resurrection_control_id("companion-$key")." value=\"".htmlentities((string)$companion[$key], ENT_COMPAT, $charset)."\"$more>";
	// A field's row whose control is named "companion-<key>" (its label under the same id).
	$keyed = static function (string $label, string $key, string $control): void {
		rawoutput("<tr><td nowrap>");
		resurrection_label_open("companion-$key");
		output($label);
		resurrection_label_close();
		rawoutput("</td><td>" . $control . "</td></tr>");
	};
	$area = static fn (string $key): string => "<textarea cols='25' rows='5' name='companion[$key]'".resurrection_control_id("companion-$key").">".htmlentities($companion[$key], ENT_COMPAT, $charset)."</textarea>";
	$cost = static fn (string $key): string => "<input name='companion[$key]'".resurrection_control_id("companion-$key")." value=\"".htmlentities((string)(int)$companion[$key], ENT_COMPAT, $charset)."\">";
	$check = static fn (string $key): string => "<label><input type='checkbox' name='companion[$key]'".resurrection_control_id("companion-$key")." value='1'".($companion[$key]==true?" checked":"")."></label>";
	// An ability's level: its label and its choice under one id ("companion-abilities-<key>").
	$level = static function (string $label, string $key) use ($companion): void {
		rawoutput("<tr><td nowrap>");
		resurrection_label_open("companion-abilities-$key");
		output($label);
		resurrection_label_close();
		$out = "<select name='companion[abilities][$key]'".resurrection_control_id("companion-abilities-$key").">";
		for($i=0;$i<=30;$i++) $out .= "<option value='$i'".($companion['abilities'][$key]==$i?" selected":"").">$i</option>";
		rawoutput("</td><td>" . $out . "</select></td></tr>");
	};
	$note = static function (string $text): void {
		rawoutput("<tr><td colspan='2'>");
		output($text);
		rawoutput("</td></tr>");
	};

	$group("The companion", 'companion-group-companion');
	$keyed("Companion Name:", 'name', $input('name', " maxlength='50'"));
	$keyed("Companion Dyingtext:", 'dyingtext', $input('dyingtext'));
	$keyed("Companion Description:", 'description', $area('description'));
	$keyed("Companion join text:", 'jointext', $area('jointext'));
	$keyed("Companion Category:", 'category', $input('category', " maxlength='50'"));
	// Where the camps offer it: the village, the places modules add through camplocs, or everywhere
	// (lib/mount_companion_editor.php). A stored place the game lacks shows as available nowhere, named.
	$locs = resurrection_object_locations("camplocs");
	$field("Companion Availability:", 'companion-companionlocation', resurrection_object_location_select('companion[companionlocation]', 'companion-companionlocation', $locs, (string)$companion['companionlocation']));
	rawoutput("</table>");

	$group("Strength", 'companion-group-strength');
	$keyed("Maxhitpoints / Bonus per level:", 'maxhitpoints', $input('maxhitpoints') . " / " . resurrection_label_for('companion-maxhitpointsperlevel', "Bonus per level") . $input('maxhitpointsperlevel'));
	$keyed("Attack / Bonus per level:", 'attack', $input('attack') . " / " . resurrection_label_for('companion-attackperlevel', "Bonus per level") . $input('attackperlevel'));
	$keyed("Defense / Bonus per level:", 'defense', $input('defense') . " / " . resurrection_label_for('companion-defenseperlevel', "Bonus per level") . $input('defenseperlevel'));
	rawoutput("</table>");

	$group("Abilities", 'companion-group-abilities');
	$field("Fighter?:", 'fighter', "<label><input id='fighter' type='checkbox' name='companion[abilities][fight]' value='1'".($companion['abilities']['fight']==true?" checked":"")." data-rz-uncheck-other='defender'></label>");
	$field("Defender?:", 'defender', "<label><input id='defender' type='checkbox' name='companion[abilities][defend]' value='1'".($companion['abilities']['defend']==true?" checked":"")." data-rz-uncheck-other='fighter'></label>");
	$level("Healer level:", 'heal');
	$note("`iThis value determines the maximum amount of HP healed per round`i");
	$level("Magician?:", 'magic');
	$note("`iThis value determines the maximum amount of damage caused per round`i");
	rawoutput("</table>");

	$group("Rules", 'companion-group-rules');
	$field("Companion cannot die:", 'companion-cannotdie', $check('cannotdie'));
	$field("Companion cannot be healed:", 'companion-cannotbehealed', $check('cannotbehealed'));
	$field("Allow in shades:", 'companion-allowinshades', $check('allowinshades'));
	$field("Allow in PvP:", 'companion-allowinpvp', $check('allowinpvp'));
	$field("Allow in train:", 'companion-allowintrain', $check('allowintrain'));
	rawoutput("</table>");

	$group("Costs", 'companion-group-costs');
	$keyed("Companion Cost (DKs):", 'companioncostdks', $cost('companioncostdks'));
	$keyed("Companion Cost (Gems):", 'companioncostgems', $cost('companioncostgems'));
	$keyed("Companion Cost (Gold):", 'companioncostgold', $cost('companioncostgold'));
	rawoutput("</table>");
	$save = translate_inline("Save");
	rawoutput("<input type='submit' class='button' value='$save'></form>");
}

page_footer();
?>
