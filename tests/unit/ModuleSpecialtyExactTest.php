<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use Modules\SpecialtyDarkArts\DarkArtsBuffState;
use Modules\SpecialtyThiefSkills\ThievingBuffState;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\BuffState;
use Resurrection\Game\CompanionState;

require_once __DIR__ . '/../../lib/dbwrapper_pdo.php';
require_once __DIR__ . '/../../modules/specialtydarkarts/DarkArtsBuffState.php';
require_once __DIR__ . '/../../modules/specialtythiefskills/ThievingBuffState.php';

/**
 * The exact shapes of what the two specialty modules write (maintenance task 171, issue #281; docs/MAINT171-20261231.md): the
 * Dark Arts and Thieving Skills buffs and the Dark Arts skeleton warrior. The game's buff and companion schemas used to name
 * them; now each module declares them in `exact_buffs` and `exact_companions` and answers `<module>_exactbuff()` and
 * `<module>_exactcompanion()`, and the game asks the module wherever it is installed, on or off. Without the module they
 * are read by the schemas' vocabularies like any other buff or companion. Runs after FreshInstallTest against its disposable schema.
 */
final class ModuleSpecialtyExactTest extends TestCase
{
    private const MODULE_TABLES = ['modules', 'module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs'];
    /** @var array<string, list<array<string, mixed>>> each module table's rows as the test found them */
    private array $found = [];

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['constants','datacache','settings','modules','output','translator','sanitize','holiday_texts','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil','module_declarations'] as $library) require_once 'lib/' . $library . '.php';
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        $rows = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin']);
        $user = $rows[0];
        $user['prefs'] = [];
        $user['loggedin'] = true;
        $user['superuser'] = SU_MANAGE_MODULES;
        $GLOBALS['session'] = ['loggedin'=>true, 'user'=>$user, 'bufflist'=>[], 'allowednavs'=>[], 'debug'=>''];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack','blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0=>[],1=>[]];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = 'village.php';
        $GLOBALS['SCRIPT_NAME'] = 'village.php';
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => \Resurrection\Security\Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        // Every module table as the test found it, since an uninstall takes the module's hooks, settings and preferences too.
        $this->found = [];
        foreach (self::MODULE_TABLES as $table) $this->found[$table] = db_query('SELECT * FROM ' . $table);
        foreach (['specialtydarkarts', 'specialtythiefskills'] as $module) resurrection_invalidate_module_runtime($module);
    }

    protected function tearDown(): void
    {
        if ($this->found === []) return;
        // The module tables go back as the test found them, whatever it switched, uninstalled or removed.
        foreach ($this->found as $table => $rows) {
            db_query('DELETE FROM ' . $table);
            foreach ($rows as $row) {
                db_query('INSERT INTO ' . $table . ' (' . implode(',', array_map(static fn (string $column): string => "`$column`", array_keys($row))) . ') VALUES ('
                    . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
            }
        }
        massinvalidate('moduleprepare');
        foreach (['specialtydarkarts', 'specialtythiefskills'] as $module) resurrection_invalidate_module_runtime($module);
    }

    /** @return array<string, array<string, mixed>> */
    private static function shapes(string $class): array
    {
        return (new \ReflectionClassConstant($class, 'SHAPES'))->getValue();
    }

    /** @param array<string, mixed> $buffs */
    private static function accepts(array $buffs): bool
    {
        try { BuffState::collection($buffs, []); return true; }
        catch (\DomainException) { return false; }
    }

    private static function skeleton(): array
    {
        return ['name' => '`4Skeleton Warrior', 'hitpoints' => 43.0, 'maxhitpoints' => 43.0, 'attack' => 26.5, 'defense' => 14.5,
            'dyingtext' => '`$Your skeleton warrior crumbles to dust.`n', 'abilities' => ['fight' => true], 'ignorelimit' => true];
    }

    public function testEachModuleChecksItsOwnBuffsExactly(): void
    {
        $dark = self::shapes(DarkArtsBuffState::class);
        $thief = self::shapes(ThievingBuffState::class);
        self::assertSame(['da1', 'da2', 'da3', 'da5', 'da0'], array_keys($dark));
        self::assertSame(['ts1', 'ts2', 'ts3', 'ts5', 'ts0'], array_keys($thief));
        self::assertTrue(activate_module('specialtydarkarts'));
        self::assertTrue(activate_module('specialtythiefskills'));
        foreach (['da3', 'da5', 'da0'] as $id) {
            self::assertSame([$id => $dark[$id]], BuffState::collection([$id => $dark[$id]], []), $id);
            self::assertFalse(self::accepts([$id => ['name' => 'x'] + $dark[$id]]), $id);
            self::assertFalse(self::accepts([$id => ['forged' => 1] + $dark[$id]]), $id);
            self::assertFalse(self::accepts([$id => array_replace($dark[$id], ['schema' => 'module-other'])]), $id);
        }
        self::assertFalse(self::accepts(['da3' => array_replace($dark['da3'], ['badguydmgmod' => 0.7])]), 'an effect the module does not write');
        foreach (['ts3', 'ts5', 'ts0'] as $id) {
            self::assertSame([$id => $thief[$id]], BuffState::collection([$id => $thief[$id]], []), $id);
            self::assertFalse(self::accepts([$id => ['forged' => 1] + $thief[$id]]), $id);
        }
        // The runtime flags a fight adds, and the 1 or 0 the training and PvP suspension writes, are read as before.
        $fought = BuffState::collection(['da3' => $dark['da3'] + ['used' => 1, 'suspended' => 1]], []);
        self::assertSame(['used' => 1, 'suspended' => true], array_slice($fought['da3'], -2));
        self::assertSame('specialtydarkarts', resurrection_exact_buff_owner('da3'));
        self::assertSame('specialtythiefskills', resurrection_exact_buff_owner('ts3'));
        // One module's id is never the other's: a Thieving Skills buff stored under a Dark Arts id is refused.
        self::assertFalse(self::accepts(['da3' => $thief['ts3']]));
        self::assertFalse(self::accepts(['ts3' => $dark['da3']]));
    }

    public function testAnIdTheModuleDoesNotDeclareIsTheVocabularysAndIsNeverAnExactRefusal(): void
    {
        self::assertTrue(activate_module('specialtydarkarts'));
        $dark = self::shapes(DarkArtsBuffState::class);
        // A Dark Arts looking buff under an id the module never declared (da9) is read by the vocabulary like any buff: it
        // passes while it is well formed and is refused only for a field the vocabulary does not have.
        $buff = array_replace($dark['da3'], ['schema' => 'module-specialtydarkarts']);
        self::assertNull(resurrection_exact_buff_owner('da9'));
        self::assertTrue(self::accepts(['da9' => $buff]));
        self::assertFalse(self::accepts(['da9' => ['forged' => 1] + $buff]));
        self::assertNull(resurrection_exact_buff('da9', $buff));
        // The game's own specialty is the one the game still checks by id.
        self::assertNull(resurrection_exact_buff_owner('mp3'));
        self::assertFalse(self::accepts(['mp3' => $buff]));
    }

    public function testTheBuffsStayCheckedWhileTheModuleIsOffAndAreTheVocabularysWhenItIsNotInstalled(): void
    {
        $dark = self::shapes(DarkArtsBuffState::class);
        self::assertTrue(activate_module('specialtydarkarts'));
        deactivate_module('specialtydarkarts');
        $changed = ['da3' => array_replace($dark['da3'], ['badguydmgmod' => 0.7])];
        self::assertFalse(self::accepts($changed));
        self::assertTrue(self::accepts(['da3' => $dark['da3']]));
        // Not installed: nobody owns the id, so a player's buff the module left behind is read like any other and never stops the page.
        db_query('DELETE FROM modules WHERE modulename=?', true, ['specialtydarkarts']);
        resurrection_invalidate_module_runtime('specialtydarkarts');
        self::assertNull(resurrection_exact_buff_owner('da3'));
        self::assertTrue(self::accepts($changed));
        self::assertTrue(self::accepts(['da3' => $dark['da3']]));
        self::assertFalse(self::accepts(['da3' => ['forged' => 1] + $dark['da3']]));
        self::assertSame($changed, resurrection_exact_buffs($changed));
    }

    public function testTheSkeletonWarriorIsTheDarkArtsModulesToCheck(): void
    {
        self::assertTrue(activate_module('specialtydarkarts'));
        $skeleton = self::skeleton();
        self::assertSame(['skeleton_warrior' => $skeleton], CompanionState::collection(['skeleton_warrior' => $skeleton]));
        $flags = array_replace($skeleton, ['hitpoints' => 1.0, 'used' => true, 'suspended' => true]);
        self::assertSame(['skeleton_warrior' => $flags], CompanionState::collection(['skeleton_warrior' => $flags]));
        foreach ([array_replace($skeleton, ['used' => 1]), array_replace($skeleton, ['hitpoints' => 44.0]), array_replace($skeleton, ['name' => 'forged']), null, 'skeleton'] as $bad) {
            try { CompanionState::collection(['skeleton_warrior' => $bad]); self::fail('Accepted ' . json_encode($bad)); }
            catch (\DomainException) { self::assertTrue(true); }
        }
        // Switched off, it is still the module's; with the module's row gone it is read like any companion.
        deactivate_module('specialtydarkarts');
        try { CompanionState::collection(['skeleton_warrior' => array_replace($skeleton, ['name' => 'forged'])]); self::fail('Accepted off'); }
        catch (\DomainException) { self::assertTrue(true); }
        db_query('DELETE FROM modules WHERE modulename=?', true, ['specialtydarkarts']);
        resurrection_invalidate_module_runtime('specialtydarkarts');
        self::assertNull(resurrection_exact_companion_owner('skeleton_warrior'));
        // The vocabulary adds the three messages every companion has, and keeps everything the skeleton holds as it was.
        foreach ([$skeleton, $flags] as $kept) {
            $read = CompanionState::collection(['skeleton_warrior' => $kept])['skeleton_warrior'];
            self::assertSame($kept, array_intersect_key($read, $kept));
            self::assertSame(['healmsg' => '', 'healcompanionmsg' => '', 'magicfailmsg' => ''], array_diff_key($read, $kept));
        }
    }

    /** Decision 2 (2026-12-31): taking the module away takes nothing from the players who have its specialty. */
    public function testRemovingASpecialtyModuleLeavesTheSpecialtyOfItsPlayers(): void
    {
        $acctid = (int)$GLOBALS['session']['user']['acctid'];
        $before = db_query('SELECT specialty FROM accounts WHERE acctid=?', true, [$acctid])[0]['specialty'];
        foreach (['specialtydarkarts' => 'DA', 'specialtythiefskills' => 'TS'] as $module => $code) {
            db_query('UPDATE accounts SET specialty=? WHERE acctid=?', true, [$code, $acctid]);
            self::assertTrue(activate_module($module));
            self::assertTrue(uninstall_module($module), $module);
            self::assertSame($code, db_query('SELECT specialty FROM accounts WHERE acctid=?', true, [$acctid])[0]['specialty'], $module);
        }
        db_query('UPDATE accounts SET specialty=? WHERE acctid=?', true, [$before, $acctid]);
    }
}
