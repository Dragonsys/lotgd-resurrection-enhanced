<?php
/**
 * Runs the death summary (lib/death_summary.php, maintenance task 94, issue #29) with the game's own code and none of its
 * database: db_query() is a one-row-per-player store that answers the two statements the summary issues, and the
 * translator is a lookup in the input's table. Used by tests/unit/DeathSummaryTest.php, in its own PHP process, from the
 * root of the tree under test.
 *
 * The dragon kill chronicle's run (lib/dragon_chronicle.php, maintenance task 97) is another row of the same table that each
 * death counts into: the store holds it apart, and its writes are not part of the "writes" the death summary reports.
 *
 * Reads JSON on stdin: {"session": {"loggedin": true, "user": {...}, "bufflist": {...}}, "translations": {"Text": "Translated"},
 * "steps": [[name, args...], ...]}. The steps:
 *   ["note", kind, by, cause, where, place, gold, exp, gems]       the death of the session's player; returns the HTML
 *   ["away", acctid, account, by, place, gold, exp]                the death of a player who is away; returns null
 *   ["session", {"alive": 0, ...}]                                 changes the session's user fields; returns null
 *   ["unseen"], ["last"]                                           the village's and the Shades' summary HTML
 *   ["stored", acctid]                                             the stored record, decoded, or null
 *   ["store", acctid, "text"]                                      puts text in the store as it is (a damaged row)
 *   ["run", acctid]                                                the chronicle's stored run, decoded, or null
 * Prints JSON: {"results": [...one per step...], "writes": the number of rows written}.
 */
define('RESURRECTION_ENTRY', true);
chdir(dirname(__DIR__, 2));
require 'src/autoload.php';
require 'lib/sanitize.php';

$input = json_decode((string)stream_get_contents(STDIN), true);
$translations = $input['translations'] ?? [];
$store = [];
$runs = [];
$writes = 0;
$session = $input['session'] ?? [];

function translate_inline($in, $namespace = false) { global $translations; return is_string($in) && isset($translations[$in]) ? $translations[$in] : $in; }
function db_prefix($table) { return $table; }
function db_query($sql, $error = true, $params = []) {
    global $store, $writes, $runs;
    if ($params[0] === 'resurrection_chronicle' && $params[1] === 'run') {
        if (str_starts_with($sql, 'INSERT INTO module_userprefs')) { $runs[$params[2]] = $params[3]; return []; }
        if (str_starts_with($sql, 'SELECT value FROM module_userprefs')) { return isset($runs[$params[2]]) ? [['value' => $runs[$params[2]]]] : []; }
        throw new RuntimeException('Unexpected statement: ' . $sql);
    }
    if ($params[0] !== 'resurrection_death' || $params[1] !== 'last') throw new RuntimeException('Another pref: ' . $sql);
    if (str_starts_with($sql, 'INSERT INTO module_userprefs')) { $store[$params[2]] = $params[3]; $writes++; return []; }
    if (str_starts_with($sql, 'SELECT value FROM module_userprefs')) { return isset($store[$params[2]]) ? [['value' => $store[$params[2]]]] : []; }
    throw new RuntimeException('Unexpected statement: ' . $sql);
}
require 'lib/death_summary.php';

$results = [];
foreach ($input['steps'] ?? [] as $step) {
    $op = array_shift($step);
    switch ($op) {
        case 'note': $results[] = resurrection_death_note(...$step); break;
        case 'away': resurrection_death_note_away(...$step); $results[] = null; break;
        case 'session': $session['user'] = array_merge($session['user'], $step[0]); $results[] = null; break;
        case 'unseen': $results[] = resurrection_death_unseen_html(); break;
        case 'last': $results[] = resurrection_death_last_html(); break;
        case 'stored': $results[] = isset($store[$step[0]]) ? json_decode($store[$step[0]], true) : null; break;
        case 'store': $store[$step[0]] = $step[1]; $results[] = null; break;
        case 'run': $results[] = isset($runs[$step[0]]) ? json_decode($runs[$step[0]], true) : null; break;
        default: throw new InvalidArgumentException($op);
    }
}
echo json_encode(['results' => $results, 'writes' => $writes], JSON_THROW_ON_ERROR);
