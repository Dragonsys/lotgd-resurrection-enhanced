<?php
// The dragon kill chronicle (Maintenance task 97, issue #43; lib/dragon_chronicle.php). Each Dragon kill leaves one row in
// its own table, dragon_chronicle: the character (acctid), the number of the kill (dk), its real time (killed, a UNIX
// time) and game day (gameday), the run's game days, forest fights, deaths, biggest hit and gold gained, and whether the
// run's counts are partial. The fresh install makes the table, empty; this step makes it where it is missing, so an
// upgraded database holds what a fresh install does. The chronicle starts empty: kills made before it are not
// reconstructed, and a character in the middle of a run starts counting with its next fight. The table is checked for
// first, so a run stopped partway finishes on the next run and a rerun changes nothing; no existing row or table
// changes. Its definition is written out here, never read from shared code.
return [
    'description' => 'Add the dragon kill chronicle: its table (dragon_chronicle), empty, with a row for each Dragon kill from now on',
    'apply' => static function (): void {
        if (db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix('dragon_chronicle')]) === []) {
            db_query('CREATE TABLE ' . db_identifier(db_prefix('dragon_chronicle')) . " (\n"
                . "`id` int(11) unsigned NOT NULL auto_increment,\n"
                . "`acctid` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`dk` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`killed` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`gameday` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`days` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`fights` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`deaths` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`hit` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`gold` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`partial` tinyint(4) unsigned NOT NULL DEFAULT '0',\n"
                . "PRIMARY KEY (`id`),\n"
                . "KEY `account` (`acctid`,`killed`),\n"
                . "KEY `days` (`days`,`fights`)\n"
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }
    },
];
