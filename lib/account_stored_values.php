<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/ScalarState.php';
require_once __DIR__ . '/../src/Security/NavigationState.php';
require_once __DIR__ . '/../src/Security/PreferenceState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';
require_once __DIR__ . '/../src/Game/DragonPointState.php';
require_once __DIR__ . '/sanitize.php';

/**
 * Maintenance task 21 (the account editor): an account's stored values as read-only lines of plain text, for the
 * editor's "viewlist" rows (lib/showform.php). 1.1.2 showed each as a dump of its decoded array (dump_item(): "array(2) {
 * 'key' = 'value' }", nested), its markup as HTML, and a value it could not decode as the stored text; Resurrection
 * escaped the markup (Phase 3) and decoded through ScalarState.
 *
 * Each value is decoded by the reader the game itself uses for it (NavigationState, PreferenceState, BuffState,
 * CompanionState, DragonPointState), or, for the two the game has no reader for here (donationconfig, which nothing
 * shipped writes, and badguy, whose schema depends on the fight), by ScalarState, which never makes an object. A value
 * that does not decode, or decodes to a shape this page does not read, is one line: unreadable, with its size. Colour
 * codes are taken out of the names; the lines are text, and the form escapes them, so markup shows as written.
 *
 * @param array<string, mixed> $row the account row
 * @return array<string, list<string>> field => its lines
 */
function resurrection_account_stored_values(array $row): array {
    $values = [];
    $values['allowednavs'] = resurrection_account_stored_lines($row['allowednavs'] ?? null, static function ($stored): array {
        $count = count(\Resurrection\Security\NavigationState::read($stored));
        return [$count === 0 ? translate_inline('No links') : sprintf_translate($count === 1 ? '%s link' : '%s links', $count)];
    });
    $values['dragonpoints'] = resurrection_account_stored_lines($row['dragonpoints'] ?? null, static function ($stored): array {
        $points = \Resurrection\Game\DragonPointState::history($stored);
        if ($points === []) return [translate_inline('None spent')];
        $names = ['hp' => translate_inline('Max hitpoints +5'), 'ff' => translate_inline('Forest fights +1'),
            'at' => translate_inline('Attack +1'), 'de' => translate_inline('Defense +1')];
        $lines = [];
        foreach (array_count_values($points) as $point => $count) {
            $lines[] = sprintf_translate($count === 1 ? '%s: %s point' : '%s: %s points', $names[$point] ?? $point, $count);
        }
        return $lines;
    });
    $values['bufflist'] = resurrection_account_stored_lines($row['bufflist'] ?? null, static function ($stored) use ($row): array {
        $buffs = \Resurrection\Game\BuffState::read($stored, $row);
        if ($buffs === []) return [translate_inline('None')];
        $lines = [];
        foreach ($buffs as $id => $buff) {
            $name = trim(full_sanitize(is_string($buff['name'] ?? null) ? $buff['name'] : ''));
            if ($name === '') $name = $id;
            $rounds = (int)($buff['rounds'] ?? 0);
            $lines[] = $rounds < 0 ? sprintf_translate('%s: no round limit', $name)
                : sprintf_translate($rounds === 1 ? '%s: %s round left' : '%s: %s rounds left', $name, $rounds);
        }
        return $lines;
    });
    $values['prefs'] = resurrection_account_stored_lines($row['prefs'] ?? null, static function ($stored): array {
        $prefs = \Resurrection\Security\PreferenceState::read($stored);
        if ($prefs === []) return [translate_inline('None saved')];
        $lines = [];
        foreach ($prefs as $name => $value) $lines[] = $name . ': ' . (is_bool($value) ? ($value ? '1' : '0') : (string)$value);
        return $lines;
    });
    $values['donationconfig'] = resurrection_account_stored_lines($row['donationconfig'] ?? null, static function ($stored): array {
        $config = resurrection_account_stored_decode($stored);
        if ($config === []) return [translate_inline('None')];
        if (!is_array($config)) return [is_bool($config) ? ($config ? '1' : '0') : (string)$config];
        $lines = [];
        foreach ($config as $name => $value) {
            $lines[] = $name . ': ' . (is_array($value) ? sprintf_translate('a list of %s', count($value)) : (is_bool($value) ? ($value ? '1' : '0') : (string)$value));
        }
        return $lines;
    });
    $values['companions'] = resurrection_account_stored_lines($row['companions'] ?? null, static function ($stored): array {
        $companions = \Resurrection\Game\CompanionState::read($stored);
        if ($companions === []) return [translate_inline('None')];
        $lines = [];
        foreach ($companions as $id => $companion) {
            $name = trim(full_sanitize((string)$companion['name']));
            $lines[] = sprintf_translate('%s: %s of %s hitpoints', $name === '' ? (string)$id : $name, $companion['hitpoints'], $companion['maxhitpoints']);
        }
        return $lines;
    });
    $values['badguy'] = resurrection_account_stored_lines($row['badguy'] ?? null, static function ($stored): array {
        $fight = resurrection_account_stored_decode($stored);
        if (!is_array($fight)) throw new DomainException('Not a fight.');
        // The dragon fight's pending victory (lib/dragon_combat.php): the kill is recorded on the next page.
        if (array_key_exists('dragonVictory', $fight)) {
            if (!is_int($fight['dragonkills'] ?? null)) throw new DomainException('Not a dragon victory.');
            return [sprintf_translate('The dragon is slain; dragon kill %s is still to be recorded', $fight['dragonkills'] + 1)];
        }
        // 1.1.2 stored one foe; the fights since store {enemies, options}.
        $foes = isset($fight['creaturename']) ? [$fight] : ($fight['enemies'] ?? null);
        $kind = is_array($fight['options'] ?? null) && is_string($fight['options']['type'] ?? null) ? $fight['options']['type'] : '';
        if (!is_array($foes) || $foes === [] || !array_is_list($foes)) throw new DomainException('Not a fight.');
        $kinds = ['forest' => translate_inline('forest fight'), 'train' => translate_inline('training'), 'dragon' => translate_inline('dragon fight'),
            'graveyard' => translate_inline('graveyard fight'), 'pvp' => translate_inline('player fight')];
        $lines = [];
        foreach ($foes as $foe) {
            if (!is_array($foe) || !is_string($foe['creaturename'] ?? null) || !is_scalar($foe['creaturelevel'] ?? null)) throw new DomainException('Not a foe.');
            $line = sprintf_translate('%s, level %s', trim(full_sanitize($foe['creaturename'])), (string)$foe['creaturelevel']);
            if (!empty($foe['dead'])) $line .= ' ' . translate_inline('(defeated)');
            if ($kind !== '') $line .= ' (' . ($kinds[$kind] ?? $kind) . ')';
            $lines[] = $line;
        }
        return $lines;
    }, translate_inline('None: no fight in progress'));
    return $values;
}

/**
 * One stored value's lines: `$empty` for an empty value, else what `$read` makes of it, else unreadable with its size.
 * @param callable(string): list<string> $read
 * @return list<string>
 */
function resurrection_account_stored_lines(mixed $stored, callable $read, ?string $empty = null): array {
    if ($stored === null || $stored === '') {
        if ($empty !== null) return [$empty];
        $stored = '';
    }
    try {
        return $read((string)$stored);
    } catch (Throwable) {
        return [resurrection_account_stored_unreadable((string)$stored)];
    }
}

/** The line for a stored value that does not decode: its size, never its text. */
function resurrection_account_stored_unreadable(string $stored): string {
    $size = strlen($stored);
    return sprintf_translate($size === 1 ? 'Unreadable (%s byte)' : 'Unreadable (%s bytes)', number_format($size));
}

/**
 * A stored value with no reader of its own, decoded by ScalarState (scalars and arrays only, never an object). An empty
 * value is an empty list; one that does not decode throws.
 */
function resurrection_account_stored_decode(string $stored): mixed {
    if ($stored === '') return [];
    $value = \Resurrection\Security\ScalarState::read($stored);
    // ScalarState::read() returns false for anything it refuses; a stored false is b:0;.
    if ($value === false && $stored !== 'b:0;') throw new DomainException('Unreadable stored value.');
    return $value;
}

/**
 * Whether the account's address is confirmed, as account mail records it (lib/account_verify.php): one line, read-only.
 * Nothing new is stored.
 * @param array<string, mixed> $row
 */
function resurrection_account_email_status(array $row): string {
    require_once __DIR__ . '/account_verify.php';
    $address = (string)($row['emailaddress'] ?? '');
    if ($address === '') return translate_inline('No address');
    if ((string)($row['emailvalidation'] ?? '') === RESURRECTION_ACCOUNT_PENDING) {
        return translate_inline('Not confirmed: the sign-up is waiting for the player to follow its confirmation mail');
    }
    if (resurrection_account_address_verified($address, (string)($row['emailverified'] ?? ''))) {
        return translate_inline('Confirmed: the player followed the link mailed to this address');
    }
    return translate_inline('Not confirmed');
}
