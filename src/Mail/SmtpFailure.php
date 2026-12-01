<?php
declare(strict_types=1);
namespace Resurrection\Mail;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Why one SMTP send failed (maintenance task 6): the stage (connect, tls, auth or send), the server's three-digit reply
 * code when it gave one, and a fixed reason. It never holds the server's reply text, a value from the configuration
 * file, the message or anything else a caller passed.
 */
final class SmtpFailure extends \RuntimeException
{
    public function __construct(public readonly string $stage, public readonly ?int $reply, public readonly string $reason, public readonly bool $timedOut = false)
    {
        parent::__construct('SMTP ' . $stage . ' failed.');
    }

    /** The PHP error log's one line for it. */
    public function line(): string
    {
        return 'Resurrection: SMTP mail was not sent: the ' . ($this->stage === 'tls' ? 'TLS' : $this->stage) . ' stage failed (reply ' . ($this->reply ?? 'none') . '): ' . $this->reason . '.';
    }
}
