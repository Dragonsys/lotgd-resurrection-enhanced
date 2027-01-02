<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready

require_once("lib/arraytourl.php");
require_once __DIR__ . "/module_declarations.php";
require_once __DIR__ . "/specialty_mystic.php";
require_once __DIR__ . "/race_human.php";

$injected_modules = array(1=>array(),0=>array());

function resurrection_module_manager(): bool {
    global $session;
    return !empty($session['loggedin']) && (((int)($session['user']['superuser'] ?? 0) & SU_MANAGE_MODULES) !== 0);
}

function injectmodule($modulename,$force=false){
	global $mostrecentmodule,$injected_modules;
	if (!is_string($modulename) || !preg_match('/\\A[A-Za-z][A-Za-z0-9_]*\\z/', $modulename)) { return false; }
    $force = $force && resurrection_module_manager();
    // Only trusted management calls may inspect an inactive module.
	if ($force) $force = 1; else $force = 0;

	//early escape if we already called injectmodule this hit with the
	//same args.
	if (isset($injected_modules[$force][$modulename])) {
		$mostrecentmodule=$modulename;
		return $injected_modules[$force][$modulename];
	}

	$modulename = modulename_sanitize($modulename);
	$modulefilename = "modules/{$modulename}.php";
	if (file_exists($modulefilename)){
		tlschema("module-{$modulename}");
		$sql = "SELECT active,filemoddate,infokeys,version FROM " . db_prefix("modules") . " WHERE modulename=?";
        $result = db_query($sql, true, [$modulename]);
		if (!$force) {
			//our chance to abort if this module isn't currently installed
			//or doesn't meet the prerequisites.
			if (db_num_rows($result)==0) {
				tlschema();
				$injected_modules[$force][$modulename]=false;
				return false;
			}
			$row = db_fetch_assoc($result);
			if ($row['active']){ } else {
				tlschema();
				$injected_modules[$force][$modulename]=false;
				return false;
			}
		}
		require_once($modulefilename);
		$mostrecentmodule = $modulename;
		$info = "";
		if (!$force){
			//avoid calling the function if we're forcing the module
			$fname = $modulename."_getmoduleinfo";
			$info = $fname();
			if (!isset($info['requires'])) $info['requires'] = array();
			if (!is_array($info['requires'])) {
                $injected_modules[$force][$modulename] = false;
                tlschema();
                return false;
            }
			if (!isset($info['download'])) $info['download']="";
			if (!isset($info['description'])) $info['description']="";
			if (!module_check_requirements($info['requires'])) {
				$injected_modules[$force][$modulename]=false;
				tlschema();
				return false;
			}
		}
        // Runtime injection must never install or upgrade code as a side effect.
        // Explicit authorized module lifecycle operations own those changes.

		tlschema();
		$injected_modules[$force][$modulename]=true;
		return true;
	}else{
		$injected_modules[$force][$modulename]=false;
		return false;
	}
}

/*
 * Returns the status of a module as a bitfield
 *
 * @param string $modulename The module name
 * @param string $version The version to check for (false for don't care)
 * @return int The status codes for the module
 */
function module_status($modulename, $version=false) {
	global $injected_modules;

	$modulename = modulename_sanitize($modulename);
	$modulefilename = "modules/$modulename.php";
	$status = MODULE_NO_INFO;
	if (file_exists($modulefilename)) {
		$sql = "SELECT active,filemoddate,infokeys,version FROM " . db_prefix("modules") . " WHERE modulename=?";
        $result = db_query($sql, true, [$modulename]);
		if (db_num_rows($result) > 0) {
			// The module is installed
			$status = MODULE_INSTALLED;
			$row = db_fetch_assoc($result);
			if ($row['active']) {
				// Module is here and active
				$status |= MODULE_ACTIVE;
				// In this case, the module could have been force injected or
				// not.  We still want to mark it either way.
				if (array_key_exists($modulename, $injected_modules[0]) &&
						$injected_modules[0][$modulename])
					$status |= MODULE_INJECTED;
				if (array_key_exists($modulename, $injected_modules[1]) &&
						$injected_modules[1][$modulename])
					$status |= MODULE_INJECTED;
			} else {
				// Force-injected modules can be injected but not active.
				if (array_key_exists($modulename, $injected_modules[1]) &&
						$injected_modules[1][$modulename])
					$status |= MODULE_INJECTED;
			}
			// Check the version number
			if ($version===false) {
				$status |= MODULE_VERSION_OK;
			} else {
				if (module_compare_versions($row['version'], $version) < 0) {
					$status |= MODULE_VERSION_TOO_LOW;
				} else {
					$status |= MODULE_VERSION_OK;
				}
			}
		} else {
			// The module isn't installed
			$status = MODULE_NOT_INSTALLED;
		}
	} else {
		// The module file doesn't exist.
		$status = MODULE_FILE_NOT_PRESENT;
	}
	return $status;
}


/**
 * Determines if a module is activated
 *
 * @param string $modulename The module name
 * @return bool If the module is active or not
 */
function is_module_active($modulename){
	return (module_status($modulename) & MODULE_ACTIVE);
}

/**
 * Determines if a module is installed
 *
 * @param string $modulename The module name
 * @param string $version The version to check for
 * @return bool If the module is installed
 */
function is_module_installed($modulename,$version=false){
	// Status will say the version is okay if we don't care about the
	// version or if the version is actually correct
	return (module_status($modulename, $version) & (MODULE_INSTALLED|MODULE_VERSION_OK)) === (MODULE_INSTALLED|MODULE_VERSION_OK);
}

/**
 * Checks if the module requirements are satisfied.  Should a module require
 * other modules to be installed and active, then optionally makes them so
 *
 * @param array $reqs Requirements of a module from _getmoduleinfo()
 * @return bool If successful or not
 */
function module_check_requirements($reqs, $forceinject=false){
    global $mostrecentmodule;
    static $checking = [];
    if (!is_array($reqs)) return false;
    $oldmodule = $mostrecentmodule;
    try {
        foreach ($reqs as $name => $descriptor) {
            if (!is_string($name) || !preg_match('/\\A[A-Za-z][A-Za-z0-9_]*\\z/', $name)
                || !is_string($descriptor)) return false;
            $version = explode('|', $descriptor, 2)[0];
            if (!preg_match('/\\A[0-9]+(?:\\.[0-9]+)*\\z/', $version) || isset($checking[$name])) return false;
            if (!is_module_installed($name, $version) || !is_module_active($name)) return false;
            $checking[$name] = true;
            try {
                require_once 'modules/' . $name . '.php';
                $metadata = ($name . '_getmoduleinfo')();
                if (!is_array($metadata) || !module_check_requirements($metadata['requires'] ?? [], false)) return false;
                if ($forceinject && !injectmodule($name)) return false;
            } finally { unset($checking[$name]); }
        }
        return true;
    } finally { $mostrecentmodule = $oldmodule; }
}

/**
 * Blocks a module from being able to hook for the rest of the page hit.
 * Please note, any hooks already executed by the blocked module will
 * not be undone, so this function is pretty flaky all around.
 *
 * The only way to use this safely would be to block/unblock modules from
 * the everyhit hook and make sure to shortcircuit for any page other than
 * the one you care about.
 *
 * @param mixed $modulename The name of the module you wish to block or true if you want to block all modules.
 * @return void
 */
$block_all_modules = false;
$blocked_modules = array();
function blockmodule($modulename) {
	global $blocked_modules, $block_all_modules, $currenthook;

	if ($modulename === true) {
		$block_all_modules = true;
		return;
	}
	$blocked_modules[$modulename]=1;
}

/**
 * Unblocks a module from being able to hook for the rest of the page hit.
 * Please note, any hooks already blocked for the module being unblocked
 * have been lost, so this function is pretty flaky all around.
 *
 * The only way to use this safely would be to block/unblock modules from
 * the everyhit hook and make sure to shortcircuit for any page other than
 * the one you care about.
 *
 * @param mixed $modulename The name of the module you wish to unblock or true if you want to unblock all modules.
 * @return void
 */
$unblocked_modules = array();
function unblockmodule($modulename) {
	global $unblocked_modules, $block_all_modules;

	if ($modulename === true) {
		$block_all_modules = false;
		return;
	}
	$unblocked_modules[$modulename]=1;
}

$module_preload = array();
/**
 * Preloads data for multiple modules in one shot rather than
 * having to make SQL calls for each hook, when many of the hooks
 * are found on every page.
 * @param array $hooknames Names of hooks whose attached modules should be preloaded.
 * @return bool Success
 */
function mass_module_prepare($hooknames){
	sort($hooknames);
	$Pmodules = db_prefix("modules");
	$Pmodule_hooks = db_prefix("module_hooks");
	$Pmodule_settings = db_prefix("module_settings");
	$Pmodule_userprefs = db_prefix("module_userprefs");

	global $modulehook_queries;
	global $module_preload;
	global $module_settings;
	global $module_prefs;
	global $session;

	//collect the modules who attach to these hooks.
	$sql =
		"SELECT
			$Pmodule_hooks.modulename,
			$Pmodule_hooks.location,
			$Pmodule_hooks.function,
			$Pmodule_hooks.whenactive
		FROM
			$Pmodule_hooks
		INNER JOIN
			$Pmodules
		ON	$Pmodules.modulename = $Pmodule_hooks.modulename
		WHERE
			active = 1
		AND	location IN (" . implode(',', array_fill(0, max(1, count($hooknames)), '?')) . ")
		ORDER BY
			$Pmodule_hooks.location,
			$Pmodule_hooks.priority,
			$Pmodule_hooks.modulename";
	// Bound: 1.1.2 pasted the hook and module names in quoted.
	$hooknames = array_values(array_map('strval', $hooknames));
	$result = db_query_cached($sql,"moduleprepare-".md5(join($hooknames)), 900, $hooknames === [] ? [''] : $hooknames);
	$modulenames = array();
	while ($row = db_fetch_assoc($result)){
		$modulenames[$row['modulename']] = $row['modulename'];
		if (!isset($module_preload[$row['location']])) {
			$module_preload[$row['location']] = array();
			$modulehook_queries[$row['location']] = array();
		}
		//a little black magic trickery: formatting entries in
		//$modulehook_queries the same way that db_query_cached
		//returns query results.
		array_push($modulehook_queries[$row['location']],$row);
		$module_preload[$row['location']][$row['modulename']] = $row['function'];
	}
	//SQL IN() placeholders for the modules involved here.
	$modulenames = array_values(array_map('strval', $modulenames));
	$modulelist = implode(',', array_fill(0, max(1, count($modulenames)), '?'));
	$moduleparameters = $modulenames === [] ? [''] : $modulenames;

	//Load the settings for the modules on these hooks.
	$sql =
		"SELECT
			modulename,
			setting,
			value
		FROM
			$Pmodule_settings
		WHERE
			modulename IN ($modulelist)";
	$result = db_query($sql, true, $moduleparameters);
	while ($row = db_fetch_assoc($result)){
		$module_settings[$row['modulename']][$row['setting']] = $row['value'];
	}

	//Load the current user's prefs for the modules on these hooks.
	$sql =
		"SELECT
			modulename,
			setting,
			userid,
			value
		FROM
			$Pmodule_userprefs
		WHERE
			modulename IN ($modulelist)
		AND	userid = ?";
	$result = db_query($sql, true, [...$moduleparameters, (int)$session['user']['acctid']]);
	while ($row = db_fetch_assoc($result)){
		$module_prefs[$row['userid']][$row['modulename']][$row['setting']] = $row['value'];
	}
	return true;
}

/**
 * One value as modulehook()'s debug comment writes it (the "Debug output" staff flag, SU_DEBUG_OUTPUT): an array as
 * array(N), an object as object(Class), null as "null", a boolean as "true" or "false", a number or a string as
 * itself; text cut to 25 characters, as 1.1.2 cut it, then escaped with htmlentities(), so that no value can end
 * the HTML comment early ("-->" is written "--&gt;").
 *
 * Maintenance task 22b: 1.1.2 passed every value that was not an array or an object to substr(), and PHP 8 refuses
 * a null there, which stopped every page that raises a hook with a null argument (Accounts and Bans: user.php's
 * clanranks hook) with a 500 for the staff member with the flag.
 *
 * @param mixed  $val     The value
 * @param string $charset The game's character set (the charset setting)
 * @return string Text safe inside an HTML comment
 */
function resurrection_hook_comment_value($val, $charset){
	if (is_array($val)) return "array(".count($val).")";
	if (is_object($val)) return "object(".get_class($val).")";
	if ($val === null) return "null";
	if (is_bool($val)) return $val ? "true" : "false";
	if (is_scalar($val)) {
		$text = (string)$val;
	} else {
		$text = get_debug_type($val);
	}
	return htmlentities(substr($text, 0, 25), ENT_COMPAT, $charset);
}

/**
 * An event that should be triggered
 *
 * @param string $hookname The name of the event to raise
 * @param array $args Arguments that should be passed to the event handler
 * @param bool $allowinactive Allow inactive modules
 * @param bool $only Only this module?
 * @return array The args modified by the event handlers
 */
$currenthook = "";
function modulehook($hookname, $args=false, $allowinactive=false, $only=false){
	global $navsection, $mostrecentmodule;
	global $blocked_modules, $block_all_modules, $unblocked_modules;
	global $output, $session, $modulehook_queries;
	global $currenthook;
	$lasthook = $currenthook;
	$currenthook = $hookname;
	static $hookcomment = array();
	if ($args===false) $args = array();
	$active = "";
	if (!$allowinactive) $active = " ". db_prefix("modules") .".active=1 AND";
	if (!is_array($args)){
		$where = $mostrecentmodule;
		if (!$where) {
			global $SCRIPT_NAME;
			$where = $SCRIPT_NAME;
		}
		debug("Args parameter to modulehook $hookname from $where is not an array.");
	}
	if ($session['user']['superuser'] & SU_DEBUG_OUTPUT && !isset($hookcomment[$hookname])){
		// Maintenance task 22b: every value is written by resurrection_hook_comment_value(), so a null, a boolean or a
		// number no longer stops the page (PHP 8 refuses substr(null)), and no value can end the comment early.
		$charset = getsetting("charset", "ISO-8859-1");
		rawoutput("<!--Module Hook: ".resurrection_hook_comment_value($hookname, $charset)."; allow inactive: ".($allowinactive?"true":"false")."; only this module: ".($only!==false?resurrection_hook_comment_value($only, $charset):"any module"));
		if (!is_array($args)) {
			$arg = resurrection_hook_comment_value($args, $charset) . " (NOT AN ARRAY!)";
			rawoutput("  arg: $arg");
		} else {
			reset($args);
			while (list($key,$val)=resurrection_array_next($args)){
				$arg = resurrection_hook_comment_value($key, $charset)." = ".resurrection_hook_comment_value($val, $charset);
				rawoutput("  arg: $arg");
			}
		}
		rawoutput("  -->");
		$hookcomment[$hookname]=true;
	}
	if (isset($modulehook_queries[$hookname]) //This data was pre fetched in mass_module_prepare
		&& $allowinactive == false //We only ever prefetch for active modules, if we're doing inactive, do the regular query.
		){
		$result = $modulehook_queries[$hookname];
	}else{
		$sql =
			"SELECT
				" . db_prefix("module_hooks") . ".modulename,
				" . db_prefix("module_hooks") . ".location,
				" . db_prefix("module_hooks") . ".function,
				" . db_prefix("module_hooks") . ".whenactive
			FROM
				" . db_prefix("module_hooks") . "
			INNER JOIN
				" . db_prefix("modules") . "
			ON	" . db_prefix("modules") . ".modulename = " . db_prefix("module_hooks") . ".modulename
			WHERE
				$active
				" . db_prefix("module_hooks") . ".location=?
			ORDER BY
				" . db_prefix("module_hooks") . ".priority,
				" . db_prefix("module_hooks") . ".modulename";
		$result = db_query_cached($sql,"hook-".$hookname, 900, [(string)$hookname]);
	}
	// $args is an array passed by value and we take the output and pass it
	// back through
	// Try at least and fix up a bogus arg so it doesn't cause additional
	// problems later.
	if (!is_array($args)) {
		$args = array('bogus_args'=>$args);
	}

	// Save off the mostrecent module since having that change can change
	// behaviour especially if a module calls modulehooks itself or calls
	// library functions which cause them to be called.
	$mod = $mostrecentmodule;

	while ($row = db_fetch_assoc($result)){
		// If we are only running hooks for a specific module, skip all
		// others.
		if ($only !== false && $row['modulename']!=$only) continue;
		// Skip any module invocations which should be blocked.

		if (!array_key_exists($row['modulename'],$blocked_modules)){
			$blocked_modules[$row['modulename']] = false;
		}
		if (!array_key_exists($row['modulename'],$unblocked_modules)){
			$unblocked_modules[$row['modulename']] = false;
		}
		if (($block_all_modules || $blocked_modules[$row['modulename']]) &&
				!$unblocked_modules[$row['modulename']]) {
			continue;
		}

		if (injectmodule($row['modulename'], $allowinactive)) {
			$oldnavsection = $navsection;
			tlschema("module-{$row['modulename']}");
			// Pass the args into the function and reassign them to the
			// result of the function.
			// Note: each module gets the previous module's modified return
			// value if more than one hook here.
			// Order of operations could become an issue, modules are called
			// in alphabetical order by their module name (not display name).

			// Test the condition code
			if (!array_key_exists('whenactive',$row)) $row['whenactive'] = '';
			$cond = trim($row['whenactive']);
			if ($cond == "" || module_condition($cond) == true) {
				// call the module's hook code
				$outputbeforehook = $output;
				$output="";
/*******************************************************/
				$starttime = getmicrotime();
/*******************************************************/
                try {
                    $res = resurrection_invoke_module_hook($row, $hookname, $args);
                } catch (Throwable $error) {
                    $output = $outputbeforehook;
                    $navsection = $oldnavsection;
                    $mostrecentmodule = $mod;
                    $currenthook = $lasthook;
                    tlschema();
                    throw $error;
                }
/*******************************************************/
				$endtime = getmicrotime();
				if (($endtime - $starttime >= 1.00 && ($session['user']['superuser'] & SU_DEBUG_OUTPUT))){
					debug("Slow Hook (".round($endtime-$starttime,2)."s): $hookname - {$row['modulename']}`n");
				}
/*******************************************************/
				$outputafterhook = $output;
				$output=$outputbeforehook;
				// test to see if we had any output and if the module allows
				// us to collapse it
				$testout = trim(sanitize_html($outputafterhook));
				if (!is_array($res)) {
					trigger_error("<b>{$row['function']}</b> did not return an array in the module <b>{$row['modulename']}</b> for hook <b>$hookname</b>.",E_USER_WARNING);
					$res = $args;
				}
				if ($testout >"" &&
						$hookname!="collapse{" &&
						$hookname!="}collapse" &&
						$hookname!="collapse-nav{" &&
						$hookname!="}collapse-nav" &&
						!array_key_exists('nocollapse',$res)) {
					//restore the original output's reference
					modulehook("collapse{",
						array("name"=>'a-'.$row['modulename']));
					$output .= $outputafterhook;
					modulehook("}collapse");
				} else {
					$output .= $outputafterhook;
				}
				// Clear the collapse flag
				unset($res['nocollapse']);
				//handle return arguments.
				if (is_array($res)) $args = $res;
			}

			//revert the translation namespace
			tlschema();
			//revert nav section after we're done here.
			$navsection = $oldnavsection;
		}
	}

	// The race the game itself provides (maintenance task 174, issue #281) answers the hooks the race modules answer, after
	// them, so a module that asks for the names of the races finds it among them, and before the specialty it provides.
	if ($only === false && in_array($hookname, RESURRECTION_HUMAN_HOOKS, true)) {
		$args = resurrection_human_hook($hookname, $args);
	}

	// The specialty the game itself provides (maintenance task 171, issue #281) answers the hooks the specialty modules
	// answer, after them, so a module that asks for the names or the colours of the specialties finds it among them.
	if ($only === false && in_array($hookname, RESURRECTION_MYSTIC_HOOKS, true)) {
		$args = resurrection_mystic_hook($hookname, $args);
	}

	$mostrecentmodule=$mod;
	$currenthook = $lasthook;

	// And hand them back so they can be used.
	return $args;
}

/**
 * The names of the active modules that have a hook on $hookname, in the order modulehook() calls them (the hook's
 * priority, then the module's name), each once. A caller that must know which module changed an answer (the `scene`
 * hook's `file`, maintenance task 111) calls modulehook($hookname, $args, false, $module) for each in turn. That makes
 * the same chain of calls as one modulehook($hookname, $args), with each module given the previous one's answer.
 *
 * @return list<string>
 */
function module_hook_modules($hookname){
	$sql =
		"SELECT
			" . db_prefix("module_hooks") . ".modulename
		FROM
			" . db_prefix("module_hooks") . "
		INNER JOIN
			" . db_prefix("modules") . "
		ON	" . db_prefix("modules") . ".modulename = " . db_prefix("module_hooks") . ".modulename
		WHERE
			" . db_prefix("modules") . ".active=1 AND
			" . db_prefix("module_hooks") . ".location=?
		ORDER BY
			" . db_prefix("module_hooks") . ".priority,
			" . db_prefix("module_hooks") . ".modulename";
	$names = array();
	foreach (db_query($sql, true, [(string)$hookname]) as $row) {
		if (!in_array($row['modulename'], $names, true)) $names[] = $row['modulename'];
	}
	return $names;
}

$module_settings = array();
function get_all_module_settings($module=false){
	//returns an associative array of all the settings for the given module
	global $module_settings,$mostrecentmodule;
	if ($module === false) $module = $mostrecentmodule;

	load_module_settings($module);
	return $module_settings[$module];
}

/** Database hook rows may select only the conventional bundled hook entrypoint. */
function resurrection_invoke_module_hook($row, $hookname, $args) {
    $callback = $row['modulename'] . '_dohook';
    if ($row['function'] !== $callback || !is_callable($callback)) {
        throw new DomainException('Unsupported module hook callback.');
    }
    $daily = $hookname === 'newday-runonce' && defined('RESURRECTION_MAINTENANCE_DAY');
    $receipt = 'mh:' . substr(hash('sha256', $callback), 0, 17);
    if ($daily) {
        $rows = db_query('SELECT value FROM ' . db_prefix('settings') . ' WHERE setting=?', true, [$receipt]);
        if (($rows[0]['value'] ?? '') === RESURRECTION_MAINTENANCE_DAY) return $args;
        $GLOBALS['dbinfo']['connection']->beginTransaction();
    }
    try {
        $result = $callback($hookname, $args);
        if (!is_array($result)) throw new UnexpectedValueException('Module hook returned invalid state.');
        if ($daily) {
            db_query('INSERT INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', true, [$receipt, RESURRECTION_MAINTENANCE_DAY]);
            $GLOBALS['dbinfo']['connection']->commit();
        }
        return $result;
    } catch (Throwable $error) {
        if ($daily && $GLOBALS['dbinfo']['connection']->inTransaction()) $GLOBALS['dbinfo']['connection']->rollBack();
        if ($daily) {
            clearsettings();
            $GLOBALS['module_settings'] = [];
            $GLOBALS['module_prefs'] = [];
        }
        throw $error;
    }
}

function get_module_setting($name,$module=false){
	global $module_settings,$mostrecentmodule;
	if ($module === false) $module = $mostrecentmodule;

	load_module_settings($module);
	if (isset($module_settings[$module][$name])) {
		return $module_settings[$module][$name];
	}else{
		$info = get_module_info($module);
		if (isset($info['settings'][$name])){
			if (is_array($info['settings'][$name])) {
				$v = $info['settings'][$name][0];
				$x = explode("|", $v);
			} else {
				$x = explode("|",$info['settings'][$name]);
			}
			if (isset($x[1])){
				return $x[1];
			}
		}
		return NULL;
	}
}

function set_module_setting($name,$value,$module=false){
    if ($name === 'showFormTabIndex') return true;
    global $module_settings,$mostrecentmodule;
    if ($module === false) $module = $mostrecentmodule;
    load_module_settings($module);
    db_query('INSERT INTO ' . db_prefix('module_settings') . ' (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=?', true,
        [$module, $name, (string)$value, (string)$value]);
    invalidatedatacache('modulesettings-' . $module);
    $module_settings[$module][$name] = $value;
}

function increment_module_setting($name, $value=1, $module=false){
	global $module_settings,$mostrecentmodule;
	$value = (float)$value;
	if ($module === false) $module = $mostrecentmodule;
	load_module_settings($module);
	if (isset($module_settings[$module][$name])){
		// Bound: 1.1.2 pasted the names in (the setting name with addslashes()) and the number unquoted.
		db_query("UPDATE " . db_prefix("module_settings") . " SET value=value+? WHERE modulename=? AND setting=?", true, [$value, (string)$module, (string)$name]);
	}else{
		db_query("INSERT INTO " . db_prefix("module_settings") . " (modulename,setting,value) VALUES (?,?,?)", true, [(string)$module, (string)$name, (string)$value]);
	}
	invalidatedatacache("modulesettings-$module");
	$module_settings[$module][$name] += $value;
}

function clear_module_settings($module=false){
	global $module_settings,$mostrecentmodule;
	if ($module === false) $module = $mostrecentmodule;
	if (isset($module_settings[$module])){
		debug("Deleted module settings cache for $module.");
		unset($module_settings[$module]);
		invalidatedatacache("modulesettings-$module");
	}
}

function load_module_settings($module){
    global $module_settings;
    if (!is_string($module) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module)) { throw new InvalidArgumentException('Invalid module name.'); }
    if (!isset($module_settings[$module])) {
        $module_settings[$module] = [];
        $rows = db_query('SELECT setting,value FROM ' . db_prefix('module_settings') . ' WHERE modulename=?', true, [$module]);
        foreach ($rows as $row) { $module_settings[$module][$row['setting']] = $row['value']; }
    }
}


function module_delete_objprefs($objtype, $objid)
{
	db_query("DELETE FROM " . db_prefix("module_objprefs") . " WHERE objtype=? AND objid=?", true, [(string)$objtype, (string)$objid]);
	massinvalidate("objpref-$objtype-$objid");
}

function get_module_objpref($type, $objid, $name, $module=false){
	global $mostrecentmodule;
	if ($module === false) $module = $mostrecentmodule;
	$result = db_query('SELECT value FROM '.db_prefix('module_objprefs').' WHERE modulename=? AND objtype=? AND setting=? AND objid=?',true,[$module,$type,$name,$objid]);
	if (db_num_rows($result)>0){
		$row = db_fetch_assoc($result);
		return $row['value'];
	}
	//we couldn't find this elsewhere, load the default value if it exists.
	$info = get_module_info($module);
	if (isset($info['prefs-'.$type][$name])){
		if (is_array($info['prefs-'.$type][$name])) {
			$v = $info['prefs-'.$type][$name][0];
			$x = explode("|", $v);
		} else {
			$x = explode("|",$info['prefs-'.$type][$name]);
		}
		if (isset($x[1])){
			return $x[1];
		}
	}
	return NULL;
}

function set_module_objpref($objtype,$objid,$name,$value,$module=false){
	global $mostrecentmodule;
	if ($module === false) $module = $mostrecentmodule;
	db_query('INSERT INTO '.db_prefix('module_objprefs').' (modulename,objtype,setting,objid,value) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE value=?',true,[$module,$objtype,$name,$objid,(string)$value,(string)$value]);
	invalidatedatacache("objpref-$objtype-$objid-$name-$module");
}

function increment_module_objpref($objtype,$objid,$name,$value=1,$module=false) {
	global $mostrecentmodule;
	$value = (float)$value;
	if ($module === false) $module = $mostrecentmodule;
	// Bound: 1.1.2 pasted the names and the object ID in.
	$result= db_query("UPDATE " . db_prefix("module_objprefs") . " SET value=value+? WHERE modulename=? AND setting=? AND objtype=? AND objid=?", true,
		[$value, (string)$module, (string)$name, (string)$objtype, (int)$objid]);
	if (db_affected_rows($result)==0){
		//if the update did not do anything, insert the row
		db_query("INSERT INTO " . db_prefix("module_objprefs") . "(modulename,objtype,setting,objid,value) VALUES (?,?,?,?,?)", true,
			[(string)$module, (string)$objtype, (string)$name, (int)$objid, (string)$value]);
	}
	invalidatedatacache("objpref-$objtype-$objid-$name-$module");
}


function module_delete_userprefs($user){
	db_query("DELETE FROM " . db_prefix("module_userprefs") . " WHERE userid=?", true, [(int)$user]);
}

$module_prefs=array();
function get_all_module_prefs($module=false,$user=false){
	global $module_prefs,$mostrecentmodule,$session;
	if ($module === false) $module = $mostrecentmodule;
	if ($user === false) $user = $session['user']['acctid'];
	load_module_prefs($module,$user);

	return $module_prefs[$user][$module];
}

function get_module_pref($name,$module=false,$user=false){
	global $module_prefs,$mostrecentmodule,$session;
	if ($module === false) $module = $mostrecentmodule;
	if ($user===false) {
		if(isset($session['user']['loggedin']) && $session['user']['loggedin']) $user = $session['user']['acctid'];
		else $user = 0;
	}

	if (isset($module_prefs[$user][$module][$name])) {
		return $module_prefs[$user][$module][$name];
	}

	//load here, not before
	load_module_prefs($module,$user);
	//check if *now* it's loaded
	if (isset($module_prefs[$user][$module][$name])) {
		return $module_prefs[$user][$module][$name];
	}

	if (!is_module_active($module)) return NULL;

	//we couldn't find this elsewhere, load the default value if it exists.
	$info = get_module_info($module);
	if (isset($info['prefs'][$name])){
		if (is_array($info['prefs'][$name])) {
			$v = $info['prefs'][$name][0];
			$x = explode("|", $v);
		} else {
			$x = explode("|",$info['prefs'][$name]);
		}
		if (isset($x[1])){
			set_module_pref($name,$x[1],$module,$user);
			return $x[1];
		}
	}
	return NULL;
}

function set_module_pref($name,$value,$module=false,$user=false){
	global $module_prefs,$mostrecentmodule,$session;
	if ($module === false) $module = $mostrecentmodule;
	if ($user === false) $uid=$session['user']['acctid'];
	else $uid = $user;
	load_module_prefs($module, $uid);

	//don't write to the DB if the user isn't logged in.
	if (!$session['user']['loggedin'] && !$user) {
		// We do need to save to the loaded copy here however
		$module_prefs[$uid][$module][$name] = $value;
		return;
	}

    db_query('INSERT INTO ' . db_prefix('module_userprefs') . ' (modulename,setting,userid,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=?', true,
        [$module, $name, (int)$uid, (string)$value, (string)$value]);
	$module_prefs[$uid][$module][$name] = $value;
}

function increment_module_pref($name,$value=1,$module=false,$user=false){
	global $module_prefs,$mostrecentmodule,$session;
	$value = (float)$value;
	if ($module === false) $module = $mostrecentmodule;
	if ($user === false) $uid=$session['user']['acctid'];
	else $uid = $user;
	load_module_prefs($module, $uid);

	//don't write to the DB if the user isn't logged in.
	if (!$session['user']['loggedin'] && !$user) {
		// We do need to save to the loaded copy here however
		$module_prefs[$uid][$module][$name] += $value;
		return;
	}

	if (isset($module_prefs[$uid][$module][$name])){
		// Bound: 1.1.2 pasted the names and the account ID in.
		db_query("UPDATE " . db_prefix("module_userprefs") . " SET value=value+? WHERE modulename=? AND setting=? AND userid=?", true, [$value, (string)$module, (string)$name, (int)$uid]);
		$module_prefs[$uid][$module][$name] += $value;
	}else{
		db_query("INSERT INTO " . db_prefix("module_userprefs"). " (modulename,setting,userid,value) VALUES (?,?,?,?)", true, [(string)$module, (string)$name, (int)$uid, (string)$value]);
		$module_prefs[$uid][$module][$name] = $value;
	}
}

function clear_module_pref($name,$module=false,$user=false){
 	global $module_prefs,$mostrecentmodule,$session;
	if ($module === false) $module = $mostrecentmodule;
	if ($user === false) $uid=$session['user']['acctid'];
	else $uid = $user;
	load_module_prefs($module, $uid);

	//don't write to the DB if the user isn't logged in.
	if (!$session['user']['loggedin'] && !$user) {
		// We do need to trash the loaded copy here however
		unset($module_prefs[$uid][$module][$name]);
		return;
	}

	if (isset($module_prefs[$uid][$module][$name])){
		db_query("DELETE FROM " . db_prefix("module_userprefs") . " WHERE modulename=? AND setting=? AND userid=?", true, [(string)$module, (string)$name, (int)$uid]);
	}
	unset($module_prefs[$uid][$module][$name]);
}

function load_module_prefs($module,$user=false){
    global $module_prefs,$session;
    if ($user === false) $user = $session['user']['acctid'];
    if (!is_string($module) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module)) { throw new InvalidArgumentException('Invalid module name.'); }
    if (!isset($module_prefs[$user][$module])) {
        $module_prefs[$user][$module] = [];
        $rows = db_query('SELECT setting,value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=?', true, [$module, (int)$user]);
        foreach ($rows as $row) { $module_prefs[$user][$module][$row['setting']] = $row['value']; }
    }
}

function get_module_info($shortname){
	global $mostrecentmodule;

	$moduleinfo = array();

	// Save off the mostrecent module.
	$mod = $mostrecentmodule;

	if(injectmodule($shortname,true)) {
		$fname = $shortname."_getmoduleinfo";
		if (function_exists($fname)){
			tlschema("module-$shortname");
			$moduleinfo = $fname();
			tlschema();
			// Don't pick up this text unless we need it.
			if (!isset($moduleinfo['name']) ||
					!isset($moduleinfo['category']) ||
					!isset($moduleinfo['author']) ||
					!isset($moduleinfo['version'])) {
				$ns = translate_inline("Not specified","common");
			}
			if (!isset($moduleinfo['name']))
				$moduleinfo['name']="$ns ($shortname)";
			if (!isset($moduleinfo['category']))
				$moduleinfo['category']="$ns ($shortname)";
			if (!isset($moduleinfo['author']))
				$moduleinfo['author']="$ns ($shortname)";
			if (!isset($moduleinfo['version']))
				$moduleinfo['version']="0.0";
			if (!isset($moduleinfo['download']))
				$moduleinfo['download'] = "";
			if (!isset($moduleinfo['description']))
				$moduleinfo['description'] = "";
		}
		if (!is_array($moduleinfo) || count($moduleinfo)<2){
			$mf = translate_inline("Missing function","common");
			$moduleinfo = array(
					"name"=>"$mf ({$shortname}_getmoduleinfo)",
					"version"=>"0.0",
					"author"=>"$mf ({$shortname}_getmoduleinfo)",
					"category"=>"$mf ({$shortname}_getmoduleinfo)",
					"download"=>"",
				);
		}
	} else {
		// This module couldn't be injected at all.
		return array();
	}
	$mostrecentmodule = $mod;
	if (!isset($moduleinfo['requires']))
		$moduleinfo['requires'] = array();
	return $moduleinfo;
}

function module_wipehooks() {
	global $mostrecentmodule;
	//lock the module hooks table.
	$sql = "LOCK TABLES ".db_prefix("module_hooks")." WRITE";
	db_query($sql);

	//invalidate data caches for module hooks associated with this module.
	$result = db_query("SELECT location FROM ".db_prefix("module_hooks")." WHERE modulename=?", true, [(string)$mostrecentmodule]);
	while ($row = db_fetch_assoc($result)){
		invalidatedatacache("hook-".$row['location']);
	}
	invalidatedatacache("moduleprepare");

	debug("Removing all hooks for $mostrecentmodule");
	db_query("DELETE FROM " . db_prefix("module_hooks"). " WHERE modulename=?", true, [(string)$mostrecentmodule]);
	//unlock the module hooks table.
	$sql = "UNLOCK TABLES";
	db_query($sql);

	db_query("DELETE FROM " . db_prefix("module_event_hooks") . " WHERE modulename=?", true, [(string)$mostrecentmodule]);

}

function module_addeventhook($type, $chance){
	global $mostrecentmodule;
	debug("Adding an event hook on $type events for $mostrecentmodule");
	db_query("DELETE FROM " . db_prefix("module_event_hooks") . " WHERE modulename=? AND event_type=?", true, [(string)$mostrecentmodule, (string)$type]);
	db_query("INSERT INTO " . db_prefix("module_event_hooks") . " (event_type,modulename,event_chance) VALUES (?,?,?)", true, [(string)$type, (string)$mostrecentmodule, (string)$chance]);
	invalidatedatacache(resurrection_event_cache_name($type, false));
	invalidatedatacache(resurrection_event_cache_name($type, true));
}

function module_drophook($hookname,$functioncall=false){
	global $mostrecentmodule;
	if ($functioncall===false)
		$functioncall=$mostrecentmodule."_dohook";
	db_query("DELETE FROM " . db_prefix("module_hooks") . " WHERE modulename=? AND location=? AND `function`=?", true, [(string)$mostrecentmodule, (string)$hookname, (string)$functioncall]);
	invalidatedatacache("hook-".$hookname);
	invalidatedatacache("moduleprepare");
}

/**
  * Called by modules to register themselves for a game module hook point, with default priority.
  * Modules with identical priorities will execute alphabetically.  Modules can only have one hook on a given hook name,
  * even if they call this function multiple times, unless they specify different values for the functioncall argument.
  *
  * @param string $hookname The hook to receive a notification for
  * @param string $functioncall The function that should be called, if not specified, use {modulename}_dohook() as the function
  * @param string $whenactive An expression that should be evaluated before triggering the event, if not specified, none.
   */
function module_addhook($hookname,$functioncall=false,$whenactive=false){
	module_addhook_priority($hookname,50,$functioncall,$whenactive);
}

/**
  * Called by modules to register themselves for a game module hook point, with a given priority -- lower numbers execute first.
  * Modules with identical priorities will execute alphabetically.  Modules can only have one hook on a given hook name,
  * even if they call this function multiple times, unless they specify different values for the functioncall argument.
  *
  * @param string $hookname The hook to receive a notification for
  * @param integer $priority The priority for this hooking -- lower numbers execute first.  < 50 means earlier-than-normal execution, > 50 means later than normal execution.  Priority only affects execution order compared to other events registered on the same hook, all events on a given hook will execute before the game resumes execution.
  * @param string $functioncall The function that should be called, if not specified, use {modulename}_dohook() as the function
  * @param string $whenactive An expression that should be evaluated before triggering the event, if not specified, none.
   */
function module_addhook_priority($hookname,$priority=50,$functioncall=false,$whenactive=false){
	global $mostrecentmodule;
	module_drophook($hookname,$functioncall);

	if ($functioncall===false) $functioncall=$mostrecentmodule."_dohook";
	if ($whenactive === false) $whenactive = '';

	debug("Adding a hook at $hookname for $mostrecentmodule to $functioncall which is active on condition '$whenactive'");
	//we want to do a replace in case there's any garbage left in this table which might block new clean data from going in.
	//normally that won't be the case, and so this doesn't have any performance implications.
	db_query("REPLACE INTO " . db_prefix("module_hooks") . " (modulename,location,`function`,whenactive,priority) VALUES (?,?,?,?,?)", true,
		[(string)$mostrecentmodule, (string)$hookname, (string)$functioncall, (string)$whenactive, (string)$priority]);
	invalidatedatacache("hook-".$hookname);
	invalidatedatacache("moduleprepare");
}

function module_sem_acquire(){
	//DANGER DANGER WILL ROBINSON
	//use of this function can be EXTREMELY DANGEROUS
	//If there is ANY WAY you can avoid using it, I strongly recommend you
	//do so.  That said, I recognize that at times you need to acquire a
	//semaphore so I'll provide a function to accomplish it.

	//PLEASE make sure you call module_sem_release() AS SOON AS YOU CAN.

	//Since Semaphore support in PHP is a compile time option that is off
	//by default, I'll rely on MySQL's semaphore on table lock.  Note this
	//is NOT as efficient as the PHP semaphore because it blocks other
	//things too.
	//If someone is feeling industrious, a smart function that uses the PHP
	//semaphore when available, and otherwise call the MySQL LOCK TABLES
	//code would be sincerely appreciated.
	$sql = "LOCK TABLES " . db_prefix("module_settings") . " WRITE";
	db_query($sql);
}

function module_sem_release(){
	//please see warnings in module_sem_acquire()
	$sql = "UNLOCK TABLES";
	db_query($sql);
}

/**
 * The data cache entry that holds a place's event rows (maintenance task 22f): the draw's, active modules only, as
 * 1.1.2 named it, "event-<place>"; the trigger list's, inactive modules too, "eventlist-<place>". Another prefix, not
 * a suffix, so that no place's name can make one entry the other's.
 */
function resurrection_event_cache_name($type, $allowinactive=false): string
{
	return ($allowinactive ? "eventlist-" : "event-") . $type;
}

function module_collect_events($type, $allowinactive=false)
{
	global $session, $playermount;
	global $blocked_modules, $block_all_modules, $unblocked_modules;
	$active = "";
	$events = array();
	if (!$allowinactive) $active = " active=1 AND";

	$sql = "SELECT " . db_prefix("module_event_hooks") . ".* FROM " . db_prefix("module_event_hooks") . " INNER JOIN " . db_prefix("modules") . " ON ". db_prefix("modules") . ".modulename = " . db_prefix("module_event_hooks") . ".modulename WHERE $active event_type=? ORDER BY RAND(".e_rand().")";
	// The draw's rows and the trigger list's are two cache entries (maintenance task 22f): 1.1.2 kept both under
	// "event-<place>", so with the data cache on, whichever ran first served the other for 15 minutes, and after a
	// player's draw a developer's list left out the turned-off events.
	$result = db_query_cached($sql,resurrection_event_cache_name($type, $allowinactive), 900, [(string)$type]);
	while ($row = db_fetch_assoc($result)){
        if (!injectmodule($row['modulename'], $allowinactive)) continue;
        $chance = resurrection_event_chance($row['modulename'], $row['event_chance']);
		if ($chance < 0) $chance = 0;
		if ($chance > 100) $chance = 100;
		if (($block_all_modules || array_key_exists($row['modulename'],$blocked_modules) && $blocked_modules[$row['modulename']]) &&
				(!array_key_exists($row['modulename'],$unblocked_modules) || !$unblocked_modules[$row['modulename']])) {
			$chance = 0;
		}
		$events[] = array('modulename'=>$row['modulename'],
				'rawchance' => $chance);
	}

	// Now, normalize all of the event chances
	$sum = 0;
	reset($events);
	foreach($events as $event) {
		$sum += $event['rawchance'];
	}
	reset($events);
	foreach($events as $index=>$event) {
		if ($sum == 0) {
			$events[$index]['normchance'] = 0;
		} else {
			$events[$index]['normchance'] =
				round($event['rawchance']/$sum*100,3);
			// If an event requests 1% chance, don't give them more!
			if ($events[$index]['normchance'] > $event['rawchance'])
				$events[$index]['normchance'] = $event['rawchance'];
		}
	}
	return modulehook("collect-events", $events);
}

function module_events($eventtype, $basechance, $baseLink = false, $defer = false) {
	if ($baseLink === false){
		global $PHP_SELF;
		$baseLink = basename($_SERVER['SCRIPT_NAME'] ?? '') . '?';
	}else{
		//debug("Base link was specified as $baseLink");
		//debug(debug_backtrace());
	}
	if (e_rand(1, 100) <= $basechance) {
		global $PHP_SELF;
		$events = module_collect_events($eventtype);
		$chance = r_rand(1, 100);
		reset($events);
		$sum = 0;
		foreach($events as $event) {
			if ($event['rawchance'] == 0) {
				continue;
			}
			if ($chance > $sum && $chance <= $sum + $event['normchance']) {
				$_POST['i_am_a_hack'] = 'true';
				$op = httpget('op');
				httpset('op', "");
                require_once 'lib/event_security.php';
                if (resurrection_secured_event($event['modulename'])) resurrection_event_context($event['modulename'],$eventtype);
                // A deferred event, such as a search's drawn inside its transaction, is only stored. The search then shows
                // it with its own "Something Special!" heading (handle_event()). Before maintenance task 45 this printed that
                // heading and a "Continue encounter" link to the place, which ran the event.
                if ($defer) {
                    global $session;
                    $session['user']['specialinc']='module:'.$event['modulename'];
                    httpset('op',$op);
                    return 1;
                }
				tlschema("events");
				output("`^`c`bSomething Special!`c`b`0");
				tlschema();
                module_do_event($eventtype, $event['modulename'], false, $baseLink);
				httpset('op', $op);
				return 1;
			}
			$sum += $event['normchance'];
		}
	}
	return 0;
}

function module_do_event($type, $module, $allowinactive=false, $baseLink=false)
{
	global $navsection;

	if ($baseLink === false){
		global $PHP_SELF;
		$baseLink = basename($_SERVER['SCRIPT_NAME'] ?? '') . '?';
	}else{
		//debug("Base link was specified as $baseLink");
		//debug(debug_backtrace());
	}
	// Save off the mostrecent module since having that change can change
	// behaviour especially if a module calls modulehooks itself or calls
	// library functions which cause them to be called.
	if (!isset($mostrecentmodule)) $mostrecentmodule = "";
	$mod = $mostrecentmodule;
	$_POST['i_am_a_hack'] = 'true';
	if(injectmodule($module, $allowinactive)) {
		$oldnavsection = $navsection;
		tlschema("module-$module");
		$fname = $module."_runevent";
        require_once 'lib/event_security.php';
        if (resurrection_secured_event($module)) {
            resurrection_run_event($module,$type,$baseLink,static function () use ($fname,$type,$baseLink) { $fname($type,$baseLink); });
        } else {
            $fname($type,$baseLink);
        }
		tlschema();
		//hook into the running event, but only in *this* running event, not in all
		modulehook("runevent_$module", array("type"=>$type, "baselink"=>$baseLink, "get"=>httpallget(), "post"=>httpallpost()));
		//revert nav section after we're done here.
		$navsection = $oldnavsection;
	}
	$mostrecentmodule=$mod;
}

function event_sort($a, $b)
{
	return strcmp($a['modulename'], $b['modulename']);
}

function module_display_events($eventtype, $forcescript=false) {
	global $PHP_SELF, $session;
	if (!($session['user']['superuser'] & SU_DEVELOPER)) return;
	if ($forcescript === false)
		$script = basename($_SERVER['SCRIPT_NAME'] ?? '');
	else
		$script = $forcescript;
	$events = module_collect_events($eventtype,true);

	if (!is_array($events) || count($events) == 0) return;

	usort($events, "event_sort");

	// The game's own draw (maintenance task 22e): module_events() draws from module_collect_events() without inactive
	// modules, so an active event's Normalized Chance is its chance there. 1.1.2 showed the chance over every listed
	// event, so for staff who manage modules, whose list holds inactive modules' events too, it read 12.5 where the draw
	// gave 16.667.
	$draw = array();
	$active = module_collect_events($eventtype);
	if (is_array($active)) {
		foreach ($active as $event) {
			if (is_array($event) && isset($event['modulename'])) $draw[$event['modulename']] = $event['normchance'] ?? 0;
		}
	}

	tlschema("events");
	output("`n`nSpecial event triggers:`n");
	$name = translate_inline("Name");
	$rchance = translate_inline("Raw Chance");
	$nchance = translate_inline("Normalized Chance");
	// Each row's cells sit in the middle of the row, beside its button (maintenance task 22d): 1.1.2's table cells were
	// middle-aligned by the browser, and the game's tables align theirs to the top (assets/ui/resurrection.css).
	rawoutput("<table cellspacing='1' cellpadding='2' border='0'".resurrection_presentation("event-triggers").">");
	rawoutput("<tr class='trhead'>");
	// The third header wrote the literal "nchance" in 1.1.2, not the translated $nchance (maintenance task 22c).
	rawoutput("<td>$name</td><td>$rchance</td><td>$nchance</td>");
	rawoutput("</tr>");
	$off = translate_inline("Turned off");
	$i = 0;
	foreach($events as $event) {
		// Each event is an associative array of 'modulename',
		// 'rawchance' and 'normchance'
		rawoutput("<tr class='" . ($i%2==0?"trdark":"trlight")."'>");
		$i++;
		if ($event['modulename']) {
			$link = "module-{$event['modulename']}";
			$name = $event['modulename'];
		}
		$rlink = "$script?eventhandler=$link";
		$rlink = str_replace("?&","?",$rlink);
		$first = strpos($rlink, "?");
		$rl1 = substr($rlink, 0, $first+1);
		$rl2 = substr($rlink, $first+1);
		$rl2 = str_replace("?", "&", $rl2);
		$rlink = $rl1 . $rl2;
		$on = (bool)is_module_active($name);
		if (!$on) {
			// An inactive event never runs from its trigger: handle_event() refuses it, 403 "Event unavailable." (a
			// secured one since Phase 6 task 27, every one since maintenance task 22e), so its row names it turned off,
			// with no button (maintenance task 22d for a secured one, 22e for every one). The address stays allowed, so a
			// POST that names it still gets that refusal. Only Manage modules lets the list hold an inactive module.
			rawoutput("<td>" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . " <span class='rz-cell-note'>"
				. htmlspecialchars($off, ENT_QUOTES, 'UTF-8') . "</span></td>");
		} else {
			// A POST form with this session's form token, the event's name on its button (maintenance task 22c):
			// handle_event() starts an event only for that, since the event security work of 2026-09-13 (8ceeb3c), and
			// 1.1.2's link, a GET, answered 403. The address is the link's, allowed under forced navigation as before.
			rawoutput("<td><form method='POST' action='" . htmlspecialchars($rlink, ENT_QUOTES, 'UTF-8') . "'"
				. resurrection_presentation("inline-form") . ">" . resurrection_csrf_field()
				. "<button type='submit' class='" . resurrection_button_class() . "'>"
				. htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "</button></form></td>");
		}
		addnav("", "$rlink");
		rawoutput("<td>{$event['rawchance']}</td>");
		// A turned-off event has no chance in the draw: a dash (maintenance task 22e).
		rawoutput("<td>" . ($on && array_key_exists($name, $draw) ? $draw[$name] : "-") . "</td>");
		rawoutput("</tr>");
	}
	rawoutput("</table>");
}

function module_editor_navs($like, $linkprefix)
{
	// Bound: 1.1.2 pasted the key into the LIKE pattern.
	$sql = "SELECT formalname,modulename,active,category FROM " . db_prefix("modules") . " WHERE infokeys LIKE ? ORDER BY category,formalname";
	$result = db_query($sql, true, ['%|' . $like . '|%']);
	$curcat = "";
	while($row = db_fetch_assoc($result)) {
		if ($curcat != $row['category']) {
			$curcat = $row['category'];
			addnav(array("%s Modules",$curcat));
		}
		//I really think we should give keyboard shortcuts even if they're
		//susceptible to change (which only happens here when the admin changes
		//modules around).  This annoys me every single time I come in to this page.
		addnav_notl(($row['active'] ? "" : "`)") . $row['formalname']."`0",
				$linkprefix . $row['modulename']);
	}
}

function module_objpref_edit($type, $module, $id)
{
    require_once 'lib/typed_editor.php';
    resurrection_object_editor($type,$module,(int)$id,false);
}

function module_compare_versions($a,$b){
	//this function returns -1 when $a < $b, 1 when $a > $b, and 0 when $a == $b
	//insert alternate version detection and comparison algorithms here.

	//default case, typecast as float
	return version_compare((string)$a, (string)$b);
}

/** Lifecycle changes invalidate dependants as well as preloaded hook/event rows. */
function resurrection_invalidate_module_runtime($module) {
    $GLOBALS['injected_modules'] = [0 => [], 1 => []];
    $GLOBALS['modulehook_queries'] = [];
    $GLOBALS['module_preload'] = [];
    unset($GLOBALS['resurrection_exact_buff_owners'], $GLOBALS['resurrection_exact_companion_owners'], $GLOBALS['resurrection_upload_kinds']);
    foreach (['hook-', 'event-', 'eventlist-', 'moduleprepare', 'inject-'] as $prefix) {
        foreach (array_keys($GLOBALS['datacache'] ?? []) as $key) {
            if (str_starts_with($key, $prefix)) invalidatedatacache($key);
        }
        massinvalidate($prefix);
    }
    invalidatedatacache('modulesettings-' . $module);
    unset($GLOBALS['module_settings'][$module]);
}

function activate_module($module){
    if (!resurrection_module_manager()) { return false; }
    require_once 'lib/web_security.php';
    resurrection_require_post();
    return resurrection_activate_module($module);
}

/**
 * activate_module() after its request checks: the module manager's POST, and the locked fresh install (which has no
 * request) for the modules it has just installed. Not installed and not installable here, or unmet requirements, or
 * already active: false.
 */
function resurrection_activate_module($module){
    if (!is_string($module) || !preg_match('/\\A[A-Za-z][A-Za-z0-9_]*\\z/', $module)) { return false; }
	if (!is_module_installed($module)){
		if (!install_module($module)){
			return false;
		}
	}
    $info = get_module_info($module);
    if (!module_check_requirements($info['requires'] ?? [])) { return false; }
	$sql = "UPDATE " . db_prefix("modules") . " SET active=1 WHERE modulename=?";
    db_query($sql, true, [$module]);
    $changed = db_affected_rows();
    resurrection_invalidate_module_runtime($module);
	invalidatedatacache("inject-$module");
	massinvalidate("moduleprepare");
	if ($changed <= 0){
		return false;
	}else{
		return true;
	}
}

function deactivate_module($module){
    if (!resurrection_module_manager()) { return false; }
    require_once 'lib/web_security.php';
    resurrection_require_post();
    if (!is_string($module) || !preg_match('/\\A[A-Za-z][A-Za-z0-9_]*\\z/', $module)) { return false; }
	if (!is_module_installed($module)){
		if (!install_module($module)){
			return false;
		}else{
			//modules that weren't installed go to deactivated state by default in install_module
			return true;
		}
	}
	$sql = "UPDATE " . db_prefix("modules") . " SET active=0 WHERE modulename=?";
    db_query($sql, true, [$module]);
    $changed = db_affected_rows();
    resurrection_invalidate_module_runtime($module);
	invalidatedatacache("inject-$module");
	massinvalidate("moduleprepare");
	if ($changed <= 0){
		return false;
	}else{
		return true;
	}
}

/**
 * Uninstall a module. Its own uninstall script runs first (it may still read its settings, and dag and drinks drop
 * their tables, which commits implicitly), then its entry, hooks, settings and preferences go in one transaction. The
 * module is deactivated before anything else, so a failure partway never leaves a half-removed module running. On a
 * failure the page says what was and was not removed, the response is 500, and the result is false; the module is
 * then still installed (inactive) and can be uninstalled again to finish.
 */
function uninstall_module($module){
    global $dbinfo, $mostrecentmodule;
    if (!resurrection_module_manager()) { return false; }
    require_once 'lib/web_security.php';
    resurrection_require_post();
    if (!is_string($module) || !preg_match('/\\A[A-Za-z][A-Za-z0-9_]*\\z/', $module)) { return false; }
	if (!injectmodule($module,true)) {
		return false;
	}
    $connection = $dbinfo['connection'];
    if ($connection->inTransaction()) { throw new LogicException('Nested module uninstall.'); }
    db_query('UPDATE ' . db_prefix('modules') . ' SET active=0 WHERE modulename=?', true, [$module]);
    resurrection_invalidate_module_runtime($module);
    $scriptRan = false;
    try {
		$fname = $module."_uninstall";
		output("Running module uninstall script`n");
		tlschema("module-{$module}");
        try { $fname(); } finally { tlschema(); }
        $scriptRan = true;
        $mostrecentmodule = $module;
        // The page lists each deletion only once all of them are kept.
        $before = $GLOBALS['output'] ?? '';
        $connection->beginTransaction();
        try {
            output("Deleting module entry`n");
            db_query('DELETE FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module]);
            output("Deleting module hooks`n");
            db_query('DELETE FROM ' . db_prefix('module_hooks') . ' WHERE modulename=?', true, [$module]);
            db_query('DELETE FROM ' . db_prefix('module_event_hooks') . ' WHERE modulename=?', true, [$module]);
            output("Deleting module settings`n");
            db_query('DELETE FROM ' . db_prefix('module_settings') . ' WHERE modulename=?', true, [$module]);
            output("Deleting module user prefs`n");
            db_query('DELETE FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=?', true, [$module]);
            output("Deleting module object prefs`n");
            db_query('DELETE FROM ' . db_prefix('module_objprefs') . ' WHERE modulename=?', true, [$module]);
            $connection->commit();
        } catch (Throwable $error) {
            if ($connection->inTransaction()) { $connection->rollBack(); }
            $GLOBALS['output'] = $before;
            throw $error;
        }
    } catch (Throwable $error) {
        error_log('Module uninstall of ' . $module . ' failed: ' . $error->getMessage());
        resurrection_invalidate_module_runtime($module);
        if ($scriptRan) {
            output("`\$The module uninstall script ran, but deleting its entry, hooks, settings, user prefs and object prefs failed, so none of them were deleted.  The module is still installed and is now inactive.  Uninstall it again to finish.`0`n");
        } else {
            output("`\$The module uninstall script failed.  Its entry, hooks, settings, user prefs and object prefs were not deleted.  The module is still installed and is now inactive.`0`n");
        }
        http_response_code(500);
        return false;
    }
    resurrection_invalidate_module_runtime($module);
	invalidatedatacache("inject-$module");
	massinvalidate("moduleprepare");
	return true;
}

/**
 * Stores the default of every setting a module declares with one ("label,type|default") where no row exists, and leaves
 * a stored value as it is. A fresh install does it when the module is installed; an upgrade does it for the settings
 * a new version of the module added, so the upgraded database holds the rows a fresh install does (issue #40).
 *
 * @param array<string, mixed> $info the module's _getmoduleinfo() answer
 */
function resurrection_seed_module_settings(string $module, array $info): void {
    foreach ($info['settings'] ?? [] as $key => $descriptor) {
        if (!is_string($key)) { continue; }
        $parts = explode('|', is_array($descriptor) ? $descriptor[0] : $descriptor, 2);
        if (isset($parts[1])) {
            db_query('INSERT INTO ' . db_prefix('module_settings') . ' (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting=VALUES(setting)', true, [$module, $key, $parts[1]]);
        }
    }
}

function install_module($module, $force=true){
    if (!resurrection_module_manager()) { return false; }
    require_once 'lib/web_security.php';
    resurrection_require_post();
    if (!is_string($module) || !preg_match('/\\A[A-Za-z][A-Za-z0-9_]*\\z/', $module)) { return false; }
    global $session;
    if (!injectmodule($module, true)) { return false; }
    if (!$force && is_module_installed($module)) { return true; }
    $info = get_module_info($module);
    // Preflight before modifying existing metadata. Reinstallation always leaves
    // the module inactive until an explicit successful activation request.
    if (!module_check_requirements($info['requires'] ?? [])) { return false; }
    $columns = ['modulename','formalname','moduleauthor','active','filename','installdate','installedby','category','infokeys','version','download','description','filemoddate'];
    $values = [$module, $info['name'], $info['author'], 0, $module . '.php', date('Y-m-d H:i:s'),
        $session['user']['name'] ?? 'Administrator', $info['category'], resurrection_module_infokeys($info),
        $info['version'], $info['download'] ?? '', $info['description'] ?? '', date('Y-m-d H:i:s', filemtime('modules/' . $module . '.php'))];
    $updates = [];
    foreach (array_slice($columns, 1) as $column) { $updates[] = db_identifier($column) . '=VALUES(' . db_identifier($column) . ')'; }
    db_query('INSERT INTO ' . db_prefix('modules') . ' (' . implode(',', array_map('db_identifier', $columns)) . ') VALUES (' . implode(',', array_fill(0, count($columns), '?')) . ') ON DUPLICATE KEY UPDATE ' . implode(',', $updates), true, $values);
    try {
        resurrection_seed_module_settings($module, $info);
        return ($module . '_install')() !== false;
    } finally {
        resurrection_invalidate_module_runtime($module);
        invalidatedatacache('inject-' . $module);
        massinvalidate('moduleprepare');
    }
}

/**
 * A bundled module's upgrade, run only by the locked upgrade command (lib/upgrade.php) for an installed module whose
 * stored version is older than its file's. It is 1.1.2's module upgrade, which injectmodule() ran on any request once
 * the module's file changed: the module's hooks are removed and its own install function runs again, which adds them
 * back and makes whatever changes the new version needs; then its entry gets the new metadata. Resurrection never
 * upgrades a module as a side effect of a request (injectmodule() above), so the upgrade command does it explicitly.
 *
 * Unlike 1.1.2, the entry is updated last: an install function can change tables, which MySQL and MariaDB commit at
 * once, so a failure partway leaves the old version recorded and the next upgrade runs the module's upgrade again (an
 * install function checks before it changes, as 1.1.2 already required of it, since it ran on every upgrade). The
 * module's active state and its settings and preferences are kept, as in 1.1.2.
 */
function resurrection_upgrade_module($module): bool {
    global $mostrecentmodule;
    if (!is_string($module) || !preg_match('/\\A[A-Za-z][A-Za-z0-9_]*\\z/', $module) || !file_exists('modules/' . $module . '.php')) { return false; }
    if (!db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module])) { return false; }
    require_once 'modules/' . $module . '.php';
    tlschema("module-{$module}");
    try { $info = ($module . '_getmoduleinfo')(); } finally { tlschema(); }
    if (!is_array($info) || !isset($info['name'], $info['author'], $info['category'], $info['version'])) { return false; }
    if (!module_check_requirements($info['requires'] ?? [])) { return false; }
    $mostrecentmodule = $module;
    module_wipehooks();
    resurrection_seed_module_settings($module, $info);
    tlschema("module-{$module}");
    try { $installed = ($module . '_install')() !== false; } finally { tlschema(); }
    resurrection_invalidate_module_runtime($module);
    invalidatedatacache('inject-' . $module);
    massinvalidate('moduleprepare');
    if (!$installed) { return false; }
    db_query('UPDATE ' . db_prefix('modules') . ' SET moduleauthor=?, category=?, formalname=?, description=?, filemoddate=?, infokeys=?, version=?, download=? WHERE modulename=?', true,
        [$info['author'], $info['category'], $info['name'], $info['description'] ?? '', date('Y-m-d H:i:s', filemtime('modules/' . $module . '.php')),
         resurrection_module_infokeys($info), $info['version'], $info['download'] ?? '', $module]);
    return true;
}

/**
  * Evaluates a PHP Expression
  *
  * @param string $condition The PHP condition to evaluate
  * @return bool The result of the evaluated expression
  */
function module_condition($condition) {
    global $session;
    require_once 'src/Game/Expression.php';
    return (bool)\Resurrection\Game\Expression::evaluate($condition, $session['user'] ?? []);
}

/**
 * The chance of a module's event. A module that answers `<module>_eventchance($stored)` is asked first, with the chance
 * it stored, and gives the chance for this player or null for a chance it leaves to the game (maintenance task 170, issue
 * #281: the Dark Horse Tavern's stored name was one the core knew). Every other chance is read in the fixed vocabulary of
 * Expression; a persisted string never selects a PHP function (the module's name does, and its file is loaded by now).
 */
function resurrection_event_chance($module, $expression) {
    require_once 'src/Game/Expression.php';
    $function = $module . '_eventchance';
    $chance = function_exists($function) ? $function((string)$expression) : null;
    return $chance ?? \Resurrection\Game\Expression::evaluate($expression);
}

function get_module_install_status(){
	// Collect the names of all installed modules.
	$seenmodules = array();
	$seencats = array();
	$sql = "SELECT modulename,category FROM " . db_prefix("modules");
	$result = @db_query($sql);
	if ($result !== false){
		while ($row = db_fetch_assoc($result)) {
			$seenmodules[$row['modulename'].".php"] = true;
			if (!array_key_exists($row['category'], $seencats))
				$seencats[$row['category']] = 1;
			else
				$seencats[$row['category']]++;
		}
	}

	$uninstmodules = array();
	if ($handle = opendir("modules")){
		$ucount=0;
		while (false !== ($file = readdir($handle))){
			if ($file[0] == ".") continue;
			if (preg_match("/\\.php$/", $file) && !isset($seenmodules[$file])){
				$ucount++;
				$uninstmodules[] = substr($file, 0, strlen($file)-4);
			}
		}
	}
	closedir($handle);
	sort($uninstmodules);
	return array('installedcategories'=>$seencats,'installedmodules'=>$seenmodules,'uninstalledmodules'=>$uninstmodules, 'uninstcount'=>$ucount);
}

function get_racename($thisuser=true) {
	if ($thisuser === true) {
		global $session;
		return translate_inline($session['user']['race'],"race");
	} else {
		return translate_inline($thisuser,"race");
	}
}

function module_delete_oldvalues($table,$key) {
    require_once 'lib/gamelog.php';
    $total = 0;
    $res = db_query("SELECT modulename FROM ".db_prefix('modules')." WHERE infokeys LIKE ?", true, ['%|' . $key . '|%']);
    while ($row = db_fetch_assoc($res)) {
        $mod = (string)$row['modulename'];
        // A stored record can be out of date with the file: the file replaced without the module's upgrade, or removed
        // without its uninstall. 1.1.2 then read a missing file or a missing section, which on Resurrection is fatal and
        // stopped the whole daily maintenance. Such a module is left as it is until the Modules page brings its record up
        // to date (maintenance task 61).
        if (!preg_match('/\\A[A-Za-z][A-Za-z0-9_]*\\z/', $mod) || !is_file("modules/{$mod}.php")) continue;
        require_once "modules/{$mod}.php";
        $func = $mod."_getmoduleinfo";
        if (!function_exists($func)) continue;
        $info = $func();
        if (!is_array($info) || !isset($info[$key]) || !is_array($info[$key])) continue;
		$keys = array_filter(array_keys($info[$key]), "module_pref_filter");
		$keys = array_values(array_map('strval', $keys));
        // Bound: 1.1.2 pasted the module name and the setting names (with addslashes()) in.
        if ($keys === []) continue;
        db_query("DELETE FROM ".db_prefix($table)." WHERE modulename=? AND setting NOT IN (" . implode(',', array_fill(0, count($keys), '?')) . ")", true, [$mod, ...$keys]);
        $total += db_affected_rows();
    }
    gamelog("Cleaned up $total old values in $table that don't exist anymore", 'maintenance');
}

function module_pref_filter($a){ 
    return !is_numeric($a);
}

?>
