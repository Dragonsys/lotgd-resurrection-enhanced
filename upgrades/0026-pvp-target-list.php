<?php
// The PvP target list (Maintenance task 155, issue #38; lib/pvplist.php). One setting, pvpminpurse, is the gold on hand
// below which the list leaves a player out unless the viewer asks to see them: 25 by default, 0 for nobody. A win pays on
// the gold the victim carries, so a purse that light is a fight for almost nothing.
//
// The fresh install stores the row, and this step adds it when it is missing. A value already stored is kept, so a run that
// stopped partway finishes on the next run and running it again changes nothing. No other row or table changes. The
// definition is written out here instead of read from shared code.
return [
    'description' => 'Add the PvP target list setting pvpminpurse: the gold below which the list leaves a player out unless asked to show them, 25 by default',
    'apply' => static function (): void {
        $rows = ['pvpminpurse' => '25'];
        foreach ($rows as $setting => $value) {
            if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, [$setting]) === []) {
                db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, [$setting, $value]);
            }
        }
    },
];
