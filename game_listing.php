<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// The Game List's listing (maintenance task 137, issue #163; lib/game_list.php, docs/MAINT137-20261221.md): the game's own
// description of itself at /.well-known/game-listing.json, which the web server sends here (the one rewrite rule in
// docs/hosting/htaccess, the one location in docs/hosting/nginx.conf), so that the game can say 404 while the
// administrator has not opted in. The list reads it; the game sends nothing.
//
// Opted in: 200, application/json, Access-Control-Allow-Origin: *, under 16 KB. Anything else, for any reason (off, no
// description, no valid https game address, a method but GET or HEAD, a database problem): the same plain 404, which says
// nothing about why. No session, no cookie and no redirect: this file loads the settings and nothing else of the game,
// so it answers before the session could start and never waits for one.
require_once __DIR__ . '/src/Http/SecurityHeaders.php';
require_once __DIR__ . '/src/Configuration/ConfigLocation.php';
require_once __DIR__ . '/lib/game_list.php';
\Resurrection\Http\SecurityHeaders::send();
// The game's directory is the working directory, as for every page.
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
$resurrection_game_list_body = null;
register_shutdown_function('resurrection_game_list_answer');
ob_start();
try {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) exit;
    // The configuration file, as lib/common.php finds it (LOGD_DBCONNECT first), loaded here at the top level.
    $resurrection_game_list_located = \Resurrection\Configuration\ConfigLocation::fromEnvironment();
    if ($resurrection_game_list_located !== null && !\Resurrection\Configuration\ConfigLocation::usable($resurrection_game_list_located)) exit;
    $resurrection_game_list_config = $resurrection_game_list_located ?? \Resurrection\Configuration\ConfigLocation::DEFAULT_FILE;
    if (!is_file($resurrection_game_list_config) || !is_readable($resurrection_game_list_config)) exit;
    require_once 'lib/dbwrapper.php';
    require $resurrection_game_list_config;
    if (!isset($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME) || !is_string($DB_HOST) || !is_string($DB_USER) || !is_string($DB_PASS) || !is_string($DB_NAME)) exit;
    if (!db_connect($DB_HOST, $DB_USER, $DB_PASS) || !db_select_db($DB_NAME)) exit;
    $resurrection_game_list_listing = resurrection_game_list_listing();
    if ($resurrection_game_list_listing !== null) $resurrection_game_list_body = resurrection_game_list_json($resurrection_game_list_listing);
} catch (Throwable) {
    // Any failure is the 404: a game that cannot say what it is does not list itself.
    $resurrection_game_list_body = null;
}
exit;
