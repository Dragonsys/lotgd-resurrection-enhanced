<?php
declare(strict_types=1);
namespace Resurrection\Mail;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/SmtpSettings.php';
require_once __DIR__ . '/SmtpFailure.php';
require_once __DIR__ . '/SmtpMessage.php';
require_once __DIR__ . '/SmtpClient.php';

/**
 * Which transport the game's mail goes through (maintenance task 6): PHP's mail(), as before, or one SMTP server.
 *
 * The choice is the configuration file's (dbconnect.php, or the file LOGD_DBCONNECT names), never the database's:
 * MAIL_TRANSPORT ('mail', the default, or 'smtp') and, for SMTP, SMTP_HOST, SMTP_PORT, SMTP_SECURITY, SMTP_USER,
 * SMTP_PASS and SMTP_CAFILE. lib/common.php hands them to configure() right after loading the file and then drops the
 * variables, so the password is never a global. Nothing is read from the file again, and the values live here only for
 * the request.
 *
 * With no MAIL_TRANSPORT, or 'mail', smtp() is null and resurrection_send_email() calls mail() exactly as before. SMTP
 * settings that fail their checks are not mail(): every message fails, with one log line, until they are fixed.
 *
 * Time, for one request: a send gets at most SmtpClient::TOTAL_SECONDS, and a web request at most that much for all its
 * SMTP sends together; a send that would start with less than a second of it left is not tried. A send that fails at
 * the connect, tls or auth stage, or runs out of time, stops the others in the same request: they fail at once, each
 * with its log line, so a dead or silent server costs a page one wait, not one per message. (The command line,
 * cron.php, has no page to hold; its sends keep their own time each.)
 */
final class MailTransport
{
    /** null: PHP's mail(). A string: SMTP was asked for, and this is why its settings cannot be used. */
    private static SmtpSettings|string|null $smtp = null;

    /** The seconds this request may spend on SMTP sends in all; null for no limit but each send's own. */
    private static ?float $requestSeconds = null;

    /** When this request's SMTP time ends, from its first send. */
    private static ?float $budgetEnd = null;

    /** The stage at which a send failed in a way that stops the rest of this request's sends. */
    private static ?string $stopped = null;

    /**
     * The configuration file's mail values, by their variable names. Any other key is ignored. $requestSeconds is the
     * time this request may spend on SMTP in all; null gives a web request TOTAL_SECONDS and the command line no limit
     * but each send's own (the tests give a shorter one).
     * @param array<string, mixed> $values
     */
    public static function configure(#[\SensitiveParameter] array $values, ?float $requestSeconds = null): void
    {
        self::$requestSeconds = $requestSeconds ?? (\PHP_SAPI === 'cli' ? null : SmtpClient::TOTAL_SECONDS);
        self::$budgetEnd = null;
        self::$stopped = null;
        $transport = $values['MAIL_TRANSPORT'] ?? null;
        if ($transport === null || $transport === '' || $transport === 'mail') {
            self::$smtp = null;
            return;
        }
        if ($transport !== 'smtp') {
            self::$smtp = 'MAIL_TRANSPORT must be mail or smtp';
            return;
        }
        try {
            self::$smtp = SmtpSettings::fromValues($values);
        } catch (\InvalidArgumentException $refusal) {
            self::$smtp = $refusal->getMessage();
        }
    }

    /** Whether mail goes through SMTP (settings that can be used or not); false for PHP's mail(). */
    public static function smtp(): bool
    {
        return self::$smtp !== null;
    }

    /** One line for Game Settings: the transport in use and where it is set; never a login or a password. */
    public static function describe(): string
    {
        if (self::$smtp === null) return 'PHP mail() (the server\'s own mail program)';
        if (\is_string(self::$smtp)) return 'SMTP, but the configuration file\'s mail settings cannot be used: ' . self::$smtp . '. No mail is sent until they are fixed.';
        return self::$smtp->describe() . ' (set in the configuration file)';
    }

    /**
     * Send one message through SMTP. True only when the server accepted it. A failure writes one line to the PHP error
     * log: the stage, the server's reply code and a fixed reason; never the password, the message or its links.
     * $fromName is the sender name the From header carries (maintenance task 19; '' for the bare address). The envelope,
     * MAIL FROM, is always the bare address $from.
     */
    public static function send(string $from, string $to, string $subject, #[\SensitiveParameter] string $body, string $fromName = ''): bool
    {
        $settings = self::$smtp;
        if (!$settings instanceof SmtpSettings) {
            error_log((new SmtpFailure('config', null, \is_string($settings) ? $settings : 'SMTP is not configured'))->line());
            return false;
        }
        if (self::$stopped !== null) {
            error_log((new SmtpFailure(self::$stopped, null, 'not tried, because an earlier send in this request failed there'))->line());
            return false;
        }
        $start = microtime(true);
        $deadline = $start + SmtpClient::TOTAL_SECONDS;
        if (self::$requestSeconds !== null) {
            self::$budgetEnd ??= $start + self::$requestSeconds;
            $deadline = min($deadline, self::$budgetEnd);
            if ($deadline - $start < 1.0) {
                error_log((new SmtpFailure('connect', null, 'not tried, because this request has no time left for mail'))->line());
                return false;
            }
        }
        try {
            SmtpClient::send($settings, $from, $to, SmtpMessage::build($from, $to, $subject, $body, null, null, $fromName), $start, $deadline);
            return true;
        } catch (\InvalidArgumentException) {
            error_log((new SmtpFailure('send', null, 'a line break in an address, the sender name or the subject'))->line());
            return false;
        } catch (SmtpFailure $failure) {
            if ($failure->stage !== 'send' || $failure->timedOut) self::$stopped = $failure->stage;
            error_log($failure->line());
            return false;
        }
    }
}
