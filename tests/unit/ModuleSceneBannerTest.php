<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Ui\Art;
use Resurrection\Ui\ModuleArt;

/**
 * A module's own scene banner (maintenance task 111, issue #162; docs/MAINT111-20261217.md).
 *
 * The `scene` hook could only name a scene the game already has. It may now set `file` to a banner of the module's own
 * in assets/<module>/. Art::moduleScene() accepts it only as a regular WebP or PNG file (never a link, on its path
 * either) in the folder of the module that named it, at most 400 KB, 600 to 2400 by 200 to 800 pixels and between 2.5:1
 * and 3.5:1; Art::scene() shows it before any other scene and falls back to the scene the page would show for anything
 * else, so a module can never make a broken image or reach a file outside its own folder.
 *
 * The test makes its module's folder under assets/ (and a second one, another module's) and removes both in tearDown.
 */
final class ModuleSceneBannerTest extends TestCase
{
    private const array NAMES = ['village' => 'Degolburg', 'forest' => 'The Forest', 'fallback' => 'Ye Olde Bank'];

    private string $module;
    private string $other;
    private string $folder;
    private string $otherFolder;
    private SceneFiles $files;
    /** @var list<string> the paths to remove (links and folders made outside the two folders) */
    private array $made = [];

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../src/Ui/Art.php';
        require_once __DIR__ . '/../../src/Ui/AssetUrl.php';
    }

    protected function setUp(): void
    {
        $this->module = 'scenetest111' . bin2hex(random_bytes(4));
        $this->other = 'scenetest111o' . bin2hex(random_bytes(4));
        $this->folder = Art::ASSETS . '/' . $this->module;
        $this->otherFolder = Art::ASSETS . '/' . $this->other;
        mkdir($this->folder);
        mkdir($this->otherFolder);
        $this->files = new SceneFiles(['cedrikspotions']);
        $this->files->setAside();
        // The bundled modules' own scenes (Cedrik's, and the drink editor that shows none) are what they declare (maintenance task 169, issue #281).
        BundledModuleArt::load();
    }

    protected function tearDown(): void
    {
        ModuleArt::clear();
        $this->files->restore();
        foreach ($this->made as $path) {
            if (is_link($path) || is_file($path)) { unlink($path); } elseif (is_dir($path)) { $this->removeTree($path); }
        }
        $this->removeTree($this->folder);
        $this->removeTree($this->otherFolder);
    }

    private function removeTree(string $folder): void
    {
        foreach (scandir($folder) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') { continue; }
            $path = $folder . '/' . $entry;
            if (is_dir($path) && !is_link($path)) { $this->removeTree($path); } else { unlink($path); }
        }
        rmdir($folder);
    }

    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);
        return (string)ob_get_clean();
    }

    private function webp(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagewebp($image);
        return (string)ob_get_clean();
    }

    /** Puts a file in the module's folder and answers the path a module names it by. */
    private function put(string $file, string $data, ?string $in = null): string
    {
        $folder = $in ?? $this->module;
        file_put_contents(Art::ASSETS . '/' . $folder . '/' . $file, $data);
        return 'assets/' . $folder . '/' . $file;
    }

    /** The hook of a module: names $file, as the game's own hook caller would mark it, by $module. */
    private function hook(mixed $file, ?string $module = null, array $more = []): \Closure
    {
        return fn (array $args): array => $more + ['file' => $file, 'module' => $module ?? $this->module] + $args;
    }

    public function testAValidPngOrWebpIsAccepted(): void
    {
        $png = $this->put('scene.png', $this->png(1200, 400));
        $banner = Art::moduleScene($png, $this->module);
        self::assertIsArray($banner);
        self::assertStringStartsWith($png . '?v=', $banner['src']);
        self::assertSame([1200, 400], [$banner['width'], $banner['height']]);
        $webp = $this->put('deep.webp', $this->webp(1500, 500));
        $banner = Art::moduleScene($webp, $this->module);
        self::assertStringStartsWith($webp . '?v=', (string)($banner['src'] ?? null));
        self::assertSame([1500, 500], [$banner['width'], $banner['height']]);
        mkdir($this->folder . '/inner');
        $nested = $this->put('inner/banner-2_x.png', $this->png(900, 300));
        self::assertStringStartsWith($nested . '?v=', (string)(Art::moduleScene($nested, $this->module)['src'] ?? null));
        // The version is the file's own: a changed file has another URL.
        $before = Art::moduleScene($png, $this->module)['src'];
        $this->put('scene.png', $this->png(1200, 401));
        \Resurrection\Ui\AssetUrl::reset();
        self::assertNotSame($before, Art::moduleScene($png, $this->module)['src']);
    }

    public function testTheLimitsOfASceneBannerAreTheEdgesOfTheRange(): void
    {
        foreach ([[600, 200], [2400, 800], [1200, 480], [1050, 300], [1200, 343], [1800, 600]] as [$w, $h]) {
            $path = $this->put("ok-$w-$h.png", $this->png($w, $h));
            self::assertNotNull(Art::moduleScene($path, $this->module), "$w x $h");
        }
        $refused = [
            'one pixel too narrow' => [599, 200], 'too narrow, right shape' => [300, 100], 'too wide' => [2401, 800],
            'too wide, right shape' => [3000, 1000], 'too short' => [800, 199], 'too tall' => [2400, 801],
            'a square' => [1000, 1000], 'a portrait shape' => [600, 800], 'a little too tall for its width' => [1200, 481],
            'a little too flat for its width' => [1200, 342], 'a strip' => [2400, 200],
        ];
        foreach ($refused as $label => [$w, $h]) {
            $path = $this->put("no-$w-$h.png", $this->png($w, $h));
            self::assertNull(Art::moduleScene($path, $this->module), "$label ($w x $h)");
        }
    }

    public function testAnythingElseIsRefused(): void
    {
        $big = $this->put('big.png', $this->png(1200, 400) . str_repeat("\0", Art::MODULE_PORTRAIT_BYTES));
        $good = $this->png(1200, 400);
        $cases = [
            'not a string' => null,
            'a list' => ['assets/' . $this->module . '/scene.png'],
            'an empty path' => '',
            'a missing file' => 'assets/' . $this->module . '/none.png',
            'an svg' => $this->put('a.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="400"/>'),
            'a gif named png' => $this->put('g.png', (string)base64_decode('R0lGODlhAQABAAAAACw=', true)),
            'a png named webp' => $this->put('p.webp', $good),
            'a webp named png' => $this->put('w.png', $this->webp(1200, 400)),
            'text named png' => $this->put('t.png', 'not an image'),
            'too many bytes' => $big,
            'an empty file' => $this->put('e.png', ''),
            'an uppercase extension' => $this->put('u.PNG', $good),
            'a dot in the name' => $this->put('a.b.png', $good),
            'a way out of assets' => 'assets/../composer.json',
            'a way out of the folder' => 'assets/' . $this->module . '/../' . $this->other . '/x.png',
            'a way out by a dot' => 'assets/' . $this->module . '/../../composer.json',
            'a hidden dot folder' => 'assets/' . $this->module . '/./scene.png',
            'outside assets' => 'src/Ui/Art.php',
            'the web root' => '/etc/passwd',
            'an absolute path' => '/' . $this->put('abs.png', $good),
            'a url' => 'https://example.com/scene.png',
            'a query' => $this->put('q.png', $good) . '?x=1',
            'a folder' => 'assets/' . $this->module . '.png',
            'the folder only' => 'assets/' . $this->module . '/',
            'a null byte' => $this->put('n.png', $good) . "\0.png",
            'a backslash' => 'assets\\' . $this->module . '\\scene.png',
            'a space' => $this->put('sp ace.png', $good),
            'a trailing newline' => $this->put('nl.png', $good) . "\n",
        ];
        foreach ($cases as $label => $path) {
            self::assertNull(Art::moduleScene($path, $this->module), $label);
        }
    }

    public function testTheFileMustBeInTheNamingModulesOwnFolder(): void
    {
        $mine = $this->put('scene.png', $this->png(1200, 400));
        $theirs = $this->put('scene.png', $this->png(1200, 400), $this->other);
        self::assertNotNull(Art::moduleScene($mine, $this->module));
        self::assertNotNull(Art::moduleScene($theirs, $this->other));
        // The other module's folder, a name the module does not own, or a folder that merely starts with its name.
        self::assertNull(Art::moduleScene($theirs, $this->module));
        self::assertNull(Art::moduleScene($mine, $this->other));
        mkdir(Art::ASSETS . '/' . $this->module . 'x');
        $this->made[] = Art::ASSETS . '/' . $this->module . 'x';
        $longer = $this->put('scene.png', $this->png(1200, 400), $this->module . 'x');
        self::assertNull(Art::moduleScene($longer, $this->module));
        // A bundled art folder is no module's.
        self::assertNull(Art::moduleScene('assets/custom/scenes/fallback.webp', $this->module));
        foreach (Art::GAME_FOLDERS as $game) {
            self::assertDirectoryExists(Art::ASSETS . '/' . $game);
            self::assertNull(Art::moduleScene('assets/' . $game . '/scene.png', $game), $game);
        }
        self::assertNull(Art::moduleScene('assets/custom/scenes/fallback.webp', 'custom'));
        self::assertNull(Art::moduleScene('assets/scenes/fallback.svg', 'scenes'));
        // No module, or one that is not a plain name: nothing is accepted.
        foreach ([null, '', '.', '..', 'a/b', $this->module . '/', ['x'], 5, true] as $module) {
            self::assertNull(Art::moduleScene($mine, $module), var_export($module, true));
        }
        self::assertNull(Art::moduleScene('assets/a.png', ''));
    }

    public function testALinkIsRefused(): void
    {
        $this->put('real.png', $this->png(1200, 400));
        $link = $this->folder . '/link.png';
        if (!@symlink($this->folder . '/real.png', $link)) { self::markTestSkipped('No symlinks'); }
        self::assertNull(Art::moduleScene('assets/' . $this->module . '/link.png', $this->module));
        // A folder inside the module's folder that is a link, to the other module's folder or to the module's own.
        $this->put('scene.png', $this->png(1200, 400), $this->other);
        symlink($this->otherFolder, $this->folder . '/dir');
        self::assertNull(Art::moduleScene('assets/' . $this->module . '/dir/scene.png', $this->module));
        symlink($this->folder, $this->folder . '/self');
        self::assertNull(Art::moduleScene('assets/' . $this->module . '/self/real.png', $this->module));
        self::assertNotNull(Art::moduleScene('assets/' . $this->module . '/real.png', $this->module));
        // The module's own folder as a link to another module's folder.
        $moved = Art::ASSETS . '/' . $this->module . 'link';
        symlink($this->otherFolder, $moved);
        $this->made[] = $moved;
        self::assertNull(Art::moduleScene('assets/' . $this->module . 'link/scene.png', $this->module . 'link'));
    }

    public function testAModulesBannerComesBeforeEveryOtherScene(): void
    {
        $path = $this->put('scene.png', $this->png(1200, 400));
        $seen = null;
        $hook = function (array $args) use (&$seen, $path) {
            $seen = $args;
            return ['file' => $path, 'module' => $this->module, 'alt' => 'The Hollow Glade'] + $args;
        };
        $scene = Art::scene('runmodule.php', Art::PLAYER, self::NAMES, $hook);
        self::assertStringStartsWith($path . '?v=', (string)($scene['src'] ?? null));
        self::assertSame(['The Hollow Glade', 1200, 400], [$scene['alt'], $scene['width'], $scene['height']]);
        // The hook is asked as before: no `file` or `module` key is offered.
        self::assertSame(['script' => 'runmodule.php', 'scene' => 'fallback', 'alt' => 'Ye Olde Bank'], $seen);
        // It wins on the page of a bundled place and over the more particular scene the page has a file for.
        self::assertStringStartsWith($path . '?v=', (string)(Art::scene('village.php', Art::PLAYER, self::NAMES, $hook)['src'] ?? null));
        $this->files->put('cedrikspotions');
        $inRoom = Art::scene('runmodule.php', Art::PLAYER, self::NAMES, null, 'cedrikspotions');
        self::assertStringContainsString('assets/custom/scenes/cedrikspotions.webp', (string)$inRoom['src']);
        self::assertStringStartsWith($path . '?v=', (string)(Art::scene('runmodule.php', Art::PLAYER, self::NAMES, $hook, 'cedrikspotions')['src'] ?? null));
        // ... and over a scene the hook names beside it, and over "no scene".
        $both = $this->hook($path, null, ['scene' => 'forest']);
        self::assertStringStartsWith($path . '?v=', (string)(Art::scene('village.php', Art::PLAYER, self::NAMES, $both)['src'] ?? null));
        $none = $this->hook($path, null, ['scene' => '']);
        self::assertStringStartsWith($path . '?v=', (string)(Art::scene('village.php', Art::PLAYER, self::NAMES, $none)['src'] ?? null));
    }

    public function testTheAltTextIsTheHooksOrThePagesTitle(): void
    {
        $path = $this->put('scene.png', $this->png(1200, 400));
        // No alt of its own (the one it was asked with names the scene it replaces): the page's own title.
        self::assertSame('Ye Olde Bank', Art::scene('village.php', Art::PLAYER, ['fallback' => 'Ye Olde Bank', 'village' => 'Degolburg'], $this->hook($path))['alt'] ?? null);
        foreach ([null, '', '   ', 5, ['x']] as $alt) {
            self::assertSame('Ye Olde Bank', Art::scene('village.php', Art::PLAYER, self::NAMES, $this->hook($path, null, ['alt' => $alt]))['alt'] ?? null, var_export($alt, true));
        }
        // Its own is kept as text: the page escapes it.
        self::assertSame('<b>A "quoted" glade</b>', Art::scene('village.php', Art::PLAYER, self::NAMES, $this->hook($path, null, ['alt' => '<b>A "quoted" glade</b>']))['alt'] ?? null);
        // A page with no title has no accessible name for the picture: the page shows what it showed before.
        $blank = ['village' => 'Degolburg', 'fallback' => ' '];
        self::assertSame(Art::scene('village.php', Art::PLAYER, $blank)['src'], Art::scene('village.php', Art::PLAYER, $blank, $this->hook($path))['src'] ?? null);
    }

    public function testABadAnswerShowsTheSceneThePageShowedBefore(): void
    {
        $good = $this->put('scene.png', $this->png(1200, 400));
        $wrong = $this->put('wrong.png', $this->png(1200, 1200));
        $theirs = $this->put('scene.png', $this->png(1200, 400), $this->other);
        $link = $this->folder . '/link.png';
        $linked = @symlink($this->folder . '/scene.png', $link) ? 'assets/' . $this->module . '/link.png' : null;
        $liar = $this->put('liar.webp', $this->png(1200, 400));
        $village = Art::scene('village.php', Art::PLAYER, self::NAMES)['src'];
        $bank = Art::scene('bank.php', Art::PLAYER, self::NAMES)['src'];
        $cases = [
            'a missing file' => $this->hook('assets/' . $this->module . '/none.png'),
            'the wrong size' => $this->hook($wrong),
            'another module\'s folder' => $this->hook($theirs),
            'a png named webp' => $this->hook($liar),
            'a way out of the folder' => $this->hook('assets/' . $this->module . '/../' . $this->other . '/scene.png'),
            'a number' => $this->hook(42),
            'no module named' => fn (array $args): array => ['file' => $good] + $args,
            'another module named' => $this->hook($good, $this->other),
            'a module that is no name' => $this->hook($good, '../' . $this->module),
        ];
        if ($linked !== null) { $cases['a link'] = $this->hook($linked); }
        foreach ($cases as $label => $hook) {
            self::assertSame($village, Art::scene('village.php', Art::PLAYER, self::NAMES, $hook)['src'] ?? null, $label);
            self::assertSame($bank, Art::scene('bank.php', Art::PLAYER, self::NAMES, $hook)['src'] ?? null, $label);
        }
        // The scene the hook names beside a bad file still applies; "no scene" too, as before.
        self::assertSame(CustomArt::url('assets/custom/scenes/forest.webp'),
            Art::scene('village.php', Art::PLAYER, self::NAMES, $this->hook($wrong, null, ['scene' => 'forest']))['src'] ?? null);
        self::assertNull(Art::scene('village.php', Art::PLAYER, self::NAMES, $this->hook($wrong, null, ['scene' => ''])));
    }

    public function testNoBannerOnAPageWithNoScene(): void
    {
        $path = $this->put('scene.png', $this->png(1200, 400));
        $asked = 0;
        $hook = function (array $args) use ($path, &$asked): array { $asked++; return ['file' => $path, 'module' => $this->module] + $args; };
        foreach ([Art::POPUP, Art::SUPERUSER, Art::OPERATOR] as $kind) {
            self::assertNull(Art::scene('mail.php', $kind, self::NAMES, $hook), $kind);
        }
        self::assertSame(0, $asked, 'the hook is asked on player pages only');
        // A module's editor page keeps no scene, whatever the module answers.
        self::assertNull(Art::scene('runmodule.php', Art::PLAYER, self::NAMES, $hook, 'drinks', ['act' => 'editor', 'admin' => 'true']));
        self::assertSame(0, $asked);
    }
}
