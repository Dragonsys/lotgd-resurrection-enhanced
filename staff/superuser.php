<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/commentary.php");
require_once("lib/sanitize.php");
require_once("lib/http.php");

check_su_access(0xFFFFFFFF &~ SU_DOESNT_GIVE_GROTTO);
addcommentary();
tlschema("superuser");

require_once("lib/superusernav.php");
superusernav();

$op = httpget('op');
if ($op=="keepalive"){
	// A session keepalive. It writes only the admin's own laston, a server value that every page view writes in
	// saveuser() (1.1.2 too), so it stays a GET without CSRF. The query is bound, and the page refreshes itself:
	// 1.1.2 echoed the raw request URI into the refresh tag.
	db_query("UPDATE " . db_prefix("accounts") . " SET laston=? WHERE acctid=?", true, [date("Y-m-d H:i:s"), (int)$session['user']['acctid']]);
	echo '<html><meta http-equiv="Refresh" content="30;url=superuser.php?op=keepalive"></html><body>'.date("Y-m-d H:i:s")."</body></html>";
	exit();
}elseif ($op=="newsdelete"){
	// 1.1.2 deleted on a GET link with newsid pasted into SQL, for any staff flag that enters the grotto. news.php shows
	// the Del button only to comment moderators, so that flag guards the delete. It is a POST with CSRF and a one-use
	// intent bound to the news line as it was shown, and it returns only to the news page.
	require_once("lib/admin_tools.php");
	require_once("lib/return_links.php");
	check_su_access(SU_EDIT_COMMENTS);
	resurrection_tool_post(['confirmed']);
	$newsid = filter_var(httpget('newsid'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>4294967295]]);
	if ($newsid === false) { http_response_code(400); exit('Invalid request.'); }
	$rows = db_query("SELECT * FROM " . db_prefix("news") . " WHERE newsid=?", true, [$newsid]);
	if (count($rows) !== 1) { http_response_code(404); exit('This news line no longer exists.'); }
	resurrection_consume_action('news-delete-' . $newsid, resurrection_news_delete_context($rows[0]));
	// Maintenance task 20: Del asks on a page from the server first (its intent, spent above, is issued again for the
	// answer); Cancel goes back to the news page it was pressed on.
	if (!array_key_exists('confirmed', $_POST)) page_header("Daily News");
	require_once("lib/admin_table.php");
	$return = resurrection_news_return(httpget('return'));
	resurrection_staff_question("staff/superuser.php?op=newsdelete&newsid=$newsid&return=" . URLEncode((string)httpget('return')), "Daily News", translate_inline("Delete this news line?"),
		sprintf_translate("%s (%s)", resurrection_news_line_text($rows[0]), (string)$rows[0]['newsdate']),
		[translate_inline("It is deleted for good: nobody sees it in the Daily News again.")],
		translate_inline("Delete the news line"), $return, ['news-delete-' . $newsid, resurrection_news_delete_context($rows[0])]);
	resurrection_tool_transaction(function () use ($newsid, $rows) {
		$locked = db_query("SELECT * FROM " . db_prefix("news") . " WHERE newsid=? FOR UPDATE", true, [$newsid]);
		if (count($locked) !== 1 || resurrection_news_delete_context($locked[0]) !== resurrection_news_delete_context($rows[0])) throw new DomainException('News changed.');
		db_query("DELETE FROM " . db_prefix("news") . " WHERE newsid=?", true, [$newsid]);
	}, 'the news');
	redirect(resurrection_news_return(httpget('return')));
}

if ($op == "tlinks") {
	// Maintenance task 17: the translator's T links switch (lib/translator_switch.php), a POST with its token, shown on a
	// translator's Staff home; it comes back here.
	require_once("lib/translator_switch.php");
	resurrection_translator_switch_handle("staff/superuser.php");
}

if ($op == "chat") {
	// Maintenance task 14 (Jim's decision of 2026-12-02): the Grotto's flavour text and its staff chat, on their own page,
	// Staff chat, reached from Staff home. The same section ("superuser"), the same lines and the same posting rules
	// (addcommentary(), above); the comment form posts back to this address. In the shell it is Staff home's page.
	page_header("Staff chat");
	output("`^You duck into a secret cave that few know about. ");
	if ($session['user']['sex']){
		output("Inside you are greeted by the sight of numerous muscular bare-chested men who wave palm fronds at you and offer to feed you grapes as you lounge on Greco-Roman couches draped with silk.`n`n");
	}else{
		output("Inside you are greeted by the sight of numerous scantily clad buxom women who wave palm fronds at you and offer to feed you grapes as you lounge on Greco-Roman couches draped with silk.`n`n");
	}
	commentdisplay("", "superuser","Engage in idle conversation with other gods:",25);
	page_footer();
}

// The page the shell's Staff home entry opens (Maintenance task 13; 1.1.2's "Superuser Grotto"), titled as the entry.
// Maintenance task 14: a dashboard (lib/staff_home.php): the update notice (Maintenance task 7), the health tiles, what
// waits for staff and the game log's last lines, each only for staff whose flags open the page it comes from. The page
// only reads what the game stores: it connects nowhere. Its own link is Staff chat, with no hotkey: every letter of its
// name is a key the navigation's entries keep from the Grotto.
page_header("Staff home");
addnav(" ?Staff chat", "staff/superuser.php?op=chat");
require_once("lib/staff_home.php");
resurrection_staff_home_render();
// Maintenance task 13: the Grotto's links (Actions, Editors, Mechanics and Module Configurations) are the staff
// shell's side navigation (lib/staff_shell.php), on every staff page, under the names of the pages they open. The
// superuser hook still runs here, as the Grotto ran it; its links are the navigation's Module editors, and what it
// prints stays on this page.
resurrection_staff_shell_module_links(true);

page_footer();
?>