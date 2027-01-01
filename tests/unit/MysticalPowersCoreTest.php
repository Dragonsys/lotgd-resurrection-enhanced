<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\BuffState;

require_once __DIR__ . '/../../lib/dbwrapper_pdo.php';

/**
 * Mystical Powers as the game's own specialty (maintenance task 171, issue #281; docs/MAINT171-20261231.md). It was the bundled
 * module `specialtymysticpower`; it is now code in lib/specialty_mystic.php that works from two columns of the account and
 * needs no module row at all, so it can be neither switched off nor uninstalled. Runs after FreshInstallTest against its
 * disposable schema.
 */
final class MysticalPowersCoreTest extends TestCase
{
    private const MODULE_TABLES = ['modules', 'module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs'];
    /** @var array<string, list<array<string, mixed>>> each module table's rows as the test found them */
    private array $found = [];

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['constants','datacache','settings','modules','output','translator','sanitize','holiday_texts','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil','module_declarations'] as $library) require_once 'lib/' . $library . '.php';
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
        $GLOBALS['REQUEST_URI'] = 'village.php';
        $GLOBALS['SCRIPT_NAME'] = 'village.php';
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => \Resurrection\Security\Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        // Every module table as the test found it, since an uninstall takes the module's hooks, settings and preferences too.
        $this->found = [];
        foreach (self::MODULE_TABLES as $table) $this->found[$table] = db_query('SELECT * FROM ' . $table);
        foreach (['specialtydarkarts', 'specialtythiefskills'] as $module) resurrection_invalidate_module_runtime($module);
    }

    protected function tearDown(): void
    {
        if ($this->found === []) return;
        // The module tables go back as the test found them, whatever it switched, uninstalled or removed.
        foreach ($this->found as $table => $rows) {
            db_query('DELETE FROM ' . $table);
            foreach ($rows as $row) {
                db_query('INSERT INTO ' . $table . ' (' . implode(',', array_map(static fn (string $column): string => "`$column`", array_keys($row))) . ') VALUES ('
                    . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
            }
        }
        massinvalidate('moduleprepare');
        foreach (['specialtydarkarts', 'specialtythiefskills'] as $module) resurrection_invalidate_module_runtime($module);
    }

    private function player(string $specialty, int $skill, int $uses): void
    {
        $GLOBALS['session']['user']['specialty'] = $specialty;
        $GLOBALS['session']['user']['mysticskill'] = $skill;
        $GLOBALS['session']['user']['mysticuses'] = $uses;
        $GLOBALS['session']['user']['level'] = 5;
        $GLOBALS['session']['bufflist'] = [];
        $GLOBALS['output'] = '';
        $_GET = [];
    }

    private static function skill(): int { return (int)$GLOBALS['session']['user']['mysticskill']; }
    private static function uses(): int { return (int)$GLOBALS['session']['user']['mysticuses']; }

    public function testItWorksWithNoModuleInstalledAtAll(): void
    {
        db_query('DELETE FROM modules');
        foreach (['specialtydarkarts', 'specialtythiefskills'] as $module) resurrection_invalidate_module_runtime($module);
        $GLOBALS['settings'] = null;
        // The names and colours: the game's own answer, whatever modules there are.
        self::assertSame(['MP' => 'Mystical Powers'], modulehook('specialtynames', []));
        self::assertSame(['MP' => '`%'], modulehook('specialtycolor', []));
        // A level gained: a skill point, and a use for every third.
        $this->player('MP', 1, 0);
        modulehook('incrementspecialty', ['color' => '`2']);
        self::assertSame([2, 0], [self::skill(), self::uses()]);
        self::assertStringContainsString('Only 1 more skill level until you gain an extra use point!', $GLOBALS['output']);
        modulehook('incrementspecialty', ['color' => '`2']);
        self::assertSame([3, 1], [self::skill(), self::uses()]);
        self::assertStringContainsString('You gain an extra use point!', $GLOBALS['output']);
        // The new day: a third of the skill, and the day's bonus for a player who has it.
        $this->player('MP', 7, 0);
        modulehook('newday', ['turnstoday' => '']);
        self::assertSame(2 + (int)getsetting('specialtybonus', 1), self::uses());
        // The skills: each costs its level, and its buff is the game's own check (SpecialtyBuffState).
        foreach (['1', '2', '3', '5'] as $level) {
            $this->player('MP', 7, 10);
            $_GET = ['skill' => 'MP', 'l' => $level];
            modulehook('apply-specialties', []);
            self::assertSame(10 - (int)$level, self::uses(), $level);
            self::assertArrayHasKey('mp' . $level, $GLOBALS['session']['bufflist']);
            self::assertSame(['mp' . $level], array_keys(BuffState::collection($GLOBALS['session']['bufflist'], $GLOBALS['session']['user'])), $level);
        }
        // Too few uses left: the joke, which costs nothing.
        $this->player('MP', 7, 1);
        $_GET = ['skill' => 'MP', 'l' => '3'];
        modulehook('apply-specialties', []);
        self::assertSame(1, self::uses());
        self::assertSame(['mp0'], array_keys($GLOBALS['session']['bufflist']));
        // What is not a skill of it is ignored: another specialty's code, and a level that is not one.
        foreach ([['skill' => 'DA', 'l' => '1'], ['skill' => 'MP', 'l' => '4'], ['skill' => 'MP', 'l' => '0'], ['skill' => 'MP', 'l' => '1 OR 1=1'], ['skill' => 'MP', 'l' => ['1']]] as $get) {
            $this->player('MP', 7, 10);
            $_GET = $get;
            modulehook('apply-specialties', []);
            self::assertSame(10, self::uses(), json_encode($get));
            self::assertSame([], $GLOBALS['session']['bufflist'], json_encode($get));
        }
    }

    /** A player who has another specialty gains nothing of this one, and gets none of its day's bonus. */
    public function testAPlayerWithAnotherSpecialtyGetsNoneOfItsBonus(): void
    {
        $this->player('DA', 5, 0);
        modulehook('incrementspecialty', ['color' => '`2']);
        self::assertSame(5, self::skill());
        modulehook('newday', ['turnstoday' => '']);
        self::assertSame(1, self::uses(), 'a third of the skill and no bonus');
        self::assertSame('', $GLOBALS['output']);
    }

    /** It is no module's answer: the game asks no module for it, and its columns are reset like every other column. */
    public function testItIsNoModuleAndItsColumnsResetAtADragonKill(): void
    {
        $root = dirname(__DIR__, 2);
        self::assertFileDoesNotExist($root . '/modules/specialtymysticpower.php');
        self::assertSame([], db_query("SELECT modulename FROM modules WHERE modulename='specialtymysticpower'"));
        $columns = array_column(db_query("SHOW COLUMNS FROM accounts WHERE Field IN ('mysticskill','mysticuses')"), 'Default', 'Field');
        self::assertSame(['mysticskill' => '0', 'mysticuses' => '0'], $columns);
        // The Dragon kill puts every column back to its default except the ones it names; these two are not named.
        $source = (string)file_get_contents($root . '/lib/dragon_outcomes.php');
        self::assertSame(1, preg_match('/\$nochange\s*=\s*array\((.*?)\);/s', $source, $list));
        self::assertStringNotContainsString('mystic', $list[1]);
        // The module hooks that answered for it are gone with the module; the game answers the specialty hooks itself.
        self::assertSame(['specialtynames', 'specialtycolor', 'newday', 'incrementspecialty', 'fightnav-specialties', 'apply-specialties'], RESURRECTION_MYSTIC_HOOKS);
        self::assertSame([], modulehook('specialtymodules', []));
    }
}
