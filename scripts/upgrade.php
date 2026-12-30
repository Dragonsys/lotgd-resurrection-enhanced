<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/../src/autoload.php';
// Supported upgrade command. Never expose this entrypoint over HTTP.
//
//   php scripts/upgrade.php --dry-run [CONFIG]
//   php scripts/upgrade.php --backup-confirmed [CONFIG]
//
// CONFIG is the install's configuration file (default dbconnect.php). --dry-run lists what is pending and changes
// nothing. Applying needs --backup-confirmed: MySQL and MariaDB commit a table change the moment it runs, so an upgrade
// that stops partway cannot be rolled back, and a backup taken just before it is the way back
// (the host guide, "Upgrade" and "Backups and restore"). The command holds the install's and maintenance's database locks while
// it runs, applies the pending steps in upgrades/ in order, records each once it succeeded, runs any pending bundled
// module upgrade, and stops at the first failure (lib/upgrade.php).
//
// LOGD_DBCONNECT (Phase 6 task 3, S12): when the environment sets it to the configuration file's absolute path, that
// file is the one the game reads, and the command uses it too; CONFIG may be left out, and a different CONFIG is refused.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found.\n"); }
chdir(dirname(__DIR__));
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
require 'src/Upgrade/UpgradeRefused.php';
require 'src/Upgrade/UpgradeStopped.php';
require 'src/Configuration/ConfigLocation.php';
// The messages link the host guide online at this version's tag: the documents are not on the server (Phase 6 task 17,
// R4; lib/source_link.php).
require 'lib/source_link.php';
use Resurrection\Upgrade\UpgradeRefused;
use Resurrection\Upgrade\UpgradeStopped;

$code = 1;
try {
    $dryRun = false;
    $backup = false;
    $paths = [];
    foreach (array_slice($argv ?? [], 1) as $argument) {
        if ($argument === '--dry-run') { $dryRun = true; }
        elseif ($argument === '--backup-confirmed') { $backup = true; }
        elseif (str_starts_with($argument, '--')) { throw new UpgradeRefused('Unknown option. Use --dry-run or --backup-confirmed (the host guide, "Upgrade": ' . resurrection_doc_url('docs/HOST-GUIDE.md', '9-upgrade') . '). Nothing was changed.'); }
        else { $paths[] = $argument; }
    }
    if (count($paths) > 1) { throw new UpgradeRefused('Give one configuration file. Nothing was changed.'); }
    if ($dryRun && $backup) { throw new UpgradeRefused('Give --dry-run or --backup-confirmed, not both. Nothing was changed.'); }
    if (!$dryRun && !$backup) {
        throw new UpgradeRefused('Take a fresh backup of the database first, then run again with --backup-confirmed. Some upgrade changes cannot be rolled back: MySQL and MariaDB commit a table change the moment it runs, so if an upgrade stops partway, the backup is the way back. To see what would change without changing anything, use --dry-run. The host guide says how to take and restore a backup ("Backups and restore": ' . resurrection_doc_url('docs/HOST-GUIDE.md', '10-backups-and-restore') . '). Nothing was changed.');
    }
    $located = \Resurrection\Configuration\ConfigLocation::fromEnvironment();
    if ($located !== null) {
        if (!\Resurrection\Configuration\ConfigLocation::usable($located)) { throw new UpgradeRefused('LOGD_DBCONNECT must be the configuration file\'s absolute path. Nothing was changed.'); }
        if ($paths && $paths[0] !== $located) { throw new UpgradeRefused('LOGD_DBCONNECT names the configuration file the game reads. Give that path, or none. Nothing was changed.'); }
        $paths = [$located];
    }
    $config = $paths[0] ?? 'dbconnect.php';
    // lib/all_tables.php (1.1.2) prints a newline after its closing tag; the report starts clean.
    ob_start();
    foreach (['dbwrapper_pdo', 'constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'installer/fresh_install', 'upgrade'] as $library) {
        require_once 'lib/' . $library . '.php';
    }
    ob_end_clean();
    // The module API's translation namespace falls back to the page address (lib/common.php sets it); a command has none.
    $REQUEST_URI = '';
    // The upgrade itself is one service (resurrection_upgrade_run() in lib/upgrade.php), shared with the web setup page:
    // it reads the configuration, connects, holds the install's and maintenance's locks, and releases them.
    resurrection_upgrade_run($config, !$dryRun, static function (string $line): void { echo $line, "\n"; });
    $code = 0;
} catch (UpgradeRefused $refusal) {
    // Fixed text, never a submitted or configured value.
    fwrite(STDERR, 'Upgrade refused. ' . $refusal->getMessage() . "\n");
} catch (UpgradeStopped $stopped) {
    fwrite(STDERR, $stopped->getMessage() . "\n");
} catch (ResurrectionDatabaseUnavailable $error) {
    // Maintenance task 80 (issue #100): why the database could not be opened, in fixed words (never a value).
    fwrite(STDERR, 'Upgrade refused. ' . $error->getMessage() . " Nothing was changed.\n");
} catch (Throwable $error) {
    // No exception message, trace, SQL, submitted values or configuration in the output.
    fwrite(STDERR, 'Upgrade refused or failed (' . ($GLOBALS['resurrection_upgrade_phase'] ?? 'preflight') . ', at ' . basename($error->getFile()) . ':' . $error->getLine() . '). If the upgrade had started, the report above says what was applied. Check the configuration and the host guide, "Upgrade": ' . resurrection_doc_url('docs/HOST-GUIDE.md', '9-upgrade') . "\n");
}
exit($code);
