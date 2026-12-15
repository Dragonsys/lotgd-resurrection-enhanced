<?php
/**
 * Runs the superuser links of an ordinary game page (lib/staff_gamenav.php, maintenance task 87) with the game's own nav
 * code (addnav(), buildnavs(), private_addnav() in lib/output.php) and none of its database. Used by
 * tests/unit/StaffGameNavTest.php, in its own PHP process, from the root of the tree under test.
 *
 * Reads JSON on stdin: {"superuser": 16, "signedin": true, "navs": [["Heading"], ["Label", "link.php"], ...] (the page's
 * own addnav() calls, made first), "battle": false, "badguy": "", "specialinc": "", "optout": "" ("staff" or "forced"),
 * "popup": false, "define": "" (a constant a page defines, such as RESURRECTION_REFUSAL_PRESENTATION), "thispage": 0, "operator": false, "shell": false}. Prints JSON: why the links are off ("" when shown),
 * whether they were added, the "Superuser" section's links, the built navs' text, each link's address with its access key and the allowed navs.
 */
$input = json_decode((string)stream_get_contents(STDIN), true);

$session = ['loggedin' => !empty($input['signedin']), 'counter' => 7, 'allowednavs' => [],
    'user' => ['loggedin' => !empty($input['signedin']), 'superuser' => $input['superuser'] ?? 0,
        'badguy' => $input['badguy'] ?? '', 'specialinc' => $input['specialinc'] ?? '']];
function translate($indata, $namespace = false) { return $indata; }
function translate_inline($in, $namespace = false) { return $in; }
function tlschema($schema = false) {}
function tlbutton_pop() { return ''; }
function holidayize($text, $type = 'unknown') { return $text; }
function getsetting($name, $default) { return $default; }
function modulehook($name, $args = [], $allowinactive = false, $only = false) { return $args; }

require 'lib/constants.php';
require 'lib/output.php';
require 'lib/pageparts.php';
require 'lib/staff_shell.php';
require 'lib/staff_gamenav.php';
require 'lib/template.php';
require 'lib/sanitize.php';

$template = loadtemplate();

foreach ($input['navs'] ?? [] as $args) {
    call_user_func_array('addnav', $args);
}
if (!empty($input['battle'])) $resurrection_battle = ['phase' => 'after'];
if (!empty($input['popup'])) $resurrection_popup_page = true;
if (!empty($input['thispage'])) $thispage_superuser_level = (int)$input['thispage'];
if (!empty($input['operator'])) resurrection_operator_frame();
if (!empty($input['shell'])) resurrection_staff_shell_state(['fold' => ['home' => false, 'back' => false], 'modules' => null, 'keys' => null], true);
if (!empty($input['define'])) define($input['define'], true);
if (!empty($input['optout'])) resurrection_staff_gamenav_opt_out($input['optout']);

$off = resurrection_staff_gamenav_off();
$added = resurrection_staff_gamenav_add();
$links = [];
foreach ($navbysection['Superuser'] ?? [] as $entry) {
    $links[] = [$entry[0], $entry[1]];
}
$built = buildnavs();
preg_match_all('#<a [^>]*>#', $built, $anchors);
$keys = [];
foreach ($anchors[0] as $tag) {
    preg_match('/href="([^"]*)"/', $tag, $href);
    preg_match('/accesskey="([^"]*)"/', $tag, $key);
    $keys[] = [(string)preg_replace('/[?&]c=\d+-\d{6}\z/', '', html_entity_decode($href[1] ?? '')), $key[1] ?? ''];
}
echo json_encode([
    'off' => $off,
    'added' => $added,
    'links' => $links,
    'html' => strip_tags($built),
    'keys' => $keys,
    'allowednavs' => array_keys($session['allowednavs']),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
