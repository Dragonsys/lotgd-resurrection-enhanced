<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once __DIR__ . '/src/Http/SecurityHeaders.php';
\Resurrection\Http\SecurityHeaders::send();
// Maintenance task 22: an address with no query reads as an empty one. PHP's built-in server sets no QUERY_STRING then,
// and 1.1.2's line warned; Apache and nginx always set it. The redirect is 1.1.2's, home.php? and the query.
header("Location: home.php?".($_SERVER['QUERY_STRING'] ?? ''));
?>