<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\ModuleDeclaration;
use Resurrection\Ui\Art;
use Resurrection\Ui\ModuleArt;

/**
 * What a module declares in its `_getmoduleinfo()` and how the core checks it (maintenance task 169, issue #281;
 * docs/MAINT169-20261230.md). The checks are pure, so these tests need no database: a declaration that is not what it
 * should be is cleaned, and the one thing that must never happen, a guard that goes missing because a declaration was
 * wrong, does not.
 */
final class ModuleDeclarationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../src/Game/ModuleDeclaration.php';
        require_once __DIR__ . '/../../src/Ui/Art.php';
    }

    protected function tearDown(): void
    {
        ModuleArt::clear();
    }

    public function testNoDeclarationNoSecuredEvent(): void
    {
        foreach ([null, false] as $declared) { self::assertNull(ModuleDeclaration::securedEvent($declared), var_export($declared, true)); }
    }

    /** The guard never goes missing: an event that declares anything at all is secured, however wrong the rest is. */
    public function testAnyDeclarationAtAllStillSecuresTheEvent(): void
    {
        foreach ([true, 1, 'yes', [], 'ops', ['ops' => 'give'], ['ops' => [1, null, ['x']]], ['state' => 'yes']] as $declared) {
            $event = ModuleDeclaration::securedEvent($declared);
            self::assertNotNull($event, var_export($declared, true));
            self::assertSame([], $event['ops'], var_export($declared, true));
            self::assertFalse($event['state'], var_export($declared, true));
        }
    }

    public function testASecuredEventsChoicesAreWordsAndNeverTheSearch(): void
    {
        $event = ModuleDeclaration::securedEvent(['ops' => ['give', 'dont', 'give', 'search', 'Bad', 'two words', '', 'a1', "x\n", 7, 'ok'], 'state' => true]);
        self::assertSame(['give', 'dont', 'ok'], $event['ops']);
        self::assertTrue($event['state']);
        // The entrance is always allowed, first, and a module cannot take it away or name it twice.
        self::assertSame(['', 'search', 'give', 'dont', 'ok'], ModuleDeclaration::eventOperations($event));
        self::assertSame(['', 'search'], ModuleDeclaration::eventOperations(['ops' => [], 'state' => false]));
        self::assertSame(ModuleDeclaration::MAX_OPS, count(ModuleDeclaration::securedEvent(['ops' => range('a', 'z')])['ops']));
        // Only a true value binds the state: 1, "1" and "true" do not.
        foreach ([1, '1', 'true', null] as $state) { self::assertFalse(ModuleDeclaration::securedEvent(['state' => $state])['state'], var_export($state, true)); }
    }

    public function testSettingPairsKeepOnlyTwoSettingNames(): void
    {
        self::assertSame([['a', 'b'], ['c_1', 'd']], ModuleDeclaration::settingPairs(['pairs' => [['a', 'b'], ['a'], ['a', 'b', 'c'], 'ab', ['c_1', 'd'], ['x y', 'z'], [1.5, 'z'], [null, 'z']]]));
        foreach ([null, 'pairs', [], ['pairs' => 'a'], ['pairs' => null]] as $declared) { self::assertSame([], ModuleDeclaration::settingPairs($declared), var_export($declared, true)); }
    }

    public function testSettingRulesNamingASettingTheModuleLacksAreLeftOut(): void
    {
        $schema = ['low' => [], 'high' => [], 'amount' => [], 'mode' => []];
        $rules = ModuleDeclaration::settingRules([
            'pairs' => [['low', 'high'], ['low', 'missing'], ['missing', 'high']],
            'minimums' => ['amount' => 0, 'missing' => 1, 'high' => '5', 'low' => 1.5],
            'within' => [
                ['setting' => 'amount', 'low' => 'low', 'high' => 'high', 'when' => ['mode' => '1']],
                ['setting' => 'amount', 'low' => 'low', 'high' => 'high'],
                ['setting' => 'missing', 'low' => 'low', 'high' => 'high'],
                ['setting' => 'amount', 'low' => 'low', 'high' => 'high', 'when' => ['missing' => '1']],
                ['setting' => 'amount', 'low' => 'low', 'high' => 'high', 'when' => ['mode' => 1]],
                ['setting' => 'amount', 'low' => 'low', 'high' => 'high', 'when' => ['mode' => '1', 'low' => '2']],
                'amount',
            ],
        ], $schema);
        self::assertSame([['low', 'high']], $rules['pairs']);
        self::assertSame(['amount' => 0], $rules['minimums']);
        self::assertSame([
            ['setting' => 'amount', 'low' => 'low', 'high' => 'high', 'when' => ['mode', '1']],
            ['setting' => 'amount', 'low' => 'low', 'high' => 'high', 'when' => null],
        ], $rules['within']);
        self::assertSame(['pairs' => [], 'minimums' => [], 'within' => []], ModuleDeclaration::settingRules('rules', $schema));
        self::assertSame(['pairs' => [], 'minimums' => [], 'within' => []], ModuleDeclaration::settingRules(null, $schema));
    }

    public function testNewDayIntegersKeepTheirBoundsOrTheWidestOnes(): void
    {
        $found = ModuleDeclaration::newdayIntegers([
            'prefs' => ['skill' => [0, 999999999], 'odd' => [5, 1], 'text' => ['0', '9'], 'short' => [3], 'huge' => [0, 4294967296], 'bad name' => [0, 1], 'none' => null],
            'settings' => ['bonus' => [0, 4294967295], 'low' => [-2147483649, 5]],
        ]);
        self::assertSame([0, 999999999], $found['prefs']['skill']);
        // A bound that is not usable never turns the check off: the value is still held to a whole number from 0 up.
        foreach (['odd', 'text', 'short', 'huge', 'none'] as $name) { self::assertSame([0, 4294967295], $found['prefs'][$name], $name); }
        self::assertArrayNotHasKey('bad name', $found['prefs']);
        self::assertSame([0, 4294967295], $found['settings']['bonus']);
        self::assertSame([0, 4294967295], $found['settings']['low']);
        self::assertSame(['prefs' => [], 'settings' => []], ModuleDeclaration::newdayIntegers('prefs'));
        self::assertSame(['prefs' => [], 'settings' => []], ModuleDeclaration::newdayIntegers(null));
    }

    /** A module keeps only a preference of its own: the game puts the module's name in front, and a name with a colon is none. */
    public function testKeepPrefsAreTheModulesOwnNamesOnly(): void
    {
        self::assertSame(['canedit', 'noslur', '7'], ModuleDeclaration::keepPrefs(['canedit', 'noslur', 'canedit', 'drinks:canedit', 'a b', '', 7, null, ['x']]));
        foreach ([null, 'canedit', 5, false] as $declared) { self::assertSame([], ModuleDeclaration::keepPrefs($declared), var_export($declared, true)); }
    }

    /** A module names the buffs it checks exactly by id only; anything that is not a short plain id is dropped. */
    public function testExactBuffsAreIdsOnly(): void
    {
        self::assertSame(['transmute', 'a_1'], ModuleDeclaration::exactBuffs(['transmute', 'a_1', 'transmute', 'bad id', '', str_repeat('a', 65), 7, null, ['x']]));
        foreach ([null, 'transmute', 5, false] as $declared) { self::assertSame([], ModuleDeclaration::exactBuffs($declared), var_export($declared, true)); }
        self::assertCount(ModuleDeclaration::MAX_ENTRIES, ModuleDeclaration::exactBuffs(array_map(static fn (int $n): string => 'buff' . $n, range(1, 80))));
    }

    public function testExactCompanionsAreIdsOnlyLikeExactBuffs(): void
    {
        self::assertSame(['skeleton_warrior', 'a_1'], ModuleDeclaration::exactCompanions(['skeleton_warrior', 'a_1', 'skeleton_warrior', 'bad id', '', str_repeat('a', 65), 7, null, ['x']]));
        foreach ([null, 'skeleton_warrior', 5, false] as $declared) { self::assertSame([], ModuleDeclaration::exactCompanions($declared), var_export($declared, true)); }
    }

    /** A specialty is a code of two to ten letters, a name and the names of the skills at levels 1, 2, 3 and 5 (maintenance task 171). */
    public function testASpecialtyIsACodeANameAndItsSkills(): void
    {
        $good = ['code' => 'DA', 'name' => 'Dark Arts', 'levels' => [1 => 'Skeleton Crew', 2 => 'Voodoo', 3 => 'Curse Spirit', 5 => 'Wither Soul']];
        self::assertSame($good, ModuleDeclaration::specialty($good));
        // A module may offer fewer skills, and a longer code.
        self::assertSame(['code' => 'Wizardry', 'name' => 'Wizardry', 'levels' => [1 => 'Spark', 5 => 'Storm']],
            ModuleDeclaration::specialty(['code' => 'Wizardry', 'name' => 'Wizardry', 'levels' => [5 => 'Storm', 1 => 'Spark']]));
        self::assertSame(['code' => 'XX', 'name' => 'None', 'levels' => []], ModuleDeclaration::specialty(['code' => 'XX', 'name' => 'None', 'levels' => []]));
        $bad = [null, 'DA', [], ['code' => 'DA'], ['code' => 'D', 'name' => 'x', 'levels' => []], ['code' => 'ABCDEFGHIJK', 'name' => 'x', 'levels' => []],
            ['code' => 'D4', 'name' => 'x', 'levels' => []], ['code' => "DA\n", 'name' => 'x', 'levels' => []], ['code' => 7, 'name' => 'x', 'levels' => []],
            ['code' => 'DA', 'name' => '', 'levels' => []], ['code' => 'DA', 'name' => str_repeat('x', 41), 'levels' => []], ['code' => 'DA', 'name' => "a\tb", 'levels' => []],
            ['code' => 'DA', 'name' => "\xff", 'levels' => []], ['code' => 'DA', 'name' => 'x', 'levels' => 'none'], ['code' => 'DA', 'name' => 'x'],
            ['code' => 'DA', 'name' => 'x', 'levels' => [4 => 'Nope']], ['code' => 'DA', 'name' => 'x', 'levels' => [1 => '']],
            ['code' => 'DA', 'name' => 'x', 'levels' => [1 => ['Spark']]], ['code' => 'DA', 'name' => 'x', 'levels' => [1 => 'Spark', 'extra' => 'Nope']]];
        foreach ($bad as $declared) { self::assertNull(ModuleDeclaration::specialty($declared), json_encode($declared, JSON_PARTIAL_OUTPUT_ON_ERROR)); }
    }

    /** Mystical Powers is the game's own: no module can declare its code, in any case. */
    public function testNoModuleCanDeclareTheGamesOwnSpecialty(): void
    {
        foreach (['MP', 'mp', 'Mp'] as $code) {
            self::assertNull(ModuleDeclaration::specialty(['code' => $code, 'name' => 'Mystical Powers', 'levels' => []]), $code);
        }
        self::assertSame('MP', ModuleDeclaration::CORE_SPECIALTY);
        foreach (['MP', 'DA', 'Wizardry', 'ab'] as $code) { self::assertTrue(ModuleDeclaration::isSpecialtyCode($code), $code); }
        foreach (['', 'A', 'D4', 'ABCDEFGHIJK', "DA\n", ' DA', null, 5, []] as $code) { self::assertFalse(ModuleDeclaration::isSpecialtyCode($code), var_export($code, true)); }
    }

    public function testASceneDeclarationIsCleaned(): void
    {
        $clean = ModuleArt::clean([
            'place' => 'inn', 'scene' => 'my-scene', 'variant' => 'My Road', 'event' => 'tavern', 'village' => 'port',
            'editor' => ['act', 'editor'],
            'places' => ['stables.php' => 'stalls', 'runmodule.php:drinks' => 'cellar', '../x.php' => 'bad', 'ok.php' => 'Bad Scene'],
            'names' => ['stalls' => 'The Stalls', 'cellar' => "x\nbad", 'port' => str_repeat('a', 101), 'inn' => 'Renamed Inn'],
            'namesettings' => ['tavern' => 'tavernname', 'port' => 'bad name', 'forest' => 'forestname'],
            'unknown' => 'dropped',
        ]);
        self::assertSame(['place' => 'inn', 'scene' => 'my-scene', 'event' => 'tavern', 'village' => 'port', 'editor' => ['act', 'editor'],
            'places' => ['stables.php' => 'stalls', 'runmodule.php:drinks' => 'cellar'], 'names' => ['stalls' => 'The Stalls'],
            'namesettings' => ['tavern' => 'tavernname']], $clean);
        foreach (['place' => 'moon', 'scene' => '../x', 'event' => ['a'], 'village' => 'village', 'editor' => ['act']] as $key => $value) {
            self::assertArrayNotHasKey($key, ModuleArt::clean([$key => $value]), $key);
        }
        foreach ([null, 'art', 5, true] as $raw) { self::assertSame([], ModuleArt::clean($raw), var_export($raw, true)); }
    }

    /** The scenes the game itself names are the game's: a module cannot rename one, give one a setting or take one for a race village. */
    public function testAModuleCannotRenameOrClaimASceneTheGameOwns(): void
    {
        ModuleArt::load(['thief' => ['names' => ['inn' => 'Pirate Cove', 'fallback' => 'X', 'village' => 'Y'], 'namesettings' => ['village' => 'villagename', 'inn' => 'innname'], 'village' => 'village']]);
        self::assertNull(ModuleArt::name('inn'));
        self::assertNull(ModuleArt::nameSetting('village'));
        self::assertNull(ModuleArt::nameSetting('inn'));
        self::assertSame([], ModuleArt::villages());
    }

    public function testModulesAreReadInNameOrderAndAnUnsafeNameIsIgnored(): void
    {
        ModuleArt::load([
            'zeta' => ['scene' => 'late', 'names' => ['shared' => 'From Zeta']],
            'alpha' => ['scene' => 'early', 'names' => ['shared' => 'From Alpha'], 'village' => 'port'],
            'bad name' => ['scene' => 'hidden'],
            'empty' => ['scene' => '..'],
        ]);
        self::assertSame('From Alpha', ModuleArt::name('shared'));
        self::assertSame('early', ModuleArt::scene('alpha'));
        self::assertNull(ModuleArt::scene('bad name'));
        self::assertNull(ModuleArt::scene('empty'));
        self::assertSame(['alpha', 'zeta'], array_keys(self::visible()));
        self::assertTrue(ModuleArt::isVillage('port'));
        self::assertSame(['alpha', Art::VILLAGE_SETTING], ModuleArt::nameSetting('port'));
        ModuleArt::clear();
        self::assertNull(ModuleArt::scene('alpha'));
        self::assertSame([], ModuleArt::villages());
    }

    /** @return array<string, string> the scene of every module that has one */
    private static function visible(): array
    {
        $found = [];
        foreach (['alpha', 'zeta', 'bad name', 'empty'] as $module) {
            $scene = ModuleArt::scene($module);
            if ($scene !== null) { $found[$module] = $scene; }
        }
        return $found;
    }
}
