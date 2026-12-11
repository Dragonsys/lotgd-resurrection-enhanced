<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 61: the daily maintenance's clean-up of old module values (module_delete_oldvalues(),
 * lib/modules.php) leaves a module alone when its stored record is out of date with its file, instead of stopping the
 * maintenance. docs/MAINT61-20261210.md.
 */
final class ModuleOldValuesTest extends TestCase
{
    private const OK = 'zzoldvalsunitok';
    private const NOSECTION = 'zzoldvalsunitnosec';
    private const GONE = 'zzoldvalsunitgone';

    public static function setUpBeforeClass(): void
    {
        // lib/names.php loads the database wrapper, which installs the application's error handler.
        require_once 'lib/names.php';
        foreach (['settings', 'datacache', 'gamelog', 'modules'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
    }

    private function database(): void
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
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['acctid' => 0, 'loggedin' => true]];
    }

    private static function moduleFile(string $name, string $settings): string
    {
        return "<?php\nfunction {$name}_getmoduleinfo(){ return ['name'=>'{$name}','version'=>'1.0','author'=>'test','category'=>'Test'{$settings}]; }\n"
            . "function {$name}_install(){ return true; }\nfunction {$name}_uninstall(){ return true; }\n";
    }

    private static function cleanUp(): void
    {
        foreach ([self::OK, self::NOSECTION, self::GONE] as $m) {
            db_query('DELETE FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$m]);
            db_query('DELETE FROM ' . db_prefix('module_settings') . ' WHERE modulename=?', true, [$m]);
            if (is_file("modules/{$m}.php")) unlink("modules/{$m}.php");
        }
    }

    public function testAStaleRecordIsLeftAloneAndTheRestIsCleaned(): void
    {
        $this->database();
        self::cleanUp();
        try {
            // A module whose file still declares its settings: the old value goes, the declared one stays.
            file_put_contents('modules/' . self::OK . '.php', self::moduleFile(self::OK, ",'settings'=>['Test,title','keep'=>'Keep,int|1']"));
            // A module whose file no longer has a settings section (replaced without its upgrade): left alone.
            file_put_contents('modules/' . self::NOSECTION . '.php', self::moduleFile(self::NOSECTION, ''));
            // A module whose file is gone (removed without its uninstall): left alone.
            $keys = '|name|version|author|category|download|settings|description|requires|';
            foreach ([self::NOSECTION, self::GONE, self::OK] as $m) {
                db_query('INSERT INTO ' . db_prefix('modules') . " (modulename,formalname,moduleauthor,active,filename,installdate,installedby,category,infokeys,version,download,description,filemoddate) VALUES (?,?,'test',1,?,NOW(),'test','Test',?,'1.0','','',NOW())", true, [$m, $m, $m . '.php', $keys]);
                db_query('INSERT INTO ' . db_prefix('module_settings') . " (modulename,setting,value) VALUES (?,'keep','1'),(?,'old','2')", true, [$m, $m]);
            }
            module_delete_oldvalues('module_settings', 'settings');
            $left = fn (string $m): array => array_column(db_query('SELECT setting FROM ' . db_prefix('module_settings') . ' WHERE modulename=? ORDER BY setting', true, [$m]), 'setting');
            self::assertSame(['keep'], $left(self::OK), 'the old value of an up-to-date module is cleaned up');
            self::assertSame(['keep', 'old'], $left(self::NOSECTION), 'a module whose file lost the section is left alone');
            self::assertSame(['keep', 'old'], $left(self::GONE), 'a module whose file is gone is left alone');
            $log = db_query("SELECT message FROM " . db_prefix('gamelog') . " WHERE category='maintenance' AND message LIKE 'Cleaned up % old values in module_settings%' ORDER BY logid DESC LIMIT 1");
            self::assertNotEmpty($log, 'the clean-up still writes its line to the game log');
        } finally {
            self::cleanUp();
        }
    }

    public function testTheCodeChecksTheRecordBeforeReadingTheFile(): void
    {
        $code = (string)file_get_contents('lib/modules.php');
        $start = strpos($code, 'function module_delete_oldvalues(');
        self::assertNotFalse($start);
        $body = substr($code, $start, 2500);
        self::assertStringContainsString('!is_file("modules/{$mod}.php")', $body);
        self::assertStringContainsString('!isset($info[$key])', $body);
        self::assertLessThan(strpos($body, 'require_once "modules/'), strpos($body, '!is_file('), 'the file is checked before it is loaded');
    }
}
