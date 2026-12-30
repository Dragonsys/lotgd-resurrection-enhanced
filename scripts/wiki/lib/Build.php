<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * Puts the whole build together: reads the data, builds every page family, adds the templates and the portrait
 * uploads, and checks that no two pages share a title. The result is in memory; Manifest::write() puts it on disk.
 */
final class Build
{
    /**
     * @return array{pages: list<Page>, uploads: list<array{source: string, name: string, kind: string, description: string, licence: string}>, version: string, counts: array<string, int>}
     */
    public static function run(Source $source, string $root): array
    {
        $creatures = $source->creatures();
        $weapons = $source->weapons();
        $armor = $source->armor();
        $masters = $source->masters();
        $mounts = $source->mounts();
        $companions = $source->companions();
        $titles = $source->titles();
        $experience = $source->experience(ReferencePages::EXPERIENCE_KILLS);
        $uploads = Uploads::plan($root, $creatures, $masters, $mounts, $source->roadMonsters());

        $pages = array_merge(
            Templates::load(__DIR__ . '/../templates'),
            MonsterPages::build($creatures, $source->dragon(), $uploads->creatureImages(), $uploads->dragonImage()),
            GearPages::build($weapons, $armor),
            PeoplePages::masters($masters, $experience, $uploads->masterImages()),
            [
                PeoplePages::mounts($mounts, $uploads->mountImages()),
                PeoplePages::companions($companions),
                ReferencePages::titles($titles),
                ReferencePages::experience($experience),
            ],
        );
        self::assertUnique($pages);
        usort($pages, static fn (Page $a, Page $b): int => strcmp($a->title, $b->title));
        return [
            'pages' => $pages, 'uploads' => $uploads->uploads(), 'version' => $source->gameVersion(),
            'counts' => [
                'creatures' => count($creatures), 'weapons' => count($weapons), 'armor' => count($armor), 'masters' => count($masters),
                'mounts' => count($mounts), 'companions' => count($companions), 'titles' => count($titles),
                'pages' => count($pages), 'uploads' => count($uploads->uploads()),
            ],
        ];
    }

    /**
     * Two pages with one title would overwrite each other on the wiki (the first letter of a title is case-blind).
     *
     * @param list<Page> $pages
     */
    public static function assertUnique(array $pages): void
    {
        $seen = [];
        foreach ($pages as $page) {
            $key = $page->key();
            if (isset($seen[$key])) {
                throw new \RuntimeException('Two generated pages would have the title "' . $page->title . '" (also "' . $seen[$key] . '").');
            }
            $seen[$key] = $page->title;
        }
    }
}
