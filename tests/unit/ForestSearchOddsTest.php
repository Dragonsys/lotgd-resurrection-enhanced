<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The odds of each forest search (maintenance task 112, issue #35; lib/forest_search_odds.php): the gold and experience
 * bonus, the gem chance and the event chance change of slumming, the ordinary search, thrillseeking and searching
 * suicidally. With the defaults every search is what 1.1.2 made it; a changed setting changes only its own search.
 * The real search and win over HTTP are tests/tooling/test_web_application.py (test_forest_search_odds_http) and
 * the settings page is tests/tooling/test_game_settings_http.py (test_forest_search_odds_settings).
 */
final class ForestSearchOddsTest extends TestCase
{
    /** The values a fresh install stores for the twelve settings, which are what the game reads with no row. */
    private const array DEFAULTS = [
        'forestslumbonus' => 0, 'forestslumgem' => 0, 'forestslumevent' => 0,
        'forestnormalbonus' => 0, 'forestnormalgem' => 0, 'forestnormalevent' => 0,
        'forestthrillbonus' => 10, 'forestthrillgem' => 0, 'forestthrillevent' => 0,
        'forestsuicidebonus' => 25, 'forestsuicidegem' => 0, 'forestsuicideevent' => 0,
    ];

    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
        chdir(dirname(__DIR__, 2));
        ob_start();
        foreach (['constants', 'datacache', 'settings'] as $library) require_once 'lib/' . $library . '.php';
        ob_end_clean();
        require_once 'lib/forest_event_streak.php';
        require_once 'lib/forest_search_odds.php';
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = null;
        parent::tearDown();
    }

    /** The settings table as a fresh install holds it for these settings, with changes. @param array<string,int> $changes */
    private static function settings(array $changes = [], int $gem = 25): void
    {
        $GLOBALS['settings'] = array_map('strval', $changes + self::DEFAULTS + ['forestgemchance' => $gem]);
    }

    /** What 1.1.2's lib/forest_encounter.php did to a foe's gold and experience in each search. */
    private static function oldReward(mixed $amount, string $search): mixed
    {
        return match ($search) {
            'thrill' => round($amount * 1.1, 0),
            'suicide' => round($amount * 1.25, 0),
            default => $amount,
        };
    }

    /** @return list<array{0: string}> */
    public static function searches(): array
    {
        return [[''], ['slum'], ['thrill'], ['suicide']];
    }

    public function testTheDefaultsAreTheOnesTheInstallerTheStepAndGameSettingsStore(): void
    {
        $installer = (string)file_get_contents('lib/installer/installer_default_settings.php');
        $step = (string)file_get_contents('upgrades/0017-forest-search-odds.php');
        foreach (self::DEFAULTS as $setting => $value) {
            self::assertSame(1, substr_count($installer, "\"$setting\"=>$value,"), $setting);
            self::assertStringContainsString("'$setting' => '$value'", $step, $setting);
        }
        self::assertCount(12, self::DEFAULTS);
        // The game reads each with the same default when no row is stored (GameSettingsDefaultsTest holds Game Settings'
        // own defaults to the same literals).
        $odds = (string)file_get_contents('lib/forest_search_odds.php');
        foreach (self::DEFAULTS as $setting => $value) {
            self::assertStringContainsString("getsetting(\"$setting\", $value)", $odds, $setting);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('searches')]
    public function testTheDefaultBonusesPayWhatOldPaidToTheLastDigit(string $search): void
    {
        self::settings();
        $kind = resurrection_forest_search_kind($search);
        // Foes as the game builds them: whole numbers (as a database row, or a string), and the floats buffbadguy()'s
        // round() leaves.
        foreach ([0, 1, 2, 3, 7, 10, 37, 99, 100, 1234, 56789, 0.0, 4.0, 15.0, 1500.0, 280.0, '45', '1000'] as $amount) {
            $foe = ['creatureexp' => $amount, 'creaturegold' => $amount, 'creaturename' => 'Foe', 'creatureattack' => 12];
            $paid = resurrection_forest_apply_bonus($foe, $kind);
            self::assertSame(self::oldReward($amount, $search), $paid['creatureexp'], "exp $search " . var_export($amount, true));
            self::assertSame(self::oldReward($amount, $search), $paid['creaturegold'], "gold $search " . var_export($amount, true));
            // Nothing else about the foe changes.
            self::assertSame(['Foe', 12], [$paid['creaturename'], $paid['creatureattack']]);
        }
        // Serialised as the fight keeps it, a default reward is byte for byte what 1.1.2 stored.
        $foe = ['creatureexp' => 37.0, 'creaturegold' => 12.0];
        self::assertSame(serialize(['creatureexp' => self::oldReward(37.0, $search), 'creaturegold' => self::oldReward(12.0, $search)]),
            serialize(resurrection_forest_apply_bonus($foe, $kind)));
    }

    public function testAChangedBonusChangesOnlyItsOwnSearch(): void
    {
        $foe = ['creatureexp' => 100.0, 'creaturegold' => 40.0];
        self::settings(['forestthrillbonus' => 50]);
        self::assertSame([150.0, 60.0], self::pair(resurrection_forest_apply_bonus($foe, 'thrill')));
        foreach (['', 'slum'] as $search) self::assertSame([100.0, 40.0], self::pair(resurrection_forest_apply_bonus($foe, $search)));
        self::assertSame([125.0, 50.0], self::pair(resurrection_forest_apply_bonus($foe, 'suicide')));
        self::settings(['forestslumbonus' => 20, 'forestnormalbonus' => 5, 'forestsuicidebonus' => 0]);
        self::assertSame([120.0, 48.0], self::pair(resurrection_forest_apply_bonus($foe, 'slum')));
        self::assertSame([105.0, 42.0], self::pair(resurrection_forest_apply_bonus($foe, '')));
        self::assertSame([110.0, 44.0], self::pair(resurrection_forest_apply_bonus($foe, 'thrill')));
        self::assertSame([100.0, 40.0], self::pair(resurrection_forest_apply_bonus($foe, 'suicide')));
        // The rounding is round(x * (1 + percent / 100), 0), as 1.1.2's was.
        self::settings(['forestnormalbonus' => 7]);
        self::assertSame(round(33.0 * 1.07, 0), resurrection_forest_apply_bonus(['creatureexp' => 33.0], '')['creatureexp']);
        self::assertSame(35.0, resurrection_forest_apply_bonus(['creatureexp' => 33.0], '')['creatureexp']);
    }

    /** @param array<string,mixed> $foe @return array{0: mixed, 1: mixed} */
    private static function pair(array $foe): array
    {
        return [$foe['creatureexp'], $foe['creaturegold']];
    }

    public function testANegativeBonusPaysLessAndNeverBelowNothing(): void
    {
        self::settings(['forestslumbonus' => -10]);
        self::assertSame([90.0, 36.0], self::pair(resurrection_forest_apply_bonus(['creatureexp' => 100.0, 'creaturegold' => 40.0], 'slum')));
        self::settings(['forestslumbonus' => -50]);
        self::assertSame([50.0, 20.0], self::pair(resurrection_forest_apply_bonus(['creatureexp' => 100.0, 'creaturegold' => 40.0], 'slum')));
        // A value outside the range a stored row could hold is cut to it: -100 would pay nothing at all, so -50 is used.
        self::settings(['forestslumbonus' => -100]);
        self::assertSame(-50, resurrection_forest_search_bonus('slum'));
        self::assertSame([50.0, 20.0], self::pair(resurrection_forest_apply_bonus(['creatureexp' => 100.0, 'creaturegold' => 40.0], 'slum')));
        self::settings(['forestthrillbonus' => 5000]);
        self::assertSame(200, resurrection_forest_search_bonus('thrill'));
        // Never below 0, whatever the amount or the percent.
        foreach ([-50, -10, 0, 25] as $percent) {
            foreach ([0, 0.0, 1, 1.0, 2, 3] as $amount) {
                self::assertGreaterThanOrEqual(0, resurrection_forest_scale_reward($amount, $percent), "$percent% of $amount");
            }
        }
        self::assertSame(0.0, resurrection_forest_scale_reward(-4.0, 10));
        // Small amounts round as round() does: 1 gold at -10% is 1, 1 gold at -50% is 1 (0.5 rounds away from zero).
        self::assertSame(1.0, resurrection_forest_scale_reward(1, -10));
        self::assertSame(1.0, resurrection_forest_scale_reward(1, -50));
    }

    public function testASearchOutsideTheFourIsTheOrdinarySearch(): void
    {
        self::settings(['forestnormalbonus' => 30, 'forestnormalgem' => 7, 'forestnormalevent' => 9]);
        foreach (['', 'normal', 'Thrill', 'thrill ', 'dragon', 'pvp', null, false, 0, ['thrill']] as $odd) {
            self::assertSame('', resurrection_forest_search_kind($odd), var_export($odd, true));
        }
        foreach (['slum', 'thrill', 'suicide'] as $kind) self::assertSame($kind, resurrection_forest_search_kind($kind));
        self::assertSame([30, 7, 9], [resurrection_forest_search_bonus('whatever'), resurrection_forest_search_gem_chance('whatever'),
            resurrection_forest_search_event_shift('whatever')]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('searches')]
    public function testTheDefaultGemChanceIsTheForestGemChanceOfOld(string $search): void
    {
        foreach ([10, 25, 100, 3] as $gem) {
            self::settings([], $gem);
            self::assertSame($gem, resurrection_forest_search_gem_chance($search), "forestgemchance $gem");
        }
    }

    public function testAChangedGemChanceChangesOnlyItsOwnSearch(): void
    {
        self::settings(['forestslumgem' => 5]);
        self::assertSame([5, 25, 25, 25], array_map(resurrection_forest_search_gem_chance(...), ['slum', '', 'thrill', 'suicide']));
        self::settings(['forestsuicidegem' => 2, 'forestnormalgem' => 60, 'forestthrillgem' => 1], 40);
        self::assertSame([40, 60, 1, 2], array_map(resurrection_forest_search_gem_chance(...), ['slum', '', 'thrill', 'suicide']));
        // A search with its own chance ignores forestgemchance; one with 0 follows it.
        self::settings(['forestthrillgem' => 8], 99);
        self::assertSame([99, 99, 8, 99], array_map(resurrection_forest_search_gem_chance(...), ['slum', '', 'thrill', 'suicide']));
        // The most is 1 in 1000; a value below 1 follows forestgemchance.
        self::settings(['forestthrillgem' => 5000]);
        self::assertSame(1000, resurrection_forest_search_gem_chance('thrill'));
        self::settings(['forestthrillgem' => -3]);
        self::assertSame(25, resurrection_forest_search_gem_chance('thrill'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('searches')]
    public function testTheDefaultEventChanceIsTheForestEventChanceOfOld(string $search): void
    {
        self::settings();
        foreach ([0, 1, 15, 16, 18, 45, 99, 100] as $chance) {
            self::assertSame($chance, resurrection_forest_search_event_chance($chance, $search), "chance $chance");
        }
        // Through the streak's rule, as the search composes them.
        foreach ([0, 5, 10, 11, 20, 39, 60] as $dry) {
            $streak = resurrection_forest_event_chance(15, $dry, 10, 3);
            self::assertSame($streak, resurrection_forest_search_event_chance($streak, $search), "dry $dry");
        }
    }

    public function testAnEventChanceChangeAppliesToItsOwnSearchAndIsCutBetween0And100(): void
    {
        self::settings(['forestsuicideevent' => 20, 'forestslumevent' => -5]);
        self::assertSame([10, 15, 15, 35], array_map(static fn (string $s): int => resurrection_forest_search_event_chance(15, $s), ['slum', '', 'thrill', 'suicide']));
        // Cut at the top and the bottom, whatever the base: the streak's chance can already be 100.
        self::assertSame(100, resurrection_forest_search_event_chance(90, 'suicide'));
        self::assertSame(100, resurrection_forest_search_event_chance(100, 'suicide'));
        self::assertSame(0, resurrection_forest_search_event_chance(3, 'slum'));
        self::assertSame(0, resurrection_forest_search_event_chance(0, 'slum'));
        self::settings(['forestnormalevent' => -100]);
        self::assertSame(0, resurrection_forest_search_event_chance(100, ''));
        self::assertSame(0, resurrection_forest_search_event_chance(60, ''));
        // A stored value beyond the range is cut to it first.
        self::settings(['forestnormalevent' => 900, 'forestthrillevent' => -900]);
        self::assertSame([100, -100], [resurrection_forest_search_event_shift(''), resurrection_forest_search_event_shift('thrill')]);
        // The streak keeps working: the rise is added to by the search's points, the sum cut at 100.
        self::settings(['forestthrillevent' => 10]);
        self::assertSame(25, resurrection_forest_search_event_chance(resurrection_forest_event_chance(15, 10, 10, 3), 'thrill'));
        self::assertSame(55, resurrection_forest_search_event_chance(resurrection_forest_event_chance(15, 20, 10, 3), 'thrill'));
        self::assertSame(100, resurrection_forest_search_event_chance(resurrection_forest_event_chance(15, 60, 10, 3), 'thrill'));
    }

    /**
     * What the search's code before the foes are picked leaves in $plev and $extrabuff for a character of this level
     * seeking suicidally: the block between "$extrabuff = 0;" and "$multi = 1;" in lib/forest_encounter.php, run as it is
     * (apart from its output() lines).
     *
     * @return array{plev: int, extrabuff: float}
     */
    private static function suicideSetup(int $level): array
    {
        $source = (string)file_get_contents('lib/forest_encounter.php');
        $start = strpos($source, '$extrabuff = 0;');
        self::assertNotFalse($start);
        $end = strpos($source, '$multi = 1;', $start);
        self::assertNotFalse($end);
        $block = (string)preg_replace('/^\s*output\(.*$/m', '', substr($source, $start, $end - $start));
        $file = tempnam(sys_get_temp_dir(), 'suicide');
        self::assertNotFalse($file);
        file_put_contents($file, "<?php\nreturn static function (int \$level): array {\n\$session = ['user' => ['level' => \$level]];\n"
            . "\$type = 'suicide';\n\$plev = 0;\n" . $block . "\nreturn ['plev' => \$plev, 'extrabuff' => (float)\$extrabuff];\n};\n");
        try {
            $run = include $file;
        } finally {
            unlink($file);
        }
        return $run($level);
    }

    /** 1.1.2 misspelt the variable ($extrabuf) for levels 1 to 13, so the extra strength was never added. */
    public function testSuicidalSearchesAddTheirExtraStrengthAtEveryLevel(): void
    {
        $source = (string)file_get_contents('lib/forest_encounter.php');
        self::assertSame(0, preg_match('/\$extrabuf\b/', $source), 'a misspelt $extrabuf is assigned and never read');
        // Foe level raise and extra strength by level. The foes get 1.25 plus the extra: 1.5 for levels 1 to 7, 1.25 for
        // 8 to 13 and 1.65 from 14 on.
        $expected = [1 => [1, .25], 7 => [1, .25], 8 => [2, 0.0], 13 => [2, 0.0], 14 => [1, .4], 15 => [1, .4]];
        foreach ($expected as $level => [$plev, $extra]) {
            $setup = self::suicideSetup($level);
            self::assertSame($plev, $setup['plev'], "foe level raise at level $level");
            self::assertEqualsWithDelta($extra, $setup['extrabuff'], 1e-9, "extra strength at level $level");
        }
        self::assertEqualsWithDelta(1.5, 1.25 + self::suicideSetup(1)['extrabuff'], 1e-9);
        self::assertEqualsWithDelta(1.65, 1.25 + self::suicideSetup(14)['extrabuff'], 1e-9);
    }

    /**
     * Runs the block of lib/battle.php that decides who strikes first in a fight with one foe (the page's own text, with
     * only the dice and the form's type replaced) and says whether the foe gets the first round.
     *
     * @param int $coin   what the 50/50 roll e_rand(0, 1) gives
     * @param int $num    what the 0 to 2 roll e_rand(0, 2) gives
     */
    private static function foeStrikesFirst(string $type, int $coin, int $num): bool
    {
        $source = (string)file_get_contents('lib/battle.php');
        $start = strpos($source, '$surprised = e_rand(0, 1)');
        self::assertNotFalse($start);
        $end = strpos($source, 'if (!$surprised) {', $start);
        self::assertNotFalse($end);
        $block = substr($source, $start, $end - $start);
        self::assertStringContainsString("httpget('type')", $block);
        $block = str_replace(["httpget('type')", 'e_rand(0, 1)', 'e_rand(0, 2)'], ['$searchType', '$coin', '$num'], $block);
        $file = tempnam(sys_get_temp_dir(), 'surprise');
        self::assertNotFalse($file);
        file_put_contents($file, "<?php\nreturn static function (string \$searchType, int \$coin, int \$num): bool {\n" . $block
            . "\nreturn (bool)\$surprised;\n};\n");
        try {
            $run = include $file;
        } finally {
            unlink($file);
        }
        return $run($type, $coin, $num);
    }

    /**
     * 1.1.2 tested for a suicidal search inside a branch that only slumming and thrillseeking reach, so a suicidal search
     * stayed at the ordinary 50/50 chance of the foe striking first. It gets thrillseeking's odds: 2 rolls in 3.
     */
    public function testSuicidalSearchesGetTheirOwnSurpriseOdds(): void
    {
        // For each search type, the rolls 0, 1 and 2 of the three-sided die leave the foe striking first in these cases.
        // The 50/50 coin does not matter for slumming, thrillseeking and suicide, since the die overrides it.
        $expected = ['slum' => [false, false, true], 'thrill' => [true, true, false], 'suicide' => [true, true, false]];
        foreach ($expected as $type => $byRoll) {
            foreach ([0, 1] as $coin) {
                foreach ($byRoll as $num => $foeFirst) {
                    self::assertSame($foeFirst, self::foeStrikesFirst($type, $coin, $num), "$type, coin $coin, roll $num");
                }
            }
        }
        // Any other search (an ordinary one, or a fight that did not come from the forest) stays at the 50/50 coin and
        // ignores the die.
        foreach (['', 'search', 'other'] as $type) {
            foreach ([0, 1, 2] as $num) {
                self::assertFalse(self::foeStrikesFirst($type, 0, $num), "'$type', coin 0, roll $num");
                self::assertTrue(self::foeStrikesFirst($type, 1, $num), "'$type', coin 1, roll $num");
            }
        }
    }

    public function testTheSearchAndTheWinRunThroughTheHelpers(): void
    {
        $search = (string)file_get_contents('lib/forest_encounter.php');
        // The search kind comes from the form's validated type, drives the event chance and the bonus, and is stored
        // with the fight.
        self::assertStringContainsString("\$search = resurrection_forest_search_kind(httpget('type'));", $search);
        self::assertStringContainsString('resurrection_forest_search_event_chance($eventChance, $search)', $search);
        self::assertSame(2, substr_count($search, 'resurrection_forest_apply_bonus($badguy, $search)'));
        self::assertStringContainsString('"search"=>$search', $search);
        // 1.1.2's fixed multipliers are gone from the search; the foes' strength rule (1.25 and the extra buff) stays.
        self::assertStringNotContainsString('*1.1,', $search);
        self::assertStringNotContainsString('creatureexp\']*1.25', $search);
        self::assertStringNotContainsString('creaturegold\']*1.25', $search);
        self::assertStringContainsString('$mul = 1.25 + $extrabuff;', $search);
        // The win reads the kind from the stored fight's options, never from the request, and hands the hook the chance.
        $win = (string)file_get_contents('lib/forestoutcomes.php');
        self::assertStringContainsString("resurrection_forest_search_kind(\$options['search'] ?? '')", $win);
        self::assertStringContainsString('modulehook("alter-gemchance", array("chance"=>resurrection_forest_search_gem_chance($search)))', $win);
        self::assertStringContainsString("\$gemchances = \$args['chance'];", $win);
        self::assertStringContainsString("if (\$session['user']['level'] < 15 && e_rand(1,\$gemchances) == 1)", $win);
        self::assertStringNotContainsString('httpget', $win);
        self::assertStringNotContainsString('$_GET', $win);
        self::assertStringNotContainsString('$_POST', $win);
    }
}
