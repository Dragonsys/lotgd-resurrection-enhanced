<?php
/**
 * Runs redirect() (lib/redirect.php) with the game's own nav code (addnav(), blocknav() and is_blocked() in
 * lib/output.php) and none of its database: the functions that read the database or the translation tables, and the one
 * that saves the player, are replaced by the stand-ins below. Used by tests/unit/RedirectTest.php (maintenance task 152),
 * in its own PHP process, from the root of the tree under test.
 *
 * Reads JSON on stdin: {"blocks": [["train.php", true], ...], "allowed": ["village.php", ...], "location": "train.php?op=x"};
 * each block is the arguments of one blocknav() call, made before the redirect, the way a module's hook makes them, and
 * "allowed" is what the session allowed before. redirect() ends the process as it does on a page, so the answer is printed
 * from a shutdown function: JSON with the allowed navs after the redirect, the page it keeps, and whether it saved.
 */
$input = json_decode((string)stream_get_contents(STDIN), true);

define('RESURRECTION_ENTRY', true);
$session = ['loggedin' => true, 'counter' => 7, 'debug' => '',
    'allowednavs' => array_fill_keys($input['allowed'] ?? [], true), 'user' => ['superuser' => 0]];
$REQUEST_URI = 'village.php';
$saved = 0;

function translate($indata, $namespace = false) { return $indata; }
function translate_inline($in, $namespace = false) { return $in; }
function tlschema($schema = false) {}
function tlbutton_pop() { return ''; }
function holidayize($text, $type = 'unknown') { return $text; }
function getsetting($name, $default) { return $default; }
function restore_buff_fields() {}
function saveuser() { global $saved; $saved++; }

require 'lib/output.php';
require 'lib/redirect.php';

register_shutdown_function(static function () {
    global $session, $saved;
    echo json_encode(['allowednavs' => array_keys($session['allowednavs']), 'output' => $session['output'] ?? '', 'saved' => $saved],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
});

foreach ($input['blocks'] ?? [] as $args) {
    call_user_func_array('blocknav', $args);
}
redirect($input['location']);
