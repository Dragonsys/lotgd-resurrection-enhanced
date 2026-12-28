<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Update\CompatibleListSource;
use Resurrection\Update\UpdateCheckFailure;

/**
 * The compatible list's download (maintenance task 57, issue #20; lib/compatible_list_update.php): where it comes from
 * and the key it must verify with (CompatibleListSource), the signature, the merge of a download into the bundled list
 * (only versions it does not list, never one that changes or takes away a bundled version), and the values the game
 * stores and reads back. The download itself, through daily maintenance and a local HTTPS server, is
 * tests/tooling/test_compatible_list_update_http.py.
 */
final class CompatibleListUpdateTest extends TestCase
{
    private const string HASH_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const string HASH_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const string COMMIT = '0123456789abcdef0123456789abcdef01234567';

    /** @var array<string, mixed>|null */
    private ?array $savedSettings = null;

    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
        chdir(dirname(__DIR__, 2));
        require_once 'lib/compatible_list_update.php';
    }

    protected function setUp(): void
    {
        $this->savedSettings = \is_array($GLOBALS['settings'] ?? null) ? $GLOBALS['settings'] : null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = $this->savedSettings;
    }

    /** @return array{version: string, commit: string, min_game: string, files: array<string, string>} */
    private static function entry(string $module, string $version, string $hash = self::HASH_A, array $more = []): array
    {
        return ['version' => $version, 'commit' => self::COMMIT, 'min_game' => '1.5.0', 'files' => ['modules/' . $module . '.php' => $hash] + $more];
    }

    public function testTheDefaultSourceIsTheModulesRepositoryAndTheShippedKey(): void
    {
        $source = CompatibleListSource::fromValues([]);
        self::assertSame('https://raw.githubusercontent.com/Dragonsys/lotgd-modules/master/compatible-modules-2.json', $source->url());
        self::assertSame('raw.githubusercontent.com', $source->host);
        self::assertSame(443, $source->port);
        self::assertSame('/Dragonsys/lotgd-modules/master/compatible-modules-2.json', $source->path);
        self::assertSame(base64_decode(CompatibleListSource::PUBLIC_KEY, true), $source->publicKey);
        self::assertSame(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, \strlen($source->publicKey));
        $fork = CompatibleListSource::fromValues(['COMPATIBLE_LIST_URL' => 'https://LOCALHOST:8443/a/b/list.json', 'COMPATIBLE_LIST_PUBLIC_KEY' => base64_encode(str_repeat('k', 32))]);
        self::assertSame('https://localhost:8443/a/b/list.json', $fork->url());
        self::assertSame('localhost:8443', $fork->hostHeader());
        self::assertSame(str_repeat('k', 32), $fork->publicKey);
    }

    public function testEveryValueThatCannotBeUsedIsRefusedBeforeAnyConnection(): void
    {
        $refused = [
            ['COMPATIBLE_LIST_URL' => 'http://raw.githubusercontent.com/a.json'],
            ['COMPATIBLE_LIST_URL' => 'https://raw.githubusercontent.com/a.txt'],
            ['COMPATIBLE_LIST_URL' => 'https://raw.githubusercontent.com/a.json?x=1'],
            ['COMPATIBLE_LIST_URL' => 'https://user@raw.githubusercontent.com/a.json'],
            ['COMPATIBLE_LIST_URL' => 'https://raw.githubusercontent.com/a/../b.json'],
            ['COMPATIBLE_LIST_URL' => 'https://raw.githubusercontent.com//b.json'],
            ['COMPATIBLE_LIST_URL' => 'https://raw.githubusercontent.com:70000/b.json'],
            ['COMPATIBLE_LIST_URL' => 'https://-bad-.example/b.json'],
            ['COMPATIBLE_LIST_URL' => 42],
            ['COMPATIBLE_LIST_CAFILE' => 'relative/ca.pem'],
            ['COMPATIBLE_LIST_CAFILE' => '/no/such/ca.pem'],
            ['COMPATIBLE_LIST_PUBLIC_KEY' => 'not a key'],
            ['COMPATIBLE_LIST_PUBLIC_KEY' => base64_encode(str_repeat('k', 31))],
        ];
        foreach ($refused as $values) {
            try {
                CompatibleListSource::fromValues($values);
                self::fail('Accepted ' . json_encode($values));
            } catch (\InvalidArgumentException $refusal) {
                self::assertMatchesRegularExpression('/\ACOMPATIBLE_LIST_(URL|CAFILE|PUBLIC_KEY) must /', $refusal->getMessage());
                self::assertStringNotContainsString('raw.githubusercontent', $refusal->getMessage(), 'A refusal names a rule, never a value');
            }
        }
    }

    public function testOnlyASignatureMadeWithTheKeyOverThePrefixAndTheExactListVerifies(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        $source = CompatibleListSource::fromValues(['COMPATIBLE_LIST_PUBLIC_KEY' => base64_encode(sodium_crypto_sign_publickey($pair))]);
        $list = '{"format":1,"modules":{}}';
        $sign = static fn (string $message): string => base64_encode(sodium_crypto_sign_detached($message, $secret));
        $good = $sign(CompatibleListSource::SIGNED_PREFIX . $list);
        self::assertTrue($source->verifies($list, $good));
        self::assertTrue($source->verifies($list, $good . "\n"), 'The .sig file may end with a line end');
        self::assertTrue($source->verifies($list, $good . "\r\n"));
        self::assertFalse($source->verifies($list . ' ', $good), 'One byte more');
        self::assertFalse($source->verifies(str_replace('{}', '{ }', $list), $good));
        self::assertFalse($source->verifies($list, $sign($list)), 'Signed without the prefix');
        self::assertFalse($source->verifies($list, ' ' . $good));
        self::assertFalse($source->verifies($list, substr($good, 0, -4)));
        self::assertFalse($source->verifies($list, ''));
        self::assertFalse($source->verifies($list, str_repeat('A', 86) . '=='));
        $other = sodium_crypto_sign_keypair();
        self::assertFalse($source->verifies($list, base64_encode(sodium_crypto_sign_detached(CompatibleListSource::SIGNED_PREFIX . $list, sodium_crypto_sign_secretkey($other)))), 'Another key');
        // The shipped key is a real key, and verifies nothing made with a test key.
        self::assertFalse(CompatibleListSource::fromValues([])->verifies($list, $good));
    }

    public function testTheSignatureIsMadeForTheFormat2ListsFileNameAndTheFormat1ListsNeverVerifiesHere(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        $source = CompatibleListSource::fromValues(['COMPATIBLE_LIST_PUBLIC_KEY' => base64_encode(sodium_crypto_sign_publickey($pair))]);
        $list = '{"format":2,"modules":{}}';
        $sign = static fn (string $message): string => base64_encode(sodium_crypto_sign_detached($message, $secret));
        self::assertSame("Dragonsys/lotgd-modules compatible-modules-2.json\n", CompatibleListSource::SIGNED_PREFIX);
        self::assertTrue($source->verifies($list, $sign("Dragonsys/lotgd-modules compatible-modules-2.json\n" . $list)));
        // The format 1 list is signed with its own file name, and the same key: its signature, made over any bytes, is not accepted.
        self::assertFalse($source->verifies($list, $sign("Dragonsys/lotgd-modules compatible-modules.json\n" . $list)), 'format 1 signature');
        foreach (['compatible-modules-3.json', 'compatible-modules-2.json.sig', 'compatible-modules-2', 'compatible-modules-2.JSON', 'compatible-modules-20.json'] as $other) {
            self::assertFalse($source->verifies($list, $sign('Dragonsys/lotgd-modules ' . $other . "\n" . $list)), $other);
        }
        self::assertFalse($source->verifies($list, $sign("Dragonsys/lotgd-modules compatible-modules-2.json" . $list)), 'no line end after the name');
    }

    public function testTheKeptVersionsAreStoredAsTheFormatTheyCameIn(): void
    {
        $plain = ['alpha' => [self::entry('alpha', '1.0')]];
        $sourced = ['alpha' => [self::entry('alpha', '1.0') + ['from' => 'converted']],
            'beta' => [self::entry('beta', '1.0') + ['from' => 'enhanced', 'zip' => ['path' => 'enhanced/beta/beta.zip', 'sha256' => str_repeat('c', 64)]]]];
        self::assertSame(1, resurrection_compatible_list_store_format($plain));
        self::assertSame(2, resurrection_compatible_list_store_format($sourced));
        self::assertSame(1, resurrection_compatible_list_store_format([]), 'nothing kept is stored as format 1');
        // Each is read back whole by the game's own reader.
        self::assertSame($plain, resurrection_compatible_list_extra_parse((string)json_encode(['format' => 1, 'modules' => $plain])));
        self::assertSame($sourced, resurrection_compatible_list_extra_parse((string)json_encode(['format' => 2, 'modules' => $sourced], JSON_UNESCAPED_SLASHES)));
    }

    public function testADownloadOnlyAddsVersionsTheBundledListDoesNotHave(): void
    {
        $bundled = ['alpha' => [self::entry('alpha', '2.0', self::HASH_A)], 'beta' => [self::entry('beta', '1.0')]];
        $download = [
            // The same version with other files: the bundled one stays, exactly.
            'alpha' => [self::entry('alpha', '2.1', self::HASH_B), self::entry('alpha', '2.0', self::HASH_B)],
            // A new module.
            'gamma' => [self::entry('gamma', '1.0')],
            // A version whose file is another module's: left out.
            'delta' => [self::entry('delta', '1.0', self::HASH_A, ['modules/lib/shared.php' => self::HASH_A]), self::entry('delta', '0.9', self::HASH_A, ['modules/beta.php' => self::HASH_B])],
        ];
        [$merged, $added] = resurrection_compatible_list_merge($bundled, $download);
        self::assertSame(['alpha', 'beta', 'delta', 'gamma'], array_keys($merged));
        self::assertSame([self::entry('alpha', '2.0', self::HASH_A), self::entry('alpha', '2.1', self::HASH_B)], $merged['alpha']);
        self::assertSame($bundled['beta'], $merged['beta']);
        self::assertSame([self::entry('delta', '1.0', self::HASH_A, ['modules/lib/shared.php' => self::HASH_A])], $merged['delta']);
        self::assertSame(['alpha' => [self::entry('alpha', '2.1', self::HASH_B)], 'delta' => [self::entry('delta', '1.0', self::HASH_A, ['modules/lib/shared.php' => self::HASH_A])],
            'gamma' => [self::entry('gamma', '1.0')]], $added);
        self::assertSame(3, resurrection_compatible_list_count($added));
        // Nothing to add, and nothing taken away.
        self::assertSame([$bundled, []], resurrection_compatible_list_merge($bundled, []));
        self::assertSame([$bundled, []], resurrection_compatible_list_merge($bundled, $bundled));
    }

    public function testTheKeptVersionsAreUsedOnlyWhileTheSettingIsOnAndOnlyWhenTheyPassEveryRule(): void
    {
        $extra = json_encode(['format' => 1, 'modules' => ['rzlistfixture' => [self::entry('rzlistfixture', '1.0')]]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $GLOBALS['settings'] = [];
        self::assertFalse(resurrection_compatible_list_update_enabled(), 'No row is off');
        self::assertSame(['rzlistfixture' => [self::entry('rzlistfixture', '1.0')]], resurrection_compatible_list_extra_parse($extra));
        foreach (['0', '', 'yes', 'on', ' 1'] as $value) {
            $GLOBALS['settings'] = ['modlist_update' => $value];
            self::assertFalse(resurrection_compatible_list_update_enabled(), $value);
        }
        $GLOBALS['settings'] = ['modlist_update' => '1'];
        self::assertTrue(resurrection_compatible_list_update_enabled());
        // A stored value that breaks a rule is not used at all.
        foreach (['', 'not json', '{"format":3,"modules":{}}', json_encode(['format' => 1, 'modules' => ['dag' => [self::entry('dag', '1.0')]]]),
            str_repeat(' ', RESURRECTION_COMPATIBLE_LIST_BYTES + 1)] as $value) {
            self::assertSame([], resurrection_compatible_list_extra_parse((string)$value), substr((string)$value, 0, 60));
        }
    }

    public function testTheLastRunIsCheckedAgainWhenItIsRead(): void
    {
        $read = static function (mixed $value): ?array {
            $GLOBALS['settings'] = ['modlist_update_last' => \is_string($value) ? $value : json_encode($value)];
            return resurrection_compatible_list_update_last();
        };
        self::assertSame(['time' => '2026-12-10 01:02:03', 'result' => 'ok', 'stage' => null, 'reason' => null, 'added' => 3],
            $read(['time' => '2026-12-10 01:02:03', 'result' => 'ok', 'stage' => 'tls', 'reason' => 'x', 'added' => 3]));
        self::assertSame(['time' => '2026-12-10 01:02:03', 'result' => 'failed', 'stage' => 'signature', 'reason' => 'the list\'s signature does not verify', 'added' => 0],
            $read(['time' => '2026-12-10 01:02:03', 'result' => 'failed', 'stage' => 'signature', 'reason' => 'the list\'s signature does not verify', 'added' => 0]));
        foreach ([
            ['time' => 'yesterday', 'result' => 'ok', 'added' => 0],
            ['time' => '2026-12-10 01:02:03', 'result' => 'maybe', 'added' => 0],
            ['time' => '2026-12-10 01:02:03', 'result' => 'ok', 'added' => -1],
            ['time' => '2026-12-10 01:02:03', 'result' => 'ok', 'added' => '3'],
            ['time' => '2026-12-10 01:02:03', 'result' => 'failed', 'stage' => 'elsewhere', 'reason' => 'x', 'added' => 0],
            ['time' => '2026-12-10 01:02:03', 'result' => 'failed', 'stage' => 'list', 'reason' => '<script>', 'added' => 0],
            'not json',
        ] as $value) {
            self::assertNull($read($value), json_encode($value));
        }
        $GLOBALS['settings'] = [];
        self::assertNull(resurrection_compatible_list_update_last());
        self::assertSame(['config', 'connect', 'tls', 'response', 'signature', 'list'], UpdateCheckFailure::LIST_STAGES);
        self::assertSame(['config', 'connect', 'tls', 'response', 'version'], UpdateCheckFailure::STAGES, 'The update check\'s own stages are as before');
    }

    public function testADownloadIsDueOnceADay(): void
    {
        $now = (int)strtotime('2026-12-10 12:00:00 UTC');
        self::assertTrue(resurrection_compatible_list_update_due(null, $now));
        self::assertFalse(resurrection_compatible_list_update_due(['time' => '2026-12-10 00:00:00'], $now));
        self::assertTrue(resurrection_compatible_list_update_due(['time' => '2026-12-09 12:00:00'], $now));
        self::assertTrue(resurrection_compatible_list_update_due(['time' => '2026-12-11 12:00:00'], $now), 'A clock put back');
    }
}
