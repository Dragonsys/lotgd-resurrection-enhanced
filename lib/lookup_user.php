<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * User-editor search: all search text is raw and bound, ordering is allow-listed.
 *
 * The matching rules are 1.1.2's: a text one account matches exactly (its login, name, account ID, email, last IP or
 * last ID) finds that account; otherwise every account whose login, email, IP or ID holds the text, whose name holds
 * its letters in order, or whose ID is the number. Maintenance task 15: the result comes a page at a time
 * (RESURRECTION_ACCOUNT_PAGE_SIZE rows) with the number of matches, in place of 1.1.2's first 100 and "Too many
 * results"; an empty search is every account, in place of the accounts whose IP, ID or email was empty (1.1.2 showed
 * one arbitrary account); and every order ends on the account ID, so the pages never overlap.
 *
 * @return array{0: list<array<string, mixed>>, 1: string, 2: int, 3: int} the page's rows, an error ('' or the text),
 *         the number of matches and the page shown (the last one, if a later page was asked for)
 */
function lookup_user($query=false, $order=false, $fields=false, $where=false, $page=1){
    $columns = ['acctid','login','name','level','laston','loggedin','gentimecount','gentime','lastip','uniqueid','emailaddress'];
    if ($fields !== false || $where !== false) { throw new InvalidArgumentException('Custom search SQL is not supported.'); }
    $query = $query === false ? '' : $query;
    if (!is_string($query) || strlen($query) > 255) { throw new InvalidArgumentException('Invalid account search.'); }
    $order = $order === false || $order === '' ? 'acctid' : $order;
    if (!is_string($order) || !preg_match('/\A([a-z]+)(?: (ASC|DESC))?\z/i', $order, $match) || !in_array($match[1], $columns, true)) {
        throw new InvalidArgumentException('Invalid account ordering.');
    }
    if (!is_int($page) || $page < 1) { throw new InvalidArgumentException('Invalid account page.'); }
    $size = RESURRECTION_ACCOUNT_PAGE_SIZE;
    $sql = 'SELECT ' . implode(',', array_map('db_identifier', $columns)) . ' FROM ' . db_prefix('accounts');
    // ASC or DESC, as the ordering pattern matched it; the account ID breaks ties in the same direction.
    $direction = strtoupper($match[2] ?? 'ASC');
    $sort = ' ORDER BY ' . db_identifier($match[1]) . ' ' . $direction;
    if ($match[1] !== 'acctid') $sort .= ', acctid ' . $direction;
    $id = ctype_digit($query) ? (int)$query : 0;
    $predicate = ' WHERE login LIKE ? OR name LIKE ? OR acctid=? OR emailaddress LIKE ? OR lastip LIKE ? OR uniqueid LIKE ?';
    $parameters = null;
    if ($query !== '') {
        $exact = [$query,$query,$id,$query,$query,$query];
        if (count(db_query('SELECT acctid FROM ' . db_prefix('accounts') . $predicate . ' LIMIT 2', true, $exact)) === 1) $parameters = $exact;
    }
    if ($parameters === null) {
        $pattern = '%' . $query . '%';
        $name = '%' . implode('%', str_split($query)) . '%';
        $parameters = [$pattern,$name,$id,$pattern,$pattern,$pattern];
        if ($query === '') { $predicate = ''; $parameters = []; }
    }
    $total = (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . $predicate, true, $parameters)[0]['n'] ?? 0);
    $pages = max(1, (int)ceil($total / $size));
    $page = min($page, $pages);
    $rows = db_query($sql . $predicate . $sort . ' LIMIT ?,?', true, [...$parameters, ($page - 1) * $size, $size]);
    $error = $total === 0 ? '`$No results found`0' : '';
    return [$rows, $error, $total, $page];
}
