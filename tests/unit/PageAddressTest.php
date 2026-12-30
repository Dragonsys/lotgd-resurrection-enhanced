<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Resurrection\Http\PageAddress;
use Resurrection\Security\NavigationState;

/**
 * Where a page answers (maintenance task 164, issue #102; src/Http/PageAddress.php): the 23 staff pages answer in
 * staff/, the page key and the address are the two spellings of one page, every page carries a base element for the
 * game's folder, and a redirect from a staff page leaves from the game's folder.
 */
final class PageAddressTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    public function testTheStaffPagesAreTheFilesInTheStaffFolderAndNoneIsLeftInTheGameFolder(): void
    {
        $inFolder = array_map('basename', glob(self::ROOT . '/staff/*.php') ?: []);
        sort($inFolder);
        $listed = PageAddress::STAFF_PAGES;
        sort($listed);
        self::assertSame($listed, $inFolder);
        self::assertCount(23, $listed);
        foreach ($listed as $file) {
            self::assertFileDoesNotExist(self::ROOT . '/' . $file, "$file stays out of the game's folder");
        }
    }

    public function testNoFileInTheTopFolderIsOutsideTheAgreedList(): void
    {
        $top = array_map('basename', glob(self::ROOT . '/*.php') ?: []);
        sort($top);
        $agreed = ['about.php', 'account.php', 'armor.php', 'badnav.php', 'bank.php', 'bio.php', 'clan.php', 'create.php',
            'cron.php', 'dragon.php', 'forest.php', 'game_listing.php', 'gardens.php', 'getready.php', 'graveyard.php',
            'gypsy.php', 'healer.php', 'hof.php', 'home.php', 'index.php', 'inn.php', 'list.php', 'lodge.php', 'login.php',
            'mail.php', 'mercenarycamp.php', 'motd.php', 'newday.php', 'news.php', 'petition.php', 'prefs.php',
            'privacy.php', 'pvp.php', 'referral.php', 'rock.php', 'runmodule.php', 'setup.php', 'shades.php', 'stables.php',
            'train.php', 'village.php', 'weapons.php', 'webcron.php'];
        // The page list is checked as a whole: a page added or removed means this list, the host guide's upload
        // list and the sample server rules are looked at together.
        self::assertSame(array_values(array_diff($top, $agreed)), [], 'a PHP file in the top folder that is not agreed');
        self::assertSame(array_values(array_diff($agreed, $top)), [], 'an agreed page that is not in the top folder');
        foreach (['common.php', 'battle.php', 'installer.php'] as $gone) {
            self::assertNotContains($gone, $top);
        }
        self::assertFileExists(self::ROOT . '/lib/common.php');
        self::assertFileExists(self::ROOT . '/lib/battle.php');
    }

    public function testTheIconsAreWhereTheyWereMovedTo(): void
    {
        self::assertFileExists(self::ROOT . '/assets/brand/favicon.png');
        self::assertFileExists(self::ROOT . '/assets/brand/favicon.svg');
        self::assertFileDoesNotExist(self::ROOT . '/favicon.png');
        self::assertFileDoesNotExist(self::ROOT . '/favicon.svg');
        self::assertFileExists(self::ROOT . '/favicon.ico');
        self::assertFileExists(self::ROOT . '/apple-touch-icon.png');
    }

    /** @return array<string, array{string, string, string}> */
    public static function links(): array
    {
        return [
            'a staff page' => ['user.php', 'staff/user.php', 'user.php'],
            'with a query' => ['user.php?op=edit&userid=3', 'staff/user.php?op=edit&userid=3', 'user.php?op=edit&userid=3'],
            'with a fragment' => ['configuration.php#top', 'staff/configuration.php#top', 'configuration.php#top'],
            'already an address' => ['staff/moderate.php?area=x', 'staff/moderate.php?area=x', 'moderate.php?area=x'],
            'a page in the game folder' => ['village.php', 'village.php', 'village.php'],
            'a page in the game folder with a query' => ['inn.php?op=bartender', 'inn.php?op=bartender', 'inn.php?op=bartender'],
            'the news is not a staff page' => ['news.php?offset=1', 'news.php?offset=1', 'news.php?offset=1'],
            'another folder' => ['modules/x.php', 'modules/x.php', 'modules/x.php'],
            'the staff folder in front of a page of the game' => ['staff/village.php', 'staff/village.php', 'staff/village.php'],
            'an absolute address' => ['https://example.org/user.php', 'https://example.org/user.php', 'https://example.org/user.php'],
            'a root-relative address' => ['/user.php', '/user.php', '/user.php'],
            'a parent folder' => ['../user.php', '../user.php', '../user.php'],
            'a name that only starts like one' => ['user.phps', 'user.phps', 'user.phps'],
            'a longer name' => ['superuser2.php', 'superuser2.php', 'superuser2.php'],
            'empty' => ['', '', ''],
            'only a fragment' => ['#top', '#top', '#top'],
        ];
    }

    #[DataProvider('links')]
    public function testAddressAndKeyAreTheTwoSpellingsOfOnePage(string $link, string $address, string $key): void
    {
        self::assertSame($address, PageAddress::address($link));
        self::assertSame($key, PageAddress::key($link));
        // Either spelling gives the same answer, and doing it twice changes nothing.
        self::assertSame($address, PageAddress::address($address));
        self::assertSame($key, PageAddress::key($key));
        self::assertSame(PageAddress::key($address), PageAddress::key($link));
    }

    public function testEveryStaffPageHasTheSameKeyAndAddressUnderTheRule(): void
    {
        foreach (PageAddress::STAFF_PAGES as $file) {
            self::assertSame('staff/' . $file . '?op=x', PageAddress::address($file . '?op=x'));
            self::assertSame($file . '?op=x', PageAddress::key('staff/' . $file . '?op=x'));
            self::assertTrue(PageAddress::isStaffPage($file));
        }
        self::assertFalse(PageAddress::isStaffPage('village.php'));
        self::assertFalse(PageAddress::isStaffPage('staff/user.php'));
    }

    /** @return array<string, array{string, string}> */
    public static function scripts(): array
    {
        return [
            'a staff page in the root' => ['/staff/user.php', '/'],
            'a staff page in a sub-folder' => ['/game/staff/user.php', '/game/'],
            'a staff page two folders down' => ['/a/b/staff/superuser.php', '/a/b/'],
            'a page in the root' => ['/village.php', '/'],
            'a page in a sub-folder' => ['/game/village.php', '/game/'],
            'path info after the page' => ['/game/staff/user.php/extra/path', '/game/'],
            'path info after a root page' => ['/game/village.php/staff/user.php', '/game/'],
            'a folder named staff that holds a game page' => ['/staff/village.php', '/staff/'],
            'a staff page whose folder is not named staff' => ['/other/user.php', '/other/'],
            'a folder with a space' => ['/my game/staff/user.php', '/my%20game/'],
            'a folder with a quote' => ["/it's/village.php", '/it%27s/'],
            'dots do not climb' => ['/game/../staff/user.php', '/game/'],
            'backslashes' => ['\\game\\staff\\user.php', '/game/'],
            'nothing' => ['', '/'],
        ];
    }

    #[DataProvider('scripts')]
    public function testTheBaseIsTheGamesFolder(string $script, string $root): void
    {
        self::assertSame($root, PageAddress::rootPath($script));
        self::assertSame('<base href="' . $root . '">', PageAddress::baseTag($script));
    }

    public function testTheBaseElementIsFirstInTheHead(): void
    {
        $head = '<html><head><meta charset="utf-8"><link rel="stylesheet" href="assets/ui/x.css"></head>';
        self::assertSame('<html><head><base href="/game/"><meta charset="utf-8"><link rel="stylesheet" href="assets/ui/x.css"></head>',
            PageAddress::withBase($head, '/game/staff/user.php'));
        self::assertSame('<HEAD lang="en"><base href="/"></HEAD>', PageAddress::withBase('<HEAD lang="en"></HEAD>', '/village.php'));
        // Only the first head, and a header with none is returned as it came.
        self::assertSame(1, substr_count(PageAddress::withBase('<head></head><head></head>', '/village.php'), '<base'));
        self::assertSame('no head', PageAddress::withBase('no head', '/village.php'));
        // A path with a dollar sign or a backslash is written as it is, not as a replacement reference.
        self::assertSame('<head><base href="/a%241/"></head>', PageAddress::withBase('<head></head>', '/a$1/village.php'));
    }

    public function testARedirectFromAStaffPageStartsAtTheGamesFolder(): void
    {
        self::assertSame('/staff/user.php?op=edit', PageAddress::location('staff/user.php?op=edit', '/staff/user.php'));
        self::assertSame('/game/staff/user.php?op=edit', PageAddress::location('staff/user.php?op=edit', '/game/staff/user.php'));
        self::assertSame('/game/village.php', PageAddress::location('village.php', '/game/staff/superuser.php'));
        self::assertSame('/game/village.php', PageAddress::location('./village.php', '/game/staff/superuser.php'));
        self::assertSame('/elsewhere.php', PageAddress::location('/elsewhere.php', '/game/staff/user.php'));
        self::assertSame('https://example.org/x', PageAddress::location('https://example.org/x', '/game/staff/user.php'));
        self::assertSame('#top', PageAddress::location('#top', '/game/staff/user.php'));
        self::assertSame('', PageAddress::location('', '/game/staff/user.php'));
    }

    public function testARedirectFromAnyOtherPageIsLeftAsItIs(): void
    {
        foreach (['village.php', 'staff/user.php', '/x.php', 'https://example.org/'] as $location) {
            self::assertSame($location, PageAddress::location($location, '/game/inn.php'));
            self::assertSame($location, PageAddress::location($location, '/staff/village.php'));
        }
    }

    public function testALinkThatIsOnlyAFragmentNamesThePageItself(): void
    {
        $html = '<a href="#top">a</a><a href=\'#b\'>b</a><a href="x.php#c">c</a><a href="#">d</a>';
        self::assertSame('<a href="staff/user.php?op=edit#top">a</a><a href=\'staff/user.php?op=edit#b\'>b</a><a href="x.php#c">c</a>'
            . '<a href="staff/user.php?op=edit#">d</a>', PageAddress::fragmentLinks($html, 'staff/user.php?op=edit'));
        self::assertSame('<a href="x.php">x</a>', PageAddress::fragmentLinks('<a href="x.php">x</a>', 'staff/user.php'));
        // The address is written as text into an attribute: nothing in it ends the attribute.
        self::assertSame('<a href="a.php?x=&quot;&gt;&lt;b#top">a</a>', PageAddress::fragmentLinks('<a href="#top">a</a>', 'a.php?x="><b'));
    }

    /** @return array<string, array{string}> */
    public static function addressesThatAreNotGamePages(): array
    {
        return [
            'a scheme' => ['javascript:alert(1)'],
            'a scheme with a page name' => ['javascript:alert(1)//x.php'],
            'a data address' => ['data:text/html,<script>x</script>'],
            'a host' => ['//evil.example/x.php'],
            'a root path' => ['/x.php'],
            'a parent folder' => ['../x.php'],
            'another folder' => ['modules/x.php'],
            'the staff folder twice' => ['staff/staff/user.php'],
            'not a php page' => ['x.txt?a=b'],
            'a line break after the page' => ["x.php\n"],
            'nothing' => [''],
        ];
    }

    #[DataProvider('addressesThatAreNotGamePages')]
    public function testAnAddressThatIsNotAGamePageLeavesTheFragmentLinksAsTheyAre(string $address): void
    {
        $html = '<a href="#top">a</a><a href=\'#b\'>b</a>';
        self::assertSame($html, PageAddress::fragmentLinks($html, $address));
    }

    public function testAHostileQueryStaysTextInTheLinkOfEitherQuoteStyle(): void
    {
        $query = '?op="><script>alert(1)</script>&x=\'onmouseover=\'alert(1)&y=javascript:alert(1)';
        $done = PageAddress::fragmentLinks('<a href="#top">a</a><a href=\'#b\'>b</a>', 'staff/user.php' . $query);
        self::assertStringNotContainsString('<script', $done);
        self::assertStringNotContainsString('"><', $done);
        self::assertSame(2, preg_match_all('/<a href=([\'"])staff\/user\.php\?op=&quot;&gt;&lt;script&gt;/', $done));
        // Every attribute is still closed where it was: two links, each with its own text.
        self::assertSame(2, substr_count($done, '</a>'));
        self::assertSame(1, preg_match('/\A<a href="[^"<>\']*#top">a<\/a><a href=\'[^\'<>"]*#b\'>b<\/a>\z/', $done));
    }

    /** @return array<string, array{string, bool}> */
    public static function restorePages(): array
    {
        return [
            'a page' => ['village.php', true],
            'a page with a query' => ['inn.php?op=bartender', true],
            'a staff page by address' => ['staff/user.php?op=edit&userid=3', true],
            'a staff page by address, no query' => ['staff/superuser.php', true],
            'a page of the game in the staff folder' => ['staff/village.php', false],
            'another folder' => ['modules/x.php', false],
            'the staff folder twice' => ['staff/staff/user.php', false],
            'a parent folder' => ['../user.php', false],
            'a root-relative address' => ['/staff/user.php', false],
            'a quote in the query' => ['staff/user.php?x="', false],
            'an angle bracket' => ['staff/user.php?x=<', false],
            'not a php page' => ['staff/user.txt', false],
            'too long' => ['staff/user.php?' . str_repeat('a', 120), false],
        ];
    }

    #[DataProvider('restorePages')]
    public function testTheReturnPageTakesTheStaffFolderOnlyForAStaffPage(string $page, bool $valid): void
    {
        self::assertSame($valid, NavigationState::validRestorePage($page));
    }
}
