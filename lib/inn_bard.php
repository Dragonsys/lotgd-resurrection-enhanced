<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/inn_economy.php';

/*
 * Seth the Bard's songs, part of the inn (maintenance task 168, issue #281). They began as the bundled module `sethsong`
 * (Eric Stevens, converted by Zach Lawson); the inn has always sent its players to Seth, so the songs now live with it.
 * The page is inn.php?op=bard (lib/inn/inn_bard.php), and its text, its odds and its settings are the module's.
 */

/**
 * The bard's settings, with the defaults the module stored: setting => default. The first two are the percentages of the
 * player's hitpoints a burp and a snapped string cost, the third the percentage of the maximum a song may heal.
 */
const RESURRECTION_BARD_SETTINGS = [
    'bardburphploss' => 10, 'bardstringhploss' => 20, 'bardhpgain' => 20,
    'bardmaxgems' => 1, 'bardmingems' => 1, 'bardmingold' => 10, 'bardmaxgold' => 50, 'bardgoldloss' => 5,
    'bardvisits' => 1,
];

/**
 * The settings as whole numbers, or a DomainException for a stored value the songs cannot use: not a whole number, below
 * 0, a percentage above 100, or a lowest above its highest. The editor refuses these too; this holds for a database that
 * was changed some other way. With $lock the rows are read again and locked, for the song inside the player's
 * transaction, so a change an administrator saves meanwhile cannot slip into it.
 * @return array<string,int>
 */
function resurrection_bard_settings(bool $lock = false): array {
    $stored = [];
    if ($lock) {
        $marks = implode(',', array_fill(0, count(RESURRECTION_BARD_SETTINGS), '?'));
        foreach (db_query('SELECT setting,value FROM ' . db_prefix('settings') . ' WHERE setting IN (' . $marks . ') ORDER BY setting FOR UPDATE', true, array_keys(RESURRECTION_BARD_SETTINGS)) as $row) {
            $stored[$row['setting']] = $row['value'];
        }
    }
    $values = [];
    foreach (RESURRECTION_BARD_SETTINGS as $key => $default) {
        $value = filter_var((string)($lock ? ($stored[$key] ?? $default) : getsetting($key, $default)), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483646]]);
        if ($value === false) throw new DomainException('Negative or invalid song setting.');
        $values[$key] = $value;
    }
    foreach (['bardburphploss', 'bardstringhploss', 'bardhpgain'] as $key) {
        if ($values[$key] > 100) throw new DomainException('Invalid song percentage.');
    }
    if ($values['bardmingold'] > $values['bardmaxgold'] || $values['bardmingems'] > $values['bardmaxgems']) throw new DomainException('Invalid song range.');
    return $values;
}

/**
 * The settings and the player's count of songs today must both be usable before the page shows or does anything.
 * @return array<string,int> the settings
 */
function resurrection_bard_validate_state(bool $lock = false): array {
    global $session;
    $settings = resurrection_bard_settings($lock);
    $heard = $session['user']['seenbard'] ?? null;
    if ((!is_string($heard) && !is_int($heard)) || filter_var($heard, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483646]]) === false) {
        throw new DomainException('Invalid song visits.');
    }
    return $settings;
}

/**
 * A refused song in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and one way out,
 * the bard (inn.php?op=bard), whose GET only asks whether to listen, or the inn when the bard's own page would refuse the
 * same stored state again ($toBard false). The Shades for the dead.
 */
function resurrection_bard_refuse(int $status, string $message, bool $toBard = true): never {
    resurrection_inn_refuse($status, $message, $toBard ? ['Return to the bard', 'inn.php?op=bard'] : null);
}

/**
 * One song: the day's count goes up, and a random verse does what it says.
 * @param array<string,int> $settings the settings the song was checked against (resurrection_bard_validate_state())
 */
function resurrection_bard_sing(array $settings): void {
    global $session;
    $mostgold = $settings['bardmaxgold'];
    $leastgold = $settings['bardmingold'];
    $lgain = $settings['bardhpgain'];
    $bloss = $settings['bardburphploss'];
    $sloss = $settings['bardstringhploss'];
    $gold = $settings['bardgoldloss'];
    $mostgems = $settings['bardmaxgems'];
    $leastgems = $settings['bardmingems'];

    $session['user']['seenbard'] = (int)$session['user']['seenbard'] + 1;
    $rnd = e_rand(0, 18);
    output("%s`0 clears his throat and begins:`n`n`^", getsetting("bard", "`^Seth"));
    switch ($rnd) {
    case 0:
        output("`@Green Dragon`^ is green,`n`@Green Dragon`^ is fierce.`n");
        output("I fancy for a`n`@Green Dragon`^ to pierce.`n`n");
        output("`0You gain TWO forest fights for today!");
        $session['user']['turns'] += 2;
        break;
    case 1:
        // Since masters are now editable, pick a random one.
        $sql = "SELECT creaturename FROM " . db_prefix("masters") . " ORDER BY RAND(" . e_rand() . ") LIMIT 1";
        $res = db_query($sql);
        if (db_num_rows($res)) {
            $row = db_fetch_assoc($res);
            $name = $row['creaturename'];
        } else {
            $name = "MightyE";
        }
        output("%s, I scoff at thee and tickleth your toes.`n", $name);
        output("For they smell most foul and seethe a stench far greater than you know!`n`n");
        output("`0You feel jovial, and gain an extra forest fight.");
        $session['user']['turns']++;
        break;
    case 2:
        output("Membrane Man, Membrane Man.`n");
        output("Membrane man hates %s`^ man.`n", $session['user']['name']);
        output("They have a fight, Membrane wins.`n");
        output("Membrane Man.`n`n");
        output("`0You're not quite sure what to make of this.");
        output("You merely back away, and think you'll visit %s`0 when he's feeling better.", getsetting("bard", "`^Seth"));
        output("Having rested a while though, you think you could face another forest creature.");
        $session['user']['turns']++;
        break;
    case 3:
        output("Gather 'round and I'll tell you a tale`nmost terrible and dark`nof %s`^ and his unclean beer`nand how he hates this bard!`n`n", getsetting('barkeep', '`tCedrik'));
        output("`0You realize he's right, %s`0's beer really is nasty.", getsetting('barkeep', '`tCedrik'));
        output("That's why most patrons prefer his ale.");
        output("Though you don't really gain anything from the tale from %s`0, you do happen to notice a few gold on the ground!", getsetting("bard", "`^Seth"));
        $gain = e_rand($leastgold, $mostgold);
        $session['user']['gold'] += $gain;
        debuglog("found $gain gold near Seth");
        break;
    case 4:
        output("So a pirate goes into a bar with a steering wheel in his pants.`n");
        output("The bartender says, \"You know you have a steering wheel in your pants?\"`n");
        output("The pirate replies, \"Yaaarr, 'tis drivin' me nuts!\"`n`n");
        output("`0With a good hearty chuckle in your soul, you advance on the world, ready for anything!");
        $session['user']['hitpoints'] = round(max($session['user']['maxhitpoints'], $session['user']['hitpoints']) * (($lgain / 100) + 1), 0);
        break;
    case 5:
        output("Listen close and hear me well: every second we draw even closer to death.  *wink*`n`n");
        output("`0Depressed, you head for home... and lose a forest fight!");
        $session['user']['turns']--;
        if ($session['user']['turns'] < 0) $session['user']['turns'] = 0;
        break;
    case 6:
        output("I love MightyE, MightyE weaponry, I love MightyE, MightyE weaponry, I love MightyE, MightyE weaponry, nothing kills as good as MightyE... WEAPONRY!`n`n");
        output("`0You think %s`0 is quite correct.`n", getsetting("bard", "`^Seth"));
        output("You want to go out and kill something.");
        output("You leave and think about bees and fish for some reason.");
        $session['user']['turns']++;
        break;
    case 7:
        output("%s`0 seems to sit up and prepare himself for something impressive.", getsetting("bard", "`^Seth"));
        output("He then burps loudly in your face.");
        output("\"`^Was that entertaining enough?`0\"`n`n");
        output("`0The smell is overwhelming.");
        output("You feel a little ill and lose some hitpoints.");
        $session['user']['hitpoints'] -= round($session['user']['maxhitpoints'] * ($bloss / 100), 0);
        if ($session['user']['hitpoints'] <= 0) $session['user']['hitpoints'] = 1;
        break;
    case 8:
        output("`0\"`^What is the sound of one hand clapping?`0\" asks %s`0.", getsetting("bard", "`^Seth"));
        if ($session['user']['gold'] >= $gold) {
            output("While you ponder this conundrum, %s`0 \"liberates\" a small entertainment fee from your purse.`n`n", getsetting("bard", "`^Seth"));
            output("You lose %s gold!", $gold);
            $session['user']['gold'] -= $gold;
            debuglog("lost $gold gold to Seth");
        } else {
            output("While you ponder this conundrum, %s`0 attempts to \"liberate\" a small entertainment fee from your purse, but doesn't find enough to bother with.", getsetting("bard", "`^Seth"));
        }
        break;
    case 9:
        $gems = e_rand($leastgems, $mostgems);
        output("What do you call a fish with no eyes?`n`n");
        output("A fsshh.`n`n");
        output("`0You groan as %s`0 laughs heartily.", getsetting("bard", "`^Seth"));
        if ($gems == 0) {
            output("Shaking your head, you turn to go back to the inn.");
        }
        if ($gems == 1) {
            output("Shaking your head, you notice a gem in the dust.");
            $session['user']['gems']++;
        } else {
            output("Shaking your head, you notice %s gems in the dust.", $gems);
            $session['user']['gems'] += $gems;
        }
        debuglog("got $gems gem\\(s\\) from Seth");
        break;
    case 10:
        output("%s`0 plays a soft but haunting melody.`n`n", getsetting("bard", "`^Seth"));
        output("You feel relaxed, and your wounds seem to fade away.");
        if ($session['user']['hitpoints'] < $session['user']['maxhitpoints']) $session['user']['hitpoints'] = $session['user']['maxhitpoints'];
        break;
    case 11:
        output("%s`0 plays a melancholy dirge for you.`n`n", getsetting("bard", "`^Seth"));
        output("You feel lower in spirits, you may not be able to face as many villains today.");
        $session['user']['turns']--;
        if ($session['user']['turns'] < 0) $session['user']['turns'] = 0;
        break;
    case 12:
        output("The ants go marching one by one, hoorah, hoorah.`n");
        output("The ants go marching one by one, hoorah, hoorah!`n");
        output("The ants go marching one by one and the littlest one stops to suck his thumb, and they all go marching down, to the ground, to get out of the rain...`n");
        output("bum bum bum`n");
        output("The ants go marching two by two, hoorah, hoorah!....`n`n");
        output("%s`0 continues to sing, but not wishing to learn how high he can count, you quietly leave.`n`n", getsetting("bard", "`^Seth"));
        output("Having rested a while, you feel refreshed.");
        if ($session['user']['hitpoints'] < $session['user']['maxhitpoints']) $session['user']['hitpoints'] = $session['user']['maxhitpoints'];
        break;
    case 13:
        output("There once was a lady from Venus, her body was shaped like a ...`n`n");
        if ($session['user']['sex'] == SEX_FEMALE) {
            output("%s`0 is cut short by a curt slap across his face!", getsetting("bard", "`^Seth"));
            output("Feeling rowdy, you gain a forest fight.");
        } else {
            output("%s`0 is cut short as you burst out in laughter, not even having to hear the end of the rhyme.", getsetting("bard", "`^Seth"));
            output("Feeling inspired, you gain a forest fight.");
        }
        $session['user']['turns']++;
        break;
    case 14:
        output("%s`0 plays a rousing call-to-battle that wakes the warrior spirit inside of you.`n`n", getsetting("bard", "`^Seth"));
        output("`0You gain a forest fight!");
        $session['user']['turns']++;
        break;
    case 15:
        output("%s`0 seems preoccupied with your... eyes.`n`n", getsetting("bard", "`^Seth"));
        if ($session['user']['sex'] == SEX_FEMALE) {
            output("`0You receive one charm point!");
            $session['user']['charm']++;
        } else {
            output("`0Furious, you stomp out of the bar!");
            output("You gain a forest fight in your fury.");
            $session['user']['turns']++;
        }
        break;
    case 16:
        output("%s`0 begins to play, but a lute string snaps, striking you square in the eye.`n`n", getsetting("bard", "`^Seth"));
        output("`0\"`^Whoops, careful, you'll shoot your eye out kid!`0\"`n`n");
        output("You lose some hitpoints!");
        $session['user']['hitpoints'] -= round($session['user']['maxhitpoints'] * ($sloss / 100), 0);
        if ($session['user']['hitpoints'] < 1) $session['user']['hitpoints'] = 1;
        break;
    case 17:
        output("%s`0 begins to play, but a rowdy patron stumbles past, spilling beer on you.", getsetting("bard", "`^Seth"));
        output("You miss the performance as you wipe the swill from your %s.", $session['user']['armor']);
        break;
    case 18:
        output("%s`0 stares at you thoughtfully, obviously rapidly composing an epic poem...`n`n", getsetting("bard", "`^Seth"));
        output("`^U-G-L-Y, You ain't got no alibi -- you ugly, yeah yeah, you ugly!`n`n");
        $session['user']['charm']--;
        if ($session['user']['charm'] < 0) {
            output("`0If you had any charm, you'd have been offended, instead, %s`0 breaks a lute string.", getsetting("bard", "`^Seth"));
        } else {
            output("`n`n`0Depressed, you lose a charm point.");
        }
        break;
    }
}
