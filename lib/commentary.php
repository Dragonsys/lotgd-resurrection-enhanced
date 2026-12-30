<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/datetime.php");
require_once("lib/sanitize.php");
require_once("lib/http.php");

/** The reason a quick ban gives when the moderator writes none (Jim's decision of 2026-12-03, maintenance task 15). */
const RESURRECTION_QUICK_BAN_REASON = "Banned for 3 days for comments that broke the game's rules.";

/**
 * Comments a page on the moderation overview (maintenance task 15; 1.1.2 showed 100). The overview mixes every
 * section, and each comment carries its checkbox and Ban link: 25 is about two screens on a desktop and four on a
 * phone, a batch a moderator reads, checks and deletes at once; the pager reaches the rest.
 */
const RESURRECTION_MODERATION_PAGE_SIZE = 25;

$comsecs = array();
function commentarylocs() {
	global $comsecs, $session;
	if (is_array($comsecs) && count($comsecs)) return $comsecs;

	$vname = getsetting("villagename", LOCATION_FIELDS);
	$iname = getsetting("innname", LOCATION_INN);
	tlschema("commentary");
	$comsecs['village'] = sprintf_translate("%s Square", $vname);
	if ($session['user']['superuser'] & ~SU_DOESNT_GIVE_GROTTO) {
		// The staff's own section, on the Staff chat page since maintenance task 14 (1.1.2: "Grotto").
		$comsecs['superuser']=translate_inline("Staff chat");
	}
	$comsecs['shade']=translate_inline("Land of the Shades");
	$comsecs['grassyfield']=translate_inline("Grassy Field");
	$comsecs['inn']="$iname";
	$comsecs['motd']=translate_inline("MotD");
	$comsecs['veterans']=translate_inline("Veterans Club");
	$comsecs['hunterlodge']=translate_inline("Hunter's Lodge");
	$comsecs['gardens']=translate_inline("Gardens");
	$comsecs['waiting']=translate_inline("Clan Hall Waiting Area");
	if (getsetting("betaperplayer", 1) == 1 && @file_exists("pavilion.php")) {
		$comsecs['beta']=translate_inline("Pavilion");
	}
	tlschema();
	// All of the ones after this will be translated in the modules.
	$comsecs = modulehook("moderate", $comsecs);
	rawoutput(tlbutton_clear());
	return $comsecs;
}

/**
 * A comment section's name on the moderation pages (maintenance task 20). The game's own sections and each active
 * module's are named by commentarylocs() ($names); a clan hall's key (clan-N) is "Clan hall: " and the clan's name, or
 * says that the clan no longer exists; any other key (a module that is off) shows as it is. Plain text, colour codes
 * taken out of the clan's name: the caller escapes it. 1.1.2 showed a clan hall's key ("clan-3").
 * @param array<string, string> $names
 */
function resurrection_comment_section_name(string $key, array $names): string {
    if (isset($names[$key])) return (string)$names[$key];
    if (!preg_match('/\Aclan-([1-9][0-9]{0,9})\z/', $key, $match)) return $key;
    static $clans = [];
    $id = (int)$match[1];
    if (!array_key_exists($id, $clans)) {
        require_once __DIR__ . '/sanitize.php';
        $rows = db_query('SELECT clanname FROM ' . db_prefix('clans') . ' WHERE clanid=?', true, [$id]);
        $clans[$id] = count($rows) === 1 ? full_sanitize((string)$rows[0]['clanname']) : null;
    }
    return $clans[$id] === null ? sprintf_translate('Clan hall of a clan that no longer exists (clan %s)', $id) : sprintf_translate('Clan hall: %s', $clans[$id]);
}

/**
 * The page a commentary refusal goes back to (Phase 6 task 27, no dead ends): the page the comment form or moderation
 * link was on, its own address without the commentary's parameters (a GET of it only shows the page and its comments),
 * or null (the village; the Shades for the dead) when that address is not a page of the game.
 * @return array{0: string, 1: string}|null
 */
function resurrection_commentary_way(): ?array {
    global $REQUEST_URI;
    require_once 'lib/sanitize.php';
    $parts = parse_url(comscroll_sanitize((string)$REQUEST_URI));
    $page = basename((string)($parts['path'] ?? ''));
    if (!is_array($parts) || !preg_match('/\A[a-z][a-z0-9_]*\.php\z/', $page)) return null;
    parse_str((string)($parts['query'] ?? ''), $query);
    unset($query['removecomment'], $query['comment'], $query['refresh'], $query['c'], $query['comscroll']);
    // The address, which for a staff page has its staff/ folder (maintenance task 164).
    return ['Return to the page', \Resurrection\Http\PageAddress::address($page . ($query !== [] ? '?' . http_build_query($query) : ''))];
}

/** A commentary refusal in the game's frame (Phase 6 task 27): the same status and message, with the way back. */
function resurrection_commentary_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, 'Commentary', $message, resurrection_commentary_way());
}

/**
 * The commentary limit (Maintenance task 4, Jim's decision J3; lib/abuse_limits.php): a player who has posted
 * comment_post_limit comments in the last comment_post_window seconds, every section together, posts no more until the
 * oldest of them leaves the window. The comment is refused with 429 and Retry-After before anything else is done with it
 * (no module hook runs and nothing is stored), in the game's frame with the way back to the page, or on the MoTD page's
 * (resurrection_refuse_inline()); what the player typed is kept on the refusal, read-only. Moderators
 * (SU_EDIT_COMMENTS) are not limited, and a game master's /game post is the game's own comment (author 0), so it is
 * neither limited nor counted.
 */
function resurrection_commentary_limit(string $comment): void {
    global $session;
    require_once __DIR__ . '/abuse_limits.php';
    $superuser = (int)$session['user']['superuser'];
    if (str_starts_with($comment, '/game') && ($superuser & SU_IS_GAMEMASTER) === SU_IS_GAMEMASTER) return;
    $wait = resurrection_comment_wait((int)$session['user']['acctid'], $superuser);
    if ($wait === 0) return;
    resurrection_limit_retry_after($wait);
    $message = resurrection_comment_limited_message($wait);
    $kept = [['Your comment, not posted:', $comment]];
    $way = resurrection_commentary_way();
    if (resurrection_refusal_framed()) resurrection_refuse_page(429, $message, 'Commentary', $message, $way, $kept);
    // Outside forced navigation the comment came from a page that overrides it: the MoTD is the one with commentary.
    resurrection_refuse_inline(429, $message, 'Commentary', $message, $way ?? ['Return to the MoTD', 'motd.php'], $kept);
}

function addcommentary() {
	global $session, $emptypost;
    require_once 'lib/web_security.php';
    require_once 'lib/commentary_security.php';
    if (isset($_GET['removecomment'])) resurrection_commentary_refuse(405, 'Use POST for moderation.');
    if (isset($_POST['removecomment'])) {
        // The request may not come from this session's page (its CSRF check): the expired-action answer, which changes
        // nothing and goes back to the player's own last page (resurrection_refuse_action(), Phase 6 task 22).
        try { resurrection_delete_comment($session, $_SESSION, $_SERVER['REQUEST_METHOD'] ?? '', $_POST); }
        catch (DomainException|InvalidArgumentException $error) { resurrection_refuse_action(403, 'Invalid moderation request.'); }
    }
    if (!isset($_POST['insertcommentary'])) { return; }
    resurrection_require_post();
    if (!$session['loggedin']) resurrection_commentary_refuse(403, 'Sign in to comment.');
    try {
        $section = \Resurrection\Http\Input::string($_POST, 'section');
        $comment = trim(\Resurrection\Http\Input::string($_POST, 'insertcommentary'));
        $counter = \Resurrection\Http\Input::integer($_POST, 'counter');
        if (!isset($_SESSION['commentary_sections'][$section])) { throw new DomainException('Section not available.'); }
        $talkline = $_SESSION['commentary_sections'][$section]['talkline'];
        $schema = $_SESSION['commentary_sections'][$section]['schema'];
    } catch (DomainException|InvalidArgumentException $error) { resurrection_commentary_refuse(400, 'Invalid comment.'); }

	if (array_key_exists('commentcounter',$session) &&
			$session['commentcounter']==$counter) {
		if ($section || $talkline || $comment) {
			$tcom = color_sanitize($comment);
			if ($tcom == "" || $tcom == ":" || $tcom == "::" || $tcom == "/me")
				$emptypost = 1;
			else {
				resurrection_commentary_limit($comment);
				injectcommentary($section, $talkline, $comment, $schema);
			}
		}
	}
}

function injectsystemcomment($section,$comment) {
	//function lets gamemasters put in comments without a user association...be careful, it is not trackable who posted it
	if (strncmp($comment, "/game", 5) !== 0) {
		$comment = "/game" . $comment;
	}
	injectrawcomment($section,0,$comment);
}

function injectrawcomment($section, $author, $comment)
{
    if (!preg_match('/\\A[A-Za-z0-9_-]{1,20}\\z/', $section) || mb_strlen($comment, 'UTF-8') > 200) {
        throw new InvalidArgumentException('Invalid commentary section or length.');
    }
    db_query('INSERT INTO ' . db_prefix('commentary') . ' (postdate,section,author,comment) VALUES (?,?,?,?)', true,
        [date('Y-m-d H:i:s'), $section, (int)$author, $comment]);
	invalidatedatacache("comments-{$section}");
	// invalidate moderation screen also.
	invalidatedatacache("comments-or11");
}

function injectcommentary($section, $talkline, $comment, $schema=false) {
	global $session,$doublepost, $translation_namespace;
	if ($schema===false) $schema=$translation_namespace;
	// Make the comment pristine so that we match on it correctly.
	// Already raw input, including literal backslashes.
	tlschema("commentary");
	$doublepost=0;
	$emptypost = 0;
	$colorcount = 0;
	if ($comment !="") {
		$commentary = str_replace("`n","",soap($comment));
		$y = strlen($commentary);
		for ($x=0;$x<$y;$x++){
			if (substr($commentary,$x,1)=="`"){
				$colorcount++;
				if ($colorcount>=getsetting("maxcolors",10)){
					$commentary = substr($commentary,0,$x).color_sanitize(substr($commentary,$x));
					$x=$y;
				}
				$x++;
			}
		}

		$args = array('commentline'=>$commentary, 'commenttalk'=>$talkline);
		$args = modulehook("commentary", $args);
		$commentary = $args['commentline'];
		$talkline = $args['commenttalk'];
		tlschema($schema);
		$talkline = translate_inline($talkline);
		tlschema();

		$commentary = preg_replace("'([^[:space:]]{45,45})([^[:space:]])'","\\1 \\2",$commentary);
		// Bind the raw comment below.
		// do an emote if the area has a custom talkline and the user
		// isn't trying to emote already.
		if ($talkline!="says" && substr($commentary,0,1)!=":" &&
				substr($commentary,0,2)!="::" &&
				substr($commentary,0,3)!="/me" &&
				substr($commentary,0,5) != "/game") {
			$commentary = ":`3$talkline, \"`#$commentary`3\"";
		}
		if (substr($commentary,0,5)=="/game" && ($session['user']['superuser']&SU_IS_GAMEMASTER)==SU_IS_GAMEMASTER) {
			//handle game master inserts now, allow double posts
			injectsystemcomment($section,$commentary);
		} else {
			$sql = "SELECT comment,author FROM " . db_prefix("commentary") . " WHERE section=? ORDER BY commentid DESC LIMIT 1";
			$result = db_query($sql, true, [$section]);
			$row = db_fetch_assoc($result);
			db_free_result($result);
			if (!$row || $row['comment']!=$commentary ||
					$row['author']!=$session['user']['acctid']){
				injectrawcomment($section, $session['user']['acctid'],
						$commentary);
				$session['user']['laston']=date("Y-m-d H:i:s");
			} else {
				$doublepost = 1;
			}
		}
		tlschema();
	}
}

function commentdisplay($intro, $section, $message="Interject your own commentary?",$limit=10,$talkline="says",$schema=false) {
	// Let's add a hook for modules to block commentary sections
	$args = modulehook("blockcommentarea", array("section"=>$section));
	if (isset($args['block']) && ($args['block'] == "yes"))
		return;

	if ($intro) output($intro);
	viewcommentary($section, $message, $limit, $talkline, $schema);
}

function viewcommentary($section,$message="Interject your own commentary?",$limit=10,$talkline="says",$schema=false) {
 	global $session,$REQUEST_URI,$doublepost, $translation_namespace;
	global $emptypost;
    if (!is_string($section) || !preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $section)) { throw new InvalidArgumentException('Invalid commentary section.'); }
    if ($section === '__all__' && (empty($session['loggedin']) || !($session['user']['superuser'] & SU_EDIT_COMMENTS))) { throw new DomainException('Comment moderation is not authorized.'); }
    // Maintenance task 21: the overview (__all__) leaves out the clan halls' and the petitions' comments in its query, as
    // it always left them out of its list (each is on its own page), so a page of it lists its full page size and its
    // counts (new comments, the first unseen page) count only what it lists. 1.1.2 counted them and hid them.
    $sectionWhere = $section === '__all__' ? "section NOT LIKE 'clan-%' AND section NOT LIKE 'pet-%'" : 'section=?';
    $sectionParameters = $section === '__all__' ? [] : [$section];
    $limit = max(1, min(100, (int)$limit));

	rawoutput("<a name='$section'></a>");
	// Let's add a hook for modules to block commentary sections
	$args = modulehook("blockcommentarea", array("section"=>$section));
	if (isset($args['block']) && ($args['block'] == "yes"))
		return;
	// The phone tab bar's Talk tab jumps here (Phase 5 task 8).
	rawoutput(resurrection_talk_anchor());

	if ($schema === false)
		$schema=$translation_namespace;
	tlschema("commentary");

	$nobios = array("motd.php"=>true);
	if (!array_key_exists(basename($_SERVER['SCRIPT_NAME']),$nobios)) $nobios[basename($_SERVER['SCRIPT_NAME'])] = false;
	if ($nobios[basename($_SERVER['SCRIPT_NAME'])])
		$linkbios=false;
	else
		$linkbios=true;

	if ($message=="X") $linkbios=true;

	if ($doublepost) output("`\$`bDouble post?`b`0`n");
	if ($emptypost) output("`\$`bWell, they say silence is a virtue.`b`0`n");

	$clanrankcolors=array("`!","`#","`^","`&","`\$");

	// Needs to be here because scrolling through the commentary pages, entering a bio, then scrolling again forward
	// then re-entering another bio will lead to $com being smaller than 0 and this will lead to an SQL error later on.
	$com=\Resurrection\Http\Input::integer($_GET, 'comscroll');
	if ($com < 0) $com = 0;
	$cc = false;
	if (httpget("comscroll") !==false && (int)($session['lastcom'] ?? -1)==$com+1)
		$cid = (int)$session['lastcommentid'];
	else
		$cid = 0;

	$session['lastcom'] = $com;

	if ($com > 0 || $cid > 0) {
		// Find newly added comments.
		$sql = "SELECT COUNT(commentid) AS newadded FROM " .
			db_prefix("commentary") . " LEFT JOIN " .
			db_prefix("accounts") . " ON " .
			db_prefix("accounts") . ".acctid = " .
			db_prefix("commentary"). ".author WHERE $sectionWhere AND " .
			"(".db_prefix("accounts").".locked=0 or ".db_prefix('accounts').".locked is null) AND commentid > '$cid'";
		$result = db_query($sql, true, $sectionParameters);
		$row = db_fetch_assoc($result);
		$newadded = $row['newadded'];
	} else {
		$newadded = 0;
	}

	$commentbuffer = array();
	if ($cid == 0) {
		$sql = "SELECT ". db_prefix("commentary") . ".*, " .
			db_prefix("accounts").".name, " .
			db_prefix("accounts").".acctid, " .
			db_prefix("accounts").".clanrank, " .
			db_prefix("clans") .  ".clanshort FROM " .
			db_prefix("commentary") . " LEFT JOIN " .
			db_prefix("accounts") . " ON " .
			db_prefix("accounts") .  ".acctid = " .
			db_prefix("commentary"). ".author LEFT JOIN " .
			db_prefix("clans") . " ON " .
			db_prefix("clans") . ".clanid=" .
			db_prefix("accounts") .
			".clanid WHERE $sectionWhere AND " .
			"( ".db_prefix("accounts") . ".locked=0 OR ".db_prefix("accounts") .".locked is null ) ".
			"ORDER BY commentid DESC LIMIT ?,?";
		// Bound: `comscroll` is a request value. 1.1.2 pasted the page times the page size in; a page past PHP's
		// integer range became a float there and the page failed with a database error. Past the end is empty.
		$offset = $com > intdiv(PHP_INT_MAX, $limit) ? PHP_INT_MAX : $com * $limit;
		$result = db_query($sql, true, [...$sectionParameters, $offset, $limit]);
		while($row = db_fetch_assoc($result)) $commentbuffer[] = $row;
	} else {
		$sql = "SELECT " . db_prefix("commentary") . ".*, " .
			db_prefix("accounts").".name, " .
			db_prefix("accounts").".acctid, " .
			db_prefix("accounts").".clanrank, " .
			db_prefix("clans").".clanshort FROM " .
			db_prefix("commentary") . " LEFT JOIN " .
			db_prefix("accounts") . " ON " .
			db_prefix("accounts") . ".acctid = " .
			db_prefix("commentary"). ".author LEFT JOIN " .
			db_prefix("clans") . " ON " . db_prefix("clans") . ".clanid=" .
			db_prefix("accounts") .
			".clanid WHERE $sectionWhere AND " .
			"( ".db_prefix("accounts") . ".locked=0 OR ".db_prefix("accounts") .".locked is null ) ".
			"AND commentid > '$cid' " .
			"ORDER BY commentid ASC LIMIT $limit";
		$result = db_query($sql, true, $sectionParameters);
		while ($row = db_fetch_assoc($result)) $commentbuffer[] = $row;
		$commentbuffer = array_reverse($commentbuffer);
	}

	$rowcount = count($commentbuffer);
	if ($rowcount > 0)
		$session['lastcommentid'] = $commentbuffer[0]['commentid'];

	$counttoday=0;
	$sectionkeys = array();
	// Maintenance task 66 (#30): the oldest new post on the page (the list is newest first) carries the anchor the
	// village's catch-up link jumps to (lib/catch_up.php).
	$oldestnew = null;
	for ($i=0; $i < $rowcount; $i++){
		$row = $commentbuffer[$i];
		$row['comment'] = comment_sanitize($row['comment']);
		$commentids[$i] = $row['commentid'];
		if (date("Y-m-d",strtotime($row['postdate']))==date("Y-m-d")){
			if ($row['name']==$session['user']['name']) $counttoday++;
		}
		$x=0;
		$ft="";
		for ($x=0;strlen($ft)<5 && $x<strlen($row['comment']);$x++){
			if (substr($row['comment'],$x,1)=="`" && strlen($ft)==0) {
				$x++;
			}else{
				$ft.=substr($row['comment'],$x,1);
			}
		}

		$link = "bio.php?char=" . $row['acctid'] .
			"&ret=".URLEncode($_SERVER['REQUEST_URI']);

		if (substr($ft,0,2)=="::")
			$ft = substr($ft,0,2);
		elseif (substr($ft,0,1)==":")
			$ft = substr($ft,0,1);
		elseif (substr($ft,0,3)=="/me")
			$ft = substr($ft,0,3);

		$row['comment'] = holidayize($row['comment'],'comment');
		$row['name'] = holidayize($row['name'] ?? '', 'comment');
		// The author's name for the ban reason (made plain below), and for the page as text: its color codes rendered
		// and its HTML escaped, as every other page shows a name (Phase 6 task 28; 1.1.2 printed its markup as HTML).
		$rawname = $row['name'];
		if ($row['name'] !== '') $row['name'] = resurrection_appoencode_closed($row['name']);
		if ($row['clanrank']) {
			$prefix = ($row['clanshort']>""?"{$clanrankcolors[ceil($row['clanrank']/10)]}&lt;`2{$row['clanshort']}{$clanrankcolors[ceil($row['clanrank']/10)]}&gt; `&":"");
			$row['name'] = $prefix.$row['name'];
			$rawname = $prefix.$rawname;
		}
		if ($ft=="::" || $ft=="/me" || $ft==":"){
			$x = strpos($row['comment'],$ft);
			if ($x!==false){
				if ($linkbios)
					$op[$i] = str_replace("&amp;","&",HTMLEntities(substr($row['comment'],0,$x), ENT_COMPAT, getsetting("charset", "ISO-8859-1")))."`0<a href='$link'".resurrection_presentation('plain-link').">\n`&{$row['name']}`0</a>\n`& ".str_replace("&amp;","&",HTMLEntities(substr($row['comment'],$x+strlen($ft)), ENT_COMPAT, getsetting("charset", "ISO-8859-1")))."`0`n";
				else
					$op[$i] = str_replace("&amp;","&",HTMLEntities(substr($row['comment'],0,$x), ENT_COMPAT, getsetting("charset", "ISO-8859-1")))."`0`&{$row['name']}`0`& ".str_replace("&amp;","&",HTMLEntities(substr($row['comment'],$x+strlen($ft)), ENT_COMPAT, getsetting("charset", "ISO-8859-1")))."`0`n";
				$rawc[$i] = substr($row['comment'],0,$x)."`0`&{$rawname}`0`& ".substr($row['comment'],$x+strlen($ft))."`0`n";
			}
		}
		if ($ft=="/game" && !$row['name']) {
			$x = strpos($row['comment'],$ft);
			if ($x!==false){
			 $op[$i] = str_replace("&amp;","&",HTMLEntities(substr($row['comment'],0,$x), ENT_COMPAT, getsetting("charset", "ISO-8859-1")))."`0`&".str_replace("&amp;","&",HTMLEntities(substr($row['comment'],$x+strlen($ft)), ENT_COMPAT, getsetting("charset", "ISO-8859-1")))."`0`n";
			}
		}
		if (!isset($op) || !is_array($op)) $op = array();
		if (!array_key_exists($i,$op) || $op[$i] == "")  {
			if ($linkbios)
				$op[$i] = "`0<a href='$link'".resurrection_presentation('plain-link').">`&{$row['name']}`0</a>`3 says, \"`#".str_replace("&amp;","&",HTMLEntities($row['comment'], ENT_COMPAT, getsetting("charset", "ISO-8859-1")))."`3\"`0`n";
			elseif (substr($ft,0,5)=='/game' && !$row['name'])
				$op[$i] = str_replace("&amp;","&",HTMLEntities($row['comment'], ENT_COMPAT, getsetting("charset", "ISO-8859-1")));
			else
				$op[$i] = "`&{$row['name']}`3 says, \"`#".str_replace("&amp;","&",HTMLEntities($row['comment'], ENT_COMPAT, getsetting("charset", "ISO-8859-1")))."`3\"`0`n";
			$rawc[$i] = "`&{$rawname}`3 says, \"`#".$row['comment']."`3\"`0`n";
		}
		
		if (!array_key_exists('timestamp', $session['user']['prefs']))
			$session['user']['prefs']['timestamp'] = 0;
		
		$session['user']['prefs']['timeoffset'] = round((float)($session['user']['prefs']['timeoffset'] ?? 0),1);

		if ($session['user']['prefs']['timestamp']==1) {
			if (!isset($session['user']['prefs']['timeformat'])) $session['user']['prefs']['timeformat'] = "[m/d h:ia]";
			$time = strtotime($row['postdate']) + ($session['user']['prefs']['timeoffset'] * 60 * 60);
			$s=date("`7" . $session['user']['prefs']['timeformat'] . "`0 ",$time);
			$op[$i] = $s.$op[$i];
		}elseif ($session['user']['prefs']['timestamp']==2) {
			$s=reltime(strtotime($row['postdate']));
			$op[$i] = "`7($s)`0 ".$op[$i];
		}
		if ($message=="X") {
			// Maintenance task 16: the comment's section by its name (commentarylocs(): the game's own sections, and each
			// active module's through its moderate hook, such as the Dark Horse tavern's name), or its key where nothing
			// names it (a module that is off); 1.1.2 printed every key ("(darkhorse)"). A clan hall is named by its clan
			// since maintenance task 20 (resurrection_comment_section_name()). The key itself, kept beside the line, groups
			// the comments below (1.1.2 read it back out of the line).
			$sectionnames = commentarylocs();
			$sectionkeys[$i] = (string)$row['section'];
			$op[$i]="`0(".htmlspecialchars(resurrection_comment_section_name((string)$row['section'], $sectionnames), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."`0) ".$op[$i];
		}
		if ($row['postdate']>=$session['user']['recentcomments']) {
			$op[$i]="<img src='images/new.gif' alt='&gt;' width='3' height='5' align='absmiddle'> ".$op[$i];
			$oldestnew = $i;
		}
		addnav("",$link);
		$auth[$i] = $row['author'];
		// The Ban link's reason is the comment as plain text, its colour codes taken out (maintenance task 15). The ban
		// form escapes it once where it shows it; 1.1.2 escaped it twice here (HTMLEntities, then htmlentities), so the
		// form showed "&amp;" and "&lt;" in place of & and <.
		if (isset($rawc[$i])) {
			$rawc[$i] = trim(full_sanitize($rawc[$i]));
		}
	}
	$i--;
	if ($oldestnew !== null) {
		require_once __DIR__ . '/catch_up.php';
		$op[$oldestnew] = "<span id='" . resurrection_commentary_new_anchor($section) . "'></span>" . $op[$oldestnew];
	}
	$outputcomments=array();
	$sect="x";

	$moderating=false;
	if (($session['user']['superuser'] & SU_EDIT_COMMENTS) && $message=="X")
		$moderating=true;

	$del=translate_inline("Del");
	$scriptname=substr($_SERVER['SCRIPT_NAME'],strrpos($_SERVER['SCRIPT_NAME'],"/")+1);
	$pos=strpos($_SERVER['REQUEST_URI'],"?");
	$return=\Resurrection\Http\PageAddress::address($scriptname.($pos==false?"":substr($_SERVER['REQUEST_URI'],$pos)));
	$one=(strstr($return,"?")==false?"?":"&");

	for (;$i>=0;$i--){
		$out="";
		if ($moderating){
			// Each comment's checkbox and its Ban link, a named link, not bracketed text (maintenance task 15; 1.1.2
			// printed "[ x | Ban ]").
			$ban = translate_inline("Ban");
			if ($session['user']['superuser'] & SU_EDIT_USERS){
				$out.="`0<span class='rz-comment-mod'><input type='checkbox' name='comment[{$commentids[$i]}]'".resurrection_control_id("comment-{$commentids[$i]}")."> ".resurrection_label_for("comment-{$commentids[$i]}", "Select this comment")."<a class='rz-comment-ban' href='staff/user.php?op=setupban&userid=".$auth[$i]."&reason=".rawurlencode($rawc[$i])."'>".htmlspecialchars($ban, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</a></span> ";
				addnav("","staff/user.php?op=setupban&userid=$auth[$i]&reason=".rawurlencode($rawc[$i]));
			}else{
				$out.="`0<span class='rz-comment-mod'><input type='checkbox' name='comment[{$commentids[$i]}]'".resurrection_control_id("comment-{$commentids[$i]}")."> ".resurrection_label_for("comment-{$commentids[$i]}", "Select this comment")."</span> ";
			}
			$sect=$sectionkeys[$i] ?? "x";
			if (substr($sect,0,5)!="clan-" || $sect==$section){
				if (substr($sect,0,4)!="pet-"){
					$out.=$op[$i];
					if (!isset($outputcomments[$sect]) ||
							!is_array($outputcomments[$sect]))
						$outputcomments[$sect]=array();
					array_push($outputcomments[$sect],$out);
				}
			}
		}else{
			if ($session['user']['superuser'] & SU_EDIT_COMMENTS) {
                $action = htmlspecialchars($return, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $out .= '<form action="' . $action . '" method="POST"' . resurrection_presentation('inline-form-dq') . '>' . resurrection_csrf_field()
                    . '<input type="hidden" name="removecomment" value="' . (int)$commentids[$i] . '"><button class="button" type="submit">' . htmlspecialchars($del, ENT_QUOTES, 'UTF-8') . '</button></form>';
                addnav('', $return);
			}
			$out.=$op[$i];
			if (!array_key_exists($sect,$outputcomments) || !is_array($outputcomments[$sect]))
				$outputcomments[$sect]=array();
			array_push($outputcomments[$sect],$out);
		}
	}

	if ($moderating){
		$scriptname=\Resurrection\Http\PageAddress::address(substr($_SERVER['SCRIPT_NAME'],strrpos($_SERVER['SCRIPT_NAME'],"/")+1));
		addnav("","$scriptname?op=commentdelete&return=".URLEncode($_SERVER['REQUEST_URI']));
		// Maintenance task 16: in sentence case, as the button beside it (1.1.2: "Delete Checked Comments").
		$mod_Del1 = htmlentities(translate_inline("Delete checked comments"), ENT_COMPAT, getsetting("charset", "ISO-8859-1"));
		$mod_Del2 = htmlentities(translate_inline("Delete checked and ban (3 days)"), ENT_COMPAT, getsetting("charset", "ISO-8859-1"));
		// Maintenance task 20: Delete and ban asks nothing (1.1.2 asked in the browser; tasks 3 and 15 kept the question):
		// deleted comments can be restored for 180 days and the ban lifted. Maintenance task 15's default reason, the same
		// as moderate.php's own when no reason is sent, stays.
		$mod_reason = translate_inline("Reason:");
		$mod_reason_desc = htmlentities(translate_inline(RESURRECTION_QUICK_BAN_REASON), ENT_COMPAT, getsetting("charset", "ISO-8859-1"));

		output_notl("<form action='$scriptname?op=commentdelete&return=".URLEncode($_SERVER['REQUEST_URI'])."' method='POST'>",true);
		rawoutput(resurrection_csrf_field());
		output_notl("<input type='submit' class='button' value=\"$mod_Del1\">",true);
		output_notl("<input type='submit' class='button' name='delnban' value=\"$mod_Del2\">",true);
		output_notl("`n".resurrection_label_for('reason0', "Reason:", true)." <input name='reason0'".resurrection_control_id('reason0')." size='60' value=\"$mod_reason_desc\" data-rz-copy-to='reason'>",true);
	}


	//output the comments
	ksort($outputcomments);
	reset($outputcomments);
	$sections = commentarylocs();
	$needclose = 0;
	// The comments are a list (Phase 5 task 10): one item per comment, each as 1.1.2 wrote it (speaker, "says," or the
	// emote, the text, time stamp, clan tag, a moderator's Del). The moderation screen (moderate.php) uses the same list
	// since task 11: each item keeps its checkbox and Ban link, each section its heading link. 1.1.2's lines one after
	// another, kept for the 1.1.2 skins, went with them (Phase 5 task 15).

	while (list($sec,$v)=resurrection_array_next($outputcomments)){
		if ($sec!="x") {
			if($needclose) modulehook("}collapse");
			// A clan hall's heading names its clan, escaped (maintenance task 20; 1.1.2 showed "(clan-3)").
			output_notl("`n<hr><a href='staff/moderate.php?area=%s'>`b`^%s`0`b</a>`n",
				$sec, isset($sections[$sec]) ? $sections[$sec] : (str_starts_with((string)$sec, 'clan-')
					? htmlspecialchars(resurrection_comment_section_name((string)$sec, $sections), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : "($sec)"), true);
			addnav("", "staff/moderate.php?area=$sec");
			modulehook("collapse{",array("name"=>"com-".$sec));
			$needclose = 1;
		} else {
			modulehook("collapse{",array("name"=>"com-".$section));
			$needclose = 1;
		}
		reset($v);
		if (count($v)) {
			// A color the lines before left open ends before the list, so no span holds it.
			output_notl("`0");
			rawoutput("<ul class='rz-comments'>");
		}
		while (list($key,$val)=resurrection_array_next($v)){
			$args = array('commentline'=>$val);
			$args = modulehook("viewcommentary", $args);
			$val = $args['commentline'];
			// The item ends the line, so its closing line break goes; an open color ends with the item.
			rawoutput("<li class='rz-comment'>");
			output_notl(preg_replace('/`n\s*\z/', '', (string)$val)."`0", true);
			rawoutput("</li>");
		}
		if (count($v)) rawoutput("</ul>");
	}

	if ($moderating && $needclose) {
		modulehook("}collapse");
		$needclose = 0;
	}

	if ($moderating){
		output_notl("`n");
		rawoutput("<input type='submit' class='button' value=\"$mod_Del1\">");
		rawoutput("<input type='submit' class='button' name='delnban' value=\"$mod_Del2\">");
		output_notl("`n");
		resurrection_label_open('reason');
		output_notl("%s", $mod_reason);
		resurrection_label_close();
		rawoutput("<input name='reason' size='60' id='reason' value=\"$mod_reason_desc\">");
		rawoutput("</form>");
		output_notl("`n");
	}

	if ($session['user']['loggedin']) {
		$args = modulehook("insertcomment", array("section"=>$section));
		if (array_key_exists("mute",$args) && $args['mute'] &&
				!($session['user']['superuser'] & SU_EDIT_COMMENTS)) {
			output_notl("%s", $args['mutemsg']);
		} elseif ($counttoday<($limit/2) ||
				($session['user']['superuser']&~SU_DOESNT_GIVE_GROTTO)
				|| !getsetting('postinglimit',1)){
			if ($message!="X"){
				$message="`n`@$message`n";
				// The message labels the comment input talkform() prints next (Phase 5 task 9); the color is closed
				// first, so the label never straddles a color span.
				output_notl("`0");
				rawoutput("<label for='inputinsertcommentary'>");
				output($message);
				output_notl("`0");
				rawoutput("</label>");
				talkform($section,$talkline,$limit,$schema);
			}
		}else{
			$message="`n`@$message`n";
			output($message);
			output("Sorry, you've exhausted your posts in this section for now.`0`n");
		}
	}

	$jump = false;
	if (!isset($session['user']['prefs']['nojump']) || $session['user']['prefs']['nojump'] == false) {
		$jump = true;
	}

	$firstu = translate_inline("&lt;&lt; First Unseen");
	$prev = translate_inline("&lt; Previous");
	$ref = translate_inline("Refresh");
	$next = translate_inline("Next &gt;");
	$lastu = translate_inline("Last Page &gt;&gt;");
	// The pager is a row of 44px secondary buttons, the same links, keys and targets (Phase 5 task 10):
	// resurrection_comment_pager() collects them. 1.1.2's line of links, kept for the 1.1.2 skins, went with them.
	$pager = array();
	if ($rowcount>=$limit || $cid>0){
		$sql = "SELECT count(commentid) AS c FROM " . db_prefix("commentary") . " WHERE $sectionWhere AND postdate > ?";
		$r = db_query($sql, true, [...$sectionParameters, $session['user']['recentcomments'] ?? '1970-01-01 00:00:00']);
		$val = db_fetch_assoc($r);
		$val = round($val['c'] / $limit + 0.5,0) - 1;
		if ($val>0){
			$first = \Resurrection\Http\PageAddress::address(comscroll_sanitize($REQUEST_URI))."&comscroll=".($val);
			$first = str_replace("?&","?",$first);
			if (!strpos($first,"?")) $first = str_replace("&","?",$first);
			$first .= "&refresh=1";
			if ($jump) {
				$first .= "#$section";
			}
			$pager[] = array($firstu, $first);
			addnav("",$first);
		}else{
			$pager[] = array($firstu, null);
		}
		$req = \Resurrection\Http\PageAddress::address(comscroll_sanitize($REQUEST_URI))."&comscroll=".($com+1);
		$req = str_replace("?&","?",$req);
		if (!strpos($req,"?")) $req = str_replace("&","?",$req);
		$req .= "&refresh=1";
		if ($jump) {
			$req .= "#$section";
		}
		$pager[] = array($prev, $req);
		addnav("",$req);
	}else{
		$pager[] = array($firstu, null); $pager[] = array($prev, null);
	}
	$last = appendlink(\Resurrection\Http\PageAddress::address(comscroll_sanitize($REQUEST_URI)),"refresh=1");

	// Okay.. we have some smart-ass (or stupidass, you guess) players
	// who think that the auto-reload firefox plugin is a good way to
	// avoid our timeouts.  Won't they be surprised when I take that little
	// hack away.
	$last = appendcount($last);

	$last = str_replace("?&","?",$last);
	if ($jump) {
		$last .= "#$section";
	}
	//if (!strpos($last,"?")) $last = str_replace("&","?",$last);
	//debug($last);
	$pager[] = array($ref, $last);
	addnav("",$last);
	if ($com>0 || ($cid > 0 && $newadded > $limit)){
		$req = \Resurrection\Http\PageAddress::address(comscroll_sanitize($REQUEST_URI))."&comscroll=".($com-1);
		$req = str_replace("?&","?",$req);
		if (!strpos($req,"?")) $req = str_replace("&","?",$req);
		$req .= "&refresh=1";
		if ($jump) {
			$req .= "#$section";
		}
		$pager[] = array($next, $req); $pager[] = array($lastu, $last);
		addnav("",$req);
	}else{
		$pager[] = array($next, null); $pager[] = array($lastu, null);
	}
	rawoutput(resurrection_comment_pager($pager));
	if (!$cc) db_free_result($result);
	tlschema();
	if ($needclose) modulehook("}collapse");
}

/**
 * The commentary's pager (Phase 5 task 10): First Unseen, Previous, Refresh, Next and Last
 * Page as a row of 44px secondary buttons, each the link 1.1.2 printed; a page that does not exist is the same label,
 * not a link, marked unavailable.
 *
 * @param list<array{0: string, 1: string|null}> $items label (already translated, HTML) and link, or null
 */
function resurrection_comment_pager($items){
	$out = "<nav class='rz-pager' aria-label=\"".htmlspecialchars(translate_inline("Comment pages"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."\">";
	foreach ($items as $item) {
		list($label, $link) = $item;
		if ($link === null) $out .= "<span class='button rz-pager-off' aria-disabled='true'>$label</span>";
		else $out .= "<a class='button' href=\"$link\">$label</a>";
	}
	return $out."</nav>";
}

function talkform($section,$talkline,$limit=10,$schema=false){
	require_once("lib/forms.php");
	global $REQUEST_URI,$session,$translation_namespace;
	if ($schema===false) $schema=$translation_namespace;
	tlschema("commentary");

	$jump = false;
	if (isset($session['user']['prefs']['nojump']) && $session['user']['prefs']['nojump'] == true) {
		$jump = true;
	}

	$counttoday=0;
	if (substr($section,0,5)!="clan-"){
		$sql = "SELECT author FROM " . db_prefix("commentary") . " WHERE section=? AND postdate>? ORDER BY commentid DESC LIMIT " . max(1, min(100, (int)$limit)) . "";
		$result = db_query($sql, true, [$section, date("Y-m-d 00:00:00")]);
		while ($row=db_fetch_assoc($result)){
			if ($row['author']==$session['user']['acctid']) $counttoday++;
		}
		if (round($limit/2,0)-$counttoday <= 0 && getsetting('postinglimit',1)){
			if ($session['user']['superuser']&~SU_DOESNT_GIVE_GROTTO){
				output("`n`)(You'd be out of posts if you weren't a superuser or moderator.)`n");
			}else{
				output("`n`)(You are out of posts for the time being.  Once some of your existing posts have moved out of the comment area, you'll be allowed to post again.)`n");
				return false;
			}
		}
	}
	if (translate_inline($talkline,$schema)!="says")
		$tll = strlen(translate_inline($talkline,$schema))+11;
		else $tll=0;
	$req = \Resurrection\Http\PageAddress::address(comscroll_sanitize($REQUEST_URI))."&comment=1";
	$req = str_replace("?&","?",$req);
	if (!strpos($req,"?")) $req = str_replace("&","?",$req);
	if ($jump) {
		$req .= "#$section";
	}
	addnav("",$req);
	// The form is laid out as its label, then the input and Add in a row (Phase 5 task 10).
	output_notl("<form action=\"$req\" method='POST' autocomplete='false' class='rz-talkform'>",true);
    rawoutput(resurrection_csrf_field());
    $_SESSION['commentary_sections'][$section] = ['talkline' => $talkline, 'schema' => $schema];
	previewfield("insertcommentary", $session['user']['name'], $talkline, true, array("size"=>"40", "maxlength"=>200-$tll));
	// A clan's custom say line is player text; the hidden field is informational (the session holds the talk line).
	rawoutput("<input type='hidden' name='talkline' value='".htmlspecialchars((string)$talkline, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."'>");
	rawoutput("<input type='hidden' name='schema' value='$schema'>");
	rawoutput("<input type='hidden' name='counter' value='{$session['counter']}'>");
	$session['commentcounter'] = $session['counter'];
	if ($section=="X"){
		$vname = getsetting("villagename", LOCATION_FIELDS);
		$iname = getsetting("innname", LOCATION_INN);
		$sections = commentarylocs();
		reset ($sections);
		rawoutput(resurrection_label_for('commentary-section', "Section:", true));
		output_notl("<select name='section'".resurrection_control_id('commentary-section').">",true);
		while (list($key,$val)=resurrection_array_next($sections)){
            $_SESSION['commentary_sections'][$key] = ['talkline' => $talkline, 'schema' => $schema];
			output_notl("<option value='$key'>$val</option>",true);
		}
		output_notl("</select>",true);
	}else{
		output_notl("<input type='hidden' name='section' value='$section'>",true);
	}
	$add = htmlentities(translate_inline("Add"), ENT_QUOTES, getsetting("charset", "ISO-8859-1"));
	output_notl("<input type='submit' class='".resurrection_button_class(true)."' value='$add'>`n",true);
	if (round($limit/2,0)-$counttoday < 3 && getsetting('postinglimit',1)){
		output("`)(You have %s posts left today)`n`0",(round($limit/2,0)-$counttoday));
	}
	rawoutput("<div id='previewtext'></div></form>");
	tlschema();
}
?>
