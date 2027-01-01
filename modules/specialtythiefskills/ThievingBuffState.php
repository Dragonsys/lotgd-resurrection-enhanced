<?php
declare(strict_types=1);
namespace Modules\SpecialtyThiefSkills;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/../../src/Game/ExactBuffShape.php';

use Resurrection\Game\ExactBuffShape;

/**
 * The exact shapes of the buffs Thieving Skills writes (the module's `exact_buffs`, answered by `specialtythiefskills_exactbuff()`): the game asks the
 * module for them wherever the module is installed, on or off, and reads a buff of the same name as any other when it is
 * not (maintenance task 171, issue #281; the game's core kept these shapes until then). Text is trusted source text,
 * including LoGD colours and substitution markers; `null` is a whole number the module works out when it makes the buff.
 */
final class ThievingBuffState
{
    private const SHAPES = [
        'ts1'=>[
            "startmsg"=>"`^You call {badguy} a bad name, making it cry.",
            "name"=>"`^Insult",
            "rounds"=>5,
            "wearoff"=>"Your victim stops crying and wipes its nose.",
            "roundmsg"=>"{badguy} feels dejected and cannot attack as well.",
            "badguyatkmod"=>0.5,
            "schema"=>"module-specialtythiefskills",
        ],
        'ts2'=>[
            "startmsg"=>"`^You apply some poison to your {weapon}.",
            "name"=>"`^Poison Attack",
            "rounds"=>5,
            "wearoff"=>"Your victim's blood has washed the poison from your {weapon}.",
            "atkmod"=>2,
            "roundmsg"=>"Your attack is multiplied!",
            "schema"=>"module-specialtythiefskills",
        ],
        'ts3'=>[
            "startmsg"=>"`^With the skill of an expert thief, you virtually disappear, and attack {badguy} from a safer vantage point.",
            "name"=>"`^Hidden Attack",
            "rounds"=>5,
            "wearoff"=>"Your victim has located you.",
            "roundmsg"=>"{badguy} cannot locate you, and swings wildly!",
            "badguyatkmod"=>0,
            "schema"=>"module-specialtythiefskills",
        ],
        'ts5'=>[
            "startmsg"=>"`^Using your skills as a thief, you disappear behind {badguy} and slide a thin blade between its vertebrae!",
            "name"=>"`^Backstab",
            "rounds"=>5,
            "wearoff"=>"Your victim won't be so likely to let you get behind it again!",
            "atkmod"=>3,
            "defmod"=>3,
            "roundmsg"=>"Your attack is multiplied, as is your defense!",
            "schema"=>"module-specialtythiefskills",
        ],
        'ts0'=>[
            "startmsg"=>"You try to attack {badguy} by putting your best thievery skills into practice, but instead, you trip over your feet.",
            "rounds"=>1,
            "schema"=>"module-specialtythiefskills",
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
        return $buff;
    }
}
