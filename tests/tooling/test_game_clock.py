"""Maintenance task 128 (issue #196): the account verification test failed in CI when the game day turned during it.

These tests need no database: they check the shared helper (tests/tooling/game_clock.py) on a stand-in settings table,
and that the account verification class pins the clock for the whole class and puts it back also when the class fails.
"""
import ast
import calendar
from pathlib import Path
import sys
import time
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parent))
import game_clock  # noqa: E402

TOOLING = Path(__file__).resolve().parent


class StandIn:
    """The settings table, as the helper's statements use it."""

    def __init__(self, settings):
        self.settings = dict(settings)

    def __call__(self, sql, parameters=()):
        if sql == 'SELECT setting,value FROM settings WHERE setting IN (?,?)':
            return [{'setting': name, 'value': self.settings[name]} for name in parameters if name in self.settings]
        if sql == 'DELETE FROM settings WHERE setting=?':
            self.settings.pop(parameters[0], None)
            return []
        if sql == 'INSERT INTO settings (setting,value) VALUES (?,?)':
            self.settings[parameters[0]] = parameters[1]
            return []
        raise AssertionError('unexpected statement: ' + sql)


def seconds_to_next_turn(settings, daysperday=4, now=None):
    """The game day's turn, from the settings the way lib/datetime.php's convertgametime() reads them."""
    now = int(time.time() if now is None else now)
    epoch = calendar.timegm(time.strptime(settings['game_epoch'][:19], '%Y-%m-%d %H:%M:%S'))
    game = (now - int(settings.get('gameoffsetseconds', 0)) - epoch) * daysperday
    return (86400 - game % 86400) // daysperday


def calls(node):
    """Every `name.attribute(...)` call inside `node`, as 'name.attribute'."""
    return [f'{call.func.value.id}.{call.func.attr}' for call in ast.walk(node)
            if isinstance(call, ast.Call) and isinstance(call.func, ast.Attribute) and isinstance(call.func.value, ast.Name)]


class GameClockTests(unittest.TestCase):
    def test_pin_starts_the_game_day_a_minute_ago_and_restore_puts_the_settings_back(self):
        for days in (1, 4, 6):
            db = StandIn({'game_epoch': '2026-01-01 00:00:00 +0000', 'gameoffsetseconds': '3600', 'daysperday': str(days)})
            before = dict(db.settings)
            now = 1_800_000_000 + 21_000
            saved = game_clock.pin(db, now)
            self.assertEqual(str(days), db.settings['daysperday'])
            self.assertEqual('0', db.settings['gameoffsetseconds'])
            self.assertEqual(86400 // days - 60, seconds_to_next_turn(db.settings, days, now))
            self.assertEqual(86400 // days - 61, seconds_to_next_turn(db.settings, days, now + 1))
            game_clock.restore(db, saved)
            self.assertEqual(before, db.settings)

    def test_restore_removes_a_setting_that_did_not_exist(self):
        db = StandIn({'daysperday': '4'})
        saved = game_clock.pin(db, 1_800_000_000)
        self.assertEqual({'game_epoch', 'gameoffsetseconds', 'daysperday'}, set(db.settings))
        game_clock.restore(db, saved)
        self.assertEqual({'daysperday': '4'}, db.settings)

    def test_account_verification_pins_the_clock_for_the_whole_class(self):
        """setUpClass pins as its last step (a failure before it needs no restore) and tearDownClass restores in a
        finally, so a failed class puts the clock back too."""
        path = TOOLING / 'test_account_verification_http.py'
        tree = ast.parse(path.read_text(encoding='utf-8'), str(path))
        methods = {node.name: node for cls in ast.walk(tree) if isinstance(cls, ast.ClassDef) for node in cls.body
                   if isinstance(node, ast.FunctionDef)}
        self.assertIn('game_clock.pin', calls(methods['setUpClass'].body[-1]), 'the pin is the last statement of setUpClass')
        outer = [node for node in methods['tearDownClass'].body if isinstance(node, ast.Try)]
        self.assertTrue(outer, 'tearDownClass has a try')
        restores = [name for statement in outer[0].finalbody for name in calls(statement)]
        self.assertIn('game_clock.restore', restores, 'tearDownClass restores the clock in a finally')


if __name__ == '__main__':
    unittest.main()
