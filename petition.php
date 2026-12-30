<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// addnews ready
// translator ready
// mail ready
// Maintenance task 99 (issue #97): Petition for Help and the F.A.Q. are pages of the game, not pop-up windows. For a
// signed-in player they work as privacy.php does (see mail.php), and a visitor who is not signed in gets the same page
// with a way back to the login page.
define("ALLOW_ANONYMOUS",true);
define("OVERRIDE_FORCED_NAV",true);
define("RESURRECTION_NO_KEPT_PAGE",true);
define("RESURRECTION_KEEP_GAME_NAVS",true);
require_once("lib/common.php");
require_once("lib/inline_pages.php");
require_once "src/Http/Input.php";
require_once("lib/systemmail.php");
require_once("lib/output_array.php");
require_once("lib/http.php");
require_once("lib/stripslashes_deep.php");
$op = httpget('op');

switch ($op) {
	case "primer": case "faq": case "faq1": case "faq2": case "faq3": case "faqmodules":
		require("lib/petition/petition_$op.php");
		break;
	default:
		require("lib/petition/petition_default.php");
		break;
}
resurrection_way_back_navs();
page_footer();
?>