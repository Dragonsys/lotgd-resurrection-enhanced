<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The translator's T links switch (maintenance task 17, docs/MAINT17-20261203.md, "The translator"; the survey's item 4
 * under "Across every staff page" and item 10 of "The ten worst"). 1.1.2 put a T link beside every text on every page
 * for an account with the translator flag. The links now show only while the translator has turned them on: off by
 * default, kept for the session (a new sign-in starts with them off). The switch is a POST with the CSRF token and a
 * one-use action token, on the translation pages (Untranslated texts) and on the translator's Staff home. The translation
 * tool (translatortool.php) works as before; with the links off it is still reached by a T link once they are on.
 */

require_once __DIR__ . '/admin_tools.php';

/** The session key that holds the switch. */
const RESURRECTION_TRANSLATOR_LINKS = 'translator_links';

/**
 * Handles the switch's POST (op=tlinks on $page): turns the links on or off for this session, then shows $page again.
 * It does not return: every path ends the request (a refusal, or redirect()).
 */
function resurrection_translator_switch_handle(string $page): void {
    global $session;
    check_su_access(SU_IS_TRANSLATOR);
    resurrection_tool_post(['links']);
    $links = resurrection_tool_text($_POST, 'links', 3);
    if ($links !== 'on' && $links !== 'off') resurrection_refuse_action(400, 'Invalid request.');
    resurrection_consume_action('translator-links', 'translator-links');
    $session[RESURRECTION_TRANSLATOR_LINKS] = $links === 'on';
    redirect($page);
}

/** The switch, for a page whose own address is $page: its state in words and the one button that changes it. */
function resurrection_translator_switch_form(string $page): string {
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $on = resurrection_translator_links_on();
    $action = $page . (str_contains($page, '?') ? '&' : '?') . 'op=tlinks';
    addnav('', $action);
    return "<form method='POST' action='" . $h($action) . "' class='rz-translator-switch'>"
        . resurrection_action_fields('translator-links', 'translator-links')
        . "<input type='hidden' name='links' value='" . ($on ? 'off' : 'on') . "'>"
        . "<p class='rz-translator-state' role='status'><strong>" . $h($on ? translate_inline('T links are on.') : translate_inline('T links are off.')) . "</strong> "
        . $h($on ? translate_inline('A T beside each text opens the translation tool for it, on every page, until you turn them off or sign out.')
            : translate_inline('Turn them on to translate a text where it appears: a T beside each text opens the translation tool for it. They stay on until you turn them off or sign out.'))
        . "</p><button type='submit' class='button'>" . $h($on ? translate_inline('Turn T links off') : translate_inline('Turn T links on')) . "</button></form>";
}
