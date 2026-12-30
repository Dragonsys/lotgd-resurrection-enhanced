<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../../src/Compatibility/array_cursor.php';
require_once __DIR__ . '/../user_editor.php';
$result = db_query("SELECT * FROM " . db_prefix("accounts") . " WHERE acctid=?", true, [$userid]);
$row = db_fetch_assoc($result);
if (!$row) { http_response_code(404); exit('Account not found.'); }
	if ($petition !=""){
	addnav("Navigation");
	addnav("Return to the petition","staff/viewpetition.php?op=view&id=$petition");
}
	addnav("Operations");
addnav("View last page hit","staff/user.php?op=lastpage&userid=$userid");
addnav("Display debug log","staff/user.php?op=debuglog&userid=$userid$returnpetition");
addnav("Repair stored state","staff/user.php?op=repair&userid=$userid$returnpetition");
addnav("View user bio","bio.php?char=".$row['acctid']."&ret=".urlencode($_SERVER['REQUEST_URI']));
if ($session['user']['superuser'] & SU_EDIT_DONATIONS) {
	addnav("Add contributor points","staff/donators.php?op=add1&name=".rawurlencode($row['login'])."&ret=".urlencode($_SERVER['REQUEST_URI']));
}
	addnav("","staff/user.php?op=edit&userid=$userid$returnpetition");
addnav("Bans");
addnav("Set up ban","staff/user.php?op=setupban&userid={$row['acctid']}");
if (httpget("subop")==""){
	// Maintenance task 15: each of the three buttons has one line on what it does. Maintenance task 20: each asks on a
	// page from the server first (lib/user_editor.php; task 15 asked for the third only in the browser). The form, its
	// names and its intent are unchanged.
	rawoutput("<form action='staff/user.php?op=special&userid=$userid$returnpetition' method='POST' class='rz-user-special'>" . resurrection_action_fields('user-special-' . $userid, resurrection_user_special_context($row)));
	addnav("","staff/user.php?op=special&userid=$userid$returnpetition");
	$special = [
		['newday', translate_inline("Grant New Day"), translate_inline("Starts a new game day for this account on its next page: its turns and daily events reset.")],
		['fixnavs', translate_inline("Fix Broken Navs"), translate_inline("Clears the account's saved navigation and the page it was on, for a player stuck on a page with no way out.")],
		// Maintenance task 16: named for what it does (1.1.2: "Mark Email As Valid"); its line and its field stay.
		['clearvalidation', translate_inline("Allow sign-in without confirmation"), translate_inline("Lets the account sign in without following its confirmation mail. The address is not marked confirmed, so notices are still not sent to it.")],
	];
	rawoutput("<ul class='rz-user-special-list'>");
	foreach ($special as $button) {
		rawoutput("<li><button type='submit' class='button' name='{$button[0]}' value='" . htmlspecialchars($button[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>" . htmlspecialchars($button[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</button> <span class='rz-user-special-what'>"
			. htmlspecialchars($button[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</span></li>");
	}
	rawoutput("</ul>");
	rawoutput("</form>");
		//Show a user's usertable
	// The form's intent is bound to the stored values it shows; a save writes only the fields changed here.
	$snapshot = resurrection_user_editor_snapshot(resurrection_user_editor_schema($userinfo), $row);
	rawoutput("<form action='staff/user.php?op=save&userid=$userid$returnpetition' method='POST'>" . resurrection_user_editor_fields($userid, $snapshot));
	addnav("","staff/user.php?op=save&userid=$userid$returnpetition");
	$save = translate_inline("Save");
	rawoutput("<input type='submit' class='button' value='$save'>");
	if ($row['loggedin']==1 && $row['laston']>date("Y-m-d H:i:s",strtotime("-".getsetting("LOGINTIMEOUT",900)." seconds"))){
		output_notl("`\$");
		rawoutput(resurrection_presentation("warning"));
		output("`\$Warning:`0");
		rawoutput("</span>");
		output("`\$This user is probably logged in at the moment!`0");
	}
	// Okay, munge the display name down to just the players name sans
	// title
	$row['name'] = get_player_basename($row);
	/*careful using this hook! add only things with 'viewonly' in there, nothing will be saved if do otherwise! Example:
	do_hook of your module:
	array_push($args['userinfo'], "Some Stuff to have a look at,title");
	$args['userinfo']['test'] = "The truth!!!,viewonly";
	$args['user']['test'] = "Is out there???";
	*/
	// A NULL clan join date shows as an empty field, as it did when 1.1.2 stored the zero date.
	$row['clanjoindate'] = $row['clanjoindate'] ?? '';
	$showformargs = modulehook("modifyuserview", array("userinfo"=>$userinfo, "user"=>$row));
	// Maintenance task 21: what the read-only rows show, from the stored row (the hook still sees the stored values):
	// the stored values decoded as text (lib/account_stored_values.php), whether the address is confirmed, and the
	// referral reward as Yes or No. None of them posts.
	require_once __DIR__ . '/../account_stored_values.php';
	$showformargs['user'] = resurrection_account_stored_values($row) + $showformargs['user'];
	$showformargs['user']['emailconfirmed'] = resurrection_account_email_status($row);
	$showformargs['user']['refererawarded'] = translate_inline((int)$row['refererawarded'] ? 'Yes' : 'No');
	// Maintenance task 22: the page build time in readable units, as Stats shows its totals (lib/dhms.php; 1.1.2 and task
	// 21 showed the stored seconds as a bare number, such as 52.389142036438).
	require_once __DIR__ . '/../dhms.php';
	$showformargs['user']['gentime'] = resurrection_readable_duration((float)$row['gentime']);
	$info = showform($showformargs['userinfo'],$showformargs['user']);
	rawoutput("</form>");
	// Maintenance task 15: only when the account has a stored page to show (1.1.2 drew an empty frame otherwise).
	$lastpage = db_query("SELECT LENGTH(output) AS n FROM " . db_prefix("accounts_output") . " WHERE acctid=?", true, [$userid]);
	if ((int)($lastpage[0]['n'] ?? 0) > 0) {
		output("`n`nLast Page Viewed:`n");
		rawoutput("<iframe src='staff/user.php?op=lasthit&userid=$userid' width='100%' height='400'>");
		output("You need iframes to view the user's last hit here.");
		output("Use the link in the nav instead.");
		rawoutput("</iframe>");
	}
}elseif(httpget("subop")=="module"){
	//Show a user's prefs for a given module.
	addnav("Operations");
	addnav("Edit user","staff/user.php?op=edit&userid=$userid$returnpetition");
	$module = httpget('module');
	$info = db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module]) ? get_module_info($module) : [];
	if (count($info['prefs'] ?? []) > 0) {
		$data = array();
		$msettings = array();
		while (list($key,$val)=resurrection_array_next($info['prefs'])){
			// Handle vals which are arrays.
			if (is_array($val)) {
				$v = $val[0];
				$x = explode("|", $v);
				$val[0] = $x[0];
				$x[0] = $val;
			} else {
				$x = explode("|",$val);
			}
			$msettings[$key] = $x[0];
			// Set up the defaults as well.
			if (isset($x[1])) $data[$key] = $x[1];
		}
		$sql = "SELECT * FROM " . db_prefix("module_userprefs") ." WHERE modulename=? AND userid=?";
		$result = db_query($sql, true, [$module, $userid]);
		while ($row = db_fetch_assoc($result)){
			$data[$row['setting']] = $row['value'];
		}
		rawoutput("<form action='staff/user.php?op=savemodule&module=$module&userid=$userid$returnpetition' method='POST'>" . resurrection_user_module_fields($module, $userid));
		addnav("","staff/user.php?op=savemodule&module=$module&userid=$userid$returnpetition");
		tlschema("module-$module");
		showform($msettings,$data);
		tlschema();
		rawoutput("</form>");
	}else{
		output("The %s module doesn't appear to define any user preferences.", $module);
	}
}
module_editor_navs('prefs', "staff/user.php?op=edit&subop=module&userid=$userid$returnpetition&module=");
addnav("","staff/user.php?op=lasthit&userid=$userid");
?>
