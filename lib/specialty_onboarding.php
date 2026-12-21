<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/newday_daily.php';
require_once __DIR__ . '/race_onboarding.php';

/** The specialty 1.1.2 gave a player when no specialty module was installed (lib/newday/setspecialty.php). */
const RESURRECTION_SPECIALTY_FALLBACK = 'MP';

/**
 * The shipped specialty identities, resolved only through active installed modules.
 * @return array<string, string>
 */
function resurrection_specialty_choices(bool $lock = false): array {
    $bundled = ['specialtydarkarts'=>'DA', 'specialtymysticpower'=>'MP', 'specialtythiefskills'=>'TS'];
    $rows = db_query('SELECT modulename,active FROM ' . db_prefix('modules') .
        ' WHERE modulename IN (?,?,?) ORDER BY modulename' . ($lock ? ' FOR UPDATE' : ''), true, array_keys($bundled));
    $choices = [];
    foreach ($rows as $row) {
        if ((int)$row['active'] === 1 && injectmodule($row['modulename'])) {
            $choices[$bundled[$row['modulename']]] = $row['modulename'];
        }
    }
    return $choices;
}

/** The name of a shipped specialty, before translation. */
function resurrection_specialty_label(string $specialty): string {
    return ['DA'=>'Dark Arts','MP'=>'Mystical Powers','TS'=>'Thieving Skills'][$specialty] ?? $specialty;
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
 * Read defaults without persisting them during form display. Lock before mutation.
 * @param array<string, string> $choices
 * @return array<string, array<string, int>>
 */
function resurrection_specialty_preferences(array $choices, bool $lock = false): array {
    global $session;
    $values = [];
    foreach ($choices as $module) {
        $values[$module] = ['skill'=>0, 'uses'=>0];
        $rows = db_query('SELECT setting,value FROM ' . db_prefix('module_userprefs') .
            ' WHERE userid=? AND modulename=? AND setting IN (?,?) ORDER BY setting' . ($lock ? ' FOR UPDATE' : ''),
            true, [(int)$session['user']['acctid'], $module, 'skill', 'uses']);
        foreach ($rows as $row) {
            if (!is_string($row['value']) || !preg_match('/^(0|[1-9][0-9]{0,8})$/D', $row['value'])) {
                throw new DomainException('Invalid specialty preference.');
            }
            $values[$module][$row['setting']] = (int)$row['value'];
        }
    }
    return $values;
}

function resurrection_specialty_eligible(): void {
    global $session;
    if (empty($session['loggedin']) || empty($session['user']['acctid']) ||
        $session['user']['specialty'] !== '' ||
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
        page_header($choices === [] ? 'No Specialties Installed' : 'A little history about yourself');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            resurrection_consume_action('specialty-onboarding', $context);
            if (array_diff(array_keys($_POST), ['csrf_token','action_token','onboarding','setspecialty']) !== [] ||
                array_diff(array_keys($_GET), ['continue','resurrection','c']) !== []) throw new InvalidArgumentException('Unexpected field.');
            \Resurrection\Http\Input::choice($_POST, 'onboarding', ['specialty'], '');
            $specialty = \Resurrection\Http\Input::choice($_POST, 'setspecialty', $choices === [] ? [RESURRECTION_SPECIALTY_FALLBACK] : array_keys($choices), '');
            resurrection_player_mutation(function () use ($specialty, $context) {
                global $session;
                resurrection_specialty_eligible();
                $locked = resurrection_specialty_choices(true);
                $preferences = resurrection_specialty_preferences($locked, true);
                if (resurrection_specialty_context($locked) !== $context) throw new DomainException('Specialty state changed.');
                if ($locked === []) {
                    // 1.1.2's fallback: no specialty module to tell, so no preferences and no set-specialty hook.
                    if ($specialty !== RESURRECTION_SPECIALTY_FALLBACK) throw new DomainException('Specialty state changed.');
                    $session['user']['specialty'] = $specialty;
                    return;
                }
                if (!isset($locked[$specialty])) throw new DomainException('Specialty state changed.');
                $session['user']['specialty'] = $specialty;
                foreach ($preferences[$locked[$specialty]] as $key => $value) {
                    set_module_pref($key, $value, $locked[$specialty]);
                }
                modulehook('set-specialty', [], false, $locked[$specialty]);
            });
            // The fallback has no specialty's story to show: on to the rest of the new day, as 1.1.2's one Continue went.
            if ($choices === []) redirect('newday.php?continue=1' . $resline, 'No specialty module active.');
            addnav('Continue', 'newday.php?continue=1' . $resline);
        } elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
            if ($choices === []) {
                output('Since there are no suitable specialties available, we\'ll make you a student of the mystical powers and get on with it.');
                require_once __DIR__ . '/race_onboarding.php';
                resurrection_onboarding_fallback_form('specialty', 'setspecialty', RESURRECTION_SPECIALTY_FALLBACK, $context);
            } else {
                output('What do you recall doing as a child?`n`n');
                // Maintenance task 108 (issue #37): the specialty the player had at their last Dragon kill, if a module
                // still offers it, is listed first and says so; the others follow as before, and nothing is chosen for them.
                $remembered = resurrection_remembered_specialty();
                if ($remembered !== '' && isset($choices[$remembered])) {
                    output('`&Last time you chose %s, so that choice is listed first. It is still yours to make.`0`n`n', translate_inline(resurrection_specialty_label($remembered)));
                } else $remembered = '';
                foreach (resurrection_remember_first(array_values($choices), $remembered === '' ? '' : $choices[$remembered]) as $module) {
                    modulehook('choose-specialty', [], false, $module);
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
