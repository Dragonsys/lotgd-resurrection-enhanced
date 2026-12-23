<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Maintenance task 94 (issue #29): one summary screen after a death. Every death path records the same facts at the
 * moment of death, in one helper: who or what killed the player, where, the gold, gems and experience lost, and the
 * buffs that end with the death. The record is one row of the player's preferences (module_userprefs, the pseudo module
 * RESURRECTION_DEATH_MODULE), so no upgrade step is needed. It is shown
 *   - on the death page itself, for the player who dies in their own request (the forest, the Dragon, a player they
 *     attacked, a module's event), and then marked as seen;
 *   - as "Your last death" in the Land of the Shades for as long as the player is dead (the victim of another player is
 *     dead when they sign in: the attack leaves them no hitpoints, maintenance task 96);
 *   - once on the village page for a player killed while away, when they are alive again (after the new day).
 * The existing death text, news line and mail are unchanged. A failure to record is logged and never stops the death.
 * Each death is also counted in the dragon kill chronicle's run of the player (lib/dragon_chronicle.php, task 97).
 */

require_once __DIR__ . '/dragon_chronicle.php';

const RESURRECTION_DEATH_MODULE = 'resurrection_death';
const RESURRECTION_DEATH_SETTING = 'last';
/** The kinds of death: the forest, the Dragon, a fight the player started with another player, a fight another player started, anything else. */
const RESURRECTION_DEATH_KINDS = ['forest', 'dragon', 'pvp-attacker', 'pvp-victim', 'event'];
/** The most buffs listed in each of the two lists, and the most characters of any stored text. */
const RESURRECTION_DEATH_MAX_BUFFS = 12;
const RESURRECTION_DEATH_MAX_TEXT = 80;

/** A plain, bounded text: no color codes, no control characters. */
function resurrection_death_text(mixed $value, int $limit = RESURRECTION_DEATH_MAX_TEXT): string {
	if (!is_scalar($value)) return '';
	$text = trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', sanitize((string)$value)));
	return $limit > 0 && mb_strlen($text, 'UTF-8') > $limit ? mb_substr($text, 0, $limit, 'UTF-8') : $text;
}

/** A buff's name as the player sees it (a name can be a format with its arguments), plain and bounded. */
function resurrection_death_buff_name(mixed $name): string {
	if (is_array($name)) {
		$format = (string)array_shift($name);
		$arguments = array_values(array_filter($name, 'is_scalar'));
		try { $name = vsprintf($format, $arguments); } catch (\Throwable) { $name = $format; }
	}
	return resurrection_death_text($name, 40);
}

/**
 * The buffs a death ends and the buffs that last. As the new day and the resurrection treat a buff list
 * (lib/newday_daily_outcomes.php, lib/ramius_outcomes.php): all buffs go, except those that survive the new day.
 * @param array<mixed> $bufflist the player's buffs, by id
 * @return array{ended: list<string>, kept: list<string>}
 */
function resurrection_death_buffs(array $bufflist): array {
	$result = ['ended' => [], 'kept' => []];
	foreach ($bufflist as $buff) {
		if (!is_array($buff)) continue;
		$name = resurrection_death_buff_name($buff['name'] ?? '');
		if ($name === '') continue;
		$list = (isset($buff['survivenewday']) && $buff['survivenewday'] == 1) ? 'kept' : 'ended';
		if (!in_array($name, $result[$list], true) && count($result[$list]) < RESURRECTION_DEATH_MAX_BUFFS) $result[$list][] = $name;
	}
	return $result;
}

/**
 * One death's facts as the stored record.
 * @param string $kind one of RESURRECTION_DEATH_KINDS
 * @param string $by the killer's name ('' when no one killed the player)
 * @param string $cause what happened, when no one killed the player (a text the game translates)
 * @param string $where where it happened, a phrase the game translates ("in the forest")
 * @param string $place where it happened, a name (a village, the inn)
 * @param array<mixed> $bufflist the player's buffs at the moment of death
 * @return array<string, mixed>
 */
function resurrection_death_build(string $kind, string $by, string $cause, string $where, string $place, int $gold, int $exp, int $gems,
	array $bufflist, int $age, int $dragonkills, int $time, bool $seen): array {
	$buffs = resurrection_death_buffs($bufflist);
	return ['v' => 1, 'kind' => in_array($kind, RESURRECTION_DEATH_KINDS, true) ? $kind : 'event', 'by' => resurrection_death_text($by),
		'cause' => resurrection_death_text($cause), 'where' => resurrection_death_text($where), 'place' => resurrection_death_text($place),
		'gold' => max(0, $gold), 'exp' => max(0, $exp), 'gems' => max(0, $gems), 'ended' => $buffs['ended'], 'kept' => $buffs['kept'],
		'age' => $age, 'dk' => $dragonkills, 't' => $time, 'seen' => $seen];
}

/** @param array<string, mixed> $record */
function resurrection_death_encode(array $record): string {
	return json_encode($record, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
}

/**
 * The stored record, checked: anything that is not exactly what resurrection_death_build() writes is no record.
 * @return array<string, mixed>|null
 */
function resurrection_death_decode(mixed $stored): ?array {
	if (!is_string($stored) || $stored === '' || strlen($stored) > 8192) return null;
	$r = json_decode($stored, true);
	if (!is_array($r) || ($r['v'] ?? null) !== 1 || !in_array($r['kind'] ?? null, RESURRECTION_DEATH_KINDS, true)) return null;
	foreach (['by', 'cause', 'where', 'place'] as $key) if (!is_string($r[$key] ?? null)) return null;
	foreach (['gold', 'exp', 'gems', 'age', 'dk', 't'] as $key) if (!is_int($r[$key] ?? null) || $r[$key] < 0) return null;
	if (!is_bool($r['seen'] ?? null)) return null;
	foreach (['ended', 'kept'] as $key) {
		if (!is_array($r[$key] ?? null) || !array_is_list($r[$key]) || count($r[$key]) > RESURRECTION_DEATH_MAX_BUFFS) return null;
		foreach ($r[$key] as $name) if (!is_string($name)) return null;
	}
	return $r;
}

/**
 * Writes the player's record, replacing the last. Never throws: the death it describes has happened.
 * @param array<string, mixed> $record
 */
function resurrection_death_store(int $acctid, array $record): void {
	if ($acctid < 1) return;
	try {
		$value = resurrection_death_encode($record);
		db_query('INSERT INTO ' . db_prefix('module_userprefs') . ' (modulename,setting,userid,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=?',
			true, [RESURRECTION_DEATH_MODULE, RESURRECTION_DEATH_SETTING, $acctid, $value, $value]);
	} catch (\Throwable $error) {
		error_log('Death summary not recorded: ' . get_class($error));
	}
}

/** @return array<string, mixed>|null the player's last recorded death */
function resurrection_death_load(int $acctid): ?array {
	if ($acctid < 1) return null;
	$rows = db_query('SELECT value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND userid=?',
		true, [RESURRECTION_DEATH_MODULE, RESURRECTION_DEATH_SETTING, $acctid]);
	return count($rows) === 1 ? resurrection_death_decode($rows[0]['value']) : null;
}

/**
 * Records the death of the player whose request this is, from the page's own values, and returns the summary to show on the death
 * page. Call it before the death changes the buffs, with the amounts the death takes.
 * @param string $kind one of RESURRECTION_DEATH_KINDS
 * @param string $by the killer's name ('' when no one killed the player)
 * @param string $cause what happened, when no one killed the player (a text the game translates)
 * @param string $where where it happened, a phrase the game translates ("in the forest")
 * @param string $place where it happened, a name (a village, the inn)
 * @return string the summary's HTML
 */
function resurrection_death_note(string $kind, string $by, string $cause, string $where, string $place, int $goldLost, int $expLost, int $gemsLost = 0): string {
	global $session;
	$record = resurrection_death_build($kind, $by, $cause, $where, $place, $goldLost, $expLost, $gemsLost,
		is_array($session['bufflist'] ?? null) ? $session['bufflist'] : [], (int)($session['user']['age'] ?? 0),
		(int)($session['user']['dragonkills'] ?? 0), time(), true);
	resurrection_death_store((int)($session['user']['acctid'] ?? 0), $record);
	resurrection_chronicle_death((int)($session['user']['acctid'] ?? 0), (int)($session['user']['age'] ?? 0));
	return resurrection_death_summary_html($record, 'You died');
}

/**
 * Records the death of a player who is not signed in (the victim of an attack), for their next sign-in.
 * @param array<string, mixed> $account the victim's accounts row: bufflist, age, dragonkills
 */
function resurrection_death_note_away(int $acctid, array $account, string $by, string $place, int $goldLost, int $expLost): void {
	$stored = \Resurrection\Security\ScalarState::read($account['bufflist'] ?? '');
	resurrection_death_store($acctid, resurrection_death_build('pvp-victim', $by, '', '', $place, $goldLost, $expLost, 0,
		is_array($stored) ? $stored : [], (int)($account['age'] ?? 0), (int)($account['dragonkills'] ?? 0), time(), false));
	resurrection_chronicle_death($acctid, (int)($account['age'] ?? 0));
}

/**
 * The summary: a list of facts, each with its label, so no fact depends on color or position.
 * @param array<string, mixed> $r a decoded record
 * @param string $title the heading's text, translated here
 */
function resurrection_death_summary_html(array $r, string $title): string {
	$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$t = static fn (string $text): string => translate_inline($text, 'deathsummary');
	$rows = [];
	$add = static function (string $label, string $value) use (&$rows, $h, $t): void {
		$rows[] = "<div class='rz-death-fact'><dt>" . $h($t($label)) . '</dt><dd>' . $h($value) . '</dd></div>';
	};
	if ($r['by'] !== '') $add('Killed by', $r['by']);
	if ($r['cause'] !== '') $add('Cause', $t($r['cause']));
	$where = $r['place'] !== '' ? sprintf($t('in %s'), $r['place']) : ($r['where'] !== '' ? $t($r['where']) : '');
	if ($where !== '') $add('Where', $where);
	$add('When', date('Y-m-d H:i', $r['t']));
	$add('Gold lost', (string)$r['gold']);
	if ($r['gems'] > 0) $add('Gems lost', (string)$r['gems']);
	$add('Experience lost', (string)$r['exp']);
	$add('Buffs ended', $r['ended'] === [] ? $t('None') : implode(', ', $r['ended']));
	if ($r['kept'] !== []) $add('Buffs that last through the new day', implode(', ', $r['kept']));
	return "<div class='rz-death' role='region' aria-label='" . $h($t($title)) . "'><p class='rz-death-title'><strong>" . $h($t($title))
		. "</strong></p><dl class='rz-death-facts'>" . implode('', $rows) . '</dl></div>';
}

/**
 * The village's one-time notice for a player killed while away: the record not yet shown, shown now and marked.
 * @return string the summary's HTML, empty when there is nothing new
 */
function resurrection_death_unseen_html(): string {
	global $session;
	if (empty($session['loggedin']) || empty($session['user']['alive'])) return '';
	$acctid = (int)($session['user']['acctid'] ?? 0);
	try { $record = resurrection_death_load($acctid); } catch (\Throwable) { return ''; }
	if ($record === null || $record['seen']) return '';
	$record['seen'] = true;
	resurrection_death_store($acctid, $record);
	return resurrection_death_summary_html($record, 'While you were away, you were killed');
}

/**
 * "Your last death" for a dead player: the record of this life, never changed by looking at it. A record from an earlier life
 * (another number of days lived or of Dragon kills) is not shown.
 * @return string the summary's HTML, empty for the living or when no record fits
 */
function resurrection_death_last_html(): string {
	global $session;
	if (empty($session['loggedin']) || !empty($session['user']['alive'])) return '';
	try { $record = resurrection_death_load((int)($session['user']['acctid'] ?? 0)); } catch (\Throwable) { return ''; }
	if ($record === null || $record['age'] !== (int)$session['user']['age'] || $record['dk'] !== (int)$session['user']['dragonkills']) return '';
	return resurrection_death_summary_html($record, 'Your last death');
}
