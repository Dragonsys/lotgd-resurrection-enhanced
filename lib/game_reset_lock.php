<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The game reset's closed sign (Maintenance task 117, issue #99, docs/MAINT117-20261218.md). While staff reset the game
 * (lib/game_reset.php) the game is down for maintenance, as it is while an upgrade is pending: lib/common.php answers every
 * request but a top administrator's with the "Down for Maintenance" page. The sign is one settings row,
 * game_reset_running, the UNIX time the reset began, written (and committed) before the reset's transaction starts and
 * deleted when the reset ends, whether it finished or failed. It is read only, never through getsetting(), which
 * would store a default for a row it does not find. A reset that died without deleting the row (the process was
 * killed) does not close the game for good: a row older than RESURRECTION_GAME_RESET_STALE seconds is ignored.
 */

/** The settings row that says a reset is running: the UNIX time it began. */
const RESURRECTION_GAME_RESET_SETTING = 'game_reset_running';

/** How long a row is believed, in seconds: a reset takes seconds, so a row older than this was left by a dead process. */
const RESURRECTION_GAME_RESET_STALE = 900;

/** The time a reset began when one is running now, or null. Never writes. */
function resurrection_game_reset_running(?int $now = null): ?int {
    global $settings;
    if (!is_array($settings)) loadsettings();
    $began = $settings[RESURRECTION_GAME_RESET_SETTING] ?? '';
    if (!is_string($began) || preg_match('/\A[0-9]{1,12}\z/', $began) !== 1) return null;
    $began = (int)$began;
    return ($now ?? time()) - $began < RESURRECTION_GAME_RESET_STALE ? $began : null;
}

/** Whether the game is closed because staff are resetting it. */
function resurrection_game_reset_closed(?int $now = null): bool {
    return resurrection_game_reset_running($now) !== null;
}

/** Closes the game: the row is written outside any transaction, so that every request sees it at once. */
function resurrection_game_reset_close(int $now): void {
    savesetting(RESURRECTION_GAME_RESET_SETTING, (string)$now);
}

/** Opens the game again. */
function resurrection_game_reset_open(): void {
    global $settings;
    db_query('DELETE FROM ' . db_prefix('settings') . ' WHERE setting=?', true, [RESURRECTION_GAME_RESET_SETTING]);
    if (is_array($settings)) unset($settings[RESURRECTION_GAME_RESET_SETTING]);
    invalidatedatacache('game-settings');
}
