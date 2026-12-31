<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use Resurrection\Ui\ModuleArt;

/**
 * The art the bundled modules declare in the `art` key of their `_getmoduleinfo()` (maintenance task 169, issue #281),
 * for the tests that need the scenes of the bundled modules without a database: Art no longer lists any module, so a test of
 * a bundled module's scene loads these. ModuleDeclarationsTest checks, against the installed game, that this is exactly
 * what the modules declare, so the two cannot drift.
 */
final class BundledModuleArt
{
    /** @var array<string, array<string, mixed>> */
    public const array ART = [
        'cedrikspotions' => ['place' => 'inn', 'scene' => 'cedrikspotions', 'names' => ['cedrikspotions' => "Cedrik's Potions"]],
        'contracts' => ['scene' => 'contracts', 'names' => ['contracts' => 'The Contract Board']],
        'crazyaudrey' => ['place' => 'village', 'scene' => 'crazyaudrey', 'names' => ['crazyaudrey' => "Crazy Audrey's Garden"]],
        'dag' => ['place' => 'inn', 'scene' => 'dag', 'names' => ['dag' => "Dag's Bounty Board"]],
        'darkhorse' => ['scene' => 'darkhorse', 'event' => 'darkhorse', 'names' => ['darkhorse' => 'The Dark Horse Tavern'], 'namesettings' => ['darkhorse' => 'tavernname']],
        'drinks' => ['place' => 'inn', 'editor' => ['act', 'editor']],
        'game_dice' => ['scene' => 'darkhorse'],
        'game_fivesix' => ['scene' => 'darkhorse'],
        'game_stones' => ['scene' => 'darkhorse'],
        'outhouse' => ['place' => 'forest', 'scene' => 'outhouse', 'names' => ['outhouse' => 'The Outhouse']],
        'racedwarf' => ['scene' => 'greatkegs', 'village' => 'qexelcrag', 'places' => ['mercenarycamp.php' => 'bestiarium', 'runmodule.php:drinks' => 'greatkegs'],
            'names' => ['qexelcrag' => 'Qexelcrag', 'bestiarium' => 'A Bestiarium', 'greatkegs' => 'Great Kegs of Ale']],
        'raceelf' => ['village' => 'glorfindal', 'places' => ['weapons.php' => 'gadrielsweapons'], 'names' => ['glorfindal' => 'Glorfindal', 'gadrielsweapons' => "Gadriel's Weapons"]],
        'racehuman' => ['village' => 'romar', 'places' => ['stables.php' => 'bertoldsbestiary'], 'names' => ['romar' => 'Romar', 'bertoldsbestiary' => "Bertold's Bestiary"]],
        'racetroll' => ['village' => 'glukmoore', 'names' => ['glukmoore' => 'Glukmoore']],
        'villages' => ['scene' => 'travel', 'variant' => 'road', 'names' => ['travel' => 'Travel', 'road' => 'The Road']],
    ];

    /** Gives Art the bundled modules' art, as the page does for the modules that are on. */
    public static function load(): void
    {
        ModuleArt::load(self::ART);
    }

    /** @return array<string, string> module => the place its pages sit in */
    public static function places(): array
    {
        return self::column('place');
    }

    /** @return array<string, string> module => its own scene */
    public static function scenes(): array
    {
        return self::column('scene');
    }

    /** @return array<string, string> module => the scene its pages choose by state */
    public static function variants(): array
    {
        return self::column('variant');
    }

    /** @return list<string> the scenes an encounter chooses */
    public static function events(): array
    {
        return array_values(self::column('event'));
    }

    /** @return array<string, string> race module => the scene of its village */
    public static function villages(): array
    {
        return self::column('village');
    }

    /** @return array<string, array<string, string>> race module => [page => scene] */
    public static function racePlaces(): array
    {
        return array_filter(array_map(static fn (array $art): array => $art['places'] ?? [], self::ART));
    }

    /** @return array<string, string> every scene the modules name => its English name */
    public static function names(): array
    {
        return array_merge(...array_map(static fn (array $art): array => $art['names'] ?? [], array_values(self::ART)));
    }

    /** @return array<string, string> */
    private static function column(string $key): array
    {
        return array_filter(array_map(static fn (array $art): string => $art[$key] ?? '', self::ART), static fn (string $value): bool => $value !== '');
    }
}
