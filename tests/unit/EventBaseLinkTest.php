<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 106 (issue #72): the address a secured event may run under. The forest and the travel page of the game
 * are always valid, for every type, with no module asked and no database needed. The `travel` type is also valid on the
 * villages module's own page, whose address is built from the stored journey, so only its exact shape passes; since
 * maintenance task 173 (issue #281) that is the module's own answer (`event_links` and `villages_eventlink()`), which needs
 * the installed game, so its two tests, `testVillagesTravelAddressIsValidForTheTravelTypeInItsOwnShape` and
 * `testNothingElseIsValid`, are in ModuleDeclaredTiesTest, which runs after FreshInstallTest, with every assertion they had.
 * The page behind it is tests/tooling/test_villages_core_http.py.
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
}
