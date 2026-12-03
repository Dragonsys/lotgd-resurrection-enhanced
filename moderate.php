<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/CommentSnapshot.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/commentary.php");
require_once("lib/sanitize.php");
require_once("lib/http.php");

tlschema("moderate");

addcommentary();

check_su_access(SU_EDIT_COMMENTS);

require_once("lib/superusernav.php");
superusernav();

addnav("Other");
addnav("Commentary Overview","moderate.php");

addnav("B?Player Bios","bios.php");
if ($session['user']['superuser'] & SU_AUDIT_MODERATION){
	addnav("Audit Moderation","moderate.php?op=audit");
}
addnav("Review by Moderator");
addnav("Commentary");
addnav("Sections");
addnav("Modules");
addnav("Clan Halls");

$op = httpget("op");
if ($op=="commentdelete"){
    resurrection_require_post();
    try {
        $ids = resurrection_comment_ids($_POST['comment'] ?? []);
        $reason = null;
        if (!empty($_POST['delnban'])) {
            check_su_access(SU_EDIT_USERS);
            // Maintenance task 15: Jim's default reason (2026-12-03), the same as the form's (lib/commentary.php).
            $reason = \Resurrection\Http\Input::string($_POST, 'reason', RESURRECTION_QUICK_BAN_REASON);
            if (strlen($reason) > 255) { throw new InvalidArgumentException('Invalid reason.'); }
        }
        resurrection_moderate_comments($session, $ids, $reason);
    } catch (InvalidArgumentException | DomainException $error) { http_response_code(400); exit('Invalid moderation request.'); }
    redirect('moderate.php');
}

// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header($op=="audit" ? "Moderation audit" : "Moderation");


if ($op==""){
	$area = \Resurrection\Http\Input::string($_GET, 'area');
    if ($area !== '' && !preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $area)) { http_response_code(400); exit('Invalid section.'); }
	$link = "moderate.php" . ($area ? "?area=$area" : "");
	$refresh = translate_inline("Refresh");
	rawoutput("<form action='$link' method='POST'>");
	rawoutput("<input type='submit' class='button' value='$refresh'>");
	rawoutput("</form>");
	addnav("", "$link");
	// The talk form's box has no label text here; it is named for screen readers (Phase 5 task 11).
	$talklabel = resurrection_label_for('inputinsertcommentary', "Comment");
	if ($area==""){
		// Maintenance task 15: moderation first, then the form to post as staff, and the comments a page at a time.
		commentdisplay("", "__all__","X",RESURRECTION_MODERATION_PAGE_SIZE);
		rawoutput("<h3 class='rz-moderate-post'>" . htmlspecialchars(translate_inline("Post as staff"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</h3>");
		rawoutput($talklabel);
		talkform("X","says");
	}else{
		commentdisplay("", $area,"X",100);
		rawoutput($talklabel);
		talkform($area,"says");
	}
}elseif ($op=="audit"){
	check_su_access(SU_AUDIT_MODERATION);
	$subop = httpget("subop");
    if ($subop=="undelete") {
        resurrection_require_post();
        try {
            foreach (resurrection_comment_ids($_POST['mod'] ?? []) as $id) {
                resurrection_restore_comment($session, $_SESSION, 'POST', ['modid' => (string)$id, 'csrf_token' => $_POST['csrf_token']]);
            }
        } catch (InvalidArgumentException | DomainException $error) { http_response_code(400); exit('Invalid moderation request.'); }
    }

	$sql = "SELECT DISTINCT acctid, name FROM ".db_prefix("accounts").
		" INNER JOIN ".db_prefix("moderatedcomments").
		" ON acctid=moderator ORDER BY name";
	$result = db_query($sql);
	addnav("Commentary");
	addnav("Sections");
	addnav("Modules");
	addnav("Clan Halls");
	addnav("Review by Moderator");
	tlschema("notranslate");
	while ($row = db_fetch_assoc($result)){
		addnav(" ?".$row['name'],"moderate.php?op=audit&moderator={$row['acctid']}");
	}
	tlschema();
	addnav("Commentary");
	output("`c`bComment Auditing`b`c");
	// Maintenance task 15: a table with header cells and a caption ("Ops" named for what its checkbox does).
	require_once("lib/admin_table.php");
	$ops = translate_inline("Restore");
	$mod = translate_inline("Moderator");
	$when = translate_inline("When");
	$com = translate_inline("Comment");
	$unmod = translate_inline("Unmoderate");
	rawoutput("<form action='moderate.php?op=audit&subop=undelete' method='POST'>" . resurrection_csrf_field());
	addnav("","moderate.php?op=audit&subop=undelete");
	rawoutput(resurrection_admin_table_open(translate_inline("Deleted comments, latest first (the last 75)"), [$ops, $mod, $when, $com]));
	$limit = "75";
	$where = "1=1 ";
	$moderator = \Resurrection\Http\Input::integer($_GET, 'moderator');
	if ($moderator > 0) $where.='AND moderator=? ';
	$sql = "SELECT name, ".db_prefix("moderatedcomments").
		".* FROM ".db_prefix("moderatedcomments")." LEFT JOIN ".
		db_prefix("accounts").
		" ON acctid=moderator WHERE $where ORDER BY moddate DESC LIMIT $limit";
	$result = db_query($sql, true, $moderator > 0 ? [$moderator] : []);
	$i=0;
	$clanrankcolors=array("`!","`#","`^","`&");
	while ($row = db_fetch_assoc($result)){
		$i++;
		rawoutput(resurrection_admin_row($i));
		// A snapshot that fails its schema is listed without its comment and cannot be restored.
		try { $comment = \Resurrection\Security\CommentSnapshot::read($row['comment']); }
		catch (DomainException $error) { $comment = null; }
		rawoutput(resurrection_admin_cell($ops).($comment === null ? "" : "<input type='checkbox' name='mod[{$row['modid']}]'".resurrection_control_id("mod-{$row['modid']}")." value='1'>".resurrection_label_for("mod-{$row['modid']}", "Select this comment"))."</td>");
		rawoutput(resurrection_admin_cell($mod));
		output_notl("%s", $row['name']);
		rawoutput("</td>");
		rawoutput(resurrection_admin_cell($when));
		output_notl("%s", $row['moddate']);
		rawoutput("</td>");
		rawoutput(resurrection_admin_cell($com));
		if ($comment !== null) {
		output_notl("`0(%s)", $comment['section']);

		// PHP 5 showed nothing for the founder's rank (31), which has no colour here.
		if (($comment['clanrank'] ?? 0)>0)
			output_notl("%s<%s%s>`0", $clanrankcolors[ceil($comment['clanrank']/10)] ?? '',
					$comment['clanshort'] ?? '',
					$clanrankcolors[ceil($comment['clanrank']/10)] ?? '');
		output_notl("%s", $comment['name'] ?? 'Unknown');
		output_notl("-");
		output_notl("%s", comment_sanitize($comment['comment']));
		}
		rawoutput("</td>");
		rawoutput("</tr>");
	}
	if ($i === 0) rawoutput(resurrection_admin_row(0) . "<td colspan='4' class='rz-admin-empty'>" . resurrection_admin_text(translate_inline("No deleted comments.")) . "</td></tr>");
	rawoutput(resurrection_admin_table_close());
	rawoutput("<input type='submit' class='button' value='$unmod'>");
	rawoutput("</form>");
}


addnav("Sections");
tlschema("commentary");
$vname = getsetting("villagename", LOCATION_FIELDS);
addnav(array("%s Square", $vname), "moderate.php?area=village");

if ($session['user']['superuser'] & ~SU_DOESNT_GIVE_GROTTO) {
	// Maintenance task 15: named as the page it is on (1.1.2: "Grotto"), with the Grotto link's key, R (in capitals: the
	// name lacks the letter, and the badge shows the key), so every key in this section stays as it was.
	addnav("R?Staff chat","moderate.php?area=superuser");
}

addnav("Land of the Shades","moderate.php?area=shade");
addnav("Grassy Field","moderate.php?area=grassyfield");

$iname = getsetting("innname", LOCATION_INN);
// the inn name is a proper name and shouldn't be translated.
tlschema("notranslate");
addnav($iname,"moderate.php?area=inn");
tlschema();

addnav("MotD","moderate.php?area=motd");
addnav("Veterans Club","moderate.php?area=veterans");
addnav("Hunter's Lodge","moderate.php?area=hunterlodge");
addnav("Gardens","moderate.php?area=gardens");
addnav("Clan Hall Waiting Area","moderate.php?area=waiting");

if (getsetting("betaperplayer", 1) == 1 && @file_exists("pavilion.php")) {
	addnav("Beta Pavilion","moderate.php?area=beta");
}
tlschema();

if ($session['user']['superuser'] & SU_MODERATE_CLANS){
	addnav("Clan Halls");
	$sql = "SELECT clanid,clanname,clanshort FROM " . db_prefix("clans") . " ORDER BY clanid";
	$result = db_query($sql);
	// these are proper names and shouldn't be translated.
	tlschema("notranslate");
	while ($row=db_fetch_assoc($result)){
		addnav(array("<%s> %s", $row['clanshort'], $row['clanname']),
				"moderate.php?area=clan-{$row['clanid']}");
	}
	tlschema();
} elseif ($session['user']['superuser'] & SU_EDIT_COMMENTS &&
		getsetting("officermoderate", 0)) {
	// the CLAN_OFFICER requirement was chosen so that moderators couldn't
	// just get accepted as a member to any random clan and then proceed to
	// wreak havoc.
	// although this isn't really a big deal on most servers, the choice was
	// made so that staff won't have to have another issue to take into
	// consideration when choosing moderators.  the issue is moot in most
	// cases, as players that are trusted with moderator powers are also
	// often trusted with at least the rank of officer in their respective
	// clans.
	if (($session['user']['clanid'] != 0) &&
			($session['user']['clanrank'] >= CLAN_OFFICER)) {
		addnav("Clan Halls");
		$sql = "SELECT clanid,clanname,clanshort FROM " . db_prefix("clans") . " WHERE clanid='" . $session['user']['clanid'] . "'";
		$result = db_query($sql);
		// these are proper names and shouldn't be translated.
		tlschema("notranslate");
		if ($row=db_fetch_assoc($result)){
			addnav(array("<%s> %s", $row['clanshort'], $row['clanname']),
					"moderate.php?area=clan-{$row['clanid']}");
		} else {
			debug ("There was an error while trying to access your clan.");
		}
		tlschema();
	}
}
addnav("Modules");
$mods = array();
$mods = modulehook("moderate", $mods);
reset($mods);

// These are already translated in the module.
tlschema("notranslate");
foreach ($mods as $area=>$name) {
	addnav($name, "moderate.php?area=$area");
}
tlschema();

page_footer();
?>