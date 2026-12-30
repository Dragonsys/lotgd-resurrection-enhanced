<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once("lib/charcleanup.php");
require_once("lib/admin_authority.php");
require_once("lib/user_editor.php");
// The list's Del button: POST, CSRF and a one-use intent bound to the account it was shown for. The cleanup, the
// account row, the news line and the debug log commit together or not at all. An account that is already gone
// (deleted since the list was shown, or a repeated form) reports 1.1.2's "0 user deleted." and changes nothing.
// Maintenance task 20: the first press asks on a page from the server, saying what deleting a character removes
// (docs/HOST-GUIDE.md, section 7); only the answer (confirmed=1, with the intent issued again) deletes.
try { resurrection_admin_fields(['confirmed']); }
catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor'); }
$row = resurrection_admin_account($userid, 'acctid,login,name,level,dragonkills');
$deleted = 0;
if ($row !== null) {
	resurrection_consume_action('user-delete-' . $userid, resurrection_user_delete_context($row));
	require_once("lib/admin_table.php");
	$lines = [
		translate_inline("Deleted: the account and what exists only about the player: its saved page, comments, mail sent and received, news lines, module preferences, account mail links, debug log lines, poll votes, its petitions with the staff's discussion of them, and its account mail log rows older than a day."),
		translate_inline("Kept without the player: what other players and staff rely on. A deleted comment kept for the moderation history shows \"Deleted character\" as its author, and so do the creatures, taunts, translations and modules a deleted staff member wrote or installed. Debug log lines about another account, petitions the player closed, clan and Message of the day texts the player wrote and game log lines stay, with the account taken out."),
		translate_inline("Kept as they are: bans, so a ban outlives the account it was made for; and the lines that record the deletion and name the player: the Daily News line and your debug log line."),
		translate_inline("This cannot be undone."),
	];
	if ($userid === (int)$session['user']['acctid']) $lines[] = translate_inline("This is your own account: you are signed out on your next page.");
	resurrection_staff_question("staff/user.php?op=del&userid=$userid", "Accounts", translate_inline("Delete this account?"),
		sprintf_translate("%s (login %s, account %s, level %s, %s dragon kills)", full_sanitize((string)$row['name']), (string)$row['login'], $userid, $row['level'], $row['dragonkills']),
		$lines, translate_inline("Delete the account"), "staff/user.php", ['user-delete-' . $userid, resurrection_user_delete_context($row)]);
	try {
		$deleted = resurrection_admin_mutation(function () use ($userid) {
			try { $row = resurrection_char_delete($userid, CHAR_DELETE_MANUAL); }
			catch (OutOfBoundsException $error) { return 0; }
			addnews("`#%s was unmade by the gods.", $row['name'], true);
			debuglog("deleted user" . $row['name'] . "'0");
			return 1;
		}, $userid);
	} catch (ResurrectionCharacterDeletionVetoed $error) {
		// A module kept the account: nothing was deleted, and the page says so.
		$deleted = 0;
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor'); }
	// An editor who deleted their own account keeps 1.1.2's result page; the next request ends the session.
	// The page save must not write output for the deleted account.
	if ($deleted && $userid === (int)$session['user']['acctid'] && !defined('NO_SAVE_USER')) define('NO_SAVE_USER', true);
}
output($deleted." user deleted.");
