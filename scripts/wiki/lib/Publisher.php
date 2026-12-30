<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * Turns a build's manifest into the commands that publish it with the games-list repository's bot tool
 * (scripts/wiki_bot.php there). It only plans: publish.php runs the commands, and only when I start it.
 *
 * It refuses a title or file name outside the game's own: every page of the build is LoGD:..., Template:LoGD ...
 * or Category:LoGD ..., and every file is called LoGD ... .webp, so a hand-written page of another game can never be
 * written through here.
 *
 * @phpstan-type Command array{kind: string, label: string, args: list<string>}
 */
final class Publisher
{
    /** The order a publish goes in: pictures first, then what the pages use, then the pages. */
    public const array ORDER = ['upload', 'category', 'template', 'page'];

    /**
     * @param array<string, mixed> $manifest the decoded manifest.json
     * @param string $only "all", "uploads", "templates" (templates and categories) or "pages"
     * @return list<Command> the arguments after `php wiki_bot.php --bot NAME`
     */
    public static function plan(array $manifest, string $out, string $only = 'all', bool $replace = false): array
    {
        $version = is_string($manifest['game_version'] ?? null) ? $manifest['game_version'] : '';
        $summary = 'Rebuild from game data ' . $version;
        $commands = [];
        $uploads = is_array($manifest['uploads'] ?? null) ? $manifest['uploads'] : [];
        foreach ($uploads as $upload) {
            if (!is_array($upload) || !is_string($upload['name'] ?? null) || !is_string($upload['source'] ?? null) || !is_string($upload['description'] ?? null)) {
                throw new \RuntimeException('The manifest has an upload that is not complete.');
            }
            self::assertOwnedFile($upload['name']);
            $args = ['upload', self::repo() . '/' . $upload['source'], $upload['name'],
                '--description-file', $out . '/' . $upload['description'], '--summary', 'Upload generated portrait'];
            if ($replace) {
                $args[] = '--replace';
            }
            $commands[] = ['kind' => 'upload', 'label' => 'File:' . $upload['name'], 'args' => $args];
        }
        $pages = is_array($manifest['pages'] ?? null) ? $manifest['pages'] : [];
        foreach ($pages as $page) {
            if (!is_array($page) || !is_string($page['title'] ?? null) || !is_string($page['file'] ?? null)) {
                throw new \RuntimeException('The manifest has a page that is not complete.');
            }
            self::assertOwnedTitle($page['title']);
            $kind = str_starts_with($page['title'], 'Template:') ? 'template' : (str_starts_with($page['title'], 'Category:') ? 'category' : 'page');
            $commands[] = ['kind' => $kind, 'label' => $page['title'], 'args' => ['put', $page['title'], $out . '/' . $page['file'], '--summary', $summary]];
        }
        $wanted = match ($only) {
            'all' => self::ORDER,
            'uploads' => ['upload'],
            'templates' => ['category', 'template'],
            'pages' => ['page'],
            default => throw new \InvalidArgumentException('--only takes all, uploads, templates or pages.'),
        };
        $commands = array_values(array_filter($commands, static fn (array $c): bool => in_array($c['kind'], $wanted, true)));
        usort($commands, static fn (array $a, array $b): int => [array_search($a['kind'], self::ORDER, true), $a['label']] <=> [array_search($b['kind'], self::ORDER, true), $b['label']]);
        return $commands;
    }

    /** The game's folder, which an upload's source path is relative to. */
    public static function repo(): string
    {
        return dirname(__DIR__, 3);
    }

    public static function assertOwnedTitle(string $title): void
    {
        if (preg_match('/\A(LoGD:|Template:LoGD |Category:LoGD)/', $title) !== 1) {
            throw new \RuntimeException('"' . $title . '" is not one of the game\'s pages, and the publisher never writes those.');
        }
    }

    public static function assertOwnedFile(string $name): void
    {
        if (preg_match('/\ALoGD [^\/\\\\#<>\[\]|{}:]+\.webp\z/', $name) !== 1) {
            throw new \RuntimeException('"' . $name . '" is not one of the game\'s file names (LoGD <kind> <name>.webp).');
        }
    }
}
