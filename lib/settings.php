<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

function savesetting($settingname,$value){
	global $settings;
		loadsettings();
	// if (!isset($settings[$settingname]) && $value){
	if ($settingname == "showFormTabIndex") return true;
	db_query('INSERT INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=?', true,
        [$settingname, (string)$value, (string)$value]);
	$settings[$settingname]=$value;
	invalidatedatacache("game-settings");
	if (db_affected_rows()>0) {
		return true;
	}else{
		return false;
	}
}

function loadsettings(){
	global $settings;
	// as this seems to be a common complaint, examine the execution path
	// of this function, it will only load the settings once per page hit,
	// in subsequent calls to this function, $settings will be an array,
	// thus this function will do nothing.
	// slight change in 1.1.1 ... let's store a serialized array instead of a cached query
	// we need it too often and the for/while construct necessary is just too much for it.
	if (!is_array($settings)){
		$settings=datacache("game-settings");
		if (!is_array($settings)){
			$settings=array();
			$sql = "SELECT * FROM " . db_prefix("settings");
			$result = db_query($sql);//db_query_cached($sql,"game-settings");
			while ($row = db_fetch_assoc($result)) {
				$settings[$row['setting']] = $row['value'];
			}
			db_free_result($result);
			updatedatacache("game-settings",$settings);
		}
	}
}

function clearsettings(){
	//scraps the loadsettings() data to force it to reload.
	global $settings;
	unset($settings);
}

/**
 * Settings the game holds at one value whatever the settings table stores (Phase 6 task 7): getsetting() returns this
 * value, and Game Settings shows the setting locked and refuses a change (lib/configuration_descriptors.php declares it
 * "locked"). requirevalidemail (Phase 6 task 13c, S11 decision 5; it was held off whatever the state until then): held
 * off while account mail is not effectively on (a confirmed test mail for the current serverurl and sender, and the
 * switch on), because without mail no sign-up could confirm its address. While account mail is on it is not held, and
 * reads and saves as any other setting.
 *
 * @return array<string,string> setting => the value it is held at
 */
function resurrection_locked_settings(): array {
	return resurrection_requirevalidemail_allowed() ? [] : ['requirevalidemail' => '0'];
}

/** The settings resurrection_locked_settings() may hold; getsetting() asks it only about these. */
const RESURRECTION_LOCKABLE_SETTINGS = ['requirevalidemail'];

/**
 * Whether requirevalidemail may be on (decision 5): only while account mail is effectively on. Without a database
 * connection nothing can be on.
 */
function resurrection_requirevalidemail_allowed(): bool {
	if (empty($GLOBALS['dbinfo']['connection'])) return false;
	require_once __DIR__ . '/account_mail.php';
	return resurrection_account_mail_on();
}

/**
 * Settings the game reads only inside a range (Phase 6 task 8): getsetting() returns a stored value outside it as the
 * nearest bound, and Game Settings refuses a value outside it (lib/configuration_descriptors.php declares the bounds
 * from here). LOGINTIMEOUT: with 0, or a few seconds, every player is signed out on their next page load; above a day,
 * a closed browser stays signed in for days. account_mail_hourly (Phase 6 task 13a): the most account mail the game
 * sends in an hour; 0 would stop it, and above 1000 a host's mail quota is no protection. The sign-in limits (Phase 6
 * task 18, lib/signin_throttle.php): signin_fail_pair, failures for one name from one address in 15 minutes (below 3
 * a typo locks a player out, above 100 it stops no guesser); signin_fail_address, failures from one address in 15
 * minutes (below 5 a shared address locks out its players, above 1000 it is no limit); signin_fail_account, failures
 * for one name from every address in an hour (below 20 anyone could keep a player out by failing on purpose, above
 * 1000 it is no limit). The limits on sign-ups, commentary and player mail (Maintenance task 4, lib/abuse_limits.php):
 * signup_hourly, accounts made from one address in an hour (0 would stop every sign-up, which allowcreation is for;
 * above 100 it is no limit); comment_post_limit and comment_post_window, the comments one account may post in a
 * window of that many seconds (below 1 nobody could post; above 100 a flood passes; a window under 10 seconds holds
 * nothing back, and over an hour makes a player who posted a burst wait an hour); mail_send_limit and
 * mail_send_window, the same for the mail one account sends (a window from a minute to a day). Two settings the code read
 * but Game Settings never offered (Maintenance task 11): gravefightsperday, the graveyard fights a dead player gets at
 * each new day (below 1 the dead could never torment a soul for Ramius's favor; above 100 the graveyard has no limit
 * worth the name; the default is 10), and pvptimeout, the seconds after an attack during which nobody else can attack
 * that player (below a minute a second attacker can reach a player whose fight is still under way; above a day one
 * attack shields a player through several game days; the default is 600), and pvpminpurse (Maintenance task 155, issue
 * #38), the gold on hand below which the target list leaves a player out unless the viewer asks for them (0 leaves nobody
 * out; 100000 leaves out everyone who carries less than that; the default is 25), and resurrectionfavor (Maintenance
 * task 156, issue #42), the favor Ramius takes for a resurrection (below 10 a dead player would be back almost at once;
 * above 1000 the dead would need a thousand graveyard fights' worth; the default is 100). Player mail and its cleanup (Maintenance task
 * 12): mailsizelimit, the longest message in bytes, and inboxlimit, the messages an inbox holds before it stops taking
 * mail from other players, held to the values player mail always worked with (lib/player_mail.php refused to send or
 * read mail with any other; 65535 bytes is what the mail table's body holds); and oldmail, the days daily maintenance
 * keeps player mail: at least 1, because 0 deleted every message at the next run while 0 means "keep" for every other
 * housekeeping setting, and at most 3650 (ten years), which keeps mail as long as any game runs and keeps the cutoff
 * date daily maintenance works out well inside the dates the database stores.
 *
 * @return array<string,array{0:int,1:int}> setting => [lowest, highest]
 */
function resurrection_bounded_settings(): array {
	return ['LOGINTIMEOUT' => [300, 86400], 'account_mail_hourly' => [10, 1000],
		'signin_fail_pair' => [3, 100], 'signin_fail_address' => [5, 1000], 'signin_fail_account' => [20, 1000],
		'signup_hourly' => [1, 100], 'comment_post_limit' => [1, 100], 'comment_post_window' => [10, 3600],
		'mail_send_limit' => [1, 100], 'mail_send_window' => [60, 86400],
		'gravefightsperday' => [1, 100], 'pvptimeout' => [60, 86400], 'pvpminpurse' => [0, 100000],
		'resurrectionfavor' => [10, 1000],
		'mailsizelimit' => [1, 65535], 'inboxlimit' => [1, 10000], 'oldmail' => [1, 3650]];
}

/**
 * Whether the bank pays and charges no interest in this realm (Maintenance task 156, issue #42; the setting nointerest).
 * While it is on, a new day and Ramius's resurrection leave both savings and debt as they are.
 */
function resurrection_no_interest(): bool {
	return (int)getsetting('nointerest', 0) !== 0;
}

/** A bounded setting's value held inside its range (an integer); any other setting's value unchanged. */
function resurrection_bounded_setting(string $settingname, mixed $value): mixed {
	$bounds = resurrection_bounded_settings()[$settingname] ?? null;
	if ($bounds === null) return $value;
	$number = is_numeric($value) ? (int)$value : $bounds[0];
	return max($bounds[0], min($bounds[1], $number));
}

function getsetting($settingname,$default){
	global $settings;
	global $DB_USEDATACACHE,$DB_DATACACHEPATH;
	if (in_array((string)$settingname, RESURRECTION_LOCKABLE_SETTINGS, true)) {
		$locked = resurrection_locked_settings();
		if (array_key_exists((string)$settingname, $locked)) return $locked[(string)$settingname];
	}
	if ($settingname=="usedatacache") return $DB_USEDATACACHE;
		elseif ($settingname=="datacachepath") return $DB_DATACACHEPATH;
	if (!isset($settings[$settingname])) {
		loadsettings();
	}else {
		return resurrection_bounded_setting((string)$settingname, $settings[$settingname]);
	}
	if (!isset($settings[$settingname])){
		savesetting($settingname,$default);
		return resurrection_bounded_setting((string)$settingname, $default);
	}else{
		return resurrection_bounded_setting((string)$settingname, $settings[$settingname]);
	}
}
?>
