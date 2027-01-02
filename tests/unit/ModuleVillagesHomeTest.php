<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * Maintenance task 147 (issue #210): a player chooses a home village. The rule for who may choose which village, what a
 * change costs (free once per dragon kill, then gold and gems), what the server checks again when the change is made,
 * the link in the village, and what becomes of a home whose village is switched off or deleted. Named to run after
 * FreshInstallTest: it needs the installed database.
 */
final class ModuleVillagesHomeTest extends TestCase
{
    private int $me = 0;
    /** @var array<string,string> */
    private array $active = [];
    /** @var array<string,?string> */
    private array $settings = [];
    /** @var array<string, mixed> the test account's row as the install made it, put back after a test */
    private array $account = [];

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
        $this->account = ['gold' => $user['gold'], 'gems' => $user['gems'], 'dragonkills' => $user['dragonkills'], 'race' => $user['race'], 'location' => $user['location']];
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
        foreach (['racedwarf', 'raceelf', 'racetroll'] as $race) {
            self::assertTrue(is_module_installed($race), $race);
            $this->active[$race] = (string)db_query('SELECT active FROM modules WHERE modulename=?', true, [$race])[0]['active'];
            db_query('UPDATE modules SET active=1 WHERE modulename=?', true, [$race]);
        }
        $this->ask();
        $this->player();
    }

    protected function tearDown(): void
    {
        db_query('UPDATE accounts SET gold=?,gems=?,dragonkills=?,race=?,location=? WHERE acctid=?', true,
            [$this->account['gold'], $this->account['gems'], $this->account['dragonkills'], $this->account['race'], $this->account['location'], $this->me]);
        foreach ($this->settings as $name => $value) {
            db_query('DELETE FROM module_settings WHERE modulename=? AND setting=?', true, ['villages', $name]);
            if ($value !== null) db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, ['villages', $name, $value]);
        }
        $this->settings = [];
        db_query("DELETE FROM module_userprefs WHERE modulename='villages' AND userid=?", true, [$this->me]);
        db_query('DELETE FROM villages_block WHERE villageid IN (SELECT villageid FROM villages_list WHERE capital=0 AND module IS NULL)');
        db_query('DELETE FROM villages_text WHERE villageid IN (SELECT villageid FROM villages_list WHERE capital=0 AND module IS NULL)');
        db_query('DELETE FROM villages_route WHERE fromid IN (SELECT villageid FROM villages_list WHERE capital=0 AND module IS NULL) OR toid IN (SELECT villageid FROM villages_list WHERE capital=0 AND module IS NULL)');
        db_query('DELETE FROM villages_list WHERE capital=0 AND module IS NULL');
        db_query('UPDATE villages_list SET settle=0');
        foreach ($this->active as $module => $active) db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$active, $module]);
        $GLOBALS['module_settings'] = [];
        unset($GLOBALS['villages_registered']);
        $GLOBALS['settings'] = null;
        resurrection_invalidate_module_runtime('villages');
    }

    /** The villages module asks its modules again, as the next request would. */
    private function ask(): void
    {
        $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['module_settings'] = [];
        villages_registered(true);
    }

    /** The test player: where they stand, what they carry and what they are, in the database and in the session. */
    private function player(int $gold = 5000, int $gems = 5, int $dragonkills = 0, string $race = 'Human', ?string $location = null): void
    {
        db_query('UPDATE accounts SET gold=?,gems=?,dragonkills=?,race=?,location=?,alive=1,badguy=?,specialinc=? WHERE acctid=?', true,
            [$gold, $gems, $dragonkills, $race, $location ?? villages_capital_name(), '', '', $this->me]);
        $user = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$this->me])[0];
        $GLOBALS['baseaccount'] = $user;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'bufflist' => [], 'allowednavs' => [], 'debug' => ''];
        $GLOBALS['session']['user']['loggedin'] = true;
        $GLOBALS['session']['user']['prefs'] = [];
        $GLOBALS['module_prefs'] = [];
        db_query("DELETE FROM module_userprefs WHERE modulename='villages' AND userid=?", true, [$this->me]);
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

    /** A village staff added, with the settling switch as given. */
    private function village(string $name, int $settle = 1, int $active = 1): int
    {
        db_query('INSERT INTO villages_list (name,capital,active,author,chat,travel,sort,settle) VALUES (?,0,?,?,1,1,0,?)', true, [$name, $active, '', $settle]);
        return (int)db_insert_id();
    }

    /** @return array<string, mixed> */
    private function row(string $name): array
    {
        $row = villages_row_by_name($name);
        self::assertNotNull($row, $name);
        return $row;
    }

    private function mayChoose(string $village, string $race = 'Human', ?string $home = null): bool
    {
        return villages_may_settle($this->row($village), $race, $home ?? villages_home());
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

    public function testTheInstallHoldsTheSettleColumnOffAndTheModuleHasItsSettingsAndItsPref(): void
    {
        $columns = db_query('SHOW COLUMNS FROM villages_list');
        $settle = array_values(array_filter($columns, static fn (array $column): bool => $column['Field'] === 'settle'))[0] ?? null;
        self::assertNotNull($settle, 'the village list has a settle column');
        // MySQL 8 reports an integer type without its display width (tinyint unsigned), MariaDB with it (tinyint(1) unsigned).
        $type = (string)preg_replace('/\(\d+\)/', '', strtolower((string)$settle['Type']));
        self::assertSame(['tinyint unsigned', 'NO', '0'], [$type, $settle['Null'], $settle['Default']]);
        self::assertSame('module', $columns[array_search('settle', array_column($columns, 'Field'), true) - 1]['Field'], 'right after the module column');
        self::assertSame([], db_query('SELECT villageid FROM villages_list WHERE settle<>0'), 'no village allows settling on a fresh install');
        self::assertSame(['1000', '1'], [(string)get_module_setting('settlegold', 'villages'), (string)get_module_setting('settlegems', 'villages')]);
        self::assertSame(-1, villages_last_free_move(), 'a player who never changed their home has no free change recorded');
    }

    public function testTheTablesUpgradeAddsTheColumnOnceAndAReRunChangesNothing(): void
    {
        db_query('ALTER TABLE villages_list DROP COLUMN settle');
        try {
            self::assertNotContains('settle', array_column(db_query('SHOW COLUMNS FROM villages_list'), 'Field'));
            villages_upgrade_tables();
            $made = db_query('SHOW COLUMNS FROM villages_list');
            villages_upgrade_tables();
            self::assertSame($made, db_query('SHOW COLUMNS FROM villages_list'));
        } finally {
            villages_upgrade_tables();
        }
        self::assertSame(['module', 'settle'], array_slice(array_column($made, 'Field'), -2), 'the same order as the fresh definition');
        self::assertStringContainsString('settle tinyint(1) unsigned NOT NULL default', implode(' ', villages_table_definitions()));
    }

    public function testTheMainVillageCanAlwaysBeChosenExceptByThoseWhoCallItHome(): void
    {
        $capital = villages_capital_name();
        $host = $this->village('Hostvale');
        self::assertGreaterThan(0, $host);
        self::assertTrue($this->mayChoose($capital, 'Human', 'Hostvale'));
        self::assertTrue($this->mayChoose($capital, '', 'Hostvale'), 'whatever the race');
        self::assertFalse($this->mayChoose($capital, 'Human', $capital), 'not the village that already is home');
    }

    public function testAHostVillageCanBeChosenOnlyWhileItIsOnAndStaffAllowSettlingThere(): void
    {
        $capital = villages_capital_name();
        $id = $this->village('Hostvale', 1, 1);
        self::assertTrue($this->mayChoose('Hostvale'));
        db_query('UPDATE villages_list SET settle=0 WHERE villageid=?', true, [$id]);
        self::assertFalse($this->mayChoose('Hostvale'), 'settling not allowed');
        db_query('UPDATE villages_list SET settle=1,active=0 WHERE villageid=?', true, [$id]);
        self::assertFalse($this->mayChoose('Hostvale'), 'a village that is off is no home');
        db_query('UPDATE villages_list SET active=1 WHERE villageid=?', true, [$id]);
        self::assertTrue($this->mayChoose('Hostvale'));
        self::assertFalse($this->mayChoose('Hostvale', 'Human', 'Hostvale'), 'not the village that already is home');
        self::assertTrue($this->mayChoose('Hostvale', 'Human', $capital));
    }

    public function testARaceVillageCanBeChosenOnlyByAPlayerOfThatRaceWhileItsModuleIsOn(): void
    {
        $capital = villages_capital_name();
        $romar = $this->row('Romar');
        // Human is the game's own race: its village is the villages module's (maintenance task 174, issue #281).
        self::assertSame('villages', $romar['module']);
        self::assertTrue(villages_may_settle($romar, 'Human', $capital), 'a human may choose the human village');
        foreach (['Dwarf', 'Elf', 'Troll', '', 'Nonsuch'] as $race) {
            self::assertFalse(villages_may_settle($romar, $race, $capital), 'a ' . ($race === '' ? 'raceless player' : $race) . ' may not');
        }
        self::assertTrue(villages_may_settle($this->row('Qexelcrag'), 'Dwarf', $capital));
        self::assertFalse(villages_may_settle($romar, 'Human', 'Romar'), 'not the village that already is home');
        // Staff cannot open a race village to others: the switch is for the villages staff added only.
        db_query('UPDATE villages_list SET settle=1 WHERE module=?', true, ['villages']);
        self::assertFalse(villages_may_settle($this->row('Romar'), 'Dwarf', $capital), 'the settle switch does not open a race village');
        // With its race module off the village is no place and nobody may choose it.
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['racedwarf']);
        $this->ask();
        self::assertFalse(villages_may_settle($this->row('Qexelcrag'), 'Dwarf', $capital));
    }

    public function testTheFirstChangeAfterEachDragonKillIsFreeAndAnyOtherCostsGoldAndGems(): void
    {
        self::assertSame(['usesfree' => true, 'free' => true, 'gold' => 0, 'gems' => 0, 'pricegold' => 1000, 'pricegems' => 1], villages_settle_cost(0, -1), 'a first change, before any kill');
        self::assertSame(['usesfree' => false, 'free' => false, 'gold' => 1000, 'gems' => 1, 'pricegold' => 1000, 'pricegems' => 1], villages_settle_cost(0, 0), 'used this kill');
        self::assertTrue(villages_settle_cost(1, 0)['usesfree'], 'a dragon kill later it is free again');
        self::assertFalse(villages_settle_cost(1, 1)['usesfree']);
        self::assertTrue(villages_settle_cost(7, 3)['usesfree']);
        $this->setting('settlegold', '250');
        $this->setting('settlegems', '0');
        self::assertSame([250, 0, false], [villages_settle_cost(2, 2)['gold'], villages_settle_cost(2, 2)['gems'], villages_settle_cost(2, 2)['free']], 'the host sets the price');
        $this->setting('settlegold', '0');
        self::assertTrue(villages_settle_cost(2, 2)['free'], 'a price of nothing is free');
        $this->setting('settlegold', '-40');
        $this->setting('settlegems', '-1');
        self::assertSame([0, 0], [villages_settle_cost(2, 2)['gold'], villages_settle_cost(2, 2)['gems']], 'never a negative price');
        self::assertSame('1,000 gold', villages_settle_price_text(1000, 0));
        self::assertSame('1 gem', villages_settle_price_text(0, 1));
        self::assertSame('250 gold and 2 gems', villages_settle_price_text(250, 2));
        self::assertSame('nothing', villages_settle_price_text(0, 0));
    }

    public function testChoosingAHomeUsesTheFreeChangeThenPaysThenRefusesWhoCannotPay(): void
    {
        $capital = villages_capital_name();
        $this->village('Hostvale');
        $this->village('Oakmere');
        $this->player(1200, 1, 0, 'Human', 'Hostvale');
        villages_settle_in($this->row('Hostvale'));
        self::assertSame('Hostvale', villages_home(), 'the first change, free');
        self::assertSame([1200, 1], [(int)$GLOBALS['session']['user']['gold'], (int)$GLOBALS['session']['user']['gems']], 'nothing was taken');
        self::assertSame(0, villages_last_free_move(), 'the free change is recorded at the player\'s dragon kills');
        // The second change at the same dragon kills costs the price.
        $GLOBALS['session']['user']['location'] = 'Oakmere';
        villages_settle_in($this->row('Oakmere'));
        self::assertSame('Oakmere', villages_home());
        self::assertSame([200, 0], [(int)$GLOBALS['session']['user']['gold'], (int)$GLOBALS['session']['user']['gems']], 'a thousand gold and a gem');
        self::assertSame(0, villages_last_free_move(), 'a paid change leaves the free one as it was');
        // The third cannot be paid: nothing changes.
        $GLOBALS['session']['user']['location'] = $capital;
        try {
            villages_settle_in($this->row($capital));
            self::fail('a player who cannot pay may not change their home');
        } catch (\DomainException $error) {
            self::assertSame('The player cannot pay.', $error->getMessage());
        }
        self::assertSame(['Oakmere', 200, 0], [villages_home(), (int)$GLOBALS['session']['user']['gold'], (int)$GLOBALS['session']['user']['gems']]);
        // A dragon kill later the change is free again. The main village is stored by its name.
        $GLOBALS['session']['user']['dragonkills'] = 1;
        villages_settle_in($this->row($capital));
        self::assertSame([$capital, $capital, 1, 200, 0], [villages_home(), (string)get_module_pref('homecity', 'villages'), villages_last_free_move(), (int)$GLOBALS['session']['user']['gold'], (int)$GLOBALS['session']['user']['gems']]);
    }

    public function testTheServerChecksEverythingAgainWhenTheChangeIsMade(): void
    {
        $capital = villages_capital_name();
        $this->village('Hostvale');
        $this->village('Closedvale', 0);
        $this->player(5000, 5, 0, 'Human');
        $refused = function (string $village, string $expected) {
            try {
                villages_settle_in($this->row($village));
                self::fail($expected);
            } catch (\DomainException $error) {
                self::assertSame($expected, $error->getMessage());
            }
        };
        // Not standing in that village.
        $refused('Hostvale', 'The player is not in that village.');
        // A village that does not allow settling, a race village of another race, and the village that is home already.
        $GLOBALS['session']['user']['location'] = 'Closedvale';
        $refused('Closedvale', 'That village cannot be chosen.');
        $GLOBALS['session']['user']['location'] = 'Qexelcrag';
        $refused('Qexelcrag', 'That village cannot be chosen.');
        $GLOBALS['session']['user']['location'] = $capital;
        $refused($capital, 'That village cannot be chosen.');
        // Nothing was taken, recorded or moved by any of them.
        self::assertSame([5000, 5, -1, $capital], [(int)$GLOBALS['session']['user']['gold'], (int)$GLOBALS['session']['user']['gems'], villages_last_free_move(), villages_home()]);
        self::assertSame('', (string)get_module_pref('homecity', 'villages'));
    }

    public function testTheChangeAndItsPriceAreOneTransactionInTheDatabase(): void
    {
        $this->village('Hostvale');
        $this->player(1200, 3, 0, 'Human', 'Hostvale');
        set_module_pref('freemovekills', 0, 'villages');
        resurrection_player_mutation(static function (): void {
            villages_settle_in(villages_row_by_name('Hostvale') ?? throw new \LogicException('no village'));
        });
        self::assertSame([200, 2], [(int)db_query('SELECT gold FROM accounts WHERE acctid=?', true, [$this->me])[0]['gold'], (int)db_query('SELECT gems FROM accounts WHERE acctid=?', true, [$this->me])[0]['gems']]);
        self::assertSame('Hostvale', db_query("SELECT value FROM module_userprefs WHERE modulename='villages' AND setting='homecity' AND userid=?", true, [$this->me])[0]['value']);
        // A change that cannot be paid rolls back whole: the gold, the gems and the home stay.
        $GLOBALS['session']['user']['location'] = villages_capital_name();
        try {
            resurrection_player_mutation(static function (): void {
                villages_settle_in(villages_row_by_name(villages_capital_name()) ?? throw new \LogicException('no village'));
            });
            self::fail('a player who cannot pay may not change their home');
        } catch (\DomainException) {
        }
        self::assertSame([200, 2, 'Hostvale'], [(int)db_query('SELECT gold FROM accounts WHERE acctid=?', true, [$this->me])[0]['gold'], (int)db_query('SELECT gems FROM accounts WHERE acctid=?', true, [$this->me])[0]['gems'],
            db_query("SELECT value FROM module_userprefs WHERE modulename='villages' AND setting='homecity' AND userid=?", true, [$this->me])[0]['value']]);
    }

    public function testTheVillageOffersTheLinkOnlyWhereThePlayerMayChooseAndDoesNotCallHome(): void
    {
        $capital = villages_capital_name();
        $this->village('Hostvale');
        $this->village('Closedvale', 0);
        $offers = function (string $location, string $race = 'Human'): bool {
            $this->player(5000, 5, 0, $race, $location);
            $GLOBALS['navbysection'] = [];
            villages_dohook_private('village', []);
            return in_array(VILLAGES_HOME_LINK, $this->links(), true);
        };
        self::assertFalse($offers($capital), 'the main village is home already');
        self::assertTrue($offers('Hostvale'));
        self::assertFalse($offers('Closedvale'), 'staff have not allowed settling');
        self::assertTrue($offers('Romar'), 'a human in the human village (home is the main village)');
        self::assertFalse($offers('Qexelcrag'), 'a human in the dwarf village');
        self::assertTrue($offers('Qexelcrag', 'Dwarf'));
        $this->player(5000, 5, 0, 'Human', 'Hostvale');
        set_module_pref('homecity', 'Hostvale', 'villages');
        $GLOBALS['navbysection'] = [];
        villages_dohook_private('village', []);
        self::assertNotContains(VILLAGES_HOME_LINK, $this->links(), 'not in the village that is home');
        $GLOBALS['session']['user']['location'] = $capital;
        $GLOBALS['navbysection'] = [];
        villages_dohook_private('village', []);
        self::assertContains(VILLAGES_HOME_LINK, $this->links(), 'the main village is offered to someone whose home is another');
    }

    public function testAHomeThatIsSwitchedOffOrDeletedFallsBackToTheMainVillageAndOneThatIsRenamedFollows(): void
    {
        $capital = villages_capital_name();
        $id = $this->village('Hostvale');
        $this->player(5000, 5, 0, 'Human', 'Hostvale');
        villages_settle_in($this->row('Hostvale'));
        self::assertSame('Hostvale', villages_home());
        // Switching settling off for new arrivals does not move anyone who already settled.
        db_query('UPDATE villages_list SET settle=0 WHERE villageid=?', true, [$id]);
        self::assertSame('Hostvale', villages_home());
        // Switched off, the village is no place and the player's home is the main village; on again, it is home again.
        db_query('UPDATE villages_list SET active=0 WHERE villageid=?', true, [$id]);
        self::assertSame($capital, villages_home());
        db_query('UPDATE villages_list SET active=1 WHERE villageid=?', true, [$id]);
        self::assertSame('Hostvale', villages_home());
        // A rename moves the home with it.
        villages_move_village($id, 'Hostvale', 'Hostdale');
        db_query('UPDATE villages_list SET name=? WHERE villageid=?', true, ['Hostdale', $id]);
        $GLOBALS['module_prefs'] = [];
        self::assertSame('Hostdale', villages_home());
        // Deleted, the village is no place: the home is the main village.
        db_query('DELETE FROM villages_list WHERE villageid=?', true, [$id]);
        self::assertSame($capital, villages_home());
    }

    public function testTheEditorSavesTheSwitchForAVillageStaffAddedAndNeverForTheMainVillageOrAModulesVillage(): void
    {
        $id = $this->village('Hostvale', 0);
        $post = static fn (array $fields): array => ['csrf_token' => $_POST['csrf_token']] + $fields;
        $form = ['name' => 'Hostvale', 'author' => '', 'active' => '1', 'chat' => '1', 'travel' => '1', 'sort' => '0', 'modules' => ''];
        $_GET = ['module' => 'villages', 'op' => 'editor', 'sub' => 'save', 'id' => (string)$id, 'admin' => 'true'];
        $_POST = $post($form + ['settle' => '1']);
        ob_start();
        villages_editor_save($id);
        ob_end_clean();
        self::assertSame('1', (string)$this->row('Hostvale')['settle'], 'switched on');
        $_POST = $post($form);
        ob_start();
        villages_editor_save($id);
        ob_end_clean();
        self::assertSame('0', (string)$this->row('Hostvale')['settle'], 'a box that is not ticked switches it off');
        // The form offers the box for a village staff added, and for no other.
        $html = static function (int $villageid): string {
            $GLOBALS['output'] = '';
            ob_start();
            villages_editor_form($villageid, villages_editor_rows());
            ob_end_clean();
            return (string)$GLOBALS['output'];
        };
        self::assertStringContainsString('name="settle"', $html($id));
        self::assertStringNotContainsString('name="settle"', $html((int)$this->row(villages_capital_name())['villageid']), 'the main village is always choosable');
        self::assertStringNotContainsString('name="settle"', $html((int)$this->row('Romar')['villageid']), 'a race village is its race\'s');
    }

    public function testTheFaqTellsHowToChooseAHomeAndWhatItCosts(): void
    {
        require_once 'modules/villages/faq.php';
        $text = (string)array_values(array_filter(villages_faq_entries(), static fn (array $entry): bool => $entry['title'] === 'Why do I have a home village?'))[0]['text'];
        foreach (['Make this my home', 'free', 'dragon', 'gold and gems', 'host'] as $part) self::assertStringContainsString($part, $text);
    }
}
