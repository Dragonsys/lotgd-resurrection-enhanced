<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 26: a module that is not bundled is admitted only when it is on the compatible list
 * (lib/compatible_modules.php) and every PHP file of one listed version is in the game folder with its listed SHA-256
 * (lib/module_compatibility.php). The check reads the files and never loads them. Before task 26 there was no list:
 * every module that was not bundled was refused.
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
                self::assertSame(['version', 'commit', 'files'], array_keys($entry), $module);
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
}
