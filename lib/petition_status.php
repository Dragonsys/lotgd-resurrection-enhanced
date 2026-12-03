<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/*
 * A petition's statuses, in the order the petition list groups them (maintenance task 15): each named in words, with a
 * plain line on what it is for. The numbers are 1.1.2's, stored in petitions.status; none changes. 1.1.2 named them with
 * colour codes and single letters (T, E, U, P, B, A, I) decoded by a key under the list.
 */

/** Status number => its name. */
const RESURRECTION_PETITION_STATUSES = [
    5 => 'Top level',
    4 => 'Escalated',
    0 => 'Unhandled',
    1 => 'In progress',
    6 => 'Bug or suggestion',
    7 => 'Awaiting points',
    3 => 'Informational',
    2 => 'Closed',
];

/** Status number => what it is for, in plain words (1.1.2's key, rewritten; "stuff wot is dun..." went). */
const RESURRECTION_PETITION_STATUS_MEANINGS = [
    5 => 'Only the server operators can deal with it.',
    4 => 'Needs someone with more permissions than the staff member who marked it.',
    0 => 'No one has taken it yet.',
    1 => 'Someone is working on it. Leave it to them unless it has waited a long time.',
    6 => 'Reports a mistake, a bug or a misspelling in the game, or suggests a change.',
    7 => 'Dealt with, and waiting for contributor points to be added.',
    3 => 'Kept for other staff to read: nothing needed doing, or it is dealt with and worth knowing about.',
    2 => 'Dealt with. Daily maintenance deletes it, with its staff notes, 7 days after it was closed.',
];

/** The status that closes a petition (daily maintenance deletes it 7 days later); setting it asks first. */
const RESURRECTION_PETITION_CLOSED = 2;

/**
 * The statuses' names, translated, in list order.
 * @return array<int, string>
 */
function resurrection_petition_status_names(): array {
    $names = [];
    foreach (RESURRECTION_PETITION_STATUSES as $status => $name) $names[$status] = translate_inline($name, 'petition');
    return $names;
}
