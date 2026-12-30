<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\IronmanState;

/**
 * Ironman mode at work in the game's code (Maintenance task 151, issue #41; lib/ironman.php), on the installed database
 * FreshInstallTest leaves, which the whole database is saved before each test and put back exactly after. The rules alone
 * are IronmanStateTest, and the pages are tests/tooling/test_ironman_http.py.
 *
 * Covered: the request-start hold (lib/common.php's choke point: a held character stays at 0 hitpoints whatever raised them),
 * the new day's counting and its messages, the new character (what is reset, what stays, the run recorded, the clan handed
 * on, the module data gone), what refuses it, and that a deleted account's runs and a game reset's runs go.
 */
final class IronmanModeTest extends TestCase
{
    private const HASH = '$2y$10$abcdefghijklmnopqrstuuAbCdEfGhIjKlMnOpQrStUvWxYz01234';

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'installer/fresh_install', 'upgrade', 'addnews', 'holiday_texts'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
        require_once __DIR__ . '/../support/database_snapshot.php';
        require_once __DIR__ . '/../support/database_save.php';
    }

    private function connect(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        self::assertSame('current', resurrection_database_state());
        require_once 'lib/accounts.php';
        require_once 'lib/game_reset.php';
        require_once 'lib/charcleanup.php';
        require_once 'lib/player_mutation.php';
        require_once 'lib/ironman.php';
        // The libraries were loaded inside a function, so their own globals are set here.
        $GLOBALS['translation_namespace_stack'] = [];
        // 'notranslate' keeps translate() from loading a language: the LANGUAGE constant stays undefined, as translator_setup() in other tests defines it.
        $GLOBALS['translation_namespace'] = 'notranslate';
        $GLOBALS['REQUEST_URI'] = 'prefs.php';
        $GLOBALS['blocked_modules'] = []; $GLOBALS['unblocked_modules'] = []; $GLOBALS['block_all_modules'] = false;
        $GLOBALS['navsection'] = '';
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['module_prefs'] = [];
        $GLOBALS['module_settings'] = [];
        $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['navschema'] = [];
        $GLOBALS['navbysection'] = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = null;
        unset($GLOBALS['session']);
    }

    /**
     * The realm's two settings, as getsetting() reads them: the stored settings with these over them. A settings array of just
     * these would make getsetting() store the default of every other setting it is asked for, such as the charset.
     */
    private static function realm(int $mode, int $days = 1): void
    {
        $GLOBALS['settings'] = null;
        loadsettings();
        $GLOBALS['settings'] = ['ironmanmode' => (string)$mode, 'ironmanreturndays' => (string)$days, 'deathoverlord' => 'Ramius', 'enabletranslation' => '0'] + $GLOBALS['settings'];
    }

    private static function one(string $sql, array $parameters = []): mixed
    {
        $row = db_query($sql, true, $parameters)[0] ?? null;
        return $row === null ? null : array_values($row)[0];
    }

    /** @return array<string, mixed> a row of the account, keyed by column */
    private static function account(int $id): array
    {
        return db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0] ?? [];
    }

    /** @return array<string, int> the fixture's accounts by login: a clan leader who is an Ironman, a member who stays, a bystander */
    private static function fixture(): array
    {
        foreach (['accounts', 'accounts_output', 'news', 'dragon_chronicle', 'module_userprefs', 'clans', 'ironman_runs'] as $table) {
            db_query("DELETE FROM $table");
        }
        db_query("INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (7,'The Iron Order','IRN','motd','desc',0,0,'')");
        $ids = [];
        foreach ([
            // login => [level, dragonkills, clanid, clanrank, age, ironman]
            'ironalice' => [15, 3, 7, CLAN_LEADER, 42, 1],
            'ironbob' => [10, 1, 7, CLAN_MEMBER, 9, 0],
            'ironcarl' => [4, 0, 0, 0, 2, 0],
        ] as $login => [$level, $dk, $clan, $rank, $age, $ironman]) {
            db_query('INSERT INTO accounts (login,name,title,password,emailaddress,superuser,level,dragonkills,gold,gems,goldinbank,charm,hashorse,bufflist,'
                . 'companions,dragonpoints,experience,hitpoints,maxhitpoints,turns,sex,specialty,race,clanid,clanrank,regdate,laston,weapon,armor,'
                . 'weaponvalue,armorvalue,attack,defense,pk,pvpflag,marriedto,bio,donation,age,ironman,prefs,lasthit) VALUES (' . implode(',', array_fill(0, 42, '?')) . ')', true,
                [$login, "Champion $login", 'Champion', self::HASH, "$login@example.invalid", 0, $level, $dk, 9999, 12, 777, 44, 1,
                    serialize(['x' => ['name' => 'Buff']]), serialize([['name' => 'Mercenary']]), serialize(['str', 'str']), 5000 + $level, 99, 120, 3, 1, 'MP', 'Troll',
                    $clan, $rank, '2026-01-02 03:04:05', '2026-12-01 10:00:00', 'Big Axe', 'Plate', 500, 600, 20, 25, 3, '2026-12-01 10:00:00', 0, 'my bio', 25,
                    $age, $ironman, serialize(['language' => 'en']), '2026-12-01 10:00:00']);
            $ids[$login] = (int)db_insert_id();
            db_query('INSERT INTO accounts_output (acctid,output) VALUES (?,?) ON DUPLICATE KEY UPDATE output=VALUES(output)', true, [$ids[$login], '<p>old page</p>']);
        }
        db_query('UPDATE accounts SET marriedto=? WHERE login=?', true, [$ids['ironalice'], 'ironbob']);
        foreach ([['ironalice', 'ironalice'], ['ironbob', 'ironbob']] as [$login]) {
            db_query('INSERT INTO dragon_chronicle (acctid,dk,killed,gameday,days,fights,deaths,hit,gold,partial) VALUES (?,1,?,1,1,1,1,1,1,0)', true, [$ids[$login], time()]);
        }
        foreach ([['contracts', 'ironpref', 'ironalice'], ['drinks', 'canedit', 'ironalice'], ['drinks', 'drunkeness', 'ironalice'], ['contracts', 'ironpref', 'ironbob']] as [$module, $setting, $login]) {
            db_query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', true, [$module, $setting, $ids[$login], '1']);
        }
        return $ids;
    }

    private static function sessionOf(array $user, bool $loggedin = true): void
    {
        $GLOBALS['session'] = ['loggedin' => $loggedin, 'user' => $user + ['superuser' => 0]];
        $GLOBALS['output'] = '';
    }

    public function testTheHoldPutsAHeldCharacterBackAtZeroHitpointsWhateverRaisedThem(): void
    {
        $this->connect();
        self::realm(IronmanState::CHOICE, 3);
        // An Ironman at 0 hitpoints is marked at the request that sees it.
        self::sessionOf(['ironman' => '1', 'ironmandead' => '0', 'ironmandays' => '5', 'hitpoints' => '0']);
        resurrection_ironman_hold();
        self::assertSame(['1', 1, 0], [$GLOBALS['session']['user']['ironman'], $GLOBALS['session']['user']['ironmandead'], $GLOBALS['session']['user']['ironmandays']]);
        // Then a module, an item, a potion or a staff edit raises the hitpoints: it is put back, so lib/common.php's recompute leaves it dead.
        $GLOBALS['session']['user']['hitpoints'] = '88';
        resurrection_ironman_hold();
        self::assertSame(0, $GLOBALS['session']['user']['hitpoints']);
        // The player who is not an Ironman is not held, and a request that is not signed in does nothing.
        self::sessionOf(['ironman' => '0', 'ironmandead' => '0', 'ironmandays' => '0', 'hitpoints' => '0']);
        resurrection_ironman_hold();
        self::assertSame(['0', '0'], [$GLOBALS['session']['user']['ironman'], $GLOBALS['session']['user']['ironmandead']]);
        self::sessionOf(['ironman' => '1', 'ironmandead' => '0', 'ironmandays' => '0', 'hitpoints' => '0'], false);
        resurrection_ironman_hold();
        self::assertSame('0', $GLOBALS['session']['user']['ironmandead']);
        // A session from before the columns (no key) is left as it is, with no notice.
        self::sessionOf(['hitpoints' => '0']);
        resurrection_ironman_hold();
        self::assertSame(['hitpoints' => '0', 'superuser' => 0], $GLOBALS['session']['user']);
        // With the mode off nobody is held and a left-over mark goes once the character lives.
        self::realm(IronmanState::OFF);
        self::sessionOf(['ironman' => '1', 'ironmandead' => '1', 'ironmandays' => '2', 'hitpoints' => '30']);
        resurrection_ironman_hold();
        self::assertSame([0, 0, '30'], [$GLOBALS['session']['user']['ironmandead'], $GLOBALS['session']['user']['ironmandays'], $GLOBALS['session']['user']['hitpoints']]);
    }

    public function testTheHoldMarksAndZeroesADeadIronmanWhoseDeathLeftHitpointsBehind(): void
    {
        $this->connect();
        self::realm(IronmanState::CHOICE, 3);
        // Dead (alive 0) with 5 hitpoints and no mark: lib/common.php's recompute would make it alive again at once, so the hold sees the stored alive.
        self::sessionOf(['ironman' => '1', 'alive' => '0', 'ironmandead' => '0', 'ironmandays' => '0', 'hitpoints' => '5']);
        resurrection_ironman_hold();
        self::assertSame([1, 0, 0], [$GLOBALS['session']['user']['ironmandead'], $GLOBALS['session']['user']['ironmandays'], $GLOBALS['session']['user']['hitpoints']]);
        // The same character alive is left alone.
        self::sessionOf(['ironman' => '1', 'alive' => '1', 'ironmandead' => '0', 'ironmandays' => '0', 'hitpoints' => '5']);
        resurrection_ironman_hold();
        self::assertSame(['0', '5'], [$GLOBALS['session']['user']['ironmandead'], $GLOBALS['session']['user']['hitpoints']]);
    }

    public function testTheNewDayCountsTheDaysTellsThePlayerAndLetsTheCharacterGoOnTheLastOne(): void
    {
        $this->connect();
        self::realm(IronmanState::CHOICE, 3);
        self::sessionOf(['ironman' => '1', 'ironmandead' => '1', 'ironmandays' => '0', 'hitpoints' => '0', 'alive' => '0']);
        self::assertTrue(resurrection_ironman_new_day());
        self::assertSame(1, $GLOBALS['session']['user']['ironmandays']);
        self::assertStringContainsString('2 more new days must pass', (string)$GLOBALS['output']);
        $GLOBALS['output'] = '';
        self::assertTrue(resurrection_ironman_new_day());
        self::assertSame(2, $GLOBALS['session']['user']['ironmandays']);
        self::assertStringContainsString('1 more new day must pass', (string)$GLOBALS['output']);
        // The third new day brings it back: the hold ends, and the caller resurrects it as for anyone.
        $GLOBALS['output'] = '';
        self::assertFalse(resurrection_ironman_new_day());
        self::assertSame([0, 0], [$GLOBALS['session']['user']['ironmandead'], $GLOBALS['session']['user']['ironmandays']]);
        self::assertSame('', (string)$GLOBALS['output']);
        // The next new day, with the character alive and not marked, does nothing.
        self::assertFalse(resurrection_ironman_new_day());
        // Hard mode: dead for good, and told so.
        self::realm(IronmanState::CHOICE, 0);
        self::sessionOf(['ironman' => '1', 'ironmandead' => '1', 'ironmandays' => '7', 'hitpoints' => '0', 'alive' => '0']);
        self::assertTrue(resurrection_ironman_new_day());
        self::assertStringContainsString('holds you for good', (string)$GLOBALS['output']);
        self::assertSame(8, $GLOBALS['session']['user']['ironmandays']);
        // One day means the very next new day: it is not held at all.
        self::realm(IronmanState::EVERYONE, 1);
        self::sessionOf(['ironman' => '0', 'ironmandead' => '1', 'ironmandays' => '0', 'hitpoints' => '0', 'alive' => '0']);
        self::assertFalse(resurrection_ironman_new_day());
        self::assertSame(0, $GLOBALS['session']['user']['ironmandead']);
        // Not Ironman: not held.
        self::realm(IronmanState::CHOICE, 5);
        self::sessionOf(['ironman' => '0', 'ironmandead' => '1', 'ironmandays' => '0', 'hitpoints' => '0', 'alive' => '0']);
        self::assertFalse(resurrection_ironman_new_day());
    }

    public function testTheMarkIsALabelledBadgeNotAColour(): void
    {
        $this->connect();
        self::sessionOf([]);
        $mark = resurrection_ironman_mark();
        self::assertStringContainsString('>Ironman</span>', $mark);
        self::assertStringContainsString('class="rz-badge rz-ironman-mark"', $mark);
        self::assertSame('', resurrection_ironman_mark_for(['ironman' => '0']));
        self::assertSame('', resurrection_ironman_mark_for([]));
        self::assertSame($mark, resurrection_ironman_mark_for(['ironman' => '1']));
    }

    public function testStartingOverGivesTheAccountANewCharacterAndKeepsTheAccount(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        try {
            $id = self::fixture();
            self::realm(IronmanState::CHOICE, 1);
            $control = resurrection_insert_account('ironcontrol', self::HASH, 'ironcontrol@example.invalid', 0, 1);
            self::sessionOf(['acctid' => $id['ironalice']]);
            $old = self::account($id['ironalice']);
            $bob = self::account($id['ironbob']);
            $carl = self::account($id['ironcarl']);

            resurrection_ironman_start_over($id['ironalice'], false, 1788000000);

            // Every column that is not kept is what a new account has, for the same sex; the new day is due at once.
            $new = self::account($id['ironalice']);
            $fresh = self::account($control);
            $keep = array_diff(RESURRECTION_RESET_KEEP_COLUMNS, ['lasthit']);
            $compared = 0;
            foreach ($fresh as $column => $value) {
                if (in_array($column, $keep, true) || in_array($column, ['name', 'allowednavs'], true)) continue;
                $compared++;
                self::assertSame($value, $new[$column], "Column $column");
            }
            self::assertGreaterThan(60, $compared);
            self::assertNull($new['lasthit'], 'the first new day is due at once, where the race and specialty are chosen');
            self::assertSame(['1', '0', '0'], [(string)$new['level'], (string)$new['dragonkills'], (string)$new['clanid']]);
            self::assertSame('Farmgirl ironalice', $new['name']);
            self::assertSame('0', (string)$new['ironman'], 'leaving by choice, in a realm where players choose, starts an ordinary character unless they say otherwise');
            self::assertArrayHasKey('prefs.php?op=started', unserialize((string)$new['allowednavs']));
            // The account itself stays.
            foreach (['acctid', 'login', 'password', 'emailaddress', 'superuser', 'sex', 'regdate', 'prefs', 'bio', 'donation', 'laston'] as $column) {
                self::assertSame($old[$column], $new[$column], "Kept column $column");
            }
            // The run is recorded as the old character stood: how it ended, and when.
            $run = db_query('SELECT * FROM ironman_runs')[0];
            self::assertSame([$id['ironalice'], 'Champion ironalice', 15, 3, 42, 1788000000, 'left'],
                [(int)$run['acctid'], $run['name'], (int)$run['level'], (int)$run['dragonkills'], (int)$run['days'], (int)$run['fell'], $run['how']]);
            self::assertSame(1, (int)self::one('SELECT COUNT(*) FROM ironman_runs'));
            // The clan went to its other member, and the member who was married to the old character is not any more.
            self::assertSame((string)CLAN_LEADER, (string)self::account($id['ironbob'])['clanrank']);
            self::assertSame(1, (int)self::one('SELECT COUNT(*) FROM clans WHERE clanid=7'));
            self::assertSame('0', (string)self::account($id['ironbob'])['marriedto']);
            // What the old character kept elsewhere is gone, except what the game reset keeps; nobody else's data is touched.
            self::assertSame(0, (int)self::one('SELECT COUNT(*) FROM dragon_chronicle WHERE acctid=?', [$id['ironalice']]));
            self::assertSame(1, (int)self::one('SELECT COUNT(*) FROM dragon_chronicle WHERE acctid=?', [$id['ironbob']]));
            self::assertSame(['canedit'], array_column(db_query("SELECT setting FROM module_userprefs WHERE userid=? ORDER BY setting", true, [$id['ironalice']]), 'setting'));
            self::assertSame(1, (int)self::one("SELECT COUNT(*) FROM module_userprefs WHERE userid=? AND modulename='contracts'", [$id['ironbob']]));
            self::assertSame('', (string)self::one('SELECT output FROM accounts_output WHERE acctid=?', [$id['ironalice']]));
            self::assertSame('<p>old page</p>', (string)self::one('SELECT output FROM accounts_output WHERE acctid=?', [$id['ironbob']]));
            self::assertStringContainsString('laid down the Ironman path', (string)self::one('SELECT newstext FROM news'));
            // Nobody else's account changed, except the two the clan and the marriage reached.
            foreach (['ironcarl' => $carl] as $login => $row) self::assertSame($row, self::account($id[$login]), $login);
            self::assertSame(array_diff_key($bob, ['clanrank' => 1, 'marriedto' => 1]), array_diff_key(self::account($id['ironbob']), ['clanrank' => 1, 'marriedto' => 1]));
        } finally { resurrection_database_restore($saved); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testACharacterThatFellForGoodStartsAgainAsAnIronmanWhereTheRealmMakesEveryoneOne(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        try {
            $id = self::fixture();
            self::realm(IronmanState::EVERYONE, 0);
            self::sessionOf(['acctid' => $id['ironcarl']]);
            // Alive, in a realm where everyone is an Ironman: no leaving.
            try { resurrection_ironman_start_over($id['ironcarl'], true); self::fail('A living Ironman left in Everyone mode'); }
            catch (\DomainException) { self::assertSame(0, (int)self::one('SELECT COUNT(*) FROM ironman_runs')); }
            self::assertSame('4', (string)self::account($id['ironcarl'])['level'], 'refused: still the same character');
            // Dead for good (hard mode): it may start again, and the run is recorded as a fall.
            db_query('UPDATE accounts SET ironmandead=1,ironmandays=3,hitpoints=0,alive=0 WHERE acctid=?', true, [$id['ironcarl']]);
            resurrection_ironman_start_over($id['ironcarl'], IronmanState::newCharacterIronman(IronmanState::EVERYONE, false), 1788000100);
            $run = db_query('SELECT * FROM ironman_runs')[0];
            self::assertSame(['Champion ironcarl', 4, 0, 2, 'fell'], [$run['name'], (int)$run['level'], (int)$run['dragonkills'], (int)$run['days'], $run['how']]);
            $new = self::account($id['ironcarl']);
            self::assertSame(['1', '1', '0', '0', '1'], [(string)$new['ironman'], (string)$new['level'], (string)$new['ironmandead'], (string)$new['ironmandays'], (string)$new['alive']], 'a new Ironman, alive');
            self::assertStringContainsString('fell as an Ironman', (string)self::one('SELECT newstext FROM news'));
        } finally { resurrection_database_restore($saved); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testStartingOverIsRefusedWhereItIsNotAllowedAndChangesNothing(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        try {
            $id = self::fixture();
            self::sessionOf(['acctid' => $id['ironalice']]);
            $snapshot = resurrection_database_snapshot();
            // Not an Ironman: there is no run to end. A dead Ironman that will return in Everyone mode: no. An account that is not there: no.
            self::realm(IronmanState::CHOICE, 1);
            foreach ([[$id['ironbob'], false], [$id['ironcarl'], true], [999999, false]] as [$account, $ironman]) {
                try { resurrection_ironman_start_over($account, $ironman); self::fail('Started over without being allowed: ' . $account); }
                catch (\DomainException) { self::assertSame($snapshot, resurrection_database_snapshot(), 'account ' . $account); }
            }
            self::realm(IronmanState::EVERYONE, 2);
            db_query('UPDATE accounts SET ironmandead=1,ironmandays=0,hitpoints=0,alive=0 WHERE acctid=?', true, [$id['ironalice']]);
            $snapshot = resurrection_database_snapshot();
            try { resurrection_ironman_start_over($id['ironalice'], true); self::fail('Left while waiting to return'); }
            catch (\DomainException) { self::assertSame($snapshot, resurrection_database_snapshot()); }
        } finally { resurrection_database_restore($saved); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testADeletedAccountsRunsAndAGameResetsRunsGo(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        try {
            $id = self::fixture();
            self::realm(IronmanState::CHOICE, 1);
            self::sessionOf(['acctid' => 0]);
            foreach (['ironalice', 'ironbob'] as $login) {
                db_query('INSERT INTO ironman_runs (acctid,name,level,dragonkills,days,fell,how) VALUES (?,?,?,?,?,?,?)', true, [$id[$login], "Champion $login", 5, 1, 9, 1788000000, 'fell']);
            }
            $connection = $GLOBALS['dbinfo']['connection'];
            $connection->beginTransaction();
            self::assertTrue(char_cleanup($id['ironbob'], CHAR_DELETE_MANUAL));
            $connection->commit();
            self::assertSame(['Champion ironalice'], array_column(db_query('SELECT name FROM ironman_runs'), 'name'), 'the deleted account\'s run went, the other stayed');
            // The game reset keeps no runs: a new season starts them over (lib/game_reset.php); here the statement it uses.
            self::assertStringContainsString("DELETE FROM ' . db_prefix('ironman_runs')", (string)file_get_contents(dirname(__DIR__, 2) . '/lib/game_reset.php'));
        } finally { resurrection_database_restore($saved); }
        self::assertSame($before, resurrection_database_snapshot());
    }
}
