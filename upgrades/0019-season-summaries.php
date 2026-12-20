<?php
// The season summaries (Maintenance task 117, issue #99; lib/game_reset.php). A staff game reset (new season or new game)
// first stores a short record of the season that ends in its own table, seasons: its number, its start and end, the kind of
// reset, whether the clans were kept, how many characters it had and a JSON summary (the top ten by Dragon kills and by
// level, the largest clan). The fresh install makes the table, empty; this step makes it where it is missing, so an
// upgraded database holds what a fresh install does. The table is checked for first, so a run stopped partway finishes on
// the next run and a rerun changes nothing; no existing row or table changes. Its definition is written out here, never
// read from shared code.
return [
    'description' => 'Add the season summaries: their table (seasons), empty, filled by the staff game reset',
    'apply' => static function (): void {
        if (db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix('seasons')]) === []) {
            db_query('CREATE TABLE ' . db_identifier(db_prefix('seasons')) . " (\n"
                . "`seasonid` int(11) unsigned NOT NULL auto_increment,\n"
                . "`season` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`started` datetime NOT NULL,\n"
                . "`ended` datetime NOT NULL,\n"
                . "`kind` varchar(10) NOT NULL DEFAULT '',\n"
                . "`keepclans` tinyint(4) unsigned NOT NULL DEFAULT '0',\n"
                . "`players` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`summary` mediumtext NOT NULL DEFAULT (''),\n"
                . "PRIMARY KEY (`seasonid`),\n"
                . "KEY `season` (`season`)\n"
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }
    },
];
