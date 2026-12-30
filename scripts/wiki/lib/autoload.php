<?php

declare(strict_types=1);

/**
 * Loads the wiki generator's classes (namespace LogdWiki, one class to a file in this folder). The generator
 * is a command for my own PC and is never uploaded to a game's server (docs/WIKI-GENERATOR.md).
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'LogdWiki\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . substr($class, strlen($prefix)) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
