<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/newday_daily.php';
require_once __DIR__ . '/remembered_choices.php';

/** The race modules the game ships, by module: the four whose races the game has always known. */
const RESURRECTION_BUNDLED_RACES = ['racehuman'=>'Human', 'raceelf'=>'Elf', 'racedwarf'=>'Dwarf', 'racetroll'=>'Troll'];

/**
 * Whether a name can be a race: what the accounts' `race` column holds (25 characters), plain text, and not one of the
 * names that already mean "no race yet". Maintenance task 105 (issue #74).
 */
function resurrection_race_name_valid(mixed $name): bool {
    return is_string($name) && $name !== '' && $name === trim($name) && mb_strlen($name, 'UTF-8') <= 25 &&
        $name !== '0' && $name !== RACE_UNKNOWN && preg_match('//u', $name) === 1 && preg_match('/[\x00-\x1f\x7f]/', $name) !== 1;
}

/**
 * The races a race module that is not bundled answers to the `racenames` hook, in the order it gives them: valid names
 * only, and never one of the bundled races' names (a module cannot take Human or Elf over).
 * @return list<string>
 */
function resurrection_race_names(string $module): array {
    $answer = modulehook('racenames', [], false, $module);
    $names = [];
    foreach (is_array($answer) ? array_keys($answer) : [] as $name) {
        $name = is_int($name) ? (string)$name : $name;
        if (resurrection_race_name_valid($name) && !in_array($name, RESURRECTION_BUNDLED_RACES, true) && !in_array($name, $names, true)) {
            $names[] = $name;
        }
    }
    return $names;
}

/**
 * The races a player can be, race => the module that offers it, resolved only through active installed modules: the
 * bundled races (Human, Elf, Dwarf, Troll) first, then the races of every other active module that has a `chooserace`
 * hook and names its race(s) to the `racenames` hook (maintenance task 105, issue #74; before it only the four bundled
 * modules counted). The first module to name a race keeps it.
 * @return array<string, string>
 */
function resurrection_race_choices(bool $lock = false): array {
    $bundled = RESURRECTION_BUNDLED_RACES;
    $rows = db_query('SELECT modulename,active FROM ' . db_prefix('modules') .
        ' WHERE modulename IN (?,?,?,?) ORDER BY modulename' . ($lock ? ' FOR UPDATE' : ''), true, array_keys($bundled));
    $choices = [];
    foreach ($rows as $row) {
        if ((int)$row['active'] === 1 && injectmodule($row['modulename'])) {
            $choices[$bundled[$row['modulename']]] = $row['modulename'];
        }
    }
    $others = db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE active=1 AND modulename NOT IN (?,?,?,?) ORDER BY modulename' .
        ($lock ? ' FOR UPDATE' : ''), true, array_keys($bundled));
    $offering = array_column(db_query('SELECT DISTINCT modulename FROM ' . db_prefix('module_hooks') . " WHERE location='chooserace'"), 'modulename');
    foreach ($others as $row) {
        $module = (string)$row['modulename'];
        if (!in_array($module, $offering, true) || !injectmodule($module)) continue;
        foreach (resurrection_race_names($module) as $race) {
            if (!isset($choices[$race])) $choices[$race] = $module;
        }
    }
    return $choices;
}

/**
 * Whether the player has no race the game can use: none chosen yet ('', the column's default '0', RACE_UNKNOWN), or the
 * race of a module that is off or gone (a module that is not bundled; maintenance task 105, issue #74). Either way the
 * player is asked to choose, by the race page of the new day, and nothing else of the new day is refused meanwhile.
 * The bundled races keep working as before when their module is off.
 */
function resurrection_race_missing(): bool {
    global $session;
    $race = $session['user']['race'] ?? '';
    if (in_array($race, ['', '0', RACE_UNKNOWN], true)) return true;
    return !is_string($race) || !resurrection_race_known($race);
}

/** Whether a stored race is one the game knows now: a bundled race, or one an active module offers. */
function resurrection_race_known(string $race): bool {
    return in_array($race, RESURRECTION_BUNDLED_RACES, true) || isset(resurrection_race_choices()[$race]);
}

/**
 * Whether the module's `chooserace` hook offers the race to this player now: it runs the hook with its output thrown
 * away and sees whether it asks resurrection_race_form() for the race. A race the hook holds back (a module's minimum of
 * Dragon Kills, a price) is listed by `racenames` and not offered, and a forged choice of it is refused.
 */
function resurrection_race_offered(string $module, string $race): bool {
    global $output;
    $saved = $output;
    $GLOBALS['resurrection_race_probe'] = ['race' => $race, 'seen' => false];
    try {
        modulehook('chooserace', [], false, $module);
        return $GLOBALS['resurrection_race_probe']['seen'];
    } finally {
        unset($GLOBALS['resurrection_race_probe']);
        $output = $saved;
    }
}

/** A player's location after a race was set: a place the game knows, else the village (as village.php does). */
function resurrection_race_location(): void {
    global $session;
    $home = getsetting('villagename', LOCATION_FIELDS);
    $valid = modulehook('validlocation', [$home => 'village']);
    if (!is_array($valid) || !isset($valid[$session['user']['location']])) $session['user']['location'] = $home;
}

/** The race 1.1.2 gave a player when no race module was installed (lib/newday/setrace.php). */
const RESURRECTION_RACE_FALLBACK = 'Human';

/**
 * The one Continue of a new day question that has nothing to choose (Phase 6 task 28): a POST form with this question's
 * action token that sets 1.1.2's fallback, so the page is never a dead end and a GET changes nothing.
 */
function resurrection_onboarding_fallback_form(string $question, string $field, string $value, string $context): void {
    global $resline;
    $url = 'newday.php?continue=1' . $resline;
    addnav('', $url);
    rawoutput('<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' .
        resurrection_action_fields($question . '-onboarding', $context) .
        '<input type="hidden" name="onboarding" value="' . $question . '"><input type="hidden" name="' . $field . '" value="' .
        htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"><button class="button">' .
        htmlspecialchars(translate_inline('Continue'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</button></form>');
}

/** @param array<string, string> $choices */
function resurrection_race_context(array $choices): string {
    global $session;
    $state = [];
    foreach (['acctid','race','specialty','lasthit','age','dragonkills','dragonpoints','specialinc','location','alive'] as $key) {
        $state[$key] = $session['user'][$key];
    }
    return hash('sha256', json_encode([$state,$choices,getsetting('villagename', LOCATION_FIELDS)], JSON_THROW_ON_ERROR));
}

function resurrection_race_form(string $race): void {
    global $resline;
    if (isset($GLOBALS['resurrection_race_probe'])) {
        // resurrection_race_offered() is only asking whether the hook offers this race.
        if ($GLOBALS['resurrection_race_probe']['race'] === $race) $GLOBALS['resurrection_race_probe']['seen'] = true;
        return;
    }
    $choices = resurrection_race_choices();
    if (!isset($choices[$race])) return;
    $url = 'newday.php?continue=1' . $resline;
    addnav('', $url);
    // Maintenance task 76 (issue #104): the button right under the race's description, then the space before the next
    // race. The bundled races' text ends with a blank line, which put the button next to the description below it.
    resurrection_output_trim_breaks();
    rawoutput('<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' .
        resurrection_action_fields('race-onboarding', resurrection_race_context($choices)) .
        '<input type="hidden" name="onboarding" value="race"><input type="hidden" name="setrace" value="' .
        htmlspecialchars($race, ENT_QUOTES, 'UTF-8') . '"><button class="button">' .
        htmlspecialchars(translate_inline($race), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</button>' .
        // Maintenance task 108 (issue #37): the race the player had at their last Dragon kill says so, in words.
        (resurrection_remembered_race() === $race ? ' ' . resurrection_remember_mark() : '') . '</form><br>');
}

function resurrection_race_eligible(): void {
    global $session;
    if (empty($session['loggedin']) || empty($session['user']['acctid']) ||
        !resurrection_race_missing() ||
        $session['user']['specialinc'] !== '' ||
        count($session['user']['dragonpoints']) < (int)$session['user']['dragonkills']) {
        throw new DomainException('Race selection is unavailable.');
    }
}

/** Shared HTTP choice boundary; the four race hooks keep their own story/runtime. */
function resurrection_race_onboarding(): void {
    global $session, $resline;
    try {
        resurrection_race_eligible();
        $choices = resurrection_race_choices();
        $context = resurrection_race_context($choices);
        // With no race module active, 1.1.2 made the player Human and went on (lib/newday/setrace.php, "No Races
        // Installed"); so does this page, by its one Continue (Phase 6 task 28).
        page_header($choices === [] ? 'No Races Installed' : 'A little history about yourself');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            resurrection_consume_action('race-onboarding', $context);
            if (array_diff(array_keys($_POST), ['csrf_token','action_token','onboarding','setrace']) !== [] ||
                array_diff(array_keys($_GET), ['continue','resurrection','c']) !== []) throw new InvalidArgumentException('Unexpected field.');
            \Resurrection\Http\Input::choice($_POST, 'onboarding', ['race'], '');
            $race = \Resurrection\Http\Input::choice($_POST, 'setrace', $choices === [] ? [RESURRECTION_RACE_FALLBACK] : array_keys($choices), '');
            resurrection_player_mutation(function () use ($race, $context) {
                global $session;
                resurrection_race_eligible();
                $locked = resurrection_race_choices(true);
                $village = db_query('SELECT value FROM ' . db_prefix('settings') . ' WHERE setting=? FOR UPDATE', true, ['villagename']);
                if (count($village) !== 1) throw new DomainException('Village setting changed.');
                $GLOBALS['settings']['villagename'] = $village[0]['value'];
                if (resurrection_race_context($locked) !== $context) throw new DomainException('Race state changed.');
                if ($locked === []) {
                    // 1.1.2's fallback: no race module to tell, so no setrace hook.
                    if ($race !== RESURRECTION_RACE_FALLBACK) throw new DomainException('Race state changed.');
                } elseif (!isset($locked[$race]) || !resurrection_race_offered($locked[$race], $race)) throw new DomainException('Race state changed.');
                $session['user']['race'] = $race;
                $session['user']['location'] = getsetting('villagename', LOCATION_FIELDS);
                if ($locked !== []) {
                    modulehook('setrace', [], false, $locked[$race]);
                    // A race module that is not bundled may name a village of its own that is a place only while the
                    // villages module is active: without it the player stays in the village (maintenance task 105).
                    resurrection_race_location();
                }
            });
            // The fallback has no race's story to show: on to the rest of the new day, as 1.1.2's one Continue went.
            if ($choices === []) redirect('newday.php?continue=1' . $resline, 'No race module active.');
            addnav('Continue', 'newday.php?continue=1' . $resline);
        } elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
            if ($choices === []) {
                output("No races were installed in this game. So we'll call you a 'human' and get on with it.");
                resurrection_onboarding_fallback_form('race', 'setrace', RESURRECTION_RACE_FALLBACK, $context);
            } else {
                output('Where do you recall growing up?`n`n');
                // Maintenance task 108 (issue #37): the race the player had at their last Dragon kill, if it is offered, is
                // listed first and says so; the others follow as before, and nothing is chosen for the player.
                $remembered = resurrection_remembered_race();
                if ($remembered !== '' && isset($choices[$remembered])) {
                    output('`&Last time you chose %s, so that choice is listed first. It is still yours to make.`0`n`n', translate_inline($remembered));
                } else $remembered = '';
                $modules = resurrection_remember_first(array_values(array_unique(array_values($choices))), $remembered === '' ? '' : $choices[$remembered]);
                foreach ($modules as $module) modulehook('chooserace', [], false, $module);
            }
        } else {
            resurrection_require_post();
        }
    } catch (InvalidArgumentException $error) {
        resurrection_newday_refuse(400, 'Invalid race selection.');
    } catch (DomainException $error) {
        resurrection_newday_refuse(409, 'Race selection is unavailable.');
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error); resurrection_newday_refuse(500, 'Race selection was not completed. Nothing was changed.');
    }
    page_footer();
}
