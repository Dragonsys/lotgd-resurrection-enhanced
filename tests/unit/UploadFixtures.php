<?php
declare(strict_types=1);
namespace Resurrection\Tests;

/**
 * The pictures the upload tests need, made with GD in a folder of their own that the test removes (maintenance task 153,
 * issue #223). Nothing here is written under the game's folder.
 */
final class UploadFixtures
{
    /** A new empty folder in the system's temporary folder. */
    public static function folder(): string
    {
        $dir = sys_get_temp_dir() . '/rz-upload-' . bin2hex(random_bytes(6));
        if (!mkdir($dir, 0755, true)) { throw new \RuntimeException('No test folder.'); }
        return $dir;
    }

    /** Removes a folder and what is in it. */
    public static function remove(string $dir): void
    {
        if (!is_dir($dir)) { return; }
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') { continue; }
            $path = $dir . '/' . $name;
            if (is_dir($path) && !is_link($path)) { self::remove($path); } else { unlink($path); }
        }
        rmdir($dir);
    }

    /** A picture of one colour, or of two (left half the first, right half the second). */
    public static function image(int $width, int $height, array $left = [200, 40, 40], ?array $right = null): \GdImage
    {
        $im = imagecreatetruecolor($width, $height);
        $a = imagecolorallocate($im, ...$left);
        imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, $a);
        if ($right !== null) {
            $b = imagecolorallocate($im, ...$right);
            imagefilledrectangle($im, intdiv($width, 2), 0, $width - 1, $height - 1, $b);
        }
        return $im;
    }

    public static function png(int $width, int $height, array $left = [200, 40, 40], ?array $right = null): string
    {
        ob_start();
        imagepng(self::image($width, $height, $left, $right));
        return (string)ob_get_clean();
    }

    public static function webp(int $width, int $height, array $left = [40, 120, 200], ?array $right = null): string
    {
        ob_start();
        imagewebp(self::image($width, $height, $left, $right), null, 90);
        return (string)ob_get_clean();
    }

    public static function jpeg(int $width, int $height): string
    {
        ob_start();
        imagejpeg(self::image($width, $height));
        return (string)ob_get_clean();
    }

    public static function gif(int $width, int $height): string
    {
        ob_start();
        imagegif(self::image($width, $height));
        return (string)ob_get_clean();
    }

    /** Noise that a PNG cannot squeeze and a WebP cannot make small: it forces the quality down. */
    public static function noisePng(int $width, int $height): string
    {
        mt_srand(153);
        $im = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                imagesetpixel($im, $x, $y, (mt_rand(0, 255) << 16) | (mt_rand(0, 255) << 8) | mt_rand(0, 255));
            }
        }
        ob_start();
        imagepng($im, null, 1);
        return (string)ob_get_clean();
    }

    /** The PNG with a text chunk (tEXt) put in before its first IDAT. */
    public static function withTextChunk(string $png, string $keyword, string $text): string
    {
        $data = $keyword . "\0" . $text;
        $chunk = pack('N', strlen($data)) . 'tEXt' . $data . pack('N', crc32('tEXt' . $data));
        $at = strpos($png, 'IDAT') - 4;
        return substr($png, 0, $at) . $chunk . substr($png, $at);
    }

    /** The file written under a name, in a folder, and its path. */
    public static function write(string $dir, string $name, string $bytes): string
    {
        $path = $dir . '/' . $name;
        file_put_contents($path, $bytes);
        return $path;
    }
}
