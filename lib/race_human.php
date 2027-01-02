<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Human, the race the game itself provides (maintenance task 174, issue #281). It was the bundled module racehuman until then;
 * 1.1.2 made a Human of every player when no race module was installed (lib/newday/setrace.php), and I decided on 2027-01-01
 * that the game should always have one race to give, so it is part of the game and can be neither switched off nor
 * uninstalled. The other three bundled races, Elf, Dwarf and Troll, are modules like any other, which the game reaches only
 * through their spec (lib/race_helper.php) and their hooks.
 *
 * What the module's hooks did is here, with the module's texts and numbers: the forest fights the race gives and the chance
 * of dying in the mine are the game settings `humanforestbonus` and `humanminedeathchance`, and modulehook() calls
 * resurrection_human_hook() for the three hooks a race module answers, after the modules, so a module that asks for the
 * names of the races finds this one among them. The race page offers it and tells its story by resurrection_human_choose()
 * and resurrection_human_story(), as the specialty page does for Mystical Powers. Its text keeps the translation namespace
 * of the module it was, so translations carry on. Human's village and its stables are not the game's: the Villages module
 * brings them (its own race hooks answer `race-chosen`, and `corerace-village` gives the village's name to the race page).
 *
 * Original module by Eric Stevens. Rewritten on the shared race helper by Eric Baugh.
 */

/** The race the game itself provides, as the accounts' `race` column holds it. 1.1.2 made a player this when no race module was installed. */
const RESURRECTION_RACE_FALLBACK = 'Human';
/** What a choice holds in place of a module's name for the race the game itself provides. */
const RESURRECTION_RACE_CORE = '';
/** The translation namespace of its text, as the module wrote it. */
const RESURRECTION_HUMAN_SCHEMA = 'module-racehuman';
/** The hooks modulehook() answers for the game's own race. */
const RESURRECTION_HUMAN_HOOKS = ['racenames', 'raceminedeath', 'newday'];
/** The name of the human village the race page gives when no module says otherwise. */
const RESURRECTION_HUMAN_VILLAGE = 'Romar';

/** The extra forest fights Humans get every new day, from 1 to 3 (the game setting `humanforestbonus`). */
function resurrection_human_bonus(): int {
    return (int)getsetting('humanforestbonus', 2);
}

/** The chance in percent that a Human who is buried in a cave-in in the mine dies of it (the game setting `humanminedeathchance`). */
function resurrection_human_minedeath(): int {
    return (int)getsetting('humanminedeathchance', 90);
}

/**
 * The mine chance as the gold mine's secured event binds its action to it (modules/goldmine.php): the stored value read
 * straight from the settings table, locked when the action runs, and a value that is not a whole number from 0 to 100 is refused.
 * A row that is not stored is the default.
 */
function resurrection_human_minedeath_checked(bool $lock = false): int {
    $rows = db_query('SELECT value FROM ' . db_prefix('settings') . ' WHERE setting=?' . ($lock ? ' FOR UPDATE' : ''), true, ['humanminedeathchance']);
    if ($rows === []) return 90;
    $value = $rows[0]['value'];
    if (!is_string($value) || preg_match('/\A(?:0|[1-9][0-9]{0,2})\z/D', $value) !== 1 || (int)$value > 100) throw new DomainException('Invalid mine configuration.');
    return (int)$value;
}

/**
 * The game's own race's part of a hook that race modules answer, called by modulehook() once the modules have had theirs:
 * the name among the races, the chance of dying in the mine and the extra forest fights of the new day (also Ramius's
 * resurrection, which runs the same hook), as the module answered them, in the module's translation namespace.
 *
 * @param array<array-key, mixed> $args
 * @return array<array-key, mixed>
 */
function resurrection_human_hook(string $hookname, array $args): array {
    global $session;
    tlschema(RESURRECTION_HUMAN_SCHEMA);
    try {
        switch ($hookname) {
        case 'racenames':
            $args[RESURRECTION_RACE_FALLBACK] = RESURRECTION_RACE_FALLBACK;
            break;
        case 'raceminedeath':
            if (($session['user']['race'] ?? '') === RESURRECTION_RACE_FALLBACK) $args['chance'] = resurrection_human_minedeath();
            break;
        case 'newday':
            if (($session['user']['race'] ?? '') === RESURRECTION_RACE_FALLBACK) {
                require_once __DIR__ . '/race_helper.php';
                $bonus = resurrection_human_bonus();
                [$word, $fights] = resurrection_race_turns_words($bonus);
                $args['turnstoday'] = ($args['turnstoday'] ?? '') . ', Race (human): ' . $bonus;
                $session['user']['turns'] += $bonus;
                output("`n`&Because you are human, you gain `^%s extra`& forest fights for today!`n`0", $word, $fights);
            }
            break;
        }
    } finally {
        tlschema();
    }
    return $args;
}

/**
 * The name of the human village for the race page: whatever a module that brings the village answers to `corerace-village`,
 * and Romar when none does (1.1.2's race module said Romar without a module that renames it).
 */
function resurrection_human_village(): string {
    $answer = modulehook('corerace-village', ['race' => RESURRECTION_RACE_FALLBACK, 'name' => RESURRECTION_HUMAN_VILLAGE]);
    $name = is_array($answer) ? ($answer['name'] ?? '') : '';
    return is_string($name) && trim($name) !== '' ? $name : RESURRECTION_HUMAN_VILLAGE;
}

/** The race page's offer of it: what the player recalls, and the button. */
function resurrection_human_choose(): void {
    $village = resurrection_human_village();
    tlschema(RESURRECTION_HUMAN_SCHEMA);
    try {
        require_once __DIR__ . '/race_onboarding.php';
        output("`0On the plains in the city of %s, the city of `&men`0; always following your father and looking up to his every move, until he sought out the `@Green Dragon`0, never to be seen again.`n`n", $village);
        resurrection_race_form(RESURRECTION_RACE_FALLBACK);
    } finally {
        tlschema();
    }
}

/** The story the player reads once they have chosen it. */
function resurrection_human_story(): void {
    tlschema(RESURRECTION_HUMAN_SCHEMA);
    try {
        require_once __DIR__ . '/race_helper.php';
        [$word, $fights] = resurrection_race_turns_words(resurrection_human_bonus());
        output("`&As a human, your size and strength permit you the ability to effortlessly wield weapons, tiring much less quickly than other races.`n`^You gain %s extra forest %s each day!", $word, $fights);
    } finally {
        tlschema();
    }
}
