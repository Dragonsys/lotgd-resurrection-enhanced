<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Maintenance task 108 (issue #37): what a Dragon kill makes a player choose again, and the player's last choice offered
 * first. The kill resets the race and the specialty, so the new life starts with the race page and the specialty page of
 * the new day. Before the reset, the kill notes the race and the specialty the player had (two entries of the account's
 * preferences, `lastrace` and `lastspecialty`, which the reset keeps as it keeps every preference). The two pages then
 * list that choice first and mark it "Your last choice". Nothing is chosen for the player: the choice is theirs, as the
 * page's one button per race and per specialty always was.
 *
 * The player turns it off with `rememberchoices` in Preferences (on until turned off). Off, the kill notes nothing,
 * the notes of an earlier kill are dropped, and both pages list their choices as they always did.
 *
 * A remembered race or specialty that is no longer offered (its module is off or gone) is not listed first: the page
 * shows what it shows for anyone. The fight preferences (the health floor for automatic fighting, folded rounds) and
 * the mount are not reset by the kill, so they need no remembering (docs/MAINT108-20261216.md).
 */

/** The preference that turns remembering off: 0. Unset is on. */
const RESURRECTION_REMEMBER_PREF = 'rememberchoices';
/** The preferences that hold the notes: the race name and the specialty's key. */
const RESURRECTION_REMEMBER_RACE = 'lastrace';
const RESURRECTION_REMEMBER_SPECIALTY = 'lastspecialty';

/** @return array<string, mixed> the player's preferences, an empty list for a player whose preferences are not a map */
function resurrection_remember_prefs(): array {
    global $session;
    $prefs = $session['user']['prefs'] ?? [];
    return is_array($prefs) ? $prefs : [];
}

/** Whether the player lets the game offer their last race and specialty first: on unless Preferences turned it off. */
function resurrection_remembering(): bool {
    $prefs = resurrection_remember_prefs();
    return !array_key_exists(RESURRECTION_REMEMBER_PREF, $prefs) || !in_array($prefs[RESURRECTION_REMEMBER_PREF], [0, '0', false], true);
}

/**
 * Whether a value is one a note may hold: text of one to $max characters, plain, with no control character. Whatever
 * Preferences stored is checked again by src/Security/PreferenceState.php; a forged note only ever names a
 * choice, and a choice the page does not offer is ignored.
 */
function resurrection_remember_valid(mixed $value, int $max): bool {
    return is_string($value) && $value !== '' && $value === trim($value) && mb_strlen($value, 'UTF-8') <= $max &&
        preg_match('//u', $value) === 1 && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1;
}

/**
 * Called by the Dragon kill before it resets the character. It notes the race and the specialty the player has now or,
 * with remembering off, drops the notes. It never throws, because the kill has happened.
 */
function resurrection_remember_at_kill(): void {
    global $session;
    try {
        // Preferences that are not a loaded map are left exactly as they are: nothing here may replace them.
        if (!is_array($session['user']['prefs'] ?? null)) return;
        $prefs = resurrection_remember_prefs();
        if (!resurrection_remembering()) {
            unset($prefs[RESURRECTION_REMEMBER_RACE], $prefs[RESURRECTION_REMEMBER_SPECIALTY]);
        } else {
            $race = $session['user']['race'] ?? '';
            if (resurrection_remember_valid($race, 25) && !in_array($race, ['0', RACE_UNKNOWN], true)) $prefs[RESURRECTION_REMEMBER_RACE] = $race;
            $specialty = $session['user']['specialty'] ?? '';
            if (resurrection_remember_valid($specialty, 20)) $prefs[RESURRECTION_REMEMBER_SPECIALTY] = $specialty;
        }
        $session['user']['prefs'] = $prefs;
    } catch (\Throwable $error) {
        error_log('Last choices not noted: ' . get_class($error));
    }
}

/** The race the player had at their last Dragon kill, or '' (none noted, or remembering is off). */
function resurrection_remembered_race(): string {
    $prefs = resurrection_remember_prefs();
    $race = $prefs[RESURRECTION_REMEMBER_RACE] ?? '';
    return resurrection_remembering() && resurrection_remember_valid($race, 25) ? $race : '';
}

/** The specialty (its key) the player had at their last Dragon kill, or '' (none noted, or remembering is off). */
function resurrection_remembered_specialty(): string {
    $prefs = resurrection_remember_prefs();
    $specialty = $prefs[RESURRECTION_REMEMBER_SPECIALTY] ?? '';
    return resurrection_remembering() && resurrection_remember_valid($specialty, 20) ? $specialty : '';
}

/**
 * The modules in the order the page lists them: the one that offers the remembered choice first, the others as they were.
 * @param list<string> $modules
 * @return list<string>
 */
function resurrection_remember_first(array $modules, string $first): array {
    if ($first === '' || !in_array($first, $modules, true)) return $modules;
    return array_merge([$first], array_values(array_filter($modules, static fn(string $module): bool => $module !== $first)));
}

/** The words after the remembered choice's button. They are text, so the mark never relies on colour or position alone. */
function resurrection_remember_mark(): string {
    return '<span class="rz-remembered">' . htmlspecialchars(translate_inline('Your last choice'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
}
