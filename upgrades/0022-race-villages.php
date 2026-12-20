<?php
// The race villages in the Village Editor (maintenance task 122, issue #183; modules/villages/install.php): the bundled
// Villages module stores each of the four race villages (Human, Dwarf, Elf and Troll) as a row of its village list, keyed by
// its race module in a new `module` column, so staff can edit its texts, blocked places, roads and the rest like any other
// village. A fresh install makes the column, its unique index and the rows (the module's install does); a game from before
// has the module's table without them, so this step adds the column and the index where they are missing and makes the
// rows of the race modules that are installed, with what a village hides by default less the place its race module keeps
// open (the Human module's stables, the Dwarf module's mercenary camp). A game without the Villages module has nothing to
// change: its install makes all of this. A row that is already there keeps everything staff set. The step checks before it
// changes, so a run stopped partway finishes on the next run and a rerun changes nothing.
return [
    'description' => 'Store the four race villages in the Villages module\'s list, so the Village Editor offers them',
    'apply' => static function (): void {
        if (db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, ['villages']) === []) {
            return;
        }
        require_once 'modules/villages/install.php';
        villages_upgrade_tables();
        villages_ensure_races();
        invalidatedatacache('modulesettings-villages');
    },
];
