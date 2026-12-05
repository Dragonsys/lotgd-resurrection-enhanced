<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 22f: with the data cache on, a place's event rows are two entries, the draw's ("event-<place>", active
 * modules only, as 1.1.2 named it) and a developer's trigger list's ("eventlist-<place>", inactive modules too). 1.1.2
 * kept both under "event-<place>", so whichever ran first served the other for 15 minutes. A module's lifecycle (turned
 * on or off, installed, uninstalled: resurrection_invalidate_module_runtime()) and a new event hook
 * (module_addeventhook()) clear both, as they cleared the one before. The test_event_triggers_http.py test shows the two
 * entries through the forest; this one shows that nothing keeps the list's entry past a change.
 *
 * Runs in a child PHP with its own data cache folder, so that nothing of this process's cache is touched. Sorts after
 * FreshInstallTest: the hook is added to the installed database and taken out again.
 */
final class ModuleEventCacheTest extends TestCase
{
    public function testTheDrawAndTheListAreTwoEntriesAndAChangeClearsBoth(): void
    {
        $folder = sys_get_temp_dir() . '/resurrection-event-cache-' . bin2hex(random_bytes(6));
        mkdir($folder, 0700);
        $code = <<<'PHP'
            set_error_handler(static function (int $s, string $m, string $f, int $l): never { throw new ErrorException($m, 0, $s, $f, $l); });
            define('RESURRECTION_ENTRY', true);
            require 'lib/names.php'; ob_start();
            foreach (['dbwrapper_pdo', 'constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator'] as $l) require_once 'lib/' . $l . '.php';
            ob_end_clean();
            $DB_PREFIX = ''; $DB_USEDATACACHE = 1; $DB_DATACACHEPATH = $argv[1]; $REQUEST_URI = '';
            $session = ['user' => ['superuser' => 0]];
            db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD'));
            db_select_db('resurrection_test');
            $files = static function () use ($argv): array { $names = array_map('basename', glob($argv[1] . '/datacache_*') ?: []); sort($names); return $names; };
            $fill = static function (): void { foreach (['forest', 'village'] as $place) foreach ([false, true] as $all) updatedatacache(resurrection_event_cache_name($place, $all), [['modulename' => 'cached']]); };
            $out = ['names' => [resurrection_event_cache_name('forest'), resurrection_event_cache_name('forest', true), resurrection_event_cache_name('list-forest')]];
            $fill();
            $out['written'] = $files();
            resurrection_invalidate_module_runtime('rzcachefixture');
            $out['after a lifecycle change'] = $files();
            $fill();
            $mostrecentmodule = 'rzcachefixture';
            try {
                module_addeventhook('forest', 'return 0;');
                $out['after a forest event hook'] = $files();
            } finally {
                db_query('DELETE FROM module_event_hooks WHERE modulename=?', true, ['rzcachefixture']);
            }
            $out['fixture hooks left'] = (int)db_query('SELECT COUNT(*) AS n FROM module_event_hooks WHERE modulename=?', true, ['rzcachefixture'])[0]['n'];
            echo json_encode($out, JSON_THROW_ON_ERROR);
            PHP;
        try {
            $process = proc_open([PHP_BINARY, '-r', $code, $folder], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
            self::assertIsResource($process);
            $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
            $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
            self::assertSame([0, ''], [proc_close($process), $err], $err . $out);
        } finally {
            foreach (glob($folder . '/*') ?: [] as $file) unlink($file);
            rmdir($folder);
        }
        $all = ['datacache_event-forest', 'datacache_event-village', 'datacache_eventlist-forest', 'datacache_eventlist-village'];
        self::assertSame([
            // Another prefix, not a suffix: no place's name makes one entry the other's.
            'names' => ['event-forest', 'eventlist-forest', 'event-list-forest'],
            'written' => $all,
            'after a lifecycle change' => [],
            // A new forest event clears the forest's two entries, and only the forest's.
            'after a forest event hook' => ['datacache_event-village', 'datacache_eventlist-village'],
            'fixture hooks left' => 0,
        ], json_decode($out, true, 512, JSON_THROW_ON_ERROR));
    }
}
