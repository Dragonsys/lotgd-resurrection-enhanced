<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Catch-up links (maintenance task 66, issue #30): straight to the oldest new message and to the oldest new post.
 *
 * Nothing here marks anything read. Opening a message marks that one message read (lib/mail/case_read.php, as before,
 * with its Mark Unread button); a post is "new" while it was posted at or after the player's recentcomments mark, which
 * moves only at a new day (lib/newday_daily_outcomes.php), so jumping to the posts changes nothing.
 */

/**
 * The player's oldest new (unread) message, other than $except, or 0 when there is none.
 *
 * @param int $acctid the player
 * @param int $except a message to leave out (the one being read), or 0
 * @return int
 */
function resurrection_mail_oldest_unread(int $acctid, int $except = 0): int {
	$result = db_query("SELECT messageid FROM " . db_prefix("mail") . " WHERE msgto=? AND seen=0 AND messageid<>? ORDER BY sent ASC, messageid ASC LIMIT 1",
		true, [$acctid, $except]);
	$row = db_fetch_assoc($result);
	return $row ? (int)$row['messageid'] : 0;
}

/**
 * How many posts in a commentary section are new to the player: posted at or after their recentcomments mark, by a
 * player whose account is not locked (the posts viewcommentary() lists and marks new).
 *
 * @param string $section the commentary section
 * @return int
 */
function resurrection_commentary_new_count(string $section): int {
	global $session;
	$result = db_query("SELECT COUNT(c.commentid) AS c FROM " . db_prefix("commentary") . " AS c LEFT JOIN " . db_prefix("accounts") . " AS a ON a.acctid=c.author"
		. " WHERE c.section=? AND (a.locked=0 OR a.locked IS NULL) AND c.postdate>=?",
		true, [$section, $session['user']['recentcomments'] ?? '1970-01-01 00:00:00']);
	$row = db_fetch_assoc($result);
	return (int)($row['c'] ?? 0);
}

/**
 * The page of a section's commentary (its comscroll, newest page 0) that holds the oldest of $new new posts.
 *
 * @param int $new how many posts are new
 * @param int $limit posts a page
 * @return int
 */
function resurrection_commentary_new_page(int $new, int $limit): int {
	return $new > 0 ? intdiv($new - 1, max(1, $limit)) : 0;
}

/**
 * The anchor viewcommentary() puts on the oldest new post it shows in a section.
 *
 * @param string $section the commentary section
 * @return string
 */
function resurrection_commentary_new_anchor(string $section): string {
	return "rz-new-" . preg_replace('/[^A-Za-z0-9_-]/', '', $section);
}

/**
 * The village's catch-up box: a line for the new mail (opening the oldest new message in the mail popup) and a line for
 * the new posts in the village's talk (opening the page that holds the oldest one, scrolled to it). Empty while neither
 * has anything new.
 *
 * @param string $page the village's page (village.php)
 * @param string $section the village's commentary section
 * @param int $limit the posts a page of its commentary shows
 * @return string
 */
function resurrection_catch_up(string $page, string $section, int $limit): string {
	global $session;
	$lines = [];
	$text = fn (string $s) => htmlspecialchars(full_sanitize($s), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$newmail = maillink_counts()['new'];
	$first = $newmail > 0 ? resurrection_mail_oldest_unread((int)$session['user']['acctid']) : 0;
	if ($first > 0) {
		$says = $newmail == 1 ? translate_inline("You have 1 new message.") : sprintf(translate_inline("You have %s new messages."), $newmail);
		$lines[] = $text($says) . " <a href='mail.php?op=read&id=$first' target='_blank' rel='noopener' class='rz-catchup-link'"
			. resurrection_popup_attributes("550x300", true) . ">" . $text(translate_inline("Read the oldest new one")) . "</a>";
	}
	$blocked = modulehook("blockcommentarea", ["section" => $section]);
	$newposts = (isset($blocked['block']) && $blocked['block'] == "yes") ? 0 : resurrection_commentary_new_count($section);
	if ($newposts > 0) {
		$scroll = resurrection_commentary_new_page($newposts, $limit);
		$link = $page . ($scroll > 0 ? "?comscroll=$scroll&refresh=1" : "?refresh=1") . "#" . resurrection_commentary_new_anchor($section);
		addnav("", $link);
		$says = $newposts == 1 ? translate_inline("1 new post here.") : sprintf(translate_inline("%s new posts here."), $newposts);
		$lines[] = $text($says) . " <a href='" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . "' class='rz-catchup-link'>"
			. $text(translate_inline("Jump to the oldest new one")) . "</a>";
	}
	if (!$lines) return "";
	return "<ul class='rz-catchup' aria-label='" . $text(translate_inline("New for you")) . "'><li>" . implode("</li><li>", $lines) . "</li></ul>";
}
