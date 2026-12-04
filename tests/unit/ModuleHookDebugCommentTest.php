<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 22b: the comment modulehook() writes on each hook for a staff member with the "Debug output" flag
 * (SU_DEBUG_OUTPUT). At e9faf7c it passed every argument that was not an array or an object to substr(), which PHP 8
 * refuses for a null: the page stopped with a 500 (Accounts and Bans: clanranks' clanid; a bio of a character without a
 * clan: biotop's clanname; a forest fight: creatureencounter's creaturewin). Every value is now written as text, cut to
 * 25 characters and escaped, so that none can end the comment early.
 *
 * Sorts after FreshInstallTest: the second test raises a hook on the installed database.
 */
final class ModuleHookDebugCommentTest extends TestCase
{
    public function testEveryValueIsWrittenAsText(): void
    {
        require_once 'lib/constants.php';
        require_once 'lib/modules.php';
        $value = static fn(mixed $v): string => resurrection_hook_comment_value($v, 'UTF-8');
        self::assertSame('null', $value(null));
        self::assertSame('true', $value(true));
        self::assertSame('false', $value(false));
        self::assertSame('0', $value(0));
        self::assertSame('42', $value(42));
        self::assertSame('1.5', $value(1.5));
        self::assertSame('', $value(''));
        self::assertSame('Applicant', $value('Applicant'));
        self::assertSame('array(0)', $value([]));
        self::assertSame('array(2)', $value(['a', 'b']));
        self::assertSame('object(stdClass)', $value(new \stdClass()));
        // Cut to 25 characters, as 1.1.2 cut them, then escaped.
        self::assertSame('abcdefghijklmnopqrstuvwxy', $value('abcdefghijklmnopqrstuvwxyz0123'));
        self::assertSame('&lt;b&gt;bold&lt;/b&gt; &amp; &quot;q&quot;', $value('<b>bold</b> & "q"'));
        // No value can end the comment early: "-->" and "--!>" lose their ">".
        self::assertSame('x --&gt; y --!&gt; z', $value('x --> y --!> z'));
        foreach (['-->', '--!>', '>', 'a-->b', str_repeat('-', 24) . '>'] as $text) {
            self::assertStringNotContainsString('>', $value($text), $text);
        }
    }

    public function testTheHookCommentWritesANullArgumentAndCannotBeEndedEarly(): void
    {
        if (!getenv('RESURRECTION_TEST_DB_HOST')) self::markTestSkipped('Requires disposable installed database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        require_once 'lib/constants.php';
        require_once 'lib/dbwrapper_pdo.php';
        require_once 'lib/datacache.php';
        require_once 'lib/settings.php';
        require_once 'lib/output.php';
        require_once 'lib/modules.php';
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $saved = [];
        foreach (['DB_PREFIX', 'DB_USEDATACACHE', 'session', 'output', 'block_new_output', 'modulehook_queries'] as $name) {
            $saved[$name] = $GLOBALS[$name] ?? null;
        }
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['acctid' => 0, 'superuser' => SU_DEBUG_OUTPUT]];
        $GLOBALS['output'] = '';
        $GLOBALS['block_new_output'] = false;
        $GLOBALS['modulehook_queries'] = [];
        try {
            $args = ['ranks' => [1 => 'Member'], 'clanid' => null, 'on' => true, 'off' => false, 'count' => 7, 'share' => 0.25,
                'name' => 'Sir --> Robin', 'object' => new \stdClass(), 'k-->' => 'v'];
            $returned = modulehook('maint22b-unhooked', $args);
            self::assertSame($args, $returned);
            $comment = $GLOBALS['output'];
            self::assertSame("<!--Module Hook: maint22b-unhooked; allow inactive: false; only this module: any module\n"
                . "  arg: ranks = array(1)\n  arg: clanid = null\n  arg: on = true\n  arg: off = false\n  arg: count = 7\n"
                . "  arg: share = 0.25\n  arg: name = Sir --&gt; Robin\n  arg: object = object(stdClass)\n  arg: k--&gt; = v\n  -->\n", $comment);
            // The comment ends once, at its own end.
            self::assertSame(1, substr_count($comment, '-->'));
            self::assertStringEndsWith("  -->\n", $comment);
            // Without the flag, no comment.
            $GLOBALS['output'] = '';
            $GLOBALS['session']['user']['superuser'] = 0;
            modulehook('maint22b-unhooked-too', $args);
            self::assertSame('', $GLOBALS['output']);
        } finally {
            foreach ($saved as $name => $value) {
                $GLOBALS[$name] = $value;
            }
        }
    }
}
