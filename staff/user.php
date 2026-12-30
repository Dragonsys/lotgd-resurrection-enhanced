<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
//addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/showform.php");
require_once("lib/datetime.php");
require_once("lib/http.php");
require_once("lib/sanitize.php");
require_once("lib/names.php");
require_once("lib/account_list.php");

tlschema("user");
check_su_access(SU_EDIT_USERS);

$op = httpget('op');
try { $userid = \Resurrection\Http\Input::integer($_GET, 'userid'); }
catch (InvalidArgumentException $error) { http_response_code(400); exit('Invalid account ID.'); }
if (in_array($op, ['savemodule', 'special', 'save', 'del', 'saveban', 'delban'], true)) {
    resurrection_require_post();
}


if ($op == "lasthit") {
	// Try and keep user editor and captcha from breaking each other.
	$_POST['i_am_a_hack'] = 'true';
}
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php): the ban pages are
// Bans, the others Accounts.
require_once("lib/staff_shell.php");
page_header(is_string($op) && resurrection_staff_shell_ban_op($op) ? "Bans" : "Accounts");

$sort = httpget('sort');
// Only a petition ID is carried into the editor's links; anything else is dropped.
require_once("lib/user_editor.php");
$petition=resurrection_user_editor_petition(httpget("returnpetition"));
$returnpetition="";
if ($petition != "") $returnpetition = "&returnpetition=$petition";

$gentime = 0;
$gentimecount = 0;

// Maintenance task 15: the list opens on every account, most recently on first (1.1.2 sorted by account ID), in pages.
$order = RESURRECTION_ACCOUNT_LIST_ORDER;
if ($sort !== false && !is_string($sort)) { http_response_code(400); exit('Invalid account ordering.'); }
if ($sort!="") $order = "$sort";
$display = 0;
$query = httppost('q');
if ($query === false) $query = httpget('q');
try { $listpage = max(1, \Resurrection\Http\Input::integer($_GET, 'page', 1, 1)); }
// A page number that is not one is refused in the game's frame, with the way back to the list (no dead ends).
catch (InvalidArgumentException $error) { resurrection_refuse_page(400, 'Invalid account page.', 'Accounts', 'Invalid account page.', ['Return to Accounts', 'staff/user.php']); }

$m = httpget("module");
if ($m !== false && $m !== '' && (!is_string($m) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $m))) { http_response_code(400); exit('Invalid module.'); }
if ($m) $m = "&module=$m&subop=module";

if ($op=="search" || $op== ""){
	require_once("lib/lookup_user.php");
	try { list($searchresult, $err, $searchtotal, $listpage) = lookup_user($query, $order, false, false, $listpage); }
	catch (InvalidArgumentException $error) { http_response_code(400); exit('Invalid account search.'); }
	$op = "";
	// The search box is on the list only (maintenance task 15); the other pages link back to Accounts.
	resurrection_account_search_form(is_string($query) ? $query : '', $m);
	if ($err) {
		output($err);
	} else {
		$display = 1;
	}
} elseif ($op == "del") {
	// The list's Delete answers with the list again (below), so its search box stays with it. Maintenance task 20: its
	// first press shows only the question (lib/user/user_del.php).
	if (array_key_exists('confirmed', $_POST)) resurrection_account_search_form('', $m);
} else {
	resurrection_account_back_link();
}
require_once("lib/superusernav.php");
superusernav();
addnav("Bans");
addnav("Add a ban","staff/user.php?op=setupban");
addnav("List/Remove bans","staff/user.php?op=removeban");

// This doesn't seem to be used, so I'm going to comment it out now
//$msg = httpget('msg');
//if ($msg>"") {
//	output("Message: %s`n", $msg);
//}

// Collect a list of the mounts
$mounts="0," . translate_inline("None");
$sql = "SELECT mountid,mountname,mountcategory FROM " . db_prefix("mounts") .  " ORDER BY mountcategory";
$result = db_query($sql);
while ($row = db_fetch_assoc($result)){
	$mounts.=",{$row['mountid']},{$row['mountcategory']}: ".color_sanitize($row['mountname']);
}

$specialties = array(""=>translate_inline("Undecided"));
$specialties = modulehook("specialtynames", $specialties);
$enum = "";
foreach ($specialties as $key=>$name) {
	if ($enum) $enum .= ",";
	$enum .= "$key,$name";
}

//Inserted for v1.1.0 Dragonprime Edition to extend clan possibilities
$ranks = array(CLAN_APPLICANT=>"`!Applicant`0",CLAN_MEMBER=>"`#Member`0",CLAN_OFFICER=>"`^Officer`0",CLAN_LEADER=>"`&Leader`0", CLAN_FOUNDER=>"`\$Founder");
$ranks = modulehook("clanranks", array("ranks"=>$ranks, "clanid"=>NULL, "userid"=>$userid));
$ranks = $ranks['ranks'];
$rankstring = "";
foreach($ranks as $rankid => $rankname) {
	if ($rankstring != "") $rankstring .= ",";
	$rankstring .= $rankid.",".sanitize($rankname);
}
// Maintenance task 21: the account editor's tabs and fields in plain words, each with its line of help where it is not
// obvious (lib/user_editor.php; the table, with 1.1.2's labels, is in docs/MAINT21-20261204.md). Every field posts under
// its 1.1.2 name; the beta field is gone, and the stored values are shown decoded, as text.
$userinfo = resurrection_user_editor_layout((int)$session['user']['superuser'], $mounts, $enum, $rankstring);

$sql = "SELECT clanid,clanname,clanshort FROM " . db_prefix("clans") ." ORDER BY clanshort";
$result = db_query($sql);
while ($row=db_fetch_assoc($result)){
	$userinfo['clanid'].=",{$row['clanid']},<{$row['clanshort']}> {$row['clanname']}";
}

switch ($op) {
	case "lasthit":
		require("lib/user/user_lasthit.php");
		break;
	case "savemodule":
		require("lib/user/user_savemodule.php");
		break;
	case "special":
		require("lib/user/user_special.php");
		break;
	case "save":
		require("lib/user/user_save.php");
		break;
}

switch($op) {
	case "edit":
		require("lib/user/user_edit.php");
		break;
	case "setupban":
		require("lib/user/user_setupban.php");
		break;
	case "del":
		require("lib/user/user_del.php");
		// Maintenance task 15: then the list, from its first page (1.1.2 showed the search box alone).
		require_once("lib/lookup_user.php");
		$query = "";
		$sort = false;
		list($searchresult, $err, $searchtotal, $listpage) = lookup_user("", $order, false, false, 1);
		$display = $err ? 0 : 1;
		output_notl("`n");
		require("lib/user/user_.php");
		break;
	case "saveban":
		require("lib/user/user_saveban.php");
		break;
	case "delban":
		require("lib/user/user_delban.php");
		break;
	case "removeban":
		require("lib/user/user_removeban.php");
		break;
	case "debuglog":
		require("lib/user/user_debuglog.php");
		break;
	case "lastpage":
		// Maintenance task 99: the last page hit, in the staff area (it was a pop-up window of the raw document).
		require("lib/user/user_lastpage.php");
		break;
	case "repair":
		// Stored state that fails its schema: each failing value and its one fixed repair (lib/stored_state_repair.php).
		require_once("lib/stored_state_repair.php");
		if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
			$field = httpget('field');
			resurrection_repair_field((int)$userid, is_string($field) ? $field : '');
		}
		resurrection_repair_page((int)$userid, $returnpetition);
		break;
	case "":
		require("lib/user/user_.php");
		break;
}
page_footer();

function show_bitfield($val){
	$out = "";
	$v = 1;
	for ($i=0; $i < 32; $i++){
		$out.= (int)$val & (int)$v?"1":"0";
		$v *= 2;
	}
	return($out);
}
?>