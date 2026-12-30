<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Travel (maintenance task 118, issue #173). The page shows the roads and never moves anyone: a journey is a POST with the
 * page's CSRF token and a one-use token bound to the destination, and the server decides the road's danger, the cost and
 * who may go. The payment, the ambush's roll and the move are one transaction (resurrection_player_mutation()); a fight
 * on the road and a roadside event continue under the same page. The fight on the road is the forest's fight under its own
 * type ('travel'): its Fight and Run, its automatic rounds and the player's special abilities, each a POST with a
 * one-use token bound to the fight as the page showed it.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../../lib/player_mutation.php';
require_once __DIR__ . '/../../lib/e_rand.php';
require_once __DIR__ . '/../../lib/battle_view.php';
require_once __DIR__ . '/../../lib/events.php';
require_once __DIR__ . '/../../lib/battle-skills.php';
require_once __DIR__ . '/../../lib/specialty_combat.php';

const VILLAGES_TRAVEL_LINK = 'runmodule.php?module=villages&op=travel&city=';
const VILLAGES_CONTINUE_LINK = 'runmodule.php?module=villages&op=continue';

/**
 * Puts the page on the road (maintenance task 118, issue #173). An ambush, its fight and the run, a roadside event and the
 * rest of the way show the road's banner (Art::MODULE_VARIANTS), while the list of roads and the confirmation keep the travel
 * banner. An event ends its own page (handle_event() shows the footer when the event has links), so the road is named before
 * the event runs. If an event chose a scene of its own, such as the Dark Horse Tavern, that scene is kept, and the tavern
 * hands the road back when the player leaves it.
 */
function villages_on_the_road(): void {
	if (resurrection_scene_variant() === '') resurrection_scene_variant('road');
}

function villages_h(string $text): string {
	return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** The address an event of this journey is run under: the shape lib/event_security.php accepts, built from the stored journey. */
function villages_event_base(array $trip): string {
	return 'runmodule.php?module=villages&city=' . urlencode((string)$trip['to']) . '&d=' . (int)$trip['danger'] . '&continue=1&';
}

/** The place on the roads: ['ok' => bool, 'status' => int, 'message' => string, 'danger' => int]. */
function villages_travel_check(string $city, bool $su, bool $can): array {
	global $session;
	$refuse = static fn (int $status, string $message): array => ['ok' => false, 'status' => $status, 'message' => $message, 'danger' => 0];
	$staff = ((int)($session['user']['superuser'] ?? 0) & SU_EDIT_USERS) !== 0;
	if ($su && !$staff) return $refuse(403, 'Only staff may travel that way. Nothing was changed.');
	$here = (string)($session['user']['location'] ?? '');
	if ($city === '' || !isset(villages_places()[$city])) return $refuse(404, 'There is no such place to travel to. Nothing was changed.');
	if ($city === $here) return $refuse(409, 'You are already there. Nothing was changed.');
	$row = villages_row_by_name($city);
	if (!$su) {
		if ($row !== null && (int)$row['capital'] === 0 && (int)$row['travel'] === 0) return $refuse(403, 'No road leads there. Nothing was changed.');
		if (!$can) return $refuse(409, 'You have no free journeys and no forest fights left. Nothing was changed.');
		if (!villages_route_allowed(villages_id($here), $row === null ? 0 : (int)$row['villageid'])) return $refuse(403, 'No road leads there from here. Nothing was changed.');
		$veto = modulehook('villages-blocked', ['from' => $here, 'to' => $city, 'blocked' => false]);
		if (!empty($veto['blocked'])) return $refuse(403, 'The way there is closed. Nothing was changed.');
	}
	return ['ok' => true, 'status' => 200, 'message' => '', 'danger' => villages_danger($here, $city)];
}

/** Whether this player may start a journey that costs something: a free journey or a forest fight is left. */
function villages_can_pay(): bool {
	global $session;
	return villages_travel_counts()['left'] > 0 || (int)$session['user']['turns'] > 0;
}

/**
 * A refusal on the Travel pages, never a dead end (maintenance task 154, issue #245). With no way given, a fight that waits
 * names the way back: its own page, and the village beside it. With none waiting the game's own way applies, the village (the
 * Shades for the dead).
 * @param array{0: string, 1: string}|list<array{0: string, 1: string}>|null $way
 */
function villages_travel_refuse(int $status, string $message, ?array $way = null): never {
	villages_refuse($status, $message, $way ?? villages_waiting_way());
}

/**
 * A fight of the game's own, or one nothing here knows, is waiting (maintenance task 154, issue #245). A GET of any Travel page
 * goes to the page that fight belongs to, as forest.php shows its own stored fight; a POST is refused with that page as its
 * way. A fight no page claims has no page to go to, so it is refused in either case with the village as the way. A journey
 * never begins while a fight waits.
 * @param array{type: string, page: string, link: string} $fight
 */
function villages_other_fight(array $fight, bool $post): never {
	if ($fight['link'] === '') villages_refuse(409, 'A fight is waiting that this page cannot take up. Nothing was changed.');
	if ($post) villages_travel_refuse(409, 'A fight is waiting, so no journey can begin. Nothing was changed.');
	redirect($fight['link']);
	exit;
}

function villages_travel_run(string $op): void {
	global $session;
	$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	if (empty($session['user']['alive'])) {
		if ($post) villages_travel_refuse(409, 'The dead do not travel. Nothing was changed.');
		redirect('shades.php');
	}
	$trip = villages_trip();
	// A roadside event belongs to the journey that drew it.
	if ((string)$session['user']['specialinc'] !== '' || (string)httpget('eventhandler') !== '') villages_event_run($trip);
	// Travel answers only for its own fight, the ambush on the road. Any other fight that waits (the master's, the forest's, the
	// Dragon's, a player's, the graveyard's, or one no page here knows) is not this page's to fight or to hide: it goes back to
	// its own page (maintenance task 154, issue #245).
	$waiting = villages_waiting_fight();
	if ($waiting !== null && $waiting['type'] !== 'travel') villages_other_fight($waiting, $post);
	if ($waiting !== null) {
		if (!in_array($op, ['travel', 'fight', 'flee', 'specialty'], true)) villages_travel_refuse(409, 'A fight is waiting. Nothing was changed.');
		villages_fight_entry($op === 'travel' ? 'show' : $op);
	}
	if ($op === 'fight' || $op === 'flee' || $op === 'specialty') villages_travel_refuse(409, 'No ambush is waiting. Nothing was changed.');
	if ($op === 'continue') villages_continue($trip);
	$city = $_GET['city'] ?? '';
	if (!is_string($city) || strlen($city) > 100) villages_travel_refuse(400, 'Invalid travel request. Nothing was changed.');
	if ($city === '') villages_travel_list();
	if ($post) villages_travel_post($city, ($_GET['su'] ?? '') === '1');
	villages_travel_confirm($city, ($_GET['su'] ?? '') === '1');
}

/** The page with the roads. */
function villages_travel_list(): never {
	global $session, $navbysection;
	page_header("Travel");
	$here = (string)$session['user']['location'];
	$staff = ((int)$session['user']['superuser'] & SU_EDIT_USERS) !== 0;
	$counts = villages_travel_counts();
	$can = villages_can_pay();
	output("`c`b`&The Roads`0`b`c`n");
	output("`3Past the gates of `^%s`3 the roads run out into open country, each one marked by a weathered signpost.", $here);
	output("A traveller who sets out is not always left alone: the safe roads see fewer ambushes than the dangerous ones.`n`n");
	if ($counts['left'] > 0) {
		output("`7You have `^%s`7 free %s left today; after that every journey costs a forest fight.`0`n`n", $counts['left'], $counts['left'] === 1 ? 'journey' : 'journeys');
	} elseif ((int)$session['user']['turns'] > 0) {
		output("`7You have no free journeys left today, so a journey now costs a forest fight (you have `^%s`7).`0`n`n", (int)$session['user']['turns']);
	} else {
		output("`\$You are too worn out to travel: no free journeys and no forest fights are left today.`0`n`n");
	}
	addnav("Forget it");
	require_once("lib/villagenav.php");
	villagenav();
	modulehook("pre-travel");
	if ($can || $staff) modulehook("travel");
	$destinations = villages_filter_destinations($can);
	if ($destinations === []) {
		if ($can) output("`7No road leads out of here that you may take.`0`n");
	} else {
		rawoutput('<div class="rz-travel-roads">');
		foreach ($destinations as $destination) {
			$label = ($destination['su'] ? translate_inline('Staff: go to %s') : ($destination['danger'] ? translate_inline('Go to %s (dangerous road)') : translate_inline('Go to %s (safe road)')));
			rawoutput(villages_travel_form($destination['city'], $destination['su'], $destination['link'], sprintf($label, $destination['city'])));
		}
		rawoutput('</div>');
	}
	page_footer();
	exit;
}

/**
 * Keeps only the road navs the server allows, whoever added them (this module's hook and the race modules'), and returns
 * the places they lead to. A road nav that leads nowhere the player may go is removed from the page.
 * @return list<array{city: string, su: bool, danger: int, link: string}>
 */
function villages_filter_destinations(bool $can): array {
	global $navbysection;
	$found = [];
	$seen = [];
	if (!is_array($navbysection)) return [];
	foreach ($navbysection as $section => $navs) {
		if (!is_array($navs)) continue;
		foreach ($navs as $key => $nav) {
			$link = is_array($nav) ? ($nav[1] ?? null) : null;
			if (!is_string($link) || !str_starts_with($link, VILLAGES_TRAVEL_LINK)) continue;
			parse_str((string)parse_url($link, PHP_URL_QUERY), $query);
			$city = is_string($query['city'] ?? null) ? $query['city'] : '';
			$su = ($query['su'] ?? '') === '1';
			$check = villages_travel_check($city, $su, $can);
			if (!$check['ok']) { unset($navbysection[$section][$key]); continue; }
			$id = $city . '|' . ($su ? '1' : '0');
			if (isset($seen[$id])) { unset($navbysection[$section][$key]); continue; }
			$seen[$id] = true;
			$found[] = ['city' => $city, 'su' => $su, 'danger' => $check['danger'], 'link' => $link];
		}
		if ($navbysection[$section] === []) unset($navbysection[$section]);
	}
	return $found;
}

/**
 * The scope of one road's one-use token. A session holds one token per scope, and the Travel page shows a form for every
 * road, so each road (and the staff road to the same place) has a scope of its own, or only the last form made would work.
 */
function villages_travel_scope(string $city, bool $su): string {
	return 'villages-travel-' . substr(hash('sha256', $city . '|' . ($su ? '1' : '0')), 0, 16);
}

/** A journey's form: its POST address is the road's own address, so the nav and its hotkey press it. */
function villages_travel_form(string $city, bool $su, string $url, string $label): string {
	addnav('', $url);
	return '<form method="POST" action="' . villages_h($url) . '">' . resurrection_action_fields(villages_travel_scope($city, $su), $city . '|' . ($su ? '1' : '0'))
		. resurrection_nav_marker($url) . '<button class="' . resurrection_button_class(false) . '">' . villages_h($label) . '</button></form>';
}

/** A road's GET: it shows what the journey costs and the form that makes it, and never moves anyone. */
function villages_travel_confirm(string $city, bool $su): never {
	global $session;
	$can = villages_can_pay();
	$check = villages_travel_check($city, $su, $can);
	if (!$check['ok']) villages_travel_refuse($check['status'], $check['message']);
	page_header("Travel");
	$counts = villages_travel_counts();
	output("`c`b`&The Road to %s`0`b`c`n", $city);
	if ($su) {
		output("`7Staff may walk any road with no cost and no ambush.`0`n`n");
	} else {
		output($check['danger'] === 1 ? "`\$This road is dangerous.`7 " : "`@This road is safe.`7 ");
		if ($counts['left'] > 0) output("The journey takes one of your `^%s`7 free journeys today.`0`n`n", $counts['left']);
		else output("You have no free journeys left, so the journey takes a forest fight.`0`n`n");
	}
	$url = VILLAGES_TRAVEL_LINK . urlencode($city) . ($check['danger'] === 1 && !$su ? '&d=1' : '') . ($su ? '&su=1' : '');
	rawoutput(villages_travel_form($city, $su, $url, sprintf(translate_inline('Set out for %s'), $city)));
	addnav("Travel");
	addnav("R?Back to the roads", "runmodule.php?module=villages&op=travel");
	require_once("lib/villagenav.php");
	villagenav();
	page_footer();
	exit;
}

/** A journey: the payment, the ambush's roll and the move in one transaction. */
function villages_travel_post(string $city, bool $su): never {
	global $session;
	if (array_diff(array_keys($_POST), ['csrf_token', 'action_token']) !== [] || array_diff(array_keys($_GET), ['module', 'op', 'city', 'd', 'su']) !== []) {
		villages_travel_refuse(400, 'Invalid travel request. Nothing was changed.');
	}
	resurrection_consume_action(villages_travel_scope($city, $su), $city . '|' . ($su ? '1' : '0'));
	if (villages_trip() !== null) {
		villages_travel_refuse(409, 'A journey is already under way. Nothing was changed.', ['Continue your journey', VILLAGES_CONTINUE_LINK]);
	}
	$here = (string)$session['user']['location'];
	$check = villages_travel_check($city, $su, villages_can_pay());
	if (!$check['ok']) villages_travel_refuse($check['status'], $check['message']);
	page_header("Travel");
	try {
		$outcome = resurrection_player_mutation(function () use ($city, $su, $here) {
			global $session;
			if ((string)$session['user']['location'] !== $here || empty($session['user']['alive']) || (string)$session['user']['badguy'] !== ''
				|| (string)$session['user']['specialinc'] !== '' || villages_trip() !== null) {
				throw new DomainException('The player has moved on.');
			}
			$check = villages_travel_check($city, $su, true);
			if (!$check['ok']) throw new DomainException('The road is closed.');
			$paidtext = '';
			if (!$su) {
				$paid = villages_use_travel(
					"`7You set out on the road, using one of your free journeys for the day.`0`n",
					"`7You set out on the road, and with no free journey left the trip takes a forest fight from you.`0`n",
					"");
				if (!$paid['success']) throw new DomainException('Nothing to pay with.');
				$paidtext = $paid['text'];
			}
			$danger = (int)$check['danger'];
			$ambush = !$su && e_rand(1, 100) <= villages_ambush_percent($danger, (int)$session['user']['dragonkills']);
			if (!$ambush) {
				$session['user']['location'] = $city;
				return 'arrived';
			}
			set_module_pref('trip', $danger . ':' . $city, 'villages');
			if ($paidtext !== '') output($paidtext);
			return villages_start_ambush($city, $danger);
		});
	} catch (DomainException $error) {
		villages_travel_refuse(409, 'The journey could not be made. Nothing was changed.');
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		villages_travel_refuse(500, 'The journey was not completed. Nothing was changed.');
	}
	if ($outcome === 'arrived') redirect('village.php');
	$trip = villages_trip();
	if ($trip === null) villages_travel_refuse(409, 'The journey could not be made. Nothing was changed.');
	if ($outcome === 'event') villages_event_entrance($trip);
	villages_fight_page(true);
}

/**
 * Draws the ambush inside the journey's transaction: now and then a roadside event (it is only stored here, and the page
 * shows it once the journey has committed), otherwise a road monster of the player's own level (maintenance task 150,
 * issue #174: the module's own list, one for every road), else a creature of the forest of that level, else a double of the
 * player when the game has none.
 */
function villages_start_ambush(string $city, int $danger): string {
	global $session;
	$chance = max(0, min(100, (int)get_module_setting('travelspecialchance', 'villages')));
	if (module_events('travel', $chance, villages_event_base(['to' => $city, 'danger' => $danger]), true) != 0) return 'event';
	require_once("lib/forestoutcomes.php");
	restore_buff_fields();
	$level = max(1, (int)$session['user']['level']);
	$monster = villages_monster_draw($level);
	$rows = $monster !== null ? [villages_monster_foe($monster)]
		: db_query('SELECT * FROM ' . db_prefix('creatures') . ' WHERE creaturelevel=? AND forest=1 ORDER BY RAND() LIMIT 1', true, [$level]);
	if (count($rows) === 0) {
		$badguy = [
			'creaturename' => "An evil doppleganger of " . $session['user']['name'], 'creatureweapon' => $session['user']['weapon'],
			'creaturelevel' => $session['user']['level'], 'creaturegold' => 0, 'creatureexp' => round($session['user']['experience'] / 10, 0),
			'creaturehealth' => $session['user']['maxhitpoints'], 'creatureattack' => $session['user']['attack'],
			'creaturedefense' => $session['user']['defense'],
		];
	} else {
		$badguy = buffbadguy($rows[0] + ['playerstarthp' => $session['user']['hitpoints'], 'diddamage' => 0]);
	}
	$badguy['playerstarthp'] = $session['user']['hitpoints'];
	$badguy['diddamage'] = 0;
	$badguy['creaturemaxhealth'] = $badguy['creaturehealth'];
	calculate_buff_fields();
	$session['user']['badguy'] = createstring(['enemies' => [$badguy], 'options' => ['type' => 'travel', 'encounter' => bin2hex(random_bytes(16))]]);
	return 'fight';
}

/** The roadside event that the journey drew, shown on this page; when it ends without a link, the journey goes on. */
function villages_event_entrance(array $trip): never {
	require_once("lib/event_security.php");
	// The journey's own POST was the player's choice, so a secured event's entrance runs without its confirmation.
	resurrection_event_from_search(true);
	$_GET = ['op' => ''];
	villages_on_the_road();
	handle_event('travel', villages_event_base($trip));
	villages_event_after($trip);
}

/** A request while an event is stored: the event goes on under the journey's address. */
function villages_event_run(?array $trip): never {
	if ($trip === null) villages_travel_refuse(409, 'No journey is under way. Nothing was changed.');
	villages_on_the_road();
	handle_event('travel', villages_event_base($trip), "Travel");
	villages_event_after($trip);
}

/** After an event's page: its own links when it has them, else the way on. */
function villages_event_after(array $trip): never {
	villages_on_the_road();
	if (checknavs()) { page_footer(); exit; }
	output("`n`7The way ahead is clear again.`0`n");
	villages_continue_form($trip);
	page_footer();
	exit;
}

/** The form that finishes a journey: its address is the continue page's, so the nav and its hotkey press it. */
function villages_continue_form(array $trip): void {
	addnav("Journey");
	addnav("C?Continue your journey", VILLAGES_CONTINUE_LINK);
	addnav('', VILLAGES_CONTINUE_LINK);
	rawoutput('<form method="POST" action="' . villages_h(VILLAGES_CONTINUE_LINK) . '">'
		. resurrection_action_fields('villages-continue', (int)$trip['danger'] . ':' . $trip['to']) . resurrection_nav_marker(VILLAGES_CONTINUE_LINK)
		. '<button class="' . resurrection_button_class(true) . '">' . villages_h(translate_inline('Continue your journey')) . '</button></form>');
}

/** Continue: only completes the journey already paid for, with no new cost and no new roll. */
function villages_continue(?array $trip): never {
	global $session;
	$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	if ($trip === null) villages_travel_refuse(409, 'No journey is under way. Nothing was changed.');
	if (!$post) {
		page_header("Travel");
		villages_on_the_road();
		output("`3Your journey to `^%s`3 is paid for; there is only the road left.`0`n`n", $trip['to']);
		villages_continue_form($trip);
		page_footer();
		exit;
	}
	if (array_diff(array_keys($_POST), ['csrf_token', 'action_token']) !== [] || array_diff(array_keys($_GET), ['module', 'op']) !== []) {
		villages_travel_refuse(400, 'Invalid travel request. Nothing was changed.');
	}
	resurrection_consume_action('villages-continue', (int)$trip['danger'] . ':' . $trip['to']);
	$arrived = false;
	try {
		$arrived = (bool)resurrection_player_mutation(function () use ($trip) {
			global $session;
			if ((string)$session['user']['badguy'] !== '' || (string)$session['user']['specialinc'] !== '' || empty($session['user']['alive'])) {
				throw new DomainException('A fight or event is not over.');
			}
			$stored = villages_trip();
			if ($stored === null || $stored['to'] !== $trip['to'] || $stored['danger'] !== $trip['danger']) throw new DomainException('The journey changed.');
			set_module_pref('trip', '', 'villages');
			if (!isset(villages_places()[$trip['to']])) return false;
			$session['user']['location'] = $trip['to'];
			return true;
		});
	} catch (DomainException $error) {
		villages_travel_refuse(409, 'The journey could not be finished. Nothing was changed.');
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		villages_travel_refuse(500, 'The journey was not completed. Nothing was changed.');
	}
	if (!$arrived) villages_travel_refuse(409, 'That place is no longer on the roads, so you stay where you are. Nothing was changed.');
	redirect('village.php');
	exit;
}

/** The fight's identity: the stored fight, the player's hitpoints and place, and the journey. Each form is bound to it. */
function villages_fight_context(): string {
	global $session;
	return hash('sha256', json_encode([(string)$session['user']['badguy'], (int)$session['user']['hitpoints'], (string)$session['user']['location'],
		(int)$session['user']['acctid'], (string)get_module_pref('trip', 'villages')], JSON_THROW_ON_ERROR));
}

/**
 * What a special ability's form is bound to: the fight (villages_fight_context()) and the player's specialty and state as
 * the forest binds them (resurrection_combat_context()).
 * @param array{module:string,skill:int,uses:int}|null $specialty
 */
function villages_fight_round_context(?array $specialty = null): string {
	return $specialty === null ? villages_fight_context()
		: hash('sha256', villages_fight_context() . '|' . resurrection_combat_context($specialty));
}

/**
 * The stored ambush, checked: the forest's fight schema under this module's own type. The journey's record is not needed to
 * fight it (maintenance task 154, issue #245): an ambush whose journey is gone is fought as any other, and its end leaves
 * the player where they are. A stored value that does not read is refused with the village as the way, as no page can take it up.
 * @return array<string, mixed>
 */
function villages_fight_state(): array {
	global $session;
	try { $state = \Resurrection\Game\ForestCombatState::read($session['user']['badguy'], 'travel'); }
	catch (Throwable $error) { $state = null; }
	if ($state === null) {
		villages_refuse(409, 'No ambush is waiting on your road. Nothing was changed.');
	}
	return $state;
}

function villages_fight_entry(string $act): never {
	villages_fight_state();
	if ($act === 'show' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') villages_fight_page(false);
	villages_fight_round($act);
}

/** The ambush: the foe and the fight's buttons (Fight and Run, the automatic rounds and the special abilities). */
function villages_fight_page(bool $fresh): never {
	global $session;
	$state = villages_fight_state();
	if (!$fresh) page_header("Travel");
	villages_on_the_road();
	output("`n`\$You are ambushed on the road!`0`n");
	require_once("lib/extended-battle.php");
	$GLOBALS['enemycounter'] = count($state['enemies']);
	show_enemies(autosettarget($state['enemies']));
	villages_fight_forms();
	page_footer();
	exit;
}

/** One of the fight's forms: its POST address is the action's own, so a nav of that address and its hotkey press it. */
function villages_fight_form(string $act, string $label, string $context, string $group, bool $primary, string $fields = '', bool $nav = true): void {
	$url = 'runmodule.php?module=villages&op=' . $act;
	addnav('', $url);
	resurrection_battle_action($group, '<form method="POST" action="' . villages_h($url) . '">' . resurrection_action_fields('villages-' . $act, $context)
		. $fields . ($nav ? resurrection_nav_marker($url) : '') . '<button class="' . resurrection_button_class($primary) . '">' . villages_h(translate_inline($label)) . '</button></form>');
}

/**
 * The fight's forms, as the forest's (resurrection_forest_forms()): Fight and Run; the automatic rounds under the game's
 * settings (`autofight`, and `autofightfull` for the whole fight); and the specialty's abilities that the player has uses
 * left for (resurrection_combat_forms(), here to this module's own route and scope).
 */
function villages_fight_forms(): void {
	$context = villages_fight_context();
	villages_fight_form('fight', 'Fight', $context, 'main', true);
	villages_fight_form('flee', 'Run', $context, 'main', false);
	if (getsetting('autofight', 0)) {
		foreach (['five' => 'For 5 Rounds', 'ten' => 'For 10 Rounds'] as $rounds => $label) {
			villages_fight_form('fight', $label, $context, 'auto', false, '<input type="hidden" name="rounds" value="' . $rounds . '">', false);
		}
		if (getsetting('autofightfull', 0) == 1) {
			villages_fight_form('fight', 'Until current enemy dies', $context, 'auto', false, '<input type="hidden" name="rounds" value="full">', false);
		}
	}
	resurrection_combat_forms('travel', 'runmodule.php?module=villages&op=specialty', 'villages-specialty', 'villages_fight_round_context');
}

/**
 * One round of the ambush, the run, or a special ability: a POST bound to the fight as the page showed it. A round takes
 * only the two tokens and, for the fight, its automatic rounds (`rounds`, an exact choice) or, for an ability, its level
 * (`level`, an exact choice); the specialty and the handler that runs it are the server's own (resurrection_combat_specialty()).
 */
function villages_fight_round(string $act): never {
	global $session;
	$allowed = ['csrf_token', 'action_token'];
	if ($act === 'fight') $allowed[] = 'rounds';
	if ($act === 'specialty') $allowed[] = 'level';
	if (array_diff(array_keys($_POST), $allowed) !== [] || array_diff(array_keys($_GET), ['module', 'op']) !== []) {
		villages_travel_refuse(400, 'Invalid travel request. Nothing was changed.');
	}
	$specialty = null;
	if ($act === 'specialty') {
		try { $specialty = resurrection_combat_specialty(false, 'travel'); }
		catch (DomainException $error) { villages_travel_refuse(409, 'Special abilities are not available. Nothing was changed.'); }
	}
	try {
		$rounds = $act === 'fight' ? \Resurrection\Http\Input::choice($_POST, 'rounds', ['', 'five', 'ten', 'full'], '') : '';
		$level = $act === 'specialty' ? \Resurrection\Http\Input::choice($_POST, 'level', ['1', '2', '3', '5'], '') : '';
	} catch (InvalidArgumentException $error) {
		villages_travel_refuse(400, 'Invalid travel request. Nothing was changed.');
	}
	if (($act === 'specialty' && $level === '') || ($rounds !== '' && !getsetting('autofight', 0)) || ($rounds === 'full' && getsetting('autofightfull', 0) != 1)) {
		villages_travel_refuse(400, 'Invalid travel request. Nothing was changed.');
	}
	$context = $act === 'specialty' ? villages_fight_round_context($specialty) : villages_fight_context();
	resurrection_consume_action('villages-' . $act, $context);
	$trip = villages_trip();
	page_header("Travel");
	villages_on_the_road();
	$end = 'going';
	try {
		resurrection_player_mutation(function () use ($act, $context, $trip, $rounds, $level, &$end) {
			global $session, $companions, $options, $newenemies;
			// The ability is checked again under the player's lock: the specialty's handler, its skill and its uses left.
			$locked = $act === 'specialty' ? resurrection_combat_specialty(true, 'travel') : null;
			if ((($locked === null) ? villages_fight_context() : villages_fight_round_context($locked)) !== $context
				|| ($locked !== null && ($locked['skill'] < (int)$level || $locked['uses'] < (int)$level))) {
				throw new DomainException('The fight changed.');
			}
			try {
				calculate_buff_fields();
				if ($act === 'flee' && e_rand(1, 100) <= max(0, min(100, (int)get_module_setting('fleechance', 'villages')))) {
					unsuspend_buffs();
					foreach ($companions as $key => $companion) if (!empty($companion['expireafterfight'])) unset($companions[$key]);
					$session['user']['badguy'] = '';
					set_module_pref('trip', '', 'villages');
					output("`c`b`&You slip away from your attacker and run back the way you came.`0`b`c`n");
					if (get_module_setting('coward', 'villages')) {
						$paid = villages_use_travel(
							"`7The flight costs you one of your free journeys for the day.`0`n",
							"`7The flight costs you a forest fight.`0`n",
							"");
						if ($paid['text'] !== '') output($paid['text']);
					}
					$end = 'fled';
					return;
				}
				if ($act === 'specialty') {
					// A handler gets only the server's own choice of specialty and the typed level.
					$_GET = ['op' => 'fight', 'skill' => $session['user']['specialty'], 'l' => $level];
					$GLOBALS['module_prefs'] = [];
				} else {
					$_GET = ['op' => $act === 'flee' ? 'run' : 'fight', 'auto' => $rounds];
				}
				if ($act === 'flee') output("`c`b`\$You could not shake your attacker!`0`b`c");
				$victory = false;
				$defeat = false;
				require __DIR__ . '/../../lib/battle.php';
				require_once __DIR__ . '/../../lib/forestoutcomes.php';
				if ($victory) {
					forestvictory($newenemies, translate_inline("This fight would have yielded an extra turn except it was during travel."));
					$session['user']['badguy'] = '';
					$end = 'won';
				} elseif ($defeat) {
					forestdefeat($newenemies, $trip === null ? ['on the road from %s', (string)$session['user']['location']] : ['travelling to %s', $trip['to']], false);
					$session['user']['badguy'] = '';
					set_module_pref('trip', '', 'villages');
					$end = 'lost';
				}
			} finally { restore_buff_fields(); }
		});
	} catch (DomainException $error) {
		villages_travel_refuse(409, 'The fight is not as it was. Nothing was changed.');
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		villages_travel_refuse(500, 'The fight was not completed. Nothing was changed.');
	}
	if ($end === 'going') {
		villages_fight_forms();
	} elseif ($end === 'won') {
		if ($trip !== null) {
			villages_continue_form($trip);
		} else {
			// The journey's record is gone, so there is no road left to finish: the player stays where they are (issue #245).
			output("`n`7There is no road laid out ahead of you now, so you stay where you are.`0`n");
			require_once("lib/villagenav.php");
			villagenav();
		}
	} elseif ($end === 'lost') {
		addnav("S?Return to the Shades", "shades.php");
	} else {
		require_once("lib/villagenav.php");
		villagenav();
	}
	page_footer();
	exit;
}
