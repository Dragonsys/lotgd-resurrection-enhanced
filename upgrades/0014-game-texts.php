<?php
// The game's own texts (Maintenance task 67, issue #18; lib/privacy_policy.php). An administrator edits the Privacy
// Policy on Game, Privacy policy; an edited text is kept in the game_texts table, as one row, since a settings row holds
// at most 255 characters. With no row the page shows the default text, so the fresh install makes the table empty, and
// this step makes it where it is missing, so an upgraded database holds what a fresh install does. It is checked first,
// so a rerun changes nothing. Its definition is written out here, never read from shared code.
return [
    'description' => 'Add the game\'s own texts: the game_texts table, empty, which holds the Privacy Policy once an administrator edits it',
    'apply' => static function (): void {
        if (db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix('game_texts')]) === []) {
            db_query('CREATE TABLE ' . db_identifier(db_prefix('game_texts')) . " (\n"
                . "`name` varchar(20) NOT NULL DEFAULT '',\n"
                . "`value` mediumtext NOT NULL DEFAULT (''),\n"
                . "PRIMARY KEY (`name`)\n"
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }
    },
];
