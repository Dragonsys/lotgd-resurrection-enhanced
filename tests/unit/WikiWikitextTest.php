<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LogdWiki\PeoplePages;
use LogdWiki\Wikitext;

require_once __DIR__ . '/../../scripts/wiki/lib/autoload.php';

/**
 * The wikitext builders of the wiki generator (maintenance task 165, issue #266, scripts/wiki/lib/Wikitext.php): the
 * game's colour codes and placeholders come out as plain words, and every name or line a page prints is escaped so the
 * parser cannot read it as markup. The same input always gives the same bytes.
 */
final class WikiWikitextTest extends TestCase
{
    public function testColourCodesAreTakenOut(): void
    {
        self::assertSame('Well done, you win.', Wikitext::plain('`&Well `^done`0, you`n`@win.`0'));
        self::assertSame('Two lines', Wikitext::plain("Two`nlines"));
        self::assertSame('Ends with a tick', Wikitext::plain('Ends with a tick`'));
        self::assertSame('', Wikitext::plain(null));
    }

    public function testPlaceholdersBecomeWordsAndTheMonstersOwnNameAndWeapon(): void
    {
        $line = Wikitext::speech('Well done %w`&, you handled my %X and %W wells; %o left %p %x, %s.', 'Fie', 'Short Sword');
        self::assertSame('Well done (your name), you handled my Short Sword and Fie wells; (he or she) left (his or her) (your weapon), (him or her).', $line);
        self::assertSame('Meet (its name) with (its weapon)', Wikitext::speech('Meet {badguy} with {creatureweapon}'));
    }

    /** @return array<string, array{string, string}> */
    public static function dangerousText(): array
    {
        return [
            'pipe' => ['a|b', 'a&#124;b'],
            'link brackets' => ['[[Main Page]]', '&#91;&#91;Main Page&#93;&#93;'],
            'template braces' => ['{{LoGD monster}}', '&#123;&#123;LoGD monster&#125;&#125;'],
            'equals sign' => ['1 + 1 = 2', '1 + 1 &#61; 2'],
            'html' => ['<script>x</script>', '&lt;script&gt;x&lt;/script&gt;'],
            'ampersand' => ['Tom & Jerry', 'Tom &amp; Jerry'],
            'bold and italic' => ["it's ''quoted'' and '''bold'''", "it's &#39;&#39;quoted&#39;&#39; and &#39;&#39;&#39;bold&#39;&#39;&#39;"],
            'signature' => ['sign ~~~~ here', 'sign &#126;&#126;&#126;&#126; here'],
            'magic word' => ['__NOTOC__ now', '&#95;&#95;NOTOC&#95;&#95; now'],
            'bare link' => ['see http://example.test/x', 'see http&#58;//example.test/x'],
            'leading list marker' => ['* not a list', '&#42; not a list'],
            'leading indent' => [': not an indent', '&#58; not an indent'],
            'line breaks' => ["two\nlines\r\nhere", 'two lines here'],
        ];
    }

    #[DataProvider('dangerousText')]
    public function testEscapedTextHoldsNothingTheParserReads(string $raw, string $expected): void
    {
        $escaped = Wikitext::esc($raw);
        self::assertSame($expected, $escaped);
        self::assertSame(0, preg_match('/[|\[\]{}<>=]|\'\'|~~~|__|:\/\/|^[*#:;-]/', $escaped), 'raw markup left in: ' . $escaped);
    }

    public function testPlainWordsAreLeftAlone(): void
    {
        self::assertSame("Jack O'Lantern, 80's Glam Rocker (level 3)", Wikitext::esc("Jack O'Lantern, 80's Glam Rocker (level 3)"));
    }

    public function testTitlesNeverHoldWhatATitleCannot(): void
    {
        self::assertSame('LoGD:Monsters/AC-DC (live) here', Wikitext::title('Monsters', 'AC/DC [live] here'));
        self::assertSame('LoGD:Monsters/Odd name', Wikitext::title('Monsters', 'Odd #<name>'));
        self::assertSame('LoGD:Monsters/Pipe-here', Wikitext::title('Monsters', 'Pipe|here'));
        self::assertSame('LoGD:Monsters/A-B', Wikitext::title('Monsters', 'A:B'));
        self::assertSame('LoGD:Monsters/Two words', Wikitext::title('Monsters', '`@Two_words`0'));
        self::assertSame('LoGD:Masters', Wikitext::title('Masters'));
    }

    public function testFileNamesCarryTheGamePrefix(): void
    {
        self::assertSame('LoGD creature Thieving Kender.webp', Wikitext::fileName('creature', 'Thieving Kender'));
        self::assertSame('LoGD master Unélith.webp', Wikitext::fileName('master', 'Unélith'));
        $this->expectException(\InvalidArgumentException::class);
        Wikitext::fileName('creature', '#<>');
    }

    public function testTemplateCallsEscapeTheirValuesAndSkipNulls(): void
    {
        $call = Wikitext::template('LoGD monster', ['name' => 'A|B={{x}}', 'image' => null, 'level' => 3]);
        self::assertSame("{{LoGD monster\n| name = A&#124;B&#61;&#123;&#123;x&#125;&#125;\n| level = 3\n}}", $call);
        self::assertSame('{{LoGD item row|Rake &#124; Hoe|48|1}}', Wikitext::inline('LoGD item row', ['Rake | Hoe', 48, 1]));
    }

    public function testLinksPicturesAndNumbers(): void
    {
        self::assertSame('[[LoGD:Monsters/Level 3|Level 3]]', Wikitext::link('LoGD:Monsters/Level 3', 'Level 3'));
        self::assertSame('[[File:LoGD creature X.webp|40px|alt=A &#61; B|link=LoGD:Monsters/X]]', Wikitext::picture('LoGD creature X.webp', 40, 'A = B', 'LoGD:Monsters/X'));
        self::assertSame('1,575', Wikitext::number(1575));
        self::assertSame('1 creature', Wikitext::count(1, 'creature', 'creatures'));
        self::assertSame('20 creatures', Wikitext::count(20, 'creature', 'creatures'));
    }

    public function testFileNamesOnDiskAreAsciiAndUnique(): void
    {
        self::assertSame('logd-monsters-un-lith', Wikitext::slug('LoGD:Monsters/Unélith'));
        self::assertSame('page', Wikitext::slug('???'));
        self::assertLessThanOrEqual(60, strlen(Wikitext::slug(str_repeat('word ', 40))));
    }

    public function testMountBuffsAndCompanionAbilitiesAreReadAsWords(): void
    {
        $buff = ['name' => '`&Pony Attack', 'rounds' => '20', 'atkmod' => '1.2', 'roundmsg' => 'x'];
        self::assertSame('Pony Attack: attack x1.2 for 20 rounds', PeoplePages::buff($buff));
        self::assertSame('no combat effect', PeoplePages::buff([]));
        self::assertSame('Fights (1), Heals (2)', PeoplePages::abilities(['fight' => '1', 'heal' => '2', 'magic' => '0', 'defend' => false]));
        self::assertSame('none', PeoplePages::abilities([]));
        self::assertSame('573 gold and 4 gems', PeoplePages::price(573, 4));
        self::assertSame('1 gem', PeoplePages::price(0, 1));
        self::assertSame('free', PeoplePages::price(0, 0));
    }
}
