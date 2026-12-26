<?php
// The Game List (Maintenance task 137, issue #163; lib/game_list.php). Five settings keep the administrator's choices
// for listing the game on the shared directory of games: game_list_enabled (0: the game is not listed until an
// administrator turns it on), game_list_players (1: the listing carries the number of players), game_list_active (1: it
// carries the number of active players), game_list_address (the list's address, https://games.dragonsys.org) and
// game_list_changed (0: when the listing's details last changed, a Unix time that the admin page sets).
//
// The description lives in the game_texts table once an administrator writes one, so no row is made for it, and the last
// request to the list is kept in game_list_result once there has been one, so none is made for that either. The fresh
// install stores the five rows, and this step adds the ones that are missing. Each row is added only when missing, so a
// run that stopped partway finishes on the next run, a value an administrator already stored is kept, and running it
// again changes nothing. No other row or table changes, and with these values the game is not listed. The definitions
// are written out here instead of read from shared code.
return [
    'description' => 'Add the Game List settings: the game is not listed until an administrator turns it on',
    'apply' => static function (): void {
        $rows = [
            'game_list_enabled' => '0',
            'game_list_players' => '1',
            'game_list_active' => '1',
            'game_list_address' => 'https://games.dragonsys.org',
            'game_list_changed' => '0',
        ];
        foreach ($rows as $setting => $value) {
            if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, [$setting]) === []) {
                db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, [$setting, $value]);
            }
        }
    },
];
