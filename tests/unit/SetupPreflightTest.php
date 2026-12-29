<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The web setup page's PHP version check (Phase 6 task 32, F4; lib/setup/page.php, resurrection_setup_preflight()). It
 * said "8.4 or 8.5 needed" and passed every PHP from 8.4 up, 8.6 too. Now the supported ones are ok (8.4 and 8.5, and
 * 8.6 since maintenance task 56, issue #57); an older PHP fails, as before; a newer one is a warning ("untested"), and
 * setup may continue, since only a failed check stops it. The version is the preflight's last parameter, PHP_VERSION
 * unless a test passes another.
 */
final class SetupPreflightTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/lib/setup/page.php';
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function versions(): array
    {
        return [
            '8.3 fails' => ['8.3.30', 'fail', '8.3.30 (8.4, 8.5 or 8.6 needed)'],
            '8.4 is ok' => ['8.4.28', 'ok', '8.4.28 (8.4, 8.5 or 8.6 needed)'],
            '8.4.0 is ok' => ['8.4.0', 'ok', '8.4.0 (8.4, 8.5 or 8.6 needed)'],
            '8.5 is ok' => ['8.5.13', 'ok', '8.5.13 (8.4, 8.5 or 8.6 needed)'],
            '8.6 is ok' => ['8.6.0', 'ok', '8.6.0 (8.4, 8.5 or 8.6 needed)'],
            '8.7 is a warning' => ['8.7.0', 'warning', '8.7.0 (untested; Legend of the Green Dragon: Enhanced supports PHP 8.4, 8.5 and 8.6)'],
            '9.0 is a warning' => ['9.0.1', 'warning', '9.0.1 (untested; Legend of the Green Dragon: Enhanced supports PHP 8.4, 8.5 and 8.6)'],
        ];
    }

    #[DataProvider('versions')]
    public function testThePhpVersionCheck(string $version, string $state, string $value): void
    {
        $check = resurrection_setup_preflight('install', '/tmp/rz-preflight/dbconnect.php', '30', 'yes', $version)[0];
        self::assertSame(['label' => 'PHP version', 'value' => $value, 'state' => $state], $check);
    }

    public function testOnlyAnOlderPhpStopsSetup(): void
    {
        // The preflight screen offers Continue unless a check fails (resurrection_setup_screen_preflight()).
        foreach (['8.3.30' => true, '8.4.28' => false, '8.5.13' => false, '8.6.0' => false, '8.7.0' => false] as $version => $stops) {
            $checks = resurrection_setup_preflight('upgrade', '/tmp/rz-preflight/dbconnect.php', '0', 'yes', $version);
            $failed = array_filter($checks, static fn (array $check): bool => $check['state'] === 'fail' && $check['label'] === 'PHP version');
            self::assertSame($stops, $failed !== [], $version);
        }
    }

    public function testTheWarningAsThePageShowsIt(): void
    {
        $html = resurrection_setup_checks_html([resurrection_setup_preflight('install', '/tmp/rz-preflight/dbconnect.php', '30', 'yes', '8.7.0')[0]]);
        self::assertSame('<dl class="rz-setup-checks"><dt>PHP version</dt><dd class="rz-setup-check-warning"><span class="rz-setup-check-word">Check</span>'
            . ' 8.7.0 (untested; Legend of the Green Dragon: Enhanced supports PHP 8.4, 8.5 and 8.6)</dd></dl>', $html);
    }

    /** @return array<string, array{?string, string, string}> server version string, state, value */
    public static function databases(): array
    {
        $tested = 'MariaDB 10.11 or 11.4, or MySQL 8.4';
        return [
            'MariaDB 11.4 is ok' => ['11.4.4-MariaDB-ubu2404', 'ok', 'MariaDB 11.4.4 (tested: ' . $tested . ')'],
            'MariaDB 10.11 is ok' => ['10.11.11-MariaDB-0+deb12u1', 'ok', 'MariaDB 10.11.11 (tested: ' . $tested . ')'],
            'MariaDB 10.11 behind 5.5.5- is ok' => ['5.5.5-10.11.6-MariaDB-0ubuntu0.24.04.1', 'ok', 'MariaDB 10.11.6 (tested: ' . $tested . ')'],
            'MySQL 8.4 is ok' => ['8.4.3', 'ok', 'MySQL 8.4.3 (tested: ' . $tested . ')'],
            'MariaDB 10.6 is a warning' => ['10.6.21-MariaDB', 'warning', 'MariaDB 10.6.21 (untested; Legend of the Green Dragon: Enhanced is tested on ' . $tested . ')'],
            'MariaDB 11.8 is a warning' => ['11.8.2-MariaDB', 'warning', 'MariaDB 11.8.2 (untested; Legend of the Green Dragon: Enhanced is tested on ' . $tested . ')'],
            'MySQL 8.0 is a warning' => ['8.0.40', 'warning', 'MySQL 8.0.40 (untested; Legend of the Green Dragon: Enhanced is tested on ' . $tested . ')'],
            'MySQL 9.1 is a warning' => ['9.1.0', 'warning', 'MySQL 9.1.0 (untested; Legend of the Green Dragon: Enhanced is tested on ' . $tested . ')'],
            'an unreadable version is a warning' => ['unknown', 'warning', 'unknown (untested; Legend of the Green Dragon: Enhanced is tested on ' . $tested . ')'],
            'an empty version is a warning' => ['', 'warning', 'version unknown (untested; Legend of the Green Dragon: Enhanced is tested on ' . $tested . ')'],
            'no connection is a note' => [null, 'info', 'not checked yet: setup has no database details (tested: ' . $tested . ')'],
        ];
    }

    #[DataProvider('databases')]
    public function testTheDatabaseServerCheck(?string $server, string $state, string $value): void
    {
        $checks = resurrection_setup_preflight('upgrade', '/tmp/rz-preflight/dbconnect.php', '30', 'yes', '8.4.28', $server);
        $check = array_values(array_filter($checks, static fn (array $check): bool => $check['label'] === 'Database server'));
        self::assertSame([['label' => 'Database server', 'value' => $value, 'state' => $state]], $check);
    }

    public function testTheDatabaseServerNeverStopsSetup(): void
    {
        // Other versions may work (the host guide), so the line warns at most and setup offers Continue.
        foreach ([null, '', '5.7.44', '10.3.39-MariaDB', '99.0.0-MariaDB', '11.4.4-MariaDB'] as $server) {
            self::assertNotSame('fail', resurrection_setup_database_check($server)['state'], (string)$server);
        }
    }

    public function testTheDatabaseServerLineSitsBeforeHttps(): void
    {
        $labels = array_column(resurrection_setup_preflight('upgrade', '/tmp/rz-preflight/dbconnect.php', '30', 'yes', '8.4.28', '11.4.4-MariaDB'), 'label');
        self::assertSame(['PHP version', 'PHP extensions', 'memory_limit', 'max_execution_time', 'set_time_limit()', 'Configuration file', 'Database server', 'HTTPS'], $labels);
    }

    public function testThisPhpShowsAsBefore(): void
    {
        // CI runs PHP 8.4, 8.5 and 8.6: the page shows them exactly as it did before this check changed.
        $check = resurrection_setup_preflight('install', '/tmp/rz-preflight/dbconnect.php', '30', 'yes')[0];
        self::assertSame(['label' => 'PHP version', 'value' => PHP_VERSION . ' (8.4, 8.5 or 8.6 needed)', 'state' => 'ok'], $check);
    }
}
