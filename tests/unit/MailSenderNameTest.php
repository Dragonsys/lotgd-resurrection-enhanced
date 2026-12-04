<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Mail\SmtpMessage;

/**
 * The sender name in mail (maintenance task 19, docs/MAINT19-20261204.md). Every mail the game sends carries Game
 * Settings' mailfromname beside its From address, in both transports: a name of printable ASCII in a quoted string with
 * " and \ escaped, any other name as RFC 2047 encoded words folded so that no line passes 78 characters, and a blank name
 * as the bare address, exactly as before. A CR, LF or NUL in the name builds nothing and sends nothing. The SMTP envelope
 * stays the bare address (tests/tooling/test_smtp_mail_http.py, through the game's pages). The setting is one line of at
 * most 64 characters; the fresh install stores "Legend of the Green Dragon" (FreshInstallTest) and upgrade step 0010
 * stores it on an install from before (UpgradeTest).
 *
 * The mail() transport's messages are sent by a child PHP whose mail goes to a capture (AccountMailFixture), on the
 * installed test database, so the name sorts after FreshInstallTest.
 */
final class MailSenderNameTest extends TestCase
{
    use AccountMailFixture;

    private const string NAME = 'Legend of the Green Dragon';
    /** Each name and the From header it gives (unfolded), with the address game@example.org. */
    private const array QUOTED = [
        'Legend of the Green Dragon' => 'From: "Legend of the Green Dragon" <game@example.org>',
        'The "Green" Dragon \ Inn' => 'From: "The \"Green\" Dragon \\\\ Inn" <game@example.org>',
        '' => 'From: game@example.org',
    ];
    /** A name outside ASCII, long enough to take several encoded words. */
    private const string UTF8 = 'Légende du Dragon Vert · 緑の竜の伝説 · Легенда о Зелёном Драконе';

    public static function setUpBeforeClass(): void
    {
        self::loadAccountMail();
        ob_start();
        foreach (['modules', 'output', 'all_tables', 'game_settings'] as $library) require_once 'lib/' . $library . '.php';
        require_once 'lib/systemmail.php';
        ob_end_clean();
    }

    protected function tearDown(): void
    {
        $this->restoreAccountMailFixture();
        $GLOBALS['settings'] = null;
        parent::tearDown();
    }

    /** A message's head: its lines as sent, and its headers unfolded. @return array{0: list<string>, 1: list<string>} */
    private static function head(string $message): array
    {
        $message = str_replace("\r\n", "\n", $message);
        $head = explode("\n\n", $message, 2)[0];
        return [explode("\n", $head), explode("\n", (string)preg_replace("/\n(?=[ \t])/", '', $head))];
    }

    /** The one From header among unfolded headers. */
    private static function from(array $headers): string
    {
        $from = array_values(array_filter($headers, static fn (string $line): bool => str_starts_with($line, 'From:')));
        self::assertCount(1, $from, implode("\n", $headers));
        return $from[0];
    }

    /** An encoded From's name, decoded from its words, and its address; each word whole UTF-8 and at most 75 characters. */
    private static function decoded(string $from): array
    {
        self::assertMatchesRegularExpression('/\AFrom: (=\?UTF-8\?B\?[A-Za-z0-9+\/]+={0,2}\?=)( =\?UTF-8\?B\?[A-Za-z0-9+\/]+={0,2}\?=)* <game@example\.org>\z/', $from);
        $parts = explode(' ', substr($from, strlen('From: ')));
        $address = array_pop($parts);
        $name = '';
        foreach ($parts as $word) {
            self::assertLessThanOrEqual(75, strlen($word));
            $part = (string)base64_decode(substr($word, 10, -2), true);
            self::assertTrue(mb_check_encoding($part, 'UTF-8'), 'a word that splits a character');
            $name .= $part;
        }
        return [$name, $address];
    }

    public function testTheSmtpMessageCarriesTheNameBesideTheAddress(): void
    {
        foreach (self::QUOTED as $name => $header) {
            $message = SmtpMessage::build('game@example.org', 'player@example.org', 'Subject', "Body\n", 1764580000, str_repeat('0f', 16), $name);
            [$lines, $headers] = self::head($message);
            self::assertSame($header, self::from($headers), $name);
            foreach ($lines as $line) self::assertLessThanOrEqual(78, strlen($line), $line);
            self::assertSame(0, preg_match('/[^\x20-\x7E\r\n]/', $message), 'a byte that is not printable ASCII');
            // The rest of the head is as it was: Date, Message-ID, From, To, Subject and the fixed four.
            self::assertSame(['Date', 'Message-ID', 'From', 'To', 'Subject', 'MIME-Version', 'Content-Type', 'Content-Transfer-Encoding', 'Auto-Submitted'],
                array_map(static fn (string $line): string => explode(':', $line, 2)[0], $headers));
            self::assertSame(substr($header, strlen('From: ')), SmtpMessage::from('game@example.org', $name));
        }
        // A blank name: the message is byte for byte the one built before this task, with no name at all.
        self::assertSame(SmtpMessage::build('game@example.org', 'player@example.org', 'Subject', "Body\n", 1764580000, 'x'),
            SmtpMessage::build('game@example.org', 'player@example.org', 'Subject', "Body\n", 1764580000, 'x', ''));
        // A UTF-8 name: encoded words of whole characters on folded lines, none past 78 characters.
        $message = SmtpMessage::build('game@example.org', 'player@example.org', 'Subject', "Body\n", 1764580000, 'x', self::UTF8);
        [$lines, $headers] = self::head($message);
        foreach ($lines as $line) self::assertLessThanOrEqual(78, strlen($line), $line);
        self::assertSame(0, preg_match('/[^\x20-\x7E\r\n]/', $message));
        self::assertSame([self::UTF8, '<game@example.org>'], self::decoded(self::from($headers)));
        self::assertGreaterThan(1, count(array_filter($lines, static fn (string $line): bool => str_starts_with($line, ' =?UTF-8?B?'))), 'folded');
        // The longest name the setting takes, 64 characters of ASCII: quoted, and the address folded onto its own line.
        $long = str_repeat('Dragon ', 8) . 'Dragon!!';
        self::assertSame(64, strlen($long));
        $value = SmtpMessage::from('game@example.org', $long);
        self::assertSame('"' . $long . "\"\r\n <game@example.org>", $value);
        foreach (explode("\r\n", 'From: ' . $value) as $line) self::assertLessThanOrEqual(78, strlen($line), $line);
        // 64 characters that each take four bytes: encoded words, and no line past 78 either.
        $wide = str_repeat("\u{1F409}", 64);
        $value = SmtpMessage::from('game@example.org', $wide);
        foreach (explode("\r\n", 'From: ' . $value) as $line) self::assertLessThanOrEqual(78, strlen($line), $line);
        self::assertSame([$wide, '<game@example.org>'], self::decoded('From: ' . str_replace("\r\n", '', $value)));
        // A name that could be read as an encoded word is a quoted string: a mail program decodes no word inside one.
        self::assertSame('"=?UTF-8?B?SGk=?=" <game@example.org>', SmtpMessage::from('game@example.org', '=?UTF-8?B?SGk=?='));
        // A CR, LF or NUL in the name builds nothing.
        foreach (["Legend\r\nBcc: other@example.org", "Legend\nBcc: other@example.org", "Legend\r", "Legend\0"] as $name) {
            foreach ([static fn () => SmtpMessage::build('game@example.org', 'player@example.org', 'Subject', 'Body', null, null, $name),
                    static fn () => SmtpMessage::from('game@example.org', $name)] as $build) {
                try {
                    $build();
                    self::fail('built: ' . json_encode($name));
                } catch (\InvalidArgumentException) {
                }
            }
        }
    }

    public function testTheMailTransportCarriesTheNameBesideTheAddress(): void
    {
        $this->connectAccountMail();
        $send = 'var_export(resurrection_send_email("player@example.org", "Subject", "Body\n", "game@example.org"));';
        $count = 0;
        foreach (self::QUOTED + [self::UTF8 => null] as $name => $header) {
            self::settings(['mailfromname' => (string)$name]);
            [$out, $messages] = $this->child($send);
            self::assertSame('true', $out, (string)$name);
            self::assertCount(++$count, $messages);
            [$lines, $headers] = self::head((string)end($messages));
            foreach ($lines as $line) self::assertLessThanOrEqual(78, strlen($line), $line);
            if ($header === null) {
                self::assertSame([self::UTF8, '<game@example.org>'], self::decoded(self::from($headers)));
            } else {
                self::assertSame($header, self::from($headers), (string)$name);
            }
            // The other headers are the ones mail() always had.
            self::assertSame(['To: player@example.org', 'Subject: Subject', 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit', 'Auto-Submitted: auto-generated'], array_values(array_filter($headers, static fn (string $line): bool => !str_starts_with($line, 'From:'))));
        }
        // No row: the game's name, as a fresh install stores it.
        self::settings(['mailfromname' => null]);
        [$out, $messages] = $this->child($send);
        self::assertSame('true', $out);
        self::assertSame('From: "Legend of the Green Dragon" <game@example.org>', self::from(self::head((string)end($messages))[1]));
        $count++;
        // A name given by the caller is used in place of the setting's.
        [, $messages] = $this->child('var_export(resurrection_send_email("player@example.org", "Subject", "Body\n", "game@example.org", "Petition desk"));');
        self::assertSame('From: "Petition desk" <game@example.org>', self::from(self::head((string)end($messages))[1]));
        $count++;
        // A CR, LF or NUL in the stored name: nothing is handed to mail().
        foreach (["Legend\r\nBcc: other@example.org", "Legend\nBcc: other@example.org", "Legend\r", "Legend\0"] as $name) {
            self::settings(['mailfromname' => $name]);
            [$out, $messages] = $this->child($send);
            self::assertSame('false', $out, json_encode($name));
            self::assertCount($count, $messages, json_encode($name));
        }
    }

    public function testTheSettingIsOneLineOfAtMost64Characters(): void
    {
        $GLOBALS['settings'] = ['daysperday' => '4', 'serverlanguages' => 'en,English'];
        $layout = resurrection_core_layout();
        $schema = resurrection_game_settings_schema($layout);
        // In Server and mail, right after the sender address, with its label, its help and the game's name as default.
        $keys = array_values(array_filter(array_keys($layout), 'is_string'));
        self::assertSame('mailfromname', $keys[array_search('gameadminemail', $keys, true) + 1]);
        $server = [];
        foreach ($layout as $key => $declaration) {
            if ($declaration === 'Sign-in and security,title') break;
            $server[] = $key;
        }
        self::assertSame('Server and mail,title', $layout[0]);
        self::assertContains('mailfromname', $server);
        self::assertSame('Sender name for game mail', $schema['mailfromname']['label']);
        self::assertSame(['string', 64, 'Legend of the Green Dragon'], [$schema['mailfromname']['type'], $schema['mailfromname']['chars'], $schema['mailfromname']['default']]);
        self::assertSame('The name mail clients show beside the From address, in every mail the game sends. Blank sends the address alone, as before. At most 64 characters on one line: a save refuses a line break or any other control character. Default: Legend of the Green Dragon.',
            resurrection_game_settings_help()['mailfromname']);
        // One line: the control is a field of one line with a limit of 64, not a text box.
        self::assertFalse(resurrection_game_settings_textbox($schema['mailfromname']));
        $control = resurrection_game_settings_control('mailfromname', $schema['mailfromname'], self::NAME, 'rz-help-mailfromname');
        self::assertStringStartsWith('<input name="mailfromname" value="Legend of the Green Dragon"', $control);
        self::assertStringContainsString(' maxlength="64"', $control);
        // The default is the same everywhere: the form's, the fresh install's and the one the game sends with no row.
        self::assertSame(self::NAME, resurrection_core_defaults()['mailfromname']);
        self::assertSame(self::NAME, RESURRECTION_MAIL_FROM_NAME);
        self::assertStringContainsString('"mailfromname"=>"Legend of the Green Dragon",', (string)file_get_contents('lib/installer/installer_default_settings.php'));
        // Taken: a blank name, a name of 64 characters, and 64 characters of four bytes each (256 bytes).
        foreach (['', str_repeat('a', 64), str_repeat("\u{1F409}", 64), 'Légende du Dragon Vert', 'The "Green" Dragon \ Inn'] as $value) {
            self::assertNull(resurrection_game_settings_refusal($schema, ['mailfromname' => $value]), $value);
            self::assertNull(resurrection_game_settings_problem($schema['mailfromname'], $value), $value);
            resurrection_settings_rules('core', $schema, ['mailfromname' => $value], ['mailfromname']);
        }
        // Refused with one line: a line break, a NUL or any other control character (C0, DEL and C1), and text that is not
        // UTF-8; and 65 characters.
        $line = 'Not saved: "Sender name for game mail" must be one line of text, with no line break or other control character. Nothing was changed.';
        foreach (["Legend\nDragon", "Legend\r\nDragon", "Legend\rDragon", "Legend\0", "Legend\tDragon", "Legend\x7F", "Legend\u{85}", "Legend\u{9B}", "Legend\xC3"] as $value) {
            self::assertSame($line, resurrection_game_settings_refusal($schema, ['mailfromname' => $value]), json_encode(mb_scrub($value)));
            self::assertSame(['mailfromname'], resurrection_game_settings_refused_keys($schema, ['mailfromname' => self::NAME], ['mailfromname' => $value]));
            self::assertSame('Not a valid value', resurrection_game_settings_problem($schema['mailfromname'], $value)[0] ?? null);
        }
        $long = str_repeat('a', 65);
        self::assertSame('Not saved: "Sender name for game mail" can be at most 64 characters long, and "' . $long . '" has 65. Nothing was changed.',
            resurrection_game_settings_refusal($schema, ['mailfromname' => $long]));
        self::assertSame(['Too long', 'The stored name is longer than the 64 characters this setting takes. It is kept until you save another.'],
            resurrection_game_settings_problem($schema['mailfromname'], $long));
        // The location names' rule is unchanged.
        self::assertSame(['Too long', 'The stored name is longer than the 25 characters a stored location holds. It is kept until you save another.'],
            resurrection_game_settings_problem($schema['villagename'], str_repeat('a', 26)));
    }
}
