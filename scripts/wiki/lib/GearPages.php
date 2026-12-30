<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * The weapon and armor shops' stock: one page each with a table for every dragon-kill tier, and LoGD:Armour as a
 * redirect to the game's own spelling.
 *
 * @phpstan-import-type Item from Source
 */
final class GearPages
{
    public const string WEAPONS = 'LoGD:Weapons';
    public const string ARMOR = 'LoGD:Armor';
    public const string ARMOUR = 'LoGD:Armour';

    /**
     * @param list<Item> $weapons
     * @param list<Item> $armor
     * @return list<Page>
     */
    public static function build(array $weapons, array $armor): array
    {
        return [
            self::page(self::WEAPONS, $weapons, 'weapon', 'weapons', 'Damage', 'attack', 'the weapons table of a fresh install'),
            self::page(self::ARMOR, $armor, 'armor', 'armor', 'Defense', 'defense', 'the armor table of a fresh install'),
            new Page(self::ARMOUR, '#REDIRECT ' . Wikitext::link(self::ARMOR) . "\n", 'redirect'),
        ];
    }

    /**
     * @param list<Item> $items
     */
    private static function page(string $title, array $items, string $one, string $many, string $powerLabel, string $stat, string $source): Page
    {
        $tiers = [];
        foreach ($items as $item) {
            $tiers[$item['tier']][] = $item;
        }
        ksort($tiers);
        $last = $tiers === [] ? 0 : max(array_keys($tiers));
        $text = 'The ' . $one . ' shop sells one tier at a time. A character starts at tier 0, and the shop moves up a tier with every dragon kill, '
            . 'until tier ' . $last . ', which it keeps selling from kill ' . $last . ' on. '
            . 'The ' . strtolower($powerLabel) . ' of ' . ($one === 'armor' ? 'a piece of armor' : 'a weapon') . ' is what it adds to the character\'s ' . $stat
            . ', and when a character buys a new one the shop takes the old one back for three quarters of its value.' . "\n\n";
        foreach ($tiers as $tier => $inTier) {
            $text .= '== Tier ' . $tier . " ==\n";
            if ($tier === 0) {
                $text .= 'For characters who have not killed the dragon yet. ';
            } elseif ($tier === $last) {
                $text .= 'For characters with ' . $tier . ' or more dragon kills. ';
            } else {
                $text .= 'For characters with ' . $tier . ' dragon ' . ($tier === 1 ? 'kill' : 'kills') . '. ';
            }
            $text .= Wikitext::count(count($inTier), 'item', 'items') . ', the weakest first.' . "\n\n";
            $text .= "{| class=\"wikitable sortable\"\n! Name !! Price (gold) !! " . $powerLabel . "\n";
            foreach ($inTier as $item) {
                $text .= Wikitext::inline('LoGD item row', [$item['name'], $item['price'], $item['power']]) . "\n";
            }
            $text .= "|}\n\n";
        }
        $text .= Wikitext::footer($source) . "\n[[Category:LoGD " . $many . "]]\n";
        return new Page($title, $text, 'gear');
    }
}
