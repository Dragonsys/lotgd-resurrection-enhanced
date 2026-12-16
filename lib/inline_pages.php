<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/**
 * The pages that were pop-up windows, now pages of the game (Maintenance task 99, docs/MAINT99-20261215.md, issue #97).
 *
 * Ye Olde Mail, the Message of the Day and Petition for Help with its F.A.Q. open in the game's own window, in the middle
 * column, as the Privacy Policy does (privacy.php, maintenance task 67): outside forced navigation (OVERRIDE_FORCED_NAV),
 * keeping no kept page (RESURRECTION_NO_KEPT_PAGE) and leaving the allowed navigation of the page the player came from as
 * it was (RESURRECTION_KEEP_GAME_NAVS, read by page_footer()). The Translator Tool is the same kind of page in the staff
 * frame. Every one of them ends with its way back, from resurrection_way_back_navs():
 *
 * - Return to the game: badnav.php, which shows the page the player left again, its links working, whatever it was (a
 *   fight and a forced choice included, so such a page is never left). When the page they left is the forest, the village
 *   or the shades, and nothing keeps them there, the same link is named for it: Return to the Forest, Return to the
 *   Village, Return to the Shades;
 * - Return to the Village or Return to the Shades, when the page the player left (a shop, an inn, a forest event that
 *   can be left) allowed that very link and no fight or event is in progress. The link is that page's own nav, exactly
 *   as it allowed it, so following it is no bad nav and nothing is added to the allowed navigation. A fight or a forced
 *   page allows neither, so it offers neither: its only way back is Return to the game.
 *
 * The page the player left is the account's restore page (the last page outside forced navigation), as the account was
 * when the request began.
 *
 * A visitor who is not signed in has no page to return to: the way back is the login page.
 */

/** The pages a way back may name, in order: the page's address and the link's text. */
const RESURRECTION_WAY_BACK_PAGES = ['forest.php' => 'Return to the Forest', 'village.php' => 'Return to the Village', 'shades.php' => 'Return to the Shades'];

/**
 * Whether the page the player came from can be left for another game page: no fight is stored for the account and no
 * event waits for a choice. The account is the one the page began with ($baseaccount, read before anything changed it).
 */
function resurrection_way_back_free(): bool {
    global $baseaccount;
    $account = is_array($baseaccount ?? null) ? $baseaccount : [];
    if (!in_array($account['badguy'] ?? '', ['', 'a:0:{}', null, false, []], true)) return false;
    return (string)($account['specialinc'] ?? '') === '';
}

/**
 * The game pages the page the player came from allowed: [script => the nav exactly as that page allowed it
 * ("village.php?c=12-103045")], for the pages of RESURRECTION_WAY_BACK_PAGES. Empty for a visitor who is not signed in,
 * for a fight or a forced choice, and for a page that allowed none of them (a forced page allows nothing but its own
 * choices). The account is the one the request began with ($baseaccount).
 *
 * @return array<string, string>
 */
function resurrection_way_back_found(): array {
    global $session, $baseaccount;
    if (empty($session['loggedin']) || empty($session['user']['acctid']) || !is_array($baseaccount ?? null)) return [];
    if (!resurrection_way_back_free()) return [];
    require_once __DIR__ . '/../src/Security/NavigationState.php';
    try { $allowed = \Resurrection\Security\NavigationState::read($baseaccount['allowednavs'] ?? ''); }
    catch (\DomainException $error) { return []; }
    $found = [];
    foreach (array_keys($allowed) as $nav) {
        if (preg_match('/\A(forest|village|shades)\.php(?:\?c=[0-9]+-[0-9]{6})?\z/', (string)$nav, $match) === 1) {
            $found[$match[1] . '.php'] ??= (string)$nav;
        }
    }
    return $found;
}

/**
 * The page the player left, as the way back names it: the script of the account's restore page when it is one of
 * RESURRECTION_WAY_BACK_PAGES and that page can be left (it allowed a link to the village, the forest or the shades),
 * else ''.
 */
function resurrection_way_back_left(): string {
    global $baseaccount;
    if (resurrection_way_back_found() === []) return '';
    $left = strtolower((string)strtok((string)($baseaccount['restorepage'] ?? ''), '?'));
    return isset(RESURRECTION_WAY_BACK_PAGES[$left]) ? $left : '';
}

/**
 * The other named pages the player may return to from here: each [link text, the page's nav exactly as the page they came
 * from allowed it], the Village and the Shades only (the Forest has no link of its own on its pages: the page itself is
 * what Return to the game shows). Empty for a visitor who is not signed in, for a fight or a forced choice, for the page
 * they left itself, and for a page that allowed neither.
 *
 * @return list<array{0: string, 1: string}>
 */
function resurrection_way_back_named(): array {
    $found = resurrection_way_back_found();
    $left = resurrection_way_back_left();
    $named = [];
    foreach (RESURRECTION_WAY_BACK_PAGES as $page => $text) {
        if ($page === 'forest.php' || $page === $left || !isset($found[$page])) continue;
        $named[] = [$text, $found[$page]];
    }
    return $named;
}

/**
 * Adds the way back to the page being built: Return to the game (named for the page left where that is the forest, the
 * village or the shades) and the other named pages the page the player left allowed, or the login page for a visitor.
 * Call it once, after the page's own content and before page_footer(). A named page is a link to the very nav the page
 * left allowed, drawn as a navigation item without a hotkey, added as raw navigation (the game's navitem template part),
 * so the allowed navigation is not touched.
 */
function resurrection_way_back_navs(): void {
    global $session;
    tlschema('nav');
    if (empty($session['loggedin']) || empty($session['user']['acctid'])) {
        addnav('Login Page', 'index.php');
        tlschema();
        return;
    }
    $left = resurrection_way_back_left();
    addnav($left === '' ? 'Return to the game' : RESURRECTION_WAY_BACK_PAGES[$left], 'badnav.php');
    foreach (resurrection_way_back_named() as [$text, $nav]) {
        $label = htmlspecialchars(translate_inline($text, 'nav'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $link = htmlspecialchars($nav, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        addnav(templatereplace('navitem', ['text' => $label, 'link' => $link, 'accesskey' => '', 'key' => '', 'popup' => '']), '!!!addraw!!!', true);
    }
    tlschema();
}
