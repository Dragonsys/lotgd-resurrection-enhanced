<?php
declare(strict_types=1);
namespace Resurrection;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Resurrection's version: the one place it is set (docs/VERSIONING.md). project.json and docs/VERSIONING.md must say
 * the same (tests/tooling/test_version.py). It is only shown, and it names the Git ref the pages link the documents at
 * (docRef()); whether a database needs an upgrade is decided by its applied upgrade steps (lib/upgrade.php), never by
 * this string.
 */
final class Version
{
    /** MAJOR.MINOR.PATCH, with -dev while developing toward a release and -rc.N for a test build. */
    public const string CURRENT = '1.10.0-dev';

    /** The preserved game this one is built from, exactly as 1.1.2 named itself ($logd_version in common.php). */
    public const string BASE = '1.1.2 Dragonprime Edition';

    /**
     * This modified version's name (maintenance task 28). The footer's version line shows it with the version, as the
     * link to the source (display(), lib/source_link.php; maintenance task 29).
     */
    public const string NAME = 'Resurrection Enhanced';

    /**
     * The Git ref a version's documents are linked at (lib/source_link.php): its tag, `v` and the version, for a
     * release or a test build, and `main` for a -dev version, which is never tagged (Phase 6 task 34).
     */
    public static function docRef(string $version = self::CURRENT): string
    {
        return str_ends_with($version, '-dev') ? 'main' : 'v' . $version;
    }

    /**
     * What the footer's version line links and the home page shows: the name and the version (maintenance task 29). The
     * game it is based on is credited by the original authors' copyright line on every page and on the About page
     * ($logd_version, BASE).
     */
    public static function display(): string
    {
        return self::NAME . ' ' . self::CURRENT;
    }

    /**
     * A version's parts (maintenance task 7): MAJOR, MINOR and PATCH, then its kind (2 for a release, 1 for a test build
     * -rc.N, 0 for a -dev version) and N (0 but for a test build). Null for anything that is not one of the three shapes
     * docs/VERSIONING.md allows; no part has a leading zero or more than nine digits.
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int}|null
     */
    public static function parse(string $version): ?array
    {
        if (preg_match('/\A(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})(?:-(dev|rc\.([1-9][0-9]{0,8})))?\z/', $version, $match) !== 1) {
            return null;
        }
        $kind = ($match[4] ?? '') === '' ? 2 : ($match[4] === 'dev' ? 0 : 1);
        return [(int)$match[1], (int)$match[2], (int)$match[3], $kind, $kind === 1 ? (int)$match[5] : 0];
    }

    /**
     * Whether $version is a release: MAJOR.MINOR.PATCH with no -dev or -rc.N.
     */
    public static function isRelease(string $version): bool
    {
        return (self::parse($version)[3] ?? null) === 2;
    }

    /**
     * Compare two versions (maintenance task 7): below 0 when $a is older, 0 when they are the same, above 0 when $a is
     * newer. MAJOR, MINOR and PATCH are compared as numbers (1.10.0 is newer than 1.9.0); with the same three, a -dev
     * version is older than a test build of them, a test build older than a later one (-rc.1 before -rc.2), and both
     * older than the release: 1.0.0 < 1.1.0-dev < 1.1.0-rc.1 < 1.1.0. Throws \InvalidArgumentException for a string
     * parse() refuses.
     */
    public static function compare(string $a, string $b): int
    {
        $left = self::parse($a);
        $right = self::parse($b);
        if ($left === null || $right === null) throw new \InvalidArgumentException('Not a Resurrection version.');
        return $left <=> $right;
    }
}
