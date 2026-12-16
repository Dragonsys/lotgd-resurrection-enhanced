<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;

/**
 * The battle log folds runs of ordinary rounds (maintenance task 93, issue #34).
 *
 * A multi-round fight ("For 5 Rounds", "For 10 Rounds", "Until End") prints every hit. Three or more rounds in a row that
 * hold only plain hits and misses are now one item: a closed details element whose summary says how many rounds, the
 * damage dealt and the damage taken, with the rounds themselves inside. Any other line (a buff's message, a power move,
 * a riposte, experience, a module's text), the blow that ends the fight and the last round are never folded. A single
 * round looks as it did. The preference `fightsummary` (on unless stored as 0) turns folding off.
 *
 * Fights are played through their routes as FightLogSummaryTest plays them (the entry form, the automatic fighting form,
 * each POST with the page's tokens, one PHP session), the same fight with mt_rand seeded alike with and without the
 * preference, so what the folded log hides is compared line by line with the unfolded one.
 */
final class FightLogSummaryTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string PASSWORD = 'Synthetic fight log test password';
    private const array SETTINGS = ['autofight' => '1', 'autofightfull' => '1', 'forestchance' => '0', 'gravechance' => '0'];
    /** The ordinary lines, dealt (hit, riposte) and taken (hit, riposted) damage: group 1 or 2, then 3 or 4. */
    private const string ORDINARY = '/\A(?:You hit .+ for (\d+) points of damage!|.+ tries to hit you but you RIPOSTE for (\d+) points of damage!'
        . '|.+ hits you for (\d+) points of damage!|You try to hit .+ but are RIPOSTED for (\d+) points of damage!'
        . '|You try to hit .+ but MISS!|.+ tries to hit you but MISSES!)\z/';

    private static string $tree = '';
    private static string $work = '';
    private static bool $installed = false;
    /** @var array<string, list<array{value: string}>> */
    private static array $saved = [];
    /** @var array<string, int> */
    private static array $steps = [];

    public static function setUpBeforeClass(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { return; }
        $root = (string)realpath(self::ROOT);
        self::$work = sys_get_temp_dir() . '/resurrection-fight-log-' . bin2hex(random_bytes(6));
        self::$tree = self::$work . '/tree';
        mkdir(self::$tree . '/.sessions', 0700, true);
        foreach (scandir($root) ?: [] as $entry) {
            if (in_array($entry, ['.', '..', '.git', 'dbconnect.php'], true)) { continue; }
            symlink($root . '/' . $entry, self::$tree . '/' . $entry);
        }
        file_put_contents(self::$tree . '/dbconnect.php', LegacyConfig::render(['DB_HOST' => $host,
            'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'), 'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'),
            'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '', 'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '']));
        chmod(self::$tree . '/dbconnect.php', 0600);
        $state = self::php('echo resurrection_install_state();');
        if ($state === 'empty') {
            [$code, $out, $err] = self::process([PHP_BINARY, 'scripts/install.php', '--modules=none', self::$tree . '/dbconnect.php'], $root,
                ['RESURRECTION_ADMIN_LOGIN' => 'FightLogAdmin', 'RESURRECTION_ADMIN_PASSWORD' => 'Synthetic fight log admin password'] + getenv());
            if ($code !== 0) { throw new \RuntimeException('Install failed: ' . $err . $out); }
            self::$installed = true;
        } elseif ($state !== 'installed') {
            throw new \RuntimeException('The disposable test database must be empty or installed, not ' . $state);
        }
        $settings = self::SETTINGS + GameClock::settings();
        $names = var_export(array_keys($settings), true);
        self::$saved = json_decode(self::php('$s = []; foreach (' . $names . ' as $n) $s[$n] = db_query("SELECT value FROM settings WHERE setting=?", true, [$n]); echo json_encode($s);'), true);
        foreach ($settings as $name => $value) { self::php('savesetting(' . var_export($name, true) . ', ' . var_export($value, true) . ');'); }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$tree === '') { return; }
        try {
            if (self::$installed) {
                self::php('foreach (array_column(db_query("SHOW TABLES"), "Tables_in_resurrection_test") as $t) db_query("DROP TABLE " . db_identifier($t));');
            } else {
                $restore = '';
                foreach (self::$saved as $name => $rows) {
                    $restore .= 'db_query("DELETE FROM settings WHERE setting=?", true, [' . var_export($name, true) . ']);';
                    foreach ($rows as $row) {
                        $restore .= ' db_query("INSERT INTO settings (setting, value) VALUES (?, ?)", true, [' . var_export($name, true) . ', ' . var_export($row['value'], true) . ']);';
                    }
                }
                if ($restore !== '') { self::php($restore); }
            }
        } finally {
            self::remove(self::$work);
            self::$tree = '';
        }
    }

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
    }

    /** The same forest fight with and without the preference: the folded log says the same, in fewer items. */
    public function testRunsOfOrdinaryRoundsAreFoldedAndNothingIsLost(): void
    {
        $fields = ['level' => 5, 'hitpoints' => 3000, 'maxhitpoints' => 3000, 'attack' => 1, 'defense' => 0];
        $plain = $this->autoRun($fields, ['fightsummary' => '0'], 'RzLogOff', 'ten');
        $folded = $this->autoRun($fields, [], 'RzLogOn', 'ten');
        self::assertSame(0, $plain['runs'], 'the preference off: no folded item');
        self::assertGreaterThanOrEqual(1, $folded['runs'], json_encode($plain['rounds']));
        // Nothing is lost: the folded log's rounds, runs opened, are the plain log's rounds, line for line.
        self::assertSame($plain['rounds'], $folded['rounds'], 'every round is still in the page');
        self::assertSame(count($plain['rounds']), $folded['count'], 'the same fight');
        self::assertLessThan(count($plain['items']), count($folded['items']), 'fewer items to read');
    }

    /** What a folded run holds and says: three or more rounds of plain hits and misses, with their totals. */
    public function testAFoldedRunHoldsOnlyOrdinaryRoundsAndSaysTheirTotals(): void
    {
        $fields = ['level' => 5, 'hitpoints' => 3000, 'maxhitpoints' => 3000, 'attack' => 1, 'defense' => 0];
        $folded = $this->autoRun($fields, [], 'RzLogRun', 'ten');
        self::assertGreaterThanOrEqual(1, $folded['runs']);
        $last = count($folded['items']) - 1;
        $straight = 0;
        foreach ($folded['items'] as $index => $item) {
            if ($item['run'] === null) {
                // Outside a run: never three ordinary rounds in a row (except the last round, always shown).
                $straight = ($index < $last && $this->isOrdinary($item['lines'])) ? $straight + 1 : 0;
                self::assertLessThan(3, $straight, 'three ordinary rounds in a row stay unfolded at item ' . $index);
                continue;
            }
            $straight = 0;
            self::assertNotSame($last, $index, 'the last round is never folded');
            self::assertFalse($item['open'], 'a run starts closed');
            self::assertGreaterThanOrEqual(3, count($item['run']), 'a run is three rounds or more');
            $dealt = 0; $taken = 0;
            foreach ($item['run'] as $lines) {
                self::assertTrue($this->isOrdinary($lines), 'only ordinary lines in a run: ' . implode(' | ', $lines));
                foreach ($lines as $line) {
                    preg_match(self::ORDINARY, $line, $m);
                    $dealt += (int)($m[1] ?? 0) + (int)($m[2] ?? 0);
                    $taken += (int)($m[3] ?? 0) + (int)($m[4] ?? 0);
                }
            }
            self::assertSame(sprintf('%d rounds: you dealt %d damage and took %d damage.', count($item['run']), $dealt, $taken), $item['summary']);
            self::assertSame('Show each round', $item['hint']);
        }
    }

    /** A single round (one click) is as it was: no folded item, whatever the preference. */
    public function testASingleRoundIsNeverFolded(): void
    {
        $fields = ['level' => 5, 'hitpoints' => 3000, 'maxhitpoints' => 3000, 'attack' => 1, 'defense' => 0];
        $this->withPlayer('RzLogOne', $fields, function (array $s): void {
            $this->page($s, 'forest.php?op=search', null, true);
            $this->submit($s, 'forest.php?op=search');
            $page = $this->document($this->submit($s, 'forest.php?op=fight'));
            self::assertCount(1, $page->querySelectorAll('.rz-battle-log > ol.rz-battle-rounds > li.rz-battle-round'));
            self::assertCount(0, $page->querySelectorAll('.rz-battle-run, details'));
        });
    }

    /** A buff's round message is a line the battle did not record as ordinary: those rounds are shown in full. */
    public function testRoundsWithABuffMessageAreNeverFolded(): void
    {
        $buff = ['name' => 'Test ward', 'rounds' => 99, 'roundmsg' => 'Your test ward hums.', 'atkmod' => 1, 'schema' => ''];
        $fields = ['level' => 5, 'hitpoints' => 3000, 'maxhitpoints' => 3000, 'attack' => 1, 'defense' => 0, 'bufflist' => serialize(['testward' => $buff])];
        $result = $this->autoRun($fields, [], 'RzLogBuff', 'ten');
        self::assertSame(0, $result['runs'], 'every round has the ward line: nothing to fold');
        $withLine = 0;
        foreach ($result['rounds'] as $lines) { if (in_array('Your test ward hums.', $lines, true)) { $withLine++; } }
        self::assertSame(count($result['rounds']), $withLine, 'the buff line is in every round');
    }

    /** The preference: on unless stored as 0; the form offers it, saves it, and refuses a value that is no yes or no. */
    public function testThePreferencesFormOffersAndSavesTheChoice(): void
    {
        $this->withPlayer('RzLogPrefs', ['level' => 5], function (array $s): void {
            $document = $this->document($this->page($s, 'prefs.php', null, true));
            $select = $document->querySelector('select[name="fightsummary"]');
            self::assertNotNull($select, 'the field is on the form');
            $row = $select->closest('tr');
            self::assertNotNull($row);
            self::assertSame('Fold runs of ordinary fight rounds into one summary line', trim((string)$row->querySelector('label')?->textContent));
            self::assertStringContainsString('always shown in full', trim((string)$row->querySelector('.rz-form-help')?->textContent));
            self::assertSame('1', $select->querySelector('option[selected]')?->getAttribute('value'), 'on when never set');
            $form = $document->querySelector('form[action="prefs.php?op=save"]');
            self::assertNotNull($form);
            $post = [];
            foreach ($form->querySelectorAll('input[type="hidden"], input[type="text"], input[type="password"]') as $input) {
                $post[(string)$input->getAttribute('name')] = (string)$input->getAttribute('value');
            }
            foreach ($form->querySelectorAll('select') as $each) {
                $chosen = $each->querySelector('option[selected]') ?? $each->querySelector('option');
                $post[(string)$each->getAttribute('name')] = (string)$chosen?->getAttribute('value');
            }
            $post['fightsummary'] = '0';
            $saved = $this->page($s, 'prefs.php?op=save', $post);
            self::assertStringContainsString('Settings Saved', (string)$this->document($saved)->documentElement?->textContent);
            $stored = self::php('$r = db_query("SELECT prefs FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . ']); echo json_encode(unserialize($r[0]["prefs"], ["allowed_classes" => false]));');
            self::assertSame('0', (string)json_decode($stored, true)['fightsummary']);
            self::assertSame('0', $this->document($saved)->querySelector('select[name="fightsummary"] option[selected]')?->getAttribute('value'));
            $post['fightsummary'] = 'maybe';
            $refused = $this->page($s, 'prefs.php?op=save', $post, false, false);
            self::assertStringContainsString('Your preferences were not saved', $refused);
            $stored = self::php('$r = db_query("SELECT prefs FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . ']); echo json_encode(unserialize($r[0]["prefs"], ["allowed_classes" => false]));');
            self::assertSame('0', (string)json_decode($stored, true)['fightsummary']);
        });
    }

    /** @param list<string> $lines */
    private function isOrdinary(array $lines): bool
    {
        foreach ($lines as $line) { if (preg_match(self::ORDINARY, $line) !== 1) { return false; } }
        return $lines !== [];
    }

    /**
     * Plays a forest fight to its automatic round and reads the log.
     *
     * @param array<string, int|string> $fields
     * @param array<string, string> $prefs
     * @return array{rounds: list<list<string>>, items: list<array{lines: list<string>, run: list<list<string>>|null, open: bool, summary: string, hint: string}>, runs: int, count: int, text: string}
     */
    private function autoRun(array $fields, array $prefs, string $login, string $rounds): array
    {
        $result = null;
        $fields += ['prefs' => serialize($prefs)];
        $this->withPlayer($login, $fields, function (array $s) use ($rounds, &$result): void {
            $this->page($s, 'forest.php?op=search', null, true);
            $this->submit($s, 'forest.php?op=search');
            $document = $this->document($this->submit($s, 'forest.php?op=fight', $rounds));
            $items = [];
            $flat = [];
            $runs = 0;
            foreach ($document->querySelectorAll('.rz-battle-log > ol.rz-battle-rounds > li') as $item) {
                if ($item->classList->contains('rz-battle-run')) {
                    $runs++;
                    $details = $item->querySelector('details.rz-battle-fold');
                    self::assertNotNull($details, 'a run is a details element');
                    $run = [];
                    foreach ($details->querySelectorAll('ol.rz-battle-foldrounds > li.rz-battle-round') as $round) {
                        $lines = [];
                        foreach ($round->querySelectorAll('.rz-battle-line') as $line) { $lines[] = trim($line->textContent); }
                        $run[] = $lines;
                        $flat[] = $lines;
                    }
                    $items[] = ['lines' => [], 'run' => $run, 'open' => $details->hasAttribute('open'),
                        'summary' => trim((string)$details->querySelector('summary .rz-battle-runtext')?->textContent),
                        'hint' => trim((string)$details->querySelector('summary .rz-battle-runhint')?->textContent)];
                    continue;
                }
                self::assertTrue($item->classList->contains('rz-battle-round'));
                $lines = [];
                foreach ($item->querySelectorAll('.rz-battle-line') as $line) { $lines[] = trim($line->textContent); }
                $flat[] = $lines;
                $items[] = ['lines' => $lines, 'run' => null, 'open' => false, 'summary' => '', 'hint' => ''];
            }
            $result = ['rounds' => $flat, 'items' => $items, 'runs' => $runs, 'count' => count($flat), 'text' => (string)$document->documentElement?->textContent];
        });
        self::assertNotNull($result);
        return $result;
    }

    // Players and pages (BattleCommentaryRenderTest's harness).

    /** @param array<string, int|string> $fields */
    private function withPlayer(string $login, array $fields, callable $test): void
    {
        $fields += ['loggedin' => 1, 'turns' => 10, 'gold' => 100, 'laston' => date('Y-m-d H:i:s'), 'lasthit' => date('Y-m-d H:i:s', time() + 60)];
        $set = implode(', ', array_map(fn ($k) => $k . '=?', array_keys($fields)));
        $id = (int)self::php('require_once "lib/accounts.php"; $id = resurrection_create_account(' . var_export($login, true) . ', ' . var_export(self::PASSWORD, true) . ');'
            . ' db_query("UPDATE accounts SET ' . $set . ' WHERE acctid=?", true, array_merge(' . var_export(array_values($fields), true) . ', [$id])); echo $id;');
        self::assertGreaterThan(0, $id);
        $row = json_decode(self::php('echo json_encode(db_query("SELECT authversion, superuser FROM accounts WHERE acctid=?", true, [' . $id . '])[0]);'), true);
        $s = ['id' => 'rzlog' . bin2hex(random_bytes(8)), 'acctid' => $id, 'authversion' => (int)$row['authversion'], 'superuser' => (int)$row['superuser']];
        try {
            $test($s);
        } finally {
            self::php('foreach (["mail" => "msgto=? OR msgfrom=?", "news" => "accountid=? OR accountid=?", "commentary" => "author=? OR author=?"] as $t => $w) db_query("DELETE FROM " . db_identifier($t) . " WHERE " . $w, true, [' . $id . ', ' . $id . ']);'
                . ' foreach (["accounts_output", "accounts"] as $t) db_query("DELETE FROM " . db_identifier($t) . " WHERE acctid=?", true, [' . $id . ']);');
            foreach (glob(self::$tree . '/.sessions/sess_' . $s['id']) ?: [] as $file) { unlink($file); }
        }
    }

    /**
     * POSTs the form on the session's last page whose action starts with $action and whose hidden $field is $rounds
     * (null: the form has none), its hidden fields as the browser sends them.
     *
     * @param array<string, mixed> $s
     */
    private function submit(array $s, string $action, ?string $rounds = null, string $field = 'rounds'): string
    {
        $last = (string)file_get_contents(self::$work . '/last-' . $s['id'] . '.html');
        $document = $this->document($last);
        foreach ($document->querySelectorAll('form') as $form) {
            if (!str_starts_with((string)$form->getAttribute('action'), $action)) { continue; }
            $fields = [];
            foreach ($form->querySelectorAll('input[type="hidden"]') as $input) { $fields[(string)$input->getAttribute('name')] = (string)$input->getAttribute('value'); }
            if (($fields[$field] ?? null) !== $rounds) { continue; }
            return $this->page($s, (string)$form->getAttribute('action'), $fields);
        }
        self::fail('No form ' . $action . ($rounds === null ? '' : ' (' . $rounds . ')') . " on the last page:\n" . substr($last, 0, 3000));
    }

    /**
     * One request in the player's session: a GET, or a POST of $post. The first request may set the account's allowed
     * navigation to its own URL, as the link that led there would have.
     *
     * @param array<string, mixed> $s
     * @param array<string, string>|null $post
     */
    private function page(array $s, string $url, ?array $post = null, bool $allow = false, bool $framed = true): string
    {
        if ($allow || !is_file(self::$work . '/last-' . $s['id'] . '.html')) {
            self::php('db_query("UPDATE accounts SET allowednavs=?, restorepage=? WHERE acctid=?", true, [serialize([' . var_export($url, true) . ' => true]), "", ' . $s['acctid'] . ']);');
        }
        [$script, $query] = array_pad(explode('?', html_entity_decode($url), 2), 2, '');
        parse_str($query, $get);
        $uri = '/' . $script . ($query === '' ? '' : '?' . $query);
        // The same seed for the same step of a scenario, every run: the two runs of a fight see the same rolls.
        self::$steps[$s['id']] = (self::$steps[$s['id']] ?? 0) + 1;
        $seed = 20261214 + self::$steps[$s['id']] * 7919;
        file_put_contents(self::$work . '/page.php', "<?php\n" .
            "\$_SERVER = ['SCRIPT_NAME' => '/$script', 'PHP_SELF' => '/$script', 'REQUEST_URI' => " . var_export($uri, true) . ", 'QUERY_STRING' => " . var_export($query, true) . ",\n" .
            "    'REQUEST_METHOD' => " . var_export($post === null ? 'GET' : 'POST', true) . ", 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '127.0.0.1',\n" .
            "    'HTTP_HOST' => 'localhost'] + \$_SERVER;\n" .
            "\$_GET = " . var_export($get, true) . ";\n" .
            "\$_POST = " . var_export($post ?? [], true) . ";\n" .
            "session_save_path(" . var_export(self::$tree . '/.sessions', true) . "); session_id(" . var_export($s['id'], true) . "); session_start();\n" .
            "if (!isset(\$_SESSION['session'])) \$_SESSION = ['session' => ['loggedin' => true, 'lasthit' => time(), 'allowednavs' => [], 'user' => ['acctid' => {$s['acctid']}, 'loggedin' => true]],\n" .
            "    'auth_version' => {$s['authversion']}, 'auth_privileges' => {$s['superuser']}];\n" .
            "mt_srand($seed);\n" .
            "require '$script';\n");
        // session.use_strict_mode=0: page.php resumes the session by an ID this test chose (maintenance task 56).
        [$code, $out, $err] = self::process([PHP_BINARY, '-d', 'output_buffering=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
            '-d', 'session.use_strict_mode=0', '-d', 'session.save_path=' . self::$tree . '/.sessions', self::$work . '/page.php'], self::$tree);
        self::assertSame(0, $code, $url . ': ' . $err . substr($out, 0, 2000));
        self::assertSame('', $err, $url);
        if ($framed) { self::assertStringContainsString('</html>', $out, $url . ': ' . substr($out, 0, 2000)); }
        file_put_contents(self::$work . '/last-' . $s['id'] . '.html', $out);
        return $out;
    }

    /**
     * The account's state as the page saved it.
     *
     * @param array<string, mixed> $s
     * @return array<string, mixed>
     */
    private function state(array $s): array
    {
        $state = json_decode(self::php('$a = db_query("SELECT alive, hitpoints, maxhitpoints, badguy FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . '])[0]; echo json_encode($a);'), true);
        self::assertIsArray($state);
        return $state;
    }

    private function document(string $page): \Dom\HTMLDocument
    {
        return \Dom\HTMLDocument::createFromString($page, LIBXML_NOERROR);
    }

    // Processes.

    /** Runs PHP code with the tree's dbconnect.php and the database libraries loaded, in a separate process. */
    private static function php(string $code): string
    {
        $preamble = 'require "dbconnect.php"; ob_start(); foreach (["dbwrapper_pdo", "constants", "datacache", "settings", "installer/fresh_install"] as $l) require "lib/" . $l . ".php";'
            . ' ob_end_clean(); $DB_USEDATACACHE = 0; db_connect($DB_HOST, $DB_USER, $DB_PASS) && db_select_db($DB_NAME) or exit(2);';
        [$exit, $out, $err] = self::process([PHP_BINARY, '-r', $preamble . ' ' . $code], self::$tree);
        if ($exit !== 0 || $err !== '') { throw new \RuntimeException("exit $exit: $err$out"); }
        return $out;
    }

    /**
     * @param list<string> $command
     * @param array<string, string>|null $environment
     * @return array{0: int, 1: string, 2: string}
     */
    private static function process(array $command, string $directory, ?array $environment = null): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);
        if (!is_resource($process)) { throw new \RuntimeException('proc_open failed'); }
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        return [proc_close($process), $out, $err];
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) { unlink($path); return; }
        if (!is_dir($path)) { return; }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') { self::remove($path . '/' . $entry); }
        }
        rmdir($path);
    }
}
