<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Modules\CedriksPotions\TransmutationState;
use Resurrection\Security\Csrf;

require_once __DIR__ . '/../../modules/cedrikspotions/TransmutationState.php';

/** Runs after FreshInstallTest against its disposable schema. */
final class ModuleCertificationTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['modules','output','translator','sanitize','holiday_texts','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil'] as $library) require_once 'lib/' . $library . '.php';
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        $rows = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin']);
        $user = $rows[0];
        $user['prefs'] = [];
        $user['loggedin'] = true;
        $user['superuser'] = SU_MANAGE_MODULES;
        $GLOBALS['session'] = ['loggedin'=>true, 'user'=>$user, 'bufflist'=>[], 'allowednavs'=>[], 'debug'=>''];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack','blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0=>[],1=>[]];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = 'village.php';
        $GLOBALS['SCRIPT_NAME'] = 'village.php';
        $GLOBALS['resline'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['output'] = '';
        $GLOBALS['companions'] = [];
        $GLOBALS['blockednavs'] = ['blockpartial'=>[], 'unblockpartial'=>[], 'blockfull'=>[], 'unblockfull'=>[]];
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token'=>Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
    }

    public function testAudreyDeterministicBasketsAndDailyReset(): void
    {
        self::assertTrue(activate_module('crazyaudrey'));
        injectmodule('crazyaudrey');
        $played=get_module_pref('played','crazyaudrey');
        $paid=get_module_pref('paidvisit','crazyaudrey');
        try {
            // Fixed seeds exercise the unchanged historical random sequence, not probabilities.
            foreach ([[0,10,5,15,5],[28,10,5,12,5],[4,10,5,11,5],[1,10,5,9,5],[1,0,5,0,4],[1,0,0,0,0]] as [$seed,$turns,$charm,$expectedTurns,$expectedCharm]) {
                foreach (['forest','module-internal'] as $type) {
                    $GLOBALS['session']['user']['turns']=$turns;
                    $GLOBALS['session']['user']['charm']=$charm;
                    $GLOBALS['session']['user']['specialinc']=$type==='forest'?'module:crazyaudrey':'';
                    set_module_pref('played',0,'crazyaudrey');
                    set_module_pref('paidvisit',1,'crazyaudrey');
                    $_GET=['op'=>'play']; mt_srand($seed);
                    crazyaudrey_baskets($type);
                    self::assertSame($expectedTurns,$GLOBALS['session']['user']['turns']);
                    self::assertSame($expectedCharm,$GLOBALS['session']['user']['charm']);
                    self::assertSame('',$GLOBALS['session']['user']['specialinc']);
                    self::assertEquals($type==='forest'?0:1,get_module_pref('played','crazyaudrey'));
                    self::assertEquals($type==='forest'?1:0,get_module_pref('paidvisit','crazyaudrey'));
                }
            }
            set_module_pref('played',1,'crazyaudrey'); set_module_pref('paidvisit',1,'crazyaudrey');
            modulehook('newday',[],false,'crazyaudrey');
            self::assertEquals(0,get_module_pref('played','crazyaudrey'));
            self::assertEquals(0,get_module_pref('paidvisit','crazyaudrey'));
        } finally {
            mt_srand(); $_GET=[];
            set_module_pref('played',$played,'crazyaudrey'); set_module_pref('paidvisit',$paid,'crazyaudrey');
            deactivate_module('crazyaudrey');
        }
    }

    public function testGlowingStreamEveryShippedOutcome(): void
    {
        self::assertTrue(activate_module('glowingstream')); injectmodule('glowingstream');
        try {
            // Outcome, seed, resulting HP, turns, gems, alive. There are no module settings.
            foreach ([[1,4,0,10,5,false],[2,5,10,9,5,true],[3,15,100,11,5,true],[4,8,50,10,6,true],
                      [5,0,50,11,5,true],[6,1,50,11,5,true],[7,3,50,11,5,true],
                      [8,10,100,10,5,true],[9,2,100,10,5,true],[10,17,100,10,5,true]] as [$outcome,$seed,$hp,$turns,$gems,$alive]) {
                $GLOBALS['session']['user']=array_replace($GLOBALS['session']['user'],[
                    'hitpoints'=>50,'maxhitpoints'=>100,'turns'=>10,'gems'=>5,'gold'=>100,'experience'=>100,'alive'=>true,'specialinc'=>'module:glowingstream']);
                $_GET=['op'=>'drink']; mt_srand($seed); glowingstream_runevent('forest','forest.php?');
                self::assertEquals($hp,$GLOBALS['session']['user']['hitpoints'],'outcome '.$outcome);
                self::assertSame($turns,$GLOBALS['session']['user']['turns']);
                self::assertSame($gems,$GLOBALS['session']['user']['gems']);
                self::assertSame($alive,$GLOBALS['session']['user']['alive']);
                self::assertSame(100,$GLOBALS['session']['user']['gold']);
                self::assertSame(100,$GLOBALS['session']['user']['experience']);
                self::assertSame('',$GLOBALS['session']['user']['specialinc']);
            }
            foreach ([5,15,10] as $seed) {
                $GLOBALS['session']['user']['hitpoints']=1;
                $GLOBALS['session']['user']['maxhitpoints']=1;
                $GLOBALS['session']['user']['turns']=0;
                mt_srand($seed); glowingstream_runevent('forest','forest.php?');
                self::assertGreaterThanOrEqual(1,$GLOBALS['session']['user']['hitpoints']);
                self::assertGreaterThanOrEqual(0,$GLOBALS['session']['user']['turns']);
            }
            $before=$GLOBALS['session']['user']; $_GET=['op'=>'nodrink'];
            glowingstream_runevent('forest','forest.php?');
            self::assertSame($before,$GLOBALS['session']['user']);
        } finally { mt_srand(); $_GET=[]; deactivate_module('glowingstream'); }
    }

    public function testFairyConfiguredOutcomesCarryAndInvalidState(): void
    {
        self::assertTrue(activate_module('fairy')); self::assertTrue(activate_module('specialtydarkarts'));
        $settings=[]; foreach (['carrydk','hptoaward','fftoaward'] as $key) $settings[$key]=get_module_setting($key,'fairy');
        $extra=get_module_pref('extrahps','fairy');
        $skill=get_module_pref('skill','specialtydarkarts'); $uses=get_module_pref('uses','specialtydarkarts');
        try {
            foreach ([0,1] as $carry) foreach ([1,5] as $amount) {
                set_module_setting('carrydk',$carry,'fairy'); set_module_setting('hptoaward',$amount,'fairy'); set_module_setting('fftoaward',$amount,'fairy');
                foreach ([1=>1,2=>5,3=>2,4=>4,5=>0,6=>3,7=>14] as $outcome=>$seed) {
                    injectmodule('fairy');
                    $GLOBALS['session']['user']=array_replace($GLOBALS['session']['user'],['hitpoints'=>50,'maxhitpoints'=>100,'turns'=>10,'gems'=>5,'specialty'=>'DA','specialinc'=>'module:fairy']);
                    set_module_pref('extrahps',0,'fairy'); set_module_pref('skill',2,'specialtydarkarts'); set_module_pref('uses',0,'specialtydarkarts');
                    $_GET=['op'=>'give']; mt_srand($seed); fairy_runevent('forest');
                    self::assertEquals(in_array($outcome,[2,3],true)?6:4,$GLOBALS['session']['user']['gems']);
                    self::assertEquals($outcome===1?10+$amount:10,$GLOBALS['session']['user']['turns']);
                    $hp=in_array($outcome,[4,5],true)?$amount:0;
                    self::assertEquals(100+$hp,$GLOBALS['session']['user']['maxhitpoints']);
                    self::assertEquals(50+$hp,$GLOBALS['session']['user']['hitpoints']);
                    self::assertSame($hp,fairy_extra_hp());
                    self::assertEquals($outcome>=6?3:2,get_module_pref('skill','specialtydarkarts'));
                    self::assertEquals($outcome>=6?1:0,get_module_pref('uses','specialtydarkarts'));
                    self::assertSame('',$GLOBALS['session']['user']['specialinc']);
                    $result=modulehook('hprecalc',['total'=>100+$hp,'extra'=>$hp],false,'fairy');
                    self::assertSame(100,$result['total']); self::assertSame($carry?$hp:0,$result['extra']);
                    self::assertSame($carry?$hp:0,fairy_extra_hp());
                }
            }
            injectmodule('fairy');
            foreach (['give','dont'] as $op) {
                $GLOBALS['session']['user']['gems']=0; $GLOBALS['session']['user']['turns']=10;
                $_GET=['op'=>$op]; fairy_runevent('forest');
                self::assertSame(0,$GLOBALS['session']['user']['gems']);
                self::assertSame($op==='give'?9:10,$GLOBALS['session']['user']['turns']);
                self::assertSame('',$GLOBALS['session']['user']['specialinc']);
            }
            foreach (['-1','nonsense','4294967296'] as $invalid) {
                set_module_pref('extrahps',$invalid,'fairy');
                try { fairy_validate_state(); self::fail('Invalid Fairy preference accepted.'); }
                catch (\DomainException $error) { self::assertSame('Invalid fairy HP state.',$error->getMessage()); }
            }
            set_module_pref('extrahps',0,'fairy');
            foreach (['hptoaward'=>['0','6','no'],'fftoaward'=>['-1','6'],'carrydk'=>['2']] as $key=>$badValues) {
                $valid=get_module_setting($key,'fairy');
                foreach ($badValues as $invalid) {
                    set_module_setting($key,$invalid,'fairy');
                    try { fairy_validate_state(); self::fail('Invalid Fairy setting accepted.'); }
                    catch (\DomainException $error) { self::assertSame('Invalid fairy settings.',$error->getMessage()); }
                }
                set_module_setting($key,$valid,'fairy');
            }
        } finally {
            mt_srand(); $_GET=[];
            foreach ($settings as $key=>$value) set_module_setting($key,$value,'fairy');
            set_module_pref('extrahps',$extra,'fairy'); set_module_pref('skill',$skill,'specialtydarkarts'); set_module_pref('uses',$uses,'specialtydarkarts');
            deactivate_module('fairy'); deactivate_module('specialtydarkarts');
        }
    }

    public function testCedrikVitalityCarryAndMalformedPreference(): void
    {
        self::assertTrue(activate_module('cedrikspotions'));
        $old=get_module_setting('carrydk','cedrikspotions');
        $pref=get_module_pref('extrahps','cedrikspotions');
        try {
            foreach ([1,0] as $carry) {
                set_module_setting('carrydk',$carry,'cedrikspotions');
                set_module_pref('extrahps',15,'cedrikspotions');
                $result=modulehook('hprecalc',['total'=>165,'extra'=>15],false,'cedrikspotions');
                self::assertSame(150,$result['total']); self::assertSame($carry?15:0,$result['extra']);
                self::assertSame($carry?15:0,cedrikspotions_extra_hp());
            }
            foreach (['-1','1e2','4294967296','garbage'] as $invalid) {
                set_module_pref('extrahps',$invalid,'cedrikspotions');
                try { cedrikspotions_extra_hp(); self::fail('Accepted invalid vitality state.'); }
                catch (\DomainException $error) { self::assertSame('Invalid vitality state.',$error->getMessage()); }
            }
        } finally { set_module_setting('carrydk',$old,'cedrikspotions'); set_module_pref('extrahps',$pref,'cedrikspotions'); deactivate_module('cedrikspotions'); }
    }

    public function testTransmutationActualCombatRoundsAndExpiration(): void
    {
        require_once 'lib/battle-buffs.php';
        $GLOBALS['badguy']=['istarget'=>true,'dead'=>false,'creaturename'=>'Fixture','creatureweapon'=>'Padded stick'];
        $GLOBALS['count']=0;
        // With the potion module on, the game asks it for the exact shape of the buff it wrote (exact_buffs).
        self::assertTrue(activate_module('cedrikspotions'));
        try {
            $buff=TransmutationState::create(2,.5,.75,1);
            apply_buff('transmute',$buff);
            for ($round=2;$round>0;$round--) {
                self::assertSame(.5,activate_buffs('offense')['atkmod']);
                self::assertSame(.75,activate_buffs('defense')['defmod']);
                // Calculating both sides of one combat round consumes just one round.
                expire_buffs();
                if ($round>1) {
                    self::assertSame(1,$GLOBALS['session']['bufflist']['transmute']['rounds']);
                    $GLOBALS['session']['bufflist']['transmute']=TransmutationState::read($GLOBALS['session']['bufflist']['transmute']);
                } else self::assertArrayNotHasKey('transmute',$GLOBALS['session']['bufflist']);
            }
            self::assertSame(1,activate_buffs('offense')['atkmod']);
            self::assertSame(1,activate_buffs('defense')['defmod']);
        } finally { deactivate_module('cedrikspotions'); }
    }

    public function testCombatContextSurvivesTransmutationHydrationAndBindsChanges(): void
    {
        require_once 'lib/specialty_combat.php';
        self::assertTrue(activate_module('cedrikspotions'));
        try {
            apply_buff('transmute',TransmutationState::create(20,.5,.75,1));
            // Combat appends this after fields_calculated; lib/common.php restores it first.
            $GLOBALS['session']['bufflist']['transmute']['used']=0;
            $specialty=['module'=>'','skill'=>0,'uses'=>0];
            $before=resurrection_combat_context($specialty);
            restore_buff_fields();
            $stored=serialize($GLOBALS['session']['bufflist']);
            $GLOBALS['session']['bufflist']=\Resurrection\Security\ScalarState::read($stored);
            $GLOBALS['session']['bufflist']['transmute']=TransmutationState::read($GLOBALS['session']['bufflist']['transmute']);
            calculate_buff_fields();
            self::assertSame($before,resurrection_combat_context($specialty));
            foreach (['rounds'=>19,'atkmod'=>.75,'defmod'=>.5,'survivenewday'=>0] as $field=>$value) {
                $GLOBALS['session']['bufflist']=\Resurrection\Security\ScalarState::read($stored);
                $GLOBALS['session']['bufflist']['transmute'][$field]=$value;
                calculate_buff_fields();
                self::assertNotSame($before,resurrection_combat_context($specialty));
            }
        } finally { deactivate_module('cedrikspotions'); }
    }

    public function testGoldmineDeathWithoutMountHasDefinedOutcome(): void
    {
        self::assertTrue(activate_module('goldmine'));
        $goldLoss=get_module_setting('percentgoldloss','goldmine');
        $gemLoss=get_module_setting('percentgemloss','goldmine');
        // Human is the game's own race (maintenance task 174, issue #281): its chance of dying in the mine is a game setting.
        $chance=getsetting('humanminedeathchance',90);
        try {
            set_module_setting('percentgoldloss',50,'goldmine');
            set_module_setting('percentgemloss',25,'goldmine');
            savesetting('humanminedeathchance','90');
            $GLOBALS['session']['user']=array_replace($GLOBALS['session']['user'],[
                'hashorse'=>0,'race'=>'Human','alive'=>true,'hitpoints'=>100,'experience'=>100,
                'gold'=>1000,'gems'=>20,'turns'=>10,'specialinc'=>'module:goldmine']);
            injectmodule('goldmine');
            $_GET=['op'=>'mine'];
            // Seed zero gives 45 (entry), 20 (collapse), 34 (human death), with no mount.
            // No production random hook or probability changes are introduced.
            mt_srand(0);
            goldmine_runevent('forest');
            self::assertFalse($GLOBALS['session']['user']['alive']);
            self::assertSame(0,$GLOBALS['session']['user']['hitpoints']);
            self::assertSame(0,$GLOBALS['session']['user']['hashorse']);
            self::assertEquals(500,$GLOBALS['session']['user']['gold']);
            self::assertEquals(15,$GLOBALS['session']['user']['gems']);
            self::assertEquals(110,$GLOBALS['session']['user']['experience']);
            self::assertSame('',$GLOBALS['session']['user']['specialinc']);
            self::assertStringContainsString('crushed under a ton of rock',$GLOBALS['output']);
        } finally {
            mt_srand(); $_GET=[];
            set_module_setting('percentgoldloss',$goldLoss,'goldmine');
            set_module_setting('percentgemloss',$gemLoss,'goldmine');
            savesetting('humanminedeathchance',(string)$chance);
            deactivate_module('goldmine');
        }
    }

    public function testEveryBundledLifecycleAndMetadataRoundTrip(): void
    {
        $expected = resurrection_bundled_modules();
        $files = array_map(static fn($path) => basename($path, '.php'), glob('modules/*.php'));
        sort($files);
        self::assertSame($expected, $files);
        foreach ($expected as $module) {
            self::assertFalse((bool)is_module_active($module), $module);
            self::assertFalse(injectmodule($module), $module);
            $beforeHooks = db_query('SELECT location,`function`,whenactive,priority FROM module_hooks WHERE modulename=? ORDER BY location,`function`', true, [$module]);
            $beforeEvents = db_query('SELECT event_type,event_chance FROM module_event_hooks WHERE modulename=? ORDER BY event_type', true, [$module]);
            self::assertNotEmpty(array_merge($beforeHooks, $beforeEvents), $module);
            self::assertTrue(activate_module($module), $module);
            self::assertTrue((bool)is_module_active($module), $module);
            self::assertTrue(injectmodule($module), $module);
            $info = get_module_info($module);
            self::assertTrue(module_check_requirements($info['requires'] ?? []), $module);
            foreach ($beforeHooks as $hook) self::assertTrue(is_callable($hook['function']), $module . ':' . $hook['location']);
            // Exercise declared defaults, raw storage, and cache reload for each settings/prefs namespace.
            foreach (['settings','prefs'] as $kind) {
                foreach ($info[$kind] ?? [] as $name=>$descriptor) {
                    if (!is_string($name)) continue;
                    $descriptor = is_array($descriptor) ? $descriptor[0] : $descriptor;
                    $parts = explode('|', $descriptor, 2);
                    $getter = $kind === 'settings' ? 'get_module_setting' : 'get_module_pref';
                    $setter = $kind === 'settings' ? 'set_module_setting' : 'set_module_pref';
                    $default = $getter($name, $module);
                    self::assertEquals($parts[1] ?? null, $default, $module . ':' . $name);
                    $raw = "O'Reilly \\ dragon 🐉";
                    $setter($name, $raw, $module);
                    unset($GLOBALS['module_settings'][$module], $GLOBALS['module_prefs'][(int)$GLOBALS['session']['user']['acctid']][$module]);
                    self::assertSame($raw, $getter($name, $module));
                    $setter($name, $default ?? '', $module);
                }
            }
            set_module_setting('certification-preserved', 'configured', $module);
            // Populate real preload state before transitions. Reinstall must be idempotent for registrations.
            mass_module_prepare(array_column($beforeHooks, 'location'));
            self::assertTrue(deactivate_module($module), $module);
            self::assertFalse(injectmodule($module), $module);
            self::assertSame([], $GLOBALS['modulehook_queries']);
            self::assertTrue(activate_module($module), $module);
            self::assertTrue(injectmodule($module), $module);
            self::assertTrue(install_module($module), $module);
            self::assertFalse(injectmodule($module), $module);
            self::assertSame('configured', get_module_setting('certification-preserved', $module));
            self::assertSame($beforeHooks, db_query('SELECT location,`function`,whenactive,priority FROM module_hooks WHERE modulename=? ORDER BY location,`function`', true, [$module]));
            self::assertSame($beforeEvents, db_query('SELECT event_type,event_chance FROM module_event_hooks WHERE modulename=? ORDER BY event_type', true, [$module]));
            self::assertTrue(activate_module($module), $module);
        }
        self::assertSame('22', db_query('SELECT COUNT(*) AS n FROM modules WHERE active=1')[0]['n']);
        self::assertSame('3', db_query('SELECT COUNT(*) AS n FROM drinks')[0]['n']);
        self::assertSame('1', db_query('SELECT COUNT(*) AS n FROM bounty')[0]['n']);
        self::assertSame([], db_query('SELECT modulename,location,`function`,COUNT(*) AS n FROM module_hooks GROUP BY modulename,location,`function` HAVING COUNT(*)>1'));
        foreach ($expected as $module) self::assertTrue(deactivate_module($module));
    }

    public function testCombinedRaceNamesAndSpecialtyState(): void
    {
        foreach (resurrection_bundled_modules() as $module) self::assertTrue(activate_module($module));
        try {
            // The game's own race (Human) answers after the modules, so it comes last (maintenance task 174, issue #281).
            self::assertSame(['Dwarf'=>'Dwarf','Elf'=>'Elf','Troll'=>'Troll','Human'=>'Human'], modulehook('racenames', []));
            // Mystical Powers is the game's own since maintenance task 171, so it is no module's answer here: the two modules
            // are, and the game answers the names and the colours for the three, in the order of their codes.
            self::assertSame(['DA'=>'specialtydarkarts','TS'=>'specialtythiefskills'], modulehook('specialtymodules', []));
            self::assertSame(['DA', 'MP', 'TS'], array_keys(modulehook('specialtynames', [])));
            self::assertSame(['', 'DA', 'MP', 'TS'], array_keys(modulehook('specialtycolor', [''=>'`7'])));
            $GLOBALS['session']['user']['specialty'] = '';
            modulehook('choose-specialty', []);
            self::assertStringContainsString('name="setspecialty" value="DA"', $GLOBALS['output']);
            self::assertStringContainsString('name="setspecialty" value="TS"', $GLOBALS['output']);
            self::assertStringNotContainsString('name="setspecialty" value="MP"', $GLOBALS['output']);
            foreach (['DA'=>'specialtydarkarts','TS'=>'specialtythiefskills'] as $spec=>$module) {
                $GLOBALS['session']['user']['specialty'] = $spec;
                set_module_pref('skill', 2, $module);
                set_module_pref('uses', 0, $module);
                modulehook('incrementspecialty', ['color'=>'`2']);
                self::assertSame(3, get_module_pref('skill', $module));
                self::assertSame(1, get_module_pref('uses', $module));
                modulehook('newday', ['turnstoday'=>''], false, $module);
                self::assertSame(2, get_module_pref('uses', $module));
                modulehook('fightnav-specialties', ['script'=>'forest.php?'], false, $module);
                self::assertNotEmpty($GLOBALS['navbysection']);
                foreach (['-1','0','4','999999999999999999999', '1 OR 1=1', ['1']] as $invalid) {
                    $_GET = ['skill'=>$spec, 'l'=>$invalid];
                    modulehook('apply-specialties', [], false, $module);
                    self::assertSame(2, get_module_pref('uses', $module));
                }
                foreach (['1','2','3','5'] as $level) {
                    set_module_pref('uses', 10, $module);
                    $_GET = ['skill'=>$spec, 'l'=>$level];
                    modulehook('apply-specialties', [], false, $module);
                    self::assertSame(10 - (int)$level, get_module_pref('uses', $module));
                    if ($spec === 'DA' && $level === '1') {
                        self::assertGreaterThan(0, $GLOBALS['companions']['skeleton_warrior']['hitpoints']);
                    } else {
                        self::assertArrayHasKey(strtolower($spec) . $level, $GLOBALS['session']['bufflist']);
                    }
                }
                $_GET = [];
                modulehook('dragonkill', [], false, $module);
                self::assertSame(0, get_module_pref('skill', $module));
                self::assertSame(0, get_module_pref('uses', $module));
            }
            // The game's own specialty does the same from the account's columns (lib/specialty_mystic.php).
            $user = &$GLOBALS['session']['user'];
            $user['specialty'] = 'MP';
            $user['mysticskill'] = 2;
            $user['mysticuses'] = 0;
            modulehook('incrementspecialty', ['color'=>'`2']);
            self::assertSame([3, 1], [$user['mysticskill'], $user['mysticuses']]);
            resurrection_mystic_hook('newday', []);
            self::assertSame(2, $user['mysticuses']);
            $GLOBALS['navbysection'] = [];
            resurrection_mystic_hook('fightnav-specialties', ['script'=>'forest.php?']);
            self::assertNotEmpty($GLOBALS['navbysection']);
            foreach (['-1','0','4','999999999999999999999', '1 OR 1=1', ['1']] as $invalid) {
                $_GET = ['skill'=>'MP', 'l'=>$invalid];
                resurrection_mystic_hook('apply-specialties', []);
                self::assertSame(2, $user['mysticuses']);
            }
            foreach (['1','2','3','5'] as $level) {
                $user['mysticuses'] = 10;
                $_GET = ['skill'=>'MP', 'l'=>$level];
                resurrection_mystic_hook('apply-specialties', []);
                self::assertSame(10 - (int)$level, $user['mysticuses']);
                self::assertArrayHasKey('mp' . $level, $GLOBALS['session']['bufflist']);
            }
            $_GET = [];
            unset($user);
        } finally {
            foreach (resurrection_bundled_modules() as $module) deactivate_module($module);
        }
    }
    public function testRaceStatisticsLocationsAndBundledEvents(): void
    {
        foreach (resurrection_bundled_modules() as $module) self::assertTrue(activate_module($module));
        try {
            $GLOBALS['session']['user']['level'] = 10;
            $GLOBALS['session']['user']['attack'] = 10;
            $GLOBALS['session']['user']['defense'] = 10;
            foreach (['Elf'=>'raceelf', 'Troll'=>'racetroll'] as $race=>$module) {
                $GLOBALS['session']['user']['race'] = $race;
                $GLOBALS['session']['bufflist'] = [];
                modulehook('newday', ['turnstoday'=>''], false, $module);
                $field = $race === 'Elf' ? 'defmod' : 'atkmod';
                self::assertSame(1.3, $GLOBALS['session']['bufflist']['racialbenefit'][$field]);
                self::assertSame(1, $GLOBALS['session']['bufflist']['racialbenefit']['allowinpvp']);
                self::assertSame(1, $GLOBALS['session']['bufflist']['racialbenefit']['allowintrain']);
                $pvpField = $race === 'Elf' ? 'creaturedefense' : 'creatureattack';
                self::assertSame(13.0, modulehook('pvpadjust', ['race'=>$race, 'creaturelevel'=>10, $pvpField=>10], false, $module)[$pvpField]);
                $stat = $race === 'Elf' ? 'defense' : 'attack';
                self::assertSame(13.0, modulehook('adjuststats', ['race'=>$race, 'level'=>10, $stat=>10], false, $module)[$stat]);
            }
            $GLOBALS['session']['user']['race'] = 'Human';
            $GLOBALS['session']['user']['turns'] = 10;
            // The game's own race answers the new day from inside modulehook() itself, after the modules.
            modulehook('newday', ['turnstoday'=>'']);
            self::assertSame(12, $GLOBALS['session']['user']['turns']);
            $GLOBALS['session']['user']['race'] = 'Dwarf';
            self::assertSame(120.0, modulehook('creatureencounter', ['creaturegold'=>100], false, 'racedwarf')['creaturegold']);
            $GLOBALS['session']['user']['race'] = 'Human';
            $GLOBALS['output'] = '';
            resurrection_human_choose();
            self::assertStringContainsString('name="setrace" value="Human"', $GLOBALS['output']);
            self::assertStringContainsString('</form><br>', $GLOBALS['output']);
            foreach (['Dwarf'=>'racedwarf','Elf'=>'raceelf','Troll'=>'racetroll'] as $race=>$module) {
                $GLOBALS['session']['user']['race'] = $race;
                $GLOBALS['output'] = '';
                modulehook('chooserace', [], false, $module);
                self::assertStringContainsString('name="setrace" value="' . $race . '"', $GLOBALS['output']);
                self::assertStringContainsString('method="POST"', $GLOBALS['output']);
                // Maintenance task 76 (issue #104): the button right under the description, the space after it.
                self::assertDoesNotMatchRegularExpression('/<br>\s*<form/', $GLOBALS['output'], $race);
                self::assertStringContainsString('</form><br>', $GLOBALS['output'], $race);
                modulehook('setrace', [], false, $module);
                $old = get_module_setting('villagename', $module);
                $new = "O'Reilly \\ village 🐉";
                db_query('UPDATE accounts SET location=? WHERE acctid=?', true, [$old, $GLOBALS['session']['user']['acctid']]);
                modulehook('changesetting', ['setting'=>'villagename','module'=>$module,'old'=>$old,'new'=>$new], false, $module);
                self::assertSame($new, db_query('SELECT location FROM accounts WHERE acctid=?', true, [$GLOBALS['session']['user']['acctid']])[0]['location']);
                modulehook('changesetting', ['setting'=>'villagename','module'=>$module,'old'=>$new,'new'=>$old], false, $module);
                // Every bundled module is on here, the villages module too. The villages module registers each race module's village
                // (task 141; since task 174 from the race's description, and the game's own race's village too), and makes it a place.
                $registration = modulehook('villages-register', [], false, 'villages');
                self::assertEqualsCanonicalizing(['racedwarf', 'raceelf', 'racetroll', 'villages'], array_keys($registration));
                self::assertSame(['Romar', 'village-Human'], [$registration['villages']['name'], $registration['villages']['section']]);
                self::assertSame([$old, 'village-' . $race], [$registration[$module]['name'], $registration[$module]['section']]);
                self::assertSame([], modulehook('villages-register', [], false, $module), 'a race module does not register its own village any more');
                self::assertSame([], modulehook('validlocation', [], false, $module));
                self::assertSame([], modulehook('validforestloc', [], false, $module));
                unset($GLOBALS['villages_registered']);
                self::assertSame('village-' . $race, modulehook('validlocation', [], false, 'villages')[$old]);
                self::assertSame('village-' . $race, modulehook('validforestloc', [], false, 'villages')[$old]);
            }
            foreach (['specialtydarkarts'=>'DA','specialtythiefskills'=>'TS'] as $module=>$spec) {
                $GLOBALS['output'] = '';
                modulehook('choose-specialty', [], false, $module);
                self::assertStringContainsString('name="setspecialty" value="' . $spec . '"', $GLOBALS['output']);
                self::assertDoesNotMatchRegularExpression('/<br>\s*<form/', $GLOBALS['output'], $module);
                self::assertStringContainsString('</form><br>', $GLOBALS['output'], $module);
            }
            $GLOBALS['output'] = "Text`n`n";
            output_notl("Deep in the hills.`n`n");
            resurrection_output_trim_breaks();
            self::assertStringEndsWith('Deep in the hills.', $GLOBALS['output']);
            $GLOBALS['playermount'] = ['mountid'=>1];
            $GLOBALS['session']['user']['hashorse']=1;
            set_module_objpref('mounts', 1, 'findtavern', 0, 'darkhorse');
            $events = module_collect_events('forest');
            self::assertCount(8, $events);
            self::assertSame(100, array_column($events, 'rawchance', 'modulename')['darkhorse']);
            set_module_objpref('mounts', 1, 'findtavern', 1, 'darkhorse');
            self::assertSame(0, array_column(module_collect_events('forest'), 'rawchance', 'modulename')['darkhorse']);
            self::assertCount(4, module_collect_events('travel'));
            self::assertSame(0, resurrection_event_chance('darkhorse', 'require_once("modules/darkhorse.php"); return (darkhorse_tavernmount() ? 0 : 100);'));
            set_module_objpref('mounts', 1, 'findtavern', 0, 'darkhorse');
            modulehook('darkhorsegame', ['return'=>'runmodule.php?module=darkhorse']);
            self::assertNotEmpty($GLOBALS['navbysection']);
            $scripts = db_query("SELECT DISTINCT creatureaiscript FROM creatures WHERE creatureaiscript IS NOT NULL AND creatureaiscript<>''");
            self::assertCount(1, $scripts);
            self::assertTrue(\Resurrection\Game\CreatureAi::supported($scripts[0]['creatureaiscript']));
        } finally {
            db_query('UPDATE accounts SET location=? WHERE acctid=?', true, [LOCATION_FIELDS, $GLOBALS['session']['user']['acctid']]);
            foreach (resurrection_bundled_modules() as $module) deactivate_module($module);
            unset($GLOBALS['villages_registered']);
        }
    }

    public function testCombinedInnDayAndForestParticipation(): void
    {
        foreach (resurrection_bundled_modules() as $module) self::assertTrue(activate_module($module));
        try {
            $GLOBALS['session']['user']['race'] = 'Human';
            $GLOBALS['session']['user']['specialty'] = 'DA';
            $GLOBALS['session']['user']['turns'] = 10;
            $GLOBALS['session']['user']['gold'] = 1000;
            $GLOBALS['session']['user']['gems'] = 10;
            $GLOBALS['session']['user']['hashorse'] = 0;
            foreach (['dag'=>['bounties'], 'drinks'=>['harddrinks','drunkeness'], 'outhouse'=>['usedouthouse'], 'crazyaudrey'=>['played'], 'game_fivesix'=>['playstoday']] as $module=>$preferences) {
                foreach ($preferences as $preference) set_module_pref($preference, 1, $module);
            }
            modulehook('newday', ['turnstoday'=>'', 'resurrection'=>false]);
            foreach (['dag'=>['bounties'], 'drinks'=>['harddrinks','drunkeness'], 'outhouse'=>['usedouthouse'], 'crazyaudrey'=>['played'], 'game_fivesix'=>['playstoday']] as $module=>$preferences) {
                foreach ($preferences as $preference) self::assertSame(0, get_module_pref($preference, $module));
            }
            modulehook('inn', []);
            modulehook('inn-desc', []);
            modulehook('forest', []);
            self::assertStringContainsString('Dag Durnick', $GLOBALS['output']);
            $navs = json_encode($GLOBALS['navbysection']);
            foreach (['dag','outhouse'] as $module) self::assertStringContainsString('module=' . $module, $navs);
            $_GET = ['op'=>'bartender', 'act'=>''];
            modulehook('header-inn', []);
            self::assertStringContainsString('module=cedrikspotions', json_encode($GLOBALS['navbysection']));
            set_module_pref('extrahps', 3, 'cedrikspotions');
            set_module_pref('extrahps', 2, 'fairy');
            self::assertSame(95, modulehook('hprecalc', ['total'=>100,'extra'=>5])['total']);
            set_module_pref('drunkeness', 80, 'drinks');
            modulehook('header-graveyard', []);
            self::assertSame(0, get_module_pref('drunkeness', 'drinks'));
            set_module_pref('harddrinks', get_module_setting('hardlimit','drinks'), 'drinks');
            modulehook('ale', []); // Exhausted hard-drink quota text/list path.
            $GLOBALS['badguy'] = ['acctid'=>999999, 'creaturename'=>'Synthetic opponent'];
            $args = ['pvpmessageadd'=>'','badguy'=>$GLOBALS['badguy']];
            self::assertSame($args, modulehook('pvpwin', $args, false, 'dag'));
            $_GET = [];
            injectmodule('findgem');
            findgem_runevent('forest', 'forest.php?');
            self::assertSame(11, $GLOBALS['session']['user']['gems']);
            injectmodule('findgold');
            $gold = $GLOBALS['session']['user']['gold'];
            findgold_runevent('forest', 'forest.php?');
            self::assertGreaterThan($gold, $GLOBALS['session']['user']['gold']);
            foreach (['crazyaudrey','fairy','foilwench','glowingstream','goldmine','darkhorse'] as $module) {
                injectmodule($module);
                $GLOBALS['output'] = '';
                $_GET = [];
                ($module . '_runevent')('forest', 'forest.php?');
                self::assertNotEmpty($GLOBALS['output'], $module);
            }
            injectmodule('foilwench');
            $_GET = ['op'=>'give'];
            $before = get_module_pref('skill', 'specialtydarkarts');
            foilwench_runevent('forest');
            self::assertSame($before + 1, get_module_pref('skill', 'specialtydarkarts'));
            self::assertSame(10, $GLOBALS['session']['user']['gems']);
            injectmodule('goldmine');
            $_GET = ['op'=>'no'];
            goldmine_runevent('forest');
            self::assertSame('', $GLOBALS['session']['user']['specialinc']);
        } finally {
            $_GET = [];
            foreach (resurrection_bundled_modules() as $module) deactivate_module($module);
        }
    }

    /**
     * Maintenance task 22 (docs/MAINT22-20261204.md; task 21's "found, not changed" item 4): a buff text holding a word in
     * angle brackets, such as a name with <b>, no longer stops the page. calculate_buff_fields(), which page_header()
     * runs on every page, keeps such a text as written, works out the buff's other fields as before and writes one debug
     * log line naming the buff, once; the page's end puts the expressions back and the next page works them out again
     * without a second line. A number field the game cannot read never gets that far: the buff schema refuses it first.
     * At 8750686 the name's <b> threw "Unsupported game expression." and every page stopped.
     */
    public function testABuffTextHoldingAWordInAngleBracketsKeepsItsTextAndTheBuffWorks(): void
    {
        $acctid = (int)$GLOBALS['session']['user']['acctid'];
        $lines = static fn (): array => array_column(db_query("SELECT message FROM debuglog WHERE actor=? AND message LIKE 'Buff mt22%' ORDER BY id", true, [$acctid]), 'message');
        db_query("DELETE FROM debuglog WHERE actor=? AND message LIKE 'Buff mt22%'", true, [$acctid]);
        $GLOBALS['session']['user']['defense'] = 10;
        $GLOBALS['session']['user']['level'] = 5;
        $expression = '(<defense>?(1+((1+floor(<level>/5))/<defense>)):0)';
        $GLOBALS['session']['bufflist'] = ['mt22' => ['name' => '`!Holy Shield <b>bold</b>', 'rounds' => 3, 'defmod' => $expression,
            'roundmsg' => 'The shield <glows>.', 'wearoff' => 'The shield fades.', 'schema' => 'module-test']];
        try {
            calculate_buff_fields();
            $buff = $GLOBALS['session']['bufflist']['mt22'];
            self::assertSame('`!Holy Shield <b>bold</b>', $buff['name']);
            self::assertSame('The shield <glows>.', $buff['roundmsg']);
            self::assertSame('The shield fades.', $buff['wearoff']);
            self::assertEqualsWithDelta(1.2, $buff['defmod'], 1e-9);
            self::assertTrue($buff['fields_calculated']);
            self::assertSame(['Buff mt22 (Holy Shield <b>bold</b>): a text holding a word in angle brackets, kept as written: name, roundmsg.'], $lines());
            restore_buff_fields();
            self::assertSame($expression, $GLOBALS['session']['bufflist']['mt22']['defmod']);
            self::assertArrayNotHasKey('fields_calculated', $GLOBALS['session']['bufflist']['mt22']);
            calculate_buff_fields();
            self::assertEqualsWithDelta(1.2, $GLOBALS['session']['bufflist']['mt22']['defmod'], 1e-9);
            self::assertCount(1, $lines());
            // A number field holding an expression the game cannot read is refused by the schema, before any field.
            restore_buff_fields();
            $GLOBALS['session']['bufflist'] = ['mt22n' => ['name' => 'Odd', 'rounds' => 1, 'atkmod' => '<b>']];
            try {
                calculate_buff_fields();
                self::fail('A number the game cannot read was accepted.');
            } catch (\DomainException $error) {
                self::assertSame('Unsupported game expression.', $error->getMessage());
            }
        } finally {
            restore_buff_fields();
            $GLOBALS['session']['bufflist'] = [];
            db_query("DELETE FROM debuglog WHERE actor=? AND message LIKE 'Buff mt22%'", true, [$acctid]);
        }
    }

    /**
     * Maintenance task 107 (issue #71): the four bundled modules with a `travel` event, which only the villages module's road draws. The
     * chances they register (findgem and findgold 20, glowingstream 100, darkhorse 100 for a player whose mount cannot find the
     * tavern and 0 for one whose mount can) and the shares the draw gives them, which are the chances over their sum.
     */
    public function testTheTravelEventsOfTheBundledModulesHaveTheirChancesAndShares(): void
    {
        $modules = ['darkhorse', 'findgem', 'findgold', 'glowingstream'];
        foreach ($modules as $module) self::assertTrue(activate_module($module));
        try {
            self::assertSame(['darkhorse' => 'bundled:darkhorse-without-tavern-mount', 'findgem' => 'return 20;', 'findgold' => 'return 20;', 'glowingstream' => 'return 100;'],
                array_column(db_query("SELECT modulename,event_chance FROM module_event_hooks WHERE event_type='travel' AND modulename IN ('darkhorse','findgem','findgold','glowingstream') ORDER BY modulename"), 'event_chance', 'modulename'));
            $GLOBALS['playermount'] = ['mountid' => 1];
            $GLOBALS['session']['user']['hashorse'] = 1;
            foreach ([0, 1] as $finds) {
                set_module_objpref('mounts', 1, 'findtavern', $finds, 'darkhorse');
                $events = module_collect_events('travel');
                $raw = array_column($events, 'rawchance', 'modulename');
                $norm = array_column($events, 'normchance', 'modulename');
                ksort($raw);
                ksort($norm);
                $order = ['darkhorse', 'findgem', 'findgold', 'glowingstream'];
                $want = $finds === 0 ? [100, 20, 20, 100] : [0, 20, 20, 100];
                self::assertSame($order, array_keys($raw));
                self::assertEquals($want, array_values($raw), 'raw chances, mount finds the tavern: ' . $finds);
                $sum = array_sum($want);
                foreach ($order as $index => $module) self::assertEqualsWithDelta($want[$index] / $sum * 100, $norm[$module], 0.001, $module);
                self::assertEqualsWithDelta(100.0, array_sum($norm), 0.01);
            }
            // Without a mount the tavern is the player's to find.
            $GLOBALS['session']['user']['hashorse'] = 0;
            $GLOBALS['playermount'] = [];
            self::assertEquals(100, array_column(module_collect_events('travel'), 'rawchance', 'modulename')['darkhorse']);
        } finally {
            set_module_objpref('mounts', 1, 'findtavern', 0, 'darkhorse');
            $GLOBALS['session']['user']['hashorse'] = 0;
            foreach ($modules as $module) deactivate_module($module);
        }
    }

}
