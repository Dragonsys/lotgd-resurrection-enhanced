<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * A sign-up signs the new player in (maintenance task 89, issue #105; docs/MAINT89-20261214.md). create.php reuses
 * login.php's own sign-in: the sign-in limits, resurrection_sign_in_check() and one shared success path,
 * resurrection_sign_in_establish() (bans, stored state, session rotation, the sign-in hooks), which login.php runs too.
 * Here: a sign-up over a sign-in limit, or whose account the check refuses, is not signed in, and the source holds the
 * order that keeps the sign-in's guards (the sign-up's CSRF check and limits come first; a sign-up that must confirm
 * its address never reaches the sign-in). The signed-in landing, the session id and the replay are the HTTP tests'
 * (test_account_verification_http.py, test_anonymous_sessions_http.py, test_web_application.py).
 *
 * It runs on the installed test database (after FreshInstallTest) and removes every row and setting it makes.
 */
final class SignInAfterCreateTest extends TestCase
{
    private const string PASSWORD = 'Synthetic sign-up password';

    private int $firstEvent = 0;
    /** @var list<int> */
    private array $accounts = [];
    /** @var array<string, mixed> */
    private array $server = [];
    private ?string $savedLimit = null;
    private bool $ready = false;

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'datetime', 'modules', 'output', 'sanitize', 'translator', 'account_mail',
                     'signin_throttle', 'accounts'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
    }

    protected function setUp(): void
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
        $rows = db_query('SELECT value FROM settings WHERE setting=?', true, ['signin_fail_address']);
        $this->savedLimit = $rows === [] ? null : (string)$rows[0]['value'];
        db_query('INSERT INTO settings (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=?', true, ['signin_fail_address', '20', '20']);
        $GLOBALS['settings'] = null;
        $this->firstEvent = (int)db_query('SELECT COALESCE(MAX(eventid),0) AS n FROM faillog')[0]['n'];
        $this->ready = true;
        $this->server = $_SERVER;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.50';
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        if ($this->ready) {
            if ($this->savedLimit === null) db_query('DELETE FROM settings WHERE setting=?', true, ['signin_fail_address']);
            else db_query('UPDATE settings SET value=? WHERE setting=?', true, [$this->savedLimit, 'signin_fail_address']);
            $GLOBALS['settings'] = null;
            db_query('DELETE FROM faillog WHERE eventid>?', true, [$this->firstEvent]);
            foreach ($this->accounts as $id) {
                db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$id]);
                db_query('DELETE FROM accounts WHERE acctid=?', true, [$id]);
            }
        }
        $this->accounts = [];
        $this->ready = false;
        parent::tearDown();
    }

    /** @return array{loggedin: string, authversion: string} */
    private static function state(int $id): array
    {
        $row = db_query('SELECT loggedin,authversion FROM accounts WHERE acctid=?', true, [$id])[0];
        return ['loggedin' => (string)$row['loggedin'], 'authversion' => (string)$row['authversion']];
    }

    public function testASignUpFromAnAddressOverTheSignInLimitIsNotSignedInAndTheAttemptIsLogged(): void
    {
        $this->accounts[] = $id = resurrection_create_account('SignUpLimited', self::PASSWORD);
        $before = self::state($id);
        for ($i = 1; $i <= 20; $i++) resurrection_signin_record(RESURRECTION_SIGNIN_FAILED, 'Guess' . $i);
        // The wait is the sign-in's own, in whole minutes; no password is checked and no session is begun.
        self::assertSame(15, resurrection_sign_in_new_account('SignUpLimited', self::PASSWORD));
        self::assertSame($before, self::state($id));
        // The refusal is logged as login.php logs one: the fixed word, the address, no account, the name's key.
        $rows = db_query('SELECT post,ip,acctid,id FROM faillog WHERE eventid>? AND post=?', true, [$this->firstEvent, RESURRECTION_SIGNIN_THROTTLED]);
        self::assertSame([['post' => 'signin_throttled', 'ip' => '203.0.113.50', 'acctid' => '0', 'id' => resurrection_signin_login_key('SignUpLimited')]], $rows);
        // The limit counts failures only: the refusal's own row adds nothing, and a clear address signs in (see the HTTP tests).
        self::assertSame(15, resurrection_sign_in_new_account('SignUpLimited', self::PASSWORD));
    }

    public function testASignUpTheCheckRefusesIsNotSignedIn(): void
    {
        // A locked account (a module's process-create hook may lock one) is refused by resurrection_sign_in_check(),
        // the same as at login.php: 0, no sign-in, and no failed-sign-in row, since nobody guessed anything.
        $this->accounts[] = $id = resurrection_create_account('SignUpLocked', self::PASSWORD);
        db_query('UPDATE accounts SET locked=1 WHERE acctid=?', true, [$id]);
        $before = self::state($id);
        self::assertSame(0, resurrection_sign_in_new_account('SignUpLocked', self::PASSWORD));
        self::assertSame($before, self::state($id));
        self::assertSame([], db_query('SELECT eventid FROM faillog WHERE eventid>?', true, [$this->firstEvent]));
        // A password that is not the account's is refused the same way.
        db_query('UPDATE accounts SET locked=0 WHERE acctid=?', true, [$id]);
        self::assertSame(0, resurrection_sign_in_new_account('SignUpLocked', 'Not the password at all'));
        self::assertSame($before, self::state($id));
    }

    public function testLoginPhpAndCreatePhpShareOneSuccessPathAndKeepTheGuardsInOrder(): void
    {
        $login = (string)file_get_contents('login.php');
        $create = (string)file_get_contents('create.php');
        $library = (string)file_get_contents('lib/accounts.php');
        // login.php: the throttle, the check, then the shared success path, then the redirect; it keeps no copy of it.
        $positions = array_map(static fn(string $needle): int|false => strpos($login, $needle),
            ['resurrection_signin_throttled($name)', 'resurrection_sign_in_check($name, $password)', 'resurrection_sign_in_establish($account);',
             "header('Location: village.php', true, 303);"]);
        self::assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        self::assertSame($sorted, $positions);
        foreach (['resurrection_begin_login', 'resurrection_rotate_session', "modulehook('player-login')", 'checkban('] as $copy) {
            self::assertStringNotContainsString($copy, $login, $copy);
        }
        // The shared path holds every step login.php had, in its order.
        $start = (int)strpos($library, 'function resurrection_sign_in_establish');
        $end = (int)strpos($library, 'function resurrection_sign_in_new_account');
        $establish = substr($library, $start, $end - $start);
        $order = ['checkban($account[\'login\']);', 'checkban();', 'PreferenceState::read', 'NavigationState::read', 'BuffState::read',
            'DragonPointState::history', 'resurrection_begin_login(', 'resurrection_rotate_session();', "unset(\$_SESSION['actions']);",
            "\$_SESSION['auth_version'] = \$version;", "modulehook('check-login');", "\$session['loggedin'] = true;",
            "\$_SESSION['auth_privileges']", "modulehook('player-login');"];
        $last = -1;
        foreach ($order as $step) {
            $at = strpos($establish, $step);
            self::assertNotFalse($at, $step);
            self::assertGreaterThan($last, $at, $step);
            $last = $at;
        }
        // The sign-up's own function runs the same limit, the same check and then that path.
        $new = substr($library, $end, (int)strpos($library, '/** Atomically establish a new login generation') - $end);
        $last = -1;
        foreach (['resurrection_signin_throttled($login)', 'resurrection_signin_record(RESURRECTION_SIGNIN_THROTTLED, $login)',
                     'resurrection_sign_in_check($login, $password)', 'resurrection_sign_in_establish($account);'] as $step) {
            $at = strpos($new, $step);
            self::assertNotFalse($at, $step);
            self::assertGreaterThan($last, $at, $step);
            $last = $at;
        }
        // create.php: the CSRF check, the sign-up limit and the account come first; only a sign-up that need not confirm
        // its address is signed in, after the modules' process-create hook and the sign-up is counted.
        $order = ["resurrection_require_post('sign-up');", '$wait = resurrection_signup_wait();', 'resurrection_create_account(',
            "modulehook('process-create', \$args);", "resurrection_account_mail_log('signup', 'counted', \$id);", 'if ($verify) {',
            '$signin = null;', '$held = $signin();', "header('Location: village.php', true, 303);"];
        $last = -1;
        foreach ($order as $step) {
            $at = strpos($create, $step);
            self::assertNotFalse($at, $step);
            self::assertGreaterThan($last, $at, $step);
            $last = $at;
        }
        // The password stays out of the globals the hooks can read: only the closure holds it.
        self::assertLessThan(strpos($create, "modulehook('process-create'"), strpos($create, '$signin = static fn(): ?int => resurrection_sign_in_new_account($name, $password);'));
        self::assertLessThan(strpos($create, "modulehook('process-create'"), strpos($create, "unset(\$password, \$_POST['pass1'], \$_POST['pass2']);"));
    }
}
