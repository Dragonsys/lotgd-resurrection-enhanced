<?php
// Local play (maintenance task 18; docs/MAINT18-20261204.md). LOCAL USE ONLY. local/setup.sh runs this once, right after
// scripts/install.php has installed a new local game, so that the game starts with its daily update check off: the
// scheduler (local/cron.sh) is on the internal network with no route out (local/compose.yaml), so the check could only
// fail once a day (docs/MAINT7-20261201.md, "Found, not changed"). An administrator can turn it on in Game Settings
// ("Server and mail", "Updates"). An existing local game is never changed.
//
//   php /usr/local/lib/resurrection-local/update-check-off.php /config/dbconnect.php   (run from the game's folder)
define('RESURRECTION_ENTRY', true);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found.\n"); }
error_reporting(E_ALL);
ini_set('display_errors', '0');
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    $config = $argv[1] ?? '';
    if ($config === '' || count($argv) !== 2) { throw new InvalidArgumentException('Give the configuration file.'); }
    require 'src/autoload.php';
    require 'lib/dbwrapper_pdo.php';
    require 'lib/datacache.php';
    require 'lib/settings.php';
    require 'lib/database_config.php';
    resurrection_database_open(resurrection_database_config($config));
    // The same row Game Settings writes ('1' on, '0' off; lib/update_check.php).
    savesetting('update_check', '0');
    echo "The daily update check is off for this local game. An administrator can turn it on in Game Settings.\n";
} catch (Throwable $error) {
    // Fixed text only: never the configuration's values.
    fwrite(STDERR, "The update check could not be turned off. Game Settings can turn it off.\n");
    exit(1);
}
