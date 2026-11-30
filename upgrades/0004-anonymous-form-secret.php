<?php
// The anonymous form secret (Maintenance task 2; lib/web_security.php, src/Security/AnonymousForm.php). The game signs
// the form tokens of visitors who are not signed in (sign-in, sign-up, petition, the account pages) with one secret per
// install: 32 random bytes, stored as 64 hex characters in the settings row anon_form_secret. The fresh install
// makes it; a database installed before has no row, and this step makes one with a new random value. A row that
// already holds 64 hex characters is kept, so a rerun changes nothing; one with any other value cannot sign a form and
// is replaced. No other row is changed, and the value is never shown or logged.
return [
    'description' => 'Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in',
    'apply' => static function (): void {
        $rows = db_query('SELECT value FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting=?', true, ['anon_form_secret']);
        if ($rows !== [] && preg_match('/\A[a-f0-9]{64}\z/', (string)$rows[0]['value']) === 1) return;
        $secret = bin2hex(random_bytes(32));
        db_query('INSERT INTO ' . db_identifier(db_prefix('settings')) . ' (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=?', true,
            ['anon_form_secret', $secret, $secret]);
    },
];
