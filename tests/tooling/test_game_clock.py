"""Maintenance tasks 128 and 134 (issues #196 and #209): web tests failed in CI when the game day turned during them.

These tests need no database: they check the shared helper (tests/tooling/game_clock.py) on a stand-in settings table,
that the account verification class pins the clock for the whole class and puts it back also when the class fails (task
128), that the base class every web test class derives from (game_clock.ClockPinned) pins and restores in every shape a
class takes (task 134), and that no web test class that starts a PHP server was left without it.
"""
import ast
import calendar
import importlib
import inspect
import io
from pathlib import Path
import sys
import time
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parent))
import game_clock  # noqa: E402

TOOLING = Path(__file__).resolve().parent


class StandIn:
    """The settings table, as the helper's statements use it. `statements` lists every statement run; `fail_when`, when
    set, is called with each statement and its parameters before it runs, and may raise."""

    def __init__(self, settings):
        self.settings = dict(settings)
        self.statements = []
        self.fail_when = None

    def __call__(self, sql, parameters=()):
        self.statements.append(sql)
        if self.fail_when:
            self.fail_when(sql, parameters)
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


START = {'game_epoch': '2026-01-01 00:00:00 +0000', 'gameoffsetseconds': '3600', 'daysperday': '4'}


def fail_once(db, when):
    """The stand-in's next statement for which `when(sql, parameters)` is true raises, as a database that went away."""
    def fail(sql, parameters):
        if when(sql, parameters):
            db.fail_when = None
            raise RuntimeError('the database went away')
    db.fail_when = fail


def run_class(case):
    """Run one test case class on its own; its result."""
    return unittest.TextTestRunner(stream=io.StringIO(), verbosity=0).run(unittest.defaultTestLoader.loadTestsFromTestCase(case))


def writes(db):
    return [sql for sql in db.statements if not sql.startswith('SELECT')]


class ClockPinnedTests(unittest.TestCase):
    """game_clock.ClockPinned on stand-in classes, in the shapes the web test classes take (task 134)."""
    def stand_in(self):
        return StandIn(START)

    def test_the_whole_class_runs_pinned_and_the_clock_is_back_before_the_class_tears_down(self):
        db = self.stand_in()
        seen = []

        class Case(game_clock.ClockPinned):
            query = db

            @classmethod
            def setUpClass(cls):
                seen.append(('set up', dict(db.settings)))

            @classmethod
            def tearDownClass(cls):
                seen.append(('tear down', dict(db.settings)))

            def test_a(self):
                seen.append(('a', seconds_to_next_turn(db.settings)))

            def test_b(self):
                seen.append(('b', seconds_to_next_turn(db.settings)))

        result = run_class(Case)
        self.assertTrue(result.wasSuccessful(), result.errors + result.failures)
        self.assertEqual([('set up', START)], seen[:1], 'the class sets up on the clock it found')
        self.assertEqual(['a', 'b'], [name for name, _ in seen[1:3]])
        for _, seconds in seen[1:3]:
            self.assertGreater(seconds, 86400 // 4 - 120, 'every test runs with the next turn a game day less a minute away')
        self.assertEqual(('tear down', START), seen[3], 'the clock is back when the class tears down')
        self.assertEqual(START, db.settings)

    def test_the_clock_is_put_back_when_a_test_fails_or_errors(self):
        db = self.stand_in()

        class Case(game_clock.ClockPinned):
            query = db

            @classmethod
            def setUpClass(cls):
                pass

            def test_fails(self):
                self.fail('a failing test')

            def test_errors(self):
                raise RuntimeError('an erroring test')

        result = run_class(Case)
        self.assertEqual((1, 1), (len(result.failures), len(result.errors)))
        self.assertEqual(START, db.settings)

    def test_a_class_with_no_tearDownClass_of_its_own_is_put_back_too(self):
        db = self.stand_in()

        class Case(game_clock.ClockPinned):
            query = db

            @classmethod
            def setUpClass(cls):
                pass

            def test_pinned(self):
                self.assertNotEqual(START, db.settings)

        self.assertTrue(run_class(Case).wasSuccessful())
        self.assertEqual(START, db.settings)

    def test_a_setting_that_did_not_exist_is_removed_again(self):
        db = StandIn({'daysperday': '4'})

        class Case(game_clock.ClockPinned):
            query = db

            @classmethod
            def setUpClass(cls):
                pass

            def test_pinned(self):
                self.assertEqual({'game_epoch', 'gameoffsetseconds', 'daysperday'}, set(db.settings))

        self.assertTrue(run_class(Case).wasSuccessful())
        self.assertEqual({'daysperday': '4'}, db.settings)

    def test_a_subclass_that_calls_its_base_setUpClass_pins_once_when_its_own_setup_is_done(self):
        """The shape of test_villages_bundled_http.py: setUpClass calls super().setUpClass() and sets up more."""
        db = self.stand_in()
        order = []

        class Base(game_clock.ClockPinned):
            query = db

            @classmethod
            def setUpClass(cls):
                order.append(('base', len(db.statements)))

            @classmethod
            def tearDownClass(cls):
                order.append(('base down', dict(db.settings)))

        class Sub(Base):
            @classmethod
            def setUpClass(cls):
                super().setUpClass()
                order.append(('sub', len(db.statements)))

            @classmethod
            def tearDownClass(cls):
                order.append(('sub down', dict(db.settings)))
                super().tearDownClass()

            def test_pinned(self):
                self.assertNotEqual(START, db.settings)

        result = run_class(Sub)
        self.assertTrue(result.wasSuccessful(), result.errors + result.failures)
        self.assertEqual([('base', 0), ('sub', 0)], order[:2], 'no statement ran before the subclass finished its setup')
        self.assertEqual([('sub down', START), ('base down', START)], order[2:])
        self.assertEqual(1, db.statements.count('SELECT setting,value FROM settings WHERE setting IN (?,?)'), 'pinned once')
        self.assertEqual(START, db.settings)

    def test_a_class_whose_setUpClass_fails_is_never_pinned(self):
        db = self.stand_in()

        class Base(game_clock.ClockPinned):
            query = db

            @classmethod
            def setUpClass(cls):
                pass

        class Sub(Base):
            @classmethod
            def setUpClass(cls):
                super().setUpClass()
                raise RuntimeError('the fixture failed after the base class set up')

            def test_never_runs(self):
                self.fail('the class failed to set up')

        class Skipped(game_clock.ClockPinned):
            query = db

            @classmethod
            def setUpClass(cls):
                raise unittest.SkipTest('No database')

            def test_never_runs(self):
                self.fail('the class was skipped')

        self.assertEqual(1, len(run_class(Sub).errors))
        self.assertEqual(1, len(run_class(Skipped).skipped))
        self.assertEqual([], db.statements, 'nothing was read or written')
        self.assertEqual(START, db.settings)

    def test_a_class_that_opts_out_is_left_alone(self):
        db = self.stand_in()

        class Case(game_clock.ClockPinned):
            clock_opt_out = 'the test is about the clock'
            query = db

            @classmethod
            def setUpClass(cls):
                pass

            def test_unpinned(self):
                self.assertEqual(START, db.settings)

        self.assertTrue(run_class(Case).wasSuccessful())
        self.assertEqual([], db.statements)

    def test_a_pin_that_fails_part_way_puts_the_clock_back_and_tears_the_class_down(self):
        db = self.stand_in()
        torn_down = []

        class Case(game_clock.ClockPinned):
            query = db

            @classmethod
            def setUpClass(cls):
                fail_once(db, lambda sql, parameters: sql.startswith('INSERT') and parameters[0] == 'gameoffsetseconds')

            @classmethod
            def tearDownClass(cls):
                torn_down.append(True)

            def test_never_runs(self):
                self.fail('the class failed to set up')

        result = run_class(Case)
        self.assertEqual(1, len(result.errors))
        self.assertEqual([True], torn_down, 'unittest runs no tearDownClass for a failed setUpClass; the pin does')
        self.assertEqual(START, db.settings)

    def test_a_failing_restore_does_not_skip_the_classs_own_teardown(self):
        db = self.stand_in()
        torn_down = []

        class Case(game_clock.ClockPinned):
            query = db

            @classmethod
            def setUpClass(cls):
                pass

            @classmethod
            def tearDownClass(cls):
                torn_down.append(True)

            def test_pinned(self):
                fail_once(db, lambda sql, parameters: sql.startswith('DELETE'))

        result = run_class(Case)
        self.assertEqual(1, len(result.errors), 'the failed restore is reported')
        self.assertEqual([True], torn_down)


def web_test_classes():
    """Every test class of tests/tooling (but this file's): (module name, class)."""
    found = []
    for path in sorted(TOOLING.glob('test_*.py')):
        if path.stem == Path(__file__).stem:
            continue
        try:
            module = importlib.import_module(path.stem)
        except unittest.SkipTest:
            continue
        found += [(path.stem, cls) for cls in vars(module).values()
                  if isinstance(cls, type) and issubclass(cls, unittest.TestCase) and cls.__module__ == module.__name__]
    return found


def follows_game_pages(cls):
    """A class that runs the game on a PHP server over the installed test database, by its own source or a base class's
    (a subclass such as test_villages_bundled_http.py's has the server start in its base class)."""
    source = ''.join(inspect.getsource(base) for base in cls.__mro__ if base.__module__.startswith('test_'))
    return 'RESURRECTION_TEST_DB_HOST' in source and ('start_php_server(' in source or "'-S'" in source)


class WebTestClassesTests(unittest.TestCase):
    def test_every_web_test_class_pins_the_clock_or_says_why_not(self):
        """A web test class that signs in and follows pages must derive from game_clock.ClockPinned, so that a run that
        crosses the game day's turn never lands on the new day's page; a class that is about the clock or does not
        keep the settings table sets clock_opt_out to the reason."""
        classes = [(name, cls) for name, cls in web_test_classes() if follows_game_pages(cls)]
        self.assertGreaterEqual(len(classes), 30, 'the scan finds the web test classes: ' + ', '.join(cls.__name__ for _, cls in classes))
        unpinned = [f'{name}.{cls.__name__}' for name, cls in classes if not issubclass(cls, game_clock.ClockPinned)]
        self.assertEqual([], unpinned, 'derive from game_clock.ClockPinned (or set clock_opt_out to the reason)')
        for name, cls in classes:
            with self.subTest(cls=f'{name}.{cls.__name__}'):
                if cls.clock_opt_out:
                    self.assertIsInstance(cls.clock_opt_out, str)
                    self.assertGreaterEqual(len(cls.clock_opt_out), 40, 'say why the class does not pin the clock')
                    continue
                self.assertTrue(callable(getattr(cls, 'query', None)), 'the pin needs the class\'s query(sql, parameters)')
                self.assertTrue(hasattr(cls.setUpClass.__func__, '__wrapped__'), 'the class pins in its setUpClass')

    def test_the_classes_that_do_not_pin_are_these_and_each_says_why(self):
        opted_out = sorted(f'{name}.{cls.__name__}' for name, cls in web_test_classes()
                           if issubclass(cls, game_clock.ClockPinned) and cls.clock_opt_out)
        self.assertEqual(['test_account_verification_http.AccountVerificationHttpTests',
                          'test_web_application.WebApplicationTests',
                          'test_web_ops_http.SetupPageTests'], opted_out)


if __name__ == '__main__':
    unittest.main()
