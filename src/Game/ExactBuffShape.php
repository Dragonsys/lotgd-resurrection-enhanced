<?php
declare(strict_types=1);
namespace Resurrection\Game;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The exact check of a buff a specialty writes, which the game's own specialty (SpecialtyBuffState) and the specialty
 * modules (`exact_buffs`, docs/MODULE-AUTHOR-GUIDE.md) share. A shape is the buff as its writer stores it: the keys in
 * their order, each with the value it must hold, `null` for a whole number the writer works out when the buff is made, and
 * `rounds` for the longest duration (the buff may have fewer left). Text is trusted source text, including the colour codes
 * and substitution markers. Besides the shape's keys a buff may hold only the runtime flags the battle adds
 * (`used`, `suspended`, `fields_calculated`, `tempstats_calculated`); a shape that has a `startmsg` may leave it out, as
 * the later rounds of a buff do.
 *
 * Maintenance task 171 (issue #281) took this out of SpecialtyBuffState, whose shapes named all three bundled specialties,
 * so that each module keeps its own shapes and the game names none of them.
 */
final class ExactBuffShape
{
    /**
     * The buff as the shape allows it, or DomainException. `suspended` is written as 1 or 0 by suspend_buffs() and
     * unsuspend_buffs() (PvP, training), as 1.1.2 did; the shape's type is a boolean, so it is read as one first. The buff is
     * returned as it was given, in its own order, with that one change.
     *
     * @param array<string, mixed> $shape
     * @return array<array-key, mixed>
     */
    public static function read(array $shape, mixed $buff): array
    {
        if (!is_array($buff)) throw new \DomainException('Invalid specialty buff.');
        if (array_key_exists('suspended', $buff) && in_array($buff['suspended'], [0, 1], true)) $buff['suspended'] = (bool)$buff['suspended'];
        self::validate($shape, $buff);
        return $buff;
    }

    /**
     * @param array<string, mixed> $shape
     */
    public static function validate(array $shape, mixed $buff): void
    {
        if (!is_array($buff)) throw new \DomainException('Invalid specialty buff.');
        $optional = ['startmsg','used','suspended','fields_calculated','tempstats_calculated'];
        if (array_diff(array_keys($buff),[...array_keys($shape),...$optional]) !== [] ||
            array_diff(array_keys($shape),['startmsg',...array_keys($buff)]) !== []) {
            throw new \DomainException('Invalid specialty buff fields.');
        }
        foreach ($shape as $key=>$expected) {
            if ($key === 'startmsg' && !array_key_exists($key,$buff)) continue;
            $value = $buff[$key];
            if ($key === 'rounds') {
                if (!is_int($value) || $value < 1 || $value > $expected) throw new \DomainException('Invalid specialty duration.');
            } elseif ($expected === null) {
                self::number($key === 'regen' && is_string($value) && preg_match('/^[1-9][0-9]*$/D',$value) ? (float)$value : $value);
            } elseif ($value !== $expected) {
                throw new \DomainException('Invalid specialty effect.');
            }
        }
        foreach (['suspended','fields_calculated','tempstats_calculated'] as $key) {
            if (array_key_exists($key,$buff) && !is_bool($buff[$key])) throw new \DomainException('Invalid specialty flag.');
        }
        if (array_key_exists('used',$buff) && !in_array($buff['used'],[0,1],true)) throw new \DomainException('Invalid specialty use flag.');
    }

    /** A whole number the writer works out when it makes the buff: from 0 to 2147483647. */
    public static function number(mixed $value): void
    {
        if ((!is_int($value) && !is_float($value)) || !is_finite((float)$value) ||
            $value < 0 || $value > 2147483647 || floor((float)$value) != $value) {
            throw new \DomainException('Invalid specialty statistic.');
        }
    }
}
