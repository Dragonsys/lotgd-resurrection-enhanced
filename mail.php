<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
// Maintenance task 99 (issue #97): Ye Olde Mail is a page of the game, not a pop-up window. Like privacy.php, it runs
// outside forced navigation, keeps no kept page, leaves the navigation of the page the player came from as it was, and
// ends with its way back (lib/inline_pages.php).
define("OVERRIDE_FORCED_NAV",true);
define("RESURRECTION_NO_KEPT_PAGE",true);
define("RESURRECTION_KEEP_GAME_NAVS",true);
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/inline_pages.php");

tlschema("mail");

require_once 'lib/player_mail.php';
if (empty($session['loggedin']) || empty($session['user']['acctid'])) {
    http_response_code(403); exit('Mail requires authentication.');
}
$op = httpget('op');
$id = (int)httpget('id');
try {
    if (in_array($op, ['address','write','send'], true)) resurrection_mail_transport($op);
    if ($op === 'write') $mailDraft = resurrection_mail_draft();
    if ($op === 'send') require 'lib/mail/case_send.php';
} catch (ResurrectionMailLimited $error) {
    // The mail limit (Maintenance task 4): 429 in the game's frame, with what the player wrote and the way back to the
    // inbox. Nothing was sent.
    require_once 'lib/web_security.php';
    resurrection_limit_retry_after($error->wait);
    $message = resurrection_mail_limited_message($error->wait);
    resurrection_refuse_inline(429, $message, 'Ye Olde Poste Office', $message, ['Return to the Inbox', 'mail.php'],
        [['Subject, not sent:', $error->subject], ['Message, not sent:', $error->body]]);
} catch (InvalidArgumentException $error) {
    http_response_code(400); exit('Invalid mail request.');
} catch (DomainException $error) {
    http_response_code(409); exit('Mail unavailable or form expired. Nothing was sent.');
} catch (Throwable $error) {
    \Resurrection\Http\FailureLog::record($error); http_response_code(500); exit('Mail could not be sent. Nothing was changed.');
}

if (in_array($op, ['del', 'process', 'unread'], true)) {
    require_once 'lib/mail_security.php';
    try {
        resurrection_mutate_mailbox($session, $_SESSION, $_SERVER['REQUEST_METHOD'] ?? '', $_POST, $op);
    } catch (DomainException $error) {
        http_response_code(403); exit('Invalid mailbox submission.');
    } catch (InvalidArgumentException $error) {
        http_response_code(400); exit('Invalid message selection.');
    }
    header('Location: mail.php', true, 303);
    exit();
}

page_header("Ye Olde Poste Office");
$inbox = translate_inline("Inbox");
$write = translate_inline("Write");

// Build the initial args array
$args = array();
array_push($args, array("mail.php", $inbox));
array_push($args, array("mail.php?op=address",$write));
// to use this hook,
// just call array_push($args, array("pagename", "functionname"));,
// where "pagename" is the name of the page to forward the user to,
// and "functionname" is the name of the mail function to add
$mailfunctions = modulehook("mailfunctions", $args);

// Phase 5 task 11: Inbox and Write (and any module's mail function) as tabs, real links; the current one aria-selected.
// Reading a message belongs to the Inbox, writing to Write. (1.1.2's table of links was kept for the 1.1.2 skins until
// Phase 5 task 15.)
$currentmailpage = in_array($op, ['address', 'write'], true) ? 'mail.php?op=address' : 'mail.php';
rawoutput("<nav class='rz-mailtabs' aria-label='" . htmlspecialchars(translate_inline("Mail"), ENT_QUOTES, 'UTF-8') . "'><ul role='tablist'>");
foreach ($mailfunctions as $mailfunction) {
	if (!is_array($mailfunction) || count($mailfunction) != 2) continue;
	$selected = $mailfunction[0] === $currentmailpage ? 'true' : 'false';
	rawoutput("<li role='presentation'><a href='{$mailfunction[0]}' class='button rz-tab-button' role='tab' aria-selected='$selected'>{$mailfunction[1]}</a></li>");
}
rawoutput("</ul></nav>");


if (!empty($mailSent)) output('Your message was sent!`n');
switch ($op) {
case "read":
	require("lib/mail/case_read.php");
	break;
case "address":
	require("lib/mail/case_address.php");
	break;
case "write":
	require("lib/mail/case_write.php");
	break;
default:
	require("lib/mail/case_default.php");
	break;
}
resurrection_way_back_navs();
page_footer();
?>