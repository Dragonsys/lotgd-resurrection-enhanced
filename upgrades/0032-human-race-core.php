<?php
// Human becomes part of the game (Maintenance task 174, issue #281). It was the bundled module `racehuman`; the game now
// provides the race itself (lib/race_human.php), so it can be neither switched off nor uninstalled, and the game no longer
// has the module. The Elf, Dwarf and Troll stay modules.
//
// What the module kept moves to where the game keeps it, so the game plays the same afterwards:
//   - its two settings become game settings (module setting => game setting): bonus => humanforestbonus (the extra forest
//     fights at each new day) and minedeathchance => humanminedeathchance (the chance of dying in the gold mine). A value the
//     module held is carried over when it is a whole number (of at most nine digits for the bonus, from 0 to 100 for the
//     chance); anything else, and a module that was never installed, gives the default the fresh install stores (2 and 90).
//     A game setting already stored is kept.
//   - the human village, Romar, and its stables, Bertold's Bestiary, are the Villages module's now. Its setting
//     `villagename` (the name for the human village) is stored for the module when the game has it, from the name the
//     racehuman module held when that name passes the village name rules, and the village's row in the Villages module's
//     village list, which was the race module's (module `racehuman`), is the Villages module's own (module `villages`), with
//     the players, mounts, texts and blocks that go with it. A game with no Villages module installed has neither.
//
// Then the module is uninstalled the way the module manager's uninstall leaves a module: its rows in the module, hook, event
// hook, setting, preference and object preference tables are deleted, and the module caches forgotten. Its file is no longer
// there to run an uninstall step of its own, and the one it had moved a player of the race out of its village and asked them
// to choose a race again, which the game does not do for a race that is always on offer. The race stays in each account
// (accounts.race is not touched), and so do the locations and the mounts. A fresh install has no such module, stores the two
// settings and keeps the human village in the Villages module, so an upgraded game and a fresh one end up the same.
//
// Each change checks first, so a run that stopped partway finishes on the next run and a rerun changes nothing: a game
// setting is added only when it has no row, the Villages module's setting is written only while the race module still holds
// its own, the village's row changes only while the race module still owns it and the Villages module owns no human village
// already, and the module rows are deleted last.
return [
    'description' => 'Make Human part of the game: the humanforestbonus and humanminedeathchance settings, the human village for the Villages module, and uninstall the racehuman module',
    'apply' => static function (): void {
        $settings = db_identifier(db_prefix('settings'));
        $moduleSettings = db_identifier(db_prefix('module_settings'));
        $held = [];
        foreach (db_query('SELECT setting, value FROM ' . $moduleSettings . ' WHERE modulename=?', true, ['racehuman']) as $row) {
            $held[(string)$row['setting']] = (string)$row['value'];
        }

        $carry = [
            'humanforestbonus' => [$held['bonus'] ?? null, 2, '/\A[0-9]{1,9}\z/', 0, 999999999],
            'humanminedeathchance' => [$held['minedeathchance'] ?? null, 90, '/\A[0-9]{1,3}\z/', 0, 100],
        ];
        foreach ($carry as $setting => [$value, $default, $shape, $low, $high]) {
            if (db_query('SELECT setting FROM ' . $settings . ' WHERE setting=?', true, [$setting]) !== []) {
                continue;
            }
            $stored = $default;
            if ($value !== null && preg_match($shape, $value) === 1 && (int)$value >= $low && (int)$value <= $high) {
                $stored = (int)$value;
            }
            db_query('INSERT INTO ' . $settings . ' (setting, value) VALUES (?, ?)', true, [$setting, (string)$stored]);
        }

        // The Villages module's name for the human village, while the race module still holds its own.
        $villages = db_query('SELECT modulename FROM ' . db_identifier(db_prefix('modules')) . ' WHERE modulename=?', true, ['villages']) !== [];
        if ($villages && isset($held['villagename'])) {
            $name = $held['villagename'];
            $main = mb_strtolower((string)(db_query('SELECT value FROM ' . $settings . ' WHERE setting=?', true, ['villagename'])[0]['value'] ?? 'Degolburg'));
            $inn = mb_strtolower((string)(db_query('SELECT value FROM ' . $settings . ' WHERE setting=?', true, ['innname'])[0]['value'] ?? 'The Boar\'s Head Inn'));
            $valid = $name !== '' && mb_strlen($name) <= 25 && $name === trim($name) && !str_contains($name, '`')
                && preg_match('/[\x00-\x1f\x7f<>%]/', $name) !== 1 && mb_strtolower($name) !== $main && mb_strtolower($name) !== $inn
                && preg_match('//u', $name) === 1;
            $keep = $valid ? $name : 'Romar';
            db_query('INSERT INTO ' . $moduleSettings . ' (modulename, setting, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value=VALUES(value)', true, ['villages', 'villagename', $keep]);
        }

        // The village's row in the Villages module's list: the race module's is the module's own now.
        $list = db_prefix('villages_list');
        if (db_table_exists($list)) {
            $has = db_query('SELECT villageid FROM ' . db_identifier($list) . ' WHERE module=?', true, ['villages']) !== [];
            if (!$has) {
                db_query('UPDATE ' . db_identifier($list) . ' SET module=? WHERE module=?', true, ['villages', 'racehuman']);
            }
        }

        $module = 'racehuman';
        foreach (['module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs', 'modules'] as $table) {
            db_query('DELETE FROM ' . db_identifier(db_prefix($table)) . ' WHERE modulename=?', true, [$module]);
        }
        foreach ([$module, 'villages'] as $name) {
            resurrection_invalidate_module_runtime($name);
            invalidatedatacache('inject-' . $name);
            invalidatedatacache('modulesettings-' . $name);
        }
        massinvalidate('moduleprepare');
        clearsettings();
        invalidatedatacache('game-settings');
    },
];
