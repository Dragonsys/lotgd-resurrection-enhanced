<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * Names that are unique on the wiki. Two creatures can share a name (the seed has two called Loneliness, at levels 17
 * and 18), and a page title or an uploaded file name must be one thing only.
 *
 * @phpstan-import-type Creature from Source
 */
final class Naming
{
    /**
     * The name each creature goes by on the wiki, by creature id: the game's name, with the level added in brackets
     * when another creature has the same name, and the id as well when the level is the same too.
     *
     * @param list<Creature> $creatures
     * @return array<int, string>
     */
    public static function creatures(array $creatures): array
    {
        $byName = [];
        foreach ($creatures as $c) {
            $byName[mb_strtolower(Wikitext::titlePart($c['name']))][] = $c;
        }
        $names = [];
        foreach ($byName as $same) {
            if (count($same) === 1) {
                $names[$same[0]['id']] = $same[0]['name'];
                continue;
            }
            $levels = [];
            foreach ($same as $c) {
                $levels[$c['level']] = ($levels[$c['level']] ?? 0) + 1;
            }
            foreach ($same as $c) {
                $names[$c['id']] = $c['name'] . ' (level ' . $c['level'] . (($levels[$c['level']] ?? 0) > 1 ? ', no. ' . $c['id'] : '') . ')';
            }
        }
        return $names;
    }

    /**
     * The creatures whose name another creature shares, grouped by that name: the pages that need a list of the
     * choices.
     *
     * @param list<Creature> $creatures
     * @return array<string, list<Creature>> the shared name => its creatures, in the order given
     */
    public static function shared(array $creatures): array
    {
        $groups = [];
        foreach ($creatures as $c) {
            $groups[mb_strtolower(Wikitext::titlePart($c['name']))][] = $c;
        }
        $out = [];
        foreach ($groups as $same) {
            if (count($same) > 1) {
                $out[$same[0]['name']] = $same;
            }
        }
        return $out;
    }
}
