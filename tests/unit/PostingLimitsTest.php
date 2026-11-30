<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The limits on sign-ups, commentary and player mail (Maintenance task 4, Jim's decision J3; lib/abuse_limits.php,
 * docs/MAINT4-20261130.md). Each counts rows the game already stores, in a window that ends now, against a bounded
 * Game Settings value: the accounts made from one address in an hour (account_mail_log, REMOTE_ADDR only), the comments
 * one account posted (commentary, every section; moderators and the game's own comments aside) and the messages one
 * account sent through the mail form (mail, by its sender, without the game's own mail).
 *
 * It runs on the installed test database (after FreshInstallTest). Every row it writes is dated in 2036, after any row
 * another test writes, and removed with every setting it changes.
 */
final class PostingLimitsTest extends TestCase
{
    private const int NOW = 2_100_000_000;
    private const array SETTINGS = ['signup_hourly', 'comment_post_limit', 'comment_post_window', 'mail_send_limit', 'mail_send_window'];
    private const int PLAYER = 900001;
    private const int OTHER = 900002;

    /** @var array<string, string|null> */
    private array $saved = [];
    /** @var array<string, int> */
    private array $first = [];
    /** @var array<string, mixed> */
    private array $server = [];

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'datetime', 'modules', 'output', 'sanitize', 'translator', 'account_mail', 'abuse_limits'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
    }

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $_SERVER['REMOTE_ADDR'] = '198.51.100.40';
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
    }

    private function connect(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        $GLOBALS['session'] = ['user' => ['acctid' => 0]];
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (self::SETTINGS as $name) {
            $rows = db_query('SELECT value FROM settings WHERE setting=?', true, [$name]);
            $this->saved[$name] = $rows === [] ? null : (string)$rows[0]['value'];
        }
        foreach (['commentary' => 'commentid', 'mail' => 'messageid', 'account_mail_log' => 'eventid'] as $table => $key) {
            $this->first[$table] = (int)db_query("SELECT COALESCE(MAX($key),0) AS n FROM $table")[0]['n'];
        }
        self::assertSame([], db_query('SELECT commentid FROM commentary WHERE author IN (?,?)', true, [self::PLAYER, self::OTHER]), 'Fixture invalid: the test authors have comments.');
        self::assertSame([], db_query('SELECT messageid FROM mail WHERE originator IN (?,?)', true, [self::PLAYER, self::OTHER]), 'Fixture invalid: the test senders have mail.');
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        if ($this->saved !== []) {
            self::settings($this->saved);
            foreach (['commentary' => 'commentid', 'mail' => 'messageid', 'account_mail_log' => 'eventid'] as $table => $key) {
                db_query("DELETE FROM $table WHERE $key>?", true, [$this->first[$table]]);
            }
        }
        $this->saved = [];
        parent::tearDown();
    }

    /** @param array<string, int|string|null> $values */
    private static function settings(array $values): void
    {
        foreach ($values as $name => $value) {
            if ($value === null) db_query('DELETE FROM settings WHERE setting=?', true, [$name]);
            else db_query('INSERT INTO settings (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=?', true, [$name, (string)$value, (string)$value]);
        }
        $GLOBALS['settings'] = null;
    }

    private static function at(int $age): string
    {
        return date('Y-m-d H:i:s', self::NOW - $age);
    }

    private static function comment(int $author, int $age, string $section = 'village'): void
    {
        db_query('INSERT INTO commentary (postdate,section,author,comment) VALUES (?,?,?,?)', true, [self::at($age), $section, $author, 'Synthetic limit comment']);
    }

    private static function mail(int $originator, string $from, int $age): void
    {
        db_query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,originator) VALUES (?,?,?,?,?,?)', true, [$from, self::OTHER, 'Synthetic', 'Synthetic limit mail', self::at($age), $originator]);
    }

    public function testTheWaitLastsUntilTheOldestCountedRowLeavesTheWindow(): void
    {
        $now = 10_000;
        self::assertSame(0, resurrection_limit_wait([], 6, 60, $now));
        self::assertSame(0, resurrection_limit_wait([9950, 9960, 9970, 9980, 9990], 6, 60, $now), 'five of six: one more may go');
        // Six in the window: the next waits until the first of them is a window old (9950 + 60 = 10010).
        self::assertSame(10, resurrection_limit_wait([9950, 9960, 9970, 9980, 9990, 9999], 6, 60, $now));
        // Eight in it (a limit lowered after they were stored): until only five remain, the third's time.
        self::assertSame(30, resurrection_limit_wait([9945, 9950, 9970, 9980, 9985, 9990, 9995, 9999], 6, 60, $now));
        // Never less than a second, and no limit at all below one.
        self::assertSame(1, resurrection_limit_wait([9940, 9950], 2, 60, $now));
        self::assertSame(0, resurrection_limit_wait([9990, 9995], 0, 60, $now));
    }

    public function testDurationsAndCountsReadAsAPlayerReadsThem(): void
    {
        foreach ([0 => '1 second', 1 => '1 second', 2 => '2 seconds', 60 => '60 seconds', 119 => '119 seconds', 120 => '2 minutes',
                     121 => '3 minutes', 600 => '10 minutes', 3540 => '59 minutes', 3599 => '60 minutes', 3600 => '60 minutes',
                     7140 => '119 minutes', 7141 => '2 hours', 7200 => '2 hours', 86400 => '24 hours'] as $seconds => $read) {
            self::assertSame($read, resurrection_limit_duration($seconds), (string)$seconds);
        }
        self::assertSame('1 comment', resurrection_limit_count(1, 'comment', 'comments'));
        self::assertSame('6 comments', resurrection_limit_count(6, 'comment', 'comments'));
    }

    public function testEachRefusalSaysWhatDidNotHappenHowLongToWaitAndThatNothingChanged(): void
    {
        $this->connect();
        self::settings(['comment_post_limit' => 6, 'comment_post_window' => 60, 'mail_send_limit' => 10, 'mail_send_window' => 600]);
        self::assertSame('Your comment was not posted: you can post 6 comments in 60 seconds. Try again in 45 seconds. Nothing was changed.',
            resurrection_comment_limited_message(45));
        self::assertSame('Your message was not sent: you can send 10 messages in 10 minutes. Try again in 4 minutes. Nothing was changed.',
            resurrection_mail_limited_message(181));
        self::assertSame('Your account was not created: too many accounts were made from your address in the last hour. Try again in 60 minutes. Nothing was changed.',
            resurrection_signup_limited_message(3600));
        self::settings(['comment_post_limit' => 1, 'mail_send_limit' => 1]);
        self::assertStringStartsWith('Your comment was not posted: you can post 1 comment in 60 seconds.', resurrection_comment_limited_message(1));
        self::assertStringStartsWith('Your message was not sent: you can send 1 message in 10 minutes.', resurrection_mail_limited_message(1));
        // The wording rule (Phase 6 task 27): never a reload, a fresh form or an operator.
        foreach ([resurrection_comment_limited_message(5), resurrection_mail_limited_message(5), resurrection_signup_limited_message(5)] as $message) {
            self::assertDoesNotMatchRegularExpression('/reload|refresh|fresh form|operator|administrator|contact/i', $message);
        }
    }

    public function testCommentsAreCountedPerAccountInEverySectionInTheWindow(): void
    {
        $this->connect();
        self::settings(['comment_post_limit' => 6, 'comment_post_window' => 60]);
        $wait = static fn (int $superuser = 0): int => resurrection_comment_wait(self::PLAYER, $superuser, self::NOW);
        // Five in three sections, one a window old, another player's and the game's own (author 0): one more may go.
        foreach ([50, 40, 30] as $age) self::comment(self::PLAYER, $age, 'village');
        self::comment(self::PLAYER, 20, 'inn');
        self::comment(self::PLAYER, 10, 'motd');
        self::comment(self::PLAYER, 60, 'village');
        foreach ([5, 4, 3, 2, 1, 0] as $age) self::comment(self::OTHER, $age, 'village');
        foreach ([5, 4, 3, 2, 1, 0] as $age) self::comment(0, $age, 'village');
        self::assertSame(0, $wait());
        // The sixth holds the next back until the first of them (50 seconds old) is 60 seconds old.
        self::comment(self::PLAYER, 5, 'gardens');
        self::assertSame(10, $wait());
        // A moderator (SU_EDIT_COMMENTS) is not limited; another flag is no exemption.
        self::assertSame(0, $wait(SU_EDIT_COMMENTS));
        self::assertSame(10, $wait(SU_EDIT_PETITIONS | SU_IS_GAMEMASTER | SU_EDIT_USERS));
        // The settings: a longer window counts the older one too; a higher limit lets the next one go.
        self::settings(['comment_post_window' => 120]);
        self::assertSame(70, $wait(), 'seven in two minutes: until only five remain, when the second oldest (50 s old) leaves');
        self::settings(['comment_post_limit' => 8]);
        self::assertSame(0, $wait());
        // Bounded: a stored 0 is read as 1, and a window of 5 seconds as 10.
        self::settings(['comment_post_limit' => 0, 'comment_post_window' => 5]);
        self::assertSame(5, $wait(), 'the comment 5 seconds old leaves a 10-second window at 10 seconds');
        self::assertSame(0, resurrection_comment_wait(0, 0, self::NOW), 'no account, no count');
    }

    public function testMailIsCountedPerSenderWithoutTheGamesOwnMail(): void
    {
        $this->connect();
        self::settings(['mail_send_limit' => 10, 'mail_send_window' => 600]);
        $wait = static fn (): int => resurrection_mail_send_wait(self::PLAYER, self::NOW);
        // Nine sent through the form (one under a game master's label), one ten minutes old, the game's own mail sent
        // while the player acted (originator the player, msgfrom 0) and another sender's: one more may go.
        foreach ([500, 400, 300, 200, 100, 90, 80, 70] as $age) self::mail(self::PLAYER, (string)self::PLAYER, $age);
        self::mail(self::PLAYER, '`^Ramius', 60);
        self::mail(self::PLAYER, (string)self::PLAYER, 600);
        foreach (range(1, 12) as $age) self::mail(self::PLAYER, '0', $age);
        foreach (range(1, 12) as $age) self::mail(self::OTHER, (string)self::OTHER, $age);
        self::assertSame(0, $wait());
        self::mail(self::PLAYER, (string)self::PLAYER, 10);
        self::assertSame(100, $wait(), 'until the first of the ten (500 s old) is 600 s old');
        self::settings(['mail_send_limit' => 11]);
        self::assertSame(0, $wait());
        // Bounded: a window of 0 is read as 60 seconds, a limit of 500 as 100.
        self::settings(['mail_send_limit' => 1, 'mail_send_window' => 0]);
        self::assertSame(50, $wait(), 'one in the last minute: the one 10 s old leaves a 60-second window at 60 s');
        self::settings(['mail_send_limit' => 500, 'mail_send_window' => 600]);
        self::assertSame(100, resurrection_bounded_setting('mail_send_limit', '500'));
        self::assertSame(0, $wait());
    }

    public function testSignUpsAreCountedPerAddressInAnHour(): void
    {
        $this->connect();
        self::settings(['signup_hourly' => 5]);
        $log = static fn (string $result, int $age) => resurrection_account_mail_log('signup', $result, 0, '', self::NOW - $age);
        // Four made in the hour, one an hour old, and refusals (which never count): one more may be made.
        foreach ([3000, 2000, 1000, 500] as $age) $log('counted', $age);
        $log('counted', 3600);
        foreach ([400, 300, 200] as $age) $log('limited', $age);
        self::assertSame(0, resurrection_signup_wait(self::NOW));
        $log('counted', 100);
        self::assertSame(600, resurrection_signup_wait(self::NOW), 'until the first of the five (3000 s old) is an hour old');
        // Another address may sign up; a forwarded-for header changes nothing (REMOTE_ADDR only).
        $_SERVER['REMOTE_ADDR'] = '198.51.100.41';
        self::assertSame(0, resurrection_signup_wait(self::NOW));
        $_SERVER['REMOTE_ADDR'] = '198.51.100.40';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.41';
        self::assertSame(600, resurrection_signup_wait(self::NOW));
        // The bounded setting: 6 lets one more go; a stored 0 is read as 1.
        self::settings(['signup_hourly' => 6]);
        self::assertSame(0, resurrection_signup_wait(self::NOW));
        self::assertNull(resurrection_account_mail_limited('signup', 0, '', self::NOW));
        self::settings(['signup_hourly' => 0]);
        self::assertSame(1, resurrection_account_mail_limit_max('signup-requester'));
        self::assertSame(3500, resurrection_signup_wait(self::NOW), 'one an hour: until the newest (100 s old) is an hour old');
        self::assertSame('signup-requester', resurrection_account_mail_limited('signup', 0, '', self::NOW));
    }

    public function testCreatePhpCountsAndLimitsEverySignUpWhateverTheMode(): void
    {
        // Phase 6 task 13c limited and counted sign-ups only while requirevalidemail was on; since maintenance task 4
        // create.php checks the wait and logs the sign-up in every mode, before any account is made.
        $page = (string)file_get_contents('create.php');
        $check = strpos($page, '$wait = resurrection_signup_wait();');
        self::assertNotFalse($check);
        self::assertLessThan(strpos($page, 'resurrection_create_account('), $check);
        self::assertStringNotContainsString("\$verify && resurrection_account_mail_limited('signup')", $page);
        self::assertMatchesRegularExpression("/invalidatedatacache\\('newest'\\);\\s+resurrection_account_mail_log\\('signup', 'counted', \\\$id\\);\\s+if \\(\\\$verify\\)/", $page);
    }

    public function testTheFreshInstallStoresTheDefaultsAndTheMailIndex(): void
    {
        $this->connect();
        $defaults = ['signup_hourly' => '5', 'comment_post_limit' => '6', 'comment_post_window' => '60', 'mail_send_limit' => '10', 'mail_send_window' => '600'];
        require 'lib/installer/installer_default_settings.php';
        /** @var array<string, int|string> $default_settings */
        foreach ($defaults as $name => $value) {
            self::assertSame($value, (string)$default_settings[$name], $name);
            self::assertSame($value, $this->saved[$name], 'the installed database holds ' . $name);
        }
        // The mail limit's index: the sender and the time.
        self::assertSame(['originator', 'sent'], array_column(db_query("SELECT COLUMN_NAME AS col FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mail' AND INDEX_NAME='originator' ORDER BY SEQ_IN_INDEX"), 'col'));
    }
}
