<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The superuser links on every ordinary game page (maintenance task 87, docs/MAINT87-20261214.md, issue #96).
 *
 * Until task 87 the village, the Shades and the news each carried their own copy of the Moderation, Staff home and New
 * Day links. Now one helper (lib/staff_gamenav.php) is called by page_footer() for every game page. The helper's rules
 * run through tests/fixtures/staff-gamenav-render.php in a PHP process of its own, with the game's own nav code and no
 * database; the wiring (the three copies gone, page_footer() calling the helper before it builds the navs, the pages
 * that must stay off the list) is read from the sources.
 */
final class StaffGameNavTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const int MODERATION = 16;      // SU_EDIT_COMMENTS
    private const int NEW_DAY = 256;        // SU_INFINITE_DAYS
    private const int DOESNT_GIVE_GROTTO = 8192 | 256 | 1048576 | 2097152;
    private const array PAGE = [['Return'], ['Return to the Village', 'village.php'], ['Other'], ['Preferences', 'prefs.php']];

    /**
     * What the three copies decided, from the village's code at 65e1dc2: the links for a set of flags. The two staff pages
     * are written with their address, staff/ in front (maintenance task 164, issue #102); the pin is who sees which link.
     */
    private static function legacy(int $flags): array
    {
        $links = [];
        if ($flags & self::MODERATION) { $links[] = 'staff/moderate.php'; }
        if ($flags & ~self::DOESNT_GIVE_GROTTO) { $links[] = 'staff/superuser.php'; }
        if ($flags & self::NEW_DAY) { $links[] = 'newday.php'; }
        return $links;
    }

    public function testEachFlagSeesTheLinksTheVillageAlwaysGaveIt(): void
    {
        $flags = [0, 1, 2, 4, 8, 16, 32, 64, 128, 256, 512, 1024, 2048, 4096, 8192, 16384, 32768, 65536, 131072, 262144, 524288,
            1048576, 2097152, 4194304, 8388608, 16777216, 33554432, 67108864, 16 | 256, 256 | 8192, 8192 | 1048576 | 2097152, 80206847, 80206847 & ~262144];
        foreach ($flags as $superuser) {
            $page = $this->render(['superuser' => $superuser, 'navs' => self::PAGE]);
            $expected = self::legacy($superuser);
            self::assertSame($expected, array_column($page['links'], 1), 'flags ' . $superuser);
            self::assertSame($expected !== [], $page['added'], 'flags ' . $superuser);
            self::assertSame($expected === [] ? 'signed-out' : '', $page['off'], 'flags ' . $superuser);
            // Each link is a nav the page allows, under the page key (staff/moderate.php is allowed as moderate.php).
            foreach ($expected as $address) { self::assertContains(\Resurrection\Http\PageAddress::key($address), $page['allowednavs'], 'flags ' . $superuser); }
        }
        $all = $this->render(['superuser' => self::MODERATION | self::NEW_DAY, 'navs' => self::PAGE]);
        self::assertSame([[',?Moderation', 'staff/moderate.php'], ['X?`bStaff home`b', 'staff/superuser.php'], ['/?New Day', 'newday.php']], $all['links']);
        self::assertStringContainsString('Superuser', $all['html']);
        self::assertStringContainsString('Staff home', $all['html']);
    }

    public function testASignedOutVisitorAndAPlayerSeeNothing(): void
    {
        foreach ([['superuser' => 0, 'signedin' => true], ['superuser' => 16 | 256, 'signedin' => false]] as $who) {
            $page = $this->render($who + ['navs' => self::PAGE]);
            self::assertFalse($page['added']);
            self::assertSame([], $page['links']);
            self::assertStringNotContainsString('Superuser', $page['html']);
            self::assertStringNotContainsString('moderate.php', implode(' ', $page['allowednavs']));
        }
    }

    public function testAnOrdinaryPageShowsTheLinksAndNothingElseChanges(): void
    {
        $plain = $this->render(['superuser' => 0, 'navs' => self::PAGE]);
        $staff = $this->render(['superuser' => self::MODERATION, 'navs' => self::PAGE]);
        self::assertSame('', $staff['off']);
        // The page's own links are as for a player; the staff member's page has the Superuser section after them.
        self::assertStringStartsWith(trim($plain['html']), trim($staff['html']));
        self::assertStringContainsString('Moderation', $staff['html']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function pagesWithoutTheLinks(): array
    {
        return [
            'a fight (the battle screen is open)' => [['battle' => true], 'fight'],
            'a fight stored for the player' => [['badguy' => 'a:2:{s:7:"enemies";a:0:{}s:7:"options";a:0:{}}'], 'fight'],
            'an event in progress (a forced choice)' => [['specialinc' => 'module:darkhorse'], 'forced'],
            'a page that opts out as a forced choice (the new day)' => [['optout' => 'forced'], 'forced'],
            'a refusal page (its one way out)' => [['define' => 'RESURRECTION_REFUSAL_PRESENTATION'], 'forced'],
            'the new day presentation' => [['define' => 'RESURRECTION_NEWDAY_PRESENTATION'], 'forced'],
            'the resurrection presentation' => [['define' => 'RESURRECTION_RAMIUS_PRESENTATION'], 'forced'],
            'a graveyard fight' => [['define' => 'RESURRECTION_GRAVEYARD_COMBAT'], 'fight'],
            'a popup' => [['popup' => true], 'popup'],
            'a staff page that called check_su_access()' => [['thispage' => 128], 'staff'],
            'a page that called superusernav()' => [['optout' => 'staff'], 'staff'],
            'a page in the staff shell' => [['shell' => true], 'staff'],
            'an operator page' => [['operator' => true], 'operator'],
        ];
    }

    /**
     * @param array<string, mixed> $page
     */
    #[DataProvider('pagesWithoutTheLinks')]
    public function testThePagesThatMustStayOffTheList(array $page, string $reason): void
    {
        $shown = $this->render($page + ['superuser' => 16 | 256 | 128, 'navs' => self::PAGE]);
        self::assertSame($reason, $shown['off']);
        self::assertFalse($shown['added']);
        self::assertSame([], $shown['links']);
        self::assertStringNotContainsString('Superuser', $shown['html']);
        self::assertNotContains('superuser.php', $shown['allowednavs']);
        // The same account on an ordinary page does see them.
        self::assertSame('', $this->render(['superuser' => 16 | 256 | 128, 'navs' => self::PAGE])['off']);
    }

    public function testALinkThePageAlreadyHasInItsOwnSuperuserSectionIsNotAddedTwice(): void
    {
        $page = $this->render(['superuser' => self::MODERATION, 'navs' => [['Superuser'], [',?Moderation', 'staff/moderate.php'], ['Edit User', 'staff/user.php?op=edit&userid=3']]]);
        self::assertSame([[',?Moderation', 'staff/moderate.php'], ['Edit User', 'staff/user.php?op=edit&userid=3'], ['X?`bStaff home`b', 'staff/superuser.php']], $page['links']);
        self::assertSame(1, substr_count($page['html'], 'Moderation'));
    }

    public function testTheLinksNeverTakeAHotkeyThePageAlreadyUses(): void
    {
        // A page that already uses X, the comma and the slash for its own links, and the first letters of the others.
        $own = [['Return'], ['X?Xylophone', 'xylo.php'], [',?Comma', 'comma.php'], ['/?Slash', 'slash.php'], ['Moderate cases', 'cases.php'],
            ['Staff lounge', 'lounge.php'], ['New Zoo', 'zoo.php']];
        $page = $this->render(['superuser' => self::MODERATION | self::NEW_DAY, 'navs' => $own]);
        $keys = [];
        foreach ($page['keys'] as [$address, $key]) { $keys[$address] = $key; }
        self::assertSame('X', strtoupper($keys['xylo.php']));
        self::assertSame(',', $keys['comma.php']);
        self::assertSame('/', $keys['slash.php']);
        foreach (['staff/moderate.php', 'staff/superuser.php', 'newday.php'] as $address) { self::assertArrayHasKey($address, $keys); }
        // No two links share a key, and the links the page had keep theirs when the staff links are there too.
        $given = array_filter(array_map('strtolower', $keys), static fn (string $key): bool => $key !== '');
        self::assertSame(count($given), count(array_unique($given)), json_encode($keys));
        $plain = $this->render(['superuser' => 0, 'navs' => $own]);
        foreach ($plain['keys'] as [$address, $key]) { self::assertSame($key, $keys[$address], $address); }
    }

    public function testTheVillageTheShadesAndTheNewsCarryNoCopyAndPageFooterCallsTheHelper(): void
    {
        foreach (['village.php', 'shades.php', 'news.php'] as $file) {
            $code = $this->source($file);
            self::assertStringNotContainsString('addnav("Superuser")', $code, $file);
            self::assertStringNotContainsString('moderate.php', $code, $file);
            self::assertStringNotContainsString('SU_DOESNT_GIVE_GROTTO', $code, $file);
            self::assertStringNotContainsString('SU_INFINITE_DAYS', $code, $file);
        }
        // No game page keeps its own copy of the three links.
        foreach (array_merge(glob(self::ROOT . '/*.php') ?: [], glob(self::ROOT . '/staff/*.php') ?: []) as $path) {
            if (in_array(basename($path), ['moderate.php', 'superuser.php', 'user.php'], true) && basename(dirname($path)) === 'staff') { continue; }
            $code = (string)file_get_contents($path);
            self::assertSame(0, preg_match('/addnav\(\s*["\'](?:.\?)?`?b?(?:Moderation|Staff home|New Day)`?b?["\']\s*,\s*["\'](?:staff\/)?(?:moderate|superuser|newday)\.php/', $code), basename($path) . ' has its own superuser link');
        }
        $footer = $this->source('lib/pageparts.php');
        $call = strpos($footer, 'resurrection_staff_gamenav_add();');
        $build = strpos($footer, '$builtnavs = buildnavs();');
        self::assertNotFalse($call);
        self::assertNotFalse($build);
        self::assertLessThan($build, $call, 'the links are added before the navs are built');
        self::assertGreaterThan((int)strpos($footer, 'function page_footer('), $call);
        self::assertLessThan((int)strpos($footer, 'function resurrection_petition_badges('), $call);
        // The battle screen is still open when the helper looks, and the popups say so.
        self::assertLessThan((int)strpos($footer, 'resurrection_battle_assemble();'), $call);
        self::assertMatchesRegularExpression('/function popup_header\(.*?\$resurrection_popup_page = true;/s', $footer);
    }

    public function testStaffPagesAndTheNewDayOptOutAndPopupsNeverReachPageFooter(): void
    {
        self::assertStringContainsString("resurrection_staff_gamenav_opt_out('staff');", $this->source('lib/superusernav.php'));
        self::assertStringContainsString("resurrection_staff_gamenav_opt_out('forced');", $this->source('newday.php'));
        self::assertStringContainsString("resurrection_staff_gamenav_opt_out('forced');", $this->source('badnav.php'));
        // Mail, the MoTD, petitions and the translator are pages of the game since Maintenance task 99 (issue #97): they end in
        // page_footer() like every game page and no longer open a pop-up window. Only a module's popup_header() page skips it.
        $pages = array_merge(['mail.php', 'motd.php', 'staff/translatortool.php', 'petition.php'], array_map(
            static fn (string $path): string => 'lib/petition/' . basename($path), glob(self::ROOT . '/lib/petition/*.php') ?: []));
        foreach ($pages as $file) {
            $code = $this->source($file);
            self::assertStringNotContainsString('popup_header(', $code, $file);
            self::assertStringNotContainsString('popup_footer(', $code, $file);
        }
        foreach (['mail.php', 'motd.php', 'staff/translatortool.php', 'petition.php'] as $file) {
            self::assertStringContainsString('page_footer(', $this->source($file), $file);
        }
    }

    private function source(string $file): string
    {
        $code = file_get_contents(self::ROOT . '/' . $file);
        self::assertIsString($code, $file);
        return str_replace("\r\n", "\n", $code);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{off: string, added: bool, links: list<list<string>>, html: string, allowednavs: list<string>}
     */
    private function render(array $input): array
    {
        $input += ['signedin' => true];
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', 'tests/fixtures/staff-gamenav-render.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, (string)realpath(self::ROOT));
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode($input, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $err . $out);
        self::assertSame('', $err, $out);
        $page = json_decode($out, true);
        self::assertIsArray($page, $out);
        // The allowed navs as the page gives them, without the counter and time every link carries.
        $page['allowednavs'] = array_values(array_unique(array_map(
            static fn (string $link): string => (string)preg_replace('/[?&]c=\d+-\d{6}\z/', '', $link), $page['allowednavs'])));
        return $page;
    }
}
