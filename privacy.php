<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
// Maintenance task 67 (issue #18): the game's own Privacy Policy, open to everyone. The footer links it from every page.
// A signed-in player sees it as a game page, in the middle column, with Return to the game. It runs outside forced
// navigation, keeps no restore page and no kept page, and leaves the allowed navigation of the page the player came
// from as it was (RESURRECTION_KEEP_GAME_NAVS), so Return to the game (badnav.php) shows that page again, its links
// still working, wherever the player was (even in a fight). A visitor who is not signed in sees it on the login page,
// in place of the welcome (home.php?op=privacy). The text is the administrator's, edited on Game, Privacy policy
// (lib/privacy_policy.php).
define("ALLOW_ANONYMOUS",true);
define("OVERRIDE_FORCED_NAV",true);
define("RESURRECTION_NO_KEPT_PAGE",true);
define("RESURRECTION_KEEP_GAME_NAVS",true);
require_once("lib/common.php");
require_once("lib/privacy_policy.php");

tlschema("privacy");

if (empty($session['user']['loggedin']) || empty($session['loggedin'])) {
	redirect("home.php?op=privacy");
}
page_header("Privacy Policy");
rawoutput("<article class='rz-privacy'>" . resurrection_privacy_html(resurrection_privacy_text()) . "</article>");
addnav("Return to the game","badnav.php");
page_footer();
