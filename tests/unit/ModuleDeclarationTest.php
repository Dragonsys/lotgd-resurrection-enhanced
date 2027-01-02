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

    /** What a module says to a master of a race: the master, the race and at least one of the two lines, all plain text (maintenance task 174). */
    public function testMasterTextsAreAMasterARaceAndTheirLines(): void
    {
        $good = ['master' => 'Gadriel the Elven Ranger', 'race' => 'Elf', 'win' => 'Win line.', 'lose' => 'Lose line.'];
        self::assertSame([$good], ModuleDeclaration::masterTexts([$good]));
        self::assertSame([['master' => 'M', 'race' => 'Elf', 'win' => 'Only this.', 'lose' => null]], ModuleDeclaration::masterTexts([['master' => 'M', 'race' => 'Elf', 'win' => 'Only this.']]));
        self::assertSame([['master' => 'M', 'race' => 'Elf', 'win' => null, 'lose' => 'Only that.']], ModuleDeclaration::masterTexts([['master' => 'M', 'race' => 'Elf', 'lose' => 'Only that.']]));
        $bad = [
            ['master' => 'M', 'race' => 'Elf'],
            ['master' => 'M', 'race' => 'Elf', 'win' => ''],
            ['master' => '', 'race' => 'Elf', 'win' => 'x'],
            ['master' => 'M', 'race' => '', 'win' => 'x'],
            ['master' => str_repeat('m', 51), 'race' => 'Elf', 'win' => 'x'],
            ['master' => 'M', 'race' => str_repeat('r', 26), 'win' => 'x'],
            ['master' => 'M', 'race' => 'Elf', 'win' => str_repeat('w', 121)],
            ['master' => 'M', 'race' => 'Elf', 'win' => 'x', 'lose' => str_repeat('l', 121)],
            ['master' => 'M', 'race' => 'Elf', 'win' => "two\nlines"],
            ['master' => 'M', 'race' => 'Elf', 'win' => "bad \xff bytes"],
            ['master' => 7, 'race' => 'Elf', 'win' => 'x'],
            ['master' => 'M', 'race' => ['Elf'], 'win' => 'x'],
            ['master' => 'M', 'race' => 'Elf', 'win' => ['x']],
            'not a list', null, 5,
        ];
        self::assertSame([], ModuleDeclaration::masterTexts($bad));
        foreach ([null, 'Gadriel', 5, false] as $declared) { self::assertSame([], ModuleDeclaration::masterTexts($declared), var_export($declared, true)); }
        // A good entry among bad ones is kept, and only a limited number of entries are read.
        self::assertSame([$good], ModuleDeclaration::masterTexts(array_merge($bad, [$good])));
        self::assertLessThanOrEqual(ModuleDeclaration::MAX_ENTRIES, count(ModuleDeclaration::masterTexts(array_fill(0, 500, $good))));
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

    /** Maintenance task 173: `reset_tables` is plain names of tables the game does not own, in any case. */
    public function testResetTablesArePlainNamesOfTablesTheGameDoesNotOwn(): void
    {
        $core = ['accounts', 'settings', 'Module_Userprefs'];
        self::assertSame(['bounty', 'villages_list'], ModuleDeclaration::resetTables(['bounty', 'villages_list', 'bounty'], $core));
        // A table of the game's is refused whatever its case, and the names around it still count.
        self::assertSame(['bounty'], ModuleDeclaration::resetTables(['accounts', 'ACCOUNTS', 'Settings', 'module_userprefs', 'bounty'], $core));
        // Anything that is not a plain table name is dropped: quoting, schema names, spaces, a line break, an empty or a long name, and not a string.
        self::assertSame([], ModuleDeclaration::resetTables(['a b', 'x;drop', '', 'bad-name', '`bounty`', 'db.bounty', "bounty\n", str_repeat('a', 51), 5, null, ['bounty'], true], $core));
        // A declaration that is not a list names nothing.
        foreach ([null, false, 'bounty', 5, new \stdClass()] as $declared) {
            self::assertSame([], ModuleDeclaration::resetTables($declared, $core), var_export($declared, true));
        }
        // The list is cut at the limit of entries.
        $many = array_map(static fn (int $n): string => 'table_' . $n, range(1, ModuleDeclaration::MAX_ENTRIES + 10));
        self::assertCount(ModuleDeclaration::MAX_ENTRIES, ModuleDeclaration::resetTables($many, []));
    }

    /** Maintenance task 173: `fight_types` are short lower-case words, and never a type the game stores for its own fights. */
    public function testFightTypesAreWordsThatTheGameDoesNotUseForItsOwnFights(): void
    {
        self::assertSame(['travel', 'ambush'], ModuleDeclaration::fightTypes(['travel', 'ambush', 'travel']));
        foreach (ModuleDeclaration::CORE_FIGHT_TYPES as $own) {
            self::assertSame(['travel'], ModuleDeclaration::fightTypes([$own, 'travel']), $own);
        }
        self::assertSame(['forest', 'dragon', 'train', 'graveyard', 'pvp'], ModuleDeclaration::CORE_FIGHT_TYPES);
        self::assertSame([], ModuleDeclaration::fightTypes(['Travel', 'two words', 'travel2', '', str_repeat('a', 21), "travel\n", 5, null, ['travel']]));
        foreach ([null, false, 'travel', 5] as $declared) {
            self::assertSame([], ModuleDeclaration::fightTypes($declared), var_export($declared, true));
        }
        self::assertCount(ModuleDeclaration::MAX_ENTRIES, ModuleDeclaration::fightTypes(array_map(static fn (int $n): string => 'type' . str_repeat('x', $n % 10) . chr(97 + intdiv($n, 10)) . chr(97 + $n % 10), range(0, 99))));
    }

    /**
     * Maintenance task 175: `upload_kinds` are folder names that start with the declaring module's own name, a hyphen and one
     * word of lower-case letters and digits, within 40 bytes; never a kind the game keeps for its own pictures, and never
     * another module's name in front.
     */
    public function testUploadKindsAreTheDeclaringModulesOwnFolderNames(): void
    {
        self::assertSame(['villages-monster', 'villages-village'], ModuleDeclaration::uploadKinds(['villages-monster', 'villages-village', 'villages-monster'], 'villages'));
        self::assertSame(['mod2-x9'], ModuleDeclaration::uploadKinds(['mod2-x9'], 'mod2'));
        self::assertSame(['creature', 'master', 'mount'], ModuleDeclaration::CORE_UPLOAD_KINDS);
        // A kind of the game's own, or of another module's name, is not the module's to declare.
        foreach ([['creature'], ['master'], ['mount'], ['mount-x'], ['villages-monster'], ['villagesx-monster'], ['villages'], ['villages-'], ['-monster'], ['Villages-monster']] as $declared) {
            self::assertSame([], ModuleDeclaration::uploadKinds($declared, 'racefoo'), json_encode($declared));
        }
        self::assertSame([], ModuleDeclaration::uploadKinds(['mount-x', 'creature-x', 'villages-x'], 'villagesx'), 'a kind that only starts like the module\'s name');
        // The shape: one word of lower-case letters and digits, no slash, dot, capital, underscore, space, new line or second hyphen.
        foreach (['villages-Monster', 'villages-mon ster', 'villages-mon_ster', 'villages-mon-ster', 'villages-mon.ster', 'villages-mon/ster', 'villages-../x',
                  "villages-monster\n", 'villages--monster', 'villages-m\u{e9}', 'villages-' . str_repeat('a', 21), ' villages-monster', 'villages-monster ', '',
                  5, null, ['villages-monster'], true] as $bad) {
            self::assertSame([], ModuleDeclaration::uploadKinds([$bad], 'villages'), var_export($bad, true));
        }
        self::assertSame(['villages-' . str_repeat('a', 20)], ModuleDeclaration::uploadKinds(['villages-' . str_repeat('a', 20)], 'villages'), 'the longest word');
        // A module whose name cannot be a folder's (a capital, an underscore, a digit first, too long) declares none.
        foreach (['Villages', 'game_dice', '2villages', '', 'a-b', str_repeat('a', 20)] as $module) {
            self::assertSame([], ModuleDeclaration::uploadKinds([$module . '-monster', 'villages-monster'], $module), $module);
        }
        self::assertSame([str_repeat('a', 19) . '-' . str_repeat('b', 20)], ModuleDeclaration::uploadKinds([str_repeat('a', 19) . '-' . str_repeat('b', 20)], str_repeat('a', 19)));
        foreach ([null, false, 'villages-monster', 5, new \stdClass()] as $declared) {
            self::assertSame([], ModuleDeclaration::uploadKinds($declared, 'villages'), var_export($declared, true));
        }
        $many = array_map(static fn (int $n): string => 'villages-k' . $n, range(1, ModuleDeclaration::MAX_ENTRIES + 10));
        self::assertCount(ModuleDeclaration::MAX_ENTRIES, ModuleDeclaration::uploadKinds($many, 'villages'));
        foreach (ModuleDeclaration::uploadKinds($many, 'villages') as $kind) {
            self::assertLessThanOrEqual(ModuleDeclaration::MAX_UPLOAD_KIND, strlen($kind));
        }
    }

    /** Maintenance task 173: `event_links` are the event types a module runs on its own page. */
    public function testEventLinksAreEventTypes(): void
    {
        self::assertSame(['travel', 'village'], ModuleDeclaration::eventLinks(['travel', 'village', 'travel']));
        self::assertSame([], ModuleDeclaration::eventLinks(['Travel', '', 'a b', "travel\n", 5, null, ['travel']]));
        foreach ([null, false, 'travel', 5] as $declared) {
            self::assertSame([], ModuleDeclaration::eventLinks($declared), var_export($declared, true));
        }
    }

    /** Maintenance task 173: a module may only be asked about an address of its own runmodule page. */
    public function testAModuleIsAskedOnlyAboutItsOwnPage(): void
    {
        $own = 'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&';
        self::assertTrue(ModuleDeclaration::ownEventLink('villages', $own));
        self::assertTrue(ModuleDeclaration::ownEventLink('villages', 'runmodule.php?module=villages&'));
        foreach ([
            'forest.php?', 'travel.php?', 'village.php?', '', 'runmodule.php?', 'runmodule.php?module=villages',
            'runmodule.php?module=other&city=Elysombra&d=1&continue=1&',
            'runmodule.php?module=villagesx&city=Elysombra&',
            'runmodule.php?module=villages&city=Elysombra',
            'runmodule.php?module=villages&city=a b&', 'runmodule.php?module=villages&city=a"b&', 'runmodule.php?module=villages&city=<b>&',
            "runmodule.php?module=villages&city=a\n&", 'runmodule.php?module=villages&city=a\\b&',
            'http://example.test/runmodule.php?module=villages&city=a&', '/runmodule.php?module=villages&city=a&',
            'runmodule.php?module=villages&' . str_repeat('a', ModuleDeclaration::MAX_LINK),
        ] as $link) {
            self::assertFalse(ModuleDeclaration::ownEventLink('villages', $link), $link);
        }
        // Another module's name in front of the page never matches, and neither does a module name that is not a name.
        self::assertFalse(ModuleDeclaration::ownEventLink('vill', $own));
        self::assertFalse(ModuleDeclaration::ownEventLink('villages&city=Elysombra&d=1', $own));
        self::assertFalse(ModuleDeclaration::ownEventLink('', 'runmodule.php?module=&'));
        self::assertFalse(ModuleDeclaration::ownEventLink('../villages', 'runmodule.php?module=../villages&'));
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
