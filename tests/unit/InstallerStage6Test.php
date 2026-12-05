<?php

declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InstallerStage6Test extends TestCase
{
    public static function modes(): array
    {
        return [['fresh', true], ['upgrade', true], ['failure', false]];
    }

    #[DataProvider('modes')]
    public function testActualStageGeneratesValidConfigWithoutDisplayingSecrets(string $mode, bool $success): void
    {
        // Any PHP message goes to stderr, which must stay empty, so that it fails here by name and never sits before the
        // JSON (maintenance task 22f; with -n, PHP's own default would print it on stdout).
        $process = proc_open([PHP_BINARY, '-n', '-d', 'error_reporting=-1', '-d', 'display_errors=stderr',
            __DIR__ . '/../fixtures/installer-stage6.php', $mode],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $err . $out);
        self::assertSame('', $err, $out);
        self::assertSame(['success' => $success, 'matches' => $success, 'leaked' => false],
            json_decode($out, true, flags: JSON_THROW_ON_ERROR));
    }
}
