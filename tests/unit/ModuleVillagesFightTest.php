<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * Maintenance task 154 (issue #245): whose fight is waiting. The Travel pages answer only for the ambush on the road; any
 * other stored fight belongs to its own page, which the village a visitor stands in must not hide while the fight waits.
 * This holds the rule that names a stored fight's owner and the ways back, and the village's block that steps aside for that
 * one page. Named to run after FreshInstallTest: it needs the installed database.
 */
final class ModuleVillagesFightTest extends TestCase
{
    private int $me = 0;
    /** @var array<string, mixed> the test account's row as the install made it, put back after a test */
    private array $account = [];
    private string $active = '1';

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
        $this->account = ['location' => $user['location'], 'badguy' => $user['badguy'], 'alive' => $user['alive']];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack',
                  'blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['output'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['REQUEST_URI'] = 'runmodule.php';
        $GLOBALS['SCRIPT_NAME'] = 'runmodule.php';
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->player('', $this->account['location']);
        translator_setup();
        self::assertTrue(is_module_installed('villages'), 'a fresh install installs the villages module');
        $this->active = (string)db_query('SELECT active FROM modules WHERE modulename=?', true, ['villages'])[0]['active'];
        self::assertTrue(activate_module('villages'));
        $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        villages_registered(true);
        db_query('INSERT INTO villages_list (name,capital,active,author,chat,travel,sort,settle) VALUES (?,0,1,?,1,1,0,0)', true, ['Hostvale', '']);
        $this->player('', villages_capital_name());
    }

    protected function tearDown(): void
    {
        db_query('UPDATE accounts SET location=?,badguy=?,alive=? WHERE acctid=?', true, [$this->account['location'], $this->account['badguy'], $this->account['alive'], $this->me]);
        db_query("DELETE FROM module_userprefs WHERE modulename='villages' AND userid=?", true, [$this->me]);
        db_query('DELETE FROM villages_block WHERE villageid IN (SELECT villageid FROM villages_list WHERE capital=0 AND module IS NULL)');
        db_query('DELETE FROM villages_text WHERE villageid IN (SELECT villageid FROM villages_list WHERE capital=0 AND module IS NULL)');
        db_query('DELETE FROM villages_route WHERE fromid IN (SELECT villageid FROM villages_list WHERE capital=0 AND module IS NULL) OR toid IN (SELECT villageid FROM villages_list WHERE capital=0 AND module IS NULL)');
        db_query('DELETE FROM villages_list WHERE capital=0 AND module IS NULL');
        db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$this->active, 'villages']);
        $GLOBALS['module_settings'] = [];
        unset($GLOBALS['villages_registered']);
        $GLOBALS['settings'] = null;
        resurrection_invalidate_module_runtime('villages');
    }

    /** The test player, standing in $location with $stored as the fight they have stored, in the session and in the database. */
    private function player(string $stored, string $location, int $alive = 1): void
    {
        db_query('UPDATE accounts SET location=?,badguy=?,alive=?,specialinc=? WHERE acctid=?', true, [$location, $stored, $alive, '', $this->me]);
        $user = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$this->me])[0];
        $GLOBALS['baseaccount'] = $user;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'bufflist' => [], 'allowednavs' => [], 'debug' => ''];
        $GLOBALS['session']['user']['loggedin'] = true;
        $GLOBALS['session']['user']['prefs'] = [];
        $GLOBALS['module_prefs'] = [];
        db_query("DELETE FROM module_userprefs WHERE modulename='villages' AND userid=?", true, [$this->me]);
    }

    /** A stored fight as a game page keeps it: the enemies and the options, with the type the page gives it. */
    private function fight(string $type): string
    {
        return serialize(['enemies' => [['creaturename' => 'A Foe', 'creaturehealth' => 10]], 'options' => ['type' => $type]]);
    }

    private function blocks(): void
    {
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        // A visitor in the main village: the forest, training and the weapon shop are hidden from them.
        villages_apply_blocks([['nav', 'forest.php', 1], ['nav', 'train.php', 1], ['nav', 'weapons.php', 1]], villages_capital_name());
    }

    /** @return list<string> the three pages the blocks above hide, of those that are hidden now */
    private function hidden(): array
    {
        return array_values(array_filter(['forest.php', 'train.php', 'weapons.php'], static fn (string $page): bool => is_blocked($page)));
    }

    public function testTheOwnerOfAStoredFightIsFoundByTheTypeItCarries(): void
    {
        self::assertNull(villages_stored_fight(''));
        self::assertNull(villages_stored_fight(null));
        self::assertNull(villages_stored_fight(false));
        $expected = [
            'forest' => ['forest.php', 'forest.php?op=fight'], 'train' => ['train.php', 'train.php?op=fight'],
            'graveyard' => ['graveyard.php', 'graveyard.php?op=fight'], 'pvp' => ['pvp.php', 'pvp.php'],
        ];
        foreach ($expected as $type => [$page, $link]) {
            self::assertSame(['type' => $type, 'page' => $page, 'link' => $link], villages_stored_fight($this->fight($type)), $type);
        }
        // The road's own ambush is this module's: its page is the module's, and its link shows the fight.
        self::assertSame(['type' => 'travel', 'page' => 'runmodule.php', 'link' => 'runmodule.php?module=villages&op=travel'], villages_stored_fight($this->fight('travel')));
        // The Dragon stores its fight in two shapes: a bare foe, and the record of a victory that waits for its epilogue.
        $dragon = ['type' => 'dragon', 'page' => 'dragon.php', 'link' => 'dragon.php'];
        self::assertSame($dragon, villages_stored_fight(serialize(['creaturename' => 'The Green Dragon', 'type' => 'dragon'])));
        self::assertSame($dragon, villages_stored_fight(serialize(['enemies' => [['creaturename' => 'The Green Dragon']], 'options' => ['type' => 'dragon']])));
        self::assertSame($dragon, villages_stored_fight(serialize(['dragonVictory' => true, 'dragonkills' => 1, 'dragonEncounter' => str_repeat('a', 32)])));
        // What no page claims has no page: another module's fight, a value that is not a fight, and a value the reader refuses.
        $nobody = ['type' => 'unknown', 'page' => '', 'link' => ''];
        self::assertSame($nobody, villages_stored_fight($this->fight('joust')));
        self::assertSame($nobody, villages_stored_fight('not a stored fight'));
        self::assertSame($nobody, villages_stored_fight('O:8:"stdClass":0:{}'));
        self::assertSame($nobody, villages_stored_fight(serialize(['enemies' => [], 'options' => ['type' => ['forest']]])));
    }

    public function testTheWaysBackAreTheFightsPageAndTheVillageAndNothingWhenNoPageTakesTheFightUp(): void
    {
        $capital = villages_capital_name();
        self::assertNull(villages_waiting_way(), 'no fight waits');
        $this->player($this->fight('train'), $capital);
        self::assertSame([['Return to the fight', 'train.php?op=fight'], ['V?Return to ' . $capital, 'village.php']], villages_waiting_way());
        $this->player($this->fight('forest'), 'Hostvale');
        self::assertSame([['Return to the fight', 'forest.php?op=fight'], ['V?Return to Hostvale', 'village.php']], villages_waiting_way());
        $this->player($this->fight('joust'), $capital);
        self::assertNull(villages_waiting_way(), 'a fight no page claims has no page to go back to');
        $this->player($this->fight('train'), $capital, 0);
        self::assertNull(villages_waiting_way(), 'the dead go to the Shades, which the game offers on its own');
        // The road's own fight is offered only while its state reads: this one has none of the fields a fight has.
        $this->player($this->fight('travel'), $capital);
        self::assertNull(villages_waiting_way());
    }

    public function testAVillageNeverHidesThePageOfAFightThatWaitsAndHidesTheRestAsBefore(): void
    {
        $capital = villages_capital_name();
        // The player's home is another village, so the main village hides the visitor's pages.
        $this->player('', $capital);
        set_module_pref('homecity', 'Hostvale', 'villages');
        $GLOBALS['module_prefs'] = [];
        self::assertSame('Hostvale', villages_home());
        $this->blocks();
        self::assertSame(['forest.php', 'train.php', 'weapons.php'], $this->hidden(), 'no fight waits: all three are hidden');
        foreach (['train' => 'train.php', 'forest' => 'forest.php'] as $type => $page) {
            $GLOBALS['session']['user']['badguy'] = $this->fight($type);
            $this->blocks();
            self::assertSame(array_values(array_diff(['forest.php', 'train.php', 'weapons.php'], [$page])), $this->hidden(), $type . ' fight: only its own page is shown');
        }
        foreach (['travel', 'joust'] as $type) {
            $GLOBALS['session']['user']['badguy'] = $this->fight($type);
            $this->blocks();
            self::assertSame(['forest.php', 'train.php', 'weapons.php'], $this->hidden(), $type . ' fight: no page of the game owns it, so nothing is shown');
        }
        // The fight's page is shown, not unblocked everywhere: a module blocked by the village stays blocked.
        $GLOBALS['session']['user']['badguy'] = $this->fight('train');
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        villages_apply_blocks([['nav', 'train.php', 1], ['module', 'sethsong', 1]], $capital);
        self::assertFalse(is_blocked('train.php'));
        self::assertArrayHasKey('sethsong', $GLOBALS['blocked_modules']);
    }
}
