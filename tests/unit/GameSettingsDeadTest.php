<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The Game Settings entries that did nothing (Phase 6 task 18, N11; docs/PHASE6-TASK18-20261114.md): task 7's settings
 * sweep found eight. Each one nothing reads is no longer declared in Game Settings (lib/configuration_descriptors.php).
 * Maintenance task 11 (docs/MAINT11-20261202.md) goes further, by Jim's brief: the eight rows a fresh install wrote that
 * nothing reads (task 18's six, dictionary and defaultsuperuser) are no longer written, and upgrade step 0008 deletes them
 * from an existing database; beta, betaperplayer and charset leave the form, and their rows stay, because code still
 * reads them (their readers are named here). Maintenance task 12 (docs/MAINT12-20261202.md) takes permacollect and
 * tl_maxallowed off the form with the line that showed collecttexts: only translator_check_collect_texts() applies them,
 * which 1.1.2's login.php called at each sign-in and sign-out and nothing calls in this version. Their rows stay too.
 * PopupAdminRenderTest checks the rendered page.
 */
final class GameSettingsDeadTest extends TestCase
{
    /** Removed: no core file or bundled module reads them. */
    private const array REMOVED = ['newdaycron', 'show_notices', 'notify_on_warn', 'notify_on_error', 'notify_address', 'notify_every',
        'dictionary', 'defaultsuperuser'];

    /** Kept: each reader, file => the read it holds. */
    private const array KEPT = [
        'beta' => ['lib/common.php' => 'getsetting("beta", 0)'],
        'betaperplayer' => [
            'lib/common.php' => 'getsetting("betaperplayer", 1)',
            'village.php' => 'getsetting("betaperplayer", 1) == 1 && @file_exists("pavilion.php")',
            'staff/moderate.php' => 'getsetting("betaperplayer", 1) == 1 && @file_exists("pavilion.php")',
            'lib/commentary.php' => 'getsetting("betaperplayer", 1) == 1 && @file_exists("pavilion.php")',
        ],
        // Maintenance task 11: off the form, because the game is UTF-8 throughout; a missing row would read as 1.1.2's
        // ISO-8859-1, so the fresh install stores UTF-8 and upgrade step 0008 makes it so.
        'charset' => [
            'lib/common.php' => 'header("Content-Type: text/html; charset=".getsetting(\'charset\',\'ISO-8859-1\'));',
            'lib/output.php' => 'getsetting("charset", "ISO-8859-1")',
            'lib/pageparts.php' => '$charset = getsetting("charset", "ISO-8859-1");',
        ],
        // Maintenance task 12: nothing applies them (below), so they are off the form; translation still reads them.
        'permacollect' => ['lib/translator.php' => 'if (getsetting("permacollect", 0)) {'],
        'tl_maxallowed' => ['lib/translator.php' => '$tlmax = getsetting("tl_maxallowed",0);'],
        'collecttexts' => ['lib/translator.php' => '} elseif (getsetting("collecttexts", false)) {'],
    ];

    /**
     * Files that only store a default or delete a row, never read one: the fresh install's defaults, 1.1.2's installer
     * rows, and the upgrade step that deletes the eight (Maintenance task 11).
     */
    private const array WRITERS = ['lib/installer/installer_default_settings.php', 'lib/installer/installer_sqlstatements.php', 'lib/installer/fresh_install.php',
        'upgrades/0008-game-settings-cleanup.php'];

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> every shipped PHP file, core and bundled modules, relative to the root */
    private static function shipped(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root(), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = substr((string)$file, strlen(self::root()) + 1);
            if (!str_ends_with($path, '.php') || preg_match('#\A(vendor|tests|\.git|docs|scripts)/#', $path)) continue;
            $files[] = $path;
        }
        sort($files);
        return $files;
    }

    /** @return list<string> the setting keys lib/configuration_descriptors.php declares */
    private static function declared(): array
    {
        preg_match_all('/^\s*"([A-Za-z0-9_]+)"=>/m', (string)file_get_contents(self::root() . '/lib/configuration_descriptors.php'), $found);
        return $found[1];
    }

    public function testEachRemovedSettingIsGoneAndReadNowhere(): void
    {
        $declared = self::declared();
        self::assertContains('LOGINTIMEOUT', $declared, 'the scan reads the declarations');
        $readers = [];
        foreach (self::shipped() as $file) {
            if (in_array($file, self::WRITERS, true)) continue;
            $source = (string)file_get_contents(self::root() . '/' . $file);
            foreach (self::REMOVED as $name) {
                if (preg_match('/[\'"]' . $name . '[\'"]/', $source)) $readers[$name][] = $file;
            }
        }
        foreach (self::REMOVED as $name) {
            self::assertNotContains($name, $declared, $name . ' is still in Game Settings');
            self::assertArrayNotHasKey($name, $readers, $name . ' is read in ' . implode(', ', $readers[$name] ?? []));
        }
        $source = (string)file_get_contents(self::root() . '/lib/configuration_descriptors.php');
        self::assertStringNotContainsString('wiki.dragonprime.net', $source, "newdaycron's notes are gone with it");
        self::assertStringNotContainsString('"Error Notification,title"', $source, 'the section is gone with its five settings');
        // Maintenance task 11: the fresh install no longer writes them (neither its defaults nor 1.1.2's installer rows),
        // and upgrade step 0008 deletes each from an existing database (UpgradeTest runs it).
        $defaults = (string)file_get_contents(self::root() . '/lib/installer/installer_default_settings.php');
        $rows = (string)file_get_contents(self::root() . '/lib/installer/installer_sqlstatements.php');
        $step = (string)file_get_contents(self::root() . '/upgrades/0008-game-settings-cleanup.php');
        foreach (self::REMOVED as $name) {
            self::assertDoesNotMatchRegularExpression('/^\t"' . $name . '"=>/m', $defaults, $name . ' is still a fresh install default');
            self::assertDoesNotMatchRegularExpression("/\\('" . $name . "',/", $rows, $name . ' is still an installer row');
            self::assertStringContainsString("'" . $name . "'", $step, $name . ' is not deleted by upgrade step 0008');
        }
    }

    public function testEachRetiredSettingTheCodeReadsKeepsItsReaderAndItsRow(): void
    {
        $declared = self::declared();
        self::assertContains('LOGINTIMEOUT', $declared, 'the scan reads the declarations');
        $defaults = (string)file_get_contents(self::root() . '/lib/installer/installer_default_settings.php');
        foreach (self::KEPT as $name => $readers) {
            // Maintenance task 11: off the form; the row stays, because the code reads it.
            self::assertNotContains($name, $declared, $name . ' is still in Game Settings');
            self::assertMatchesRegularExpression('/^\t"' . $name . '"=>/m', $defaults, $name . ' is no longer a fresh install default');
            foreach ($readers as $file => $read) {
                self::assertStringContainsString($read, (string)file_get_contents(self::root() . '/' . $file), $name . ' in ' . $file);
            }
        }
        // What beta and betaperplayer gate is not in the game; charset is stored as UTF-8 by a fresh install.
        self::assertFileDoesNotExist(self::root() . '/pavilion.php');
        // permacollect and tl_maxallowed take effect only in translator_check_collect_texts(), which nothing calls (the
        // code is read without its comments).
        $callers = [];
        foreach (self::shipped() as $file) {
            $code = '';
            foreach (token_get_all((string)file_get_contents(self::root() . '/' . $file)) as $token) {
                if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) continue;
                $code .= is_array($token) ? $token[1] : $token;
            }
            if (preg_match('/(?<!function )translator_check_collect_texts\s*\(/', $code)) $callers[] = $file;
        }
        self::assertSame([], $callers);
        self::assertStringContainsString('function translator_check_collect_texts()', (string)file_get_contents(self::root() . '/lib/translator.php'));
        self::assertMatchesRegularExpression('/^\t"charset"=>"UTF-8",$/m', $defaults);
        self::assertStringContainsString("savesetting('charset', 'UTF-8');", (string)file_get_contents(self::root() . '/lib/installer/fresh_install.php'));
    }
}
