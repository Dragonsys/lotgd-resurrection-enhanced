<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The odds of each forest search (Maintenance task 112, issue #35).
 *
 * 1.1.2 fixed what each way of searching the forest paid: thrill seeking gave 10% more gold and experience, seeking
 * suicidally 25% more, slumming and the ordinary search nothing extra, every win found a gem with the same chance
 * (forestgemchance), and a search drew a forest event with the same chance whichever way it was made. Game Settings now
 * holds one set of three numbers for each of the four searches:
 *
 *   forest{slum,normal,thrill,suicide}bonus  gold and experience, percent (-50 to 200; 0, 0, 10 and 25 are 1.1.2's)
 *   forest{slum,normal,thrill,suicide}gem    a gem after a win is 1 in this many (1 to 1000); 0 uses forestgemchance
 *   forest{slum,normal,thrill,suicide}event  points added to the forest event chance (-100 to 100; 0 changes nothing)
 *
 * With the defaults every search is what 1.1.2 made it. The search kind is one of '' (the ordinary search), 'slum',
 * 'thrill' and 'suicide'; the fight keeps it in its stored options (options.search), so the win reads it from the
 * stored fight and never from a request. These helpers are pure arithmetic over getsetting(), so the game and its
 * tests (tests/unit/ForestSearchOddsTest.php) use the same rules. Foe levels, foe strength and group sizes are not
 * touched here.
 */

/** The searches, in the order Game Settings lists them. */
const RESURRECTION_FOREST_SEARCHES = ['slum', 'normal', 'thrill', 'suicide'];

/** The most a gem chance can be set to (1 in this many). */
const RESURRECTION_FOREST_GEM_CHANCE_LIMIT = 1000;

/**
 * The kind of a search from the value the forest form sends or the stored fight holds: 'slum', 'thrill' or 'suicide',
 * and '' for the ordinary search and for anything else.
 */
function resurrection_forest_search_kind(mixed $type): string {
    return is_string($type) && in_array($type, ['slum', 'thrill', 'suicide'], true) ? $type : '';
}

/** The gold and experience bonus of a search, percent, cut to -50 to 200. */
function resurrection_forest_search_bonus(string $search): int {
    $percent = match (resurrection_forest_search_kind($search)) {
        'slum' => (int)getsetting("forestslumbonus", 0),
        'thrill' => (int)getsetting("forestthrillbonus", 10),
        'suicide' => (int)getsetting("forestsuicidebonus", 25),
        default => (int)getsetting("forestnormalbonus", 0),
    };
    return max(-50, min(200, $percent));
}

/** One reward value after a bonus. A bonus of 0 leaves the value as it is, as 1.1.2 did for the searches with none. */
function resurrection_forest_scale_reward(mixed $amount, int $percent): mixed {
    if ($percent === 0) { return $amount; }
    $scaled = round($amount * ((100 + $percent) / 100), 0);
    return $scaled < 0 ? 0.0 : $scaled;
}

/** A foe with its gold and experience changed by the search's bonus. */
function resurrection_forest_apply_bonus(array $badguy, string $search): array {
    $percent = resurrection_forest_search_bonus($search);
    foreach (['creatureexp', 'creaturegold'] as $key) {
        if (array_key_exists($key, $badguy)) {
            $badguy[$key] = resurrection_forest_scale_reward($badguy[$key], $percent);
        }
    }
    return $badguy;
}

/**
 * The chance, "1 in N", of a gem after a win in this kind of search, before the alter-gemchance hook: the search's own
 * setting, or forestgemchance while the search's setting is 0 (which every search stores by default).
 */
function resurrection_forest_search_gem_chance(string $search): int {
    $own = match (resurrection_forest_search_kind($search)) {
        'slum' => (int)getsetting("forestslumgem", 0),
        'thrill' => (int)getsetting("forestthrillgem", 0),
        'suicide' => (int)getsetting("forestsuicidegem", 0),
        default => (int)getsetting("forestnormalgem", 0),
    };
    if ($own >= 1) { return min(RESURRECTION_FOREST_GEM_CHANCE_LIMIT, $own); }
    return (int)getsetting("forestgemchance", 25);
}

/** The points a search adds to the forest event chance, cut to -100 to 100. */
function resurrection_forest_search_event_shift(string $search): int {
    $points = match (resurrection_forest_search_kind($search)) {
        'slum' => (int)getsetting("forestslumevent", 0),
        'thrill' => (int)getsetting("forestthrillevent", 0),
        'suicide' => (int)getsetting("forestsuicideevent", 0),
        default => (int)getsetting("forestnormalevent", 0),
    };
    return max(-100, min(100, $points));
}

/**
 * The forest event chance of a search: the chance resurrection_forest_event_chance() gives, plus the search's points,
 * cut to 0 to 100.
 */
function resurrection_forest_search_event_chance(int $chance, string $search): int {
    return max(0, min(100, $chance + resurrection_forest_search_event_shift($search)));
}
