<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/** Fixed shipped registry. Archive-only modules are never discovered or imported.
 * @return list<string>
 */
function resurrection_bundled_modules(): array {
    return ['cedrikspotions','contracts','crazyaudrey','dag','darkhorse','drinks','fairy','findgem','findgold',
        'foilwench','game_dice','game_fivesix','game_stones','glowingstream','goldmine','lovers','outhouse',
        'racedwarf','raceelf','racehuman','racetroll','sethsong','specialtydarkarts','specialtymysticpower','specialtythiefskills','villages'];
}

/**
 * Each bundled module's version, as its file's getmoduleinfo() declares it (tests/unit/UpgradeTest.php checks that the
 * two agree). lib/common.php compares the installed modules' stored versions with these on every request, and the upgrade
 * command upgrades a module whose stored version is older (lib/upgrade.php), so a module's version is read here
 * without loading every module file per request.
 * @return array<string, string>
 */
function resurrection_bundled_module_versions(): array {
    return ['cedrikspotions' => '2.6', 'contracts' => '1.2', 'crazyaudrey' => '1.1', 'dag' => '1.5', 'darkhorse' => '1.1', 'drinks' => '1.1',
        'fairy' => '1.1', 'findgem' => '1.1', 'findgold' => '1.1', 'foilwench' => '1.1', 'game_dice' => '1.1',
        'game_fivesix' => '1.7', 'game_stones' => '1.1', 'glowingstream' => '1.1', 'goldmine' => '1.0', 'lovers' => '1.1',
        'outhouse' => '2.0', 'racedwarf' => '1.3', 'raceelf' => '1.2', 'racehuman' => '1.2', 'racetroll' => '1.2',
        'sethsong' => '1.2', 'specialtydarkarts' => '1.1', 'specialtymysticpower' => '1.0', 'specialtythiefskills' => '1.0', 'villages' => '1.7.0'];
}

/** The module tables a module's install writes its own rows into, with the column that names the module. */
const RESURRECTION_INSTALL_MODULE_TABLES = ['modules', 'module_settings', 'module_hooks', 'module_event_hooks', 'module_userprefs', 'module_objprefs'];

/** Called only inside the locked fresh-install path: every bundled module, inactive (the command's install in one go). */
function resurrection_install_bundled_modules(): void {
    foreach (resurrection_bundled_modules() as $module) { resurrection_install_bundled_module($module); }
}

/**
 * One bundled module, inactive. Called only inside the locked fresh-install path. Safe to run again (maintenance task
 * 74, issue #101): an install that stopped inside it left some of its rows, so its rows in the module tables are
 * removed first. The bundled modules' own installs make no table and add no other row twice (racedwarf looks for its
 * companion first).
 */
function resurrection_install_bundled_module(string $module): void {
    global $session, $mostrecentmodule;
    if (!in_array($module, resurrection_bundled_modules(), true)) { throw new RuntimeException('Not a bundled module.'); }
    $previous = $session ?? null;
    $session = ['loggedin' => false, 'user' => ['acctid' => 0, 'name' => 'Installer', 'superuser' => 0, 'loggedin' => false, 'prefs' => []]];
    try {
        $GLOBALS['fresh_install_phase'] = 'bundled-module:' . $module;
        foreach (RESURRECTION_INSTALL_MODULE_TABLES as $table) {
            db_query('DELETE FROM ' . db_prefix($table) . ' WHERE modulename=?', true, [$module]);
        }
        unset($GLOBALS['module_settings'][$module]);
        require_once 'modules/' . $module . '.php';
        $info = ($module . '_getmoduleinfo')();
        if (!empty($info['requires'])) { throw new RuntimeException('Bundled dependency plan requires review.'); }
        $mostrecentmodule = $module;
        db_query('INSERT INTO ' . db_prefix('modules') . ' (modulename,formalname,moduleauthor,active,filename,installdate,installedby,category,infokeys,version,download,description,filemoddate) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', true,
            [$module, $info['name'], $info['author'], 0, $module . '.php', date('Y-m-d H:i:s'), 'Installer',
             $info['category'], '|' . implode('|', array_keys($info)) . '|', $info['version'], $info['download'] ?? '', $info['description'] ?? '', date('Y-m-d H:i:s', filemtime('modules/' . $module . '.php'))]);
        foreach ($info['settings'] ?? [] as $key => $descriptor) {
            if (!is_string($key)) { continue; }
            $parts = explode('|', is_array($descriptor) ? $descriptor[0] : $descriptor, 2);
            if (isset($parts[1])) { set_module_setting($key, $parts[1], $module); }
        }
        if (($module . '_install')() === false) { throw new RuntimeException('Bundled module installation failed.'); }
    } finally { $session = $previous; }
}

/**
 * The modules a fresh install activates unless the operator chooses none: 1.1.2's installer list
 * (`$recommended_modules` in installer.php at historical-source-1.1.2), limited to the bundled modules, and the bundled
 * modules this version adds to the game (`contracts`, maintenance task 115: the upgrade step 0018 installs and activates
 * it on a game from before). 1.1.2's installer pre-selected that list on a fresh install (installer_stage_8.php calls
 * chooseRecommendedModules() unless upgrading). Every bundled module is on it except game_fivesix and villages (a host
 * switches the Villages module on on purpose, as it changes how the whole game plays).
 * @return list<string>
 */
function resurrection_recommended_modules(): array {
    return ['cedrikspotions','contracts','crazyaudrey','dag','darkhorse','drinks','fairy','findgem','findgold',
        'foilwench','game_dice','game_stones','glowingstream','goldmine','lovers','outhouse',
        'racedwarf','raceelf','racehuman','racetroll','sethsong','specialtydarkarts','specialtymysticpower','specialtythiefskills'];
}

/**
 * Activate installed bundled modules through the module lifecycle API, inside the caller's open transaction, so one
 * failure leaves none of them active once the caller rolls back. Called only by the locked fresh install.
 * @param list<string> $modules
 */
function resurrection_activate_installed_modules(array $modules): void {
    $connection = $GLOBALS['dbinfo']['connection'];
    if (!$connection instanceof PDO || !$connection->inTransaction()) { throw new LogicException('Module activation needs the install transaction.'); }
    foreach ($modules as $module) {
        $GLOBALS['fresh_install_phase'] = 'activate-module:' . $module;
        if (!in_array($module, resurrection_bundled_modules(), true)) { throw new RuntimeException('Not a bundled module.'); }
        if (!resurrection_activate_module($module)) { throw new RuntimeException('Bundled module activation failed.'); }
    }
}
