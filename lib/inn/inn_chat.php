<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// A chat with the player's friend in the inn (inn.php?op=chat): a man chats with Seth, a woman gossips with Violet. It
// only reads, so it takes a GET and changes nothing (lib/inn/inn_chat_seth.php, inn_chat_violet.php). The text keeps the
// translation schema the lovers module had.
require_once __DIR__ . '/../inn_lovers.php';

tlschema("module-lovers");
try {
	if (array_diff(array_keys($_GET), ['op','act','c']) !== []) throw new InvalidArgumentException('Unexpected query.');
	if ($_SERVER['REQUEST_METHOD'] !== 'GET') resurrection_require_post();
	if ($_SERVER['REQUEST_METHOD'] !== 'GET') throw new InvalidArgumentException('Chat is read-only.');
	\Resurrection\Http\Input::choice($_GET, 'act', $session['user']['sex'] == SEX_MALE ? ['', 'armor', 'sports'] : ['', 'fat', 'gossip'], '');
	if ($session['user']['sex'] == SEX_MALE) {
		require_once __DIR__ . '/inn_chat_seth.php';
		resurrection_chat_seth();
	} else {
		require_once __DIR__ . '/inn_chat_violet.php';
		resurrection_chat_violet();
	}
} catch (InvalidArgumentException $error) {
	resurrection_lovers_refuse(400, 'Invalid Lovers action. Nothing was changed.');
} catch (DomainException $error) {
	resurrection_lovers_refuse(409, 'Lovers is unavailable. Nothing was changed.');
} catch (Throwable $error) {
	\Resurrection\Http\FailureLog::record($error); resurrection_lovers_refuse(500, 'Lovers interaction was not completed. Nothing was changed.');
}
tlschema();
