<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * Maintenance task 142 (issue #221): a race module registers its race with the shared race helper (lib/race_helper.php), and
 * the game offers, sets and keeps only the races registered that way. What a spec must hold; a race built only on the helper
 * (the fixture racepixie) getting a race, a village and every hook the bundled races have; a race written the old way, with
 * the race hooks and no spec (racelegacy), not being a race; and the three bundled race modules registering the hooks they
 * always did (Human is the game's own since maintenance task 174, issue #281, and the Villages module registers every race's
 * village and keeps its players at home, which the helper did before). Named to run after FreshInstallTest: it needs the installed database. The race page and the choice, end to end, are
 * tests/tooling/test_race_modules_http.py.
 */
final class RaceHelperTest extends TestCase
{
    private const MODULES = ['racepixie', 'racelegacy'];
    private int $me = 0;
    /** @var array<string,string> */
    private array $active = [];

    public static function setUpBeforeClass(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { return; }
        // The database wrapper installs the application's error handler when it loads, so the libraries load once, here.
        ob_start();
        foreach (['dbwrapper_pdo','constants','datacache','settings','output','modules','translator','sanitize','http','datetime','e_rand','buffs',
                  'tempstat','holiday_texts','debuglog','addnews','arrayutil','pageparts','player_mutation','accounts','race_onboarding'] as $library) require_once 'lib/' . $library . '.php';
        require_once 'lib/installer/bundled_modules.php';
        require_once 'modules/villages.php';
        require_once 'modules/villages/functions.php';
        require_once 'modules/villages/install.php';
        require_once 'modules/villages/editor.php';
        require_once 'modules/villages/dohook.php';
        require_once 'modules/villages/races.php';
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
        $GLOBALS['session']['user']['superuser'] = SU_MANAGE_MODULES;
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack',
                  'blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['output'] = '';
        $GLOBALS['resline'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['companions'] = [];
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $GLOBALS['REQUEST_URI'] = 'village.php';
        $GLOBALS['SCRIPT_NAME'] = 'village.php';
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        unset($GLOBALS['villages_registered'], $GLOBALS['resurrection_race_specs']);
        translator_setup();
        self::assertTrue(is_module_installed('villages'), 'a fresh install installs the villages module');
        foreach (['villages', 'racedwarf', 'raceelf', 'racetroll'] as $module) {
            $rows = db_query('SELECT active FROM modules WHERE modulename=?', true, [$module]);
            if ($rows !== []) $this->active[$module] = (string)$rows[0]['active'];
        }
        self::assertSame('1', $this->activate('villages'));
        // A player with no staff rights: the staff roads are another thing.
        $GLOBALS['session']['user']['superuser'] = 0;
    }

    /** Switches a module on as the module manager does, installing it first if it is not, unless it is on already. */
    private function activate(string $module): string
    {
        $GLOBALS['session']['user']['superuser'] = SU_MANAGE_MODULES;
        try {
            $rows = db_query('SELECT active FROM modules WHERE modulename=?', true, [$module]);
            if ($rows === [] || (int)$rows[0]['active'] !== 1) self::assertTrue(activate_module($module), $module);
        } finally {
            $GLOBALS['session']['user']['superuser'] = 0;
        }
        $this->forget();
        return (string)db_query('SELECT active FROM modules WHERE modulename=?', true, [$module])[0]['active'];
    }

    protected function tearDown(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) return;
        foreach (self::MODULES as $module) {
            if (is_file('modules/' . $module . '.php')) unlink('modules/' . $module . '.php');
            foreach (['module_hooks', 'module_settings', 'module_userprefs', 'modules'] as $table) db_query('DELETE FROM ' . $table . ' WHERE modulename=?', true, [$module]);
        }
        $mine = '(SELECT villageid FROM villages_list WHERE module=?)';
        foreach (['villages_route' => ['fromid', 'toid'], 'villages_block' => ['villageid'], 'villages_text' => ['villageid']] as $table => $columns) {
            foreach ($columns as $column) db_query('DELETE FROM ' . $table . ' WHERE ' . $column . ' IN ' . $mine, true, ['racepixie']);
        }
        db_query('DELETE FROM villages_list WHERE module=?', true, ['racepixie']);
        db_query("DELETE FROM module_userprefs WHERE modulename='villages' AND userid=?", true, [$this->me]);
        db_query("DELETE FROM module_settings WHERE modulename='villages' AND setting LIKE 'newest-%'");
        db_query('UPDATE accounts SET location=?, race=? WHERE acctid=?', true, [villages_capital_name(), RACE_UNKNOWN, $this->me]);
        foreach ($this->active as $module => $active) db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$active, $module]);
        unset($GLOBALS['villages_registered'], $GLOBALS['resurrection_race_specs']);
        $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['module_settings'] = [];
        $GLOBALS['settings'] = null;
        resurrection_invalidate_module_runtime('villages');
    }

    /** Puts a fixture module in modules/ and installs it, switched on, as the module manager does: its row, its default settings and its hooks. */
    private function install(string $module): void
    {
        global $mostrecentmodule;
        copy('tests/fixtures/race-modules/' . $module . '.php', 'modules/' . $module . '.php');
        require_once 'modules/' . $module . '.php';
        $info = ($module . '_getmoduleinfo')();
        db_query('DELETE FROM modules WHERE modulename=?', true, [$module]);
        db_query('INSERT INTO modules (modulename,formalname,moduleauthor,active,filename,installdate,installedby,category,infokeys,version,download,description,filemoddate)'
            . ' VALUES (?,?,?,1,?,NOW(),?,?,?,?,?,?,NOW())', true,
            [$module, $info['name'], $info['author'], $module . '.php', 'Test', $info['category'], '|' . implode('|', array_keys($info)) . '|', $info['version'], '', '']);
        resurrection_seed_module_settings($module, $info);
        $mostrecentmodule = $module;
        self::assertNotFalse(($module . '_install')());
        $this->forget();
    }

    /** What a new request starts with: the hook lists, the module settings, the specs and what the villages module learned from its modules. */
    private function forget(): void
    {
        $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['module_settings'] = [];
        unset($GLOBALS['villages_registered'], $GLOBALS['resurrection_race_specs']);
    }

    /** @return list<string> the hooks a module has stored, sorted */
    private function hooks(string $module): array
    {
        $hooks = array_column(db_query('SELECT location FROM module_hooks WHERE modulename=?', true, [$module]), 'location');
        sort($hooks);
        return $hooks;
    }

    private function asPlayer(string $race, int $age = 0, int $dragonkills = 0): void
    {
        $GLOBALS['session']['user']['race'] = $race;
        $GLOBALS['session']['user']['age'] = $age;
        $GLOBALS['session']['user']['dragonkills'] = $dragonkills;
        $GLOBALS['session']['user']['location'] = villages_capital_name();
    }

    public function testASpecNeedsAValidNameAndEveryKeyItGivesMustBeWhatTheHelperReads(): void
    {
        self::assertSame('', resurrection_race_spec_error(['name' => 'Pixie']));
        self::assertSame('', resurrection_race_spec_error(['name' => 'Pixie', 'village' => ['label' => 'Village', 'default' => 'Pixiehollow'], 'relocate' => ['mounts']]));
        $village = ['label' => 'Village', 'default' => 'Pixiehollow'];
        $invalid = [
            'not a list' => 'Pixie',
            'no name' => [],
            'an empty name' => ['name' => ''],
            'the no-race name' => ['name' => '0'],
            'the placeholder name' => ['name' => RACE_UNKNOWN],
            'a long name' => ['name' => str_repeat('x', 26)],
            'a control character' => ['name' => "Pi\nxie"],
            'a space around the name' => ['name' => ' Pixie'],
            'info that is not a list' => ['name' => 'Pixie', 'info' => 'Race - Pixie'],
            'a village with no default' => ['name' => 'Pixie', 'village' => ['label' => 'Village']],
            'a registration without a village' => ['name' => 'Pixie', 'register' => ['texts' => []]],
            'village texts without a village' => ['name' => 'Pixie', 'villagetext' => []],
            'places to move without a village' => ['name' => 'Pixie', 'relocate' => ['mounts']],
            'a village name asked of a race with no village' => ['name' => 'Pixie', 'choose' => 'In %s'],
            'chosen texts that are not texts' => ['name' => 'Pixie', 'chosen' => ['one', 2]],
            'a mine chance over 100' => ['name' => 'Pixie', 'minedeath' => ['label' => 'Mine', 'chance' => 101]],
            'a buff of no stat' => ['name' => 'Pixie', 'buff' => ['name' => 'Buff', 'stat' => 'luck']],
            'turns out of range' => ['name' => 'Pixie', 'turns' => ['label' => 'Turns', 'default' => 4, 'setrace' => 'a', 'newday' => 'b', 'tag' => 't']],
            'a buff and turns both' => ['name' => 'Pixie', 'buff' => ['name' => 'Buff', 'stat' => 'attack'],
                'turns' => ['label' => 'Turns', 'default' => 2, 'setrace' => 'a', 'newday' => 'b', 'tag' => 't']],
            'a gold factor of 0' => ['name' => 'Pixie', 'gold' => 0],
            'a place the helper does not move' => ['name' => 'Pixie', 'village' => $village, 'relocate' => ['accounts']],
            'a newest text of one kind' => ['name' => 'Pixie', 'village' => $village, 'villagetext' => ['newest' => ['self' => 'You']]],
            'a bad extra key' => ['name' => 'Pixie', 'village' => $village, 'villagetext' => ['extras' => ['Bad Key' => 'text']]],
            'a hook that is not a name' => ['name' => 'Pixie', 'hooks' => ['village hook']],
        ];
        foreach ($invalid as $why => $spec) self::assertNotSame('', resurrection_race_spec_error($spec), $why);
    }

    public function testARaceBuiltOnTheHelperHasTheHooksTheSettingsAndTheVillageOfABundledRace(): void
    {
        $this->install('racepixie');
        $info = racepixie_getmoduleinfo();
        self::assertSame(['Race - Pixie (helper test)', '1.0', 'Synthetic', 'Races'], [$info['name'], $info['version'], $info['author'], $info['category']]);
        self::assertSame(['Pixie Race Settings,title', 'villagename' => 'Name for the pixie village|Pixiehollow',
            'minedeathchance' => 'Chance for Pixies to die in the mine,range,0,100,1|30'], $info['settings']);
        // The village's own hooks (villagetext, villages-register) are the Villages module's, which reads the spec.
        self::assertSame(['adjuststats', 'changesetting', 'chooserace', 'newday', 'pvpadjust', 'raceminedeath', 'racenames', 'setrace'],
            $this->hooks('racepixie'));
        // Offered, known and chosen: the game's own race list.
        self::assertSame('racepixie', resurrection_race_choices()['Pixie'] ?? null);
        self::assertTrue(resurrection_race_known('Pixie'));
        self::assertSame(['Pixie'], resurrection_race_names('racepixie'));
        self::assertSame(['Pixie' => 'Pixie'], modulehook('racenames', [], false, 'racepixie'));
        self::assertTrue(resurrection_race_offered('racepixie', 'Pixie'));
        $this->asPlayer('Pixie');
        self::assertFalse(resurrection_race_missing());
        modulehook('chooserace', [], false, 'racepixie');
        self::assertStringContainsString('In the glades of Pixiehollow the', $GLOBALS['output']);
        self::assertStringContainsString('name="setrace" value="Pixie"', $GLOBALS['output']);
    }

    public function testTheHelperRegistersTheRacesVillageAndPutsItsPlayersThere(): void
    {
        $this->install('racepixie');
        $registered = villages_registered();
        self::assertSame(['Pixiehollow', 'village-Pixie', []], [$registered['racepixie']['name'], $registered['racepixie']['section'], $registered['racepixie']['open']]);
        self::assertSame('The Court of Pixiehollow', sprintf($registered['racepixie']['texts']['title'][0], ...array_slice($registered['racepixie']['texts']['title'], 1)));
        self::assertSame('Pixiehollow', villages_name((int)$registered['racepixie']['villageid']));
        self::assertSame('village-Pixie', villages_places()['Pixiehollow'] ?? null, 'the village is a place');
        // Choosing the race (a new character): the village's newest player, the home village and the place.
        $this->asPlayer('Pixie');
        modulehook('setrace', [], false, 'racepixie');
        self::assertStringContainsString('As a pixie, you flit past blows', $GLOBALS['output']);
        // The race's story does not touch the village; the game's `race-chosen` hook, which the Villages module answers, does.
        self::assertSame(villages_capital_name(), $GLOBALS['session']['user']['location']);
        modulehook('race-chosen', ['race' => 'Pixie'], false, 'villages');
        self::assertSame('Pixiehollow', $GLOBALS['session']['user']['location']);
        self::assertSame('Pixiehollow', get_module_pref('homecity', 'villages'));
        self::assertEquals($this->me, get_module_setting('newest-Pixiehollow', 'villages'));
        // The village's page: the newest player's text, under the module's schema, and nothing for a visitor elsewhere.
        $args = modulehook('villagetext', ['schemas' => []], false, 'villages');
        self::assertSame(['`n`2You hover, wide-eyed, above the nearest toadstool.', 'module-racepixie', (string)$this->me], [$args['newest'], $args['schemas']['newest'], (string)$args['newestid']]);
        $GLOBALS['session']['user']['location'] = villages_capital_name();
        self::assertArrayNotHasKey('newest', modulehook('villagetext', ['schemas' => []], false, 'villages'));
        // The village renamed: the players in it, and the home village, follow.
        $GLOBALS['session']['user']['location'] = 'Pixiehollow';
        db_query('UPDATE accounts SET location=? WHERE acctid=?', true, ['Pixiehollow', $this->me]);
        // The setting page stores the name first, then runs the hook.
        set_module_setting('villagename', 'Moonglade', 'racepixie');
        $this->forget();
        modulehook('changesetting', ['setting' => 'villagename', 'module' => 'racepixie', 'old' => 'Pixiehollow', 'new' => 'Moonglade'], false, 'racepixie');
        // The homes follow by the villages module's own answer to the same hook (the helper moves what is the race's: players, mounts, companions).
        modulehook('changesetting', ['setting' => 'villagename', 'module' => 'racepixie', 'old' => 'Pixiehollow', 'new' => 'Moonglade'], false, 'villages');
        self::assertSame('Moonglade', $GLOBALS['session']['user']['location']);
        self::assertSame('Moonglade', db_query('SELECT location FROM accounts WHERE acctid=?', true, [$this->me])[0]['location']);
        self::assertSame('Moonglade', db_query("SELECT value FROM module_userprefs WHERE modulename='villages' AND setting='homecity' AND userid=?", true, [$this->me])[0]['value']);
        // Another module's rename is none of its business.
        modulehook('changesetting', ['setting' => 'villagename', 'module' => 'racedwarf', 'old' => 'Moonglade', 'new' => 'Elsewhere'], false, 'racepixie');
        self::assertSame('Moonglade', $GLOBALS['session']['user']['location']);
    }

    public function testTheHelperSetsTheRacesVillageAsHomeOnlyWhereThePlayerHasNoHomeStored(): void
    {
        // Maintenance task 147 (issue #210): a player of the race may choose another village as home, and the race's checks on
        // every new day, village page and forest fight no longer undo it. Until then a home that was not the race's village was
        // put back each time.
        $this->install('racepixie');
        $this->asPlayer('Pixie');
        $GLOBALS['module_prefs'] = [];
        self::assertSame('', (string)get_module_pref('homecity', 'villages'));
        // Since maintenance task 174 the Villages module does this for every race (villages_race_checkcity()), and not the race helper.
        villages_race_checkcity();
        self::assertSame('Pixiehollow', get_module_pref('homecity', 'villages'), 'no home stored: the race\'s village');
        set_module_pref('homecity', villages_capital_name(), 'villages');
        villages_race_checkcity();
        self::assertSame(villages_capital_name(), get_module_pref('homecity', 'villages'), 'a home the player chose stays');
        modulehook('newday', ['turnstoday' => ''], false, 'villages');
        modulehook('villagetext', ['schemas' => []], false, 'villages');
        self::assertSame(villages_capital_name(), get_module_pref('homecity', 'villages'), 'through a new day and a village page too');
        // A player of a race with no village is none of its business.
        $this->asPlayer('Gnome');
        set_module_pref('homecity', '', 'villages');
        villages_race_checkcity();
        self::assertSame('', (string)get_module_pref('homecity', 'villages'));
    }

    public function testARaceVillageStaysForItsOwnRaceWhenTheDragonIsSlainAndTheRaceChanges(): void
    {
        // Maintenance task 147 (issue #210): after a dragon kill the player picks a race again. A home in the old race's village
        // moves to the new race's village, and a home the player chose (the main village or a village staff added) stays.
        foreach (['racedwarf', 'raceelf'] as $module) {
            self::assertSame('1', $this->activate($module));
            injectmodule($module);
        }
        $this->forget();
        $dwarf = (string)get_module_setting('villagename', 'racedwarf');
        $elf = (string)get_module_setting('villagename', 'raceelf');
        self::assertNotNull(villages_registered(true)['racedwarf'] ?? null);
        self::assertNotNull(villages_registered()['raceelf'] ?? null);
        $GLOBALS['module_prefs'] = [];

        $this->asPlayer('Dwarf');
        set_module_pref('homecity', $dwarf, 'villages');
        $this->asPlayer('Elf', 0, 1);
        modulehook('setrace', [], false, 'raceelf');
        modulehook('race-chosen', ['race' => 'Elf'], false, 'villages');
        self::assertSame($elf, get_module_pref('homecity', 'villages'), 'a Dwarf who becomes an Elf has the Elf village as home');
        // The same for the race's own checks.
        set_module_pref('homecity', $dwarf, 'villages');
        villages_race_checkcity();
        self::assertSame($elf, get_module_pref('homecity', 'villages'));
        // The race's own village is already home and is left as it is.
        modulehook('setrace', [], false, 'raceelf');
        modulehook('race-chosen', ['race' => 'Elf'], false, 'villages');
        self::assertSame($elf, get_module_pref('homecity', 'villages'));

        // A home the player chose stays through a change of race: the main village, and a village staff added.
        $capital = villages_capital_name();
        db_query('INSERT INTO villages_list (name,capital,active,author,chat,travel,sort,settle) VALUES (?,0,1,?,1,1,50,1)', true, ['Hostvale', 'Test']);
        $this->forget();
        $GLOBALS['module_prefs'] = [];
        try {
            foreach ([$capital, 'Hostvale'] as $chosen) {
                $this->asPlayer('Elf', 0, 2);
                set_module_pref('homecity', $chosen, 'villages');
                modulehook('setrace', [], false, 'raceelf');
                modulehook('race-chosen', ['race' => 'Elf'], false, 'villages');
                self::assertSame($chosen, get_module_pref('homecity', 'villages'), $chosen . ' stays home through a new race');
                villages_race_checkcity();
                self::assertSame($chosen, get_module_pref('homecity', 'villages'), $chosen . ' stays home through the race\'s checks');
            }
        } finally {
            db_query('DELETE FROM villages_list WHERE name=?', true, ['Hostvale']);
        }
    }

    public function testTheHelperGivesTheRaceItsBuffItsFightGainsAndItsMineChance(): void
    {
        $this->install('racepixie');
        $this->asPlayer('Pixie');
        $GLOBALS['session']['user']['level'] = 10;
        $GLOBALS['session']['user']['defense'] = 10;
        modulehook('newday', ['turnstoday' => ''], false, 'racepixie');
        $buff = $GLOBALS['session']['bufflist']['racialbenefit'];
        self::assertSame(['`@Pixie Quickness`0', 1.3, 1, 1, -1, 'module-racepixie'],
            [$buff['name'], $buff['defmod'], $buff['allowinpvp'], $buff['allowintrain'], $buff['rounds'], $buff['schema']]);
        self::assertSame(13.0, modulehook('pvpadjust', ['race' => 'Pixie', 'creaturelevel' => 10, 'creaturedefense' => 10], false, 'racepixie')['creaturedefense']);
        self::assertSame(13.0, modulehook('adjuststats', ['race' => 'Pixie', 'level' => 10, 'defense' => 10], false, 'racepixie')['defense']);
        self::assertSame(10, modulehook('adjuststats', ['race' => 'Elf', 'level' => 10, 'defense' => 10], false, 'racepixie')['defense'], 'another race is left as it is');
        $mine = modulehook('raceminedeath', [], false, 'racepixie');
        self::assertSame(['30', 'A pixie slips between the falling stones.`n', 'module-racepixie'], [(string)$mine['chance'], $mine['racesave'], $mine['schema']]);
        $this->asPlayer('Elf');
        self::assertSame([], modulehook('raceminedeath', [], false, 'racepixie'), 'another race is left as it is');
    }

    public function testTheHelpersUninstallGivesTheVillageBackAndLeavesTheRaceForTheNewDayToAskAbout(): void
    {
        $this->install('racepixie');
        $this->asPlayer('Pixie');
        $GLOBALS['session']['user']['location'] = 'Pixiehollow';
        db_query('UPDATE accounts SET race=?, location=? WHERE acctid=?', true, ['Pixie', 'Pixiehollow', $this->me]);
        self::assertTrue(racepixie_uninstall());
        // The players keep the race (maintenance task 174): their next new day says the race is no longer in this land.
        self::assertSame(['Pixie', villages_capital_name()], [$GLOBALS['session']['user']['race'], $GLOBALS['session']['user']['location']]);
        $row = db_query('SELECT race,location FROM accounts WHERE acctid=?', true, [$this->me])[0];
        self::assertSame(['Pixie', villages_capital_name()], [$row['race'], $row['location']]);
        // The module manager then deletes the module's rows, and no module offers the race.
        foreach (['module_hooks', 'module_settings', 'modules'] as $table) db_query('DELETE FROM ' . $table . ' WHERE modulename=?', true, ['racepixie']);
        $this->forget();
        self::assertTrue(resurrection_race_missing(), 'the player is asked again, because no module offers the race now');
    }

    public function testARaceWrittenTheOldWayWithTheRaceHooksAndNoSpecIsNotARaceTheGameOffersOrKnows(): void
    {
        $this->install('racelegacy');
        // Its hooks answer as they always did...
        self::assertSame(['Legacy' => 'Legacy'], modulehook('racenames', [], false, 'racelegacy'));
        self::assertContains('chooserace', $this->hooks('racelegacy'));
        // ...and the game does not take them for a race.
        self::assertNull(resurrection_race_spec('racelegacy'));
        self::assertSame([], resurrection_race_names('racelegacy'));
        self::assertArrayNotHasKey('Legacy', resurrection_race_choices());
        self::assertFalse(resurrection_race_known('Legacy'));
        $this->asPlayer('Legacy');
        self::assertTrue(resurrection_race_missing(), 'a player who holds it is asked to choose again');
        // A race that has the spec is still offered beside the bundled four (Human is the game's own).
        foreach (['racedwarf', 'raceelf', 'racetroll'] as $bundled) $this->activate($bundled);
        $this->install('racepixie');
        $choices = resurrection_race_choices();
        self::assertSame('racepixie', $choices['Pixie']);
        self::assertArrayNotHasKey('Legacy', $choices);
        self::assertSame(['Dwarf', 'Elf', 'Human', 'Troll'], array_values(array_intersect(['Dwarf', 'Elf', 'Human', 'Troll'], array_keys($choices))), 'the bundled races stay');
    }

    public function testTheNameOfTheGamesOwnRaceIsNotOfferedAndAnotherModulesCanTakeAModulesName(): void
    {
        $this->install('racepixie');
        $GLOBALS['resurrection_race_specs']['racepixie'] = ['name' => 'Human', 'info' => ['name' => 'x', 'version' => '1']];
        self::assertSame([], resurrection_race_names('racepixie'), 'Human is the game\'s own, whatever a module says');
        // The Elf, the Dwarf and the Troll are modules like any other since maintenance task 174: the first module by name keeps a name.
        $GLOBALS['resurrection_race_specs']['racepixie'] = ['name' => 'Elf', 'info' => ['name' => 'x', 'version' => '1']];
        self::assertSame(['Elf'], resurrection_race_names('racepixie'));
        unset($GLOBALS['resurrection_race_specs']);
        self::assertSame(['Pixie'], resurrection_race_names('racepixie'));
    }

    public function testTheThreeBundledRaceModulesRegisterTheHooksTheyAlwaysDidAndTheirSpecsNameTheirRaces(): void
    {
        $expected = [
            'racedwarf' => ['Dwarf', ['changesetting', 'chooserace', 'creatureencounter', 'drinks-check', 'drinks-text', 'mercenarycamptext', 'raceminedeath', 'racenames',
                'setrace', 'village']],
            'raceelf' => ['Elf', ['adjuststats', 'changesetting', 'chooserace', 'newday', 'pvpadjust', 'raceminedeath', 'racenames', 'setrace', 'weaponstext']],
            'racetroll' => ['Troll', ['adjuststats', 'changesetting', 'chooserace', 'newday', 'pvpadjust', 'raceminedeath', 'racenames', 'setrace']],
        ];
        foreach ($expected as $module => [$race, $hooks]) {
            self::assertSame('1', $this->activate($module));
            injectmodule($module);
            self::assertSame($race, resurrection_race_spec($module)['name'] ?? null, $module);
            self::assertSame($hooks, $this->hooks($module), $module);
            self::assertSame($module, resurrection_race_choices()[$race] ?? null, $module);
            self::assertSame('Race - ' . $race, ($module . '_getmoduleinfo')()['name'], $module);
        }
        // Every race's settings are the ones the game, the mine and the editor read.
        foreach (['racedwarf' => ['5', 'Qexelcrag'], 'raceelf' => ['90', 'Glorfindal'], 'racetroll' => ['90', 'Glukmoore']] as $module => [$chance, $village]) {
            $settings = ($module . '_getmoduleinfo')()['settings'];
            self::assertStringEndsWith('|' . $chance, $settings['minedeathchance'], $module);
            self::assertStringEndsWith('|' . $village, $settings['villagename'], $module);
        }
        self::assertSame('Is this drink served in the dwarven inn?,bool|0', racedwarf_getmoduleinfo()['prefs-drinks']['servedkeg']);
    }

    public function testTheElfCalendarTextIsInTheModulesOwnSchema(): void
    {
        // Until maintenance task 142 the Elf's calendar text was written modules-raceelf, a schema nothing else uses.
        self::assertStringNotContainsString('modules-raceelf', (string)file_get_contents('modules/raceelf.php'));
        require_once 'modules/raceelf.php';
        self::assertStringContainsString('Another fairy whispers in your ear', raceelf_race()['villagetext']['calendar']);
    }

    // The human village is the Villages module's own (maintenance task 174, issue #281): Human is the game's race and has no module.

    public function testTheHumanVillageIsTheVillagesModulesOwnAndItsStablesAreBertolds(): void
    {
        $registered = villages_registered();
        self::assertSame(['Romar', 'village-Human', ['stables.php'], RESURRECTION_HUMAN_SCHEMA], [$registered['villages']['name'], $registered['villages']['section'], $registered['villages']['open'], $registered['villages']['schema']]);
        self::assertSame([['name' => 'Romar', 'module' => 'villages']], db_query("SELECT name,module FROM villages_list WHERE module='villages'"));
        self::assertSame('village-Human', villages_places()['Romar']);
        // Bertold keeps the stables in Romar and nowhere else, and the text is the module's own words in the race's namespace.
        $GLOBALS['session']['user']['location'] = 'Romar';
        $args = modulehook('stabletext', ['schemas' => []], false, 'villages');
        self::assertSame("Bertold's Bestiary", $args['title']);
        self::assertSame(RESURRECTION_HUMAN_SCHEMA, $args['schemas']['title']);
        self::assertStringContainsString('Bertold', $args['nosuchbeast']);
        $GLOBALS['session']['user']['location'] = villages_capital_name();
        self::assertArrayNotHasKey('title', modulehook('stabletext', ['schemas' => []], false, 'villages'));
        // Renamed by staff, the stables move with the village.
        set_module_setting('villagename', 'Tarnholm', 'villages');
        $this->forget();
        $GLOBALS['session']['user']['location'] = 'Tarnholm';
        self::assertSame("Bertold's Bestiary", modulehook('stabletext', ['schemas' => []], false, 'villages')['title']);
        set_module_setting('villagename', 'Romar', 'villages');
        $this->forget();
    }

    public function testAHumanWhoHasJustBecomeOneIsTheNewestWandererAndBeginsInRomar(): void
    {
        $this->asPlayer('Human');
        set_module_pref('homecity', '', 'villages');
        // The race page has run the story (nothing of the village) and then asks the hook the villages module answers.
        modulehook('race-chosen', ['race' => 'Human']);
        self::assertSame('Romar', $GLOBALS['session']['user']['location']);
        self::assertSame('Romar', get_module_pref('homecity', 'villages'));
        self::assertSame((string)$this->me, (string)get_module_setting('newest-Romar', 'villages'));
        // A character of another age is not put anywhere, and a home already chosen stays.
        $this->asPlayer('Human', 3, 1);
        set_module_pref('homecity', villages_capital_name(), 'villages');
        modulehook('race-chosen', ['race' => 'Human']);
        self::assertSame(villages_capital_name(), $GLOBALS['session']['user']['location']);
        self::assertSame(villages_capital_name(), get_module_pref('homecity', 'villages'));
        // Romar's page: the newest wanderer and the stables' name, in the race's namespace.
        $GLOBALS['session']['user']['location'] = 'Romar';
        $text = modulehook('villagetext', ['schemas' => []], false, 'villages');
        self::assertSame(RESURRECTION_HUMAN_SCHEMA, $text['schemas']['newest']);
        self::assertSame("Bertold's Bestiary", $text['stablename']);
        self::assertSame($this->me, (int)$text['newestid']);
        // Nothing of it happens for a race that has no village.
        $this->asPlayer('Gnome');
        modulehook('race-chosen', ['race' => 'Gnome']);
        self::assertSame(villages_capital_name(), $GLOBALS['session']['user']['location']);
    }

    public function testWithTheVillagesModuleOffTheRaceHooksDoNothingForHuman(): void
    {
        db_query("UPDATE modules SET active=0 WHERE modulename='villages'");
        $this->forget();
        $this->asPlayer('Human');
        modulehook('race-chosen', ['race' => 'Human']);
        self::assertSame(villages_capital_name(), $GLOBALS['session']['user']['location'], 'no module, no village to begin in');
        self::assertSame('Romar', resurrection_human_village(), 'and the race page still says where the city is');
        self::assertArrayNotHasKey('title', modulehook('stabletext', ['schemas' => []]));
    }
}
