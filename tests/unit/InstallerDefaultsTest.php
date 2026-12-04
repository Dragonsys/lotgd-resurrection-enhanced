<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The fresh install's default settings (lib/installer/installer_default_settings.php) name each setting once
 * (Maintenance task 18; docs/MAINT18-20261204.md): 1.1.2's list named instantexp twice, both 0, so PHP kept one entry and
 * the install stored one row either way. The second was removed; the install stores instantexp as before.
 *
 * Its name sorts after FreshInstallTest's, because one test reads the installed database FreshInstallTest leaves.
 */
final class InstallerDefaultsTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> every key the defaults' array literal names, in order, repeats kept */
    private static function keys(): array
    {
        $source = (string)file_get_contents(self::root() . '/lib/installer/installer_default_settings.php');
        $start = strpos($source, '$default_settings = array(');
        self::assertNotFalse($start);
        $end = strpos($source, "\n);\nreturn \$default_settings;", $start);
        self::assertNotFalse($end);
        preg_match_all('/^\t"([^"]+)"=>/m', substr($source, $start, $end - $start), $matches);
        return $matches[1];
    }

    public function testEachDefaultSettingIsNamedOnceAndAFreshInstallStoresInstantexpAsBefore(): void
    {
        $keys = self::keys();
        self::assertGreaterThan(100, count($keys));
        $repeated = array_keys(array_filter(array_count_values($keys), static fn (int $n): bool => $n > 1));
        self::assertSame([], $repeated, 'named more than once in the install\'s default settings');
        self::assertSame(1, count(array_keys($keys, 'instantexp', true)));
        $defaults = (static function (): array {
            if (!defined('LOCATION_FIELDS')) require_once 'lib/constants.php';
            return require self::root() . '/lib/installer/installer_default_settings.php';
        })();
        self::assertSame(count($keys), count($defaults));
        self::assertSame(0, $defaults['instantexp']);
        // The fresh install stores it as before: one row, 0.
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) self::markTestSkipped('Requires disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $pdo = new \PDO('mysql:host=' . explode(':', $host)[0] . ';port=' . (explode(':', $host)[1] ?? '3306') . ';dbname=resurrection_test;charset=utf8mb4',
            (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD'));
        $rows = $pdo->query("SELECT value FROM settings WHERE setting='instantexp'")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['0'], $rows);
    }
}
