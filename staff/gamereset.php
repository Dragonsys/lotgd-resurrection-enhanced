<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
require_once 'lib/common.php';
require_once 'lib/superusernav.php';
require_once 'lib/game_reset_page.php';
// Reset game (Maintenance task 117, issue #99): a top administrator starts the game over, as a new season that keeps the
// players or as a new game (lib/game_reset.php, lib/game_reset_page.php, docs/MAINT117-20261218.md). Only SU_MEGAUSER.
tlschema('gamereset');
check_su_access(SU_MEGAUSER);
$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'run'], '');
$notice = '';
$refused = false;
$result = null;
if ($op === 'run') {
    resurrection_require_post();
    [$notice, $refused, $result] = resurrection_game_reset_handle();
}
page_header('Reset game');
superusernav();
resurrection_game_reset_render($notice, $refused, $result);
page_footer();
