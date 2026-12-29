<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Version;

/**
 * The game's own name (maintenance task 162, issue #262). Since 2.0.0 the game is "Legend of the Green Dragon:
 * Enhanced" in page text, and "LoGD: Enhanced" where a short label is needed: the footer's version line, the update
 * notice and the release titles. The short name is Version::NAME, and it is the one place the code sets it. The old
 * name, "Resurrection Enhanced", stays only as the credit to Resurrection, the project this one is based on.
 * tests/tooling/test_game_name.py checks the files that carry the name, the banner's alt text among them.
 */
final class GameNameTest extends TestCase
{
    public function testTheShortNameIsLoGDEnhanced(): void
    {
        self::assertSame('LoGD: Enhanced', Version::NAME);
        self::assertStringNotContainsString('Resurrection', Version::NAME);
    }

    public function testTheVersionLineShowsTheShortNameAndTheVersion(): void
    {
        self::assertSame('LoGD: Enhanced ' . Version::CURRENT, Version::display());
    }
}
