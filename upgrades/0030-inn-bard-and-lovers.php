<?php
// Seth the Bard's songs and the lovers move into the inn (Maintenance task 168, issue #281). They were the bundled modules
// `sethsong` and `lovers`; the inn's pages now are inn.php?op=bard, op=flirt and op=chat (lib/inn_bard.php,
// lib/inn_lovers.php), so the game no longer has either module.
//
// What the modules kept moves to where the inn keeps it, so the game plays the same afterwards:
//   - the bard's nine settings become game settings (module setting => game setting): visits => bardvisits,
//     hpgain => bardhpgain, bhploss => bardburphploss, shploss => bardstringhploss, mingold => bardmingold,
//     maxgold => bardmaxgold, goldloss => bardgoldloss, mingems => bardmingems and maxgems => bardmaxgems. A value the
//     module held that is a whole number from 0 up is carried over; anything else, and a module that was never
//     installed, gives the default the fresh install stores. A game setting already stored is kept.
//   - the day's count of songs (the sethsong preference `been`) becomes the new accounts.seenbard column, and the day's
//     visit to a lover (the lovers preference `seenlover`) the new accounts.seenlover column, for every player who had one.
//     Both are columns the game had before 1.1.2, whose modules' installs moved their values into preferences; the new day
//     clears them as it cleared the preferences.
//
// Then both modules are uninstalled the way the module manager's uninstall leaves a module: their rows in the module,
// hook, event hook, setting, preference and object preference tables are deleted, and the module caches forgotten. Their
// files are no longer there to run an uninstall step of their own, and neither had anything to undo (both returned at
// once). A fresh install has neither module and stores the nine settings and the two columns, so an upgraded game and a
// fresh one end up the same.
//
// Each change checks first, so a run that stopped partway finishes on the next run and a rerun changes nothing: the
// columns are added only when missing, a setting only when it has no row, the preferences are copied only while a module
// row still holds them and only over a column that still holds 0, and the module rows are deleted last. The list of
// settings is written out here instead of read from shared code.
return [
    'description' => 'Move Seth the Bard\'s songs and the lovers into the inn: nine game settings, the accounts.seenbard and accounts.seenlover columns, and uninstall the sethsong and lovers modules',
    'apply' => static function (): void {
        $accounts = db_identifier(db_prefix('accounts'));
        $columns = array_column(db_query('SHOW COLUMNS FROM ' . $accounts, true), 'Field');
        if (!in_array('seenbard', $columns, true)) {
            db_query('ALTER TABLE ' . $accounts . " ADD COLUMN `seenbard` int unsigned NOT NULL DEFAULT '0'");
        }
        if (!in_array('seenlover', $columns, true)) {
            db_query('ALTER TABLE ' . $accounts . " ADD COLUMN `seenlover` tinyint unsigned NOT NULL DEFAULT '0'");
        }

        $moduleSettings = db_identifier(db_prefix('module_settings'));
        $settings = db_identifier(db_prefix('settings'));
        $held = [];
        foreach (db_query('SELECT setting, value FROM ' . $moduleSettings . ' WHERE modulename=?', true, ['sethsong']) as $row) {
            $held[(string)$row['setting']] = (string)$row['value'];
        }
        $map = ['visits' => ['bardvisits', 1], 'hpgain' => ['bardhpgain', 20], 'bhploss' => ['bardburphploss', 10],
            'shploss' => ['bardstringhploss', 20], 'mingold' => ['bardmingold', 10], 'maxgold' => ['bardmaxgold', 50],
            'goldloss' => ['bardgoldloss', 5], 'mingems' => ['bardmingems', 1], 'maxgems' => ['bardmaxgems', 1]];
        foreach ($map as $module => [$setting, $default]) {
            if (db_query('SELECT setting FROM ' . $settings . ' WHERE setting=?', true, [$setting]) !== []) {
                continue;
            }
            $value = $default;
            if (isset($held[$module]) && preg_match('/\A[0-9]{1,9}\z/', $held[$module]) === 1) {
                $value = (int)$held[$module];
            }
            db_query('INSERT INTO ' . $settings . ' (setting, value) VALUES (?, ?)', true, [$setting, (string)$value]);
        }

        $prefs = db_identifier(db_prefix('module_userprefs'));
        db_query('UPDATE ' . $accounts . ' a JOIN ' . $prefs . " p ON p.userid=a.acctid AND p.modulename='sethsong' AND p.setting='been' " .
            "SET a.seenbard=CAST(p.value AS UNSIGNED) WHERE a.seenbard=0 AND p.value REGEXP '^[0-9]{1,9}\$'");
        db_query('UPDATE ' . $accounts . ' a JOIN ' . $prefs . " p ON p.userid=a.acctid AND p.modulename='lovers' AND p.setting='seenlover' " .
            "SET a.seenlover=IF(CAST(p.value AS UNSIGNED)>0, 1, 0) WHERE a.seenlover=0 AND p.value REGEXP '^[0-9]{1,9}\$'");

        foreach (['sethsong', 'lovers'] as $module) {
            foreach (['module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs', 'modules'] as $table) {
                db_query('DELETE FROM ' . db_identifier(db_prefix($table)) . ' WHERE modulename=?', true, [$module]);
            }
            resurrection_invalidate_module_runtime($module);
            invalidatedatacache('inject-' . $module);
            invalidatedatacache('modulesettings-' . $module);
        }
        massinvalidate('moduleprepare');
        clearsettings();
        invalidatedatacache('game-settings');
    },
];
