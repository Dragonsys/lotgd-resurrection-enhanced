<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/** PDO transport behind the procedural LoGD database contract. */
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';

function db_connect($host, $user, $pass) {
    global $dbinfo;
    // Do not reuse a prior connection after an unsuccessful reconnect.
    $dbinfo['connection'] = null;
    $dbinfo['error'] = '';
    $dbinfo['error_code'] = 0;
    $dbinfo['affected_rows'] = 0;
    if (!is_string($host) || !preg_match('/\A([a-zA-Z0-9_.-]+)(?::([0-9]{1,5}))?\z/', $host, $match)) {
        $dbinfo['error'] = 'Invalid database host. Use a hostname with an optional TCP port.';
        return false;
    }
    $port = isset($match[2]) ? (int) $match[2] : 3306;
    if ($port < 1 || $port > 65535) {
        $dbinfo['error'] = 'Invalid database port.';
        return false;
    }
    try {
        $dbinfo['connection'] = new PDO('mysql:host=' . $match[1] . ';port=' . $port . ';charset=utf8mb4', $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => true,
            \Pdo\Mysql::ATTR_MULTI_STATEMENTS => false,
        ]);
        // Strengthen each application connection while retaining server-specific modes.
        $modes = explode(',', (string)$dbinfo['connection']->query('SELECT @@SESSION.sql_mode')->fetchColumn());
        $modes = array_unique([...$modes, 'STRICT_TRANS_TABLES', 'NO_ZERO_DATE', 'NO_ZERO_IN_DATE', 'ERROR_FOR_DIVISION_BY_ZERO', 'NO_ENGINE_SUBSTITUTION']);
        $statement = $dbinfo['connection']->prepare('SET SESSION sql_mode=?');
        $statement->execute([implode(',', $modes)]);
        return true; // LINK is a legacy boolean marker, never the PDO object.
    } catch (PDOException $error) {
        $dbinfo['error'] = 'Database connection failed.';
        // The MySQL error number only (maintenance task 80, issue #100): db_failure_reason() turns it into a fixed reason.
        // The driver's own text can hold the host, the user name and paths, and is never kept.
        $dbinfo['error_code'] = db_driver_code($error);
        return false;
    }
}

/** The MySQL error number of a PDO failure: errorInfo's, or the "[nnnn]" a connection failure's message carries. */
function db_driver_code(PDOException $error): int {
    $code = (int)($error->errorInfo[1] ?? 0);
    if ($code === 0 && preg_match('/\[(\d{4})\]/', $error->getMessage(), $match)) $code = (int)$match[1];
    return $code;
}

/**
 * Why the last connection or database selection failed, in fixed words a host can act on (maintenance task 80, issue
 * #100). Never a value: no host, user, password, database name or driver text. resurrection_database_open() adds the
 * host guide's link.
 */
function db_failure_reason(): string {
    global $dbinfo;
    $code = (int)($dbinfo['error_code'] ?? 0);
    $error = (string)($dbinfo['error'] ?? '');
    $reason = match (true) {
        in_array($code, [2002, 2003, 2005, 2006], true) => 'The database server cannot be reached. Check the server name (host) and port: on shared hosting it is often localhost; in Docker or on a NAS, the database service\'s name.',
        $code === 1045 => 'The database user name or password is wrong, or that user may not connect from this web server.',
        $code === 1049 => 'The database does not exist. Create it first (character set utf8mb4), or check its name.',
        in_array($code, [1044, 1142], true) => 'The database user has no rights on this database, or the database does not exist. Create the database and give the user all rights on it.',
        $code === 0 && str_starts_with($error, 'Invalid database ') => $error,
        default => 'The database connection failed' . ($code > 0 ? ' (error ' . $code . ')' : '') . '.',
    };
    return $reason;
}

function db_pconnect($host, $user, $pass) {
    // Persistent sessions can retain transaction/SQL-mode state. Use a fresh one.
    return db_connect($host, $user, $pass);
}

function db_identifier($name) {
    if (!is_string($name) || !preg_match('/\A[A-Za-z0-9_]+\z/', $name)) {
        throw new InvalidArgumentException('Invalid database identifier.');
    }
    return '`' . $name . '`';
}

function db_select_db($dbname) {
    return db_query('USE ' . db_identifier($dbname), false) !== false;
}

/** Values belong in $parameters. Identifiers must be separately validated. */
function db_query($sql, $die = true, array $parameters = []) {
    global $dbinfo;
    $dbinfo['error'] = '';
    $dbinfo['error_code'] = 0;
    $dbinfo['affected_rows'] = 0;
    if (!isset($dbinfo['connection'])) {
        if (defined('DB_NODB') && DB_NODB) { return []; }
        $dbinfo['error'] = 'Database connection is unavailable.';
        if (!$die) { return false; }
        throw new RuntimeException($dbinfo['error']);
    }
    $start = microtime(true);
    $dbinfo['queriesthishit'] = ($dbinfo['queriesthishit'] ?? 0) + 1;
    try {
        $statement = $dbinfo['connection']->prepare($sql);
        foreach ($parameters as $key => $value) {
            $position = is_int($key) ? $key + 1 : $key;
            $type = match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $statement->bindValue($position, $value, $type);
        }
        $statement->execute();
        $dbinfo['affected_rows'] = $statement->rowCount();
        if ($statement->columnCount() > 0) {
            // Buffered arrays preserve row counts and the cached-result API.
            return $statement->fetchAll();
        }
        return true;
    } catch (PDOException $error) {
        // Never render/log SQL, bound values, connection details, or the driver trace.
        $dbinfo['error'] = 'Database operation failed.';
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        $dbinfo['error_context'] = basename($caller['file'] ?? '') . ':' . ($caller['line'] ?? 0) . ' SQLSTATE ' . $error->getCode() . ' driver ' . (int)($error->errorInfo[1] ?? 0);
        $dbinfo['error_code'] = db_driver_code($error);
        if (!$die) { return false; }
        throw new RuntimeException($dbinfo['error']);
    } finally {
        $dbinfo['querytime'] = ($dbinfo['querytime'] ?? 0) + microtime(true) - $start;
    }
}

/** @param array<int|string, mixed> $parameters bound as in db_query() */
function &db_query_cached($sql, $name, $duration = 900, array $parameters = []) {
    global $dbinfo;
    $data = datacache($name, $duration);
    if (is_array($data)) {
        reset($data);
        $dbinfo['affected_rows'] = -1;
        return $data;
    }
    $data = db_query($sql, true, $parameters);
    if (!is_array($data)) { throw new LogicException('Only row queries may be cached.'); }
    updatedatacache($name, $data);
    reset($data);
    return $data;
}

function db_fetch_assoc(&$result) {
    if (!is_array($result)) { return false; }
    $item = resurrection_array_next($result);
    return $item === null ? false : $item[1];
}

function db_num_rows($result) { return is_array($result) ? count($result) : 0; }
/**
 * The rows the last query changed; each query sets it anew.
 *
 * @phpstan-impure
 */
function db_affected_rows($link = false) { return $GLOBALS['dbinfo']['affected_rows'] ?? 0; }
function db_insert_id() {
    return isset($GLOBALS['dbinfo']['connection']) ? (int) $GLOBALS['dbinfo']['connection']->lastInsertId() : -1;
}
function db_error($link = false) { return $GLOBALS['dbinfo']['error'] ?? ''; }
function db_get_server_version() {
    return isset($GLOBALS['dbinfo']['connection']) ? $GLOBALS['dbinfo']['connection']->getAttribute(PDO::ATTR_SERVER_VERSION) : '';
}
function db_free_result($result) { return true; } // Buffered arrays are released by their owners.
function db_table_exists($tablename) {
    return db_query('SELECT 1 FROM ' . db_identifier($tablename) . ' LIMIT 0', false) !== false;
}
function db_escape($value) {
    if (!isset($GLOBALS['dbinfo']['connection'])) { throw new RuntimeException('Database connection is unavailable.'); }
    return substr($GLOBALS['dbinfo']['connection']->quote($value), 1, -1);
}
function db_prefix($tablename, $force = false) {
    global $DB_PREFIX;
    $prefix = $force;
    if ($force === false) {
        $special_prefixes = [];
        if (file_exists('prefixes.php')) { require 'prefixes.php'; }
        $prefix = $special_prefixes[$tablename] ?? $DB_PREFIX ?? '';
    }
    $name = $prefix . $tablename;
    db_identifier($name);
    return $name;
}
