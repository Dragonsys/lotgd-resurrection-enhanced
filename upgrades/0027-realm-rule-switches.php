<?php
// Two realm rules for administrators (Maintenance task 156, issue #42). nointerest is a switch: while it is on, the bank
// neither pays interest on savings nor charges it on debt, at a new day or in Ramius's resurrection
// (lib/newday_daily_outcomes.php, lib/ramius_outcomes.php). resurrectionfavor is the favor Ramius takes for a
// resurrection (lib/settings.php). A realm that never touches them plays as before: interest on, and 100 favor.
//
// The fresh install stores both rows, and this step adds each one when it is missing. A value already stored is kept, so a run
// that stopped partway finishes on the next run and running it again changes nothing. No other row or table changes. The
// definitions are written out here instead of read from shared code.
return [
    'description' => 'Add the realm rule settings: nointerest (the bank pays and charges interest unless it is turned off) and resurrectionfavor (the favor Ramius takes for a resurrection, 100 by default)',
    'apply' => static function (): void {
        $rows = ['nointerest' => '0', 'resurrectionfavor' => '100'];
        foreach ($rows as $setting => $value) {
            if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, [$setting]) === []) {
                db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, [$setting, $value]);
            }
        }
    },
];
