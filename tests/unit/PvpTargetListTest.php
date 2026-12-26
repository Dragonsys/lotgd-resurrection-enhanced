<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 155 (issue #38): the decisions behind the PvP target list, with no database: what the four query
 * values may be, the address the list's links go to, what a module's column may hold, which players the list shows and
 * hides, how it narrows and sorts by a module's column, and which links it offers.
 */
final class PvpTargetListTest extends TestCase
{
    private const CUTOFF = '2026-12-25 12:00:00';
    private const BOUNTY = ['title' => 'Bounty', 'values' => [11 => 500, 13 => 900], 'only' => 'Bounties only', 'sort' => 'Biggest bounty first'];

    private static mixed $settingsBefore = null;

    public static function setUpBeforeClass(): void
    {
        self::$settingsBefore = $GLOBALS['settings'] ?? null;
        // lib/pvplist.php reads two settings as it loads, so they are given here and nothing asks the database.
        $GLOBALS['settings'] = ['pvptimeout' => '600'];
        require_once 'lib/settings.php';
        require_once 'lib/pvplist.php';
    }

    public static function tearDownAfterClass(): void
    {
        $GLOBALS['settings'] = self::$settingsBefore;
    }

    /** @return array<string,mixed> */
    private static function row(int $id, array $set = []): array
    {
        return $set + ['acctid' => $id, 'name' => 'P' . $id, 'location' => 'Fields', 'pvpflag' => '2020-01-01 00:00:00', 'lightpurse' => '0'];
    }

    /** @return list<int> */
    private static function ids(array $selection): array
    {
        return array_map(static fn (array $row): int => (int)$row['acctid'], $selection['shown']);
    }

    private static function view(array $set = []): array
    {
        return $set + ['recent' => false, 'purse' => false, 'only' => '', 'sort' => ''];
    }

    public function testTheViewReadsTheFourValuesAndRefusesAnyOtherShape(): void
    {
        self::assertSame(self::view(), resurrection_pvp_list_view([]));
        self::assertSame(self::view(['recent' => true, 'purse' => true, 'only' => 'bounty', 'sort' => 'bounty']),
            resurrection_pvp_list_view(['recent' => '1', 'purse' => '1', 'only' => 'bounty', 'sort' => 'bounty']));
        self::assertSame(self::view(), resurrection_pvp_list_view(['recent' => '', 'purse' => '', 'only' => '', 'sort' => '']));
        foreach ([['recent' => '2'], ['recent' => '0'], ['purse' => 'yes'], ['recent' => ['1']], ['only' => 'Bounty'], ['only' => '1bounty'],
                  ['sort' => 'a b'], ['sort' => str_repeat('a', 21)], ['only' => ['bounty']], ['sort' => "bounty\n"]] as $bad) {
            try {
                resurrection_pvp_list_view($bad);
                self::fail('Accepted ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        self::assertSame('bounty_2', resurrection_pvp_list_view(['only' => 'bounty_2'])['only'], 'a column no module offers is not an error');
        self::assertSame(str_repeat('a', 20), resurrection_pvp_list_view(['sort' => str_repeat('a', 20)])['sort']);
    }

    public function testTheAddressKeepsThePagesOtherValuesAndDropsTheCounter(): void
    {
        self::assertSame('pvp.php', resurrection_pvp_list_url('/game/pvp.php?c=12-120000', self::view()));
        self::assertSame('pvp.php?recent=1&purse=1&only=bounty&sort=bounty',
            resurrection_pvp_list_url('pvp.php?sort=gold&c=3-1', self::view(['recent' => true, 'purse' => true, 'only' => 'bounty', 'sort' => 'bounty'])));
        self::assertSame('inn.php?op=bartender&act=listupstairs&purse=1',
            resurrection_pvp_list_url('/inn.php?op=bartender&act=listupstairs&c=12-1301&recent=1&only=bounty', self::view(['purse' => true])));
        $script = $_SERVER['SCRIPT_NAME'] ?? null;
        $_SERVER['SCRIPT_NAME'] = '/game/pvp.php';
        self::assertSame('pvp.php?recent=1', resurrection_pvp_list_url('', self::view(['recent' => true])), 'no address: the script\'s own name');
        if ($script === null) unset($_SERVER['SCRIPT_NAME']); else $_SERVER['SCRIPT_NAME'] = $script;
    }

    public function testAColumnFromAModuleIsHeldToTheShapeTheListCanShow(): void
    {
        $ids = [11, 12, 13];
        $good = resurrection_pvp_list_columns(['bounty' => self::BOUNTY], $ids);
        self::assertSame(['bounty' => self::BOUNTY], $good);
        self::assertSame([], resurrection_pvp_list_columns('nothing', $ids));
        self::assertSame([], resurrection_pvp_list_columns([['title' => 'x', 'values' => []]], $ids), 'a column needs a key of its own');
        self::assertSame([], resurrection_pvp_list_columns(['Bounty' => self::BOUNTY, 'b-1' => self::BOUNTY, '1b' => self::BOUNTY, str_repeat('a', 21) => self::BOUNTY], $ids));
        self::assertSame([], resurrection_pvp_list_columns(['x' => ['title' => '', 'values' => [11 => 5]], 'y' => ['values' => [11 => 5]], 'z' => ['title' => str_repeat('t', 41)], 'w' => 'text'], $ids));
        $dirty = resurrection_pvp_list_columns(['x' => ['title' => 'Seen', 'values' => [11 => '40', 12 => 0, 13 => -5, 14 => 9, 'a' => 3, 16 => 'many', 17 => 1.5, 18 => true],
            'only' => '', 'sort' => ['no']]], $ids);
        self::assertSame(['x' => ['title' => 'Seen', 'values' => [11 => 40], 'only' => '', 'sort' => '']], $dirty, 'a whole number above 0 for an account that was asked about');
        self::assertSame(2147483647, resurrection_pvp_list_columns(['x' => ['title' => 'T', 'values' => [11 => 9999999999]]], $ids)['x']['values'][11]);
        $many = [];
        foreach (['a', 'b', 'c', 'd', 'e'] as $key) $many[$key] = ['title' => $key, 'values' => [11 => 1]];
        self::assertSame(['a', 'b', 'c'], array_keys(resurrection_pvp_list_columns($many, $ids)), 'at most three columns');
    }

    public function testTheListHidesTheRecentlyAttackedAndTheLightPursesUnlessAsked(): void
    {
        $rows = [self::row(1), self::row(2, ['pvpflag' => '2026-12-25 12:00:01']), self::row(3, ['lightpurse' => '1']),
            self::row(4, ['pvpflag' => '2026-12-25 12:05:00', 'lightpurse' => '1']), self::row(5, ['pvpflag' => self::CUTOFF])];
        $cases = [
            'default' => [self::view(), [1, 5], 3, 2, 2],
            'recent' => [self::view(['recent' => true]), [1, 2, 5], 2, 2, 2],
            'purse' => [self::view(['purse' => true]), [1, 3, 5], 2, 2, 2],
            'both' => [self::view(['recent' => true, 'purse' => true]), [1, 2, 3, 4, 5], 0, 2, 2],
        ];
        foreach ($cases as $name => [$view, $shown, $hidden, $recent, $purse]) {
            $selection = resurrection_pvp_list_select($rows, 'Fields', self::CUTOFF, $view, []);
            self::assertSame($shown, self::ids($selection), $name);
            self::assertSame($hidden, $selection['hidden'], $name);
            self::assertSame([$recent, $purse], [$selection['recent'], $selection['purse']], $name . ': what could be hidden, whatever the view');
        }
        self::assertSame([], resurrection_pvp_list_select([], 'Fields', self::CUTOFF, self::view(), [])['shown']);
    }

    public function testThePlayersElsewhereAreCountedByPlaceAndThePlaceIsComparedAsText(): void
    {
        $rows = [self::row(1), self::row(2, ['location' => 'Hold']), self::row(3, ['location' => 'Hold', 'lightpurse' => '1']),
            self::row(4, ['location' => 'Keep', 'pvpflag' => '2026-12-25 12:30:00']), self::row(5, ['location' => 'Keep']),
            self::row(6, ['location' => '1000']), self::row(7, ['location' => '1e3'])];
        $selection = resurrection_pvp_list_select($rows, '1e3', self::CUTOFF, self::view(), []);
        self::assertSame([7], self::ids($selection), '1e3 and 1000 are two places');
        self::assertSame(['Fields' => 1, 'Hold' => 1, 'Keep' => 1, '1000' => 1], $selection['others']);
        self::assertSame(['Fields' => 1, 'Hold' => 2, 'Keep' => 2, '1000' => 1], resurrection_pvp_list_select($rows, '1e3', self::CUTOFF, self::view(['recent' => true, 'purse' => true]), [])['others']);
        $here = resurrection_pvp_list_select($rows, 'Fields', self::CUTOFF, self::view(), []);
        self::assertSame(0, $here['hidden'], 'people elsewhere hidden are not hidden from this place\'s list');
    }

    public function testAColumnNarrowsAndSortsOnlyWhileSomeoneListedHasAValue(): void
    {
        $columns = ['bounty' => self::BOUNTY];
        $rows = [self::row(10), self::row(11), self::row(12), self::row(13), self::row(14, ['pvpflag' => '2026-12-25 13:00:00'])];
        $plain = resurrection_pvp_list_select($rows, 'Fields', self::CUTOFF, self::view(), $columns);
        self::assertSame([10, 11, 12, 13], self::ids($plain));
        self::assertSame(['bounty'], array_keys($plain['columns']));
        $only = resurrection_pvp_list_select($rows, 'Fields', self::CUTOFF, self::view(['only' => 'bounty']), $columns);
        self::assertSame([11, 13], self::ids($only));
        self::assertSame(['bounty', ''], [$only['only'], $only['sort']]);
        self::assertSame(3, $only['hidden'], 'two without a bounty and one attacked a moment ago');
        $sorted = resurrection_pvp_list_select($rows, 'Fields', self::CUTOFF, self::view(['sort' => 'bounty']), $columns);
        self::assertSame([13, 11, 10, 12], self::ids($sorted), 'the largest first, the rest in the order they came');
        self::assertSame('bounty', $sorted['sort']);
        // A value on a player the list hides makes no column, and a stale link then narrows nothing and sorts nothing.
        $onlyHidden = ['bounty' => ['values' => [14 => 700]] + self::BOUNTY];
        $stale = resurrection_pvp_list_select($rows, 'Fields', self::CUTOFF, self::view(['only' => 'bounty', 'sort' => 'bounty']), $onlyHidden);
        self::assertSame([10, 11, 12, 13], self::ids($stale));
        self::assertSame([[], '', ''], [$stale['columns'], $stale['only'], $stale['sort']]);
        $shownAgain = resurrection_pvp_list_select($rows, 'Fields', self::CUTOFF, self::view(['recent' => true, 'only' => 'bounty']), $onlyHidden);
        self::assertSame([14], self::ids($shownAgain));
        // A column that offers neither link is shown but cannot narrow or sort.
        $bare = ['bounty' => ['only' => '', 'sort' => ''] + self::BOUNTY];
        $selection = resurrection_pvp_list_select($rows, 'Fields', self::CUTOFF, self::view(['only' => 'bounty', 'sort' => 'bounty']), $bare);
        self::assertSame([10, 11, 12, 13], self::ids($selection));
        self::assertSame(['bounty'], array_keys($selection['columns']));
        // A key nobody offers.
        self::assertSame([10, 11, 12, 13], self::ids(resurrection_pvp_list_select($rows, 'Fields', self::CUTOFF, self::view(['only' => 'karma']), $columns)));
    }

    public function testTheLinksAreOfferedWhereTheyMeanSomething(): void
    {
        $rows = [self::row(1), self::row(2, ['pvpflag' => '2026-12-25 12:30:00']), self::row(3, ['lightpurse' => '1']), self::row(4, ['lightpurse' => '1'])];
        $links = static fn (array $view, array $columns = [], string $uri = 'pvp.php?c=1-2'): array => resurrection_pvp_list_links($uri, $view, resurrection_pvp_list_select($rows, 'Fields', self::CUTOFF, $view, $columns));
        self::assertSame([
            ['text' => 'Show those attacked too recently (%s)', 'count' => 1, 'url' => 'pvp.php?recent=1'],
            ['text' => 'Show those with almost no gold (%s)', 'count' => 2, 'url' => 'pvp.php?purse=1'],
        ], $links(self::view()));
        self::assertSame([
            ['text' => 'Hide those attacked too recently', 'count' => null, 'url' => 'pvp.php?purse=1'],
            ['text' => 'Hide those with almost no gold', 'count' => null, 'url' => 'pvp.php?recent=1'],
        ], $links(self::view(['recent' => true, 'purse' => true])));
        self::assertSame([], resurrection_pvp_list_links('pvp.php', self::view(), resurrection_pvp_list_select([self::row(1)], 'Fields', self::CUTOFF, self::view(), [])), 'nothing hidden, nothing offered');
        // A hide is offered back after it is switched on, even if nobody is left to hide.
        $none = resurrection_pvp_list_select([self::row(1)], 'Fields', self::CUTOFF, self::view(['recent' => true]), []);
        self::assertSame([['text' => 'Hide those attacked too recently', 'count' => null, 'url' => 'pvp.php']], resurrection_pvp_list_links('pvp.php', self::view(['recent' => true]), $none));
        $bounty = ['bounty' => ['values' => [1 => 40]] + self::BOUNTY];
        self::assertSame([
            ['text' => 'Show those attacked too recently (%s)', 'count' => 1, 'url' => 'pvp.php?recent=1'],
            ['text' => 'Show those with almost no gold (%s)', 'count' => 2, 'url' => 'pvp.php?purse=1'],
            ['text' => 'Bounties only', 'count' => null, 'url' => 'pvp.php?only=bounty'],
            ['text' => 'Biggest bounty first', 'count' => null, 'url' => 'pvp.php?sort=bounty'],
        ], $links(self::view(), $bounty));
        self::assertSame([
            ['text' => 'Show those attacked too recently (%s)', 'count' => 1, 'url' => 'pvp.php?recent=1&only=bounty&sort=bounty'],
            ['text' => 'Show those with almost no gold (%s)', 'count' => 2, 'url' => 'pvp.php?purse=1&only=bounty&sort=bounty'],
            ['text' => 'Show everyone', 'count' => null, 'url' => 'pvp.php?sort=bounty'],
            ['text' => 'Back to the usual order', 'count' => null, 'url' => 'pvp.php?only=bounty'],
        ], $links(self::view(['only' => 'bounty', 'sort' => 'bounty']), $bounty));
        // A column that offers only one of the two links gets only that one.
        $sortOnly = ['bounty' => ['only' => ''] + $bounty['bounty']];
        self::assertSame(['Show those attacked too recently (%s)', 'Show those with almost no gold (%s)', 'Biggest bounty first'], array_column($links(self::view(), $sortOnly), 'text'));
    }
}
