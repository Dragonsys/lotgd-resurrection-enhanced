<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Ui\Art;
use Resurrection\Ui\UploadedImage;

/**
 * Maintenance task 153 (issue #223): the picture staff upload for a creature, a master or a mount is shown first, wherever the
 * thing's picture shows, and the order that was there before comes back when it is removed. The files are in a folder of the
 * test's own (UploadedImage::setRoot()), removed afterwards.
 */
final class ArtUploadTest extends TestCase
{
    private string $dir = '';

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../src/Ui/Art.php';
    }

    protected function setUp(): void
    {
        self::assertTrue(UploadedImage::available());
        $this->dir = UploadFixtures::folder();
        mkdir($this->dir . '/uploads');
        UploadedImage::setRoot($this->dir . '/uploads');
    }

    protected function tearDown(): void
    {
        UploadedImage::setRoot(null);
        UploadedImage::setModuleKinds(null);
        UploadFixtures::remove($this->dir);
    }

    /** Makes a thing's picture the way an upload does. */
    private function upload(string $kind, int $id, string $shape = UploadedImage::PORTRAIT): array
    {
        $file = UploadFixtures::write($this->dir, "$kind-$id.png", UploadFixtures::png($shape === UploadedImage::BANNER ? 1500 : 300, 400));
        $made = UploadedImage::check($file, $shape);
        self::assertTrue($made['ok'], $made['error'] ?? '');
        self::assertTrue(UploadedImage::put($kind, $id, $made['data']));
        $found = UploadedImage::find($kind, $id);
        self::assertNotNull($found);
        return $found;
    }

    public function testAnUploadedCreaturePortraitWinsOverTheSeededOneAndTheFallback(): void
    {
        $before = Art::creature(1, 'Goblin');
        $unseeded = Art::creature(2147000001, 'Gnome');
        self::assertStringNotContainsString('uploads', $before['src'] ?? '');
        self::assertStringNotContainsString('uploads', $unseeded['src'] ?? '');
        $one = $this->upload('creature', 1);
        $two = $this->upload('creature', 2147000001);
        self::assertSame(['src' => $one['src'], 'alt' => 'Goblin', 'width' => 600, 'height' => 657], Art::creature(1, 'Goblin'), 'a seeded creature');
        self::assertSame(['src' => $two['src'], 'alt' => 'Gnome', 'width' => 600, 'height' => 657], Art::creature(2147000001, 'Gnome'), 'one with none of its own');
        self::assertSame(['src' => $one['src'], 'alt' => 'Goblin', 'width' => 600, 'height' => 657], Art::creature('1', 'Goblin', static fn () => 'beast'), 'the type is not asked for');
        // The module's picture and the type come after it: the callbacks are never called.
        $asked = false;
        Art::creature(1, 'Goblin', static function () use (&$asked) { $asked = true; return 'beast'; }, static function () use (&$asked) { $asked = true; return 'assets/villages/monsters/footpad.webp'; });
        self::assertFalse($asked);
        // Removed, the old order is back, exactly.
        UploadedImage::remove('creature', 1);
        UploadedImage::remove('creature', 2147000001);
        self::assertSame($before, Art::creature(1, 'Goblin'));
        self::assertSame($unseeded, Art::creature(2147000001, 'Gnome'));
    }

    public function testAnUploadedMasterPortraitWinsAndTheFallbackReturnsAfterRemoval(): void
    {
        $before = Art::master(3, 'Mireraband');
        $found = $this->upload('master', 3);
        self::assertSame(['src' => $found['src'], 'alt' => 'Mireraband', 'width' => 600, 'height' => 657], Art::master(3, 'Mireraband'));
        self::assertSame($found['src'], Art::foe(['creatureid' => 3, 'creaturename' => 'Mireraband'], Art::FIGHT_TRAINING, 'Mireraband')['src'] ?? null, 'a training fight shows it');
        self::assertNotSame($found['src'], Art::creature(3, 'Mireraband')['src'] ?? null, 'a creature of the same number is another thing');
        UploadedImage::remove('master', 3);
        self::assertSame($before, Art::master(3, 'Mireraband'));
    }

    public function testAnUploadedMountPortraitWinsOverTheBundledOneTheModulesAndTheCategorys(): void
    {
        $horse = ['mountid' => 1, 'mountcategory' => 'Horses', 'mountname' => 'Pony'];
        $new = ['mountid' => 2147000002, 'mountcategory' => 'Horses', 'mountname' => 'Gryphon'];
        $beforeHorse = Art::mount($horse, 'Pony');
        $beforeNew = Art::mount($new, 'Gryphon', static fn (array $mount) => 'assets/villages/monsters/footpad.webp');
        self::assertStringNotContainsString('uploads', $beforeHorse['src'] ?? '');
        self::assertStringContainsString('villages/monsters/footpad.webp', $beforeNew['src'] ?? '');
        $a = $this->upload('mount', 1);
        $b = $this->upload('mount', 2147000002);
        self::assertSame(['src' => $a['src'], 'alt' => 'Pony', 'width' => 600, 'height' => 657], Art::mount($horse, 'Pony'));
        self::assertSame(['src' => $b['src'], 'alt' => 'Gryphon', 'width' => 600, 'height' => 657], Art::mount($new, 'Gryphon', static fn (array $mount) => 'assets/villages/monsters/footpad.webp'));
        UploadedImage::remove('mount', 1);
        UploadedImage::remove('mount', 2147000002);
        self::assertSame($beforeHorse, Art::mount($horse, 'Pony'));
        self::assertSame($beforeNew, Art::mount($new, 'Gryphon', static fn (array $mount) => 'assets/villages/monsters/footpad.webp'));
    }

    public function testAReplacedPictureHasANewAddress(): void
    {
        $first = $this->upload('creature', 5);
        $file = UploadFixtures::write($this->dir, 'two.png', UploadFixtures::png(300, 400, [0, 200, 0]));
        UploadedImage::put('creature', 5, UploadedImage::check($file, UploadedImage::PORTRAIT)['data']);
        self::assertNotSame($first['src'], Art::creature(5, 'X')['src'] ?? null);
    }

    public function testAThingWithNoValidIdGetsNoUploadedPicture(): void
    {
        $this->upload('creature', 9);
        self::assertStringNotContainsString('uploads', Art::creature('09', 'X')['src'] ?? '');
        self::assertStringNotContainsString('uploads', Art::creature('9/../9', 'X')['src'] ?? '');
        self::assertStringNotContainsString('uploads', Art::creature(null, 'X')['src'] ?? '');
        self::assertStringNotContainsString('uploads', Art::creature(0, 'X')['src'] ?? '');
    }

    public function testAVillagesBannerIsOnlyTheVillagesModulesToNameAndMustBeABannerOfAValidSize(): void
    {
        UploadedImage::setModuleKinds(['villages-village']);
        $banner = $this->upload('villages-village', 3, UploadedImage::BANNER);
        self::assertSame(['src' => $banner['src'], 'width' => 1200, 'height' => 400], Art::moduleScene($banner['path'], 'villages'));
        self::assertNull(Art::moduleScene($banner['path'], 'darkhorse'), 'another module cannot name it');
        self::assertNull(Art::moduleScene($banner['path'], 'uploads'), 'uploads is not a module');
        self::assertNull(Art::moduleScene($banner['path'], 'villages-village'));
        // A portrait is not the shape of a banner.
        $portrait = $this->upload('villages-village', 4);
        self::assertNull(Art::moduleScene($portrait['path'], 'villages'));
        // The hook's answer shows it in place of the page's scene, with the village's name for alt text.
        $names = ['village' => 'Degolburg', 'fallback' => 'The Village'];
        $shown = Art::scene('village.php', Art::PLAYER, $names, static function (array $args) use ($banner): array {
            return $args + ['file' => $banner['path'], 'module' => 'villages'];
        });
        self::assertSame($banner['src'], $shown['src'] ?? null);
        self::assertSame([1200, 400], [$shown['width'] ?? 0, $shown['height'] ?? 0]);
    }
}
