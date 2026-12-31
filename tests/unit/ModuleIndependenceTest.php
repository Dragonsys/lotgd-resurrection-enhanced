<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\BuffState;

require_once __DIR__ . '/../../lib/dbwrapper_pdo.php';

/**
 * The game's core does not depend on the Dark Horse Tavern, its three games or Cedrik's potion shop (maintenance task
 * 170, issue #281; docs/MAINT170-20261231.md). Each is a module with everything it needs in its own files
 * (`modules/<name>.php` and `modules/<name>/`), so the game runs with any of them uninstalled, installed but off, or on.
 * The first test reads the code, and fails for any name of one of them in the core's PHP; the others run the core's own
 * paths against the installed game with the modules switched off and with their rows gone. Runs after FreshInstallTest
 * for the part that needs the database.
 */
final class ModuleIndependenceTest extends TestCase
{
    /** The modules, their folders and the words only they use. The two lists of bundled modules (packaging) are the one place that names them. */
    private const string WORDS = '/darkhorse|dark_horse|fivesix|five_six|game_dice|game_stones|cedrikspotions|transmutation|DiceGame|StonesGame|StonesState|DarkHorseState|FiveSixGame/i';
    private const array LISTS_OF_BUNDLED_MODULES = ['lib/installer/bundled_modules.php', 'lib/module_manager.php'];

    /** @var list<array<string, mixed>> */
    private array $found = [];

    protected function tearDown(): void
    {
        if ($this->found === []) return;
        db_query('DELETE FROM modules');
        foreach ($this->found as $row) {
            db_query('INSERT INTO modules (' . implode(',', array_map(static fn (string $column): string => "`$column`", array_keys($row))) . ') VALUES ('
                . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
        }
        $this->found = [];
        foreach (['darkhorse', 'game_dice', 'game_stones', 'game_fivesix', 'cedrikspotions'] as $module) resurrection_invalidate_module_runtime($module);
    }

    /** @return list<string> */
    private function coreFiles(string $root): array
    {
        exec('git -C ' . escapeshellarg($root) . ' ls-files -z --cached --others --exclude-standard -- "*.php"', $output, $status);
        self::assertSame(0, $status);
        return array_values(array_filter(explode("\0", implode("\n", $output)), static fn (string $file): bool =>
            $file !== '' && is_file($root . '/' . $file) && !preg_match('#\A(?:modules|tests|vendor|docs|assets)/#', $file)
            && !in_array($file, self::LISTS_OF_BUNDLED_MODULES, true)));
    }

    public function testNoCoreFileNamesTheTavernItsGamesOrThePotionShop(): void
    {
        $root = dirname(__DIR__, 2);
        $named = [];
        $files = $this->coreFiles($root);
        foreach ($files as $file) {
            foreach (\PhpToken::tokenize((string)file_get_contents($root . '/' . $file)) as $token) {
                if ($token->is([T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML])) continue;
                if (preg_match(self::WORDS, $token->text) === 1) { $named[$file][] = $token->text; }
            }
        }
        self::assertSame([], $named, 'A name of one of the five modules in the core\'s code (comments aside)');
        self::assertGreaterThan(300, count($files));
        foreach (['lib/darkhorse_entry.php', 'lib/darkhorse_game.php', 'src/Game/DarkHorseState.php', 'src/Game/FiveSixGame.php',
                  'src/Game/TransmutationState.php', 'src/Game/DiceGame.php', 'src/Game/StonesGame.php', 'src/Game/StonesState.php'] as $moved) {
            self::assertFileDoesNotExist($root . '/' . $moved, $moved);
        }
        // What each one needs is in its own files.
        foreach (['darkhorse/entry.php', 'darkhorse/game.php', 'darkhorse/DarkHorseState.php', 'game_dice/DiceGame.php', 'game_stones/StonesState.php',
                  'game_stones/StonesGame.php', 'game_fivesix/FiveSixGame.php', 'cedrikspotions/TransmutationState.php'] as $own) {
            self::assertFileExists($root . '/modules/' . $own, $own);
        }
    }

    /** The module's own files load from its own folder and from the game's libraries, never from another module's except a game's from the tavern's. */
    public function testTheModulesFilesNeedNothingOfTheCoreThatMovedOut(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['darkhorse', 'game_dice', 'game_stones', 'game_fivesix', 'cedrikspotions'] as $module) {
            $files = array_merge([$root . '/modules/' . $module . '.php'], glob($root . '/modules/' . $module . '/*.php') ?: []);
            foreach ($files as $file) {
                $source = (string)file_get_contents($file);
                self::assertDoesNotMatchRegularExpression('#(?:lib/darkhorse_|src/Game/(?:DarkHorse|FiveSix|Dice|Stones|Transmutation))#', $source, basename($file));
                self::assertDoesNotMatchRegularExpression('/Resurrection\\\\Game\\\\(?:DarkHorseState|FiveSixGame|DiceGame|StonesGame|StonesState|TransmutationState)/', $source, basename($file));
            }
        }
    }

    private function connect(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['constants','datacache','settings','modules','output','translator','sanitize','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil','module_declarations'] as $library) require_once 'lib/' . $library . '.php';
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        $user = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0];
        $user['prefs'] = [];
        $user['loggedin'] = true;
        $GLOBALS['session'] = ['loggedin'=>true, 'user'=>$user, 'bufflist'=>[], 'allowednavs'=>[], 'debug'=>''];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack','blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0=>[],1=>[]];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = 'village.php';
        $GLOBALS['SCRIPT_NAME'] = 'village.php';
        $GLOBALS['companions'] = [];
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => \Resurrection\Security\Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        $this->found = db_query('SELECT * FROM modules');
    }

    /** @return array<string, float|int> the draw's chances by module, for a place, in the order of the module names (the draw's own order is random) */
    private static function chances(string $place): array
    {
        $chances = array_column(module_collect_events($place), 'rawchance', 'modulename');
        ksort($chances);
        return $chances;
    }

    private const array FIVE = ['darkhorse', 'game_dice', 'game_stones', 'game_fivesix', 'cedrikspotions'];

    public function testTheForestsAndTheRoadsEventsDrawWithTheFiveModulesOffOrUninstalled(): void
    {
        $this->connect();
        foreach (['findgold', 'findgem', 'glowingstream', 'fairy', 'foilwench', 'goldmine', 'crazyaudrey'] as $other) activate_module($other);
        $with = self::chances('forest');
        foreach (self::FIVE as $module) db_query('UPDATE modules SET active=0 WHERE modulename=?', true, [$module]);
        $off = self::chances('forest');
        self::assertArrayNotHasKey('darkhorse', $off);
        self::assertSame(array_diff_key($with, ['darkhorse' => 1]), $off, 'Every other event is drawn as it was');
        foreach (self::FIVE as $module) { db_query('DELETE FROM modules WHERE modulename=?', true, [$module]); resurrection_invalidate_module_runtime($module); }
        self::assertSame($off, self::chances('forest'));
        // The game's own reading of a chance is all the core has for the modules that are gone.
        self::assertSame(20.0, resurrection_event_chance('findgold', 'return 20;'));
        self::assertSame(100.0, resurrection_event_chance('darkhorse', 'return 100;'));
    }

    public function testTheBuffListsAndTheCombatContextRunWithTheFiveModulesGone(): void
    {
        $this->connect();
        foreach (self::FIVE as $module) { db_query('DELETE FROM modules WHERE modulename=?', true, [$module]); resurrection_invalidate_module_runtime($module); }
        // The potion shop's buff, left on a player when its module was removed, is read like any other buff.
        $potion = ['name' => '`6Transmutation Sickness', 'rounds' => 3, 'wearoff' => 'You stop puking your guts up.  Literally.', 'atkmod' => .75, 'defmod' => .75,
            'roundmsg' => 'Bits of skin and bone reshape themselves like wax.', 'survivenewday' => 1, 'schema' => 'module-cedrikspotions'];
        self::assertSame(['transmute' => $potion], BuffState::collection(['transmute' => $potion], []));
        self::assertSame(['transmute' => $potion], resurrection_exact_buffs(['transmute' => $potion]));
        self::assertNull(resurrection_exact_buff_owner('transmute'));
        require_once 'lib/specialty_combat.php';
        $GLOBALS['session']['bufflist'] = ['transmute' => $potion];
        $GLOBALS['session']['user']['bufflist'] = '';
        $context = resurrection_combat_context(['module' => '', 'skill' => 0, 'uses' => 0]);
        self::assertSame(64, strlen($context));
        self::assertSame(['transmute'], array_keys($GLOBALS['session']['bufflist']));
    }

    public function testTheModuleHooksAndTheCommentSectionsRunWithTheFiveModulesOff(): void
    {
        $this->connect();
        db_query('UPDATE modules SET active=0 WHERE modulename IN (?,?,?,?,?)', true, self::FIVE);
        foreach (self::FIVE as $module) resurrection_invalidate_module_runtime($module);
        foreach (['forest', 'newday', 'hprecalc', 'darkhorsegame', 'moderate', 'mountfeatures', 'header-inn'] as $hook) {
            $args = modulehook($hook, ['total' => 10, 'extra' => 0, 'features' => []]);
            self::assertIsArray($args, $hook);
        }
        self::assertSame(10, modulehook('hprecalc', ['total' => 10, 'extra' => 0])['total']);
        self::assertArrayNotHasKey('darkhorse', modulehook('moderate', []));
    }
}
