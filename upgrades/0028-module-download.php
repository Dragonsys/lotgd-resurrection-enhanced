<?php
// The Modules page's download switch (Maintenance task 161, issue #21; lib/module_download.php). While module_download is
// on, the Modules page offers a Download button for each enhanced module the compatible list has a zip for, and an Update
// button for an installed one with a newer version. It is off (0) until an administrator turns it on, and a game with no
// row reads it as off.
//
// The fresh install stores the row, and this step adds it when it is missing. A value already stored is kept, so a run
// that stopped partway finishes on the next run and running it again changes nothing. No other row or table changes. The
// definitions are written out here instead of read from shared code.
return [
    'description' => 'Add the module download setting: module_download (the Modules page may fetch enhanced modules from GitHub when it is on; off by default)',
    'apply' => static function (): void {
        $rows = ['module_download' => '0'];
        foreach ($rows as $setting => $value) {
            if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, [$setting]) === []) {
                db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, [$setting, $value]);
            }
        }
    },
];
