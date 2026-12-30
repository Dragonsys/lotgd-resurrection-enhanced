<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready
define("OVERRIDE_FORCED_NAV",true);
require_once("lib/common.php");
require_once("lib/villagenav.php");

tlschema("badnav");

if ($session['user']['loggedin'] && $session['loggedin']){
	// page_footer() clears the session copy of the last page, so it is usually absent here (1.1.2 read it as ""). The
	// kept page itself is read below: when it is one that begins a due new day (it carries checkday()'s mark) and the
	// game day has rolled over, the new day begins here, and its Continue returns to that page (Phase 6 task 26, R12:
	// a sign-in replays the kept page through here, where 1.1.2's sign-in loaded the return page and so ran its
	// checkday()). Unfinished onboarding is not a rollover; such a page is replayed as before.
	if (strpos($session['output'] ?? '',"<!--CheckNewDay()-->")){
		checkday();
	}
	while (list($key,$val)=resurrection_array_next($session['allowednavs'])){
		//hack-tastic.
		if (
			trim($key)=="" ||
			$key===0 ||
			substr($key,0,8)=="motd.php" ||
			substr($key,0,8)=="mail.php"
		) unset($session['allowednavs'][$key]);
	}
	$result=db_query("SELECT output FROM ".db_prefix("accounts_output")." WHERE acctid=?", true, [(int)$session['user']['acctid']]);
	$row=db_fetch_assoc($result);
	if (is_array($row) && str_contains((string)$row['output'], "<!--CheckNewDay()-->") && resurrection_day_rolled_over()) checkday();
	// A player with no kept page gets the corrupted-navs page. That happens when the accounts_output row is missing: the
	// user editor and character cleanup delete it, and an account made outside lib/accounts.php never had one. 1.6.0-dev
	// read the missing row's output and stopped with a fatal error (maintenance task 54, issue #54).
	if (!is_array($session['allowednavs']) ||
			count($session['allowednavs'])==0 || !is_array($row) || (string)($row['output'] ?? '')==="") {
		$session['allowednavs']=array();
		// The one way back is all this page offers: no superuser links (maintenance task 87, issue #96).
		require_once __DIR__ . '/lib/staff_gamenav.php';
		resurrection_staff_gamenav_opt_out('forced');
		page_header("Your Navs Are Corrupted");
		if ($session['user']['alive']) {
			villagenav();
			output("Your navs are corrupted, please return to %s.",
					$session['user']['location']);
		} else {
			addnav("Return to Shades", "shades.php");
			output("Your navs are corrupted, please return to the Shades.");
		}
		page_footer();
	}
	// The kept page with this session's form tokens (Phase 6 task 9). Its actions are issued afresh only on the first
	// replay after signing in (login.php), when the session is new; the earlier session's tokens are never accepted.
	// The kept copy's links that are only a fragment, such as the skip link, are for this page now (maintenance task 164).
	echo \Resurrection\Http\PageAddress::fragmentLinks(
		\Resurrection\Security\KeptPage::replay($row['output'], $_SESSION, !empty($_SESSION['kept_page_reissue'])),
		\Resurrection\Http\PageAddress::address((string)$REQUEST_URI));
	unset($_SESSION['kept_page_reissue']);
	$session['debug']="";
	$session['user']['allowednavs']=$session['allowednavs'];
	saveuser();
}else{
	$session=array();
	translator_setup();
	redirect("index.php");
}

?>