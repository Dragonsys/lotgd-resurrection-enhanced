"""The game clock in the test database, for the web tests (maintenance task 128, issue #196).

The game keeps four game days a real day by default, so the game day turns at 00:00, 06:00, 12:00 and 18:00 UTC (the
settings game_epoch, gameoffsetseconds and daysperday set where). A player whose last new day is an earlier game day is
sent to newday.php by their next page, and a test that was in the middle of a page flow then reads the new day's page
where it expected its own. A slow run that crosses a boundary does exactly that: the account verification test did, in
CI, at 05:59:48 to 06:00:02 UTC.

A web test class that follows an account through several pages pins the clock for the whole class: pin() puts the day's
start a minute ago (game_epoch thirty days and a minute before now, the installer's shape, and no day offset), so the
next turn is a whole game day less a minute away, and restore() puts the two settings back exactly as they were, also
when the class failed, so a later class sees the clock it saw before. daysperday is never changed.

`query` is the class's own database helper: query(sql, parameters) returning the rows as dicts.
"""
import time

SETTINGS = ('game_epoch', 'gameoffsetseconds')


def pin(query, now=None):
    """Pin the clock; returns what restore() needs: {setting: value, or None when the setting did not exist}."""
    saved = {name: None for name in SETTINGS}
    for row in query('SELECT setting,value FROM settings WHERE setting IN (?,?)', list(SETTINGS)):
        saved[row['setting']] = row['value']
    now = int(time.time() if now is None else now)
    write(query, 'game_epoch', time.strftime('%Y-%m-%d %H:%M:%S +0000', time.gmtime(now - 60 - 30 * 86400)))
    write(query, 'gameoffsetseconds', '0')
    return saved


def restore(query, saved):
    """Put the settings pin() read back: a setting that did not exist is removed again."""
    for name in SETTINGS:
        write(query, name, saved[name])


def write(query, name, value):
    query('DELETE FROM settings WHERE setting=?', [name])
    if value is not None:
        query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)])
