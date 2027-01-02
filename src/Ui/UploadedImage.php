<?php
declare(strict_types=1);

namespace Resurrection\Ui;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

use Resurrection\Game\ModuleDeclaration;

require_once __DIR__ . '/../Game/ModuleDeclaration.php';

/**
 * The pictures staff upload in the grotto (maintenance task 153, issue #223): a forest creature's, a training master's, a
 * mount's, and what a module's own editors take (a road monster's and a village's banner, the Villages module's). This class
 * checks a file, re-encodes it and keeps it; it knows nothing of the editors (lib/image_upload.php draws their forms and
 * asks their questions) and nothing of the game's tables.
 *
 * What is accepted. A PNG or a WebP, told by what is in the file (its first bytes, its structure and what getimagesize()
 * and GD make of it), never by its name or the type the browser sent. At most MAX_BYTES; a portrait 64 to 2048 pixels each
 * way, a banner 600 to 4096 wide and 200 to 2048 high, checked from the header before the picture is decoded.
 *
 * What is kept. Never the upload itself. GD decodes it, the middle of it is cut to the shape (a portrait 600:657, a banner
 * 3:1) and scaled to the size (600x657, 1200x400), and a fresh WebP is written from the pixels: no metadata, no extra chunk
 * and no byte after the end of the picture survives, whatever the file held. The WebP is at most OUTPUT_BYTES, the size the
 * game's art lookups (Art::moduleFile()) allow, so the quality starts at FIRST_QUALITY and steps down until it fits.
 *
 * Where. assets/uploads/<kind>/<id>.webp, the kind one of the game's own (creature, master and mount,
 * ModuleDeclaration::CORE_UPLOAD_KINDS) or one a module that is on declares in its `upload_kinds`, each `<module>-<word>`
 * (maintenance task 175, issue #281; ModuleDeclaration::uploadKinds(), validKind()), and the id a positive whole number:
 * the name never comes from the uploaded file's. Any other kind is refused whole: nothing is written, found or served for it. A
 * picture waiting for a yes to replace the one in use is <id>.pending-<account>.webp beside it, and goes after an hour
 * (PENDING_SECONDS). A file is written to a temporary name in its own folder and renamed into place. assets/uploads/.htaccess
 * serves the folder's .webp files and nothing else. Uploads are not part of the game's code or art, are never tracked or
 * packaged, and stay when the game is upgraded.
 */
final class UploadedImage
{
    public const string FOLDER = 'assets/uploads';
    public const int MAX_BYTES = 2097152;
    public const int OUTPUT_BYTES = 409600;
    public const int PENDING_SECONDS = 3600;
    public const int FIRST_QUALITY = 86;
    public const int QUALITY_STEP = 8;
    public const int LAST_QUALITY = 30;

    public const string PORTRAIT = 'portrait';
    public const string BANNER = 'banner';
    /** Each shape: the stored size, and the least and most pixels an upload may have each way. */
    public const array SHAPES = [
        self::PORTRAIT => ['width' => 600, 'height' => 657, 'min_width' => 64, 'max_width' => 2048, 'min_height' => 64, 'max_height' => 2048],
        self::BANNER => ['width' => 1200, 'height' => 400, 'min_width' => 600, 'max_width' => 4096, 'min_height' => 200, 'max_height' => 2048],
    ];

    private static ?string $root = null;
    /** @var list<string>|null the kinds the modules declare, when a test names them; null asks the game's module loader */
    private static ?array $moduleKinds = null;
    /** @var array<string, array{path: string, src: string, width: int, height: int}|null> */
    private static array $found = [];

    /** The folder the uploads are in. Another one only for the tests (setRoot()). */
    public static function root(): string
    {
        return self::$root ?? \dirname(__DIR__, 2) . '/assets/uploads';
    }

    /** Uses another folder as assets/uploads (the tests), or the game's own again with null. */
    public static function setRoot(?string $root): void
    {
        self::$root = $root === null ? null : \rtrim($root, '/');
        self::$found = [];
    }

    /**
     * Uses this list as the kinds the modules declare (the tests), or asks the game's module loader again with null.
     *
     * @param list<mixed>|null $kinds
     */
    public static function setModuleKinds(?array $kinds): void
    {
        self::$moduleKinds = $kinds === null ? null : \array_values(\array_filter($kinds, 'is_string'));
        self::$found = [];
    }

    /**
     * The kinds the modules that are on declare. The game's module loader is not there in every context that reads a picture
     * (a unit test of the class alone), and without a database no module declares one.
     *
     * @return list<string>
     */
    private static function moduleKinds(): array
    {
        if (self::$moduleKinds !== null) { return self::$moduleKinds; }
        if (!\function_exists('resurrection_module_upload_kinds')) { return []; }
        try { return \resurrection_module_upload_kinds(); } catch (\RuntimeException) { return []; }
    }

    /** Forgets what was found so far in this request (after a change, and in the tests). */
    public static function reset(): void
    {
        self::$found = [];
    }

    /** Whether this PHP has what the upload needs: GD that reads PNG and WebP and writes WebP. */
    public static function available(): bool
    {
        if (!\extension_loaded('gd') || !\function_exists('imagewebp') || !\function_exists('imagecreatefromwebp') || !\function_exists('imagecreatefrompng')) { return false; }
        $info = \gd_info();
        return !empty($info['WebP Support']) && !empty($info['PNG Support']);
    }

    /** Whether a file for this kind can be written: its folder is there and writable, or can be made in a writable assets/uploads. */
    public static function writable(string $kind): bool
    {
        if (!self::validKind($kind)) { return false; }
        $dir = self::root() . '/' . $kind;
        if (\is_dir($dir)) { return \is_writable($dir); }
        return \is_dir(self::root()) && \is_writable(self::root());
    }

    /**
     * Whether $kind is a folder this class keeps pictures in: a kind of the game's own, or one that a module that is on
     * declares. The shape is checked first, so a name with a slash, a dot or a capital is never one.
     */
    public static function validKind(string $kind): bool
    {
        if (\preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $kind) !== 1) { return false; }
        return \in_array($kind, ModuleDeclaration::CORE_UPLOAD_KINDS, true) || \in_array($kind, self::moduleKinds(), true);
    }

    /** The id as a whole number above 0 (an int, or its digits), or null. */
    public static function validId(mixed $id): ?int
    {
        if (\is_int($id)) { $id = (string)$id; }
        if (!\is_string($id) || \preg_match('/\A[1-9][0-9]{0,9}\z/', $id) !== 1) { return null; }
        return (int)$id;
    }

    /** assets/uploads/<kind>/<id>.webp, relative to the game's folder, or null for a kind or an id that is not valid. */
    public static function path(string $kind, mixed $id): ?string
    {
        $n = self::validId($id);
        return $n === null || !self::validKind($kind) ? null : self::FOLDER . '/' . $kind . '/' . $n . '.webp';
    }

    /** The file of a path this class gave (assets/uploads/<kind>/<id>.webp, or a pending one) in the uploads folder, or null for any other. */
    public static function locate(string $path): ?string
    {
        if (\preg_match('#\A' . \preg_quote(self::FOLDER, '#') . '/([a-z0-9]+(?:-[a-z0-9]+)*)/([1-9][0-9]{0,9})(?:\.pending-[1-9][0-9]{0,9})?\.webp\z#', $path, $match) !== 1 || !self::validKind($match[1])) { return null; }
        return self::root() . \substr($path, \strlen(self::FOLDER));
    }

    /**
     * The picture kept for a thing, or null when there is none or the file is not one the game would show (not a plain
     * file, over OUTPUT_BYTES, not a WebP by its contents): its path, its address with ?v= (a version that changes with
     * the file) and its size.
     *
     * @return array{path: string, src: string, width: int, height: int}|null
     */
    public static function find(string $kind, mixed $id): ?array
    {
        $path = self::path($kind, $id);
        return $path === null ? null : self::describe($path);
    }

    /**
     * The picture waiting to replace a thing's, as an account uploaded it, or null.
     *
     * @return array{path: string, src: string, width: int, height: int}|null
     */
    public static function pending(string $kind, mixed $id, int $account): ?array
    {
        $n = self::validId($id);
        if ($n === null || !self::validKind($kind) || $account < 1) { return null; }
        return self::describe(self::FOLDER . '/' . $kind . '/' . $n . '.pending-' . $account . '.webp');
    }

    /**
     * The picture kept at a path this class gave (assets/uploads/<kind>/<id>.webp), or null.
     *
     * @return array{path: string, src: string, width: int, height: int}|null
     */
    public static function findPath(string $path): ?array
    {
        return self::describe($path);
    }

    /** @return array{path: string, src: string, width: int, height: int}|null */
    private static function describe(string $path): ?array
    {
        $file = self::locate($path);
        if ($file === null) { return null; }
        if (\array_key_exists($file, self::$found)) { return self::$found[$file]; }
        $result = null;
        if (\is_file($file) && !\is_link($file) && \is_readable($file)) {
            $size = \filesize($file);
            $info = $size !== false && $size > 0 && $size <= self::OUTPUT_BYTES ? self::imageSize($file) : null;
            $hash = $info === null ? false : \hash_file('sha256', $file);
            if ($info !== null && $info[2] === \IMAGETYPE_WEBP && $info[0] > 0 && $info[1] > 0 && $hash !== false) {
                $result = ['path' => $path, 'src' => $path . '?v=' . \substr($hash, 0, 12), 'width' => $info[0], 'height' => $info[1]];
            }
        }
        return self::$found[$file] = $result;
    }

    /** @return array<int|string, mixed>|null */
    private static function imageSize(string $file): ?array
    {
        try { $info = @\getimagesize($file); } catch (\Throwable) { return null; }
        return \is_array($info) ? $info : null;
    }

    /**
     * A request's uploaded file, checked and turned into the WebP to keep (check()), or the reason it is refused. The file
     * must have come in through PHP's own upload.
     *
     * @param array<array-key, mixed> $upload one entry of $_FILES
     * @return array{ok: true, data: string}|array{ok: false, error: string}
     */
    public static function receive(array $upload, string $shape): array
    {
        $codes = [
            \UPLOAD_ERR_INI_SIZE => 'The file is bigger than this server accepts.',
            \UPLOAD_ERR_FORM_SIZE => 'The file is bigger than this server accepts.',
            \UPLOAD_ERR_PARTIAL => 'The file arrived only in part. Please try again.',
            \UPLOAD_ERR_NO_FILE => 'No file was chosen.',
            \UPLOAD_ERR_NO_TMP_DIR => 'The server has no place to keep an upload for now.',
            \UPLOAD_ERR_CANT_WRITE => 'The server could not keep the upload.',
            \UPLOAD_ERR_EXTENSION => 'The server stopped the upload.',
        ];
        $error = $upload['error'] ?? \UPLOAD_ERR_NO_FILE;
        if (!\is_int($error) || !isset($upload['tmp_name']) || !\is_string($upload['tmp_name'])) { return ['ok' => false, 'error' => 'The upload is not one this page can read.']; }
        if ($error !== \UPLOAD_ERR_OK) { return ['ok' => false, 'error' => $codes[$error] ?? 'The upload failed.']; }
        if (!\is_uploaded_file($upload['tmp_name'])) { return ['ok' => false, 'error' => 'The upload is not one this page can read.']; }
        return self::check($upload['tmp_name'], $shape);
    }

    /**
     * A file on the disk, checked and turned into the WebP to keep: the reason it is refused, or the bytes of a fresh WebP of
     * the shape's size. See the class's description for the rules.
     *
     * @return array{ok: true, data: string}|array{ok: false, error: string}
     */
    public static function check(string $file, string $shape): array
    {
        $rule = self::SHAPES[$shape] ?? null;
        if ($rule === null) { return self::refuse('That kind of picture is not one the game keeps.'); }
        if (!self::available()) { return self::refuse('This server cannot read and write the pictures: PHP needs GD with PNG and WebP.'); }
        $size = @\filesize($file);
        if ($size === false || $size < 1) { return self::refuse('The file is empty.'); }
        if ($size > self::MAX_BYTES) { return self::refuse('The file is bigger than ' . (self::MAX_BYTES / 1048576) . ' MB.'); }
        $bytes = self::readBounded($file, self::MAX_BYTES + 1);
        if ($bytes === false || \strlen($bytes) !== $size) { return self::refuse('The file could not be read.'); }
        $type = self::kind($bytes);
        if ($type === null) { return self::refuse('Only PNG and WebP pictures are accepted. This file is neither, whatever its name says.'); }
        if (!self::whole($bytes, $type)) { return self::refuse('The file is cut short or damaged, so it cannot be used.'); }
        $info = self::imageSize($file);
        if ($info === null || $info[2] !== ($type === 'png' ? \IMAGETYPE_PNG : \IMAGETYPE_WEBP)) { return self::refuse('The file is not a picture this server can read.'); }
        [$width, $height] = [(int)$info[0], (int)$info[1]];
        if ($width < $rule['min_width'] || $height < $rule['min_height']) {
            return self::refuse(\sprintf('The picture is %d by %d pixels; it must be at least %d wide and %d high.', $width, $height, $rule['min_width'], $rule['min_height']));
        }
        if ($width > $rule['max_width'] || $height > $rule['max_height']) {
            return self::refuse(\sprintf('The picture is %d by %d pixels; it may be at most %d wide and %d high.', $width, $height, $rule['max_width'], $rule['max_height']));
        }
        if (!self::roomToDecode($width, $height, $rule['width'], $rule['height'])) { return self::refuse('The picture is too big for this server to work on.'); }
        $source = null;
        try {
            $source = $type === 'png' ? @\imagecreatefrompng($file) : @\imagecreatefromwebp($file);
        } catch (\Throwable) {
            $source = false;
        }
        if (!$source instanceof \GdImage) { return self::refuse('The picture could not be read. An animated WebP, or a damaged file, is not accepted.'); }
        $data = self::encode($source, $width, $height, $rule['width'], $rule['height']);
        if ($data === null) { return self::refuse('The picture could not be made small enough.'); }
        return ['ok' => true, 'data' => $data];
    }

    /** @return array{ok: false, error: string} */
    private static function refuse(string $error): array
    {
        return ['ok' => false, 'error' => $error];
    }

    /** 'png' or 'webp' by the file's first bytes, or null. */
    private static function kind(string $bytes): ?string
    {
        if (\strncmp($bytes, "\x89PNG\r\n\x1a\n", 8) === 0) { return 'png'; }
        if (\strlen($bytes) >= 12 && \strncmp($bytes, 'RIFF', 4) === 0 && \substr($bytes, 8, 4) === 'WEBP') { return 'webp'; }
        return null;
    }

    /**
     * Whether the file is whole: a PNG's chunks run unbroken from the header to IEND, a WebP's RIFF size fits in the file. A
     * file with bytes after its end is whole (they are never kept); one cut short is not.
     */
    private static function whole(string $bytes, string $type): bool
    {
        $length = \strlen($bytes);
        if ($type === 'webp') {
            $riff = \unpack('V', \substr($bytes, 4, 4));
            return \is_array($riff) && $riff[1] >= 4 && $riff[1] + 8 <= $length;
        }
        $at = 8;
        $first = true;
        while ($at + 12 <= $length) {
            $chunk = \unpack('N', \substr($bytes, $at, 4));
            if (!\is_array($chunk)) { return false; }
            $size = $chunk[1];
            $name = \substr($bytes, $at + 4, 4);
            if ($first && ($name !== 'IHDR' || $size !== 13)) { return false; }
            $first = false;
            if ($at + 12 + $size > $length) { return false; }
            if ($name === 'IEND') { return true; }
            $at += 12 + $size;
        }
        return false;
    }

    /** Whether the memory limit leaves room for the picture and its copy: GD holds four bytes a pixel. */
    private static function roomToDecode(int $width, int $height, int $targetWidth, int $targetHeight): bool
    {
        $limit = (string)\ini_get('memory_limit');
        if ($limit === '' || (int)$limit === -1) { return true; }
        $number = (int)$limit;
        $bytes = match (\strtolower(\substr($limit, -1))) { 'g' => $number * 1073741824, 'm' => $number * 1048576, 'k' => $number * 1024, default => $number };
        if ($bytes <= 0) { return true; }
        $need = ($width * $height + $targetWidth * $targetHeight) * 4 + 4194304;
        return $need < $bytes - \memory_get_usage();
    }

    /** The middle of the picture, in the shape's proportions and size, as a WebP at most OUTPUT_BYTES, or null. */
    private static function encode(\GdImage $source, int $width, int $height, int $targetWidth, int $targetHeight): ?string
    {
        if (!\imageistruecolor($source)) { \imagepalettetotruecolor($source); }
        $sx = 0;
        $sy = 0;
        $cw = $width;
        $ch = $height;
        if ($width * $targetHeight > $height * $targetWidth) {
            $cw = \max(1, \intdiv($height * $targetWidth + \intdiv($targetHeight, 2), $targetHeight));
            $sx = \intdiv($width - $cw, 2);
        } else {
            $ch = \max(1, \intdiv($width * $targetHeight + \intdiv($targetWidth, 2), $targetWidth));
            $sy = \intdiv($height - $ch, 2);
        }
        $cw = \min($cw, $width);
        $ch = \min($ch, $height);
        $target = \imagecreatetruecolor($targetWidth, $targetHeight);
        if ($target === false) { return null; }
        \imagealphablending($target, false);
        \imagesavealpha($target, true);
        $clear = \imagecolorallocatealpha($target, 0, 0, 0, 127);
        if ($clear === false) { return null; }
        \imagefill($target, 0, 0, $clear);
        \imagecopyresampled($target, $source, 0, 0, $sx, $sy, $targetWidth, $targetHeight, $cw, $ch);
        for ($quality = self::FIRST_QUALITY; $quality >= self::LAST_QUALITY; $quality -= self::QUALITY_STEP) {
            $data = '';
            \ob_start();
            try {
                $done = \imagewebp($target, null, $quality);
            } finally {
                $data = (string)\ob_get_clean();
            }
            if ($done && $data !== '' && \strlen($data) <= self::OUTPUT_BYTES && self::isWebp($data, $targetWidth, $targetHeight)) { return $data; }
        }
        return null;
    }

    private static function isWebp(string $data, int $width, int $height): bool
    {
        try { $info = @\getimagesizefromstring($data); } catch (\Throwable) { return false; }
        return \is_array($info) && $info[2] === \IMAGETYPE_WEBP && $info[0] === $width && $info[1] === $height;
    }

    /** Keeps a WebP (check()'s data) as the thing's picture, replacing the one there. Returns whether it was written. */
    public static function put(string $kind, mixed $id, string $data): bool
    {
        $path = self::path($kind, $id);
        return $path !== null && self::write($path, $data);
    }

    /** Keeps a WebP as the picture an account has waiting to replace the thing's. */
    public static function putPending(string $kind, mixed $id, int $account, string $data): bool
    {
        $n = self::validId($id);
        if ($n === null || !self::validKind($kind) || $account < 1) { return false; }
        self::cleanup($kind);
        return self::write(self::FOLDER . '/' . $kind . '/' . $n . '.pending-' . $account . '.webp', $data);
    }

    /** Makes the waiting picture the thing's. Returns false when none is waiting. */
    public static function promote(string $kind, mixed $id, int $account): bool
    {
        $waiting = self::pending($kind, $id, $account);
        $path = self::path($kind, $id);
        if ($waiting === null || $path === null) { return false; }
        $from = self::locate($waiting['path']);
        $to = self::locate($path);
        $done = $from !== null && $to !== null && @\rename($from, $to);
        self::reset();
        return $done;
    }

    /** Throws the waiting picture away (cancelled, or taken over by another). */
    public static function discard(string $kind, mixed $id, int $account): void
    {
        $n = self::validId($id);
        if ($n === null || !self::validKind($kind) || $account < 1) { return; }
        $file = self::locate(self::FOLDER . '/' . $kind . '/' . $n . '.pending-' . $account . '.webp');
        if ($file !== null && \is_file($file)) { @\unlink($file); }
        self::reset();
    }

    /** Removes a thing's picture and every picture waiting for it. Returns whether the picture itself was there. */
    public static function remove(string $kind, mixed $id): bool
    {
        $n = self::validId($id);
        if ($n === null || !self::validKind($kind)) { return false; }
        $dir = self::root() . '/' . $kind;
        $had = false;
        $file = $dir . '/' . $n . '.webp';
        if (\is_file($file) || \is_link($file)) { $had = @\unlink($file); }
        foreach (self::waiting($dir, (string)$n) as $other) { @\unlink($other); }
        self::reset();
        return $had;
    }

    /** Removes the pictures that have waited longer than PENDING_SECONDS in a kind's folder. Returns how many. */
    public static function cleanup(string $kind, ?int $now = null): int
    {
        if (!self::validKind($kind)) { return 0; }
        $now ??= \time();
        $gone = 0;
        foreach (self::waiting(self::root() . '/' . $kind, '*') as $file) {
            $time = @\filemtime($file);
            if ($time !== false && $now - $time > self::PENDING_SECONDS && @\unlink($file)) { $gone++; }
        }
        self::reset();
        return $gone;
    }

    /** @return list<string> the waiting files of one id, or of every id with '*' */
    private static function waiting(string $dir, string $id): array
    {
        $files = \is_dir($dir) ? \glob($dir . '/' . $id . '.pending-*.webp') : [];
        return \is_array($files) ? $files : [];
    }

    /** Writes a file of the uploads folder through a temporary name in its folder and a rename. */
    private static function write(string $path, string $data): bool
    {
        $file = self::locate($path);
        if ($file === null) { return false; }
        $dir = \dirname($file);
        // Only the kind's folder is made. The uploads folder itself comes with the game, with the .htaccess that keeps it safe to serve.
        if (!\is_dir(self::root())) { return false; }
        if (!\is_dir($dir) && !@\mkdir($dir, 0755) && !\is_dir($dir)) { return false; }
        $temporary = @\tempnam($dir, 'tmp-');
        if ($temporary === false) { return false; }
        $ok = @\file_put_contents($temporary, $data) === \strlen($data);
        // tempnam() makes the file 0600. The picture is served to every visitor, and the web server may run as
        // another user than PHP, so it is made readable by all: 0644, and never writable by anyone but its owner.
        $ok = $ok && @\chmod($temporary, 0644); // NOSONAR: a public picture the web server must be able to read
        $ok = $ok && @\rename($temporary, $file);
        if (!$ok) { @\unlink($temporary); }
        self::reset();
        return $ok;
    }

    /** Reads at most $limit bytes of a file, or false when it cannot be opened or read. */
    private static function readBounded(string $file, int $limit): string|false
    {
        $handle = @\fopen($file, 'rb');
        if ($handle === false) { return false; }
        $bytes = @\stream_get_contents($handle, $limit);
        \fclose($handle);
        return $bytes;
    }
}
