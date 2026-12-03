<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once("lib/ban_admin.php");
// A refused ban (a blank reason, maintenance task 15) shows the form again with the values sent; nothing was stored.
$banform = resurrection_ban_save();
if ($banform !== null) {
	http_response_code(400);
	require("lib/user/user_setupban.php");
}
