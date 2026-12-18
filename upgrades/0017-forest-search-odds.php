<?php
// The odds of each forest search (Maintenance task 112, issue #35; lib/forest_search_odds.php). Each of the four ways
// of searching the forest (slumming, the ordinary search, thrillseeking and searching suicidally) has three settings:
// its gold and experience bonus in percent (forest<search>bonus: 0, 0, 10 and 25, which are what 1.1.2 paid), the gem
// chance after a win, one in N (forest<search>gem: 0, which uses forestgemchance as before), and the points added to
// the forest event chance (forest<search>event: 0, no change). The fresh install stores the twelve rows, so this step
// adds the ones that are missing. Each row is added only when missing, so a run stopped partway finishes on the next
// run, a value an administrator already stored is kept, and a rerun changes nothing; no other row or table changes,
// and with these values every search plays as it did before. The definitions are written out here, never read from
// shared code.
return [
    'description' => 'Add the forest search odds: the bonus, gem and event settings of the four forest searches',
    'apply' => static function (): void {
        $rows = [
            'forestslumbonus' => '0', 'forestslumgem' => '0', 'forestslumevent' => '0',
            'forestnormalbonus' => '0', 'forestnormalgem' => '0', 'forestnormalevent' => '0',
            'forestthrillbonus' => '10', 'forestthrillgem' => '0', 'forestthrillevent' => '0',
            'forestsuicidebonus' => '25', 'forestsuicidegem' => '0', 'forestsuicideevent' => '0',
        ];
        foreach ($rows as $setting => $value) {
            if (db_query('SELECT setting FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, [$setting]) === []) {
                db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?)', true, [$setting, $value]);
            }
        }
    },
];
