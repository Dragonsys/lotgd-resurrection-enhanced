<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The forest event streak (maintenance task 88, issue #36; lib/forest_event_streak.php): the chance rule, the count's
 * steps, and the balance of the defaults against the fixed chance 1.1.2 used (docs/MAINT88-20261214.md quotes the
 * numbers this test pins). The real search over HTTP is tests/tooling/test_web_application.py
 * (test_forest_event_streak_http).
 */
final class ForestEventStreakTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
        chdir(dirname(__DIR__, 2));
        require_once 'lib/forest_event_streak.php';
    }

    public function testTheDefaultsAreTheOnesTheInstallerAndTheStepStore(): void
    {
        foreach (['lib/installer/installer_default_settings.php', 'upgrades/0015-forest-event-streak.php'] as $file) {
            $source = (string)file_get_contents($file);
            self::assertMatchesRegularExpression('/foreststreakstart[\'"]\s*=>\s*[\'"]?10\b/', $source, $file);
            self::assertMatchesRegularExpression('/foreststreakstep[\'"]\s*=>\s*[\'"]?3\b/', $source, $file);
        }
        // The search reads them with the same defaults (GameSettingsDefaultsTest holds Game Settings' to them too).
        $search = (string)file_get_contents('lib/forest_encounter.php');
        self::assertStringContainsString('(int)getsetting("foreststreakstart", 10), (int)getsetting("foreststreakstep", 3)', $search);
    }

    public function testTheChanceIsTheBaseUntilTheStreakPassesItsStartThenRisesByTheStep(): void
    {
        $rule = static fn (int $dry): int => resurrection_forest_event_chance(15, $dry, 10, 3);
        // Up to and including the start, the base; each search past it adds the step.
        foreach ([0, 1, 5, 9, 10] as $dry) self::assertSame(15, $rule($dry), "dry $dry");
        self::assertSame(18, $rule(11));
        self::assertSame(21, $rule(12));
        self::assertSame(45, $rule(20));
        // It stops at 100 (15 + 3 * 29 = 102 at the 39th), and stays there.
        self::assertSame(99, $rule(38));
        self::assertSame(100, $rule(39));
        self::assertSame(100, $rule(1000));
        // A step of 0 keeps the chance fixed; a start of 0 raises it from the first search with no event.
        self::assertSame(15, resurrection_forest_event_chance(15, 500, 10, 0));
        self::assertSame([15, 18, 21], [resurrection_forest_event_chance(15, 0, 0, 3), resurrection_forest_event_chance(15, 1, 0, 3), resurrection_forest_event_chance(15, 2, 0, 3)]);
    }

    public function testAHostThatTurnedEventsOffKeepsThemOffAndOutOfRangeValuesAreCut(): void
    {
        foreach ([0, 5, 100, 5000] as $dry) self::assertSame(0, resurrection_forest_event_chance(0, $dry, 0, 100), "dry $dry");
        // Base 100 stays 100. A base outside 0 to 100, a negative count, start or step is cut to the nearest end.
        self::assertSame(100, resurrection_forest_event_chance(100, 0, 10, 3));
        self::assertSame(100, resurrection_forest_event_chance(250, 0, 10, 3));
        self::assertSame(0, resurrection_forest_event_chance(-5, 50, 10, 3));
        self::assertSame(15, resurrection_forest_event_chance(15, -7, 10, 3));
        self::assertSame(15, resurrection_forest_event_chance(15, 20, 10, -3));
        self::assertSame(30, resurrection_forest_event_chance(15, 5, -2, 3));
    }

    public function testTheCountGrowsWithEachSearchWithNoEventAndAnEventSetsItBack(): void
    {
        self::assertSame(1, resurrection_forest_streak_next(0, false));
        self::assertSame(8, resurrection_forest_streak_next(7, false));
        self::assertSame(0, resurrection_forest_streak_next(7, true));
        self::assertSame(0, resurrection_forest_streak_next(0, true));
        // The count stops at its limit, far past the search where the chance has reached 100.
        self::assertSame(RESURRECTION_FOREST_STREAK_COUNT_LIMIT, resurrection_forest_streak_next(RESURRECTION_FOREST_STREAK_COUNT_LIMIT, false));
        self::assertSame(1, resurrection_forest_streak_next(-4, false));
    }

    public function testTheSearchRunsThroughTheRuleAndKeepsTheCountPerAccount(): void
    {
        $source = (string)file_get_contents('lib/forest_encounter.php');
        self::assertStringContainsString("resurrection_forest_event_chance((int)getsetting(\"forestchance\", 15), \$dry,", $source);
        self::assertStringContainsString("module_events(\"forest\", \$eventChance, false, true)", $source);
        self::assertStringContainsString("\$session['user']['forestdry'] = resurrection_forest_streak_next(\$dry, \$eventDrawn);", $source);
        // The draw is no longer made with the bare setting.
        self::assertStringNotContainsString('module_events("forest", getsetting("forestchance", 15)', $source);
    }

    /**
     * The mean events per 100 searches and the dry runs (searches with no event between two events), exactly, for a
     * rule: the chance of the k-th search after an event is $chance(k), k from 0.
     *
     * @param callable(int): int $chance
     * @return array{mean: float, p95: int, p99: int}
     */
    private static function exact(callable $chance): array
    {
        $alive = 1.0;      // the chance the run is still going before search k
        $meanGap = 0.0;    // searches from one event to the next, on average
        $reached = 0.0;    // the chance the dry run ended at k or sooner
        $p95 = $p99 = null;
        for ($k = 0; $alive > 1e-13; $k++) {
            $p = $chance($k) / 100;
            $meanGap += $alive;
            $reached += $alive * $p;
            $p95 ??= ($reached >= 0.95 ? $k : null);
            $p99 ??= ($reached >= 0.99 ? $k : null);
            $alive *= 1 - $p;
        }
        return ['mean' => round(100 / $meanGap, 2), 'p95' => $p95, 'p99' => $p99];
    }

    /**
     * 1,000,000 searches with a seeded generator, each drawn as module_events() draws it (a whole number from 1 to 100
     * at most the chance): events per 100 searches and the longest dry streak.
     *
     * @param callable(int): int $chance
     * @return array{mean: float, longest: int}
     */
    private static function simulated(callable $chance): array
    {
        mt_srand(88);
        $events = $dry = $longest = 0;
        for ($search = 0; $search < 1000000; $search++) {
            if (mt_rand(1, 100) <= $chance($dry)) { $events++; $dry = 0; } else { $dry++; $longest = max($longest, $dry); }
        }
        return ['mean' => round($events / 10000, 2), 'longest' => $longest];
    }

    /** The default forestchance, 15, with 1.1.2's fixed chance and with the new rule at its defaults. */
    public function testTheDefaultsCutTheLongDryStreaksAndKeepTheAverageClose(): void
    {
        $fixed = static fn (int $dry): int => 15;
        $rule = static fn (int $dry): int => resurrection_forest_event_chance(15, $dry, 10, 3);
        $old = self::exact($fixed);
        $new = self::exact($rule);
        // Exactly: of the dry runs (the searches with no event before an event), 95 in 100 are no longer than 18 searches
        // with the fixed chance and 15 under the rule, and 99 in 100 are no longer than 28 and 19.
        self::assertSame(['mean' => 15.0, 'p95' => 18, 'p99' => 28], $old);
        self::assertSame(['mean' => 16.08, 'p95' => 15, 'p99' => 19], $new);
        // The average moves by well under a tenth: 7 percent more events.
        self::assertLessThan(1.1, $new['mean'] / $old['mean']);
        self::assertGreaterThan(1.0, $new['mean'] / $old['mean']);
        // Over a million searches: the longest dry streak the fixed chance leaves, and the rule's.
        $oldRun = self::simulated($fixed);
        $newRun = self::simulated($rule);
        self::assertSame(['mean' => 14.98, 'longest' => 76], $oldRun);
        self::assertSame(['mean' => 16.07, 'longest' => 28], $newRun);
        self::assertLessThan($oldRun['longest'], $newRun['longest']);
    }

    /** The rule with its step at 0 is 1.1.2's fixed chance, whatever the start. */
    public function testAStepOfZeroIsTheFixedChanceOfOldAtAnyBase(): void
    {
        foreach ([1, 15, 50, 100] as $base) {
            foreach ([0, 10, 40] as $start) {
                $rule = static fn (int $dry): int => resurrection_forest_event_chance($base, $dry, $start, 0);
                for ($dry = 0; $dry < 200; $dry += 7) self::assertSame($base, $rule($dry));
            }
        }
    }
}
