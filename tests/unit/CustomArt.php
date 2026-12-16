<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use Resurrection\Ui\Art;

/**
 * The URL the game prints for a custom art file (maintenance task 92, issue #106): its path with ?v= and the first 12 hex
 * characters of the SHA-256 of the file's bytes. Worked out here from the file itself, not through AssetUrl, so the tests
 * that pin a custom file's URL check the version too.
 */
final class CustomArt
{
    /** @param string $path as the game prints it without the version, such as assets/custom/portraits/race/elf.webp */
    public static function url(string $path): string
    {
        $hash = hash_file('sha256', Art::ASSETS . '/' . substr($path, strlen('assets/')));
        return $path . '?v=' . substr((string)$hash, 0, 12);
    }
}
