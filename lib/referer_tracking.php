<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * 1.1.2's referer tracking, run by lib/common.php on every page.
 *
 * A visit that arrives from an off-site http:// or https:// page counts one row per referring URL in `referers` (1.1.2
 * counted http:// only; maintenance task 18 counts https:// the same way, as most sites send it now): the URL (`uri`,
 * text), the referring host (`site`, varchar(50)), this host and the request path (`dest`, varchar(255)) and the
 * visitor's address (`ip`, varchar(40)). Any visitor chooses the Referer header and the path, so:
 *
 * - every value is bound;
 * - each value is cut to its column, in characters, as 1.1.2's non-strict MySQL stored a longer value (the URL to the
 *   text column's 65535 bytes, on a character boundary); the cut URL is also the one looked up, so a long URL still
 *   counts on one row;
 * - a value that is not valid UTF-8 cannot be stored in the utf8mb4 columns faithfully, so that visit is not tracked;
 * - any failure while tracking (the database refusing a value, a lost connection) is swallowed: the visitor still gets
 *   the page they asked for, and nothing is half written, because each statement stands alone as in 1.1.2.
 *
 * 1.1.2 also deleted up to 300 referers older than a month, with a game log line, on one new row in a hundred. That
 * cleanup is kept, bound.
 */

const RESURRECTION_REFERER_SITE = 50;
const RESURRECTION_REFERER_DEST = 255;
const RESURRECTION_REFERER_IP = 40;
const RESURRECTION_REFERER_URI_BYTES = 65535;

/**
 * The scheme a referring URL is tracked for, 'http://' or 'https://' (its first characters, in any case), or null.
 * Maintenance task 18: 1.1.2 tracked http:// only.
 */
function resurrection_referer_scheme(string $uri): ?string {
    $lower = strtolower(substr($uri, 0, 8));
    if (str_starts_with($lower, 'https://')) return 'https://';
    if (str_starts_with($lower, 'http://')) return 'http://';
    return null;
}

/**
 * 1.1.2's site of a referring URL: the text after its scheme up to the first slash (1.1.2 removed every "http://" and
 * kept the text before the next slash; an https:// URL is read the same way, without "https://"), cut to the
 * 50-character column. Referer tracking and Rebuild Sites (referers.php) both use it, so they group alike.
 */
function resurrection_referer_site(string $uri): string {
    $site = str_replace(resurrection_referer_scheme($uri) === 'https://' ? 'https://' : 'http://', '', $uri);
    if (strpos($site, '/')) $site = substr($site, 0, strpos($site, '/'));
    // 1.1.2's non-strict MySQL cut a longer value to the column; strict SQL would refuse the whole rebuild.
    return mb_substr($site, 0, RESURRECTION_REFERER_SITE, 'UTF-8');
}

/**
 * The row 1.1.2 would write for this request, fitted to the columns, or null when the visit is not tracked.
 * @return array{uri: string, site: string, dest: string, ip: string}|null
 */
function resurrection_referer_row(string $referer, string $serverName, string $serverPort, string $scriptUri, string $requestUri, string $httpHost, string $remoteAddr): ?array {
    // 1.1.2's own-site test, kept as written (including its `dirname()` of the request URI), for either scheme.
    $scheme = resurrection_referer_scheme($referer);
    if ($referer == '' || $scheme === null) return null;
    foreach (['http://', 'https://'] as $own) {
        $url = $own . $serverName . dirname($scriptUri);
        $url = substr($url, 0, strlen($url) - 1);
        $urlport = $own . $serverName . ':' . $serverPort . dirname($scriptUri);
        $urlport = substr($urlport, 0, strlen($urlport) - 1);
        if (substr($referer, 0, strlen($url)) == $url || substr($referer, 0, strlen($urlport)) == $urlport) return null;
    }
    $site = str_replace($scheme, '', $referer);
    if (strpos($site, '/')) $site = substr($site, 0, strpos($site, '/'));
    $host = str_replace(':80', '', $httpHost);
    if ($site == $host) return null;
    $row = ['uri' => $referer, 'site' => $site, 'dest' => $host . '/' . $requestUri, 'ip' => $remoteAddr];
    foreach ($row as $value) {
        if (!mb_check_encoding($value, 'UTF-8')) return null;
    }
    return [
        'uri' => mb_strcut($row['uri'], 0, RESURRECTION_REFERER_URI_BYTES, 'UTF-8'),
        'site' => mb_substr($row['site'], 0, RESURRECTION_REFERER_SITE, 'UTF-8'),
        'dest' => mb_substr($row['dest'], 0, RESURRECTION_REFERER_DEST, 'UTF-8'),
        'ip' => mb_substr($row['ip'], 0, RESURRECTION_REFERER_IP, 'UTF-8'),
    ];
}

/** Count this request's referer, if any. Never throws and never stops the page. */
function resurrection_track_referer(): void {
    global $REQUEST_URI;
    try {
        $server = static fn (string $key): string => is_string($_SERVER[$key] ?? null) ? $_SERVER[$key] : '';
        $row = resurrection_referer_row($server('HTTP_REFERER'), $server('SERVER_NAME'), $server('SERVER_PORT'), $server('REQUEST_URI'),
            is_string($REQUEST_URI ?? null) ? $REQUEST_URI : $server('REQUEST_URI'), $server('HTTP_HOST'), $server('REMOTE_ADDR'));
        if ($row === null) return;
        $table = db_prefix('referers');
        $found = db_query('SELECT refererid FROM ' . $table . ' WHERE uri=?', false, [$row['uri']]);
        if (!is_array($found)) return;
        $now = date('Y-m-d H:i:s');
        if ($found !== []) {
            db_query('UPDATE ' . $table . ' SET count=count+1,last=?,site=?,dest=?,ip=? WHERE refererid=?', false,
                [$now, $row['site'], $row['dest'], $row['ip'], (int)$found[0]['refererid']]);
            return;
        }
        if (e_rand(1, 100) == 2) {
            $timestamp = date('Y-m-d H:i:s', strtotime('-1 month'));
            if (db_query('DELETE FROM ' . $table . ' WHERE last < ? LIMIT 300', false, [$timestamp]) !== false) {
                require_once __DIR__ . '/gamelog.php';
                gamelog('Deleted ' . db_affected_rows() . ' records from ' . $table . " older than $timestamp.", 'maintenance');
            }
        }
        db_query('INSERT INTO ' . $table . ' (uri,last,site,dest,ip,count) VALUES (?,?,?,?,?,1)', false,
            [$row['uri'], $now, $row['site'], $row['dest'], $row['ip']]);
    } catch (Throwable $error) {
        // Tracking is bookkeeping: whatever went wrong, the visitor's page goes on.
        return;
    }
}
