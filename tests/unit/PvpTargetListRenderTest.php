<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 155 (issue #38): the PvP target list as it renders. It lists the levels two below to two above the
 * player (what setup_target() lets an attack cross), leaves out the players who were attacked a moment ago and the players
 * carrying almost no gold unless the viewer asks for them, says how many it hid, never prints gold, and shows Dag
 * Durnick's open bounty beside a name with a link to list only the bounties and one to put the largest first, only while
 * Dag is active and someone listed has one. The inn's list is the same function. Named to run after FreshInstallTest: it
 * needs the installed database.
 */
final class PvpTargetListRenderTest extends TestCase
{
    private const LONG_AGO = '2020-01-01 00:00:00';
    private int $me = 0;
    /** @var list<int> */
    private array $made = [];
    private ?string $dagActive = null;
    /** @var array<string,?string> */
    private array $settings = [];

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        foreach (['dbwrapper_pdo','constants','datacache','settings','output','modules','translator','sanitize','http','datetime','e_rand','buffs',
                  'tempstat','holiday_texts','debuglog','addnews','arrayutil','player_mutation','accounts'] as $library) require_once 'lib/' . $library . '.php';
        require_once 'modules/dag/security.php';
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        require_once 'lib/pvplist.php';
        $user = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0];
        $this->me = (int)$user['acctid'];
        $GLOBALS['baseaccount'] = $user;
        $user['level'] = 5;
        $user['location'] = LOCATION_FIELDS;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'bufflist' => [], 'allowednavs' => [], 'debug' => ''];
        $GLOBALS['session']['user']['prefs'] = [];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack',
                  'blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['SCRIPT_NAME'] = 'pvp.php';
        $GLOBALS['REQUEST_URI'] = 'pvp.php';
        $GLOBALS['output'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        // pvplist.php was loaded inside a function, so the attack cutoff its top lines make is set here.
        $GLOBALS['pvptimeout'] = date('Y-m-d H:i:s', strtotime('-600 seconds'));
        $_GET = [];
        $_SERVER['REQUEST_URI'] = 'pvp.php';
        $_SERVER['SCRIPT_NAME'] = 'pvp.php';
        translator_setup();
        $this->dagActive = db_query('SELECT active FROM modules WHERE modulename=?', true, ['dag'])[0]['active'];
        $this->setting('pvpminpurse', '25');
    }

    protected function tearDown(): void
    {
        foreach ($this->made as $id) {
            db_query('DELETE FROM bounty WHERE target=? OR setter=? OR winner=?', true, [$id, $id, $id]);
            db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$id]);
            db_query('DELETE FROM accounts WHERE acctid=?', true, [$id]);
        }
        $this->made = [];
        foreach ($this->settings as $name => $value) {
            db_query('DELETE FROM settings WHERE setting=?', true, [$name]);
            if ($value !== null) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$name, $value]);
        }
        $this->settings = [];
        db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$this->dagActive, 'dag']);
        $GLOBALS['settings'] = null;
        $_GET = [];
    }

    private function setting(string $name, string $value): void
    {
        if (!array_key_exists($name, $this->settings)) {
            $rows = db_query('SELECT value FROM settings WHERE setting=?', true, [$name]);
            $this->settings[$name] = $rows ? (string)$rows[0]['value'] : null;
        }
        db_query('DELETE FROM settings WHERE setting=?', true, [$name]);
        db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$name, $value]);
        $GLOBALS['settings'] = null;
    }

    /** A player the list may offer: old enough, alive, signed out, level 5 and carrying 500 gold unless the test says otherwise. */
    private function player(string $name, array $set = []): int
    {
        $id = resurrection_insert_account($name, $GLOBALS['baseaccount']['password'], '');
        $this->made[] = $id;
        $set += ['name' => $name, 'level' => 5, 'age' => 20, 'gold' => 500, 'alive' => 1, 'loggedin' => 0, 'location' => LOCATION_FIELDS,
            'pvpflag' => self::LONG_AGO, 'locked' => 0, 'slaydragon' => 0];
        foreach ($set as $column => $value) db_query('UPDATE accounts SET `' . $column . '`=? WHERE acctid=?', true, [$value, $id]);
        return $id;
    }

    private function bounty(int $amount, int $target, string $date = '2020-01-01 00:00:00', int $status = 0): void
    {
        db_query('INSERT INTO bounty (amount,target,setter,setdate,status,winner,windate) VALUES (?,?,?,?,?,?,?)', true,
            [$amount, $target, 0, $date, $status, 0, $status ? '2020-01-02 00:00:00' : null]);
    }

    private function dag(bool $on): void
    {
        db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$on ? 1 : 0, 'dag']);
        $GLOBALS['modulehook_queries'] = [];
    }

    /** The list as one page prints it for a request with these query values. */
    private function render(array $get = [], string $uri = 'pvp.php', ?string $location = null): string
    {
        $_GET = $get;
        $_SERVER['REQUEST_URI'] = $uri . ($get === [] ? '' : (str_contains($uri, '?') ? '&' : '?') . http_build_query($get));
        $GLOBALS['output'] = '';
        $GLOBALS['navbysection'] = [];
        $GLOBALS['session']['allowednavs'] = [];
        if ($location === null) pvplist(); else pvplist($location, 'pvp.php', '?act=attack&inn=1');
        return $GLOBALS['output'];
    }

    /** @return list<string> the texts of the links the list put under "Who is listed" (a text with a count is its sprintf'd form) */
    private function links(): array
    {
        $texts = [];
        foreach ($GLOBALS['navbysection']['Who is listed'] ?? [] as $nav) {
            $text = $nav[0];
            $texts[] = is_array($text) ? sprintf(...$text) : $text;
        }
        return $texts;
    }

    /** @return list<string> the addresses of the same links, in order */
    private function addresses(): array
    {
        return array_map(static fn (array $nav): string => (string)$nav[1], $GLOBALS['navbysection']['Who is listed'] ?? []);
    }

    public function testTheListReachesTwoLevelsBelowAndTwoAbove(): void
    {
        foreach ([2 => 'Tlalevtwo', 3 => 'Tlalevthree', 4 => 'Tlalevfour', 6 => 'Tlalevsix', 7 => 'Tlalevseven', 8 => 'Tlalevright'] as $level => $name) {
            $this->player($name, ['level' => $level]);
        }
        $page = $this->render();
        foreach (['Tlalevthree', 'Tlalevfour', 'Tlalevsix', 'Tlalevseven'] as $shown) self::assertStringContainsString($shown, $page, $shown);
        foreach (['Tlalevtwo', 'Tlalevright'] as $outside) self::assertStringNotContainsString($outside, $page, $outside . ' is more than two levels away');
        self::assertStringNotContainsString('more are hidden', $page, 'a level out of range is not a hidden player');
    }

    public function testThePlayersAttackedJustNowAreHiddenUntilTheViewerAsks(): void
    {
        $this->player('Tlafresh');
        $this->player('Tlabusy', ['pvpflag' => date('Y-m-d H:i:s')]);
        $page = $this->render();
        self::assertStringContainsString('Tlafresh', $page);
        self::assertStringNotContainsString('Tlabusy', $page);
        self::assertStringContainsString('1 more is hidden.', $page);
        self::assertSame(['Show those attacked too recently (1)'], $this->links());
        self::assertSame(['pvp.php?recent=1'], $this->addresses());
        // Asked for, the player is listed as one nobody can attack just now.
        $page = $this->render(['recent' => '1']);
        self::assertStringContainsString('Tlabusy', $page);
        self::assertStringContainsString('Attacked too recently', $page);
        self::assertStringNotContainsString('more are hidden', $page);
        self::assertStringNotContainsString('more is hidden', $page);
        self::assertSame(['Hide those attacked too recently'], $this->links());
        self::assertSame(['pvp.php'], $this->addresses(), 'the link back drops the value');
    }

    public function testThePlayersWithAlmostNoGoldAreHiddenUntilTheViewerAsksAndNoGoldIsEverPrinted(): void
    {
        $this->setting('pvpminpurse', '5000');
        $this->player('Tlarich', ['gold' => 99813]);
        $this->player('Tlapoor', ['gold' => 4217]);
        $this->player('Tlapoortoo', ['gold' => 0]);
        foreach ([[], ['purse' => '1'], ['purse' => '1', 'recent' => '1']] as $get) {
            $page = $this->render($get);
            self::assertStringContainsString('Tlarich', $page);
            foreach (['99813', '99,813', '4217', '4,217'] as $gold) self::assertStringNotContainsString($gold, $page, 'no gold on the page: ' . $gold);
            self::assertStringNotContainsString('gold', strtolower($page), 'the page names no gold');
        }
        $page = $this->render();
        self::assertStringNotContainsString('Tlapoor', $page);
        self::assertStringContainsString('2 more are hidden.', $page);
        self::assertSame(['Show those with almost no gold (2)'], $this->links());
        $page = $this->render(['purse' => '1']);
        self::assertStringContainsString('Tlapoor', $page);
        self::assertStringContainsString('Tlapoortoo', $page);
        self::assertSame(['Hide those with almost no gold'], $this->links());
        foreach ($GLOBALS['navbysection'] as $entries) foreach ($entries as $nav) {
            self::assertDoesNotMatchRegularExpression('/\d{4}/', is_array($nav[0]) ? implode(' ', $nav[0]) : (string)$nav[0]);
        }
    }

    public function testThePurseSettingDecidesWhoIsLightAndZeroLeavesNobodyOut(): void
    {
        $this->player('Tlaedge', ['gold' => 25]);
        $this->player('Tlajustunder', ['gold' => 24]);
        $this->player('Tlanothing', ['gold' => 0]);
        $page = $this->render();
        self::assertStringContainsString('Tlaedge', $page, 'the setting itself is not light');
        self::assertStringNotContainsString('Tlajustunder', $page);
        self::assertStringNotContainsString('Tlanothing', $page);
        $this->setting('pvpminpurse', '0');
        $page = $this->render();
        foreach (['Tlaedge', 'Tlajustunder', 'Tlanothing'] as $name) self::assertStringContainsString($name, $page, $name);
        self::assertSame([], $this->links(), 'nothing is hidden and nothing offered');
        $this->setting('pvpminpurse', '100000000');
        $this->player('Tlarichest', ['gold' => 100000]);
        $page = $this->render();
        self::assertStringContainsString('Tlarichest', $page);
        self::assertStringNotContainsString('Tlaedge', $page, 'a stored value above the bound is read as 100000: a purse of 25 is light');
    }

    public function testAPlayerBothRecentAndLightIsHiddenUntilBothAreAskedFor(): void
    {
        $this->player('Tlaboth', ['gold' => 3, 'pvpflag' => date('Y-m-d H:i:s')]);
        self::assertStringNotContainsString('Tlaboth', $this->render());
        self::assertStringNotContainsString('Tlaboth', $this->render(['recent' => '1']));
        self::assertStringNotContainsString('Tlaboth', $this->render(['purse' => '1']));
        self::assertStringContainsString('Tlaboth', $this->render(['recent' => '1', 'purse' => '1']));
        // The addresses of the links keep the other choice.
        $this->render(['purse' => '1']);
        self::assertSame(['pvp.php?recent=1&purse=1', 'pvp.php'], $this->addresses());
    }

    public function testThePlayersElsewhereAreCountedOnlyWhenTheListWouldShowThem(): void
    {
        $this->player('Tlahere');
        $this->player('Tlafar', ['location' => 'Elsewhere Hold']);
        $this->player('Tlafarbusy', ['location' => 'Elsewhere Hold', 'pvpflag' => date('Y-m-d H:i:s')]);
        $this->player('Tlafarpoor', ['location' => 'Elsewhere Hold', 'gold' => 1]);
        $page = $this->render();
        $text = preg_replace('/\s+/', ' ', strip_tags($page));
        self::assertStringContainsString('There is 1 person sleeping in Elsewhere Hold', $text);
        self::assertStringNotContainsString('more are hidden', $page, 'hidden players elsewhere are not part of the count for this place');
        self::assertStringNotContainsString('Tlafar', $page, 'the people elsewhere are never listed');
        $page = $this->render(['recent' => '1', 'purse' => '1']);
        self::assertStringContainsString('There are 3 people sleeping in Elsewhere Hold', preg_replace('/\s+/', ' ', strip_tags($page)));
    }

    public function testTheInnListFollowsTheSameRules(): void
    {
        $inn = getsetting('innname', LOCATION_INN);
        $this->player('Tlainnlow', ['level' => 3, 'location' => $inn]);
        $this->player('Tlainntoolow', ['level' => 2, 'location' => $inn]);
        $this->player('Tlainnbusy', ['location' => $inn, 'pvpflag' => date('Y-m-d H:i:s')]);
        $this->player('Tlainnpoor', ['location' => $inn, 'gold' => 2]);
        $this->player('Tlainnfield');
        $uri = 'inn.php?op=bartender&act=listupstairs';
        $page = $this->render([], $uri, $inn);
        self::assertStringContainsString('Tlainnlow', $page);
        foreach (['Tlainntoolow', 'Tlainnbusy', 'Tlainnpoor', 'Tlainnfield'] as $name) self::assertStringNotContainsString($name, $page, $name);
        self::assertStringContainsString('2 more are hidden.', $page);
        self::assertStringContainsString('pvp.php?act=attack&inn=1&name=', $GLOBALS['output'], 'the attack link still goes to the inn fight');
        self::assertSame(['Show those attacked too recently (1)', 'Show those with almost no gold (1)'], $this->links());
        self::assertSame([$uri . '&recent=1', $uri . '&purse=1'], $this->addresses());
        $page = $this->render(['recent' => '1', 'purse' => '1'], $uri, $inn);
        foreach (['Tlainnlow', 'Tlainnbusy', 'Tlainnpoor'] as $name) self::assertStringContainsString($name, $page, $name);
        self::assertSame(['Hide those attacked too recently', 'Hide those with almost no gold'], $this->links());
    }

    public function testDagsOpenBountyShowsBesideANameWithAFilterAndASort(): void
    {
        $this->dag(true);
        $low = $this->player('Tlalowbounty', ['level' => 6]);
        $high = $this->player('Tlahighbounty', ['level' => 4]);
        $none = $this->player('Tlanobounty', ['level' => 5]);
        $won = $this->player('Tlawonbounty', ['level' => 5]);
        $later = $this->player('Tlalaterbounty', ['level' => 5]);
        $this->bounty(300, $low);
        $this->bounty(200, $low);
        $this->bounty(900, $high);
        $this->bounty(777, $won, '2020-01-01 00:00:00', 2);
        $this->bounty(666, $later, date('Y-m-d H:i:s', strtotime('+2 days')));
        $page = $this->render();
        self::assertStringContainsString('Bounty', $page);
        self::assertMatchesRegularExpression('/<td>\s*Bounty\s*<\/td>/', $page, 'a column of its own');
        self::assertMatchesRegularExpression('/colLtYellow[^>]*>500</', $page, 'the open bounties on one player are added');
        self::assertMatchesRegularExpression('/colLtYellow[^>]*>900</', $page);
        foreach (['777', '666'] as $number) self::assertStringNotContainsString($number, $page, 'a bounty already won or not yet in force is no price on a head');
        self::assertSame(['Bounties only', 'Biggest bounty first'], $this->links());
        // The usual order is level, the highest first: Tlalowbounty (6) before Tlahighbounty (4).
        self::assertLessThan(strpos($page, 'Tlahighbounty'), strpos($page, 'Tlalowbounty'));
        // Sorted by bounty, the 900 comes first.
        $page = $this->render(['sort' => 'bounty']);
        self::assertLessThan(strpos($page, 'Tlalowbounty'), strpos($page, 'Tlahighbounty'));
        self::assertSame(['Bounties only', 'Back to the usual order'], $this->links());
        self::assertSame(['pvp.php?only=bounty&sort=bounty', 'pvp.php'], $this->addresses());
        // Narrowed to the bounties.
        $page = $this->render(['only' => 'bounty']);
        self::assertStringContainsString('Tlalowbounty', $page);
        self::assertStringContainsString('Tlahighbounty', $page);
        foreach (['Tlanobounty', 'Tlawonbounty', 'Tlalaterbounty'] as $name) self::assertStringNotContainsString($name, $page, $name);
        self::assertStringContainsString('3 more are hidden.', $page);
        self::assertSame(['Show everyone', 'Biggest bounty first'], $this->links());
        self::assertSame(['pvp.php', 'pvp.php?only=bounty&sort=bounty'], $this->addresses());
    }

    public function testThereIsNoBountyColumnWithoutDagOrWithoutAnOpenBounty(): void
    {
        $target = $this->player('Tlabountied');
        $this->player('Tlaplain');
        $this->bounty(450, $target);
        $this->dag(false);
        $page = $this->render(['only' => 'bounty', 'sort' => 'bounty']);
        self::assertStringNotContainsString('Bounty', $page);
        self::assertStringNotContainsString('450', $page);
        self::assertStringContainsString('Tlaplain', $page, 'a narrowing no module offers is ignored, not an empty list');
        self::assertSame([], $this->links());
        $this->dag(true);
        self::assertStringContainsString('450', $this->render());
        // Active, but nobody listed has an open bounty: the bounty already won and the one still to come are not shown.
        db_query('DELETE FROM bounty WHERE target=?', true, [$target]);
        $this->bounty(450, $target, '2020-01-01 00:00:00', 1);
        $this->bounty(125, $target, date('Y-m-d H:i:s', strtotime('+3 days')));
        $page = $this->render(['only' => 'bounty']);
        self::assertStringNotContainsString('Bounty', $page);
        self::assertStringContainsString('Tlaplain', $page);
        self::assertSame([], $this->links());
    }

    public function testABountyOnAHiddenPlayerDoesNotMakeAColumn(): void
    {
        $this->dag(true);
        $busy = $this->player('Tlabusybounty', ['pvpflag' => date('Y-m-d H:i:s')]);
        $this->player('Tlaplainer');
        $this->bounty(450, $busy);
        $page = $this->render();
        self::assertStringNotContainsString('Bounty', $page);
        self::assertSame(['Show those attacked too recently (1)'], $this->links());
        $page = $this->render(['recent' => '1']);
        self::assertStringContainsString('Bounty', $page);
        self::assertStringContainsString('450', $page);
    }

    public function testTheListWritesItsLinksUnderOneHeadingAndLeavesTheNavSectionAsItWas(): void
    {
        $this->player('Tlahere');
        $this->player('Tlabusy', ['pvpflag' => date('Y-m-d H:i:s')]);
        $GLOBALS['navsection'] = 'Earlier section';
        $this->render();
        self::assertSame('Earlier section', $GLOBALS['navsection'], 'what is added after the list lands where it would have');
        self::assertArrayHasKey('Who is listed', $GLOBALS['navbysection']);
    }
}
