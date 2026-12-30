<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Http/Input.php';
require_once __DIR__ . '/../src/Security/Csrf.php';
require_once __DIR__ . '/../src/Security/AnonymousForm.php';

/** The settings row that holds the install's secret for anonymous form tokens (Maintenance task 2). */
const RESURRECTION_FORM_SECRET_SETTING = 'anon_form_secret';

/**
 * Refuse the request with 403 unless it is a POST with a valid form token (Maintenance task 2): a signed-in player's
 * session token, or, for a visitor who is not signed in, a valid anonymous token for $purpose whose cookie matches
 * (resurrection_csrf_anonymous()). An anonymous token never passes for a signed-in session, and a session token never
 * passes for a visitor who is not signed in. The refusal is resurrection_refuse_action()'s, as before.
 */
function resurrection_require_post(string $purpose = \Resurrection\Security\AnonymousForm::DEFAULT_PURPOSE): void {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $submitted = $_POST['csrf_token'] ?? null;
    if (resurrection_csrf_anonymous()) {
        if ($method !== 'POST' || !\Resurrection\Security\AnonymousForm::valid(resurrection_anonymous_form_secret(), $purpose, $submitted,
                $_COOKIE[\Resurrection\Security\AnonymousForm::COOKIE] ?? null, time())) {
            resurrection_refuse_action(403, 'Invalid form submission.');
        }
        return;
    }
    try {
        \Resurrection\Security\Csrf::requirePost($_SESSION, $method, $submitted);
    } catch (DomainException $error) {
        resurrection_refuse_action(403, 'Invalid form submission.');
    }
}

/**
 * Whether this request is a game page under forced navigation (Phase 6 task 22, R10): a signed-in player's page whose
 * address do_forced_nav() checked against the allowed navs (lib/forcednavigation.php), rendered in the game frame.
 * Not a page outside forced navigation (mail, MoTD, petitions, the translator, account.php, badnav.php,
 * a module that overrides it: resurrection_refuse_inline() answers those), not a page before lib/common.php (setup.php, account.php's token exchange), and not a
 * visitor signed out. newday.php is a game page too since Phase 6 task 27 (no dead ends): task 22 left its refusals
 * plain because the next request replays its questions with this session's tokens, but a plain page has no link to
 * make that next request, so its refusals answer in the frame with the way back to the new day.
 */
function resurrection_refusal_framed(): bool {
    global $session;
    return PHP_SAPI !== 'cli' && !empty($GLOBALS['resurrection_forced_nav_page']) && !headers_sent() &&
        function_exists('page_header') && function_exists('page_footer') &&
        !empty($session['loggedin']) && !empty($session['user']['acctid']);
}

/**
 * Refuse a form: the CSRF refusal (403) or a spent, stale or missing action token (409) (Phase 6 task 22, R10). The
 * status and the refusal stay as they were; nothing the form asked for is done. Outside a game page (see
 * resurrection_refusal_framed()) the answer is the plain text it always was.
 *
 * On a game page the answer is the game's frame, with the credits, one fixed message and a way out the player may
 * follow, so a refused action is never a dead end:
 * - 409: the request carried this session's CSRF token, so it came from this session's own page. The page shown is
 *   kept in place of the refused form, its nav (back to the village, or the Shades for the dead) joins the navs the
 *   last page allowed (a repeated press of a game's button leaves that game's page open), and the return page becomes
 *   that nav, so neither badnav.php nor a later sign-in sends the player back to the refused form. Nothing else about
 *   the player is written (saveuser() under RESURRECTION_REFUSAL_PRESENTATION).
 * - 403: the request may not come from this session at all, so it changes nothing, not even the navigation: the
 *   page is shown, never kept or saved, and its link goes to badnav.php, which shows the player's own last page
 *   again with this session's form tokens.
 *
 * $way, [label, address], replaces the 409's way back to the village (Phase 6 task 24, R11: a search pressed while a
 * fight is stored goes back to that fight).
 *
 * @param array{0: string, 1: string}|null $way
 */
function resurrection_refuse_action(int $status, string $plain, ?array $way = null): never {
    global $session, $output, $navbysection, $navsection, $baseaccount;
    http_response_code($status);
    header('Cache-Control: no-store');
    if (!resurrection_refusal_framed()) exit($plain);
    require_once __DIR__ . '/villagenav.php';
    if (!defined('RESURRECTION_REFUSAL_PRESENTATION')) define('RESURRECTION_REFUSAL_PRESENTATION', true);
    // Whatever the refused page began to print or offer is dropped: only the refusal and its way out remain, without
    // the battle screen of a round that was rolled back (Phase 6 task 27).
    $output = '';
    $GLOBALS['resurrection_battle'] = null;
    $navbysection = [];
    $navsection = '';
    $session['allowednavs'] = [];
    tlschema('refusal');
    page_header('That action has expired');
    output('`$That action has expired. Nothing was changed.`0');
    tlschema();
    if ($status === 403) {
        // Nothing of this session changes either: the sign-in's one fresh replay of the kept page stays available.
        if (!empty($_SESSION['kept_page_reissue'])) register_shutdown_function(static function (): void { $_SESSION['kept_page_reissue'] = true; });
        tlschema('refusal');
        addnav('Return to the game', 'badnav.php');
        tlschema();
        page_footer(false);
        exit; // page_footer() always exits; this states it for the never return type.
    }
    // The navs the last page allowed stay allowed (forced navigation emptied the session's copy for this request).
    require_once __DIR__ . '/../src/Security/NavigationState.php';
    try { $session['allowednavs'] = \Resurrection\Security\NavigationState::read($baseaccount['allowednavs'] ?? ''); }
    catch (DomainException $error) { $session['allowednavs'] = []; }
    if ($way !== null) {
        addnav($way[0], $way[1]);
        $session['user']['restorepage'] = $way[1];
    } else {
        villagenav();
        $session['user']['restorepage'] = !empty($session['user']['alive']) ? 'village.php' : 'shades.php';
    }
    page_footer();
    exit;
}

/**
 * Refuse a game page's request in the game's frame with one way out (Phase 6 task 24, R11): the forest's refusals
 * ("Forest combat unavailable" and the others) were plain text pages with no link, so a page the player came back to
 * (the new day's Continue, a kept page, a sign-in) could leave them nowhere to go. The status is unchanged, with
 * `Cache-Control: no-store`, and nothing the request asked for is done.
 *
 * On a game page (resurrection_refusal_framed()) the answer is the frame with $title, $message and one nav: $way,
 * [label, address], or the village (the Shades for the dead) without one. The page is kept, and the return page becomes
 * that nav, so badnav.php and a later sign-in lead to the way out. Only the navigation is written (saveuser() under
 * RESURRECTION_REFUSAL_PRESENTATION), so whatever the refused request changed in the session is never stored. Anywhere
 * else, or if the frame itself fails, the answer is $plain, as before.
 *
 * $kept, each [label, text], is what the player typed into the refused form, shown under the message read-only so it is
 * not lost (Maintenance task 4: a comment over the commentary limit; resurrection_refusal_kept()).
 *
 * $way may also be a list of ways, each [label, address], each a nav, the first the return page (maintenance task 110,
 * issue #95): a refusal with a way to put right what it refused and a way back.
 *
 * @param array{0: string, 1: string}|list<array{0: string, 1: string}>|null $way
 * @param list<array{0: string, 1: string}> $kept
 */
function resurrection_refuse_page(int $status, string $plain, string $title, string $message, ?array $way = null, array $kept = []): never {
    global $session, $output, $navbysection, $navsection;
    static $framing = false;
    http_response_code($status);
    header('Cache-Control: no-store');
    if ($framing || !resurrection_refusal_framed()) exit($plain);
    $framing = true;
    try {
        require_once __DIR__ . '/villagenav.php';
        if (!defined('RESURRECTION_REFUSAL_PRESENTATION')) define('RESURRECTION_REFUSAL_PRESENTATION', true);
        // Only the refusal and its way out: not what the page printed, nor the battle screen of a round that was rolled
        // back (Phase 6 task 27: a Dragon, graveyard or PvP round the database refused showed the round it undid).
        $output = '';
        $GLOBALS['resurrection_battle'] = null;
        $navbysection = [];
        $navsection = '';
        $session['allowednavs'] = [];
        page_header($title);
        output_notl('`$%s`0', translate_inline($message));
        resurrection_refusal_kept($kept);
        if ($way !== null) {
            $ways = is_array($way[0] ?? null) ? $way : [$way];
            foreach ($ways as $one) addnav($one[0], $one[1]);
            $session['user']['restorepage'] = $ways[0][1];
        } else {
            villagenav();
            $session['user']['restorepage'] = !empty($session['user']['alive']) ? 'village.php' : 'shades.php';
        }
        page_footer();
    } catch (Throwable) {
        // The frame could not be drawn: the plain answer, as before.
    }
    exit($plain);
}

/**
 * Refuse a request to a page outside forced navigation (mail.php, motd.php), in the game's frame. Maintenance task 4
 * did this in the pop-up's own frame, until maintenance task 99 (issue #97). Such a page runs outside forced
 * navigation, so resurrection_refuse_page() and resurrection_refuse_action() answer it with plain text and no link
 * (resurrection_refusal_framed()). Here the answer is page_header() and page_footer() of a page that keeps the navigation
 * of the page the player came from (RESURRECTION_NO_KEPT_PAGE and RESURRECTION_KEEP_GAME_NAVS, as mail.php defines them),
 * with the credits, $title, $message, what the player typed ($kept, as resurrection_refuse_page() shows it), one way
 * out, $way [label, address], a button in the page, and the way back of lib/inline_pages.php in the navs. The status is
 * unchanged, with `Cache-Control: no-store`, and nothing the request asked for is done; only the navigation is written
 * (saveuser() under RESURRECTION_REFUSAL_PRESENTATION). Without a signed-in player, outside such a page, or if the frame
 * itself fails, the answer is $plain.
 *
 * @param array{0: string, 1: string} $way
 * @param list<array{0: string, 1: string}> $kept
 */
function resurrection_refuse_inline(int $status, string $plain, string $title, string $message, array $way, array $kept = []): never {
    global $session, $output;
    static $framing = false;
    http_response_code($status);
    header('Cache-Control: no-store');
    if ($framing || PHP_SAPI === 'cli' || headers_sent() || !function_exists('page_header') || !function_exists('page_footer')
            || !defined('RESURRECTION_NO_KEPT_PAGE') || !defined('RESURRECTION_KEEP_GAME_NAVS')
            || empty($session['loggedin']) || empty($session['user']['acctid'])) exit($plain);
    $framing = true;
    try {
        require_once __DIR__ . '/inline_pages.php';
        if (!defined('RESURRECTION_REFUSAL_PRESENTATION')) define('RESURRECTION_REFUSAL_PRESENTATION', true);
        $output = '';
        $GLOBALS['resurrection_battle'] = null;
        page_header($title);
        output_notl('`$%s`0', translate_inline($message));
        resurrection_refusal_kept($kept);
        rawoutput('<p><a href="' . htmlspecialchars($way[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" class="' . resurrection_button_class(true) . '">'
            . htmlspecialchars(translate_inline($way[0]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a></p>');
        resurrection_way_back_navs();
        page_footer();
    } catch (Throwable) {
        // The frame could not be drawn: the plain answer.
    }
    exit($plain);
}

/**
 * The refusal of the pop-up pages, as it was named until maintenance task 99: the same as resurrection_refuse_inline(),
 * kept so a module that calls it keeps working.
 *
 * @deprecated Use resurrection_refuse_inline().
 * @param array{0: string, 1: string} $way
 * @param list<array{0: string, 1: string}> $kept
 */
function resurrection_refuse_popup(int $status, string $plain, string $title, string $message, array $way, array $kept = []): never {
    resurrection_refuse_inline($status, $plain, $title, $message, $way, $kept);
}

/**
 * What the player typed into a refused form, so it is not lost (Maintenance task 4): each [label, text] as a labelled
 * read-only text box, escaped, which the player can copy from and send again once the wait is over.
 *
 * @param list<array{0: string, 1: string}> $kept
 */
function resurrection_refusal_kept(array $kept): void {
    foreach ($kept as $index => [$label, $text]) {
        $id = 'rz-kept-' . $index;
        rawoutput('<p><label for="' . $id . '">' . htmlspecialchars(translate_inline($label), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</label><br>'
            // The newline after the tag is the one HTML drops there, so a text that starts with a line break keeps it.
            . '<textarea id="' . $id . '" readonly rows="4" cols="60">' . "\n" . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</textarea></p>');
    }
}

/**
 * The hidden form token field (Maintenance task 2): the session's token for a signed-in player, as before, and for a
 * visitor who is not signed in the anonymous token for $purpose (resurrection_anonymous_form_field()). A form an
 * anonymous visitor can get names its purpose, and its POST checks the same one (resurrection_require_post($purpose)).
 */
function resurrection_csrf_field(string $purpose = \Resurrection\Security\AnonymousForm::DEFAULT_PURPOSE): string {
    if (resurrection_csrf_anonymous()) return resurrection_anonymous_form_field($purpose);
    return \Resurrection\Security\Csrf::field($_SESSION);
}

/**
 * Whether this request's forms use the anonymous token: a game page (lib/common.php started the game's session handling,
 * resurrection_start_session()) for a visitor who is not signed in. setup.php's own session, and code that never
 * started the game's session, keep the session token.
 */
function resurrection_csrf_anonymous(): bool {
    global $session;
    return !empty($GLOBALS['resurrection_game_session']) && empty($session['loggedin']);
}

/**
 * The install's secret for anonymous form tokens: 64 hex characters (32 random bytes), from the settings table, read
 * once per request. The install makes it, and upgrades/0004-anonymous-form-secret.php makes it for an install from
 * before. A missing or damaged one stops the request: no form can be signed or checked without it. It is never shown,
 * logged or kept.
 */
function resurrection_anonymous_form_secret(): string {
    static $secret = null;
    if ($secret === null) {
        $rows = db_query('SELECT value FROM ' . db_prefix('settings') . ' WHERE setting=?', true, [RESURRECTION_FORM_SECRET_SETTING]);
        $value = is_array($rows) ? ($rows[0]['value'] ?? null) : null;
        if (!\Resurrection\Security\AnonymousForm::validSecret($value)) throw new RuntimeException('The anonymous form secret is missing or damaged.');
        $secret = $value;
    }
    return $secret;
}

/**
 * This request's anonymous form nonce: the visitor's cookie when it has a nonce's shape, so that every open form of
 * the visit stays valid (two tabs), else a new one. The cookie is sent with it on the first form of the request, with a
 * fresh two-hour life, HttpOnly, SameSite=Lax, on `/`, and Secure as the session cookie is.
 */
function resurrection_anonymous_form_nonce(): string {
    $name = \Resurrection\Security\AnonymousForm::COOKIE;
    if (!empty($GLOBALS['resurrection_anonymous_form_sent']) && \Resurrection\Security\AnonymousForm::validNonce($_COOKIE[$name] ?? null)) return $_COOKIE[$name];
    $nonce = \Resurrection\Security\AnonymousForm::validNonce($_COOKIE[$name] ?? null) ? $_COOKIE[$name] : \Resurrection\Security\AnonymousForm::nonce();
    if (!headers_sent()) {
        $cookie = session_get_cookie_params();
        setcookie($name, $nonce, ['expires' => time() + \Resurrection\Security\AnonymousForm::LIFETIME, 'path' => '/', 'domain' => $cookie['domain'],
            'secure' => $cookie['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    $_COOKIE[$name] = $nonce;
    $GLOBALS['resurrection_anonymous_form_sent'] = true;
    return $nonce;
}

/** The anonymous token's hidden field for a form of this purpose. */
function resurrection_anonymous_form_field(string $purpose): string {
    $token = \Resurrection\Security\AnonymousForm::token(resurrection_anonymous_form_secret(), $purpose, resurrection_anonymous_form_nonce(), time());
    // The token is hex by construction (AnonymousForm::token() accepts only a nonce of the cookie's shape). It is escaped
    // all the same, like every other value written into an attribute.
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
}

/**
 * Start the game's session handling (lib/common.php; Maintenance task 2). The settings are as before: strict mode, cookies
 * only, a browser-session cookie on `/`, HttpOnly, SameSite=Lax, Secure when the request is HTTPS.
 *
 * A request that carries the session cookie resumes its session exactly as before. A request without it runs on an
 * in-memory `$_SESSION`: no session is started, no session cookie is sent and no file is made. PHP's cache headers
 * for a session are sent all the same (resurrection_session_cache_headers()), so a page caches as it always did. The
 * real session starts only when the request creates state a later request needs (resurrection_session_keep()).
 */
function resurrection_start_session(): void {
    $GLOBALS['resurrection_game_session'] = true;
    if (session_status() === PHP_SESSION_ACTIVE) { return; }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/',
        'secure' => ($_SERVER['HTTPS'] ?? '') === 'on',
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    if (resurrection_session_cookie_sent()) {
        session_start();
        return;
    }
    $GLOBALS['resurrection_session_deferred'] = true;
    resurrection_session_cache_headers();
    $_SESSION = [];
}

/** Whether the request carries the session cookie (a string, as PHP reads it). */
function resurrection_session_cookie_sent(): bool {
    return is_string($_COOKIE[session_name()] ?? null);
}

/** Whether this request runs on the in-memory session: the game put the real one off and has not started it. */
function resurrection_session_deferred(): bool {
    return !empty($GLOBALS['resurrection_session_deferred']) && session_status() !== PHP_SESSION_ACTIVE;
}

/**
 * The request has made state a later request needs (a sign-in and its rotation, an account grant, a carried message
 * from a sign-in POST, a ban's message): start the real session now if it was put off. It gets a new ID (strict mode,
 * and the request carried no session cookie), the in-memory state is carried into it, and `$_SESSION['session']` stays
 * the same reference, so lib/common.php's `$session` is intact. The cache headers were sent when the request began
 * (resurrection_start_session()) and a page may have replaced them since (account.php's `Cache-Control: no-store`), so
 * this start sends none. A request that already has its session, or one that never starts one (webcron.php, cron.php),
 * is left as it is.
 * @return bool whether a session is open now (false only where the game keeps none, as in webcron.php and cron.php)
 */
function resurrection_session_keep(): bool {
    if (resurrection_session_deferred()) {
        if (headers_sent()) throw new RuntimeException('Unable to start session.');
        $state = $_SESSION;
        if (!session_start(['cache_limiter' => ''])) throw new RuntimeException('Unable to start session.');
        $_SESSION = $state;
        $GLOBALS['resurrection_session_deferred'] = false;
    }
    return session_status() === PHP_SESSION_ACTIVE;
}

/**
 * The cache headers PHP's session module sends when a session starts (session.cache_limiter, session.cache_expire),
 * for a request whose session is put off, so that a page with or without a session file caches alike. nocache (PHP's
 * default): Expires in the past, Cache-Control: no-store, no-cache, must-revalidate, and Pragma: no-cache.
 */
function resurrection_session_cache_headers(): void {
    if (headers_sent()) return;
    $limiter = strtolower((string)session_cache_limiter());
    $age = (int)session_cache_expire() * 60;
    $modified = static function (): void {
        $file = $_SERVER['SCRIPT_FILENAME'] ?? '';
        $time = is_string($file) && $file !== '' ? @filemtime($file) : false;
        if ($time !== false) header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $time) . ' GMT');
    };
    if ($limiter === 'nocache') {
        header('Expires: Thu, 19 Nov 1981 08:52:00 GMT');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
    } elseif ($limiter === 'private' || $limiter === 'private_no_expire') {
        if ($limiter === 'private') header('Expires: Thu, 19 Nov 1981 08:52:00 GMT');
        header('Cache-Control: private, max-age=' . $age);
        $modified();
    } elseif ($limiter === 'public') {
        header('Expires: ' . gmdate('D, d M Y H:i:s', time() + $age) . ' GMT');
        header('Cache-Control: public, max-age=' . $age);
        $modified();
    }
}

/**
 * A new session ID and a new CSRF token (sign-in, a privilege or password change, an account grant). A session that
 * was put off starts now (resurrection_session_keep()), which gives it a new ID; an open one is regenerated and its
 * old file deleted.
 */
function resurrection_rotate_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (!session_regenerate_id(true)) { throw new RuntimeException('Unable to renew session.'); }
    } elseif (!resurrection_session_keep()) {
        throw new RuntimeException('Unable to renew session.');
    }
    unset($_SESSION['csrf']);
    \Resurrection\Security\Csrf::token($_SESSION);
}

/**
 * The player ID (the lgi cookie, matched by ID bans) for this request: the cookie when it has the generated format,
 * 32 hex characters (1.1.2's md5(microtime()), this branch's random bytes); otherwise the stored ID when it has, else
 * a new one. Either of those is sent back as the cookie.
 * @return array{0: string, 1: bool} the ID, and whether to send the cookie
 */
function resurrection_player_id(mixed $cookie, mixed $stored): array {
    $valid = static fn(mixed $id): bool => is_string($id) && strlen($id) === 32 && ctype_xdigit($id);
    if ($valid($cookie)) { return [$cookie, false]; }
    return [$valid($stored) ? $stored : bin2hex(random_bytes(16)), true];
}

/**
 * End the session (sign-out, the time-out, a stale or missing account, a deleted character, a paid inn room): its
 * state is emptied, its cookie expired and its file deleted. Without an open session (one put off, Maintenance task 2)
 * there is no file to delete: the state is emptied, and the cookie is expired only if the request carried one.
 */
function resurrection_end_session(): void {
    $_SESSION = [];
    $open = session_status() === PHP_SESSION_ACTIVE;
    if ($open || resurrection_session_cookie_sent()) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600, 'path' => $cookie['path'], 'domain' => $cookie['domain'],
            'secure' => $cookie['secure'], 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
    if ($open) session_destroy();
}
