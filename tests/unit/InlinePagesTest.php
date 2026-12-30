<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 99 (docs/MAINT99-20261215.md, issue #97): mail, the Message of the Day, Petition for Help with its
 * F.A.Q., the Translator Tool and the User Editor's last page hit are pages of the game, not pop-up windows. This test
 * checks the way back's logic (lib/inline_pages.php) without a database, and the shipped sources for what would open a
 * window again; tests/tooling/test_inline_pages_http.py plays each page as a player, a visitor and a staff member.
 */
final class InlinePagesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    /** The pages that were pop-up windows. */
    private const array PAGES = ['mail.php', 'motd.php', 'petition.php', 'staff/translatortool.php'];

    public static function setUpBeforeClass(): void
    {
        require_once self::ROOT . '/src/autoload.php';
        require_once self::ROOT . '/lib/inline_pages.php';
    }

    /** @param array<string, mixed> $account */
    private function as(array $account, bool $signedIn = true): void
    {
        $GLOBALS['session'] = $signedIn ? ['loggedin' => true, 'user' => ['acctid' => 5]] : ['loggedin' => false, 'user' => []];
        $GLOBALS['baseaccount'] = $account + ['badguy' => '', 'specialinc' => '', 'restorepage' => 'village.php', 'allowednavs' => 'a:0:{}'];
    }

    private static function navs(string ...$keys): string
    {
        return 'a:' . count($keys) . ':{' . implode('', array_map(static fn (string $key): string => 's:' . strlen($key) . ':"' . $key . '";b:1;', $keys)) . '}';
    }

    public function testTheVillageIsNamedForItselfAndOffersNoSecondLink(): void
    {
        $this->as(['restorepage' => 'village.php?c=3-010101', 'allowednavs' => self::navs('forest.php?c=3-010101', 'bank.php?c=3-010101')]);
        self::assertSame(['forest.php' => 'forest.php?c=3-010101'], resurrection_way_back_found());
        self::assertSame('village.php', resurrection_way_back_left());
        self::assertSame([], resurrection_way_back_named());
    }

    public function testAShopOffersTheVillageAsItsOwnLinkExactlyAsTheShopAllowedIt(): void
    {
        $this->as(['restorepage' => 'weapons.php?c=4-020202', 'allowednavs' => self::navs('village.php?c=4-020202', 'weapons.php?op=buy&c=4-020202')]);
        self::assertSame('', resurrection_way_back_left());
        self::assertSame([['Return to the Village', 'village.php?c=4-020202']], resurrection_way_back_named());
    }

    public function testTheForestIsNamedForItselfAndOffersTheVillage(): void
    {
        $this->as(['restorepage' => 'forest.php', 'allowednavs' => self::navs('village.php?c=1-030303', 'forest.php?op=search&c=1-030303')]);
        self::assertSame('forest.php', resurrection_way_back_left());
        self::assertSame([['Return to the Village', 'village.php?c=1-030303']], resurrection_way_back_named());
    }

    public function testTheShadesOfAPlayerWhoIsDead(): void
    {
        $this->as(['restorepage' => 'graveyard.php?c=2-040404', 'allowednavs' => self::navs('shades.php?c=2-040404')]);
        self::assertSame([['Return to the Shades', 'shades.php?c=2-040404']], resurrection_way_back_named());
    }

    public function testAFightOrAnEventOrAForcedPageOffersNoNamedLink(): void
    {
        $village = self::navs('village.php?c=1-030303', 'forest.php?c=1-030303');
        foreach ([['badguy' => 'a:1:{s:1:"x";i:1;}'], ['specialinc' => 'forest/event.php'], ['allowednavs' => self::navs('forest.php?op=fight&c=1-030303')]] as $case) {
            $this->as($case + ['restorepage' => 'forest.php', 'allowednavs' => $village]);
            self::assertSame([], resurrection_way_back_named(), json_encode($case));
            self::assertSame('', resurrection_way_back_left(), json_encode($case));
        }
    }

    public function testAVisitorAndABrokenStoredStateOfferNoNamedLink(): void
    {
        $this->as(['restorepage' => 'village.php', 'allowednavs' => self::navs('forest.php?c=1-030303')], false);
        self::assertSame([], resurrection_way_back_named());
        $this->as(['restorepage' => 'village.php', 'allowednavs' => 'not a stored state']);
        self::assertSame([], resurrection_way_back_found());
        self::assertSame([], resurrection_way_back_named());
    }

    public function testOnlyTheNamedPagesAndTheirOwnCounterAreOffered(): void
    {
        // A link that merely starts like a page's address, and one with another query, is not the page.
        $this->as(['restorepage' => 'weapons.php', 'allowednavs' => self::navs('village.php.evil?c=1-030303', 'village.php?op=x&c=1-030303', 'villagephp?c=1-030303')]);
        self::assertSame([], resurrection_way_back_found());
    }

    public function testNoPageOfTheGameOpensAWindowAnyMore(): void
    {
        foreach (self::PAGES as $file) {
            $code = (string)file_get_contents(self::ROOT . '/' . $file);
            foreach (['popup_header(', 'popup_footer(', 'popup(', 'resurrection_popup_attributes(', 'data-rz-popup', "target='_blank'", 'target="_blank"'] as $window) {
                self::assertStringNotContainsString($window, $code, "$file opens or frames a window: $window");
            }
            self::assertStringContainsString('OVERRIDE_FORCED_NAV', $code, $file);
            self::assertStringContainsString('RESURRECTION_NO_KEPT_PAGE', $code, $file);
            self::assertStringContainsString('RESURRECTION_KEEP_GAME_NAVS', $code, $file);
            self::assertStringContainsString('resurrection_way_back_navs();', $code, $file);
        }
        foreach (['behaviors.js', 'keys.js'] as $script) {
            // The script's code, after the header comment that says what went (and so names it).
            $code = explode('*/', (string)file_get_contents(self::ROOT . '/assets/ui/' . $script), 2)[1];
            self::assertStringNotContainsString('window.open', $code, $script);
            self::assertStringNotContainsString('data-rz-popup', $code, $script);
            self::assertStringNotContainsString('rz-close-window', $code, $script);
        }
    }

    public function testAModulesPopupCallIsAPlainLinkToTheSameWindow(): void
    {
        // In a process of its own: lib/pageparts.php defines the page functions every other test leaves alone.
        $root = (string)realpath(self::ROOT);
        $process = proc_open([PHP_BINARY, '-r', 'define("RESURRECTION_ENTRY", true); chdir($argv[1]); require "lib/pageparts.php"; echo popup("mail.php?op=read&id=3", "550x300");', $root],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
        self::assertIsResource($process);
        $script = (string)stream_get_contents($pipes[1]);
        $errors = (string)stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        self::assertSame('window.location.assign("mail.php?op=read\\u0026id=3")', $script);
        self::assertStringNotContainsString('window.open', $script);
    }
}
