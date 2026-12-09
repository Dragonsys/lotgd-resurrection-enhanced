<?php
// The newspaper (Maintenance task 44; lib/news_paper.php). The news page shows each real day's news as one issue of a
// paper, with an edition for each game day, so each news line needs the moment it was stored: the news table's newstime
// column (a UNIX time, 0 for a line stored before this step) and its index, which the fresh install makes. The paper's
// name is the setting newspapername, "The Degolburg Herald", which the fresh install stores. Each change is checked
// before it is made, so a run stopped partway finishes on the next run, and a rerun changes nothing. An existing name,
// an administrator's own, is kept. Its definitions are written out here, never read from shared code. No news row is
// changed: a line stored before this step keeps newstime 0, and the paper shows it in its day's first edition.
return [
    'description' => 'Add the newspaper: the news.newstime column and its index, and the paper\'s name (newspapername), The Degolburg Herald by default',
    'apply' => static function (): void {
        $news = db_identifier(db_prefix('news'));
        $columns = array_column(db_query('SHOW COLUMNS FROM ' . $news), 'Field');
        if (!in_array('newstime', $columns, true)) {
            db_query('ALTER TABLE ' . $news . " ADD COLUMN `newstime` int(11) unsigned NOT NULL DEFAULT '0'");
        }
        if (db_query('SHOW INDEX FROM ' . $news . " WHERE Key_name='newstime'") === []) {
            db_query('ALTER TABLE ' . $news . ' ADD KEY `newstime` (`newstime`)');
        }
        if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, ['newspapername']) === []) {
            db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, ['newspapername', 'The Degolburg Herald']);
        }
    },
];
