<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/NewsArguments.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready
define("ALLOW_ANONYMOUS",true);
require_once("common.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");

tlschema("news");

modulehook("news-intercept",array());

if ((int)getsetting("expirecontent",180)>0){
	$sql = "DELETE FROM " . db_prefix("news") . " WHERE newsdate<'".date("Y-m-d H:i:s",strtotime("-".getsetting("expirecontent",180)." days"))."'";
	//echo $sql;
	db_query($sql);
}

if ($session['user']['loggedin']) checkday();
$op = httpget('op');
if ($op == "ledger") {
	// The Reaper's Ledger (Maintenance task 43): the realm's deaths and victories, counted from the news it keeps.
	require_once("lib/news_ledger.php");
	page_header("The Reaper's Ledger");
	resurrection_ledger_page();
} else {
	// The newspaper (Maintenance task 44): each real day is one issue, one edition for each game day (lib/news_paper.php).
	require_once("lib/news_paper.php");
	$offset = max(0, (int)httpget('offset'));
	page_header(full_sanitize(resurrection_paper_name()));

	$sql2 = "SELECT " . db_prefix("motd") . ".*,name AS motdauthorname FROM " . db_prefix("motd") . " LEFT JOIN " . db_prefix("accounts") . " ON " . db_prefix("accounts") . ".acctid = " . db_prefix("motd") . ".motdauthor ORDER BY motddate DESC LIMIT 1";
	$result2 = db_query_cached($sql2, "lastmotd");
	while ($row = db_fetch_assoc($result2)) {
		require_once("lib/motd.php");
		require_once("lib/nltoappon.php");
		if ($row['motdauthorname']=="")
			$row['motdauthorname']="`@Green Dragon Staff`0";
		if ($row['motdtype']==0){
			motditem($row['motdtitle'], $row['motdbody'],$row['motdauthorname'], $row['motddate'], "");
		}else{
			pollitem($row['motditem'], $row['motdtitle'], $row['motdbody'],$row['motdauthorname'],$row['motddate'], false);
		}
	}
	resurrection_paper_page($offset);
}
if (!$session['user']['loggedin']) {
	addnav("Login Screen", "index.php");
} else if ($session['user']['alive']){
	villagenav();
}else{
	tlschema("nav");
	if($session['user']['sex'] == 1) {
		addnav("`!`bYou're dead, Jane!`b`0");
	} else {
		addnav("`!`bYou're dead, Jim!`b`0");
	}
	addnav("S?Land of Shades","shades.php");
	addnav("G?The Graveyard","graveyard.php");
	require_once("lib/extended-battle.php");
	suspend_companions("allowinshades", true);
	addnav("Log out","login.php?op=logout");
	tlschema();
}
addnav("News");
if ($op == "ledger") {
	addnav("Back to the News","news.php");
} else {
	addnav("Previous News","news.php?offset=".($offset+1));
	if ($offset>0){
		addnav("Next News","news.php?offset=".($offset-1));
	}
	addnav("The Reaper's Ledger","news.php?op=ledger");
}
if ($session['user']['loggedin'])
	addnav("Preferences","prefs.php");
addnav("About this game","about.php");

tlschema("nav");
if ($session['user']['superuser'] & SU_EDIT_COMMENTS){
	addnav("Superuser");
	addnav(",?Moderation","moderate.php");
}
if ($session['user']['superuser']&~SU_DOESNT_GIVE_GROTTO){
	addnav("Superuser");
	addnav("X?Staff home","superuser.php");
}
if ($session['user']['superuser'] & SU_INFINITE_DAYS){
	addnav("Superuser");
	addnav("/?New Day","newday.php");
}
tlschema();

addnav("","news.php");

page_footer();
?>