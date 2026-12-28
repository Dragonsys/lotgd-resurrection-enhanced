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

/**
 * What a module's own cell holds on the Modules page, as every module row shows it: the name in bold with its version
 * beside it, the module's short name in a note under it and, when it has one, its description under that. Every value is
 * plain text and is escaped here; none of it goes through the colour codes. (The installed rows print the name and
 * description of a module that is loaded through output_notl() so that a module's own colour codes keep working; this
 * is the same markup for text that must not be read as codes, such as what the compatible list says about a module.)
 */
function resurrection_admin_module_cell(string $name, string $version, string $short, string $description = ''): string {
    return "<b>" . resurrection_admin_text($name) . "</b> " . resurrection_admin_text($version)
        . "<br><span class='rz-cell-note'>" . resurrection_admin_text($short) . "</span>"
        . ($description !== '' ? "<br>" . resurrection_admin_text($description) : '');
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

/**
 * A list's filter (maintenance task 16; the bans' spans of task 15): a row of chips, each a link to an address the list
 * always answered, the chosen one marked by aria-current. Every chip is offered to the navigation check.
 * @param list<array{0: string, 1: string, 2: bool}> $chips [label, address, chosen], labels already translated
 */
function resurrection_admin_filter(string $name, string $label, array $chips): string {
    $out = "<nav class='rz-filter' aria-label=\"" . resurrection_admin_text($name) . "\"><span class='rz-filter-label' aria-hidden='true'>"
        . resurrection_admin_text($label) . "</span>";
    foreach ($chips as [$text, $href, $chosen]) {
        addnav('', $href);
        $out .= "<a class='rz-filter-chip' href=\"" . resurrection_admin_text($href) . "\"" . ($chosen ? " aria-current='true'" : '') . ">"
            . resurrection_admin_text($text) . "</a>";
    }
    return $out . "</nav>";
}

/** A link among a row's actions, offered to the navigation check. */
function resurrection_admin_link(string $label, string $href): string {
    addnav('', $href);
    return "<a href=\"" . resurrection_admin_text($href) . "\">" . resurrection_admin_text($label) . "</a>";
}

/**
 * A POST button among a row's actions: its form carries $fields (the CSRF and intent fields the page's write checks).
 * The action is offered to the navigation check. Maintenance task 20: it no longer asks in the browser (its fourth
 * argument, a data-rz-confirm question, is gone); a one-way action asks on a page from the server instead, through
 * resurrection_staff_question() in its handler.
 */
function resurrection_admin_post(string $label, string $url, string $fields): string {
    addnav('', $url);
    return "<form method='POST' action=\"" . resurrection_admin_text($url) . "\">" . $fields . "<button type='submit'>"
        . resurrection_admin_text($label) . "</button></form>";
}

/**
 * Maintenance task 20 (docs/MAINT20-20261204.md; docs/UI-DESIGN-SPEC.md, "Staff screens"): a one-way staff action asks
 * on a page from the server, and nowhere else. The action's handler calls this once it has checked the request (its CSRF
 * token, and its one-use intent, spent, where the action has one) and before it changes anything.
 *
 * - The answer to the question, the same POST with confirmed=1, returns here, and the action goes on.
 * - Any other request (the first press of the button) shows the question and ends the page: nothing has changed. The
 *   question names the thing ($thing) and says what is lost ($lines, plain text, a paragraph each). Its button, named for
 *   what it does ($button), posts back to $url with $hidden (the action's own fields, as the button posted them), a fresh
 *   CSRF token, a fresh one-use intent for the same action and state where the action has one ($intent, [scope,
 *   context]), and confirmed=1; Cancel, beside it, is a link back to $back, where the staff member was.
 * - A confirmed value other than 1 is refused (400), with the way back, before anything changes.
 *
 * $title is the page's title for the refusal; $popup draws the question on a page outside forced navigation that keeps the
 * navigation of the page the player came from (the Message of the day, a page of the game since maintenance task 99; it was
 * a pop-up window), with its way back. The parameter keeps its old name. $choice is HTML for a choice the answer carries,
 * made by the caller from its own fixed text (Ironman mode's new character asks whether it is an Ironman, maintenance task
 * 151), placed in the form above its buttons.
 * @param list<string> $lines
 * @param array{0: string, 1: string}|null $intent
 * @param array<string, string> $hidden
 */
function resurrection_staff_question(string $url, string $title, string $question, string $thing, array $lines, string $button, string $back,
    ?array $intent = null, array $hidden = [], bool $popup = false, string $choice = ''): void {
    if (array_key_exists('confirmed', $_POST)) {
        if ($_POST['confirmed'] === '1') return;
        $way = [translate_inline('Go back'), $back];
        if ($popup) resurrection_refuse_inline(400, 'Invalid request.', $title, 'That answer is not one the question offered. Nothing was changed.', $way);
        resurrection_refuse_page(400, 'Invalid request.', $title, 'That answer is not one the question offered. Nothing was changed.', $way);
    }
    addnav('', $url);
    addnav('', $back);
    $fields = $intent === null ? resurrection_csrf_field() : resurrection_action_fields($intent[0], $intent[1]);
    foreach ($hidden as $name => $value) {
        $fields .= "<input type='hidden' name=\"" . resurrection_admin_text($name) . "\" value=\"" . resurrection_admin_text($value) . "\">";
    }
    $out = "<section class='rz-module-confirm rz-staff-question' aria-labelledby='rz-staff-question-title'><h2 id='rz-staff-question-title'>"
        . resurrection_admin_text($question) . "</h2><p class='rz-module-confirm-name'><strong>" . resurrection_admin_text($thing) . "</strong></p>";
    foreach ($lines as $line) $out .= "<p>" . resurrection_admin_text($line) . "</p>";
    $out .= "<form action=\"" . resurrection_admin_text($url) . "\" method='POST' class='rz-module-confirm-form'>" . $fields
        . $choice . "<input type='hidden' name='confirmed' value='1'><button type='submit' class='button'>" . resurrection_admin_text($button) . "</button> "
        . "<a class='button' href=\"" . resurrection_admin_text($back) . "\">" . resurrection_admin_text(translate_inline('Cancel')) . "</a></form></section>";
    rawoutput($out);
    if ($popup) {
        require_once __DIR__ . '/inline_pages.php';
        resurrection_way_back_navs();
    }
    page_footer();
}

/** Why a row has no button for an action (an active mount cannot be deleted): said in the row, in words. */
function resurrection_admin_note(string $text): string {
    return "<span class='rz-action-note'>" . resurrection_admin_text($text) . "</span>";
}

/** An empty list's one row, in words. */
function resurrection_admin_empty(string $text, int $columns): string {
    return resurrection_admin_row(0) . "<td colspan='" . max(1, $columns) . "' class='rz-admin-empty'>" . resurrection_admin_text($text) . "</td></tr>";
}

/** The line over a list (.rz-admin-summary): its count in words and which rows are shown. */
function resurrection_admin_summary(string $text): string {
    return "<p class='rz-admin-summary'>" . resurrection_admin_text($text) . "</p>";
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
