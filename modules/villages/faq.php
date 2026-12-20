<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The questions the module adds to the F.A.Q.'s page of module questions (the hook `faq-entries`, maintenance task 121,
 * issue #176): plain data, short, in the group Places. The longer page below stays as it was.
 *
 * @return list<array{title: string, text: string, section: string, order: int}>
 */
function villages_faq_entries(): array {
	return [
		['title' => 'Why do I have a home village?', 'section' => 'Places', 'order' => 10,
			'text' => 'Your home is the village you were born in or chose; players of the old races call their own village home. Some villages hide what only a resident should use, such as the training grounds and the forest, from a visitor.'],
		['title' => 'How do I get to another village?', 'section' => 'Places', 'order' => 20,
			'text' => 'Choose Travel in the village, pick a road and set out. A safe road meets an ambush less often than a dangerous one. Nothing happens until you press the button that sets out.'],
		['title' => 'What does a journey cost?', 'section' => 'Places', 'order' => 30,
			'text' => 'Each day you can make a few journeys free. When they are used up, every journey costs a forest fight, and with none of those left you stay put. A mount may add free journeys.'],
		['title' => 'What happens on the road?', 'section' => 'Places', 'order' => 40,
			'text' => 'You may meet a stranger, an event, or a creature. You can fight or run. Running may fail; when it works you are back where you started, and you may have used up a journey for trying. Win the fight and you go on.'],
	];
}

/** The help page the FAQ's table of contents links to: how travel works, in plain words. */
function villages_faq_page(): void {
	global $session;
	require_once("modules/villages/functions.php");
	page_header("Travel and Villages");
	$counts = villages_travel_counts();
	output("`c`b`&Travel and Villages`0`b`c`n");
	output("`^Why do I have a home village?`n");
	output("`7Your home is the village you were born in or chose; players of the old races call their own village home. Some villages hide what only a resident should use, such as the training grounds and the forest, from a visitor. The panel at the side shows your home.`n`n");
	output("`^How do I get to another village?`n");
	output("`7Choose Travel in the village, pick a road and set out. A safe road meets an ambush less often than a dangerous one. Nothing happens until you press the button that sets out.`n`n");
	output("`^What does a journey cost?`n");
	output("`7Each day you can make a few journeys free; you can make %s free %s today. When they are used up, every journey costs a forest fight, and with none of those left you stay put. A mount may add free journeys.`n`n", $counts['available'], $counts['available'] === 1 ? 'journey' : 'journeys');
	output("`^What happens on the road?`n");
	output("`7You may meet a stranger, an event, or a creature. You can fight or run. Running may fail; when it works you are back where you started, and you may have used up a journey for trying. Win the fight and you go on, with no extra forest fight for it.`n`n");
	output("`^What if the way is blocked?`n");
	output("`7A village may allow only some roads out of it. If a road is not listed, it is not open from where you stand.`n");
	addnav("Help");
	addnav("F?Back to the FAQ", "petition.php?op=faq");
	require_once("lib/villagenav.php");
	villagenav();
	page_footer();
}
