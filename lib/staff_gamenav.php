<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/**
 * The superuser links of an ordinary game page (Maintenance task 87, docs/MAINT87-20261214.md, issue #96).
 *
 * Until task 87 three pages carried their own copy of these links (the village, the Shades and the news). Now
 * page_footer() calls resurrection_staff_gamenav_add() once, before it builds the page's navs, and every ordinary game
 * page shows them to a staff member: a "Superuser" section with the links the account's flags allow, exactly as the
 * village always decided it:
 *
 * - Moderation (`moderate.php`): SU_EDIT_COMMENTS;
 * - Staff home (`superuser.php`): any flag that gives the Grotto (any flag outside SU_DOESNT_GIVE_GROTTO);
 * - New Day (`newday.php`): SU_INFINITE_DAYS.
 *
 * Where it stays off (resurrection_staff_gamenav_off() names the reason):
 *
 * - `signed-out`: nobody is signed in, or the account has no flag that gives one of the links;
 * - `operator`: an operator page, which reads no game data (resurrection_operator_frame());
 * - `staff`: a staff page, which has the staff shell's own navigation, or any page that called check_su_access() or
 *   superusernav() (an editor a module lets a player open included);
 * - `fight`: a fight, from its first screen to the one that shows its result: the battle screen is open
 *   ($resurrection_battle), a fight is stored for the player (`badguy`), or it is a graveyard round;
 * - `forced`: a page where the player must pick an option: an event in progress (`specialinc`), and any page that
 *   opts out through resurrection_staff_gamenav_opt_out() (the new day's questions do), a refusal page (its one way
 *   out) and the new day's and the resurrection's own pages (their Continue);
 * - `popup`: a module's popup window (popup_header()); popups end with popup_footer() and never reach page_footer(), so
 *   this is the rule a page that mixes the two meets. No page of the game is a popup since maintenance task 99.
 *
 * The links go through addnav(), so each is a nav the page allows and a hotkey is given as to any other link. A link
 * the page already has in its own "Superuser" section is not added twice. No setting, no table and no translated text
 * other than the three links' texts, in the `nav` schema, as before.
 */

/**
 * The links of the "Superuser" section for an account's flags, in order: [text with its hotkey, address]. The one place
 * that decides which flag sees which link.
 *
 * @return list<array{0: string, 1: string}>
 */
function resurrection_staff_gamenav_links(int $flags): array {
    $links = [];
    if (($flags & SU_EDIT_COMMENTS) !== 0) $links[] = [',?Moderation', 'staff/moderate.php'];
    if (($flags & ~SU_DOESNT_GIVE_GROTTO) !== 0) $links[] = ['X?`bStaff home`b', 'staff/superuser.php'];
    if (($flags & SU_INFINITE_DAYS) !== 0) $links[] = ['/?New Day', 'newday.php'];
    return $links;
}

/**
 * Marks this page as one that never shows the superuser links, and why: 'staff' (a staff page) or 'forced' (a page
 * where the player must pick an option). With no argument it reads the mark: '' or the reason. A page calls it before
 * page_footer(); superusernav() calls it for every staff page, and newday.php for the new day's questions.
 */
function resurrection_staff_gamenav_opt_out(string $why = ''): string {
    static $out = '';
    if ($why !== '') $out = $why;
    return $out;
}

/**
 * Why this page does not show the superuser links, or '' when it does: signed-out, operator, staff, fight, forced or
 * popup (the list above). The first that holds is named, in that order.
 */
function resurrection_staff_gamenav_off(): string {
    global $session, $resurrection_battle, $thispage_superuser_level, $resurrection_popup_page;
    if (empty($session['loggedin']) || empty($session['user']['loggedin']) ||
        resurrection_staff_gamenav_links((int)($session['user']['superuser'] ?? 0)) === []) return 'signed-out';
    if (function_exists('resurrection_operator_frame_active') && resurrection_operator_frame_active()) return 'operator';
    if (!empty($thispage_superuser_level) || resurrection_staff_gamenav_opt_out() === 'staff' ||
        (function_exists('resurrection_staff_shell_state') && resurrection_staff_shell_state() !== null)) return 'staff';
    if (!empty($resurrection_popup_page)) return 'popup';
    $stored = $session['user']['badguy'] ?? '';
    if (!empty($resurrection_battle) || !in_array($stored, ['', 'a:0:{}', null, false, []], true) ||
        \defined('RESURRECTION_GRAVEYARD_COMBAT')) return 'fight';
    // A refusal's page (its one way out) and the new day's and the resurrection's pages (their Continue) are forced too.
    if (($session['user']['specialinc'] ?? '') !== '' || resurrection_staff_gamenav_opt_out() === 'forced' ||
        \defined('RESURRECTION_REFUSAL_PRESENTATION') || \defined('RESURRECTION_NEWDAY_PRESENTATION') ||
        \defined('RESURRECTION_RAMIUS_PRESENTATION')) return 'forced';
    return '';
}

/**
 * Adds the "Superuser" section to the page being built, when the page is one that shows it. Called by page_footer()
 * once, before it builds the navs; returns whether the links were added.
 */
function resurrection_staff_gamenav_add(): bool {
    global $session, $navbysection;
    if (resurrection_staff_gamenav_off() !== '') return false;
    $links = resurrection_staff_gamenav_links((int)$session['user']['superuser']);
    $present = [];
    foreach (is_array($navbysection ?? null) && is_array($navbysection['Superuser'] ?? null) ? $navbysection['Superuser'] : [] as $nav) {
        if (is_array($nav) && isset($nav[1]) && is_string($nav[1])) $present[$nav[1]] = true;
    }
    $links = array_values(array_filter($links, static fn (array $link): bool => !isset($present[$link[1]])));
    if ($links === []) return false;
    tlschema('nav');
    addnav('Superuser');
    foreach ($links as [$text, $address]) addnav($text, $address);
    tlschema();
    return true;
}
