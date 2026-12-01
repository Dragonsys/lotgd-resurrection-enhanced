<?php
declare(strict_types=1);
namespace Resurrection\Mail;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The SMTP server the game sends its mail through (maintenance task 6), as the configuration file names it: one host and
 * port, the security (STARTTLS, implicit TLS, or none for a relay on this machine), an optional login, and an optional CA
 * file. fromValues() checks every value before anything connects; a refusal says which rule, never a value.
 *
 * - "starttls" (port 587 by default) and "tls" (port 465 by default): the certificate and the host name are always
 *   verified; there is no setting that turns that off. The CA file, when given, is the only CA trusted.
 * - "none" (port 25 by default): only to 127.0.0.1, ::1 or localhost, and never with a login.
 * - SMTP_USER and SMTP_PASS go together: both set (AUTH PLAIN or LOGIN, only over TLS) or both empty.
 *
 * The password is never shown: it is not in any message or describe(), and it is kept outside the object, so no dump,
 * export or cast of the object holds it; password() hands it to the AUTH command only.
 */
final class SmtpSettings
{
    public const array SECURITY = ['starttls' => 587, 'tls' => 465, 'none' => 25];

    /** The hosts a plain connection may go to: a relay on this machine. */
    public const array LOCAL_HOSTS = ['127.0.0.1', '::1', 'localhost'];

    /** @var \WeakMap<self, string>|null each settings object's password */
    private static ?\WeakMap $passwords = null;

    private function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $security,
        public readonly string $user,
        #[\SensitiveParameter] string $password,
        public readonly string $caFile,
    ) {
        self::$passwords ??= new \WeakMap();
        self::$passwords[$this] = $password;
    }

    /**
     * The configuration file's SMTP_* values, checked. Throws \InvalidArgumentException with a fixed reason.
     * @param array<string, mixed> $values
     */
    public static function fromValues(#[\SensitiveParameter] array $values): self
    {
        $security = $values['SMTP_SECURITY'] ?? null;
        if (!\is_string($security) || !isset(self::SECURITY[$security])) {
            throw new \InvalidArgumentException('SMTP_SECURITY must be starttls, tls or none');
        }
        $host = $values['SMTP_HOST'] ?? null;
        if (\is_string($host) && str_starts_with($host, '[') && str_ends_with($host, ']')) $host = substr($host, 1, -1);
        if (!\is_string($host) || !self::hostValid($host)) {
            throw new \InvalidArgumentException('SMTP_HOST must be a host name or an IP address');
        }
        $host = strtolower($host);
        $port = $values['SMTP_PORT'] ?? null;
        if ($port === null || $port === '') $port = self::SECURITY[$security];
        if (\is_string($port) && preg_match('/\A[1-9][0-9]{0,4}\z/', $port)) $port = (int)$port;
        if (!\is_int($port) || $port < 1 || $port > 65535) {
            throw new \InvalidArgumentException('SMTP_PORT must be a port number from 1 to 65535');
        }
        $user = $values['SMTP_USER'] ?? '';
        $password = $values['SMTP_PASS'] ?? '';
        if (!\is_string($user) || !\is_string($password) || \strlen($user) > 255 || \strlen($password) > 255
            || preg_match('/[\x00-\x1F\x7F]/', $user) || str_contains($password, "\0")) {
            throw new \InvalidArgumentException('SMTP_USER and SMTP_PASS must be text of at most 255 bytes');
        }
        if (($user === '') !== ($password === '')) {
            throw new \InvalidArgumentException('SMTP_USER and SMTP_PASS must both be set, or both be empty');
        }
        if ($security === 'none') {
            if (!\in_array($host, self::LOCAL_HOSTS, true)) {
                throw new \InvalidArgumentException('a connection without TLS may go only to 127.0.0.1, ::1 or localhost');
            }
            if ($user !== '') {
                throw new \InvalidArgumentException('a connection without TLS never sends a login');
            }
        } elseif (!\extension_loaded('openssl')) {
            throw new \InvalidArgumentException('PHP\'s openssl extension is not loaded, so TLS is not available');
        }
        $caFile = $values['SMTP_CAFILE'] ?? '';
        if (!\is_string($caFile)) {
            throw new \InvalidArgumentException('SMTP_CAFILE must be an absolute path to a readable file');
        }
        if ($caFile !== '' && (!str_starts_with($caFile, '/') || str_contains($caFile, "\0") || !is_file($caFile) || !is_readable($caFile))) {
            throw new \InvalidArgumentException('SMTP_CAFILE must be an absolute path to a readable file');
        }
        return new self($host, $port, $security, $user, $password, $caFile);
    }

    /** A DNS name (labels of letters, digits and hyphens), an IPv4 address or an IPv6 address. */
    private static function hostValid(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) return true;
        return \strlen($host) <= 253
            && preg_match('/\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*\z/', $host) === 1;
    }

    /** The password, for the AUTH command only. */
    public function password(): string
    {
        return self::$passwords[$this] ?? '';
    }

    /** One line for Game Settings: where mail goes and how; never the login or the password. */
    public function describe(): string
    {
        $security = match ($this->security) {
            'starttls' => 'STARTTLS',
            'tls' => 'TLS from the start',
            default => 'no TLS (a relay on this machine)',
        };
        return 'SMTP to ' . $this->host . ', port ' . $this->port . ', ' . $security . ', '
            . ($this->user === '' ? 'without a login' : 'with a login')
            . ($this->caFile === '' ? '' : ', trusting only the CA file the configuration file names');
    }

    /** @return array<string, mixed> what var_dump() and print_r() show: everything but the password */
    public function __debugInfo(): array
    {
        return ['host' => $this->host, 'port' => $this->port, 'security' => $this->security, 'user' => $this->user,
            'password' => $this->password() === '' ? '' : '(not shown)', 'caFile' => $this->caFile];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new \LogicException('SMTP settings are never serialized.');
    }

    /** A copy would have no password. */
    private function __clone() {}
}
