<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/ScalarState.php';
require_once __DIR__ . '/../src/Security/PreferenceState.php';
require_once __DIR__ . '/../src/Security/MailContent.php';
require_once __DIR__ . '/../src/Security/GameMasterMailSender.php';
require_once __DIR__ . '/../src/Mail/MailTransport.php';
require_once 'lib/is_email.php';
require_once 'lib/sanitize.php';

/** Trusted internal API. Routes must establish actor/recipient authority before calling.
 * Missing recipients return false without inserting or notifying. Other invalid inputs reject.
 * A caller-owned transaction MUST supply the explicit post-commit notification queue.
 */
function systemmail($to, $subject, $body, $from=0, $noemail=false) {
    global $session, $dbinfo;
    $to = \Resurrection\Security\MailContent::id($to);
    $gm = $from instanceof \Resurrection\Security\GameMasterMailSender;
    $sender = $gm ? $from->actor : \Resurrection\Security\MailContent::id($from, true);
    $connection = $dbinfo['connection'];
    $ownTransaction = !$connection->inTransaction();
    if (!$ownTransaction && !isset($GLOBALS['mail_notifications'])) throw new LogicException('Mail requires post-commit notification ownership.');
    if ($ownTransaction) $connection->beginTransaction();
    try {
        $ids = array_unique(array_filter([$to, $sender])); sort($ids, SORT_NUMERIC);
        $accounts = [];
        foreach ($ids as $id) {
            $rows = db_query('SELECT acctid,login,name,superuser,locked,prefs,emailaddress,emailverified FROM '.db_prefix('accounts').' WHERE acctid=? FOR UPDATE', true, [$id]);
            if (count($rows) === 1) $accounts[$id] = $rows[0];
        }
        if (!isset($accounts[$to])) {
            if ($ownTransaction) $connection->rollBack();
            return false;
        }
        if ($sender > 0 && !isset($accounts[$sender])) throw new DomainException('Mail sender no longer exists.');
        if ($gm) {
            $from = \Resurrection\Security\GameMasterMailSender::resolve($accounts[$sender], $from->label)->label;
        } else { $from = $sender; }
        $row = $accounts[$to];
        // A recipient whose stored preferences are not valid rejects the mail; nothing is inserted.
        $prefs = \Resurrection\Security\PreferenceState::read($row['prefs']);
        $serialized = 0;
        if ($sender === 0) {
            if (is_array($subject)) { $subject = serialize(\Resurrection\Security\MailContent::translated($subject)); $serialized |= 1; }
            if (is_array($body)) { $body = serialize(\Resurrection\Security\MailContent::translated($body)); $serialized |= 2; }
            $subject = \Resurrection\Security\MailContent::text($subject);
            $body = \Resurrection\Security\MailContent::text($body);
        } else {
            $subject = \Resurrection\Security\MailContent::subject($subject);
            $body = \Resurrection\Security\MailContent::text($body);
            if (empty($prefs['dirtyemail'])) { $subject = soap($subject, false, 'mail'); $body = soap($body, false, 'mail'); }
        }
        if (mb_strlen($subject, 'UTF-8') > 255 || strlen($body) > 65535) throw new DomainException('Mail exceeds storage capacity.');
        db_query('INSERT INTO '.db_prefix('mail').' (msgfrom,msgto,subject,body,sent,originator) VALUES (?,?,?,?,?,?)', true,
            [(string)$from,$to,$subject,$body,date('Y-m-d H:i:s'),(int)($session['user']['acctid'] ?? 0)]);
        $notification = [$to,$subject,$body,$from,$noemail,$row,$serialized,$prefs];
        if ($ownTransaction) $connection->commit();
        else $GLOBALS['mail_notifications'][] = $notification;
    } catch (Throwable $error) {
        if ($ownTransaction && $connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
    invalidatedatacache('mail-'.$to);
    if ($ownTransaction) resurrection_systemmail_notification(...$notification);
    return true;
}

/**
 * The sender name every mail the game sends carries beside its From address (maintenance task 19), which the fresh install
 * and upgrade step 0010 store as Game Settings' mailfromname. A game with no row sends this name too.
 */
const RESURRECTION_MAIL_FROM_NAME = 'Legend of the Green Dragon';

/**
 * The sender name for the From header: Game Settings' mailfromname as stored, read without storing a default (as
 * getsetting() would), or RESURRECTION_MAIL_FROM_NAME when no row is stored. '' sends the bare address, as 1.1.2 did.
 */
function resurrection_mail_from_name(): string {
    global $settings;
    if (!is_array($settings)) loadsettings();
    if (!isset($settings['mailfromname'])) return RESURRECTION_MAIL_FROM_NAME;
    return (string)$settings['mailfromname'];
}

/**
 * The game's one send function for email: mail notifications, the expiration warning, petition notices and every
 * account mail (lib/account_mail.php) go through it, and nothing else calls mail() or opens a mail connection. It picks
 * the transport the configuration file names (maintenance task 6, src/Mail/MailTransport.php): PHP's mail(), the
 * default, exactly as before, or SMTP (src/Mail/SmtpClient.php).
 *
 * True only when the transport accepted the message. Nothing is handed to either unless the recipient and the sender
 * pass resurrection_mail_address_valid() (anchored, plain dot-atom, at most 128 bytes; Phase 6 task 13a) and neither the
 * subject nor the sender name holds a CR, LF or NUL. The headers are fixed: From, MIME-Version, a UTF-8 plain-text
 * Content-Type, and Auto-Submitted: auto-generated (no vacation replies); no caller value goes into any header but To, the
 * subject and From. From carries the sender name ($fromName, or Game Settings' mailfromname when it is null; maintenance
 * task 19) beside the address, built for both transports by \Resurrection\Mail\SmtpMessage::from(); with no name, the
 * bare address as before. The SMTP envelope (MAIL FROM) is the bare address. Through mail(), the body is 8bit and a
 * subject outside ASCII is one RFC 2047 encoded word; through SMTP, the message is built by src/Mail/SmtpMessage.php.
 */
function resurrection_send_email(string $address, string $subject, #[\SensitiveParameter] string $body, string $from, ?string $fromName = null): bool {
    require_once __DIR__ . '/account_mail.php';
    if (!resurrection_mail_address_valid($address) || !resurrection_mail_address_valid($from) || preg_match('/[\r\n\0]/', $subject)) return false;
    $fromName ??= resurrection_mail_from_name();
    if (preg_match('/[\r\n\0]/', $fromName)) return false;
    if (\Resurrection\Mail\MailTransport::smtp()) return \Resurrection\Mail\MailTransport::send($from, $address, $subject, $body, $fromName);
    if (preg_match('/[^\x20-\x7E]/', $subject)) $subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = ['From: ' . \Resurrection\Mail\SmtpMessage::from($from, $fromName), 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: 8bit', 'Auto-Submitted: auto-generated'];
    // A refused delivery warns; the application's error handler turns that into an exception.
    try { return @mail($address, $subject, $body, implode("\r\n", $headers)); }
    catch (ErrorException $error) { return false; }
}

// External delivery is best effort after commit, never authority to repeat an INSERT.
function resurrection_systemmail_notification(...$notification) {
    try { return resurrection_systemmail_deliver(...$notification); }
    catch (Throwable $error) { error_log('Mail notification failed after game mail commit.'); return false; }
}

// Shared by player mail, PvP and Training after their owning transaction commits.
function resurrection_systemmail_deliver($to,$subject,$body,$from,$noemail,$row,$serialized,$prefs) {
	$email=false;
	if (isset($prefs['emailonmail']) && $prefs['emailonmail'] && (string)$from !== '0'){
		$email=true;
	}elseif(isset($prefs['emailonmail']) && $prefs['emailonmail'] &&
			(string)$from === '0' && isset($prefs['systemmail']) && $prefs['systemmail']){
		$email=true;
	}
	$emailadd = "";
	if (isset($row['emailaddress'])) $emailadd = $row['emailaddress'];

	if (filter_var($emailadd, FILTER_VALIDATE_EMAIL) === false) $email=false;
	// While account mail is on, a notification goes only to an address verified for the account (decision 7, F3;
	// Phase 6 task 13c). While it is off, as in 1.1.2.
	if ($email && !$noemail) {
		require_once __DIR__ . '/account_mail.php';
		if (!resurrection_account_mail_notify_allowed((string)$emailadd, (string)($row['emailverified'] ?? ''))) $email=false;
	}
	if ($email && !$noemail){
		if ($serialized&2){
			$body = \Resurrection\Security\MailContent::translated(\Resurrection\Security\ScalarState::read($body));
			$body = translate_mail($body,$to);
		}
		if ($serialized&1){
			$subject = \Resurrection\Security\MailContent::translated(\Resurrection\Security\ScalarState::read($subject));
			$subject = translate_mail($subject,$to);
		}

		$sql = "SELECT name FROM " . db_prefix("accounts") . " WHERE acctid=?";
		$result = db_query($sql,true,[(int)$from]);
		$row1=db_fetch_assoc($result);
		db_free_result($result);
		if (!empty($row1['name']))
			$fromline=full_sanitize($row1['name']);
		elseif (!is_numeric($from))
            $fromline=full_sanitize($from);
        else
			$fromline=translate_inline("The Green Dragon","mail");

		$sql = "SELECT name FROM " . db_prefix("accounts") . " WHERE acctid=?";
		$result = db_query($sql,true,[(int)$to]);
		$row1=db_fetch_assoc($result);
		db_free_result($result);
		$toline = full_sanitize($row1['name'] ?? $row['name']);

		// We've inserted it into the database, so.. strip out any formatting
		// codes from the actual email we send out... they make things
		// unreadable
		$body = preg_replace("'[`]n'", "\n", $body);
		$body = full_sanitize($body);
		$subject = htmlentities($subject, ENT_COMPAT, getsetting("charset", "ISO-8859-1"));
		$mailsubj = translate_mail(array("New LoGD Mail (%s)", $subject),$to);
		// The game's configured `serverurl`, never the request: 1.1.2 linked to the sender's Host header, so a forged
		// Host put any address into the recipient's email. Without a valid serverurl the email says so, as the
		// petition notice does, and is still sent: the game mail itself is already delivered.
		require_once __DIR__ . '/server_url.php';
		$serverurl = resurrection_server_url() ?? array("(Server URL not set or not valid)");
		$mailbody = translate_mail(array("You have received new mail on LoGD at %s`n`n"
			."-=-=-=-=-=-=-=-=-=-=-=-=-=-`n"
			."From: %s`n"
			."To: %s`n"
			."Subject: %s`n"
			."Body: `n%s`n"
			."-=-=-=-=-=-=-=-=-=-=-=-=-=-"
			."`nDo not respond directly to this email, it was sent from the game email address, and not the email address of the person who sent you the "
			."message.  If you wish to respond, log into Legend of the Green Dragon at %s .`n`n"
			."You may turn off these alerts in your preferences page, available from the village square.",
			$serverurl,
			$fromline,
			$toline,
			full_sanitize($subject),
			$body,
			$serverurl
		),$to);
		$delivered = resurrection_send_email((string)$row['emailaddress'],$mailsubj,str_replace("`n","\n",$mailbody),getsetting("gameadminemail","postmaster@localhost"));
        if (!$delivered) error_log('Mail notification failed after game mail commit.');
        return $delivered;
	}
	invalidatedatacache("mail-$to");
    return true;
}
