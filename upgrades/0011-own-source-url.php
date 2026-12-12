<?php
// Maintenance task 35 (the owner's request of 2026-12-08): the source code address, sourceurl, which every footer's
// version line links and which the pages link the documents in. Every install before it stored Resurrection's
// repository, which holds neither this version's source nor its tags; the fresh install now stores this version's own.
// This step replaces the stored address only where it is still exactly Resurrection's default, compared byte for byte,
// so an address a host set is never touched; it adds the row only when there is none (the game then shows, and the
// fresh install stores, the same address). A rerun changes nothing. Its values are written out here, never read from
// shared code. No other row is changed.
return [
    'description' => 'Point the source code address (sourceurl) at this version\'s repository, Dragonsys/lotgd-resurrection-enhanced, only where it is still Resurrection\'s default or has no row',
    'apply' => static function (): void {
        $old = 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection';
        $new = 'https://github.com/Dragonsys/lotgd-resurrection-enhanced';
        $settings = db_identifier(db_prefix('settings'));
        if (db_query('SELECT setting FROM ' . $settings . " WHERE setting='sourceurl'", true) === []) {
            db_query('INSERT INTO ' . $settings . " (setting,value) VALUES ('sourceurl',?)", true, [$new]);
            return;
        }
        db_query('UPDATE ' . $settings . " SET value=? WHERE setting='sourceurl' AND CAST(value AS BINARY)=CAST(? AS BINARY)", true, [$new, $old]);
    },
];
