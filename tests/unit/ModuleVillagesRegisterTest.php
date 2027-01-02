<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * Maintenance task 141 (issue #214): any module can add a village, and only a registered village is a place. A module
 * answers the villages module's `villages-register` hook with villages_register(); the villages module keeps the village as a
 * row keyed by the module, answers the place hooks for it and answers them last, dropping every place nobody registered. The
 * fixtures in tests/fixtures/village-modules/ stand for a module that registers a village (villagesample) and for one that
 * makes a place the old way, without registering it (villagesstray). Named to run after FreshInstallTest: it needs the
 * installed database. The pages are tried over HTTP in tests/tooling/test_villages_bundled_http.py and test_villages_core_http.py.
 */
final class ModuleVillagesRegisterTest extends TestCase
{
    private const MODULES = ['villagesample', 'villagesstray'];
    private int $me = 0;
    /** @var array<string,string> */
    private array $active = [];

    public static function setUpBeforeClass(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { return; }
        // The database wrapper installs the application's error handler when it loads, so the libraries load once, here.
        ob_start();
        foreach (['dbwrapper_pdo','constants','datacache','settings','output','modules','translator','sanitize','http','datetime','e_rand','buffs',
                  'tempstat','holiday_texts','debuglog','addnews','arrayutil','player_mutation','accounts'] as $library) require_once 'lib/' . $library . '.php';
        require_once 'lib/installer/bundled_modules.php';
        require_once 'modules/villages.php';
        require_once 'modules/villages/functions.php';
        require_once 'modules/villages/install.php';
        require_once 'modules/villages/editor.php';
        require_once 'modules/villages/dohook.php';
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
        foreach (self::MODULES as $module) self::assertFileDoesNotExist('modules/' . $module . '.php');
        $user = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0];
        $this->me = (int)$user['acctid'];
        $GLOBALS['baseaccount'] = $user;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'bufflist' => [], 'allowednavs' => [], 'debug' => ''];
        $GLOBALS['session']['user']['loggedin'] = true;
        $GLOBALS['session']['user']['prefs'] = [];
        $GLOBALS['session']['user']['alive'] = 1;
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack',
                  'blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['output'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $GLOBALS['REQUEST_URI'] = 'runmodule.php';
        $GLOBALS['SCRIPT_NAME'] = 'runmodule.php';
        $GLOBALS['villagesample_asked'] = 0;
        unset($GLOBALS['villages_registered']);
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        self::assertTrue(is_module_installed('villages'), 'a fresh install installs the villages module');
        $this->active['villages'] = (string)db_query('SELECT active FROM modules WHERE modulename=?', true, ['villages'])[0]['active'];
        self::assertTrue(activate_module('villages'));
        // A player with no staff rights: the staff roads are another thing.
        $GLOBALS['session']['user']['superuser'] = 0;
        $this->clearVillages();
    }

    protected function tearDown(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) return;
        foreach (self::MODULES as $module) {
            if (is_file('modules/' . $module . '.php')) unlink('modules/' . $module . '.php');
            foreach (['module_hooks', 'module_settings', 'modules'] as $table) db_query('DELETE FROM ' . $table . ' WHERE modulename=?', true, [$module]);
        }
        $this->clearVillages();
        // The villages a fresh install made for the installed race modules, which the test cleared, are made again.
        require_once 'modules/villages/install.php';
        villages_ensure_races();
        db_query("DELETE FROM module_userprefs WHERE modulename='villages' AND userid=?", true, [$this->me]);
        db_query('UPDATE accounts SET location=? WHERE acctid=?', true, [villages_capital_name(), $this->me]);
        foreach ($this->active as $module => $active) db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$active, $module]);
        unset($GLOBALS['villages_registered'], $GLOBALS['villagesample_asked']);
        $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['module_settings'] = [];
        $GLOBALS['settings'] = null;
        resurrection_invalidate_module_runtime('villages');
    }

    /** Every village the module stores except the main one, with its rows in the other tables. */
    private function clearVillages(): void
    {
        $others = '(SELECT villageid FROM villages_list WHERE capital=0)';
        db_query('DELETE FROM villages_route WHERE fromid IN ' . $others . ' OR toid IN ' . $others);
        db_query('DELETE FROM villages_block WHERE villageid IN ' . $others);
        db_query('DELETE FROM villages_text WHERE villageid IN ' . $others);
        db_query('DELETE FROM villages_list WHERE capital=0');
    }

    /** Puts a fixture module in modules/ and installs it, switched on, as the module manager does: its row, its default settings and its hooks. */
    private function install(string $module, array $settings = []): void
    {
        global $mostrecentmodule;
        copy('tests/fixtures/village-modules/' . $module . '.php', 'modules/' . $module . '.php');
        require_once 'modules/' . $module . '.php';
        $info = ($module . '_getmoduleinfo')();
        db_query('DELETE FROM modules WHERE modulename=?', true, [$module]);
        db_query('INSERT INTO modules (modulename,formalname,moduleauthor,active,filename,installdate,installedby,category,infokeys,version,download,description,filemoddate)'
            . ' VALUES (?,?,?,1,?,NOW(),?,?,?,?,?,?,NOW())', true,
            [$module, $info['name'], $info['author'], $module . '.php', 'Test', $info['category'], '|' . implode('|', array_keys($info)) . '|', $info['version'], '', '']);
        resurrection_seed_module_settings($module, $info);
        $mostrecentmodule = $module;
        self::assertNotFalse(($module . '_install')());
        foreach ($settings as $name => $value) {
            db_query('DELETE FROM module_settings WHERE modulename=? AND setting=?', true, [$module, $name]);
            db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, [$module, $name, (string)$value]);
        }
        $this->forget();
    }

    private function switchModule(string $module, int $active): void
    {
        db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$active, $module]);
        $this->forget();
    }

    /** What a new request starts with: the hook lists, the module settings and what the villages module learned from its modules. */
    private function forget(): void
    {
        $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['module_settings'] = [];
        unset($GLOBALS['villages_registered']);
    }

    /** @return array<string, mixed>|null */
    private function row(string $module): ?array
    {
        $rows = db_query('SELECT * FROM villages_list WHERE module=?', true, [$module]);
        return $rows === [] ? null : $rows[0];
    }

    /** Every link the navs added so far offer. @return list<string> */
    private function links(): array
    {
        $links = [];
        foreach ($GLOBALS['navbysection'] ?? [] as $navs) {
            foreach ($navs as $nav) { if (is_array($nav) && isset($nav[1]) && is_string($nav[1])) $links[] = $nav[1]; }
        }
        return $links;
    }

    public function testAModuleThatRegistersAVillageGetsARowItsTextsItsBlocksAndItsPlaceInEveryList(): void
    {
        $this->install('villagesample');
        $registered = villages_registered();
        // The human village is the villages module's own and always registered (maintenance task 174, issue #281).
        self::assertSame(['villages', 'villagesample'], array_keys($registered));
        $spec = $registered['villagesample'];
        self::assertSame(['Sampleton', 'village-Sample', ['stables.php'], 1, 1], [$spec['name'], $spec['section'], $spec['open'], $spec['travel'], $spec['chat']]);
        // Its row: kept by the module, on, with the road and the chat it registered, no author.
        $row = $this->row('villagesample');
        self::assertNotNull($row);
        self::assertSame(['Sampleton', '0', '1', '', '1', '1', '0'], [$row['name'], $row['capital'], $row['active'], $row['author'], $row['chat'], $row['travel'], $row['sort']]);
        self::assertSame((int)$row['villageid'], $spec['villageid']);
        self::assertSame($spec['villageid'], villages_id('Sampleton'));
        self::assertSame('Sampleton', villages_name($spec['villageid']));
        self::assertSame('village-Sample', villages_section('Sampleton'));
        // What a village hides by default, less the place the module keeps open.
        $defaults = ['clan.php', 'hof.php', 'inn.php', 'mercenarycamp.php', 'rock.php', 'stables.php', 'train.php'];
        self::assertSame(array_values(array_diff($defaults, ['stables.php'])), array_column(villages_blocks($spec['villageid']), 1));
        // A place, a forest, a square for the moderators, a road and a listing for the mount and companion editors.
        $capital = villages_capital_name();
        self::assertSame([$capital => 'village', 'Romar' => 'village-Human', 'Sampleton' => 'village-Sample'], villages_places());
        self::assertSame(['Romar' => 'village-Human', 'Sampleton' => 'village-Sample'], modulehook('validforestloc', []));
        self::assertSame('Village of Sampleton', modulehook('moderate', [])['village-Sample']);
        self::assertSame('The Village of Sampleton', modulehook('stablelocs', [$capital => 'x'])['Sampleton']);
        self::assertSame('The Village of Sampleton', modulehook('camplocs', [$capital => 'x'])['Sampleton']);
        $GLOBALS['session']['user']['location'] = $capital;
        modulehook('travel', []);
        self::assertSame(['runmodule.php?module=villages&op=travel&city=Romar', 'runmodule.php?module=villages&op=travel&city=Sampleton'], array_values(array_filter($this->links(), static fn (string $link): bool => str_contains($link, 'city='))), 'a safe road from the main village');
        self::assertSame([0, 1], [villages_danger($capital, 'Sampleton'), villages_danger('Sampleton', 'Elsewhere')], 'the usual road: safe to the main village, dangerous between two others');
    }

    public function testTheModulesTextsAreTheVillagesDefaultsUnderItsOwnSchemaAndAnythingStaffSetWins(): void
    {
        $this->install('villagesample');
        $id = villages_id('Sampleton');
        $GLOBALS['session']['user']['location'] = 'Sampleton';
        $args = modulehook('villagetext', ['schemas' => []]);
        self::assertSame(['The Quiet Streets of %s', 'Sampleton'], $args['title']);
        self::assertStringContainsString('stand in %s', $args['text'][0]);
        self::assertSame('Sample Gates', $args['gatenav']);
        self::assertSame('chirps', $args['sayline']);
        self::assertSame('village-Sample', $args['section'], 'the commentary section the module named');
        self::assertSame(['title' => 'module-villagesample', 'text' => 'module-villagesample', 'gatenav' => 'module-villagesample', 'sayline' => 'module-villagesample', 'newest' => 'module-villagesample'], $args['schemas']);
        self::assertSame('`2A sparrow lands on the well.', $args['newest'], 'what is not a topic stays in the module\'s own villagetext answer');
        // Its blocks apply to the player here: the inn is hidden and the stables, which the module keeps open, are not.
        self::assertTrue(is_blocked('inn.php'));
        self::assertFalse(is_blocked('stables.php'));
        // A text staff set in the editor replaces the module's; the others stay the module's.
        db_query('INSERT INTO villages_text (villageid,topic,body) VALUES (?,?,?)', true, [$id, 'title', 'Staff Title']);
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $args = modulehook('villagetext', ['schemas' => []]);
        self::assertSame(['%s', 'Staff Title'], $args['title']);
        self::assertSame('module-villages', $args['schemas']['title']);
        self::assertSame('Sample Gates', $args['gatenav']);
        self::assertSame('module-villagesample', $args['schemas']['gatenav']);
        self::assertSame('village-Sample', $args['section']);
    }

    public function testAVillageWithNoSectionOfItsOwnTalksInASectionItsIdMakesAndAClosedSquareIsClosed(): void
    {
        $this->install('villagesample', ['section' => '']);
        $id = villages_id('Sampleton');
        self::assertGreaterThan(0, $id);
        self::assertSame('village-v' . $id, villages_registered()['villagesample']['section']);
        self::assertArrayNotHasKey('block', modulehook('blockcommentarea', ['section' => 'village-v' . $id]), 'open while its row says players can talk');
        db_query('UPDATE villages_list SET chat=0 WHERE villageid=?', true, [$id]);
        self::assertSame('yes', modulehook('blockcommentarea', ['section' => 'village-v' . $id])['block'], 'closed once staff close it');
        self::assertArrayNotHasKey('block', modulehook('blockcommentarea', ['section' => 'village']), 'the main village\'s square is not touched');
    }

    public function testASectionTheModuleNamedIsClosedToo(): void
    {
        $this->install('villagesample');
        $id = villages_id('Sampleton');
        db_query('UPDATE villages_list SET chat=0 WHERE villageid=?', true, [$id]);
        self::assertSame('yes', modulehook('blockcommentarea', ['section' => 'village-Sample'])['block']);
        self::assertArrayNotHasKey('block', modulehook('blockcommentarea', ['section' => 'village-Other']));
    }

    public function testTheModuleIsAskedOncePerRequestAndTheVillagesListDoesNotAskAgain(): void
    {
        $this->install('villagesample');
        self::assertSame(0, $GLOBALS['villagesample_asked']);
        villages_rows();
        villages_places();
        villages_name_error('Newtown');
        villages_id('Sampleton');
        self::assertSame(1, $GLOBALS['villagesample_asked'], 'asked once, however many lists were read');
        villages_registered(true);
        self::assertSame(2, $GLOBALS['villagesample_asked'], 'and again only when asked to');
    }

    public function testTheInstallAsksAModuleThatIsSwitchedOffAndItsVillageIsStillNoPlace(): void
    {
        // Maintenance task 141 (issue #214): villages_ensure_races() is what the villages module's install, a race module's
        // install and the Cities import call. A module that holds a villages-register hook gets its row whether it is on or off.
        $this->install('villagesample');
        db_query("UPDATE modules SET active=0 WHERE modulename='villagesample'");
        $this->clearVillages();
        unset($GLOBALS['villages_registered']);
        $GLOBALS['villagesample_asked'] = 0;
        require_once 'modules/villages/install.php';
        villages_ensure_races();
        self::assertSame(['villagesample'], array_column(db_query('SELECT module FROM villages_list WHERE module=?', true, ['villagesample']), 'module'), 'its row is made');
        self::assertSame(['racedwarf', 'raceelf', 'villages', 'racetroll', 'villagesample'], array_column(db_query('SELECT module FROM villages_list WHERE module IS NOT NULL ORDER BY villageid'), 'module'), 'with the race villages, in the order of the modules');
        self::assertSame(1, $GLOBALS['villagesample_asked'], 'the module was asked, though it is off');
        self::assertArrayNotHasKey('villages_registered', $GLOBALS, 'the answer of the request is not set by it');
        $row = $this->row('villagesample');
        self::assertSame(['Sampleton', '1', '1'], [$row['name'], $row['active'], $row['travel']]);
        $blocked = array_column(villages_blocks((int)$row['villageid']), 1);
        $expected = array_values(array_diff(array_column(VILLAGES_DEFAULT_BLOCKS, 1), ['stables.php']));
        sort($blocked);
        sort($expected);
        self::assertSame($expected, $blocked, 'the default blocks, less what it keeps open');
        // Switched off, the village is hidden: not a place, no road, not in any list.
        self::assertArrayNotHasKey('villagesample', villages_registered());
        self::assertArrayNotHasKey('Sampleton', villages_places());
        self::assertArrayNotHasKey('Sampleton', modulehook('validlocation', []));
        self::assertSame('0', (string)(int)villages_row_is_place(villages_rows()[(int)$row['villageid']]));
        // Asking again changes nothing, and switched on it is a place.
        $before = db_query('SELECT * FROM villages_list ORDER BY villageid');
        villages_ensure_races();
        self::assertSame($before, db_query('SELECT * FROM villages_list ORDER BY villageid'));
        db_query("UPDATE modules SET active=1 WHERE modulename='villagesample'");
        unset($GLOBALS['villages_registered']);
        $GLOBALS['modulehook_queries'] = [];
        self::assertArrayHasKey('Sampleton', villages_places());
    }

    public function testTheUpgradeAndInstallCommandsCanAskWithNoSessionAndLeaveItAsTheyFoundIt(): void
    {
        // The import of the old Cities module asks while the upgrade command runs: no player, no session, and modulehook()
        // reads the staff rights from it.
        $this->install('villagesample');
        $session = $GLOBALS['session'];
        try {
            unset($GLOBALS['session']);
            $asked = villages_registered(true);
            self::assertArrayNotHasKey('session', $GLOBALS, 'the question leaves no session behind');
            self::assertSame('Sampleton', $asked['villagesample']['name']);
            $GLOBALS['session'] = null;
            villages_registered(true);
            self::assertNull($GLOBALS['session']);
            $GLOBALS['session'] = ['user' => ['acctid' => 7]];
            villages_registered(true);
            self::assertSame(['user' => ['acctid' => 7]], $GLOBALS['session'], 'a session with no staff rights is put back as it was');
        } finally {
            $GLOBALS['session'] = $session;
        }
    }

    public function testAVillageIsHiddenWhileItsModuleIsOffAndComesBackWithTheSettingsStaffMade(): void
    {
        $this->install('villagesample');
        $id = villages_id('Sampleton');
        // Staff change what is theirs to change: the road, the chat, the order, a text and what the village hides.
        db_query('UPDATE villages_list SET chat=0,travel=2,sort=4,author=? WHERE villageid=?', true, ['The mayor', $id]);
        db_query('INSERT INTO villages_text (villageid,topic,body) VALUES (?,?,?)', true, [$id, 'text', 'Staff text']);
        db_query('DELETE FROM villages_block WHERE villageid=?', true, [$id]);
        villages_put_blocks($id, [['nav', 'gypsy.php', 1]]);
        $kept = [db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$id]), villages_texts($id), villages_blocks($id)];
        self::assertArrayHasKey($id, villages_editor_rows());
        // The module goes off: the village is not a place, has no road and is not in the editor; its row and settings are kept.
        $this->switchModule('villagesample', 0);
        self::assertSame(['villages'], array_keys(villages_registered()), 'only the human village is left');
        self::assertSame([villages_capital_name() => 'village', 'Romar' => 'village-Human'], villages_places());
        self::assertSame(['Romar' => 'village-Human'], modulehook('validforestloc', []));
        self::assertArrayNotHasKey('village-Sample', modulehook('moderate', []));
        self::assertArrayNotHasKey('Sampleton', modulehook('camplocs', [villages_capital_name() => 'x']));
        self::assertArrayNotHasKey($id, villages_editor_rows());
        self::assertArrayHasKey($id, villages_rows(), 'the row is still stored');
        $GLOBALS['session']['user']['location'] = villages_capital_name();
        modulehook('travel', []);
        self::assertSame(['runmodule.php?module=villages&op=travel&city=Romar'], array_values(array_filter($this->links(), static fn (string $link): bool => str_contains($link, 'city='))), 'no road to it, only to the human village');
        self::assertSame($kept, [db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$id]), villages_texts($id), villages_blocks($id)], 'untouched');
        // A request that finds the module off again changes nothing either.
        $this->forget();
        villages_registered();
        self::assertSame($kept, [db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$id]), villages_texts($id), villages_blocks($id)]);
        // The module comes back: the same row, with what staff set, and the module's defaults do not overwrite it.
        $this->switchModule('villagesample', 1);
        self::assertSame($id, villages_registered()['villagesample']['villageid']);
        self::assertSame($kept, [db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$id]), villages_texts($id), villages_blocks($id)], 'the copied defaults are copied once');
        self::assertArrayHasKey($id, villages_editor_rows());
        self::assertArrayHasKey('Sampleton', villages_places());
        self::assertCount(1, db_query('SELECT 1 FROM villages_list WHERE module=?', true, ['villagesample']), 'no second row');
    }

    public function testARenamedVillageKeepsItsRowAndAVillageInTheWayMakesWay(): void
    {
        $this->install('villagesample');
        $id = villages_id('Sampleton');
        db_query('UPDATE accounts SET location=? WHERE acctid=?', true, ['Sampleton', $this->me]);
        db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('villages','homecity',?,'Sampleton') ON DUPLICATE KEY UPDATE value='Sampleton'", true, [$this->me]);
        // A staff village already has the name the module changes to.
        db_query('INSERT INTO villages_list (name,capital,active,author,chat,travel,sort) VALUES (?,0,1,?,1,1,0)', true, ['Newsample', '', ]);
        $staff = (int)db_insert_id();
        db_query('UPDATE module_settings SET value=? WHERE modulename=? AND setting=?', true, ['Newsample', 'villagesample', 'villagename']);
        $GLOBALS['module_settings'] = [];
        // The module's answer is read once a request; the settings page's changesetting hook asks again in the same request.
        self::assertSame('Sampleton', villages_name($id));
        villages_dohook_private('changesetting', ['module' => 'villagesample', 'setting' => 'villagename', 'old' => 'Sampleton', 'new' => 'Newsample']);
        self::assertSame('Newsample', villages_name($id));
        self::assertSame($id, villages_id('Newsample'));
        self::assertSame('Newsample', $this->row('villagesample')['name']);
        self::assertSame('Newsample (' . $staff . ')', db_query('SELECT name FROM villages_list WHERE villageid=?', true, [$staff])[0]['name']);
        self::assertSame('Newsample', db_query('SELECT location FROM accounts WHERE acctid=?', true, [$this->me])[0]['location'], 'the players there move with it');
        self::assertSame('Newsample', (string)db_query("SELECT value FROM module_userprefs WHERE modulename='villages' AND setting='homecity' AND userid=?", true, [$this->me])[0]['value'], 'and so do the homes');
        // A setting that is not the name, or a module with no village, asks nothing.
        $asked = $GLOBALS['villagesample_asked'];
        villages_dohook_private('changesetting', ['module' => 'villagesample', 'setting' => 'travel', 'old' => '1', 'new' => '2']);
        villages_dohook_private('changesetting', ['module' => 'racedwarf', 'setting' => 'bonus', 'old' => '1', 'new' => '2']);
        self::assertSame($asked, $GLOBALS['villagesample_asked']);
        // A next request that finds the name changed (no settings page) has the row follow as well.
        db_query('UPDATE module_settings SET value=? WHERE modulename=? AND setting=?', true, ['Oldsample', 'villagesample', 'villagename']);
        $this->forget();
        self::assertSame($id, villages_id('Oldsample'));
        self::assertSame('Oldsample', $this->row('villagesample')['name']);
    }

    public function testAStaffVillageWithTheRegisteredNameBecomesTheModulesAndKeepsWhatStaffSet(): void
    {
        db_query('INSERT INTO villages_list (name,capital,active,author,chat,travel,sort) VALUES (?,0,0,?,0,2,5)', true, ['Sampleton', 'Staff']);
        $mine = (int)db_insert_id();
        villages_put_blocks($mine, [['nav', 'gypsy.php', 0]]);
        $this->install('villagesample');
        villages_registered();
        $row = $this->row('villagesample');
        self::assertNotNull($row);
        self::assertSame($mine, (int)$row['villageid']);
        self::assertSame(['1', '0', '2', '5', 'Staff'], [$row['active'], $row['chat'], $row['travel'], $row['sort'], $row['author']], 'switched on, everything else as it was');
        self::assertSame(['gypsy.php'], array_column(villages_blocks($mine), 1), 'its own blocks, not the defaults');
        self::assertCount(1, array_filter(villages_rows(), static fn (array $r): bool => (string)$r['name'] === 'Sampleton'));
    }

    public function testAStaffVillagesNameAModuleHoldsCannotBeUsedAndTheRegisteredNamesAreCheckedLikeTheEditorsOnes(): void
    {
        $this->install('villagesample');
        self::assertSame('A module already makes a village by that name.', villages_name_error('sampleton'));
        $this->switchModule('villagesample', 0);
        self::assertSame('A module already makes a village by that name.', villages_name_error('Sampleton'), 'whether or not its module is on');
        self::assertSame('', villages_name_error('Newtown'));
    }

    public function testAnInvalidRegistrationIsLeftOutAndNeverStopsThePage(): void
    {
        $capital = villages_capital_name();
        $inn = (string)getsetting('innname', LOCATION_INN);
        $args = ['kept' => 1];
        $valid = ['name' => 'Goodtown'];
        foreach ([
            'no name' => [],
            'an empty name' => ['name' => ''],
            'a name of blanks' => ['name' => '   '],
            'a name that is not text' => ['name' => 5],
            'a name that is too long' => ['name' => str_repeat('n', 26)],
            'a colour code' => ['name' => 'Bad`4town'],
            'a tag' => ['name' => 'Bad<b>town'],
            'a percent sign' => ['name' => 'Bad%stown'],
            'a control character' => ['name' => "Bad\ntown"],
            'the main village\'s name' => ['name' => $capital],
            'the inn\'s name' => ['name' => $inn],
            'the section village' => $valid + ['section' => 'village'],
            'a section of the editor\'s kind' => $valid + ['section' => 'village-v12'],
            'a section with a space' => $valid + ['section' => 'village-a b'],
            'a section without the prefix' => $valid + ['section' => 'Sample'],
            'a section that is too long' => $valid + ['section' => 'village-' . str_repeat('s', 41)],
            'a section that is not text' => $valid + ['section' => ['village-Sample']],
            'a road that is not offered' => $valid + ['travel' => 3],
            'a road that is not a number' => $valid + ['travel' => 'dangerous'],
            'a chat that is not 0 or 1' => $valid + ['chat' => 2],
        ] as $what => $spec) {
            self::assertSame($args, villages_register($args, 'villagesample', $spec), $what . ' is left out');
        }
        self::assertSame($args, villages_register($args, 'bad module!', $valid), 'a module name that is not one');
        self::assertSame($args, villages_register($args, str_repeat('m', 41), $valid), 'a module name longer than the column');
        // The same spec, valid, is kept; the name is trimmed, the texts and the blocks are cleaned.
        $kept = villages_register($args, 'villagesample', [
            'name' => '  Goodtown ', 'section' => 'village-Good_1', 'travel' => '2', 'chat' => false,
            'texts' => ['title' => 'A title', 'text' => ['A %s', 'x', 3], 'nonsense' => 'ignored', 'clock' => '', 'talk' => [], 'gatenav' => ['A %s', ['nested']], 'infonav' => 7],
            'open' => ['stables.php', 'stables.php', 'bad one', 12, 'mercenarycamp.php'],
            'unknown' => 'ignored',
        ]);
        self::assertSame(1, $kept['kept']);
        self::assertSame(['name' => 'Goodtown', 'section' => 'village-Good_1', 'texts' => ['title' => 'A title', 'text' => ['A %s', 'x', 3]],
            'open' => ['stables.php', 'mercenarycamp.php'], 'travel' => 2, 'chat' => 0], $kept['villagesample']);
        $plain = villages_register([], 'villagesample', $valid);
        self::assertSame(['name' => 'Goodtown', 'section' => null, 'texts' => [], 'open' => [], 'travel' => 1, 'chat' => 1], $plain['villagesample'], 'the defaults');
    }

    public function testADuplicateNameOrSectionAmongRegistrationsKeepsTheFirstModuleAlphabeticallyAndAnythingBadIsDropped(): void
    {
        $registered = villages_sync_registered([
            'zeta' => ['name' => 'dupvale', 'section' => 'village-Same'],
            'alpha' => ['name' => 'Dupvale'],
            'beta' => ['name' => 'Betaville', 'section' => 'village-Same'],
            'gamma' => ['name' => 'Gammaville', 'section' => 'village-Same'],
            'delta' => ['name' => ''],
            'epsilon' => 'not a list',
        ]);
        self::assertSame(['alpha', 'beta'], array_keys($registered), 'alpha has the name, beta has the section; the others are left out');
        self::assertSame('Dupvale', $registered['alpha']['name']);
        self::assertSame('village-Same', $registered['beta']['section']);
        self::assertSame('village-v' . $registered['alpha']['villageid'], $registered['alpha']['section'], 'no section named: the ID makes one');
        self::assertSame(['alpha', 'beta'], array_column(db_query('SELECT module FROM villages_list WHERE module IS NOT NULL ORDER BY module'), 'module'));
    }

    public function testAVillageAnotherModuleAlreadyHoldsIsNotTakenAndTheMainVillageIsNeverMoved(): void
    {
        $first = villages_sync_registered(['alpha' => ['name' => 'Heldtown']]);
        self::assertSame(['alpha'], array_keys($first));
        // The row alpha made is gone from the registrations (its module is off) but still holds its name: beta cannot have it.
        $second = villages_sync_registered(['beta' => ['name' => 'Heldtown']]);
        self::assertSame([], $second);
        self::assertSame(['alpha'], array_column(db_query('SELECT module FROM villages_list WHERE module IS NOT NULL'), 'module'));
        self::assertSame('Heldtown', db_query('SELECT name FROM villages_list WHERE module=?', true, ['alpha'])[0]['name'], 'alpha\'s row is as it was');
        // The main village's own row is not a module's to take or move.
        $capital = villages_capital_name();
        self::assertSame([], villages_sync_registered(['gamma' => ['name' => $capital]]), 'its name is refused');
        self::assertSame(1, (int)db_query('SELECT COUNT(*) AS n FROM villages_list WHERE capital=1')[0]['n']);
    }

    public function testAPlaceAModuleAddsWithoutRegisteringItIsNoPlace(): void
    {
        $this->install('villagesstray');
        $capital = villages_capital_name();
        $GLOBALS['session']['user']['location'] = $capital;
        // The module answers the old place hooks for Strayhold: asked on their own, they would name it.
        self::assertSame('village-Stray', modulehook('validlocation', [], false, 'villagesstray')['Strayhold']);
        // With the villages module on, it is no place for any caller of the hooks, and a road to it leads nowhere.
        self::assertSame([$capital => 'village', 'Romar' => 'village-Human'], villages_places());
        self::assertSame([$capital => 'village', 'Romar' => 'village-Human'], modulehook('validlocation', [$capital => 'village']));
        self::assertSame(['Romar' => 'village-Human'], modulehook('validforestloc', []));
        self::assertSame(['all' => 'x', 'Romar' => 'The Village of Romar'], array_diff_key(modulehook('camplocs', [$capital => 'The Village of ' . $capital, 'all' => 'x']), [$capital => 1]), 'the companions\' places keep Everywhere and leave the stray out');
        self::assertArrayNotHasKey('Strayhold', modulehook('stablelocs', [$capital => 'The Village of ' . $capital]));
        self::assertArrayHasKey($capital, modulehook('stablelocs', [$capital => 'The Village of ' . $capital]));
        self::assertFalse(isset(villages_places()['Strayhold']), 'travel.php refuses a destination that is not in villages_places()');
        // It has no row, no id, no section, no editor entry and does not touch the names villages may have.
        self::assertNull(villages_row_by_name('Strayhold'));
        self::assertSame(0, villages_id('Strayhold'));
        self::assertSame('village', villages_section('Strayhold'));
        self::assertSame([], db_query('SELECT 1 FROM villages_list WHERE name=?', true, ['Strayhold']));
        self::assertSame('', villages_name_error('Strayhold'), 'a name no village has is free: the stray place holds nothing');
        self::assertSame(villages_home(), $capital);
        // A player who calls it home has the main village as home.
        db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('villages','homecity',?,'Strayhold') ON DUPLICATE KEY UPDATE value='Strayhold'", true, [$this->me]);
        $GLOBALS['module_prefs'] = [];
        self::assertSame($capital, villages_home($this->me));
        // The module's own road nav is still added by its own hook; the villages module's travel page refuses it (travel.php).
        modulehook('travel', []);
        self::assertContains('runmodule.php?module=villages&op=travel&city=Strayhold', $this->links());
    }

    public function testAPlaceNoModuleRegistersIsAPlaceAgainWhileTheVillagesModuleIsOff(): void
    {
        // The villages module is what makes the places there are. With it off, the game's hooks are answered by the modules themselves, as before.
        $this->install('villagesstray');
        $this->switchModule('villages', 0);
        self::assertSame('village-Stray', modulehook('validlocation', [])['Strayhold']);
        $this->switchModule('villages', 1);
        self::assertArrayNotHasKey('Strayhold', modulehook('validlocation', []));
    }

    public function testTheVillagesModuleAsksLastAndTheHooksItAnswersForPlacesAreRegisteredLate(): void
    {
        $hooks = array_column(db_query("SELECT location,priority FROM module_hooks WHERE modulename='villages' AND location IN ('validlocation','validforestloc','stablelocs','camplocs','moderate') ORDER BY location"), 'priority', 'location');
        self::assertSame(['camplocs' => '10000', 'moderate' => '50', 'stablelocs' => '10000', 'validforestloc' => '10000', 'validlocation' => '10000'], $hooks);
    }
}
