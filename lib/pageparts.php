<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Http/PageAddress.php';
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
require_once __DIR__ . '/../src/Security/KeptPage.php';
require_once __DIR__ . '/../src/Ui/AssetUrl.php';
require_once __DIR__ . '/maintenance_switch.php';
/**
 * Library (supporting) functions for page output
 *		addnews ready
 *		translator ready
 *		mail ready
 *
 * @author core_module
 * @package defaultPackage
 *
 */

$runheaders = array();
/**
 * Starts page output.  Inits the template and translator modules.
 *
 * @param array|string $title
 * Hooks provided:
 *		everyheader
 *		header-{scriptname}
 */
function page_header(){
	global $header,$SCRIPT_NAME,$session,$template, $runheaders, $resurrection_page_title;

	//in case this didn't already get called (such as on a database error)
	translator_setup();
	prepare_template();
	$script = substr($SCRIPT_NAME,0,strrpos($SCRIPT_NAME,"."));
	if ($script) {
		if (!array_key_exists($script,$runheaders))
			$runheaders[$script] = false;
		if (!$runheaders[$script]) {
			modulehook("everyheader", array('script'=>$script));
			if ($session['user']['loggedin']) {
				modulehook("everyheader-loggedin", array('script'=>$script));
			}
			$runheaders[$script] = true;
			// Torment owns its gameplay header hook inside the protected mutation.
            if ($script!=='graveyard' || (!defined('RESURRECTION_GRAVEYARD_COMBAT') && !defined('RESURRECTION_RAMIUS_PRESENTATION'))) modulehook("header-$script");
		}
	}

	$arguments = func_get_args();
	if (!$arguments || count($arguments) == 0) {
		$arguments = array("Legend of the Green Dragon");
	}
	$title = call_user_func_array("sprintf_translate", $arguments);
	$title = holidayize($title,'title');
	$title = sanitize($title);
	// The page's own title, the alt text of the fallback scene (Phase 5 task 5).
	$resurrection_page_title = $title;
	calculate_buff_fields();

	$header = $template['header'];
	$header=str_replace("{title}",htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,"UTF-8"),$header);
	$header.=tlbutton_pop();
	// A refused template's notice, at the top of the content, for a superuser only (Phase 5 close-out).
	$header.=resurrection_template_notice();
	// The reminder for staff while the game is closed (maintenance task 148, issue #230).
	$header.=resurrection_maintenance_notice();
}

/**
 * Marks this request's page as an operator page (Phase 6 task 5a): the page the operator sees when the game cannot run
 * yet (not installed, its configuration file cannot be used, its database is not a completed install). The page keeps
 * the template's frame, checked by prepare_template() with the safe frame as the fallback, so the copyright line, the
 * license block and the Resurrection attribution line stay; it drops what cannot work without a running game: the
 * MoTD and Petition for Help links, the mail link, the staff's petition counts and the character panel (for a visitor
 * signed out, the Online Characters list).
 */
function resurrection_operator_frame(){
	$GLOBALS['resurrection_operator_frame'] = true;
}

/** Whether this request's page is an operator page (resurrection_operator_frame()). */
function resurrection_operator_frame_active(){
	return !empty($GLOBALS['resurrection_operator_frame']);
}

/** The markers around a page's secret part (resurrection_secret_output()). */
const RESURRECTION_SECRET_OPEN = '<!--rz-secret-->';
const RESURRECTION_SECRET_CLOSE = '<!--/rz-secret-->';

/** What the kept copy of a page shows where its secret part was. */
const RESURRECTION_SECRET_NOTE = '<p class="rz-secret-note">A secret was shown here once. It is not kept, so it cannot be shown again.</p>';

/**
 * The one rule for a page that shows a secret once (Phase 6 task 5b, step 0): Game Settings' web maintenance address,
 * and the web setup page's token suggestion and maintenance address.
 *
 * 1.1.2 keeps each signed-in player's last rendered page in the database (accounts_output, written by saveuser() from
 * page_footer()): badnav.php shows it again, and the user editor shows it as the last page hit. A secret part printed
 * through this function is sent once and never kept:
 *
 * - the page is sent with Cache-Control: no-store;
 * - the copy page_footer() keeps has the part replaced by a fixed note (resurrection_secret_kept_copy());
 * - each secret named here is remembered for this request only, and if one is still in that copy (printed somewhere
 *   else on the page), only the note is kept.
 *
 * @param string $html the secret part of the page, already escaped
 * @param string ...$secrets every secret value in it
 */
function resurrection_secret_output(#[\SensitiveParameter] string $html, #[\SensitiveParameter] string ...$secrets): void {
	if (!headers_sent()) header('Cache-Control: no-store');
	resurrection_secret_register($secrets);
	rawoutput(RESURRECTION_SECRET_OPEN . $html . RESURRECTION_SECRET_CLOSE);
}

/**
 * The secrets this request's page shows, kept in memory for the request only (never in a global, the session or a
 * file). With $add, adds to them.
 *
 * @param list<string>|null $add
 * @return list<string>
 */
function resurrection_secret_register(#[\SensitiveParameter] ?array $add = null): array {
	static $secrets = [];
	foreach ($add ?? [] as $secret) {
		if ($secret !== '') $secrets[] = $secret;
	}
	return $secrets;
}

/** Whether this request's page showed a secret. */
function resurrection_secret_page(): bool {
	return resurrection_secret_register() !== [];
}

/**
 * The copy of the finished page that may be kept (accounts_output): the page itself unless it showed a secret; then
 * every secret part replaced by the note, or the note alone when a secret is still anywhere in the copy.
 */
function resurrection_secret_kept_copy(#[\SensitiveParameter] string $page): string {
	$secrets = resurrection_secret_register();
	if ($secrets === []) return $page;
	$copy = preg_replace('/' . preg_quote(RESURRECTION_SECRET_OPEN, '/') . '.*?' . preg_quote(RESURRECTION_SECRET_CLOSE, '/') . '/s', RESURRECTION_SECRET_NOTE, $page);
	if (!is_string($copy)) return RESURRECTION_SECRET_NOTE;
	foreach ($secrets as $secret) {
		if (str_contains($copy, $secret)) return RESURRECTION_SECRET_NOTE;
	}
	return $copy;
}

/**
 * 1.1.2's pop-up link: a script that opened $page in a small window. Nothing opens a pop-up window any more (Maintenance
 * task 99, issue #97): the game's own pop-ups, mail, the Message of the Day, Petition for Help and the Translator Tool,
 * are pages of the game with a way back, and this function stays only so a module that still calls it keeps working. It
 * returns a script that opens $page in the window the player is in; $size is accepted and ignored. A page a module
 * links this way must be one the player's page allowed (addnav()), as for any other link.
 *
 * @deprecated Link the page with addnav() or a plain link.
 * @param string $page The URL to open
 * @param string $size Ignored (1.1.2: the size of the window, default 550x300)
 * @return string
 */
function popup($page,$size="550x300"){
	return "window.location.assign(" . json_encode((string)$page, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) . ")";
}

/**
 * Brings all the output elements together and terminates the rendering of the page.  Saves the current user info and updates the rendering statistics
 * Hooks provided:
 *	footer-{$script name}
 *	everyfooter
 *
 */
function page_footer($saveuser=true){
	global $output,$nestedtags,$header,$nav,$session,$REMOTE_ADDR,
		$REQUEST_URI,$pagestarttime,$quickkeys,$template,$y2,$z2,
		$logd_version,$copyright,$SCRIPT_NAME, $footer,
		$dbinfo, $resurrection_body_class, $baseaccount;
	$z = $y2^$z2;
	$footer = $template['footer'];
	//page footer module hooks
	$script = substr($SCRIPT_NAME,0,strpos($SCRIPT_NAME,"."));
	$replacementbits = array();
	$replacementbits = modulehook("footer-$script",$replacementbits);
	if ($script == "runmodule" && (($module = httpget('module'))) > "") {
		// This modulehook allows you to hook directly into any module without
		// the need to hook into footer-runmodule and then checking for the
		// required module.
		modulehook("footer-$module",$replacementbits);
	}
	// Pass the script file down into the footer so we can do something if
	// we need to on certain pages (much like we do on the header.
	// Problem is 'script' is a valid replacement token, so.. use an
	// invalid one which we can then blow away.
	$replacementbits['__scriptfile__'] = $script;
	$replacementbits = modulehook("everyfooter",$replacementbits);
	if ($session['user']['loggedin']) {
		$replacementbits = modulehook("everyfooter-loggedin", $replacementbits);
	}
	unset($replacementbits['__scriptfile__']);
	//output any template part replacements that above hooks need (eg,
	//advertising)
	reset($replacementbits);
	while (list($key,$val)=resurrection_array_next($replacementbits)){
		$header = str_replace("{".$key."}","{".$key."}".join("",$val),$header);
		$footer = str_replace("{".$key."}","{".$key."}".join("",$val),$footer);
	}

	// The staff shell (Maintenance task 13, lib/staff_shell.php): on a page that called superusernav() for an account
	// with the Grotto, the side navigation's keys are held first (maintenance task 100, issue #142), so an entry has the
	// same key on every staff page, the folded Return to the Grotto's and Return to the Mundane's among them. The
	// page's own links are then built with the keys that are left and go under "This page" (their "Navigation" heading
	// not shown). The side navigation's entries follow through the same nav code, with the keys held, so the page
	// allows each of them.
	$operator = resurrection_operator_frame_active();
	$shell = !$operator && function_exists('resurrection_staff_shell_active') && resurrection_staff_shell_active();
	if ($shell) {
		global $resurrection_nav_nobanner;
		resurrection_staff_shell_hold_keys();
		$resurrection_nav_nobanner = array('Navigation'=>true);
	}
	// The superuser links of an ordinary game page (Maintenance task 87, issue #96): added here, once, for every page that
	// shows them, before the navs are built. Not on a fight, a forced choice, a popup or a staff page (lib/staff_gamenav.php).
	require_once __DIR__ . '/staff_gamenav.php';
	resurrection_staff_gamenav_add();
	$builtnavs = buildnavs();
	$pagenav = "";
	if ($shell) {
		$resurrection_nav_nobanner = array();
		$pagenav = resurrection_staff_shell_pagenav($builtnavs);
		resurrection_staff_shell_release_keys();
		$builtnavs = resurrection_staff_shell_nav();
		// A template without the {pagenav} tag still shows the page's own links: after the side navigation's entries.
		if (strpos($header, "{pagenav}") === false && strpos($footer, "{pagenav}") === false) {
			$builtnavs .= $pagenav;
			$pagenav = "";
		}
	}

	restore_buff_fields();
	calculate_buff_fields();

	tlschema("common");

	// An operator page (Phase 6 task 5a) shows no character panel and no online list: it reads no game data. Nor does a
	// staff page (Maintenance task 13): the shell has no character panel.
	$charstats = ($operator || $shell) ? "" : charstats();

	restore_buff_fields();

	if ($operator) {
		$row = false;
	} else {
		$sql = "SELECT motddate FROM " . db_prefix("motd") . " ORDER BY motditem DESC LIMIT 1";
		$result = db_query($sql);
		$row = db_fetch_assoc($result);
		db_free_result($result);
	}
	// 1.1.2 opened an unread MoTD in a popup window on every page load (from page_footer()). Popup blockers stop that,
	// and a phone has no popups: an unread MoTD now marks the header's MoTD link instead, on every page (Phase 5 task 4).
	if ($row && isset($session['user']['lastmotd']) &&
			($row['motddate']>$session['user']['lastmotd']) &&
			$session['user']['loggedin']){
		$session['needtoviewmotd']=true;
	}else{
		$session['needtoviewmotd']=false;
	}
	// {headscript}: the icons (Phase 6 task 17; 1.1.2 wrote one shortcut icon link here) and the page behaviors (Phase 6
	// task 3). 1.1.2 could also write an inline script here (its $headscript, which nothing in the game set after the MoTD
	// popup went in Phase 5 task 4); no page prints one now.
	$header = str_replace("{headscript}",resurrection_icon_links().resurrection_behaviors_script(),$header);
	// The base element (maintenance task 164): every address in the page resolves from the game's folder, the staff
	// pages' too. It goes first in the head, before the style sheet's link.
	$header = \Resurrection\Http\PageAddress::withBase($header, (string)($_SERVER['SCRIPT_NAME'] ?? ''));

	$script = "";

	if (!isset($session['user']['name'])) $session['user']['name']="";
	if (!isset($session['user']['login'])) $session['user']['login']="";

	// A page with a battle screen (Phase 5 task 10): its cards, actions, log and result in their order.
	if (function_exists('resurrection_battle_assemble')) resurrection_battle_assemble();
	//clean up unclosed output tags.
	while (list($key,$val)=resurrection_array_next($nestedtags)){
		if ($nestedtags[$key] === true) $output.="</$key>";

		unset($nestedtags[$key]);
	}
	// The verify prompt (Phase 6 task 13c, S11): one line at the top of the content, on a signed-in page that links to
	// Preferences, while account mail is on and the player's address is not verified and not dismissed for. Never on
	// account.php (its quiet footer) or an operator page.
	if (!$operator && !defined('RESURRECTION_QUIET_FOOTER') && !empty($session['loggedin']) && is_array($session['user'] ?? null)) {
		$output = resurrection_verify_prompt_html() . $output;
	}
	// The page's hotkeys (Phase 5 task 6): 1.1.2 wrote an inline key handler script here; the page now carries
	// its key map as data and loads the static assets/ui/keys.js, which does what that script did.
	$script.=resurrection_nav_script();

	// 1.1.2's PayPal buttons and LoGDnet registration are gone (payments and LoGDnet are disabled). The template
	// still carries {paypal} (a required tag), so it is emptied.
	$footer = str_replace('{paypal}', '', $footer);
	$header = str_replace('{paypal}', '', $header);

	//output the nav
	$footer = str_replace("{".($z)."}",$$z,$footer);
	// The nav column (Phase 5 task 6): a template with navstart and navend parts wraps the navs in them, and leaves
	// both out when the page has no nav to show (a forest fight), so the content takes the column's space.
	$navcolumn = $shell ? resurrection_staff_shell_column()
		: resurrection_nav_column($builtnavs, isset($replacementbits['navad']) ? join("", $replacementbits['navad']) : "");
	$header=str_replace(array("{navstart}","{navend}"),$navcolumn,$header);
	$footer=str_replace(array("{navstart}","{navend}"),$navcolumn,$footer);
	$header=str_replace("{nav}",$builtnavs,$header);
	$footer=str_replace("{nav}",$builtnavs,$footer);
	//output the motd

	// An operator page has no MoTD, petition or mail link: none of them can work there (Phase 6 task 5a). A staff page
	// has the mail link only (Maintenance task 13): its MoTD is an entry of the side navigation.
	$header = str_replace("{motd}", ($operator || $shell) ? "" : motdlink(), $header);
	$footer = str_replace("{motd}", ($operator || $shell) ? "" : motdlink(), $footer);
	//output the mail link
	if (!$operator && isset($session['user']['acctid']) && $session['user']['acctid']>0 && $session['user']['loggedin']) {
		$header=str_replace("{mail}",maillink(),$header);
		$footer=str_replace("{mail}",maillink(),$footer);
	}else{
		$header=str_replace("{mail}","",$header);
		$footer=str_replace("{mail}","",$footer);
	}
	//output petition count

	$petitionlink = ($operator || $shell) ? "" : petitionlink();
	$header=str_replace("{petition}",$petitionlink,$header);
	$footer=str_replace("{petition}",$petitionlink,$footer);
	if (!$operator && ($session['user']['superuser'] & SU_EDIT_PETITIONS)){
		$sql = "SELECT count(petitionid) AS c,status FROM " . db_prefix("petitions") . " GROUP BY status";
		$result = db_query_cached($sql,"petition_counts");
		$petitions=array(0=>0,1=>0,2=>0,3=>0,4=>0,5=>0,6=>0,7=>0);
		while ($row = db_fetch_assoc($result)) {
			$petitions[(int)$row['status']] = $row['c'];
		}
		db_free_result($result);
		// The staff links and a badge per status (Phase 5 task 11). 1.1.2's "Petitions: 0|0|0..." line of colored
		// counts, kept for the 1.1.2 skins, went with them (Phase 5 task 15).
		// The first link opens the Grotto (maintenance task 75, issue #93), for the accounts whose flags give it, as
		// superusernav() and the village's Staff home link decide; it opened the User Editor for SU_EDIT_USERS before.
		$grotto = ($session['user']['superuser'] & ~SU_DOESNT_GIVE_GROTTO) != 0;
		if ($grotto) addnav("", "staff/superuser.php");
		addnav("", "staff/viewpetition.php");
		// A staff page shows no badges: Petitions in its side navigation says how many wait, in words (Maintenance task 13).
		$pcount = $shell ? "" : templatereplace("petitioncount", array("petitioncount"=>resurrection_petition_badges($petitions, $grotto)));
		$footer = str_replace("{petitiondisplay}", $pcount, $footer);
		$header = str_replace("{petitiondisplay}", $pcount, $header);
	} else {
		$footer = str_replace("{petitiondisplay}", "", $footer);
		$header = str_replace("{petitiondisplay}", "", $header);
	}
	//output character stats
	$footer=str_replace("{stats}",$charstats,$footer);
	$header=str_replace("{stats}",$charstats,$header);
	// The page's scene banner and the player's race portrait (Phase 5 task 5): through the template's scene and
	// portrait parts.
	$scene = $shell ? "" : resurrection_scene_html();
	$footer=str_replace("{scene}",$scene,$footer);
	$header=str_replace("{scene}",$scene,$header);
	$portrait = $shell ? "" : resurrection_portrait_html();
	$footer=str_replace("{portrait}",$portrait,$footer);
	$header=str_replace("{portrait}",$portrait,$header);
	// The phone layout (Phase 5 task 8): the compact character header and the bottom tab bar, through the template's
	// phonehead and tabbar parts.
	$header=str_replace("{phonehead}",$shell ? "" : resurrection_phonehead_html(),$header);
	$footer=str_replace("{tabbar}",$shell ? "" : resurrection_tabbar_html($navcolumn[0] !== ""),$footer);
	// The staff shell's marks (Maintenance task 13): the body's class, the header's Staff mark and the page's own links.
	$staffmark = $shell ? resurrection_staff_shell_mark() : "";
	// A page's own body class (Maintenance task 40: the home page's " rz-home"), after the staff shell's.
	$bodyclass = ($shell ? " rz-staff" : "") . (is_string($resurrection_body_class ?? null) ? $resurrection_body_class : "");
	$header=str_replace(array("{bodyclass}", "{staffmark}", "{pagenav}"), array($bodyclass, $staffmark, $pagenav), $header);
	$footer=str_replace(array("{bodyclass}", "{staffmark}", "{pagenav}"), array($bodyclass, $staffmark, $pagenav), $footer);
	//do something -- I don't know what
	$header=str_replace("{script}",$script,$header);
	//output view PHP source link
	// 1.1.2 linked its source viewer, source.php, in a popup; it now links the public source (lib/source_link.php), as the
	// version line since maintenance task 28 (the template puts {source} after "Version: "), its name and version since
	// task 29.
	require_once("lib/source_link.php");
	$sourcelink = resurrection_source_link();
	$footer=str_replace("{source}",$sourcelink,$footer);
	$header=str_replace("{source}",$sourcelink,$header);
	//output version
	// 1.1.2 showed "Version: $logd_version" here. Resurrection shows its own version and credits that base
	// (src/Version.php; $logd_version stays the base, as the about page shows it). Since maintenance task 28 the
	// template read "Version: {source} {version}", the source link giving the name and {version} the rest. Since task 29 it
	// reads "Version: {source}{version}": {source} links both the name and the version, so {version} is empty. 1.1.2's
	// template check still requires the tag (lib/template.php), so a template keeps it.
	$footer=str_replace("{version}", "", $footer);
	// The footer's Credits link, only where about.php is a nav the page allows, and the time to the next new day
	// (Phase 5 task 4).
	$footer=str_replace("{credits}", creditslink(), $footer);
	// The Privacy Policy (maintenance task 67), on every page: privacy.php is outside forced navigation.
	require_once __DIR__ . '/privacy_policy.php';
	// The Game List (maintenance task 137): a "Find other games" link after it, only while the game is listed.
	require_once __DIR__ . '/game_list.php';
	$footer=str_replace("{privacy}", resurrection_privacy_link() . resurrection_game_list_footer_link(), $footer);
	// A page whose bytes must not depend on when or how fast it was made (account.php, Phase 6 task 13b: every
	// forgot-password response is the same page) shows no time to the next new day, and of the page-gen line only the
	// query count, which is the same for the same work.
	$quiet = defined('RESURRECTION_QUIET_FOOTER');
	$footer=str_replace("{newday}", $quiet ? '' : resurrection_newday_text(), $footer);
	//output page generation time
	$gentime = getmicrotime()-$pagestarttime;
	$session['user']['gentime']+=$gentime;
	$session['user']['gentimecount']++;
	if ($quiet) $footer=str_replace("{pagegen}", "Page gen: ".$dbinfo['queriesthishit']." queries", $footer);
	$footer=str_replace("{pagegen}","Page gen: ".round($gentime,3)."s / ".$dbinfo['queriesthishit']." queries (".round($dbinfo['querytime'],3)."s), Ave: ".round($session['user']['gentime']/$session['user']['gentimecount'],3)."s - ".round($session['user']['gentime'],3)."/".round($session['user']['gentimecount'],3)."",$footer);

	tlschema();

	//clean up spare {fields}s from header and footer (in case they're not used)
	$footer = preg_replace("/{[^} \t\n\r]*}/i","",$footer);
	$header = preg_replace("/{[^} \t\n\r]*}/i","",$header);

	//finalize output
	$output=$header.$output.$footer;
	$session['user']['gensize']+=strlen($output);
	// The kept copy of the page (accounts_output): never a secret the page showed once (Phase 6 task 5b, step 0), and
	// never this session's form tokens, only markers badnav.php fills from the session that shows it (Phase 6 task 9).
	$session['output']=resurrection_secret_kept_copy($output);
	// The setup page's frame has no session before a grant (Phase 6 task 5b): nothing to replace then.
	$session['output']=\Resurrection\Security\KeptPage::keep($session['output'], $_SESSION ?? []);
	// A page that is never kept (account.php, Phase 6 task 13a): saveuser() keeps nothing, the earlier copy stays.
	if (defined('RESURRECTION_NO_KEPT_PAGE')) $session['output']='';
	// This session issued the page now kept, so a later replay never issues its actions afresh.
	unset($_SESSION['kept_page_reissue']);
	// A game page outside forced navigation that keeps the page the player came from (privacy.php, maintenance task
	// 67; mail, the MoTD, petitions and the translator since task 99, lib/inline_pages.php): the allowed navigation
	// stays that page's, so badnav.php shows it again with its links.
	if (defined('RESURRECTION_KEEP_GAME_NAVS') && OVERRIDE_FORCED_NAV && isset($baseaccount['allowednavs'])) {
		$session['allowednavs'] = \Resurrection\Security\NavigationState::read($baseaccount['allowednavs']);
	}
	if ($saveuser === true) {
		saveuser();
	}
	unset($session['output']);
	//this somehow allows some frames to load before the user's navs say it can
	//session_write_close();
	// The kept copy above stays as the page was built; the fragment links get this page's address only as it is sent
	// (badnav.php does the same for the kept copy it shows, with its own address).
	echo \Resurrection\Http\PageAddress::fragmentLinks($output, \Resurrection\Http\PageAddress::address((string)$REQUEST_URI));
	exit();
}

/**
 * The staff's petition counts in the Resurrection template's header (Phase 5 task 11): the Grotto and Petitions links
 * (the Grotto, the staff home, since maintenance task 75; until then Accounts, the User Editor), then one compact badge a status, in 1.1.2's
 * order (Top Level, Escalated, Unhandled, In-Progress, Informational, Awaiting Points, Bug, Closed). Unhandled
 * petitions, the ones nobody has read, are an --accent badge; the others are outlined. Each badge names its status to a
 * screen reader and on hover. 1.1.2 printed the counts as coloured text separated by bars. A staff page in the staff
 * shell shows none of them: the shell's Petitions entry says the waiting count in words (lib/staff_shell.php).
 *
 * @param array<int, int|string> $petitions the count of each status
 * @param bool $grotto whether the Grotto link shows (the account's flags give the Grotto)
 * @return string
 */
function resurrection_petition_badges(array $petitions, $grotto){
	require_once __DIR__ . '/petition_status.php';
	$links = ($grotto ? "<a href='staff/superuser.php' class='rz-staff-link'>" . resurrection_plain_text(translate_inline("Grotto")) . "</a>" : "")
		. "<a href='staff/viewpetition.php' class='rz-staff-link'>" . resurrection_plain_text(translate_inline("Petitions")) . "</a>";
	$badges = "";
	// Maintenance task 15: each count shows its status's name in words, in the petition list's order (until then the
	// name was for screen readers only, and the badges were eight bare numbers on the screen).
	foreach (resurrection_petition_status_names() as $status => $name) {
		$count = (int)($petitions[$status] ?? 0);
		$label = resurrection_plain_text($name);
		$badges .= "<span class='rz-badge rz-petition-badge" . ($status === 0 ? " rz-petition-unhandled" : "") . "'><span class='rz-petition-badge-name'>$label</span> $count</span>";
	}
	return "<span class='rz-staff-links'>$links</span> <span class='rz-petition-badges'>$badges</span>";
}

/**
 * Page header for popup windows. No page of the game opens in a window any more (Maintenance task 99, issue #97): this
 * and popup_footer() stay, with the popuphead and popupfoot template parts, for a module whose own page still draws
 * itself in the small frame.
 *
 * @param string $title The title of the popup window
 */
function popup_header($title="Legend of the Green Dragon"){
	global $header, $template, $resurrection_popup_page;

	// A popup is never a page with the superuser links (lib/staff_gamenav.php).
	$resurrection_popup_page = true;
	translator_setup();
	prepare_template();

	modulehook("header-popup");

	$arguments = func_get_args();
	if (!$arguments || count($arguments) == 0) {
		$arguments = array("Legend of the Green Dragon");
	}
	$title = call_user_func_array("sprintf_translate", $arguments);
	$title = holidayize($title,'title');

	$header = $template['popuphead'];
	$header = str_replace("{title}", $title, $header);
	// The icons (Phase 6 task 17) and the page behaviors (Phase 6 task 3): a popup's confirmations, previews and warnings too.
	$header = str_replace("{headscript}", resurrection_icon_links() . resurrection_behaviors_script(), $header);
	$header = \Resurrection\Http\PageAddress::withBase($header, (string)($_SERVER['SCRIPT_NAME'] ?? ''));
	$header .= resurrection_template_notice();
	$header .= resurrection_maintenance_notice();
}

/**
 * Ends page generation for popup windows.  Saves the user account info - doesn't update page generation stats
 *
 */
function popup_footer(){
	global $output,$nestedtags,$header,$session,$y2,$z2,$copyright, $template, $baseaccount, $REQUEST_URI;

	while (list($key,$val)=resurrection_array_next($nestedtags)){
		if ($nestedtags[$key] === true) $output.="</$key>";
		unset($nestedtags[$key]);
	}

	$footer = $template['popupfoot'];

	// Pass the script file down into the footer so we can do something if
	// we need to on certain pages (much like we do on the header.
	// Problem is 'script' is a valid replacement token, so.. use an
	// invalid one which we can then blow away.
	$replacementbits = modulehook("footer-popup",array());
	//output any template part replacements that above hooks need
	reset($replacementbits);
	while (list($key,$val)=resurrection_array_next($replacementbits)){
		$header = str_replace("{".$key."}","{".$key."}".join("",$val),$header);
		$footer = str_replace("{".$key."}","{".$key."}".join("",$val),$footer);
	}

	$z = $y2^$z2;
	$footer = str_replace("{".($z)."}",$$z, $footer);
	// The Privacy Policy (maintenance task 67), in the popup pages' footer too.
	require_once __DIR__ . '/privacy_policy.php';
	require_once __DIR__ . '/game_list.php';
	$footer = str_replace("{privacy}", resurrection_privacy_link() . resurrection_game_list_footer_link(), $footer);

	//clean up spare {fields}s from header and footer (in case they're not used)
	$footer = preg_replace("/{[^} \t\n\r]*}/i","",$footer);
	$header = preg_replace("/{[^} \t\n\r]*}/i","",$header);

	$output=$header.$output.$footer;
	// A popup page runs outside forced navigation and needs no navs of its own, so it keeps the navs the game page
	// allowed exactly as they were: opening one never changes what the game page allows. 1.1.2 saved the navs a popup
	// added (the MoTD commentary's refresh links) into the game page's allowed navs (Phase 5 task 4).
	if (OVERRIDE_FORCED_NAV && isset($baseaccount['allowednavs'])) {
		$session['allowednavs'] = \Resurrection\Security\NavigationState::read($baseaccount['allowednavs']);
	}
	saveuser();
	session_write_close();
	echo \Resurrection\Http\PageAddress::fragmentLinks($output, \Resurrection\Http\PageAddress::address((string)$REQUEST_URI));
	exit();
}

$charstat_info = array();
$last_charstat_label = "";
/**
 * Resets the character stats array
 *
 */
function wipe_charstats(){
	global $charstat_info, $last_charstat_label;
	$last_charstat_label = "";
	$charstat_info = array();
}

/**
 * Add a attribute and/or value to the character stats display
 *
 * @param string $label The label to use
 * @param mixed $value (optional) value to display
 */
function addcharstat($label, $value=false) {
	global $charstat_info, $last_charstat_label;
	if ($value === false) {
		if (!isset($charstat_info[$label]))
			$charstat_info[$label] = array();
		$last_charstat_label=$label;
	} else {
		if ($last_charstat_label=="") {
			$last_charstat_label = "Other Info";
			addcharstat($last_charstat_label);
		}
		$charstat_info[$last_charstat_label][$label]=$value;
	}
}

/**
 * Returns the character stat related to the category ($cat) and the label
 *
 * @param string $cat The relavent category for the stat
 * @param string $label The label of the character stat
 * @return mixed The value associated with the stat
 */
function getcharstat($cat, $label) {
	global $charstat_info;
	return $charstat_info[$cat][$label];
}

/**
 * Sets a value to the passed category & label for character stats
 *
 * @param string $cat The category for the char stat
 * @param string $label The label associated with the value
 * @param mixed $val The value of the attribute
 */
function setcharstat($cat, $label, $val) {
	global $charstat_info, $last_charstat_label;
	if (!isset($charstat_info[$cat][$label])) {
		$oldlabel = $last_charstat_label;
		addcharstat($cat);
		addcharstat($label, $val);
		$last_charstat_label = $oldlabel;
	} else {
		$charstat_info[$cat][$label] = $val;
	}
}

/**
 * Returns output formatted character stats
 *
 * @param array $buffs
 * @return string
 */
function getcharstats($buffs){
	//returns output formatted character statistics.
	global $charstat_info;
	$charstat_str = templatereplace("statstart");
	reset($charstat_info);
	foreach ($charstat_info as $label=>$section) {
		if (count($section)) {
			$arr = array("title"=>translate_inline($label));
			$sectionhead = templatereplace("stathead", $arr);
			reset($section);
			foreach ($section as $name=>$val) {
				if ($name==$label){
					// when the section and stat name are equal, use
					// 'statbuff' template piece.
					$a2 = array("title"=>translate_inline("`0$name"),
							"value"=>"`^$val`0");
					$charstat_str .= templatereplace("statbuff", $a2);
				}else{
					// A player's name as text, its codes rendered and its HTML escaped (Phase 6 task 28).
					if ($label == "Vital Info" && $name == "Name") $val = resurrection_appoencode_closed((string)$val);
					$a2 = array("title"=>translate_inline("`&$name`0"),
							"value"=>"`^$val`0");
					$charstat_str .= $sectionhead.templatereplace("statrow", $a2);
					$sectionhead = "";
				}
			}
		}
	}
	$charstat_str .= templatereplace("statbuff",
			array("title"=>translate_inline("`0Buffs"),"value"=>$buffs));
	$charstat_str .= templatereplace("statend");
	return appoencode($charstat_str,true);
}

/**
 * Returns the value associated with the section & label.  Returns an empty string if the stat isn't set
 *
 * @param string $section The character stat section
 * @param string $title The stat display label
 * @return mixed The value associated with the stat
 */
function getcharstat_value($section,$title){
	global $charstat_info;
	if (isset($charstat_info[$section][$title])){
		return $charstat_info[$section][$title];
	}else{
		return "";
	}
}

/**
 * Returns the current character stats or (if the character isn't logged in) the currently online players
 * Hooks provided:
 *		charstats
 *
 * @return array The current stats for this character or the list of online players
 */
function charstats(){
	global $session, $playermount, $companions, $charstat_info;

	wipe_charstats();

	$u =& $session['user'];

	if ($session['loggedin']){
		$u['hitpoints']=round($u['hitpoints'],0);
		$u['experience']=round($u['experience'],0);
		$u['maxhitpoints']=round($u['maxhitpoints'],0);
		$spirits=array(-6=>"Resurrected",-2=>"Very Low",-1=>"Low","0"=>"Normal",1=>"High",2=>"Very High");
		if ($u['alive']){ }else{ $spirits[(int)$u['spirits']] = "DEAD"; }
		//calculate_buff_fields();
		reset($session['bufflist']);
		$atk=$u['attack'];
		$def=$u['defense'];
		$buffcount = 0;
		$buffs = "";
		while (list($key,$val)=resurrection_array_next($session['bufflist'])){
			if (isset($val['suspended']) && $val['suspended']) continue;
			if (isset($val['atkmod'])) {
				$atk *= $val['atkmod'];
			}
			if (isset($val['defmod'])) {
				$def *= $val['defmod'];
			}
			// Short circuit if the name is blank
			if ($val['name'] > "" || $session['user']['superuser'] & SU_DEBUG_OUTPUT){
				tlschema($val['schema']);
				if ($val['name']=="")
					$val['name'] = "DEBUG: {$key}";
				if (is_array($val['name'])) {
					$val['name'][0] = str_replace("`%","`%%",$val['name'][0]);
					$val['name']=call_user_func_array("sprintf_translate", $val['name']);
				} else { //in case it's a string
					$val['name']=translate_inline($val['name']);
				}
				if ($val['rounds']>=0){
					// We're about to sprintf, so, let's makes sure that
					// `% is handled.
					//$n = translate_inline(str_replace("`%","`%%",$val['name']));
					$b = translate_inline("`#%s `7(%s rounds left)`n","buffs");
					$b = sprintf($b, $val['name'], $val['rounds']);
					$buffs.=appoencode($b, true);
				}else{
					$buffs.= appoencode("`#{$val['name']}`n",true);
				}
				tlschema();
				$buffcount++;
			}
		}
		if ($buffcount==0){
			$buffs.=appoencode(translate_inline("`^None`0"),true);
		}else{
			// Close the last buff's color: appoencode() keeps it open until the next code, and the rows under the list
			// (issue #28) would stand inside it.
			$buffs.=appoencode("`0",true);
		}

		$atk = round($atk, 2);
		$def = round($def, 2);
		// Attack and defense with the buffs, as numbers, for the new template's panel.
		$modded = array("attack"=>$atk, "defense"=>$def);
		if ($atk < $u['attack']){
			$atk = round($u['attack'],1)."`\$".round($atk-$u['attack'],1);
		}else if($atk > $u['attack']){
			$atk = round($u['attack'],1)."`@+".round($atk-$u['attack'],1);
		} else {
			// They are equal, display in the 1 signifigant digit format.
			$atk = round($atk,1);
		}
		if ($def < $u['defense']){
			$def = round($u['defense'],1)."`\$".round($def-$u['defense'],1);
		}else if($def > $u['defense']){
			$def = round($u['defense'],1)."`@+".round($def-$u['defense'],1);
		} else {
			// They are equal, display in the 1 signifigant digit format.
			$def = round($def, 1);
		}

		addcharstat("Vital Info");
		addcharstat("Name", $u['name']);
		addcharstat("Level", "`b".$u['level'].check_temp_stat("level",1)."`b");
		if ($u['alive']) {
			addcharstat("Hitpoints", $u['hitpoints'].check_temp_stat("hitpoints",1).
									"`0/".$u['maxhitpoints'].check_temp_stat("maxhitpoints",1));
			addcharstat("Turns", $u['turns'].check_temp_stat("turns",1));
			addcharstat("Attack", $atk.check_temp_stat("attack",1));
			addcharstat("Defense", $def.check_temp_stat("defense",1));
		} else {
			$maxsoul = $u['level'] * 5 + 50;
			addcharstat("Soulpoints", $u['soulpoints'].check_temp_stat("soulpoints",1)."`0/".$maxsoul);
			addcharstat("Torments", $u['gravefights'].check_temp_stat("gravefights",1));
			addcharstat("Psyche", 10+round(($u['level']-1)*1.5));
			addcharstat("Spirit", 10+round(($u['level']-1)*1.5));
		}
		addcharstat("Spirits", translate_inline("`b".$spirits[(int)$u['spirits']]."`b"));
		if ($u['race'] != RACE_UNKNOWN) {
			addcharstat("Race", translate_inline($u['race'],"race"));
		}else {
			addcharstat("Race", translate_inline(RACE_UNKNOWN,"race"));
		}
		if (count($companions)>0) {
			addcharstat("Companions");
			foreach ($companions as $name=>$companion) {
				if ($companion['hitpoints'] > 0 ||(isset($companion['cannotdie']) && $companion['cannotdie'] == true)) {
					if ($companion['hitpoints']<0) {
						$companion['hitpoints'] = 0;
					}
					if($companion['hitpoints']<$companion['maxhitpoints']) {
						$color = "`\$";
					}else{
						$color = "`@";
					}
					if (isset($companion['suspended']) && $companion['suspended'] == true) {
						$suspcode = "`7 *";
					} else {
						$suspcode = "";
					}
					addcharstat($companion['name'], $color.($companion['hitpoints'])."`7/`&".($companion['maxhitpoints'])."$suspcode`0");
				}
			}
		}
		addcharstat("Personal Info");
		if ($u['alive']) {
			addcharstat("Gold", $u['gold'].check_temp_stat("gold",1));
		} else {
			addcharstat("Favor", $u['deathpower'].check_temp_stat("deathpower",1));
		}
		addcharstat("Gems", $u['gems'].check_temp_stat("gems",1));
		addcharstat("Experience", $u['experience'].check_temp_stat("experience",1));
		addcharstat("Equipment Info");
		addcharstat("Weapon", $u['weapon']);
		addcharstat("Armor", $u['armor']);
		// Maintenance task 116 (issue #169): the row only when the mount is loaded, as getmountname() does. A player's
		// mount row can be gone, and the stats panel of the maintenance page is printed before any mount is loaded;
		// 1.1.2 showed a warning there, PHP 8 stopped the page.
		if ($u['hashorse'] && isset($playermount['mountname']))
			addcharstat("Creature", $playermount['mountname'] . "`0");

		// The new template's panel (Phase 5 task 7) renders from the numbers; it needs the rows as charstats() set
		// them, to tell the rows a module added or changed from its own.
		$standard = $charstat_info;

		modulehook("charstats");

		// The panel (Phase 5 task 7). 1.1.2's label and value rows (getcharstats(), which stays for modules) were kept
		// for the 1.1.2 skins until Phase 5 task 15.
		$charstat = resurrection_charpanel($standard, $buffs, $spirits, $modded);

		if (!is_array($session['bufflist'])) $session['bufflist']=array();
		return $charstat;
	}else{
		$ret = "";
		if ($ret = datacache("charlisthomepage")){

		}else{
			$onlinecount=0;
			// If a module wants to do it's own display of the online chars,
			// let it.
			$list = modulehook("onlinecharlist", array());
			if (isset($list['handled']) && $list['handled']) {
				$onlinecount = $list['count'];
				$ret = $list['list'];
			} else {
				$sql="SELECT name,alive,location,sex,level,laston,loggedin,lastip,uniqueid FROM " . db_prefix("accounts") . " WHERE locked=0 AND loggedin=1 AND laston>'".date("Y-m-d H:i:s",strtotime("-".getsetting("LOGINTIMEOUT",900)." seconds"))."' ORDER BY level DESC";
				$result = db_query($sql);
				$ret.=appoencode(sprintf(translate_inline("`bOnline Characters (%s players):`b`n"),db_num_rows($result)));
				while ($row = db_fetch_assoc($result)) {
					$ret.=appoencode("`^{$row['name']}`n");
					$onlinecount++;
				}
				db_free_result($result);
				if ($onlinecount==0)
					$ret.=appoencode(translate_inline("`iNone`i"));
			}
			savesetting("OnlineCount",$onlinecount);
			savesetting("OnlineCountLast",strtotime("now"));
			updatedatacache("charlisthomepage",$ret);
		}
		return $ret;
	}
}
/**
 * Loads the template: templates/resurrection.htm, the game's one template (Phase 5 task 15). 1.1.2 loaded the named
 * skin, falling back to the defaultskin setting and then jade.htm; the skins are gone, so the name is not read. The
 * parameter stays for callers (modules) that pass one.
 *
 * @param string $templatename Ignored (1.1.2: the skin's file name)
 * @return array The template split into the sections defined by <!--!
 * @see Templates
 * @todo Template Help
 */
function loadtemplate($templatename = "resurrection.htm"){
	// A missing or unreadable file gives the safe frame (Phase 5 close-out), never a warning.
	if (!is_file("templates/resurrection.htm") || !is_readable("templates/resurrection.htm")) {
		require_once __DIR__ . '/../src/Ui/SafeFrame.php';
		return \Resurrection\Ui\SafeFrame::parts();
	}
	$template = array();
	$fulltemplate = file_get_contents("templates/resurrection.htm");
	$fulltemplate = explode("<!--!",$fulltemplate);
	while (list($key,$val)=resurrection_array_next($fulltemplate)){
		$fieldname=substr($val,0,strpos($val,"-->"));
		if ($fieldname!=""){
			$template[$fieldname]=substr($val,strpos($val,"-->")+3);
			modulehook("template-{$fieldname}",
					array("content"=>$template[$fieldname]));
		}
	}
	return $template;
}

/**
 * The player's mail as data: unread ("new") and read ("old") message counts. maillink() builds the header link from
 * them, so the count never has to be read back out of the translated sentence (Phase 5 task 4).
 *
 * @return array{new: int, old: int}
 */
function maillink_counts(){
	global $session;
	$sql = "SELECT sum(if(seen=1,1,0)) AS seencount, sum(if(seen=0,1,0)) AS notseen FROM " . db_prefix("mail") . " WHERE msgto=\"".$session['user']['acctid']."\"";
	$result = db_query_cached($sql,"mail-{$session['user']['acctid']}",86400);
	$row = db_fetch_assoc($result);
	db_free_result($result);
	return array('new'=>(int)($row['notseen'] ?? 0), 'old'=>(int)($row['seencount'] ?? 0));
}

/**
 * Returns the header's mail link: an envelope icon, an unread-count badge (none at zero) and the full "N new, M old"
 * sentence as its accessible name. Highlighted (hotmotd) while there is unread mail.
 *
 * 1.1.2 printed the sentence as the link text. The sentence keeps its translation key ("Ye Olde Mail: %s new, %s old",
 * common); the short visible label "Mail" is a new key in common.
 *
 * @return string The formatted mail link
 */
function maillink(){
	$counts = maillink_counts();
	$label = sprintf(translate_inline("Ye Olde Mail: %s new, %s old", 'common'), $counts['new'], $counts['old']);
	return resurrection_header_control('mail.php', 'mail', translate_inline("Mail", 'common'), $label,
		$counts['new'] > 0 ? (string)$counts['new'] : null, $counts['new'] > 0);
}

/**
 * Returns the header's MoTD link: a scroll icon, and while an MoTD item is unread a dot badge and the hotmotd class.
 * The unread mark replaces 1.1.2's automatic MoTD popup (Phase 5 task 4).
 *
 * @return string The formatted MOTD link
 */
function motdlink(){
	global $session;
	$unread = !empty($session['needtoviewmotd']);
	$label = translate_inline("MoTD");
	return resurrection_header_control('motd.php', 'motd', $label, $unread ? translate_inline("MoTD (unread)") : $label,
		$unread ? '' : null, $unread);
}

/**
 * Returns the header's petition link: a help icon and the label "Petition for Help" (1.1.2's text and key).
 *
 * @return string The formatted petition link
 */
function petitionlink(){
	$label = translate_inline("Petition for Help");
	return resurrection_header_control('petition.php', 'petition', $label, $label, null, false);
}

/**
 * One header control: a real link to a page of the game (mail.php, motd.php or petition.php) that works without
 * JavaScript and on a phone. It opens in the window the player is in (maintenance task 99; until then a new tab, or the
 * small pop-up window on a desktop): those pages are outside forced navigation (OVERRIDE_FORCED_NAV), keep no restore
 * page and leave the navigation of the game page as it was, and each ends with its way back, which shows that game page
 * again (lib/inline_pages.php).
 *
 * @param string $page The page
 * @param string $kind mail, motd or petition: the icon and the CSS class
 * @param string $text The visible label (hidden on a phone)
 * @param string $label The accessible name: aria-label and title
 * @param string|null $badge The badge: a count, '' for a dot, null for none
 * @param bool $hot Highlighted (1.1.2's hotmotd class)
 * @return string
 */
function resurrection_header_control($page, $kind, $text, $label, $badge, $hot){
	static $icons = array(
		'mail'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 6.5 12 13l8.5-6.5"/>',
		'motd'=>'<path d="M7 4h11a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6"/><path d="M7 4a2 2 0 0 0-2 2v12a2 2 0 0 1-2 2h3"/><path d="M9 9h7M9 13h7M9 17h4"/>',
		'petition'=>'<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6"/><path d="M12 17.2v.1"/>',
	);
	$charset = getsetting("charset", "ISO-8859-1");
	$label = htmlentities(full_sanitize($label), ENT_QUOTES | ENT_SUBSTITUTE, $charset);
	$text = htmlentities(full_sanitize($text), ENT_QUOTES | ENT_SUBSTITUTE, $charset);
	$out = "<a href='$page' class='rz-control rz-control-$kind ".($hot ? "hotmotd" : "motd")."'"
		." aria-label='$label' title='$label'>"
		."<svg class='rz-icon' width='24' height='24' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8'"
		." stroke-linecap='round' stroke-linejoin='round' aria-hidden='true' focusable='false'>{$icons[$kind]}</svg>"
		."<span class='rz-control-label'>$text</span>";
	if ($badge !== null) {
		$out .= $badge === '' ? "<span class='rz-badge rz-badge-dot' aria-hidden='true'></span>"
			: "<span class='rz-badge' aria-hidden='true'>".(int)$badge."</span>";
	}
	return $out."</a>";
}

/**
 * The footer's Credits link to about.php, only where following it is allowed: always for a visitor who is not signed
 * in (about.php allows anonymous visits), and for a signed-in player only on a page that allows about.php as a nav
 * (home and news do). Elsewhere it is left out, so it never causes a bad nav or lets a player leave a fight or a
 * forced page. The link uses the exact nav the page allowed. The 1.1.2 credit line itself ({copyright}) is on every
 * page regardless (Phase 5 task 4).
 *
 * @return string
 */
/**
 * The verify prompt for this page (lib/account_verify.php, resurrection_account_verify_prompt()): its link is the
 * page's own Preferences nav, so it shows only where the page already lets the player go to Preferences, and its
 * Dismiss form posts to prefs.php?op=dismissverify, which the page then allows.
 */
function resurrection_verify_prompt_html(){
	global $session;
	$nav = null;
	foreach (array_keys(is_array($session['allowednavs'] ?? null) ? $session['allowednavs'] : array()) as $allowed) {
		if ($allowed === 'prefs.php' || preg_match('/\Aprefs\.php\?c=[0-9]+-[0-9]{6}\z/', (string)$allowed)) { $nav = (string)$allowed; break; }
	}
	if ($nav === null || (string)($session['user']['emailaddress'] ?? '') === '') return "";
	require_once __DIR__ . '/account_verify.php';
	$html = resurrection_account_verify_prompt($session['user'], $nav);
	if ($html !== "") addnav("", "prefs.php?op=dismissverify");
	return $html;
}

function creditslink(){
	global $session;
	$href = null;
	if (empty($session['loggedin'])) {
		$href = 'about.php';
	} else {
		foreach (array_keys(is_array($session['allowednavs'] ?? null) ? $session['allowednavs'] : array()) as $nav) {
			if ($nav === 'about.php' || preg_match('/\Aabout\.php\?c=[0-9]+-[0-9]{6}\z/', (string)$nav)) {
				$href = (string)$nav;
				break;
			}
		}
	}
	if ($href === null) return "";
	// The separator that stood before View PHP Source went with it (maintenance task 28: the source link is the version
	// line's name now).
	return "<a href=\"".htmlspecialchars($href, ENT_QUOTES)."\" class=\"rz-credits\">".translate_inline("Credits")."</a>";
}

/**
 * The time to the next game day, as footer text ("Next new day in 3h 13m"), read from secondstonextgameday(). Plain
 * text: no script is needed to read it (Phase 5 task 4).
 *
 * @param array<string, mixed>|false $details gametimedetails(), or false to read the clock now
 * @return string
 */
function resurrection_newday_text($details=false){
	if ($details === false) $details = gametimedetails();
	$seconds = max(0, (int)secondstonextgameday($details) - (int)strtotime($details['now']));
	return sprintf(translate_inline("Next new day in %sh %sm", 'common'), intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
}

/** How long before the new day the village and the forest warn about forest fights left (maintenance task 64). */
const RESURRECTION_FIGHTS_WARNING_SECONDS = 3600;

/**
 * Maintenance task 64 (issue #27): the warning the village and the forest show in the last hour before the new day
 * while the player still has forest fights left. The new day sets the fights afresh (lib/newday_daily_outcomes.php),
 * so those left are lost. Empty when no fights are left or the new day is further off. The time is read as the
 * footer's is (resurrection_newday_text()).
 *
 * @param array<string, mixed>|false $details gametimedetails(), or false to read the clock now
 * @return string
 */
function resurrection_fights_left_warning($details=false): string {
	global $session;
	$turns = (int)($session['user']['turns'] ?? 0);
	if ($turns <= 0) return '';
	if ($details === false) $details = gametimedetails();
	$seconds = max(0, (int)secondstonextgameday($details) - (int)strtotime($details['now']));
	if ($seconds > RESURRECTION_FIGHTS_WARNING_SECONDS) return '';
	$text = $turns === 1
		? translate_inline("You still have 1 forest fight left. The new day begins in %sh %sm, and a fight left then is lost.", 'common')
		: translate_inline("You still have %s forest fights left. The new day begins in %sh %sm, and fights left then are lost.", 'common');
	$args = [intdiv($seconds, 3600), intdiv($seconds % 3600, 60)];
	if ($turns !== 1) array_unshift($args, $turns);
	return "<p class='rz-fights-warning' role='status'>" . htmlspecialchars(vsprintf($text, $args), ENT_QUOTES) . "</p>";
}

/**
 * What kind of page this is, for its art (src/Ui/Art.php): an operator page (the game is not installed, has no
 * database, or cannot run on it), a superuser or editor page (one that called check_su_access()), or a player page.
 * Since maintenance task 99 no page of the game uses the small popup frame (popup_header() and popup_footer(), whose
 * template parts have no scene); only a module's own page does. Mail, the MoTD and petitions are player pages, and the
 * translator is a staff page.
 */
function resurrection_page_kind(){
	global $thispage_superuser_level, $resurrection_database_state;
	require_once __DIR__ . '/../src/Ui/Art.php';
	if (defined("DB_NODB") || ($resurrection_database_state ?? 'current') !== 'current') return \Resurrection\Ui\Art::OPERATOR;
	if (!empty($thispage_superuser_level)) return \Resurrection\Ui\Art::SUPERUSER;
	return \Resurrection\Ui\Art::PLAYER;
}

/**
 * The scene a page chose by the player's state (maintenance task 110, issue #95; Art::STATE_SCENES): a page calls it
 * with the scene's name where it shows that state (rock.php for the Veteran's Club, lib/clan/clan_start.php for a
 * clan's hall), and the page's scene banner asks for it without an argument. Art::scene() uses it only on the page
 * whose place the scene replaces, and only when the scene's file exists.
 */
function resurrection_scene_variant($set = null){
	static $kept = '';
	if (is_string($set)) $kept = $set;
	return $kept;
}

/**
 * Whether a location is a place the game has now (the answer of the `validlocation` hook, asked once for the request): the
 * village, and the villages the modules that bring them make. The scene of a race's village is shown only in such a place
 * (maintenance task 174, issue #281: the page asked whether the Villages module was on). Pass $fresh to ask again.
 */
function resurrection_location_is_place(string $location, bool $fresh = false): bool {
	static $places = null;
	if ($fresh) $places = null;
	if ($location === '') return false;
	$places ??= modulehook('validlocation', [(string)getsetting('villagename', LOCATION_FIELDS) => 'village']);
	return is_array($places) && isset($places[$location]);
}

/**
 * The scene of the race village the player is in (maintenance task 110, issue #95), or '': only in a place the game has now, and
 * only in the village a race module, or a module that brings a race's village, names with its `villagename` setting (the module's
 * `village` declaration, ModuleArt). The capital and every other place keep the village scene.
 */
function resurrection_race_village_scene(){
	global $session;
	require_once __DIR__ . '/../src/Ui/Art.php';
	if (!resurrection_location_is_place((string)($session['user']['location'] ?? ''))) return '';
	return \Resurrection\Ui\Art::raceVillage((string)($session['user']['location'] ?? ''), 'resurrection_race_village_name');
}

/** A race module's village name, its `villagename` setting while the module is active, else null (Art::raceVillage(), racePlace()). */
function resurrection_race_village_name($module){
	return is_module_active($module) ? get_module_setting(\Resurrection\Ui\Art::VILLAGE_SETTING, $module) : null;
}

/**
 * The scene of a page a race module retitles inside its own village (maintenance task 118, issue #173; a race module's `places` declaration, ModuleArt), or '':
 * the dwarf village's Bestiarium and Great Kegs of Ale, the elf village's weapon shop and the human village's stables. Only while the
 * player is in that village, a place the game has now, as resurrection_race_village_scene(); the page is the script and
 * the running module.
 */
function resurrection_race_place_scene($script, $module){
	global $session;
	require_once __DIR__ . '/../src/Ui/Art.php';
	if (!resurrection_location_is_place((string)($session['user']['location'] ?? ''))) return '';
	return \Resurrection\Ui\Art::racePlace((string)($session['user']['location'] ?? ''), 'resurrection_race_village_name', (string)$script, (string)$module);
}

/**
 * The `scene` hook for Art::scene() (maintenance task 111, issue #162): the hook's answer, with `module` set to the
 * name of the module that last changed `file`, or '' when none did. The hook goes module by module (the same chain
 * as one modulehook() call), so a module's banner is checked against that module's own folder, assets/<module>/. The
 * game, not the module, says who named it, whatever `module` the hook's answers carried.
 */
function resurrection_scene_hook($args){
	$owner = '';
	foreach (module_hook_modules('scene') as $module) {
		$before = $args['file'] ?? null;
		$answer = modulehook("scene", $args, false, $module);
		if (!is_array($answer)) continue;
		$args = $answer;
		if (($args['file'] ?? null) !== $before) $owner = $module;
	}
	$args['module'] = $owner;
	return $args;
}

/**
 * The page's scene banner through the template's scene part, or nothing: on a module's popup frame, superuser, editor
 * and operator pages, or when no scene file exists. Each scene's alt text is the place's name: the
 * village's and the inn's from their settings, the other places' names translated (schema "scenes"), and for the
 * fallback the page's own title (Phase 5 task 12). On runmodule.php the scene is the running module's place. A module
 * names its own scene for its pages through the `scene` hook, or a banner of its own through the hook's `file`
 * (maintenance task 111).
 */
function resurrection_scene_html(){
	global $SCRIPT_NAME, $resurrection_page_title, $resurrection_running_module, $session;
	require_once __DIR__ . '/../src/Ui/Art.php';
	$kind = resurrection_page_kind();
	if ($kind !== \Resurrection\Ui\Art::PLAYER) return "";
	// The art the active modules declare for themselves (maintenance task 169, issue #281): what Art knows of a module.
	require_once __DIR__ . '/module_declarations.php';
	\Resurrection\Ui\ModuleArt::load(resurrection_module_declarations(\Resurrection\Ui\ModuleArt::KEY));
	$title = (string)($resurrection_page_title ?? '');
	$names = function ($scene) use ($title) {
		$name = \Resurrection\Ui\Art::name((string)$scene,
			function ($setting) { return getsetting($setting, $setting === 'innname' ? LOCATION_INN : LOCATION_FIELDS); },
			function ($text) { return translate_inline($text, "scenes"); },
			$title,
			function ($module, $setting) { return is_module_active($module) ? get_module_setting($setting, $module) : null; });
		return trim(full_sanitize($name));
	};
	$variant = resurrection_scene_variant();
	$module = (string)($resurrection_running_module ?? '');
	if ($variant === '') {
		$variant = basename((string)$SCRIPT_NAME) === 'village.php' ? resurrection_race_village_scene() : resurrection_race_place_scene($SCRIPT_NAME, $module);
	}
	$scene = \Resurrection\Ui\Art::scene((string)$SCRIPT_NAME, $kind, $names, 'resurrection_scene_hook', $module, $_GET, $variant,
		\Resurrection\Ui\Art::isFemale($session['user']['sex'] ?? null));
	if ($scene === null) return "";
	return templatereplace("scene", array(
		"src"=>htmlspecialchars($scene['src'], ENT_QUOTES, "UTF-8"),
		"alt"=>htmlspecialchars(full_sanitize($scene['alt']), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
		"width"=>(string)$scene['width'],
		"height"=>(string)$scene['height'],
	));
}

/**
 * The path of the portrait a race module named for its race, for Art::portrait()'s last argument (maintenance task 105,
 * issue #74): the answer of the `raceportrait` hook, [`race` => the race, `portrait` => ''], whose `portrait` a module
 * sets to a WebP or PNG file under assets/ (such as assets/<module>/portrait.webp) when `race` is its own. Art::moduleFile()
 * validates the path; no race, no answer, or an invalid one leaves the unknown portrait. Kept for the request, by race.
 */
function resurrection_race_portrait_path($race, $reset = false){
	static $kept = array();
	if ($reset) { $kept = array(); return null; }
	$race = (string)$race;
	if (in_array($race, array('', '0', RACE_UNKNOWN), true)) return null;
	if (!array_key_exists($race, $kept)) {
		$args = modulehook("raceportrait", array("race"=>$race, "portrait"=>""));
		$kept[$race] = is_array($args) ? ($args['portrait'] ?? null) : null;
	}
	return $kept[$race];
}

/**
 * The path of the portrait a module named for a mount, for Art::mount()'s last argument (maintenance task 140, issue
 * #216): the answer of the `mountportrait` hook, [`mount` => the mount's row, `portrait` => ''], whose `portrait` a
 * module sets to a WebP or PNG file under assets/ (such as assets/<module>/portrait.webp) when `mount` is its own.
 * Art::moduleFile() validates the path; no answer, or an invalid one, leaves the category's picture or the unknown one.
 * Kept for the request, by mountid.
 */
function resurrection_mount_portrait_path($mount, $reset = false){
	static $kept = array();
	if ($reset) { $kept = array(); return null; }
	if (!is_array($mount)) return null;
	$id = (string)($mount['mountid'] ?? '');
	if (!array_key_exists($id, $kept)) {
		$args = modulehook("mountportrait", array("mount"=>$mount, "portrait"=>""));
		$kept[$id] = is_array($args) ? ($args['portrait'] ?? null) : null;
	}
	return $kept[$id];
}

/**
 * A mount's portrait (maintenance task 140, issue #216): Art::mount() for the mount's row, its alt text the mount's
 * name as the stables show it; null when the mount has no name or no file is there.
 *
 * @param array<array-key, mixed> $mount the mount's row, as getmount() answers it
 * @return array{src: string, alt: string, width: int, height: int}|null
 */
function resurrection_mount_portrait($mount){
	require_once __DIR__ . '/sanitize.php';
	require_once __DIR__ . '/../src/Ui/Art.php';
	if (!is_array($mount) || !isset($mount['mountname']) || !is_scalar($mount['mountname'])) return null;
	return \Resurrection\Ui\Art::mount($mount, trim(full_sanitize((string)$mount['mountname'])), 'resurrection_mount_portrait_path');
}

/**
 * The icon in the Mount row of the character panel (maintenance task 140, issue #216): the icon of the mount's category
 * (Art::mountIcon(): mount-horses for Horses, the plain mount icon for any other category), the same size and style as
 * every other row's, through the template's labelicon part. Decorative, as they are: the mount's name beside it carries
 * the meaning. Nothing when neither file is there.
 *
 * @param array<array-key, mixed> $mount the player's mount, as getmount() answers it
 */
function resurrection_mount_icon_html($mount){
	require_once __DIR__ . '/../src/Ui/Art.php';
	$icon = \Resurrection\Ui\Art::mountIcon(is_array($mount) ? ($mount['mountcategory'] ?? null) : null);
	if ($icon === null) return "";
	// Inline before the label: without the line break that ends the part.
	return rtrim(templatereplace("labelicon", array(
		"src"=>htmlspecialchars($icon['src'], ENT_QUOTES, "UTF-8"),
		"width"=>(string)$icon['width'],
		"height"=>(string)$icon['height'],
	)), "\r\n");
}

/**
 * The mount's portrait on the stables' Examine page (maintenance task 140, issue #216), through the template's
 * mountportrait part, its alt text the mount's name, or nothing when the mount has no portrait or the template (a
 * host's own) has no such part, so the page shows what it showed before.
 *
 * @param array<array-key, mixed> $mount the mount's row
 */
function resurrection_mount_image_html($mount){
	global $template;
	if (!isset($template['mountportrait'])) return "";
	$portrait = resurrection_mount_portrait($mount);
	if ($portrait === null) return "";
	return templatereplace("mountportrait", array(
		"src"=>htmlspecialchars($portrait['src'], ENT_QUOTES, "UTF-8"),
		"alt"=>htmlspecialchars($portrait['alt'], ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
		"width"=>(string)$portrait['width'],
		"height"=>(string)$portrait['height'],
	));
}

/**
 * The signed-in player's race portrait beside their name and race, through the template's portrait part, or nothing
 * (signed out). The alt text is the race as the character panel shows it, and the
 * race's name beside the portrait the same. A female character's portrait is her own (Art::portrait(), issue #106),
 * the shade's while she is dead; the panel and the phone header choose it the same way.
 */
function resurrection_portrait_html(){
	global $session;
	require_once __DIR__ . '/../src/Ui/Art.php';
	if (empty($session['user']['loggedin']) || empty($session['loggedin'])) return "";
	list($race, $racename) = resurrection_charpanel_race((string)($session['user']['race'] ?? ''));
	$racename = trim(full_sanitize($racename));
	$portrait = \Resurrection\Ui\Art::portrait($race, $racename, \Resurrection\Ui\Art::isFemale($session['user']['sex'] ?? null),
		empty($session['user']['alive']), 'resurrection_race_portrait_path');
	if ($portrait === null) return "";
	return templatereplace("portrait", array(
		"src"=>htmlspecialchars($portrait['src'], ENT_QUOTES, "UTF-8"),
		"alt"=>htmlspecialchars($portrait['alt'], ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
		"width"=>(string)$portrait['width'],
		"height"=>(string)$portrait['height'],
		"name"=>htmlspecialchars(trim(full_sanitize((string)($session['user']['name'] ?? ''))), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
		"race"=>htmlspecialchars($racename, ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
	));
}

/**
 * The page's hotkeys as data, in the order the navs were added: [key, "go", url] follows the link (1.1.2 also had "open"
 * and "popup" entries for the links that opened a window; nothing opens one any more, maintenance task 99). The key is
 * uppercase, as 1.1.2's script compared it; the URL is the link's own, without HTML escaping (Phase 5 task 6).
 *
 * @return list<list<string>>
 */
function resurrection_nav_keys(){
	global $quickkeys;
	$keys = array();
	foreach ($quickkeys as $key => $action) {
		if (!is_array($action)) continue;
		$keys[] = array_merge(array(strtoupper((string)$key)), array_map('strval', $action));
	}
	return $keys;
}

/**
 * The {script} the page carries for its hotkeys: the static key script, with the key map as JSON in its data-rz-keys
 * attribute (Phase 6 task 3; until then a <script type="application/json"> element of its own, Phase 5 task 6). The map
 * is a list of lists and any brace in a URL is written as \u007b or \u007d, so page_footer()'s clean-up of unused {tags}
 * finds nothing to remove; the JSON escapes <, >, & and apostrophes, so nothing in it can end the attribute (its quotes
 * are the JSON's own, inside apostrophes).
 */
function resurrection_nav_script(){
	$keys = resurrection_nav_keys();
	if (count($keys) == 0) return "";
	$json = json_encode($keys, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
	$json = str_replace(array("{", "}"), array("\\u007b", "\\u007d"), $json);
	return "<script src=\"".\Resurrection\Ui\AssetUrl::versioned('assets/ui/keys.js')."\" defer data-rz-keys='".$json."'></script>";
}

/**
 * The navstart and navend parts that wrap the nav column, or two empty strings when the page shows no nav: no item,
 * heading or help text in its built navs, and nothing in the {navad} slot (Phase 5 task 6).
 *
 * @return array{0: string, 1: string}
 */
function resurrection_nav_column($builtnavs, $navad = ""){
	global $template;
	if (trim($builtnavs) == "" && trim($navad) == "") return array("", "");
	return array($template['navstart'], $template['navend']);
}
/**
 * A player's race as the character panel names it: [race, name]. No race chosen yet ('', the column's default '0',
 * or RACE_UNKNOWN, as lib/race_onboarding.php reads it) is RACE_UNKNOWN, named "Not chosen yet" (Phase 5 task 7; 1.1.2
 * named it RACE_UNKNOWN, "Horrible Gelatinous Blob"); any other race is its translated name.
 *
 * @return array{0: string, 1: string}
 */
function resurrection_charpanel_race($race){
	if (in_array($race, array('', '0', RACE_UNKNOWN), true)) return array(RACE_UNKNOWN, translate_inline("Not chosen yet"));
	return array($race, translate_inline($race, "race"));
}

/**
 * A bar's fill, as a percentage of its width: $current against $max, never below 0 and never above 100 (hitpoints
 * above the maximum, or experience past what the next level needs, fill the bar and no more). A bar with no maximum
 * is empty.
 *
 * A whole number (Phase 6 task 3, S1): the template draws the fill with one of 101 classes, rz-fill-0 to rz-fill-100
 * (assets/ui/resurrection.css), because the Content Security Policy refuses inline style attributes. Until then the
 * fill was an inline width with one decimal. The nearest whole percent, except that a bar that is not empty never
 * shows as empty and one that is not full never shows as full.
 */
function resurrection_charpanel_percent($current, $max){
	if ($max <= 0) return "0";
	return resurrection_fill_percent($current / $max * 100);
}

/** A percentage as the whole number of its fill class (resurrection_charpanel_percent()), 0 to 100. */
function resurrection_fill_percent($percent){
	$percent = max(0.0, min(100.0, (float)$percent));
	$step = (int)round($percent);
	if ($step === 0 && $percent > 0) $step = 1;
	if ($step === 100 && $percent < 100) $step = 99;
	return (string)$step;
}

/**
 * The value a module changed a standard row to in the charstats hook, or null when the row is as charstats() set it.
 * A module's value replaces the number the component shows (the bar keeps its fill), so nothing a module sets is lost.
 */
function resurrection_charpanel_changed($standard, $section, $label){
	global $charstat_info;
	if (!isset($standard[$section]) || !array_key_exists($label, $standard[$section])) return null;
	if (!isset($charstat_info[$section]) || !array_key_exists($label, $charstat_info[$section])) return null;
	if ($charstat_info[$section][$label] === $standard[$section][$label]) return null;
	return (string)$charstat_info[$section][$label];
}

/**
 * What the active buffs add up to (issue #28, maintenance task 91): one entry for each effect the player's buffs have
 * together, from the same list and by the same rules combat uses (lib/battle-buffs.php activate_buffs() multiplies the
 * modifiers, adds the life taps, damage shields and regeneration; charstats() already multiplies attack and defense
 * the same way for the Attack and Defense rows). A suspended buff counts for nothing, as in a fight and in charstats().
 * A field that is not a number (an expression a buff has not had worked out) is left out, and so is a buff that does
 * nothing by itself (a modifier of exactly 1, a regeneration of 0).
 *
 * Totalled are atkmod, defmod, dmgmod, badguyatkmod, badguydefmod and badguydmgmod (each the product of the buffs'
 * modifiers), lifetap and damageshield (the sums), regen (the sum of the whole numbers, as combat takes them),
 * minioncount with the damage a minion does to the enemy (the sum, as a range for each round), and invulnerable.
 * Not totalled are tempstat-attack, tempstat-defense and tempstat-maxhitpoints, which are already in the stat itself
 * with their own note beside the number; compatkmod, compdefmod and the aura, which are a companion's share (combat
 * ignores compatkmod and compdefmod); minions that hurt the player or whose damage is below 0, which are not a bonus
 * and whose damage is not what the buff says; and the must-hit flags, the allow-in flags, expireafterfight and
 * survivenewday, which are rules rather than amounts.
 *
 * Each entry: 'key' (the field's name, or "minioncount" or "invulnerable"), 'value' (a float for a modifier, life tap
 * or damage shield, an int for regeneration, array(count, low, high) for minions, true for invulnerable), 'buffs'
 * (how many buffs contribute) and 'rounds' (the fewest rounds left among them that run out, or null when none does).
 *
 * @param array<string, array<string, mixed>> $bufflist the player's buffs, as the session holds them
 * @return list<array{key: string, value: mixed, buffs: int, rounds: int|null}>
 */
function resurrection_buff_totals($bufflist){
	$product = array('atkmod'=>1.0, 'defmod'=>1.0, 'dmgmod'=>1.0, 'badguyatkmod'=>1.0, 'badguydefmod'=>1.0, 'badguydmgmod'=>1.0);
	$sum = array('lifetap'=>0.0, 'damageshield'=>0.0);
	$regen = 0;
	$minions = array(0, 0, 0);
	$invulnerable = false;
	$buffs = array();
	$rounds = array();
	$touch = function ($key, $buff) use (&$buffs, &$rounds) {
		$buffs[$key] = ($buffs[$key] ?? 0) + 1;
		$left = (int)($buff['rounds'] ?? -1);
		if ($left >= 0 && (!isset($rounds[$key]) || $left < $rounds[$key])) $rounds[$key] = $left;
	};
	foreach (is_array($bufflist) ? $bufflist : array() as $buff) {
		if (!is_array($buff) || !empty($buff['suspended'])) continue;
		foreach ($product as $key=>$total) {
			if (!isset($buff[$key]) || !is_numeric($buff[$key]) || !is_finite((float)$buff[$key]) || (float)$buff[$key] == 1.0) continue;
			$product[$key] = $total * (float)$buff[$key];
			$touch($key, $buff);
		}
		foreach ($sum as $key=>$total) {
			if (!isset($buff[$key]) || !is_numeric($buff[$key]) || !is_finite((float)$buff[$key]) || (float)$buff[$key] == 0.0) continue;
			$sum[$key] = $total + (float)$buff[$key];
			$touch($key, $buff);
		}
		if (isset($buff['regen']) && is_numeric($buff['regen']) && (int)$buff['regen'] != 0) {
			$regen += (int)$buff['regen'];
			$touch('regen', $buff);
		}
		// A minion hurts the enemy when the buff names a maximum for it (battle-buffs.php); the other kind, which
		// damages the player, is no bonus. e_rand() rounds both ends and takes them in either order.
		if (isset($buff['minioncount']) && is_numeric($buff['minioncount']) && (int)$buff['minioncount'] > 0
			&& isset($buff['maxbadguydamage']) && is_numeric($buff['maxbadguydamage']) && (float)$buff['maxbadguydamage'] != 0.0) {
			$count = (int)$buff['minioncount'];
			$min = is_numeric($buff['minbadguydamage'] ?? null) ? (float)round((float)$buff['minbadguydamage']) : 0.0;
			$max = (float)round((float)$buff['maxbadguydamage']);
			if ($min >= 0 && $max >= 0) {
				$minions[0] += $count;
				$minions[1] += (int)($count * min($min, $max));
				$minions[2] += (int)($count * max($min, $max));
				$touch('minioncount', $buff);
			}
		}
		if (!empty($buff['invulnerable'])) {
			$invulnerable = true;
			$touch('invulnerable', $buff);
		}
	}
	$entries = array();
	$add = function ($key, $value) use (&$entries, $buffs, $rounds) {
		$entries[] = array('key'=>$key, 'value'=>$value, 'buffs'=>$buffs[$key], 'rounds'=>$rounds[$key] ?? null);
	};
	foreach ($product as $key=>$total) {
		// Nothing to show when the tenths of a percent cancel out.
		if (isset($buffs[$key]) && round(($total - 1) * 100, 1) != 0) $add($key, $total);
	}
	foreach ($sum as $key=>$total) {
		if (isset($buffs[$key]) && round($total * 100, 1) != 0) $add($key, $total);
	}
	if (isset($buffs['regen']) && $regen != 0) $add('regen', $regen);
	if (isset($buffs['minioncount'])) $add('minioncount', $minions);
	if ($invulnerable) $add('invulnerable', true);
	return $entries;
}

/** A modifier's change as a signed percent: 1.2 is "+20%", 0.9 is "-10%", tenths of a percent kept (1.325 is "+32.5%"). */
function resurrection_buff_percent($multiplier){
	$percent = round(((float)$multiplier - 1) * 100, 1);
	return ($percent > 0 ? "+" : "").$percent."%";
}

/**
 * The rows under the buff list (issue #28), from resurrection_buff_totals(): the label on the left and the total on the
 * right in the panel's label/value rows, a gain in the bonus color and a loss in the penalty color, the sign always
 * written so the color is never the only sign. A total that runs out says so: "(12 rounds left)" for one buff,
 * "(first ends in 2 rounds)" for several. Nothing when no buff adds up to anything.
 *
 * @param array<string, array<string, mixed>> $bufflist the player's buffs
 * @return string the rows, or an empty string
 */
function resurrection_buff_totals_html($bufflist){
	$labels = array(
		'atkmod'=>"Buff attack", 'defmod'=>"Buff defense", 'dmgmod'=>"Buff damage",
		'badguyatkmod'=>"Enemy attack", 'badguydefmod'=>"Enemy defense", 'badguydmgmod'=>"Enemy damage",
		'lifetap'=>"Life drain", 'damageshield'=>"Damage shield", 'regen'=>"Regeneration",
		'minioncount'=>"Minions", 'invulnerable'=>"Invulnerable",
	);
	// Which way is good: the player's own modifiers up, the enemy's down.
	$goodbelow = array('badguyatkmod'=>true, 'badguydefmod'=>true, 'badguydmgmod'=>true);
	$html = "";
	foreach (resurrection_buff_totals($bufflist) as $total) {
		$key = $total['key'];
		$value = $total['value'];
		switch ($key) {
			case 'lifetap':
				$text = sprintf(translate_inline("%s of the damage you deal"), "`@".round($value * 100, 1)."%`0");
				break;
			case 'damageshield':
				$text = sprintf(translate_inline("%s of the damage you take"), "`@".round($value * 100, 1)."%`0");
				break;
			case 'regen':
				$text = sprintf(translate_inline("%s hitpoints a round"), ($value > 0 ? "`@+" : "`\$").$value."`0");
				break;
			case 'minioncount':
				$text = (string)$value[0];
				if ($value[2] > 0) {
					$range = $value[1] == $value[2] ? (string)$value[2] : $value[1]."-".$value[2];
					$text .= " ".sprintf(translate_inline("(%s damage a round)"), $range);
				}
				break;
			case 'invulnerable':
				$text = "`@".translate_inline("Yes")."`0";
				break;
			default:
				$good = isset($goodbelow[$key]) ? $value < 1 : $value > 1;
				$text = ($good ? "`@" : "`\$").resurrection_buff_percent($value)."`0";
		}
		if ($total['rounds'] !== null) {
			$text .= " ".sprintf(translate_inline($total['buffs'] > 1 ? "`7(first ends in %s rounds)`0" : "`7(%s rounds left)`0"), $total['rounds']);
		}
		$html .= templatereplace("statrow", array("title"=>translate_inline($labels[$key]), "value"=>$text));
	}
	return $html;
}

/**
 * The character panel for the new template (Phase 5 task 7): a header card with the race portrait, the name and
 * "Level N Race &middot; Specialty"; the hitpoints and experience bars (soulpoints and favor when dead, issue #98); the
 * stat rows (turns or torments, spirits, attack or psyche, defense or spirit, gold while alive, gems; tiles until issue
 * #94); the equipment rows; then buffs, companions and every row a module added, as label/value rows in their
 * sections. Bars and stat rows get numbers from
 * the account; the bonus, penalty and temporary-stat notes keep charstats()'s color codes.
 *
 * @param array<string, array<string, mixed>> $standard the rows as charstats() set them, before the charstats hook
 * @param string $buffs the buff list, as charstats() built it
 * @param array<int|string, string> $spirits spirit level => name, as charstats() built it
 * @param array{attack: float|int, defense: float|int} $modded attack and defense with the buffs, as charstats() worked them out
 * @return string
 */
function resurrection_charpanel($standard, $buffs, $spirits, $modded){
	global $session, $playermount, $charstat_info;
	require_once __DIR__ . '/experience.php';
	require_once __DIR__ . '/sanitize.php';
	require_once __DIR__ . '/../src/Ui/Art.php';
	$u = $session['user'];
	$alive = (bool)$u['alive'];
	$num = function ($value) { return (string)round((float)$value, 1); };
	$changed = function ($section, $label) use ($standard) { return resurrection_charpanel_changed($standard, $section, $label); };

	// The header card: portrait, name, and level, race and specialty.
	list($race, $racename) = resurrection_charpanel_race((string)($u['race'] ?? ''));
	if (($v = $changed("Vital Info", "Race")) !== null) $racename = $v;
	$level = $u['level'].check_temp_stat("level",1);
	if (($v = $changed("Vital Info", "Level")) !== null) $level = $v;
	$subtitle = sprintf(translate_inline("Level %s %s"), $level, $racename);
	$specialty = (string)($u['specialty'] ?? '');
	if ($specialty !== '') {
		$names = modulehook("specialtynames", array());
		if (is_array($names) && isset($names[$specialty]) && trim((string)$names[$specialty]) !== '') {
			$subtitle .= " &middot; ".$names[$specialty];
		}
	}
	$name = $u['name'];
	if (($v = $changed("Vital Info", "Name")) !== null) $name = $v;
	// The name as text, its color codes rendered and its HTML escaped, as every other page shows it (Phase 6 task 28:
	// 1.1.2's panel printed a name's markup as HTML; the header has always shown it as text).
	$name = resurrection_appoencode_closed((string)$name);
	$portrait = "";
	$art = \Resurrection\Ui\Art::portrait($race, trim(full_sanitize($racename)), \Resurrection\Ui\Art::isFemale($u['sex'] ?? null), !$alive, 'resurrection_race_portrait_path');
	if ($art !== null) {
		$portrait = templatereplace("statportrait", array(
			"src"=>htmlspecialchars($art['src'], ENT_QUOTES, "UTF-8"),
			"alt"=>htmlspecialchars($art['alt'], ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
			"width"=>(string)$art['width'],
			"height"=>(string)$art['height'],
		));
	}
	$str = templatereplace("statstart");
	$str .= templatereplace("statheader", array("portrait"=>$portrait, "name"=>$name."`0", "subtitle"=>$subtitle."`0"));

	// The bars: hitpoints, then experience (soulpoints and favor when dead).
	if ($alive) {
		$label = "Hitpoints";
		$current = $u['hitpoints'];
		$max = $u['maxhitpoints'];
		$note = check_temp_stat("hitpoints",1).check_temp_stat("maxhitpoints",1);
	} else {
		$label = "Soulpoints";
		$current = $u['soulpoints'];
		$max = $u['level'] * 5 + 50;
		$note = check_temp_stat("soulpoints",1);
	}
	$bar = array("kind"=>$alive ? "health" : "soul", "icon"=>resurrection_icon_html($label), "label"=>translate_inline($label),
		"current"=>$num($current), "max"=>$num($max), "percent"=>resurrection_charpanel_percent($current, $max), "note"=>$note);
	if (($v = $changed("Vital Info", $label)) !== null) { $bar['current'] = $v; unset($bar['max']); }
	$str .= resurrection_charpanel_bar($bar);

	$exp = $u['experience'];
	$expnote = check_temp_stat("experience",1);
	if (!$alive) {
		// Issue #98: experience means nothing in the Shades; a dead player works toward favor with the overlord of death.
		$str .= resurrection_charpanel_bar(resurrection_favor_bar($changed("Personal Info", "Favor")));
	} elseif ((int)$u['level'] >= 15) {
		// The level cap: no level follows, so the bar is full and says what the game says there.
		if ($alive && empty($u['seendragon'])) $caption = translate_inline("Seek Out the Green Dragon", "forest");
		else $caption = translate_inline("None in the land are mightier than you!", "train");
		$xp = array("kind"=>"experience", "icon"=>resurrection_icon_html("Experience"), "label"=>translate_inline("Experience"), "current"=>$num($exp), "percent"=>"100",
			"note"=>$expnote, "caption"=>$caption);
		if (($v = $changed("Personal Info", "Experience")) !== null) $xp['current'] = $v;
		$str .= resurrection_charpanel_bar($xp);
	} else {
		$next = exp_for_next_level((int)$u['level'], (int)$u['dragonkills']);
		$xp = array("kind"=>"experience", "icon"=>resurrection_icon_html("Experience"), "label"=>translate_inline("Experience"), "current"=>$num($exp), "max"=>$num($next),
			"percent"=>resurrection_charpanel_percent($exp, $next), "note"=>$expnote);
		if (($v = $changed("Personal Info", "Experience")) !== null) { $xp['current'] = $v; unset($xp['max']); }
		$str .= resurrection_charpanel_bar($xp);
		$str .= resurrection_levelready_html();
	}

	// The stats: a number each (spirits a word), with the bonus, penalty or temporary-stat note beside it.
	// As charstats() writes them: the stored value and the buffs' difference beside it, or the value alone.
	$modified = function ($base, $value) use ($num) {
		if ($value < $base) return array($num($base), "`\$".round($value-$base,1));
		if ($value > $base) return array($num($base), "`@+".round($value-$base,1));
		return array($num($value), "");
	};
	$stats = array();
	if ($alive) {
		$stats[] = array("Vital Info", "Turns", $num($u['turns']), check_temp_stat("turns",1));
	} else {
		$stats[] = array("Vital Info", "Torments", $num($u['gravefights']), check_temp_stat("gravefights",1));
	}
	$stats[] = array("Vital Info", "Spirits", translate_inline($spirits[(int)$u['spirits']] ?? (string)$u['spirits']), "");
	if ($alive) {
		list($value, $note) = $modified($u['attack'], $modded['attack']);
		$stats[] = array("Vital Info", "Attack", $value, $note.check_temp_stat("attack",1));
		list($value, $note) = $modified($u['defense'], $modded['defense']);
		$stats[] = array("Vital Info", "Defense", $value, $note.check_temp_stat("defense",1));
		$stats[] = array("Personal Info", "Gold", $num($u['gold']), check_temp_stat("gold",1));
	} else {
		$stats[] = array("Vital Info", "Psyche", $num(10+round(($u['level']-1)*1.5)), "");
		$stats[] = array("Vital Info", "Spirit", $num(10+round(($u['level']-1)*1.5)), "");
		// No Favor row: the favor bar in place of Experience shows it (issue #98).
	}
	$stats[] = array("Personal Info", "Gems", $num($u['gems']), check_temp_stat("gems",1));
	// Issue #94: one row a stat, as the equipment's (the same parts, so they look the same): the icon and label on the
	// left on one line, the value and its note on the right. Until then they were two columns of tiles (stattile).
	$statrows = "";
	foreach ($stats as $stat) {
		list($section, $label, $value, $note) = $stat;
		if (($v = $changed($section, $label)) !== null) { $value = $v; $note = ""; }
		$statrows .= templatereplace("equiprow", array("icon"=>resurrection_icon_html($label), "label"=>translate_inline($label), "value"=>$value."`0".$note."`0"));
	}
	$str .= templatereplace("equiprows", array("rows"=>$statrows));

	// The equipment rows, and any row a module added to Equipment Info.
	$equipment = array(array("Weapon", "Weapon", $u['weapon']), array("Armor", "Armor", $u['armor']));
	if ($u['hashorse'] && isset($playermount['mountname'])) $equipment[] = array("Creature", "Mount", $playermount['mountname']."`0");
	$rows = "";
	foreach ($equipment as $item) {
		list($row, $label, $value) = $item;
		if (($v = $changed("Equipment Info", $row)) !== null) $value = $v;
		// Maintenance task 140 (issue #216): the Mount row's icon is its category's (mount-horses for Horses).
		$icon = $row === "Creature" ? resurrection_mount_icon_html($playermount) : "";
		if ($icon === "") $icon = resurrection_icon_html($label);
		$rows .= templatereplace("equiprow", array("icon"=>$icon, "label"=>translate_inline($label), "value"=>$value."`0"));
	}
	foreach (resurrection_charpanel_extras($standard, "Equipment Info") as $label=>$value) {
		// The label translated as getcharstats() translates it; the value in the row's own color, as the weapon's is.
		// A module's row: an icon only when its label is a standard stat's.
		$rows .= templatereplace("equiprow", array("icon"=>resurrection_icon_html($label), "label"=>translate_inline("`&$label`0"), "value"=>"$value`0"));
	}
	$str .= templatereplace("equiprows", array("rows"=>$rows));

	// Buffs, companions, then the rows modules added, each section as getcharstats() renders it.
	// The headings' parts are getcharstats()'s too, so the icon goes into the title, not a part of its own.
	// Issue #28: what the active buffs add up to, as rows under the list.
	$str .= templatereplace("statbuff", array("title"=>resurrection_icon_html("Buffs").translate_inline("`0Buffs"),
		"value"=>$buffs.resurrection_buff_totals_html($session['bufflist'] ?? array())));
	$sections = array();
	if (isset($charstat_info["Companions"])) $sections["Companions"] = $charstat_info["Companions"];
	foreach ($charstat_info as $section=>$rows) {
		if ($section == "Companions" || $section == "Equipment Info") continue;
		$extras = resurrection_charpanel_extras($standard, $section);
		if (count($extras)) $sections[$section] = $extras;
	}
	foreach ($sections as $section=>$rows) {
		if (!count($rows)) continue;
		$head = templatereplace("stathead", array("title"=>resurrection_icon_html($section).translate_inline($section)));
		foreach ($rows as $label=>$value) {
			if ($label == $section) {
				$str .= templatereplace("statbuff", array("title"=>resurrection_icon_html($label).translate_inline("`0$label"), "value"=>"`^$value`0"));
			} else {
				$str .= $head.templatereplace("statrow", array("title"=>resurrection_icon_html($label).translate_inline("`&$label`0"), "value"=>"`^$value`0"));
				$head = "";
			}
		}
	}
	$str .= templatereplace("statend");
	return appoencode($str, true);
}

/**
 * Phase 6 task 20 (R8): one line under the experience bar, in the character panel and the phone header, once the
 * player's experience has reached what the next level needs: LoGD levels up only by beating your master at the
 * Warrior Training, and the full bar alone never said so. The same test as the training's own (lib/training_combat.php:
 * a challenge needs experience at least exp_for_next_level()), alive and below level 15 (the level cap, where the panel
 * already says to seek out the Green Dragon). It changes nothing in the game.
 *
 * "the Warrior Training" links to the training only where the page already lets the player go there (the village's
 * own nav, as the verify prompt links Preferences and the footer links Credits), so it never breaks forced
 * navigation; on any other page the line says the same in plain text.
 *
 * @return string the levelready part, or nothing
 */
function resurrection_levelready_html(){
	global $session;
	require_once __DIR__ . '/experience.php';
	$u = $session['user'] ?? array();
	if (empty($session['loggedin']) || empty($u['alive']) || (int)($u['level'] ?? 0) < 1 || (int)$u['level'] >= 15) return "";
	if ((float)($u['experience'] ?? 0) < (float)exp_for_next_level((int)$u['level'], (int)($u['dragonkills'] ?? 0))) return "";
	$nav = null;
	foreach (array_keys(is_array($session['allowednavs'] ?? null) ? $session['allowednavs'] : array()) as $allowed) {
		if ($allowed === 'train.php' || preg_match('/\Atrain\.php\?c=[0-9]+-[0-9]{6}\z/', (string)$allowed)) { $nav = (string)$allowed; break; }
	}
	$place = htmlspecialchars(translate_inline("the Warrior Training"), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8");
	if ($nav !== null) $place = '<a class="rz-levelready-link" href="'.htmlspecialchars($nav, ENT_QUOTES, "UTF-8").'">'.$place.'</a>';
	$text = htmlspecialchars(translate_inline("You are ready to challenge your master at %s."), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8");
	return templatereplace("levelready", array("text"=>sprintf($text, $place)));
}

/**
 * The icon beside a label of the character panel or the phone header (Phase 5 task 13), through the template's
 * labelicon part: when the label, its color codes dropped, is one of the standard stats' (Art::ICONS, the English
 * label lowercased) and its file exists. Otherwise nothing: a module's own row, or a missing file. The label stays beside it and carries the meaning, so the image has alt="" and aria-hidden.
 *
 * @param string $label the English label, before translation
 * @return string
 */
function resurrection_icon_html($label){
	require_once __DIR__ . '/sanitize.php';
	require_once __DIR__ . '/../src/Ui/Art.php';
	$name = \Resurrection\Ui\Art::iconName(full_sanitize((string)$label));
	$icon = $name === null ? null : \Resurrection\Ui\Art::icon($name);
	if ($icon === null) return "";
	// Inline before the label: without the line break that ends the part.
	return rtrim(templatereplace("labelicon", array(
		"src"=>htmlspecialchars($icon['src'], ENT_QUOTES, "UTF-8"),
		"width"=>(string)$icon['width'],
		"height"=>(string)$icon['height'],
	)), "\r\n");
}

/**
 * Issue #98: the dead player's favor bar, in place of the experience bar in the character panel and the phone header.
 * Favor (deathpower) out of the resurrection's price (resurrection_resurrection_cost(), 100 unless the realm changed it), as the graveyard's favor meter shows it (lib/favor_meter.php),
 * full past it; the label names the overlord of death ("Favor with Ramius" by default).
 *
 * @param string|null $changed a module's value for the Favor row, shown in place of "favor / price" as for the other bars
 * @return array{kind: string, icon: string, label: string, current: string, max?: string, percent: string, note: string}
 */
function resurrection_favor_bar($changed = null){
	global $session;
	require_once __DIR__ . '/favor_meter.php';
	$favor = (float)($session['user']['deathpower'] ?? 0);
	// The name without its color codes, as the graveyard's meter and the panel's other labels show it.
	require_once __DIR__ . '/sanitize.php';
	$overlord = sanitize((string)getsetting('deathoverlord', '`$Ramius'));
	$bar = array("kind"=>"favor", "icon"=>resurrection_icon_html("Favor"),
		"label"=>sprintf(translate_inline("Favor with %s"), $overlord),
		"current"=>(string)round($favor, 1), "max"=>(string)resurrection_resurrection_cost(),
		"percent"=>resurrection_charpanel_percent($favor, resurrection_resurrection_cost()), "note"=>check_temp_stat("deathpower",1));
	if ($changed !== null) { $bar['current'] = $changed; unset($bar['max']); }
	return $bar;
}

/**
 * One bar of the panel: the statbar part ("current / max") when it has a maximum, otherwise the statbarcap part (the
 * value alone, with a caption under the bar: the level cap's wording, or nothing).
 *
 * @param array{kind: string, icon: string, label: string, current: string, max?: string, percent: string, note: string, caption?: string} $bar
 */
function resurrection_charpanel_bar($bar){
	if (isset($bar['max'])) {
		unset($bar['caption']);
		return templatereplace("statbar", $bar);
	}
	return templatereplace("statbarcap", $bar + array("caption"=>""));
}

/**
 * The rows of a section that a module added in the charstats hook (charstats() did not set them), in order.
 *
 * @param array<string, array<string, mixed>> $standard the rows as charstats() set them
 * @return array<string, mixed>
 */
function resurrection_charpanel_extras($standard, $section){
	global $charstat_info;
	$extras = array();
	foreach ($charstat_info[$section] ?? array() as $label=>$value) {
		if (!isset($standard[$section]) || !array_key_exists($label, $standard[$section])) $extras[$label] = $value;
	}
	return $extras;
}
/**
 * The compact character header a phone shows in place of the wordmark (Phase 5 task 8), through the template's
 * phonehead part, or nothing (signed out). The race portrait, the name on one line,
 * "Level 7 Elf · 14 turns · 1,247 gold" (torments and favor when dead), the mail control, and two compact bars:
 * hitpoints and experience (soulpoints and favor when dead), as the character panel reads them from the account.
 */
function resurrection_phonehead_html(){
	global $session;
	require_once __DIR__ . '/experience.php';
	require_once __DIR__ . '/sanitize.php';
	require_once __DIR__ . '/../src/Ui/Art.php';
	if (empty($session['user']['loggedin']) || empty($session['loggedin'])) return "";
	$u = $session['user'];
	$alive = (bool)$u['alive'];
	$plain = function ($text) { return htmlspecialchars(trim(full_sanitize((string)$text)), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"); };
	$count = function ($value) { return number_format((float)round((float)$value)); };
	list($race, $racename) = resurrection_charpanel_race((string)($u['race'] ?? ''));
	$portrait = "";
	$art = \Resurrection\Ui\Art::portrait($race, trim(full_sanitize($racename)), \Resurrection\Ui\Art::isFemale($u['sex'] ?? null), !$alive, 'resurrection_race_portrait_path');
	if ($art !== null) {
		$portrait = templatereplace("phoneportrait", array(
			"src"=>htmlspecialchars($art['src'], ENT_QUOTES, "UTF-8"),
			"alt"=>htmlspecialchars($art['alt'], ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
			"width"=>(string)$art['width'],
			"height"=>(string)$art['height'],
		));
	}
	$parts = array(sprintf(translate_inline("Level %s %s"), (int)$u['level'], $racename));
	if ($alive) {
		$parts[] = sprintf(translate_inline("%s turns"), $count($u['turns']));
		$parts[] = sprintf(translate_inline("%s gold"), $count($u['gold']));
	} else {
		$parts[] = sprintf(translate_inline("%s torments"), $count($u['gravefights']));
		$parts[] = sprintf(translate_inline("%s favor"), $count($u['deathpower']));
	}
	$subtitle = implode(" &middot; ", array_map($plain, $parts));

	$num = function ($value) { return (string)round((float)$value, 1); };
	if ($alive) {
		$bars = array(array("health", "Hitpoints", translate_inline("HP"), $u['hitpoints'], $u['maxhitpoints']));
	} else {
		$bars = array(array("soul", "Soulpoints", translate_inline("Soul"), $u['soulpoints'], $u['level'] * 5 + 50));
	}
	if (!$alive) {
		// Issue #98: favor with the overlord of death in place of XP, as the character panel shows it.
		$favor = resurrection_favor_bar();
		$bars[] = array("favor", "Favor", $favor['label'], $u['deathpower'], resurrection_resurrection_cost());
	} elseif ((int)$u['level'] >= 15) $bars[] = array("experience", "Experience", translate_inline("XP"), $u['experience'], null);
	else $bars[] = array("experience", "Experience", translate_inline("XP"), $u['experience'], exp_for_next_level((int)$u['level'], (int)$u['dragonkills']));
	$barstr = "";
	foreach ($bars as $bar) {
		list($kind, $icon, $label, $current, $max) = $bar;
		$barstr .= templatereplace("phonebar", array(
			"kind"=>$kind,
			// The panel's icon for the bar: hitpoints and experience (soulpoints and favor when dead).
			"icon"=>resurrection_icon_html($icon),
			"label"=>$plain($label),
			// The level cap has no maximum: the experience alone over a full bar, as the panel shows it.
			"value"=>$max === null ? $num($current) : $num($current)." / ".$num($max),
			"percent"=>$max === null ? "100" : resurrection_charpanel_percent($current, $max),
		));
	}
	$barstr .= resurrection_levelready_html();
	return templatereplace("phonehead", array(
		"portrait"=>$portrait,
		"name"=>$plain($u['name']),
		"subtitle"=>$subtitle,
		"mail"=>maillink(),
		"bars"=>$barstr,
	));
}

/**
 * The phone's bottom tab bar (Phase 5 task 8), through the template's tabbar and tab parts, or nothing: on operator
 * pages, and on popups (their parts have no {tabbar}). Every tab is an anchor on this
 * page, never a link to another page, so it can never break forced navigation: Go jumps to the page's navs (only when
 * the page shows the nav column), Character to the character panel (signed in), Talk to the page's commentary (only
 * when commentary was rendered: resurrection_talk_anchor()), More to the section with MoTD, Petition for Help and,
 * where allowed, Credits.
 *
 * @param bool $navs whether the page shows its nav column
 * @return string
 */
function resurrection_tabbar_html($navs){
	global $session, $resurrection_talk;
	if (resurrection_page_kind() === \Resurrection\Ui\Art::OPERATOR) return "";
	$tabs = array();
	if ($navs) $tabs["rz-nav"] = "Go";
	if (!empty($session['loggedin']) && !empty($session['user']['loggedin'])) $tabs["rz-character"] = "Character";
	if (!empty($resurrection_talk)) $tabs["rz-talk"] = "Talk";
	$tabs["rz-more"] = "More";
	$out = "";
	foreach ($tabs as $target=>$label) {
		$out .= templatereplace("tab", array("target"=>$target,
			"label"=>htmlspecialchars(trim(full_sanitize(translate_inline($label, "common"))), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8")));
	}
	// The static script that marks the tab whose section is in view; every tab works without it.
	return templatereplace("tabbar", array("tabs"=>$out))."<script src=\"".\Resurrection\Ui\AssetUrl::versioned('assets/ui/tabs.js')."\" defer></script>";
}

/**
 * The anchor the Talk tab jumps to, printed by viewcommentary() before the page's first commentary (Phase 5 task 8):
 * once a page.
 *
 * @return string
 */
function resurrection_talk_anchor(){
	global $resurrection_talk;
	if (!empty($resurrection_talk)) return "";
	$resurrection_talk = true;
	return "<span class=\"rz-talk\" id=\"rz-talk\"></span>";
}
?>
