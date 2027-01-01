<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/** The supported fresh-install path. Never modifies an existing database. */
require_once __DIR__ . '/../../src/Security/Passwords.php';
require_once __DIR__ . '/../../src/Installation/InstallRefused.php';
require_once __DIR__ . '/../all_tables.php';
require_once __DIR__ . '/../tabledescriptor.php';
require_once __DIR__ . '/../accounts.php';
require_once __DIR__ . '/bundled_modules.php';
require_once __DIR__ . '/../upgrade.php';

/** The install's advisory lock for this database. The upgrade command takes it too (lib/upgrade.php). */
function resurrection_install_lock_name(): string {
    $database = $GLOBALS['dbinfo']['connection']->query('SELECT DATABASE()')->fetchColumn();
    return 'resurrection-install-' . substr(hash('sha256', (string)$database), 0, 32);
}

/**
 * The install's marker while it runs in parts (maintenance task 74, issue #101): "partial:<n>", n the parts of the plan
 * done (resurrection_install_plan()); "complete" once the last part committed.
 */
const RESURRECTION_INSTALL_PARTIAL = 'partial:';

/**
 * What a stopped install needs to finish, kept in its settings until the last part deletes them: the first
 * administrator's login, email and password hash (never the password), and the modules to activate.
 */
const RESURRECTION_INSTALL_PENDING = ['install_login', 'install_email', 'install_hash', 'install_modules'];

/**
 * The database's install state: empty, installed, partial (an install running in parts, or stopped partway, that
 * resurrection_install_continue() finishes), unsupported-1.1.2, or populated (anything else).
 */
function resurrection_install_state(): string {
    $tables = db_query('SHOW TABLES');
    if (db_num_rows($tables) === 0) { return 'empty'; }
    if (db_table_exists(db_prefix('settings'))) {
        $columns = array_column(db_query('SHOW COLUMNS FROM ' . db_identifier(db_prefix('settings'))), 'Field');
        if (!in_array('setting', $columns, true) || !in_array('value', $columns, true)) { return 'populated'; }
        // An install stopped between its first act, making the settings table, and writing its marker into it.
        if (db_num_rows($tables) === 1 && (int)db_query('SELECT COUNT(*) AS n FROM ' . db_identifier(db_prefix('settings')))[0]['n'] === 0) { return 'empty'; }
        $result = db_query('SELECT setting,value FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting IN (?,?)', false, ['resurrection_install', 'installer_version']);
        $state = array_column($result, 'value', 'setting');
        if (($state['resurrection_install'] ?? '') === 'complete') { return 'installed'; }
        if (preg_match('/\A' . preg_quote(RESURRECTION_INSTALL_PARTIAL, '/') . '[0-9]{1,6}\z/', (string)($state['resurrection_install'] ?? '')) === 1) { return 'partial'; }
        if (isset($state['installer_version']) && str_starts_with($state['installer_version'], '1.') && db_table_exists(db_prefix('accounts'))) {
            $columns = array_column(db_query('SHOW COLUMNS FROM ' . db_identifier(db_prefix('accounts'))), 'Field');
            if (!array_diff(['acctid', 'login', 'password'], $columns)) { return 'unsupported-1.1.2'; }
        }
    }
    return 'populated';
}

/** Refuse an install into a database that is not empty, with the reason; nothing has been changed. */
function resurrection_refuse_install_state(string $state): void {
    if ($state === 'empty') { return; }
    throw new \Resurrection\Installation\InstallRefused(match ($state) {
        'installed' => 'Installation is complete. Fresh installation is locked. Nothing was changed.',
        'partial' => 'An install into this database stopped partway. Continue it: open setup.php again, or run php scripts/install.php --continue. Nothing was changed.',
        // No 1.1.2 game is upgraded or migrated (ROADMAP.md, Phase 4 decisions).
        'unsupported-1.1.2' => 'This database holds a Legend of the Green Dragon 1.1.2 game, which is unsupported: Legend of the Green Dragon: Enhanced does not upgrade or migrate a 1.1.2 database. The only path is a fresh install into an empty database. Nothing was changed.',
        default => 'The database is not empty. A fresh install needs an empty database. Nothing was changed.',
    });
}

/**
 * The modules an install choice activates: "recommended" (the default of scripts/install.php) or "none".
 * @return list<string>
 */
function resurrection_install_module_plan(string $choice): array {
    return match ($choice) {
        'recommended' => resurrection_recommended_modules(),
        'none' => [],
        default => throw new \Resurrection\Installation\InstallRefused('Unknown module choice. Use --modules=recommended or --modules=none.'),
    };
}

/**
 * Account mail's two tables (Phase 6 task 13a; docs/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md, section 7): every
 * token, hashed, and the log the limits count. upgrades/0001-account-mail.php holds its own literal copy, because a
 * step on main never changes.
 * @return array<string, array<string, array<string, mixed>>>
 */
function resurrection_account_mail_schema(): array {
    return [
        'account_tokens' => [
            'tokenid' => ['name' => 'tokenid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'],
            'acctid' => ['name' => 'acctid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'purpose' => ['name' => 'purpose', 'type' => 'varchar(16)', 'default' => ''],
            'tokenhash' => ['name' => 'tokenhash', 'type' => 'char(64)', 'default' => ''],
            'address' => ['name' => 'address', 'type' => 'varchar(128)', 'default' => ''],
            'authversion' => ['name' => 'authversion', 'type' => 'int unsigned', 'default' => '0'],
            'created' => ['name' => 'created', 'type' => 'datetime'],
            'expires' => ['name' => 'expires', 'type' => 'datetime'],
            'opened' => ['name' => 'opened', 'type' => 'tinyint(4) unsigned', 'default' => '0'],
            'used' => ['name' => 'used', 'type' => 'datetime', 'null' => true],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'tokenid'],
            'key-tokenhash' => ['name' => 'tokenhash', 'type' => 'unique key', 'columns' => 'tokenhash'],
            'key-account' => ['name' => 'account', 'type' => 'key', 'columns' => 'acctid,purpose'],
            'key-expires' => ['name' => 'expires', 'type' => 'key', 'columns' => 'expires'],
        ],
        'account_mail_log' => [
            'eventid' => ['name' => 'eventid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'],
            'date' => ['name' => 'date', 'type' => 'datetime'],
            'purpose' => ['name' => 'purpose', 'type' => 'varchar(16)', 'default' => ''],
            'acctid' => ['name' => 'acctid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'addresskey' => ['name' => 'addresskey', 'type' => 'char(64)', 'default' => ''],
            'requesterkey' => ['name' => 'requesterkey', 'type' => 'varchar(40)', 'default' => ''],
            'result' => ['name' => 'result', 'type' => 'varchar(16)', 'default' => ''],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'eventid'],
            'key-date' => ['name' => 'date', 'type' => 'key', 'columns' => 'date'],
            'key-account' => ['name' => 'account', 'type' => 'key', 'columns' => 'purpose,acctid,date'],
            'key-address' => ['name' => 'address', 'type' => 'key', 'columns' => 'addresskey,date'],
            'key-requester' => ['name' => 'requester', 'type' => 'key', 'columns' => 'requesterkey,date'],
        ],
    ];
}

/** @return array<string, array<string, array<string, mixed>>> */
function resurrection_fresh_schema(): array {
    $tables = get_all_tables();
    foreach ($tables as $table => &$columns) {
        unset($columns['RequireMyISAM']);
        foreach ($columns as $name => &$column) {
            if (str_contains($column['type'], 'key')) { continue; }
            if (in_array($column['type'], ['date', 'datetime'], true)) {
                // Dates mean "not yet" when NULL. News dates are part of a PK,
                // so every news insertion must supply its actual publication date.
                if (str_starts_with($column['default'] ?? '', '0000-')) {
                    unset($column['default']);
                    if ($table !== 'news' || $name !== 'newsdate') { $column['null'] = true; }
                }
            } elseif (!isset($column['default']) && !($column['null'] ?? false) && !isset($column['extra'])) {
                // Explicitly retain the historical empty-string/zero value semantics,
                // without depending on the database's permissive implicit defaults.
                $column['default'] = preg_match('/(?:int|double|float|decimal)/', $column['type']) ? '0' : '';
            }
        }
        unset($column);
    }
    unset($columns);
    $tables['accounts']['password']['type'] = 'varchar(255)';
    $tables['accounts']['authversion'] = ['name' => 'authversion', 'type' => 'int unsigned', 'default' => '0'];
    $tables['accounts']['lastnewday'] = ['name' => 'lastnewday', 'type' => 'varchar(10)', 'default' => ''];
    $tables['accounts']['key-login']['type'] = 'unique key';
    $tables['accounts']['superuser']['default'] = '0';
    // Account mail (Phase 6 task 13a, S11): the same objects as upgrades/0001-account-mail.php, which a fresh install
    // records as applied. UpgradeTest holds the two to the same schema.
    $tables['accounts']['emailverified'] = ['name' => 'emailverified', 'type' => 'varchar(128)', 'default' => ''];
    foreach (resurrection_account_mail_schema() as $table => $descriptor) { $tables[$table] = $descriptor; }
    // The forest event streak (Maintenance task 88, issue #36; lib/forest_event_streak.php): each account's searches since
    // its last forest event, the same column upgrades/0015-forest-event-streak.php adds, which a fresh install records as applied.
    $tables['accounts']['forestdry'] = ['name' => 'forestdry', 'type' => 'int unsigned', 'default' => '0'];
    // Ironman mode (Maintenance task 151, issue #41; lib/ironman.php): whether the character is an Ironman, whether its death is
    // still holding it among the dead, and how many new days it has spent dead, the same columns upgrades/0025-ironman-mode.php
    // adds, which a fresh install records as applied. The runs that ended are the ironman_runs table (lib/all_tables.php).
    $tables['accounts']['ironman'] = ['name' => 'ironman', 'type' => 'tinyint unsigned', 'default' => '0'];
    $tables['accounts']['ironmandead'] = ['name' => 'ironmandead', 'type' => 'tinyint unsigned', 'default' => '0'];
    $tables['accounts']['ironmandays'] = ['name' => 'ironmandays', 'type' => 'int unsigned', 'default' => '0'];
    // The inn's bard and lovers (Maintenance task 168, issue #281; lib/inn_bard.php, lib/inn_lovers.php): the songs a player has heard
    // from Seth today and whether they have seen their lover today, the same columns upgrades/0030-inn-bard-and-lovers.php adds,
    // which a fresh install records as applied. Both are columns the game had before 1.1.2, which the modules' installs migrated into
    // preferences.
    $tables['accounts']['seenbard'] = ['name' => 'seenbard', 'type' => 'int unsigned', 'default' => '0'];
    $tables['accounts']['seenlover'] = ['name' => 'seenlover', 'type' => 'tinyint unsigned', 'default' => '0'];
    // The mystical powers (Maintenance task 171, issue #281; lib/specialty_mystic.php): the skill and the uses a player has in the
    // specialty the game itself provides, the same columns upgrades/0031-mystical-powers-core.php adds, which a fresh install
    // records as applied. They were the preferences `skill` and `uses` of the module specialtymysticpower.
    $tables['accounts']['mysticskill'] = ['name' => 'mysticskill', 'type' => 'int unsigned', 'default' => '0'];
    $tables['accounts']['mysticuses'] = ['name' => 'mysticuses', 'type' => 'int unsigned', 'default' => '0'];
    // The mail limit (Maintenance task 4, J3; lib/abuse_limits.php) counts one sender's recent mail by this index, the
    // same one upgrades/0005-abuse-limits.php adds, which a fresh install records as applied.
    $tables['mail']['key-originator'] = ['name' => 'originator', 'type' => 'key', 'columns' => 'originator,sent'];
    // Resurrection's applied upgrade steps (lib/upgrade.php).
    $tables['upgrade_steps'] = resurrection_upgrade_ledger_descriptor();
    return $tables;
}

/**
 * The install's plan (maintenance task 74, issue #101): every part, in order. The settings table and the marker come
 * first, outside the plan (resurrection_fresh_install()). Each part either commits together with the marker that
 * counts it, or is safe to run again when an install stopped after it ran but before the marker counted it: a table
 * that exists is not made again, a module's rows are removed before it is installed again.
 *
 * @return list<array{0: string, 1: string}> [kind, what]: table, seed ("version|index"), settings, module, complete
 */
function resurrection_install_plan(): array {
    $plan = [];
    foreach (array_keys(resurrection_fresh_schema()) as $table) {
        if ($table !== 'settings') { $plan[] = ['table', $table]; }
    }
    // Only the statements' places count here. The seed reads villagename with getsetting(), which would save it
    // into an empty settings table and make the database look used: the plan lends it the default and takes it back.
    $had = isset($GLOBALS['settings']) && is_array($GLOBALS['settings']) && array_key_exists('villagename', $GLOBALS['settings']);
    if (!$had) { $GLOBALS['settings']['villagename'] = LOCATION_FIELDS; }
    try {
        $seed = resurrection_install_seed();
    } finally {
        if (!$had) { unset($GLOBALS['settings']['villagename']); }
    }
    foreach ($seed as $version => $statements) {
        foreach ($statements as $index => $sql) {
            if (!str_starts_with($sql, '1|')) { $plan[] = ['seed', $version . '|' . $index]; }
        }
    }
    $plan[] = ['settings', ''];
    foreach (resurrection_bundled_modules() as $module) { $plan[] = ['module', $module]; }
    $plan[] = ['complete', ''];
    return $plan;
}

/**
 * The preserved chronological fresh seed (1.1.2's installer statements), including its final oldcreatureexp cleanup.
 * Never an upgrade mechanism.
 *
 * @return array<string, array<int, string>>
 */
function resurrection_install_seed(): array {
    $statements = require __DIR__ . '/installer_sqlstatements.php';
    if (!$statements) { throw new RuntimeException('Fresh seed data is missing.'); }
    return $statements;
}

/**
 * Start a fresh install into an empty database and run it, all of it (the command) or as many parts as the budget
 * allows (the web setup page). A partial result names the parts done; resurrection_install_continue() runs the rest,
 * in this request or a later one, after any stop.
 *
 * @param list<string> $activate installed bundled modules to activate (resurrection_install_module_plan())
 * @param float|null $budget seconds this call may spend before it stops between two parts; null for no limit
 * @return array{tables: int, modules_installed: int, modules_active: int, administrator: int, state: string}|array{state: string, done: int, total: int}
 */
function resurrection_fresh_install(string $login, #[\SensitiveParameter] string $password, string $email, array $activate, ?float $budget = null): array {
    $started = microtime(true);
    // Validate credentials and the module plan before any DDL, without logging them.
    resurrection_validate_account($login, $email);
    if (array_diff($activate, resurrection_bundled_modules()) || count(array_unique($activate)) !== count($activate)) {
        throw new InvalidArgumentException('Only bundled modules, each once, can be activated.');
    }
    $hash = \Resurrection\Security\Passwords::hash($password);
    return resurrection_install_locked(static function () use ($login, $email, $hash, $activate, $started, $budget): array {
        resurrection_refuse_install_state(resurrection_install_state());
        // The settings table and the marker first: from here on the database says it holds an install in parts.
        $GLOBALS['fresh_install_phase'] = 'schema:settings';
        if (!db_table_exists(db_prefix('settings'))) {
            db_query(table_create_from_descriptor(db_prefix('settings'), resurrection_fresh_schema()['settings']));
        }
        $db = $GLOBALS['dbinfo']['connection'];
        $db->beginTransaction();
        // The plan is kept in a settings value (255 characters): the recommended set as one word, since its names no longer
        // fit there once the game bundled a module more (task 115). Any other plan is kept as its comma list.
        $plan = $activate === resurrection_recommended_modules() ? 'recommended' : implode(',', $activate);
        $values = [RESURRECTION_INSTALL_PARTIAL . '0', $login, $email, $hash, $plan];
        foreach (array_merge(['resurrection_install'], RESURRECTION_INSTALL_PENDING) as $index => $setting) {
            db_query('INSERT INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,?)', true, [$setting, $values[$index]]);
        }
        $db->commit();
        return resurrection_install_parts($started, $budget);
    });
}

/**
 * Continue an install that runs in parts or stopped partway, from its last counted part: all of it (the command's
 * --continue) or as many parts as the budget allows (the web setup page). Refused unless the database holds one.
 *
 * @param float|null $budget seconds this call may spend before it stops between two parts; null for no limit
 * @return array{tables: int, modules_installed: int, modules_active: int, administrator: int, state: string}|array{state: string, done: int, total: int}
 */
function resurrection_install_continue(?float $budget = null): array {
    $started = microtime(true);
    return resurrection_install_locked(static function () use ($started, $budget): array {
        $state = resurrection_install_state();
        if ($state !== 'partial') {
            throw new \Resurrection\Installation\InstallRefused($state === 'empty'
                ? 'There is no install to continue: the database is empty. Install the game. Nothing was changed.'
                : 'There is no stopped install to continue in this database. Nothing was changed.');
        }
        return resurrection_install_parts($started, $budget);
    });
}

/**
 * Run $work under the install's advisory lock, in strict SQL mode; an open transaction is rolled back and the lock
 * released whatever happens.
 *
 * @template T
 * @param callable(): T $work
 * @return T
 */
function resurrection_install_locked(callable $work): mixed {
    // The steps that exist now are part of this install's schema; a step file that cannot be read refuses it first.
    \Resurrection\Upgrade\StepCatalog::ids(resurrection_upgrade_steps_directory());
    $db = $GLOBALS['dbinfo']['connection'];
    $lock = resurrection_install_lock_name();
    $result = db_query('SELECT GET_LOCK(?, 0) AS acquired', true, [$lock]);
    if (db_fetch_assoc($result)['acquired'] !== '1') { throw new RuntimeException('Another installation is in progress.'); }
    try {
        $result = db_query('SELECT @@sql_mode AS modes');
        $modes = db_fetch_assoc($result)['modes'];
        if (!str_contains($modes, 'STRICT_TRANS_TABLES') && !str_contains($modes, 'STRICT_ALL_TABLES')) {
            throw new RuntimeException('Strict SQL mode is required.');
        }
        return $work();
    } finally {
        if ($db->inTransaction()) { $db->rollBack(); }
        db_query('SELECT RELEASE_LOCK(?)', false, [$lock]);
    }
}

/** Count $done parts of the plan as done: the marker, in the caller's transaction when it has one. */
function resurrection_install_count(int $done): void {
    db_query('UPDATE ' . db_prefix('settings') . ' SET value=? WHERE setting=?', true, [RESURRECTION_INSTALL_PARTIAL . $done, 'resurrection_install']);
}

/**
 * The parts not done yet, from the marker, until the plan is done or the budget is spent. It stops only between two
 * parts and only after one ran in this call, so every call makes progress.
 *
 * @return array{tables: int, modules_installed: int, modules_active: int, administrator: int, state: string}|array{state: string, done: int, total: int}
 */
function resurrection_install_parts(float $started, ?float $budget): array {
    if ($budget !== null && !($budget >= 0)) { throw new InvalidArgumentException('The install budget must be zero or more seconds.'); }
    $db = $GLOBALS['dbinfo']['connection'];
    $GLOBALS['settings'] = null;
    $stored = array_column(db_query('SELECT setting,value FROM ' . db_prefix('settings') . ' WHERE setting IN (?,?,?,?,?)', true,
        array_merge(['resurrection_install'], RESURRECTION_INSTALL_PENDING)), 'value', 'setting');
    $done = (int)substr((string)$stored['resurrection_install'], strlen(RESURRECTION_INSTALL_PARTIAL));
    $plan = resurrection_install_plan();
    $total = count($plan);
    if ($done > $total) { throw new RuntimeException('The install marker is past the plan.'); }
    $schema = resurrection_fresh_schema();
    $seed = resurrection_install_seed();
    $ran = 0;
    while ($done < $total) {
        if ($budget !== null && $ran > 0 && microtime(true) - $started >= $budget) {
            return ['state' => 'partial', 'done' => $done, 'total' => $total];
        }
        [$kind, $what] = $plan[$done];
        if ($kind === 'table') {
            $GLOBALS['fresh_install_phase'] = 'schema:' . $what;
            // A table this install made before it stopped is not made again (nothing has written to it yet).
            if (!db_table_exists(db_prefix($what))) { db_query(table_create_from_descriptor(db_prefix($what), $schema[$what])); }
            resurrection_install_count(++$done);
        } elseif ($kind === 'seed') {
            // The seed's data statements run in batches, each one transaction with the marker that counts it. Its few
            // table statements (DROP TABLE IF EXISTS, and the last ALTER) run alone and are safe to run again.
            $db->beginTransaction();
            $batch = 0;
            do {
                [$version, $index] = explode('|', $plan[$done][1], 2);
                $sql = $seed[$version][(int)$index];
                $GLOBALS['fresh_install_phase'] = 'seed:' . $version . ':' . $index;
                if (preg_match('/\A\s*(DROP|ALTER|CREATE)\s/i', $sql) === 1) {
                    if ($batch > 0) { break; }
                    $db->commit();
                    resurrection_install_seed_table_statement($sql);
                    resurrection_install_count(++$done);
                    $batch = -1;
                    break;
                }
                // A page shown between two parts may have saved a setting's default already (getsetting() saves what
                // it does not find): the seed's own settings rows replace it, as they would be in an install in one go.
                if (str_starts_with($sql, 'INSERT INTO ' . db_prefix('settings') . ' VALUES ')) { $sql = (string)preg_replace('/\AINSERT /', 'REPLACE ', $sql); }
                db_query($sql);
                $done++;
                $batch++;
            } while ($batch < 100 && $done < $total && $plan[$done][0] === 'seed'
                && ($budget === null || microtime(true) - $started < $budget));
            if ($batch > 0) {
                resurrection_install_count($done);
                $db->commit();
            }
        } elseif ($kind === 'settings') {
            $default_settings = require __DIR__ . '/installer_default_settings.php';
            if (!$default_settings) { throw new RuntimeException('Default settings are missing.'); }
            $GLOBALS['fresh_install_phase'] = 'settings';
            $db->beginTransaction();
            foreach ($default_settings as $name => $value) {
                db_query('INSERT IGNORE INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,?)', true, [$name, (string)$value]);
            }
            $GLOBALS['settings'] = null;
            savesetting('charset', 'UTF-8');
            // Maintenance task 11: the game ships in English only, so it offers English only (1.1.2 listed six languages
            // it has no translations for). upgrades/0008-game-settings-cleanup.php does the same for an install from before.
            savesetting('serverlanguages', 'en,English');
            // The install's secret for the signed form tokens of visitors who are not signed in (Maintenance task 2): 32
            // random bytes, hex, made for this install alone. upgrades/0004-anonymous-form-secret.php makes it for an
            // install from before. It is never shown, logged or kept in a page (lib/web_security.php reads it).
            $GLOBALS['fresh_install_phase'] = 'form secret';
            db_query('INSERT IGNORE INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,?)', true, ['anon_form_secret', bin2hex(random_bytes(32))]);
            resurrection_install_count(++$done);
            $db->commit();
        } elseif ($kind === 'module') {
            // Installed inactive, as every bundled module is until the last part activates the plan's. A module's own
            // install takes table locks, so it cannot share a transaction: its rows are removed first instead.
            resurrection_install_bundled_module($what);
            resurrection_install_count(++$done);
        } else {
            // The activations, the administrator, the applied steps and the completion marker commit together or not at
            // all: a failure leaves every module inactive and the install not complete.
            $activate = $stored['install_modules'] === '' ? [] : ($stored['install_modules'] === 'recommended'
                ? resurrection_recommended_modules() : explode(',', (string)$stored['install_modules']));
            if (array_diff($activate, resurrection_bundled_modules())) { throw new RuntimeException('Only bundled modules can be activated.'); }
            $db->beginTransaction();
            resurrection_activate_installed_modules($activate);
            $GLOBALS['fresh_install_phase'] = 'administrator';
            // 1.1.2's set (installer_stage_10.php) without the flags of the removed payment log, SQL console and source viewer.
            $admin = resurrection_insert_account((string)$stored['install_login'], (string)$stored['install_hash'], (string)$stored['install_email'], SU_MEGAUSER | SU_EDIT_MOUNTS | SU_EDIT_CREATURES |
                SU_EDIT_PETITIONS | SU_EDIT_COMMENTS | SU_EDIT_DONATIONS | SU_EDIT_USERS | SU_EDIT_CONFIG | SU_INFINITE_DAYS |
                SU_EDIT_EQUIPMENT | SU_DEVELOPER | SU_POST_MOTD | SU_MODERATE_CLANS | SU_EDIT_RIDDLES | SU_MANAGE_MODULES |
                SU_AUDIT_MODERATION | SU_NEVER_EXPIRE);
            // 1.1.2's installer_version setting is no longer written: it was the version shown, used as the install
            // marker. The completion marker and the applied steps are the database's state (lib/upgrade.php).
            foreach (\Resurrection\Upgrade\StepCatalog::ids(resurrection_upgrade_steps_directory()) as $step) { resurrection_upgrade_record($step); }
            db_query('DELETE FROM ' . db_prefix('settings') . ' WHERE setting IN (?,?,?,?)', true, RESURRECTION_INSTALL_PENDING);
            savesetting('resurrection_install', 'complete');
            $db->commit();
            $done++;
            $active = db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('modules') . ' WHERE active=1');
            return ['tables' => db_num_rows(db_query('SHOW TABLES')), 'modules_installed' => count(resurrection_bundled_modules()), 'modules_active' => (int)db_fetch_assoc($active)['n'], 'administrator' => $admin, 'state' => resurrection_install_state()];
        }
        $ran++;
    }
    throw new RuntimeException('The install plan ended without its last part.');
}

/**
 * One of the seed's table statements, safe to run again: DROP TABLE IF EXISTS as it is, and the seed's last statement,
 * ALTER TABLE creatures DROP oldcreatureexp, only while the column is there.
 */
function resurrection_install_seed_table_statement(string $sql): void {
    if (preg_match('/\A\s*DROP TABLE IF EXISTS\s/i', $sql) === 1) { db_query($sql); return; }
    if (preg_match('/\A\s*ALTER TABLE\s+(\S+)\s+DROP\s+(\w+)\s*;?\s*\z/i', $sql, $match) === 1 && $match[1] === db_prefix('creatures')) {
        $columns = array_column(db_query('SHOW COLUMNS FROM ' . db_identifier(db_prefix('creatures'))), 'Field');
        if (in_array($match[2], $columns, true)) { db_query($sql); }
        return;
    }
    throw new LogicException('The fresh seed has a table statement the install cannot run again safely.');
}
