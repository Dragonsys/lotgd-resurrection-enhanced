<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;
require_once __DIR__ . '/../support/test_tree.php';

/**
 * The staff shell and the template checks (Maintenance task 13, TESTS 6; docs/MAINT13-20261202.md). A staff page renders
 * in the staff shell through the one template, templates/resurrection.htm, and the same page_header() and page_footer()
 * as a player page: prepare_template()'s checks (1.1.2's required tags, its XOR copyright tag, the attribution line in
 * the footer and the popup footer) guard it, and a template that fails them is replaced by the safe frame
 * (src/Ui/SafeFrame.php) for a staff page exactly as for a player page.
 *
 * In a tree whose template lacks {copyright} (the 1.1.2 credit line and the license block with its link, which
 * prepare_template() puts in that one tag), {source} (the version line's source link), {version} (the version line) or the
 * attribution line, has a changed attribution link, or is missing, three pages are rendered: the village for a player,
 * the village for a staff member and Staff home (staff/superuser.php) for the same staff member. All three are the safe frame,
 * each writes the same refusal with the same reasons to the error log, the staff member's two pages show the same
 * notice and the player's none, and the footer (the credit line, the license link, the version line with its source link and
 * the attribution line) is the same bytes on all three, its two lines that change with every request aside. Staff home
 * is still the shell inside the safe frame: its body class, its side navigation and no character panel.
 *
 * With the template as it ships, nothing is refused or logged, Staff home is the shell and the village the player
 * frame, and their footers are the same bytes. A template made before the shell (without its parts and its three tags,
 * as a host may keep from 1.1.0-rc.1) passes the checks as before: Staff home is still the shell, its parts taken from
 * the safe frame, the page's own links after the side navigation, and the footer the template's.
 *
 * The test does not depend on the order it runs in: an installed database is used as it is; an empty one is installed
 * here with scripts/install.php --modules=none and emptied again afterwards. The two accounts it creates are removed and
 * the clock settings it pins (tests/unit/GameClock.php) are restored.
 */
final class StaffShellTemplateTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string COPYRIGHT = 'Game Design and Code: Copyright &copy; 2002-2005, Eric Stevens & JT Traub, &copy; 2006-2007, Dragonprime Development Team';
    private const string LICENSE = "This work is licensed under a <a rel='license' href='http://creativecommons.org/licenses/by-nc-sa/2.0/' target='_blank'>Creative Commons License</a>";
    private const string SOURCE = ">LoGD: Enhanced " . \Resurrection\Version::CURRENT . "</a>";
    private const string VERSION = '<div class="rz-footer-meta">Version: <a href=';
    private const string ATTRIBUTION = 'based on <a href="https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection" target="_blank" rel="noopener">Resurrection</a> by <a href="https://phoenix233.com" target="_blank" rel="noopener">Phoenix 2:33 LLC</a> and <a href="https://jimlunsford.com" target="_blank" rel="noopener">Jim Lunsford</a>';
    private const string REFUSED = 'Resurrection: templates/resurrection.htm was refused; the safe frame is used: ';
    private const string NOTICE = '<div class="rz-template-notice" role="alert"><b>You have one or more errors in your template page!</b><br>';
    /** Every editor's flag (PopupAdminRenderTest's staff): no debug output, source viewer, SQL console, payment log or translator. */
    private const int STAFF = 80206847 & ~262144;
    /** The shell's parts in the template (lib/staff_shell.php, RESURRECTION_STAFF_PARTS) and its tags. */
    private const array PARTS = ['staffmark', 'staffnavstart', 'staffnavend', 'staffnavhead', 'staffnavsub', 'staffback', 'pagenav'];
    private const array TAGS = ['{bodyclass}', '{staffmark}', '{pagenav}'];

    public function testTheShellFailsTheTemplateChecksExactlyAsAPlayerPageDoes(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $root = (string)realpath(self::ROOT);
        $work = sys_get_temp_dir() . '/resurrection-staff-shell-template-' . bin2hex(random_bytes(6));
        $tree = $work . '/tree';
        $broken = $work . '/broken';
        mkdir($tree . '/.sessions', 0700, true);
        mkdir($broken . '/templates', 0700, true);
        mkdir($broken . '/.sessions', 0700);
        $installed = false;
        $accounts = [];
        $clock = null;
        try {
            foreach (scandir($root) ?: [] as $entry) {
                if (in_array($entry, ['.', '..', '.git', 'dbconnect.php'], true)) { continue; }
                resurrection_test_tree_entry($root, $entry, $tree);
                // The broken tree: the same files, but templates/ of its own.
                if ($entry !== 'templates') { resurrection_test_tree_entry($root, $entry, $broken); }
            }
            file_put_contents($tree . '/dbconnect.php', LegacyConfig::render(['DB_HOST' => $host,
                'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'), 'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'),
                'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '', 'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '']));
            chmod($tree . '/dbconnect.php', 0600);
            copy($tree . '/dbconnect.php', $broken . '/dbconnect.php');
            $state = $this->php($tree, 'echo resurrection_install_state();');
            self::assertContains($state, ['empty', 'installed'], 'The disposable test database must be empty or installed.');
            if ($state === 'empty') {
                [$code, $out, $err] = $this->process([PHP_BINARY, 'scripts/install.php', '--modules=none', $tree . '/dbconnect.php'], $root,
                    ['RESURRECTION_ADMIN_LOGIN' => 'StaffShellTemplateAdmin', 'RESURRECTION_ADMIN_PASSWORD' => 'Synthetic staff shell template password'] + getenv());
                self::assertSame(0, $code, $err . $out);
                $installed = true;
            }
            // The clock the footer's countdown is read from, pinned (no new day during the test) and restored afterwards.
            $clock = json_decode($this->php($tree, 'echo json_encode(db_query("SELECT setting, value FROM settings WHERE setting IN (?, ?, ?)", true, ["game_epoch", "gameoffsetseconds", "daysperday"]));'), true);
            foreach (GameClock::settings() as $name => $value) {
                $this->php($tree, 'savesetting(' . var_export($name, true) . ', ' . var_export($value, true) . ');');
            }
            foreach (['player' => ['StaffShellTemplatePlayer', 0], 'staff' => ['StaffShellTemplateStaff', self::STAFF]] as $role => [$login, $flags]) {
                $id = (int)$this->php($tree, 'require_once "lib/accounts.php"; $id = resurrection_create_account(' . var_export($login, true) . ', "Synthetic staff shell template password");'
                    . ' db_query("UPDATE accounts SET superuser=? WHERE acctid=?", true, [' . $flags . ', $id]); echo $id;');
                self::assertGreaterThan(0, $id);
                $version = (int)$this->php($tree, 'echo db_query("SELECT authversion FROM accounts WHERE acctid=?", true, [' . $id . '])[0]["authversion"];');
                $accounts[$role] = ['acctid' => $id, 'authversion' => $version, 'superuser' => $flags];
            }
            $pages = ['the player\'s village' => ['village.php', 'player'], 'the staff member\'s village' => ['village.php', 'staff'], 'Staff home' => ['staff/superuser.php', 'staff']];
            $log = $work . '/php-error.log';

            // The template as it ships: nothing refused, Staff home in the shell, the village in the player frame, and the
            // same footer on all three.
            $shown = [];
            foreach ($pages as $label => [$script, $role]) {
                if (is_file($log)) { unlink($log); }
                $shown[$label] = $this->render($tree, $work, $script, $accounts[$role], $log);
                self::assertFalse(is_file($log) && filesize($log) > 0, $label . ': nothing logged: ' . (is_file($log) ? (string)file_get_contents($log) : ''));
                self::assertStringNotContainsString('rz-safe-frame', $shown[$label], $label);
                self::assertStringNotContainsString('rz-template-notice', $shown[$label], $label);
            }
            self::assertSame(1, substr_count($shown['the player\'s village'], '<body class="rz-page">'));
            self::assertSame(1, substr_count($shown['the staff member\'s village'], '<body class="rz-page">'));
            $this->assertShell($shown['Staff home'], 'Staff home', '<body class="rz-page rz-staff">');
            $this->assertSameFooter($shown, 'the template');

            // The broken tree, one refusal at a time.
            $source = (string)file_get_contents($root . '/templates/resurrection.htm');
            self::assertSame(2, substr_count($source, '{copyright}'));
            self::assertSame(1, substr_count($source, '{source}'));
            self::assertSame(1, substr_count($source, '{version}'));
            self::assertSame(2, substr_count($source, self::ATTRIBUTION));
            $variants = [
                'no {copyright}: no credit line and no license link' => [str_replace('{copyright}', '', $source), 'You do not have {copyright} defined in either your header or footer', 2],
                'no {source}: no source link' => [str_replace('{source}', '', $source), 'You do not have {source} defined in either your header or footer', 1],
                'no {version}: no version line' => [str_replace('{version}', '', $source), 'You do not have {version} defined in either your header or footer', 1],
                'no attribution line' => [str_replace(self::ATTRIBUTION, '', $source), 'You do not have the credit to Resurrection, with its three links, in both your footer and popupfoot', 1],
                'a changed attribution link' => [(string)preg_replace('#https://phoenix233\.com#', 'https://phoenix233.example', $source, 1),
                    'You do not have the credit to Resurrection, with its three links, in both your footer and popupfoot', 1],
                'no template file' => [null, 'The template file templates/resurrection.htm is missing or cannot be read', 1],
            ];
            foreach ($variants as $variant => [$text, $reason, $times]) {
                // No @: an earlier test's error handler may still throw on a suppressed warning.
                if (is_file($broken . '/templates/resurrection.htm')) { unlink($broken . '/templates/resurrection.htm'); }
                if ($text !== null) { file_put_contents($broken . '/templates/resurrection.htm', $text); }
                $shown = [];
                $logged = [];
                foreach ($pages as $label => [$script, $role]) {
                    if (is_file($log)) { unlink($log); }
                    $shown[$label] = $this->render($broken, $work, $script, $accounts[$role], $log);
                    // The refusal as written, without the log's time stamps.
                    $logged[$label] = (string)preg_replace('/^\[[^\]]*\] /m', '', is_file($log) ? (string)file_get_contents($log) : '');
                    self::assertSame(1, substr_count($logged[$label], self::REFUSED), $variant . ', ' . $label);
                    // Twice for {copyright}, as in 1.1.2: once for "copyright" in the list of tags that must appear, once for the
                    // tag the check adds to that list as the XOR of $y2 and $z2. Nothing else is missing.
                    self::assertSame($times, substr_count($logged[$label], $reason), $variant . ', ' . $label);
                    self::assertSame($times, substr_count($logged[$label], 'You do not have ') + substr_count($logged[$label], 'The template file '), $variant . ', ' . $label . ': only that is missing');
                }
                // Each page refused the same way: the same refusal, the same reasons.
                self::assertSame($logged['the player\'s village'], $logged['the staff member\'s village'], $variant);
                self::assertSame($logged['the player\'s village'], $logged['Staff home'], $variant);
                // The safe frame on all three; Staff home still the shell inside it.
                self::assertSame(1, substr_count($shown['the player\'s village'], '<body class="rz-page rz-safe-frame">'), $variant);
                self::assertSame(1, substr_count($shown['the staff member\'s village'], '<body class="rz-page rz-safe-frame">'), $variant);
                $this->assertShell($shown['Staff home'], $variant . ', Staff home', '<body class="rz-page rz-safe-frame rz-staff">');
                // The notice, for staff only, the same on the staff member's two pages, inside the content.
                self::assertStringNotContainsString('rz-template-notice', $shown['the player\'s village'], $variant);
                $notices = [];
                foreach (['the staff member\'s village', 'Staff home'] as $label) {
                    self::assertSame(1, substr_count($shown[$label], self::NOTICE), $variant . ', ' . $label);
                    self::assertGreaterThan(strpos($shown[$label], '<div class="rz-card rz-content">'), strpos($shown[$label], self::NOTICE), $variant . ', ' . $label);
                    self::assertSame(1, preg_match('#<div class="rz-template-notice" role="alert">.*?</div>#s', $shown[$label], $notice), $variant . ', ' . $label);
                    $notices[$label] = $notice[0];
                }
                self::assertSame($notices['the staff member\'s village'], $notices['Staff home'], $variant);
                $this->assertSameFooter($shown, $variant);
            }

            // A template made before the shell: none of its parts or tags. It passes the checks; Staff home is still the
            // shell, from the safe frame's parts, with the page's own links after its side navigation.
            $old = $source;
            foreach (self::PARTS as $part) {
                self::assertSame(1, preg_match('#<!--!' . $part . '-->[^\n]*\n#', $old), $part);
                $old = (string)preg_replace('#<!--!' . $part . '-->[^\n]*\n#', '', $old);
            }
            $old = str_replace(self::TAGS, '', $old);
            file_put_contents($broken . '/templates/resurrection.htm', $old);
            $shown = [];
            foreach ($pages as $label => [$script, $role]) {
                if (is_file($log)) { unlink($log); }
                $shown[$label] = $this->render($broken, $work, $script, $accounts[$role], $log);
                self::assertFalse(is_file($log) && filesize($log) > 0, 'a template before the shell, ' . $label . ': nothing logged: ' . (is_file($log) ? (string)file_get_contents($log) : ''));
                self::assertStringNotContainsString('rz-safe-frame', $shown[$label], $label);
                self::assertStringNotContainsString('rz-staffmark', $shown[$label], $label);
            }
            $this->assertShell($shown['Staff home'], 'a template before the shell, Staff home', '<body class="rz-page">', false);
            $this->assertSameFooter($shown, 'a template before the shell');
        } finally {
            $cleanup = [];
            foreach ($accounts as $account) {
                $cleanup[] = $this->php($tree, 'foreach (["accounts_output", "accounts"] as $t) db_query("DELETE FROM " . db_identifier($t) . " WHERE acctid=?", true, [' . $account['acctid'] . ']); echo "removed";', false);
            }
            if (is_array($clock) && !$installed) {
                $restore = 'db_query("DELETE FROM settings WHERE setting IN (?, ?, ?)", true, ["game_epoch", "gameoffsetseconds", "daysperday"]);';
                foreach ($clock as $row) {
                    $restore .= ' db_query("INSERT INTO settings (setting, value) VALUES (?, ?)", true, [' . var_export($row['setting'], true) . ', ' . var_export($row['value'], true) . ']);';
                }
                $cleanup[] = $this->php($tree, $restore . ' echo "clock restored";', false);
            }
            // Only an install this test made in the disposable database: empty it again for the tests that follow.
            if ($installed) {
                $cleanup[] = $this->php($tree, 'foreach (array_column(db_query("SHOW TABLES"), "Tables_in_resurrection_test") as $t) db_query("DROP TABLE " . db_identifier($t)); echo resurrection_install_state();', false);
            }
            $this->remove($work);
        }
        self::assertSame(array_merge(array_fill(0, count($accounts), 'removed'), is_array($clock) && !$installed ? ['clock restored'] : [], $installed ? ['empty'] : []), $cleanup);
    }

    /**
     * Staff home in the shell: the body as given, the Staff mark in the header (with the template's parts), the side
     * navigation with Staff home marked current, Back to the game at its end, no character panel and no badges.
     */
    private function assertShell(string $page, string $label, string $body, bool $parts = true): void
    {
        self::assertSame(1, substr_count($page, $body), $label);
        self::assertSame($parts ? 1 : 0, substr_count($page, '<span class="rz-staffmark">Staff</span>'), $label);
        self::assertSame(1, substr_count($page, '<details class="rz-staffmenu">'), $label);
        self::assertSame(1, substr_count($page, '<nav class="rz-staffnav" id="rz-staffnav" aria-label="Staff">'), $label);
        self::assertSame(1, preg_match('#<a href="staff/superuser\.php[^"]*"[^>]*class="rz-navitem nav" aria-current="page"[^>]*>.*?<span class="rz-navlabel">Staff home</span></a>#s', $page), $label);
        self::assertSame(1, preg_match('#<div class="rz-staffnav-back"><a href="village\.php[^"]*"[^>]*>.*?<span class="rz-navlabel">Back to the game</span></a>\s*</div>#s', $page), $label);
        self::assertSame(1, preg_match('#<aside class="rz-character" id="rz-character" aria-label="Character">\s*<div class="rz-character-inner"></div>\s*</aside>#', $page), $label);
        foreach (['rz-statsection', 'rz-petition-badges', 'rz-control-motd', 'rz-control-petition', 'rz-tabbar', 'rz-phonehead', '<nav class="rz-nav"'] as $absent) {
            self::assertStringNotContainsString($absent, $page, $label . ': ' . $absent);
        }
    }

    /**
     * The same footer on every page shown: its bytes, the next new day's time and the page generation line aside; the
     * credit line, the license link, the version line with its source link and the attribution line once each in it. The
     * staff member's two pages have the same bytes; the player's differ only where 1.1.2 made them differ.
     *
     * @param array<string, string> $shown
     */
    private function assertSameFooter(array $shown, string $label): void
    {
        $footers = [];
        foreach ($shown as $page => $text) {
            self::assertSame(1, preg_match_all('#<footer class="rz-footer">.*?</footer>#s', $text, $found), $label . ', ' . $page);
            $footer = $found[0][0];
            foreach ([self::COPYRIGHT, self::LICENSE, self::SOURCE, self::VERSION, self::ATTRIBUTION] as $part) {
                self::assertSame(1, substr_count($footer, $part), $label . ', ' . $page . ': ' . $part);
            }
            self::assertGreaterThan(strpos($footer, self::COPYRIGHT), strpos($footer, self::ATTRIBUTION), $label . ', ' . $page);
            $footer = (string)preg_replace('#<span class="rz-newday">Next new day in [0-9]+h [0-9]+m</span>#', '<span class="rz-newday">{newday}</span>', $footer, -1, $newday);
            $footer = (string)preg_replace('#<span class="rz-pagegen">Page gen: [0-9.]+s / [0-9]+ queries \([0-9.]+s\), Ave: [0-9.]+s - [0-9.]+/[0-9.]+</span>#', '<span class="rz-pagegen">{pagegen}</span>', $footer, -1, $pagegen);
            self::assertSame([1, 1], [$newday, $pagegen], $label . ', ' . $page);
            $footers[$page] = $footer;
        }
        // The staff member's game page and staff page: the same bytes.
        self::assertSame($footers['the staff member\'s village'], $footers['Staff home'], $label);
        // The player's: the same but for the indentation of the license block's hidden RDF comment. 1.1.2's license
        // check (lib/common.php, kept exactly) gives an account without staff flags the block as its encoded copy holds it,
        // indented with spaces, and staff the $license string, indented with tabs: so at b2780d0 too.
        $unindented = static fn (string $footer): string => (string)preg_replace('/^[ \t]+/m', '', $footer);
        self::assertSame($unindented($footers['the staff member\'s village']), $unindented($footers['the player\'s village']), $label);
    }

    /**
     * One GET of a page as a signed-in account, rendered by the PHP CLI with output_buffering=0 (TemplateRenderTest's
     * render()): the session the game started at login, the page the account's one allowed navigation.
     *
     * @param array{acctid: int, authversion: int, superuser: int} $account
     */
    private function render(string $tree, string $work, string $script, array $account, string $errorLog): string
    {
        $this->php($tree, 'db_query("UPDATE accounts SET loggedin=1, allowednavs=?, restorepage=?, laston=?, lasthit=? WHERE acctid=?", true, [serialize([' . var_export(\Resurrection\Http\PageAddress::key($script), true) . ' => true]), "", date("Y-m-d H:i:s"), date("Y-m-d H:i:s", time() + 60), ' . $account['acctid'] . ']);');
        file_put_contents($work . '/page.php', "<?php\n" .
            "\$_SERVER = ['SCRIPT_NAME' => '/$script', 'PHP_SELF' => '/$script', 'REQUEST_URI' => '/$script', 'QUERY_STRING' => '',\n" .
            "    'REQUEST_METHOD' => 'GET', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '127.0.0.1',\n" .
            "    'HTTP_HOST' => 'localhost'] + \$_SERVER;\n" .
            "\$_GET = [];\n" .
            "session_save_path(" . var_export($tree . '/.sessions', true) . "); session_start();\n" .
            "\$_SESSION = ['session' => ['loggedin' => true, 'lasthit' => time(), 'allowednavs' => [], 'user' => ['acctid' => {$account['acctid']}, 'loggedin' => true]],\n" .
            "    'auth_version' => {$account['authversion']}, 'auth_privileges' => {$account['superuser']}];\n" .
            "require '$script';\n");
        [$code, $out, $err] = $this->process([PHP_BINARY, '-d', 'output_buffering=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
            '-d', 'error_log=' . $errorLog, '-d', 'session.save_path=' . $tree . '/.sessions', $work . '/page.php'], $tree);
        self::assertSame(0, $code, $script . ': ' . $err . substr($out, 0, 2000));
        self::assertSame('', $err, $script);
        self::assertStringStartsWith("<!DOCTYPE html>\n<html lang=\"en\">", $out, $script);
        self::assertStringEndsWith("</html>\n", $out, $script);
        return $out;
    }

    /**
     * Runs PHP code with the tree's dbconnect.php and the database libraries loaded, in a separate process. The
     * libraries load lib/all_tables.php, whose trailing newline is discarded as every loader does.
     */
    private function php(string $tree, string $code, bool $assert = true): string
    {
        // Any PHP message ends the child with an error that names it, as the game's own handler does, and fails here with
        // both streams shown (maintenance task 22f: with CI's display_errors=1 a message is printed before the output).
        $preamble = 'set_error_handler(static function (int $s, string $m, string $f, int $l): never { throw new ErrorException($m, 0, $s, $f, $l); });'
            . ' require "dbconnect.php"; ob_start(); foreach (["dbwrapper_pdo", "constants", "datacache", "settings", "installer/fresh_install"] as $l) require "lib/" . $l . ".php";'
            . ' ob_end_clean(); $DB_USEDATACACHE = 0; db_connect($DB_HOST, $DB_USER, $DB_PASS) && db_select_db($DB_NAME) or exit(2);';
        [$exit, $out, $err] = $this->process([PHP_BINARY, '-r', $preamble . ' ' . $code], $tree);
        if ($assert) { self::assertSame([0, ''], [$exit, $err], $err . $out); }
        return $exit === 0 && $err === '' ? $out : "exit $exit: $err$out";
    }

    /**
     * @param list<string> $command
     * @param array<string, string>|null $environment
     * @return array{0: int, 1: string, 2: string}
     */
    private function process(array $command, string $directory, ?array $environment = null): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);
        self::assertIsResource($process);
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        return [proc_close($process), $out, $err];
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) { unlink($path); return; }
        if (!is_dir($path)) { return; }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') { $this->remove($path . '/' . $entry); }
        }
        rmdir($path);
    }
}
