<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;

/**
 * The staff game reset (Maintenance task 117, issue #99): lib/game_reset.php. Each run is its own process that loads
 * lib/common.php as cron.php does and calls resurrection_game_reset_run() (the game's bootstrap is global code), on the
 * installed database FreshInstallTest leaves; the whole database is saved before each test and put back exactly after.
 *
 * Covered: both kinds, the Keep clans option both ways, every account column that is not kept equal to a new account's,
 * what goes and what stays in each table, the season record, the module hook and the module preferences a module keeps,
 * a failure that rolls everything back (a trigger refuses the last row), the locks, and the closed sign.
 */
final class GameResetTest extends TestCase
{
    private static ?string $config = null;
    private static ?string $script = null;
    private const HASH = '$2y$10$abcdefghijklmnopqrstuuAbCdEfGhIjKlMnOpQrStUvWxYz01234';

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'installer/fresh_install', 'upgrade', 'maintenance', 'game_reset_lock'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
        require_once __DIR__ . '/../support/database_snapshot.php';
        require_once __DIR__ . '/../support/database_save.php';
    }

    public static function tearDownAfterClass(): void
    {
        foreach ([self::$config, self::$script] as $file) { if ($file !== null && file_exists($file)) { unlink($file); } }
        self::$config = self::$script = null;
    }

    private function connect(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        self::assertSame('current', resurrection_database_state());
        require_once 'lib/game_reset.php';
        if (self::$config === null) {
            self::$config = (string)tempnam(sys_get_temp_dir(), 'resurrection-reset-config-');
            file_put_contents(self::$config, LegacyConfig::render(['DB_HOST' => $host, 'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'),
                'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'), 'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '',
                'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '']));
            chmod(self::$config, 0600);
            self::$script = (string)tempnam(sys_get_temp_dir(), 'resurrection-reset-run-');
            file_put_contents(self::$script, "<?php\ndefine('RESURRECTION_ENTRY', true);\nchdir(" . var_export(dirname(__DIR__, 2), true) . ");\n"
                . "\$_SERVER += ['SCRIPT_NAME' => 'cron.php', 'REQUEST_URI' => 'cron.php', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '', 'REQUEST_METHOD' => ''];\n"
                . "define('ALLOW_ANONYMOUS', true);\nob_start();\n"
                . "try {\n    require 'lib/common.php';\n    require_once 'lib/game_reset.php';\n"
                . "    \$result = resurrection_game_reset_run(\$argv[1], \$argv[2] === '1', (int)\$argv[3]);\n    while (ob_get_level()) ob_end_clean();\n    echo json_encode(\$result);\n"
                . "} catch (Throwable \$error) {\n    while (ob_get_level()) ob_end_clean();\n    echo json_encode(['error' => get_class(\$error), 'message' => \$error->getMessage()]);\n}\n");
        }
    }

    /** @return array<string, mixed> the reset's result, or the class and message of what it threw */
    private static function reset(string $kind, bool $keepclans, int $by): array
    {
        $environment = getenv();
        $environment['LOGD_DBCONNECT'] = (string)self::$config;
        $process = proc_open([PHP_BINARY, (string)self::$script, $kind, $keepclans ? '1' : '0', (string)$by], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $environment);
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
        self::assertSame(0, proc_close($process), (string)$err);
        self::assertStringNotContainsString((string)getenv('RESURRECTION_TEST_DB_PASSWORD'), $out . $err);
        $GLOBALS['settings'] = null;
        return json_decode((string)$out, true, 512, JSON_THROW_ON_ERROR);
    }

    private static function one(string $sql, array $parameters = []): mixed
    {
        $row = db_query($sql, true, $parameters)[0] ?? null;
        return $row === null ? null : array_values($row)[0];
    }

    /** @return array<string, int> the fixture's accounts by login */
    private static function fixture(): array
    {
        // Installed games keep settings and texts; the fixture adds players, a clan, and what they leave in other tables.
        foreach (['accounts', 'accounts_output', 'mail', 'commentary', 'news', 'petitions', 'dragon_chronicle', 'module_userprefs', 'module_objprefs', 'moderatedcomments', 'clans'] as $table) {
            db_query("DELETE FROM $table");
        }
        db_query("INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (7,'The Resetters','RST','motd','desc',0,0,'')");
        $ids = [];
        $accounts = [
            // login => [superuser, level, dragonkills, clanid, clanrank, sex]
            'rsetadmin' => [SU_MEGAUSER, 6, 0, 0, 0, 0],
            'rsetstaff' => [SU_POST_MOTD, 3, 0, 0, 0, 1],
            'rsetalice' => [0, 15, 3, 7, CLAN_LEADER, 1],
            'rsetbob' => [0, 10, 1, 7, CLAN_MEMBER, 0],
            'rsetcarl' => [0, 4, 0, 0, 0, 0],
        ];
        foreach ($accounts as $login => [$superuser, $level, $dk, $clan, $rank, $sex]) {
            db_query('INSERT INTO accounts (login,name,title,password,emailaddress,superuser,level,dragonkills,gold,gems,goldinbank,charm,hashorse,bufflist,'
                . 'companions,dragonpoints,experience,hitpoints,maxhitpoints,turns,sex,specialty,race,clanid,clanrank,regdate,laston,weapon,armor,'
                . 'weaponvalue,armorvalue,attack,defense,pk,pvpflag,marriedto,bio,donation) VALUES (' . implode(',', array_fill(0, 38, '?')) . ')', true,
                [$login, "Champion $login", 'Champion', self::HASH, "$login@example.invalid", $superuser, $level, $dk, 9999, 12, 777, 44, 1,
                    serialize(['x' => ['name' => 'Buff']]), serialize([['name' => 'Mercenary']]), serialize(['str', 'str']), 5000 + $level, 99, 120, 3, $sex, 'MP', 'Troll',
                    $clan, $rank, '2026-01-02 03:04:05', '2026-12-01 10:00:00', 'Big Axe', 'Plate', 500, 600, 20, 25, 3, '2026-12-01 10:00:00', 0, 'my bio', 25]);
            $ids[$login] = (int)db_insert_id();
            db_query('INSERT INTO accounts_output (acctid,output) VALUES (?,?) ON DUPLICATE KEY UPDATE output=VALUES(output)', true, [$ids[$login], '<p>old page</p>']);
        }
        db_query('UPDATE accounts SET referer=? WHERE login=?', true, [$ids['rsetalice'], 'rsetbob']);
        db_query('UPDATE accounts SET referer=? WHERE login=?', true, [$ids['rsetcarl'], 'rsetstaff']);
        foreach ([['village', 'rsetalice', 'hello village'], ['clan-7', 'rsetbob', 'hello clan'], ['superuser', 'rsetadmin', 'staff talk']] as [$section, $login, $text]) {
            db_query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,NOW())', true, [$section, $ids[$login], $text]);
        }
        db_query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES (?,?,?,?,NOW(),0,?)', true, [(string)$ids['rsetalice'], $ids['rsetbob'], 'Between players', 'b', $ids['rsetalice']]);
        db_query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES (?,?,?,?,NOW(),0,?)', true, [(string)$ids['rsetalice'], $ids['rsetadmin'], 'To staff', 'b', $ids['rsetalice']]);
        db_query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES (?,?,?,?,NOW(),0,?)', true, [(string)$ids['rsetadmin'], $ids['rsetstaff'], 'Staff to staff', 'b', 0]);
        db_query('INSERT INTO news (newstext,newsdate,newstime,accountid,arguments,tlschema) VALUES (?,CURDATE(),?,?,?,?)', true, ['Old news of Alice', time(), $ids['rsetalice'], '', 'news']);
        db_query('INSERT INTO petitions (author,date,status,body,pageinfo,closedate,closeuserid,ip,id) VALUES (?,NOW(),0,?,?,NOW(),0,?,?)', true, [$ids['rsetalice'], 'help', '', '127.0.0.1', 'x']);
        db_query('INSERT INTO dragon_chronicle (acctid,dk,killed,gameday,days,fights,deaths,hit,gold,partial) VALUES (?,1,?,1,1,1,1,1,1,0)', true, [$ids['rsetalice'], time()]);
        foreach ([['contracts', 'rsetpref', 'rsetalice'], ['drinks', 'canedit', 'rsetalice'], ['drinks', 'noslur', 'rsetbob'], ['drinks', 'drunkeness', 'rsetalice'], ['contracts', 'rsetpref', 'rsetadmin']] as [$module, $setting, $login]) {
            db_query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', true, [$module, $setting, $ids[$login], '1']);
        }
        db_query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('rsetmod','clans','rsetclanpref',7,'x')");
        db_query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('rsetmod','mounts','rsetmountpref',1,'x')");
        if (db_table_exists('bounty')) {
            db_query('DELETE FROM bounty');
            db_query('INSERT INTO bounty (amount,target,setter,setdate,status) VALUES (100,?,?,NOW(),0)', true, [$ids['rsetbob'], $ids['rsetalice']]);
        }
        db_query("INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner) VALUES ('203.0.113.9','',NULL,'kept ban','rsetadmin') ON DUPLICATE KEY UPDATE banreason=VALUES(banreason)");
        db_query("DELETE FROM settings WHERE setting='newestplayer'");
        db_query("INSERT INTO settings (setting,value) VALUES ('newestplayer',?)", true, [(string)$ids['rsetcarl']]);
        return $ids;
    }

    /** @return array<string, mixed> a row of the account, keyed by column */
    private static function account(int $id): array
    {
        return db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0] ?? [];
    }

    private static function rows(string $table, string $where = '1=1', array $parameters = []): int
    {
        return (int)self::one("SELECT COUNT(*) FROM $table WHERE $where", $parameters);
    }

    public function testNewSeasonKeepingClansRestartsEveryCharacterAndKeepsWhatItShould(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        try {
            $id = self::fixture();
            require_once 'lib/accounts.php';
            $control = resurrection_insert_account('rsetcontrol', self::HASH, 'rsetcontrol@example.invalid', 0, 1);
            $settings = db_query('SELECT setting,value FROM settings WHERE setting NOT IN (?,?) ORDER BY setting', true, ['newestplayer', 'maintenance_last_run']);
            $texts = db_query('SELECT * FROM game_texts ORDER BY name');
            $oldAlice = self::account($id['rsetalice']);

            $result = self::reset('season', true, $id['rsetadmin']);
            self::assertSame(['season' => 1, 'reset' => 6, 'deleted' => 0, 'clans' => 0], $result);

            // Every account column that is not kept equals a new account's, for the same sex.
            $new = self::account($id['rsetalice']);
            $fresh = self::account($control);
            $keep = array_merge(RESURRECTION_RESET_KEEP_COLUMNS, RESURRECTION_RESET_CLAN_COLUMNS);
            $compared = 0;
            foreach ($fresh as $column => $value) {
                if (in_array($column, $keep, true)) continue;
                $compared++;
                if ($column === 'name') { self::assertSame('Farmgirl rsetalice', $new[$column]); continue; }
                self::assertSame($value, $new[$column], "Column $column");
            }
            self::assertGreaterThan(60, $compared);
            self::assertSame('1', (string)$new['level']);
            self::assertSame('0', (string)$new['dragonkills']);
            self::assertSame(serialize([]), $new['bufflist']);
            // What makes the account itself stays.
            foreach (['acctid', 'login', 'password', 'emailaddress', 'superuser', 'sex', 'regdate', 'laston', 'bio', 'donation', 'referer', 'clanid', 'clanrank'] as $column) {
                self::assertSame($oldAlice[$column], $new[$column], "Kept column $column");
            }
            self::assertSame('7', (string)$new['clanid']);
            self::assertSame('', (string)self::one('SELECT output FROM accounts_output WHERE acctid=?', [$id['rsetalice']]));
            // The administrator is reset too and stays staff and signed in (the sign-in columns are untouched).
            $admin = self::account($id['rsetadmin']);
            self::assertSame((string)SU_MEGAUSER, (string)$admin['superuser']);
            self::assertSame('1', (string)$admin['level']);
            self::assertSame('50', (string)$admin['gold']);

            // Gone: the chronicle, per-player module data (but not the kept choices), bounties, the news.
            self::assertSame(0, self::rows('dragon_chronicle'));
            self::assertSame(0, self::rows('module_userprefs', "modulename='contracts'"));
            self::assertSame(0, self::rows('module_userprefs', "modulename='drinks' AND setting='drunkeness'"));
            self::assertSame(2, self::rows('module_userprefs', "modulename='drinks'"));
            if (db_table_exists('bounty')) self::assertSame(0, self::rows('bounty'));
            self::assertSame(1, self::rows('news'));
            self::assertStringContainsString('new season', (string)self::one('SELECT newstext FROM news'));
            // Stays: mail, comments, petitions, the clan with its members, bans, settings and texts, module objects of clans.
            self::assertSame(3, self::rows('mail'));
            self::assertSame(3, self::rows('commentary'));
            self::assertSame(1, self::rows('petitions'));
            self::assertSame(1, self::rows('clans'));
            self::assertSame(1, self::rows('module_objprefs', "objtype='clans'"));
            self::assertSame(1, self::rows('bans', "banreason='kept ban'"));
            self::assertSame($texts, db_query('SELECT * FROM game_texts ORDER BY name'));
            self::assertSame($settings, db_query('SELECT setting,value FROM settings WHERE setting NOT IN (?,?) ORDER BY setting', true, ['newestplayer', 'maintenance_last_run']));
            self::assertNull(db_query('SELECT value FROM settings WHERE setting=?', true, [RESURRECTION_GAME_RESET_SETTING])[0] ?? null, 'The closed sign is gone.');
            self::assertSame((string)$id['rsetcarl'], self::one("SELECT value FROM settings WHERE setting='newestplayer'"));

            // The season record, saved before the change.
            $row = db_query('SELECT * FROM seasons')[0];
            self::assertSame(['1', 'season', '1', '6'], [$row['season'], $row['kind'], $row['keepclans'], $row['players']]);
            self::assertSame('2026-01-02 03:04:05', $row['started']);
            $summary = json_decode($row['summary'], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame([['name' => 'Champion rsetalice', 'dragonkills' => 3, 'level' => 15], ['name' => 'Champion rsetbob', 'dragonkills' => 1, 'level' => 10]], $summary['kills']);
            self::assertSame(['Champion rsetalice', 'Champion rsetbob', 'Champion rsetcarl', 'Champion rsetstaff', 'Farmgirl rsetcontrol'], array_column($summary['levels'], 'name'));
            self::assertSame(['name' => 'The Resetters', 'short' => 'RST', 'members' => 2], $summary['clan']);
            // The game log says who did it.
            $log = db_query("SELECT message,who FROM gamelog WHERE category='reset'")[0];
            self::assertSame((string)$id['rsetadmin'], $log['who']);
            self::assertStringContainsString('new season', $log['message']);
            self::assertStringContainsString('clans kept', $log['message']);
        } finally { resurrection_database_restore($saved); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testNewSeasonWithoutKeepingClansDeletesEveryClan(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        try {
            $id = self::fixture();
            $result = self::reset('season', false, $id['rsetadmin']);
            self::assertSame(['season' => 1, 'reset' => 5, 'deleted' => 0, 'clans' => 1], $result);
            self::assertSame(0, self::rows('clans'));
            self::assertSame(0, self::rows('accounts', 'clanid<>0 OR clanrank<>0'));
            self::assertSame(0, self::rows('commentary', "section LIKE 'clan-%'"));
            self::assertSame(2, self::rows('commentary'));
            self::assertSame(0, self::rows('module_objprefs', "objtype='clans'"));
            self::assertSame(1, self::rows('module_objprefs', "objtype='mounts'"));
            self::assertNull(self::one('SELECT clanjoindate FROM accounts WHERE acctid=?', [$id['rsetalice']]));
            $row = db_query('SELECT keepclans,summary FROM seasons')[0];
            self::assertSame('0', $row['keepclans']);
            // The record was taken before the clan went.
            self::assertSame('The Resetters', json_decode($row['summary'], true)['clan']['name']);
        } finally { resurrection_database_restore($saved); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testNewGameDeletesEveryPlayerAccountAndWhatOnlyTheyOwned(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        try {
            $id = self::fixture();
            $result = self::reset('newgame', true, $id['rsetadmin']);
            // A new game never keeps the clans, whatever the option said.
            self::assertSame(['season' => 1, 'reset' => 2, 'deleted' => 3, 'clans' => 1], $result);
            self::assertSame(['rsetadmin', 'rsetstaff'], array_column(db_query('SELECT login FROM accounts ORDER BY acctid'), 'login'));
            foreach (['rsetadmin', 'rsetstaff'] as $login) {
                self::assertSame('1', (string)self::account($id[$login])['level']);
                self::assertSame('50', (string)self::account($id[$login])['gold']);
            }
            self::assertSame('0', (string)self::account($id['rsetstaff'])['referer'], 'A referrer that is gone is cleared.');
            self::assertSame(0, self::rows('clans'));
            self::assertSame(0, self::rows('accounts_output', 'acctid NOT IN (?,?)', [$id['rsetadmin'], $id['rsetstaff']]));
            // Mail: only what both ends are staff for. Comments: only the staff chat. Petitions of players: gone.
            self::assertSame(['Staff to staff'], array_column(db_query('SELECT subject FROM mail'), 'subject'));
            self::assertSame(['staff talk'], array_column(db_query('SELECT comment FROM commentary'), 'comment'));
            self::assertSame(0, self::rows('petitions'));
            // Per-player module data: staff keep only the kept choices.
            self::assertSame(0, self::rows('module_userprefs', "modulename='contracts'"));
            self::assertSame(0, self::rows('module_userprefs'));
            self::assertSame('0', (string)self::one("SELECT value FROM settings WHERE setting='newestplayer'"));
            // The summary was taken before the players went.
            $summary = json_decode((string)self::one('SELECT summary FROM seasons'), true);
            self::assertSame('Champion rsetalice', $summary['kills'][0]['name']);
            self::assertStringContainsString('A new game has begun', (string)self::one('SELECT newstext FROM news'));
            self::assertStringContainsString('every player account deleted', (string)self::one("SELECT message FROM gamelog WHERE category='reset'"));
        } finally { resurrection_database_restore($saved); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testSeasonNumbersCountUpAndEachStartsWhereTheLastEnded(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        try {
            $id = self::fixture();
            self::assertSame(1, self::reset('season', true, $id['rsetadmin'])['season']);
            self::assertSame(2, self::reset('season', true, $id['rsetadmin'])['season']);
            $rows = db_query('SELECT season,started,ended FROM seasons ORDER BY season');
            self::assertSame(['1', '2'], array_column($rows, 'season'));
            self::assertSame($rows[0]['ended'], $rows[1]['started']);
            // A second season with nobody to rank has empty lists, and no clan once none exists.
            $summary = json_decode((string)self::one('SELECT summary FROM seasons WHERE season=2'), true);
            self::assertSame([], $summary['kills']);
        } finally { resurrection_database_restore($saved); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testAModulesHookRunsInsideTheResetAndNamesThePreferencesToKeep(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        $file = dirname(__DIR__, 2) . '/modules/zzresettest.php';
        try {
            file_put_contents($file, "<?php\nfunction zzresettest_getmoduleinfo(){return ['name'=>'Reset hook test','author'=>'test','version'=>'1.0','category'=>'Test','download'=>'','settings'=>[]];}\n"
                . "function zzresettest_install(){return true;}\nfunction zzresettest_uninstall(){return true;}\n"
                . "function zzresettest_dohook(\$hookname,\$args){\n    if (\$hookname === 'game-reset') {\n"
                . "        db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, ['zzreset_seen', json_encode([\$args['kind'], \$args['keepclans'], \$args['staff'], db_query('SELECT COUNT(*) AS n FROM accounts')[0]['n']])]);\n"
                . "        \$args['keepprefs'][] = 'contracts:rsetpref';\n    }\n    return \$args;\n}\n");
            db_query("INSERT INTO modules (modulename,formalname,description,moduleauthor,active,filename,installdate,installedby,filemoddate,type,extras,category,infokeys,version,download) VALUES ('zzresettest','Reset hook test','','test',1,'zzresettest.php',NOW(),'test',NOW(),0,'','Test','','1.0','')");
            db_query("INSERT INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES ('zzresettest','game-reset','zzresettest_dohook','',50)");
            $id = self::fixture();
            $result = self::reset('newgame', false, $id['rsetadmin']);
            self::assertArrayNotHasKey('error', $result, (string)($result['message'] ?? ''));
            // The hook saw the characters still there (5 accounts, before the deletion), the kind and the staff list.
            $seen = json_decode((string)self::one("SELECT value FROM settings WHERE setting='zzreset_seen'"), true);
            self::assertSame(['newgame', false, [$id['rsetadmin'], $id['rsetstaff']], '5'], [$seen[0], $seen[1], $seen[2], (string)$seen[3]]);
            // The staff account's preference the module named is kept; the other staff-owned one is not.
            self::assertSame(1, self::rows('module_userprefs'));
            self::assertSame(1, self::rows('module_userprefs', "modulename='contracts' AND setting='rsetpref' AND userid=?", [$id['rsetadmin']]));
        } finally {
            if (file_exists($file)) unlink($file);
            resurrection_database_restore($saved);
        }
        self::assertSame($before, resurrection_database_snapshot());
    }

    /**
     * Maintenance task 173 (issue #281): a reset empties the tables installed modules declare (`reset_tables`), whether the
     * module is on or off, and never a table the game owns, whatever a module names. Dag's bounty table is the bundled case (the
     * first test above); this one adds a module that names a table of its own beside three the game keeps across a reset.
     */
    public function testATableAModuleDeclaresIsEmptiedAndOneTheGameOwnsIsNotWhateverItNames(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        $file = dirname(__DIR__, 2) . '/modules/zzresettables.php';
        try {
            file_put_contents($file, "<?php\nfunction zzresettables_getmoduleinfo(){return ['name'=>'Reset tables test','author'=>'test','version'=>'1.0','category'=>'Test','download'=>'','settings'=>[],"
                . "'reset_tables'=>['zz_reset_rows','settings','Bans','game_texts','upgrade_steps']];}\n"
                . "function zzresettables_install(){return true;}\nfunction zzresettables_uninstall(){return true;}\n");
            // Switched off: the rows still go.
            db_query("INSERT INTO modules (modulename,formalname,description,moduleauthor,active,filename,installdate,installedby,filemoddate,type,extras,category,infokeys,version,download) VALUES ('zzresettables','Reset tables test','','test',0,'zzresettables.php',NOW(),'test',NOW(),0,'','Test','','1.0','')");
            db_query('CREATE TABLE zz_reset_rows (id int NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB');
            db_query('INSERT INTO zz_reset_rows (id) VALUES (1),(2),(3)');
            $id = self::fixture();
            db_query("INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner) VALUES ('203.0.113.10','',NULL,'another kept ban','rsetadmin') ON DUPLICATE KEY UPDATE banreason=VALUES(banreason)");
            $settings = self::rows('settings');
            $texts = self::rows('game_texts');
            $steps = self::rows('upgrade_steps');
            self::assertGreaterThan(0, $settings);
            self::assertGreaterThan(0, $steps);
            $result = self::reset('season', true, $id['rsetadmin']);
            self::assertArrayNotHasKey('error', $result, (string)($result['message'] ?? ''));
            self::assertSame(0, self::rows('zz_reset_rows'), 'the module\'s own table is emptied');
            self::assertSame(0, self::rows('bounty'), 'and so is Dag\'s');
            // The game's tables the module named are not its to empty.
            self::assertSame($settings, self::rows('settings'));
            self::assertSame($texts, self::rows('game_texts'));
            self::assertSame($steps, self::rows('upgrade_steps'));
            self::assertSame(2, self::rows('bans', "banreason IN ('kept ban','another kept ban')"));
        } finally {
            if (file_exists($file)) unlink($file);
            resurrection_database_restore($saved);
        }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testAFailureRollsEverythingBackAndOpensTheGameAgain(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        try {
            $id = self::fixture();
            $snapshot = resurrection_database_snapshot();
            // The last thing the reset writes is the news line ("... has begun ..."): a CHECK constraint that refuses it fails the
            // reset after every other change (a trigger would need extra privileges on MySQL with binary logging). The ALTER is
            // DDL and commits at once, so it comes before the reset starts; it needs no SUPER privilege on MySQL or MariaDB.
            db_query("ALTER TABLE news ADD CONSTRAINT rsetfail CHECK (newstext NOT LIKE '%has begun%')");
            try {
                $result = self::reset('newgame', false, $id['rsetadmin']);
            } finally {
                db_query('ALTER TABLE news DROP CONSTRAINT rsetfail');
            }
            self::assertArrayHasKey('error', $result);
            self::assertSame($snapshot, resurrection_database_snapshot(), 'Nothing changed: not the accounts, not the season record, not the news.');
            self::assertSame(0, self::rows('seasons'));
            self::assertSame('15', (string)self::account($id['rsetalice'])['level']);
            self::assertNull(db_query('SELECT value FROM settings WHERE setting=?', true, [RESURRECTION_GAME_RESET_SETTING])[0] ?? null, 'The game is open again.');
            self::assertSame('1', (string)self::one('SELECT IS_FREE_LOCK(?)', [resurrection_maintenance_lock_name()]), 'The locks are released.');
            // Run again without the fault: it works.
            self::assertSame(1, self::reset('season', true, $id['rsetadmin'])['season']);
        } finally { resurrection_database_restore($saved); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testItRefusesWhatItShouldAndWaitsForNobodyOnABusyLock(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $saved = resurrection_database_save();
        try {
            $id = self::fixture();
            // An unknown kind, and an account without a staff flag as the resetting account: nothing changes.
            self::assertSame('InvalidArgumentException', self::reset('everything', true, $id['rsetadmin'])['error']);
            self::assertSame('DomainException', self::reset('season', true, $id['rsetalice'])['error']);
            self::assertSame(0, self::rows('seasons'));
            self::assertSame('15', (string)self::account($id['rsetalice'])['level']);
            // Daily maintenance (or another reset) holds its lock: no wait, nothing runs.
            $lock = resurrection_maintenance_lock_name();
            self::assertSame('1', (string)self::one('SELECT GET_LOCK(?,0)', [$lock]));
            try {
                self::assertSame('ResurrectionGameResetBusy', self::reset('season', true, $id['rsetadmin'])['error']);
            } finally { db_query('SELECT RELEASE_LOCK(?)', true, [$lock]); }
            self::assertSame(0, self::rows('seasons'));
            self::assertSame('15', (string)self::account($id['rsetalice'])['level']);
            self::assertNull(db_query('SELECT value FROM settings WHERE setting=?', true, [RESURRECTION_GAME_RESET_SETTING])[0] ?? null);
        } finally { resurrection_database_restore($saved); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testTheClosedSignIsReadWithoutWritingAndAStaleOneIsIgnored(): void
    {
        $saved = $GLOBALS['settings'] ?? null;
        try {
            $GLOBALS['settings'] = [];
            self::assertFalse(resurrection_game_reset_closed(2000));
            self::assertNull(resurrection_game_reset_running(2000));
            $GLOBALS['settings'] = [RESURRECTION_GAME_RESET_SETTING => '1000'];
            self::assertSame(1000, resurrection_game_reset_running(1000 + RESURRECTION_GAME_RESET_STALE - 1));
            self::assertTrue(resurrection_game_reset_closed(1500));
            // A row older than the limit was left by a process that died: the game is not closed for good.
            self::assertFalse(resurrection_game_reset_closed(1000 + RESURRECTION_GAME_RESET_STALE));
            foreach (['', 'abc', '-5', '1e3', '12345678901234'] as $bad) {
                $GLOBALS['settings'] = [RESURRECTION_GAME_RESET_SETTING => $bad];
                self::assertFalse(resurrection_game_reset_closed(1200), "Value '$bad'");
            }
        } finally { $GLOBALS['settings'] = $saved; }
    }

    public function testSeasonRecordsAreReadSafely(): void
    {
        require_once 'lib/game_reset.php';
        $empty = ['kills' => [], 'levels' => [], 'clan' => null];
        foreach (['', 'not json', '[]', '"x"', '{"kills":"x","levels":[1,{"name":5}],"clan":[]}'] as $text) {
            self::assertSame($empty, resurrection_season_summary_read($text), $text);
        }
        $good = ['kills' => [['name' => '`4Ann`0', 'dragonkills' => 2, 'level' => 9]], 'levels' => [], 'clan' => ['name' => 'C', 'short' => 'C', 'members' => 4]];
        self::assertSame($good, resurrection_season_summary_read(json_encode($good)));
        self::assertCount(10, resurrection_season_summary_read(json_encode(['kills' => array_fill(0, 14, $good['kills'][0])]))['kills']);
    }
}
