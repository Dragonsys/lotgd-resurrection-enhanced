<?php
declare(strict_types=1);
namespace Resurrection\Update;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Where the update check asks for the latest release (maintenance task 7): GitHub's API for this project's latest
 * release, unless the configuration file (dbconnect.php, or the file LOGD_DBCONNECT names) names another endpoint with
 * UPDATE_CHECK_URL, and optionally a CA file with UPDATE_CHECK_CAFILE. That is for a fork, and for the tests' own local
 * server. lib/common.php hands the two values to configure() right after loading the file and drops the variables.
 *
 * The endpoint is always HTTPS, in GitHub's form for a repository's latest release: https://HOST[:PORT]/repos/OWNER/REPO/
 * releases/latest, with no user, query or fragment. There is no plain HTTP and no setting that turns off the check of
 * the certificate and the host name. OWNER and REPO name the repository whose release pages the answer may link:
 * https://github.com/OWNER/REPO/releases/ (for the default, this project's own). fromValues() checks every value before
 * anything connects; a refusal says which rule, never a value.
 */
final class ReleaseSource
{
    /**
     * This modified version's repository on GitHub (maintenance task 34: before it, Resurrection's,
     * jimlunsford/legend-of-the-green-dragon-resurrection); the default endpoint asks GitHub's API for its latest release.
     */
    public const string OWNER = 'Dragonsys';
    public const string REPOSITORY = 'lotgd-resurrection-enhanced';
    public const string DEFAULT_URL = 'https://api.github.com/repos/' . self::OWNER . '/' . self::REPOSITORY . '/releases/latest';

    /** The configuration file's values, as configure() was given them: null for each one the file does not set. */
    private static mixed $configuredUrl = null;
    private static mixed $configuredCaFile = null;

    private function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $owner,
        public readonly string $repository,
        public readonly string $caFile,
    ) {
    }

    /**
     * The configuration file's update check values, by their variable names (UPDATE_CHECK_URL, UPDATE_CHECK_CAFILE);
     * any other key is ignored. Nothing is checked here: current() checks them when the check runs.
     * @param array<string, mixed> $values
     */
    public static function configure(array $values): void
    {
        self::$configuredUrl = $values['UPDATE_CHECK_URL'] ?? null;
        self::$configuredCaFile = $values['UPDATE_CHECK_CAFILE'] ?? null;
    }

    /** The source the configuration file names, or the default. Throws \InvalidArgumentException with a fixed reason. */
    public static function current(): self
    {
        return self::fromValues(['UPDATE_CHECK_URL' => self::$configuredUrl, 'UPDATE_CHECK_CAFILE' => self::$configuredCaFile]);
    }

    /** Whether the configuration file names an endpoint of its own (Game Settings says which one is asked). */
    public static function configured(): bool
    {
        return self::$configuredUrl !== null && self::$configuredUrl !== '';
    }

    /**
     * The values checked: UPDATE_CHECK_URL (unset or empty: the default) and UPDATE_CHECK_CAFILE (unset or empty: the
     * system's CAs). Throws \InvalidArgumentException with a fixed reason.
     * @param array<string, mixed> $values
     */
    public static function fromValues(array $values): self
    {
        $url = $values['UPDATE_CHECK_URL'] ?? null;
        if ($url === null || $url === '') $url = self::DEFAULT_URL;
        if (!\is_string($url) || \strlen($url) > 255
            || preg_match('#\Ahttps://([A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])(?::([1-9][0-9]{0,4}))?/repos/([A-Za-z0-9](?:[A-Za-z0-9-]{0,38}))/([A-Za-z0-9._-]{1,100})/releases/latest\z#', $url, $match) !== 1) {
            throw new \InvalidArgumentException('UPDATE_CHECK_URL must be https://HOST/repos/OWNER/REPO/releases/latest, with no user, query or fragment');
        }
        $host = str_starts_with($match[1], '[') ? substr($match[1], 1, -1) : $match[1];
        $ip = filter_var($host, FILTER_VALIDATE_IP) !== false;
        if (str_starts_with($match[1], '[') ? filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false
            : !$ip && preg_match('/\A(?=.{1,253}\z)[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*\z/', $host) !== 1) {
            throw new \InvalidArgumentException('UPDATE_CHECK_URL must name a host name or an IP address');
        }
        $port = $match[2] === '' ? 443 : (int)$match[2];
        if ($port > 65535) throw new \InvalidArgumentException('UPDATE_CHECK_URL must name a port from 1 to 65535');
        if (\in_array($match[4], ['.', '..'], true)) {
            throw new \InvalidArgumentException('UPDATE_CHECK_URL must be https://HOST/repos/OWNER/REPO/releases/latest, with no user, query or fragment');
        }
        $caFile = $values['UPDATE_CHECK_CAFILE'] ?? '';
        if (!\is_string($caFile) || ($caFile !== '' && (!str_starts_with($caFile, '/') || str_contains($caFile, "\0") || !is_file($caFile) || !is_readable($caFile)))) {
            throw new \InvalidArgumentException('UPDATE_CHECK_CAFILE must be an absolute path to a readable file');
        }
        if (!\extension_loaded('openssl')) {
            throw new \InvalidArgumentException('PHP\'s openssl extension is not loaded, so HTTPS is not available');
        }
        return new self(strtolower($host), $port, $match[3], $match[4], $caFile);
    }

    /** The request's path. */
    public function path(): string
    {
        return '/repos/' . $this->owner . '/' . $this->repository . '/releases/latest';
    }

    /** The Host header: the name, or the address in brackets for IPv6, and the port when it is not 443. */
    public function hostHeader(): string
    {
        return (str_contains($this->host, ':') ? '[' . $this->host . ']' : $this->host) . ($this->port === 443 ? '' : ':' . $this->port);
    }

    /** The endpoint, for Game Settings (it holds no secret). */
    public function url(): string
    {
        return 'https://' . $this->hostHeader() . $this->path();
    }

    /** The repository on GitHub whose releases the answer may link, and whose host guide the notice links. */
    public function repositoryUrl(): string
    {
        return 'https://github.com/' . $this->owner . '/' . $this->repository;
    }

    /** The release page a release named $tag must have: https://github.com/OWNER/REPO/releases/tag/TAG. */
    public function releasePage(string $tag): string
    {
        return $this->repositoryUrl() . '/releases/tag/' . $tag;
    }
}
