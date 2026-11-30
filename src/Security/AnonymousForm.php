<?php
declare(strict_types=1);
namespace Resurrection\Security;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The signed form token of a visitor who is not signed in (Maintenance task 2): a stateless double-submit token, so the
 * sign-in, sign-up, petition and account forms keep their protection against cross-site requests without a session.
 *
 * - The cookie (COOKIE) holds a random nonce of 12 bytes, 24 hex characters. It is HttpOnly, SameSite=Lax, Secure over
 *   HTTPS, on `/`, and lasts LIFETIME seconds (lib/web_security.php sets it).
 * - The form field holds the nonce, the token's expiry (a Unix time, 8 hex characters) and an HMAC-SHA256 under the
 *   install's secret over the purpose (which form), the nonce and the expiry, cut to its first 128 bits: 24 + 8 + 32 =
 *   64 hex characters, the length of every form token the game prints.
 * - A token is valid only for its purpose, with a cookie that holds the same nonce, before its expiry and no further
 *   ahead than LIFETIME, and with a signature that matches under this install's secret. Both comparisons use
 *   hash_equals().
 *
 * The secret is the install's (lib/web_security.php reads it from the settings table): 32 random bytes, stored as 64
 * hex characters. Nothing here stores, prints or logs it.
 */
final class AnonymousForm
{
    /** The cookie that holds the nonce. */
    public const string COOKIE = 'rzform';

    /** How long the cookie and each token last: two hours. */
    public const int LIFETIME = 7200;

    /** The purpose of a form that names none (a module's form on an anonymous page): one purpose for all of them. */
    public const string DEFAULT_PURPOSE = 'form';

    private const string LABEL = 'resurrection-anonymous-form-v1';

    /** A new nonce for the cookie: 12 random bytes, hex. */
    public static function nonce(): string
    {
        return bin2hex(random_bytes(12));
    }

    /** Whether a cookie value has a nonce's shape: 24 lower-case hex characters. */
    public static function validNonce(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{24}\z/', $value) === 1;
    }

    /** Whether a stored secret has its shape: 64 lower-case hex characters (32 bytes). */
    public static function validSecret(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/', $value) === 1;
    }

    /** Whether a purpose is well formed: a lower-case word, hyphens allowed, at most 64 characters. */
    public static function validPurpose(string $purpose): bool
    {
        return preg_match('/\A[a-z][a-z0-9-]{0,63}\z/', $purpose) === 1;
    }

    /** The token for a form of this purpose, bound to the cookie's nonce, valid until $now + LIFETIME. */
    public static function token(#[\SensitiveParameter] string $secret, string $purpose, string $nonce, int $now): string
    {
        if (!self::validSecret($secret) || !self::validPurpose($purpose) || !self::validNonce($nonce)) {
            throw new \InvalidArgumentException('Invalid anonymous form token input.');
        }
        $expires = $now + self::LIFETIME;
        return $nonce . sprintf('%08x', $expires) . self::signature($secret, $purpose, $nonce, $expires);
    }

    /** Whether a submitted token is valid for this purpose and cookie at $now. */
    public static function valid(#[\SensitiveParameter] string $secret, string $purpose, mixed $submitted, mixed $cookie, int $now): bool
    {
        if (!self::validSecret($secret) || !self::validPurpose($purpose) || !self::validNonce($cookie) || !is_string($submitted)
            || preg_match('/\A([a-f0-9]{24})([a-f0-9]{8})([a-f0-9]{32})\z/', $submitted, $parts) !== 1) {
            return false;
        }
        if (!hash_equals($cookie, $parts[1])) return false;
        $expires = (int)hexdec($parts[2]);
        if ($expires < $now || $expires > $now + self::LIFETIME) return false;
        return hash_equals(self::signature($secret, $purpose, $parts[1], $expires), $parts[3]);
    }

    /** HMAC-SHA256 under the secret over the purpose, the nonce and the expiry, its first 128 bits as hex. */
    private static function signature(#[\SensitiveParameter] string $secret, string $purpose, string $nonce, int $expires): string
    {
        $key = (string)hex2bin($secret);
        return substr(hash_hmac('sha256', self::LABEL . "\n" . $purpose . "\n" . $nonce . "\n" . $expires, $key), 0, 32);
    }
}
