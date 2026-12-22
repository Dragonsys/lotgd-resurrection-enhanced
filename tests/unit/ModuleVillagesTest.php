<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * Maintenance task 118 (issue #173): the Villages module's own rules, below the pages: how likely an ambush is, which
 * road is dangerous, which villages a village's roads reach, which names and texts a village may have, what the new day
 * resets, the main village's blocks, and what the upgrade carries over from the old village list. Named to run after
 * FreshInstallTest: it needs the installed database.
 */
final class ModuleVillagesTest extends TestCase
{
    private int $me = 0;
    /** @var array<string,string> */
    private array $active = [];
    /** @var array<string,?string> */
    private array $settings = [];
    /** @var list<array<string, mixed>> the race villages' rows as the install made them, before a test clears them (its tearDown makes them again) */
    private array $freshRaces = [];
    /** @var array<string, array<string, string>> the race modules' village-name settings, put back after a test renames one */
    private array $raceNames = [];

    public static function setUpBeforeClass(): void
    {
        // The database wrapper installs the application's error handler when it loads, so the libraries load once, here.
        ob_start();
        foreach (['dbwrapper_pdo','constants','datacache','settings','output','modules','translator','sanitize','http','datetime','e_rand','buffs',
                  'tempstat','holiday_texts','debuglog','addnews','arrayutil','player_mutation','accounts'] as $library) require_once 'lib/' . $library . '.php';
        require_once 'lib/installer/bundled_modules.php';
        require_once 'modules/villages.php';
        require_once 'modules/villages/functions.php';
        require_once 'modules/villages/install.php';
        require_once 'modules/villages/editor.php';
        require_once 'modules/villages/import.php';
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
        $user = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0];
        $this->me = (int)$user['acctid'];
        $GLOBALS['baseaccount'] = $user;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'bufflist' => [], 'allowednavs' => [], 'debug' => ''];
        $GLOBALS['session']['user']['loggedin'] = true;
        $GLOBALS['session']['user']['prefs'] = [];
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
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        self::assertTrue(is_module_installed('villages'), 'a fresh install installs the villages module');
        $this->active['villages'] = (string)db_query('SELECT active FROM modules WHERE modulename=?', true, ['villages'])[0]['active'];
        self::assertTrue(activate_module('villages'));
        // The race modules answer the villages-register hook only while they are on (a fresh install leaves them off).
        foreach (['racedwarf', 'raceelf', 'racehuman', 'racetroll'] as $race) {
            self::assertTrue(is_module_installed($race), $race);
            $this->active[$race] = (string)db_query('SELECT active FROM modules WHERE modulename=?', true, [$race])[0]['active'];
            db_query('UPDATE modules SET active=1 WHERE modulename=?', true, [$race]);
        }
        // The install made a row for each installed race module, on or off: they are kept to be looked at, then cleared.
        $this->freshRaces = db_query('SELECT villageid,name,capital,active,author,chat,travel,sort,module FROM villages_list WHERE module IS NOT NULL ORDER BY villageid');
        $this->ask();
        $this->clearVillages();
    }

    /** The villages module asks its modules again, as the next request would: the hook's list and the answer of the last ask are forgotten first. */
    private function ask(): void
    {
        $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['module_settings'] = [];
        villages_registered(true);
    }

    protected function tearDown(): void
    {
        foreach ($this->raceNames as $module => $row) {
            db_query('UPDATE module_settings SET value=? WHERE modulename=? AND setting=?', true, [$row['value'], $module, 'villagename']);
            db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$row['active'], $module]);
        }
        $this->raceNames = [];
        $GLOBALS['module_settings'] = [];
        // What the install made is made again: the main village's row stays, the race villages' rows are made as the install made them.
        $this->clearVillages();
        require_once 'modules/villages/install.php';
        villages_ensure_races();
        unset($GLOBALS['villages_registered']);
        foreach ($this->settings as $name => $value) {
            db_query('DELETE FROM module_settings WHERE modulename=? AND setting=?', true, ['villages', $name]);
            if ($value !== null) db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, ['villages', $name, $value]);
        }
        $this->settings = [];
        db_query("DELETE FROM module_userprefs WHERE modulename='villages' AND userid=?", true, [$this->me]);
        db_query("DELETE FROM modules WHERE modulename='cities'");
        db_query("DELETE FROM module_settings WHERE modulename='cities'");
        db_query("DELETE FROM module_objprefs WHERE modulename='cities' OR (modulename='villages' AND objtype='village')");
        db_query('DROP TABLE IF EXISTS cityprefs');
        if (function_exists('resurrection_upgrade_take_notes')) resurrection_upgrade_take_notes();
        foreach ($this->active as $module => $active) db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$active, $module]);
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

    private function setting(string $name, string $value): void
    {
        if (!array_key_exists($name, $this->settings)) {
            $rows = db_query('SELECT value FROM module_settings WHERE modulename=? AND setting=?', true, ['villages', $name]);
            $this->settings[$name] = $rows ? (string)$rows[0]['value'] : null;
        }
        db_query('DELETE FROM module_settings WHERE modulename=? AND setting=?', true, ['villages', $name]);
        db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, ['villages', $name, $value]);
        $GLOBALS['module_settings'] = [];
    }

    private function village(string $name, int $travel = 1, int $active = 1): int
    {
        db_query('INSERT INTO villages_list (name,capital,active,author,chat,travel,sort) VALUES (?,0,?,?,1,?,0)', true, [$name, $active, '', $travel]);
        return (int)db_insert_id();
    }

    public function testTheFreshInstallHoldsTheMainVillageWithItsBlocksAndTheDefaultsAreInRange(): void
    {
        $rows = array_values(villages_rows());
        self::assertCount(1, $rows);
        self::assertSame([getsetting('villagename', LOCATION_FIELDS), '1', '1'], [$rows[0]['name'], $rows[0]['capital'], $rows[0]['active']]);
        self::assertSame([['nav', 'armor.php', 1], ['nav', 'forest.php', 1], ['nav', 'train.php', 1], ['nav', 'weapons.php', 1]], villages_blocks((int)$rows[0]['villageid']));
        self::assertSame(['3', '7', '40', '1', '1', '50', '66'], array_map(static fn (string $name): string => (string)get_module_setting($name, 'villages'),
            ['allowance', 'travelspecialchance', 'fleechance', 'coward', 'mastertruancy', 'safechance', 'dangerchance']));
    }

    public function testTheShareOfAnAmbushChanceAPlayerMeetsGrowsWithDragonKills(): void
    {
        self::assertSame(0.5, villages_danger_scale(0));
        self::assertSame(0.5, villages_danger_scale(1));
        self::assertSame(1.0, villages_danger_scale(30));
        self::assertSame(1.0, villages_danger_scale(500));
        $last = 0.5;
        for ($kills = 2; $kills <= 30; $kills++) {
            $now = villages_danger_scale($kills);
            self::assertGreaterThan($last, $now, (string)$kills);
            $last = $now;
        }
        $this->setting('safechance', '50');
        $this->setting('dangerchance', '66');
        self::assertSame([25, 33, 50, 66], [villages_ambush_percent(0, 0), villages_ambush_percent(1, 0), villages_ambush_percent(0, 30), villages_ambush_percent(1, 30)]);
    }

    public function testADangerousRoadIsNeverSaferThanASafeOneAndAChanceIsKeptInRange(): void
    {
        $this->setting('safechance', '80');
        $this->setting('dangerchance', '20');
        self::assertSame(80, villages_ambush_percent(1, 30), 'the dangerous road is raised to the safe road\'s chance');
        $this->setting('safechance', '900');
        $this->setting('dangerchance', '900');
        self::assertSame([100, 100], [villages_ambush_percent(0, 30), villages_ambush_percent(1, 30)]);
        $this->setting('safechance', '-5');
        $this->setting('dangerchance', '-5');
        self::assertSame([0, 0], [villages_ambush_percent(0, 30), villages_ambush_percent(1, 30)]);
    }

    public function testTheServerDecidesHowDangerousARoadIs(): void
    {
        $capital = villages_capital_name();
        $safe = $this->village('Quietvale', 1);
        $wild = $this->village('Wildmoor', 2);
        self::assertGreaterThan(0, $safe);
        self::assertSame(0, villages_danger($capital, 'Quietvale'));
        self::assertSame(1, villages_danger($capital, 'Wildmoor'), 'a village marked dangerous is dangerous from the main village too');
        self::assertSame(1, villages_danger('Quietvale', 'Wildmoor'));
        self::assertSame(0, villages_danger('Wildmoor', 'Quietvale'));
        // A race village is not stored: the road is safe to and from the main village, dangerous between two others.
        self::assertSame(0, villages_danger($capital, 'Romar'));
        self::assertSame(0, villages_danger('Romar', $capital));
        self::assertSame(1, villages_danger('Romar', 'Qexelcrag'));
        self::assertGreaterThan($safe, $wild);
    }

    public function testAVillageWithNoRoadRowsReachesEveryPlaceAndOneWithRowsOnlyThoseNamed(): void
    {
        $a = $this->village('Alpha');
        $b = $this->village('Bravo');
        $c = $this->village('Charlie');
        self::assertTrue(villages_route_allowed($a, $b));
        self::assertTrue(villages_route_allowed($a, 0), 'a race village is reachable while no rows limit the roads');
        db_query('INSERT INTO villages_route (fromid,toid) VALUES (?,?)', true, [$a, $b]);
        self::assertTrue(villages_route_allowed($a, $b));
        self::assertFalse(villages_route_allowed($a, $c));
        self::assertFalse(villages_route_allowed($a, 0), 'a race village is out of reach once the roads are limited');
        self::assertTrue(villages_route_allowed($b, $a), 'the roads are one way: Bravo has no rows of its own');
        self::assertTrue(villages_route_allowed(0, $a), 'a place that is not stored limits nothing');
    }

    public function testAVillagesNameMustBeNewShortAndPlain(): void
    {
        $id = $this->village('Quietvale');
        self::assertSame('', villages_name_error('Newtown'));
        self::assertNotSame('', villages_name_error(''));
        self::assertNotSame('', villages_name_error(str_repeat('x', 26)));
        self::assertSame('', villages_name_error(str_repeat('x', 25)));
        self::assertNotSame('', villages_name_error(' Newtown'));
        self::assertNotSame('', villages_name_error('New`town'));
        self::assertNotSame('', villages_name_error('New<town'));
        self::assertNotSame('', villages_name_error('New%town'));
        self::assertNotSame('', villages_name_error("New\ntown"));
        self::assertNotSame('', villages_name_error(villages_capital_name()), 'the main village\'s name');
        self::assertNotSame('', villages_name_error(strtoupper(villages_capital_name())), 'whatever its case');
        self::assertNotSame('', villages_name_error((string)getsetting('innname', LOCATION_INN)), 'the inn\'s name');
        self::assertNotSame('', villages_name_error('quietvale'), 'another village\'s name');
        self::assertSame('', villages_name_error('Quietvale', $id), 'a village keeps its own name');
    }

    public function testAVillagesTextsAreCleanedByTopic(): void
    {
        self::assertFalse(villages_clean_text('nonsense', 'x'));
        self::assertSame("one\ntwo", villages_clean_text('text', "  one\r\ntwo \r"));
        self::assertSame(4000, mb_strlen((string)villages_clean_text('talk', str_repeat('a', 5000))));
        self::assertSame('Gate Square', villages_clean_text('title', "Gate\nSquare"));
        self::assertSame('100 Gate', villages_clean_text('infonav', '100% Gate'), 'a heading holds no percent sign');
        self::assertSame(60, mb_strlen((string)villages_clean_text('marketnav', str_repeat('b', 90))));
        self::assertStringContainsString('{time}', (string)villages_clean_text('clock', 'It is {time}.'), 'the clock keeps its marker');
        self::assertSame(400, mb_strlen((string)villages_clean_text('clock', str_repeat('c', 900))));
    }

    public function testTheNewDayResetsTheDaysJourneysButRamiusDoesNot(): void
    {
        $GLOBALS['session']['user']['loggedin'] = true;
        set_module_pref('traveltoday', 2, 'villages');
        villages_dohook_private('newday', ['resurrection' => 'true']);
        self::assertSame('2', (string)get_module_pref('traveltoday', 'villages'), 'a resurrection is not a new day');
        villages_dohook_private('newday', ['resurrection' => '']);
        self::assertSame('0', (string)get_module_pref('traveltoday', 'villages'));
    }

    public function testFreeJourneysLeftAreWhatIsAllowedLessWhatIsUsed(): void
    {
        $this->setting('allowance', '3');
        set_module_pref('traveltoday', 1, 'villages');
        self::assertSame(['available' => 3, 'used' => 1, 'left' => 2], villages_travel_counts());
        set_module_pref('traveltoday', 9, 'villages');
        self::assertSame(['available' => 3, 'used' => 9, 'left' => 0], villages_travel_counts(), 'never below none');
    }

    public function testAJourneyInProgressIsReadOnlyInItsOwnShape(): void
    {
        self::assertNull(villages_trip());
        set_module_pref('trip', '1:Quietvale', 'villages');
        self::assertSame(['danger' => 1, 'to' => 'Quietvale'], villages_trip());
        foreach (['2:Quietvale', '1:', 'x', '1:' . str_repeat('y', 101)] as $odd) {
            set_module_pref('trip', $odd, 'villages');
            self::assertNull(villages_trip(), $odd);
        }
    }

    public function testTheOldVillageListIsCarriedOverSwitchedOffAndNothingIsOverwritten(): void
    {
        $capital = villages_capital_name();
        db_query("INSERT INTO modules (modulename,formalname,moduleauthor,active,filename,installdate,installedby,category,infokeys,version,download,description,filemoddate) VALUES ('cities','Cities','Test',1,'cities.php',NOW(),'Test','Village','|name|','1.0','','',NOW())");
        db_query('CREATE TABLE cityprefs (cityid int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, module varchar(255) NOT NULL, cityname varchar(255) NOT NULL)');
        db_query("INSERT INTO cityprefs (cityid,module,cityname) VALUES (1,'none',?),(2,'cities','Oldtown'),(3,'cities',?),(4,'cities','Bad`name'),(5,'racehuman','Romar')", true, [$capital, str_repeat('z', 40)]);
        db_query("INSERT INTO module_settings (modulename,setting,value) VALUES ('racehuman','villagename','Romar') ON DUPLICATE KEY UPDATE value='Romar'");
        db_query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('cities','city','note',2,'kept'),('cities','city','other',1,'main'),('cities','city','race',5,'romar'),('cities','mounts','extratravel',7,'2'),('cities','mounts','extratravel',8,'many')");
        $before = db_query("SELECT value FROM module_settings WHERE modulename='racehuman' AND setting='villagename'");
        $result = villages_import_cities();
        self::assertTrue($result['wasactive']);
        self::assertSame(1, $result['villages'], 'only Oldtown becomes a village');
        $oldtown = villages_row_by_name('Oldtown');
        self::assertNotNull($oldtown);
        self::assertSame(['0', '1'], [(string)$oldtown['active'], (string)$oldtown['chat']], 'switched off');
        self::assertCount(7, villages_blocks((int)$oldtown['villageid']), 'with the blocks a new village gets');
        // A race village is stored (task 122): the helper's row for it lands on that row, and no second one is made.
        self::assertCount(1, array_filter(villages_rows(), static fn (array $row): bool => (string)$row['name'] === 'Romar'));
        self::assertSame('romar', (string)get_module_objpref('village', villages_id('Romar'), 'race', 'cities'), 'the helper\'s preferences for the race village go to the race village\'s row');
        self::assertSame('racehuman', (string)villages_row_by_name('Romar')['module']);
        self::assertCount(2, array_filter($result['skipped'], static fn (string $line): bool => str_starts_with($line, 'village ')), implode('; ', $result['skipped']));
        self::assertSame('kept', (string)get_module_objpref('village', (int)$oldtown['villageid'], 'note', 'cities'));
        self::assertSame('main', (string)get_module_objpref('village', villages_id($capital), 'other', 'cities'), 'the main village\'s preferences map to the module\'s main village');
        self::assertSame([['setting' => 'extratravel', 'objid' => '7', 'value' => '2']], db_query("SELECT setting,objid,value FROM module_objprefs WHERE modulename='villages' AND objtype='mounts'"), 'only a number is carried');
        self::assertSame('0', db_query("SELECT active FROM modules WHERE modulename='cities'")[0]['active'], 'the old module is switched off');
        self::assertSame($before, db_query("SELECT value FROM module_settings WHERE modulename='racehuman' AND setting='villagename'"));
        // A second run writes nothing new.
        $again = villages_import_cities();
        self::assertSame(0, $again['villages']);
        self::assertSame(0, $again['objprefs']);
        self::assertCount(1, array_filter(villages_rows(), static fn (array $row): bool => (string)$row['name'] === 'Oldtown'));
    }

    /** The race villages' rows keyed by module: [module => row]. @return array<string, array<string, mixed>> */
    private static function raceRows(): array
    {
        $byModule = [];
        foreach (villages_rows() as $row) {
            if ($row['module'] !== '') $byModule[(string)$row['module']] = $row;
        }
        return $byModule;
    }

    public function testTheInstallStoresTheFourRaceVillagesKeyedByTheirRaceModulesAndAskingAgainChangesNothing(): void
    {
        // Maintenance task 122 (issue #183): the four bundled race villages are rows of the village list, one for each race module.
        // Since task 141 (issue #214) the rows come from what the modules answer to the villages-register hook (the install asks
        // every installed module, on or off, with villages_ensure_races()); the rows and their order are the ones task 122 made.
        self::assertSame(['racedwarf', 'raceelf', 'racehuman', 'racetroll'], array_column($this->freshRaces, 'module'), 'the install made a row for each installed race module');
        self::assertSame(['Qexelcrag', 'Glorfindal', 'Romar', 'Glukmoore'], array_column($this->freshRaces, 'name'));
        foreach ($this->freshRaces as $row) {
            self::assertSame(['0', '1', '', '1', '1', '0'], [$row['capital'], $row['active'], $row['author'], $row['chat'], $row['travel'], $row['sort']], $row['module']);
        }
        self::assertSame([], self::raceRows(), 'the test cleared them');
        $this->ask();
        $made = self::raceRows();
        ksort($made);
        self::assertSame(['racedwarf', 'raceelf', 'racehuman', 'racetroll'], array_keys($made));
        self::assertSame(['racedwarf', 'raceelf', 'racehuman', 'racetroll'], array_column(db_query('SELECT module FROM villages_list WHERE module IS NOT NULL ORDER BY villageid'), 'module'), 'made in the same order every time');
        $before = db_query('SELECT * FROM villages_list ORDER BY villageid');
        $this->ask();
        self::assertSame($before, db_query('SELECT * FROM villages_list ORDER BY villageid'), 'it is safe to ask again');
        // What each hides: the new-village defaults, less the place its race module keeps open.
        $hidden = static fn (string $module): array => array_column(villages_blocks((int)$made[$module]['villageid']), 1);
        $defaults = ['clan.php', 'hof.php', 'inn.php', 'mercenarycamp.php', 'rock.php', 'stables.php', 'train.php'];
        self::assertSame(array_values(array_diff($defaults, ['stables.php'])), $hidden('racehuman'), 'Bertold\'s Bestiary is open in Romar');
        self::assertSame(array_values(array_diff($defaults, ['mercenarycamp.php'])), $hidden('racedwarf'), 'the Bestiarium is open in Qexelcrag');
        self::assertSame($defaults, $hidden('raceelf'));
        self::assertSame($defaults, $hidden('racetroll'));
        // The race modules no longer unblock their own place themselves: the stored blocks are the one rule.
        foreach (['racehuman', 'racedwarf'] as $module) self::assertStringNotContainsString('unblocknav', (string)file_get_contents('modules/' . $module . '.php'), $module);
    }

    public function testARaceVillagesNameIsItsRaceModulesSettingAndItsRowFollowsARenameBecauseItIsKeyedByTheModule(): void
    {
        $this->ask();
        $id = (int)self::raceRows()['racehuman']['villageid'];
        villages_put_blocks($id, [['nav', 'gypsy.php', 0]]);
        db_query('INSERT INTO villages_text (villageid,topic,body) VALUES (?,?,?)', true, [$id, 'title', 'Staff title']);
        $this->raceNames['racehuman'] = db_query('SELECT value,(SELECT active FROM modules WHERE modulename=?) AS active FROM module_settings WHERE modulename=? AND setting=?', true, ['racehuman', 'racehuman', 'villagename'])[0];
        $old = (string)get_module_setting('villagename', 'racehuman');
        self::assertSame('Romar', $old);
        db_query('UPDATE module_settings SET value=? WHERE modulename=? AND setting=?', true, ['Newromar', 'racehuman', 'villagename']);
        $GLOBALS['module_settings'] = [];
        // The module's answer is read once a request: until the villages module asks again the name read is the one it had.
        self::assertSame('Romar', villages_name($id));
        // The settings page runs the changesetting hook, which asks again in the same request, and the row follows.
        villages_dohook_private('changesetting', ['module' => 'racehuman', 'setting' => 'villagename', 'old' => 'Romar', 'new' => 'Newromar']);
        self::assertSame('Newromar', villages_name($id));
        self::assertSame($id, villages_id('Newromar'));
        self::assertSame(0, villages_id('Romar'));
        self::assertSame('Newromar', db_query('SELECT name FROM villages_list WHERE villageid=?', true, [$id])[0]['name']);
        self::assertSame($id, (int)self::raceRows()['racehuman']['villageid'], 'the same row, not a second one');
        self::assertCount(1, db_query('SELECT 1 FROM villages_list WHERE module=?', true, ['racehuman']));
        self::assertSame(['Staff title'], array_column(db_query('SELECT body FROM villages_text WHERE villageid=?', true, [$id]), 'body'), 'what staff set is kept');
        self::assertContains('gypsy.php', array_column(villages_blocks($id), 1));
        // A village a host stored under the new name makes way for the race's.
        $mine = $this->village('Romar');
        db_query('UPDATE module_settings SET value=? WHERE modulename=?  AND setting=?', true, ['Romar', 'racehuman', 'villagename']);
        $this->ask();
        self::assertSame('Romar', db_query('SELECT name FROM villages_list WHERE villageid=?', true, [$id])[0]['name']);
        self::assertSame('Romar (' . $mine . ')', db_query('SELECT name FROM villages_list WHERE villageid=?', true, [$mine])[0]['name']);
    }

    public function testAHostsVillageNamedLikeARaceVillageIsTakenOverAsTheRacesWhenItsRowIsMade(): void
    {
        $mine = $this->village('Qexelcrag', 2, 0);
        villages_put_blocks($mine, [['nav', 'gypsy.php', 0]]);
        $this->ask();
        $row = self::raceRows()['racedwarf'];
        self::assertSame($mine, (int)$row['villageid']);
        self::assertSame('1', (string)$row['active']);
        self::assertSame('2', (string)$row['travel'], 'what the host set is kept');
        self::assertSame(['gypsy.php'], array_column(villages_blocks($mine), 1));
        self::assertCount(1, array_filter(villages_rows(), static fn (array $r): bool => (string)$r['name'] === 'Qexelcrag'));
    }

    public function testTheEditorOffersARaceVillageOnlyWhileItsRaceModuleIsOnAndKeepsItsRowAndSettingsWhileItIsOff(): void
    {
        $this->ask();
        $this->raceNames['racehuman'] = db_query('SELECT value,(SELECT active FROM modules WHERE modulename=?) AS active FROM module_settings WHERE modulename=? AND setting=?', true, ['racehuman', 'racehuman', 'villagename'])[0];
        $id = (int)self::raceRows()['racehuman']['villageid'];
        db_query('UPDATE villages_list SET chat=0,sort=7,travel=3 WHERE villageid=?', true, [$id]);
        db_query('INSERT INTO villages_text (villageid,topic,body) VALUES (?,?,?)', true, [$id, 'title', 'Staff title']);
        villages_put_blocks($id, [['nav', 'gypsy.php', 1]]);
        db_query('UPDATE modules SET active=1 WHERE modulename=?', true, ['racehuman']);
        $this->ask();
        self::assertArrayHasKey($id, villages_editor_rows(), 'with its race module on it is in the editor');
        $snapshot = [db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$id]), villages_texts($id), villages_blocks($id)];
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['racehuman']);
        $this->ask();
        self::assertArrayNotHasKey($id, villages_editor_rows(), 'with it off the village is gone from the editor');
        self::assertArrayHasKey($id, villages_rows(), 'but its row is kept');
        self::assertSame($snapshot, [db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$id]), villages_texts($id), villages_blocks($id)], 'untouched');
        $this->ask();
        self::assertSame($snapshot, [db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$id]), villages_texts($id), villages_blocks($id)], 'and the editor opening does not change it');
        db_query('UPDATE modules SET active=1 WHERE modulename=?', true, ['racehuman']);
        $this->ask();
        self::assertSame($snapshot, [db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$id]), villages_texts($id), villages_blocks($id)], 'on again, the same settings');
        self::assertArrayHasKey($id, villages_editor_rows());
        // The villages module's own villages are always listed.
        $own = $this->village('Quietvale');
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['racehuman']);
        $this->ask();
        self::assertArrayHasKey($own, villages_editor_rows());
    }

    public function testARaceVillagesRoadFollowsItsRoadSettingAndItsNameCannotBeAnotherVillages(): void
    {
        $this->ask();
        $capital = villages_capital_name();
        $id = (int)self::raceRows()['racehuman']['villageid'];
        // 1 is the usual road the race modules always offered: safe to and from the main village, dangerous between two others.
        self::assertSame([0, 0, 1], [villages_danger($capital, 'Romar'), villages_danger('Romar', $capital), villages_danger('Glorfindal', 'Romar')]);
        db_query('UPDATE villages_list SET travel=3 WHERE villageid=?', true, [$id]);
        self::assertSame([0, 0, 0], [villages_danger($capital, 'Romar'), villages_danger('Romar', $capital), villages_danger('Glorfindal', 'Romar')], 'a safe road');
        db_query('UPDATE villages_list SET travel=2 WHERE villageid=?', true, [$id]);
        self::assertSame([1, 0, 1], [villages_danger($capital, 'Romar'), villages_danger('Romar', $capital), villages_danger('Glorfindal', 'Romar')], 'a dangerous road to Romar (the road back to the main village is the main village\'s)');
        // Its name is a race's: no village can be given it, whether or not its race module is on.
        self::assertSame('A module already makes a village by that name.', villages_name_error('Romar'));
        self::assertSame('A module already makes a village by that name.', villages_name_error('qexelcrag'));
        $this->village('Quietvale');
        self::assertSame('Another village has that name.', villages_name_error('Quietvale'), 'unchanged for the other villages');
        self::assertSame('racehuman', villages_row_by_name('Romar')['module']);
        self::assertSame('village-Human', villages_section('Romar'));
    }

    public function testTheDefaultBlocksLeaveOutThePlacesAModuleKeepsOpenAndTheRaceModulesNameTheirs(): void
    {
        self::assertSame(VILLAGES_DEFAULT_BLOCKS, villages_default_blocks_without([]));
        self::assertSame(VILLAGES_DEFAULT_BLOCKS, villages_default_blocks_without(['gypsy.php']), 'a place the defaults do not hide changes nothing');
        self::assertNotContains('stables.php', array_column(villages_default_blocks_without(['stables.php']), 1));
        self::assertCount(count(VILLAGES_DEFAULT_BLOCKS) - 2, villages_default_blocks_without(['stables.php', 'mercenarycamp.php']));
        // The race modules say what they keep open in their own registration (they used to be named in a constant of this module).
        $this->ask();
        $registered = villages_registered();
        self::assertSame([['mercenarycamp.php'], [], ['stables.php'], []], [$registered['racedwarf']['open'], $registered['raceelf']['open'], $registered['racehuman']['open'], $registered['racetroll']['open']]);
    }

    public function testTheModuleListsEveryHookItAnswers(): void
    {
        $source = (string)file_get_contents('modules/villages/dohook.php');
        preg_match_all('/case\s+"([a-z-]+)"\s*:/', $source, $cases);
        $hooks = array_column(db_query("SELECT location FROM module_hooks WHERE modulename='villages'"), 'location');
        foreach ($cases[1] as $case) {
            if (in_array($case, ['villages-count-travels', 'villages-usetravel'], true) || in_array($case, $hooks, true)) continue;
            self::fail('the hook ' . $case . ' is answered but not installed');
        }
        self::assertContains('villages-usetravel', $hooks);
    }

    /**
     * Maintenance task 123 (issue #185): the module has no contents link of its own on the F.A.Q. The `faq-toc` hook, which
     * wrote a link to a page that never opened from there, is no longer registered nor answered, and a game that had it
     * registered (the module at 1.1.0) ends, after the module's upgrade, with the hooks a fresh install makes.
     */
    public function testTheFaqTocHookIsNotRegisteredNorAnsweredAndAnOlderModuleUpgradesToTheFreshInstallsHooks(): void
    {
        $listed = static fn (): array => array_column(db_query("SELECT location FROM module_hooks WHERE modulename='villages' ORDER BY location"), 'location');
        $fresh = $listed();
        self::assertContains('faq-entries', $fresh);
        self::assertNotContains('faq-toc', $fresh, 'a fresh install does not register it');
        // What the module wrote for faq-toc: a link to its page. It writes nothing now, for a signed-in player too.
        $GLOBALS['output'] = '';
        self::assertNotEmpty($GLOBALS['session']['user']['acctid'], 'a signed-in player');
        self::assertSame(['x' => 1], villages_dohook_private('faq-toc', ['x' => 1]));
        self::assertSame('', (string)$GLOBALS['output'], 'no contents link');
        // A game with the module at 1.1.0: its hooks include faq-toc.
        db_query("REPLACE INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES ('villages','faq-toc','villages_dohook','',50)");
        db_query("UPDATE modules SET version='1.1.0' WHERE modulename='villages'");
        self::assertContains('faq-toc', $listed());
        self::assertTrue(resurrection_upgrade_module('villages'));
        self::assertSame($fresh, $listed(), 'the upgrade leaves the hooks a fresh install makes');
        self::assertSame('1.4.0', db_query("SELECT version FROM modules WHERE modulename='villages'")[0]['version']);
        self::assertSame(resurrection_bundled_module_versions()['villages'], villages_getmoduleinfo()['version']);
    }

    /**
     * Maintenance task 125 (issue #189): the module's twelve questions are a page of their own in the F.A.Q., not a part of the
     * shared page. Task 126 (issue #192) gave the Contracts module a page of its own too: no module is left on the shared page.
     */
    public function testTheFaqEntriesHookAsksForAPageOfItsOwnWithItsTitle(): void
    {
        require_once 'lib/faq_entries.php';
        $answer = villages_dohook_private('faq-entries', ['entries' => []]);
        self::assertTrue(resurrection_faq_wants_page($answer));
        self::assertSame('Frequently Asked Questions on Travel and Villages', resurrection_faq_page_title($answer));
        self::assertCount(12, resurrection_faq_clean_entries($answer));
        self::assertSame(villages_faq_entries(), $answer['entries']);
        // Entries a module already had in the list stay in front of its own.
        $answer = villages_dohook_private('faq-entries', ['entries' => [['title' => 'T?', 'text' => 'A.']]]);
        self::assertCount(13, $answer['entries']);
        self::assertSame('T?', $answer['entries'][0]['title']);
        self::assertSame('1.4.0', villages_getmoduleinfo()['version']);
        $contracts = (string)file_get_contents(dirname(__DIR__, 2) . '/modules/contracts/dohook.php');
        self::assertStringContainsString("['page'] = true", $contracts, 'Contracts has a page of its own too (task 126)');
    }
}
