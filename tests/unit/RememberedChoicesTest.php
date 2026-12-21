<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\PreferenceState;

/**
 * What a Dragon kill makes a player choose again, and the player's last choice offered first (maintenance task 108,
 * issue #37, lib/remembered_choices.php), without a page: when remembering is on, what the kill notes, what the pages
 * read back, the order they list the choices in, and the stored notes' rules. The pages and the kill, end to end, are
 * tests/tooling/test_web_application.py (test_dragon_kill_offers_the_last_race_and_specialty_first_http).
 */
final class RememberedChoicesTest extends TestCase
{
    /** @var mixed */
    private $savedSession;

    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
        require_once __DIR__ . '/../../lib/constants.php';
        require_once __DIR__ . '/../../lib/remembered_choices.php';
        require_once __DIR__ . '/../../src/Security/PreferenceState.php';
    }

    protected function setUp(): void
    {
        $this->savedSession = $GLOBALS['session'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['session'] = $this->savedSession;
    }

    /** @param mixed $prefs */
    private static function player(string $race, string $specialty, $prefs): void
    {
        $GLOBALS['session'] = ['user' => ['race' => $race, 'specialty' => $specialty, 'prefs' => $prefs]];
    }

    /** On unless Preferences stored it as off: a missing preference and every other value remember. */
    public function testRememberingIsOnUnlessStoredAsOff(): void
    {
        foreach ([[], ['rememberchoices' => '1'], ['rememberchoices' => 1], ['rememberchoices' => true], ['rememberchoices' => 'junk']] as $prefs) {
            self::player('Elf', 'DA', $prefs);
            self::assertTrue(\resurrection_remembering(), json_encode($prefs));
        }
        foreach ([['rememberchoices' => '0'], ['rememberchoices' => 0], ['rememberchoices' => false]] as $prefs) {
            self::player('Elf', 'DA', $prefs);
            self::assertFalse(\resurrection_remembering(), json_encode($prefs));
        }
        self::player('Elf', 'DA', 'not a map');
        self::assertTrue(\resurrection_remembering());
    }

    /** The kill notes the race and the specialty the player has, and leaves every other preference as it is. */
    public function testTheKillNotesTheRaceAndTheSpecialtyAndKeepsTheOtherPreferences(): void
    {
        self::player('Troll', 'TS', ['fightstophealth' => '30', 'fightsummary' => '0']);
        \resurrection_remember_at_kill();
        self::assertSame(['fightstophealth' => '30', 'fightsummary' => '0', 'lastrace' => 'Troll', 'lastspecialty' => 'TS'], $GLOBALS['session']['user']['prefs']);
        // The next kill notes what the player has then.
        $GLOBALS['session']['user']['race'] = 'Elf';
        $GLOBALS['session']['user']['specialty'] = 'MP';
        \resurrection_remember_at_kill();
        self::assertSame('Elf', $GLOBALS['session']['user']['prefs']['lastrace']);
        self::assertSame('MP', $GLOBALS['session']['user']['prefs']['lastspecialty']);
        self::assertSame('30', $GLOBALS['session']['user']['prefs']['fightstophealth']);
    }

    /** A race or a specialty that is not a choice (none yet, or the placeholder race) leaves the earlier note alone. */
    public function testWhatIsNotAChoiceIsNotNoted(): void
    {
        foreach ([['0', ''], [RACE_UNKNOWN, ''], ['', ''], ["Tr\nll", 'TS'], [str_repeat('x', 26), str_repeat('y', 21)]] as [$race, $specialty]) {
            self::player($race, $specialty, ['lastrace' => 'Dwarf', 'lastspecialty' => 'DA']);
            \resurrection_remember_at_kill();
            $prefs = $GLOBALS['session']['user']['prefs'];
            self::assertSame('Dwarf', $prefs['lastrace'], json_encode([$race, $specialty]));
            self::assertSame($specialty === 'TS' ? 'TS' : 'DA', $prefs['lastspecialty'], json_encode([$race, $specialty]));
        }
    }

    /** With remembering off the kill notes nothing and drops the notes of an earlier kill. */
    public function testTheKillDropsTheNotesWhenRememberingIsOff(): void
    {
        self::player('Troll', 'TS', ['rememberchoices' => '0', 'lastrace' => 'Dwarf', 'lastspecialty' => 'DA', 'fightstophealth' => '20']);
        \resurrection_remember_at_kill();
        self::assertSame(['rememberchoices' => '0', 'fightstophealth' => '20'], $GLOBALS['session']['user']['prefs']);
    }

    /** Preferences that are not a loaded map are never replaced by the kill. */
    public function testThePreferencesOfAnUnloadedAccountAreLeftAlone(): void
    {
        self::player('Troll', 'TS', 'a:1:{s:12:"fightsummary";s:1:"0";}');
        \resurrection_remember_at_kill();
        self::assertSame('a:1:{s:12:"fightsummary";s:1:"0";}', $GLOBALS['session']['user']['prefs']);
    }

    /** The pages read a note back only while remembering is on, and only a plain value of the right size. */
    public function testThePagesReadBackOnlyWhatIsValidAndOn(): void
    {
        self::player('0', '', ['lastrace' => 'Troll', 'lastspecialty' => 'TS']);
        self::assertSame('Troll', \resurrection_remembered_race());
        self::assertSame('TS', \resurrection_remembered_specialty());
        self::player('0', '', ['lastrace' => 'Troll', 'lastspecialty' => 'TS', 'rememberchoices' => '0']);
        self::assertSame('', \resurrection_remembered_race());
        self::assertSame('', \resurrection_remembered_specialty());
        foreach ([null, '', 5, ['x'], str_repeat('x', 26), " Troll", "Tr\x00ll", "\xff\xfe"] as $bad) {
            self::player('0', '', ['lastrace' => $bad, 'lastspecialty' => $bad]);
            self::assertSame('', \resurrection_remembered_race(), var_export($bad, true));
            self::assertSame('', \resurrection_remembered_specialty(), var_export($bad, true));
        }
        self::player('0', '', []);
        self::assertSame('', \resurrection_remembered_race());
    }

    /** The module that offers the remembered choice goes first; the others keep their order; an unknown one changes nothing. */
    public function testTheRememberedChoiceIsListedFirstAndTheOthersKeepTheirOrder(): void
    {
        $modules = ['racedwarf', 'raceelf', 'racehuman', 'racetroll'];
        self::assertSame(['racetroll', 'racedwarf', 'raceelf', 'racehuman'], \resurrection_remember_first($modules, 'racetroll'));
        self::assertSame(['racedwarf', 'raceelf', 'racehuman', 'racetroll'], \resurrection_remember_first($modules, 'racedwarf'));
        self::assertSame($modules, \resurrection_remember_first($modules, ''));
        self::assertSame($modules, \resurrection_remember_first($modules, 'racegnome'));
        self::assertSame([], \resurrection_remember_first([], 'racetroll'));
    }

    /** The stored notes follow the rule the pages read them by, and the new flag takes a yes or a no only. */
    public function testThePreferenceStateChecksTheNotesAndTheFlag(): void
    {
        $good = ['lastrace' => 'Troll', 'lastspecialty' => 'TS', 'rememberchoices' => '0'];
        self::assertSame($good, PreferenceState::map($good));
        self::assertSame(['rememberchoices' => 1], PreferenceState::map(['rememberchoices' => 1]));
        self::assertSame(['lastrace' => str_repeat('é', 25), 'lastspecialty' => str_repeat('é', 20)],
            PreferenceState::map(['lastrace' => str_repeat('é', 25), 'lastspecialty' => str_repeat('é', 20)]));
        foreach ([['lastrace' => ''], ['lastrace' => str_repeat('x', 26)], ['lastrace' => "a\nb"], ['lastrace' => 5], ['lastrace' => true],
                  ['lastspecialty' => ''], ['lastspecialty' => str_repeat('x', 21)], ['lastspecialty' => "\xff"], ['rememberchoices' => 'maybe'],
                  ['rememberchoices' => 2]] as $bad) {
            try {
                PreferenceState::map($bad);
                self::fail('Accepted ' . json_encode($bad));
            } catch (\DomainException) {
                self::assertTrue(true);
            }
        }
    }
}
