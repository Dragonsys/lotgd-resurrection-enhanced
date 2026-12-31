<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// addnews ready
// mail ready
// translator ready
function game_dice_getmoduleinfo(){
	$info = array(
		"name"=>"Dice Game for DarkHorse",
		"author"=>"Eric Stevens",
		"version"=>"1.1",
		"category"=>"Darkhorse Game",
		"download"=>"core_module",
		"art"=>array("scene"=>"darkhorse"),
	);
	return $info;
}

function game_dice_install(){
	global $session;
	debug("Adding Hooks");
	module_addhook("darkhorsegame");
	return true;
}

function game_dice_uninstall(){
	output("Uninstalling this module.`n");
	return true;
}

function game_dice_dohook($hookname, $args){
	if ($hookname=="darkhorsegame"){
		$_SESSION['darkhorse_return'] = $args['return'];
		$ret = urlencode($args['return']);
		addnav("D?Play Dice Game",
				"runmodule.php?module=game_dice&ret=$ret");
	}
	return $args;
}

function game_dice_run(){
    global $session;
    // Without the Dark Horse Tavern's files there is no tavern for the game to be played in.
    if (!is_file(__DIR__ . '/darkhorse/game.php')) resurrection_refuse_page(404, 'Game unavailable. Nothing was changed.', 'A Game of Dice', 'Game unavailable. Nothing was changed.', null);
    require_once __DIR__ . '/darkhorse/game.php';
    require_once __DIR__ . '/game_dice/DiceGame.php';
    $state=resurrection_darkhorse_game('game_dice');
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        resurrection_consume_action('game_dice',hash('sha256',(string)$session['user']['specialmisc']));
        try {
            if (array_diff(array_keys($_POST),['action','bet','csrf_token','action_token'])!==[]) throw new DomainException('Unknown field.');
            $action=\Resurrection\Http\Input::choice($_POST,'action',['bet','pass','keep'],'');
            $bet=\Resurrection\Http\Input::integer($_POST,'bet',0,1);
            $state=resurrection_player_mutation(function () use ($state,$action,$bet) {
                global $session;
                $owner=(int)$session['user']['acctid'];
                if ($action==='bet') {
                    if ($bet<1 || $bet>(int)$session['user']['gold'] || $bet>2147483647-(int)$session['user']['gold']) throw new DomainException('Invalid wager.');
                    $dice=['roll'=>\Modules\GameDice\DiceGame::roll('e_rand'),'tries'=>1,'opponent'=>0];
                    $state=\Modules\DarkHorse\DarkHorseState::start($state,$owner,'game_dice',$bet,json_encode($dice,JSON_THROW_ON_ERROR));
                    $session['user']['gold']-=$bet;
                } else {
                    if (!($state['active'] ?? false) || $state['game']!=='game_dice' || $bet!==0) throw new DomainException('No active dice wager.');
                    $dice=\Modules\GameDice\DiceGame::act(\Modules\GameDice\DiceGame::decode($state['data']),$action,'e_rand');
                    $state['data']=json_encode($dice,JSON_THROW_ON_ERROR);
                    if ($action==='keep') {
                        $comparison=$dice['roll']<=>$dice['opponent'];
                        $session['user']['gold']+=($comparison+1)*$state['wager'];
                        $state['stage']='complete'; $state['active']=false; $state['settled']=true;
                        $state['result']=$comparison>0 ? 'win' : ($comparison<0 ? 'loss' : 'tie');
                        debuglog('settled dice wager of '.$state['wager'].' gold: '.$state['result']);
                    }
                }
                $session['user']['specialmisc']=\Modules\DarkHorse\DarkHorseState::write($state,$owner);
                return $state;
            });
        } catch (DomainException|InvalidArgumentException $error) { resurrection_darkhorse_game_refuse(400, 'Invalid dice action. Nothing was changed.', 'game_dice', 'A Game of Dice'); }
        catch (RuntimeException $error) { resurrection_darkhorse_game_refuse(503, 'Game temporarily unavailable. Nothing was changed.', 'game_dice', 'A Game of Dice'); }
    } elseif (array_intersect(array_keys($_GET),['bet','try','what','action'])!==[]) {
        resurrection_darkhorse_game_refuse(403, 'Use the game form. Nothing was changed.', 'game_dice', 'A Game of Dice');
    }
    page_header('A Game of Dice');
    output('You may keep a roll or pass, up to three rolls. The old man then rolls up to three times. Higher die wins the bet; a tie returns the stake.`n');
    if (($state['game'] ?? '')==='game_dice') {
        $dice=\Modules\GameDice\DiceGame::decode($state['data']);
        output('Your roll: %s. Rolls used: %s. Wager: %s gold.`n',$dice['roll'],$dice['tries'],$state['wager']);
        if ($state['settled']) output('Old man: %s. Result: %s.`n',$dice['opponent'],$state['result']);
    }
    $url='runmodule.php?module=game_dice'; addnav('',$url);
    rawoutput('<form method="POST" action="'.$url.'">');
    rawoutput(resurrection_action_fields('game_dice',hash('sha256',(string)$session['user']['specialmisc'])));
    if ($state['active'] ?? false) {
        rawoutput('<button name="action" value="keep" class="button">Keep</button>');
        if ($dice['tries']<3) rawoutput('<button name="action" value="pass" class="button">Pass</button>');
    } else rawoutput('<input name="bet" type="number" min="1"><button name="action" value="bet" class="button">Bet</button>');
    rawoutput('</form>'); resurrection_darkhorse_navigation(); page_footer();
}
