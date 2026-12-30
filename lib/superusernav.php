<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/staff_shell.php';
// translator ready
// addnews ready
// mail ready
/**
 * The navigation every staff page asks for. For an account with a flag that gives the Grotto, the page renders in the
 * staff shell (Maintenance task 13, lib/staff_shell.php): its side navigation offers Staff home, every staff page the
 * account's flags allow and Back to the game, each a nav the page allows, and the page's own links go under "This page".
 * The two links 1.1.2 added here, Return to the Grotto (G) and Return to the Mundane (M), fold into Staff home and Back
 * to the game, at the same addresses; the hooks that may replace them run as before. Anyone else (a player a module lets
 * open its editor) gets the player frame and Return to the Mundane, as before (Return to the Grotto was only ever for
 * an account with such a flag).
 */
function superusernav()
{
	global $SCRIPT_NAME, $session;
	// A staff page (or an editor a module lets a player open) never shows the game pages' superuser links (task 87).
	require_once __DIR__ . '/staff_gamenav.php';
	resurrection_staff_gamenav_opt_out('staff');
	tlschema("nav");
	addnav("Navigation");
	$shell = resurrection_staff_shell_begin();
	if ($session['user']['superuser'] &~ SU_DOESNT_GIVE_GROTTO) {
		$script = substr($SCRIPT_NAME,0,strpos($SCRIPT_NAME,"."));
		if ($script != "superuser") {
			$args = modulehook("grottonav");
			if (!array_key_exists('handled',$args) || !$args['handled']) {
				if ($shell) resurrection_staff_shell_fold('home');
				else addnav("G?Return to the Grotto", "staff/superuser.php");
			}
		}
	}
	$args = modulehook("mundanenav");
	if (!array_key_exists('handled',$args) || !$args['handled']) {
		if ($shell) resurrection_staff_shell_fold('back');
		else addnav("M?Return to the Mundane", "village.php");
	}
	tlschema();
}
?>
