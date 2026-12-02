<?php
// Maintenance task 12 (docs/MAINT12-20261202.md): instantexp is stored as 0 where it is still stored empty, as the fresh
// install now stores it. Every install up to this step stored it empty (1.1.2's installer default was false), which the
// game reads as No and Game Settings shows as No; the first save of the form then stored 0 and logged a change nobody
// made. Only an empty value is changed, and the game reads it exactly as it read the empty one, so nothing the game does
// changes. The value must be empty exactly (no byte at all, so a single space, which some collations compare as equal to
// nothing, is kept). Any other value, an operator's own, is kept, and a missing row stays missing. A rerun changes
// nothing, and no other row or table changes.
return [
    'description' => 'Store instantexp as 0 where it is stored empty, as the fresh install now stores it',
    'apply' => static function (): void {
        db_query('UPDATE ' . db_identifier(db_prefix('settings')) . " SET value='0' WHERE setting='instantexp' AND LENGTH(value)=0", true);
    },
];
