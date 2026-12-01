<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready

define("ALLOW_ANONYMOUS",true);
require_once("common.php");
require_once("lib/http.php");
require_once("lib/account_mail.php");
// 1.1.2's skin chooser posted here and set the template cookie; the skins and the chooser are gone (Phase 5 task 15).

if (!isset($session['loggedin'])) $session['loggedin']=false;
if ($session['loggedin']){
	redirect("badnav.php");
}

tlschema("home");

$op = httpget('op');

page_header();
output("`cWelcome to Legend of the Green Dragon, a browser based role playing game, based on Seth Able's Legend of the Red Dragon.`n");

if (getsetting("homecurtime", 1)) {
	output("`@The current time in %s is `%%s`@.`0`n", getsetting("villagename", LOCATION_FIELDS), getgametime());
}

if (getsetting("homenewdaytime", 1)) {
	$secstonewday = secondstonextgameday();
	output("`@Next new game day in: `\$%s (real time)`0`n`n",
			date("G\\".translate_inline("h","datetime").", i\\".translate_inline("m","datetime").", s\\".translate_inline("s","datetime"),
				$secstonewday));
}

if (getsetting("homenewestplayer", 1)) {
	$name = "";
	$newplayer = (int)getsetting("newestplayer", 0);
	if ($newplayer != 0) {
		$sql = "SELECT name FROM " . db_prefix("accounts") . " WHERE acctid='$newplayer'";
		$result = db_query_cached($sql, "newest");
		$row = db_fetch_assoc($result);
		$name = $row['name'] ?? '';
	}
	// 1.1.2 read the setting as a string and, with none stored (""), printed nothing. The Phase 2 (int) cast
	// (a6957a4) made that 0, which the else branch here then printed as the name: "The newest resident of the realm
	// is: 0". With no newest player stored, the line is left out again (Phase 5 task 5).
	if ($name != "") {
		output("`QThe newest resident of the realm is: `&%s`0`n`n", $name);
	}
}

clearnav();
addnav("New to LoGD?");
addnav("Create a character","create.php");
addnav("Game Functions");
addnav("List Warriors","list.php");
addnav("Daily News", "news.php");
addnav("Other Info");
addnav("About LoGD","about.php");
addnav("Game Setup Info", "about.php?op=setup");

modulehook("index", array());

if (abs(getsetting("OnlineCountLast",0) - strtotime("now")) > 60){
	$sql="SELECT count(acctid) as onlinecount FROM " . db_prefix("accounts") . " WHERE locked=0 AND loggedin=1 AND laston>'".date("Y-m-d H:i:s",strtotime("-".getsetting("LOGINTIMEOUT",900)." seconds"))."'";
	$result = db_query($sql);
	$onlinecount = db_fetch_assoc($result);
	$onlinecount = $onlinecount ['onlinecount'];
	savesetting("OnlineCount",$onlinecount);
	savesetting("OnlineCountLast",strtotime("now"));
}else{
	$onlinecount = getsetting("OnlineCount",0);
}
if ($onlinecount<getsetting("maxonline",0) || getsetting("maxonline",0)==0){
	output("Enter your name and password to enter the realm.`n");
	if ($op=="timeout"){
		$session['message'].= translate_inline(" Your session has timed out, you must log in again.`n");
	}
	if (!isset($_COOKIE['lgi'])){
		$session['message'].=translate_inline("It appears that you may be blocking cookies from this site.  At least session cookies must be enabled in order to use this site.`n");
		$session['message'].=translate_inline("`b`#If you are not sure what cookies are, please <a href='http://en.wikipedia.org/wiki/WWW_browser_cookie'>read this article</a> about them, and how to enable them.`b`n");
	}
	if (isset($session['message']) && $session['message']>"")
		output_notl("`b`\$%s`b`n", $session['message'],true);
	// Password recovery by mail (Phase 6 task 13b): a link to it, only while account mail is on; after a failed
	// sign-in, beside the "login incorrect" message, else under the form.
	$forgot = resurrection_account_mail_on();
	$failed = !empty($session['login_incorrect']);
	unset($session['login_incorrect']);
	if ($forgot && $failed) {
		rawoutput("<p class='rz-login-forgot'>".translate_inline("Forgot your password?")." <a href='account.php?op=forgot'>".translate_inline("Ask for a link by email")."</a></p>");
	}
	$uname = translate_inline("<u>U</u>sername");
	$pass = translate_inline("<u>P</u>assword");
	$butt = translate_inline("Log in");
	rawoutput("<form action='login.php' method='POST'>".resurrection_csrf_field('sign-in').templatereplace("login",array("username"=>$uname,"password"=>$pass,"button"=>$butt))."</form>");
	if ($forgot && !$failed) {
		rawoutput("<p class='rz-login-forgot'><a href='account.php?op=forgot'>".translate_inline("Forgot your password?")."</a></p>");
	}
	if ($forgot) addnav("","account.php?op=forgot");
	output_notl("`c");
	addnav("","login.php");
} else {
	output("`\$`bServer full!`b`n`^Please wait until some users have logged out.`n`n`0");
	if ($op=="timeout"){
		$session['message'].= translate_inline(" Your session has timed out, you must log in again.`n");
	}
	if (!isset($_COOKIE['lgi'])){
		$session['message'].=translate_inline("It appears that you may be blocking cookies from this site. At least session cookies must be enabled in order to use this site.`n");
		$session['message'].=translate_inline("`b`#If you are not sure what cookies are, please <a href='http://en.wikipedia.org/wiki/WWW_browser_cookie'>read this article</a> about them, and how to enable them.`b`n");
	}
	if ($session['message']>"") output("`b`\$%s`b`n", $session['message'],true);
	rawoutput(templatereplace("loginfull",array()));
	output_notl("`c");
}

// The login banner (Game Settings). Its default is the fresh install's plain welcome (Maintenance task 5, J7), not 1.1.2's
// "*BETA*" line.
$msg = getsetting("loginbanner","Welcome to the realm. Sign in to continue your adventure, or create a character to begin one.");
output_notl("`n`c`b`&%s`0`b`c`n", $msg);
$session['message']="";
// 1.1.2 showed $logd_version; the server now runs Resurrection, which credits that base (src/Version.php).
require_once 'src/Version.php';
output("`c`2Game server running version: `@%s`0`c", \Resurrection\Version::display());

page_footer();
?>