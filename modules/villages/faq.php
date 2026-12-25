<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The title of the module's own page of questions (maintenance task 125, issue #189), which the core translates in the
 * module's schema. It is the title the old help page had until task 123.
 */
function villages_faq_page_title(): string {
	return 'Frequently Asked Questions on Travel and Villages';
}

/**
 * The questions the module adds to the F.A.Q.'s page of module questions (the hook `faq-entries`, maintenance task 121,
 * issue #176): plain data, short, in the group Places. Since maintenance task 123 (issue #185) they are all the module's
 * help: the page of its own that the `faq-toc` hook linked is gone, and what it said is here. Since task 125 (issue
 * #189) the hook also asks for a page of its own in the F.A.Q., `petition.php?op=faqmodules&module=villages`.
 *
 * @return list<array{title: string, text: string, section: string, order: int}>
 */
function villages_faq_entries(): array {
	// Order => [title, text]; every question is in the group Places.
	$questions = [
		10 => ['Why do I have a home village?', 'Your home is the village you were born in or chose. To choose another, stand in it and pick Make this my home. You can always choose the main village and your own race\'s village, and any village the host has opened to settlers. The first change after each dragon you slay is free; any other costs gold and gems. Some villages hide the training grounds and the forest from visitors.'],
		20 => ['How do I get to another village?', 'Choose Travel in the village, pick a road and set out. A safe road meets an ambush less often than a dangerous one. Nothing happens until you press the button that sets out.'],
		30 => ['What does a journey cost?', 'Each day you can make a few journeys free. When they are used up, every journey costs a forest fight, and with none of those left you stay put. A mount may add free journeys.'],
		40 => ['What happens on the road?', 'You may meet a stranger, an event, or one of the monsters that haunt the roads, tougher the further you have come. You can fight or run. Running may fail; when it works you are back where you started, and you may have used up a journey for trying. Win the fight and you go on.'],
		45 => ['Do I earn anything for winning on the road?', 'A win pays as in the forest: gold, experience, and now and then a gem. A flawless fight on the road gives no extra forest fight.'],
		50 => ['What if the way is blocked?', 'A village may allow only some roads out of it, and some places have no road to them. If a road is not listed, it is not open from where you stand.'],
		60 => ['Where can I see my home and my free journeys?', 'The panel at the side shows your home and the free journeys you have left today, under Personal Info. Your journeys for the day start over with each new day.'],
		70 => ['How likely is an ambush?', 'The Travel page marks each road safe or dangerous, and a dangerous road meets an ambush more often. With no dragon killed, or one, you meet only half of a road\'s chance of an ambush; from the second dragon the share grows with each one you have killed, and at the thirtieth you meet all of it.'],
		80 => ['Does my mount help me travel?', 'A mount may give its rider extra free journeys each day. The host sets how many for each mount; a mount with none adds nothing.'],
		90 => ['What if my master finds me far from home?', 'A master who hunts you down for being truant while you are away from your home village takes one of your free journeys for the long road back, or a forest fight when you have none left. With neither left, it costs you nothing. A host may switch this off.'],
		100 => ['What if I lose the fight on the road?', 'A defeat on the road is a defeat as in the forest: you die, the gold you carry is lost with a share of your experience, and you may begin fighting again tomorrow. Your journey ends and you go to the Shades.'],
		110 => ['Are the race villages on the roads too?', 'Yes, while the module of their race is on. Unless the host says otherwise, the road between a race village and the main village is safe, and the road between two other villages is dangerous.'],
	];
	$entries = [];
	foreach ($questions as $order => [$title, $text]) {
		$entries[] = ['title' => $title, 'section' => 'Places', 'order' => $order, 'text' => $text];
	}
	return $entries;
}
