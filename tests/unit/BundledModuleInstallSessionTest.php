<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Issue #198 (batch C, Sonar php:S836): the install functions of the bundled modules lovers and sethsong migrate a
 * legacy accounts column (seenlover, seenbard) into a module preference and drop the column. They also drop the field
 * from the signed-in player's session, but they did not declare `global $session;`, so the unset changed a local
 * variable and the session kept a field the table no longer has. Each install runs in its own PHP process with the
 * database functions stubbed, so the test needs no database.
 */
final class BundledModuleInstallSessionTest extends TestCase
{
    /**
     * Runs the module's install function in a fresh process, as a game whose accounts table has the given column.
     *
     * @return array{result: bool, session: array<string, mixed>, queries: list<string>}
     */
    private static function install(string $module, string $column): array
    {
        $code = <<<'PHP'
define('RESURRECTION_ENTRY', 1);
$queries = [];
$described = false;
function module_addhook($hook) {}
function db_prefix($table) { return $table; }
function debug($text) {}
function db_query($sql) { global $queries; $queries[] = $sql; return $sql; }
function db_fetch_assoc($result) {
    global $described, $column;
    if (str_starts_with($result, 'DESCRIBE ')) {
        if ($described) return false;
        $described = true;
        return ['Field' => $column];
    }
    return false;
}
[$script, $module, $column] = $argv;
$session = ['user' => ['acctid' => 7, 'seenlover' => 3, 'seenbard' => 4, 'gold' => 5]];
require_once 'modules/' . $module . '.php';
$result = ($module . '_install')();
echo json_encode(['result' => $result, 'session' => $session, 'queries' => $queries]);
PHP;
        $file = tempnam(sys_get_temp_dir(), 'rzmod');
        self::assertIsString($file);
        file_put_contents($file, "<?php\n" . $code);
        try {
            $process = proc_open([PHP_BINARY, $file, $module, $column], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
            self::assertIsResource($process);
            $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
            $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
            self::assertSame(0, proc_close($process), (string)$err);
            self::assertSame('', $err);
        } finally {
            unlink($file);
        }
        return json_decode((string)$out, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testLoversInstallDropsTheMigratedFieldFromTheSession(): void
    {
        $run = self::install('lovers', 'seenlover');
        self::assertTrue($run['result']);
        self::assertContains('ALTER TABLE accounts DROP seenlover', $run['queries'], 'the legacy column is dropped');
        self::assertSame(['acctid' => 7, 'seenbard' => 4, 'gold' => 5], $run['session']['user'], 'and so is its field in the session, and only that');
    }

    public function testSethsongInstallDropsTheMigratedFieldFromTheSession(): void
    {
        $run = self::install('sethsong', 'seenbard');
        self::assertTrue($run['result']);
        self::assertContains('ALTER TABLE accounts DROP seenbard', $run['queries'], 'the legacy column is dropped');
        self::assertSame(['acctid' => 7, 'seenlover' => 3, 'gold' => 5], $run['session']['user'], 'and so is its field in the session, and only that');
    }

    public function testAnInstallWithoutTheLegacyColumnLeavesTheSessionAlone(): void
    {
        foreach (['lovers', 'sethsong'] as $module) {
            $run = self::install($module, 'gold');
            self::assertTrue($run['result']);
            self::assertSame(['acctid' => 7, 'seenlover' => 3, 'seenbard' => 4, 'gold' => 5], $run['session']['user'], $module);
            self::assertSame([], array_values(array_filter($run['queries'], static fn (string $sql): bool => str_starts_with($sql, 'ALTER'))), $module);
        }
    }
}
