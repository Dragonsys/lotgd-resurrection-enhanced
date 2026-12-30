<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/../src/autoload.php';
// Supported local installation command. Never expose this entrypoint over HTTP.
//
//   php scripts/install.php [--modules=recommended|none] [CONFIG]
//   php scripts/install.php --write-config [--allow-served-path] [--modules=recommended|none] /absolute/CONFIG
//   php scripts/install.php --continue [CONFIG]
//
// CONFIG is an existing configuration file (default dbconnect.php). With --write-config the command first writes it
// from DB_HOST, DB_USER, DB_PASS, DB_NAME and DB_PREFIX in the environment (owner-only, never over an existing file,
// outside the served directory unless --allow-served-path) and installs with the file it wrote. --modules chooses
// what the install activates: 1.1.2's recommended modules (the default) or none. --continue finishes an install that
// setup.php ran in parts and that stopped partway (maintenance task 74, issue #101), with the administrator and modules
// it started with; it needs no administrator in the environment.
//
// LOGD_DBCONNECT (Phase 6 task 3, S12): when the environment sets it to the configuration file's absolute path, that
// file is the one the game reads (src/Configuration/ConfigLocation.php), so the command uses it too: CONFIG may be left
// out (a different CONFIG is refused), and when the file does not exist yet the command writes it there, as
// --write-config does.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found.\n"); }
chdir(dirname(__DIR__));
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    require 'src/Configuration/ConfigFile.php';
    require 'src/Configuration/ConfigLocation.php';
    // The messages link the host guide online at this version's tag (Phase 6 task 17, R4; lib/source_link.php).
    require 'lib/source_link.php';
    $modules = 'recommended';
    $writeConfig = false;
    $allowServed = false;
    $continue = false;
    $paths = [];
    foreach (array_slice($argv ?? [], 1) as $argument) {
        if ($argument === '--write-config') { $writeConfig = true; }
        elseif ($argument === '--allow-served-path') { $allowServed = true; }
        elseif ($argument === '--continue') { $continue = true; }
        elseif (str_starts_with($argument, '--modules=')) { $modules = substr($argument, strlen('--modules=')); }
        elseif (str_starts_with($argument, '--')) { throw new \Resurrection\Installation\InstallRefused('Unknown option. See the host guide, "Install": ' . resurrection_doc_url('docs/HOST-GUIDE.md', '5-install')); }
        else { $paths[] = $argument; }
    }
    if (count($paths) > 1) { throw new \Resurrection\Installation\InstallRefused('Give one configuration file.'); }
    $located = \Resurrection\Configuration\ConfigLocation::fromEnvironment();
    if ($located !== null) {
        if (!\Resurrection\Configuration\ConfigLocation::usable($located)) { throw new \Resurrection\Installation\InstallRefused('LOGD_DBCONNECT must be the configuration file\'s absolute path.'); }
        if ($paths && $paths[0] !== $located) { throw new \Resurrection\Installation\InstallRefused('LOGD_DBCONNECT names the configuration file the game reads. Give that path, or none.'); }
        $paths = [$located];
        if (!file_exists($located) && !is_link($located)) { $writeConfig = true; }
    }
    if ($continue && ($writeConfig || $allowServed)) { throw new \Resurrection\Installation\InstallRefused('--continue uses the configuration file that exists: it takes no --write-config.'); }
    if ($allowServed && !$writeConfig) { throw new \Resurrection\Installation\InstallRefused('--allow-served-path applies only to --write-config.'); }
    if ($writeConfig && !$paths) { throw new \Resurrection\Installation\InstallRefused('--write-config needs the configuration file\'s absolute path.'); }
    $config = $paths[0] ?? 'dbconnect.php';
    require 'lib/dbwrapper_pdo.php';
    require 'lib/constants.php';
    require 'lib/datacache.php';
    require 'lib/settings.php';
    require 'lib/modules.php';
    require 'lib/output.php';
    require 'lib/sanitize.php';
    require 'lib/translator.php';
    // lib/all_tables.php (1.1.2), which the installer loads, prints a newline after its closing tag; the output starts clean.
    ob_start();
    require 'lib/installer/install_run.php';
    ob_end_clean();
    // The module API's translation namespace falls back to the page address (lib/common.php sets it); a command has none.
    $REQUEST_URI = '';
    if ($continue) {
        resurrection_database_open(resurrection_database_config($config));
        $result = resurrection_install_continue();
        echo json_encode($result + ['modules' => 'as started', 'config' => 'existing'], JSON_THROW_ON_ERROR) . "\n";
        exit(0);
    }
    $login = getenv('RESURRECTION_ADMIN_LOGIN');
    $password = getenv('RESURRECTION_ADMIN_PASSWORD');
    $email = getenv('RESURRECTION_ADMIN_EMAIL') ?: '';
    // The install itself is one service (lib/installer/install_run.php), shared with the web setup page.
    $result = resurrection_install_run($modules, $config, $writeConfig, $allowServed, $login === false ? null : $login,
        $password === false ? null : $password, $email, getenv(), dirname(__DIR__));
    unset($password);
    echo json_encode($result + ['modules' => $modules, 'config' => $writeConfig ? 'written' : 'existing'], JSON_THROW_ON_ERROR) . "\n";
} catch (\Resurrection\Installation\InstallRefused $refusal) {
    // Fixed text, never a submitted or configured value.
    fwrite(STDERR, 'Installation refused. ' . $refusal->getMessage() . "\n");
    exit(1);
} catch (ResurrectionDatabaseUnavailable $error) {
    // Maintenance task 80 (issue #100): why the database could not be opened, in fixed words (never a value).
    fwrite(STDERR, 'Installation refused. ' . $error->getMessage() . " Nothing was changed.\n");
    exit(1);
} catch (Throwable $error) {
    // No exception trace, SQL, submitted values, or configuration in output/logs.
    fwrite(STDERR, "Installation refused or failed (" . ($GLOBALS['fresh_install_phase'] ?? 'preflight') . "). Existing data is never automatically cleared. Check the target and installation documentation.\n");
    exit(1);
}
