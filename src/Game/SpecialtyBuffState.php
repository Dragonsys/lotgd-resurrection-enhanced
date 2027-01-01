<?php
declare(strict_types=1);
namespace Resurrection\Game;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/ExactBuffShape.php';

/** Exact vocabulary of the buffs of the game's own specialty, the mystical powers, above the unchanged scalar reader.
 * Text is trusted source text, including LoGD colors and substitution markers.
 * null entries below are numeric producer fields checked separately (ExactBuffShape).
 * The buffs of the specialty modules are checked by the modules (maintenance task 171, issue #281).
 */
final class SpecialtyBuffState
{
    /** The schema the buffs name: the translation namespace of the module this specialty was, which buffs already stored still carry. */
    public const SCHEMA = 'module-specialtymysticpower';

    private const SHAPES = [
        'mp1'=>[
            "startmsg"=>"`^You begin to regenerate!",
            "name"=>"`%Regeneration",
            "rounds"=>5,
            "wearoff"=>"You have stopped regenerating.",
            "regen"=>null,
            "effectmsg"=>"You regenerate for {damage} health.",
            "effectnodmgmsg"=>"You have no wounds to regenerate.",
            "aura"=>true,
            "auramsg"=>"`5Your {companion}`5 regenerates for `^{damage} health`5 due to your healing aura.",
            "schema"=>self::SCHEMA,
        ],
        'mp2'=>[
            "startmsg"=>"`^{badguy}`% is clutched by a fist of earth and slammed to the ground!",
            "name"=>"`%Earth Fist",
            "rounds"=>5,
            "wearoff"=>"The earthen fist crumbles to dust.",
            "minioncount"=>1,
            "effectmsg"=>"A huge fist of earth pummels {badguy} for `^{damage}`) points.",
            "minbadguydamage"=>1,
            "maxbadguydamage"=>null,
            "areadamage"=>true,
            "schema"=>self::SCHEMA,
        ],
        'mp3'=>[
            "startmsg"=>"`^Your weapon glows with an unearthly presence.",
            "name"=>"`%Siphon Life",
            "rounds"=>5,
            "wearoff"=>"Your weapon's aura fades.",
            "lifetap"=>1,
            "effectmsg"=>"You are healed for {damage} health.",
            "effectnodmgmsg"=>"You feel a tingle as your weapon tries to heal your already healthy body.",
            "effectfailmsg"=>"Your weapon wails as you deal no damage to your opponent.",
            "schema"=>self::SCHEMA,
        ],
        'mp5'=>[
            "startmsg"=>"`^Your skin sparkles as you assume an aura of lightning.",
            "name"=>"`%Lightning Aura",
            "rounds"=>5,
            "wearoff"=>"With a fizzle, your skin returns to normal.",
            "damageshield"=>2,
            "effectmsg"=>"{badguy} recoils as lightning arcs out from your skin, hitting for `^{damage}`) damage.",
            "effectnodmgmsg"=>"{badguy} is slightly singed by your lightning, but otherwise unharmed.",
            "effectfailmsg"=>"{badguy} is slightly singed by your lightning, but otherwise unharmed.",
            "schema"=>self::SCHEMA,
        ],
        'mp0'=>[
            "startmsg"=>"You furrow your brow and call on the powers of the elements.  A tiny flame appears.  {badguy} lights a cigarette from it, giving you a word of thanks before swinging at you again.",
            "rounds"=>1,
            "schema"=>self::SCHEMA,
        ],
    ];

    /** Other named buffs retain their array representation, not certification.
     * @return array<int|string,array<mixed>>
     */
    public static function collection(mixed $state): array
    {
        if (!is_array($state)) throw new \DomainException('Invalid buff collection.');
        foreach ($state as $id=>$buff) {
            if (!is_array($buff)) throw new \DomainException('Invalid buff entry.');
            if (self::covers($id,$buff)) self::validate($id,$buff);
        }
        return $state;
    }

    /** A buff this schema owns: the game's own specialty's, by name, by a name like its names, or by its source. The
     * specialty modules' buffs are not here: each module checks its own (`exact_buffs`, resurrection_exact_buff()).
     * @param array<mixed> $buff
     */
    public static function covers(int|string $id, array $buff): bool
    {
        return isset(self::SHAPES[$id]) || (is_string($id) && preg_match('/^mp[0-9]/D',$id)) ||
            ($buff['schema'] ?? null) === self::SCHEMA;
    }

    public static function validate(int|string $id, mixed $buff): void
    {
        $shape = self::SHAPES[$id] ?? null;
        if ($shape === null || !is_array($buff)) throw new \DomainException('Invalid specialty buff.');
        ExactBuffShape::validate($shape,$buff);
        // Numeric fields are creation-time values. Do not rebind persistent buffs
        // to the current player level/attack after training or a stat change.
        if ($id === 'mp1' && $buff['regen'] < 1) throw new \DomainException('Invalid regeneration.');
        if ($id === 'mp2' && ($buff['maxbadguydamage'] < 3 || fmod($buff['maxbadguydamage'],3) != 0)) throw new \DomainException('Invalid Earth Fist.');
    }
}
