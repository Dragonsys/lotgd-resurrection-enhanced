<?php
// Ironman mode (Maintenance task 151, issue #41; lib/ironman.php). A character can be an Ironman: its death holds it among
// the dead for a number of new days, or for good. Each account now keeps three values: ironman (1 once the character is an
// Ironman, never set back), ironmandead (1 while a death is holding it) and ironmandays (the new days it has spent dead),
// all 0 for every account, as a new account has them. The ironman_runs table keeps the runs that ended (a character that
// fell, or one whose player started over), for the Hall of Fame. Two settings choose the rule: ironmanmode (0, Off: the
// game is not in Ironman mode until an administrator turns it on, 1 lets each player choose it, 2 makes everyone an Ironman)
// and ironmanreturndays (1: dead until the next new day; 0 would be for good).
//
// The fresh install makes the columns and the table and stores both rows. Each change is checked before it is made, so a
// run stopped partway finishes on the next run, a value an administrator already stored is kept, and running it again
// changes nothing. No account row changes (each starts at 0, as a new account does), and with these values the game is not
// in Ironman mode. The definitions are written out here instead of read from shared code.
return [
    'description' => 'Add Ironman mode: three account columns, the ironman_runs table and the ironmanmode and ironmanreturndays settings, off until an administrator turns it on',
    'apply' => static function (): void {
        $accounts = db_identifier(db_prefix('accounts'));
        $columns = array_column(db_query('SHOW COLUMNS FROM ' . $accounts), 'Field');
        foreach (['ironman' => 'tinyint unsigned', 'ironmandead' => 'tinyint unsigned', 'ironmandays' => 'int unsigned'] as $column => $type) {
            if (!in_array($column, $columns, true)) {
                db_query('ALTER TABLE ' . $accounts . ' ADD COLUMN ' . db_identifier($column) . ' ' . $type . " NOT NULL DEFAULT '0'");
            }
        }
        if (db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix('ironman_runs')]) === []) {
            db_query('CREATE TABLE ' . db_identifier(db_prefix('ironman_runs')) . " (\n"
                . "`id` int(11) unsigned NOT NULL auto_increment,\n"
                . "`acctid` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`name` varchar(60) NOT NULL DEFAULT '',\n"
                . "`level` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`dragonkills` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`days` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`fell` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`how` varchar(10) NOT NULL DEFAULT '',\n"
                . "PRIMARY KEY (`id`),\n"
                . "KEY `account` (`acctid`),\n"
                . "KEY `ranked` (`dragonkills`,`level`,`days`)\n"
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }
        foreach (['ironmanmode' => '0', 'ironmanreturndays' => '1'] as $setting => $value) {
            if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, [$setting]) === []) {
                db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, [$setting, $value]);
            }
        }
    },
];
