<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
//newday runonce
	//Let's do a new day operation that will only fire off for
	//one user on the whole server.
	//run the hook.
	modulehook("newday-runonce",array());

	//Do some high-load-cleanup

	//Moved from lib/datacache.php
	if (getsetting("usedatacache",0)){
		$handle = opendir($datacachefilepath);
		while (($file = readdir($handle)) !== false) {
			if (substr($file,0,strlen(DATACACHE_FILENAME_PREFIX)) ==
					DATACACHE_FILENAME_PREFIX){
				$fn = $datacachefilepath."/".$file;
				$fn = preg_replace("'//'","/",$fn);
				$fn = preg_replace("'\\\\'","\\",$fn);
				if (is_file($fn) &&
						filemtime($fn) < strtotime("-24 hours")){
				unlink($fn);
			}else{
			}
			}
		}
	}
	//Expire Chars
	require_once("lib/expire_chars.php");

	// Account mail (Phase 6 task 13a): tokens used or expired more than 7 days ago, log rows older than 30 days.
	require_once("lib/account_mail.php");
	resurrection_account_mail_cleanup();

	// Failed and throttled sign-ins and setup.php's failures (Phase 6 task 18, F4): faillog rows older than 30 days.
	// 1.1.2 deleted them from login.php, on each failed sign-in; until this task nothing deleted them.
	require_once("lib/signin_throttle.php");
	resurrection_faillog_cleanup();

	//Clean up old mails
	$sql = "DELETE FROM " . db_prefix("mail") . " WHERE sent<'".date("Y-m-d H:i:s",strtotime("-".getsetting("oldmail",14)."days"))."'";
	db_query($sql);
	massinvalidate("mail");
	
	// clean up old bans
	db_query("DELETE FROM " . db_prefix("bans") . " WHERE banexpire < \"".date("Y-m-d")."\" AND banexpire IS NOT NULL");

	// Old referers, old news and petitions closed for 7 days (Maintenance task 5, C6): until 1.1.0 these went only when
	// someone opened referers.php, news.php or the petition list. Open petitions and permanent bans are kept.
	require_once("lib/retention.php");
	resurrection_page_retention_cleanup();
	
	if (getsetting("expirecontent",180)>0){
		// Clean up old prefs
		$tables = array('module_userprefs'=>'prefs','module_settings'=>'settings');
		foreach ($tables as $table=>$key) module_delete_oldvalues($table,$key);
		
		//Clean up debug log, moved from there
               	$timestamp = date("Y-m-d H:i:s",strtotime("-".round(getsetting("expirecontent",180)/10,0)." days"));
      	        $sql = "DELETE FROM " . db_prefix("debuglog") . " WHERE date <'$timestamp'";
 	   	db_query($sql);
       		require_once("lib/gamelog.php");
       		gamelog("Cleaned up ".db_affected_rows()." from ".db_prefix("debuglog")." older than $timestamp.",'maintenance');

		//Clean up game log
		$timestamp = date("Y-m-d H:i:s",strtotime("-1 month"));
		$sql = "DELETE FROM ".db_prefix("gamelog")." WHERE date < '$timestamp' ";
		db_query($sql);
		gamelog("Cleaned up ".db_prefix("gamelog")." table removing ".db_affected_rows()." older than $timestamp.","maintenance");

		//Clean up old comments

		$sql = "DELETE FROM " . db_prefix("commentary") . " WHERE postdate<'".date("Y-m-d H:i:s",strtotime("-".getsetting("expirecontent",180)." days"))."'";
		db_query($sql);
		gamelog("Deleted ".db_affected_rows()." old comments.","comment expiration");
		
		//Clean up old moderated comments

		$sql = "DELETE FROM " . db_prefix("moderatedcomments") . " WHERE moddate<'".date("Y-m-d H:i:s",strtotime("-".getsetting("expirecontent",180)." days"))."'";
		db_query($sql);
		gamelog("Deleted ".db_affected_rows()." old moderated comments.","comment expiration");
	}
	if (strtotime(getsetting("lastdboptimize", date("Y-m-d H:i:s", strtotime("-1 day")))) < strtotime("-1 day"))
	require_once("lib/newday/dbcleanup.php");
?>
