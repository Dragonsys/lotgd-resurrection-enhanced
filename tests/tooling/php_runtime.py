"""The PHP binary for tooling tests that run the application's PHP without a database.

Baseline integrity runs every tooling test with the runner's system PHP, which can be older than the PHP this project
supports (composer.json). There such tests skip, with the reason. Modern core installs a supported PHP and sets
RESURRECTION_REQUIRE_PHP=1, which turns any skip here into a failure, so a skip cannot hide a real failure where the
tests matter.

A test that runs PHP and reads what it prints reads it with php_output(), php_json() or php_line(), and starts the code
it gives `php -r` with PHP_STRICT (maintenance task 22f). CI's PHP runs with error_reporting=-1 and display_errors=1 (the
leg workflow's setup-php ini-values), so a PHP message a child raises is printed on its stdout, before what the test
reads: maintenance task 22e's test read "Expecting value: line 2 column 1 (char 1)" for a deprecation it never showed.
With these, any PHP message is a failure that names it.
"""
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
REQUIRE = 'RESURRECTION_REQUIRE_PHP'


# The first statement of PHP code a test runs with `php -r`: any message (a deprecation, a notice, a warning) stops the
# child with an ErrorException that names it, as the game's own error handler does (lib/errorhandling.php).
PHP_STRICT = ('set_error_handler(static function (int $severity, string $message, string $file, int $line): never {'
              ' throw new ErrorException($message, 0, $severity, $file, $line); }); ')


def shown(result, label):
    """What a finished PHP child printed, for a failure's message."""
    return f'{label}: exit {result.returncode}\nstdout:\n{result.stdout[-4000:]}\nstderr:\n{result.stderr[-4000:]}'


def php_output(result, label='PHP child', stderr=True):
    """The stdout of a finished PHP child (a subprocess.CompletedProcess run with text=True and its output captured):
    it must have exited 0 and printed nothing on stderr, where PHP logs every message. Otherwise an AssertionError that
    shows both streams. With stderr=False, for a game command whose exit the test checks itself, what it logs is not
    checked here."""
    if result.returncode != 0 or (stderr and result.stderr != ''):
        raise AssertionError(shown(result, label))
    return result.stdout


def php_json(result, label='PHP child', stderr=True):
    """The JSON a finished PHP child printed, read as php_output() reads it; anything else fails with both streams."""
    output = php_output(result, label, stderr)
    try:
        return json.loads(output)
    except json.JSONDecodeError as error:
        raise AssertionError(f'{error}\n' + shown(result, label)) from None


def php_line(process, label='PHP child'):
    """The next line a running PHP child (a subprocess.Popen with text pipes) printed, without its line break. A child
    that printed nothing more, a PHP message or anything but its line fails the caller's check; when the line is empty
    (a message's first line on CI's PHP is empty), the child is stopped and its streams shown."""
    line = process.stdout.readline()
    if line.strip() == '':
        process.kill()
        out, err = process.communicate(timeout=10)
        raise AssertionError(f'{label}: no line, exit {process.returncode}\nstdout:\n{(line + (out or ""))[-4000:]}\nstderr:\n{(err or "")[-4000:]}')
    return line.rstrip('\n')


def minimum(constraint=None):
    """The lowest PHP (major, minor) that composer.json's "php" constraint allows, such as "~8.4.0 || ~8.5.0"."""
    if constraint is None:
        constraint = json.loads((ROOT / 'composer.json').read_text())['require']['php']
    parts = [re.fullmatch(r'\s*[~^]?(\d+)\.(\d+)(?:\.\d+)?\s*', part) for part in constraint.split('||')]
    if not all(parts):
        raise ValueError(f'Unrecognized PHP constraint in composer.json: {constraint!r}')
    return min(tuple(map(int, part.groups())) for part in parts)


def version(php):
    """The (major, minor) of a PHP binary; a binary that does not answer is an error, never a skip."""
    result = subprocess.run([php, '-n', '-r', 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;'],
                            capture_output=True, text=True, timeout=30)
    match = re.fullmatch(r'(\d+)\.(\d+)', result.stdout.strip())
    if result.returncode != 0 or not match:
        raise RuntimeError(f'Could not read the PHP version of {php}: {result.stdout!r} {result.stderr!r}')
    return tuple(map(int, match.groups()))


def supported_php():
    """The PHP binary to test with. Raises SkipTest when there is none or it is older than the supported minimum,
    unless RESURRECTION_REQUIRE_PHP=1, which makes that a failure instead."""
    php = os.environ.get('PHP_BINARY') or shutil.which('php')
    lowest = minimum()
    reason = None
    if not php:
        reason = 'PHP required; mandatory in Modern core CI'
    else:
        found = version(php)
        if found < lowest:
            reason = (f'PHP {found[0]}.{found[1]} at {php} is older than the supported minimum, PHP {lowest[0]}.{lowest[1]} '
                      '(composer.json); these tests run in Modern core')
    if reason is None:
        return php
    if os.environ.get(REQUIRE) == '1':
        raise RuntimeError(reason + f'; {REQUIRE}=1 requires them to run')
    raise unittest.SkipTest(reason)
