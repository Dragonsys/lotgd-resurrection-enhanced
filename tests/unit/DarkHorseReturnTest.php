<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 107 (issue #71): where the Dark Horse Tavern's way back may lead. The forest and the reserved travel page of
 * the game, and for the tavern found on the road the villages module's travel page in the shape it builds it, and nothing
 * else: the games and the refusals lead back to the address stored in the session. The page behind it is
 * tests/tooling/test_villages_bundled_http.py. The three tests of the road's address run in ModuleDeclaredTiesTest, against the
 * installed game: since maintenance task 173 the villages module, on, vouches for its own travel page (`villages_eventlink()`).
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

    public function testThePageOnTheWayBackIsTheForestsOrTheRoads(): void
    {
        self::assertSame('forest.php?op=tavern', resurrection_darkhorse_return_url('forest.php', 'tavern'));
        self::assertSame('travel.php?op=oldman', resurrection_darkhorse_return_url('travel.php', 'oldman'));
        self::assertSame('runmodule.php?module=villages&city=Elysombra&d=&continue=1&op=tavern',
            resurrection_darkhorse_return_url('runmodule.php?module=villages&city=Elysombra&d=&continue=1', 'tavern'));
    }
}
