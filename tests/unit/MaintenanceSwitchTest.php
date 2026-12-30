<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The maintenance switch (maintenance task 148, issue #230, lib/maintenance_switch.php): who is let through while the game
 * is closed and who gets the Down for Maintenance page, the page's fixed and escaped retry link, the message staff may
 * leave, the reminder staff see, the setting's default and the listing's sign-up flag. None of it needs a database. The
 * page, the admin form and the sign-in over HTTP are tests/tooling/test_maintenance_http.py; step 0024 is in UpgradeTest
 * and FreshInstallTest.
 */
final class MaintenanceSwitchTest extends TestCase
{
    private mixed $savedSettings = null;
    private mixed $savedSession = null;

    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
        chdir(dirname(__DIR__, 2));
        require_once 'lib/constants.php';
        require_once 'lib/maintenance_switch.php';
        require_once 'lib/game_list.php';
    }

    protected function setUp(): void
    {
        $this->savedSettings = $GLOBALS['settings'] ?? null;
        $this->savedSession = $GLOBALS['session'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = $this->savedSettings;
        $GLOBALS['session'] = $this->savedSession;
    }

    public function testOnlyStaffWhoManageModulesAndTopAdministratorsGetThrough(): void
    {
        self::assertTrue(resurrection_maintenance_staff(SU_MANAGE_MODULES));
        self::assertTrue(resurrection_maintenance_staff(SU_MEGAUSER));
        self::assertTrue(resurrection_maintenance_staff(SU_MANAGE_MODULES | SU_EDIT_CONFIG | SU_EDIT_USERS));
        self::assertFalse(resurrection_maintenance_staff(0));
        // Every other flag alone, the settings one among them, is a staff member who is shut out like a player.
        foreach ([SU_EDIT_CONFIG, SU_EDIT_USERS, SU_EDIT_COMMENTS, SU_EDIT_PETITIONS, SU_POST_MOTD, SU_EDIT_CREATURES, SU_IS_TRANSLATOR, SU_DEVELOPER] as $flag) {
            self::assertFalse(resurrection_maintenance_staff($flag), (string)$flag);
        }
    }

    public function testTheGameIsOnlyTurnedAwayWhileItIsClosed(): void
    {
        foreach (['village.php', 'home.php', 'login.php', 'runmodule.php', 'configuration.php'] as $script) {
            foreach (['GET', 'POST'] as $method) {
                foreach ([[false, 0], [true, 0], [true, SU_MANAGE_MODULES], [true, SU_MEGAUSER]] as [$signedIn, $flags]) {
                    self::assertFalse(resurrection_maintenance_blocks(false, $script, $method, $signedIn, $flags), "open: $script $method");
                }
            }
        }
    }

    public function testWhileClosedPlayersAndVisitorsGetThePageAndStaffDoNot(): void
    {
        $blocks = static fn (string $script, string $method, bool $signedIn, int $flags): bool => resurrection_maintenance_blocks(true, $script, $method, $signedIn, $flags);
        foreach (['village.php', 'forest.php', 'create.php', 'account.php', 'runmodule.php', 'mail.php', 'badnav.php', 'index.php'] as $script) {
            foreach (['GET', 'POST'] as $method) {
                self::assertTrue($blocks($script, $method, false, 0), "a visitor: $script $method");
                self::assertTrue($blocks($script, $method, true, 0), "a signed-in player: $script $method");
                self::assertTrue($blocks($script, $method, true, SU_EDIT_CONFIG | SU_EDIT_USERS), "staff without the module flag: $script $method");
                self::assertFalse($blocks($script, $method, true, SU_MANAGE_MODULES), "staff who manage modules: $script $method");
                self::assertFalse($blocks($script, $method, true, SU_MEGAUSER), "a top administrator: $script $method");
            }
        }
        // A staff flag in a session that is not signed in counts for nothing.
        self::assertTrue($blocks('village.php', 'GET', false, SU_MEGAUSER));
    }

    public function testTheHomePageIsTheVisitorsSignInScreenAndStaysOpenToThemButNotToSignedInPlayers(): void
    {
        $blocks = static fn (string $method, bool $signedIn, int $flags): bool => resurrection_maintenance_blocks(true, 'home.php', $method, $signedIn, $flags);
        // A visitor reaches home.php, which draws the closed version of itself; a GET or a POST makes no difference.
        self::assertFalse($blocks('GET', false, 0));
        self::assertFalse($blocks('POST', false, 0));
        self::assertFalse($blocks('GET', false, SU_MEGAUSER));
        // A signed-in player gets the plain page; signed-in staff who may get through are not turned away.
        self::assertTrue($blocks('GET', true, 0));
        self::assertTrue($blocks('GET', true, SU_EDIT_CONFIG));
        self::assertFalse($blocks('GET', true, SU_MANAGE_MODULES));
        // Only home.php: a lookalike name is not let through.
        foreach (['home.php.bak', 'Home.php', 'homepage.php'] as $script) self::assertTrue(resurrection_maintenance_blocks(true, $script, 'GET', false, 0), $script);
    }

    public function testTheHomePageShowsTheMaintenanceTextFromTheSameWordsAsThePageAndNeverGreysTheFormOut(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/maintenance_switch.php');
        $home = (string)file_get_contents(dirname(__DIR__, 2) . '/home.php');
        // One source for the heading, the explanation and the staff's note: the page and the home page both read these.
        self::assertSame('Down for Maintenance', RESURRECTION_MAINTENANCE_HEADING);
        self::assertSame('The game is down for maintenance. Please check back in a little while.', RESURRECTION_MAINTENANCE_EXPLANATION);
        self::assertSame('Only staff can sign in while the game is down for maintenance.', RESURRECTION_MAINTENANCE_STAFF_ONLY);
        self::assertSame(3, substr_count($source, 'resurrection_maintenance_message_html()'), 'defined once, used by the page and by the home text');
        self::assertStringContainsString('resurrection_maintenance_home_text()', $home);
        self::assertStringNotContainsString('The game is down for maintenance', $home, 'home.php carries no wording of its own');
        // The closed answer is decided before the page's header goes out, and sends the 503 first.
        self::assertLessThan(strpos($home, 'page_header();'), strpos($home, 'resurrection_maintenance_send_headers()'));
        self::assertLessThan(strpos($home, 'page_header();'), strpos($home, 'resurrection_maintenance_refuse()'));
        // The sign-in card stays a working form: no disabled control, no staff link, and the create link is left out while closed.
        foreach ([$home, $source] as $code) {
            self::assertDoesNotMatchRegularExpression('/\bdisabled\b/', $code);
            self::assertStringNotContainsString('staffsignin', $code);
        }
        self::assertMatchesRegularExpression('/"create"=>\$closed \? "" :/', $home);
        // The password recovery link, which leads to a closed page, is left off the card while the game is closed.
        self::assertStringContainsString('$forgot = resurrection_account_mail_on() && !$closed;', $home);
        // login.php sends an account that may not sign in back to the home page with the same line, not to a page of its own.
        $login = (string)file_get_contents(dirname(__DIR__, 2) . '/login.php');
        self::assertStringContainsString("\$session['message'] = '`4' . RESURRECTION_MAINTENANCE_STAFF_ONLY . '`0';", $login);
        self::assertStringNotContainsString('resurrection_maintenance_refuse', $login);
    }

    public function testLoginKeepsWorkingSoStaffCanSignInAndAnyoneSignedInCanSignOut(): void
    {
        $blocks = static fn (string $method, bool $signedIn, int $flags): bool => resurrection_maintenance_blocks(true, 'login.php', $method, $signedIn, $flags);
        // The sign-in is a POST from a visitor; login.php itself turns an account that is not allowed through away.
        self::assertFalse($blocks('POST', false, 0));
        self::assertFalse($blocks('POST', true, 0));
        // A signed-in player may open the sign-out page and sign out.
        self::assertFalse($blocks('GET', true, 0));
        // A visitor's plain GET has nothing to do there: the page.
        self::assertTrue($blocks('GET', false, 0));
        // Only login.php is the way in: no other page is let through for a POST.
        foreach (['index.php', 'create.php', 'account.php', 'logout.php', 'login.php.bak', 'Login.php'] as $script) {
            self::assertTrue(resurrection_maintenance_blocks(true, $script, 'POST', false, 0), $script);
        }
    }

    public function testTheSwitchIsReadFromTheLoadedSettingsAndOnlyOneMeansClosed(): void
    {
        foreach ([[['maintenance_closed' => '1'], true], [['maintenance_closed' => 1], true], [['maintenance_closed' => '0'], false], [['maintenance_closed' => 0], false],
            [['maintenance_closed' => ''], false], [['maintenance_closed' => 'yes'], false], [['maintenance_closed' => '2'], false], [[], false]] as [$settings, $closed]) {
            $GLOBALS['settings'] = $settings;
            self::assertSame($closed, resurrection_maintenance_closed(), json_encode($settings));
        }
        // Reading never stores a row: the settings array holds exactly what it did.
        $GLOBALS['settings'] = ['other' => 'x'];
        resurrection_maintenance_closed();
        self::assertSame(['other' => 'x'], $GLOBALS['settings']);
    }

    public function testTheRetryLinkIsOneFixedEscapedAddressWhateverTheRequestSays(): void
    {
        $hostile = ['REQUEST_URI' => '/forest.php?"><script>alert(1)</script>&x=\'', 'QUERY_STRING' => '"><img src=x onerror=alert(1)>', 'HTTP_HOST' => 'evil.example"><b>',
            'PATH_INFO' => '/"><script>', 'HTTP_REFERER' => 'https://evil.example/"><script>'];
        $saved = $_SERVER;
        $GLOBALS['REQUEST_URI'] = $hostile['REQUEST_URI'];
        try {
            $_SERVER = array_merge($_SERVER, $hostile);
            $link = resurrection_maintenance_retry_link();
        } finally {
            $_SERVER = $saved;
            unset($GLOBALS['REQUEST_URI']);
        }
        self::assertSame('<a href="home.php">Try again</a>', $link);
        foreach (['script', 'alert', 'evil', 'onerror', 'forest'] as $never) self::assertStringNotContainsString($never, $link);
        // The address is a constant that is escaped when it is written, and the library never reads the request's address.
        self::assertSame('home.php', RESURRECTION_MAINTENANCE_RETRY_ADDRESS);
        $source = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/maintenance_switch.php');
        foreach (['REQUEST_URI', 'QUERY_STRING', 'PHP_SELF', 'HTTP_HOST', 'HTTP_REFERER', 'restorepage', 'refresh'] as $request) self::assertStringNotContainsString($request, $source, $request);
    }

    public function testThePageAnswers503WithRetryAfterAndTheCommonPageUsesIt(): void
    {
        self::assertSame(300, RESURRECTION_MAINTENANCE_RETRY_AFTER);
        $source = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/maintenance_switch.php');
        self::assertStringContainsString('http_response_code(503)', $source);
        self::assertStringContainsString("header('Retry-After: ' . RESURRECTION_MAINTENANCE_RETRY_AFTER)", $source);
        self::assertStringContainsString('page_header(RESURRECTION_MAINTENANCE_HEADING)', $source);
        // lib/common.php sends every request the gate turns away to that one page, after the game reset's own gate.
        $common = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/common.php');
        self::assertMatchesRegularExpression("/'closed'\\)\\s*\\{[^}]*resurrection_maintenance_page\\(\\);/s", $common);
        self::assertStringContainsString('resurrection_maintenance_blocks(resurrection_maintenance_closed()', $common);
        self::assertLessThan(strpos($common, 'resurrection_maintenance_blocks('), strpos($common, 'resurrection_game_reset_closed()'));
        // login.php turns an account that is not allowed through away after the password was checked and before anything is signed in.
        $login = (string)file_get_contents(dirname(__DIR__, 2) . '/login.php');
        self::assertGreaterThan(strpos($login, 'resurrection_sign_in_check('), strpos($login, 'RESURRECTION_MAINTENANCE_STAFF_ONLY'));
        self::assertLessThan(strpos($login, 'resurrection_sign_in_establish($account)'), strpos($login, 'RESURRECTION_MAINTENANCE_STAFF_ONLY'));
    }

    public function testTheMessageIsOnePlainLineOfAtMostTwoHundredCharacters(): void
    {
        self::assertSame('Back by 6pm', resurrection_maintenance_clean("  Back \r\n by\t6pm  "));
        self::assertSame('', resurrection_maintenance_clean(null));
        self::assertSame('', resurrection_maintenance_clean(['x']));
        self::assertNull(resurrection_maintenance_message_problem(''));
        self::assertNull(resurrection_maintenance_message_problem('Back by 6pm, with new forest fights.'));
        self::assertNull(resurrection_maintenance_message_problem(str_repeat('é', 200)));
        self::assertSame('The message is longer than 200 characters.', resurrection_maintenance_message_problem(str_repeat('é', 201)));
        // Markup is plain text here: it is kept as written and escaped where it is shown. Controls and direction marks are refused.
        self::assertNull(resurrection_maintenance_message_problem('<b>Back</b> & "soon"'));
        foreach (["bell\x07", "nul\x00", "delete\x7F", "c1\xC2\x85", "rtl\u{202E}override", "mark\u{200F}", "isolate\u{2066}", "bad \xFF utf8"] as $bad) {
            self::assertSame('The message has to be plain text.', resurrection_maintenance_message_problem($bad), bin2hex($bad));
        }
    }

    public function testStaffWhoMayGetThroughSeeTheReminderOnEveryPageAndNobodyElseDoes(): void
    {
        $closed = ['maintenance_closed' => '1'];
        $staff = ['user' => ['loggedin' => true, 'superuser' => SU_MANAGE_MODULES]];
        $GLOBALS['settings'] = $closed;
        $GLOBALS['session'] = $staff;
        $notice = resurrection_maintenance_notice();
        self::assertStringContainsString('The game is closed for maintenance.', $notice);
        self::assertStringContainsString('role="status"', $notice);
        self::assertStringContainsString('Maintenance mode', $notice);
        $GLOBALS['session'] = ['user' => ['loggedin' => true, 'superuser' => SU_MEGAUSER]];
        self::assertSame($notice, resurrection_maintenance_notice());
        foreach ([['user' => ['loggedin' => true, 'superuser' => 0]], ['user' => ['loggedin' => true, 'superuser' => SU_EDIT_CONFIG]],
            ['user' => ['loggedin' => false, 'superuser' => SU_MEGAUSER]], ['user' => []], []] as $session) {
            $GLOBALS['session'] = $session;
            self::assertSame('', resurrection_maintenance_notice(), json_encode($session));
        }
        // Open, or no settings loaded (a page that runs without a database): nothing.
        $GLOBALS['session'] = $staff;
        $GLOBALS['settings'] = ['maintenance_closed' => '0'];
        self::assertSame('', resurrection_maintenance_notice());
        $GLOBALS['settings'] = null;
        self::assertSame('', resurrection_maintenance_notice());
        // Every page and pop-up header carries it.
        $pageparts = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/pageparts.php');
        self::assertSame(2, substr_count($pageparts, 'resurrection_maintenance_notice()'));
    }

    public function testTheGameStartsOpenAndTheFreshInstallStoresTheRow(): void
    {
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertSame(1, preg_match('/"maintenance_closed"=>0,/', $installer));
        // The setting's name and the message's both fit their columns (settings.setting and game_texts.name are 20 characters).
        self::assertLessThanOrEqual(20, strlen(RESURRECTION_MAINTENANCE_SETTING));
        self::assertLessThanOrEqual(20, strlen(RESURRECTION_MAINTENANCE_TEXT));
        // The step is the one a fresh install and an upgrade share.
        $step = require dirname(__DIR__, 2) . '/upgrades/0024-maintenance-switch.php';
        self::assertSame('Add the maintenance switch: the game stays open until staff close it for maintenance', $step['description']);
    }

    public function testTheListingSaysSignUpsAreClosedWhileTheGameIs(): void
    {
        $base = ['game_list_enabled' => '1', 'serverurl' => 'https://game.example.org/', 'allowcreation' => '1'];
        self::assertTrue(resurrection_game_list_values($base, 'x')['signup_open']);
        self::assertTrue(resurrection_game_list_values($base + ['maintenance_closed' => '0'], 'x')['signup_open']);
        self::assertFalse(resurrection_game_list_values($base + ['maintenance_closed' => '1'], 'x')['signup_open']);
        // Sign-ups that were already closed stay closed when the game opens again.
        self::assertFalse(resurrection_game_list_values(['allowcreation' => '0', 'maintenance_closed' => '0'] + $base, 'x')['signup_open']);
        self::assertContains('maintenance_closed', RESURRECTION_GAME_LIST_READS);
    }

    public function testTheStaffPageIsOnTheGameMenuForTheSettingsFlag(): void
    {
        require_once 'lib/staff_shell.php';
        self::assertSame(['Game', 'Maintenance mode', 'staff/configuration.php?op=maintenance', SU_EDIT_CONFIG], RESURRECTION_STAFF_ENTRIES['maintenance']);
        self::assertSame('maintenance', resurrection_staff_shell_current('configuration.php', ['op' => 'maintenance']));
        self::assertSame('maintenance', resurrection_staff_shell_current('configuration.php', ['op' => 'maintenance_save']));
        self::assertSame('settings', resurrection_staff_shell_current('configuration.php', []));
        self::assertArrayHasKey('maintenance', RESURRECTION_STAFF_NEW_KEYS);
    }
}
