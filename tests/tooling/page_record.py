"""An account's page record in the test database, for the web tests (maintenance task 20).

The record is three things the game keeps together: the links the account may follow next (accounts.allowednavs), the page
it goes back to (accounts.restorepage) and the copy of the last page it was shown (accounts_output), which badnav.php
shows again after a sign-in. Every page the game draws writes all three at once, so a browser never sees them apart.

A test that changes an account it did not make, and then puts it back, puts back all three: keep() reads the record and
put_back() writes it back whole. Before task 20 some classes put back the links and the return page but not the kept page
(task 19's evidence doc, section 8, item 2), and a later test that signed the same staff member in could land on
badnav.php replaying a page whose links the account no longer held, a state no browser makes.

start_in_village() gives accounts the record of a player standing in the village with nothing kept (the village its one
link and its return page), the start a test signs in from whatever ran before it.

`query` is the class's own database helper: query(sql, parameters) returning the rows as dicts.
"""

# The links of a player who may go to the village (1.1.2's serialized array, as NavigationState stores it).
VILLAGE_NAV = 'a:1:{s:11:"village.php";b:1;}'


def keep(query, acctid):
    """The account's whole page record: its links, its return page and its kept page (None when it has no row)."""
    row = query('SELECT allowednavs,restorepage FROM accounts WHERE acctid=?', [acctid])[0]
    kept = query('SELECT output FROM accounts_output WHERE acctid=?', [acctid])
    return {'allowednavs': row['allowednavs'], 'restorepage': row['restorepage'], 'output': kept[0]['output'] if kept else None}


def put_back(query, acctid, record):
    """Write a record keep() read back whole: the links and the return page with the kept page they belong to."""
    query('UPDATE accounts SET allowednavs=?,restorepage=? WHERE acctid=?', [record['allowednavs'], record['restorepage'], acctid])
    query('DELETE FROM accounts_output WHERE acctid=?', [acctid])
    if record['output'] is not None:
        query('INSERT INTO accounts_output (acctid,output) VALUES (?,?)', [acctid, record['output']])


def start_in_village(query, *acctids):
    """Each account in the village with nothing kept: a sign-in's redirect to the village is a link it may follow."""
    for acctid in acctids:
        put_back(query, acctid, {'allowednavs': VILLAGE_NAV, 'restorepage': 'village.php', 'output': None})
