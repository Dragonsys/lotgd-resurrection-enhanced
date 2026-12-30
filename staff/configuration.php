<?php
define('RESURRECTION_ENTRY', true);
// This page lives in staff/: includes and templates are found from the game's folder, as for the pages in it.
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/src/autoload.php';
require_once 'lib/common.php';
require_once 'lib/typed_editor.php';
require_once 'lib/configuration_descriptors.php';
check_su_access(SU_EDIT_CONFIG);
try {
    $op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'save', 'confirm', 'updatecheck_now', 'modlist_now', 'modulesettings', 'webcron', 'webcron_on', 'webcron_off', 'webcron_new', 'accountmail', 'accountmail_test', 'accountmail_on', 'accountmail_off', 'accountmail_staff_on', 'accountmail_staff_off', 'privacy', 'privacy_save', 'privacy_default', 'gamelist', 'gamelist_save', 'gamelist_register', 'maintenance', 'maintenance_save'], '');
    if (str_starts_with($op, 'webcron')) {
        // Web maintenance (Phase 6 task 5a): every change is a POST with the CSRF token. Turning it on and making a new
        // address both make a new secret, which this page shows once.
        require_once 'lib/webcron.php';
        require_once 'lib/gamelog.php';
        $secret = null;
        if ($op !== 'webcron') {
            resurrection_require_post();
            if ($op === 'webcron_new' || $op === 'webcron_off') {
                // Maintenance task 20: a new address and Turn off ask on a page from the server first (their browser
                // question until then), because the address in use stops working at once; Turn on does not ask.
                require_once 'lib/admin_table.php';
                if (!array_key_exists('confirmed', $_POST)) {
                    header('Cache-Control: no-store');
                    page_header('Web maintenance');
                    require_once 'lib/superusernav.php';
                    superusernav();
                    require_once 'lib/game_settings.php';
                    resurrection_settings_pages_navs();
                }
                $status = resurrection_webcron_status();
                $lines = ['The address in use stops working at once: a scheduler that fetches it gets nothing, and the game\'s daily maintenance does not run from it.'];
                $lines[] = $op === 'webcron_new' ? 'The new address is shown once, on the next page. Put it in your scheduler.'
                    : 'Turning web maintenance on again makes a new address. Daily maintenance needs the command (php cron.php) or that address.';
                resurrection_staff_question("staff/configuration.php?op=$op", 'Web maintenance', $op === 'webcron_new' ? 'Make a new maintenance address?' : 'Turn off web maintenance?',
                    'The web maintenance address made ' . resurrection_webcron_when($status['made']), $lines,
                    $op === 'webcron_new' ? 'Make a new address' : 'Turn off web maintenance', 'staff/configuration.php?op=webcron');
            }
            if ($op === 'webcron_off') { resurrection_webcron_disable(); gamelog('Turned off web maintenance', 'settings'); }
            else { $secret = resurrection_webcron_enable(); gamelog($op === 'webcron_on' ? 'Turned on web maintenance' : 'Made a new web maintenance address', 'settings'); }
        }
        header('Cache-Control: no-store');
        page_header('Web maintenance');
        require_once 'lib/superusernav.php';
        superusernav();
        require_once 'lib/game_settings.php';
        resurrection_settings_pages_navs();
        resurrection_webcron_render($secret);
        unset($secret);
        page_footer();
    }
    if (str_starts_with($op, 'accountmail')) {
        // Account mail (Phase 6 task 13a, S11): the status, the test mail to the signed-in administrator's own address,
        // the switch, and the staff switch (task 13b). Every change is a POST with the CSRF token and a one-use action token.
        require_once 'lib/account_mail_admin.php';
        require_once 'lib/gamelog.php';
        $acctid = (int)$session['user']['acctid'];
        $notice = $op === 'accountmail' ? '' : resurrection_account_mail_admin_handle($op, $acctid);
        header('Cache-Control: no-store');
        page_header('Account mail');
        require_once 'lib/superusernav.php';
        superusernav();
        require_once 'lib/game_settings.php';
        resurrection_settings_pages_navs();
        resurrection_account_mail_admin_render($acctid, $notice);
        page_footer();
    }
    if (str_starts_with($op, 'privacy')) {
        // The Privacy Policy (maintenance task 67, issue #18; lib/privacy_policy.php): the text in a box, Save and
        // Restore the default text, each a POST with the CSRF token and a one-use action token bound to the text shown.
        require_once 'lib/privacy_policy.php';
        [$notice, $refused, $shown] = $op === 'privacy' ? ['', false, null] : resurrection_privacy_admin_handle($op);
        if ($refused) http_response_code(400);
        header('Cache-Control: no-store');
        page_header('Privacy policy');
        require_once 'lib/superusernav.php';
        superusernav();
        require_once 'lib/game_settings.php';
        resurrection_settings_pages_navs();
        resurrection_privacy_admin_render($notice, $refused, $shown);
        page_footer();
    }
    if (str_starts_with($op, 'gamelist')) {
        // The Game List (maintenance task 137, issue #163; lib/game_list.php): list this game on the shared directory. One
        // form and the Register again button, each a POST with the CSRF token and a one-use action token bound to the choices shown.
        require_once 'lib/game_list.php';
        [$notice, $refused, $problems, $shown] = $op === 'gamelist' ? ['', false, [], null] : ($op === 'gamelist_register' ? resurrection_game_list_admin_register() : resurrection_game_list_admin_handle());
        if ($refused) http_response_code(400);
        header('Cache-Control: no-store');
        page_header('Game list');
        require_once 'lib/superusernav.php';
        superusernav();
        require_once 'lib/game_settings.php';
        resurrection_settings_pages_navs();
        resurrection_game_list_admin_render($notice, $refused, $problems, $shown);
        page_footer();
    }
    if (str_starts_with($op, 'maintenance')) {
        // Maintenance mode (maintenance task 148, issue #230; lib/maintenance_switch.php): close the game for players, or open it
        // again. One form, a POST with the CSRF token and a one-use action token bound to the state shown.
        require_once 'lib/maintenance_switch.php';
        [$notice, $refused, $shown] = $op === 'maintenance' ? ['', false, null] : resurrection_maintenance_admin_handle();
        if ($refused) http_response_code(400);
        header('Cache-Control: no-store');
        page_header('Maintenance mode');
        require_once 'lib/superusernav.php';
        superusernav();
        require_once 'lib/game_settings.php';
        resurrection_settings_pages_navs();
        resurrection_maintenance_admin_render($notice, $refused, $shown);
        page_footer();
    }
    if ($op !== 'modulesettings') {
        // Maintenance task 11: the game's own settings, in ten groups, with the setup checklist and a confirmation page
        // for the settings that delete data (lib/game_settings.php). It ends the page, or throws to the refusals below.
        require_once 'lib/game_settings.php';
        resurrection_game_settings_page($op);
    }
    $namespace = \Resurrection\Http\Input::string($_GET, 'module');
    if ($namespace==='core') throw new InvalidArgumentException();
    $layout = resurrection_editor_module($namespace)['settings'] ?? [];
    $schema = \Resurrection\Http\SettingDescriptor::declare($layout);
    $save = isset($_GET['save']);
    // A bounded setting outside its range (Phase 6 task 8) is refused on the page itself: nothing is saved, the status
    // is 400, and one line above the form says why. Every other refusal stays the plain 400 below.
    $refused = null;
    if ($save) {
        try { resurrection_settings_save($namespace, $schema); }
        catch (InvalidArgumentException $error) {
            for ($cause = $error; $cause !== null && $refused === null; $cause = $cause->getPrevious()) {
                if ($cause->getCode() === \Resurrection\Http\SettingDescriptor::OUT_OF_BOUNDS) $refused = $cause->getMessage();
            }
            if ($refused === null) throw $error;
        }
    }
    $values = resurrection_settings_values($namespace);
    if ($refused !== null) http_response_code(400);
    // Maintenance task 13: the pages of Game Settings are titled as their entries in the staff shell's navigation.
    page_header('Settings');
    require_once 'lib/superusernav.php';
    superusernav();
    require_once 'lib/game_settings.php';
    resurrection_settings_pages_navs();
    $url = 'staff/configuration.php?op=modulesettings&module='.rawurlencode($namespace).'&save=1';
    addnav('', $url);
    // Maintenance task 17: the module's settings say whose they are, with a link back to Modules (to the module's category)
    // for staff who manage modules: the Modules list's Settings opens this page.
    require_once 'lib/module_manager.php';
    resurrection_module_settings_heading($namespace);
    if ($refused !== null) rawoutput('<p class="rz-setting-refused" role="alert">'.htmlspecialchars($refused, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'</p>');
    resurrection_editor_form($url, 'settings-'.$namespace, resurrection_editor_context($schema, $values), $schema, $values, $layout);
    page_footer();
} catch (InvalidArgumentException|DomainException $error) {
    http_response_code(400); exit('Invalid or stale settings.');
} catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); http_response_code(500); exit('Settings were not saved.'); }
