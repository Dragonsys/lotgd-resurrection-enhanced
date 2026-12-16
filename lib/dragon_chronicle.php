<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Maintenance task 97 (issue #43): the dragon kill chronicle. Each Dragon kill leaves one row in its own table
 * (dragon_chronicle): the real date and the game date, the game days and forest fights the run took, the deaths
 * along the way, the biggest hit the player dealt and the gold gained. The player's bio and the Hall of Fame show it.
 *
 * A run is the stretch between two Dragon kills (a new character's first run ends at the first kill). While it lasts,
 * its counters are one row of the player's preferences (module_userprefs, the pseudo module RESURRECTION_CHRONICLE_MODULE,
 * setting 'run', a JSON value), written at the moment each thing happens, so no account column is needed. At the kill the
 * counters become a chronicle row and the preference is deleted, so the next run starts from nothing. What each counts:
 *   - days: the game days of the run, the account's age (accounts.age, one for each new day since the last kill).
 *     It is read at the kill, never counted here, so it is always exact.
 *   - fights: the forest fights used: each forest search that met creatures (the search that takes a forest fight from
 *     the day's fights), won, lost or fled. A search that draws an event takes none and is not counted.
 *   - deaths: the deaths the death summary records (lib/death_summary.php): the forest, the Dragon, a fight with
 *     another player (the attacker's loss and the victim's death), a module's event. Resurrections are not deaths.
 *   - hit: the most damage one blow of the player did to a foe: a hit or a riposte, in a forest, Dragon, PvP or training
 *     fight. Buff damage, damage shields, companions and the graveyard's fights are not counted.
 *   - gold: the gold taken from the foes the player beat: the purses of forest creatures, and a player's winnings from
 *     a fight with another player. Gold from events, modules, the bank, shops and the restart gold are not counted.
 * A run whose counters began after its first game day (a character who was mid-run when the chronicle was added, or one
 * whose first counted event came late) is marked partial: its days and its date are exact, the other counts cover only
 * part of it. A failure to write is logged and never stops the thing it describes.
 */

const RESURRECTION_CHRONICLE_MODULE = 'resurrection_chronicle';
const RESURRECTION_CHRONICLE_SETTING = 'run';
/** The kills the bio lists, newest first. */
const RESURRECTION_CHRONICLE_BIO_LIMIT = 10;
/** The greatest count stored (every column is an unsigned 32-bit integer). */
const RESURRECTION_CHRONICLE_MAX = 2147483647;
/** The counters of a run, in the order they are stored. */
const RESURRECTION_CHRONICLE_FIELDS = ['fights', 'deaths', 'hit', 'gold'];

/**
 * A run with nothing counted yet.
 * @param int $age the account's age (game days lived since its last kill) when counting begins
 * @return array<string, int>
 */
function resurrection_chronicle_new(int $age): array {
	return ['v' => 1, 'from' => max(0, $age), 'fights' => 0, 'deaths' => 0, 'hit' => 0, 'gold' => 0];
}

/**
 * The stored run, checked: anything that is not exactly what this file writes is no run.
 * @return array<string, int>|null
 */
function resurrection_chronicle_decode(mixed $stored): ?array {
	if (!is_string($stored) || $stored === '' || strlen($stored) > 512) return null;
	$run = json_decode($stored, true);
	if (!is_array($run) || ($run['v'] ?? null) !== 1) return null;
	foreach (['from', ...RESURRECTION_CHRONICLE_FIELDS] as $key) {
		if (!is_int($run[$key] ?? null) || $run[$key] < 0 || $run[$key] > RESURRECTION_CHRONICLE_MAX) return null;
	}
	return ['v' => 1, 'from' => $run['from'], 'fights' => $run['fights'], 'deaths' => $run['deaths'], 'hit' => $run['hit'], 'gold' => $run['gold']];
}

/** @return array<string, int>|null the run stored for the account */
function resurrection_chronicle_load(int $acctid): ?array {
	$rows = db_query('SELECT value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND userid=?',
		true, [RESURRECTION_CHRONICLE_MODULE, RESURRECTION_CHRONICLE_SETTING, $acctid]);
	return count($rows) === 1 ? resurrection_chronicle_decode($rows[0]['value']) : null;
}

/** @param array<string, int> $run */
function resurrection_chronicle_store(int $acctid, array $run): void {
	$value = json_encode($run, JSON_THROW_ON_ERROR);
	db_query('INSERT INTO ' . db_prefix('module_userprefs') . ' (modulename,setting,userid,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=?',
		true, [RESURRECTION_CHRONICLE_MODULE, RESURRECTION_CHRONICLE_SETTING, $acctid, $value, $value]);
}

/**
 * The account's run: the stored one, else a new one beginning at the account's age. A stored value that fails its check
 * is replaced by a new run. It is read each time, never kept between calls: a request whose transaction is rolled back
 * must not leave a count behind in memory.
 * @return array<string, int>
 */
function resurrection_chronicle_run(int $acctid, int $age): array {
	return resurrection_chronicle_load($acctid) ?? resurrection_chronicle_new($age);
}

/**
 * Adds to one counter of the account's run ('hit' keeps the greatest value instead), and stores the run when it changed.
 * Never throws.
 * @param string $field one of RESURRECTION_CHRONICLE_FIELDS
 */
function resurrection_chronicle_count(int $acctid, int $age, string $field, int $amount): void {
	if ($acctid < 1 || $amount < 1 || !in_array($field, RESURRECTION_CHRONICLE_FIELDS, true)) return;
	try {
		$run = resurrection_chronicle_run($acctid, $age);
		if ($field === 'hit') {
			if ($amount <= $run['hit']) return;
			$run['hit'] = min($amount, RESURRECTION_CHRONICLE_MAX);
		} else {
			$run[$field] = min($run[$field] + $amount, RESURRECTION_CHRONICLE_MAX);
		}
		resurrection_chronicle_store($acctid, $run);
	} catch (\Throwable $error) {
		error_log('Dragon chronicle not counted: ' . get_class($error));
	}
}

/** A forest fight began for the player whose request this is (a search that met creatures). */
function resurrection_chronicle_fight(): void {
	global $session;
	resurrection_chronicle_count((int)($session['user']['acctid'] ?? 0), (int)($session['user']['age'] ?? 0), 'fights', 1);
}

/** The player whose request this is died (called by the death summary's helper). */
function resurrection_chronicle_death(int $acctid, int $age): void {
	resurrection_chronicle_count($acctid, $age, 'deaths', 1);
}

/**
 * The player whose request this is dealt a blow to a foe. The graveyard's fights are the dead's, so they do not count.
 * @param string $type the fight's type (the battle's options): forest, dragon, pvp, train or graveyard
 */
function resurrection_chronicle_hit(int $damage, string $type): void {
	global $session;
	if ($type === 'graveyard') return;
	resurrection_chronicle_count((int)($session['user']['acctid'] ?? 0), (int)($session['user']['age'] ?? 0), 'hit', $damage);
}

/** The player whose request this is took gold from a foe they beat. */
function resurrection_chronicle_gold(int $gold): void {
	global $session;
	resurrection_chronicle_count((int)($session['user']['acctid'] ?? 0), (int)($session['user']['age'] ?? 0), 'gold', $gold);
}

/**
 * Writes the chronicle row for the Dragon the player whose request this is has just slain, and ends the run. Call it
 * before the kill is counted (dragonkills not yet raised) and before the reset changes the age. Never throws: the kill
 * has happened.
 */
function resurrection_chronicle_kill(): void {
	global $session;
	try {
		$acctid = (int)($session['user']['acctid'] ?? 0);
		if ($acctid < 1) return;
		$age = max(0, (int)$session['user']['age']);
		$run = resurrection_chronicle_run($acctid, $age);
		require_once __DIR__ . '/news_paper.php';
		$now = time();
		$gameday = resurrection_paper_place($now, resurrection_paper_clock())['gameday'];
		db_query('INSERT INTO ' . db_prefix('dragon_chronicle') . ' (acctid,dk,killed,gameday,days,fights,deaths,hit,gold,partial) VALUES (?,?,?,?,?,?,?,?,?,?)',
			true, [$acctid, (int)$session['user']['dragonkills'] + 1, $now, max(0, $gameday), $age, $run['fights'], $run['deaths'], $run['hit'], $run['gold'],
				$run['from'] > 1 ? 1 : 0]);
		db_query('DELETE FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND userid=?',
			true, [RESURRECTION_CHRONICLE_MODULE, RESURRECTION_CHRONICLE_SETTING, $acctid]);
	} catch (\Throwable $error) {
		error_log('Dragon chronicle not recorded: ' . get_class($error));
	}
}

/**
 * One account's chronicle, newest kill first.
 * @return list<array<string, int>>
 */
function resurrection_chronicle_for(int $acctid, int $limit): array {
	$rows = db_query('SELECT id,dk,killed,gameday,days,fights,deaths,hit,gold,partial FROM ' . db_prefix('dragon_chronicle')
		. ' WHERE acctid=? ORDER BY killed DESC, id DESC LIMIT ?', true, [$acctid, max(1, $limit)]);
	return array_map(static fn (array $row): array => array_map('intval', $row), $rows);
}

/** How many kills the account's chronicle holds. */
function resurrection_chronicle_count_for(int $acctid): int {
	$rows = db_query('SELECT COUNT(*) AS c FROM ' . db_prefix('dragon_chronicle') . ' WHERE acctid=?', true, [$acctid]);
	return (int)($rows[0]['c'] ?? 0);
}

/** The realm's date of a game day, as text: "Starday, 12 Highsun, year 3". */
function resurrection_chronicle_gamedate(int $gameday): string {
	require_once __DIR__ . '/news_paper.php';
	$date = resurrection_paper_calendar($gameday);
	return $date['weekday'] . ', ' . $date['day'] . ' ' . $date['month'] . ', year ' . $date['year'];
}

/**
 * The chronicle as a list of kills, each a list of labelled facts, so no fact depends on color or position.
 * @param list<array<string, int>> $rows rows from resurrection_chronicle_for()
 * @param int $total how many kills the chronicle holds (more than the rows shown adds a line saying so)
 */
function resurrection_chronicle_html(array $rows, int $total): string {
	if ($rows === []) return '';
	$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$t = static fn (string $text): string => translate_inline($text, 'chronicle');
	$title = $t('Dragon chronicle');
	$html = "<div class='rz-chronicle' role='region' aria-label='" . $h($title) . "'><p class='rz-chronicle-title'><strong>" . $h($title) . '</strong></p>';
	foreach ($rows as $row) {
		$facts = [
			'Date' => date('Y-m-d', $row['killed']),
			'Game date' => resurrection_chronicle_gamedate($row['gameday']),
			'Game days' => (string)$row['days'],
			'Forest fights' => (string)$row['fights'],
			'Deaths' => (string)$row['deaths'],
			'Biggest hit' => (string)$row['hit'],
			'Gold gained' => (string)$row['gold'],
		];
		$html .= "<div class='rz-chronicle-kill'><p class='rz-chronicle-kill-title'><strong>" . $h(sprintf($t('Dragon kill %s'), (string)$row['dk'])) . '</strong></p>'
			. "<dl class='rz-chronicle-facts'>";
		foreach ($facts as $label => $value) {
			$html .= "<div class='rz-chronicle-fact'><dt>" . $h($t($label)) . '</dt><dd>' . $h($value) . '</dd></div>';
		}
		if ($row['partial']) {
			$html .= "<div class='rz-chronicle-fact rz-chronicle-partial'><dt>" . $h($t('Record')) . '</dt><dd>'
				. $h($t('Partial: counting began after the first game day of this run, so its forest fights, deaths, biggest hit and gold cover only part of it.')) . '</dd></div>';
		}
		$html .= '</dl></div>';
	}
	if ($total > count($rows)) {
		$html .= "<p class='rz-chronicle-more'>" . $h(sprintf($t('Showing the latest %s of %s dragon kills.'), (string)count($rows), (string)$total)) . '</p>';
	}
	return $html . '</div>';
}
