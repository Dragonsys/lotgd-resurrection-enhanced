<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Http\SettingDescriptor;

/**
 * Settings the game reads only inside a range (Phase 6 task 8): LOGINTIMEOUT is held to 300..86400 seconds whatever
 * the settings table stores, and Game Settings declares the same bounds, so a value outside them is refused with one
 * line saying why. docs/PHASE6-TASK8-20261112.md.
 */
final class BoundedSettingsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../lib/settings.php';
        require_once __DIR__ . '/../../src/Http/SettingDescriptor.php';
    }

    public function testLoginTimeoutIsReadInsideItsBoundsWhateverTheRowHolds(): void
    {
        global $settings;
        $saved = $settings ?? null;
        try {
            $cases = ['0' => 300, '1' => 300, '-900' => 300, '299' => 300, '300' => 300, '900' => 900, '86400' => 86400,
                '86401' => 86400, '999999999' => 86400, '' => 300, 'never' => 300];
            foreach ($cases as $stored => $read) {
                $settings = ['LOGINTIMEOUT' => (string)$stored, 'maxonline' => '0'];
                self::assertSame($read, getsetting('LOGINTIMEOUT', 900), 'stored ' . var_export((string)$stored, true));
            }
            self::assertSame('0', getsetting('maxonline', 10), 'other settings read as before');
        } finally {
            $settings = $saved;
        }
        // Phase 6 task 13a adds account_mail_hourly (10 to 1000 mails an hour); task 18 the three sign-in limits
        // (lib/signin_throttle.php); maintenance task 4 the limits on sign-ups, comments and player mail
        // (lib/abuse_limits.php); maintenance task 11 gravefightsperday and pvptimeout, which code read but the form never
        // offered. LOGINTIMEOUT's and account_mail_hourly's ranges are unchanged.
        self::assertSame(['LOGINTIMEOUT' => [300, 86400], 'account_mail_hourly' => [10, 1000],
            'signin_fail_pair' => [3, 100], 'signin_fail_address' => [5, 1000], 'signin_fail_account' => [20, 1000],
            'signup_hourly' => [1, 100], 'comment_post_limit' => [1, 100], 'comment_post_window' => [10, 3600],
            'mail_send_limit' => [1, 100], 'mail_send_window' => [60, 86400],
            'gravefightsperday' => [1, 100], 'pvptimeout' => [60, 86400]], resurrection_bounded_settings());
        self::assertSame('abc', resurrection_bounded_setting('maxonline', 'abc'));
    }

    public function testABoundedDeclarationRefusesAValueOutsideItWithOneLine(): void
    {
        $schema = SettingDescriptor::declare(['LOGINTIMEOUT' => 'Seconds of inactivity before auto-logoff,int,300,86400',
            'motditems' => 'How many items should be shown on the motdlist,int']);
        self::assertSame([300, 86400, true], [$schema['LOGINTIMEOUT']['min'], $schema['LOGINTIMEOUT']['max'], $schema['LOGINTIMEOUT']['bounded']]);
        self::assertArrayNotHasKey('bounded', $schema['motditems'], 'an int without bounds is as before');
        foreach (['0', '299', '86401', '-1'] as $value) {
            try {
                SettingDescriptor::patch($schema, ['LOGINTIMEOUT' => $value]);
                self::fail('Accepted ' . $value);
            } catch (\InvalidArgumentException $error) {
                self::assertSame(SettingDescriptor::OUT_OF_BOUNDS, $error->getCode());
                self::assertSame('Not saved: "Seconds of inactivity before auto-logoff" must be a whole number from 300 to 86400.', $error->getMessage());
            }
        }
        foreach (['abc', '9.5', ''] as $value) {
            try {
                SettingDescriptor::patch($schema, ['LOGINTIMEOUT' => $value]);
                self::fail('Accepted ' . $value);
            } catch (\InvalidArgumentException $error) {
                self::assertNotSame(SettingDescriptor::OUT_OF_BOUNDS, $error->getCode(), 'not a number is refused as before');
            }
        }
        self::assertSame(['LOGINTIMEOUT' => '300', 'motditems' => '0'], SettingDescriptor::patch($schema, ['LOGINTIMEOUT' => '300', 'motditems' => '0']));
        self::assertSame(['LOGINTIMEOUT' => '86400'], SettingDescriptor::patch($schema, ['LOGINTIMEOUT' => '86400']));
        foreach (['x,int,9,1', 'x,int,a,5'] as $declaration) {
            try {
                SettingDescriptor::declare(['x' => $declaration]);
                self::fail('Accepted bounds ' . $declaration);
            } catch (\DomainException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testGameSettingsDeclaresLoginTimeoutWithTheGamesBounds(): void
    {
        $source = (string)file_get_contents(__DIR__ . '/../../lib/configuration_descriptors.php');
        // Maintenance task 11: the label says what it does; the bounds are the same.
        self::assertStringContainsString('"LOGINTIMEOUT"=>"Sign players out after this many idle seconds,int,".implode(\',\', resurrection_bounded_settings()[\'LOGINTIMEOUT\']),', $source);
        self::assertSame(1, substr_count($source, '"LOGINTIMEOUT"=>'));
    }

    /**
     * Maintenance task 11: gravefightsperday and pvptimeout, which code read (lib/newday_daily_outcomes.php,
     * lib/ramius_outcomes.php, lib/pvplist.php) but Game Settings never offered, are declared once with the game's bounds
     * and the code's own defaults (10 and 600), and read inside those bounds whatever the row holds.
     */
    public function testGraveyardFightsAndTheAttackTimeoutAreOfferedAndReadInsideTheirBounds(): void
    {
        global $settings;
        $source = (string)file_get_contents(__DIR__ . '/../../lib/configuration_descriptors.php');
        self::assertStringContainsString('"gravefightsperday"=>"Graveyard fights per day,".$bounded(\'gravefightsperday\').\'|10\',', $source);
        self::assertStringContainsString('"pvptimeout"=>"Seconds a player is safe after being attacked,".$bounded(\'pvptimeout\').\'|600\',', $source);
        self::assertStringContainsString("\$bounded=static fn (string \$key): string => 'int,'.implode(',', resurrection_bounded_settings()[\$key]);", $source);
        foreach (['gravefightsperday', 'pvptimeout'] as $key) self::assertSame(1, substr_count($source, '"' . $key . '"=>'), $key);
        $schema = SettingDescriptor::declare(['gravefightsperday' => 'Graveyard fights per day,int,1,100|10', 'pvptimeout' => 'Seconds a player is safe after being attacked,int,60,86400|600']);
        self::assertSame([1, 100, true, '10'], [$schema['gravefightsperday']['min'], $schema['gravefightsperday']['max'], $schema['gravefightsperday']['bounded'], $schema['gravefightsperday']['default']]);
        self::assertSame([60, 86400, true, '600'], [$schema['pvptimeout']['min'], $schema['pvptimeout']['max'], $schema['pvptimeout']['bounded'], $schema['pvptimeout']['default']]);
        foreach (['gravefightsperday' => ['0', '101'], 'pvptimeout' => ['59', '86401']] as $key => $outside) {
            foreach ($outside as $value) {
                try {
                    SettingDescriptor::patch($schema, [$key => $value]);
                    self::fail('Accepted ' . $key . ' ' . $value);
                } catch (\InvalidArgumentException $error) {
                    self::assertSame(SettingDescriptor::OUT_OF_BOUNDS, $error->getCode(), $key . ' ' . $value);
                }
            }
        }
        $saved = $settings ?? null;
        try {
            $cases = ['gravefightsperday' => ['0' => 1, '10' => 10, '100' => 100, '500' => 100, '' => 1],
                'pvptimeout' => ['0' => 60, '600' => 600, '86400' => 86400, '999999' => 86400, 'x' => 60]];
            foreach ($cases as $key => $reads) {
                foreach ($reads as $stored => $read) {
                    $settings = [$key => (string)$stored];
                    self::assertSame($read, getsetting($key, 0), $key . ' stored ' . var_export((string)$stored, true));
                }
            }
        } finally {
            $settings = $saved;
        }
        // The readers are unchanged: each still asks for the code's own default.
        $root = __DIR__ . '/../../';
        self::assertStringContainsString('getsetting("gravefightsperday",10)', (string)file_get_contents($root . 'lib/newday_daily_outcomes.php'));
        self::assertStringContainsString('getsetting("gravefightsperday",10)', (string)file_get_contents($root . 'lib/ramius_outcomes.php'));
        self::assertStringContainsString('getsetting("pvptimeout",600)', (string)file_get_contents($root . 'lib/pvplist.php'));
    }
}
