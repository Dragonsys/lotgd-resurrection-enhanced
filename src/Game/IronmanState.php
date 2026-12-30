<?php
declare(strict_types=1);
namespace Resurrection\Game;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Ironman mode's rules (Maintenance task 151, issue #41), as plain decisions over a player's row and the two settings.
 * Nothing here reads or writes the database: lib/ironman.php feeds it the row and the settings and stores what it answers.
 *
 * A character is an Ironman when its ironman column is 1 or the realm is in Everyone mode. A death that holds an Ironman
 * (ironmandead is 1) lets nothing bring it back until it has spent the realm's number of new days dead: not the new day,
 * not Ramius, and not whatever else raises its hitpoints. The days are counted in ironmandays, one for each new day the
 * player begins while dead, so the rule is exact for any number of days. 0 days means never.
 */
final class IronmanState
{
    /** The realm setting's values. */
    public const OFF = 0;
    public const CHOICE = 1;
    public const EVERYONE = 2;

    /** The most new days a dead Ironman can be held for; 0 is for good. */
    public const MAX_RETURN_DAYS = 30;

    /** How a run ended, as ironman_runs.how keeps it. */
    public const FELL = 'fell';
    public const LEFT = 'left';

    /** The realm mode a stored setting means: anything that is not 1 or 2 is Off. */
    public static function mode(mixed $stored): int
    {
        $value = is_int($stored) ? $stored : (is_string($stored) && preg_match('/\A[0-9]+\z/', $stored) === 1 ? (int)$stored : -1);
        return match ($value) {
            self::CHOICE => self::CHOICE,
            self::EVERYONE => self::EVERYONE,
            default => self::OFF,
        };
    }

    /** The new days a dead Ironman is held for: a stored number held to 0..30, and 1 for anything that is not a number. */
    public static function returnDays(mixed $stored): int
    {
        if (is_int($stored)) return max(0, min(self::MAX_RETURN_DAYS, $stored));
        if (is_string($stored) && preg_match('/\A-?[0-9]{1,9}\z/', $stored) === 1) return max(0, min(self::MAX_RETURN_DAYS, (int)$stored));
        return 1;
    }

    /** @param array<string,mixed> $player */
    private static function flag(array $player, string $key): int
    {
        $value = $player[$key] ?? 0;
        return is_numeric($value) ? max(0, (int)$value) : 0;
    }

    /**
     * Whether the character is an Ironman: its own flag, or a realm where everyone is one.
     * @param array<string,mixed> $player
     */
    public static function is(array $player, int $mode): bool
    {
        return $mode === self::EVERYONE || self::flag($player, 'ironman') === 1;
    }

    /**
     * Whether a death is holding the character among the dead. The realm in Off mode holds nobody; its characters keep
     * their flag and the count, which a later mode picks up again.
     * @param array<string,mixed> $player
     */
    public static function locked(array $player, int $mode): bool
    {
        return $mode !== self::OFF && self::is($player, $mode) && self::flag($player, 'ironmandead') === 1;
    }

    /**
     * Whether the lock is for good: the character is held and the realm lets no one return.
     * @param array<string,mixed> $player
     */
    public static function permanent(array $player, int $mode, int $returnDays): bool
    {
        return $returnDays === 0 && self::locked($player, $mode);
    }

    /**
     * What the Ironman rule does to the fields it owns at the start of a request, for the lib/common.php recompute of alive
     * from hitpoints. Returns only the fields that change. A character that is dead is marked as dead with no days spent,
     * and is dead when it has 0 hitpoints or when the account says it is not alive (its stored alive is 0), however the
     * hitpoints came to be above 0: a death that left some hitpoints behind, or something that raised them afterwards,
     * does not let the recompute make the character alive again. A marked character whose hitpoints something raised is
     * put back to 0; in Everyone mode the flag is set; and where the lock does not apply (Off mode, or not an Ironman) a
     * character that is alive again loses any mark. Whatever the answer, the caller sets alive from the hitpoints it ends with.
     * What brings a dead character back on purpose (the new day, Ramius, a staff edit) sets alive as well as the hitpoints.
     * @param array<string,mixed> $player the row's hitpoints, alive (when it has it), ironman, ironmandead and ironmandays
     * @return array<string,int>
     */
    public static function hold(array $player, int $mode): array
    {
        $changes = [];
        $hitpoints = is_numeric($player['hitpoints'] ?? null) ? (int)$player['hitpoints'] : 0;
        $dead = self::flag($player, 'ironmandead') === 1;
        if ($mode === self::EVERYONE && self::flag($player, 'ironman') !== 1) $changes['ironman'] = 1;
        if ($mode === self::OFF || !self::is($player, $mode)) {
            if ($hitpoints > 0 && $dead) { $changes['ironmandead'] = 0; $changes['ironmandays'] = 0; }
            return $changes;
        }
        $stored = $player['alive'] ?? null;
        $notAlive = $stored !== null && $stored !== '' && !filter_var($stored, FILTER_VALIDATE_BOOLEAN);
        if ($hitpoints <= 0) {
            if (!$dead) { $changes['ironmandead'] = 1; $changes['ironmandays'] = 0; }
        } elseif ($dead || $notAlive) {
            if (!$dead) { $changes['ironmandead'] = 1; $changes['ironmandays'] = 0; }
            $changes['hitpoints'] = 0;
        }
        return $changes;
    }

    /**
     * What this new day does for a dead character: whether it stays dead, the days it has now spent and how many are left.
     * A character that is not held is not affected. With 0 return days a held character stays for good.
     * @param array<string,mixed> $player
     * @return array{held:bool,stays:bool,days:int,left:int,forever:bool}
     */
    public static function newDay(array $player, int $mode, int $returnDays): array
    {
        if (!self::locked($player, $mode)) return ['held' => false, 'stays' => false, 'days' => 0, 'left' => 0, 'forever' => false];
        $days = self::flag($player, 'ironmandays') + 1;
        if ($returnDays === 0) return ['held' => true, 'stays' => true, 'days' => $days, 'left' => 0, 'forever' => true];
        return ['held' => true, 'stays' => $days < $returnDays, 'days' => $days, 'left' => max(0, $returnDays - $days), 'forever' => false];
    }

    /**
     * The new days still to spend dead, counting the next one, or null for good or when not held.
     * @param array<string,mixed> $player
     */
    public static function daysLeft(array $player, int $mode, int $returnDays): ?int
    {
        if (!self::locked($player, $mode) || $returnDays === 0) return null;
        return max(1, $returnDays - self::flag($player, 'ironmandays'));
    }

    /**
     * Whether a living character may turn Ironman on: the realm lets players choose, and it is not one yet.
     * @param array<string,mixed> $player
     */
    public static function canOptIn(array $player, int $mode): bool
    {
        return $mode === self::CHOICE && self::flag($player, 'ironman') !== 1;
    }

    /**
     * Whether the player may lay the character to rest and start a new one. Only an Ironman can: a character that is not
     * one has no run to end. In Everyone mode there is no leaving, except for a character that fell for good.
     * @param array<string,mixed> $player
     */
    public static function canStartOver(array $player, int $mode, int $returnDays): bool
    {
        if (!self::is($player, $mode)) return false;
        return $mode !== self::EVERYONE || self::permanent($player, $mode, $returnDays);
    }

    /** What the new character is: in Everyone mode always an Ironman, in Off mode never, and where players choose, what they chose. */
    public static function newCharacterIronman(int $mode, bool $chosen): bool
    {
        return match ($mode) {
            self::EVERYONE => true,
            self::CHOICE => $chosen,
            default => false,
        };
    }
}
