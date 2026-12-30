<?php
// The staff pages' new folder (Maintenance task 164, issue #102; src/Http/PageAddress.php). The 23 staff pages moved from
// the game's top folder into staff/, so an address stored in the database before the update, such as staff/user.php's old
// user.php?op=edit, is not a page any more. Two things hold such addresses: the page a player comes back to on the next
// sign-in (accounts.restorepage), and the copy of the last page the game kept for a player (accounts_output.output),
// which the game shows again when a link is not allowed.
//
// A staff account's list of allowed links (accounts.allowednavs) is left as it is. It is stored under the page keys, the
// bare file names such as user.php?op=edit, and the move did not change a key: the game still looks a link up by its
// key, so every entry in the list works as it did. A list that cannot be used any more mends itself, because the kept
// last page is emptied here and the game answers an account with no kept page by starting its allowed links afresh.
//
// The step empties restorepage where it names one of the moved pages (any account) and the kept copy of every account's
// last page (it is made again by the next page the account opens). Nobody is signed out and no other column, row or
// table changes. The step changes only what the old addresses could be in, so a run that stopped partway finishes on
// the next run and running it again changes nothing. The fresh install stores nothing of this, so a fresh install and
// an upgraded database end up the same. The list of moved pages is written out here instead of read from shared code.
return [
    'description' => 'Forget the stored addresses of the staff pages that moved into staff/: saved return page and kept last page',
    'apply' => static function (): void {
        $moved = ['armoreditor', 'badword', 'bios', 'companions', 'configuration', 'creatures', 'donators', 'gamelog',
            'gamereset', 'masters', 'moderate', 'modules', 'mounts', 'referers', 'stats', 'superuser', 'taunt', 'titleedit',
            'translatortool', 'untranslated', 'user', 'viewpetition', 'weaponeditor'];
        $accounts = db_identifier(db_prefix('accounts'));
        $rows = db_query("SELECT acctid, restorepage FROM $accounts WHERE restorepage IS NOT NULL AND restorepage<>''", true);
        foreach ($rows as $row) {
            if (preg_match('/\A(?:\.\/)?(' . implode('|', $moved) . ')\.php(?:\z|[?#])/', (string)$row['restorepage']) === 1) {
                db_query("UPDATE $accounts SET restorepage='' WHERE acctid=?", true, [(int)$row['acctid']]);
            }
        }
        db_query('UPDATE ' . db_identifier(db_prefix('accounts_output')) . " SET output='' WHERE output<>''", true);
    },
];
