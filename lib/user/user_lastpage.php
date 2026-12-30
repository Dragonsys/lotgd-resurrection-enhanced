<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/*
 * The last page the account was sent (Maintenance task 99, issue #97): the User Editor's "View last page hit". It opened
 * the stored page in a pop-up window, as a bare document; it is now a page of the staff area (the staff shell), with the
 * account's name, the stored page in a sandboxed frame as large as the editor's own, and the way back to the account.
 * The frame's source is the same sandboxed document as before (user.php?op=lasthit), which the editor's own page shows
 * too. An account with no stored page says so.
 */
$found = db_query("SELECT name, login FROM " . db_prefix('accounts') . " WHERE acctid=?", true, [$userid]);
$stored = db_query("SELECT LENGTH(output) AS n FROM " . db_prefix("accounts_output") . " WHERE acctid=?", true, [$userid]);

addnav("Navigation");
if (!is_array($found) || $found === []) {
	// An account that is not there is said on the staff page, in the frame, with the way back to the list.
	http_response_code(404);
	addnav("Back to the user editor","staff/user.php");
	output("`\$No account was found with that number.`0`n");
} else {
addnav("Back to the account","staff/user.php?op=edit&userid=$userid$returnpetition");
addnav("","staff/user.php?op=lasthit&userid=$userid");
output("`b`2The last page hit by`0`b `^%s`0`n`n", $found[0]['name']);
if ((int)($stored[0]['n'] ?? 0) > 0) {
	rawoutput("<iframe src='staff/user.php?op=lasthit&userid=$userid' width='100%' height='600' title='" . htmlspecialchars(sprintf(translate_inline("Last page hit by %s"), $found[0]['login']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>");
	output("Your browser cannot show frames, so the page cannot be shown here.");
	rawoutput("</iframe>");
} else {
	output("This account has no stored page.");
}
}
