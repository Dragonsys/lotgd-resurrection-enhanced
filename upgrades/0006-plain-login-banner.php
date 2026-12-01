<?php
// Maintenance task 5 (Jim's decision J7): the login banner, the line under the sign-in form. 1.1.2's default, which
// every install up to 1.0.0 stored, called the site a BETA under active development. The fresh install now stores a
// plain welcome. This step replaces the stored banner only where it still equals 1.1.2's default exactly, compared byte
// for byte, so a banner an operator wrote is never touched; it adds the row only when there is none (the game then
// shows, and stores, its default anyway). A rerun changes nothing. Its values are written out here, never read from
// shared code. No other row is changed.
return [
    'description' => 'Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default',
    'apply' => static function (): void {
        $old = '*BETA* This is a BETA of this website, things are likely to change now and again, as it is under active development *BETA*';
        $new = 'Welcome to the realm. Sign in to continue your adventure, or create a character to begin one.';
        $settings = db_identifier(db_prefix('settings'));
        if (db_query('SELECT setting FROM ' . $settings . " WHERE setting='loginbanner'", true) === []) {
            db_query('INSERT INTO ' . $settings . " (setting,value) VALUES ('loginbanner',?)", true, [$new]);
            return;
        }
        db_query('UPDATE ' . $settings . " SET value=? WHERE setting='loginbanner' AND CAST(value AS BINARY)=CAST(? AS BINARY)", true, [$new, $old]);
    },
];
