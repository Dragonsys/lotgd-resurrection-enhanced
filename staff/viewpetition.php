<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
require_once dirname(__DIR__) . '/src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready

require_once("lib/common.php");
require_once("lib/commentary.php");
require_once("lib/http.php");
require_once("lib/petition_admin.php");

tlschema("petition");

check_su_access(SU_EDIT_PETITIONS);

try {
	// op=del stays disabled, as in 1.1.2.
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'view', 'setstat'], '');
	$id = \Resurrection\Http\Input::integer($_GET, 'id', 0, 1);
	if ($id > RESURRECTION_PETITION_MAX_ID || ($op !== '' && $id === 0)) throw new InvalidArgumentException('Invalid petition.');
	$requestedPage = \Resurrection\Http\Input::integer($_GET, 'page', 0, 1);
	$viewpageinfo = \Resurrection\Http\Input::integer($_GET, 'viewpageinfo', 0, 0);
	if ($viewpageinfo > 1) throw new InvalidArgumentException('Invalid details flag.');
} catch (InvalidArgumentException $error) { http_response_code(400); exit('Invalid petition request.'); }

addcommentary();

// Maintenance task 15: the statuses are named in words (lib/petition_status.php), in 1.1.2's order and numbers.
$statuses = resurrection_petition_status_names();

// addcommentary() has already required POST, CSRF and a section this viewer was shown.
if (isset($_POST['insertcommentary']) && trim($_POST['insertcommentary'])!="" && $id > 0 && $_POST['section'] === "pet-$id") {
	/* Update the bug if someone adds comments as well */
	db_query("UPDATE " . db_prefix("petitions") . " SET closeuserid=?,closedate=? WHERE petitionid=?", true,
		[(int)$session['user']['acctid'], date("Y-m-d H:i:s"), $id]);
}

if ($op == "setstat") {
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('Use the petition status form.'); }
	try {
		$setstat = \Resurrection\Http\Input::integer($_POST, 'setstat', -1, 0);
		if (!isset($statuses[$setstat])) throw new InvalidArgumentException('Invalid petition status.');
		resurrection_petition_set_status($id, $setstat);
	} catch (InvalidArgumentException $error) { http_response_code(400); exit('Invalid petition status.');
	} catch (OutOfBoundsException $error) { http_response_code(404); exit('Petition not found.');
	} catch (DomainException $error) { http_response_code(409); exit('Petition changed. Reload before acting.');
	} catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); http_response_code(500); exit('Petition status was not changed.'); }
	// As in 1.1.2, a status change returns to the petition list.
	$op = "";
}

// Eric decide he didn't want petitions to be manually deleted
//
//if ($op=="del"){
//	$sql = "DELETE FROM " . db_prefix("petitions") . " WHERE petitionid='$id'";
//	db_query($sql);
//	$sql = "DELETE FROM " . db_prefix("commentary") . " WHERE section='pet-$id'";
//	db_query($sql);
//	invalidatedatacache("petition_counts");
//	$op="";
//}
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Petitions");
require_once("lib/superusernav.php");
superusernav();
if ($op==""){
	// Historical retention runs on the list view; it is time-driven, bound and idempotent.
	try {
		$expired = resurrection_petition_cleanup();
	} catch (Throwable $error) {
		$expired = null;
	}
	reset($statuses);
	$sort = "";
	$sortparams = array();
	$pos = 0;
	while (list($key,$val)=resurrection_array_next($statuses)){
		$sort.=" WHEN ? THEN ?";
		array_push($sortparams, (int)$key, $pos);
		$pos++;
	}

	$petitionsperpage = 50;
	$sql = "SELECT count(petitionid) AS c from ".db_prefix("petitions");
	$result = db_query($sql);
	$row = db_fetch_assoc($result);
	$totalpages = ceil($row['c']/$petitionsperpage);

	$page = $requestedPage === 0 ? "" : $requestedPage;
	if ($page == "") {
		if (isset($session['petitionPage'])){
			$page = (int)$session['petitionPage'];
		}else{
			$page = 1;
		}
	}
	if ($page < 1) $page = 1;
	if ($page > $totalpages) $page = $totalpages;
	$session['petitionPage'] = $page;

	// No need to show the pages if there is only one.
	if ($totalpages != 1)  {
		addnav("Page");
		for ($x=1; $x <= $totalpages; $x++){
			if ($page == $x){
				addnav(array("`b`#Page %s`0`b", $x),"staff/viewpetition.php?page=$x");
			}else{
				addnav(array("Page %s", $x),"staff/viewpetition.php?page=$x");
			}
		}
	}
	$offset = $page > 1 ? ($page-1) * $petitionsperpage : 0;

	$sql =
	"SELECT
		petitionid,
		".db_prefix("accounts").".name,
		".db_prefix("petitions").".date,
		".db_prefix("petitions").".status,
		".db_prefix("petitions").".body,
		".db_prefix("petitions").".closedate,
		accts.name AS closer,
		CASE status $sort END AS sortorder
	FROM
		".db_prefix("petitions")."
	LEFT JOIN
		".db_prefix("accounts")."
	ON	".db_prefix("accounts").".acctid=".db_prefix("petitions").".author
	LEFT JOIN
		".db_prefix("accounts")." AS accts
	ON	accts.acctid=".db_prefix("petitions").".closeuserid
	ORDER BY
		sortorder ASC,
		date ASC
	LIMIT ?,?";
	$result = db_query($sql, true, array_merge($sortparams, array((int)$offset, $petitionsperpage)));
	addnav("Petitions");
	addnav("Refresh","staff/viewpetition.php");
	// Maintenance task 15: a table with header cells and a caption, each column named in words (1.1.2's "Num", "Ops"
	// and "Com"), the statuses as group headings, and the row's actions in one Actions column: View, a choice of every
	// status by name with Set status, and Close, which asks first. 1.1.2 offered Close and three single letters (U, P, E)
	// decoded by a key under the list.
	$number = translate_inline("Number");
	$from = translate_inline("From");
	$sent = translate_inline("Sent");
	$notes = translate_inline("Staff notes");
	$last = translate_inline("Last updated by");
	$when = translate_inline("Updated");
	$actions = translate_inline("Actions");
	$view = translate_inline("View");
	$caption = $totalpages > 1
		? sprintf_translate("Petitions by status, oldest first, page %s of %s", $page, $totalpages)
		: translate_inline("Petitions by status, oldest first");
	rawoutput(resurrection_admin_table_open($caption, [$number, $from, $sent, $notes, $last, $when, $actions], 'rz-petition-list'));
	$i=0;
	$laststatus=-1;
	$shown = 0;
	while($row = db_fetch_assoc($result)){
		$shown++;
		$pid = (int)$row['petitionid'];
		$res = db_query("SELECT count(commentid) AS c FROM ". db_prefix("commentary") .  " WHERE section=?", true, array("pet-$pid"));
		$counter = db_fetch_assoc($res);
		if (array_key_exists('status', $row) && $row['status']!=$laststatus){
			rawoutput(resurrection_admin_group($statuses[(int)$row['status']] ?? (string)$row['status'], 7));
			$i = 0;
			$laststatus=$row['status'];
		}
		rawoutput(resurrection_admin_row($i++));
		rawoutput(resurrection_admin_cell($number));
		output_notl("%s", $row['petitionid']);
		rawoutput("</td>" . resurrection_admin_cell($from));
		if ($row['name']==""){
			// A visitor's petition: the name it gave, as text (maintenance task 15; 1.1.2 showed its stored line,
			// "[charname] = ...", with the markup's characters stripped).
			$v = '';
			foreach (resurrection_petition_fields((string)$row['body']) as [$key, $value]) {
				if ($key === 'charname') { $v = $value; break; }
			}
			// Make sure we don't get something too large.. 50 chars max
			$v = mb_substr(trim($v), 0, 50);
			rawoutput("<span class='rz-petition-visitor'>" . resurrection_admin_text($v === '' ? translate_inline("No name given") : $v) . "</span> ");
			output("(not signed in)");
		}else{
			output_notl("`&%s`0", $row['name']);
		}
		rawoutput("</td>" . resurrection_admin_cell($sent));
		output_notl("`7%s`0", reltime(strtotime($row['date'])));
		rawoutput("</td>" . resurrection_admin_cell($notes));
		output_notl("`#%s`0", $counter['c']);
		rawoutput("</td>" . resurrection_admin_cell($last));
		output_notl("`^%s`0", $row['closer']);
		rawoutput("</td>" . resurrection_admin_cell($when));
		// Never-updated petitions stay blank: NULL on fresh installs, the zero date in upgraded 1.1.2 data (which PHP 5 compared equal to 0).
		if ($row['closedate'] !== null && $row['closedate'] !== RESURRECTION_PETITION_ZERO_DATE) output_notl("`7%s`0", reltime(strtotime($row['closedate'])));
		rawoutput("</td>" . resurrection_admin_actions($actions));
		rawoutput("<a href='staff/viewpetition.php?op=view&id=$pid'>" . resurrection_admin_text($view) . "</a>");
		addnav("","staff/viewpetition.php?op=view&id=$pid");
		// Status changes are POST forms bound to this petition's current status.
		rawoutput(resurrection_petition_status_controls($pid, (int)$row['status']));
		rawoutput(resurrection_admin_actions_close() . "</tr>");
	}
	if ($shown === 0) {
		rawoutput(resurrection_admin_row(0) . "<td colspan='7' class='rz-admin-empty'>" . resurrection_admin_text(translate_inline("No petitions.")) . "</td></tr>");
	}
	rawoutput(resurrection_admin_table_close());
	// Maintenance task 5 (D9): 1.1.2 said closed petitions "will automatically delete themselves", but only this list
	// deleted them; daily maintenance deletes them now (lib/retention.php), and this list still does.
	output("`i(Daily maintenance deletes closed petitions once they have been closed for 7 days)`i");
	if ($expired === null) {
		output("`n`\$Expired closed petitions could not be removed this time; nothing was deleted.`0");
	} elseif ($expired > 0) {
		output("`n`i%s expired closed petition(s) and their commentary were removed.`i", $expired);
	}
	// What each status is for, in plain words (1.1.2's key decoded single letters; the list names each status now).
	rawoutput("<h3 class='rz-petition-meanings-heading'>" . resurrection_admin_text(translate_inline("What each status means")) . "</h3><dl class='rz-fields rz-petition-meanings'>");
	foreach (RESURRECTION_PETITION_STATUS_MEANINGS as $status => $meaning) {
		rawoutput("<dt>" . resurrection_admin_text($statuses[$status]) . "</dt><dd>" . resurrection_admin_text(translate_inline($meaning)) . "</dd>");
	}
	rawoutput("</dl>");
	modulehook("petitions-descriptions", array());
}elseif($op=="view"){
	$sql = "SELECT " . db_prefix("accounts") . ".name," .  db_prefix("accounts") . ".login," .  db_prefix("accounts") . ".acctid," .  "date,closedate,status,petitionid,ip,body,pageinfo," .  "accts.name AS closer FROM " .  db_prefix("petitions") . " LEFT JOIN " .  db_prefix("accounts") . " ON " .  db_prefix("accounts") . ".acctid=author LEFT JOIN " .  db_prefix("accounts") . " AS accts ON accts.acctid=".  "closeuserid WHERE petitionid=? ORDER BY date ASC";
	$result = db_query($sql, true, array($id));
	$row = db_fetch_assoc($result);
	if (!$row) { http_response_code(404); exit('Petition not found.'); }
	if ($viewpageinfo==1){
		addnav("Hide Details","staff/viewpetition.php?op=view&id=$id");
	}else{
		addnav("D?Show Details","staff/viewpetition.php?op=view&id=$id&viewpageinfo=1");
	}
	addnav("V?Petition Viewer","staff/viewpetition.php");

	addnav("User Ops");

	addnav("User Ops");
	if (isset($row['login'])) {
		addnav("View User Biography","bio.php?char=" . $row['acctid']
						. "&ret=%2Fviewpetition.php%3Fop%3Dview%26id=" . $id);
	}
	if ($row['acctid']>0 && $session['user']['superuser'] & SU_EDIT_USERS){
		addnav("User Ops");
		addnav("R?Edit User Record","staff/user.php?op=edit&userid={$row['acctid']}&returnpetition=$id");
	}
	if ($row['acctid']>0 && $session['user']['superuser'] & SU_EDIT_DONATIONS){
		addnav("User Ops");
		addnav("Edit contributor points","staff/donators.php?op=add1&name=".rawurlencode($row['login'])."&ret=".urlencode($_SERVER['REQUEST_URI']));
	}
	$write = translate_inline("Write mail");
	// We assume that petitions are handled in default language
	$yourpeti = translate_mail("Your Petition",0);
	$peti = translate_mail("Petition",0);
	// For email replies, make sure we don't overflow the URI buffer.
	// Bodies are stored raw now; 1.1.2's stripslashes() only undid magic quotes.
	$reppet = substr($row['body'], 0, 2000);
	// Maintenance task 15: the petition as labelled values, each escaped once. 1.1.2 printed its stored text with
	// output_array()'s "[charname] = Aldric" lines and the address as "[ipaddress] = ...".
	$field = static function (string $label): void { rawoutput("<dt>" . resurrection_admin_text($label) . "</dt><dd>"); };
	rawoutput("<dl class='rz-fields rz-petition-record'>");
	$field(translate_inline("Petition"));
	output_notl("%s", $row['petitionid']);
	rawoutput("</dd>");
	$field(translate_inline("From"));
	if ((string)$row['name'] !== '') {
		output_notl("`^%s`0", $row['name']);
	} else {
		output("No account (sent by a visitor who was not signed in)");
	}
	if ($row['login']>"") {
		rawoutput(" <a href=\"mail.php?op=write&to=".rawurlencode($row['login'])."&body=".rawurlencode("\n\n----- $yourpeti -----\n$reppet")."&subject=RE:+".rawurlencode($peti)."\">" . resurrection_admin_text($write) . "</a>");
	}
	rawoutput("</dd>");
	$field(translate_inline("Sent"));
	output_notl("%s (%s)", $row['date'], reltime(strtotime($row['date'])));
	rawoutput("</dd>");
	$field(translate_inline("Status"));
	output_notl("%s", $statuses[(int)$row['status']] ?? (string)$row['status']);
	rawoutput("</dd>");
	if ($row['closedate'] !== null && $row['closedate'] !== RESURRECTION_PETITION_ZERO_DATE) {
		$field(translate_inline("Last updated"));
		output("`^%s`0 on %s (%s)", (string)$row['closer'], $row['closedate'], reltime(strtotime($row['closedate'])));
		rawoutput("</dd>");
	}
	rawoutput("</dl>");
	// Petition Ops were GET navs in 1.1.2; they are now POST forms bound to the current status, as on the list.
	rawoutput("<div class='rz-actions rz-petition-actions' role='group' aria-label=\"" . resurrection_admin_text(translate_inline("Petition status")) . "\">");
	rawoutput(resurrection_petition_status_controls($id, (int)$row['status']));
	rawoutput("</div>");
	rawoutput("<h3>" . resurrection_admin_text(translate_inline("What was sent")) . "</h3><dl class='rz-fields rz-petition-sent'>");
	$field(translate_inline("IP address"));
	output_notl("%s", (string)$row['ip']);
	rawoutput("</dd>");
	foreach (resurrection_petition_fields((string)$row['body']) as [$name, $value]) {
		$field(resurrection_petition_field_label($name));
		if (trim($value) === '') {
			rawoutput("<span class='rz-empty'>" . resurrection_admin_text(translate_inline("None")) . "</span>");
		} elseif ($name === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) !== false) {
			$mailto = "mailto:" . rawurlencode($value) . "?subject=" . rawurlencode("RE: $peti") . "&body=" . rawurlencode("\n\n----- $yourpeti -----\n" . $reppet);
			rawoutput("<a href=\"" . resurrection_admin_text($mailto) . "\">" . resurrection_admin_text($value) . "</a>");
		} else {
			rawoutput(nl2br(resurrection_admin_text($value), false));
		}
		rawoutput("</dd>");
	}
	rawoutput("</dl>");
	commentdisplay("`n`@Staff notes:`0`n", "pet-$id","Add information",200);
	if ($viewpageinfo){
		output("`n`n`@Page Info:`&`n");
		$body = HTMLEntities((string)$row['pageinfo'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"));
		$body = preg_replace("'([[:alnum:]_.-]+[@][[:alnum:]_.-]{2,}([.][[:alnum:]_.-]{2,})+)'i","<a href='mailto:\\1?subject=RE: $peti&body=".str_replace("+"," ",URLEncode("\n\n----- $yourpeti -----\n".$row['body']))."'>\\1</a>",$body);
		$body = preg_replace("'([\\[][[:alnum:]_.-]+[\\]])'i","<span class='colLtRed'>\\1</span>",$body);
		rawoutput(resurrection_presentation("typed").nl2br($body)."</span>");
	}
}

if ($id && $op != ""){
	$prevsql="SELECT p1.petitionid, p1.status FROM ".db_prefix("petitions")." AS p1, ".db_prefix("petitions")." AS p2
			WHERE p1.petitionid<? AND p2.petitionid=? AND p1.status=p2.status ORDER BY p1.petitionid DESC LIMIT 1";
	$prevresult=db_query($prevsql, true, array($id, $id));
	$prevrow=db_fetch_assoc($prevresult);
	if ($prevrow){
		$previd=$prevrow['petitionid'];
		$s=$prevrow['status'];
		$status=$statuses[$s];
		addnav("Navigation");
		addnav(array("Previous %s",$status),"staff/viewpetition.php?op=view&id=$previd");
	}
	$nextsql="SELECT p1.petitionid, p1.status FROM ".db_prefix("petitions")." AS p1, ".db_prefix("petitions")." AS p2
			WHERE p1.petitionid>? AND p2.petitionid=? AND p1.status=p2.status ORDER BY p1.petitionid ASC LIMIT 1";
	$nextresult=db_query($nextsql, true, array($id, $id));
	$nextrow=db_fetch_assoc($nextresult);
	if ($nextrow){
		$nextid=$nextrow['petitionid'];
		$s=$nextrow['status'];
		$status=$statuses[$s];
		addnav("Navigation");
		addnav(array("Next %s",$status),"staff/viewpetition.php?op=view&id=$nextid");
	}
}
page_footer();
?>