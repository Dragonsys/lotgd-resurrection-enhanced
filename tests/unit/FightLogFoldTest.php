<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The battle log's folding of ordinary rounds, without a page (maintenance task 93, issue #34): which rounds count as
 * ordinary, how lib/battle.php records its own lines, and what the preference reads as. FightLogSummaryTest plays real fights.
 */
final class FightLogFoldTest extends TestCase
{
    /** @var mixed */
    private $savedBattle;
    /** @var mixed */
    private $savedOutput;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../lib/battle_view.php';
    }

    protected function setUp(): void
    {
        $this->savedBattle = $GLOBALS['resurrection_battle'] ?? null;
        $this->savedOutput = $GLOBALS['output'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['resurrection_battle'] = $this->savedBattle;
        $GLOBALS['output'] = $this->savedOutput;
    }

    /** On unless stored as 0 (or empty, false): a missing preference, a damaged map and every other value fold. */
    public function testThePreferenceIsOnUnlessStoredAsOff(): void
    {
        self::assertTrue(\resurrection_battle_summary_on(null));
        self::assertTrue(\resurrection_battle_summary_on([]));
        self::assertTrue(\resurrection_battle_summary_on(['fightsummary' => '1']));
        self::assertTrue(\resurrection_battle_summary_on(['fightsummary' => 1]));
        self::assertTrue(\resurrection_battle_summary_on(['fightsummary' => 'junk']));
        self::assertFalse(\resurrection_battle_summary_on(['fightsummary' => '0']));
        self::assertFalse(\resurrection_battle_summary_on(['fightsummary' => 0]));
        self::assertFalse(\resurrection_battle_summary_on(['fightsummary' => false]));
    }

    /** The recorded lines are matched by their words, each once; the totals are the damage dealt and taken. */
    public function testARoundOfRecordedLinesIsOrdinaryWithItsTotals(): void
    {
        $trace = [
            ['kind' => 'dealt', 'amount' => 12, 'key' => false, 'text' => 'You hit a goblin for 12 points of damage!'],
            ['kind' => 'taken', 'amount' => 5, 'key' => false, 'text' => 'a goblin hits you for 5 points of damage!'],
        ];
        $lines = ['<span class="a">You hit a goblin for <span>12</span> points of damage!</span>', 'a goblin hits you for 5 points of damage!'];
        self::assertSame(['dealt' => 12, 'taken' => 5], \resurrection_battle_ordinary($lines, $trace));
        $misses = [['kind' => 'miss', 'amount' => 0, 'key' => false, 'text' => 'You try to hit a goblin but MISS!']];
        self::assertSame(['dealt' => 0, 'taken' => 0], \resurrection_battle_ordinary(['You try to hit a goblin but MISS!'], $misses));
    }

    /** A line nobody recorded (a module's, a buff's, a power move) keeps its round whole; so does one the fight turned on. */
    public function testAnyOtherLineKeepsTheRoundUnfolded(): void
    {
        $trace = [['kind' => 'dealt', 'amount' => 12, 'key' => false, 'text' => 'You hit a goblin for 12 points of damage!']];
        self::assertNull(\resurrection_battle_ordinary(['You hit a goblin for 12 points of damage!', 'A module says hello.'], $trace), 'a module line');
        self::assertNull(\resurrection_battle_ordinary(['A module says hello.', 'You hit a goblin for 12 points of damage!'], $trace), 'a module line first');
        self::assertNull(\resurrection_battle_ordinary(['You execute a power move!!!', 'You hit a goblin for 12 points of damage!'], $trace), 'a power move');
        // A module that prints the same words as a recorded line is one more line, not the recorded one.
        self::assertNull(\resurrection_battle_ordinary(['You hit a goblin for 12 points of damage!', 'You hit a goblin for 12 points of damage!'], $trace), 'the same words twice');
        self::assertNull(\resurrection_battle_ordinary([], []), 'a round with no line');
        self::assertNull(\resurrection_battle_ordinary(['You hit a goblin for 12 points of damage!'], []), 'nothing recorded');
        $key = [['kind' => 'dealt', 'amount' => 12, 'key' => true, 'text' => 'You hit a goblin for 12 points of damage!']];
        self::assertNull(\resurrection_battle_ordinary(['You hit a goblin for 12 points of damage!'], $key), 'the blow that ends the fight');
    }

    /** lib/battle.php records the line it just printed, in the round under way, as ordinary; nothing outside a round. */
    public function testTheTraceRecordsTheLinePrintedSinceTheMark(): void
    {
        $GLOBALS['output'] = '<div>earlier</div>';
        $GLOBALS['resurrection_battle'] = ['phase' => 2, 'trace' => []];
        $mark = \resurrection_battle_mark();
        self::assertSame(18, $mark);
        $GLOBALS['output'] .= "<span class='x'>You hit a <b>goblin</b> for 7 points of damage!</span><br>\n";
        \resurrection_battle_trace('dealt', 7, $mark, true);
        self::assertSame([2 => [['kind' => 'dealt', 'amount' => 7, 'key' => true, 'text' => 'You hit a goblin for 7 points of damage!']]],
            $GLOBALS['resurrection_battle']['trace']);
        // Two lines since the mark, or none: not recorded.
        $GLOBALS['output'] .= "one<br>\ntwo<br>\n";
        \resurrection_battle_trace('dealt', 1, $mark + 70);
        \resurrection_battle_trace('dealt', 1, strlen((string)$GLOBALS['output']));
        self::assertCount(1, $GLOBALS['resurrection_battle']['trace'][2]);
        // Not in a round (the opening lines, the result): not recorded.
        $GLOBALS['resurrection_battle']['phase'] = 'after';
        \resurrection_battle_trace('dealt', 1, 0);
        self::assertCount(1, $GLOBALS['resurrection_battle']['trace']);
        $GLOBALS['resurrection_battle'] = null;
        \resurrection_battle_trace('dealt', 1, 0);
        self::assertNull($GLOBALS['resurrection_battle']);
    }

    /** lib/battle.php records its six ordinary lines (hits, misses, ripostes), and only those: not a power move. */
    public function testBattlePhpRecordsOnlyThePlainHitsMissesAndRipostes(): void
    {
        $source = (string)file_get_contents(__DIR__ . '/../../lib/battle.php');
        self::assertSame(6, substr_count($source, 'resurrection_battle_trace('));
        foreach (['miss' => 1, 'foemiss' => 1, 'dealt' => 2, 'taken' => 2] as $kind => $times) { self::assertSame($times, substr_count($source, "resurrection_battle_trace('$kind'"), $kind); }
        self::assertSame(6, substr_count($source, '$mark = resurrection_battle_mark();'));
        self::assertSame(0, substr_count($source, "resurrection_battle_trace('power"));
    }
}
