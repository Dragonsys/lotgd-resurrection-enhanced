<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/dhms.php");
require_once("lib/admin_table.php");

tlschema("stats");

check_su_access(SU_EDIT_CONFIG);

page_header("Stats");
require_once("lib/superusernav.php");
superusernav();

$op = httpget("op");

// Maintenance task 17 (docs/MAINT17-20261203.md, "Stats"): the three views are one filter on the page, in place of This
// page's "Stats Types" links. The landing page is the totals: 1.1.2 offered it twice (the Stats entry and "Totals &
// Averages", stats.php?op=stats), and op=stats still opens it. Every list is a staff list with a caption and header cells.
$view = $op === "referers" || $op === "graph" ? $op : "stats";
// Maintenance task 18: the choices are named as the rest of the game names them, in plain words: the totals as their
// list's caption says; 1.1.2's "Top Referers", the players who referred others (Refer a Friend), not the Referring sites
// page; its "Logon Graph", the accounts by the day they last signed in. The addresses are 1.1.2's.
rawoutput(resurrection_admin_filter(translate_inline("Stats views"), translate_inline("Show"), [
	[translate_inline("Totals and averages"), "staff/stats.php", $view === "stats"],
	[translate_inline("Top referring players"), "staff/stats.php?op=referers", $view === "referers"],
	[translate_inline("Last sign-ins by day"), "staff/stats.php?op=graph", $view === "graph"],
]));

if ($view == "stats"){
	$sql = "SELECT sum(gentimecount) AS c, sum(gentime) AS t, sum(gensize) AS s, count(acctid) AS a FROM " . db_prefix("accounts");
	$result = db_query($sql);
	$row = db_fetch_assoc($result);
	$hits = (int)$row['c'];
	// Times and sizes in readable units (1.1.2 printed "0d0h0m0.065149542939561s" and "6,447,822b"); with no hits yet
	// there is no average (1.1.2 divided by zero).
	$none = translate_inline("None yet");
	$measures = [
		[translate_inline("Total accounts"), number_format((int)$row['a'])],
		[translate_inline("Total hits"), number_format($hits)],
		[translate_inline("Total page generation time"), resurrection_readable_duration((float)$row['t'])],
		[translate_inline("Total page generation size"), resurrection_readable_size((float)$row['s'])],
		[translate_inline("Average page generation time"), $hits > 0 ? resurrection_readable_duration((float)$row['t'] / $hits) : $none],
		[translate_inline("Average page generation size"), $hits > 0 ? resurrection_readable_size((float)$row['s'] / $hits) : $none],
	];
	$labels = [translate_inline("Measure"), translate_inline("Value")];
	rawoutput(resurrection_admin_table_open(translate_inline("Totals and averages for the accounts that exist now"), $labels, 'rz-stats-totals'));
	foreach ($measures as $i => [$measure, $value]) {
		rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($labels[0]) . resurrection_admin_text($measure) . "</td>"
			. resurrection_admin_cell($labels[1]) . resurrection_admin_text($value) . "</td></tr>");
	}
	rawoutput(resurrection_admin_table_close());
}elseif ($view=="referers"){
	// 1.1.2 put DESC on the GROUP BY here and in the graph, which MySQL 8 refuses. Each ORDER BY already sets the order.
	$labels = [translate_inline("Name"), translate_inline("Referrals"), translate_inline("Players referred")];
	rawoutput(resurrection_admin_summary(translate_inline("Under Players referred, a name in white has earned its referrer the referral reward; a name in red has not yet.")));
	rawoutput(resurrection_admin_table_open(translate_inline("Players who referred others, most referrals first"), $labels));
	$sql = "SELECT count(*) AS c, acct.acctid,acct.name AS referer FROM " . db_prefix("accounts") . " INNER JOIN " . db_prefix("accounts") . " AS acct ON acct.acctid = " . db_prefix("accounts") . ".referer WHERE " . db_prefix("accounts") . ".referer>0 GROUP BY " . db_prefix("accounts") . ".referer ORDER BY c DESC";
	$result = db_query($sql);
	$number=db_num_rows($result);
	if ($number == 0) rawoutput(resurrection_admin_empty(translate_inline("No player has referred another yet."), count($labels)));
	for ($i=0;$i<$number;$i++){
		$row = db_fetch_assoc($result);
		rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($labels[0]));
		output_notl("`@%s`0", $row['referer']);
		rawoutput("</td>" . resurrection_admin_cell($labels[1]));
		output_notl("`^%s`0", $row['c']);
		rawoutput("</td>" . resurrection_admin_cell($labels[2], 'rz-cell-wrap'));
		$res2 = db_query("SELECT name,refererawarded FROM " . db_prefix("accounts") . " WHERE referer = ? ORDER BY acctid ASC", true, [(int)$row['acctid']]);
		// One line of names, each in its colour (awarded or not), so no break sits before a comma.
		$names = [];
		while ($r = db_fetch_assoc($res2)) $names[] = ($r['refererawarded'] ? "`&" : "`$") . (string)$r['name'] . "`0";
		output_notl("%s", implode(", ", $names));
		rawoutput("</td></tr>");
	}
	rawoutput(resurrection_admin_table_close());
}else{
	// The sign-in table (1.1.2's "Logon Graph", a two-column layout of plain cells): a staff list with header cells and a
	// caption, each day with its accounts, a bar, and the running total. Days with no sign-in are listed with 0, as before.
	$sql = "SELECT count(acctid) AS c, substring(laston,1,10) AS d FROM " . db_prefix("accounts") . " GROUP BY d ORDER BY d DESC";
	$result = db_query($sql);
	$labels = [translate_inline("Date"), translate_inline("Accounts"), translate_inline("Running total")];
	rawoutput(resurrection_admin_table_open(translate_inline("Accounts by the day they last signed in, newest first, with the running total"), $labels, 'rz-stats-graph'));
	$odate=date("Y-m-d");
	$cumul = 0;
	$n = 0;
	$day = static function (string $date, int $count, int $cumul, int $n) use ($labels): string {
		$bar = $count > 0 ? "<img src='images/trans.gif' width='" . min(300, $count) . "' height='5' alt='' class='rz-stats-bar'> " : '';
		return resurrection_admin_row($n, (int)date("W", (int)strtotime($date)) % 2 ? 'rz-week-odd' : 'rz-week-even')
			. resurrection_admin_cell($labels[0]) . resurrection_admin_text($date) . "</td>"
			. resurrection_admin_cell($labels[1]) . $bar . number_format($count) . "</td>"
			. resurrection_admin_cell($labels[2]) . number_format($cumul) . "</td></tr>";
	};
	$number=db_num_rows($result);
	if ($number == 0) rawoutput(resurrection_admin_empty(translate_inline("No account has signed in yet."), count($labels)));
	for ($i=0;$i<$number;$i++){
		$row = db_fetch_assoc($result);
		$diff = (strtotime($odate)-strtotime($row['d']))/86400;
		for ($x=1;$x<$diff;$x++){
			rawoutput($day(date("Y-m-d",strtotime("$odate -$x days")), 0, $cumul, $n++));
		}
		$cumul+=$row['c'];
		rawoutput($day((string)$row['d'], (int)$row['c'], $cumul, $n++));
		$odate = $row['d'];
	}
	rawoutput(resurrection_admin_table_close());
}
page_footer();
?>
