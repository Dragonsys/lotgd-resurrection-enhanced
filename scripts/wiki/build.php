<?php

declare(strict_types=1);

/*
 * Builds the LoGD wiki pages from a freshly installed game, and writes them, the templates and the portrait upload
 * manifest into an output folder. Nothing is sent to the wiki: publish.php does that, when I run it.
 *
 *   php scripts/wiki/build.php --config /absolute/dbconnect.php [--out wiki-build]
 *
 * The configuration file is the one scripts/install.php writes for a scratch database (docs/WIKI-GENERATOR.md). The
 * output folder defaults to wiki-build in the game's folder, which Git ignores.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('RESURRECTION_ENTRY', true);
require __DIR__ . '/lib/autoload.php';

use LogdWiki\Build;
use LogdWiki\Manifest;
use LogdWiki\Source;

$options = getopt('', ['config:', 'out:', 'help']);
if (isset($options['help']) || $options === [] || $options === false) {
    fwrite(STDOUT, "Usage: php scripts/wiki/build.php --config /absolute/dbconnect.php [--out DIR]\n"
        . "Builds the wiki pages from the game installed in that configuration's database. The default folder is wiki-build.\n");
    exit($options === [] ? 2 : 0);
}
$root = dirname(__DIR__, 2);
$config = (string) ($options['config'] ?? getenv('LOGD_DBCONNECT') ?: '');
$out = (string) ($options['out'] ?? $root . '/wiki-build');
if ($config === '') {
    fwrite(STDERR, "Give the scratch install's configuration file with --config.\n");
    exit(2);
}
try {
    $result = Build::run(Source::connect($config, $root), $root);
    Manifest::write($out, $result['pages'], $result['uploads'], $result['version']);
} catch (Throwable $error) {
    fwrite(STDERR, 'The build stopped: ' . $error->getMessage() . "\n");
    exit(1);
}
fwrite(STDOUT, 'Game ' . $result['version'] . ', written to ' . $out . "\n");
foreach ($result['counts'] as $name => $count) {
    fwrite(STDOUT, str_pad($name, 12) . $count . "\n");
}
exit(0);
