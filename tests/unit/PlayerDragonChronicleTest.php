<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The dragon kill chronicle (Maintenance task 97, issue #43, lib/dragon_chronicle.php): what the run's counters keep and
 * how they are checked, the row a kill writes and the run it ends (which run is partial), the bio's list, and that each
 * place that counts a fight, a death, a blow or gold still calls the helper. The pages and the Dragon, end to end, are
 * tests/tooling/test_web_application.py (test_dragon_chronicle_*). The tests that read and write the database use the
 * installed test database and skip without one; they use account numbers no test account has and delete what they write.
 */
final class PlayerDragonChronicleTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const int ACCOUNT = 987654;
    private const int OTHER = 987655;

    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
        chdir(dirname(__DIR__, 2));
        // lib/names.php loads the database wrapper, which installs the application's error handler.
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'dragon_chronicle'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
    }

    /** Connect to the installed test database, or skip without one. */
    private function connect(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        $GLOBALS['REQUEST_URI'] = '';
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $this->clean();
    }

    private function clean(): void
    {
        db_query('DELETE FROM dragon_chronicle WHERE acctid IN (?,?)', true, [self::ACCOUNT, self::OTHER]);
        db_query('DELETE FROM module_userprefs WHERE modulename=? AND userid IN (?,?)', true, [RESURRECTION_CHRONICLE_MODULE, self::ACCOUNT, self::OTHER]);
    }

    protected function tearDown(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') !== false && function_exists('db_query') && ($GLOBALS['dbinfo']['connection'] ?? null) !== null) {
            $this->clean();
        }
        unset($GLOBALS['session']);
    }

    /** @return array<string, mixed> the session of a player at a number of game days into a run */
    private static function player(int $age, int $dragonkills = 0, int $acctid = self::ACCOUNT): array
    {
        return ['user' => ['acctid' => $acctid, 'age' => $age, 'dragonkills' => $dragonkills]];
    }

    /** @return array<string, int>|null the stored run */
    private static function storedRun(int $acctid = self::ACCOUNT): ?array
    {
        return resurrection_chronicle_load($acctid);
    }

    public function testARunIsStoredOnlyAsExactlyWhatTheCounterWrites(): void
    {
        self::assertSame(['v' => 1, 'from' => 3, 'fights' => 0, 'deaths' => 0, 'hit' => 0, 'gold' => 0], resurrection_chronicle_new(3));
        self::assertSame(0, resurrection_chronicle_new(-5)['from']);
        $good = ['v' => 1, 'from' => 1, 'fights' => 12, 'deaths' => 2, 'hit' => 140, 'gold' => 900];
        self::assertSame($good, resurrection_chronicle_decode(json_encode($good)));
        // Anything else is no run: other versions, missing or extra-typed fields, negatives, too large, not JSON, not text.
        foreach ([
            json_encode(['v' => 2] + $good), json_encode(array_diff_key($good, ['gold' => 0])), json_encode(['gold' => '900'] + $good),
            json_encode(['gold' => -1] + $good), json_encode(['hit' => RESURRECTION_CHRONICLE_MAX + 1] + $good), json_encode(['fights' => 1.5] + $good),
            '', 'not json', '[]', 'null', str_repeat(' ', 600) . json_encode($good), null, 7, ['v' => 1],
        ] as $bad) {
            self::assertNull(resurrection_chronicle_decode($bad), var_export($bad, true));
        }
        // An unknown extra field is dropped, not kept.
        self::assertSame($good, resurrection_chronicle_decode(json_encode($good + ['extra' => 1])));
    }

    public function testEachThingIsCountedAsItHappens(): void
    {
        $this->connect();
        $GLOBALS['session'] = self::player(5);
        self::assertNull(self::storedRun());
        // A forest fight, a death, a blow and gold: the first count begins the run at the player's age.
        resurrection_chronicle_fight();
        self::assertSame(['v' => 1, 'from' => 5, 'fights' => 1, 'deaths' => 0, 'hit' => 0, 'gold' => 0], self::storedRun());
        resurrection_chronicle_fight();
        resurrection_chronicle_death(self::ACCOUNT, 5);
        resurrection_chronicle_gold(40);
        resurrection_chronicle_gold(60);
        resurrection_chronicle_hit(30, 'forest');
        self::assertSame(['v' => 1, 'from' => 5, 'fights' => 2, 'deaths' => 1, 'hit' => 30, 'gold' => 100], self::storedRun());
        // The biggest hit only grows: a smaller blow, an equal one and a graveyard one change nothing, a bigger one raises it.
        resurrection_chronicle_hit(12, 'forest');
        resurrection_chronicle_hit(30, 'dragon');
        resurrection_chronicle_hit(999, 'graveyard');
        self::assertSame(30, self::storedRun()['hit']);
        resurrection_chronicle_hit(31, 'pvp');
        self::assertSame(31, self::storedRun()['hit']);
        resurrection_chronicle_hit(77, 'train');
        self::assertSame(77, self::storedRun()['hit']);
        // Nothing, or a negative amount, counts for nothing and writes nothing (no run is started by it).
        $before = self::storedRun();
        resurrection_chronicle_hit(0, 'forest');
        resurrection_chronicle_hit(-4, 'forest');
        resurrection_chronicle_gold(0);
        resurrection_chronicle_gold(-9);
        self::assertSame($before, self::storedRun());
        // Another account's death (the victim of an attack) counts in that account's run, at that account's age.
        resurrection_chronicle_death(self::OTHER, 9);
        self::assertSame(['v' => 1, 'from' => 9, 'fights' => 0, 'deaths' => 1, 'hit' => 0, 'gold' => 0], self::storedRun(self::OTHER));
        self::assertSame($before, self::storedRun());
        // A count stops at the column's limit instead of overflowing it.
        db_query('UPDATE module_userprefs SET value=? WHERE modulename=? AND userid=?', true,
            [json_encode(['v' => 1, 'from' => 5, 'fights' => RESURRECTION_CHRONICLE_MAX - 1, 'deaths' => 0, 'hit' => 0, 'gold' => 0]), RESURRECTION_CHRONICLE_MODULE, self::ACCOUNT]);
        resurrection_chronicle_fight();
        resurrection_chronicle_fight();
        self::assertSame(RESURRECTION_CHRONICLE_MAX, self::storedRun()['fights']);
        // A damaged stored run is replaced by a new run at the player's age, never trusted.
        db_query('UPDATE module_userprefs SET value=? WHERE modulename=? AND userid=?', true, ['{"v":1,"fights":"many"}', RESURRECTION_CHRONICLE_MODULE, self::ACCOUNT]);
        resurrection_chronicle_gold(5);
        self::assertSame(['v' => 1, 'from' => 5, 'fights' => 0, 'deaths' => 0, 'hit' => 0, 'gold' => 5], self::storedRun());
        // Without an account nothing is stored.
        $GLOBALS['session'] = ['user' => ['acctid' => 0, 'age' => 3]];
        resurrection_chronicle_fight();
        self::assertSame([], db_query('SELECT userid FROM module_userprefs WHERE modulename=? AND userid=0', true, [RESURRECTION_CHRONICLE_MODULE]));
    }

    public function testAKillWritesTheRowAndEndsTheRun(): void
    {
        $this->connect();
        $GLOBALS['session'] = self::player(20, 2);
        db_query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', true,
            [RESURRECTION_CHRONICLE_MODULE, RESURRECTION_CHRONICLE_SETTING, self::ACCOUNT, json_encode(['v' => 1, 'from' => 1, 'fights' => 80, 'deaths' => 3, 'hit' => 150, 'gold' => 4000])]);
        $before = time();
        resurrection_chronicle_kill();
        $rows = db_query('SELECT * FROM dragon_chronicle WHERE acctid=?', true, [self::ACCOUNT]);
        self::assertCount(1, $rows);
        $row = $rows[0];
        // The kill's number is the one after the player's Dragon kills; the days are the age; the counters are the run's.
        self::assertSame([3, 20, 80, 3, 150, 4000, 0], array_map('intval', [$row['dk'], $row['days'], $row['fights'], $row['deaths'], $row['hit'], $row['gold'], $row['partial']]));
        self::assertGreaterThanOrEqual($before, (int)$row['killed']);
        self::assertLessThanOrEqual(time(), (int)$row['killed']);
        self::assertGreaterThanOrEqual(0, (int)$row['gameday']);
        // The run is over: the next one starts from nothing.
        self::assertNull(self::storedRun());
        // A run that began counting after its first game day is partial: here a Dragon fight's first blow on day 30.
        $GLOBALS['session'] = self::player(30, 3);
        resurrection_chronicle_hit(44, 'dragon');
        resurrection_chronicle_kill();
        $rows = db_query('SELECT dk,days,fights,deaths,hit,gold,partial FROM dragon_chronicle WHERE acctid=? ORDER BY id DESC', true, [self::ACCOUNT]);
        self::assertSame(['dk' => '4', 'days' => '30', 'fights' => '0', 'deaths' => '0', 'hit' => '44', 'gold' => '0', 'partial' => '1'], $rows[0]);
        // A kill with nothing counted at all, on the first game day, is whole (a record of zeros), and on a later day partial.
        $GLOBALS['session'] = self::player(1, 0);
        resurrection_chronicle_kill();
        $GLOBALS['session'] = self::player(6, 0);
        resurrection_chronicle_kill();
        $rows = db_query('SELECT days,partial FROM dragon_chronicle WHERE acctid=? ORDER BY id DESC LIMIT 2', true, [self::ACCOUNT]);
        self::assertSame([['days' => '6', 'partial' => '1'], ['days' => '1', 'partial' => '0']], $rows);
        // The chronicle of one account holds only its own kills, newest first, and counts them.
        self::assertSame(4, resurrection_chronicle_count_for(self::ACCOUNT));
        self::assertSame(0, resurrection_chronicle_count_for(self::OTHER));
        $list = resurrection_chronicle_for(self::ACCOUNT, 3);
        self::assertSame([6, 1, 30], array_column($list, 'days'));
        self::assertSame([], resurrection_chronicle_for(self::OTHER, 10));
    }

    /** @param array<string, mixed> $input @return array{html: string, dates: list<string>} */
    private function render(array $input): array
    {
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', 'tests/fixtures/dragon-chronicle-render.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, (string)realpath(self::ROOT));
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode($input, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]);
        proc_close($process);
        self::assertSame('', $err, $err);
        return json_decode($out, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTheListShowsEachFactLabelledAndTheLimit(): void
    {
        self::assertSame('', $this->render(['rows' => [], 'total' => 0])['html']);
        $row = ['id' => 1, 'dk' => 4, 'killed' => 1797000000, 'gameday' => 100, 'days' => 33, 'fights' => 120, 'deaths' => 4, 'hit' => 211, 'gold' => 5400, 'partial' => 0];
        $flat = static fn (string $html): string => trim((string)preg_replace('/\s+/', ' ', strip_tags(str_replace('</dd>', ' </dd>', str_replace('</dt>', ' </dt>', $html)))));
        $shown = $this->render(['rows' => [$row, ['partial' => 1, 'dk' => 3] + $row], 'total' => 12, 'dates' => [100, 0, 360]]);
        $html = $shown['html'];
        $text = $flat($html);
        self::assertStringContainsString("role='region' aria-label='Dragon chronicle'", $html);
        self::assertStringContainsString('Dragon kill 4', $text);
        self::assertStringContainsString('Date ' . date('Y-m-d', 1797000000), $text);
        // The realm's date of game day 100: 100 % 7 = 2 (Rootday), the 11th of the fourth month, in year 1.
        self::assertSame(['Rootday, 11 Greenmarch, year 1', 'Dawnday, 1 Frostwane, year 1', 'Tideday, 1 Frostwane, year 2'], $shown['dates']);
        self::assertStringContainsString('Game date Rootday, 11 Greenmarch, year 1', $text);
        self::assertStringContainsString('Game days 33 Forest fights 120 Deaths 4 Biggest hit 211 Gold gained 5400', $text);
        // The partial one says so in words, once, and the whole one does not; the limit says how many are shown.
        self::assertSame(1, substr_count($text, 'Partial: counting began after the first game day of this run'));
        self::assertStringContainsString('Showing the latest 2 of 12 dragon kills.', $text);
        self::assertStringNotContainsString('Showing the latest', $flat($this->render(['rows' => [$row], 'total' => 1])['html']));
        // Every label and sentence goes through the translator, and a value is never taken for markup.
        $words = ['Dragon chronicle' => 'Chronique', 'Dragon kill %s' => 'Mort %s', 'Forest fights' => 'Combats', 'Record' => 'Dossier'];
        $french = $flat($this->render(['rows' => [['partial' => 1] + $row], 'total' => 1, 'translations' => $words])['html']);
        self::assertStringContainsString('Chronique', $french);
        self::assertStringContainsString('Mort 4', $french);
        self::assertStringContainsString('Combats 120', $french);
        self::assertStringContainsString('Dossier Partial:', $french);
    }

    public function testEachPlaceThatCountsStillCallsTheHelper(): void
    {
        $code = static fn (string $file): string => (string)file_get_contents(self::ROOT . '/' . $file);
        // A forest fight is counted where a search takes the day's fight, a blow where the player's hit and riposte are
        // applied, gold where it is added from a beaten foe, a death where the death summary is recorded.
        self::assertMatchesRegularExpression('/\[.turns.\]--;\s*\/\/[^\n]*\n\s*require_once[^\n]*dragon_chronicle[^\n]*\n\s*resurrection_chronicle_fight\(\);/', $code('lib/forest_encounter.php'));
        $battle = $code('lib/battle.php');
        self::assertStringContainsString('resurrection_chronicle_hit((int)$creaturedmg, (string)($options[\'type\'] ?? \'\'));', $battle);
        self::assertStringContainsString('resurrection_chronicle_hit((int)(0-$selfdmg), (string)($options[\'type\'] ?? \'\'));', $battle);
        self::assertStringContainsString('resurrection_chronicle_gold((int)$gold);', $code('lib/forestoutcomes.php'));
        self::assertStringContainsString('resurrection_chronicle_gold((int)$winamount);', $code('lib/pvpsupport.php'));
        $death = $code('lib/death_summary.php');
        self::assertStringContainsString("resurrection_chronicle_death((int)(\$session['user']['acctid'] ?? 0), (int)(\$session['user']['age'] ?? 0));", $death);
        self::assertStringContainsString("resurrection_chronicle_death(\$acctid, (int)(\$account['age'] ?? 0));", $death);
        // The kill is written before it is counted and before the reset changes the age.
        $outcomes = $code('lib/dragon_outcomes.php');
        $kill = strpos($outcomes, 'resurrection_chronicle_kill();');
        self::assertNotFalse($kill);
        self::assertLessThan(strpos($outcomes, "\$session['user']['dragonkills']++;"), $kill);
        self::assertLessThan(strpos($outcomes, '$session[\'user\'][$row[\'Field\']] = $row["Default"];'), $kill);
        // A deleted character's rows go with it, in the deletion's own transaction.
        self::assertStringContainsString("db_query('DELETE FROM ' . db_prefix('dragon_chronicle') . ' WHERE acctid=?', true, [\$id]);", $code('lib/charcleanup.php'));
        // The bio and the Hall of Fame show it.
        self::assertStringContainsString('resurrection_chronicle_html(resurrection_chronicle_for(', $code('bio.php'));
        $hof = $code('hof.php');
        self::assertStringContainsString("'days', 'chronicle', 'seasons', 'ironman'], '');", $hof);
        self::assertStringContainsString('addnav("Dragon Kill Chronicle"', $hof);
    }
}
