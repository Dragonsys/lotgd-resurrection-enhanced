<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The Reaper's Ledger (Maintenance task 43, lib/news_ledger.php): the counts from news rows, and the news texts it reads
 * still written, word for word, where the game writes them.
 */
final class NewsLedgerTest extends TestCase
{
    private const NAMES = ['dragon' => 'The Green Dragon', 'cave' => "the Green Dragon's cave", 'inn' => 'an inn room', 'fields' => 'the fields of %s'];

    protected function setUp(): void
    {
        require_once 'lib/sanitize.php';
        require_once 'lib/news_ledger.php';
    }

    public function testEachLineIsStillWrittenByTheGame(): void
    {
        $sources = [
            'forest' => 'lib/forestoutcomes.php', 'dragon-she' => 'lib/dragon_combat.php', 'dragon-he' => 'lib/dragon_combat.php',
            'pvp-lost-fields' => 'pvp.php', 'pvp-lost-inn' => 'pvp.php', 'pvp-won-fields' => 'pvp.php', 'pvp-won-inn' => 'pvp.php',
        ];
        self::assertSame(array_keys($sources), array_keys(RESURRECTION_LEDGER_LINES));
        foreach (RESURRECTION_LEDGER_LINES as $kind => $text) {
            $code = (string)file_get_contents($sources[$kind]);
            // As the source writes it: in double quotes (no escape needed in these texts) or single quotes.
            $double = '"' . $text . '"';
            $single = "'" . str_replace("'", "\\'", $text) . "'";
            self::assertTrue(str_contains($code, 'addnews(' . $double) || str_contains($code, 'addnews(' . $single), $kind . ' in ' . $sources[$kind]);
        }
    }

    public function testTheCounts(): void
    {
        $L = RESURRECTION_LEDGER_LINES;
        $taunt = [true, 'taunts', 'x %s', 'y'];
        $rows = [
            ['newstext' => $L['forest'], 'arguments' => ['`%Ann`0', 'in the forest', '`@Pirate`0', $taunt]],
            ['newstext' => $L['forest'], 'arguments' => ['Ann', 'in the forest', 'Pirate', $taunt]],
            ['newstext' => $L['forest'], 'arguments' => ['Bob', 'in the forest', 'Pirate', $taunt]],
            ['newstext' => $L['forest'], 'arguments' => ['Bob', 'on the road to Romar', 'Camper', $taunt]],
            ['newstext' => $L['dragon-he'], 'arguments' => ['Bob', $taunt]],
            ['newstext' => $L['pvp-lost-fields'], 'arguments' => ['Cy', '`^Dee`0', 'Romar', $taunt]],
            ['newstext' => $L['pvp-won-fields'], 'arguments' => ['Dee', 'Cy', 'Romar']],
            ['newstext' => $L['pvp-won-inn'], 'arguments' => ['Eve', 'Cy']],
            ['newstext' => $L['pvp-lost-inn'], 'arguments' => ['Cy', 'Eve', $taunt]],
            ['newstext' => 'Something else happened to %s.', 'arguments' => ['Ann']],
        ];
        $ledger = resurrection_ledger_count($rows, self::NAMES);
        // Pirate: three deaths of two warriors (names compared without their codes); the first stored form is shown.
        self::assertSame([['`@Pirate`0', 3, 2], ['Camper', 1, 1], ['The Green Dragon', 1, 1]], $ledger['killers']);
        self::assertSame([['the forest', 3], ['an inn room', 2], ['the fields of Romar', 2], ["the Green Dragon's cave", 1], ['the road to Romar', 1]], $ledger['grounds']);
        self::assertSame([['`^Dee`0', 2], ['Eve', 2]], $ledger['champions']);
        self::assertSame(['killers' => [], 'grounds' => [], 'champions' => []], resurrection_ledger_count([], self::NAMES));
    }

    public function testTheListsStopAtTen(): void
    {
        $rows = [];
        for ($i = 0; $i < 15; $i++) {
            $rows[] = ['newstext' => RESURRECTION_LEDGER_LINES['pvp-won-inn'], 'arguments' => ['Warrior ' . chr(65 + $i), 'Someone']];
        }
        $champions = resurrection_ledger_count($rows, self::NAMES)['champions'];
        self::assertCount(RESURRECTION_LEDGER_TOP, $champions);
        self::assertSame(['Warrior A', 1], $champions[0]);
    }
}
