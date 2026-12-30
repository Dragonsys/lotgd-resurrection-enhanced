<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * The two plain reference tables: the titles a character earns with dragon kills and the experience a character needs
 * for each level.
 *
 * @phpstan-import-type Title from Source
 */
final class ReferencePages
{
    public const string TITLES = 'LoGD:Titles';
    public const string EXPERIENCE = 'LoGD:Experience';
    public const string MASTERS = 'LoGD:Masters';

    /** The dragon-kill counts the experience table shows a column for. */
    public const array EXPERIENCE_KILLS = [0, 1, 2, 5, 10, 20];

    /**
     * @param list<Title> $titles
     */
    public static function titles(array $titles): Page
    {
        $text = 'Every character carries a title in front of their name, and the title follows the number of dragons the character has killed. '
            . 'A character keeps a title until a higher one is reached: the game picks the one for the highest number at or below the character\'s dragon kills. '
            . 'Women and men have their own wording where it differs.' . "\n\n";
        $text .= "{| class=\"wikitable\"\n! Dragon kills !! Title (man) !! Title (woman)\n";
        foreach ($titles as $title) {
            $text .= "|-\n| " . $title['dk'] . ' || ' . Wikitext::esc($title['male']) . ' || ' . Wikitext::esc($title['female']) . "\n";
        }
        $text .= "|}\n\n" . Wikitext::footer('the titles table of a fresh install') . "\n[[Category:LoGD titles]]\n";
        return new Page(self::TITLES, $text, 'titles');
    }

    /**
     * @param array<int, array<int, int>> $table level => dragon kills => experience
     */
    public static function experience(array $table): Page
    {
        $text = 'A character moves up a level by beating the master of that level, and a master only accepts the challenge once the character has enough experience. '
            . 'The table shows how much that is for each level. Each dragon kill adds 25 experience per level to the requirement, '
            . 'so the same level asks for more from a character who has killed dragons. Level 15 is the highest level; after it the next fight is '
            . Wikitext::link(Wikitext::title('Monsters', 'Green Dragon'), 'the Green Dragon') . ".\n\n";
        $text .= "{| class=\"wikitable sortable\"\n! Level";
        foreach (self::EXPERIENCE_KILLS as $kills) {
            $text .= ' !! ' . $kills . ' dragon ' . ($kills === 1 ? 'kill' : 'kills');
        }
        $text .= "\n";
        foreach ($table as $level => $byKills) {
            $text .= "|-\n| " . $level;
            foreach (self::EXPERIENCE_KILLS as $kills) {
                $text .= ' || ' . Wikitext::number($byKills[$kills] ?? 0);
            }
            $text .= "\n";
        }
        $text .= "|}\n\nThe masters who ask for this experience are on " . Wikitext::link(self::MASTERS, 'the masters page') . ".\n\n"
            . Wikitext::footer('the experience table in the game\'s code') . "\n[[Category:LoGD experience]]\n";
        return new Page(self::EXPERIENCE, $text, 'experience');
    }
}
