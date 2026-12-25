<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\IronmanLockedException;
use Resurrection\Game\IronmanState;
use Resurrection\Game\RamiusState;

/**
 * Ironman mode's rules (Maintenance task 151, issue #41; src/Game/IronmanState.php): who is an Ironman, when a death holds
 * a character, how the new days count, who may opt in or start over, and that Ramius's resurrection is closed to a held
 * character. None of it needs a database; the same rules at work in the game's code are IronmanModeTest, and the pages are
 * tests/tooling/test_ironman_http.py.
 */
final class IronmanStateTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!\defined('RESURRECTION_ENTRY')) \define('RESURRECTION_ENTRY', true);
    }

    /** @return array<string,mixed> */
    private static function dead(int $ironman = 1, int $dead = 1, int $days = 0): array
    {
        return ['ironman' => (string)$ironman, 'ironmandead' => (string)$dead, 'ironmandays' => (string)$days, 'hitpoints' => '0'];
    }

    public function testTheModeAndTheNumberOfDaysAreReadSafely(): void
    {
        foreach ([[0, 0], ['0', 0], [1, 1], ['1', 1], [2, 2], ['2', 2], ['3', 0], [3, 0], [-1, 0], ['-1', 0], ['', 0], [null, 0], ['x', 0], ['1.5', 0], [' 1', 0], [true, 0], [[], 0]] as [$stored, $mode]) {
            self::assertSame($mode, IronmanState::mode($stored), var_export($stored, true));
        }
        foreach ([[0, 0], ['0', 0], [1, 1], ['1', 1], ['7', 7], ['30', 30], ['31', 30], [31, 30], ['999999999', 30], ['-5', 0], [-5, 0]] as [$stored, $days]) {
            self::assertSame($days, IronmanState::returnDays($stored), var_export($stored, true));
        }
        // A value that is not a number is the default, one day; it must not mean "for good".
        foreach (['', 'x', null, '1.5', ' 3', '1e1', true, [], '9999999999'] as $stored) {
            self::assertSame(1, IronmanState::returnDays($stored), var_export($stored, true));
        }
    }

    public function testWhoIsAnIronmanAndWhenADeathHoldsTheCharacter(): void
    {
        foreach ([IronmanState::OFF, IronmanState::CHOICE, IronmanState::EVERYONE] as $mode) {
            foreach ([0, 1] as $flag) {
                foreach ([0, 1] as $dead) {
                    $player = ['ironman' => $flag, 'ironmandead' => $dead];
                    $is = $mode === IronmanState::EVERYONE || $flag === 1;
                    self::assertSame($is, IronmanState::is($player, $mode), "is: mode $mode flag $flag");
                    // The lock applies while the realm has Ironman mode on, to an Ironman whose death is marked.
                    self::assertSame($mode !== IronmanState::OFF && $is && $dead === 1, IronmanState::locked($player, $mode), "locked: mode $mode flag $flag dead $dead");
                }
            }
        }
        // Missing or odd stored values are not an Ironman and not held.
        foreach ([[], ['ironman' => ''], ['ironman' => 'x', 'ironmandead' => 'x'], ['ironman' => '2', 'ironmandead' => '2'], ['ironman' => -1, 'ironmandead' => -1]] as $player) {
            self::assertFalse(IronmanState::is($player, IronmanState::CHOICE), json_encode($player));
            self::assertFalse(IronmanState::locked($player, IronmanState::CHOICE), json_encode($player));
        }
        self::assertFalse(IronmanState::locked(['ironman' => 1], IronmanState::CHOICE), 'alive, not marked');
    }

    public function testADeathIsMarkedWhereverTheHitpointsWentToZero(): void
    {
        $mode = IronmanState::CHOICE;
        // An Ironman at 0 hitpoints is marked, with no days spent.
        self::assertSame(['ironmandead' => 1, 'ironmandays' => 0], IronmanState::hold(['ironman' => 1, 'hitpoints' => 0, 'ironmandead' => 0, 'ironmandays' => 4], $mode));
        self::assertSame(['ironmandead' => 1, 'ironmandays' => 0], IronmanState::hold(['ironman' => 1, 'hitpoints' => '-3', 'ironmandead' => 0], $mode));
        // Marked and still dead: nothing changes, and the count is not reset by a request.
        self::assertSame([], IronmanState::hold(self::dead(1, 1, 2), $mode));
        // Marked, but something raised the hitpoints (a module, an item, a staff edit): put back to 0.
        self::assertSame(['hitpoints' => 0], IronmanState::hold(['ironman' => 1, 'ironmandead' => 1, 'ironmandays' => 1, 'hitpoints' => 25], $mode));
        // An Ironman who is alive and not marked is left alone.
        self::assertSame([], IronmanState::hold(['ironman' => 1, 'hitpoints' => 40, 'ironmandead' => 0], $mode));
        // A character that is not an Ironman is never marked.
        self::assertSame([], IronmanState::hold(['ironman' => 0, 'hitpoints' => 0, 'ironmandead' => 0], $mode));
    }

    public function testADeadIronmanWhoseDeathLeftHitpointsBehindIsMarkedAndPutBackAtZero(): void
    {
        // The test site's stuck character: alive 0 and 5 hitpoints with no mark. The recompute of alive from the hitpoints would make it alive again.
        self::assertSame(['ironmandead' => 1, 'ironmandays' => 0, 'hitpoints' => 0], IronmanState::hold(['ironman' => 1, 'alive' => 0, 'hitpoints' => 5, 'ironmandead' => 0, 'ironmandays' => 3], IronmanState::CHOICE));
        self::assertSame(['ironmandead' => 1, 'ironmandays' => 0, 'hitpoints' => 0], IronmanState::hold(['ironman' => '1', 'alive' => '0', 'hitpoints' => '5', 'ironmandead' => '0'], IronmanState::CHOICE));
        self::assertSame(['ironman' => 1, 'ironmandead' => 1, 'ironmandays' => 0, 'hitpoints' => 0], IronmanState::hold(['ironman' => 0, 'alive' => 0, 'hitpoints' => 5, 'ironmandead' => 0], IronmanState::EVERYONE));
        // Marked already: only the hitpoints are put back, the count is kept.
        self::assertSame(['hitpoints' => 0], IronmanState::hold(['ironman' => 1, 'alive' => 0, 'hitpoints' => 5, 'ironmandead' => 1, 'ironmandays' => 2], IronmanState::CHOICE));
        // A living Ironman, a session with no alive in it, a character that is not an Ironman and the mode off are all left alone.
        self::assertSame([], IronmanState::hold(['ironman' => 1, 'alive' => 1, 'hitpoints' => 5, 'ironmandead' => 0], IronmanState::CHOICE));
        self::assertSame([], IronmanState::hold(['ironman' => 1, 'hitpoints' => 5, 'ironmandead' => 0], IronmanState::CHOICE));
        self::assertSame([], IronmanState::hold(['ironman' => 0, 'alive' => 0, 'hitpoints' => 5, 'ironmandead' => 0], IronmanState::CHOICE));
        self::assertSame([], IronmanState::hold(['ironman' => 1, 'alive' => 0, 'hitpoints' => 5, 'ironmandead' => 0], IronmanState::OFF));
    }

    public function testEveryoneModeSetsTheFlagAndOffModeReleasesTheMark(): void
    {
        self::assertSame(['ironman' => 1, 'ironmandead' => 1, 'ironmandays' => 0], IronmanState::hold(['ironman' => 0, 'hitpoints' => 0, 'ironmandead' => 0], IronmanState::EVERYONE));
        self::assertSame(['ironman' => 1], IronmanState::hold(['ironman' => 0, 'hitpoints' => 9, 'ironmandead' => 0], IronmanState::EVERYONE));
        // Off: nobody is held. A mark left from before goes once the character is alive again (the new day or staff did it), and a character that is
        // still dead keeps its mark and its count, which a later mode picks up again.
        self::assertSame(['ironmandead' => 0, 'ironmandays' => 0], IronmanState::hold(['ironman' => 1, 'hitpoints' => 12, 'ironmandead' => 1, 'ironmandays' => 2], IronmanState::OFF));
        self::assertSame([], IronmanState::hold(['ironman' => 1, 'hitpoints' => 0, 'ironmandead' => 1, 'ironmandays' => 2], IronmanState::OFF));
        self::assertSame([], IronmanState::hold(['ironman' => 1, 'hitpoints' => 0, 'ironmandead' => 0], IronmanState::OFF), 'a death is not marked while the mode is off');
    }

    /** @return array<string,list<int>> days to hold => the new days a dead Ironman stays dead through (as the answers give them) */
    public static function holdLengths(): array
    {
        return ['0, for good' => [0], '1, the next new day' => [1], '2' => [2], '3' => [3], '7' => [7], '30' => [30]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('holdLengths')]
    public function testAHeldCharacterReturnsOnTheRightNewDayAndAHardModeOneNever(int $hold): void
    {
        foreach ([IronmanState::CHOICE, IronmanState::EVERYONE] as $mode) {
            $player = self::dead();
            $stayed = 0;
            for ($day = 1; $day <= 40; $day++) {
                $answer = IronmanState::newDay($player, $mode, $hold);
                self::assertTrue($answer['held']);
                if (!$answer['stays']) break;
                self::assertSame($hold === 0, $answer['forever']);
                self::assertSame($day, $answer['days']);
                $stayed++;
                $player['ironmandays'] = (string)$answer['days'];
                if ($hold > 0) {
                    self::assertSame($hold - $day, $answer['left'], "days left after day $day of $hold");
                    self::assertSame($hold - $day + 1, IronmanState::daysLeft(self::dead(1, 1, $day - 1), $mode, $hold));
                }
            }
            if ($hold === 0) {
                self::assertSame(40, $stayed, 'for good: it never returns');
                self::assertNull(IronmanState::daysLeft($player, $mode, 0));
                self::assertTrue(IronmanState::permanent($player, $mode, 0));
            } else {
                // The new day that begins on the last of the days brings it back: 1 means the very next new day.
                self::assertSame($hold - 1, $stayed, "held for $hold");
                self::assertFalse(IronmanState::permanent($player, $mode, $hold));
            }
        }
    }

    public function testTheNewDayLeavesACharacterThatIsNotHeldAlone(): void
    {
        $none = ['held' => false, 'stays' => false, 'days' => 0, 'left' => 0, 'forever' => false];
        self::assertSame($none, IronmanState::newDay(['ironman' => 0, 'ironmandead' => 0], IronmanState::CHOICE, 5));
        self::assertSame($none, IronmanState::newDay(['ironman' => 1, 'ironmandead' => 0], IronmanState::CHOICE, 0), 'alive');
        self::assertSame($none, IronmanState::newDay(self::dead(0, 1), IronmanState::CHOICE, 3), 'not an Ironman');
        self::assertSame($none, IronmanState::newDay(self::dead(1, 1, 1), IronmanState::OFF, 3), 'mode off');
        self::assertNull(IronmanState::daysLeft(self::dead(1, 0), IronmanState::CHOICE, 3));
    }

    public function testOnlyAPlayerWhoMayChooseCanOptInAndNobodyCanOptOut(): void
    {
        self::assertTrue(IronmanState::canOptIn(['ironman' => 0], IronmanState::CHOICE));
        self::assertFalse(IronmanState::canOptIn(['ironman' => 1], IronmanState::CHOICE), 'it cannot be turned on twice');
        self::assertFalse(IronmanState::canOptIn(['ironman' => 0], IronmanState::OFF));
        self::assertFalse(IronmanState::canOptIn(['ironman' => 0], IronmanState::EVERYONE), 'everyone is one already');
        // Leaving is the new character, and only an Ironman has a run to end; with everyone one, only a character that fell for good may.
        self::assertTrue(IronmanState::canStartOver(['ironman' => 1], IronmanState::CHOICE, 1));
        self::assertTrue(IronmanState::canStartOver(['ironman' => 1], IronmanState::OFF, 1), 'the flag stays with the mode off, and so does the way out');
        self::assertFalse(IronmanState::canStartOver(['ironman' => 0], IronmanState::CHOICE, 1));
        self::assertFalse(IronmanState::canStartOver(['ironman' => 0], IronmanState::OFF, 1));
        self::assertFalse(IronmanState::canStartOver(['ironman' => 1], IronmanState::EVERYONE, 1), 'no leaving where everyone is one');
        self::assertFalse(IronmanState::canStartOver(self::dead(1, 1, 3), IronmanState::EVERYONE, 5), 'dead, but it will return');
        self::assertTrue(IronmanState::canStartOver(self::dead(1, 1, 3), IronmanState::EVERYONE, 0), 'fell for good, hard mode');
        self::assertTrue(IronmanState::canStartOver(self::dead(0, 1, 0), IronmanState::EVERYONE, 0), 'everyone is one, so a hard-mode death may start again');
    }

    public function testTheNewCharacterIsAnIronmanAsTheRealmAndThePlayerSay(): void
    {
        self::assertTrue(IronmanState::newCharacterIronman(IronmanState::EVERYONE, false));
        self::assertTrue(IronmanState::newCharacterIronman(IronmanState::EVERYONE, true));
        self::assertTrue(IronmanState::newCharacterIronman(IronmanState::CHOICE, true));
        self::assertFalse(IronmanState::newCharacterIronman(IronmanState::CHOICE, false));
        self::assertFalse(IronmanState::newCharacterIronman(IronmanState::OFF, true), 'a choice made for a mode that is now off does not count');
        self::assertFalse(IronmanState::newCharacterIronman(IronmanState::OFF, false));
    }

    public function testRamiusResurrectionIsClosedToAHeldIronmanAndOnlyToOne(): void
    {
        $dead = ['alive' => '0', 'hitpoints' => '0', 'level' => '6', 'soulpoints' => '0', 'gravefights' => '0', 'deathpower' => '100',
            'lastnewday' => '2026-10-04', 'badguy' => '', 'specialinc' => '', 'maxhitpoints' => '100', 'age' => '1', 'resurrections' => '2'];
        // The same death, with enough favor and the day right, is resurrectable as before...
        RamiusState::eligible($dead, '2026-10-04');
        RamiusState::eligible($dead, '2026-10-04', true, false);
        // ...and closed once an Ironman's death is holding the character, whatever favor it has.
        foreach ([100, 5000, 4294967295] as $favor) {
            try {
                RamiusState::eligible(array_replace($dead, ['deathpower' => $favor]), '2026-10-04', true, true);
                self::fail('A held Ironman was eligible for Ramius with favor ' . $favor);
            } catch (IronmanLockedException $error) {
                self::assertInstanceOf(\DomainException::class, $error, 'a refusal like the other ones');
            }
        }
        // Asked without the favor test (the question page), the lock still names itself, so the caller decides when to ask.
        $this->expectException(IronmanLockedException::class);
        RamiusState::eligible($dead, '2026-10-04', false, true);
    }
}
