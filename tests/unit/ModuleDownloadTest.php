<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Update\ModuleDownloadRefusal;
use Resurrection\Update\ModuleZip;

/**
 * Downloading a module's zip from the Modules page (maintenance task 161, issue #21; lib/module_download.php and
 * src/Update/ModuleZip.php). The compatible list's two new fields are read and checked; only an enhanced entry with a zip
 * is ever offered, and only for a game that meets its min_game; with the setting off nothing is offered or fetched; the
 * zip is fetched at the entry's commit, refused unless its SHA-256 is the listed one, then unpacked by strict rules into
 * the right paths, all or nothing; an install refuses a module already on disk and an update replaces the files of an
 * older listed version. The zips are made here with ZipArchive in a temporary game folder, and the connection is a
 * stand-in; the connection itself (a local HTTPS server) is tests/tooling/test_module_download_http.py.
 */
final class ModuleDownloadTest extends TestCase
{
    private const string MODULE = 'dltest';
    private const string COMMIT = 'abcdef0123456789abcdef0123456789abcdef01';

    private string $root = '';
    private string $cwd = '';
    /** @var array<string, mixed>|null */
    private ?array $savedSettings = null;

    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
        chdir(dirname(__DIR__, 2));
        require_once 'lib/module_download.php';
        require_once 'lib/admin_table.php';
    }

    protected function setUp(): void
    {
        $this->cwd = (string)getcwd();
        $this->savedSettings = \is_array($GLOBALS['settings'] ?? null) ? $GLOBALS['settings'] : null;
        $GLOBALS['settings'] = ['module_download' => '1'];
        $this->root = sys_get_temp_dir() . '/rzdl-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/modules', 0755, true);
        mkdir($this->root . '/assets', 0755);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        $GLOBALS['settings'] = $this->savedSettings;
        self::remove($this->root);
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) { unlink($path); return; }
        if (!is_dir($path)) return;
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') self::remove($path . '/' . $entry);
        }
        rmdir($path);
    }

    /** @return array<string, string> the files of one version of the fixture module, as a zip holds them */
    private static function files(string $version = '1.0'): array
    {
        $m = self::MODULE;
        return [
            "modules/$m.php" => "<?php\nfunction {$m}_getmoduleinfo(){ return ['name'=>'Fixture','version'=>'$version','author'=>'Synthetic','category'=>'Tests']; }\n"
                . "function {$m}_install(){ return true; }\nfunction {$m}_uninstall(){ return true; }\nthrow new \\LogicException('loaded');\n",
            "modules/lib/{$m}_lib.php" => "<?php\n// library $version\nthrow new \\LogicException('loaded');\n",
            "modules/$m/part.php" => "<?php\n// part $version\nthrow new \\LogicException('loaded');\n",
            "assets/$m/scene.webp" => "RIFF....WEBPfake-$version",
            "assets/$m/LICENSE" => "License $version\n",
            "docs/$m/README.md" => "# Fixture $version\n",
        ];
    }

    /**
     * A zip's bytes: the files given, then $tweak(ZipArchive) for anything a plain file cannot say.
     * @param array<string, string> $files
     */
    private static function zip(array $files, ?callable $tweak = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rzzip');
        self::assertIsString($path);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        foreach ($files as $name => $contents) self::assertTrue($zip->addFromString((string)$name, $contents), $name);
        if ($tweak !== null) $tweak($zip);
        self::assertTrue($zip->close());
        $bytes = (string)file_get_contents($path);
        unlink($path);
        return $bytes;
    }

    /**
     * A list entry for a version whose files are $files (the PHP ones are listed) and whose zip is $bytes.
     * @param array<string, string> $files
     * @return array<string, mixed>
     */
    private static function entry(string $version, array $files, string $bytes, array $more = []): array
    {
        $listed = [];
        foreach ($files as $path => $contents) {
            if (str_starts_with($path, 'modules/')) $listed[$path] = hash('sha256', str_replace("\r\n", "\n", $contents));
        }
        return ['version' => $version, 'commit' => self::COMMIT, 'min_game' => '1.5.0', 'files' => $listed, 'from' => 'enhanced',
            'zip' => ['path' => 'enhanced/' . self::MODULE . '/' . self::MODULE . '.zip', 'sha256' => hash('sha256', $bytes)]] + $more;
    }

    /** @return array{0: array<string, list<array<string, mixed>>>, 1: string} a list with one version, and its zip */
    private static function oneVersion(string $version = '1.0'): array
    {
        $files = self::files($version);
        $bytes = self::zip($files);
        return [[self::MODULE => [self::entry($version, $files, $bytes)]], $bytes];
    }

    /** @return array<string, string> every file under the folder: path => contents */
    private function tree(): array
    {
        $found = [];
        $walk = function (string $dir) use (&$walk, &$found): void {
            foreach (scandir($dir) ?: [] as $name) {
                if ($name === '.' || $name === '..') continue;
                $full = $dir . '/' . $name;
                if (is_dir($full)) $walk($full); else $found[substr($full, strlen($this->root) + 1)] = (string)file_get_contents($full);
            }
        };
        $walk($this->root);
        ksort($found);
        return $found;
    }

    /** The stand-in connection: returns $bytes and records what it was asked for. */
    private static function fetching(string $bytes, array &$asked): callable
    {
        return static function (string $commit, string $path) use ($bytes, &$asked): string {
            $asked[] = [$commit, $path];
            return $bytes;
        };
    }

    /** @param array<string, mixed> $change */
    private static function listText(array $change = []): string
    {
        $entry = ['version' => '1.0', 'commit' => self::COMMIT, 'min_game' => '1.5.0', 'files' => ['modules/dltest.php' => str_repeat('1', 64)],
            'from' => 'enhanced', 'zip' => ['path' => 'enhanced/dltest/dltest.zip', 'sha256' => str_repeat('2', 64)]];
        return json_encode(['format' => 2, 'modules' => ['dltest' => [array_replace($entry, $change)]]], JSON_THROW_ON_ERROR);
    }

    // The list's two new fields ------------------------------------------------------------------------------------

    public function testTheNewFieldsAreReadAndAnEntryWithoutThemStaysAsItWas(): void
    {
        $list = (array)resurrection_compatible_list_parse(self::listText(), '2.0.0-dev');
        self::assertSame(['version', 'commit', 'min_game', 'files', 'from', 'zip'], array_keys($list['dltest'][0]));
        self::assertSame('enhanced', $list['dltest'][0]['from']);
        self::assertSame(['path' => 'enhanced/dltest/dltest.zip', 'sha256' => str_repeat('2', 64)], $list['dltest'][0]['zip']);
        // Keys in another order read the same; an entry that has neither field comes back with exactly the four it had.
        $reordered = json_encode(['format' => 2, 'modules' => ['dltest' => [['zip' => ['sha256' => str_repeat('2', 64), 'path' => 'enhanced/dltest/dltest.zip'],
            'from' => 'enhanced', 'files' => ['modules/dltest.php' => str_repeat('1', 64)], 'min_game' => '1.5.0', 'commit' => self::COMMIT, 'version' => '1.0']]]]);
        self::assertSame($list, resurrection_compatible_list_parse((string)$reordered, '2.0.0-dev'));
        // A format 1 entry has exactly the four keys, and comes back with exactly them: nothing on it is ever offered.
        $plain = json_decode(self::listText(), true);
        unset($plain['modules']['dltest'][0]['from'], $plain['modules']['dltest'][0]['zip']);
        $plain['format'] = 1;
        $read = (array)resurrection_compatible_list_parse((string)json_encode($plain), '2.0.0-dev');
        self::assertSame(['version', 'commit', 'min_game', 'files'], array_keys($read['dltest'][0]));
        self::assertSame([], resurrection_module_download_offers($read, '2.0.0-dev'));
        // A converted entry may say so, and carries no zip.
        $converted = json_decode(self::listText(['from' => 'converted']), true);
        unset($converted['modules']['dltest'][0]['zip']);
        $read = (array)resurrection_compatible_list_parse((string)json_encode($converted), '2.0.0-dev');
        self::assertSame('converted', $read['dltest'][0]['from']);
        self::assertArrayNotHasKey('zip', $read['dltest'][0]);
    }

    public function testAFieldThatIsNotWellFormedRefusesTheWholeList(): void
    {
        $zip = ['path' => 'enhanced/dltest/dltest.zip', 'sha256' => str_repeat('2', 64)];
        $cases = [
            'another source' => ['from' => 'elsewhere'],
            'a source that is not text' => ['from' => 1],
            'a zip on a converted entry' => ['from' => 'converted'],
            'a zip that is not an object' => ['zip' => 'enhanced/dltest/dltest.zip'],
            'a zip for another module' => ['zip' => ['path' => 'enhanced/other/other.zip'] + $zip],
            'a zip path that climbs' => ['zip' => ['path' => 'enhanced/dltest/../x/dltest.zip'] + $zip],
            'a zip path in another folder' => ['zip' => ['path' => 'converted/dltest/dltest.zip'] + $zip],
            'an upper-case hash' => ['zip' => ['sha256' => str_repeat('A', 64)] + $zip],
            'a short hash' => ['zip' => ['sha256' => str_repeat('a', 63)] + $zip],
            'an extra key in the zip' => ['zip' => $zip + ['size' => 1]],
            'a missing key in the zip' => ['zip' => ['path' => $zip['path']]],
        ];
        foreach ($cases as $case => $change) {
            self::assertNull(resurrection_compatible_list_parse(self::listText($change), '2.0.0-dev'), $case);
        }
        $extra = json_decode(self::listText(), true);
        $extra['modules']['dltest'][0]['note'] = 'x';
        self::assertNull(resurrection_compatible_list_parse((string)json_encode($extra), '2.0.0-dev'), 'any other key is still refused');
        $noZipSource = json_decode(self::listText(), true);
        unset($noZipSource['modules']['dltest'][0]['from']);
        self::assertNull(resurrection_compatible_list_parse((string)json_encode($noZipSource), '2.0.0-dev'), 'a zip needs its source');
    }

    // What the list says about a module for the page -----------------------------------------------------------------

    private const array ABOUT = ['name' => 'Fixture Quest', 'author' => 'A. Writer', 'category' => 'Quests', 'description' => 'A short quest for a village.'];

    public function testTheNameAuthorCategoryAndDescriptionAreReadAfterTheZipInTheirOwnOrder(): void
    {
        $list = (array)resurrection_compatible_list_parse(self::listText(self::ABOUT), '2.0.0-dev');
        self::assertSame(['version', 'commit', 'min_game', 'files', 'from', 'zip', 'name', 'author', 'category', 'description'], array_keys($list['dltest'][0]));
        foreach (self::ABOUT as $key => $value) self::assertSame($value, $list['dltest'][0][$key], $key);
        // The order they come in does not matter, and each one is optional.
        $shuffled = json_decode(self::listText(), true);
        $shuffled['modules']['dltest'][0] = ['description' => 'D', 'category' => 'C'] + $shuffled['modules']['dltest'][0] + ['name' => 'N'];
        $read = (array)resurrection_compatible_list_parse((string)json_encode($shuffled), '2.0.0-dev');
        self::assertSame(['version', 'commit', 'min_game', 'files', 'from', 'zip', 'name', 'category', 'description'], array_keys($read['dltest'][0]));
        foreach ([['name'], ['author'], ['category'], ['description']] as [$only]) {
            $one = (array)resurrection_compatible_list_parse(self::listText([$only => self::ABOUT[$only]]), '2.0.0-dev');
            self::assertSame(['version', 'commit', 'min_game', 'files', 'from', 'zip', $only], array_keys($one['dltest'][0]), $only);
        }
        // An entry without any of them comes back as before.
        $none = (array)resurrection_compatible_list_parse(self::listText(), '2.0.0-dev');
        self::assertSame(['version', 'commit', 'min_game', 'files', 'from', 'zip'], array_keys($none['dltest'][0]));
        // The limits are in characters, not bytes, and an empty description is allowed.
        $edge = ['name' => str_repeat('é', 80), 'author' => str_repeat('ü', 80), 'category' => str_repeat('ß', 60), 'description' => str_repeat('ж', 1000)];
        $read = (array)resurrection_compatible_list_parse(self::listText($edge), '2.0.0-dev');
        self::assertSame($edge, array_intersect_key($read['dltest'][0], $edge));
        $read = (array)resurrection_compatible_list_parse(self::listText(['description' => '']), '2.0.0-dev');
        self::assertSame('', $read['dltest'][0]['description']);
    }

    public function testAnAboutKeyThatBreaksARuleRefusesTheWholeList(): void
    {
        $cases = [
            'a name that is not text' => ['name' => 5],
            'a name that is null' => ['name' => null],
            'an author as a list' => ['author' => ['A. Writer']],
            'a category as a flag' => ['category' => true],
            'a description as a number' => ['description' => 1.5],
            'an empty name' => ['name' => ''],
            'an empty author' => ['author' => ''],
            'an empty category' => ['category' => ''],
            'a name of 81 characters' => ['name' => str_repeat('n', 81)],
            'an author of 81 characters' => ['author' => str_repeat('a', 81)],
            'a category of 61 characters' => ['category' => str_repeat('c', 61)],
            'a description of 1001 characters' => ['description' => str_repeat('d', 1001)],
            'a description of 1001 multi-byte characters' => ['description' => str_repeat('ж', 1001)],
            'a name of 81 multi-byte characters' => ['name' => str_repeat('é', 81)],
            'a newline in a description' => ['description' => "one\ntwo"],
            'a tab in a name' => ['name' => "a\tb"],
            'a null byte in an author' => ['author' => "a\0b"],
            'an escape character in a category' => ['category' => "a\x1bb"],
            'a delete character in a name' => ['name' => "a\x7fb"],
            'a C1 control character in a description' => ['description' => "a\u{85}b"],
            'a carriage return in a description' => ['description' => "a\rb"],
        ];
        foreach ($cases as $case => $change) {
            self::assertNull(resurrection_compatible_list_parse(self::listText($change), '2.0.0-dev'), $case);
        }
        // They are allowed only with a valid zip on a format 2 entry.
        $converted = json_decode(self::listText(['from' => 'converted']), true);
        unset($converted['modules']['dltest'][0]['zip']);
        foreach (self::ABOUT as $key => $value) {
            $entry = $converted;
            $entry['modules']['dltest'][0][$key] = $value;
            self::assertNull(resurrection_compatible_list_parse((string)json_encode($entry), '2.0.0-dev'), "$key on a converted entry");
            $noZip = json_decode(self::listText([$key => $value]), true);
            unset($noZip['modules']['dltest'][0]['zip']);
            self::assertNull(resurrection_compatible_list_parse((string)json_encode($noZip), '2.0.0-dev'), "$key on an enhanced entry without a zip");
            $nullZip = self::listText([$key => $value, 'zip' => null]);
            self::assertNull(resurrection_compatible_list_parse($nullZip, '2.0.0-dev'), "$key beside a zip that is null");
            $badZip = self::listText([$key => $value, 'zip' => ['path' => 'enhanced/other/other.zip', 'sha256' => str_repeat('2', 64)]]);
            self::assertNull(resurrection_compatible_list_parse($badZip, '2.0.0-dev'), "$key beside an invalid zip");
            $one = json_decode(self::listText([$key => $value]), true);
            unset($one['modules']['dltest'][0]['from'], $one['modules']['dltest'][0]['zip']);
            $one['format'] = 1;
            self::assertNull(resurrection_compatible_list_parse((string)json_encode($one), '2.0.0-dev'), "$key in a format 1 list");
            $two = json_decode(self::listText([$key => $value]), true);
            $two['format'] = 1;
            self::assertNull(resurrection_compatible_list_parse((string)json_encode($two), '2.0.0-dev'), "$key with a zip in a format 1 list");
        }
        // Any other key stays refused, beside them too.
        self::assertNull(resurrection_compatible_list_parse(self::listText(self::ABOUT + ['homepage' => 'https://example.org']), '2.0.0-dev'), 'an unknown key');
        self::assertNull(resurrection_compatible_list_parse(self::listText(self::ABOUT + ['Name' => 'x']), '2.0.0-dev'), 'a key in another case');
        // The four required keys are as strict as ever with the new ones present.
        self::assertNull(resurrection_compatible_list_parse(self::listText(self::ABOUT + ['commit' => 'abc']), '2.0.0-dev'), 'a bad commit');
        $noVersion = json_decode(self::listText(self::ABOUT), true);
        unset($noVersion['modules']['dltest'][0]['version']);
        self::assertNull(resurrection_compatible_list_parse((string)json_encode($noVersion), '2.0.0-dev'), 'a missing required key');
    }

    public function testWhatTheListSaysAboutAModuleIsKeptAndTakenOverWithItsZip(): void
    {
        require_once 'lib/compatible_list_update.php';
        $list = (array)resurrection_compatible_list_parse(self::listText(self::ABOUT), '2.0.0-dev');
        $with = $list['dltest'][0];
        $bundled = ['dltest' => [array_diff_key($with, ['zip' => 1, 'from' => 1, 'name' => 1, 'author' => 1, 'category' => 1, 'description' => 1])]];
        [$merged, $kept] = resurrection_compatible_list_merge($bundled, $list);
        self::assertSame($with, $merged['dltest'][0], 'the bundled version takes the name, author, category and description with its zip');
        self::assertSame(['dltest' => [$with]], $kept);
        // What is stored is read back whole.
        $stored = json_encode(['format' => resurrection_compatible_list_store_format($kept), 'modules' => $kept], JSON_UNESCAPED_SLASHES);
        self::assertSame($kept, resurrection_compatible_list_extra_parse((string)$stored));
        // A module the bundled list lacks is taken whole, and the offer carries them.
        [$fresh] = resurrection_compatible_list_merge([], $list);
        self::assertSame(self::ABOUT['name'], resurrection_module_download_offers($fresh, '2.0.0-dev')['dltest']['name']);
    }

    public function testAModuleRowShowsTheNameVersionShortNameAndDescriptionEscaped(): void
    {
        $cell = resurrection_admin_module_cell('Fixture <Quest> & "Co"', '1.2.3', 'dltest', 'Fights <script>alert(1)</script> & more');
        self::assertSame("<b>Fixture &lt;Quest&gt; &amp; &quot;Co&quot;</b> 1.2.3<br><span class='rz-cell-note'>dltest</span>"
            . "<br>Fights &lt;script&gt;alert(1)&lt;/script&gt; &amp; more", $cell);
        self::assertStringNotContainsString('<script', $cell);
        // No description, no line for it; a colour code is plain text here.
        self::assertSame("<b>`@Name`0</b> 1.0<br><span class='rz-cell-note'>dltest</span>", resurrection_admin_module_cell('`@Name`0', '1.0', 'dltest'));
    }

    public function testFormat2NeedsASourceOnEveryEntryAndFormat1MayNotHaveOne(): void
    {
        $withZip = json_decode(self::listText(), true);
        $noZip = $withZip;
        unset($noZip['modules']['dltest'][0]['zip']);
        $noSource = $noZip;
        unset($noSource['modules']['dltest'][0]['from']);
        $parse = static fn (array $data): ?array => resurrection_compatible_list_parse((string)json_encode($data), '2.0.0-dev');
        self::assertNotNull($parse($withZip));
        self::assertNotNull($parse($noZip), 'a converted or zip-less entry is fine in format 2');
        self::assertNull($parse($noSource), 'format 2: every entry says where the module came from');
        foreach ([[$withZip, 'a format 1 entry with a source and a zip'], [$noZip, 'a format 1 entry with a source']] as [$data, $why]) {
            $data['format'] = 1;
            self::assertNull($parse($data), $why);
        }
        $one = $noSource;
        $one['format'] = 1;
        self::assertNotNull($parse($one), 'format 1: the four keys and no more');
        foreach ([0, 3, 2.5, '2', '1', true, null, [2], -1] as $format) {
            $other = $withZip;
            $other['format'] = $format;
            self::assertNull($parse($other), 'format ' . var_export($format, true));
        }
        $hasEmpty = ['format' => 2, 'modules' => []];
        self::assertSame([], $parse($hasEmpty));
        $badSource = $noZip;
        foreach (['', 'Enhanced', 'enhanced ', 'enhanced/x', "enhanced\n", 'converted2', str_repeat('e', 40), null, ['enhanced'], false] as $word) {
            $badSource['modules']['dltest'][0]['from'] = $word;
            self::assertNull($parse($badSource), 'a source of ' . json_encode($word));
        }
        $badZip = $withZip;
        foreach ([['path' => "enhanced/dltest/dltest.zip\n"], ['path' => 'enhanced/dltest/dltest.ZIP'], ['path' => 'enhanced/dltest/dltest.zip/'],
            ['path' => '/enhanced/dltest/dltest.zip'], ['path' => 'enhanced//dltest/dltest.zip'], ['sha256' => str_repeat('2', 64) . "\n"],
            ['sha256' => str_repeat('g', 64)], ['sha256' => str_repeat('2', 65)], ['sha256' => 5]] as $change) {
            $badZip['modules']['dltest'][0]['zip'] = $change + $withZip['modules']['dltest'][0]['zip'];
            self::assertNull($parse($badZip), json_encode($change));
        }
    }

    public function testTheListTheMaintainersPublishReadsAsTheirSamplesSay(): void
    {
        $enhanced = '{"version":"1.2.1","commit":"20c87cdd3d73cdb10c76bc9f5e2852b03f68f1ca","min_game":"1.8.0-dev","files":{"modules/dltest.php":"'
            . str_repeat('a', 64) . '"},"from":"enhanced","zip":{"path":"enhanced/dltest/dltest.zip","sha256":"cb68c200e594d384ed1d68477d425421b1a84b44bbc9c666afd1eb601bec37ff"}'
            . ',"name":"Quest Hall","author":"Eric Baugh","category":"Village","description":"A hall in the village where players pick up quests, take each step, read their quest log and spend the quest points they earn on rewards. Also the shared base that quest modules are built on."}';
        $converted = '{"version":"2.1.0","commit":"cb69e010022f39f04c07d89105b8403a4e31510e","min_game":"1.5.0","files":{"modules/other.php":"'
            . str_repeat('b', 64) . '"},"from":"converted"}';
        $list = (array)resurrection_compatible_list_parse('{"format":2,"modules":{"dltest":[' . $enhanced . '],"other":[' . $converted . ']}}', '2.0.0-dev');
        self::assertSame(['dltest'], array_keys(resurrection_module_download_offers($list, '2.0.0-dev')));
        self::assertSame('20c87cdd3d73cdb10c76bc9f5e2852b03f68f1ca', resurrection_module_download_offers($list, '2.0.0-dev')['dltest']['commit']);
        self::assertSame('converted', $list['other'][0]['from']);
        self::assertSame(['Quest Hall', 'Eric Baugh', 'Village'], [$list['dltest'][0]['name'], $list['dltest'][0]['author'], $list['dltest'][0]['category']]);
        self::assertStringStartsWith('A hall in the village', $list['dltest'][0]['description']);
    }

    // What is offered ----------------------------------------------------------------------------------------------

    public function testOnlyAnEnhancedEntryWithAZipIsOffered(): void
    {
        [$list] = self::oneVersion();
        $base = $list['dltest'][0];
        $converted = ['from' => 'converted'] + array_diff_key($base, ['zip' => 1]);
        $noZip = array_diff_key($base, ['zip' => 1]);
        $noFields = array_diff_key($base, ['zip' => 1, 'from' => 1]);
        self::assertSame(['dltest'], array_keys(resurrection_module_download_offers($list)));
        self::assertSame([], resurrection_module_download_offers(['a' => [$converted], 'b' => [$noZip], 'c' => [$noFields]]), 'a converted entry, an enhanced one with no zip, and an old entry');
    }

    public function testTheNewestVersionTheGameMeetsIsTheOneOffered(): void
    {
        [$list] = self::oneVersion('1.0');
        $v2 = ['version' => '1.10'] + $list['dltest'][0];
        $v3 = ['version' => '2.0', 'min_game' => '9.0.0'] + $list['dltest'][0];
        $offers = resurrection_module_download_offers([self::MODULE => [$list['dltest'][0], $v2, $v3]], '2.0.0-dev');
        self::assertSame('1.10', $offers[self::MODULE]['version'], '1.10 is newer than 1.0, and 2.0 needs a newer game');
        // Through the reader too: an entry that needs a newer game is left out of the list for this game altogether.
        $text = json_decode(self::listText(), true);
        $text['modules']['dltest'][0]['min_game'] = '3.0.0';
        $read = (array)resurrection_compatible_list_parse((string)json_encode($text), '2.0.0-dev');
        self::assertSame([], resurrection_module_download_offers($read, '2.0.0-dev'));
        self::assertSame(['dltest'], array_keys(resurrection_module_download_offers((array)resurrection_compatible_list_parse((string)json_encode($text), '3.0.0'), '3.0.0')));
    }

    public function testWithTheSettingOffNothingIsOfferedOrFetched(): void
    {
        [$list, $bytes] = self::oneVersion();
        foreach (['0', null, '', 'yes'] as $value) {
            $GLOBALS['settings'] = $value === null ? [] : ['module_download' => $value];
            self::assertFalse(resurrection_module_download_enabled(), (string)$value);
            self::assertSame([], resurrection_module_download_current_offers());
            $asked = [];
            try {
                resurrection_module_download_run('download', self::MODULE, self::fetching($bytes, $asked), $this->root, $list);
                self::fail('Downloaded with the setting off');
            } catch (ModuleDownloadRefusal $refusal) {
                self::assertStringContainsString('turned off', $refusal->getMessage());
            }
            self::assertSame([], $asked, 'no connection');
        }
        self::assertSame([], $this->tree());
        $GLOBALS['settings'] = ['module_download' => '1'];
        self::assertTrue(resurrection_module_download_enabled());
    }

    public function testModulesNotInstalledAndNotOnDiskAreTheOnesDownloadOffers(): void
    {
        [$list] = self::oneVersion();
        $offers = resurrection_module_download_offers($list);
        self::assertSame(['dltest'], array_keys(resurrection_module_download_new($offers, [], $this->root)));
        self::assertSame([], resurrection_module_download_new($offers, ['dltest'], $this->root), 'installed');
        file_put_contents($this->root . '/modules/dltest.php', '<?php');
        self::assertSame([], resurrection_module_download_new($offers, [], $this->root), 'on disk');
    }

    // Where the zip comes from -------------------------------------------------------------------------------------

    public function testTheZipIsReadAtTheEntrysCommitInTheListsOwnFolder(): void
    {
        $zip = 'enhanced/dltest/dltest.zip';
        self::assertSame('/Dragonsys/lotgd-modules/' . self::COMMIT . '/' . $zip,
            resurrection_module_download_path('/Dragonsys/lotgd-modules/master/compatible-modules.json', self::COMMIT, $zip));
        self::assertSame('/Fork/modules/' . self::COMMIT . '/' . $zip, resurrection_module_download_path('/Fork/modules/main/list.json', self::COMMIT, $zip));
        self::assertSame('/' . self::COMMIT . '/' . $zip, resurrection_module_download_path('/list.json', self::COMMIT, $zip));
        foreach ([['master', $zip], [self::COMMIT, 'enhanced/dltest/../x.zip'], [self::COMMIT, 'converted/dltest/dltest.zip'], [self::COMMIT, 'enhanced/dltest/dltest.php']] as [$commit, $path]) {
            try {
                resurrection_module_download_path('/a/b/c/list.json', $commit, $path);
                self::fail('Accepted ' . $commit . ' ' . $path);
            } catch (ModuleDownloadRefusal) {
                self::assertTrue(true);
            }
        }
    }

    // Unpacking ----------------------------------------------------------------------------------------------------

    public function testAGoodZipIsUnpackedToTheRightPathsAndNothingIsRun(): void
    {
        [$list, $bytes] = self::oneVersion();
        $asked = [];
        $said = resurrection_module_download_run('download', self::MODULE, self::fetching($bytes, $asked), $this->root, $list);
        self::assertSame([[self::COMMIT, 'enhanced/dltest/dltest.zip']], $asked, 'the entry\'s commit and the listed path');
        self::assertSame('Downloaded dltest version 1.0: 5 files unpacked. Nothing was run.', $said);
        $files = self::files();
        unset($files['docs/dltest/README.md']);
        ksort($files);
        self::assertSame($files, $this->tree(), 'modules and assets, exactly as the zip holds them; the README is not unpacked and no work folder is left');
        self::assertFalse(function_exists('dltest_getmoduleinfo'), 'nothing in the zip was loaded');
        // The files are now a listed version, so the module is admitted and shows under Modules not installed.
        self::assertSame('1.0', resurrection_module_compatible(self::MODULE, $list, $this->root));
    }

    public function testAZipWhoseHashIsNotTheListedOneIsRefusedBeforeAnythingIsUnpacked(): void
    {
        [$list, $bytes] = self::oneVersion();
        $other = self::zip(self::files() + ['assets/dltest/more.png' => 'x']);
        foreach ([$other, $bytes . "\0", substr($bytes, 0, -1), '', 'not a zip'] as $served) {
            $asked = [];
            try {
                resurrection_module_download_run('download', self::MODULE, self::fetching($served, $asked), $this->root, $list);
                self::fail('Unpacked a zip with another hash');
            } catch (ModuleDownloadRefusal $refusal) {
                self::assertStringContainsString('SHA-256', $refusal->getMessage());
            }
        }
        self::assertSame([], $this->tree());
    }

    /** @return array<string, array{0: callable(array<string, string>): array<string, string>, 1: string, 2?: callable}> */
    public static function unsafeZips(): array
    {
        return [
            'a path that climbs' => [static fn (array $f): array => $f + ['../evil.php' => '<?php'], 'plain relative path'],
            'a path that climbs inside' => [static fn (array $f): array => $f + ['modules/dltest/../../evil.php' => '<?php'], 'plain relative path'],
            'an absolute path' => [static fn (array $f): array => $f + ['/etc/cron.d/evil' => 'x'], 'plain relative path'],
            'a backslash' => [static fn (array $f): array => $f + ['modules\\dltest2.php' => '<?php'], 'plain relative path'],
            'a drive letter' => [static fn (array $f): array => $f + ['C:/evil.php' => '<?php'], 'plain relative path'],
            'a name with a space' => [static fn (array $f): array => $f + ['assets/dltest/a b.png' => 'x'], 'plain relative path'],
            'an empty segment' => [static fn (array $f): array => $f + ['assets//dltest/a.png' => 'x'], 'plain relative path'],
            'a hidden file' => [static fn (array $f): array => $f + ['assets/dltest/.htaccess' => 'x'], 'plain relative path'],
            'a file outside modules and assets' => [static fn (array $f): array => $f + ['index.php' => '<?php'], 'outside modules/ and assets/'],
            'a file in the game\'s lib' => [static fn (array $f): array => $f + ['lib/evil.php' => '<?php'], 'outside modules/ and assets/'],
            'a PHP file under assets' => [static fn (array $f): array => $f + ['assets/dltest/evil.php' => '<?php'], 'not an image or a text file'],
            'a double extension' => [static fn (array $f): array => $f + ['assets/dltest/shell.php.webp' => '<?php'], 'not an image or a text file'],
            'an asset under another module' => [static fn (array $f): array => $f + ['assets/other/scene.webp' => 'x'], 'outside the folder assets/dltest'],
            'a docs file under another module' => [static fn (array $f): array => $f + ['docs/other/README.md' => 'x'], 'outside the folder docs/dltest'],
            'another module\'s file' => [static fn (array $f): array => $f + ['modules/other.php' => '<?php'], 'does not name for dltest'],
            'a library file the list does not name' => [static fn (array $f): array => $f + ['modules/lib/dag.php' => '<?php'], 'does not name for dltest'],
            'a listed file missing' => [static function (array $f): array { unset($f['modules/dltest/part.php']); return $f; }, 'lacks modules/dltest/part.php'],
            'the module\'s own file missing' => [static function (array $f): array { unset($f['modules/dltest.php']); return $f; }, 'lacks modules/dltest.php'],
            'a listed file that is not the listed one' => [static fn (array $f): array => ['modules/lib/dltest_lib.php' => "<?php\n// changed\n"] + $f, 'is not the file the compatible list vouches for'],
            'the same name in two letter cases' => [static fn (array $f): array => $f + ['assets/dltest/Scene.webp' => 'x'], 'twice'],
            'a link' => [static fn (array $f): array => $f, 'link or a special file', static function (\ZipArchive $zip): void {
                $zip->addFromString('assets/dltest/link.png', '/etc/passwd');
                $zip->setExternalAttributesName('assets/dltest/link.png', \ZipArchive::OPSYS_UNIX, 0120777 << 16);
            }],
            'a device' => [static fn (array $f): array => $f, 'link or a special file', static function (\ZipArchive $zip): void {
                $zip->addFromString('assets/dltest/dev.png', '');
                $zip->setExternalAttributesName('assets/dltest/dev.png', \ZipArchive::OPSYS_UNIX, 0060644 << 16);
            }],
            'a folder outside the layout' => [static fn (array $f): array => $f, 'outside modules/ and assets/', static function (\ZipArchive $zip): void {
                $zip->addEmptyDir('templates');
            }],
            'a folder of another module' => [static fn (array $f): array => $f, 'outside the module\'s own', static function (\ZipArchive $zip): void {
                $zip->addEmptyDir('modules/other');
            }],
        ];
    }

    /** @param callable(array<string, string>): array<string, string> $change */
    #[\PHPUnit\Framework\Attributes\DataProvider('unsafeZips')]
    public function testAZipThatBreaksARuleIsRefusedWholeEvenWithTheListedHashAndLeavesNothing(callable $change, string $reason, ?callable $tweak = null): void
    {
        $clean = self::files();
        $bytes = self::zip($change($clean), $tweak);
        // The list vouches for the clean files and for these very bytes: only the zip's own rules can refuse it.
        $list = [self::MODULE => [self::entry('1.0', $clean, $bytes)]];
        file_put_contents($this->root . '/assets/keep.txt', 'kept');
        $before = $this->tree();
        $asked = [];
        try {
            resurrection_module_download_run('download', self::MODULE, self::fetching($bytes, $asked), $this->root, $list);
            self::fail('Unpacked a zip that breaks a rule');
        } catch (ModuleDownloadRefusal $refusal) {
            self::assertStringContainsString($reason, $refusal->getMessage());
        }
        self::assertSame($before, $this->tree(), 'nothing was written, and no work folder is left');
    }

    public function testBytesThatAreNotAZipAreRefused(): void
    {
        foreach (['not a zip at all', '', "PK\x03\x04" . str_repeat("\0", 40)] as $bytes) {
            $list = [self::MODULE => [self::entry('1.0', self::files(), $bytes)]];
            $asked = [];
            try {
                resurrection_module_download_run('download', self::MODULE, self::fetching($bytes, $asked), $this->root, $list);
                self::fail('Unpacked bytes that are not a zip');
            } catch (ModuleDownloadRefusal $refusal) {
                self::assertMatchesRegularExpression('/not a usable zip|zip is empty/', $refusal->getMessage());
            }
        }
        self::assertSame([], $this->tree());
    }

    public function testTheSizeAndEntryCapsRefuseAZipBeforeAnythingIsUnpacked(): void
    {
        $clean = self::files();
        $cases = [
            'more than the archive cap' => [str_repeat('x', ModuleZip::ARCHIVE_BYTES + 1), 'larger than 5 MB'],
            'a total over the unpacked cap (a bomb: 17 MB of one letter)' => [self::zip($clean + ['assets/dltest/big.txt' => str_repeat('a', 17 * 1048576)]), 'more than 16 MB'],
            'too many entries' => [self::zip($clean + array_combine(array_map(static fn (int $i): string => "assets/dltest/f$i.txt", range(1, ModuleZip::ENTRIES)), array_fill(0, ModuleZip::ENTRIES, 'x'))), 'more than 200 entries'],
        ];
        foreach ($cases as $case => [$bytes, $reason]) {
            $list = [self::MODULE => [self::entry('1.0', $clean, $bytes)]];
            $asked = [];
            try {
                resurrection_module_download_run('download', self::MODULE, self::fetching($bytes, $asked), $this->root, $list);
                self::fail('Unpacked ' . $case);
            } catch (ModuleDownloadRefusal $refusal) {
                self::assertStringContainsString($reason, $refusal->getMessage(), $case);
            }
        }
        self::assertSame([], $this->tree());
        // Just under the entry cap, and a few MB, are fine.
        $fine = self::zip($clean + ['assets/dltest/some.txt' => str_repeat('a', 3 * 1048576)]);
        $list = [self::MODULE => [self::entry('1.0', $clean, $fine)]];
        $asked = [];
        resurrection_module_download_run('download', self::MODULE, self::fetching($fine, $asked), $this->root, $list);
        self::assertSame(3 * 1048576, strlen((string)file_get_contents($this->root . '/assets/dltest/some.txt')));
    }

    public function testAFileThatUnpacksToMoreThanItsTableSaysIsRefused(): void
    {
        // The table of contents says 1 byte for a file that really holds 200: the read stops at what the table promised.
        $clean = self::files();
        $bytes = self::zip($clean + ['assets/dltest/lie.txt' => str_repeat('a', 200)]);
        $lie = str_replace(pack('V', 200), pack('V', 1), $bytes);
        self::assertNotSame($bytes, $lie);
        $list = [self::MODULE => [self::entry('1.0', $clean, $lie)]];
        $asked = [];
        $this->expectException(ModuleDownloadRefusal::class);
        try {
            resurrection_module_download_run('download', self::MODULE, self::fetching($lie, $asked), $this->root, $list);
        } finally {
            self::assertSame([], $this->tree());
        }
    }

    // Install and update -------------------------------------------------------------------------------------------

    public function testADownloadRefusesAModuleAlreadyOnDisk(): void
    {
        [$list, $bytes] = self::oneVersion();
        mkdir($this->root . '/modules/lib');
        file_put_contents($this->root . '/modules/lib/dltest_lib.php', 'mine');
        $before = $this->tree();
        $asked = [];
        // Its library file is on disk, though the module file is not: still refused, and nothing is touched.
        try {
            resurrection_module_download_run('download', self::MODULE, self::fetching($bytes, $asked), $this->root, $list);
            self::fail('Downloaded over a file on disk');
        } catch (ModuleDownloadRefusal $refusal) {
            self::assertStringContainsString('already on disk', $refusal->getMessage());
        }
        self::assertSame($before, $this->tree());
        unlink($this->root . '/modules/lib/dltest_lib.php');
        rmdir($this->root . '/modules/lib');
        file_put_contents($this->root . '/modules/dltest.php', 'mine');
        $asked = [];
        try {
            resurrection_module_download_run('download', self::MODULE, self::fetching($bytes, $asked), $this->root, $list);
            self::fail('Downloaded over the module file');
        } catch (ModuleDownloadRefusal $refusal) {
            self::assertStringContainsString('already on disk', $refusal->getMessage());
            self::assertSame([], $asked, 'nothing was fetched for a module that is there');
        }
        self::assertSame('mine', file_get_contents($this->root . '/modules/dltest.php'));
    }

    public function testAModuleThatTheListDoesNotOfferIsRefused(): void
    {
        [$list, $bytes] = self::oneVersion();
        $asked = [];
        $fetch = self::fetching($bytes, $asked);
        foreach (['othermodule', 'Not A Name'] as $module) {
            try {
                resurrection_module_download_run('download', $module, $fetch, $this->root, $list);
                self::fail('Downloaded ' . $module);
            } catch (ModuleDownloadRefusal | \InvalidArgumentException) {
                self::assertSame([], $asked);
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        resurrection_module_download_run('install', self::MODULE, $fetch, $this->root, $list);
    }

    public function testAnUpdateReplacesTheFilesOfAnOlderListedVersionAndRunsNothing(): void
    {
        $one = self::files('1.0');
        $two = self::files('2.0');
        unset($two['modules/dltest/part.php']);
        $b1 = self::zip($one);
        $b2 = self::zip($two);
        $list = [self::MODULE => [self::entry('2.0', $two, $b2), self::entry('1.0', $one, $b1)]];
        // Version 1.0 is on disk (as an earlier download left it), with a file of an administrator's beside it.
        $asked = [];
        $list1 = [self::MODULE => [self::entry('1.0', $one, $b1)]];
        resurrection_module_download_run('download', self::MODULE, self::fetching($b1, $asked), $this->root, $list1);
        file_put_contents($this->root . '/modules/mine.php', 'kept');
        $offers = resurrection_module_download_offers($list);
        self::assertSame('2.0', $offers[self::MODULE]['version']);
        $update = resurrection_module_download_update(self::MODULE, $offers, $list, $this->root);
        self::assertNotNull($update);
        self::assertSame('2.0', $update['version']);
        $asked = [];
        $said = resurrection_module_download_run('update', self::MODULE, self::fetching($b2, $asked), $this->root, $list);
        self::assertSame([[self::COMMIT, 'enhanced/dltest/dltest.zip']], $asked);
        self::assertSame('Updated dltest to version 2.0: 4 files replaced. Nothing was run.', $said);
        $tree = $this->tree();
        self::assertSame($two['modules/dltest.php'], $tree['modules/dltest.php']);
        self::assertSame($two['modules/lib/dltest_lib.php'], $tree['modules/lib/dltest_lib.php']);
        self::assertSame($two['assets/dltest/scene.webp'], $tree['assets/dltest/scene.webp']);
        self::assertSame($one['modules/dltest/part.php'], $tree['modules/dltest/part.php'], 'a file the new version no longer has is left, not deleted');
        self::assertSame('kept', $tree['modules/mine.php']);
        self::assertSame([], array_filter(array_keys($tree), static fn (string $path): bool => str_contains($path, '.rz-download')));
        self::assertFalse(function_exists('dltest_getmoduleinfo'), 'nothing in the zip was loaded');
        // Now the module's files are 2.0, and 2.0 is the newest: no update, and a press says so.
        self::assertNull(resurrection_module_download_update(self::MODULE, $offers, $list, $this->root));
        $this->expectException(ModuleDownloadRefusal::class);
        $this->expectExceptionMessage('already at version 2.0');
        resurrection_module_download_run('update', self::MODULE, self::fetching($b2, $asked), $this->root, $list);
    }

    public function testAnUpdateIsOfferedOnlyForANewerVersionOfFilesThatAreAListedVersion(): void
    {
        $one = self::files('1.0');
        $two = self::files('2.0');
        $b1 = self::zip($one);
        $b2 = self::zip($two);
        $both = [self::MODULE => [self::entry('2.0', $two, $b2), self::entry('1.0', $one, $b1)]];
        $onlyOne = [self::MODULE => [self::entry('1.0', $one, $b1)]];
        $offers = resurrection_module_download_offers($both);
        $asked = [];
        resurrection_module_download_run('download', self::MODULE, self::fetching($b1, $asked), $this->root, $onlyOne);
        self::assertSame('2.0', resurrection_module_download_update(self::MODULE, $offers, $both, $this->root)['version'] ?? null, 'newer version listed');
        self::assertNull(resurrection_module_download_update(self::MODULE, resurrection_module_download_offers($onlyOne), $onlyOne, $this->root), 'the same version');
        self::assertNull(resurrection_module_download_update(self::MODULE, [], $both, $this->root), 'no offers: the setting is off, or nothing is on the list');
        self::assertNull(resurrection_module_download_update('othermodule', $offers, $both, $this->root), 'another module');
        // An older offer than what is on disk is no update.
        $older = [self::MODULE => [self::entry('1.0', $one, $b1), self::entry('0.9', $one, $b1)]];
        self::assertNull(resurrection_module_download_update(self::MODULE, ['dltest' => $older[self::MODULE][1]], $older, $this->root), 'a lower version');
        // Files that are no listed version (changed by hand): not offered, and a press is refused with nothing changed.
        file_put_contents($this->root . '/modules/dltest.php', file_get_contents($this->root . '/modules/dltest.php') . "// mine\n");
        self::assertNull(resurrection_module_download_update(self::MODULE, $offers, $both, $this->root));
        $before = $this->tree();
        try {
            resurrection_module_download_run('update', self::MODULE, self::fetching($b2, $asked), $this->root, $both);
            self::fail('Replaced files that are no listed version');
        } catch (ModuleDownloadRefusal $refusal) {
            self::assertStringContainsString('not those of a version the compatible list has tested', $refusal->getMessage());
        }
        self::assertSame($before, $this->tree());
        // The switch off: the page offers none (current offers are empty), and a press is refused.
        $GLOBALS['settings'] = ['module_download' => '0'];
        self::assertSame([], resurrection_module_download_current_offers());
    }

    public function testAFailureWhilePlacingFilesPutsEveryFileBack(): void
    {
        $place = new \ReflectionMethod(ModuleZip::class, 'place');
        $work = $this->root . '/modules/.rz-download-test';
        mkdir($work . '/stage', 0700, true);
        file_put_contents($work . '/stage/a.php', 'new a');
        file_put_contents($this->root . '/modules/a.php', 'old a');
        // The second file's stage is missing, so its move fails after the first was placed over a file that was there.
        try {
            $place->invoke(null, $this->root, $work, ['modules/a.php' => $work . '/stage/a.php', 'assets/newfolder/b.png' => $work . '/stage/missing.png']);
            self::fail('Placed files although one could not be moved');
        } catch (ModuleDownloadRefusal $refusal) {
            self::assertStringContainsString('nothing was changed', $refusal->getMessage());
        }
        self::assertSame('old a', file_get_contents($this->root . '/modules/a.php'));
        self::assertDirectoryDoesNotExist($this->root . '/assets/newfolder', 'a folder made on the way is removed again');
    }

    public function testTheModulesFolderMustBeThereAndWritable(): void
    {
        [$list, $bytes] = self::oneVersion();
        $asked = [];
        $nowhere = $this->root . '/nowhere';
        try {
            resurrection_module_download_run('download', self::MODULE, self::fetching($bytes, $asked), $nowhere, $list);
            self::fail('Unpacked into a folder that is not there');
        } catch (ModuleDownloadRefusal $refusal) {
            self::assertStringContainsString('modules folder is not writable', $refusal->getMessage());
        }
        self::assertStringContainsString('modules folder is not writable', (string)resurrection_module_download_blocker($nowhere));
        self::assertNull(resurrection_module_download_blocker($this->root), 'a writable modules folder, the zip extension and a usable address');
    }

    public function testNoLinkOnTheWayIsFollowed(): void
    {
        [$list, $bytes] = self::oneVersion();
        // assets/dltest is a link to a folder elsewhere: nothing may be written through it.
        $elsewhere = $this->root . '-elsewhere';
        mkdir($elsewhere);
        symlink($elsewhere, $this->root . '/assets/dltest');
        $asked = [];
        try {
            resurrection_module_download_run('download', self::MODULE, self::fetching($bytes, $asked), $this->root, $list);
            self::fail('Wrote through a link');
        } catch (ModuleDownloadRefusal $refusal) {
            self::assertStringContainsString('link', $refusal->getMessage());
        } finally {
            self::assertSame([], glob($elsewhere . '/*'));
            rmdir($elsewhere);
        }
        self::assertFileDoesNotExist($this->root . '/modules/dltest.php');
    }

    // The module manager and Game Settings -------------------------------------------------------------------------

    public function testTheModuleManagerKnowsTheTwoOperationsAndOnlyForAModuleTheListOffers(): void
    {
        require_once 'lib/module_manager.php';
        self::assertContains('download', RESURRECTION_MODULE_OPS);
        self::assertContains('update', RESURRECTION_MODULE_OPS);
        self::assertNotContains('download', RESURRECTION_MODULE_CATEGORY_BUTTONS, 'no list button: a download is one module at a time');
        self::assertNotContains('download', RESURRECTION_MODULE_UNINSTALLED_BUTTONS);
        self::assertSame('Download this module?', resurrection_module_confirm_lines('download')[0]);
        self::assertSame('Update this module?', resurrection_module_confirm_lines('update')[0]);
        // Nothing on the list this release bundles carries a zip, so no module is offered yet, whatever the setting says.
        foreach (['download' => null, 'update' => ['active' => 0]] as $op => $state) {
            try {
                resurrection_module_allowed($op, 'dltest', $state);
                self::fail('Allowed ' . $op . ' for a module the list does not offer');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testGameSettingsDeclaresTheSwitchOffByDefault(): void
    {
        $source = (string)file_get_contents('lib/configuration_descriptors.php');
        self::assertStringContainsString('"module_download"=>"Download enhanced modules from GitHub on the Modules page,bool"', $source);
        self::assertStringContainsString("'module_download' => '0'", $source);
        self::assertSame(1, preg_match('/"module_download"=>0,/', (string)file_get_contents('lib/installer/installer_default_settings.php')));
        self::assertStringContainsString("'module_download' => '", (string)file_get_contents('lib/game_settings.php'));
    }

    // A list downloaded after the release ---------------------------------------------------------------------------

    public function testADownloadedEntryGivesAnAlreadyBundledVersionItsZipAndNothingElse(): void
    {
        require_once 'lib/compatible_list_update.php';
        [$list] = self::oneVersion();
        $with = $list['dltest'][0];
        $bundled = ['dltest' => [array_diff_key($with, ['zip' => 1, 'from' => 1])]];
        [$merged, $kept] = resurrection_compatible_list_merge($bundled, $list);
        self::assertSame($with, $merged['dltest'][0], 'the bundled version now carries the download\'s source and zip');
        self::assertSame(['dltest' => [$with]], $kept, 'and the download keeps it');
        self::assertSame(['dltest'], array_keys(resurrection_module_download_offers($merged)));
        self::assertSame(0, resurrection_compatible_list_new_count($bundled, $kept), 'it adds no version to the bundled list');
        // What is stored is read back the way the game reads it, and gives the same list.
        $stored = json_encode(['format' => resurrection_compatible_list_store_format($kept), 'modules' => $kept], JSON_UNESCAPED_SLASHES);
        self::assertSame($merged, resurrection_compatible_list_merge($bundled, resurrection_compatible_list_extra_parse($stored))[0]);
        // An older bundled list with no entry for the module at all still takes the whole version, as it always did.
        [$fresh, $added] = resurrection_compatible_list_merge([], $list);
        self::assertSame($list, $fresh);
        self::assertSame(1, resurrection_compatible_list_new_count([], $added));
    }

    public function testNoSourceOrZipIsTakenOverForAnotherVersionOrAnEntryThatAlreadyHasOne(): void
    {
        require_once 'lib/compatible_list_update.php';
        [$list] = self::oneVersion();
        $with = $list['dltest'][0];
        $plain = array_diff_key($with, ['zip' => 1, 'from' => 1]);
        foreach ([
            'another commit' => ['commit' => str_repeat('c', 40)],
            'another minimum game' => ['min_game' => '1.6.0'],
            'other files' => ['files' => ['modules/dltest.php' => str_repeat('d', 64)]],
        ] as $why => $change) {
            self::assertSame([['dltest' => [$plain]], []], resurrection_compatible_list_merge(['dltest' => [$plain]], ['dltest' => [$change + $with]]), $why);
        }
        $converted = ['from' => 'converted'] + $plain;
        self::assertSame([['dltest' => [$converted]], []], resurrection_compatible_list_merge(['dltest' => [$converted]], $list), 'a bundled entry that names its source stays as it is');
        self::assertSame([['dltest' => [$with]], []], resurrection_compatible_list_merge(['dltest' => [$with]], ['dltest' => [['zip' => ['path' => $with['zip']['path'], 'sha256' => str_repeat('e', 64)]] + $with]]), 'and so does one that has a zip');
    }
}
