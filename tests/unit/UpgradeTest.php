<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;
use Resurrection\Upgrade\StepCatalog;
use Resurrection\Upgrade\UpgradeRefused;
use Resurrection\Upgrade\UpgradeStopped;

/**
 * The upgrade system (lib/upgrade.php, scripts/upgrade.php). The database tests run on the installed database that
 * FreshInstallTest leaves, and each leaves it exactly as it found it: a whole-database snapshot before and after.
 * Test-only steps are in tests/fixtures/upgrade-steps/ and never in upgrades/.
 */
final class UpgradeTest extends TestCase
{
    use RealStepsAside;

    private const string FIXTURES = __DIR__ . '/../fixtures/upgrade-steps';
    /** The fresh install's serverlanguages: English only (Maintenance task 11; 1.1.2's six languages until then). */
    private const string LANGUAGES = 'en,English';
    /** The six-language list a fresh install stored until Maintenance task 11 (step 0003's text), which step 0008 replaces. */
    private const string OLD_LANGUAGES = 'en,English,fr,Français,dk,Danish,de,Deutsch,es,Español,it,Italian';
    /** The eight rows a fresh install stored until Maintenance task 11 that nothing reads, with their values (step 0008 deletes them). */
    private const array UNREAD = ['show_notices' => '0', 'notify_on_warn' => '0', 'notify_on_error' => '0', 'notify_address' => '', 'notify_every' => '30',
        'newdaycron' => '1', 'dictionary' => '/usr/share/dict/words', 'defaultsuperuser' => '0'];
    /** Step 0008's line in a list of pending steps. */
    private const string CLEANUP = '- step 0008-game-settings-cleanup: Remove eight settings nothing reads (show_notices, notify_on_warn, notify_on_error, notify_address, notify_every, newdaycron, dictionary, defaultsuperuser), store charset as UTF-8, and offer English only where serverlanguages is still the old default list';
    /** Step 0009's line in a list of pending steps (Maintenance task 12). */
    private const string INSTANTEXP = '- step 0009-instantexp-stored-as-shown: Store instantexp as 0 where it is stored empty, as the fresh install now stores it';
    /** Step 0010's line in a list of pending steps (Maintenance task 19). */
    private const string FROMNAME = '- step 0010-mail-from-name: Add the sender name for game mail (mailfromname), Legend of the Green Dragon by default';
    /** The sender name a fresh install stores (Maintenance task 19), which step 0010 adds where it is missing. */
    private const string NAME = 'Legend of the Green Dragon';
    /** Step 0011's line in a list of pending steps (Maintenance task 35). */
    private const string OWNSOURCE = '- step 0011-own-source-url: Point the source code address (sourceurl) at this version\'s repository, Dragonsys/lotgd-resurrection-enhanced, only where it is still Resurrection\'s default or has no row';
    /** The source code address a fresh install stores (Maintenance task 35), and the one every install stored before, which step 0011 replaces. */
    private const string SOURCE = 'https://github.com/Dragonsys/lotgd-resurrection-enhanced';
    private const string OLD_SOURCE = 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection';
    /** Step 0012's line in a list of pending steps (Maintenance task 44). */
    private const string NEWSPAPER = '- step 0012-newspaper: Add the newspaper: the news.newstime column and its index, and the paper\'s name (newspapername), The Degolburg Herald by default';
    /** The newspaper's name a fresh install stores (Maintenance task 44), which step 0012 adds where it is missing. */
    private const string PAPER = 'The Degolburg Herald';
    /** Step 0013's line in a list of pending steps (Maintenance task 57). */
    private const string MODLIST = '- step 0013-compatible-list: Add the compatible module list\'s download: its table (compatible_list), empty, and its setting (modlist_update), off by default';
    /** Step 0014's line in a list of pending steps (Maintenance task 67). */
    private const string TEXTS = '- step 0014-game-texts: Add the game\'s own texts: the game_texts table, empty, which holds the Privacy Policy once an administrator edits it';
    /** Step 0015's line in a list of pending steps (Maintenance task 88). */
    private const string FORESTSTREAK = '- step 0015-forest-event-streak: Add the forest event streak: the accounts.forestdry column and the foreststreakstart and foreststreakstep settings';
    /** Step 0016's line in a list of pending steps (Maintenance task 97). */
    private const string CHRONICLE = '- step 0016-dragon-chronicle: Add the dragon kill chronicle: its table (dragon_chronicle), empty, with a row for each Dragon kill from now on';
    /** Step 0017's line in a list of pending steps (Maintenance task 112). */
    private const string FORESTODDS = '- step 0017-forest-search-odds: Add the forest search odds: the bonus, gem and event settings of the four forest searches';
    /** Step 0018's line in a list of pending steps (Maintenance task 115). */
    private const string CONTRACTS = '- step 0018-daily-contracts-module: Install and activate the bundled Daily Contracts module (contracts)';

    /** Step 0019's line in a list of pending steps (Maintenance task 117). */
    private const string SEASONS = '- step 0019-season-summaries: Add the season summaries: their table (seasons), empty, filled by the staff game reset';

    /** Step 0020's line in a list of pending steps (Maintenance task 118). */
    private const string VILLAGES = '- step 0020-villages-module: Install the bundled Villages module (villages), carrying over what the old Cities module held';

    /** Step 0022's line in a list of pending steps (Maintenance task 122). */
    private const string RACEVILLAGES = "- step 0022-race-villages: Store the four race villages in the Villages module's list, so the Village Editor offers them";

    /** Step 0023's line in a list of pending steps (Maintenance task 137). */
    private const string GAMELIST = '- step 0023-game-list: Add the Game List settings: the game is not listed until an administrator turns it on';

    /** Step 0024's line in a list of pending steps (Maintenance task 148). */
    private const string MAINTENANCE = '- step 0024-maintenance-switch: Add the maintenance switch: the game stays open until staff close it for maintenance';

    /** Step 0025's line in a list of pending steps (Maintenance task 151). */
    private const string IRONMAN = '- step 0025-ironman-mode: Add Ironman mode: three account columns, the ironman_runs table and the ironmanmode and ironmanreturndays settings, off until an administrator turns it on';

    /** Ironman mode's two settings as a fresh install stores them (lib/installer/installer_default_settings.php). */
    private const array IRONMAN_SETTINGS = ['ironmanmode' => '0', 'ironmanreturndays' => '1'];

    /** Step 0026's line in a list of pending steps (Maintenance task 155). */
    private const string PURSE = '- step 0026-pvp-target-list: Add the PvP target list setting pvpminpurse: the gold below which the list leaves a player out unless asked to show them, 25 by default';

    /** Step 0027's line in a list of pending steps (Maintenance task 156). */
    private const string RULES = '- step 0027-realm-rule-switches: Add the realm rule settings: nointerest (the bank pays and charges interest unless it is turned off) and resurrectionfavor (the favor Ramius takes for a resurrection, 100 by default)';

    /** The realm rule settings as a fresh install stores them (lib/installer/installer_default_settings.php). */
    private const array RULES_SETTINGS = ['nointerest' => '0', 'resurrectionfavor' => '100'];

    /** Step 0028's line in a list of pending steps (Maintenance task 161). */
    private const string DOWNLOAD = '- step 0028-module-download: Add the module download setting: module_download (the Modules page may fetch enhanced modules from GitHub when it is on; off by default)';

    /** Step 0029's line in a list of pending steps (Maintenance task 164, issue #102). */
    private const string STAFFFOLDER = '- step 0029-staff-folder: Forget the stored addresses of the staff pages that moved into staff/: saved return page and kept last page';

    /** Step 0031's line in a list of pending steps (Maintenance task 171, issue #281). */
    private const string MYSTIC = '- step 0031-mystical-powers-core: Make Mystical Powers part of the game: the accounts.mysticskill and accounts.mysticuses columns, and uninstall the specialtymysticpower module';

    /** Step 0032's line in a list of pending steps (Maintenance task 174, issue #281). */
    private const string HUMAN = '- step 0032-human-race-core: Make Human part of the game: the humanforestbonus and humanminedeathchance settings, the human village for the Villages module, and uninstall the racehuman module';

    /** Step 0030's line in a list of pending steps (Maintenance task 168, issue #281). */
    private const string INNBARD = '- step 0030-inn-bard-and-lovers: Move Seth the Bard\'s songs and the lovers into the inn: nine game settings, the accounts.seenbard and accounts.seenlover columns, and uninstall the sethsong and lovers modules';

    /** The module download setting as a fresh install stores it (lib/installer/installer_default_settings.php). */
    private const array DOWNLOAD_SETTINGS = ['module_download' => '0'];

    /** The target list's setting as a fresh install stores it (lib/installer/installer_default_settings.php). */
    private const array PURSE_SETTINGS = ['pvpminpurse' => '25'];

    /** The maintenance switch as a fresh install stores it (lib/installer/installer_default_settings.php). */
    private const array MAINTENANCE_SWITCH = ['maintenance_closed' => '0'];

    /** The Game List's settings as a fresh install stores them (lib/installer/installer_default_settings.php). */
    private const array GAME_LIST = ['game_list_enabled' => '0', 'game_list_players' => '1', 'game_list_active' => '1', 'game_list_address' => 'https://games.dragonsys.org',
        'game_list_changed' => '0'];

    private static ?string $config = null;

    public static function setUpBeforeClass(): void
    {
        // lib/names.php loads the database wrapper, which installs the application's error handler.
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'installer/fresh_install', 'upgrade'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
        require_once __DIR__ . '/../support/database_snapshot.php';
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$config !== null && file_exists(self::$config)) { unlink(self::$config); }
        self::$config = null;
    }

    /** Connect to the installed test database, or skip without one. */
    private function connect(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        $GLOBALS['REQUEST_URI'] = '';
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        self::assertSame('installed', resurrection_install_state());
        self::assertSame('current', resurrection_database_state(), 'The installed test database must start current.');
        // News lines other tests stored carry their time (Maintenance task 44); step 0012's undo drops that column, so
        // the lines are made timeless first, as a database's lines from before the step are. No test reads their times.
        db_query('UPDATE news SET newstime=0 WHERE newstime<>0');
        // Step 0029 (maintenance task 164, issue #102) empties every kept last page, which the tests before this one leave
        // behind. They are emptied here, so the step run by a test that applies the whole chain changes nothing in them and
        // the upgraded database still equals the fresh one. testStep0029 stores its own.
        db_query("UPDATE accounts_output SET output='' WHERE output<>''");
        if (self::$config === null) {
            self::$config = tempnam(sys_get_temp_dir(), 'resurrection-upgrade-config-');
            file_put_contents(self::$config, LegacyConfig::render(['DB_HOST' => $host, 'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'),
                'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'), 'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '',
                'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '']));
            chmod(self::$config, 0600);
        }
    }

    /** @return array{0: int, 1: string, 2: string} exit code, stdout, stderr of php scripts/upgrade.php */
    private function command(string ...$arguments): array
    {
        $process = proc_open([PHP_BINARY, 'scripts/upgrade.php', ...$arguments, (string)self::$config], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $code = proc_close($process);
        self::assertStringNotContainsString((string)getenv('RESURRECTION_TEST_DB_PASSWORD'), $out . $err);
        return [$code, (string)$out, (string)$err];
    }

    /** @return list<string> the report lines of an upgrade run in this process */
    private function upgrade(string $directory, bool $apply): array
    {
        $lines = [];
        resurrection_upgrade($directory, $apply, static function (string $line) use (&$lines): void { $lines[] = $line; });
        $GLOBALS['settings'] = null;
        return $lines;
    }

    /** @return list<string> */
    private static function ledger(): array
    {
        return array_column(db_query('SELECT step FROM upgrade_steps ORDER BY step'), 'step');
    }

    /** @param list<string> $steps */
    private static function forget(array $steps): void
    {
        foreach ($steps as $step) { db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$step]); }
    }

    /**
     * A snapshot with the ledger's times left out (a step recorded again gets a new time).
     * @return array<string, mixed>
     */
    private static function withoutLedgerTimes(): array
    {
        $snapshot = resurrection_database_snapshot();
        $snapshot['rows']['upgrade_steps'] = array_column(db_query('SELECT step FROM upgrade_steps ORDER BY step'), 'step');
        return $snapshot;
    }

    private static function directory(string $name): string
    {
        return realpath(self::FIXTURES . '/' . $name) ?: throw new \RuntimeException('Missing fixture directory.');
    }

    public function testCatalogOrdersStepsByNumberAndChecksTheirFiles(): void
    {
        self::assertSame(['0001-account-mail', '0002-signin-limits', '0003-utf8-seed-text', '0004-anonymous-form-secret', '0005-abuse-limits', '0006-plain-login-banner', '0007-update-check', '0008-game-settings-cleanup', '0009-instantexp-stored-as-shown', '0010-mail-from-name', '0011-own-source-url', '0012-newspaper', '0013-compatible-list', '0014-game-texts', '0015-forest-event-streak', '0016-dragon-chronicle', '0017-forest-search-odds', '0018-daily-contracts-module', '0019-season-summaries', '0020-villages-module', '0022-race-villages', '0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core'], StepCatalog::ids(dirname(__DIR__, 2) . '/upgrades'), 'The real steps, in number order (Phase 6 task 13a added the first, task 18\'s fix the second, task 20 the third, Maintenance task 2 the fourth, Maintenance task 4 the fifth, Maintenance task 5 the sixth, Maintenance task 7 the seventh, Maintenance task 11 the eighth, Maintenance task 12 the ninth, Maintenance task 19 the tenth, Maintenance task 35 the eleventh, Maintenance task 44 the twelfth, Maintenance task 57 the thirteenth, Maintenance task 67 the fourteenth, Maintenance task 88 the fifteenth, Maintenance task 97 the sixteenth, Maintenance task 112 the seventeenth).');
        self::assertSame(['0001-first', '0002-second', '0010-tenth'], StepCatalog::ids(self::directory('order')));
        $directory = sys_get_temp_dir() . '/resurrection-steps-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $write = static function (string $name, string $body = "<?php return ['description' => 'Fixture', 'apply' => static function (): void {}];\n") use ($directory): void {
            file_put_contents($directory . '/' . $name, $body);
        };
        try {
            foreach (['0010-c.php', '0002-b.php', '0001-a.php', 'README.md'] as $name) { $write($name); }
            self::assertSame(['0001-a', '0002-b', '0010-c'], StepCatalog::ids($directory));
            self::assertSame('Fixture', StepCatalog::load($directory, '0002-b')['description']);
            foreach (['notes.txt', '1-a.php', '0001_a.php', '0003-A.php', '0003-.php', '0003-a--b.php', '00003-a.php', '0003-' . str_repeat('a', 60) . '.php', '0002-again.php'] as $bad) {
                $write($bad);
                try { StepCatalog::ids($directory); self::fail('Accepted ' . $bad); }
                catch (\UnexpectedValueException $error) { self::assertStringContainsString($bad === '0002-again.php' ? 'share the number 0002' : $bad, $error->getMessage()); }
                unlink($directory . '/' . $bad);
            }
            foreach (["<?php return ['apply' => static function (): void {}];", "<?php return ['description' => '', 'apply' => static function (): void {}];",
                      "<?php return ['description' => 'x', 'apply' => 'phpinfo'];", "<?php return ['description' => 'x', 'apply' => static function (): void {}, 'extra' => 1];",
                      '<?php return null;'] as $body) {
                $write('0004-bad.php', $body);
                try { StepCatalog::load($directory, '0004-bad'); self::fail('Loaded ' . $body); }
                catch (\UnexpectedValueException $error) { self::assertSame('Upgrade step 0004-bad must return only a description and an apply function.', $error->getMessage()); }
            }
        } finally {
            array_map('unlink', glob($directory . '/*') ?: []);
            rmdir($directory);
        }
    }

    /**
     * Each bundled module file's version and the infokeys a fresh install records for it, read without a database.
     * @return array<string, array{0: string, 1: string}>
     */
    private static function moduleFiles(): array
    {
        $code = "define('DB_NODB', true); \$session = ['user' => ['superuser' => 0]]; \$REQUEST_URI = ''; ob_start();"
            . " foreach (['dbwrapper_pdo','constants','datacache','settings','modules','output','sanitize','translator','installer/bundled_modules'] as \$l) require_once 'lib/' . \$l . '.php';"
            . " \$v = []; foreach (resurrection_bundled_modules() as \$m) { require_once 'modules/' . \$m . '.php'; \$i = (\$m . '_getmoduleinfo')(); \$v[\$m] = [\$i['version'], resurrection_module_infokeys(\$i)]; }"
            . ' ob_end_clean(); echo json_encode($v);';
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
        self::assertSame(0, proc_close($process), (string)$err);
        self::assertSame('', $err);
        return json_decode((string)$out, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testBundledModuleVersionsMatchTheModuleFiles(): void
    {
        $files = self::moduleFiles();
        self::assertCount(22, $files);
        self::assertSame(array_map(static fn (array $file): string => $file[0], $files), resurrection_bundled_module_versions(),
            'resurrection_bundled_module_versions() must list each bundled module file\'s version.');
    }

    /** The host guide online at this version's tag, which the command's messages link (Phase 6 task 17, R4). */
    private static function guide(): string
    {
        require_once 'src/Version.php';
        return 'https://github.com/Dragonsys/lotgd-resurrection-enhanced/blob/' . \Resurrection\Version::docRef() . '/docs/HOST-GUIDE.md';
    }

    public function testACurrentDatabaseIsLeftUntouchedAndApplyingNeedsABackup(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $refusal = 'Upgrade refused. Take a fresh backup of the database first, then run again with --backup-confirmed. Some upgrade changes cannot be rolled back: MySQL and MariaDB commit a table change the moment it runs, so if an upgrade stops partway, the backup is the way back. To see what would change without changing anything, use --dry-run. The host guide says how to take and restore a backup ("Backups and restore": ' . self::guide() . '#10-backups-and-restore). Nothing was changed.' . "\n";
        self::assertSame([1, '', $refusal], $this->command());
        $current = "The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.\n";
        self::assertSame([0, $current, ''], $this->command('--dry-run'));
        self::assertSame([0, $current, ''], $this->command('--backup-confirmed'));
        self::assertSame([1, '', "Upgrade refused. Give --dry-run or --backup-confirmed, not both. Nothing was changed.\n"], $this->command('--dry-run', '--backup-confirmed'));
        self::assertSame([1, '', 'Upgrade refused. Unknown option. Use --dry-run or --backup-confirmed (the host guide, "Upgrade": ' . self::guide() . "#9-upgrade). Nothing was changed.\n"], $this->command('--force'));
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testAMissingLedgerIsBehindAndTheUpgradeCreatesIt(): void
    {
        // A development database installed before the upgrade system has no ledger. Dropping the installed test
        // database's ledger loses only its record of the real steps, whose changes that database already has (a fresh
        // install has them): the upgrade creates the ledger, runs each real step, which finds its changes there and
        // makes none, and records it. Each step's applied time is put back after, so the database is as it was.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $steps = StepCatalog::ids($real);
        self::assertSame($steps, self::ledger());
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $before = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $pending = array_map(static fn (string $id): string => '- step ' . $id . ': ' . StepCatalog::load($real, $id)['description'], $steps);
        $applied = array_map(static fn (string $id): string => '- applied and recorded step ' . $id, $steps);
        db_query('DROP TABLE upgrade_steps');
        try {
            self::assertSame('behind', resurrection_database_state());
            $missing = resurrection_database_snapshot();
            self::assertArrayNotHasKey('upgrade_steps', $missing['tables']);
            self::assertSame([0, implode("\n", ['Pending:', '- create the upgrade ledger (the upgrade_steps table)', ...$pending, 'Dry run: nothing was changed.']) . "\n", ''], $this->command('--dry-run'));
            self::assertSame($missing, resurrection_database_snapshot());
            self::assertSame([0, implode("\n", ['Pending:', '- create the upgrade ledger (the upgrade_steps table)', ...$pending, 'Applying:', '- created the upgrade ledger (the upgrade_steps table)', ...$applied,
                'Upgrade complete: applied ' . count($steps) . ' upgrade step(s) and 0 module upgrade(s). The database is current.']) . "\n", ''], $this->command('--backup-confirmed'));
            // The same table as a fresh install's, the same steps recorded, and nothing else changed.
            self::assertSame($fresh, self::withoutLedgerTimes());
        } finally {
            if (!db_table_exists('upgrade_steps')) { db_query(table_create_from_descriptor('upgrade_steps', resurrection_upgrade_ledger_descriptor())); }
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
        }
        self::assertSame($before, resurrection_database_snapshot());
        $GLOBALS['settings'] = null;
        self::assertSame('current', resurrection_database_state());
    }

    /**
     * Undo what upgrade step 0001 adds, as a database from before it: its two tables and its column, and its ledger row.
     * Valid only when that loses nothing: both tables empty and every emailverified its default. A database from before
     * 0001 is from before 0002 too (steps run in order), so 0002's rows and ledger row go as well: valid only while the
     * three sign-in limits hold their defaults.
     * @param list<string> $objects which of 'account_tokens', 'account_mail_log', 'emailverified' to remove
     */
    private static function undoAccountMail(array $objects): void
    {
        self::assertSame([], db_query('SELECT tokenid FROM account_tokens'), 'Fixture invalid: account_tokens has rows.');
        self::assertSame([], db_query('SELECT eventid FROM account_mail_log'), 'Fixture invalid: account_mail_log has rows.');
        self::assertSame([], db_query("SELECT acctid FROM accounts WHERE emailverified<>''"), 'Fixture invalid: an account has an emailverified value.');
        // Step 0015's column follows emailverified in a fresh install, and a column dropped and added again goes last, so a
        // database without emailverified has none of 0015 either (steps run in order).
        if (in_array('emailverified', $objects, true)) self::undoForestStreak();
        foreach ($objects as $object) {
            db_query($object === 'emailverified' ? 'ALTER TABLE accounts DROP COLUMN emailverified' : 'DROP TABLE ' . $object);
        }
        self::forget(['0001-account-mail']);
        self::assertSame(['signin_fail_account' => '50', 'signin_fail_address' => '20', 'signin_fail_pair' => '5'],
            array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('signin_fail_pair','signin_fail_address','signin_fail_account') "), 'value', 'setting'),
            'Fixture invalid: a sign-in limit is not its default.');
        db_query("DELETE FROM settings WHERE setting IN ('signin_fail_pair','signin_fail_address','signin_fail_account')");
        self::forget(['0002-signin-limits']);
        // And from before 0010 (Maintenance task 19): no sender name for game mail.
        self::undoMailFromName();
        self::undoOwnSourceUrl();
        self::undoNewspaper();
        self::undoCompatibleList();
        self::undoGameTexts();
        // And from before 0009 (Maintenance task 12): instantexp stored empty.
        self::undoInstantexp();
        // And from before 0008 (Maintenance task 11): the eight rows nothing reads and the six-language list. First,
        // because 0008 replaces the list that 0003 writes.
        self::undoGameSettingsCleanup();
        // And from before 0003 (Phase 6 task 20): the three seed values as an rc.1 install wrote them.
        self::undoSeedText();
        // And from before 0004 (Maintenance task 2): no anonymous form secret.
        self::undoFormSecret();
        // And from before 0005 (Maintenance task 4): no sign-up, comment or mail limit rows, and no mail index by sender.
        self::undoAbuseLimits();
        // And from before 0006 (Maintenance task 5): 1.1.2's login banner.
        self::undoLoginBanner();
        // And from before 0007 (Maintenance task 7): no update check setting.
        self::undoUpdateCheck();
        $GLOBALS['settings'] = null;
    }

    /** The fresh install's anonymous form secret, kept while a test undoes step 0004 (Maintenance task 2). */
    private static ?string $formSecret = null;

    /**
     * Undo what upgrade step 0004 adds (Maintenance task 2), as a database from before it, such as one installed from
     * v1.0.0: the anon_form_secret settings row, and 0004's ledger row. The fresh install's value is kept, for
     * keepFormSecret() to put back. Valid only while the install's secret is well formed.
     */
    private static function undoFormSecret(): void
    {
        $rows = db_query("SELECT value FROM settings WHERE setting='anon_form_secret'");
        self::assertCount(1, $rows, 'Fixture invalid: the install has no anonymous form secret.');
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', (string)$rows[0]['value'], 'Fixture invalid: the install\'s anonymous form secret is not 64 hex characters.');
        self::$formSecret = (string)$rows[0]['value'];
        db_query("DELETE FROM settings WHERE setting='anon_form_secret'");
        self::forget(['0004-anonymous-form-secret']);
    }

    /**
     * After an upgrade that ran step 0004: the secret it made is 32 new random bytes, so it cannot be the fresh
     * install's. It must be there, well formed and new. The fresh install's value is then put back, so that every other
     * value of the upgraded database is compared with the fresh install's exactly.
     */
    private static function keepFormSecret(): void
    {
        $rows = db_query("SELECT value FROM settings WHERE setting='anon_form_secret'");
        self::assertCount(1, $rows, 'step 0004 made the anonymous form secret');
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', (string)$rows[0]['value'], 'step 0004 made a well-formed secret');
        self::assertNotSame(self::$formSecret, $rows[0]['value'], 'step 0004 made a new random secret');
        self::restoreFormSecret();
    }

    /** The fresh install's anonymous form secret back in its row, whatever a failure left (each test's finally). */
    private static function restoreFormSecret(): void
    {
        if (self::$formSecret === null) return;
        db_query("INSERT INTO settings (setting,value) VALUES ('anon_form_secret',?) ON DUPLICATE KEY UPDATE value=?", true, [self::$formSecret, self::$formSecret]);
        $GLOBALS['settings'] = null;
    }

    /** The five limit settings step 0005 adds (Maintenance task 4), with the defaults the fresh install writes, by name. */
    private const array ABUSE_LIMITS = ['comment_post_limit' => '6', 'comment_post_window' => '60', 'mail_send_limit' => '10', 'mail_send_window' => '600', 'signup_hourly' => '5'];

    /** @return array<string, string> the five limit settings' stored rows, by name */
    private static function abuseLimits(): array
    {
        return array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('signup_hourly','comment_post_limit','comment_post_window','mail_send_limit','mail_send_window') "), 'value', 'setting');
    }

    /** @return list<string> the columns of the mail table's originator index, in order; none without that index */
    private static function mailIndex(): array
    {
        return array_column(db_query("SELECT COLUMN_NAME AS col FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mail' AND INDEX_NAME='originator' ORDER BY SEQ_IN_INDEX"), 'col');
    }

    /**
     * Undo what upgrade step 0005 adds (Maintenance task 4), as a database from before it, such as one installed from
     * v1.0.0: the five limit settings, the mail table's originator (originator, sent) index, and 0005's ledger row.
     * Valid only while the five settings hold their defaults (the index holds no data of its own). Each test that calls
     * it runs the step again in its finally, which puts back whatever a failure left out.
     */
    private static function undoAbuseLimits(): void
    {
        self::assertSame(self::ABUSE_LIMITS, self::abuseLimits(), 'Fixture invalid: a sign-up, comment or mail limit is not its default.');
        self::assertSame(['originator', 'sent'], self::mailIndex(), 'Fixture invalid: the mail table has no originator (originator, sent) index.');
        db_query("DELETE FROM settings WHERE setting IN ('signup_hourly','comment_post_limit','comment_post_window','mail_send_limit','mail_send_window')");
        db_query('ALTER TABLE mail DROP KEY originator');
        self::forget(['0005-abuse-limits']);
        $GLOBALS['settings'] = null;
    }

    /** 1.1.2's default login banner, which every install up to 1.0.0 stored, and the fresh install's (Maintenance task 5, J7). */
    private const string OLD_BANNER = '*BETA* This is a BETA of this website, things are likely to change now and again, as it is under active development *BETA*';
    private const string NEW_BANNER = 'Welcome to the realm. Sign in to continue your adventure, or create a character to begin one.';

    /** @return list<string> the stored login banner; none without its row */
    private static function loginBanner(): array
    {
        return array_column(db_query("SELECT value FROM settings WHERE setting='loginbanner'"), 'value');
    }

    /**
     * Undo what upgrade step 0006 changes (Maintenance task 5, J7), as a database from before it, such as one installed
     * from v1.0.0: the login banner back to 1.1.2's default, and 0006's ledger row. Valid only while the banner is the
     * fresh install's. Each test that calls it runs the step again in its finally, which puts the fresh banner back.
     */
    private static function undoLoginBanner(): void
    {
        self::assertSame([self::NEW_BANNER], self::loginBanner(), 'Fixture invalid: the login banner is not the fresh install\'s.');
        db_query("UPDATE settings SET value=? WHERE setting='loginbanner'", true, [self::OLD_BANNER]);
        self::forget(['0006-plain-login-banner']);
        $GLOBALS['settings'] = null;
    }

    /** The installed test database's update check setting, kept while a test undoes step 0007 (Maintenance task 7). */
    private static ?string $updateCheck = null;

    /**
     * Undo what upgrade step 0007 adds (Maintenance task 7), as a database from before it, such as one installed from
     * v1.0.0: the update_check settings row, and 0007's ledger row. The fresh install stores it on ('1'); FreshInstallTest
     * turns it off ('0') for the rest of the suite, so that no test's daily maintenance asks GitHub, and that value is
     * kept for keepUpdateCheck() to put back. Valid only while the setting is the suite's and no check is on record (a
     * check, never an install or a step, writes update_check_last).
     */
    private static function undoUpdateCheck(): void
    {
        self::assertSame([['value' => '0']], db_query("SELECT value FROM settings WHERE setting='update_check'"), 'Fixture invalid: the update check is not the suite\'s (off).');
        self::assertSame([], db_query("SELECT value FROM settings WHERE setting='update_check_last'"), 'Fixture invalid: an update check is on record.');
        self::$updateCheck = '0';
        db_query("DELETE FROM settings WHERE setting='update_check'");
        self::forget(['0007-update-check']);
        $GLOBALS['settings'] = null;
    }

    /**
     * After an upgrade that ran step 0007: the row it added is on ('1'), as a fresh install stores it, and no check is on
     * record. The suite's value (off) is then put back, so that every other value of the upgraded database is compared
     * with the installed one exactly, and no later test's daily maintenance asks GitHub.
     */
    private static function keepUpdateCheck(): void
    {
        self::assertSame([['value' => '1']], db_query("SELECT value FROM settings WHERE setting='update_check'"), 'step 0007 added the update check, on');
        self::assertSame([], db_query("SELECT value FROM settings WHERE setting='update_check_last'"), 'step 0007 wrote no check record');
        self::restoreUpdateCheck();
    }

    /** The suite's update check setting back in its row, whatever a failure left (each test's finally). */
    private static function restoreUpdateCheck(): void
    {
        if (self::$updateCheck === null) return;
        db_query("INSERT INTO settings (setting,value) VALUES ('update_check',?) ON DUPLICATE KEY UPDATE value=?", true, [self::$updateCheck, self::$updateCheck]);
        $GLOBALS['settings'] = null;
    }

    /**
     * Undo what upgrade step 0008 changes (Maintenance task 11), as a database from before it, such as one installed from
     * v1.1.0-rc.1: the eight rows nothing reads, with the values that install stored, the six-language serverlanguages
     * list (step 0003's text), and 0008's ledger row; charset was UTF-8 there too. Valid only while the database holds the
     * fresh install's values: none of the eight, charset UTF-8, English only, and English the default language. Undo it
     * before step 0003, whose list this step replaces.
     */
    private static function undoGameSettingsCleanup(): void
    {
        $names = array_keys(self::UNREAD);
        self::assertSame([], db_query('SELECT setting FROM settings WHERE setting IN (' . implode(',', array_fill(0, count($names), '?')) . ')', true, $names), 'Fixture invalid: a row step 0008 deletes is stored.');
        self::assertSame([['value' => 'UTF-8']], db_query("SELECT value FROM settings WHERE setting='charset'"), 'Fixture invalid: charset is not UTF-8.');
        self::assertSame([['value' => self::LANGUAGES]], db_query("SELECT value FROM settings WHERE setting='serverlanguages'"), 'Fixture invalid: serverlanguages is not the fresh install\'s.');
        self::assertSame([['value' => 'en']], db_query("SELECT value FROM settings WHERE setting='defaultlanguage'"), 'Fixture invalid: the default language is not English.');
        foreach (self::UNREAD as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
        db_query("UPDATE settings SET value=? WHERE setting='serverlanguages'", true, [self::OLD_LANGUAGES]);
        self::forget(['0008-game-settings-cleanup']);
        $GLOBALS['settings'] = null;
    }

    /**
     * Undo what upgrade step 0009 changes (Maintenance task 12), as a database from before it, such as one installed from
     * v1.1.0-rc.1 or v1.0.0: instantexp stored empty, as their installers stored false, and 0009's ledger row. Valid only
     * while the database holds the fresh install's 0. Each test that calls it runs the step again in its finally, which
     * puts the 0 back.
     */
    private static function undoInstantexp(): void
    {
        self::assertSame([['value' => '0']], db_query("SELECT value FROM settings WHERE setting='instantexp'"), 'Fixture invalid: instantexp is not the fresh install\'s 0.');
        db_query("UPDATE settings SET value='' WHERE setting='instantexp'");
        self::forget(['0009-instantexp-stored-as-shown']);
        $GLOBALS['settings'] = null;
    }

    /**
     * The source code address as every install before step 0011 stored it (Maintenance task 35): Resurrection's
     * repository, and 0011's ledger row removed. Valid only while the database holds the fresh install's address. Each
     * test that calls it runs the step again in its finally, which puts the address back.
     */
    private static function undoOwnSourceUrl(): void
    {
        self::assertSame([['value' => self::SOURCE]], db_query("SELECT value FROM settings WHERE setting='sourceurl'"), 'Fixture invalid: the source code address is not the fresh install\'s.');
        db_query("UPDATE settings SET value=? WHERE setting='sourceurl'", true, [self::OLD_SOURCE]);
        self::forget(['0011-own-source-url']);
        $GLOBALS['settings'] = null;
    }

    /**
     * Undo what upgrade step 0013 adds (Maintenance task 57), as a database from before it: the compatible_list table,
     * the modlist_update settings row, and 0013's ledger row. Valid only while the database holds the fresh install's:
     * the table empty and the setting off. Each test that calls it puts both back in its finally
     * (restoreCompatibleList()).
     */
    private static function undoCompatibleList(): void
    {
        self::assertSame([], db_query('SELECT name FROM compatible_list'), 'Fixture invalid: the compatible_list table is not empty.');
        self::assertSame([['value' => '0']], db_query("SELECT value FROM settings WHERE setting='modlist_update'"), 'Fixture invalid: the compatible list\'s download is not off.');
        db_query('DROP TABLE compatible_list');
        db_query("DELETE FROM settings WHERE setting='modlist_update'");
        self::forget(['0013-compatible-list']);
        $GLOBALS['settings'] = null;
    }

    /** The fresh install's compatible_list table and setting, if a test removed them and a failure left them out (each test's finally). */
    private static function restoreCompatibleList(): void
    {
        (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0013-compatible-list')['apply'])();
        $GLOBALS['settings'] = null;
    }

    /**
     * Undo what upgrade step 0014 adds (Maintenance task 67), as a database from before it: the game_texts table and
     * 0014's ledger row. Valid only while the table is empty, as the fresh install makes it. Each test that calls it
     * puts it back in its finally (restoreGameTexts()).
     */
    private static function undoGameTexts(): void
    {
        self::assertSame([], db_query('SELECT name FROM game_texts'), 'Fixture invalid: the game_texts table is not empty.');
        db_query('DROP TABLE game_texts');
        self::forget(['0014-game-texts', '0015-forest-event-streak', '0016-dragon-chronicle', '0017-forest-search-odds', '0018-daily-contracts-module', '0019-season-summaries', '0020-villages-module', '0022-race-villages', '0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
        // Steps 0015 (Maintenance task 88) and 0016 (Maintenance task 97) follow 0014 in the ledger, so a ledger without 0014
        // holds neither. Only their ledger rows go here, since 0015's column and settings and 0016's empty table change no
        // other test's snapshot comparison; their own tests (testStep0015AddsTheForestEventStreak, undoForestStreak(), and
        // testStep0016AddsTheDragonChronicleTable, undoDragonChronicle()) undo them all.
    }

    /** The fresh install's game_texts table, if a test removed it and a failure left it out (each test's finally). */
    private static function restoreGameTexts(): void
    {
        (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0014-game-texts')['apply'])();
    }

    /**
     * Undo what upgrade step 0012 adds (Maintenance task 44), as a database from before it: the news.newstime column
     * (and with it its index), the newspapername settings row, and 0012's ledger row. Valid only while the database
     * holds the fresh install's, with no news line stored with a time. Each test that calls it runs the step again in
     * its finally, which puts them back.
     */
    private static function undoNewspaper(): void
    {
        self::assertSame([['value' => self::PAPER]], db_query("SELECT value FROM settings WHERE setting='newspapername'"), 'Fixture invalid: the newspaper\'s name is not the fresh install\'s.');
        self::assertSame([], db_query('SELECT newsid FROM news WHERE newstime<>0'), 'Fixture invalid: a news line has a time.');
        db_query('ALTER TABLE news DROP COLUMN newstime');
        db_query("DELETE FROM settings WHERE setting='newspapername'");
        self::forget(['0012-newspaper']);
        $GLOBALS['settings'] = null;
    }

    /**
     * Undo what upgrade step 0010 adds (Maintenance task 19), as a database from before it, such as one installed from
     * v1.1.0-rc.2, v1.1.0-rc.1 or v1.0.0: the mailfromname settings row, and 0010's ledger row. Valid only while the
     * database holds the fresh install's name. Each test that calls it runs the step again in its finally, which puts the
     * row back.
     */
    private static function undoMailFromName(): void
    {
        self::assertSame([['value' => self::NAME]], db_query("SELECT value FROM settings WHERE setting='mailfromname'"), 'Fixture invalid: the sender name is not the fresh install\'s.');
        db_query("DELETE FROM settings WHERE setting='mailfromname'");
        self::forget(['0010-mail-from-name']);
        $GLOBALS['settings'] = null;
    }

    /**
     * The three seed values step 0003 rewrites, back to the broken bytes a v1.0.0-rc.1 install wrote (its own
     * installer's lines: master 5, serverlanguages, the nasty word list), and 0003's ledger row removed. Valid only
     * while they hold the fresh install's values.
     */
    private static function undoSeedText(): void
    {
        foreach (self::seedText() as [$sql, $fixed, $broken, $read]) {
            self::assertSame($fixed, $read(), 'Fixture invalid: a seed value is not the fresh install\'s.');
            db_query($sql, true, [$broken]);
            self::assertSame($broken, $read());
        }
        self::forget(['0003-utf8-seed-text']);
    }

    /** @return list<array{string, string, string, \Closure(): string}> each seed row: its UPDATE, the fixed value, rc.1's value, a reader */
    private static function seedText(): array
    {
        $rc1 = (string)shell_exec('git -C ' . escapeshellarg(dirname(__DIR__, 2)) . ' show v1.0.0-rc.1:lib/installer/installer_sqlstatements.php');
        self::assertStringContainsString("VALUES (5,'Un\u{FFFD}lith'", $rc1, 'v1.0.0-rc.1 seeds master 5 with the replacement character');
        preg_match('/VALUES \("(\*damn\*[^"]*)", "nasty"\)/', $rc1, $words);
        preg_match("/'serverlanguages','([^']*)'/", $rc1, $languages);
        self::assertCount(2, $words);
        self::assertCount(2, $languages);
        $value = static fn (string $sql): \Closure => static fn (): string => (string)(db_query($sql)[0]['v'] ?? '');
        return [
            ['UPDATE masters SET creaturename=? WHERE creatureid=5', 'Unélith', 'Un' . "\u{FFFD}" . 'lith', $value('SELECT creaturename AS v FROM masters WHERE creatureid=5')],
            ["UPDATE settings SET value=? WHERE setting='serverlanguages'", 'en,English,fr,Français,dk,Danish,de,Deutsch,es,Español,it,Italian', $languages[1], $value("SELECT value AS v FROM settings WHERE setting='serverlanguages'")],
            ["UPDATE nastywords SET words=? WHERE type='nasty'", str_replace('kyrp' . "\u{FFFD}" . '*', 'kyrpä*', $words[1]), $words[1], $value("SELECT words AS v FROM nastywords WHERE type='nasty'")],
        ];
    }

    public function testAccountMailStepMatchesTheFreshInstall(): void
    {
        // Phase 6 task 13a: the first real step. On a database without it, the upgrade brings back exactly the fresh
        // install's schema and rows; run again, it changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        try {
            self::undoAccountMail(['account_tokens', 'account_mail_log', 'emailverified']);
            $old = resurrection_database_snapshot();
            self::assertArrayNotHasKey('account_tokens', $old['tables']);
            self::assertArrayNotHasKey('account_mail_log', $old['tables']);
            self::assertNotContains('emailverified', array_column($old['tables']['accounts']['columns'], 'name'));
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', '- step 0001-account-mail: Add account mail: the account_tokens and account_mail_log tables and the accounts.emailverified column',
                '- step 0002-signin-limits: Add the sign-in limit settings with their defaults: signin_fail_pair, signin_fail_address and signin_fail_account', '- step 0003-utf8-seed-text: Write the UTF-8 text 1.1.2 meant into three seed values: master 5 (Unélith), serverlanguages (Français, Español) and the nasty word list (kyrpä*)',
                '- step 0004-anonymous-form-secret: Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in', '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender', '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default', '- step 0007-update-check: Add the update check setting (update_check), on by default', self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'],
                $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', '- step 0001-account-mail: Add account mail: the account_tokens and account_mail_log tables and the accounts.emailverified column',
                '- step 0002-signin-limits: Add the sign-in limit settings with their defaults: signin_fail_pair, signin_fail_address and signin_fail_account', '- step 0003-utf8-seed-text: Write the UTF-8 text 1.1.2 meant into three seed values: master 5 (Unélith), serverlanguages (Français, Español) and the nasty word list (kyrpä*)',
                '- step 0004-anonymous-form-secret: Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in', '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender', '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default', '- step 0007-update-check: Add the update check setting (update_check), on by default', self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0001-account-mail', '- applied and recorded step 0002-signin-limits', '- applied and recorded step 0003-utf8-seed-text',
                '- applied and recorded step 0004-anonymous-form-secret', '- applied and recorded step 0005-abuse-limits', '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries', '- applied and recorded step 0020-villages-module', '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core', 'Upgrade complete: applied 31 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepFormSecret();
            self::keepUpdateCheck();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: the database is current and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0001-account-mail')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            // The sign-in limits undoAccountMail() removed, if a failure left them out (0002 adds only missing rows), and
            // the seed text it set back (0003 changes only the broken values), and the install's own form secret, and the
            // limit rows and mail index it removed (0005 adds only what is missing), the banner it set back (0006
            // changes only 1.1.2's default), and the suite's update check setting it removed.
            (StepCatalog::load($real, '0002-signin-limits')['apply'])();
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            self::restoreFormSecret();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And the source code address, if a failure left the old default: 0011 replaces only that.
            (StepCatalog::load($real, '0011-own-source-url')['apply'])();
            // And the newspaper, if a failure left it out: 0012 adds only what is missing.
            (StepCatalog::load($real, '0012-newspaper')['apply'])();
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definitions out and reads none from shared code.
        $source = (string)file_get_contents($real . '/0001-account-mail.php');
        foreach (['resurrection_', 'require', 'include', 'table_create', 'descriptor'] as $shared) self::assertStringNotContainsString($shared, $source);
    }

    public function testSignInLimitsStepAddsMissingRowsAndKeepsAChangedOne(): void
    {
        // Phase 6 task 18's fix: the fresh install stores the three sign-in limits; a database installed from
        // v1.0.0-rc.1 has no rows. Step 0002 adds each missing row with its default, so the upgraded database matches
        // the fresh install; it keeps a row that exists, whatever its value, changes no other row, and a rerun changes
        // nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $names = ['signin_fail_pair', 'signin_fail_address', 'signin_fail_account'];
        $limits = static fn (): array => array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('signin_fail_pair','signin_fail_address','signin_fail_account') "), 'value', 'setting');
        $remove = static function (array $settings): void { foreach ($settings as $setting) db_query('DELETE FROM settings WHERE setting=?', true, [$setting]); };
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $saved = $limits();
        $original = resurrection_database_snapshot();
        try {
            // The test database is installed fresh: its limits are the defaults, so it is the fresh install to match.
            self::assertSame(['signin_fail_account' => '50', 'signin_fail_address' => '20', 'signin_fail_pair' => '5'], $saved, 'Fixture invalid: the limits are not the defaults.');
            $fresh = self::withoutLedgerTimes();
            // A database from before the step: no rows, and 0002 not recorded; so from before 0003 too (Phase 6 task 20),
            // and from before 0004 (Maintenance task 2), 0005 (Maintenance task 4), 0006 (Maintenance task 5), 0007
            // (Maintenance task 7), 0008 (Maintenance task 11) and 0009 (Maintenance task 12).
            $remove($names);
            self::forget(['0002-signin-limits']);
            // And from before 0009 and 0008, undone first: 0008 replaces the list 0003 writes.
            self::undoMailFromName();
            self::undoOwnSourceUrl();
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            self::undoSeedText();
            self::undoFormSecret();
            self::undoAbuseLimits();
            self::undoLoginBanner();
            self::undoUpdateCheck();
            $GLOBALS['settings'] = null;
            $old = resurrection_database_snapshot();
            self::assertSame([], $limits());
            self::assertSame('behind', resurrection_database_state());
            $pending = '- step 0002-signin-limits: Add the sign-in limit settings with their defaults: signin_fail_pair, signin_fail_address and signin_fail_account';
            $seed = '- step 0003-utf8-seed-text: Write the UTF-8 text 1.1.2 meant into three seed values: master 5 (Unélith), serverlanguages (Français, Español) and the nasty word list (kyrpä*)';
            $secret = '- step 0004-anonymous-form-secret: Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in';
            $abuse = '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender';
            $check = '- step 0007-update-check: Add the update check setting (update_check), on by default';
            $banner = '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default';
            self::assertSame(['Pending:', $pending, $seed, $secret, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, $seed, $secret, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0002-signin-limits', '- applied and recorded step 0003-utf8-seed-text',
                '- applied and recorded step 0004-anonymous-form-secret', '- applied and recorded step 0005-abuse-limits', '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries', '- applied and recorded step 0020-villages-module', '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core', 'Upgrade complete: applied 30 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepFormSecret();
            self::keepUpdateCheck();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0002-signin-limits')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // An administrator already set the pair limit to 8 and the address limit to its lowest, 5, and one row is
            // missing: the step adds only the missing row, keeps both values, and changes no other row.
            db_query("UPDATE settings SET value='8' WHERE setting='signin_fail_pair'");
            db_query("UPDATE settings SET value='5' WHERE setting='signin_fail_address'");
            $remove(['signin_fail_account']);
            $before = resurrection_database_snapshot();
            (StepCatalog::load($real, '0002-signin-limits')['apply'])();
            $after = resurrection_database_snapshot();
            self::assertSame(['signin_fail_account' => '50', 'signin_fail_address' => '5', 'signin_fail_pair' => '8'], $limits());
            $added = array_values(array_diff($after['rows']['settings'], $before['rows']['settings']));
            self::assertSame([json_encode(['setting' => 'signin_fail_account', 'value' => '50'])], $added);
            self::assertSame([], array_diff($before['rows']['settings'], $after['rows']['settings']), 'no settings row changed or removed');
            unset($before['rows']['settings'], $after['rows']['settings']);
            self::assertSame($before, $after, 'no other table changed');
            (StepCatalog::load($real, '0002-signin-limits')['apply'])();
            self::assertSame(['signin_fail_account' => '50', 'signin_fail_address' => '5', 'signin_fail_pair' => '8'], $limits(), 'a rerun keeps them');
        } finally {
            $remove($names);
            foreach ($saved as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            self::restoreFormSecret();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And the source code address, if a failure left the old default: 0011 replaces only that.
            (StepCatalog::load($real, '0011-own-source-url')['apply'])();
            // And the newspaper, if a failure left it out: 0012 adds only what is missing.
            (StepCatalog::load($real, '0012-newspaper')['apply'])();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out, reads none from shared code, and touches only the settings table.
        $source = (string)file_get_contents($real . '/0002-signin-limits.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'UPDATE', 'DELETE', 'REPLACE'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(2, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("['signin_fail_pair' => '5', 'signin_fail_address' => '20', 'signin_fail_account' => '50']", $source);
    }

    public function testSeedTextStepFixesTheBrokenValuesAndLeavesAnEditedOne(): void
    {
        // Phase 6 task 20 (R9): v1.0.0-rc.1 seeded master 5, serverlanguages and the nasty word list with U+FFFD where
        // 1.1.2 had Latin-1 letters. Step 0003 writes the text 1.1.2 meant wherever the row still holds exactly rc.1's
        // value, so the upgraded database matches the fresh install; a value an administrator edited is left alone, no
        // other row changes, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $seed = self::seedText();
        try {
            // A database from before 0003 is from before 0004 (Maintenance task 2), 0005 (Maintenance task 4), 0006
            // (Maintenance task 5), 0007 (Maintenance task 7), 0008 (Maintenance task 11) and 0009 (Maintenance task 12)
            // too; 0009 and 0008 are undone first, because 0008 replaces the list 0003 writes.
            self::undoMailFromName();
            self::undoOwnSourceUrl();
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            self::undoSeedText();
            self::undoFormSecret();
            self::undoAbuseLimits();
            self::undoLoginBanner();
            self::undoUpdateCheck();
            $old = resurrection_database_snapshot();
            self::assertSame('behind', resurrection_database_state());
            $pending = '- step 0003-utf8-seed-text: Write the UTF-8 text 1.1.2 meant into three seed values: master 5 (Unélith), serverlanguages (Français, Español) and the nasty word list (kyrpä*)';
            $secret = '- step 0004-anonymous-form-secret: Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in';
            $abuse = '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender';
            $check = '- step 0007-update-check: Add the update check setting (update_check), on by default';
            $banner = '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default';
            self::assertSame(['Pending:', $pending, $secret, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, $secret, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0003-utf8-seed-text', '- applied and recorded step 0004-anonymous-form-secret',
                '- applied and recorded step 0005-abuse-limits', '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries', '- applied and recorded step 0020-villages-module', '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core', 'Upgrade complete: applied 29 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepFormSecret();
            self::keepUpdateCheck();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // serverlanguages ends English only: step 0008 (Maintenance task 11) replaces 0003's list, the old default.
            foreach ($seed as $n => [, $fixed, , $read]) self::assertSame($n === 1 ? self::LANGUAGES : $fixed, $read());
            self::assertSame('Unélith', $seed[0][3]());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // An administrator renamed master 5 (to a name that still carries the replacement character) and edited the
            // word list; serverlanguages is still rc.1's. The step fixes only serverlanguages and keeps both edits.
            foreach ($seed as [$sql, , $broken]) db_query($sql, true, [$broken]);
            $renamed = 'Un' . "\u{FFFD}" . 'lith the Wise';
            db_query($seed[0][0], true, [$renamed]);
            $words = $seed[2][2] . ' extra';
            db_query($seed[2][0], true, [$words]);
            $before = resurrection_database_snapshot();
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            $after = resurrection_database_snapshot();
            self::assertSame($renamed, $seed[0][3]());
            self::assertSame($seed[1][1], $seed[1][3]());
            self::assertSame($words, $seed[2][3]());
            $changed = array_keys(array_filter($after['rows'], static fn (array $rows, string $table): bool => $rows !== $before['rows'][$table], ARRAY_FILTER_USE_BOTH));
            self::assertSame(['settings'], $changed, 'only the settings row changed');
            self::assertCount(1, array_diff($after['rows']['settings'], $before['rows']['settings']));
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            self::assertSame($after, resurrection_database_snapshot(), 'a rerun changes nothing');
        } finally {
            foreach ($seed as [$sql, $fixed]) db_query($sql, true, [$fixed]);
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            self::restoreFormSecret();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And the source code address, if a failure left the old default: 0011 replaces only that.
            (StepCatalog::load($real, '0011-own-source-url')['apply'])();
            // And the newspaper, if a failure left it out: 0012 adds only what is missing.
            (StepCatalog::load($real, '0012-newspaper')['apply'])();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out and reads none from shared code; the installer seeds the fixed text.
        $source = (string)file_get_contents($real . '/0003-utf8-seed-text.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'INSERT', 'DELETE', 'REPLACE'] as $shared) self::assertStringNotContainsString($shared, $source);
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_sqlstatements.php');
        self::assertStringNotContainsString("\u{FFFD}", $installer);
        foreach (["(5,'Unélith'", 'fr,Français', 'es,Español', ' kyrpä* '] as $text) self::assertStringContainsString($text, $installer);
    }

    public function testFormSecretStepAddsTheSecretAndKeepsAWellFormedOne(): void
    {
        // Maintenance task 2: the fresh install stores the anonymous form secret (32 random bytes as 64 hex characters,
        // the anon_form_secret setting); a database installed from v1.0.0 has no row. Step 0004 adds one, with its own
        // random value, so the upgraded database holds what a fresh install does. It keeps a well-formed secret, replaces
        // one that is not 64 hex characters (the game would refuse to sign with it), changes no other row, and a rerun
        // changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $read = static fn (): array => array_column(db_query("SELECT value FROM settings WHERE setting='anon_form_secret'"), 'value');
        $pending = '- step 0004-anonymous-form-secret: Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in';
        $abuse = '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender';
        $check = '- step 0007-update-check: Add the update check setting (update_check), on by default';
        $banner = '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default';
        try {
            // A database from before 0004 is from before 0005 (Maintenance task 4), 0006 (Maintenance task 5), 0007
            // (Maintenance task 7), 0008 (Maintenance task 11) and 0009 (Maintenance task 12) too.
            self::undoFormSecret();
            self::undoAbuseLimits();
            self::undoLoginBanner();
            self::undoUpdateCheck();
            self::undoMailFromName();
            self::undoOwnSourceUrl();
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            $old = resurrection_database_snapshot();
            self::assertSame([], $read());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', $pending, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0004-anonymous-form-secret', '- applied and recorded step 0005-abuse-limits',
                '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries', '- applied and recorded step 0020-villages-module', '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core', 'Upgrade complete: applied 28 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepFormSecret();
            self::keepUpdateCheck();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, keeps the well-formed secret.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0004-anonymous-form-secret')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            self::assertSame([self::$formSecret], $read());
            // A value that is not 64 lower-case hex characters is replaced by a new secret; only that row changes, and a
            // rerun keeps the new one.
            foreach (['', str_repeat('g', 64), str_repeat('AB', 32), substr((string)self::$formSecret, 1), self::$formSecret . '0', self::$formSecret . "\n"] as $bad) {
                db_query("UPDATE settings SET value=? WHERE setting='anon_form_secret'", true, [$bad]);
                $before = resurrection_database_snapshot();
                (StepCatalog::load($real, '0004-anonymous-form-secret')['apply'])();
                $after = resurrection_database_snapshot();
                [$made] = $read();
                self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $made, var_export($bad, true));
                self::assertNotSame(self::$formSecret, $made);
                $changed = array_keys(array_filter($after['rows'], static fn (array $rows, string $table): bool => $rows !== $before['rows'][$table], ARRAY_FILTER_USE_BOTH));
                self::assertSame(['settings'], $changed, 'only the settings table changed');
                self::assertSame([json_encode(['setting' => 'anon_form_secret', 'value' => $made])], array_values(array_diff($after['rows']['settings'], $before['rows']['settings'])));
                self::assertSame([json_encode(['setting' => 'anon_form_secret', 'value' => $bad])], array_values(array_diff($before['rows']['settings'], $after['rows']['settings'])));
                unset($before['rows'], $after['rows']);
                self::assertSame($before, $after, 'no table definition changed');
                (StepCatalog::load($real, '0004-anonymous-form-secret')['apply'])();
                self::assertSame([$made], $read(), 'a rerun keeps it');
            }
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            self::restoreFormSecret();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And the source code address, if a failure left the old default: 0011 replaces only that.
            (StepCatalog::load($real, '0011-own-source-url')['apply'])();
            // And the newspaper, if a failure left it out: 0012 adds only what is missing.
            (StepCatalog::load($real, '0012-newspaper')['apply'])();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step makes its value itself and reads nothing from shared code; the fresh install makes the same row.
        $source = (string)file_get_contents($real . '/0004-anonymous-form-secret.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'echo', 'print', 'error_log'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(2, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString('bin2hex(random_bytes(32))', $source);
        $install = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/fresh_install.php');
        self::assertStringContainsString("['anon_form_secret', bin2hex(random_bytes(32))]", $install);
    }

    public function testAbuseLimitsStepAddsTheSettingsAndTheMailIndexAndKeepsChangedValues(): void
    {
        // Maintenance task 4 (J3): the fresh install stores the five limit settings (sign-ups, comments, player mail) and
        // gives the mail table an index on its sender and time; a database installed from v1.0.0 has neither. Step 0005
        // adds each missing row with its default and the index, so the upgraded database matches the fresh install. It
        // keeps a row that exists, whatever its value, puts right an originator index that holds other columns, changes
        // nothing else, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $pending = '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender';
        $check = '- step 0007-update-check: Add the update check setting (update_check), on by default';
        $banner = '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default';
        try {
            // A database from before 0005 is from before 0006 (Maintenance task 5), 0007 (Maintenance task 7), 0008
            // (Maintenance task 11) and 0009 (Maintenance task 12) too.
            self::undoAbuseLimits();
            self::undoLoginBanner();
            self::undoUpdateCheck();
            self::undoMailFromName();
            self::undoOwnSourceUrl();
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            $old = resurrection_database_snapshot();
            self::assertSame([], self::abuseLimits());
            self::assertSame([], self::mailIndex());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', $pending, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0005-abuse-limits', '- applied and recorded step 0006-plain-login-banner',
                '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries', '- applied and recorded step 0020-villages-module', '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core', 'Upgrade complete: applied 27 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepUpdateCheck();
            self::assertSame($fresh, self::withoutLedgerTimes());
            self::assertSame(self::ABUSE_LIMITS, self::abuseLimits());
            self::assertSame(['originator', 'sent'], self::mailIndex());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // An administrator already set the comment limit to 3 and the mail window to its longest, a day, and two rows
            // are missing: the step adds only the missing rows, keeps both values, and changes no other row or table.
            db_query("UPDATE settings SET value='3' WHERE setting='comment_post_limit'");
            db_query("UPDATE settings SET value='86400' WHERE setting='mail_send_window'");
            db_query("DELETE FROM settings WHERE setting IN ('signup_hourly','mail_send_limit')");
            $before = resurrection_database_snapshot();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            $after = resurrection_database_snapshot();
            $kept = ['comment_post_limit' => '3', 'comment_post_window' => '60', 'mail_send_limit' => '10', 'mail_send_window' => '86400', 'signup_hourly' => '5'];
            self::assertSame($kept, self::abuseLimits());
            self::assertSame([json_encode(['setting' => 'mail_send_limit', 'value' => '10']), json_encode(['setting' => 'signup_hourly', 'value' => '5'])],
                array_values(array_diff($after['rows']['settings'], $before['rows']['settings'])));
            self::assertSame([], array_diff($before['rows']['settings'], $after['rows']['settings']), 'no settings row changed or removed');
            unset($before['rows']['settings'], $after['rows']['settings']);
            self::assertSame($before, $after, 'no other table changed');
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            self::assertSame($kept, self::abuseLimits(), 'a rerun keeps them');
            // An index named originator that holds other columns (the sender alone, or the two the other way round) is put
            // right: only the mail table's indexes change, and no row. A rerun changes nothing.
            foreach (['originator', 'sent,originator'] as $columns) {
                db_query('ALTER TABLE mail DROP KEY originator, ADD KEY originator (' . $columns . ')');
                self::assertSame(explode(',', $columns), self::mailIndex());
                $before = resurrection_database_snapshot();
                (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
                $after = resurrection_database_snapshot();
                self::assertSame(['originator', 'sent'], self::mailIndex(), $columns);
                self::assertSame($before['rows'], $after['rows'], 'no row changed');
                self::assertSame($upgraded['tables']['mail']['indexes'], $after['tables']['mail']['indexes'], 'the fresh install\'s mail indexes');
                $before['tables']['mail']['indexes'] = $after['tables']['mail']['indexes'] = [];
                self::assertSame($before['tables'], $after['tables'], 'no other definition changed');
                (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
                self::assertSame(['originator', 'sent'], self::mailIndex(), 'a rerun keeps it');
            }
            self::assertSame($upgraded['tables'], resurrection_database_snapshot()['tables']);
        } finally {
            db_query("DELETE FROM settings WHERE setting IN ('signup_hourly','comment_post_limit','comment_post_window','mail_send_limit','mail_send_window')");
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And the source code address, if a failure left the old default: 0011 replaces only that.
            (StepCatalog::load($real, '0011-own-source-url')['apply'])();
            // And the newspaper, if a failure left it out: 0012 adds only what is missing.
            (StepCatalog::load($real, '0012-newspaper')['apply'])();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values and its index out, reads none from shared code, and touches only the settings rows and
        // the mail table's index; the fresh install writes the same values and makes the same index.
        $source = (string)file_get_contents($real . '/0005-abuse-limits.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'UPDATE', 'DELETE', 'REPLACE', 'DROP TABLE', 'DROP COLUMN'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(2, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("['signup_hourly' => '5', 'comment_post_limit' => '6', 'comment_post_window' => '60', 'mail_send_limit' => '10', 'mail_send_window' => '600']", $source);
        self::assertStringContainsString('ADD KEY originator (originator,sent)', $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        foreach (['"signup_hourly"=>5,', '"comment_post_limit"=>6,', '"comment_post_window"=>60,', '"mail_send_limit"=>10,', '"mail_send_window"=>600,'] as $line) self::assertStringContainsString($line, $defaults);
        self::assertStringContainsString("\$tables['mail']['key-originator'] = ['name' => 'originator', 'type' => 'key', 'columns' => 'originator,sent'];",
            (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/fresh_install.php'));
    }

    public function testLoginBannerStepReplacesOnlyTheOldDefault(): void
    {
        // Maintenance task 5 (J7): the fresh install stores a plain welcome as the login banner; a database installed from
        // v1.0.0 holds 1.1.2's "*BETA*" banner. Step 0006 replaces the banner only where it is still exactly that default,
        // byte for byte, so the upgraded database matches the fresh install. A banner an operator wrote is kept, even one
        // that differs from the default only by case or a trailing space (which the settings table's collation would call
        // equal); a missing row is added; no other row or table changes, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $pending = '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default';
        $check = '- step 0007-update-check: Add the update check setting (update_check), on by default';
        $bannerRow = static fn (string $value): string => (string)json_encode(['setting' => 'loginbanner', 'value' => $value]);
        $banner = self::loginBanner();
        try {
            self::assertSame([self::NEW_BANNER], $banner, 'the fresh install stores the plain welcome');
            // A database from before 0006 is from before 0007 (Maintenance task 7), 0008 (Maintenance task 11) and 0009
            // (Maintenance task 12) too.
            self::undoLoginBanner();
            self::undoUpdateCheck();
            self::undoMailFromName();
            self::undoOwnSourceUrl();
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            $old = resurrection_database_snapshot();
            self::assertSame([self::OLD_BANNER], self::loginBanner());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', $pending, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 26 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepUpdateCheck();
            self::assertSame($fresh, self::withoutLedgerTimes());
            self::assertSame([self::NEW_BANNER], self::loginBanner());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // An operator's own banner is kept, whatever it is: their own words, 1.1.2's default with a color code, a
            // trailing space or other case, or nothing at all. Nothing changes, and a rerun keeps it.
            foreach (['`@Welcome, traveller!`0', '`^' . self::OLD_BANNER . '`0', self::OLD_BANNER . ' ', strtolower(self::OLD_BANNER), str_replace('BETA', 'Beta', self::OLD_BANNER), ''] as $own) {
                db_query("UPDATE settings SET value=? WHERE setting='loginbanner'", true, [$own]);
                $before = resurrection_database_snapshot();
                (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
                self::assertSame($before, resurrection_database_snapshot(), var_export($own, true));
                (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
                self::assertSame([$own], self::loginBanner(), 'a rerun keeps it');
            }
            // 1.1.2's default exactly, from any earlier state: replaced, and only that row changes.
            db_query("UPDATE settings SET value=? WHERE setting='loginbanner'", true, [self::OLD_BANNER]);
            $before = resurrection_database_snapshot();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            $after = resurrection_database_snapshot();
            self::assertSame([$bannerRow(self::NEW_BANNER)], array_values(array_diff($after['rows']['settings'], $before['rows']['settings'])));
            self::assertSame([$bannerRow(self::OLD_BANNER)], array_values(array_diff($before['rows']['settings'], $after['rows']['settings'])));
            unset($before['rows']['settings'], $after['rows']['settings']);
            self::assertSame($before, $after, 'no other table changed');
            // No row (the game then reads, and stores, its default): the step adds the fresh install's, and only that row.
            db_query("DELETE FROM settings WHERE setting='loginbanner'");
            $before = resurrection_database_snapshot();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            $after = resurrection_database_snapshot();
            self::assertSame([$bannerRow(self::NEW_BANNER)], array_values(array_diff($after['rows']['settings'], $before['rows']['settings'])));
            self::assertSame([], array_diff($before['rows']['settings'], $after['rows']['settings']), 'no settings row changed or removed');
            unset($before['rows']['settings'], $after['rows']['settings']);
            self::assertSame($before, $after, 'no other table changed');
            self::assertSame($upgraded, resurrection_database_snapshot());
        } finally {
            // The banner this test found, whatever it was, so a failure here leaves no value for a later test to find.
            db_query("DELETE FROM settings WHERE setting='loginbanner'");
            foreach ($banner as $value) db_query("INSERT INTO settings (setting,value) VALUES ('loginbanner',?)", true, [$value]);
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And the source code address, if a failure left the old default: 0011 replaces only that.
            (StepCatalog::load($real, '0011-own-source-url')['apply'])();
            // And the newspaper, if a failure left it out: 0012 adds only what is missing.
            (StepCatalog::load($real, '0012-newspaper')['apply'])();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out, reads none from shared code, and touches only the settings table. The fresh
        // install and the home page's fallback hold the new banner, and nothing else in the game holds the old one.
        $source = (string)file_get_contents($real . '/0006-plain-login-banner.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(1, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("\$old = '" . self::OLD_BANNER . "';", $source);
        self::assertStringContainsString("\$new = '" . self::NEW_BANNER . "';", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertStringContainsString('"loginbanner"=>"' . self::NEW_BANNER . '",', $defaults);
        $home = (string)file_get_contents(dirname(__DIR__, 2) . '/home.php');
        self::assertStringContainsString('getsetting("loginbanner","' . self::NEW_BANNER . '")', $home);
        foreach ([$defaults, $home] as $file) self::assertStringNotContainsString('This is a BETA of this website', $file);
    }

    public function testUpdateCheckStepAddsTheSettingOnAndKeepsAnExistingOne(): void
    {
        // Maintenance task 7 (Jim's decision of 2026-12-01: the update check is on by default, and a host can turn it off
        // in Game Settings): the fresh install stores update_check '1'; a database installed from v1.0.0 has no row, which
        // the game reads as on. Step 0007 adds the row, on, so the upgraded database holds what a fresh install does. It
        // keeps a row that exists, an administrator's off among them, changes no other row or table, never writes the
        // check's own record (update_check_last), and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $pending = '- step 0007-update-check: Add the update check setting (update_check), on by default';
        $read = static fn (): array => array_column(db_query("SELECT value FROM settings WHERE setting='update_check'"), 'value');
        $settingRow = static fn (string $value): string => (string)json_encode(['setting' => 'update_check', 'value' => $value]);
        try {
            // A database from before 0007 is from before 0008 (Maintenance task 11) and 0009 (Maintenance task 12) too.
            self::undoUpdateCheck();
            self::undoMailFromName();
            self::undoOwnSourceUrl();
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            $old = resurrection_database_snapshot();
            self::assertSame([], $read());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', $pending, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 25 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // The one row a fresh install has, on, and nothing else: no other settings row, and no other table but the
            // ledger's new row.
            // And what step 0008 changes (Maintenance task 11): English only in place of the old list, and the eight rows
            // nothing reads gone; and step 0009 (Maintenance task 12): instantexp 0 in place of empty; and step 0010
            // (Maintenance task 19): the sender name added.
            $after = resurrection_database_snapshot();
            $row = static fn (string $setting, string $value): string => (string)json_encode(['setting' => $setting, 'value' => $value]);
            $removed = [$row('instantexp', ''), $row('serverlanguages', self::OLD_LANGUAGES)];
            foreach (self::UNREAD as $setting => $value) $removed[] = $row($setting, $value);
            // And step 0011 (Maintenance task 35): the source code address, from Resurrection's repository to this one.
            $removed[] = $row('sourceurl', self::OLD_SOURCE);
            sort($removed, SORT_STRING);
            self::assertSame([$row('instantexp', '0'), $row('mailfromname', self::NAME), $row('modlist_update', '0'), $row('newspapername', self::PAPER), $row('serverlanguages', self::LANGUAGES), $row('sourceurl', self::SOURCE), $settingRow('1')], array_values(array_diff($after['rows']['settings'], $old['rows']['settings'])));
            self::assertSame($removed, array_values(array_diff($old['rows']['settings'], $after['rows']['settings'])), 'no other settings row changed or removed');
            unset($old['rows']['settings'], $after['rows']['settings'], $old['rows']['upgrade_steps'], $after['rows']['upgrade_steps']);
            // And step 0012 (Maintenance task 44): the news table's newstime column, and so its rows.
            unset($old['tables']['news'], $after['tables']['news'], $old['rows']['news'], $after['rows']['news']);
            // Step 0013's table, which a database from before this step lacks too, is made again (Maintenance task 57).
            unset($after['tables']['compatible_list'], $after['rows']['compatible_list']);
            // And step 0014's (Maintenance task 67).
            unset($after['tables']['game_texts'], $after['rows']['game_texts']);
            self::assertSame($old, $after, 'no other table changed');
            self::keepUpdateCheck();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0007-update-check')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A row that exists is kept, whatever it holds: off (an administrator's choice, and the suite's), on, or a
            // value the game reads as on. Nothing changes, and a rerun keeps it.
            foreach (['0', '1', ''] as $value) {
                db_query("UPDATE settings SET value=? WHERE setting='update_check'", true, [$value]);
                $before = resurrection_database_snapshot();
                (StepCatalog::load($real, '0007-update-check')['apply'])();
                self::assertSame($before, resurrection_database_snapshot(), var_export($value, true));
                (StepCatalog::load($real, '0007-update-check')['apply'])();
                self::assertSame([$value], $read(), 'a rerun keeps it');
            }
            self::assertSame([], db_query("SELECT value FROM settings WHERE setting='update_check_last'"), 'no check record');
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And the source code address, if a failure left the old default: 0011 replaces only that.
            (StepCatalog::load($real, '0011-own-source-url')['apply'])();
            // And the newspaper, if a failure left it out: 0012 adds only what is missing.
            (StepCatalog::load($real, '0012-newspaper')['apply'])();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its value out, reads none from shared code, and touches only the settings table; the fresh
        // install writes the same value.
        $source = (string)file_get_contents($real . '/0007-update-check.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'UPDATE', 'DELETE', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(2, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("['update_check', '1']", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertStringContainsString('"update_check"=>1,', $defaults);
    }

    public function testGameSettingsCleanupStepRemovesUnreadRowsAndOffersEnglishOnlyWhereTheListIsTheOldDefault(): void
    {
        // Maintenance task 11: a fresh install no longer stores the eight rows 1.1.2's installer wrote that nothing reads,
        // stores charset as UTF-8, and offers English only; a database installed from v1.1.0-rc.1 (or upgraded from
        // v1.0.0) holds the eight rows and 1.1.2's six-language list. Step 0008 deletes each of the eight that is stored,
        // stores charset as UTF-8 (adding a missing row), and offers English only where serverlanguages still holds
        // exactly the old list and English is the default language (or none is stored), so the upgraded database matches
        // the fresh install. A list an administrator edited is kept, and so is the old list while another language is the
        // default; no other row or table changes, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $settingsOf = static fn (array $snapshot): array => array_column(array_map(static fn (string $row): array => json_decode($row, true, 512, JSON_THROW_ON_ERROR), $snapshot['rows']['settings']), 'value', 'setting');
        $set = static function (string $setting, ?string $value): void {
            db_query('DELETE FROM settings WHERE setting=?', true, [$setting]);
            if ($value !== null) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
        };
        $kept = $settingsOf($original);
        $touched = ['charset', 'serverlanguages', 'defaultlanguage', ...array_keys(self::UNREAD)];
        // The rows and values undoGameSettingsCleanup() puts back are the ones a v1.1.0-rc.1 install stored.
        $git = static fn (string $path): string => (string)shell_exec('git -C ' . escapeshellarg(dirname(__DIR__, 2)) . ' show v1.1.0-rc.1:' . $path);
        $rc1 = $git('lib/installer/installer_default_settings.php');
        foreach (self::UNREAD as $setting => $value) {
            if ($setting === 'newdaycron') continue;
            self::assertMatchesRegularExpression('/^\t"' . $setting . '"=>' . (is_numeric($value) ? $value : '"' . preg_quote($value, '/') . '"') . ',$/m', $rc1, $setting);
        }
        self::assertMatchesRegularExpression('/^\t"newdaycron"=>0,$/m', $rc1);
        $rc1Install = $git('lib/installer/fresh_install.php');
        foreach (["savesetting('charset', 'UTF-8');", "savesetting('newdaycron', 1);", "savesetting('serverlanguages', '" . self::OLD_LANGUAGES . "');"] as $line) {
            self::assertStringContainsString($line, $rc1Install);
        }
        try {
            // A database from before 0008 is from before 0009 (Maintenance task 12) too.
            self::undoMailFromName();
            self::undoOwnSourceUrl();
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            $old = resurrection_database_snapshot();
            $stored = $settingsOf($old);
            foreach (self::UNREAD as $setting => $value) self::assertSame($value, $stored[$setting] ?? null, $setting);
            self::assertSame(self::OLD_LANGUAGES, $stored['serverlanguages']);
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 24 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame($fresh, self::withoutLedgerTimes());
            $stored = $settingsOf(resurrection_database_snapshot());
            foreach (array_keys(self::UNREAD) as $setting) self::assertArrayNotHasKey($setting, $stored);
            self::assertSame([self::LANGUAGES, 'UTF-8', 'en'], [$stored['serverlanguages'], $stored['charset'], $stored['defaultlanguage']]);
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step = StepCatalog::load($real, '0008-game-settings-cleanup')['apply'];
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // Each case alone, on the upgraded database: case => [rows before the step, rows after it] (null: no row).
            // charset and serverlanguages are compared byte for byte, though the settings table's collation would call a
            // trailing space or another case equal.
            $cases = [
                'two of the eight, holding values of their own' => [['dictionary' => '/usr/share/dict/american-english', 'notify_every' => '5'], ['dictionary' => null, 'notify_every' => null]],
                'no charset row' => [['charset' => null], ['charset' => 'UTF-8']],
                '1.1.2\'s charset' => [['charset' => 'ISO-8859-1'], ['charset' => 'UTF-8']],
                'UTF-8 in lower case' => [['charset' => 'utf-8'], ['charset' => 'UTF-8']],
                'the old list, English the default' => [['serverlanguages' => self::OLD_LANGUAGES], ['serverlanguages' => self::LANGUAGES, 'defaultlanguage' => 'en']],
                'the old list, no default language stored' => [['serverlanguages' => self::OLD_LANGUAGES, 'defaultlanguage' => null], ['serverlanguages' => self::LANGUAGES, 'defaultlanguage' => null]],
                'the old list, German the default' => [['serverlanguages' => self::OLD_LANGUAGES, 'defaultlanguage' => 'de'], ['serverlanguages' => self::OLD_LANGUAGES, 'defaultlanguage' => 'de']],
                'an edited list' => [['serverlanguages' => 'en,English,de,Deutsch'], ['serverlanguages' => 'en,English,de,Deutsch']],
                'the old list and a space' => [['serverlanguages' => self::OLD_LANGUAGES . ' '], ['serverlanguages' => self::OLD_LANGUAGES . ' ']],
                'the old list in capitals' => [['serverlanguages' => strtoupper(self::OLD_LANGUAGES)], ['serverlanguages' => strtoupper(self::OLD_LANGUAGES)]],
            ];
            $upgradedSettings = $settingsOf($upgraded);
            foreach ($cases as $case => [$rows, $expected]) {
                foreach ($rows as $setting => $value) $set($setting, $value);
                $before = resurrection_database_snapshot();
                $step();
                $after = resurrection_database_snapshot();
                $values = $settingsOf($after);
                foreach ($expected as $setting => $value) self::assertSame($value, $values[$setting] ?? null, $case . ': ' . $setting);
                self::assertSame(array_diff_key($settingsOf($before), $expected), array_diff_key($values, $expected), $case . ': no other settings row changed');
                unset($before['rows']['settings'], $after['rows']['settings']);
                self::assertSame($before, $after, $case . ': no other table changed');
                $again = resurrection_database_snapshot();
                $step();
                self::assertSame($again, resurrection_database_snapshot(), $case . ': a rerun changes nothing');
                foreach (array_keys($rows + $expected) as $setting) $set($setting, $upgradedSettings[$setting] ?? null);
                self::assertSame($upgraded, resurrection_database_snapshot(), $case . ': put back');
            }
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            foreach ($touched as $setting) $set($setting, $kept[$setting] ?? null);
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And the source code address, if a failure left the old default: 0011 replaces only that.
            (StepCatalog::load($real, '0011-own-source-url')['apply'])();
            // And the newspaper, if a failure left it out: 0012 adds only what is missing.
            (StepCatalog::load($real, '0012-newspaper')['apply'])();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out, reads none from shared code, and touches only the settings table; the fresh
        // install stores what it leaves.
        $source = (string)file_get_contents($real . '/0008-game-settings-cleanup.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(1, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("\$old = '" . self::OLD_LANGUAGES . "';", $source);
        self::assertStringContainsString("['" . implode("', '", array_keys(self::UNREAD)) . "']", $source);
        $install = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/fresh_install.php');
        self::assertStringContainsString("savesetting('serverlanguages', '" . self::LANGUAGES . "');", $install);
        self::assertStringContainsString("savesetting('charset', 'UTF-8');", $install);
    }

    public function testInstantexpStepStoresZeroOnlyWhereTheValueIsEmpty(): void
    {
        // Maintenance task 12: every install up to v1.1.0-rc.1 stored instantexp empty (1.1.2's installer default was
        // false), which the game reads as No and Game Settings shows as No, so the first save of the form stored 0 and
        // logged a change nobody made. The fresh install now stores 0. Step 0009 stores 0 where the value is empty
        // exactly, so the upgraded database matches the fresh install, and the game reads it as it read the empty one.
        // Any other value is kept (a single space too, which some collations compare as equal to nothing), a missing row
        // stays missing, no other row or table changes, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $read = static fn (): array => array_column(db_query("SELECT value FROM settings WHERE setting='instantexp'"), 'value');
        $settingRow = static fn (string $value): string => (string)json_encode(['setting' => 'instantexp', 'value' => $value]);
        // The empty value undoInstantexp() puts back is the one v1.1.0-rc.1 and v1.0.0 stored, and the game reads it as No.
        foreach (['v1.1.0-rc.1', 'v1.0.0'] as $tag) {
            $defaults = (string)shell_exec('git -C ' . escapeshellarg(dirname(__DIR__, 2)) . ' show ' . $tag . ':lib/installer/installer_default_settings.php');
            self::assertSame(2, substr_count($defaults, "\t\"instantexp\"=>false,\n"), $tag);
        }
        $step = StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'];
        try {
            self::undoMailFromName();
            self::undoOwnSourceUrl();
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            self::undoInstantexp();
            $old = resurrection_database_snapshot();
            self::assertSame([''], $read());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::INSTANTEXP, self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 23 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // The one row changed, from empty to 0, and nothing else but the ledger's new row (and step 0010's sender name,
            // Maintenance task 19, which a database from before 0009 lacks too, and step 0011's source code address,
            // Maintenance task 35).
            $after = resurrection_database_snapshot();
            $source = static fn (string $value): string => (string)json_encode(['setting' => 'sourceurl', 'value' => $value]);
            self::assertSame([$settingRow('0'), (string)json_encode(['setting' => 'mailfromname', 'value' => self::NAME]), (string)json_encode(['setting' => 'modlist_update', 'value' => '0']), (string)json_encode(['setting' => 'newspapername', 'value' => self::PAPER]), $source(self::SOURCE)], array_values(array_diff($after['rows']['settings'], $old['rows']['settings'])));
            self::assertSame([$settingRow(''), $source(self::OLD_SOURCE)], array_values(array_diff($old['rows']['settings'], $after['rows']['settings'])), 'no other settings row changed or removed');
            unset($old['rows']['settings'], $after['rows']['settings'], $old['rows']['upgrade_steps'], $after['rows']['upgrade_steps']);
            // And step 0012 (Maintenance task 44): the news table's newstime column, and so its rows.
            unset($old['tables']['news'], $after['tables']['news'], $old['rows']['news'], $after['rows']['news']);
            // Step 0013's table, which a database from before this step lacks too, is made again (Maintenance task 57).
            unset($after['tables']['compatible_list'], $after['rows']['compatible_list']);
            // And step 0014's (Maintenance task 67).
            unset($after['tables']['game_texts'], $after['rows']['game_texts']);
            self::assertSame($old, $after, 'no other table changed');
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // Each stored value alone, on the upgraded database: only the empty one becomes 0; null is no row.
            foreach (['' => '0', ' ' => ' ', '0' => '0', '1' => '1', 'x' => 'x', '00' => '00'] as $stored => $expected) {
                $stored = (string)$stored;
                db_query("UPDATE settings SET value=? WHERE setting='instantexp'", true, [$stored]);
                $before = resurrection_database_snapshot();
                $step();
                $after = resurrection_database_snapshot();
                self::assertSame([(string)$expected], $read(), var_export($stored, true));
                $changed = $stored === (string)$expected ? [] : [$settingRow((string)$expected)];
                self::assertSame($changed, array_values(array_diff($after['rows']['settings'], $before['rows']['settings'])), var_export($stored, true) . ': no other settings row changed');
                unset($before['rows']['settings'], $after['rows']['settings']);
                self::assertSame($before, $after, var_export($stored, true) . ': no other table changed');
                $again = resurrection_database_snapshot();
                $step();
                self::assertSame($again, resurrection_database_snapshot(), var_export($stored, true) . ': a rerun changes nothing');
            }
            db_query("DELETE FROM settings WHERE setting='instantexp'");
            $before = resurrection_database_snapshot();
            $step();
            self::assertSame($before, resurrection_database_snapshot(), 'a missing row stays missing');
            self::assertSame([], $read());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            db_query("INSERT INTO settings (setting,value) VALUES ('instantexp','0') ON DUPLICATE KEY UPDATE value='0'");
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out, reads none from shared code, and touches only the settings table's one row;
        // the fresh install stores 0 (the defaults listed it twice, as 1.1.2's did, until maintenance task 18 removed the
        // second; InstallerDefaultsTest checks that each default is named once).
        $source = (string)file_get_contents($real . '/0009-instantexp-stored-as-shown.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'INSERT', 'DELETE', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(1, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString(" SET value='0' WHERE setting='instantexp' AND LENGTH(value)=0\"", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertSame(1, substr_count($defaults, "\t\"instantexp\"=>0,\n"));
        self::assertStringNotContainsString('"instantexp"=>false', $defaults);
    }

    public function testMailFromNameStepAddsTheRowAndKeepsAStoredOne(): void
    {
        // Maintenance task 19: the fresh install stores the sender name for game mail, mailfromname, as "Legend of the
        // Green Dragon"; a database installed from v1.1.0-rc.2, v1.1.0-rc.1 or v1.0.0 has no row. Step 0010 adds the row,
        // so the upgraded database holds what a fresh install does. It keeps a row that exists, whatever it holds (a
        // blank name, which sends the bare address as 1.1.2 did, among them), changes no other row or table, and a rerun
        // changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0010-mail-from-name')['apply'];
        $read = static fn (): array => array_column(db_query("SELECT value FROM settings WHERE setting='mailfromname'"), 'value');
        $settingRow = static fn (string $value): string => (string)json_encode(['setting' => 'mailfromname', 'value' => $value]);
        try {
            // A database from before 0010 is from before 0011 (Maintenance task 35) too.
            self::undoMailFromName();
            self::undoOwnSourceUrl();
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            $old = resurrection_database_snapshot();
            self::assertSame([], $read());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::FROMNAME, self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 22 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // The one row a fresh install has, and nothing else but the ledger's new row (and step 0011's source code
            // address).
            $after = resurrection_database_snapshot();
            $source = static fn (string $value): string => (string)json_encode(['setting' => 'sourceurl', 'value' => $value]);
            self::assertSame([$settingRow(self::NAME), (string)json_encode(['setting' => 'modlist_update', 'value' => '0']), (string)json_encode(['setting' => 'newspapername', 'value' => self::PAPER]), $source(self::SOURCE)], array_values(array_diff($after['rows']['settings'], $old['rows']['settings'])));
            self::assertSame([$source(self::OLD_SOURCE)], array_values(array_diff($old['rows']['settings'], $after['rows']['settings'])), 'no other settings row changed or removed');
            unset($old['rows']['settings'], $after['rows']['settings'], $old['rows']['upgrade_steps'], $after['rows']['upgrade_steps']);
            // And step 0012 (Maintenance task 44): the news table's newstime column, and so its rows.
            unset($old['tables']['news'], $after['tables']['news'], $old['rows']['news'], $after['rows']['news']);
            // Step 0013's table, which a database from before this step lacks too, is made again (Maintenance task 57).
            unset($after['tables']['compatible_list'], $after['rows']['compatible_list']);
            // And step 0014's (Maintenance task 67).
            unset($after['tables']['game_texts'], $after['rows']['game_texts']);
            self::assertSame($old, $after, 'no other table changed');
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A row that exists is kept, whatever it holds: blank (the bare address), an administrator's own name, a
            // name outside ASCII, the game's name. Nothing changes, and a rerun keeps it.
            foreach (['', 'The Boar\'s Head Inn', 'Légende du Dragon Vert', self::NAME] as $value) {
                db_query("UPDATE settings SET value=? WHERE setting='mailfromname'", true, [$value]);
                $before = resurrection_database_snapshot();
                $step();
                self::assertSame($before, resurrection_database_snapshot(), var_export($value, true));
                $step();
                self::assertSame([$value], $read(), 'a rerun keeps it');
            }
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            // The fresh install's name and source code address, whatever a failure left: the rows are put back as the
            // install stored them.
            db_query("INSERT INTO settings (setting,value) VALUES ('mailfromname',?) ON DUPLICATE KEY UPDATE value=?", true, [self::NAME, self::NAME]);
            db_query("INSERT INTO settings (setting,value) VALUES ('sourceurl',?) ON DUPLICATE KEY UPDATE value=?", true, [self::SOURCE, self::SOURCE]);
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its value out, reads none from shared code, and touches only the settings table; the fresh
        // install writes the same value.
        $source = (string)file_get_contents($real . '/0010-mail-from-name.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'UPDATE', 'DELETE', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(2, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("['mailfromname', 'Legend of the Green Dragon']", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertSame(1, substr_count($defaults, '"mailfromname"=>"Legend of the Green Dragon",'));
    }

    public function testOwnSourceUrlStepReplacesOnlyTheOldDefault(): void
    {
        // Maintenance task 35: the fresh install stores this version's repository as the source code address,
        // sourceurl; every install before it stored Resurrection's. Step 0011 stores the new address only where the
        // stored one is still exactly the old default, or adds it where there is no row, so the upgraded database holds
        // what a fresh install does. Any other address, a host's own, is kept; no other row or table changes, and a
        // rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0011-own-source-url')['apply'];
        $read = static fn (): array => array_column(db_query("SELECT value FROM settings WHERE setting='sourceurl'"), 'value');
        try {
            self::undoOwnSourceUrl();
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            $old = resurrection_database_snapshot();
            self::assertSame([self::OLD_SOURCE], $read());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::OWNSOURCE, self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper', '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 21 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame([self::SOURCE], $read());
            // The one row changed, and nothing else but the ledger's new row.
            $after = resurrection_database_snapshot();
            self::assertCount(3, array_diff($after['rows']['settings'], $old['rows']['settings']), 'the address, step 0012\'s newspaper name and step 0013\'s setting');
            unset($old['rows']['settings'], $after['rows']['settings'], $old['rows']['upgrade_steps'], $after['rows']['upgrade_steps']);
            // And step 0012 (Maintenance task 44): the news table's newstime column, and so its rows.
            unset($old['tables']['news'], $after['tables']['news'], $old['rows']['news'], $after['rows']['news']);
            // Step 0013's table, which a database from before this step lacks too, is made again (Maintenance task 57).
            unset($after['tables']['compatible_list'], $after['rows']['compatible_list']);
            // And step 0014's (Maintenance task 67).
            unset($after['tables']['game_texts'], $after['rows']['game_texts']);
            self::assertSame($old, $after, 'no other table changed');
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // An address a host set is kept: their own, the old default with a trailing slash or in another case, blank,
            // and the new default. Nothing changes.
            foreach (['https://git.example.org/my-game', self::OLD_SOURCE . '/', strtoupper(self::OLD_SOURCE), '', self::SOURCE] as $value) {
                db_query("UPDATE settings SET value=? WHERE setting='sourceurl'", true, [$value]);
                $before = resurrection_database_snapshot();
                $step();
                self::assertSame($before, resurrection_database_snapshot(), var_export($value, true));
            }
            // No row: the step adds the fresh install's, and a rerun keeps it.
            db_query("DELETE FROM settings WHERE setting='sourceurl'");
            $step();
            self::assertSame([self::SOURCE], $read());
            $step();
            self::assertSame([self::SOURCE], $read(), 'a rerun keeps it');
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            // The fresh install's address, whatever a failure left.
            db_query("INSERT INTO settings (setting,value) VALUES ('sourceurl',?) ON DUPLICATE KEY UPDATE value=?", true, [self::SOURCE, self::SOURCE]);
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out, reads none from shared code, and touches only the settings table; the fresh
        // install writes the same address.
        $source = (string)file_get_contents($real . '/0011-own-source-url.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertStringContainsString('$old = \'' . self::OLD_SOURCE . '\';', $source);
        self::assertStringContainsString('$new = \'' . self::SOURCE . '\';', $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertSame(1, substr_count($defaults, '"sourceurl"=>"' . self::SOURCE . '",'));
    }

    public function testNewspaperStepAddsTheTimeAndTheName(): void
    {
        // Maintenance task 44: the news page is a newspaper with an edition for each game day, so each news line keeps
        // the moment it was stored, news.newstime, with an index; and the paper's name is a setting, newspapername.
        // Step 0012 adds the column, the index and the row where each is missing, so the upgraded database holds what a
        // fresh install does. News lines keep their data (with newstime 0), a name a host set is kept, a run stopped
        // partway finishes on the next run, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0012-newspaper')['apply'];
        $read = static fn (): array => array_column(db_query("SELECT value FROM settings WHERE setting='newspapername'"), 'value');
        $columns = static fn (): array => array_column(db_query('SHOW COLUMNS FROM news'), 'Field');
        $index = static fn (): array => array_column(db_query("SHOW INDEX FROM news WHERE Key_name='newstime'"), 'Column_name');
        try {
            self::undoNewspaper();
            self::undoCompatibleList();
            self::undoGameTexts();
            $old = resurrection_database_snapshot();
            self::assertSame([], $read());
            self::assertNotContains('newstime', $columns());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::NEWSPAPER, self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0012-newspaper',
                '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries', '- applied and recorded step 0020-villages-module', '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core', 'Upgrade complete: applied 20 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame([self::PAPER], $read());
            self::assertSame(['newstime'], $index());
            // The news lines keep their data, each with newstime 0; no other table changes but the ledger's new rows,
            // and step 0013's table and setting row, which a database from before 0012 lacks too.
            $after = resurrection_database_snapshot();
            $strip = static function (array $rows): array {
                return array_map(static function (string $row): string { $data = json_decode($row, true); self::assertSame('0', (string)($data['newstime'] ?? '0')); unset($data['newstime']); return (string)json_encode($data); }, $rows);
            };
            self::assertSame(array_map(static fn (string $row): string => (string)json_encode(json_decode($row, true)), $old['rows']['news']), $strip($after['rows']['news']));
            self::assertCount(2, array_diff($after['rows']['settings'], $old['rows']['settings']));
            unset($after['tables']['compatible_list'], $after['rows']['compatible_list']);
            // And step 0014's (Maintenance task 67).
            unset($after['tables']['game_texts'], $after['rows']['game_texts']);
            unset($old['rows']['settings'], $after['rows']['settings'], $old['rows']['upgrade_steps'], $after['rows']['upgrade_steps'],
                $old['rows']['news'], $after['rows']['news'], $old['tables']['news'], $after['tables']['news']);
            self::assertSame($old, $after, 'no other table changed');
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A name a host set is kept, blank too.
            foreach (['`@The Dragon\'s Gazette', '', self::PAPER] as $value) {
                db_query("UPDATE settings SET value=? WHERE setting='newspapername'", true, [$value]);
                $before = resurrection_database_snapshot();
                $step();
                self::assertSame($before, resurrection_database_snapshot(), var_export($value, true));
            }
            // Stopped partway: the column without its index, then without the name too. The rerun makes only what is missing.
            db_query('ALTER TABLE news DROP KEY newstime');
            db_query("DELETE FROM settings WHERE setting='newspapername'");
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot(), 'the index and the name, made on the rerun');
            db_query("DELETE FROM settings WHERE setting='newspapername'");
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot(), 'the name alone, made on the rerun');
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            // The fresh install's column, index and name, whatever a failure left.
            $step();
            db_query("INSERT INTO settings (setting,value) VALUES ('newspapername',?) ON DUPLICATE KEY UPDATE value=?", true, [self::PAPER, self::PAPER]);
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definitions out, reads none from shared code, and changes no row but its setting's; the
        // fresh install writes the same column, index and name.
        $source = (string)file_get_contents($real . '/0012-newspaper.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'UPDATE', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertStringContainsString("ADD COLUMN `newstime` int(11) unsigned NOT NULL DEFAULT '0'", $source);
        self::assertStringContainsString("['newspapername', 'The Degolburg Herald']", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertSame(1, substr_count($defaults, '"newspapername"=>"The Degolburg Herald",'));
        $tables = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/all_tables.php');
        self::assertStringContainsString("'name'=>'newstime', 'type'=>'int(11) unsigned', 'default'=>'0'", $tables);
    }

    public function testAccountMailStepStoppedMidwayFinishesOnRerun(): void
    {
        // MySQL and MariaDB commit each table change at once, so a run stopped inside the step leaves the changes before
        // the stop. From the state after each of its three changes (and with each change alone missing), the rerun
        // checks each change first, makes only the missing ones, records the step, and ends as the fresh install.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $states = [
            'stopped after creating account_tokens' => ['account_mail_log', 'emailverified'],
            'stopped after creating account_mail_log' => ['emailverified'],
            'stopped after adding emailverified, before the ledger row' => [],
            'only account_tokens missing' => ['account_tokens'],
            'only account_mail_log missing' => ['account_mail_log'],
        ];
        try {
            foreach ($states as $state => $missing) {
                self::undoAccountMail($missing);
                self::assertSame('behind', resurrection_database_state(), $state);
                $lines = $this->upgrade($real, true);
                self::assertSame(['- applied and recorded step 0001-account-mail', '- applied and recorded step 0002-signin-limits', '- applied and recorded step 0003-utf8-seed-text',
                    '- applied and recorded step 0004-anonymous-form-secret', '- applied and recorded step 0005-abuse-limits', '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check',
                    '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-own-source-url', '- applied and recorded step 0012-newspaper',
                    '- applied and recorded step 0013-compatible-list', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries', '- applied and recorded step 0020-villages-module', '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core'], array_slice($lines, 33, 31), $state);
                self::keepFormSecret();
                self::keepUpdateCheck();
                self::assertSame($fresh, self::withoutLedgerTimes(), $state);
            }
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            // The sign-in limits undoAccountMail() removed, if a failure left them out (0002 adds only missing rows), and
            // the seed text it set back (0003 changes only the broken values), and the install's own form secret, and the
            // limit rows and mail index it removed (0005 adds only what is missing), the banner it set back (0006
            // changes only 1.1.2's default), and the suite's update check setting it removed.
            (StepCatalog::load($real, '0002-signin-limits')['apply'])();
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            self::restoreFormSecret();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And the source code address, if a failure left the old default: 0011 replaces only that.
            (StepCatalog::load($real, '0011-own-source-url')['apply'])();
            // And the newspaper, if a failure left it out: 0012 adds only what is missing.
            (StepCatalog::load($real, '0012-newspaper')['apply'])();
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testAnUpgradeFromAnOlderStepMatchesTheFreshInstall(): void
    {
        // The equivalence test. The installed database is a fresh install at HEAD. With the equivalence steps as HEAD's
        // steps, that install would have recorded all three; each step makes a change the install already has. Undoing
        // them builds the database at an older step, and the upgrade must bring back exactly the fresh install.
        $this->connect();
        $this->setAsideRealSteps();
        $directory = self::directory('equivalence');
        $steps = StepCatalog::ids($directory);
        self::assertSame(['0001-make-accounts-login-unique', '0002-add-accounts-lastnewday', '0003-seed-server-languages'], $steps);
        $original = resurrection_database_snapshot();
        // The fixture is valid only when the undone changes lose nothing: every lastnewday is still its default.
        self::assertSame([], db_query("SELECT acctid FROM accounts WHERE lastnewday<>''"), 'Fixture invalid: an account has a lastnewday value.');
        self::assertSame([['value' => self::LANGUAGES]], db_query("SELECT value FROM settings WHERE setting='serverlanguages'"));
        try {
            foreach ($steps as $step) { resurrection_upgrade_record($step); }
            $fresh = self::withoutLedgerTimes();
            $undo = [
                '0003-seed-server-languages' => static fn () => db_query("DELETE FROM settings WHERE setting='serverlanguages'"),
                '0002-add-accounts-lastnewday' => static fn () => db_query('ALTER TABLE accounts DROP COLUMN lastnewday'),
                '0001-make-accounts-login-unique' => static fn () => db_query('ALTER TABLE accounts DROP INDEX `login`, ADD KEY `login` (`login`)'),
            ];
            // At step 0002: only the last step is pending.
            $undo['0003-seed-server-languages']();
            self::forget(['0003-seed-server-languages']);
            $GLOBALS['settings'] = null;
            self::assertSame(['Pending:', '- step 0003-seed-server-languages: Seed the server languages setting', 'Applying:', '- applied and recorded step 0003-seed-server-languages',
                'Upgrade complete: applied 1 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($directory, true));
            self::assertSame($fresh, self::withoutLedgerTimes());
            // At no step: all three are pending, and the upgrade applies them in order.
            foreach ($undo as $change) { $change(); }
            self::forget($steps);
            $old = resurrection_database_snapshot();
            self::assertNotSame($fresh['tables']['accounts'], $old['tables']['accounts']);
            self::assertSame(['Pending:', '- step 0001-make-accounts-login-unique: Make the accounts login index unique', '- step 0002-add-accounts-lastnewday: Add the accounts lastnewday column',
                '- step 0003-seed-server-languages: Seed the server languages setting', 'Applying:', '- applied and recorded step 0001-make-accounts-login-unique',
                '- applied and recorded step 0002-add-accounts-lastnewday', '- applied and recorded step 0003-seed-server-languages',
                'Upgrade complete: applied 3 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($directory, true));
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Upgrading again changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 3 of 3 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($directory, true));
            self::assertSame($upgraded, resurrection_database_snapshot());
        } finally {
            self::forget($steps);
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testStepsRunInNumberOrderAndOnlyPendingOnesRun(): void
    {
        $this->connect();
        $this->setAsideRealSteps();
        $directory = self::directory('order');
        $before = resurrection_database_snapshot();
        $log = static fn () => db_query("SELECT value FROM settings WHERE setting='upgrade_fixture_log'")[0]['value'] ?? null;
        try {
            $this->upgrade($directory, true);
            self::assertSame('0001,0002,0010', $log());
            self::assertSame(['0001-first', '0002-second', '0010-tenth'], self::ledger());
            self::forget(['0010-tenth']);
            db_query("DELETE FROM settings WHERE setting='upgrade_fixture_log'");
            self::assertSame(['0010-tenth'], resurrection_upgrade_state(StepCatalog::ids($directory))['pending']);
            $this->upgrade($directory, true);
            self::assertSame('0010', $log());
        } finally {
            self::forget(['0001-first', '0002-second', '0010-tenth']);
            db_query("DELETE FROM settings WHERE setting='upgrade_fixture_log'");
        }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testAReRunAfterAPartialFailureFinishesTheUpgrade(): void
    {
        $this->connect();
        $this->setAsideRealSteps();
        $directory = self::directory('partial');
        $before = resurrection_database_snapshot();
        $columns = static fn () => array_column(db_query('SHOW COLUMNS FROM upgrade_fixture_probe'), 'Field');
        try {
            db_query("INSERT INTO settings (setting,value) VALUES ('upgrade_fixture_fail','1')");
            $lines = [];
            try {
                resurrection_upgrade($directory, true, static function (string $line) use (&$lines): void { $lines[] = $line; });
                self::fail('The failing step did not stop the upgrade.');
            } catch (UpgradeStopped $stopped) {
                self::assertMatchesRegularExpression('/\AUpgrade stopped: step 0002-two-changes failed \(0002-two-changes\.php:\d+\) and was not recorded\. The database is at the last good step: 0001-create-probe\. Nothing after the failure ran\. '
                    . 'Fix the cause and run the upgrade again: recorded steps are skipped, and every step checks for its own changes before it makes them\. If the cause cannot be fixed, restore the backup taken before this upgrade\.\z/', $stopped->getMessage());
            }
            self::assertSame(['Pending:', '- step 0001-create-probe: Create the probe table', '- step 0002-two-changes: Add two probe columns', '- step 0003-insert-row: Insert the probe row',
                'Applying:', '- applied and recorded step 0001-create-probe'], $lines);
            // The first change of the failed step is committed; its second change and the step after it did not run.
            self::assertSame(['0001-create-probe'], self::ledger());
            self::assertSame(['id', 'first'], $columns());
            self::assertSame([], db_query('SELECT id FROM upgrade_fixture_probe'));
            self::assertSame('behind', resurrection_upgrade_state(StepCatalog::ids($directory))['state']);
            // The cause fixed, the re-run skips the recorded step and the failed step skips its committed change.
            db_query("DELETE FROM settings WHERE setting='upgrade_fixture_fail'");
            self::assertSame(['Pending:', '- step 0002-two-changes: Add two probe columns', '- step 0003-insert-row: Insert the probe row', 'Applying:',
                '- applied and recorded step 0002-two-changes', '- applied and recorded step 0003-insert-row',
                'Upgrade complete: applied 2 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($directory, true));
            self::assertSame(['0001-create-probe', '0002-two-changes', '0003-insert-row'], self::ledger());
            self::assertSame(['id', 'first', 'second'], $columns());
            self::assertSame([['id' => '1', 'first' => '1', 'second' => '2']], db_query('SELECT * FROM upgrade_fixture_probe'));
        } finally {
            db_query('DROP TABLE IF EXISTS upgrade_fixture_probe');
            db_query("DELETE FROM settings WHERE setting='upgrade_fixture_fail'");
            self::forget(['0001-create-probe', '0002-two-changes', '0003-insert-row']);
        }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testADryRunListsWhatIsPendingAndChangesNothing(): void
    {
        $this->connect();
        $this->setAsideRealSteps();
        $before = resurrection_database_snapshot();
        self::assertSame(['Pending:', '- step 0001-create-probe: Create the probe table', '- step 0002-two-changes: Add two probe columns', '- step 0003-insert-row: Insert the probe row',
            'Dry run: nothing was changed.'], $this->upgrade(self::directory('partial'), false));
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testTheLockKeepsUpgradesInstallsAndMaintenanceApart(): void
    {
        $this->connect();
        $this->setAsideRealSteps();
        $before = resurrection_database_snapshot();
        $other = new \PDO('mysql:host=' . explode(':', (string)getenv('RESURRECTION_TEST_DB_HOST'))[0] . ';port=' . (explode(':', (string)getenv('RESURRECTION_TEST_DB_HOST'))[1] ?? '3306') . ';dbname=resurrection_test',
            (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD'));
        $take = static fn (string $lock): string => (string)$other->query('SELECT GET_LOCK(' . $other->quote($lock) . ', 0)')->fetchColumn();
        $release = static fn (string $lock): string => (string)$other->query('SELECT RELEASE_LOCK(' . $other->quote($lock) . ')')->fetchColumn();
        $busy = "Upgrade refused. Another upgrade, an install or maintenance (cron.php) is running on this database. Run the upgrade again once it has finished. Nothing was changed.\n";
        // A running install (its lock) or a running cron.php (the maintenance lock) keeps the upgrade from starting.
        foreach ([resurrection_install_lock_name(), resurrection_maintenance_lock_name()] as $lock) {
            self::assertSame('1', $take($lock));
            try {
                self::assertSame([1, '', $busy], $this->command('--dry-run'));
                self::assertSame([1, '', $busy], $this->command('--backup-confirmed'));
            } finally { self::assertSame('1', $release($lock)); }
        }
        // While an upgrade runs, a second upgrade, an install and cron.php cannot take their locks.
        $directory = sys_get_temp_dir() . '/resurrection-steps-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $GLOBALS['upgrade_fixture_lock'] = ['config' => self::$config, 'php' => PHP_BINARY, 'root' => dirname(__DIR__, 2),
            'install' => resurrection_install_lock_name(), 'maintenance' => resurrection_maintenance_lock_name(), 'other' => $other, 'seen' => []];
        file_put_contents($directory . '/0001-check-the-locks.php', <<<'PHP'
            <?php
            return ['description' => 'Check the locks from outside', 'apply' => static function (): void {
                $fixture =& $GLOBALS['upgrade_fixture_lock'];
                foreach (['install', 'maintenance'] as $name) {
                    $fixture['seen'][$name] = (string)$fixture['other']->query('SELECT GET_LOCK(' . $fixture['other']->quote($fixture[$name]) . ', 0)')->fetchColumn();
                }
                $process = proc_open([$fixture['php'], 'scripts/upgrade.php', '--dry-run', $fixture['config']], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $fixture['root']);
                stream_get_contents($pipes[1]); fclose($pipes[1]);
                $fixture['seen']['upgrade'] = stream_get_contents($pipes[2]); fclose($pipes[2]);
                proc_close($process);
            }];
            PHP);
        try {
            self::assertTrue(resurrection_upgrade_lock());
            try { $this->upgrade($directory, true); } finally { resurrection_upgrade_unlock(); }
            self::assertSame(['install' => '0', 'maintenance' => '0', 'upgrade' => $busy], $GLOBALS['upgrade_fixture_lock']['seen']);
            // Released afterwards: the other connection gets both.
            foreach (['install', 'maintenance'] as $name) {
                self::assertSame('1', $take($GLOBALS['upgrade_fixture_lock'][$name]));
                self::assertSame('1', $release($GLOBALS['upgrade_fixture_lock'][$name]));
            }
        } finally {
            self::forget(['0001-check-the-locks']);
            unlink($directory . '/0001-check-the-locks.php');
            rmdir($directory);
            unset($GLOBALS['upgrade_fixture_lock']);
        }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testANewerDatabaseIsRefusedAndNotChanged(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        // A step this code does not have: a newer version upgraded the database.
        resurrection_upgrade_record('9999-from-a-newer-version');
        try {
            $GLOBALS['settings'] = null;
            self::assertSame('ahead', resurrection_database_state());
            $ahead = resurrection_database_snapshot();
            $refusal = "Upgrade refused. This database is newer than this version of Legend of the Green Dragon: Enhanced: it has upgrade steps this version does not have (9999-from-a-newer-version). A downgrade is refused: run the newer version again, or restore the backup taken before it upgraded this database. Nothing was changed.\n";
            self::assertSame([1, '', $refusal], $this->command('--backup-confirmed'));
            self::assertSame([1, '', $refusal], $this->command('--dry-run'));
            self::assertSame($ahead, resurrection_database_snapshot());
        } finally { self::forget(['9999-from-a-newer-version']); }
        // A bundled module newer than this code's.
        $module = (string)db_query('SELECT modulename FROM modules ORDER BY modulename LIMIT 1')[0]['modulename'];
        $stored = (string)db_query('SELECT version FROM modules WHERE modulename=?', true, [$module])[0]['version'];
        db_query("UPDATE modules SET version='99.0' WHERE modulename=?", true, [$module]);
        try {
            self::assertSame('ahead', resurrection_database_state());
            self::assertSame([1, '', 'Upgrade refused. This database is newer than this version of Legend of the Green Dragon: Enhanced: it has module ' . $module . ' 99.0, newer than this version\'s ' . $stored
                . ". A downgrade is refused: run the newer version again, or restore the backup taken before it upgraded this database. Nothing was changed.\n"], $this->command('--backup-confirmed'));
            self::assertSame('99.0', db_query('SELECT version FROM modules WHERE modulename=?', true, [$module])[0]['version']);
        } finally { db_query('UPDATE modules SET version=? WHERE modulename=?', true, [$stored, $module]); }
        // A step missing before one that is applied.
        $directory = self::directory('out-of-order');
        $this->setAsideRealSteps();
        resurrection_upgrade_record('0002-second');
        try {
            self::assertSame('out-of-order', resurrection_upgrade_state(StepCatalog::ids($directory))['state']);
            $gap = resurrection_database_snapshot();
            try { $this->upgrade($directory, true); self::fail('An out-of-order database was upgraded.'); }
            catch (UpgradeRefused $refusal) {
                self::assertSame('The database\'s upgrade record is out of order: step 0001-first is not applied, but the later step 0002-second is. Steps only run in order, so this is not repaired: restore the backup taken before the last upgrade. Nothing was changed.', $refusal->getMessage());
            }
            self::assertSame($gap, resurrection_database_snapshot());
        } finally { self::forget(['0002-second']); $this->restoreRealSteps(); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testABundledModuleUpgradeRunsTheModuleLifecycleAndMatchesTheFreshInstall(): void
    {
        // Every installed bundled module recorded at an older version, as a database from a release before each
        // module's current version would be. The upgrade runs each module's upgrade and ends as the fresh install.
        $this->connect();
        $original = resurrection_database_snapshot();
        $installed = array_column(db_query('SELECT modulename,version FROM modules ORDER BY modulename'), 'version', 'modulename');
        self::assertSame(array_keys(resurrection_bundled_module_versions()), array_keys($installed));
        // The upgrade records a module's metadata as the fresh install does (resurrection_install_bundled_modules()).
        // A module the module manager reinstalled has get_module_info()'s infokeys, which add "description" and
        // "requires"; only the flags in them are ever read (|settings|, |prefs|, |prefs-...|), and they are the same.
        // The fixture starts from the fresh install's rows.
        $infokeys = array_column(db_query('SELECT modulename,infokeys FROM modules ORDER BY modulename'), 'infokeys', 'modulename');
        foreach (self::moduleFiles() as $module => [, $keys]) { db_query('UPDATE modules SET infokeys=? WHERE modulename=?', true, [$keys, $module]); }
        $before = resurrection_database_snapshot();
        db_query("UPDATE modules SET version='0.1'");
        try {
            self::assertSame('behind', resurrection_database_state());
            $pending = array_map(static fn (string $module): string => '- module ' . $module . ': upgrade from 0.1 to ' . $installed[$module], array_keys($installed));
            self::assertSame([0, implode("\n", ['Pending:', ...$pending, 'Dry run: nothing was changed.']) . "\n", ''], $this->command('--dry-run'));
            $done = array_map(static fn (string $module): string => '- upgraded module ' . $module . ' from 0.1 to ' . $installed[$module], array_keys($installed));
            self::assertSame([0, implode("\n", ['Pending:', ...$pending, 'Applying:', ...$done, 'Upgrade complete: applied 0 upgrade step(s) and 22 module upgrade(s). The database is current.']) . "\n", ''],
                $this->command('--backup-confirmed'));
            // Hooks, settings, active state and support tables are exactly as they were.
            self::assertSame($before, resurrection_database_snapshot());
        } finally {
            foreach ($installed as $module => $version) { db_query('UPDATE modules SET version=?, infokeys=? WHERE modulename=?', true, [$version, $infokeys[$module], $module]); }
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testStep0013AddsTheCompatibleListTable(): void
    {
        // Maintenance task 57 (issue #20): the compatible list's download keeps the versions it adds in the
        // compatible_list table, since a settings row holds at most 255 characters. Step 0013 makes the table where it is
        // missing, empty, so the upgraded database holds what a fresh install does; the download stays off (no row of its
        // setting). A rerun changes nothing, and a row a download kept stays.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0013-compatible-list')['apply'];
        try {
            self::undoCompatibleList();
            // And from before 0014 (Maintenance task 67): a later step recorded with 0013 missing is out of order.
            self::undoGameTexts();
            $old = resurrection_database_snapshot();
            self::assertArrayNotHasKey('compatible_list', $old['tables']);
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::MODLIST, self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0013-compatible-list',
                '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries', '- applied and recorded step 0020-villages-module', '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core', 'Upgrade complete: applied 19 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame($fresh, self::withoutLedgerTimes());
            self::assertSame([['setting' => 'modlist_update', 'value' => '0']], db_query("SELECT setting,value FROM settings WHERE setting IN ('modlist_update','modlist_update_last')"));
            // Run again: current, and nothing changes. The step itself, run again, changes nothing, nor takes a kept row.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A kept row and a setting a host stored stay.
            db_query("INSERT INTO compatible_list (name,value) VALUES ('extra','{\"format\":1,\"modules\":{}}')");
            db_query("UPDATE settings SET value='1' WHERE setting='modlist_update'");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
            // Stopped partway: the table without the setting. The rerun adds only the setting.
            db_query('DELETE FROM compatible_list');
            db_query("DELETE FROM settings WHERE setting='modlist_update'");
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot(), 'the setting, made on the rerun');
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCompatibleList();
            self::restoreGameTexts();
            self::restoreForestStreak();
            db_query('DELETE FROM compatible_list');
            db_query("UPDATE settings SET value='0' WHERE setting='modlist_update'");
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definitions out, reads none from shared code, and changes no row but its setting's; the
        // fresh install makes the same table from lib/all_tables.php and stores the same setting.
        $source = (string)file_get_contents($real . '/0013-compatible-list.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'UPDATE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertStringContainsString("`name` varchar(20) NOT NULL DEFAULT '',", $source);
        // A text column's default is an expression, as descriptor_createsql() writes it: MySQL 8.4 refuses a plain one
        // (error 1101), MariaDB takes either.
        self::assertStringContainsString("`value` mediumtext NOT NULL DEFAULT (''),", $source);
        self::assertStringContainsString("['modlist_update', '0']", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertSame(1, substr_count($defaults, '"modlist_update"=>0,'));
        self::assertStringContainsString('PRIMARY KEY (`name`)', $source);
    }

    public function testStep0014AddsTheGameTextsTable(): void
    {
        // Maintenance task 67 (issue #18): an edited Privacy Policy is kept in the game_texts table, since a settings
        // row holds at most 255 characters. Step 0014 makes the table where it is missing, empty, so the upgraded
        // database holds what a fresh install does and the page shows the default text. A rerun changes nothing, and a
        // row an administrator stored stays.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0014-game-texts')['apply'];
        try {
            self::undoGameTexts();
            $old = resurrection_database_snapshot();
            self::assertArrayNotHasKey('game_texts', $old['tables']);
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::TEXTS, self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0014-game-texts', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 18 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing, nor takes a stored row.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            db_query("INSERT INTO game_texts (name,value) VALUES ('privacy','An edited policy.')");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreGameTexts();
            self::restoreForestStreak();
            db_query('DELETE FROM game_texts');
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definition out, reads none from shared code, and changes no row; the fresh install makes
        // the same table from lib/all_tables.php.
        $source = (string)file_get_contents($real . '/0014-game-texts.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'INSERT', 'DELETE', 'REPLACE', 'UPDATE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertStringContainsString("`name` varchar(20) NOT NULL DEFAULT '',", $source);
        // A text column's default is an expression, as descriptor_createsql() writes it: MySQL 8.4 refuses a plain one.
        self::assertStringContainsString("`value` mediumtext NOT NULL DEFAULT (''),", $source);
        self::assertStringContainsString('PRIMARY KEY (`name`)', $source);
    }

    /**
     * Undo what upgrade step 0015 adds (Maintenance task 88), as a database from before it: the accounts.forestdry column,
     * the foreststreakstart and foreststreakstep rows and 0015's ledger row. Valid only while every account's count is 0
     * and both settings hold their defaults, as the fresh install makes them. A test that calls it puts them back in its
     * finally (restoreForestStreak()).
     */
    private static function undoForestStreak(): void
    {
        self::assertSame([], db_query('SELECT acctid FROM accounts WHERE forestdry<>0'), 'Fixture invalid: an account has a forest search count.');
        self::assertSame(['foreststreakstart' => '10', 'foreststreakstep' => '3'],
            array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('foreststreakstart','foreststreakstep') "), 'value', 'setting'),
            'Fixture invalid: a forest streak setting is not its default.');
        self::undoIronman();
        db_query('ALTER TABLE accounts DROP COLUMN forestdry');
        db_query("DELETE FROM settings WHERE setting IN ('foreststreakstart','foreststreakstep')");
        self::forget(['0015-forest-event-streak', '0016-dragon-chronicle', '0017-forest-search-odds', '0018-daily-contracts-module', '0019-season-summaries', '0020-villages-module', '0022-race-villages', '0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
        $GLOBALS['settings'] = null;
    }

    /** The fresh install's column and settings, if a test removed them and a failure left them out (each test's finally). */
    private static function restoreForestStreak(): void
    {
        (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0015-forest-event-streak')['apply'])();
        self::restoreIronman();
        $GLOBALS['settings'] = null;
    }

    /**
     * Take Ironman mode's three account columns away (Maintenance task 151), as a database from before step 0025: a fresh
     * install has them after forestdry, and a column dropped and added again goes last, so a test that drops forestdry (or
     * emailverified, which comes before it) drops them first. Valid only while no account is an Ironman. A test that calls
     * it puts them back in its finally (restoreIronman()).
     */
    private static function undoIronman(): void
    {
        self::assertSame([], db_query('SELECT acctid FROM accounts WHERE ironman<>0 OR ironmandead<>0 OR ironmandays<>0'), 'Fixture invalid: an account is an Ironman.');
        self::undoInnBard();
        db_query('ALTER TABLE accounts DROP COLUMN ironman, DROP COLUMN ironmandead, DROP COLUMN ironmandays');
    }

    /** The columns, if a test removed them and a failure left them out; step 0025 adds only what is missing. */
    private static function restoreIronman(): void
    {
        (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0025-ironman-mode')['apply'])();
        self::restoreInnBard();
    }

    /**
     * Take the inn's two account columns away (Maintenance task 168, issue #281), as a database from before step 0030: a fresh
     * install has them after Ironman mode's, and a column dropped and added again goes last, so a test that drops those drops
     * these first. Valid only while no account has heard the bard or seen a lover today. A test that calls it puts them back in
     * its finally (restoreInnBard()). The nine settings stay: the step adds only the ones that are missing.
     */
    private static function undoInnBard(): void
    {
        self::assertSame([], db_query('SELECT acctid FROM accounts WHERE seenbard<>0 OR seenlover<>0'), 'Fixture invalid: an account has a bard or lover visit today.');
        self::undoMystical();
        db_query('ALTER TABLE accounts DROP COLUMN seenbard, DROP COLUMN seenlover');
    }

    /** The columns, if a test removed them and a failure left them out; step 0030 adds only what is missing. */
    private static function restoreInnBard(): void
    {
        (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0030-inn-bard-and-lovers')['apply'])();
        self::restoreMystical();
    }

    /**
     * Take Mystical Powers' two account columns away (Maintenance task 171, issue #281), as a database from before step 0031: a
     * fresh install has them after the inn's, last of all, and a column dropped and added again goes last, so every test that
     * drops an earlier column drops these first (undoInnBard() does, as undoIronman() calls it). Valid only while no account
     * holds any skill or uses in them. A test that calls it puts them back in its finally (restoreMystical()).
     */
    private static function undoMystical(): void
    {
        self::assertSame([], db_query('SELECT acctid FROM accounts WHERE mysticskill<>0 OR mysticuses<>0'), 'Fixture invalid: an account holds Mystical Powers skill or uses.');
        db_query('ALTER TABLE accounts DROP COLUMN mysticskill, DROP COLUMN mysticuses');
    }

    /** The columns, if a test removed them and a failure left them out; step 0031 adds only what is missing. */
    private static function restoreMystical(): void
    {
        (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0031-mystical-powers-core')['apply'])();
    }

    /** Every row the Mystical Powers module kept, in the six module tables, as table => count. */
    private static function mysticModuleRows(): array
    {
        $rows = [];
        foreach (['modules', 'module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs'] as $table) {
            $count = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_identifier($table) . " WHERE modulename='specialtymysticpower'")[0]['n'];
            if ($count > 0) $rows[$table] = $count;
        }
        return $rows;
    }

    /** The module as a game from before step 0031 holds it: its rows, and the two preferences of each given account. */
    private static function putMysticModuleBack(array $prefs): void
    {
        db_query('INSERT INTO modules (modulename, formalname, active, filename, version) VALUES (?,?,?,?,?)', true, ['specialtymysticpower', 'Specialty - Mystical Powers', 1, 'specialtymysticpower.php', '1.1']);
        foreach (['specialtynames', 'incrementspecialty', 'newday'] as $location) {
            db_query('INSERT INTO module_hooks (modulename, location, `function`, whenactive, priority) VALUES (?,?,?,?,?)', true, ['specialtymysticpower', $location, 'specialtymysticpower_dohook', '', 50]);
        }
        db_query('INSERT INTO module_event_hooks (event_type, modulename, event_chance) VALUES (?,?,?)', true, ['forest', 'specialtymysticpower', '0']);
        db_query('INSERT INTO module_settings (modulename, setting, value) VALUES (?,?,?)', true, ['specialtymysticpower', 'unused', 'x']);
        db_query('INSERT INTO module_objprefs (modulename, objtype, setting, objid, value) VALUES (?,?,?,?,?)', true, ['specialtymysticpower', 'mounts', 'unused', 1, '1']);
        foreach ($prefs as $account => $pair) {
            foreach (['skill', 'uses'] as $i => $setting) {
                if ($pair[$i] === null) continue;
                db_query('INSERT INTO module_userprefs (modulename, setting, userid, value) VALUES (?,?,?,?)', true, ['specialtymysticpower', $setting, $account, $pair[$i]]);
            }
        }
    }

    public function testStep0031MakesMysticalPowersPartOfTheGameAndUninstallsTheModule(): void
    {
        // Maintenance task 171 (issue #281): Mystical Powers is the game's own, so the module `specialtymysticpower` goes. A game
        // from before has its two preferences per player (the skill points and the uses left) and its rows in the module
        // tables: the step carries a whole number from 0 to 999999999 into the new accounts.mysticskill and accounts.mysticuses
        // columns, leaves anything else at 0, keeps every player's specialty, and uninstalls the module. A game that never had
        // the module only gets the columns, which is what a fresh install holds.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0031-mystical-powers-core')['apply'];
        $accounts = [];
        $make = static function (string $login) use (&$accounts): int {
            $values = ['login' => $login, 'name' => 'Walker ' . $login, 'password' => 'x', 'emailaddress' => $login . '@example.invalid',
                'superuser' => 0, 'loggedin' => 0, 'locked' => 0, 'laston' => '2026-12-20 10:00:00', 'regdate' => '2026-12-01 10:00:00',
                'restorepage' => '', 'allowednavs' => 'a:0:{}', 'badguy' => '', 'companions' => 'a:0:{}', 'specialmisc' => '',
                'bufflist' => 'a:0:{}', 'dragonpoints' => 'a:0:{}', 'prefs' => 'a:0:{}', 'donationconfig' => '', 'uniqueid' => md5($login),
                'lastip' => '192.0.2.10', 'emailvalidation' => '', 'banoverride' => 0, 'specialty' => 'MP'];
            db_query('INSERT INTO accounts (' . implode(',', array_map('db_identifier', array_keys($values))) . ') VALUES ('
                . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
            return $accounts[] = (int)db_insert_id();
        };
        $read = static fn (int $account): array => db_query('SELECT specialty,mysticskill,mysticuses FROM accounts WHERE acctid=?', true, [$account])[0];
        try {
            self::assertSame([], self::mysticModuleRows(), 'a fresh install has no such module');
            // MariaDB shows an int's display width ("int(10) unsigned") and MySQL 8 does not ("int unsigned"): the same column.
            self::assertSame(['mysticskill' => 'int unsigned', 'mysticuses' => 'int unsigned'],
                array_map(static fn (string $type): string => (string)preg_replace('/^int\(\d+\)/', 'int', $type),
                    array_column(db_query("SHOW COLUMNS FROM accounts WHERE Field IN ('mysticskill','mysticuses')"), 'Type', 'Field')));
            [$kept, $odd, $none] = [$make('mysticwalker'), $make('mysticodd'), $make('mysticnone')];

            // A game from before: no columns, the module on with each player's preferences. The first holds two plain numbers,
            // the second a word and a number too large for the column, the third has none.
            self::undoMystical();
            self::putMysticModuleBack([$kept => ['3', '2'], $odd => ['lots', '1234567890'], $none => [null, null]]);
            self::forget(['0031-mystical-powers-core', '0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 2 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame(['specialty' => 'MP', 'mysticskill' => '3', 'mysticuses' => '2'], $read($kept));
            self::assertSame(['specialty' => 'MP', 'mysticskill' => '0', 'mysticuses' => '0'], $read($odd));
            self::assertSame(['specialty' => 'MP', 'mysticskill' => '0', 'mysticuses' => '0'], $read($none));
            self::assertSame([], self::mysticModuleRows(), 'the module is uninstalled, with every row it kept');
            self::assertSame([], db_query("SELECT modulename FROM module_userprefs WHERE modulename='specialtymysticpower'"));
            // Run again: current, nothing changes, and the step run again changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());

            // A run that stopped partway (the columns there, one already holding a value, the module not yet removed) finishes on
            // the next run: a value already in a column is not copied over, and a column still at 0 is.
            db_query('UPDATE accounts SET mysticskill=7, mysticuses=0 WHERE acctid=?', true, [$kept]);
            self::putMysticModuleBack([$kept => ['1', '5']]);
            self::forget(['0031-mystical-powers-core', '0032-human-race-core']);
            self::assertSame(['Pending:', self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 2 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame(['specialty' => 'MP', 'mysticskill' => '7', 'mysticuses' => '5'], $read($kept));
            self::assertSame([], self::mysticModuleRows());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            foreach ($accounts as $account) {
                db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$account]);
                db_query('DELETE FROM accounts WHERE acctid=?', true, [$account]);
            }
            foreach (['module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs', 'modules'] as $table) {
                db_query('DELETE FROM ' . db_identifier($table) . " WHERE modulename='specialtymysticpower'");
            }
            self::restoreMystical();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        self::assertSame($fresh, self::withoutLedgerTimes(), 'the same rows and columns as a fresh install');
        // The step reads nothing from shared code.
        $source = (string)file_get_contents($real . '/0031-mystical-powers-core.php');
        foreach (['require', 'include', 'getsetting', 'savesetting'] as $shared) self::assertStringNotContainsString($shared, $source);
    }

    /** The module `racehuman` as a game from before step 0032 holds it: its rows, with the two settings and the village's name given. */
    private static function putHumanModuleBack(array $settings, int $account): void
    {
        db_query('INSERT INTO modules (modulename, formalname, active, filename, version) VALUES (?,?,?,?,?)', true, ['racehuman', 'Race - Human', 1, 'racehuman.php', '1.3']);
        foreach (['racenames', 'raceminedeath', 'newday', 'chooserace', 'setrace', 'villagetext'] as $location) {
            db_query('INSERT INTO module_hooks (modulename, location, `function`, whenactive, priority) VALUES (?,?,?,?,?)', true, ['racehuman', $location, 'racehuman_dohook', '', 50]);
        }
        db_query('INSERT INTO module_event_hooks (event_type, modulename, event_chance) VALUES (?,?,?)', true, ['forest', 'racehuman', '0']);
        foreach ($settings as $setting => $value) {
            db_query('INSERT INTO module_settings (modulename, setting, value) VALUES (?,?,?)', true, ['racehuman', $setting, $value]);
        }
        db_query('INSERT INTO module_objprefs (modulename, objtype, setting, objid, value) VALUES (?,?,?,?,?)', true, ['racehuman', 'mounts', 'unused', 1, '1']);
        db_query('INSERT INTO module_userprefs (modulename, setting, userid, value) VALUES (?,?,?,?)', true, ['racehuman', 'unused', $account, '1']);
    }

    /** What the game holds of the race and its village, for the comparisons of the step 0032 test. */
    private static function humanState(int $account): array
    {
        $rows = [];
        foreach (['modules', 'module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs'] as $table) {
            $count = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_identifier($table) . " WHERE modulename='racehuman'")[0]['n'];
            if ($count > 0) $rows[$table] = $count;
        }
        return [
            'module' => $rows,
            'game' => array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('humanforestbonus','humanminedeathchance')"), 'value', 'setting'),
            'village' => db_query("SELECT value FROM module_settings WHERE modulename='villages' AND setting='villagename'"),
            'row' => db_query("SELECT name,module FROM villages_list WHERE module IN ('racehuman','villages') ORDER BY villageid"),
            'account' => db_query('SELECT race,location FROM accounts WHERE acctid=?', true, [$account]),
        ];
    }

    public function testStep0032MakesHumanPartOfTheGameAndUninstallsTheModule(): void
    {
        // Maintenance task 174 (issue #281): Human is the game's own, so the module `racehuman` goes. A game from before has
        // its two settings in the module tables, its village's name there too and its village's row in the Villages module's
        // list keyed by the module. The step carries the two settings into game settings (a whole number that fits; anything
        // else gives the default), stores the name for the Villages module when it passes the village name rules, hands the
        // village row to the Villages module and uninstalls the module. The players keep their race and where they are.
        // A game that never had the module only holds the two settings, which is what a fresh install holds.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0032-human-race-core')['apply'];
        $account = 0;
        $values = ['login' => 'humanwalker', 'name' => 'Walker humanwalker', 'password' => 'x', 'emailaddress' => 'humanwalker@example.invalid',
            'superuser' => 0, 'loggedin' => 0, 'locked' => 0, 'laston' => '2026-12-20 10:00:00', 'regdate' => '2026-12-01 10:00:00',
            'restorepage' => '', 'allowednavs' => 'a:0:{}', 'badguy' => '', 'companions' => 'a:0:{}', 'specialmisc' => '',
            'bufflist' => 'a:0:{}', 'dragonpoints' => 'a:0:{}', 'prefs' => 'a:0:{}', 'donationconfig' => '', 'uniqueid' => md5('humanwalker'),
            'lastip' => '192.0.2.10', 'emailvalidation' => '', 'banoverride' => 0, 'race' => 'Human', 'location' => 'Tarnholm'];
        $freshState = null;
        $gameFromBefore = static function (array $settings) use (&$account, $values): void {
            db_query('DELETE FROM settings WHERE setting IN (' . "'humanforestbonus','humanminedeathchance'" . ')');
            db_query("DELETE FROM module_settings WHERE modulename='villages' AND setting='villagename'");
            db_query("UPDATE villages_list SET module='racehuman', name='Tarnholm' WHERE module='villages'");
            self::putHumanModuleBack($settings, $account);
        };
        try {
            db_query('INSERT INTO accounts (' . implode(',', array_map('db_identifier', array_keys($values))) . ') VALUES ('
                . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
            $account = (int)db_insert_id();
            $freshState = self::humanState($account);
            self::assertSame(['humanforestbonus' => '2', 'humanminedeathchance' => '90'], $freshState['game'], 'a fresh install stores both settings');
            self::assertSame([['value' => 'Romar']], $freshState['village'], 'and the name for the human village, for the Villages module');
            self::assertSame([['name' => 'Romar', 'module' => 'villages']], $freshState['row'], 'the human village is the Villages module\'s own');
            self::assertSame([], $freshState['module'], 'and there is no such module');

            // A game from before, with the module on and values of its own.
            $gameFromBefore(['bonus' => '3', 'minedeathchance' => '40', 'villagename' => 'Tarnholm']);
            self::forget(['0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::HUMAN, 'Applying:', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 1 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            $state = self::humanState($account);
            self::assertSame(['humanforestbonus' => '3', 'humanminedeathchance' => '40'], $state['game'], 'the values the module held are the game\'s now');
            self::assertSame([['value' => 'Tarnholm']], $state['village'], 'the name too');
            self::assertSame([['name' => 'Tarnholm', 'module' => 'villages']], $state['row'], 'the village row is the Villages module\'s');
            self::assertSame([], $state['module'], 'the module is gone');
            self::assertSame([['race' => 'Human', 'location' => 'Tarnholm']], $state['account'], 'the player keeps the race and the place');
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());

            // Values that are not whole numbers that fit give the defaults, a name the rules refuse gives Romar, a game setting
            // that is already stored stays, and a run that is stopped after the settings finishes on the next one.
            db_query("UPDATE villages_list SET module='racehuman', name='Tarnholm' WHERE module='villages'");
            db_query("DELETE FROM module_settings WHERE modulename='villages' AND setting='villagename'");
            db_query("DELETE FROM settings WHERE setting='humanminedeathchance'");
            self::putHumanModuleBack(['bonus' => 'lots', 'minedeathchance' => '250', 'villagename' => 'Bad<Name>'], $account);
            self::forget(['0032-human-race-core']);
            $step();
            $state = self::humanState($account);
            self::assertSame(['humanforestbonus' => '3', 'humanminedeathchance' => '90'], $state['game'], 'the stored setting stays, and 250 is no chance');
            self::assertSame([['value' => 'Romar']], $state['village'], 'a name the rules refuse gives the default');
            self::assertSame([], $state['module']);
            db_query("UPDATE settings SET value='1' WHERE setting='humanforestbonus'");
            db_query("DELETE FROM settings WHERE setting='humanminedeathchance'");
            self::putHumanModuleBack(['bonus' => 'lots', 'minedeathchance' => ''], $account);
            $step();
            self::assertSame(['humanforestbonus' => '1', 'humanminedeathchance' => '90'], self::humanState($account)['game']);

            // Without the Villages module the step stores no name for it and touches no village.
            db_query("DELETE FROM module_settings WHERE modulename='villages' AND setting='villagename'");
            db_query("UPDATE modules SET modulename='villages-away' WHERE modulename='villages'");
            self::putHumanModuleBack(['villagename' => 'Tarnholm'], $account);
            $step();
            self::assertSame([], self::humanState($account)['village'], 'no Villages module, no name stored for it');
            db_query("UPDATE modules SET modulename='villages' WHERE modulename='villages-away'");
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            db_query("UPDATE modules SET modulename='villages' WHERE modulename='villages-away'");
            if ($account > 0) {
                db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$account]);
                db_query('DELETE FROM accounts WHERE acctid=?', true, [$account]);
            }
            foreach (['module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs', 'modules'] as $table) {
                db_query('DELETE FROM ' . db_identifier($table) . " WHERE modulename='racehuman'");
            }
            db_query("UPDATE villages_list SET module='villages', name='Romar' WHERE module IN ('racehuman','villages')");
            db_query("DELETE FROM module_settings WHERE modulename='villages' AND setting='villagename'");
            db_query('INSERT INTO module_settings (modulename, setting, value) VALUES (?,?,?)', true, ['villages', 'villagename', 'Romar']);
            db_query("DELETE FROM settings WHERE setting IN ('humanforestbonus','humanminedeathchance')");
            db_query('INSERT INTO settings (setting, value) VALUES (?,?)', true, ['humanforestbonus', '2']);
            db_query('INSERT INTO settings (setting, value) VALUES (?,?)', true, ['humanminedeathchance', '90']);
            $GLOBALS['settings'] = null;
            invalidatedatacache('game-settings');
            invalidatedatacache('modulesettings-villages');
        }
        self::assertSame($original, resurrection_database_snapshot());
        self::assertSame($fresh, self::withoutLedgerTimes(), 'the same rows and columns as a fresh install');
        // The step reads nothing from a module's code.
        $source = (string)file_get_contents($real . '/0032-human-race-core.php');
        foreach (['require', 'include', 'racehuman_'] as $shared) self::assertStringNotContainsString($shared, $source);
    }

    public function testStep0015AddsTheForestEventStreak(): void
    {
        // Maintenance task 88 (issue #36): each account counts its forest searches since its last event (accounts.forestdry),
        // and two settings shape how fast the event chance rises. Step 0015 adds the column and the two rows where they are
        // missing, so the upgraded database holds what a fresh install does. A rerun changes nothing, a value an
        // administrator stored stays, and a run stopped partway finishes on the next run.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0015-forest-event-streak')['apply'];
        $columns = static fn (): array => array_column(db_query('SHOW COLUMNS FROM accounts'), 'Field');
        $rows = static fn (): array => array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('foreststreakstart','foreststreakstep') "), 'value', 'setting');
        try {
            self::undoForestStreak();
            $old = resurrection_database_snapshot();
            self::assertNotContains('forestdry', $columns());
            self::assertSame([], $rows());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::FORESTSTREAK, self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0015-forest-event-streak', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 17 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertContains('forestdry', $columns());
            self::assertSame(['foreststreakstart' => '10', 'foreststreakstep' => '3'], $rows());
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Every account starts at 0, as a new account does.
            self::assertSame([], db_query('SELECT acctid FROM accounts WHERE forestdry<>0'));
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // Values an administrator stored (the rise turned off, and its start later) stay, with the count they were
            // given.
            db_query("UPDATE settings SET value='25' WHERE setting='foreststreakstart'");
            db_query("UPDATE settings SET value='0' WHERE setting='foreststreakstep'");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
            self::assertSame(['foreststreakstart' => '25', 'foreststreakstep' => '0'], $rows());
            db_query("UPDATE settings SET value='10' WHERE setting='foreststreakstart'");
            db_query("UPDATE settings SET value='3' WHERE setting='foreststreakstep'");
            // Stopped partway: the column without the rows (the rerun adds only the rows), then the rows without the column
            // (it adds only the column).
            db_query("DELETE FROM settings WHERE setting IN ('foreststreakstart','foreststreakstep')");
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot(), 'the rows, made on the rerun');
            self::undoIronman();
            db_query('ALTER TABLE accounts DROP COLUMN forestdry');
            $step();
            self::restoreIronman();
            self::assertSame($upgraded, resurrection_database_snapshot(), 'the column, made on the rerun');
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreForestStreak();
            db_query("UPDATE settings SET value='10' WHERE setting='foreststreakstart'");
            db_query("UPDATE settings SET value='3' WHERE setting='foreststreakstep'");
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definitions out, reads none from shared code, and changes no existing row; the fresh install
        // stores the same defaults and makes the same column (lib/installer/fresh_install.php).
        $source = (string)file_get_contents($real . '/0015-forest-event-streak.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'UPDATE', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertStringContainsString("ADD COLUMN `forestdry` int unsigned NOT NULL DEFAULT '0'", $source);
        self::assertStringContainsString("['foreststreakstart' => '10', 'foreststreakstep' => '3']", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertSame(1, substr_count($defaults, '"foreststreakstart"=>10,'));
        self::assertSame(1, substr_count($defaults, '"foreststreakstep"=>3,'));
        $schema = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/fresh_install.php');
        self::assertStringContainsString("\$tables['accounts']['forestdry'] = ['name' => 'forestdry', 'type' => 'int unsigned', 'default' => '0'];", $schema);
    }

    /**
     * Undo what upgrade step 0016 adds (Maintenance task 97), as a database from before it: the dragon_chronicle table and
     * 0016's ledger row. Valid only while the table is empty, as the fresh install makes it. A test that calls it puts it
     * back in its finally (restoreDragonChronicle()).
     */
    private static function undoDragonChronicle(): void
    {
        self::assertSame([], db_query('SELECT id FROM dragon_chronicle'), 'Fixture invalid: the dragon_chronicle table is not empty.');
        db_query('DROP TABLE dragon_chronicle');
        self::forget(['0016-dragon-chronicle', '0017-forest-search-odds', '0018-daily-contracts-module', '0019-season-summaries', '0020-villages-module', '0022-race-villages', '0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
    }

    /** The fresh install's dragon_chronicle table, if a test removed it and a failure left it out (each test's finally). */
    private static function restoreDragonChronicle(): void
    {
        (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0016-dragon-chronicle')['apply'])();
    }

    public function testStep0016AddsTheDragonChronicleTable(): void
    {
        // Maintenance task 97 (issue #43): each Dragon kill leaves a row in the dragon_chronicle table. Step 0016 makes
        // the table where it is missing, empty, so the upgraded database holds what a fresh install does: the same
        // columns, defaults and indexes. A rerun changes nothing, and a row a kill stored stays.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0016-dragon-chronicle')['apply'];
        try {
            self::undoDragonChronicle();
            $old = resurrection_database_snapshot();
            self::assertArrayNotHasKey('dragon_chronicle', $old['tables']);
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::CHRONICLE, self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0016-dragon-chronicle', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 16 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame($fresh, self::withoutLedgerTimes());
            $upgraded = resurrection_database_snapshot();
            self::assertArrayHasKey('dragon_chronicle', $upgraded['tables']);
            self::assertSame([], db_query('SELECT id FROM dragon_chronicle'));
            // Run again: current, and nothing changes. The step itself, run again, changes nothing, nor takes a stored row.
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            db_query('INSERT INTO dragon_chronicle (acctid,dk,killed,gameday,days,fights,deaths,hit,gold,partial) VALUES (1,1,1000,5,20,80,2,150,4000,0)');
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreDragonChronicle();
            db_query('DELETE FROM dragon_chronicle');
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definition out, reads none from shared code, and changes no row; the fresh install makes the
        // same table from lib/all_tables.php, with the indexes the chronicle reads by (a character's kills, and the
        // fastest kills).
        $source = (string)file_get_contents($real . '/0016-dragon-chronicle.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'INSERT', 'DELETE', 'REPLACE', 'UPDATE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        foreach (['`id` int(11) unsigned NOT NULL auto_increment,', "`acctid` int(11) unsigned NOT NULL DEFAULT '0',", "`killed` int(11) unsigned NOT NULL DEFAULT '0',",
            "`gameday` int(11) unsigned NOT NULL DEFAULT '0',", "`days` int(11) unsigned NOT NULL DEFAULT '0',", "`fights` int(11) unsigned NOT NULL DEFAULT '0',",
            "`deaths` int(11) unsigned NOT NULL DEFAULT '0',", "`hit` int(11) unsigned NOT NULL DEFAULT '0',", "`gold` int(11) unsigned NOT NULL DEFAULT '0',",
            "`partial` tinyint(4) unsigned NOT NULL DEFAULT '0',", 'PRIMARY KEY (`id`),', 'KEY `account` (`acctid`,`killed`),', 'KEY `days` (`days`,`fights`)'] as $definition) {
            self::assertStringContainsString($definition, $source);
        }
        $tables = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/all_tables.php');
        self::assertStringContainsString("'dragon_chronicle'=>array(", $tables);
        self::assertSame(['id', 'acctid', 'dk', 'killed', 'gameday', 'days', 'fights', 'deaths', 'hit', 'gold', 'partial'], array_column(db_query('SHOW COLUMNS FROM dragon_chronicle'), 'Field'));
        self::assertSame(['PRIMARY', 'account', 'days'], array_values(array_unique(array_column(db_query('SHOW INDEX FROM dragon_chronicle'), 'Key_name'))));
    }

    /** The twelve forest search odds settings (Maintenance task 112) with the values a fresh install stores. */
    private const array FOREST_ODDS = [
        'forestnormalbonus' => '0', 'forestnormalevent' => '0', 'forestnormalgem' => '0',
        'forestslumbonus' => '0', 'forestslumevent' => '0', 'forestslumgem' => '0',
        'forestsuicidebonus' => '25', 'forestsuicideevent' => '0', 'forestsuicidegem' => '0',
        'forestthrillbonus' => '10', 'forestthrillevent' => '0', 'forestthrillgem' => '0',
    ];

    /**
     * Undo what upgrade step 0017 adds (Maintenance task 112), as a database from before it: the twelve forest search
     * odds rows and 0017's ledger row. Valid only while every one holds its default, as the fresh install makes them. A
     * test that calls it puts them back in its finally (restoreForestSearchOdds()).
     */
    private static function undoForestSearchOdds(): void
    {
        $names = "'" . implode("','", array_keys(self::FOREST_ODDS)) . "'";
        self::assertSame(self::FOREST_ODDS,
            array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ($names) "), 'value', 'setting'),
            'Fixture invalid: a forest search odds setting is not its default.');
        db_query("DELETE FROM settings WHERE setting IN ($names)");
        self::forget(['0017-forest-search-odds', '0018-daily-contracts-module', '0019-season-summaries', '0020-villages-module', '0022-race-villages', '0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
        $GLOBALS['settings'] = null;
    }

    /** The fresh install's rows, if a test removed them and a failure left them out (each test's finally). */
    private static function restoreForestSearchOdds(): void
    {
        (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0017-forest-search-odds')['apply'])();
        $GLOBALS['settings'] = null;
    }

    public function testStep0017AddsTheForestSearchOdds(): void
    {
        // Maintenance task 112 (issue #35): each forest search has a gold and experience bonus, a gem chance and an event
        // chance change in Game Settings. Step 0017 adds the twelve rows where they are missing, so the upgraded database
        // holds what a fresh install does. A rerun changes nothing, a value an administrator stored stays, and a run
        // stopped partway finishes on the next run.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0017-forest-search-odds')['apply'];
        $names = "'" . implode("','", array_keys(self::FOREST_ODDS)) . "'";
        $rows = static fn (): array => array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ($names) "), 'value', 'setting');
        try {
            self::undoForestSearchOdds();
            $old = resurrection_database_snapshot();
            self::assertSame([], $rows());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::FORESTODDS, self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0017-forest-search-odds', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 15 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame(self::FOREST_ODDS, $rows());
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // Values an administrator stored stay.
            db_query("UPDATE settings SET value='50' WHERE setting='forestthrillbonus'");
            db_query("UPDATE settings SET value='5' WHERE setting='forestslumgem'");
            db_query("UPDATE settings SET value='-20' WHERE setting='forestsuicideevent'");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
            self::assertSame(['50', '5', '-20'], [$rows()['forestthrillbonus'], $rows()['forestslumgem'], $rows()['forestsuicideevent']]);
            db_query("UPDATE settings SET value='10' WHERE setting='forestthrillbonus'");
            db_query("UPDATE settings SET value='0' WHERE setting='forestslumgem'");
            db_query("UPDATE settings SET value='0' WHERE setting='forestsuicideevent'");
            // Stopped partway: some rows made, the rest added on the rerun, with the stored ones kept.
            db_query("DELETE FROM settings WHERE setting IN ('forestnormalgem','forestthrillbonus','forestsuicidebonus','forestslumevent')");
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot(), 'the missing rows, made on the rerun');
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreForestSearchOdds();
            foreach (self::FOREST_ODDS as $setting => $value) db_query('UPDATE settings SET value=? WHERE setting=?', true, [$value, $setting]);
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definitions out, reads none from shared code, and changes no existing row; the fresh install
        // stores the same twelve defaults (lib/installer/installer_default_settings.php).
        $source = (string)file_get_contents($real . '/0017-forest-search-odds.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'UPDATE', 'DROP', 'ALTER'] as $shared) self::assertStringNotContainsString($shared, $source);
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        foreach (self::FOREST_ODDS as $setting => $value) {
            self::assertStringContainsString("'$setting' => '$value'", $source, $setting);
            self::assertSame(1, substr_count($installer, "\"$setting\"=>$value,"), $setting);
        }
    }

    /** @return array<string, list<array<string, mixed>>> the daily contracts module's rows in each module table */
    private static function contractsModuleRows(): array
    {
        $rows = [];
        foreach (RESURRECTION_INSTALL_MODULE_TABLES as $table) {
            $rows[$table] = db_query('SELECT * FROM ' . db_identifier($table) . ' WHERE modulename=?', true, ['contracts']);
        }
        return $rows;
    }

    /** The module's rows as they were, after a test took them away or the step made them again. */
    private static function restoreContractsModuleRows(array $rows): void
    {
        foreach (RESURRECTION_INSTALL_MODULE_TABLES as $table) {
            db_query('DELETE FROM ' . db_identifier($table) . ' WHERE modulename=?', true, ['contracts']);
            foreach ($rows[$table] as $row) {
                db_query('INSERT INTO ' . db_identifier($table) . ' (' . implode(',', array_map('db_identifier', array_keys($row))) . ') VALUES ('
                    . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
            }
        }
        unset($GLOBALS['module_settings']['contracts']);
        $GLOBALS['settings'] = null;
    }

    public function testStep0018InstallsAndActivatesTheContractsModule(): void
    {
        // Maintenance task 115 (issue #39): the daily contracts are a bundled module that a fresh install installs and the
        // recommended set activates. A game from before has no row for it, and the upgrade command only upgrades installed
        // modules, so step 0018 installs it the way a fresh install does and activates it. A row that is already there is
        // a host's own and stays as it is; a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $saved = self::contractsModuleRows();
        self::assertCount(1, $saved['modules'], 'the fresh install installs the module');
        self::assertSame('1.2', $saved['modules'][0]['version']);
        $hooks = array_column($saved['module_hooks'], 'location');
        sort($hooks);
        self::assertSame(['bankdeposit', 'bountyclaimed', 'faq-entries', 'forestevent', 'forestwin', 'newday', 'pvpwin', 'village'], $hooks);
        $step = StepCatalog::load($real, '0018-daily-contracts-module')['apply'];
        $shape = static fn (): array => [
            db_query('SELECT setting,value FROM module_settings WHERE modulename=? ', true, ['contracts']),
            db_query('SELECT location,`function`,whenactive,priority FROM module_hooks WHERE modulename=? ORDER BY location', true, ['contracts']),
            db_query('SELECT modulename,version,active,category,filename FROM modules WHERE modulename=?', true, ['contracts']),
        ];
        try {
            // A game from before: no row of the module in any table, and the step not in the ledger.
            self::restoreContractsModuleRows(array_fill_keys(RESURRECTION_INSTALL_MODULE_TABLES, []));
            self::forget(['0018-daily-contracts-module', '0019-season-summaries', '0020-villages-module', '0022-race-villages', '0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            self::assertSame([], db_query('SELECT modulename FROM modules WHERE modulename=?', true, ['contracts']));
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame([], db_query('SELECT modulename FROM modules WHERE modulename=?', true, ['contracts']));
            self::assertSame(['Pending:', self::CONTRACTS, self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0018-daily-contracts-module', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 14 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // Installed and active, with the rows a fresh install makes (its settings at their defaults, its hooks).
            $made = $shape();
            self::assertSame([['modulename' => 'contracts', 'version' => '1.2', 'active' => '1', 'category' => 'Village', 'filename' => 'contracts.php']], $made[2]);
            self::assertCount(8, $made[1]);
            self::assertEquals(['bonusgems' => '1', 'goalcount' => '3', 'goldperlevel' => '20', 'expperlevel' => '8', 'use_win' => '1', 'target_win' => '5'],
                array_intersect_key(array_column($made[0], 'value', 'setting'), array_flip(['bonusgems', 'goalcount', 'goldperlevel', 'expperlevel', 'use_win', 'target_win'])));
            self::assertSame(array_column($saved['module_settings'], 'value', 'setting'), array_column($made[0], 'value', 'setting'), 'the same settings as a fresh install');
            self::assertSame(array_map(static fn (array $row): array => array_diff_key($row, ['modulename' => 1]), $saved['module_hooks']),
                array_map(static fn (array $row): array => array_diff_key($row, ['modulename' => 1]), db_query('SELECT * FROM module_hooks WHERE modulename=? ORDER BY location', true, ['contracts'])),
                'the same hooks as a fresh install');
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A row a host already has is kept as it is: deactivated, with a setting changed.
            db_query("UPDATE modules SET active=0 WHERE modulename='contracts'");
            db_query("UPDATE module_settings SET value='4' WHERE modulename='contracts' AND setting='goalcount'");
            $kept = $shape();
            $step();
            self::assertSame($kept, $shape());
            self::assertSame('0', $kept[2][0]['active']);
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreContractsModuleRows($saved);
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step installs only where there is no row, and takes a stopped run's rows away; it makes no table or column.
        $source = (string)file_get_contents($real . '/0018-daily-contracts-module.php');
        foreach (['CREATE', 'ALTER', 'DROP', 'accounts', 'REPLACE'] as $other) self::assertStringNotContainsString($other, $source);
        self::assertStringContainsString("resurrection_install_bundled_module(\$module)", $source);
    }

    public function testStep0019AddsTheSeasonsTable(): void
    {
        // Maintenance task 117 (issue #99): a staff game reset stores a record of the ending season in the seasons table.
        // Step 0019 makes the table where it is missing, empty, so the upgraded database holds what a fresh install does:
        // the same columns, defaults and indexes. A rerun changes nothing, and a stored row stays.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0019-season-summaries')['apply'];
        try {
            self::assertSame([], db_query('SELECT seasonid FROM seasons'), 'Fixture invalid: the seasons table is not empty.');
            db_query('DROP TABLE seasons');
            self::forget(['0019-season-summaries', '0020-villages-module', '0022-race-villages', '0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertArrayNotHasKey('seasons', $old['tables']);
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::SEASONS, self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0019-season-summaries',
                '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 13 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame($fresh, self::withoutLedgerTimes());
            $upgraded = resurrection_database_snapshot();
            self::assertArrayHasKey('seasons', $upgraded['tables']);
            self::assertSame([], db_query('SELECT seasonid FROM seasons'));
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            db_query("INSERT INTO seasons (season,started,ended,kind,keepclans,players,summary) VALUES (1,'2026-01-01 00:00:00','2026-06-01 00:00:00','season',1,3,'{}')");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            $step();
            db_query('DELETE FROM seasons');
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definition out, reads none from shared code, and changes no row.
        $source = (string)file_get_contents($real . '/0019-season-summaries.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'INSERT', 'DELETE', 'REPLACE', 'UPDATE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        foreach (['`seasonid` int(11) unsigned NOT NULL auto_increment,', "`season` int(11) unsigned NOT NULL DEFAULT '0',", '`started` datetime NOT NULL,', '`ended` datetime NOT NULL,',
            "`kind` varchar(10) NOT NULL DEFAULT '',", "`keepclans` tinyint(4) unsigned NOT NULL DEFAULT '0',", "`players` int(11) unsigned NOT NULL DEFAULT '0',",
            "`summary` mediumtext NOT NULL DEFAULT (''),", 'PRIMARY KEY (`seasonid`),', 'KEY `season` (`season`)'] as $definition) {
            self::assertStringContainsString($definition, $source);
        }
        self::assertStringContainsString("'seasons'=>array(", (string)file_get_contents(dirname(__DIR__, 2) . '/lib/all_tables.php'));
        self::assertSame(['seasonid', 'season', 'started', 'ended', 'kind', 'keepclans', 'players', 'summary'], array_column(db_query('SHOW COLUMNS FROM seasons'), 'Field'));
        self::assertSame(['PRIMARY', 'season'], array_values(array_unique(array_column(db_query('SHOW INDEX FROM seasons'), 'Key_name'))));
    }

    public function testStep0020InstallsTheVillagesModuleSwitchedOffAndCarriesOverTheCitiesModule(): void
    {
        // Maintenance task 118 (issue #173): the villages module is bundled and installed, switched off, by a fresh install.
        // A game from before has no row for it, so step 0020 installs it the same way. Where the old Cities module was on, the
        // step carries its settings over, switches Cities off and the villages module on; a row that is already there is a
        // host's own and stays as it is; a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $saved = self::villagesModuleRows();
        self::assertCount(1, $saved['modules'], 'the fresh install installs the module');
        self::assertSame('0', $saved['modules'][0]['active'], 'and leaves it switched off');
        self::assertSame('1.8.0', $saved['modules'][0]['version']);
        self::assertCount(5, $saved['villages_list'], 'with the main village and the four race villages stored (task 122)');
        self::assertSame('1', $saved['villages_list'][0]['capital']);
        $hooks = array_column($saved['module_hooks'], 'location');
        sort($hooks);
        self::assertSame(['blockcommentarea', 'camplocs', 'changesetting', 'charstats', 'corerace-village', 'creatureencounter', 'creatureportrait', 'drinks-check', 'faq-entries', 'master-autochallenge', 'moderate', 'mountfeatures',
            'newday', 'race-chosen', 'scene', 'stablelocs', 'stabletext', 'superuser', 'travel', 'validforestloc', 'validlocation', 'village', 'villages-count-travels', 'villages-register', 'villages-usetravel', 'villagetext'], $hooks);
        $step = StepCatalog::load($real, '0020-villages-module')['apply'];
        $shape = static fn (): array => [
            db_query('SELECT setting,value FROM module_settings WHERE modulename=? ', true, ['villages']),
            db_query('SELECT location,`function`,whenactive,priority FROM module_hooks WHERE modulename=? ORDER BY location', true, ['villages']),
            db_query('SELECT modulename,version,active,category,filename FROM modules WHERE modulename=?', true, ['villages']),
            db_query('SELECT name,capital,active,module FROM villages_list ORDER BY villageid'),
            db_query('SELECT kind,target,visitors FROM villages_block WHERE villageid=(SELECT villageid FROM villages_list WHERE capital=1) ORDER BY kind,target'),
        ];
        try {
            // A game from before, with no Cities module: no row of the module, the step not in the ledger.
            self::restoreVillagesModuleRows(array_fill_keys(RESURRECTION_INSTALL_MODULE_TABLES, []));
            self::forget(['0020-villages-module', '0022-race-villages', '0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            self::assertSame([], db_query('SELECT modulename FROM modules WHERE modulename=?', true, ['villages']));
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame([], db_query('SELECT modulename FROM modules WHERE modulename=?', true, ['villages']));
            self::assertSame(['Pending:', self::VILLAGES, self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0020-villages-module',
                '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 12 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            $made = $shape();
            self::assertSame([['modulename' => 'villages', 'version' => '1.8.0', 'active' => '0', 'category' => 'Village', 'filename' => 'villages.php']], $made[2], 'installed, switched off');
            self::assertSame(array_column($saved['module_settings'], 'value', 'setting'), array_column($made[0], 'value', 'setting'), 'the same settings as a fresh install');
            self::assertSame([['name' => 'Degolburg', 'capital' => '1', 'active' => '1', 'module' => null], ['name' => 'Qexelcrag', 'capital' => '0', 'active' => '1', 'module' => 'racedwarf'],
                ['name' => 'Glorfindal', 'capital' => '0', 'active' => '1', 'module' => 'raceelf'], ['name' => 'Romar', 'capital' => '0', 'active' => '1', 'module' => 'villages'],
                ['name' => 'Glukmoore', 'capital' => '0', 'active' => '1', 'module' => 'racetroll']], $made[3], 'the main village and the four race villages, as a fresh install makes them');
            self::assertSame(['armor.php', 'forest.php', 'train.php', 'weapons.php'], array_column($made[4], 'target'), 'what the main village hides from visitors');
            self::assertSame(array_map(static fn (array $row): array => array_diff_key($row, ['modulename' => 1]), $saved['module_hooks']),
                array_map(static fn (array $row): array => array_diff_key($row, ['modulename' => 1]), db_query('SELECT * FROM module_hooks WHERE modulename=? ORDER BY location', true, ['villages'])),
                'the same hooks as a fresh install');
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A row a host already has is kept as it is: switched on, with a setting changed.
            db_query("UPDATE modules SET active=1 WHERE modulename='villages'");
            db_query("UPDATE module_settings SET value='4' WHERE modulename='villages' AND setting='allowance'");
            $kept = $shape();
            $step();
            self::assertSame($kept, $shape());

            // A game that ran the Cities module: its settings carry over, Cities goes off and the villages module on.
            self::restoreVillagesModuleRows(array_fill_keys(RESURRECTION_INSTALL_MODULE_TABLES, []));
            self::forget(['0020-villages-module', '0022-race-villages', '0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            db_query("INSERT INTO modules (modulename,formalname,moduleauthor,active,filename,installdate,installedby,category,infokeys,version,download,description,filemoddate) VALUES ('cities','Cities','Test',1,'cities.php',?,'Test','Village','|name|','1.0','core_module','',?)", true, [date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
            foreach (['allowance' => '5', 'safechance' => '80', 'dangerchance' => '60', 'coward' => '0', 'newest-Romar' => '12', 'paidcost' => '1', 'travelspecialchance' => 'lots'] as $setting => $value) {
                db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, ['cities', $setting, $value]);
            }
            $report = $this->upgrade($real, true);
            self::assertSame('- applied and recorded step 0020-villages-module', $report[14] ?? null, implode("\n", $report));
            $carried = array_column(db_query('SELECT setting,value FROM module_settings WHERE modulename=?', true, ['villages']), 'value', 'setting');
            self::assertSame('5', $carried['allowance']);
            self::assertSame('0', $carried['coward']);
            self::assertSame('80', $carried['safechance']);
            self::assertSame('80', $carried['dangerchance'], 'the dangerous road is never safer than the safe one');
            self::assertSame('12', $carried['newest-Romar']);
            self::assertSame('7', $carried['travelspecialchance'], 'a value that is not a number is not carried over');
            self::assertArrayNotHasKey('paidcost', $carried);
            self::assertSame([['modulename' => 'cities', 'active' => '0'], ['modulename' => 'villages', 'active' => '1']],
                db_query("SELECT modulename,active FROM modules WHERE modulename IN ('cities','villages') ORDER BY modulename"));
            self::assertSame('60', db_query("SELECT value FROM module_settings WHERE modulename='cities' AND setting='dangerchance'")[0]['value'], 'the old rows are kept as they were');
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreVillagesModuleRows($saved);
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step installs only where there is no row, and takes a stopped run's rows away; it changes no other table.
        $source = (string)file_get_contents($real . '/0020-villages-module.php');
        foreach (['CREATE', 'ALTER', 'DROP', 'accounts', 'REPLACE'] as $other) self::assertStringNotContainsString($other, $source);
        self::assertStringContainsString("resurrection_install_bundled_module(\$module)", $source);
    }

    public function testStep0022StoresTheRaceVillagesInAVillageListMadeBeforeThemAndLeavesWhatStaffSet(): void
    {
        // Maintenance task 122 (issue #183): the Villages module stores the four race villages, each keyed by its race module in a
        // `module` column. A village list made before has neither the column nor the rows: step 0022 adds them, a rerun changes
        // nothing, a row staff edited is kept, and the upgraded list equals what a fresh install makes.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $saved = self::villagesModuleRows();
        $freshColumns = db_query('SHOW COLUMNS FROM villages_list');
        $freshIndexes = array_column(db_query('SHOW INDEX FROM villages_list'), 'Key_name');
        self::assertSame(['villageid', 'name', 'capital', 'active', 'author', 'chat', 'travel', 'sort', 'module', 'settle'], array_column($freshColumns, 'Field'));
        self::assertSame(['PRIMARY', 'name', 'module'], array_values(array_unique($freshIndexes)));
        $step = StepCatalog::load($real, '0022-race-villages')['apply'];
        try {
            // A list as 1.8.0-dev's task 118 made it: no column, no index, no race rows (and no blocks of theirs).
            db_query('DELETE FROM villages_block WHERE villageid IN (SELECT villageid FROM villages_list WHERE module IS NOT NULL)');
            db_query('DELETE FROM villages_list WHERE module IS NOT NULL');
            db_query('ALTER TABLE villages_list DROP INDEX module, DROP COLUMN module');
            self::forget(['0022-race-villages', '0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            self::assertSame('behind', resurrection_database_state());
            $old = resurrection_database_snapshot();
            self::assertSame(['Pending:', self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::RACEVILLAGES, self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0022-race-villages', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 11 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame($freshColumns, db_query('SHOW COLUMNS FROM villages_list'), 'the same columns as a fresh install');
            self::assertSame($freshIndexes, array_column(db_query('SHOW INDEX FROM villages_list'), 'Key_name'), 'the same indexes');
            $made = self::villagesModuleRows();
            $shape = static fn (array $rows): array => array_map(static fn (array $row): array => array_diff_key($row, ['villageid' => 1]), $rows);
            self::assertSame($shape($saved['villages_list']), $shape($made['villages_list']), 'the same village rows as a fresh install');
            $blocks = static fn (array $rows, array $lists): array => array_map(static fn (array $row): array => [(string)$row['name'], array_column(array_filter($lists, static fn (array $b): bool => $b['villageid'] === $row['villageid']), 'target')], $rows);
            self::assertSame($blocks($saved['villages_list'], $saved['villages_block']), $blocks($made['villages_list'], $made['villages_block']), 'and what each hides');
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A race village's row that staff edited is kept as it is.
            $romar = (int)db_query("SELECT villageid FROM villages_list WHERE module='villages'")[0]['villageid'];
            db_query('UPDATE villages_list SET chat=0,sort=3,travel=3 WHERE villageid=?', true, [$romar]);
            db_query('DELETE FROM villages_block WHERE villageid=? AND target=?', true, [$romar, 'inn.php']);
            db_query('INSERT INTO villages_block (villageid,kind,target,visitors) VALUES (?,?,?,0)', true, [$romar, 'nav', 'stables.php']);
            $kept = [db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$romar]), db_query('SELECT * FROM villages_block WHERE villageid=? ORDER BY target', true, [$romar])];
            $step();
            self::assertSame($kept, [db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$romar]), db_query('SELECT * FROM villages_block WHERE villageid=? ORDER BY target', true, [$romar])]);
            // A race module that is not installed has no row made; the Villages module not installed changes nothing at all.
            db_query('DELETE FROM villages_block WHERE villageid IN (SELECT villageid FROM villages_list WHERE module=?)', true, ['raceelf']);
            db_query('DELETE FROM villages_list WHERE module=?', true, ['raceelf']);
            db_query('UPDATE modules SET modulename=? WHERE modulename=?', true, ['raceelf-away', 'raceelf']);
            $step();
            self::assertSame([], db_query('SELECT 1 FROM villages_list WHERE module=?', true, ['raceelf']), 'no race module, no row');
            db_query('UPDATE modules SET modulename=? WHERE modulename=?', true, ['raceelf', 'raceelf-away']);
            self::restoreVillagesModuleRows(array_fill_keys(RESURRECTION_INSTALL_MODULE_TABLES, []));
            $empty = resurrection_database_snapshot();
            $step();
            self::assertSame($empty, resurrection_database_snapshot(), 'without the module the step changes nothing');
        } finally {
            db_query('UPDATE modules SET modulename=? WHERE modulename=?', true, ['raceelf', 'raceelf-away']);
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            $columns = array_column(db_query('SHOW COLUMNS FROM villages_list'), 'Field');
            if (!in_array('module', $columns, true)) {
                db_query('ALTER TABLE villages_list ADD COLUMN module varchar(40) default NULL AFTER sort, ADD UNIQUE KEY module (module)');
            }
            self::restoreVillagesModuleRows($saved);
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step changes no other table: the module's own code adds the column and the index and makes the rows.
        $source = (string)file_get_contents($real . '/0022-race-villages.php');
        foreach (['CREATE', 'DROP', 'accounts', 'REPLACE', 'DELETE', 'UPDATE'] as $other) self::assertStringNotContainsString($other, $source);
        self::assertStringContainsString('villages_upgrade_tables();', $source);
        self::assertStringContainsString('ADD COLUMN module varchar(40) default NULL AFTER sort', (string)file_get_contents(dirname($real) . '/modules/villages/install.php'));
    }

    public function testStep0023AddsTheGameListSettingsAndKeepsWhatAnAdministratorStored(): void
    {
        // Maintenance task 137 (issue #163): the Game List's four settings. A database from before has none: step 0023 adds the
        // rows, so the upgraded database holds what a fresh install does, with the game not listed. A rerun changes nothing, a
        // value an administrator stored stays, and a run stopped partway finishes on the next run.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0023-game-list')['apply'];
        $names = "'" . implode("','", array_keys(self::GAME_LIST)) . "'";
        $rows = static fn (): array => array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ($names) "), 'value', 'setting');
        $texts = db_query("SELECT name,value FROM game_texts WHERE name='game_list_text'");
        try {
            db_query("DELETE FROM settings WHERE setting IN ($names)");
            self::forget(['0023-game-list', '0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertSame([], $rows());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::GAMELIST, self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0023-game-list', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 10 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            $made = $rows();
            ksort($made);
            $expected = self::GAME_LIST;
            ksort($expected);
            self::assertSame($expected, $made);
            self::assertSame($fresh, self::withoutLedgerTimes(), 'the same rows as a fresh install');
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // Choices an administrator stored stay.
            db_query("UPDATE settings SET value='1' WHERE setting='game_list_enabled'");
            db_query("UPDATE settings SET value='0' WHERE setting='game_list_players'");
            db_query("UPDATE settings SET value='https://list.example.net' WHERE setting='game_list_address'");
            db_query("UPDATE settings SET value='1798000000' WHERE setting='game_list_changed'");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
            // Stopped partway: some rows made, the rest added on the rerun, with the stored ones kept.
            db_query("DELETE FROM settings WHERE setting IN ('game_list_players','game_list_changed')");
            $step();
            self::assertSame(['1', '1', 'https://list.example.net', '0'], [$rows()['game_list_enabled'], $rows()['game_list_players'], $rows()['game_list_address'], $rows()['game_list_changed']]);
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            db_query("DELETE FROM settings WHERE setting IN ($names)");
            foreach (self::GAME_LIST as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        self::assertSame($texts, db_query("SELECT name,value FROM game_texts WHERE name='game_list_text'"), 'the step makes no description row');
        // The step writes its definitions out, reads none from shared code, and changes no existing row; the fresh install
        // stores the same four defaults (lib/installer/installer_default_settings.php).
        $source = (string)file_get_contents($real . '/0023-game-list.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'UPDATE', 'DROP', 'ALTER'] as $shared) self::assertStringNotContainsString($shared, $source);
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        foreach (self::GAME_LIST as $setting => $value) {
            self::assertStringContainsString("'$setting' => '$value'", $source, $setting);
            self::assertSame(1, preg_match('/"' . $setting . '"=>"?' . preg_quote($value, '/') . '"?,/', $installer), $setting);
        }
    }

    public function testStep0024AddsTheMaintenanceSwitchAndKeepsWhatStaffStored(): void
    {
        // Maintenance task 148 (issue #230): the maintenance switch's one setting. A database from before has none: step 0024
        // adds it, open, so the upgraded database holds what a fresh install does, with the game open. A rerun changes nothing, a
        // value staff stored stays (a game closed for maintenance stays closed), and a run stopped partway finishes on the next run.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0024-maintenance-switch')['apply'];
        $rows = static fn (): array => array_column(db_query("SELECT setting,value FROM settings WHERE setting='maintenance_closed'"), 'value', 'setting');
        $texts = db_query("SELECT name,value FROM game_texts WHERE name='maintenance_text'");
        try {
            db_query("DELETE FROM settings WHERE setting='maintenance_closed'");
            self::forget(['0024-maintenance-switch', '0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertSame([], $rows());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::MAINTENANCE, self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0024-maintenance-switch', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 9 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame(self::MAINTENANCE_SWITCH, $rows(), 'the game stays open');
            self::assertSame($fresh, self::withoutLedgerTimes(), 'the same rows as a fresh install');
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A game staff closed stays closed.
            db_query("UPDATE settings SET value='1' WHERE setting='maintenance_closed'");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            db_query("DELETE FROM settings WHERE setting='maintenance_closed'");
            foreach (self::MAINTENANCE_SWITCH as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        self::assertSame($texts, db_query("SELECT name,value FROM game_texts WHERE name='maintenance_text'"), 'the step makes no message row');
        // The step writes its definition out, reads none from shared code, and changes no existing row; the fresh install
        // stores the same default (lib/installer/installer_default_settings.php).
        $source = (string)file_get_contents($real . '/0024-maintenance-switch.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'UPDATE', 'DROP', 'ALTER'] as $shared) self::assertStringNotContainsString($shared, $source);
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        foreach (self::MAINTENANCE_SWITCH as $setting => $value) {
            self::assertStringContainsString("'$setting' => '$value'", $source, $setting);
            self::assertSame(1, preg_match('/"' . $setting . '"=>"?' . preg_quote($value, '/') . '"?,/', $installer), $setting);
        }
    }

    public function testStep0025AddsIronmanMode(): void
    {
        // Maintenance task 151 (issue #41): Ironman mode's three account columns, its table of ended runs and its two settings.
        // A database from before has none: step 0025 adds them, with the mode off, so the upgraded database holds what a fresh
        // install does. A rerun changes nothing, a value an administrator stored stays, and a run stopped partway finishes.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0025-ironman-mode')['apply'];
        $settings = static fn (): array => array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('ironmanmode','ironmanreturndays')"), 'value', 'setting');
        $columns = static fn (): array => array_column(db_query("SHOW COLUMNS FROM accounts WHERE Field IN ('ironman','ironmandead','ironmandays')"), 'Field');
        $undo = static function (): void {
            self::undoInnBard();
            db_query('ALTER TABLE accounts DROP COLUMN ironman, DROP COLUMN ironmandead, DROP COLUMN ironmandays');
            db_query('DROP TABLE ironman_runs');
            db_query("DELETE FROM settings WHERE setting IN ('ironmanmode','ironmanreturndays')");
        };
        try {
            $undo();
            self::forget(['0025-ironman-mode', '0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertSame([], $settings());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::IRONMAN, self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0025-ironman-mode', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 8 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame(self::IRONMAN_SETTINGS, $settings(), 'the mode is off');
            self::assertSame(['ironman', 'ironmandead', 'ironmandays'], $columns());
            self::assertSame($fresh, self::withoutLedgerTimes(), 'the same columns, table and rows as a fresh install');
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A mode and a number an administrator stored stay.
            db_query("UPDATE settings SET value='2' WHERE setting='ironmanmode'");
            db_query("UPDATE settings SET value='0' WHERE setting='ironmanreturndays'");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
            // A run stopped after the columns, before the table and the settings, finishes on the next run.
            db_query('DROP TABLE ironman_runs');
            db_query("DELETE FROM settings WHERE setting IN ('ironmanmode','ironmanreturndays')");
            $step();
            self::assertSame(self::IRONMAN_SETTINGS, $settings());
            self::assertSame([], db_query("SELECT * FROM ironman_runs"));
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            db_query("DELETE FROM settings WHERE setting IN ('ironmanmode','ironmanreturndays')");
            if ($columns() === [] || db_query("SHOW TABLES LIKE 'ironman_runs'") === []) $step();
            db_query("DELETE FROM settings WHERE setting IN ('ironmanmode','ironmanreturndays')");
            foreach (self::IRONMAN_SETTINGS as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definition out, reads none from shared code, and changes no existing row; the fresh install
        // stores the same defaults.
        $source = (string)file_get_contents($real . '/0025-ironman-mode.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'UPDATE', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        foreach (self::IRONMAN_SETTINGS as $setting => $value) {
            self::assertStringContainsString("'$setting' => '$value'", $source, $setting);
            self::assertSame(1, preg_match('/"' . $setting . '"=>"?' . preg_quote($value, '/') . '"?,/', $installer), $setting);
        }
    }

    public function testStep0026AddsThePvpTargetListSettingAndKeepsWhatStaffStored(): void
    {
        // Maintenance task 155 (issue #38): the PvP target list's one setting, the gold below which it leaves a player out. A
        // database from before has none: step 0026 adds it at 25, so the upgraded database holds what a fresh install does. A
        // rerun changes nothing, a value staff stored stays (0 for nobody left out), and a run stopped partway finishes.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0026-pvp-target-list')['apply'];
        $rows = static fn (): array => array_column(db_query("SELECT setting,value FROM settings WHERE setting='pvpminpurse'"), 'value', 'setting');
        try {
            db_query("DELETE FROM settings WHERE setting='pvpminpurse'");
            self::forget(['0026-pvp-target-list', '0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertSame([], $rows());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::PURSE, self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0026-pvp-target-list', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 7 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame(self::PURSE_SETTINGS, $rows(), 'the list leaves out the lightest purses by default');
            self::assertSame($fresh, self::withoutLedgerTimes(), 'the same row as a fresh install');
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A value staff stored stays, 0 included.
            db_query("UPDATE settings SET value='0' WHERE setting='pvpminpurse'");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            db_query("DELETE FROM settings WHERE setting='pvpminpurse'");
            foreach (self::PURSE_SETTINGS as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definition out, reads none from shared code, and changes no existing row; the fresh install
        // stores the same default (lib/installer/installer_default_settings.php).
        $source = (string)file_get_contents($real . '/0026-pvp-target-list.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'UPDATE', 'DROP', 'ALTER'] as $shared) self::assertStringNotContainsString($shared, $source);
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        foreach (self::PURSE_SETTINGS as $setting => $value) {
            self::assertStringContainsString("'$setting' => '$value'", $source, $setting);
            self::assertSame(1, preg_match('/"' . $setting . '"=>"?' . preg_quote($value, '/') . '"?,/', $installer), $setting);
        }
    }


    public function testStep0027AddsTheRealmRuleSettingsAndKeepsWhatStaffStored(): void
    {
        // Maintenance task 156 (issue #42): the two realm rules, nointerest (off) and resurrectionfavor (100). A database from
        // before has neither: step 0027 adds both, so the upgraded database holds what a fresh install does. A rerun changes
        // nothing, a value staff stored stays (interest off, a price of 250), and a run stopped partway finishes.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0027-realm-rule-switches')['apply'];
        $rows = static fn (): array => array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('nointerest','resurrectionfavor') ORDER BY setting"), 'value', 'setting');
        try {
            db_query("DELETE FROM settings WHERE setting IN ('nointerest','resurrectionfavor')");
            self::forget(['0027-realm-rule-switches', '0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertSame([], $rows());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::RULES, self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0027-realm-rule-switches', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 6 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame(self::RULES_SETTINGS, $rows(), 'interest stays on and a resurrection costs 100 by default');
            self::assertSame($fresh, self::withoutLedgerTimes(), 'the same row as a fresh install');
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A value staff stored stays.
            db_query("UPDATE settings SET value='0' WHERE setting IN ('nointerest','resurrectionfavor')");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            db_query("DELETE FROM settings WHERE setting IN ('nointerest','resurrectionfavor')");
            foreach (self::RULES_SETTINGS as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definition out, reads none from shared code, and changes no existing row; the fresh install
        // stores the same default (lib/installer/installer_default_settings.php).
        $source = (string)file_get_contents($real . '/0027-realm-rule-switches.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'UPDATE', 'DROP', 'ALTER'] as $shared) self::assertStringNotContainsString($shared, $source);
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        foreach (self::RULES_SETTINGS as $setting => $value) {
            self::assertStringContainsString("'$setting' => '$value'", $source, $setting);
            self::assertSame(1, preg_match('/"' . $setting . '"=>"?' . preg_quote($value, '/') . '"?,/', $installer), $setting);
        }
    }

    public function testStep0028AddsTheModuleDownloadSettingAndKeepsWhatStaffStored(): void
    {
        // Maintenance task 161 (issue #21): the Modules page's download switch, module_download, off. A database from before
        // has no row: step 0028 adds it, so the upgraded database holds what a fresh install does. A rerun changes nothing,
        // a value staff stored (on) stays, and a run stopped partway finishes.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0028-module-download')['apply'];
        $rows = static fn (): array => array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('module_download') ORDER BY setting"), 'value', 'setting');
        try {
            db_query("DELETE FROM settings WHERE setting IN ('module_download')");
            self::forget(['0028-module-download', '0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertSame([], $rows());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::DOWNLOAD, self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0028-module-download', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 5 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame(self::DOWNLOAD_SETTINGS, $rows(), 'module downloads stay off by default');
            self::assertSame($fresh, self::withoutLedgerTimes(), 'the same row as a fresh install');
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A value staff stored stays.
            db_query("UPDATE settings SET value='1' WHERE setting='module_download'");
            $kept = resurrection_database_snapshot();
            $step();
            self::assertSame($kept, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            db_query("DELETE FROM settings WHERE setting IN ('module_download')");
            foreach (self::DOWNLOAD_SETTINGS as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definition out, reads none from shared code, and changes no existing row; the fresh install
        // stores the same default (lib/installer/installer_default_settings.php).
        $source = (string)file_get_contents($real . '/0028-module-download.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'UPDATE', 'DROP', 'ALTER'] as $shared) self::assertStringNotContainsString($shared, $source);
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        foreach (self::DOWNLOAD_SETTINGS as $setting => $value) {
            self::assertStringContainsString("'$setting' => '$value'", $source, $setting);
            self::assertSame(1, preg_match('/"' . $setting . '"=>"?' . preg_quote($value, '/') . '"?,/', $installer), $setting);
        }
    }

    public function testStep0029ForgetsTheStoredAddressesOfTheStaffPagesThatMovedAndNothingElse(): void
    {
        // Maintenance task 164 (issue #102): the 23 staff pages moved into staff/, so an address stored before is not a page
        // any more. The step empties a saved return page that names a moved page (any account) and the kept last page of every
        // account. The allowed links of every account stay, staff accounts' too, because their keys did not change with the
        // move. A page that did not move and every other column stay, nobody is signed out, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0029-staff-folder')['apply'];
        $links = serialize(['user.php?op=edit' => true, 'village.php' => true]);
        $made = [];
        $account = static function (string $login, int $superuser, string $restore) use (&$made, $links): int {
            $values = ['login' => $login, 'name' => 'Walker ' . $login, 'password' => 'x', 'emailaddress' => $login . '@example.invalid',
                'superuser' => $superuser, 'loggedin' => 1, 'locked' => 0, 'laston' => '2026-12-20 10:00:00', 'regdate' => '2026-12-01 10:00:00',
                'restorepage' => $restore, 'allowednavs' => $links, 'badguy' => '', 'companions' => 'a:0:{}', 'specialmisc' => '',
                'bufflist' => 'a:0:{}', 'dragonpoints' => 'a:0:{}', 'prefs' => 'a:0:{}', 'donationconfig' => '', 'uniqueid' => md5($login),
                'lastip' => '192.0.2.10', 'emailvalidation' => '', 'banoverride' => 0];
            db_query('INSERT INTO accounts (' . implode(',', array_map('db_identifier', array_keys($values))) . ') VALUES ('
                . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
            $id = (int)db_insert_id();
            db_query('INSERT INTO accounts_output (acctid,output) VALUES (?,?) ON DUPLICATE KEY UPDATE output=VALUES(output)', true, [$id, '<p>last page of ' . $login . '</p>']);
            return $made[$login] = $id;
        };
        $row = static fn (string $login): array => db_query('SELECT restorepage,allowednavs,loggedin,laston,uniqueid,superuser FROM accounts WHERE login=?', true, [$login])[0];
        $output = static function (string $login) use (&$made): string {
            return (string)db_query('SELECT output FROM accounts_output WHERE acctid=?', true, [$made[$login]])[0]['output'];
        };
        try {
            $account('stepstaff', 2, 'user.php?op=edit');
            $account('stepstaffkeeps', 1, 'village.php');
            $account('stepplayerkeeps', 0, 'hof.php');
            $account('stepplayermoved', 0, 'moderate.php');
            $account('stepplayerquery', 0, 'mounts.php?op=edit&id=3#top');
            $account('stepplayersimilar', 0, 'users.php?op=edit');
            $before = [];
            foreach (array_keys($made) as $login) $before[$login] = $row($login);
            self::forget(['0029-staff-folder', '0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::STAFFFOLDER, self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0029-staff-folder', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 4 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // A saved return page that names a moved page is emptied, in a staff account and in a player's alike.
            self::assertSame('', $row('stepstaff')['restorepage']);
            self::assertSame('', $row('stepplayermoved')['restorepage']);
            self::assertSame('', $row('stepplayerquery')['restorepage']);
            // A page that stayed where it was, and a name that only looks like a moved page, are kept.
            self::assertSame('village.php', $row('stepstaffkeeps')['restorepage']);
            self::assertSame('hof.php', $row('stepplayerkeeps')['restorepage']);
            self::assertSame('users.php?op=edit', $row('stepplayersimilar')['restorepage']);
            // Nobody's allowed links are touched, staff accounts' included: they are stored under the page keys (the bare file
            // names), which the move did not change, so they still work. The step used to empty the staff accounts' links, and
            // the upgraded database then differed from a fresh install's in the admin account's link list.
            foreach (array_keys($made) as $login) self::assertSame($links, $row($login)['allowednavs'], $login);
            // The kept last page is emptied for every account.
            foreach (array_keys($made) as $login) self::assertSame('', $output($login), $login);
            self::assertSame([], db_query("SELECT acctid FROM accounts_output WHERE output<>''"));
            // Nobody is signed out and no other column changed.
            foreach (array_keys($made) as $login) {
                $after = $row($login);
                foreach (['loggedin', 'laston', 'uniqueid', 'superuser'] as $column) self::assertSame($before[$login][$column], $after[$column], $login . ' ' . $column);
            }
            self::assertSame(['stepplayerkeeps', 'stepplayermoved', 'stepplayerquery', 'stepplayersimilar', 'stepstaff', 'stepstaffkeeps'],
                array_column(db_query("SELECT login FROM accounts WHERE login LIKE 'step%' AND loggedin=1 ORDER BY login"), 'login'));
            // Run again: current, and nothing changes. The step itself, run again, changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
        } finally {
            foreach ($times as $stored) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$stored['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$stored['step'], $stored['applied']]);
            }
            foreach ($made as $id) {
                db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$id]);
                db_query('DELETE FROM accounts WHERE acctid=?', true, [$id]);
            }
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        self::assertSame($fresh, self::withoutLedgerTimes(), 'a fresh install stores nothing of this, so the same rows');
        // The step writes its list of pages out, reads none from shared code, and changes no table but the two it names.
        $source = (string)file_get_contents($real . '/0029-staff-folder.php');
        foreach (['resurrection_', 'RESURRECTION_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'DROP', 'ALTER', 'INSERT', 'PageAddress::'] as $shared) self::assertStringNotContainsString($shared, $source);
    }

    /** @return array<string, list<array<string, mixed>>> the villages module's rows in each module table and in its own four tables */
    /** The bard's nine game settings with the defaults a fresh install stores, and the module setting each one was. */
    private const array BARD_SETTINGS = ['bardvisits' => ['1', 'visits'], 'bardhpgain' => ['20', 'hpgain'], 'bardburphploss' => ['10', 'bhploss'],
        'bardstringhploss' => ['20', 'shploss'], 'bardmingold' => ['10', 'mingold'], 'bardmaxgold' => ['50', 'maxgold'],
        'bardgoldloss' => ['5', 'goldloss'], 'bardmingems' => ['1', 'mingems'], 'bardmaxgems' => ['1', 'maxgems']];

    /** Every row the two modules kept, in the six module tables, as module name => count. */
    private static function innModuleRows(): array
    {
        $rows = [];
        foreach (['modules', 'module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs'] as $table) {
            foreach (db_query('SELECT modulename, COUNT(*) AS n FROM ' . db_identifier($table) . " WHERE modulename IN ('sethsong','lovers') GROUP BY modulename ORDER BY modulename") as $row) {
                $rows[$table][$row['modulename']] = (int)$row['n'];
            }
        }
        return $rows;
    }

    /** The two modules as a game from before step 0030 holds them, with the module settings and the account's two preferences. */
    private static function putInnModulesBack(int $account, array $settings): void
    {
        foreach (['sethsong' => ['Seth the Bard\'s Songs', 'inn'], 'lovers' => ['Violet and Seth Lovers', 'inn']] as $name => [$formal, $location]) {
            db_query('INSERT INTO modules (modulename, formalname, active, filename, version) VALUES (?,?,?,?,?)', true, [$name, $formal, 1, $name . '.php', '1.0']);
            db_query('INSERT INTO module_hooks (modulename, location, `function`, whenactive, priority) VALUES (?,?,?,?,?)', true, [$name, $location, $name . '_dohook', '', 50]);
            db_query('INSERT INTO module_hooks (modulename, location, `function`, whenactive, priority) VALUES (?,?,?,?,?)', true, [$name, 'newday', $name . '_dohook', '', 50]);
            db_query('INSERT INTO module_event_hooks (event_type, modulename, event_chance) VALUES (?,?,?)', true, ['inn', $name, '0']);
            db_query('INSERT INTO module_objprefs (modulename, objtype, setting, objid, value) VALUES (?,?,?,?,?)', true, [$name, 'mounts', 'unused', 1, '1']);
        }
        foreach ($settings as $setting => $value) db_query('INSERT INTO module_settings (modulename, setting, value) VALUES (?,?,?)', true, ['sethsong', $setting, $value]);
        db_query('INSERT INTO module_settings (modulename, setting, value) VALUES (?,?,?)', true, ['lovers', 'unused', 'x']);
        db_query('INSERT INTO module_userprefs (modulename, setting, userid, value) VALUES (?,?,?,?)', true, ['sethsong', 'been', $account, '2']);
        db_query('INSERT INTO module_userprefs (modulename, setting, userid, value) VALUES (?,?,?,?)', true, ['lovers', 'seenlover', $account, '1']);
    }

    public function testStep0030MovesTheBardAndTheLoversIntoTheInnAndUninstallsTheModules(): void
    {
        // Maintenance task 168 (issue #281): Seth's songs and the lovers are the inn's own, so the modules `sethsong` and
        // `lovers` go. A game from before has their nine module settings, their two preferences and their rows in the module
        // tables: the step carries the settings and the preferences into the game settings and the accounts' columns
        // seenbard and seenlover, and uninstalls both. A game that never had them gets the defaults a fresh install stores.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0030-inn-bard-and-lovers')['apply'];
        $names = array_keys(self::BARD_SETTINGS);
        $marks = implode(',', array_fill(0, count($names), '?'));
        $stored = static fn (): array => array_column(db_query('SELECT setting,value FROM settings WHERE setting IN (' . $marks . ') ORDER BY setting', true, $names), 'value', 'setting');
        $defaults = array_map(static fn (array $pair): string => $pair[0], self::BARD_SETTINGS);
        ksort($defaults);
        $account = 0;
        // What a module setting held, per setting: a whole number to carry, then each kind the step must not carry.
        $held = ['visits' => '3', 'hpgain' => '15', 'bhploss' => '0', 'shploss' => '-4', 'mingold' => '12', 'maxgold' => '99',
            'goldloss' => 'lots', 'mingems' => '', 'maxgems' => '2'];
        $carried = ['bardvisits' => '3', 'bardhpgain' => '15', 'bardburphploss' => '0', 'bardstringhploss' => '20', 'bardmingold' => '12',
            'bardmaxgold' => '99', 'bardgoldloss' => '5', 'bardmingems' => '1', 'bardmaxgems' => '2'];
        ksort($carried);
        try {
            self::assertSame($defaults, $stored(), 'a fresh install stores the defaults');
            self::assertSame([], self::innModuleRows(), 'a fresh install has neither module');
            $values = ['login' => 'innwalker', 'name' => 'Walker innwalker', 'password' => 'x', 'emailaddress' => 'innwalker@example.invalid',
                'superuser' => 0, 'loggedin' => 0, 'locked' => 0, 'laston' => '2026-12-20 10:00:00', 'regdate' => '2026-12-01 10:00:00',
                'restorepage' => '', 'allowednavs' => 'a:0:{}', 'badguy' => '', 'companions' => 'a:0:{}', 'specialmisc' => '',
                'bufflist' => 'a:0:{}', 'dragonpoints' => 'a:0:{}', 'prefs' => 'a:0:{}', 'donationconfig' => '', 'uniqueid' => md5('innwalker'),
                'lastip' => '192.0.2.10', 'emailvalidation' => '', 'banoverride' => 0];
            db_query('INSERT INTO accounts (' . implode(',', array_map('db_identifier', array_keys($values))) . ') VALUES ('
                . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
            $account = (int)db_insert_id();

            // A game from before: no settings, no columns, both modules with a value held in every module setting, and the
            // account heard two songs and saw its lover today.
            db_query('DELETE FROM settings WHERE setting IN (' . $marks . ')', true, $names);
            self::undoInnBard();
            self::putInnModulesBack($account, $held);
            self::forget(['0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            $old = resurrection_database_snapshot();
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::INNBARD, self::MYSTIC, self::HUMAN, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 3 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));

            // The values the modules held are the game's now: a whole number carried, anything else the default.
            self::assertSame($carried, $stored());
            self::assertSame(['seenbard' => '2', 'seenlover' => '1'], db_query('SELECT seenbard,seenlover FROM accounts WHERE acctid=?', true, [$account])[0]);
            self::assertSame([], self::innModuleRows(), 'both modules are uninstalled, with every row they kept');
            self::assertSame([], db_query("SELECT modulename FROM module_userprefs WHERE modulename IN ('sethsong','lovers')"));
            $upgraded = resurrection_database_snapshot();
            // Run again: current, nothing changes, and the step run again changes nothing either.
            self::assertSame(['The database is current: 31 of 31 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());

            // A game setting a host already stored is kept, and a preference over a column that already holds a value is not
            // copied over it: the step stopped partway (columns and one setting there, modules not yet removed) and is run again.
            db_query('UPDATE settings SET value=? WHERE setting=?', true, ['6', 'bardvisits']);
            db_query('UPDATE accounts SET seenbard=5 WHERE acctid=?', true, [$account]);
            self::putInnModulesBack($account, $held);
            self::forget(['0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 3 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            $kept = ['bardvisits' => '6'] + $carried;
            ksort($kept);
            self::assertSame($kept, $stored());
            self::assertSame(['seenbard' => '5', 'seenlover' => '1'], db_query('SELECT seenbard,seenlover FROM accounts WHERE acctid=?', true, [$account])[0]);
            self::assertSame([], self::innModuleRows());

            // A game that never had the modules: the defaults, the two columns at 0, and what a fresh install holds.
            db_query('DELETE FROM accounts WHERE acctid=?', true, [$account]);
            $account = 0;
            db_query('DELETE FROM settings WHERE setting IN (' . $marks . ')', true, $names);
            self::undoInnBard();
            self::forget(['0030-inn-bard-and-lovers', '0031-mystical-powers-core', '0032-human-race-core']);
            self::assertSame(['Pending:', self::INNBARD, self::MYSTIC, self::HUMAN, 'Applying:', '- applied and recorded step 0030-inn-bard-and-lovers', '- applied and recorded step 0031-mystical-powers-core', '- applied and recorded step 0032-human-race-core',
                'Upgrade complete: applied 3 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame($defaults, $stored());
            self::assertSame($fresh, self::withoutLedgerTimes(), 'the same rows and columns as a fresh install');
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            if ($account > 0) {
                db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$account]);
                db_query('DELETE FROM accounts WHERE acctid=?', true, [$account]);
            }
            foreach (['sethsong', 'lovers'] as $module) {
                foreach (['module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs', 'modules'] as $table) {
                    db_query('DELETE FROM ' . db_identifier($table) . ' WHERE modulename=?', true, [$module]);
                }
            }
            db_query('DELETE FROM settings WHERE setting IN (' . $marks . ')', true, $names);
            foreach ($defaults as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
            self::restoreInnBard();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its list of settings out and reads none from shared code, and the fresh install and the settings page
        // hold the same nine defaults.
        $source = (string)file_get_contents($real . '/0030-inn-bard-and-lovers.php');
        foreach (['require', 'include', 'getsetting', 'savesetting'] as $shared) self::assertStringNotContainsString($shared, $source);
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        foreach (self::BARD_SETTINGS as $setting => [$value, $module]) {
            self::assertStringContainsString("'$module' => ['$setting', $value]", $source, $setting);
            self::assertSame(1, preg_match('/"' . $setting . '"=>"?' . preg_quote($value, '/') . '"?,/', $installer), $setting);
        }
    }

    private static function villagesModuleRows(): array
    {
        $rows = [];
        foreach (RESURRECTION_INSTALL_MODULE_TABLES as $table) {
            $rows[$table] = db_query('SELECT * FROM ' . db_identifier($table) . ' WHERE modulename=?', true, ['villages']);
        }
        foreach (['villages_list', 'villages_text', 'villages_block', 'villages_route'] as $table) {
            $rows[$table] = db_query('SELECT * FROM ' . db_identifier($table));
        }
        return $rows;
    }

    /** The module's rows as they were, after a test took them away or the step made them again; the Cities module's rows go. */
    private static function restoreVillagesModuleRows(array $rows): void
    {
        foreach (RESURRECTION_INSTALL_MODULE_TABLES as $table) {
            foreach (['villages', 'cities'] as $module) db_query('DELETE FROM ' . db_identifier($table) . ' WHERE modulename=?', true, [$module]);
        }
        foreach (['villages_list', 'villages_text', 'villages_block', 'villages_route'] as $table) db_query('DELETE FROM ' . db_identifier($table));
        foreach ($rows as $table => $list) {
            foreach ($list as $row) {
                db_query('INSERT INTO ' . db_identifier($table) . ' (' . implode(',', array_map('db_identifier', array_keys($row))) . ') VALUES ('
                    . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
            }
        }
        unset($GLOBALS['module_settings']['villages'], $GLOBALS['module_settings']['cities']);
        $GLOBALS['settings'] = null;
    }
}
