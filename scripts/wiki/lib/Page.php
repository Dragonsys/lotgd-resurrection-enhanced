<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * One page the generator owns: its title on the wiki, its wikitext and the family it belongs to. The text always ends
 * in one line break and has no carriage returns, so the same page is the same bytes on every machine.
 */
final class Page
{
    public readonly string $text;

    public function __construct(public readonly string $title, string $text, public readonly string $family)
    {
        if ($title === '' || preg_match('/[\[\]{}|<>#]|^\s|\s$/u', $title) === 1) {
            throw new \InvalidArgumentException('"' . $title . '" is not a usable page title.');
        }
        $this->text = rtrim(str_replace("\r", '', $text)) . "\n";
    }

    /** The file this page is written to, under pages/: a readable slug, and a checksum of the title so it is unique. */
    public function fileName(): string
    {
        return Wikitext::slug($this->title) . '-' . sprintf('%08x', crc32($this->title)) . '.wiki';
    }

    public function sha256(): string
    {
        return hash('sha256', $this->text);
    }

    /** The title as MediaWiki compares it: the first letter of the whole title is upper-case, the rest is exact. */
    public function key(): string
    {
        return mb_strtoupper(mb_substr($this->title, 0, 1)) . mb_substr($this->title, 1);
    }
}
