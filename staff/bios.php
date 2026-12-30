<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/admin_authority.php");

tlschema("bio");
check_su_access(SU_EDIT_COMMENTS);

try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'block', 'unblock'], '');
	$userid = \Resurrection\Http\Input::integer($_GET, 'userid', 0, 1);
	if ($userid > RESURRECTION_ADMIN_MAX_ID || ($op !== '' && $userid === 0)) throw new InvalidArgumentException('Invalid account.');
} catch (InvalidArgumentException $error) {
	// In the game's frame with the way back to the bios (Phase 6 task 27, no dead ends).
	resurrection_refuse_page(400, 'Invalid bio request.', 'Bios', 'Invalid bio request.', ['Return to the bios', 'staff/bios.php']);
}
// 1.1.2 blocked and unblocked on these GET links, mailing before an unchecked UPDATE. Only the protected
// POST forms below act; the notice and the account write now commit together.
if ($op != "") resurrection_bio_moderate($op, $userid);
$sql = "SELECT name,acctid,bio,biotime FROM " . db_prefix("accounts") . " WHERE biotime<'9999-12-31' AND bio>'' ORDER BY biotime DESC LIMIT 100";
$result = db_query($sql);
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Bios");
$block = translate_inline("Block");
// Maintenance task 15: plain headings, each list a list, and a line in words when a list is empty (1.1.2 printed
// "Player Bios:" and "Blocked Bios:" over nothing).
$heading = static function (string $text): void {
	rawoutput("<h3 class='rz-bios-heading'>" . htmlspecialchars(translate_inline($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</h3>");
};
$empty = static function (string $text): void {
	rawoutput("<p class='rz-empty'>" . htmlspecialchars(translate_inline($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</p>");
};
$heading("Player bios, latest first");
$number=db_num_rows($result);
if ($number === 0) $empty("No player has a bio showing.");
else rawoutput("<ul class='rz-bios'>");
for ($i=0;$i<$number;$i++){
	$row = db_fetch_assoc($result);
	rawoutput("<li>");
	if ($row['biotime']>$session['user']['recentcomments'])
		rawoutput("<img src='images/new.gif' alt='&gt;' width='3' height='5' align='absmiddle'> ");
	resurrection_bio_form('block', $row, $block);
	output_notl(" `&%s`0: `^%s`0", $row['name'], soap($row['bio']));
	rawoutput("</li>");
}
if ($number > 0) rawoutput("</ul>");
db_free_result($result);
require_once("lib/superusernav.php");
superusernav();

addnav("Moderation");

if ($session['user']['superuser'] & SU_EDIT_COMMENTS)
	addnav("Return to Comment Moderation","staff/moderate.php");

addnav("Refresh","staff/bios.php");
$sql = "SELECT name,acctid,bio,biotime FROM " . db_prefix("accounts") . " WHERE biotime>'9000-01-01' AND bio>'' ORDER BY biotime DESC LIMIT 100";
$result = db_query($sql);
$heading("Blocked bios");
$unblock = translate_inline("Unblock");
$number=db_num_rows($result);
if ($number === 0) $empty("No bio is blocked.");
else rawoutput("<ul class='rz-bios'>");
for ($i=0;$i<$number;$i++){
	$row = db_fetch_assoc($result);
	rawoutput("<li>");
	resurrection_bio_form('unblock', $row, $unblock);
	output_notl(" `&%s`0: `^%s`0", $row['name'], soap($row['bio']));
	rawoutput("</li>");
}
if ($number > 0) rawoutput("</ul>");
db_free_result($result);
page_footer();
?>