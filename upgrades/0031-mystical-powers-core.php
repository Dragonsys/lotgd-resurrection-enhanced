<?php
// Mystical Powers becomes part of the game (Maintenance task 171, issue #281). It was the bundled module
// `specialtymysticpower`; the game now provides it itself (lib/specialty_mystic.php), so it can be neither switched off nor
// uninstalled, and the game no longer has the module.
//
// What the module kept moves to where the game keeps it, so the game plays the same afterwards:
//   - the two numbers each player had in it (the module preferences `skill` and `uses`, the skill points in Mystical Powers
//     and the uses left) become the new accounts.mysticskill and accounts.mysticuses columns, for every player who had them.
//     A stored value that is a whole number from 0 up to 999999999 is carried over, which is every value the new day
//     accepted; anything else is left, and the column keeps 0. A Dragon kill and a game reset set both columns back to 0 as
//     they set every other column back, as they cleared the preferences. Which specialty a player has is unchanged: it
//     was always the code MP in accounts.specialty.
//
// Then the module is uninstalled the way the module manager's uninstall leaves a module: its rows in the module, hook,
// event hook, setting, preference and object preference tables are deleted, and the module caches forgotten. Its file is
// no longer there to run an uninstall step of its own, and the one it had cleared the specialty of its players, which the
// game does not do any more. A module that was switched off leaves the game with the specialty on, as it is in every game
// now. A fresh install has no such module and has the two columns, so an upgraded game and a fresh one end up the same.
//
// Each change checks first, so a run that stopped partway finishes on the next run and a rerun changes nothing: the
// columns are added only when missing, the preferences are copied only while a module row still holds them and only over a
// column that still holds 0, and the module rows are deleted last.
return [
    'description' => 'Make Mystical Powers part of the game: the accounts.mysticskill and accounts.mysticuses columns, and uninstall the specialtymysticpower module',
    'apply' => static function (): void {
        $accounts = db_identifier(db_prefix('accounts'));
        $columns = array_column(db_query('SHOW COLUMNS FROM ' . $accounts, true), 'Field');
        foreach (['mysticskill', 'mysticuses'] as $column) {
            if (!in_array($column, $columns, true)) {
                db_query('ALTER TABLE ' . $accounts . ' ADD COLUMN ' . db_identifier($column) . " int unsigned NOT NULL DEFAULT '0'");
            }
        }

        $prefs = db_identifier(db_prefix('module_userprefs'));
        foreach (['skill' => 'mysticskill', 'uses' => 'mysticuses'] as $setting => $column) {
            db_query('UPDATE ' . $accounts . ' a JOIN ' . $prefs . " p ON p.userid=a.acctid AND p.modulename='specialtymysticpower' AND p.setting='" . $setting . "' " .
                'SET a.' . db_identifier($column) . '=CAST(p.value AS UNSIGNED) WHERE a.' . db_identifier($column) . "=0 AND p.value REGEXP '^[0-9]{1,9}\$'");
        }

        $module = 'specialtymysticpower';
        foreach (['module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs', 'modules'] as $table) {
            db_query('DELETE FROM ' . db_identifier(db_prefix($table)) . ' WHERE modulename=?', true, [$module]);
        }
        resurrection_invalidate_module_runtime($module);
        invalidatedatacache('inject-' . $module);
        invalidatedatacache('modulesettings-' . $module);
        massinvalidate('moduleprepare');
        clearsettings();
        invalidatedatacache('game-settings');
    },
];
