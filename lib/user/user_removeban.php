<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once("lib/ban_admin.php");
require_once("lib/admin_table.php");
$subop = httpget("subop");
$none = translate_inline('NONE');
if ($subop=="xml"){
	try {
		$ip = \Resurrection\Http\Input::string($_GET, 'ip');
		$id = \Resurrection\Http\Input::string($_GET, 'id');
	} catch (InvalidArgumentException $error) { http_response_code(400); exit('Invalid request.'); }
	header("Content-Type: text/xml");
	$sql = "SELECT DISTINCT " . db_prefix("accounts") . ".name FROM " . db_prefix("bans") . ", " . db_prefix("accounts") . " WHERE (ipfilter=? AND " .
		db_prefix("bans") . ".uniqueid=?) AND ((substring(" .
		db_prefix("accounts") . ".lastip,1,length(ipfilter))=ipfilter " .
		"AND ipfilter<>'') OR (" .  db_prefix("bans") . ".uniqueid=" .
		db_prefix("accounts") . ".uniqueid AND " .
		db_prefix("bans") . ".uniqueid<>''))";
	$r = db_query($sql, true, [$ip, $id]);
	echo "<xml>";
	$number=db_num_rows($r);
	for ($x=0;$x<$number;$x++){
		$ro = db_fetch_assoc($r);
		echo "<name name=\"";
		echo urlencode(appoencode("`0{$ro['name']}"));
		echo "\"/>";
	}
	if (db_num_rows($r)==0)
		echo "<name name=\"" . htmlspecialchars($none, ENT_QUOTES | ENT_XML1, 'UTF-8') . "\"/>";
	echo "</xml>";
	exit();
}
// Maintenance task 15: the list opens on every ban in force (permanent ones included), soonest ending first and
// permanent last; 1.1.2's 15 "Will Expire Within" links are one filter on the page, All the default, and their
// addresses (duration=1+week and the rest) still work. "In force" is sign-in's rule (lib/ban_admin.php).
// 1.1.2 deleted expired bans when this list was shown. The New Day purge deletes them now; the list leaves them out.
$duration = resurrection_ban_list_duration(httpget("duration"));
$now = time();
[$since, $parameters] = resurrection_ban_list_where($duration, $now);
$spans = array_merge([''], RESURRECTION_BAN_LIST_DURATIONS);
$chosen = $duration === 'forever' ? '' : $duration;
rawoutput("<nav class='rz-filter' aria-label=\"" . resurrection_admin_text(translate_inline("Bans ending within")) . "\"><span class='rz-filter-label' aria-hidden='true'>"
	. resurrection_admin_text(translate_inline("Ending within:")) . "</span>");
foreach ($spans as $span) {
	$link = $span === '' ? 'user.php?op=removeban' : 'user.php?op=removeban&duration=' . str_replace(' ', '+', $span);
	addnav('', $link);
	rawoutput("<a class='rz-filter-chip' href=\"" . resurrection_admin_text($link) . "\"" . ($span === $chosen ? " aria-current='true'" : '') . ">"
		. resurrection_admin_text($span === '' ? translate_inline("All") : translate_inline($span)) . "</a>");
}
rawoutput("</nav>");
$sql = "SELECT * FROM " . db_prefix("bans") . " $since ORDER BY banexpire IS NULL, banexpire, ipfilter, uniqueid";
$result = db_query($sql, true, $parameters);
$count = count($result);
if ($chosen === '') {
	$caption = translate_inline("Every ban in force, soonest ending first and permanent last");
	$summary = $count === 1 ? translate_inline("1 ban in force. A ban holds through the whole of its end date.")
		: sprintf_translate("%s bans in force. A ban holds through the whole of its end date.", $count);
} else {
	$caption = sprintf_translate("Bans in force ending within %s, soonest first", translate_inline($chosen));
	$summary = $count === 1 ? sprintf_translate("1 ban in force ends within %s. A ban holds through the whole of its end date; permanent bans end within no span.", translate_inline($chosen))
		: sprintf_translate("%s bans in force end within %s. A ban holds through the whole of its end date; permanent bans end within no span.", $count, translate_inline($chosen));
}
rawoutput("<p class='rz-admin-summary'>" . resurrection_admin_text($summary) . "</p>");
$banned = translate_inline("Banned");
$reasonlabel = translate_inline("Reason");
$ends = translate_inline("Ends");
$aff = translate_inline("Affects");
$bauth = translate_inline("Banned by");
$l = translate_inline("Last refused");
$actions = translate_inline("Actions");
$liftban = translate_inline("Lift ban");
rawoutput(resurrection_admin_table_open($caption, [$banned, $reasonlabel, $ends, $aff, $bauth, $l, $actions]));
$i=0;
if ($count === 0) {
	rawoutput(resurrection_admin_row(0) . "<td colspan='7' class='rz-admin-empty'>" . resurrection_admin_text($chosen === '' ? translate_inline("No ban is in force.") : translate_inline("No ban in force ends within this span.")) . "</td></tr>");
}
foreach ($result as $row) {
	rawoutput(resurrection_admin_row($i));
	rawoutput(resurrection_admin_cell($banned, 'rz-cell-wrap'));
	// What the ban matches, named: an address prefix or a browser ID.
	if ((string)$row['ipfilter'] !== '') {
		output_notl("%s", sprintf_translate("IP starting %s", $row['ipfilter']));
	}
	if ((string)$row['uniqueid'] !== '') {
		if ((string)$row['ipfilter'] !== '') output_notl("`n");
		output_notl("%s", sprintf_translate("Browser ID %s", $row['uniqueid']));
	}
	rawoutput("</td>" . resurrection_admin_cell($reasonlabel));
	output_notl("%s", $row['banreason']);
	rawoutput("</td>" . resurrection_admin_cell($ends));
	// A permanent ban is NULL now; 1.1.2 compared its zero datetime with a date and never matched.
	$until = resurrection_ban_holds_until($row['banexpire']);
	if ($until === null) {
		output("Never (permanent)");
	} else {
		$day = date("Y-m-d", $until);
		if ($day == date("Y-m-d", $now)) $when = translate_inline("today");
		elseif ($day == date("Y-m-d", strtotime("+1 day", $now))) $when = translate_inline("tomorrow");
		else $when = sprintf_translate("in %s days", (int)round(($until - $now) / 86400));
		output_notl("%s", sprintf_translate("Through %s (%s)", date("M d, Y", $until), $when));
	}
	rawoutput("</td>" . resurrection_admin_cell($aff));
	// The accounts the ban matches, by name, each linking to its account; a long list is cut with a count. The xml
	// address above (1.1.2's "Click to show users") still answers: the list registers it for each ban, as 1.1.2's link did.
	addnav("", "user.php?op=removeban&subop=xml&ip=" . rawurlencode($row['ipfilter']) . "&id=" . rawurlencode($row['uniqueid']));
	$matched = resurrection_ban_affects((string)$row['ipfilter'], (string)$row['uniqueid']);
	if ($matched['total'] === 0) {
		output("No account");
	} else {
		rawoutput("<ul class='rz-affects'>");
		foreach ($matched['accounts'] as $account) {
			$link = "user.php?op=edit&userid=" . (int)$account['acctid'];
			addnav("", $link);
			rawoutput("<li><a href='$link'>");
			output_notl("`&%s`0", $account['name']);
			rawoutput("</a></li>");
		}
		rawoutput("</ul>");
		if ($matched['total'] > count($matched['accounts'])) {
			output("and %s more", $matched['total'] - count($matched['accounts']));
		}
	}
	rawoutput("</td>" . resurrection_admin_cell($bauth));
	output_notl("`&%s`0", $row['banner']);
	rawoutput("</td>" . resurrection_admin_cell($l));
	output_notl("%s", relativedate($row['lasthit']));
	rawoutput("</td>");
	// Lift ban asks first (maintenance task 15); it stays a POST with its token.
	rawoutput(resurrection_admin_actions($actions));
	rawoutput('<form action="user.php?op=delban" method="POST"' . resurrection_presentation('inline-form') . '>' . resurrection_csrf_field());
	rawoutput('<input type="hidden" name="ipfilter" value="' . htmlspecialchars($row['ipfilter'], ENT_QUOTES, 'UTF-8') . '">');
	rawoutput('<input type="hidden" name="uniqueid" value="' . htmlspecialchars($row['uniqueid'], ENT_QUOTES, 'UTF-8') . '"><button class="button" type="submit"'
		. resurrection_confirm_attribute(translate_inline("Lift this ban? The accounts it matches can sign in again at once.")) . '>');
	output_notl('%s', $liftban);
	rawoutput('</button></form>');
	rawoutput(resurrection_admin_actions_close());
	addnav('', 'user.php?op=delban');
	rawoutput("</tr>");
	$i++;
}
rawoutput(resurrection_admin_table_close());
?>
