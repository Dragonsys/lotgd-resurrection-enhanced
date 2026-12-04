<?php
// The sender name for game mail (Maintenance task 19; lib/systemmail.php reads it for every mail). The fresh
// install stores the setting mailfromname as the game's name, "Legend of the Green Dragon", which every mail the game
// sends then carries beside its From address. A database installed before it has no row, which the game reads as that
// same name. This step adds the row when it is missing, so an upgraded database holds exactly what a fresh install does;
// an existing row, including a blank one (the bare address, as 1.1.2 sent it), is left alone, and a rerun changes
// nothing. Its value is written out here, never read from shared code. No other row or table is changed.
return [
    'description' => 'Add the sender name for game mail (mailfromname), Legend of the Green Dragon by default',
    'apply' => static function (): void {
        if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, ['mailfromname']) === []) {
            db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, ['mailfromname', 'Legend of the Green Dragon']);
        }
    },
];
