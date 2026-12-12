<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The game's own Privacy Policy (maintenance task 67, issue #18): privacy.php shows it to everyone, signed in or not,
 * and an administrator edits it on Game, Privacy policy (configuration.php?op=privacy). The text is plain text, never
 * HTML: a blank line starts a paragraph, a line that starts with "# " is a heading, and one that starts with "- " a list
 * item. Four placeholders become sentences built from the settings, so the text stays right when a setting changes. A
 * settings row holds at most 255 characters, so an edited text is kept in the game_texts table under the name
 * "privacy"; with no row, the default text below is shown.
 */

/** The game_texts row that holds an edited policy. */
const RESURRECTION_PRIVACY_NAME = 'privacy';

/** The longest text the editor stores, in characters. */
const RESURRECTION_PRIVACY_MAX = 20000;

/** The placeholders, each with what it says on the editor page. */
const RESURRECTION_PRIVACY_PLACEHOLDERS = [
    '{contact}' => 'how to reach the staff: the administrator\'s address (Settings, Server and mail) when it is a real one, and the petition link',
    '{mailkeep}' => 'how long player mail is kept (Settings, Mail settings)',
    '{commentkeep}' => 'how long comments are kept (Settings, Content expiration)',
    '{accountkeep}' => 'when an unused character is deleted (Settings, Content expiration)',
];

/** The default text: what the game stores about a player, why, and for how long. */
function resurrection_privacy_default(): string {
    return <<<'TEXT'
This page says what this game stores about you, why, and for how long. The game's staff can read what it stores, but it is not sold or given to anyone else.

# Your account
- Your login name, your character's name, and your character's progress in the game.
- Your password, stored only as a one-way hash: nobody, the staff included, can read it.
- Your email address, if you give one. The game uses it to confirm the address, to help you reset a lost password, and to warn you before an unused character is deleted. Other players never see it.

# Your connection
- The IP address you last played from, and a random ID kept in a cookie. The staff use them to enforce bans and to find one person playing several characters.
- Failed sign-ins, with the IP address they came from, kept for 30 days to slow down password guessing.
- The site that linked you here, if any, with the IP address of the last visitor who came from it, kept for up to a month.

# Cookies
- A session cookie, which keeps you signed in while you play.
- The lgi cookie, which holds the random ID above, for a year.
- The rzform cookie, for two hours, which protects the forms you send before you sign in.

The game sets no advertising or tracking cookies.

# What you write
- Mail to other players. {mailkeep}
- Comments in the game's chat areas. {commentkeep}
- Petitions to the staff, with the name and email address you type, the page you were on and the IP address they were sent from. A petition is deleted 7 days after the staff close it.

The staff can read what you write, to answer petitions and to keep the game fair and friendly.

# Game records
- Daily News lines that name your character.
- A log of changes to your gold, gems and gear, which the staff use to check the game.

The game cleans both up over time.

# How long your character is kept
{accountkeep}

To have your character deleted sooner, with what the game stores about it, ask the staff in a petition.

# Questions
{contact}
TEXT;
}

/** The edited text, or null while the default is in use. */
function resurrection_privacy_stored(): ?string {
    $rows = db_query('SELECT value FROM ' . db_prefix('game_texts') . ' WHERE name=?', true, [RESURRECTION_PRIVACY_NAME]);
    return $rows === [] ? null : (string)$rows[0]['value'];
}

/** The text the page shows: the edited one, or the default. */
function resurrection_privacy_text(): string {
    return resurrection_privacy_stored() ?? resurrection_privacy_default();
}

/**
 * Why a text cannot be stored, or null when it can: not empty, valid UTF-8, no control characters but line breaks and
 * tabs, and at most RESURRECTION_PRIVACY_MAX characters.
 */
function resurrection_privacy_refusal(string $text): ?string {
    if (trim($text) === '') return 'The policy is empty. Write it, or restore the default text.';
    if (!mb_check_encoding($text, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) return 'The policy holds characters that are not text.';
    if (mb_strlen($text, 'UTF-8') > RESURRECTION_PRIVACY_MAX) return 'The policy is longer than ' . RESURRECTION_PRIVACY_MAX . ' characters.';
    return null;
}

/** Line breaks as "\n", and no trailing spaces on the lines or blank lines at the end. */
function resurrection_privacy_normalise(string $text): string {
    $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    return rtrim(implode("\n", array_map('rtrim', $lines)), "\n");
}

/** Store an edited text (already checked). The default text itself is never stored: saving it removes the row. */
function resurrection_privacy_save(string $text): void {
    if ($text === resurrection_privacy_default()) {
        resurrection_privacy_restore_default();
        return;
    }
    db_query('INSERT INTO ' . db_prefix('game_texts') . ' (name,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', true, [RESURRECTION_PRIVACY_NAME, $text]);
}

/** Go back to the default text. */
function resurrection_privacy_restore_default(): void {
    db_query('DELETE FROM ' . db_prefix('game_texts') . ' WHERE name=?', true, [RESURRECTION_PRIVACY_NAME]);
}

/** "1 day" or "N days". */
function resurrection_privacy_day_text(int $days): string {
    return $days === 1 ? '1 day' : $days . ' days';
}

/** The administrator's address when it is a real one to show: valid, on a domain with a dot, not a default or example. */
function resurrection_privacy_usable_address(string $address): ?string {
    $address = trim($address);
    if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) return null;
    $domain = strtolower(substr((string)strrchr($address, '@'), 1));
    if (!str_contains($domain, '.') || in_array($domain, ['localhost.com', 'example.com', 'example.org', 'example.net'], true)) return null;
    return $address;
}

/**
 * The placeholders' sentences for the days the game keeps mail, comments and unused characters, and the staff's
 * address (null for none to show).
 * @return array<string, string>
 */
function resurrection_privacy_sentences(int $mail, int $content, int $old, ?string $address): array {
    $mail = max(0, $mail);
    $content = max(0, $content);
    $old = max(0, $old);
    return [
        '{contact}' => $address === null ? 'Send the staff a petition: the Petition for Help link is on every page.'
            : 'Write to the staff at ' . $address . ', or send a petition: the Petition for Help link is on every page.',
        '{mailkeep}' => 'Mail is deleted ' . resurrection_privacy_day_text($mail) . ' after it was sent.',
        '{commentkeep}' => $content > 0 ? 'Comments are deleted after ' . resurrection_privacy_day_text($content) . '.' : 'Comments are kept until the staff delete them.',
        '{accountkeep}' => $old > 0 ? 'A character nobody has played for ' . resurrection_privacy_day_text($old) . ' is deleted, with what the game stores about it. If you gave an email address, the game may warn you first.'
            : 'Characters are not deleted for being unused. The staff may delete a character, and with it what the game stores about it.',
    ];
}

/**
 * The placeholders' sentences, from the settings the game acts on: oldmail (newday_runonce deletes older mail),
 * expirecontent (0 keeps comments), expireoldacct (0 deletes no character for being unused; lib/char_expiration.php)
 * and gameadminemail.
 * @return array<string, string>
 */
function resurrection_privacy_values(): array {
    return resurrection_privacy_sentences((int)getsetting('oldmail', 14), (int)getsetting('expirecontent', 180), (int)getsetting('expireoldacct', 45),
        resurrection_privacy_usable_address((string)getsetting('gameadminemail', 'postmaster@localhost.com')));
}

/**
 * The text as HTML: each placeholder replaced, every character escaped, a blank line ending a paragraph or a list, a
 * "# " line a heading, a "- " line a list item, and the lines of a paragraph joined by a space.
 * @param array<string, string>|null $values the placeholders' sentences (resurrection_privacy_values())
 */
function resurrection_privacy_html(string $text, ?array $values = null): string {
    $values ??= resurrection_privacy_values();
    $h = static fn (string $part): string => htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $out = '';
    $paragraph = [];
    $items = [];
    $flush = static function () use (&$out, &$paragraph, &$items, $h): void {
        if ($paragraph !== []) $out .= '<p>' . $h(implode(' ', $paragraph)) . "</p>\n";
        if ($items !== []) $out .= "<ul>\n" . implode('', array_map(static fn (string $item): string => '<li>' . $h($item) . "</li>\n", $items)) . "</ul>\n";
        $paragraph = [];
        $items = [];
    };
    foreach (explode("\n", strtr(resurrection_privacy_normalise($text), $values)) as $line) {
        $line = trim($line);
        if ($line === '') { $flush(); continue; }
        if (str_starts_with($line, '# ')) {
            $flush();
            $out .= '<h2>' . $h(trim(substr($line, 2))) . "</h2>\n";
        } elseif (str_starts_with($line, '- ')) {
            if ($paragraph !== []) $flush();
            $items[] = trim(substr($line, 2));
        } elseif ($items !== []) {
            // A line under a list item goes on with that item.
            $items[count($items) - 1] .= ' ' . $line;
        } else {
            $paragraph[] = $line;
        }
    }
    $flush();
    return $out;
}

/**
 * The footer's link to privacy.php. privacy.php runs outside forced navigation and keeps no restore page, as the MoTD
 * and Petition pages do, so the link is on every page, signed in or not; it opens in a new tab, so a fight or a forced
 * page stays as it was.
 */
function resurrection_privacy_link(): string {
    return '<a href="privacy.php" class="rz-privacy-link">' . htmlspecialchars(translate_inline('Privacy Policy', 'common'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a>';
}

/** The action token's context: the text the editor showed, so an edit made meanwhile refuses a stale form. */
function resurrection_privacy_context(): string {
    return hash('sha256', resurrection_privacy_stored() ?? "\0default");
}

/**
 * The editor's changes (configuration.php?op=privacy_save and op=privacy_default): POSTs with the CSRF token and a
 * one-use action token bound to the text shown. Returns the line to show above the form, and whether it is a refusal.
 * @return array{0: string, 1: bool, 2: string|null} the notice, whether it refused, and the refused text to show again
 */
function resurrection_privacy_admin_handle(string $op): array {
    resurrection_consume_action('privacy-policy', resurrection_privacy_context());
    require_once __DIR__ . '/gamelog.php';
    if ($op === 'privacy_default') {
        resurrection_privacy_restore_default();
        gamelog('Restored the default privacy policy', 'settings');
        return ['The default privacy policy is in use again.', false, null];
    }
    $text = is_string($_POST['policy'] ?? null) ? $_POST['policy'] : '';
    $refusal = resurrection_privacy_refusal($text);
    if ($refusal !== null) return [$refusal . ' Nothing was saved.', true, $text];
    $text = resurrection_privacy_normalise($text);
    resurrection_privacy_save($text);
    gamelog('Changed the privacy policy', 'settings');
    return ['The privacy policy is saved.', false, null];
}

/**
 * The editor (configuration.php?op=privacy): the text in a box, Save, Restore the default text (while an edited text
 * is in use), the format and the placeholders, and a link to the page.
 */
function resurrection_privacy_admin_render(string $notice = '', bool $refused = false, ?string $shown = null): void {
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $stored = resurrection_privacy_stored();
    $context = resurrection_privacy_context();
    rawoutput('<section class="rz-privacy-admin" aria-labelledby="rz-privacy-admin-title"><h2 id="rz-privacy-admin-title">Privacy policy</h2>');
    if ($notice !== '') rawoutput('<p class="rz-setting-refused" role="' . ($refused ? 'alert' : 'status') . '">' . $h($notice) . '</p>');
    rawoutput('<p>The Privacy Policy page is linked from every page\'s footer and from the home page. Say there what your game stores about a player and why. '
        . ($stored === null ? 'The default text is in use.' : 'Your own text is in use.') . ' <a href="privacy.php" target="_blank" rel="noopener">Open the page</a></p>');
    rawoutput('<p>Plain text: a blank line starts a new paragraph, a line that starts with "# " is a heading, and a line that starts with "- " is a list item. HTML is shown as written. These placeholders become sentences from the settings:</p>');
    rawoutput('<dl class="rz-privacy-placeholders">');
    foreach (RESURRECTION_PRIVACY_PLACEHOLDERS as $placeholder => $meaning) rawoutput('<dt><code>' . $h($placeholder) . '</code></dt><dd>' . $h($meaning) . '</dd>');
    rawoutput('</dl>');
    $save = 'configuration.php?op=privacy_save';
    addnav('', $save);
    rawoutput('<form class="rz-privacy-form" action="' . $h($save) . '" method="POST">' . resurrection_action_fields('privacy-policy', $context)
        . '<label for="rz-privacy-text">Policy text</label>'
        . '<textarea id="rz-privacy-text" name="policy" rows="24" maxlength="' . RESURRECTION_PRIVACY_MAX . '">' . $h($shown ?? resurrection_privacy_text()) . '</textarea>'
        . '<button type="submit" class="button rz-button-primary">Save the policy</button></form>');
    if ($stored !== null) {
        $default = 'configuration.php?op=privacy_default';
        addnav('', $default);
        rawoutput('<form class="rz-inline" action="' . $h($default) . '" method="POST">' . resurrection_action_fields('privacy-policy', $context)
            . '<button type="submit" class="button">Restore the default text</button></form>');
    }
    rawoutput('</section>');
}
