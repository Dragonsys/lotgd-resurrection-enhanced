<?php
declare(strict_types=1);
namespace Resurrection\Update;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Why an update check failed (maintenance task 7): the stage it failed at and a fixed reason, never anything the server
 * sent but its HTTP status code.
 *
 * - config: the configuration file's UPDATE_CHECK_URL or UPDATE_CHECK_CAFILE cannot be used (nothing connected);
 * - connect: no connection (refused, the host not found, or not in time);
 * - tls: the TLS handshake (the certificate not trusted, or not for the host, or not in time);
 * - response: the HTTP answer (not 200, not JSON, too large, cut short, or not in time);
 * - version: the release the answer names (a tag that is not vMAJOR.MINOR.PATCH, or a release page elsewhere);
 * - signature, list: the compatible list's download (maintenance task 57): its signature does not verify, or the list
 *   breaks a rule of the compatible list.
 */
final class UpdateCheckFailure extends \RuntimeException
{
    public const array STAGES = ['config', 'connect', 'tls', 'response', 'version'];
    /** The compatible list's download's stages (maintenance task 57): the same, less version, with its own two. */
    public const array LIST_STAGES = ['config', 'connect', 'tls', 'response', 'signature', 'list'];

    public function __construct(public readonly string $stage, public readonly string $reason, public readonly bool $timedOut = false)
    {
        if (!\in_array($stage, self::STAGES, true) && !\in_array($stage, self::LIST_STAGES, true)) throw new \LogicException('Unknown update check stage.');
        parent::__construct('The update check failed at the ' . $stage . ' stage: ' . $reason . '.');
    }

    /** The one PHP error log line for a failed check. */
    public function line(): string
    {
        return 'Resurrection: the update check failed at the ' . ($this->stage === 'tls' ? 'TLS' : $this->stage) . ' stage: ' . $this->reason . '.';
    }
}
