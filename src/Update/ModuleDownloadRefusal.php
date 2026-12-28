<?php
declare(strict_types=1);
namespace Resurrection\Update;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Why a module's download or unpacking was refused (maintenance task 161, issue #21). The message is one fixed sentence
 * fragment in plain words, made only of the game's own text, a module's name (checked against the module name rule) and
 * paths that passed the zip's name rule, so the Modules page may show it as it is. Nothing the server sent is quoted.
 */
final class ModuleDownloadRefusal extends \RuntimeException
{
}
