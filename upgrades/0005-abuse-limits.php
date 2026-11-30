<?php
// The limits on sign-ups, commentary and player mail (Maintenance task 4, Jim's decision J3; lib/abuse_limits.php).
// The fresh install stores five settings with their defaults; a database installed before them has no rows, which the
// game reads as the same defaults. This step adds each missing row with its default, so an upgraded database holds
// exactly what a fresh install does; an existing row, including one an administrator already changed, is left alone.
// The mail limit counts one sender's recent mail, so the fresh install gives the mail table an index on its sender and
// time, `originator` (originator, sent); this step adds it, or puts it right if an index of that name holds other
// columns. Each change is checked first, so a rerun changes nothing. Its values and its index are written out here,
// never read from shared code. No other row or table is changed.
return [
    'description' => 'Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender',
    'apply' => static function (): void {
        $defaults = ['signup_hourly' => '5', 'comment_post_limit' => '6', 'comment_post_window' => '60', 'mail_send_limit' => '10', 'mail_send_window' => '600'];
        foreach ($defaults as $setting => $value) {
            if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, [$setting]) === []) {
                db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, [$setting, $value]);
            }
        }
        $columns = array_column(db_query('SELECT COLUMN_NAME AS col FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? ORDER BY SEQ_IN_INDEX',
            true, [db_prefix('mail'), 'originator']), 'col');
        if ($columns === ['originator', 'sent']) return;
        if ($columns === []) db_query('ALTER TABLE ' . db_identifier(db_prefix('mail')) . ' ADD KEY originator (originator,sent)');
        else db_query('ALTER TABLE ' . db_identifier(db_prefix('mail')) . ' DROP KEY originator, ADD KEY originator (originator,sent)');
    },
];
