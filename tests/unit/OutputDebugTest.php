<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 22d: debug() (lib/output.php) writes a line's colour, format and line codes as markup, as output()
 * renders them. At a7f5775 it wrote the text as it came, 1.1.2's way, so a staff member with the "Debug output" flag saw
 * the codes themselves: the dragon's lines (lib/dragon_outcomes.php) ended in "`0`n", the slow-event line (lib/events.php)
 * in "`n". A caller's own markup still renders (lib/tabledescriptor.php's <b> and <br>), nothing is escaped that was not
 * before (1.1.2 escaped nothing here), and nothing is written for an account without the flag unless the caller forces
 * it. An array is dump_item()'s lines, each key and value written as a text is since maintenance task 22e: its markup
 * is closed inside each value.
 *
 * Sorts after FreshInstallTest: the last test synchronizes a table on the installed database.
 */
final class OutputDebugTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $saved = [];

    protected function setUp(): void
    {
        require_once 'lib/constants.php';
        require_once 'lib/output.php';
        require_once 'lib/sanitize.php';
        foreach (['session', 'output', 'block_new_output', 'nestedtags', 'DB_PREFIX', 'DB_USEDATACACHE'] as $name) {
            $this->saved[$name] = $GLOBALS[$name] ?? null;
        }
        $GLOBALS['session'] = ['user' => ['superuser' => SU_DEBUG_OUTPUT, 'weapon' => '<b>Sword of Testing</b>']];
        $GLOBALS['output'] = '';
        $GLOBALS['block_new_output'] = false;
        $GLOBALS['nestedtags'] = [];
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }

    /** What debug() writes for $text: the page's output it adds. */
    private function written(mixed $text, bool $force = false): string
    {
        $GLOBALS['output'] = '';
        debug($text, $force);
        return $GLOBALS['output'];
    }

    public function testDebugWritesCodesAsMarkupAndKeepsTheRestAsItWas(): void
    {
        // Codes become markup, as output() renders them: the dragon's lines and the slow-event line, a colour, the
        // format codes and the layout codes. No backtick is left.
        $markup = [
            "DEBUG: 3 modification points total.`0`n" => "DEBUG: 3 modification points total.<br>\n",
            "DEBUG: +1 allocated to attack.`n" => "DEBUG: +1 allocated to attack.<br>\n",
            "DEBUG: +0*5 to hitpoints.`0`n" => "DEBUG: +0*5 to hitpoints.<br>\n",
            "Slow Event (1.21s): forest - findgold`n" => "Slow Event (1.21s): forest - findgold<br>\n",
            "Migrating seenbard.`n" => "Migrating seenbard.<br>\n",
            "`@Green `bbold`b`0 plain" => "<span class='colLtGreen'>Green <b>bold</b></span> plain",
            "`i`b`hall three" => "<i><b><em>all three</em></b></i>",
            "`cCentred`c" => "<div class='rz-center'>Centred</div>",
            "`>right`>`<left`<" => "<div class='rz-float-right'>right</div><div class='rz-float-left'>left</div>",
            "`Hhighlighted`H" => "<span class='navhi'>highlighted</span>",
        ];
        foreach ($markup as $text => $html) {
            $line = $this->written($text);
            self::assertSame("<div class='debug'>" . $html . "</div>\n", $line, $text);
            self::assertStringNotContainsString('`', $line, $text);
        }
        // The markup is closed inside the line, the last opened first: nothing runs on past it. An end tag with none of
        // its kind open is dropped ("`c" then "`H" share appoencode()'s flag, which writes a span's end for the div).
        self::assertSame("<div class='debug'><span class='colLtRed'>Red <b>bold</b></span></div>\n", $this->written("`\$Red `bbold"));
        self::assertSame("<div class='debug'><div class='rz-center'>Centred</div></div>\n", $this->written("`cCentred"));
        self::assertSame("<div class='debug'><div class='rz-center'>AB</div></div>\n", $this->written("`cA`HB"));
        // A doubled backtick is one backtick, as output() writes it. A backtick that ends the text begins no code and is
        // written as it is, with no warning (appoencode() would read past the end). "`w" is written as it is, never the
        // weapon's name.
        self::assertSame("<div class='debug'>a `n b</div>\n", $this->written("a ``n b"));
        self::assertSame("<div class='debug'>ends with `</div>\n", $this->written("ends with `"));
        self::assertSame("<div class='debug'>ends with ``</div>\n", $this->written("ends with ```"));
        $weapon = $this->written("the weapon: `w");
        self::assertSame("<div class='debug'>the weapon: `w</div>\n", $weapon);
        self::assertStringNotContainsString('Sword', $weapon);

        // A caller's own markup renders, and nothing is escaped: lib/tabledescriptor.php's warning and its changed
        // column, whose SQL keeps each backtick as prevent_colors() writes it.
        $warning = "<b>Warning</b>: the descriptor for <b>accounts</b> includes a key which isn't named correctly.<br> \"<b>key-x</b>\"=>array(\"type\"=>\"key\")";
        self::assertSame("<div class='debug'>" . $warning . "</div>\n", $this->written($warning));
        $changed = "Old: " . prevent_colors("`bounty` int(11) unsigned") . "<br>New:" . prevent_colors("`bounty` int(10) unsigned");
        self::assertSame("<div class='debug'>Old: &#0096;bounty&#0096; int(11) unsigned<br>New:&#0096;bounty&#0096; int(10) unsigned</div>\n",
            $this->written($changed));
        self::assertSame("<div class='debug'>a < b & \"c\" &amp; 'd'</div>\n", $this->written("a < b & \"c\" &amp; 'd'"));

        // An array without codes is written as before: dump_item()'s lines, its line codes rendered as appoencode() renders them.
        self::assertSame("<div class='debug'>array(2) {<div class='rz-indent'>'a' = '1'<br>\n'b' = 'x'<br>\n</div>}</div>\n",
            $this->written(['a' => 1, 'b' => 'x']));

        // The page's own open tags are left as they were: a colour open on the page stays open, and "`0" in the line ends
        // none of the page's.
        $GLOBALS['nestedtags'] = ['font' => true, 'b' => false];
        self::assertSame("<div class='debug'>x<br>\n</div>\n", $this->written("`0x`n"));
        self::assertSame("<div class='debug'><b>bold</b></div>\n", $this->written("`bbold"));
        self::assertSame(['font' => true, 'b' => false], $GLOBALS['nestedtags']);

        // Nothing is written for an account without the flag unless the caller forces it; a blocked page still gets the
        // line, and stays blocked.
        $GLOBALS['session']['user']['superuser'] = SU_EDIT_USERS;
        self::assertSame('', $this->written("DEBUG: hidden`n"));
        self::assertSame("<div class='debug'>forced<br>\n</div>\n", $this->written("forced`n", true));
        $GLOBALS['session']['user']['superuser'] = SU_DEBUG_OUTPUT;
        $GLOBALS['block_new_output'] = true;
        self::assertSame("<div class='debug'>blocked page<br>\n</div>\n", $this->written("blocked page`n"));
        self::assertTrue($GLOBALS['block_new_output']);
    }

    /**
     * Maintenance task 22e: an array is dump_item()'s lines, each key and value written as a text is. At 73df037 the whole
     * went through appoencode() alone, as in 1.1.2, so a value's colour or "`c" stayed open past the line (the rest of the
     * page in its colour, or centred), and appoencode()'s state of the page's open codes moved.
     */
    public function testDebugClosesAnArraysMarkupInsideEachValue(): void
    {
        $GLOBALS['nestedtags'] = ['font' => true];
        // A colour in a value is closed at the end of the value, inside its quotes.
        self::assertSame("<div class='debug'>array(2) {<div class='rz-indent'>'name' = '<span class='colLtGreen'>Green</span>'<br>\n"
            . "'plain' = 'x'<br>\n</div>}</div>\n", $this->written(['name' => '`@Green', 'plain' => 'x']));
        self::assertSame(['font' => true], $GLOBALS['nestedtags']);

        // Nested arrays, a centred value, two colours, bold and "`w": each value's markup closes inside it, so the list
        // keeps its shape (each indented block closes after its own entries), and "`w" is written as it is, never the
        // weapon's name.
        $line = $this->written(['name' => '`@Green', 'nested' => ['title' => '`cCentred `$red', 'more' => ['deep' => '`bbold']],
            'weapon' => '`w', 'plain' => 'x']);
        self::assertSame("<div class='debug'>array(4) {<div class='rz-indent'>'name' = '<span class='colLtGreen'>Green</span>'<br>\n"
            . "'nested' = 'array(2) {<div class='rz-indent'>'title' = '<div class='rz-center'>Centred <span class='colLtRed'>red</span></div>'<br>\n"
            . "'more' = 'array(1) {<div class='rz-indent'>'deep' = '<b>bold</b>'<br>\n</div>}'<br>\n"
            . "</div>}'<br>\n"
            . "'weapon' = '`w'<br>\n'plain' = 'x'<br>\n</div>}</div>\n", $line);
        // No tag is left open: each tag the line opens it closes, the last opened first, and it closes none it did not open.
        $open = [];
        preg_match_all('#<(/?)(div|span|b|i|em)\b[^>]*>#i', $line, $tags, PREG_SET_ORDER);
        foreach ($tags as $tag) {
            if ($tag[1] === '') {
                $open[] = strtolower($tag[2]);
                continue;
            }
            self::assertSame(strtolower($tag[2]), array_pop($open), $line);
        }
        self::assertSame([], $open, $line);
        self::assertStringNotContainsString('Sword', $line);
        // The page's own open codes are left as they were.
        self::assertSame(['font' => true], $GLOBALS['nestedtags']);

        // A stored array's text is shown as that array, as dump_item() shows it, its values written the same way.
        self::assertSame("<div class='debug'>array(1) {<div class='rz-indent'>'stored' = 'array(1) {<div class='rz-indent'>"
            . "'a' = '<span class='colLtGreen'>x</span>'<br>\n</div>}'<br>\n</div>}</div>\n",
            $this->written(['stored' => serialize(['a' => '`@x'])]));
    }

    public function testSynctablesLinesKeepTheirBackticks(): void
    {
        if (!getenv('RESURRECTION_TEST_DB_HOST')) self::markTestSkipped('Requires disposable installed database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        require_once 'lib/dbwrapper_pdo.php';
        require_once 'lib/datacache.php';
        require_once 'lib/settings.php';
        require_once 'lib/tabledescriptor.php';
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        // output()'s own lines ("Table ... created.") are left out: they need the translator. debug() writes its lines on
        // a blocked page.
        $GLOBALS['block_new_output'] = true;
        $table = 'rz_maint22d_debug';
        db_query('DROP TABLE IF EXISTS ' . db_identifier($table));
        // Text columns, nullable. At 73df037 synctable() read every column as nullable, and on MySQL 8.4 every int(N) as
        // changed; since maintenance task 22e it compares each as the server reports it (tests/unit/SyncTableTest.php).
        $descriptor = [
            'bounty' => ['name' => 'bounty', 'type' => 'varchar(20)', 'null' => true],
            'amount' => ['name' => 'amount', 'type' => 'varchar(10)', 'null' => true],
        ];
        try {
            // A new table: its CREATE TABLE line. "`b" of "`bounty`" was a code (bold), "`a" of "`amount`" none.
            $GLOBALS['output'] = '';
            synctable($table, $descriptor);
            $created = $GLOBALS['output'];
            self::assertTrue(db_table_exists($table));
            self::assertSame("<div class='debug'>CREATE TABLE &#0096;{$table}&#0096; (\n&#0096;bounty&#0096; varchar(20) ,\n&#0096;amount&#0096; varchar(10) )"
                . " ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci</div>\n", $created);
            // A changed column: its Old and New line, then the ALTER TABLE line, which nl2br() breaks. Since maintenance task
            // 22e its names are in backticks too (tests/unit/SyncTableTest.php).
            $descriptor['amount']['type'] = 'varchar(40)';
            $GLOBALS['output'] = '';
            self::assertSame(1, synctable($table, $descriptor));
            self::assertSame("<div class='debug'>Old: &#0096;amount&#0096; varchar(10) <br>New:&#0096;amount&#0096; varchar(40) </div>\n"
                . "<div class='debug'>ALTER TABLE &#0096;{$table}&#0096; <br />\nCHANGE &#0096;amount&#0096; &#0096;amount&#0096; varchar(40) </div>\n", $GLOBALS['output']);
            // The same descriptor again: no change, and no line.
            $GLOBALS['output'] = '';
            self::assertNull(synctable($table, $descriptor));
            self::assertSame('', $GLOBALS['output']);
        } finally {
            db_query('DROP TABLE IF EXISTS ' . db_identifier($table));
        }
    }
}
