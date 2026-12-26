<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Http\SecurityHeaders;
use Resurrection\Ui\Art;
use Resurrection\Ui\AssetUrl;

/**
 * A module's own picture for its own foe (maintenance task 138, issue #212; docs/MAINT138-20261221.md).
 *
 * The `creatureportrait` hook could only pick one of the fallback types. A module may now also set `src` to a picture
 * it ships itself, a WebP or PNG under assets/: Art::foe() shows it, at its own size and with a versioned URL, when the
 * path is a safe one inside assets/, the file is there and is an image of an allowed type by its contents within the
 * usual size. Anything else is ignored and the foe keeps the fallback of its `type`, exactly as before the task.
 */
final class FoeModulePortraitTest extends TestCase
{
    private string $folder;
    private string $name;
    /** A folder outside assets/ that holds a good PNG, for the link tests. */
    private string $outside = '';

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../src/Ui/Art.php';
        require_once __DIR__ . '/../../src/Ui/AssetUrl.php';
        require_once __DIR__ . '/../../src/Http/SecurityHeaders.php';
    }

    protected function setUp(): void
    {
        AssetUrl::reset();
        $this->name = 'foetest138' . bin2hex(random_bytes(4));
        $this->folder = Art::ASSETS . '/' . $this->name;
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) { is_dir($file) && !is_link($file) ? rmdir($file) : unlink($file); }
        rmdir($this->folder);
        if ($this->outside !== '') {
            foreach (glob($this->outside . '/*') ?: [] as $file) { unlink($file); }
            rmdir($this->outside);
        }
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

    /** The hook of a module that names a picture and a type for the foe, and the list of what the game asked it. */
    private function hook(mixed $src, string $type = 'beast', array &$asked = []): callable
    {
        return function (array $args) use ($src, $type, &$asked): array {
            $asked[] = $args;
            return ['src' => $src, 'type' => $type] + $args;
        };
    }

    private function fallback(string $type): string
    {
        return (string)Art::creature(999, 'x', fn () => $type)['src'];
    }

    public function testAModulesOwnPictureIsShownForItsFoe(): void
    {
        $path = $this->put('soot.png', $this->png(300, 360));
        $foe = ['creaturename' => 'Soot', 'creatureid' => 2000000000, 'createdby' => 'mine'];
        $asked = [];
        $shown = Art::foe($foe, 'forest', 'Soot, the Black Rat', $this->hook($path, 'beast', $asked));
        self::assertNotNull($shown);
        // Versioned as the game's other pictures are, at the file's own size, with the alt text the card shows.
        self::assertSame(AssetUrl::versioned($path), $shown['src']);
        self::assertMatchesRegularExpression('#\A' . preg_quote($path, '#') . '\?v=[0-9a-f]{12}\z#', $shown['src']);
        self::assertSame(['Soot, the Black Rat', 300, 360], [$shown['alt'], $shown['width'], $shown['height']]);
        // The hook is asked once, with the keys it always had.
        self::assertSame([['creature' => $foe, 'fight' => 'forest', 'type' => 'unknown']], $asked);
        // A WebP is as good, and a foe of a graveyard fight or a training master's is shown the same.
        $webp = $this->put('soot.webp', (string)file_get_contents(Art::ASSETS . '/custom/portraits/race/unknown.webp'));
        self::assertStringStartsWith($webp . '?v=', (string)Art::foe($foe, 'graveyard', 'x', $this->hook($webp))['src']);
        self::assertStringStartsWith($path . '?v=', (string)Art::foe(['creatureid' => 77777] + $foe, 'train', 'x', $this->hook($path))['src']);
    }

    public function testThePictureReplacesTheFallbackOfTheTypeAndTheTypeStillWorksAlone(): void
    {
        $path = $this->put('a.png', $this->png(100, 120));
        $foe = ['creaturename' => 'Soot', 'creatureid' => 5000];
        // With a good src the type's fallback is not shown; without one, or with one that is no picture, it is.
        $with = (string)Art::foe($foe, 'forest', 'x', $this->hook($path, 'undead'))['src'];
        self::assertStringStartsWith($path, $with);
        $beast = $this->fallback('beast');
        self::assertSame($beast, Art::foe($foe, 'forest', 'x', fn (array $a) => ['type' => 'beast'] + $a)['src'] ?? null);
        self::assertSame($beast, Art::foe($foe, 'forest', 'x', $this->hook('', 'beast'))['src'] ?? null);
        // No hook at all, or a hook that gives nothing back: the unknown fallback, as before.
        self::assertSame($this->fallback('unknown'), Art::foe($foe, 'forest', 'x')['src'] ?? null);
        self::assertSame($this->fallback('unknown'), Art::foe($foe, 'forest', 'x', fn (array $a) => null)['src'] ?? null);
        // A module may name a picture and no type at all.
        self::assertSame($with, Art::foe($foe, 'forest', 'x', fn (array $a) => ['src' => $path] + $a)['src'] ?? null);
    }

    public function testAFoeWithAPortraitOfItsOwnKeepsItAndTheModuleIsNotAsked(): void
    {
        $path = $this->put('a.png', $this->png(100, 120));
        $asked = [];
        // A seeded creature, a seeded master, and a PvP victim and the Green Dragon (whose cards never ask the hook).
        $creature = Art::foe(['creatureid' => '3', 'creaturename' => 'x'], 'forest', 'x', $this->hook($path, 'beast', $asked));
        self::assertSame(Art::creature(3, 'x'), $creature);
        $master = Art::foe(['creatureid' => '2', 'creaturename' => 'x'], 'train', 'x', $this->hook($path, 'beast', $asked));
        self::assertSame(Art::master(2, 'x'), $master);
        self::assertSame(Art::dragon('x'), Art::foe(['creatureid' => '3'], 'dragon', 'x', $this->hook($path, 'beast', $asked)));
        self::assertSame(Art::portrait('Human', 'x'), Art::foe(['race' => 'Human', 'creatureid' => '3'], 'pvp', 'x', $this->hook($path, 'beast', $asked)));
        self::assertSame([], $asked);
    }

    public function testAnythingThatIsNotASafePictureInAssetsIsIgnored(): void
    {
        $this->outside = sys_get_temp_dir() . '/foeoutside138' . bin2hex(random_bytes(4));
        mkdir($this->outside);
        file_put_contents($this->outside . '/out.png', $this->png(100, 120));
        $dirLink = $this->folder . '/dir';
        $linkMade = @symlink($this->outside, $dirLink);
        $big = $this->put('big.png', $this->png(100, 120) . str_repeat("\0", Art::MODULE_PORTRAIT_BYTES));
        $cases = [
            'a missing file' => 'assets/' . $this->name . '/none.png',
            'an svg' => $this->put('a.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"/>'),
            'a png named webp' => $this->put('p.webp', $this->png(100, 120)),
            'a gif named png' => $this->put('g.png', (string)base64_decode('R0lGODlhAQABAAAAACw=', true)),
            'text named png' => $this->put('t.png', 'not an image'),
            'an empty file' => $this->put('e.png', ''),
            'too small a picture' => $this->put('s.png', $this->png(10, 10)),
            'too large a picture' => $this->put('l.png', $this->png(3000, 100)),
            'too many bytes' => $big,
            'a way out by dots' => 'assets/../composer.json',
            'a way out below the folder' => 'assets/' . $this->name . '/../../composer.json',
            'a way out of assets in a folder name' => 'assets/' . $this->name . '/..%2f..%2fcomposer.json',
            'a path outside assets' => 'src/Ui/Art.php',
            'a leading slash' => '/assets/' . $this->name . '/a.png',
            'an absolute path' => '/etc/passwd',
            'a scheme' => 'https://example.com/a.png',
            'a data url' => 'data:image/png;base64,iVBORw0KGgo=',
            'a protocol-relative url' => '//example.com/a.png',
            'a backslash' => 'assets\\' . $this->name . '\\a.png',
            'a query' => $this->put('q.png', $this->png(100, 120)) . '?x=1',
            'a fragment' => $this->put('f.png', $this->png(100, 120)) . '#x',
            'a null byte' => $this->put('n.png', $this->png(100, 120)) . "\0.png",
            'a line break' => $this->put('b.png', $this->png(100, 120)) . "\n",
            'a space' => 'assets/' . $this->name . '/a b.png',
            'an uppercase extension' => $this->put('u.PNG', $this->png(100, 120)),
            'a folder' => 'assets/' . $this->name,
            'a path with no file' => 'assets/',
            'an empty path' => '',
            'not a string' => ['assets/' . $this->name . '/a.png'],
            'a number' => 5,
            'true' => true,
            'null' => null,
        ];
        if ($linkMade) {
            $this->put('real.png', $this->png(100, 120));
            symlink($this->folder . '/real.png', $this->folder . '/link.png');
            $cases['a link to a file'] = 'assets/' . $this->name . '/link.png';
            $cases['a folder that is a link out of assets'] = 'assets/' . $this->name . '/dir/out.png';
        }
        $foe = ['creaturename' => 'Soot', 'creatureid' => 2000000000];
        $expected = $this->fallback('beast');
        foreach ($cases as $label => $src) {
            self::assertSame($expected, Art::foe($foe, 'forest', 'Soot', $this->hook($src))['src'] ?? null, $label);
            self::assertSame($this->fallback('beast'), Art::foe($foe, 'train', 'Soot', $this->hook($src))['src'] ?? null, $label . ' (master)');
        }
    }

    public function testASymlinkedFolderCannotLeadOutOfAssetsForARaceEither(): void
    {
        // The race portraits use the same checks (Art::moduleFile()), so they are as strict about a linked folder.
        $this->outside = sys_get_temp_dir() . '/foeoutside138' . bin2hex(random_bytes(4));
        mkdir($this->outside);
        file_put_contents($this->outside . '/out.png', $this->png(100, 120));
        if (!@symlink($this->outside, $this->folder . '/dir')) { self::markTestSkipped('No symlinks'); }
        self::assertNull(Art::moduleFile('assets/' . $this->name . '/dir/out.png'));
        // A linked folder that stays inside assets/ is not a way out, so it is not refused.
        $this->put('in.png', $this->png(100, 120));
        if (!@symlink($this->folder, Art::ASSETS . '/' . $this->name . '-alias')) { self::markTestSkipped('No symlinks'); }
        try {
            self::assertIsString(Art::moduleFile('assets/' . $this->name . '-alias/in.png'));
        } finally {
            unlink(Art::ASSETS . '/' . $this->name . '-alias');
        }
    }

    public function testThePictureIsOnTheGamesOwnOriginSoThePolicyAllowsIt(): void
    {
        $path = $this->put('a.png', $this->png(100, 120));
        $src = (string)Art::foe(['creatureid' => 99999], 'forest', 'x', $this->hook($path))['src'];
        // A relative URL under assets/: no scheme, no host, no leading slash, nothing the page's `img-src 'self'` refuses.
        self::assertSame(1, preg_match('#\Aassets/[A-Za-z0-9_/-]+\.png\?v=[0-9a-f]{12}\z#', $src), $src);
        self::assertStringContainsString("img-src 'self';", SecurityHeaders::POLICY);
        self::assertStringNotContainsString('data:', SecurityHeaders::POLICY);
    }

    public function testAChangedPictureChangesItsVersion(): void
    {
        $path = $this->put('a.png', $this->png(100, 120));
        $foe = ['creatureid' => 99999];
        $first = (string)Art::foe($foe, 'forest', 'x', $this->hook($path))['src'];
        self::assertSame($first, (string)Art::foe($foe, 'forest', 'x', $this->hook($path))['src']);
        AssetUrl::reset();
        $this->put('a.png', $this->png(120, 100));
        $second = (string)Art::foe($foe, 'forest', 'x', $this->hook($path))['src'];
        self::assertNotSame($first, $second);
    }
}
