<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * What the active buffs add up to on the character panel (maintenance task 91, issue #28): resurrection_buff_totals()
 * and resurrection_buff_percent() in lib/pageparts.php, run in a PHP process of their own. The panel's rows are
 * CharacterPanelTest's; here the totals themselves, and that they agree with what combat does with the same buffs
 * (lib/battle-buffs.php activate_buffs()).
 */
final class BuffTotalsTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /** Every kind of buff the totals read, each with a name and the rounds it has left. */
    private const array BUFFS = [
        'pony' => ['name' => 'Pony', 'rounds' => 12, 'atkmod' => 1.2, 'defmod' => 1.1, 'schema' => ''],
        'rage' => ['name' => 'Rage', 'rounds' => 5, 'atkmod' => 1.1, 'dmgmod' => 1.25, 'badguydefmod' => 0.9, 'schema' => ''],
        'fear' => ['name' => 'Fear', 'rounds' => -1, 'badguyatkmod' => 0.8, 'badguydmgmod' => 1.1, 'schema' => ''],
        'troll' => ['name' => 'Troll', 'rounds' => 7, 'regen' => 3, 'lifetap' => 0.1, 'schema' => ''],
        'bite' => ['name' => 'Bite', 'rounds' => 3, 'lifetap' => 0.05, 'damageshield' => 0.25, 'regen' => -1, 'schema' => ''],
        'imps' => ['name' => 'Imps', 'rounds' => 4, 'minioncount' => 2, 'minbadguydamage' => 1, 'maxbadguydamage' => 4, 'schema' => ''],
        'ward' => ['name' => 'Ward', 'rounds' => 2, 'invulnerable' => 1, 'schema' => ''],
        'asleep' => ['name' => 'Asleep', 'rounds' => 9, 'suspended' => 1, 'atkmod' => 3, 'regen' => 50, 'invulnerable' => 1, 'schema' => ''],
    ];

    public function testNothingIsTotalledWithoutBuffsOrWhenNoneDoesAnything(): void
    {
        self::assertSame([], $this->totals([]));
        self::assertSame([], $this->totals(['asleep' => self::BUFFS['asleep']]));
        // A modifier of exactly 1, a regeneration or life tap of 0, a flag that is off, a minion with no count.
        self::assertSame([], $this->totals(['plain' => ['name' => 'Plain', 'rounds' => 3, 'atkmod' => 1, 'defmod' => 1.0, 'regen' => 0,
            'lifetap' => 0, 'damageshield' => 0.0, 'invulnerable' => 0, 'minioncount' => 0, 'maxbadguydamage' => 5, 'schema' => '']]));
        // A buff that is not an array, and a list that is not one, are nothing.
        self::assertSame([], $this->totals(['odd' => 'text']));
        self::assertSame([], $this->totals(null));
    }

    public function testModifiersMultiplyAndTheFewestRoundsAreKept(): void
    {
        $totals = $this->byKey($this->totals(['pony' => self::BUFFS['pony'], 'rage' => self::BUFFS['rage'], 'fear' => self::BUFFS['fear'],
            'asleep' => self::BUFFS['asleep']]));
        // 1.2 x 1.1, the suspended 3 left out; the fewest rounds that run out, and -1 (until removed) never counts.
        self::assertEqualsWithDelta(1.32, $totals['atkmod']['value'], 1e-9);
        self::assertSame([2, 5], [$totals['atkmod']['buffs'], $totals['atkmod']['rounds']]);
        self::assertEqualsWithDelta(1.1, $totals['defmod']['value'], 1e-9);
        self::assertSame([1, 12], [$totals['defmod']['buffs'], $totals['defmod']['rounds']]);
        self::assertEqualsWithDelta(1.25, $totals['dmgmod']['value'], 1e-9);
        self::assertEqualsWithDelta(0.9, $totals['badguydefmod']['value'], 1e-9);
        // A buff that lasts until removed: a total with no rounds.
        self::assertEqualsWithDelta(0.8, $totals['badguyatkmod']['value'], 1e-9);
        self::assertSame([1, null], [$totals['badguyatkmod']['buffs'], $totals['badguyatkmod']['rounds']]);
        // The order is the panel's: the modifiers first, in a fixed order whatever the buffs' order.
        self::assertSame(['atkmod', 'defmod', 'dmgmod', 'badguyatkmod', 'badguydefmod', 'badguydmgmod'], array_keys($totals));
    }

    public function testFlatEffectsAddUp(): void
    {
        $totals = $this->byKey($this->totals(['troll' => self::BUFFS['troll'], 'bite' => self::BUFFS['bite'], 'imps' => self::BUFFS['imps'],
            'ward' => self::BUFFS['ward'], 'imps2' => self::BUFFS['imps'] + ['rounds' => 9]]));
        self::assertEqualsWithDelta(0.15, $totals['lifetap']['value'], 1e-9);
        self::assertEqualsWithDelta(0.25, $totals['damageshield']['value'], 1e-9);
        self::assertSame(2, $totals['regen']['value']);
        self::assertSame([2, 3], [$totals['regen']['buffs'], $totals['regen']['rounds']]);
        // Two imps buffs of 2 minions doing 1 to 4: 4 minions, 4 to 16 a round (the 9-round copy runs out later).
        self::assertSame([4, 4, 16], $totals['minioncount']['value']);
        self::assertSame([2, 4], [$totals['minioncount']['buffs'], $totals['minioncount']['rounds']]);
        self::assertTrue($totals['invulnerable']['value']);
        self::assertSame([1, 2], [$totals['invulnerable']['buffs'], $totals['invulnerable']['rounds']]);
    }

    public function testWhatCannotBeReadReliablyIsLeftOut(): void
    {
        // A text that is not a number (an expression not worked out) is not multiplied.
        self::assertSame([], $this->totals(['x' => ['name' => 'X', 'rounds' => 3, 'atkmod' => '<level>/2', 'regen' => 'lots', 'schema' => '']]));
        // Text digits are numbers, as 1.1.2 stored them.
        $totals = $this->byKey($this->totals(['x' => ['name' => 'X', 'rounds' => 3, 'atkmod' => '1.5', 'regen' => '4', 'schema' => '']]));
        self::assertEqualsWithDelta(1.5, $totals['atkmod']['value'], 1e-9);
        self::assertSame(4, $totals['regen']['value']);
        // A minion that hurts the player (no maximum for the enemy) and one that would heal the enemy: not a bonus, or
        // not what the buff says.
        self::assertSame([], $this->totals(['trap' => ['name' => 'Trap', 'rounds' => 3, 'minioncount' => 3, 'mingoodguydamage' => 1,
            'maxgoodguydamage' => 5, 'schema' => '']]));
        self::assertSame([], $this->totals(['heal' => ['name' => 'Heal', 'rounds' => 3, 'minioncount' => 1, 'minbadguydamage' => -2,
            'maxbadguydamage' => 3, 'schema' => '']]));
        // Companions' modifiers, temporary stats and the rules (must-hit, allow-in, survive the new day) are not totalled.
        self::assertSame([], $this->totals(['y' => ['name' => 'Y', 'rounds' => 3, 'compatkmod' => 2, 'compdefmod' => 2, 'aura' => 1,
            'tempstat-attack' => 5, 'tempstat-defense' => 5, 'tempstat-maxhitpoints' => 9, 'goodmusthit' => 1, 'badmusthit' => 1,
            'allowinpvp' => 1, 'allowintrain' => 1, 'allowintravel' => 1, 'expireafterfight' => 1, 'survivenewday' => 1,
            'survive_newday' => 1, 'schema' => '']]));
        // Modifiers that cancel out to the tenth of a percent: nothing. Just off it: shown.
        self::assertSame([], $this->totals(['a' => ['name' => 'A', 'rounds' => 3, 'atkmod' => 1.25, 'schema' => ''],
            'b' => ['name' => 'B', 'rounds' => 3, 'atkmod' => 0.8, 'schema' => '']]));
        self::assertSame(['atkmod'], array_keys($this->byKey($this->totals(['a' => ['name' => 'A', 'rounds' => 3, 'atkmod' => 1.01, 'schema' => '']]))));
    }

    public function testAModifierIsWrittenAsASignedPercentWithItsTenths(): void
    {
        $code = 'require "lib/pageparts.php"; echo json_encode(array_map("resurrection_buff_percent", [1.2, 0.9, 1.325, 1.32, 0.75, 1.0, 2, 0.5, 1.001]));';
        self::assertSame(['+20%', '-10%', '+32.5%', '+32%', '-25%', '0%', '+100%', '-50%', '+0.1%'], json_decode($this->php($code, ''), true));
    }

    /**
     * Combat and the panel read the same buffs the same way: for several lists, activate_buffs()'s products and sums are
     * the totals' (the panel multiplies attack and defense for its rows the same way).
     */
    public function testTheTotalsAgreeWithWhatCombatDoes(): void
    {
        $lists = [
            ['pony', 'rage', 'fear'], ['troll', 'bite'], ['pony', 'bite', 'imps', 'ward'], ['rage', 'asleep'],
            ['pony', 'rage', 'fear', 'troll', 'bite', 'imps', 'ward', 'asleep'],
        ];
        $code = <<<'PHP'
            define('RESURRECTION_ENTRY', true);
            function tlschema($schema = false) {}
            function output() {}
            function output_notl() {}
            function sprintf_translate() { return ''; }
            require "lib/battle-buffs.php";
            require "lib/pageparts.php";
            $in = json_decode(stream_get_contents(STDIN), true);
            $session = ['bufflist' => $in, 'user' => ['hitpoints' => 10, 'maxhitpoints' => 10, 'sex' => 0, 'weapon' => 'w', 'armor' => 'a', 'name' => 'n']];
            $badguy = ['istarget' => false, 'dead' => true, 'creaturename' => 'c', 'creatureweapon' => 'cw'];
            $offense = activate_buffs('offense');
            $defense = activate_buffs('defense');
            echo json_encode(['combat' => [
                'atkmod' => $offense['atkmod'], 'dmgmod' => $offense['dmgmod'], 'badguydefmod' => $offense['badguydefmod'],
                'defmod' => $defense['defmod'], 'badguyatkmod' => $defense['badguyatkmod'], 'badguydmgmod' => $defense['badguydmgmod'],
                'lifetap' => array_sum(array_column($defense['lifetap'], 'lifetap')),
                'damageshield' => array_sum(array_column($defense['dmgshield'], 'damageshield')),
                'invulnerable' => $defense['invulnerable'],
            ], 'totals' => resurrection_buff_totals($in)]);
            PHP;
        foreach ($lists as $names) {
            $buffs = array_intersect_key(self::BUFFS, array_flip($names));
            $out = json_decode($this->php($code, json_encode($buffs, JSON_THROW_ON_ERROR)), true);
            $totals = $this->byKey($out['totals']);
            foreach (['atkmod', 'dmgmod', 'badguydefmod', 'defmod', 'badguyatkmod', 'badguydmgmod', 'lifetap', 'damageshield'] as $key) {
                $combat = (float)$out['combat'][$key];
                $neutral = in_array($key, ['lifetap', 'damageshield'], true) ? 0.0 : 1.0;
                self::assertEqualsWithDelta($totals[$key]['value'] ?? $neutral, $combat, 1e-9, implode(',', $names) . ' ' . $key);
            }
            self::assertSame((bool)$out['combat']['invulnerable'], isset($totals['invulnerable']), implode(',', $names));
        }
    }

    /** @return list<array{key: string, value: mixed, buffs: int, rounds: int|null}> */
    private function totals(mixed $bufflist): array
    {
        return json_decode($this->php('require "lib/pageparts.php"; echo json_encode(resurrection_buff_totals(json_decode(stream_get_contents(STDIN), true)));',
            json_encode($bufflist, JSON_THROW_ON_ERROR)), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array{key: string, value: mixed, buffs: int, rounds: int|null}> $totals
     * @return array<string, array{key: string, value: mixed, buffs: int, rounds: int|null}>
     */
    private function byKey(array $totals): array
    {
        return array_column($totals, null, 'key');
    }

    /** Runs the code in a PHP process of its own from the tree's root; any PHP message ends it with an error (task 22f). */
    private function php(string $code, string $stdin): string
    {
        $code = 'set_error_handler(static function (int $s, string $m, string $f, int $l): never { throw new ErrorException($m, 0, $s, $f, $l); }); ' . $code;
        $process = proc_open([PHP_BINARY, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, (string)realpath(self::ROOT));
        self::assertIsResource($process);
        fwrite($pipes[0], $stdin);
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]);
        self::assertSame([0, ''], [proc_close($process), $err], $err . $out);
        return $out;
    }
}
