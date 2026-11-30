<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\AnonymousForm;

/**
 * The signed form token of a visitor who is not signed in (Maintenance task 2; src/Security/AnonymousForm.php): a
 * stateless double-submit token. The cookie holds a nonce; the field holds the nonce, the expiry and an HMAC-SHA256
 * under the install's secret over the purpose, the nonce and the expiry. No database: the secret is a test value.
 */
final class AnonymousFormTest extends TestCase
{
    private const string SECRET = '00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff';
    private const string OTHER = 'ffeeddccbbaa99887766554433221100ffeeddccbbaa99887766554433221100';
    private const string NONCE = '0123456789abcdef01234567';
    private const int NOW = 1_800_000_000;

    /** The signature, worked out here from the documented format rather than by the class. */
    private static function signature(string $secret, string $purpose, string $nonce, int $expires): string
    {
        return substr(hash_hmac('sha256', "resurrection-anonymous-form-v1\n" . $purpose . "\n" . $nonce . "\n" . $expires, (string)hex2bin($secret)), 0, 32);
    }

    public function testATokenIsTheNonceTheExpiryAndTheSignature(): void
    {
        $token = AnonymousForm::token(self::SECRET, 'sign-in', self::NONCE, self::NOW);
        $expires = self::NOW + AnonymousForm::LIFETIME;
        self::assertSame(self::NONCE . sprintf('%08x', $expires) . self::signature(self::SECRET, 'sign-in', self::NONCE, $expires), $token);
        // 64 lower-case hex characters, the length of every form token the game prints; the secret is not in it.
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $token);
        self::assertStringNotContainsString(self::SECRET, $token);
        self::assertSame(7200, AnonymousForm::LIFETIME);
        self::assertSame('rzform', AnonymousForm::COOKIE);
        self::assertTrue(AnonymousForm::valid(self::SECRET, 'sign-in', $token, self::NONCE, self::NOW));
        self::assertTrue(AnonymousForm::valid(self::SECRET, 'sign-in', $token, self::NONCE, $expires), 'valid up to its expiry');
    }

    public function testEachRefusalOfTheBriefIsRefused(): void
    {
        $token = AnonymousForm::token(self::SECRET, 'sign-up', self::NONCE, self::NOW);
        $expires = self::NOW + AnonymousForm::LIFETIME;
        $flip = static fn (string $value, int $at): string => substr_replace($value, $value[$at] === '0' ? '1' : '0', $at, 1);
        $cases = [
            'no cookie' => [$token, null, self::NOW, self::SECRET, 'sign-up'],
            'no field' => [null, self::NONCE, self::NOW, self::SECRET, 'sign-up'],
            'an empty field' => ['', self::NONCE, self::NOW, self::SECRET, 'sign-up'],
            'a field that is not a string' => [[$token], self::NONCE, self::NOW, self::SECRET, 'sign-up'],
            'a cookie that is not a string' => [$token, [self::NONCE], self::NOW, self::SECRET, 'sign-up'],
            'a cookie and field that do not match' => [$token, 'aaaaaaaaaaaaaaaaaaaaaaaa', self::NOW, self::SECRET, 'sign-up'],
            'a field with another nonce, matching its cookie' => [$flip($token, 0), $flip(self::NONCE, 0), self::NOW, self::SECRET, 'sign-up'],
            'a changed signature' => [$flip($token, 63), self::NONCE, self::NOW, self::SECRET, 'sign-up'],
            'a changed expiry' => [substr($token, 0, 24) . sprintf('%08x', $expires - 60) . substr($token, 32), self::NONCE, self::NOW, self::SECRET, 'sign-up'],
            'an expired token' => [$token, self::NONCE, $expires + 1, self::SECRET, 'sign-up'],
            'a token for a different form' => [$token, self::NONCE, self::NOW, self::SECRET, 'sign-in'],
            'a token signed with another install\'s secret' => [$token, self::NONCE, self::NOW, self::OTHER, 'sign-up'],
            'a damaged secret' => [$token, self::NONCE, self::NOW, substr(self::SECRET, 1), 'sign-up'],
            'an upper-case token' => [strtoupper($token), self::NONCE, self::NOW, self::SECRET, 'sign-up'],
            'an upper-case cookie' => [$token, strtoupper(self::NONCE), self::NOW, self::SECRET, 'sign-up'],
            'a token one character short' => [substr($token, 0, 63), self::NONCE, self::NOW, self::SECRET, 'sign-up'],
            'a token one character long' => [$token . '0', self::NONCE, self::NOW, self::SECRET, 'sign-up'],
            'a token with a newline' => [$token . "\n", self::NONCE, self::NOW, self::SECRET, 'sign-up'],
            'a session token' => [bin2hex(random_bytes(32)), self::NONCE, self::NOW, self::SECRET, 'sign-up'],
        ];
        foreach ($cases as $label => [$submitted, $cookie, $now, $secret, $purpose]) {
            self::assertFalse(AnonymousForm::valid($secret, $purpose, $submitted, $cookie, $now), $label);
        }
        // A token made to last longer than LIFETIME (its expiry further ahead than any token this install makes) is
        // refused too, even with a good signature.
        $ahead = self::NONCE . sprintf('%08x', self::NOW + AnonymousForm::LIFETIME + 1) . self::signature(self::SECRET, 'sign-up', self::NONCE, self::NOW + AnonymousForm::LIFETIME + 1);
        self::assertFalse(AnonymousForm::valid(self::SECRET, 'sign-up', $ahead, self::NONCE, self::NOW));
        self::assertTrue(AnonymousForm::valid(self::SECRET, 'sign-up', $ahead, self::NONCE, self::NOW + 1), 'the same token one second later');
    }

    public function testATokenWorksOnlyForItsOwnForm(): void
    {
        $purposes = ['sign-in', 'sign-out', 'sign-up', 'petition', 'forgot-password', 'reset-password', 'resend-link', 'confirm-link', AnonymousForm::DEFAULT_PURPOSE];
        foreach ($purposes as $made) {
            $token = AnonymousForm::token(self::SECRET, $made, self::NONCE, self::NOW);
            foreach ($purposes as $checked) {
                self::assertSame($made === $checked, AnonymousForm::valid(self::SECRET, $checked, $token, self::NONCE, self::NOW), $made . ' checked as ' . $checked);
            }
        }
    }

    public function testNoncesSecretsAndPurposesKeepTheirShapes(): void
    {
        $nonce = AnonymousForm::nonce();
        self::assertMatchesRegularExpression('/\A[a-f0-9]{24}\z/', $nonce);
        self::assertNotSame($nonce, AnonymousForm::nonce());
        self::assertTrue(AnonymousForm::validNonce($nonce));
        foreach ([null, '', [$nonce], substr($nonce, 1), $nonce . 'a', strtoupper('abcdef0123456789abcdef01'), str_repeat('g', 24), 123456789012345678901234] as $bad) {
            self::assertFalse(AnonymousForm::validNonce($bad), var_export($bad, true));
        }
        self::assertTrue(AnonymousForm::validSecret(self::SECRET));
        foreach ([null, '', substr(self::SECRET, 1), self::SECRET . '0', strtoupper(self::SECRET), str_repeat('g', 64), self::SECRET . "\n"] as $bad) {
            self::assertFalse(AnonymousForm::validSecret($bad), var_export($bad, true));
        }
        foreach (['', 'Sign-in', '1form', '-form', 'sign in', str_repeat('a', 65), "form\n"] as $bad) {
            self::assertFalse(AnonymousForm::validPurpose($bad), $bad);
            try {
                AnonymousForm::token(self::SECRET, $bad, self::NONCE, self::NOW);
                self::fail('Signed a form with the purpose ' . var_export($bad, true));
            } catch (\InvalidArgumentException $error) {
                self::assertSame('Invalid anonymous form token input.', $error->getMessage());
            }
        }
        foreach ([[self::OTHER . '0', self::NONCE], [self::SECRET, 'short']] as [$secret, $nonce]) {
            try {
                AnonymousForm::token($secret, 'sign-in', $nonce, self::NOW);
                self::fail('Signed with a damaged secret or nonce.');
            } catch (\InvalidArgumentException $error) {
                // The message names neither value.
                self::assertSame('Invalid anonymous form token input.', $error->getMessage());
            }
        }
    }

    public function testTheComparisonsUseHashEqualsAndTheSecretIsASensitiveParameter(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 2) . '/src/Security/AnonymousForm.php');
        // Both comparisons (the cookie with the field's nonce, the signature) in code, not only in the comment.
        self::assertSame(2, preg_match_all('/^(?!\s*\*).*\bhash_equals\(/m', $source));
        foreach (['token', 'valid', 'signature', 'validSecret'] as $method) {
            $parameter = (new \ReflectionMethod(AnonymousForm::class, $method))->getParameters()[0];
            self::assertCount(1, $parameter->getAttributes(\SensitiveParameter::class), $method);
        }
        foreach (['echo ', 'print(', 'print ', ' printf(', 'error_log', 'var_dump', 'var_export', 'print_r', 'trigger_error'] as $output) self::assertStringNotContainsString($output, $source);
    }
}
