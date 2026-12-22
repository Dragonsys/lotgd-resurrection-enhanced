<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 139 (issue #217): the `stables-offer` hook's decision, below the pages. What the stables offer a
 * player is decided once by resurrection_stables_decision(): the stables' own rule first, then the hook, which may hide
 * a mount, refuse a purchase with its own words or change the price, and whose unusable answers refuse rather than
 * charge. Also the price paid that a trade-in is based on. Named to run after FreshInstallTest: it needs the installed
 * database. The pages themselves (the list, examine, the purchase screen and the confirmed purchase) are tried over HTTP
 * in tests/tooling/test_stables_offer_http.py.
 */
final class StablesOfferTest extends TestCase
{
    private const ANSWER = 'stablesofferanswer';
    private const ACCT = 987654;
    private const MODULES = ['stablesoffer', self::ANSWER];
    /** @var list<int> */
    private array $mounts = [];

    public static function setUpBeforeClass(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { return; }
        // The database wrapper installs the application's error handler when it loads, so the libraries load once, here.
        ob_start();
        foreach (['dbwrapper_pdo','constants','datacache','settings','output','modules','translator','sanitize','http','datetime','debuglog',
                  'player_mutation','stables_authority'] as $library) require_once 'lib/' . $library . '.php';
        ob_end_clean();
    }

    protected function setUp(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires installed disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect($host, getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        foreach (self::MODULES as $module) { self::assertFileDoesNotExist('modules/' . $module . '.php'); }
        copy('tests/fixtures/stables-offer/stablesoffer.php', 'modules/stablesoffer.php');
        // A second module whose answer a test sets, for answers the first never gives (a float price, a refusal that is not text).
        file_put_contents('modules/' . self::ANSWER . '.php', '<?php function ' . self::ANSWER . '_getmoduleinfo(){return ["name"=>"Answer","version"=>"1.0","author"=>"Synthetic","category"=>"Tests"];}'
            . ' function ' . self::ANSWER . '_install(){return true;} function ' . self::ANSWER . '_uninstall(){return true;}'
            . ' function ' . self::ANSWER . '_dohook($hook,$args){$GLOBALS["stablesoffer_calls"][]=$args["mountid"]; $GLOBALS["stablesoffer_args"][]=$args; return array_merge($args, $GLOBALS["stablesoffer_answer"] ?? []);}');
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['acctid' => self::ACCT, 'superuser' => 0, 'loggedin' => true,
            'location' => 'Degolburg', 'dragonkills' => 2, 'race' => 'Human']];
        $GLOBALS['translation_namespace_stack'] = [];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = 'stables.php';
        $GLOBALS['blocked_modules'] = []; $GLOBALS['unblocked_modules'] = []; $GLOBALS['block_all_modules'] = false;
        $GLOBALS['output'] = ''; $GLOBALS['navsection'] = '';
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['module_settings'] = [];
        $GLOBALS['stablesoffer_answer'] = [];
        $GLOBALS['stablesoffer_calls'] = [];
        $GLOBALS['stablesoffer_args'] = [];
        unset($GLOBALS['modulehook_queries']['stables-offer']);
    }

    protected function tearDown(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { return; }
        foreach (self::MODULES as $module) {
            @unlink('modules/' . $module . '.php');
            foreach (['module_hooks', 'module_settings', 'modules'] as $table) { db_query('DELETE FROM ' . $table . ' WHERE modulename=?', true, [$module]); }
        }
        foreach ($this->mounts as $id) { db_query('DELETE FROM mounts WHERE mountid=?', true, [$id]); }
        $this->mounts = [];
        db_query('DELETE FROM module_userprefs WHERE userid=?', true, [self::ACCT]);
        unset($GLOBALS['modulehook_queries']['stables-offer']);
    }

    /** A mount row as the stables read it. */
    private function mount(string $name, int $gold = 100, int $gems = 2, int $active = 1, string $where = 'all', int $dk = 0): array
    {
        db_query("INSERT INTO mounts (mountname,mountdesc,mountcategory,mountbuff,mountcostgems,mountcostgold,mountactive,mountforestfights,newday,recharge,partrecharge,mountfeedcost,mountlocation,mountdkcost)
            VALUES (?,'Fixture','Fixture','a:0:{}',?,?,?,0,'','','',5,?,?)", true, [$name, $gems, $gold, $active, $where, $dk]);
        $id = (int)db_query('SELECT MAX(mountid) AS id FROM mounts')[0]['id'];
        $this->mounts[] = $id;
        return db_query('SELECT * FROM mounts WHERE mountid=?', true, [$id])[0];
    }

    private function hook(string $module, array $settings = []): void
    {
        db_query('INSERT INTO modules (modulename,active,version) VALUES (?,?,?)', true, [$module, 1, '1.0']);
        db_query('INSERT INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES (?,?,?,?,?)', true,
            [$module, 'stables-offer', $module . '_dohook', '', 50]);
        foreach ($settings as $name => $value) { db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, [$module, $name, $value]); }
        $GLOBALS['module_settings'] = [];
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        unset($GLOBALS['modulehook_queries']['stables-offer']);
    }

    private function answer(array $answer): void
    {
        $GLOBALS['stablesoffer_answer'] = $answer;
        $this->hook(self::ANSWER);
    }

    public function testWithNoModuleOnTheHookAMountIsOfferedAtItsStoredPrice(): void
    {
        $mount = $this->mount('Fixture Pony');
        self::assertSame(['offered' => true, 'refused' => false, 'message' => '', 'gold' => 100, 'gems' => 2], resurrection_stables_decision($mount));
        // The stables' own rule still decides first: an inactive mount, another place's and one past the player's Dragon kills are not offered.
        foreach ([$this->mount('Fixture Idle', 10, 0, 0), $this->mount('Fixture Far', 10, 0, 1, 'Elsewhere'), $this->mount('Fixture Late', 10, 0, 1, 'all', 5)] as $row) {
            self::assertFalse(resurrection_stables_decision($row)['offered'], $row['mountname']);
        }
    }

    public function testAModuleCanHideAMountForOnePlayerAndOnlyThatPlayer(): void
    {
        $mount = $this->mount('Fixture Hidden');
        $this->hook('stablesoffer', ['hide' => (string)$mount['mountid'], 'race' => 'Troll']);
        // The module is limited to Trolls: a Human sees the mount as before.
        self::assertTrue(resurrection_stables_decision($mount)['offered']);
        $GLOBALS['session']['user']['race'] = 'Troll';
        $decision = resurrection_stables_decision($mount);
        self::assertFalse($decision['offered']);
        self::assertFalse($decision['refused']);
        self::assertSame([100, 2], [$decision['gold'], $decision['gems']]);
    }

    public function testAModuleCanRefuseAPurchaseWithItsOwnWordsAndTheWordsAreKeptAsPlainText(): void
    {
        $mount = $this->mount('Fixture Proud');
        $long = "A `4wild`0 <b>beast</b> & \"proud\"\n\t\x07" . str_repeat('x', 400);
        $this->hook('stablesoffer', ['refuse' => (string)$mount['mountid'], 'refusetext' => $long]);
        $decision = resurrection_stables_decision($mount);
        self::assertTrue($decision['offered']);
        self::assertTrue($decision['refused']);
        // Control characters and line breaks are gone and the text is cut to the limit; markup is left for the output to encode.
        self::assertStringStartsWith('A `4wild`0 <b>beast</b> & "proud" xxx', $decision['message']);
        self::assertSame(RESURRECTION_STABLES_REFUSAL_LENGTH, mb_strlen($decision['message'], 'UTF-8'));
        self::assertDoesNotMatchRegularExpression('/[\x00-\x1f]/', $decision['message']);
        // The price a refused mount shows is still its own.
        self::assertSame([100, 2], [$decision['gold'], $decision['gems']]);
    }

    public function testARefusalWithNoWordsOfItsOwnStillRefuses(): void
    {
        $mount = $this->mount('Fixture Silent');
        $this->answer(['refuse' => true]);
        self::assertSame(['offered' => true, 'refused' => true, 'message' => '', 'gold' => 100, 'gems' => 2], resurrection_stables_decision($mount));
    }

    public function testAModuleCanChangeThePrice(): void
    {
        $mount = $this->mount('Fixture Cheap');
        $this->hook('stablesoffer', ['reprice' => (string)$mount['mountid'], 'gold' => '60', 'gems' => '0']);
        self::assertSame(['offered' => true, 'refused' => false, 'message' => '', 'gold' => 60, 'gems' => 0], resurrection_stables_decision($mount));
    }

    /** The answers a module may give for the price, by the name the data set carries (a float is not written into a data set's name). */
    private static function answerNamed(string $name): array
    {
        return match ($name) {
            'a whole number as a float' => ['gold' => 90.0, 'gems' => 1.0],
            'a number as text' => ['gold' => '90', 'gems' => '0'],
            'free' => ['gold' => 0, 'gems' => 0],
            'the largest price' => ['gold' => 2147483647],
            'a fraction' => ['gold' => 90.5],
            'a price from rounding left unrounded' => ['gold' => 100 * 1.1],
            'negative' => ['gems' => -1],
            'too large' => ['gold' => 2147483648],
            'text' => ['gold' => 'cheap'],
            'a number with a sign as text' => ['gold' => '+90'],
            'a true' => ['gems' => true],
            'not a number' => ['gold' => NAN],
            'an array' => ['gold' => [90]],
        };
    }

    /** @return array<string, array{0: string, 1: ?array{0: int, 1: int}}> the answer's name, and the price charged or null when it refuses */
    public static function answers(): array
    {
        return [
            'a whole number as a float' => ['a whole number as a float', [90, 1]],
            'a number as text' => ['a number as text', [90, 0]],
            'free' => ['free', [0, 0]],
            'the largest price' => ['the largest price', [2147483647, 2]],
            'a fraction' => ['a fraction', null],
            'a price from rounding left unrounded' => ['a price from rounding left unrounded', null],
            'negative' => ['negative', null],
            'too large' => ['too large', null],
            'text' => ['text', null],
            'a number with a sign as text' => ['a number with a sign as text', null],
            'a true' => ['a true', null],
            'not a number' => ['not a number', null],
            'an array' => ['an array', null],
        ];
    }

    /**
     * @param ?array{0: int, 1: int} $price the price charged, or null when the answer refuses
     */
    #[DataProvider('answers')]
    public function testAPriceThatIsNotAWholeNumberRefusesInsteadOfChargingSomethingElse(string $name, ?array $price): void
    {
        $mount = $this->mount('Fixture Odd');
        $this->answer(self::answerNamed($name));
        $decision = resurrection_stables_decision($mount);
        self::assertTrue($decision['offered']);
        if ($price === null) {
            self::assertTrue($decision['refused']);
            self::assertSame([100, 2], [$decision['gold'], $decision['gems']], 'The mount is shown at its own price.');
        } else {
            self::assertFalse($decision['refused']);
            self::assertSame($price, [$decision['gold'], $decision['gems']]);
        }
    }

    public function testHideWinsOverEverythingElseAndAnswersAreReadAsTheyComeBack(): void
    {
        $mount = $this->mount('Fixture Both');
        $this->answer(['hide' => 1, 'refuse' => 'No.', 'gold' => 5]);
        $decision = resurrection_stables_decision($mount);
        self::assertSame(['offered' => false, 'refused' => false, 'message' => '', 'gold' => 100, 'gems' => 2], $decision);
    }

    public function testTheHookIsNotAskedAboutAMountTheStablesDoNotOfferAndNoAnswerMakesOneOffered(): void
    {
        $this->answer(['hide' => false, 'refuse' => '']);
        $off = [$this->mount('Fixture Idle', 10, 0, 0), $this->mount('Fixture Far', 10, 0, 1, 'Elsewhere'), $this->mount('Fixture Late', 10, 0, 1, 'all', 5)];
        foreach ($off as $row) { self::assertFalse(resurrection_stables_decision($row)['offered'], $row['mountname']); }
        self::assertSame([], $GLOBALS['stablesoffer_calls'], 'The hook only sees mounts the stables themselves offer.');
        $on = $this->mount('Fixture On');
        self::assertTrue(resurrection_stables_decision($on)['offered']);
        self::assertSame([(int)$on['mountid']], $GLOBALS['stablesoffer_calls']);
    }

    public function testTheHookIsGivenTheMountThePlayerAndThePrice(): void
    {
        $mount = $this->mount('Fixture Seen', 55, 3);
        $this->answer([]);
        resurrection_stables_decision($mount);
        self::assertCount(1, $GLOBALS['stablesoffer_args']);
        self::assertSame(['mountid' => (int)$mount['mountid'], 'mount' => $mount, 'acctid' => self::ACCT, 'hide' => false, 'refuse' => '', 'gold' => 55, 'gems' => 3],
            $GLOBALS['stablesoffer_args'][0]);
    }

    public function testATradeInIsBasedOnWhatThePlayerPaid(): void
    {
        $mount = $this->mount('Fixture Kept', 300, 2);
        $id = (int)$mount['mountid'];
        // Nothing kept (a player who bought before the price was kept): two-thirds of the stored price, as before. round(300x2/3) = 200, round(2x2/3) = 1.
        self::assertSame([200, 1], resurrection_stables_tradein($mount));
        // Bought for 150 gold and 0 gems: two-thirds of that, 100 and 0.
        resurrection_stables_paid_store(self::ACCT, $id, 150, 0);
        self::assertSame([150, 0], resurrection_stables_paid(self::ACCT, $id));
        self::assertSame([100, 0], resurrection_stables_tradein($mount));
        // Kept for another mount, it is not this mount's price.
        self::assertNull(resurrection_stables_paid(self::ACCT, $id + 1));
        // Bought again at another price: the last one counts.
        resurrection_stables_paid_store(self::ACCT, $id, 450, 3);
        self::assertSame([300, 2], resurrection_stables_tradein($mount));
        // Sold: it is forgotten.
        resurrection_stables_paid_clear(self::ACCT);
        self::assertNull(resurrection_stables_paid(self::ACCT, $id));
        self::assertSame([200, 1], resurrection_stables_tradein($mount));
    }

    /** @return array<string, array{0: string}> */
    public static function unusablePaid(): array
    {
        return [
            'not JSON' => ['gold=150'],
            'an unknown version' => ['{"v":2,"mount":%d,"gold":150,"gems":0}'],
            'text for a price' => ['{"v":1,"mount":%d,"gold":"150","gems":0}'],
            'a fraction' => ['{"v":1,"mount":%d,"gold":1.5,"gems":0}'],
            'a negative price' => ['{"v":1,"mount":%d,"gold":-150,"gems":0}'],
            'too large' => ['{"v":1,"mount":%d,"gold":2147483648,"gems":0}'],
            'a missing price' => ['{"v":1,"mount":%d,"gold":150}'],
            'a list' => ['[1,2,3]'],
            'far too long' => ['{"v":1,"mount":%d,"gold":150,"gems":0,"note":"' . '+++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++"}'],
        ];
    }

    #[DataProvider('unusablePaid')]
    public function testAPriceKeptInAnyOtherShapeIsIgnored(string $stored): void
    {
        $mount = $this->mount('Fixture Odd Record', 300, 2);
        db_query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', true,
            [RESURRECTION_STABLES_MODULE, RESURRECTION_STABLES_SETTING, self::ACCT, sprintf($stored, $mount['mountid'])]);
        self::assertNull(resurrection_stables_paid(self::ACCT, (int)$mount['mountid']));
        self::assertSame([200, 1], resurrection_stables_tradein($mount));
    }
}
