<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\ModuleDeclaration;
use Resurrection\Ui\ModuleArt;

require_once __DIR__ . '/../../lib/dbwrapper_pdo.php';

/**
 * Where the core finds what a module declares (maintenance task 169, issue #281; docs/MAINT169-20261230.md), against the
 * installed game: that the bundled modules declare exactly what the core's lists held before, that a module which is
 * off or not installed contributes only what it should, and that each core function that read a list reads the
 * declaration now. Runs after FreshInstallTest against its disposable schema.
 */
final class ModuleDeclarationsLoaderTest extends TestCase
{
    /** @var list<array<string, mixed>> the rows of `modules` as the test found them */
    private array $found = [];

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { self::markTestSkipped('Requires installed disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'translator', 'sanitize', 'http', 'datetime', 'pageparts', 'event_security', 'typed_editor', 'game_reset'] as $library) { require_once 'lib/' . $library . '.php'; }
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        foreach (['module_settings', 'module_prefs', 'module_preload', 'translation_namespace_stack'] as $key) { $GLOBALS[$key] = []; }
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = 'village.php';
        $GLOBALS['SCRIPT_NAME'] = 'village.php';
        translator_setup();
        $this->found = db_query('SELECT * FROM modules');
        self::assertGreaterThanOrEqual(20, count($this->found), 'the bundled modules are installed');
    }

    protected function tearDown(): void
    {
        ModuleArt::clear();
        if ($this->found === []) { return; }
        // The modules table goes back as the test found it, whatever it switched or removed.
        db_query('DELETE FROM modules');
        foreach ($this->found as $row) { self::insert($row); }
    }

    /** @param array<string, mixed> $row */
    private static function insert(array $row): void
    {
        db_query('INSERT INTO modules (' . implode(',', array_map(static fn (string $column): string => "`$column`", array_keys($row))) . ') VALUES ('
            . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
    }

    /** @return array<string, array<string, mixed>> */
    private static function schema(string $module): array
    {
        return \Resurrection\Http\SettingDescriptor::declare(resurrection_module_info_of($module, true)['settings']);
    }

    /** Every installed module's declaration under a key, however the module is switched. */
    private static function all(string $key): array
    {
        return resurrection_module_declarations($key, true);
    }

    public function testTheSevenSecuredEventsAreThoseTheCoreListedBefore(): void
    {
        $events = ['crazyaudrey' => ['play', 'run'], 'fairy' => ['give', 'dont'], 'findgem' => [], 'findgold' => [], 'foilwench' => ['give', 'dont'],
            'glowingstream' => ['drink', 'nodrink'], 'goldmine' => ['mine', 'no']];
        $found = array_map([ModuleDeclaration::class, 'securedEvent'], self::all(ModuleDeclaration::SECURED_EVENT));
        self::assertSame(array_keys($events), array_keys($found));
        foreach ($events as $module => $ops) {
            self::assertTrue(resurrection_secured_event($module), $module);
            self::assertSame($ops, $found[$module]['ops'], $module);
            self::assertSame($module === 'goldmine', $found[$module]['state'], $module);
            self::assertSame(['', 'search', ...$ops], ModuleDeclaration::eventOperations($found[$module]), $module);
        }
        // Everything else is no secured event, a module of the game or not.
        foreach (['dag', 'drinks', 'villages', 'contracts', 'nosuchmodule', ''] as $module) { self::assertFalse(resurrection_secured_event($module), $module); }
        // The gold mine's state is its own module's answer.
        self::assertTrue(function_exists('goldmine_eventstate'));
    }

    /** A secured event stays secured while its module is off, and a module that is not installed has none. */
    public function testAnEventStaysSecuredWhileItsModuleIsOffAndNeverWhileItIsNotInstalled(): void
    {
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['fairy']);
        self::assertTrue(resurrection_secured_event('fairy'));
        db_query('DELETE FROM modules WHERE modulename=?', true, ['goldmine']);
        self::assertFalse(resurrection_secured_event('goldmine'));
        self::assertNull(resurrection_event_declaration('goldmine'));
    }

    public function testASecuredEventThatDeclaresStateButAnswersNoneIsRefused(): void
    {
        $this->expectException(\DomainException::class);
        resurrection_event_state('fairy');
    }

    public function testTheSettingRulesAreThoseTheEditorHeldBefore(): void
    {
        $rules = ['cedrikspotions' => [['minrand', 'maxrand']], 'findgold' => [['mingold', 'maxgold']], 'dag' => [['bountymin', 'bountymax']], 'villages' => [['safechance', 'dangerchance']]];
        foreach ($rules as $module => $pairs) { self::assertSame($pairs, resurrection_settings_pairs($module), $module); }
        self::assertSame([], resurrection_settings_pairs('drinks'));
        self::assertSame([], resurrection_settings_pairs('sethsong'));
        self::assertSame(7, count(resurrection_settings_pairs('core')));
        $cedrik = ModuleDeclaration::settingRules(resurrection_module_setting_rules('cedrikspotions'), self::schema('cedrikspotions'));
        self::assertSame(['charmgain' => 0, 'vitalgain' => 0, 'tempgain' => 0], $cedrik['minimums']);
        self::assertSame([['setting' => 'randcost', 'low' => 'minrand', 'high' => 'maxrand', 'when' => ['random', '1']]], $cedrik['within']);
    }

    /** The editor refuses what it refused before: a reversed range, a gain below zero and a random cost outside its range. */
    public function testTheEditorRefusesTheSameSavesThroughTheDeclaration(): void
    {
        $schema = self::schema('cedrikspotions');
        $good = [];
        foreach ($schema as $key => $descriptor) { $good[$key] = (string)$descriptor['default']; }
        resurrection_settings_rules('cedrikspotions', $schema, $good);
        foreach ([['minrand' => '9', 'maxrand' => '3', 'random' => '0'], ['charmgain' => '-1'], ['random' => '1', 'randcost' => '9', 'minrand' => '3', 'maxrand' => '4']] as $change) {
            try {
                resurrection_settings_rules('cedrikspotions', $schema, $change + $good);
                self::fail('refused: ' . json_encode($change));
            } catch (\DomainException) {
                self::assertTrue(true);
            }
        }
        // A rule is checked while the module is off, as its form is.
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['cedrikspotions']);
        $this->expectException(\DomainException::class);
        resurrection_settings_rules('cedrikspotions', $schema, ['minrand' => '9', 'maxrand' => '3', 'random' => '0'] + $good);
    }

    /**
     * The potion shop checks its buff exactly, as the core's own schema used to by its id; since maintenance task 171 so do the two
     * specialty modules, for the buffs the core used to name for them.
     */
    public function testTheExactBuffsAreThoseTheCoreCheckedBefore(): void
    {
        self::assertSame(['cedrikspotions' => ['transmute'], 'specialtydarkarts' => ['da1', 'da2', 'da3', 'da5', 'da0'],
            'specialtythiefskills' => ['ts1', 'ts2', 'ts3', 'ts5', 'ts0']],
            array_map([ModuleDeclaration::class, 'exactBuffs'], self::all(ModuleDeclaration::EXACT_BUFFS)));
        self::assertSame('specialtydarkarts', resurrection_exact_buff_owner('da3'));
        self::assertSame('specialtythiefskills', resurrection_exact_buff_owner('ts0'));
        // The game's own specialty has no module: its buffs are the core's (SpecialtyBuffState).
        self::assertNull(resurrection_exact_buff_owner('mp1'));
        self::assertSame('cedrikspotions', resurrection_exact_buff_owner('transmute'));
        self::assertNull(resurrection_exact_buff_owner('mount'));
        // Kept while the module is off, so the buff stays checked; gone with the module's row.
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['cedrikspotions']);
        resurrection_invalidate_module_runtime('cedrikspotions');
        self::assertSame('cedrikspotions', resurrection_exact_buff_owner('transmute'));
        db_query('DELETE FROM modules WHERE modulename=?', true, ['cedrikspotions']);
        resurrection_invalidate_module_runtime('cedrikspotions');
        self::assertNull(resurrection_exact_buff_owner('transmute'));
        self::assertNull(resurrection_exact_buff('transmute', ['name' => 'anything']));
        resurrection_invalidate_module_runtime('cedrikspotions');
    }

    /** The skeleton warrior is the one companion a module checks exactly: the Dark Arts module, which writes it. */
    public function testTheSkeletonWarriorIsTheDarkArtsModulesOwnCompanion(): void
    {
        self::assertSame(['specialtydarkarts' => ['skeleton_warrior']], array_map([ModuleDeclaration::class, 'exactCompanions'], self::all(ModuleDeclaration::EXACT_COMPANIONS)));
        self::assertSame('specialtydarkarts', resurrection_exact_companion_owner('skeleton_warrior'));
        self::assertNull(resurrection_exact_companion_owner('Mortimer'));
        self::assertNull(resurrection_exact_companion('Mortimer', ['name' => 'anything']));
        // Kept while the module is off, so the companion stays checked.
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['specialtydarkarts']);
        resurrection_invalidate_module_runtime('specialtydarkarts');
        self::assertSame('specialtydarkarts', resurrection_exact_companion_owner('skeleton_warrior'));
        // Gone with the module's row: no module owns the id, and nothing of the game names it.
        db_query('DELETE FROM modules WHERE modulename=?', true, ['specialtydarkarts']);
        resurrection_invalidate_module_runtime('specialtydarkarts');
        self::assertNull(resurrection_exact_companion_owner('skeleton_warrior'));
        self::assertNull(resurrection_exact_companion('skeleton_warrior', ['name' => 'anything']));
        resurrection_invalidate_module_runtime('specialtydarkarts');
    }

    /** The two modules declare their specialty: the code, the name and the skills the core listed by name before. */
    public function testTheSpecialtiesAreThoseTheModulesDeclare(): void
    {
        db_query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', true, ['specialtydarkarts', 'specialtythiefskills']);
        $all = resurrection_specialty_declarations(true);
        self::assertSame(['DA', 'TS'], array_keys($all));
        self::assertSame(['module' => 'specialtydarkarts', 'name' => 'Dark Arts', 'levels' => [1 => 'Skeleton Crew', 2 => 'Voodoo', 3 => 'Curse Spirit', 5 => 'Wither Soul']], $all['DA']);
        self::assertSame(['module' => 'specialtythiefskills', 'name' => 'Thieving Skills', 'levels' => [1 => 'Insult', 2 => 'Poison Attack', 3 => 'Hidden Attack', 5 => 'Backstab']], $all['TS']);
        // The game's own is no module's declaration.
        self::assertArrayNotHasKey('MP', $all);
        self::assertSame(['DA', 'TS'], array_keys(resurrection_specialty_declarations()));
    }

    /** A module that is off offers no specialty to choose and shows no skills, and one that is not installed has none at all. */
    public function testASpecialtyOfAModuleThatIsOffOrNotInstalledIsNotOffered(): void
    {
        db_query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', true, ['specialtydarkarts', 'specialtythiefskills']);
        self::assertSame(['DA', 'TS'], array_keys(resurrection_specialty_declarations()));
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['specialtydarkarts']);
        self::assertSame(['TS'], array_keys(resurrection_specialty_declarations()));
        self::assertSame(['DA', 'TS'], array_keys(resurrection_specialty_declarations(true)));
        db_query('DELETE FROM modules WHERE modulename=?', true, ['specialtythiefskills']);
        self::assertSame([], resurrection_specialty_declarations());
        self::assertSame(['DA'], array_keys(resurrection_specialty_declarations(true)));
    }

    public function testTheNewDayIntegersAreThoseTheCoreCheckedBefore(): void
    {
        $expected = ['drinks' => ['prefs' => ['drunkeness' => [0, 999999999]], 'settings' => []]];
        // The game's own specialty keeps its two numbers in the account, and the game's own race its bonus in a game setting
        // (lib/newday_daily.php checks them there), so only the two specialty modules declare.
        foreach (['specialtydarkarts', 'specialtythiefskills'] as $module) { $expected[$module] = ['prefs' => ['skill' => [0, 999999999], 'uses' => [0, 999999999]], 'settings' => []]; }
        ksort($expected);
        $found = array_map([ModuleDeclaration::class, 'newdayIntegers'], self::all(ModuleDeclaration::NEWDAY_INTEGERS));
        self::assertSame($expected, $found);
    }

    /** The new day reads the integers of the modules that are on and nothing of one that is off. */
    public function testTheNewDayReadsOnlyTheModulesThatAreOn(): void
    {
        db_query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', true, ['drinks', 'specialtydarkarts']);
        $on = resurrection_module_declarations(ModuleDeclaration::NEWDAY_INTEGERS);
        self::assertArrayHasKey('drinks', $on);
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['drinks']);
        $off = resurrection_module_declarations(ModuleDeclaration::NEWDAY_INTEGERS);
        self::assertArrayNotHasKey('drinks', $off);
        self::assertArrayHasKey('specialtydarkarts', $off);
        self::assertArrayHasKey('drinks', resurrection_module_declarations(ModuleDeclaration::NEWDAY_INTEGERS, true));
    }

    public function testAResetKeepsTheDrinkEditorsTwoPreferencesAndWhatAHookAdds(): void
    {
        self::assertSame(['drinks:canedit', 'drinks:noslur'], resurrection_reset_keep_prefs([]));
        self::assertSame(['drinks:canedit', 'drinks:noslur', 'contracts:rsetpref'], resurrection_reset_keep_prefs(['keepprefs' => ['contracts:rsetpref', 'drinks:canedit', 'bad', 'a:b:c', 5]]));
        self::assertSame(['drinks:canedit', 'drinks:noslur'], resurrection_reset_keep_prefs('not an array'));
        // Kept while the module is off too: the reset would otherwise delete a staff permission.
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['drinks']);
        self::assertSame(['drinks:canedit', 'drinks:noslur'], resurrection_reset_keep_prefs([]));
        [$rule, $kept] = resurrection_reset_keep_rule(['drinks:canedit', 'drinks:noslur']);
        self::assertSame('1=1 AND NOT (modulename=? AND setting=?) AND NOT (modulename=? AND setting=?)', $rule);
        self::assertSame(['drinks', 'canedit', 'drinks', 'noslur'], $kept);
        self::assertSame(['1=1', []], resurrection_reset_keep_rule([]));
        // A module that is not installed keeps nothing.
        db_query('DELETE FROM modules WHERE modulename=?', true, ['drinks']);
        self::assertSame([], resurrection_reset_keep_prefs([]));
    }

    /** The art the bundled modules declare is what the tests that need no database load (BundledModuleArt), and is all valid. */
    public function testTheBundledModulesDeclareTheArtTheCoreListedBefore(): void
    {
        $declared = self::all(ModuleArt::KEY);
        self::assertSame(BundledModuleArt::ART, $declared);
        foreach ($declared as $module => $raw) { self::assertSame($raw, ModuleArt::clean($raw), $module); }
    }

    /** Only a module that is on gives the art of its pages: a module that is off or not installed gives none. */
    public function testTheArtOfAModuleThatIsOffOrNotInstalledIsNotLoaded(): void
    {
        db_query('UPDATE modules SET active=1 WHERE modulename=?', true, ['dag']);
        self::assertArrayHasKey('dag', resurrection_module_declarations(ModuleArt::KEY));
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['dag']);
        self::assertArrayNotHasKey('dag', resurrection_module_declarations(ModuleArt::KEY));
        db_query('DELETE FROM modules WHERE modulename=?', true, ['dag']);
        self::assertArrayNotHasKey('dag', resurrection_module_declarations(ModuleArt::KEY, true));
        self::assertNull(resurrection_module_declaration('dag', ModuleArt::KEY, true));
        self::assertNull(resurrection_module_info_of('dag', true));
    }

    /** The row of `modules` keeps the keys it always kept: a declaration is read from the module, so an upgraded game and a fresh one agree. */
    public function testTheStoredListOfKeysLeavesTheDeclarationsOut(): void
    {
        $info = ['name' => 'X', 'version' => '1', 'secured_event' => [], 'setting_rules' => [], 'newday_integers' => [], 'keep_prefs' => [], 'exact_buffs' => [],
            'exact_companions' => [], 'specialty' => [], 'reset_tables' => [], 'fight_types' => [], 'event_links' => [], 'master_texts' => [], 'upload_kinds' => [], 'art' => [], 'settings' => [], 'prefs' => []];
        self::assertSame('|name|version|settings|prefs|', resurrection_module_infokeys($info));
        self::assertSame('||', resurrection_module_infokeys(['art' => []]));
        foreach ($this->found as $row) {
            foreach (['secured_event', 'setting_rules', 'newday_integers', 'keep_prefs', 'exact_buffs', 'exact_companions', 'specialty', 'reset_tables', 'fight_types', 'event_links', 'master_texts', 'upload_kinds', 'art'] as $key) {
                self::assertStringNotContainsString('|' . $key . '|', (string)$row['infokeys'], $row['modulename']);
            }
        }
    }

    public function testAModuleWithNoFileOrAnUnsafeNameIsNeverLoaded(): void
    {
        foreach (['nosuchmodule', '../lib/constants', 'a b', ''] as $module) {
            self::assertNull(resurrection_module_info_load($module, true, true), $module);
        }
    }
}
