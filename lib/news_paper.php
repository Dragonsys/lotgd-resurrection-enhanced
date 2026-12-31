<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The news page as a newspaper (Maintenance task 44): news.php shows each real day's news as one issue of the paper
 * named in Game Settings (newspapername, "The Degolburg Herald" by default), with one edition for each game day of that
 * real day ("Game days per real day"), newest first. Each edition has a masthead, a date line in the realm's own
 * calendar, a tally of the edition's happenings, a lead story and three sections: the Front Page, the Obituaries and the
 * Training Grounds. A warrior's repeated deaths and level gains of one game day are drawn together into one line, with
 * each news line kept in a fold below it.
 *
 * Each news line is placed by its game day, from news.newstime, the moment addnews() stored it (upgrade step 0012). A
 * line stored before that step has no time (0), so its game day is not known. It goes in the first edition of the issue
 * that begins on its date, since it was stored before every line with a time, so an issue always has exactly as many
 * editions as there are game days. An issue's date is the server's date where it begins.
 *
 * An issue is one real day of the game clock (lib/datetime.php, convertgametime()): it begins at the game's epoch plus
 * "Move the start of each game day", and holds "Game days per real day" game days, its editions.
 */

/** The news lines the paper sorts, by kind. Each is the exact text its addnews() call stores. */
const RESURRECTION_PAPER_LINES = [
	// lib/dragon_combat.php: the warrior.
	'dragon-slain' => '`&%s has slain the hideous creature known as `@The Green Dragon`&.  All across the land, people rejoice!',
	// lib/dragon_outcomes.php: the warrior (without title), the new title, the number of kills.
	'dragon-title-1' => "`#%s`# has earned the title `&%s`# for having slain the `@Green Dragon`& `^%s`# time!",
	'dragon-title' => "`#%s`# has earned the title `&%s`# for having slain the `@Green Dragon`& `^%s`# times!",
	// Deaths. lib/forestoutcomes.php: the warrior, where, the foe, a taunt.
	'forest' => "`%%s`5 has been slain %s by %s.`n%s",
	// lib/dragon_combat.php: the warrior, a taunt.
	'dragon-she' => '`%%s`5 has been slain when she encountered `@The Green Dragon`5!!!  Her bones now litter the cave entrance, just like the bones of those who came before.`n%s',
	'dragon-he' => '`%%s`5 has been slain when he encountered `@The Green Dragon`5!!!  His bones now litter the cave entrance, just like the bones of those who came before.`n%s',
	// lib/graveyard_combat.php: the warrior, the foe, a taunt.
	'graveyard' => '`)%s`) has been defeated in the graveyard by %s.`n%s',
	// pvp.php, an attacker who lost: the attacker, the defender, the town, a taunt; or in the inn.
	'pvp-lost-fields' => "`%%s`5 has been slain while attacking `^%s`5 in the fields of `&%s`5.`n%s`0",
	'pvp-lost-inn' => "`%%s`5 has been slain while breaking into the inn room of `^%s`5 in order to attack them.`n%s`0",
	// modules/glowingstream.php and modules/goldmine.php: the warrior.
	'stream' => "%s encountered strange powers in the forest, and was not seen again.",
	'mine' => "%s was completely buried after becoming greedy digging in the mines.",
	// pvp.php, an attacker who won: the attacker, the defender, the town; or in the inn.
	'pvp-won-fields' => "`4%s`3 defeated `4%s`3 in fair combat in the fields of %s.",
	'pvp-won-inn' => "`4%s`3 defeated `4%s`3 by sneaking into their room in the inn!",
	// lib/ramius_outcomes.php: the warrior, the lord of the dead.
	'raised' => "`&%s`& has been resurrected by %s`&.",
	// lib/training_outcomes.php: the warrior, the master, the new level (and the warrior's age in days).
	'master-her-1' => "`%%s`3 has defeated her master, `%%s`3 to advance to level `^%s`3 after `^1`3 day!!",
	'master-his-1' => "`%%s`3 has defeated his master, `%%s`3 to advance to level `^%s`3 after `^1`3 day!!",
	'master-her' => "`%%s`3 has defeated her master, `%%s`3 to advance to level `^%s`3 after `^%s`3 days!!",
	'master-his' => "`%%s`3 has defeated his master, `%%s`3 to advance to level `^%s`3 after `^%s`3 days!!",
	// lib/training_combat.php: the warrior, the master.
	'truant' => '`3%s`3 was hunted down by their master, `^%s`3, for being truant.',
	// lib/training_outcomes.php: the warrior, the master, a taunt.
	'master-lost' => "`%%s`5 has challenged their master, %s and lost!`n%s",
	// lib/inn/inn_lovers_seth.php and inn_lovers_violet.php: the two lovers.
	'stairs' => "`@%s`@ and %s`@ were seen heading up the stairs in the inn together.`0",
	'wedding' => "`&%s`& and %s`& are joined today in joyous matrimony!!!",
];

/** The death lines: the Obituaries. */
const RESURRECTION_PAPER_DEATHS = ['forest', 'dragon-she', 'dragon-he', 'graveyard', 'pvp-lost-fields', 'pvp-lost-inn', 'stream', 'mine'];
/** The master lines: the Training Grounds. */
const RESURRECTION_PAPER_MASTERS = ['master-her-1', 'master-his-1', 'master-her', 'master-his'];

/** The paper's name when Game Settings stores none (or a blank one). */
const RESURRECTION_PAPER_NAME = 'The Degolburg Herald';

/** The most news lines one issue reads. */
const RESURRECTION_PAPER_LIMIT = 2000;

/** The realm's calendar: a week of seven days, a year of twelve months of thirty days. */
const RESURRECTION_PAPER_WEEKDAYS = ['Dawnday', 'Ashday', 'Rootday', 'Tideday', 'Emberday', 'Starday', 'Wyrmday'];
const RESURRECTION_PAPER_MONTHS = ['Frostwane', 'Thawmoot', 'Seedrise', 'Greenmarch', 'Bloomtide', 'Highsun', 'Emberfall',
	'Harvestmoot', 'Leafturn', 'Mistveil', 'Longnight', 'Deepwinter'];
const RESURRECTION_PAPER_MONTH_DAYS = 30;

/** The editions' names, by number (at most six game days a real day). */
const RESURRECTION_PAPER_EDITIONS = ['First edition', 'Second edition', 'Third edition', 'Fourth edition', 'Fifth edition', 'Sixth edition'];

/**
 * The realm's date of a game day (the number of whole game days since the game's epoch): its weekday, its day of the
 * month (from 1), its month and its year (from 1).
 * @return array{weekday: string, day: int, month: string, year: int}
 */
function resurrection_paper_calendar(int $gameday): array {
	$gameday = max(0, $gameday);
	$year = 12 * RESURRECTION_PAPER_MONTH_DAYS;
	$inyear = $gameday % $year;
	return [
		'weekday' => RESURRECTION_PAPER_WEEKDAYS[$gameday % 7],
		'day' => $inyear % RESURRECTION_PAPER_MONTH_DAYS + 1,
		'month' => RESURRECTION_PAPER_MONTHS[intdiv($inyear, RESURRECTION_PAPER_MONTH_DAYS)],
		'year' => intdiv($gameday, $year) + 1,
	];
}

/**
 * The clock the paper reads: the game's epoch plus "Move the start of each game day" (a real UNIX time, when issue 0
 * began), and the game days per real day.
 * @return array{start: int, days: int}
 */
function resurrection_paper_clock(): array {
	$epoch = (int)strtotime((string)getsetting("game_epoch", gmdate("Y-m-d 00:00:00 O", strtotime("-30 days"))));
	$days = (int)getsetting("daysperday", 4);
	return ['start' => $epoch + (int)getsetting("gameoffsetseconds", 0), 'days' => max(1, min(6, $days))];
}

/**
 * Where a moment falls: its issue (whole real days since the clock's start), its edition in that issue (from 0) and its
 * game day (whole game days since the start), as convertgametime() counts them.
 * @param array{start: int, days: int} $clock
 * @return array{issue: int, edition: int, gameday: int}
 */
function resurrection_paper_place(int $time, array $clock): array {
	$since = $time - $clock['start'];
	$issue = (int)floor($since / 86400);
	$edition = min($clock['days'] - 1, intdiv(($since - $issue * 86400) * $clock['days'], 86400));
	return ['issue' => $issue, 'edition' => $edition, 'gameday' => $issue * $clock['days'] + $edition];
}

/** A stored argument as plain text, for comparing names. */
function resurrection_paper_plain($value): string {
	if (!is_string($value) && !is_int($value)) return "";
	return trim(full_sanitize((string)$value));
}

/** "A", "A and B", "A, B and C": names joined, as colored text. */
function resurrection_paper_join(array $names): string {
	$names = array_values($names);
	if (count($names) < 2) return (string)($names[0] ?? "");
	$last = array_pop($names);
	return sprintf_translate("%s and %s", implode("`0, ", $names) . "`0", $last . "`0");
}

/**
 * Sorts one edition's rows into the paper (no output). Each row: newsid, newstext, accountid, arguments (read) and
 * text (the line as shown, colored). Rows come newest first and keep that order in each section.
 *
 * Returns the tally (each count), the lead story (a row, or null), and the three sections, each a list of items:
 * ['row' => a row] for one line, or ['summary' => [text, arguments...], 'fold' => label, 'rows' => [rows]] for lines
 * drawn together; a Front Page item may carry 'sub' (a title line under a Green Dragon kill). Nothing is translated
 * here: the page translates each summary's text and fold label as it prints them, and joins a list argument of names.
 *
 * @param list<array{newsid: int, newstext: string, accountid: int, arguments: array<int, mixed>, text: string}> $rows
 * @return array{tally: array<string, int>, lead: ?array, front: list<array>, obituaries: list<array>, training: list<array>}
 */
function resurrection_paper_sort(array $rows): array {
	$kinds = array_flip(RESURRECTION_PAPER_LINES);
	$tally = ['dragons' => 0, 'eaten' => 0, 'duels' => 0, 'deaths' => 0, 'souls' => 0, 'levels' => 0, 'warriors' => 0, 'romances' => 0, 'raised' => 0];
	$who = static function (array $row): string {
		return (int)$row['accountid'] > 0 ? 'a' . (int)$row['accountid'] : 'n' . strtolower(resurrection_paper_plain($row['arguments'][0] ?? ""));
	};
	$arg = static fn (array $row, int $i) => array_values($row['arguments'])[$i] ?? "";
	$front = $deaths = $masters = $truants = $lost = $titles = [];
	foreach ($rows as $row) {
		$kind = $kinds[$row['newstext']] ?? null;
		$row['kind'] = $kind;
		if ($kind === 'raised') { $tally['raised']++; continue; }
		if ($kind === 'dragon-title' || $kind === 'dragon-title-1') { $titles[$who($row)][] = $row; continue; }
		if (in_array($kind, RESURRECTION_PAPER_DEATHS, true)) {
			$tally['deaths']++;
			if ($kind === 'dragon-she' || $kind === 'dragon-he') $tally['eaten']++;
			if ($kind === 'pvp-lost-fields' || $kind === 'pvp-lost-inn') $tally['duels']++;
			$deaths[$who($row)][] = $row;
			continue;
		}
		if (in_array($kind, RESURRECTION_PAPER_MASTERS, true)) { $tally['levels']++; $masters[$who($row)][] = $row; continue; }
		if ($kind === 'truant') { $truants[] = $row; continue; }
		if ($kind === 'master-lost') { $lost[] = $row; continue; }
		if ($kind === 'dragon-slain') $tally['dragons']++;
		if ($kind === 'pvp-won-fields' || $kind === 'pvp-won-inn') $tally['duels']++;
		if ($kind === 'stairs' || $kind === 'wedding') $tally['romances']++;
		$front[] = ['row' => $row];
	}
	$tally['souls'] = count($deaths);
	$tally['warriors'] = count($masters);

	// A Green Dragon kill carries the warrior's new title under it.
	foreach ($front as &$item) {
		if ($item['row']['kind'] === 'dragon-slain' && !empty($titles[$who($item['row'])])) {
			$item['sub'] = array_shift($titles[$who($item['row'])]);
		}
	}
	unset($item);
	foreach ($titles as $left) foreach ($left as $row) $front[] = ['row' => $row];

	// The lead story: the newest Green Dragon kill, else the newest duel, else the newest Front Page line; it leaves its section.
	$lead = null;
	foreach ([['dragon-slain'], ['pvp-won-fields', 'pvp-won-inn'], null] as $wanted) {
		foreach ($front as $i => $item) {
			if ($wanted === null || in_array($item['row']['kind'], $wanted, true)) { $lead = $item; array_splice($front, $i, 1); break 2; }
		}
	}

	$obituaries = [];
	foreach ($deaths as $list) {
		if (count($list) == 1) { $obituaries[] = ['row' => $list[0]]; continue; }
		$foes = [];
		foreach (array_reverse($list) as $row) {
			$foe = match ($row['kind']) {
				'forest' => $arg($row, 2),
				'graveyard', 'pvp-lost-fields', 'pvp-lost-inn' => $arg($row, 1),
				'dragon-she', 'dragon-he' => "`@The Green Dragon",
				default => "",
			};
			if (is_string($foe) && resurrection_paper_plain($foe) !== "") $foes[strtolower(resurrection_paper_plain($foe))] = $foe;
		}
		$name = (string)$arg($list[0], 0);
		$summary = $foes
			? ["`%%s`5 fell %s times this day, to %s`5.", $name, count($list), array_values($foes)]
			: ["`%%s`5 fell %s times this day.", $name, count($list)];
		$obituaries[] = ['summary' => $summary, 'fold' => "the gory details", 'rows' => $list];
	}

	$training = [];
	foreach ($masters as $list) {
		if (count($list) == 1) { $training[] = ['row' => $list[0]]; continue; }
		$levels = array_map(static fn ($row) => (int)$arg($row, 2), $list);
		$bested = array_map(static fn ($row) => (string)$arg($row, 1), array_reverse($list));
		$training[] = ['summary' => ["`%%s`3 climbed from level `^%s`3 to `^%s`3 this day, besting %s`3 along the way.",
			(string)$arg($list[0], 0), min($levels) - 1, max($levels), $bested], 'fold' => "each bout", 'rows' => $list];
	}
	$names = static fn (array $list) => array_values(array_unique(array_map(static fn ($row) => (string)$arg($row, 0), array_reverse($list))));
	if ($truants) $training[] = ['summary' => ["`3Hunted down by their masters for truancy: %s`3.", $names($truants)], 'fold' => "what the masters said", 'rows' => $truants];
	if ($lost) $training[] = ['summary' => ["`5Challenged their master and lost: %s`5.", $names($lost)], 'fold' => "what the masters said", 'rows' => $lost];

	return ['tally' => $tally, 'lead' => $lead, 'front' => $front, 'obituaries' => $obituaries, 'training' => $training];
}

/**
 * The tally line's parts, each a translated text with its count, in the order the paper prints them; a count of 0 is
 * left out.
 * @param array<string, int> $tally
 * @return list<string>
 */
function resurrection_paper_tally(array $tally): array {
	$parts = [];
	$add = static function (int $n, string $one, string $many, ...$more) use (&$parts) {
		if ($n > 0) $parts[] = sprintf_translate($n == 1 ? $one : $many, $n, ...$more);
	};
	$add($tally['dragons'], "%s dragon slain", "%s dragons slain");
	$add($tally['eaten'], "%s eaten by the dragon", "%s eaten by the dragon");
	$add($tally['duels'], "%s duel", "%s duels");
	if ($tally['deaths'] > 0) $parts[] = sprintf_translate($tally['deaths'] == 1 ? "%s death" : "%s deaths (%s souls)", $tally['deaths'], $tally['souls']);
	if ($tally['levels'] > 0) $parts[] = sprintf_translate($tally['levels'] == 1 ? "%s level gained" : "%s levels gained (%s warriors)", $tally['levels'], $tally['warriors']);
	$add($tally['romances'], "%s romance", "%s romances");
	$add($tally['raised'], "%s raised by %s", "%s raised by %s", full_sanitize((string)getsetting('deathoverlord', '`$Ramius')));
	return $parts;
}

/**
 * One issue's news rows, newest first, each line made ready: arguments read (a line whose arguments fail their schema
 * keeps 'text' null, so only a comment moderator sees it, with its Del button), the text translated as the news page
 * always translated it. Returns the rows by edition (0 to days-1), and the rows from before step 0012 under 'earlier'.
 * @param array{start: int, days: int} $clock
 * @return array{editions: array<int, list<array>>, earlier: list<array>}
 */
function resurrection_paper_rows(int $issue, array $clock): array {
	require_once __DIR__ . '/../src/Security/NewsArguments.php';
	$begin = $clock['start'] + $issue * 86400;
	// Every value is bound; the times and the date are worked out from the request's offset, which is an integer.
	$sql = "SELECT newsid, newstext, newsdate, newstime, accountid, arguments, tlschema FROM " . db_prefix("news")
		. " WHERE (newstime>=? AND newstime<?) OR (newstime=0 AND newsdate=?) ORDER BY newsid DESC LIMIT ?";
	$result = db_query($sql, true, [$begin, $begin + 86400, date("Y-m-d", $begin), RESURRECTION_PAPER_LIMIT]);
	$out = ['editions' => [], 'earlier' => []];
	while ($row = db_fetch_assoc($result)) {
		try { $arguments = \Resurrection\Security\NewsArguments::read($row['arguments']); }
		catch (DomainException $error) { $arguments = null; }
		$text = null;
		if ($arguments !== null) {
			tlschema($row['tlschema']);
			if ($row['arguments'] > "") {
				$text = call_user_func_array("sprintf_translate", array_merge([$row['newstext']], array_values($arguments)));
				rawoutput(tlbutton_clear());
			} else {
				$text = translate_inline($row['newstext']);
			}
			tlschema();
		}
		$line = ['newsid' => (int)$row['newsid'], 'newstext' => (string)$row['newstext'], 'newsdate' => (string)$row['newsdate'],
			'accountid' => (int)$row['accountid'], 'arguments' => $arguments ?? [], 'text' => $text, 'raw' => $row];
		if ((int)$row['newstime'] <= 0) { $out['earlier'][] = $line; continue; }
		$out['editions'][resurrection_paper_place((int)$row['newstime'], $clock)['edition']][] = $line;
	}
	return $out;
}

/** The paper's name, as stored in Game Settings, or the default when blank. */
function resurrection_paper_name(): string {
	$name = trim((string)getsetting('newspapername', 'The Degolburg Herald'));
	return $name === "" ? RESURRECTION_PAPER_NAME : $name;
}

/**
 * Prints one issue of the paper: news.php's content for news.php?offset=N, N real days back.
 */
function resurrection_paper_page(int $offset): void {
	global $session;
	$clock = resurrection_paper_clock();
	$now = resurrection_paper_place(time(), $clock);
	$issue = $now['issue'] - max(0, $offset);
	$rows = resurrection_paper_rows($issue, $clock);
	$editions = $issue == $now['issue'] ? $now['edition'] + 1 : $clock['days'];
	// The issue's date: the server's date where the issue begins (news.newsdate is the server's date too).
	$date = $clock['start'] + $issue * 86400;
	$esc = static fn ($text) => htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
	$color = static fn ($text) => resurrection_appoencode_closed((string)$text);
	$moderator = (bool)($session['user']['superuser'] & SU_EDIT_COMMENTS);
	$line = static function (array $row) use ($moderator, $color): string {
		$html = "";
		if ($moderator) {
			// 1.1.2's Del link deleted on a GET. It is a protected POST bound to this news line (superuser.php).
			require_once("lib/admin_tools.php");
			$del = htmlspecialchars(translate_inline("Del"), ENT_QUOTES, 'UTF-8');
			$delurl = "staff/superuser.php?op=newsdelete&newsid=" . $row['newsid'] . "&return=" . URLEncode($_SERVER['REQUEST_URI']);
			$html .= "<form method='POST' action='$delurl'" . resurrection_presentation('inline-form') . ">" . resurrection_action_fields('news-delete-' . $row['newsid'], resurrection_news_delete_context($row['raw'])) . "<button type='submit' class='button rz-paper-del'>$del</button></form> ";
			addnav("", $delurl);
		}
		return $html . ($row['text'] === null ? "" : $color($row['text']));
	};
	$visible = static fn (array $list) => array_values(array_filter($list, static fn ($row) => $row['text'] !== null || $moderator));
	$item = static function (array $item) use ($line, $color, $esc): string {
		if (isset($item['row'])) {
			return "<li>" . $line($item['row']) . (isset($item['sub']) ? "<div class='rz-paper-sub'>" . $line($item['sub']) . "</div>" : "") . "</li>";
		}
		$folded = "";
		foreach ($item['rows'] as $row) $folded .= "<li>" . $line($row) . "</li>";
		$args = array_map(static fn ($a) => is_array($a) ? resurrection_paper_join($a) : $a, array_slice($item['summary'], 1));
		$summary = sprintf_translate($item['summary'][0], ...$args);
		return "<li>" . $color($summary) . "<details class='rz-paper-fold'><summary>" . $esc(translate_inline($item['fold'])) . "</summary><ul>" . $folded . "</ul></details></li>";
	};
	$section = static function (string $title, string $note, array $items) use ($item, $esc, $color): string {
		if (!$items) return "";
		$html = "<section class='rz-paper-section'><h3>" . $esc(translate_inline($title)) . ($note !== "" ? " <small>" . $color($note) . "</small>" : "") . "</h3><ul class='rz-paper-items'>";
		foreach ($items as $i) $html .= $item($i);
		return $html . "</ul></section>";
	};

	$name = resurrection_paper_name();
	$blocks = [];
	// The lines from before step 0012 (no time) go in the first edition, after its own: they are older than any line with a time.
	$rows['editions'][0] = array_merge($rows['editions'][0] ?? [], $rows['earlier']);
	for ($e = $editions - 1; $e >= 0; $e--) $blocks[] = ['edition' => $e, 'rows' => $visible($rows['editions'][$e] ?? [])];

	rawoutput("<div class='rz-paper'>");
	foreach ($blocks as $block) {
		$readable = array_values(array_filter($block['rows'], static fn ($row) => $row['text'] !== null));
		$paper = resurrection_paper_sort($readable);
		rawoutput("<article class='rz-paper-edition'><header class='rz-paper-mast'><h2>" . $color($name) . "</h2><p class='rz-paper-folio'>");
		if ($clock['days'] > 1) {
			rawoutput("<span class='rz-paper-ed'>" . $esc(translate_inline(RESURRECTION_PAPER_EDITIONS[$block['edition']])) . "</span>");
		}
		$count = count($readable);
		rawoutput("<span class='rz-paper-date'>" . $esc(date("D, M j, Y", $date)) . " &middot; " . $esc(sprintf_translate($count == 1 ? "%s happening" : "%s happenings", $count)) . "</span></p></header>");
		rawoutput("<div class='rz-paper-digest'>");
		$cal = resurrection_paper_calendar($issue * $clock['days'] + $block['edition']);
		rawoutput("<span class='rz-paper-calendar'>" . $esc(sprintf_translate("%s, %s %s, year %s", translate_inline($cal['weekday']), $cal['day'], translate_inline($cal['month']), $cal['year'])) . "</span>");
		$tally = resurrection_paper_tally($paper['tally']);
		if ($tally) rawoutput("<span class='rz-paper-tally'>" . $esc(implode(" \u{00B7} ", $tally)) . "</span>");
		rawoutput("</div>");
		if ($count == 0) {
			rawoutput("<p class='rz-paper-quiet'>" . $esc(translate_inline("Nothing of note happened this day.  All in all a boring day.")) . "</p>");
		}
		if ($paper['lead'] !== null) {
			rawoutput("<ul class='rz-paper-lead'>" . $item($paper['lead']) . "</ul>");
		}
		$unreadable = array_values(array_filter($block['rows'], static fn ($row) => $row['text'] === null));
		$front = array_merge($paper['front'], array_map(static fn ($row) => ['row' => $row], $unreadable));
		$raised = $paper['tally']['raised'] > 0 ? sprintf_translate("%s`0 raised %s of the fallen", (string)getsetting('deathoverlord', '`$Ramius'), $paper['tally']['raised']) : "";
		$html = $section("Front Page", "", $front) . $section("Obituaries", $raised, $paper['obituaries']) . $section("The Training Grounds", "", $paper['training']);
		if ($html !== "") rawoutput("<div class='rz-paper-cols'>" . $html . "</div>");
		rawoutput("</article>");
	}
	rawoutput("</div>");
}
?>
