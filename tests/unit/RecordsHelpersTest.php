<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 17 (docs/MAINT17-20261203.md): the helpers behind Game and Records that need no database. Readable
 * times and sizes (Stats, Referring sites), Modules' counts in the singular and the list of the bundled modules' own
 * uninstall steps (Uninstall's question), the Game log's filters, and character expiry's log line in plain words.
 * Each fails at 3ae7b2b, where none of these functions exists.
 */
final class RecordsHelpersTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once 'lib/constants.php';
        require_once 'lib/dhms.php';
        require_once 'lib/module_manager.php';
        require_once 'lib/gamelog_view.php';
        require_once 'lib/char_expiration.php';
    }

    public function testTimesAndSizesReadInUnits(): void
    {
        $times = [[0.0, '0.00 ms'], [0.0042, '4.20 ms'], [0.065, '65 ms'], [1.0, '1 second'], [4.2, '4.2 seconds'], [59.0, '59 seconds'],
            [60.0, '1 minute'], [399.0, '6 minutes 39 seconds'], [3600.0, '1 hour'], [3660.0, '1 hour 1 minute'], [10950.0, '3 hours 2 minutes'],
            [86430.0, '1 day'], [90061.0, '1 day 1 hour'], [273659.0, '3 days 4 hours']];
        foreach ($times as [$seconds, $words]) {
            self::assertSame($words, resurrection_readable_duration($seconds), (string)$seconds);
        }
        self::assertSame('0.00 ms', resurrection_readable_duration(-5.0));
        $sizes = [0 => '0 bytes', 1 => '1 byte', 512 => '512 bytes', 1023 => '1,023 bytes', 1024 => '1.00 KB', 15360 => '15.0 KB',
            6447822 => '6.15 MB', 15 * 1024 ** 3 => '15.0 GB'];
        foreach ($sizes as $bytes => $words) {
            self::assertSame($words, resurrection_readable_size((float)$bytes), (string)$bytes);
        }
    }

    /** Maintenance task 18: ages in the words of a duration, with "ago", for the Game log and Referring sites alike. */
    public function testAgesReadAsDurationsAgo(): void
    {
        self::assertSame('2 days 7 hours ago', resurrection_readable_age(2 * 86400 + 7 * 3600 + 59));
        self::assertSame('3 hours 5 minutes ago', resurrection_readable_age(3 * 3600 + 5 * 60 + 30));
        self::assertSame('45 seconds ago', resurrection_readable_age(45.9));
        self::assertSame('1 second ago', resurrection_readable_age(1));
        self::assertSame('just now', resurrection_readable_age(0.4));
        self::assertSame('just now', resurrection_readable_age(-30));
    }

    public function testModuleCountsReadInTheSingular(): void
    {
        self::assertSame('0 modules', resurrection_module_count(0));
        self::assertSame('1 module', resurrection_module_count(1));
        self::assertSame('2 modules', resurrection_module_count(2));
        self::assertSame('1,200 modules', resurrection_module_count(1200));
    }

    /**
     * Every bundled module is on Uninstall's list of own steps or words its own step itself (maintenance task 173: a module
     * defines `<module>_uninstalllosses()`, as Dag and the villages module do), and a module has a step exactly when its own
     * uninstall function changes the database (a db_query; printing a line is not a change): the question then says what
     * that step does.
     */
    public function testEveryBundledModulesOwnUninstallStepIsKnown(): void
    {
        $bundled = resurrection_bundled_modules();
        sort($bundled);
        $listed = array_keys(RESURRECTION_MODULE_UNINSTALL_STEPS);
        sort($listed);
        // The modules that say so in their own file are the ones the list leaves out, so each bundled module is known exactly once.
        $own = array_values(array_filter($bundled, static fn (string $module): bool =>
            preg_match('/function ' . $module . '_uninstalllosses\s*\(\s*\)/', (string)file_get_contents('modules/' . $module . '.php')) === 1));
        self::assertSame(['dag', 'villages'], $own);
        self::assertSame([], array_values(array_intersect($listed, $own)));
        $known = array_merge($listed, $own);
        sort($known);
        self::assertSame($bundled, $known);
        foreach (array_merge(RESURRECTION_MODULE_UNINSTALL_STEPS, array_fill_keys($own, 'own')) as $module => $step) {
            $source = (string)file_get_contents('modules/' . $module . '.php');
            self::assertSame(1, preg_match('/function ' . $module . '_uninstall\s*\(\s*\)\s*\{(.*?)\n\}/s', $source, $m), $module);
            // A race module's uninstall hands over to the race helper (maintenance task 142), whose uninstall changes the database.
            $changes = str_contains($m[1], 'db_query(') || str_contains($m[1], 'resurrection_race_uninstall(');
            self::assertSame($step !== '', $changes, "$module: " . trim($m[1]));
            self::assertMatchesRegularExpression('/\A(?:|own|drinks|race:[A-Za-z]+)\z/', $step, $module);
        }
    }

    public function testTheGameLogFiltersAreCheckedAndBound(): void
    {
        self::assertSame(['cat' => '', 'q' => '', 'from' => '', 'to' => '', 'start' => 0], resurrection_game_log_filters([]));
        self::assertSame(['cat' => 'pvp', 'q' => 'dragon', 'from' => '2025-03-01', 'to' => '2025-03-02', 'start' => 50],
            resurrection_game_log_filters(['cat' => 'pvp', 'q' => '  dragon ', 'from' => '2025-03-02', 'to' => '2025-03-01', 'start' => '50']));
        foreach ([['from' => '2025-02-30'], ['to' => 'yesterday'], ['start' => '-1'], ['start' => '1e3'], ['q' => str_repeat('x', 101)],
                  ['cat' => str_repeat('c', 256)], ['cat' => ['x']], ['q' => "\xff"]] as $bad) {
            self::assertNull(resurrection_game_log_filters($bad), json_encode(array_keys($bad)) ?: '');
        }
        [$where, $parameters] = resurrection_game_log_where(['cat' => 'pvp', 'q' => '50%_off!', 'from' => '2025-03-01', 'to' => '2025-03-02', 'start' => 0]);
        self::assertSame(" WHERE g.category = ? AND g.date >= ? AND g.date < ? AND g.message LIKE ? ESCAPE '!'", $where);
        self::assertSame(['pvp', '2025-03-01 00:00:00', '2025-03-03 00:00:00', '%50!%!_off!!%'], $parameters);
        self::assertSame(['', []], resurrection_game_log_where(['cat' => '', 'q' => '', 'from' => '', 'to' => '', 'start' => 0]));
    }

    public function testCharacterExpiryLogsInPlainWords(): void
    {
        $message = resurrection_expire_log_message([['ann', 0, 3], ['bob', 0, 6], ['cy', 1, 10], ['dee', 4, 12]],
            ['vetoed' => ['eve'], 'failed' => [], 'skipped' => ['fay', 'gus']]);
        self::assertSame("Deleted 4 expired accounts: 2 with no dragon kills (average level 4.5), 1 with one dragon kill (average level 10), 1 with more. "
            . "Dragon kills per account: 1.25 on average.\n"
            . "Accounts: ann (level 3, no dragon kills), bob (level 6, no dragon kills), cy (level 10, 1 dragon kill), dee (level 12, 4 dragon kills).\n"
            . "Kept by a module: 1 account (eve).\n"
            . "No longer eligible, so not deleted: 2 accounts (fay, gus).", $message);
        self::assertSame("Deleted 1 expired account: 1 with one dragon kill (average level 2). Dragon kills per account: 1 on average.\nAccounts: zed (level 2, 1 dragon kill).",
            resurrection_expire_log_message([['zed', 1, 2]], []));
        self::assertSame("No expired account was deleted.\nFailed and left unchanged: 1 account (kim).", resurrection_expire_log_message([], ['failed' => ['kim']]));
        // 1.1.2's line ("[N] with 0 dk avg lvl [L]") is gone.
        self::assertStringNotContainsString(' dk avg lvl ', $message);
        self::assertStringNotContainsString('[', $message);
    }
}
