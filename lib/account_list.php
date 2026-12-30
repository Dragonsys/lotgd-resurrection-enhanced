<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/admin_table.php';
/*
 * Accounts (user.php), maintenance task 15: the list opens on every account, most recently on first, a page at a time;
 * a search pages through every match; the search box is on the list only, and the account's other pages link back.
 */

/** The list's order when no sort is chosen: the most recently on first (lib/lookup_user.php ends every order on the ID). */
const RESURRECTION_ACCOUNT_LIST_ORDER = 'laston DESC';

/**
 * Accounts a page. Fifty rows are one short query, a desktop list a few screens long, and on a phone (a card a row)
 * about as far as anyone scrolls before searching instead; 1.1.2 showed up to 100 and refused more.
 */
const RESURRECTION_ACCOUNT_PAGE_SIZE = 50;

/** The list's sortable columns: the parameter value (lib/lookup_user.php's columns) and its heading. */
const RESURRECTION_ACCOUNT_SORTS = ['acctid' => 'Account ID', 'login' => 'Login', 'name' => 'Name', 'level' => 'Level',
    'laston' => 'Last on', 'gentimecount' => 'Page hits', 'lastip' => 'Last IP', 'uniqueid' => 'Browser ID', 'emailaddress' => 'Email'];

/**
 * An address of the list: the chosen sort, the search and the page, in that order, each only when it is set. Every
 * address the page prints is offered to the navigation check.
 */
function resurrection_account_list_link(string $sort, string $query, int $page): string {
    $parts = [];
    if ($sort !== '') $parts[] = 'sort=' . rawurlencode($sort);
    if ($query !== '') $parts[] = 'q=' . rawurlencode($query);
    if ($page > 1) $parts[] = 'page=' . $page;
    $link = 'staff/user.php' . ($parts !== [] ? '?' . implode('&', $parts) : '');
    addnav('', $link);
    return $link;
}

/** The search box, above the list only: its label beside the box, never over it. */
function resurrection_account_search_form(string $query, string $module): void {
    $action = 'staff/user.php?op=search' . $module;
    addnav('', $action);
    rawoutput("<form action='" . resurrection_admin_text($action) . "' method='POST' class='rz-admin-search' role='search'>"
        . "<label for='q'>" . resurrection_admin_text(translate_inline('Find accounts by name, login, account ID, email, IP or browser ID')) . "</label>"
        . "<span class='rz-admin-search-row'><input name='q' id='q' type='search' value=\"" . resurrection_admin_text($query) . "\">"
        . "<button type='submit' class='button'>" . resurrection_admin_text(translate_inline('Search')) . "</button></span></form>");
    rawoutput(resurrection_focus_marker('q'));
}

/** The way back to the list from an account's other pages (the ban form, the debug log, the edit page). */
function resurrection_account_back_link(): void {
    addnav('', 'staff/user.php');
    rawoutput("<p class='rz-admin-back'><a href='staff/user.php'>" . resurrection_admin_text(translate_inline('Back to Accounts')) . "</a></p>");
}

/** The line over the list: how many accounts it holds and which of them this page shows. */
function resurrection_account_list_summary(int $total, int $page, int $shown, string $query): string {
    $first = ($page - 1) * RESURRECTION_ACCOUNT_PAGE_SIZE + 1;
    $range = $shown > 0 ? sprintf_translate('%s to %s', $first, $first + $shown - 1) : '0';
    return $query === ''
        ? sprintf_translate('%s accounts, most recently on first. Showing %s.', $total, $range)
        : sprintf_translate('%s accounts match "%s". Showing %s.', $total, $query, $range);
}
