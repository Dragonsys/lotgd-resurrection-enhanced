<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Http\SettingDescriptor;

/**
 * What Game Settings shows and what a save of it stores (Maintenance task 12; docs/MAINT12-20261202.md). A setting with no
 * stored row shows the default the game's own code reads it with (resurrection_core_defaults()), not the smallest value
 * its declaration allows; every value a fresh install stores is shown exactly as stored; a save goes on only with the
 * values the operator changed from what the form showed; and the village's and the inn's names hold no more than a stored
 * location. The web side, the staff member's own path through the page, is tests/tooling/test_game_settings_http.py.
 *
 * Its name sorts after FreshInstallTest's, because one test reads the installed database FreshInstallTest leaves.
 */
final class GameSettingsDefaultsTest extends TestCase
{
    /**
     * Where code reads a setting with a default other than the one Game Settings shows, which is then the fresh install's
     * value: setting => the other defaults read (resurrection_core_defaults()'s docblock names each reader).
     */
    private const array DISAGREE = [
        'gameadminemail' => ['postmaster@localhost'],
        'daysperday' => ['2'],
        'allowclans' => ['0'],
        'barkeep' => ['`)Cedrik'],
        'serverlanguages' => ['en,English,de,Deutsch,fr,Français,dk,Danish,es,Español,it,Italian'],
    ];

    /**
     * The settings no getsetting() call reads with a default of its own: the value read when no row is stored, and where:
     * file => the read, as it stands in that file.
     */
    private const array READ_ELSEWHERE = [
        'serverurl' => ['', ['lib/server_url.php' => "if (!isset(\$settings['serverurl'])) return null;"]],
        'sourceurl' => ['https://github.com/Dragonsys/lotgd-resurrection-enhanced', [
            'lib/source_link.php' => "if (!isset(\$settings['sourceurl'])) return RESURRECTION_SOURCE_URL;"]],
        'update_check' => ['1', ['lib/update_check.php' => "return resurrection_update_check_setting('update_check') !== '0';"]],
        // Maintenance task 57: the compatible list's download, on only with '1' (lib/compatible_list_update.php).
        'modlist_update' => ['0', ['lib/compatible_list_update.php' => "return resurrection_compatible_list_setting('modlist_update') === '1';"]],
        // Maintenance task 161: the Modules page's download of enhanced modules, on only with '1' (lib/module_download.php).
        'module_download' => ['0', ['lib/module_download.php' => "return resurrection_compatible_list_setting('module_download') === '1';"]],
        // Maintenance task 19: the sender name, read as stored, or the game's name with no row.
        // (MailSenderNameTest checks that RESURRECTION_MAIL_FROM_NAME is this name.)
        'mailfromname' => ['Legend of the Green Dragon', ['lib/systemmail.php' => "if (!isset(\$settings['mailfromname'])) return RESURRECTION_MAIL_FROM_NAME;"]],
        'signin_fail_pair' => ['5', ['lib/signin_throttle.php' => "\$defaults = ['signin_fail_pair' => 5, 'signin_fail_address' => 20, 'signin_fail_account' => 50];"]],
        'signin_fail_address' => ['20', ['lib/signin_throttle.php' => "\$defaults = ['signin_fail_pair' => 5, 'signin_fail_address' => 20, 'signin_fail_account' => 50];"]],
        'signin_fail_account' => ['50', ['lib/signin_throttle.php' => "\$defaults = ['signin_fail_pair' => 5, 'signin_fail_address' => 20, 'signin_fail_account' => 50];"]],
        'signup_hourly' => ['5', ['lib/account_mail.php' => "'signup-requester' => ['requester', ['signup'], false, 3600, 5],"]],
        'mailsizelimit' => ['1024', ['lib/player_mail.php' => "\$defaults = ['mailsizelimit'=>'1024','inboxlimit'=>'50','onlyunreadmails'=>'1',"]],
        'onlyunreadmails' => ['1', ['lib/player_mail.php' => "\$defaults = ['mailsizelimit'=>'1024','inboxlimit'=>'50','onlyunreadmails'=>'1',"]],
        // Maintenance task 168 (issue #281): the bard's songs, read together as RESURRECTION_BARD_SETTINGS (lib/inn_bard.php).
        'bardburphploss' => ['10', ['lib/inn_bard.php' => "'bardburphploss' => 10"]],
        'bardstringhploss' => ['20', ['lib/inn_bard.php' => "'bardstringhploss' => 20"]],
        'bardhpgain' => ['20', ['lib/inn_bard.php' => "'bardhpgain' => 20"]],
        'bardmaxgems' => ['1', ['lib/inn_bard.php' => "'bardmaxgems' => 1"]],
        'bardmingems' => ['1', ['lib/inn_bard.php' => "'bardmingems' => 1"]],
        'bardmingold' => ['10', ['lib/inn_bard.php' => "'bardmingold' => 10"]],
        'bardmaxgold' => ['50', ['lib/inn_bard.php' => "'bardmaxgold' => 50"]],
        'bardgoldloss' => ['5', ['lib/inn_bard.php' => "'bardgoldloss' => 5"]],
        'bardvisits' => ['1', ['lib/inn_bard.php' => "'bardvisits' => 1"]],
        'superuseryommessage' => ['Asking an admin for gems, gold, weapons, armor, or anything else which you have not earned will not be honored.  If you are experiencing problems with the game, please use the Petition for Help link instead of contacting an admin directly.',
            ['lib/player_mail.php' => "'superuseryommessage'=>'Asking an admin for gems, gold, weapons, armor, or anything else which you have not earned will not be honored.  If you are experiencing problems with the game, please use the Petition for Help link instead of contacting an admin directly.'];"]],
    ];

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'all_tables', 'game_settings'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = null;
        parent::tearDown();
    }

    /** The core layout and its schema as Game Settings declares them, from the settings given (no database). */
    private static function schema(array $settings = []): array
    {
        $GLOBALS['settings'] = ['daysperday' => '4', 'serverlanguages' => 'en,English'] + $settings;
        return resurrection_game_settings_schema(resurrection_core_layout());
    }

    /**
     * The literal defaults every shipped file reads each setting with: setting => [value, file], and the reads whose
     * default is not a literal: setting => [expression, file].
     * @return array{0: array<string, list<array{0: string, 1: string}>>, 1: array<string, list<array{0: string, 1: string}>>}
     */
    private static function readers(): array
    {
        $root = dirname(__DIR__, 2);
        $skip = ['lib/configuration_descriptors.php', 'lib/game_settings.php', 'lib/installer/installer_default_settings.php', 'lib/installer/installer_sqlstatements.php'];
        $literal = '\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$]|\\\\.)*"|-?[0-9]+(?:\.[0-9]+)?|true|false|[A-Z_][A-Z0-9_]*|\\\\Resurrection\\\\Http\\\\SecurityHeaders::DEFAULT_MODE';
        $found = []; $other = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = substr((string)$file, strlen($root) + 1);
            if (!str_ends_with($path, '.php') || preg_match('#\A(vendor|tests|\.git|docs|scripts)/#', $path) || in_array($path, $skip, true)) continue;
            $source = (string)file_get_contents((string)$file);
            preg_match_all('/getsetting\(\s*([\'"])([A-Za-z0-9_]+)\1\s*,\s*(' . $literal . ')\s*\)/', $source, $matches, PREG_SET_ORDER);
            foreach ($matches as [, , $key, $value]) $found[$key][] = [self::literal($value), $path];
            preg_match_all('/getsetting\(\s*([\'"])([A-Za-z0-9_]+)\1\s*,\s*+(?!(?:' . $literal . ')\s*\))([^;]*)/', $source, $matches, PREG_SET_ORDER);
            foreach ($matches as [, , $key, $value]) $other[$key][] = [$value, $path];
        }
        return [$found, $other];
    }

    /** A literal default as the settings table would store it. */
    private static function literal(string $value): string
    {
        return match (true) {
            $value === 'true' => '1',
            $value === 'false' => '0',
            str_starts_with($value, "'") => str_replace(["\\'", '\\\\'], ["'", '\\'], substr($value, 1, -1)),
            str_starts_with($value, '"') => stripcslashes(substr($value, 1, -1)),
            is_numeric($value) => $value,
            default => (string)constant($value),
        };
    }

    public function testEachSettingWithNoRowShowsTheDefaultTheGameReadsItWith(): void
    {
        $defaults = resurrection_core_defaults();
        $schema = self::schema();
        // Every setting the form can declare has its default here (requirevalidemail only while account mail is on), and
        // the default is a value the form could save.
        $declared = array_keys($schema);
        $declared[] = 'requirevalidemail';
        sort($declared);
        $keys = array_keys($defaults);
        sort($keys);
        self::assertSame($declared, $keys);
        foreach ($schema as $key => $descriptor) {
            self::assertSame($defaults[$key], $descriptor['default'], $key);
            self::assertNull(resurrection_game_settings_problem($descriptor, $defaults[$key]), $key);
        }
        // The declaration alone gives the smallest allowed number or No, which the form showed for a setting with no row
        // before this task: LOGINTIMEOUT 300 where the game reads 900, the update check off where it reads on.
        $declaredOnly = SettingDescriptor::declare(resurrection_core_layout());
        $sample = ['LOGINTIMEOUT', 'update_check', 'mailsizelimit', 'specialtybonus'];
        self::assertSame(['300', '0', '1', '0'], array_map(static fn (string $key): string => $declaredOnly[$key]['default'], $sample));
        self::assertSame(['900', '1', '1024', '1'], array_map(static fn (string $key): string => $schema[$key]['default'], $sample));

        // Each reader's own default is the one shown, except where readers disagree and the fresh install's value is shown.
        [$found, $other] = self::readers();
        $root = dirname(__DIR__, 2);
        foreach ($defaults as $key => $default) {
            $reads = $found[$key] ?? [];
            if (isset(self::READ_ELSEWHERE[$key])) {
                [$value, $files] = self::READ_ELSEWHERE[$key];
                self::assertSame($value, $default, $key);
                foreach ($files as $file => $read) self::assertStringContainsString($read, (string)file_get_contents($root . '/' . $file), $key . ' in ' . $file);
            } else {
                self::assertNotSame([], $reads, $key . ' is read nowhere with a default');
                self::assertArrayNotHasKey($key, $other, $key . ' is read with a default this test cannot read: ' . json_encode($other[$key] ?? []));
            }
            $values = array_values(array_unique(array_column($reads, 0)));
            $others = array_values(array_diff($values, [$default]));
            self::assertSame(self::DISAGREE[$key] ?? [], $others, $key . ': ' . json_encode($reads));
        }
    }

    public function testASettingWithNoStoredRowShowsTheGamesValueAndASaveLeavesItUnstored(): void
    {
        // LOGINTIMEOUT with no row: the game reads 900 (lib/common.php, getsetting('LOGINTIMEOUT', 900)); the form showed 300.
        $schema = self::schema();
        $stored = ['motditems' => '5', 'turns' => '10', 'instantexp' => '', 'impressum' => "Line one\nLine two", 'defaultlanguage' => 'xx'];
        $shown = resurrection_game_settings_shown($schema, $stored);
        self::assertSame(['900', '1', '1024', '50', '1'], [$shown['LOGINTIMEOUT'], $shown['update_check'], $shown['mailsizelimit'], $shown['inboxlimit'], $shown['specialtybonus']]);
        // A stored value is shown as stored: a yes or no stored empty as No, a choice that is not offered as it is.
        self::assertSame(['0', "Line one\nLine two", 'xx'], [$shown['instantexp'], $shown['impressum'], $shown['defaultlanguage']]);
        self::assertSame('Not a valid choice', resurrection_game_settings_problem($schema['defaultlanguage'], 'xx')[0] ?? null);
        // The form as a browser sends it back (a text box's lines with CR LF), with one change: only that change.
        $sent = $shown;
        $sent['impressum'] = "Line one\r\nLine two";
        $sent['motditems'] = '6';
        self::assertSame(['motditems' => '6'], resurrection_game_settings_submitted($schema, $shown, $sent));
        // Nothing changed: nothing to save.
        self::assertSame([], resurrection_game_settings_submitted($schema, $shown, ['csrf_token' => 'x', 'action_token' => 'y'] + $shown));
        // A choice picked in place of one that is not offered is a change, in the form's order.
        self::assertSame(['turns' => '11', 'defaultlanguage' => 'en'], resurrection_game_settings_submitted($schema, $shown, ['defaultlanguage' => 'en', 'turns' => '11']));
    }

    public function testAValueSentAsTheFormShowedItIsNoChange(): void
    {
        $schema = self::schema();
        $box = $schema['impressum'];
        $line = $schema['loginbanner'];
        $choice = $schema['csp_mode'];
        self::assertTrue(resurrection_game_settings_textbox($box));
        self::assertFalse(resurrection_game_settings_textbox($line));
        foreach (["a\nb", "a\r\nb", "a\rb"] as $stored) {
            self::assertTrue(resurrection_game_settings_same($box, "a\r\nb", $stored), json_encode($stored));
        }
        self::assertFalse(resurrection_game_settings_same($box, "a\r\nc", "a\nb"));
        self::assertFalse(resurrection_game_settings_same($box, "a b", "a\nb"));
        // A one-line field drops line breaks; nothing else is the same.
        self::assertTrue(resurrection_game_settings_same($line, 'ab', "a\nb"));
        self::assertTrue(resurrection_game_settings_same($line, ' x ', ' x '));
        self::assertFalse(resurrection_game_settings_same($line, 'x', ' x '));
        self::assertTrue(resurrection_game_settings_same($choice, 'enforce', 'enforce'));
        self::assertFalse(resurrection_game_settings_same($choice, 'off', 'enforce'));
        // Only the form's settings, sent as text.
        $shown = resurrection_game_settings_shown($schema, []);
        foreach ([[], ['csrf_token' => 'x'], ['charset' => 'UTF-8'], ['permacollect' => '1'], ['turns' => ['10']], [0 => '1']] as $input) {
            try {
                resurrection_game_settings_submitted($schema, $shown, $input);
                self::fail('Accepted ' . json_encode($input));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testASaveIsRefusedWithOneLineThatSaysWhy(): void
    {
        $schema = self::schema();
        $shown = resurrection_game_settings_shown($schema, ['villagename' => 'Degolburg', 'multibasemin' => '2', 'multibasemax' => '3', 'serverurl' => 'https://game.example.org/']);
        $refusal = static fn (array $changes): ?string => resurrection_game_settings_refusal($schema, $changes);
        $reversed = static fn (array $changes): ?string => resurrection_game_settings_reversed($schema, $shown, $changes);
        // A bounded number outside its range (Phase 6 task 8), now player mail's limits and its age too.
        self::assertSame('Not saved: "Longest player mail in bytes" must be a whole number from 1 to 65535.', $refusal(['mailsizelimit' => '65536']));
        self::assertSame('Not saved: "Most messages in an inbox" must be a whole number from 1 to 10000.', $refusal(['inboxlimit' => '0']));
        self::assertSame('Not saved: "Delete player mail older than this many days" must be a whole number from 1 to 3650.', $refusal(['oldmail' => '0']));
        foreach (['mailsizelimit' => ['1', '65535'], 'inboxlimit' => ['1', '10000'], 'oldmail' => ['1', '3650']] as $key => $ends) {
            foreach ($ends as $value) self::assertNull($refusal([$key => $value]), $key . ' ' . $value);
        }
        // A name longer than a stored location holds, counted in characters.
        $long = str_repeat('a', RESURRECTION_LOCATION_LENGTH + 1);
        self::assertSame('Not saved: "Name of the main village" can be at most 25 characters long, all a stored location holds, and "' . $long . '" has 26. Nothing was changed.', $refusal(['villagename' => $long]));
        self::assertSame('Not saved: "Name of the inn" can be at most 25 characters long, all a stored location holds, and "' . $long . '" has 26. Nothing was changed.', $refusal(['innname' => $long]));
        self::assertNull($refusal(['villagename' => str_repeat('a', 25)]));
        self::assertNull($refusal(['innname' => str_repeat('é', 25)]), 'characters, not bytes');
        // A game address mail links cannot be built from.
        foreach (['', 'game.example.org', 'https://', 'ftp://game.example.org/', 'https://game example.org/', 'https://game.example.org/?x=1', 'https://user@game.example.org/'] as $url) {
            self::assertSame('Not saved: "Game address" must be an address the game can build the links in its mail from: the full address players use, starting with https:// or http://, such as https://game.example.org/. Nothing was changed.',
                $refusal(['serverurl' => $url]), $url);
        }
        foreach (['https://game.example.org/', 'http://localhost:8080/game/', 'https://192.0.2.10'] as $url) self::assertNull($refusal(['serverurl' => $url]), $url);
        // A smallest value above its largest: the pair named, with both values, whichever of the two changed.
        self::assertSame('Not saved: "Smallest group" (5) must not be above "Largest group" (3). Nothing was changed.', $reversed(['multibasemin' => '5']));
        self::assertSame('Not saved: "Smallest group" (2) must not be above "Largest group" (1). Nothing was changed.', $reversed(['multibasemax' => '1']));
        self::assertNull($reversed(['multibasemin' => '3']));
        self::assertNull($refusal(['multibasemin' => '5']), 'a pair is checked against the other settings, not alone');
        // A pair nobody changed is not checked: a save of another setting goes on.
        $stored = resurrection_game_settings_shown($schema, ['multislummin' => '9', 'multislummax' => '1']);
        self::assertNull(resurrection_game_settings_reversed($schema, $stored, ['turns' => '11']));
        self::assertSame('Not saved: "Fewer foes when slumming: at least" (9) must not be above "Fewer foes when slumming: at most" (2). Nothing was changed.',
            resurrection_game_settings_reversed($schema, $stored, ['multislummax' => '2']));
        // Any other value the declaration refuses is a malformed save, as before.
        foreach (['csp_mode' => 'bogus', 'turns' => 'many'] as $key => $value) {
            try {
                $refusal([$key => $value]);
                self::fail('Accepted ' . $key);
            } catch (\InvalidArgumentException $error) {
                self::assertNotSame(SettingDescriptor::OUT_OF_BOUNDS, $error->getCode());
            }
        }
    }

    public function testTheVillageAndInnNamesHoldNoMoreThanAStoredLocation(): void
    {
        // Every column that stores where something is (module_hooks.location names a hook's place, not the game's).
        $columns = [];
        foreach (get_all_tables() as $table => $definition) {
            foreach ($definition as $name => $column) {
                if (is_array($column) && str_ends_with((string)$name, 'location') && ($column['type'] ?? '') !== 'key' && $table !== 'module_hooks') {
                    $columns[$table . '.' . $name] = $column['type'];
                }
            }
        }
        self::assertSame(['accounts.location' => 'varchar(25)', 'companions.companionlocation' => 'varchar(25)', 'mounts.mountlocation' => 'varchar(25)'], $columns);
        self::assertSame(25, RESURRECTION_LOCATION_LENGTH);
        $schema = self::schema();
        self::assertSame([25, 25], [$schema['villagename']['chars'], $schema['innname']['chars']]);
        self::assertSame(['Too long', 'The stored name is longer than the 25 characters a stored location holds. It is kept until you save another.'],
            resurrection_game_settings_problem($schema['villagename'], str_repeat('a', 26)));
        self::assertNull(resurrection_game_settings_problem($schema['villagename'], str_repeat('a', 25)));
        self::assertStringContainsString(' maxlength="25">', resurrection_game_settings_control('villagename', $schema['villagename'], 'Degolburg', 'rz-help-villagename', 'Degolburg'));
    }

    public function testAFreshInstallIsShownExactlyAsItIsStored(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) self::markTestSkipped('Requires disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $schema = resurrection_game_settings_schema(resurrection_core_layout());
        $stored = resurrection_settings_values('core');
        $shown = resurrection_game_settings_shown($schema, $stored);
        $missing = [];
        foreach ($schema as $key => $descriptor) {
            if (!array_key_exists($key, $stored)) { $missing[] = $key; continue; }
            self::assertSame($stored[$key], $shown[$key], $key . ' is shown as another value than the one stored');
            self::assertNull(resurrection_game_settings_problem($descriptor, $stored[$key]), $key);
        }
        // The settings a fresh install leaves unstored show what the game reads: the bundled specialty modules' bonus, and
        // (maintenance task 121, no upgrade step) the F.A.Q.'s module questions, on until the switch is turned off.
        self::assertSame(['faqmodules', 'specialtybonus'], $missing);
        self::assertSame('1', $shown['specialtybonus']);
        self::assertSame('1', $shown['faqmodules']);
        // The three it no longer offers keep their rows (lib/translator.php reads them).
        self::assertSame(['collecttexts', 'permacollect', 'tl_maxallowed'], array_column(db_query("SELECT setting FROM settings WHERE setting IN ('permacollect','tl_maxallowed','collecttexts') ORDER BY setting"), 'setting'));
        foreach (['permacollect', 'tl_maxallowed', 'collecttexts'] as $key) self::assertArrayNotHasKey($key, $schema);
    }
}
