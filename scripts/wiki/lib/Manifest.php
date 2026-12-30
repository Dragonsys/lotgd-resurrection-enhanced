<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * The record of what a build owns: every page title with its file and checksum, and every upload. The publisher reads
 * only this, so a page that is not listed is never touched, and the same build always gives the same bytes (no dates).
 *
 * @phpstan-import-type Upload from Uploads
 */
final class Manifest
{
    public const string FILE = 'manifest.json';

    /**
     * @param list<Page> $pages
     * @param list<Upload> $uploads
     * @return array<string, mixed>
     */
    public static function create(array $pages, array $uploads, string $gameVersion): array
    {
        $entries = [];
        foreach ($pages as $page) {
            $entries[$page->title] = [
                'title' => $page->title, 'file' => 'pages/' . $page->fileName(), 'family' => $page->family, 'sha256' => $page->sha256(),
            ];
        }
        ksort($entries, SORT_STRING);
        $files = [];
        foreach ($uploads as $upload) {
            $files[$upload['name']] = [
                'name' => $upload['name'], 'source' => $upload['source'], 'kind' => $upload['kind'],
                'description' => 'files/' . self::descriptionFile($upload['name']), 'licence' => $upload['licence'],
            ];
        }
        ksort($files, SORT_STRING);
        return [
            'generator' => 'scripts/wiki/build.php', 'game_version' => $gameVersion, 'wiki_namespace' => Wikitext::WIKI_NS,
            'pages' => array_values($entries), 'uploads' => array_values($files),
        ];
    }

    /** The text file that holds an upload's description. */
    public static function descriptionFile(string $wikiName): string
    {
        return Wikitext::slug($wikiName) . '-' . sprintf('%08x', crc32($wikiName)) . '.txt';
    }

    /**
     * Writes the build into $out: pages/, files/ and the manifest. A folder that already holds something else is
     * refused; one that holds an earlier build is emptied of that build's files first, so a page that no longer
     * exists does not stay behind.
     *
     * @param list<Page> $pages
     * @param list<Upload> $uploads
     */
    public static function write(string $out, array $pages, array $uploads, string $gameVersion): void
    {
        if (file_exists($out) && !is_dir($out)) {
            throw new \RuntimeException($out . ' is not a folder.');
        }
        if (is_dir($out)) {
            $entries = array_values(array_diff(scandir($out) ?: [], ['.', '..']));
            if ($entries !== [] && !in_array(self::FILE, $entries, true)) {
                throw new \RuntimeException($out . ' is not empty and holds no earlier build (no ' . self::FILE . '). Choose another folder.');
            }
            foreach (['pages', 'files'] as $sub) {
                foreach (glob($out . '/' . $sub . '/*') ?: [] as $old) {
                    if (is_file($old)) {
                        unlink($old);
                    }
                }
            }
        }
        foreach (['', '/pages', '/files'] as $sub) {
            if (!is_dir($out . $sub) && !mkdir($out . $sub, 0775, true)) {
                throw new \RuntimeException('Cannot create ' . $out . $sub . '.');
            }
        }
        foreach ($pages as $page) {
            file_put_contents($out . '/pages/' . $page->fileName(), $page->text);
        }
        foreach ($uploads as $upload) {
            file_put_contents($out . '/files/' . self::descriptionFile($upload['name']), $upload['description']);
        }
        file_put_contents(
            $out . '/' . self::FILE,
            json_encode(self::create($pages, $uploads, $gameVersion), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n",
        );
    }
}
