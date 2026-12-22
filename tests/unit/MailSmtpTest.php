<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Mail\MailTransport;
use Resurrection\Mail\SmtpClient;
use Resurrection\Mail\SmtpFailure;
use Resurrection\Mail\SmtpMessage;
use Resurrection\Mail\SmtpSettings;

/**
 * SMTP mail (maintenance task 6, src/Mail/): the message's bytes as RFC 5321, 5322, 2045 and 2047 want them, the
 * configuration file's rules, the refusals that come before any connection (a line break in a header value; a plain
 * connection with a login, or to a host that is not this machine), the time limits against a peer that stalls, and the
 * password kept out of every dump, trace and log line. A peer is a child PHP on 127.0.0.1, or a listener in this process
 * on 127.0.0.1 or 127.0.0.2: nothing leaves the machine. The tests through the game's own pages, over STARTTLS and TLS
 * with a throwaway CA, are tests/tooling/test_smtp_mail_http.py.
 *
 * Without SMTP configured, mail() is called exactly as before: a child PHP whose mail goes to a capture
 * (AccountMailFixture), on the installed test database, so the name sorts after FreshInstallTest.
 */
final class MailSmtpTest extends TestCase
{
    use AccountMailFixture;

    private const string PASSWORD = 'Synthetic SMTP password 4f1d';
    /** Every line the transport writes to the PHP error log. */
    private const string LINE = '/\AResurrection: SMTP mail was not sent: the (config|connect|TLS|auth|send) stage failed \(reply (none|[2-5][0-9]{2})\): [a-z][^\r\n]*\.\z/';

    private string $log = '';
    private string $savedLog = '';
    /** @var list<array{0: resource, 1: array<int, resource>}> child peers still to reap */
    private array $peers = [];

    public static function setUpBeforeClass(): void
    {
        self::loadAccountMail();
    }

    protected function setUp(): void
    {
        $this->log = (string)tempnam(sys_get_temp_dir(), 'resurrection-smtp-log-');
        $this->savedLog = (string)ini_get('error_log');
        MailTransport::configure([]);
    }

    /** Send the PHP error log to this test's file. (PHPUnit points it at its own capture while a test method runs.) */
    private function captureLog(): void
    {
        ini_set('error_log', $this->log);
    }

    protected function tearDown(): void
    {
        MailTransport::configure([]);
        ini_set('error_log', $this->savedLog);
        if (is_file($this->log)) unlink($this->log);
        foreach ($this->peers as [$process, $pipes]) {
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
            proc_terminate($process);
            proc_close($process);
        }
        $this->peers = [];
        $this->restoreAccountMailFixture();
        parent::tearDown();
    }

    public function testTheMessageBytesAreWhatTheRfcsAskFor(): void
    {
        $long = trim(str_repeat('long ', 60));
        $body = "First line\n.starts with a dot\n..two dots\n.\n" . $long . "\nZeile mit Ümlaut und 雪\r\nold Mac line\rtrailing space \ttab\t\nlast line, no break";
        $subject = 'Prüfung: ' . str_repeat('雪', 30) . ' and an ASCII tail long enough to need another line';
        $message = SmtpMessage::build('game@example.org', 'player@example.org', $subject, $body, 1764580000, str_repeat('0f', 16));
        // Every line ends in CRLF; nothing but printable ASCII; no line passes 78 characters in the head or 76 in the body.
        self::assertSame(0, preg_match('/\r(?!\n)|(?<!\r)\n/', $message), 'a bare CR or LF');
        self::assertSame(0, preg_match('/[^\x20-\x7E\r\n]/', $message), 'a byte that is not printable ASCII');
        self::assertStringEndsWith("\r\n", $message);
        [$head, $encoded] = explode("\r\n\r\n", $message, 2);
        foreach (explode("\r\n", $head) as $line) self::assertLessThanOrEqual(78, strlen($line), $line);
        foreach (explode("\r\n", substr($encoded, 0, -2)) as $line) {
            self::assertLessThanOrEqual(76, strlen($line), $line);
            self::assertDoesNotMatchRegularExpression('/[ \t]\z/', $line, 'white space at the end of a line is encoded (RFC 2045, 6.7)');
        }
        self::assertStringContainsString("=\r\n", $encoded, 'the long line is broken with soft line breaks');
        // The head: the fixed headers in order, the subject as RFC 2047 encoded words of whole characters on folded lines.
        $headers = explode("\r\n", (string)preg_replace("/\r\n(?=[ \t])/", '', $head));
        self::assertSame(['Date: ' . gmdate('D, d M Y H:i:s', 1764580000) . ' +0000', 'Message-ID: <' . str_repeat('0f', 16) . '@example.org>',
            'From: game@example.org', 'To: player@example.org'], array_slice($headers, 0, 4));
        self::assertSame(['MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: quoted-printable',
            'Auto-Submitted: auto-generated'], array_slice($headers, 5));
        self::assertCount(9, $headers);
        self::assertStringStartsWith('Subject: =?UTF-8?B?', $headers[4]);
        $words = explode(' ', substr($headers[4], strlen('Subject: ')));
        self::assertGreaterThan(2, count($words));
        $decoded = '';
        foreach ($words as $word) {
            self::assertMatchesRegularExpression('/\A=\?UTF-8\?B\?[A-Za-z0-9+\/]+={0,2}\?=\z/', $word);
            self::assertLessThanOrEqual(75, strlen($word));
            $part = (string)base64_decode(substr($word, 10, -2), true);
            self::assertTrue(mb_check_encoding($part, 'UTF-8'), 'a word that splits a character');
            $decoded .= $part;
        }
        self::assertSame($subject, $decoded);
        // The body: quoted-printable that decodes to the text with CRLF line ends, UTF-8 intact.
        self::assertStringContainsString('Zeile mit =C3=9Cmlaut und =E9=9B=AA', $encoded);
        self::assertSame("First line\r\n.starts with a dot\r\n..two dots\r\n.\r\n" . $long . "\r\nZeile mit Ümlaut und 雪\r\nold Mac line\r\ntrailing space \ttab\t\r\n"
            . "last line, no break\r\n", quoted_printable_decode($encoded));
        // The DATA payload: a dot added before every line that starts with one, and the line with one dot to end it.
        $data = SmtpMessage::stuff($message);
        self::assertStringEndsWith("\r\n.\r\n", $data);
        foreach (["\r\n..starts with a dot\r\n", "\r\n...two dots\r\n", "\r\n..\r\n"] as $stuffed) self::assertStringContainsString($stuffed, $data);
        // Undone as a server undoes it (RFC 5321, 4.5.2), it is the message again.
        $lines = explode("\r\n", substr($data, 0, -5));
        self::assertSame($message, implode("\r\n", array_map(static fn (string $line): string => str_starts_with($line, '.') ? substr($line, 1) : $line, $lines)) . "\r\n");
        // A short printable ASCII subject goes as it is; one that could be read as an encoded word does not.
        self::assertSame('Test mail from the game', SmtpMessage::subject('Test mail from the game'));
        self::assertSame('=?UTF-8?B?' . base64_encode('Looks =?like?= a word') . '?=', SmtpMessage::subject('Looks =?like?= a word'));
        // A CR, LF or NUL in an address or the subject: nothing is built.
        foreach ([["game@example.org\r\nBcc: other@example.org", 'player@example.org', 'Subject'], ['game@example.org', "player@example.org\n", 'Subject'],
                ['game@example.org', 'player@example.org', "Subject\r"], ['game@example.org', 'player@example.org', "Subject\0"]] as [$from, $to, $line]) {
            try {
                SmtpMessage::build($from, $to, $line, 'Body');
                self::fail('built: ' . json_encode([$from, $to, $line]));
            } catch (\InvalidArgumentException) {
            }
        }
    }

    public function testTheConfigurationFileValuesFollowTheRules(): void
    {
        $this->captureLog();
        $login = ['SMTP_USER' => 'game@example.org', 'SMTP_PASS' => self::PASSWORD];
        $accepted = [
            [['SMTP_HOST' => 'smtp.example.org', 'SMTP_SECURITY' => 'starttls'] + $login, 'SMTP to smtp.example.org, port 587, STARTTLS, with a login'],
            [['SMTP_HOST' => 'SMTP.Example.org', 'SMTP_SECURITY' => 'tls', 'SMTP_PORT' => '2465'] + $login, 'SMTP to smtp.example.org, port 2465, TLS from the start, with a login'],
            [['SMTP_HOST' => '192.0.2.25', 'SMTP_SECURITY' => 'tls', 'SMTP_PORT' => 465], 'SMTP to 192.0.2.25, port 465, TLS from the start, without a login'],
            [['SMTP_HOST' => 'localhost', 'SMTP_SECURITY' => 'none'], 'SMTP to localhost, port 25, no TLS (a relay on this machine), without a login'],
            [['SMTP_HOST' => '[::1]', 'SMTP_SECURITY' => 'none', 'SMTP_PORT' => 2525, 'SMTP_USER' => '', 'SMTP_PASS' => ''], 'SMTP to ::1, port 2525, no TLS (a relay on this machine), without a login'],
            [['SMTP_HOST' => 'smtp.example.org', 'SMTP_SECURITY' => 'starttls', 'SMTP_CAFILE' => __FILE__] + $login,
                'SMTP to smtp.example.org, port 587, STARTTLS, with a login, trusting only the CA file the configuration file names'],
        ];
        foreach ($accepted as [$values, $line]) {
            MailTransport::configure(['MAIL_TRANSPORT' => 'smtp'] + $values);
            self::assertTrue(MailTransport::smtp());
            self::assertSame($line . ' (set in the configuration file)', MailTransport::describe());
            self::assertSame($line, SmtpSettings::fromValues($values)->describe());
        }
        $refused = [
            'SMTP_SECURITY must be starttls, tls or none' => [['SMTP_SECURITY' => null], ['SMTP_SECURITY' => 'ssl'], ['SMTP_SECURITY' => 'STARTTLS'], ['SMTP_SECURITY' => 1]],
            'SMTP_HOST must be a host name or an IP address' => [['SMTP_HOST' => null], ['SMTP_HOST' => ''], ['SMTP_HOST' => 'smtp example.org'], ['SMTP_HOST' => "smtp.example.org\n"],
                ['SMTP_HOST' => 'smtp..example.org'], ['SMTP_HOST' => '-smtp.example.org'], ['SMTP_HOST' => 'smtp.example.org:587'], ['SMTP_HOST' => ['smtp.example.org']]],
            'SMTP_PORT must be a port number from 1 to 65535' => [['SMTP_PORT' => 0], ['SMTP_PORT' => '0'], ['SMTP_PORT' => 65536], ['SMTP_PORT' => '587 '], ['SMTP_PORT' => '0587'],
                ['SMTP_PORT' => 587.0], ['SMTP_PORT' => -1]],
            'SMTP_USER and SMTP_PASS must be text of at most 255 bytes' => [['SMTP_USER' => "game\n", 'SMTP_PASS' => self::PASSWORD], ['SMTP_USER' => 'game', 'SMTP_PASS' => str_repeat('p', 256)],
                ['SMTP_USER' => 'game', 'SMTP_PASS' => 12345]],
            'SMTP_USER and SMTP_PASS must both be set, or both be empty' => [['SMTP_USER' => 'game'], ['SMTP_PASS' => self::PASSWORD]],
            'SMTP_CAFILE must be an absolute path to a readable file' => [['SMTP_CAFILE' => 'ca.pem'], ['SMTP_CAFILE' => '/nonexistent/resurrection-test-ca.pem'],
                ['SMTP_CAFILE' => sys_get_temp_dir()], ['SMTP_CAFILE' => 1]],
            'a connection without TLS may go only to 127.0.0.1, ::1 or localhost' => [['SMTP_SECURITY' => 'none', 'SMTP_HOST' => '127.0.0.2'],
                ['SMTP_SECURITY' => 'none', 'SMTP_HOST' => 'mail.example.org'], ['SMTP_SECURITY' => 'none', 'SMTP_HOST' => '192.0.2.25'] + $login],
            'a connection without TLS never sends a login' => [['SMTP_SECURITY' => 'none', 'SMTP_HOST' => 'localhost'] + $login, ['SMTP_SECURITY' => 'none', 'SMTP_HOST' => '127.0.0.1'] + $login],
        ];
        $base = ['SMTP_HOST' => 'smtp.example.org', 'SMTP_SECURITY' => 'starttls'];
        foreach ($refused as $reason => $cases) {
            foreach ($cases as $case) {
                $values = array_replace($base, $case);
                MailTransport::configure(['MAIL_TRANSPORT' => 'smtp'] + $values);
                self::assertTrue(MailTransport::smtp(), $reason);
                self::assertSame('SMTP, but the configuration file\'s mail settings cannot be used: ' . $reason . '. No mail is sent until they are fixed.', MailTransport::describe());
                try {
                    SmtpSettings::fromValues($values);
                    self::fail('accepted: ' . $reason);
                } catch (\InvalidArgumentException $refusal) {
                    self::assertSame($reason, $refusal->getMessage());
                }
            }
        }
        // MAIL_TRANSPORT: missing, empty or "mail" is PHP's mail(), whatever else the file holds; anything but "smtp" else
        // is refused, and is not mail() either.
        foreach ([null, '', 'mail'] as $transport) {
            MailTransport::configure(['MAIL_TRANSPORT' => $transport] + $base + $login);
            self::assertFalse(MailTransport::smtp());
            self::assertSame('PHP mail() (the server\'s own mail program)', MailTransport::describe());
        }
        foreach (['sendmail', 'SMTP', 'Mail', 1, true] as $transport) {
            MailTransport::configure(['MAIL_TRANSPORT' => $transport] + $base);
            self::assertTrue(MailTransport::smtp());
            self::assertSame('SMTP, but the configuration file\'s mail settings cannot be used: MAIL_TRANSPORT must be mail or smtp. No mail is sent until they are fixed.', MailTransport::describe());
        }
        self::assertSame([], $this->logged());
    }

    public function testThePasswordIsInNoDumpTraceOrLogLine(): void
    {
        $this->captureLog();
        $settings = SmtpSettings::fromValues(['SMTP_HOST' => 'smtp.example.org', 'SMTP_SECURITY' => 'starttls', 'SMTP_USER' => 'game', 'SMTP_PASS' => self::PASSWORD]);
        self::assertSame(self::PASSWORD, $settings->password());
        ob_start();
        var_dump($settings);
        var_dump((array)$settings);
        print_r($settings);
        print_r((array)$settings);
        var_export($settings);
        var_export((array)$settings);
        debug_zval_dump($settings);
        echo json_encode($settings), json_encode((array)$settings), serialize(get_object_vars($settings)), $settings->describe();
        $dumps = (string)ob_get_clean();
        self::assertStringNotContainsString(self::PASSWORD, $dumps);
        self::assertStringContainsString('(not shown)', $dumps);
        try {
            serialize($settings);
            self::fail('serialized');
        } catch (\LogicException) {
        }
        self::assertFalse((new \ReflectionMethod(SmtpSettings::class, '__clone'))->isPublic(), 'a copy would have no password');
        MailTransport::configure(['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => 'smtp.example.org', 'SMTP_SECURITY' => 'starttls', 'SMTP_USER' => 'game', 'SMTP_PASS' => self::PASSWORD]);
        self::assertStringNotContainsString(self::PASSWORD, MailTransport::describe());
        self::assertStringNotContainsString('game', MailTransport::describe());
        // A failure's trace, with arguments kept: the password, the message and the link in it are not there.
        $ignore = (string)ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $closed = SmtpSettings::fromValues(['SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => self::closedPort(), 'SMTP_SECURITY' => 'tls', 'SMTP_USER' => 'game', 'SMTP_PASS' => self::PASSWORD]);
            SmtpClient::send($closed, 'game@example.org', 'player@example.org', "Open https://game.example.org/account.php?op=open&t=SECRETTOKEN\r\n", microtime(true), microtime(true) + 5);
            self::fail('sent');
        } catch (SmtpFailure $failure) {
            self::assertSame(['connect', null, 'the connection was refused or the host was not found'], [$failure->stage, $failure->reply, $failure->reason]);
            $trace = print_r($failure->getTrace(), true) . $failure->getTraceAsString() . $failure->getMessage() . $failure->line();
            self::assertStringContainsString('SensitiveParameterValue', $trace);
            foreach ([self::PASSWORD, 'SECRETTOKEN'] as $secret) self::assertStringNotContainsString($secret, $trace);
        } finally {
            ini_set('zend.exception_ignore_args', $ignore);
        }
        // The lines the transport logs on the failures it can meet here: never the password, the body or its link.
        MailTransport::configure(['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => self::closedPort(), 'SMTP_SECURITY' => 'tls', 'SMTP_USER' => 'game', 'SMTP_PASS' => self::PASSWORD]);
        self::assertFalse(MailTransport::send('game@example.org', 'player@example.org', 'Choose a new password', "Open https://game.example.org/account.php?op=open&t=SECRETTOKEN\n"));
        self::assertFalse(MailTransport::send('game@example.org', 'player@example.org', 'Choose a new password', "Open https://game.example.org/account.php?op=open&t=SECRETTOKEN\n"));
        MailTransport::configure(['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => 'mail.example.org', 'SMTP_SECURITY' => 'none', 'SMTP_USER' => 'game', 'SMTP_PASS' => self::PASSWORD]);
        self::assertFalse(MailTransport::send('game@example.org', 'player@example.org', 'Choose a new password', "Open https://game.example.org/account.php?op=open&t=SECRETTOKEN\n"));
        $this->assertLogged([
            'Resurrection: SMTP mail was not sent: the connect stage failed (reply none): the connection was refused or the host was not found.',
            'Resurrection: SMTP mail was not sent: the connect stage failed (reply none): not tried, because an earlier send in this request failed there.',
            'Resurrection: SMTP mail was not sent: the config stage failed (reply none): a connection without TLS may go only to 127.0.0.1, ::1 or localhost.',
        ]);
        self::assertStringNotContainsString('SECRETTOKEN', (string)file_get_contents($this->log));
    }

    public function testEveryParameterThatCarriesTheLoginOrAMessageIsMarked(): void
    {
        $checked = 0;
        foreach ([SmtpSettings::class, SmtpMessage::class, SmtpClient::class, SmtpFailure::class, MailTransport::class] as $class) {
            foreach ((new \ReflectionClass($class))->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() !== $class) continue;
                foreach ($method->getParameters() as $parameter) {
                    $checked++;
                    if (preg_match('/\A(password|values|body|message|line|data)\z/', $parameter->getName())) {
                        self::assertNotSame([], $parameter->getAttributes(\SensitiveParameter::class), $class . '::' . $method->getName() . '($' . $parameter->getName() . ')');
                    }
                }
            }
        }
        self::assertGreaterThan(20, $checked);
        $marked = static fn (string $class, string $method): array => array_values(array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(),
            array_filter((new \ReflectionMethod($class, $method))->getParameters(), static fn (\ReflectionParameter $parameter): bool => $parameter->getAttributes(\SensitiveParameter::class) !== [])));
        foreach ([[SmtpSettings::class, 'fromValues', 'values'], [SmtpSettings::class, '__construct', 'password'], [MailTransport::class, 'configure', 'values'],
                [MailTransport::class, 'send', 'body'], [SmtpMessage::class, 'build', 'body'], [SmtpMessage::class, 'stuff', 'message'], [SmtpClient::class, 'send', 'message'],
                [SmtpClient::class, 'command', 'line'], [SmtpClient::class, 'write', 'data']] as [$class, $method, $parameter]) {
            self::assertSame([$parameter], $marked($class, $method), $class . '::' . $method);
        }
        // The one send function that hands the body to the transport.
        self::assertSame(['body'], array_values(array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(),
            array_filter((new \ReflectionFunction('resurrection_send_email'))->getParameters(), static fn (\ReflectionParameter $parameter): bool => $parameter->getAttributes(\SensitiveParameter::class) !== []))));
    }

    /**
     * The SMTP client, the update check (maintenance task 7, src/Update/ReleaseClient.php) and the Game List's request to
     * the shared list (maintenance task 137) are the game's outgoing connections, and they stay the only ones: every call
     * in shipped PHP of a function that opens a network connection (or a listener), wherever it is.
     */
    public function testTheSmtpClientAndTheUpdateCheckAreTheGamesOnlyNetworkConnections(): void
    {
        $network = ['fsockopen', 'pfsockopen', 'stream_socket_client', 'stream_socket_server', 'socket_create', 'socket_create_listen', 'socket_connect',
            'curl_init', 'curl_exec', 'curl_multi_exec', 'ftp_connect', 'ftp_ssl_connect', 'imap_open', 'ldap_connect', 'get_headers', 'dns_get_record',
            'gethostbyname', 'gethostbynamel', 'getmxrr', 'checkdnsrr', 'mail', 'mb_send_mail'];
        $calls = [];
        $files = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator('.', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr((string)$file, 2);
            if (!str_ends_with($path, '.php') || preg_match('#\A(vendor|tests|lab|\.git)/#', $path)) continue;
            $files++;
            $tokens = array_values(array_filter(token_get_all((string)file_get_contents((string)$file)), static fn ($t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
            foreach ($tokens as $i => $token) {
                if (!is_array($token) || !in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) || ($tokens[$i + 1] ?? null) !== '(') continue;
                $name = ltrim(strtolower($token[1]), '\\');
                if (!in_array($name, $network, true)) continue;
                if (is_array($tokens[$i - 1] ?? null) && in_array($tokens[$i - 1][0], [T_FUNCTION, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)) continue;
                $calls[$path . ': ' . $name] = ($calls[$path . ': ' . $name] ?? 0) + 1;
            }
        }
        self::assertGreaterThan(300, $files);
        ksort($calls);
        // The game's one mail() call (MailMessageTest), the SMTP client's one connection and the update check's one
        // connection (only daily maintenance makes it: UpdateCheckTest) and the Game List's one curl request (GameListTest);
        // nothing else.
        self::assertSame(['lib/systemmail.php: mail' => 1, 'src/GameList/HttpListTransport.php: curl_exec' => 1,
            'src/GameList/HttpListTransport.php: curl_init' => 1, 'src/Mail/SmtpClient.php: stream_socket_client' => 1,
            'src/Update/ReleaseClient.php: stream_socket_client' => 1], $calls);
    }

    public function testWithoutSmtpMailIsCalledExactlyAsBefore(): void
    {
        $this->connectAccountMail();
        // With the sender name blank (maintenance task 19), From is the bare address, as it always was; the name beside it
        // is MailSenderNameTest's.
        self::settings(['mailfromname' => '']);
        $send = 'var_export(resurrection_send_email("player@example.org", "Prüfung", "Zeile ü\n.dot line\n", "game@example.org"));'
            . ' echo "|", \Resurrection\Mail\MailTransport::smtp() ? "smtp" : "mail", "|", \Resurrection\Mail\MailTransport::describe();';
        $cases = [
            'no MAIL_TRANSPORT in the file, as in every file before this task' => '',
            'MAIL_TRANSPORT "mail", with SMTP values beside it' => '\Resurrection\Mail\MailTransport::configure(["MAIL_TRANSPORT" => "mail", "SMTP_HOST" => "127.0.0.1", "SMTP_PORT" => 1, "SMTP_SECURITY" => "none"]);',
            'MAIL_TRANSPORT empty' => '\Resurrection\Mail\MailTransport::configure(["MAIL_TRANSPORT" => ""]);',
            'MAIL_TRANSPORT unset, with an SMTP host' => '\Resurrection\Mail\MailTransport::configure(["SMTP_HOST" => "smtp.example.org", "SMTP_SECURITY" => "starttls"]);',
        ];
        $messages = [];
        foreach ($cases as $label => $setup) {
            [$out, $messages] = $this->child($setup . $send);
            self::assertSame('true|mail|PHP mail() (the server\'s own mail program)', $out, $label);
            [$headers, $body] = self::parse((string)end($messages));
            self::assertSame(['To' => 'player@example.org', 'Subject' => '=?UTF-8?B?' . base64_encode('Prüfung') . '?=', 'From' => 'game@example.org', 'MIME-Version' => '1.0',
                'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => '8bit', 'Auto-Submitted' => 'auto-generated'], $headers, $label);
            // mail() adds a line end after the body, as it always did.
            self::assertSame("Zeile ü\n.dot line\n\n", $body, $label);
        }
        // One message per case, byte for byte the same each time.
        self::assertCount(count($cases), $messages);
        self::assertCount(1, array_unique($messages));
    }

    public function testALineBreakInAHeaderValueIsRefusedBeforeAnyConnection(): void
    {
        $this->captureLog();
        [$listener, $port] = self::listener('127.0.0.1');
        MailTransport::configure(['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => $port, 'SMTP_SECURITY' => 'none']);
        $cases = [['player@example.org', "Subject\r\nBcc: other@example.org"], ['player@example.org', "Subject\nBcc: other@example.org"], ['player@example.org', "Subject\r"],
            ['player@example.org', "Subject\0"], ["player@example.org\r\nBcc: other@example.org", 'Subject']];
        foreach ($cases as [$to, $subject]) {
            // The one send function refuses it before any transport, as it did for mail(); the transport refuses it too.
            self::assertFalse(resurrection_send_email($to, $subject, "Body\n", 'game@example.org'));
            self::assertFalse(MailTransport::send('game@example.org', $to, $subject, "Body\n"));
        }
        // The sender name (maintenance task 19): a CR, LF or NUL in it is refused the same way, by both.
        $names = ["Legend\r\nBcc: other@example.org", "Legend\nBcc: other@example.org", "Legend\r", "Legend\0"];
        foreach ($names as $name) {
            self::assertFalse(resurrection_send_email('player@example.org', 'Subject', "Body\n", 'game@example.org', $name));
            self::assertFalse(MailTransport::send('game@example.org', 'player@example.org', 'Subject', "Body\n", $name));
        }
        // An address the client will not put in a command: refused before connecting, too.
        foreach (['player@example.org>', '<player@example.org', 'player @example.org'] as $to) {
            self::assertFalse(MailTransport::send('game@example.org', $to, 'Subject', "Body\n"));
        }
        self::assertNoConnection($listener);
        $this->assertLogged(array_merge(
            array_fill(0, count($cases) + count($names), 'Resurrection: SMTP mail was not sent: the send stage failed (reply none): a line break in an address, the sender name or the subject.'),
            array_fill(0, 3, 'Resurrection: SMTP mail was not sent: the send stage failed (reply none): an address the client will not send.')));
    }

    public function testAPlainConnectionWithALoginOrToAnotherHostIsRefusedBeforeConnecting(): void
    {
        $this->captureLog();
        // 127.0.0.2 is this machine too, but not one of the three a plain connection may go to; a listener there shows
        // that nothing tries.
        [$other, $otherPort] = self::listener('127.0.0.2');
        [$local, $localPort] = self::listener('127.0.0.1');
        $cases = [
            [['SMTP_HOST' => '127.0.0.2', 'SMTP_PORT' => $otherPort, 'SMTP_USER' => 'game', 'SMTP_PASS' => self::PASSWORD], 'a connection without TLS may go only to 127.0.0.1, ::1 or localhost'],
            [['SMTP_HOST' => '127.0.0.2', 'SMTP_PORT' => $otherPort], 'a connection without TLS may go only to 127.0.0.1, ::1 or localhost'],
            [['SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => $localPort, 'SMTP_USER' => 'game', 'SMTP_PASS' => self::PASSWORD], 'a connection without TLS never sends a login'],
            [['SMTP_HOST' => 'localhost', 'SMTP_PORT' => $localPort, 'SMTP_USER' => 'game', 'SMTP_PASS' => self::PASSWORD], 'a connection without TLS never sends a login'],
        ];
        $expected = [];
        foreach ($cases as [$values, $reason]) {
            MailTransport::configure(['MAIL_TRANSPORT' => 'smtp', 'SMTP_SECURITY' => 'none'] + $values);
            self::assertSame('SMTP, but the configuration file\'s mail settings cannot be used: ' . $reason . '. No mail is sent until they are fixed.', MailTransport::describe());
            // Refused, and not handed to mail() instead.
            self::assertFalse(resurrection_send_email('player@example.org', 'Subject', "Body\n", 'game@example.org'));
            $expected[] = 'Resurrection: SMTP mail was not sent: the config stage failed (reply none): ' . $reason . '.';
        }
        self::assertNoConnection($other);
        self::assertNoConnection($local);
        $this->assertLogged($expected);
    }

    public function testAPlainRelayOnThisMachineGetsTheMessageAsItWasBuilt(): void
    {
        $this->captureLog();
        $peer = $this->peer();
        MailTransport::configure(['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => 'localhost', 'SMTP_PORT' => $peer['port'], 'SMTP_SECURITY' => 'none']);
        // True: the relay took it. (PHPUnit's mail() goes to /bin/false, which would answer false.)
        self::assertTrue(resurrection_send_email('player@example.org', 'Prüfung', "Zeile ü\n.dot line\n", 'game@example.org'));
        $seen = $this->finish($peer);
        self::assertSame(['MAIL FROM:<game@example.org>', 'RCPT TO:<player@example.org>', 'DATA', 'QUIT'], array_slice($seen['commands'], 1));
        self::assertMatchesRegularExpression('/\AEHLO \[(127\.0\.0\.1|IPv6:::1)\]\z/', $seen['commands'][0]);
        self::assertStringEndsWith("\r\n\r\nZeile =C3=BC\r\n..dot line\r\n.\r\n", $seen['data']);
        self::assertStringContainsString("\r\nSubject: =?UTF-8?B?" . base64_encode('Prüfung') . "?=\r\n", $seen['data']);
        self::assertSame([], $this->logged());
    }

    public function testAServerThatStallsCannotHoldASendPastItsTime(): void
    {
        $this->captureLog();
        // A greeting one byte every quarter second: each byte comes in time, the line never does.
        $peer = $this->peer(drip: true);
        MailTransport::configure(['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => $peer['port'], 'SMTP_SECURITY' => 'none']);
        $start = microtime(true);
        self::assertFalse(MailTransport::send('game@example.org', 'player@example.org', 'Subject', "Body\n"));
        $took = microtime(true) - $start;
        self::assertGreaterThanOrEqual(SmtpClient::CONNECT_SECONDS - 0.5, $took);
        self::assertLessThan(SmtpClient::CONNECT_SECONDS + 1.5, $took);
        $this->finish($peer);
        // The next send in the same request is not tried: one wait, not one per message.
        $start = microtime(true);
        self::assertFalse(MailTransport::send('game@example.org', 'player@example.org', 'Subject', "Body\n"));
        self::assertLessThan(0.5, microtime(true) - $start);
        $this->assertLogged(['Resurrection: SMTP mail was not sent: the connect stage failed (reply none): no greeting in time.',
            'Resurrection: SMTP mail was not sent: the connect stage failed (reply none): not tried, because an earlier send in this request failed there.']);
    }

    public function testTheSendsOfOneRequestShareItsTime(): void
    {
        $this->captureLog();
        // A relay that takes half a second for each reply and refuses the recipient: a send that fails at the send stage
        // does not stop the next one, but the request's time does. (The tests give 2.8 seconds; a web request has 30.)
        $peer = $this->peer(0.5, 550);
        MailTransport::configure(['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => $peer['port'], 'SMTP_SECURITY' => 'none'], 2.8);
        $start = microtime(true);
        self::assertFalse(MailTransport::send('game@example.org', 'player@example.org', 'Subject', "Body\n"));
        self::assertGreaterThanOrEqual(1.9, microtime(true) - $start);
        self::assertSame(['MAIL FROM:<game@example.org>', 'RCPT TO:<player@example.org>'], array_slice($this->finish($peer)['commands'], 1));
        $start = microtime(true);
        self::assertFalse(MailTransport::send('game@example.org', 'player@example.org', 'Subject', "Body\n"));
        self::assertLessThan(0.5, microtime(true) - $start);
        // The file read again (the next request): its time starts over, and so does the stop after a failure.
        MailTransport::configure(['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => self::closedPort(), 'SMTP_SECURITY' => 'none'], 2.8);
        self::assertFalse(MailTransport::send('game@example.org', 'player@example.org', 'Subject', "Body\n"));
        $this->assertLogged(['Resurrection: SMTP mail was not sent: the send stage failed (reply 550): the server refused.',
            'Resurrection: SMTP mail was not sent: the connect stage failed (reply none): not tried, because this request has no time left for mail.',
            'Resurrection: SMTP mail was not sent: the connect stage failed (reply none): the connection was refused or the host was not found.']);
    }

    // Helpers ------------------------------------------------------------------------------------------------------

    /** The lines written to the PHP error log in this test, without their time. @return list<string> */
    private function logged(): array
    {
        $lines = file($this->log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        return array_values(array_map(static fn (string $line): string => (string)preg_replace('/\A\[[^\]]+\] /', '', $line), $lines));
    }

    /** @param list<string> $expected */
    private function assertLogged(array $expected): void
    {
        $lines = $this->logged();
        self::assertSame($expected, $lines);
        foreach ($lines as $line) {
            self::assertMatchesRegularExpression(self::LINE, $line);
            self::assertStringNotContainsString(self::PASSWORD, $line);
        }
    }

    /** A port on 127.0.0.1 that nothing listens on. */
    private static function closedPort(): int
    {
        [$server, $port] = self::listener('127.0.0.1');
        fclose($server);
        return $port;
    }

    /** @return array{0: resource, 1: int} a listening socket that never accepts, and its port */
    private static function listener(string $address): array
    {
        $server = stream_socket_server('tcp://' . $address . ':0', $code, $text);
        self::assertIsResource($server, $text);
        return [$server, (int)substr((string)strrchr((string)stream_socket_get_name($server, false), ':'), 1)];
    }

    /** @param resource $listener */
    private static function assertNoConnection($listener): void
    {
        $read = [$listener];
        $write = $except = null;
        self::assertSame(0, stream_select($read, $write, $except, 0, 200000), 'a connection arrived');
        fclose($listener);
    }

    /**
     * A plain SMTP peer on 127.0.0.1 for one connection, in a child PHP: it waits $delay seconds before each reply and
     * answers RCPT with $rcpt; with $drip it only sends a greeting, a byte every quarter second, until the client goes.
     * @return array{port: int, process: resource, pipes: array<int, resource>}
     */
    private function peer(float $delay = 0.0, int $rcpt = 250, bool $drip = false): array
    {
        // Any PHP message the peer does not silence with @ ends it with an error on stderr that names it, so the port line
        // and the JSON on stdout are only the peer's (maintenance task 22f; with -n, PHP's own default prints a message
        // on stdout, where the port would be read as 0).
        $code = <<<'PHP'
            set_error_handler(static function (int $s, string $m, string $f, int $l): bool {
                if ((error_reporting() & $s) === 0) return false;
                throw new ErrorException($m, 0, $s, $f, $l);
            });
            [$delay, $rcpt, $drip] = json_decode($argv[1], true);
            $server = stream_socket_server('tcp://127.0.0.1:0');
            echo substr((string)strrchr((string)stream_socket_get_name($server, false), ':'), 1), "\n";
            $seen = ['commands' => [], 'data' => ''];
            $conn = @stream_socket_accept($server, 30);
            if ($conn !== false && $drip) {
                foreach (str_split('220 ' . str_repeat('.', 400) . "\r\n") as $byte) { if (@fwrite($conn, $byte) === false) break; usleep(250000); }
            } elseif ($conn !== false) {
                $reply = static function (string $line) use ($conn, $delay): void { usleep((int)($delay * 1000000)); @fwrite($conn, $line . "\r\n"); };
                $reply('220 peer ready');
                while (($line = fgets($conn, 4096)) !== false) {
                    $command = rtrim($line, "\r\n");
                    $seen['commands'][] = $command;
                    $verb = strtoupper((string)strtok($command, ' :'));
                    if ($verb === 'EHLO' || $verb === 'MAIL') $reply('250 ok');
                    elseif ($verb === 'RCPT') $reply($rcpt . ($rcpt === 250 ? ' ok' : ' no such user here'));
                    elseif ($verb === 'DATA') {
                        $reply('354 go ahead');
                        while (($part = fgets($conn, 65536)) !== false) { $seen['data'] .= $part; if ($part === ".\r\n") break; }
                        $reply('250 queued');
                    } elseif ($verb === 'QUIT') { $reply('221 bye'); break; }
                    else $reply('502 not here');
                }
            }
            echo json_encode($seen);
            PHP;
        $process = proc_open([PHP_BINARY, '-n', '-d', 'display_errors=stderr', '-r', $code, json_encode([$delay, $rcpt, $drip])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $this->peers[] = [$process, $pipes];
        $port = (int)fgets($pipes[1]);
        if ($port <= 0) self::fail('The peer did not start: ' . stream_get_contents($pipes[2]));
        return ['port' => $port, 'process' => $process, 'pipes' => $pipes];
    }

    /**
     * What the peer saw, once its connection is over.
     * @param array{port: int, process: resource, pipes: array<int, resource>} $peer
     * @return array{commands: list<string>, data: string}
     */
    private function finish(array $peer): array
    {
        $out = (string)stream_get_contents($peer['pipes'][1]);
        $seen = json_decode($out, true);
        if (!is_array($seen)) self::fail('The peer answered: ' . $out . stream_get_contents($peer['pipes'][2]));
        return $seen;
    }
}
