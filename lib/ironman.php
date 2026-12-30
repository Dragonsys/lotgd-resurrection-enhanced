<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Game/IronmanState.php';
require_once __DIR__ . '/../src/Game/IronmanLockedException.php';
use Resurrection\Game\IronmanState;

/*
 * Ironman mode (Maintenance task 151, issue #41, docs/MAINT151-20261224.md). A realm setting, ironmanmode, is Off (0), lets
 * players choose (1) or makes every character an Ironman (2); ironmanreturndays says how many new days a dead Ironman stays
 * dead (1 by default, so until the next new day; 0 means for good). The rules themselves are src/Game/IronmanState.php.
 * This file reads the settings, applies the rules where the game runs, draws the mark, the Preferences section and the
 * questions, and starts a new character when a player leaves Ironman or a character has fallen for good.
 *
 * Where it acts: lib/common.php calls resurrection_ironman_hold() before it works out alive from hitpoints, so a held character
 * stays dead with 0 hitpoints whatever raised them; the new day (lib/newday_daily_outcomes.php) asks
 * resurrection_ironman_new_day() whether the dead character stays dead and counts the day; Ramius's resurrection refuses a
 * held character (src/Game/RamiusState.php); the Shades and the graveyard say how long the wait is.
 */

/** The most ended runs the Hall of Fame lists. */
const RESURRECTION_IRONMAN_RUNS_SHOWN = 25;

/** The realm's mode: IronmanState::OFF, CHOICE or EVERYONE. */
function resurrection_ironman_mode(): int {
	return IronmanState::mode(getsetting('ironmanmode', 0));
}

/** The new days a dead Ironman stays dead, 0 to 30; 0 is for good. */
function resurrection_ironman_return_days(): int {
	return IronmanState::returnDays(getsetting('ironmanreturndays', 1));
}

/**
 * Whether the character is an Ironman, by its flag or because the realm makes everyone one.
 * @param array<string,mixed> $user
 */
function resurrection_ironman_is(array $user): bool {
	return IronmanState::is($user, resurrection_ironman_mode());
}

/**
 * Whether a death is holding the character among the dead right now.
 * @param array<string,mixed> $user
 */
function resurrection_ironman_locked(array $user): bool {
	return IronmanState::locked($user, resurrection_ironman_mode());
}

/**
 * lib/common.php's step before it works out alive from hitpoints: a character that died is marked, a marked one that something
 * raised from the dead is put back to 0 hitpoints, and in Everyone mode the flag is set. Only a signed-in player is looked
 * at, and a database without the columns is left alone.
 */
function resurrection_ironman_hold(): void {
	global $session;
	if (empty($session['loggedin']) || !array_key_exists('ironmandead', $session['user'])) return;
	foreach (IronmanState::hold($session['user'], resurrection_ironman_mode()) as $key => $value) {
		$session['user'][$key] = $value;
	}
}

/**
 * The new day for the character now in the session: whether it stays dead. A held character spends the day: it counts, and
 * the player is told how long is left, or that the death is for good. When the days are done the hold ends here (the normal
 * revive then follows) and the function says false, as it does for a character that is not held.
 */
function resurrection_ironman_new_day(): bool {
	global $session;
	$mode = resurrection_ironman_mode();
	$day = IronmanState::newDay($session['user'], $mode, resurrection_ironman_return_days());
	if (!$day['held']) return false;
	if (!$day['stays']) {
		$session['user']['ironmandead'] = 0;
		$session['user']['ironmandays'] = 0;
		return false;
	}
	$session['user']['ironmandays'] = $day['days'];
	$overlord = getsetting('deathoverlord', '`$Ramius');
	if ($day['forever']) {
		output("`n`\$%s`) holds you for good. You took the Ironman oath, and an Ironman's dead do not rise again. Nothing is left but to lay this character to rest and begin a new one.`0`n", $overlord);
	} else {
		output("`n`\$%s`) keeps you among the shades. An Ironman does not rise with the new day: %s more new %s must pass, and you may rise when the last of them begins.`0`n",
			$overlord, $day['left'], translate_inline($day['left'] === 1 ? 'day' : 'days'));
	}
	return true;
}

/** The small Ironman mark that stands after a name: a labelled badge, so its meaning is in its text and not in a colour. */
function resurrection_ironman_mark(): string {
	$label = htmlspecialchars(translate_inline('Ironman'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$title = htmlspecialchars(translate_inline('An Ironman character: if it dies, it stays dead until the realm lets it return.'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	return ' <span class="rz-badge rz-ironman-mark" title="' . $title . '">' . $label . '</span>';
}

/**
 * The mark for a row of a list that selected the ironman column: empty for a character that is not one.
 * @param array<string,mixed> $row
 */
function resurrection_ironman_mark_for(array $row): string {
	return (int)($row['ironman'] ?? 0) === 1 ? resurrection_ironman_mark() : '';
}

/**
 * The state a question about the character is bound to: the account, and what the player was shown. A change in between makes
 * the answer stale.
 * @param array<string,mixed> $user
 */
function resurrection_ironman_context(string $purpose, array $user): string {
	return hash('sha256', json_encode([$purpose, (string)$user['acctid'], (string)$user['login'], (string)$user['level'],
		(string)$user['dragonkills'], (string)$user['age'], (string)($user['ironman'] ?? 0), (string)($user['ironmandead'] ?? 0)],
		JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** The days a dead Ironman stays dead, in words for a line of help or a question. */
function resurrection_ironman_days_text(int $days): string {
	if ($days === 0) return translate_inline('for good: there is no way back');
	return sprintf_translate($days === 1 ? 'until the next new day' : 'until %s new days have begun', $days);
}

/** The line that tells a held character how long the wait is, and the way out when there is none, for the Shades and the graveyard. */
function resurrection_ironman_shades(): void {
	global $session;
	$mode = resurrection_ironman_mode();
	$days = resurrection_ironman_return_days();
	if (!IronmanState::locked($session['user'], $mode)) return;
	$overlord = getsetting('deathoverlord', '`$Ramius');
	$left = IronmanState::daysLeft($session['user'], $mode, $days);
	if ($left === null) {
		output("`n`\$%s`) holds you for good. You took the Ironman oath, and an Ironman's dead do not rise again.`0`n", $overlord);
	} else {
		output("`n`\$%s`) keeps you among the shades. An Ironman does not rise until %s more new %s have begun, and no favor buys it sooner.`0`n",
			$overlord, $left, translate_inline($left === 1 ? 'day' : 'days'));
	}
	if (IronmanState::canStartOver($session['user'], $mode, $days)) {
		output("`7If you would rather not wait, you can lay this character to rest and begin a new one.`0`n");
		rawoutput(resurrection_ironman_start_over_button());
	}
}

/** The button that begins laying the character to rest. Pressing it only shows the question. */
function resurrection_ironman_start_over_button(): string {
	global $session;
	require_once __DIR__ . '/player_mutation.php';
	$url = 'prefs.php?op=newcharacter';
	addnav('', $url);
	return "<form action='" . $url . "' method='POST' class='rz-ironman-form'>"
		. resurrection_action_fields('prefs-ironman-new', resurrection_ironman_context('new', $session['user']))
		. "<button type='submit' class='button rz-button-danger'>" . htmlspecialchars(translate_inline('Start a new character'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</button></form>";
}

/** Preferences' Ironman section: what the character is, and the one choice the realm offers it. */
function resurrection_ironman_prefs_section(string $notice = ''): void {
	global $session;
	require_once __DIR__ . '/player_mutation.php';
	$mode = resurrection_ironman_mode();
	$days = resurrection_ironman_return_days();
	$user = $session['user'];
	$is = IronmanState::is($user, $mode);
	if ($mode === IronmanState::OFF && !$is) return;
	$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$out = "<section class='rz-ironman-section' aria-labelledby='rz-ironman-title'><h3 id='rz-ironman-title'>" . $h(translate_inline('Ironman')) . "</h3>";
	if ($notice !== '') $out .= "<p class='rz-form-help' role='status'>" . $h($notice) . "</p>";
	if ($is) {
		$out .= "<p>" . $h(translate_inline('This character is an Ironman and cannot stop being one.')) . ' ';
		if ($mode === IronmanState::OFF) {
			$out .= $h(translate_inline('The realm is not holding Ironman characters to the rule right now, so a death is not held, but the mark stays.'));
		} else {
			$out .= $h(sprintf_translate('If it dies it stays dead %s.', resurrection_ironman_days_text($days)));
		}
		$out .= "</p>";
		if (IronmanState::canStartOver($user, $mode, $days)) {
			$out .= "<p>" . $h(translate_inline('The only way out is to lay this character to rest and start a new one on this account. Your login, password, email address and preferences stay; everything the character had goes.')) . "</p>";
			$out .= resurrection_ironman_start_over_button();
		}
	} elseif (IronmanState::canOptIn($user, $mode) && !empty($user['alive'])) {
		$url = 'prefs.php?op=ironman';
		addnav('', $url);
		$out .= "<p>" . $h(sprintf_translate('An Ironman who dies stays dead %s. Neither the new day nor %s brings the character back sooner. You can turn Ironman on at any time, and once it is on it cannot be turned off: the only way out is to start a new character.',
			resurrection_ironman_days_text($days), sanitize((string)getsetting('deathoverlord', '`$Ramius')))) . "</p>";
		$out .= "<form action='" . $url . "' method='POST' class='rz-ironman-form'>"
			. resurrection_action_fields('prefs-ironman', resurrection_ironman_context('on', $user))
			. "<button type='submit' class='button'>" . $h(translate_inline('Become an Ironman')) . "</button></form>";
	} else {
		return;
	}
	rawoutput($out . "</section>");
}

/**
 * The player's turn to Ironman on, the answer to Preferences' button (op=ironman): the first press shows the question, its
 * answer turns the flag on. Returns the line Preferences shows afterwards.
 */
function resurrection_ironman_optin(): string {
	global $session;
	require_once __DIR__ . '/player_mutation.php';
	require_once __DIR__ . '/admin_table.php';
	require_once __DIR__ . '/prefs_email.php';
	resurrection_require_post();
	if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'confirmed']) !== []) resurrection_prefs_refuse(400, 'Invalid request.');
	$mode = resurrection_ironman_mode();
	$days = resurrection_ironman_return_days();
	$context = resurrection_ironman_context('on', $session['user']);
	resurrection_consume_action('prefs-ironman', $context);
	if (!IronmanState::canOptIn($session['user'], $mode) || empty($session['user']['alive'])) {
		resurrection_prefs_refuse(409, 'Ironman cannot be turned on for this character now. Nothing was changed.');
	}
	resurrection_staff_question('prefs.php?op=ironman', 'Preferences', translate_inline('Become an Ironman?'),
		sprintf_translate('%s, level %s, %s dragon kills', full_sanitize((string)$session['user']['name']), (int)$session['user']['level'], (int)$session['user']['dragonkills']), [
			sprintf_translate('If this character dies, it stays dead %s. The new day does not bring it back, and neither does the lord of the dead, whatever favor you have.', resurrection_ironman_days_text($days)),
			translate_inline('Ironman cannot be turned off again. The only way out is to lay this character to rest and start a new one on your account.'),
			translate_inline('Your name will carry an Ironman mark in the warrior list and the Hall of Fame, and the Hall of Fame has an Ironman section.'),
		], translate_inline('Become an Ironman'), 'prefs.php', ['prefs-ironman', $context]);
	try {
		resurrection_player_mutation(function (): void {
			global $session;
			if (!IronmanState::canOptIn($session['user'], resurrection_ironman_mode()) || empty($session['user']['alive'])) throw new DomainException('Not allowed.');
			$session['user']['ironman'] = 1;
		});
	} catch (DomainException $error) {
		resurrection_prefs_refuse(409, 'Ironman could not be turned on. Nothing was changed.');
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		resurrection_prefs_refuse(500, 'Nothing was changed. Return to your preferences and try again.');
	}
	debuglog('turned Ironman on');
	return translate_inline('You are an Ironman now.');
}

/**
 * The new character's choice on the question page: where players choose, a pair of radio buttons; the question's own text
 * says what it is in the other modes. $ironman is what the pair starts on.
 */
function resurrection_ironman_new_choice_html(bool $ironman): string {
	$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	return "<fieldset class='rz-ironman-choice'><legend>" . $h(translate_inline('The new character is')) . "</legend>"
		. "<label><input type='radio' name='newironman' value='1'" . ($ironman ? ' checked' : '') . "> " . $h(translate_inline('an Ironman')) . "</label> "
		. "<label><input type='radio' name='newironman' value='0'" . ($ironman ? '' : ' checked') . "> " . $h(translate_inline('an ordinary character')) . "</label></fieldset>";
}

/**
 * Lays the signed-in player's character to rest and begins a new one on the same account (op=newcharacter of Preferences).
 * The first press asks on a page from the server; the answer does it. Ends the request with a redirect to the page that says
 * how it went: the session's copy of the account is the old character's, so nothing more is drawn from it.
 */
function resurrection_ironman_new_character_op(): never {
	global $session;
	require_once __DIR__ . '/player_mutation.php';
	require_once __DIR__ . '/admin_table.php';
	require_once __DIR__ . '/prefs_email.php';
	resurrection_require_post();
	if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'confirmed', 'newironman']) !== []) resurrection_prefs_refuse(400, 'Invalid request.');
	$mode = resurrection_ironman_mode();
	$days = resurrection_ironman_return_days();
	$context = resurrection_ironman_context('new', $session['user']);
	resurrection_consume_action('prefs-ironman-new', $context);
	if (!IronmanState::canStartOver($session['user'], $mode, $days)) {
		resurrection_prefs_refuse(409, 'A new character cannot be started from this one now. Nothing was changed.');
	}
	$fell = IronmanState::permanent($session['user'], $mode, $days);
	$lines = [
		$fell ? translate_inline('This character fell and cannot return. Starting again lays it to rest and gives your account a new character.')
			: translate_inline('This character is laid to rest, alive or dead, and your account gets a new character.'),
		translate_inline('Everything the character had goes: its level, experience, Dragon kills and Dragon Points, gold and gems, weapon and armor, mount, companions, buffs, clan place and the data modules keep about it. The new character starts at level 1 as a new account does, and chooses a race and a specialty at its first new day.'),
		translate_inline('Your login, password, email address, preferences and staff flags stay. The run is recorded in the Hall of Fame: its name, level, Dragon kills and the days it lived.'),
		$mode === IronmanState::EVERYONE ? translate_inline('The new character will be an Ironman, as every character is in this realm.')
			: ($mode === IronmanState::CHOICE ? translate_inline('Choose below whether the new character is an Ironman.') : translate_inline('The new character will be an ordinary character.')),
		translate_inline('This cannot be undone.'),
	];
	resurrection_staff_question('prefs.php?op=newcharacter', 'Preferences', translate_inline('Lay this character to rest and start a new one?'),
		sprintf_translate('%s, level %s, %s dragon kills', full_sanitize((string)$session['user']['name']), (int)$session['user']['level'], (int)$session['user']['dragonkills']),
		$lines, translate_inline('Start a new character'), 'prefs.php', ['prefs-ironman-new', $context], [], false,
		$mode === IronmanState::CHOICE ? resurrection_ironman_new_choice_html($fell) : '');
	$choice = $_POST['newironman'] ?? null;
	if ($mode === IronmanState::CHOICE && !in_array($choice, ['0', '1'], true)) resurrection_prefs_refuse(400, 'Invalid request.');
	if ($mode !== IronmanState::CHOICE && $choice !== null) resurrection_prefs_refuse(400, 'Invalid request.');
	try {
		resurrection_ironman_start_over((int)$session['user']['acctid'], IronmanState::newCharacterIronman($mode, $choice === '1'));
	} catch (DomainException $error) {
		resurrection_prefs_refuse(409, 'A new character could not be started. Nothing was changed.');
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		resurrection_prefs_refuse(500, 'Nothing was changed. Return to your preferences and try again.');
	}
	// The session still holds the old character; the next request reads the new one.
	if (!defined('NO_SAVE_USER')) define('NO_SAVE_USER', true);
	invalidatedatacache('list.php-warsonline');
	invalidatedatacache('charlisthomepage');
	header('Location: prefs.php?op=started', true, 303);
	exit();
}

/** The page the redirect after a new character lands on: what happened, and the way on. */
function resurrection_ironman_started_page(): void {
	global $session;
	output("`@The old character is laid to rest, and a new one begins.`0`n`n");
	if (!empty($session['user']['ironman'])) {
		output("`7You start as an Ironman: if you fall, you stay dead until the realm lets you return.`0`n`n");
	}
	output("Your first new day will ask you to choose a race and a specialty again.`n");
	addnav('Continue', 'village.php');
}

/**
 * The run that ends is recorded: who it was, what it had reached and how it ended.
 * @param array<string,mixed> $row the character's account row
 */
function resurrection_ironman_record_run(array $row, string $how, int $now): void {
	db_query('INSERT INTO ' . db_prefix('ironman_runs') . ' (acctid,name,level,dragonkills,days,fell,how) VALUES (?,?,?,?,?,?,?)', true,
		[(int)$row['acctid'], (string)$row['name'], (int)$row['level'], (int)$row['dragonkills'], (int)$row['age'], $now, $how]);
}

/**
 * Lays an account's character to rest in one transaction and gives the account a new one. The run is recorded; the clan is
 * handed on as when a leader is deleted; the modules are told (the ironman-fallen hook) and what they keep about the player
 * goes except what the game reset keeps; and the account's columns return to what a new account has (the game reset's list
 * of what an account keeps is the one rule, so a column added later is reset without being named here), with the new day due
 * at once. The account's login, password, email address, preferences and staff flags stay.
 * @throws DomainException when this character may not start over
 */
function resurrection_ironman_start_over(int $id, bool $ironman, ?int $now = null): void {
	require_once __DIR__ . '/game_reset.php';
	require_once __DIR__ . '/charcleanup.php';
	require_once __DIR__ . '/player_mutation.php';
	$now ??= time();
	$connection = $GLOBALS['dbinfo']['connection'];
	if ($connection->inTransaction()) throw new LogicException('A new character starts outside another transaction.');
	$connection->beginTransaction();
	try {
		$rows = db_query('SELECT * FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$id]);
		if (count($rows) !== 1) throw new DomainException('Player no longer exists.');
		$row = $rows[0];
		$mode = resurrection_ironman_mode();
		$days = resurrection_ironman_return_days();
		if (!IronmanState::canStartOver($row, $mode, $days)) throw new DomainException('A new character cannot be started from this one.');
		$how = IronmanState::permanent($row, $mode, $days) ? IronmanState::FELL : IronmanState::LEFT;

		// A clan's leader hands the clan on, as when a leader's account is deleted; any member leaves it.
		$clanid = (int)$row['clanid'];
		if ($clanid !== 0 && (int)$row['clanrank'] === CLAN_LEADER) {
			db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE clanid=? ORDER BY acctid FOR UPDATE', true, [$clanid]);
			db_query('SELECT clanid FROM ' . db_prefix('clans') . ' WHERE clanid=? FOR UPDATE', true, [$clanid]);
			resurrection_char_cleanup_clan_hand_on($id, $clanid, (int)$row['clanrank']);
		}

		resurrection_ironman_record_run($row, $how, $now);

		// The modules are told while the old character is still there to read. keepprefs: the module preferences that stay.
		$arguments = modulehook('ironman-fallen', ['acctid' => $id, 'login' => (string)$row['login'], 'name' => (string)$row['name'],
			'level' => (int)$row['level'], 'dragonkills' => (int)$row['dragonkills'], 'days' => (int)$row['age'], 'how' => $how, 'keepprefs' => []]);
		$keepprefs = RESURRECTION_RESET_KEEP_PREFS;
		foreach (is_array($arguments) && is_array($arguments['keepprefs'] ?? null) ? $arguments['keepprefs'] : [] as $pref) {
			if (is_string($pref) && preg_match('/\A[A-Za-z0-9_]{1,50}:[A-Za-z0-9_]{1,50}\z/', $pref) === 1) $keepprefs[] = $pref;
		}
		$notkept = [];
		$kept = [];
		foreach (array_unique($keepprefs) as $pref) {
			[$module, $setting] = explode(':', $pref, 2);
			$notkept[] = 'NOT (modulename=? AND setting=?)';
			array_push($kept, $module, $setting);
		}
		db_query('DELETE FROM ' . db_prefix('module_userprefs') . ' WHERE userid=? AND (' . implode(' AND ', ['1=1', ...$notkept]) . ')', true, [$id, ...$kept]);
		db_query('DELETE FROM ' . db_prefix('dragon_chronicle') . ' WHERE acctid=?', true, [$id]);
		db_query('UPDATE ' . db_prefix('accounts_output') . " SET output='' WHERE acctid=?", true, [$id]);
		// Whoever married the old character is no longer married to it.
		db_query('UPDATE ' . db_prefix('accounts') . ' SET marriedto=0 WHERE marriedto=? AND acctid<>?', true, [$id, $id]);

		// The account starts over as a new account: the reset's values for every column it does not keep, the new day due at
		// once (lasthit is what the reset keeps, and a new character has none), the choice of Ironman, and the page the
		// player is sent to next.
		$assign = [];
		$parameters = [];
		$values = resurrection_game_reset_values(false, ['lasthit']);
		$values['ironman'] = ['?', [$ironman ? 1 : 0]];
		$values['allowednavs'] = ['?', [serialize(['village.php' => true, 'prefs.php?op=started' => true])]];
		foreach ($values as $column => [$expression, $bound]) {
			$assign[] = db_identifier($column) . '=' . $expression;
			array_push($parameters, ...$bound);
		}
		$parameters[] = $id;
		db_query('UPDATE ' . db_prefix('accounts') . ' SET ' . implode(',', $assign) . ' WHERE acctid=?', true, $parameters);
		$connection->commit();
	} catch (Throwable $error) {
		resurrection_rollback_player_transaction($connection);
		throw $error;
	}
	if ($how === IronmanState::FELL) {
		addnews("`4%s`4 fell as an Ironman, and the dead of the Ironman do not return.", (string)$row['name']);
	} else {
		addnews("`7%s`7 laid down the Ironman path and started over.", (string)$row['name']);
	}
}

/**
 * The Hall of Fame's list of the runs that ended: what each reached, how many days it lived, when it ended and how (it fell,
 * or its player left). Best first by Dragon kills, then level, then days; $order is "DESC" or "ASC" and nothing else.
 * Staff the leaderboard hides and locked accounts are left out, as the other lists leave them out.
 */
function resurrection_ironman_runs_table(string $order): void {
	$order = $order === 'ASC' ? 'ASC' : 'DESC';
	$rows = db_query('SELECT r.name,r.level,r.dragonkills,r.days,r.fell,r.how FROM ' . db_prefix('ironman_runs') . ' r INNER JOIN ' . db_prefix('accounts')
		. ' a ON a.acctid=r.acctid WHERE a.locked=0 AND (a.superuser & ?)=0 ORDER BY r.dragonkills ' . $order . ', r.level ' . $order . ', r.days ' . $order
		. ', r.id ' . $order . ' LIMIT ' . RESURRECTION_IRONMAN_RUNS_SHOWN, true, [SU_HIDE_FROM_LEADERBOARD]);
	$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	output("`n`c`b`^Fallen Ironman runs`0`b`c`n");
	rawoutput("<table cellspacing='0' cellpadding='2' align='center' class='rz-fit'><tr class='trhead'>");
	foreach (['Rank', 'Name', 'Level', 'Kills', 'Days', 'Ended', 'How'] as $head) rawoutput('<td><b>' . $h(translate_inline($head)) . '</b></td>');
	rawoutput('</tr>');
	if ($rows === []) {
		rawoutput("<tr class='trlight'><td colspan='7' align='center'>" . $h(translate_inline('No Ironman run has ended yet.')) . '</td></tr>');
	}
	foreach ($rows as $i => $row) {
		$how = $row['how'] === IronmanState::FELL ? translate_inline('Fell') : translate_inline('Left');
		rawoutput("<tr class='" . ($i % 2 ? 'trlight' : 'trdark') . "'><td>" . ($i + 1) . '</td><td>' . resurrection_appoencode_closed((string)$row['name']) . '</td>'
			. "<td align='right'>" . (int)$row['level'] . "</td><td align='right'>" . (int)$row['dragonkills'] . "</td><td align='right'>" . (int)$row['days'] . '</td>'
			. '<td>' . $h(date('Y-m-d', (int)$row['fell'])) . '</td><td>' . $h($how) . '</td></tr>');
	}
	rawoutput('</table>');
	output("`n`c`7A run that fell could not return from its death. A run that was left ended when its player started a new character.`0`c");
}
