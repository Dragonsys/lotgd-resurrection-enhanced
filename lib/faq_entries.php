<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
/**
 * Questions a module adds to the F.A.Q. (Maintenance task 121, issue #176; docs/MAINT121-20261220.md).
 *
 * The F.A.Q.'s own pages are fixed text, so the rules of a module (the places it adds, the money it moves) were
 * written nowhere a player looks. The page `petition.php?op=faqmodules` now lists what the active modules say about
 * themselves. A module answers the hook `faq-entries` with plain data and never code: `['entries' => [...]]`, each
 * entry `['title' => ..., 'text' => ..., 'section' => ..., 'order' => ...]`. This file reads the answer and keeps
 * only what is well formed:
 *
 * - `title` (required): the question, plain text on one line, at most 120 characters; color codes are removed.
 * - `text` (required): the answer, at most 2000 characters. Color codes, `n, `b and `i work; the codes that lay out
 *   the page (`c, `H, `<, `>, `w and `h) are removed. HTML and PHP in it are text: the page escapes them.
 * - `section` (optional): the group, one of the names in resurrection_faq_groups() ("Game play", "Places", "Money
 *   and items"), in any case; a missing or unknown group is "Modules".
 * - `order` (optional): a whole number from -1000 to 1000, 0 when missing or not a whole number; the lowest first.
 *
 * An entry that is not an array, or has no usable title or text (not a string, empty, not UTF-8), is dropped. A module
 * is read for at most 25 entries and the page shows at most 100. Each module is asked on its own, with an empty list,
 * so it can add only its own entries and never see or change another module's; the game, not the entry, says which
 * module an entry is from, which is also the schema its texts are translated in ("module-<name>"). Only an active
 * module is asked (modulehook() skips the others), and the Game Settings switch `faqmodules` turns every module's
 * entries off.
 */

/** The most entries read from one module, and the most the page shows. */
const RESURRECTION_FAQ_MODULE_ENTRIES = 25;
const RESURRECTION_FAQ_TOTAL_ENTRIES = 100;
/** The longest title and text kept, in characters. */
const RESURRECTION_FAQ_TITLE_LENGTH = 120;
const RESURRECTION_FAQ_TEXT_LENGTH = 2000;
/** The `order` range. */
const RESURRECTION_FAQ_ORDER_LIMIT = 1000;

/**
 * The groups of the module questions, in the order the page shows them: key => name (English; the page translates it).
 * "Modules" is where an entry with no group or an unknown one goes.
 *
 * @return array<string, string>
 */
function resurrection_faq_groups(): array {
    return ['gameplay' => 'Game play', 'places' => 'Places', 'money' => 'Money and items', 'modules' => 'Modules'];
}

/** The key of the group a module named, or 'modules' for a missing or unknown one. @param mixed $section */
function resurrection_faq_group_key($section): string {
    if (!is_string($section)) return 'modules';
    $wanted = preg_replace('/[\s_-]+/u', ' ', mb_strtolower(trim($section)));
    foreach (resurrection_faq_groups() as $key => $name) {
        if ($wanted === mb_strtolower($name) || $wanted === $key) return $key;
    }
    return 'modules';
}

/**
 * A text a module gave, ready to keep, or null when it is unusable: UTF-8, control characters removed, the codes that
 * lay out the page removed, trimmed, at most $limit characters. A title is also made one line without any code.
 *
 * @param mixed $text
 */
function resurrection_faq_clean_text($text, int $limit, bool $plain): ?string {
    if (!is_string($text) || !mb_check_encoding($text, 'UTF-8')) return null;
    $text = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
    // A backtick and the next character are one code ("``" is a backtick); a layout code is dropped, others kept.
    $out = '';
    $length = strlen($text);
    for ($i = 0; $i < $length; $i++) {
        if ($text[$i] !== '`') { $out .= $text[$i]; continue; }
        if ($i + 1 >= $length) break;
        $next = $text[$i + 1];
        $i++;
        if ($plain) continue;
        if ($next === '`') { $out .= '``'; continue; }
        if (strpos('cH<>wh', $next) !== false) continue;
        $out .= '`' . $next;
    }
    if ($plain) $out = (string)preg_replace('/\s+/u', ' ', $out);
    $out = trim($out);
    // Nothing to read: empty, or only codes.
    if (trim((string)preg_replace('/`./su', '', $out)) === '') return null;
    if (mb_strlen($out) > $limit) $out = rtrim(mb_substr($out, 0, $limit));
    return $out;
}

/**
 * What one module answered, as the entries the page may show: title, text, group key and order, nothing else.
 *
 * @param mixed $answer the hook's answer for this module
 * @return list<array{title: string, text: string, group: string, order: int}>
 */
function resurrection_faq_clean_entries($answer): array {
    $raw = is_array($answer) ? ($answer['entries'] ?? null) : null;
    if (!is_array($raw)) return [];
    $kept = [];
    $seen = 0;
    foreach ($raw as $entry) {
        if (++$seen > RESURRECTION_FAQ_MODULE_ENTRIES) break;
        if (!is_array($entry)) continue;
        $title = resurrection_faq_clean_text($entry['title'] ?? null, RESURRECTION_FAQ_TITLE_LENGTH, true);
        $text = resurrection_faq_clean_text($entry['text'] ?? null, RESURRECTION_FAQ_TEXT_LENGTH, false);
        if ($title === null || $text === null) continue;
        $order = $entry['order'] ?? 0;
        if (is_string($order) && preg_match('/\A-?[0-9]{1,6}\z/', $order) === 1) $order = (int)$order;
        $order = is_int($order) ? max(-RESURRECTION_FAQ_ORDER_LIMIT, min(RESURRECTION_FAQ_ORDER_LIMIT, $order)) : 0;
        $kept[] = ['title' => $title, 'text' => $text, 'group' => resurrection_faq_group_key($entry['section'] ?? null), 'order' => $order];
    }
    return $kept;
}

/** Whether the Game Settings switch lets module questions show (on unless the setting is 0). */
function resurrection_faq_modules_shown(): bool {
    return (int)getsetting('faqmodules', 1) !== 0;
}

/**
 * Puts entries in the page's order: group (as resurrection_faq_groups() lists them), then `order`, then the order the
 * modules were asked and each module's own list. $entries are cleaned entries, each with a 'module'.
 *
 * @param list<array{title: string, text: string, group: string, order: int, module: string}> $entries
 * @return list<array{title: string, text: string, group: string, order: int, module: string}>
 */
function resurrection_faq_sort(array $entries): array {
    $rank = array_flip(array_keys(resurrection_faq_groups()));
    foreach ($entries as $position => &$entry) $entry['position'] = $position;
    unset($entry);
    usort($entries, static fn (array $a, array $b): int => [$rank[$a['group']] ?? PHP_INT_MAX, $a['order'], $a['position']]
        <=> [$rank[$b['group']] ?? PHP_INT_MAX, $b['order'], $b['position']]);
    foreach ($entries as &$entry) unset($entry['position']);
    unset($entry);
    return $entries;
}

/**
 * The entries the active modules add, cleaned and in the page's order, as a list of groups: group key => entries
 * (a group with none is left out). Nothing when the Game Settings switch is off. A module whose hook fails is skipped.
 *
 * @return array<string, list<array{title: string, text: string, group: string, order: int, module: string}>>
 */
function resurrection_faq_entries(): array {
    if (!resurrection_faq_modules_shown()) return [];
    $all = [];
    foreach (module_hook_modules('faq-entries') as $module) {
        if (count($all) >= RESURRECTION_FAQ_TOTAL_ENTRIES) break;
        try {
            $answer = modulehook('faq-entries', ['entries' => []], false, $module);
        } catch (\Throwable $error) {
            error_log('The F.A.Q. could not read the entries of module ' . $module . ': ' . get_class($error));
            continue;
        }
        foreach (resurrection_faq_clean_entries($answer) as $entry) {
            if (count($all) >= RESURRECTION_FAQ_TOTAL_ENTRIES) break;
            $all[] = $entry + ['module' => (string)$module];
        }
    }
    $groups = [];
    foreach (resurrection_faq_sort($all) as $entry) $groups[$entry['group']][] = $entry;
    return $groups;
}

/**
 * One entry as the page shows it: a numbered question and its answer in the F.A.Q.'s colors, translated in the
 * module's schema, with HTML escaped and every color or style the text opened closed at its end.
 *
 * @param array{title: string, text: string, module: string} $entry
 */
function resurrection_faq_entry_html(int $number, array $entry): string {
    $schema = 'module-' . $entry['module'];
    $title = translate_inline($entry['title'], $schema);
    $text = translate_inline($entry['text'], $schema);
    // A translation is text too: the same rules, so a translator cannot add a code that lays out the page.
    $title = resurrection_faq_clean_text($title, RESURRECTION_FAQ_TITLE_LENGTH * 2, true) ?? $entry['title'];
    $text = resurrection_faq_clean_text($text, RESURRECTION_FAQ_TEXT_LENGTH * 2, false) ?? $entry['text'];
    return resurrection_appoencode_closed('`^' . $number . '. ' . $title . '`n`@' . $text . '`0`n`n');
}
