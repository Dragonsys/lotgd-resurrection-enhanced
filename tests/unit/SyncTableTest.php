<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 22e: synctable() (lib/tabledescriptor.php) changes a table only where it differs from its descriptor,
 * on each server the game supports. At 73df037 it read DESCRIBE's Null ("YES" or "NO") as nullable for every column, so
 * each column the descriptor made NOT NULL differed and was altered on every call; on MySQL 8.4, which reports no
 * display width for an integer, an int(11) column did too, and so did an empty default, a decimal's default (0 is
 * reported 0.00) and a text column's default (reported as an expression). Its ALTER named the columns and keys without
 * quotes, so a column named with a reserved word was created and then could not be changed. A table a module made with
 * its own SQL, an enum's values in capitals, is left as it is: the game writes them in lower case, and at 73df037 the
 * enum's column, NOT NULL, differed, so the ALTER wrote its values in lower case and a row's 'Mage' became 'mage'.
 *
 * Maintenance task 22f: an enum's or a set's values keep their case. At 19f355c descriptor_sanitize_type() lowered the
 * whole type, as 1.1.2's did, so synctable() made enum('Warrior','Mage') as enum('warrior','mage') and a stored "Mage"
 * read back as "mage"; and it compared the values without case, so a table it had made so stayed so.
 *
 * Each sync is counted by the server itself: Com_alter_table, the session's count of ALTER TABLE statements.
 *
 * Sorts after FreshInstallTest, as the other tests on the disposable database; its tables are its own and dropped after.
 */
final class SyncTableTest extends TestCase
{
    private const TABLE = 'rz_maint22e_sync';

    /** @var array<string, mixed> */
    private array $saved = [];

    protected function setUp(): void
    {
        if (!getenv('RESURRECTION_TEST_DB_HOST')) self::markTestSkipped('Requires disposable installed database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        require_once 'lib/constants.php';
        require_once 'lib/output.php';
        require_once 'lib/sanitize.php';
        require_once 'lib/dbwrapper_pdo.php';
        require_once 'lib/datacache.php';
        require_once 'lib/settings.php';
        require_once 'lib/tabledescriptor.php';
        foreach (['session', 'output', 'block_new_output', 'nestedtags', 'DB_PREFIX', 'DB_USEDATACACHE'] as $name) {
            $this->saved[$name] = $GLOBALS[$name] ?? null;
        }
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        // Debug output on, so each change's lines are written; output()'s own line ("Table ... created.") is left out on
        // a blocked page, where debug() still writes.
        $GLOBALS['session'] = ['user' => ['superuser' => SU_DEBUG_OUTPUT]];
        $GLOBALS['output'] = '';
        $GLOBALS['block_new_output'] = true;
        $GLOBALS['nestedtags'] = [];
        db_query('DROP TABLE IF EXISTS ' . db_identifier(self::TABLE));
    }

    protected function tearDown(): void
    {
        try {
            if (function_exists('db_query')) db_query('DROP TABLE IF EXISTS ' . db_identifier(self::TABLE), false);
        } finally {
            foreach ($this->saved as $name => $value) {
                $GLOBALS[$name] = $value;
            }
        }
    }

    /** The ALTER TABLE statements this session has run, as the server counts them. */
    private static function alters(): int
    {
        $rows = db_query("SHOW SESSION STATUS LIKE 'Com_alter_table'", true);
        self::assertCount(1, $rows);
        return (int)$rows[0]['Value'];
    }

    /**
     * One synctable() call: what it returned, how many ALTER TABLE statements it ran and the debug lines it wrote.
     *
     * @param array<string, array<string, mixed>> $descriptor
     * @return array{0: mixed, 1: int, 2: string}
     */
    private static function sync(array $descriptor): array
    {
        $GLOBALS['output'] = '';
        $before = self::alters();
        $returned = synctable(self::TABLE, $descriptor);
        return [$returned, self::alters() - $before, $GLOBALS['output']];
    }

    /** @return array<string, array<string, mixed>> DESCRIBE's rows by column. */
    private static function described(): array
    {
        $columns = [];
        foreach (db_query('DESCRIBE ' . db_identifier(self::TABLE), true) as $row) $columns[$row['Field']] = $row;
        return $columns;
    }

    /** @return array<string, string> Each key's columns, as SHOW KEYS gives them, and whether it is unique, by name. */
    private static function keys(): array
    {
        $keys = [];
        foreach (db_query('SHOW KEYS FROM ' . db_identifier(self::TABLE), true) as $row) {
            $name = $row['Key_name'];
            $keys[$name] = ($keys[$name] ?? ((int)$row['Non_unique'] === 0 ? 'unique ' : '')) . ($row['Seq_in_index'] > 1 ? ',' : '')
                . $row['Column_name'] . ($row['Sub_part'] ? '(' . $row['Sub_part'] . ')' : '');
        }
        ksort($keys);
        return $keys;
    }

    /**
     * A table with the columns and keys a module's descriptor holds: an auto_increment int(N) key column, nullable
     * columns, NOT NULL columns with and without a default (an empty one, a number, a decimal's, a text's), integers
     * with and without a display width, an enum, a column named with a reserved word, a key, a unique key on two columns
     * and a key on a column's first characters.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function descriptor(): array
    {
        return [
            'id' => ['name' => 'id', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'],
            'nickname' => ['name' => 'nickname', 'type' => 'varchar(20)', 'null' => true],
            'login' => ['name' => 'login', 'type' => 'varchar(50)'],
            'title' => ['name' => 'title', 'type' => 'varchar(50)', 'default' => 'Farmboy'],
            'motto' => ['name' => 'motto', 'type' => 'varchar(100)', 'default' => ''],
            'gold' => ['name' => 'gold', 'type' => 'int(11)', 'default' => '0'],
            'gems' => ['name' => 'gems', 'type' => 'int unsigned', 'default' => 0],
            'level' => ['name' => 'level', 'type' => 'tinyint(4) unsigned', 'default' => '1'],
            'alive' => ['name' => 'alive', 'type' => 'tinyint(1)', 'default' => '1'],
            'bounty' => ['name' => 'bounty', 'type' => 'bigint(20)', 'null' => true, 'default' => '5'],
            'price' => ['name' => 'price', 'type' => 'decimal(10,2)', 'default' => '0'],
            'bio' => ['name' => 'bio', 'type' => 'text'],
            'notes' => ['name' => 'notes', 'type' => 'text', 'default' => "it's"],
            'kind' => ['name' => 'kind', 'type' => "enum('warrior','mage')", 'default' => 'warrior'],
            'order' => ['name' => 'order', 'type' => 'int(11)', 'default' => '0'],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'columns' => 'id'],
            'key-login' => ['name' => 'login', 'type' => 'unique key', 'columns' => 'login'],
            'key-goldgems' => ['name' => 'goldgems', 'type' => 'key', 'columns' => 'gold,gems'],
            'key-bio' => ['name' => 'bio', 'type' => 'key', 'columns' => 'bio(10)'],
        ];
    }

    public function testASecondSyncOfANewTableChangesNothing(): void
    {
        $descriptor = self::descriptor();
        [$returned, $alters, $lines] = self::sync($descriptor);
        self::assertTrue(db_table_exists(self::TABLE));
        self::assertNull($returned);
        self::assertSame(0, $alters);
        self::assertStringStartsWith("<div class='debug'>CREATE TABLE ", $lines);
        $columns = self::described();
        self::assertSame('YES', $columns['nickname']['Null']);
        self::assertSame(['NO'], array_values(array_unique(array_column(array_diff_key($columns, ['nickname' => 1, 'bounty' => 1]), 'Null'))));
        self::assertSame(['PRIMARY' => 'unique id', 'bio' => 'bio(10)', 'goldgems' => 'gold,gems', 'login' => 'unique login'], self::keys());

        // The same descriptor again, and again: nothing differs, so no ALTER and no line.
        foreach ([1, 2] as $again) {
            [$returned, $alters, $lines] = self::sync($descriptor);
            self::assertSame([null, 0, ''], [$returned, $alters, $lines], "sync $again: " . strip_tags(html_entity_decode($lines)));
        }
        self::assertSame($columns, self::described());
    }

    public function testEachRealDifferenceIsAppliedOnceAndThenNothing(): void
    {
        $descriptor = self::descriptor();
        self::sync($descriptor);
        self::assertSame([null, 0, ''], self::sync($descriptor));
        $wordOf = static fn (string $column): array => self::described()[$column];
        // Each change of the descriptor, the changes synctable() makes for it, and what the server reports after.
        $steps = [
            'a longer varchar' => [fn (array &$d) => $d['nickname']['type'] = 'varchar(40)', 1,
                fn () => self::assertSame('varchar(40)', $wordOf('nickname')['Type'])],
            'a nullable column made NOT NULL, with a default' => [function (array &$d) { unset($d['nickname']['null']); $d['nickname']['default'] = 'none'; }, 1,
                fn () => self::assertSame(['NO', 'none'], [$wordOf('nickname')['Null'], $wordOf('nickname')['Default']])],
            'a NOT NULL column made nullable' => [fn (array &$d) => $d['login']['null'] = true, 1,
                fn () => self::assertSame('YES', $wordOf('login')['Null'])],
            'another default' => [fn (array &$d) => $d['title']['default'] = 'Farmgirl', 1,
                fn () => self::assertSame('Farmgirl', $wordOf('title')['Default'])],
            'a default taken away' => [function (array &$d) { unset($d['motto']['default']); }, 1,
                fn () => self::assertNull($wordOf('motto')['Default'])],
            'a number default changed' => [fn (array &$d) => $d['price']['default'] = '2.5', 1,
                fn () => self::assertSame('2.50', $wordOf('price')['Default'])],
            'a text default changed' => [fn (array &$d) => $d['notes']['default'] = 'none yet', 1,
                fn () => self::assertStringContainsString('none yet', (string)$wordOf('notes')['Default'])],
            'an int(N) made a bigint' => [fn (array &$d) => $d['gold']['type'] = 'bigint(20)', 1,
                fn () => self::assertStringStartsWith('bigint', $wordOf('gold')['Type'])],
            'an unsigned integer made signed' => [fn (array &$d) => $d['level']['type'] = 'tinyint(4)', 1,
                fn () => self::assertStringNotContainsString('unsigned', $wordOf('level')['Type'])],
            'a column named with a reserved word, its default changed' => [fn (array &$d) => $d['order']['default'] = '3', 1,
                fn () => self::assertSame('3', $wordOf('order')['Default'])],
            'a key on other columns' => [fn (array &$d) => $d['key-goldgems']['columns'] = 'gems,gold', 2,
                fn () => self::assertSame('gems,gold', self::keys()['goldgems'])],
            'a unique key made a plain key' => [fn (array &$d) => $d['key-login']['type'] = 'key', 2,
                fn () => self::assertSame('login', self::keys()['login'])],
            'a new column' => [fn (array &$d) => $d['charm'] = ['name' => 'charm', 'type' => 'int(11)', 'default' => '0'], 1,
                fn () => self::assertSame('0', $wordOf('charm')['Default'])],
            'a column gone' => [function (array &$d) { unset($d['bounty']); }, 1,
                fn () => self::assertArrayNotHasKey('bounty', self::described())],
            'a key gone' => [function (array &$d) { unset($d['key-bio']); }, 1,
                fn () => self::assertArrayNotHasKey('bio', self::keys())],
        ];
        foreach ($steps as $label => [$change, $changes, $check]) {
            $change($descriptor);
            [$returned, $alters, $lines] = self::sync($descriptor);
            self::assertSame([$changes, 1], [$returned, $alters], "$label: " . strip_tags(html_entity_decode($lines)));
            $check();
            // The difference is applied: a further sync changes nothing.
            [$returned, $alters, $lines] = self::sync($descriptor);
            self::assertSame([null, 0, ''], [$returned, $alters, $lines], "$label, synced again: " . strip_tags(html_entity_decode($lines)));
        }
    }

    public function testTheChangesNameEachColumnAndKeyInBackticks(): void
    {
        $descriptor = self::descriptor();
        self::sync($descriptor);
        $descriptor['order']['default'] = '7';
        $descriptor['key-goldgems']['columns'] = 'gold';
        unset($descriptor['title'], $descriptor['key-bio']);
        [$returned, $alters, $lines] = self::sync($descriptor);
        self::assertSame([5, 1], [$returned, $alters]);
        $tick = '&#0096;';
        $table = $tick . self::TABLE . $tick;
        // The ALTER line, as debug() shows it: each backtick written as prevent_colors() writes it.
        self::assertStringContainsString("<div class='debug'>ALTER TABLE {$table} <br />\n", $lines);
        foreach (["DROP KEY {$tick}goldgems{$tick}", "ADD KEY {$tick}goldgems{$tick} ({$tick}gold{$tick})",
                  "CHANGE {$tick}order{$tick} {$tick}order{$tick} int(11) NOT NULL DEFAULT '7'", "DROP {$tick}title{$tick}",
                  "DROP KEY {$tick}bio{$tick}"] as $change) {
            self::assertStringContainsString($change, $lines);
        }
        self::assertSame('7', self::described()['order']['Default']);
        self::assertSame([null, 0, ''], self::sync($descriptor));
    }

    /**
     * A table a module made with its own SQL, its enum's and set's values in capitals (until maintenance task 22f the
     * game wrote them in lower case, descriptor_sanitize_type(), 1.1.2's): synctable() with the same descriptor changes
     * nothing, and the values stored stay as they are.
     */
    public function testATableMadeWithItsOwnSqlKeepsItsValuesCase(): void
    {
        $table = db_identifier(self::TABLE);
        db_query("CREATE TABLE $table (`id` int unsigned NOT NULL AUTO_INCREMENT, `kind` enum('Warrior','Mage') NOT NULL DEFAULT 'Warrior',"
            . " `colors` set('Red','Blue') DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db_query("INSERT INTO $table (`kind`, `colors`) VALUES ('Mage', 'Red,Blue')");
        $descriptor = [
            'id' => ['name' => 'id', 'type' => 'int unsigned', 'extra' => 'auto_increment'],
            'kind' => ['name' => 'kind', 'type' => "enum('Warrior','Mage')", 'default' => 'Warrior'],
            'colors' => ['name' => 'colors', 'type' => "set('Red','Blue')", 'null' => true],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'columns' => 'id'],
        ];
        [$returned, $alters, $lines] = self::sync($descriptor);
        self::assertSame([null, 0, ''], [$returned, $alters, $lines], strip_tags(html_entity_decode($lines)));
        $columns = self::described();
        self::assertSame(["enum('Warrior','Mage')", "set('Red','Blue')"], [$columns['kind']['Type'], $columns['colors']['Type']]);
        $rows = db_query("SELECT `kind`, `colors` FROM $table", true);
        self::assertSame([['Mage', 'Red,Blue']], array_map(static fn (array $row): array => [$row['kind'], $row['colors']], $rows));
    }

    /**
     * Maintenance task 22f: an enum and a set column whose values are in mixed case keep it through create, describe and
     * sync. synctable() makes the table with the descriptor's values as written, the server reports them so, a second
     * sync runs no ALTER, and a stored "Mage" reads back as "Mage". At 19f355c the table was made with
     * enum('warrior','mage') and set('red','blue'), and "Mage" read back as "mage".
     */
    public function testEnumAndSetValuesKeepTheirCaseThroughCreateDescribeAndSync(): void
    {
        $table = db_identifier(self::TABLE);
        $descriptor = [
            'id' => ['name' => 'id', 'type' => 'int unsigned', 'extra' => 'auto_increment'],
            'kind' => ['name' => 'kind', 'type' => "enum('Warrior','Mage','DarkKnight')", 'default' => 'Warrior'],
            'colors' => ['name' => 'colors', 'type' => "SET('Red','Blue','SkyBlue')", 'null' => true],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'columns' => 'id'],
        ];
        [$returned, $alters, $lines] = self::sync($descriptor);
        self::assertSame([null, 0], [$returned, $alters]);
        self::assertStringContainsString("enum('Warrior','Mage','DarkKnight') NOT NULL DEFAULT 'Warrior'", $lines);
        self::assertStringContainsString("set('Red','Blue','SkyBlue')", $lines);
        $columns = self::described();
        self::assertSame(["enum('Warrior','Mage','DarkKnight')", "set('Red','Blue','SkyBlue')", 'Warrior'],
            [$columns['kind']['Type'], $columns['colors']['Type'], $columns['kind']['Default']]);
        $existing = table_create_descriptor(self::TABLE);
        self::assertSame(["enum('Warrior','Mage','DarkKnight')", "set('Red','Blue','SkyBlue')"], [$existing['kind']['type'], $existing['colors']['type']]);

        db_query("INSERT INTO $table (`kind`, `colors`) VALUES (?, ?), (?, ?)", true, ['Mage', 'Red,SkyBlue', 'darkknight', 'blue']);
        $stored = static fn (): array => array_map(static fn (array $row): array => [$row['kind'], $row['colors']],
            db_query("SELECT `kind`, `colors` FROM $table ORDER BY `id`", true));
        // As stored, and a value written in another case reads back as the member it matched.
        self::assertSame([['Mage', 'Red,SkyBlue'], ['DarkKnight', 'Blue']], $stored());

        // The same descriptor again, and again: nothing differs.
        foreach ([1, 2] as $again) {
            [$returned, $alters, $lines] = self::sync($descriptor);
            self::assertSame([null, 0, ''], [$returned, $alters, $lines], "sync $again: " . strip_tags(html_entity_decode($lines)));
        }
        self::assertSame($columns, self::described());
        self::assertSame([['Mage', 'Red,SkyBlue'], ['DarkKnight', 'Blue']], $stored());
    }

    /**
     * Maintenance task 22f: a table the game made before then, its values in lower case as 1.1.2 wrote them, is changed
     * once to the descriptor's values, and each stored value reads back as the member it matches. At 19f355c the values
     * were compared without case, so the table stayed in lower case and "Mage" read back as "mage".
     */
    public function testATableMadeInLowerCaseTakesTheDescriptorsValuesOnce(): void
    {
        $table = db_identifier(self::TABLE);
        db_query("CREATE TABLE $table (`id` int unsigned NOT NULL AUTO_INCREMENT, `kind` enum('warrior','mage') NOT NULL DEFAULT 'warrior',"
            . " `colors` set('red','blue') DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db_query("INSERT INTO $table (`kind`, `colors`) VALUES ('mage', 'red,blue'), ('warrior', NULL)");
        $descriptor = [
            'id' => ['name' => 'id', 'type' => 'int unsigned', 'extra' => 'auto_increment'],
            'kind' => ['name' => 'kind', 'type' => "enum('Warrior','Mage')", 'default' => 'Warrior'],
            'colors' => ['name' => 'colors', 'type' => "set('Red','Blue')", 'null' => true],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'columns' => 'id'],
        ];
        [$returned, $alters, $lines] = self::sync($descriptor);
        self::assertSame([2, 1], [$returned, $alters], strip_tags(html_entity_decode($lines)));
        $columns = self::described();
        self::assertSame(["enum('Warrior','Mage')", "set('Red','Blue')", 'Warrior'],
            [$columns['kind']['Type'], $columns['colors']['Type'], $columns['kind']['Default']]);
        $rows = db_query("SELECT `kind`, `colors` FROM $table ORDER BY `id`", true);
        self::assertSame([['Mage', 'Red,Blue'], ['Warrior', null]], array_map(static fn (array $row): array => [$row['kind'], $row['colors']], $rows));
        [$returned, $alters, $lines] = self::sync($descriptor);
        self::assertSame([null, 0, ''], [$returned, $alters, $lines], strip_tags(html_entity_decode($lines)));
    }

    public function testTheServersReportsAreReadAsTheServerWritesThem(): void
    {
        // A text column's default as each server reports it: MySQL 8.4's expression (charset, quoted, each quote and
        // backslash escaped, DEFAULT_GENERATED in Extra), MariaDB's quoted literal; a number's, an empty one and none.
        self::assertSame("it's", descriptor_reported_default(['Type' => 'text', 'Default' => "_utf8mb4\\'it\\\\\\'s\\'", 'Extra' => 'DEFAULT_GENERATED']));
        self::assertSame('', descriptor_reported_default(['Type' => 'text', 'Default' => "_utf8mb4\\'\\'", 'Extra' => 'DEFAULT_GENERATED']));
        self::assertSame("it's", descriptor_reported_default(['Type' => 'text', 'Default' => "'it\\'s'", 'Extra' => '']));
        self::assertSame('', descriptor_reported_default(['Type' => 'mediumtext', 'Default' => "''", 'Extra' => '']));
        self::assertSame("'quoted'", descriptor_reported_default(['Type' => 'varchar(20)', 'Default' => "'quoted'", 'Extra' => '']));
        self::assertSame('0.00', descriptor_reported_default(['Type' => 'decimal(10,2)', 'Default' => '0.00', 'Extra' => '']));
        self::assertSame('', descriptor_reported_default(['Type' => 'varchar(20)', 'Default' => '', 'Extra' => '']));
        self::assertNull(descriptor_reported_default(['Type' => 'varchar(20)', 'Default' => null, 'Extra' => '']));

        $column = static fn (string $type, array $more = []): array => ['name' => 'c', 'type' => $type] + $more;
        // The same column, as each server reports it.
        foreach ([['int', 'int(11)'], ['int unsigned', 'int(10) unsigned'], ['int(11) unsigned', 'INT(11) UNSIGNED'], ['tinyint(1)', 'bool'],
                  ['bigint', 'bigint(20)'], ['int', 'integer'], ["enum('a','b')", "enum('a', 'b')"], ['decimal(10,2)', 'decimal(10, 2)'],
                  ["enum('Warrior','Mage')", "enum('Warrior','Mage')"], ["enum('Warrior','Mage')", "ENUM('Warrior', 'Mage')"],
                  ["set('Red','Blue')", "set('Red','Blue')"]] as [$reported, $wanted]) {
            self::assertTrue(descriptor_matches($column($reported), $column($wanted)), "$reported is $wanted");
        }
        // The type's words in lower case, an enum's or a set's values as written (maintenance task 22f).
        self::assertSame(["enum('Warrior','Mage') not null", "set('Red','Blue')", 'primary key', 'unique key', 'key'],
            array_map('descriptor_sanitize_type', ["ENUM('Warrior','Mage') NOT NULL", "Set('Red','Blue')", 'PRIMARY INDEX', 'Unique Index', 'INDEX']));
        self::assertTrue(descriptor_matches($column('decimal(10,2)', ['default' => '0.00']), $column('decimal(10,2)', ['default' => 0])));
        self::assertTrue(descriptor_matches($column("enum('a','b')", ['default' => 'a']), $column("enum('a','b')", ['default' => 'A'])));
        self::assertTrue(descriptor_matches($column('int', ['extra' => 'auto_increment']), $column('int(11)', ['extra' => 'AUTO_INCREMENT'])));
        self::assertTrue(descriptor_matches($column('text', ['default' => "it's", 'extra' => 'DEFAULT_GENERATED']), $column('text', ['default' => "it's"])));
        // Real differences.
        foreach ([[$column('int(11)'), $column('int(10)')], [$column('int'), $column('bigint')], [$column('int unsigned'), $column('int')],
                  [$column('varchar(20)'), $column('varchar(40)')], [$column('varchar(20)', ['null' => true]), $column('varchar(20)')],
                  [$column('varchar(20)'), $column('varchar(20)', ['default' => ''])], [$column('varchar(20)', ['default' => 'a']), $column('varchar(20)', ['default' => 'A'])],
                  [$column('int', ['default' => '1']), $column('int', ['default' => '2'])], [$column("enum('a','b')"), $column("enum('a','c')")],
                  // An enum's or a set's values in another case (maintenance task 22f; at 19f355c these read as the same).
                  [$column("enum('warrior','mage')"), $column("enum('Warrior','Mage')")], [$column("set('red','blue')"), $column("set('Red','Blue')")],
                  [$column('int'), $column('int', ['extra' => 'auto_increment'])]] as [$reported, $wanted]) {
            self::assertFalse(descriptor_matches($reported, $wanted), json_encode([$reported, $wanted]) ?: '');
        }
    }
}
