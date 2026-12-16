<?php
/**
 * Runs the dragon kill chronicle's list (lib/dragon_chronicle.php, maintenance task 97, issue #43) with the game's own code
 * and none of its database or translator: translate_inline() is a lookup in the input's table. Used by
 * tests/unit/PlayerDragonChronicleTest.php, in its own PHP process, from the root of the tree under test.
 *
 * Reads JSON on stdin: {"rows": [...rows as resurrection_chronicle_for() returns them...], "total": 12, "translations": {"Text": "Translated"},
 * "dates": [game days to show as realm dates]}.
 * Prints JSON: {"html": the list's HTML, "dates": [the realm dates]}.
 */
define('RESURRECTION_ENTRY', true);
chdir(dirname(__DIR__, 2));
require 'src/autoload.php';

$input = json_decode((string)stream_get_contents(STDIN), true);
$translations = $input['translations'] ?? [];

function translate_inline($in, $namespace = false) { global $translations; return is_string($in) && isset($translations[$in]) ? $translations[$in] : $in; }
require 'lib/dragon_chronicle.php';

echo json_encode(['html' => resurrection_chronicle_html($input['rows'] ?? [], (int)($input['total'] ?? 0)),
    'dates' => array_map('resurrection_chronicle_gamedate', $input['dates'] ?? [])], JSON_THROW_ON_ERROR);
