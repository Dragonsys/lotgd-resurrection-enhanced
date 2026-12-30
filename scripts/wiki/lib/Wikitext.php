<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * The small pieces every generated page is built from: the game's text with its colour codes taken out, escaping for
 * wikitext, page and file names, links, templates and the file name a page gets in the output folder. Nothing here reads
 * the game or the database, so the same input always gives the same bytes (docs/WIKI-GENERATOR.md).
 */
final class Wikitext
{
    /** The wiki's namespace for the game. */
    public const string WIKI_NS = 'LoGD';

    /**
     * What a placeholder in a creature's or a master's lines stands for, as lib/substitute.php fills them in: the
     * player's own words stay in brackets, and the monster's name and weapon are the real ones.
     */
    private const array PLAYER_WORDS = [
        '%w' => '(your name)', '{goodguy}' => '(your name)',
        '%x' => '(your weapon)', '{weapon}' => '(your weapon)',
        '%a' => '(your armor)', '{armor}' => '(your armor)',
        '%s' => '(him or her)', '%o' => '(he or she)', '%p' => '(his or her)',
    ];

    /**
     * A game text as plain words: every colour code (a backtick and the character after it) is gone, `n and its
     * kind become a space, and runs of white space become one space.
     */
    public static function plain(?string $text): string
    {
        $text = (string) $text;
        $text = preg_replace('/`[nN]/u', ' ', $text) ?? '';
        $text = preg_replace('/`./su', '', $text) ?? '';
        $text = str_replace('`', '', $text);
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /**
     * A line a creature or a master says: plain, with %W and {badguy} turned into the name and %X and {creatureweapon}
     * into the weapon when they are known, and the player's own placeholders into words in brackets.
     */
    public static function speech(?string $text, string $name = '', string $weapon = ''): string
    {
        $text = self::plain($text);
        $text = strtr($text, self::PLAYER_WORDS);
        $text = strtr($text, [
            '%W' => $name !== '' ? $name : '(its name)', '{badguy}' => $name !== '' ? $name : '(its name)',
            '%X' => $weapon !== '' ? $weapon : '(its weapon)', '{creatureweapon}' => $weapon !== '' ? $weapon : '(its weapon)',
        ]);
        return $text;
    }

    /**
     * Text that is safe anywhere in wikitext: a table cell, a template value, a heading or a list item. Characters the
     * parser reads as markup become character references, so what a reader sees is exactly what the game says.
     * Line breaks become spaces.
     */
    public static function esc(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $text = strtr($text, [
            '&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '[' => '&#91;', ']' => '&#93;',
            '{' => '&#123;', '}' => '&#125;', '|' => '&#124;', '=' => '&#61;',
        ]);
        // Runs of apostrophes are bold and italic, runs of tildes are signatures and double underscores are magic words.
        $text = preg_replace_callback('/\'{2,}/', static fn (array $m): string => str_repeat('&#39;', strlen($m[0])), $text) ?? '';
        $text = preg_replace_callback('/~{3,}/', static fn (array $m): string => str_repeat('&#126;', strlen($m[0])), $text) ?? '';
        $text = preg_replace_callback('/_{2,}/', static fn (array $m): string => str_repeat('&#95;', strlen($m[0])), $text) ?? '';
        $text = str_replace('://', '&#58;//', $text);
        // A line that starts with one of these is a list, an indent or a rule.
        if ($text !== '' && strpbrk($text[0], '*#:;-') !== false) {
            $text = '&#' . ord($text[0]) . ';' . substr($text, 1);
        }
        return $text;
    }

    /**
     * One part of a page title made from a game name: colour codes gone, and every character a title cannot hold
     * changed (the slash and the colon would make a subpage or a namespace).
     */
    public static function titlePart(string $name): string
    {
        $name = self::plain($name);
        $name = strtr($name, [
            '#' => '', '<' => '', '>' => '', '~' => '', '%' => '', '_' => ' ', '|' => '-', '/' => '-', ':' => '-',
            '[' => '(', ']' => ')', '{' => '(', '}' => ')',
        ]);
        return trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    }

    /** The full title of a page in the game's namespace: LoGD:<section>/<name>, or LoGD:<section> without a name. */
    public static function title(string $section, ?string $name = null): string
    {
        return self::WIKI_NS . ':' . $section . ($name === null ? '' : '/' . self::titlePart($name));
    }

    /** A file name on the wiki: a prefix that tells it is the game's, the kind, the name and the extension. */
    public static function fileName(string $kind, string $name, string $extension = 'webp'): string
    {
        $part = self::titlePart($name);
        if ($part === '') {
            throw new \InvalidArgumentException('A file needs a name.');
        }
        return self::WIKI_NS . ' ' . $kind . ' ' . $part . '.' . $extension;
    }

    /** A link to a page; the label is escaped, the title is not (titles are built by title()). */
    public static function link(string $title, ?string $label = null): string
    {
        return '[[' . $title . ($label === null ? '' : '|' . self::esc($label)) . ']]';
    }

    /** A picture, as a thumbnail that links to $target (a page title) or, without one, to its file page. */
    public static function picture(string $file, int $width, string $alt, ?string $target = null): string
    {
        return '[[File:' . $file . '|' . $width . 'px|alt=' . self::esc($alt)
            . ($target === null ? '' : '|link=' . $target) . ']]';
    }

    /**
     * A template call over several lines. Values are escaped; a null value leaves the parameter out. Positional
     * parameters (integer keys) come first, in order.
     *
     * @param array<int|string, string|int|null> $params
     */
    public static function template(string $name, array $params): string
    {
        $lines = ['{{' . $name];
        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }
            $value = self::esc((string) $value);
            $lines[] = is_int($key) ? '| ' . $value : '| ' . $key . ' = ' . $value;
        }
        $lines[] = '}}';
        return implode("\n", $lines);
    }

    /**
     * A template call on one line, with positional values (a table row, for instance). Values are escaped.
     *
     * @param list<string|int> $values
     */
    public static function inline(string $name, array $values): string
    {
        return '{{' . $name . '|' . implode('|', array_map(static fn (string|int $v): string => self::esc((string) $v), $values)) . '}}';
    }

    /** The notice and the navigation box that end every generated page. */
    public static function footer(string $source): string
    {
        return self::template('LoGD generated', ['source' => $source]) . "\n{{LoGD navbox}}";
    }

    /** A number with a thousands separator, as the pages show one ("1,575"). */
    public static function number(int $value): string
    {
        return number_format($value, 0, '.', ',');
    }

    /** "1 creature" or "20 creatures". */
    public static function count(int $n, string $one, string $many): string
    {
        return $n . ' ' . ($n === 1 ? $one : $many);
    }

    /** A short ASCII name for a file in the output folder; the characters outside a-z and 0-9 collapse to a hyphen. */
    public static function slug(string $title): string
    {
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)) ?? '', '-');
        return substr($slug === '' ? 'page' : $slug, 0, 60);
    }
}
