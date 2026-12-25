<?php
declare(strict_types=1);
namespace Resurrection\Game;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/** A way back to life that Ironman mode closes: the character's death is still holding it among the dead (Maintenance task 151). */
final class IronmanLockedException extends \DomainException
{
}
