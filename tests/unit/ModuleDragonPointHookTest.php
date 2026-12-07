<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 25: the Dragon Point page cleared the record of loaded modules to an empty array, and
 * module_status() reads both of its halves (0 and 1). A module hooked on dkpointlabels or pdkpointrecalc that
 * declares a requirement is loaded there, its requirement is checked through module_status(), and the page stopped.
 * Named to run after FreshInstallTest: it needs the installed database.
 */
final class ModuleDragonPointHookTest extends TestCase
{
    private const MODULE = 'resurrectiondpfixture';

    protected function setUp(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires installed disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        require_once 'lib/dbwrapper_pdo.php';
        require_once 'lib/constants.php';
        require_once 'lib/datacache.php';
        require_once 'lib/settings.php';
        require_once 'lib/output.php';
        require_once 'lib/modules.php';
        require_once 'lib/translator.php';
        require_once 'lib/sanitize.php';
        require_once 'lib/dragon_points.php';
        self::assertTrue(db_connect($host, getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
    }

    public function testAHookedModuleWithARequirementLoadsOnTheDragonPointPage(): void
    {
        $path = 'modules/' . self::MODULE . '.php';
        self::assertFileDoesNotExist($path);
        // A label hook that adds nothing, and a requirement on an active bundled module.
        file_put_contents($path, '<?php function ' . self::MODULE . '_getmoduleinfo(){return ["name"=>"Fixture","version"=>"1.0","author"=>"Synthetic","category"=>"Tests","requires"=>["racehuman"=>"1.0|Human race"]];}'
            . ' function ' . self::MODULE . '_install(){return true;} function ' . self::MODULE . '_dohook($hook,$args){$GLOBALS["dpfixture_called"]=true;return $args;}');
        $racehuman = db_query('SELECT active FROM modules WHERE modulename=?', true, ['racehuman']);
        self::assertCount(1, $racehuman, 'The fresh install has the Human race module.');
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['acctid' => 2, 'superuser' => 0, 'loggedin' => true]];
        $GLOBALS['translation_namespace_stack'] = [];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = 'newday.php';
        $GLOBALS['blocked_modules'] = []; $GLOBALS['unblocked_modules'] = []; $GLOBALS['block_all_modules'] = false;
        $GLOBALS['output'] = ''; $GLOBALS['navsection'] = '';
        $GLOBALS['dpfixture_called'] = false;
        try {
            db_query('UPDATE modules SET active=1 WHERE modulename=?', true, ['racehuman']);
            db_query('INSERT INTO modules (modulename,active,version) VALUES (?,?,?)', true, [self::MODULE, 1, '1.0']);
            db_query('INSERT INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES (?,?,?,?,?)', true,
                [self::MODULE, 'dkpointlabels', self::MODULE . '_dohook', '', 50]);
            // Whatever an earlier page loaded, the schema starts from a cleared record.
            $GLOBALS['injected_modules'] = [0 => ['racehuman' => true], 1 => []];
            $schema = resurrection_dragon_point_schema();
            self::assertTrue($GLOBALS['dpfixture_called'], 'The hooked module ran.');
            self::assertSame(['at', 'de', 'ff', 'hp', 'unknown'], array_keys($schema['desc']));
            self::assertSame([0 => [self::MODULE => true], 1 => []], $GLOBALS['injected_modules']);
            self::assertNotSame(0, module_status('racehuman') & MODULE_ACTIVE);
        } finally {
            unlink($path);
            db_query('DELETE FROM module_hooks WHERE modulename=?', true, [self::MODULE]);
            db_query('DELETE FROM modules WHERE modulename=?', true, [self::MODULE]);
            db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$racehuman[0]['active'], 'racehuman']);
            $GLOBALS['injected_modules'] = [0 => [], 1 => []];
            unset($GLOBALS['modulehook_queries']['dkpointlabels'], $GLOBALS['modulehook_queries']['pdkpointrecalc']);
        }
    }
}
