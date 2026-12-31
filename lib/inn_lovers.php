<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/buffs.php';
require_once __DIR__ . '/partner.php';
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/inn_economy.php';

/*
 * Flirting, marrying and chatting with Violet and Seth, part of the inn (maintenance task 168, issue #281). They began as
 * the bundled module `lovers` (Eric Stevens); the inn's barmaid and bard have always been the player's partners (lib/partner.php),
 * so the visits now live with the inn. The pages are inn.php?op=flirt and inn.php?op=chat (lib/inn/inn_flirt.php,
 * lib/inn/inn_chat.php), and the day's visit is the account's `seenlover` column. The text, the odds and the buff are the module's;
 * the buff keeps its translation schema, `module-lovers`, which players' saved buffs carry.
 */

/**
 * A refused visit in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and one way out,
 * the inn the lovers live in (inn.php); not the flirt page, whose GET checks the same state and would refuse it again.
 * The Shades for the dead.
 */
function resurrection_lovers_refuse(int $status, string $message): never {
    resurrection_inn_refuse($status, $message);
}

/** The buff of a loving visit: the partner's protection for 60 rounds. */
function resurrection_lovers_buff(): array {
    $partner = get_partner();
    return array(
        "name"=>"`!Lover's Protection",
        "rounds"=>60,
        "wearoff"=>
        array("`!You miss %s`!.`0",$partner),
        "defmod"=>1.2,
        "roundmsg"=>"Your lover inspires you to keep safe!",
        "schema"=>"module-lovers",
    );
}

/**
 * What the visit depends on: the player must be alive, on their feet, not in a special event and not yet have seen their
 * lover today; the answer is the state a protected form is bound to. Reads the business state without changing it.
 * @return array<string,string>
 */
function resurrection_lovers_state(): array {
    global $session;
    $user = $session['user'];
    if (empty($session['loggedin']) || empty($user['acctid']) || (int)$user['alive'] !== 1 ||
        (int)$user['hitpoints'] <= 0 || $user['specialinc'] !== '') throw new DomainException('Ineligible player.');
    $seen = (string)$user['seenlover'];
    if ($seen !== '0') throw new DomainException('Daily visit unavailable.');
    $state = [];
    foreach (['acctid','lasthit','sex','marriedto','charm','turns','alive','hitpoints','specialinc','location','bufflist','seenlover'] as $key) {
        $state[$key] = (string)$user[$key];
    }
    return $state;
}

function resurrection_lovers_form(string $label, ?int $choice): void {
    $url = 'inn.php?op=flirt';
    addnav('', $url);
    $context = hash('sha256', json_encode(resurrection_lovers_state(), JSON_THROW_ON_ERROR));
    rawoutput('<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' .
        resurrection_action_fields('inn-lovers', $context) . '<input type="hidden" name="action" value="' .
        ($choice === null ? 'visit' : 'flirt') . '">' . ($choice === null ? '' :
        '<input type="hidden" name="flirt" value="' . $choice . '">') . '<button class="button">' .
        htmlspecialchars(translate_inline($label), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</button></form>');
}

/** The visit itself: Violet for a man, Seth for a woman. */
function resurrection_lovers_story(?int $choice): void {
    global $session;
    if ($session['user']['sex'] == SEX_MALE) {
        require_once __DIR__ . '/inn/inn_lovers_violet.php';
        resurrection_lovers_violet($choice);
    } else {
        require_once __DIR__ . '/inn/inn_lovers_seth.php';
        resurrection_lovers_seth($choice);
    }
}

/**
 * The inn's part of the new day: the day's songs from Seth and the day's visit to a lover start again (they were the
 * modules' preferences, and are the account's `seenbard` and `seenlover` columns), then marriage takes its toll. Called
 * by the new day and by Ramius's resurrection, in their locked daily mutation, with the day's output.
 */
function resurrection_inn_new_day(): void {
    global $session;
    $session['user']['seenbard'] = 0;
    $session['user']['seenlover'] = 0;
    resurrection_lovers_new_day();
}

/**
 * The new day's part of marriage: a married player lets themselves go a little, and one who has none of their charm left
 * is left by their partner. Called by the new day, in its locked daily mutation, with the day's output.
 */
function resurrection_lovers_new_day(): void {
    global $session;
    $partner = get_partner();
    if ($session['user']['marriedto'] == INT_MAX) {
        $dk = $session['user']['dragonkills'];

        // 0.7 seemed to be a perfect balance of no loss of charm.
        // 1.0 was too much.
        $dk = max(1, round(.85 * sqrt($dk), 0));
        $charmloss = e_rand(1,$dk);
        $session['user']['charm'] -= $charmloss;
        output("`n`%You're  married,  so there's no reason to keep up that perfect image, and you let yourself go a little today ( You lose `\$%s charmpoint(s)`%).`n",$charmloss);
        if ($session['user']['charm']<=0){
            output("`bWhen  you  wake  up, you find a note next to you, reading`n`5Dear %s`5,`n",$session['user']['name']);
            output("Despite  many  great  kisses, I find that I'm simply no longer attracted to you the way I used to be.`n`n");
            output("Call  me fickle, call me flakey, but I need to move on.");
            output("There are other warriors in the land, and I think some of them are really hot.");
            output("So it's not you, it's me, etcetera etcetera.`n`n");
            output("No hard feelings, Love,`n%s`b`n",$partner);
            addnews("`\$%s`\$ has left %s`\$ to pursue \"other interests.\"`0",$partner, $session['user']['name']);
            $session['user']['marriedto']=0;
            $session['user']['charm']=0;
        }
    }
}
