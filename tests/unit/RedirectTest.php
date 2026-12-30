<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * redirect() (lib/redirect.php, maintenance task 152): the page a redirect sends the player to is one the player is
 * allowed to load. A module can block a nav while the page runs (the Villages module blocks training for a visitor), and
 * addnav() then gives no allowance for the nav, so a redirect to that page stored no allowance for it and the next
 * request was refused (badnav.php, "Your navs are corrupted"). It runs redirect() through tests/fixtures/redirect-render.php,
 * in a PHP process of its own, with the game's own nav code and no database.
 */
final class RedirectTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /**
     * @param list<array{0: string, 1: bool}> $blocks the blocknav() calls made before the redirect
     * @param list<string> $allowed the navs the session allowed before it
     * @return array{allowednavs: list<string>, output: string, saved: int}
     */
    private function redirect(string $location, array $blocks = [], array $allowed = ['village.php']): array
    {
        $input = json_encode(['blocks' => $blocks, 'allowed' => $allowed, 'location' => $location], JSON_THROW_ON_ERROR);
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', 'tests/fixtures/redirect-render.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, (string)realpath(self::ROOT));
        self::assertIsResource($process);
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $err . $out);
        self::assertSame('', $err);
        $page = json_decode($out, true);
        self::assertIsArray($page, $out);
        return $page;
    }

    public function testARedirectAllowsItsOwnTargetAndNothingElse(): void
    {
        $page = $this->redirect('train.php?op=autochallenge');
        self::assertSame(['train.php?op=autochallenge'], $page['allowednavs']);
        self::assertSame(1, $page['saved']);
    }

    public function testARedirectAllowsItsTargetWhateverAModuleBlocks(): void
    {
        // Villages' blocks for a visitor: training, by prefix, as villages_apply_blocks() asks.
        $page = $this->redirect('train.php?op=autochallenge', [['train.php', true]]);
        self::assertSame(['train.php?op=autochallenge'], $page['allowednavs']);
        // A full block of the exact address is no different.
        $page = $this->redirect('train.php?op=autochallenge', [['train.php?op=autochallenge', false]]);
        self::assertSame(['train.php?op=autochallenge'], $page['allowednavs']);
        // The page it keeps for the player still names the target.
        self::assertStringContainsString('train.php?op=autochallenge', $page['output']);
    }

    public function testARedirectAllowsTheTargetAsABrowserWritesASpace(): void
    {
        $page = $this->redirect('runmodule.php?module=x&name=a b', [['runmodule.php', true]]);
        self::assertEqualsCanonicalizing(['runmodule.php?module=x&name=a b', 'runmodule.php?module=x&name=a%20b', 'runmodule.php?module=x&name=a+b'], $page['allowednavs']);
    }

    public function testARedirectAllowsTheTargetWithoutItsFragmentToo(): void
    {
        // A browser leaves the fragment out of the request, so the address the next request carries has none.
        $page = $this->redirect('news.php?op=top#end', [['news.php', true]]);
        self::assertEqualsCanonicalizing(['news.php?op=top#end', 'news.php?op=top'], $page['allowednavs']);
    }

    public function testARedirectToAStaffPageAllowsItsPageKey(): void
    {
        // The link and the page it keeps carry the address, staff/ in front; what the next request is checked against is the
        // page key, the bare name (maintenance task 164, issue #102).
        $page = $this->redirect('staff/user.php?op=edit&userid=5');
        self::assertSame(['user.php?op=edit&userid=5'], $page['allowednavs']);
        self::assertStringContainsString('staff/user.php?op=edit&amp;userid=5', $page['output']);
        $page = $this->redirect('staff/user.php?op=find&name=a b', [['user.php', true]]);
        self::assertEqualsCanonicalizing(['user.php?op=find&name=a b', 'user.php?op=find&name=a%20b', 'user.php?op=find&name=a+b'], $page['allowednavs']);
        $page = $this->redirect('staff/superuser.php');
        self::assertSame(['superuser.php'], $page['allowednavs']);
        // Anything else in staff/ is no staff page, and is allowed as written.
        $page = $this->redirect('staff/nothere.php');
        self::assertSame(['staff/nothere.php'], $page['allowednavs']);
    }

    public function testARedirectToTheBadNavPageAllowsNothing(): void
    {
        // The redirect to badnav.php is the refusal itself: it keeps the navs it found (the page is a game page that
        // clears them), and it must not allow itself.
        $page = $this->redirect('badnav.php', [], ['village.php']);
        self::assertSame(['village.php'], $page['allowednavs']);
    }
}
