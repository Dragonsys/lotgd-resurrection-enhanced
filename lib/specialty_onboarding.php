<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/newday_daily.php';
require_once __DIR__ . '/race_onboarding.php';
require_once __DIR__ . '/specialty_mystic.php';

/** What a choice holds in place of a module's name for the specialty the game itself provides (lib/specialty_mystic.php). */
const RESURRECTION_SPECIALTY_CORE = '';

/**
 * The specialties a player may choose now, by code in the order of the codes: the game's own, and each one an active
 * module declares (`specialty`, maintenance task 171). The value is the module that answers its hooks, or
 * RESURRECTION_SPECIALTY_CORE. With $lock the modules' rows are locked, and a module that was switched off meanwhile is
 * not offered.
 * @return array<string, string>
 */
function resurrection_specialty_choices(bool $lock = false): array {
    $choices = [resurrection_mystic_code() => RESURRECTION_SPECIALTY_CORE];
    $declared = resurrection_specialty_declarations();
    if ($lock && $declared !== []) {
        $names = array_values(array_unique(array_column($declared, 'module')));
        $active = [];
        foreach (db_query('SELECT modulename,active FROM ' . db_prefix('modules') . ' WHERE modulename IN (' . implode(',', array_fill(0, count($names), '?')) .
            ') ORDER BY modulename FOR UPDATE', true, $names) as $row) {
            if ((int)$row['active'] === 1) $active[$row['modulename']] = true;
        }
        $declared = array_filter($declared, static fn (array $specialty): bool => isset($active[$specialty['module']]));
    }
    foreach ($declared as $code => $specialty) {
        if (injectmodule($specialty['module'])) $choices[$code] = $specialty['module'];
    }
    ksort($choices, SORT_STRING);
    return $choices;
}

/**
 * Whether the only specialty offered is the game's own: 1.1.2's case of no specialty module (lib/newday/setspecialty.php).
 *
 * @param array<string,string> $choices
 */
function resurrection_specialty_only_core(array $choices): bool {
    return array_keys($choices) === [resurrection_mystic_code()];
}

/**
 * Whether a stored specialty has the shape of one: the game's own, or any code of the shape this game writes
 * (Resurrection\Game\ModuleDeclaration::isSpecialtyCode()). Whether a choice offers it now is resurrection_specialty_missing()'s
 * question; this one refuses a value no choice of this game could have stored.
 */
function resurrection_specialty_known(mixed $specialty): bool {
    return is_string($specialty) && \Resurrection\Game\ModuleDeclaration::isSpecialtyCode($specialty);
}

/**
 * Whether the player has no specialty the game can use: none chosen yet, or one no choice offers now because its module
 * was switched off or uninstalled. Either way the new day's specialty page asks the player to choose (maintenance task 171,
 * issue #281, as I decided on 2026-12-31): a specialty that cannot be used is not kept, and when the game's own is the only
 * one left, the player is made a student of it and told why. It is the specialty's counterpart of resurrection_race_missing().
 */
function resurrection_specialty_missing(): bool {
    global $session;
    $specialty = $session['user']['specialty'] ?? '';
    if ($specialty === '') return true;
    return !is_string($specialty) || !isset(resurrection_specialty_choices()[$specialty]);
}

/** The name of a specialty, before translation: the game's own, or what the module that offers it declares. */
function resurrection_specialty_label(string $specialty): string {
    if ($specialty === resurrection_mystic_code()) return RESURRECTION_MYSTIC_NAME;
    return resurrection_specialty_declarations(true)[$specialty]['name'] ?? $specialty;
}

/** @param array<string, string> $choices */
function resurrection_specialty_context(array $choices): string {
    global $session;
    $state = [];
    foreach (['acctid','race','specialty','lasthit','age','dragonkills','dragonpoints','specialinc','location','alive'] as $key) {
        $state[$key] = $session['user'][$key];
    }
    return hash('sha256', json_encode([$state,$choices,resurrection_specialty_preferences($choices)], JSON_THROW_ON_ERROR));
}

function resurrection_specialty_form(string $specialty): void {
    global $resline;
    $choices = resurrection_specialty_choices();
    if (!isset($choices[$specialty])) return;
    $url = 'newday.php?continue=1' . $resline;
    addnav('', $url);
    // Maintenance task 76 (issue #104): as the race choice, the button right under its description, then the space
    // before the next one (the specialties had none, so the choices ran together).
    resurrection_output_trim_breaks();
    rawoutput('<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' .
        resurrection_action_fields('specialty-onboarding', resurrection_specialty_context($choices)) .
        '<input type="hidden" name="onboarding" value="specialty"><input type="hidden" name="setspecialty" value="' .
        htmlspecialchars($specialty, ENT_QUOTES, 'UTF-8') . '"><button class="button">' .
        htmlspecialchars(translate_inline(resurrection_specialty_label($specialty)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</button>' .
        // Maintenance task 108 (issue #37): the specialty the player had at their last Dragon kill says so, in words.
        (resurrection_remembered_specialty() === $specialty ? ' ' . resurrection_remember_mark() : '') . '</form><br>');
}

/**
 * The skill and the uses the player has in each specialty, by code. Read defaults without persisting them during form
 * display. Lock before mutation. The game's own are the account's columns, the modules' their preferences.
 * @param array<string, string> $choices
 * @return array<string, array<string, int>>
 */
function resurrection_specialty_preferences(array $choices, bool $lock = false): array {
    global $session;
    $values = [];
    foreach ($choices as $code => $module) {
        $values[$code] = ['skill'=>0, 'uses'=>0];
        if ($module === RESURRECTION_SPECIALTY_CORE) {
            foreach (['skill'=>'mysticskill', 'uses'=>'mysticuses'] as $key => $column) {
                $stored = (string)($session['user'][$column] ?? '0');
                if (!preg_match('/^(0|[1-9][0-9]{0,8})$/D', $stored)) throw new DomainException('Invalid specialty preference.');
                $values[$code][$key] = (int)$stored;
            }
            continue;
        }
        $rows = db_query('SELECT setting,value FROM ' . db_prefix('module_userprefs') .
            ' WHERE userid=? AND modulename=? AND setting IN (?,?) ORDER BY setting' . ($lock ? ' FOR UPDATE' : ''),
            true, [(int)$session['user']['acctid'], $module, 'skill', 'uses']);
        foreach ($rows as $row) {
            if (!is_string($row['value']) || !preg_match('/^(0|[1-9][0-9]{0,8})$/D', $row['value'])) {
                throw new DomainException('Invalid specialty preference.');
            }
            $values[$code][$row['setting']] = (int)$row['value'];
        }
    }
    return $values;
}

function resurrection_specialty_eligible(): void {
    global $session;
    if (empty($session['loggedin']) || empty($session['user']['acctid']) ||
        !resurrection_specialty_missing() ||
        resurrection_race_missing() ||
        $session['user']['specialinc'] !== '' ||
        count($session['user']['dragonpoints']) < (int)$session['user']['dragonkills']) {
        throw new DomainException('Specialty selection is unavailable.');
    }
}

/** Shared HTTP choice boundary; shipped hooks retain their story and runtime. */
function resurrection_specialty_onboarding(): void {
    global $session, $resline;
    try {
        resurrection_specialty_eligible();
        $choices = resurrection_specialty_choices();
        $context = resurrection_specialty_context($choices);
        // With no specialty module active, 1.1.2 made the player a student of the mystical powers and went on
        // (lib/newday/setspecialty.php, "No Specialties Installed"); so does this page, by its one Continue (Phase 6 task 28).
        // The mystical powers are the game's own since maintenance task 171, so that is the case of no other specialty on offer.
        $fallback = resurrection_specialty_only_core($choices);
        page_header($fallback ? 'No Specialties Installed' : 'A little history about yourself');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            resurrection_consume_action('specialty-onboarding', $context);
            if (array_diff(array_keys($_POST), ['csrf_token','action_token','onboarding','setspecialty']) !== [] ||
                array_diff(array_keys($_GET), ['continue','resurrection','c']) !== []) throw new InvalidArgumentException('Unexpected field.');
            \Resurrection\Http\Input::choice($_POST, 'onboarding', ['specialty'], '');
            $specialty = \Resurrection\Http\Input::choice($_POST, 'setspecialty', array_keys($choices), '');
            resurrection_player_mutation(function () use ($specialty, $context) {
                global $session;
                resurrection_specialty_eligible();
                $locked = resurrection_specialty_choices(true);
                $preferences = resurrection_specialty_preferences($locked, true);
                if (resurrection_specialty_context($locked) !== $context) throw new DomainException('Specialty state changed.');
                if (resurrection_specialty_only_core($locked)) {
                    // 1.1.2's fallback: no specialty module to tell, so no set-specialty story.
                    if ($specialty !== resurrection_mystic_code()) throw new DomainException('Specialty state changed.');
                    $session['user']['specialty'] = $specialty;
                    return;
                }
                if (!isset($locked[$specialty])) throw new DomainException('Specialty state changed.');
                $session['user']['specialty'] = $specialty;
                if ($locked[$specialty] === RESURRECTION_SPECIALTY_CORE) {
                    resurrection_mystic_story();
                    return;
                }
                foreach ($preferences[$specialty] as $key => $value) {
                    set_module_pref($key, $value, $locked[$specialty]);
                }
                modulehook('set-specialty', [], false, $locked[$specialty]);
            });
            // The fallback has no specialty's story to show: on to the rest of the new day, as 1.1.2's one Continue went.
            if ($fallback) redirect('newday.php?continue=1' . $resline, 'No specialty module active.');
            addnav('Continue', 'newday.php?continue=1' . $resline);
        } elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
            // A specialty the player had whose module is off or gone (maintenance task 171): they are told why they choose again.
            $lost = is_string($session['user']['specialty']) ? $session['user']['specialty'] : '';
            if ($lost !== '') {
                $lostName = resurrection_specialty_label($lost);
                if ($lostName === $lost) output('`&The specialty you studied is no longer taught in this land.`0`n`n');
                else output('`&%s is no longer taught in this land.`0`n`n', translate_inline($lostName));
            }
            if ($fallback) {
                output('Since there are no suitable specialties available, we\'ll make you a student of the mystical powers and get on with it.');
                require_once __DIR__ . '/race_onboarding.php';
                resurrection_onboarding_fallback_form('specialty', 'setspecialty', resurrection_mystic_code(), $context);
            } else {
                output('What do you recall doing as a child?`n`n');
                // Maintenance task 108 (issue #37): the specialty the player had at their last Dragon kill, if a module
                // still offers it, is listed first and says so; the others follow as before, and nothing is chosen for them.
                $remembered = resurrection_remembered_specialty();
                if ($remembered !== '' && isset($choices[$remembered])) {
                    output('`&Last time you chose %s, so that choice is listed first. It is still yours to make.`0`n`n', translate_inline(resurrection_specialty_label($remembered)));
                } else $remembered = '';
                foreach (resurrection_remember_first(array_keys($choices), $remembered) as $code) {
                    if ($choices[$code] === RESURRECTION_SPECIALTY_CORE) resurrection_mystic_choose();
                    else modulehook('choose-specialty', [], false, $choices[$code]);
                }
            }
        } else {
            resurrection_require_post();
        }
    } catch (InvalidArgumentException $error) {
        resurrection_newday_refuse(400, 'Invalid specialty selection.');
    } catch (DomainException $error) {
        resurrection_newday_refuse(409, 'Specialty selection is unavailable.');
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error); resurrection_newday_refuse(500, 'Specialty selection was not completed. Nothing was changed.');
    }
    page_footer();
}
