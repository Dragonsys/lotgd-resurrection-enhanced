<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\PreferenceState;

/**
 * The health floor for automatic fighting (maintenance task 90, issue #32): the preference's reading, the comparison and
 * the stored preference's check. The fights themselves are FightStopHealthTest's.
 */
final class FightStopFloorTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!defined('RESURRECTION_ENTRY')) { define('RESURRECTION_ENTRY', true); }
        require_once __DIR__ . '/../../lib/extended-battle.php';
    }

    public function testThePreferenceReadsAsAWholePercentFromOneToNinetyNine(): void
    {
        foreach ([[['fightstophealth' => '30'], 30], [['fightstophealth' => 30], 30], [['fightstophealth' => '5'], 5],
            [['fightstophealth' => '99'], 99], [['fightstophealth' => '1'], 1]] as [$prefs, $percent]) {
            self::assertSame($percent, resurrection_fight_stop_percent($prefs), json_encode($prefs));
        }
        // Off, missing, or anything that is not a whole percent: no floor.
        foreach ([['fightstophealth' => '0'], ['fightstophealth' => 0], [], ['language' => 'en'], ['fightstophealth' => ''],
            ['fightstophealth' => '100'], ['fightstophealth' => 100], ['fightstophealth' => -5], ['fightstophealth' => '-5'],
            ['fightstophealth' => '12.5'], ['fightstophealth' => 12.5], ['fightstophealth' => 'abc'], ['fightstophealth' => true],
            ['fightstophealth' => null], ['fightstophealth' => ['30']], ['fightstophealth' => '030'], ['fightstophealth' => " 30"]] as $prefs) {
            self::assertSame(0, resurrection_fight_stop_percent($prefs), json_encode($prefs));
        }
        foreach ([null, '', 'a:0:{}', 5, false] as $prefs) { self::assertSame(0, resurrection_fight_stop_percent($prefs)); }
    }

    public function testBelowTheFloorIsStrictlyBelowAndOnlyForAPlayerWhoIsStillStanding(): void
    {
        // 20 percent of 100 is 20: 20 stays, 19 stops.
        self::assertFalse(resurrection_fight_below_floor(20, 100, 20));
        self::assertTrue(resurrection_fight_below_floor(19, 100, 20));
        // 25 percent of 70 is 17.5: 18 stays, 17 stops (no rounding in the player's favour or against).
        self::assertFalse(resurrection_fight_below_floor(18, 70, 25));
        self::assertTrue(resurrection_fight_below_floor(17, 70, 25));
        self::assertFalse(resurrection_fight_below_floor(100, 100, 99));
        self::assertTrue(resurrection_fight_below_floor(98, 100, 99));
        // Off, no maximum, at or under 0 hitpoints (the fight's own ending is the result), and above the maximum: no stop.
        self::assertFalse(resurrection_fight_below_floor(1, 100, 0));
        self::assertFalse(resurrection_fight_below_floor(1, 0, 50));
        self::assertFalse(resurrection_fight_below_floor(0, 100, 50));
        self::assertFalse(resurrection_fight_below_floor(-3, 100, 50));
        self::assertFalse(resurrection_fight_below_floor(150, 100, 50));
    }

    public function testTheStoredPreferenceMustBeAWholePercent(): void
    {
        foreach (['0', '1', '10', '25', '99', 0, 30, 99] as $value) {
            self::assertSame(['fightstophealth' => $value], PreferenceState::map(['fightstophealth' => $value]), (string)$value);
        }
        foreach (['', '100', '-1', '007', '12.5', 'abc', ' 5', '5 ', 100, -1, 12.5, 30.0, true, false] as $value) {
            try { PreferenceState::map(['fightstophealth' => $value]); self::fail('Accepted ' . var_export($value, true)); }
            catch (\DomainException) { self::assertTrue(true); }
        }
        // An account that never set it (every account made before this task) still reads.
        self::assertSame([], PreferenceState::read(serialize([])));
        self::assertSame(['fightstophealth' => '50'], PreferenceState::read(serialize(['fightstophealth' => '50'])));
    }

    public function testBattleChecksTheFloorAfterEachRoundOfTheLoopAndOnlyWhenTheFightWouldGoOn(): void
    {
        $source = (string)file_get_contents(__DIR__ . '/../../lib/battle.php');
        $decrement = strpos($source, "if (\$count != -1) \$count--;");
        $check = strpos($source, 'resurrection_fight_below_floor(');
        $loopEnd = strpos($source, '} while ($count > 0 || $count == -1);');
        self::assertNotFalse($decrement);
        self::assertNotFalse($check);
        self::assertNotFalse($loopEnd);
        self::assertTrue($decrement < $check && $check < $loopEnd, 'the check is in the round loop, after the count is taken down');
        self::assertSame(1, substr_count($source, 'resurrection_fight_below_floor('), 'one check, for every fight that uses lib/battle.php');
        $condition = substr($source, (int)strrpos(substr($source, 0, $check), 'if ('), $check - (int)strrpos(substr($source, 0, $check), 'if ('));
        foreach (['$count > 0 || $count == -1', '!$victory', '!$defeat', "\$session['user']['alive']"] as $needle) {
            self::assertStringContainsString($needle, $condition, $needle);
        }
    }
}
