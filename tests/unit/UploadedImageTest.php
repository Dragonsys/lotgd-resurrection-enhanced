<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Ui\UploadedImage;

/**
 * src/Ui/UploadedImage.php (maintenance task 153, issue #223): what a staff upload may be, what is kept of it, and where. The
 * pictures are made with GD in a folder of the test's own, which UploadedImage is pointed at and which is removed afterwards.
 * Nothing is written under the game's assets/uploads.
 */
final class UploadedImageTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        self::assertTrue(UploadedImage::available(), 'the tests need GD with PNG and WebP, as CI has');
        $this->dir = UploadFixtures::folder();
        mkdir($this->dir . '/in');
        mkdir($this->dir . '/uploads');
        UploadedImage::setRoot($this->dir . '/uploads');
    }

    protected function tearDown(): void
    {
        UploadedImage::setRoot(null);
        UploadedImage::setModuleKinds(null);
        UploadFixtures::remove($this->dir);
    }

    private function in(string $name, string $bytes): string
    {
        return UploadFixtures::write($this->dir . '/in', $name, $bytes);
    }

    /** @return array{int, int, int} width, height, type of what was kept */
    private function kept(string $data): array
    {
        $info = getimagesizefromstring($data);
        self::assertIsArray($info);
        return [$info[0], $info[1], $info[2]];
    }

    public function testAPngAndAWebpAreAcceptedAndComeOutAsAFreshWebpOfThePortraitsSize(): void
    {
        foreach (['png' => UploadFixtures::png(300, 400), 'webp' => UploadFixtures::webp(300, 400)] as $type => $bytes) {
            $result = UploadedImage::check($this->in("picture.$type", $bytes), UploadedImage::PORTRAIT);
            self::assertTrue($result['ok'], $type . ': ' . ($result['error'] ?? ''));
            self::assertSame([600, 657, IMAGETYPE_WEBP], $this->kept($result['data']), $type);
            self::assertStringStartsWith('RIFF', $result['data']);
            self::assertLessThanOrEqual(UploadedImage::OUTPUT_BYTES, strlen($result['data']));
        }
    }

    public function testABannerComesOutAs1200By400(): void
    {
        $result = UploadedImage::check($this->in('banner.png', UploadFixtures::png(1000, 500)), UploadedImage::BANNER);
        self::assertTrue($result['ok'], $result['error'] ?? '');
        self::assertSame([1200, 400, IMAGETYPE_WEBP], $this->kept($result['data']));
    }

    public function testTheTypeIsToldByTheContentsNotByTheNameOrTheMime(): void
    {
        $cases = [
            'a JPEG named .png' => ['evil.png', UploadFixtures::jpeg(300, 400)],
            'a GIF named .webp' => ['evil.webp', UploadFixtures::gif(300, 400)],
            'an SVG named .png' => ['evil.png', '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="400"><rect width="300" height="400"/></svg>'],
            'text named .png' => ['evil.png', "just some words that are not a picture at all\n"],
            'PHP named .png' => ['evil.png', '<?php echo "hello"; ?>'],
        ];
        foreach ($cases as $label => [$name, $bytes]) {
            $result = UploadedImage::check($this->in($name, $bytes), UploadedImage::PORTRAIT);
            self::assertFalse($result['ok'], $label);
            self::assertStringContainsString('Only PNG and WebP', $result['error'], $label);
        }
        // A real PNG is accepted whatever it is called.
        self::assertTrue(UploadedImage::check($this->in('whatever.jpg', UploadFixtures::png(200, 200)), UploadedImage::PORTRAIT)['ok']);
        self::assertTrue(UploadedImage::check($this->in('noextension', UploadFixtures::png(200, 200)), UploadedImage::PORTRAIT)['ok']);
    }

    public function testAnEmptyFileATruncatedPngAndATruncatedWebpAreRefused(): void
    {
        self::assertSame('The file is empty.', UploadedImage::check($this->in('empty.png', ''), UploadedImage::PORTRAIT)['error'] ?? null);
        $png = UploadFixtures::png(300, 400);
        $cut = UploadedImage::check($this->in('cut.png', substr($png, 0, intdiv(strlen($png), 2))), UploadedImage::PORTRAIT);
        self::assertFalse($cut['ok']);
        self::assertStringContainsString('cut short', $cut['error']);
        $webp = UploadFixtures::webp(300, 400);
        $cut = UploadedImage::check($this->in('cut.webp', substr($webp, 0, intdiv(strlen($webp), 2))), UploadedImage::PORTRAIT);
        self::assertFalse($cut['ok']);
        self::assertStringContainsString('cut short', $cut['error']);
    }

    public function testAFileOverTwoMegabytesIsRefusedBeforeItIsRead(): void
    {
        $big = UploadFixtures::png(300, 400) . str_repeat("\0", UploadedImage::MAX_BYTES);
        $result = UploadedImage::check($this->in('big.png', $big), UploadedImage::PORTRAIT);
        self::assertFalse($result['ok']);
        self::assertStringContainsString('bigger than 2 MB', $result['error']);
    }

    public function testThePixelLimitsAreCheckedFromTheHeader(): void
    {
        $portrait = [[63, 100, 'at least 64'], [100, 63, 'at least 64'], [2049, 100, 'at most 2048'], [100, 2049, 'at most 2048']];
        foreach ($portrait as [$w, $h, $text]) {
            $result = UploadedImage::check($this->in("p$w-$h.png", UploadFixtures::png($w, $h)), UploadedImage::PORTRAIT);
            self::assertFalse($result['ok'], "$w x $h");
            self::assertStringContainsString($text, $result['error'], "$w x $h");
        }
        foreach ([[64, 64], [2048, 2048]] as [$w, $h]) {
            self::assertTrue(UploadedImage::check($this->in("p$w.png", UploadFixtures::png($w, $h)), UploadedImage::PORTRAIT)['ok'], "$w x $h");
        }
        $banner = [[599, 300, 'at least 600'], [900, 199, 'at least 600'], [4097, 300, 'at most 4096'], [900, 2049, 'at most 4096']];
        foreach ($banner as [$w, $h, $text]) {
            $result = UploadedImage::check($this->in("b$w-$h.png", UploadFixtures::png($w, $h)), UploadedImage::BANNER);
            self::assertFalse($result['ok'], "$w x $h");
            self::assertStringContainsString($text, $result['error'], "$w x $h");
        }
        foreach ([[600, 200], [4096, 2048]] as [$w, $h]) {
            self::assertTrue(UploadedImage::check($this->in("b$w.png", UploadFixtures::png($w, $h)), UploadedImage::BANNER)['ok'], "$w x $h");
        }
    }

    public function testAnUnknownShapeIsRefused(): void
    {
        self::assertFalse(UploadedImage::check($this->in('a.png', UploadFixtures::png(200, 200)), 'poster')['ok']);
    }

    public function testTheMiddleOfThePictureIsKept(): void
    {
        // 1200x657 is twice as wide as the portrait: the middle 600 columns are kept, left half red and right half blue.
        $result = UploadedImage::check($this->in('wide.png', UploadFixtures::png(1200, 657, [250, 0, 0], [0, 0, 250])), UploadedImage::PORTRAIT);
        self::assertTrue($result['ok'], $result['error'] ?? '');
        $im = imagecreatefromstring($result['data']);
        self::assertInstanceOf(\GdImage::class, $im);
        [$left, $right] = [imagecolorat($im, 10, 300), imagecolorat($im, 590, 300)];
        self::assertGreaterThan(200, ($left >> 16) & 255, 'the left is red');
        self::assertLessThan(60, $left & 255);
        self::assertGreaterThan(200, $right & 255, 'the right is blue');
        self::assertLessThan(60, ($right >> 16) & 255);
        // The far left of the original (the outer quarter) is gone: the red band is half the width, not the whole.
        self::assertGreaterThan(200, $this->blueAt($im, 330), 'blue begins in the middle');
    }

    private function blueAt(\GdImage $im, int $x): int
    {
        return imagecolorat($im, $x, 300) & 255;
    }

    public function testATransparentPngKeepsItsTransparency(): void
    {
        $im = imagecreatetruecolor(300, 400);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        ob_start();
        imagepng($im);
        $png = (string)ob_get_clean();
        $result = UploadedImage::check($this->in('clear.png', $png), UploadedImage::PORTRAIT);
        self::assertTrue($result['ok'], $result['error'] ?? '');
        $out = imagecreatefromstring($result['data']);
        self::assertInstanceOf(\GdImage::class, $out);
        self::assertGreaterThan(100, (imagecolorat($out, 100, 100) >> 24) & 127, 'still see-through');
    }

    public function testNoisyPicturesAreSteppedDownUntilTheyFit(): void
    {
        $noise = UploadFixtures::noisePng(700, 700);
        self::assertLessThan(UploadedImage::MAX_BYTES, strlen($noise), 'the fixture is an acceptable upload');
        $result = UploadedImage::check($this->in('noise.png', $noise), UploadedImage::PORTRAIT);
        self::assertTrue($result['ok'], $result['error'] ?? '');
        self::assertLessThanOrEqual(UploadedImage::OUTPUT_BYTES, strlen($result['data']));
        self::assertSame([600, 657, IMAGETYPE_WEBP], $this->kept($result['data']));
    }

    public function testAMetadataChunkDoesNotSurvive(): void
    {
        $marker = 'SECRET-MARKER-0042';
        $png = UploadFixtures::withTextChunk(UploadFixtures::png(300, 400), 'Comment', $marker);
        self::assertStringContainsString($marker, $png, 'the fixture holds the marker');
        $result = UploadedImage::check($this->in('text.png', $png), UploadedImage::PORTRAIT);
        self::assertTrue($result['ok'], $result['error'] ?? '');
        self::assertStringNotContainsString($marker, $result['data']);
        self::assertStringNotContainsString('tEXt', $result['data']);
        self::assertStringNotContainsString('EXIF', $result['data']);
    }

    public function testCodeAppendedToAPictureDoesNotSurvive(): void
    {
        $code = '<?php system($_GET["c"]); ?>';
        foreach (['png' => UploadFixtures::png(300, 400), 'webp' => UploadFixtures::webp(300, 400)] as $type => $bytes) {
            $result = UploadedImage::check($this->in("code.$type", $bytes . $code), UploadedImage::PORTRAIT);
            self::assertTrue($result['ok'], $type . ': ' . ($result['error'] ?? ''));
            self::assertStringNotContainsString('<?php', $result['data'], $type);
            self::assertStringNotContainsString('system(', $result['data'], $type);
            // What is kept is exactly one WebP: its RIFF size covers the whole file.
            self::assertSame(strlen($result['data']) - 8, unpack('V', substr($result['data'], 4, 4))[1], $type);
        }
    }

    public function testAnUploadMustHaveComeThroughPhpsOwnUpload(): void
    {
        $file = $this->in('x.png', UploadFixtures::png(300, 400));
        $made = UploadedImage::receive(['name' => '../../evil.php', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => 1], UploadedImage::PORTRAIT);
        self::assertFalse($made['ok'], 'a file that PHP did not receive as an upload is not taken');
        foreach ([UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_PARTIAL] as $code) {
            self::assertFalse(UploadedImage::receive(['name' => 'a', 'tmp_name' => '', 'error' => $code], UploadedImage::PORTRAIT)['ok'], (string)$code);
        }
        self::assertFalse(UploadedImage::receive(['name' => ['a'], 'tmp_name' => ['b'], 'error' => [0]], UploadedImage::PORTRAIT)['ok'], 'several files at once');
    }

    /**
     * The folders are the game's own three and the kinds the modules that are on declare (maintenance task 175, issue #281);
     * any other name is refused at every door, whatever its shape, and a declared one still has to be a folder name.
     */
    public function testOnlyTheGamesOwnKindsAndTheDeclaredOnesAreKept(): void
    {
        $file = $this->in('a.png', UploadFixtures::png(300, 400));
        $made = UploadedImage::check($file, UploadedImage::PORTRAIT);
        self::assertTrue($made['ok']);
        UploadedImage::setModuleKinds([]);
        foreach (['creature', 'master', 'mount'] as $own) {
            self::assertTrue(UploadedImage::validKind($own), $own);
            self::assertTrue(UploadedImage::put($own, 1, $made['data']), $own);
            self::assertNotNull(UploadedImage::find($own, 1), $own);
        }
        foreach (['villages-monster', 'villages-village', 'other', 'creatures', 'creature-x'] as $kind) {
            self::assertFalse(UploadedImage::validKind($kind), $kind);
            self::assertNull(UploadedImage::path($kind, 1), $kind);
            self::assertFalse(UploadedImage::put($kind, 1, $made['data']), $kind);
            self::assertFalse(UploadedImage::putPending($kind, 1, 7, $made['data']), $kind);
            self::assertFalse(UploadedImage::writable($kind), $kind);
            self::assertFalse(UploadedImage::remove($kind, 1), $kind);
            self::assertNull(UploadedImage::pending($kind, 1, 7), $kind);
            self::assertNull(UploadedImage::locate('assets/uploads/' . $kind . '/1.webp'), $kind);
            self::assertNull(UploadedImage::findPath('assets/uploads/' . $kind . '/1.webp'), $kind);
            self::assertDirectoryDoesNotExist($this->dir . '/uploads/' . $kind, $kind);
        }
        // A declared kind is kept and found, and it stops being when it is no longer declared; the file stays where it is.
        UploadedImage::setModuleKinds(['villages-monster']);
        self::assertTrue(UploadedImage::put('villages-monster', 4, $made['data']));
        self::assertNotNull(UploadedImage::find('villages-monster', 4));
        self::assertNotNull(UploadedImage::findPath('assets/uploads/villages-monster/4.webp'));
        self::assertFalse(UploadedImage::validKind('villages-village'));
        UploadedImage::setModuleKinds([]);
        self::assertNull(UploadedImage::find('villages-monster', 4));
        self::assertNull(UploadedImage::findPath('assets/uploads/villages-monster/4.webp'));
        self::assertFileExists($this->dir . '/uploads/villages-monster/4.webp');
        // What a declaration says cannot make a name that is no folder name into one: the shape is checked first.
        UploadedImage::setModuleKinds(['../x', 'a/b', 'A-b', 'a_b', 'a--b', '-a', 'a.', '', 'a b', "a\n", 'a-b']);
        foreach (['../x', 'a/b', 'A-b', 'a_b', 'a--b', '-a', 'a.', '', 'a b', "a\n"] as $kind) { self::assertFalse(UploadedImage::validKind($kind), json_encode($kind)); }
        self::assertTrue(UploadedImage::validKind('a-b'));
    }

    public function testThePathNeverComesFromTheUsersFilename(): void
    {
        UploadedImage::setModuleKinds(['villages-monster']);
        self::assertSame('assets/uploads/creature/5.webp', UploadedImage::path('creature', 5));
        self::assertSame('assets/uploads/villages-monster/12.webp', UploadedImage::path('villages-monster', '12'));
        foreach ([['creature', 0], ['creature', -1], ['creature', '5/../1'], ['creature', '05'], ['creature', 'evil.php'], ['creature', 12345678901],
                  ['../creature', 5], ['Creature', 5], ['creature/x', 5], ['', 5], ['creature.php', 5], ['-x', 5], ['x--y', 5]] as [$kind, $id]) {
            self::assertNull(UploadedImage::path($kind, $id), "$kind $id");
        }
        self::assertNull(UploadedImage::locate('assets/uploads/creature/../../../dbconnect.php'));
        self::assertNull(UploadedImage::locate('assets/uploads/creature/5.php'));
        self::assertNull(UploadedImage::locate('assets/uploads/creature/5.webp.php'));
        self::assertSame($this->dir . '/uploads/creature/5.webp', UploadedImage::locate('assets/uploads/creature/5.webp'));
    }

    public function testAKeptPictureIsFoundWithAVersionThatChangesWithTheFile(): void
    {
        self::assertNull(UploadedImage::find('creature', 7));
        $a = UploadedImage::check($this->in('a.png', UploadFixtures::png(300, 400, [250, 0, 0])), UploadedImage::PORTRAIT);
        $b = UploadedImage::check($this->in('b.png', UploadFixtures::png(300, 400, [0, 250, 0])), UploadedImage::PORTRAIT);
        self::assertTrue(UploadedImage::put('creature', 7, $a['data']));
        $first = UploadedImage::find('creature', 7);
        self::assertNotNull($first);
        self::assertSame('assets/uploads/creature/7.webp', $first['path']);
        self::assertMatchesRegularExpression('#\Aassets/uploads/creature/7\.webp\?v=[0-9a-f]{12}\z#', $first['src']);
        self::assertSame(substr(hash('sha256', $a['data']), 0, 12), substr($first['src'], -12));
        self::assertSame([600, 657], [$first['width'], $first['height']]);
        self::assertTrue(UploadedImage::put('creature', 7, $b['data']));
        $second = UploadedImage::find('creature', 7);
        self::assertNotSame($first['src'], $second['src'] ?? null, 'a replaced picture has a new address');
        // World-readable, written whole: no temporary file is left behind.
        self::assertSame('0644', substr(sprintf('%o', fileperms($this->dir . '/uploads/creature/7.webp')), -4));
        self::assertSame(['7.webp'], array_values(array_diff(scandir($this->dir . '/uploads/creature') ?: [], ['.', '..'])));
    }

    public function testAFileThatIsNotAWebpIsNotFound(): void
    {
        mkdir($this->dir . '/uploads/creature');
        file_put_contents($this->dir . '/uploads/creature/3.webp', '<?php echo 1;');
        self::assertNull(UploadedImage::find('creature', 3));
        file_put_contents($this->dir . '/uploads/creature/4.webp', UploadFixtures::png(100, 100));
        self::assertNull(UploadedImage::find('creature', 4), 'a PNG under a .webp name is not a WebP');
    }

    public function testAPictureWaitsToReplaceAndIsPromotedOrDiscarded(): void
    {
        $old = UploadedImage::check($this->in('o.png', UploadFixtures::png(300, 400, [250, 0, 0])), UploadedImage::PORTRAIT)['data'];
        $new = UploadedImage::check($this->in('n.png', UploadFixtures::png(300, 400, [0, 0, 250])), UploadedImage::PORTRAIT)['data'];
        self::assertTrue(UploadedImage::put('mount', 2, $old));
        self::assertTrue(UploadedImage::putPending('mount', 2, 9, $new));
        $waiting = UploadedImage::pending('mount', 2, 9);
        self::assertNotNull($waiting);
        self::assertSame('assets/uploads/mount/2.pending-9.webp', $waiting['path']);
        self::assertNull(UploadedImage::pending('mount', 2, 10), 'another account has none waiting');
        self::assertSame(substr(hash('sha256', $old), 0, 12), substr(UploadedImage::find('mount', 2)['src'] ?? '', -12), 'the old one is still in use');
        // Cancelled.
        UploadedImage::discard('mount', 2, 9);
        self::assertNull(UploadedImage::pending('mount', 2, 9));
        self::assertFileDoesNotExist($this->dir . '/uploads/mount/2.pending-9.webp');
        self::assertNotNull(UploadedImage::find('mount', 2));
        // Confirmed.
        self::assertTrue(UploadedImage::putPending('mount', 2, 9, $new));
        self::assertTrue(UploadedImage::promote('mount', 2, 9));
        self::assertSame(substr(hash('sha256', $new), 0, 12), substr(UploadedImage::find('mount', 2)['src'] ?? '', -12), 'the new one is in use');
        self::assertNull(UploadedImage::pending('mount', 2, 9));
        self::assertFalse(UploadedImage::promote('mount', 2, 9), 'nothing is waiting any more');
    }

    public function testRemoveDeletesThePictureAndAnyWaitingForIt(): void
    {
        $data = UploadedImage::check($this->in('o.png', UploadFixtures::png(300, 400)), UploadedImage::PORTRAIT)['data'];
        UploadedImage::put('master', 4, $data);
        UploadedImage::put('master', 5, $data);
        UploadedImage::putPending('master', 4, 1, $data);
        UploadedImage::putPending('master', 4, 2, $data);
        self::assertTrue(UploadedImage::remove('master', 4));
        self::assertNull(UploadedImage::find('master', 4));
        self::assertNull(UploadedImage::pending('master', 4, 1));
        self::assertNull(UploadedImage::pending('master', 4, 2));
        self::assertNotNull(UploadedImage::find('master', 5), 'another thing keeps its picture');
        self::assertFalse(UploadedImage::remove('master', 4), 'nothing left to remove');
        self::assertFalse(UploadedImage::remove('../master', 5));
    }

    public function testStalePendingPicturesAreCleanedUp(): void
    {
        $data = UploadedImage::check($this->in('o.png', UploadFixtures::png(300, 400)), UploadedImage::PORTRAIT)['data'];
        UploadedImage::put('creature', 1, $data);
        UploadedImage::putPending('creature', 1, 3, $data);
        UploadedImage::putPending('creature', 2, 3, $data);
        touch($this->dir . '/uploads/creature/1.pending-3.webp', time() - 2 * UploadedImage::PENDING_SECONDS);
        self::assertSame(1, UploadedImage::cleanup('creature'));
        self::assertFileDoesNotExist($this->dir . '/uploads/creature/1.pending-3.webp');
        self::assertFileExists($this->dir . '/uploads/creature/2.pending-3.webp', 'a fresh one stays');
        self::assertFileExists($this->dir . '/uploads/creature/1.webp', 'the picture in use is never cleaned up');
        // A new upload cleans the kind's old ones too.
        touch($this->dir . '/uploads/creature/2.pending-3.webp', time() - 2 * UploadedImage::PENDING_SECONDS);
        UploadedImage::putPending('creature', 5, 4, $data);
        self::assertFileDoesNotExist($this->dir . '/uploads/creature/2.pending-3.webp');
    }

    public function testAFolderThatCannotBeWrittenIsSaidSoAndNothingIsWritten(): void
    {
        $data = UploadedImage::check($this->in('o.png', UploadFixtures::png(300, 400)), UploadedImage::PORTRAIT)['data'];
        UploadedImage::setRoot($this->dir . '/nowhere/uploads');
        self::assertFalse(UploadedImage::writable('creature'));
        self::assertFalse(UploadedImage::put('creature', 1, $data));
        self::assertFalse(UploadedImage::putPending('creature', 1, 2, $data));
        self::assertDirectoryDoesNotExist($this->dir . '/nowhere');
        file_put_contents($this->dir . '/afile', 'x');
        UploadedImage::setRoot($this->dir . '/afile');
        self::assertFalse(UploadedImage::writable('creature'));
        self::assertFalse(UploadedImage::put('creature', 1, $data));
        UploadedImage::setRoot($this->dir . '/uploads');
        self::assertTrue(UploadedImage::writable('creature'), 'a writable uploads folder lets the kind\'s folder be made');
        self::assertFalse(UploadedImage::writable('../creature'));
    }
}
