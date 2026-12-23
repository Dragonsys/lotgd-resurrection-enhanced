<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Maintenance task 121 (issue #176): the questions the active modules add to the F.A.Q. (lib/faq_entries.php) appear
// in the game's groups, as a page of the contents beside the built-in pages. Task 125 (issue #189): a module that
// asked for a page of its own has it at `petition.php?op=faqmodules&module=<name>`, in the same look. Every page has a
// table of contents that jumps to each question.
require_once("lib/faq_entries.php");
tlschema("faq");
$faqmodules = resurrection_faq_read();
$faqnamed = isset($_GET['module']);
$faqmodule = $faqnamed ? httpget('module') : '';
$c = translate_inline("Return to Contents");
$groups = $faqmodules['shared'];
$title = false;
$missing = false;
if ($faqnamed) {
	// Only a plain module name that has a page of its own; anything else (an array, an unknown or inactive module, a
	// module with no page, odd characters) is "no such page", never an error.
	if (resurrection_faq_valid_module_name($faqmodule) && isset($faqmodules['pages'][$faqmodule])) {
		$groups = $faqmodules['pages'][$faqmodule]['groups'];
		$title = resurrection_faq_page_title_text($faqmodule, $faqmodules['pages'][$faqmodule]['title']);
	} else {
		$missing = true;
		$groups = [];
	}
}
if ($title !== false) {
	// The title is plain text; "%s" keeps a "%" in it from being read as a format.
	page_header("%s", $title);
} else {
	page_header($missing ? "No Such F.A.Q. Page" : "Questions from the Game's Modules");
}
rawoutput("<a href='petition.php?op=faq'>$c</a><hr>");
if ($missing) {
	output("`n`n`@There is no such page of questions.`n");
} elseif ($groups === []) {
	output("`n`n`@No module has added a question to the F.A.Q.`n");
} else {
	if ($title !== false) output_notl("`n`c`b%s`b`c`n", $title);
	rawoutput(resurrection_faq_toc_html($groups));
	$names = resurrection_faq_groups();
	foreach ($groups as $key => $entries) {
		output_notl("`n`n`c`b%s`b`c`n", translate_inline($names[$key] ?? $names['modules']));
		$number = 0;
		foreach ($entries as $entry) {
			$number++;
			rawoutput("<a id='" . resurrection_faq_anchor((string)$key, $number) . "'></a>" . resurrection_faq_entry_html($number, $entry));
		}
	}
}
rawoutput("<hr><a href='petition.php?op=faq'>$c</a>");
