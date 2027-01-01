<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/game_reset.php';
require_once __DIR__ . '/player_mutation.php';

/*
 * The Reset game page and the Past seasons page (Maintenance task 117, issue #99, docs/MAINT117-20261218.md).
 *
 * Reset game (gamereset.php, the staff shell's Game section; SU_MEGAUSER only): says plainly, for each of the two kinds,
 * what goes and what stays and that a backup comes first, and holds one form for each kind. A form asks for the
 * signed-in administrator's own password and the word RESET, and posts with the CSRF token and a one-use action token
 * (scope game-reset, bound to the account and the number of the season that would end, so a form shown before another
 * reset is refused). The request is refused, and nothing is changed, for a wrong or missing token, a field the page
 * does not have, an unknown kind, a missing RESET or a wrong password; a wrong password is recorded, and five in
 * fifteen minutes refuse the next until the window passes (429). The page answers every refusal in its own frame with a
 * fresh form. The password is read from the request once, checked against the account's own stored hash and never
 * written, logged or shown.
 *
 * Past seasons (hof.php?op=seasons): each season that ended, newest first, with its dates, the kind of reset that ended
 * it and the record lib/game_reset.php stored.
 */

/** The action token's context: this account and the season a reset now would end. */
function resurrection_game_reset_context(int $by): string {
    return hash('sha256', json_encode(['game-reset', $by, resurrection_season_next_number()], JSON_THROW_ON_ERROR));
}

/**
 * The reset request (POST gamereset.php?op=run): checks everything, runs the reset and says what happened.
 *
 * @return array{0: string, 1: bool, 2: array{season: int, reset: int, deleted: int, clans: int, kind: string, keepclans: bool}|null} the notice, whether it
 *     refuses (the HTTP status is set), and the reset's result
 */
function resurrection_game_reset_handle(): array {
    global $session;
    $by = (int)$session['user']['acctid'];
    // The CSRF token, the method and the one-use action token: a refusal ends the request in the game's frame.
    resurrection_consume_action('game-reset', resurrection_game_reset_context($by));
    $refuse = static function (int $status, string $message): array {
        http_response_code($status);
        return [$message . ' Nothing was changed.', true, null];
    };
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'kind', 'keepclans', 'password', 'confirm']) !== []) {
        return $refuse(400, 'That request had fields this page does not use.');
    }
    $kind = $_POST['kind'] ?? null;
    if (!is_string($kind) || !isset(RESURRECTION_RESET_KINDS[$kind]) || !is_string($_POST['confirm'] ?? '') || !is_string($_POST['password'] ?? '')
        || !in_array($_POST['keepclans'] ?? '', ['', '1'], true)) {
        return $refuse(400, 'That request is not one this page offers.');
    }
    if (trim((string)($_POST['confirm'] ?? '')) !== 'RESET') {
        return $refuse(400, 'Type RESET in capital letters to confirm.');
    }
    if (resurrection_game_reset_throttled($by)) {
        return $refuse(429, 'Too many wrong passwords. Try again in a few minutes.');
    }
    if (!resurrection_game_reset_password_ok($by, $_POST['password'] ?? '')) {
        resurrection_game_reset_record_failure($by);
        return $refuse(403, 'That is not your password.');
    }
    $keepclans = $kind === 'season' && ($_POST['keepclans'] ?? '') === '1';
    try {
        $result = resurrection_game_reset_run($kind, $keepclans, $by);
    } catch (ResurrectionGameResetBusy $error) {
        return $refuse(409, $error->getMessage());
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error);
        try {
            db_query('INSERT INTO ' . db_prefix('gamelog') . ' (message,category,filed,date,who) VALUES (?,?,0,?,?)', true,
                ['The game reset failed and was rolled back: ' . get_class($error), 'reset', date('Y-m-d H:i:s'), $by]);
        } catch (Throwable) {
        }
        return $refuse(500, 'The reset failed, and the game is exactly as it was.');
    }
    $what = $kind === 'newgame' ? 'A new game has begun.' : 'A new season has begun.';
    return [$what, false, $result + ['kind' => $kind, 'keepclans' => $keepclans]];
}

/**
 * A list of lines as <ul>, each escaped.
 *
 * @param list<string> $lines
 */
function resurrection_game_reset_list(array $lines): string {
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<ul>' . implode('', array_map(static fn (string $line): string => '<li>' . $h($line) . '</li>', $lines)) . '</ul>';
}

/**
 * One kind's section: what goes, what stays, and its form.
 *
 * @param list<string> $goes
 * @param list<string> $stays
 */
function resurrection_game_reset_section(string $kind, array $goes, array $stays, string $context): string {
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $url = 'staff/gamereset.php?op=run';
    addnav('', $url);
    $button = $kind === 'newgame' ? 'Start a new game' : 'Start a new season';
    $out = '<section class="rz-module-confirm rz-gamereset-kind" aria-labelledby="rz-reset-' . $kind . '-title"><h3 id="rz-reset-' . $kind . '-title">'
        . $h(RESURRECTION_RESET_KINDS[$kind]) . '</h3><h4>What goes</h4>' . resurrection_game_reset_list($goes)
        . '<h4>What stays</h4>' . resurrection_game_reset_list($stays)
        . '<form class="rz-gamereset-form" action="' . $h($url) . '" method="POST" autocomplete="off">' . resurrection_action_fields('game-reset', $context)
        . '<input type="hidden" name="kind" value="' . $kind . '">';
    if ($kind === 'season') {
        $out .= '<p><label for="rz-reset-season-clans"><input type="checkbox" name="keepclans" value="1" id="rz-reset-season-clans" checked> Keep clans</label><br>'
            . 'Ticked, the clans stay with their members and ranks. Not ticked, every clan is deleted and every character is clanless.</p>';
    }
    return $out . '<p><label for="rz-reset-' . $kind . '-password">Your password</label><br><input type="password" name="password" id="rz-reset-' . $kind
        . '-password" autocomplete="current-password" required></p>'
        . '<p><label for="rz-reset-' . $kind . '-confirm">Type RESET to confirm</label><br><input type="text" name="confirm" id="rz-reset-' . $kind
        . '-confirm" autocomplete="off" required></p>'
        . '<p><button type="submit" class="button rz-button-primary">' . $h($button) . '</button></p></form></section>';
}

/**
 * What the page says about the tables of their own that modules ask a reset to empty (`reset_tables`), for the end of the
 * line about what every module keeps: the modules' names as the module list shows them, or nothing when no module asks.
 */
function resurrection_game_reset_module_tables_text(): string {
    $names = [];
    foreach (array_keys(resurrection_reset_module_tables()) as $module) {
        $formal = db_query('SELECT formalname FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module])[0]['formalname'] ?? '';
        $name = trim(full_sanitize((string)$formal));
        $names[] = $name !== '' ? $name : $module;
    }
    return $names === [] ? '' : ', and what modules keep in tables of their own (' . implode(', ', $names) . ')';
}

/**
 * The Reset game page's body: the notice (a refusal or the result), what the page does, and the two kinds.
 *
 * @param array{season: int, reset: int, deleted: int, clans: int, kind: string, keepclans: bool}|null $result
 */
function resurrection_game_reset_render(string $notice = '', bool $refused = false, ?array $result = null): void {
    global $session;
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $by = (int)$session['user']['acctid'];
    require_once __DIR__ . '/source_link.php';
    rawoutput('<section class="rz-gamereset" aria-labelledby="rz-gamereset-title"><h2 id="rz-gamereset-title">Reset game</h2>');
    if ($notice !== '') rawoutput('<p class="rz-setting-refused" role="' . ($refused ? 'alert' : 'status') . '">' . $h($notice) . '</p>');
    if ($result !== null) {
        $lines = ['The record of season ' . $result['season'] . ' is saved.',
            $result['reset'] . ($result['reset'] === 1 ? ' character' : ' characters') . ' started over at level 1, your own included.'];
        if ($result['kind'] === 'newgame') $lines[] = $result['deleted'] . ($result['deleted'] === 1 ? ' player account was' : ' player accounts were') . ' deleted.';
        $lines[] = $result['kind'] === 'newgame' || !$result['keepclans'] ? $result['clans'] . ($result['clans'] === 1 ? ' clan was' : ' clans were') . ' deleted.' : 'The clans stayed.';
        $lines[] = 'You are still signed in.';
        rawoutput(resurrection_game_reset_list($lines));
        addnav('', 'hof.php?op=seasons');
        rawoutput('<p><a href="hof.php?op=seasons">Open Past seasons</a>, as players see it in the Hall of Fame.</p></section>');
        return;
    }
    $counts = db_query('SELECT COUNT(*) AS accounts, COALESCE(SUM(superuser<>0),0) AS staff FROM ' . db_prefix('accounts'), true, [])[0] ?? ['accounts' => 0, 'staff' => 0];
    $clans = (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('clans'), true, [])[0]['n'] ?? 0);
    $backup = resurrection_doc_link('docs/HOST-GUIDE.md', 'the host guide, "Backups and restore"', '10-backups-and-restore');
    rawoutput('<p>Starts the game over. <strong>It cannot be undone: make a backup of the database first</strong> (' . $backup . ').</p>'
        . '<p>Before it changes anything, the page saves a record of the season that ends (its dates, the top ten by Dragon kills and by level, the largest clan), which players see under Past seasons in the Hall of Fame. '
        . 'The game is down for maintenance while it runs, and a failure leaves it exactly as it was. The reset goes in the game log.</p>'
        . '<p>Now: season ' . resurrection_season_next_number() . ', ' . $h(number_format((int)$counts['accounts'])) . ' accounts, '
        . $h(number_format((int)$counts['staff'])) . ' of them staff, and ' . $h(number_format($clans)) . ($clans === 1 ? ' clan' : ' clans') . '.</p>');
    $context = resurrection_game_reset_context($by);
    $always = ['Every character starts over as a new level 1 character: level, experience, hitpoints, gold, gems, bank gold, weapon, armor, mount, companions, buffs, specialty, race, charm, Dragon kills and Dragon Points, favor, turns, fights and PvP state.',
        'The Dragon kill chronicle, what every module keeps about a player (Daily Contracts, for one; a few choices that are not game state, such as the Drink Editor\'s access, are kept)' . resurrection_game_reset_module_tables_text() . '.',
        'The Daily News: it starts fresh with one line that the new season or game began.'];
    $staysAlways = ['Game settings, module settings and installed modules, bans, the Privacy Policy and the other game texts, and the game log.'];
    rawoutput(resurrection_game_reset_section('season',
        [...$always, 'The clans, with their members and ranks, unless Keep clans is ticked.'],
        ['Every account: login, password, e-mail address, preferences, staff flags, contributor points and bio.', 'Mail, comments and petitions.',
            'The clans, with their members and ranks, when Keep clans is ticked.', ...$staysAlways], $context));
    rawoutput(resurrection_game_reset_section('newgame',
        [...$always, 'Every account without a staff flag, with its mail, comments, petitions, poll votes, mail links, referral link and module data.',
            'Every clan, and every comment in the public places.'],
        ['Staff accounts (an account with any staff flag, yours included): each starts over as a new level 1 character, as in a new season, and keeps its login, password, e-mail address, preferences and flags.',
            'The staff chat and the petitions that stay, with their talk.', ...$staysAlways], $context));
    rawoutput('<p>A module that has data of its own can clear it when the game is reset: the <code>game-reset</code> hook (the module author guide says how).</p></section>');
}

/** The Past seasons page's body (hof.php?op=seasons): newest first, each season with its record; empty with none. */
function resurrection_seasons_render(): void {
    $seasons = resurrection_seasons_list(50);
    $t = static fn (string $text): string => htmlspecialchars((string)translate_inline($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $name = static fn (string $text): string => resurrection_appoencode_closed($text);
    rawoutput('<section class="rz-seasons" aria-labelledby="rz-seasons-title"><h2 id="rz-seasons-title">' . $t('Past seasons') . '</h2>');
    if ($seasons === []) {
        rawoutput('<p class="rz-staffhome-none">' . $t('No season has ended yet. When the staff start a new season or a new game, its record is kept here.') . '</p></section>');
        return;
    }
    $table = static function (string $caption, array $rows, bool $kills) use ($t, $name): string {
        $out = '<table class="rz-fit rz-season-table"><caption>' . $t($caption) . '</caption><thead><tr class="trhead"><th scope="col">' . $t('Rank') . '</th><th scope="col">'
            . $t('Name') . '</th><th scope="col">' . $t($kills ? 'Kills' : 'Level') . '</th><th scope="col">' . $t($kills ? 'Level' : 'Kills') . '</th></tr></thead><tbody>';
        if ($rows === []) return $out . '<tr class="trlight"><td colspan="4">' . $t('Nobody.') . '</td></tr></tbody></table>';
        foreach ($rows as $i => $row) {
            $out .= '<tr class="' . ($i % 2 ? 'trlight' : 'trdark') . '"><td>' . ($i + 1) . '</td><td>' . $name($row['name']) . '</td><td>'
                . ($kills ? $row['dragonkills'] : $row['level']) . '</td><td>' . ($kills ? $row['level'] : $row['dragonkills']) . '</td></tr>';
        }
        return $out . '</tbody></table>';
    };
    foreach ($seasons as $season) {
        $how = $season['kind'] === 'newgame' ? $t('A new game began.') : $t('A new season began.');
        rawoutput('<article class="rz-season"><h3>' . sprintf($t('Season %s'), (string)$season['season']) . '</h3><p>'
            . htmlspecialchars(substr($season['started'], 0, 10) . ' - ' . substr($season['ended'], 0, 10), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '. ' . $how . ' '
            . htmlspecialchars(sprintf((string)translate_inline('%s characters played.'), (string)$season['players']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
            . $table('Most Dragon kills', $season['summary']['kills'], true) . $table('Highest level', $season['summary']['levels'], false));
        $clan = $season['summary']['clan'];
        rawoutput('<p>' . ($clan === null ? $t('There was no clan.')
            : htmlspecialchars(sprintf((string)translate_inline('Largest clan: %s <%s>, with %s members.'), $clan['name'], $clan['short'], (string)$clan['members']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
            . '</p></article>');
    }
    rawoutput('</section>');
}
