<?php
declare(strict_types=1);
namespace Modules\SpecialtyDarkArts;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The exact shape of the one companion Dark Arts creates, the skeleton warrior (the module's `exact_companions`, answered by
 * `specialtydarkarts_exactcompanion()`). The game's companion check asks the module for it wherever the module is installed,
 * on or off, and reads a companion of that name as any other when it is not (maintenance task 171, issue #281; the game's
 * core kept this shape until then).
 */
final class SkeletonCompanionState
{
    /** The exact producer schema; the companion list and every other companion are CompanionState's. */
    public static function validate(mixed $state): void
    {
        $required = ['name','hitpoints','maxhitpoints','attack','defense','dyingtext','abilities','ignorelimit'];
        if (!is_array($state) || array_diff($required, array_keys($state)) !== [] ||
            array_diff(array_keys($state), [...$required, 'used', 'suspended']) !== []) {
            throw new \DomainException('Invalid skeleton companion.');
        }
        if ($state['name'] !== '`4Skeleton Warrior' ||
            $state['dyingtext'] !== '`$Your skeleton warrior crumbles to dust.`n' ||
            $state['abilities'] !== ['fight'=>true] || $state['ignorelimit'] !== true) {
            throw new \DomainException('Invalid skeleton companion.');
        }
        foreach (['used','suspended'] as $flag) {
            if (array_key_exists($flag, $state) && !is_bool($state[$flag])) {
                throw new \DomainException('Invalid skeleton flag.');
            }
        }
        foreach (['hitpoints','maxhitpoints','attack','defense'] as $field) {
            $number = $state[$field];
            if ((!is_int($number) && !is_float($number)) || !is_finite((float)$number) ||
                $number <= 0 || $number > 2147483647) {
                throw new \DomainException('Invalid skeleton statistic.');
            }
        }
        if ($state['hitpoints'] > $state['maxhitpoints']) {
            throw new \DomainException('Invalid skeleton health.');
        }
        // Creation level is recoverable from max HP. Do not bind to today's player
        // level: the skeleton survives training and New Day. Dragon reset removes it.
        $level = round(($state['maxhitpoints'] - 10) / 3.33);
        if ($level < 1 || $state['maxhitpoints'] != round($level * 3.33) + 10 ||
            $state['attack'] != round($level / 4 + 2) * round($level / 3 + 2) + 1.5 ||
            $state['defense'] != floor($level / 3) * ceil($level / 6 + 2) + 2.5) {
            throw new \DomainException('Invalid skeleton creation statistics.');
        }
    }
}
