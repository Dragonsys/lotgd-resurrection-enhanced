<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Listen to Seth the Bard (inn.php?op=bard): GET asks whether to listen, a protected POST sings one song. The songs
// are in lib/inn_bard.php. The text keeps the translation schema the module had.
require_once __DIR__ . '/../inn_bard.php';

tlschema("module-sethsong");
$bardContext = (string)$session['user']['acctid'] . ':' . (string)$session['user']['lasthit'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') resurrection_consume_action('inn-bard', $bardContext);
try { resurrection_bard_validate_state(); }
catch (DomainException | InvalidArgumentException $error) { resurrection_bard_refuse(409, 'Invalid song state. Nothing was changed.', false); }

if ((int)$session['user']['seenbard'] >= resurrection_bard_settings()['bardvisits']) {
	// Short circuit out if we've heard enough
	output("%s`0 clears his throat and drinks some water.", getsetting("bard", "`^Seth"));
	output("\"I'm sorry, my throat is just too dry.\"");
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
	try {
		resurrection_player_mutation(function () {
			global $session;
			$settings = resurrection_bard_validate_state(true);
			if ((int)$session['user']['seenbard'] >= $settings['bardvisits']) throw new DomainException('Visit limit reached.');
			resurrection_bard_sing($settings);
		});
	}
	catch (DomainException | InvalidArgumentException $error) { resurrection_bard_refuse(409, 'Song unavailable. Nothing was changed.'); }
	catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_bard_refuse(500, 'The song was not completed. Nothing was changed.'); }
} else {
	output('Listen to %s`0 the Bard?', getsetting('bard', '`^Seth'));
	resurrection_inn_form('inn.php?op=bard', 'inn-bard', $bardContext, resurrection_inn_button('Listen'));
}
tlschema();
