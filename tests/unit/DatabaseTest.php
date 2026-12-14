<?php

declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../../lib/dbwrapper_pdo.php';

final class DatabaseTest extends TestCase
{
    protected function setUp(): void { $GLOBALS['dbinfo'] = []; }

    public function testCachedRowsPreserveCountAndCursor(): void
    {
        $result = [['id' => '1'], ['id' => '2']];
        self::assertSame(2, db_num_rows($result));
        self::assertSame(['id' => '1'], db_fetch_assoc($result));
        self::assertSame(['id' => '2'], db_fetch_assoc($result));
        self::assertFalse(db_fetch_assoc($result));
        self::assertSame(2, db_num_rows($result));
        reset($result);
        self::assertSame(['id' => '1'], db_fetch_assoc($result));
    }

    public function testDsnInjectionIsRejectedAndPriorConnectionCleared(): void
    {
        $GLOBALS['dbinfo']['connection'] = 'old connection';
        self::assertFalse(db_connect('localhost;dbname=unexpected', 'synthetic', 'FAKE-only'));
        self::assertNull($GLOBALS['dbinfo']['connection']);
        self::assertStringNotContainsString('FAKE-only', db_error());
        self::assertFalse(db_connect('localhost:65536', 'synthetic', 'FAKE-only'));
    }

    public function testIdentifiersAreNotTreatedAsValues(): void
    {
        self::assertSame('`fixture_accounts`', db_identifier('fixture_accounts'));
        $this->expectException(\InvalidArgumentException::class);
        db_identifier('fixture.accounts');
    }

    /** @return list<string> Shipped PHP: root entrypoints, lib, modules and src. */
    private static function shippedPhp(string $root): array
    {
        $files = glob($root . '/*.php');
        foreach (['lib', 'modules', 'src'] as $directory) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') $files[] = $file->getPathname();
            }
        }
        return $files;
    }

    public function testShippedSqlHasNoLeadingDotTableReference(): void
    {
        // MySQL 8 rejects the legacy `.tbl_name` form ("DELETE FROM . mail") that MariaDB accepts.
        $root = dirname(__DIR__, 2);
        $files = self::shippedPhp($root);
        $hits = [];
        foreach ($files as $path) {
            foreach (file($path) as $index => $line) {
                if (preg_match('/\.\s*["\']\s*\.\s*db_prefix\s*\(/', $line)) $hits[] = substr($path, strlen($root) + 1) . ':' . ($index + 1);
            }
        }
        self::assertGreaterThan(200, count($files));
        self::assertSame([], $hits);
    }

    public function testPetitionCounterInvalidationsUseTheReaderKey(): void
    {
        // An invalidation under a key no reader caches leaves the petition count stale.
        $root = dirname(__DIR__, 2);
        $readers = $invalidations = [];
        foreach (self::shippedPhp($root) as $path) {
            $source = (string)file_get_contents($path);
            preg_match_all('/db_query_cached\s*\([^;]*?,\s*["\']([^"\'$]+)["\']/', $source, $read);
            $readers = array_merge($readers, $read[1]);
            preg_match_all('/^[^\/\n]*invalidatedatacache\s*\(\s*["\']([^"\'$]*petition[^"\'$]*)["\']/mi', $source, $written);
            foreach ($written[1] as $key) $invalidations[] = substr($path, strlen($root) + 1) . ': ' . $key;
        }
        self::assertContains('petition_counts', $readers);
        self::assertGreaterThanOrEqual(3, count($invalidations));
        self::assertSame([], array_values(array_filter($invalidations,
            static fn($site) => !in_array(explode(': ', $site, 2)[1], $readers, true))));
    }

    /** Maintenance task 80 (issue #100): a failed connection or selection says why, in fixed words, never a value. */
    public function testConnectionFailureReasons(): void
    {
        $reasons = [
            2002 => 'The database server cannot be reached.', 2003 => 'The database server cannot be reached.',
            2005 => 'The database server cannot be reached.', 1045 => 'The database user name or password is wrong',
            1049 => 'The database does not exist. Create it first (character set utf8mb4)',
            1044 => 'The database user has no rights on this database, or the database does not exist.',
            0 => 'The database connection failed.', 9999 => 'The database connection failed (error 9999).',
        ];
        foreach ($reasons as $code => $start) {
            $GLOBALS['dbinfo'] = ['error' => 'Database connection failed.', 'error_code' => $code];
            self::assertStringStartsWith($start, db_failure_reason(), (string)$code);
            self::assertStringNotContainsString('docs/', db_failure_reason(), (string)$code);
        }
        $GLOBALS['dbinfo'] = [];
        self::assertFalse(db_connect('localhost;dbname=unexpected', 'FAKE-user', 'FAKE-only'));
        self::assertSame('Invalid database host. Use a hostname with an optional TCP port.', db_failure_reason());
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { return; }
        $user = (string)getenv('RESURRECTION_TEST_DB_USER');
        $password = 'FAKE-wrong-' . bin2hex(random_bytes(6));
        self::assertFalse(db_connect($host, $user, $password));
        self::assertSame(1045, $GLOBALS['dbinfo']['error_code']);
        $said = [db_failure_reason()];
        self::assertFalse(db_connect('127.0.0.1:1', $user, 'FAKE-only'));
        self::assertContains($GLOBALS['dbinfo']['error_code'], [2002, 2003]);
        $said[] = db_failure_reason();
        self::assertTrue(db_connect($host, $user, (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertFalse(db_select_db('resurrection_missing_' . bin2hex(random_bytes(4))));
        self::assertContains($GLOBALS['dbinfo']['error_code'], [1044, 1049]);
        $said[] = db_failure_reason();
        foreach ($said as $reason) {
            foreach ([$password, 'FAKE-only', 'resurrection_missing', 'SQLSTATE', 'Access denied', '127.0.0.1'] as $value) {
                self::assertStringNotContainsString($value, $reason);
            }
            if ($user !== '') self::assertStringNotContainsString("'" . $user . "'", $reason);
        }
    }

    public function testMissingConnectionHasNoSqlDiagnostic(): void
    {
        self::assertFalse(db_query('SELECT FAKE_SECRET_TEXT', false));
        self::assertStringNotContainsString('FAKE_SECRET_TEXT', db_error());
    }

    public function testLiveDatabaseContract(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires the disposable CI database service.'); }
        self::assertTrue(db_connect($host, getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db(getenv('RESURRECTION_TEST_DB_NAME')));
        $version = db_get_server_version();
        fwrite(STDERR, "Driver integration database: $version\n");
        $result = db_query('SELECT @@character_set_connection AS charset, @@sql_mode AS modes');
        $row = db_fetch_assoc($result);
        self::assertSame('utf8mb4', $row['charset']);
        self::assertStringContainsString('STRICT_TRANS_TABLES', $row['modes']);
        self::assertTrue(db_query('CREATE TEMPORARY TABLE resurrection_driver_test (id INT AUTO_INCREMENT PRIMARY KEY, value VARCHAR(100) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));
        $text = "O'Reilly \\ dragon 🐉";
        self::assertTrue(db_query('INSERT INTO resurrection_driver_test (value) VALUES (?)', true, [$text]));
        self::assertSame(1, db_insert_id());
        self::assertSame(1, db_affected_rows());
        $result = db_query('SELECT id, value FROM resurrection_driver_test WHERE id = ?', true, [1]);
        self::assertSame(1, db_num_rows($result));
        self::assertSame(['id' => '1', 'value' => $text], db_fetch_assoc($result));
        self::assertFalse(db_fetch_assoc($result));
        self::assertTrue(db_table_exists('resurrection_driver_test'));
        self::assertFalse(db_table_exists('resurrection_nonexistent_table'));
        self::assertFalse(db_query('SELECT ?; SELECT 2', false, ['FAKE-only']));
        self::assertFalse(db_query('INSERT INTO resurrection_driver_test (value) VALUES (?)', false, [null]));
        self::assertSame('Database operation failed.', db_error());
        $GLOBALS['dbinfo']['connection']->beginTransaction();
        db_query('INSERT INTO resurrection_driver_test (value) VALUES (?)', true, ['rolled back']);
        $GLOBALS['dbinfo']['connection']->rollBack();
        $result = db_query('SELECT COUNT(*) AS total FROM resurrection_driver_test');
        self::assertSame(['total' => '1'], db_fetch_assoc($result));
        self::assertSame($text, substr($GLOBALS['dbinfo']['connection']->query('SELECT ' . $GLOBALS['dbinfo']['connection']->quote($text))->fetchColumn(), 0));
        self::assertTrue(db_query('DROP TEMPORARY TABLE resurrection_driver_test'));
    }
}
