<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * The forest monsters: one page for each creature (LoGD:Monsters/<name>), one index page for each level
 * (LoGD:Monsters/Level N), the overview (LoGD:Monsters), a page for the Green Dragon and a list of choices for a name
 * that two creatures share.
 *
 * @phpstan-import-type Creature from Source
 * @phpstan-import-type Dragon from Source
 */
final class MonsterPages
{
    public const string OVERVIEW = 'LoGD:Monsters';

    /**
     * @param list<Creature> $creatures
     * @param Dragon $dragon
     * @param array<int, string> $images creature id => the wiki file name of its portrait (a creature may have none)
     * @return list<Page>
     */
    public static function build(array $creatures, array $dragon, array $images, ?string $dragonImage): array
    {
        $names = Naming::creatures($creatures);
        $titles = [];
        foreach ($creatures as $c) {
            $titles[$c['id']] = Wikitext::title('Monsters', $names[$c['id']]);
        }
        $pages = [];
        foreach ($creatures as $c) {
            $pages[] = self::creaturePage($c, $titles[$c['id']], $images[$c['id']] ?? null);
        }
        $levels = [];
        foreach ($creatures as $c) {
            $levels[$c['level']][] = $c;
        }
        ksort($levels);
        $levelNumbers = array_keys($levels);
        foreach ($levels as $level => $inLevel) {
            $pages[] = self::levelPage($level, $inLevel, $titles, $images, $levelNumbers);
        }
        foreach (Naming::shared($creatures) as $name => $same) {
            $pages[] = self::choicePage($name, $same, $titles);
        }
        $pages[] = self::dragonPage($dragon, $dragonImage);
        $pages[] = self::overview($creatures, $levels, $titles, $names);
        return $pages;
    }

    public static function levelTitle(int $level): string
    {
        return Wikitext::title('Monsters', 'Level ' . $level);
    }

    /** @param Creature $c */
    private static function creaturePage(array $c, string $title, ?string $image): Page
    {
        $victory = Wikitext::speech($c['win'], $c['name'], $c['weapon']);
        $defeated = Wikitext::speech($c['lose'], $c['name'], $c['weapon']);
        $text = Wikitext::template('LoGD monster', [
            'name' => $c['name'], 'image' => $image, 'level' => $c['level'], 'weapon' => $c['weapon'],
            'gold' => $c['gold'], 'experience' => $c['exp'], 'health' => $c['health'], 'attack' => $c['attack'],
            'defense' => $c['defense'], 'graveyard' => $c['graveyard'] ? 'yes' : 'no',
            'defeated' => $defeated === '' ? null : $defeated, 'victory' => $victory === '' ? null : $victory,
        ]) . "\n";
        $level = Wikitext::link(self::levelTitle($c['level']), (string) $c['level']);
        $text .= "'''" . Wikitext::esc($c['name']) . "''' is a level " . $level . ' creature of the forest.';
        if ($c['weapon'] !== '') {
            $text .= ' It fights with its ' . Wikitext::esc($c['weapon']) . '.';
        }
        $text .= ' A fight starts with it on ' . Wikitext::count($c['health'], 'hit point', 'hit points') . ', ' . $c['attack'] . ' attack and '
            . $c['defense'] . ' defense, and beating it is worth ' . Wikitext::number($c['exp']) . ' experience and '
            . Wikitext::number($c['gold']) . " gold.\n\n";
        if ($c['graveyard']) {
            $text .= "A character who has died can meet it in the graveyard too.\n\n";
        }
        $text .= 'The other creatures of this level are on ' . Wikitext::link(self::levelTitle($c['level']), 'the level ' . $c['level'] . ' page')
            . ' and all of them are on ' . Wikitext::link(self::OVERVIEW, 'the monster list') . ".\n\n";
        $text .= self::footer('the creatures table of a fresh install') . "\n[[Category:LoGD monsters]]\n";
        if ($c['graveyard']) {
            $text .= "[[Category:LoGD graveyard monsters]]\n";
        }
        return new Page($title, $text, 'monster');
    }

    /**
     * @param list<Creature> $inLevel
     * @param array<int, string> $titles
     * @param array<int, string> $images
     * @param list<int> $levelNumbers
     */
    private static function levelPage(int $level, array $inLevel, array $titles, array $images, array $levelNumbers): Page
    {
        $position = (int) array_search($level, $levelNumbers, true);
        $nav = '{{LoGD level nav';
        if ($position > 0) {
            $nav .= '|previous=' . Wikitext::link(self::levelTitle($levelNumbers[$position - 1]), 'Level ' . $levelNumbers[$position - 1]);
        }
        if ($position < count($levelNumbers) - 1) {
            $nav .= '|next=' . Wikitext::link(self::levelTitle($levelNumbers[$position + 1]), 'Level ' . $levelNumbers[$position + 1]);
        }
        $nav .= '}}';
        $graveyard = count(array_filter($inLevel, static fn (array $c): bool => $c['graveyard']));
        $text = $nav . "\n\n";
        $text .= 'The forest has ' . Wikitext::count(count($inLevel), 'creature', 'creatures') . ' of level ' . $level . '.';
        if ($graveyard > 0) {
            $text .= ' ' . ($graveyard === count($inLevel) ? 'All of them' : $graveyard . ' of them') . ' can also be met in the graveyard.';
        }
        $text .= " Each name leads to the creature's own page. The numbers are the creature's starting values; the game adjusts them a little for each fight (see "
            . Wikitext::link(self::OVERVIEW, 'the monster list') . ").\n\n";
        $text .= "{| class=\"wikitable sortable\"\n! Portrait !! Creature !! Weapon !! Gold !! Experience !! Hit points !! Attack !! Defense !! Graveyard\n";
        foreach ($inLevel as $c) {
            $image = $images[$c['id']] ?? null;
            $text .= "|-\n| " . ($image === null ? '' : Wikitext::picture($image, 40, $c['name'], $titles[$c['id']])) . ' || '
                . Wikitext::link($titles[$c['id']], $c['name']) . ' || ' . Wikitext::esc($c['weapon']) . ' || ' . $c['gold'] . ' || '
                . $c['exp'] . ' || ' . $c['health'] . ' || ' . $c['attack'] . ' || ' . $c['defense'] . ' || ' . ($c['graveyard'] ? 'yes' : '') . "\n";
        }
        $text .= "|}\n\n" . self::footer('the creatures table of a fresh install') . "\n[[Category:LoGD monsters]]\n";
        return new Page(self::levelTitle($level), $text, 'monster-index');
    }

    /**
     * @param list<Creature> $same
     * @param array<int, string> $titles
     */
    private static function choicePage(string $name, array $same, array $titles): Page
    {
        $text = "'''" . Wikitext::esc($name) . "''' is the name of more than one creature:\n\n";
        foreach ($same as $c) {
            $text .= '* ' . Wikitext::link($titles[$c['id']], $name . ' (level ' . $c['level'] . ')') . ', level ' . $c['level'] . ' with '
                . Wikitext::count($c['health'], 'hit point', 'hit points') . "\n";
        }
        $text .= "\n" . self::footer('the creatures table of a fresh install') . "\n[[Category:LoGD monsters]]\n";
        return new Page(Wikitext::title('Monsters', $name), $text, 'monster-choice');
    }

    /**
     * @param Dragon $d
     */
    private static function dragonPage(array $d, ?string $image): Page
    {
        $text = Wikitext::template('LoGD monster', [
            'name' => $d['name'], 'image' => $image, 'level' => $d['level'], 'weapon' => $d['weapon'],
            'health' => $d['health'], 'attack' => $d['attack'], 'defense' => $d['defense'], 'graveyard' => 'no',
        ]) . "\n";
        $text .= "'''The Green Dragon''' is the last fight of the game. It waits for a character who has reached level 15, and it fights with its "
            . Wikitext::esc($d['weapon']) . '. The first dragon starts with ' . Wikitext::count($d['health'], 'hit point', 'hit points') . ', ' . $d['attack'] . ' attack and '
            . $d['defense'] . " defense.\n\n";
        $text .= "Every dragon a character has killed makes the next one tougher. The game counts the dragon points the character spent on attack and defense, "
            . "and one more for every five hit points the character has beyond 150, takes three quarters of that total, and gives the dragon "
            . "a random share of those points as extra attack, extra defense or five extra hit points each.\n\n";
        $text .= Wikitext::link(self::OVERVIEW, 'Back to the monster list') . "\n\n" . self::footer('the dragon code of the game') . "\n[[Category:LoGD monsters]]\n";
        return new Page(Wikitext::title('Monsters', $d['name']), $text, 'monster');
    }

    /**
     * @param list<Creature> $creatures
     * @param array<int, list<Creature>> $levels
     * @param array<int, string> $titles
     * @param array<int, string> $names
     */
    private static function overview(array $creatures, array $levels, array $titles, array $names): Page
    {
        $text = 'The forest of Legend of the Green Dragon: Enhanced holds ' . count($creatures) . ' creatures, and each has a page of its own with its stats, its weapon and its portrait. '
            . "They are sorted into levels, and a level's page lists them all in one table.\n\n";
        $text .= "The numbers on these pages are each creature's starting values. When a fight begins the game changes them: the experience moves up or down by up to a tenth, "
            . "and a character with dragon points or extra hit points meets creatures with a few more points of attack, defense and health. "
            . 'The final fight of the game is ' . Wikitext::link(Wikitext::title('Monsters', 'Green Dragon'), 'the Green Dragon') . ".\n\n";
        $text .= "== By level ==\n{| class=\"wikitable\"\n! Level !! Creatures !! Hit points !! Attack !! Defense !! Experience !! Gold\n";
        foreach ($levels as $level => $inLevel) {
            $text .= "|-\n| " . Wikitext::link(self::levelTitle($level), (string) $level) . ' || ' . count($inLevel)
                . ' || ' . self::span($inLevel, 'health') . ' || ' . self::span($inLevel, 'attack') . ' || ' . self::span($inLevel, 'defense')
                . ' || ' . self::span($inLevel, 'exp') . ' || ' . self::span($inLevel, 'gold') . "\n";
        }
        $text .= "|}\n\n== All creatures ==\n{{LoGD columns|1=\n";
        $sorted = $creatures;
        usort($sorted, static fn (array $a, array $b): int => [mb_strtolower($names[$a['id']]), $a['id']] <=> [mb_strtolower($names[$b['id']]), $b['id']]);
        foreach ($sorted as $c) {
            $text .= '* ' . Wikitext::link($titles[$c['id']], $names[$c['id']]) . "\n";
        }
        $text .= "}}\n\n" . self::footer('the creatures table of a fresh install') . "\n[[Category:LoGD monsters]]\n";
        return new Page(self::OVERVIEW, $text, 'monster-index');
    }

    /**
     * One number when every creature of a level has it, otherwise the lowest and the highest.
     *
     * @param list<Creature> $creatures
     */
    private static function span(array $creatures, string $field): string
    {
        $values = array_map(static fn (array $c): int => $c[$field], $creatures);
        $low = min($values);
        $high = max($values);
        return $low === $high ? (string) $low : $low . '&ndash;' . $high;
    }

    private static function footer(string $source): string
    {
        return Wikitext::footer($source);
    }
}
