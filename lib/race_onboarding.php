<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/newday_daily.php';
require_once __DIR__ . '/remembered_choices.php';
require_once __DIR__ . '/race_helper.php';
require_once __DIR__ . '/race_human.php';

/**
 * The race a module registers through its `<module>_race()` spec (lib/race_helper.php; maintenance task 142, issue #221,
 * which replaced the `racenames` hook's answer): its one valid name, and never Human, the race the game itself provides
 * (maintenance task 174, issue #281), so a module cannot take it over. A module with no valid spec has no race, whatever its
 * hooks answer.
 * @return list<string>
 */
function resurrection_race_names(string $module): array {
    $spec = resurrection_race_spec($module);
    if ($spec === null || $spec['name'] === RESURRECTION_RACE_FALLBACK) return [];
    return [$spec['name']];
}

/**
 * The races a player can be now, race => the module that offers it, found only through active installed modules, in the
 * order of the races' names: the game's own race, Human (its value is RESURRECTION_RACE_CORE), and the race of every active
 * module that has a `chooserace` hook and registers its race with a `<module>_race()` spec. (Maintenance task 105, issue #74,
 * did this with the `racenames` hook; since task 142, issue #221, the spec is required, so a module with no valid spec is
 * not offered; since task 174, issue #281, the three bundled races, Elf, Dwarf and Troll, are modules like any other.)
 * The first module by name to name a race keeps it. With $lock the modules' rows are locked, so a module that was switched
 * off meanwhile is not offered.
 * @return array<string, string>
 */
function resurrection_race_choices(bool $lock = false): array {
    $choices = [RESURRECTION_RACE_FALLBACK => RESURRECTION_RACE_CORE];
    $rows = db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE active=1 ORDER BY modulename' . ($lock ? ' FOR UPDATE' : ''));
    $offering = array_column(db_query('SELECT DISTINCT modulename FROM ' . db_prefix('module_hooks') . " WHERE location='chooserace'"), 'modulename');
    foreach ($rows as $row) {
        $module = (string)$row['modulename'];
        if (!in_array($module, $offering, true) || !injectmodule($module)) continue;
        foreach (resurrection_race_names($module) as $race) {
            if (!isset($choices[$race])) $choices[$race] = $module;
        }
    }
    uksort($choices, static fn (string|int $a, string|int $b): int => strcasecmp((string)$a, (string)$b) ?: strcmp((string)$a, (string)$b));
    return $choices;
}

/**
 * Whether the only race offered is the game's own: 1.1.2's case of no race module (lib/newday/setrace.php).
 *
 * @param array<string,string> $choices
 */
function resurrection_race_only_core(array $choices): bool {
    return array_keys($choices) === [RESURRECTION_RACE_FALLBACK];
}

/**
 * Whether the player has no race the game can use: none chosen yet ('', the column's default '0' or RACE_UNKNOWN), or the
 * race of a module that is off or gone (maintenance task 105, issue #74; the three bundled modules too since maintenance task
 * 174, issue #281, as I decided on 2027-01-01: a race that cannot be used is not kept). Either way the new day's race page asks
 * the player to choose, and nothing else about the new day is refused in the meantime. When Human is the only race left, the
 * player is made one and told why.
 */
function resurrection_race_missing(): bool {
    global $session;
    $race = $session['user']['race'] ?? '';
    if (in_array($race, ['', '0', RACE_UNKNOWN], true)) return true;
    return !is_string($race) || !resurrection_race_known($race);
}

/** Whether a stored race is one the game knows now: Human, or one an active module offers. */
function resurrection_race_known(string $race): bool {
    return $race === RESURRECTION_RACE_FALLBACK || isset(resurrection_race_choices()[$race]);
}

/**
 * Whether the module's `chooserace` hook offers the race to this player now. It runs the hook, throws its output away and
 * sees whether the hook asks resurrection_race_form() for the race. A race the hook holds back (a minimum number of Dragon
 * Kills, a price) is registered by its spec but not offered, and a forged choice of it is refused. The game's own race is
 * always offered.
 */
function resurrection_race_offered(string $module, string $race): bool {
    global $output;
    if ($module === RESURRECTION_RACE_CORE) return $race === RESURRECTION_RACE_FALLBACK;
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

/**
 * The single Continue button for a new-day question that has nothing to choose from (Phase 6 task 28): a POST form with this
 * question's action token that sets 1.1.2's fallback, so the page is never a dead end and a GET changes nothing.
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

/** The shared HTTP boundary for choosing a race; the race modules' hooks keep their own story and runtime. */
function resurrection_race_onboarding(): void {
    global $session, $resline;
    try {
        resurrection_race_eligible();
        $choices = resurrection_race_choices();
        $context = resurrection_race_context($choices);
        // With no race module active, 1.1.2 made the player Human and went on (lib/newday/setrace.php, "No Races
        // Installed"); so does this page, by its one Continue (Phase 6 task 28). Human is the game's own since maintenance
        // task 174, so that is the case of no other race on offer.
        $fallback = resurrection_race_only_core($choices);
        page_header($fallback ? 'No Races Installed' : 'A little history about yourself');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            resurrection_consume_action('race-onboarding', $context);
            if (array_diff(array_keys($_POST), ['csrf_token','action_token','onboarding','setrace']) !== [] ||
                array_diff(array_keys($_GET), ['continue','resurrection','c']) !== []) throw new InvalidArgumentException('Unexpected field.');
            \Resurrection\Http\Input::choice($_POST, 'onboarding', ['race'], '');
            $race = \Resurrection\Http\Input::choice($_POST, 'setrace', array_keys($choices), '');
            resurrection_player_mutation(function () use ($race, $context) {
                global $session;
                resurrection_race_eligible();
                $locked = resurrection_race_choices(true);
                $village = db_query('SELECT value FROM ' . db_prefix('settings') . ' WHERE setting=? FOR UPDATE', true, ['villagename']);
                if (count($village) !== 1) throw new DomainException('Village setting changed.');
                $GLOBALS['settings']['villagename'] = $village[0]['value'];
                if (resurrection_race_context($locked) !== $context) throw new DomainException('Race state changed.');
                if (!isset($locked[$race]) || !resurrection_race_offered($locked[$race], $race)) throw new DomainException('Race state changed.');
                $session['user']['race'] = $race;
                $session['user']['location'] = getsetting('villagename', LOCATION_FIELDS);
                if ($locked[$race] === RESURRECTION_RACE_CORE) {
                    // 1.1.2's fallback has no race to tell of: no story, as no setrace hook ran.
                    if (!resurrection_race_only_core($locked)) resurrection_human_story();
                } else {
                    modulehook('setrace', [], false, $locked[$race]);
                }
                // What a module does for a player who has just become a race, whichever race it is (the Villages module
                // puts a new character in the race's village and makes it their home).
                modulehook('race-chosen', ['race' => $race]);
                // A module may name a village of its own that is a place only while the module brings it: without
                // it the player stays in the village (maintenance task 105).
                resurrection_race_location();
            });
            // The fallback has no race's story to show: on to the rest of the new day, as 1.1.2's one Continue went.
            if ($fallback) redirect('newday.php?continue=1' . $resline, 'No race module active.');
            addnav('Continue', 'newday.php?continue=1' . $resline);
        } elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
            // A race the player had whose module is off or gone (maintenance task 174): they are told why they choose again.
            $lost = is_string($session['user']['race']) ? $session['user']['race'] : '';
            if (!in_array($lost, ['', '0', RACE_UNKNOWN], true)) {
                output('`&Your race, %s, is no longer in this land.`0`n`n', translate_inline($lost));
            }
            if ($fallback) {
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
                foreach (resurrection_remember_first(array_map('strval', array_keys($choices)), $remembered) as $race) {
                    if ($choices[$race] === RESURRECTION_RACE_CORE) resurrection_human_choose();
                    else modulehook('chooserace', [], false, $choices[$race]);
                }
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
