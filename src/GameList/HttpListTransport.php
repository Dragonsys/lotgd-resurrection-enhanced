<?php
declare(strict_types=1);
namespace Resurrection\GameList;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The real transport: curl when it is loaded, PHP's own http stream wrapper otherwise, so the game needs no extension for
 * it. https only (plain http only to a list on the same computer, for a test list), no redirect followed, a body of at most
 * 16 KB read, and only options that old libcurl versions have. Certificates are checked.
 */
final class HttpListTransport implements ListTransport
{
    /** The most of an answer that is read, in bytes. */
    public const int BODY_MAX = 16384;

    /** @param ?bool $curl true: curl, false: the stream wrapper, null: curl when it is loaded */
    public function __construct(private readonly ?bool $curl = null)
    {
    }

    /** Whether $url may be called: https, or http to this computer. */
    public static function allowed(string $url): bool
    {
        $parts = \parse_url($url);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) return false;
        if ($parts['scheme'] === 'https') return true;
        return $parts['scheme'] === 'http' && \in_array(\strtolower($parts['host']), ['127.0.0.1', 'localhost', '[::1]'], true);
    }

    public function post(string $url, array $fields, string $userAgent, int $seconds): array
    {
        if (!self::allowed($url)) return ['status' => 0, 'body' => '', 'error' => 'the list\'s address is not an https:// address'];
        $body = \http_build_query($fields, '', '&', \PHP_QUERY_RFC3986);
        $curl = $this->curl ?? \function_exists('curl_init');
        if ($curl && !\function_exists('curl_init')) return ['status' => 0, 'body' => '', 'error' => 'curl is not loaded'];
        return $curl ? $this->viaCurl($url, $body, $userAgent, $seconds) : $this->viaStreams($url, $body, $userAgent, $seconds);
    }

    /** @return array{status: int, body: string, error: ?string} */
    private function viaCurl(string $url, string $body, string $userAgent, int $seconds): array
    {
        $handle = \curl_init($url);
        if ($handle === false) return ['status' => 0, 'body' => '', 'error' => 'curl could not start'];
        $answer = '';
        \curl_setopt_array($handle, [
            \CURLOPT_POST => true,
            \CURLOPT_POSTFIELDS => $body,
            \CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json', 'Expect:'],
            \CURLOPT_USERAGENT => $userAgent,
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_CONNECTTIMEOUT => $seconds,
            \CURLOPT_TIMEOUT => $seconds,
            \CURLOPT_SSL_VERIFYPEER => true,
            \CURLOPT_SSL_VERIFYHOST => 2,
            \CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$answer): int {
                if (\strlen($answer) < self::BODY_MAX) $answer .= $chunk;
                return \strlen($chunk);
            },
        ]);
        $ok = \curl_exec($handle);
        $status = (int)\curl_getinfo($handle, \CURLINFO_HTTP_CODE);
        $error = $ok === false ? \curl_error($handle) : null;
        unset($handle); // curl_close() has had no effect since PHP 8.0 and is deprecated in 8.5: the handle closes when it goes
        if ($ok === false && $status === 0) return ['status' => 0, 'body' => '', 'error' => self::plain($error ?? 'no answer')];
        return ['status' => $status, 'body' => \substr($answer, 0, self::BODY_MAX), 'error' => null];
    }

    /** @return array{status: int, body: string, error: ?string} */
    private function viaStreams(string $url, string $body, string $userAgent, int $seconds): array
    {
        $context = \stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\nConnection: close\r\n",
            'user_agent' => $userAgent,
            'content' => $body,
            'timeout' => $seconds,
            'follow_location' => 0,
            'max_redirects' => 0,
            'ignore_errors' => true,
        ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $warning = null;
        \set_error_handler(static function (int $severity, string $message) use (&$warning): bool { $warning = $message; return true; });
        try {
            $answer = \file_get_contents($url, false, $context, 0, self::BODY_MAX);
            $headers = \http_get_last_response_headers();
        } finally {
            \restore_error_handler();
        }
        $status = 0;
        foreach (\is_array($headers) ? $headers : [] as $line) {
            if (\preg_match('#\AHTTP/\S+\s+(\d{3})#', (string)$line, $match) === 1) $status = (int)$match[1];
        }
        if ($status === 0) return ['status' => 0, 'body' => '', 'error' => self::plain($warning ?? 'no answer')];
        return ['status' => $status, 'body' => \is_string($answer) ? $answer : '', 'error' => null];
    }

    /** A failure's words without the stream wrapper's prefix and anything but one short line of text. */
    private static function plain(string $message): string
    {
        $message = (string)\preg_replace('/\A\w+\([^)]*\): /', '', $message);
        return \mb_substr(\trim((string)\preg_replace('/[^\x20-\x7E]+/', ' ', $message)), 0, 150, 'UTF-8');
    }
}
