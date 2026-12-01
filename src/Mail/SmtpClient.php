<?php
declare(strict_types=1);
namespace Resurrection\Mail;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The game's SMTP client (maintenance task 6): one message to one recipient over one connection, and nothing more. It is
 * the game's only outgoing network connection besides the database.
 *
 * The conversation: connect; with implicit TLS, the handshake; the greeting (220); EHLO; with STARTTLS, STARTTLS (220),
 * the handshake and EHLO again; with a login, AUTH PLAIN (or LOGIN when the server offers only that) over TLS only; MAIL
 * FROM, RCPT TO, DATA and the message; QUIT. Every reply is read in full, and any code but the one expected fails the
 * send. Nothing is retried and nothing falls back: a server that does not offer STARTTLS is never spoken to in plain.
 *
 * TLS always verifies the certificate and the host name (PHP's openssl stream context: verify_peer, verify_peer_name,
 * no self-signed certificates, TLS 1.2 or later). Data the server sent before the handshake is refused, so nothing
 * from before TLS is read as if it came over it.
 *
 * Time: the connection, the implicit TLS handshake and the greeting must finish within CONNECT_SECONDS of the start,
 * and the whole send by the deadline the caller gives (the transport gives TOTAL_SECONDS at most). Once connected, the
 * socket never blocks: every wait is a select bounded by what is left, and the client reads into its own buffer, so a
 * silent server, or one that sends a byte at a time, cannot hold a page past the deadline.
 *
 * Every failure is an SmtpFailure: its stage, the reply code, a fixed reason. PHP's own warnings from the socket and TLS
 * calls are caught here, read only to tell a certificate from a host name problem, and never logged or shown.
 */
final class SmtpClient
{
    public const float CONNECT_SECONDS = 10.0;
    public const float TOTAL_SECONDS = 30.0;

    /** The longest reply line read, the most lines one reply may have, and the most bytes read at once. */
    private const int LINE_BYTES = 2048;
    private const int REPLY_LINES = 64;
    private const int READ_BYTES = 8192;

    /** @var resource|null */
    private $socket = null;
    /** What the server sent that no reply line has used yet. */
    private string $received = '';
    private string $stage = 'connect';
    private float $limit;
    private bool $greeted = false;
    private bool $secure = false;

    private function __construct(private readonly SmtpSettings $settings, float $start, float $deadline)
    {
        $this->limit = min($start + self::CONNECT_SECONDS, $deadline);
    }

    /**
     * Send $message (SmtpMessage::build()) from $from to $to. $start is when this send began and $deadline when it must
     * be over (microtime(true) values). Throws SmtpFailure for every failure.
     */
    public static function send(SmtpSettings $settings, string $from, string $to, #[\SensitiveParameter] string $message, float $start, float $deadline): void
    {
        foreach ([$from, $to] as $address) {
            if (preg_match('/[\x00-\x20<>\x7F]/', $address)) throw new SmtpFailure('send', null, 'an address the client will not send');
        }
        $client = new self($settings, $start, $deadline);
        try {
            $client->open();
            if ($settings->security === 'tls') $client->handshake();
            $client->stage = 'connect';
            $client->expect([220]);
            $client->greeted = true;
            $client->limit = $deadline;
            $extensions = $client->hello();
            if ($settings->security === 'starttls') {
                $client->stage = 'tls';
                if (!isset($extensions['STARTTLS'])) throw new SmtpFailure('tls', null, 'the server does not offer STARTTLS');
                $client->command('STARTTLS', [220]);
                $client->handshake();
                $extensions = $client->hello();
            }
            if ($settings->user !== '') {
                $client->stage = 'auth';
                $client->authenticate($extensions['AUTH'] ?? []);
            }
            $client->stage = 'send';
            $client->command('MAIL FROM:<' . $from . '>', [250]);
            $client->command('RCPT TO:<' . $to . '>', [250, 251]);
            $client->command('DATA', [354]);
            $client->write(SmtpMessage::stuff($message));
            $client->expect([250]);
            // The message is accepted; a QUIT that fails changes nothing.
            try { $client->command('QUIT', [221]); } catch (SmtpFailure) {}
        } finally {
            $client->close();
        }
    }

    /** The TCP connection, within the connect time. */
    private function open(): void
    {
        $left = $this->left();
        $tls = [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'peer_name' => $this->settings->host,
            'SNI_enabled' => true,
            'disable_compression' => true,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
        ];
        if ($this->settings->caFile !== '') $tls['cafile'] = $this->settings->caFile;
        $target = 'tcp://' . (str_contains($this->settings->host, ':') ? '[' . $this->settings->host . ']' : $this->settings->host) . ':' . $this->settings->port;
        $context = stream_context_create(['ssl' => $tls]);
        $socket = self::quietly(static fn () => stream_socket_client($target, $code, $text, $left, STREAM_CLIENT_CONNECT, $context));
        if (!\is_resource($socket)) {
            $late = microtime(true) >= $this->limit;
            throw new SmtpFailure('connect', null, $late ? 'no connection in time' : 'the connection was refused or the host was not found', $late);
        }
        stream_set_blocking($socket, false);
        $this->socket = $socket;
    }

    /**
     * The TLS handshake, on the non-blocking socket, so that its wait is bounded by what is left: PHP's own handshake
     * would wait for the full connect time however little was left.
     */
    private function handshake(): void
    {
        $this->stage = 'tls';
        $socket = $this->socket();
        if ($this->received !== '' || stream_get_meta_data($socket)['unread_bytes'] !== 0) {
            throw new SmtpFailure('tls', null, 'the server sent data before the TLS handshake');
        }
        $warning = null;
        while (true) {
            $done = self::quietly(static fn () => stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT), $warning);
            if ($done === true) break;
            if ($done === false) {
                $reason = 'the TLS handshake failed';
                if (\is_string($warning) && str_contains($warning, 'did not match expected')) $reason = 'the certificate does not name the host';
                elseif (\is_string($warning) && str_contains($warning, 'certificate verify failed')) $reason = 'the certificate is not trusted';
                throw new SmtpFailure('tls', null, $reason);
            }
            $this->ready($socket, false);
        }
        $this->secure = true;
    }

    /**
     * EHLO, and the extensions the reply names: keyword => its parameters (AUTH => its mechanisms). The client names
     * itself by its own address, as RFC 5321 allows a client without a name of its own.
     * @return array<string, list<string>>
     */
    private function hello(): array
    {
        $lines = $this->command('EHLO ' . $this->literal(), [250]);
        $extensions = [];
        foreach (\array_slice($lines, 1) as $line) {
            $words = preg_split('/[\s=]+/', strtoupper(trim($line))) ?: [];
            $keyword = (string)array_shift($words);
            if ($keyword !== '') $extensions[$keyword] = array_merge($extensions[$keyword] ?? [], $words);
        }
        return $extensions;
    }

    /** The local end's address as an address literal ([192.0.2.1] or [IPv6:2001:db8::1]). */
    private function literal(): string
    {
        $name = (string)stream_socket_get_name($this->socket(), false);
        $address = trim((string)preg_replace('/:[0-9]+\z/', '', $name), '[]');
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) return '[' . $address . ']';
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) return '[IPv6:' . $address . ']';
        return '[127.0.0.1]';
    }

    /**
     * AUTH PLAIN, or LOGIN when the server offers only that; over TLS only.
     * @param list<string> $mechanisms
     */
    private function authenticate(array $mechanisms): void
    {
        if (!$this->secure) throw new SmtpFailure('auth', null, 'a login is sent only over TLS');
        $user = $this->settings->user;
        if (\in_array('PLAIN', $mechanisms, true)) {
            $this->command('AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $this->settings->password()), [235]);
            return;
        }
        if (\in_array('LOGIN', $mechanisms, true)) {
            $this->command('AUTH LOGIN', [334]);
            $this->command(base64_encode($user), [334]);
            $this->command(base64_encode($this->settings->password()), [235]);
            return;
        }
        throw new SmtpFailure('auth', null, 'the server offers neither AUTH PLAIN nor AUTH LOGIN');
    }

    /**
     * One command and its reply.
     * @param list<int> $expected
     * @return list<string> the reply's lines, without their codes
     */
    private function command(#[\SensitiveParameter] string $line, array $expected): array
    {
        $this->write($line . "\r\n");
        return $this->expect($expected);
    }

    /**
     * Read one reply in full (every line of a multi-line one) and check its code.
     * @param list<int> $expected
     * @return list<string>
     */
    private function expect(array $expected): array
    {
        $lines = [];
        $code = null;
        for ($count = 0; $count < self::REPLY_LINES; $count++) {
            // A code, then "-" and text on every line but the last, then " " and text (or nothing) on the last.
            if (!preg_match('/\A([2-5][0-9]{2})(?:([ -])([^\r\n]*))?\r?\n\z/', $this->line(), $match) || ($code !== null && (int)$match[1] !== $code)) {
                throw new SmtpFailure($this->stage, null, 'a reply that is not SMTP');
            }
            $code = (int)$match[1];
            $lines[] = $match[3] ?? '';
            if (($match[2] ?? '') !== '-') {
                if (!\in_array($code, $expected, true)) throw new SmtpFailure($this->stage, $code, 'the server refused');
                return $lines;
            }
        }
        throw new SmtpFailure($this->stage, $code, 'a reply that is not SMTP');
    }

    /** One line the server sent, CRLF (or LF) included, within the time left. */
    private function line(): string
    {
        $socket = $this->socket();
        while (($end = strpos($this->received, "\n")) === false) {
            if (\strlen($this->received) >= self::LINE_BYTES) throw new SmtpFailure($this->stage, null, 'a reply that is not SMTP');
            $this->ready($socket, false);
            $warning = null;
            $chunk = self::quietly(static fn () => fread($socket, self::READ_BYTES), $warning);
            if (!\is_string($chunk) || ($chunk === '' && ($warning !== null || stream_get_meta_data($socket)['eof']))) {
                throw new SmtpFailure($this->stage, null, 'the server closed the connection');
            }
            $this->received .= $chunk;
        }
        if ($end >= self::LINE_BYTES) throw new SmtpFailure($this->stage, null, 'a reply that is not SMTP');
        $line = substr($this->received, 0, $end + 1);
        $this->received = substr($this->received, $end + 1);
        return $line;
    }

    /** Write all of $data, within the time left. */
    private function write(#[\SensitiveParameter] string $data): void
    {
        $socket = $this->socket();
        while ($data !== '') {
            $this->ready($socket, true);
            $warning = null;
            $written = self::quietly(static fn () => fwrite($socket, $data), $warning);
            // Nothing written and no warning: the socket was full, so wait again. A warning means the connection broke
            // (PHP's TLS streams report that as 0 bytes written).
            if (!\is_int($written) || ($written === 0 && $warning !== null)) {
                throw new SmtpFailure($this->stage, null, 'the server closed the connection');
            }
            if ($written > 0) $data = substr($data, $written);
        }
    }

    /**
     * Wait until the socket can be read (or written), at most for the time left; past it, the send fails.
     * @param resource $socket
     */
    private function ready($socket, bool $write): void
    {
        while (true) {
            $left = $this->left();
            $read = $write ? null : [$socket];
            $writable = $write ? [$socket] : null;
            $except = null;
            $ready = self::quietly(static fn () => stream_select($read, $writable, $except, (int)$left, (int)(($left - (int)$left) * 1000000)));
            if ($ready === false) throw new SmtpFailure($this->stage, null, 'the connection failed');
            if ($ready > 0) return;
        }
    }

    /** Seconds left before the current limit; past it, the send fails. */
    private function left(): float
    {
        $left = $this->limit - microtime(true);
        if ($left <= 0.0) throw new SmtpFailure($this->stage, null, $this->late(), true);
        return $left;
    }

    /** What ran out of time, by where the send is. */
    private function late(): string
    {
        if ($this->stage === 'tls' && !$this->secure) return 'the TLS handshake did not finish in time';
        return $this->greeted ? 'no reply in time' : 'no greeting in time';
    }

    /** @return resource */
    private function socket()
    {
        if (!\is_resource($this->socket)) throw new SmtpFailure($this->stage, null, 'the connection is closed');
        return $this->socket;
    }

    private function close(): void
    {
        if (\is_resource($this->socket)) self::quietly(fn () => fclose($this->socket));
        $this->socket = null;
    }

    /**
     * Run a socket or TLS call with PHP's warnings caught here: the game's error handler would turn each into an
     * exception, and without it they would reach the error log. The last warning's text is handed back to tell a
     * certificate failure apart, and goes nowhere else.
     * @template T
     * @param callable(): T $call
     * @return T
     */
    private static function quietly(callable $call, ?string &$warning = null): mixed
    {
        $warning = null;
        set_error_handler(static function (int $severity, string $message) use (&$warning): bool { $warning = $message; return true; });
        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }
}
