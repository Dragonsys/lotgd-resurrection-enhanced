<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * Mystical Powers, the specialty the game itself provides (maintenance task 171, issue #281). It was the bundled module
 * specialtymysticpower until then; 1.1.2 made a student of it every player who had no specialty module to choose from
 * (lib/newday/setspecialty.php), and I decided on 2026-12-31 that the game should always have one specialty to give,
 * so it is part of the game and can be neither switched off nor uninstalled. The other two bundled specialties are modules
 * like any other, which the game reaches only through their `specialty` declaration and their hooks.
 *
 * Everything the module's hooks did is here, with the module's texts, numbers and colours: the skill and the uses it kept
 * as module preferences are the account's `mysticskill` and `mysticuses` columns (a Dragon kill or a game reset sets them
 * back to 0 with every other column), and modulehook() calls resurrection_mystic_hook() for the hooks a specialty module
 * answers, so a module that asks for them (the names of the specialties, their colours) finds this one among them. Its
 * text keeps the translation namespace of the module it was, and its buffs keep the schema name they were stored with,
 * so translations and buffs that are already stored carry on.
 */

/** The hooks modulehook() answers for the game's own specialty. */
const RESURRECTION_MYSTIC_HOOKS = ['specialtynames', 'specialtycolor', 'newday', 'incrementspecialty', 'fightnav-specialties', 'apply-specialties'];
/** The translation namespace of its text, and the schema of its buffs (src/Game/SpecialtyBuffState.php), as the module wrote them. */
const RESURRECTION_MYSTIC_SCHEMA = 'module-specialtymysticpower';
const RESURRECTION_MYSTIC_NAME = 'Mystical Powers';
const RESURRECTION_MYSTIC_COLOR = '`%';

/** The code the account stores for it. */
function resurrection_mystic_code(): string {
    return \Resurrection\Game\ModuleDeclaration::CORE_SPECIALTY;
}

/**
 * The skills it gives at each level, by name before translation (the same shape as a module's declared `levels`).
 * @return array<int, string>
 */
function resurrection_mystic_levels(): array {
    return [1 => 'Regeneration', 2 => 'Earth Fist', 3 => 'Siphon Life', 5 => 'Lightning Aura'];
}

/** The skill points the player has in it. */
function resurrection_mystic_skill(): int {
    global $session;
    return (int)($session['user']['mysticskill'] ?? 0);
}

/** The uses the player has left in it. */
function resurrection_mystic_uses(): int {
    global $session;
    return (int)($session['user']['mysticuses'] ?? 0);
}

/** Whether the player's specialty is this one. */
function resurrection_mystic_is_theirs(): bool {
    global $session;
    return ($session['user']['specialty'] ?? '') === resurrection_mystic_code();
}

/**
 * The game's own specialty's part of a hook that specialty modules answer, called by modulehook() once the modules have
 * had theirs. The names and the colours get its entry and are put in the order of the codes, which is the order the
 * specialty page, the bartender's offer and the account editor list them; the rest do what the module did, in the module's
 * translation namespace.
 *
 * @param array<array-key, mixed> $args
 * @return array<array-key, mixed>
 */
function resurrection_mystic_hook(string $hookname, array $args): array {
    global $session, $navsection;
    $oldnavsection = $navsection ?? null;
    tlschema(RESURRECTION_MYSTIC_SCHEMA);
    try {
        switch ($hookname) {
        case 'specialtycolor':
            $args[resurrection_mystic_code()] = RESURRECTION_MYSTIC_COLOR;
            ksort($args, SORT_STRING);
            break;
        case 'specialtynames':
            $args[resurrection_mystic_code()] = translate_inline(RESURRECTION_MYSTIC_NAME);
            ksort($args, SORT_STRING);
            break;
        case 'incrementspecialty':
            if (resurrection_mystic_is_theirs()) resurrection_mystic_increment((string)($args['color'] ?? ''));
            break;
        case 'newday':
            resurrection_mystic_newday();
            break;
        case 'fightnav-specialties':
            resurrection_mystic_fightnav((string)($args['script'] ?? ''));
            break;
        case 'apply-specialties':
            resurrection_mystic_apply();
            break;
        }
    } finally {
        tlschema();
        $navsection = $oldnavsection;
    }
    return $args;
}

/** The specialty page's offer of it: what the player recalls, and the button. */
function resurrection_mystic_choose(): void {
    tlschema(RESURRECTION_MYSTIC_SCHEMA);
    try {
        require_once __DIR__ . '/specialty_onboarding.php';
        output('Dabbling in mystical forces');
        resurrection_specialty_form(resurrection_mystic_code());
    } finally {
        tlschema();
    }
}

/** The story the player reads once they have chosen it. */
function resurrection_mystic_story(): void {
    global $session;
    tlschema(RESURRECTION_MYSTIC_SCHEMA);
    try {
        if (resurrection_mystic_is_theirs()) {
            page_header(RESURRECTION_MYSTIC_NAME);
            output("`3Growing up, you remember knowing there was more to the world than the physical, and what you could place your hands on.");
            output("You realized that your mind itself, with training, could be turned into a weapon.");
            output("Over time, you began to control the thoughts of small creatures, commanding them to do your bidding, and also to begin to tap into the mystical force known as mana, which could be shaped into the elemental forms of fire, water, ice, earth, and wind.");
            output("To your delight, it could also be used as a weapon against your foes.");
        }
    } finally {
        tlschema();
    }
}

/** A level gained: the skill goes up by one, and every third level gives a use. */
function resurrection_mystic_increment(string $color): void {
    global $session;
    $name = translate_inline(RESURRECTION_MYSTIC_NAME);
    $new = resurrection_mystic_skill() + 1;
    $session['user']['mysticskill'] = $new;
    output("`n%sYou gain a level in `&%s%s to `#%s%s!", $color, $name, $color, $new, $color);
    $x = $new % 3;
    if ($x == 0) {
        output("`n`^You gain an extra use point!`n");
        $session['user']['mysticuses'] = resurrection_mystic_uses() + 1;
    } else {
        if (3 - $x == 1) {
            output("`n`^Only 1 more skill level until you gain an extra use point!`n");
        } else {
            output("`n`^Only %s more skill levels until you gain an extra use point!`n", (3 - $x));
        }
    }
    output_notl("`0");
}

/** The new day: a third of the skill points as uses, and the day's bonus for a player who has chosen it. */
function resurrection_mystic_newday(): void {
    global $session;
    $name = RESURRECTION_MYSTIC_NAME;
    $ccode = RESURRECTION_MYSTIC_COLOR;
    $bonus = (int)getsetting('specialtybonus', 1);
    if (resurrection_mystic_is_theirs()) {
        $name = translate_inline($name);
        if ($bonus == 1) {
            output("`n`2For being interested in %s%s`2, you receive `^1`2 extra `&%s%s`2 use for today.`n", $ccode, $name, $ccode, $name);
        } else {
            output("`n`2For being interested in %s%s`2, you receive `^%s`2 extra `&%s%s`2 uses for today.`n", $ccode, $name, $bonus, $ccode, $name);
        }
    }
    $amt = (int)(resurrection_mystic_skill() / 3);
    if (resurrection_mystic_is_theirs()) $amt = $amt + $bonus;
    $session['user']['mysticuses'] = $amt;
}

/** The skills a fight offers, on the old links the other fights read (the forest, the Dragon and the road use resurrection_combat_forms()). */
function resurrection_mystic_fightnav(string $script): void {
    $uses = resurrection_mystic_uses();
    $name = RESURRECTION_MYSTIC_NAME;
    $ccode2 = '`%%'; // The two percent signs are for the sprintf that addnav() runs.
    $spec = resurrection_mystic_code();
    if ($uses > 0) {
        addnav(array($ccode2 . $name . " (%s points)`0", $uses), "");
        addnav(array("e?" . $ccode2 . " &#149; Regeneration`7 (%s)`0", 1),
            $script . "op=fight&skill=$spec&l=1", true);
    }
    if ($uses > 1) {
        addnav(array($ccode2 . " &#149; Earth Fist`7 (%s)`0", 2),
            $script . "op=fight&skill=$spec&l=2", true);
    }
    if ($uses > 2) {
        addnav(array($ccode2 . " &#149; Siphon Life`7 (%s)`0", 3),
            $script . "op=fight&skill=$spec&l=3", true);
    }
    if ($uses > 4) {
        addnav(array("g?" . $ccode2 . " &#149; Lightning Aura`7 (%s)`0", 5),
            $script . "op=fight&skill=$spec&l=5", true);
    }
}

/** A skill used in a fight: its buff, and the uses it costs; with too few uses left, the joke the module told. */
function resurrection_mystic_apply(): void {
    global $session;
    $skill = httpget('skill');
    $level = httpget('l');
    if (!is_string($level) || !in_array($level, ['1', '2', '3', '5'], true)) return;
    $l = (int)$level;
    if ($skill != resurrection_mystic_code()) return;
    if (resurrection_mystic_uses() >= $l) {
        switch ($l) {
        case 1:
            apply_buff('mp1', array(
                "startmsg"=>"`^You begin to regenerate!",
                "name"=>"`%Regeneration",
                "rounds"=>5,
                "wearoff"=>"You have stopped regenerating.",
                "regen"=>$session['user']['level'],
                "effectmsg"=>"You regenerate for {damage} health.",
                "effectnodmgmsg"=>"You have no wounds to regenerate.",
                "aura"=>true,
                "auramsg"=>"`5Your {companion}`5 regenerates for `^{damage} health`5 due to your healing aura.",
                "schema"=>RESURRECTION_MYSTIC_SCHEMA
            ));
            break;
        case 2:
            apply_buff('mp2', array(
                "startmsg"=>"`^{badguy}`% is clutched by a fist of earth and slammed to the ground!",
                "name"=>"`%Earth Fist",
                "rounds"=>5,
                "wearoff"=>"The earthen fist crumbles to dust.",
                "minioncount"=>1,
                "effectmsg"=>"A huge fist of earth pummels {badguy} for `^{damage}`) points.",
                "minbadguydamage"=>1,
                "maxbadguydamage"=>$session['user']['level']*3,
                "areadamage"=>true,
                "schema"=>RESURRECTION_MYSTIC_SCHEMA
            ));
            break;
        case 3:
            apply_buff('mp3', array(
                "startmsg"=>"`^Your weapon glows with an unearthly presence.",
                "name"=>"`%Siphon Life",
                "rounds"=>5,
                "wearoff"=>"Your weapon's aura fades.",
                "lifetap"=>1, //ratio of damage healed to damage dealt
                "effectmsg"=>"You are healed for {damage} health.",
                "effectnodmgmsg"=>"You feel a tingle as your weapon tries to heal your already healthy body.",
                "effectfailmsg"=>"Your weapon wails as you deal no damage to your opponent.",
                "schema"=>RESURRECTION_MYSTIC_SCHEMA
            ));
            break;
        case 5:
            apply_buff('mp5', array(
                "startmsg"=>"`^Your skin sparkles as you assume an aura of lightning.",
                "name"=>"`%Lightning Aura",
                "rounds"=>5,
                "wearoff"=>"With a fizzle, your skin returns to normal.",
                "damageshield"=>2, // ratio of damage reflected to damage received
                "effectmsg"=>"{badguy} recoils as lightning arcs out from your skin, hitting for `^{damage}`) damage.",
                "effectnodmgmsg"=>"{badguy} is slightly singed by your lightning, but otherwise unharmed.",
                "effectfailmsg"=>"{badguy} is slightly singed by your lightning, but otherwise unharmed.",
                "schema"=>RESURRECTION_MYSTIC_SCHEMA
            ));
            break;
        }
        $session['user']['mysticuses'] = resurrection_mystic_uses() - $l;
    } else {
        apply_buff('mp0', array(
            "startmsg"=>"You furrow your brow and call on the powers of the elements.  A tiny flame appears.  {badguy} lights a cigarette from it, giving you a word of thanks before swinging at you again.",
            "rounds"=>1,
            "schema"=>RESURRECTION_MYSTIC_SCHEMA
        ));
    }
}
