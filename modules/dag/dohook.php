<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../../src/Compatibility/array_cursor.php';
function dag_dohook_private($hookname,$args){
	require_once("modules/dag/misc_functions.php");
	global $session;
	switch($hookname){
	case "pvpwin":
		$args = dag_pvpwin($args);
		break;
	case "pvplistcolumns":
		// The open bounty on each player the PvP target list shows (issue #38).
		$args = dag_pvplistcolumns($args);
		break;
	case "dragonkill":
		// handle bounties -- they go away on defeat of green dragon. Only the open ones: a bounty already won stays
		// collectable by its winner (issue #40).
		$windate = date("Y-m-d H:i:s");
		db_query('UPDATE ' . db_prefix('bounty') . ' SET status=1,winner=0,windate=? WHERE target=? AND status=0',true,[$windate,(int)$session['user']['acctid']]);
		// Notoriety and the inn attack count start again with the new life (issue #40).
		set_module_pref("notoriety",0);
		set_module_pref("innattacks",0);
		break;
	case "inn-desc":
		if (getsetting("pvp",1)) {
			output("`nDag Durnick sits, sulking in the corner with a pipe clamped firmly in his mouth.`n");
		}
		break;
	case "inn":
		if (getsetting("pvp",1)) {
			addnav("Things to do");
			addnav("D?Talk to Dag Durnick","runmodule.php?module=dag");
		}
		break;
	case "delete_character":
		// handle bounties -- they go away on character deletion
		$windate = date("Y-m-d H:i:s");
		db_query('UPDATE ' . db_prefix('bounty') . ' SET status=1,winner=0,windate=? WHERE target=? AND status=0',true,[$windate,(int)$args['acctid']]);
		// A deleted winner's bounties not yet collected close with no payout (issue #40); the winner stays recorded.
		db_query('UPDATE ' . db_prefix('bounty') . ' SET status=1,windate=? WHERE winner=? AND status=2',true,[$windate,(int)$args['acctid']]);
		break;
	case "superuser":
		if ($session['user']['superuser'] & SU_EDIT_USERS) {
			addnav("Module Configurations");
			// Stick the admin=true on so that runmodule will let us run
			// even if the module is deactivated
			// Named as its page is (Maintenance task 13): the staff shell lists it under World, Module editors.
			addnav("Dag's Bounty Lists", "runmodule.php?module=dag&manage=true&admin=true");
		}
		break;
	case "newday":
		set_module_pref("bounties",0);
		break;
	case "showsettings":
		$info = dag_getmoduleinfo();
		$parts = array();
		$values = array();
		while(list($key,$val)= resurrection_array_next($info['settings'])) {
			if (is_array($val)) {
				$x = explode("|", $val[0]);
			} else {
				$x = explode("|", $val);
			}
			$y = explode(",", $x[0]);
			if ($y[1] == "title") $parts[$key] = $x[0];
			else $parts[$key] = $y[0] . ",viewonly";
			$values[$key] = get_module_setting($key);
		}
		$args['settings'] = array_merge($args['settings'], $parts);
		$args['values'] = array_merge($args['values'], $values);
		break;
	}
	return $args;
}
?>
