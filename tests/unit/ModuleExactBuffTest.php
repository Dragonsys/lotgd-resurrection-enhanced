<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use Modules\CedriksPotions\TransmutationState;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\BuffState;

require_once __DIR__ . '/../../lib/dbwrapper_pdo.php';
require_once __DIR__ . '/../../modules/cedrikspotions/TransmutationState.php';

/**
 * The exact shape of a buff a module owns (maintenance task 170, issue #281; docs/MAINT170-20261231.md). The game's buff
 * schema used to name the Transmutation Sickness buff and check it by an exact schema of its own; now the potion shop
 * declares it in `exact_buffs` and answers `cedrikspotions_exactbuff()`, and the game asks the module wherever it is
 * installed, on or off. Without the module the buff is read by the schema's vocabulary like any other. Runs after
 * FreshInstallTest against its disposable schema.
 */
final class ModuleExactBuffTest extends TestCase
{
    /** @var list<array<string, mixed>> the rows of `modules` as the test found them */
    private array $found = [];

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['constants','datacache','settings','modules','output','translator','sanitize','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil','module_declarations'] as $library) require_once 'lib/' . $library . '.php';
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
        $this->found = db_query('SELECT * FROM modules');
        resurrection_invalidate_module_runtime('cedrikspotions');
    }

    protected function tearDown(): void
    {
        if ($this->found === []) return;
        // The modules table goes back as the test found it, whatever it switched or removed.
        db_query('DELETE FROM modules');
        foreach ($this->found as $row) {
            db_query('INSERT INTO modules (' . implode(',', array_map(static fn (string $column): string => "`$column`", array_keys($row))) . ') VALUES ('
                . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
        }
        resurrection_invalidate_module_runtime('cedrikspotions');
    }

    /** @return array<string, int|float|string> */
    private static function potion(): array
    {
        return TransmutationState::create(3, .75, .75, 1);
    }

    /** @param array<string, mixed> $buffs */
    private static function accepts(array $buffs): bool
    {
        try { BuffState::collection($buffs, []); return true; }
        catch (\DomainException) { return false; }
    }

    public function testTheModuleThatWritesThePotionChecksItsExactShape(): void
    {
        self::assertTrue(activate_module('cedrikspotions'));
        $potion = self::potion();
        $stored = array_replace($potion, ['rounds' => '3', 'atkmod' => '0.75']);
        self::assertSame(['transmute' => $potion], BuffState::collection(['transmute' => $stored], []));
        // The runtime flags a fight adds come back in the order the module stores them.
        $fought = BuffState::collection(['transmute' => $potion + ['suspended' => 0, 'used' => 1]], []);
        self::assertSame(['used', 'suspended'], array_slice(array_keys($fought['transmute']), -2));
        // A text the vocabulary would take is not the module's buff.
        self::assertFalse(self::accepts(['transmute' => ['name' => 'x'] + $potion]));
        self::assertFalse(self::accepts(['transmute' => ['forged' => 1] + $potion]));
        self::assertFalse(self::accepts(['transmute' => array_replace($potion, ['schema' => 'module-other'])]));
        self::assertSame('cedrikspotions', resurrection_exact_buff_owner('transmute'));
        self::assertNull(resurrection_exact_buff('mount', ['name' => 'anything']));
    }

    /** The stored potion's own check, which the page load runs first and answers with its own 400. */
    public function testAStoredPotionThatTheModuleRefusesStopsTheListCheck(): void
    {
        self::assertTrue(activate_module('cedrikspotions'));
        $first = self::potion();
        self::assertSame(['transmute' => $first], resurrection_exact_buffs(['transmute' => $first]));
        self::assertSame(['other' => ['rounds' => 5]], resurrection_exact_buffs(['other' => ['rounds' => 5]]));
        foreach ([null, [], array_replace($first, ['rounds' => 0]), array_replace($first, ['rounds' => -1]), array_replace($first, ['rounds' => 2147483648]),
                  array_replace($first, ['atkmod' => '<attack>']), array_replace($first, ['defmod' => []]), $first + ['forged' => 1]] as $invalid) {
            try { resurrection_exact_buffs(['transmute' => $invalid]); self::fail('Accepted ' . json_encode($invalid)); }
            catch (\DomainException) { self::assertTrue(true); }
        }
    }

    public function testTheBuffStaysCheckedWhileTheModuleIsOffAndIsTheVocabularysWhenItIsNotInstalled(): void
    {
        self::assertTrue(activate_module('cedrikspotions'));
        deactivate_module('cedrikspotions');
        $bad = ['transmute' => ['name' => 'x'] + self::potion()];
        self::assertFalse(self::accepts($bad));
        self::assertTrue(self::accepts(['transmute' => self::potion()]));
        // Not installed: nobody owns the id, and the schema's vocabulary reads the buff as it reads any other.
        db_query('DELETE FROM modules WHERE modulename=?', true, ['cedrikspotions']);
        resurrection_invalidate_module_runtime('cedrikspotions');
        self::assertNull(resurrection_exact_buff_owner('transmute'));
        self::assertTrue(self::accepts($bad));
        self::assertTrue(self::accepts(['transmute' => self::potion()]));
        self::assertFalse(self::accepts(['transmute' => ['forged' => 1] + self::potion()]));
        self::assertSame($bad, resurrection_exact_buffs($bad));
    }
}
