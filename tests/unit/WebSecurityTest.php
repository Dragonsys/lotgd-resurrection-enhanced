<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Passwords;
use Resurrection\Security\Csrf;

final class WebSecurityTest extends TestCase
{
    public function testPasswordsRejectReplayAndMalformedCredentials(): void
    {
        $password = "Synthetic O'Reilly \\ password";
        $hash = Passwords::hash($password);
        self::assertTrue(Passwords::verify($password, $hash));
        self::assertFalse(Passwords::verify('wrong password', $hash));
        self::assertFalse(Passwords::verify($hash, $hash));
        self::assertFalse(Passwords::verify('!md52!' . $hash, $hash));
        self::assertFalse(Passwords::verify([], $hash));
        self::assertFalse(Passwords::verify(null, $hash));
        self::assertFalse(Passwords::verify("bad\0password", $hash));
        self::assertFalse(Passwords::verify($password, md5(md5($password))));
        self::assertFalse(password_needs_rehash($hash, PASSWORD_DEFAULT));
    }
    public function testHashingDoesNotSilentlyTruncate(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Passwords::hash(str_repeat('a', 73));
    }
    public function testCsrfIsSessionBoundAndDoesNotAcceptArrays(): void
    {
        $one = $two = [];
        $token = Csrf::token($one);
        self::assertSame($token, Csrf::token($one));
        self::assertNotSame($token, Csrf::token($two));
        self::assertTrue(Csrf::valid($one, $token));
        self::assertFalse(Csrf::valid($two, $token));
        self::assertFalse(Csrf::valid([], $token));
        self::assertFalse(Csrf::valid($one, [$token]));
        self::assertFalse(Csrf::valid($one, ''));
        self::assertStringContainsString($token, Csrf::field($one));
        Csrf::requirePost($one, 'POST', $token);
    }
    public function testCsrfRejectsGetEvenWithValidToken(): void
    {
        $state = [];
        $token = Csrf::token($state);
        $this->expectException(\DomainException::class);
        Csrf::requirePost($state, 'GET', $token);
    }
    public function testCsrfRejectsPostWithWrongToken(): void
    {
        $state = [];
        Csrf::token($state);
        $this->expectException(\DomainException::class);
        Csrf::requirePost($state, 'POST', str_repeat('0', 64));
    }
    public function testPlayerIdCookieKeepsOnlyTheGeneratedFormat(): void
    {
        require_once 'lib/web_security.php';
        $valid = md5('1.1.2 generated this from microtime()');
        $stored = bin2hex(random_bytes(16));
        // A valid cookie is the player's ID and is not resent.
        self::assertSame([$valid, false], resurrection_player_id($valid, $stored));
        self::assertSame([strtoupper($valid), false], resurrection_player_id(strtoupper($valid), ''));
        $invalid = ['', str_repeat('a', 31), str_repeat('a', 33), str_repeat('f', 64), str_repeat('g', 32), "AAAAAAAAA'><svg/onload=alert(1)>",
            ' ' . substr($valid, 1), substr($valid, 1) . "\n", null, [$valid], 12345678901234567890123456789012];
        foreach ($invalid as $cookie) {
            // Anything else is no cookie: the stored ID when it is valid, else a new one; either is resent.
            self::assertSame([$stored, true], resurrection_player_id($cookie, $stored));
            foreach ([null, '', '"><img src=y>', str_repeat('b', 40), $cookie] as $bad) {
                [$id, $send] = resurrection_player_id($cookie, $bad);
                self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $id);
                self::assertTrue($send);
            }
        }
        self::assertNotSame(resurrection_player_id(null, null)[0], resurrection_player_id(null, null)[0]);
    }

    /**
     * Run $code in a child PHP with lib/web_security.php loaded, the session files in $directory and the session cookie
     * $cookie (none when null). As the game's error handler does, every warning or notice is an error, so a helper that
     * warns fails here. $code fills $out, which comes back decoded.
     * @return array<string, mixed>
     */
    private static function sessionChild(string $directory, string $code, ?string $cookie = null): array
    {
        $prelude = <<<'PHP'
            error_reporting(E_ALL);
            set_error_handler(static function (int $s, string $m, string $f, int $l): never { throw new ErrorException($m, 0, $s, $f, $l); });
            define('RESURRECTION_ENTRY', true);
            require 'src/autoload.php';
            require 'lib/web_security.php';
            ini_set('session.save_path', $argv[1]);
            ini_set('session.gc_probability', '0');
            $_COOKIE = $argv[2] === '' ? [] : [session_name() => $argv[2]];
            $files = static fn (): array => array_map('basename', glob($argv[1] . '/sess_*') ?: []);
            $out = [];
            PHP;
        $script = $prelude . "\n" . $code . "\necho json_encode(\$out, JSON_THROW_ON_ERROR);";
        $process = proc_open([PHP_BINARY, '-r', $script, '--', $directory, $cookie ?? ''], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        $output = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors . $output);
        self::assertSame('', $errors);
        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testASessionWithoutItsCookieIsPutOffAndEndsAndRotatesWithoutWarnings(): void
    {
        // Maintenance task 2: a request without the session cookie runs on an in-memory session. Nothing starts and no
        // file is written; ending it (a sign-out, a time-out) works without an open session; rotating it (a sign-in, an
        // account grant) starts the real session then, with a new ID, the state carried in and lib/common.php's $session
        // reference intact. A request with the cookie resumes its session exactly as before, and ending it deletes the
        // file. A session cookie the visitor chose never becomes the session's ID (strict mode).
        $directory = sys_get_temp_dir() . '/resurrection-sessions-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        try {
            $out = self::sessionChild($directory, <<<'PHP'
                resurrection_start_session();
                $out['started'] = [session_status(), resurrection_session_deferred(), $_SESSION];
                $_SESSION['session'] ??= [];
                $session =& $_SESSION['session'];
                $session['message'] = 'not kept';
                resurrection_end_session();
                $out['ended'] = [session_status(), resurrection_session_deferred(), $_SESSION];
                session_write_close();
                $out['files'] = $files();
                PHP);
            self::assertSame(['started' => [PHP_SESSION_NONE, true, []], 'ended' => [PHP_SESSION_NONE, true, []], 'files' => []], $out);

            $out = self::sessionChild($directory, <<<'PHP'
                resurrection_start_session();
                $_SESSION['session'] ??= [];
                $session =& $_SESSION['session'];
                $session['message'] = 'carried';
                $before = $files();
                resurrection_rotate_session();
                $session['loggedin'] = true;
                $out = ['before' => $before, 'status' => session_status(), 'deferred' => resurrection_session_deferred(), 'id' => session_id(),
                    'session' => $_SESSION['session'], 'csrf' => preg_match('/\A[a-f0-9]{64}\z/', (string)($_SESSION['csrf'] ?? '')) === 1];
                $out['kept again'] = [resurrection_session_keep(), session_id()];
                session_write_close();
                $out['files'] = $files();
                PHP);
            self::assertSame([], $out['before']);
            self::assertSame(PHP_SESSION_ACTIVE, $out['status']);
            self::assertFalse($out['deferred']);
            self::assertSame(['message' => 'carried', 'loggedin' => true], $out['session'], 'carried in, and $session still writes to it');
            self::assertTrue($out['csrf']);
            self::assertSame([true, $out['id']], $out['kept again'], 'keeping an open session changes nothing');
            self::assertSame(['sess_' . $out['id']], $out['files']);
            $id = $out['id'];

            $out = self::sessionChild($directory, <<<'PHP'
                resurrection_start_session();
                $out = ['status' => session_status(), 'deferred' => resurrection_session_deferred(), 'id' => session_id(), 'session' => $_SESSION['session'] ?? null];
                resurrection_rotate_session();
                $out['rotated'] = [session_id(), $files()];
                resurrection_end_session();
                $out['ended'] = [session_status(), $_SESSION, $files()];
                PHP, $id);
            self::assertSame(['status' => PHP_SESSION_ACTIVE, 'deferred' => false, 'id' => $id, 'session' => ['message' => 'carried', 'loggedin' => true]],
                array_diff_key($out, ['rotated' => 1, 'ended' => 1]));
            self::assertNotSame($id, $out['rotated'][0], 'an open session is regenerated');
            self::assertNotContains('sess_' . $id, $out['rotated'][1], 'and its old file deleted');
            self::assertSame([PHP_SESSION_NONE, [], []], $out['ended'], 'a sign-out deletes the file');

            $chosen = str_repeat('a', 32);
            $out = self::sessionChild($directory, <<<'PHP'
                resurrection_start_session();
                $out = ['status' => session_status(), 'id' => session_id()];
                session_write_close();
                $out['files'] = $files();
                PHP, $chosen);
            self::assertSame(PHP_SESSION_ACTIVE, $out['status']);
            self::assertNotSame($chosen, $out['id']);
            self::assertNotContains('sess_' . $chosen, $out['files']);

            // Keeping a session that was put off starts it, and says so.
            $out = self::sessionChild($directory, <<<'PHP'
                resurrection_start_session();
                $out = ['kept' => resurrection_session_keep(), 'status' => session_status(), 'deferred' => resurrection_session_deferred()];
                session_destroy();
                PHP);
            self::assertSame(['kept' => true, 'status' => PHP_SESSION_ACTIVE, 'deferred' => false], $out);

            // Without the game's session handling (webcron.php and cron.php never start it), keeping does nothing and
            // says no session is open.
            $out = self::sessionChild($directory, <<<'PHP'
                $out = ['kept' => resurrection_session_keep(), 'status' => session_status(), 'deferred' => resurrection_session_deferred()];
                PHP);
            self::assertSame(['kept' => false, 'status' => PHP_SESSION_NONE, 'deferred' => false], $out);
        } finally {
            array_map('unlink', glob($directory . '/*') ?: []);
            rmdir($directory);
        }
    }
}
