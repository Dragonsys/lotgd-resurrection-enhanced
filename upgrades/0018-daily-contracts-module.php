<?php
// The Daily Contracts module (Maintenance task 115, issue #39; modules/contracts.php): the bundled module `contracts`,
// which a fresh install installs with the other bundled modules and activates with the recommended ones. A game from
// before has no row for it, and the upgrade command only upgrades modules that are installed, so this step installs it
// the way a fresh install does (lib/installer/bundled_modules.php: its rows are written afresh, its hooks added, its
// settings stored at their defaults) and activates it, so an upgraded game and a fresh one hold the same rows. The
// module is installed only where it has no row: a row already there is a host's own choice and is kept as it is. A
// run that stopped partway takes the module's rows away again before it stops, so the next run starts clean, and a
// rerun changes nothing. No other row or table changes; staff can deactivate the module in the module manager.
return [
    'description' => 'Install and activate the bundled Daily Contracts module (contracts)',
    'apply' => static function (): void {
        $module = 'contracts';
        if (db_query('SELECT modulename FROM ' . db_identifier(db_prefix('modules')) . ' WHERE modulename=?', true, [$module]) !== []) {
            return;
        }
        try {
            resurrection_install_bundled_module($module);
            db_query('UPDATE ' . db_identifier(db_prefix('modules')) . ' SET active=1 WHERE modulename=?', true, [$module]);
            resurrection_invalidate_module_runtime($module);
            invalidatedatacache('inject-' . $module);
            massinvalidate('moduleprepare');
        } catch (Throwable $error) {
            foreach (RESURRECTION_INSTALL_MODULE_TABLES as $table) {
                db_query('DELETE FROM ' . db_identifier(db_prefix($table)) . ' WHERE modulename=?', true, [$module]);
            }
            throw $error;
        }
    },
];
