<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The shared race helper (maintenance task 142, issue #221). A race module describes its race as data, in a function
 * `<module>_race()` that returns a list (the spec, below), and hands the standard race hooks to this file. The game
 * offers, sets and keeps a race only when its module has a spec that passes resurrection_race_spec_error(); a module
 * that answers the race hooks without one is not a race module (lib/race_onboarding.php asks resurrection_race_spec()).
 *
 * The spec's keys. Only `name` is required; every other key switches on what it describes.
 *  - name: the race's name, as the accounts' `race` column holds it (resurrection_race_name_valid()).
 *  - info: what getmoduleinfo() shows besides the settings: `name`, `version` and any other key (a module's `prefs`, its
 *    `author`, `category` and `download`, which default to the bundled races' values).
 *  - title: the heading of the module's settings ("Dwarven Race Settings").
 *  - village: the race's own village, `label` (the setting's text) and `default` (the village's name). It adds the
 *    `villagename` setting, registers the village with the Villages module and keeps the players of the race at home.
 *  - register: the villages_register() description of the village, besides its `name` and `section` (which are the
 *    village's name and `village-<Race>`): `texts`, `open`, `travel`, `chat`. A text argument that is exactly
 *    RESURRECTION_RACE_CITY is the village's name.
 *  - villagetext: what the race adds to the village page: `calendar` (a text), `newest` (`self` and `other`, the two
 *    texts about the newest player) and `extras` (a key of the hook's arguments => its text).
 *  - choose: the text on the race page, with the village's name as its one argument.
 *  - chosen: the texts printed, one after the other, when the race is chosen.
 *  - minedeath: `label`, `chance` (the setting's default) and an optional `save` (the text of a miner who is spared).
 *  - buff: `name` and `stat` (`defense` or `attack`): the buff of every new day, and the same gain in a player fight and
 *    in the stats other modules ask for.
 *  - turns: `label` and `default` of the bonus setting (1 to 3), `setrace` and `newday` (the texts) and `tag`: the
 *    forest fights the race gains every new day.
 *  - gold: the factor of the gold the race finds in the forest.
 *  - relocate: the places that name the village, `companions` (a camp) and `mounts` (stables): moved when the
 *    village is renamed, and made available everywhere when the module is uninstalled.
 *  - settings: more settings, name => their text.
 *  - hooks: more hooks the module answers itself (it passes every other hook to resurrection_race_dohook()).
 */

/** In a text argument of the village's registration, the village's name. A village cannot have a % in its name. */
const RESURRECTION_RACE_CITY = '%city%';

/** The places that name a village and can follow it, for the spec's `relocate`: a companion's camp and a mount's stables. */
const RESURRECTION_RACE_RELOCATE = ['companions', 'mounts'];

/**
 * Whether a name can be a race: what the accounts' `race` column holds (25 characters), plain text, and not one of the
 * names that already mean "no race yet". Maintenance task 105 (issue #74).
 */
function resurrection_race_name_valid(mixed $name): bool {
    return is_string($name) && $name !== '' && $name === trim($name) && mb_strlen($name, 'UTF-8') <= 25 &&
        $name !== '0' && $name !== RACE_UNKNOWN && preg_match('//u', $name) === 1 && preg_match('/[\x00-\x1f\x7f]/', $name) !== 1;
}

/** Why a spec is not one a race module can have, or an empty string. */
function resurrection_race_spec_error(mixed $spec): string {
    if (!is_array($spec)) return 'it is not a list';
    if (!resurrection_race_name_valid($spec['name'] ?? null)) return 'its name is not one a race can have';
    if (isset($spec['info']) && !is_array($spec['info'])) return 'its info is not a list';
    foreach (['title', 'choose'] as $text) {
        if (isset($spec[$text]) && (!is_string($spec[$text]) || $spec[$text] === '')) return 'its ' . $text . ' is not a text';
    }
    $village = $spec['village'] ?? null;
    if ($village !== null && (!is_array($village) || !is_string($village['label'] ?? null) || !is_string($village['default'] ?? null) || trim($village['default']) === '')) {
        return 'its village has no label and default name';
    }
    foreach (['register', 'villagetext', 'relocate'] as $key) {
        if (isset($spec[$key]) && (!is_array($spec[$key]) || $village === null)) return 'its ' . $key . ' needs a village';
    }
    if (isset($spec['choose']) && $village === null && str_contains($spec['choose'], '%s')) return 'its choose text names a village it does not have';
    if (isset($spec['chosen']) && (!is_array($spec['chosen']) || array_filter($spec['chosen'], static fn ($text): bool => !is_string($text)) !== [])) {
        return 'its chosen texts are not a list of texts';
    }
    $mine = $spec['minedeath'] ?? null;
    if ($mine !== null && (!is_array($mine) || !is_string($mine['label'] ?? null) || !is_int($mine['chance'] ?? null) || $mine['chance'] < 0 || $mine['chance'] > 100 ||
        (isset($mine['save']) && !is_string($mine['save'])))) {
        return 'its minedeath has no label and chance from 0 to 100';
    }
    $buff = $spec['buff'] ?? null;
    if ($buff !== null && (!is_array($buff) || !is_string($buff['name'] ?? null) || !in_array($buff['stat'] ?? null, ['defense', 'attack'], true))) {
        return 'its buff has no name and a stat of defense or attack';
    }
    $turns = $spec['turns'] ?? null;
    if ($turns !== null && (!is_array($turns) || !is_string($turns['label'] ?? null) || !is_int($turns['default'] ?? null) || $turns['default'] < 1 || $turns['default'] > 3 ||
        !is_string($turns['setrace'] ?? null) || !is_string($turns['newday'] ?? null) || !is_string($turns['tag'] ?? null))) {
        return 'its turns lack a label, a default of 1 to 3, texts or a tag';
    }
    if ($buff !== null && $turns !== null) return 'it has a buff and turns both';
    if (isset($spec['gold']) && (!(is_int($spec['gold']) || is_float($spec['gold'])) || $spec['gold'] <= 0)) return 'its gold is not a factor above 0';
    if (isset($spec['relocate']) && (!is_array($spec['relocate']) || array_diff($spec['relocate'], RESURRECTION_RACE_RELOCATE) !== [])) {
        return 'its relocate is not a list of ' . implode(' and ', RESURRECTION_RACE_RELOCATE);
    }
    $text = $spec['villagetext'] ?? [];
    if ($text !== []) {
        if (isset($text['calendar']) && !is_string($text['calendar'])) return 'its village calendar is not a text';
        $newest = $text['newest'] ?? null;
        if ($newest !== null && (!is_array($newest) || !is_string($newest['self'] ?? null) || !is_string($newest['other'] ?? null))) return 'its newest texts are not a self and an other';
        foreach ((array)($text['extras'] ?? []) as $key => $value) {
            if (!is_string($key) || preg_match('/\A[a-z][a-z0-9_]*\z/', $key) !== 1 || !is_string($value)) return 'its village extras are not key => text';
        }
    }
    foreach ((array)($spec['settings'] ?? []) as $name => $label) {
        if (!is_string($name) || !is_string($label)) return 'its settings are not name => text';
    }
    foreach ((array)($spec['hooks'] ?? []) as $hook) {
        if (!is_string($hook) || preg_match('/\A[a-z][a-z0-9_-]*\z/', $hook) !== 1) return 'its hooks are not a list of hook names';
    }
    return '';
}

/**
 * The race a module registered, or null when it has none. That means there is no `<module>_race()` function (the module is
 * not loaded, or was not written for the helper), or its spec is not valid, in which case it is left out with a line in the
 * debug output. The answer is kept for the request; a test that changes what a module answers asks again with $fresh.
 * @return array<string, mixed>|null
 */
function resurrection_race_spec(string $module, bool $fresh = false): ?array {
    if (preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,39}\z/', $module) !== 1) return null;
    if ($fresh) unset($GLOBALS['resurrection_race_specs'][$module]);
    if (array_key_exists($module, $GLOBALS['resurrection_race_specs'] ?? [])) return $GLOBALS['resurrection_race_specs'][$module];
    $function = $module . '_race';
    if (!function_exists($function)) return null;
    $spec = $function();
    $error = resurrection_race_spec_error($spec);
    if ($error !== '') {
        if (function_exists('debug')) debug('The race of ' . $module . ' is left out: ' . $error . '.');
        $spec = null;
    }
    $GLOBALS['resurrection_race_specs'][$module] = $spec;
    return $spec;
}

/**
 * What a race module's getmoduleinfo() answers: the spec's info, and the settings the spec asks for.
 * @return array<string, mixed>
 */
function resurrection_race_moduleinfo(string $module): array {
    $spec = resurrection_race_spec($module);
    $function = $module . '_race';
    $raw = $spec ?? (function_exists($function) ? $function() : []);
    $given = is_array($raw) && is_array($raw['info'] ?? null) ? $raw['info'] : [];
    $info = array_merge(['name' => $module, 'version' => '0', 'author' => 'Eric Stevens', 'category' => 'Races', 'download' => 'core_module'], $given);
    if ($spec === null) return $info;
    $settings = [];
    if (isset($spec['title'])) $settings[] = $spec['title'] . ',title';
    if (isset($spec['village'])) $settings['villagename'] = $spec['village']['label'] . '|' . $spec['village']['default'];
    if (isset($spec['minedeath'])) $settings['minedeathchance'] = $spec['minedeath']['label'] . ',range,0,100,1|' . $spec['minedeath']['chance'];
    if (isset($spec['turns'])) $settings['bonus'] = $spec['turns']['label'] . ',range,1,3,1|' . $spec['turns']['default'];
    foreach ($spec['settings'] ?? [] as $name => $label) $settings[$name] = $label;
    if ($settings !== []) $info['settings'] = $settings;
    return $info;
}

/**
 * The hooks a race module registers for its spec: the race hooks the spec needs, then the spec's own.
 * @param array<string, mixed> $spec
 * @return list<string>
 */
function resurrection_race_hooks(array $spec): array {
    $hooks = ['chooserace', 'setrace', 'racenames'];
    if (isset($spec['village'])) array_push($hooks, 'villagetext', 'villages-register', 'changesetting');
    if (isset($spec['minedeath'])) $hooks[] = 'raceminedeath';
    if (isset($spec['buff']) || isset($spec['turns'])) $hooks[] = 'newday';
    if (isset($spec['buff'])) array_push($hooks, 'pvpadjust', 'adjuststats');
    if (isset($spec['gold'])) $hooks[] = 'creatureencounter';
    return array_values(array_unique(array_merge($hooks, $spec['hooks'] ?? [])));
}

/**
 * A race module's install. It registers the hooks and, when the villages module is installed, has the village's row made
 * right away, on or off, as before (the villages module asks every module that holds a villages-register hook, this one
 * included). If this module is installed first, the villages module's own install makes the row. Installing a module again
 * drops the place answers an older version registered for the village, because the villages module gives them now
 * (maintenance task 141).
 */
function resurrection_race_install(string $module): bool {
    $spec = resurrection_race_spec($module);
    if ($spec === null) {
        output('This module has no race the game can use: its %s_race() function is missing or not valid.`n', $module);
        return false;
    }
    foreach (resurrection_race_hooks($spec) as $hook) module_addhook($hook);
    if (isset($spec['village'])) {
        foreach (['validlocation', 'validforestloc', 'moderate', 'travel', 'camplocs', 'stablelocs'] as $answeredNowByVillages) {
            module_drophook($answeredNowByVillages);
        }
        if (is_module_installed('villages')) {
            require_once('modules/villages/install.php');
            if (function_exists('villages_ensure_races')) villages_ensure_races();
        }
    }
    return true;
}

/**
 * A race module's uninstall: the players in its village move to the main village, the places that named the village open to
 * all, and every player of the race chooses a race again.
 */
function resurrection_race_uninstall(string $module): bool {
    global $session;
    $spec = resurrection_race_spec($module);
    if ($spec === null) return true;
    if (isset($spec['village'])) {
        $vname = getsetting('villagename', LOCATION_FIELDS);
        $gname = get_module_setting('villagename', $module);
        db_query('UPDATE ' . db_prefix('accounts') . ' SET location=? WHERE location=?', true, [$vname, $gname]);
        if ($session['user']['location'] == $gname) $session['user']['location'] = $vname;
        foreach ($spec['relocate'] ?? [] as $place) resurrection_race_relocate($place, $gname, 'all');
    }
    // Force anyone who was of this race to rechoose race
    db_query('UPDATE ' . db_prefix('accounts') . ' SET race=? WHERE race=?', true, [RACE_UNKNOWN, $spec['name']]);
    if ($session['user']['race'] == $spec['name']) $session['user']['race'] = RACE_UNKNOWN;
    return true;
}

/** Moves what is stored at a village (a companion's camp, a mount's stables) to another place, or to `all`. */
function resurrection_race_relocate(string $place, string $from, string $to): void {
    if ($place === 'companions') {
        db_query('UPDATE ' . db_prefix('companions') . ' SET companionlocation=? WHERE companionlocation=?', true, [$to, $from]);
    } elseif ($place === 'mounts') {
        db_query('UPDATE ' . db_prefix('mounts') . ' SET mountlocation=? WHERE mountlocation=?', true, [$to, $from]);
    }
}

/** The buff expression of a race's gain in `defense` or `attack`: the stat's 1+floor(level/5) more, as a multiplier. */
function resurrection_race_buff_expression(string $stat): string {
    return "(<$stat>?(1+((1+floor(<level>/5))/<$stat>)):0)";
}

/**
 * Whether a race's village may be set as a player's home now: no home is stored, or the stored one is the village of another
 * race (a village a module registers). A home the player chose (maintenance task 147, issue #210) in the main village or in a
 * village staff added is kept. A race village stays for its own race, so a character who becomes another race after a dragon
 * kill moves to the new race's village. Until this task the race's checks set the village as home on every new day, village
 * page and forest fight, whatever the stored home was.
 */
function resurrection_race_home_is_open(string $city): bool {
    $home = (string)get_module_pref('homecity', 'villages');
    if ($home === '') return true;
    if ($home === $city) return false;
    require_once('modules/villages/functions.php');
    if (!function_exists('villages_rows') || !function_exists('villages_is_registered_row')) return false;
    foreach (villages_rows() as $row) {
        if (villages_is_registered_row($row) && (string)$row['name'] === $home) return true;
    }
    return false;
}

/** Gives a player of the race the race's village as home when the villages module is on and their home is open (see resurrection_race_home_is_open()). */
function resurrection_race_checkcity(string $race, string $city): bool {
    global $session;
    if ($session['user']['race'] == $race && is_module_active('villages')) {
        if (resurrection_race_home_is_open($city)) set_module_pref('homecity', $city, 'villages');
    }
    return true;
}

/** @param mixed $text a text of the village's registration @return mixed the text with the village's name for each argument that asks for it */
function resurrection_race_city_in(mixed $text, string $city): mixed {
    if (!is_array($text)) return $text;
    return array_map(static fn ($part) => $part === RESURRECTION_RACE_CITY ? $city : $part, $text);
}

/**
 * The words of the Human bonus: "an", "two" or "three", and "fight" or "fights".
 * @return array{0: string, 1: string}
 */
function resurrection_race_turns_words(int|string $bonus): array {
    $one = translate_inline('an');
    $two = translate_inline('two');
    $three = translate_inline('three');
    $word = ($bonus == 1 ? $one : ($bonus == 2 ? $two : $three));
    $fight = translate_inline('fight');
    $fights = translate_inline('fights');
    return [$word, $bonus == 1 ? $fight : $fights];
}

/**
 * A race module's answer to a hook it registered for the spec. A module with hooks of its own answers those and passes the
 * rest here. Runs inside the module's hook, so the module's translation schema (module-<module>) is the one in force.
 * @param array<mixed>|mixed $args the hook's arguments
 * @return mixed the arguments, changed as the hook asks
 */
function resurrection_race_dohook(string $module, string $hookname, mixed $args): mixed {
    global $session;
    $spec = resurrection_race_spec($module);
    if ($spec === null) return $args;
    $race = $spec['name'];
    $hasVillage = isset($spec['village']);
    $city = $hasVillage ? (string)get_module_setting('villagename', $module) : '';
    $schema = 'module-' . $module;
    switch ($hookname) {
    case 'racenames':
        $args[$race] = $race;
        break;
    case 'raceminedeath':
        if ($session['user']['race'] == $race) {
            $args['chance'] = get_module_setting('minedeathchance', $module);
            if (isset($spec['minedeath']['save'])) {
                $args['racesave'] = $spec['minedeath']['save'];
                $args['schema'] = $schema;
            }
        }
        break;
    case 'pvpadjust':
        if (isset($spec['buff']) && $args['race'] == $race) {
            $field = $spec['buff']['stat'] === 'defense' ? 'creaturedefense' : 'creatureattack';
            $args[$field] += (1 + floor($args['creaturelevel'] / 5));
        }
        break;
    case 'adjuststats':
        if (isset($spec['buff']) && $args['race'] == $race) {
            $args[$spec['buff']['stat']] += (1 + floor($args['level'] / 5));
        }
        break;
    case 'changesetting':
        // Ignore anything other than villagename setting changes for myself
        if ($hasVillage && $args['setting'] == 'villagename' && $args['module'] == $module) {
            if ($session['user']['location'] == $args['old']) $session['user']['location'] = $args['new'];
            db_query('UPDATE ' . db_prefix('accounts') . ' SET location=? WHERE location=?', true, [$args['new'], $args['old']]);
            foreach ($spec['relocate'] ?? [] as $place) resurrection_race_relocate($place, $args['old'], $args['new']);
            if (is_module_active('villages')) {
                db_query('UPDATE ' . db_prefix('module_userprefs') . ' SET value=? WHERE modulename=? AND setting=? AND value=?', true, [$args['new'], 'villages', 'homecity', $args['old']]);
            }
        }
        break;
    case 'chooserace':
        if (isset($spec['choose'])) {
            if ($hasVillage) output($spec['choose'], $city);
            else output($spec['choose']);
        }
        require_once(__DIR__ . '/race_onboarding.php');
        resurrection_race_form($race);
        break;
    case 'setrace':
        if ($session['user']['race'] == $race) {
            foreach ($spec['chosen'] ?? [] as $line) output($line);
            if (isset($spec['turns'])) {
                [$word, $fights] = resurrection_race_turns_words((int)get_module_setting('bonus', $module));
                output($spec['turns']['setrace'], $word, $fights);
            }
            if ($hasVillage && is_module_active('villages')) {
                if ($session['user']['dragonkills'] == 0 && $session['user']['age'] == 0) {
                    // new farmthing, set them to wandering around this city.
                    set_module_setting("newest-$city", $session['user']['acctid'], 'villages');
                }
                if (resurrection_race_home_is_open($city)) set_module_pref('homecity', $city, 'villages');
                if ($session['user']['age'] == 0) $session['user']['location'] = $city;
            }
        }
        break;
    case 'newday':
        if ($session['user']['race'] == $race) {
            if ($hasVillage) resurrection_race_checkcity($race, $city);
            if (isset($spec['buff'])) {
                $stat = $spec['buff']['stat'];
                apply_buff('racialbenefit', [
                    'name' => $spec['buff']['name'],
                    ($stat === 'defense' ? 'defmod' : 'atkmod') => resurrection_race_buff_expression($stat),
                    'allowinpvp' => 1,
                    'allowintrain' => 1,
                    'rounds' => -1,
                    'schema' => $schema,
                ]);
            }
            if (isset($spec['turns'])) {
                $bonus = get_module_setting('bonus', $module);
                [$word, $fights] = resurrection_race_turns_words((int)$bonus);
                $args['turnstoday'] .= ', ' . $spec['turns']['tag'] . ": $bonus";
                $session['user']['turns'] += $bonus;
                output($spec['turns']['newday'], $word, $fights);
            }
        }
        break;
    case 'creatureencounter':
        if (isset($spec['gold']) && $session['user']['race'] == $race) {
            // get those folks who haven't manually chosen a race
            if ($hasVillage) resurrection_race_checkcity($race, $city);
            $args['creaturegold'] = round($args['creaturegold'] * $spec['gold'], 0);
        }
        break;
    case 'villages-register':
        // Maintenance task 141: the village is registered with the villages module, which makes it a place, gives it its road,
        // its commentary and its listings. The texts here are the editor's topics; staff's own texts win over them.
        if ($hasVillage) {
            require_once('modules/villages/functions.php');
            $register = $spec['register'] ?? [];
            if (isset($register['texts']) && is_array($register['texts'])) {
                $register['texts'] = array_map(static fn ($text) => resurrection_race_city_in($text, $city), $register['texts']);
            }
            $description = array_merge(['name' => trim($city), 'section' => "village-$race"], $register);
            if (function_exists('villages_register')) $args = villages_register($args, $module, $description);
        }
        break;
    case 'villagetext':
        if (!$hasVillage) break;
        resurrection_race_checkcity($race, $city);
        if ($session['user']['location'] == $city) {
            $text = $spec['villagetext'] ?? [];
            if (isset($text['calendar']) && is_module_active('calendar')) {
                $args['calendar'] = $text['calendar'];
                $args['schemas']['calendar'] = $schema;
            }
            if (isset($text['newest'])) {
                $new = get_module_setting("newest-$city", 'villages');
                if ($new != 0) {
                    // Bound: 1.1.2 pasted the stored setting in quoted.
                    $sql = 'SELECT name FROM ' . db_prefix('accounts') . ' WHERE acctid=?';
                    $result = db_query_cached($sql, "newest-$city", 900, [(int)$new]);
                    $row = db_fetch_assoc($result);
                    // Maintenance task 107: the newest player's account may be gone, and nobody is named then (1.1.2 read the
                    // name of a row that is not there, which stopped the village's page).
                    $args['newestplayer'] = $row ? $row['name'] : '';
                    $args['newestid'] = $row ? $new : '';
                } else {
                    // Nobody yet: the stored 0 is no name (maintenance task 107; PHP 8 takes 0 for more than "", so the page told
                    // every visitor that "0" was wandering the village).
                    $args['newestplayer'] = '';
                    $args['newestid'] = '';
                }
                $args['newest'] = $new == $session['user']['acctid'] ? $text['newest']['self'] : $text['newest']['other'];
                $args['schemas']['newest'] = $schema;
            }
            foreach ($text['extras'] ?? [] as $key => $value) {
                $args[$key] = $value;
                $args['schemas'][$key] = $schema;
            }
        }
        break;
    }
    return $args;
}
