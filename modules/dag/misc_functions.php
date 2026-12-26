<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
function dag_sortbounties($x, $y) {
	if ($x['Amount'] == $y['Amount']) {
		return 0;
	} elseif ($x['Amount'] > $y['Amount']) {
		return -1;
	} elseif ($x['Amount'] < $y['Amount']) {
		return 1;
	}
}

function dag_sortbountieslevel($x, $y) {
	if ($x['Level'] == $y['Level']) {
		return dag_sortbounties($x, $y);
	} elseif ($x['Level'] > $y['Level']) {
		return -1;
	} elseif ($x['Level'] < $y['Level']) {
		return 1;
	}
}

/**
 * A refused bounty list request in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and
 * one way out, the staff's bounty lists (their GET only shows them).
 */
function dag_manage_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, "Dag's Bounty Lists", $message, ['Return to the bounty lists', 'runmodule.php?module=dag&manage=true&admin=true']);
}

/** The bounty lists' orders (maintenance task 20): the sort number the addresses carry, and its name. */
function dag_bounty_orders(): array {
    return [1 => translate_inline("ID"), 2 => translate_inline("amount"), 3 => translate_inline("target"), 4 => translate_inline("setter"),
        5 => translate_inline("set date"), 6 => translate_inline("status"), 7 => translate_inline("winner"), 8 => translate_inline("win date")];
}

/**
 * The bounty lists' view, a control on every page of Dag's Bounty Lists (maintenance task 20; 1.1.2's View All, View Open
 * and View Closed Bounties links in the navigation): All, Open and Closed, at their old addresses (sort 1, dir 1) or with
 * the order the list shows.
 */
function dag_bounty_view_control(string $type, string $sort, string $dir): string {
    $sort = in_array($sort, ['1','2','3','4','5','6','7','8'], true) ? $sort : '1';
    $dir = $dir === '2' ? '2' : '1';
    $chips = [];
    // PHP makes the keys integers, so the view is compared as a string.
    foreach (['1' => "All bounties", '2' => "Open bounties", '3' => "Closed bounties"] as $view => $name) {
        $chips[] = [translate_inline($name), "runmodule.php?module=dag&manage=true&op=viewbounties&type=$view&sort=$sort&dir=$dir&admin=true", $type === (string)$view];
    }
    return resurrection_admin_filter(translate_inline("Bounty lists"), translate_inline("Show:"), $chips);
}

/**
 * A bounty list's order, controls on the page (maintenance task 20; 1.1.2's "Sorting" links in the navigation, each named
 * for the direction it would switch to): the column, among those the view shows (Status only on All, Winner and Win date
 * not on Open), and the direction. Each keeps the view and the other half of the order. The addresses are 1.1.2's.
 */
function dag_bounty_order_controls(string $type, string $sort, string $dir): string {
    $sort = in_array($sort, ['1','2','3','4','5','6','7','8'], true) ? (int)$sort : 1;
    $dir = $dir === '2' ? 2 : 1;
    $base = "runmodule.php?module=dag&manage=true&op=viewbounties&type=$type";
    $chips = [];
    foreach (dag_bounty_orders() as $column => $name) {
        if (($column === 6 && $type !== '1') || ($column >= 7 && $type === '2')) continue;
        $chips[] = [ucfirst($name), "$base&sort=$column&dir=$dir&admin=true", $column === $sort];
    }
    $out = resurrection_admin_filter(translate_inline("Order of the bounties"), translate_inline("Order by:"), $chips);
    $out .= resurrection_admin_filter(translate_inline("Direction of the order"), translate_inline("Direction:"), [
        [translate_inline("Descending"), "$base&sort=$sort&dir=1&admin=true", $dir === 1],
        [translate_inline("Ascending"), "$base&sort=$sort&dir=2&admin=true", $dir === 2]]);
    return $out;
}

function dag_manage(){
    global $session;
    require_once 'modules/dag/security.php';
    check_su_access(SU_EDIT_USERS);
    try {
        \Resurrection\Http\Input::choice($_GET,'type',['','1','2','3','search'],'');
        \Resurrection\Http\Input::choice($_GET,'sort',['','1','2','3','4','5','6','7','8'],'');
        \Resurrection\Http\Input::choice($_GET,'dir',['','1','2'],'');
        \Resurrection\Http\Input::choice($_POST,'s',['','1','2','3','4','5','6','7','8'],'');
        \Resurrection\Http\Input::choice($_POST,'d',['','1','2'],'');
        foreach (['setter','getter','target'] as $field) {
            $filter = \Resurrection\Http\Input::string($_POST,$field);
            if (strlen($filter) > 100 || !mb_check_encoding($filter,'UTF-8')) throw new InvalidArgumentException();
        }
    } catch (InvalidArgumentException $error) { dag_manage_refuse(400, 'Invalid bounty filter. Nothing was changed.'); }
    if (httpget('op') === 'addbounty') resurrection_consume_action('dag-admin-place',(string)$session['user']['acctid']);
    if (httpget('op') === 'cleanup') resurrection_consume_action('dag-admin-cleanup',(string)$session['user']['acctid']);
    if (httpget('op') === 'closebounty') resurrection_require_post();
	page_header("Dag's Bounty Lists");
	require_once("lib/superusernav.php");
	superusernav();

	// Add some bounty expiration for closed bounties
    $cleanup = 'runmodule.php?module=dag&manage=true&op=cleanup';
    require_once 'lib/admin_table.php';
    if (httpget('op') === 'cleanup') {
        $cutoff = date('Y-m-d H:i:s',strtotime('-'.((int)getsetting('expirecontent',180)/10).' days'));
        // Maintenance task 20: it deletes, so it asks on a page from the server first, with the count (its intent, spent
        // above, is issued again for the answer).
        $old = (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('bounty') . ' WHERE status=1 AND windate<?',true,[$cutoff])[0]['n'] ?? 0);
        resurrection_staff_question($cleanup, "Dag's Bounty Lists", translate_inline("Clean up closed bounties?"),
            $old === 1 ? sprintf_translate("1 closed bounty, won before %s", $cutoff) : sprintf_translate("%s closed bounties, won before %s", number_format($old), $cutoff),
            [translate_inline("Every bounty closed more than a tenth of the content expiry ago is deleted for good, with its amount, setter, target and winner. Open bounties are kept.")],
            translate_inline("Delete the closed bounties"), 'runmodule.php?module=dag&manage=true&admin=true', ['dag-admin-cleanup',(string)$session['user']['acctid']]);
        db_query('DELETE FROM ' . db_prefix('bounty') . ' WHERE status=1 AND windate<?',true,[$cutoff]);
    }
    if (httpget('op') === 'closebounty') {
        try { $bountyid = \Resurrection\Http\Input::integer($_GET,'id',0,1); }
        catch (InvalidArgumentException $error) { dag_manage_refuse(400, 'Invalid bounty ID. Nothing was changed.'); }
        if ($bountyid < 1 || $bountyid > 2147483647) dag_manage_refuse(400, 'Invalid bounty ID. Nothing was changed.');
        resurrection_consume_action('dag-admin-close-'.$bountyid,(string)$session['user']['acctid']);
        $bounty = db_query('SELECT bountyid,amount,target,status FROM '.db_prefix('bounty').' WHERE bountyid=?',true,[$bountyid]);
        if (count($bounty) !== 1) {
            dag_manage_refuse(404, 'Bounty not found. Nothing was changed.');
        }
        // Maintenance task 20: Close asks on a page from the server first (the list's browser question until then), before
        // the page's lists and forms, as Clean up does.
        if ((int)$bounty[0]['status'] === 0) {
            $target = db_query('SELECT name FROM '.db_prefix('accounts').' WHERE acctid=?',true,[(int)$bounty[0]['target']]);
            $view = in_array((string)httpget('type'), ['1','2','3'], true) ? '&type='.httpget('type').'&sort='.(in_array((string)httpget('sort'), ['1','2','3','4','5','6','7','8'], true) ? httpget('sort') : '1')
                .'&dir='.(httpget('dir') === '2' ? '2' : '1') : '';
            resurrection_staff_question("runmodule.php?module=dag&manage=true&op=closebounty&id=$bountyid&admin=true$view", "Dag's Bounty Lists", translate_inline("Close this bounty with no winner?"),
                sprintf_translate("Bounty %s: %s gold on %s", $bountyid, number_format((int)$bounty[0]['amount']),
                    $target ? full_sanitize((string)$target[0]['name']) : sprintf_translate("a deleted character (account %s)", (int)$bounty[0]['target'])),
                [translate_inline("Nobody collects its gold, and a closed bounty cannot be opened again.")],
                translate_inline("Close the bounty"), 'runmodule.php?module=dag&manage=true&op=viewbounties' . ($view !== '' ? $view : '&type=2&sort=1&dir=1') . '&admin=true', ['dag-admin-close-'.$bountyid,(string)$session['user']['acctid']]);
        }
    }
    addnav('',$cleanup);
    // Maintenance task 20: the three lists (1.1.2's View All, View Open and View Closed Bounties links in the navigation) are
    // a control at the top of every page here, at the same addresses.
    rawoutput(dag_bounty_view_control(httpget('op') === 'viewbounties' ? (string)httpget('type') : '', (string)httpget('sort'), (string)httpget('dir')));
    // Maintenance task 16: it deletes, so it asks first; on a page from the server since maintenance task 20.
    rawoutput('<form method="POST" action="'.$cleanup.'">'.resurrection_action_fields('dag-admin-cleanup',(string)$session['user']['acctid']).'<button class="button">Clean up closed bounties</button></form>');

	addnav("Actions");
	addnav("R?Refresh List","runmodule.php?module=dag&manage=true&admin=true");

	rawoutput("<form action='runmodule.php?module=dag&manage=true&op=viewbounties&type=search&admin=true' method='POST'>");
	addnav("","runmodule.php?module=dag&manage=true&op=viewbounties&type=search&admin=true");
	resurrection_label_open('dag-setter');
	output("Setter: ");
	resurrection_label_close();
	rawoutput("<input name='setter'".resurrection_control_id('dag-setter')." value=\"".htmlspecialchars((string)httppost('setter'),ENT_QUOTES,'UTF-8')."\">");
	resurrection_label_open('dag-getter');
	output(" Winner: ");
	resurrection_label_close();
	rawoutput("<input name='getter'".resurrection_control_id('dag-getter')." value=\"".htmlspecialchars((string)httppost('getter'),ENT_QUOTES,'UTF-8')."\">");
	resurrection_label_open('dag-target');
	output(" Target: ");
	resurrection_label_close();
	rawoutput("<input name='target'".resurrection_control_id('dag-target')." value=\"".htmlspecialchars((string)httppost('target'),ENT_QUOTES,'UTF-8')."\">");
	output_notl("`n");
	resurrection_label_open('dag-sort');
	output("Order by: ");
	resurrection_label_close();
	$id = translate_inline("ID");
	$amt = translate_inline("Amount");
	$targ = translate_inline("Target");
	$set = translate_inline("Setter");
	$sdate = translate_inline("Set Date");
	$stat = translate_inline("Status");
	$win = translate_inline("Winner");
	$wdate = translate_inline("Win Date");
	$desc = translate_inline("Descending");
	$asc = translate_inline("Ascending");
	$search = translate_inline("Search");
	rawoutput("<select name='s'".resurrection_control_id('dag-sort').">
		<option value='1'".(httppost('s')=='1'?" selected":"").">$id</option>
		<option value='2'".(httppost('s')=='2'?" selected":"").">$amt</option>
		<option value='3'".(httppost('s')=='3'?" selected":"").">$targ</option>
		<option value='4'".(httppost('s')=='4'?" selected":"").">$set</option>
		<option value='5'".(httppost('s')=='5'?" selected":"").">$sdate</option>
		<option value='6'".(httppost('s')=='6'?" selected":"").">$stat</option>
		<option value='7'".(httppost('s')=='7'?" selected":"").">$win</option>
		<option value='8'".(httppost('s')=='8'?" selected":"").">$wdate</option>
		</select>");
	// Phase 6 task 8 (S5): each order's label holds its radio button, so the whole label is the tap target.
	rawoutput("<label><input type='radio' name='d' value='1'".(httppost('d')==1?" checked":"")."> $desc</label>");
	rawoutput("<label><input type='radio' name='d' value='2'".(httppost('d')==1?"":" checked")."> $asc</label>");
	output_notl("`n");
	rawoutput("<input type='submit' class='button' value='$search'>");
	rawoutput("</form>");

	$op = httpget('op');
	if ($op == "") {
		// ***ADDED***
		// By Andrew Senger
		// Adding for new Bounty Code
		output_notl("`n`n");
		// Maintenance task 16: a staff list (lib/admin_table.php) with a caption in place of "The Bounty List".
		$sql = "SELECT bountyid,amount,target,setter,setdate FROM " . db_prefix("bounty") . " WHERE status=0 ORDER BY bountyid ASC";
		$result = db_query($sql);
		$amt = translate_inline("Amount");
		$lev = translate_inline("Level");
		$name = translate_inline("Name");
		$loc = translate_inline("Location");
		$sex = translate_inline("Sex");
		$alive = translate_inline("Alive");
		$last = translate_inline("Last On");
		$listing = array();
		$totlist = 0;
		for($i=0;$i<db_num_rows($result);$i++){
			$row = db_fetch_assoc($result);
				$amount = (int)$row['amount'];
				$result2 = db_query('SELECT name,alive,sex,level,laston,loggedin,lastip,uniqueid,location FROM ' . db_prefix('accounts') . ' WHERE acctid=?',true,[(int)$row['target']]);
				if (db_num_rows($result2) == 0) {
					/* this person has been deleted, clear bounties */

					continue;
				}
				$row2 = db_fetch_assoc($result2);
				$yesno = 0;
				for($j=0;$j<=$i;$j++){
					if(isset($listing[$j]) && $listing[$j]['Name'] == $row2['name']) {
						$listing[$j]['Amount'] = $listing[$j]['Amount'] + $amount;
						$yesno = 1;
					}
				}
				if ($yesno==0) {
					$listing[] = array('Amount'=>$amount,'Level'=>$row2['level'],'Name'=>$row2['name'],'Location'=>$row2['location'],'Sex'=>$row2['sex'],'Alive'=>$row2['alive'],'LastOn'=>$row2['laston']);
					$totlist = $totlist + 1;
				}
		}
		usort($listing, 'dag_sortbounties');
		rawoutput(resurrection_admin_table_open(translate_inline("The bounty list: every open bounty's target, largest total first"), [$amt, $lev, $name, $loc, $sex, $alive, $last]));
		if ($totlist == 0) rawoutput(resurrection_admin_empty(translate_inline("No open bounty."), 7));
		for($i=0;$i<$totlist;$i++) {
			rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($amt));
			output_notl("`^%s`0", $listing[$i]['Amount']);
			rawoutput("</td>" . resurrection_admin_cell($lev));
			output_notl("`^%s`0", $listing[$i]['Level']);
			rawoutput("</td>" . resurrection_admin_cell($name, 'rz-cell-wrap'));
			output_notl("`^%s`0", $listing[$i]['Name']);
			rawoutput("</td>" . resurrection_admin_cell($loc, 'rz-cell-wrap'));
			$loggedin = false;
			output($loggedin ? "`#Online`0" : $listing[$i]['Location']);
			rawoutput("</td>" . resurrection_admin_cell($sex));
			output($listing[$i]['Sex']?"`!Female`0":"`!Male`0");
			rawoutput("</td>" . resurrection_admin_cell($alive));
			output($listing[$i]['Alive']?"`1Yes`0":"`4No`0");
			rawoutput("</td>" . resurrection_admin_cell($last));
			$laston= relativedate($listing[$i]['LastOn']);
			if ($loggedin) $laston=translate_inline("Now");
			output_notl("%s", $laston);
			rawoutput("</td></tr>");
		}
		rawoutput(resurrection_admin_table_close());
		output("`n`n`c`bAdd Bounty`b`c`n");
		rawoutput("<form action='runmodule.php?module=dag&manage=true&op=addbounty&admin=true' method='POST'>");
        rawoutput(resurrection_action_fields('dag-admin-place',(string)$session['user']['acctid']));
		resurrection_label_open('dag-contractname');
		output("`2Target: ");
		resurrection_label_close();
		rawoutput("<input name='contractname'".resurrection_control_id('dag-contractname').">");
		output_notl("`n");
		resurrection_label_open('dag-amount');
		output("`2Amount to Place: ");
		resurrection_label_close();
		rawoutput("<input name='amount'".resurrection_control_id('dag-amount')." width='5'>");
		output_notl("`n`n");
		$final = translate_inline("Finalize Contract");
		rawoutput("<input type='submit' class='button' value='$final'>");
		rawoutput("</form>");
		addnav("","runmodule.php?module=dag&manage=true&op=addbounty&admin=true");
	}else if ($op == "addbounty") {
        try {
            $contractname = \Resurrection\Http\Input::string($_POST,'contractname');
            $amount = \Resurrection\Http\Input::integer($_POST,'amount',0,1);
            if ($amount < 1 || $amount > 2147483647 || strlen($contractname) > 100 || !mb_check_encoding($contractname,'UTF-8')) throw new InvalidArgumentException();
        } catch (InvalidArgumentException $error) { dag_manage_refuse(400, 'Invalid bounty input. Nothing was changed.'); }
        $exact = httpget('subfinal') === '1';
        $name = $exact ? $contractname : dag_name_pattern($contractname);
        $result = db_query('SELECT acctid,name,locked FROM ' . db_prefix('accounts') . ($exact ? ' WHERE name=?' : " WHERE name LIKE ? ESCAPE '!'") . ' AND locked=0 LIMIT 101',true,[$name]);
		if (db_num_rows($result) == 0) {
			output("No one by that name!");
		} elseif(db_num_rows($result) > 100) {
			output("Too many names!");
		} elseif(db_num_rows($result) > 1) {
			output("Select the correct name:`n");
			rawoutput("<form action='runmodule.php?module=dag&manage=true&op=addbounty&subfinal=1&admin=true' method='POST'>");
        rawoutput(resurrection_action_fields('dag-admin-place',(string)$session['user']['acctid']));
			resurrection_label_open('dag-contractname');
			output("`2Target: ");
			resurrection_label_close();
			rawoutput("<select name='contractname'".resurrection_control_id('dag-contractname').">");
			for ($i=0;$i<db_num_rows($result);$i++){
				$row = db_fetch_assoc($result);
				rawoutput("<option value=\"".htmlspecialchars($row['name'],ENT_QUOTES,'UTF-8')."\">".full_sanitize($row['name'])."</option>");
			}
			rawoutput("</select>");
			output_notl("`n`n");
			// Amount is already typed.
			resurrection_label_open('dag-amount');
			output("`2Amount to Place: ");
			resurrection_label_close();
			rawoutput("<input name='amount'".resurrection_control_id('dag-amount')." width='5' value='$amount'>");
			output_notl("`n`n");
			$final = translate_inline("Finalize Contract");
			rawoutput("<input type='submit' class='button' value='$final'>");
			rawoutput("</form>");
			addnav("","runmodule.php?module=dag&manage=true&op=addbounty&subfinal=1");
		} else {
			// Now, we have just the one, so check it.
			$row  = db_fetch_assoc($result);
			if ($row['locked']) {
				output("Target is a locked user.");
			}
			$amt = $amount;
			if ($amt <= 0) {
				output("That bounty value make no sense.");
			} else {
				// All good!
				try { dag_place_bounty((int)$row['acctid'],$amt,true); }
                catch (DomainException $error) { dag_manage_refuse(400, 'The bounty was not placed. Nothing was changed.'); }
				output("Bounty added!");
			}
		}
	} else if ($op == "viewbounties") {
		$type = httpget('type');
        $sort = httpget('sort');
        $dir = httpget('dir');
        $t=''; $s=' ORDER BY bountyid'; $d=' DESC';
		// Maintenance task 20: the view and the order are controls on the page (dag_bounty_view_control(), dag_bounty_order_controls()), as on every other
		// staff list; 1.1.2's "Sorting" links in the navigation, with "Viewing:" and "Sorting By:" lines over the list, went.
		// The addresses are the links' own; Dag's pages keep forced navigation, as 1.1.2's did.
		if (in_array((string)$type, ['1','2','3'], true)) rawoutput(dag_bounty_order_controls((string)$type, (string)$sort, (string)$dir));
		addnav("Return to Bounty Home","runmodule.php?module=dag&manage=true&op=bounties&admin=true");
		switch ($type) {
			case 1:
				$t = "";
				break;
			case 2:
				$t = " WHERE status=0";
				break;
			case 3:
				$t = " WHERE status=1";
				break;
		}
		switch  ($sort) {
			case 1:
				$s = " ORDER BY bountyid";
				break;
			case 2:
				$s = " ORDER BY amount";
				break;
			case 3:
				$s = " ORDER BY target";
				break;
			case 4:
				$s = " ORDER BY setter";
				break;
			case 5:
				$s = " ORDER BY setdate";
				break;
			case 6:
				$s = " ORDER BY status";
				break;
			case 7:
				$s = " ORDER BY winner";
				break;
			case 8:
				$s = " ORDER BY windate";
				break;
		}
		switch ($dir) {
			case 1:
				$d = " DESC";
				break;
			case 2:
				$d = " ASC";
				break;
		}
		//override those options in favor of the search form if it exists
		if ($type=='search'){
			switch(httppost('s')){
				case 1: $s = " ORDER BY bountyid"; break;
				case 2: $s = " ORDER BY amount"; break;
				case 3: $s = " ORDER BY target"; break;
				case 4: $s = " ORDER BY setter"; break;
				case 5: $s = " ORDER BY setdate"; break;
				case 6: $s = " ORDER BY status"; break;
				case 7: $s = " ORDER BY winner"; break;
				case 8: $s = " ORDER BY windate"; break;
			}
			switch(httppost('d')){
				case 1: $d = " DESC"; break;
				case 2: $d = " ASC"; break;
			}
			$t = "";
			if (httppost('setter')>'') {
				if ($t>"") $t.=" AND";
				$a = httppost('setter');
				$setter = dag_name_pattern($a);
				$result = db_query('SELECT acctid FROM ' . db_prefix('accounts') . " WHERE name LIKE ? ESCAPE '!'",true,[$setter]);
				$ids = array();
				while ($row = db_fetch_assoc($result)){
					array_push($ids,(int)$row['acctid']);
				}
				if (count($ids)==0) $ids[0]=0;
				$t .= " setter IN (".join(",",$ids).")";
			}
			if (httppost('getter')>'') {
				if ($t>"") $t.=" AND";
				$a = httppost('getter');
				$getter = dag_name_pattern($a);
				$result = db_query('SELECT acctid FROM ' . db_prefix('accounts') . " WHERE name LIKE ? ESCAPE '!'",true,[$getter]);
				$ids = array();
				while ($row = db_fetch_assoc($result)){
					array_push($ids,(int)$row['acctid']);
				}
				if (count($ids)==0) $ids[0]=0;
				$t .= " winner IN (".join(",",$ids).")";
			}
			if (httppost('target')>'') {
				if ($t>"") $t.=" AND";
				$a = httppost('target');
				$target = dag_name_pattern($a);
				$result = db_query('SELECT acctid FROM ' . db_prefix('accounts') . " WHERE name LIKE ? ESCAPE '!'",true,[$target]);
				$ids = array();
				while ($row = db_fetch_assoc($result)){
					array_push($ids,(int)$row['acctid']);
				}
				if (count($ids)==0) $ids[0]=0;
				$t .= " target IN (".join(",",$ids).")";
			}
			if ($t>"") $t = " WHERE".$t;
		}
		$sql = "SELECT bountyid,amount,target,setter,setdate,status,winner,windate FROM " . db_prefix("bounty").$t.$s.$d;
		$result = db_query($sql);
		// Maintenance task 16: a staff list (lib/admin_table.php), its one action named in its own column; Close asks first.
		$id = translate_inline("ID");
		$amt = translate_inline("Amount");
		$targ = translate_inline("Target");
		$set = translate_inline("Setter");
		$sdate = translate_inline("Set date and time");
		$stat = translate_inline("Status");
		$win = translate_inline("Winner");
		$wdate = translate_inline("Win date and time");
		$ops = translate_inline("Actions");
		$caption = $type == 2 ? translate_inline("Open bounties") : ($type == 3 ? translate_inline("Closed bounties") : ($type == 'search' ? translate_inline("Bounties found") : translate_inline("Every bounty")));
		if (in_array((string)$type, ['1','2','3'], true)) $caption = sprintf_translate("%s, by %s, %s", $caption, dag_bounty_orders()[in_array((string)$sort, ['1','2','3','4','5','6','7','8'], true) ? (int)$sort : 1], $dir == 2 ? translate_inline("ascending") : translate_inline("descending"));
		rawoutput(resurrection_admin_table_open($caption, [$id, $amt, $targ, $set, $sdate, $stat, $win, $wdate, $ops]));
		if (db_num_rows($result) == 0) rawoutput(resurrection_admin_empty(translate_inline("No bounty."), 9));
		for($i=0;$i<db_num_rows($result);$i++){
			$row = db_fetch_assoc($result);
			if ($row['target']==0) {
				$target['name'] = translate_inline("`2Green Dragon");
			} else {
				$result2 = db_query('SELECT name FROM ' . db_prefix('accounts') . ' WHERE acctid=?',true,[(int)$row['target']]);
				if (db_num_rows($result2) == 0) {
					$target['name'] = translate_inline("`4Deleted Character");
				} else {
					$target = db_fetch_assoc($result2);
				}
			}
			if ($row['setter']==0) {
				$setter['name'] = translate_inline("`2Green Dragon");
			}else {
				$result3 = db_query('SELECT name FROM ' . db_prefix('accounts') . ' WHERE acctid=?',true,[(int)$row['setter']]);
				if (db_num_rows($result3) == 0) {
					$setter['name'] = translate_inline("`4Deleted Character");
				} else {
					$setter = db_fetch_assoc($result3);
				}
			}
			$winner['name'] = "";
			if (($row['winner']==0) && $row['status'] == 1) {
				$winner['name'] = translate_inline("`2Green Dragon");
			} elseif ($row['status'] >= 1) {
				$result4 = db_query('SELECT name FROM ' . db_prefix('accounts') . ' WHERE acctid=?',true,[(int)$row['winner']]);
				if (db_num_rows($result4) == 0) {
					$winner['name'] = translate_inline("`2Deleted Character");
				} else {
					$winner = db_fetch_assoc($result4);
				}
			}
			rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($id));
			output_notl("`^%s`0", $row['bountyid']);
			rawoutput("</td>" . resurrection_admin_cell($amt));
			output_notl("`^%s`0", $row['amount']);
			rawoutput("</td>" . resurrection_admin_cell($targ, 'rz-cell-wrap'));
			output_notl("`&%s`0", $target['name']);
			rawoutput("</td>" . resurrection_admin_cell($set, 'rz-cell-wrap'));
			output_notl("`^%s`0", $setter['name']);
			rawoutput("</td>" . resurrection_admin_cell($sdate));
			output_notl("`^%s`0", $row['setdate']);
			rawoutput("</td>" . resurrection_admin_cell($stat));
			output($row['status']==0?"`^Open`0":($row['status']==2?"`^Won, not collected`0":"`^Closed`0"));
			rawoutput("</td>" . resurrection_admin_cell($win, 'rz-cell-wrap'));
			output_notl("`^%s`0", $winner['name']);
			rawoutput("</td>" . resurrection_admin_cell($wdate));
			output_notl("`^%s`0", $row['status']?$row['windate']:"");
			rawoutput("</td>" . resurrection_admin_actions($ops));
			if ($row['status'] == 0) {
				// Maintenance task 20: Close asks on a page from the server (dag_manage()'s start). Maintenance task 21: the
				// address carries the list it is on (All, Open or Closed, with its order), so the question's Cancel goes back to
				// that list; 1.1.2's address, without it (a search's list too), still works and goes back to Open bounties.
				$link = "runmodule.php?module=dag&manage=true&op=closebounty&id={$row['bountyid']}&admin=true"
					. (in_array((string)$type, ['1','2','3'], true) ? '&type='.$type.'&sort='.(in_array((string)$sort, ['1','2','3','4','5','6','7','8'], true) ? $sort : '1').'&dir='.($dir === '2' ? '2' : '1') : '');
				rawoutput(resurrection_admin_post(translate_inline("Close"), $link, resurrection_action_fields('dag-admin-close-'.(int)$row['bountyid'],(string)$session['user']['acctid'])));
			} else {
				rawoutput(resurrection_admin_note(translate_inline($row['status'] == 2 ? "Won, not collected" : "Closed")));
			}
			rawoutput(resurrection_admin_actions_close() . "</tr>");
		}
		rawoutput(resurrection_admin_table_close());
	} else if ($op == "closebounty") {
		$windate = date("Y-m-d H:i:s");
        db_query('UPDATE ' . db_prefix('bounty') . ' SET status=1,winner=0,windate=? WHERE bountyid=? AND status=0',true,[$windate,$bountyid]);
		output("Bounty closed.");
	// ***END ADD***
	}
	page_footer();
}

function dag_pvpwin($args){
	global $session;
    if (!is_array($args['badguy'] ?? null) || !isset($args['badguy']['acctid'])) throw new DomainException('Missing defeated PvP target.');
    $badguy = $args['badguy'];
	// Notoriety (issue #40): each win as the attacker, and more when it was an inn attack on a sleeping player (the
	// location the fight was started in is the inn's). The score and the count start again at a Dragon kill.
	$inn = (string)($badguy['location'] ?? '') === getsetting("innname", LOCATION_INN);
	$points = max(0,(int)get_module_setting("notorietywin")) + ($inn ? max(0,(int)get_module_setting("notorietyinn")) : 0);
	if ($points > 0) set_module_pref("notoriety",(int)get_module_pref("notoriety","dag") + $points,"dag");
	if ($inn) set_module_pref("innattacks",(int)get_module_pref("innattacks","dag") + 1,"dag");
	// Bounty Code by Andrew Senger. A win marks each open bounty on the loser as won by the attacker (issue #40); Dag
	// pays it when the attacker collects it at his table (dag_collect_bounties()), not at the win.
    require_once 'modules/dag/security.php';
    $won = 0; $own = 0;
    if (db_query('SELECT bountyid FROM ' . db_prefix('bounty') . ' WHERE status=? AND setdate<=? AND target=? LIMIT 1', true, [DAG_BOUNTY_OPEN, date('Y-m-d H:i:s'), (int)$badguy['acctid']])) {
        [$won,$own] = dag_mark_bounties_won((int)$badguy['acctid']);
    }
	if ($won > 0) {
		output("`@When you turn around, Dag Durnick is standing there.");
		output("\"%s`# had a bounty of `^%s`# on th' head`@\", he says.", $badguy['creaturename'], $won);
		output("\"`#Come see me at the inn, an' I'll be countin' it out fer ye.`@\"`n`n");
		debuglog("won a ".$won." gold bounty, to collect from Dag Durnick, for killing ", $badguy['acctid']);
	}
	if ($own > 0) {
		output("\"`#I'm keeping `^%s`# of the total bounty on this soul's head, as ye' be the one that set it.`@\"", $own);
	}
	if ($won > 0) {
		$args['pvpmessageadd'] .= sprintf_translate("`nThey also won `^%s`2 in bounty gold, to collect from Dag Durnick.`n", $won);
		rawoutput(tlbutton_clear());
	}
	return $args;
}

/**
 * The bounty column of the PvP target list (Maintenance task 155, issue #38). The game asks every module that holds a
 * value for the players it lists (the pvplistcolumns hook, with the account IDs in `targets`); Dag answers with the open
 * bounty on each, the sum of what has been placed and not yet won, as the bounty board counts it. The column, a link to
 * list only the players with a bounty and a link to put the largest first appear only when someone listed has one.
 */
function dag_pvplistcolumns($args){
	$ids = [];
	foreach ((array)($args['targets'] ?? []) as $id) {
		if (is_int($id) && $id > 0) $ids[] = $id;
	}
	if ($ids === []) return $args;
	require_once 'modules/dag/security.php';
	$rows = db_query('SELECT target, SUM(amount) AS total FROM ' . db_prefix('bounty') . ' WHERE status=? AND setdate<=? AND target IN (' . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY target', true,
		array_merge([DAG_BOUNTY_OPEN, date('Y-m-d H:i:s')], $ids));
	$values = [];
	foreach ((array)$rows as $row) {
		if ((int)$row['total'] > 0) $values[(int)$row['target']] = (int)$row['total'];
	}
	if ($values === []) return $args;
	if (!is_array($args['columns'] ?? null)) $args['columns'] = [];
	$args['columns']['bounty'] = [
		'title' => translate_inline("Bounty"),
		'values' => $values,
		'only' => translate_inline("Bounties only"),
		'sort' => translate_inline("Biggest bounty first"),
	];
	return $args;
}
?>
