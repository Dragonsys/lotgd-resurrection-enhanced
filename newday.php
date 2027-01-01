<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/ScalarState.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/sanitize.php");
require_once("lib/buffs.php");
// The new day's questions (race, specialty, Dragon Points) and its Continue are choices the player must make: the page
// never shows the superuser links (maintenance task 87, issue #96).
require_once __DIR__ . '/lib/staff_gamenav.php';
resurrection_staff_gamenav_opt_out('forced');

// Strictly validate explicit resurrection routing before any prerequisite action.
require_once 'lib/ramius_resurrection.php';
resurrection_ramius_query('newday');

require_once('lib/dragon_points.php');
resurrection_dragon_point_boundary();

require_once('lib/race_onboarding.php');
require_once('lib/specialty_onboarding.php');
// 1.1.2's selection links are refused in the game's frame with the way back to the new day (Phase 6 task 27).
if (isset($_GET['setspecialty'])) resurrection_newday_refuse(403, 'Specialty selection requires a form.');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['setrace']) && (isset($_POST['setspecialty']) || ($_POST['onboarding'] ?? null) === 'specialty')) {
    $resline = httpget('resurrection') === 'true' ? '&resurrection=true' : '';
    resurrection_specialty_onboarding();
}
if (isset($_GET['setrace'])) resurrection_newday_refuse(403, 'Race selection requires a form.');
// No race the game can use: none chosen yet, or the race of a module that is off or gone (maintenance task 105, issue #74).
$raceMissing = resurrection_race_missing();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['setrace']) || isset($_POST['onboarding']) || $raceMissing)) {
    $resline = httpget('resurrection') === 'true' ? '&resurrection=true' : '';
    resurrection_race_onboarding();
}

// No specialty the game can use: none chosen yet, or the specialty of a module that is off or gone (maintenance task 171).
$specialtyMissing = !$raceMissing && resurrection_specialty_missing();
if (array_key_exists('resurrection', $_GET) && !$raceMissing && !$specialtyMissing) {
    resurrection_ramius('resurrection');
}

// Normal daily reset owns its method boundary after protected prerequisites.
if (httpget('resurrection') !== 'true' && !$raceMissing && !$specialtyMissing) {
    require_once 'lib/newday_daily.php';
    resurrection_newday_daily();
}

// Only protected onboarding presentation remains after the two reset handlers.
$resline = httpget('resurrection') === 'true' ? '&resurrection=true' : '';
if ($raceMissing) require_once 'lib/newday/setrace.php';
else require_once 'lib/newday/setspecialty.php';
page_footer();
