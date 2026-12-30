<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
require_once dirname(__DIR__) . '/src/Compatibility/array_cursor.php';
// addnews ready
// translator ready
// mail ready
require_once("lib/common.php");
require_once("lib/http.php");
require_once("lib/sanitize.php");
check_su_access(SU_MANAGE_MODULES);
tlschema("modulemanage");

// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Modules");

require_once("lib/superusernav.php");
superusernav();

addnav("",$REQUEST_URI);
require_once("lib/module_manager.php");
try {
    $op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'mass', ...RESURRECTION_MODULE_OPS], '');
    $module = \Resurrection\Http\Input::string($_GET, 'module');
    if ($op !== '') {
        // The form posts back only to the URL built from these; nothing else rides along.
        resurrection_module_query($op === 'mass' ? ['op', 'cat'] : ['op', 'module', 'cat']);
        if ($op !== 'mass') resurrection_module_name($module);
    }
} catch (InvalidArgumentException $error) { http_response_code(400); exit('Invalid module request.'); }
$modules = [];
if ($op !== '') {
    $formcat = \Resurrection\Http\Input::string($_GET, 'cat');
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    if ($op === 'mass' && !$post) { http_response_code(405); exit('Use the form on the module manager.'); }
    if (!$post) {
        // GET only shows the confirmation form, bound to the module's state as shown.
        try {
            $state = resurrection_module_state($module);
            resurrection_module_allowed($op, $module, $state);
        } catch (Throwable $error) { resurrection_module_failure($error); }
        $url = resurrection_module_confirm_url($op, $module, $formcat);
        addnav('', $url);
        // Maintenance task 17: the confirmation says what the operation does, in words; Uninstall's says exactly what is
        // lost (lib/module_manager.php). Nothing changes until its button is pressed (a POST with its one-use token).
        $hq = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $formal = $state !== null ? (string)(db_query('SELECT formalname FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module])[0]['formalname'] ?? $module)
            : ($op === 'download' ? $module : (string)(get_module_info($module)['name'] ?? $module));
        if ($op === 'uninstall') {
            [$question, $deleted, $own, $stays] = resurrection_module_uninstall_losses($module);
            $body = '<p>Uninstalling deletes, for good:</p><ul class="rz-module-losses">'
                . implode('', array_map(static fn (string $line): string => '<li>' . $hq($line) . '</li>', $deleted)) . '</ul>'
                . implode('', array_map(static fn (string $line): string => '<p>' . $hq($line) . '</p>', $own)) . '<p>' . $hq($stays) . '</p>';
        } else {
            [$question, $lines] = resurrection_module_confirm_lines($op);
            $body = implode('', array_map(static fn (string $line): string => '<p>' . $hq($line) . '</p>', $lines));
        }
        $back = $formcat !== '' ? 'staff/modules.php?cat=' . rawurlencode($formcat) : 'staff/modules.php';
        addnav('', $back);
        rawoutput("<section class='rz-module-confirm' aria-labelledby='rz-module-confirm-title'><h2 id='rz-module-confirm-title'>" . $hq($question) . "</h2>"
            . "<p class='rz-module-confirm-name'><strong>" . $hq(full_sanitize($formal)) . "</strong> (" . $hq($module) . ")</p>" . $body
            . "<form action='" . $hq($url) . "' method='POST' class='rz-module-confirm-form'>"
            . resurrection_action_fields("module-$op-$module", resurrection_module_context($op, $module, [$module => $state]))
            . "<button type='submit' class='button'>" . $hq(ucfirst($op) . ' ' . full_sanitize($formal)) . "</button> "
            . "<a class='button' href='" . $hq($back) . "'>Cancel</a></form></section>");
        page_footer();
    }
    resurrection_require_post();
    try {
        resurrection_module_lock();
        if ($op === 'mass') {
            // A stale list is a conflict; a box the list did not offer is a bad request. Both before any change.
            [$op, $modules, $confirmed] = resurrection_module_mass_request($formcat);
            $shown = resurrection_module_list($formcat);
            $asks = in_array($op, RESURRECTION_MODULE_MASS_ASKS_FIRST, true) && $modules !== [];
            if ($asks && $confirmed) {
                // The answer to the question below: its own one-use intent, bound to the chosen modules as it showed them.
                [$scope, $context] = resurrection_module_mass_answer_intent($op, $formcat, $modules, $shown);
            } else {
                if ($confirmed) throw new InvalidArgumentException('Unexpected field.');
                $scope = 'module-mass-' . $formcat;
                $context = resurrection_module_context('mass', $formcat, $shown);
            }
            resurrection_consume_action($scope, $context);
            resurrection_module_mass_allowed($op, $modules, $shown);
            if ($asks && !$confirmed) {
                // Maintenance task 18: the list's Deactivate and Uninstall ask first, on a page from the server, as each
                // row's do; nothing changes until the question is answered.
                $label = (string)$_POST[$op];
                resurrection_module_unlock();
                rawoutput(resurrection_module_mass_question($op, $formcat, $modules, $shown, $label));
                page_footer();
            }
        } else {
            if (array_diff(array_keys($_POST), ['csrf_token', 'action_token']) !== []) throw new InvalidArgumentException('Unexpected field.');
            $state = resurrection_module_state($module);
            resurrection_module_allowed($op, $module, $state);
            resurrection_consume_action("module-$op-$module", resurrection_module_context($op, $module, [$module => $state]));
            $modules = [$module];
        }
    } catch (Throwable $error) { resurrection_module_failure($error); }
}
foreach ($modules as $module) {
    if (!resurrection_module_run($op, $module)) break;
}
// Maintenance task 161: a download leaves the page on the list the module has joined.
if ($op === 'download') $_GET['show'] = 'uninstalled';
if ($op !== '') {
    resurrection_module_unlock();
    $op = '';
    httpset('op', '');
}


// Maintenance task 17 (docs/MAINT17-20261203.md, "Modules"): Modules opens on the installed modules, active and inactive,
// in one staff list (lib/admin_table.php); a category (cat=, as before) and the modules not installed (show=uninstalled;
// 1.1.2's landing page) are choices of one filter on the page, which replaced the category links in This page. Each
// count names one module in the singular. Row actions are named: Activate, Reinstall and Install act at once (a POST with
// the row's one-use token); Deactivate and Uninstall open their confirmation page, which asks first and, for Uninstall,
// says what is lost. Settings opens the module's settings page, which links back here.
$install_status = get_module_install_status();
$uninstmodules = $install_status['uninstalledmodules'];
$seencats = $install_status['installedcategories'];
$ucount = (int)$install_status['uninstcount'];
// Maintenance task 161: what the compatible list offers as a download, only while the Game Setting is on.
$offers = resurrection_module_download_current_offers();
ksort($seencats);
$h = static fn ($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
// 1.1.2 printed authors as raw HTML for their <br> line breaks; they are now escaped, with <br> kept as a line break.
$author = static fn ($value) => str_ireplace(['<br>', '<br/>', '<br />'], '`n', (string)$value);
require_once("lib/admin_table.php");

$cat = \Resurrection\Http\Input::string($_GET, 'cat');
if ($cat !== '' && !isset($seencats[$cat])) { $cat = ''; }
$show = \Resurrection\Http\Input::string($_GET, 'show');
$view = $cat !== '' ? 'category' : ($show === 'uninstalled' ? 'uninstalled' : 'installed');
$catUrl = rawurlencode($cat);
$massurl = "staff/modules.php?op=mass&cat=$catUrl";
$installed = array_sum($seencats);

$chips = [[translate_inline('All installed') . ' (' . resurrection_module_count($installed) . ')', 'staff/modules.php', $view === 'installed']];
foreach ($seencats as $category => $count) {
	$chips[] = [(string)$category . ' (' . resurrection_module_count((int)$count) . ')', 'staff/modules.php?cat=' . rawurlencode((string)$category), $view === 'category' && $cat === (string)$category];
}
$chips[] = [translate_inline('Not installed') . ' (' . resurrection_module_count($ucount) . ')', 'staff/modules.php?show=uninstalled', $view === 'uninstalled'];
rawoutput(resurrection_admin_filter(translate_inline('Which modules'), translate_inline('Show'), $chips));

// The cell labels of the installed list and, with the same words, of the list of modules to download.
$labels = ['Select' => translate_inline('Select'), 'Module' => translate_inline('Module'), 'Category' => translate_inline('Category'), 'Status' => translate_inline('Status'),
	'Author' => translate_inline('Author'), 'Installed' => translate_inline('Installed'), 'Actions' => translate_inline('Actions')];

if ($view !== 'uninstalled') {
	$sortby = \Resurrection\Http\Input::choice($_GET, 'sortby', ['active', 'formalname', 'moduleauthor', 'installdate', 'category'], $view === 'category' ? 'installdate' : 'category');
	if ($view === 'category' && $sortby === 'category') $sortby = 'installdate';
	$order = httpget('order');
	$order = ($order !== false && $order !== '' && $order !== '0');
	$base = $view === 'category' ? "staff/modules.php?cat=$catUrl&" : 'staff/modules.php?';
	$rows = $view === 'category'
		? db_query("SELECT * FROM " . db_prefix("modules") . " WHERE category=? ORDER BY " . db_identifier($sortby) . " " . ($order ? "ASC" : "DESC") . ", formalname", true, [$cat])
		: db_query("SELECT * FROM " . db_prefix("modules") . " ORDER BY " . db_identifier($sortby) . " " . ($sortby === 'category' ? ($order ? "DESC" : "ASC") : ($order ? "ASC" : "DESC")) . ", category, formalname", true);
	$active = count(array_filter($rows, static fn ($row) => (int)$row['active'] === 1));
	rawoutput(resurrection_admin_summary(sprintf(translate_inline('%s: %s active, %s inactive.'), $view === 'category' ? sprintf(translate_inline('%s in %s'), resurrection_module_count(count($rows)), $cat) : resurrection_module_count(count($rows)) . ' ' . translate_inline('installed'), number_format($active), number_format(count($rows) - $active))));
	$words = ['active' => [translate_inline('active first'), translate_inline('inactive first')], 'formalname' => [translate_inline('by name, Z to A'), translate_inline('by name')],
		'moduleauthor' => [translate_inline('by author, Z to A'), translate_inline('by author')], 'installdate' => [translate_inline('newest installed first'), translate_inline('oldest installed first')],
		'category' => [translate_inline('by category and name'), translate_inline('by category, Z to A')]];
	$caption = ($view === 'category' ? sprintf(translate_inline('%s modules'), $cat) : translate_inline('Installed modules')) . ', ' . $words[$sortby][$order ? 1 : 0];
	$heading = static function (string $label, string $column, int $default) use ($sortby, $order, $base): array {
		$url = $base . "sortby=$column&order=" . ($sortby === $column ? (int)!$order : $default);
		addnav('', $url);
		return [$label, $url];
	};
	$columns = [];
	if ($view === 'category') $columns[] = translate_inline('Select');
	$columns[] = $heading(translate_inline('Module'), 'formalname', 1);
	if ($view === 'installed') $columns[] = $heading(translate_inline('Category'), 'category', 0);
	$columns[] = $heading(translate_inline('Status'), 'active', 0);
	$columns[] = $heading(translate_inline('Author'), 'moduleauthor', 1);
	$columns[] = $heading(translate_inline('Installed'), 'installdate', 0);
	$columns[] = translate_inline('Actions');
	if ($view === 'category') {
		// The boxes and the buttons under the list belong to this form by their form attribute, so each row's own
		// buttons can be forms of their own.
		addnav("", $massurl);
		rawoutput("<form id='rz-module-mass' action='" . $h($massurl) . "' method='POST'>" . resurrection_action_fields("module-mass-$cat", resurrection_module_context('mass', $cat, resurrection_module_list($cat))) . "</form>");
	}
	rawoutput(resurrection_admin_table_open($caption, $columns));
	if ($rows === []) rawoutput(resurrection_admin_empty(translate_inline('No module is installed.'), count($columns)));
	$group = null;
	$config = (bool)($session['user']['superuser'] & SU_EDIT_CONFIG);
	foreach ($rows as $i => $row) {
		$name = (string)$row['modulename'];
		$rowcat = (string)$row['category'];
		if ($view === 'installed' && $sortby === 'category' && $group !== $rowcat) {
			$group = $rowcat;
			rawoutput(resurrection_admin_group($rowcat, count($columns)));
		}
		// Bundled, or on the compatible list with matching files (maintenance task 26).
		$bundled = resurrection_module_admitted($name);
		rawoutput(resurrection_admin_row($i));
		if ($view === 'category') {
			rawoutput(resurrection_admin_cell($labels['Select']) . "<label><input type='checkbox' form='rz-module-mass' name='module[]'".resurrection_control_id("module-$name")." value='" . $h($name) . "'></label>".resurrection_label_for("module-$name", "Select module", false, $name) . "</td>");
		}
		rawoutput(resurrection_admin_cell($labels['Module']));
		output_notl("`b%s`b %s", $row['formalname'], $row['version']);
		rawoutput("<br><span class='rz-cell-note'>" . $h($name) . "</span>");
		if (isset($row['description']) && $row['description'] !== '') {
			rawoutput("<br>");
			output_notl("%s", $row['description']);
		}
		rawoutput("</td>");
		if ($view === 'installed') {
			rawoutput(resurrection_admin_cell($labels['Category']));
			output_notl("%s", $rowcat);
			rawoutput("</td>");
		}
		rawoutput(resurrection_admin_cell($labels['Status']));
		output_notl($row['active'] ? translate_inline("`@Active`0") : translate_inline("`\$Inactive`0"));
		rawoutput("</td>" . resurrection_admin_cell($labels['Author']));
		output_notl("`#%s`0", $author($row['moduleauthor']));
		rawoutput("</td>" . resurrection_admin_cell($labels['Installed']));
		output_notl("%s", $row['installdate']);
		rawoutput("<br>");
		output_notl(translate_inline("by %s"), $row['installedby']);
		rawoutput("</td>" . resurrection_admin_actions($labels['Actions']));
		$state = [$name => resurrection_module_state($name)];
		$now = static fn (string $op, string $label) => resurrection_admin_post($label, resurrection_module_confirm_url($op, $name, $rowcat),
			resurrection_action_fields("module-$op-$name", resurrection_module_context($op, $name, $state)));
		$actions = '';
		if ($row['active']) {
			$actions .= resurrection_admin_link(translate_inline('Deactivate'), resurrection_module_confirm_url('deactivate', $name, $rowcat));
		} elseif ($bundled) {
			$actions .= $now('activate', translate_inline('Activate'));
		}
		// A module that is neither can only be deactivated: running its code to uninstall or reinstall it is refused.
		if ($bundled) {
			$actions .= $now('reinstall', translate_inline('Reinstall'));
			$actions .= resurrection_admin_link(translate_inline('Uninstall'), resurrection_module_confirm_url('uninstall', $name, $rowcat));
		}
		if ($config) {
			$actions .= strstr((string)$row['infokeys'], "|settings|")
				? resurrection_admin_link(translate_inline('Settings'), "staff/configuration.php?op=modulesettings&module=" . rawurlencode($name))
				: resurrection_admin_note(translate_inline('No settings'));
		}
		if ($offers !== [] && ($update = resurrection_module_download_update($name, $offers)) !== null) {
			$actions .= $now('update', sprintf(translate_inline('Update to %s'), (string)$update['version']));
		}
		rawoutput($actions . resurrection_admin_actions_close() . "</tr>");
	}
	rawoutput(resurrection_admin_table_close());
	if ($view === 'category') {
		rawoutput("<p class='rz-module-mass'><span>" . $h(translate_inline('With the checked modules:')) . "</span> ");
		rawoutput("<button type='submit' form='rz-module-mass' name='activate' class='button' value='" . $h(translate_inline("Activate")) . "'>" . $h(translate_inline("Activate")) . "</button>");
		// Maintenance task 18: Deactivate and Uninstall answer with a question from the server (as each row's do), so they
		// ask first with scripts off too.
		rawoutput("<button type='submit' form='rz-module-mass' name='deactivate' class='button' value='" . $h(translate_inline("Deactivate")) . "'>" . $h(translate_inline("Deactivate")) . "</button>");
		rawoutput("<button type='submit' form='rz-module-mass' name='reinstall' class='button' value='" . $h(translate_inline("Reinstall")) . "'>" . $h(translate_inline("Reinstall")) . "</button>");
		rawoutput("<button type='submit' form='rz-module-mass' name='uninstall' class='button' value='" . $h(translate_inline("Uninstall")) . "'>" . $h(translate_inline("Uninstall")) . "</button></p>");
	} else {
		rawoutput(resurrection_admin_summary(translate_inline('To act on several modules at once, choose a category above: its list has a box on each row.')));
	}
} else {
	$sorting=\Resurrection\Http\Input::choice($_GET, 'sorting', ['name', 'author', 'category', 'shortname'], 'shortname');
	$order=httpget('order');
	$order = ($order !== false && $order !== '' && $order !== '0');
	$moduleinfo=array();
	$sortkeys=array();
	$invalidmodule = array("version"=>"", "author"=>"", "category"=>"", "download"=>"", "invalid"=>true);
	foreach($uninstmodules as $shortname) {
		// Only bundled modules, and compatible modules whose files match the list (maintenance task 26), are ever
		// loaded. Any other file in modules/ (unlisted or changed code, a stray library) is listed as not installable
		// without running it; 1.1.2 ran every file here just to list it.
		$refusal = resurrection_module_refusal($shortname);
		if ($refusal !== null) {
			$temp=array_merge($invalidmodule,array("name"=>$shortname.".php","note"=>translate_inline($refusal)));
		} else {
			//test if the file is a valid module or a lib file/whatever that got in, maybe even malcode that does not have module form
			$shortnamelower = strtolower($shortname);
			$file = strtolower(file_get_contents("modules/$shortname.php"));
			if (strpos($file,$shortnamelower."_getmoduleinfo")===false ||
				strpos($file,$shortnamelower."_install")===false ||
				strpos($file,$shortnamelower."_uninstall")===false) {
				$temp=array_merge($invalidmodule,array("name"=>$shortname.".php","note"=>translate_inline("Invalid module: contact its author or check the file")));
			} else {
				$temp= get_module_info($shortname);
			}
		}
		if (!$temp || empty($temp)) continue;
		$temp['shortname']=$shortname;
		$moduleinfo[] = $temp;
		$sortkeys[] = full_sanitize((string)$temp[$sorting]);
	}
	$keys = array_keys($moduleinfo);
	array_multisort($sortkeys, ($order?SORT_DESC:SORT_ASC), $keys);
	$installable = count(array_filter($moduleinfo, static fn ($m) => empty($m['invalid'])));
	rawoutput(resurrection_admin_summary(sprintf(translate_inline('%s not installed; %s of them can be installed.'), resurrection_module_count(count($moduleinfo)), number_format($installable))));
	addnav("", $massurl);
	rawoutput("<form id='rz-module-mass' action='" . $h($massurl) . "' method='POST'>" . resurrection_action_fields("module-mass-", resurrection_module_context('mass', '', resurrection_module_list(''))) . "</form>");
	$words = ['name' => translate_inline('by name'), 'author' => translate_inline('by author'), 'category' => translate_inline('by category'), 'shortname' => translate_inline('by file name')];
	$heading = static function (string $label, string $column) use ($sorting, $order): array {
		$url = "staff/modules.php?show=uninstalled&sorting=$column&order=" . ($sorting == $column ? (int)!$order : 0);
		addnav('', $url);
		return [$label, $url];
	};
	$columns = [translate_inline('Select'), $heading(translate_inline('Module'), 'name'), $heading(translate_inline('Author'), 'author'),
		$heading(translate_inline('Category'), 'category'), $heading(translate_inline('File'), 'shortname'), translate_inline('Actions')];
	rawoutput(resurrection_admin_table_open(translate_inline('Modules not installed') . ', ' . $words[$sorting] . ($order ? ', ' . translate_inline('Z to A') : ''), $columns));
	if ($moduleinfo === []) rawoutput(resurrection_admin_empty(translate_inline('Every module is installed.'), count($columns)));
	foreach ($keys as $n => $i) {
		$info = $moduleinfo[$i];
		$short = (string)$info['shortname'];
		rawoutput(resurrection_admin_row($n));
		rawoutput(resurrection_admin_cell(translate_inline('Select')));
		if (empty($info['invalid'])) {
			rawoutput("<label><input type='checkbox' form='rz-module-mass' name='module[]'".resurrection_control_id("module-{$short}")." value='" . $h($short) . "'></label>".resurrection_label_for("module-{$short}", "Select module", false, $short));
		}
		rawoutput("</td>" . resurrection_admin_cell(translate_inline('Module')));
		rawoutput($h($info['name']." ".$info['version']));
		if (!empty($info['description'])) rawoutput("<br><span class='rz-cell-note'>" . $h($info['description']) . "</span>");
		if (isset($info['requires']) && is_array($info['requires']) && count($info['requires'])) {
			rawoutput("<br>");
			output("`bRequires:`b`n");
			foreach ($info['requires'] as $key => $val) {
				$parts = explode("|",$val);
				output_notl(module_check_requirements(array($key=>$val)) ? "`@" : "`\$");
				if (isset($parts[1])) output_notl("%s %s -- %s`0`n", $key, $parts[0], $parts[1]);
				else output_notl("%s %s`0`n", $key, $parts[0]);
			}
		}
		rawoutput("</td>" . resurrection_admin_cell(translate_inline('Author')));
		output_notl("`#%s`0", $author($info['author']));
		rawoutput("</td>" . resurrection_admin_cell(translate_inline('Category')) . $h($info['category']) . "</td>");
		rawoutput(resurrection_admin_cell(translate_inline('File')) . $h($short . ".php") . "</td>");
		rawoutput(resurrection_admin_actions(translate_inline('Actions')));
		if (!empty($info['invalid'])) {
			rawoutput(resurrection_admin_note(translate_inline('Not installable')) . " " . resurrection_admin_note((string)$info['note']));
		} else {
			rawoutput(resurrection_admin_post(translate_inline('Install'), resurrection_module_confirm_url('install', $short, (string)$info['category']),
				resurrection_action_fields("module-install-$short", resurrection_module_context('install', $short, [$short => null]))));
		}
		rawoutput(resurrection_admin_actions_close() . "</tr>");
	}
	rawoutput(resurrection_admin_table_close());
	rawoutput("<p class='rz-module-mass'><span>" . $h(translate_inline('With the checked modules:')) . "</span> <button type='submit' form='rz-module-mass' name='install' class='button' value='" . $h(translate_inline("Install")) . "'>" . $h(translate_inline("Install")) . "</button></p>");
		// Maintenance task 161: the enhanced modules the compatible list offers that are not on this server yet.
		if (resurrection_module_download_enabled()) {
			$blocker = resurrection_module_download_blocker();
			$fresh = resurrection_module_download_new($offers, array_map(static fn ($file) => substr((string)$file, 0, -4), array_keys($install_status['installedmodules'])));
			if ($blocker !== null) {
				rawoutput(resurrection_admin_summary(sprintf(translate_inline('Modules cannot be downloaded here: %s.'), $blocker)));
			} elseif ($fresh === []) {
				rawoutput(resurrection_admin_summary(translate_inline('The compatible module list offers no module to download that is not on this server already.')));
			} else {
				rawoutput(resurrection_admin_summary(sprintf(translate_inline('%s can be downloaded from GitHub. A download is checked against the compatible module list and unpacked into the modules folder; nothing runs, and the module then appears in the list above to install.'), resurrection_module_count(count($fresh)))));
				// The same columns as the installed modules' list, with what the compatible list says about each module; a key
				// the list does not give is left blank (the name falls back to the module's short name).
				rawoutput(resurrection_admin_table_open(translate_inline('Modules you can download'), [translate_inline('Module'), translate_inline('Category'),
					translate_inline('Status'), translate_inline('Author'), translate_inline('Actions')]));
				$n = 0;
				foreach ($fresh as $short => $offer) {
					$short = (string)$short;
					rawoutput(resurrection_admin_row($n++) . resurrection_admin_cell($labels['Module'])
						. resurrection_admin_module_cell((string)($offer['name'] ?? $short), (string)$offer['version'], $short, (string)($offer['description'] ?? '')) . "</td>"
						. resurrection_admin_cell($labels['Category']) . $h($offer['category'] ?? '') . "</td>"
						. resurrection_admin_cell($labels['Status']) . $h(translate_inline('Not downloaded')) . "</td>"
						. resurrection_admin_cell($labels['Author']) . "<span class='colLtCyan'>" . $h($offer['author'] ?? '') . "</span></td>"
						. resurrection_admin_actions($labels['Actions']));
					rawoutput(resurrection_admin_post(translate_inline('Download'), resurrection_module_confirm_url('download', $short, ''),
						resurrection_action_fields("module-download-$short", resurrection_module_context('download', $short, [$short => null]))));
					rawoutput(resurrection_admin_actions_close() . "</tr>");
				}
				rawoutput(resurrection_admin_table_close());
			}
		}
}

page_footer();
?>
