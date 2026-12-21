<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * Maintenance task 115 (issue #39): the Daily Contracts module. Each new day a player is drawn a few different contracts
 * from the kinds that are on and can be met; each counts through its own hook; a finished one is collected once, for
 * gold and experience by level, and collecting the last of the day also pays the day's bonus gems, once. Named to run
 * after FreshInstallTest: it needs the installed database.
 */
final class ModuleContractsTest extends TestCase
{
    private int $me = 0;
    /** @var array<string,mixed> */
    private array $account = [];
    /** @var array<string,?string> */
    private array $settings = [];
    /** @var array<string,?string> */
    private array $coreSettings = [];
    /** @var array<string,string> */
    private array $active = [];

    public static function setUpBeforeClass(): void
    {
        // The database wrapper installs the application's error handler when it loads, so the libraries load once, here.
        ob_start();
        foreach (['dbwrapper_pdo','constants','datacache','settings','output','modules','translator','sanitize','http','datetime','e_rand','buffs',
                  'tempstat','holiday_texts','debuglog','addnews','arrayutil','player_mutation','accounts','bank_authority','dragon_chronicle',
                  'forestoutcomes'] as $library) require_once 'lib/' . $library . '.php';
        require_once 'lib/installer/bundled_modules.php';
        require_once 'modules/contracts.php';
        require_once 'modules/contracts/misc_functions.php';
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
        $this->account = array_intersect_key($user, array_flip(['level', 'gold', 'gems', 'experience', 'goldinbank', 'dragonkills']));
        $GLOBALS['baseaccount'] = $user;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'bufflist' => [], 'allowednavs' => [], 'debug' => ''];
        $GLOBALS['session']['user']['loggedin'] = true;
        $GLOBALS['session']['user']['prefs'] = [];
        $GLOBALS['companions'] = [];
        $GLOBALS['buffreplacements'] = [];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack',
                  'blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = 'runmodule.php';
        $GLOBALS['SCRIPT_NAME'] = 'runmodule.php';
        $GLOBALS['output'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        foreach (['contracts', 'dag', 'fairy', 'findgold'] as $module) {
            $this->active[$module] = (string)db_query('SELECT active FROM modules WHERE modulename=?', true, [$module])[0]['active'];
        }
        self::assertTrue(is_module_installed('contracts'), 'a fresh install installs the contracts module');
        // The install the unit suite starts from keeps every module off; a fresh install with the recommended set turns the
        // module on (FreshInstallTest), and a test here needs it and Dag Durnick on.
        self::assertTrue(activate_module('contracts'));
        self::assertTrue(activate_module('dag'));
        // Two modules with forest events, so the event contract can be met.
        self::assertTrue(activate_module('fairy'));
        self::assertTrue(activate_module('findgold'));
        $this->clean();
        $this->user(['level' => 5, 'gold' => 1000, 'gems' => 5, 'experience' => 1000, 'goldinbank' => 0, 'dragonkills' => 0]);
    }

    protected function tearDown(): void
    {
        $this->clean();
        foreach ($this->settings as $name => $value) {
            db_query('DELETE FROM module_settings WHERE modulename=? AND setting=?', true, ['contracts', $name]);
            if ($value !== null) db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, ['contracts', $name, $value]);
        }
        $this->settings = [];
        foreach ($this->coreSettings as $name => $value) {
            db_query('DELETE FROM settings WHERE setting=?', true, [$name]);
            if ($value !== null) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$name, $value]);
        }
        $this->coreSettings = [];
        $GLOBALS['settings'] = null;
        foreach ($this->active as $module => $active) db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$active, $module]);
        $assignments = [];
        foreach (array_keys($this->account) as $column) $assignments[] = '`' . $column . '`=?';
        db_query('UPDATE accounts SET ' . implode(',', $assignments) . ' WHERE acctid=?', true, [...array_values($this->account), $this->me]);
        resurrection_invalidate_module_runtime('contracts');
    }

    /** The rows every test may leave: the player's contract preferences. */
    private function clean(): void
    {
        db_query('DELETE FROM module_userprefs WHERE modulename=? AND userid=?', true, ['contracts', $this->me]);
        $GLOBALS['module_prefs'] = [];
    }

    /** The account row put back as the page's own copy, as the request that loaded it would hold it. */
    private function reload(): void
    {
        $user = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$this->me])[0];
        $GLOBALS['baseaccount'] = $user;
        $GLOBALS['session']['user'] = ['prefs' => [], 'loggedin' => true] + $user;
        $GLOBALS['session']['user']['prefs'] = [];
    }

    /** @param array<string,int> $set */
    private function user(array $set): void
    {
        foreach ($set as $column => $value) db_query('UPDATE accounts SET `' . $column . '`=? WHERE acctid=?', true, [$value, $this->me]);
        $this->reload();
    }

    private function row(string $column): int
    {
        return (int)db_query('SELECT `' . $column . '` AS v FROM accounts WHERE acctid=?', true, [$this->me])[0]['v'];
    }

    private function setting(string $name, string $value): void
    {
        if (!array_key_exists($name, $this->settings)) {
            $rows = db_query('SELECT value FROM module_settings WHERE modulename=? AND setting=?', true, ['contracts', $name]);
            $this->settings[$name] = $rows ? (string)$rows[0]['value'] : null;
        }
        set_module_setting($name, $value, 'contracts');
    }

    private function core(string $name, string $value): void
    {
        if (!array_key_exists($name, $this->coreSettings)) {
            $rows = db_query('SELECT value FROM settings WHERE setting=?', true, [$name]);
            $this->coreSettings[$name] = $rows ? (string)$rows[0]['value'] : null;
        }
        savesetting($name, $value);
    }

    /** @param list<string> $kinds */
    private function only(array $kinds): void
    {
        foreach (CONTRACTS_KINDS as $kind) $this->setting('use_' . $kind, in_array($kind, $kinds, true) ? '1' : '0');
    }

    /** Today's contracts set directly (the draw is random): kind => target, no progress, nothing collected. */
    private function goals(array $goals): void
    {
        $values = ['drawn' => '1', 'goals' => contracts_goals_string($goals), 'collected' => '', 'bonus' => '0',
            'bank0' => (string)$this->row('goldinbank')];
        foreach (CONTRACTS_KINDS as $kind) $values['p_' . $kind] = '0';
        contracts_pref_set($this->me, $values);
    }

    private function progress(string $kind): string
    {
        $rows = db_query('SELECT value FROM module_userprefs WHERE modulename=? AND setting=? AND userid=?', true, ['contracts', 'p_' . $kind, $this->me]);
        return $rows ? (string)$rows[0]['value'] : 'none';
    }

    private function pref(string $name): string
    {
        $rows = db_query('SELECT value FROM module_userprefs WHERE modulename=? AND setting=? AND userid=?', true, ['contracts', $name, $this->me]);
        return $rows ? (string)$rows[0]['value'] : 'none';
    }

    private function fire(string $hook, array $args): array
    {
        $GLOBALS['modulehook_queries'] = [];
        return modulehook($hook, $args);
    }

    public function testTheModuleIsBundledAndItsHooksAreRegistered(): void
    {
        self::assertContains('contracts', resurrection_bundled_modules());
        self::assertContains('contracts', resurrection_recommended_modules());
        self::assertSame('1.2', resurrection_bundled_module_versions()['contracts']);
        self::assertSame('1.2', contracts_getmoduleinfo()['version']);
        // Maintenance task 115: the module's author is credited by name.
        self::assertSame('Eric Baugh', contracts_getmoduleinfo()['author']);
        $hooks = array_column(db_query('SELECT location FROM module_hooks WHERE modulename=? ORDER BY location', true, ['contracts']), 'location');
        self::assertSame(['bankdeposit', 'bountyclaimed', 'faq-entries', 'forestevent', 'forestwin', 'newday', 'pvpwin', 'village'], $hooks);
    }

    /**
     * Maintenance task 126 (issue #192): the module's two questions are a page of the F.A.Q. of their own, with the module's
     * title and a table of contents, and are no longer on the shared page. The module (1.1) used to answer with its entries
     * only, which put them on the shared page.
     */
    public function testTheFaqQuestionsAreAPageOfTheirOwnAndNotOnTheSharedPage(): void
    {
        require_once 'lib/faq_entries.php';
        require_once 'modules/contracts/dohook.php';
        $answer = contracts_dohook_private('faq-entries', ['entries' => []]);
        self::assertTrue(resurrection_faq_wants_page($answer));
        self::assertSame('Frequently Asked Questions on Daily Contracts', resurrection_faq_page_title($answer));
        self::assertSame(contracts_faq_entries(), $answer['entries']);
        self::assertCount(2, resurrection_faq_clean_entries($answer));
        // Entries a module already had in the list stay in front of its own.
        $answer = contracts_dohook_private('faq-entries', ['entries' => [['title' => 'T?', 'text' => 'A.']]]);
        self::assertCount(3, $answer['entries']);
        self::assertSame('T?', $answer['entries'][0]['title']);
        // As the F.A.Q. reads the active modules: a page of its own, grouped as the entries say, and none on the shared page.
        $read = resurrection_faq_read();
        self::assertArrayHasKey('contracts', $read['pages']);
        self::assertSame('Frequently Asked Questions on Daily Contracts', $read['pages']['contracts']['title']);
        self::assertSame(['gameplay', 'money'], array_keys($read['pages']['contracts']['groups']));
        self::assertSame(['What is the Contract Board?', 'What do contracts pay?'],
            array_column(array_merge(...array_values($read['pages']['contracts']['groups'])), 'title'));
        foreach ($read['shared'] as $entries) {
            foreach ($entries as $entry) self::assertNotSame('contracts', $entry['module'], 'none of its questions is on the shared page');
        }
        // With the module off nothing is left of the page.
        db_query("UPDATE modules SET active=0 WHERE modulename='contracts'");
        self::assertArrayNotHasKey('contracts', resurrection_faq_read()['pages']);
    }

    /**
     * Maintenance task 126: a game with the module at 1.1 ends, after the module's upgrade, with the hooks and the version
     * a fresh install makes (1.2), and the hook it already had now asks for the page.
     */
    public function testAnOlderModuleUpgradesToTheFreshInstallsHooksAndVersion(): void
    {
        require_once 'lib/faq_entries.php';
        require_once 'modules/contracts/dohook.php';
        $listed = static fn (): array => array_column(db_query("SELECT location FROM module_hooks WHERE modulename='contracts' ORDER BY location"), 'location');
        $fresh = $listed();
        self::assertSame(['bankdeposit', 'bountyclaimed', 'faq-entries', 'forestevent', 'forestwin', 'newday', 'pvpwin', 'village'], $fresh);
        self::assertSame('1.2', db_query("SELECT version FROM modules WHERE modulename='contracts'")[0]['version']);
        db_query("UPDATE modules SET version='1.1' WHERE modulename='contracts'");
        $GLOBALS['module_settings'] = [];
        self::assertTrue(resurrection_upgrade_module('contracts'));
        self::assertSame($fresh, $listed(), 'the upgrade leaves the hooks a fresh install makes');
        self::assertSame('1.2', db_query("SELECT version FROM modules WHERE modulename='contracts'")[0]['version']);
        self::assertSame(resurrection_bundled_module_versions()['contracts'], contracts_getmoduleinfo()['version']);
        self::assertTrue(resurrection_faq_wants_page(contracts_dohook_private('faq-entries', ['entries' => []])));
    }

    public function testADrawGivesTheConfiguredNumberOfDifferentContractsWithTheirTargets(): void
    {
        $this->setting('goalcount', '3');
        $this->setting('target_win', '4');
        $this->setting('target_bank', '10');
        $this->user(['level' => 6]);
        $available = contracts_available($GLOBALS['session']['user']);
        self::assertSame(['win', 'thrill', 'event', 'bank', 'pvp', 'bounty'], $available, 'the suicidal contract needs a player who may search suicidally');
        $seen = [];
        for ($i = 0; $i < 60; $i++) {
            $goals = contracts_draw();
            self::assertCount(3, $goals);
            self::assertSame($goals, contracts_goals($this->me), 'what is drawn is what is kept');
            foreach ($goals as $kind => $target) {
                self::assertContains($kind, $available);
                $seen[$kind] = true;
                self::assertSame(match ($kind) { 'win' => 4, 'thrill' => 2, 'event' => 1, 'bank' => 60, 'pvp' => 1, 'bounty' => 1 }, $target, $kind);
            }
            self::assertSame('1', $this->pref('drawn'));
        }
        self::assertEqualsCanonicalizing($available, array_keys($seen), 'every kind that can be met is drawn sometimes');
        // The number is kept to one through five whatever is stored.
        $this->setting('goalcount', '9');
        self::assertCount(5, contracts_draw());
        $this->setting('goalcount', '0');
        self::assertCount(1, contracts_draw());
    }

    public function testAKindThatIsOffIsNeverDrawn(): void
    {
        $this->setting('goalcount', '5');
        $this->setting('use_win', '0');
        $this->setting('use_bank', '0');
        for ($i = 0; $i < 40; $i++) {
            $goals = contracts_draw();
            self::assertCount(4, $goals, 'two of six are off, the four left are all drawn');
            self::assertArrayNotHasKey('win', $goals);
            self::assertArrayNotHasKey('bank', $goals);
        }
    }

    public function testFewerKindsThanTheNumberDrawAsManyAsThereAre(): void
    {
        $this->setting('goalcount', '5');
        $this->only(['win', 'pvp']);
        self::assertSame(['win' => 5, 'pvp' => 1], contracts_draw());
        $this->only([]);
        self::assertSame([], contracts_draw());
        self::assertSame('', $this->pref('goals'));
        self::assertSame('1', $this->pref('drawn'), 'a day with nothing to draw is still a drawn day');
        self::assertSame([], contracts_today($this->me));
    }

    public function testTheBountyContractIsDrawnOnlyWhileDagDurnickIsActiveAndPvpIsOn(): void
    {
        $this->setting('goalcount', '1');
        $this->only(['bounty']);
        self::assertSame(['bounty' => 1], contracts_draw());
        self::assertTrue(deactivate_module('dag'));
        for ($i = 0; $i < 10; $i++) self::assertSame([], contracts_draw(), 'Dag Durnick is not active');
        self::assertTrue(activate_module('dag'));
        self::assertSame(['bounty' => 1], contracts_draw());
        $this->core('pvp', '0');
        self::assertSame([], contracts_draw(), 'no bounty is won while PvP is off');
    }

    public function testTheSuicidalContractNeedsAPlayerWhoMaySearchSuicidally(): void
    {
        $this->setting('goalcount', '1');
        $this->only(['suicide']);
        $this->core('suicide', '0');
        $this->core('suicidedk', '10');
        $this->user(['dragonkills' => 12]);
        self::assertSame([], contracts_draw(), 'the search is off in the game');
        $this->core('suicide', '1');
        self::assertSame(['suicide' => 1], contracts_draw());
        $this->user(['dragonkills' => 9]);
        self::assertSame([], contracts_draw(), 'too few Dragon kills for the search');
    }

    public function testTheEventContractNeedsAForestThatCanDrawAnEvent(): void
    {
        $this->setting('goalcount', '1');
        $this->only(['event']);
        $events = (int)db_query('SELECT COUNT(*) AS n FROM module_event_hooks h INNER JOIN modules m ON m.modulename=h.modulename WHERE m.active=1 AND h.event_type=?', true, ['forest'])[0]['n'];
        self::assertGreaterThan(0, $events, 'a fresh install has forest events');
        $this->core('forestchance', '15');
        self::assertSame(['event' => 1], contracts_draw());
        $this->core('forestchance', '0');
        self::assertSame([], contracts_draw(), 'events are off');
        $this->core('forestslumevent', '5');
        self::assertSame(['event' => 1], contracts_draw(), 'a search with points added to the chance can draw one');
    }

    public function testTheBankTargetIsASettingForEachLevel(): void
    {
        $this->only(['bank']);
        $this->setting('target_bank', '25');
        foreach ([1 => 25, 5 => 125, 14 => 350] as $level => $target) {
            $this->user(['level' => $level]);
            self::assertSame(['bank' => $target], contracts_draw(), 'level ' . $level);
        }
        // The target was fixed at the draw: a level gained later in the day does not raise it.
        $this->user(['level' => 5]);
        contracts_draw();
        $this->user(['level' => 6]);
        self::assertSame(['bank' => 125], contracts_goals($this->me));
        $this->setting('target_bank', '99');
        self::assertSame(['bank' => 125], contracts_goals($this->me), 'and a changed setting waits for the next day');
    }

    public function testEachHookCountsItsOwnContractAndOnlyOneDrawnToday(): void
    {
        $this->goals(['win' => 9, 'thrill' => 9, 'suicide' => 9, 'event' => 9, 'pvp' => 9, 'bounty' => 9]);
        // A forest win counts as a win, and a thrillseeking or suicidal one also as its own kind.
        $this->fire('forestwin', ['acctid' => $this->me, 'search' => 'normal', 'foes' => 1]);
        self::assertSame(['1', '0', '0'], [$this->progress('win'), $this->progress('thrill'), $this->progress('suicide')]);
        $this->fire('forestwin', ['acctid' => $this->me, 'search' => 'slum', 'foes' => 2]);
        $this->fire('forestwin', ['acctid' => $this->me, 'search' => 'thrill', 'foes' => 1]);
        self::assertSame(['3', '1', '0'], [$this->progress('win'), $this->progress('thrill'), $this->progress('suicide')]);
        $this->fire('forestwin', ['acctid' => $this->me, 'search' => 'suicide', 'foes' => 3]);
        self::assertSame(['4', '1', '1'], [$this->progress('win'), $this->progress('thrill'), $this->progress('suicide')]);
        $this->fire('forestevent', ['acctid' => $this->me, 'event' => 'module:fairy']);
        self::assertSame('1', $this->progress('event'));
        // A PvP win (Dag Durnick's own pvpwin hook is not what is under test: it is off here).
        self::assertTrue(deactivate_module('dag'));
        $this->fire('pvpwin', ['pvpmessageadd' => '', 'badguy' => ['acctid' => 1, 'creaturename' => 'Fixture']]);
        self::assertSame('1', $this->progress('pvp'));
        self::assertTrue(activate_module('dag'));
        // A bounty collected counts each bounty paid.
        $this->fire('bountyclaimed', ['acctid' => $this->me, 'gold' => 500, 'bounties' => [['id' => 1, 'target' => 2, 'amount' => 300], ['id' => 2, 'target' => 3, 'amount' => 200]]]);
        self::assertSame('2', $this->progress('bounty'));
        // A kind that was not drawn today is not counted at all.
        $this->goals(['win' => 9]);
        $this->fire('forestevent', ['acctid' => $this->me, 'event' => 'module:fairy']);
        $this->fire('bountyclaimed', ['acctid' => $this->me, 'gold' => 5, 'bounties' => [['id' => 3, 'target' => 2, 'amount' => 5]]]);
        self::assertSame(['0', '0'], [$this->progress('event'), $this->progress('bounty')]);
        // Another player's request is not this player's progress.
        $this->fire('forestwin', ['acctid' => $this->me + 1000, 'search' => 'normal', 'foes' => 1]);
        self::assertSame('0', $this->progress('win'));
    }

    public function testAForestWinCountsThroughTheForestsOwnVictory(): void
    {
        $this->goals(['win' => 3, 'thrill' => 1, 'suicide' => 1]);
        $enemy = ['creaturegold' => 10, 'creaturename' => 'Fixture creature', 'diddamage' => 1, 'creaturelevel' => 1, 'creatureexp' => 10, 'creaturehealth' => 0];
        foreach (['thrill' => ['1', '1', '0'], '' => ['2', '1', '0'], 'suicide' => ['3', '1', '1']] as $search => $expected) {
            $GLOBALS['options'] = ['type' => 'forest', 'experience' => [10], 'experiencegained' => [0], 'search' => $search];
            $GLOBALS['output'] = '';
            \forestvictory([$enemy]);
            self::assertSame($expected, [$this->progress('win'), $this->progress('thrill'), $this->progress('suicide')], 'search ' . var_export($search, true));
        }
    }

    public function testADepositCountsThroughTheBanksOwnDepositByTheLevelsTarget(): void
    {
        $this->setting('target_bank', '10');
        $this->user(['level' => 5, 'gold' => 1000, 'goldinbank' => 0]);
        $this->goals(['bank' => contracts_target('bank', 5)]);
        self::assertSame(50, contracts_goals($this->me)['bank']);
        $deposit = static fn (int $amount) => resurrection_bank_mutation(static fn () => resurrection_bank_deposit($amount));
        self::assertSame(['deposited' => 30], $deposit(30));
        self::assertSame('30', $this->progress('bank'));
        self::assertSame([['kind' => 'bank', 'target' => 50, 'progress' => 30, 'done' => false, 'collected' => false]], contracts_today($this->me));
        self::assertSame(['deposited' => 20], $deposit(20));
        self::assertSame([['kind' => 'bank', 'target' => 50, 'progress' => 50, 'done' => true, 'collected' => false]], contracts_today($this->me));
        // A deposit that is refused (more than the purse holds) counts nothing.
        self::assertSame(['short' => 5000], $deposit(5000));
        self::assertSame('50', $this->progress('bank'));
    }

    public function testGoldTakenOutAndPutBackInCountsOnce(): void
    {
        $this->user(['level' => 5, 'goldinbank' => 5000]);
        $this->goals(['bank' => 1000]);
        // 100 deposited on top of 5000 held since the morning, taken out and put back again and again.
        $balance = 5000;
        foreach ([100, 100, 100, 100] as $round => $amount) {
            $balance += $amount;
            $this->fire('bankdeposit', ['acctid' => $this->me, 'amount' => $amount, 'balance' => $balance]);
            $balance -= $amount;
        }
        self::assertSame('100', $this->progress('bank'));
        // A deposit after taking more out than was put in this morning adds nothing until the balance is above its morning level.
        $this->fire('bankdeposit', ['acctid' => $this->me, 'amount' => 400, 'balance' => 4900]);
        self::assertSame('100', $this->progress('bank'), 'the count never goes down');
        $this->fire('bankdeposit', ['acctid' => $this->me, 'amount' => 400, 'balance' => 5900]);
        self::assertSame('500', $this->progress('bank'), 'the balance is 900 above its morning level, and the count adds what was deposited');
        // Gold paid into a debt is a deposit too, up to the balance's rise since the morning.
        $this->user(['goldinbank' => -300]);
        $this->goals(['bank' => 100]);
        $this->fire('bankdeposit', ['acctid' => $this->me, 'amount' => 200, 'balance' => -100]);
        self::assertSame('200', $this->progress('bank'));
        $this->fire('bankdeposit', ['acctid' => $this->me, 'amount' => 500, 'balance' => 200]);
        self::assertSame('500', $this->progress('bank'), 'the count grows by the rise of the balance and no more');
    }

    public function testCollectingPaysGoldAndExperienceByLevelExactlyOnce(): void
    {
        $this->setting('goldperlevel', '20');
        $this->setting('expperlevel', '8');
        $this->setting('bonusgems', '1');
        foreach ([3 => [60, 24], 10 => [200, 80]] as $level => [$gold, $exp]) {
            $this->user(['level' => $level, 'gold' => 1000, 'experience' => 1000, 'gems' => 5]);
            $this->goals(['win' => 2, 'pvp' => 1]);
            contracts_count($this->me, 'win', 2);
            $paid = contracts_collect('win');
            self::assertSame(['result' => 'paid', 'gold' => $gold, 'exp' => $exp, 'gems' => 0], $paid, 'level ' . $level);
            self::assertSame([1000 + $gold, 1000 + $exp, 5], [$this->row('gold'), $this->row('experience'), $this->row('gems')]);
            // The same contract again, a doubled or replayed request: nothing more.
            self::assertSame(['result' => 'already', 'gold' => 0, 'exp' => 0, 'gems' => 0], contracts_collect('win'));
            self::assertSame([1000 + $gold, 1000 + $exp, 5], [$this->row('gold'), $this->row('experience'), $this->row('gems')]);
            self::assertSame(['win'], contracts_collected($this->me));
        }
    }

    public function testAContractThatIsNotFinishedOrNotOnTheBoardPaysNothing(): void
    {
        $this->goals(['win' => 3]);
        contracts_count($this->me, 'win', 2);
        self::assertSame('notdone', contracts_collect('win')['result']);
        self::assertSame('none', contracts_collect('pvp')['result'], 'not one of today\'s contracts');
        self::assertSame([1000, 1000, 5], [$this->row('gold'), $this->row('experience'), $this->row('gems')]);
        self::assertSame([], contracts_collected($this->me));
        $this->expectException(\DomainException::class);
        contracts_collect('nothing');
    }

    public function testCollectingTheLastContractPaysTheBonusOnce(): void
    {
        $this->setting('bonusgems', '2');
        $this->goals(['win' => 1, 'pvp' => 1, 'event' => 1]);
        foreach (['win', 'pvp', 'event'] as $kind) contracts_count($this->me, $kind);
        self::assertSame(0, contracts_collect('win')['gems']);
        self::assertSame(0, contracts_collect('pvp')['gems']);
        self::assertSame(5, $this->row('gems'), 'no bonus before the last one');
        $last = contracts_collect('event');
        self::assertSame(['result' => 'paid', 'gems' => 2], ['result' => $last['result'], 'gems' => $last['gems']]);
        self::assertSame(7, $this->row('gems'));
        self::assertSame('1', $this->pref('bonus'));
        // Collected again, nothing: not the contract, not the bonus.
        self::assertSame('already', contracts_collect('event')['result']);
        self::assertSame(7, $this->row('gems'));
        // A bonus already paid today is not paid twice, whatever the order the contracts were collected in.
        $this->goals(['win' => 1, 'pvp' => 1]);
        contracts_pref_set($this->me, ['bonus' => '1']);
        contracts_count($this->me, 'win');
        contracts_count($this->me, 'pvp');
        contracts_collect('win');
        $paid = contracts_collect('pvp');
        self::assertSame(0, $paid['gems']);
        self::assertSame(7, $this->row('gems'));
    }

    public function testNoBonusWhenTheSettingIsZero(): void
    {
        $this->setting('bonusgems', '0');
        $this->goals(['win' => 1]);
        contracts_count($this->me, 'win');
        self::assertSame(0, contracts_collect('win')['gems']);
        self::assertSame(5, $this->row('gems'));
        self::assertSame('0', $this->pref('bonus'));
    }

    public function testWhatThePurseCannotHoldIsNotPaid(): void
    {
        $this->setting('goldperlevel', '20');
        $this->user(['level' => 10, 'gold' => 2147483600, 'experience' => 2147483600, 'gems' => 2147483647]);
        $this->goals(['win' => 1]);
        contracts_count($this->me, 'win');
        $paid = contracts_collect('win');
        self::assertSame(['result' => 'paid', 'gold' => 47, 'exp' => 47, 'gems' => 0], $paid);
        self::assertSame([2147483647, 2147483647, 2147483647], [$this->row('gold'), $this->row('experience'), $this->row('gems')]);
    }

    public function testANewDayDrawsAgainAndTheUncollectedAreLost(): void
    {
        $this->setting('goalcount', '2');
        $this->only(['win', 'pvp']);
        $this->goals(['win' => 1, 'pvp' => 1]);
        contracts_count($this->me, 'win');
        contracts_count($this->me, 'pvp');
        contracts_collect('win');
        contracts_pref_set($this->me, ['bonus' => '1', 'bank0' => '777']);
        self::assertSame(['win'], contracts_collected($this->me));
        // pvp is finished and not collected. The new day, through the game's own hook:
        $this->user(['goldinbank' => 123]);
        $GLOBALS['output'] = '';
        $this->fire('newday', ['resurrection' => 'true', 'turnstoday' => '']);
        self::assertSame(['win' => 5, 'pvp' => 1], contracts_goals($this->me));
        self::assertSame([], contracts_collected($this->me));
        self::assertSame(['0', '0', '0', '123'], [$this->progress('win'), $this->progress('pvp'), $this->pref('bonus'), $this->pref('bank0')]);
        self::assertSame('notdone', contracts_collect('pvp')['result'], 'the finished one of yesterday cannot be collected any more');
        self::assertSame(1000 + 100, $this->row('gold'), 'only the win was ever paid');
        self::assertStringContainsString('posted on the board', $GLOBALS['output']);
    }

    public function testTheBoardCountsWhatIsReadyToCollect(): void
    {
        $this->goals(['win' => 1, 'pvp' => 2, 'event' => 1]);
        self::assertSame(0, contracts_ready_count($this->me));
        contracts_count($this->me, 'win');
        contracts_count($this->me, 'pvp');
        contracts_count($this->me, 'event');
        self::assertSame(2, contracts_ready_count($this->me));
        contracts_collect('win');
        self::assertSame(1, contracts_ready_count($this->me));
    }

    public function testAPlayerWithNoDrawnDayGetsOneOnTheirFirstVisit(): void
    {
        $this->setting('goalcount', '2');
        self::assertSame('none', $this->pref('drawn'));
        contracts_ensure_today();
        self::assertCount(2, contracts_goals($this->me));
        $before = contracts_goals($this->me);
        contracts_ensure_today();
        self::assertSame($before, contracts_goals($this->me), 'a drawn day is not drawn again');
    }

    public function testAStoredValueThatDoesNotReadIsIgnored(): void
    {
        contracts_pref_set($this->me, ['drawn' => '1', 'goals' => 'win:3,win:4,nothing:2,bank:0,pvp:x,event:2,,bounty:9999999999', 'collected' => 'win,nothing,win']);
        self::assertSame(['win' => 3, 'event' => 2, 'bounty' => 2147483647], contracts_goals($this->me));
        self::assertSame(['win'], contracts_collected($this->me));
    }
}
