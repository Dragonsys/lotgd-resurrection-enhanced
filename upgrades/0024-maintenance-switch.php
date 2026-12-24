<?php
// The maintenance switch (Maintenance task 148, issue #230; lib/maintenance_switch.php). One setting, maintenance_closed,
// says whether staff closed the game for maintenance: 0 (open) is how every game starts, and 1 shows every player but the
// staff who manage modules and the top administrators the "Down for Maintenance" page until staff open it again on Game,
// Maintenance mode. The staff's optional message for that page is kept in the game_texts table once they write one, so no
// row is made for it.
//
// The fresh install stores the row, and this step adds it when it is missing. A value already stored, open or closed, is
// kept, so a run that stopped partway finishes on the next run and running it again changes nothing. No other row or
// table changes, and with this value the game stays open. The definition is written out here instead of read from shared
// code.
return [
    'description' => 'Add the maintenance switch: the game stays open until staff close it for maintenance',
    'apply' => static function (): void {
        $rows = ['maintenance_closed' => '0'];
        foreach ($rows as $setting => $value) {
            if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, [$setting]) === []) {
                db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, [$setting, $value]);
            }
        }
    },
];
