<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready
function checkban($login=false){
	global $session;
	if (isset($session['banoverride']) && $session['banoverride'])
		return false;
	if ($login===false){
		$ip=$_SERVER['REMOTE_ADDR'] ?? ''; 
		$id=is_string($_COOKIE['lgi'] ?? null) ? $_COOKIE['lgi'] : ''; 
	}else{
		$sql = "SELECT lastip,uniqueid,banoverride,superuser FROM " . db_prefix("accounts") . " WHERE login=?";
		$result = db_query($sql, true, [$login]);
        if (db_num_rows($result) === 0) { return false; }
		$row = db_fetch_assoc($result);
		if ($row['banoverride'] || ($row['superuser'] &~ SU_DOESNT_GIVE_GROTTO)){
			$session['banoverride']=true;
			return false;
		}
		db_free_result($result);
		$ip=$row['lastip'];
		$id=$row['uniqueid'];
	}
    $sql = 'SELECT * FROM ' . db_prefix('bans') . " WHERE ((substring(?,1,length(ipfilter))=ipfilter AND ipfilter<>'') OR (uniqueid=? AND uniqueid<>'')) AND (banexpire IS NULL OR banexpire>=?)";
    $result = db_query($sql, true, [$ip, $id, date('Y-m-d')]);
	if (db_num_rows($result)>0){
		// The ban's message is carried to the sign-in page, so this request keeps a session (Maintenance task 2).
		if (function_exists('resurrection_session_keep')) resurrection_session_keep();
		$session=array();
		tlschema("ban");
		$session['message']=translate_inline("`n`4You fall under a ban currently in place on this website:`n");
		while ($row = db_fetch_assoc($result)) {
			// Maintenance task 5 (Jim's decision J5): the message is shown as HTML on the sign-in page (home.php), and
			// 1.1.2 put the staff-written reason into it raw. It is escaped now, so markup in a reason shows as text;
			// its color codes still work.
			$session['message'].=htmlspecialchars((string)$row['banreason'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."`n";
			if ($row['banexpire'] === null)
				$session['message'].=translate_inline("  `\$This ban is permanent!`0");
				else
				$session['message'].=sprintf_translate("  `^This ban will be removed `\$after`^ %s.`0",date("M d, Y",strtotime($row['banexpire'])));
            db_query('UPDATE ' . db_prefix('bans') . ' SET lasthit=? WHERE ipfilter=? AND uniqueid=?', true, [date('Y-m-d H:i:s'), $row['ipfilter'], $row['uniqueid']]);
			$session['message'].="`n";
		}
		$session['message'].=translate_inline("`4If you wish, you may appeal your ban with the petition link.");
		tlschema();
		header("Location: " . \Resurrection\Http\PageAddress::location("index.php", (string)($_SERVER['SCRIPT_NAME'] ?? '')));
		exit();
	}
	db_free_result($result);
}

?>
