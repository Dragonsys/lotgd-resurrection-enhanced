<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * Maintenance task 113 (issue #40): Dag Durnick's bounties are collected at his table, not paid at the win, and he keeps
 * a bounty board with a notoriety score. Named to run after FreshInstallTest: it needs the installed database.
 */
final class ModuleDagBountyBoardTest extends TestCase
{
    private const FIXTURE = 'dagclaimfixture';
    private int $me = 0;
    private int $gold = 0;
    /** @var list<int> */
    private array $made = [];
    /** @var array<string,?string> */
    private array $settings = [];
    private ?string $dagActive = null;

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        foreach (['dbwrapper_pdo','constants','datacache','settings','output','modules','translator','sanitize','http','datetime','e_rand','buffs',
                  'tempstat','holiday_texts','debuglog','addnews','arrayutil','player_mutation','accounts'] as $library) require_once 'lib/' . $library . '.php';
        require_once 'modules/dag/security.php';
        require_once 'modules/dag/misc_functions.php';
        require_once 'modules/dag/board.php';
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        $user = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0];
        $this->me = (int)$user['acctid'];
        $this->gold = (int)$user['gold'];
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
        $GLOBALS['REQUEST_URI'] = 'inn.php';
        $GLOBALS['SCRIPT_NAME'] = 'inn.php';
        $GLOBALS['output'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        $this->dagActive = db_query('SELECT active FROM modules WHERE modulename=?', true, ['dag'])[0]['active'];
        self::assertTrue(activate_module('dag'));
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        foreach ($this->made as $id) {
            db_query('DELETE FROM module_userprefs WHERE userid=?', true, [$id]);
            db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$id]);
            db_query('DELETE FROM accounts WHERE acctid=?', true, [$id]);
        }
        $this->made = [];
        foreach ($this->settings as $name => $value) {
            db_query('DELETE FROM module_settings WHERE modulename=? AND setting=?', true, ['dag', $name]);
            if ($value !== null) db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, ['dag', $name, $value]);
        }
        $this->settings = [];
        db_query('UPDATE accounts SET gold=? WHERE acctid=?', true, [$this->gold, $this->me]);
        db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$this->dagActive, 'dag']);
        $this->removeFixtureModule();
    }

    /** The rows every test may leave: bounties on or by the accounts it made, the player's Dag preferences, the news lines. */
    private function clean(): void
    {
        $ids = [$this->me, ...$this->made];
        foreach ($ids as $id) db_query('DELETE FROM bounty WHERE target=? OR setter=? OR winner=?', true, [$id, $id, $id]);
        db_query('DELETE FROM module_userprefs WHERE modulename=? AND userid=?', true, ['dag', $this->me]);
        db_query("DELETE FROM news WHERE newstext LIKE '%gold in bounties from Dag%'");
        $GLOBALS['module_prefs'] = [];
    }

    private function removeFixtureModule(): void
    {
        $path = 'modules/' . self::FIXTURE . '.php';
        if (is_file($path)) unlink($path);
        db_query('DELETE FROM module_hooks WHERE modulename=?', true, [self::FIXTURE]);
        db_query('DELETE FROM modules WHERE modulename=?', true, [self::FIXTURE]);
    }

    /** A module that records every bountyclaimed hook it is called for. */
    private function recordClaims(): void
    {
        $name = self::FIXTURE;
        file_put_contents('modules/' . $name . '.php', '<?php function ' . $name . '_getmoduleinfo(){return ["name"=>"Fixture","version"=>"1.0","author"=>"Synthetic","category"=>"Tests"];}'
            . ' function ' . $name . '_install(){return true;} function ' . $name . '_uninstall(){return true;}'
            . ' function ' . $name . '_dohook($hook,$args){$GLOBALS["dagclaims"][]=$args;return $args;}');
        db_query('INSERT INTO modules (modulename,active,version) VALUES (?,?,?)', true, [$name, 1, '1.0']);
        db_query('INSERT INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES (?,?,?,?,?)', true,
            [$name, 'bountyclaimed', $name . '_dohook', '', 50]);
        $GLOBALS['dagclaims'] = [];
        $GLOBALS['modulehook_queries'] = [];
    }

    private function account(string $name, array $set = []): int
    {
        $id = resurrection_insert_account($name, $GLOBALS['baseaccount']['password'], '');
        $this->made[] = $id;
        $set += ['level' => 5, 'age' => 10];
        foreach ($set as $column => $value) db_query('UPDATE accounts SET `' . $column . '`=? WHERE acctid=?', true, [$value, $id]);
        return $id;
    }

    private function bounty(int $amount, int $target, int $setter, ?string $date = null, int $status = 0, int $winner = 0): int
    {
        db_query('INSERT INTO bounty (amount,target,setter,setdate,status,winner,windate) VALUES (?,?,?,?,?,?,?)', true,
            [$amount, $target, $setter, $date ?? '2020-01-01 00:00:00', $status, $winner, $status ? '2020-01-02 00:00:00' : null]);
        return (int)db_query('SELECT MAX(bountyid) AS id FROM bounty')[0]['id'];
    }

    /** @return array{status:string,winner:string} */
    private function state(int $bounty): array
    {
        $row = db_query('SELECT status,winner FROM bounty WHERE bountyid=?', true, [$bounty])[0];
        return ['status' => $row['status'], 'winner' => $row['winner']];
    }

    private function myGold(): string
    {
        return (string)db_query('SELECT gold FROM accounts WHERE acctid=?', true, [$this->me])[0]['gold'];
    }

    /** The account row put back as the page's own copy, as the request that loaded it would hold it. */
    private function reload(): void
    {
        $user = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$this->me])[0];
        $GLOBALS['baseaccount'] = $user;
        $GLOBALS['session']['user'] = ['prefs' => [], 'loggedin' => true] + $user;
        $GLOBALS['session']['user']['prefs'] = [];
    }

    private function setGold(int $gold): void
    {
        db_query('UPDATE accounts SET gold=? WHERE acctid=?', true, [$gold, $this->me]);
        $this->reload();
    }

    private function setting(string $name, string $value): void
    {
        if (!array_key_exists($name, $this->settings)) {
            $rows = db_query('SELECT value FROM module_settings WHERE modulename=? AND setting=?', true, ['dag', $name]);
            $this->settings[$name] = $rows ? (string)$rows[0]['value'] : null;
        }
        set_module_setting($name, $value, 'dag');
    }

    private function win(int $target, string $location = 'Degolburg'): array
    {
        return modulehook('pvpwin', ['pvpmessageadd' => '', 'badguy' => ['acctid' => $target, 'creaturename' => 'Fixture target', 'location' => $location]]);
    }

    public function testAPvpWinMarksBountiesWonAndPaysNothing(): void
    {
        $target = $this->account('DagWinTarget');
        $open = $this->bounty(250, $target, 0);
        $own = $this->bounty(125, $target, $this->me);
        $future = $this->bounty(75, $target, 0, date('Y-m-d H:i:s', strtotime('+10 years')));
        $closed = $this->bounty(50, $target, 0, null, 1);
        $this->setGold(1000);
        $args = $this->win($target);
        self::assertSame('1000', $this->myGold(), 'the win pays no bounty gold');
        self::assertSame(['status' => '2', 'winner' => (string)$this->me], $this->state($open));
        self::assertSame(['status' => '0', 'winner' => '0'], $this->state($own), 'the setter never wins their own bounty');
        self::assertSame(['status' => '0', 'winner' => '0'], $this->state($future), 'a bounty not yet on the list stays open');
        self::assertSame(['status' => '1', 'winner' => '0'], $this->state($closed));
        self::assertStringContainsString('250', $args['pvpmessageadd']);
        self::assertStringContainsString('Come see me at the inn', $GLOBALS['output']);
        // The win is marked once: a second win finds nothing open that is not the setter's own.
        $this->win($target);
        self::assertSame(['status' => '2', 'winner' => (string)$this->me], $this->state($open));
        self::assertSame('1000', $this->myGold());
    }

    public function testCollectingPaysExactlyOnceAndFiresTheHookOnce(): void
    {
        $target = $this->account('DagCollectTarget');
        $other = $this->account('DagCollectOther');
        $open = $this->bounty(250, $target, 0);
        $notMine = $this->bounty(300, $target, 0, null, 2, $other);
        $this->recordClaims();
        $this->setGold(1000);
        $this->win($target);
        self::assertSame([['id' => $open, 'target' => $target, 'amount' => 250]], dag_uncollected_bounties($this->me));
        $result = dag_collect_bounties();
        self::assertSame(250, $result['gold']);
        self::assertSame([['id' => $open, 'target' => $target, 'amount' => 250]], $result['bounties']);
        self::assertSame('1250', $this->myGold());
        self::assertSame(['status' => '1', 'winner' => (string)$this->me], $this->state($open));
        self::assertSame(['status' => '2', 'winner' => (string)$other], $this->state($notMine), 'another winner\'s bounty is not paid to me');
        self::assertSame([['acctid' => $this->me, 'gold' => 250, 'bounties' => [['id' => $open, 'target' => $target, 'amount' => 250]]]], $GLOBALS['dagclaims']);
        self::assertSame(1, (int)db_query("SELECT COUNT(*) AS n FROM news WHERE newstext LIKE '%gold in bounties from Dag%'")[0]['n']);
        // A replayed or doubled request finds nothing to collect: nothing is paid and the hook does not fire.
        $again = dag_collect_bounties();
        self::assertSame(['gold' => 0, 'bounties' => [], 'left' => 0], $again);
        self::assertSame('1250', $this->myGold());
        self::assertCount(1, $GLOBALS['dagclaims']);
        self::assertSame(1, (int)db_query("SELECT COUNT(*) AS n FROM news WHERE newstext LIKE '%gold in bounties from Dag%'")[0]['n']);
    }

    public function testGoldThePurseCannotHoldStaysWonForALaterVisit(): void
    {
        $target = $this->account('DagPurseTarget');
        $first = $this->bounty(300, $target, 0, null, 2, $this->me);
        $second = $this->bounty(600, $target, 0, null, 2, $this->me);
        $this->setGold(2147483000);
        $result = dag_collect_bounties();
        self::assertSame(300, $result['gold']);
        self::assertSame(1, $result['left']);
        self::assertSame('2147483300', $this->myGold());
        self::assertSame('1', $this->state($first)['status']);
        self::assertSame('2', $this->state($second)['status']);
    }

    public function testASettersOwnBountyNeverCountsAsWon(): void
    {
        $target = $this->account('DagSetterTarget');
        $own = $this->bounty(125, $target, $this->me);
        $this->setGold(500);
        self::assertSame([0, 125], dag_mark_bounties_won($target));
        self::assertSame(['status' => '0', 'winner' => '0'], $this->state($own));
        self::assertSame([], dag_uncollected_bounties($this->me));
    }

    public function testADragonKillClosesOpenBountiesButNotWonOnesAndStartsNotorietyAgain(): void
    {
        $winner = $this->account('DagKillWinner');
        $open = $this->bounty(100, $this->me, 0);
        $won = $this->bounty(200, $this->me, 0, null, 2, $winner);
        set_module_pref('notoriety', 7, 'dag');
        set_module_pref('innattacks', 2, 'dag');
        modulehook('dragonkill', []);
        self::assertSame(['status' => '1', 'winner' => '0'], $this->state($open), 'an open bounty closes with no payout');
        self::assertSame(['status' => '2', 'winner' => (string)$winner], $this->state($won), 'a bounty already won stays collectable');
        self::assertSame(0, (int)get_module_pref('notoriety', 'dag'));
        self::assertSame(0, (int)get_module_pref('innattacks', 'dag'));
        self::assertSame('0', (string)db_query('SELECT value FROM module_userprefs WHERE modulename=? AND setting=? AND userid=?', true, ['dag', 'notoriety', $this->me])[0]['value']);
    }

    public function testDeletingATargetKeepsWonBountiesAndDeletingTheWinnerClosesThem(): void
    {
        $target = $this->account('DagDeleteTarget');
        $winner = $this->account('DagDeleteWinner');
        $other = $this->account('DagDeleteOther');
        $open = $this->bounty(100, $target, 0);
        $won = $this->bounty(200, $target, 0, null, 2, $winner);
        $keep = $this->bounty(300, $target, 0, null, 2, $other);
        $hook = static fn (int $id): array => modulehook('delete_character', ['acctid' => $id, 'deltype' => 0, 'dodel' => true, 'login' => 'x', 'name' => 'x']);
        $hook($target);
        self::assertSame(['status' => '1', 'winner' => '0'], $this->state($open));
        self::assertSame('2', $this->state($won)['status'], 'a won bounty stays collectable when its target is deleted');
        $hook($winner);
        self::assertSame(['status' => '1', 'winner' => (string)$winner], $this->state($won), 'a deleted winner\'s uncollected bounty closes with no payout');
        self::assertSame('2', $this->state($keep)['status'], 'another winner\'s bounty is left alone');
    }

    public function testNotorietyAndInnAttackCountsGoUpOnWinsAndInnAttacksCountMore(): void
    {
        $target = $this->account('DagNotorietyTarget');
        $inn = getsetting('innname', LOCATION_INN);
        $this->win($target, 'Degolburg');
        self::assertSame([1, 0], [(int)get_module_pref('notoriety', 'dag'), (int)get_module_pref('innattacks', 'dag')]);
        $this->win($target, $inn);
        self::assertSame([4, 1], [(int)get_module_pref('notoriety', 'dag'), (int)get_module_pref('innattacks', 'dag')], '1 for the win and 2 more for the inn');
        $this->setting('notorietywin', '3');
        $this->setting('notorietyinn', '5');
        $this->win($target, $inn);
        self::assertSame([12, 2], [(int)get_module_pref('notoriety', 'dag'), (int)get_module_pref('innattacks', 'dag')]);
        $this->setting('notorietywin', '0');
        $this->setting('notorietyinn', '0');
        $this->win($target, $inn);
        self::assertSame([12, 3], [(int)get_module_pref('notoriety', 'dag'), (int)get_module_pref('innattacks', 'dag')], 'notoriety off still counts the inn attack');
    }

    public function testTheBoardListsPublicPlayersOnlyAndShowsGoldInHandAsABand(): void
    {
        $a = $this->account('DagBoardA', ['gold' => 12000, 'goldinbank' => 0]);
        $b = $this->account('DagBoardB', ['gold' => 999, 'goldinbank' => 5000000]);
        $c = $this->account('DagBoardC', ['gold' => 1000000, 'goldinbank' => 0]);
        $staff = $this->account('DagBoardStaff', ['gold' => 900000, 'superuser' => SU_EDIT_USERS]);
        $locked = $this->account('DagBoardLocked', ['gold' => 800000, 'locked' => 1]);
        $d = $this->account('DagBoardD', ['gold' => 1000, 'goldinbank' => 0]);
        // The accounts' names are "Farmboy DagBoardA": a list's fixture rows, by login, in the list's order.
        $mine = static fn (array $rows): array => array_column(array_filter(array_map(static fn (array $row): array => ['name' => substr($row['name'], (int)strrpos($row['name'], ' ') + 1),
            'value' => $row['value']], $rows), static fn (array $row): bool => str_starts_with($row['name'], 'DagBoard')), 'value', 'name');
        $names = static fn (array $rows): array => array_keys($mine($rows));
        $hoarders = dag_board_rows('hoarders', 50);
        self::assertSame(['DagBoardC', 'DagBoardA', 'DagBoardD'], $names($hoarders), 'gold in hand only, richest first; no bank gold, staff or locked');
        self::assertSame([1000000, 10000, 1000], array_map('dag_board_band', array_values($mine($hoarders))));
        self::assertNull(dag_board_band(999));
        self::assertSame(5000, dag_board_band(9999));
        // Most wanted: open, on the list, public.
        $this->bounty(300, $a, 0);
        $this->bounty(200, $a, 0);
        $this->bounty(450, $b, 0);
        $this->bounty(900, $c, 0, null, 2, $d);
        $this->bounty(5000, $staff, 0);
        $this->bounty(5000, $locked, 0);
        $this->bounty(700, $d, 0, date('Y-m-d H:i:s', strtotime('+10 years')));
        $wanted = dag_board_rows('wanted', 50);
        self::assertSame(['DagBoardA' => 500, 'DagBoardB' => 450], $mine($wanted),
            'open bounties that are on the list, summed, largest first; none won, delayed, on staff or on locked accounts');
        // Notoriety and inn attacks.
        foreach ([[$a, 5, 0], [$b, 9, 4], [$d, 0, 7], [$staff, 99, 99], [$locked, 99, 99]] as [$id, $notoriety, $attacks]) {
            set_module_pref('notoriety', $notoriety, 'dag', $id);
            set_module_pref('innattacks', $attacks, 'dag', $id);
        }
        self::assertSame(['DagBoardB', 'DagBoardA'], $names(dag_board_rows('notorious', 50)));
        self::assertSame(['DagBoardD', 'DagBoardB'], $names(dag_board_rows('inn', 50)));
        // The size setting caps each list; its limits are 1 to 50.
        self::assertCount(1, dag_board_rows('notorious', 1));
        $this->setting('boardsize', '10');
        self::assertSame(10, dag_board_size());
        $this->setting('boardsize', '0');
        self::assertSame(1, dag_board_size());
        $this->setting('boardsize', '500');
        self::assertSame(50, dag_board_size());
    }

    public function testTheBoardPageNamesEverySectionAndSaysWhenOneIsEmpty(): void
    {
        $this->setting('boardsize', '1');
        $GLOBALS['output'] = '';
        dag_board_page();
        $page = $GLOBALS['output'];
        foreach (['Most wanted', 'Most notorious', 'Inn attackers', 'Gold hoarders'] as $section) self::assertStringContainsString($section, $page);
        self::assertStringContainsString('Nobody has made a name for themselves yet.', $page);
        self::assertStringContainsString('Nobody has crept into a room at night.', $page);
        $a = $this->account('DagPageA', ['gold' => 12345, 'goldinbank' => 0]);
        set_module_pref('notoriety', 3, 'dag', $a);
        $GLOBALS['output'] = '';
        dag_board_page();
        self::assertStringContainsString('over 10,000 gold', $GLOBALS['output']);
        self::assertStringNotContainsString('12,345', $GLOBALS['output'], 'only the band, never the amount');
        self::assertStringNotContainsString('12345', $GLOBALS['output']);
        self::assertStringNotContainsString('Nobody has made a name for themselves yet.', $GLOBALS['output']);
    }

    /** Maintenance task 155 (issue #38): the PvP target list asks for a value per player; Dag answers with the open bounties. */
    public function testTheListColumnAnswersWithTheOpenBountiesOnTheAccountsAskedAbout(): void
    {
        $a = $this->account('DagColA');
        $b = $this->account('DagColB');
        $c = $this->account('DagColC');
        $d = $this->account('DagColD');
        $this->bounty(100, $a, 0);
        $this->bounty(250, $a, 0);
        $this->bounty(900, $b, 0, null, 2, $this->me);
        $this->bounty(300, $c, 0, date('Y-m-d H:i:s', strtotime('+1 day')));
        $this->bounty(40, $d, 0);
        $given = modulehook('pvplistcolumns', ['targets' => [$a, $b, $c], 'columns' => []]);
        self::assertSame([$a => 350], $given['columns']['bounty']['values'], 'the open ones, added; not the one won, not the one not yet in force, not an account that was not asked about');
        self::assertSame(['title', 'values', 'only', 'sort'], array_keys($given['columns']['bounty']));
        foreach (['title', 'only', 'sort'] as $text) self::assertNotSame('', $given['columns']['bounty'][$text]);
        self::assertSame([$a, $b, $c], $given['targets'], 'the account IDs are handed back as they came');
        // Another module's column stays where it is.
        $other = ['title' => 'Other', 'values' => [$a => 1]];
        $given = modulehook('pvplistcolumns', ['targets' => [$a], 'columns' => ['other' => $other]]);
        self::assertSame(['other', 'bounty'], array_keys($given['columns']));
        self::assertSame($other, $given['columns']['other']);
        // Nobody asked about has a bounty: nothing is added, and the arguments come back as they were.
        self::assertSame(['targets' => [$b, $c], 'columns' => []], modulehook('pvplistcolumns', ['targets' => [$b, $c], 'columns' => []]));
        self::assertSame(['targets' => [], 'columns' => []], modulehook('pvplistcolumns', ['targets' => [], 'columns' => []]));
        // Dag off: no answer at all.
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, ['dag']);
        $GLOBALS['modulehook_queries'] = [];
        self::assertSame(['targets' => [$a], 'columns' => []], modulehook('pvplistcolumns', ['targets' => [$a], 'columns' => []]));
    }

    /** A game that had Dag before the list had columns gets the hook when the module is upgraded. */
    public function testTheModuleUpgradeRegistersTheListColumnHook(): void
    {
        require_once 'lib/modules.php';
        db_query('DELETE FROM module_hooks WHERE modulename=? AND location=?', true, ['dag', 'pvplistcolumns']);
        self::assertSame('0', (string)db_query('SELECT COUNT(*) AS n FROM module_hooks WHERE modulename=? AND location=?', true, ['dag', 'pvplistcolumns'])[0]['n']);
        self::assertTrue(resurrection_upgrade_module('dag'));
        self::assertSame('1', (string)db_query('SELECT COUNT(*) AS n FROM module_hooks WHERE modulename=? AND location=?', true, ['dag', 'pvplistcolumns'])[0]['n']);
    }

    /** An upgrade of Dag from 1.3 stores the four new settings' defaults and leaves a stored value as it is. */
    public function testTheModuleUpgradeStoresTheNewSettingDefaultsAndKeepsAStoredValue(): void
    {
        require_once 'lib/modules.php';
        $names = ['notorietywin' => '1', 'notorietyinn' => '2', 'boardshow' => '1', 'boardsize' => '10'];
        foreach ($names as $name => $default) {
            $this->settings[$name] = db_query('SELECT value FROM module_settings WHERE modulename=? AND setting=?', true, ['dag', $name])[0]['value'] ?? null;
            db_query('DELETE FROM module_settings WHERE modulename=? AND setting=?', true, ['dag', $name]);
        }
        db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, ['dag', 'boardsize', '25']);
        $GLOBALS['module_settings'] = [];
        self::assertTrue(resurrection_upgrade_module('dag'));
        foreach ($names as $name => $default) {
            $row = db_query('SELECT value FROM module_settings WHERE modulename=? AND setting=?', true, ['dag', $name]);
            self::assertCount(1, $row, $name);
            self::assertSame($name === 'boardsize' ? '25' : $default, (string)$row[0]['value'], $name);
        }
        self::assertSame('1.5', db_query('SELECT version FROM modules WHERE modulename=?', true, ['dag'])[0]['version']);
    }
}
