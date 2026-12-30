<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;

/**
 * Automatic fighting stops below the player's health floor (maintenance task 90, issue #32).
 *
 * A player's preference `fightstophealth` is a percent of their maximum hitpoints, 0 for off. lib/battle.php checks it on the
 * server after each round of an automatic fight ("For 5 Rounds", "For 10 Rounds", "Until End"): when the fight would go
 * on and the player's health is below the floor, it stops, says so in the battle log, and leaves the fight stored for
 * the player's choice. The forest, the training master and the Green Dragon all fight through lib/battle.php, so each is
 * played here as a player plays it (the entry form, then the automatic fighting form, each POST with the tokens of the
 * page before, in one PHP session), the same fight twice with mt_rand seeded the same: once with the preference off, once
 * with a floor. The first rounds of the two are the same rounds; the floor's run ends where health fell below it.
 *
 * Rendering and the page harness are BattleCommentaryRenderTest's: the PHP CLI over a symlinked tree, on an installed
 * database or an empty one installed here and emptied again afterwards.
 */
final class FightStopHealthTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string PASSWORD = 'Synthetic fight stop test password';
    private const array SETTINGS = ['autofight' => '1', 'autofightfull' => '1', 'forestchance' => '0', 'gravechance' => '0'];
    private const string STOPPED = 'You stop fighting: your health fell below %d percent of your hit points, the limit you set in your preferences. Fight on or run?';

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
        self::$work = sys_get_temp_dir() . '/resurrection-fight-stop-' . bin2hex(random_bytes(6));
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
                ['RESURRECTION_ADMIN_LOGIN' => 'FightStopAdmin', 'RESURRECTION_ADMIN_PASSWORD' => 'Synthetic fight stop admin password'] + getenv());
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

    /** The forest: "For 10 Rounds" stops after the round that leaves health under the floor. */
    public function testForestTenRoundsStopBelowTheFloor(): void
    {
        $this->assertStops('forest', ['level' => 5, 'hitpoints' => 100, 'maxhitpoints' => 100, 'attack' => 1, 'defense' => 0], 50, 'ten');
    }

    /** "Until End" in the forest: without a floor it runs until the player or the foe is down; with one it stops alive. */
    public function testForestUntilEndStopsBelowTheFloor(): void
    {
        $this->assertStops('forest', ['level' => 5, 'hitpoints' => 100, 'maxhitpoints' => 100, 'attack' => 1, 'defense' => 0], 50, 'full');
    }

    /** The training master: automatic fighting stops the same way. */
    public function testTrainingTenRoundsStopBelowTheFloor(): void
    {
        $fields = ['level' => 1, 'experience' => 200, 'seenmaster' => 0, 'hitpoints' => 100, 'maxhitpoints' => 100, 'attack' => 1, 'defense' => 0];
        $this->assertStops('train', $fields, 85, 'ten');
    }

    /** The Green Dragon: automatic fighting stops the same way. */
    public function testDragonTenRoundsStopBelowTheFloor(): void
    {
        $this->assertStops('dragon', ['level' => 15, 'hitpoints' => 5000, 'maxhitpoints' => 5000, 'attack' => 1, 'defense' => 100], 80, 'ten');
    }

    /**
     * One round (Fight) is never stopped, whatever the floor and the player's health; an automatic fight that begins
     * under the floor fights its first round and stops, so the button always does something.
     */
    public function testASingleRoundIsNeverStoppedAndAnAutomaticFightFightsOneRound(): void
    {
        $fields = ['level' => 5, 'hitpoints' => 200, 'maxhitpoints' => 500, 'attack' => 1, 'defense' => 12, 'prefs' => serialize(['fightstophealth' => '50'])];
        $this->withPlayer('RzStopOne', $fields, function (array $s): void {
            $this->page($s, 'forest.php?op=search', null, true);
            $this->submit($s, 'forest.php?op=search');
            $single = $this->document($this->submit($s, 'forest.php?op=fight'));
            self::assertCount(1, $this->rounds($single));
            self::assertStringNotContainsString('You stop fighting', (string)$single->documentElement?->textContent);
            $five = $this->document($this->submit($s, 'forest.php?op=fight', 'five'));
            $rounds = $this->rounds($five);
            self::assertCount(1, $rounds, 'under the floor from the start: one round, then the stop');
            self::assertStringContainsString(sprintf(self::STOPPED, 50), implode(' ', $rounds[0]));
            self::assertNotSame('', $this->state($s)['badguy']);
        });
    }

    /** Preferences shows the floor with its help, saves what the player picks, and shows it chosen. */
    public function testThePreferencesFormOffersAndSavesTheFloor(): void
    {
        $this->withPlayer('RzStopPrefs', ['level' => 5], function (array $s): void {
            $document = $this->document($this->page($s, 'prefs.php', null, true));
            $select = $document->querySelector('select[name="fightstophealth"]');
            self::assertNotNull($select, 'the field is on the form');
            $values = [];
            foreach ($select->querySelectorAll('option') as $option) { $values[] = (string)$option->getAttribute('value'); }
            self::assertSame(['0', '10', '20', '25', '30', '40', '50', '60', '70', '80', '90'], $values);
            self::assertSame('Off', trim((string)$select->querySelector('option')?->textContent));
            self::assertNull($select->querySelector('option[selected]'), 'not set: the first option, Off, is what shows');
            $row = $select->closest('tr');
            self::assertNotNull($row);
            self::assertSame('Stop automatic fighting when my health falls below', trim((string)$row->querySelector('label')?->textContent));
            $help = trim((string)$row->querySelector('.rz-form-help')?->textContent);
            self::assertStringContainsString('under this share of your hit points', $help);
            self::assertStringContainsString('One round at a time is never stopped', $help);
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
            self::assertSame('0', $post['fightstophealth']);
            $post['fightstophealth'] = '30';
            $saved = $this->page($s, 'prefs.php?op=save', $post);
            self::assertStringContainsString('Settings Saved', (string)$this->document($saved)->documentElement?->textContent);
            $stored = self::php('$r = db_query("SELECT prefs FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . ']); echo json_encode(unserialize($r[0]["prefs"], ["allowed_classes" => false]));');
            self::assertSame('30', json_decode($stored, true)['fightstophealth']);
            $again = $this->document($saved)->querySelector('select[name="fightstophealth"] option[selected]');
            self::assertSame('30', $again?->getAttribute('value'), 'the saved floor shows chosen');
            // A value the form never offers as a whole percent is refused and changes nothing.
            $post['fightstophealth'] = 'abc';
            $refused = $this->page($s, "prefs.php?op=save", $post, false, false);
            self::assertStringContainsString("Your preferences were not saved", $refused);
            $stored = self::php('$r = db_query("SELECT prefs FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . ']); echo json_encode(unserialize($r[0]["prefs"], ["allowed_classes" => false]));');
            self::assertSame('30', json_decode($stored, true)['fightstophealth']);
        });
    }

    /**
     * The fight's two runs and what they must show.
     *
     * @param array<string, int|string> $fields
     */
    private function assertStops(string $kind, array $fields, int $floor, string $rounds): void
    {
        $limit = $rounds === 'five' ? 5 : 10;
        $control = $this->autoRun($kind, $fields, '0', $rounds, 'RzCtl' . $kind . $rounds);
        $stopped = $this->autoRun($kind, $fields, (string)$floor, $rounds, 'RzStop' . $kind . $rounds);
        $max = (int)$fields['maxhitpoints'];
        // The control: no preference, no stop, and the fight went far enough for the floor to be reached.
        self::assertStringNotContainsString('You stop fighting', $control['text'], 'the preference off: no stop');
        if ($rounds !== 'full') { self::assertCount($limit, $control['rounds'], 'the preference off: every round is fought'); }
        self::assertLessThan($floor * $max, (int)$control['state']['hitpoints'] * 100, 'the fight takes the player below the floor');
        // The floor: it ended earlier, alive, with the fight waiting and the message in the last round only.
        $count = count($stopped['rounds']);
        self::assertGreaterThanOrEqual(1, $count);
        self::assertLessThan(count($control['rounds']), $count, 'the floor ended the fight early');
        self::assertSame(1, (int)$stopped['state']['alive'], 'alive');
        self::assertGreaterThan(0, (int)$stopped['state']['hitpoints']);
        self::assertLessThan($floor * $max, (int)$stopped['state']['hitpoints'] * 100, 'health is under the floor');
        self::assertNotSame('', $stopped['state']['badguy'], 'the fight is stored, waiting for the player');
        $message = sprintf(self::STOPPED, $floor);
        foreach ($stopped['rounds'] as $index => $lines) {
            $has = str_contains(implode(' ', $lines), $message);
            self::assertSame($index === $count - 1, $has, 'the message is in the last round only (round ' . ($index + 1) . ')');
        }
        self::assertSame(1, substr_count($stopped['text'], $message), 'said once');
        // The same seeded fight: the rounds before the last are the control's rounds.
        for ($i = 0; $i < $count - 1; $i++) { self::assertSame($control['rounds'][$i], $stopped['rounds'][$i], 'round ' . ($i + 1)); }
        // The player can go on: Fight and the automatic forms are on the page.
        self::assertNotNull($stopped['document']->querySelector('.rz-battle-actions .rz-battle-main'), 'the fight actions are offered');
    }

    /**
     * Plays one fight to its automatic round: the entry, the encounter, the automatic fighting form.
     *
     * @param array<string, int|string> $fields
     * @return array{rounds: list<list<string>>, state: array<string, mixed>, text: string, document: \Dom\HTMLDocument}
     */
    private function autoRun(string $kind, array $fields, string $floor, string $rounds, string $login): array
    {
        $result = null;
        // The rounds are compared one by one: the fight log's folding of ordinary rounds (issue #34) is off here.
        $fields += ['prefs' => serialize(['fightstophealth' => $floor, 'fightsummary' => '0'])];
        $this->withPlayer($login, $fields, function (array $s) use ($kind, $rounds, &$result): void {
            if ($kind === 'forest') {
                $this->page($s, 'forest.php?op=search', null, true);
                $this->submit($s, 'forest.php?op=search');
                $page = $this->submit($s, 'forest.php?op=fight', $rounds);
            } elseif ($kind === 'train') {
                $this->page($s, 'train.php', null, true);
                $this->submit($s, 'train.php?op=challenge');
                $page = $this->submit($s, 'train.php?op=fight', $rounds);
            } else {
                $this->page($s, 'dragon.php', null, true);
                $this->submit($s, 'dragon.php?op=begin');
                $page = $this->submit($s, 'dragon.php?op=fight', $rounds, 'auto');
            }
            $document = $this->document($page);
            $result = ['rounds' => $this->rounds($document), 'state' => $this->state($s), 'text' => (string)$document->documentElement?->textContent, 'document' => $document];
        });
        self::assertNotNull($result);
        return $result;
    }

    /** @return list<list<string>> each round's lines' text */
    private function rounds(\Dom\HTMLDocument $document): array
    {
        $rounds = [];
        foreach ($document->querySelectorAll('.rz-battle-log > ol.rz-battle-rounds > li.rz-battle-round') as $item) {
            $lines = [];
            foreach ($item->querySelectorAll('.rz-battle-line') as $line) { $lines[] = trim($line->textContent); }
            $rounds[] = $lines;
        }
        return $rounds;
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
        $s = ['id' => 'rzstop' . bin2hex(random_bytes(8)), 'acctid' => $id, 'authversion' => (int)$row['authversion'], 'superuser' => (int)$row['superuser']];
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
