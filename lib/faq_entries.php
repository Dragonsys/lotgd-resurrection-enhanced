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
 * is read for at most 25 entries and the shared page shows at most 100 (a module with a page of its own: see below).
 * Each module is asked on its own, with an empty list,
 * so it can add only its own entries and never see or change another module's; the game, not the entry, says which
 * module an entry is from, which is also the schema its texts are translated in ("module-<name>"). Only an active
 * module is asked (modulehook() skips the others), and the Game Settings switch `faqmodules` turns every module's
 * entries off.
 *
 * A module with many questions can ask for a page of its own (Maintenance task 125, issue #189): its answer then also
 * holds `'page' => true` (exactly true) and, optionally, `'pagetitle' => '...'` (plain text on one line, at most 120
 * characters, translated in the module's schema; without one the page is "Frequently Asked Questions from <the
 * module's name>"). The page is `petition.php?op=faqmodules&module=<name>`, linked from the contents page; its
 * entries are read up to 50 and are not on the shared page. Both kinds of page have a table of contents.
 */

/** The most entries read from one module on the shared page, and the most that page shows. */
const RESURRECTION_FAQ_MODULE_ENTRIES = 25;
const RESURRECTION_FAQ_TOTAL_ENTRIES = 100;
/** The most entries read from a module with a page of its own, and the most that page shows (task 125). */
const RESURRECTION_FAQ_PAGE_ENTRIES = 50;
/** The longest page title kept, in characters. */
const RESURRECTION_FAQ_PAGE_TITLE_LENGTH = 120;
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
 * Whether a module's answer asks for a page of its own: `'page' => true`, exactly (task 125).
 *
 * @param mixed $answer the hook's answer for this module
 */
function resurrection_faq_wants_page($answer): bool {
    return is_array($answer) && ($answer['page'] ?? null) === true;
}

/**
 * The title a module gave its page, cleaned (plain text on one line, at most 120 characters), or null when it gave none
 * or none usable: the page then has the default title (task 125).
 *
 * @param mixed $answer the hook's answer for this module
 */
function resurrection_faq_page_title($answer): ?string {
    if (!is_array($answer)) return null;
    return resurrection_faq_clean_text($answer['pagetitle'] ?? null, RESURRECTION_FAQ_PAGE_TITLE_LENGTH, true);
}

/** Whether a name can be a module's: letters, digits and underscores, nothing else (the address of a page of its own). @param mixed $name */
function resurrection_faq_valid_module_name($name): bool {
    return is_string($name) && preg_match('/\A[A-Za-z0-9_]{1,50}\z/', $name) === 1;
}

/**
 * What one module answered, as the entries the page may show: title, text, group key and order, nothing else. At most 25
 * entries are read, or 50 from a module that asks for a page of its own (`$limit` overrides this).
 *
 * @param mixed $answer the hook's answer for this module
 * @return list<array{title: string, text: string, group: string, order: int}>
 */
function resurrection_faq_clean_entries($answer, ?int $limit = null): array {
    $raw = is_array($answer) ? ($answer['entries'] ?? null) : null;
    if (!is_array($raw)) return [];
    $limit ??= resurrection_faq_wants_page($answer) ? RESURRECTION_FAQ_PAGE_ENTRIES : RESURRECTION_FAQ_MODULE_ENTRIES;
    $kept = [];
    $seen = 0;
    foreach ($raw as $entry) {
        if (++$seen > $limit) break;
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
 * What the active modules add, cleaned and in the page's order (Maintenance task 125): the shared page's groups, and the
 * pages of the modules that asked for one of their own. Nothing when the Game Settings switch is off. A module whose hook
 * fails is skipped.
 *
 * - `shared`: group key => entries (a group with none is left out), at most 25 entries from a module and 100 in all.
 * - `pages`: module name => `['title' => the title the module gave or null, 'groups' => the same kind of groups]`, in the
 *   order the modules were asked, at most 50 entries each. A module is here only when it asked for a page, has a name
 *   that can be in an address and has at least one usable entry; it is then not in `shared`.
 *
 * @return array{shared: array<string, list<array{title: string, text: string, group: string, order: int, module: string}>>,
 *     pages: array<string, array{title: ?string, groups: array<string, list<array{title: string, text: string, group: string, order: int, module: string}>>}>}
 */
function resurrection_faq_read(): array {
    if (!resurrection_faq_modules_shown()) return ['shared' => [], 'pages' => []];
    $all = [];
    $pages = [];
    foreach (module_hook_modules('faq-entries') as $module) {
        $module = (string)$module;
        try {
            $answer = modulehook('faq-entries', ['entries' => []], false, $module);
        } catch (\Throwable $error) {
            error_log('The F.A.Q. could not read the entries of module ' . $module . ': ' . get_class($error));
            continue;
        }
        $own = resurrection_faq_wants_page($answer) && resurrection_faq_valid_module_name($module);
        $entries = [];
        foreach (resurrection_faq_clean_entries($answer, $own ? RESURRECTION_FAQ_PAGE_ENTRIES : RESURRECTION_FAQ_MODULE_ENTRIES) as $entry) {
            $entries[] = $entry + ['module' => $module];
        }
        if ($own) {
            if ($entries !== []) $pages[$module] = ['title' => resurrection_faq_page_title($answer), 'groups' => resurrection_faq_group_entries($entries)];
            continue;
        }
        foreach ($entries as $entry) {
            if (count($all) >= RESURRECTION_FAQ_TOTAL_ENTRIES) break;
            $all[] = $entry;
        }
    }
    return ['shared' => resurrection_faq_group_entries($all), 'pages' => $pages];
}

/**
 * Entries sorted and put in their groups: group key => entries, a group with none left out.
 *
 * @param list<array{title: string, text: string, group: string, order: int, module: string}> $entries
 * @return array<string, list<array{title: string, text: string, group: string, order: int, module: string}>>
 */
function resurrection_faq_group_entries(array $entries): array {
    $groups = [];
    foreach (resurrection_faq_sort($entries) as $entry) $groups[$entry['group']][] = $entry;
    return $groups;
}

/**
 * The entries of the shared page (the modules that did not ask for a page of their own), as a list of groups: group key
 * => entries. Nothing when the Game Settings switch is off.
 *
 * @return array<string, list<array{title: string, text: string, group: string, order: int, module: string}>>
 */
function resurrection_faq_entries(): array {
    return resurrection_faq_read()['shared'];
}

/**
 * One entry as the page shows it: a numbered question and its answer in the F.A.Q.'s colors, translated in the
 * module's schema, with HTML escaped and every color or style the text opened closed at its end.
 *
 * @param array{title: string, text: string, module: string} $entry
 */
function resurrection_faq_entry_html(int $number, array $entry): string {
    $title = resurrection_faq_entry_title($entry);
    $text = translate_inline($entry['text'], 'module-' . $entry['module']);
    // A translation is text too: the same rules, so a translator cannot add a code that lays out the page.
    $text = resurrection_faq_clean_text($text, RESURRECTION_FAQ_TEXT_LENGTH * 2, false) ?? $entry['text'];
    return resurrection_appoencode_closed('`^' . $number . '. ' . $title . '`n`@' . $text . '`0`n`n');
}

/**
 * An entry's question as the page shows it: translated in the module's schema and cleaned again, plain text (a
 * translation is text too, so a translator cannot add a code that lays out the page).
 *
 * @param array{title: string, module: string} $entry
 */
function resurrection_faq_entry_title(array $entry): string {
    $title = translate_inline($entry['title'], 'module-' . $entry['module']);
    return resurrection_faq_clean_text($title, RESURRECTION_FAQ_TITLE_LENGTH * 2, true) ?? $entry['title'];
}

/** A text escaped for HTML (UTF-8). */
function resurrection_faq_h(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** The name of the anchor of a question: its group and its number in the group ("faq-places-2"). */
function resurrection_faq_anchor(string $group, int $number): string {
    return 'faq-' . $group . '-' . $number;
}

/**
 * The table of contents of a page of questions: for each group a heading and a link to each of its questions (the
 * number and the question), jumping to the anchor the page puts before the question. The numbers count from 1 in each
 * group, as the page does. Empty when there are no groups.
 *
 * @param array<string, list<array{title: string, module: string}>> $groups
 */
function resurrection_faq_toc_html(array $groups): string {
    if ($groups === []) return '';
    $names = resurrection_faq_groups();
    $html = '<div class="faq-toc"><b>' . resurrection_faq_h(translate_inline('Questions on this page', 'faq')) . '</b>';
    foreach ($groups as $key => $entries) {
        $html .= '<br><i>' . resurrection_faq_h(translate_inline($names[$key] ?? $names['modules'], 'faq')) . '</i><br>';
        $number = 0;
        foreach ($entries as $entry) {
            $number++;
            $html .= '&#149;<a href="#' . resurrection_faq_anchor((string)$key, $number) . '">' . $number . '. '
                . resurrection_faq_h(resurrection_faq_entry_title($entry)) . '</a><br>';
        }
    }
    return $html . '</div>';
}

/**
 * The title of a module's page of its own as a reader sees it, plain text: the title the module gave, translated in its
 * schema and cleaned again, or "Frequently Asked Questions from <the module's name>" when it gave none.
 */
function resurrection_faq_page_title_text(string $module, ?string $given): string {
    if ($given !== null) {
        $title = translate_inline($given, 'module-' . $module);
        $clean = resurrection_faq_clean_text($title, RESURRECTION_FAQ_PAGE_TITLE_LENGTH * 2, true);
        return $clean ?? $given;
    }
    $rows = db_query('SELECT formalname FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module]);
    $name = trim(full_sanitize((string)($rows[0]['formalname'] ?? '')));
    if ($name === '') $name = $module;
    return sprintf(translate_inline('Frequently Asked Questions from %s', 'faq'), $name);
}
