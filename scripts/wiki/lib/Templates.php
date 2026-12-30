<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * The hand-kept wikitext files in scripts/wiki/templates/: the templates and the category pages the generated pages
 * rely on. A file's name gives its title: the first underscore is the namespace's colon and the others are spaces
 * (Template_LoGD_monster.wiki is Template:LoGD monster).
 */
final class Templates
{
    /** The namespaces a file may be in, which are the ones the wiki's bots share. */
    private const array NAMESPACES = ['Template', 'Category'];

    /**
     * @return list<Page>
     */
    public static function load(string $folder): array
    {
        $files = glob($folder . '/*.wiki');
        if ($files === false || $files === []) {
            throw new \RuntimeException('There are no template files in ' . $folder . '.');
        }
        sort($files);
        $pages = [];
        foreach ($files as $file) {
            $title = self::titleOf(basename($file));
            $text = (string) file_get_contents($file);
            $pages[] = new Page($title, $text, str_starts_with($title, 'Template:') ? 'template' : 'category');
        }
        return $pages;
    }

    public static function titleOf(string $fileName): string
    {
        if (preg_match('/\A(' . implode('|', self::NAMESPACES) . ')_(LoGD(?:_[A-Za-z0-9\']+)*)\.wiki\z/', $fileName, $m) !== 1) {
            throw new \RuntimeException($fileName . ' is not a template or category file for the game (Template_LoGD_..., Category_LoGD_...).');
        }
        return $m[1] . ':' . str_replace('_', ' ', $m[2]);
    }
}
