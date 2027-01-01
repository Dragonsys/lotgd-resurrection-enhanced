<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/game_reset_lock.php';
require_once __DIR__ . '/module_declarations.php';
use Resurrection\Game\ModuleDeclaration;

/*
 * The game reset (Maintenance task 117, issue #99, docs/MAINT117-20261218.md): a top administrator starts the game over
 * from the Staff pages (gamereset.php), in one of two kinds, the way Blacknova Traders Enhanced resets its universe.
 *
 * - "season": a new season, keeping the players. Every account starts over as a new level 1 character (a new account's
 *   values for every column but the ones that make the account itself, RESURRECTION_RESET_KEEP_COLUMNS), and what a
 *   character owned or did goes: the Dragon kill chronicle, every module's preferences of a player (the module's game
 *   state), the tables of their own that modules declare for a reset (`reset_tables`) and the Daily News. Accounts, logins, e-mail, preferences, staff flags, mail, comments and
 *   petitions stay. The clans stay, with their members and ranks, when $keepclans; otherwise every clan is deleted and
 *   every character is clanless.
 * - "newgame": a new game. The same, and every account without a staff flag (superuser 0) is deleted with its mail,
 *   comments, news, petitions, poll votes, mail tokens and module data; every clan is deleted. A staff account stays and
 *   starts over as in a season. Settings, module settings and installed modules, bans, the Privacy Policy and the other
 *   game texts stay in both kinds.
 *
 * Before either kind changes anything, a short record of the ending season is stored in the seasons table (the number,
 * the dates, the kind, the top ten by Dragon kills and by level, the largest clan), which the Hall of Fame shows as Past
 * seasons. The reset runs in one transaction (every table it touches is InnoDB and it does no DDL), so a failure
 * leaves the game exactly as it was; the game is closed for the length of it (lib/game_reset_lock.php) and a lock
 * keeps daily maintenance and a second reset out. The `game-reset` module hook lets each module clear its own data
 * inside the same transaction.
 */

/** The kinds of reset: id => the name the page shows. */
const RESURRECTION_RESET_KINDS = ['season' => 'New season, keep the players', 'newgame' => 'Start a new game'];

/**
 * The account columns a reset never changes: what makes the account itself (its ID, login, password, address and its
 * verification, auth version, staff flags, sex and preferences), when it was made and last seen, whether it is locked
 * or banned over, its sign-in state (a signed-in player stays signed in), its contributor points, its referrer, its
 * public bio, the beta flag and the last Message of the day it read. Every other column starts again at what a new
 * account has, so a column a later task adds is reset without being listed.
 */
const RESURRECTION_RESET_KEEP_COLUMNS = ['acctid', 'login', 'password', 'emailaddress', 'emailvalidation', 'emailverified', 'authversion',
    'superuser', 'sex', 'prefs', 'regdate', 'lastip', 'uniqueid', 'laston', 'lasthit', 'loggedin', 'locked', 'banoverride', 'donation',
    'donationspent', 'donationconfig', 'referer', 'bio', 'biotime', 'beta', 'lastmotd'];

/** The columns that make a character's clan membership: kept when the clans are. */
const RESURRECTION_RESET_CLAN_COLUMNS = ['clanid', 'clanrank', 'clanjoindate'];

/**
 * The module preferences a reset keeps, "module:setting": what is a player's own choice or a staff permission rather
 * than the character's state, such as the Drink Editor's access and the choice not to slur speech when drunk. Each
 * installed module says which of its own it keeps in its `keep_prefs` declaration (maintenance task 169, issue #281; the
 * core's own list of two names is gone). It is read from every installed module, on or off, because it only keeps what
 * the reset would delete. A module may also add its own through the hook's keepprefs ($arguments is the hook's answer).
 *
 * @return list<string>
 */
function resurrection_reset_keep_prefs(mixed $arguments): array {
    $keep = [];
    foreach (resurrection_module_declarations(ModuleDeclaration::KEEP_PREFS, true) as $module => $declared) {
        foreach (ModuleDeclaration::keepPrefs($declared) as $name) $keep[] = $module . ':' . $name;
    }
    foreach (is_array($arguments) && is_array($arguments['keepprefs'] ?? null) ? $arguments['keepprefs'] : [] as $pref) {
        if (is_string($pref) && preg_match('/\A[A-Za-z0-9_]{1,50}:[A-Za-z0-9_]{1,50}\z/', $pref) === 1) $keep[] = $pref;
    }
    return array_values(array_unique($keep));
}

/**
 * The condition that leaves the kept preferences out of a delete on module_userprefs, and its values: every row that is
 * none of the "module:setting" pairs.
 *
 * @param list<string> $keepprefs
 * @return array{0: string, 1: list<string>}
 */
function resurrection_reset_keep_rule(array $keepprefs): array {
    $notkept = [];
    $kept = [];
    foreach ($keepprefs as $pref) {
        [$module, $setting] = explode(':', $pref, 2);
        $notkept[] = 'NOT (modulename=? AND setting=?)';
        array_push($kept, $module, $setting);
    }
    return [implode(' AND ', ['1=1', ...$notkept]), $kept];
}

/**
 * Every table the game itself owns, by name without the database prefix and in lower case: the tables of a fresh install
 * (the schema the installer makes, which the upgrade steps bring an older database to). A module's `reset_tables`
 * declaration is never allowed to name one of these (ModuleDeclaration::resetTables()), so a reset empties nothing the
 * game keeps.
 *
 * @return list<string>
 */
function resurrection_reset_core_tables(): array {
    require_once __DIR__ . '/installer/fresh_install.php';
    return array_values(array_unique(array_map('strtolower', [...array_keys(resurrection_fresh_schema()), ...RESURRECTION_INSTALL_MODULE_TABLES])));
}

/**
 * The tables of their own that modules ask a reset to empty (`reset_tables` of a module's `_getmoduleinfo()`; maintenance
 * task 173, issue #281: the game kept the one table, Dag's `bounty`, in a list of its own until then), by module name. It
 * is read from every installed module, on or off: the rows belong to characters, and a reset that leaves them behind
 * would hand a new character an old one's bounties when the module is switched on again.
 *
 * @return array<string, list<string>>
 */
function resurrection_reset_module_tables(): array {
    $core = resurrection_reset_core_tables();
    $found = [];
    foreach (resurrection_module_declarations(ModuleDeclaration::RESET_TABLES, true) as $module => $declared) {
        $tables = ModuleDeclaration::resetTables($declared, $core);
        if ($tables !== []) $found[(string)$module] = $tables;
    }
    return $found;
}

/** The faillog word of a wrong password on the reset page, and its limit: that many in the window refuse the next. */
const RESURRECTION_RESET_PASSWORD_FAILED = 'reset_password_failed';
const RESURRECTION_RESET_PASSWORD_LIMIT = 5;
const RESURRECTION_RESET_PASSWORD_WINDOW = 900;

/** A reset that cannot begin because daily maintenance or another reset holds the lock. */
final class ResurrectionGameResetBusy extends RuntimeException {}

/** The lock a reset takes so that two never overlap. */
function resurrection_game_reset_lock_name(): string {
    $rows = db_query('SELECT DATABASE() AS db', true, []);
    return 'resurrection-reset-' . substr(hash('sha256', (string)($rows[0]['db'] ?? '')), 0, 32);
}

/**
 * A stored setting's value, or $default when no row is stored; it never writes (getsetting() stores the default it is
 * given for a row it does not find, which a reset inside its transaction must not do).
 */
function resurrection_game_reset_setting(string $name, string $default): string {
    $rows = db_query('SELECT value FROM ' . db_prefix('settings') . ' WHERE setting=?', true, [$name]);
    return $rows === [] ? $default : (string)$rows[0]['value'];
}

/** @return list<int> the accounts that have a staff flag, in ID order */
function resurrection_game_reset_staff(): array {
    return array_map('intval', array_column(db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE superuser<>0 ORDER BY acctid', true, []), 'acctid'));
}

/** @param list<int|string> $values */
function resurrection_game_reset_marks(array $values): string {
    return implode(',', array_fill(0, count($values), '?'));
}

/**
 * The values a reset gives every account, as the assignments of one UPDATE: [column => [SQL, its parameters]].
 * What a new account has comes from resurrection_insert_account() (the first title, the starting gold, the village, empty
 * lists) and from the column's own default for the rest, written as DEFAULT so the database supplies it exactly as for
 * an INSERT that leaves the column out (a column a module added too). A column with no default that cannot be NULL gets
 * the empty value of its type.
 *
 * $reset names columns the list keeps that the caller wants reset all the same: Ironman mode's new character resets lasthit, so
 * that its first new day is due at once (Maintenance task 151).
 *
 * @param list<string> $reset
 * @return array<string, array{0: string, 1: list<mixed>}>
 */
function resurrection_game_reset_values(bool $keepclans, array $reset = []): array {
    $keep = array_values(array_diff(RESURRECTION_RESET_KEEP_COLUMNS, $reset));
    if ($keepclans) array_push($keep, ...RESURRECTION_RESET_CLAN_COLUMNS);
    $titles = db_query('SELECT male,female FROM ' . db_prefix('titles') . ' WHERE dk=0 ORDER BY titleid LIMIT 1', true, []);
    $male = (string)($titles[0]['male'] ?? 'Farmboy');
    $female = (string)($titles[0]['female'] ?? 'Farmboy');
    $special = [
        'title' => ['IF(sex=1,?,?)', [$female, $male]],
        'name' => ["CONCAT(IF(sex=1,?,?),' ',login)", [$female, $male]],
        'gold' => ['?', [(int)resurrection_game_reset_setting('newplayerstartgold', '50')]],
        'location' => ['?', [resurrection_game_reset_setting('villagename', LOCATION_FIELDS)]],
        'bufflist' => ['?', [serialize([])]], 'dragonpoints' => ['?', [serialize([])]], 'companions' => ['?', [serialize([])]],
        'allowednavs' => ['?', [serialize(['village.php' => true])]], 'restorepage' => ['?', ['village.php']],
    ];
    $values = [];
    foreach (db_query('SHOW COLUMNS FROM ' . db_identifier(db_prefix('accounts')), true, []) as $column) {
        $name = (string)$column['Field'];
        if (in_array($name, $keep, true)) continue;
        if (isset($special[$name])) { $values[$name] = $special[$name]; continue; }
        if ($column['Default'] !== null || $column['Null'] === 'YES' || str_contains((string)$column['Extra'], 'auto_increment')) {
            $values[$name] = ['DEFAULT', []];
        } else {
            $values[$name] = ['?', [preg_match('/int|double|float|decimal/', (string)$column['Type']) === 1 ? '0' : '']];
        }
    }
    return $values;
}

/**
 * The record of the season that ends: the top ten by Dragon kills (those with at least one) and by level, as the Hall of
 * Fame ranks them (leaderboard-hidden staff and locked accounts left out), each as name (with its colour codes, as
 * text), Dragon kills and level, and the clan with the most members (applicants not counted), or null with no clan.
 *
 * @return array{kills: list<array{name: string, dragonkills: int, level: int}>, levels: list<array{name: string, dragonkills: int, level: int}>, clan: array{name: string, short: string, members: int}|null}
 */
function resurrection_season_summary(): array {
    $rows = static fn (array $found): array => array_map(
        static fn (array $row): array => ['name' => (string)$row['name'], 'dragonkills' => (int)$row['dragonkills'], 'level' => (int)$row['level']], $found);
    $kills = db_query('SELECT name,dragonkills,level FROM ' . db_prefix('accounts') . ' WHERE locked=0 AND (superuser & ?)=0 AND dragonkills>0'
        . ' ORDER BY dragonkills DESC, level DESC, experience DESC, acctid LIMIT 10', true, [SU_HIDE_FROM_LEADERBOARD]);
    $levels = db_query('SELECT name,dragonkills,level FROM ' . db_prefix('accounts') . ' WHERE locked=0 AND (superuser & ?)=0'
        . ' ORDER BY level DESC, experience DESC, dragonkills DESC, acctid LIMIT 10', true, [SU_HIDE_FROM_LEADERBOARD]);
    $clan = db_query('SELECT c.clanname,c.clanshort,COUNT(*) AS members FROM ' . db_prefix('clans') . ' c INNER JOIN ' . db_prefix('accounts')
        . ' a ON a.clanid=c.clanid AND a.clanrank>? GROUP BY c.clanid,c.clanname,c.clanshort ORDER BY members DESC,c.clanid LIMIT 1', true, [CLAN_APPLICANT]);
    return [
        'kills' => $rows($kills),
        'levels' => $rows($levels),
        'clan' => $clan === [] ? null : ['name' => (string)$clan[0]['clanname'], 'short' => (string)$clan[0]['clanshort'], 'members' => (int)$clan[0]['members']],
    ];
}

/**
 * A stored record's summary column as the page shows it. Anything that is not the shape this file writes reads as an
 * empty record, so a damaged row never stops the page.
 *
 * @return array{kills: list<array{name: string, dragonkills: int, level: int}>, levels: list<array{name: string, dragonkills: int, level: int}>, clan: array{name: string, short: string, members: int}|null}
 */
function resurrection_season_summary_read(string $json): array {
    $empty = ['kills' => [], 'levels' => [], 'clan' => null];
    $data = json_decode($json, true);
    if (!is_array($data)) return $empty;
    $list = static function (mixed $rows): array {
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && is_string($row['name'] ?? null) && is_int($row['dragonkills'] ?? null) && is_int($row['level'] ?? null)) {
                $out[] = ['name' => $row['name'], 'dragonkills' => $row['dragonkills'], 'level' => $row['level']];
            }
        }
        return array_slice($out, 0, 10);
    };
    $clan = $data['clan'] ?? null;
    return ['kills' => $list($data['kills'] ?? null), 'levels' => $list($data['levels'] ?? null),
        'clan' => is_array($clan) && is_string($clan['name'] ?? null) && is_string($clan['short'] ?? null) && is_int($clan['members'] ?? null)
            ? ['name' => $clan['name'], 'short' => $clan['short'], 'members' => $clan['members']] : null];
}

/** The number the season that ends now has: one more than the highest stored. */
function resurrection_season_next_number(): int {
    return (int)(db_query('SELECT COALESCE(MAX(season),0)+1 AS n FROM ' . db_prefix('seasons'), true, [])[0]['n'] ?? 1);
}

/**
 * Stores the record of the season that ends at $now: the number, when it began (when the last one ended, or the first
 * account was made, or now), the kind, whether the clans were kept and how many characters it had. Returns the number.
 */
function resurrection_season_store(string $kind, bool $keepclans, int $now): int {
    $number = resurrection_season_next_number();
    $ended = date('Y-m-d H:i:s', $now);
    $previous = db_query('SELECT ended FROM ' . db_prefix('seasons') . ' ORDER BY season DESC LIMIT 1', true, []);
    if ($previous !== []) {
        $started = (string)$previous[0]['ended'];
    } else {
        $first = db_query('SELECT MIN(regdate) AS d FROM ' . db_prefix('accounts') . " WHERE regdate IS NOT NULL AND regdate>'2000-01-01 00:00:00'", true, []);
        $started = (string)($first[0]['d'] ?? '') !== '' ? (string)$first[0]['d'] : $ended;
    }
    $players = (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts'), true, [])[0]['n'] ?? 0);
    db_query('INSERT INTO ' . db_prefix('seasons') . ' (season,started,ended,kind,keepclans,players,summary) VALUES (?,?,?,?,?,?,?)', true,
        [$number, $started, $ended, $kind, $keepclans ? 1 : 0, $players, json_encode(resurrection_season_summary(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)]);
    return $number;
}

/**
 * The reset's changes, inside the caller's open transaction. Returns what it did: ['season' => the number that ended,
 * 'reset' => accounts started over, 'deleted' => accounts deleted, 'clans' => clans deleted].
 *
 * @return array{season: int, reset: int, deleted: int, clans: int}
 */
function resurrection_game_reset_work(string $kind, bool $keepclans, int $by, int $now): array {
    $staff = resurrection_game_reset_staff();
    if (!in_array($by, $staff, true)) throw new DomainException('The account that resets the game must be staff.');
    $newgame = $kind === 'newgame';
    if ($newgame) $keepclans = false;
    $in = resurrection_game_reset_marks($staff);
    $season = resurrection_season_store($kind, $keepclans, $now);

    // Each module clears its own data first, while the characters are still there to read. keepprefs: the module
    // preferences the core must leave in place ("module:setting").
    $arguments = modulehook('game-reset', ['kind' => $kind, 'keepclans' => $keepclans, 'staff' => $staff, 'keepprefs' => []]);
    $keepprefs = resurrection_reset_keep_prefs($arguments);

    $deleted = 0;
    $clans = 0;
    if ($newgame) {
        // The accounts that go, and what only they own.
        db_query('DELETE FROM ' . db_prefix('accounts_output') . " WHERE acctid NOT IN ($in)", true, $staff);
        db_query('DELETE c FROM ' . db_prefix('commentary') . ' c INNER JOIN ' . db_prefix('petitions') . " p ON c.section=CONCAT('pet-',p.petitionid) WHERE p.author NOT IN ($in)", true, $staff);
        db_query('DELETE FROM ' . db_prefix('petitions') . " WHERE author NOT IN ($in)", true, $staff);
        db_query('UPDATE ' . db_prefix('petitions') . " SET closeuserid=0 WHERE closeuserid<>0 AND closeuserid NOT IN ($in)", true, $staff);
        // The public places' comments (the staff chat and the talk of a petition that stays are kept) and what was
        // deleted of them.
        db_query('DELETE FROM ' . db_prefix('commentary') . " WHERE section<>'superuser' AND section NOT LIKE 'pet-%'", true, []);
        db_query('DELETE FROM ' . db_prefix('moderatedcomments'), true, []);
        db_query('DELETE FROM ' . db_prefix('mail') . " WHERE msgto NOT IN ($in) OR (msgfrom REGEXP '^[1-9][0-9]*\$' AND CAST(msgfrom AS UNSIGNED) NOT IN ($in))", true, [...$staff, ...$staff]);
        db_query('UPDATE ' . db_prefix('mail') . " SET originator=0 WHERE originator<>0 AND originator NOT IN ($in)", true, $staff);
        db_query('DELETE FROM ' . db_prefix('pollresults') . " WHERE account NOT IN ($in)", true, $staff);
        db_query('DELETE FROM ' . db_prefix('account_tokens') . " WHERE acctid NOT IN ($in)", true, $staff);
        // The mail log keeps counting the limits that look at an address, without the account.
        db_query('UPDATE ' . db_prefix('account_mail_log') . " SET acctid=0 WHERE acctid<>0 AND acctid NOT IN ($in)", true, $staff);
        // The debug log keeps the lines about staff, with the deleted side set to 0.
        db_query('DELETE FROM ' . db_prefix('debuglog') . " WHERE actor NOT IN ($in) AND target NOT IN ($in)", true, [...$staff, ...$staff]);
        db_query('UPDATE ' . db_prefix('debuglog') . " SET actor=0 WHERE actor<>0 AND actor NOT IN ($in)", true, $staff);
        db_query('UPDATE ' . db_prefix('debuglog') . " SET target=0 WHERE target<>0 AND target NOT IN ($in)", true, $staff);
        db_query('UPDATE ' . db_prefix('gamelog') . " SET who=0 WHERE who<>0 AND who NOT IN ($in)", true, $staff);
        db_query('UPDATE ' . db_prefix('motd') . " SET motdauthor=0 WHERE motdauthor<>0 AND motdauthor NOT IN ($in)", true, $staff);
        db_query('UPDATE ' . db_prefix('accounts') . " SET referer=0 WHERE referer<>0 AND referer NOT IN ($in)", true, $staff);
    } else {
        db_query('UPDATE ' . db_prefix('accounts_output') . " SET output=''", true, []);
    }

    // The characters that stay start over.
    $assign = [];
    $parameters = [];
    foreach (resurrection_game_reset_values($keepclans) as $column => [$expression, $values]) {
        $assign[] = db_identifier($column) . '=' . $expression;
        array_push($parameters, ...$values);
    }
    if ($newgame) {
        db_query('DELETE FROM ' . db_prefix('accounts') . " WHERE acctid NOT IN ($in)", true, $staff);
        $deleted = db_affected_rows();
        $where = " WHERE acctid IN ($in)";
        array_push($parameters, ...$staff);
    } else {
        $where = '';
    }
    db_query('UPDATE ' . db_prefix('accounts') . ' SET ' . implode(',', $assign) . $where, true, $parameters);
    $reset = (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts'), true, [])[0]['n'] ?? 0);

    // What the characters did and owned.
    db_query('DELETE FROM ' . db_prefix('dragon_chronicle'), true, []);
    db_query('DELETE FROM ' . db_prefix('ironman_runs'), true, []);
    foreach (resurrection_reset_module_tables() as $tables) {
        foreach ($tables as $table) {
            if (db_table_exists(db_prefix($table))) db_query('DELETE FROM ' . db_identifier(db_prefix($table)), true, []);
        }
    }
    [$rule, $kept] = resurrection_reset_keep_rule($keepprefs);
    if ($newgame) {
        db_query('DELETE FROM ' . db_prefix('module_userprefs') . " WHERE userid>0 AND (userid NOT IN ($in) OR ($rule))", true, [...$staff, ...$kept]);
    } else {
        db_query('DELETE FROM ' . db_prefix('module_userprefs') . " WHERE userid>0 AND ($rule)", true, $kept);
    }
    db_query('DELETE FROM ' . db_prefix('news'), true, []);

    // The clans: kept with their members, or all deleted (a new game always deletes them).
    if (!$keepclans) {
        db_query('DELETE FROM ' . db_prefix('clans'), true, []);
        $clans = db_affected_rows();
        db_query('DELETE FROM ' . db_prefix('commentary') . " WHERE section LIKE 'clan-%'", true, []);
        db_query('DELETE FROM ' . db_prefix('module_objprefs') . " WHERE objtype='clans'", true, []);
    }

    // The newest player the home page names may be gone.
    $newest = db_query('SELECT value FROM ' . db_prefix('settings') . " WHERE setting='newestplayer'", true, []);
    if ($newest !== [] && (int)$newest[0]['value'] !== 0
        && db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [(int)$newest[0]['value']]) === []) {
        db_query('UPDATE ' . db_prefix('settings') . " SET value='0' WHERE setting='newestplayer'", true, []);
    }

    // The news starts fresh, with one line that says why; the staff audit log (the game log) says who did what.
    db_query('INSERT INTO ' . db_prefix('news') . ' (newstext,newsdate,newstime,accountid,arguments,tlschema) VALUES (?,?,?,0,?,?)', true,
        [$newgame ? '`^A new game has begun! The realm starts afresh.`0' : '`^A new season has begun! Every warrior starts again at level 1.`0',
            date('Y-m-d H:i:s', $now), $now, '', 'news']);
    db_query('INSERT INTO ' . db_prefix('gamelog') . ' (message,category,filed,date,who) VALUES (?,?,0,?,?)', true,
        [($newgame ? 'Started a new game' : 'Started a new season') . ' (season ' . $season . ' ended)'
            . ($newgame ? ': every player account deleted, every clan deleted' : ($keepclans ? ': clans kept' : ': every clan deleted')),
            'reset', date('Y-m-d H:i:s', $now), $by]);
    return ['season' => $season, 'reset' => $reset, 'deleted' => $deleted, 'clans' => $clans];
}

/** Drops the data caches a reset makes stale. */
function resurrection_game_reset_forget(): void {
    foreach (['game-settings', 'newest', 'charlisthomepage', 'petition_counts'] as $name) invalidatedatacache($name);
    foreach (['clandata-', 'comments-', 'mail-', 'list'] as $prefix) massinvalidate($prefix);
}

/**
 * Runs a reset for the staff account $by: takes the locks (ResurrectionGameResetBusy when daily maintenance or another
 * reset holds one), closes the game, makes every change in one transaction and opens the game again, whatever
 * happened. A failure rolls everything back and is thrown on. $kind is "season" or "newgame"; a new game never keeps
 * the clans.
 *
 * @return array{season: int, reset: int, deleted: int, clans: int}
 */
function resurrection_game_reset_run(string $kind, bool $keepclans, int $by, ?int $now = null): array {
    if (!isset(RESURRECTION_RESET_KINDS[$kind])) throw new InvalidArgumentException('Unknown kind of reset.');
    $connection = $GLOBALS['dbinfo']['connection'];
    if ($connection->inTransaction()) throw new LogicException('A reset runs in a transaction of its own.');
    require_once __DIR__ . '/maintenance.php';
    $now ??= time();
    $locks = [];
    foreach ([resurrection_maintenance_lock_name() => 'Daily maintenance is running. Try again in a minute.',
        resurrection_game_reset_lock_name() => 'Another reset is running.'] as $lock => $busy) {
        if ((string)(db_query('SELECT GET_LOCK(?,0) AS got', true, [$lock])[0]['got'] ?? '') !== '1') {
            foreach ($locks as $held) db_query('SELECT RELEASE_LOCK(?)', true, [$held]);
            throw new ResurrectionGameResetBusy($busy);
        }
        $locks[] = $lock;
    }
    resurrection_game_reset_close($now);
    try {
        $connection->beginTransaction();
        try {
            $result = resurrection_game_reset_work($kind, $keepclans, $by, $now);
            $connection->commit();
        } catch (Throwable $error) {
            try {
                $connection->rollBack();
            } catch (Throwable) {
                // The transaction is already over; there is nothing to undo.
            }
            throw $error;
        }
        resurrection_game_reset_forget();
        return $result;
    } finally {
        resurrection_game_reset_open();
        foreach ($locks as $held) db_query('SELECT RELEASE_LOCK(?)', true, [$held]);
    }
}

/** Whether this staff account has used up its wrong passwords on the reset page for now. */
function resurrection_game_reset_throttled(int $by, ?int $now = null): bool {
    $since = date('Y-m-d H:i:s', ($now ?? time()) - RESURRECTION_RESET_PASSWORD_WINDOW);
    $rows = db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('faillog') . ' WHERE post=? AND acctid=? AND date>?', true, [RESURRECTION_RESET_PASSWORD_FAILED, $by, $since]);
    return (int)($rows[0]['n'] ?? 0) >= RESURRECTION_RESET_PASSWORD_LIMIT;
}

/** Records a wrong password on the reset page: fixed word, the account, no value. */
function resurrection_game_reset_record_failure(int $by, ?int $now = null): void {
    require_once __DIR__ . '/account_mail.php';
    db_query('INSERT INTO ' . db_prefix('faillog') . ' (date,post,ip,acctid,id) VALUES (?,?,?,?,?)', true,
        [date('Y-m-d H:i:s', $now ?? time()), RESURRECTION_RESET_PASSWORD_FAILED, resurrection_account_mail_requester(), $by, '']);
}

/** Whether $password is the staff account's own password. */
function resurrection_game_reset_password_ok(int $by, #[\SensitiveParameter] mixed $password): bool {
    require_once __DIR__ . '/../src/Security/Passwords.php';
    $rows = db_query('SELECT password FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$by]);
    return $rows !== [] && \Resurrection\Security\Passwords::verify($password, $rows[0]['password']);
}

/**
 * The seasons stored, newest first.
 *
 * @return list<array{season: int, started: string, ended: string, kind: string, keepclans: bool, players: int, summary: array{kills: list<array{name: string, dragonkills: int, level: int}>, levels: list<array{name: string, dragonkills: int, level: int}>, clan: array{name: string, short: string, members: int}|null}}>
 */
function resurrection_seasons_list(int $limit = 50): array {
    $rows = db_query('SELECT season,started,ended,kind,keepclans,players,summary FROM ' . db_prefix('seasons') . ' ORDER BY season DESC LIMIT ?', true, [max(1, $limit)]);
    return array_map(static fn (array $row): array => ['season' => (int)$row['season'], 'started' => (string)$row['started'], 'ended' => (string)$row['ended'],
        'kind' => (string)$row['kind'], 'keepclans' => (int)$row['keepclans'] === 1, 'players' => (int)$row['players'],
        'summary' => resurrection_season_summary_read((string)$row['summary'])], $rows);
}
