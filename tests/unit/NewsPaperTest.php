<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The newspaper (Maintenance task 44, lib/news_paper.php): the news texts it sorts still written, word for word, where
 * the game writes them; the realm's calendar; where a moment falls (its issue, edition and game day, as the game clock
 * counts them); and how an edition's lines are sorted, drawn together and tallied.
 */
final class NewsPaperTest extends TestCase
{
    protected function setUp(): void
    {
        require_once 'lib/sanitize.php';
        require_once 'lib/news_paper.php';
    }

    public function testEachLineIsStillWrittenByTheGame(): void
    {
        $sources = [
            'dragon-slain' => 'lib/dragon_combat.php', 'dragon-title-1' => 'lib/dragon_outcomes.php', 'dragon-title' => 'lib/dragon_outcomes.php',
            'forest' => 'lib/forestoutcomes.php', 'dragon-she' => 'lib/dragon_combat.php', 'dragon-he' => 'lib/dragon_combat.php',
            'graveyard' => 'lib/graveyard_combat.php', 'pvp-lost-fields' => 'pvp.php', 'pvp-lost-inn' => 'pvp.php',
            'stream' => 'modules/glowingstream.php', 'mine' => 'modules/goldmine.php', 'pvp-won-fields' => 'pvp.php', 'pvp-won-inn' => 'pvp.php',
            'raised' => 'lib/ramius_outcomes.php', 'master-her-1' => 'lib/training_outcomes.php', 'master-his-1' => 'lib/training_outcomes.php',
            'master-her' => 'lib/training_outcomes.php', 'master-his' => 'lib/training_outcomes.php', 'truant' => 'lib/training_combat.php',
            'master-lost' => 'lib/training_outcomes.php', 'stairs' => 'modules/lovers/lovers_seth.php', 'wedding' => 'modules/lovers/lovers_violet.php',
        ];
        self::assertSame(array_keys($sources), array_keys(RESURRECTION_PAPER_LINES));
        foreach (RESURRECTION_PAPER_LINES as $kind => $text) {
            $code = (string)file_get_contents($sources[$kind]);
            if (str_starts_with($kind, 'master-h')) {
                // The master's line picks "her" or "his" as it is written.
                $text = str_replace([' her master', ' his master'], ' ".($session[\'user\'][\'sex\']?"her":"his")." master', $text);
            }
            // As the source writes it: in double quotes (no escape needed in these texts) or single quotes.
            $double = '"' . $text . '"';
            $single = "'" . str_replace("'", "\\'", $text) . "'";
            self::assertTrue(str_contains($code, 'addnews(' . $double) || str_contains($code, 'addnews(' . $single), $kind . ' in ' . $sources[$kind]);
        }
    }

    public function testTheCalendar(): void
    {
        self::assertSame(['weekday' => 'Dawnday', 'day' => 1, 'month' => 'Frostwane', 'year' => 1], resurrection_paper_calendar(0));
        self::assertSame(['weekday' => 'Wyrmday', 'day' => 7, 'month' => 'Frostwane', 'year' => 1], resurrection_paper_calendar(6));
        self::assertSame(['weekday' => 'Dawnday', 'day' => 8, 'month' => 'Frostwane', 'year' => 1], resurrection_paper_calendar(7));
        self::assertSame(['weekday' => 'Rootday', 'day' => 1, 'month' => 'Thawmoot', 'year' => 1], resurrection_paper_calendar(30));
        self::assertSame(['weekday' => 'Rootday', 'day' => 30, 'month' => 'Deepwinter', 'year' => 1], resurrection_paper_calendar(359));
        self::assertSame(['weekday' => 'Tideday', 'day' => 1, 'month' => 'Frostwane', 'year' => 2], resurrection_paper_calendar(360));
        self::assertSame(resurrection_paper_calendar(0), resurrection_paper_calendar(-5), 'never before the first day');
    }

    public function testWhereAMomentFalls(): void
    {
        $start = 1_800_000_000;
        foreach ([1, 2, 4, 6] as $days) {
            $clock = ['start' => $start, 'days' => $days];
            foreach ([0, 1, 3599, 21599, 21600, 43199, 43200, 86399, 86400, 86400 * 5 + 30000, -1, -86400, -86401] as $since) {
                $place = resurrection_paper_place($start + $since, $clock);
                // The game day as convertgametime() counts it: real seconds since the start, times the game days per day.
                self::assertSame((int)floor($since * $days / 86400), $place['gameday'], "$days days, $since s");
                self::assertSame((int)floor($since / 86400), $place['issue'], "$days days, $since s");
                self::assertSame($place['issue'] * $days + $place['edition'], $place['gameday']);
                self::assertTrue($place['edition'] >= 0 && $place['edition'] < $days);
            }
        }
    }

    public function testAnEditionIsSortedDrawnTogetherAndTallied(): void
    {
        $L = RESURRECTION_PAPER_LINES;
        $id = 100;
        $row = static function (string $kind, int $account, array $arguments) use ($L, &$id): array {
            return ['newsid' => $id--, 'newstext' => $L[$kind], 'accountid' => $account, 'arguments' => $arguments, 'text' => $kind];
        };
        // Newest first, as the page reads them.
        $rows = [
            $row('raised', 1, ['`@Mira', '`$Ramius']),
            $row('graveyard', 1, ['`@Mira', 'Wailing Shade', 'x']),
            $row('forest', 1, ['`@Mira', 'in the forest', 'Boar', 'x']),
            $row('forest', 1, ['`@Mira', 'in the forest', 'Boar', 'y']),
            $row('dragon-he', 2, ['`!Bram', 'x']),
            $row('master-his', 3, ['`!Odo', 'Fie', 3, 4]),
            $row('master-his-1', 3, ['`!Odo', 'Mireraband', 2]),
            $row('master-her', 4, ['`%Tolva', 'Guth', 5, 9]),
            $row('truant', 5, ['`$Quill', 'Celith']),
            $row('truant', 6, ['`^Sam', 'Celith']),
            $row('master-lost', 5, ['`$Quill', 'Adoawyr', 'x']),
            $row('dragon-title', 4, ['`%Tolva', 'Dragon Huntress', 3]),
            $row('dragon-slain', 4, ['`%Tolva']),
            $row('pvp-won-fields', 4, ['`%Tolva', '`$Quill', 'Degolburg']),
            $row('pvp-lost-inn', 6, ['`^Sam', '`%Tolva', 'x']),
            $row('stairs', 5, ['`$Quill', '`%Violet']),
            $row('wedding', 5, ['`$Quill', '`^Seth']),
            $row('dragon-title-1', 7, ['`#Pip', 'Squire', 1]),
            ['newsid' => 1, 'newstext' => 'A line a module writes.', 'accountid' => 0, 'arguments' => [], 'text' => 'module'],
        ];
        $paper = resurrection_paper_sort($rows);
        self::assertSame(['dragons' => 1, 'eaten' => 1, 'duels' => 2, 'deaths' => 5, 'souls' => 3, 'levels' => 3, 'warriors' => 2, 'romances' => 2, 'raised' => 1], $paper['tally']);
        // The lead: the Green Dragon kill, with the warrior's new title under it.
        self::assertSame('dragon-slain', $paper['lead']['row']['text']);
        self::assertSame('dragon-title', $paper['lead']['sub']['text']);
        // The Front Page: the rest, newest first; a title with no kill of its own stands alone.
        self::assertSame(['pvp-won-fields', 'stairs', 'wedding', 'module', 'dragon-title-1'], array_map(static fn ($item) => $item['row']['text'], $paper['front']));
        // The Obituaries: Mira's three deaths drawn together, her foes oldest first and each once; the others alone.
        self::assertCount(3, $paper['obituaries']);
        self::assertSame(["`%%s`5 fell %s times this day, to %s`5.", '`@Mira', 3, ['Boar', 'Wailing Shade']], $paper['obituaries'][0]['summary']);
        self::assertSame('the gory details', $paper['obituaries'][0]['fold']);
        self::assertCount(3, $paper['obituaries'][0]['rows']);
        self::assertSame(['dragon-he', 'pvp-lost-inn'], [$paper['obituaries'][1]['row']['text'], $paper['obituaries'][2]['row']['text']]);
        // The Training Grounds: Odo's two levels drawn together, Tolva's alone, then the truants and the lost challenge.
        self::assertSame(["`%%s`3 climbed from level `^%s`3 to `^%s`3 this day, besting %s`3 along the way.", '`!Odo', 1, 3, ['Mireraband', 'Fie']], $paper['training'][0]['summary']);
        self::assertSame('master-her', $paper['training'][1]['row']['text']);
        self::assertSame(["`3Hunted down by their masters for truancy: %s`3.", ['`^Sam', '`$Quill']], $paper['training'][2]['summary']);
        self::assertSame(["`5Challenged their master and lost: %s`5.", ['`$Quill']], $paper['training'][3]['summary']);
        self::assertCount(4, $paper['training']);
        // With no Green Dragon kill, the lead is the newest duel; with neither, the newest Front Page line; with none, nothing.
        self::assertSame('pvp-won-fields', resurrection_paper_sort(array_slice($rows, 13))['lead']['row']['text']);
        self::assertSame('stairs', resurrection_paper_sort(array_slice($rows, 15))['lead']['row']['text']);
        self::assertNull(resurrection_paper_sort(array_slice($rows, 0, 4))['lead']);
    }
}
