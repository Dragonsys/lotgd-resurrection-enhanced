<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The Privacy Policy (maintenance task 67, issue #18; lib/privacy_policy.php): the plain-text format as HTML, every
 * character escaped; the placeholders' sentences from the settings the game acts on; what the editor refuses to store;
 * and the default text, which names what the game stores. The page, the footer link and the editor over HTTP are
 * tests/tooling/test_web_application.py (test_privacy_policy_http).
 */
final class PrivacyPolicyTest extends TestCase
{
    private const array VALUES = ['{contact}' => 'C.', '{mailkeep}' => 'M.', '{commentkeep}' => 'K.', '{accountkeep}' => 'A.'];

    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
        chdir(dirname(__DIR__, 2));
        require_once 'lib/privacy_policy.php';
    }

    public function testTheFormatBecomesParagraphsHeadingsAndLists(): void
    {
        $text = "First line\nsame paragraph.\n\n# A heading\n- One item\n  that goes on\n- Two <b>items</b>\nAfter the list.\n\n\nA last {mailkeep}\r\n";
        self::assertSame("<p>First line same paragraph.</p>\n<h2>A heading</h2>\n<ul>\n<li>One item that goes on</li>\n<li>Two &lt;b&gt;items&lt;/b&gt; After the list.</li>\n</ul>\n<p>A last M.</p>\n",
            resurrection_privacy_html($text, self::VALUES));
        // Nothing the administrator writes is markup, a placeholder's sentence included.
        self::assertSame("<p>&lt;script&gt;x&lt;/script&gt; &amp; &quot;q&quot; &#039;s&#039;</p>\n", resurrection_privacy_html("<script>x</script> & \"q\" 's'", self::VALUES));
        self::assertSame("<p>a &lt;i&gt;</p>\n", resurrection_privacy_html('a {contact}', ['{contact}' => '<i>'] + self::VALUES));
        // A paragraph before a list ends there; an unknown placeholder stays as written.
        self::assertSame("<p>Intro {other}</p>\n<ul>\n<li>x</li>\n</ul>\n", resurrection_privacy_html("Intro {other}\n- x", self::VALUES));
        self::assertSame('', resurrection_privacy_html("\n\n", self::VALUES));
    }

    public function testThePlaceholdersFollowTheSettings(): void
    {
        self::assertSame([
            '{contact}' => 'Write to the staff at admin@game.example.net.uk, or send a petition: the Petition for Help link is on every page.',
            '{mailkeep}' => 'Mail is deleted 14 days after it was sent.',
            '{commentkeep}' => 'Comments are deleted after 180 days.',
            '{accountkeep}' => 'A character nobody has played for 45 days is deleted, with what the game stores about it. If you gave an email address, the game may warn you first.',
        ], resurrection_privacy_sentences(14, 180, 45, 'admin@game.example.net.uk'));
        $none = resurrection_privacy_sentences(1, 0, 0, null);
        self::assertSame('Send the staff a petition: the Petition for Help link is on every page.', $none['{contact}']);
        self::assertSame('Mail is deleted 1 day after it was sent.', $none['{mailkeep}']);
        self::assertSame('Comments are kept until the staff delete them.', $none['{commentkeep}']);
        self::assertSame('Characters are not deleted for being unused. The staff may delete a character, and with it what the game stores about it.', $none['{accountkeep}']);
        self::assertSame('Mail is deleted 0 days after it was sent.', resurrection_privacy_sentences(-3, -1, -1, null)['{mailkeep}']);
        self::assertSame(array_keys(RESURRECTION_PRIVACY_PLACEHOLDERS), array_keys($none));
        // Only a real address is shown: never the install's default, an example domain, or one without a dot.
        foreach (['postmaster@localhost.com', 'postmaster@localhost', 'a@example.com', 'a@EXAMPLE.org', 'not an address', ''] as $address) {
            self::assertNull(resurrection_privacy_usable_address($address), $address);
        }
        self::assertSame('staff@dragonroost.org', resurrection_privacy_usable_address(' staff@dragonroost.org '));
    }

    public function testTheEditorRefusesWhatIsNotAPolicy(): void
    {
        self::assertNull(resurrection_privacy_refusal("A policy.\n\n- with\ta tab"));
        self::assertNull(resurrection_privacy_refusal(str_repeat('é', RESURRECTION_PRIVACY_MAX)));
        self::assertSame('The policy is empty. Write it, or restore the default text.', resurrection_privacy_refusal(" \n\t\n"));
        self::assertSame('The policy holds characters that are not text.', resurrection_privacy_refusal("a\x00b"));
        self::assertSame('The policy holds characters that are not text.', resurrection_privacy_refusal("a\x1Bb"));
        self::assertSame('The policy holds characters that are not text.', resurrection_privacy_refusal("a\xFFb"));
        self::assertSame('The policy is longer than 20000 characters.', resurrection_privacy_refusal(str_repeat('a', RESURRECTION_PRIVACY_MAX + 1)));
        self::assertSame("a\n\n- b\nc", resurrection_privacy_normalise("a  \r\n\r\n- b\rc \n\n\n"));
    }

    public function testTheDefaultTextNamesWhatTheGameStores(): void
    {
        $default = resurrection_privacy_default();
        self::assertNull(resurrection_privacy_refusal($default));
        self::assertSame($default, resurrection_privacy_normalise($default), 'the default is stored as the editor stores a text');
        foreach (array_keys(RESURRECTION_PRIVACY_PLACEHOLDERS) as $placeholder) self::assertSame(1, substr_count($default, $placeholder), $placeholder);
        foreach (['# Your account', '# Your connection', '# Cookies', '# What you write', '# Questions', 'one-way hash', 'email address', 'IP address', 'lgi cookie', 'session cookie', 'rzform cookie', '30 days', 'Petitions', 'Daily News'] as $part) {
            self::assertStringContainsString($part, $default);
        }
        // What it says, the game does: the lgi cookie for a year, sign-in records deleted after 30 days.
        self::assertStringContainsString("setcookie('lgi', \$session['user']['uniqueid'], ['expires' => strtotime('+365 days')", (string)file_get_contents('lib/common.php'));
        $html = resurrection_privacy_html($default, self::VALUES);
        self::assertStringNotContainsString('{', $html);
        self::assertSame(7, substr_count($html, '<h2>'));
    }
}
