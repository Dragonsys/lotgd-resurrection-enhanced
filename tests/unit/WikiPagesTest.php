<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use LogdWiki\Build;
use LogdWiki\GearPages;
use LogdWiki\Manifest;
use LogdWiki\MonsterPages;
use LogdWiki\Naming;
use LogdWiki\Page;
use LogdWiki\PeoplePages;
use LogdWiki\Publisher;
use LogdWiki\ReferencePages;
use LogdWiki\Templates;
use LogdWiki\Uploads;

require_once __DIR__ . '/../../scripts/wiki/lib/autoload.php';

/**
 * The page builders of the wiki generator (maintenance task 165, issue #266): one page for each creature, the level
 * indexes, a name two creatures share, the shops' tier tables, the masters, the manifest of the titles a build owns and the
 * publisher that refuses any title outside the game's own. The builders take plain arrays, so no game or database runs here.
 */
final class WikiPagesTest extends TestCase
{
    /** @return array{id: int, name: string, level: int, weapon: string, lose: string, win: string, gold: int, exp: int, health: int, attack: int, defense: int, graveyard: bool} */
    private static function creature(int $id, string $name, int $level, bool $graveyard = false, string $weapon = 'Club', string $lose = '', string $win = ''): array
    {
        return ['id' => $id, 'name' => $name, 'level' => $level, 'weapon' => $weapon, 'lose' => $lose, 'win' => $win, 'gold' => 36, 'exp' => 14,
            'health' => 10, 'attack' => 1, 'defense' => 1, 'graveyard' => $graveyard];
    }

    /** @return list<array{id: int, name: string, level: int, weapon: string, lose: string, win: string, gold: int, exp: int, health: int, attack: int, defense: int, graveyard: bool}> */
    private static function creatures(): array
    {
        return [
            self::creature(1, 'Thieving Kender', 1, true, 'Whirling Hoopak', 'You `&win`0.', ''),
            self::creature(2, "Man {{from}} the [[woods]] | a=b <i> ''x'' __TOC__", 1, false, 'Pipe|Weapon', 'Well done %w, mind my %X!', 'Ha, %W wins'),
            self::creature(3, 'Loneliness', 2),
            self::creature(4, 'Loneliness', 3),
            self::creature(5, 'Twin', 3),
            self::creature(6, 'Twin', 3),
        ];
    }

    /** @return array{name: string, level: int, weapon: string, attack: int, defense: int, health: int} */
    private static function dragon(): array
    {
        return ['name' => 'Green Dragon', 'level' => 18, 'weapon' => 'Great Flaming Maw', 'attack' => 45, 'defense' => 25, 'health' => 300];
    }

    /** @return array<string, Page> */
    private static function byTitle(array $pages): array
    {
        $out = [];
        foreach ($pages as $page) {
            $out[$page->title] = $page;
        }
        return $out;
    }

    public function testEveryCreatureGetsAPageAndEveryLevelAnIndex(): void
    {
        $pages = self::byTitle(MonsterPages::build(self::creatures(), self::dragon(), [1 => 'LoGD creature Thieving Kender.webp'], null));
        self::assertArrayHasKey('LoGD:Monsters/Thieving Kender', $pages);
        foreach (['LoGD:Monsters', 'LoGD:Monsters/Level 1', 'LoGD:Monsters/Level 2', 'LoGD:Monsters/Level 3', 'LoGD:Monsters/Green Dragon'] as $title) {
            self::assertArrayHasKey($title, $pages, $title);
        }
        $kender = $pages['LoGD:Monsters/Thieving Kender']->text;
        self::assertStringContainsString("| image = LoGD creature Thieving Kender.webp\n", $kender);
        self::assertStringContainsString("| graveyard = yes\n", $kender);
        self::assertStringContainsString("| defeated = You win.\n", $kender);
        self::assertStringNotContainsString('| victory', $kender, 'a creature with no win line leaves the row out');
        self::assertStringContainsString('[[Category:LoGD graveyard monsters]]', $kender);
    }

    public function testLevelIndexLinksItsNeighboursAndEveryCreature(): void
    {
        $pages = self::byTitle(MonsterPages::build(self::creatures(), self::dragon(), [], null));
        $level = $pages['LoGD:Monsters/Level 2']->text;
        self::assertStringStartsWith('{{LoGD level nav|previous=[[LoGD:Monsters/Level 1|Level 1]]|next=[[LoGD:Monsters/Level 3|Level 3]]}}', $level);
        self::assertStringContainsString('[[LoGD:Monsters/Loneliness (level 2)|Loneliness]]', $level);
        $first = $pages['LoGD:Monsters/Level 1']->text;
        self::assertStringStartsWith('{{LoGD level nav|next=[[LoGD:Monsters/Level 2|Level 2]]}}', $first);
    }

    public function testTwoCreaturesWithOneNameAreToldApartByLevelAndThenById(): void
    {
        $names = Naming::creatures(self::creatures());
        self::assertSame('Loneliness (level 2)', $names[3]);
        self::assertSame('Loneliness (level 3)', $names[4]);
        self::assertSame('Twin (level 3, no. 5)', $names[5]);
        self::assertSame('Twin (level 3, no. 6)', $names[6]);
        self::assertSame('Thieving Kender', $names[1]);
        $pages = self::byTitle(MonsterPages::build(self::creatures(), self::dragon(), [], null));
        self::assertArrayHasKey('LoGD:Monsters/Loneliness (level 2)', $pages);
        self::assertArrayHasKey('LoGD:Monsters/Loneliness (level 3)', $pages);
        $choice = $pages['LoGD:Monsters/Loneliness']->text;
        self::assertStringContainsString('[[LoGD:Monsters/Loneliness (level 2)|Loneliness (level 2)]]', $choice);
        self::assertStringContainsString('[[LoGD:Monsters/Loneliness (level 3)|Loneliness (level 3)]]', $choice);
        self::assertArrayHasKey('LoGD:Monsters/Twin', $pages);
    }

    public function testANameFullOfMarkupCannotBreakThePage(): void
    {
        $pages = MonsterPages::build(self::creatures(), self::dragon(), [], null);
        $found = null;
        foreach ($pages as $p) {
            if (str_starts_with($p->title, 'LoGD:Monsters/Man ')) {
                $found = $p;
            }
        }
        self::assertNotNull($found, 'the page of the strange name exists');
        // Outside the template calls and the table markup the generator writes itself, no raw markup is left from the name.
        self::assertStringContainsString('| name = Man &#123;&#123;from&#125;&#125; the &#91;&#91;woods&#93;&#93; &#124; a&#61;b &lt;i&gt; &#39;&#39;x&#39;&#39; &#95;&#95;TOC&#95;&#95;', $found->text);
        self::assertStringContainsString('| weapon = Pipe&#124;Weapon', $found->text);
        self::assertStringContainsString('| defeated = Well done (your name), mind my Pipe&#124;Weapon!', $found->text);
        self::assertStringContainsString('| victory = Ha, ', $found->text);
        self::assertStringNotContainsString('<i>', $found->text);
        self::assertStringNotContainsString('__TOC__', $found->text);
        foreach ($pages as $p) {
            self::assertDoesNotMatchRegularExpression('/\{\{[^}\n]*[|}]\s*\{\{from/', $p->text);
            self::assertStringNotContainsString('{{from}}', $p->text);
            self::assertStringNotContainsString('[[woods]]', $p->text);
        }
    }

    public function testTheSameInputGivesTheSameBytes(): void
    {
        $first = MonsterPages::build(self::creatures(), self::dragon(), [1 => 'a.webp'], 'dragon.webp');
        $second = MonsterPages::build(self::creatures(), self::dragon(), [1 => 'a.webp'], 'dragon.webp');
        self::assertCount(count($first), $second);
        foreach ($first as $i => $page) {
            self::assertSame($page->title, $second[$i]->title);
            self::assertSame($page->text, $second[$i]->text);
            self::assertSame($page->fileName(), $second[$i]->fileName());
            self::assertStringEndsWith("\n", $page->text);
            self::assertStringNotContainsString("\r", $page->text);
            self::assertDoesNotMatchRegularExpression('/\d{4}-\d{2}-\d{2}/', $page->text, 'no date in a page');
        }
    }

    public function testTheShopPagesHoldOneTableForEveryTier(): void
    {
        $items = [];
        foreach ([0, 1, 12] as $tier) {
            foreach ([1, 2] as $power) {
                $items[] = ['id' => count($items) + 1, 'name' => 'Item ' . $tier . '-' . $power . ($tier === 12 ? ' = best|' : ''), 'price' => 1000 * $power, 'power' => $power, 'tier' => $tier];
            }
        }
        $pages = self::byTitle(GearPages::build($items, $items));
        self::assertSame(['LoGD:Weapons', 'LoGD:Armor', 'LoGD:Armour'], array_keys($pages));
        $weapons = $pages['LoGD:Weapons']->text;
        self::assertSame(3, substr_count($weapons, '{| class="wikitable sortable"'));
        self::assertStringContainsString("== Tier 12 ==\nFor characters with 12 or more dragon kills.", $weapons);
        self::assertStringContainsString("== Tier 1 ==\nFor characters with 1 dragon kill.", $weapons);
        self::assertStringContainsString('{{LoGD item row|Item 12-2 &#61; best&#124;|2000|2}}', $weapons);
        self::assertStringContainsString('! Name !! Price (gold) !! Damage', $weapons);
        self::assertStringContainsString('! Name !! Price (gold) !! Defense', $pages['LoGD:Armor']->text);
        self::assertSame("#REDIRECT [[LoGD:Armor]]\n", $pages['LoGD:Armour']->text);
    }

    public function testMastersGetAnOverviewAndAPageEach(): void
    {
        $masters = [
            ['id' => 1, 'name' => 'Mireraband', 'level' => 1, 'weapon' => 'Small Dagger', 'lose' => "Well done %w`&, you really know how to use your %x.", 'win' => 'You should have known you were no match for my %X', 'health' => 12, 'attack' => 2, 'defense' => 2],
            ['id' => 2, 'name' => 'Fie', 'level' => 2, 'weapon' => 'Short Sword', 'lose' => '', 'win' => '', 'health' => 22, 'attack' => 4, 'defense' => 4],
        ];
        $experience = [1 => [0 => 100, 1 => 125], 2 => [0 => 400, 1 => 450]];
        $pages = self::byTitle(PeoplePages::masters($masters, $experience, [1 => 'LoGD master Mireraband.webp']));
        $titles = array_keys($pages);
        sort($titles);
        self::assertSame(['LoGD:Masters', 'LoGD:Masters/Fie', 'LoGD:Masters/Mireraband'], $titles);
        $page = $pages['LoGD:Masters/Mireraband']->text;
        self::assertStringContainsString("| experience = 100\n", $page);
        self::assertStringContainsString('| defeated = Well done (your name), you really know how to use your (your weapon).', $page);
        self::assertStringContainsString('| victory = You should have known you were no match for my Small Dagger', $page);
        self::assertStringNotContainsString('| victory', $pages['LoGD:Masters/Fie']->text);
        self::assertStringContainsString('|| 1 || [[LoGD:Masters/Mireraband|Mireraband]] || Small Dagger || 12 || 2 || 2 || 100', $pages['LoGD:Masters']->text);
    }

    public function testTheExperienceAndTitlePagesListEveryRow(): void
    {
        $table = [];
        foreach ([1, 2] as $level) {
            foreach (ReferencePages::EXPERIENCE_KILLS as $kills) {
                $table[$level][$kills] = 1000 * $level + $kills;
            }
        }
        $page = ReferencePages::experience($table);
        self::assertSame('LoGD:Experience', $page->title);
        self::assertStringContainsString('| 2 || 2,000 || 2,001 || 2,002 || 2,005 || 2,010 || 2,020', $page->text);
        $titles = ReferencePages::titles([['dk' => 0, 'male' => 'Farmboy', 'female' => 'Farmgirl'], ['dk' => 31, 'male' => 'God', 'female' => 'Goddess']]);
        self::assertStringContainsString("| 31 || God || Goddess\n", $titles->text);
    }

    public function testTwoPagesWithOneTitleStopTheBuild(): void
    {
        Build::assertUnique([new Page('LoGD:Monsters/A', 'x', 'monster'), new Page('LoGD:Monsters/B', 'x', 'monster')]);
        $this->expectException(\RuntimeException::class);
        Build::assertUnique([new Page('LoGD:Monsters/A', 'x', 'monster'), new Page('LoGD:Monsters/A', 'y', 'monster')]);
    }

    public function testAPageNeedsALegalTitle(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Page('LoGD:Monsters/[bad]', 'x', 'monster');
    }

    public function testTheManifestListsEveryPageAndUploadInOrderWithoutDates(): void
    {
        $pages = [new Page('LoGD:B', "two\r\n", 'x'), new Page('LoGD:A', 'one', 'x')];
        $uploads = [['source' => 'assets/custom/a.webp', 'name' => 'LoGD creature Z.webp', 'kind' => 'creature', 'description' => 'd', 'licence' => 'Art by Dragonsys, CC BY-SA 4.0'],
            ['source' => 'assets/custom/b.webp', 'name' => 'LoGD creature A.webp', 'kind' => 'creature', 'description' => 'd', 'licence' => 'Art by Dragonsys, CC BY-SA 4.0']];
        $manifest = Manifest::create($pages, $uploads, '2.0.0-dev');
        self::assertSame(['LoGD:A', 'LoGD:B'], array_column($manifest['pages'], 'title'));
        self::assertSame(['LoGD creature A.webp', 'LoGD creature Z.webp'], array_column($manifest['uploads'], 'name'));
        self::assertSame($manifest, Manifest::create(array_reverse($pages), array_reverse($uploads), '2.0.0-dev'));
        self::assertSame("two\n", $pages[0]->text);
        self::assertSame(hash('sha256', "one\n"), $manifest['pages'][0]['sha256']);
    }

    public function testTemplateFilesNameTheirTitles(): void
    {
        self::assertSame('Template:LoGD monster', Templates::titleOf('Template_LoGD_monster.wiki'));
        self::assertSame('Category:LoGD graveyard monsters', Templates::titleOf('Category_LoGD_graveyard_monsters.wiki'));
        $this->expectException(\RuntimeException::class);
        Templates::titleOf('Template_Other_game.wiki');
    }

    public function testThePublisherPlansPicturesFirstAndOnlyTheGamesOwnTitles(): void
    {
        $manifest = [
            'game_version' => '2.0.0-dev',
            'pages' => [
                ['title' => 'LoGD:Monsters', 'file' => 'pages/a.wiki'], ['title' => 'Template:LoGD navbox', 'file' => 'pages/b.wiki'],
                ['title' => 'Category:LoGD monsters', 'file' => 'pages/c.wiki'],
            ],
            'uploads' => [['name' => 'LoGD creature A.webp', 'source' => 'assets/custom/portraits/creature/1.webp', 'description' => 'files/a.txt']],
        ];
        $plan = Publisher::plan($manifest, '/out');
        self::assertSame(['upload', 'category', 'template', 'page'], array_column($plan, 'kind'));
        self::assertSame(['put', 'LoGD:Monsters', '/out/pages/a.wiki', '--summary', 'Rebuild from game data 2.0.0-dev'], $plan[3]['args']);
        self::assertSame('upload', $plan[0]['args'][0]);
        self::assertSame('LoGD creature A.webp', $plan[0]['args'][2]);
        self::assertContains('--description-file', $plan[0]['args']);
        self::assertNotContains('--replace', $plan[0]['args']);
        self::assertContains('--replace', Publisher::plan($manifest, '/out', 'uploads', true)[0]['args']);
        self::assertSame(['page'], array_column(Publisher::plan($manifest, '/out', 'pages'), 'kind'));
        self::assertSame(['category', 'template'], array_column(Publisher::plan($manifest, '/out', 'templates'), 'kind'));

        foreach (['Main Page', 'BNT:Forest', 'Template:Infobox', 'RealmForge:Dynasty/Turns', 'LoGD'] as $foreign) {
            try {
                Publisher::plan(['pages' => [['title' => $foreign, 'file' => 'x']]] + $manifest, '/out');
                self::fail($foreign . ' was accepted');
            } catch (\RuntimeException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(\RuntimeException::class);
        Publisher::assertOwnedFile('Dragon.webp');
    }

    public function testUploadDescriptionsSayGeneratedByDragonsysAndGiveTheLicence(): void
    {
        $text = Uploads::description('Portrait of the forest creature [[LoGD:Monsters/X|X]] (level 1)', 'assets/custom/portraits/creature/1.webp',
            ['credit' => 'Art by Dragonsys, CC BY-SA 4.0', 'url' => 'https://creativecommons.org/licenses/by-sa/4.0/']);
        self::assertStringContainsString('Generated by Dragonsys.', $text);
        self::assertStringContainsString('Art by Dragonsys, [https://creativecommons.org/licenses/by-sa/4.0/ CC BY-SA 4.0]', $text);
        self::assertStringContainsString('[[Category:LoGD portraits]]', $text);
        self::assertDoesNotMatchRegularExpression('/prompt|drawn|made by/i', $text);
    }

    public function testUploadsNeedACataloguedPictureAndALicenceFile(): void
    {
        $root = sys_get_temp_dir() . '/wiki-uploads-' . bin2hex(random_bytes(4));
        foreach (['assets/custom/portraits/creature', 'assets/custom/portraits/master', 'assets/custom/portraits/mount', 'assets/custom/portraits/race', 'assets/villages/monsters'] as $dir) {
            mkdir($root . '/' . $dir, 0777, true);
        }
        $licence = "Legend of the Green Dragon: Enhanced, art by Dragonsys\n\nThe art is licensed under CC BY-SA 4.0,\nhttps://creativecommons.org/licenses/by-sa/4.0/ .\n\nCredit to use wherever this art is shown or shared outside the game:\n\n    Art by Dragonsys, CC BY-SA 4.0\n";
        file_put_contents($root . '/assets/custom/LICENSE', $licence);
        file_put_contents($root . '/assets/villages/LICENSE', $licence);
        file_put_contents($root . '/assets/custom/portraits/creature/1.webp', 'picture one');
        file_put_contents($root . '/assets/custom/portraits/race/elf-female.webp', 'elf');
        file_put_contents($root . '/assets/villages/monsters/footpad.webp', 'footpad');
        $sums = hash('sha256', 'picture one') . "  ./portraits/creature/1.webp\n" . hash('sha256', 'elf') . "  ./portraits/race/elf-female.webp\n";
        file_put_contents($root . '/assets/custom/SHA256SUMS', $sums);
        try {
            $plan = Uploads::plan($root, [self::creature(1, 'Thieving Kender', 1)], [], [], [
                ['slug' => 'footpad', 'level' => 5, 'name' => 'Highway Footpad', 'weapon' => 'Sap', 'type' => 'humanoid', 'lose' => '', 'win' => ''],
            ]);
            self::assertSame([1 => 'LoGD creature Thieving Kender.webp'], $plan->creatureImages());
            self::assertSame(['LoGD creature Thieving Kender.webp', 'LoGD race Elf female.webp', 'LoGD road monster Highway Footpad.webp'], array_column($plan->uploads(), 'name'));
            self::assertSame('Art by Dragonsys, CC BY-SA 4.0', $plan->uploads()[0]['licence']);

            file_put_contents($root . '/assets/custom/portraits/creature/1.webp', 'changed picture');
            try {
                Uploads::plan($root, [self::creature(1, 'Thieving Kender', 1)], [], [], []);
                self::fail('a picture that is not in the checksum list was accepted');
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('SHA256SUMS', $e->getMessage());
            }
            file_put_contents($root . '/assets/custom/portraits/creature/1.webp', 'picture one');
            file_put_contents($root . '/assets/custom/LICENSE', "No credit line here.\n");
            $this->expectException(\RuntimeException::class);
            Uploads::plan($root, [self::creature(1, 'Thieving Kender', 1)], [], [], []);
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
