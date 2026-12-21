"""The game clock in the test database, for the web tests (maintenance tasks 128 and 134, issues #196 and #209).

The game keeps four game days a real day by default, so the game day turns at 00:00, 06:00, 12:00 and 18:00 UTC (the
settings game_epoch, gameoffsetseconds and daysperday set where). A player whose last new day is an earlier game day is
sent to newday.php by their next page, and a test that was in the middle of a page flow then reads the new day's page
where it expected its own. A slow run that crosses a boundary does exactly that: the account verification test did, in
CI, at 05:59:48 to 06:00:02 UTC, and the update check test at 12:00:05.

pin() puts the day's start a minute ago (game_epoch thirty days and a minute before now, the installer's shape, and no
day offset), so the next turn is a whole game day less a minute away, and restore() puts the two settings back exactly
as they were, so a later class sees the clock it saw before. daysperday is never changed.

`query` is the class's own database helper: query(sql, parameters) returning the rows as dicts.

Every web test class that follows accounts through game pages derives from ClockPinned (task 134), which pins the clock
for the whole class and puts it back also when the class failed, so a class gets that without a line of its own.
test_game_clock.py fails for a web test class that starts a PHP server and neither derives from it nor says why it
must not (`clock_opt_out`).
"""
import functools
import time
import unittest

SETTINGS = ('game_epoch', 'gameoffsetseconds')


def pin(query, now=None):
    """Pin the clock; returns what restore() needs: {setting: value, or None when the setting did not exist}. A pin that
    fails part way puts the settings back before it raises."""
    saved = {name: None for name in SETTINGS}
    for row in query('SELECT setting,value FROM settings WHERE setting IN (?,?)', list(SETTINGS)):
        saved[row['setting']] = row['value']
    now = int(time.time() if now is None else now)
    try:
        write(query, 'game_epoch', time.strftime('%Y-%m-%d %H:%M:%S +0000', time.gmtime(now - 60 - 30 * 86400)))
        write(query, 'gameoffsetseconds', '0')
    except BaseException:
        try:
            restore(query, saved)
        except Exception:
            pass
        raise
    return saved


def restore(query, saved):
    """Put the settings pin() read back: a setting that did not exist is removed again."""
    for name in SETTINGS:
        write(query, name, saved[name])


def write(query, name, value):
    query('DELETE FROM settings WHERE setting=?', [name])
    if value is not None:
        query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)])


def put_back(cls):
    """Restore the clock the class pinned, once; nothing when it pinned nothing (or has put it back already)."""
    saved = cls.__dict__.get('_clock_saved')
    if saved is not None:
        cls._clock_saved = None
        restore(cls.query, saved)


def _pin_after(set_up):
    @functools.wraps(set_up)
    def set_up_class(cls):
        if cls.__dict__.get('_clock_setting_up'):
            # A base class's setUpClass, called by the subclass's: the subclass pins when its own setup is done.
            return set_up(cls)
        cls._clock_setting_up = True
        try:
            set_up(cls)
        finally:
            cls._clock_setting_up = False
        if cls.clock_opt_out:
            return
        try:
            cls._clock_saved = pin(cls.query)
        except BaseException:
            # The pin is the last step and the class is set up, so its own tearDownClass undoes the rest, which
            # unittest does not run for a failed setUpClass.
            try:
                cls.tearDownClass()
            except Exception:
                pass
            raise
    return set_up_class


def _restore_before(tear_down):
    @functools.wraps(tear_down)
    def tear_down_class(cls):
        # Before the class's own teardown, which stops its database helper and removes its configuration; the teardown
        # runs also when the restore fails.
        try:
            put_back(cls)
        finally:
            tear_down(cls)
    return tear_down_class


class ClockPinned(unittest.TestCase):
    """The base of a web test class that follows accounts through game pages.

    The class's game clock is pinned for all of its tests, as the last step of its setUpClass (a subclass that calls its
    base class's setUpClass pins when its own is done, once), and put back at the start of its tearDownClass, which then
    runs the class's own teardown in a finally, so a failing restore does not skip it. A class whose setUpClass fails is
    never pinned, and unittest runs no tearDownClass for it. The class needs a `query` classmethod, the rows of one
    statement as dicts, and nothing else: a setUpClass or tearDownClass is wrapped as the class defines it, so none of
    them calls the helper.

    A class about the clock itself (or one that does not keep the settings table) sets `clock_opt_out` to the reason, a
    sentence in the class: it is then left as it was, and test_game_clock.py shows the reason.
    """
    clock_opt_out = None

    def __init_subclass__(cls, **kwargs):
        super().__init_subclass__(**kwargs)
        if 'setUpClass' in cls.__dict__:
            cls.setUpClass = classmethod(_pin_after(cls.__dict__['setUpClass'].__func__))
        if 'tearDownClass' in cls.__dict__:
            cls.tearDownClass = classmethod(_restore_before(cls.__dict__['tearDownClass'].__func__))

    @classmethod
    def tearDownClass(cls):
        put_back(cls)
