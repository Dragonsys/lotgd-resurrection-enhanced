<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\ModuleDeclaration;

require_once __DIR__ . '/../../lib/dbwrapper_pdo.php';

/**
 * The ties the game's core kept to two bundled modules, now declared by the modules (maintenance task 173, issue #281;
 * docs/MAINT173-20270101.md): the table Dag's bounties live in, which a game reset empties (`reset_tables`), the fight
 * type of the villages module's road ambush, which is cleared when a player walks away from it (`fight_types`), the
 * address of the villages module's travel page, which a secured event may run under (`event_links` and
 * `villages_eventlink()`), and what the module manager says uninstalling each of them does (`<module>_uninstalllosses()`).
 * It runs against the installed game, after FreshInstallTest, with three throwaway modules of its own (each a file in
 * modules/ and a row, both removed) for what a third-party module could declare, and checks each tie with the bundled
 * module, on and off.
 */
final class ModuleDeclaredTiesTest extends TestCase
{
    /** Declares every tie, with a table of its own, and says yes to any address it is asked about. */
    private const PROBE = 'zzdeclaredties';
    /** Declares an event type and answers with something that is true but is not `true`. */
    private const LOOSE = 'zzlooseties';
    /** Declares an event type and defines no function for it. */
    private const SILENT = 'zzsilentties';

    /** @var list<array<string, mixed>> the rows of `modules` as the test found them */
    private array $found = [];

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { self::markTestSkipped('Requires installed disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'translator', 'sanitize', 'http', 'datetime', 'pageparts', 'event_security',
                  'typed_editor', 'game_reset', 'module_manager', 'module_fights', 'game_reset_page'] as $library) { require_once 'lib/' . $library . '.php'; }
        require_once 'src/Security/ScalarState.php';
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
        foreach ([self::PROBE, self::LOOSE, self::SILENT] as $module) { self::assertFileDoesNotExist('modules/' . $module . '.php'); }
        // The module files define functions only; the tests call some of them directly.
        foreach (['dag', 'villages'] as $module) { self::assertNotNull(resurrection_module_info_of($module, true), $module); }
    }

    protected function tearDown(): void
    {
        foreach ([self::PROBE, self::LOOSE, self::SILENT] as $module) {
            if (is_file('modules/' . $module . '.php')) { unlink('modules/' . $module . '.php'); }
        }
        if ($this->found === []) { return; }
        // The modules table goes back as the test found it, whatever it switched or removed.
        db_query('DELETE FROM modules');
        foreach ($this->found as $row) {
            db_query('INSERT INTO modules (' . implode(',', array_map(static fn (string $column): string => "`$column`", array_keys($row))) . ') VALUES ('
                . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
        }
        db_query("UPDATE accounts SET badguy=''");
        resurrection_invalidate_module_runtime('dag');
        resurrection_invalidate_module_runtime('villages');
    }

    private static function moduleFile(string $name, string $info, string $functions): string
    {
        return "<?php\nfunction {$name}_getmoduleinfo(){ return ['name'=>'{$name}','version'=>'1.0','author'=>'test','category'=>'Test'{$info}]; }\n"
            . "function {$name}_install(){ return true; }\nfunction {$name}_uninstall(){ return true; }\n" . $functions;
    }

    /** Puts the three throwaway modules in place, each installed and on. */
    private static function addProbes(): void
    {
        file_put_contents('modules/' . self::PROBE . '.php', self::moduleFile(self::PROBE,
            ",'reset_tables'=>['zz_declared_rows','accounts','Settings','module_userprefs','upgrade_steps'],'fight_types'=>['zzfight','forest','pvp'],'event_links'=>['zzevent']",
            'function ' . self::PROBE . "_eventlink(\$type, \$link){ return true; }\n"
            . 'function ' . self::PROBE . "_uninstalllosses(){ return ['A line.', 5, '', 'Another line.']; }\n"));
        file_put_contents('modules/' . self::LOOSE . '.php', self::moduleFile(self::LOOSE, ",'event_links'=>['zzevent']",
            'function ' . self::LOOSE . "_eventlink(\$type, \$link){ return 'yes'; }\n"));
        file_put_contents('modules/' . self::SILENT . '.php', self::moduleFile(self::SILENT, ",'event_links'=>['zzevent']", ''));
        foreach ([self::PROBE, self::LOOSE, self::SILENT] as $module) {
            db_query('INSERT INTO modules (modulename,formalname,description,moduleauthor,active,filename,installdate,installedby,filemoddate,type,extras,category,infokeys,version,download) VALUES (?,?,?,?,1,?,NOW(),?,NOW(),0,?,?,?,?,?)', true,
                [$module, $module, '', 'test', $module . '.php', 'test', '', 'Test', '', '1.0', '']);
        }
    }

    private static function setActive(string $module, int $active): void
    {
        db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$active, $module]);
        resurrection_invalidate_module_runtime($module);
    }

    private static function remove(string $module): void
    {
        db_query('DELETE FROM modules WHERE modulename=?', true, [$module]);
        resurrection_invalidate_module_runtime($module);
    }

    public function testTheBundledModulesDeclareTheTiesTheCoreHeldBefore(): void
    {
        self::assertSame(['dag' => ['bounty']], resurrection_module_declarations(ModuleDeclaration::RESET_TABLES, true));
        self::assertSame(['villages' => ['travel']], resurrection_module_declarations(ModuleDeclaration::FIGHT_TYPES, true));
        self::assertSame(['villages' => ['travel']], resurrection_module_declarations(ModuleDeclaration::EVENT_LINKS, true));
        // The declarations are read from the module's file, never stored: the row of `modules` holds none of the keys.
        foreach ($this->found as $row) {
            foreach (['reset_tables', 'fight_types', 'event_links'] as $key) {
                self::assertStringNotContainsString('|' . $key . '|', (string)$row['infokeys'], $row['modulename']);
            }
        }
        self::assertTrue(function_exists('villages_eventlink') && function_exists('villages_uninstalllosses') && function_exists('dag_uninstalllosses'));
    }

    /** The game's own list of tables is the whole of a fresh install's schema, so no declaration can reach a table the game keeps. */
    public function testTheGamesOwnTablesAreEveryTableButTheModulesOwn(): void
    {
        $core = resurrection_reset_core_tables();
        $modules = ['bounty', 'drinks', 'villages_block', 'villages_list', 'villages_monsters', 'villages_route', 'villages_text'];
        $all = array_map(static fn (array $row): string => (string)array_values($row)[0], db_query('SHOW TABLES'));
        self::assertSame([], array_values(array_diff($all, $modules, $core)), 'a table the game made that the list of its own tables lacks');
        self::assertSame([], array_values(array_intersect($modules, $core)), 'a module\'s table on the game\'s list');
        foreach (['accounts', 'settings', 'modules', 'module_userprefs', 'clans', 'mail', 'seasons', 'upgrade_steps', 'account_tokens'] as $table) {
            self::assertContains($table, $core, $table);
        }
        self::assertSame($core, array_map('strtolower', $core));
    }

    public function testAResetEmptiesTheTablesInstalledModulesDeclareOnOrOffAndNeverOneTheGameOwns(): void
    {
        self::assertSame(['dag' => ['bounty']], resurrection_reset_module_tables());
        self::assertTrue(db_table_exists('bounty'));
        // Read while the module is off, as a reset must not leave the bounties of a module that is switched on again.
        self::setActive('dag', 0);
        self::assertSame(['dag' => ['bounty']], resurrection_reset_module_tables());
        self::addProbes();
        // The probe names the game's tables in every case, and they are not its to empty.
        self::assertSame(['dag' => ['bounty'], self::PROBE => ['zz_declared_rows']], resurrection_reset_module_tables());
        self::setActive(self::PROBE, 0);
        self::assertSame(['dag' => ['bounty'], self::PROBE => ['zz_declared_rows']], resurrection_reset_module_tables());
        // A module that is not installed declares nothing.
        self::remove('dag');
        self::remove(self::PROBE);
        self::assertSame([], resurrection_reset_module_tables());
    }

    public function testTheResetPageNamesTheModulesThatAskForTheirTablesToBeEmptied(): void
    {
        self::assertSame(', and what modules keep in tables of their own (Dag Durnick Bounties)', resurrection_game_reset_module_tables_text());
        self::remove('dag');
        self::assertSame('', resurrection_game_reset_module_tables_text());
    }

    public function testTheFightTypesAreTheOnesTheModulesDeclareWhetherTheyAreOnOrOff(): void
    {
        self::assertSame(['travel'], resurrection_module_fight_types());
        self::setActive('villages', 1);
        self::assertSame(['travel'], resurrection_module_fight_types());
        self::addProbes();
        // The game's own types are never a module's, so the probe gets its own type only; villages comes first by module name.
        self::assertSame(['travel', 'zzfight'], resurrection_module_fight_types());
        self::setActive(self::PROBE, 0);
        self::assertSame(['travel', 'zzfight'], resurrection_module_fight_types());
        self::remove('villages');
        self::assertSame(['zzfight'], resurrection_module_fight_types());
    }

    /** @return int the account the fights are stored on */
    private static function fighter(string $type, ?string $page = null): int
    {
        $id = (int)db_query('SELECT acctid FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0]['acctid'];
        $stored = serialize(['enemies' => [['creaturename' => 'A wolf', 'creaturelevel' => 1]], 'options' => ['type' => $type]]);
        db_query('UPDATE accounts SET badguy=? WHERE acctid=?', true, [$stored, $id]);
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['loggedin' => true, 'acctid' => $id, 'badguy' => $stored]];
        $GLOBALS['SCRIPT_NAME'] = $page ?? 'forest.php';
        return $id;
    }

    private static function stored(int $id): string
    {
        return (string)db_query('SELECT badguy FROM accounts WHERE acctid=?', true, [$id])[0]['badguy'];
    }

    /** A road fight is cleared from any page of the game but the module's own, with the module on or off, and only while the module is installed. */
    public function testALeftRoadFightIsClearedWhileTheModuleIsInstalledOnOrOff(): void
    {
        foreach ([1, 0] as $active) {
            self::setActive('villages', $active);
            $id = self::fighter('travel');
            resurrection_discard_left_module_fight();
            self::assertSame('', $GLOBALS['session']['user']['badguy'], "villages active=$active: the session's copy");
            self::assertSame('', self::stored($id), "villages active=$active: the account's");
        }
        // The module's own pages keep the fight.
        foreach (['runmodule.php', 'badnav.php', 'motd.php', 'mail.php', 'petition.php'] as $page) {
            $id = self::fighter('travel', $page);
            resurrection_discard_left_module_fight();
            self::assertNotSame('', self::stored($id), $page);
            self::assertNotSame('', $GLOBALS['session']['user']['badguy'], $page);
        }
    }

    /** Without the module nothing declares the type: the fight stays, which is why the module's uninstall step clears it. */
    public function testWithNoVillagesModuleNothingClearsARoadFightAndItsUninstallStepDoes(): void
    {
        $id = self::fighter('travel');
        $stored = self::stored($id);
        // Uninstalling clears it, for the account of the player who uninstalls and for everybody else's.
        self::assertTrue(villages_uninstall());
        self::assertSame('', self::stored($id));
        self::assertSame('', $GLOBALS['session']['user']['badguy']);
        self::remove('villages');
        db_query('UPDATE accounts SET badguy=? WHERE acctid=?', true, [$stored, $id]);
        $GLOBALS['session']['user']['badguy'] = $stored;
        resurrection_discard_left_module_fight();
        self::assertSame($stored, self::stored($id), 'no module declares the type any more');
        self::assertSame($stored, $GLOBALS['session']['user']['badguy']);
    }

    /** The uninstall step clears road fights and nothing else: the game's own fights and another module's are left. */
    public function testTheUninstallStepLeavesEveryOtherFightAlone(): void
    {
        self::addProbes();
        foreach (['forest', 'dragon', 'train', 'graveyard', 'pvp', 'zzfight'] as $type) {
            $id = self::fighter($type);
            $stored = self::stored($id);
            self::assertTrue(villages_uninstall());
            self::assertSame($stored, self::stored($id), $type);
            self::assertSame($stored, $GLOBALS['session']['user']['badguy'], $type);
        }
        // The word travel in a fight that is not of that type is no road fight, and a value that is no stored state is not read.
        $id = self::fighter('forest');
        foreach ([serialize(['enemies' => [['creaturename' => 'Travel guide']], 'options' => ['type' => 'forest']]), 'travel', 'a:0:{}', 'O:8:"stdClass":0:{}'] as $value) {
            db_query('UPDATE accounts SET badguy=? WHERE acctid=?', true, [$value, $id]);
            $GLOBALS['session']['user']['badguy'] = $value;
            self::assertTrue(villages_uninstall());
            self::assertSame($value, self::stored($id), $value);
        }
    }

    /** The game's own fights are never cleared, even if a module declares their type, and a module's type is cleared while it is on. */
    public function testTheGamesOwnFightsAreNeverClearedWhateverAModuleDeclares(): void
    {
        self::addProbes();
        foreach (['forest', 'pvp', 'dragon', 'train', 'graveyard'] as $type) {
            $id = self::fighter($type);
            $stored = self::stored($id);
            resurrection_discard_left_module_fight();
            self::assertSame($stored, self::stored($id), $type);
            self::assertSame($stored, $GLOBALS['session']['user']['badguy'], $type);
        }
        $id = self::fighter('zzfight');
        resurrection_discard_left_module_fight();
        self::assertSame('', self::stored($id));
        // A fight of no type, a stored value that is not a fight and a player who is not signed in are left as they are.
        $id = self::fighter('');
        resurrection_discard_left_module_fight();
        self::assertNotSame('', self::stored($id));
        $id = self::fighter('zzfight');
        $GLOBALS['session']['user']['loggedin'] = false;
        resurrection_discard_left_module_fight();
        self::assertNotSame('', self::stored($id));
    }

    public function testVillagesTravelAddressIsValidForTheTravelTypeInItsOwnShape(): void
    {
        self::setActive('villages', 1);
        foreach (['', 'Elysombra', 'Gem%20City', 'New+Town', 'A.b_c-d'] as $city) {
            foreach (['', '0', '1'] as $danger) {
                $link = 'runmodule.php?module=villages&city=' . $city . '&d=' . $danger . '&continue=1&';
                self::assertTrue(resurrection_event_base_link_valid('travel', $link), $link);
            }
        }
        // The game's own pages are valid for every type, with no module asked.
        foreach (['forest', 'travel', 'village', 'zzevent'] as $type) {
            self::assertTrue(resurrection_event_base_link_valid($type, 'forest.php?'));
            self::assertTrue(resurrection_event_base_link_valid($type, 'travel.php?'));
        }
    }

    public function testNothingElseIsValid(): void
    {
        self::setActive('villages', 1);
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

    /** A module's page is valid only while the module is installed and on: the module is asked, and nothing else answers for it. */
    public function testTheVillagesPageIsValidOnlyWhileTheModuleIsOn(): void
    {
        $link = 'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&';
        self::assertFalse(resurrection_event_base_link_valid('travel', $link), 'installed, but off (a fresh install leaves it off)');
        self::setActive('villages', 1);
        self::assertTrue(resurrection_event_base_link_valid('travel', $link));
        self::setActive('villages', 0);
        self::assertFalse(resurrection_event_base_link_valid('travel', $link));
        self::setActive('villages', 1);
        self::remove('villages');
        self::assertFalse(resurrection_event_base_link_valid('travel', $link), 'not installed');
    }

    /** A module may vouch for its own page and for an event type it declared, and for nothing else; only `true` is a yes. */
    public function testAModuleVouchesOnlyForItsOwnPageForItsOwnTypeWithATrue(): void
    {
        self::setActive('villages', 1);
        self::addProbes();
        $own = 'runmodule.php?module=' . self::PROBE . '&op=go&';
        self::assertTrue(resurrection_event_base_link_valid('zzevent', $own));
        // Not a type it declared.
        self::assertFalse(resurrection_event_base_link_valid('travel', $own));
        self::assertFalse(resurrection_event_base_link_valid('forest', $own));
        // Not a page of its own, though it says yes to every address it is asked about: the game never asks.
        foreach (['village.php?', 'runmodule.php?module=villages&city=&d=&continue=1&', 'runmodule.php?module=' . self::LOOSE . '&op=go&',
                  'runmodule.php?module=' . self::PROBE . 'x&op=go&', 'runmodule.php?module=' . self::PROBE . '&op=go',
                  'runmodule.php?module=' . self::PROBE . '&op=<b>&', 'http://example.test/runmodule.php?module=' . self::PROBE . '&op=go&'] as $link) {
            self::assertFalse(resurrection_event_base_link_valid('zzevent', $link), $link);
        }
        // An answer that is not `true`, and a module that has no function, are refusals.
        self::assertFalse(resurrection_event_base_link_valid('zzevent', 'runmodule.php?module=' . self::LOOSE . '&op=go&'));
        self::assertFalse(resurrection_event_base_link_valid('zzevent', 'runmodule.php?module=' . self::SILENT . '&op=go&'));
        // A module that is off is not asked.
        self::setActive(self::PROBE, 0);
        self::assertFalse(resurrection_event_base_link_valid('zzevent', $own));
    }

    /** Moved from DarkHorseReturnTest (maintenance task 107), unchanged: the Dark Horse Tavern on the road returns to the villages
     * module's travel page only while that module vouches for it. */
    public function testVillagesRoadIsValidInTheShapeTheVillagesModuleBuildsIt(): void
    {
        self::setActive('villages', 1);
        require_once 'modules/darkhorse/entry.php';
        foreach (['', 'Elysombra', 'Gem%20City', 'New+Town'] as $city) {
            foreach (['', '0', '1'] as $danger) {
                $return = 'runmodule.php?module=villages&city=' . $city . '&d=' . $danger . '&continue=1';
                self::assertTrue(resurrection_darkhorse_return_valid($return), $return);
            }
        }
    }

    /** Moved from DarkHorseReturnTest (maintenance task 107), unchanged: the Dark Horse Tavern on the road returns to the villages
     * module's travel page only while that module vouches for it. */
    public function testTheTavernResumedOnAnotherPageRunsOnTheForestsAddress(): void
    {
        self::setActive('villages', 1);
        require_once 'modules/darkhorse/entry.php';
        self::assertSame('forest.php?', resurrection_darkhorse_base_link('forest.php?'));
        self::assertSame('travel.php?', resurrection_darkhorse_base_link('travel.php?'));
        $road = 'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&';
        self::assertSame($road, resurrection_darkhorse_base_link($road));
        foreach (['village.php?', 'inn.php?', 'gardens.php?', '', 'runmodule.php?module=villages&city=Elysombra&d=2&continue=1&'] as $link) {
            self::assertSame('forest.php?', resurrection_darkhorse_base_link($link), $link);
        }
    }

    /** Moved from DarkHorseReturnTest (maintenance task 107), unchanged but for its name: with the villages module on, the tavern
     * still returns to no other address. */
    public function testTheTavernReturnsNowhereElse(): void
    {
        self::setActive('villages', 1);
        require_once 'modules/darkhorse/entry.php';
        foreach ([
            null, 1, false, [], '',
            'forest.php?', 'forest.php?op=tavern', 'village.php', 'travel.php?', 'FOREST.PHP',
            'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&',
            'runmodule.php?module=villages&city=Elysombra&d=1&continue=1&op=tavern',
            'runmodule.php?module=villages&city=Elysombra&d=2&continue=1',
            'runmodule.php?module=villages&city=<b>"onmouseover=&d=1&continue=1',
            'runmodule.php?module=darkhorse&city=Elysombra&d=1&continue=1',
            'runmodule.php?module=villages&city=Elysombra&d=1&continue=0',
            'http://example.test/runmodule.php?module=villages&city=Elysombra&d=1&continue=1',
            "runmodule.php?module=villages&city=Elysombra&d=1&continue=1\n",
        ] as $return) {
            self::assertFalse(resurrection_darkhorse_return_valid($return), var_export($return, true));
        }
    }

    public function testTheUninstallQuestionKeepsTheWordsItHadForDagAndTheVillagesModule(): void
    {
        $bounties = (int)db_query('SELECT COUNT(*) AS n FROM bounty')[0]['n'];
        self::assertSame(['Its own uninstall step deletes the bounty table: every bounty, open or closed (' . number_format($bounties) . ' now).'],
            resurrection_module_uninstall_losses('dag')[2]);
        $places = (int)db_query('SELECT COUNT(*) AS n FROM villages_list')[0]['n'];
        $away = (int)db_query('SELECT COUNT(*) AS n FROM accounts WHERE location IN (SELECT name FROM villages_list WHERE capital=0 AND (module IS NULL OR module = \'villages\'))')[0]['n'];
        self::assertSame(['Its own uninstall step moves every player who is in one of its villages (' . number_format($away) . ' ' . ($away === 1 ? 'account' : 'accounts')
            . ' now) to the main village. It keeps the villages themselves, their texts, blocked links and roads (' . number_format(max(0, $places - 1))
            . ' besides the main village now), and its road monsters, so installing the module again finds them.'],
            resurrection_module_uninstall_losses('villages')[2]);
        // Where a module says nothing, the game words what it knows: a bundled module that changes nothing else, and the drinks table.
        self::assertSame(['Its own uninstall step changes nothing else.'], resurrection_module_uninstall_losses('darkhorse')[2]);
        self::assertStringStartsWith('Its own uninstall step deletes the drinks table: every drink in the Drink Editor (', resurrection_module_uninstall_losses('drinks')[2][0]);
        // The game's list no longer names either module.
        self::assertArrayNotHasKey('dag', RESURRECTION_MODULE_UNINSTALL_STEPS);
        self::assertArrayNotHasKey('villages', RESURRECTION_MODULE_UNINSTALL_STEPS);
    }

    public function testAModuleWordsItsOwnUninstallStepAndOnlyWithLines(): void
    {
        self::assertSame([], resurrection_module_own_losses('nosuchmodule'));
        self::assertSame([], resurrection_module_own_losses('../lib/constants'));
        self::assertSame([], resurrection_module_own_losses('darkhorse'));
        self::addProbes();
        // Text lines only: a line that is not a string or is empty is dropped.
        self::assertSame(['A line.', 'Another line.'], resurrection_module_own_losses(self::PROBE));
        self::assertSame(['A line.', 'Another line.'], resurrection_module_uninstall_losses(self::PROBE)[2]);
        // On or off makes no difference, and a module that is not installed says nothing.
        self::setActive(self::PROBE, 0);
        self::assertSame(['A line.', 'Another line.'], resurrection_module_own_losses(self::PROBE));
        self::remove(self::PROBE);
        self::assertSame([], resurrection_module_own_losses(self::PROBE));
    }
}
