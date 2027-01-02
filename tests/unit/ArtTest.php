<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Ui\Art;
use Resurrection\Ui\AssetUrl;
use Resurrection\Ui\ModuleArt;

/**
 * src/Ui/Art.php, the art lookups (Phase 5 task 5, docs/PHASE5-TASK5-IMAGES-20261030.md): the scene each page shows,
 * the portrait each race gets, and the `scene` module hook. Every lookup returns a file that exists, with alt text from
 * the same data, or null.
 *
 * Phase 5 task 12 (docs/PHASE5-TASK12-SCENES-20261105.md) adds the location scenes: each place's page and each bundled
 * module whose pages happen in a place show its scene, the alt text the place's name (the village's and the inn's from
 * their settings, the others translated); unmapped pages and modules the fallback; popups, superuser pages and the
 * drink editor none.
 *
 * Phase 5 task 14 (docs/PHASE5-TASK14-PORTRAITS-20261105.md) adds the foe portraits: a seeded creature's by creatureid,
 * a seeded master's by masterid, the Green Dragon's, a PvP victim's race portrait, and for any other creature the
 * fallback of the type a module names through the `creatureportrait` hook, or the unknown one.
 */
final class ArtTest extends TestCase
{
    private const array NAMES = ['village' => 'Degolburg', 'forest' => 'The Forest', 'fallback' => 'Ye Olde Bank'];

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../src/Ui/Art.php';
    }

    private SceneFiles $files;

    /**
     * The more particular scenes (maintenance task 110's 20, issue #95, the contract board's, task 115, and task 118's six,
     * issue #173) have their art generated and added separately.
     * Every test starts with none of their files there, so the tests that pin the older scenes hold whether or not the
     * art has arrived, and the new tests make the files they need (show()) in the test's own setup. The real files, if
     * any, are put back afterwards (SceneFiles).
     */
    protected function setUp(): void
    {
        $this->files = new SceneFiles(self::newScenes());
        $this->files->setAside();
        // Art lists no module since maintenance task 169 (issue #281): the bundled modules' scenes are what they declare.
        BundledModuleArt::load();
    }

    protected function tearDown(): void
    {
        ModuleArt::clear();
        $this->files->restore();
    }

    /** The English name of every scene: the game's own and the ones the bundled modules name. @return array<string, string> */
    private static function allNames(): array
    {
        return Art::NAMES + BundledModuleArt::names();
    }

    /** Every scene the new mappings can name, sorted. @return list<string> */
    private static function newScenes(): array
    {
        $ops = [];
        foreach (Art::OP_SCENES as $byOp) { $ops = array_merge($ops, array_values($byOp)); }
        $places = [];
        foreach (BundledModuleArt::racePlaces() as $byPage) { $places = array_merge($places, array_values($byPage)); }
        $partners = [];
        foreach (Art::INN_PARTNER_SCENES as $byOp) { $partners = array_merge($partners, array_values($byOp)); }
        $all = array_unique(array_merge(array_values(Art::PAGE_SCENES), array_values(BundledModuleArt::scenes()), array_values(BundledModuleArt::variants()),
            array_keys(Art::STATE_SCENES), array_values(BundledModuleArt::villages()), BundledModuleArt::events(), $places, $ops, $partners));
        sort($all);
        return $all;
    }

    /** Makes the scenes' files (a copy of the fallback's art, 1200x400), as the owner's art would be there. */
    private function show(string ...$scenes): void
    {
        foreach ($scenes as $scene) { $this->files->put($scene); }
    }

    /** The scene file a lookup gave, as the name. */
    private static function shown(?array $scene): ?string
    {
        return $scene === null ? null : basename(explode('?', $scene['src'], 2)[0], '.webp');
    }

    public function testEachMappedPageShowsItsScene(): void
    {
        self::assertSame(['src' => CustomArt::url('assets/custom/scenes/village.webp'), 'alt' => 'Degolburg', 'width' => 1200, 'height' => 400],
            Art::scene('home.php', Art::PLAYER, self::NAMES));
        self::assertSame(['src' => CustomArt::url('assets/custom/scenes/village.webp'), 'alt' => 'Degolburg', 'width' => 1200, 'height' => 400],
            Art::scene('village.php', Art::PLAYER, self::NAMES));
        // The forest's fights are forest.php too; the script is the key, with or without a path.
        self::assertSame(['src' => CustomArt::url('assets/custom/scenes/forest.webp'), 'alt' => 'The Forest', 'width' => 1200, 'height' => 400],
            Art::scene('/game/forest.php', Art::PLAYER, self::NAMES));
    }

    public function testAnUnmappedPlayerPageShowsTheFallback(): void
    {
        // bank.php was the example until Phase 5 task 12 gave the bank its scene; news.php has none.
        self::assertSame(['src' => CustomArt::url('assets/custom/scenes/fallback.webp'), 'alt' => 'Ye Olde Bank', 'width' => 1200, 'height' => 400],
            Art::scene('news.php', Art::PLAYER, self::NAMES));
        self::assertSame(CustomArt::url('assets/custom/scenes/fallback.webp'), Art::scene('runmodule.php', Art::PLAYER, self::NAMES)['src'] ?? null);
    }

    public function testPopupsSuperuserAndOperatorPagesShowNoScene(): void
    {
        foreach ([Art::POPUP, Art::SUPERUSER, Art::OPERATOR] as $kind) {
            self::assertNull(Art::scene('mail.php', $kind, self::NAMES), $kind);
            self::assertNull(Art::scene('village.php', $kind, self::NAMES), $kind);
        }
        // The hook is not even asked there.
        $asked = false;
        self::assertNull(Art::scene('user.php', Art::SUPERUSER, self::NAMES, function (array $args) use (&$asked) {
            $asked = true;
            return ['scene' => 'forest'] + $args;
        }));
        self::assertFalse($asked);
    }

    public function testNoAltTextNoImage(): void
    {
        self::assertNull(Art::scene('news.php', Art::PLAYER, ['fallback' => '  ']));
        self::assertNull(Art::portrait('Elf', ''));
    }

    public function testAModuleNamesItsOwnScene(): void
    {
        $seen = null;
        $hook = function (array $args) use (&$seen) {
            $seen = $args;
            return ['scene' => 'forest', 'alt' => 'The Haunted Glade'] + $args;
        };
        self::assertSame(['src' => CustomArt::url('assets/custom/scenes/forest.webp'), 'alt' => 'The Haunted Glade', 'width' => 1200, 'height' => 400],
            Art::scene('runmodule.php', Art::PLAYER, self::NAMES, $hook));
        self::assertSame(['script' => 'runmodule.php', 'scene' => 'fallback', 'alt' => 'Ye Olde Bank'], $seen);
        // Without its own alt text the scene's name from the page's data is used.
        self::assertSame('Degolburg', Art::scene('news.php', Art::PLAYER, self::NAMES, fn (array $a) => ['scene' => 'village'] + $a)['alt'] ?? null);
        // '' means no scene for the page.
        self::assertNull(Art::scene('village.php', Art::PLAYER, self::NAMES, fn (array $a) => ['scene' => ''] + $a));
        // A scene with no file, or a name that is not a plain file name, is ignored: never a broken URL.
        foreach (['castle', '../ui/tokens', 'Forest', 'forest.svg', 'scenes/forest', ' forest'] as $name) {
            self::assertSame(CustomArt::url('assets/custom/scenes/village.webp'),
                Art::scene('village.php', Art::PLAYER, self::NAMES, fn (array $a) => ['scene' => $name] + $a)['src'] ?? null, $name);
        }
        // A hook that returns nothing useful changes nothing.
        self::assertSame(CustomArt::url('assets/custom/scenes/forest.webp'), Art::scene('forest.php', Art::PLAYER, self::NAMES, fn (array $a) => null)['src'] ?? null);
        self::assertSame(CustomArt::url('assets/custom/scenes/forest.webp'), Art::scene('forest.php', Art::PLAYER, self::NAMES, fn (array $a) => [])['src'] ?? null);
    }

    public function testEachRaceGetsItsPortrait(): void
    {
        foreach (['Human' => 'human', 'Elf' => 'elf', 'Dwarf' => 'dwarf', 'Troll' => 'troll'] as $race => $file) {
            self::assertSame($file, Art::portraitName($race));
            self::assertSame(['src' => CustomArt::url("assets/custom/portraits/race/$file.webp"), 'alt' => $race, 'width' => 1146, 'height' => 1372],
                Art::portrait($race, $race));
        }
        self::assertSame('elf', Art::portraitName(' ELF '));
    }

    public function testAnyOtherRaceIsUnknown(): void
    {
        foreach (['', 'Horrible Gelatinous Blob', 'Gnome', '../human', 'human.svg'] as $race) {
            self::assertSame('unknown', Art::portraitName($race), $race);
        }
        self::assertSame(['src' => CustomArt::url('assets/custom/portraits/race/unknown.webp'), 'alt' => 'Gnome', 'width' => 1146, 'height' => 1372],
            Art::portrait('Gnome', 'Gnome'));
    }

    /** Maintenance task 92 (issue #106): a female character's portrait is her race's female one, a male's is unchanged. */
    public function testAFemaleCharacterGetsTheFemalePortraitOfHerRace(): void
    {
        foreach (['Human' => 'human', 'Elf' => 'elf', 'Dwarf' => 'dwarf', 'Troll' => 'troll'] as $race => $file) {
            self::assertSame(['src' => CustomArt::url("assets/custom/portraits/race/$file-female.webp"), 'alt' => $race] + self::RACE,
                Art::portrait($race, $race, true), $race);
            self::assertSame(['src' => CustomArt::url("assets/custom/portraits/race/$file.webp"), 'alt' => $race] + self::RACE,
                Art::portrait($race, $race, false), $race);
            self::assertSame(Art::portrait($race, $race), Art::portrait($race, $race, false, false), $race);
            self::assertSame(['src' => CustomArt::url("assets/custom/portraits/race/$file.webp"), 'alt' => $race] + self::RACE,
                Art::portrait($race, $race, false, true), $race . ' (a dead male)');
            self::assertFileExists(Art::ASSETS . "/custom/portraits/race/$file-female.webp");
        }
        self::assertSame(CustomArt::url('assets/custom/portraits/race/elf-female.webp'), Art::portrait(' ELF ', 'Elf', true)['src'] ?? null);
        self::assertNull(Art::portrait('Elf', '', true));
    }

    /** A race with no female picture (a module's race, none chosen yet) keeps the picture it had. */
    public function testAFemaleOfARaceWithNoFemalePortraitKeepsTheRacePortrait(): void
    {
        foreach (['Gnome', '', 'Horrible Gelatinous Blob', '../elf', 'elf-female'] as $race) {
            self::assertFileDoesNotExist(Art::ASSETS . '/custom/portraits/race/unknown-female.webp');
            self::assertSame(['src' => CustomArt::url('assets/custom/portraits/race/unknown.webp'), 'alt' => 'Her'] + self::RACE,
                Art::portrait($race, 'Her', true), $race);
        }
    }

    /** A dead woman is a shade, whatever her race; a dead man keeps his race's portrait. */
    public function testADeadFemaleGetsTheFemaleShade(): void
    {
        $shade = ['src' => CustomArt::url('assets/custom/portraits/race/shade-female.webp'), 'alt' => 'Dwarf'] + self::RACE;
        foreach (['Human', 'Elf', 'Dwarf', 'Troll', 'Gnome', ''] as $race) {
            self::assertSame($shade, Art::portrait($race, 'Dwarf', true, true), $race);
            self::assertSame(Art::portrait($race, 'Dwarf', false), Art::portrait($race, 'Dwarf', false, true), $race . ' (a dead male)');
        }
        // Alive again: her race's portrait.
        self::assertSame(CustomArt::url('assets/custom/portraits/race/dwarf-female.webp'), Art::portrait('Dwarf', 'Dwarf', true, false)['src'] ?? null);
        self::assertSame(CustomArt::url('assets/custom/portraits/race/unknown.webp'), Art::portrait('Gnome', 'Gnome', true, false)['src'] ?? null);
        self::assertNull(Art::portrait('Dwarf', ' ', true, true));
    }

    /** The accounts' sex column holds 0 (male) or 1 (female), as a number or its digits. */
    public function testOnlySexOneIsFemale(): void
    {
        foreach ([1, '1'] as $sex) { self::assertTrue(Art::isFemale($sex), var_export($sex, true)); }
        foreach ([0, '0', 2, '2', '', null, true, false, 1.0, '01', ' 1', [1], 'female'] as $sex) {
            self::assertFalse(Art::isFemale($sex), var_export($sex, true));
        }
    }

    public function testEveryFileALookupCanReturnExists(): void
    {
        foreach (array_unique(array_merge(array_values(Art::PLACES), array_values(BundledModuleArt::places()), [Art::FALLBACK])) as $scene) {
            self::assertFileExists(Art::ASSETS . "/scenes/$scene.svg");
        }
        foreach (array_merge(Art::RACES, [Art::UNKNOWN]) as $race) {
            self::assertFileExists(Art::ASSETS . "/portraits/race/$race.svg");
            $svg = (string)file_get_contents(Art::ASSETS . "/portraits/race/$race.svg");
            self::assertStringContainsString('viewBox="0 0 ' . Art::PORTRAIT_SIZE[0] . ' ' . Art::PORTRAIT_SIZE[1] . '"', $svg, $race);
        }
        foreach (glob(Art::ASSETS . '/scenes/*.svg') ?: [] as $file) {
            self::assertStringContainsString('viewBox="0 0 ' . Art::SCENE_SIZE[0] . ' ' . Art::SCENE_SIZE[1] . '"', (string)file_get_contents($file), $file);
        }
    }

    /** Phase 5 task 12: each place's page, its scene and the place's name as alt text. */
    private const array PAGES = [
        'inn.php' => ['inn', "The Boar's Head Inn"], 'bank.php' => ['bank', 'Ye Olde Bank'],
        'weapons.php' => ['weapons', "MightyE's Weaponry"], 'armor.php' => ['armor', 'Pegasus Armor'],
        'healer.php' => ['healer', "Healer's Hut"], 'getready.php' => ['village', 'Degolburg'], 'gardens.php' => ['gardens', 'The Gardens'],
        'rock.php' => ['rock', 'Curious Looking Rock'], 'train.php' => ['train', "Bluspring's Warrior Training"],
        'stables.php' => ['stables', "Merick's Stables"], 'mercenarycamp.php' => ['mercenarycamp', 'Mercenary Camp'],
        'gypsy.php' => ['gypsy', 'Ze Gypsy Tent'], 'lodge.php' => ['lodge', "JCP's Hunter Lodge"],
        'clan.php' => ['clan', 'Clan Halls'], 'graveyard.php' => ['graveyard', 'The Graveyard'],
        'shades.php' => ['shades', 'Land of the Shades'], 'dragon.php' => ['dragon', "The Green Dragon's Lair"],
        'pvp.php' => ['fields', 'The Fields'],
        // Task 5's three, unchanged.
        'home.php' => ['village', 'Degolburg'], 'village.php' => ['village', 'Degolburg'], 'forest.php' => ['forest', 'The Forest'],
    ];

    /** Phase 5 task 12: the bundled modules whose pages happen in a place, and that place's scene. */
    private const array MODULE_SCENES = [
        'cedrikspotions' => 'inn', 'dag' => 'inn', 'drinks' => 'inn',
        'crazyaudrey' => 'village', 'outhouse' => 'forest',
    ];

    /** The other bundled modules: their pages, where they have any, show the fallback. */
    private const array FALLBACK_MODULES = [
        'contracts', 'darkhorse', 'game_dice', 'game_fivesix', 'game_stones', 'fairy', 'findgem', 'findgold', 'foilwench', 'glowingstream',
        'goldmine', 'racedwarf', 'raceelf', 'racetroll', 'specialtydarkarts',
        'specialtythiefskills', 'villages',
    ];

    /** The game's own settings, as a fresh install stores them, or as $changed overrides them. */
    private static function names(array $changed = [], string $title = 'A Page', array $modules = []): \Closure
    {
        $settings = $changed + ['villagename' => 'Degolburg', 'innname' => "The Boar's Head Inn"];
        return static fn (string $scene): string => Art::name($scene,
            static fn (string $setting): string => $settings[$setting] ?? throw new \LogicException("No setting $setting"),
            static fn (string $text): string => $text, $title,
            static fn (string $module, string $setting): mixed => $modules[$module][$setting] ?? null);
    }

    public function testEveryPlacesPageShowsItsSceneNamedForThePlace(): void
    {
        foreach (self::PAGES as $script => [$scene, $alt]) {
            self::assertSame(['src' => CustomArt::url("assets/custom/scenes/$scene.webp"), 'alt' => $alt, 'width' => 1200, 'height' => 400],
                Art::scene($script, Art::PLAYER, self::names()), $script);
            self::assertFileExists(Art::ASSETS . "/scenes/$scene.svg");
        }
        // The names other than the settings' are translated, with the "scenes" schema the caller passes.
        $translated = Art::scene('bank.php', Art::PLAYER, static fn (string $scene): string
            => Art::name($scene, static fn (string $s): string => 'unused', static fn (string $text): string => "[$text]", 'Title'));
        self::assertSame('[Ye Olde Bank]', $translated['alt'] ?? null);
        self::assertSame('[The Forest]', Art::scene('forest.php', Art::PLAYER, static fn (string $scene): string
            => Art::name($scene, static fn (string $s): string => 'unused', static fn (string $text): string => "[$text]", 'Title'))['alt'] ?? null);
    }

    public function testARenamedInnOrVillageGivesTheNewName(): void
    {
        $renamed = self::names(['innname' => 'The Prancing Pony', 'villagename' => 'Bree']);
        self::assertSame('The Prancing Pony', Art::scene('inn.php', Art::PLAYER, $renamed)['alt'] ?? null);
        self::assertSame('Bree', Art::scene('village.php', Art::PLAYER, $renamed)['alt'] ?? null);
        self::assertSame('Bree', Art::scene('home.php', Art::PLAYER, $renamed)['alt'] ?? null);
        // A module page at the inn takes the inn's name too.
        self::assertSame('The Prancing Pony', Art::scene('runmodule.php', Art::PLAYER, $renamed, null, 'drinks')['alt'] ?? null);
        self::assertSame('Bree', Art::scene('runmodule.php', Art::PLAYER, $renamed, null, 'crazyaudrey')['alt'] ?? null);
    }

    public function testEachMappedModuleShowsItsPlacesScene(): void
    {
        $alts = ['inn' => "The Boar's Head Inn", 'village' => 'Degolburg', 'forest' => 'The Forest'];
        foreach (self::MODULE_SCENES as $module => $scene) {
            self::assertSame($scene, Art::place('runmodule.php', $module), $module);
            self::assertSame(['src' => CustomArt::url("assets/custom/scenes/$scene.webp"), 'alt' => $alts[$scene], 'width' => 1200, 'height' => 400],
                Art::scene('runmodule.php', Art::PLAYER, self::names(), null, $module), $module);
        }
        // The drinks bought at the inn show it; the drink editor, an editor page, shows none.
        self::assertSame(CustomArt::url('assets/custom/scenes/inn.webp'), Art::scene('runmodule.php', Art::PLAYER, self::names(), null, 'drinks', ['act' => 'buy', 'id' => '1'])['src'] ?? null);
        self::assertNull(Art::scene('runmodule.php', Art::PLAYER, self::names(), null, 'drinks', ['act' => 'editor', 'admin' => 'true']));
        // The module only counts on runmodule.php.
        self::assertSame(CustomArt::url('assets/custom/scenes/bank.webp'), Art::scene('bank.php', Art::PLAYER, self::names(), null, 'drinks')['src'] ?? null);
        // The `scene` hook is still asked, with the module's scene, and can change it.
        $seen = null;
        self::assertSame(CustomArt::url('assets/custom/scenes/gardens.webp'), Art::scene('runmodule.php', Art::PLAYER, self::names(), function (array $args) use (&$seen) {
            $seen = $args;
            return ['scene' => 'gardens'] + $args;
        }, 'drinks')['src'] ?? null);
        self::assertSame(['script' => 'runmodule.php', 'scene' => 'inn', 'alt' => "The Boar's Head Inn"], $seen);
    }

    public function testAnUnmappedPageOrModuleShowsTheFallbackNamedForThePage(): void
    {
        $fallback = ['src' => CustomArt::url('assets/custom/scenes/fallback.webp'), 'alt' => 'Daily News', 'width' => 1200, 'height' => 400];
        foreach (['news.php', 'list.php', 'hof.php', 'prefs.php', 'bio.php', 'newday.php'] as $script) {
            self::assertSame($fallback, Art::scene($script, Art::PLAYER, self::names([], 'Daily News')), $script);
        }
        foreach (array_merge(self::FALLBACK_MODULES, ['', 'somethirdpartymodule', 'Lovers', 'lovers', 'sethsong', 'cities']) as $module) {
            self::assertSame(Art::FALLBACK, Art::place('runmodule.php', $module), $module);
            self::assertSame($fallback, Art::scene('runmodule.php', Art::PLAYER, self::names([], 'Daily News'), null, $module), $module);
        }
        // Every bundled module is listed once here or in the mapped list: 22.
        self::assertCount(22, array_unique(array_merge(array_keys(self::MODULE_SCENES), self::FALLBACK_MODULES)));
        $bundled = array_map(static fn (string $f): string => basename($f, '.php'), glob(Art::ASSETS . '/../modules/*.php') ?: []);
        sort($bundled);
        $listed = array_merge(array_keys(self::MODULE_SCENES), self::FALLBACK_MODULES);
        sort($listed);
        self::assertSame($bundled, $listed);
    }

    public function testPopupsAndSuperuserPagesShowNoSceneAnywhere(): void
    {
        foreach ([Art::POPUP, Art::SUPERUSER, Art::OPERATOR] as $kind) {
            foreach (array_keys(self::PAGES) as $script) {
                self::assertNull(Art::scene($script, $kind, self::names()), "$kind $script");
            }
            foreach (array_keys(self::MODULE_SCENES) as $module) {
                self::assertNull(Art::scene('runmodule.php', $kind, self::names(), null, $module), "$kind $module");
            }
        }
    }

    /**
     * Maintenance task 110 (issue #95): the 20 more particular scenes, task 115's `contracts`, and task 118's six (issue #173):
     * `travel`, `road`, `bestiarium`, `greatkegs`, `gadrielsweapons` and `bertoldsbestiary`, and task 149's two (issue #241): `motd` and
     * `petition`; and task 163's three (issue #261): `violet`, `seth` and `sethsong`, the inn's barmaid and bard and the bard's song.
     */
    private const array NEW_SCENES = [
        'bartender', 'bertoldsbestiary', 'bestiarium', 'cedrikspotions', 'clanhall', 'contracts', 'crazyaudrey', 'dag', 'darkhorse',
        'gadrielsweapons', 'glorfindal', 'glukmoore', 'greatkegs', 'hof', 'innroom', 'mail', 'mausoleum', 'motd', 'news', 'outhouse', 'petition',
        'qexelcrag', 'ritual', 'road', 'romar', 'seance', 'seth', 'sethsong', 'travel', 'veteransclub', 'violet', 'warriors',
    ];

    public function testTheNewScenesAreEachNamedAndWithNoSvg(): void
    {
        self::assertSame(self::NEW_SCENES, self::newScenes());
        foreach (self::NEW_SCENES as $scene) {
            self::assertNotSame('', self::allNames()[$scene] ?? '', $scene);
            self::assertFileDoesNotExist(Art::ASSETS . "/scenes/$scene.svg");
        }
        // Each scene a state replaces is a scene the game has, and the race villages are one per race module.
        foreach (Art::STATE_SCENES as $scene => $place) { self::assertFileExists(Art::ASSETS . "/scenes/$place.svg", $scene); }
        self::assertSame(['glorfindal', 'glukmoore', 'qexelcrag', 'romar'], array_values(array_intersect(self::NEW_SCENES, array_values(BundledModuleArt::villages()))));
    }

    /** With no file for a new scene, every page keeps the scene it showed before: never a broken image. */
    public function testWithNoFileEveryPageKeepsItsOlderScene(): void
    {
        $pages = [
            ['graveyard.php', ['op' => 'enter'], 'graveyard'], ['graveyard.php', ['op' => 'restore'], 'graveyard'],
            ['graveyard.php', ['op' => 'haunt3'], 'graveyard'], ['graveyard.php', ['op' => 'question'], 'graveyard'],
            ['graveyard.php', ['op' => 'resurrection'], 'graveyard'], ['inn.php', ['op' => 'room'], 'inn'],
            ['inn.php', ['op' => 'bartender', 'act' => 'bribe'], 'inn'], ['gypsy.php', ['op' => 'talk'], 'gypsy'],
            ['news.php', [], 'fallback'], ['hof.php', [], 'fallback'], ['mail.php', [], 'fallback'], ['list.php', [], 'fallback'],
            ['motd.php', [], 'fallback'], ['petition.php', [], 'fallback'],
        ];
        foreach ($pages as [$script, $request, $old]) {
            $scene = Art::scene($script, Art::PLAYER, self::names([], 'The Page'), null, '', $request);
            self::assertSame($old, self::shown($scene), $script . ' ' . json_encode($request));
            self::assertSame(CustomArt::url("assets/custom/scenes/$old.webp"), $scene['src'] ?? null);
            self::assertSame($old, Art::place($script));
        }
        // The fallback keeps the page's own name as its alt text, the others their place's.
        self::assertSame('The Page', Art::scene('news.php', Art::PLAYER, self::names([], 'The Page'))['alt'] ?? null);
        self::assertSame("The Boar's Head Inn", Art::scene('inn.php', Art::PLAYER, self::names(), null, '', ['op' => 'room'])['alt'] ?? null);
        foreach (['darkhorse' => 'fallback', 'game_dice' => 'fallback', 'game_fivesix' => 'fallback', 'game_stones' => 'fallback',
                  'crazyaudrey' => 'village', 'cedrikspotions' => 'inn', 'dag' => 'inn', 'outhouse' => 'forest',
                  'contracts' => 'fallback'] as $module => $old) {
            self::assertSame($old, self::shown(Art::scene('runmodule.php', Art::PLAYER, self::names(), null, $module)), $module);
        }
        // A state the page chose, with no file for it.
        self::assertSame('rock', self::shown(Art::scene('rock.php', Art::PLAYER, self::names(), null, '', [], 'veteransclub')));
        self::assertSame('clan', self::shown(Art::scene('clan.php', Art::PLAYER, self::names(), null, '', [], 'clanhall')));
        foreach (['romar', 'qexelcrag', 'glorfindal', 'glukmoore'] as $village) {
            self::assertSame('village', self::shown(Art::scene('village.php', Art::PLAYER, self::names(), null, '', [], $village)), $village);
        }
    }

    /** A new scene shows only when its own file is there: one file changes one place, not its neighbours. */
    public function testAScenesFileChangesOnlyItsOwnPlace(): void
    {
        $this->show('mausoleum');
        $at = fn (array $request): ?string => self::shown(Art::scene('graveyard.php', Art::PLAYER, self::names(), null, '', $request));
        self::assertSame('mausoleum', $at(['op' => 'enter']));
        self::assertSame('graveyard', $at(['op' => 'question']), 'the ritual has no file yet');
        self::assertSame('graveyard', $at([]));
        self::assertSame('graveyard', Art::place('graveyard.php'));
        $this->show('ritual');
        self::assertSame('ritual', $at(['op' => 'question']));
    }

    public function testTheGraveyardsOpsChooseTheMausoleumTheRitualOrTheGraveyard(): void
    {
        $this->show('mausoleum', 'ritual');
        $expected = ['enter' => 'mausoleum', 'restore' => 'mausoleum', 'haunt' => 'mausoleum', 'haunt2' => 'mausoleum',
            'haunt3' => 'mausoleum', 'question' => 'ritual', 'resurrection' => 'ritual',
            '' => 'graveyard', 'search' => 'graveyard', 'fight' => 'graveyard', 'run' => 'graveyard', 'Enter' => 'graveyard', 'room' => 'graveyard'];
        foreach ($expected as $op => $scene) {
            self::assertSame($scene, self::shown(Art::scene('graveyard.php', Art::PLAYER, self::names(), null, '', ['op' => (string)$op])), "op=$op");
        }
        // A request with no op, or an op that is not a plain string, is the graveyard's own page.
        foreach ([[], ['op' => ['enter']], ['op' => null], ['op' => 1], ['act' => 'enter']] as $request) {
            self::assertSame('graveyard', self::shown(Art::scene('graveyard.php', Art::PLAYER, self::names(), null, '', $request)), json_encode($request));
        }
        self::assertSame('The Mausoleum', Art::scene('graveyard.php', Art::PLAYER, self::names(), null, '', ['op' => 'enter'])['alt'] ?? null);
        self::assertSame('The Ritual of Resurrection', Art::scene('graveyard.php', Art::PLAYER, self::names(), null, '', ['op' => 'resurrection'])['alt'] ?? null);
    }

    public function testTheInnsRoomAndBartenderAndTheGypsysSeanceHaveTheirOwnScenes(): void
    {
        $this->show('innroom', 'bartender', 'seance');
        $at = fn (string $script, array $request): ?string => self::shown(Art::scene($script, Art::PLAYER, self::names(), null, '', $request));
        self::assertSame('innroom', $at('inn.php', ['op' => 'room', 'pay' => '1']));
        self::assertSame('bartender', $at('inn.php', ['op' => 'bartender']));
        foreach (['listupstairs', 'bribe', 'colors', 'specialty'] as $act) {
            self::assertSame('bartender', $at('inn.php', ['op' => 'bartender', 'act' => $act]), $act);
        }
        foreach (['', 'strolldown', 'fleedragon', 'converse', 'Room'] as $op) { self::assertSame('inn', $at('inn.php', ['op' => $op]), "inn op=$op"); }
        self::assertSame('seance', $at('gypsy.php', ['op' => 'talk']));
        foreach (['', 'pay'] as $op) { self::assertSame('gypsy', $at('gypsy.php', ['op' => $op]), "gypsy op=$op"); }
        // An op means nothing on another page.
        self::assertSame('bank', $at('bank.php', ['op' => 'room']));
        self::assertSame('village', $at('village.php', ['op' => 'talk']));
        // The inn's name is still the inn's setting for the plain inn; the room and the bar have their own names.
        self::assertSame('A Room at the Inn', Art::scene('inn.php', Art::PLAYER, self::names(), null, '', ['op' => 'room'])['alt'] ?? null);
        self::assertSame('The Bartender', Art::scene('inn.php', Art::PLAYER, self::names(), null, '', ['op' => 'bartender'])['alt'] ?? null);
    }

    public function testTheNewsTheHallOfFameTheMailTheWarriorsListTheMotdAndThePetitionHaveTheirOwnScenes(): void
    {
        $this->show('news', 'hof', 'mail', 'warriors', 'motd', 'petition');
        $alts = ['news.php' => ['news', 'The Daily News'], 'hof.php' => ['hof', 'The Hall of Fame'],
            'mail.php' => ['mail', 'Ye Olde Poste Office'], 'list.php' => ['warriors', 'Warriors of the Realm'],
            // Maintenance task 149 (issue #241).
            'motd.php' => ['motd', 'The Message of the Day'], 'petition.php' => ['petition', 'The Petition Desk']];
        foreach ($alts as $script => [$scene, $alt]) {
            self::assertSame(['src' => CustomArt::url("assets/custom/scenes/$scene.webp"), 'alt' => $alt, 'width' => 1200, 'height' => 400],
                Art::scene($script, Art::PLAYER, self::names([], 'A Page'), null, '', ['op' => 'anything']), $script);
            foreach ([Art::POPUP, Art::SUPERUSER, Art::OPERATOR] as $kind) { self::assertNull(Art::scene($script, $kind, self::names()), "$kind $script"); }
        }
        // The pages with no scene of their own still show the fallback.
        self::assertSame('fallback', self::shown(Art::scene('prefs.php', Art::PLAYER, self::names())));
    }

    /** Maintenance task 149 (issue #241): every op of the petition page, the F.A.Q. pages included, and of the MoTD keeps its scene. */
    public function testEveryOpOfThePetitionAndMotdPagesKeepsTheirScene(): void
    {
        $this->show('motd', 'petition');
        foreach (['', 'primer', 'faq', 'faq1', 'faq2', 'faq3', 'faqmodules', 'submit'] as $op) {
            self::assertSame('petition', self::shown(Art::scene('petition.php', Art::PLAYER, self::names(), null, '', ['op' => $op])), "petition op=$op");
        }
        foreach (['', 'add', 'addpoll', 'del', 'vote'] as $op) {
            self::assertSame('motd', self::shown(Art::scene('motd.php', Art::PLAYER, self::names(), null, '', ['op' => $op])), "motd op=$op");
        }
        // One file changes one page: with the MoTD's file alone, the petition page still shows the fallback.
        $this->files->restore();
        $this->files->setAside();
        $this->show('motd');
        self::assertSame('fallback', self::shown(Art::scene('petition.php', Art::PLAYER, self::names())));
        self::assertSame('motd', self::shown(Art::scene('motd.php', Art::PLAYER, self::names())));
    }

    /** Maintenance task 115 (issue #39): the contract board's own banner, on every op of its page. */
    public function testTheContractBoardHasItsOwnSceneOnEveryOp(): void
    {
        $board = static fn (array $request, string $kind = Art::PLAYER): ?array
            => Art::scene('runmodule.php', $kind, self::names([], 'The Contract Board'), null, 'contracts', $request);
        // With no file: the fallback, named for the page.
        foreach ([[], ['op' => 'collect'], ['op' => 'anything']] as $request) {
            self::assertSame('fallback', self::shown($board($request)), json_encode($request));
            self::assertSame('The Contract Board', $board($request)['alt'] ?? null);
        }
        $this->show('contracts');
        foreach ([[], ['op' => ''], ['op' => 'collect'], ['op' => 'anything'], ['goal' => 'win']] as $request) {
            self::assertSame(['src' => CustomArt::url('assets/custom/scenes/contracts.webp'), 'alt' => 'The Contract Board',
                'width' => 1200, 'height' => 400], $board($request), json_encode($request));
        }
        // It is the board's alone: another module keeps its own, and the board's name only counts on runmodule.php.
        self::assertSame('fallback', self::shown(Art::scene('runmodule.php', Art::PLAYER, self::names(), null, 'fairy')));
        self::assertSame('inn', self::shown(Art::scene('inn.php', Art::PLAYER, self::names(), null, 'contracts')));
        // No scene in a popup frame or on superuser, editor and operator pages.
        foreach ([Art::POPUP, Art::SUPERUSER, Art::OPERATOR] as $kind) { self::assertNull($board([], $kind), $kind); }
        self::assertSame('The Contract Board', self::allNames()['contracts']);
        self::assertFileDoesNotExist(Art::ASSETS . '/scenes/contracts.svg');
    }

    /**
     * Maintenance task 118 (issue #173): the villages module's pages show the travel banner, and its pages on the road the road's:
     * the road is a state the module's page chooses (resurrection_scene_variant('road')), used only on that module's own page.
     */
    public function testTheVillagesModuleShowsTravelAndItsRoadPagesTheRoad(): void
    {
        $at = fn (string $variant = '', string $module = 'villages', string $script = 'runmodule.php'): ?array
            => Art::scene($script, Art::PLAYER, self::names([], 'Travel'), null, $module, ['op' => 'continue'], $variant);
        // No file: the fallback, named for the page, on the road too.
        self::assertSame('fallback', self::shown($at()));
        self::assertSame('fallback', self::shown($at('road')));
        $this->show('travel');
        self::assertSame(['src' => CustomArt::url('assets/custom/scenes/travel.webp'), 'alt' => 'Travel', 'width' => 1200, 'height' => 400], $at());
        // The road has no file yet: its pages keep the travel banner, never the fallback; so does the tavern found on the road
        // while its own file is missing.
        self::assertSame('travel', self::shown($at('road')));
        self::assertSame('travel', self::shown($at('darkhorse')));
        self::assertSame('fallback', self::shown($at('darkhorse', 'fairy')), 'a module with no scene of its own');
        $this->show('road');
        self::assertSame(['src' => CustomArt::url('assets/custom/scenes/road.webp'), 'alt' => 'The Road', 'width' => 1200, 'height' => 400], $at('road'));
        self::assertSame('travel', self::shown($at('')), 'the list of roads and the confirmation');
        // Only the villages module's page may choose it: not another module's, not a script's, not another scene's name.
        self::assertSame('fallback', self::shown($at('road', 'fairy')));
        self::assertSame('fallback', self::shown($at('road', '')));
        self::assertSame('forest', self::shown($at('road', '', 'forest.php')));
        self::assertSame('forest', self::shown($at('road', 'villages', 'forest.php')));
        foreach (['romar', 'rock', 'forest', 'Road', '../road', 'travel'] as $variant) {
            self::assertSame('travel', self::shown($at($variant)), $variant);
        }
        // The tavern found on the road keeps its own scene.
        $this->show('darkhorse');
        self::assertSame('darkhorse', self::shown($at('darkhorse')));
        // No scene on the module's staff pages (the village editor calls check_su_access()), a popup or an operator page.
        foreach ([Art::POPUP, Art::SUPERUSER, Art::OPERATOR] as $kind) {
            self::assertNull(Art::scene('runmodule.php', $kind, self::names(), null, 'villages', ['op' => 'editor'], 'road'), $kind);
        }
        self::assertSame(['villages' => 'road'], BundledModuleArt::variants());
        self::assertSame('Travel', self::allNames()['travel']);
        self::assertSame('The Road', self::allNames()['road']);
        // The module names the road on every page that is on it, and nowhere else.
        $travel = (string)file_get_contents(Art::ASSETS . '/../modules/villages/travel.php');
        self::assertStringContainsString("resurrection_scene_variant('road')", $travel);
        foreach (['villages_event_entrance', 'villages_event_run', 'villages_event_after', 'villages_continue', 'villages_fight_page',
                  'villages_fight_round'] as $function) {
            self::assertMatchesRegularExpression('/function ' . $function . '\(.*?\n\}\n/s', $travel, $function);
            preg_match('/function ' . $function . '\(.*?\n\}\n/s', $travel, $body);
            self::assertStringContainsString('villages_on_the_road();', $body[0], $function);
        }
        foreach (['villages_travel_list', 'villages_travel_confirm', 'villages_travel_post'] as $function) {
            preg_match('/function ' . $function . '\(.*?\n\}\n/s', $travel, $body);
            self::assertStringNotContainsString('villages_on_the_road', $body[0], $function);
        }
        // The tavern found on the road gives the road back when the player leaves it, as the forest's page gets the forest's.
        $tavern = (string)file_get_contents(Art::ASSETS . '/../modules/darkhorse.php');
        self::assertSame(2, substr_count($tavern, 'resurrection_scene_variant($outside);'));
        self::assertStringNotContainsString("resurrection_scene_variant('');", $tavern);
    }

    /**
     * Maintenance task 118 (issue #173): the pages a race module retitles in its own village have their own banners: the dwarf
     * village's Bestiarium and Great Kegs of Ale, the elf village's Gadriel's Weapons and the human village's Bertold's Bestiary.
     */
    public function testARaceVillagesOwnPlacesAreFoundByPageAndVillage(): void
    {
        $names = ['villages' => 'Romar', 'racedwarf' => 'Qexelcrag', 'raceelf' => 'Glorfindal', 'racetroll' => 'Glukmoore'];
        $of = static fn (string $module): mixed => $names[$module] ?? null;
        $cases = [
            ['Qexelcrag', 'mercenarycamp.php', '', 'bestiarium'], ['Qexelcrag', '/game/mercenarycamp.php', '', 'bestiarium'],
            ['Qexelcrag', 'runmodule.php', 'drinks', 'greatkegs'], ['Glorfindal', 'weapons.php', '', 'gadrielsweapons'],
            ['Romar', 'stables.php', '', 'bertoldsbestiary'],
            // Another page of the village, another village's page, the capital, the troll village (no place of its own).
            ['Qexelcrag', 'weapons.php', '', ''], ['Qexelcrag', 'stables.php', '', ''], ['Qexelcrag', 'runmodule.php', 'fairy', ''],
            ['Qexelcrag', 'runmodule.php', '', ''], ['Qexelcrag', 'runmodule.php', 'racedwarf', ''], ['Qexelcrag', 'drinks.php', '', ''],
            ['Qexelcrag', 'inn.php', 'drinks', ''], ['Glorfindal', 'mercenarycamp.php', '', ''], ['Romar', 'weapons.php', '', ''],
            ['Degolburg', 'mercenarycamp.php', '', ''], ['Degolburg', 'weapons.php', '', ''], ['Degolburg', 'stables.php', '', ''],
            ['Degolburg', 'runmodule.php', 'drinks', ''], ['Glukmoore', 'weapons.php', '', ''], ['Glukmoore', 'stables.php', '', ''],
            ['', 'weapons.php', '', ''], ['qexelcrag', 'mercenarycamp.php', '', ''], [' Romar', 'stables.php', '', ''],
        ];
        foreach ($cases as [$location, $script, $module, $expected]) {
            self::assertSame($expected, Art::racePlace($location, $of, $script, $module), "$location $script $module");
        }
        // A renamed village keeps its places; the old name is no village. A module that is not active gives nothing.
        $renamed = static fn (string $module): mixed => $module === 'racedwarf' ? 'Khazad Dum' : ($names[$module] ?? null);
        self::assertSame('bestiarium', Art::racePlace('Khazad Dum', $renamed, 'mercenarycamp.php'));
        self::assertSame('', Art::racePlace('Qexelcrag', $renamed, 'mercenarycamp.php'));
        self::assertSame('', Art::racePlace('Romar', static fn (string $m): mixed => null, 'stables.php'));
        self::assertSame('', Art::racePlace('Romar', static fn (string $m): mixed => '', 'stables.php'));
        self::assertSame('', Art::racePlace('Romar', static fn (string $m): mixed => ['Romar'], 'stables.php'));
        // The table names only the bundled race modules' places, with a name each and no SVG.
        // Human's village and its stables are the Villages module's since maintenance task 174 (issue #281).
        self::assertSame(['racedwarf', 'raceelf', 'villages'], array_keys(BundledModuleArt::racePlaces()));
        self::assertSame(['bestiarium', 'greatkegs', 'gadrielsweapons', 'bertoldsbestiary'],
            array_merge(...array_map('array_values', array_values(BundledModuleArt::racePlaces()))));
        foreach (['bestiarium' => 'A Bestiarium', 'greatkegs' => 'Great Kegs of Ale', 'gadrielsweapons' => "Gadriel's Weapons",
                  'bertoldsbestiary' => "Bertold's Bestiary"] as $scene => $name) {
            self::assertSame($name, self::allNames()[$scene], $scene);
            self::assertFileDoesNotExist(Art::ASSETS . "/scenes/$scene.svg");
        }
        // They are the pages and titles the modules give in their village, by their hooks (the module's own page is MODULE_SCENES').
        $modules = ['racedwarf' => ['mercenarycamptext', 'drinks-text', 'A Bestiarium', 'Great Kegs of Ale'], 'raceelf' => ['weaponstext', "Gadriel's Weapons"]];
        foreach ($modules as $module => $needles) {
            $code = (string)file_get_contents(Art::ASSETS . "/../modules/$module.php");
            foreach ($needles as $needle) { self::assertStringContainsString($needle, $code, "$module $needle"); }
        }
        // Bertold's stables are the Villages module's: its `stabletext` answer, with the name the art declares.
        self::assertStringContainsString("Bertold's Bestiary", (string)file_get_contents(Art::ASSETS . '/../modules/villages/races.php'));
        self::assertStringContainsString('stabletext', (string)file_get_contents(Art::ASSETS . '/../modules/villages/dohook.php'));
        self::assertSame('greatkegs', BundledModuleArt::scenes()['racedwarf']);
    }

    public function testARaceVillagesOwnPlacesShowTheirScenesOnlyWhileTheirFilesExist(): void
    {
        $at = fn (string $script, string $module, string $variant): ?array
            => Art::scene($script, Art::PLAYER, self::names([], 'The Page'), null, $module, ['act' => 'buy', 'id' => '3'], $variant);
        $pages = [['mercenarycamp.php', '', 'bestiarium', 'mercenarycamp', 'A Bestiarium'], ['runmodule.php', 'drinks', 'greatkegs', 'inn', 'Great Kegs of Ale'],
            ['weapons.php', '', 'gadrielsweapons', 'weapons', "Gadriel's Weapons"], ['stables.php', '', 'bertoldsbestiary', 'stables', "Bertold's Bestiary"]];
        // No file: the scene the page showed before, so a game without the art shows what it showed.
        foreach ($pages as [$script, $module, $variant, $old]) {
            self::assertSame($old, self::shown($at($script, $module, $variant)), $script);
        }
        $this->show('bestiarium', 'greatkegs', 'gadrielsweapons', 'bertoldsbestiary');
        foreach ($pages as [$script, $module, $variant, $old, $alt]) {
            self::assertSame(['src' => CustomArt::url("assets/custom/scenes/$variant.webp"), 'alt' => $alt, 'width' => 1200, 'height' => 400],
                $at($script, $module, $variant), $script);
            // Not in that village (no variant): the page's own scene.
            self::assertSame($old, self::shown($at($script, $module, '')), "$script outside the village");
        }
        // A place's scene counts only on its own page: not on another page, another module's page or the village.
        foreach ([['mercenarycamp.php', '', 'greatkegs', 'mercenarycamp'], ['mercenarycamp.php', '', 'gadrielsweapons', 'mercenarycamp'],
                  ['weapons.php', '', 'bestiarium', 'weapons'], ['stables.php', '', 'gadrielsweapons', 'stables'],
                  ['runmodule.php', 'drinks', 'bertoldsbestiary', 'inn'],
                  ['runmodule.php', 'fairy', 'bertoldsbestiary', 'fallback'], ['inn.php', '', 'greatkegs', 'inn'],
                  ['village.php', '', 'bestiarium', 'village'], ['forest.php', '', 'greatkegs', 'forest']] as [$script, $module, $variant, $scene]) {
            self::assertSame($scene, self::shown($at($script, $module, $variant)), "$script $module $variant");
        }
        // The dwarf village's own page is the kegs', whatever the variant; the others' module pages keep theirs.
        self::assertSame('greatkegs', self::shown($at('runmodule.php', 'racedwarf', '')));
        // A module's own `scene` hook answer still wins, and no popup or staff page has one.
        self::assertSame('forest', self::shown(Art::scene('weapons.php', Art::PLAYER, self::names(), fn (array $a) => ['scene' => 'forest'] + $a, '', [], 'gadrielsweapons')));
        self::assertNull(Art::scene('weapons.php', Art::PLAYER, self::names(), fn (array $a) => ['scene' => ''] + $a, '', [], 'gadrielsweapons'));
        foreach ([Art::POPUP, Art::SUPERUSER, Art::OPERATOR] as $kind) {
            self::assertNull(Art::scene('weapons.php', $kind, self::names(), null, '', [], 'gadrielsweapons'), $kind);
        }
        // The drink editor stays without a scene.
        self::assertNull(Art::scene('runmodule.php', Art::PLAYER, self::names(), null, 'drinks', ['act' => 'editor'], 'greatkegs'));
    }

    /**
     * Maintenance task 163 (issue #261, part of the inn since task 168, issue #281): the inn's visits show who the player is
     * talking to, by the player's sex and the page's op, and never by the names the barmaid and the bard have as settings: a man
     * flirts with the barmaid (violet) and chats with the bard (seth), a woman flirts with the bard and gossips with the barmaid.
     */
    public function testTheInnsVisitsShowTheBarmaidOrTheBardByTheSexAndTheOp(): void
    {
        $at = fn (bool $female, array $request, string $script = 'inn.php', string $module = ''): ?array
            => Art::scene($script, Art::PLAYER, self::names(), null, $module, $request, '', $female);
        $pages = [
            [false, ['op' => 'flirt'], 'violet'],
            [false, ['op' => 'chat'], 'seth'], [false, ['op' => 'chat', 'act' => 'armor'], 'seth'],
            [false, ['op' => 'chat', 'act' => 'sports'], 'seth'],
            [true, ['op' => 'flirt'], 'seth'],
            [true, ['op' => 'chat'], 'violet'], [true, ['op' => 'chat', 'act' => 'gossip'], 'violet'],
            [true, ['op' => 'chat', 'act' => 'fat'], 'violet'],
        ];
        // With no file for either: the inn's scene, never a broken image.
        foreach ($pages as [$female, $request]) { self::assertSame('inn', self::shown($at($female, $request)), json_encode([$female, $request])); }
        $this->show('violet', 'seth');
        foreach ($pages as [$female, $request, $scene]) {
            self::assertSame($scene, self::shown($at($female, $request)), json_encode([$female, $request]));
            self::assertSame(['src' => CustomArt::url("assets/custom/scenes/$scene.webp"), 'alt' => ['violet' => 'The Barmaid', 'seth' => 'The Bard'][$scene],
                'width' => 1200, 'height' => 400], $at($female, $request));
        }
        // An op the inn does not give a person, one that is not a plain string, and the same ops on another page keep the page's scene.
        foreach ([false, true] as $female) {
            self::assertSame('inn', self::shown($at($female, ['op' => 'room'])), 'the room has its own scene, which has no file here');
            foreach ([['op' => 'Chat'], ['op' => ['chat']], ['op' => 1], []] as $request) {
                self::assertSame('inn', self::shown($at($female, $request)), json_encode([$female, $request]));
            }
            self::assertSame('bank', self::shown($at($female, ['op' => 'chat'], 'bank.php')));
            // A module's page with the same ops is not the inn's visit.
            self::assertSame('inn', self::shown($at($female, ['op' => 'chat'], 'runmodule.php', 'drinks')));
            self::assertSame('fallback', self::shown($at($female, ['op' => 'flirt'], 'runmodule.php', 'fairy')));
        }
        // Each file changes only its own person's page: with the barmaid's alone, a man's chat keeps the inn's scene.
        $this->files->restore();
        $this->files->setAside();
        $this->show('violet');
        self::assertSame('violet', self::shown($at(false, ['op' => 'flirt'])));
        self::assertSame('inn', self::shown($at(false, ['op' => 'chat'])));
        self::assertSame('violet', self::shown($at(true, ['op' => 'chat'])));
        self::assertSame('inn', self::shown($at(true, ['op' => 'flirt'])));
        // The scene hook still gets the scene and can change it, and no popup or staff page has one.
        $seen = null;
        self::assertSame('gardens', self::shown(Art::scene('inn.php', Art::PLAYER, self::names(), function (array $args) use (&$seen) {
            $seen = $args;
            return ['scene' => 'gardens'] + $args;
        }, '', ['op' => 'flirt'], '', false)));
        self::assertSame(['script' => 'inn.php', 'scene' => 'violet', 'alt' => 'The Barmaid'], $seen);
        foreach ([Art::POPUP, Art::SUPERUSER, Art::OPERATOR] as $kind) {
            self::assertNull(Art::scene('inn.php', $kind, self::names(), null, '', ['op' => 'flirt'], '', false), $kind);
        }
        self::assertFileDoesNotExist(Art::ASSETS . '/scenes/violet.svg');
    }

    /** Maintenance task 163 (issue #261, the inn's own page since task 168, issue #281): Seth's song has its own scene, for a man and a woman alike. */
    public function testSethsSongHasItsOwnSceneForEveryone(): void
    {
        $at = fn (bool $female): ?array => Art::scene('inn.php', Art::PLAYER, self::names(), null, '', ['op' => 'bard'], '', $female);
        self::assertSame('inn', self::shown($at(false)));
        self::assertSame('inn', self::shown($at(true)));
        $this->show('sethsong');
        foreach ([false, true] as $female) {
            self::assertSame(['src' => CustomArt::url('assets/custom/scenes/sethsong.webp'), 'alt' => "The Bard's Song", 'width' => 1200, 'height' => 400], $at($female));
        }
        // The inn's other pages keep the inn's scene, and a module named sethsong no longer has a page of its own.
        self::assertSame('inn', self::shown(Art::scene('inn.php', Art::PLAYER, self::names(), null, '', ['op' => 'converse'])));
        self::assertSame('fallback', self::shown(Art::scene('runmodule.php', Art::PLAYER, self::names(), null, 'sethsong')));
    }

    public function testTheModulesWithTheirOwnScenes(): void
    {
        $expected = ['darkhorse' => 'darkhorse', 'game_dice' => 'darkhorse', 'game_fivesix' => 'darkhorse', 'game_stones' => 'darkhorse',
            'crazyaudrey' => 'crazyaudrey', 'cedrikspotions' => 'cedrikspotions', 'dag' => 'dag', 'outhouse' => 'outhouse',
            'contracts' => 'contracts', 'villages' => 'travel', 'racedwarf' => 'greatkegs'];
        $this->show(...array_values(array_unique($expected)));
        foreach ($expected as $module => $scene) {
            self::assertSame($scene, self::shown(Art::scene('runmodule.php', Art::PLAYER, self::names(), null, $module)), $module);
        }
        // The others keep theirs: the inn's and the village's modules, and the fallback's.
        foreach (['drinks' => 'inn', 'fairy' => 'fallback', 'raceelf' => 'fallback', '' => 'fallback'] as $module => $scene) {
            self::assertSame($scene, self::shown(Art::scene('runmodule.php', Art::PLAYER, self::names(), null, (string)$module)), $module);
        }
        // A module's name only counts on runmodule.php, and the drink editor stays without a scene.
        self::assertSame('bank', self::shown(Art::scene('bank.php', Art::PLAYER, self::names(), null, 'dag')));
        self::assertNull(Art::scene('runmodule.php', Art::PLAYER, self::names(), null, 'drinks', ['act' => 'editor']));
        // The tavern's alt text is its module's setting, renamed too.
        self::assertSame('The Dark Horse Tavern', Art::scene('runmodule.php', Art::PLAYER, self::names(), null, 'darkhorse')['alt'] ?? null);
        self::assertSame('The Rusty Flagon', Art::scene('runmodule.php', Art::PLAYER,
            self::names([], 'T', ['darkhorse' => ['tavernname' => 'The Rusty Flagon']]), null, 'darkhorse')['alt'] ?? null);
        self::assertSame("Cedrik's Potions", Art::scene('runmodule.php', Art::PLAYER, self::names(), null, 'cedrikspotions')['alt'] ?? null);
    }

    /** The scene a page chose by the player's state counts only on the page whose place it replaces. */
    public function testAStateSceneReplacesOnlyItsOwnPlace(): void
    {
        $this->show('veteransclub', 'clanhall', 'romar');
        $at = fn (string $script, string $variant): ?string => self::shown(Art::scene($script, Art::PLAYER, self::names(), null, '', [], $variant));
        self::assertSame('veteransclub', $at('rock.php', 'veteransclub'));
        self::assertSame('rock', $at('rock.php', ''), 'the plain rock keeps the rock');
        self::assertSame('clanhall', $at('clan.php', 'clanhall'));
        self::assertSame('clan', $at('clan.php', ''), 'the registrar, the applicants and the list keep the Clan Halls');
        self::assertSame('romar', $at('village.php', 'romar'));
        // A name the page may not choose here: another page's, an unknown one, a plain scene's.
        foreach (['veteransclub' => ['inn.php' => 'inn', 'clan.php' => 'clan', 'village.php' => 'village'],
                  'clanhall' => ['rock.php' => 'rock', 'village.php' => 'village'], 'romar' => ['rock.php' => 'rock', 'inn.php' => 'inn', 'clan.php' => 'clan']] as $variant => $pages) {
            foreach ($pages as $script => $scene) { self::assertSame($scene, $at($script, $variant), "$script $variant"); }
        }
        foreach (['forest', 'inn', 'castle', '../rock', 'Rock', 'fallback', 'mausoleum'] as $variant) {
            self::assertSame('rock', $at('rock.php', $variant), $variant);
        }
        self::assertSame("The Veteran's Club", Art::scene('rock.php', Art::PLAYER, self::names(), null, '', [], 'veteransclub')['alt'] ?? null);
        self::assertSame('The Clan Hall', Art::scene('clan.php', Art::PLAYER, self::names(), null, '', [], 'clanhall')['alt'] ?? null);
    }

    /**
     * The tavern is a forest special, which runs inside forest.php (and on the villages module's road inside that module's page): the event
     * names its scene, and every page it draws shows it in place of the page's own, while its file exists. In task 110's first version the
     * scene was chosen by module only, so the tavern in the forest showed the forest's.
     */
    public function testAnEventSceneReplacesWhateverPageTheEventRunsIn(): void
    {
        $at = fn (string $script, string $module = '', string $variant = 'darkhorse'): ?string =>
            self::shown(Art::scene($script, Art::PLAYER, self::names(), null, $module, [], $variant));
        // No file: the scene the page showed, the forest's special in the forest, the road's and the games' pages the fallback.
        self::assertSame('forest', $at('forest.php'));
        self::assertSame('fallback', $at('runmodule.php', 'villages'));
        self::assertSame('fallback', $at('runmodule.php', 'game_stones'));
        $this->show('darkhorse');
        foreach ([['forest.php', ''], ['runmodule.php', 'villages'], ['runmodule.php', 'darkhorse'], ['runmodule.php', 'game_dice'],
                  ['runmodule.php', 'game_fivesix'], ['runmodule.php', 'game_stones']] as [$script, $module]) {
            self::assertSame('darkhorse', $at($script, $module), "$script $module");
        }
        // Only an event's scene does this: the other scenes a page may choose by state keep to their own place, and no
        // other forest special names one.
        foreach (['forest', 'rock', 'veteransclub', 'fallback', '../darkhorse', 'Darkhorse'] as $variant) {
            self::assertSame('forest', $at('forest.php', '', $variant), $variant);
        }
        self::assertSame('forest', $at('forest.php', '', ''));
        self::assertSame('The Dark Horse Tavern', Art::scene('forest.php', Art::PLAYER, self::names(), null, '', [], 'darkhorse')['alt'] ?? null);
        self::assertSame('The Rusty Flagon', Art::scene('forest.php', Art::PLAYER,
            self::names([], 'T', ['darkhorse' => ['tavernname' => 'The Rusty Flagon']]), null, '', [], 'darkhorse')['alt'] ?? null);
        foreach ([Art::POPUP, Art::SUPERUSER, Art::OPERATOR] as $kind) {
            self::assertNull(Art::scene('forest.php', $kind, self::names(), null, '', [], 'darkhorse'), $kind);
        }
        self::assertSame(['darkhorse'], BundledModuleArt::events());
    }

    public function testARaceVillageIsFoundByTheModuleWhoseVillageNameIsTheLocation(): void
    {
        $names = ['villages' => 'Romar', 'racedwarf' => 'Qexelcrag', 'raceelf' => 'Glorfindal', 'racetroll' => 'Glukmoore'];
        $of = static fn (string $module): mixed => $names[$module] ?? null;
        foreach (['Romar' => 'romar', 'Qexelcrag' => 'qexelcrag', 'Glorfindal' => 'glorfindal', 'Glukmoore' => 'glukmoore'] as $location => $scene) {
            self::assertSame($scene, Art::raceVillage($location, $of), $location);
        }
        // The capital, another place, an empty location and a different case are no race village.
        foreach (['Degolburg', "The Boar's Head Inn", '', 'romar', 'ROMAR', ' Romar', 'Romar '] as $location) {
            self::assertSame('', Art::raceVillage($location, $of), $location);
        }
        // Renamed in the module's setting: the village keeps the race's scene under its new name.
        $renamed = ['racedwarf' => 'Khazad Dum'] + $names;
        self::assertSame('qexelcrag', Art::raceVillage('Khazad Dum', static fn (string $m): mixed => $renamed[$m] ?? null));
        self::assertSame('', Art::raceVillage('Qexelcrag', static fn (string $m): mixed => $renamed[$m] ?? null));
        // A module that is not active or has no village name gives nothing, even for an empty location.
        self::assertSame('', Art::raceVillage('Romar', static fn (string $m): mixed => null));
        self::assertSame('', Art::raceVillage('', static fn (string $m): mixed => ''));
        self::assertSame('', Art::raceVillage('Romar', static fn (string $m): mixed => ['Romar']));
        // The names are the modules' own defaults.
        foreach (array_keys(BundledModuleArt::villages()) as $module) {
            // Since maintenance task 142 the setting is made by the race helper from the spec's village label and default; the
            // Villages module, which holds Human's village since task 174, declares its own `villagename` setting.
            $file = (string)file_get_contents(Art::ASSETS . "/../modules/$module.php");
            self::assertTrue(str_contains($file, '"village"=>array("label"=>"Name for the ') || str_contains($file, '"villagename"=>"Name for the '), $module);
        }
        foreach (BundledModuleArt::villages() as $module => $scene) {
            $file = (string)file_get_contents(Art::ASSETS . "/../modules/$module.php");
            self::assertTrue(str_contains($file, '"default"=>"' . self::allNames()[$scene] . '")') || str_contains($file, '|' . self::allNames()[$scene] . '"'), $module);
        }
    }

    public function testARaceVillageSceneIsNamedForTheVillageAsTheModuleSettingGivesIt(): void
    {
        $this->show('romar', 'qexelcrag');
        self::assertSame('Romar', Art::scene('village.php', Art::PLAYER, self::names(), null, '', [], 'romar')['alt'] ?? null);
        $renamed = self::names([], 'T', ['villages' => ['villagename' => 'Port Romar'], 'racedwarf' => ['villagename' => '  ']]);
        self::assertSame('Port Romar', Art::scene('village.php', Art::PLAYER, $renamed, null, '', [], 'romar')['alt'] ?? null);
        // An empty name falls back to the scene's own; the capital's name is never used for a race village.
        self::assertSame('Qexelcrag', Art::scene('village.php', Art::PLAYER, $renamed, null, '', [], 'qexelcrag')['alt'] ?? null);
        self::assertSame('Degolburg', Art::scene('village.php', Art::PLAYER, $renamed)['alt'] ?? null);
    }

    /** The `scene` hook gets the scene that is shown, and what it names still wins. */
    public function testTheHookGetsTheSceneThatIsShown(): void
    {
        $seen = [];
        $hook = function (array $args) use (&$seen) { $seen[] = $args; return $args; };
        Art::scene('graveyard.php', Art::PLAYER, self::names(), $hook, '', ['op' => 'enter']);
        $this->show('mausoleum');
        Art::scene('graveyard.php', Art::PLAYER, self::names(), $hook, '', ['op' => 'enter']);
        self::assertSame([['script' => 'graveyard.php', 'scene' => 'graveyard', 'alt' => 'The Graveyard'],
            ['script' => 'graveyard.php', 'scene' => 'mausoleum', 'alt' => 'The Mausoleum']], $seen);
        self::assertSame('forest', self::shown(Art::scene('graveyard.php', Art::PLAYER, self::names(), fn (array $a) => ['scene' => 'forest'] + $a, '', ['op' => 'enter'])));
        self::assertNull(Art::scene('graveyard.php', Art::PLAYER, self::names(), fn (array $a) => ['scene' => ''] + $a, '', ['op' => 'enter']));
        // A module may name one of the new scenes itself once its file is there.
        $this->show('seance');
        self::assertSame('seance', self::shown(Art::scene('forest.php', Art::PLAYER, self::names(), fn (array $a) => ['scene' => 'seance'] + $a)));
    }

    /** The character panel's icons (Phase 5 task 13): one file per name, the English label it stands beside, lowercased. */
    private const array ICONS = [
        'turns', 'torments', 'spirits', 'attack', 'defense', 'psyche', 'spirit', 'gold', 'favor', 'gems',
        'hitpoints', 'soulpoints', 'experience', 'weapon', 'armor', 'mount', 'buffs', 'companions',
    ];

    public function testEachIconNameGivesItsFileAt16Pixels(): void
    {
        self::assertSame(self::ICONS, Art::ICONS);
        foreach (self::ICONS as $name) {
            self::assertSame(['src' => "assets/icons/$name.svg", 'width' => 16, 'height' => 16], Art::icon($name), $name);
            self::assertFileExists(Art::ASSETS . "/icons/$name.svg");
        }
        // Every file in assets/icons/ is one of them, or a mount category's (mount-<category>, maintenance task 140).
        $files = array_map(static fn (string $f): string => basename($f, '.svg'), glob(Art::ASSETS . '/icons/*') ?: []);
        self::assertContains('mount-horses', $files);
        $files = array_values(array_filter($files, static fn (string $f): bool => !str_starts_with($f, 'mount-')));
        sort($files);
        $names = self::ICONS;
        sort($names);
        self::assertSame($names, $files);
    }

    public function testAnUnknownIconNameGivesNothing(): void
    {
        foreach (['', 'charm', 'Gold', ' gold', 'gold.svg', '../scenes/forest', 'scenes/forest', 'forest', 'elf', 'hp',
            'ICONS', 'gold/', 'unknown', 'fallback'] as $name) {
            self::assertNull(Art::icon($name), $name);
        }
    }

    public function testALabelGivesItsStandardStatsIconName(): void
    {
        foreach (self::ICONS as $name) {
            self::assertSame($name, Art::iconName(ucfirst($name)), $name);
            self::assertSame($name, Art::iconName(" $name "), $name);
            self::assertSame($name, Art::iconName(strtoupper($name)), $name);
        }
        // A module's own label, or one only like a stat's, gives none.
        foreach (['Charm', 'Clan', 'Clan Info', 'Vital Info', 'Ring', 'Hit points', 'Gold pieces', 'HP', 'XP', '', 'Gems!'] as $label) {
            self::assertNull(Art::iconName($label), $label);
        }
    }

    /** The foe portraits (Phase 5 task 14). */
    private const array PORTRAIT = ['width' => 200, 'height' => 240];
    /** The custom race portraits, creature fallbacks and scenes of issue #47's batch 2 (maintenance task 50), at their sizes. */
    private const array RACE = ['width' => 1146, 'height' => 1372];
    private const array FALLBACK = ['width' => 1199, 'height' => 1312];
    /** The custom creature portraits of batch 3 (maintenance task 51): every seeded creature and the Green Dragon. */
    private const array CREATURE = ['width' => 600, 'height' => 657];

    public function testASeededCreatureGetsItsOwnPortrait(): void
    {
        self::assertSame(['src' => CustomArt::url('assets/custom/portraits/creature/1.webp'), 'alt' => 'Thieving Kender'] + self::CREATURE, Art::creature(1, 'Thieving Kender'));
        // By id, as the creatures table gives it (a string) or as an int; the alt text is the name the fight shows.
        self::assertSame(['src' => CustomArt::url('assets/custom/portraits/creature/320.webp'), 'alt' => 'Elite Gypsy Bandit'] + self::CREATURE, Art::creature('320', 'Elite Gypsy Bandit'));
        // A renamed seeded creature keeps its id's portrait; the type a module names is not even asked.
        $asked = false;
        self::assertSame(CustomArt::url('assets/custom/portraits/creature/3.webp'), Art::creature(3, 'Renamed Unicorn', function () use (&$asked) { $asked = true; return 'demon'; })['src'] ?? null);
        self::assertFalse($asked);
        foreach ([1, 135, 219, 320] as $id) { self::assertFileExists(Art::ASSETS . "/portraits/creature/$id.svg"); }
        // No alt text, no image.
        self::assertNull(Art::creature(1, ' '));
    }

    public function testAnUnknownCreatureGetsTheUnknownFallback(): void
    {
        $unknown = ['src' => CustomArt::url('assets/custom/portraits/creature/fallback/unknown.webp'), 'alt' => 'Mystery'] + self::FALLBACK;
        // An editor's creature (an id past the seeds, or one of the seeds' gaps), a module's (no id), the doppelganger.
        foreach ([321, 132, '133', 0, -1, null, '', '01', '1.0', '1 ', 'green-dragon', '../master/1', 1.0, [1], true, '99999999999'] as $id) {
            self::assertSame($unknown, Art::creature($id, 'Mystery'), var_export($id, true));
        }
        self::assertSame($unknown, Art::master(15, 'Mystery'));
        self::assertSame($unknown, Art::master(null, 'Mystery'));
    }

    public function testAModuleNamedTypeGetsItsFallback(): void
    {
        self::assertSame(10, count(Art::CREATURE_TYPES));
        foreach (Art::CREATURE_TYPES as $type) {
            self::assertSame(CustomArt::url("assets/custom/portraits/creature/fallback/$type.webp"), Art::creature(999, 'A thing', fn () => $type)['src'] ?? null, $type);
            self::assertFileExists(Art::ASSETS . "/portraits/creature/fallback/$type.svg");
            self::assertSame($type, Art::creatureType($type));
        }
        // Anything else is unknown: a type that does not exist, another case, a path, not a string.
        foreach (['', 'Beast', 'dog', 'race', 'human', '../race/elf', 'fallback/beast', 'green-dragon', null, 3, ['beast'], false] as $type) {
            self::assertSame(CustomArt::url('assets/custom/portraits/creature/fallback/unknown.webp'), Art::creature(999, 'A thing', fn () => $type)['src'] ?? null, var_export($type, true));
            self::assertSame('unknown', Art::creatureType($type));
        }
        // Through the hook, as the battle screen asks it: the foe, the fight's type, and unknown to change.
        $seen = null;
        $hook = function (array $args) use (&$seen) { $seen = $args; return ['type' => 'undead'] + $args; };
        $foe = ['creaturename' => 'Bone Collector', 'creaturelevel' => 4];
        self::assertSame(['src' => CustomArt::url('assets/custom/portraits/creature/fallback/undead.webp'), 'alt' => 'Bone Collector'] + self::FALLBACK,
            Art::foe($foe, 'forest', 'Bone Collector', $hook));
        self::assertSame(['creature' => $foe, 'fight' => 'forest', 'type' => 'unknown'], $seen);
        // A hook that gives nothing back, or no type, leaves unknown; it is not asked for a seeded creature.
        self::assertSame(CustomArt::url('assets/custom/portraits/creature/fallback/unknown.webp'), Art::foe($foe, 'forest', 'x', fn (array $a) => null)['src'] ?? null);
        self::assertSame(CustomArt::url('assets/custom/portraits/creature/fallback/unknown.webp'), Art::foe($foe, 'forest', 'x', fn (array $a) => $a)['src'] ?? null);
        $seen = null;
        self::assertSame(CustomArt::url('assets/custom/portraits/creature/9.webp'), Art::foe(['creatureid' => '9'] + $foe, 'graveyard', 'x', $hook)['src'] ?? null);
        self::assertNull($seen);
    }

    public function testAMasterGetsItsOwnPortrait(): void
    {
        // Maintenance task 49 (issue #47): each seeded master's portrait is the owner's own art, a WebP at its own size,
        // in place of the SVG, which stays as it was.
        for ($id = 1; $id <= 14; $id++) {
            self::assertSame(['src' => CustomArt::url("assets/custom/portraits/master/$id.webp"), 'alt' => 'Master', 'width' => 1254, 'height' => 1254],
                Art::master($id, 'Master'), (string)$id);
            self::assertFileExists(Art::ASSETS . "/portraits/master/$id.svg");
        }
        // A training fight's foe is the master with that id, not the creature: the two tables share their ids.
        self::assertSame(CustomArt::url('assets/custom/portraits/master/1.webp'), Art::foe(['creatureid' => '1', 'creaturename' => 'Mireraband'], 'train', 'Mireraband')['src'] ?? null);
        self::assertSame(CustomArt::url('assets/custom/portraits/creature/1.webp'), Art::foe(['creatureid' => '1', 'creaturename' => 'Thieving Kender'], 'forest', 'Thieving Kender')['src'] ?? null);
    }

    /**
     * Maintenance task 49: a file in assets/custom/, the same folder and name as an SVG, WebP before PNG, is shown in its
     * place at its own size; without one the SVG is shown at its viewBox size; a name that is not plain finds neither.
     */
    public function testTheOwnersArtReplacesAnSvgOneFileAtATime(): void
    {
        // Since batch 3 (maintenance task 51) every seeded creature has its custom file, so the test makes a creature of
        // its own: an SVG for id 999998, then a PNG and a WebP beside it in assets/custom/, all removed after.
        $id = 999998;
        $svg = Art::ASSETS . "/portraits/creature/$id.svg";
        $folder = Art::ASSETS . '/' . Art::CUSTOM . '/portraits/creature';
        $png = "$folder/$id.png";
        $webp = "$folder/$id.webp";
        foreach ([$svg, $png, $webp] as $file) { self::assertFileDoesNotExist($file); }
        try {
            copy(Art::ASSETS . '/portraits/creature/1.svg', $svg);
            // Without a custom file, the SVG at its viewBox size.
            self::assertSame(['src' => "assets/portraits/creature/$id.svg", 'alt' => 'Gypsy Bandit'] + self::PORTRAIT, Art::creature($id, 'Gypsy Bandit'));
            // A PNG 3 wide and 2 high (the smallest file getimagesize() reads).
            file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAMAAAACCAYAAACddGYaAAAAEklEQVR4nGNgYGD4z8DAwMDAAAAOAAEJ0gXyAAAAAElFTkSuQmCC'));
            self::assertSame(['src' => CustomArt::url("assets/custom/portraits/creature/$id.png"), 'alt' => 'Gypsy Bandit', 'width' => 3, 'height' => 2], Art::creature($id, 'Gypsy Bandit'));
            // A WebP wins over a PNG; one that cannot be read keeps the portrait's size rather than breaking the page.
            file_put_contents($webp, 'not an image');
            self::assertSame(['src' => CustomArt::url("assets/custom/portraits/creature/$id.webp"), 'alt' => 'Gypsy Bandit'] + self::PORTRAIT, Art::creature($id, 'Gypsy Bandit'));
            // Every other creature keeps its own file.
            self::assertSame(['src' => CustomArt::url('assets/custom/portraits/creature/2.webp'), 'alt' => 'Rude Student'] + self::CREATURE, Art::creature(2, 'Rude Student'));
            unlink($png);
            unlink($webp);
            self::assertSame("assets/portraits/creature/$id.svg", Art::creature($id, 'Gypsy Bandit')['src'] ?? null);
        } finally {
            foreach ([$svg, $png, $webp] as $file) { if (is_file($file)) { unlink($file); } }
        }
        // With neither, the unknown fallback.
        self::assertSame(CustomArt::url('assets/custom/portraits/creature/fallback/unknown.webp'), Art::creature($id, 'Gypsy Bandit')['src'] ?? null);
    }

    public function testTheGreenDragonGetsItsPortrait(): void
    {
        $dragon = ['src' => CustomArt::url('assets/custom/portraits/creature/green-dragon.webp'), 'alt' => 'The Green Dragon'] + self::CREATURE;
        self::assertSame($dragon, Art::dragon('The Green Dragon'));
        self::assertSame($dragon, Art::foe(['creaturename' => '`@The Green Dragon`0', 'type' => 'dragon'], 'dragon', 'The Green Dragon'));
        self::assertNull(Art::dragon(''));
    }

    public function testAPvpVictimGetsTheirRacePortrait(): void
    {
        self::assertSame(['src' => CustomArt::url('assets/custom/portraits/race/elf.webp'), 'alt' => 'Violet'] + self::RACE,
            Art::foe(['creatureid' => 1, 'race' => 'Elf', 'creaturename' => 'Violet'], 'pvp', 'Violet'));
        self::assertSame(CustomArt::url('assets/custom/portraits/race/unknown.webp'), Art::foe(['race' => 'Gnome'], 'pvp', 'Gnome Player')['src'] ?? null);
        self::assertSame(CustomArt::url('assets/custom/portraits/race/unknown.webp'), Art::foe([], 'pvp', 'No Race')['src'] ?? null);
    }

    /** Maintenance task 92 (issue #106): a female PvP victim's card shows her race's female portrait. */
    public function testAFemalePvpVictimGetsTheFemalePortrait(): void
    {
        self::assertSame(['src' => CustomArt::url('assets/custom/portraits/race/elf-female.webp'), 'alt' => 'Violet'] + self::RACE,
            Art::foe(['race' => 'Elf', 'sex' => 1, 'creaturename' => 'Violet'], 'pvp', 'Violet'));
        self::assertSame(['src' => CustomArt::url('assets/custom/portraits/race/elf-female.webp'), 'alt' => 'Violet'] + self::RACE,
            Art::foe(['race' => 'Elf', 'sex' => '1'], 'pvp', 'Violet'));
        foreach ([0, '0', null] as $sex) {
            self::assertSame(CustomArt::url('assets/custom/portraits/race/elf.webp'), Art::foe(['race' => 'Elf', 'sex' => $sex], 'pvp', 'Violet')['src'] ?? null);
        }
        self::assertSame(CustomArt::url('assets/custom/portraits/race/elf.webp'), Art::foe(['race' => 'Elf'], 'pvp', 'Violet')['src'] ?? null);
        self::assertSame(CustomArt::url('assets/custom/portraits/race/unknown.webp'), Art::foe(['race' => 'Gnome', 'sex' => 1], 'pvp', 'Gnome')['src'] ?? null);
        // Only a PvP victim's portrait follows a sex: a creature's does not.
        self::assertSame(CustomArt::url('assets/custom/portraits/creature/1.webp'), Art::foe(['creatureid' => 1, 'sex' => 1], 'forest', 'Thieving Kender')['src'] ?? null);
    }

    /**
     * Maintenance task 92 (issue #106): a custom file replaced under the same name gets a new URL, so a browser or a CDN
     * that kept the old file fetches the new one (the male elf's portrait was replaced and the host's cache went on serving
     * the old picture for hours). The version is ?v= and the first 12 hex characters of the SHA-256 of the file's bytes: the
     * same bytes keep the URL (and the cached copy), other bytes change it, and an SVG keeps its plain URL. The file is read
     * once per request (AssetUrl), so a new request is a reset.
     */
    public function testAReplacedCustomFileGetsANewUrlAndAnUnchangedOneKeepsIt(): void
    {
        $id = 999997;
        $svg = Art::ASSETS . "/portraits/creature/$id.svg";
        $webp = Art::ASSETS . '/' . Art::CUSTOM . "/portraits/creature/$id.webp";
        foreach ([$svg, $webp] as $file) { self::assertFileDoesNotExist($file); }
        $version = static fn (string $bytes): string => "assets/custom/portraits/creature/$id.webp?v=" . substr(hash('sha256', $bytes), 0, 12);
        $src = static function () use ($id): ?string { AssetUrl::reset(); return Art::creature($id, 'Gypsy Bandit')['src'] ?? null; };
        try {
            copy(Art::ASSETS . '/portraits/creature/1.svg', $svg);
            // The SVG has no version.
            self::assertSame("assets/portraits/creature/$id.svg", $src());
            file_put_contents($webp, 'the first picture');
            $first = $src();
            self::assertSame($version('the first picture'), $first);
            // The next request, the same bytes: the same URL.
            self::assertSame($first, $src());
            // The file is replaced under the same name: another URL.
            file_put_contents($webp, 'the second picture');
            $second = $src();
            self::assertSame($version('the second picture'), $second);
            self::assertNotSame($first, $second);
            // Within one request the file is read once.
            file_put_contents($webp, 'the third picture');
            self::assertSame($second, Art::creature($id, 'Gypsy Bandit')['src'] ?? null);
            self::assertSame($version('the third picture'), $src());
        } finally {
            foreach ([$svg, $webp] as $file) { if (is_file($file)) { unlink($file); } }
            AssetUrl::reset();
        }
    }

    /**
     * Maintenance task 92 (issue #106): every custom art URL the lookups give (a scene, a hero's and a foe's portrait) carries
     * the version of the file it names, at the file's own size, and the plain SVGs (the icons) are as before.
     */
    public function testEveryCustomUrlCarriesTheVersionOfItsFile(): void
    {
        AssetUrl::reset();
        $found = [
            Art::scene('village.php', Art::PLAYER, self::NAMES)['src'] ?? null,
            Art::portrait('Elf', 'Elf')['src'] ?? null,
            Art::portrait('Elf', 'Elf', true)['src'] ?? null,
            Art::portrait('Elf', 'Elf', true, true)['src'] ?? null,
            Art::creature(1, 'Thieving Kender')['src'] ?? null,
            Art::master(1, 'Mireraband')['src'] ?? null,
            Art::dragon('The Green Dragon')['src'] ?? null,
        ];
        foreach ($found as $src) {
            self::assertIsString($src);
            self::assertSame(1, preg_match('#\A(assets/custom/[a-z0-9/-]+\.webp)\?v=([0-9a-f]{12})\z#', $src, $m), (string)$src);
            self::assertSame(substr(hash_file('sha256', Art::ASSETS . '/' . substr($m[1], strlen('assets/'))), 0, 12), $m[2], $src);
        }
        self::assertSame(['assets/custom/portraits/race/elf.webp', 'assets/custom/portraits/race/elf-female.webp', 'assets/custom/portraits/race/shade-female.webp'],
            array_map(static fn (string $src): string => explode('?', $src)[0], array_slice($found, 1, 3)));
        self::assertSame(['src' => 'assets/icons/gold.svg', 'width' => 16, 'height' => 16], Art::icon('gold'));
    }

    /**
     * Maintenance task 140 (issue #216): the mounts' portraits. The owner's art for them (assets/custom/portraits/mount/)
     * has not arrived, so each test starts with none there (a folder that is, is put aside and back) and makes the files it needs.
     */
    private const array MOUNT_SIZE = ['width' => 200, 'height' => 240];
    private const string MOUNT_CUSTOM = Art::ASSETS . '/custom/portraits/mount';
    private ?string $mountAside = null;
    /** @var list<string> */
    private array $made = [];

    private function mountsAside(): void
    {
        if (is_dir(self::MOUNT_CUSTOM)) {
            $this->mountAside = self::MOUNT_CUSTOM . '.aside' . bin2hex(random_bytes(4));
            rename(self::MOUNT_CUSTOM, $this->mountAside);
        }
    }

    private function mountsBack(): void
    {
        foreach (array_reverse($this->made) as $path) { is_dir($path) ? @rmdir($path) : @unlink($path); }
        $this->made = [];
        if ($this->mountAside !== null) { rename($this->mountAside, self::MOUNT_CUSTOM); $this->mountAside = null; }
    }

    /** A valid WebP of the owner's art, copied to $to (under assets/custom/portraits/mount/). */
    private function customMount(string $to): void
    {
        $path = self::MOUNT_CUSTOM . '/' . $to;
        $new = [];
        for ($dir = dirname($path); !is_dir($dir); $dir = dirname($dir)) { $new[] = $dir; }
        foreach (array_reverse($new) as $dir) { mkdir($dir); $this->made[] = $dir; }
        copy(Art::ASSETS . '/custom/portraits/race/unknown.webp', $path);
        $this->made[] = $path;
    }

    public function testABundledMountGetsItsOwnPortrait(): void
    {
        $this->mountsAside();
        try {
            $asked = false;
            $module = function (array $mount) use (&$asked) { $asked = true; return ''; };
            foreach ([1 => 'Pony', 2 => 'Gelding', 3 => 'Stallion'] as $id => $name) {
                self::assertFileExists(Art::ASSETS . "/portraits/mount/$id.svg");
                // By id as the mounts table gives it (a string) or as an int; the category does not matter to a mount's own file.
                foreach ([$id, (string)$id] as $key) {
                    self::assertSame(['src' => "assets/portraits/mount/$id.svg", 'alt' => $name] + self::MOUNT_SIZE,
                        Art::mount(['mountid' => $key, 'mountcategory' => 'Camels'], $name, $module), "$name $key");
                }
            }
            // The module is not even asked for a mount with a file of its own.
            self::assertFalse($asked);
            self::assertSame('assets/portraits/mount/1.svg', Art::mount(['mountid' => 1], 'Pony')['src'] ?? null);
        } finally {
            $this->mountsBack();
        }
    }

    public function testTheOwnersFileReplacesTheMountsSvgAndTheFallbacksOne(): void
    {
        $this->mountsAside();
        try {
            $this->customMount('1.webp');
            $this->customMount('77.webp');
            $this->customMount('fallback/horses.webp');
            $own = Art::mount(['mountid' => 1, 'mountcategory' => 'Horses'], 'Pony');
            self::assertSame(CustomArt::url('assets/custom/portraits/mount/1.webp'), $own['src'] ?? null);
            self::assertSame([1146, 1372], [$own['width'] ?? null, $own['height'] ?? null]);
            // Another mount keeps its svg; a mount added in the editor can have a file by its id too.
            self::assertSame('assets/portraits/mount/2.svg', Art::mount(['mountid' => 2], 'Gelding')['src'] ?? null);
            self::assertSame(CustomArt::url('assets/custom/portraits/mount/77.webp'), Art::mount(['mountid' => 77, 'mountcategory' => 'Camels'], 'Dune')['src'] ?? null);
            // The category's fallback: the owner's file, in place of the svg.
            self::assertSame(CustomArt::url('assets/custom/portraits/mount/fallback/horses.webp'), Art::mount(['mountid' => 78, 'mountcategory' => 'Horses'], 'Dun')['src'] ?? null);
        } finally {
            $this->mountsBack();
        }
    }

    public function testAMountWithNoPortraitGetsTheFallbackOfItsCategory(): void
    {
        $this->mountsAside();
        try {
            $horses = ['src' => 'assets/portraits/mount/fallback/horses.svg', 'alt' => 'Dapple'] + self::MOUNT_SIZE;
            // The category as the editor stores it: any case, any spacing, any punctuation between its words.
            foreach (['Horses', 'horses', ' HORSES ', "\tHorses\n", '-Horses-', '../Horses', 'Horses!'] as $category) {
                self::assertSame($horses, Art::mount(['mountid' => 99, 'mountcategory' => $category], 'Dapple'), var_export($category, true));
            }
            // Without an id of its own, or with an id past the three.
            foreach ([99, '99', 0, null, '', '01', 'x', 3.0, [3], -1] as $id) {
                $mount = ['mountid' => $id, 'mountcategory' => 'Horses'];
                self::assertSame($horses, Art::mount($mount, 'Dapple'), var_export($id, true));
            }
            self::assertSame($horses, Art::mount(['mountcategory' => 'Horses'], 'Dapple'));
            self::assertFileExists(Art::ASSETS . '/portraits/mount/fallback/horses.svg');
        } finally {
            $this->mountsBack();
        }
    }

    public function testAMountOfAnyOtherCategoryGetsTheUnknownMount(): void
    {
        $this->mountsAside();
        try {
            $unknown = ['src' => 'assets/portraits/mount/fallback/unknown.svg', 'alt' => 'Mystery'] + self::MOUNT_SIZE;
            self::assertFileExists(Art::ASSETS . '/portraits/mount/fallback/unknown.svg');
            foreach (['Camels', 'Horses and Ponies', 'Unknown', '', ' ', '***', 'Pferde', "\0", str_repeat('a', 300), null, 5, ['Horses'], true] as $category) {
                self::assertSame($unknown, Art::mount(['mountid' => 99, 'mountcategory' => $category], 'Mystery'), var_export($category, true));
            }
            // A row with nothing in it, as a module's mount may be.
            self::assertSame($unknown, Art::mount([], 'Mystery'));
        } finally {
            $this->mountsBack();
        }
    }

    /**
     * The Mount row's icon (maintenance task 140, issue #216): the category's icon where there is one (Horses), the plain
     * mount icon for any other category, none or anything that is not text, at the icons' size. The owner's own file for
     * a category (assets/custom/icons/mount-<category>.webp) replaces it.
     */
    public function testAMountCategoryGivesItsIconOrThePlainMountIcon(): void
    {
        $horses = ['src' => 'assets/icons/mount-horses.svg', 'width' => 16, 'height' => 16];
        $plain = ['src' => 'assets/icons/mount.svg', 'width' => 16, 'height' => 16];
        self::assertFileExists(Art::ASSETS . '/icons/mount-horses.svg');
        self::assertSame($plain, Art::icon('mount'));
        foreach (['Horses', 'horses', ' HORSES ', '-Horses-', 'Horses!', "\tHorses\n"] as $category) {
            self::assertSame($horses, Art::mountIcon($category), var_export($category, true));
        }
        foreach (['Camels', 'Horses and Ponies', 'Fixture', '', ' ', '***', "\0", '../horses/..x', null, 5, 1.5, ['Horses'], true, false] as $category) {
            self::assertSame($plain, Art::mountIcon($category), var_export($category, true));
        }
        // The owner's own icon for a category, then for the plain one, as for every other icon.
        $made = [];
        try {
            $dir = Art::ASSETS . '/custom/icons';
            if (!is_dir($dir)) { mkdir($dir); $made[] = $dir; }
            foreach (['mount-camels.webp', 'mount.webp'] as $file) {
                copy(Art::ASSETS . '/custom/portraits/race/unknown.webp', "$dir/$file");
                $made[] = "$dir/$file";
            }
            self::assertSame(['src' => CustomArt::url('assets/custom/icons/mount-camels.webp'), 'width' => 16, 'height' => 16], Art::mountIcon('Camels'));
            self::assertSame(['src' => CustomArt::url('assets/custom/icons/mount.webp'), 'width' => 16, 'height' => 16], Art::mountIcon('Pferde'));
            self::assertSame($horses, Art::mountIcon('Horses'));
        } finally {
            foreach (array_reverse($made) as $path) { is_dir($path) ? @rmdir($path) : @unlink($path); }
        }
    }

    public function testNoAltTextNoMountImage(): void
    {
        self::assertNull(Art::mount(['mountid' => 1, 'mountcategory' => 'Horses'], ''));
        self::assertNull(Art::mount(['mountid' => 1, 'mountcategory' => 'Horses'], " \t"));
        self::assertNull(Art::mount([], ''));
    }

    public function testAModuleNamesTheFileOfAMountWithNoPortraitOfItsOwn(): void
    {
        $this->mountsAside();
        $folder = Art::ASSETS . '/mounttest140' . bin2hex(random_bytes(4));
        mkdir($folder);
        try {
            $image = imagecreatetruecolor(100, 120);
            ob_start();
            imagepng($image);
            file_put_contents($folder . '/camel.png', (string)ob_get_clean());
            file_put_contents($folder . '/bad.png', 'not an image');
            $path = 'assets/' . basename($folder) . '/camel.png';
            $asked = [];
            $module = function (array $mount) use ($path, &$asked) {
                $asked[] = $mount['mountname'] ?? null;
                return ($mount['mountname'] ?? '') === 'Dune' ? $path : '';
            };
            $camel = Art::mount(['mountid' => 50, 'mountname' => 'Dune', 'mountcategory' => 'Camels'], 'Dune', $module);
            self::assertNotNull($camel);
            self::assertStringStartsWith($path . '?v=', $camel['src']);
            self::assertSame(['Dune', 100, 120], [$camel['alt'], $camel['width'], $camel['height']]);
            // The module wins over the category's picture, and not over the mount's own file.
            self::assertStringStartsWith($path . '?v=', Art::mount(['mountid' => 51, 'mountname' => 'Dune', 'mountcategory' => 'Horses'], 'Dune', $module)['src'] ?? '');
            self::assertSame('assets/portraits/mount/3.svg', Art::mount(['mountid' => 3, 'mountname' => 'Dune'], 'Dune', $module)['src'] ?? null);
            self::assertSame(['Dune', 'Dune'], $asked);
            // Another mount, a path that is no portrait, and an answer that is no path: the category's, then the unknown one.
            $other = Art::mount(['mountid' => 52, 'mountname' => 'Dapple', 'mountcategory' => 'Horses'], 'Dapple', $module);
            self::assertSame('assets/portraits/mount/fallback/horses.svg', $other['src'] ?? null);
            foreach (['assets/' . basename($folder) . '/bad.png', 'assets/' . basename($folder) . '/missing.png', 'assets/../composer.json',
                '/etc/passwd', 'https://example.com/a.png', 'assets/portraits/mount/1.svg', '', null, ['x'], 5] as $answer) {
                $bad = fn (array $mount) => $answer;
                self::assertSame('assets/portraits/mount/fallback/horses.svg', Art::mount(['mountid' => 53, 'mountcategory' => 'Horses'], 'Dapple', $bad)['src'] ?? null, var_export($answer, true));
                self::assertSame('assets/portraits/mount/fallback/unknown.svg', Art::mount(['mountid' => 53, 'mountcategory' => 'Camels'], 'Dapple', $bad)['src'] ?? null, var_export($answer, true));
            }
        } finally {
            foreach (glob($folder . '/*') ?: [] as $file) { unlink($file); }
            rmdir($folder);
            $this->mountsBack();
        }
    }
}
