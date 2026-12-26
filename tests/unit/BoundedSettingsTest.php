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
        require_once __DIR__ . '/../../lib/favor_meter.php';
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
        // offered; maintenance task 12 player mail's size and inbox limits and its age (below). LOGINTIMEOUT's and
        // account_mail_hourly's ranges are unchanged.
        // Maintenance task 155 (issue #38) adds pvpminpurse (0 to 100000 gold), the purse below which the PvP target list leaves a player out.
        // Maintenance task 156 (issue #42) adds resurrectionfavor (10 to 1000), the favor Ramius takes for a resurrection.
        self::assertSame(['LOGINTIMEOUT' => [300, 86400], 'account_mail_hourly' => [10, 1000],
            'signin_fail_pair' => [3, 100], 'signin_fail_address' => [5, 1000], 'signin_fail_account' => [20, 1000],
            'signup_hourly' => [1, 100], 'comment_post_limit' => [1, 100], 'comment_post_window' => [10, 3600],
            'mail_send_limit' => [1, 100], 'mail_send_window' => [60, 86400],
            'gravefightsperday' => [1, 100], 'pvptimeout' => [60, 86400], 'pvpminpurse' => [0, 100000],
            'resurrectionfavor' => [10, 1000],
            'mailsizelimit' => [1, 65535], 'inboxlimit' => [1, 10000], 'oldmail' => [1, 3650]], resurrection_bounded_settings());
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

    /**
     * Maintenance task 156 (issue #42): resurrectionfavor, the favor Ramius takes for a resurrection, is declared once with
     * the game's bounds and the old price (100) as its default, and read inside 10 to 1000 whatever the row holds. The
     * helper the whole game asks for the price holds the same, and falls back to 100 when nothing is stored.
     */
    public function testTheResurrectionFavorPriceIsOfferedAndReadInsideItsBounds(): void
    {
        global $settings;
        $source = (string)file_get_contents(__DIR__ . '/../../lib/configuration_descriptors.php');
        self::assertStringContainsString('"resurrectionfavor"=>"Favor a resurrection costs,".$bounded(\'resurrectionfavor\').\'|100\',', $source);
        self::assertSame(1, substr_count($source, '"resurrectionfavor"=>'));
        self::assertStringContainsString("'resurrectionfavor' => '100'", $source, 'the form shows 100 when no row is stored');
        $schema = SettingDescriptor::declare(['resurrectionfavor' => 'Favor a resurrection costs,int,10,1000|100']);
        self::assertSame([10, 1000, true, '100'], [$schema['resurrectionfavor']['min'], $schema['resurrectionfavor']['max'], $schema['resurrectionfavor']['bounded'], $schema['resurrectionfavor']['default']]);
        foreach (['0', '9', '1001', '-100'] as $value) {
            try {
                SettingDescriptor::patch($schema, ['resurrectionfavor' => $value]);
                self::fail('Accepted ' . $value);
            } catch (\InvalidArgumentException $error) {
                self::assertSame(SettingDescriptor::OUT_OF_BOUNDS, $error->getCode(), $value);
            }
        }
        foreach (['10', '100', '1000'] as $value) self::assertSame(['resurrectionfavor' => $value], SettingDescriptor::patch($schema, ['resurrectionfavor' => $value]));
        $saved = $settings ?? null;
        try {
            foreach (['0' => 10, '9' => 10, '10' => 10, '100' => 100, '250' => 250, '1000' => 1000, '1001' => 1000, '999999' => 1000, '' => 10, 'x' => 10] as $stored => $read) {
                $settings = ['resurrectionfavor' => (string)$stored];
                self::assertSame($read, getsetting('resurrectionfavor', 100), 'stored ' . var_export((string)$stored, true));
                self::assertSame($read, resurrection_resurrection_cost(), 'the price the game asks for, stored ' . var_export((string)$stored, true));
            }
            $settings = ['resurrectionfavor' => '100'];
            self::assertSame(RESURRECTION_RESURRECTION_COST_DEFAULT, resurrection_resurrection_cost());
            self::assertSame(100, RESURRECTION_RESURRECTION_COST_DEFAULT);
        } finally {
            $settings = $saved;
        }
    }

    /**
     * Maintenance task 156 (issue #42): nointerest is a yes/no switch, off by default, declared once.
     */
    public function testTheNoInterestSwitchIsOfferedAndOffByDefault(): void
    {
        global $settings;
        $source = (string)file_get_contents(__DIR__ . '/../../lib/configuration_descriptors.php');
        self::assertSame(1, substr_count($source, '"nointerest"=>'));
        self::assertStringContainsString('"nointerest"=>"The bank pays no interest and charges none on debt,bool",', $source);
        self::assertStringContainsString("'nointerest' => '0'", $source, 'the form shows No when no row is stored');
        self::assertArrayNotHasKey('nointerest', resurrection_bounded_settings());
        $saved = $settings ?? null;
        try {
            foreach (['0' => false, '' => false, '1' => true, '2' => true] as $stored => $expected) {
                $settings = ['nointerest' => (string)$stored];
                self::assertSame($expected, resurrection_no_interest(), 'stored ' . var_export((string)$stored, true));
            }
        } finally {
            $settings = $saved;
        }
    }

    /**
     * Maintenance task 12: player mail's limits are bounded to the values player mail always worked with
     * (lib/player_mail.php refuses to send or read mail with any other, so a 0 saved from the form stopped player mail),
     * and oldmail is at least 1 day and at most 3650: 0 deleted all player mail at the next daily run. Each is declared
     * once with the game's bounds; a stored value outside them reads as the nearest end where the game reads it through
     * getsetting(), so an install that stored oldmail 0 now keeps mail a day.
     */
    public function testPlayerMailLimitsAndOldMailAreDeclaredAndReadInsideTheirBounds(): void
    {
        global $settings;
        $source = (string)file_get_contents(__DIR__ . '/../../lib/configuration_descriptors.php');
        foreach (['"mailsizelimit"=>"Longest player mail in bytes,".$bounded(\'mailsizelimit\'),',
            '"inboxlimit"=>"Most messages in an inbox,".$bounded(\'inboxlimit\'),',
            '"oldmail"=>"Delete player mail older than this many days,".$bounded(\'oldmail\'),'] as $declaration) {
            self::assertStringContainsString($declaration, $source);
        }
        foreach (['mailsizelimit', 'inboxlimit', 'oldmail'] as $key) self::assertSame(1, substr_count($source, '"' . $key . '"=>'), $key);
        $schema = SettingDescriptor::declare(['mailsizelimit' => 'Longest player mail in bytes,int,1,65535',
            'inboxlimit' => 'Most messages in an inbox,int,1,10000', 'oldmail' => 'Delete player mail older than this many days,int,1,3650']);
        foreach (['mailsizelimit' => ['0', '65536', '-1'], 'inboxlimit' => ['0', '10001'], 'oldmail' => ['0', '3651', '-14']] as $key => $outside) {
            foreach ($outside as $value) {
                try {
                    SettingDescriptor::patch($schema, [$key => $value]);
                    self::fail('Accepted ' . $key . ' ' . $value);
                } catch (\InvalidArgumentException $error) {
                    self::assertSame(SettingDescriptor::OUT_OF_BOUNDS, $error->getCode(), $key . ' ' . $value);
                }
            }
        }
        self::assertSame(['mailsizelimit' => '65535', 'inboxlimit' => '1', 'oldmail' => '3650'],
            SettingDescriptor::patch($schema, ['mailsizelimit' => '65535', 'inboxlimit' => '1', 'oldmail' => '3650']));
        $saved = $settings ?? null;
        try {
            $cases = ['oldmail' => ['0' => 1, '1' => 1, '14' => 14, '3650' => 3650, '99999' => 3650, '-3' => 1],
                'inboxlimit' => ['0' => 1, '50' => 50, '20000' => 10000], 'mailsizelimit' => ['0' => 1, '1024' => 1024, '70000' => 65535]];
            foreach ($cases as $key => $reads) {
                foreach ($reads as $stored => $read) {
                    $settings = [$key => (string)$stored];
                    self::assertSame($read, getsetting($key, 14), $key . ' stored ' . var_export((string)$stored, true));
                }
            }
        } finally {
            $settings = $saved;
        }
        // The readers are unchanged: daily maintenance and the inbox read oldmail through getsetting(), and player mail
        // reads its two limits from the table and refuses to work outside the same ranges, as before.
        $root = __DIR__ . '/../../';
        self::assertStringContainsString('strtotime("-".getsetting("oldmail",14)."days")', (string)file_get_contents($root . 'lib/newday/newday_runonce.php'));
        self::assertStringContainsString("getsetting('inboxlimit',50),getsetting(\"oldmail\",14)", (string)file_get_contents($root . 'lib/mail/case_default.php'));
        self::assertStringContainsString("foreach (['mailsizelimit'=>65535,'inboxlimit'=>10000,'onlyunreadmails'=>1] as \$key=>\$max) {", (string)file_get_contents($root . 'lib/player_mail.php'));
    }
}
