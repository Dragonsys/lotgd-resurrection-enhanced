<?php
// The compatible list's download (Maintenance task 57, issue #20; lib/compatible_list_update.php). A host may turn on
// a daily download of the tested module list from Dragonsys/lotgd-modules; the versions it adds to the bundled list are
// kept in the compatible_list table, as one row, since a settings row holds at most 255 characters. The fresh install
// makes the table, empty, and stores the setting modlist_update off ('0'); this step makes each where it is missing, so
// an upgraded database holds what a fresh install does. Each is checked first, so a run stopped partway finishes on the
// next run, and a rerun changes nothing; a setting a host already stored is left alone. Its definitions are written out
// here, never read from shared code.
return [
    'description' => 'Add the compatible module list\'s download: its table (compatible_list), empty, and its setting (modlist_update), off by default',
    'apply' => static function (): void {
        if (db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix('compatible_list')]) === []) {
            db_query('CREATE TABLE ' . db_identifier(db_prefix('compatible_list')) . " (\n"
                . "`name` varchar(20) NOT NULL DEFAULT '',\n"
                . "`value` mediumtext NOT NULL DEFAULT (''),\n"
                . "PRIMARY KEY (`name`)\n"
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }
        if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, ['modlist_update']) === []) {
            db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, ['modlist_update', '0']);
        }
    },
];
