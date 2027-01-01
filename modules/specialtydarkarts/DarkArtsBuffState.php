<?php
declare(strict_types=1);
namespace Modules\SpecialtyDarkArts;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/../../src/Game/ExactBuffShape.php';

use Resurrection\Game\ExactBuffShape;

/**
 * The exact shapes of the buffs Dark Arts writes (the module's `exact_buffs`, answered by `specialtydarkarts_exactbuff()`): the game asks the
 * module for them wherever the module is installed, on or off, and reads a buff of the same name as any other when it is
 * not (maintenance task 171, issue #281; the game's core kept these shapes until then). Text is trusted source text,
 * including LoGD colours and substitution markers; `null` is a whole number the module works out when it makes the buff.
 */
final class DarkArtsBuffState
{
    private const SHAPES = [
        'da1'=>[
            "startmsg"=>"`\$You call on the spirits of the dead, and skeletal hands claw at {badguy} from beyond the grave.",
            "name"=>"`\$Skeleton Crew",
            "rounds"=>5,
            "wearoff"=>"Your skeleton minions crumble to dust.",
            "minioncount"=>null,
            "maxbadguydamage"=>null,
            "effectmsg"=>"`)An undead minion hits {badguy}`) for `^{damage}`) damage.",
            "effectnodmgmsg"=>"`)An undead minion tries to hit {badguy}`) but `\$MISSES`)!",
            "schema"=>"module-specialtydarkarts",
        ],
        'da2'=>[
            "startmsg"=>"`\$You pull out a tiny doll that looks like {badguy}.",
            "effectmsg"=>"You thrust a pin into the {badguy} doll hurting it for `^{damage}`) points!",
            "rounds"=>1,
            "minioncount"=>1,
            "maxbadguydamage"=>null,
            "minbadguydamage"=>null,
            "schema"=>"module-specialtydarkarts",
        ],
        'da3'=>[
            "startmsg"=>"`\$You place a curse on {badguy}'s ancestors.",
            "name"=>"`\$Curse Spirit",
            "rounds"=>5,
            "wearoff"=>"Your curse has faded.",
            "badguydmgmod"=>0.5,
            "roundmsg"=>"{badguy} staggers under the weight of your curse, and deals only half damage.",
            "schema"=>"module-specialtydarkarts",
        ],
        'da5'=>[
            "startmsg"=>"`\$You hold out your hand and {badguy} begins to bleed from its ears.",
            "name"=>"`\$Wither Soul",
            "rounds"=>5,
            "wearoff"=>"Your victim's soul has been restored.",
            "badguyatkmod"=>0,
            "badguydefmod"=>0,
            "roundmsg"=>"{badguy} claws at its eyes, trying to release its own soul, and cannot attack or defend.",
            "schema"=>"module-specialtydarkarts",
        ],
        'da0'=>[
            "startmsg"=>"Exhausted, you try your darkest magic, a bad joke.  {badguy} looks at you for a minute, thinking, and finally gets the joke.  Laughing, it swings at you again.",
            "rounds"=>1,
            "schema"=>"module-specialtydarkarts",
        ],
    ];

    /**
     * The buff as the module stores it, or DomainException.
     *
     * @return array<array-key, mixed>
     */
    public static function read(string $id, mixed $buff): array
    {
        $shape = self::SHAPES[$id] ?? null;
        if ($shape === null) throw new \DomainException('Invalid specialty buff.');
        $buff = ExactBuffShape::read($shape, $buff);
        if ($id === 'da2' && (fmod($buff['maxbadguydamage'],3) != 0 || $buff['minbadguydamage'] != round($buff['maxbadguydamage']/2))) throw new \DomainException('Invalid Voodoo bounds.');
        if ($id === 'da1') {
            $valid = false;
            $center = ($buff['minioncount']-1)*3;
            foreach ([$center-1,$center,$center+1] as $level) {
                if ($level >= 1 && $buff['minioncount'] == round($level/3)+1 &&
                    $buff['maxbadguydamage'] == round($level/2)+1) $valid = true;
            }
            if (!$valid) throw new \DomainException('Invalid skeleton minions.');
        }
        return $buff;
    }
}
