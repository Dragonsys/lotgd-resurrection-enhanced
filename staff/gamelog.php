<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready

// Written by Christian Rutsch

// Maintenance task 17 (docs/MAINT17-20261203.md, "The Game log"): the page only reads, and its category, its find and
// its date range are a GET form and GET links that work together, so it runs outside forced navigation as the other
// read-only staff tool with a GET form (untranslated.php) does: any address of the page can be typed, linked or
// bookmarked. Its flag check is unchanged.
define("OVERRIDE_FORCED_NAV", true);

require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/admin_table.php");
require_once("lib/gamelog_view.php");
require_once("lib/dhms.php");

check_su_access(SU_EDIT_CONFIG);

tlschema("gamelog");

// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Game log");
addnav("Navigation");
require_once("lib/superusernav.php");
superusernav();

// Bound: 1.1.2 pasted `cat` into the WHERE clause and `start` into the LIMIT (a negative start was a database error).
// Every value is checked here (400 otherwise) and bound below (lib/gamelog_view.php).
$filters = resurrection_game_log_filters($_GET);
if ($filters === null) {
	http_response_code(400);
	exit('Invalid request.');
}
[$where, $parameters] = resurrection_game_log_where($filters);
$max = (int)(db_query("SELECT COUNT(*) AS c FROM " . db_prefix("gamelog") . " g" . $where, true, $parameters)[0]['c'] ?? 0);
$page = intdiv($filters['start'], RESURRECTION_GAME_LOG_PAGE) + 1;
$pages = max(1, (int)ceil($max / RESURRECTION_GAME_LOG_PAGE));

// The filter: every category with how many entries the find and the dates leave in it, and All.
// 1.1.2's Refresh stays in This page: this view again, its find, dates and page kept (the categories, the pages and View all
// are the filter and the pager on the page).
addnav("Operations");
addnav("Refresh", resurrection_game_log_url($filters, ['start' => $filters['start']]));

$counts = resurrection_game_log_categories($filters);
$chips = [[translate_inline('All') . ' (' . number_format(array_sum($counts)) . ')', resurrection_game_log_url($filters, ['cat' => '']), $filters['cat'] === '']];
if ($filters['cat'] !== '' && !isset($counts[$filters['cat']])) $counts[$filters['cat']] = 0;
ksort($counts, SORT_STRING);
foreach ($counts as $category => $count) {
	$chips[] = [(string)$category . ' (' . number_format($count) . ')', resurrection_game_log_url($filters, ['cat' => (string)$category]), $filters['cat'] === (string)$category];
}
rawoutput(resurrection_admin_filter(translate_inline('Category'), translate_inline('Category'), $chips));
rawoutput(resurrection_game_log_form($filters));
rawoutput(resurrection_admin_summary(resurrection_game_log_summary($filters, $max, $page, $pages)));

$rows = db_query("SELECT g.logid, g.date, g.category, g.message, g.who, a.name AS name FROM " . db_prefix("gamelog") . " g LEFT JOIN " . db_prefix("accounts")
	. " a ON g.who = a.acctid" . $where . " ORDER BY g.date DESC, g.logid DESC LIMIT ?, ?", true, [...$parameters, $filters['start'], RESURRECTION_GAME_LOG_PAGE]);
$labels = [translate_inline('Time'), translate_inline('Category'), translate_inline('Entry'), translate_inline('By')];
rawoutput(resurrection_admin_table_open(resurrection_game_log_caption($filters), $labels, 'rz-gamelog'));
if ($rows === []) rawoutput(resurrection_admin_empty($max === 0 && $where === '' ? translate_inline('The game log is empty.') : translate_inline('No entry matches.'), count($labels)));
$day = null;
foreach ($rows as $i => $row) {
	$when = strtotime((string)$row['date']);
	$heading = $when === false ? (string)$row['date'] : date("l, F j, Y", $when);
	if ($heading !== $day) {
		$day = $heading;
		rawoutput(resurrection_admin_group($heading, count($labels)));
	}
	rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($labels[0], 'rz-gamelog-time'));
	// Maintenance task 18: the age in the same words as Referring sites ("2 days 7 hours ago"; 1.1.2's reltime() "1d6h").
	output_notl("%s", $when === false ? (string)$row['date'] : date("H:i:s", $when) . " (" . resurrection_readable_age((float)(time() - $when)) . ")");
	rawoutput("</td>" . resurrection_admin_cell($labels[1]));
	output_notl("%s", (string)$row['category']);
	rawoutput("</td>" . resurrection_admin_cell($labels[2], 'rz-cell-wrap'));
	// The entry as written, its colour codes kept and anything else shown as text; its new lines as lines.
	output_notl("%s`0", str_replace(["\r\n", "\n"], "`n", (string)$row['message']));
	rawoutput("</td>" . resurrection_admin_cell($labels[3]));
	output_notl("%s`0", resurrection_game_log_actor((int)$row['who'], $row['name'] === null ? null : (string)$row['name']));
	rawoutput("</td></tr>");
}
rawoutput(resurrection_admin_table_close());
rawoutput(resurrection_admin_pager($page, $pages, static fn (int $n): string => resurrection_game_log_url($filters, ['start' => ($n - 1) * RESURRECTION_GAME_LOG_PAGE]), translate_inline('Game log pages')));

page_footer();

?>
