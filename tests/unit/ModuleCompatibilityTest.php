<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 26: a module that is not bundled is admitted only when it is on the compatible list and every PHP
 * file of one listed version is in the game folder with its listed SHA-256 (lib/module_compatibility.php). The check
 * reads the files and never loads them. Before task 26 there was no list: every module that was not bundled was refused.
 * Since maintenance task 53 the list is lotgd-modules's compatible-modules.json, copied to lib/ at each release and
 * checked strictly when it is read (resurrection_compatible_list_parse()).
 */
final class ModuleCompatibilityTest extends TestCase
{
    private const MODULE = 'resurrectioncompatfixture';
    /** @var list<string> */
    private array $created = [];
    private bool $libCreated = false;

    protected function setUp(): void
    {
        require_once 'lib/module_compatibility.php';
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->created) as $path) {
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        if ($this->libCreated) rmdir('modules/lib');
    }

    private function write(string $path, string $contents): string
    {
        $dir = dirname($path);
        if ($dir === 'modules/lib' && !is_dir($dir)) { mkdir($dir); $this->libCreated = true; }
        elseif (!is_dir($dir)) { mkdir($dir); $this->created[] = $dir; }
        self::assertFileDoesNotExist($path);
        file_put_contents($path, $contents);
        $this->created[] = $path;
        return hash('sha256', str_replace("\r\n", "\n", $contents));
    }

    /**
     * A fixture module of three files (its entry, a library file and one in its own folder) and a list naming them.
     * @return array<string, list<array{version: string, commit: string, files: array<string, string>}>>
     */
    private function fixture(): array
    {
        $m = self::MODULE;
        $files = [
            "modules/$m.php" => $this->write("modules/$m.php", "<?php\nfunction {$m}_getmoduleinfo(){ return ['name'=>'Fixture','version'=>'2.0','author'=>'Synthetic','category'=>'Tests']; }\n"
                . "function {$m}_install(){ return true; }\nfunction {$m}_uninstall(){ return true; }\nthrow new \\LogicException('loaded');\n"),
            "modules/lib/{$m}_lib.php" => $this->write("modules/lib/{$m}_lib.php", "<?php\nthrow new \\LogicException('loaded');\n"),
            "modules/$m/part.php" => $this->write("modules/$m/part.php", "<?php\nthrow new \\LogicException('loaded');\n"),
        ];
        return [$m => [['version' => '2.0', 'commit' => str_repeat('a', 40), 'files' => $files]]];
    }

    public function test_listed_files_that_match_admit_the_listed_version_without_loading_them(): void
    {
        $list = $this->fixture();
        self::assertSame('2.0', resurrection_module_compatible(self::MODULE, $list));
        self::assertFalse(function_exists(self::MODULE . '_getmoduleinfo'), 'the check loaded the module');
        // A copy saved with CRLF line ends is the same code.
        $path = 'modules/' . self::MODULE . '.php';
        file_put_contents($path, str_replace("\n", "\r\n", (string)file_get_contents($path)));
        self::assertSame('2.0', resurrection_module_compatible(self::MODULE, $list));
    }

    public function test_a_changed_or_missing_file_is_refused_even_at_the_same_version(): void
    {
        $list = $this->fixture();
        $m = self::MODULE;
        foreach (["modules/$m.php", "modules/lib/{$m}_lib.php", "modules/$m/part.php"] as $path) {
            $original = (string)file_get_contents($path);
            file_put_contents($path, $original . "// one more line\n");
            self::assertNull(resurrection_module_compatible($m, $list), $path);
            unlink($path);
            self::assertNull(resurrection_module_compatible($m, $list), $path . ' missing');
            file_put_contents($path, $original);
            self::assertSame('2.0', resurrection_module_compatible($m, $list), $path . ' restored');
        }
    }

    public function test_another_listed_version_that_matches_is_the_one_admitted(): void
    {
        $list = $this->fixture();
        $current = $list[self::MODULE][0];
        $older = ['version' => '1.9', 'commit' => str_repeat('b', 40), 'files' => array_map(static fn (): string => str_repeat('0', 64), $current['files'])];
        self::assertSame('2.0', resurrection_module_compatible(self::MODULE, [self::MODULE => [$older, $current]]));
        self::assertNull(resurrection_module_compatible(self::MODULE, [self::MODULE => [$older]]));
    }

    public function test_unlisted_and_bundled_names_are_not_compatible_modules(): void
    {
        $list = $this->fixture();
        self::assertNull(resurrection_module_compatible(self::MODULE, []));
        self::assertNull(resurrection_module_compatible('nosuchmodule', $list));
        // A bundled module is admitted as bundled, never through the list, whatever the list says.
        $hash = hash('sha256', str_replace("\r\n", "\n", (string)file_get_contents('modules/fairy.php')));
        self::assertNull(resurrection_module_compatible('fairy', ['fairy' => [['version' => '1.1', 'commit' => str_repeat('a', 40), 'files' => ['modules/fairy.php' => $hash]]]]));
        self::assertTrue(resurrection_module_admitted('fairy'));
        self::assertFalse(resurrection_module_admitted(self::MODULE), 'the fixture is not on the shipped list');
        self::assertSame('Not a bundled module, and not on the compatible module list', resurrection_module_refusal(self::MODULE));
        self::assertNull(resurrection_module_refusal('fairy'));
    }

    public function test_the_shipped_list_names_only_modules_that_are_not_bundled_each_file_once(): void
    {
        $list = resurrection_compatible_modules();
        self::assertArrayHasKey('mutemod', $list);
        self::assertGreaterThanOrEqual(200, count($list));
        $owners = [];
        foreach ($list as $module => $versions) {
            self::assertMatchesRegularExpression('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module);
            self::assertNotContains($module, resurrection_bundled_modules());
            self::assertNotSame([], $versions, $module);
            self::assertSame(count($versions), count(array_unique(array_column($versions, 'version'))), $module);
            foreach ($versions as $entry) {
                self::assertSame(['version', 'commit', 'min_game', 'files'], array_keys($entry), $module);
                self::assertNotSame('', $entry['version'], $module);
                self::assertMatchesRegularExpression('/\A[0-9a-f]{40}\z/', $entry['commit'], $module);
                self::assertArrayHasKey("modules/$module.php", $entry['files'], $module);
                foreach ($entry['files'] as $path => $hash) {
                    self::assertMatchesRegularExpression('#\Amodules/(' . preg_quote($module, '#') . '\.php|lib/[^/]+\.php|' . preg_quote($module, '#') . '/[^\0]+\.php)\z#', $path);
                    self::assertStringNotContainsString('..', $path);
                    self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $hash, $path);
                    self::assertSame($module, $owners[$path] ??= $module, $path . ' is listed for two modules');
                }
            }
        }
    }

    /** A valid format 1 list of one module, as text, with $change applied to its decoded form. */
    private static function listText(?callable $change = null): string
    {
        $data = ['format' => 1, 'modules' => ['somemodule' => [
            ['version' => '2.0.1', 'commit' => str_repeat('a', 40), 'min_game' => '1.5.0',
             'files' => ['modules/somemodule.php' => str_repeat('1', 64), 'modules/lib/somelib.php' => str_repeat('2', 64),
                         'modules/somemodule/part.php' => str_repeat('3', 64)]],
            ['version' => '2.0', 'commit' => str_repeat('b', 40), 'min_game' => '1.5.0',
             'files' => ['modules/somemodule.php' => str_repeat('4', 64)]],
        ]]];
        if ($change !== null) $change($data);
        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    public function test_a_valid_list_reads_as_the_game_uses_it(): void
    {
        $list = resurrection_compatible_list_parse(self::listText(), '1.6.0-dev');
        self::assertSame(['somemodule'], array_keys((array)$list));
        self::assertSame(['2.0.1', '2.0'], array_column($list['somemodule'], 'version'));
        self::assertSame([], resurrection_compatible_list_parse('{"format": 1, "modules": {}}', '1.6.0-dev'));
    }

    public function test_a_list_that_breaks_any_rule_is_refused_whole(): void
    {
        $cases = [
            'not JSON' => 'format: 1',
            'a list at the top' => '[1]',
            'another format' => self::listText(static function (array &$d): void { $d['format'] = 2; }),
            'a format that does not exist' => self::listText(static function (array &$d): void { $d['format'] = 3; }),
            'a format 1 entry with a source' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][0]['from'] = 'converted'; }),
            'a format 1 entry with a zip' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][0] += ['from' => 'enhanced', 'zip' => ['path' => 'enhanced/somemodule/somemodule.zip', 'sha256' => str_repeat('9', 64)]]; }),
            'the format as text' => self::listText(static function (array &$d): void { $d['format'] = '1'; }),
            'an extra top key' => self::listText(static function (array &$d): void { $d['extra'] = true; }),
            'a bad module name' => self::listText(static function (array &$d): void { $d['modules']['../x'] = $d['modules']['somemodule']; }),
            'a bundled module' => self::listText(static function (array &$d): void { $d['modules']['fairy'] = $d['modules']['somemodule']; }),
            'no entries' => self::listText(static function (array &$d): void { $d['modules']['somemodule'] = []; }),
            'a version twice' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][1]['version'] = '2.0.1'; }),
            'a missing key' => self::listText(static function (array &$d): void { unset($d['modules']['somemodule'][0]['min_game']); }),
            'an extra key' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][0]['note'] = 'x'; }),
            'an empty version' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][0]['version'] = ''; }),
            'a short commit' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][0]['commit'] = 'abc'; }),
            'a min_game that is not SemVer' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][0]['min_game'] = '1.5'; }),
            'no entry file' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][1]['files'] = ['modules/lib/somelib.php' => str_repeat('4', 64)]; }),
            'a path outside modules' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][0]['files']['lib/x.php'] = str_repeat('5', 64); }),
            'a path that climbs' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][0]['files']['modules/somemodule/../x.php'] = str_repeat('5', 64); }),
            'an upper-case hash' => self::listText(static function (array &$d): void { $d['modules']['somemodule'][0]['files']['modules/somemodule.php'] = str_repeat('A', 64); }),
            'a file listed for two modules' => self::listText(static function (array &$d): void {
                $d['modules']['othermodule'] = [['version' => '1.0', 'commit' => str_repeat('c', 40), 'min_game' => '1.5.0',
                    'files' => ['modules/othermodule.php' => str_repeat('6', 64), 'modules/lib/somelib.php' => str_repeat('2', 64)]]];
            }),
        ];
        foreach ($cases as $case => $text) {
            self::assertNull(resurrection_compatible_list_parse($text, '1.6.0-dev'), $case);
        }
    }

    /** A valid format 2 list of two modules, as text, with $change applied to its decoded form. */
    private static function listText2(?callable $change = null): string
    {
        $data = ['format' => 2, 'modules' => [
            'somemodule' => [
                ['version' => '1.2.1', 'commit' => str_repeat('a', 40), 'min_game' => '1.8.0-dev', 'files' => ['modules/somemodule.php' => str_repeat('1', 64)],
                 'from' => 'enhanced', 'zip' => ['path' => 'enhanced/somemodule/somemodule.zip', 'sha256' => str_repeat('7', 64)]],
                ['version' => '1.0', 'commit' => str_repeat('b', 40), 'min_game' => '1.5.0', 'files' => ['modules/somemodule.php' => str_repeat('2', 64)],
                 'from' => 'enhanced'],
            ],
            'othermodule' => [
                ['version' => '2.1.0', 'commit' => str_repeat('c', 40), 'min_game' => '1.5.0', 'files' => ['modules/othermodule.php' => str_repeat('3', 64)],
                 'from' => 'converted'],
            ],
        ]];
        if ($change !== null) $change($data);
        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    public function test_a_valid_format_2_list_reads_with_its_sources_and_zips(): void
    {
        $list = (array)resurrection_compatible_list_parse(self::listText2(), '2.0.0-dev');
        self::assertSame(['somemodule', 'othermodule'], array_keys($list));
        self::assertSame(['version', 'commit', 'min_game', 'files', 'from', 'zip'], array_keys($list['somemodule'][0]));
        self::assertSame(['version', 'commit', 'min_game', 'files', 'from'], array_keys($list['somemodule'][1]));
        self::assertSame(['version', 'commit', 'min_game', 'files', 'from'], array_keys($list['othermodule'][0]));
        self::assertSame(['path' => 'enhanced/somemodule/somemodule.zip', 'sha256' => str_repeat('7', 64)], $list['somemodule'][0]['zip']);
        self::assertSame(['enhanced', 'enhanced', 'converted'], [$list['somemodule'][0]['from'], $list['somemodule'][1]['from'], $list['othermodule'][0]['from']]);
        // The game below an entry's min_game leaves it out, in this format as in the other.
        self::assertSame(['1.0'], array_column((array)resurrection_compatible_list_parse(self::listText2(), '1.7.0')['somemodule'], 'version'));
    }

    public function test_a_format_2_list_that_breaks_any_rule_is_refused_whole(): void
    {
        $change = static fn (callable $do): string => self::listText2(static function (array &$d) use ($do): void { $do($d['modules']); });
        $cases = [
            'a missing source' => $change(static function (array &$m): void { unset($m['othermodule'][0]['from']); }),
            'a source that is not a known word' => $change(static function (array &$m): void { $m['othermodule'][0]['from'] = 'elsewhere'; }),
            'a source that is not text' => $change(static function (array &$m): void { $m['othermodule'][0]['from'] = ['converted']; }),
            'a source in capitals' => $change(static function (array &$m): void { $m['othermodule'][0]['from'] = 'Enhanced'; }),
            'an extra key' => $change(static function (array &$m): void { $m['othermodule'][0]['note'] = 'x'; }),
            'a missing key' => $change(static function (array &$m): void { unset($m['somemodule'][1]['commit']); }),
            'a zip on a converted entry' => $change(static function (array &$m): void { $m['othermodule'][0]['zip'] = ['path' => 'enhanced/othermodule/othermodule.zip', 'sha256' => str_repeat('7', 64)]; }),
            'a zip for another module' => $change(static function (array &$m): void { $m['somemodule'][0]['zip']['path'] = 'enhanced/othermodule/othermodule.zip'; }),
            'a zip that climbs' => $change(static function (array &$m): void { $m['somemodule'][0]['zip']['path'] = 'enhanced/somemodule/../somemodule/somemodule.zip'; }),
            'a zip from another folder' => $change(static function (array &$m): void { $m['somemodule'][0]['zip']['path'] = 'converted/somemodule/somemodule.zip'; }),
            'a zip with another name' => $change(static function (array &$m): void { $m['somemodule'][0]['zip']['path'] = 'enhanced/somemodule/other.zip'; }),
            'an upper-case zip hash' => $change(static function (array &$m): void { $m['somemodule'][0]['zip']['sha256'] = str_repeat('A', 64); }),
            'a short zip hash' => $change(static function (array &$m): void { $m['somemodule'][0]['zip']['sha256'] = str_repeat('a', 63); }),
            'an extra key in the zip' => $change(static function (array &$m): void { $m['somemodule'][0]['zip']['size'] = 5; }),
            'the zip as text' => $change(static function (array &$m): void { $m['somemodule'][0]['zip'] = 'enhanced/somemodule/somemodule.zip'; }),
            'a version twice' => $change(static function (array &$m): void { $m['somemodule'][1]['version'] = '1.2.1'; }),
            'a path outside modules' => $change(static function (array &$m): void { $m['othermodule'][0]['files']['lib/x.php'] = str_repeat('5', 64); }),
            'another format' => self::listText2(static function (array &$d): void { $d['format'] = 3; }),
            'the format as text' => self::listText2(static function (array &$d): void { $d['format'] = '2'; }),
            'an extra top key' => self::listText2(static function (array &$d): void { $d['extra'] = true; }),
        ];
        foreach ($cases as $case => $text) {
            self::assertNull(resurrection_compatible_list_parse($text, '2.0.0-dev'), $case);
        }
    }

    public function test_an_entry_for_a_newer_game_is_left_out(): void
    {
        $text = self::listText(static function (array &$d): void {
            $d['modules']['somemodule'][0]['min_game'] = '1.6.0';
            $d['modules']['newmodule'] = [['version' => '1.0', 'commit' => str_repeat('c', 40), 'min_game' => '2.0.0',
                'files' => ['modules/newmodule.php' => str_repeat('7', 64)]]];
        });
        $list = (array)resurrection_compatible_list_parse($text, '1.6.0-dev');
        self::assertSame(['somemodule'], array_keys($list), 'a module with no entry for this game is left out');
        self::assertSame(['2.0'], array_column($list['somemodule'], 'version'), '1.6.0 is newer than 1.6.0-dev');
        self::assertSame(['2.0.1', '2.0'], array_column((array)resurrection_compatible_list_parse($text, '1.6.0')['somemodule'], 'version'));
    }

    public function test_semver_precedence(): void
    {
        $ordered = ['1.0.0-alpha', '1.0.0-alpha.1', '1.0.0-alpha.beta', '1.0.0-beta', '1.0.0-beta.2', '1.0.0-beta.11',
                    '1.0.0-rc.1', '1.0.0', '1.5.0', '1.6.0-dev', '1.6.0', '1.10.0', '2.0.0'];
        foreach ($ordered as $i => $lower) {
            self::assertSame(0, resurrection_semver_compare($lower, $lower), $lower);
            foreach (array_slice($ordered, $i + 1) as $higher) {
                self::assertSame(-1, resurrection_semver_compare($lower, $higher), "$lower < $higher");
                self::assertSame(1, resurrection_semver_compare($higher, $lower), "$higher > $lower");
            }
        }
    }

    public function test_the_shipped_list_is_the_locked_copy_and_reads_whole(): void
    {
        $text = (string)file_get_contents(RESURRECTION_COMPATIBLE_LIST);
        $lock = (string)file_get_contents('lib/compatible-modules.lock');
        self::assertMatchesRegularExpression('/^repository Dragonsys\/lotgd-modules$/m', $lock);
        self::assertMatchesRegularExpression('/^commit [0-9a-f]{40}$/m', $lock);
        self::assertStringContainsString("\nsha256 " . hash('sha256', $text) . "\n", $lock);
        $whole = json_decode($text, true, 8, JSON_THROW_ON_ERROR)['modules'];
        // Nothing in the shipped copy is too new for the game it ships with.
        self::assertSame(array_keys($whole), array_keys(resurrection_compatible_modules()));
        self::assertSame(array_sum(array_map('count', $whole)), array_sum(array_map('count', resurrection_compatible_modules())));
    }
}
