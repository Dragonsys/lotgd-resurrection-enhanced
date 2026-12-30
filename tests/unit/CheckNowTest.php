<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Update\CompatibleListSource;
use Resurrection\Update\ReleaseSource;
use Resurrection\Version;

/**
 * Check for an update now and Download the list now (maintenance task 124, issue #187; lib/check_now.php): the two
 * checks and their ops, the wait after a run (a minute, manual or automatic), the reason a game that cannot run a check
 * gives instead of its button, the button's form (the CSRF token and an action token of its own), and the words of a
 * run's result and of its game log line. The presses themselves, through Game Settings and local HTTPS servers, are
 * tests/tooling/test_update_check_http.py.
 */
final class CheckNowTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private ?array $savedSettings = null;
    private mixed $savedSession = null;
    private mixed $savedOutput = null;

    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
        chdir(dirname(__DIR__, 2));
        require_once 'lib/constants.php';
        require_once 'lib/settings.php';
        require_once 'lib/output.php';
        require_once 'lib/check_now.php';
    }

    protected function setUp(): void
    {
        $this->savedSettings = \is_array($GLOBALS['settings'] ?? null) ? $GLOBALS['settings'] : null;
        $this->savedSession = $GLOBALS['session'] ?? null;
        $this->savedOutput = $GLOBALS['output'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = $this->savedSettings;
        $GLOBALS['session'] = $this->savedSession;
        $GLOBALS['output'] = $this->savedOutput;
        unset($_SESSION, $GLOBALS['block_new_navs']);
        ReleaseSource::configure([]);
        CompatibleListSource::configure([]);
    }

    public function testTheTwoChecksHaveTheirOwnOpsScopesAndLabels(): void
    {
        $kinds = resurrection_check_now_kinds();
        self::assertSame(['update', 'list'], array_keys($kinds));
        self::assertSame(['updatecheck_now', 'modlist_now'], array_column($kinds, 'op'));
        self::assertSame(['update-check-now', 'compatible-list-now'], array_column($kinds, 'scope'));
        self::assertSame(['Check for an update now', 'Download the list now'], array_column($kinds, 'label'));
        self::assertSame('update', resurrection_check_now_kind('updatecheck_now'));
        self::assertSame('list', resurrection_check_now_kind('modlist_now'));
        foreach (['', 'save', 'confirm', 'updatecheck', 'modlist', 'UPDATECHECK_NOW'] as $other) {
            self::assertNull(resurrection_check_now_kind($other), $other);
        }
        // A press is bound to the account that makes it.
        self::assertSame('account-7', resurrection_check_now_context(7));
        self::assertNotSame(resurrection_check_now_context(7), resurrection_check_now_context(8));
    }

    public function testASecondPressWaitsUntilAMinuteAfterTheLastRun(): void
    {
        $now = (int)strtotime('2026-12-20 12:00:00 UTC');
        $at = static fn (string $time): array => ['time' => $time];
        self::assertSame(60, RESURRECTION_CHECK_NOW_COOLDOWN);
        // No run yet, or one that cannot be read: nothing to wait for.
        self::assertSame(0, resurrection_check_now_wait(null, $now));
        self::assertSame(0, resurrection_check_now_wait($at('not a time'), $now));
        // The run just now: the whole minute; then it counts down to the second.
        self::assertSame(60, resurrection_check_now_wait($at('2026-12-20 12:00:00'), $now));
        self::assertSame(31, resurrection_check_now_wait($at('2026-12-20 11:59:31'), $now));
        self::assertSame(1, resurrection_check_now_wait($at('2026-12-20 11:59:01'), $now));
        self::assertSame(0, resurrection_check_now_wait($at('2026-12-20 11:59:00'), $now));
        self::assertSame(0, resurrection_check_now_wait($at('2026-12-19 12:00:00'), $now));
        // A clock put back: a run stamped in the future never holds a press up.
        self::assertSame(0, resurrection_check_now_wait($at('2026-12-20 12:00:01'), $now));
        self::assertSame(0, resurrection_check_now_wait($at('2027-01-01 00:00:00'), $now));
    }

    public function testAGameThatCannotRunACheckGivesTheReasonAndOneThatCanGivesNone(): void
    {
        ReleaseSource::configure([]);
        CompatibleListSource::configure([]);
        self::assertNull(resurrection_check_now_blocker('update'));
        self::assertNull(resurrection_check_now_blocker('list'));
        ReleaseSource::configure(['UPDATE_CHECK_URL' => 'http://api.github.com/repos/a/b/releases/latest']);
        CompatibleListSource::configure(['COMPATIBLE_LIST_URL' => 'http://example.org/list.json']);
        self::assertSame('UPDATE_CHECK_URL must be https://HOST/repos/OWNER/REPO/releases/latest, with no user, query or fragment', resurrection_check_now_blocker('update'));
        self::assertSame('COMPATIBLE_LIST_URL must be https://HOST/PATH.json, with no user, query or fragment', resurrection_check_now_blocker('list'));
        // One check's configuration does not stop the other.
        ReleaseSource::configure([]);
        self::assertNull(resurrection_check_now_blocker('update'));
        self::assertNotNull(resurrection_check_now_blocker('list'));
        CompatibleListSource::configure(['COMPATIBLE_LIST_PUBLIC_KEY' => 'not a key']);
        self::assertSame('COMPATIBLE_LIST_PUBLIC_KEY must be an Ed25519 public key in base64', resurrection_check_now_blocker('list'));
    }

    public function testTheButtonIsAFormWithBothTokensAndNothingWithoutASignedInSession(): void
    {
        $GLOBALS['session'] = ['user' => ['acctid' => 7], 'loggedin' => true];
        $GLOBALS['block_new_navs'] = true;
        unset($_SESSION);
        // No session that holds tokens: no form (the page is only drawn for staff who are signed in).
        $GLOBALS['output'] = '';
        resurrection_check_now_render('update');
        self::assertSame('', (string)$GLOBALS['output']);
        $_SESSION = [];
        foreach (['update' => ['updatecheck_now', 'Check for an update now'], 'list' => ['modlist_now', 'Download the list now']] as $kind => [$op, $label]) {
            $GLOBALS['output'] = '';
            resurrection_check_now_render($kind);
            $html = (string)$GLOBALS['output'];
            self::assertMatchesRegularExpression('#<form class="rz-inline" action="staff/configuration\.php\?op=' . $op . '" method="POST">'
                . '<input type="hidden" name="csrf_token" value="[a-f0-9]{64}"><input type="hidden" name="action_token" value="[a-f0-9]{64}">'
                . '<button type="submit" class="button" aria-describedby="rz-check-now-' . $kind . '">' . $label . '</button></form>#', $html);
            self::assertStringContainsString('<p class="rz-check-now-note" id="rz-check-now-' . $kind . '">', $html);
            self::assertStringContainsString('At most once a minute.', $html);
        }
        // Each button's token is its own, bound to the account.
        self::assertSame(['update-check-now', 'compatible-list-now'], array_keys($_SESSION['actions']));
        self::assertSame(['account-7', 'account-7'], array_column($_SESSION['actions'], 'context'));
        self::assertNotSame($_SESSION['actions']['update-check-now']['token'], $_SESSION['actions']['compatible-list-now']['token']);
    }

    public function testAGameThatCannotRunACheckShowsWhyWhereTheButtonWouldBe(): void
    {
        $GLOBALS['session'] = ['user' => ['acctid' => 7], 'loggedin' => true];
        $GLOBALS['block_new_navs'] = true;
        $_SESSION = [];
        ReleaseSource::configure(['UPDATE_CHECK_URL' => 'http://api.github.com/repos/a/b/releases/latest']);
        $GLOBALS['output'] = '';
        resurrection_check_now_render('update');
        $html = (string)$GLOBALS['output'];
        self::assertSame('<p class="rz-check-now-blocked" role="status">Check for an update now is not available: the update check cannot run in this game '
            . '(UPDATE_CHECK_URL must be https://HOST/repos/OWNER/REPO/releases/latest, with no user, query or fragment).</p>', trim($html));
        self::assertSame([], $_SESSION, 'no token is issued for a button that is not shown');
    }

    public function testEachResultIsOneSentenceAndEachLogLineAFixedOne(): void
    {
        $failed = static fn (string $stage, string $reason): array => ['time' => '2026-12-20 12:00:00', 'result' => 'failed', 'stage' => $stage, 'reason' => $reason];
        $current = Version::CURRENT;
        $newer = ['time' => '2026-12-20 12:00:00', 'result' => 'ok', 'stage' => null, 'reason' => null, 'latest' => '99.0.0', 'url' => 'https://github.com/a/b/releases/tag/v99.0.0'];
        self::assertSame('The update check found ' . Version::NAME . " 99.0.0, newer than this server ($current).", resurrection_check_now_result_line('update', $newer, true));
        self::assertSame('The update check found ' . Version::NAME . " 99.0.0, newer than this server ($current). The daily check is off, so no notice is shown to staff until it is switched on (under Server and mail).",
            resurrection_check_now_result_line('update', $newer, false));
        self::assertSame('The update check found 0.0.1 as the latest release. This server is up to date.', resurrection_check_now_result_line('update', ['latest' => '0.0.1'] + $newer, true));
        self::assertSame('The update check failed at the TLS stage: the certificate is not trusted.', resurrection_check_now_result_line('update', $failed('tls', 'the certificate is not trusted'), true));
        self::assertSame('The list download failed at the signature stage: the list\'s signature does not verify. The game keeps the list it had.',
            resurrection_check_now_result_line('list', $failed('signature', 'the list\'s signature does not verify'), true));
        $list = static fn (int $added): array => ['time' => '2026-12-20 12:00:00', 'result' => 'ok', 'stage' => null, 'reason' => null, 'added' => $added];
        self::assertSame('The list was downloaded and its signature verified. It adds no module version to the bundled list.', resurrection_check_now_result_line('list', $list(0), true));
        self::assertSame('The list was downloaded and its signature verified. It adds 1 module version to the bundled list.', resurrection_check_now_result_line('list', $list(1), true));
        self::assertSame('The list was downloaded and its signature verified. It adds 3 module versions to the bundled list. The download is switched off, so the game keeps using the bundled list until it is switched on (under Server and mail).',
            resurrection_check_now_result_line('list', $list(3), false));
        // The game log names the check, the result and nothing a run read from the network but the release's version.
        self::assertSame('Ran the update check now from Game Settings: ok, latest release 99.0.0', resurrection_check_now_log_line('update', $newer));
        self::assertSame('Ran the update check now from Game Settings: failed at the TLS stage', resurrection_check_now_log_line('update', $failed('tls', 'x')));
        self::assertSame('Ran the compatible module list\'s download now from Game Settings: ok, 3 version(s) added', resurrection_check_now_log_line('list', $list(3)));
        self::assertSame('Ran the compatible module list\'s download now from Game Settings: failed at the list stage', resurrection_check_now_log_line('list', $failed('list', 'x')));
    }

    public function testEveryStageEitherCheckCanFailAtHasAName(): void
    {
        $kinds = resurrection_check_now_kinds();
        self::assertSame(array_keys($kinds['update']['stages']), \Resurrection\Update\UpdateCheckFailure::STAGES);
        self::assertSame(array_keys($kinds['list']['stages']), \Resurrection\Update\UpdateCheckFailure::LIST_STAGES);
    }
}
