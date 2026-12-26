<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/account_mail.php';
require_once __DIR__ . '/../src/Security/CommentSnapshot.php';

/** A delete_character hook set dodel=false: the deletion's transaction is rolled back, so nothing changes. */
final class ResurrectionCharacterDeletionVetoed extends DomainException {}

/**
 * The fixed placeholder that takes a deleted character's name or login where a record other players or staff rely on
 * keeps it (Maintenance task 5, J6): a deleted comment's snapshot, and the login or name a staff member's content keeps.
 */
const RESURRECTION_DELETED_CHARACTER = 'Deleted character';

/**
 * The staff authorship columns that hold a login or a display name rather than an account ID: [table, its primary key,
 * the column, login or name, the flag every page that writes the column requires]. Only an account holding that flag
 * can have written the column, and only such an account's deletion touches it: the shipped creatures and taunts carry
 * their 1.1.2 authors' names in the same columns, which a player signing up with one of those names must not erase.
 */
const RESURRECTION_DELETED_AUTHORSHIP = [
    ['creatures', 'creatureid', 'createdby', 'login', SU_EDIT_CREATURES],
    ['taunts', 'tauntid', 'editor', 'login', SU_EDIT_CREATURES],
    ['translations', 'tid', 'author', 'login', SU_IS_TRANSLATOR],
    ['modules', 'modulename', 'installedby', 'name', SU_MANAGE_MODULES],
];

/**
 * The primary keys of the rows a plain (consistent, non-locking) read finds, so that the change after it locks only
 * those rows by their key: these columns have no index, and an UPDATE or DELETE that searched them would lock every row
 * it scanned (the whole debug log, for one) until the deletion commits.
 * @param list<int|string> $parameters
 * @return list<int|string>
 */
function resurrection_char_cleanup_keys(string $table, string $key, string $where, array $parameters): array {
    return array_map(static fn (array $row) => $row[$key],
        db_query('SELECT ' . db_identifier($key) . ' FROM ' . db_prefix($table) . ' WHERE ' . $where, true, $parameters));
}

/**
 * Run "$statement WHERE key IN (...) AND $where" for the keys, at most 500 at a time; $where repeats the condition, so
 * a row changed since the read is left alone.
 * @param list<int|string> $keys
 * @param list<int|string> $set the statement's own parameters
 * @param list<int|string> $parameters the condition's
 */
function resurrection_char_cleanup_by_key(string $statement, string $key, array $keys, array $set, string $where, array $parameters): void {
    foreach (array_chunk($keys, 500) as $chunk) {
        db_query($statement . ' WHERE ' . db_identifier($key) . ' IN (' . implode(',', array_fill(0, count($chunk), '?')) . ') AND ' . $where, true,
            [...$set, ...$chunk, ...$parameters]);
    }
}

/**
 * Maintenance task 5 (Jim's decision J6, the gap list's C5): the rows about a deleted account that 1.1.2's cleanup left
 * behind, removed or anonymized in the deletion's transaction, so they commit or roll back with the account row. One
 * rule: what exists only about the player is deleted; what other players or staff rely on is kept, with the account's
 * ID set to 0 and its name or login replaced by RESURRECTION_DELETED_CHARACTER; bans are kept whole (a ban outliving the
 * account is the point); the game log keeps the expiry record that names the logins it removed (it expires in a month).
 * The treatment of every table is listed in docs/MAINT5-20261201.md.
 * @param array{login: string, name: string, superuser: int} $account
 * @return list<string> the data cache entries to invalidate
 */
function resurrection_char_cleanup_records(int $id, array $account, int $now): array {
    $stale = [];
    // The debug log: the player's own lines are deleted. A line that names another account as well (a transfer to it,
    // an administrator's edit of it, a clan officer's action on it) is that account's record too: it is kept, with the
    // deleted side set to 0.
    db_query('DELETE FROM ' . db_prefix('debuglog') . ' WHERE actor=? AND target IN (0,?)', true, [$id, $id]);
    db_query('UPDATE ' . db_prefix('debuglog') . ' SET actor=0 WHERE actor=?', true, [$id]);
    resurrection_char_cleanup_by_key('UPDATE ' . db_prefix('debuglog') . ' SET target=0', 'id',
        resurrection_char_cleanup_keys('debuglog', 'id', 'target=?', [$id]), [], 'target=?', [$id]);

    // The account mail log: the account's rows are deleted, except those still inside the window of a limit that counts
    // by the connecting address, the mail address or the whole game (a day at most; the sign-up limit among them). Those
    // lose the account's ID and still count until they leave the window, and daily maintenance deletes them with every
    // other row at 30 days: otherwise deleting a character would hand its address a fresh sign-up allowance.
    $purposes = array_keys(RESURRECTION_ACCOUNT_MAIL_PURPOSE_LIMITS);
    $in = 'purpose IN (' . implode(',', array_fill(0, count($purposes), '?')) . ') AND acctid=?';
    $window = max(array_column(RESURRECTION_ACCOUNT_MAIL_LIMITS, 3));
    db_query('DELETE FROM ' . db_identifier(db_prefix('account_mail_log')) . ' WHERE ' . $in . ' AND date<=?', true,
        [...$purposes, $id, date('Y-m-d H:i:s', $now - $window)]);
    db_query('UPDATE ' . db_identifier(db_prefix('account_mail_log')) . ' SET acctid=0 WHERE ' . $in, true, [...$purposes, $id]);

    // Poll results: the player's votes.
    $votes = db_query('SELECT resultid,motditem FROM ' . db_prefix('pollresults') . ' WHERE account=?', true, [$id]);
    resurrection_char_cleanup_by_key('DELETE FROM ' . db_prefix('pollresults'), 'resultid', array_column($votes, 'resultid'), [], 'account=?', [$id]);
    foreach (array_unique(array_column($votes, 'motditem')) as $item) $stale[] = 'poll-' . $item;

    // Petitions: the player's own, each with its staff discussion, as the 7-day cleanup removes a closed one. A
    // petition a deleted staff member closed is kept, with its closer set to 0.
    foreach (resurrection_char_cleanup_keys('petitions', 'petitionid', 'author=?', [$id]) as $petition) {
        db_query('DELETE FROM ' . db_prefix('commentary') . ' WHERE section=?', true, ['pet-' . $petition]);
        db_query('DELETE FROM ' . db_prefix('petitions') . ' WHERE petitionid=? AND author=?', true, [$petition, $id]);
        $stale[] = 'comments-pet-' . $petition;
        $stale[] = 'petition_counts';
    }
    resurrection_char_cleanup_by_key('UPDATE ' . db_prefix('petitions') . ' SET closeuserid=0', 'petitionid',
        resurrection_char_cleanup_keys('petitions', 'petitionid', 'closeuserid=?', [$id]), [], 'closeuserid=?', [$id]);

    // Deleted comments kept for the moderation history: the comment stays, restorable, with its author's name and login
    // replaced. The snapshot is serialized, so the read finds candidates by the author's ID as serialize() writes it
    // (a string from the database, or an integer), and each is decoded and checked before it is changed. A snapshot
    // that fails its schema is left as it is: it cannot be shown or restored either. The deleted moderator's own
    // entries are kept, with the moderator set to 0.
    $candidates = db_query('SELECT modid,comment FROM ' . db_prefix('moderatedcomments') . ' WHERE comment LIKE ? OR comment LIKE ?', true,
        ['%s:6:"author";s:' . strlen((string)$id) . ':"' . $id . '";%', '%s:6:"author";i:' . $id . ';%']);
    foreach ($candidates as $row) {
        try {
            $comment = \Resurrection\Security\CommentSnapshot::read($row['comment']);
            if ((string)$comment['author'] !== (string)$id) continue;
            db_query('UPDATE ' . db_prefix('moderatedcomments') . ' SET comment=? WHERE modid=? AND comment=?', true,
                [\Resurrection\Security\CommentSnapshot::withoutAuthor($row['comment'], RESURRECTION_DELETED_CHARACTER), $row['modid'], $row['comment']]);
        } catch (DomainException $error) {
            continue;
        }
    }
    resurrection_char_cleanup_by_key('UPDATE ' . db_prefix('moderatedcomments') . ' SET moderator=0', 'modid',
        resurrection_char_cleanup_keys('moderatedcomments', 'modid', 'moderator=?', [$id]), [], 'moderator=?', [$id]);

    // Authorship by account ID: a clan's message of the day and description (a blocked description keeps its marker),
    // and a MoTD item, which then shows 1.1.2's "Green Dragon Staff".
    foreach (['motdauthor', 'descauthor'] as $column) {
        resurrection_char_cleanup_by_key('UPDATE ' . db_prefix('clans') . ' SET ' . $column . '=0', 'clanid',
            resurrection_char_cleanup_keys('clans', 'clanid', $column . '=?', [$id]), [], $column . '=?', [$id]);
    }
    $items = resurrection_char_cleanup_keys('motd', 'motditem', 'motdauthor=?', [$id]);
    resurrection_char_cleanup_by_key('UPDATE ' . db_prefix('motd') . ' SET motdauthor=0', 'motditem', $items, [], 'motdauthor=?', [$id]);
    if ($items !== []) array_push($stale, 'motd', 'lastmotd', 'motddate');

    // Authorship by login or name (RESURRECTION_DELETED_AUTHORSHIP): only for an account that holds the column's flag.
    foreach (RESURRECTION_DELETED_AUTHORSHIP as [$table, $key, $column, $field, $flag]) {
        if (($account['superuser'] & $flag) === 0 || $account[$field] === '') continue;
        resurrection_char_cleanup_by_key('UPDATE ' . db_prefix($table) . ' SET ' . $column . '=?', $key,
            resurrection_char_cleanup_keys($table, $key, $column . '=?', [$account[$field]]), [RESURRECTION_DELETED_CHARACTER], $column . '=?', [$account[$field]]);
    }

    // Other players' mail that the player's request sent (a notice from the game, sender 0): kept for its reader, with
    // the request's account set to 0. The player's own mail, sent or received, is deleted above, as in 1.1.2.
    db_query('UPDATE ' . db_prefix('mail') . ' SET originator=0 WHERE originator=?', true, [$id]);

    // The game log is the staff's: every line is kept, with the account that wrote it set to 0. The expiry record that
    // names the logins removed is written after the deletions and expires in a month, as every game log line does.
    resurrection_char_cleanup_by_key('UPDATE ' . db_prefix('gamelog') . ' SET who=0', 'logid',
        resurrection_char_cleanup_keys('gamelog', 'logid', 'who=?', [$id]), [], 'who=?', [$id]);
    return array_values(array_unique($stale));
}

/**
 * prefs.php's Delete Character form is bound to the account it was shown to.
 * @param array<string, mixed> $user
 */
function resurrection_suicide_context(array $user): string {
    return hash('sha256', json_encode(['suicide', (string)$user['acctid'], (string)$user['login']], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * charcleanup's 1.1.2 clan succession for a deleted account. Only a deleted leader (exactly CLAN_LEADER, as in
 * 1.1.2) hands on the clan. $successor is the first remaining member above applicant, by rank (highest first),
 * then join date (earliest first), then account ID. 1.1.2 promotes that member unless their rank already is
 * CLAN_LEADER, and deletes the clan when nobody above applicant remains.
 * @param array{acctid: int, clanrank: int}|null $successor
 * @return array{0: 'promote', 1: int}|array{0: 'keep'}|array{0: 'disband'}|null null when the clan is not affected.
 */
function resurrection_char_cleanup_succession(int $clanid, int $clanrank, ?array $successor): ?array {
    if ($clanid === 0 || $clanrank !== CLAN_LEADER) return null;
    if ($successor === null) return ['disband'];
    return $successor['clanrank'] !== CLAN_LEADER ? ['promote', $successor['acctid']] : ['keep'];
}

/**
 * The clan a leaving leader hands on (the part of 1.1.2's cleanup that follows the module hook), inside the caller's
 * transaction, which has locked every member and the clan: the first remaining member above applicant becomes the leader, or
 * the clan is deleted when nobody is left. Ironman mode's new character (lib/ironman.php) does the same when its leader starts
 * over.
 */
function resurrection_char_cleanup_clan_hand_on(int $id, int $clanid, int $clanrank): void {
    $rows = db_query('SELECT name,acctid,clanrank FROM ' . db_prefix('accounts') .
        ' WHERE clanid=? AND clanrank>? AND acctid<>? ORDER BY clanrank DESC, clanjoindate, acctid LIMIT 1', true,
        [$clanid, CLAN_APPLICANT, $id]);
    $successor = $rows ? ['acctid' => (int)$rows[0]['acctid'], 'clanrank' => (int)$rows[0]['clanrank']] : null;
    $succession = resurrection_char_cleanup_succession($clanid, $clanrank, $successor);
    if ($succession !== null && $succession[0] === 'promote') {
        db_query('UPDATE ' . db_prefix('accounts') . ' SET clanrank=? WHERE acctid=?', true, [CLAN_LEADER, $succession[1]]);
    } elseif ($succession !== null && $succession[0] === 'disband') {
        db_query('DELETE FROM ' . db_prefix('clans') . ' WHERE clanid=?', true, [$clanid]);
        // 1.1.2 wrote clanjoindate='0000-00-00 00:00;00', which strict SQL refuses; NULL is the accepted "no clan".
        db_query('UPDATE ' . db_prefix('accounts') . ' SET clanid=0,clanrank=?,clanjoindate=NULL WHERE clanid=?', true,
            [CLAN_APPLICANT, $clanid]);
    }
}

/**
 * The 1.1.2 cleanup for one character, run inside the caller's deletion transaction so it commits or rolls
 * back with the account row: the delete_character hook (and whatever it writes), the account's saved output,
 * commentary, clan succession, module preferences, mail and news. Returns false when a hook vetoed; the caller
 * must then roll back, so a veto never leaves a half-cleaned account.
 */
function char_cleanup(int $id, int $type): bool
{
    $connection = $GLOBALS['dbinfo']['connection'];
    if (!$connection->inTransaction()) throw new LogicException('Character cleanup runs inside the deletion transaction.');
    $account = db_query('SELECT clanrank,clanid,login,name,superuser FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$id])[0] ?? null;
    $clanid = (int)($account['clanid'] ?? 0);
    $clanrank = (int)($account['clanrank'] ?? 0);
    $leader = resurrection_char_cleanup_succession($clanid, $clanrank, null) !== null;
    if ($leader) {
        // Lock every member, then the clan, as the accepted clan membership code does, so succession sees one clan.
        db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE clanid=? ORDER BY acctid FOR UPDATE', true, [$clanid]);
        db_query('SELECT clanid FROM ' . db_prefix('clans') . ' WHERE clanid=? FOR UPDATE', true, [$clanid]);
    }

    // Run any modules hooks who want to deal with character deletion, or stop it. A hook gets the account's ID, the way
    // it is deleted (CHAR_DELETE_*) and dodel. Since maintenance task 104 (issue #73) it also gets the account's login and
    // its name (with its colour codes), as stored, because a hook reads them to name the character in what it writes
    // (Dwellings mails the heir "%s has left this realm"). 1.1.2 passed neither, and this game's error handler makes an
    // undefined key a fatal error, which stops the whole deletion. The account row is still there while the hook runs.
    $return = modulehook("delete_character", array("acctid"=>$id, "deltype"=>$type, "dodel"=>true,
        "login"=>(string)($account['login'] ?? ''), "name"=>(string)($account['name'] ?? '')));
    if (!is_array($return) || !($return['dodel'] ?? false)) return false;

    // delete the output field from the accounts_output table introduced in 1.1.1
    db_query('DELETE FROM ' . db_prefix('accounts_output') . ' WHERE acctid=?', true, [$id]);
    // delete the comments the user posted, necessary to have the systemcomments with acctid 0 working
    db_query('DELETE FROM ' . db_prefix('commentary') . ' WHERE author=?', true, [$id]);

    if ($leader) resurrection_char_cleanup_clan_hand_on($id, $clanid, $clanrank);

    // Account mail tokens (Phase 6 task 13a): a deleted account's links stop working with it.
    db_query('DELETE FROM ' . db_prefix('account_tokens') . ' WHERE acctid=?', true, [$id]);
    // The dragon kill chronicle's rows (Maintenance task 97, issue #43): a deleted character's history goes with it. Its
    // run in progress is a module pref, deleted below.
    db_query('DELETE FROM ' . db_prefix('dragon_chronicle') . ' WHERE acctid=?', true, [$id]);
    // The Ironman runs the account ended (Maintenance task 151, issue #41) go with it too.
    db_query('DELETE FROM ' . db_prefix('ironman_runs') . ' WHERE acctid=?', true, [$id]);
    // Delete any module user prefs
    db_query('DELETE FROM ' . db_prefix('module_userprefs') . ' WHERE userid=?', true, [$id]);
    // Delete any mail to or from the user
    db_query('DELETE FROM ' . db_prefix('mail') . ' WHERE msgto=? OR msgfrom=?', true, [$id, (string)$id]);
    // Delete any news from the user
    db_query('DELETE FROM ' . db_prefix('news') . ' WHERE accountid=?', true, [$id]);
    // What 1.1.2 left behind (Maintenance task 5, J6). The data cache entries are dropped now: a rollback after this
    // costs only a rebuild.
    $stale = resurrection_char_cleanup_records($id, ['login' => (string)($account['login'] ?? ''), 'name' => (string)($account['name'] ?? ''),
        'superuser' => (int)($account['superuser'] ?? 0)], time());
    foreach ($stale as $name) invalidatedatacache($name);
    return true;
}

/**
 * Delete one account and everything char_cleanup removes, inside the caller's open transaction, which must
 * hold or take the account lock first. Returns the deleted row (login, name, level, dragon kills).
 * @return array<string, mixed>
 * @throws OutOfBoundsException when the account does not exist (already deleted).
 * @throws ResurrectionCharacterDeletionVetoed when a delete_character hook vetoed; the caller rolls back.
 */
function resurrection_char_delete(int $id, int $type): array {
    $rows = db_query('SELECT acctid,login,name,level,dragonkills FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$id]);
    if (count($rows) !== 1) throw new OutOfBoundsException('Account not found.');
    if (!char_cleanup($id, $type)) throw new ResurrectionCharacterDeletionVetoed('Character deletion vetoed.');
    db_query('DELETE FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$id]);
    return $rows[0];
}
