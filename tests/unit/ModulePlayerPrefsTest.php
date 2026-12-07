<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 25: a module's user_ and check_ preferences save from Preferences when the value fits the type the
 * page showed (lib/prefs_module.php). Before it prefs.php refused every one ("Unsupported user preference descriptor").
 * Named to run after FreshInstallTest: it needs the installed database.
 */
final class ModulePlayerPrefsTest extends TestCase
{
    private const MODULE = 'resurrectionprefsfixture';
    private string $path = 'modules/' . self::MODULE . '.php';
    private int $acctid = 0;

    protected function setUp(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires installed disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        foreach (['dbwrapper_pdo', 'constants', 'datacache', 'settings', 'datetime', 'output', 'modules', 'translator', 'sanitize', 'prefs_module'] as $lib) {
            require_once "lib/$lib.php";
        }
        self::assertTrue(db_connect($host, getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        $this->acctid = (int)db_query('SELECT acctid FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0]['acctid'];
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['acctid' => $this->acctid, 'superuser' => 0, 'loggedin' => true]];
        $GLOBALS['translation_namespace_stack'] = [];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = 'prefs.php';
        $GLOBALS['blocked_modules'] = []; $GLOBALS['unblocked_modules'] = []; $GLOBALS['block_all_modules'] = false;
        $GLOBALS['output'] = ''; $GLOBALS['navsection'] = '';
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['module_prefs'] = [];
        unset($GLOBALS['modulehook_queries']['checkuserpref'], $GLOBALS['modulehook_queries']['notifyuserprefchange']);
        $GLOBALS['prefsfixture'] = ['allow' => true, 'notified' => []];
        self::assertFileDoesNotExist($this->path);
        $m = self::MODULE;
        file_put_contents($this->path, <<<PHP
<?php
function {$m}_getmoduleinfo(){ return ["name"=>"Prefs fixture","version"=>"1.0","author"=>"Synthetic","category"=>"Tests","prefs"=>[
    "Fixture preferences,title",
    "user_flag"=>"Show it,bool|0",
    "user_count"=>"How many,int,1,10|3",
    "user_colour"=>"Colour,enum,red,Red,blue,Blue|red",
    "user_note"=>"Note,string,5|",
    "user_seen"=>"Seen,viewonly|x",
    "user_odd"=>"Odd,checklist,a,A",
    "user_sized"=>["Size %s,int","(1 to 9)"],
    "check_secret"=>"Secret,bool|0",
    "internal"=>"Internal,int|0",
]]; }
function {$m}_install(){ return true; }
function {$m}_dohook(\$hook,\$args){
    if (\$hook === "checkuserpref") { \$args["allow"] = \$GLOBALS["prefsfixture"]["allow"]; }
    if (\$hook === "notifyuserprefchange") { \$GLOBALS["prefsfixture"]["notified"][] = \$args; }
    return \$args;
}
PHP);
        db_query('INSERT INTO modules (modulename,active,version,infokeys) VALUES (?,?,?,?)', true, [self::MODULE, 1, '1.0', '|name|version|author|category|prefs|']);
        foreach (['checkuserpref', 'notifyuserprefchange'] as $hook) {
            db_query('INSERT INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES (?,?,?,?,?)', true,
                [self::MODULE, $hook, self::MODULE . '_dohook', '', 50]);
        }
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) unlink($this->path);
        if (function_exists('db_query') && isset($GLOBALS['dbinfo'])) {
            foreach (['module_hooks', 'modules', 'module_userprefs'] as $table) {
                db_query("DELETE FROM $table WHERE modulename=?", true, [self::MODULE]);
            }
        }
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['module_prefs'] = [];
    }

    /** @return array<string, string> */
    private function stored(): array
    {
        $rows = db_query('SELECT setting,value FROM module_userprefs WHERE modulename=? AND userid=? ORDER BY setting', true, [self::MODULE, $this->acctid]);
        return array_column($rows, 'value', 'setting');
    }

    /** @param array<string, string> $post */
    private function refusal(array $post): array
    {
        try { resurrection_prefs_module_patch($post); }
        catch (\DomainException $error) { return [$error->getCode(), $error->getMessage()]; }
        self::fail('Not refused: ' . json_encode($post));
    }

    public function testDeclaredTypedValuesSaveAndOnlyChangesAreWritten(): void
    {
        $f = self::MODULE . '___';
        $patch = resurrection_prefs_module_patch([
            'language' => 'en', $f . 'user_flag' => '1', $f . 'user_count' => '3', $f . 'user_colour' => 'blue',
            $f . 'user_note' => "O'Re", $f . 'user_seen' => 'forged', $f . 'user_sized' => '7', $f . 'check_secret' => '1',
        ]);
        // The view-only preference is shown and never saved; the account's own fields are not the module's.
        self::assertSame([self::MODULE => ['user_flag' => '1', 'user_count' => '3', 'user_colour' => 'blue', 'user_note' => "O'Re",
            'user_sized' => '7', 'check_secret' => '1']], $patch);
        self::assertSame([], $this->stored());
        resurrection_prefs_module_save($patch);
        // user_count posted its default, 3: unchanged, so no hook. Reading the default stores it, as get_module_pref()
        // has since 1.1.2.
        self::assertSame(['check_secret' => '1', 'user_colour' => 'blue', 'user_count' => '3', 'user_flag' => '1', 'user_note' => "O'Re", 'user_sized' => '7'], $this->stored());
        self::assertSame(['user_flag', 'user_colour', 'user_note', 'user_sized', 'check_secret'], array_column($GLOBALS['prefsfixture']['notified'], 'name'));
        self::assertSame(['name' => 'user_colour', 'old' => 'red', 'new' => 'blue'], $GLOBALS['prefsfixture']['notified'][1]);
        // The same post again changes nothing.
        $GLOBALS['prefsfixture']['notified'] = [];
        resurrection_prefs_module_save($patch);
        self::assertSame([], $GLOBALS['prefsfixture']['notified']);
        resurrection_prefs_module_save([self::MODULE => ['user_flag' => '0']]);
        self::assertSame('0', $this->stored()['user_flag']);
        self::assertSame([['name' => 'user_flag', 'old' => '1', 'new' => '0']], $GLOBALS['prefsfixture']['notified']);
    }

    public function testAValueThatDoesNotFitItsTypeIsRefusedBeforeAnythingIsWritten(): void
    {
        $f = self::MODULE . '___';
        $invalid = [400, 'Your preferences were not saved: a value is not valid. Nothing was changed.'];
        foreach ([['user_flag', '2'], ['user_flag', ''], ['user_count', '11'], ['user_count', '0'], ['user_count', '2.5'],
                  ['user_colour', 'green'], ['user_note', '123456'], ['user_sized', 'x'], ['check_secret', 'yes']] as [$name, $value]) {
            self::assertSame($invalid, $this->refusal([$f . 'user_flag' => '1', $f . $name => $value]), "$name=$value");
        }
        self::assertSame([400, 'Unsupported user preference descriptor.'], $this->refusal([$f . 'user_odd' => 'a']));
        self::assertSame([400, 'Unknown user preference.'], $this->refusal([$f . 'user_forged' => '1']));
        foreach (['internal', 'user_flag___x', 'user_'] as $name) {
            self::assertSame([400, 'Invalid preference namespace.'], $this->refusal([$f . $name => '1']), $name);
        }
        self::assertSame([403, 'Preference module unavailable.'], $this->refusal(['absentmodule___user_flag' => '1']));
        db_query('UPDATE modules SET active=0 WHERE modulename=?', true, [self::MODULE]);
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        self::assertSame([403, 'Preference module unavailable.'], $this->refusal([$f . 'user_flag' => '1']));
        self::assertSame([], $this->stored());
    }

    public function testACheckPreferenceSavesOnlyWhileTheHookShowsIt(): void
    {
        $f = self::MODULE . '___';
        self::assertSame(['Secret,bool', '0'], resurrection_prefs_module_field(self::MODULE, 'check_secret', 'Secret,bool|0'));
        $GLOBALS['prefsfixture']['allow'] = false;
        self::assertNull(resurrection_prefs_module_field(self::MODULE, 'check_secret', 'Secret,bool|0'));
        self::assertSame([403, 'Preference module unavailable.'], $this->refusal([$f . 'check_secret' => '1']));
        // A user_ preference is not asked about.
        self::assertSame(['Show it,bool', '0'], resurrection_prefs_module_field(self::MODULE, 'user_flag', 'Show it,bool|0'));
        // A declaration with no default: 1.1.2 read the missing default, a warning PHP 8 makes fatal here.
        $GLOBALS['prefsfixture']['allow'] = true;
        self::assertSame(['Secret,bool', null], resurrection_prefs_module_field(self::MODULE, 'check_secret', 'Secret,bool'));
        self::assertSame(['Size (1 to 9),int'], resurrection_prefs_module_declaration(['Size %s,int', '(1 to 9)']));
    }
}
