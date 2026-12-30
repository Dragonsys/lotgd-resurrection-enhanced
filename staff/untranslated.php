<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready

// Okay, someone wants to use this outside of normal game flow.. no real harm
define("OVERRIDE_FORCED_NAV",true);

// Translate Untranslated Strings
// Originally Written by Christian Rutsch
// Slightly modified by JT Traub
require_once("lib/common.php");
require_once("lib/http.php");

check_su_access(SU_IS_TRANSLATOR);

tlschema("untranslated");

require_once("lib/admin_tools.php");

$op = httpget('op');
// Bound below: 1.1.2 pasted the language preference, the namespace and the texts into its SQL.
// Maintenance task 21: an account that never chose a language plays in the game's default language (defaultlanguage),
// and the texts it collects wait under that code (lib/translator.php), so the lists look that language up. 1.1.2, and
// this page until task 21, looked up '', which no text has: on a game whose default is not English such a translator saw
// nothing waiting. $chosen is the account's own choice, for the language's name ("(the game's default)").
$chosen = (string)($session['user']['prefs']['language'] ?? '');
$language = $chosen !== '' ? $chosen : (string)getsetting('defaultlanguage', 'en');
$charset = getsetting("charset", "ISO-8859-1");

/** The collected text a translation form is for, or null when it is no longer untranslated. */
function resurrection_untranslated_row(string $language, string $namespace, string $intext, bool $lock = false): ?array {
	$rows = db_query("SELECT intext,language,namespace FROM " . db_prefix("untranslated") . " WHERE intext=? AND language=? AND namespace=?" . ($lock ? " FOR UPDATE" : ""),
		true, [$intext, $language, $namespace]);
	return $rows[0] ?? null;
}

/**
 * Save a translation of a collected text and remove it from the untranslated list, in one transaction. 1.1.2 ran the
 * two statements separately from the posted values; the text must still be untranslated (otherwise 409).
 */
function resurrection_untranslated_save(string $scope, string $language, string $namespace, string $intext, string $outtext): void {
	resurrection_consume_action($scope, resurrection_tool_context([$language, $namespace, $intext]));
	resurrection_tool_transaction(function () use ($language, $namespace, $intext, $outtext) {
		global $session, $logd_version;
		if (resurrection_untranslated_row($language, $namespace, $intext, true) === null) throw new DomainException('Already translated.');
		db_query("INSERT INTO " . db_prefix("translations") . " (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)", true,
			[$language, $namespace, $intext, $outtext, (string)$session['user']['login'], $logd_version]);
		db_query("DELETE FROM " . db_prefix("untranslated") . " WHERE intext = ? AND language = ? AND namespace = ?", true, [$intext, $language, $namespace]);
	}, 'the untranslated texts');
	invalidatedatacache("translations-".$namespace."-".$language);
}

/**
 * Maintenance task 20: a language by its name, not its code. The names are those players choose from in Preferences (the
 * serverlanguages setting, "code,name" pairs); a code the list does not hold shows as it is. An account that never chose
 * a language has none stored ('') and plays in the game's default language (defaultlanguage). 1.1.2 showed the code.
 */
function resurrection_untranslated_language_name(string $code): string {
	$list = explode(',', (string)getsetting('serverlanguages', 'en,English'));
	$names = [];
	for ($i = 0; $i + 1 < count($list); $i += 2) $names[trim($list[$i])] = trim($list[$i + 1]);
	if ($code !== '') return $names[$code] ?? $code;
	$default = (string)getsetting('defaultlanguage', 'en');
	return sprintf_translate("%s (the game's default)", $names[$default] ?? ($default === 'en' ? 'English' : $default));
}

/**
 * Maintenance task 17: the empty state in plain words. Nothing waits for translation in the translator's language (by its
 * name since maintenance task 20); the
 * game ships in English, so a server in English has nothing to translate; texts waiting in other languages are counted,
 * with where the language is chosen. 1.1.2 said "Congratulations!!!" or "Please change your language".
 */
function resurrection_untranslated_empty(string $language, int $elsewhere): void {
	$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$out = "<div class='rz-untranslated-empty'><p><strong>" . $h(sprintf(translate_inline("Nothing waits for translation in your language, %s."), resurrection_untranslated_language_name($language))) . "</strong></p>"
		. "<p>" . $h(translate_inline("The game ships in English. Texts wait here only once the game runs in another language and collects the texts it shows that have no translation in it.")) . "</p>";
	if ($elsewhere > 0) {
		$out .= "<p>" . $h(sprintf($elsewhere === 1 ? translate_inline("%s text waits in another language. To translate it, choose that language in Preferences.") : translate_inline("%s texts wait in other languages. To translate them, choose that language in Preferences."), number_format($elsewhere))) . "</p>";
	}
	rawoutput($out . "</div>");
}

if (!is_string($op) && $op !== false) { http_response_code(400); exit('Invalid request.'); }
// Maintenance task 17: the T links switch (lib/translator_switch.php), a POST with its token; it comes back here.
require_once("lib/translator_switch.php");
if ($op == "tlinks") resurrection_translator_switch_handle("staff/untranslated.php");
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Untranslated texts");
rawoutput(resurrection_translator_switch_form("staff/untranslated.php"));

if ($op == "list") {
	$mode = resurrection_tool_text($_GET, 'mode', 10);
	$namespace = resurrection_tool_text($_GET, 'ns', 255);

	if ($mode == "save") {
		// 1.1.2 saved from any request without CSRF. The edit form's POST carries an intent bound to the text it showed.
		resurrection_tool_post(['op', 'ns', 'intext', 'outtext']);
		$intext = resurrection_tool_text($_POST, 'intext', 65535);
		$outtext = resurrection_tool_text($_POST, 'outtext', 65535);
		resurrection_tool_text($_POST, 'op', 10);
		resurrection_tool_text($_POST, 'ns', 255);
		resurrection_require_post();
		if ($outtext <> "") {
			resurrection_untranslated_save('untranslated-' . substr(hash('sha256', $namespace . "\0" . $intext), 0, 32), $language, $namespace, $intext, $outtext);
		}
	}

	if ($mode == "edit") {
		$intext = resurrection_tool_text($_GET, 'intext', 65535);
		// The form translates a collected text of this namespace; 1.1.2 offered a form for any text in the URL.
		if (resurrection_untranslated_row($language, $namespace, $intext) === null) { http_response_code(404); exit('This text is not in the untranslated list.'); }
		rawoutput("<form action='staff/untranslated.php?op=list&mode=save&ns=".rawurlencode($namespace)."' method='post'>");
		rawoutput(resurrection_action_fields('untranslated-' . substr(hash('sha256', $namespace . "\0" . $intext), 0, 32), resurrection_tool_context([$language, $namespace, $intext])));
		addnav("", "staff/untranslated.php?op=list&mode=save&ns=".rawurlencode($namespace));
	} else {
		rawoutput("<form action='staff/untranslated.php?op=list' method='get'>");
		addnav("", "staff/untranslated.php?op=list");
	}

	$sql = "SELECT namespace,count(*) AS c FROM " . db_prefix("untranslated") . " WHERE language=? GROUP BY namespace ORDER BY namespace ASC";
	$result = db_query($sql, true, [$language]);
	rawoutput("<input type='hidden' name='op' value='list'>");
	resurrection_label_open('untranslated-ns');
	output("Known Namespaces:");
	resurrection_label_close();
	rawoutput("<select name='ns'".resurrection_control_id('untranslated-ns').">");
	while ($row = db_fetch_assoc($result)){
		rawoutput("<option value=\"".htmlentities($row['namespace'], ENT_QUOTES, $charset)."\"".(($row['namespace'] == $namespace) ? "selected" : "").">".htmlentities($row['namespace'], ENT_QUOTES, $charset)." ({$row['c']})</option>");
	}
	rawoutput("</select>");
	rawoutput("<input type='submit' class='button' value='". htmlentities(translate_inline("Show"), ENT_QUOTES, $charset) ."'>");
	rawoutput("<br>");

	if ($mode == "edit") {
		rawoutput(resurrection_label_for('untranslated-intext', "Text:", true). "<br>");
		rawoutput("<textarea name='intext'".resurrection_control_id('untranslated-intext')." cols='60' rows='5' readonly>".htmlentities($intext, ENT_QUOTES, $charset)."</textarea><br/>");
		rawoutput(resurrection_label_for('untranslated-outtext', "Translation:", true). "<br>");
		rawoutput("<textarea name='outtext'".resurrection_control_id('untranslated-outtext')." cols='60' rows='5'></textarea><br/>");
		rawoutput("<input type='submit' value='". htmlentities(translate_inline("Save"), ENT_QUOTES, $charset) ."' class='button'>");
	} else {
		// Maintenance task 17: a staff list (lib/admin_table.php), its Translate action named.
		require_once("lib/admin_table.php");
		$labels = [translate_inline("Text"), translate_inline("Actions")];
		rawoutput(resurrection_admin_table_open($namespace !== '' ? sprintf(translate_inline("Untranslated texts in %s"), $namespace) : translate_inline("Untranslated texts: choose a namespace"), $labels));
		$sql = "SELECT * FROM " . db_prefix("untranslated") . " WHERE language=? AND namespace=?";
		$result = db_query($sql, true, [$language, $namespace]);
		if (db_num_rows($result)>0){
			$i = 0;
			while ($row = db_fetch_assoc($result)){
				rawoutput(resurrection_admin_row($i++) . resurrection_admin_cell($labels[0], 'rz-cell-wrap') . htmlentities($row['intext'], ENT_QUOTES, $charset) . "</td>");
				rawoutput(resurrection_admin_actions($labels[1]) . resurrection_admin_link(translate_inline("Translate"), "staff/untranslated.php?op=list&mode=edit&ns=". rawurlencode($row['namespace']) ."&intext=". rawurlencode($row['intext'])) . resurrection_admin_actions_close() . "</tr>");
			}
		}else{
			rawoutput(resurrection_admin_empty($namespace !== '' ? translate_inline("No rows found") : translate_inline("Choose a namespace above to list its texts."), count($labels)));
		}
		rawoutput(resurrection_admin_table_close());
	}

	rawoutput("</form>");

} else {
	if ($op == "step2") {
		// 1.1.2 took the language, namespace and text from the posted form. They must be the text the form showed.
		resurrection_tool_post(['intext', 'outtext', 'language', 'namespace']);
		$intext = resurrection_tool_text($_POST, 'intext', 65535);
		$outtext = resurrection_tool_text($_POST, 'outtext', 65535);
		$namespace = resurrection_tool_text($_POST, 'namespace', 255);
		$postedlanguage = resurrection_tool_text($_POST, 'language', 10);
		resurrection_require_post();
		if ($outtext <> "") {
			resurrection_untranslated_save('untranslated-step2', $postedlanguage, $namespace, $intext, $outtext);
		}
	}

	$sql = "SELECT count(intext) AS count FROM " . db_prefix("untranslated");
	$singleRowResult = db_query($sql);
	$count = db_fetch_assoc($singleRowResult);
	if ($count['count'] > 0) {
		$sql = "SELECT * FROM " . db_prefix("untranslated") . " WHERE language = ? ORDER BY rand(?) LIMIT 1";
		$result = db_query($sql, true, [$language, (int)e_rand()]);
		if (db_num_rows($result) == 1) {
			$row = db_fetch_assoc($result);
			// Stored raw (1.1.2 stripped slashes here that magic quotes had added to the request, not to the row).
			$submit = htmlentities(translate_inline("Save Translation"), ENT_QUOTES, $charset);
			$skip = htmlentities(translate_inline("Skip Translation"), ENT_QUOTES, $charset);
			rawoutput("<form action='staff/untranslated.php?op=step2' method='post'>");
			rawoutput(resurrection_action_fields('untranslated-step2', resurrection_tool_context([(string)$row['language'], (string)$row['namespace'], (string)$row['intext']])));
			output("`^`cThere are `&%s`^ untranslated texts in the database.`c`n`n", $count['count']);
			// Maintenance task 17: the text and its translation side by side, without 1.1.2's layout table.
			rawoutput("<dl class='rz-untranslated-meta'><dt>" . htmlentities(translate_inline("Target Language:"), ENT_QUOTES, $charset) . "</dt><dd>" . htmlentities(resurrection_untranslated_language_name((string)$row['language']), ENT_QUOTES, $charset) . "</dd>"
				. "<dt>" . htmlentities(translate_inline("Namespace:"), ENT_QUOTES, $charset) . "</dt><dd>" . htmlentities($row['namespace'], ENT_QUOTES, $charset) . "</dd></dl>");
			// Escaped, and read-only: the translation is saved for the text shown. 1.1.2 printed the stored text as HTML
			// and its hidden `id` (a column the table does not have) was an undefined value.
			rawoutput("<div class='rz-untranslated-pair'><p>".resurrection_label_for('untranslated-row-intext', "Text:")."<textarea cols='35' rows='4' name='intext'".resurrection_control_id('untranslated-row-intext')." readonly>".htmlentities($row['intext'], ENT_QUOTES, $charset)."</textarea></p>");
			rawoutput("<p>".resurrection_label_for('untranslated-row-outtext', "Translation:")."<textarea cols='25' rows='4' name='outtext'".resurrection_control_id('untranslated-row-outtext')."></textarea></p></div>");
			rawoutput("<input type='hidden' name='language' value=\"".htmlentities($row['language'], ENT_QUOTES, $charset)."\">");
			rawoutput("<input type='hidden' name='namespace' value=\"".htmlentities($row['namespace'], ENT_QUOTES, $charset)."\">");
			rawoutput("<input type='submit' value='$submit' class='button'>");
			rawoutput("</form>");
			rawoutput("<form action='staff/untranslated.php' method='post'>");
			rawoutput("<input type='submit' value='$skip' class='button'>");
			rawoutput("</form>");
			addnav("", "staff/untranslated.php?op=step2");
			addnav("", "staff/untranslated.php");
		} else {
			resurrection_untranslated_empty($chosen, (int)$count['count']);
		}
	} else {
		resurrection_untranslated_empty($chosen, 0);
	} // end if
} // end list if
addnav("R?Restart Translator", "staff/untranslated.php");
addnav("N?Translate by Namespace", "staff/untranslated.php?op=list");
require_once("lib/superusernav.php");
superusernav();
page_footer();

?>