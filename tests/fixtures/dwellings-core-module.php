<?php
// A stand-in for the Dwellings core module (lotgd-modules, modules/dwellings.php and modules/dwellings/): it makes the
// calls Dwellings makes on the game's core, in the same order and with the same arguments, over a dwelling that needs no
// tables: dwelling 7 and dwelling 4294967295 (the largest ID, whose commentary sections are 20 characters).
function MODULE_getmoduleinfo() {
    return ["name"=>"Dwellings core fixture","version"=>"1.0","author"=>"Synthetic","category"=>"Tests",
        "settings"=>["Fixture settings,title","logoutlocation"=>"What text should be used as location for people inside a dwelling?,text|Inside dwelling"],
        "prefs"=>["Fixture preferences,title","location_saver"=>"Which city was the person last in?,viewonly","dwelling_saver"=>"Which dwelling ID was the player last in?,int|0"]];
}
function MODULE_install() {
    module_addhook("village");
    module_addhook("player-login");
    return true;
}
function MODULE_uninstall() { return true; }

function MODULE_dohook($hookname, $args) {
    global $session;
    switch ($hookname) {
    case "village":
        // dwellings/dohook/village.php
        tlschema($args['schemas']['gatenav']);
        addnav($args['gatenav']);
        tlschema();
        addnav(array("%s", translate_inline("Local Dwellings")), "runmodule.php?module=MODULE");
        set_module_pref("dwelling_saver", 0);
        break;
    case "player-login":
        // dwellings/dohook/player-login.php
        $page = $session['user']['restorepage'];
        if (substr($page, 0, 36) == "runmodule.php?module=MODULE&op=enter") {
            $grab = explode("=", $page);
            $dwid = $grab[count($grab) - 1];
            invalidatedatacache("dwellings-sleepers-$dwid");
        }
        break;
    }
    return $args;
}

function MODULE_run() {
    // dwellings.php, dwellings_run()
    checkday();
    page_header("Dwellings");
    global $session;
    $op = httpget("op");
    $dwid = (int)httpget("dwid");
    switch ($op) {
    case "enter": MODULE_enter($dwid); break;
    case "logout": MODULE_logout($dwid); break;
    case "kickout": MODULE_kickout($dwid); break;
    case "coffers": MODULE_coffers($dwid); break;
    case "sell": MODULE_sell($dwid); break;
    default: MODULE_hamlet(); break;
    }
    if ($op != "") {
        addnav("Leave");
        addnav("Return to Hamlet", "runmodule.php?module=MODULE");
    } else {
        addnav("Navigation");
        villagenav();
    }
    page_footer();
}

function MODULE_hamlet() {
    // dwellings/run/case_.php
    global $session;
    if (get_module_pref("dwelling_saver") > 0) {
        $session['user']['location'] = get_module_pref("location_saver");
        set_module_pref("dwelling_saver", 0);
    } else {
        set_module_pref("location_saver", $session['user']['location']);
    }
    output("You leave the village in search of a place to dwell.");
    addnav("Dwellings");
    addnav("Enter dwelling 7", "runmodule.php?module=MODULE&op=enter&dwid=7");
    addnav("Enter dwelling 4294967295", "runmodule.php?module=MODULE&op=enter&dwid=4294967295");
}

function MODULE_enter($dwid) {
    // dwellings/run/case_enter.php
    global $session;
    if ($session['user']['location'] != get_module_setting("logoutlocation"))
        set_module_pref("location_saver", $session['user']['location']);
    checkday();
    page_header("%s", sanitize("Dwelling $dwid"));
    set_module_pref("dwelling_saver", $dwid);
    output_notl("`c`b%s`b`n`n%s`n`n`c`0", "Dwelling $dwid", "A plain room with straw beds.");
    addnav("Leave");
    addnav("Go to Sleep (Log Out)", "runmodule.php?module=MODULE&op=logout&dwid=$dwid");
    $ac = db_prefix("accounts");
    $mu = db_prefix("module_userprefs");
    $sql = "SELECT $ac.name AS name, $ac.acctid AS acctid, $mu.userid FROM $mu INNER JOIN $ac ON $ac.acctid = $mu.userid"
        . " WHERE $mu.modulename = 'MODULE' AND $mu.setting = 'dwelling_saver' AND $mu.value = $dwid AND $ac.loggedin = 0";
    $res = db_query_cached($sql, "dwellings-sleepers-$dwid");
    $i = 0;
    $num = db_num_rows($res);
    while ($row1 = db_fetch_assoc($res)) {
        $pre = "";
        $suf = "";
        if ($i == 0) $pre = translate_inline("`nThe following people are sleeping here: ");
        elseif ($i > 0 && $num > 2) $pre = ", ";
        if ($i > 0 && $i == ($num - 1)) $pre = $pre . "" . translate_inline("and ");
        if ($i == ($num - 1)) $suf = ".`n`n";
        output_notl("%s%s%s", $pre, $row1['name'], $suf);
        {
            $link = "runmodule.php?module=MODULE&op=kickout&who={$row1['acctid']}&dwid=$dwid";
            rawoutput("<a href='$link'>(Kick out {$row1['acctid']})</a> ");
            addnav("", $link);
        }
        $i++;
    }
    $session['user']['location'] = get_module_setting("logoutlocation");
    addnav("Dwellings Extras");
    addnav("The Coffers", "runmodule.php?module=MODULE&op=coffers&dwid=$dwid");
    addnav("Sell this dwelling", "runmodule.php?module=MODULE&op=sell&dwid=$dwid");
    require_once("lib/commentary.php");
    addcommentary();
    viewcommentary("dwellings-" . $dwid, "The walls echo past comments", 20, "says");
}

function MODULE_logout($dwid) {
    // dwellings/run/case_logout.php, past the sleeper count
    global $session;
    $loc = get_module_setting("logoutlocation");
    if ($session['user']['loggedin']) {
        $session['user']['restorepage'] = "runmodule.php?module=MODULE&op=enter&dwid=$dwid";
        $sql = "UPDATE " . db_prefix("accounts") . " SET loggedin=0, location='" . get_module_setting("logoutlocation") . "', restorepage='{$session['user']['restorepage']}' WHERE acctid = " . $session['user']['acctid'];
        db_query($sql);
        invalidatedatacache("charlisthomepage");
        invalidatedatacache("list.php-warsonline");
        invalidatedatacache("dwellings-sleepers-$dwid");
        modulehook("player-logout");
    }
    $session = array();
    redirect("index.php");
}

function MODULE_kickout($dwid) {
    // dwellings/run/case_kickout.php, with a sleeper chosen
    global $session;
    addnav("Navigation");
    addnav("Back to Dwelling", "runmodule.php?module=MODULE&op=enter&dwid=$dwid");
    $who = httpget('who');
    if ($who > 0) {
        set_module_pref("dwelling_saver", 0, "MODULE", $who);
        $sql = "UPDATE " . db_prefix("accounts") . " SET restorepage='village.php',location='" . get_module_pref("location_saver", "MODULE", $who) . "' WHERE acctid=$who";
        db_query($sql);
        $msg = "`2%s`2 woke you up while you were sleeping in their %s`2 and sent you to the fields to sleep.";
        $mailmessage = array($msg, $session['user']['name'], translate_inline("Shack"));
        require_once("lib/systemmail.php");
        systemmail($who, array("`2You were kicked out by %s`2", $session['user']['name']), $mailmessage);
        output("You woke this person up and sent them to the fields to finish out their rest.");
    }
}

function MODULE_coffers($dwid) {
    // dwellings/run/case_coffers.php: a deposit is logged as a comment in the coffers section
    global $session;
    page_header("Coffers");
    require_once("lib/commentary.php");
    if (httpget('subop') == "dep") {
        $message = sprintf_translate("::deposited `4%s %s%s`&.", 5, "`^", "gold");
        injectrawcomment("coffers-$dwid", $session['user']['acctid'], $message);
        output("`2You deposited 5 gold.`n");
    }
    addnav("Deposit 5 gold", "runmodule.php?module=MODULE&op=coffers&subop=dep&dwid=$dwid");
    addnav("Back to Dwelling", "runmodule.php?module=MODULE&op=enter&dwid=$dwid");
    addcommentary();
    viewcommentary("coffers-" . $dwid, "A log of deposits is kept here", 10, "says");
}

function MODULE_sell($dwid) {
    // dwellings/run/case_manage.php, selling with commwhat = Moderate: the comments go to the audit, then are deleted
    global $session;
    $sql = "SELECT " . db_prefix("commentary") . ".*," . db_prefix("accounts") . ".name," . db_prefix("accounts") . ".login, " . db_prefix("accounts") . ".clanrank,"
        . db_prefix("clans") . ".clanshort FROM " . db_prefix("commentary") . " INNER JOIN " . db_prefix("accounts") . " ON " . db_prefix("accounts") . ".acctid = " . db_prefix("commentary")
        . ".author LEFT JOIN " . db_prefix("clans") . " ON " . db_prefix("clans") . ".clanid=" . db_prefix("accounts") . ".clanid WHERE (section = 'dwellings-$dwid' OR section='coffers-$dwid')";
    $res = db_query($sql);
    $invalsections = array();
    while ($row = db_fetch_assoc($res)) {
        $sql = "INSERT LOW_PRIORITY INTO " . db_prefix("moderatedcomments") . " (moderator,moddate,comment) VALUES ('{$session['user']['acctid']}','" . date("Y-m-d H:i:s") . "','" . addslashes(serialize($row)) . "')";
        db_query($sql);
        $invalsections[$row['section']] = 1;
    }
    foreach ($invalsections as $key => $dummy) {
        invalidatedatacache("comments-$key");
    }
    $sql = "DELETE FROM " . db_prefix("commentary") . " WHERE section = 'dwellings-$dwid' OR section='coffers-$dwid'";
    db_query($sql);
    output("You sold the dwelling.");
}
