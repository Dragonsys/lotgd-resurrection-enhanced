<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The character panel (Phase 5 task 7, docs/PHASE5-TASK7-CHARACTER-PANEL-20261030.md): charstats() rendered by the
 * game's own code through tests/fixtures/charstats-render.php, in a PHP process of its own, with no database.
 *
 * The template renders a header card (portrait, name, level, race and specialty), the HP (or soulpoints) and XP bars
 * from numbers, six stat tiles, equipment rows, then buffs, companions and the rows modules added.
 *
 * Until Phase 5 task 15 the 1.1.2 skins' panel was pinned from d0f9415 (every old skin, for each player below, byte for
 * byte), and no old skin showed an icon; the skins are gone, and so are those two tests
 * (docs/PHASE5-TASK15-REMOVE-SKINS-20261105.md).
 */
final class CharacterPanelTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /** A level 7 elf with the Mystical Powers specialty, a mount, a companion and two buffs. */
    private const array ALIVE = [
        'name' => '`%Farmboy `&Aric', 'level' => 7, 'hitpoints' => 63, 'maxhitpoints' => 70, 'turns' => 12,
        'attack' => 14, 'defense' => 13, 'spirits' => 1, 'alive' => 1, 'race' => 'Elf', 'gold' => 512, 'gems' => 3,
        'experience' => 5025, 'dragonkills' => 0, 'weapon' => 'Short Sword', 'armor' => 'Leather Tunic',
        'hashorse' => 2, 'soulpoints' => 85, 'gravefights' => 5, 'deathpower' => 30, 'superuser' => 0, 'specialty' => 'MP',
    ];
    private const array BUFFS = [
        'mount' => ['name' => '`&Pony Ride', 'rounds' => 12, 'atkmod' => 1.2, 'schema' => 'mounts'],
        'aura' => ['name' => '`#Lucky Aura', 'rounds' => -1, 'defmod' => 0.9, 'schema' => ''],
        'resting' => ['name' => 'Resting', 'rounds' => 3, 'suspended' => true, 'atkmod' => 0.5, 'schema' => ''],
        'curse' => ['name' => ['`$Curse of %s', 'Ramius'], 'rounds' => 2, 'schema' => ''],
    ];
    private const array COMPANIONS = [
        'fido' => ['name' => '`7Fido', 'hitpoints' => 8, 'maxhitpoints' => 10],
        'golem' => ['name' => '`)Stone Golem', 'hitpoints' => 30, 'maxhitpoints' => 30, 'suspended' => true],
        'ghost' => ['name' => 'Ghost', 'hitpoints' => -3, 'maxhitpoints' => 12, 'cannotdie' => true],
        'fallen' => ['name' => 'Fallen Squire', 'hitpoints' => 0, 'maxhitpoints' => 15],
    ];
    private const array MOUNT = ['mountid' => 2, 'mountname' => '`&Pony', 'mountcategory' => 'Horses'];
    /** RACE_UNKNOWN (lib/constants.php): the race the game stores for a player who has none. */
    private const string BLOB = 'Horrible Gelatinous Blob';
    private const array SPECIALTIES = ['DA' => 'Dark Arts', 'MP' => 'Mystical Powers', 'TS' => 'Thieving Skills'];
    /** What a module adds in the charstats hook: a row to a standard section, a new section, a set row, a buff-style row. */
    private const array MODULE = [
        ['addcharstat', 'Vital Info'], ['addcharstat', 'Charm', '`%12'],
        ['addcharstat', 'Clan Info'], ['addcharstat', 'Clan', '`#The Watch'], ['addcharstat', 'Clan Info', 'The clan hall is open'],
        ['setcharstat', 'Equipment Info', 'Ring', '`^Ring of Fire'],
        ['setcharstat', 'Personal Info', 'Gems', '3 `@(+1 hidden)'],
    ];

    /** @return array<string, array<string, mixed>> the players */
    private static function players(): array
    {
        $alive = ['user' => self::ALIVE, 'bufflist' => self::BUFFS, 'companions' => self::COMPANIONS, 'mount' => self::MOUNT,
            'tempstats' => ['gold' => 5, 'attack' => -1], 'specialties' => self::SPECIALTIES];
        $dead = $alive;
        $dead['user'] = array_merge(self::ALIVE, ['alive' => 0, 'hitpoints' => 0, 'spirits' => -1, 'hashorse' => 0]);
        $dead['bufflist'] = [];
        $dead['companions'] = [];
        $dead['tempstats'] = ['deathpower' => 10];
        $unchosen = $alive;
        $unchosen['user'] = array_merge(self::ALIVE, ['race' => '0', 'specialty' => '', 'level' => 1, 'experience' => 0, 'hashorse' => 0]);
        $blob = $unchosen;
        $blob['user']['race'] = self::BLOB;
        $capped = $alive;
        $capped['user'] = array_merge(self::ALIVE, ['level' => 15, 'experience' => 52000, 'dragonkills' => 2]);
        $overmax = $alive;
        $overmax['user'] = array_merge(self::ALIVE, ['hitpoints' => 91.6, 'maxhitpoints' => 70, 'experience' => 7000]);
        $module = $alive;
        $module['module'] = self::MODULE;
        $bare = ['user' => array_merge(self::ALIVE, ['hashorse' => 0, 'specialty' => 'XX']), 'specialties' => self::SPECIALTIES];
        return ['alive' => $alive, 'dead' => $dead, 'unchosen' => $unchosen, 'blob' => $blob, 'capped' => $capped,
            'overmax' => $overmax, 'module' => $module, 'bare' => $bare];
    }

    public function testTheNewPanelShowsTheHeaderBarsTilesEquipmentAndBuffs(): void
    {
        $page = $this->render(self::players()['alive']);
        $html = $page['html'];
        // The header card: the elf's portrait, the name, and level, race and specialty; no Name, Level or Race row.
        self::assertSame(['src' => CustomArt::url('assets/custom/portraits/race/elf.webp'), 'alt' => 'Elf'], $this->portrait($html));
        self::assertSame('Farmboy Aric', $this->text($html, 'rz-statname'));
        self::assertSame('Level 7 Elf · Mystical Powers', $this->text($html, 'rz-statsub'));
        self::assertSame(['charstats', 'specialtynames'], $page['hooks']);
        // The bars: the stored numbers, the fill their ratio.
        self::assertSame([
            ['kind' => 'health', 'label' => 'Hitpoints', 'value' => '63 / 70', 'percent' => '90', 'caption' => null],
            ['kind' => 'experience', 'label' => 'Experience', 'value' => '5025 / 6641', 'percent' => '76', 'caption' => null],
        ], $this->bars($html));
        // The six stat rows, in order (tiles until issue #94); attack and defense with the buffs' difference in the bonus
        // and penalty colors, and a temporary stat's note as charstats() writes it.
        self::assertSame(['Turns' => '12', 'Spirits' => 'High', 'Attack' => '13+2.6 (12--1)', 'Defense' => '13-1.3',
            'Gold' => '517 (512+5)', 'Gems' => '3'], $this->tiles($html));
        self::assertStringContainsString('<span class="rz-equiprow-value">13<span class=\'colLtGreen\'>+2.6 </span>', $html);
        self::assertStringContainsString('<span class="rz-equiprow-value">13<span class=\'colLtRed\'>-1.3</span>', $html);
        // Equipment: weapon, armor and the mount.
        self::assertSame(['Weapon' => 'Short Sword', 'Armor' => 'Leather Tunic', 'Mount' => 'Pony'], $this->equipment($html));
        // Then buffs (the suspended one left out), then companions; no other section.
        self::assertSame(['Buffs', 'Companions'], $this->sections($html));
        self::assertSame('Pony Ride (12 rounds left) Lucky Aura Curse of Ramius (2 rounds left)', $this->buffList($html));
        // Under the list, what the active buffs add up to (issue #28): the pony's 1.2 and the aura's 0.9, not the
        // suspended 0.5; the curse does nothing by itself. The Attack row's +2.6 is the same 20% of 13.
        self::assertSame(['Buff attack' => '+20% (12 rounds left)', 'Buff defense' => '-10%'], $this->buffTotals($html));
        self::assertStringContainsString("<span class='colLtRed'>-10%</span>", $html);
        self::assertStringNotContainsString('Resting', $html);
        foreach (['Name', 'Level', 'Race', 'Hitpoints', 'Experience', 'Gold', 'Weapon', 'Creature'] as $row) {
            self::assertStringNotContainsString(">$row</span></span><span class=\"rz-statvalue\">", $html, $row);
        }
        self::assertSame(1, substr_count($html, 'class="rz-card rz-statcard"'));
        // The card comes first, the buffs and companions after it.
        self::assertLessThan(strpos($html, 'rz-statsection'), strpos($html, 'rz-equiprows'));
    }

    /**
     * A bar's fill is one of the classes rz-fill-0 to rz-fill-100 (Phase 6 task 3, S1: the Content Security Policy
     * refuses style attributes): the nearest whole percent, but a bar that is not empty never shows as empty and one
     * that is not full never shows as full; the stylesheet has a rule for each of the 101.
     */
    public function testTheFillIsAWholePercentClassThatTheStylesheetDraws(): void
    {
        // Any PHP message ends the child with an error that names it (maintenance task 22f).
        $code = 'set_error_handler(static function (int $s, string $m, string $f, int $l): never { throw new ErrorException($m, 0, $s, $f, $l); });'
            . ' require "lib/pageparts.php"; echo json_encode([resurrection_charpanel_percent(0, 70), resurrection_charpanel_percent(1, 1000),'
            . ' resurrection_charpanel_percent(5025, 6641), resurrection_charpanel_percent(40, 85), resurrection_charpanel_percent(999, 1000),'
            . ' resurrection_charpanel_percent(70, 70), resurrection_charpanel_percent(92, 70), resurrection_charpanel_percent(-4, 70),'
            . ' resurrection_charpanel_percent(5, 0), resurrection_fill_percent(0.5), resurrection_fill_percent(99.5)]);';
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, (string)realpath(self::ROOT));
        self::assertIsResource($process);
        $out = (string)stream_get_contents($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]);
        self::assertSame([0, ''], [proc_close($process), $err], $err . $out);
        self::assertSame(['0', '1', '76', '47', '99', '100', '100', '0', '0', '1', '99'], json_decode($out, true), $out);
        $css = (string)file_get_contents(self::ROOT . '/assets/ui/resurrection.css');
        for ($n = 0; $n <= 100; $n++) {
            self::assertStringContainsString(".rz-fill-$n { width: $n%; }", $css);
        }
        self::assertSame(101, preg_match_all('/\.rz-fill-[0-9]+ \{/', $css));
    }

    public function testCompanionsRenderAsRowsInTheirSection(): void
    {
        $html = $this->render(self::players()['alive'])['html'];
        // After the card and the buffs.
        self::assertSame(['Buffs', 'Companions'], $this->sections($html));
        self::assertGreaterThan((int)strpos($html, 'class="rz-card rz-statcard"'), (int)strpos($html, '>Companions</h2>'));
        // Living companions, and one that cannot die at 0; a fallen one is left out, as charstats() leaves it.
        self::assertSame(['Fido' => '8/10', 'Stone Golem' => '30/30 *', 'Ghost' => '0/12'], $this->rows($html, 'Companions'));
        self::assertStringContainsString("<span class='colLtRed'>8</span><span class='colDkWhite'>/</span><span class='colLtWhite'>10</span>", $html);
        self::assertStringNotContainsString('Fallen Squire', $html);
        // No companions: no section.
        self::assertNotContains('Companions', $this->sections($this->render(self::players()['bare'])['html']));
    }

    public function testHitpointsAboveTheMaximumFillTheBarAndShowTheStoredNumbers(): void
    {
        $bars = $this->bars($this->render(self::players()['overmax'])['html']);
        // 91.6 hitpoints, rounded by charstats() as 1.1.2 rounds them, against 70; experience past what level 8 needs.
        self::assertSame(['kind' => 'health', 'label' => 'Hitpoints', 'value' => '92 / 70', 'percent' => '100', 'caption' => null], $bars[0]);
        self::assertSame(['kind' => 'experience', 'label' => 'Experience', 'value' => '7000 / 6641', 'percent' => '100', 'caption' => null], $bars[1]);
        // Nothing below empty.
        $hurt = self::players()['bare'];
        $hurt['user']['hitpoints'] = -4;
        self::assertSame(['kind' => 'health', 'label' => 'Hitpoints', 'value' => '-4 / 70', 'percent' => '0', 'caption' => null],
            $this->bars($this->render($hurt)['html'])[0]);
    }

    public function testTheLevelCapFillsTheExperienceBarWithTheGamesWording(): void
    {
        // Level 15: no level follows. Before the day's dragon fight the bar says what the forest offers.
        $capped = self::players()['capped'];
        $capped['user']['seendragon'] = 0;
        $html = $this->render($capped)['html'];
        self::assertSame(['kind' => 'experience', 'label' => 'Experience', 'value' => '52000', 'percent' => '100',
            'caption' => 'Seek Out the Green Dragon'], $this->bars($html)[1]);
        self::assertSame('Level 15 Elf · Mystical Powers', $this->text($html, 'rz-statsub'));
        // Once the dragon has been sought today, and when dead, the line train.php says on reaching level 15.
        $capped['user']['seendragon'] = 1;
        self::assertSame(['kind' => 'experience', 'label' => 'Experience', 'value' => '52000', 'percent' => '100',
            'caption' => 'None in the land are mightier than you!'], $this->bars($this->render($capped)['html'])[1]);
        // Dead at the level cap: the favor bar, as at any level (issue #98).
        $capped['user']['seendragon'] = 0;
        $capped['user']['alive'] = 0;
        self::assertSame(['kind' => 'favor', 'label' => 'Favor with Ramius', 'value' => '30 / 100', 'percent' => '30', 'caption' => null],
            $this->bars($this->render($capped)['html'])[1]);
        // Translated as the game translates it.
        $capped['user']['alive'] = 1;
        $capped['translations'] = ['Seek Out the Green Dragon' => 'Suche den Grünen Drachen'];
        self::assertSame('Suche den Grünen Drachen', $this->bars($this->render($capped)['html'])[1]['caption']);
        // Level 14 with the experience for 15: still "current / max", full.
        $ready = self::players()['bare'];
        $ready['user'] = array_merge($ready['user'], ['level' => 14, 'experience' => 40000]);
        self::assertSame(['kind' => 'experience', 'label' => 'Experience', 'value' => '40000 / 36071', 'percent' => '100', 'caption' => null],
            $this->bars($this->render($ready)['html'])[1]);
    }

    public function testADeadPlayerShowsSoulpointsTormentsAndFavorInTheSameComponents(): void
    {
        $dead = self::players()['dead'];
        $dead['user']['soulpoints'] = 40;
        $html = $this->render($dead)['html'];
        // Soulpoints against level x 5 + 50, as charstats() works it out; in place of experience, favor with the
        // overlord of death against the resurrection's 100, with the temporary-stat note (issue #98). No Favor tile.
        self::assertSame([
            ['kind' => 'soul', 'label' => 'Soulpoints', 'value' => '40 / 85', 'percent' => '47', 'caption' => null],
            ['kind' => 'favor', 'label' => 'Favor with Ramius', 'value' => '40 / 100 (30+10)', 'percent' => '40', 'caption' => null],
        ], $this->bars($html));
        self::assertSame(['Torments' => '5', 'Spirits' => 'DEAD', 'Psyche' => '19', 'Spirit' => '19', 'Gems' => '3'], $this->tiles($html));
        self::assertStringNotContainsString('>Experience<', $html);
        // Favor past the resurrection's cost fills the bar and shows the stored number.
        $rich = $dead;
        $rich['user']['deathpower'] = 140;
        $rich['tempstats'] = [];
        self::assertSame(['kind' => 'favor', 'label' => 'Favor with Ramius', 'value' => '140 / 100', 'percent' => '100', 'caption' => null],
            $this->bars($this->render($rich)['html'])[1]);
        self::assertSame(['Weapon' => 'Short Sword', 'Armor' => 'Leather Tunic'], $this->equipment($html));
        foreach (['Hitpoints', 'Turns', 'Attack', 'Defense', 'Gold'] as $absent) {
            self::assertStringNotContainsString(">$absent<", $html, $absent);
        }
        self::assertSame('None', $this->section($html, 'Buffs'));
    }

    public function testARaceNotChosenYetIsNamedSoWithTheUnknownPortrait(): void
    {
        foreach (['unchosen', 'blob'] as $player) {
            $page = $this->render(self::players()[$player]);
            self::assertSame('Level 1 Not chosen yet', $this->text($page['html'], 'rz-statsub'), $player);
            self::assertSame(['src' => CustomArt::url('assets/custom/portraits/race/unknown.webp'), 'alt' => 'Not chosen yet'], $this->portrait($page['html']), $player);
            self::assertStringNotContainsString('Gelatinous', $page['html'], $player);
            // No specialty: no separator and no specialty hook.
            self::assertSame(['charstats'], $page['hooks'], $player);
        }
        // Translated.
        $translated = self::players()['unchosen'];
        $translated['translations'] = ['Not chosen yet' => 'Noch nicht gewählt', 'Level %s %s' => 'Stufe %s, %s'];
        self::assertSame('Stufe 1, Noch nicht gewählt', $this->text($this->render($translated)['html'], 'rz-statsub'));
        // A specialty code no module names is left out.
        self::assertSame('Level 7 Elf', $this->text($this->render(self::players()['bare'])['html'], 'rz-statsub'));
    }

    /**
     * Maintenance task 92 (issue #106): the character panel, the page header and the phone header show one portrait, by
     * the character's sex and whether she is alive. A female character has her race's female portrait, the female shade
     * when dead (whatever her race); a male character, a female one of a race with no female portrait (none chosen yet,
     * a module's race) and an account with no sex keep the race's portrait.
     */
    public function testTheHeroPortraitFollowsSexAndLifeEverywhereItShows(): void
    {
        $cases = [
            'alive female' => ['alive', 1, 'elf-female'], 'alive female, digits' => ['alive', '1', 'elf-female'],
            'alive male' => ['alive', 0, 'elf'], 'alive, no sex stored' => ['alive', null, 'elf'],
            'dead female' => ['dead', 1, 'shade-female'], 'dead female, digits' => ['dead', '1', 'shade-female'],
            'dead male' => ['dead', 0, 'elf'],
            'female, no race chosen yet' => ['unchosen', 1, 'unknown'], 'male, no race chosen yet' => ['unchosen', 0, 'unknown'],
            'female, a race with no portrait' => ['blob', 1, 'unknown'],
        ];
        foreach ($cases as $label => [$player, $sex, $file]) {
            $input = self::players()[$player];
            $input['user'] = array_merge($input['user'], ['loggedin' => 1, 'acctid' => 7]);
            if ($sex === null) { unset($input['user']['sex']); } else { $input['user']['sex'] = $sex; }
            $page = $this->render($input);
            $expected = CustomArt::url("assets/custom/portraits/race/$file.webp");
            self::assertSame([$expected, $expected, $expected], $this->portraitSources($page), $label);
        }
        // A dead female unchosen: the shade too.
        $dead = self::players()['dead'];
        $dead['user'] = array_merge($dead['user'], ['race' => '0', 'sex' => 1, 'loggedin' => 1, 'acctid' => 7]);
        self::assertSame([CustomArt::url('assets/custom/portraits/race/shade-female.webp')], array_unique($this->portraitSources($this->render($dead))));
        // Her portrait changes with her sex: the same account, rendered again.
        $woman = self::players()['alive'];
        $woman['user'] = array_merge($woman['user'], ['loggedin' => 1, 'acctid' => 7, 'sex' => 1]);
        $before = $this->portraitSources($this->render($woman));
        $woman['user']['sex'] = 0;
        $after = $this->portraitSources($this->render($woman));
        self::assertNotSame($before, $after);
        self::assertSame([CustomArt::url('assets/custom/portraits/race/elf.webp')], array_unique($after));
    }

    /**
     * The portrait files of the panel, the page header and the phone header, in that order.
     *
     * @param array<string, mixed> $page
     * @return list<string>
     */
    private function portraitSources(array $page): array
    {
        $found = [];
        foreach ([['html', 'rz-statportrait'], ['header', 'rz-portrait-img'], ['phone', 'rz-phonehead-img']] as [$part, $class]) {
            self::assertSame(1, preg_match_all('#<img class="' . $class . '" src="([^"]*)"#', (string)$page[$part], $m), $part);
            $found[] = $m[1][0];
        }
        return $found;
    }

    public function testRowsAModuleAddsAppearInTheirSections(): void
    {
        $module = self::players()['module'];
        $module['translations'] = ['`&Charm`0' => '`&Charme`0', 'Clan Info' => 'Clan'];
        $html = $this->render($module)['html'];
        // A row added to a standard section, under that section's title; a new section with a row and a buff-style row;
        // a row added to Equipment Info among the equipment.
        // The buff-style row's title is translated as getcharstats() translates it, with its `0 in front.
        self::assertSame(['Buffs', 'Companions', 'Vital Info', 'Clan', 'Clan Info'], $this->sections($html));
        self::assertSame(['Charme' => '12'], $this->rows($html, 'Vital Info'));
        self::assertSame(['Clan' => 'The Watch'], $this->rows($html, 'Clan'));
        self::assertStringContainsString('<h2 class="rz-stathead">Clan Info</h2><div class="rz-statbuff"><span class=\'colLtYellow\'>The clan hall is open</span></div>', $html);
        self::assertSame(['Weapon' => 'Short Sword', 'Armor' => 'Leather Tunic', 'Mount' => 'Pony', 'Ring' => 'Ring of Fire'], $this->equipment($html));
        // A standard row a module changed shows the module's value in its component.
        self::assertSame('3 (+1 hidden)', $this->tiles($html)['Gems']);
        // The module's colors are kept.
        self::assertStringContainsString("<span class='colLtMagenta'>12</span>", $html);
    }

    /**
     * The Mount row's icon (maintenance task 140, issue #216): the same size and style as every other row's, through the
     * labelicon part, one for each mount category that has one (Horses), the plain mount icon for any other.
     */
    public function testTheMountRowShowsItsCategorysIcon(): void
    {
        $icon = static fn (string $name): string => '<span class="rz-equiprow-label"><img class="rz-labelicon" src="assets/icons/' . $name
            . '.svg" alt="" aria-hidden="true" width="16" height="16">Mount</span>';
        $html = $this->render(self::players()['alive'])['html'];
        self::assertStringContainsString($icon('mount-horses'), $html);
        self::assertStringNotContainsString('assets/icons/mount.svg', $html);
        // No picture in the panel: the portrait is for the stables' Examine page.
        self::assertStringNotContainsString('assets/portraits/', $html);
        self::assertSame(['Weapon' => 'Short Sword', 'Armor' => 'Leather Tunic', 'Mount' => 'Pony'], $this->equipment($html));
        foreach (['Camels', 'Fixture', '', null] as $category) {
            $player = self::players()['alive'];
            $player['mount'] = ['mountid' => 99, 'mountname' => 'Dune', 'mountcategory' => $category];
            $page = $this->render($player);
            self::assertStringContainsString($icon('mount'), $page['html'], var_export($category, true));
            self::assertStringNotContainsString('mount-horses', $page['html']);
            // No module is asked: the icon comes from the category alone.
            self::assertSame(['charstats', 'specialtynames'], $page['hooks']);
        }
    }

    /**
     * The mount's portrait on the stables' Examine page (maintenance task 140, issue #216), through the mountportrait
     * part: the mount's own file, then the category's, then the neutral one; the mount's name as the alt text, escaped.
     */
    public function testTheExamineImageIsTheMountsPortrait(): void
    {
        $image = function (array $mount, bool $dropPart = false): array {
            $player = self::players()['alive'];
            $player['mount'] = $mount;
            $player['droppart'] = $dropPart ? 'mountportrait' : '';
            $page = $this->render($player);
            return [$page['mountimage'], $page['imagehooks']];
        };
        // The owner's own art replaces the drawn SVGs, as for the creatures: 600x657 for a mount's own, 1199x1312 for a fallback.
        $part = static fn (string $file, string $alt, int $width, int $height): string => '<img class="rz-mountportrait" src="'
            . CustomArt::url("assets/custom/portraits/mount/$file.webp") . '" alt="' . $alt . '" width="' . $width . '" height="' . $height . '">';
        // A bundled mount: its own file, named with its color codes dropped; no module asked.
        self::assertSame([$part('2', 'Pony', 600, 657) . "\n", []], $image(self::MOUNT));
        // Any other mount: the category's, then the neutral one, and the modules are asked once.
        $horse = ['mountid' => 99, 'mountname' => 'Dapple', 'mountcategory' => 'Horses'];
        self::assertSame([$part('fallback/horses', 'Dapple', 1199, 1312) . "\n", ['mountportrait']], $image($horse));
        $camel = ['mountid' => 99, 'mountname' => "`^Dune O'Reilly <b>", 'mountcategory' => 'Camels'];
        self::assertSame([$part('fallback/unknown', 'Dune O&#039;Reilly &lt;b&gt;', 1199, 1312) . "\n", ['mountportrait']], $image($camel));
        // No name, no image; a template without the part (a host's own) gives nothing and no warning.
        self::assertSame(['', []], $image(['mountid' => 2, 'mountname' => ' ', 'mountcategory' => 'Horses']));
        self::assertSame(['', []], $image([]));
        self::assertSame(['', []], $image(self::MOUNT, true));
    }

    public function testNoMountNoMountRowAndNoMountIcon(): void
    {
        foreach (['dead', 'unchosen', 'bare'] as $name) {
            $page = $this->render(self::players()[$name]);
            self::assertStringNotContainsString('mount', $page['html'], $name);
            self::assertArrayNotHasKey('Mount', $this->equipment($page['html']), $name);
        }
        // A player whose mount row is gone: the panel shows no row.
        $gone = self::players()['alive'];
        $gone['mount'] = [];
        $page = $this->render($gone);
        self::assertStringNotContainsString('assets/icons/mount', $page['html']);
        self::assertArrayNotHasKey('Mount', $this->equipment($page['html']));
    }

    public function testTheAlivePanelHasAnIconBeforeEachStandardLabel(): void
    {
        // Phase 5 task 13: the bars, the six tiles, the equipment rows and the Buffs and Companions headings; the
        // companions' own rows have none.
        self::assertSame([
            ['statbar', 'Hitpoints', 'hitpoints'], ['statbar', 'Experience', 'experience'],
            ['equiprow', 'Turns', 'turns'], ['equiprow', 'Spirits', 'spirits'], ['equiprow', 'Attack', 'attack'],
            ['equiprow', 'Defense', 'defense'], ['equiprow', 'Gold', 'gold'], ['equiprow', 'Gems', 'gems'],
            ['equiprow', 'Weapon', 'weapon'], ['equiprow', 'Armor', 'armor'], ['equiprow', 'Mount', 'mount-horses'],
            ['stathead', 'Buffs', 'buffs'], ['statlabel', 'Buff attack', null], ['statlabel', 'Buff defense', null],
            ['stathead', 'Companions', 'companions'],
            ['statlabel', 'Fido', null], ['statlabel', 'Stone Golem', null], ['statlabel', 'Ghost', null],
        ], $this->icons($this->render(self::players()['alive'])['html']));
        // At the level cap the experience bar keeps its icon.
        self::assertSame(['statbar', 'Experience', 'experience'], $this->icons($this->render(self::players()['capped'])['html'])[1]);
        // Translated labels keep the icon of the stat they name.
        $translated = self::players()['bare'];
        $translated['translations'] = ['Gold' => 'Gold', 'Gems' => 'Edelsteine', 'Hitpoints' => 'Lebenspunkte', 'Weapon' => 'Waffe'];
        $icons = $this->icons($this->render($translated)['html']);
        self::assertContains(['statbar', 'Lebenspunkte', 'hitpoints'], $icons);
        self::assertContains(['equiprow', 'Edelsteine', 'gems'], $icons);
        self::assertContains(['equiprow', 'Waffe', 'weapon'], $icons);
    }

    public function testTheDeadPanelHasTheDeadStatsIcons(): void
    {
        $dead = self::players()['dead'];
        $dead['user']['soulpoints'] = 40;
        self::assertSame([
            ['statbar', 'Soulpoints', 'soulpoints'], ['statbar', 'Favor with Ramius', 'favor'],
            ['equiprow', 'Torments', 'torments'], ['equiprow', 'Spirits', 'spirits'], ['equiprow', 'Psyche', 'psyche'],
            ['equiprow', 'Spirit', 'spirit'], ['equiprow', 'Gems', 'gems'],
            ['equiprow', 'Weapon', 'weapon'], ['equiprow', 'Armor', 'armor'],
            ['stathead', 'Buffs', 'buffs'],
        ], $this->icons($this->render($dead)['html']));
    }

    public function testRowsAModuleAddsHaveNoIconUnlessTheyNameAStandardStat(): void
    {
        $module = self::players()['module'];
        // Two more module rows: one named as a standard stat is (with its color codes), one a section of its own.
        $module['module'][] = ['addcharstat', 'Treasure'];
        $module['module'][] = ['addcharstat', '`^Gold', '`^25 in the vault'];
        $module['module'][] = ['setcharstat', 'Equipment Info', 'Weapon', '`^Ringblade'];
        $icons = $this->icons($this->render($module)['html']);
        self::assertSame([
            ['statbar', 'Hitpoints', 'hitpoints'], ['statbar', 'Experience', 'experience'],
            ['equiprow', 'Turns', 'turns'], ['equiprow', 'Spirits', 'spirits'], ['equiprow', 'Attack', 'attack'],
            ['equiprow', 'Defense', 'defense'], ['equiprow', 'Gold', 'gold'], ['equiprow', 'Gems', 'gems'],
            ['equiprow', 'Weapon', 'weapon'], ['equiprow', 'Armor', 'armor'], ['equiprow', 'Mount', 'mount-horses'],
            // The module's equipment row and every row and section of its own: no icon, save the row named Gold.
            ['equiprow', 'Ring', null],
            ['stathead', 'Buffs', 'buffs'], ['statlabel', 'Buff attack', null], ['statlabel', 'Buff defense', null],
            ['stathead', 'Companions', 'companions'],
            ['statlabel', 'Fido', null], ['statlabel', 'Stone Golem', null], ['statlabel', 'Ghost', null],
            ['stathead', 'Vital Info', null], ['statlabel', 'Charm', null],
            ['stathead', 'Clan Info', null], ['statlabel', 'Clan', null], ['stathead', 'Clan Info', null],
            ['stathead', 'Treasure', null], ['statlabel', 'Gold', 'gold'],
        ], $icons);
    }

    /** Buffs of several shapes at once, as the panel's totals must add them up (issue #28, maintenance task 91). */
    private const array SHAPES = [
        // Multipliers: the player's, and the enemy's.
        'pony' => ['name' => 'Pony', 'rounds' => 12, 'atkmod' => 1.2, 'defmod' => 1.1, 'schema' => ''],
        'rage' => ['name' => 'Rage', 'rounds' => 5, 'atkmod' => 1.1, 'dmgmod' => 1.25, 'badguydefmod' => 0.9, 'schema' => ''],
        'fear' => ['name' => 'Fear', 'rounds' => -1, 'badguyatkmod' => 0.8, 'badguydmgmod' => 1.1, 'schema' => ''],
        // Flat and shared: regeneration, life drain, damage shield, minions, invulnerability.
        'troll' => ['name' => 'Troll Blood', 'rounds' => 7, 'regen' => 3, 'lifetap' => 0.1, 'schema' => ''],
        'bite' => ['name' => 'Vampire Bite', 'rounds' => 3, 'lifetap' => 0.05, 'damageshield' => 0.25, 'regen' => -1, 'schema' => ''],
        'imps' => ['name' => 'Imps', 'rounds' => 4, 'minioncount' => 2, 'minbadguydamage' => 1, 'maxbadguydamage' => 4, 'schema' => ''],
        'ward' => ['name' => 'Ward', 'rounds' => 2, 'invulnerable' => 1, 'schema' => ''],
        // Nothing to add: suspended, a modifier of exactly 1, a minion that hurts the player, a flag that is off.
        'asleep' => ['name' => 'Asleep', 'rounds' => 9, 'suspended' => 1, 'atkmod' => 3, 'regen' => 50, 'schema' => ''],
        'plain' => ['name' => 'Plain', 'rounds' => 9, 'atkmod' => 1, 'defmod' => 1.0, 'regen' => 0, 'invulnerable' => 0, 'schema' => ''],
        'trap' => ['name' => 'Trap', 'rounds' => 9, 'minioncount' => 3, 'mingoodguydamage' => 1, 'maxgoodguydamage' => 5, 'schema' => ''],
    ];

    public function testTheBuffsCardTotalsWhatEachShapeOfBuffAddsUp(): void
    {
        $player = self::players()['alive'];
        $player['bufflist'] = self::SHAPES;
        $html = $this->render($player)['html'];
        // Products of the modifiers (1.2 x 1.1 = 1.32; 1.1 x 1.1; 0.8) and sums, each with the fewest rounds that run out.
        self::assertSame([
            'Buff attack' => '+32% (first ends in 5 rounds)',
            'Buff defense' => '+10% (12 rounds left)',
            'Buff damage' => '+25% (5 rounds left)',
            'Enemy attack' => '-20%',
            'Enemy defense' => '-10% (5 rounds left)',
            'Enemy damage' => '+10%',
            'Life drain' => '15% of the damage you deal (first ends in 3 rounds)',
            'Damage shield' => '25% of the damage you take (3 rounds left)',
            'Regeneration' => '+2 hitpoints a round (first ends in 3 rounds)',
            'Minions' => '2 (2-8 damage a round) (4 rounds left)',
            'Invulnerable' => 'Yes (2 rounds left)',
        ], $this->buffTotals($html));
        // The Attack and Defense rows already hold the same multipliers: 13 x 1.32 is the +4.2, 13 x 1.1 the +1.3.
        self::assertSame('13+4.2 (12--1)', $this->tiles($html)['Attack']);
        self::assertSame('13+1.3', $this->tiles($html)['Defense']);
        // Colors: the player's gains and the enemy's losses in the bonus color, the player's losses and the enemy's
        // gains in the penalty color; the sign is written either way.
        self::assertStringContainsString("<span class='colLtGreen'>+32%</span>", $html);
        self::assertStringContainsString("<span class='colLtGreen'>+2</span> hitpoints a round", $html);
        self::assertStringContainsString("<span class='colLtGreen'>-20%</span>", $html);
        self::assertStringContainsString("<span class='colLtRed'>+10%</span></span>", $html);
        // The rows sit inside the Buffs card, after the list, and the list's last color does not run into them.
        self::assertSame(['Buffs', 'Companions'], $this->sections($html));
        self::assertStringNotContainsString("<br>\n<div class=\"rz-statrow\">", $html);
    }

    public function testNoTotalsWhenNoBuffAddsUpToAnything(): void
    {
        $player = self::players()['alive'];
        // No buff at all: "None", no rows.
        $player['bufflist'] = [];
        $html = $this->render($player)['html'];
        self::assertSame('None', $this->section($html, 'Buffs'));
        self::assertSame([], $this->buffTotals($html));
        // Only buffs that do nothing, or are suspended: the list shows the active ones, and nothing is totalled.
        $names = ['asleep', 'plain', 'trap'];
        $player['bufflist'] = array_intersect_key(self::SHAPES, array_flip($names));
        $html = $this->render($player)['html'];
        self::assertSame('Plain (9 rounds left) Trap (9 rounds left)', $this->buffList($html));
        self::assertSame([], $this->buffTotals($html));
        // Two modifiers that cancel out to the tenth of a percent show nothing, and the rest still do.
        $player['bufflist'] = ['up' => ['name' => 'Up', 'rounds' => 4, 'atkmod' => 1.25, 'schema' => ''],
            'down' => ['name' => 'Down', 'rounds' => 4, 'atkmod' => 0.8, 'schema' => ''],
            'heal' => ['name' => 'Heal', 'rounds' => -1, 'regen' => 4, 'schema' => '']];
        self::assertSame(['Regeneration' => '+4 hitpoints a round'], $this->buffTotals($this->render($player)['html']));
        // A loss is written with its minus sign and in the penalty color.
        $player['bufflist'] = ['poison' => ['name' => 'Poison', 'rounds' => 6, 'regen' => -2, 'defmod' => 0.75, 'schema' => '']];
        $html = $this->render($player)['html'];
        self::assertSame(['Buff defense' => '-25% (6 rounds left)', 'Regeneration' => '-2 hitpoints a round (6 rounds left)'],
            $this->buffTotals($html));
        self::assertStringContainsString("<span class='colLtRed'>-25%</span>", $html);
        self::assertStringContainsString("<span class='colLtRed'>-2</span> hitpoints a round", $html);
    }

    public function testTheTotalsAreTranslatedAndKeepTheirRoundsWording(): void
    {
        $player = self::players()['alive'];
        $player['bufflist'] = ['pony' => self::SHAPES['pony'], 'troll' => self::SHAPES['troll'], 'imps' => self::SHAPES['imps']];
        $player['translations'] = ['Buff attack' => 'Angriff durch Buffs', '%s hitpoints a round' => '%s Lebenspunkte pro Runde',
            '`7(%s rounds left)`0' => '`7(noch %s Runden)`0', '(%s damage a round)' => '(%s Schaden pro Runde)'];
        self::assertSame([
            'Angriff durch Buffs' => '+20% (noch 12 Runden)',
            'Buff defense' => '+10% (noch 12 Runden)',
            'Life drain' => '10% of the damage you deal (noch 7 Runden)',
            'Regeneration' => '+3 Lebenspunkte pro Runde (noch 7 Runden)',
            'Minions' => '2 (2-8 Schaden pro Runde) (noch 4 Runden)',
        ], $this->buffTotals($this->render($player)['html']));
    }

    /** The text of the Buffs card's list of buffs, without the totals under it. */
    private function buffList(string $html): string
    {
        self::assertSame(1, preg_match('#<h2 class="rz-stathead">(?:<img class="rz-labelicon"[^>]*>)?Buffs</h2>(.*?)</section>#s', $html, $m));
        $list = explode('<div class="rz-statrow">', $m[1], 2)[0];
        return trim((string)preg_replace('/\s+/', ' ', strip_tags($list)));
    }

    /** @return array<string, string> label => value text of the totals rows in the Buffs card, in order */
    private function buffTotals(string $html): array
    {
        self::assertSame(1, preg_match('#<h2 class="rz-stathead">(?:<img class="rz-labelicon"[^>]*>)?Buffs</h2>(.*?)</section>#s', $html, $m));
        preg_match_all('#<div class="rz-statrow"><span class="rz-statlabel">(.*?)</span><span class="rz-statvalue">(.*?)</span></div>#s', $m[1], $rows);
        self::assertSame(substr_count($m[1], 'class="rz-statrow"'), count($rows[1]));
        return array_combine(array_map(fn (string $v) => trim(strip_tags($v)), $rows[1]),
            array_map(fn (string $v) => trim((string)preg_replace('/\s+/', ' ', strip_tags($v))), $rows[2]));
    }

    /**
     * Every label of the panel, in order, with the icon before it: [component, label text, icon name or null]. Each icon
     * is the label element's first child, a decorative 16px image: alt="", aria-hidden="true", width and height 16, an
     * assets/icons/ file that exists. No icon stands anywhere else.
     *
     * @return list<array{0: string, 1: string, 2: string|null}>
     */
    private function icons(string $html): array
    {
        $doc = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NOERROR, 'UTF-8');
        $found = [];
        $icons = 0;
        foreach ($doc->querySelectorAll('.rz-statbar-label, .rz-equiprow-label, .rz-stathead, .rz-statlabel') as $label) {
            $component = ['rz-statbar-label' => 'statbar', 'rz-equiprow-label' => 'equiprow',
                'rz-stathead' => 'stathead', 'rz-statlabel' => 'statlabel'][$label->getAttribute('class')];
            $name = null;
            $first = $label->firstChild;
            if ($first instanceof \Dom\Element && $first->localName === 'img') {
                self::assertSame('rz-labelicon', $first->getAttribute('class'));
                self::assertSame(1, preg_match('#\Aassets/icons/([a-z]+(?:-[a-z]+)*)\.svg\z#', (string)$first->getAttribute('src'), $m));
                self::assertFileExists(self::ROOT . '/' . $first->getAttribute('src'));
                self::assertSame(['', 'true', '16', '16'], [$first->getAttribute('alt'), $first->getAttribute('aria-hidden'),
                    $first->getAttribute('width'), $first->getAttribute('height')]);
                $name = $m[1];
                $icons++;
            }
            $found[] = [$component, trim($label->textContent ?? ''), $name];
        }
        // An icon only ever before a label.
        self::assertSame($icons, $doc->querySelectorAll('img.rz-labelicon')->length);
        self::assertSame($icons, substr_count($html, 'assets/icons/'));
        return $found;
    }

    /**
     * The panel's portrait.
     *
     * @return array{src: string, alt: string}|null
     */
    private function portrait(string $html): ?array
    {
        // At the file's own size: the custom race portraits (maintenance task 50) are 1146x1372; the CSS sets the width.
        self::assertLessThanOrEqual(1, preg_match_all('#<img class="rz-statportrait" src="([^"]*)" alt="([^"]*)" width="1146" height="1372">#', $html, $m));
        return isset($m[1][0]) ? ['src' => $m[1][0], 'alt' => html_entity_decode($m[2][0], ENT_QUOTES)] : null;
    }

    /** The text in the element with this class, tags stripped. */
    private function text(string $html, string $class): string
    {
        self::assertSame(1, preg_match('#<(\w+) class="' . $class . '">(.*?)</\1>#s', $html, $m), $class);
        return trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES));
    }

    /**
     * The bars: their kind, label, value text, fill and caption (null: a bar with a maximum, which has none).
     *
     * @return list<array{kind: string, label: string, value: string, percent: string, caption: string|null}>
     */
    private function bars(string $html): array
    {
        preg_match_all('#<div class="rz-statbar rz-statbar-([a-z]+)"><div class="rz-statbar-text"><span class="rz-statbar-label">(?:<img class="rz-labelicon"[^>]*>)?([^<]*)</span>'
            . '<span class="rz-statbar-value">(.*?)</span></div><div class="rz-statbar-track" aria-hidden="true"><div class="rz-statbar-fill rz-fill-([0-9]+)"></div></div>'
            . '(?:<div class="rz-statbar-caption">(.*?)</div>)?</div>#s', $html, $m, PREG_SET_ORDER);
        self::assertSame(substr_count($html, 'class="rz-statbar '), count($m));
        return array_map(fn (array $bar) => ['kind' => $bar[1], 'label' => $bar[2], 'value' => trim(strip_tags($bar[3])),
            'percent' => $bar[4], 'caption' => isset($bar[5]) ? strip_tags($bar[5]) : null], $m);
    }

    /**
     * The stat rows, label => value text: the first list of rows (issue #94: the stats are rows like the equipment's,
     * in the same parts; they were two columns of tiles until then, and none is left).
     *
     * @return array<string, string>
     */
    private function tiles(string $html): array
    {
        self::assertStringNotContainsString('rz-stattile', $html);
        return $this->rowlist($html, 0);
    }

    /** @return array<string, string> equipment label => value text: the second list of rows, after the stats' */
    private function equipment(string $html): array
    {
        return $this->rowlist($html, 1);
    }

    /**
     * One of the card's two lists of rows (equiprows): the stats', then the equipment's; every row is in one of them.
     *
     * @return array<string, string> label => value text
     */
    private function rowlist(string $html, int $which): array
    {
        preg_match_all('#<div class="rz-equiprows">((?:\s*<div class="rz-equiprow">.*?</div>)*)\s*</div>#s', $html, $lists);
        self::assertCount(2, $lists[1]);
        self::assertSame(2, substr_count($html, 'class="rz-equiprows"'));
        preg_match_all('#<div class="rz-equiprow"><span class="rz-equiprow-label">(.*?)</span><span class="rz-equiprow-value">(.*?)</span></div>#s', $lists[1][$which], $m);
        self::assertSame(substr_count($lists[1][$which], 'class="rz-equiprow"'), count($m[1]));
        return array_combine(array_map(fn (string $v) => trim(strip_tags($v)), $m[1]), array_map(fn (string $v) => trim(strip_tags($v)), $m[2]));
    }

    /** @return list<string> the titles of the sections after the card, in order */
    private function sections(string $html): array
    {
        preg_match_all('#<section class="rz-card rz-statsection"><h2 class="rz-stathead">(.*?)</h2>#s', $html, $m);
        return array_map(fn (string $v) => trim(strip_tags($v)), $m[1]);
    }

    /** The text of the first section with this title. */
    private function section(string $html, string $title): string
    {
        self::assertSame(1, preg_match('#<h2 class="rz-stathead">(?:<img class="rz-labelicon"[^>]*>)?' . preg_quote($title, '#') . '</h2>(.*?)</section>#s', $html, $m), $title);
        return trim((string)preg_replace('/\s+/', ' ', strip_tags($m[1])));
    }

    /** @return array<string, string> the label => value rows of the first section with this title */
    private function rows(string $html, string $title): array
    {
        self::assertSame(1, preg_match('#<h2 class="rz-stathead">(?:<img class="rz-labelicon"[^>]*>)?' . preg_quote($title, '#') . '</h2>(.*?)</section>#s', $html, $m), $title);
        preg_match_all('#<div class="rz-statrow"><span class="rz-statlabel">(.*?)</span><span class="rz-statvalue">(.*?)</span></div>#s', $m[1], $rows);
        return array_combine(array_map(fn (string $v) => trim(strip_tags($v)), $rows[1]), array_map(fn (string $v) => trim(strip_tags($v)), $rows[2]));
    }

    /**
     * Renders the panel through tests/fixtures/charstats-render.php from the tree's root.
     *
     * @param array<string, mixed> $input
     * @return array{html: string, output: string, hooks: list<string>}
     */
    private function render(array $input): array
    {
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', 'tests/fixtures/charstats-render.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, (string)realpath(self::ROOT));
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode($input, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $err . $out);
        self::assertSame('', $err);
        $page = json_decode($out, true);
        self::assertIsArray($page, $out);
        // Nothing the panel printed into the page (a template warning would be).
        self::assertSame('', $page['output']);
        return $page;
    }
}
