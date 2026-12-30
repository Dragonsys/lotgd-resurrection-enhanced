<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The maintenance switch (maintenance task 148, issue #230, docs/MAINT148-20261223.md). Staff close the game from Game,
 * Maintenance mode (configuration.php?op=maintenance), and while it is closed lib/common.php answers every page with the
 * "Down for Maintenance" page the game already shows while an upgrade or a game reset is under way, except for staff who
 * manage modules (SU_MANAGE_MODULES) and top administrators (SU_MEGAUSER), who use the game as usual and see a reminder
 * on every page. It replaces the old serversuspend module.
 *
 * The switch is one settings row, maintenance_closed, 1 while the game is closed and 0 otherwise (upgrade step
 * 0024-maintenance-switch). An optional short message for the page is kept in the game_texts table under
 * maintenance_text, as the Game List's description is. The row is read from the settings the request already loaded,
 * never through getsetting(), so reading it never stores anything.
 *
 * Signing in must keep working for the staff who may get through, so login.php is not turned away here. It lets a
 * request pass when it is a sign-in (a POST) or comes from someone already signed in (to sign out), and then sends the
 * account back to the home page with a short message, after the password is checked, when it is not one of the staff
 * allowed through. The home page is the visitors' sign-in screen: while the game is closed it keeps its layout, shows the
 * maintenance text in place of its welcome and hides the way to create a character (home.php). The page's retry link is a
 * fixed address, never taken from the request.
 */

/** The settings row that closes the game: 1 while it is closed. */
const RESURRECTION_MAINTENANCE_SETTING = 'maintenance_closed';

/** The game_texts row that holds the message on the page. */
const RESURRECTION_MAINTENANCE_TEXT = 'maintenance_text';

/** The longest message, in characters. */
const RESURRECTION_MAINTENANCE_MESSAGE_MAX = 200;

/** The seconds the page tells a browser or a search engine to wait before trying again (Retry-After). */
const RESURRECTION_MAINTENANCE_RETRY_AFTER = 300;

/** The page's heading and its one-sentence explanation, which the home page shows in place of its welcome while the game is closed. */
const RESURRECTION_MAINTENANCE_HEADING = 'Down for Maintenance';
const RESURRECTION_MAINTENANCE_EXPLANATION = 'The game is down for maintenance. Please check back in a little while.';

/** What the sign-in card says while the game is closed, and what a player who signs in anyway is told. */
const RESURRECTION_MAINTENANCE_STAFF_ONLY = 'Only staff can sign in while the game is down for maintenance.';

/** Where the page's "Try again" link goes: the home page, which sends a signed-in player on to the page they were on. */
const RESURRECTION_MAINTENANCE_RETRY_ADDRESS = 'home.php';

/** Whether the game is closed for maintenance. Reads the loaded settings and never writes. */
function resurrection_maintenance_closed(): bool {
    global $settings;
    if (!is_array($settings)) loadsettings();
    return is_array($settings) && (string)($settings[RESURRECTION_MAINTENANCE_SETTING] ?? '0') === '1';
}

/** Whether an account with these staff flags may use the game while it is closed. */
function resurrection_maintenance_staff(int $superuser): bool {
    return ($superuser & (SU_MANAGE_MODULES | SU_MEGAUSER)) !== 0;
}

/**
 * Whether a request is turned away with the Down for Maintenance page: the game is closed, and the request is not from
 * signed-in staff who may get through, and is not login.php's own business (a sign-in, or a signed-in player signing
 * out), which refuses a sign-in of anyone else itself.
 */
function resurrection_maintenance_blocks(bool $closed, string $script, string $method, bool $signedIn, int $superuser): bool {
    if (!$closed) return false;
    if ($signedIn && resurrection_maintenance_staff($superuser)) return false;
    if ($script === 'login.php' && ($method === 'POST' || $signedIn)) return false;
    // The home page is the sign-in screen: a visitor sees it with the maintenance text in place of the welcome (home.php draws that).
    if ($script === 'home.php' && !$signedIn) return false;
    return true;
}

/** The message as it is stored: one line, with the white space in it and around it squeezed. */
function resurrection_maintenance_clean(mixed $raw): string {
    $text = is_scalar($raw) ? (string)$raw : '';
    $squeezed = preg_replace('/\s+/u', ' ', $text);
    return trim($squeezed ?? $text);
}

/** Why a cleaned message cannot be kept, or null when it can: plain text, at most 200 characters. */
function resurrection_maintenance_message_problem(string $message): ?string {
    if ($message === '') return null;
    if (!mb_check_encoding($message, 'UTF-8') || preg_match('/[\x00-\x1F\x7F-\x9F]/u', $message) === 1
        || preg_match('/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $message) === 1) return 'The message has to be plain text.';
    if (mb_strlen($message, 'UTF-8') > RESURRECTION_MAINTENANCE_MESSAGE_MAX) return 'The message is longer than ' . RESURRECTION_MAINTENANCE_MESSAGE_MAX . ' characters.';
    return null;
}

/** The message staff left for the page, or an empty string. */
function resurrection_maintenance_message(): string {
    $rows = db_query('SELECT value FROM ' . db_prefix('game_texts') . ' WHERE name=?', true, [RESURRECTION_MAINTENANCE_TEXT]);
    if ($rows === []) return '';
    $message = resurrection_maintenance_clean((string)$rows[0]['value']);
    return resurrection_maintenance_message_problem($message) === null ? $message : '';
}

/** The page's "Try again" link: a fixed address, written out as HTML text, never built from the request. */
function resurrection_maintenance_retry_link(): string {
    $label = function_exists('translate_inline') && defined('LANGUAGE') ? translate_inline('Try again', 'common') : 'Try again';
    return '<a href="' . htmlspecialchars(RESURRECTION_MAINTENANCE_RETRY_ADDRESS, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
        . htmlspecialchars((string)$label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a>';
}

/** The 503 status with Retry-After that every closed answer carries, and the header that keeps it out of any cache. */
function resurrection_maintenance_send_headers(): void {
    if (headers_sent()) return;
    http_response_code(503);
    header('Retry-After: ' . RESURRECTION_MAINTENANCE_RETRY_AFTER);
    header('Cache-Control: no-store');
}

/** The staff's note as a paragraph (escaped), or an empty string when they left none: the one place both closed screens read it. */
function resurrection_maintenance_message_html(): string {
    $message = resurrection_maintenance_message();
    if ($message === '') return '';
    return '<p class="rz-closed-message"><strong>' . htmlspecialchars((string)translate_inline('From the staff:', 'common'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '</strong> ' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
}

/**
 * What the home page shows in place of its headline and welcome while the game is closed: the heading, the explanation and
 * the staff's note, as the Down for Maintenance page words them. Both are HTML, escaped.
 *
 * @return array{headline: string, text: string}
 */
function resurrection_maintenance_home_text(): array {
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return [
        'headline' => $h((string)translate_inline(RESURRECTION_MAINTENANCE_HEADING)),
        'text' => '<p>' . $h((string)translate_inline(RESURRECTION_MAINTENANCE_EXPLANATION)) . '</p>' . resurrection_maintenance_message_html(),
    ];
}

/**
 * The Down for Maintenance page, up to the footer: the 503 status with Retry-After, a short message, the staff's note when
 * they left one and the retry link. A visitor's way in for staff is the home page's sign-in card, which the retry link goes to.
 */
function resurrection_maintenance_page(): void {
    resurrection_maintenance_send_headers();
    page_header(RESURRECTION_MAINTENANCE_HEADING);
    output('`#' . RESURRECTION_MAINTENANCE_EXPLANATION . "`n`n");
    rawoutput(resurrection_maintenance_message_html());
    rawoutput('<p class="rz-closed-retry">' . resurrection_maintenance_retry_link() . '</p>');
}

/**
 * Ends a request with the Down for Maintenance page (the home page's Privacy Policy, while the game is closed).
 */
function resurrection_maintenance_refuse(): never {
    resurrection_maintenance_page();
    if (!defined('NO_SAVE_USER')) define('NO_SAVE_USER', true);
    page_footer();
    exit;
}

/**
 * The reminder staff see at the top of every page while the game is closed: nothing while it is open, for anyone who
 * is not staff allowed through, or where the settings are not loaded (the pages that run without a database).
 */
function resurrection_maintenance_notice(): string {
    global $settings, $session;
    if (!is_array($settings) || (string)($settings[RESURRECTION_MAINTENANCE_SETTING] ?? '0') !== '1') return '';
    if (empty($session['user']['loggedin']) || !resurrection_maintenance_staff((int)($session['user']['superuser'] ?? 0))) return '';
    return '<div class="rz-closed-notice" role="status"><strong>The game is closed for maintenance.</strong> Players see the Down for Maintenance page, '
        . 'and only staff who manage modules can sign in. Open it again under Game, Maintenance mode in the staff menu.</div>';
}

/** The action token's context: whether the game is closed and the message as stored, so a form shown before a change is refused. */
function resurrection_maintenance_context(): string {
    return hash('sha256', json_encode([resurrection_maintenance_closed(), resurrection_maintenance_message()], JSON_THROW_ON_ERROR));
}

/**
 * The page's change (configuration.php?op=maintenance_save): a POST with the CSRF token and a one-use action token bound
 * to the state the page showed. The button pressed is the action: close, open (which also removes the message) or message
 * (the message alone, while the game is closed). Closing is refused for an account the closed game would shut out. Each
 * change is a game log line. Nothing is stored when the message is refused.
 *
 * @return array{0: string, 1: bool, 2: ?string} the line to show, whether it is a refusal, and the message to show again after a refusal
 */
function resurrection_maintenance_admin_handle(): array {
    global $session;
    resurrection_consume_action('maintenance-mode', resurrection_maintenance_context());
    $action = is_scalar($_POST['action'] ?? null) ? (string)$_POST['action'] : '';
    if (!in_array($action, ['close', 'open', 'message'], true)) throw new InvalidArgumentException('Unknown action.');
    $closed = resurrection_maintenance_closed();
    $old = resurrection_maintenance_message();
    $message = resurrection_maintenance_clean($_POST['message'] ?? '');
    require_once __DIR__ . '/gamelog.php';
    if ($action === 'open') {
        if ($closed) {
            savesetting(RESURRECTION_MAINTENANCE_SETTING, '0');
            gamelog('Opened the game after maintenance', 'settings');
        }
        db_query('DELETE FROM ' . db_prefix('game_texts') . ' WHERE name=?', true, [RESURRECTION_MAINTENANCE_TEXT]);
        return ['The game is open again.', false, null];
    }
    $problem = resurrection_maintenance_message_problem($message);
    if ($problem !== null) return [$problem . ' Nothing was saved.', true, $message];
    if ($action === 'close' && !$closed && !resurrection_maintenance_staff((int)($session['user']['superuser'] ?? 0))) {
        return ['Not closed: this account could not sign in again while the game is closed. Closing needs the permission to manage modules.', true, $message];
    }
    if ($action === 'message' && !$closed) return ['The game is open, so there is no message to change.', true, $message];
    if ($message === '') {
        db_query('DELETE FROM ' . db_prefix('game_texts') . ' WHERE name=?', true, [RESURRECTION_MAINTENANCE_TEXT]);
    } else {
        db_query('INSERT INTO ' . db_prefix('game_texts') . ' (name,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', true, [RESURRECTION_MAINTENANCE_TEXT, $message]);
    }
    if (!$closed) {
        savesetting(RESURRECTION_MAINTENANCE_SETTING, '1');
        gamelog('Closed the game for maintenance', 'settings');
        return ['The game is closed. Players see the Down for Maintenance page.', false, null];
    }
    if ($message !== $old) gamelog('Changed the maintenance message', 'settings');
    return ['The message is saved.', false, null];
}

/**
 * The page (configuration.php?op=maintenance): whether the game is open or closed, what closing does, and one form with the
 * optional message and the button that closes or opens the game. $shown is the message sent, shown again after a refusal.
 */
function resurrection_maintenance_admin_render(string $notice = '', bool $refused = false, ?string $shown = null): void {
    global $session;
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $closed = resurrection_maintenance_closed();
    $message = $shown ?? resurrection_maintenance_message();
    $mayClose = resurrection_maintenance_staff((int)($session['user']['superuser'] ?? 0));
    rawoutput('<section class="rz-maintenance" aria-labelledby="rz-maintenance-title"><h2 id="rz-maintenance-title">Maintenance mode</h2>');
    if ($notice !== '') rawoutput('<p class="rz-setting-refused" role="' . ($refused ? 'alert' : 'status') . '">' . $h($notice) . '</p>');
    rawoutput('<p id="rz-maintenance-state"><strong>' . ($closed ? 'The game is closed. Players see the Down for Maintenance page.' : 'The game is open.') . '</strong></p>');
    rawoutput('<p>Closing the game shows every player a short Down for Maintenance page, with a link to try again, until you open it again. '
        . 'Staff who manage modules, and top administrators, can still sign in and use the game as usual, and every page they see says that the game is closed. '
        . 'Players who are signed in are not logged out and lose nothing: they see the page on their next click. Sign-ups and password recovery by mail are closed too.</p>');
    rawoutput('<p>Daily maintenance keeps running while the game is closed, and so does the game list\'s listing, which then says that sign-ups are closed.</p>');
    if (!$closed && !$mayClose) {
        rawoutput('<p class="rz-setting-refused" role="status">This account cannot close the game: it would be shut out with everyone else. Closing needs the permission to manage modules.</p>');
    }
    $save = 'staff/configuration.php?op=maintenance_save';
    addnav('', $save);
    rawoutput('<form class="rz-maintenance-form" action="' . $h($save) . '" method="POST">' . resurrection_action_fields('maintenance-mode', resurrection_maintenance_context()));
    rawoutput('<label for="rz-maintenance-message">Message for players (optional)</label>');
    rawoutput('<p class="rz-maintenance-help" id="rz-maintenance-message-help">One short line the page shows, for example "Back by 6pm". Plain text, up to ' . RESURRECTION_MAINTENANCE_MESSAGE_MAX . ' characters. It goes away when you open the game.</p>');
    rawoutput('<input type="text" id="rz-maintenance-message" name="message" value="' . $h($message) . '" maxlength="' . RESURRECTION_MAINTENANCE_MESSAGE_MAX . '" aria-describedby="rz-maintenance-message-help"' . ($refused ? ' aria-invalid="true"' : '') . '>');
    if ($closed) {
        rawoutput('<button type="submit" name="action" value="open" class="button rz-button-primary">Open the game</button> ');
        rawoutput('<button type="submit" name="action" value="message" class="button">Save the message</button>');
    } elseif ($mayClose) {
        rawoutput('<button type="submit" name="action" value="close" class="button rz-button-primary">Close the game</button>');
    }
    rawoutput('</form></section>');
}
