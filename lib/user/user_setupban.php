<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once("lib/ban_admin.php");
require_once("lib/admin_table.php");
// "Add a ban" opens the form with no account; 1.1.2 read the missing row as empty.
$row = resurrection_admin_account($userid, 'name,lastip,uniqueid') ?? ['name' => '', 'lastip' => '', 'uniqueid' => ''];
// A refused save (lib/user/user_saveban.php) shows the form again with the values sent.
$sent = isset($banform) && is_array($banform) ? $banform : null;
if ($row['name']!="")
	output("Setting up ban information based on `\$%s`0`n", $row['name']);
$esc = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if ($sent !== null) {
	rawoutput("<p class='rz-form-refused' role='alert'>" . $esc(translate_inline("Not saved: a ban needs a reason. The player sees it on the sign-in page. Nothing was stored.")) . "</p>");
}
rawoutput("<form action='staff/user.php?op=saveban' method='POST' class='rz-ban-form'>" . resurrection_ban_fields());
// Maintenance task 15: what each kind of ban catches, in plain words (1.1.2: "recommended IP, though if you have several
// different users behind a NAT, you can try ID which is easily defeated").
rawoutput("<p>" . $esc(translate_inline("An IP ban refuses every account that signs in from an address starting with the text you give: a full address catches one connection, a shorter start (192.0.2.) a whole range, and everyone else who shares that address, such as a household, a school or a phone network, is caught too. An ID ban refuses the browser that holds that ID, the game's own cookie, whichever account signs in from it; clearing the browser's cookies escapes it.")) . "</p>");
$type = $sent['type'] ?? 'ip';
rawoutput("<input type='radio' value='ip' id='ipradio' name='type'" . ($type === 'ip' ? " checked" : "") . ">" . resurrection_label_for('ipradio', "Ban by IP"));
resurrection_label_open('ip');
output("IP: ");
resurrection_label_close();
rawoutput("<input name='ip' id='ip' value=\"" . $esc($sent['ip'] ?? (string)$row['lastip']) . "\">");
output_notl("`n");
rawoutput("<input type='radio' value='id' name='type'".resurrection_control_id('ban-type-id') . ($type === 'id' ? " checked" : "") . ">" . resurrection_label_for('ban-type-id', "Ban by ID"));
resurrection_label_open('ban-id');
output("ID: ");
resurrection_label_close();
rawoutput("<input name='id'".resurrection_control_id('ban-id')." value=\"" . $esc($sent['id'] ?? (string)$row['uniqueid']) . "\">");
resurrection_label_open('duration');
output("`nDuration: ");
resurrection_label_close();
rawoutput("<input name='duration' id='duration' size='3' value=\"" . $esc($sent['duration'] ?? '14') . "\">");
output("Days (0 for permanent)`n");
// Maintenance task 15 (Jim's decision of 2026-12-03): no default reason. A reason comes from the comment a moderator's
// Ban link carries, or is written here; a ban without one is refused.
$reason = $sent['reason'] ?? httpget("reason");
if (!is_string($reason)) $reason = "";
resurrection_label_open('ban-reason');
output("Reason for the ban (the player sees it): ");
resurrection_label_close();
rawoutput("<input name='reason'".resurrection_control_id('ban-reason')." size=50 maxlength='255' value=\"" . $esc($reason) . "\""
	. ($sent !== null ? " aria-invalid='true' aria-describedby='ban-reason-refused' class='rz-input-refused'" : "") . ">");
if ($sent !== null) rawoutput(" <span id='ban-reason-refused' class='rz-set-refused'>" . $esc(translate_inline("Not saved: write a reason.")) . "</span>");
output_notl("`n");
$pban = translate_inline("Post ban");
// Maintenance task 20: a ban can be lifted (Bans), so Post ban asks nothing, permanent or not (1.1.2 asked in the browser
// for a permanent one).
rawoutput("<input type='submit' class='button' value='$pban'>");
rawoutput("</form>");
addnav("","staff/user.php?op=saveban");
if ($row['name']!=""){
	$id = (string)$row['uniqueid'];
	$ip = (string)$row['lastip'];
	$name = $row['name'];
	$nm = translate_inline("Name");
	$lip = translate_inline("Last IP");
	$lid = translate_inline("Browser ID");
	$lon = translate_inline("Last on");
	output("`0To help locate similar users to `@%s`0, here are some other users who are close:`n", $name);
	// Maintenance task 15: each list labels its values (1.1.2 printed "(ip) [id] name - 0 hits, last: 1d3h").
	$similar = static function (string $caption, array $accounts) use ($nm, $lip, $lid, $lon): void {
		rawoutput(resurrection_admin_table_open($caption, [$nm, $lip, $lid, $lon]));
		$i = 0;
		foreach ($accounts as $account) {
			rawoutput(resurrection_admin_row($i++) . resurrection_admin_cell($nm));
			output_notl("`%%s`0", $account['name']);
			rawoutput("</td>" . resurrection_admin_cell($lip, 'rz-cell-wrap'));
			output_notl("%s", $account['lastip']);
			rawoutput("</td>" . resurrection_admin_cell($lid, 'rz-cell-id'));
			output_notl("%s", $account['uniqueid']);
			rawoutput("</td>" . resurrection_admin_cell($lon));
			output_notl("%s", reltime(strtotime($account['laston'])));
			rawoutput("</td></tr>");
		}
		rawoutput(resurrection_admin_table_close());
	};
	// Maintenance task 16: an account with no browser ID says so; 1.1.2's query listed every account without one.
	if ($id === "") {
		rawoutput("<p class='rz-admin-summary'>" . resurrection_admin_text(translate_inline("This account has no browser ID, so no other account can share it.")) . "</p>");
	} else {
		$sql = "SELECT name, lastip, uniqueid, laston FROM " . db_prefix("accounts") . " WHERE uniqueid=? ORDER BY lastip";
		$similar(sprintf_translate("Accounts with the same browser ID (%s)", $id), db_query($sql, true, [$id]));
	}
	output_notl("`n");
	$oip = "";
	$dots = 0;
	// Maintenance task 16: plain words (1.1.2: "Similar IP's").
	output("`bAccounts with a similar IP address`b`n");
	for ($x=strlen($ip); $x>0; $x--){
		if ($dots>1) break;
		$thisip = substr($ip,0,$x);
		// The prefix walk is 1.1.2's; a stored % or _ matches only itself.
		$sql = "SELECT name, lastip, uniqueid, laston FROM " . db_prefix("accounts") . " WHERE lastip LIKE ? ESCAPE '|' AND NOT (lastip LIKE ? ESCAPE '|') ORDER BY uniqueid";
		$result = db_query($sql, true, [resurrection_ban_like_prefix($thisip), $oip]);
		if (db_num_rows($result)>0){
			output(" IP Filter: %s ", $thisip);
			rawoutput("<a href='#' data-rz-fill='ip' data-rz-fill-value=\"" . resurrection_attribute_value($thisip) . "\" data-rz-fill-check='ipradio'>");
			output("Use this filter");
			rawoutput("</a>");
			output_notl("`n");
			$similar(sprintf_translate("Accounts whose last IP starts %s", $thisip), $result);
			output_notl("`n");
		}
		if (substr($ip,$x-1,1)==".") {
			$x--;
			$dots++;
		}
		$oip = resurrection_ban_like_prefix($thisip);
	}
}
?>
