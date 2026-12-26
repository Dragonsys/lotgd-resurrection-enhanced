<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

//put these outside the function since they're used by scripts outside of
//this function.
$pvptime = getsetting("pvptimeout",600);
$pvptimeout = date("Y-m-d H:i:s",strtotime("-$pvptime seconds"));

/** The four query keys the list reads, in the order its links write them (Maintenance task 155, issue #38). */
const RESURRECTION_PVP_LIST_KEYS = ['recent', 'purse', 'only', 'sort'];

/** What a module may call a column of the list: lower case, at most 20 characters. */
const RESURRECTION_PVP_COLUMN_KEY = '/\A[a-z][a-z0-9_]{0,19}\z/';

/** Most columns modules may add to the list, all together. */
const RESURRECTION_PVP_COLUMNS_MAX = 3;

/**
 * How the player asked to see the target list (Maintenance task 155, issue #38): four optional query values, all kept in
 * the links the list writes. `recent=1` also lists players who were attacked a moment ago (they cannot be attacked now),
 * `purse=1` also lists players carrying almost no gold, `only=<column>` narrows the list to the players a module's column
 * has a value for (bounties), and `sort=<column>` puts the largest value first. A value of any other shape is an error, so
 * a caller can refuse the request; a column no module offers is not, since the module may be off by now.
 *
 * @param array<string,mixed> $source usually $_GET
 * @return array{recent:bool,purse:bool,only:string,sort:string}
 * @throws InvalidArgumentException
 */
function resurrection_pvp_list_view(array $source): array {
	$view = ['recent' => false, 'purse' => false, 'only' => '', 'sort' => ''];
	foreach (['recent', 'purse'] as $key) {
		$view[$key] = \Resurrection\Http\Input::choice($source, $key, ['', '1'], '') === '1';
	}
	foreach (['only', 'sort'] as $key) {
		$value = \Resurrection\Http\Input::string($source, $key);
		if ($value !== '' && preg_match(RESURRECTION_PVP_COLUMN_KEY, $value) !== 1) {
			throw new InvalidArgumentException('Invalid parameter: ' . $key);
		}
		$view[$key] = $value;
	}
	return $view;
}

/**
 * The address of the list for a view: the page's own address with its other query values kept (the inn's `op` and `act`),
 * the one-use counter `c` dropped (every link gets a fresh one), and the view's values written in a fixed order.
 *
 * @param array{recent:bool,purse:bool,only:string,sort:string} $view
 */
function resurrection_pvp_list_url(string $uri, array $view): string {
	$path = parse_url($uri, PHP_URL_PATH);
	$page = is_string($path) ? basename($path) : '';
	if ($page === '') $page = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'pvp.php'));
	$query = parse_url($uri, PHP_URL_QUERY);
	$params = [];
	if (is_string($query)) parse_str($query, $params);
	foreach (['c', ...RESURRECTION_PVP_LIST_KEYS] as $key) unset($params[$key]);
	if ($view['recent']) $params['recent'] = '1';
	if ($view['purse']) $params['purse'] = '1';
	if ($view['only'] !== '') $params['only'] = $view['only'];
	if ($view['sort'] !== '') $params['sort'] = $view['sort'];
	$text = http_build_query($params);
	return $page . ($text === '' ? '' : '?' . $text);
}

/**
 * What the pvplistcolumns hook gave back, held to the shape the list can show. A column is a lower case key with a
 * `title` (the header, already translated, up to 40 characters), `values` (target account ID => whole number above 0;
 * anything else, and any ID the list did not offer, is dropped) and optionally `only` and `sort`, the texts of the two
 * links that narrow the list to those with a value and put the largest first. At most three columns are kept.
 *
 * @param list<int> $ids the accounts the hook was asked about
 * @return array<string,array{title:string,values:array<int,int>,only:string,sort:string}>
 */
function resurrection_pvp_list_columns(mixed $columns, array $ids): array {
	$clean = [];
	if (!is_array($columns)) return $clean;
	$wanted = array_flip($ids);
	$text = static fn (mixed $value): string => is_string($value) && trim($value) !== '' && strlen($value) <= 40 ? $value : '';
	foreach ($columns as $key => $spec) {
		if (count($clean) >= RESURRECTION_PVP_COLUMNS_MAX) break;
		if (!is_string($key) || preg_match(RESURRECTION_PVP_COLUMN_KEY, $key) !== 1 || !is_array($spec)) continue;
		$title = $text($spec['title'] ?? null);
		if ($title === '') continue;
		$values = [];
		$given = is_array($spec['values'] ?? null) ? $spec['values'] : [];
		foreach ($given as $id => $amount) {
			if (!is_int($id) || !isset($wanted[$id])) continue;
			if (is_string($amount) && ctype_digit($amount)) $amount = (int)$amount;
			if (is_int($amount) && $amount > 0) $values[$id] = min($amount, 2147483647);
		}
		$clean[$key] = ['title' => $title, 'values' => $values, 'only' => $text($spec['only'] ?? null), 'sort' => $text($spec['sort'] ?? null)];
	}
	return $clean;
}

/**
 * Which of the candidates the list shows (Maintenance task 155, issue #38). A player attacked within the timeout, who
 * cannot be attacked now, and a player the query marked `lightpurse` (carrying almost no gold) are left out unless the
 * view asked for them; the same two rules hold for the people elsewhere, who are only counted. A module's column is
 * present when someone listed has a value in it; only a present column can narrow or sort the list, so a stale link
 * never leaves an empty page with no way back.
 *
 * @param list<array<string,mixed>> $rows the candidates, a stored row each (no gold in it, only the `lightpurse` mark)
 * @param string $recentcutoff the time after which a `pvpflag` counts as an attack just now
 * @param array{recent:bool,purse:bool,only:string,sort:string} $view
 * @param array<string,array{title:string,values:array<int,int>,only:string,sort:string}> $columns
 * @return array{shown:list<array<string,mixed>>,hidden:int,recent:int,purse:int,others:array<string,int>,columns:array<string,array{title:string,values:array<int,int>,only:string,sort:string}>,only:string,sort:string}
 */
function resurrection_pvp_list_select(array $rows, string $location, string $recentcutoff, array $view, array $columns): array {
	$here = [];
	$others = [];
	$recent = 0;
	$purse = 0;
	foreach ($rows as $row) {
		$late = isset($row['pvpflag']) && (string)$row['pvpflag'] > $recentcutoff;
		$light = !empty($row['lightpurse']);
		$hide = ($late && !$view['recent']) || ($light && !$view['purse']);
		$place = (string)($row['location'] ?? '');
		if ($place !== $location) {
			if (!$hide) $others[$place] = ($others[$place] ?? 0) + 1;
			continue;
		}
		if ($late) $recent++;
		if ($light) $purse++;
		$here[] = ['row' => $row, 'hide' => $hide];
	}
	$present = [];
	foreach ($columns as $key => $column) {
		foreach ($here as $entry) {
			if (!$entry['hide'] && ($column['values'][(int)($entry['row']['acctid'] ?? 0)] ?? 0) > 0) { $present[$key] = $column; break; }
		}
	}
	$only = isset($present[$view['only']]) && $present[$view['only']]['only'] !== '' ? $view['only'] : '';
	$sort = isset($present[$view['sort']]) && $present[$view['sort']]['sort'] !== '' ? $view['sort'] : '';
	$shown = [];
	$hidden = 0;
	foreach ($here as $entry) {
		$value = $only === '' ? 1 : ($present[$only]['values'][(int)($entry['row']['acctid'] ?? 0)] ?? 0);
		if ($entry['hide'] || $value <= 0) { $hidden++; continue; }
		$shown[] = $entry['row'];
	}
	if ($sort !== '') {
		$values = $present[$sort]['values'];
		usort($shown, static fn (array $a, array $b): int => ($values[(int)($b['acctid'] ?? 0)] ?? 0) <=> ($values[(int)($a['acctid'] ?? 0)] ?? 0));
	}
	return ['shown' => $shown, 'hidden' => $hidden, 'recent' => $recent, 'purse' => $purse, 'others' => $others,
		'columns' => $present, 'only' => $only, 'sort' => $sort];
}

/**
 * The links that change the view, each with its text, a count where the text takes one, and its address. A hide is
 * offered back only where it means something: the recently attacked and the light purses when someone in the place is
 * one (or the view already shows them), and a module's narrowing and ordering when its column is present.
 *
 * @param array{recent:bool,purse:bool,only:string,sort:string} $view
 * @param array{shown:list<array<string,mixed>>,hidden:int,recent:int,purse:int,others:array<string,int>,columns:array<string,array{title:string,values:array<int,int>,only:string,sort:string}>,only:string,sort:string} $selection
 * @return list<array{text:string,count:?int,url:string}>
 */
function resurrection_pvp_list_links(string $uri, array $view, array $selection): array {
	$url = static fn (array $change): string => resurrection_pvp_list_url($uri, $change + $view);
	$links = [];
	if ($selection['recent'] > 0 || $view['recent']) {
		$links[] = $view['recent']
			? ['text' => 'Hide those attacked too recently', 'count' => null, 'url' => $url(['recent' => false])]
			: ['text' => 'Show those attacked too recently (%s)', 'count' => $selection['recent'], 'url' => $url(['recent' => true])];
	}
	if ($selection['purse'] > 0 || $view['purse']) {
		$links[] = $view['purse']
			? ['text' => 'Hide those with almost no gold', 'count' => null, 'url' => $url(['purse' => false])]
			: ['text' => 'Show those with almost no gold (%s)', 'count' => $selection['purse'], 'url' => $url(['purse' => true])];
	}
	foreach ($selection['columns'] as $key => $column) {
		if ($column['only'] !== '') {
			$links[] = $selection['only'] === $key
				? ['text' => 'Show everyone', 'count' => null, 'url' => $url(['only' => ''])]
				: ['text' => $column['only'], 'count' => null, 'url' => $url(['only' => $key])];
		}
		if ($column['sort'] !== '') {
			$links[] = $selection['sort'] === $key
				? ['text' => 'Back to the usual order', 'count' => null, 'url' => $url(['sort' => ''])]
				: ['text' => $column['sort'], 'count' => null, 'url' => $url(['sort' => $key])];
		}
	}
	return $links;
}

function pvplist($location=false,$link=false,$extra=false,$sql=false){
	global $session,$pvptime,$pvptimeout,$navsection;

	if ($location===false)
		$location = $session['user']['location'];
	if ($link===false) {
		$link = basename($_SERVER['SCRIPT_NAME']);
	}
	if ($extra === false) {
		$extra = "?act=attack";
	}

	$days = getsetting("pvpimmunity", 5);
	$exp = getsetting("pvpminexp", 1500);
	$clanrankcolors=array("`!","`#","`^","`&", "`\$");

	if ($sql === false) {
		// Maintenance task 155 (issue #38): the same two levels either way that setup_target() allows an attack across.
		$lev1 = $session['user']['level']-2;
		$lev2 = $session['user']['level']+2;
		$last = date("Y-m-d H:i:s",
				strtotime("-".getsetting("LOGINTIMEOUT", 900)." sec"));
		$id = $session['user']['acctid'];
		// The gold a win pays on is the victim's gold on hand (pvpvictory()). The query only marks who carries less than
		// the setting, so the amount itself never leaves it and no page can show it.
		$purse = getsetting("pvpminpurse", 25);

		// Bound: 1.1.2 pasted these in, the location (stored text, such as the inn's name) with addslashes().
		$sql = "SELECT acctid, name, alive, location, sex, level, laston, " .
			"loggedin, login, pvpflag, clanshort, clanrank, dragonkills, " .
			"(gold<?) AS lightpurse, " .
			db_prefix("accounts") . ".clanid FROM " .
			db_prefix("accounts") . " LEFT JOIN " .
			db_prefix("clans") . " ON " . db_prefix("clans") . ".clanid=" .
			db_prefix("accounts") . ".clanid WHERE (locked=0) " .
			"AND (slaydragon=0) AND " .
			"(age>? OR dragonkills>0 OR pk>0 OR experience>?) " .
			"AND (level>=? AND level<=?) AND (alive=1) " .
			"AND (laston<? OR loggedin=0) AND (acctid<>?) " .
			"ORDER BY location=? DESC, location, level DESC, " .
			"experience DESC, dragonkills DESC";
		$parameters = [(int)$purse, (int)$days, (int)$exp, (int)$lev1, (int)$lev2, $last, (int)$id, (string)$location];
	}
	$result = db_query($sql, true, $parameters ?? []);

	$pvp = array();
	while($row = db_fetch_assoc($result)) {
		$pvp[] = $row;
	}

	$pvp = modulehook("pvpmodifytargets", $pvp);
	$rows = [];
	foreach ((array)$pvp as $row) {
		if (is_array($row) && empty($row['invalid'])) $rows[] = $row;
	}

	try { $view = resurrection_pvp_list_view($_GET); }
	catch (InvalidArgumentException $error) { $view = resurrection_pvp_list_view([]); }

	// Maintenance task 155 (issue #38): a module may add a value for each player at this place (Dag Durnick's bounties).
	$ids = [];
	foreach ($rows as $row) {
		if ((string)($row['location'] ?? '') === (string)$location && isset($row['acctid'])) $ids[] = (int)$row['acctid'];
	}
	$columns = [];
	if ($ids !== []) {
		$given = modulehook("pvplistcolumns", array('targets'=>$ids,'columns'=>array()));
		$columns = resurrection_pvp_list_columns($given['columns'] ?? [], $ids);
	}
	$selection = resurrection_pvp_list_select($rows, (string)$location, $pvptimeout, $view, $columns);

	tlschema("pvp");
	$n = translate_inline("Name");
	$l = translate_inline("Level");
	$loc = translate_inline("Location");
	$ops = translate_inline("Ops");
	$bio = translate_inline("Bio");
	$att = translate_inline("Attack");

	$shownColumns = $selection['columns'];
	rawoutput("<table border='0' cellpadding='3' cellspacing='0'>");
	rawoutput("<tr class='trhead'><td>$n</td><td>$l</td>");
	foreach ($shownColumns as $column) {
		rawoutput("<td>".htmlspecialchars($column['title'], ENT_QUOTES, 'UTF-8')."</td>");
	}
	rawoutput("<td>$loc</td><td>$ops</td></tr>");
	$j = 0;
	foreach ($selection['shown'] as $row){
		$j++;
		$biolink="bio.php?char=".$row['acctid']."&ret=".urlencode($_SERVER['REQUEST_URI']);
		addnav("", $biolink);
		rawoutput("<tr class='".($j%2?"trlight":"trdark")."'>");
		rawoutput("<td>");
		if ($row['clanshort']>"" && $row['clanrank'] > CLAN_APPLICANT) {
			output_notl("%s&lt;`2%s%s&gt;`0 ",
					$clanrankcolors[$row['clanrank']], $row['clanshort'],
					$clanrankcolors[$row['clanrank']], true);
		}
		output_notl("`@%s`0", $row['name']);
		rawoutput("</td>");
		rawoutput("<td>");
		output_notl("%s", $row['level']);
		rawoutput("</td>");
		foreach ($shownColumns as $column) {
			$value = $column['values'][(int)$row['acctid']] ?? 0;
			rawoutput("<td>");
			if ($value > 0) output_notl("`^%s`0", $value);
			rawoutput("</td>");
		}
		rawoutput("<td>");
		output_notl("%s", $row['location']);
		rawoutput("</td>");
		rawoutput("<td>[ <a href='$biolink'>$bio</a> | ");
		if($row['pvpflag']>$pvptimeout){
			output("`i(Attacked too recently)`i");
		}elseif ($location!=$row['location']){
			output("`i(Can't reach them from here)`i");
		}else{
			rawoutput("<a href='$link$extra&name=".$row['acctid']."'>$att</a>");
			addnav("","$link$extra&name=".$row['acctid']);
		}
		rawoutput(" ]</td>");
		rawoutput("</tr>");
	}

	if ($j == 0){
		$noone = translate_inline("`iThere are no available targets.`i");
		output_notl("<tr><td align='center' colspan='".(4+count($shownColumns))."'>$noone</td></tr>", true);
	}
	rawoutput("</table>");

	if ($selection['hidden'] > 0) {
		if ($selection['hidden'] == 1) {
			output("`n`i%s more is hidden.`i`n", $selection['hidden']);
		} else {
			output("`n`i%s more are hidden.`i`n", $selection['hidden']);
		}
	}

	$links = resurrection_pvp_list_links((string)($_SERVER['REQUEST_URI'] ?? ''), $view, $selection);
	if ($links !== []) {
		$section = $navsection;
		addnav("Who is listed");
		foreach ($links as $nav) {
			addnav($nav['count'] === null ? $nav['text'] : array($nav['text'], $nav['count']), $nav['url']);
		}
		$navsection = $section;
	}

	if ($selection['others'] !== []) {
		output("`n`n`&As you listen to different people around you talking, you glean the following additional information:`n");
		foreach ($selection['others'] as $loc=>$count) {
			$loc = (string)$loc;
			$args = modulehook("pvpcount", array('count'=>$count,'loc'=>$loc));
			if (isset($args['handled']) && $args['handled']) continue;
			if ($count == 1) {
			output("`&There is `^%s`& person sleeping in %s whom you might find interesting.`0`n", $count, $loc);
			} else {
			output("`&There are `^%s`& people sleeping in %s whom you might find interesting.`0`n", $count, $loc);
			}
		}
	}
	tlschema();
}
?>
