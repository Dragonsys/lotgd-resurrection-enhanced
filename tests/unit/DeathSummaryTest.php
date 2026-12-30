<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The death summary (Maintenance task 94, issue #29, lib/death_summary.php): the record every death path writes at the
 * moment of death, what the summary shows for it, who sees it when, and that each death path in the game still calls the
 * one helper. The record and its checks run here; the summary's HTML and the store run through
 * tests/fixtures/death-summary-render.php, in a PHP process of its own, with no database.
 */
final class DeathSummaryTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    protected function setUp(): void
    {
        require_once self::ROOT . '/lib/sanitize.php';
        require_once self::ROOT . '/lib/death_summary.php';
    }

    /** @param array<string, mixed> $input @return array{results: list<mixed>, writes: int} */
    private function render(array $input): array
    {
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', 'tests/fixtures/death-summary-render.php'],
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

    /** @return array<string, mixed> a living level 7 player's session, as the pages hold it */
    private static function session(array $user = [], array $buffs = []): array
    {
        return ['loggedin' => true, 'bufflist' => $buffs,
            'user' => $user + ['acctid' => 7, 'alive' => 1, 'age' => 12, 'dragonkills' => 2, 'name' => '`%Aric']];
    }

    private const array BUFFS = [
        'aura' => ['name' => '`#Lucky Aura', 'rounds' => 3],
        'curse' => ['name' => ['`$Curse of %s', 'Ramius'], 'rounds' => 2],
        'charm' => ['name' => 'Lasting Charm', 'rounds' => -1, 'survivenewday' => 1],
        'hidden' => ['name' => '', 'rounds' => 2],
    ];

    public function testTheRecordHoldsPlainBoundedFacts(): void
    {
        $record = resurrection_death_build('forest', '`@Pirate `&Rat', '', 'in the forest', '', 100, 40, 0, self::BUFFS, 12, 2, 1000, true);
        self::assertSame(['v' => 1, 'kind' => 'forest', 'by' => 'Pirate Rat', 'cause' => '', 'where' => 'in the forest', 'place' => '',
            'gold' => 100, 'exp' => 40, 'gems' => 0, 'ended' => ['Lucky Aura', 'Curse of Ramius'], 'kept' => ['Lasting Charm'],
            'age' => 12, 'dk' => 2, 't' => 1000, 'seen' => true], $record);
        // A loss is never negative, an unknown kind is an event, and long or odd text is cut and cleaned.
        $odd = resurrection_death_build('nonsense', str_repeat('é', 200) . "\n\x07", '', '', '', -5, -6, -7, [], 1, 0, 5, false);
        self::assertSame('event', $odd['kind']);
        self::assertSame([0, 0, 0], [$odd['gold'], $odd['exp'], $odd['gems']]);
        self::assertSame(80, mb_strlen($odd['by'], 'UTF-8'));
        self::assertFalse($odd['seen']);
    }

    public function testBuffsEndedAndBuffsThatLast(): void
    {
        self::assertSame(['ended' => ['Lucky Aura', 'Curse of Ramius'], 'kept' => ['Lasting Charm']], resurrection_death_buffs(self::BUFFS));
        self::assertSame(['ended' => [], 'kept' => []], resurrection_death_buffs([]));
        // The same name twice is listed once, a text that is no buff is skipped, and each list stops at twelve.
        $many = ['x' => 'not a buff', 'a' => ['name' => 'Same'], 'b' => ['name' => 'Same']];
        for ($i = 0; $i < 20; $i++) $many["n$i"] = ['name' => "Buff $i"];
        $buffs = resurrection_death_buffs($many);
        self::assertCount(RESURRECTION_DEATH_MAX_BUFFS, $buffs['ended']);
        self::assertSame(['Same', 'Buff 0'], array_slice($buffs['ended'], 0, 2));
    }

    public function testTheStoredRecordIsCheckedWhenRead(): void
    {
        $record = resurrection_death_build('pvp-victim', 'Dee', '', '', 'Romar', 50, 20, 0, self::BUFFS, 12, 2, 1000, false);
        self::assertSame($record, resurrection_death_decode(resurrection_death_encode($record)));
        $bad = [
            'not a string' => null, 'empty' => '', 'not json' => 'x', 'a list' => '[1]', 'old version' => json_encode(['v' => 2] + $record),
            'unknown kind' => json_encode(['kind' => 'fall'] + $record), 'text is a number' => json_encode(['by' => 5] + $record),
            'negative gold' => json_encode(['gold' => -1] + $record), 'gold is text' => json_encode(['gold' => '1'] + $record),
            'seen is a number' => json_encode(['seen' => 1] + $record), 'buffs are text' => json_encode(['ended' => 'x'] + $record),
            'a buff is a list' => json_encode(['ended' => [['x']]] + $record), 'too many buffs' => json_encode(['kept' => range(1, 30)] + $record),
            'too long' => json_encode(['by' => str_repeat('a', 9000)] + $record),
        ];
        foreach ($bad as $why => $stored) self::assertNull(resurrection_death_decode($stored), $why);
    }

    public function testTheSummaryListsEveryFactWithItsLabel(): void
    {
        $session = self::session([], self::BUFFS);
        $run = $this->render(['session' => $session, 'translations' => ['Killed by' => 'Getötet von'], 'steps' => [
            ['note', 'forest', '`@Rat <b>Boss</b>', '', 'in the forest', '', 100, 40, 0],
            ['note', 'event', '', 'A cave-in', 'in the gold mine', '', 0, 0, 3],
        ]]);
        [$forest, $mine] = $run['results'];
        self::assertStringContainsString("<div class='rz-death' role='region' aria-label='You died'>", $forest);
        // Labelled, in this order: who, where, when, then what the death took and ended. The killer is plain text, escaped.
        self::assertMatchesRegularExpression('~<dt>Getötet von</dt><dd>Rat &lt;b&gt;Boss&lt;/b&gt;</dd>.*<dt>Where</dt><dd>in the forest</dd>'
            . '.*<dt>When</dt><dd>\d{4}-\d\d-\d\d \d\d:\d\d</dd>.*<dt>Gold lost</dt><dd>100</dd>.*<dt>Experience lost</dt><dd>40</dd>.*'
            . '<dt>Buffs ended</dt><dd>Lucky Aura, Curse of Ramius</dd>.*<dt>Buffs that last through the new day</dt><dd>Lasting Charm</dd>~s', $forest);
        self::assertStringNotContainsString('Gems lost', $forest);
        self::assertStringNotContainsString('<b>', $forest);
        // An event has a cause instead of a killer, and a gem row when gems were lost.
        self::assertStringNotContainsString('Killed by', $mine);
        self::assertStringContainsString('<dt>Cause</dt><dd>A cave-in</dd>', $mine);
        self::assertStringContainsString('<dt>Where</dt><dd>in the gold mine</dd>', $mine);
        self::assertStringContainsString('<dt>Gems lost</dt><dd>3</dd>', $mine);
    }

    public function testAPlayerWithNoBuffsSeesNone(): void
    {
        $run = $this->render(['session' => self::session(), 'steps' => [['note', 'dragon', 'The Green Dragon', '', "in the Green Dragon's cave", '', 900, 0, 0]]]);
        self::assertStringContainsString('<dt>Buffs ended</dt><dd>None</dd>', $run['results'][0]);
        self::assertStringNotContainsString('last through the new day', $run['results'][0]);
        self::assertStringContainsString('<dd>in the Green Dragon&#039;s cave</dd>', $run['results'][0]);
    }

    public function testThePlayersOwnDeathIsStoredAsSeen(): void
    {
        $run = $this->render(['session' => self::session(), 'steps' => [
            ['note', 'pvp-attacker', 'Dee', '', '', 'Romar', 800, 150, 0], ['stored', 7], ['unseen'],
        ]]);
        self::assertSame(['pvp-attacker', 'Dee', 'Romar', 800, 150, true, 12, 2], array_map(
            static fn (string $key) => $run['results'][1][$key], ['kind', 'by', 'place', 'gold', 'exp', 'seen', 'age', 'dk']));
        self::assertStringContainsString('<dt>Where</dt><dd>in Romar</dd>', $run['results'][0]);
        // Shown on the death page, so the village does not show it again.
        self::assertSame('', $run['results'][2]);
        self::assertSame(1, $run['writes']);
    }

    public function testAPlayerKilledWhileAwayIsToldOnceInTheVillage(): void
    {
        $account = ['bufflist' => serialize(['aura' => ['name' => 'Lucky Aura', 'rounds' => 3]]), 'age' => 12, 'dragonkills' => 2];
        $run = $this->render(['session' => self::session(), 'steps' => [
            ['unseen'], ['away', 7, $account, '`%Dee', 'Romar', 50, 20], ['stored', 7], ['unseen'], ['unseen'], ['stored', 7],
        ]]);
        self::assertSame('', $run['results'][0]);
        $record = $run['results'][2];
        self::assertSame(['pvp-victim', 'Dee', 'Romar', 50, 20, ['Lucky Aura'], false], [$record['kind'], $record['by'], $record['place'],
            $record['gold'], $record['exp'], $record['ended'], $record['seen']]);
        self::assertStringContainsString("aria-label='While you were away, you were killed'", $run['results'][3]);
        self::assertStringContainsString('<dt>Killed by</dt><dd>Dee</dd>', $run['results'][3]);
        self::assertStringContainsString('<dt>Buffs ended</dt><dd>Lucky Aura</dd>', $run['results'][3]);
        self::assertSame('', $run['results'][4]);
        self::assertTrue($run['results'][5]['seen']);
        // Written once by the death and once by being shown.
        self::assertSame(2, $run['writes']);
    }

    public function testAVictimWhoIsDeadSeesTheLastDeathInTheShadesWithoutAnyWrite(): void
    {
        $account = ['bufflist' => '', 'age' => 12, 'dragonkills' => 2];
        $dead = ['alive' => 0, 'hitpoints' => 0];
        $run = $this->render(['session' => self::session($dead), 'steps' => [
            ['away', 7, $account, 'Dee', 'Romar', 50, 20], ['unseen'], ['last'], ['last'],
            // Another life: the record does not fit.
            ['session', ['age' => 13]], ['last'], ['session', ['age' => 12, 'dragonkills' => 3]], ['last'],
            // The living are not shown the Shades' summary.
            ['session', ['dragonkills' => 2, 'alive' => 1]], ['last'],
        ]]);
        self::assertSame('', $run['results'][1], 'the dead are not told in the village (they are sent to the Shades)');
        self::assertStringContainsString("aria-label='Your last death'", $run['results'][2]);
        self::assertSame($run['results'][2], $run['results'][3]);
        self::assertSame(['', ''], [$run['results'][5], $run['results'][7]]);
        self::assertSame('', $run['results'][9]);
        self::assertSame(1, $run['writes'], 'looking at the Shades never writes');
    }

    public function testADamagedRowAndAnAnonymousVisitorShowNothing(): void
    {
        $run = $this->render(['session' => self::session(['alive' => 0]), 'steps' => [['store', 7, '{"v":9}'], ['last'], ['unseen']]]);
        self::assertSame(['', ''], [$run['results'][1], $run['results'][2]]);
        $anonymous = $this->render(['session' => ['loggedin' => false, 'user' => ['acctid' => 0, 'alive' => 0]], 'steps' => [['last'], ['unseen']]]);
        self::assertSame(['', ''], $anonymous['results']);
    }

    /** Every death path records through the one helper, and the two pages that show it call it. */
    public function testEachDeathIsCountedInTheDragonKillChronicle(): void
    {
        // Maintenance task 97 (issue #43): the death's helper also counts the death in the run of the account that died, at
        // that account's age: the player's own death from the session, a victim's from the row the attack locked.
        $out = $this->render(['session' => self::session(['age' => 12]), 'steps' => [
            ['run', 7],
            ['note', 'forest', 'Pirate Rat', '', 'in the forest', '', 100, 40, 0],
            ['run', 7],
            ['note', 'dragon', 'The Green Dragon', '', "in the Green Dragon's cave", '', 10, 0, 0],
            ['run', 7],
            ['away', 9, ['bufflist' => '', 'age' => 3, 'dragonkills' => 0], 'Aric', 'Romar', 20, 5],
            ['run', 9],
            ['run', 7],
        ]]);
        [$victim, $player] = [$out['results'][6], $out['results'][7]];
        self::assertNull($out['results'][0]);
        self::assertSame(['v' => 1, 'from' => 12, 'fights' => 0, 'deaths' => 1, 'hit' => 0, 'gold' => 0], $out['results'][2]);
        self::assertSame(2, $out['results'][4]['deaths']);
        self::assertSame(['v' => 1, 'from' => 3, 'fights' => 0, 'deaths' => 1, 'hit' => 0, 'gold' => 0], $victim);
        self::assertSame(2, $player['deaths']);
        // Counting it never changes what the death summary reports: three records were written, one for each death.
        self::assertSame(3, $out['writes']);
    }

    public function testEveryDeathPathCallsTheHelper(): void
    {
        $paths = [
            'lib/forestoutcomes.php' => ["resurrection_death_note('forest'"],
            'lib/dragon_combat.php' => ["resurrection_death_note('dragon'"],
            'lib/pvpsupport.php' => ["resurrection_death_note('pvp-attacker'", 'resurrection_death_note_away('],
            'modules/goldmine.php' => ["resurrection_death_note('event'"],
            'modules/glowingstream.php' => ["resurrection_death_note('event'"],
            'shades.php' => ['resurrection_death_last_html()'],
            'village.php' => ['resurrection_death_unseen_html()'],
        ];
        foreach ($paths as $file => $calls) {
            $code = (string)file_get_contents(self::ROOT . '/' . $file);
            foreach ($calls as $call) self::assertStringContainsString($call, $code, "$call in $file");
        }
        // Nothing else in the game ends a player's life: the places that set a player dead (alive false, or the forest's
        // and the Dragon's zero health) are the ones above, the login's own reading of the health, and the graveyard's.
        $root = (string)realpath(self::ROOT);
        $files = glob($root . '/*.php') ?: [];
        foreach (['lib', 'modules', 'src'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir", \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') $files[] = $file->getPathname();
            }
        }
        $dead = [];
        foreach ($files as $file) {
            if (preg_match("/\\['alive'\\]\\s*=\\s*false/", (string)file_get_contents($file))) $dead[] = substr($file, strlen($root) + 1);
        }
        sort($dead);
        self::assertSame(['lib/common.php', 'lib/dragon_combat.php', 'lib/forestoutcomes.php', 'lib/pvpsupport.php',
            'modules/glowingstream.php', 'modules/goldmine.php'], $dead);
    }
}
