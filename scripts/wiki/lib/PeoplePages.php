<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * The people and animals a character deals with: the masters (an overview and a page for each), the mounts and the
 * companions.
 *
 * @phpstan-import-type Master from Source
 * @phpstan-import-type Mount from Source
 * @phpstan-import-type Companion from Source
 */
final class PeoplePages
{
    public const string MOUNTS = 'LoGD:Mounts';
    public const string COMPANIONS = 'LoGD:Companions';

    /**
     * @param list<Master> $masters
     * @param array<int, array<int, int>> $experience level => dragon kills => experience
     * @param array<int, string> $images master id => the wiki file name of the portrait
     * @return list<Page>
     */
    public static function masters(array $masters, array $experience, array $images): array
    {
        $titles = [];
        foreach ($masters as $m) {
            $titles[$m['id']] = Wikitext::title('Masters', $m['name']);
        }
        $pages = [];
        $overview = 'A master waits in the training yard for each level from 1 to ' . ($masters === [] ? 0 : max(array_column($masters, 'level')))
            . ". A character who has enough experience can challenge the master of their level, and winning moves the character up one level. "
            . 'The experience needed grows with every dragon kill (see ' . Wikitext::link(ReferencePages::EXPERIENCE, 'the experience table') . ").\n\n"
            . "{| class=\"wikitable\"\n! Portrait !! Level !! Master !! Weapon !! Hit points !! Attack !! Defense !! Experience needed\n";
        foreach ($masters as $m) {
            $needed = $experience[$m['level']][0] ?? null;
            $image = $images[$m['id']] ?? null;
            $overview .= "|-\n| " . ($image === null ? '' : Wikitext::picture($image, 40, $m['name'], $titles[$m['id']])) . ' || ' . $m['level'] . ' || '
                . Wikitext::link($titles[$m['id']], $m['name']) . ' || ' . Wikitext::esc($m['weapon']) . ' || ' . $m['health'] . ' || '
                . $m['attack'] . ' || ' . $m['defense'] . ' || ' . ($needed === null ? '' : Wikitext::number($needed)) . "\n";
            $pages[] = self::masterPage($m, $titles[$m['id']], $image, $needed);
        }
        $overview .= "|}\n\nThe last column is what a character with no dragon kills needs.\n\n"
            . Wikitext::footer('the masters table of a fresh install') . "\n[[Category:LoGD masters]]\n";
        $pages[] = new Page(ReferencePages::MASTERS, $overview, 'master-index');
        return $pages;
    }

    /**
     * @param Master $m
     */
    private static function masterPage(array $m, string $title, ?string $image, ?int $needed): Page
    {
        $defeated = Wikitext::speech($m['lose'], $m['name'], $m['weapon']);
        $victory = Wikitext::speech($m['win'], $m['name'], $m['weapon']);
        $text = Wikitext::template('LoGD master', [
            'name' => $m['name'], 'image' => $image, 'level' => $m['level'], 'weapon' => $m['weapon'], 'health' => $m['health'],
            'attack' => $m['attack'], 'defense' => $m['defense'], 'experience' => $needed === null ? null : Wikitext::number($needed),
            'defeated' => $defeated === '' ? null : $defeated, 'victory' => $victory === '' ? null : $victory,
        ]) . "\n";
        $text .= "'''" . Wikitext::esc($m['name']) . "''' is the master a character trains with at level " . $m['level'] . '. ';
        if ($needed !== null) {
            $text .= 'A character with no dragon kills can challenge ' . Wikitext::esc($m['name']) . ' once they have ' . Wikitext::number($needed) . ' experience; each dragon kill raises that ('
                . 'see ' . Wikitext::link(ReferencePages::EXPERIENCE, 'the experience table') . '). ';
        }
        $text .= "The master's weapon is " . Wikitext::esc($m['weapon'])
            . ', and a fight starts with ' . Wikitext::count($m['health'], 'hit point', 'hit points') . ', ' . $m['attack'] . ' attack and ' . $m['defense'] . ' defense. Winning takes the character to level '
            . ($m['level'] + 1) . ".\n\n" . Wikitext::link(ReferencePages::MASTERS, 'All the masters') . "\n\n"
            . Wikitext::footer('the masters table of a fresh install') . "\n[[Category:LoGD masters]]\n";
        return new Page($title, $text, 'master');
    }

    /**
     * @param list<Mount> $mounts
     * @param array<int, string> $images mount id => the wiki file name of the portrait
     */
    public static function mounts(array $mounts, array $images): Page
    {
        $text = 'A mount comes from the stables and goes into battle with its rider as a buff for a number of rounds. '
            . "Some also give the rider extra forest fights each day.\n\n";
        $text .= "{| class=\"wikitable\"\n! Portrait !! Mount !! Description !! Price !! Extra forest fights a day !! Buff\n";
        foreach ($mounts as $mount) {
            $image = $images[$mount['id']] ?? null;
            $text .= "|-\n| " . ($image === null ? '' : Wikitext::picture($image, 120, $mount['name'])) . ' || ' . Wikitext::esc($mount['name'])
                . ' || ' . Wikitext::esc($mount['description']) . ' || ' . self::price($mount['gold'], $mount['gems']) . ' || ' . $mount['forestFights']
                . ' || ' . Wikitext::esc(self::buff($mount['buff'])) . "\n";
        }
        $text .= "|}\n\n" . Wikitext::footer('the mounts table of a fresh install') . "\n[[Category:LoGD mounts]]\n";
        return new Page(self::MOUNTS, $text, 'mounts');
    }

    /**
     * @param list<Companion> $companions
     */
    public static function companions(array $companions): Page
    {
        $text = "A companion fights beside a character. Companions are hired for gold and gems, and each sells in the place its row names. "
            . "A companion's attack, defense and hit points are a base value plus an amount for every level the player has reached.\n\n";
        foreach ($companions as $c) {
            $text .= '== ' . Wikitext::esc($c['name']) . " ==\n";
            $text .= Wikitext::esc($c['category'] . ($c['description'] === '' ? '' : '. ' . $c['description'])) . "\n\n";
            $text .= "{| class=\"wikitable\"\n! Hit points !! Attack !! Defense !! Abilities !! Price !! Found in\n|-\n| "
                . self::scaled($c['health'], $c['healthPerLevel']) . ' || ' . self::scaled($c['attack'], $c['attackPerLevel']) . ' || '
                . self::scaled($c['defense'], $c['defensePerLevel']) . ' || ' . Wikitext::esc(self::abilities($c['abilities'])) . ' || '
                . self::price($c['gold'], $c['gems']) . ' || ' . Wikitext::esc($c['location'] === 'all' ? 'Everywhere' : $c['location']) . "\n|}\n\n";
            $join = Wikitext::plain($c['joinText']);
            $dying = Wikitext::plain($c['dyingText']);
            if ($join !== '') {
                $text .= 'On joining: &ldquo;' . Wikitext::esc($join) . "&rdquo;\n\n";
            }
            if ($dying !== '') {
                $text .= 'When it is lost: &ldquo;' . Wikitext::esc($dying) . "&rdquo;\n\n";
            }
        }
        $text .= Wikitext::footer('the companions table of a fresh install') . "\n[[Category:LoGD companions]]\n";
        return new Page(self::COMPANIONS, $text, 'companions');
    }

    /** "6 gems", "573 gold and 4 gems", "free". */
    public static function price(int $gold, int $gems): string
    {
        $parts = [];
        if ($gold > 0) {
            $parts[] = Wikitext::number($gold) . ' gold';
        }
        if ($gems > 0) {
            $parts[] = $gems . ($gems === 1 ? ' gem' : ' gems');
        }
        return $parts === [] ? 'free' : implode(' and ', $parts);
    }

    /**
     * What a mount's buff does, in words: "Pony Attack: attack x1.2 for 20 rounds". Only the effects the game's mounts
     * use are named; a buff that has none says so.
     *
     * @param array<array-key, mixed> $buff
     */
    public static function buff(array $buff): string
    {
        $effects = [];
        $labels = ['atkmod' => 'attack', 'defmod' => 'defense', 'badguyatkmod' => 'the enemy\'s attack', 'badguydefmod' => 'the enemy\'s defense'];
        foreach ($labels as $key => $label) {
            if (isset($buff[$key]) && is_numeric($buff[$key])) {
                $effects[] = $label . ' x' . rtrim(rtrim(number_format((float) $buff[$key], 2, '.', ''), '0'), '.');
            }
        }
        if (isset($buff['regen']) && is_numeric($buff['regen']) && (float) $buff['regen'] != 0.0) {
            $effects[] = 'regeneration of ' . (int) $buff['regen'] . ' hit points a round';
        }
        $text = $effects === [] ? 'no combat effect' : implode(', ', $effects);
        if (isset($buff['rounds']) && is_numeric($buff['rounds']) && (int) $buff['rounds'] > 0) {
            $text .= ' for ' . (int) $buff['rounds'] . ' rounds';
        }
        $name = isset($buff['name']) && is_string($buff['name']) ? Wikitext::plain($buff['name']) : '';
        return ($name === '' ? '' : $name . ': ') . $text;
    }

    /**
     * What a companion can do: the abilities whose value is above zero, "Fight 1, Heal 2".
     *
     * @param array<array-key, mixed> $abilities
     */
    public static function abilities(array $abilities): string
    {
        $words = ['fight' => 'Fights', 'heal' => 'Heals', 'magic' => 'Casts magic', 'defend' => 'Defends'];
        $out = [];
        foreach ($words as $key => $word) {
            $value = $abilities[$key] ?? 0;
            if (is_numeric($value) && (int) $value > 0) {
                $out[] = $word . ' (' . (int) $value . ')';
            } elseif ($value === true) {
                $out[] = $word;
            }
        }
        return $out === [] ? 'none' : implode(', ', $out);
    }

    /** "20 and 20 more for each level". */
    private static function scaled(int $base, int $perLevel): string
    {
        return $perLevel === 0 ? (string) $base : $base . ' + ' . $perLevel . ' a level';
    }
}
