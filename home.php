<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready

define("ALLOW_ANONYMOUS",true);
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/account_mail.php");
// 1.1.2's skin chooser posted here and set the template cookie; the skins and the chooser are gone (Phase 5 task 15).

if (!isset($session['loggedin'])) $session['loggedin']=false;
if ($session['loggedin']){
	redirect("badnav.php");
}

tlschema("home");

$op = httpget('op');

// Maintenance task 148 (issue #230): while staff have closed the game, this screen keeps its layout and says so in place of its
// welcome (lib/maintenance_switch.php). Everything else on the home page's address, the Privacy Policy, gets the plain page.
$closed = resurrection_maintenance_closed();
if ($closed) {
	if ($op == "privacy") resurrection_maintenance_refuse();
	resurrection_maintenance_send_headers();
}

/*
 * The home page's layout (Maintenance task 40): the scene, then the welcome beside the sign-in card, then a row of
 * cards about the realm, through the template's homehero, homesignin, homefacts and homefact parts. The page's links
 * (List Warriors, Daily News, About LoGD, Game Setup Info and any a module adds) stay navs; on this page the
 * stylesheet shows them as a row of links under the cards (the body's rz-home class) in place of the side column.
 * Text is escaped here; names lose their color codes.
 */
$homeText = function ($text) {
	return htmlspecialchars(trim(full_sanitize((string)$text)), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8");
};
$resurrection_body_class = " rz-home";

page_header();

// Create a character is the sign-in card's second button; the nav stays allowed, with no row of its own.
addnav("", "create.php");
addnav("Game Functions");
addnav("List Warriors","list.php");
addnav("Daily News", "news.php");
addnav("Other Info");
addnav("About LoGD","about.php");
addnav("Game Setup Info", "about.php?op=setup");
addnav("Privacy Policy", "home.php?op=privacy");


$onlinesince = date("Y-m-d H:i:s",strtotime("-".getsetting("LOGINTIMEOUT",900)." seconds"));
if (abs(getsetting("OnlineCountLast",0) - strtotime("now")) > 60){
	$sql="SELECT count(acctid) as onlinecount FROM " . db_prefix("accounts") . " WHERE locked=0 AND loggedin=1 AND laston>?";
	$result = db_query($sql, true, [$onlinesince]);
	$onlinecount = db_fetch_assoc($result);
	$onlinecount = $onlinecount ['onlinecount'];
	savesetting("OnlineCount",$onlinecount);
	savesetting("OnlineCountLast",strtotime("now"));
}else{
	$onlinecount = getsetting("OnlineCount",0);
}

// The welcome: the time in the village (its setting), a headline, the game in a sentence and the login banner (Game
// Settings). Its default is the fresh install's plain welcome (Maintenance task 5, J7), not 1.1.2's "*BETA*" line.
$status = "";
if (getsetting("homecurtime", 1)) {
	$status = sprintf(translate_inline("It is %s in %s."), $homeText(getgametime()), $homeText(getsetting("villagename", LOCATION_FIELDS)));
}
$msg = getsetting("loginbanner","Welcome to the realm. Sign in to continue your adventure, or create a character to begin one.");
$text = "<p>".$homeText(translate_inline("Welcome to Legend of the Green Dragon, a browser based role playing game, based on Seth Able's Legend of the Red Dragon."))."</p>";
if (trim(full_sanitize((string)$msg)) !== "") $text .= "<p>".$homeText($msg)."</p>";
$headline = $homeText(translate_inline("The realm is waiting."));
if ($closed) ["headline"=>$headline, "text"=>$text] = resurrection_maintenance_home_text();
// The Privacy Policy (maintenance task 67), in place of the welcome, the sign-in card beside it.
if ($op == "privacy") {
	require_once("lib/privacy_policy.php");
	$headline = $homeText(translate_inline("Privacy Policy"));
	$text = "<article class='rz-privacy'>" . resurrection_privacy_html(resurrection_privacy_text()) . "</article>"
		. "<p class='rz-privacy-back'><a href='home.php'>" . $homeText(translate_inline("Back to the welcome")) . "</a></p>";
	addnav("", "home.php");
}

// The sign-in card: a message first (a timed-out session, blocked cookies, a failed sign-in), then the form, or the
// server-full notice while the realm is full.
if ($op=="timeout"){
	$session['message'].= translate_inline(" Your session has timed out, you must log in again.`n");
}
if (!isset($_COOKIE['lgi'])){
	$session['message'].=translate_inline("It appears that you may be blocking cookies from this site.  At least session cookies must be enabled in order to use this site.`n");
	$session['message'].=translate_inline("`b`#If you are not sure what cookies are, please <a href='http://en.wikipedia.org/wiki/WWW_browser_cookie'>read this article</a> about them, and how to enable them.`b`n");
}
$message = "";
if (isset($session['message']) && $session['message']>"") {
	$message = "<div class='rz-home-message'>".appoencode("`b`\$".$session['message']."`b", true)."</div>";
}
$signin = "";
if ($onlinecount<getsetting("maxonline",0) || getsetting("maxonline",0)==0){
	// Password recovery by mail (Phase 6 task 13b): a link to it, only while account mail is on; after a failed
	// sign-in, beside the "login incorrect" message, else under the form.
	$forgot = resurrection_account_mail_on() && !$closed;
	$failed = !empty($session['login_incorrect']);
	unset($session['login_incorrect']);
	if ($forgot && $failed) {
		$signin .= "<p class='rz-login-forgot'>".translate_inline("Forgot your password?")." <a href='account.php?op=forgot'>".translate_inline("Ask for a link by email")."</a></p>";
	}
	$uname = translate_inline("<u>U</u>sername");
	$pass = translate_inline("<u>P</u>assword");
	$butt = translate_inline("Log in");
	// While the game is closed, a line first says who can sign in; the form works as ever, and login.php turns the rest back.
	if ($closed) $signin .= "<p class='rz-closed-signin-note' id='rz-closed-signin-note'>".$homeText(translate_inline(RESURRECTION_MAINTENANCE_STAFF_ONLY))."</p>";
	$signin .= "<form action='login.php' method='POST'".($closed ? " aria-describedby='rz-closed-signin-note'" : "").">".resurrection_csrf_field('sign-in').templatereplace("login",array("username"=>$uname,"password"=>$pass,"button"=>$butt))."</form>";
	if ($forgot && !$failed) {
		$signin .= "<p class='rz-login-forgot'><a href='account.php?op=forgot'>".translate_inline("Forgot your password?")."</a></p>";
	}
	if ($forgot) addnav("","account.php?op=forgot");
	addnav("","login.php");
} else {
	$signin .= "<p class='rz-home-full'>".$homeText(translate_inline("Server full!"))." ".$homeText(translate_inline("Please wait until some users have logged out."))."</p>";
	$signin .= templatereplace("loginfull",array());
}
$session['message']="";

rawoutput(templatereplace("homehero", array(
	"status"=>$status,
	"headline"=>$headline,
	"text"=>$text,
	"signin"=>templatereplace("homesignin", array(
		"title"=>$homeText(translate_inline("Enter the realm")),
		"message"=>$message,
		"form"=>$signin,
		"new"=>$homeText(translate_inline($closed ? "Creating a character is closed while the game is down." : "New here?")),
		"create"=>$closed ? "" : "<a class='button rz-home-create' href='create.php' accesskey='c'>".translate_inline("<u>C</u>reate a character")."</a>",
	)),
)));

// The cards: the next new day and the newest resident (each behind its setting, as their lines were), the most recent
// dragon slayer (the newest "has slain" news, while the news keeps it) and who is online now.
$facts = "";
$fact = function ($label, $value, $note) {
	return templatereplace("homefact", array("label"=>$label, "value"=>$value, "note"=>$note));
};
if (getsetting("homenewdaytime", 1)) {
	$secstonewday = secondstonextgameday();
	$facts .= $fact($homeText(translate_inline("Next new day")),
		$homeText(date("G", $secstonewday).translate_inline("h","datetime")." ".date("i", $secstonewday).translate_inline("m","datetime")),
		$homeText(translate_inline("New turns for everyone")));
}
if (getsetting("homenewestplayer", 1)) {
	$newplayer = (int)getsetting("newestplayer", 0);
	if ($newplayer != 0) {
		$sql = "SELECT name, location FROM " . db_prefix("accounts") . " WHERE acctid='$newplayer'";
		$result = db_query_cached($sql, "newest");
		$row = db_fetch_assoc($result);
		// 1.1.2 read the setting as a string and, with none stored (""), printed nothing. The Phase 2 (int) cast
		// (a6957a4) made that 0, which the else branch then printed as the name. With no newest player stored, the
		// card is left out (Phase 5 task 5).
		if (is_array($row) && trim(full_sanitize((string)$row['name'])) !== "") {
			$facts .= $fact($homeText(translate_inline("Newest resident")), $homeText($row['name']),
				trim((string)$row['location']) !== "" ? sprintf($homeText(translate_inline("Last seen in %s")), $homeText($row['location'])) : "");
		}
	}
}
$sql = "SELECT a.name, a.dragonkills FROM " . db_prefix("news") . " n INNER JOIN " . db_prefix("accounts") . " a ON a.acctid=n.accountid"
	. " WHERE n.newstext LIKE '%has slain the hideous creature%' ORDER BY n.newsid DESC LIMIT 1";
$result = db_query_cached($sql, "home-hero", 300);
$hero = db_fetch_assoc($result);
if (is_array($hero) && trim(full_sanitize((string)$hero['name'])) !== "") {
	$kills = (int)$hero['dragonkills'];
	$facts .= $fact($homeText(translate_inline("Most recent hero")), $homeText($hero['name']),
		$kills == 1 ? $homeText(translate_inline("Has slain the Green Dragon once"))
			: sprintf($homeText(translate_inline("Has slain the Green Dragon %s times")), $kills));
} else {
	$facts .= $fact($homeText(translate_inline("Most recent hero")), $homeText(translate_inline("No one yet")),
		$homeText(translate_inline("The Green Dragon is waiting")));
}
$onlinecount = (int)$onlinecount;
$names = array();
if ($onlinecount > 0) {
	$result = db_query("SELECT name FROM " . db_prefix("accounts") . " WHERE locked=0 AND loggedin=1 AND laston>? ORDER BY laston DESC LIMIT 6", true, [$onlinesince]);
	while ($row = db_fetch_assoc($result)) $names[] = $homeText($row['name']);
}
$online = sprintf($homeText(translate_inline("Online now: %s")), $onlinecount);
if (count($names) == 0) {
	$facts .= $fact($online, $homeText(translate_inline("The realm is quiet.")), "");
} else {
	$facts .= $fact($online, join(", ", $names),
		$onlinecount > count($names) ? sprintf($homeText(translate_inline("and %s more")), $onlinecount - count($names)) : "");
}
rawoutput(templatereplace("homefacts", array("facts"=>$facts)));

// What modules add to the home page, under the cards.
modulehook("index", array());

// 1.1.2 showed $logd_version; the server now runs Resurrection, which credits that base (src/Version.php).
require_once 'src/Version.php';
rawoutput("<p class='rz-home-version'>".sprintf($homeText(translate_inline("Game server running version: %s")), $homeText(\Resurrection\Version::display()))."</p>");

page_footer();
?>
