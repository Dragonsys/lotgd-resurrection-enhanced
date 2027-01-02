<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;
use Resurrection\Ui\Art;
use Resurrection\Ui\AssetUrl;
use Resurrection\Ui\UploadedImage;

/**
 * Maintenance task 153 (issue #223): the pictures staff upload in the Village Editor, for a road monster and for a village.
 * An uploaded monster picture is shown first and the order that was there before comes back when it is removed; a village's
 * banner reaches the game through the module's `scene` hook only on that village's page; deleting the monster or the village
 * deletes the file. The pages that take the upload are checked over HTTP in tests/tooling/test_villages_core_http.py. The files
 * are in a folder of the test's own (UploadedImage::setRoot()), removed afterwards. Named to run after FreshInstallTest.
 */
final class ModuleVillagesUploadTest extends TestCase
{
    /** @var list<array<string, mixed>> the monsters as the install left them, put back after a test */
    private array $saved = [];
    private string $dir = '';
    /** @var string the module's row as the test found it: the pictures are kept for the kinds of a module that is on only */
    private string $active = '0';
    /** @var list<int> the villages the test added */
    private array $villages = [];

    public static function setUpBeforeClass(): void
    {
        ob_start();
        foreach (['dbwrapper_pdo','constants','datacache','settings','output','modules','translator','sanitize','http','datetime','e_rand','buffs',
                  'tempstat','holiday_texts','debuglog','addnews','arrayutil','player_mutation','accounts','admin_table'] as $library) require_once 'lib/' . $library . '.php';
        require_once 'lib/installer/bundled_modules.php';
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
        // The folders of the pictures are declared by the module (`upload_kinds`), and the game reads them only while it is on.
        $this->active = (string)db_query('SELECT active FROM modules WHERE modulename=?', true, ['villages'])[0]['active'];
        db_query('UPDATE modules SET active=1 WHERE modulename=?', true, ['villages']);
        resurrection_invalidate_module_runtime('villages');
        self::assertTrue(UploadedImage::available());
        $this->dir = UploadFixtures::folder();
        mkdir($this->dir . '/uploads');
        UploadedImage::setRoot($this->dir . '/uploads');
    }

    protected function tearDown(): void
    {
        UploadedImage::setRoot(null);
        if ($this->dir !== '') UploadFixtures::remove($this->dir);
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) return;
        foreach ($this->villages as $id) db_query('DELETE FROM villages_list WHERE villageid=?', true, [$id]);
        db_query('DELETE FROM villages_monsters');
        foreach ($this->saved as $row) {
            db_query('INSERT INTO villages_monsters (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
        }
        db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$this->active, 'villages']);
        $GLOBALS['module_settings'] = [];
        $GLOBALS['settings'] = null;
        resurrection_invalidate_module_runtime('villages');
    }

    /** Makes a thing's picture the way an upload does: its stored file. @return array{path: string, src: string, width: int, height: int} */
    private function upload(string $kind, int $id, string $shape = UploadedImage::PORTRAIT): array
    {
        $file = UploadFixtures::write($this->dir, "$kind-$id.png", UploadFixtures::png($shape === UploadedImage::BANNER ? 1500 : 300, 400));
        $made = UploadedImage::check($file, $shape);
        self::assertTrue($made['ok'], $made['error'] ?? '');
        self::assertTrue(UploadedImage::put($kind, $id, $made['data']));
        $found = UploadedImage::find($kind, $id);
        self::assertNotNull($found);
        return $found;
    }

    /** @return array<string, mixed> */
    private function monster(string $slug): array
    {
        return db_query('SELECT * FROM villages_monsters WHERE slug=?', true, [$slug])[0];
    }

    /** @return array{src: string, alt: string, width: int, height: int}|null */
    private function portrait(array $foe): ?array
    {
        return Art::foe($foe, 'travel', 'A foe', static fn (array $args): array => villages_dohook_private('creatureportrait', $args));
    }

    /** A village staff added, on: its ID and name. @return array{0: int, 1: string} */
    private function village(string $name): array
    {
        db_query('INSERT INTO villages_list (name,capital,active,author,chat,travel,sort) VALUES (?,0,1,?,1,1,0)', true, [$name, '']);
        $id = (int)db_query('SELECT villageid FROM villages_list WHERE name=?', true, [$name])[0]['villageid'];
        $this->villages[] = $id;
        return [$id, $name];
    }

    public function testAnUploadedRoadMonsterPictureWinsOverTheModulesAndTheTypesAndTheOldOrderReturnsWithoutIt(): void
    {
        $rats = $this->monster('ditch-rats');
        $foe = villages_monster_foe($rats);
        self::assertStringStartsWith('assets/villages/monsters/ditch-rats.webp?v=', $this->portrait($foe)['src'], 'the picture that came with the module');
        self::assertSame('assets/villages/monsters/ditch-rats.webp', villages_monster_picture($rats));
        $own = $this->upload(VILLAGES_UPLOAD_MONSTER, (int)$rats['monsterid']);
        self::assertSame('assets/uploads/villages-monster/' . $rats['monsterid'] . '.webp', villages_monster_picture($rats));
        $answer = villages_dohook_private('creatureportrait', ['creature' => $foe, 'fight' => 'travel', 'type' => 'unknown']);
        self::assertSame('assets/uploads/villages-monster/' . $rats['monsterid'] . '.webp', $answer['src'], 'the hook names the upload');
        $art = $this->portrait($foe);
        self::assertSame($own['src'], $art['src'], 'and the foe card shows it, versioned');
        self::assertSame([600, 657], [$art['width'], $art['height']]);
        // A monster staff added has none of the module's and shows its type's, until it has one of its own.
        $mine = db_query('SELECT * FROM villages_monsters WHERE monsterid=?', true, [villages_monster_save(0,
            villages_monster_clean(['name' => 'Gate Warden', 'weapon' => 'Oak Staff', 'level' => '4', 'type' => 'construct', 'lose' => 'It sits down.', 'win' => '', 'active' => '1']))])[0];
        self::assertStringContainsString('portraits/creature/fallback/construct', (string)$this->portrait(villages_monster_foe($mine))['src']);
        $second = $this->upload(VILLAGES_UPLOAD_MONSTER, (int)$mine['monsterid']);
        self::assertSame($second['src'], $this->portrait(villages_monster_foe($mine))['src']);
        // Without the file, each goes back to what it showed before.
        self::assertTrue(UploadedImage::remove(VILLAGES_UPLOAD_MONSTER, (int)$rats['monsterid']));
        self::assertTrue(UploadedImage::remove(VILLAGES_UPLOAD_MONSTER, (int)$mine['monsterid']));
        self::assertStringStartsWith('assets/villages/monsters/ditch-rats.webp?v=', $this->portrait($foe)['src']);
        self::assertStringContainsString('portraits/creature/fallback/construct', (string)$this->portrait(villages_monster_foe($mine))['src']);
        self::assertArrayNotHasKey('src', villages_dohook_private('creatureportrait', ['creature' => villages_monster_foe($mine), 'type' => 'unknown']));
    }

    public function testDeletingARoadMonsterDeletesItsUploadAndABundledOneKeepsNothing(): void
    {
        $rats = $this->monster('ditch-rats');
        $mine = db_query('SELECT * FROM villages_monsters WHERE monsterid=?', true, [villages_monster_save(0,
            villages_monster_clean(['name' => 'Gate Warden', 'weapon' => 'Oak Staff', 'level' => '4', 'type' => 'construct', 'lose' => 'It sits down.', 'win' => '', 'active' => '1']))])[0];
        foreach ([$rats, $mine] as $row) {
            $this->upload(VILLAGES_UPLOAD_MONSTER, (int)$row['monsterid']);
            $_POST = ['csrf_token' => Csrf::token($_SESSION), 'confirmed' => '1'];
            ob_start();
            villages_monster_delete_page((int)$row['monsterid'], $row);
            ob_end_clean();
            self::assertNull(UploadedImage::find(VILLAGES_UPLOAD_MONSTER, (int)$row['monsterid']), $row['creaturename'] . ': the file is gone with the monster');
        }
        self::assertFileDoesNotExist(UploadedImage::path(VILLAGES_UPLOAD_MONSTER, (int)$rats['monsterid']));
    }

    public function testAVillagesUploadedBannerIsOfferedOnlyOnItsOwnPageAndOnlyWhileItExists(): void
    {
        [$id, $name] = $this->village('Bannerton');
        [$other, $otherName] = $this->village('Bareton');
        self::assertNull(villages_village_banner($id));
        $banner = $this->upload(VILLAGES_UPLOAD_VILLAGE, $id, UploadedImage::BANNER);
        self::assertSame('assets/uploads/villages-village/' . $id . '.webp', villages_village_banner($id));
        $ask = function (string $place, string $script = 'village.php'): array {
            $GLOBALS['session']['user']['location'] = $place;
            return villages_dohook_private('scene', ['script' => $script, 'file' => 'village']);
        };
        $answer = $ask($name);
        self::assertSame(['assets/uploads/villages-village/' . $id . '.webp', 'Bannerton'], [$answer['file'], $answer['alt']]);
        self::assertSame('village', $ask($otherName)['file'], 'a village with no banner keeps the shared scene');
        self::assertSame('village', $ask($name, 'inn.php')['file'], 'only the village page');
        self::assertSame('village', $ask('Nowhere At All')['file'], 'and only a village of the module');
        // The game takes the banner from the module, and from no other.
        $scene = Art::moduleScene($answer['file'], 'villages');
        self::assertNotNull($scene);
        self::assertSame($banner['src'], $scene['src']);
        self::assertSame([1200, 400], [$scene['width'], $scene['height']]);
        self::assertNull(Art::moduleScene($answer['file'], 'darkhorse'));
        // Removing the file ends the offer.
        self::assertTrue(UploadedImage::remove(VILLAGES_UPLOAD_VILLAGE, $id));
        self::assertSame('village', $ask($name)['file']);
        self::assertNull(villages_village_banner($id));
    }

    public function testDeletingAVillageDeletesItsBanner(): void
    {
        [$id, $name] = $this->village('Goneton');
        db_query('UPDATE villages_list SET active=0 WHERE villageid=?', true, [$id]);
        $this->upload(VILLAGES_UPLOAD_VILLAGE, $id, UploadedImage::BANNER);
        $_POST = ['csrf_token' => Csrf::token($_SESSION), 'confirmed' => '1'];
        $row = db_query('SELECT * FROM villages_list WHERE villageid=?', true, [$id])[0];
        ob_start();
        villages_editor_delete($id, $row);
        ob_end_clean();
        self::assertSame([], db_query('SELECT 1 FROM villages_list WHERE villageid=?', true, [$id]));
        self::assertNull(UploadedImage::find(VILLAGES_UPLOAD_VILLAGE, $id), 'the banner went with the village');
    }
}
