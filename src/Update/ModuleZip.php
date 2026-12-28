<?php
declare(strict_types=1);
namespace Resurrection\Update;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/ModuleDownloadRefusal.php';

/**
 * Unpacking a module's zip (maintenance task 161, issue #21; docs/MAINT161-20261227.md). The zip is laid out like the
 * game's folder: modules/<module>.php, modules/lib/<file>.php, modules/<module>/..., assets/<module>/... and
 * docs/<module>/README.md. It reaches this class only after lib/module_download.php has checked its SHA-256 against the
 * compatible list, and this class does not trust it even then: it reads the whole archive's table first and refuses
 * the zip, before one byte is written to the game, for any of these.
 *
 * - more than ENTRIES entries, a file or a total that unpacks to more than UNPACKED_BYTES, or a download over
 *   ARCHIVE_BYTES (a zip bomb);
 * - a name that is not plain: it must be one or more segments of letters, digits, "_", "." and "-", each starting with a
 *   letter, digit or "_", joined by "/" (so no absolute path, no "..", no backslash, no drive letter, no empty segment, no
 *   hidden file such as .htaccess and no control character);
 * - a link, a device or any other entry that is not a plain file or folder, an encrypted entry, or the same name twice
 *   (also when only the letter case differs);
 * - a file outside modules/ and assets/<module>/ (a README under docs/<module>/ is accepted and left out; it is not needed
 *   to run the module);
 * - a PHP file the list's entry does not name, or one the entry names that the zip lacks, or one whose SHA-256 (line ends
 *   read as LF, as the list records them) is not the listed one, so the module name in the zip must be the requested one
 *   and every file the game will run is one the list vouches for;
 * - an asset that is not an image or a text file with at most one dot in its name (so never name.php.webp), or one under
 *   another module's name.
 *
 * Then it extracts into a folder of its own inside modules/ (.rz-download-...; the Modules page never lists a name that
 * starts with a dot), checks each file's size and CRC again as it is read, and only then moves the files into place. Every
 * file it replaces is first moved aside, so a failure at any point puts everything back as it was: no module is ever left
 * half unpacked. The work folder is removed at the end, and an old one a crash left (over an hour) is removed at the start.
 * Nothing in the archive is loaded or run.
 */
final class ModuleZip
{
    /** The most a zip may be (the largest enhanced module zip was 361 KB when this was written). */
    public const int ARCHIVE_BYTES = 5242880;
    /** The most all the files may unpack to, and the most entries. */
    public const int UNPACKED_BYTES = 16777216;
    public const int ENTRIES = 200;

    private const string WORK_PREFIX = '.rz-download-';

    /**
     * Unpack $bytes (a zip) for $module into the game folder $root: its PHP files into modules/ and its assets into
     * assets/$module/. $listed is the compatible list entry's files (path => SHA-256). With $replace the module's files
     * on disk are replaced (an update); without it a PHP file already on disk refuses the zip (an install). Returns the
     * paths written, sorted. Throws ModuleDownloadRefusal, and then nothing in $root has changed.
     * @param array<string, string> $listed
     * @return list<string>
     */
    public static function unpack(string $bytes, string $module, array $listed, string $root, bool $replace): array
    {
        if (!\extension_loaded('zip') || !\class_exists(\ZipArchive::class)) {
            throw new ModuleDownloadRefusal('PHP\'s zip extension is not loaded, so the zip cannot be unpacked');
        }
        $modules = $root . '/modules';
        if (!is_dir($modules) || !is_writable($modules)) {
            throw new ModuleDownloadRefusal('the modules folder is not writable by the web server');
        }
        if (\strlen($bytes) > self::ARCHIVE_BYTES) {
            throw new ModuleDownloadRefusal('the zip is larger than ' . intdiv(self::ARCHIVE_BYTES, 1048576) . ' MB');
        }
        $work = self::workFolder($modules);
        try {
            $archive = $work . '/archive.zip';
            if (self::quietly(static fn () => file_put_contents($archive, $bytes)) !== \strlen($bytes)) {
                throw new ModuleDownloadRefusal('the zip could not be written to the modules folder');
            }
            $staged = self::stage($archive, $work . '/stage', $module, $listed);
            self::checkTargets($root, $module, $staged, $replace);
            return self::place($root, $work, $staged);
        } finally {
            self::remove($work);
        }
    }

    /**
     * Read the archive, refuse it for any rule above, and extract the files that are to be written into $stage.
     * @param array<string, string> $listed
     * @return array<string, string> the path in the game folder => the staged file
     */
    private static function stage(string $archive, string $stage, string $module, array $listed): array
    {
        $zip = new \ZipArchive();
        if (self::quietly(static fn () => $zip->open($archive, \ZipArchive::RDONLY | \ZipArchive::CHECKCONS)) !== true) {
            throw new ModuleDownloadRefusal('the download is not a usable zip file');
        }
        try {
            $count = $zip->numFiles;
            if ($count < 1 || $count > self::ENTRIES) {
                throw new ModuleDownloadRefusal($count < 1 ? 'the zip is empty' : 'the zip holds more than ' . self::ENTRIES . ' entries');
            }
            $plan = [];
            $seen = [];
            $total = 0;
            for ($i = 0; $i < $count; $i++) {
                /** @var array<string, mixed>|false $stat */
                $stat = $zip->statIndex($i);
                if (!\is_array($stat) || !\is_string($stat['name'] ?? null) || !\is_int($stat['size'] ?? null) || !\is_int($stat['crc'] ?? null)) {
                    throw new ModuleDownloadRefusal('the zip\'s table of contents cannot be read');
                }
                $name = $stat['name'];
                [$kind, $path] = self::classify($name, $module, $listed);
                $folded = strtolower($path);
                if (isset($seen[$folded])) throw new ModuleDownloadRefusal('the zip names ' . $path . ' twice');
                $seen[$folded] = true;
                if (($stat['encryption_method'] ?? 0) !== 0) throw new ModuleDownloadRefusal('the zip holds an encrypted file (' . $path . ')');
                $opsys = 0;
                $attributes = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attributes) && $opsys === \ZipArchive::OPSYS_UNIX) {
                    $type = ($attributes >> 16) & 0xF000;
                    if ($type !== 0 && $type !== 0x8000 && $type !== 0x4000) {
                        throw new ModuleDownloadRefusal('the zip holds a link or a special file (' . $path . ')');
                    }
                    if ($type !== 0 && ($type === 0x4000) !== ($kind === 'dir')) {
                        throw new ModuleDownloadRefusal('the zip\'s entry ' . $path . ' is not what its name says');
                    }
                }
                if ($kind === 'dir') {
                    if ($stat['size'] !== 0) throw new ModuleDownloadRefusal('the zip\'s folder ' . $path . ' holds data');
                    continue;
                }
                $total += $stat['size'];
                if ($stat['size'] < 0 || $total > self::UNPACKED_BYTES) {
                    throw new ModuleDownloadRefusal('the zip unpacks to more than ' . intdiv(self::UNPACKED_BYTES, 1048576) . ' MB');
                }
                $plan[] = [$i, $kind, $path, $stat['size'], $stat['crc']];
            }
            $codeFound = array_column(array_filter($plan, static fn (array $item): bool => $item[1] === 'code'), 2);
            foreach (array_keys($listed) as $path) {
                if (!\in_array($path, $codeFound, true)) throw new ModuleDownloadRefusal('the zip lacks ' . $path . ', which the compatible list names');
            }
            $staged = [];
            $written = 0;
            foreach ($plan as [$index, $kind, $path, $size, $crc]) {
                if ($kind === 'doc') continue;
                $target = $stage . '/' . $path;
                if (!self::makeFolder(\dirname($target))) throw new ModuleDownloadRefusal('the modules folder could not be used to unpack in');
                $in = $zip->getStreamIndex($index);
                $out = self::quietly(static fn () => fopen($target, 'xb'));
                if (!\is_resource($in) || !\is_resource($out)) throw new ModuleDownloadRefusal('the zip\'s file ' . $path . ' cannot be read');
                $sum = hash_init('crc32b');
                $got = 0;
                $failed = null;
                while (!feof($in)) {
                    $chunk = fread($in, 65536);
                    if (!\is_string($chunk)) { $failed = 'cannot be read'; break; }
                    $got += \strlen($chunk);
                    $written += \strlen($chunk);
                    if ($got > $size || $written > self::UNPACKED_BYTES) { $failed = 'unpacks to more than the zip says'; break; }
                    hash_update($sum, $chunk);
                    if (self::quietly(static fn () => fwrite($out, $chunk)) !== \strlen($chunk)) { $failed = 'could not be written'; break; }
                }
                fclose($in);
                fclose($out);
                if ($failed === null && ($got !== $size || hexdec(hash_final($sum)) !== $crc)) $failed = 'is damaged';
                if ($failed !== null) throw new ModuleDownloadRefusal('the zip\'s file ' . $path . ' ' . $failed);
                if ($kind === 'code') {
                    $contents = file_get_contents($target);
                    if ($contents === false || !hash_equals($listed[$path], hash('sha256', str_replace("\r\n", "\n", $contents)))) {
                        throw new ModuleDownloadRefusal($path . ' is not the file the compatible list vouches for');
                    }
                }
                $staged[$path] = $target;
            }
            if (!isset($staged['modules/' . $module . '.php'])) throw new ModuleDownloadRefusal('the zip does not hold modules/' . $module . '.php');
            ksort($staged);
            return $staged;
        } finally {
            $zip->close();
        }
    }

    /**
     * What one name in the zip is: ['dir', path] for a folder the game's layout has, ['code', path] for a PHP file the
     * list names, ['asset', path] for an image or text file under assets/<module>/, ['doc', path] for a file under
     * docs/<module>/. Anything else is refused.
     * @param array<string, string> $listed
     * @return array{0: string, 1: string}
     */
    private static function classify(string $name, string $module, array $listed): array
    {
        $dir = str_ends_with($name, '/');
        $path = $dir ? substr($name, 0, -1) : $name;
        if (\strlen($path) > 200 || preg_match('#\A[A-Za-z0-9_][A-Za-z0-9._-]*(?:/[A-Za-z0-9_][A-Za-z0-9._-]*)*\z#', $path) !== 1) {
            throw new ModuleDownloadRefusal('the zip holds a name that is not a plain relative path');
        }
        $parts = explode('/', $path);
        $root = $parts[0];
        if (!\in_array($root, ['modules', 'assets', 'docs'], true)) {
            throw new ModuleDownloadRefusal('the zip holds a file outside modules/ and assets/ (' . $path . ')');
        }
        if ($dir) {
            $fine = \count($parts) === 1 || ($root === 'modules' && ($parts[1] === 'lib' || $parts[1] === $module))
                || ($root !== 'modules' && $parts[1] === $module);
            if (!$fine) throw new ModuleDownloadRefusal('the zip holds a folder outside the module\'s own (' . $path . ')');
            return ['dir', $path];
        }
        if ($root === 'modules') {
            if (!isset($listed[$path])) throw new ModuleDownloadRefusal('the zip holds ' . $path . ', which the compatible list does not name for ' . $module);
            return ['code', $path];
        }
        if (\count($parts) < 3 || $parts[1] !== $module) {
            throw new ModuleDownloadRefusal('the zip holds ' . $path . ', outside the folder ' . $root . '/' . $module);
        }
        if ($root === 'docs') return ['doc', $path];
        foreach (\array_slice($parts, 2, -1) as $folder) {
            if (preg_match('/\A[A-Za-z0-9_-]+\z/', $folder) !== 1) throw new ModuleDownloadRefusal('the zip holds a folder name that is not plain (' . $path . ')');
        }
        if (preg_match('/\A[A-Za-z0-9_-]+(?:\.(?:webp|png|jpe?g|gif|txt|md))?\z/', (string)end($parts)) !== 1) {
            throw new ModuleDownloadRefusal('the zip holds an asset that is not an image or a text file (' . $path . ')');
        }
        return ['asset', $path];
    }

    /**
     * Before anything is moved: no target is a link or a folder, none of the folders on the way is a link, a PHP file
     * already on disk refuses an install, and the folders that will receive files can be written.
     * @param array<string, string> $staged
     */
    private static function checkTargets(string $root, string $module, array $staged, bool $replace): void
    {
        foreach (array_keys($staged) as $path) {
            $parts = explode('/', $path);
            $here = $root . '/' . $parts[0];
            $writable = is_dir($here) ? $here : null;
            foreach (\array_slice($parts, 1, -1) as $part) {
                $here .= '/' . $part;
                if (is_link($here) || (file_exists($here) && !is_dir($here))) {
                    throw new ModuleDownloadRefusal($path . ' would go through a link or a file where a folder belongs');
                }
                if (is_dir($here)) $writable = $here;
            }
            $dest = $root . '/' . $path;
            if (is_link($dest) || is_dir($dest)) throw new ModuleDownloadRefusal($path . ' is a link or a folder on this server, so it is not replaced');
            if (!$replace && str_starts_with($path, 'modules/') && file_exists($dest)) {
                throw new ModuleDownloadRefusal('the module is already on disk (' . $path . ' exists)');
            }
            $folder = file_exists($dest) ? \dirname($dest) : ($writable ?? $root);
            if (!is_writable($folder)) {
                throw new ModuleDownloadRefusal(str_starts_with($path, 'assets/') ? 'the assets folder is not writable by the web server' : 'the modules folder is not writable by the web server');
            }
        }
    }

    /**
     * Move the staged files into the game folder. A file that is there is first moved into the work folder's backup; any
     * failure puts every file back and removes the folders made, and throws.
     * @param array<string, string> $staged
     * @return list<string>
     */
    private static function place(string $root, string $work, array $staged): array
    {
        $moved = [];
        $made = [];
        try {
            foreach ($staged as $path => $from) {
                $dest = $root . '/' . $path;
                self::makeFolders($root, \dirname($path), $made);
                $backup = null;
                if (file_exists($dest)) {
                    $backup = $work . '/backup-' . \count($moved);
                    if (self::quietly(static fn () => rename($dest, $backup)) !== true) throw new \RuntimeException('backup');
                }
                $moved[] = [$dest, $backup, false];
                if (self::quietly(static fn () => rename($from, $dest)) !== true) throw new \RuntimeException('move');
                $moved[\count($moved) - 1][2] = true;
            }
        } catch (\RuntimeException) {
            foreach (array_reverse($moved) as [$dest, $backup, $placed]) {
                if ($placed) self::quietly(static fn () => unlink($dest));
                if ($backup !== null) self::quietly(static fn () => rename($backup, $dest));
            }
            foreach (array_reverse($made) as $folder) self::quietly(static fn () => rmdir($folder));
            throw new ModuleDownloadRefusal('a file could not be moved into place, so nothing was changed');
        }
        $names = array_keys($staged);
        sort($names);
        return $names;
    }

    /**
     * Make the folders of $relative under $root that are missing, noting each one made.
     * @param list<string> $made
     */
    private static function makeFolders(string $root, string $relative, array &$made): void
    {
        $here = $root;
        foreach (explode('/', $relative) as $part) {
            $here .= '/' . $part;
            if (is_dir($here)) continue;
            if (self::quietly(static fn () => mkdir($here, 0755)) !== true) throw new \RuntimeException('folder');
            $made[] = $here;
        }
    }

    private static function makeFolder(string $path): bool
    {
        return is_dir($path) || self::quietly(static fn () => mkdir($path, 0700, true)) === true;
    }

    /** A new work folder inside modules/, after removing one a crash left more than an hour ago. */
    private static function workFolder(string $modules): string
    {
        foreach (glob($modules . '/' . self::WORK_PREFIX . '*', GLOB_ONLYDIR) ?: [] as $old) {
            $time = filemtime($old);
            if (!is_link($old) && $time !== false && $time < time() - 3600) self::remove($old);
        }
        $work = $modules . '/' . self::WORK_PREFIX . bin2hex(random_bytes(8));
        if (self::quietly(static fn () => mkdir($work, 0700)) !== true) throw new ModuleDownloadRefusal('the modules folder is not writable by the web server');
        return $work;
    }

    /**
     * Remove a work folder and all it holds, never following a link. It refuses any path that is not a folder this class
     * makes: a name with the work prefix, directly inside a folder called modules, with no ".." in it. Everything below it
     * is removed only while it stays inside that folder.
     */
    private static function remove(string $path): void
    {
        if (!str_starts_with(basename($path), self::WORK_PREFIX) || basename(dirname($path)) !== 'modules' || str_contains($path, '..')) return;
        self::removeBelow($path, $path);
    }

    /** Remove $path, which must be $top or inside it, and what it holds. */
    private static function removeBelow(string $path, string $top): void
    {
        if ($path !== $top && !str_starts_with($path, $top . '/')) return;
        if (is_link($path) || is_file($path)) {
            self::quietly(static fn () => unlink($path));
            return;
        }
        if (!is_dir($path)) return;
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') self::removeBelow($path . '/' . $entry, $top);
        }
        self::quietly(static fn () => rmdir($path));
    }

    /**
     * Run a file call with PHP's warnings caught here, as the game's error handler would turn each into an exception.
     * @template T
     * @param callable(): T $call
     * @return T
     */
    private static function quietly(callable $call): mixed
    {
        set_error_handler(static fn (int $severity, string $message): bool => true);
        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }
}
