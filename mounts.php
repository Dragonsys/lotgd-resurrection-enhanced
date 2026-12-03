<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/ScalarState.php';
require_once __DIR__ . '/src/Game/BuffState.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// addnews ready
// mail ready
// translator ready
require_once("common.php");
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
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add', 'edit', 'save', 'del', 'give', 'activate', 'deactivate'], '');
	// The list and the add form need no mount; a save without one adds (1.1.2's add form posts id=).
	$id = resurrection_content_id($_GET, 'id', in_array($op, ['', 'add', 'save'], true));
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the mount editor'); }

// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Mounts");

require_once("lib/superusernav.php");
superusernav();

addnav("Mount Editor");
addnav("Add a mount","mounts.php?op=add");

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
	// The owner count's link loads the owners' names into its cell (assets/ui/behaviors.js, Phase 6 task 3). 1.1.2's
	// inline getUserInfo() used XMLDocument.load(), which no current browser has, so the click opened the raw XML in
	// a new window instead; it now does what the ban list's lookup does.

	$sql = "SELECT * FROM " . db_prefix("mounts") . " ORDER BY mountcategory, mountcostgems, mountcostgold";
	$ops = translate_inline("Ops");
	$name = translate_inline("Name");
	$cost = translate_inline("Cost");
	$feat = translate_inline("Features");
	$owners = translate_inline("Owners");

	$edit = translate_inline("Edit");
	$give = translate_inline("Give");
	$del = translate_inline("Del");
	$deac = translate_inline("Deactivate");
	$act = translate_inline("Activate");

	$conf = translate_inline("There are %s user(s) who own this mount, are you sure you wish to delete it?");

	rawoutput("<table border=0 cellpadding=2 cellspacing=1".resurrection_presentation("grid").">");
	rawoutput("<tr class='trhead'><td nowrap>$ops</td><td>$name</td><td>$cost</td><td>$feat</td><td nowrap>$owners</td></tr>");
	$result = db_query($sql);
	$cat = "";
	$count=0;

	$number=db_num_rows($result);
	for ($i=0;$i<$number;$i++){
		$row = db_fetch_assoc($result);
		$mid = (int)$row['mountid'];
		if ($cat!=$row['mountcategory']){
			rawoutput("<tr class='trlight'><td colspan='5'>");
			output("Category: %s", $row['mountcategory']);
			rawoutput("</td></tr>");
			$cat = $row['mountcategory'];
			$count=0;
		}
		if (isset($mounts[$row['mountid']])) {
			$mounts[$row['mountid']] = (int)$mounts[$row['mountid']];
		} else {
			$mounts[$row['mountid']] = 0;
		}
		// The 1.1.2 links, as protected forms bound to the mount as listed (and, for Del, its owner count).
		rawoutput("<tr class='".($count%2?"trlight":"trdark")."'>");
		rawoutput("<td nowrap>[ <a href='mounts.php?op=edit&id=$mid'>$edit</a> |");
		addnav("","mounts.php?op=edit&id=$mid");
		rawoutput(resurrection_content_button_form("mounts.php?op=give&id=$mid", "mount-give-$mid", resurrection_object_action_context('give', $row, resurrection_mount_give_state()), $give) . " |");
		if ($row['mountactive']){
			rawoutput("$del |");
		}else{
			$mconf = sprintf($conf, $mounts[$row['mountid']]);
			rawoutput(resurrection_content_delete_form("mounts.php?op=del&id=$mid", "mount-del-$mid", resurrection_object_action_context('del', $row, ['owners'=>$mounts[$row['mountid']]]), $del, $mconf) . " |");
		}
		if ($row['mountactive']) {
			rawoutput(resurrection_content_button_form("mounts.php?op=deactivate&id=$mid", "mount-deactivate-$mid", resurrection_object_action_context('deactivate', $row), $deac) . " ]</td>");
		}else{
			rawoutput(resurrection_content_button_form("mounts.php?op=activate&id=$mid", "mount-activate-$mid", resurrection_object_action_context('activate', $row), $act) . " ]</td>");
		}
		rawoutput("<td>");
		output_notl("`&%s`0", $row['mountname']);
		rawoutput("</td><td>");
		output("`%%s gems`0, `^%s gold`0",$row['mountcostgems'], $row['mountcostgold']);
		rawoutput("</td><td>");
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
		rawoutput("</td><td nowrap>");
		$file = "mounts.php?op=xml&id=".$mid;
		rawoutput("<div id='mountusers$i'><a href='$file' target='_blank' data-rz-userinfo='mountusers$i'>");
 		output_notl("`#%s`0", $mounts[$row['mountid']]);
		addnav("", $file);
		rawoutput("</a></div>");
		rawoutput("</td></tr>");
		$count++;
	}
	rawoutput("</table>");
	output("`nIf you wish to delete a mount, you have to deactivate it first.");
	output("If there are any owners of the mount when it is deleted, they will no longer have a mount, but they will get a FULL refund of the price of the mount at the time of deletion.");
}elseif ($op=="add"){
	output("Add a mount:`n");
	addnav("Mount Editor Home","mounts.php");
	mountform(array(), resurrection_content_context('add', []));
}elseif ($op=="edit"){
	addnav("Mount Editor Home","mounts.php");
	$sql = "SELECT * FROM " . db_prefix("mounts") . " WHERE mountid=?";
	$result = db_query_cached($sql, "mountdata-$id", 3600, [$id]);
	if (db_num_rows($result)<=0){
		output("`iThis mount was not found.`i");
	}else{
		addnav("Mount properties", "mounts.php?op=edit&id=$id");
		// Object preferences (subop=module) are the shared typed editor's, dispatched above.
		module_editor_navs("prefs-mounts", "mounts.php?op=edit&subop=module&id=$id&module=");
		output("Mount Editor:`n");
		$row = db_fetch_assoc($result);
		$context = resurrection_content_context('edit', $row);
		// A stored buff the mount buff schema refuses is shown empty for repair: PHP 8 refused to turn a malformed
		// value into the form's array, and the form's fields are text.
		$buff=\Resurrection\Security\ScalarState::read($row['mountbuff']);
		try { \Resurrection\Game\BuffState::mount($buff, $session['user']); }
		catch (DomainException $error) { $buff = array(); }
		$row['mountbuff']=$buff;
		mountform($row, $context);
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

	rawoutput(resurrection_content_form("mounts.php?op=save&id={$mount['mountid']}", "mount-edit-".(int)$mount['mountid'], $context));
	rawoutput("<input type='hidden' name='mount[mountactive]' value=\"".(int)$mount['mountactive']."\">");
	// A label-and-field table: on a phone each label sits above its field (Phase 6 task 9).
	rawoutput("<table class='rz-stack'>");
	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-mountname');
	output("Mount Name:");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[mountname]'".resurrection_control_id('mount-mountname')." value=\"".htmlentities($mount['mountname'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\"></td></tr>");
	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-mountdesc');
	output("Mount Description:");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[mountdesc]'".resurrection_control_id('mount-mountdesc')." value=\"".htmlentities($mount['mountdesc'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\"></td></tr>");
	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-mountcategory');
	output("Mount Category:");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[mountcategory]'".resurrection_control_id('mount-mountcategory')." value=\"".htmlentities($mount['mountcategory'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\"></td></tr>");
	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-mountlocation');
	output("Mount Availability:");
	resurrection_label_close();
	rawoutput("</td><td nowrap>");
	// Run a modulehook to find out where stables are located.  By default
	// they are located in 'Degolburg' (ie, getgamesetting('villagename'));
	// Some later module can remove them however.
	$locs = resurrection_object_locations("stablelocs");
	rawoutput("<select name='mount[mountlocation]'".resurrection_control_id('mount-mountlocation').">");
	foreach($locs as $loc=>$name) {
		rawoutput("<option value='".htmlspecialchars((string)$loc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."'".($mount['mountlocation']==$loc?" selected":"").">".htmlspecialchars((string)$name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</option>");
	}
	rawoutput("</select></td></tr>");

	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-mountdkcost');
	output("Mount Cost (DKs):");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[mountdkcost]'".resurrection_control_id('mount-mountdkcost')." value=\"".htmlentities((int)$mount['mountdkcost'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\"></td></tr>");
	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-mountcostgems');
	output("Mount Cost (Gems):");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[mountcostgems]'".resurrection_control_id('mount-mountcostgems')." value=\"".htmlentities((int)$mount['mountcostgems'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\"></td></tr>");
	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-mountcostgold');
	output("Mount Cost (Gold):");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[mountcostgold]'".resurrection_control_id('mount-mountcostgold')." value=\"".htmlentities((int)$mount['mountcostgold'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\"></td></tr>");
	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-mountfeedcost');
	output("Mount Feed Cost`n(Gold per level):");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[mountfeedcost]'".resurrection_control_id('mount-mountfeedcost')." value=\"".htmlentities((int)$mount['mountfeedcost'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\"></td></tr>");
	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-mountforestfights');
	output("Delta Forest Fights:");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[mountforestfights]'".resurrection_control_id('mount-mountforestfights')." value=\"".htmlentities((int)$mount['mountforestfights'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='5'></td></tr>");
	rawoutput("<tr><td nowrap>");
	output("`bMount Messages:`b");
	rawoutput("</td><td></td></tr><tr><td nowrap>");
	resurrection_label_open('mount-newday');
	output("New Day:");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[newday]'".resurrection_control_id('mount-newday')." value=\"".htmlentities($mount['newday'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='40'></td></tr>");
	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-recharge');
	output("Full Recharge:");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[recharge]'".resurrection_control_id('mount-recharge')." value=\"".htmlentities($mount['recharge'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='40'></td></tr>");
	rawoutput("<tr><td nowrap>");
	resurrection_label_open('mount-partrecharge');
	output("Partial Recharge:");
	resurrection_label_close();
	rawoutput("</td><td><input name='mount[partrecharge]'".resurrection_control_id('mount-partrecharge')." value=\"".htmlentities($mount['partrecharge'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='40'></td></tr>");
	rawoutput("<tr><td valign='top' nowrap>");
	output("Mount Buff:");
	rawoutput("</td><td>");
	resurrection_label_open('mount-mountbuff-name');
	output("Buff name:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][name]'".resurrection_control_id('mount-mountbuff-name')." value=\"".htmlentities($mount['mountbuff']['name'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	output("`bBuff Messages:`b`n");
	resurrection_label_open('mount-mountbuff-roundmsg');
	output("Each round:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][roundmsg]'".resurrection_control_id('mount-mountbuff-roundmsg')." value=\"".htmlentities($mount['mountbuff']['roundmsg'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	resurrection_label_open('mount-mountbuff-wearoff');
	output("Wear off:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][wearoff]'".resurrection_control_id('mount-mountbuff-wearoff')." value=\"".htmlentities($mount['mountbuff']['wearoff'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	resurrection_label_open('mount-mountbuff-effectmsg');
	output("Effect:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][effectmsg]'".resurrection_control_id('mount-mountbuff-effectmsg')." value=\"".htmlentities($mount['mountbuff']['effectmsg'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	resurrection_label_open('mount-mountbuff-effectnodmgmsg');
	output("Effect No Damage:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][effectnodmgmsg]'".resurrection_control_id('mount-mountbuff-effectnodmgmsg')." value=\"".htmlentities($mount['mountbuff']['effectnodmgmsg'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	resurrection_label_open('mount-mountbuff-effectfailmsg');
	output("Effect Fail:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][effectfailmsg]'".resurrection_control_id('mount-mountbuff-effectfailmsg')." value=\"".htmlentities($mount['mountbuff']['effectfailmsg'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	output("(message replacements: {badguy}, {goodguy}, {weapon}, {armor}, {creatureweapon}, and where applicable {damage}.)`n");
	output("`n`bEffects:`b`n");
	resurrection_label_open('mount-mountbuff-rounds');
	output("Rounds to last (from new day):");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][rounds]'".resurrection_control_id('mount-mountbuff-rounds')." value=\"".htmlentities((int)$mount['mountbuff']['rounds'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	resurrection_label_open('mount-mountbuff-atkmod');
	output("Player Atk mod:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][atkmod]'".resurrection_control_id('mount-mountbuff-atkmod')." value=\"".htmlentities($mount['mountbuff']['atkmod'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'>");
	output("(multiplier)`n");
	resurrection_label_open('mount-mountbuff-defmod');
	output("Player Def mod:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][defmod]'".resurrection_control_id('mount-mountbuff-defmod')." value=\"".htmlentities($mount['mountbuff']['defmod'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'>");
	output("(multiplier)`n");
	resurrection_label_open('mount-mountbuff-invulnerable');
	output("Player is invulnerable (1 = yes, 0 = no):");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][invulnerable]'".resurrection_control_id('mount-mountbuff-invulnerable')." value=\"".htmlentities($mount['mountbuff']['invulnerable'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size=50><br/>");
	resurrection_label_open('mount-mountbuff-regen');
	output("Regen:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][regen]'".resurrection_control_id('mount-mountbuff-regen')." value=\"".htmlentities($mount['mountbuff']['regen'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	resurrection_label_open('mount-mountbuff-minioncount');
	output("Minion Count:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][minioncount]'".resurrection_control_id('mount-mountbuff-minioncount')." value=\"".htmlentities($mount['mountbuff']['minioncount'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");

	resurrection_label_open('mount-mountbuff-minbadguydamage');
	output("Min Badguy Damage:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][minbadguydamage]'".resurrection_control_id('mount-mountbuff-minbadguydamage')." value=\"".htmlentities($mount['mountbuff']['minbadguydamage'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	resurrection_label_open('mount-mountbuff-maxbadguydamage');
	output("Max Badguy Damage:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][maxbadguydamage]'".resurrection_control_id('mount-mountbuff-maxbadguydamage')." value=\"".htmlentities($mount['mountbuff']['maxbadguydamage'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	resurrection_label_open('mount-mountbuff-mingoodguydamage');
	output("Min Goodguy Damage:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][mingoodguydamage]'".resurrection_control_id('mount-mountbuff-mingoodguydamage')." value=\"".htmlentities($mount['mountbuff']['mingoodguydamage'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");
	resurrection_label_open('mount-mountbuff-maxgoodguydamage');
	output("Max Goodguy Damage:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][maxgoodguydamage]'".resurrection_control_id('mount-mountbuff-maxgoodguydamage')." value=\"".htmlentities($mount['mountbuff']['maxgoodguydamage'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'><br/>");

	resurrection_label_open('mount-mountbuff-lifetap');
	output("Lifetap:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][lifetap]'".resurrection_control_id('mount-mountbuff-lifetap')." value=\"".htmlentities($mount['mountbuff']['lifetap'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'>");
	output("(multiplier)`n");
	resurrection_label_open('mount-mountbuff-damageshield');
	output("Damage shield:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][damageshield]'".resurrection_control_id('mount-mountbuff-damageshield')." value=\"".htmlentities($mount['mountbuff']['damageshield'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'>");
	output("(multiplier)`n");
	resurrection_label_open('mount-mountbuff-badguydmgmod');
	output("Badguy Damage mod:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][badguydmgmod]'".resurrection_control_id('mount-mountbuff-badguydmgmod')." value=\"".htmlentities($mount['mountbuff']['badguydmgmod'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'>");
	output("(multiplier)`n");
	resurrection_label_open('mount-mountbuff-badguyatkmod');
	output("Badguy Atk mod:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][badguyatkmod]'".resurrection_control_id('mount-mountbuff-badguyatkmod')." value=\"".htmlentities($mount['mountbuff']['badguyatkmod'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'>");
	output("(multiplier)`n");
	resurrection_label_open('mount-mountbuff-badguydefmod');
	output("Badguy Def mod:");
	resurrection_label_close();
	rawoutput("<input name='mount[mountbuff][badguydefmod]'".resurrection_control_id('mount-mountbuff-badguydefmod')." value=\"".htmlentities($mount['mountbuff']['badguydefmod'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" size='50'>");
	output("(multiplier)`n");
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
	rawoutput("</td></tr></table>");
	$save = translate_inline("Save");
	rawoutput("<input type='submit' class='button' value='$save'></form>");
}

page_footer();
?>