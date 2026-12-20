<?php
// The Villages module (Maintenance task 118, issue #173; modules/villages.php): the bundled module `villages`, which a
// fresh install installs, switched off, with the other bundled modules. A game from before has no row for it, and the
// upgrade command only upgrades modules that are installed, so this step installs it the way a fresh install does
// (lib/installer/bundled_modules.php: its rows are written afresh, its tables made, its hooks added, its settings stored
// at their defaults), so an upgraded game and a fresh one hold the same rows. The module is installed only where it has
// no row: a row already there is a host's own choice and is kept as it is.
//
// The module replaces the old Cities module. Where `cities` (and its helper `cityprefs`) is installed, the step carries
// over the settings and preferences that mean the same (modules/villages/import.php), switches `cities` off and switches
// `villages` on only when `cities` was on; a game that never had Cities gets the module switched off, to be turned on in
// the module manager. A run that stopped partway takes the module's rows away again before it stops, so the next run
// starts clean, and a rerun changes nothing. The old module's rows are never deleted.
return [
    'description' => 'Install the bundled Villages module (villages), carrying over what the old Cities module held',
    'apply' => static function (): void {
        $module = 'villages';
        if (db_query('SELECT modulename FROM ' . db_identifier(db_prefix('modules')) . ' WHERE modulename=?', true, [$module]) !== []) {
            return;
        }
        try {
            resurrection_install_bundled_module($module);
            require_once 'modules/villages/import.php';
            $imported = villages_import_cities();
            if ($imported['wasactive']) {
                db_query('UPDATE ' . db_identifier(db_prefix('modules')) . ' SET active=1 WHERE modulename=?', true, [$module]);
            }
            resurrection_invalidate_module_runtime($module);
            resurrection_invalidate_module_runtime('cities');
            invalidatedatacache('inject-' . $module);
            invalidatedatacache('modulesettings-' . $module);
            massinvalidate('moduleprepare');
        } catch (Throwable $error) {
            foreach (RESURRECTION_INSTALL_MODULE_TABLES as $table) {
                db_query('DELETE FROM ' . db_identifier(db_prefix($table)) . ' WHERE modulename=?', true, [$module]);
            }
            throw $error;
        }
    },
];
