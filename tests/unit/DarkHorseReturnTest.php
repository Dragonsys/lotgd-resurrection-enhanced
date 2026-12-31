<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 107 (issue #71): where the Dark Horse Tavern's way back may lead. The forest and the reserved travel page of
 * the game, and for the tavern found on the road the villages module's travel page in the shape it builds it, and nothing
 * else: the games and the refusals lead back to the address stored in the session. The page behind it is
 * tests/tooling/test_villages_bundled_http.py.
 */
final class DarkHorseReturnTest extends TestCase
{
    protected function setUp(): void
    {
        require_once 'lib/event_security.php';
        require_once 'modules/darkhorse/entry.php';
    }

    public function testTheForestAndTheTravelPageAreValid(): void
    {
        self::assertTrue(resurrection_darkhorse_return_valid('forest.php'));
        self::assertTrue(resurrection_darkhorse_return_valid('travel.php'));
    }

    public function testVillagesRoadIsValidInTheShapeTheVillagesModuleBuildsIt(): void
    {
        foreach (['', 'Elysombra', 'Gem%20City', 'New+Town'] as $city) {
            foreach (['', '0', '1'] as $danger) {
                $return = 'runmodule.php?module=villages&city=' . $city . '&d=' . $danger . '&continue=1';
                self::assertTrue(resurrection_darkhorse_return_valid($return), $return);
            }
        }
    }

    public function testNothingElseIsValid(): void
    {
        foreach ([
            null, 1, false, [], '',
            'forest.php?', 'forest.php?op=tavern', 'village.php', 'travel.php?', 'FOREST.PHP',
            'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&',
            'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&op=tavern',
            'runmodule.php?module=villages&city=Elysombra&d=2&continue=1',
            'runmodule.php?module=villages&city=<b>"onmouseover=&d=1&continue=1',
            'runmodule.php?module=darkhorse&city=Elysombra&d=1&continue=1',
            'runmodule.php?module=villages&city=Elysombra&d=1&continue=0',
            'http://example.test/runmodule.php?module=villages&city=Elysombra&d=1&continue=1',
            "runmodule.php?module=villages&city=Elysombra&d=1&continue=1\n",
        ] as $return) {
            self::assertFalse(resurrection_darkhorse_return_valid($return), var_export($return, true));
        }
    }

    public function testTheTavernResumedOnAnotherPageRunsOnTheForestsAddress(): void
    {
        self::assertSame('forest.php?', resurrection_darkhorse_base_link('forest.php?'));
        self::assertSame('travel.php?', resurrection_darkhorse_base_link('travel.php?'));
        $road = 'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&';
        self::assertSame($road, resurrection_darkhorse_base_link($road));
        foreach (['village.php?', 'inn.php?', 'gardens.php?', '', 'runmodule.php?module=villages&city=Elysombra&d=2&continue=1&'] as $link) {
            self::assertSame('forest.php?', resurrection_darkhorse_base_link($link), $link);
        }
    }

    public function testThePageOnTheWayBackIsTheForestsOrTheRoads(): void
    {
        self::assertSame('forest.php?op=tavern', resurrection_darkhorse_return_url('forest.php', 'tavern'));
        self::assertSame('travel.php?op=oldman', resurrection_darkhorse_return_url('travel.php', 'oldman'));
        self::assertSame('runmodule.php?module=villages&city=Elysombra&d=&continue=1&op=tavern',
            resurrection_darkhorse_return_url('runmodule.php?module=villages&city=Elysombra&d=&continue=1', 'tavern'));
    }
}
