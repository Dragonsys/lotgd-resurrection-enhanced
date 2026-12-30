<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
resurrection_require_post();
try {
    $ip = \Resurrection\Http\Input::string($_POST, 'ipfilter');
    $id = \Resurrection\Http\Input::string($_POST, 'uniqueid');
} catch (InvalidArgumentException $error) { http_response_code(400); exit('Invalid request.'); }
// Maintenance task 20: Lift ban asks on a page from the server first (its browser question until then), naming the ban
// and the accounts it matches; only the answer (confirmed=1, with a fresh CSRF token) lifts it. A ban lifted meanwhile
// is gone: the list says nothing and shows the bans left, as before.
$ban = db_query('SELECT ipfilter,uniqueid,banexpire,banreason FROM ' . db_prefix('bans') . ' WHERE ipfilter=? AND uniqueid=?', true, [$ip, $id]);
if ($ban !== []) {
    require_once("lib/ban_admin.php");
    require_once("lib/admin_table.php");
    $what = [];
    if ($ip !== '') $what[] = sprintf_translate("IP starting %s", $ip);
    if ($id !== '') $what[] = sprintf_translate("Browser ID %s", $id);
    $until = resurrection_ban_holds_until($ban[0]['banexpire']);
    $matched = resurrection_ban_affects($ip, $id);
    resurrection_staff_question("staff/user.php?op=delban", "Bans", translate_inline("Lift this ban?"), implode(', ', $what),
        [sprintf_translate("Reason: %s", full_sanitize((string)$ban[0]['banreason'])),
            $until === null ? translate_inline("It is permanent.") : sprintf_translate("It holds through %s.", date("M d, Y", $until)),
            $matched['total'] === 0 ? translate_inline("It matches no account now.") : ($matched['total'] === 1 ? translate_inline("It matches 1 account, which can sign in again at once.")
                : sprintf_translate("It matches %s accounts, which can sign in again at once.", number_format($matched['total']))),
            translate_inline("The ban is deleted, with its reason and end date: to ban again, add a new ban.")],
        translate_inline("Lift the ban"), "staff/user.php?op=removeban", null, ['ipfilter' => $ip, 'uniqueid' => $id]);
}
db_query('DELETE FROM ' . db_prefix('bans') . ' WHERE ipfilter=? AND uniqueid=?', true, [$ip, $id]);
redirect('staff/user.php?op=removeban');
