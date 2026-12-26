<?php
declare(strict_types=1);
namespace Resurrection\GameList;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * How the game talks to the shared game list (maintenance task 137, issue #163): one form POST. It is a small interface so
 * the tests can stand a fake in place of the network (lib/game_list.php, resurrection_game_list_transport()).
 */
interface ListTransport
{
    /**
     * POST $fields as an application/x-www-form-urlencoded body to $url and return what came back. A redirect is not
     * followed: its status is returned as it is. Nothing is thrown: when there is no answer the status is 0 and $error says
     * why in a few plain words.
     *
     * @param array<string, string> $fields
     * @return array{status: int, body: string, error: ?string}
     */
    public function post(string $url, array $fields, string $userAgent, int $seconds): array;
}
