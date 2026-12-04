<?php
declare(strict_types=1);
namespace Resurrection\Mail;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * One message as the game hands it to an SMTP server (maintenance task 6): RFC 5322 headers and a body, every line ended
 * by CRLF and none longer than the RFCs allow.
 *
 * - The headers are fixed: Date, Message-ID (random, at the sender's domain), From, To, Subject, MIME-Version, a UTF-8
 *   plain-text Content-Type, quoted-printable, and Auto-Submitted: auto-generated (no vacation replies), as the mail()
 *   transport sends them. A CR, LF or NUL in an address, the sender name or the subject is refused: nothing is built.
 * - From (maintenance task 19, from()): the sender name and the address, or with no name the bare address as before. Both
 *   transports build it here.
 * - The subject is sent as it is when it is printable ASCII and fits one line; otherwise as RFC 2047 encoded words of
 *   whole UTF-8 characters, folded so that no line passes 76 characters.
 * - The body's line breaks become CRLF, and it is sent quoted-printable (RFC 2045): UTF-8 and long lines arrive intact
 *   over any server, and no line passes 76 characters.
 * - stuff() adds what the DATA command needs: a dot before every line that starts with one (RFC 5321, 4.5.2), and the
 *   line with a single dot that ends the data.
 */
final class SmtpMessage
{
    /** The bytes of UTF-8 text in one encoded word, so a word is at most 64 characters and a line at most 76. */
    private const int WORD_BYTES = 39;

    /** The longest line From may take: RFC 5322's 78 characters (section 2.1.1), "From: " included. */
    private const int LINE = 78;

    /**
     * $fromName is the sender name (Game Settings' mailfromname): '' sends From as the bare address.
     * @throws \InvalidArgumentException a CR, LF or NUL in an address, the sender name or the subject
     */
    public static function build(string $from, string $to, string $subject, #[\SensitiveParameter] string $body, ?int $time = null, ?string $id = null, string $fromName = ''): string
    {
        foreach ([$from, $to, $subject, $fromName] as $value) {
            if (preg_match('/[\r\n\0]/', $value)) throw new \InvalidArgumentException('A header value holds a line break.');
        }
        $at = strrpos($from, '@');
        $domain = $at === false ? 'localhost' : substr($from, $at + 1);
        $headers = [
            'Date: ' . gmdate('D, d M Y H:i:s', $time ?? time()) . ' +0000',
            'Message-ID: <' . ($id ?? bin2hex(random_bytes(16))) . '@' . $domain . '>',
            'From: ' . self::from($from, $fromName),
            'To: ' . $to,
            'Subject: ' . self::subject($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            'Auto-Submitted: auto-generated',
        ];
        $text = mb_scrub(str_replace(["\r\n", "\r"], "\n", $body), 'UTF-8');
        if ($text !== '' && !str_ends_with($text, "\n")) $text .= "\n";
        return implode("\r\n", $headers) . "\r\n\r\n" . quoted_printable_encode(str_replace("\n", "\r\n", $text));
    }

    /** The subject header's value: as it is, or RFC 2047 encoded words on folded lines. */
    public static function subject(string $subject): string
    {
        if (!preg_match('/[^\x20-\x7E]/', $subject) && !str_contains($subject, '=?') && \strlen('Subject: ' . $subject) <= self::LINE) return $subject;
        return self::words($subject);
    }

    /**
     * The From header's value (maintenance task 19), for both transports: the address alone when the name is '', as
     * before; otherwise the name, then the address in angle brackets (RFC 5322, 3.4).
     * - A name of printable ASCII goes in a quoted string, with " and \ escaped (3.2.4), when "From: " and the quoted
     *   string fit on one line of 78 characters. The address follows on that line, or on a folded line of its own.
     * - Any other name (UTF-8, or one whose quoted string would pass the line) goes as RFC 2047 encoded words of whole
     *   UTF-8 characters (B encoding), each at most 64 characters, on folded lines, so that no line passes 78 characters;
     *   the address goes on the last line when it fits there, or on its own.
     * A mail program shows the name beside the address. A CR, LF or NUL in the name or the address builds nothing.
     * @throws \InvalidArgumentException a CR, LF or NUL in the address or the name
     */
    public static function from(string $address, string $name): string
    {
        if (preg_match('/[\r\n\0]/', $address . $name)) throw new \InvalidArgumentException('A header value holds a line break.');
        if ($name === '') return $address;
        $angle = '<' . $address . '>';
        $quoted = '"' . addcslashes($name, '"\\') . '"';
        if (!preg_match('/[^\x20-\x7E]/', $name) && \strlen('From: ' . $quoted) <= self::LINE) {
            return $quoted . (\strlen('From: ' . $quoted . ' ' . $angle) <= self::LINE ? ' ' : "\r\n ") . $angle;
        }
        $lines = explode("\r\n ", self::words($name));
        $last = \count($lines) === 1 ? 'From: ' . $lines[0] : ' ' . $lines[\count($lines) - 1];
        return implode("\r\n ", $lines) . (\strlen($last . ' ' . $angle) <= self::LINE ? ' ' : "\r\n ") . $angle;
    }

    /** Text as RFC 2047 encoded words of whole UTF-8 characters, one word to a line, joined by folds. */
    private static function words(string $text): string
    {
        $words = [];
        $word = '';
        foreach (mb_str_split(mb_scrub($text, 'UTF-8'), 1, 'UTF-8') as $character) {
            if ($word !== '' && \strlen($word . $character) > self::WORD_BYTES) { $words[] = $word; $word = ''; }
            $word .= $character;
        }
        $words[] = $word;
        return implode("\r\n ", array_map(static fn (string $part): string => '=?UTF-8?B?' . base64_encode($part) . '?=', $words));
    }

    /** The DATA command's payload: the message dot-stuffed, ended by CRLF, a dot and CRLF. */
    public static function stuff(#[\SensitiveParameter] string $message): string
    {
        if (!str_ends_with($message, "\r\n")) $message .= "\r\n";
        return (string)preg_replace('/^\./m', '..', $message) . ".\r\n";
    }
}
