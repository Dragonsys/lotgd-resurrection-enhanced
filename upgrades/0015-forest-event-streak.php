<?php
// The forest event streak (Maintenance task 88, issue #36; lib/forest_event_streak.php). The chance of a forest event
// rises for a player on a long run of searches with no event, so each account now counts its searches since its last
// event: the accounts.forestdry column, 0 for every account. The two settings that shape the rise, foreststreakstart (10)
// and foreststreakstep (3), are stored by the fresh install, so this step adds them where they are missing. Each change
// is checked before it is made, so a run stopped partway finishes on the next run and a rerun changes nothing; a value an
// administrator already stored is kept, and no account row changes (each starts at 0, as a new account does). The
// definitions are written out here, never read from shared code.
return [
    'description' => 'Add the forest event streak: the accounts.forestdry column and the foreststreakstart and foreststreakstep settings',
    'apply' => static function (): void {
        $columns = array_column(db_query('SHOW COLUMNS FROM ' . db_identifier(db_prefix('accounts'))), 'Field');
        if (!in_array('forestdry', $columns, true)) {
            db_query('ALTER TABLE ' . db_identifier(db_prefix('accounts')) . " ADD COLUMN `forestdry` int unsigned NOT NULL DEFAULT '0'");
        }
        foreach (['foreststreakstart' => '10', 'foreststreakstep' => '3'] as $setting => $value) {
            if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, [$setting]) === []) {
                db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, [$setting, $value]);
            }
        }
    },
];
