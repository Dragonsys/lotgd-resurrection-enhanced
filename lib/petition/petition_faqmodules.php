<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Maintenance task 121 (issue #176): the questions the active modules add to the F.A.Q. (lib/faq_entries.php), in the
// game's groups, as a page of the contents beside the built-in pages.
require_once("lib/faq_entries.php");
tlschema("faq");
page_header("Questions from the Game's Modules");
$c = translate_inline("Return to Contents");
rawoutput("<a href='petition.php?op=faq'>$c</a><hr>");
$groups = resurrection_faq_entries();
if ($groups === []) {
	output("`n`n`@No module has added a question to the F.A.Q.`n");
} else {
	$names = resurrection_faq_groups();
	foreach ($groups as $key => $entries) {
		output_notl("`n`n`c`b%s`b`c`n", translate_inline($names[$key] ?? $names['modules']));
		$number = 0;
		foreach ($entries as $entry) {
			rawoutput(resurrection_faq_entry_html(++$number, $entry));
		}
	}
}
rawoutput("<hr><a href='petition.php?op=faq'>$c</a>");
