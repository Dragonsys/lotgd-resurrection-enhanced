<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../lib/dbwrapper_pdo.php';

/**
 * Human as the game's own race (maintenance task 174, issue #281; docs/MAINT174-20270101.md). It was the bundled module
 * `racehuman`; it is now code in lib/race_human.php that works from two game settings and needs no module row at all, so it
 * can be neither switched off nor uninstalled. Runs after FreshInstallTest against its disposable schema.
 */
final class HumanRaceCoreTest extends TestCase
{
    private const MODULE_TABLES = ['modules', 'module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs'];
    private const RACE_MODULES = ['raceelf', 'racedwarf', 'racetroll', 'villages'];
    /** @var array<string, list<array<string, mixed>>> each module table's rows as the test found them */
    private array $found = [];
    /** @var array<string, string|null> the settings the test may change, as it found them */
    private array $settings = [];

    public static function setUpBeforeClass(): void
    {
        // Loaded once: the libraries that install the application's error handler do so when they load.
        ob_start();
        foreach (['constants','datacache','settings','modules','output','translator','sanitize','holiday_texts','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil','module_declarations','player_mutation','accounts','race_onboarding','race_helper','race_human'] as $library) require_once 'lib/' . $library . '.php';
        ob_end_clean();
    }

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        $rows = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin']);
        $user = $rows[0];
        $user['prefs'] = [];
        $user['loggedin'] = true;
        $user['superuser'] = SU_MANAGE_MODULES;
        $GLOBALS['session'] = ['loggedin'=>true, 'user'=>$user, 'bufflist'=>[], 'allowednavs'=>[], 'debug'=>''];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack','blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0=>[],1=>[]];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['resline'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $GLOBALS['REQUEST_URI'] = 'village.php';
        $GLOBALS['SCRIPT_NAME'] = 'village.php';
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => \Resurrection\Security\Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        $this->found = [];
        foreach (self::MODULE_TABLES as $table) $this->found[$table] = db_query('SELECT * FROM ' . $table);
        foreach (['humanforestbonus', 'humanminedeathchance'] as $setting) {
            $row = db_query('SELECT value FROM settings WHERE setting=?', true, [$setting]);
            $this->settings[$setting] = $row === [] ? null : (string)$row[0]['value'];
        }
        foreach (self::RACE_MODULES as $module) resurrection_invalidate_module_runtime($module);
    }

    protected function tearDown(): void
    {
        if ($this->found === []) return;
        foreach ($this->found as $table => $rows) {
            db_query('DELETE FROM ' . $table);
            foreach ($rows as $row) {
                db_query('INSERT INTO ' . $table . ' (' . implode(',', array_map(static fn (string $column): string => "`$column`", array_keys($row))) . ') VALUES ('
                    . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
            }
        }
        foreach ($this->settings as $setting => $value) {
            db_query('DELETE FROM settings WHERE setting=?', true, [$setting]);
            if ($value !== null) db_query('INSERT INTO settings (setting, value) VALUES (?,?)', true, [$setting, $value]);
        }
        $GLOBALS['settings'] = null;
        massinvalidate('moduleprepare');
        foreach (self::RACE_MODULES as $module) resurrection_invalidate_module_runtime($module);
    }

    private function player(string $race): void
    {
        $GLOBALS['session']['user']['race'] = $race;
        $GLOBALS['session']['user']['turns'] = 10;
        $GLOBALS['session']['bufflist'] = [];
        $GLOBALS['output'] = '';
        $_GET = [];
    }

    private function setting(string $name, string $value): void
    {
        db_query('DELETE FROM settings WHERE setting=?', true, [$name]);
        db_query('INSERT INTO settings (setting, value) VALUES (?,?)', true, [$name, $value]);
        $GLOBALS['settings'] = null;
    }

    private function noRaceModules(): void
    {
        db_query("DELETE FROM modules WHERE modulename IN ('raceelf','racedwarf','racetroll')");
        foreach (self::RACE_MODULES as $module) resurrection_invalidate_module_runtime($module);
        $GLOBALS['settings'] = null;
    }

    public function testItWorksWithNoRaceModuleAtAll(): void
    {
        $this->noRaceModules();
        self::assertSame([], db_query("SELECT modulename FROM modules WHERE modulename='racehuman'"), 'a fresh install has no such module');
        // The name: the game's own answer, whatever modules there are.
        self::assertSame(['Human' => 'Human'], modulehook('racenames', []));
        self::assertSame(['Human' => ''], resurrection_race_choices());
        self::assertTrue(resurrection_race_only_core(resurrection_race_choices()));
        self::assertTrue(resurrection_race_known('Human'));
        self::assertFalse(resurrection_race_known('Elf'));
        // The new day: the extra forest fights, the tag for the day's line and the words.
        $this->player('Human');
        $args = modulehook('newday', ['turnstoday' => '']);
        self::assertSame(12, $GLOBALS['session']['user']['turns']);
        self::assertSame(', Race (human): 2', $args['turnstoday']);
        self::assertStringContainsString('Because you are human, you gain two extra forest fights for today!', strip_tags($GLOBALS['output']));
        // A different number at the game settings, and the singular (the text says "fights" either way, as the module's did).
        $this->setting('humanforestbonus', '1');
        $this->player('Human');
        modulehook('newday', ['turnstoday' => '']);
        self::assertSame(11, $GLOBALS['session']['user']['turns']);
        self::assertStringContainsString('you gain an extra forest fights for today!', strip_tags($GLOBALS['output']));
        // Another race gets none of it.
        $this->player('Elf');
        self::assertSame('', modulehook('newday', ['turnstoday' => ''])['turnstoday']);
        self::assertSame(10, $GLOBALS['session']['user']['turns']);
        self::assertSame('', $GLOBALS['output']);
    }

    public function testTheMineChanceIsAGameSettingAndOnlyHumansHaveIt(): void
    {
        $this->noRaceModules();
        $this->player('Human');
        self::assertSame(90, modulehook('raceminedeath', ['chance' => 0])['chance'], 'the default');
        $this->setting('humanminedeathchance', '35');
        self::assertSame(35, modulehook('raceminedeath', ['chance' => 0])['chance']);
        $this->player('Troll');
        self::assertSame(0, modulehook('raceminedeath', ['chance' => 0])['chance'], 'another race is left to its own module');
        // The secured event reads the stored value and refuses one that is no chance; a row that is not stored is the default.
        self::assertSame(35, resurrection_human_minedeath_checked());
        foreach (['101', '-1', '5.5', 'lots', '', '007'] as $bad) {
            $this->setting('humanminedeathchance', $bad);
            try { resurrection_human_minedeath_checked(); self::fail($bad); } catch (\DomainException) { self::assertTrue(true); }
        }
        db_query("DELETE FROM settings WHERE setting='humanminedeathchance'");
        self::assertSame(90, resurrection_human_minedeath_checked());
    }

    public function testTheRaceModulesAreOfferedBesideItByName(): void
    {
        db_query("UPDATE modules SET active=1 WHERE modulename IN ('raceelf','racedwarf','racetroll')");
        foreach (self::RACE_MODULES as $module) resurrection_invalidate_module_runtime($module);
        $GLOBALS['settings'] = null;
        $choices = resurrection_race_choices();
        self::assertSame(['Dwarf' => 'racedwarf', 'Elf' => 'raceelf', 'Human' => '', 'Troll' => 'racetroll'], $choices);
        self::assertFalse(resurrection_race_only_core($choices));
        // A module that is off is not offered, and its players are asked again.
        db_query("UPDATE modules SET active=0 WHERE modulename='raceelf'");
        self::assertSame(['Dwarf', 'Human', 'Troll'], array_keys(resurrection_race_choices()));
        $this->player('Elf');
        self::assertTrue(resurrection_race_missing(), 'an Elf whose module is off');
        $this->player('Dwarf');
        self::assertFalse(resurrection_race_missing());
        $this->player('Human');
        self::assertFalse(resurrection_race_missing(), 'Human is always there');
        foreach (['', '0', RACE_UNKNOWN] as $none) {
            $this->player($none);
            self::assertTrue(resurrection_race_missing(), 'no race: "' . $none . '"');
        }
    }

    public function testTheRacePageSaysRomarWithoutTheVillagesModuleAndTheModulesNameWithIt(): void
    {
        db_query("UPDATE modules SET active=0 WHERE modulename='villages'");
        resurrection_invalidate_module_runtime('villages');
        self::assertSame('Romar', resurrection_human_village());
        db_query("UPDATE modules SET active=1 WHERE modulename='villages'");
        resurrection_invalidate_module_runtime('villages');
        massinvalidate('moduleprepare');
        set_module_setting('villagename', 'Tarnholm', 'villages');
        self::assertSame('Tarnholm', resurrection_human_village(), 'the module that brings the village names it');
        $GLOBALS['output'] = '';
        resurrection_human_choose();
        self::assertStringContainsString('in the city of Tarnholm', strip_tags($GLOBALS['output']));
        self::assertStringContainsString('name="setrace" value="Human"', $GLOBALS['output']);
    }

    public function testNoAnswerIsGivenForAHookOfAnotherKind(): void
    {
        $this->player('Human');
        foreach (['chooserace', 'setrace', 'villagetext', 'creatureencounter'] as $hook) {
            self::assertSame(['x' => 1], resurrection_human_hook($hook, ['x' => 1]), $hook);
        }
        self::assertSame('', $GLOBALS['output']);
    }
}
