<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\ForestCombatState;
use Resurrection\Security\Csrf;
use Resurrection\Ui\Art;
use Resurrection\Ui\AssetUrl;

/**
 * Maintenance task 150 (issue #174): the road monsters of the Villages module. The thirty that come with the module and
 * their stats, what the install does with a monster staff changed or deleted, which monster an ambush draws, the foe it makes,
 * the picture and the type the `creatureportrait` hook names for it, and what the editor accepts. The ambush's order (a road
 * monster, then the forest's creature, then the player's double) and the editor's pages are checked over HTTP, in
 * tests/tooling/test_villages_core_http.py. Named to run after FreshInstallTest: it needs the installed database.
 */
final class ModuleVillagesMonstersTest extends TestCase
{
    /** @var list<array<string, mixed>> the table as the install left it, put back after a test */
    private array $saved = [];

    public static function setUpBeforeClass(): void
    {
        // The database wrapper installs the application's error handler when it loads, so the libraries load once, here.
        ob_start();
        foreach (['dbwrapper_pdo','constants','datacache','settings','output','modules','translator','sanitize','http','datetime','e_rand','buffs',
                  'tempstat','holiday_texts','debuglog','addnews','arrayutil','player_mutation','accounts','admin_table'] as $library) require_once 'lib/' . $library . '.php';
        require_once 'lib/installer/bundled_modules.php';
        require_once 'lib/module_fights.php';
        require_once 'src/Game/ForestCombatState.php';
        require_once 'src/Ui/Art.php';
        require_once 'src/Ui/AssetUrl.php';
        require_once 'modules/villages.php';
        require_once 'modules/villages/functions.php';
        require_once 'modules/villages/install.php';
        require_once 'modules/villages/editor.php';
        require_once 'modules/villages/monsters.php';
        require_once 'modules/villages/dohook.php';
        ob_end_clean();
    }

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        $user = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0];
        $GLOBALS['baseaccount'] = $user;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'bufflist' => [], 'allowednavs' => [], 'debug' => ''];
        $GLOBALS['session']['user']['loggedin'] = true;
        $GLOBALS['session']['user']['prefs'] = [];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack',
                  'blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['output'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $GLOBALS['REQUEST_URI'] = 'runmodule.php';
        $GLOBALS['SCRIPT_NAME'] = 'runmodule.php';
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        self::assertTrue(is_module_installed('villages'), 'a fresh install installs the villages module');
        AssetUrl::reset();
        $this->saved = db_query('SELECT * FROM villages_monsters ORDER BY monsterid');
    }

    protected function tearDown(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) return;
        db_query('DELETE FROM villages_monsters');
        foreach ($this->saved as $row) {
            db_query('INSERT INTO villages_monsters (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
        }
        db_query("UPDATE modules SET version=? WHERE modulename='villages'", true, [villages_getmoduleinfo()['version']]);
        $GLOBALS['module_settings'] = [];
        $GLOBALS['settings'] = null;
        resurrection_invalidate_module_runtime('villages');
    }

    /** @return array<string, mixed> */
    private function monster(string $slug): array
    {
        $rows = db_query('SELECT * FROM villages_monsters WHERE slug=?', true, [$slug]);
        self::assertCount(1, $rows, $slug);
        return $rows[0];
    }

    /** A monster staff would add: its cleaned values and its row. @return array<string, mixed> */
    private function added(string $name = 'Gate Warden', int $level = 4, string $type = 'humanoid'): array
    {
        $values = villages_monster_clean(['name' => $name, 'weapon' => 'Oak Staff', 'level' => (string)$level, 'type' => $type, 'lose' => 'It sits down.', 'win' => '', 'active' => '1']);
        self::assertIsArray($values);
        $id = villages_monster_save(0, $values);
        self::assertGreaterThan(0, $id);
        return db_query('SELECT * FROM villages_monsters WHERE monsterid=?', true, [$id])[0];
    }

    /** What the foe card's portrait is for a stored foe, through the module's hook as the game asks it. @return array{src: string, alt: string, width: int, height: int}|null */
    private function portrait(array $foe): ?array
    {
        return Art::foe($foe, 'travel', 'A foe', static fn (array $args): array => villages_dohook_private('creatureportrait', $args));
    }

    public function testTheInstallStoresThirtyRoadMonstersTwoForEachLevelFromOneToFifteen(): void
    {
        $rows = db_query('SELECT * FROM villages_monsters WHERE slug IS NOT NULL ORDER BY creaturelevel,monsterid');
        self::assertCount(30, $rows);
        $levels = array_count_values(array_column($rows, 'creaturelevel'));
        self::assertSame(range(1, 15), array_map('intval', array_keys($levels)));
        self::assertSame(array_fill(0, 15, 2), array_values($levels), 'two monsters at every level');
        self::assertCount(30, array_unique(array_column($rows, 'slug')));
        foreach ($rows as $row) {
            self::assertMatchesRegularExpression('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', (string)$row['slug']);
            self::assertSame(['1', '0'], [(string)$row['active'], (string)$row['deleted']], $row['slug'] . ' starts on and not deleted');
            self::assertContains((string)$row['type'], Art::CREATURE_TYPES, $row['slug']);
            foreach (['creaturename' => 50, 'creatureweapon' => 50, 'creaturelose' => 120, 'creaturewin' => 120] as $column => $limit) {
                self::assertNotSame('', trim((string)$row[$column]), $row['slug'] . ' ' . $column);
                self::assertLessThanOrEqual($limit, mb_strlen((string)$row[$column], 'UTF-8'), $row['slug'] . ' ' . $column);
            }
        }
        self::assertCount(30, array_unique(array_column($rows, 'creaturename')), 'each has its own name');
        self::assertCount(30, array_unique(array_column($rows, 'creatureweapon')), 'and its own weapon');
        self::assertCount(30, array_unique(array_column($rows, 'creaturewin')), 'and its own line when it wins');
        self::assertCount(30, array_unique(array_column($rows, 'creaturelose')), 'and when it loses');
        $rats = $this->monster('ditch-rats');
        self::assertSame(['Ditch Rat Pack', '1', 'Gnawing Teeth', 'The rats scatter back into the ditch, one fewer than before.',
            'The rats swarm over your boots and drag your lunch into the ditch.', 'beast'],
            [$rats['creaturename'], (string)$rats['creaturelevel'], $rats['creatureweapon'], $rats['creaturelose'], $rats['creaturewin'], $rats['type']]);
        $king = $this->monster('highwayman-king');
        self::assertSame(['Highwayman King', '15', 'Jeweled Longsword'], [$king['creaturename'], (string)$king['creaturelevel'], $king['creatureweapon']]);
    }

    public function testEveryBundledMonsterHasTheStatsOfTheForestCreaturesOfItsLevel(): void
    {
        foreach (db_query('SELECT * FROM villages_monsters WHERE slug IS NOT NULL') as $row) {
            $stats = [(int)$row['creaturegold'], (int)$row['creatureexp'], (int)$row['creaturehealth'], (int)$row['creatureattack'], (int)$row['creaturedefense']];
            self::assertSame(VILLAGES_MONSTER_STATS[(int)$row['creaturelevel']], $stats, $row['slug']);
            // The game's own seeded creatures of that level all have these numbers.
            $forest = array_map(static fn (array $creature): array => array_map('intval', array_values($creature)),
                db_query('SELECT DISTINCT creaturegold,creatureexp,creaturehealth,creatureattack,creaturedefense FROM creatures WHERE forest=1 AND creaturelevel=?', true, [(int)$row['creaturelevel']]));
            self::assertContains($stats, $forest, $row['slug'] . ' is as hard as the forest at level ' . $row['creaturelevel']);
        }
        self::assertSame(range(1, VILLAGES_MONSTER_MAX_LEVEL), array_keys(VILLAGES_MONSTER_STATS));
    }

    public function testTheTableIsPartOfTheModulesDefinitionsAndTheInstallAddsTheHookAndTheNewVersion(): void
    {
        self::assertStringContainsString('villages_monsters', implode(' ', villages_table_definitions()));
        self::assertSame(['monsterid', 'slug', 'creaturename', 'creaturelevel', 'creatureweapon', 'creaturelose', 'creaturewin', 'creaturegold', 'creatureexp',
            'creaturehealth', 'creatureattack', 'creaturedefense', 'type', 'active', 'deleted'], array_column(db_query('SHOW COLUMNS FROM villages_monsters'), 'Field'));
        self::assertContains('creatureportrait', array_column(db_query("SELECT location FROM module_hooks WHERE modulename='villages'"), 'location'));
        self::assertContains('scene', array_column(db_query("SELECT location FROM module_hooks WHERE modulename='villages'"), 'location'), 'and, since task 153, the hook for a village\'s own banner');
        self::assertSame('1.9.0', villages_getmoduleinfo()['version']);
        self::assertSame('1.9.0', resurrection_bundled_module_versions()['villages']);
    }

    public function testInstallingAgainStoresNothingTwiceAndKeepsWhatStaffChangedAndDeleted(): void
    {
        $edited = $this->monster('ditch-rats');
        db_query("UPDATE villages_monsters SET creaturename='Edited Rats',creaturehealth=99,active=0 WHERE monsterid=?", true, [$edited['monsterid']]);
        $urchin = $this->monster('toll-urchin');
        self::assertTrue(villages_monster_delete((int)$urchin['monsterid']));
        $mine = $this->added();
        villages_seed_monsters();
        villages_seed_monsters();
        self::assertSame(31, (int)db_query('SELECT COUNT(*) AS n FROM villages_monsters')[0]['n']);
        $rats = $this->monster('ditch-rats');
        self::assertSame(['Edited Rats', '99', '0'], [$rats['creaturename'], (string)$rats['creaturehealth'], (string)$rats['active']], 'an edited monster is kept as it is');
        $gone = $this->monster('toll-urchin');
        self::assertSame([(string)$urchin['monsterid'], '1', '0'], [(string)$gone['monsterid'], (string)$gone['deleted'], (string)$gone['active']], 'a deleted one stays deleted, in its own row');
        self::assertSame($mine, db_query('SELECT * FROM villages_monsters WHERE monsterid=?', true, [$mine['monsterid']])[0], 'a monster staff added is not touched');
        // The module's upgrade runs the install again, as a game does when the module's version rises.
        db_query("UPDATE modules SET version='1.5.0' WHERE modulename='villages'");
        self::assertTrue(resurrection_upgrade_module('villages'));
        self::assertSame('1.9.0', db_query("SELECT version FROM modules WHERE modulename='villages'")[0]['version']);
        self::assertSame(31, (int)db_query('SELECT COUNT(*) AS n FROM villages_monsters')[0]['n']);
        self::assertSame('Edited Rats', $this->monster('ditch-rats')['creaturename']);
        self::assertSame('1', (string)$this->monster('toll-urchin')['deleted']);
        // A table that lost its rows, as a game from before the monsters has none: the install stores all thirty.
        db_query('DELETE FROM villages_monsters');
        villages_seed_monsters();
        self::assertSame(30, (int)db_query('SELECT COUNT(*) AS n FROM villages_monsters WHERE active=1 AND deleted=0 AND slug IS NOT NULL')[0]['n']);
    }

    public function testAGameFromBeforeTheMonstersGetsTheTableAndTheThirtyMonstersFromTheModulesUpgradeAndEndsWithWhatAFreshInstallHas(): void
    {
        // The table as the server holds it: every column with its type, null, default, character set, collation and extra,
        // every index, and the table's engine and collation. Not SHOW CREATE TABLE, whose text MySQL 8.4 writes in a
        // different form for a table made in another session even when every one of these is the same.
        $table = static fn (): array => [
            db_query("SELECT COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_SET_NAME, COLLATION_NAME, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='villages_monsters' ORDER BY ORDINAL_POSITION"),
            db_query("SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='villages_monsters' ORDER BY INDEX_NAME, SEQ_IN_INDEX"),
            db_query("SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='villages_monsters'"),
        ];
        $fresh = [$table(), db_query('SELECT * FROM villages_monsters ORDER BY monsterid')];
        db_query('DROP TABLE villages_monsters');
        db_query("DELETE FROM module_hooks WHERE modulename='villages' AND location='creatureportrait'");
        db_query("UPDATE modules SET version='1.5.0' WHERE modulename='villages'");
        self::assertFalse(villages_monsters_ready());
        self::assertNull(villages_monster_draw(1), 'a game that has not upgraded yet has no monsters to draw, and no error');
        self::assertNull(villages_monster_of_foe(['createdby' => VILLAGES_MONSTER_MARK, 'creatureid' => VILLAGES_MONSTER_ID_BASE + 1]));
        self::assertTrue(resurrection_upgrade_module('villages'));
        self::assertTrue(villages_monsters_ready());
        self::assertSame($fresh, [$table(), db_query('SELECT * FROM villages_monsters ORDER BY monsterid')], 'the same table and rows as a fresh install');
        self::assertContains('creatureportrait', array_column(db_query("SELECT location FROM module_hooks WHERE modulename='villages'"), 'location'));
        // The upgrade of a game does not store a thing twice when the module is upgraded again.
        db_query("UPDATE modules SET version='1.5.0' WHERE modulename='villages'");
        self::assertTrue(resurrection_upgrade_module('villages'));
        self::assertSame($fresh[1], db_query('SELECT * FROM villages_monsters ORDER BY monsterid'));
        // A rerun of the install does not use up the table's numbers.
        $next = static fn (): int => (int)db_query("SELECT AUTO_INCREMENT AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='villages_monsters'")[0]['n'];
        $counter = $next();
        villages_seed_monsters();
        self::assertSame($counter, $next());
    }

    public function testDeletingAMonsterThatComesWithTheGameMarksItAndDeletingOneStaffAddedRemovesIt(): void
    {
        $bundled = $this->monster('hedge-bandit');
        $mine = $this->added();
        self::assertArrayHasKey((int)$bundled['monsterid'], villages_monster_rows());
        self::assertTrue(villages_monster_delete((int)$bundled['monsterid']));
        self::assertTrue(villages_monster_delete((int)$mine['monsterid']));
        self::assertSame([], db_query('SELECT 1 FROM villages_monsters WHERE monsterid=?', true, [$mine['monsterid']]), 'removed for good');
        self::assertSame('1', (string)$this->monster('hedge-bandit')['deleted'], 'kept, marked');
        self::assertArrayNotHasKey((int)$bundled['monsterid'], villages_monster_rows(), 'the editor lists neither');
        self::assertFalse(villages_monster_delete((int)$bundled['monsterid']), 'a second delete finds nothing');
        self::assertFalse(villages_monster_delete((int)$mine['monsterid']));
    }

    public function testTheDrawKeepsToTheLevelAndToTheMonstersThatAreOnAndNotDeleted(): void
    {
        $level = static function (int $level): array {
            $seen = [];
            for ($try = 0; $try < 60; $try++) {
                $monster = villages_monster_draw($level);
                if ($monster !== null) $seen[(string)$monster['slug']] = (int)$monster['creaturelevel'];
            }
            return $seen;
        };
        $drawn = $level(3);
        $slugs = array_keys($drawn);
        sort($slugs);
        self::assertSame(['mudlark', 'wayside-boar'], $slugs, 'both level 3 monsters turn up');
        self::assertSame([3], array_values(array_unique($drawn)));
        db_query("UPDATE villages_monsters SET active=0 WHERE slug='mudlark'");
        self::assertSame(['wayside-boar' => 3], $level(3), 'a monster that is off is not drawn');
        villages_monster_delete((int)$this->monster('wayside-boar')['monsterid']);
        self::assertSame([], $level(3), 'with none on, a level has no road monster: the ambush goes to the forest');
        self::assertNull(villages_monster_draw(16), 'a level above the monsters');
        self::assertNull(villages_monster_draw(0));
        $mine = $this->added('Gate Warden', 3);
        self::assertSame((int)$mine['monsterid'], (int)villages_monster_draw(3)['monsterid'], 'a monster staff added is drawn once the others are away');
    }

    public function testAMonstersFoeHasTheKeysOfACreatureAndTheGamesFightStateTakesIt(): void
    {
        $row = $this->monster('gibbet-hag');
        $foe = villages_monster_foe($row);
        self::assertSame(VILLAGES_MONSTER_ID_BASE + (int)$row['monsterid'], $foe['creatureid']);
        self::assertSame(['Gibbet Crow-Hag', 9, 'Talon Fingers', 336, 101, 94, 17, 13, 'villages-road'],
            [$foe['creaturename'], $foe['creaturelevel'], $foe['creatureweapon'], $foe['creaturegold'], $foe['creatureexp'], $foe['creaturehealth'],
             $foe['creatureattack'], $foe['creaturedefense'], $foe['createdby']]);
        self::assertSame($row['creaturelose'], $foe['creaturelose']);
        self::assertSame($row['creaturewin'], $foe['creaturewin']);
        $stored = $foe + ['playerstarthp' => 50, 'diddamage' => 0, 'creaturemaxhealth' => $foe['creaturehealth']];
        $state = ['enemies' => [$stored], 'options' => ['type' => 'travel', 'encounter' => bin2hex(random_bytes(16))]];
        // The game reads the road's type because the module declares it (`fight_types`), and only while the module is on.
        $active = (string)db_query('SELECT active FROM modules WHERE modulename=?', true, ['villages'])[0]['active'];
        db_query('UPDATE modules SET active=1 WHERE modulename=?', true, ['villages']);
        resurrection_invalidate_module_runtime('villages');
        try {
            self::assertSame($state, ForestCombatState::read(serialize($state), 'travel'), 'a fight on the road with this foe is a fight the game accepts');
            // A monster with no lines has none in the foe, as a creature with none has none.
            db_query("UPDATE villages_monsters SET creaturelose='',creaturewin='' WHERE monsterid=?", true, [$row['monsterid']]);
            $bare = villages_monster_foe($this->monster('gibbet-hag'));
            self::assertArrayNotHasKey('creaturelose', $bare);
            self::assertArrayNotHasKey('creaturewin', $bare);
            $state = ['enemies' => [$bare + ['playerstarthp' => 50, 'diddamage' => 0]], 'options' => ['type' => 'travel']];
            self::assertSame($state, ForestCombatState::read(serialize($state), 'travel'));
        } finally {
            db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$active, 'villages']);
            resurrection_invalidate_module_runtime('villages');
        }
        // The foe's ID is no creature's: none of the game's has this much.
        self::assertSame(0, (int)db_query('SELECT COUNT(*) AS n FROM creatures WHERE creatureid>=?', true, [VILLAGES_MONSTER_ID_BASE])[0]['n']);
    }

    public function testTheHookNamesTheMonstersPictureAndTypeAndTheGameShowsThePictureThatIsThere(): void
    {
        $rats = $this->monster('ditch-rats');
        $foe = villages_monster_foe($rats);
        $answer = villages_dohook_private('creatureportrait', ['creature' => $foe, 'fight' => 'travel', 'type' => 'unknown']);
        self::assertSame(['type' => 'beast', 'src' => 'assets/villages/monsters/ditch-rats.webp'], array_intersect_key($answer, ['type' => 1, 'src' => 1]));
        self::assertSame($foe, $answer['creature'], 'what the game gave is kept');
        self::assertFileExists(dirname(__DIR__, 2) . '/assets/villages/monsters/ditch-rats.webp');
        $art = $this->portrait($foe);
        self::assertNotNull($art);
        self::assertStringStartsWith('assets/villages/monsters/ditch-rats.webp?v=', $art['src'], 'the monster\'s own picture, versioned');
        self::assertSame([600, 657], [$art['width'], $art['height']]);
        // The ID goes through the fight state as digits too.
        $text = $foe;
        $text['creatureid'] = (string)$foe['creatureid'];
        self::assertSame('beast', villages_dohook_private('creatureportrait', ['creature' => $text, 'type' => 'unknown'])['type']);
        // A bundled monster whose picture is not there shows its type's fallback, never a broken address.
        db_query("UPDATE villages_monsters SET slug='no-such-picture',type='undead' WHERE monsterid=?", true, [$rats['monsterid']]);
        $art = $this->portrait($foe);
        self::assertNotNull($art);
        self::assertStringContainsString('portraits/creature/fallback/undead', $art['src']);
        // A monster staff added has no picture file, and shows its type's too.
        $mine = $this->added('Gate Warden', 4, 'construct');
        $answer = villages_dohook_private('creatureportrait', ['creature' => villages_monster_foe($mine), 'type' => 'unknown']);
        self::assertSame('construct', $answer['type']);
        self::assertArrayNotHasKey('src', $answer);
        self::assertStringContainsString('portraits/creature/fallback/construct', (string)$this->portrait(villages_monster_foe($mine))['src']);
    }

    public function testTheHookAnswersOnlyTheModulesOwnFoes(): void
    {
        $ask = static fn (array $creature): array => villages_dohook_private('creatureportrait', ['creature' => $creature, 'fight' => 'travel', 'type' => 'unknown']);
        $row = $this->monster('ditch-rats');
        $own = villages_monster_foe($row);
        foreach ([
            'a forest creature' => ['creatureid' => 7, 'creaturename' => 'Pygmy Marmoset', 'createdby' => 'Appleshiner'],
            'another module\'s foe with an ID in the range' => ['createdby' => 'foeportrait'] + $own,
            'the mark with an ID of a creature' => ['creatureid' => 7] + $own,
            'the mark with no ID' => array_diff_key($own, ['creatureid' => 1]),
            'the mark with a bad ID' => ['creatureid' => '2000000001; DROP'] + $own,
            'a monster that is gone' => ['creatureid' => VILLAGES_MONSTER_ID_BASE + 99999] + $own,
            'a double of the player' => ['creaturename' => 'An evil doppleganger of X'],
        ] as $why => $creature) {
            self::assertSame(['creature' => $creature, 'fight' => 'travel', 'type' => 'unknown'], $ask($creature), $why . ' is left to the game');
        }
        self::assertSame([], villages_dohook_private('creatureportrait', []), 'no creature in the arguments: nothing to answer');
    }

    public function testEveryPictureInTheModulesFolderBelongsToAMonsterAndIsOneTheGameWillShow(): void
    {
        $slugs = array_column(db_query('SELECT slug FROM villages_monsters WHERE slug IS NOT NULL'), 'slug');
        $folder = dirname(__DIR__, 2) . '/assets/villages/monsters/';
        $found = 0;
        foreach (glob($folder . '*') ?: [] as $file) {
            $name = basename($file);
            self::assertMatchesRegularExpression('/\A[a-z0-9]+(?:-[a-z0-9]+)*\.webp\z/', $name);
            self::assertContains(substr($name, 0, -5), $slugs, $name . ' is no monster\'s picture');
            self::assertNotNull(Art::moduleFile('assets/villages/monsters/' . $name), $name . ' is a picture the game accepts (WebP, 64 to 2048 pixels, 400 KB at most)');
            $info = getimagesize($file);
            self::assertSame([600, 657], [$info[0], $info[1]], $name);
            $found++;
        }
        self::assertGreaterThanOrEqual(1, $found, 'the first pictures are there');
        $license = (string)file_get_contents(dirname(__DIR__, 2) . '/assets/villages/LICENSE');
        self::assertStringContainsString('CC BY-SA 4.0', $license);
        self::assertStringContainsString('generated by Dragonsys', $license);
    }

    public function testTheEditorAcceptsWhatTheTableHoldsAndFillsEmptyNumbersFromTheLevel(): void
    {
        $form = ['name' => '  Gate Warden ', 'weapon' => 'Oak Staff', 'level' => '7', 'type' => 'construct', 'gold' => '', 'exp' => '', 'health' => '', 'attack' => '', 'defense' => '',
            'lose' => 'It sits down.', 'win' => '', 'active' => '1'];
        self::assertSame(['creaturename' => 'Gate Warden', 'creatureweapon' => 'Oak Staff', 'creaturelose' => 'It sits down.', 'creaturewin' => '', 'creaturelevel' => 7,
            'type' => 'construct', 'creaturegold' => 268, 'creatureexp' => 77, 'creaturehealth' => 74, 'creatureattack' => 13, 'creaturedefense' => 10, 'active' => 1], villages_monster_clean($form));
        $given = villages_monster_clean(['gold' => '5', 'exp' => '0', 'health' => '1000000', 'attack' => '100000', 'defense' => '0', 'active' => ''] + $form);
        self::assertIsArray($given);
        self::assertSame([5, 0, 1000000, 100000, 0, 0], [$given['creaturegold'], $given['creatureexp'], $given['creaturehealth'], $given['creatureattack'], $given['creaturedefense'], $given['active']]);
        self::assertSame('`^Gold`0 `&Rats', villages_monster_clean(['name' => '`^Gold`0 `&Rats'] + $form)['creaturename'], 'colour codes are allowed');
        self::assertSame(str_repeat('é', 50), villages_monster_clean(['name' => str_repeat('é', 50)] + $form)['creaturename'], 'fifty characters, not bytes');
        self::assertSame(15, villages_monster_clean(['level' => '15'] + $form)['creaturelevel']);
        self::assertSame(1, villages_monster_clean(['level' => '1'] + $form)['creaturelevel']);
        foreach (Art::CREATURE_TYPES as $type) self::assertSame($type, villages_monster_clean(['type' => $type] + $form)['type']);
    }

    public function testTheEditorRefusesWhatTheTableCannotHoldAndSaysWhy(): void
    {
        $form = ['name' => 'Gate Warden', 'weapon' => 'Oak Staff', 'level' => '7', 'type' => 'construct', 'gold' => '', 'exp' => '', 'health' => '', 'attack' => '', 'defense' => '',
            'lose' => '', 'win' => '', 'active' => '1'];
        $refused = [
            'no name' => ['name' => ' '], 'a name of 51 characters' => ['name' => str_repeat('a', 51)], 'a name with markup' => ['name' => 'Fred <b>'],
            'a name with a line break' => ['name' => "Fred\nGeorge"], 'a name that is not text' => ['name' => "\xff\xfe"], 'a name with a null' => ['name' => "Fred\0"],
            'a weapon of 51 characters' => ['weapon' => str_repeat('a', 51)], 'a line of 121 characters' => ['lose' => str_repeat('a', 121)],
            'a winning line with markup' => ['win' => 'He <i>wins</i>.'],
            'level 0' => ['level' => '0'], 'level 16' => ['level' => '16'], 'a level that is text' => ['level' => 'seven'], 'a level with a fraction' => ['level' => '1.5'],
            'a negative level' => ['level' => '-1'], 'no level' => ['level' => ''],
            'an unknown type' => ['type' => 'dinosaur'], 'no type' => ['type' => ''],
            'negative gold' => ['gold' => '-1'], 'gold that is text' => ['gold' => 'a lot'], 'too much gold' => ['gold' => '1000001'], 'gold with a fraction' => ['gold' => '1.5'],
            'no health at all' => ['health' => '0'], 'too much health' => ['health' => '1000001'], 'too much attack' => ['attack' => '100001'], 'too much experience' => ['exp' => '1000001'],
            'negative defense' => ['defense' => '-3'], 'a number with spaces inside' => ['defense' => '1 2'],
            'a field that is a list' => ['name' => ['Fred']], 'a number that is a list' => ['gold' => ['5']],
        ];
        foreach ($refused as $why => $change) {
            $result = villages_monster_clean($change + $form);
            self::assertIsString($result, $why . ' is refused');
            self::assertStringEndsWith('.', $result, $why);
        }
        self::assertStringContainsString('level has to be a whole number from 1 to 15', (string)villages_monster_clean(['level' => '16'] + $form));
        self::assertStringContainsString('longer than 50', (string)villages_monster_clean(['name' => str_repeat('a', 51)] + $form));
        self::assertStringContainsString('health has to be a whole number from 1 to 1000000', (string)villages_monster_clean(['health' => '0'] + $form));
    }

    public function testTheEditorStoresAndChangesAMonsterAndKeepsAnEditedMonstersSlugAndPicture(): void
    {
        $before = (int)db_query('SELECT COUNT(*) AS n FROM villages_monsters')[0]['n'];
        $mine = $this->added('Gate Warden', 4);
        self::assertNull($mine['slug'], 'a monster staff add has no slug');
        self::assertSame($before + 1, (int)db_query('SELECT COUNT(*) AS n FROM villages_monsters')[0]['n']);
        self::assertSame([162, 45, 43, 7, 6], [(int)$mine['creaturegold'], (int)$mine['creatureexp'], (int)$mine['creaturehealth'], (int)$mine['creatureattack'], (int)$mine['creaturedefense']]);
        $changed = villages_monster_clean(['name' => 'Gate Captain', 'weapon' => 'Steel Staff', 'level' => '5', 'type' => 'undead', 'gold' => '1', 'exp' => '2', 'health' => '3', 'attack' => '4',
            'defense' => '5', 'lose' => 'a', 'win' => 'b', 'active' => '']);
        self::assertIsArray($changed);
        self::assertSame((int)$mine['monsterid'], villages_monster_save((int)$mine['monsterid'], $changed));
        $row = db_query('SELECT * FROM villages_monsters WHERE monsterid=?', true, [$mine['monsterid']])[0];
        self::assertSame(['Gate Captain', 'Steel Staff', '5', 'undead', '1', '2', '3', '4', '5', 'a', 'b', '0', '0'],
            [$row['creaturename'], $row['creatureweapon'], (string)$row['creaturelevel'], $row['type'], (string)$row['creaturegold'], (string)$row['creatureexp'], (string)$row['creaturehealth'],
             (string)$row['creatureattack'], (string)$row['creaturedefense'], $row['creaturelose'], $row['creaturewin'], (string)$row['active'], (string)$row['deleted']]);
        // A monster that comes with the game keeps its slug (and so its picture) and its place when it is changed.
        $bundled = $this->monster('wagon-bear');
        self::assertSame((int)$bundled['monsterid'], villages_monster_save((int)$bundled['monsterid'], $changed));
        $after = $this->monster('wagon-bear');
        self::assertSame(['wagon-bear', 'Gate Captain', (string)$bundled['monsterid']], [$after['slug'], $after['creaturename'], (string)$after['monsterid']]);
        self::assertSame('assets/villages/monsters/wagon-bear.webp', villages_monster_picture($after));
        self::assertNull(villages_monster_picture($mine));
        // Changing one that is not there (deleted by someone else a moment ago) changes nothing.
        villages_monster_delete((int)$mine['monsterid']);
        self::assertSame(0, villages_monster_save((int)$mine['monsterid'], $changed));
        self::assertSame([], db_query('SELECT 1 FROM villages_monsters WHERE monsterid=?', true, [$mine['monsterid']]));
        villages_monster_delete((int)$bundled['monsterid']);
        self::assertSame(0, villages_monster_save((int)$bundled['monsterid'], $changed), 'nor does a deleted bundled monster come back through an edit');
        self::assertSame('1', (string)$this->monster('wagon-bear')['deleted']);
    }

    public function testTheEditorsListAndFormShowTheMonstersByLevelAndEscapeWhatStaffTyped(): void
    {
        $list = static function (): string {
            $GLOBALS['output'] = '';
            ob_start();
            villages_monster_list(villages_monster_rows());
            ob_end_clean();
            return (string)$GLOBALS['output'];
        };
        $mine = $this->added('Fred & "Co"', 4);
        $html = $list();
        self::assertStringContainsString(count(villages_monster_rows()) . ' road monsters are stored.', $html);
        foreach (['Level 1', 'Level 15', 'Ditch Rat Pack', 'Highwayman King', 'Gnawing Teeth'] as $part) self::assertStringContainsString($part, $html);
        self::assertStringContainsString('Fred &amp; &quot;Co&quot;', $html);
        self::assertStringNotContainsString('Fred & "Co"', $html);
        self::assertStringContainsString('sub=monster-edit&amp;id=' . $mine['monsterid'] . '&amp;admin=true', $html);
        self::assertStringContainsString('sub=monster-delete&amp;id=' . $mine['monsterid'] . '&amp;admin=true', $html);
        self::assertStringContainsString('name="action_token"', $html, 'every delete button has its one-use token');
        self::assertStringContainsString('Its own', $html, 'a monster with a picture says so');
        self::assertStringContainsString('By type', $html, 'and one without says so');
        villages_monster_delete((int)$this->monster('ditch-rats')['monsterid']);
        self::assertStringNotContainsString('Ditch Rat Pack', $list(), 'a deleted monster is not listed');
        $form = static function (?array $row): string {
            $GLOBALS['output'] = '';
            ob_start();
            villages_monster_form($row);
            ob_end_clean();
            return (string)$GLOBALS['output'];
        };
        $add = $form(null);
        foreach (['Adding a road monster', 'name="name"', 'name="weapon"', 'name="level"', 'name="type"', 'name="lose"', 'name="win"', 'name="active"', 'sub=monster-save&amp;admin=true',
                  '<option value="15">15</option>', '<option value="humanoid" selected>', 'name="action_token"', 'What the forest&#039;s creatures have, by level'] as $part) {
            self::assertStringContainsString($part, $add);
        }
        self::assertStringNotContainsString('<option value="16">', $add);
        $edit = $form($mine);
        foreach (['Editing a road monster', 'value="Fred &amp; &quot;Co&quot;"', 'sub=monster-save&amp;id=' . $mine['monsterid'] . '&amp;admin=true', '<option value="4" selected>4</option>', 'value="162"'] as $part) {
            self::assertStringContainsString($part, $edit);
        }
        self::assertStringNotContainsString('Fred & "Co"', $edit);
    }
}
