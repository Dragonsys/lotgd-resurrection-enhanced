<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Ui\Art;

/**
 * A race module's own portrait (maintenance task 105, issue #74; docs/MAINT105-20261216.md).
 *
 * Until the task only the four bundled races had a portrait and every other race got the unknown one. A module names
 * a file of its own through the `raceportrait` hook; Art::moduleFile() accepts it only as a file in assets/ of a
 * type and size a portrait may be, and Art::portrait() falls back to the unknown portrait for anything else, so a
 * module can never make a broken URL or reach a file outside assets/.
 */
final class RaceModulePortraitTest extends TestCase
{
    private string $folder;
    private string $name;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../src/Ui/Art.php';
        require_once __DIR__ . '/../../src/Ui/AssetUrl.php';
    }

    protected function setUp(): void
    {
        $this->name = 'racetest105' . bin2hex(random_bytes(4));
        $this->folder = Art::ASSETS . '/' . $this->name;
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) { unlink($file); }
        rmdir($this->folder);
    }

    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);
        return (string)ob_get_clean();
    }

    private function put(string $file, string $data): string
    {
        file_put_contents($this->folder . '/' . $file, $data);
        return 'assets/' . $this->name . '/' . $file;
    }

    public function testAValidPngOrWebpIsAccepted(): void
    {
        $png = $this->put('p.png', $this->png(100, 120));
        $url = Art::moduleFile($png);
        self::assertIsString($url);
        self::assertStringStartsWith($png . '?v=', $url);
        $webp = $this->put('w.webp', (string)file_get_contents(Art::ASSETS . '/custom/portraits/race/unknown.webp'));
        self::assertStringStartsWith($webp . '?v=', (string)Art::moduleFile($webp));
    }

    public function testAnythingElseIsRefused(): void
    {
        $big = $this->put('big.png', $this->png(100, 120) . str_repeat("\0", Art::MODULE_PORTRAIT_BYTES));
        $cases = [
            'not a string' => null,
            'an empty path' => '',
            'a missing file' => 'assets/' . $this->name . '/none.png',
            'an svg' => $this->put('a.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"/>'),
            'a gif named png' => $this->put('g.png', (string)base64_decode('R0lGODlhAQABAAAAACw=', true)),
            'a png named webp' => $this->put('p.webp', $this->png(100, 120)),
            'text named png' => $this->put('t.png', 'not an image'),
            'too small' => $this->put('s.png', $this->png(10, 10)),
            'one side too small' => $this->put('s2.png', $this->png(100, 8)),
            'too large a side' => $this->put('l.png', $this->png(3000, 100)),
            'too many bytes' => $big,
            'an empty file' => $this->put('e.png', ''),
            'a way out of assets' => 'assets/../composer.json',
            'a way out by a dot' => 'assets/' . $this->name . '/../../composer.json',
            'outside assets' => 'src/Ui/Art.php',
            'the web root' => '/etc/passwd',
            'a url' => 'https://example.com/p.png',
            'a query' => $this->put('q.png', $this->png(100, 120)) . '?x=1',
            'a folder' => 'assets/' . $this->name . '.png',
            'a null byte' => $this->put('n.png', $this->png(100, 120)) . "\0.png",
            'an uppercase extension' => $this->put('u.PNG', $this->png(100, 120)),
        ];
        foreach ($cases as $label => $path) {
            self::assertNull(Art::moduleFile($path), $label);
        }
    }

    public function testASymlinkIsRefused(): void
    {
        $this->put('real.png', $this->png(100, 120));
        $link = $this->folder . '/link.png';
        if (!@symlink($this->folder . '/real.png', $link)) { self::markTestSkipped('No symlinks'); }
        self::assertNull(Art::moduleFile('assets/' . $this->name . '/link.png'));
    }

    public function testAModuleRaceGetsItsPortraitAndAnyOtherRaceTheUnknownOne(): void
    {
        $path = $this->put('gnome.png', $this->png(100, 120));
        $asked = [];
        $hook = function (string $race) use ($path, &$asked) { $asked[] = $race; return $race === 'Gnome' ? $path : ''; };
        $gnome = Art::portrait('Gnome', 'Gnome', false, false, $hook);
        self::assertNotNull($gnome);
        self::assertStringStartsWith($path . '?v=', $gnome['src']);
        self::assertSame(['Gnome', 'Gnome', 100, 120], [$gnome['alt'], 'Gnome', $gnome['width'], $gnome['height']]);
        $orc = Art::portrait('Orc', 'Orc', false, false, $hook);
        self::assertSame(Art::portrait('Nobody', 'Orc'), $orc);
        self::assertSame(['Gnome', 'Orc'], $asked);
        // A bundled race never asks the module, and the female and shade portraits are unchanged.
        self::assertSame(Art::portrait('Elf', 'Elf'), Art::portrait('Elf', 'Elf', false, false, $hook));
        self::assertSame(Art::portrait('Elf', 'Elf', true, false), Art::portrait('Elf', 'Elf', true, false, $hook));
        self::assertSame(['Gnome', 'Orc'], $asked);
        // A file that is no portrait leaves the unknown portrait.
        $bad = fn(string $race) => $this->put('bad.png', 'x');
        self::assertSame(Art::portrait('Nobody', 'Gnome'), Art::portrait('Gnome', 'Gnome', false, false, $bad));
        $none = fn(string $race) => ['an array'];
        self::assertSame(Art::portrait('Nobody', 'Gnome'), Art::portrait('Gnome', 'Gnome', false, false, $none));
    }

    public function testARaceNameIsCheckedBeforeItIsAnOffer(): void
    {
        require_once __DIR__ . '/../../lib/constants.php';
        if (!defined('RESURRECTION_ENTRY')) { define('RESURRECTION_ENTRY', true); }
        require_once __DIR__ . '/../../lib/race_onboarding.php';
        foreach (['Gnome', 'Dark Elf', str_repeat('a', 25), "Fl\u{e2}neur"] as $good) {
            self::assertTrue(resurrection_race_name_valid($good), $good);
        }
        foreach (['', ' ', '0', RACE_UNKNOWN, str_repeat('a', 26), "a\nb", "a\0b", "\xff\xfe", ' Gnome', 'Gnome ', 5, null, ['Gnome'], true] as $bad) {
            self::assertFalse(resurrection_race_name_valid($bad), var_export($bad, true));
        }
    }
}
