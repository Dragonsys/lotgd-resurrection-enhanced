<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The Game List (maintenance task 137, issue #163; docs/MAINT137-20261221.md): a public directory of running games at
 * https://games.dragonsys.org, shared by every Dragonsys engine (format 1, the handout RealmForge keeps as
 * docs/GAME_LIST.md). An administrator opts in on Game, Game list (configuration.php?op=gamelist). While this game is
 * listed it answers /.well-known/game-listing.json (game_listing.php) with a small JSON document about itself, and the list
 * reads that. The game registers itself: after the administrator saves the listing on, the server POSTs the game's address
 * to <list address>/register (and again on every save while it is on), and after it is turned off, to /unregister. Those
 * two requests, to the list address on the page, are the only outgoing requests the feature makes. This is not LoGDnet,
 * which stays disabled. The Join and Leave links on the page stay as the manual way.
 *
 * Settings (upgrades/0023-game-list.php): game_list_enabled (0), game_list_players (1: show the number of players),
 * game_list_active (1: show the number of active players), game_list_address (https://games.dragonsys.org) and
 * game_list_changed (when the listing's details last changed, a Unix time, 0 for never). game_list_result keeps the last
 * request to the list, once there has been one. The description is up to 500 characters, and a settings row holds 255,
 * so it is kept in the game_texts table under the name "game_list_text", as the Privacy Policy is.
 *
 * Everything the listing needs is read straight from the tables, never through getsetting() (which saves the default of a
 * setting that is not there) or the session, so game_listing.php can answer before anything else of the game has started.
 */

/** Where the listing is answered, from the game's own address. */
const RESURRECTION_GAME_LIST_PATH = '/.well-known/game-listing.json';

/** The version of the listing format. */
const RESURRECTION_GAME_LIST_FORMAT = 1;

/** The engine's key in the list; it never changes (the list groups games by it, at <list address>/logd). */
const RESURRECTION_GAME_LIST_ENGINE = 'logd';

/** The engine's name for people: the name of the game this one is built from, as the list groups it, not this project's own name. It is fixed here. */
const RESURRECTION_GAME_LIST_ENGINE_NAME = 'Legend of the Green Dragon';

/** The shared list of games. */
const RESURRECTION_GAME_LIST_DEFAULT_ADDRESS = 'https://games.dragonsys.org';

/** The longest description the list takes, in characters. */
const RESURRECTION_GAME_LIST_DESCRIPTION_MAX = 500;

/** The longest address the list takes, in characters. */
const RESURRECTION_GAME_LIST_ADDRESS_MAX = 255;

/** The longest name the list takes, in characters. */
const RESURRECTION_GAME_LIST_NAME_MAX = 80;

/** Days back that count a player as active. */
const RESURRECTION_GAME_LIST_ACTIVE_DAYS = 7;

/** The most the list reads of a listing, in bytes. */
const RESURRECTION_GAME_LIST_SIZE_MAX = 16384;

/** The most a count can be: the list refuses a larger number. */
const RESURRECTION_GAME_LIST_COUNT_MAX = 1000000000;

/** How long a request to the list may take, in seconds (the list reads the game while it waits). */
const RESURRECTION_GAME_LIST_SEND_SECONDS = 10;

/** The name a game without a sender name for its mail is listed under. */
const RESURRECTION_GAME_LIST_DEFAULT_NAME = 'Legend of the Green Dragon';

/** The game_texts row that holds the description. */
const RESURRECTION_GAME_LIST_TEXT = 'game_list_text';

/** The settings the game list keeps from the start (the install and step 0023 store them). */
const RESURRECTION_GAME_LIST_SETTINGS = ['game_list_enabled', 'game_list_players', 'game_list_active', 'game_list_address', 'game_list_changed'];

/** The setting that keeps the last request to the list, once there has been one. */
const RESURRECTION_GAME_LIST_RESULT = 'game_list_result';

/** The settings of the rest of the game that the listing reads. */
const RESURRECTION_GAME_LIST_READS = ['serverurl', 'mailfromname', 'allowcreation', 'daysperday', 'turns', 'maintenance_closed'];

/** Engine keys the list refuses, because the engine could not have a page of its own there. */
const RESURRECTION_GAME_LIST_RESERVED_KEYS = ['join', 'leave', 'register', 'unregister', 'privacy', 'look', 'looks', 'assets', 'cron', 'icon',
    'public', 'src', 'config', 'scripts', 'database', 'storage', 'tests', 'docs'];

require_once __DIR__ . '/server_url.php';

/**
 * Plain text for the list: valid UTF-8 with no control characters (a line break and a tab are kept when $multiline) and
 * no text-direction overrides, which the list refuses.
 */
function resurrection_game_list_plain(string $text, bool $multiline = false): bool {
    if (!mb_check_encoding($text, 'UTF-8')) return false;
    $controls = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/u' : '/[\x00-\x1F\x7F-\x9F]/u';
    return preg_match($controls, $text) !== 1 && preg_match('/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $text) !== 1;
}

/** Line breaks as "\n", and no space around the text. */
function resurrection_game_list_clean_description(mixed $raw): string {
    return trim(str_replace(["\r\n", "\r"], "\n", is_scalar($raw) ? (string)$raw : ''));
}

/**
 * Why $description cannot be listed, or null when it can: 1 to 500 characters of plain text. An empty one is fine while
 * the game is not listed ($needed false).
 */
function resurrection_game_list_description_problem(string $description, bool $needed): ?string {
    if ($description === '') return $needed ? 'is needed while the game is listed: 1 to ' . RESURRECTION_GAME_LIST_DESCRIPTION_MAX . ' characters of plain text' : null;
    if (!resurrection_game_list_plain($description, true)) return 'must be plain text, with no control characters or text-direction marks';
    if (mb_strlen($description, 'UTF-8') > RESURRECTION_GAME_LIST_DESCRIPTION_MAX) return 'is longer than ' . RESURRECTION_GAME_LIST_DESCRIPTION_MAX . ' characters';
    return null;
}

/**
 * Why $address cannot be the list's address, or null when it can: an https:// address with a host (and maybe a port), no
 * sign-in details, no path beyond a closing slash, no query and no fragment. A list on the same computer may be plain
 * http (http://127.0.0.1:8080), for a test list: the handout allows that and nothing else.
 */
function resurrection_game_list_address_problem(string $address): ?string {
    $wrong = 'must be an https:// address with no path, such as ' . RESURRECTION_GAME_LIST_DEFAULT_ADDRESS;
    if ($address === '' || strlen($address) > RESURRECTION_GAME_LIST_ADDRESS_MAX || preg_match('/[\s<>"\'\\\\?#]/', $address) === 1) return $wrong;
    if (preg_match('#\Ahttp://(127\.0\.0\.1|localhost|\[::1\])(:[0-9]{1,5})?/?\z#', $address) === 1) return null;
    if (!str_starts_with($address, 'https://')) return $wrong;
    $url = parse_url($address);
    if (!is_array($url) || ($url['host'] ?? '') === '' || isset($url['user']) || isset($url['pass']) || !in_array($url['path'] ?? '', ['', '/'], true)
        || filter_var($address, FILTER_VALIDATE_URL) === false) return $wrong;
    return null;
}

/** A good list address without its closing slash. */
function resurrection_game_list_normalize_address(string $address): string {
    return rtrim($address, '/');
}

/**
 * The game's public address for the listing, from the serverurl setting only (never from the request): an https:// address
 * on the standard port, the host in lower case and without its closing slash. Null when the setting is empty, is not a valid
 * base address, is not https, names a port, or has a path with anything but letters, digits and . _ ~ - (the list reads only
 * that), because the list reads https on the standard port only.
 */
function resurrection_game_list_game_url(string $serverurl): ?string {
    $valid = resurrection_valid_server_url($serverurl);
    if ($valid === null || !str_starts_with($valid, 'https://')) return null;
    $url = parse_url($valid);
    if (!is_array($url) || isset($url['port']) || !isset($url['host'])) return null;
    $path = rtrim($url['path'] ?? '', '/');
    if ($path !== '' && preg_match('#\A(/[A-Za-z0-9._~-]+)+\z#', $path) !== 1) return null;
    $address = 'https://' . strtolower($url['host']) . $path;
    return strlen($address) > RESURRECTION_GAME_LIST_ADDRESS_MAX ? null : $address;
}

/**
 * The game's name in the list: the sender name of its mail (Settings, Server and mail) when there is one, the game's
 * own name otherwise. Plain text on one line, at most 80 characters.
 */
function resurrection_game_list_name(string $mailName): string {
    $name = trim((string)preg_replace('/\s+/u', ' ', $mailName));
    if ($name === '' || !resurrection_game_list_plain($name)) return RESURRECTION_GAME_LIST_DEFAULT_NAME;
    return mb_substr($name, 0, RESURRECTION_GAME_LIST_NAME_MAX, 'UTF-8');
}

/**
 * The last request to the list as stored (JSON in game_list_result), or null when there was none or the row is not what this
 * code wrote.
 *
 * @return ?array{time: string, action: string, ok: bool, http: int, status: string, message: string}
 */
function resurrection_game_list_result_parse(string $stored): ?array {
    if ($stored === '') return null;
    $data = json_decode($stored, true);
    if (!is_array($data) || !is_string($data['time'] ?? null) || preg_match('/\A\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\z/', $data['time']) !== 1
        || !in_array($data['action'] ?? null, ['register', 'unregister'], true) || !is_bool($data['ok'] ?? null) || !is_int($data['http'] ?? null)
        || !is_string($data['status'] ?? null) || !is_string($data['message'] ?? null)) return null;
    return ['time' => $data['time'], 'action' => $data['action'], 'ok' => $data['ok'], 'http' => $data['http'], 'status' => $data['status'], 'message' => $data['message']];
}

/**
 * The choices and the facts the listing is built from, from the stored settings (as the table holds them, text) and the
 * description (null for none): every value checked, with the defaults for what is missing or bad.
 *
 * @param array<array-key, mixed> $settings setting => value
 * @return array{enabled: bool, show_total: bool, show_active: bool, address: string, changed: int, description: string, serverurl: string,
 *     game_url: ?string, name: string, signup_open: bool, days_per_day: int, turns: int,
 *     result: ?array{time: string, action: string, ok: bool, http: int, status: string, message: string}}
 */
function resurrection_game_list_values(array $settings, ?string $description): array {
    $text = static fn (string $name): string => is_scalar($settings[$name] ?? null) ? (string)$settings[$name] : '';
    $address = resurrection_game_list_normalize_address($text('game_list_address'));
    $days = filter_var($text('daysperday'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 6]]);
    $turns = filter_var($text('turns'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
    $changed = filter_var($text('game_list_changed'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    return [
        'enabled' => $text('game_list_enabled') === '1',
        'show_total' => $text('game_list_players') !== '0',
        'show_active' => $text('game_list_active') !== '0',
        'address' => resurrection_game_list_address_problem($address) === null ? $address : RESURRECTION_GAME_LIST_DEFAULT_ADDRESS,
        'changed' => $changed === false ? 0 : $changed,
        'description' => resurrection_game_list_clean_description($description ?? ''),
        'serverurl' => $text('serverurl'),
        'game_url' => resurrection_game_list_game_url($text('serverurl')),
        'name' => resurrection_game_list_name($text('mailfromname')),
        // Closed for maintenance (task 148): create.php shows the Down for Maintenance page, so the listing says sign-ups are closed.
        'signup_open' => (!in_array($text('allowcreation'), ['0', ''], true) || !array_key_exists('allowcreation', $settings)) && $text('maintenance_closed') !== '1',
        'days_per_day' => $days === false ? 4 : $days,
        'turns' => $turns === false ? 10 : $turns,
        'result' => resurrection_game_list_result_parse($text(RESURRECTION_GAME_LIST_RESULT)),
    ];
}

/**
 * Whether the game is listed: the administrator turned the listing on, there is a description to show, and the game has an
 * address the list can read. The file answers 404 and the footer has no link otherwise.
 *
 * @param array{enabled: bool, description: string, game_url: ?string} $values
 */
function resurrection_game_list_listed(array $values): bool {
    return $values['enabled'] && $values['description'] !== '' && $values['game_url'] !== null;
}

/**
 * The stored choices and the facts the listing reads, straight from the tables.
 *
 * @return array{enabled: bool, show_total: bool, show_active: bool, address: string, changed: int, description: string, serverurl: string,
 *     game_url: ?string, name: string, signup_open: bool, days_per_day: int, turns: int,
 *     result: ?array{time: string, action: string, ok: bool, http: int, status: string, message: string}}
 */
function resurrection_game_list_read(): array {
    $names = array_merge(RESURRECTION_GAME_LIST_SETTINGS, [RESURRECTION_GAME_LIST_RESULT], RESURRECTION_GAME_LIST_READS);
    $rows = db_query('SELECT setting,value FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting IN (' . implode(',', array_fill(0, count($names), '?')) . ')', true, $names);
    $texts = db_query('SELECT value FROM ' . db_identifier(db_prefix('game_texts')) . ' WHERE name=?', true, [RESURRECTION_GAME_LIST_TEXT]);
    return resurrection_game_list_values(array_column($rows, 'value', 'setting'), $texts === [] ? null : (string)$texts[0]['value']);
}

/**
 * The player counts, each as the administrator chose: `players` (every account) and `active_players` (those that played in
 * the last 7 days) are a number or null on their own, and the active ones are never more than the total. No names, no
 * addresses: the counts are all the listing says of players.
 *
 * @return array{players: ?int, active_players: ?int}
 */
function resurrection_game_list_counts(bool $showTotal, bool $showActive, int $now): array {
    if (!$showTotal && !$showActive) return ['players' => null, 'active_players' => null];
    $rows = db_query('SELECT COUNT(*) AS total, COALESCE(SUM(laston >= ?), 0) AS active FROM ' . db_identifier(db_prefix('accounts')), true,
        [date('Y-m-d H:i:s', $now - RESURRECTION_GAME_LIST_ACTIVE_DAYS * 86400)]);
    $total = (int)($rows[0]['total'] ?? 0);
    $active = min($total, (int)($rows[0]['active'] ?? 0));
    return ['players' => $showTotal ? $total : null, 'active_players' => $showActive ? $active : null];
}

/** The game's version as MAJOR.MINOR.PATCH: a pre-release suffix such as -dev is left off, as the list requires. */
function resurrection_game_list_version(): string {
    return (string)preg_replace('/[-+].*$/', '', \Resurrection\Version::CURRENT);
}

/** A Unix time as ISO 8601 in UTC with a Z. */
function resurrection_game_list_time(int $time): string {
    return gmdate('Y-m-d\TH:i:s\Z', $time);
}

/**
 * The game's picture for the list: assets/brand/favicon.png at the game's own address, with a version that changes exactly when the picture
 * does (the start of the file's hash), so the list fetches it again then. Null when the game ships no PNG favicon, and then
 * the listing leaves `icon` out; an SVG is never offered, the list refuses it.
 */
function resurrection_game_list_icon(string $gameUrl, ?string $file = null): ?string {
    $file ??= dirname(__DIR__) . '/assets/brand/favicon.png';
    if (!is_file($file)) return null;
    $hash = hash_file('sha256', $file);
    return $hash === false ? null : $gameUrl . '/assets/brand/favicon.png?v=' . substr($hash, 0, 8);
}

/**
 * The listing (format 1) for the values (resurrection_game_list_values()) and the counts, or null while the game is not
 * listed. Left out: `game` (the engine has one game, so the list shows the engine's own name), `round` (the game has no
 * rounds) and, when the game ships no PNG favicon, `icon`. The address is $values['game_url'], never anything from the request.
 *
 * @param array{enabled: bool, changed: int, description: string, game_url: ?string, name: string, signup_open: bool,
 *     days_per_day: int, turns: int} $values
 * @param array{players: ?int, active_players: ?int} $counts
 * @return ?array<string, mixed>
 */
function resurrection_game_list_build(array $values, array $counts, int $now, ?string $iconFile = null): ?array {
    if (!resurrection_game_list_listed($values) || $values['game_url'] === null) return null;
    $url = $values['game_url'];
    $listing = [
        'format' => RESURRECTION_GAME_LIST_FORMAT,
        'url' => $url,
        'name' => $values['name'],
        'description' => $values['description'],
        'language' => 'en',
        'engine' => ['key' => RESURRECTION_GAME_LIST_ENGINE, 'name' => RESURRECTION_GAME_LIST_ENGINE_NAME, 'version' => resurrection_game_list_version()],
        'signup_open' => $values['signup_open'],
        'players' => $counts['players'],
        'active_players' => $counts['active_players'],
    ];
    $icon = resurrection_game_list_icon($url, $iconFile);
    if ($icon !== null) $listing['icon'] = $icon;
    $listing['updated_at'] = resurrection_game_list_time($values['changed'] > 0 ? $values['changed'] : $now);
    $listing['extra'] = ['Game days a day' => (string)$values['days_per_day'], 'Forest fights a day' => (string)$values['turns']];
    return $listing;
}

/**
 * What a listing breaks of the handout's limits, as short lines (field, then what is wrong); an empty list when the list
 * would take it. The admin hears about it when saving, not from the list.
 *
 * @param array<string, mixed> $listing
 * @return list<string>
 */
function resurrection_game_list_listing_problems(array $listing): array {
    $problems = [];
    $text = static fn (mixed $value, int $longest, bool $multiline = false): bool => is_string($value) && preg_match('/\S/u', $value) === 1
        && mb_strlen($value, 'UTF-8') <= $longest && resurrection_game_list_plain($value, $multiline);
    $key = static fn (mixed $value): bool => is_string($value) && preg_match('/\A[a-z0-9][a-z0-9-]{0,39}\z/', $value) === 1;
    $count = static fn (mixed $value): bool => $value === null || (is_int($value) && $value >= 0 && $value <= RESURRECTION_GAME_LIST_COUNT_MAX);
    if (($listing['format'] ?? null) !== RESURRECTION_GAME_LIST_FORMAT) $problems[] = 'format: must be ' . RESURRECTION_GAME_LIST_FORMAT;
    $url = $listing['url'] ?? null;
    if (!is_string($url) || strlen($url) > RESURRECTION_GAME_LIST_ADDRESS_MAX || preg_match('#\Ahttps://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(/[A-Za-z0-9._~-]+)*\z#', $url) !== 1) {
        $problems[] = 'url: must be an https address in lower case, no port, no trailing slash, at most ' . RESURRECTION_GAME_LIST_ADDRESS_MAX . ' characters';
        $url = null;
    }
    if (!$text($listing['name'] ?? null, RESURRECTION_GAME_LIST_NAME_MAX)) $problems[] = 'name: 1 to ' . RESURRECTION_GAME_LIST_NAME_MAX . ' characters of plain text on one line';
    if (!$text($listing['description'] ?? null, RESURRECTION_GAME_LIST_DESCRIPTION_MAX, true)) $problems[] = 'description: 1 to ' . RESURRECTION_GAME_LIST_DESCRIPTION_MAX . ' characters of plain text';
    if (!is_string($listing['language'] ?? null) || preg_match('/\A[A-Za-z0-9-]{2,35}\z/', $listing['language']) !== 1) $problems[] = 'language: a language tag of 2 to 35 letters, digits and dashes';
    $engine = $listing['engine'] ?? null;
    if (!is_array($engine)) {
        $problems[] = 'engine: is needed';
    } else {
        if (!$key($engine['key'] ?? null) || in_array($engine['key'], RESURRECTION_GAME_LIST_RESERVED_KEYS, true)) $problems[] = 'engine.key: 1 to 40 lower case letters, digits and dashes, and not a reserved key';
        if (!$text($engine['name'] ?? null, 80)) $problems[] = 'engine.name: 1 to 80 characters of plain text';
        if (!is_string($engine['version'] ?? null) || preg_match('/\A\d{1,6}\.\d{1,6}\.\d{1,6}\z/', $engine['version']) !== 1) $problems[] = 'engine.version: three whole numbers with dots, with no suffix';
    }
    if (array_key_exists('game', $listing)) {
        $game = $listing['game'];
        if (!is_array($game) || !$key($game['key'] ?? null) || !$text($game['name'] ?? null, 80) || (array_key_exists('family', $game) && !$text($game['family'], 40))) $problems[] = 'game: a key, a name and maybe a family';
    }
    if (!is_bool($listing['signup_open'] ?? null)) $problems[] = 'signup_open: true or false';
    foreach (['players', 'active_players'] as $field) {
        if (!array_key_exists($field, $listing) || !$count($listing[$field])) $problems[] = $field . ': a whole number from 0 to ' . RESURRECTION_GAME_LIST_COUNT_MAX . ', or null';
    }
    if (is_int($listing['players'] ?? null) && is_int($listing['active_players'] ?? null) && $listing['active_players'] > $listing['players']) $problems[] = 'active_players: not more than players';
    if (array_key_exists('icon', $listing)) {
        $icon = $listing['icon'];
        $parts = is_string($icon) ? parse_url($icon) : false;
        $host = $url === null ? null : parse_url($url, PHP_URL_HOST);
        if (!is_string($icon) || strlen($icon) > RESURRECTION_GAME_LIST_ADDRESS_MAX || preg_match('/\s/', $icon) === 1 || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['port']) || isset($parts['user']) || ($parts['host'] ?? null) !== $host || str_ends_with(strtolower($parts['path'] ?? ''), '.svg')) {
            $problems[] = 'icon: an https address on the game\'s own host, standard port, no spaces, not an SVG';
        }
    }
    $time = $listing['updated_at'] ?? null;
    if (!is_string($time) || preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?Z\z/', $time) !== 1 || strtotime($time) === false) $problems[] = 'updated_at: UTC time with a Z';
    if (array_key_exists('extra', $listing)) {
        $extra = $listing['extra'];
        $bad = !is_array($extra) || count($extra) > 8;
        foreach (is_array($extra) ? $extra : [] as $name => $value) {
            if (!$text((string)$name, 32) || !$text($value, 100)) $bad = true;
        }
        if ($bad) $problems[] = 'extra: at most 8 facts, names 1 to 32 characters and values 1 to 100';
    }
    if (strlen(json_encode($listing, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '') > RESURRECTION_GAME_LIST_SIZE_MAX) $problems[] = 'the listing is larger than 16 KB';
    return $problems;
}

/**
 * The listing as it is now, from the live state, or null while the game is not listed. The one place both
 * game_listing.php and the admin page's preview read it, so the preview is what is published.
 *
 * @return ?array<string, mixed>
 */
function resurrection_game_list_listing(?int $now = null): ?array {
    $now ??= time();
    $values = resurrection_game_list_read();
    if (!resurrection_game_list_listed($values)) return null;
    return resurrection_game_list_build($values, resurrection_game_list_counts($values['show_total'], $values['show_active'], $now), $now);
}

/**
 * The listing as JSON, compact or pretty-printed. Slashes and UTF-8 text are written as they are.
 *
 * @param array<string, mixed> $listing
 */
function resurrection_game_list_json(array $listing, bool $pretty = false): string {
    return json_encode($listing, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | ($pretty ? JSON_PRETTY_PRINT : 0));
}

/** The list's join or leave page for a game: `<list address>/<action>?url=<game address, URL-encoded>`. */
function resurrection_game_list_link(string $listAddress, string $action, string $gameUrl): string {
    return $listAddress . '/' . $action . '?url=' . rawurlencode($gameUrl);
}

/**
 * game_listing.php's answer, sent once at the end of every request, whatever happened before (a shutdown function, so a
 * page that ends with exit is never the answer): everything printed is dropped and every header set before is replaced.
 * The listing, when there is one under 16 KB, is 200 with the headers the list reads; anything else, whatever the reason,
 * is the same plain 404, so an unlisted game looks like any site without the file. Nothing is cached, so that turning the
 * listing off takes effect at once, and no cookie is set.
 */
function resurrection_game_list_answer(): void {
    $body = $GLOBALS['resurrection_game_list_body'] ?? null;
    while (ob_get_level() > 0) ob_end_clean();
    if (headers_sent()) return;
    header_remove();
    $listed = is_string($body) && strlen($body) <= RESURRECTION_GAME_LIST_SIZE_MAX;
    http_response_code($listed ? 200 : 404);
    \Resurrection\Http\SecurityHeaders::send();
    header('Cache-Control: no-store');
    if ($listed) {
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        echo $body;
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo "Not found\n";
    }
}

/**
 * The footer's "Find other games" link to the list's page for this engine (<list address>/logd), or nothing while the game
 * is not listed. It uses the settings the page already loaded, so a game that is not listed costs no query.
 */
function resurrection_game_list_footer_link(): string {
    global $settings;
    try {
        if (!is_array($settings)) loadsettings();
        if (!is_array($settings) || ($settings['game_list_enabled'] ?? '0') !== '1') return '';
        $texts = db_query('SELECT value FROM ' . db_identifier(db_prefix('game_texts')) . ' WHERE name=?', true, [RESURRECTION_GAME_LIST_TEXT]);
        $values = resurrection_game_list_values($settings, $texts === [] ? null : (string)$texts[0]['value']);
    } catch (\Throwable) {
        return '';
    }
    if (!resurrection_game_list_listed($values)) return '';
    $label = htmlspecialchars(translate_inline('Find other games', 'common'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<a href="' . htmlspecialchars($values['address'] . '/' . RESURRECTION_GAME_LIST_ENGINE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '" class="rz-gamelist-link" target="_blank" rel="noopener">' . $label . '</a>';
}

/**
 * The transport the requests to the list go through: the real one (curl, or the http stream wrapper) unless a test set a
 * fake. Pass $reset to go back to the real one.
 */
function resurrection_game_list_transport(?\Resurrection\GameList\ListTransport $set = null, bool $reset = false): \Resurrection\GameList\ListTransport {
    static $current = null;
    if ($reset) $current = null;
    if ($set !== null) $current = $set;
    return $current ??= new \Resurrection\GameList\HttpListTransport();
}

/** The user agent of the requests to the list: the engine, its version and the game's own address. */
function resurrection_game_list_user_agent(string $gameUrl): string {
    return 'LoGD-Resurrection-Enhanced/' . \Resurrection\Version::CURRENT . ' (+' . $gameUrl . ')';
}

/** What the list said (or the transport could not), as one short plain line: no control characters, at most 120 characters. */
function resurrection_game_list_line(mixed $text): string {
    $text = is_scalar($text) ? (string)$text : '';
    if (!mb_check_encoding($text, 'UTF-8')) $text = (string)mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    return mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F-\x9F\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $text)), 0, 120, 'UTF-8');
}

/**
 * One request to the list: POST `url=<game address>` to <list address>/register or /unregister, and what came of it (when,
 * whether the list took it, its status or its reason). Never throws. Nothing is sent when the game has no public address the
 * list can read: the outcome says so, with the reason.
 *
 * @param array{game_url: ?string, address: string} $values
 * @return array{time: string, action: string, ok: bool, http: int, status: string, message: string}
 */
function resurrection_game_list_attempt(string $action, array $values, int $now, ?\Resurrection\GameList\ListTransport $transport = null): array {
    $result = ['time' => gmdate('Y-m-d H:i:s', $now), 'action' => $action, 'ok' => false, 'http' => 0, 'status' => 'not-sent', 'message' => ''];
    if ($values['game_url'] === null) {
        $result['message'] = 'the game address (Settings, Server and mail) is not a valid https:// address with no port, so the list could not read the game there';
    } else {
        try {
            $answer = ($transport ?? resurrection_game_list_transport())->post($values['address'] . '/' . $action, ['url' => $values['game_url']],
                resurrection_game_list_user_agent($values['game_url']), RESURRECTION_GAME_LIST_SEND_SECONDS);
            $result = resurrection_game_list_classify($result, $answer['status'], $answer['body'], $answer['error']);
        } catch (\Throwable) {
            error_log('Game list: the request to the list failed unexpectedly.');
            $result['status'] = 'unreachable';
            $result['message'] = 'the request failed unexpectedly';
        }
    }
    return $result;
}

/**
 * A result as the settings row holds it: JSON of at most 250 bytes (a row takes 255), the message cut short when it must be.
 *
 * @param array{time: string, action: string, ok: bool, http: int, status: string, message: string} $result
 */
function resurrection_game_list_result_json(array $result): string {
    $stored = json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    while (strlen($stored) > 250 && $result['message'] !== '') {
        $result['message'] = mb_substr($result['message'], 0, max(0, mb_strlen($result['message'], 'UTF-8') - 10), 'UTF-8');
        $stored = json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
    return $stored;
}

/**
 * Tell the list about the game, after the settings are saved, so the file the list reads already says what the administrator
 * chose (resurrection_game_list_attempt()), and keep what came of it in game_list_result for the admin page. Never throws and
 * never undoes a save: a request that failed is a line on the page.
 *
 * @param array{game_url: ?string, address: string} $values
 * @return array{time: string, action: string, ok: bool, http: int, status: string, message: string}
 */
function resurrection_game_list_notify(string $action, array $values, int $now, ?\Resurrection\GameList\ListTransport $transport = null): array {
    $result = resurrection_game_list_attempt($action, $values, $now, $transport);
    try {
        savesetting(RESURRECTION_GAME_LIST_RESULT, resurrection_game_list_result_json($result));
    } catch (\Throwable) {
        error_log('Game list: the result of the request could not be stored.');
    }
    return $result;
}

/**
 * What the list's answer means: ok with its status (added, updated, removed, still-listed, not-listed) on a 200 or 201 with
 * "ok": true; refused with its reason on any other answer from the list; unreachable when there was none; redirect when it
 * answered with one (never followed).
 *
 * @param array{time: string, action: string, ok: bool, http: int, status: string, message: string} $result
 * @return array{time: string, action: string, ok: bool, http: int, status: string, message: string}
 */
function resurrection_game_list_classify(array $result, int $status, string $body, ?string $error): array {
    $result['http'] = $status;
    if ($status === 0) {
        $result['status'] = 'unreachable';
        $result['message'] = resurrection_game_list_line($error ?? 'no answer');
        return $result;
    }
    if ($status >= 300 && $status < 400) {
        $result['status'] = 'redirect';
        $result['message'] = 'the list answered with a redirect, which the game does not follow';
        return $result;
    }
    $data = json_decode($body, true, 8);
    if (in_array($status, [200, 201], true) && is_array($data) && ($data['ok'] ?? null) === true) {
        $said = is_string($data['status'] ?? null) && preg_match('/\A[a-z-]{1,20}\z/', $data['status']) === 1 ? $data['status'] : '';
        $result['ok'] = true;
        $result['status'] = $said !== '' ? $said : ($result['action'] === 'register' ? ($status === 201 ? 'added' : 'updated') : 'removed');
        return $result;
    }
    $result['status'] = 'refused';
    $result['message'] = is_array($data) && is_string($data['error'] ?? null) && trim($data['error']) !== ''
        ? resurrection_game_list_line($data['error']) : 'the list answered HTTP ' . $status . ' without a reason';
    return $result;
}

/**
 * The last request to the list in a sentence for the admin page (plain text: the page escapes it). $listAddress names the list.
 *
 * @param ?array{time: string, action: string, ok: bool, http: int, status: string, message: string} $result
 */
function resurrection_game_list_result_line(?array $result, string $listAddress): string {
    if ($result === null) return 'No request has been sent to the list yet.';
    $host = parse_url($listAddress, PHP_URL_HOST);
    $list = is_string($host) ? $host : $listAddress;
    $when = ' (' . substr($result['time'], 0, 16) . ' UTC)';
    if ($result['ok']) {
        if ($result['action'] === 'register') return 'Listed on ' . $list . ' (' . ($result['status'] === 'added' ? 'added' : 'updated') . ' ' . substr($result['time'], 0, 16) . ' UTC).';
        if ($result['status'] === 'still-listed') return 'The game is still on ' . $list . ': the list still read a valid listing from it' . $when . '.';
        return 'Taken off ' . $list . $when . '.';
    }
    $leave = $result['action'] === 'unregister' ? ' The list drops the game itself at its next check, since the listing now answers "not found".' : '';
    return match ($result['status']) {
        'refused' => 'The list refused it: ' . $result['message'] . $when . '.' . $leave,
        'not-sent' => 'Nothing was sent: ' . $result['message'] . '.',
        default => 'Could not reach the list: ' . $result['message'] . $when . '.' . $leave,
    };
}

/**
 * The text of a save's problems for the admin page: field => line.
 *
 * @param array<string, string> $input enabled ('1' or ''), show_total, show_active, description, address as sent
 * @param array{game_url: ?string} $values the stored values, for the game's address
 * @return array<string, string>
 */
function resurrection_game_list_problems(array $input, array $values): array {
    $problems = [];
    $enabled = $input['enabled'] === '1';
    $problem = resurrection_game_list_description_problem($input['description'], $enabled);
    if ($problem !== null) $problems['description'] = 'The description ' . $problem . '.';
    $address = resurrection_game_list_normalize_address($input['address']);
    if (resurrection_game_list_address_problem($address) !== null) $problems['address'] = 'The list\'s address ' . resurrection_game_list_address_problem($address) . '.';
    if ($enabled && $values['game_url'] === null) {
        $problems['enabled'] = 'The game cannot be listed until its address is a valid https:// address with no port (Settings, Server and mail, Game address): the list reads the game there.';
    }
    return $problems;
}

/** The action token's context: the choices and description as stored, so a form shown before they changed is refused. */
function resurrection_game_list_context(): string {
    $values = resurrection_game_list_read();
    return hash('sha256', json_encode([$values['enabled'], $values['show_total'], $values['show_active'], $values['address'], $values['description'], $values['changed']], JSON_THROW_ON_ERROR));
}

/**
 * Store the choices (already checked): the settings and the description row, and a game log line. The listing's
 * "updated_at" moves only when what it says changed (listed or not, the description, which counts it shows), not for the
 * list's address, which it does not hold.
 *
 * @param array{enabled: bool, show_total: bool, show_active: bool, address: string, description: string} $new
 * @param array{enabled: bool, show_total: bool, show_active: bool, address: string, changed: int, description: string} $old
 */
function resurrection_game_list_save(array $new, array $old, int $now): void {
    require_once __DIR__ . '/gamelog.php';
    $moved = $new['enabled'] !== $old['enabled'] || $new['show_total'] !== $old['show_total'] || $new['show_active'] !== $old['show_active']
        || $new['description'] !== $old['description'];
    savesetting('game_list_enabled', $new['enabled'] ? '1' : '0');
    savesetting('game_list_players', $new['show_total'] ? '1' : '0');
    savesetting('game_list_active', $new['show_active'] ? '1' : '0');
    savesetting('game_list_address', $new['address']);
    if ($moved) savesetting('game_list_changed', (string)$now);
    $table = db_identifier(db_prefix('game_texts'));
    if ($new['description'] === '') {
        db_query('DELETE FROM ' . $table . ' WHERE name=?', true, [RESURRECTION_GAME_LIST_TEXT]);
    } else {
        db_query('INSERT INTO ' . $table . ' (name,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', true, [RESURRECTION_GAME_LIST_TEXT, $new['description']]);
    }
    if ($new['enabled'] && !$old['enabled']) {
        gamelog('Turned on the game list listing', 'settings');
    } elseif (!$new['enabled'] && $old['enabled']) {
        gamelog('Turned off the game list listing', 'settings');
    } elseif ($moved || $new['address'] !== $old['address']) {
        gamelog('Changed the game list settings', 'settings');
    }
}

/**
 * The page's changes (configuration.php?op=gamelist_save): a POST with the CSRF token and a one-use action token bound to
 * the choices as shown. Nothing is stored unless every value is good, and the listing built from them must be one the list
 * takes. Once stored, the game tells the list: /register while the listing is on (on every save), /unregister when it was
 * just turned off. What the list answers never undoes the save.
 *
 * @return array{0: string, 1: bool, 2: array<string, string>, 3: ?array<string, string>} the line to show, whether it is a refusal, the problems by
 *     field, and the values sent, to show again after a refusal
 */
function resurrection_game_list_admin_handle(): array {
    resurrection_consume_action('game-list', resurrection_game_list_context());
    $old = resurrection_game_list_read();
    $text = static fn (string $name): string => is_scalar($_POST[$name] ?? null) ? (string)$_POST[$name] : '';
    $input = [
        'enabled' => $text('enabled') === '1' ? '1' : '',
        'show_total' => $text('show_total') === '1' ? '1' : '',
        'show_active' => $text('show_active') === '1' ? '1' : '',
        'description' => resurrection_game_list_clean_description($text('description')),
        'address' => trim($text('address')) === '' ? RESURRECTION_GAME_LIST_DEFAULT_ADDRESS : trim($text('address')),
    ];
    $new = ['enabled' => $input['enabled'] === '1', 'show_total' => $input['show_total'] === '1', 'show_active' => $input['show_active'] === '1',
        'address' => resurrection_game_list_normalize_address($input['address']), 'description' => $input['description']];
    $problems = resurrection_game_list_problems($input, $old);
    $now = time();
    if ($problems === [] && $new['enabled']) {
        $candidate = resurrection_game_list_build(array_merge($old, $new), resurrection_game_list_counts($new['show_total'], $new['show_active'], $now), $now);
        $broken = $candidate === null ? [] : resurrection_game_list_listing_problems($candidate);
        if ($broken !== []) $problems['enabled'] = 'The list would refuse this listing: ' . implode('; ', $broken) . '.';
    }
    if ($problems !== []) return ['Not saved: ' . implode(' ', $problems), true, $problems, $input];
    resurrection_game_list_save($new, $old, $now);
    $saved = resurrection_game_list_read();
    $action = $new['enabled'] ? 'register' : ($old['enabled'] ? 'unregister' : null);
    if ($action === null) return ['Saved.', false, [], null];
    $result = resurrection_game_list_notify($action, $saved, time());
    $line = resurrection_game_list_result_line($result, $saved['address']);
    return ['Saved. ' . $line . (!$result['ok'] && $action === 'register' ? ' The listing is saved; use Register again to send it once more.' : ''), false, [], null];
}

/**
 * The Register again button (configuration.php?op=gamelist_register): a POST with the CSRF token and a one-use action
 * token. It sends /register once more for a game whose listing is on; with the listing off it sends nothing.
 *
 * @return array{0: string, 1: bool, 2: array<string, string>, 3: ?array<string, string>}
 */
function resurrection_game_list_admin_register(): array {
    resurrection_consume_action('game-list-register', resurrection_game_list_context());
    $values = resurrection_game_list_read();
    if (!$values['enabled'] || $values['description'] === '') return ['Not sent: the listing is off. Turn it on and save it first.', true, [], null];
    $result = resurrection_game_list_notify('register', $values, time());
    return [resurrection_game_list_result_line($result, $values['address']), false, [], null];
}

/**
 * The page (configuration.php?op=gamelist): what the list is, the choices in one form, the last request to the list with the
 * Register again button, the listing as it will be published while the game is listed, and the manual Join and Leave links.
 * $shown is the values sent, shown again after a refusal.
 *
 * @param array<string, string> $problems field => line
 * @param ?array<string, string> $shown
 */
function resurrection_game_list_admin_render(string $notice = '', bool $refused = false, array $problems = [], ?array $shown = null): void {
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $values = resurrection_game_list_read();
    $listed = resurrection_game_list_listed($values);
    $enabled = $shown === null ? $values['enabled'] : $shown['enabled'] === '1';
    $total = $shown === null ? $values['show_total'] : $shown['show_total'] === '1';
    $active = $shown === null ? $values['show_active'] : $shown['show_active'] === '1';
    $description = $shown['description'] ?? $values['description'];
    $address = $shown['address'] ?? $values['address'];
    $gameUrl = $values['game_url'];
    $state = $listed ? 'Listed: the game answers its listing address.' : ($values['enabled'] ? 'Switched on, but not listed (see below).' : 'Not listed.');
    $field = static fn (string $name): string => isset($problems[$name]) ? ' aria-invalid="true"' : '';
    $describedby = static fn (string $name): string => 'rz-gamelist-' . $name . '-help' . (isset($problems[$name]) ? ' rz-gamelist-' . $name . '-problem' : '');
    $problem = static fn (string $name): string => isset($problems[$name])
        ? '<p class="rz-setting-refused" id="rz-gamelist-' . $name . '-problem" role="alert">' . htmlspecialchars($problems[$name], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>' : '';
    rawoutput('<section class="rz-gamelist" aria-labelledby="rz-gamelist-title"><h2 id="rz-gamelist-title">Game list</h2>');
    if ($notice !== '') rawoutput('<p class="rz-setting-refused" role="' . ($refused ? 'alert' : 'status') . '">' . $h($notice) . '</p>');
    rawoutput('<p>The Game List at ' . $h(RESURRECTION_GAME_LIST_DEFAULT_ADDRESS) . ' is a public directory of running games, so players can find one to join. It is shared by every game that Dragonsys runs on this engine. Listing this game is your choice, and it is off until you turn it on. While it is on, the game publishes a short description of itself at its own address, and the list reads that. When you save with the listing on, the game tells the list its address, and when you turn it off the game tells the list again; nothing else is sent.</p>');
    rawoutput('<p><strong>The description and the player counts you choose to show are public.</strong> Anyone can read them, on the list and at the listing address. The listing holds no player or staff names and no email addresses.</p>');
    rawoutput('<dl class="rz-webcron-status">');
    rawoutput('<dt>Status</dt><dd>' . $h($state) . '</dd>');
    rawoutput('<dt>Game address</dt><dd>' . $h($values['serverurl'] === '' ? 'not set' : $values['serverurl']) . ' (' . ($gameUrl !== null ? 'usable' : 'not usable: it must be a valid https:// address with no port') . ')</dd>');
    if ($gameUrl !== null) rawoutput('<dt>Listing address</dt><dd>' . $h($gameUrl . RESURRECTION_GAME_LIST_PATH) . '</dd>');
    rawoutput('<dt>Last request to the list</dt><dd id="rz-gamelist-result">' . $h(resurrection_game_list_result_line($values['result'], $values['address'])) . '</dd>');
    rawoutput('</dl>');
    if ($gameUrl === null) rawoutput('<p>The listing is built from the game address (Settings, Server and mail), never from the address a browser used, so set it first.</p>');
    $save = 'staff/configuration.php?op=gamelist_save';
    addnav('', $save);
    rawoutput('<form class="rz-gamelist-form" action="' . $h($save) . '" method="POST">' . resurrection_action_fields('game-list', resurrection_game_list_context()));
    rawoutput($problem('enabled'));
    rawoutput('<p class="rz-gamelist-check"><input type="checkbox" id="rz-gamelist-enabled" name="enabled" value="1"' . ($enabled ? ' checked' : '') . $field('enabled') . '> <label for="rz-gamelist-enabled">List this game</label></p>');
    rawoutput('<label for="rz-gamelist-description">Description</label>');
    rawoutput('<p class="rz-gamelist-help" id="rz-gamelist-description-help">What a player reads about this game on the list: 1 to ' . RESURRECTION_GAME_LIST_DESCRIPTION_MAX . ' characters of plain text. Line breaks are kept. Needed while the game is listed.</p>');
    rawoutput($problem('description'));
    rawoutput('<textarea id="rz-gamelist-description" name="description" rows="5" maxlength="' . RESURRECTION_GAME_LIST_DESCRIPTION_MAX . '" aria-describedby="' . $describedby('description') . '"' . $field('description') . '>' . $h($description) . '</textarea>');
    rawoutput('<p class="rz-gamelist-check"><input type="checkbox" id="rz-gamelist-total" name="show_total" value="1"' . ($total ? ' checked' : '') . '> <label for="rz-gamelist-total">Show the number of players</label></p>');
    rawoutput('<p class="rz-gamelist-check"><input type="checkbox" id="rz-gamelist-active" name="show_active" value="1"' . ($active ? ' checked' : '') . '> <label for="rz-gamelist-active">Show the number of active players</label></p>');
    rawoutput('<p class="rz-gamelist-help">The two counts are separate. The first is every account in the game, the second is the accounts that played in the last ' . RESURRECTION_GAME_LIST_ACTIVE_DAYS . ' days. A count you leave off is not in the listing at all.</p>');
    rawoutput('<label for="rz-gamelist-address">The list\'s address</label>');
    rawoutput('<p class="rz-gamelist-help" id="rz-gamelist-address-help">An https:// address with no path. Leave it empty for ' . $h(RESURRECTION_GAME_LIST_DEFAULT_ADDRESS) . '.</p>');
    rawoutput($problem('address'));
    rawoutput('<input type="text" id="rz-gamelist-address" name="address" value="' . $h($address) . '" maxlength="' . RESURRECTION_GAME_LIST_ADDRESS_MAX . '" aria-describedby="' . $describedby('address') . '"' . $field('address') . '>');
    rawoutput('<button type="submit" class="button rz-button-primary">Save</button></form>');
    if ($values['enabled']) {
        $register = 'staff/configuration.php?op=gamelist_register';
        addnav('', $register);
        rawoutput('<form class="rz-gamelist-form" action="' . $h($register) . '" method="POST">' . resurrection_action_fields('game-list-register', resurrection_game_list_context()));
        rawoutput('<p class="rz-gamelist-help">Saving sends the game\'s address to the list. If that did not work, or you want the list to read the game again now, send it once more.</p>');
        rawoutput('<button type="submit" class="button">Register again</button></form>');
    }
    $list = $values['address'];
    rawoutput('<h3>Join and leave by hand</h3>');
    if ($gameUrl === null) {
        rawoutput('<p>The Join and Leave links appear once the game address is a valid https:// address.</p>');
    } else {
        if ($listed) {
            rawoutput('<p>If the game cannot reach the list from its server, the list can read it from here. The list reads the game when you open this link, shows you the entry as players will see it, and adds the game when you confirm. <a href="' . $h(resurrection_game_list_link($list, 'join', $gameUrl)) . '" target="_blank" rel="noopener">Join the game list</a></p>');
        } else {
            rawoutput('<p>Turn the listing on and save it, then the Join link appears here.</p>');
        }
        rawoutput('<p>The list checks the game again about once an hour and drops it when the listing address answers "not found". To leave at once, turn the listing off and then use this link. <a href="' . $h(resurrection_game_list_link($list, 'leave', $gameUrl)) . '" target="_blank" rel="noopener">Leave the game list</a></p>');
    }
    if ($listed) {
        $listing = resurrection_game_list_listing();
        rawoutput('<h3>The listing as it is published</h3><p>This is what the list and everyone else reads at ' . $h($gameUrl . RESURRECTION_GAME_LIST_PATH) . ' right now.</p>');
        rawoutput('<pre class="rz-gamelist-json" tabindex="0">' . $h($listing === null ? '' : resurrection_game_list_json($listing, true)) . '</pre>');
    }
    rawoutput('</section>');
}
