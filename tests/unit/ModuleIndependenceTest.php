<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\BuffState;

require_once __DIR__ . '/../../lib/dbwrapper_pdo.php';
require_once __DIR__ . '/../../modules/specialtydarkarts/DarkArtsBuffState.php';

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
    /**
     * The two specialty modules (maintenance task 171, issue #281): their names, classes, codes and the ids of their buffs and
     * companion. The game's own specialty, Mystical Powers, is no module and is not on this list.
     */
    private const string SPECIALTY_WORDS = '/specialtydarkarts|specialtythiefskills|DarkArts|ThievingBuff|ThiefSkills|SkeletonCompanion|skeleton_warrior|Dark Arts|Thieving Skills|\A([\'"])(?:DA|TS|da[0-9]|ts[0-9])\1\z/';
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

    /** Dark Arts and Thieving Skills are true modules: nothing of the game's names them, their codes, their buffs or their companion. */
    public function testNoCoreFileNamesTheDarkArtsOrTheThievingSkillsModules(): void
    {
        $root = dirname(__DIR__, 2);
        $named = [];
        foreach ($this->coreFiles($root) as $file) {
            foreach (\PhpToken::tokenize((string)file_get_contents($root . '/' . $file)) as $token) {
                if ($token->is([T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML])) continue;
                if (preg_match(self::SPECIALTY_WORDS, $token->text) === 1) { $named[$file][] = $token->text; }
            }
        }
        self::assertSame([], $named, 'A name, code, buff id or companion of Dark Arts or Thieving Skills in the core\'s code (comments aside)');
        foreach (['src/Game/SkeletonCompanionState.php'] as $moved) self::assertFileDoesNotExist($root . '/' . $moved, $moved);
        foreach (['specialtydarkarts/DarkArtsBuffState.php', 'specialtydarkarts/SkeletonCompanionState.php', 'specialtythiefskills/ThievingBuffState.php'] as $own) {
            self::assertFileExists($root . '/modules/' . $own, $own);
        }
        // The game's own specialty has no module any more: nothing of it is left in modules/ or on the bundled lists.
        self::assertFileDoesNotExist($root . '/modules/specialtymysticpower.php');
        require_once $root . '/lib/installer/bundled_modules.php';
        self::assertNotContains('specialtymysticpower', resurrection_bundled_modules());
        // The two modules need nothing of the core that is theirs only through a name: their files load from their own folder.
        foreach (['specialtydarkarts', 'specialtythiefskills'] as $module) {
            foreach (array_merge([$root . '/modules/' . $module . '.php'], glob($root . '/modules/' . $module . '/*.php') ?: []) as $file) {
                self::assertDoesNotMatchRegularExpression('#src/Game/(?:SkeletonCompanionState|SpecialtyBuffState)#', (string)file_get_contents($file), basename($file));
            }
        }
    }

    /**
     * Dag's bounty table, the villages module's travel page and its road fight's type are declared by their modules (maintenance task
     * 173, issue #281; `reset_tables`, `event_links` and `fight_types`), and the game's uninstall question names neither module: no core
     * file names Dag, a bounty, the villages module's address or the type `travel` for a fight that a module left behind (comments
     * aside). The game's own `travel` fight shape (`ForestCombatState`, the road's specialty forms) was part 4d's (task 175: see
     * testNoCoreFileNamesTheVillagesUploadFoldersOrTheRoadTypeAnywhere()). The module manager and the bundled-module lists are read
     * too: they held the last two.
     */
    public function testNoCoreFileNamesDagsBountiesTheVillagesTravelPageOrItsFightType(): void
    {
        $root = dirname(__DIR__, 2);
        $files = array_merge($this->coreFiles($root), ['lib/module_manager.php']);
        $named = [];
        foreach ($files as $file) {
            foreach (\PhpToken::tokenize((string)file_get_contents($root . '/' . $file)) as $token) {
                if ($token->is([T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML])) continue;
                if (preg_match('/\bbount(?:y|ies)\b|\bDag\b/i', $token->text) === 1
                    || preg_match('/module=villages|\bRESURRECTION_MODULE_FIGHT_TYPES\b|\bRESURRECTION_RESET_MODULE_TABLES\b/', $token->text) === 1) {
                    $named[$file][] = $token->text;
                }
            }
        }
        // The one word left is the staff permission's own description of what it lets a staff member edit (outside this task's ties).
        self::assertSame(['lib/user_editor.php' => ["'Accounts and bans and titles; the ban from moderation; the bounty and drink editors'"]], $named);
        // The two files that held the fight type and the event address no longer name the type `travel` as a string of their own.
        foreach (['lib/module_fights.php', 'lib/event_security.php', 'lib/game_reset.php', 'lib/module_manager.php'] as $file) {
            foreach (\PhpToken::tokenize((string)file_get_contents($root . '/' . $file)) as $token) {
                if ($token->is([T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML])) continue;
                self::assertDoesNotMatchRegularExpression('/\A([\'"])travel\1\z/', $token->text, $file);
            }
        }
        // What they name is the module's own, in its own files.
        self::assertMatchesRegularExpression('/"reset_tables"=>array\("bounty"\)/', (string)file_get_contents($root . '/modules/dag.php'));
        foreach (['"fight_types"=>array("travel")', '"event_links"=>array("travel")', 'function villages_eventlink(', 'function villages_uninstalllosses('] as $own) {
            self::assertStringContainsString($own, (string)file_get_contents($root . '/modules/villages.php'));
        }
        self::assertStringContainsString('function dag_uninstalllosses(', (string)file_get_contents($root . '/modules/dag.php'));
    }

    /**
     * The Villages module's two upload folders and its road's fight type are the module's own declarations (maintenance task
     * 175, issue #281; `upload_kinds` and `fight_types`): no core file names either folder, the constants the module keeps them in,
     * or the type `travel` as a string of its own, in any of the core's code (comments aside). The one `'travel'` left is the name
     * of a hook of 1.1.2's (`travel`), which the race helper drops from a race module that registered it, and the address
     * `travel.php?` in the secured events' list is the game's reserved address for the travel event type, 1.1.2's own type.
     */
    public function testNoCoreFileNamesTheVillagesUploadFoldersOrTheRoadTypeAnywhere(): void
    {
        $root = dirname(__DIR__, 2);
        $named = [];
        foreach (array_merge($this->coreFiles($root), ['lib/module_manager.php']) as $file) {
            foreach (\PhpToken::tokenize((string)file_get_contents($root . '/' . $file)) as $token) {
                if ($token->is([T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML])) continue;
                if (preg_match('/villages-(?:monster|village)|VILLAGES_UPLOAD|\A([\'"])travel\1\z/', $token->text) === 1) { $named[$file][] = $token->text; }
            }
        }
        self::assertSame(['lib/race_helper.php' => ["'travel'"]], $named);
        // The module declares what the game reads from it, and keeps the constants for its own editors.
        $villages = (string)file_get_contents($root . '/modules/villages.php');
        self::assertStringContainsString('"fight_types"=>array("travel")', $villages);
        self::assertStringContainsString('"upload_kinds"=>array("villages-monster", "villages-village")', $villages);
        self::assertStringContainsString("const VILLAGES_UPLOAD_MONSTER = 'villages-monster';", (string)file_get_contents($root . '/modules/villages/functions.php'));
        // The game keeps its own three kinds and no more; the shape of a module's is checked before any of them is used.
        self::assertSame(['creature', 'master', 'mount'], \Resurrection\Game\ModuleDeclaration::CORE_UPLOAD_KINDS);
        self::assertSame(['forest', 'dragon', 'train', 'graveyard', 'pvp'], \Resurrection\Game\ModuleDeclaration::CORE_FIGHT_TYPES);
    }

    /**
     * Human is the game's own race and the three other races are modules (maintenance task 174, issue #281): no core file
     * names the Elf, the Dwarf or the Troll module, the Villages module's functions, Romar, Bertold or Gadriel (comments
     * aside). The one allowance is the translation namespace Human's text keeps, `module-racehuman`, so translations carry on.
     * The module manager's uninstall steps and the bundled-module lists name the bundled modules until part 5 (they are left
     * out of this scan, as in the tests before it); the module that was Human is gone from both.
     */
    public function testNoCoreFileNamesARaceModuleTheVillagesModulesFunctionsOrGadriel(): void
    {
        $root = dirname(__DIR__, 2);
        $named = [];
        foreach ($this->coreFiles($root) as $file) {
            // The upgrade steps and the installer's seed rows are the record of what a game held before; they name what they move.
            if (str_starts_with($file, 'upgrades/') || $file === 'lib/installer/installer_sqlstatements.php') continue;
            foreach (\PhpToken::tokenize((string)file_get_contents($root . '/' . $file)) as $token) {
                if ($token->is([T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML])) continue;
                if (preg_match('/race(?:human|elf|dwarf|troll)|\bGadriel\b|\bRomar\b|Bertold|\bvillages_[a-z_]+\b|\bmodule=villages\b/i', $token->text) === 1
                    && !in_array($token->text, ["'module-racehuman'", '"module-racehuman"'], true)) {
                    $named[$file][] = $token->text;
                }
            }
        }
        self::assertSame(['lib/race_human.php' => ["'Romar'"]], $named, 'A race module, a Villages function or Gadriel named in the core\'s code (comments aside)');
        // Human is in no list of bundled modules, and its module file is gone; the module that brings its village is the Villages module's.
        self::assertFileDoesNotExist($root . '/modules/racehuman.php');
        require_once $root . '/lib/installer/bundled_modules.php';
        self::assertNotContains('racehuman', resurrection_bundled_modules());
        self::assertArrayNotHasKey('racehuman', resurrection_bundled_module_versions());
        self::assertFileExists($root . '/modules/villages/races.php');
        // Gadriel's lines are the Elf module's own declaration.
        self::assertStringContainsString('"master_texts"=>', (string)file_get_contents($root . '/modules/raceelf.php'));
        self::assertStringContainsString('Gadriel the Elven Ranger', (string)file_get_contents($root . '/modules/raceelf.php'));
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

    private const array TWO = ['specialtydarkarts', 'specialtythiefskills'];

    /**
     * The specialty paths with the two specialty modules taken away: what is offered, what a stored specialty needs at the new
     * day, the names and colours the pages ask for, the combat skills, and the buffs and companion the modules left behind. A
     * player whose specialty module is off or gone cannot use the specialty, so the new day's specialty page asks them to
     * choose again (my decision of 2026-12-31).
     */
    private function assertTheSpecialtyPathsRunWithoutTheModules(): void
    {
        require_once 'lib/specialty_onboarding.php';
        require_once 'lib/specialty_combat.php';
        require_once 'lib/dragon_points.php';
        // Only the game's own specialty is offered, by the 1.1.2 page for a game with no specialty module.
        $choices = resurrection_specialty_choices();
        self::assertSame(['MP' => ''], $choices);
        self::assertTrue(resurrection_specialty_only_core($choices));
        self::assertSame(['MP' => ['skill' => 0, 'uses' => 0]], resurrection_specialty_preferences($choices));
        self::assertSame('Mystical Powers', resurrection_specialty_label('MP'));
        // The names and colours every page asks for are the game's own for its own specialty and nothing for the others.
        self::assertSame(['MP'], array_keys(modulehook('specialtynames', [])));
        self::assertArrayHasKey('MP', modulehook('specialtycolor', []));
        self::assertArrayNotHasKey('DA', modulehook('specialtycolor', []));
        // A stored specialty is accepted whether or not its module is there, and a value no choice could have stored is not.
        foreach (['MP', 'DA', 'TS', 'Wizardry'] as $code) self::assertTrue(resurrection_specialty_known($code), $code);
        foreach (['', 'D4', "DA\n", 'A', str_repeat('A', 11), null, 5, ['DA']] as $code) self::assertFalse(resurrection_specialty_known($code), var_export($code, true));
        // The new day goes on for a player who has the game's own specialty; one who has the specialty of a module that is
        // gone has none the game can use, so the daily reset waits for the specialty page, as it waits for a first choice.
        $row = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0];
        $row['lastnewday'] = '';
        $user = $row;
        $user['dragonpoints'] = [];
        $user['race'] = 'Human';
        $user['loggedin'] = true;
        $GLOBALS['baseaccount'] = $row;
        $GLOBALS['companions'] = [];
        $GLOBALS['session']['user'] = ['specialty' => 'MP'] + $user;
        self::assertFalse(resurrection_specialty_missing());
        resurrection_newday_validate();
        self::assertSame('MP', $GLOBALS['session']['user']['specialty']);
        foreach (['DA', 'TS', 'D4', ''] as $code) {
            $GLOBALS['session']['user'] = ['specialty' => $code] + $user;
            self::assertTrue(resurrection_specialty_missing(), $code);
            try { resurrection_newday_validate(); self::fail("The specialty $code, which no choice offers, was accepted."); }
            catch (\DomainException $refusal) { self::assertSame('Incomplete onboarding.', $refusal->getMessage(), $code); }
            self::assertSame($code, $GLOBALS['session']['user']['specialty'], 'the check changes nothing');
        }
        // The skills of the game's own specialty are checked as the modules' were: whole numbers up to 999999999.
        foreach (['mysticskill', 'mysticuses'] as $column) {
            foreach ([-1, 1000000000, 'lots'] as $bad) {
                $GLOBALS['session']['user'] = [$column => $bad, 'specialty' => 'MP'] + $user;
                try { resurrection_newday_validate(); self::fail("$column $bad accepted"); }
                catch (\DomainException) { self::assertTrue(true); }
            }
        }
        // Combat offers no skills for a specialty whose module is not there: resurrection_combat_specialty() finds the player's
        // specialty among these choices (locked, as the skill forms read them) and refuses, as for any specialty it cannot serve.
        self::assertSame(['MP' => ''], resurrection_specialty_choices(true));
        // The buffs and the companion the modules left behind, as the modules wrote them, stop nothing.
        $buff = (new \ReflectionClassConstant(\Modules\SpecialtyDarkArts\DarkArtsBuffState::class, 'SHAPES'))->getValue()['da3'];
        self::assertSame(['da3' => $buff], BuffState::collection(['da3' => $buff], []));
        $skeleton = ['name' => '`4Skeleton Warrior', 'hitpoints' => 43.0, 'maxhitpoints' => 43.0, 'attack' => 26.5, 'defense' => 14.5,
            'dyingtext' => '`$Your skeleton warrior crumbles to dust.`n', 'abilities' => ['fight' => true], 'ignorelimit' => true];
        self::assertSame(['skeleton_warrior'], array_keys(\Resurrection\Game\CompanionState::collection(['skeleton_warrior' => $skeleton])));
    }

    public function testTheSpecialtyPathsRunWithTheTwoSpecialtyModulesOff(): void
    {
        $this->connect();
        activate_module('specialtydarkarts');
        activate_module('specialtythiefskills');
        self::assertSame(['DA', 'MP', 'TS'], array_keys(resurrection_specialty_choices()), 'On, they are offered, in the order of their codes');
        db_query('UPDATE modules SET active=0 WHERE modulename IN (?,?)', true, self::TWO);
        foreach (self::TWO as $module) resurrection_invalidate_module_runtime($module);
        $this->assertTheSpecialtyPathsRunWithoutTheModules();
        // Off, the module still names its specialty for the pages that show it.
        self::assertSame('Dark Arts', resurrection_specialty_label('DA'));
        self::assertSame('specialtydarkarts', resurrection_exact_buff_owner('da3'));
    }

    public function testTheSpecialtyPathsRunWithTheTwoSpecialtyModulesUninstalled(): void
    {
        $this->connect();
        foreach (self::TWO as $module) { db_query('DELETE FROM modules WHERE modulename=?', true, [$module]); resurrection_invalidate_module_runtime($module); }
        $this->assertTheSpecialtyPathsRunWithoutTheModules();
        self::assertSame('DA', resurrection_specialty_label('DA'));
        self::assertNull(resurrection_exact_buff_owner('da3'));
        self::assertNull(resurrection_exact_buff_owner('ts3'));
        self::assertNull(resurrection_exact_companion_owner('skeleton_warrior'));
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
