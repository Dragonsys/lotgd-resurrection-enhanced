<?php
// The update check (Maintenance task 7; lib/update_check.php). The fresh install stores the setting update_check, on
// ('1': Jim's decision of 2026-12-01, the check is on by default and a host can turn it off in Game Settings). A database
// installed before it has no row, which the game reads as on. This step adds the row when it is missing, so an upgraded
// database holds exactly what a fresh install does; an existing row, including one an administrator already turned off,
// is left alone, and a rerun changes nothing. The check's own record, update_check_last, is written only by a check, by
// neither the install nor this step. Its value is written out here, never read from shared code. No other row or table
// is changed.
return [
    'description' => 'Add the update check setting (update_check), on by default',
    'apply' => static function (): void {
        if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, ['update_check']) === []) {
            db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, ['update_check', '1']);
        }
    },
];
