<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/game_stones/StonesState.php';
// addnews ready
// mail ready
// translator ready
function game_stones_getmoduleinfo(){
	$info = array(
		"name"=>"Stones Game for DarkHorse",
		"author"=>"Eric Stevens",
		"version"=>"1.1",
		"category"=>"Darkhorse Game",
		"download"=>"core_module",
		"art"=>array("scene"=>"darkhorse"),
	);
	return $info;
}

function game_stones_install(){
	global $session;
	debug("Adding Hooks");
	module_addhook("darkhorsegame");
	return true;
}

function game_stones_uninstall(){
	output("Uninstalling this module.`n");
	return true;
}

function game_stones_dohook($hookname, $args){
	if ($hookname=="darkhorsegame"){
		$_SESSION['darkhorse_return'] = $args['return'];
		$ret = urlencode($args['return']);
		addnav("S?Play Stones Game",
				"runmodule.php?module=game_stones&ret=$ret");
	}
	return $args;
}

function game_stones_run(){
    global $session;
    // Without the Dark Horse Tavern's files there is no tavern for the game to be played in.
    if (!is_file(__DIR__ . '/darkhorse/game.php')) resurrection_refuse_page(404, 'Game unavailable. Nothing was changed.', 'A Game of Stones', 'Game unavailable. Nothing was changed.', null);
    require_once __DIR__ . '/darkhorse/game.php';
    require_once __DIR__ . '/game_stones/StonesGame.php';
    // Return locations are application-owned. Never reflect a submitted URL.
    $return = $_SESSION['darkhorse_return'] ?? '';
    if (!resurrection_darkhorse_return_valid($return) || ($session['user']['specialinc'] ?? '') !== 'module:darkhorse') {
        resurrection_darkhorse_refuse(403, 'Game unavailable. Nothing was changed.');
    }
    if (empty($session['loggedin']) || !is_module_active('darkhorse')) {
        resurrection_darkhorse_refuse(403, 'Game unavailable. Nothing was changed.');
    }
    $encoded = (string)$session['user']['specialmisc'];
    $context = hash('sha256', $encoded);
    try {
        $wager = \Modules\DarkHorse\DarkHorseState::read($encoded, (int)$session['user']['acctid']);
        if (($wager['active'] ?? false) && $wager['game'] !== 'game_stones') throw new DomainException('Wrong game.');
        $stones = ($wager['active'] ?? false) ? \Modules\GameStones\StonesState::decode($wager['data']) : [];
    } catch (DomainException $error) {
        // Not the game's own page, whose GET reads the same state and would refuse it again: the Main Room.
        resurrection_darkhorse_refuse_wager(409, 'Invalid Stones state. Nothing was changed.');
    }
    $result = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        resurrection_consume_action('game_stones', $context);
        try {
            $action = \Resurrection\Http\Input::choice($_POST, 'action', ['choose','bet','draw','settle'], '');
            if (array_diff(array_keys($_POST), ['action','csrf_token','action_token', ...($action === 'choose' ? ['side'] : ($action === 'bet' ? ['bet'] : []))]) !== []) throw new DomainException('Unknown field.');
            $side = \Resurrection\Http\Input::string($_POST, 'side');
            $bet = \Resurrection\Http\Input::integer($_POST, 'bet', 0, 1);
            $result = resurrection_player_mutation(function () use ($stones, $wager, $action, $side, $bet) {
                global $session;
                $result = \Modules\GameStones\StonesGame::act($stones, (int)$session['user']['gold'], $action, $side, $bet, 'e_rand');
                // The bet draws the first pair, as 1.1.2's did (Phase 6 task 28): its page is the first round's result
                // and the next round's Continue, not a round with no stones drawn.
                if ($action === 'bet') $result = \Modules\GameStones\StonesGame::act($result['state'], $result['gold'], 'draw', '', 0, 'e_rand');
                $owner = (int)$session['user']['acctid'];
                $data = \Modules\GameStones\StonesState::encode($result['state']);
                if ($action === 'choose') {
                    $wager = \Modules\DarkHorse\DarkHorseState::start($wager, $owner, 'game_stones', 0, $data);
                } else {
                    $wager['data'] = $data;
                    if ($action === 'bet') { $wager['wager']=$bet; $wager['stage']='play'; }
                    if ($result['settled']) {
                        $wager['active']=false; $wager['settled']=true; $wager['stage']='complete';
                        $wager['result']=$result['change'] > 0 ? 'win' : ($result['change'] < 0 ? 'loss' : 'tie');
                    }
                }
                $session['user']['specialmisc'] = \Modules\DarkHorse\DarkHorseState::write($wager, $owner);
                $session['user']['gold'] = $result['gold'];
                return $result;
            });
            $stones = $result['state'];
        } catch (InvalidArgumentException|DomainException $error) {
            resurrection_darkhorse_game_refuse(400, 'Invalid Stones action. Nothing was changed.', 'game_stones', 'A Game of Stones');
        } catch (RuntimeException $error) { resurrection_darkhorse_game_refuse(503, 'Game temporarily unavailable. Nothing was changed.', 'game_stones', 'A Game of Stones'); }
    } elseif (isset($_GET['side']) || isset($_GET['bet']) || isset($_GET['action'])) {
        resurrection_darkhorse_game_refuse(403, 'Use the game form. Nothing was changed.', 'game_stones', 'A Game of Stones');
    }
    page_header('A Game of Stones');
    if ($result !== null && $result['drawn'] !== []) {
        output('`3The old man reaches into his bag and withdraws two stones. They are %s and %s.`n`n', $result['drawn'][0], $result['drawn'][1]);
    }
    if ($result !== null && $result['settled']) {
        if ($result['change'] > 0) output('`3Having defeated the old man at his game, you claim your `^%s`3 gold.', $result['change']);
        elseif ($result['change'] < 0) output('`3Having defeated you at his game, the old man claims your `^%s`3 gold.', -$result['change']);
        else output('`3Having tied the old man, you call it a draw.');
    }
    $url = 'runmodule.php?module=game_stones';
    addnav('', $url);
    rawoutput('<form action="' . $url . '" method="POST">');
    rawoutput(resurrection_action_fields('game_stones', hash('sha256', (string)$session['user']['specialmisc'])));
    if ($stones === []) {
        output('`3The old man explains his game, "`7I have a bag with 6 red stones, and 10 blue stones in it. You can choose between like pair or unlike pair. I will draw pairs of stones. Matching colors go to like pair, different colors to unlike pair. Whoever has the most stones wins. If we tie, neither of us wins.`3"`n');
        rawoutput('<input type="hidden" name="action" value="choose"><button name="side" value="likepair" class="button">Like Pair</button> <button name="side" value="unlikepair" class="button">Unlike Pair</button>');
    } elseif (!isset($stones['bet'])) {
        output('`3"`7How much do you bet?`3"');
        rawoutput('<input type="hidden" name="action" value="bet"><input name="bet" type="number" min="1"><button class="button">Bet</button>');
    } else {
        output('Your bet is `^%s`3. You have %s stones, the old man has %s. There are %s red and %s blue stones in the bag.`n', $stones['bet'], $stones['player'], $stones['oldman'], $stones['red'], $stones['blue']);
        $action = $stones['red'] + $stones['blue'] === 0 || $stones['player'] > 8 || $stones['oldman'] > 8 ? 'settle' : 'draw';
        rawoutput('<button name="action" value="' . $action . '" class="button">Continue</button>');
    }
    rawoutput('</form>');
    {
        addnav('Other Games', resurrection_darkhorse_return_url($return, 'oldman'));
        addnav('Return to Main Room', resurrection_darkhorse_return_url($return, 'tavern'));
    }
    page_footer();
}
