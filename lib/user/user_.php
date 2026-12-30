<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../user_editor.php';
require_once __DIR__ . '/../account_list.php';
if ($display == 1){
	// Maintenance task 15: a table with header cells and a caption, each row's actions named in one Actions column, and a
	// card a row on a phone. The sort links keep the search and the page; the page links keep the sort and the search.
	$q = is_string($query) ? $query : "";
	$chosen = is_string($sort) ? $sort : "";
	$shownpage = (int)$listpage;
	$ed = translate_inline("Edit");
	$del = translate_inline("Delete");
	$ban = translate_inline("Ban");
	$log = translate_inline("Debug log");
	$columns = [];
	foreach (RESURRECTION_ACCOUNT_SORTS as $column => $heading) {
		$columns[] = [translate_inline($heading), resurrection_account_list_link($column, $q, $shownpage)];
	}
	$actions = translate_inline("Actions");
	$columns[] = $actions;
	$labels = array_map(static fn($heading) => translate_inline($heading), RESURRECTION_ACCOUNT_SORTS);
	rawoutput("<p class='rz-admin-summary'>" . resurrection_admin_text(resurrection_account_list_summary($searchtotal, $shownpage, count($searchresult), $q)) . "</p>");
	rawoutput(resurrection_admin_table_open($q === "" ? translate_inline("Accounts") : sprintf_translate("Accounts matching \"%s\"", $q), $columns));
	$rn=0;
	$oorder = "";
	$number3=db_num_rows($searchresult);
	for ($i=0;$i<$number3;$i++){
		$row=db_fetch_assoc($searchresult);
		$laston = relativedate($row['laston']);
		$loggedin =
			(date("U") - strtotime($row['laston']) <
			 getsetting("LOGINTIMEOUT",900) && $row['loggedin']);
		if ($loggedin)
			$laston=translate_inline("`#Online`0");
		$row['laston']=$laston;
		$ordercolumn = explode(' ', $order)[0];
		if ($row[$ordercolumn]!=$oorder) $rn++;
		$oorder = $row[$ordercolumn];
		rawoutput(resurrection_admin_row($rn));
		rawoutput(resurrection_admin_cell($labels['acctid']));
		output_notl("%s", $row['acctid']);
		rawoutput("</td>" . resurrection_admin_cell($labels['login']));
		output_notl("%s", $row['login']);
		rawoutput("</td>" . resurrection_admin_cell($labels['name']));
		output_notl("`&%s`0", $row['name']);
		rawoutput("</td>" . resurrection_admin_cell($labels['level']));
		output_notl("`^%s`0", $row['level']);
		rawoutput("</td>" . resurrection_admin_cell($labels['laston']));
		output_notl("%s", $row['laston']);
		rawoutput("</td>" . resurrection_admin_cell($labels['gentimecount']));
		output_notl("%s", $row['gentimecount']);
		rawoutput("</td>" . resurrection_admin_cell($labels['lastip'], 'rz-cell-wrap'));
		output_notl("%s", $row['lastip']);
		rawoutput("</td>" . resurrection_admin_cell($labels['uniqueid'], 'rz-cell-id'));
		output_notl("%s", $row['uniqueid']);
		rawoutput("</td>" . resurrection_admin_cell($labels['emailaddress'], 'rz-cell-wrap'));
		output_notl("%s", $row['emailaddress']);
		rawoutput("</td>");
		// Del is a protected POST bound to this account; GET never deletes. Maintenance task 20: it asks on a page from the
		// server first (lib/user/user_del.php), not in the browser.
		// The links are tap targets on a phone (rz-tap-phone, Phase 6 task 18, N3); the Delete button already is.
		rawoutput(resurrection_admin_actions($actions));
		rawoutput("<a class='rz-tap-phone' href='staff/user.php?op=edit&userid={$row['acctid']}$m'>$ed</a>");
		rawoutput("<a class='rz-tap-phone' href='staff/user.php?op=setupban&userid={$row['acctid']}'>$ban</a>");
		rawoutput("<a class='rz-tap-phone' href='staff/user.php?op=debuglog&userid={$row['acctid']}'>$log</a>");
		rawoutput("<form method='POST' action='staff/user.php?op=del&userid={$row['acctid']}'" . resurrection_presentation('inline-form') . ">" .
			resurrection_action_fields('user-delete-' . (int)$row['acctid'], resurrection_user_delete_context($row)) .
			"<button type='submit' class='button'>" . htmlspecialchars($del, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</button></form>");
		rawoutput(resurrection_admin_actions_close());
		addnav("","staff/user.php?op=edit&userid={$row['acctid']}$m");
		addnav("","staff/user.php?op=del&userid={$row['acctid']}");
		addnav("","staff/user.php?op=setupban&userid={$row['acctid']}");
		addnav("","staff/user.php?op=debuglog&userid={$row['acctid']}");
		rawoutput("</tr>");
		$gentimecount+=$row['gentimecount'];
		$gentime+=$row['gentime'];
	}
	rawoutput(resurrection_admin_table_close());
	rawoutput(resurrection_admin_pager($shownpage, max(1, (int)ceil($searchtotal / RESURRECTION_ACCOUNT_PAGE_SIZE)),
		static fn(int $n): string => resurrection_account_list_link($chosen, $q, $n), translate_inline("Account pages")));
	output("Total hits on this page: %s`n", $gentimecount);
	output("Total CPU time on this page: %s seconds`n", round($gentime,3));
	output("Average page gen time is %s seconds`n", round($gentime/max($gentimecount,1),4));
}
?>
