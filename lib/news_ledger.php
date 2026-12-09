<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The Reaper's Ledger (Maintenance task 43): news.php?op=ledger. The realm's deaths and the warriors' victories over
 * each other, counted from the news the game keeps (Game Settings' "Delete comments and news older than this many
 * days", 180 by default). Nothing new is stored: each count is read from the news lines below, whose texts are the
 * ones the game writes (tests/unit/NewsLedgerTest.php checks each is still written where it says).
 *
 * - Killed By: the foes that killed the most warriors, from the forest's and the Green Dragon's death lines; Slain is
 *   how many deaths, Souls how many different warriors.
 * - Deadliest Ground: where warriors died: the forest's place text, the Green Dragon's cave, the fields of a town and
 *   the inn, for the forest, the dragon and warrior-against-warrior deaths.
 * - Champions of the Fields: the warriors with the most victories over other warriors, attacking or defending.
 */

/** The news lines read, by kind. Each is the exact text its addnews() call stores. */
const RESURRECTION_LEDGER_LINES = [
	// lib/forestoutcomes.php, forestdefeat(): the warrior, where, the foe, a taunt.
	'forest' => "`%%s`5 has been slain %s by %s.`n%s",
	// lib/dragon_combat.php: the warrior, a taunt.
	'dragon-she' => '`%%s`5 has been slain when she encountered `@The Green Dragon`5!!!  Her bones now litter the cave entrance, just like the bones of those who came before.`n%s',
	'dragon-he' => '`%%s`5 has been slain when he encountered `@The Green Dragon`5!!!  His bones now litter the cave entrance, just like the bones of those who came before.`n%s',
	// pvp.php, an attacker who lost: the attacker, the defender (the victor), the town, a taunt; or in the inn.
	'pvp-lost-fields' => "`%%s`5 has been slain while attacking `^%s`5 in the fields of `&%s`5.`n%s`0",
	'pvp-lost-inn' => "`%%s`5 has been slain while breaking into the inn room of `^%s`5 in order to attack them.`n%s`0",
	// pvp.php, an attacker who won: the attacker (the victor), the defender, the town; or in the inn.
	'pvp-won-fields' => "`4%s`3 defeated `4%s`3 in fair combat in the fields of %s.",
	'pvp-won-inn' => "`4%s`3 defeated `4%s`3 by sneaking into their room in the inn!",
];

/** How many of each list the page shows. */
const RESURRECTION_LEDGER_TOP = 10;

/**
 * A stored argument as plain text: color codes and spaces trimmed; a sub-translation (an array) is not a name.
 */
function resurrection_ledger_text($value) {
	if (!is_string($value) && !is_int($value)) return "";
	return trim(full_sanitize((string)$value));
}

/**
 * A place as the ledger names it: the forest's "in the forest" becomes "the forest".
 */
function resurrection_ledger_place($where) {
	$where = resurrection_ledger_text($where);
	return (string)preg_replace('/^(in|on|at) /i', '', $where);
}

/**
 * Counts the ledger from news rows (newstext and their arguments, already read). Returns the three lists, most first,
 * then by name: 'killers' => [[foe, slain, souls], ...], 'grounds' => [[place, slain], ...],
 * 'champions' => [[warrior, victories], ...]. Names keep their first stored form (color codes and all) for display.
 *
 * @param iterable<array{newstext: string, arguments: array<int, mixed>}> $rows
 * @param array{dragon: string, cave: string, inn: string, fields: string} $names
 * @return array{killers: list<array{0: string, 1: int, 2: int}>, grounds: list<array{0: string, 1: int}>, champions: list<array{0: string, 1: int}>}
 */
function resurrection_ledger_count($rows, array $names) {
	$kinds = array_flip(RESURRECTION_LEDGER_LINES);
	$killers = $grounds = $champions = array();
	$shown = array();
	$add = function (array &$list, $key, $display, $victim = null) use (&$shown) {
		if ($key === "") return;
		$k = strtolower($key);
		if (!isset($list[$k])) { $list[$k] = array('name'=>$display, 'count'=>0, 'souls'=>array()); }
		$list[$k]['count']++;
		if ($victim !== null && $victim !== "") $list[$k]['souls'][strtolower($victim)] = true;
	};
	foreach ($rows as $row) {
		$kind = $kinds[$row['newstext']] ?? null;
		if ($kind === null) continue;
		$a = array_values($row['arguments']);
		$arg = function ($i) use ($a) { return $a[$i] ?? ""; };
		switch ($kind) {
			case 'forest':
				$victim = resurrection_ledger_text($arg(0));
				$foe = $arg(2);
				$add($killers, resurrection_ledger_text($foe), is_string($foe) ? $foe : "", $victim);
				$place = resurrection_ledger_place($arg(1));
				$add($grounds, $place, $place);
				break;
			case 'dragon-she':
			case 'dragon-he':
				$add($killers, resurrection_ledger_text($names['dragon']), $names['dragon'], resurrection_ledger_text($arg(0)));
				$add($grounds, resurrection_ledger_text($names['cave']), $names['cave']);
				break;
			case 'pvp-lost-fields':
				$place = sprintf($names['fields'], resurrection_ledger_text($arg(2)));
				$add($grounds, $place, $place);
				$add($champions, resurrection_ledger_text($arg(1)), (string)$arg(1));
				break;
			case 'pvp-lost-inn':
				$add($grounds, resurrection_ledger_text($names['inn']), $names['inn']);
				$add($champions, resurrection_ledger_text($arg(1)), (string)$arg(1));
				break;
			case 'pvp-won-fields':
				$place = sprintf($names['fields'], resurrection_ledger_text($arg(2)));
				$add($grounds, $place, $place);
				$add($champions, resurrection_ledger_text($arg(0)), (string)$arg(0));
				break;
			case 'pvp-won-inn':
				$add($grounds, resurrection_ledger_text($names['inn']), $names['inn']);
				$add($champions, resurrection_ledger_text($arg(0)), (string)$arg(0));
				break;
		}
	}
	$order = function (array $list, $souls) {
		uasort($list, function ($x, $y) {
			if ($x['count'] != $y['count']) return $y['count'] <=> $x['count'];
			return strcasecmp(full_sanitize($x['name']), full_sanitize($y['name']));
		});
		$out = array();
		foreach (array_slice($list, 0, RESURRECTION_LEDGER_TOP) as $entry) {
			$out[] = $souls ? array($entry['name'], $entry['count'], count($entry['souls'])) : array($entry['name'], $entry['count']);
		}
		return $out;
	};
	return array('killers'=>$order($killers, true), 'grounds'=>$order($grounds, false), 'champions'=>$order($champions, false));
}

/**
 * The ledger's news rows: only the lines it counts, the stored arguments read (a line whose arguments fail their
 * schema is left out, as the news page leaves it out). Cached for ten minutes.
 *
 * @return list<array{newstext: string, arguments: array<int, mixed>}>
 */
function resurrection_ledger_rows() {
	require_once __DIR__ . '/../src/Security/NewsArguments.php';
	$lines = array_values(RESURRECTION_LEDGER_LINES);
	$sql = "SELECT newstext, arguments FROM " . db_prefix("news") . " WHERE newstext IN (" . implode(",", array_fill(0, count($lines), "?")) . ")";
	$result = db_query_cached($sql, "news-ledger", 600, $lines);
	$rows = array();
	while ($row = db_fetch_assoc($result)) {
		try { $arguments = \Resurrection\Security\NewsArguments::read($row['arguments']); }
		catch (DomainException $error) { continue; }
		$rows[] = array('newstext'=>(string)$row['newstext'], 'arguments'=>$arguments);
	}
	return $rows;
}

/**
 * Prints the ledger page's content.
 */
function resurrection_ledger_page() {
	$names = array(
		'dragon'=>translate_inline("The Green Dragon"),
		'cave'=>translate_inline("the Green Dragon's cave"),
		'inn'=>translate_inline("an inn room"),
		'fields'=>translate_inline("the fields of %s"),
	);
	$ledger = resurrection_ledger_count(resurrection_ledger_rows(), $names);
	$keeper = resurrection_appoencode_closed((string)getsetting('deathoverlord', '`$Ramius'));
	$esc = function ($text) { return htmlspecialchars((string)$text, ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"); };
	rawoutput("<div class='rz-ledger'>");
	rawoutput("<p class='rz-ledger-keeper'>".sprintf($esc(translate_inline("Kept by %s, from the news of the realm")), $keeper)."</p>");
	$sections = array(
		array('killers', "Killed By", "The foes that sent the most warriors to the Shades", array("Foe", "Slain", "Souls")),
		array('grounds', "Deadliest Ground", "Where warriors fall", array("Where", "Slain")),
		array('champions', "Champions of the Fields", "The warriors with the most victories over other warriors", array("Warrior", "Victories")),
	);
	foreach ($sections as $s) {
		list($key, $title, $note, $heads) = $s;
		rawoutput("<section class='rz-ledger-section'><h2>".$esc(translate_inline($title))."</h2><p class='rz-ledger-note'>".$esc(translate_inline($note))."</p>");
		if (count($ledger[$key]) == 0) {
			rawoutput("<p class='rz-ledger-empty'>".$esc(translate_inline("Nothing written here yet."))."</p></section>");
			continue;
		}
		rawoutput("<table class='rz-ledger-table'><tr class='trhead'><th>#</th>");
		foreach ($heads as $i=>$head) rawoutput("<th".($i > 0 ? " class='rz-ledger-number'" : "").">".$esc(translate_inline($head))."</th>");
		rawoutput("</tr>");
		foreach ($ledger[$key] as $n=>$entry) {
			rawoutput("<tr class='".($n % 2 ? "trlight" : "trdark")."'><td>".($n + 1)."</td><td>".resurrection_appoencode_closed((string)$entry[0])."</td>");
			for ($i = 1; $i < count($entry); $i++) rawoutput("<td class='rz-ledger-number'>".(int)$entry[$i]."</td>");
			rawoutput("</tr>");
		}
		rawoutput("</table></section>");
	}
	rawoutput("</div>");
}
?>
