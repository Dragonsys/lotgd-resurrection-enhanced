<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
require_once dirname(__DIR__) . '/src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/common.php");
require_once("lib/http.php");

check_su_access(SU_EDIT_COMMENTS);

tlschema("badword");

require_once("lib/admin_tools.php");

$op = httpget('op');
// Test and Find write nothing: each a POST with CSRF carrying its one field and nothing else, refused before the page
// otherwise (maintenance task 16 added Find and gave both this one check; Test's was its own).
$readfields = ['test' => 'word', 'find' => 'find'];
if (isset($readfields[$op])) {
	resurrection_require_post();
	if (array_diff(array_keys($_POST), ['csrf_token', $readfields[$op]]) !== []) { http_response_code(400); exit('Invalid request.'); }
}

/**
 * The stored word list of one type ('good' or 'nasty'), as 1.1.2 read it: the first row's words split on spaces.
 * @return array{words: list<string>, context: string}
 */
function resurrection_badword_list(string $type, bool $lock = false): array {
	$rows = db_query("SELECT words FROM " . db_prefix("nastywords") . " WHERE type=?" . ($lock ? " FOR UPDATE" : ""), true, [$type]);
	$words = explode(" ", (string)($rows[0]['words'] ?? ""));
	return ['words'=>$words, 'context'=>resurrection_tool_context([$type, array_map(fn($row) => (string)$row['words'], $rows)])];
}

/** 1.1.2's add and remove rules for one list. The posted word is raw: magic quotes, which 1.1.2's stripslashes() undid, are gone. */
function resurrection_badword_apply(string $op, array $words, string $word): array {
	if ($op=="add" || $op=="addgood"){
		// The nasty list automagically escapes every unescaped single quote (its words become patterns); the good list
		// does not. Line feeds and carriage returns are removed.
		if ($op=="add") $word = preg_replace('/(?<!\\\\)\'/', '\\\'', $word);
		$word = str_replace("\n", '', $word);
		$word = str_replace("\r", '', $word);
		if ($word !== '') array_push($words, $word);
	} else {
		// false if not found; $removekey can be 0
		$removekey = array_search($word, $words);
		if ($removekey !== false) unset($words[$removekey]);
	}
	return array_values($words);
}

// 1.1.2 rewrote a list on any request to an add or remove op, without CSRF, with addslashes() and with the delete and
// insert as separate statements. Each change is now a POST with CSRF and a one-use intent bound to the list as it was
// shown, and the list is locked, rewritten with bound values and committed in one transaction.
$types = ['add'=>'nasty', 'remove'=>'nasty', 'addgood'=>'good', 'removegood'=>'good'];
if (in_array($op, ['add', 'remove', 'addgood', 'removegood'], true)) {
	resurrection_tool_post(['word']);
	$word = resurrection_tool_text($_POST, 'word', 65535);
	$type = $types[$op];
	$shown = resurrection_badword_list($type);
	resurrection_consume_action('badword-' . $op, $shown['context']);
	resurrection_tool_transaction(function () use ($op, $type, $word, $shown) {
		$list = resurrection_badword_list($type, true);
		if ($list['context'] !== $shown['context']) throw new DomainException('Word list changed.');
		$joined = join(" ", resurrection_badword_apply($op, $list['words'], $word));
		if (strlen($joined) > 65535) throw new DomainException('Word list too long.');
		db_query("DELETE FROM " . db_prefix("nastywords") . " WHERE type=?", true, [$type]);
		db_query("INSERT INTO " . db_prefix("nastywords") . " (words,type) VALUES (?,?)", true, [$joined, $type]);
	}, 'the word list');
	invalidatedatacache($type == "good" ? "goodwordlist" : "nastywordlist");
}

//yuck, this page is a mess, but it gets the job done.
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Nasty words");

require_once("lib/superusernav.php");
superusernav();
// Maintenance task 16: This page's heading is the page's name, as its entry in the staff navigation (1.1.2: "Bad Word
// Editor").
addnav("Nasty words");

addnav("Refresh the list","staff/badword.php");
output("`7Here you can edit the words that the game filters.  Using * at the start or end of a word will be a wildcard matching anything else attached to the word.`0`n");
// The note names the setting by its label on the Settings page and links to it (1.1.2: "bad word filtering ... in the
// game settings page"), for staff who may open Settings.
[$settinglabel, $settinggroup] = resurrection_badword_setting();
rawoutput("<p class='rz-badword-setting'>");
output_notl("%s", sprintf_translate("These words are filtered only while %s is Yes in Settings (%s).", $settinglabel, $settinggroup));
if ($session['user']['superuser'] & SU_EDIT_CONFIG) {
	addnav("", "staff/configuration.php#rz-row-soap");
	rawoutput(" <a href='staff/configuration.php#rz-row-soap'>" . htmlspecialchars(sprintf_translate("Open %s in Settings", $settinglabel), ENT_QUOTES, 'UTF-8') . "</a>");
}
rawoutput("</p>");

$test = htmlspecialchars(translate_inline("Test"), ENT_QUOTES, 'UTF-8');
rawoutput("<form action='staff/badword.php?op=test' method='POST' class='rz-admin-search'>".resurrection_csrf_field());
addnav("","staff/badword.php?op=test");
resurrection_label_open('badword-test');
output("`7Test a word:`0");
resurrection_label_close();
rawoutput("<span class='rz-admin-search-row'><input name='word'".resurrection_control_id('badword-test')."><input type='submit' class='button' value='$test'></span></form>");
if ($op=="test"){
	// Writes nothing; a POST with CSRF, as the form is (checked above).
	$word = resurrection_tool_text($_POST, 'word', 65535);
	$return = soap($word,true);
	if ($return == $word)
		output("`7\"%s\" does not trip any filters.`0`n`n", $word);
	else
		output("`7%s`0`n`n", $return);
}

// Find a word in the two lists (maintenance task 16): the server picks the words, so it works without script; a POST
// with CSRF that writes nothing, as Test is. The lists it finds words in open; with no find they stay closed.
$find = '';
if ($op == "find") {
	$find = trim(resurrection_tool_text($_POST, 'find', 255));
}
addnav("","staff/badword.php?op=find");
rawoutput("<form action='staff/badword.php?op=find' method='POST' class='rz-admin-search' role='search'>".resurrection_csrf_field()
	. "<label for='badword-find'>" . htmlspecialchars(translate_inline("Find a word in the lists"), ENT_QUOTES, 'UTF-8') . "</label>"
	. "<span class='rz-admin-search-row'><input type='search' name='find' id='badword-find' value=\"" . htmlspecialchars($find, ENT_QUOTES, 'UTF-8') . "\">"
	. "<button type='submit' class='button'>" . htmlspecialchars(translate_inline("Find"), ENT_QUOTES, 'UTF-8') . "</button></span></form>");

/** An add or remove form, bound to the list it was shown with. */
function resurrection_badword_form(string $op, string $label, string $context): void {
	rawoutput("<form action='staff/badword.php?op=$op' method='POST' class='rz-admin-search'>".resurrection_action_fields('badword-' . $op, $context));
	addnav("","staff/badword.php?op=$op");
	resurrection_label_open("badword-$op");
	output("`7$label`0");
	resurrection_label_close();
	rawoutput("<span class='rz-admin-search-row'><input name='word'".resurrection_control_id("badword-$op")."><input type='submit' class='button' value='".htmlspecialchars(translate_inline($op == "add" || $op == "addgood" ? "Add" : "Remove"), ENT_QUOTES, 'UTF-8')."'></span></form>");
}

rawoutput("<h3 class='rz-badword-heading'>" . htmlspecialchars(translate_inline("Good words"), ENT_QUOTES, 'UTF-8') . "</h3>");
output("`7Exceptions: a word on this list is never filtered, even when a nasty word matches it.`0`n");

$good = resurrection_badword_list('good');
resurrection_badword_form('addgood', "Add a word:", $good['context']);
resurrection_badword_form('removegood', "Remove a word:", $good['context']);
show_word_list($good['words'], 'good', $find);

rawoutput("<h3 class='rz-badword-heading'>" . htmlspecialchars(translate_inline("Nasty words"), ENT_QUOTES, 'UTF-8') . "</h3>");

$nasty = resurrection_badword_list('nasty');
resurrection_badword_form('add', "Add a word:", $nasty['context']);
resurrection_badword_form('remove', "Remove a word:", $nasty['context']);
show_word_list($nasty['words'], 'nasty', $find);
output_notl("`0");
page_footer();

/**
 * Game Settings' label for the filter's switch (soap) and its group, read from the layout Settings draws, so the note
 * names them as Settings does.
 * @return array{0: string, 1: string}
 */
function resurrection_badword_setting(): array {
	require_once("lib/configuration_descriptors.php");
	$group = '';
	foreach (resurrection_core_layout() as $key => $value) {
		if (is_int($key) && str_ends_with((string)$value, ',title')) $group = substr((string)$value, 0, -6);
		elseif ($key === 'soap') return [explode(',', (string)$value)[0], $group];
	}
	return ['Filter bad words', ''];
}

/**
 * One word list, closed by default: a disclosure that says how many words it holds and opens without script, the
 * words by first letter inside. With a find, only the words holding it, and the list open (maintenance task 16).
 */
function show_word_list($words, string $type = '', string $find = ''){
	sort($words);
	$words = array_values(array_filter($words, fn($val) => trim((string)$val) !== ''));
	$total = count($words);
	if ($find !== '') $words = array_values(array_filter($words, fn($val) => mb_stripos((string)$val, $find, 0, 'UTF-8') !== false));
	$shown = count($words);
	if ($find === '') $summary = $total == 1 ? translate_inline("1 word: show it") : sprintf_translate("%s words: show them", $total);
	else $summary = sprintf_translate("%s of the %s words hold \"%s\"", $shown, $total, $find);
	rawoutput("<details class='rz-word-list' id='rz-words-$type'" . ($find !== '' ? " open" : "") . "><summary>" . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8') . "</summary><div class='rz-word-list-body'>");
	if ($shown == 0) {
		output($find !== '' ? "`7No word in this list holds that.`0" : "`7This list is empty.`0");
	}
	$lastletter="";
	foreach ($words as $val){
		if (substr($val,0,1)!=$lastletter){
			$lastletter = substr($val,0,1);
			output_notl("`n`n`^`b%s`b`@`n", strtoupper($lastletter));
		}
		output_notl("%s ", $val);
	}
	rawoutput("</div></details>");
}
?>