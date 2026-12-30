<?php
/**
 * An entry of the game's folder, put into a test tree (maintenance task 164, issue #102). The render tests work in a
 * temporary folder that links every entry of the real one and holds its own database configuration. A staff page finds
 * the game's folder from where the file really is (it changes to its parent folder), and a link to a file resolves to the
 * real one, so a linked staff/ would send the page back to the real folder and its configuration. The pages in staff/ are
 * therefore copied into a real staff/ folder of the tree, and every other entry is linked as before.
 */

/** Links $entry of the game's folder $root into the tree $tree, or copies the staff pages for the entry staff. */
function resurrection_test_tree_entry(string $root, string $entry, string $tree): void {
    if ($entry !== 'staff') {
        symlink($root . '/' . $entry, $tree . '/' . $entry);
        return;
    }
    mkdir($tree . '/staff', 0700);
    foreach (glob($root . '/staff/*.php') ?: [] as $page) {
        copy($page, $tree . '/staff/' . basename($page));
    }
}
