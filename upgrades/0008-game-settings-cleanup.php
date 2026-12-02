<?php
// Maintenance task 11 (docs/MAINT11-20261202.md): the settings rows a fresh install now stores, so that an upgraded
// database holds the same.
// - Eight rows 1.1.2's installer wrote that nothing in the game or its bundled modules reads are deleted: its error
//   notification (show_notices, notify_on_warn, notify_on_error, notify_address, notify_every), its new day cron switch
//   (newdaycron), its spell checker's word list (dictionary) and the flags it gave new accounts (defaultsuperuser).
// - charset is stored as UTF-8, the only value the game uses; the row is added when it is missing.
// - serverlanguages becomes en,English (the game ships in English only) only where it still equals the old default list
//   exactly, compared byte for byte, and the default language is English or not stored: a list that no longer held the
//   chosen default language would make the next save of Game Settings change it. Any other list, an operator's own, is
//   kept.
// A rerun changes nothing. Its values are written out here, never read from shared code. No other row is changed.
return [
    'description' => 'Remove eight settings nothing reads (show_notices, notify_on_warn, notify_on_error, notify_address, notify_every, newdaycron, dictionary, defaultsuperuser), store charset as UTF-8, and offer English only where serverlanguages is still the old default list',
    'apply' => static function (): void {
        $settings = db_identifier(db_prefix('settings'));
        foreach (['show_notices', 'notify_on_warn', 'notify_on_error', 'notify_address', 'notify_every', 'newdaycron', 'dictionary', 'defaultsuperuser'] as $name) {
            if (db_query('SELECT setting FROM ' . $settings . ' WHERE setting=?', true, [$name]) !== []) {
                db_query('DELETE FROM ' . $settings . ' WHERE setting=?', true, [$name]);
            }
        }
        if (db_query('SELECT setting FROM ' . $settings . " WHERE setting='charset'", true) === []) {
            db_query('INSERT INTO ' . $settings . " (setting,value) VALUES ('charset','UTF-8')", true);
        } else {
            db_query('UPDATE ' . $settings . " SET value='UTF-8' WHERE setting='charset' AND CAST(value AS BINARY)<>CAST('UTF-8' AS BINARY)", true);
        }
        $old = 'en,English,fr,Français,dk,Danish,de,Deutsch,es,Español,it,Italian';
        $default = db_query('SELECT value FROM ' . $settings . " WHERE setting='defaultlanguage'", true);
        if ($default === [] || (string)$default[0]['value'] === 'en') {
            db_query('UPDATE ' . $settings . " SET value='en,English' WHERE setting='serverlanguages' AND CAST(value AS BINARY)=CAST(? AS BINARY)", true, [$old]);
        }
    },
];
