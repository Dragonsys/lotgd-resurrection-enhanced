<?php
declare(strict_types=1);
namespace Resurrection\Update;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/../Version.php';
require_once __DIR__ . '/ReleaseSource.php';
require_once __DIR__ . '/UpdateCheckFailure.php';

/**
 * The update check's HTTPS client (maintenance task 7): one GET for the latest release, and nothing more. Besides the
 * SMTP client (src/Mail/SmtpClient.php), it is the game's only outgoing connection, and it runs only from daily
 * maintenance (lib/update_check.php), never during a page.
 *
 * The request: GET /repos/OWNER/REPO/releases/latest over HTTP/1.1 with Host, a User-Agent naming Resurrection and its
 * version (GitHub's API requires one), Accept, Accept-Encoding: identity and Connection: close. Nothing else about the
 * install is sent: no address, no settings, no cookie, no login.
 *
 * TLS always verifies the certificate and the host name (PHP's openssl stream context: verify_peer, verify_peer_name, no
 * self-signed certificates, TLS 1.2 or 1.3), as the SMTP client does; with UPDATE_CHECK_CAFILE that file's CAs are
 * the only ones trusted. Nothing turns that off.
 *
 * Bounded: the whole check, from the connection to the last byte, within TOTAL_SECONDS; the answer at most HEAD_BYTES
 * of status line and headers and BODY_BYTES of body. Once connected the socket never blocks: every wait is a select
 * bounded by what is left. (Looking up the host's name is the system resolver's, before the connection, as for SMTP.)
 *
 * The answer is untrusted. It must be HTTP 200, JSON (application/json, no content encoding), framed exactly (by
 * Content-Length, chunks or the end of the connection), and decode strictly to an object whose tag_name is
 * vMAJOR.MINOR.PATCH and whose html_url is that release's page on GitHub in the configured repository
 * (ReleaseSource::releasePage()). Nothing else in it is read, kept or shown. Every failure is an UpdateCheckFailure
 * with its stage and a fixed reason; PHP's own warnings from the socket and TLS calls are caught here and never logged
 * or shown.
 */
final class ReleaseClient
{
    public const float TOTAL_SECONDS = 10.0;
    public const int HEAD_BYTES = 16384;
    public const int BODY_BYTES = 65536;

    /** The most bytes read at once. */
    private const int READ_BYTES = 8192;

    /** @var resource|null */
    private $socket = null;
    private string $stage = 'connect';
    private bool $secure = false;

    private function __construct(private readonly ReleaseSource $source, private readonly float $deadline)
    {
    }

    /** The User-Agent: Resurrection and its version, nothing else. */
    public static function userAgent(): string
    {
        return 'Resurrection/' . \Resurrection\Version::CURRENT;
    }

    /**
     * Ask $source for its latest release, by $deadline (a microtime(true) value; the maintenance gives TOTAL_SECONDS).
     * Returns the release's version (MAJOR.MINOR.PATCH, without the v) and its page. Throws UpdateCheckFailure.
     * @return array{version: string, url: string}
     */
    public static function latest(ReleaseSource $source, float $deadline): array
    {
        $client = new self($source, $deadline);
        try {
            $client->open();
            $client->handshake();
            $client->stage = 'response';
            $client->write('GET ' . $source->path() . " HTTP/1.1\r\nHost: " . $source->hostHeader() . "\r\nUser-Agent: " . self::userAgent()
                . "\r\nAccept: application/vnd.github+json\r\nAccept-Encoding: identity\r\nConnection: close\r\n\r\n");
            $answer = $client->readAll();
        } finally {
            $client->close();
        }
        return self::release($source, self::body($answer));
    }

    /**
     * The body of a whole HTTP answer, checked: status 200, JSON, no content encoding, framed exactly, within the limits.
     * Throws UpdateCheckFailure at the response stage.
     */
    public static function body(string $answer): string
    {
        $end = strpos($answer, "\r\n\r\n");
        if ($end === false || $end + 4 > self::HEAD_BYTES) {
            throw new UpdateCheckFailure('response', \strlen($answer) >= self::HEAD_BYTES ? 'the response headers are too long' : 'the response is not HTTP');
        }
        $lines = explode("\r\n", substr($answer, 0, $end));
        if (preg_match('#\AHTTP/1\.[01] ([1-5][0-9]{2})(?: [^\x00-\x1F\x7F]*)?\z#', (string)array_shift($lines), $status) !== 1) {
            throw new UpdateCheckFailure('response', 'the response is not HTTP');
        }
        if ($status[1] !== '200') throw new UpdateCheckFailure('response', 'the server answered HTTP ' . $status[1] . ', not 200');
        $headers = [];
        foreach ($lines as $line) {
            if (preg_match('/\A([!#$%&\'*+.^_`|~0-9A-Za-z-]+):[ \t]*([^\x00-\x08\x0A-\x1F\x7F]*?)[ \t]*\z/', $line, $header) !== 1) {
                throw new UpdateCheckFailure('response', 'the response is not HTTP');
            }
            $name = strtolower($header[1]);
            // A repeated header that decides the framing or the type could be read two ways: refused.
            if (isset($headers[$name]) && \in_array($name, ['content-length', 'transfer-encoding', 'content-type', 'content-encoding'], true)) {
                throw new UpdateCheckFailure('response', 'the response is not HTTP');
            }
            $headers[$name] = $header[2];
        }
        if (preg_match('#\Aapplication/(?:vnd\.github(?:\.v3)?\+)?json(?:[ \t]*;[ \t]*charset=(?:"utf-8"|utf-8))?\z#i', $headers['content-type'] ?? '') !== 1) {
            throw new UpdateCheckFailure('response', 'the response is not JSON');
        }
        if (isset($headers['content-encoding']) && strtolower($headers['content-encoding']) !== 'identity') {
            throw new UpdateCheckFailure('response', 'the response is encoded');
        }
        $raw = substr($answer, $end + 4);
        if (isset($headers['transfer-encoding'])) {
            if (strtolower($headers['transfer-encoding']) !== 'chunked' || isset($headers['content-length'])) {
                throw new UpdateCheckFailure('response', 'the response is not HTTP');
            }
            $body = self::unchunk($raw);
        } elseif (isset($headers['content-length'])) {
            if (preg_match('/\A(0|[1-9][0-9]{0,9})\z/', $headers['content-length']) !== 1) throw new UpdateCheckFailure('response', 'the response is not HTTP');
            if ((int)$headers['content-length'] > self::BODY_BYTES) throw new UpdateCheckFailure('response', 'the response is larger than 64 KB');
            if (\strlen($raw) !== (int)$headers['content-length']) throw new UpdateCheckFailure('response', 'the response was cut short');
            $body = $raw;
        } else {
            $body = $raw;
        }
        if (\strlen($body) > self::BODY_BYTES) throw new UpdateCheckFailure('response', 'the response is larger than 64 KB');
        return $body;
    }

    /** A chunked body, decoded exactly: every chunk, the last (0) one, no trailer fields, nothing after. */
    private static function unchunk(string $raw): string
    {
        $body = '';
        $at = 0;
        while (true) {
            $eol = strpos($raw, "\r\n", $at);
            if ($eol === false || $eol - $at > 32 || preg_match('/\A([0-9A-Fa-f]{1,8})(?:;[^\r\n]*)?\z/', substr($raw, $at, $eol - $at), $size) !== 1) {
                throw new UpdateCheckFailure('response', 'the response was cut short');
            }
            $length = (int)hexdec($size[1]);
            $at = $eol + 2;
            if ($length === 0) break;
            if (\strlen($body) + $length > self::BODY_BYTES) throw new UpdateCheckFailure('response', 'the response is larger than 64 KB');
            if (substr($raw, $at + $length, 2) !== "\r\n") throw new UpdateCheckFailure('response', 'the response was cut short');
            $body .= substr($raw, $at, $length);
            $at += $length + 2;
        }
        if (substr($raw, $at) !== "\r\n") throw new UpdateCheckFailure('response', 'the response was cut short');
        return $body;
    }

    /**
     * The release a body names, checked: strict JSON (RFC 8259, UTF-8) that decodes to an object, its tag_name
     * vMAJOR.MINOR.PATCH, its html_url that release's page in the configured repository. Nothing else is read.
     * @return array{version: string, url: string}
     */
    public static function release(ReleaseSource $source, string $body): array
    {
        try {
            $release = json_decode($body, false, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            throw new UpdateCheckFailure('response', 'the response is not valid JSON');
        }
        if (!$release instanceof \stdClass) throw new UpdateCheckFailure('response', 'the response is not a release');
        $tag = $release->tag_name ?? null;
        $url = $release->html_url ?? null;
        if (!\is_string($tag) || !\is_string($url)) throw new UpdateCheckFailure('response', 'the response is not a release');
        if (preg_match('/\Av((?:0|[1-9][0-9]{0,8})\.(?:0|[1-9][0-9]{0,8})\.(?:0|[1-9][0-9]{0,8}))\z/', $tag, $match) !== 1
            || !\Resurrection\Version::isRelease($match[1])) {
            throw new UpdateCheckFailure('version', 'the release\'s tag is not vMAJOR.MINOR.PATCH');
        }
        // GitHub's names are not case-sensitive; the page is the configured repository's own, for this tag, exactly.
        $page = $source->releasePage($tag);
        if (\strlen($url) !== \strlen($page) || strcasecmp(substr($url, 0, -\strlen($tag)), substr($page, 0, -\strlen($tag))) !== 0
            || !str_ends_with($url, '/' . $tag)) {
            throw new UpdateCheckFailure('version', 'the release page is not on this project\'s GitHub releases');
        }
        if (($release->draft ?? false) !== false || ($release->prerelease ?? false) !== false) {
            throw new UpdateCheckFailure('version', 'the release is a draft or a pre-release');
        }
        return ['version' => $match[1], 'url' => $page];
    }

    /** The TCP connection, within the time left. */
    private function open(): void
    {
        $left = $this->left();
        $tls = [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'peer_name' => $this->source->host,
            'SNI_enabled' => true,
            'disable_compression' => true,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
        ];
        if ($this->source->caFile !== '') $tls['cafile'] = $this->source->caFile;
        $target = 'tcp://' . (str_contains($this->source->host, ':') ? '[' . $this->source->host . ']' : $this->source->host) . ':' . $this->source->port;
        $context = stream_context_create(['ssl' => $tls]);
        $socket = self::quietly(static fn () => stream_socket_client($target, $code, $text, $left, STREAM_CLIENT_CONNECT, $context));
        if (!\is_resource($socket)) {
            $late = microtime(true) >= $this->deadline;
            throw new UpdateCheckFailure('connect', $late ? 'no connection in time' : 'the connection was refused or the host was not found', $late);
        }
        stream_set_blocking($socket, false);
        $this->socket = $socket;
    }

    /** The TLS handshake, on the non-blocking socket, so that its wait is bounded by what is left. */
    private function handshake(): void
    {
        $this->stage = 'tls';
        $socket = $this->socket();
        $warning = null;
        while (true) {
            $done = self::quietly(static fn () => stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT), $warning);
            if ($done === true) break;
            if ($done === false) {
                $reason = 'the TLS handshake failed';
                if (\is_string($warning) && str_contains($warning, 'did not match expected')) $reason = 'the certificate does not name the host';
                elseif (\is_string($warning) && str_contains($warning, 'certificate verify failed')) $reason = 'the certificate is not trusted';
                throw new UpdateCheckFailure('tls', $reason);
            }
            $this->ready($socket, false);
        }
        $this->secure = true;
    }

    /** Everything the server sends until it closes the connection, within the time and the size limits. */
    private function readAll(): string
    {
        $socket = $this->socket();
        $answer = '';
        while (true) {
            $this->ready($socket, false);
            $warning = null;
            $chunk = self::quietly(static fn () => fread($socket, self::READ_BYTES), $warning);
            if (!\is_string($chunk)) throw new UpdateCheckFailure('response', 'the connection failed');
            if ($chunk === '') {
                if ($warning !== null || stream_get_meta_data($socket)['eof']) return $answer;
                continue;
            }
            $answer .= $chunk;
            // The head, the body and the chunk framing of a body at its limit (each chunk's size line and its CRLFs).
            if (\strlen($answer) > self::HEAD_BYTES + self::BODY_BYTES + 4096) throw new UpdateCheckFailure('response', 'the response is larger than 64 KB');
        }
    }

    /** Write all of $data, within the time left. */
    private function write(string $data): void
    {
        $socket = $this->socket();
        while ($data !== '') {
            $this->ready($socket, true);
            $warning = null;
            $written = self::quietly(static fn () => fwrite($socket, $data), $warning);
            if (!\is_int($written) || ($written === 0 && $warning !== null)) throw new UpdateCheckFailure($this->stage, 'the server closed the connection');
            if ($written > 0) $data = substr($data, $written);
        }
    }

    /**
     * Wait until the socket can be read (or written), at most for the time left; past it, the check fails.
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
            if ($ready === false) throw new UpdateCheckFailure($this->stage, 'the connection failed');
            if ($ready > 0) return;
        }
    }

    /** Seconds left before the deadline; past it, the check fails at the stage it is in. */
    private function left(): float
    {
        $left = $this->deadline - microtime(true);
        if ($left <= 0.0) {
            $reason = match (true) {
                $this->stage === 'connect' => 'no connection in time',
                $this->stage === 'tls' && !$this->secure => 'the TLS handshake did not finish in time',
                default => 'no complete response in time',
            };
            throw new UpdateCheckFailure($this->stage, $reason, true);
        }
        return $left;
    }

    /** @return resource */
    private function socket()
    {
        if (!\is_resource($this->socket)) throw new UpdateCheckFailure($this->stage, 'the connection is closed');
        return $this->socket;
    }

    private function close(): void
    {
        if (\is_resource($this->socket)) self::quietly(fn () => fclose($this->socket));
        $this->socket = null;
    }

    /**
     * Run a socket or TLS call with PHP's warnings caught here (the game's error handler would turn each into an
     * exception). The last warning's text is handed back to tell a certificate failure apart, and goes nowhere else.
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
