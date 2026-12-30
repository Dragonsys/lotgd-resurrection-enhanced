<?php

declare(strict_types=1);

/*
 * Publishes a build (scripts/wiki/build.php) to the wiki through the bot tool of the games-list repository. This is a
 * separate step that I run on purpose; the build never sends anything.
 *
 *   GAMES_LIST_DIR=/path/to/games-list WIKI_BOTS_DIR=/path/to/.wiki \
 *       php scripts/wiki/publish.php [--out wiki-build] [--only uploads|templates|pages] [--dry-run] [--replace] [--keep-going]
 *
 * GAMES_LIST_DIR is the games-list repository (it holds scripts/wiki_bot.php). WIKI_BOTS_DIR is the folder with the bot
 * sign-in files, which the bot tool reads itself. WIKI_BOT_NAME names the bot and defaults to logd. Every page and file
 * comes from the build's manifest, and only the game's own names are accepted.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/lib/autoload.php';

use LogdWiki\Manifest;
use LogdWiki\Publisher;

$options = getopt('', ['out:', 'only:', 'dry-run', 'replace', 'keep-going', 'help']);
if ($options === false || isset($options['help'])) {
    fwrite(STDOUT, "Usage: php scripts/wiki/publish.php [--out DIR] [--only uploads|templates|pages] [--dry-run] [--replace] [--keep-going]\n"
        . "Needs GAMES_LIST_DIR and WIKI_BOTS_DIR in the environment.\n");
    exit($options === false ? 2 : 0);
}
$root = dirname(__DIR__, 2);
$out = rtrim((string) ($options['out'] ?? $root . '/wiki-build'), '/');
$dry = isset($options['dry-run']);
$games = (string) getenv('GAMES_LIST_DIR');
$bots = (string) getenv('WIKI_BOTS_DIR');
$name = (string) (getenv('WIKI_BOT_NAME') ?: 'logd');
$bot = rtrim($games, '/') . '/scripts/wiki_bot.php';
if (!$dry && ($games === '' || $bots === '' || !is_file($bot))) {
    fwrite(STDERR, "Set GAMES_LIST_DIR to the games-list repository (it holds scripts/wiki_bot.php) and WIKI_BOTS_DIR to the folder with the bot files.\n");
    exit(2);
}
try {
    $text = (string) @file_get_contents($out . '/' . Manifest::FILE);
    $manifest = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($manifest)) {
        throw new RuntimeException('The manifest is not readable.');
    }
    $commands = Publisher::plan($manifest, $out, (string) ($options['only'] ?? 'all'), isset($options['replace']));
} catch (Throwable $error) {
    fwrite(STDERR, 'Nothing was published: ' . $error->getMessage() . "\n");
    exit(1);
}
$prefix = [PHP_BINARY, $bot, '--bot', $name];
$run = static function (array $arguments): array {
    $process = proc_open($arguments, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        return [1, 'could not start the bot tool'];
    }
    $stdout = trim((string) stream_get_contents($pipes[1]));
    $stderr = trim((string) stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), trim($stdout . ' ' . $stderr)];
};
if (!$dry) {
    [$code, $who] = $run([...$prefix, 'whoami']);
    fwrite(STDOUT, "Signed in as the bot:\n" . $who . "\n\n");
    if ($code !== 0) {
        fwrite(STDERR, "The bot tool could not sign in. Nothing was published.\n");
        exit(1);
    }
}
$failed = 0;
$total = count($commands);
foreach ($commands as $i => $command) {
    $line = '[' . ($i + 1) . '/' . $total . '] ' . $command['args'][0] . ' ' . $command['label'];
    if ($dry) {
        fwrite(STDOUT, $line . "\n    php " . $bot . ' --bot ' . $name . ' ' . implode(' ', array_map('escapeshellarg', $command['args'])) . "\n");
        continue;
    }
    [$code, $message] = $run([...$prefix, ...$command['args']]);
    fwrite(STDOUT, $line . ': ' . ($code === 0 ? '' : 'FAILED: ') . $message . "\n");
    if ($code !== 0) {
        $failed++;
        if (!isset($options['keep-going'])) {
            fwrite(STDERR, "Stopped at the first failure. Add --keep-going to carry on.\n");
            break;
        }
    }
}
fwrite(STDOUT, ($dry ? 'Dry run: ' . $total . " commands, nothing sent.\n" : 'Done: ' . $total . ' commands, ' . $failed . " failed.\n"));
exit($failed > 0 ? 1 : 0);
