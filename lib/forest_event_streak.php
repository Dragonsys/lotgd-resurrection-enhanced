<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The forest's event chance after a run of searches with no event (Maintenance task 88, issue #36).
 *
 * 1.1.2 drew a forest event with the same chance on every search (the forestchance setting, 15 by default), so a player
 * could search many times with nothing special happening. Each account now counts its searches since its last event
 * (accounts.forestdry); once the count passes foreststreakstart, each further search adds foreststreakstep points to
 * the chance, and an event sets the count back to 0, so the chance is the base again. The rule is one pure function so
 * the game and its balance test (tests/unit/ForestEventStreakTest.php) use the same arithmetic.
 */

/** The most the count is kept at: the chance is 100 long before, whatever the settings, and the column stays small. */
const RESURRECTION_FOREST_STREAK_COUNT_LIMIT = 1000;

/**
 * The chance, in percent, that the next search draws a forest event.
 *
 * @param int $base   the forestchance setting
 * @param int $dry    this player's searches since the last event
 * @param int $start  the searches with no event after which the chance rises (foreststreakstart)
 * @param int $step   the points added for each search past that (foreststreakstep); 0 keeps the chance fixed
 */
function resurrection_forest_event_chance(int $base, int $dry, int $start, int $step): int {
    $base = max(0, min(100, $base));
    // A host that set the base to 0 turned the forest's events off; a streak never turns them back on.
    if ($base === 0) { return 0; }
    $past = max(0, max(0, $dry) - max(0, $start));
    return min(100, $base + $past * max(0, $step));
}

/**
 * The player's count after a search: 0 once an event was drawn, one more (up to the limit) when none was.
 */
function resurrection_forest_streak_next(int $dry, bool $eventDrawn): int {
    return $eventDrawn ? 0 : min(RESURRECTION_FOREST_STREAK_COUNT_LIMIT, max(0, $dry) + 1);
}
