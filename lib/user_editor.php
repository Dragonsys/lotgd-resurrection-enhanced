<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/admin_authority.php';
require_once __DIR__ . '/names.php';
require_once __DIR__ . '/../src/Security/Passwords.php';

/**
 * The editable fields of the historical $userinfo list: key => type, options, bitfield mask. Titles and
 * viewonly fields are not editable. A `hidden` title (edittitles off) still posts its value, as in 1.1.2.
 * @param array<array-key, mixed> $userinfo
 * @return array<string, array{type: string, options: list<string>, mask: int}>
 */
function resurrection_user_editor_schema(array $userinfo): array {
    $schema = [];
    foreach ($userinfo as $key => $declaration) {
        if (!is_string($key)) continue;
        if (is_array($declaration)) $declaration = $declaration[0];
        $parts = explode(',', (string)$declaration);
        $type = trim($parts[1] ?? '');
        if ($type === 'viewonly' || $type === 'viewlist') continue;
        $field = ['type' => $type, 'options' => [], 'mask' => 0];
        if ($type === '' || $type === 'hidden') {
            $field['type'] = 'text';
        } elseif ($type === 'enum' || $type === 'enumpretrans') {
            $field['type'] = 'enum';
            for ($i = 2; $i < count($parts); $i += 2) $field['options'][] = $parts[$i];
        } elseif ($type === 'bitfield') {
            $field['mask'] = (int)($parts[2] ?? 0);
        } elseif (!in_array($type, ['int', 'bool', 'password'], true)) {
            throw new DomainException('Unsupported user field declaration: ' . $key);
        }
        $schema[$key] = $field;
    }
    return $schema;
}

/**
 * Column limits of the accounts table, so a value that strict SQL would refuse is refused before any write.
 * @return array<string, array{type: string, unsigned: bool, length: int|null, nullable: bool}>
 */
function resurrection_user_editor_columns(): array {
    $columns = [];
    $rows = db_query('SELECT COLUMN_NAME,DATA_TYPE,COLUMN_TYPE,CHARACTER_MAXIMUM_LENGTH,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix('accounts')]);
    foreach ($rows as $row) {
        $columns[$row['COLUMN_NAME']] = ['type' => strtolower($row['DATA_TYPE']), 'unsigned' => str_contains(strtolower($row['COLUMN_TYPE']), 'unsigned'),
            'length' => $row['CHARACTER_MAXIMUM_LENGTH'] === null ? null : (int)$row['CHARACTER_MAXIMUM_LENGTH'], 'nullable' => $row['IS_NULLABLE'] === 'YES'];
    }
    return $columns;
}

/**
 * A posted field value checked against its descriptor and its column. Returns the value to store.
 * @param array{type: string, options: list<string>, mask: int} $field
 * @param array{type: string, unsigned: bool, length: int|null, nullable: bool}|null $column
 */
function resurrection_user_editor_value(array $field, ?array $column, mixed $value): string|int|null {
    if (!is_string($value) || preg_match('//u', $value) !== 1 || str_contains($value, "\0")) throw new InvalidArgumentException('Invalid account field.');
    if ($field['type'] === 'password') {
        if ($value !== '') \Resurrection\Security\Passwords::hash($value);
        return $value;
    }
    if ($column === null) throw new InvalidArgumentException('Unknown account column.');
    $integer = [
        'tinyint' => [-128, 127, 255], 'smallint' => [-32768, 32767, 65535], 'mediumint' => [-8388608, 8388607, 16777215],
        'int' => [-2147483648, 2147483647, 4294967295], 'bigint' => [PHP_INT_MIN, PHP_INT_MAX, PHP_INT_MAX],
    ][$column['type']] ?? null;
    if ($field['type'] === 'bool' && !in_array($value, ['0', '1'], true)) throw new InvalidArgumentException('Invalid boolean.');
    if ($field['type'] === 'enum' && !in_array($value, $field['options'], true)) throw new InvalidArgumentException('Invalid choice.');
    if ($field['type'] === 'int' && $integer === null) throw new InvalidArgumentException('Not an integer column.');
    if ($integer !== null) {
        if (!preg_match('/\A-?(?:0|[1-9][0-9]*)\z/', $value)) throw new InvalidArgumentException('Invalid number.');
        $number = filter_var($value, FILTER_VALIDATE_INT);
        $min = $column['unsigned'] ? 0 : $integer[0];
        $max = $column['unsigned'] ? $integer[2] : $integer[1];
        if ($number === false || $number < $min || $number > $max) throw new InvalidArgumentException('Number out of range.');
        return $number;
    }
    if ($column['type'] === 'datetime' || $column['type'] === 'date') {
        if ($value === '' && $column['nullable']) return null;
        $format = $column['type'] === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
        if ($date === false || $date->format($format) !== $value || (int)$date->format('Y') < 1000) throw new InvalidArgumentException('Invalid date.');
        return $value;
    }
    $limit = $column['length'] ?? 0;
    if (!in_array($column['type'], ['varchar', 'char', 'text', 'tinytext', 'mediumtext'], true)) throw new InvalidArgumentException('Unsupported column.');
    if (in_array($column['type'], ['text', 'tinytext', 'mediumtext'], true) ? strlen($value) > $limit : mb_strlen($value, 'UTF-8') > $limit) throw new InvalidArgumentException('Text too long.');
    return $value;
}

/**
 * The posted superuser checkboxes: the hidden `[0]` plus one key per single bit, each with the value 1.
 * 1.1.2 added the keys of every truthy entry.
 */
function resurrection_user_editor_bits(mixed $value): int {
    if (!is_array($value)) throw new InvalidArgumentException('Invalid privileges.');
    $bits = 0;
    foreach ($value as $bit => $checked) {
        if ($checked !== '1' || !is_int($bit) || $bit < 0 || $bit > 0x80000000 || ($bit & ($bit - 1)) !== 0) throw new InvalidArgumentException('Invalid privileges.');
        $bits += $bit;
    }
    return $bits;
}

/**
 * The 1.1.2 superuser rules, unchanged: strip requested flags the editor cannot set (flags the account
 * already holds may stay), then put back the account's flags the editor cannot set. A megauser sets all.
 */
function resurrection_user_editor_superuser(int $requested, int $old, int $editor): int {
    $all = $editor & SU_MEGAUSER ? 0xFFFFFFFF : 0;
    //strip off an attempt to set privs that the user doesn't
    //have authority to set.
    $stripfield = ($old | $editor | SU_ANYONE_CAN_SET | $all);
    $value = $requested & $stripfield;
    //put back on privs that the user used to have but the
    //current user can't set.
    $unremovable = ~ ($editor | SU_ANYONE_CAN_SET | $all);
    $filteredunremovable = $old & $unremovable;
    return $value | $filteredunremovable;
}

/**
 * The flags the editor offers (maintenance task 15; the table of every flag is in docs/MAINT15-20261203.md): only the
 * flags something in this code checks, each named by what it opens now, in the staff shell's groups. Not offered:
 * SU_EDIT_PAYLOG (the payment log is removed), SU_VIEW_SOURCE (the source viewer is removed), SU_EDIT_RIDDLES (no
 * riddle editor ships), SU_SHOW_PHPNOTICE (nothing reads it), SU_EDIT_ITEMS (it opens only a loot editor, which does
 * not ship) and the bits no flag defines. Labels hold no comma: the showform() declaration is comma separated.
 * @return array<string, array<int, string>> group => [flag => what it opens]
 */
function resurrection_user_editor_flag_groups(): array {
    return [
        'Every flag' => [SU_MEGAUSER => 'Megauser: may set and clear every flag here and always has Accounts; runs the web upgrade; sees the update notice and fight scripts'],
        'Players' => [
            SU_EDIT_USERS => 'Accounts and bans and titles; the ban from moderation; the bounty and drink editors',
            SU_EDIT_PETITIONS => 'Petitions',
            SU_EDIT_COMMENTS => 'Moderation and bios and nasty words; delete any comment',
            SU_MODERATE_CLANS => 'Moderate the clan halls\' comments',
            SU_AUDIT_MODERATION => 'Moderation audit: see and restore deleted comments',
            SU_EDIT_DONATIONS => 'Contributor points',
            SU_POST_MOTD => 'Message of the day',
            SU_IS_GAMEMASTER => 'Post comments and send mail as the game master',
        ],
        'World' => [
            SU_EDIT_CREATURES => 'Creatures and masters and taunts',
            SU_RAW_SQL => 'Creatures\' fight scripts (the A.I. field in the creature editor)',
            SU_EDIT_EQUIPMENT => 'Weapons and armor',
            SU_EDIT_MOUNTS => 'Mounts and companions',
        ],
        'Game and Records' => [
            SU_EDIT_CONFIG => 'Settings and web maintenance and account mail; game log and stats and referring sites',
            SU_MANAGE_MODULES => 'Modules',
            SU_IS_TRANSLATOR => 'Translation tool and untranslated texts (T links while turned on)',
        ],
        'Staff and testing' => [
            SU_GIVE_GROTTO => 'Staff home and Staff chat for an account with no other staff flag',
            SU_INFINITE_DAYS => 'A New Day link on the game pages',
            SU_DEVELOPER => 'Developer tools in play: force an event; abort a fight; god mode and restart in the dragon fight',
            SU_DEBUG_OUTPUT => 'Debug output at the foot of every page',
            SU_OVERRIDE_YOM_WARNING => 'No staff warning for players who write to this account',
            SU_NEVER_EXPIRE => 'The account never expires',
        ],
    ];
}

/** Every flag the editor offers. */
function resurrection_user_editor_offered_flags(): int {
    $offered = 0;
    foreach (resurrection_user_editor_flag_groups() as $flags) foreach (array_keys($flags) as $flag) $offered |= $flag;
    return $offered;
}

/**
 * The bits the editor does not offer: their stored values stay as they are, whatever a save posts (maintenance task
 * 15; until then only SU_EDIT_PAYLOG and SU_VIEW_SOURCE). Nobody can set or clear one here.
 */
function resurrection_user_editor_hidden_flags(): int {
    return 0xFFFFFFFF & ~resurrection_user_editor_offered_flags();
}

/**
 * The Staff flags tab's field (Superuser Flags until maintenance task 21): the rule the editor applies (resurrection_user_editor_superuser(), unchanged from
 * 1.1.2), the offered flags in their groups (a 0 entry is a group heading, lib/showform.php) and what * means. The
 * mask is 1.1.2's: the flags this editor can change; the others show greyed out. Since maintenance task 22 the rule and
 * what * means are the row's one line of help, as every other row's is (task 15 wrote them as two italic notes).
 */
function resurrection_user_editor_flag_field(int $editor): string {
    $comma = static fn(string $text): string => str_replace(',', '&#44;', htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    $help = resurrection_user_editor_label('Staff flags', 'You can turn a flag on or off only if you hold it yourself, or if it is one that anyone with this page may set (the New Day link, debug output and the staff warning in mail). A megauser can set every flag. The others are greyed out, and a save leaves them as they are. * An account that holds a flag marked * is left out of the Hall of Fame and never expires.');
    $declaration = $help . ',bitfield,' . ($editor | SU_ANYONE_CAN_SET | ($editor & SU_MEGAUSER ? 0xFFFFFFFF : 0));
    foreach (resurrection_user_editor_flag_groups() as $group => $flags) {
        $declaration .= ',0,' . $comma(translate_inline($group));
        foreach ($flags as $flag => $label) {
            $declaration .= ',' . $flag . ',' . $comma(translate_inline($label)) . (($flag & SU_HIDE_FROM_LEADERBOARD) ? ' *' : '');
        }
    }
    return $declaration;
}

/**
 * A label for the account editor's showform() layout (maintenance task 21): the label and its one line of help, each
 * translated, escaped and with its commas written as &#44; (the declaration is comma separated). showform() shows the
 * help under the label, outside the <label> element. `$after` is already escaped text that follows the label (the
 * name of the overlord of death, a setting).
 */
function resurrection_user_editor_label(string $label, ?string $help = null, string $after = ''): string {
    $text = static fn(string $words): string => str_replace(',', '&#44;', htmlspecialchars(translate_inline($words), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    return $text($label) . $after . ($help === null ? '' : "<span class='rz-form-help'>" . $text($help) . '</span>');
}

/**
 * The account editor's tabs and fields (maintenance task 21; the table, with 1.1.2's labels, is in
 * docs/MAINT21-20261204.md). Every field that posted in 1.1.2 posts under the same name with the same values; the beta
 * field is gone (its column stays, and a save refuses it); "Specialty", a tab of one field, sits on Stats beside Race.
 * Each help line was checked against what the code does with the field. The stored values (and the other fields no one
 * edits) are "viewlist" rows: text, never a field that posts. user_edit.php fills in what they show.
 *
 * @param int $editor the staff member's flags
 * @param string $mounts the mount choices ("0,None,id,name..."), $specialties the specialty choices, $ranks the clan ranks
 * @return array<array-key, mixed> the showform() layout
 */
function resurrection_user_editor_layout(int $editor, string $mounts, string $specialties, string $ranks): array {
    $l = 'resurrection_user_editor_label';
    // The races on offer now (maintenance task 174, issue #281): Human, which the game provides, and the race of each module that is on.
    require_once __DIR__ . '/race_onboarding.php';
    $races = array_map('strval', array_keys(resurrection_race_choices()));
    $lastrace = (string)array_pop($races);
    $raceshelp = ($races === [] ? $lastrace : implode(', ', $races) . ' or ' . $lastrace) . '. ' . translate_inline('Empty makes the player choose one at their next new day.');
    $overlord = ' ' . str_replace(',', '&#44;', htmlspecialchars((string)getsetting('deathoverlord', '`$Ramius'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '`0';
    return [
        $l('Account') . ',title',
        'acctid' => $l('Account ID') . ',viewlist',
        'login' => $l('Login name', 'The name the player signs in with.'),
        'newpassword' => $l('New password', 'Leave it empty to keep the password. A new password signs the account out of every session.') . ',password',
        'emailaddress' => $l('Email address', 'A new address here starts unconfirmed.'),
        'emailconfirmed' => $l('Address confirmed') . ',viewlist',
        'locked' => $l('Locked', 'Yes: the account cannot sign in, is signed out on its next page, and is left out of the player lists, mail, bank transfers and player fights.') . ',bool,radio',
        'banoverride' => $l('Never stopped by a ban', 'Yes: a ban on the address or computer the account uses does not stop it. An account with a staff flag (other than the New Day link, debug output or never expires) is never stopped either.') . ',bool,radio',
        'referer' => $l('Referred by', 'The account ID of the player who referred this one; 0 for nobody. Only staff with the Contributor points flag can change it.')
            . (($editor & SU_EDIT_DONATIONS) ? ',int' : ',viewlist'),
        'refererawarded' => $l('Referral reward given', 'Yes once the referring player has had their referral points: when this character first reached the referral level or killed the dragon.') . ',viewlist',

        $l('Character') . ',title',
        'name' => $l('Character name', 'The name alone. Its title is added in front of it.'),
        'title' => $l('Dragon kill title', 'Given at each dragon kill. It stands in front of the name while there is no custom title.') . (getsetting('edittitles', 1) ? '' : ',hidden'),
        'ctitle' => $l('Custom title', 'When set, it stands in front of the name instead of the dragon kill title.'),
        'sex' => $l('Sex') . ',enum,0,Male,1,Female',
        'age' => $l('Age in days', 'One more each new day; back to 0 at each dragon kill.') . ',int',
        'dragonkills' => $l('Dragon kills') . ',int',
        'dragonage' => $l('Age at the last dragon kill', 'The age in days the character had when it last killed the dragon. The Hall of Fame shows it.') . ',int',
        'bestdragonage' => $l('Fewest days to a dragon kill', 'The lowest age at any dragon kill; the Hall of Fame ranks by it. 0 until the first kill.') . ',int',
        'pk' => $l('Has attacked another player', 'A new character is safe from other players for its first days and its first experience (the PvP immunity settings), but only while this is No.') . ',bool,radio',
        'bio' => $l('Bio', 'The text on the character\'s bio page.'),

        $l('Stats') . ',title',
        'level' => $l('Level') . ',int',
        'race' => $l('Race', $raceshelp),
        'specialty' => $l('Specialty', 'Undecided makes the player choose one at their next new day.') . ',enumpretrans,' . $specialties,
        // Maintenance task 171 (issue #281): the Mystical Powers numbers, which 1.1.2 kept as its module's preferences and
        // the editor showed with them, are the account's own now, so they are edited here.
        'mysticskill' => $l('Mystical Powers skill points', 'Up to 999999999. Each dragon kill sets them back to 0.') . ',int',
        'mysticuses' => $l('Mystical Powers uses left today', 'Up to 999999999. Each new day sets them again from the skill points.') . ',int',
        'experience' => $l('Experience') . ',int',
        'hitpoints' => $l('Hitpoints', 'The character\'s hitpoints now.') . ',int',
        'maxhitpoints' => $l('Maximum hitpoints') . ',int',
        'turns' => $l('Turns left today', 'Forest fights the character can still take today. Each new day sets them again.') . ',int',
        'playerfights' => $l('Player fights left today', 'Each new day sets them again.') . ',int',
        'attack' => $l('Attack', 'Includes the damage of the weapon.') . ',int',
        'defense' => $l('Defense', 'Includes the defense of the armor.') . ',int',
        'spirits' => $l('Spirits', 'Shown on the stats panel only. Each new day draws it again and adds it to that day\'s turns; a resurrection sets Resurrected.')
            . ',enum,-6,Resurrected,-2,Very Low,-1,Low,0,Normal,1,High,2,Very High',
        'resurrections' => $l('Resurrections', 'How many times the character has been resurrected.') . ',int',
        'location' => $l('Location', 'The name of the place the character is in.'),

        $l('While dead') . ',title',
        'deathpower' => $l('Favor with', 'Earned in graveyard fights. A resurrection costs the favor price set in Game Settings (100 unless it was changed), a haunting 25, and restoring soul points costs some.', $overlord) . ',int',
        'gravefights' => $l('Torments left today', 'Graveyard fights left today. Each new day sets them again.') . ',int',
        'soulpoints' => $l('Soul points', 'Hitpoints while dead, for graveyard fights. Each new day sets them to 50 + 5 × level.') . ',int',

        // Maintenance task 151 (issue #41; lib/ironman.php): what staff need to see and lift an Ironman's hold, with the other fields of the dead.
        'ironman' => $l('Ironman', 'Yes: the character is an Ironman. Players turn it on themselves and cannot turn it off; the only way out is a new character.') . ',bool,radio',
        'ironmandead' => $l('Held among the dead', 'Yes while an Ironman\'s death is holding it: the new day and Ramius do not bring it back, and its hitpoints stay 0. Raising the hitpoints of a dead character lifts the hold.') . ',bool,radio',
        'ironmandays' => $l('New days spent dead', 'The new days the held Ironman has spent dead. It returns when they reach the realm\'s number of days.') . ',int',

        $l('Gold and gear') . ',title',
        'gems' => $l('Gems') . ',int',
        'gold' => $l('Gold in hand') . ',int',
        'goldinbank' => $l('Gold in the bank', 'Below 0 is a debt to the bank.') . ',int',
        'transferredtoday' => $l('Transfers received today', 'Bank transfers this character has received today. At the daily limit it can receive no more; back to 0 each new day.') . ',int',
        'amountouttoday' => $l('Gold sent today', 'Gold this character has sent by bank transfer today, against its daily limit (level × the transfer setting). Back to 0 each new day.') . ',int',
        'weapon' => $l('Weapon'),
        'weapondmg' => $l('Weapon damage') . ',int',
        'weaponvalue' => $l('Weapon price', 'What the character paid; the trade-in at the shop is based on it.') . ',int',
        'armor' => $l('Armor'),
        'armordef' => $l('Armor defense') . ',int',
        'armorvalue' => $l('Armor price', 'What the character paid; the trade-in at the shop is based on it.') . ',int',

        $l('Daily and personal') . ',title',
        'charm' => $l('Charm') . ',int',
        'seendragon' => $l('Has sought the dragon today', 'Yes once the character (at level 15) has gone to seek the Green Dragon today; it cannot go again until the next new day.') . ',bool,radio',
        'seenmaster' => $l('Has challenged the master today', 'Yes once the character has challenged its master at the training ground today; a win sets it back to No. While it is Yes, the character cannot challenge again until the next new day.') . ',bool,radio',
        'hashorse' => $l('Mount') . ',enumpretrans,' . $mounts,
        'fedmount' => $l('Mount fed today', 'Yes once the mount has been fed at the stables today.') . ',bool,radio',
        'boughtroomtoday' => $l('Paid for an inn room today', 'Yes once the character has paid for a room today; another room that day costs nothing.') . ',bool,radio',
        'marriedto' => $l('Married to', '0: not married. 4294967295: the inn\'s barmaid (for a male character) or bard. Any other number: the account ID of the player character they married. Only a megauser can change it.')
            . (($editor & SU_MEGAUSER) ? ',int' : ',viewlist'),

        $l('Clan') . ',title',
        'clanid' => $l('Clan') . ',enumpretrans,0,' . translate_inline('None'),
        'clanrank' => $l('Rank') . ',enum,' . $ranks,
        'clanjoindate' => $l('Joined on', 'The date and time, as YYYY-MM-DD HH:MM:SS; empty when not in a clan.'),

        $l('Staff flags') . ',title',
        // Maintenance task 15: only the flags something checks, named by what they open now.
        'superuser' => resurrection_user_editor_flag_field($editor),

        $l('Records and stored values') . ',title',
        'regdate' => $l('Signed up on') . ',viewlist',
        'laston' => $l('Last on (server time)') . ',viewlist',
        'lasthit' => $l('Last new day (UTC)') . ',viewlist',
        'lastmotd' => $l('Last message of the day read', 'The date of the newest message of the day the player has seen.') . ',viewlist',
        'lastip' => $l('Last IP address') . ',viewlist',
        'uniqueid' => $l('Computer ID', 'The ID the game\'s cookie gave the player\'s browser; a ban can match it.') . ',viewlist',
        'gentime' => $l('Page build time', 'How long the server has spent building this account\'s pages in all.') . ',viewlist',
        'gentimecount' => $l('Pages viewed') . ',viewlist',
        'allowednavs' => $l('Allowed links', 'The links the player may follow from the page they are on.') . ',viewlist',
        'dragonpoints' => $l('Dragon points spent') . ',viewlist',
        'bufflist' => $l('Buffs') . ',viewlist',
        'prefs' => $l('Preferences') . ',viewlist',
        'donationconfig' => $l('Contributor point purchases', 'Kept for modules; nothing in the shipped game writes it.') . ',viewlist',

        $l('Companions and fight') . ',title',
        'companions' => $l('Companions') . ',viewlist',
        'badguy' => $l('Fight in progress') . ',viewlist',
    ];
}

/** The posted flags with each hidden flag as the account already has it, so a save never changes a hidden bit. */
function resurrection_user_editor_keep_hidden(int $requested, int $old): int {
    $hidden = resurrection_user_editor_hidden_flags();
    return ($requested & ~$hidden) | ($old & $hidden);
}

/**
 * What the edit form showed for each field, as showform() renders it: the name without its title, the
 * selected yes/no or choice (the browser selects the first option when none matches), an empty password.
 * @param array<string, array{type: string, options: list<string>, mask: int}> $schema
 * @param array<string, mixed> $row
 * @return array<string, string|int>
 */
function resurrection_user_editor_displayed(array $schema, array $row): array {
    $shown = [];
    foreach ($schema as $key => $field) {
        $value = $row[$key] ?? null;
        $shown[$key] = match ($field['type']) {
            'password' => '',
            'bool' => $value == 1 ? '1' : '0',
            'bitfield' => (int)$value,
            'enum' => (static function () use ($field, $value): string {
                $selected = $field['options'][0] ?? '';
                foreach ($field['options'] as $option) if ($value !== null && $value == $option) $selected = $option;
                return $selected;
            })(),
            default => $key === 'name' ? get_player_basename($row) : (string)$value,
        };
    }
    return $shown;
}

/**
 * The stored values the edit form was built from. The form's intent is bound to them.
 * @param array<string, array{type: string, options: list<string>, mask: int}> $schema
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function resurrection_user_editor_snapshot(array $schema, array $row): array {
    $snapshot = ['acctid' => (string)$row['acctid']];
    foreach ($schema as $key => $field) if (array_key_exists($key, $row)) $snapshot[$key] = $row[$key] === null ? null : (string)$row[$key];
    return $snapshot;
}

/** @param array<string, mixed> $snapshot */
function resurrection_user_editor_context(array $snapshot): string {
    return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * 1.1.2's `returnpetition`: a petition ID carried through the editor's links. Only a positive integer.
 */
function resurrection_user_editor_petition(mixed $value): string {
    return is_string($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', $value) && (int)$value <= 4294967295 ? $value : '';
}

/**
 * The issued edit form: its intent and the snapshot it was built from, kept in the editor's session.
 * @param array<string, mixed> $snapshot
 */
function resurrection_user_editor_fields(int $id, array $snapshot): string {
    $_SESSION['user_editor_snapshots'][$id] = $snapshot;
    return resurrection_action_fields('user-edit-' . $id, resurrection_user_editor_context($snapshot));
}

/**
 * How a save that failed ends. A stale form is a DomainException: a field the editor changed holds another value than
 * the form showed, the account is gone, or the editor's own account changed under the lock. It is refused with status
 * 409, as before, but in the game's frame, saying what changed and offering the way back to the account, so the editor
 * is not left on a bare line of text (maintenance task 92, issue #106). Anything else ends the way
 * resurrection_admin_failure() ends it, with a 400, 404 or 500.
 * @param array<array-key, mixed> $userinfo
 */
function resurrection_user_editor_failure(Throwable $error, int $userid, array $userinfo): never {
    if (!$error instanceof DomainException) resurrection_admin_failure($error, 'the user editor');
    $again = ' ' . translate_inline('Open the account again and make the change again.');
    $way = [translate_inline('Back to the account'), "staff/user.php?op=edit&userid=$userid" . ($GLOBALS['returnpetition'] ?? '')];
    $message = $error->getMessage();
    if (preg_match('/\AField changed underneath: ([A-Za-z0-9_]+)\z/', $message, $found) === 1) {
        $declaration = $userinfo[$found[1]] ?? $found[1];
        if (is_array($declaration)) $declaration = $declaration[0];
        $label = trim(strip_tags(html_entity_decode(explode(',', (string)$declaration)[0], ENT_QUOTES, 'UTF-8')));
        $words = sprintf(translate_inline('%s changed after you opened this account, so nothing was saved.'), $label !== '' ? $label : $found[1]) . $again;
    } elseif ($message === 'Account removed') {
        $words = translate_inline('This account no longer exists, so nothing was saved.');
        $way = [translate_inline('Return to Accounts'), 'staff/user.php'];
    } elseif (str_starts_with($message, 'Player state changed')) {
        $words = translate_inline('Your own account changed while this page was open, so nothing was saved.') . $again;
    } else {
        $words = translate_inline('This changed while the page was open, so nothing was saved.') . $again;
    }
    resurrection_refuse_page(409, 'This changed. Reload the user editor before acting.', 'Accounts', $words, $way);
}

/**
 * Save the edit form. Only the fields the editor changed from what the form showed are written; a
 * field the editor changed that changed underneath since the form was shown refuses the whole save.
 * Validation precedes every write; the account update, its debug log rows and the editor's own session
 * commit together.
 * @param array<array-key, mixed> $userinfo
 */
function resurrection_user_editor_save(int $userid, array $userinfo): void {
    global $session;
    $schema = resurrection_user_editor_schema($userinfo);
    try {
        foreach (array_keys($_POST) as $key) {
            if (!isset($schema[$key]) && !in_array($key, ['csrf_token', 'action_token', 'showFormTabIndex'], true)) throw new InvalidArgumentException('Unexpected field.');
        }
        $columns = resurrection_user_editor_columns();
        $values = [];
        foreach ($schema as $key => $field) {
            if (!array_key_exists($key, $_POST)) continue;
            $values[$key] = $field['type'] === 'bitfield' ? resurrection_user_editor_bits($_POST[$key])
                : resurrection_user_editor_value($field, $columns[$key] ?? null, $_POST[$key]);
            // The new day takes these up to 999999999 (lib/newday_daily.php), so no more is stored.
            if (in_array($key, ['mysticskill', 'mysticuses'], true) && $values[$key] > 999999999) throw new InvalidArgumentException('Number out of range.');
        }
        if (resurrection_admin_account($userid, 'acctid') === null) throw new OutOfBoundsException('Account not found.');
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor'); }
    $snapshot = $_SESSION['user_editor_snapshots'][$userid] ?? null;
    if (!is_array($snapshot)) resurrection_refuse_action(409, 'Expired or repeated action.');
    resurrection_consume_action('user-edit-' . $userid, resurrection_user_editor_context($snapshot));
    unset($_SESSION['user_editor_snapshots'][$userid]);
    $shown = resurrection_user_editor_displayed($schema, $snapshot);
    try {
        $updates = resurrection_admin_mutation(function () use ($userid, $snapshot, $shown, $values, $columns) {
            global $session;
            $rows = db_query('SELECT * FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$userid]);
            if (count($rows) !== 1) throw new DomainException('Account removed.');
            $oldvalues = $rows[0];
            $sql = ''; $parameters = []; $updates = 0;
            // A field the editor changed must still hold what the form showed.
            $changed = static function (string $key) use ($oldvalues, $snapshot) {
                $current = $oldvalues[$key] === null ? null : (string)$oldvalues[$key];
                if ($current !== ($snapshot[$key] ?? null)) throw new DomainException('Field changed underneath: ' . $key);
            };
            // Whether this save changes a field from what the form showed (the Ironman fields are edited in their own right).
            $edited = static fn (string $key): bool => array_key_exists($key, $values) && (string)$values[$key] !== (string)($shown[$key] ?? '');
            foreach ($values as $key => $val) {
                if ($key == "newpassword") {
                    if ($val > "") {
                        $sql .= 'password=?,authversion=authversion+1,';
                        $parameters[] = \Resurrection\Security\Passwords::hash($val);
                        $updates++;
                        output("Password value has been updated.`n");
                        debuglog("Administrator changed account password", $userid);
                    }
                } elseif ($key == "superuser") {
                    if (resurrection_user_editor_superuser(resurrection_user_editor_keep_hidden($val, (int)$snapshot['superuser']), (int)$snapshot['superuser'], (int)$session['user']['superuser']) === (int)$snapshot['superuser']) continue;
                    $changed($key);
                    $value = resurrection_user_editor_superuser(resurrection_user_editor_keep_hidden($val, (int)$oldvalues['superuser']), (int)$oldvalues['superuser'], (int)$session['user']['superuser']);
                    $sql .= db_identifier($key) . '=?,'; $parameters[] = $value;
                    $updates++;
                    output("Superuser values have changed.`n");
                    if ($session['user']['acctid'] == $userid) {
                        $session['user']['superuser'] = $value;
                    }
                    debuglog($session['user']['name'] . "`0 changed superuser to " . show_bitfield($value), $userid);
                    debug("superuser has changed to $value");
                } elseif ((string)$val === (string)$shown[$key]) {
                    // Unchanged from what the form showed: the stored value stays, even if it changed since.
                } elseif ($key == "name") {
                    $changed($key);
                    $updates++;
                    $tmp = sanitize_colorname(getsetting("spaceinname", 0), $val, true);
                    $tmp = preg_replace("/[`][cHw]/", "", $tmp);
                    $tmp = sanitize_html($tmp);
                    if ($tmp != $val) {
                        output("`\$Illegal characters removed from player name!`0`n");
                    }
                    if (soap($tmp) != ($tmp)) {
                        output("`^The new name doesn't pass the bad word filter!`0");
                    }
                    $newname = change_player_name($tmp, $oldvalues);
                    $sql .= db_identifier($key) . '=?,'; $parameters[] = $newname;
                    output("Changed player name to %s`0`n", $newname);
                    debuglog($session['user']['name'] . "`0 changed player name to $newname`0", $userid);
                    $oldvalues['name'] = $newname;
                    if ($session['user']['acctid'] == $userid) {
                        $session['user']['name'] = $newname;
                    }
                } elseif ($key == "title" || $key == "ctitle") {
                    $changed($key);
                    $updates++;
                    $tmp = sanitize_colorname(true, $val, true);
                    $tmp = preg_replace("/[`][cHw]/", "", $tmp);
                    $tmp = sanitize_html($tmp);
                    if ($tmp != $val) {
                        output($key == "title" ? "`\$Illegal characters removed from player title!`0`n" : "`\$Illegal characters removed from custom title!`0`n");
                    }
                    if (soap($tmp) != ($tmp)) {
                        output($key == "title" ? "`^The new title doesn't pass the bad word filter!`0" : "`^The new custom title doesn't pass the bad word filter!`0");
                    }
                    $newname = $key == "title" ? change_player_title($tmp, $oldvalues) : change_player_ctitle($tmp, $oldvalues);
                    $sql .= db_identifier($key) . '=?,'; $parameters[] = $val;
                    output($key == "title" ? "Changed player title from %s`0 to %s`0`n" : "Changed player ctitle from %s`0 to %s`0`n", $oldvalues[$key], $tmp);
                    $oldvalues[$key] = $tmp;
                    if ($newname != $oldvalues['name']) {
                        $sql .= 'name=?,'; $parameters[] = $newname;
                        output($key == "title" ? "Changed player name to %s`0 due to changed dragonkill title`n" : "Changed player name to %s`0 due to changed custom title`n", $newname);
                        debuglog($session['user']['name'] . "`0 changed player name to $newname`0 due to " . ($key == "title" ? "changed dragonkill title" : "changed custom title"), $userid);
                        $oldvalues['name'] = $newname;
                        if ($session['user']['acctid'] == $userid) {
                            $session['user']['name'] = $newname;
                        }
                    }
                    if ($session['user']['acctid'] == $userid) {
                        $session['user'][$key] = $tmp;
                    }
                } elseif (array_key_exists($key, $oldvalues)) {
                    $changed($key);
                    $sql .= db_identifier($key) . '=?,'; $parameters[] = $val;
                    $updates++;
                    output("%s has changed to %s.`n", $key, $val);
                    debuglog($session['user']['name'] . "`0 changed $key to $val", $userid);
                    if ($session['user']['acctid'] == $userid) {
                        $session['user'][$key] = $val;
                    }
                    // Ironman mode (Maintenance task 151, issue #41): raising the hitpoints of a dead character brings it back, so its
                    // alive goes with them (the next request would work it out from the hitpoints, but an Ironman's rule reads the stored
                    // alive), and raising those of an Ironman whose death is holding it is the staff's way of lifting the hold, which would
                    // put them back to 0 (lib/ironman.php) if it stayed.
                    if ($key === 'hitpoints' && (int)$val > 0 && array_key_exists('alive', $oldvalues) && (int)$oldvalues['alive'] === 0) {
                        $sql .= 'alive=1,';
                        if ($session['user']['acctid'] == $userid) $session['user']['alive'] = 1;
                    }
                    if ($key === 'hitpoints' && (int)$val > 0 && (int)($oldvalues['ironmandead'] ?? 0) === 1
                            && !$edited('ironmandead') && !$edited('ironmandays')) {
                        $sql .= 'ironmandead=0,ironmandays=0,';
                        output("The Ironman hold on this character is lifted.`n");
                        debuglog($session['user']['name'] . "`0 lifted the Ironman hold by raising the hitpoints", $userid);
                        if ($session['user']['acctid'] == $userid) {
                            $session['user']['ironmandead'] = 0;
                            $session['user']['ironmandays'] = 0;
                        }
                    }
                }
            }
            $name = $oldvalues['name'];
            if (mb_strlen((string)$name, 'UTF-8') > (int)($columns['name']['length'] ?? 0)) throw new InvalidArgumentException('Name too long.');
            if ($updates > 0) {
                $parameters[] = $userid;
                db_query('UPDATE ' . db_prefix('accounts') . ' SET ' . substr($sql, 0, -1) . ' WHERE acctid=?', true, $parameters);
            }
            return $updates;
        }, $userid);
    } catch (Throwable $error) { resurrection_user_editor_failure($error, $userid, $userinfo); }
    if ($updates > 0) {
        if ((int)$session['user']['acctid'] === $userid) {
            $rows = db_query('SELECT authversion FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$userid]);
            $_SESSION['auth_version'] = (int)db_fetch_assoc($rows)['authversion'];
            resurrection_rotate_session();
        }
        output("%s fields in the user's record were updated.", $updates);
    } else {
        output("No fields were changed in the user's record.");
    }
}

/**
 * The list's Del form is bound to the account it was shown for.
 * @param array<string, mixed> $row
 */
function resurrection_user_delete_context(array $row): string {
    return hash('sha256', json_encode(['del', (string)$row['acctid'], (string)$row['login']], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** @param array<string, mixed> $row */
function resurrection_user_special_context(array $row): string {
    return hash('sha256', json_encode(['special', (string)$row['acctid'], (string)$row['login'], $row['lasthit'], (string)$row['emailvalidation']], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * Grant New Day, Fix Broken Navs or Allow sign-in without confirmation (1.1.2's Mark Email As Valid): the 1.1.2
 * writes, bound to the account state the buttons were shown with, in one locked transaction.
 */
function resurrection_user_special(int $userid, string $returnpetition = ''): void {
    global $session;
    try {
        $actions = array_values(array_intersect(array_keys($_POST), ['newday', 'fixnavs', 'clearvalidation']));
        if (count($actions) !== 1 || !is_string($_POST[$actions[0]]) || $_POST[$actions[0]] === '') throw new InvalidArgumentException('Choose one action.');
        resurrection_admin_fields([...$actions, 'confirmed']);
        $row = resurrection_admin_account($userid, 'acctid,login,name,lasthit,emailvalidation');
        if ($row === null) throw new OutOfBoundsException('Account not found.');
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor'); }
    resurrection_consume_action('user-special-' . $userid, resurrection_user_special_context($row));
    // Maintenance task 20: each of the three asks on a page from the server first (1.1.2 acted on the press; task 15
    // asked for the third only in the browser). The question carries the same intent, issued again.
    require_once __DIR__ . '/admin_table.php';
    $questions = [
        'newday' => [translate_inline('Grant this account a new day?'), [translate_inline('Its next page starts a new game day: its turns, its daily events and its buffs reset, as at any new day.'),
            translate_inline('It cannot be taken back: the day it had left is gone.')], translate_inline('Grant New Day')],
        'fixnavs' => [translate_inline("Fix this account's navigation?"), [translate_inline('Its saved navigation, the page it was on and any special event it was in are cleared. An event in progress is lost.'),
            translate_inline('It cannot be taken back.')], translate_inline('Fix Broken Navs')],
        'clearvalidation' => [translate_inline('Let this account sign in without confirming its email address?'), [translate_inline('It can sign in without following its confirmation mail.'),
            translate_inline('The address is not marked confirmed, so notices are still not sent to it. The user editor cannot make the account wait for its confirmation again.')], translate_inline('Allow sign-in without confirmation')],
    ];
    [$question, $lines, $button] = $questions[$actions[0]];
    resurrection_staff_question("staff/user.php?op=special&userid=$userid$returnpetition", 'Accounts', $question,
        sprintf_translate('%s (login %s)', full_sanitize((string)$row['name']), (string)$row['login']), $lines, $button,
        "staff/user.php?op=edit&userid=$userid$returnpetition", ['user-special-' . $userid, resurrection_user_special_context($row)], [$actions[0] => (string)$_POST[$actions[0]]]);
    try {
        resurrection_admin_mutation(function () use ($userid, $row, $actions) {
            global $session;
            $locked = db_query('SELECT acctid,login,lasthit,emailvalidation FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$userid]);
            if (count($locked) !== 1 || resurrection_user_special_context($locked[0]) !== resurrection_user_special_context($row)) throw new DomainException('Account changed.');
            $self = (int)$session['user']['acctid'] === $userid;
            if ($actions[0] === 'newday') {
                // 1.1.2 wrote the zero date, which strict SQL refuses; NULL is the accepted "no last hit".
                db_query('UPDATE ' . db_prefix('accounts') . ' SET lasthit=NULL WHERE acctid=?', true, [$userid]);
                if ($self) $session['user']['lasthit'] = null;
            } elseif ($actions[0] === 'fixnavs') {
                db_query("UPDATE " . db_prefix('accounts') . " SET allowednavs='', restorepage='', specialinc='' WHERE acctid=?", true, [$userid]);
                db_query('DELETE FROM ' . db_prefix('accounts_output') . ' WHERE acctid=?', true, [$userid]);
                if ($self) { $session['user']['restorepage'] = ''; $session['user']['specialinc'] = ''; }
            } else {
                db_query("UPDATE " . db_prefix('accounts') . " SET emailvalidation='' WHERE acctid=?", true, [$userid]);
                if ($self) $session['user']['emailvalidation'] = '';
            }
        }, $userid);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor'); }
}

/**
 * A module's declared user preferences. Undeclared preferences cannot be written; a declaration without
 * a typed parser fails closed.
 * @return array{schema: array<string, array<string, mixed>>, values: array<string, string>}
 */
function resurrection_user_module_state(string $module, int $userid, bool $lock = false): array {
    require_once __DIR__ . '/typed_editor.php';
    if ($lock && !db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=? FOR UPDATE', true, [$module])) throw new DomainException('Module removed.');
    $info = resurrection_editor_module($module);
    $schema = \Resurrection\Http\SettingDescriptor::declare($info['prefs'] ?? []);
    if (!$schema) throw new DomainException('Undeclared user preferences.');
    $values = [];
    foreach (db_query('SELECT setting,value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=? ORDER BY setting' . ($lock ? ' FOR UPDATE' : ''), true, [$module, $userid]) as $row) $values[$row['setting']] = $row['value'];
    return ['schema' => $schema, 'values' => $values];
}

/** @param array{schema: array<string, array<string, mixed>>, values: array<string, string>} $state */
function resurrection_user_module_context(int $userid, array $state): string {
    return hash('sha256', $userid . ':' . resurrection_editor_context($state['schema'], $state['values']));
}

/** The module preference form's intent, bound to the account and the module's stored preferences. */
function resurrection_user_module_fields(string $module, int $userid): string {
    try { $state = resurrection_user_module_state($module, $userid); }
    catch (DomainException $error) { return resurrection_csrf_field(); }
    return resurrection_action_fields('user-module-' . $userid . '-' . $module, resurrection_user_module_context($userid, $state));
}

/**
 * Save a module's user preferences: installed modules and declared, typed preferences only. The
 * `validateprefs` hook still sees the posted preferences and can refuse them.
 */
function resurrection_user_module_save(string $module, int $userid): void {
    try {
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module)) throw new InvalidArgumentException('Invalid module.');
        if (resurrection_admin_account($userid, 'acctid') === null) throw new OutOfBoundsException('Account not found.');
        $state = resurrection_user_module_state($module, $userid);
        $post = $_POST;
        unset($post['showFormTabIndex']);
        $patch = \Resurrection\Http\SettingDescriptor::patch($state['schema'], $post);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor'); }
    resurrection_consume_action('user-module-' . $userid . '-' . $module, resurrection_user_module_context($userid, $state));
    $post = modulehook("validateprefs", $patch, true, $module);
    if (isset($post['validation_error']) && $post['validation_error']) {
        tlschema("module-$module");
        $post['validation_error'] = translate_inline($post['validation_error']);
        tlschema();
        output("Unable to change settings: `\$%s`0", $post['validation_error']);
        return;
    }
    try {
        // The hook may adjust declared values; it cannot add an undeclared or untyped one.
        $post = \Resurrection\Http\SettingDescriptor::patch($state['schema'], $post);
        resurrection_admin_mutation(function () use ($module, $userid, $state, $post) {
            $locked = resurrection_user_module_state($module, $userid, true);
            if (resurrection_user_module_context($userid, $locked) !== resurrection_user_module_context($userid, $state)) throw new DomainException('Preferences changed.');
            foreach ($post as $key => $val) {
                db_query('REPLACE INTO ' . db_prefix('module_userprefs') . ' (modulename,userid,setting,value) VALUES (?,?,?,?)', true, [$module, $userid, $key, $val]);
                output("Setting %s to %s`n", $key, $val);
            }
        }, $userid);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor'); }
    unset($GLOBALS['module_prefs'][$userid][$module]);
    output("`^Preferences for module %s saved.`n", $module);
}
