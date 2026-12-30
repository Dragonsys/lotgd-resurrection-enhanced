<?php
declare(strict_types=1);
namespace Resurrection\Update;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Where the compatible list's download comes from, and the key it must be signed with (maintenance task 57, issue #20):
 * Dragonsys/lotgd-modules's compatible-modules-2.json on GitHub, and its signature, the same address with .sig added.
 * That is the list for games from 2.0.0 on (maintenance task 161, issue #21): format 2, which names where each module
 * came from and gives each enhanced one its zip. The format 1 list, compatible-modules.json, is for 1.9.x; its signature
 * was made for that file name (see SIGNED_PREFIX), so it never verifies here.
 * The configuration file (dbconnect.php, or the file LOGD_DBCONNECT names) may name another address with
 * COMPATIBLE_LIST_URL, a CA file with COMPATIBLE_LIST_CAFILE and another public key with COMPATIBLE_LIST_PUBLIC_KEY:
 * that is for a fork, and for the tests' own local server and key. lib/common.php hands the values to configure() right
 * after loading the file and drops the variables.
 *
 * The address is always HTTPS: https://HOST[:PORT]/PATH, a PATH of letters, digits, ".", "_", "-" and "/" that ends in
 * .json, with no user, query, fragment or "..". There is no plain HTTP and no setting that turns off the check of the
 * certificate, the host name or the signature. fromValues() checks every value before anything connects; a refusal
 * says which rule, never a value.
 *
 * The signature is Ed25519 (libsodium's detached signature) over SIGNED_PREFIX followed by the list's exact bytes, sent
 * as base64. The key pair is made once: Dragonsys/lotgd-modules signs each list it publishes with the private key,
 * and the game ships the public one, so a new list needs no new game. Only a new key would.
 */
final class CompatibleListSource
{
    public const string DEFAULT_URL = 'https://raw.githubusercontent.com/Dragonsys/lotgd-modules/master/compatible-modules-2.json';

    /** Dragonsys/lotgd-modules's signing key for its compatible lists (Ed25519, base64), made 2026-12-10; the format 1 list uses it too. */
    public const string PUBLIC_KEY = 'DoBES9JqGFXLzCeWy717wZ7RvxsMXtD/zhgr/qccupY=';

    /**
     * What is signed before the list's bytes, so a signature made for anything else never passes here: the format 2
     * list's file name. The format 1 list is signed with its own name ("... compatible-modules.json"), so neither
     * file's signature can stand in for the other's.
     */
    public const string SIGNED_PREFIX = "Dragonsys/lotgd-modules compatible-modules-2.json\n";

    private static mixed $configuredUrl = null;
    private static mixed $configuredCaFile = null;
    private static mixed $configuredKey = null;

    private function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $path,
        public readonly string $caFile,
        public readonly string $publicKey,
    ) {
    }

    /**
     * The configuration file's values, by their variable names (COMPATIBLE_LIST_URL, COMPATIBLE_LIST_CAFILE,
     * COMPATIBLE_LIST_PUBLIC_KEY); any other key is ignored. Nothing is checked here: current() checks them.
     * @param array<string, mixed> $values
     */
    public static function configure(array $values): void
    {
        self::$configuredUrl = $values['COMPATIBLE_LIST_URL'] ?? null;
        self::$configuredCaFile = $values['COMPATIBLE_LIST_CAFILE'] ?? null;
        self::$configuredKey = $values['COMPATIBLE_LIST_PUBLIC_KEY'] ?? null;
    }

    /** The source the configuration file names, or the default. Throws \InvalidArgumentException with a fixed reason. */
    public static function current(): self
    {
        return self::fromValues(['COMPATIBLE_LIST_URL' => self::$configuredUrl, 'COMPATIBLE_LIST_CAFILE' => self::$configuredCaFile,
            'COMPATIBLE_LIST_PUBLIC_KEY' => self::$configuredKey]);
    }

    /** Whether the configuration file names an address or a key of its own (Game Settings says so). */
    public static function configured(): bool
    {
        return (self::$configuredUrl !== null && self::$configuredUrl !== '') || (self::$configuredKey !== null && self::$configuredKey !== '');
    }

    /**
     * The values checked: COMPATIBLE_LIST_URL (unset or empty: the default), COMPATIBLE_LIST_CAFILE (unset or empty: the
     * system's CAs) and COMPATIBLE_LIST_PUBLIC_KEY (unset or empty: PUBLIC_KEY). Throws \InvalidArgumentException with
     * a fixed reason.
     * @param array<string, mixed> $values
     */
    public static function fromValues(array $values): self
    {
        $url = $values['COMPATIBLE_LIST_URL'] ?? null;
        if ($url === null || $url === '') $url = self::DEFAULT_URL;
        if (!\is_string($url) || \strlen($url) > 255
            || preg_match('#\Ahttps://([A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])(?::([1-9][0-9]{0,4}))?(/[A-Za-z0-9._/-]*\.json)\z#', $url, $match) !== 1
            || str_contains($match[3], '..') || str_contains($match[3], '//')) {
            throw new \InvalidArgumentException('COMPATIBLE_LIST_URL must be https://HOST/PATH.json, with no user, query or fragment');
        }
        $host = str_starts_with($match[1], '[') ? substr($match[1], 1, -1) : $match[1];
        $ip = filter_var($host, FILTER_VALIDATE_IP) !== false;
        if (str_starts_with($match[1], '[') ? filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false
            : !$ip && preg_match('/\A(?=.{1,253}\z)[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*\z/', $host) !== 1) {
            throw new \InvalidArgumentException('COMPATIBLE_LIST_URL must name a host name or an IP address');
        }
        $port = $match[2] === '' ? 443 : (int)$match[2];
        if ($port > 65535) throw new \InvalidArgumentException('COMPATIBLE_LIST_URL must name a port from 1 to 65535');
        $caFile = $values['COMPATIBLE_LIST_CAFILE'] ?? '';
        if (!\is_string($caFile) || ($caFile !== '' && (!str_starts_with($caFile, '/') || str_contains($caFile, "\0") || !is_file($caFile) || !is_readable($caFile)))) {
            throw new \InvalidArgumentException('COMPATIBLE_LIST_CAFILE must be an absolute path to a readable file');
        }
        $key = $values['COMPATIBLE_LIST_PUBLIC_KEY'] ?? null;
        if ($key === null || $key === '') $key = self::PUBLIC_KEY;
        $raw = \is_string($key) && preg_match('#\A[A-Za-z0-9+/]{43}=\z#', $key) === 1 ? base64_decode($key, true) : false;
        if (!\is_string($raw) || \strlen($raw) !== 32) {
            throw new \InvalidArgumentException('COMPATIBLE_LIST_PUBLIC_KEY must be an Ed25519 public key in base64');
        }
        if (!\extension_loaded('openssl')) {
            throw new \InvalidArgumentException('PHP\'s openssl extension is not loaded, so HTTPS is not available');
        }
        if (!\extension_loaded('sodium')) {
            throw new \InvalidArgumentException('PHP\'s sodium extension is not loaded, so the list\'s signature cannot be checked');
        }
        return new self(strtolower($host), $port, $match[3], $caFile, $raw);
    }

    /** The Host header: the name, or the address in brackets for IPv6, and the port when it is not 443. */
    public function hostHeader(): string
    {
        return (str_contains($this->host, ':') ? '[' . $this->host . ']' : $this->host) . ($this->port === 443 ? '' : ':' . $this->port);
    }

    /** The list's address, for Game Settings (it holds no secret). */
    public function url(): string
    {
        return 'https://' . $this->hostHeader() . $this->path;
    }

    /** Whether $signature (the .sig file's text: base64, an optional line end) signs $list for this source's key. */
    public function verifies(string $list, string $signature): bool
    {
        $signature = rtrim($signature, "\r\n");
        if (preg_match('#\A[A-Za-z0-9+/]{86}==\z#', $signature) !== 1) return false;
        $raw = base64_decode($signature, true);
        if (!\is_string($raw) || \strlen($raw) !== SODIUM_CRYPTO_SIGN_BYTES) return false;
        return sodium_crypto_sign_verify_detached($raw, self::SIGNED_PREFIX . $list, $this->publicKey);
    }
}
