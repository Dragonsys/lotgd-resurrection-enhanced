<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Update\ReleaseClient;
use Resurrection\Update\ReleaseSource;
use Resurrection\Update\UpdateCheckFailure;
use Resurrection\Version;

/**
 * The update check (maintenance task 7; src/Update/, lib/update_check.php): versions compared by their numbers and kind,
 * the endpoint the configuration file may name (HTTPS only, GitHub's form), the answer read as untrusted (status, type,
 * framing, size, strict JSON, the tag and the release page), the decision to tell staff, a check at most once a day, a
 * peer that stalls, and the one place that connects: daily maintenance, never a page.
 *
 * Nothing here leaves the machine: the peers listen on 127.0.0.1, and every check against GitHub's own endpoint is only
 * built, never sent. The web tests, through a local HTTPS server and the staff's own pages, are
 * tests/tooling/test_update_check_http.py.
 */
final class UpdateCheckTest extends TestCase
{
    private const string PAGE = 'https://github.com/Dragonsys/lotgd-resurrection-enhanced/releases/tag/';
    private const string LOCAL = 'https://localhost:4443/repos/Dragonsys/lotgd-resurrection-enhanced/releases/latest';

    /** @var array<string, mixed>|null the settings global, put back after each test */
    private mixed $savedSettings = null;

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/constants.php';
        require_once 'lib/settings.php';
        require_once 'lib/output.php';
        require_once 'lib/source_link.php';
        require_once 'lib/update_check.php';
    }

    protected function setUp(): void
    {
        $this->savedSettings = $GLOBALS['settings'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = $this->savedSettings;
        ReleaseSource::configure([]);
        parent::tearDown();
    }

    public function testVersionsCompareByTheirNumbersThenTheirKind(): void
    {
        // The brief's four, then the rest of the order docs/VERSIONING.md gives.
        self::assertLessThan(0, Version::compare('1.1.0-dev', '1.1.0'));
        self::assertLessThan(0, Version::compare('1.0.0', '1.1.0-dev'));
        self::assertLessThan(0, Version::compare('1.1.0-rc.1', '1.1.0'));
        self::assertGreaterThan(0, Version::compare('1.10.0', '1.9.0'));
        $order = ['0.9.9', '1.0.0-dev', '1.0.0-rc.1', '1.0.0-rc.2', '1.0.0-rc.10', '1.0.0', '1.0.1', '1.1.0-dev', '1.1.0-rc.1', '1.1.0', '1.9.0', '1.10.0', '2.0.0', '10.0.0'];
        foreach ($order as $i => $older) {
            self::assertSame(0, Version::compare($older, $older));
            foreach (array_slice($order, $i + 1) as $newer) {
                self::assertLessThan(0, Version::compare($older, $newer), "$older < $newer");
                self::assertGreaterThan(0, Version::compare($newer, $older), "$newer > $older");
            }
        }
        self::assertTrue(Version::isRelease('1.0.0'));
        self::assertFalse(Version::isRelease('1.1.0-dev'));
        self::assertFalse(Version::isRelease('1.0.0-rc.5'));
        self::assertNotNull(Version::parse(Version::CURRENT));
        foreach (['v1.0.0', '1.0', '1.0.0.0', '01.0.0', '1.00.0', '1.0.0-beta', '1.0.0-rc.0', '1.0.0-rc', '1.0.0-DEV', ' 1.0.0', '1.0.0 ', '1.0.0+build', '1234567890.0.0', ''] as $bad) {
            self::assertNull(Version::parse($bad), $bad);
            self::assertFalse(Version::isRelease($bad), $bad);
            try { Version::compare($bad, '1.0.0'); self::fail('Compared ' . $bad); } catch (\InvalidArgumentException) { self::addToAssertionCount(1); }
        }
    }

    public function testTheEndpointIsGithubUnlessTheConfigurationFileNamesAnotherHttpsOne(): void
    {
        $default = ReleaseSource::fromValues([]);
        self::assertSame(['api.github.com', 443, 'Dragonsys', 'lotgd-resurrection-enhanced', ''], [$default->host, $default->port, $default->owner, $default->repository, $default->caFile]);
        self::assertSame('https://api.github.com/repos/Dragonsys/lotgd-resurrection-enhanced/releases/latest', $default->url());
        self::assertSame(ReleaseSource::DEFAULT_URL, $default->url());
        self::assertSame('api.github.com', $default->hostHeader());
        self::assertSame(self::PAGE . 'v1.2.3', $default->releasePage('v1.2.3'));
        self::assertSame('https://github.com/Dragonsys/lotgd-resurrection-enhanced', $default->repositoryUrl());
        self::assertEquals($default, ReleaseSource::fromValues(['UPDATE_CHECK_URL' => '', 'UPDATE_CHECK_CAFILE' => '']));
        ReleaseSource::configure([]);
        self::assertFalse(ReleaseSource::configured());
        self::assertEquals($default, ReleaseSource::current());
        // A fork, and the tests' own server with its CA.
        $fork = ReleaseSource::fromValues(['UPDATE_CHECK_URL' => 'https://api.github.com/repos/some-host/resurrection.fork/releases/latest']);
        self::assertSame('https://github.com/some-host/resurrection.fork/releases/tag/v2.0.0', $fork->releasePage('v2.0.0'));
        $ca = (string)tempnam(sys_get_temp_dir(), 'resurrection-update-ca-');
        try {
            ReleaseSource::configure(['UPDATE_CHECK_URL' => self::LOCAL, 'UPDATE_CHECK_CAFILE' => $ca, 'OTHER' => 'ignored']);
            self::assertTrue(ReleaseSource::configured());
            $local = ReleaseSource::current();
            self::assertSame(['localhost', 4443, $ca, 'localhost:4443'], [$local->host, $local->port, $local->caFile, $local->hostHeader()]);
            self::assertSame(self::LOCAL, $local->url());
            self::assertSame('[::1]:8443', ReleaseSource::fromValues(['UPDATE_CHECK_URL' => 'https://[::1]:8443/repos/a/b/releases/latest'])->hostHeader());
            // Every other shape is refused before anything connects, with a fixed reason and never the value.
            $refused = [
                'http://api.github.com/repos/Dragonsys/lotgd-resurrection-enhanced/releases/latest',
                'HTTPS://api.github.com/repos/Dragonsys/lotgd-resurrection-enhanced/releases/latest',
                'https://user:secret@api.github.com/repos/a/b/releases/latest',
                'https://api.github.com/repos/a/b/releases/latest?x=1',
                'https://api.github.com/repos/a/b/releases/latest#x',
                'https://api.github.com/repos/a/b/releases',
                'https://api.github.com/repos/a/b/releases/tags/v1.0.0',
                'https://api.github.com/repos/a/../releases/latest',
                'https://api.github.com/repos/-a/b/releases/latest',
                'https://api.github.com:0/repos/a/b/releases/latest',
                'https://api.github.com:70000/repos/a/b/releases/latest',
                'https://-bad-.example/repos/a/b/releases/latest',
                'https://[not-ip]/repos/a/b/releases/latest',
                "https://api.github.com/repos/a/b/releases/latest\n",
                'https://api.github.com/repos/a/b/releases/latest/',
                'ftp://api.github.com/repos/a/b/releases/latest',
                '/repos/a/b/releases/latest',
                ['https://api.github.com/repos/a/b/releases/latest'],
                443,
            ];
            foreach ($refused as $url) {
                try {
                    ReleaseSource::fromValues(['UPDATE_CHECK_URL' => $url]);
                    self::fail('Accepted ' . var_export($url, true));
                } catch (\InvalidArgumentException $refusal) {
                    self::assertMatchesRegularExpression('/\AUPDATE_CHECK_URL must (be https:\/\/HOST\/repos\/OWNER\/REPO\/releases\/latest, with no user, query or fragment|name a host name or an IP address|name a port from 1 to 65535)\z/', $refusal->getMessage());
                }
            }
            foreach (['relative/ca.pem', $ca . '.missing', sys_get_temp_dir(), ['x'], 1] as $file) {
                try {
                    ReleaseSource::fromValues(['UPDATE_CHECK_CAFILE' => $file]);
                    self::fail('Accepted ' . var_export($file, true));
                } catch (\InvalidArgumentException $refusal) {
                    self::assertSame('UPDATE_CHECK_CAFILE must be an absolute path to a readable file', $refusal->getMessage());
                }
            }
        } finally {
            unlink($ca);
        }
    }

    public function testTheAnswerMustBeAStrictlyFramedJsonReleaseOfThisProject(): void
    {
        $source = ReleaseSource::fromValues([]);
        $release = static fn (array $fields): string => json_encode($fields + ['tag_name' => 'v9.9.9', 'html_url' => self::PAGE . 'v9.9.9', 'draft' => false, 'prerelease' => false], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $answer = static fn (string $body, string $head = "HTTP/1.1 200 OK\r\nContent-Type: application/json; charset=utf-8\r\n"): string
            => $head . 'Content-Length: ' . strlen($body) . "\r\n\r\n" . $body;
        $markup = '<script>alert("x")</script><img src=x onerror=alert(1)>';
        $good = $release(['name' => $markup, 'body' => $markup, 'author' => ['login' => $markup, 'html_url' => 'https://evil.example/'], 'assets' => [['browser_download_url' => 'https://evil.example/x.zip']]]);
        // Only the version and the canonical release page come out; nothing else in the answer is read.
        self::assertSame(['version' => '9.9.9', 'url' => self::PAGE . 'v9.9.9'], ReleaseClient::release($source, ReleaseClient::body($answer($good))));
        self::assertSame(['version' => '0.0.0', 'url' => self::PAGE . 'v0.0.0'], ReleaseClient::release($source, $release(['tag_name' => 'v0.0.0', 'html_url' => self::PAGE . 'v0.0.0'])));
        // GitHub's names are not case-sensitive, so the page may name them in another case; the stored page is canonical.
        self::assertSame(self::PAGE . 'v9.9.9', ReleaseClient::release($source, $release(['html_url' => 'https://github.com/DRAGONSYS/LotGD-Resurrection-Enhanced/releases/tag/v9.9.9']))['url']);
        // Chunked, with an extension, and to the end of the connection with neither header.
        $chunked = "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nTransfer-Encoding: chunked\r\n\r\n" . dechex(10) . ";x=y\r\n" . substr($good, 0, 10) . "\r\n" . dechex(strlen($good) - 10) . "\r\n" . substr($good, 10) . "\r\n0\r\n\r\n";
        self::assertSame($good, ReleaseClient::body($chunked));
        self::assertSame($good, ReleaseClient::body("HTTP/1.0 200 OK\r\ncontent-type: application/vnd.github+json\r\n\r\n" . $good));
        self::assertSame(str_repeat('a', ReleaseClient::BODY_BYTES), ReleaseClient::body($answer(str_repeat('a', ReleaseClient::BODY_BYTES))));
        $failures = [
            // The answer, at the response stage.
            ['response', 'the response is not HTTP', ''],
            ['response', 'the response is not HTTP', "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n" . $good],
            ['response', 'the response is not HTTP', "HTTP/2 200\r\nContent-Type: application/json\r\n\r\n" . $good],
            ['response', 'the response is not HTTP', "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nbroken header\r\n\r\n" . $good],
            ['response', 'the response is not HTTP', $answer($good, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: 1\r\n")],
            ['response', 'the response is not HTTP', "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nTransfer-Encoding: gzip, chunked\r\n\r\n0\r\n\r\n"],
            ['response', 'the response is not HTTP', "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: -1\r\n\r\n"],
            ['response', 'the server answered HTTP 404, not 200', $answer('{"message":"Not Found"}', "HTTP/1.1 404 Not Found\r\nContent-Type: application/json\r\n")],
            ['response', 'the server answered HTTP 301, not 200', "HTTP/1.1 301 Moved Permanently\r\nLocation: https://evil.example/\r\n\r\n"],
            ['response', 'the response is not JSON', $answer($good, "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\n")],
            ['response', 'the response is not JSON', $answer($good, "HTTP/1.1 200 OK\r\n")],
            ['response', 'the response is not JSON', $answer($good, "HTTP/1.1 200 OK\r\nContent-Type: application/json; charset=latin1\r\n")],
            ['response', 'the response is encoded', $answer($good, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Encoding: gzip\r\n")],
            ['response', 'the response was cut short', substr($answer($good), 0, -5)],
            ['response', 'the response was cut short', substr($chunked, 0, -7)],
            ['response', 'the response was cut short', $chunked . 'extra'],
            ['response', 'the response is larger than 64 KB', $answer(str_repeat('a', ReleaseClient::BODY_BYTES + 1))],
            ['response', 'the response is larger than 64 KB', "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: 99999999\r\n\r\n{}"],
            ['response', 'the response is larger than 64 KB', "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n" . str_repeat(' ', ReleaseClient::BODY_BYTES + 1)],
            ['response', 'the response is larger than 64 KB', "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nTransfer-Encoding: chunked\r\n\r\n" . str_repeat("8000\r\n" . str_repeat(' ', 0x8000) . "\r\n", 3) . "0\r\n\r\n"],
            ['response', 'the response headers are too long', "HTTP/1.1 200 OK\r\nX-Long: " . str_repeat('a', ReleaseClient::HEAD_BYTES) . "\r\n\r\n{}"],
        ];
        foreach ($failures as [$stage, $reason, $raw]) {
            try {
                ReleaseClient::body($raw);
                self::fail('Read ' . substr($raw, 0, 120));
            } catch (UpdateCheckFailure $failure) {
                self::assertSame([$stage, $reason], [$failure->stage, $failure->reason], substr($raw, 0, 120));
            }
        }
        $bodies = [
            // The JSON, at the response stage.
            ['response', 'the response is not valid JSON', ''],
            ['response', 'the response is not valid JSON', '{"tag_name": "v9.9.9",'],
            ['response', 'the response is not valid JSON', "{'tag_name': 'v9.9.9'}"],
            ['response', 'the response is not valid JSON', '{"tag_name": "v9.9.9", "html_url": "' . self::PAGE . 'v9.9.9",}'],
            ['response', 'the response is not valid JSON', "{\"tag_name\": \"v9.9.9\xff\"}"],
            ['response', 'the response is not valid JSON', str_repeat('[', 40) . str_repeat(']', 40)],
            ['response', 'the response is not a release', '[]'],
            ['response', 'the response is not a release', '"v9.9.9"'],
            ['response', 'the response is not a release', '{"html_url": "' . self::PAGE . 'v9.9.9"}'],
            ['response', 'the response is not a release', $release(['tag_name' => ['v9.9.9']])],
            ['response', 'the response is not a release', $release(['html_url' => null])],
            // The release it names, at the version stage.
            ['version', 'the release\'s tag is not vMAJOR.MINOR.PATCH', $release(['tag_name' => 'v1.2.3<script>alert(1)</script>', 'html_url' => self::PAGE . 'v1.2.3<script>alert(1)</script>'])],
            ['version', 'the release\'s tag is not vMAJOR.MINOR.PATCH', $release(['tag_name' => 'v9.9.9-rc.1', 'html_url' => self::PAGE . 'v9.9.9-rc.1'])],
            ['version', 'the release\'s tag is not vMAJOR.MINOR.PATCH', $release(['tag_name' => '9.9.9', 'html_url' => self::PAGE . '9.9.9'])],
            ['version', 'the release\'s tag is not vMAJOR.MINOR.PATCH', $release(['tag_name' => 'v09.9.9', 'html_url' => self::PAGE . 'v09.9.9'])],
            ['version', 'the release\'s tag is not vMAJOR.MINOR.PATCH', $release(['tag_name' => "v9.9.9\n", 'html_url' => self::PAGE . "v9.9.9\n"])],
            ['version', 'the release\'s tag is not vMAJOR.MINOR.PATCH', $release(['tag_name' => 'historical-source-1.1.2', 'html_url' => self::PAGE . 'historical-source-1.1.2'])],
            ['version', 'the release page is not on this project\'s GitHub releases', $release(['html_url' => 'https://evil.example/Dragonsys/lotgd-resurrection-enhanced/releases/tag/v9.9.9'])],
            ['version', 'the release page is not on this project\'s GitHub releases', $release(['html_url' => 'http://github.com/Dragonsys/lotgd-resurrection-enhanced/releases/tag/v9.9.9'])],
            ['version', 'the release page is not on this project\'s GitHub releases', $release(['html_url' => 'https://github.com/someone-else/legend-of-the-green-dragon-resurrection/releases/tag/v9.9.9'])],
            ['version', 'the release page is not on this project\'s GitHub releases', $release(['html_url' => self::PAGE . 'v9.9.8'])],
            ['version', 'the release page is not on this project\'s GitHub releases', $release(['html_url' => self::PAGE . 'v9.9.9?x=1'])],
            ['version', 'the release page is not on this project\'s GitHub releases', $release(['html_url' => self::PAGE . 'V9.9.9'])],
            ['version', 'the release page is not on this project\'s GitHub releases', $release(['html_url' => 'javascript:alert(1)//' . self::PAGE . 'v9.9.9'])],
            ['version', 'the release is a draft or a pre-release', $release(['prerelease' => true])],
            ['version', 'the release is a draft or a pre-release', $release(['draft' => true])],
            ['version', 'the release is a draft or a pre-release', $release(['draft' => 'false'])],
        ];
        foreach ($bodies as [$stage, $reason, $body]) {
            try {
                ReleaseClient::release($source, $body);
                self::fail('Read ' . substr($body, 0, 160));
            } catch (UpdateCheckFailure $failure) {
                self::assertSame([$stage, $reason], [$failure->stage, $failure->reason], substr($body, 0, 160));
                self::assertStringNotContainsString('<', $failure->line());
                self::assertMatchesRegularExpression('/\AResurrection: the update check failed at the (response|version) stage: [a-z][^\r\n<>]*\.\z/', $failure->line());
            }
        }
        // A fork's answer must name the fork's own release pages, never this project's or another's.
        $fork = ReleaseSource::fromValues(['UPDATE_CHECK_URL' => 'https://api.github.com/repos/some-host/fork/releases/latest']);
        self::assertSame('https://github.com/some-host/fork/releases/tag/v9.9.9', ReleaseClient::release($fork, $release(['html_url' => 'https://github.com/some-host/fork/releases/tag/v9.9.9']))['url']);
        try { ReleaseClient::release($fork, $good); self::fail('A fork accepted this project\'s page'); }
        catch (UpdateCheckFailure $failure) { self::assertSame('version', $failure->stage); }
        // What the request names: Resurrection and its version, and nothing else about the install.
        self::assertSame('Resurrection/' . Version::CURRENT, ReleaseClient::userAgent());
    }

    public function testStaffAreToldOnlyOfANewerReleaseAndOnlyWhileTheCheckIsOn(): void
    {
        $stored = static fn (string $latest, string $result = 'ok', ?string $url = null): string => json_encode(['time' => '2026-12-01 12:00:00', 'result' => $result,
            'stage' => $result === 'ok' ? null : 'tls', 'reason' => $result === 'ok' ? null : 'the certificate is not trusted', 'latest' => $latest, 'url' => $url ?? self::PAGE . 'v' . $latest], JSON_THROW_ON_ERROR);
        $GLOBALS['settings'] = ['update_check' => '1', 'update_check_last' => $stored('1.1.0')];
        // Newer than the running version: told. The same, older, or a running test build of it: as each compares.
        self::assertSame(['version' => '1.1.0', 'url' => self::PAGE . 'v1.1.0'], resurrection_update_check_newer('1.1.0-dev'));
        self::assertSame(['version' => '1.1.0', 'url' => self::PAGE . 'v1.1.0'], resurrection_update_check_newer('1.1.0-rc.3'));
        self::assertSame(['version' => '1.1.0', 'url' => self::PAGE . 'v1.1.0'], resurrection_update_check_newer('1.0.0'));
        self::assertNull(resurrection_update_check_newer('1.1.0'));
        self::assertNull(resurrection_update_check_newer('1.1.1-dev'));
        self::assertNull(resurrection_update_check_newer('2.0.0'));
        // A failed check keeps the newest release the last good one saw.
        $GLOBALS['settings']['update_check_last'] = $stored('1.2.0', 'failed');
        self::assertSame(['version' => '1.2.0', 'url' => self::PAGE . 'v1.2.0'], resurrection_update_check_newer('1.1.0'));
        // Off: nothing, whatever is stored; and the notice says the check is off.
        $GLOBALS['settings']['update_check'] = '0';
        self::assertNull(resurrection_update_check_newer('1.1.0'));
        self::assertStringContainsString('The update check is off', resurrection_update_notice_html());
        // A stored record that is not one a check writes is not believed: no notice from it.
        $GLOBALS['settings']['update_check'] = '1';
        foreach ([$stored('9.9.9', 'ok', 'https://evil.example/releases/tag/v9.9.9'), $stored('9.9.9', 'ok', self::PAGE . 'v9.9.8'), $stored('9.9.9<b>'),
                     $stored('9.9.9-rc.1'), $stored('9.9.9', 'ok', self::PAGE . 'v9.9.9"><script>'), '{"time":"2026-12-01 12:00:00","result":"ok"}', 'not json',
                     '{"time":"<b>","result":"ok","latest":"9.9.9","url":"' . self::PAGE . 'v9.9.9"}',
                     '{"time":"2026-12-01 12:00:00","result":"failed","stage":"tls","reason":"<script>","latest":"9.9.9","url":"' . self::PAGE . 'v9.9.9"}'] as $record) {
            $GLOBALS['settings']['update_check_last'] = $record;
            self::assertNull(resurrection_update_check_newer('1.0.0'), $record);
            self::assertSame('', resurrection_update_notice_html(), $record);
        }
        // No record at all: nothing to tell, and the check is on (the default) with or without the row.
        $GLOBALS['settings'] = ['update_check' => '1'];
        self::assertNull(resurrection_update_check_last());
        self::assertTrue(resurrection_update_check_enabled());
        $GLOBALS['settings'] = [];
        self::assertTrue(resurrection_update_check_enabled());
    }

    /**
     * Every fixed reason the check can store (each text src/Update/ hands a failure, the configuration file's refusals
     * among them) reads back as stored, and Game Settings shows it with its stage. Nothing else in a record is believed.
     */
    public function testEveryFailureReasonTheCheckCanStoreIsShownWithItsStage(): void
    {
        $reasons = [];
        foreach (['src/Update/ReleaseClient.php', 'src/Update/ReleaseSource.php'] as $file) {
            foreach (token_get_all((string)file_get_contents($file)) as $token) {
                if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING || $token[1][0] !== "'") continue;
                $value = strtr(substr($token[1], 1, -1), ['\\\\' => '\\', "\\'" => "'"]);
                if (preg_match('/\A(?:the |no |UPDATE_CHECK_|PHP\'s )/', $value) === 1 && !str_ends_with($value, ' ')) $reasons[] = $value;
            }
        }
        // The one reason built from a value: the status code, three digits.
        $reasons[] = 'the server answered HTTP 404, not 200';
        $reasons = array_values(array_unique($reasons));
        self::assertGreaterThanOrEqual(28, count($reasons));
        foreach (['the TLS handshake did not finish in time', 'the certificate is not trusted', 'the certificate does not name the host', 'no connection in time',
                     'the connection was refused or the host was not found', 'UPDATE_CHECK_URL must name a port from 1 to 65535', 'PHP\'s openssl extension is not loaded, so HTTPS is not available'] as $known) {
            self::assertContains($known, $reasons);
        }
        $labels = ['config' => 'configuration', 'connect' => 'connect', 'tls' => 'TLS', 'response' => 'response', 'version' => 'version'];
        foreach ($reasons as $reason) {
            foreach (UpdateCheckFailure::STAGES as $stage) {
                $GLOBALS['settings'] = ['update_check' => '1', 'update_check_last' => json_encode(['time' => '2026-12-01 12:00:00', 'result' => 'failed',
                    'stage' => $stage, 'reason' => $reason, 'latest' => null, 'url' => null], JSON_THROW_ON_ERROR)];
                self::assertSame(['time' => '2026-12-01 12:00:00', 'result' => 'failed', 'stage' => $stage, 'reason' => $reason, 'latest' => null, 'url' => null],
                    resurrection_update_check_last(), $reason);
                $saved = $GLOBALS['output'] ?? null;
                $GLOBALS['output'] = '';
                try {
                    resurrection_update_status_render();
                    $html = (string)$GLOBALS['output'];
                } finally {
                    $GLOBALS['output'] = $saved;
                }
                self::assertStringContainsString('<dt>Last check</dt><dd>2026-12-01 12:00:00 UTC: failed at the ' . $labels[$stage] . ' stage: '
                    . htmlspecialchars($reason, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '.</dd>', $html, $reason);
            }
        }
    }

    public function testTheNoticeNamesBothVersionsAndLinksTheReleaseAndTheUpgradeSteps(): void
    {
        $GLOBALS['settings'] = ['update_check' => '1', 'update_check_last' => json_encode(['time' => '2026-12-01 12:00:00', 'result' => 'ok',
            'stage' => null, 'reason' => null, 'latest' => '9.9.9', 'url' => self::PAGE . 'v9.9.9'], JSON_THROW_ON_ERROR)];
        $html = resurrection_update_notice_html();
        self::assertSame('<div class="rz-update-notice" role="status"><p><strong>LoGD: Enhanced 9.9.9 is available.</strong> This server runs ' . Version::CURRENT
            . '.</p><p><a href="' . self::PAGE . 'v9.9.9">Release notes for 9.9.9</a> · <a href="https://github.com/Dragonsys/lotgd-resurrection-enhanced/blob/v9.9.9/docs/HOST-GUIDE.md#9-upgrade">'
            . 'How to upgrade (the host guide, section 9, at 9.9.9)</a></p></div>', $html);
        // The host guide at that release's tag, through lib/source_link.php; a fork's own repository for a fork.
        self::assertSame('https://github.com/some-host/fork/blob/v2.0.0/docs/HOST-GUIDE.md#9-upgrade',
            resurrection_doc_url('docs/HOST-GUIDE.md', '9-upgrade', '2.0.0', 'https://github.com/some-host/fork'));
        foreach ([['2.0.0-rc.1', RESURRECTION_SOURCE_URL], ['2.0.0-dev', RESURRECTION_SOURCE_URL], ['v2.0.0', RESURRECTION_SOURCE_URL],
                     ['2.0.0', 'https://evil.example/a/b'], ['2.0.0', 'https://github.com/a/b/'], ['2.0.0', 'https://github.com/a/..'], ['2.0.0', 'https://github.com/a"/b']] as [$version, $repository]) {
            try { resurrection_doc_url('docs/HOST-GUIDE.md', '9-upgrade', $version, $repository); self::fail("Linked $version at $repository"); }
            catch (\InvalidArgumentException) { self::addToAssertionCount(1); }
        }
        // The staff who see it: SU_EDIT_CONFIG or a megauser; never a player or other staff.
        $saved = $GLOBALS['session'] ?? null;
        try {
            foreach ([[SU_EDIT_CONFIG, true], [SU_MEGAUSER, true], [SU_EDIT_CONFIG | SU_EDIT_COMMENTS, true], [0, false], [SU_EDIT_COMMENTS | SU_EDIT_PETITIONS | SU_EDIT_USERS, false]] as [$flags, $sees]) {
                $GLOBALS['session'] = ['user' => ['superuser' => $flags]];
                self::assertSame($sees, resurrection_update_check_viewer(), (string)$flags);
            }
        } finally {
            $GLOBALS['session'] = $saved;
        }
    }

    public function testACheckIsDueAtMostOnceADay(): void
    {
        $now = (int)strtotime('2026-12-01 12:00:00 UTC');
        $at = static fn (string $time): array => ['time' => $time];
        self::assertTrue(resurrection_update_check_due(null, $now));
        self::assertFalse(resurrection_update_check_due($at('2026-12-01 12:00:00'), $now));
        self::assertFalse(resurrection_update_check_due($at('2026-11-30 12:00:01'), $now));
        self::assertTrue(resurrection_update_check_due($at('2026-11-30 12:00:00'), $now));
        self::assertTrue(resurrection_update_check_due($at('2026-11-01 00:00:00'), $now));
        // A clock put back: a stamp within a day ahead waits; a day or more ahead is due, so a wrong clock cannot stop it.
        self::assertFalse(resurrection_update_check_due($at('2026-12-02 11:59:59'), $now));
        self::assertTrue(resurrection_update_check_due($at('2026-12-02 12:00:00'), $now));
        self::assertSame(86400, RESURRECTION_UPDATE_CHECK_INTERVAL);
    }

    public function testAPeerThatStallsOrRefusesCannotHoldTheCheckPastItsTime(): void
    {
        // A listener that never accepts and never speaks: the connection completes (the system's backlog), the TLS
        // handshake never does. The check gives up at its deadline (2 seconds here; daily maintenance gives 10).
        $server = stream_socket_server('tcp://127.0.0.1:0', $code, $message);
        self::assertIsResource($server);
        $port = (int)substr((string)strrchr((string)stream_socket_get_name($server, false), ':'), 1);
        try {
            $source = ReleaseSource::fromValues(['UPDATE_CHECK_URL' => 'https://127.0.0.1:' . $port . '/repos/Dragonsys/lotgd-resurrection-enhanced/releases/latest']);
            $start = microtime(true);
            try {
                ReleaseClient::latest($source, $start + 2.0);
                self::fail('A silent peer answered.');
            } catch (UpdateCheckFailure $failure) {
                self::assertSame(['tls', 'the TLS handshake did not finish in time', true], [$failure->stage, $failure->reason, $failure->timedOut]);
            }
            $took = microtime(true) - $start;
            self::assertGreaterThanOrEqual(1.9, $took);
            self::assertLessThan(3.0, $took);
            self::assertSame(ReleaseClient::TOTAL_SECONDS, 10.0);
        } finally {
            fclose($server);
        }
        // Nothing listens there now: refused at once, at the connect stage.
        $start = microtime(true);
        try {
            ReleaseClient::latest(ReleaseSource::fromValues(['UPDATE_CHECK_URL' => 'https://127.0.0.1:' . $port . '/repos/a/b/releases/latest']), $start + 2.0);
            self::fail('A closed port answered.');
        } catch (UpdateCheckFailure $failure) {
            self::assertSame(['connect', 'the connection was refused or the host was not found'], [$failure->stage, $failure->reason]);
        }
        self::assertLessThan(1.5, microtime(true) - $start);
    }

    /**
     * The check runs only from daily maintenance: in shipped PHP, the only call of the client is the check's own, the
     * only call of the check is resurrection_update_check_maintenance()'s, and only lib/maintenance.php calls that.
     * No page, the Grotto and Game Settings among them, can make a connection: they only read what a check stored.
     */
    public function testOnlyDailyMaintenanceChecks(): void
    {
        $calls = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator('.', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr((string)$file, 2);
            if (!str_ends_with($path, '.php') || preg_match('#\A(vendor|tests|lab|\.git)/#', $path)) continue;
            $tokens = array_values(array_filter(token_get_all((string)file_get_contents((string)$file)), static fn ($t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
            foreach ($tokens as $i => $token) {
                if (!is_array($token) || ($tokens[$i + 1] ?? null) !== '(') continue;
                $name = strtolower(ltrim($token[1], '\\'));
                $previous = $tokens[$i - 1] ?? null;
                if (is_array($previous) && $previous[0] === T_FUNCTION) continue;
                if (in_array($name, ['latest', 'fetch'], true) && is_array($previous) && $previous[0] === T_DOUBLE_COLON && is_array($tokens[$i - 2] ?? null) && $tokens[$i - 2][1] === 'ReleaseClient') $name = 'ReleaseClient::' . $name;
                if (in_array($name, ['ReleaseClient::latest', 'ReleaseClient::fetch', 'resurrection_update_check_run', 'resurrection_update_check_maintenance',
                    'resurrection_compatible_list_update_run', 'resurrection_compatible_list_update_maintenance'], true)) {
                    $calls[] = $path . ': ' . $name;
                }
            }
        }
        sort($calls);
        // Maintenance task 57: the compatible list's download is the client's other use, from daily maintenance too:
        // two GETs (the list and its signature) in its run, which only its maintenance part calls.
        // Maintenance task 124: the two buttons on Game Settings (lib/check_now.php) are the one other caller of each run, from
        // a POST of an administrator who may change the settings, never from a page that only shows (a GET).
        // Maintenance task 161: the module download is the client's last use, one GET for a zip (lib/module_download.php, called
        // only from the Modules page's Download and Update, each a POST of staff who manage modules, never a page that only shows).
        self::assertSame(['lib/check_now.php: resurrection_compatible_list_update_run', 'lib/check_now.php: resurrection_update_check_run',
            'lib/compatible_list_update.php: ReleaseClient::fetch', 'lib/compatible_list_update.php: ReleaseClient::fetch',
            'lib/compatible_list_update.php: resurrection_compatible_list_update_run', 'lib/maintenance.php: resurrection_compatible_list_update_maintenance',
            'lib/maintenance.php: resurrection_update_check_maintenance', 'lib/module_download.php: ReleaseClient::fetch',
            'lib/update_check.php: ReleaseClient::latest', 'lib/update_check.php: resurrection_update_check_run'], $calls);
        $maintenance = (string)file_get_contents('lib/maintenance.php');
        self::assertStringContainsString('function resurrection_maintenance_run(', $maintenance);
        self::assertStringContainsString("require_once __DIR__ . '/update_check.php';\n        try { resurrection_update_check_maintenance(); }", $maintenance);
        self::assertStringContainsString("require_once __DIR__ . '/compatible_list_update.php';\n        try { resurrection_compatible_list_update_maintenance(); }", $maintenance);
        // Maintenance task 11: Game Settings' body, with the update status beside the setup checklist, is
        // lib/game_settings.php, which staff/configuration.php calls; neither includes the maintenance service.
        // Maintenance task 14: Staff home's body, the dashboard with the notice at its top, is lib/staff_home.php, which
        // staff/superuser.php calls; neither includes the maintenance service either.
        foreach (['lib/staff_home.php', 'lib/game_settings.php'] as $page) {
            $source = (string)file_get_contents($page);
            self::assertStringContainsString('update_check.php', $source, $page);
            self::assertStringNotContainsString('maintenance.php', $source, $page);
        }
        $source = (string)file_get_contents('staff/superuser.php');
        self::assertStringContainsString('require_once("lib/staff_home.php");', $source);
        self::assertStringNotContainsString('maintenance.php', $source);
        $source = (string)file_get_contents('staff/configuration.php');
        self::assertStringContainsString("require_once 'lib/game_settings.php';", $source);
        self::assertStringNotContainsString('maintenance.php', $source);
    }
}
