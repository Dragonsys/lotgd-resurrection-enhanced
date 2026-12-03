<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/*
 * Staff lists as real tables (maintenance task 15; docs/UI-DESIGN-SPEC.md, "Admin tables"). A list has a caption and a
 * header row of <th scope="col"> cells; each body cell carries its column's name in data-label, which the stylesheet
 * shows above the value when a row becomes a card on a phone; a row's actions are named buttons and links in one
 * Actions column. The helpers return markup: the page prints it with rawoutput() and the values with output_notl(), as
 * before, so colour codes and escaping stay as each page had them.
 */

/** The text of a label, escaped once for an attribute or for markup. */
function resurrection_admin_text(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * A list's opening: the table, its caption and its header row.
 * @param string $caption the caption, already translated (plain text)
 * @param list<string|array{0: string, 1: string}> $columns each a plain label, or [label, href] for a column whose
 *        heading is a link (a sort); labels are already translated
 */
function resurrection_admin_table_open(string $caption, array $columns, string $class = ''): string {
    // The box scrolls, not the page, if a list must be wider than the screen; the table inside takes the box's width.
    $out = "<div class='rz-admin-scroll'><table class='rz-admin-table" . ($class !== '' ? ' ' . resurrection_admin_text($class) : '') . "'>"
        . "<caption>" . resurrection_admin_text($caption) . "</caption><thead><tr class='trhead'>";
    foreach ($columns as $column) {
        if (is_array($column)) {
            $out .= "<th scope='col'><a href=\"" . resurrection_admin_text($column[1]) . "\">" . resurrection_admin_text($column[0]) . "</a></th>";
        } else {
            $out .= "<th scope='col'>" . resurrection_admin_text($column) . "</th>";
        }
    }
    return $out . "</tr></thead><tbody>";
}

/** A body row's opening, in the game's zebra. */
function resurrection_admin_row(int $index, string $class = ''): string {
    return "<tr class='" . ($index % 2 ? 'trlight' : 'trdark') . ($class !== '' ? ' ' . resurrection_admin_text($class) : '') . "'>";
}

/** A body cell's opening, named for its column (the label shown above the value on a phone). */
function resurrection_admin_cell(string $label, string $class = ''): string {
    return "<td data-label=\"" . resurrection_admin_text($label) . "\"" . ($class !== '' ? " class='" . resurrection_admin_text($class) . "'>" : ">");
}

/** The Actions cell's opening: its buttons and links sit in one wrapping row. */
function resurrection_admin_actions(string $label): string {
    return resurrection_admin_cell($label, 'rz-row-actions') . "<div class='rz-actions'>";
}

/** The Actions cell's close. */
function resurrection_admin_actions_close(): string {
    return "</div></td>";
}

/** A group heading inside a list (one tbody a group): a header cell that spans the row. */
function resurrection_admin_group(string $name, int $columns): string {
    return "</tbody><tbody><tr class='rz-admin-group'><th scope='rowgroup' colspan='" . max(1, $columns) . "'>" . resurrection_admin_text($name) . "</th></tr>";
}

/** A list's close. */
function resurrection_admin_table_close(): string {
    return "</tbody></table></div>";
}

/**
 * Page links for a staff list: Previous, the page numbers around this one, and Next, each a link offered to the
 * navigation check. $link builds a page's address from its number.
 * @param callable(int): string $link
 */
function resurrection_admin_pager(int $page, int $pages, callable $link, string $label): string {
    if ($pages <= 1) return '';
    $out = "<nav class='rz-pager rz-admin-pager' aria-label=\"" . resurrection_admin_text($label) . "\">";
    $item = static function (string $text, ?string $href, bool $current = false): string {
        if ($href === null) return "<span class='button rz-pager-off' aria-disabled='true'>" . resurrection_admin_text($text) . "</span>";
        addnav('', $href);
        return "<a class='button" . ($current ? " rz-pager-current" : '') . "' href=\"" . resurrection_admin_text($href) . "\"" . ($current ? " aria-current='page'" : '') . ">" . resurrection_admin_text($text) . "</a>";
    };
    $out .= $item(translate_inline('Previous'), $page > 1 ? $link($page - 1) : null);
    $first = max(1, $page - 3);
    $last = min($pages, $page + 3);
    if ($first > 1) $out .= $item('1', $link(1)) . ($first > 2 ? "<span class='rz-pager-gap' aria-hidden='true'>&hellip;</span>" : '');
    for ($n = $first; $n <= $last; $n++) $out .= $item((string)$n, $link($n), $n === $page);
    if ($last < $pages) $out .= ($last < $pages - 1 ? "<span class='rz-pager-gap' aria-hidden='true'>&hellip;</span>" : '') . $item((string)$pages, $link($pages));
    $out .= $item(translate_inline('Next'), $page < $pages ? $link($page + 1) : null);
    return $out . "</nav>";
}
