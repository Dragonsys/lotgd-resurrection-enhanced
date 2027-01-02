<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../lib/dbwrapper_pdo.php';

/**
 * What a module says to a master (its `master_texts` declaration, maintenance task 174, issue #281). The game used to keep
 * Gadriel the Elven Ranger's lines for an Elf in its training yard; they are the Elf module's own declaration now, so they
 * are said while that module is on, to an Elf, and the master keeps his own words for everyone else. Runs after
 * FreshInstallTest against its disposable schema.
 */
final class ModuleMasterTextsTest extends TestCase
{
    /** @var list<array<string, mixed>> the module rows as the test found them */
    private array $found = [];

    public static function setUpBeforeClass(): void
    {
        // Loaded once: the libraries that install the application's error handler do so when they load.
        ob_start();
        foreach (['constants','datacache','settings','modules','output','translator','sanitize','holiday_texts','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil','module_declarations','training_combat'] as $library) require_once 'lib/' . $library . '.php';
        ob_end_clean();
    }

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['constants','datacache','settings','modules','output','translator','sanitize','holiday_texts','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil'] as $library) require_once 'lib/' . $library . '.php';
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        $user = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0];
        $user['prefs'] = [];
        $GLOBALS['session'] = ['loggedin'=>true, 'user'=>$user, 'bufflist'=>[], 'allowednavs'=>[], 'debug'=>''];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0=>[],1=>[]];
        $this->found = db_query("SELECT * FROM modules WHERE modulename='raceelf'");
        resurrection_invalidate_module_runtime('raceelf');
    }

    protected function tearDown(): void
    {
        if ($this->found === []) return;
        db_query("UPDATE modules SET active=? WHERE modulename='raceelf'", true, [$this->found[0]['active']]);
        resurrection_invalidate_module_runtime('raceelf');
        massinvalidate('moduleprepare');
    }

    private function gadriel(string $race): array
    {
        $level = (int)db_query("SELECT creaturelevel FROM masters WHERE creaturename='Gadriel the Elven Ranger'")[0]['creaturelevel'];
        $player = ['level' => $level, 'race' => $race] + $GLOBALS['session']['user'];
        foreach (resurrection_training_masters($player) as $master) {
            if ($master['creaturename'] === 'Gadriel the Elven Ranger') return $master;
        }
        self::fail('Gadriel is not a master of level ' . $level);
    }

    private function setElf(int $active): void
    {
        db_query("UPDATE modules SET active=? WHERE modulename='raceelf'", true, [$active]);
        resurrection_invalidate_module_runtime('raceelf');
        massinvalidate('moduleprepare');
    }

    public function testTheElfModuleDeclaresGadrielsLinesAndTheyAreSaidToAnElfWhileItIsOn(): void
    {
        $this->setElf(1);
        $said = resurrection_master_texts();
        self::assertSame(['raceelf'], array_values(array_unique(array_column($said, 'module'))));
        self::assertSame(['Gadriel the Elven Ranger', 'Elf'], [$said[0]['master'], $said[0]['race']]);
        $elf = $this->gadriel('Elf');
        $human = $this->gadriel('Human');
        self::assertNotSame($human['creaturewin'], $elf['creaturewin']);
        self::assertNotSame($human['creaturelose'], $elf['creaturelose']);
        self::assertSame($said[0]['win'], $elf['creaturewin']);
        self::assertSame($said[0]['lose'], $elf['creaturelose']);
        // The master's other words (his weapon, his name) are his own for everyone.
        self::assertSame([$human['creatureweapon'], $human['creaturename']], [$elf['creatureweapon'], $elf['creaturename']]);
        // Another race hears the master's own lines, and so does a Troll.
        self::assertSame($human['creaturewin'], $this->gadriel('Troll')['creaturewin']);
    }

    public function testTheLinesAreNotSaidOnceTheElfModuleIsOff(): void
    {
        $this->setElf(1);
        $spoken = $this->gadriel('Elf');
        $this->setElf(0);
        self::assertSame([], resurrection_master_texts());
        $plain = $this->gadriel('Elf');
        self::assertNotSame($spoken['creaturewin'], $plain['creaturewin']);
        self::assertSame($this->gadriel('Human')['creaturewin'], $plain['creaturewin']);
        // The lines the game kept for the Elf are the module's declaration word for word.
        self::assertSame("You call yourself an Elf?? Maybe Half-Elf! Come back when you've been better trained.", $spoken['creaturewin']);
        self::assertSame('It is only fitting that another Elf should best me.  You make good progress.', $spoken['creaturelose']);
    }
}
