<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Http\SettingDescriptor;

/**
 * Seth the Bard's songs and the visits with Violet and Seth are part of the inn (Maintenance task 168, issue #281;
 * docs/MAINT168-20261230.md). They were the bundled modules `sethsong` and `lovers`, and the inn depends on them, so the
 * game has neither module: no file, no registry entry, no uninstall step, no installed row. The nine song settings are
 * game settings with the module's defaults, checked before a song is sung, and a married player's charm still falls at
 * the new day and a partner can still leave. The pages' own behaviour is in tests/tooling/test_web_application.py
 * (test_sethsong_all_configured_effects_http, test_lovers_alternative_choices_daily_authority_http, the New Day tests) and
 * the step that carries an old game over in UpgradeTest.
 *
 * Its name sorts after FreshInstallTest's, because it reads the installed database FreshInstallTest leaves.
 */
final class InnBardAndLoversTest extends TestCase
{
    /** The nine settings and the default each had as the module's setting. */
    private const array BARD = ['bardvisits' => '1', 'bardhpgain' => '20', 'bardburphploss' => '10', 'bardstringhploss' => '20',
        'bardmingold' => '10', 'bardmaxgold' => '50', 'bardgoldloss' => '5', 'bardmingems' => '1', 'bardmaxgems' => '1'];

    public static function setUpBeforeClass(): void
    {
        ob_start();
        foreach (['dbwrapper_pdo', 'constants', 'datacache', 'settings', 'output', 'modules', 'translator', 'sanitize', 'http', 'datetime',
                  'e_rand', 'buffs', 'tempstat', 'holiday_texts', 'debuglog', 'addnews', 'arrayutil', 'player_mutation', 'accounts',
                  'game_settings', 'configuration_descriptors', 'typed_editor', 'module_manager', 'inn_bard', 'inn_lovers'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        require_once 'lib/installer/bundled_modules.php';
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
        // The libraries were loaded inside a function, so their file-level variables are not the game's globals.
        // 'notranslate' keeps translate() from loading a language (the LANGUAGE constant stays undefined).
        $GLOBALS['translation_namespace'] = 'notranslate';
        $GLOBALS['translation_namespace_stack'] = [];
        $GLOBALS['REQUEST_URI'] = '/inn.php';
        $GLOBALS['output'] = '';
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = null;
        unset($GLOBALS['session']['user']);
        parent::tearDown();
    }

    public function testNeitherIsAModuleAnyMore(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['sethsong', 'lovers'] as $module) {
            self::assertFileDoesNotExist("$root/modules/$module.php", $module);
            self::assertDirectoryDoesNotExist("$root/modules/$module", $module);
            self::assertNotContains($module, resurrection_bundled_modules(), $module);
            self::assertArrayNotHasKey($module, resurrection_bundled_module_versions(), $module);
            self::assertNotContains($module, resurrection_recommended_modules(), $module);
            self::assertArrayNotHasKey($module, RESURRECTION_MODULE_UNINSTALL_STEPS, $module);
            foreach (RESURRECTION_INSTALL_MODULE_TABLES as $table) {
                self::assertSame([], db_query('SELECT modulename FROM ' . db_identifier($table) . ' WHERE modulename=?', true, [$module]), "$module in $table");
            }
        }
        // The bundled set is every file of modules/ (the 23 since Mystical Powers became the game's own), and the fresh install holds exactly those modules.
        $files = array_map(static fn (string $file): string => basename($file, '.php'), glob("$root/modules/*.php") ?: []);
        sort($files);
        $bundled = resurrection_bundled_modules();
        sort($bundled);
        self::assertCount(23, $bundled);
        self::assertSame($files, $bundled);
        self::assertSame($bundled, array_column(db_query('SELECT modulename FROM modules ORDER BY modulename'), 'modulename'));
    }

    public function testTheSongSettingsAreGameSettingsWithTheModulesDefaults(): void
    {
        $defaults = resurrection_core_defaults();
        $declared = SettingDescriptor::declare(resurrection_core_layout());
        foreach (self::BARD as $setting => $default) {
            self::assertSame($default, $defaults[$setting] ?? null, $setting);
            self::assertArrayHasKey($setting, $declared, $setting);
            self::assertSame($default, db_query('SELECT value FROM settings WHERE setting=?', true, [$setting])[0]['value'] ?? null, $setting . ' as the fresh install stores it');
        }
        // A lowest above its highest is refused when the settings are saved, as the module's own form refused it.
        $pairs = resurrection_settings_pairs('core');
        self::assertContains(['bardmingold', 'bardmaxgold'], $pairs);
        self::assertContains(['bardmingems', 'bardmaxgems'], $pairs);
        self::assertSame([], resurrection_settings_pairs('sethsong'));
    }

    public function testASongIsRefusedForASettingItCannotUse(): void
    {
        $values = array_map('intval', self::BARD);
        $GLOBALS['settings'] = self::BARD;
        self::assertEqualsCanonicalizing($values, resurrection_bard_settings());
        self::assertEqualsCanonicalizing($values, resurrection_bard_settings(true), 'the locked read of the stored rows gives the same');
        foreach ([['bardburphploss', '101'], ['bardstringhploss', '101'], ['bardhpgain', '101'], ['bardvisits', '-1'], ['bardgoldloss', 'lots'],
                  ['bardmaxgems', '1.5'], ['bardmingold', '51'], ['bardmingems', '2']] as [$setting, $value]) {
            $GLOBALS['settings'] = [$setting => $value] + self::BARD;
            try {
                resurrection_bard_settings();
                self::fail("$setting $value was accepted");
            } catch (\DomainException) {
                self::assertTrue(true);
            }
        }
        // The same check with the rows read and locked from the database, for the song inside the player's transaction.
        db_query("UPDATE settings SET value='60' WHERE setting='bardmingold'");
        try {
            resurrection_bard_settings(true);
            self::fail('a lowest gold above the highest was accepted');
        } catch (\DomainException) {
            self::assertTrue(true);
        } finally {
            db_query("UPDATE settings SET value='10' WHERE setting='bardmingold'");
        }
        self::assertEqualsCanonicalizing($values, resurrection_bard_settings(true));
        // The count of songs heard today must be a whole number too.
        $GLOBALS['settings'] = self::BARD;
        foreach (['0', 3, '12'] as $heard) {
            $GLOBALS['session']['user']['seenbard'] = $heard;
            self::assertEqualsCanonicalizing($values, resurrection_bard_validate_state(), (string)$heard);
        }
        foreach (['x', '-1', '1.5', '', null, 2.0, 2147483647] as $heard) {
            $GLOBALS['session']['user']['seenbard'] = $heard;
            try {
                resurrection_bard_validate_state();
                self::fail(var_export($heard, true) . ' was accepted as the count of songs');
            } catch (\DomainException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAMarriedPlayersCharmFallsAtTheNewDayAndAPartnerCanLeave(): void
    {
        $id = (int)db_query('SELECT acctid FROM accounts ORDER BY acctid LIMIT 1')[0]['acctid'];
        $before = (int)db_query('SELECT COALESCE(MAX(newsid), 0) AS n FROM news')[0]['n'];
        $player = static fn (int $married, int $charm): array => ['acctid' => $id, 'name' => 'Tester', 'sex' => 0, 'superuser' => 0, 'marriedto' => $married,
            'dragonkills' => 0, 'charm' => $charm, 'location' => 'Degolburg'];
        try {
            // Married, and charm to spare: one point goes (no dragon killed: the loss is 1), nothing else changes.
            $GLOBALS['output'] = '';
            $GLOBALS['session']['user'] = $player(INT_MAX, 10);
            resurrection_lovers_new_day();
            self::assertSame(9, (int)$GLOBALS['session']['user']['charm']);
            self::assertSame(INT_MAX, (int)$GLOBALS['session']['user']['marriedto']);
            self::assertStringContainsString('you let yourself go a little today', $GLOBALS['output']);
            self::assertSame($before, (int)db_query('SELECT COALESCE(MAX(newsid), 0) AS n FROM news')[0]['n'], 'no news yet');
            // Married and no charm left: the partner leaves, the charm is 0, the player is unmarried, and the realm hears of it.
            $GLOBALS['output'] = '';
            $GLOBALS['session']['user'] = $player(INT_MAX, 1);
            resurrection_lovers_new_day();
            self::assertSame(0, (int)$GLOBALS['session']['user']['charm']);
            self::assertSame(0, (int)$GLOBALS['session']['user']['marriedto']);
            self::assertStringContainsString('I find that I\'m simply no longer attracted to you', $GLOBALS['output']);
            self::assertSame(1, (int)db_query('SELECT COUNT(*) AS n FROM news WHERE newsid>? AND accountid=? AND newstext LIKE ?', true, [$before, $id, '%to pursue%'])[0]['n']);
            // A player who is not married to the barmaid or the bard keeps their charm, and nothing is said.
            $GLOBALS['output'] = '';
            $GLOBALS['session']['user'] = $player(0, 10);
            resurrection_lovers_new_day();
            self::assertSame([10, 0, ''], [(int)$GLOBALS['session']['user']['charm'], (int)$GLOBALS['session']['user']['marriedto'], $GLOBALS['output']]);
        } finally {
            db_query('DELETE FROM news WHERE newsid>? AND accountid=?', true, [$before, $id]);
        }
    }
}
