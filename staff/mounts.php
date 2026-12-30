<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
require_once dirname(__DIR__) . '/src/Security/ScalarState.php';
require_once dirname(__DIR__) . '/src/Game/BuffState.php';
require_once dirname(__DIR__) . '/src/Compatibility/array_cursor.php';
// addnews ready
// mail ready
// translator ready
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/showform.php");

// Shared object preferences are dispatched before all legacy mount-editor branches.
if (($_GET['subop'] ?? '') === 'module') {
    require_once 'lib/typed_editor.php';
    check_su_access(SU_EDIT_MOUNTS);
    try {
        $editorOp=\Resurrection\Http\Input::choice($_GET,'op',['edit','save'],'edit');
        $editorId=\Resurrection\Http\Input::integer($_GET,'id',0,1);
        $editorModule=\Resurrection\Http\Input::string($_GET,'module');
        if (isset($_GET['objtype']) || isset($_GET['objid'])) throw new InvalidArgumentException();
        // In the staff shell, titled as its entry (Maintenance task 13).
        page_header('Mounts');
        require_once 'lib/superusernav.php';
        superusernav();
        resurrection_object_editor('mounts',$editorModule,$editorId,$editorOp==='save');
        page_footer();
    } catch (InvalidArgumentException|DomainException $error) { http_response_code(400); exit('Invalid or stale object preferences.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); http_response_code(500); exit('Preferences were not saved.'); }
    exit;
}
require_once("lib/mount_companion_editor.php");

$op = httpget('op');

if ($op=="xml") {
	// The owner lookup (the list's owner count). 1.1.2 answered it before the editor's SU_EDIT_MOUNTS check, so
	// only forced navigation stood in front of it, and pasted the id into the SQL. It is the editor's own lookup:
	// it needs the editor's flag and a mount ID.
	check_su_access(SU_EDIT_MOUNTS);
	try {
		$id = resurrection_content_id($_GET, 'id');
	} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the mount editor'); }
	header("Content-Type: text/xml");
	$r = db_query("select name from " . db_prefix("accounts") . " where hashorse=?", true, [$id]);
	echo("<xml>");
	while($row = db_fetch_assoc($r)) {
		echo("<name name=\"");
		echo(urlencode(appoencode("`0{$row['name']}")));
		echo("\"/>");
	}
	if (db_num_rows($r) == 0) {
		echo("<name name=\"" . translate_inline("NONE") . "\"/>");
	}
	echo("</xml>");
	exit();
}


check_su_access(SU_EDIT_MOUNTS);

tlschema("mounts");

try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add', 'edit', 'save', 'del', 'give', 'activate', 'deactivate', 'picture', 'picturedel'], '');
	// The list and the add form need no mount; a save without one adds (1.1.2's add form posts id=).
	$id = resurrection_content_id($_GET, 'id', in_array($op, ['', 'add', 'save'], true));
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the mount editor'); }

// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Mounts");

require_once("lib/superusernav.php");
superusernav();
require_once("lib/image_upload.php");

/**
 * The slot of a mount's picture (maintenance task 153, issue #223; lib/image_upload.php), by mountid.
 * @param array<string, mixed> $row the mount's row
 * @return array<string, mixed>
 */
function mount_picture_slot(array $row): array {
	$mid = (int)$row['mountid'];
	$name = trim(full_sanitize((string)$row['mountname']));
	return resurrection_image_slot('mount', $mid, \Resurrection\Ui\UploadedImage::PORTRAIT,
		['upload' => "staff/mounts.php?op=picture&id=$mid", 'remove' => "staff/mounts.php?op=picturedel&id=$mid", 'back' => "staff/mounts.php?op=edit&id=$mid"],
		"Mounts", "the mount editor", sprintf_translate("%s (%s)", $name, full_sanitize((string)$row['mountcategory'])), $name,
		translate_inline("Players see the picture the game has for it, or the one for its category."));
}

addnav("Mount Editor");
addnav("Add a mount","staff/mounts.php?op=add");

// Every change is its protected POST form's (lib/mount_companion_editor.php); GET only displays.
if ($op=="deactivate"){
	resurrection_object_set_active('mounts', 'mountid', 'mount', 'mountactive', $id, 0, 'the mount editor');
	$op="";
	httpset("op", "");
} elseif ($op=="activate"){
	resurrection_object_set_active('mounts', 'mountid', 'mount', 'mountactive', $id, 1, 'the mount editor');
	$op="";
	httpset("op", "");
} elseif ($op=="del") {
	//refund for anyone who has a mount of this type, and drop the mount.
	resurrection_mount_delete($id);
	$op = "";
	httpset("op", "");
} elseif ($op=="give") {
	resurrection_mount_give($id);
	$op="";
	httpset("op", "");
} elseif ($op=="picture" || $op=="picturedel") {
	// Maintenance task 153: a picture of the mount's own, uploaded here. Both are POSTs; removing and replacing ask first.
	$pictured = resurrection_content_row("mounts", "mountid", $id);
	if ($pictured === null) resurrection_content_failure(new OutOfBoundsException('Mount not found.'), 'the mount editor');
	resurrection_image_say(resurrection_image_run(mount_picture_slot($pictured), $op == "picture" ? 'upload' : 'remove'));
	$op = "edit";
	httpset("op", "edit");
}elseif ($op=="save"){
	$editing = $id > 0;
	[$id, $affected] = resurrection_mount_save($id);
	if ($affected>0){
		output("`^Mount saved!`0`n");
	}else{
		// 1.1.2 printed the SQL here.
		output("`^Mount `\$not`^ saved!`0`n");
	}
	if ($editing) {
		$op="edit";
	} else {
		$op = "";
	}
	httpset("op", $op);
}

if ($op==""){
	$sql = "SELECT count(acctid) AS c, hashorse FROM ".db_prefix("accounts")." GROUP BY hashorse";
	$result = db_query($sql);
	$mounts = array();
	while ($row = db_fetch_assoc($result)){
		$mounts[$row['hashorse']] = $row['c'];
	}
	// Maintenance task 16: a staff list (lib/admin_table.php), one group a category, its actions named in one column.
	// The Owners column names the owners (the first five by login, then how many more), each linked to its account for
	// staff who may open Accounts, as the bans' Affects does. 1.1.2's count link, which loaded the names from the xml
	// address, is gone; that address still answers (each row registers it, as the link did).
	require_once("lib/admin_table.php");
	$sql = "SELECT * FROM " . db_prefix("mounts") . " ORDER BY mountcategory, mountcostgems, mountcostgold";
	$name = translate_inline("Name");
	$cost = translate_inline("Cost");
	$feat = translate_inline("Features");
	$owners = translate_inline("Owners");
	$actions = translate_inline("Actions");

	$edit = translate_inline("Edit");
	$give = translate_inline("Give");
	$del = translate_inline("Delete");
	$deac = translate_inline("Deactivate");
	$act = translate_inline("Activate");
	$first = translate_inline("Deactivate first to delete");

	$linked = ($session['user']['superuser'] & SU_EDIT_USERS) == SU_EDIT_USERS;

	rawoutput(resurrection_admin_table_open(translate_inline("Mounts by category, cheapest first"), [$name, $cost, $feat, $owners, $actions]));
	$result = db_query($sql);
	$cat = null;
	$count=0;

	$number=db_num_rows($result);
	if ($number == 0) rawoutput(resurrection_admin_empty(translate_inline("No mount."), 5));
	$locs = resurrection_object_locations("stablelocs");
	for ($i=0;$i<$number;$i++){
		$row = db_fetch_assoc($result);
		$mid = (int)$row['mountid'];
		if ($cat!==$row['mountcategory']){
			rawoutput(resurrection_admin_group(sprintf_translate("Category: %s", full_sanitize((string)$row['mountcategory'])), 5));
			$cat = $row['mountcategory'];
			$count=0;
		}
		if (isset($mounts[$row['mountid']])) {
			$mounts[$row['mountid']] = (int)$mounts[$row['mountid']];
		} else {
			$mounts[$row['mountid']] = 0;
		}
		rawoutput(resurrection_admin_row($count) . resurrection_admin_cell($name, 'rz-cell-wrap'));
		output_notl("`&%s`0", $row['mountname']);
		// Maintenance task 16: a stored place the game lacks is named under the name, as the form shows it.
		$nowhere = resurrection_object_location_nowhere($locs, (string)$row['mountlocation']);
		if ($nowhere !== '') rawoutput("<span class='rz-cell-note'>" . resurrection_admin_text($nowhere) . "</span>");
		rawoutput("</td>" . resurrection_admin_cell($cost));
		output("`%%s gems`0, `^%s gold`0",$row['mountcostgems'], $row['mountcostgold']);
		rawoutput("</td>" . resurrection_admin_cell($feat));
		$features = array("FF"=>$row['mountforestfights']);
		$args = array("id"=>$row['mountid'],"features"=>&$features);
		$args = modulehook("mountfeatures", $args);
		reset($features);
		$mcount = 1;
		$max = count($features);
		foreach ($features as $fname=>$fval) {
			$fname = translate_inline($fname);
			output_notl("%s: %s%s", $fname,  $fval, ($mcount==$max?"":", "));
			$mcount++;
		}
		rawoutput("</td>" . resurrection_admin_cell($owners));
		addnav("", "staff/mounts.php?op=xml&id=".$mid);
		$named = resurrection_mount_owner_names($mid);
		if ($mounts[$row['mountid']] === 0) {
			output("No owner");
		} else {
			rawoutput("<ul class='rz-affects'>");
			foreach ($named as $owner) {
				$link = "staff/user.php?op=edit&userid=" . (int)$owner['acctid'];
				rawoutput("<li>");
				if ($linked) {
					addnav("", $link);
					rawoutput("<a href='$link'>");
				}
				output_notl("`&%s`0", $owner['name']);
				if ($linked) rawoutput("</a>");
				rawoutput("</li>");
			}
			rawoutput("</ul>");
			if ($mounts[$row['mountid']] > count($named)) {
				output("and %s more", $mounts[$row['mountid']] - count($named));
			}
		}
		rawoutput("</td>");
		// The 1.1.2 links, as protected forms bound to the mount as listed (and, for Delete, its owner count). Delete asks
		// first; an active mount says in its row that it must be deactivated first.
		rawoutput(resurrection_admin_actions($actions) . resurrection_admin_link($edit, "staff/mounts.php?op=edit&id=$mid")
			. resurrection_admin_post($give, "staff/mounts.php?op=give&id=$mid", resurrection_action_fields("mount-give-$mid", resurrection_object_action_context('give', $row, resurrection_mount_give_state()))));
		if ($row['mountactive']) {
			rawoutput(resurrection_admin_post($deac, "staff/mounts.php?op=deactivate&id=$mid", resurrection_action_fields("mount-deactivate-$mid", resurrection_object_action_context('deactivate', $row)))
				. resurrection_admin_note($first));
		} else {
			rawoutput(resurrection_admin_post($act, "staff/mounts.php?op=activate&id=$mid", resurrection_action_fields("mount-activate-$mid", resurrection_object_action_context('activate', $row)))
				. resurrection_admin_post($del, "staff/mounts.php?op=del&id=$mid", resurrection_action_fields("mount-del-$mid", resurrection_object_action_context('del', $row, ['owners'=>$mounts[$row['mountid']]]))));
		}
		rawoutput(resurrection_admin_actions_close() . "</tr>");
		$count++;
	}
	rawoutput(resurrection_admin_table_close());
	output("`nIf you wish to delete a mount, you have to deactivate it first.");
	output("If there are any owners of the mount when it is deleted, they will no longer have a mount, but they will get a FULL refund of the price of the mount at the time of deletion.");
}elseif ($op=="add"){
	output("Add a mount:`n");
	addnav("Mount Editor Home","staff/mounts.php");
	mountform(array(), resurrection_content_context('add', []));
	rawoutput("<p class='rz-form-note'>" . resurrection_admin_text(translate_inline("Save the mount first; its picture is added on its page afterwards.")) . "</p>");
}elseif ($op=="edit"){
	addnav("Mount Editor Home","staff/mounts.php");
	$sql = "SELECT * FROM " . db_prefix("mounts") . " WHERE mountid=?";
	$result = db_query_cached($sql, "mountdata-$id", 3600, [$id]);
	if (db_num_rows($result)<=0){
		output("`iThis mount was not found.`i");
	}else{
		addnav("Mount properties", "staff/mounts.php?op=edit&id=$id");
		// Object preferences (subop=module) are the shared typed editor's, dispatched above.
		module_editor_navs("prefs-mounts", "staff/mounts.php?op=edit&subop=module&id=$id&module=");
		// Maintenance task 17: 1.1.2's stray "Mount Editor:" line above the form's first group, The mount, is gone.
		$row = db_fetch_assoc($result);
		$context = resurrection_content_context('edit', $row);
		// A stored buff the mount buff schema refuses is shown empty for repair: PHP 8 refused to turn a malformed
		// value into the form's array, and the form's fields are text.
		$buff=\Resurrection\Security\ScalarState::read($row['mountbuff']);
		try { \Resurrection\Game\BuffState::mount($buff, $session['user']); }
		catch (DomainException $error) { $buff = array(); }
		$row['mountbuff']=$buff;
		mountform($row, $context);
		rawoutput(resurrection_image_panel(mount_picture_slot($row)));
	}
}

function mountform($mount, $context){
	// Let's sanitize the data
	if (!isset($mount['mountname'])) $mount['mountname'] = "";
	if (!isset($mount['mountid'])) $mount['mountid'] = "";
	if (!isset($mount['mountdesc'])) $mount['mountdesc'] = "";
	if (!isset($mount['mountcategory'])) $mount['mountcategory'] = "";
	if (!isset($mount['mountlocation'])) $mount['mountlocation']  = 'all';
	if (!isset($mount['mountdkcost'])) $mount['mountdkcost']  = 0;
	if (!isset($mount['mountcostgems'])) $mount['mountcostgems']  = 0;
	if (!isset($mount['mountcostgold'])) $mount['mountcostgold']  = 0;
	if (!isset($mount['mountfeedcost'])) $mount['mountfeedcost']  = 0;
	if (!isset($mount['mountforestfights'])) $mount['mountforestfights']  = 0;
	if (!isset($mount['newday'])) $mount['newday']  = "";
	if (!isset($mount['recharge'])) $mount['recharge']  = "";
	if (!isset($mount['partrecharge'])) $mount['partrecharge']  = "";
	if (!isset($mount['mountbuff'])) $mount['mountbuff'] = array();
	if (!isset($mount['mountactive'])) $mount['mountactive']=0;
	if (!isset($mount['mountbuff']['name']))
		$mount['mountbuff']['name'] = "";
	if (!isset($mount['mountbuff']['roundmsg']))
		$mount['mountbuff']['roundmsg'] = "";
	if (!isset($mount['mountbuff']['wearoff']))
		$mount['mountbuff']['wearoff'] = "";
	if (!isset($mount['mountbuff']['effectmsg']))
		$mount['mountbuff']['effectmsg'] = "";
	if (!isset($mount['mountbuff']['effectnodmgmsg']))
		$mount['mountbuff']['effectnodmgmsg'] = "";
	if (!isset($mount['mountbuff']['effectfailmsg']))
		$mount['mountbuff']['effectfailmsg'] = "";
	if (!isset($mount['mountbuff']['rounds']))
		$mount['mountbuff']['rounds'] = 0;
	if (!isset($mount['mountbuff']['atkmod']))
		$mount['mountbuff']['atkmod'] = "";
	if (!isset($mount['mountbuff']['defmod']))
		$mount['mountbuff']['defmod'] = "";
	if (!isset($mount['mountbuff']['invulnerable']))
		$mount['mountbuff']['invulnerable'] = "";
	if (!isset($mount['mountbuff']['regen']))
		$mount['mountbuff']['regen'] = "";
	if (!isset($mount['mountbuff']['minioncount']))
		$mount['mountbuff']['minioncount'] = "";
	if (!isset($mount['mountbuff']['minbadguydamage']))
		$mount['mountbuff']['minbadguydamage'] = "";
	if (!isset($mount['mountbuff']['maxbadguydamage']))
		$mount['mountbuff']['maxbadguydamage'] = "";

	if (!isset($mount['mountbuff']['mingoodguydamage']))
		$mount['mountbuff']['mingoodguydamage'] = "";
	if (!isset($mount['mountbuff']['maxgoodguydamage']))
		$mount['mountbuff']['maxgoodguydamage'] = "";
	if (!isset($mount['mountbuff']['lifetap']))
		$mount['mountbuff']['lifetap'] = "";
	if (!isset($mount['mountbuff']['damageshield']))
		$mount['mountbuff']['damageshield'] = "";
	if (!isset($mount['mountbuff']['badguydmgmod']))
		$mount['mountbuff']['badguydmgmod'] = "";
	if (!isset($mount['mountbuff']['badguyatkmod']))
		$mount['mountbuff']['badguyatkmod'] = "";
	if (!isset($mount['mountbuff']['badguydefmod']))
		$mount['mountbuff']['badguydefmod'] = "";

	rawoutput(resurrection_content_form("staff/mounts.php?op=save&id={$mount['mountid']}", "mount-edit-".(int)$mount['mountid'], $context));
	rawoutput("<input type='hidden' name='mount[mountactive]' value=\"".(int)$mount['mountactive']."\">");
	// Maintenance task 16: the long form in groups under headings (the mount; costs; the day; the buff and its
	// messages; the buff's effects), each a label-and-field table (on a phone each label sits above its field, Phase 6
	// task 9). The same fields, names and save; "Player is invulnerable" is a Yes or No choice in place of a number to type.
	$charset = getsetting("charset", "ISO-8859-1");
	$group = static function (string $heading, string $id): void {
		rawoutput("<h3 class='rz-form-group' id='" . $id . "'>");
		output_notl("%s", translate_inline($heading));
		rawoutput("</h3><table class='rz-stack'>");
	};
	$field = static function (string $label, string $id, string $control, string $after = '') : void {
		rawoutput("<tr><td nowrap>");
		resurrection_label_open($id);
		output($label);
		resurrection_label_close();
		rawoutput("</td><td>" . $control);
		if ($after !== '') output($after);
		rawoutput("</td></tr>");
	};
	// A text field's row: its label and its box under one id ("mount-<key>", "mount-mountbuff-<key>").
	$text = static function (string $label, string $key, $value, string $size = '', string $after = '') use ($charset): void {
		rawoutput("<tr><td nowrap>");
		resurrection_label_open("mount-$key");
		output($label);
		resurrection_label_close();
		rawoutput("</td><td><input name='mount[$key]'".resurrection_control_id("mount-$key")." value=\"".htmlentities((string)$value, ENT_COMPAT, $charset)."\"" . ($size !== '' ? sprintf(" size='%s'", $size) : '') . ">");
		if ($after !== '') output($after);
		rawoutput("</td></tr>");
	};
	$buff = static function (string $label, string $key, $value, string $after = '') use ($charset): void {
		rawoutput("<tr><td nowrap>");
		resurrection_label_open("mount-mountbuff-$key");
		output($label);
		resurrection_label_close();
		rawoutput("</td><td><input name='mount[mountbuff][$key]'".resurrection_control_id("mount-mountbuff-$key")." value=\"".htmlentities((string)$value, ENT_COMPAT, $charset)."\" size='50'>");
		if ($after !== '') output($after);
		rawoutput("</td></tr>");
	};

	$group("The mount", 'mount-group-mount');
	$text("Mount Name:", 'mountname', $mount['mountname']);
	$text("Mount Description:", 'mountdesc', $mount['mountdesc']);
	$text("Mount Category:", 'mountcategory', $mount['mountcategory']);
	// Where the stables offer it: the village, the places modules add through stablelocs, or everywhere
	// (lib/mount_companion_editor.php). A stored place the game lacks shows as available nowhere, named.
	$locs = resurrection_object_locations("stablelocs");
	$field("Mount Availability:", 'mount-mountlocation', resurrection_object_location_select('mount[mountlocation]', 'mount-mountlocation', $locs, (string)$mount['mountlocation']));
	rawoutput("</table>");

	$group("Costs", 'mount-group-costs');
	$text("Mount Cost (DKs):", 'mountdkcost', (int)$mount['mountdkcost']);
	$text("Mount Cost (Gems):", 'mountcostgems', (int)$mount['mountcostgems']);
	$text("Mount Cost (Gold):", 'mountcostgold', (int)$mount['mountcostgold']);
	$text("Mount Feed Cost`n(Gold per level):", 'mountfeedcost', (int)$mount['mountfeedcost']);
	rawoutput("</table>");

	$group("Each new day", 'mount-group-day');
	$text("Delta Forest Fights:", 'mountforestfights', (int)$mount['mountforestfights'], '5');
	$text("New Day:", 'newday', $mount['newday'], '40');
	$text("Full Recharge:", 'recharge', $mount['recharge'], '40');
	$text("Partial Recharge:", 'partrecharge', $mount['partrecharge'], '40');
	rawoutput("</table>");

	$group("The buff in fights", 'mount-group-buff');
	$buff("Buff name:", 'name', $mount['mountbuff']['name']);
	$buff("Rounds to last (from new day):", 'rounds', (int)$mount['mountbuff']['rounds']);
	$buff("Each round:", 'roundmsg', $mount['mountbuff']['roundmsg']);
	$buff("Wear off:", 'wearoff', $mount['mountbuff']['wearoff']);
	$buff("Effect:", 'effectmsg', $mount['mountbuff']['effectmsg']);
	$buff("Effect No Damage:", 'effectnodmgmsg', $mount['mountbuff']['effectnodmgmsg']);
	$buff("Effect Fail:", 'effectfailmsg', $mount['mountbuff']['effectfailmsg']);
	rawoutput("</table>");
	rawoutput("<p class='rz-form-note'>");
	output("(message replacements: {badguy}, {goodguy}, {weapon}, {armor}, {creatureweapon}, and where applicable {damage}.)");
	rawoutput("</p>");

	$group("The buff's effects", 'mount-group-effects');
	$buff("Player Atk mod:", 'atkmod', $mount['mountbuff']['atkmod'], "(multiplier)");
	$buff("Player Def mod:", 'defmod', $mount['mountbuff']['defmod'], "(multiplier)");
	$field("Player is invulnerable:", 'mount-mountbuff-invulnerable', resurrection_mount_yes_no('mount[mountbuff][invulnerable]', 'mount-mountbuff-invulnerable', (string)$mount['mountbuff']['invulnerable']));
	$buff("Regen:", 'regen', $mount['mountbuff']['regen']);
	$buff("Minion Count:", 'minioncount', $mount['mountbuff']['minioncount']);
	$buff("Min Badguy Damage:", 'minbadguydamage', $mount['mountbuff']['minbadguydamage']);
	$buff("Max Badguy Damage:", 'maxbadguydamage', $mount['mountbuff']['maxbadguydamage']);
	$buff("Min Goodguy Damage:", 'mingoodguydamage', $mount['mountbuff']['mingoodguydamage']);
	$buff("Max Goodguy Damage:", 'maxgoodguydamage', $mount['mountbuff']['maxgoodguydamage']);
	$buff("Lifetap:", 'lifetap', $mount['mountbuff']['lifetap'], "(multiplier)");
	$buff("Damage shield:", 'damageshield', $mount['mountbuff']['damageshield'], "(multiplier)");
	$buff("Badguy Damage mod:", 'badguydmgmod', $mount['mountbuff']['badguydmgmod'], "(multiplier)");
	$buff("Badguy Atk mod:", 'badguyatkmod', $mount['mountbuff']['badguyatkmod'], "(multiplier)");
	$buff("Badguy Def mod:", 'badguydefmod', $mount['mountbuff']['badguydefmod'], "(multiplier)");
	rawoutput("</table>");

	rawoutput("<div class='rz-form-note'>");
	output("`bOn Dynamic Buffs`b`n");
	output("`@In the above, for most fields, you can choose to enter valid PHP code, substituting <fieldname> for fields in the user's account table.`n");
	output("Examples of code you might enter:`n");
	output("`^<charm>`n");
	output("round(<maxhitpoints>/10)`n");
	output("round(<level>/max(<gems>,1))`n");
	output("`@Fields you might be interested in for this: `n");
	output_notl("`3name, sex `7(0=male 1=female)`3, specialty `7(DA=darkarts MP=mystical TS=thief)`3,`n");
	output_notl("experience, gold, weapon `7(name)`3, armor `7(name)`3, level,`n");
	output_notl("defense, attack, alive, goldinbank,`n");
	output_notl("spirits `7(-2 to +2 or -6 for resurrection)`3, hitpoints, maxhitpoints, gems,`n");
	output_notl("weaponvalue `7(gold value)`3, armorvalue `7(gold value)`3, turns, title, weapondmg, armordef,`n");
	output_notl("age `7(days since last DK)`3, charm, playerfights, dragonkills, resurrections `7(times died since last DK)`3,`n");
	output_notl("soulpoints, gravefights, deathpower `7(%s favor)`3,`n", getsetting("deathoverlord", '`$Ramius'));
	output_notl("race, dragonage, bestdragonage`n`n");
	output("You can also use module preferences by using <modulename|preference> (for instance '<specialtymystic|uses>' or '<drinks|drunkeness>'`n`n");
	output("`@Finally, starting a field with 'debug:' will enable debug output for that field to help you locate errors in your implementation.");
	output("While testing new buffs, you should be sure to debug fields before you release them on the world, as the PHP script will otherwise throw errors to the user if you have any, and this can break the site at various spots (as in places that redirects should happen).");
	rawoutput("</div>");
	$save = translate_inline("Save");
	rawoutput("<input type='submit' class='button' value='$save'></form>");
}

page_footer();
?>