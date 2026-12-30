<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Http/PageAddress.php';
// translator ready
// addnews ready
// mail ready
function redirect($location,$reason=false){
	global $session,$REQUEST_URI;
	// A module that signs a player out empties the session first ($session = array(), the 1.1.2 idiom: Dwellings' Go to
	// Sleep). There is nothing left to keep, so the session gets the keys every request starts with (lib/common.php) and the
	// redirect goes on as for any visitor who is not signed in. Without them each read below was an undefined key, which
	// this game's error handler turns into a fatal error: the 500 page, with the player already signed out.
	$session += ['loggedin' => false, 'debug' => '', 'allowednavs' => [], 'bufflist' => []];
	$session['user'] ??= [];
	// This function is deliberately not localized.  It is meant as error
	// handling.
	if (strpos($location,"badnav.php")===false) {
		//deliberately html in translations so admins can personalize this, also in once scheme
		$session['allowednavs']=array();
		addnav("",$location);
		// A module can block the nav the redirect leads to (the Villages module blocks training for a visitor), and
		// addnav() allows nothing it refuses. The page the game sends the player to is the one the next request has to
		// reach, so the redirect allows it itself, written the way addnav() writes an allowed nav; without it that
		// request is refused, and badnav.php's way back leads to the same redirect.
		$wanted = [$location, str_replace(" ", "%20", $location), str_replace(" ", "+", $location)];
		if (($pos = strpos($location, "#")) !== false) $wanted[] = substr($location, 0, $pos);
		foreach ($wanted as $allowed) {
			// By page key, as addnav() allows it: a redirect to staff/user.php?op=edit allows user.php?op=edit.
			$session['allowednavs'][\Resurrection\Http\PageAddress::key($allowed)]=true;
		}
		$session['output']=
			"<a href=\"".HTMLEntities($location, ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\">".translate_inline("Click here.","badnav")."</a>";
		$session['output'].=translate_inline("<br><br>If you cannot leave this page, notify the staff via <a href='petition.php'>petition</a> and tell them where this happened and what you did. Thanks.","badnav");
	}
	restore_buff_fields();
	$session['debug'] = ($session['debug'] ?? "") . "Redirected to $location from $REQUEST_URI.  $reason<br>";
	saveuser();
	// A staff page sits one folder down: its redirect is made relative to the game's folder (PageAddress::location()).
	@header("Location: " . \Resurrection\Http\PageAddress::location((string)$location, (string)($_SERVER['SCRIPT_NAME'] ?? '')));
	//echo "<html><head><meta http-equiv='refresh' content='0;url=$location'></head></html>";
	//echo "<a href='$location'>$location</a><br><br>";
	//echo $location;
	//echo $session['debug'];
	exit();
}
?>
