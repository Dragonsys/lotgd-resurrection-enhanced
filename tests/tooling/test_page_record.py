"""Maintenance task 20 (Jim's brief, DO 7 and TESTS 8): every web test starts from a clean page record, whatever ran
before it in a shard.

An account's page record is its links (allowednavs), its return page (restorepage) and its kept page (accounts_output),
which the game always writes together (tests/tooling/page_record.py). Before this task the account recovery, account
verification and SMTP classes put the installer's administrator back with the links and the return page they had kept
but not the kept page, so a later class that signed the administrator in could land on badnav.php (task 19's evidence doc,
section 8, item 2). These tests need no database: they check the shared helper on a stand-in table, and that no class's
setup or teardown writes an account's links or return page except through it.
"""
import ast
from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parent))
import page_record  # noqa: E402

TOOLING = Path(__file__).resolve().parent
SETUP = {'setUp', 'setUpClass', 'tearDown', 'tearDownClass'}


# Maintenance task 164, issue #102: a stored return page is the page's address, so a staff page's is staff/<name>.php, while
# the stored links (allowednavs) are keyed by the bare page name.


class StandIn:
    """The two tables, as the helper's statements use them."""

    def __init__(self, accounts, kept):
        self.accounts = accounts
        self.kept = kept

    def __call__(self, sql, parameters):
        if sql == 'SELECT allowednavs,restorepage FROM accounts WHERE acctid=?':
            return [dict(self.accounts[parameters[0]])]
        if sql == 'SELECT output FROM accounts_output WHERE acctid=?':
            return [{'output': self.kept[parameters[0]]}] if parameters[0] in self.kept else []
        if sql == 'UPDATE accounts SET allowednavs=?,restorepage=? WHERE acctid=?':
            self.accounts[parameters[2]] = {'allowednavs': parameters[0], 'restorepage': parameters[1]}
            return []
        if sql == 'DELETE FROM accounts_output WHERE acctid=?':
            self.kept.pop(parameters[0], None)
            return []
        if sql == 'INSERT INTO accounts_output (acctid,output) VALUES (?,?)':
            self.kept[parameters[0]] = parameters[1]
            return []
        raise AssertionError('unexpected statement: ' + sql)


def setup_writes(path):
    """Each statement a class's setup or teardown in `path` holds that writes an account's links or return page."""
    found = []
    for node in ast.walk(ast.parse(path.read_text(encoding='utf-8'), str(path))):
        if isinstance(node, ast.FunctionDef) and node.name in SETUP:
            for inner in ast.walk(node):
                if isinstance(inner, ast.Constant) and isinstance(inner.value, str) and 'UPDATE accounts' in inner.value \
                        and ('allowednavs' in inner.value or 'restorepage' in inner.value):
                    found.append(f'{path.name}:{inner.lineno} {node.name}: {inner.value.strip()[:90]}')
    return found


class PageRecordTests(unittest.TestCase):
    def test_put_back_writes_the_kept_page_with_its_links(self):
        """What keep() read goes back whole: a later page's links, return page and kept page are all replaced."""
        db = StandIn({7: {'allowednavs': 'a:1:{s:14:"superuser.php";b:1;}', 'restorepage': 'staff/superuser.php'}}, {7: '<p>Staff home</p>'})
        record = page_record.keep(db, 7)
        db.accounts[7] = {'allowednavs': 'a:1:{s:17:"configuration.php";b:1;}', 'restorepage': 'staff/configuration.php'}
        db.kept[7] = '<p>Settings</p>'
        page_record.put_back(db, 7, record)
        self.assertEqual({'allowednavs': 'a:1:{s:14:"superuser.php";b:1;}', 'restorepage': 'staff/superuser.php'}, db.accounts[7])
        self.assertEqual('<p>Staff home</p>', db.kept[7])
        # An account with no kept page keeps none.
        db = StandIn({8: {'allowednavs': 'a:0:{}', 'restorepage': 'village.php'}}, {})
        record = page_record.keep(db, 8)
        db.kept[8] = '<p>Forest</p>'
        page_record.put_back(db, 8, record)
        self.assertNotIn(8, db.kept)

    def test_start_in_village_keeps_nothing(self):
        db = StandIn({1: {'allowednavs': 'a:1:{s:17:"configuration.php";b:1;}', 'restorepage': 'staff/configuration.php'},
                      2: {'allowednavs': 'a:0:{}', 'restorepage': 'forest.php'}}, {1: '<p>Settings</p>', 2: '<p>Forest</p>'})
        page_record.start_in_village(db, 1, 2)
        for acctid in (1, 2):
            self.assertEqual({'allowednavs': 'a:1:{s:11:"village.php";b:1;}', 'restorepage': 'village.php'}, db.accounts[acctid])
        self.assertEqual({}, db.kept)

    def test_no_class_writes_an_accounts_links_but_through_the_shared_helper(self):
        """No web test class's setup or teardown writes an account's links or return page itself: they go through
        page_record.py with the kept page. At 5386b90 the account recovery, account verification and SMTP classes put
        the administrator's links and return page back without its kept page, and the update check's set them without
        clearing it."""
        found = [line for path in sorted(TOOLING.glob('test_*.py')) for line in setup_writes(path)]
        self.assertEqual([], found)


if __name__ == '__main__':
    unittest.main()
