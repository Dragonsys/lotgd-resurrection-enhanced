<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 106 (issue #72): the address a secured event may run under. The forest and the travel page of the game
 * are always valid; the `travel` type is also valid on the villages module's own page, whose address is built from the stored journey, so only
 * its exact shape passes. The page behind it is tests/tooling/test_villages_core_http.py.
 */
final class EventBaseLinkTest extends TestCase
{
    protected function setUp(): void
    {
        require_once 'lib/event_security.php';
    }

    public function testTheGamesOwnPagesAreValidForEveryType(): void
    {
        foreach (['forest', 'travel', 'village'] as $type) {
            self::assertTrue(resurrection_event_base_link_valid($type, 'forest.php?'));
            self::assertTrue(resurrection_event_base_link_valid($type, 'travel.php?'));
        }
    }

    public function testVillagesTravelAddressIsValidForTheTravelTypeInItsOwnShape(): void
    {
        foreach (['', 'Elysombra', 'Gem%20City', 'New+Town', 'A.b_c-d'] as $city) {
            foreach (['', '0', '1'] as $danger) {
                $link = 'runmodule.php?module=villages&city=' . $city . '&d=' . $danger . '&continue=1&';
                self::assertTrue(resurrection_event_base_link_valid('travel', $link), $link);
            }
        }
    }

    public function testNothingElseIsValid(): void
    {
        $shape = 'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&';
        // Another event type may not use the villages module's page.
        self::assertFalse(resurrection_event_base_link_valid('forest', $shape));
        self::assertFalse(resurrection_event_base_link_valid('village', $shape));
        foreach ([
            'runmodule.php?module=other&city=Elysombra&d=1&continue=1&',
            'runmodule.php?module=villages&city=Elysombra&d=2&continue=1&',
            'runmodule.php?module=villages&city=Elysombra&d=x%22%3E&continue=1&',
            'runmodule.php?module=villages&city=%3Cb%3E"onmouseover=&d=1&continue=1&',
            'runmodule.php?module=villages&city=Elysombra&d=1&continue=0&',
            'runmodule.php?module=villages&city=Elysombra&d=1&continue=1',
            'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&&op=x',
            'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&' . "\n",
            'runmodule.php?module=villages&city=' . str_repeat('a', 101) . '&d=1&continue=1&',
            'http://example.test/runmodule.php?module=villages&city=Elysombra&d=1&continue=1&',
            'village.php?',
            '',
        ] as $link) {
            self::assertFalse(resurrection_event_base_link_valid('travel', $link), $link);
        }
    }
}
