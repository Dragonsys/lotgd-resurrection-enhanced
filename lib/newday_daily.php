<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/datetime.php';
require_once __DIR__ . '/../src/Game/NewDayState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';
require_once __DIR__ . '/../src/Game/Expression.php';
require_once __DIR__ . '/module_declarations.php';
use Resurrection\Game\ModuleDeclaration;
use Resurrection\Game\NewDayState;

/**
 * The way out of a refusal on newday.php (Phase 6 task 27, no dead ends): back to the new day (its GET shows the
 * question or form the player is at: Dragon Points, race, specialty, the new day; with resurrection=true, Ramius's), or
 * null (the village; the Shades for the dead) when the new day's own stored-state checks refuse, so that its page would
 * refuse again.
 * @return array{0: string, 1: string}|null
 */
function resurrection_newday_way(): ?array {
    global $session;
    if (empty($session['loggedin'])) return null;
    try {
        if (function_exists('resurrection_dragon_point_state')) resurrection_dragon_point_state();
        require_once __DIR__ . '/specialty_onboarding.php';
        if ($session['user']['race'] && $session['user']['race'] !== RACE_UNKNOWN && !resurrection_specialty_missing() &&
            function_exists('resurrection_dragon_point_state')) resurrection_newday_validate();
    } catch (Throwable) { return null; }
    return ['Return to the new day', 'newday.php' . (httpget('resurrection') === 'true' ? '?resurrection=true' : '')];
}

/** A refusal on newday.php in the game's frame (Phase 6 task 27): the same status and message, with the way out. */
function resurrection_newday_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, 'It is a new day!', $message, resurrection_newday_way());
}

/** Read authoritative sources afresh; never invoke gameplay hooks while issuing a form.
 * @return array<string,mixed>
 */
function resurrection_newday_sources(bool $lock = false): array {
    global $session, $settings, $playermount;
    $suffix = $lock ? ' FOR UPDATE' : '';
    $modules = db_query('SELECT modulename,active FROM '.db_prefix('modules').' ORDER BY modulename'.$suffix);
    $rows = db_query('SELECT setting,value FROM '.db_prefix('settings').' ORDER BY setting'.$suffix);
    $settings = array_column($rows, 'value', 'setting');
    $defaults = ['turns'=>10,'nointerest'=>0,'mininterest'=>1,'maxinterest'=>10,'fightsforinterest'=>4,'maxgoldforinterest'=>100000,
        'pvpday'=>3,'gravefightsperday'=>10,'specialtybonus'=>1,'humanforestbonus'=>2,'gameoffsetseconds'=>0,'daysperday'=>4,
        'villagename'=>LOCATION_FIELDS,'bard'=>'`^Seth','barmaid'=>'`%Violet',
        'game_epoch'=>gmdate('Y-m-d 00:00:00 O', strtotime('-30 days'))];
    $material = array_intersect_key($settings, $defaults) + $defaults;
    foreach (['turns','fightsforinterest','maxgoldforinterest','pvpday','gravefightsperday','specialtybonus','humanforestbonus'] as $key) {
        NewDayState::integer($material[$key]);
    }
    NewDayState::integer($material['gameoffsetseconds'], -2147483648, 2147483647);
    NewDayState::integer($material['daysperday'], 1, 86400);
    if (!is_string($material['game_epoch']) || strtotime($material['game_epoch']) === false) throw new DomainException('Invalid game epoch.');
    NewDayState::rate($material['mininterest']); NewDayState::rate($material['maxinterest']);
    // Maintenance task 156 (issue #42): a switch, held as 0 or 1 the way resurrection_no_interest() reads it, so a change shows in the context.
    $material['nointerest'] = (int)$material['nointerest'] !== 0 ? 1 : 0;
    // Missing defaults remain request-local on GET and stable across the locked read.
    $settings += $defaults;
    $hooks = db_query('SELECT h.modulename,h.location,h.`function`,h.whenactive,h.priority FROM '.db_prefix('module_hooks').' h '.
        'INNER JOIN '.db_prefix('modules').' m ON m.modulename=h.modulename WHERE m.active=1 '.
        "AND h.location IN ('newday','pre-newday','newday-intercept') ORDER BY h.priority,h.modulename,h.location".$suffix);
    foreach (['newday','pre-newday','newday-intercept'] as $hook) $GLOBALS['modulehook_queries'][$hook] = [];
    foreach ($hooks as $hook) {
        if (!is_file(__DIR__.'/../modules/'.$hook['modulename'].'.php')) throw new DomainException('Missing active hook source.');
        $GLOBALS['modulehook_queries'][$hook['location']][] = $hook;
    }
    $GLOBALS['injected_modules'] = [[], []];
    $moduleSettings = db_query('SELECT modulename,setting,value FROM '.db_prefix('module_settings').' ORDER BY modulename,setting'.$suffix);
    $prefs = db_query('SELECT modulename,setting,value FROM '.db_prefix('module_userprefs').' WHERE userid=? ORDER BY modulename,setting'.$suffix, true, [(int)$session['user']['acctid']]);
    // The whole numbers the active modules' new days read (their `newday_integers` declarations, maintenance task 169,
    // issue #281): the stored value must be a whole number between its bounds, as the specialties' skill and uses and the
    // drinks' drunkenness always were. The Human's bonus is a game setting since maintenance task 174, checked above.
    $integers = [];
    foreach (resurrection_module_declarations(ModuleDeclaration::NEWDAY_INTEGERS) as $module => $declared) {
        foreach (ModuleDeclaration::newdayIntegers($declared) as $kind => $names) {
            foreach ($names as $name => $bounds) $integers[$kind][$module][$name] = $bounds;
        }
    }
    foreach ($prefs as $pref) {
        $bounds = $integers['prefs'][$pref['modulename']][$pref['setting']] ?? null;
        if ($bounds !== null) NewDayState::integer($pref['value'], $bounds[0], $bounds[1]);
    }
    foreach ($moduleSettings as $setting) {
        $bounds = $integers['settings'][$setting['modulename']][$setting['setting']] ?? null;
        if ($bounds !== null) NewDayState::integer($setting['value'], $bounds[0], $bounds[1]);
    }
    $GLOBALS['module_settings'] = []; $GLOBALS['module_prefs'] = [];
    $mountId = NewDayState::integer($session['user']['hashorse']);
    $playermount = [];
    if ($mountId) {
        $mounts = db_query('SELECT * FROM '.db_prefix('mounts').' WHERE mountid=?'.$suffix, true, [$mountId]);
        if (count($mounts) !== 1) throw new DomainException('Missing owned mount.');
        $playermount = $mounts[0];
        NewDayState::integer($playermount['mountforestfights'], -2147483648, 2147483647);
        \Resurrection\Game\BuffState::mount(\Resurrection\Security\ScalarState::read($playermount['mountbuff']), $session['user']);
    }
    $mountContext = $playermount;
    if ($mountId) $mountContext['mountbuff'] = \Resurrection\Security\ScalarState::read($playermount['mountbuff']);
    return ['settings'=>$material,'modules'=>$modules,'hooks'=>$hooks,'moduleSettings'=>$moduleSettings,'prefs'=>$prefs,'mount'=>$mountContext];
}

/** Validate account and effect authority before display calculation or mutation. */
function resurrection_newday_validate(): void {
    global $session, $baseaccount, $companions;
    if (resurrection_dragon_point_state() !== 0 || !$session['user']['race'] || $session['user']['race'] === RACE_UNKNOWN ||
        $session['user']['specialty'] === '') throw new DomainException('Incomplete onboarding.');
    require_once __DIR__ . '/specialty_onboarding.php';
    if (resurrection_specialty_missing()) throw new DomainException('Incomplete onboarding.');
    // Maintenance task 105 (issue #74): the race is one of the four bundled races or one an active race module offers
    // (the new day's race page sees to a player whose race module is off). Maintenance task 171 (issue #281): the specialty
    // is one a choice offers now (above: the new day's specialty page sees to a player whose specialty module is off or
    // gone) and of the shape the game stores.
    require_once __DIR__ . '/race_onboarding.php';
    require_once __DIR__ . '/specialty_onboarding.php';
    if (!is_string($session['user']['race']) || !resurrection_race_known($session['user']['race']) ||
        !resurrection_specialty_known($session['user']['specialty'])) throw new DomainException('Invalid bundled identity.');
    // The game's own specialty's skill and uses (lib/specialty_mystic.php) are checked as the modules' were: whole numbers up to 999999999.
    foreach (['mysticskill','mysticuses'] as $key) NewDayState::integer($session['user'][$key], 0, 999999999);
    foreach (['acctid','age','resurrections','dragonkills','turns','playerfights','transferredtoday','amountouttoday',
        'soulpoints','gravefights','seenmaster','maxhitpoints','charm','marriedto'] as $key) NewDayState::integer($session['user'][$key]);
    NewDayState::integer($session['user']['level'], 1, 1000000);
    NewDayState::integer($session['user']['hitpoints'], -2147483648, 2147483647);
    NewDayState::integer($session['user']['goldinbank'], -2147483648, 2147483647);
    if (!in_array($session['user']['alive'], [true,false,0,1,'0','1'], true)) throw new DomainException('Invalid life state.');
    foreach (['seendragon','boughtroomtoday'] as $key) NewDayState::integer($session['user'][$key], 0, 1);
    NewDayState::integer($session['user']['fedmount'], 0, 255);
    if (!array_key_exists('lastnewday', $baseaccount) || !is_string($baseaccount['lastnewday']) ||
        ($baseaccount['lastnewday'] !== '' && !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $baseaccount['lastnewday']))) throw new DomainException('Invalid daily marker.');
    if ($baseaccount['lastnewday'] !== '') {
        [$year,$month,$day] = array_map('intval', explode('-', $baseaccount['lastnewday']));
        if (!checkdate($month,$day,$year)) throw new DomainException('Invalid daily marker date.');
    }
    \Resurrection\Game\BuffState::read($baseaccount['bufflist'], $session['user']);
    \Resurrection\Game\CompanionState::collection($companions);
}

/** @param array<string,mixed> $sources */
function resurrection_newday_context(array $sources): string {
    global $baseaccount;
    $state = $baseaccount;
    // No authversion: it changes on every sign-in, and badnav.php replays a page kept before one after it (Phase 6 task 9).
    foreach (['password','laston','gentime','gentimecount','gensize','allowednavs','restorepage','lastip','uniqueid','authversion'] as $key) unset($state[$key]);
    foreach (['bufflist','companions','dragonpoints','prefs'] as $key) $state[$key] = \Resurrection\Security\ScalarState::read($state[$key]);
    return hash('sha256', json_encode(NewDayState::canonical([$state,$sources,gmdate('Y-m-d',gametime())]), JSON_THROW_ON_ERROR));
}

function resurrection_newday_eligible(): bool {
    global $baseaccount, $session;
    // The Infinite Days flag (#285): 1.1.2's newday.php reset the day on every visit, so staff with the flag began a fresh day
    // at each click of the New Day link. The once-per-game-day guard is for everyone else; the form and its token still apply.
    if ((((int)($session['user']['superuser'] ?? 0)) & SU_INFINITE_DAYS) !== 0) return true;
    $today = gmdate('Y-m-d',gametime());
    // Durable marker is primary; lasthit bootstraps older/newly created accounts.
    if ($baseaccount['lastnewday'] !== '') return $baseaccount['lastnewday'] !== $today;
    return is_new_day();
}

/**
 * Whether a master fight is stored, as the challenge stored it, with seenmaster set (Phase 6 task 26, R12). 1.1.2's new
 * day reset seenmaster whatever was stored; training accepts a stored master fight only while seenmaster is set (the
 * challenge sets both in one transaction), so a fight kept across the rollover became a 409 with no way out. While one
 * is stored the new day leaves seenmaster as it is: the kept fight is the day's challenge, played to its end, and a
 * victory resets it as before (multimaster). Any other value is not a master fight, and the day resets it as 1.1.2's did.
 */
function resurrection_newday_master_fight_kept(): bool {
    global $session;
    if ($session['user']['badguy'] === '' || (int)$session['user']['seenmaster'] !== 1) return false;
    try { $state = \Resurrection\Security\ScalarState::read($session['user']['badguy']); }
    catch (Throwable) { return false; }
    return is_array($state) && is_array($state['options'] ?? null) && ($state['options']['type'] ?? null) === 'train';
}

function resurrection_newday_continue(): void {
    global $session;
    $route = cmd_sanitize((string)$session['user']['restorepage']);
    if ($route === '' || preg_match('/^(?:newday|badnav|graveyard)\.php/', $route)) $route = 'village.php';
    addnav('Continue', $route);
}

function resurrection_newday_daily(): void {
    global $session, $baseaccount, $playermount, $companions;
    define('RESURRECTION_NEWDAY_PRESENTATION', true);
    tlschema('newday');
    try {
        resurrection_newday_validate();
        $sources = resurrection_newday_sources();
        $context = resurrection_newday_context($sources);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            resurrection_consume_action('normal-newday', $context);
            if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/x-www-form-urlencoded') throw new InvalidArgumentException('Invalid encoding.');
            \Resurrection\Game\DragonPointState::transport((string)file_get_contents('php://input'), $_POST);
            if (array_diff(array_keys($_POST), ['csrf_token','action_token','newday']) !== [] || ($_POST['newday'] ?? null) !== 'normal' ||
                array_diff(array_keys($_GET), ['continue','c']) !== []) throw new InvalidArgumentException('Invalid daily form.');
            resurrection_player_mutation(function () use ($context): void {
                global $session, $baseaccount, $playermount;
                $sources = resurrection_newday_sources(true);
                resurrection_newday_validate();
                if (!resurrection_newday_eligible() || resurrection_newday_context($sources) !== $context) throw new DomainException('Daily state changed.');
                $day = gmdate('Y-m-d', gametime());
                $turnsperday = NewDayState::integer(getsetting('turns',10));
                $mininterest = NewDayState::rate(getsetting('mininterest',1))/100 + 1;
                $maxinterest = NewDayState::rate(getsetting('maxinterest',10))/100 + 1;
                $dailypvpfights = NewDayState::integer(getsetting('pvpday',3));
                modulehook('newday-intercept', []);
                require __DIR__ . '/newday_daily_outcomes.php';
                restore_buff_fields();
                resurrection_newday_validate();
                $session['user']['lastnewday'] = $day;
                if (gmdate('Y-m-d', gametime()) !== $day) throw new DomainException('Game day changed during reset.');
            });
            page_header('It is a new day!');
            resurrection_newday_continue();
            page_footer();
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') resurrection_newday_refuse(405, 'Use a New Day form.');
        page_header('It is a new day!');
        if (resurrection_newday_eligible()) {
            $url = 'newday.php?continue=1'; addnav('', $url);
            output('A new day awaits you. Begin your day to restore your daily adventures.`n');
            rawoutput('<form method="POST" action="'.$url.'">'.resurrection_action_fields('normal-newday', $context).
                '<input type="hidden" name="newday" value="normal"><button class="button">Begin New Day</button></form>');
        } else {
            output('Your normal New Day is already complete for this game day.`n');
            resurrection_newday_continue();
        }
        page_footer();
    } catch (InvalidArgumentException $error) {
        resurrection_newday_refuse(400, 'Invalid New Day form. Nothing was changed.');
    } catch (DomainException $error) {
        resurrection_newday_refuse(409, 'New Day is unavailable. Nothing was changed.');
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error); resurrection_newday_refuse(500, 'New Day was not completed. Nothing was changed.');
    }
}
