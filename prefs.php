<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// addnews ready
// mail ready
// translator ready

require_once("lib/http.php");
require_once __DIR__ . '/src/Security/PreferenceState.php';

require_once("lib/villagenav.php");
require_once("lib/common.php");

tlschema("prefs");
require_once 'lib/accounts.php';
require_once 'lib/charcleanup.php';
require_once 'lib/player_mutation.php';
// Every refusal here answers in the game's frame with the way back to the preferences (Phase 6 task 27, no dead ends).
require_once 'lib/prefs_email.php';
require_once 'lib/remembered_choices.php';
if ($_POST || in_array(httpget('op'), ['suicide', 'ironman', 'newcharacter'], true)) { resurrection_require_post(); }
foreach ($_POST as $key => $value) {
    if (!is_string($value)) resurrection_prefs_refuse(400, 'Invalid preference.');
}
// Validate every module namespace before any preference or account write.
// Visibility in showform is not permission to write an arbitrary internal preference.
// Maintenance task 25: a module's user_ and check_ preferences save when their value fits the type the page showed
// (lib/prefs_module.php); until then every posted one was refused, so no player could save them.
require_once 'lib/prefs_module.php';
try {
    $modulePatch = resurrection_prefs_module_patch($_POST);
} catch (DomainException $error) {
    resurrection_prefs_refuse($error->getCode() === 403 ? 403 : 400, $error->getMessage());
}
// 1.1.2's Skin preference posted here and set the template cookie; the skins and the preference are gone (Phase 5
// task 15). A page rendered before this change may still post the old field; it is never read (see below).

require_once("lib/is_email.php");
require_once("lib/showform.php");
require_once("lib/sanitize.php");

page_header("Preferences");

$op = httpget('op');

if ($op=="suicide" && getsetting("selfdelete",0)!=0) {
	$userid = (int)$session['user']['acctid'];
	require_once("lib/admin_authority.php");
	// One-use intent bound to this account; the cleanup, the account row and the news line commit together.
	if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'confirmed']) !== []) resurrection_prefs_refuse(400, 'Invalid request.');
	resurrection_consume_action('prefs-suicide', resurrection_suicide_context($session['user']));
	// Maintenance task 21: deleting one's own character cannot be undone, so it asks on a page from the server first (1.1.2
	// asked in the browser). The question says what is deleted and what is kept, as docs/HOST-GUIDE.md section 7 ("What
	// deleting a character removes") states it; its answer carries the same intent, issued again. Cancel returns here.
	require_once("lib/admin_table.php");
	resurrection_staff_question("prefs.php?op=suicide&userid=$userid", 'Preferences', translate_inline('Delete your character?'),
		sprintf_translate('%s, level %s, %s dragon kills', full_sanitize((string)$session['user']['name']), (int)$session['user']['level'], (int)$session['user']['dragonkills']), [
			translate_inline('Deleted: your account and what exists only about you: your saved page, comments, mail sent and received, news lines, module preferences, account mail links, debug log lines, poll votes, your petitions with the staff\'s discussion of them, and your account mail log rows older than a day.'),
			translate_inline('Kept without you: what other players and staff rely on. A comment kept for the moderation history shows "Deleted character" as its author. Debug log lines about another account, petitions you closed, clan and Message of the day texts you wrote and game log lines stay, with your account taken out.'),
			translate_inline('Kept as they are: bans, and the Daily News line that records the deletion and names you.'),
			translate_inline('This cannot be undone: you are signed out, and the character cannot be brought back.'),
		], translate_inline('Delete Character'), 'prefs.php', ['prefs-suicide', resurrection_suicide_context($session['user'])]);
	try {
		resurrection_admin_mutation(function () use ($userid) {
			global $session;
			resurrection_char_delete($userid, CHAR_DELETE_SUICIDE);
			addnews("`#%s quietly passed from this world.",$session['user']['name']);
		}, $userid);
	} catch (ResurrectionCharacterDeletionVetoed $error) {
		resurrection_prefs_refuse(409, 'Your character was not deleted.');
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error); resurrection_prefs_refuse(500, 'Nothing was changed. Return to your preferences and try again.');
	}
	output("Your character has been deleted!");
	addnav("Login Page", "index.php");
	invalidatedatacache("charlisthomepage");
	invalidatedatacache("list.php-warsonline");
	resurrection_end_session();
    header('Location: index.php', true, 303);
    exit();
} elseif ($op === 'newcharacter') {
	// Ironman mode (Maintenance task 151, issue #41): lay the character to rest and start a new one on the account. It asks on a
	// page from the server, and ends with a redirect (lib/ironman.php).
	require_once 'lib/ironman.php';
	resurrection_ironman_new_character_op();
} elseif ($op === 'started') {
	// The page that redirect lands on: it reads the new character, which the request that made it could not.
	require_once 'lib/ironman.php';
	resurrection_ironman_started_page();
} else {

	checkday();
	if ($session['user']['alive']){
		villagenav();
	}else{
		addnav("Return to the news","news.php");
	}


    $oldvalues = $session['user']['prefs'];

	$post = httpallpost();
	// The address (Phase 6 task 13c, S11 section 4.2): its own forms and ops, never the preferences form.
	require_once 'lib/prefs_email.php';
	$emailnotice = '';
	// Ironman mode (Maintenance task 151): turning it on has its own button and its own question; its POST is never preferences.
	$ironmannotice = '';
	if ($op === 'ironman') {
		require_once 'lib/ironman.php';
		$ironmannotice = resurrection_ironman_optin();
		$post = [];
	}
	if (in_array($op, ['verifyemail', 'changeemail', 'dismissverify'], true)) {
		$emailnotice = resurrection_prefs_email_op($op);
		$post = [];
	}
	// A page rendered before this release may still post the old hidden field; it is never read. Nor is the Skin
	// field such a page posts (Phase 5 task 15).
	unset($post['oldvalues'], $post['template']);

	if (count($post)==0){
	}else{
		$nonsettings = array(
			"csrf_token"=>1,
            "currentpassword"=>1,
            "pass1"=>1,
			"pass2"=>1,
			"email"=>1,
			"emailpassword"=>1,
			"newemail"=>1,
			RESURRECTION_ACCOUNT_PROMPT_PREF=>1,
			"bio"=>1
		);
		// Check the preferences this post would store before anything is changed.
		$candidate = $session['user']['prefs'];
		foreach ($post as $key => $val) {
			if ((isset($nonsettings[$key]) && $nonsettings[$key]) || strstr((string)$key, "___")) continue;
			$candidate[$key] = httppost((string)$key);
		}
		try {
			$candidate = \Resurrection\Security\PreferenceState::map($candidate);
			\Resurrection\Security\PreferenceState::encode($candidate);
		} catch (DomainException $error) {
			resurrection_prefs_refuse(400, 'Your preferences were not saved: a value is not valid. Nothing was changed.');
		}
        $pass1 = $_POST['pass1'] ?? '';
        $pass2 = $_POST['pass2'] ?? '';
        if ($pass1 !== $pass2) { output('Your passwords do not match.`n'); }
        elseif ($pass1 !== '') {
            try {
                $_SESSION['auth_version'] = resurrection_change_password((int)$session['user']['acctid'], $_POST['currentpassword'] ?? '', $pass1);
                resurrection_rotate_session();
                output('Your password has been changed.`n');
            } catch (InvalidArgumentException | DomainException $error) { output('Password change rejected. Check your current password and use 12 to 72 bytes for the new password.`n'); }
        }
        unset($_POST['currentpassword'], $_POST['pass1'], $_POST['pass2']);

		reset($post);
		foreach($post as $key=>$val){
			// If this is one we don't save, skip
			if (isset($nonsettings[$key]) && $nonsettings[$key]) continue;
			// A module's preference is saved below, from its checked value (maintenance task 25).
			if (strstr((string)$key, "___")) continue;
			if (isset($oldvalues[$key]) &&
					$val == $oldvalues[$key]) continue;
			// The posted name and value as text (maintenance task 22d): 1.1.2 wrote them into the debug line as they came,
			// so a "<" typed in a value was read as markup there, and since debug() reads codes a backtick would start one.
			debug("Setting " . prevent_colors(htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8')) . " to "
				. prevent_colors(htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8')));
			$session['user']['prefs'][$key]=$candidate[$key];
		}
		// Maintenance task 108 (issue #37): turning "remember my race and specialty" off drops what the last Dragon kill noted.
		if (!resurrection_remembering()) unset($session['user']['prefs'][RESURRECTION_REMEMBER_RACE], $session['user']['prefs'][RESURRECTION_REMEMBER_SPECIALTY]);
		// Each changed module preference, the notifyuserprefchange hook told first, as 1.1.2 did.
		resurrection_prefs_module_save($modulePatch);
		$bio = ($_POST['bio'] ?? '');
		$bio = comment_sanitize($bio);
		if ($bio!=comment_sanitize($session['user']['bio'])){
			if ($session['user']['biotime']>"9000-01-01") {
				output("`\$You cannot modify your bio.");
				output("It has been blocked by the administrators!`0`n");
			}else{
				$session['user']['bio']=$bio;
				$session['user']['biotime']=date("Y-m-d H:i:s");
			}
		}
		// 1.1.2 changed the address from this form with no password and no check (F2); a page rendered before this
		// release may still post the field, which is never read. The address has its own form below (Phase 6 task 13c).
		output("Settings Saved");
	}

	if (!isset($session['user']['prefs']['timeformat'])) $session['user']['prefs']['timeformat'] = "[m/d h:ia]";

	$form=array(
		"Account Preferences,title",
		"currentpassword"=>"Current password,password",
        "pass1"=>"New password (12 to 72 bytes),password",
		"pass2"=>"Retype,password",
		"Display Preferences,title",
		"language"=>"Language,enum,".getsetting("serverlanguages","en,English,de,Deutsch,fr,Français,dk,Danish,es,Español,it,Italian"),
		"tabconfig"=>"Show config sections in tabs,bool",
		"Game Behavior Preferences,title",
		"emailonmail"=>"Send email when you get new Ye Olde Mail?,bool",
		"systemmail"=>"Send email for system generated messages?,bool",
		"dirtyemail"=>"Allow profanity in received Ye Olde Poste messages?,bool",
		"fightstophealth"=>"Stop automatic fighting when my health falls below"
			."<span class='rz-form-help'>".str_replace(',', '&#44;', htmlspecialchars(translate_inline('A fight of 5 rounds, 10 rounds or until the end stops after the round that leaves your health under this share of your hit points, and waits for you to fight on or run. One round at a time is never stopped. Off by default.'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))."</span>"
			.",enum,0,Off,10,10 percent,20,20 percent,25,25 percent,30,30 percent,40,40 percent,50,50 percent,60,60 percent,70,70 percent,80,80 percent,90,90 percent",
		"fightsummary"=>"Fold runs of ordinary fight rounds into one summary line"
			."<span class='rz-form-help'>".str_replace(',', '&#44;', htmlspecialchars(translate_inline('Three or more rounds in a row that hold only plain hits and misses are folded into one line with the damage dealt and taken; open it to read every round. Rounds with a critical hit, a riposte, a buff, experience or any other line are always shown in full, and so is the last round. On by default.'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))."</span>"
			.",bool",
		"rememberchoices"=>"Offer my last race and specialty first after a Dragon kill"
			."<span class='rz-form-help'>".str_replace(',', '&#44;', htmlspecialchars(translate_inline('A Dragon kill starts you over, and the new day asks for your race and your specialty again. With this on, the race and the specialty you had are listed first on those pages and marked as your last choice. You still choose; nothing is chosen for you. Turn it off and the game forgets them. On by default.'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))."</span>"
			.",bool",
		"timestamp"=>"Show timestamps in commentary?,enum,0,None,1,Real Time [12/25 1:27pm],2,Relative Time (1h35m)",
		"timeformat"=>array("Timestamp format (currently displaying time as %s whereas default format is \"[m/d h:ia]\"),string,20",
			date($session['user']['prefs']['timeformat'],
				strtotime("now") + (($session['user']['prefs']['timeoffset'] ?? 0) * 60 * 60))),
		"timeoffset"=>array("Hours to offset time displays (%s currently displays as %s)?,int",
			date($session['user']['prefs']['timeformat']),
			date($session['user']['prefs']['timeformat'],
				strtotime("now") + (($session['user']['prefs']['timeoffset'] ?? 0) * 60 * 60))),
		"ihavenocheer"=>"`0Always disable all holiday related text replacements (such as a`1`0l`1`0e => e`1`0g`1`0g n`1`0o`1`0g for December),bool",
		"bio"=>"Short Character Biography (255 chars max),string,255",
		"nojump"=>"Don't jump to comment areas after refreshing or posting a comment?,bool",
	);
	$prefs = $session['user']['prefs'];
	$prefs['bio'] = $session['user']['bio'];
	// Default tabbed config to true
	if (!isset($prefs['tabconfig'])) $prefs['tabconfig'] = 1;
	// Folding long fights' ordinary rounds is on until the player turns it off (issue #34).
	if (!isset($prefs['fightsummary'])) $prefs['fightsummary'] = 1;
	// Offering the last race and specialty first is on until the player turns it off (issue #37).
	if (!isset($prefs['rememberchoices'])) $prefs['rememberchoices'] = 1;

	// Okay, allow modules to add prefs one at a time.
	// We are going to do it this way to *ensure* that modules don't conflict
	// in namespace.
	$sql = "SELECT modulename FROM " . db_prefix("modules") . " WHERE infokeys LIKE '%|prefs|%' AND active=1 ORDER BY modulename";
	$result = db_query($sql);
	$everfound = 0;
	$foundmodules = array();
	$msettings = array();
	$mdata = array();
	while ($row = db_fetch_assoc($result)) {
		$module = $row['modulename'];
		$info = get_module_info($module);
		if (count($info['prefs']) <= 0) continue;
		$tempsettings = array();
		$tempdata = array();
		$found = 0;
		while (list($key, $val) = resurrection_array_next($info['prefs'])) {
			$isuser = preg_match("/^user_/", $key);
			$ischeck = preg_match("/^check_/", $key);

			// The declaration as the save reads it (lib/prefs_module.php, maintenance task 25).
			$x = resurrection_prefs_module_declaration($val);
			$type = explode(",", $x[0]);
			if (isset($type[1])) $type = trim($type[1]);
			else $type = "string";

			// Okay, if we have a title section, let's copy over the last
			// title section
			if (strstr($type, "title")) {
				if ($found) {
					$everfound = 1;
					$found = 0;
					$msettings = array_merge($msettings, $tempsettings);
					$mdata = array_merge($mdata, $tempdata);
				}
				$tempsettings = array();
				$tempdata = array();
			}

			if (!$isuser && !$ischeck && !strstr($type,"title") &&
					!strstr($type, "note"))
				continue;
			if ($isuser) {
				$found = 1;
			}
			// If this is a check preference, we need to call the modulehook
			// checkuserpref  (requested by cortalUX)
			// The save asks the hook the same way (lib/prefs_module.php), so it accepts what is shown here and nothing else.
			if ($ischeck) {
				$shown = resurrection_prefs_module_field($module, $key, $val);
				if ($shown === null) continue;
				$x = $shown;
				$found = 1;
			}

			$tempsettings[$module."___".$key] = $x[0];
			if (array_key_exists(1, $x)) {
				$tempdata[$module."___".$key] = $x[1];
			}
		}
		if($found) {
			$msettings = array_merge($msettings, $tempsettings);
			$mdata = array_merge($mdata, $tempdata);
			$everfound = 1;
		}

		// If we found a user editable one
		if ($everfound) {
			// Collect the values
			$foundmodules[]=$module;
		}
	}
	// The player's stored values, each module's and the account bound (maintenance task 25).
	foreach ($foundmodules as $module) {
		$rows = db_query("SELECT modulename,setting,value FROM " . db_prefix("module_userprefs") . " WHERE modulename=? AND (setting LIKE 'user_%' OR setting LIKE 'check_%') AND userid=?",
			true, [$module, (int)$session['user']['acctid']]);
		foreach ($rows as $row1) {
			$mdata[$row1['modulename']."___".$row1['setting']] = $row1['value'];
		}
	}
	addnav('View Bio','bio.php?char='.$session['user']['acctid'].'&ret='.urlencode($_SERVER['REQUEST_URI']));
	
	$form = array_merge($form, $msettings);
	$prefs = array_merge($prefs, $mdata);
	resurrection_prefs_email_section($emailnotice);
	rawoutput("<form action='prefs.php?op=save' method='POST'>" . resurrection_csrf_field());
	// 1.1.2 posted the shown values back as a serialized `oldvalues` field; the stored preferences are compared instead.
	// Save is the page's primary action (Phase 5 task 9).
	showform($form,$prefs,false,false,true);

	rawoutput("</form><br />");
	addnav("","prefs.php?op=save");
	// Ironman mode: what the character is, and the one choice the realm offers it.
	require_once 'lib/ironman.php';
	resurrection_ironman_prefs_section($ironmannotice);

	// Stop clueless lusers from deleting their character just because a
	// monster killed them.
	if ($session['user']['alive'] && getsetting("selfdelete",0)!=0) {
		rawoutput("<form action='prefs.php?op=suicide&userid={$session['user']['acctid']}' method='POST'>" . resurrection_action_fields('prefs-suicide', resurrection_suicide_context($session['user'])));
		$deltext = translate_inline("Delete Character");
		rawoutput("<table class='noborder' width='100%'><tr><td width='100%'></td><td".resurrection_presentation('danger-cell')." align='right'>");
		// Maintenance task 21: the press asks on a page from the server (above), not in the browser (Phase 5 task 9 asked
		// in assets/ui/behaviors.js; 1.1.2 with an onClick confirm).
		rawoutput("<input type='submit' class='button rz-button-danger' value='$deltext'>".resurrection_form_script());
		rawoutput("</td></tr></table>");
		rawoutput("</form>");
		addnav("","prefs.php?op=suicide&userid={$session['user']['acctid']}");
	}
}
page_footer();
?>