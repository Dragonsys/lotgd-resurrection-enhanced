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
require_once("lib/http.php");

tlschema("referers");

check_su_access(SU_EDIT_CONFIG);

require_once("lib/admin_tools.php");

// 1.1.2's housekeeping, kept: referers.php is the only place expired referers are removed (there is no maintenance
// cleanup for them), so every view deletes those not seen for `expirecontent` days. Only server values reach it, bound;
// 1.1.2 also ran an undefined query when the setting was 0.
$expire = (int)getsetting("expirecontent",180);
if ($expire > 0) db_query("DELETE FROM " . db_prefix("referers") . " WHERE last<?", true, [date("Y-m-d H:i:s",strtotime("-".$expire." days"))]);
$op = httpget('op');

// A referring URL's site, for http:// and https:// alike (maintenance task 18): resurrection_referer_site() in
// lib/referer_tracking.php, the rule tracking uses, so a rebuild groups each address as it was counted.
require_once("lib/referer_tracking.php");

if ($op=="rebuild"){
	// 1.1.2 rebuilt every site on a GET link, writing with addslashes(). GET now asks; the POST, with CSRF and a one-use
	// intent, rewrites every site with bound values in one transaction.
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
		resurrection_tool_post();
		resurrection_consume_action('referers-rebuild', 'rebuild');
		resurrection_tool_transaction(function () {
			$rows = db_query("SELECT refererid,uri FROM " . db_prefix("referers") . " ORDER BY refererid FOR UPDATE", true);
			foreach ($rows as $row) {
				db_query("UPDATE " . db_prefix("referers") . " SET site=? WHERE refererid=?", true, [resurrection_referer_site((string)$row['uri']), (int)$row['refererid']]);
			}
		}, 'the referers');
	}
}
require_once("lib/superusernav.php");
superusernav();
addnav("Referer Options");
addnav("",$_SERVER['REQUEST_URI']);
// The order comes from the sort links only (1.1.2 pasted `sort` into ORDER BY). On the per-site summary, "URL" sorts by
// the site: the summary groups by site, and MySQL 8.4 refuses an ungrouped column there.
$orders = [''=>['count DESC','count DESC'], 'count DESC'=>['count DESC','count DESC'], 'count'=>['count','count'],
	'uri'=>['site','uri'], 'uri DESC'=>['site DESC','uri DESC'], 'last'=>['last','last'], 'last DESC'=>['last DESC','last DESC']];
$sort = httpget('sort');
if ($sort === false) $sort = "";
if (!is_string($sort) || !isset($orders[$sort])) { http_response_code(400); exit('Invalid sort.'); }
addnav("Refresh","staff/referers.php?sort=".URLEncode($sort)."");
// Maintenance task 20: the order is a control on the page (below), as on every other staff list, with each of the six
// orders named in words; 1.1.2's Sort by Count, URL and Time links here each switched the direction of their order. The
// addresses are the links' own.

addnav("Rebuild Sites","staff/referers.php?op=rebuild");

// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Referring sites");
require_once("lib/admin_table.php");
$stored = (int)(db_query("SELECT COUNT(*) AS n FROM " . db_prefix("referers"), true)[0]['n'] ?? 0);
// Maintenance task 17 (docs/MAINT17-20261203.md, "Referring sites"): what Rebuild Sites does, in a line; it rewrites every
// row's site, so its link opens this question first, and only the button below (a POST with its one-use token) runs it.
$rebuildline = translate_inline("Rebuild Sites works out each stored address's site again (the part after http:// or https:// up to the first slash, as this list groups them) and writes it to every row. No count, address, destination or date changes.");
if ($op=="rebuild" && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	addnav("", "staff/referers.php?op=rebuild");
	addnav("", "staff/referers.php");
	rawoutput("<section class='rz-module-confirm' aria-labelledby='rz-rebuild-title'><h2 id='rz-rebuild-title'>" . resurrection_admin_text(sprintf($stored === 1 ? translate_inline("Rebuild the site of %s stored address?") : translate_inline("Rebuild the sites of %s stored addresses?"), number_format($stored))) . "</h2>"
		. "<p>" . resurrection_admin_text($rebuildline) . "</p>"
		. "<form action='staff/referers.php?op=rebuild' method='POST'>".resurrection_action_fields('referers-rebuild', 'rebuild')
		. "<button type='submit' class='button'>" . resurrection_admin_text(translate_inline("Rebuild Sites")) . "</button> <a class='button' href='staff/referers.php'>" . resurrection_admin_text(translate_inline("Cancel")) . "</a></form></section>");
	page_footer();
}
$words = [''=>translate_inline('most visits first'), 'count DESC'=>translate_inline('most visits first'), 'count'=>translate_inline('fewest visits first'),
	'uri'=>translate_inline('by site and address'), 'uri DESC'=>translate_inline('by site and address, Z to A'), 'last'=>translate_inline('least recently seen first'), 'last DESC'=>translate_inline('most recently seen first')];
$chips = [];
foreach (['count DESC', 'count', 'last DESC', 'last', 'uri', 'uri DESC'] as $order) {
	$chips[] = [ucfirst($words[$order]), "staff/referers.php?sort=" . URLEncode($order), $order === ($sort === '' ? 'count DESC' : $sort)];
}
rawoutput(resurrection_admin_filter(translate_inline("Order of the referring sites"), translate_inline("Order:"), $chips));
if ($op=="rebuild") rawoutput("<p class='rz-settings-notice' role='status'>" . resurrection_admin_text(sprintf(translate_inline("The sites of %s stored addresses were rebuilt."), number_format($stored))) . "</p>");
rawoutput(resurrection_admin_summary(translate_inline("Each site groups the addresses that sent players here, up to 25 a site, with when each was last seen; addresses not seen for a week are counted, not listed.") . " " . $rebuildline));
[$order, $siteorder] = $orders[$sort];
$sql = "SELECT SUM(count) AS count, MAX(last) AS last,site FROM " . db_prefix("referers") . " GROUP BY site ORDER BY $order LIMIT 100";
$none = translate_inline("`iNone`i");
$notset = translate_inline("`iNot set`i");
$labels = [translate_inline("Count"), translate_inline("Last seen"), translate_inline("Address"), translate_inline("Destination"), translate_inline("IP")];
rawoutput(resurrection_admin_table_open(sprintf(translate_inline("Referring sites, up to 100, %s"), $words[$sort]), $labels, 'rz-referers'));
$result = db_query($sql);
$number=db_num_rows($result);
if ($number == 0) rawoutput(resurrection_admin_empty(translate_inline("No site has sent a player here yet."), count($labels)));
$now = time();
// An age in words (1.1.2 printed "0d0h6m39s"), with "ago": resurrection_readable_age(), which the Game log uses too.
$age = static fn (string $last): string => resurrection_readable_age((float)($now - (int)strtotime($last)));
$n = 0;
for ($i=0;$i<$number;$i++){
	$row = db_fetch_assoc($result);
	$site = $row['site']=="" ? translate_inline("No site") : (string)$row['site'];
	rawoutput(resurrection_admin_group(sprintf(translate_inline("%s: %s visits, last seen %s"), $site, number_format((int)$row['count']), $age((string)$row['last'])), count($labels)));
	$sql = "SELECT count,last,uri,dest,ip FROM " . db_prefix("referers") . " WHERE site=? ORDER BY {$siteorder} LIMIT 25";
	$result1 = db_query($sql, true, [$row['site']]);
	$skippedcount=0;
	$skippedtotal=0;
	// Its own count: 1.1.2 reused the site loop's $number here, so the list stopped after the first site whose URL
	// count was not above that site's position (with one URL each, only the first site was ever shown).
	$urls=db_num_rows($result1);
	for ($k=0;$k<$urls;$k++){
		$row1=db_fetch_assoc($result1);
		$diffsecs = $now-strtotime($row1['last']);
		if ($diffsecs<=604800){
			rawoutput(resurrection_admin_row($n++) . resurrection_admin_cell($labels[0]));
			output_notl("%s", $row1['count']);
			rawoutput("</td>" . resurrection_admin_cell($labels[1]));
			output_notl("%s", $age((string)$row1['last']));
			rawoutput("</td>" . resurrection_admin_cell($labels[2], 'rz-cell-id'));
			// Quotes escaped in the attribute (1.1.2's ENT_COMPAT left a single quote able to end it); only http and
			// https addresses are links.
			if ($row1['uri']>"" && preg_match('#\Ahttps?://#i', $row1['uri']))
				rawoutput("<a href='".htmlspecialchars($row1['uri'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."' target='_blank' rel='noopener noreferrer'>".htmlspecialchars(mb_substr($row1['uri'],0,100,'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</a>");
			elseif ($row1['uri']>"")
				rawoutput(htmlspecialchars(mb_substr($row1['uri'],0,100,'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
			else
				output_notl($none);
			rawoutput("</td>" . resurrection_admin_cell($labels[3], 'rz-cell-wrap'));
			output_notl($row1['dest']==''?$notset:"%s", $row1['dest']);
			rawoutput("</td>" . resurrection_admin_cell($labels[4]));
			output_notl($row1['ip']==''?$notset:"%s", $row1['ip']);
			rawoutput("</td></tr>");
		}else{
			$skippedcount++;
			$skippedtotal+=$row1['count'];
		}
	}
	if ($skippedcount>0){
		rawoutput(resurrection_admin_row($n++) . "<td colspan='" . count($labels) . "' class='rz-admin-empty'>"
			. resurrection_admin_text(sprintf($skippedcount === 1 ? translate_inline("1 address not seen for a week, with %2\$s visits, is not listed.") : translate_inline("%1\$s addresses not seen for a week, with %2\$s visits, are not listed."), number_format($skippedcount), number_format($skippedtotal))) . "</td></tr>");
	}
}
rawoutput(resurrection_admin_table_close());
page_footer();
?>
