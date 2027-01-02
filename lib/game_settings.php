<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/typed_editor.php';
require_once __DIR__ . '/configuration_descriptors.php';

/*
 * Game Settings (Maintenance task 11, docs/MAINT11-20261202.md): the core settings in ten groups, each with a plain label,
 * a help line from what the code does and its key; every note the layout declares; the setup checklist; a confirmation
 * page for the settings that delete data, move the game day or change what every page sends. The page's body
 * (resurrection_game_settings_render() and resurrection_game_settings_confirm_render()) prints only its own markup and
 * allows its own links, so it can move into the staff shell unchanged. assets/ui/showform.js adds the find box, the save
 * bar and the warning before leaving with unsaved changes; with JavaScript off every group and setting shows, and a Save
 * button ends each group and the form.
 *
 * Maintenance task 12 (docs/MAINT12-20261202.md): the form shows the value the game uses (the stored value, or the
 * default the game's code reads when no row is stored), and a save stores and logs only the settings the operator
 * changed from what the form showed. What the form showed is kept in the session with the form's one-use token, as the
 * user editor keeps its snapshot (lib/user_editor.php), so a value nobody touched is never written: not one another staff
 * member changed since the page was drawn, and not a text box a browser sends back with other line ends. A stored value
 * the form could not save (a choice that is not offered, a number outside its range) is shown as it is, marked, and kept
 * unless the operator changes it. A refused save says why in one line on the form and changes nothing; a smallest value
 * above its largest also shows the values sent again, as Cancel does.
 *
 * Maintenance task 14 (docs/MAINT14-20261203.md): every refused save shows the values sent again, so the operator's other
 * edits are kept, and the setting it was refused for is marked "Not saved" with the refusal's line beside it.
 */

/** The settings a save asks about first: each change is shown as old to new, with what it will do. */
const RESURRECTION_CONFIRM_SETTINGS = ['csp_mode', 'villagename', 'daysperday', 'gameoffsetseconds', 'oldmail', 'expirecontent',
    'expiretrashacct', 'expirenewacct', 'expireoldacct', 'ironmanmode'];

/** A day of maintenance counts as recent for the checklist while its last run is younger than this. */
const RESURRECTION_GAME_SETTINGS_MAINTENANCE_RECENT = 86400;

/**
 * The most characters a stored location holds (Maintenance task 12): accounts.location, companions.companionlocation and
 * mounts.mountlocation, every column that stores where something is, are varchar(25) (lib/all_tables.php). A new name for
 * the main village or the inn is stored in them, so neither may be longer.
 */
const RESURRECTION_LOCATION_LENGTH = 25;

/**
 * The most characters the sender name for game mail (mailfromname, Maintenance task 19) holds. A mail program shows it
 * beside the From address, so it is a short name on one line: a save refuses a longer one, and a line break, a NUL or any
 * other control character. Each character takes up to four bytes, so the setting takes up to 256 bytes.
 */
const RESURRECTION_MAIL_FROM_NAME_LENGTH = 64;

/** The code of a save's refusal that Game Settings shows on the form (a smallest value above its largest). */
const RESURRECTION_GAME_SETTINGS_REFUSED = 4002;

/**
 * The ten groups, by the title the layout declares: the anchor and one line on what the group is for.
 * @return array<string, array{0: string, 1: string}>
 */
function resurrection_game_settings_groups(): array {
    return [
        'Server and mail' => ['server', 'Set once at install: the game\'s address, the sender of its mail and the account mail limits.'],
        'Sign-in and security' => ['security', 'The browser protection every page sends, and the limits on signing in.'],
        'Sign-ups and accounts' => ['accounts', 'Who can join, what a new account needs, and what staff may do with names.'],
        'Chat and player mail' => ['chat', 'Comments and the mail players send each other.'],
        'Home page and names' => ['names', 'What visitors see first, and the names of places and people.'],
        'Game day' => ['day', 'When each game day begins. A change moves every player\'s next new day.'],
        'Gameplay' => ['play', 'The forest, combat, training, random events, the inn, player fights, companions, the stables and clans.'],
        'Economy' => ['economy', 'Starting gold, the bank, gold transfers, clan costs and referral points.'],
        'Housekeeping (deletes data)' => ['housekeeping', 'What daily maintenance deletes, and when.'],
        'Languages and translation (advanced)' => ['languages', 'The game ships in English only. Leave these alone unless you install translations.'],
    ];
}

/**
 * Every setting's help line, from the code that reads it: what it does, its unit, range and default, when a change
 * takes effect and what else it affects. A bounded setting's range and why follow from resurrection_editor_bounds_note().
 * @return array<string, string>
 */
function resurrection_game_settings_help(): array {
    return [
        // Server and mail
        'serverurl' => 'The address players use to reach the game, such as https://game.example.org/. It is the only source of the links in the mail the game sends (account mail, new-mail notices, petition mail and the expiry warning): the address a browser sends is never used for them. Referral links use it too. Account mail needs it to start with https://. A save refuses an address the game cannot build links from. A fresh install stores the address it was installed from.',
        'gameadminemail' => 'The From address of every mail the game sends: account mail, new-mail notices, the expiry warning and petition mail, which also goes to this address. Use an address on your own domain that your mail service may send from. Account mail refuses the shipped default, postmaster@localhost.com.',
        'mailfromname' => 'The name mail clients show beside the From address, in every mail the game sends. Blank sends the address alone, as before. At most 64 characters on one line: a save refuses a line break or any other control character. Default: Legend of the Green Dragon.',
        'emailpetitions' => 'Yes: each new petition is also mailed to the sender address above. Staff see every petition under Petitions either way. Default: No.',
        'sourceurl' => 'The version line\'s link at the foot of every page, LoGD: Enhanced and its version, opens this address. Only http:// and https:// addresses are accepted. Point this at your own complete modified source if you change the game; LICENSE.txt has the terms for a changed game\'s source. Default: the project\'s own repository.',
        'impressum' => 'Shown on the About page under the game\'s own text: who runs this server and how to reach them, such as a name and an address. Color codes and new lines work. Up to 4096 bytes; empty shows nothing.',
        'update_check' => 'Daily maintenance asks the project\'s releases on GitHub for the latest version, at most once a day, and sends only this game\'s version. Nothing is downloaded or installed. When a newer release is out, staff who can open this page see a notice here and on Staff home. Default: Yes.',
        'modlist_update' => 'Yes: daily maintenance also downloads Dragonsys/lotgd-modules\'s newest list of tested modules from GitHub, at most once a day, so modules tested after this release can be installed without waiting for the next one. A list is used only when its signature verifies against the key this game ships and it passes every check; it can only add tested versions to the bundled list, and the list itself never runs anything. To have the game fetch the modules too, see the next setting. Needs PHP\'s openssl and sodium extensions. No: only the list this release bundles. Default: No.',
        'module_download' => 'Yes: the Modules page offers a Download button for each enhanced module the compatible module list has a zip for, and an Update button on an installed one the list has a newer version of. Only when staff who manage modules press one, the game fetches that module\'s zip from Dragonsys/lotgd-modules on GitHub, checks its SHA-256 against the list, and only then unpacks it into the modules folder (and its pictures into assets). Nothing in the zip runs. A downloaded module then shows under Modules not installed and you install it as usual; an update keeps its settings, and Reinstall runs the new version\'s install step. Needs PHP\'s openssl, sodium and zip extensions and a modules folder the web server can write to. No: nothing is offered or fetched, and you upload a module\'s files yourself. Default: No.',
        'account_mail_hourly' => 'Counts every account mail: recovery, confirmation and test mail.',
        'account_mail_staff' => 'While account mail is on, Yes lets accounts with staff flags reset a forgotten password by mail as players can; No refuses it for them, so a stolen mailbox cannot take over a staff account. Default: Yes.',
        // Sign-in and security
        'csp_mode' => 'Enforce (the default): browsers run only the game\'s own script and style files. Report only: nothing is blocked, and browsers list in their console what Enforce would block. Off: no policy is sent. Takes effect on the next page.',
        'signin_fail_pair' => 'Past this many failures, sign-ins for that name from that address are refused until the 15 minutes pass.',
        'signin_fail_address' => 'Past this many failures, sign-ins from that address are refused until the 15 minutes pass.',
        'signin_fail_account' => 'Past this many failures, sign-ins for that name are refused from every address until the hour passes.',
        'LOGINTIMEOUT' => 'It also decides who counts as online: the home page\'s count, the player lists and who can be attacked. Default: 900 (15 minutes).',
        'maxonline' => 'When this many players are online, the home page shows that the server is full in place of its sign-in form; players already signed in are not affected. The count behind it is refreshed at most once a minute. 0 means no limit (the default).',
        // Sign-ups and accounts
        'allowcreation' => 'No: the home page offers no new character and the sign-up page refuses new accounts. Players who already have one are not affected. Default: Yes.',
        'signup_hourly' => 'Past this many, the sign-up page refuses that address until the hour passes.',
        'requireemail' => 'Yes: a sign-up must give an email address; No: it may leave it empty. Default: No.',
        'requirevalidemail' => 'Yes: a sign-up must give an address that passes the mail rules, and the account can sign in only once its owner opens the link mailed to it. Available only while account mail is on. Default: No.',
        'blockdupeemail' => 'Yes: sign-up and an address change in Preferences refuse an address another account already uses. Default: No.',
        'selfdelete' => 'Yes: Preferences offers Delete Character while the character is alive. The character is deleted at once and cannot be restored. Default: No.',
        'edittitles' => 'Yes: the user editor shows the Dragonkill Title field, the title put before a name when no custom title is set. Default: Yes.',
        'spaceinname' => 'When staff change a character\'s name in the user editor, spaces, underscores and hyphens are kept. Names chosen at sign-up are always letters and digits only, whatever this says. Default: No.',
        'allowoddadminrenames' => 'Yes: the user editor saves a name as typed, without the character check (letters, color codes and the setting above). Codes that center or break text, and HTML, are still taken out. Default: No.',
        // Chat and player mail
        'soap' => 'Yes: words on the Nasty words list (World, Nasty words) are masked in comments, bios and player mail, and a sign-up name that holds one is refused. A player may choose in Preferences to read their mail unfiltered. Words of 45 or more letters are broken up in comments whatever this says. Default: Yes.',
        'maxcolors' => 'When a comment reaches this many color codes, that code and the rest of the comment lose their colors; the text stays. From 5 to 40 (the default is 10).',
        'postinglimit' => 'Yes: in each comment section except clan halls, a player who wrote half of the comments the section shows from today waits until others post. Staff are not limited. Default: Yes.',
        'comment_post_limit' => 'Past this many, a comment is refused until the time below has passed.',
        'comment_post_window' => '',
        'officermoderate' => 'Yes: a staff member who may moderate comments, and is an officer of a clan, may moderate that clan\'s hall even without the right to moderate every clan hall. Default: No.',
        'mailsizelimit' => 'A longer message is cut to this many bytes (an accented letter takes two).',
        'inboxlimit' => 'A player stops receiving mail from other players while their inbox holds this many messages.',
        'onlyunreadmails' => 'Yes: read messages do not count toward that limit. Default: Yes.',
        'mail_send_limit' => 'Past this many, a message is refused until the time below has passed.',
        'mail_send_window' => '',
        'superuseryommessage' => 'Shown on the mail form, under Before sending, when a player writes to staff who may edit comments, users, settings or the MoTD, unless the user editor\'s "Do NOT display YOM warning" flag is set for them. Up to 255 bytes.',
        // Home page and names
        'loginbanner' => 'Shown on the home page under the sign-in form. Color codes work. Up to 255 bytes.',
        'homecurtime' => 'Yes: the home page shows the time in the village. Default: Yes.',
        'homenewdaytime' => 'Yes: the home page shows how long until the next new day. Default: Yes.',
        'homenewestplayer' => 'Yes: the home page names the newest player. Default: Yes.',
        'motditems' => 'How many items the Message of the Day window lists. Default: 5.',
        'maxlistsize' => 'A Warrior List search that matches more names shows only this many. Default: 100.',
        'villagename' => 'Shown wherever the game names its village. Saving a new name moves every account, companion and mount at the old name to it, and tells modules (the changesetting hook) so that they can move theirs. At most 25 characters, all a stored location holds: a save refuses a longer name. Default: Degolburg.',
        'innname' => 'Shown wherever the game names its inn. Saving a new name moves every account at the old name (players who left the game from the inn) to it. At most 25 characters, all a stored location holds: a save refuses a longer name. Default: The Boar\'s Head Inn.',
        'barkeep' => 'Color codes work. Default: Cedrik.',
        'barmaid' => 'Color codes work. Default: Violet.',
        'bard' => 'Color codes work. Default: Seth.',
        'clanregistrar' => 'Color codes work. Default: Karissa.',
        'deathoverlord' => 'Color codes work. Default: Ramius.',
        'faqmodules' => 'Yes: the F.A.Q. has a page of questions that the active modules add about themselves, such as the places they open and the money they move. No: that page and its link are left out, whatever the modules say. The game\'s own questions are not affected. Default: Yes.',
        'newspapername' => 'The name at the top of the news page, the realm\'s newspaper: one edition for each game day. Color codes work. At most 64 characters on one line. Blank shows the default: The Degolburg Herald.',
        // Game day
        'daysperday' => 'From 1 to 6 (the default is 4: a game day lasts 6 hours). Each player gets one new day each game day, with their forest fights, player fights and interest, and daily maintenance runs once a game day. A change takes effect at once and usually moves the game\'s date, so every player gets a new day at their next page.',
        'gameoffsetseconds' => 'Moves the moment every game day begins, from 0 to the length of one game day (21600 seconds, 6 hours, with 4 game days a day). With the default 0 and 4 game days a day, new days begin at 00:00, 06:00, 12:00 and 18:00 UTC. A change takes effect at once.',
        // Gameplay
        'turns' => 'Given at each new day. From 5 to 30 (the default is 10).',
        'dropmingold' => 'Yes: a beaten creature drops a quarter to three quarters of its gold; No: anything from none to all of it. Default: No.',
        'suicide' => 'Yes: players with enough dragon kills (next setting) may seek the strongest foes in the forest. Default: No.',
        'suicidedk' => 'Default: 10.',
        'forestgemchance' => 'For players below level 15. Modules may change the chance. From 10 to 100 (the default is 25).',
        'forestslumbonus' => 'From -50 to 200 (the default is 0). How many percent more gold and experience each foe gives after slumming: 0 pays what the foe is worth, 10 pays a tenth more and -10 a tenth less. Every foe in a group gets it, and foe levels and strength stay the same.',
        'forestslumgem' => 'From 0 to 1000 (the default is 0). Slumming finds a gem on one win in this many, for players below level 15. 0 uses the gem chance above. Modules may change the chance.',
        'forestslumevent' => 'From -100 to 100 (the default is 0). Points added to the chance of a forest event for slumming, after the rise for a long run of searches with no event; the result is kept between 0 and 100. A negative number makes events rarer.',
        'forestnormalbonus' => 'From -50 to 200 (the default is 0). How many percent more gold and experience each foe gives after the ordinary search, Look for Something to Kill: 0 pays what the foe is worth, 10 pays a tenth more and -10 a tenth less. Every foe in a group gets it, and foe levels and strength stay the same.',
        'forestnormalgem' => 'From 0 to 1000 (the default is 0). The ordinary search, Look for Something to Kill, finds a gem on one win in this many, for players below level 15. 0 uses the gem chance above. Modules may change the chance.',
        'forestnormalevent' => 'From -100 to 100 (the default is 0). Points added to the chance of a forest event for the ordinary search, Look for Something to Kill, after the rise for a long run of searches with no event; the result is kept between 0 and 100. A negative number makes events rarer.',
        'forestthrillbonus' => 'From -50 to 200 (the default is 10). How many percent more gold and experience each foe gives after thrillseeking: 0 pays what the foe is worth, 10 pays a tenth more and -10 a tenth less. Every foe in a group gets it, and foe levels and strength stay the same.',
        'forestthrillgem' => 'From 0 to 1000 (the default is 0). Thrillseeking finds a gem on one win in this many, for players below level 15. 0 uses the gem chance above. Modules may change the chance.',
        'forestthrillevent' => 'From -100 to 100 (the default is 0). Points added to the chance of a forest event for thrillseeking, after the rise for a long run of searches with no event; the result is kept between 0 and 100. A negative number makes events rarer.',
        'forestsuicidebonus' => 'From -50 to 200 (the default is 25). How many percent more gold and experience each foe gives after searching suicidally: 0 pays what the foe is worth, 10 pays a tenth more and -10 a tenth less. Every foe in a group gets it, and foe levels and strength stay the same.',
        'forestsuicidegem' => 'From 0 to 1000 (the default is 0). Searching suicidally finds a gem on one win in this many, for players below level 15. 0 uses the gem chance above. Modules may change the chance.',
        'forestsuicideevent' => 'From -100 to 100 (the default is 0). Points added to the chance of a forest event for searching suicidally, after the rise for a long run of searches with no event; the result is kept between 0 and 100. A negative number makes events rarer.',
        'disablebonuses' => 'Yes: a creature made stronger for a player with dragon kills gives more gold and experience to match. Despite the setting\'s key, Yes turns the bonus on. Default: Yes.',
        'forestexploss' => 'The share of their experience a player loses when a forest creature kills them. From 10 to 100 (the default is 10).',
        'autofight' => 'Yes: fights offer buttons that fight 5 or 10 rounds at once. Default: No.',
        'autofightfull' => 'Adds a button that fights until the end: never, always, or only in fights the player cannot run from. Needs the setting above. Default: Never.',
        'multifightdk' => 'Players with at least this many dragon kills may meet several foes at once in the forest. From 8 to 50 (the default is 10).',
        'multichance' => 'For each forest fight of a player who qualifies. From 0 to 100 (the default is 25).',
        'addexp' => 'In a group fight the extra experience grows by this much for each foe after the first. From 0 to 15 (the default is 5).',
        'instantexp' => 'Yes: in a group fight each foe\'s experience is given as it is beaten; No: all of it at the end. Default: No.',
        'maxattacks' => 'From 1 to 10 (the default is 4).',
        'allowpackofmonsters' => 'Yes: one group in six is a pack of one kind of creature. Default: Yes.',
        'multibasemin' => 'From 1 to 100 (the default is 2). A save with the smallest above the largest is refused.',
        'multibasemax' => 'From 1 to 100 (the default is 3).',
        'multislummin' => 'From 0 to 100 (the default is 0). A save with at least above at most is refused, here and in the four below.',
        'multislummax' => 'From 0 to 100 (the default is 1).',
        'multithrillmin' => 'From 0 to 100 (the default is 1).',
        'multithrillmax' => 'From 0 to 100 (the default is 2).',
        'multisuimin' => 'From 0 to 100 (the default is 2).',
        'multisuimax' => 'From 0 to 100 (the default is 4).',
        'automaster' => 'Yes: a player with enough experience for the next level who has not trained is hunted down by their master on entering the village. Default: Yes.',
        'multimaster' => 'Yes: a player may beat their next master on the same game day. Default: Yes.',
        'displaymasternews' => 'Default: Yes.',
        'specialtybonus' => 'Added at each new day to the uses of the specialty a player has chosen. From 0 to 5 (the default is 1).',
        'humanforestbonus' => 'From 1 to 3 (the default is 2). The extra forest fights every Human gets at each new day, and the number the race page tells a player who chooses to be one. Human is the game\'s own race; it is always on offer.',
        'humanminedeathchance' => 'From 0 to 100 (the default is 90). The chance in percent that a Human buried in a cave-in in the gold mine dies of it; otherwise they escape with their life and lose the rest of the day\'s forest fights. Other races have a chance of their own, set on the module that brings the race.',
        'resurrectionturns' => 'Changes the forest fights a player gets when the lord of the dead resurrects them: a number such as -6 adds or takes away that many, and a number followed by %, such as -50%, changes them by that share. Default: -6.',
        'gravefightsperday' => 'The torments a dead player can use in the graveyard, given at each new day; a resurrection does not refill them.',
        'resurrectionfavor' => 'What the overlord of death (Ramius, unless renamed) takes in favor to resurrect a dead player; a player needs that much before the offer appears. Players see the price on the graveyard page, on the favor bar and on the resurrection button. From 10 to 1000 (the default is 100).',
        'ironmanmode' => 'Off: no one is held to Ironman rules. Players choose: each player can make their character an Ironman when they sign up or later in Preferences, and can never switch it off; the only way out is to start a new character. Everyone: every character is an Ironman, the ones that exist now included. An Ironman who dies stays dead until the number of days below has passed: neither the new day nor a resurrection by the lord of the dead brings it back sooner. Put back to Off, a character keeps its Ironman flag and its mark in the lists, but a death no longer holds it: it comes back at the new day as everyone does. Default: Off.',
        'ironmanreturndays' => 'From 0 to 30 (the default is 1). How many new days a dead Ironman stays dead, counted as the player begins each one: 1 means until the next new day, 3 means three must begin first. 0 is hard mode: the character is dead for good, and the player can only start a new character. It applies only while Ironman mode is on.',
        'forestchance' => 'From 0 to 100 (the default is 15). The chance that a forest search draws a special event. It rises for a player on a long run of searches with no event (the next two settings). 0 turns forest events off, unless a search has points added to it below.',
        'foreststreakstart' => 'From 0 to 100 (the default is 10). Each player\'s forest searches since their last event are counted. Once the count passes this number, the chance of an event starts to rise; an event sets the count back to 0.',
        'foreststreakstep' => 'From 0 to 100 (the default is 3). The points the chance rises by for each search past the number above, up to 100. 0 keeps the chance fixed. A chance of 0 is never raised.',
        'villagechance' => 'From 0 to 100 (the default is 0).',
        'gravechance' => 'From 0 to 100 (the default is 0).',
        'gardenchance' => 'From 0 to 100 (the default is 0).',
        'innchance' => 'From 0 to 100 (the default is 0).',
        'innfee' => 'A room paid from the bank costs this much more: a number of gold, or a percentage of the room\'s price followed by %. Default: 5%.',
        'allowspecialswitch' => 'Yes: the barkeep offers to change a player\'s specialty. Default: Yes.',
        'bardvisits' => 'How many songs each player can hear from the bard in a day, a whole number from 0 (the bard is hoarse) up. Default: 1.',
        'bardhpgain' => 'A song can raise a player\'s hitpoints by this share of their maximum, beyond what they have: from 2 to 100 percent, in steps of 2. Default: 20.',
        'bardburphploss' => 'The share of a player\'s maximum hitpoints a burp costs them, from 2 to 100 percent, in steps of 2; they are never left below 1. Default: 10.',
        'bardstringhploss' => 'The share of a player\'s maximum hitpoints a snapped lute string costs them, from 2 to 100 percent, in steps of 2; they are never left below 1. Default: 20.',
        'bardmingold' => 'The least gold a song can leave on the ground for a player. Default: 10.',
        'bardmaxgold' => 'The most gold a song can leave on the ground for a player; never below the least. Default: 50.',
        'bardgoldloss' => 'The entertainment fee the bard slips from a purse. A player who carries less than this loses nothing. Default: 5.',
        'bardmingems' => 'The fewest gems a song can leave in the dust. Default: 1.',
        'bardmaxgems' => 'The most gems a song can leave in the dust; never below the fewest. Default: 1.',
        'pvp' => 'Yes: players can attack each other. Default: Yes.',
        'pvpday' => 'Given at each new day. From 1 to 10 (the default is 3).',
        'pvpimmunity' => 'A player with no dragon kills who has never attacked anyone is safe while they are this young and below the experience in the next setting. From 1 to 5 (the default is 5).',
        'pvpminexp' => 'Default: 1500.',
        'pvpattgain' => 'From 0.25 to 20 (the default is 10).',
        'pvpattlose' => 'From 0.25 to 20 (the default is 10).',
        'pvpdefgain' => 'From 0.25 to 20 (the default is 10).',
        'pvpdeflose' => 'From 0.25 to 20 (the default is 5).',
        'pvptimeout' => 'Nobody else can attack a player for this long after an attack on them begins.',
        'pvpminpurse' => 'The target list leaves out anyone carrying less gold than this, with a link to show them. Nobody is ever shown another player\'s gold.',
        'enablecompanions' => 'No: no companions join or fight. Default: Yes.',
        'companionsallowed' => 'Default: 1.',
        'companionslevelup' => 'Default: Yes.',
        'allowfeed' => 'Yes: the stables sell feed for a player\'s mount. Default: No.',
        'allowclans' => 'No: the village shows no clan hall and nobody can found or join a clan. Default: Yes.',
        // Economy
        'newplayerstartgold' => 'It also counts toward the gold a player starts again with after a dragon kill. Default: 50.',
        'maxrestartgold' => 'After a dragon kill a player starts again with the starting gold, and as much again for each dragon kill, up to this much; past it they get gems instead (next setting). Default: 300.',
        'maxrestartgems' => 'Default: 10.',
        'nointerest' => 'Yes: the bank neither pays interest on savings nor charges it on debt, at a new day or when a dead player is resurrected, and the new day says so. The settings below then have no effect. Default: No.',
        'fightsforinterest' => 'The bank pays interest at a new day only to a player with this many forest fights left or fewer. From 0 to 10 (the default is 4).',
        'maxinterest' => 'Each new day\'s rate is between the lowest and the highest. From 5 to 10 (the default is 10).',
        'mininterest' => 'From 0 to 5 (the default is 1). A save with the lowest above the highest is refused.',
        'maxgoldforinterest' => '0 means no limit. Default: 100000.',
        'borrowperlevel' => 'A player may borrow up to this times their level. From 5 to 200 (the default is 20).',
        'allowgoldtransfer' => 'Yes: the bank lets players send gold to each other. Default: No.',
        'transferperlevel' => 'From 5 to 100 (the default is 25).',
        'mintransferlev' => 'Players with a dragon kill may always send gold. From 1 to 5 (the default is 3).',
        'transferreceive' => 'From 0 to 5 (the default is 3).',
        'maxtransferout' => 'From 5 to 100 (the default is 25).',
        'goldtostartclan' => 'Default: 10000.',
        'gemstostartclan' => 'Default: 15.',
        'refereraward' => 'The points, spent at the Hunter\'s Lodge, a player earns when someone they referred reaches the level below (or makes a dragon kill). Default: 25.',
        'referminlevel' => 'Default: 4.',
        // Housekeeping (deletes data)
        'expirecontent' => 'Daily maintenance deletes comments, moderated comments and news older than this. While it is above 0 it also deletes debug log lines older than a tenth of it, game log lines older than a month, and stored module settings and preferences that their modules no longer declare. 0 keeps all of these. Referrer records go when not seen for this long or for a month, whichever is shorter, whatever this says. Default: 180.',
        'oldmail' => 'Daily maintenance deletes player mail, read or unread, older than this. Players see this number in their inbox.',
        'expiretrashacct' => 'Account expiry deletes an account made this many days ago that has never signed in. The sign-up page tells new players this number. 0 keeps them. Default: 1.',
        'expirenewacct' => 'Account expiry deletes an account still at level 1 with no dragon kills that has not signed in for this many days. 0 keeps them. Default: 10.',
        'expireoldacct' => 'Account expiry deletes any account that has not signed in for this many days. Five days before, it is warned by mail if it has an address. 0 keeps them. Default: 45.',
        // Languages and translation (advanced)
        'serverlanguages' => 'The languages Preferences offers, as code and name pairs (see above). Default: en,English.',
        'defaultlanguage' => 'Its choices are the list above as saved: save a new list first to choose from it. Default: English.',
        'enabletranslation' => 'No: every text is shown as written, and the translator tool and the settings below do nothing. Default: Yes.',
        'cachetranslations' => 'Yes: translations are kept in the data cache, which must be on in the configuration file. Default: No.',
        // Maintenance task 12: permacollect and tl_maxallowed are off the form (lib/configuration_descriptors.php).
    ];
}

/** A setting's help line: its help, and a bounded setting's range and why after it. */
function resurrection_game_settings_help_line(string $key, array $descriptor): string {
    $help = resurrection_game_settings_help()[$key] ?? '';
    if (!empty($descriptor['bounded'])) $help = trim(resurrection_editor_bounds_note($key, $descriptor) . ' ' . $help);
    return $help;
}

/** The stored settings as the table holds them, read without writing a default (getsetting() would). */
function resurrection_game_settings_stored(): array {
    global $settings;
    if (!is_array($settings)) loadsettings();
    return $settings;
}

/**
 * A length of time in words: "2 hours 14 minutes", "45 seconds".
 */
function resurrection_game_settings_duration(int $seconds): string {
    $seconds = max(0, $seconds);
    if ($seconds < 60) return $seconds . ' second' . ($seconds === 1 ? '' : 's');
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $parts = [];
    if ($days > 0) $parts[] = $days . ' day' . ($days === 1 ? '' : 's');
    if ($hours > 0) $parts[] = $hours . ' hour' . ($hours === 1 ? '' : 's');
    if ($minutes > 0 && $days === 0) $parts[] = $minutes . ' minute' . ($minutes === 1 ? '' : 's');
    return $parts === [] ? '0 minutes' : implode(' ', $parts);
}

/**
 * The game day at a moment, for a number of game days per real day and an offset, against the stored epoch: the game
 * time, the game date (gmdate('Y-m-d') of the game time, as is_new_day() compares it), when that game day began and when
 * the next one begins (real UNIX times), and a game day's real length in seconds. lib/datetime.php's convertgametime(),
 * without its getsetting() reads, so a value not yet saved can be tried.
 * @return array{time: int, date: string, began: int, next: int, length: int}
 */
function resurrection_game_settings_day(int $days, int $offset, int $now): array {
    $stored = resurrection_game_settings_stored();
    $epoch = strtotime((string)($stored['game_epoch'] ?? gmdate('Y-m-d 00:00:00 O', strtotime('-30 days', $now))));
    $days = max(1, $days);
    $game = ($now - $offset - (int)$epoch) * $days;
    $start = (int)(floor($game / 86400) * 86400);
    return ['time' => $game, 'date' => gmdate('Y-m-d', $game), 'began' => $now - (int)floor(($game - $start) / $days),
        'next' => $now + (int)ceil(($start + 86400 - $game) / $days), 'length' => intdiv(86400, $days)];
}

/** A read-only line the layout declares ("viewonly"): the game day's times. */
function resurrection_game_settings_viewonly(string $key): string {
    $stored = resurrection_game_settings_stored();
    $now = time();
    $days = filter_var($stored['daysperday'] ?? 4, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 6]]) ?: 4;
    $day = resurrection_game_settings_day($days, (int)($stored['gameoffsetseconds'] ?? 0), $now);
    return match ($key) {
        'dayduration' => resurrection_game_settings_duration($day['length']),
        'curgametime' => gmdate('g:i a', $day['time']) . ' on game day ' . $day['date'],
        'curservertime' => gmdate('Y-m-d H:i:s', $now) . ' UTC',
        'lastnewday' => gmdate('Y-m-d H:i', $day['began']) . ' UTC, ' . resurrection_game_settings_duration($now - $day['began']) . ' ago',
        'nextnewday' => gmdate('Y-m-d H:i', $day['next']) . ' UTC, in ' . resurrection_game_settings_duration($day['next'] - $now),
        default => '',
    };
}

/**
 * The setup checklist (Maintenance task 11): each line read only from what the game already stores, with no outgoing
 * connection and no secret shown. Each says passing or needs attention, why in one line, and links its setting or page.
 * @return list<array{title: string, ok: bool, reason: string, label: string, href: string}>
 */
function resurrection_game_settings_checklist(?int $now = null): array {
    require_once __DIR__ . '/server_url.php';
    require_once __DIR__ . '/source_link.php';
    require_once __DIR__ . '/account_mail.php';
    require_once __DIR__ . '/update_check.php';
    require_once __DIR__ . '/../src/Http/SecurityHeaders.php';
    $now ??= time();
    $stored = resurrection_game_settings_stored();
    $lines = [];

    $raw = (string)($stored['serverurl'] ?? '');
    $url = resurrection_valid_server_url($raw);
    $lines[] = ['title' => 'The game address is https', 'ok' => $url !== null && strncasecmp($url, 'https://', 8) === 0,
        'reason' => match (true) {
            !isset($stored['serverurl']) || $raw === '' => 'No game address is set, so mail can hold no link to the game.',
            $url === null => 'The game address is not a valid address, so mail can hold no link to the game.',
            strncasecmp($url, 'https://', 8) !== 0 => 'It is ' . $url . ': account mail needs an https:// address, and every link in mail would use this one.',
            default => 'It is ' . $url . ', and every link in mail uses it.',
        }, 'label' => 'Set the game address', 'href' => '#rz-set-serverurl'];

    $sender = (string)($stored['gameadminemail'] ?? '');
    $default = in_array(strtolower($sender), RESURRECTION_ACCOUNT_MAIL_DEFAULT_SENDERS, true);
    $valid = resurrection_mail_address_valid($sender);
    $lines[] = ['title' => 'The sender address is your own', 'ok' => $valid && !$default,
        'reason' => match (true) {
            $sender === '' => 'No sender address is set, so mail from the game has no valid From address.',
            $default => 'It is still the shipped default, ' . $sender . ': account mail refuses it, and mail from it is likely refused or lost.',
            !$valid => 'It is not a valid address, so account mail refuses it.',
            default => 'Mail from the game is sent from ' . $sender . '.',
        }, 'label' => 'Set the sender address', 'href' => '#rz-set-gameadminemail'];

    // The last maintenance attempt as daily maintenance records it (time in UTC, path, result), checked as
    // resurrection_maintenance_last_run() checks it, from the stored row: reading it writes nothing, and this page
    // includes nothing that runs maintenance or the update check.
    $words = ['complete' => 'complete', 'already-complete' => 'already done for that game day', 'locked' => 'skipped, because another run or an upgrade held the lock', 'failed' => 'failed (see the PHP error log)'];
    $run = json_decode((string)($stored['maintenance_last_run'] ?? ''), true);
    $run = is_array($run) && is_string($run['time'] ?? null) && in_array($run['path'] ?? null, ['cli', 'web'], true)
        && is_string($run['result'] ?? null) && isset($words[$run['result']]) ? $run : null;
    $when = $run === null ? false : strtotime($run['time'] . ' UTC');
    $lines[] = ['title' => 'Daily maintenance ran recently', 'ok' => $run !== null && $when !== false && $run['result'] !== 'failed' && $now - $when < RESURRECTION_GAME_SETTINGS_MAINTENANCE_RECENT,
        'reason' => match (true) {
            $run === null || $when === false => 'Daily maintenance has not run yet: run cron.php on a schedule, or turn on web maintenance.',
            $run['result'] === 'failed' => 'The last run, at ' . $run['time'] . ' UTC, failed (see the PHP error log).',
            $now - $when >= RESURRECTION_GAME_SETTINGS_MAINTENANCE_RECENT => 'The last run was at ' . $run['time'] . ' UTC, more than a day ago: check its schedule.',
            default => 'The last run, at ' . $run['time'] . ' UTC, was ' . $words[$run['result']] . '.',
        }, 'label' => 'Open Web maintenance', 'href' => 'staff/configuration.php?op=webcron'];

    $mode = \Resurrection\Http\SecurityHeaders::mode($stored['csp_mode'] ?? \Resurrection\Http\SecurityHeaders::DEFAULT_MODE);
    $lines[] = ['title' => 'The Content Security Policy is enforced', 'ok' => $mode === 'enforce',
        'reason' => match ($mode) {
            'enforce' => 'Browsers run only the game\'s own script and style files.',
            'report-only' => 'It is Report only: browsers block nothing and only report what Enforce would block.',
            default => 'It is Off: pages send no policy.',
        }, 'label' => 'Change the policy', 'href' => '#rz-set-csp_mode'];

    $source = isset($stored['sourceurl']) ? resurrection_valid_source_url((string)$stored['sourceurl']) : null;
    $lines[] = ['title' => 'The source code address is set', 'ok' => $source !== null,
        'reason' => match (true) {
            $source === null => 'It is not set, or not an http or https address, so the footer\'s source link opens the project\'s own source.',
            $source === RESURRECTION_SOURCE_URL => 'The footer\'s source link opens the project\'s own source: right while you run the game unchanged.',
            default => 'The footer\'s source link opens ' . $source . '.',
        }, 'label' => 'Set the source code address', 'href' => '#rz-set-sourceurl'];

    $switch = resurrection_account_mail_switch();
    $blockers = $switch ? resurrection_account_mail_blockers() : [];
    $why = ['serverurl' => 'the game address is not https', 'sender' => 'the sender address is the default or not valid',
        'no-proof' => 'no test mail has been confirmed', 'stale-proof' => 'the test mail was confirmed for another game or sender address'];
    $proof = $switch ? resurrection_account_mail_proof() : null;
    $lines[] = ['title' => 'Account mail is off, or on with a confirmed test mail', 'ok' => $blockers === [],
        'reason' => match (true) {
            !$switch => 'Off: password recovery and address checks by mail are not offered.',
            $blockers !== [] => 'Switched on but stopped: ' . implode('; ', array_map(static fn (string $b): string => $why[$b] ?? $b, $blockers)) . '.',
            default => 'On, with a test mail confirmed' . ($proof !== null ? ' on ' . $proof['time'] . ' UTC' : '') . '.',
        }, 'label' => 'Open Account mail', 'href' => 'staff/configuration.php?op=accountmail'];

    $enabled = resurrection_update_check_enabled();
    $last = resurrection_update_check_last();
    $newer = $last !== null && $last['result'] === 'ok' && $last['latest'] !== null && \Resurrection\Version::compare((string)$last['latest'], \Resurrection\Version::CURRENT) > 0;
    $lines[] = ['title' => 'The update check is on', 'ok' => $enabled && ($last === null || $last['result'] === 'ok'),
        'reason' => match (true) {
            !$enabled => 'It is off: this server does not ask for new releases, so a fix can go unnoticed.',
            $last === null => 'No check has run yet: the first comes with daily maintenance.',
            $last['result'] !== 'ok' => 'The last check, at ' . $last['time'] . ' UTC, failed: ' . $last['reason'] . '.',
            $newer => 'The last check, at ' . $last['time'] . ' UTC, found ' . \Resurrection\Version::NAME . ' ' . $last['latest'] . ', newer than this server (see Updates).',
            default => 'The last check, at ' . $last['time'] . ' UTC, found this server up to date.',
        }, 'label' => 'Change the update check', 'href' => '#rz-set-update_check'];
    return $lines;
}

/** A value as the page shows it in a change: a choice's words, "(empty)" for nothing. */
function resurrection_game_settings_display(array $descriptor, string $value): string {
    if ($descriptor['type'] === 'bool') return $value === '1' ? 'Yes' : 'No';
    if ($descriptor['type'] === 'enum') return (string)($descriptor['options'][$value] ?? $value);
    return $value === '' ? '(empty)' : $value;
}

/** Whether a setting's control is a text box of several lines (a text longer than a line takes). */
function resurrection_game_settings_textbox(array $descriptor): bool {
    return $descriptor['type'] === 'string' && !isset($descriptor['chars']) && ($descriptor['length'] ?? 255) > 255;
}

/**
 * Why the value the form shows for a setting is not one a save could store (Maintenance task 12), or null: a choice
 * that is not one of the options, a number outside its range or not a number, a name longer than a stored location
 * holds, or text longer than the setting takes. The form shows such a value as it is, marked beside the label with a line
 * after the help, and a save keeps it unless the operator changes it.
 * @return array{0: string, 1: string}|null [the mark, the line]
 */
function resurrection_game_settings_problem(array $descriptor, string $value): ?array {
    if (!empty($descriptor['oneline']) && preg_match('/\p{Cc}/u', $value) !== 0) {
        return ['Not a valid value', 'The stored name holds a line break or another control character. It is kept until you save another.'];
    }
    if (isset($descriptor['chars']) && mb_strlen($value, 'UTF-8') > $descriptor['chars']) {
        return ['Too long', 'The stored name is longer than the ' . $descriptor['chars'] . ' characters ' . (!empty($descriptor['oneline']) ? 'this setting takes' : 'a stored location holds') . '. It is kept until you save another.'];
    }
    try {
        \Resurrection\Http\SettingDescriptor::value($descriptor, $value);
        return null;
    } catch (InvalidArgumentException) {
    }
    return match (true) {
        $descriptor['type'] === 'enum' => ['Not a valid choice', 'The stored value is not one of the choices. It is kept until you pick one.'],
        in_array($descriptor['type'], ['int', 'range', 'floatrange'], true) && preg_match('/\A-?[0-9]+(?:\.[0-9]+)?\z/', $value) === 1
            => ['Outside the range', 'The stored value is outside the range. It is kept until you save another.'],
        $descriptor['type'] === 'string' && strlen($value) > $descriptor['length'] => ['Too long', 'The stored text is longer than this setting takes. It is kept until you save another.'],
        default => ['Not a valid value', 'The stored value is not one this setting takes. It is kept until you save another.'],
    };
}

/**
 * The form control for a setting, its value escaped, labelled by the row and described by its help. $shown is the value
 * the game uses when the page shows another one (a refused or cancelled save's): the save bar counts it as a change.
 * A shown value that is not one the setting takes ($problem) is kept as it is: a choice that is not offered is an option
 * of its own, and a number goes in a plain field, which a browser sends back whatever it holds (a number field would
 * refuse to send the form).
 */
function resurrection_game_settings_control(string $key, array $descriptor, string $value, string $described, ?string $shown = null, bool $problem = false, bool $invalid = false): string {
    $h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $id = 'rz-set-' . $key;
    $common = ' id="' . $h($id) . '" aria-describedby="' . $h($described) . '"' . ($invalid ? ' aria-invalid="true"' : '')
        . ($shown !== null && $shown !== $value ? ' data-rz-stored="' . str_replace(["\r", "\n"], ['&#13;', '&#10;'], $h($shown)) . '"' : '');
    if (in_array($descriptor['type'], ['bool', 'enum'], true)) {
        $options = $descriptor['type'] === 'bool' ? ['0' => 'No', '1' => 'Yes'] : $descriptor['options'];
        $html = '<select name="' . $h($key) . '"' . $common . '>';
        $stored = $shown ?? $value;
        if (!array_key_exists($stored, $options)) {
            $html .= '<option value="' . $h($stored) . '"' . ($stored === $value ? ' selected' : '') . '>' . $h($stored === '' ? '(empty)' : $stored) . ' (not a valid choice)</option>';
        }
        foreach ($options as $option => $label) {
            $html .= '<option value="' . $h($option) . '"' . ((string)$option === $value ? ' selected' : '') . '>' . $h($label) . '</option>';
        }
        return $html . '</select>';
    }
    if (resurrection_game_settings_textbox($descriptor)) {
        // A long text keeps its new lines; the first one after the tag would be dropped by the parser, so one is added.
        return '<textarea name="' . $h($key) . '"' . $common . ' rows="4">' . "\n" . $h($value) . '</textarea>';
    }
    $number = '';
    if ($problem) {
        // Shown as stored, in a plain field.
    } elseif (in_array($descriptor['type'], ['int', 'range'], true)) {
        $number = ' type="number" inputmode="numeric" step="1"';
        if ($descriptor['type'] === 'range' || !empty($descriptor['bounded'])) $number .= ' min="' . $h((string)(int)$descriptor['min']) . '" max="' . $h((string)(int)$descriptor['max']) . '"';
    } elseif ($descriptor['type'] === 'floatrange') {
        $number = ' type="number" inputmode="decimal" step="any" min="' . $h((string)$descriptor['min']) . '" max="' . $h((string)$descriptor['max']) . '"';
    }
    if (isset($descriptor['chars'])) $number .= ' maxlength="' . (int)$descriptor['chars'] . '"';
    return '<input name="' . $h($key) . '" value="' . $h($value) . '"' . $common . $number . '>';
}

/**
 * The page's body (Maintenance task 11): the links to the other settings pages, the setup checklist beside the update
 * check's status, the find box and the group list, then the form: the ten groups, each a details element with its
 * heading, its notes and its settings, a Save at the end of each group and of the form, and the save bar. The form posts
 * the same keys to the same service as before; with JavaScript off every group is open and every setting shown.
 *
 * @param array<int|string, mixed> $layout
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $shown the values the game uses (resurrection_game_settings_shown())
 * @param string $context the form's intent (resurrection_game_settings_remember())
 * @param array<string, string> $pending a refused or cancelled save's changes, shown in place of those values
 * @param list<string> $marked the settings a refused save was refused for (Maintenance task 14): each is marked "Not
 *   saved" beside its label, with the refusal's line under its help, and its control is marked invalid
 */
function resurrection_game_settings_render(string $url, array $layout, array $schema, array $shown, string $context, string $notice = '', ?string $refused = null, array $pending = [], array $marked = []): void {
    $h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $groups = resurrection_game_settings_groups();
    $locked = resurrection_editor_locked($layout);
    $checklist = resurrection_game_settings_checklist();
    // A setting whose checklist line needs attention says so beside its label, in words.
    $attention = [];
    foreach ($checklist as $line) {
        if (!$line['ok'] && str_starts_with($line['href'], '#rz-set-')) $attention[substr($line['href'], 8)] = true;
    }
    addnav('', $url);
    foreach (['staff/configuration.php?op=accountmail', 'staff/configuration.php?op=webcron'] as $page) addnav('', $page);
    $count = count($schema) + count($locked);
    rawoutput('<div class="rz-settings" data-rz-settings>');
    if ($refused !== null) rawoutput('<p class="rz-setting-refused" role="alert">' . $h($refused) . '</p>');
    if ($notice !== '') rawoutput('<p class="rz-settings-notice" role="status">' . $h($notice) . '</p>');
    rawoutput('<p class="rz-settings-lead">' . $count . ' settings in ' . count($groups) . ' groups, by what you want to do. A setting marked Asks first shows what a change will do before anything is saved.</p>');

    // Maintenance task 11 (DO 15): the other settings pages, at the top, where none of them hides in a side list. The
    // modules' settings pages are one list, This page's closed "Module settings (N)" (maintenance task 17: the body's own
    // list beside it is gone).
    rawoutput('<nav class="rz-settings-pages" aria-label="Other settings pages"><ul>'
        . '<li><a href="staff/configuration.php?op=accountmail">Account mail</a></li>'
        . '<li><a href="staff/configuration.php?op=webcron">Web maintenance</a></li></ul></nav>');

    // The setup checklist, with the update check's status (Maintenance task 7) beside it.
    rawoutput('<div class="rz-settings-top"><section class="rz-settings-setup" aria-labelledby="rz-settings-setup-title">'
        . '<h2 id="rz-settings-setup-title">Setup checklist</h2><ul class="rz-settings-checks">');
    foreach ($checklist as $line) {
        if (!str_starts_with($line['href'], '#')) addnav('', $line['href']);
        rawoutput('<li class="rz-settings-check ' . ($line['ok'] ? 'rz-settings-check-ok' : 'rz-settings-check-attention') . '">'
            . '<span class="rz-settings-check-word">' . ($line['ok'] ? 'Passing' : 'Needs attention') . '</span> '
            . '<span class="rz-settings-check-text"><strong>' . $h($line['title']) . '.</strong> ' . $h($line['reason'])
            . ' <a href="' . $h($line['href']) . '">' . $h($line['label']) . '</a></span></li>');
    }
    rawoutput('</ul></section>');
    require_once __DIR__ . '/update_check.php';
    resurrection_update_status_render();
    rawoutput('</div>');

    // The find box and the save bar need the script (assets/ui/showform.js), which shows them.
    rawoutput('<div class="rz-settings-find" data-rz-settings-find hidden><label for="rz-settings-find">Find a setting</label>'
        . '<input type="search" id="rz-settings-find" autocomplete="off" spellcheck="false" placeholder="Try mail, delete or day" aria-describedby="rz-settings-find-help">'
        . '<p class="rz-settings-find-help" id="rz-settings-find-help">Searches every setting\'s label, help and key.</p>'
        . '<p class="rz-settings-nomatch" data-rz-settings-nomatch role="status" hidden>No settings match.</p></div>');
    rawoutput('<nav class="rz-settings-toc" aria-label="Setting groups"><ol>');
    foreach ($groups as $title => [$anchor]) {
        // On a phone the list is short: a title's words in brackets are left out there.
        $short = preg_replace('/ \(([^)]*)\)\z/', '', $title);
        rawoutput('<li><a href="#rz-group-' . $h($anchor) . '">' . $h($short) . ($short !== $title ? '<span class="rz-settings-toc-extra">&#160;' . $h(substr($title, strlen($short) + 1)) . '</span>' : '') . '</a></li>');
    }
    rawoutput('</ol></nav>');

    rawoutput('<form method="POST" data-rz-settings-form action="' . $h($url) . '">' . resurrection_action_fields('settings-core', $context));
    $open = false; $sub = false;
    $close = static function () use (&$open, &$sub): string {
        $html = $sub ? '</section>' : '';
        $sub = false;
        if ($open) $html .= '<p class="rz-settings-group-save"><button class="button">Save</button></p></div></details>';
        $open = false;
        return $html;
    };
    foreach ($layout as $key => $declaration) {
        if (is_array($declaration)) $declaration = $declaration[0] ?? '';
        $declaration = (string)$declaration;
        if (!is_string($key)) {
            $parts = array_map('trim', explode(',', $declaration));
            if (($parts[1] ?? '') === 'title' && isset($groups[$parts[0]])) {
                [$anchor, $summary] = $groups[$parts[0]];
                rawoutput($close() . '<details class="rz-settings-group" id="rz-group-' . $h($anchor) . '" open>'
                    . '<summary><h2 class="rz-settings-group-title">' . $h($parts[0]) . '</h2><span class="rz-settings-group-summary">' . $h($summary) . '</span></summary>'
                    . '<div class="rz-settings-group-body">');
                $open = true;
            } elseif (($parts[1] ?? '') === 'subtitle') {
                rawoutput(($sub ? '</section>' : '') . '<section class="rz-settings-sub"><h3 class="rz-settings-subtitle">' . $h($parts[0]) . '</h3>');
                $sub = true;
            } elseif (str_ends_with($declaration, ',note')) {
                rawoutput('<p class="rz-settings-note">' . $h(substr($declaration, 0, -5)) . '</p>');
            }
            continue;
        }
        $parts = array_map('trim', explode(',', explode('|', $declaration, 2)[0]));
        if (($parts[1] ?? '') === 'viewonly') {
            rawoutput('<div class="rz-set rz-set-view"><div class="rz-set-text"><span class="rz-set-label">' . $h($parts[0]) . '</span>'
                . '<p class="rz-set-key"><code>' . $h($key) . '</code></p></div><div class="rz-set-control"><output class="rz-set-value">'
                . $h(resurrection_game_settings_viewonly($key)) . '</output></div></div>');
            continue;
        }
        if (isset($locked[$key])) {
            // Phase 6 task 7: held at one value. The control is disabled and has no name, so a browser never sends it;
            // the line says why, and links the page that unlocks it.
            require_once __DIR__ . '/source_link.php';
            $held = resurrection_locked_settings()[$key];
            $reason = $h(resurrection_editor_locked_reason($key));
            if ($key === 'requirevalidemail') $reason .= ' <a href="staff/configuration.php?op=accountmail">Open the Account mail page</a>.';
            if (($doc = resurrection_editor_locked_doc($key)) !== null) $reason .= ' See ' . resurrection_doc_link(...$doc) . '.';
            rawoutput('<div class="rz-set rz-set-locked" id="rz-row-' . $h($key) . '"><div class="rz-set-text"><label class="rz-set-label" for="rz-set-' . $h($key) . '">' . $h($locked[$key]) . '</label>'
                . '<p class="rz-set-help" id="rz-help-' . $h($key) . '">' . $reason . '</p><p class="rz-set-key"><code>' . $h($key) . '</code></p></div>'
                . '<div class="rz-set-control"><select id="rz-set-' . $h($key) . '" disabled aria-describedby="rz-help-' . $h($key) . '"><option selected>' . ($held === '1' ? 'Yes' : 'No') . '</option></select>'
                . '<span class="rz-set-state">Locked</span></div></div>');
            continue;
        }
        if (!isset($schema[$key], $shown[$key])) continue;
        $descriptor = $schema[$key];
        $value = $pending[$key] ?? $shown[$key];
        // Maintenance task 12: a stored value the setting cannot take is shown as it is, and marked.
        $problem = resurrection_game_settings_problem($descriptor, $shown[$key]);
        $asks = in_array($key, RESURRECTION_CONFIRM_SETTINGS, true);
        $refusedhere = $refused !== null && in_array($key, $marked, true);
        $described = 'rz-help-' . $key . ($asks ? ' rz-asks-' . $key : '') . ($refusedhere ? ' rz-refused-' . $key : '');
        // Maintenance task 17: a row marked Not saved has the Unsaved row's layout (.rz-set-marked beside .rz-set-changed),
        // whether or not its own value changed; before, a refused setting the operator had not changed sat on the border.
        rawoutput('<div class="rz-set' . ($refusedhere ? ' rz-set-marked' : '') . '" id="rz-row-' . $h($key) . '"><div class="rz-set-text"><label class="rz-set-label" for="rz-set-' . $h($key) . '">' . $h($descriptor['label']) . '</label>'
            . ($asks ? ' <span class="rz-set-asks" id="rz-asks-' . $h($key) . '">Asks first<span class="rz-sr">: a change shows what it will do before it is saved</span></span>' : '')
            . (isset($attention[$key]) ? ' <span class="rz-set-attention">Needs attention</span>' : '')
            . ($problem !== null ? ' <span class="rz-set-attention">' . $h($problem[0]) . '</span>' : '')
            . ($refusedhere ? ' <span class="rz-set-attention rz-set-notsaved">Not saved</span>' : '')
            . '<p class="rz-set-help" id="rz-help-' . $h($key) . '">' . $h(trim(resurrection_game_settings_help_line($key, $descriptor) . ($problem !== null ? ' ' . $problem[1] : ''))) . '</p>'
            . ($refusedhere ? '<p class="rz-set-refused" id="rz-refused-' . $h($key) . '">' . $h((string)$refused) . '</p>' : '')
            . '<p class="rz-set-key"><code>' . $h($key) . '</code></p></div>'
            . '<div class="rz-set-control">' . resurrection_game_settings_control($key, $descriptor, $value, $described, $shown[$key], $problem !== null, $refusedhere) . '</div></div>');
    }
    rawoutput($close());
    rawoutput('<p class="rz-settings-save"><button class="button">Save</button></p>'
        . '<div class="rz-savebar" data-rz-savebar hidden><p class="rz-savebar-count" data-rz-savebar-count aria-live="polite">No unsaved changes</p>'
        . '<button type="button" class="button" data-rz-savebar-discard>Discard</button><button class="button">Save</button></div>');
    rawoutput('</form></div>' . resurrection_form_script());
}

/**
 * Game Settings' settings as the layout declares them (Maintenance task 12), each with the default the game's own code
 * reads it with (resurrection_core_defaults()), so that a setting with no stored row shows the value the game uses; the
 * village's and the inn's names hold at most RESURRECTION_LOCATION_LENGTH characters, and the sender name for game mail
 * (Maintenance task 19) at most RESURRECTION_MAIL_FROM_NAME_LENGTH, on one line.
 * @param array<int|string, mixed> $layout
 * @return array<string, array<string, mixed>>
 */
function resurrection_game_settings_schema(array $layout): array {
    $schema = \Resurrection\Http\SettingDescriptor::declare($layout);
    foreach (resurrection_core_defaults() as $key => $default) {
        if (isset($schema[$key])) $schema[$key]['default'] = $default;
    }
    foreach (['villagename', 'innname'] as $key) {
        if (isset($schema[$key])) $schema[$key]['chars'] = RESURRECTION_LOCATION_LENGTH;
    }
    // Maintenance task 19: the sender name, one line of at most RESURRECTION_MAIL_FROM_NAME_LENGTH characters.
    if (isset($schema['mailfromname'])) {
        $schema['mailfromname'] = ['chars' => RESURRECTION_MAIL_FROM_NAME_LENGTH, 'oneline' => true, 'length' => 4 * RESURRECTION_MAIL_FROM_NAME_LENGTH] + $schema['mailfromname'];
    }
    // Maintenance task 44: the newspaper's name, one line of at most as many characters.
    if (isset($schema['newspapername'])) {
        $schema['newspapername'] = ['chars' => RESURRECTION_MAIL_FROM_NAME_LENGTH, 'oneline' => true, 'length' => 4 * RESURRECTION_MAIL_FROM_NAME_LENGTH] + $schema['newspapername'];
    }
    return $schema;
}

/**
 * A setting's value as the form shows it and the game acts on it: the stored value, or the default the game reads when
 * none is stored; a yes or no setting is Yes for any value the game reads as true ("1"), and No for the rest ("0").
 */
function resurrection_game_settings_effective(array $descriptor, ?string $stored): string {
    $value = $stored ?? (string)$descriptor['default'];
    if ($descriptor['type'] === 'bool') return $value === '' || $value === '0' ? '0' : '1';
    return $value;
}

/**
 * The value the form shows for each setting, from the stored rows (resurrection_settings_values()).
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $stored
 * @return array<string, string>
 */
function resurrection_game_settings_shown(array $schema, array $stored): array {
    $shown = [];
    foreach ($schema as $key => $descriptor) {
        $shown[$key] = resurrection_game_settings_effective($descriptor, isset($stored[$key]) ? (string)$stored[$key] : null);
    }
    return $shown;
}

/** The form's intent: the settings it declares and the values it shows. */
function resurrection_game_settings_context(array $schema, array $shown): string {
    $contract = [];
    foreach ($schema as $key => $descriptor) {
        unset($descriptor['label']);
        if (isset($descriptor['options'])) $descriptor['options'] = array_keys($descriptor['options']);
        $contract[$key] = $descriptor;
    }
    ksort($contract);
    ksort($shown);
    return hash('sha256', json_encode(['game-settings', $contract, $shown], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * Keeps what the form about to be drawn shows, for its save (Maintenance task 12): the values go in the session, and the
 * form's one-use token is bound to them. Drawing the form again replaces both, so only the newest form can be saved.
 */
function resurrection_game_settings_remember(array $schema, array $shown): string {
    $_SESSION['game_settings_snapshot'] = $shown;
    return resurrection_game_settings_context($schema, $shown);
}

/** What the form last drawn in this session showed, or [] when none was. */
function resurrection_game_settings_snapshot(): array {
    $shown = $_SESSION['game_settings_snapshot'] ?? null;
    return is_array($shown) ? $shown : [];
}

/**
 * Whether a value sent is the one the form showed (Maintenance task 12): exactly, or as a browser sends that value
 * back: a text box sends its lines with CR LF whatever they were, and a one-line field drops line breaks.
 */
function resurrection_game_settings_same(array $descriptor, string $sent, string $shown): bool {
    if ($sent === $shown) return true;
    if (resurrection_game_settings_textbox($descriptor)) {
        $lines = static fn (string $text): string => str_replace(["\r\n", "\r"], "\n", $text);
        return $lines($sent) === $lines($shown);
    }
    if (in_array($descriptor['type'], ['bool', 'enum'], true)) return false;
    return $sent === str_replace(["\r", "\n"], '', $shown);
}

/**
 * The settings a submission changes from what the form showed: key => the value sent, in the form's order. A value sent
 * as the form showed it is no change, whatever is stored now, so a save never writes a value nobody touched.
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $shown
 * @param array<array-key, mixed> $input
 * @return array<string, string>
 * @throws InvalidArgumentException a field that is not one of the form's settings, or none at all (as 1.1.2's form)
 */
function resurrection_game_settings_submitted(array $schema, array $shown, array $input): array {
    unset($input['csrf_token'], $input['action_token']);
    if ($input === []) throw new InvalidArgumentException('Empty mutation.');
    $sent = [];
    foreach ($input as $key => $value) {
        if (!is_string($key) || !isset($schema[$key]) || !array_key_exists($key, $shown)) throw new InvalidArgumentException('Undeclared setting.');
        if (!is_string($value)) throw new InvalidArgumentException('Invalid setting value.');
        $sent[$key] = $value;
    }
    $changes = [];
    foreach ($schema as $key => $descriptor) {
        if (isset($sent[$key]) && !resurrection_game_settings_same($descriptor, $sent[$key], (string)$shown[$key])) $changes[$key] = $sent[$key];
    }
    return $changes;
}

/**
 * Why a change cannot be saved, in one line for the top of the form, or null (Maintenance task 12). In the form's order:
 * a bounded number outside its range (Phase 6 task 8), a village or inn name longer than a stored location holds, a
 * game address the game cannot build mail links from, or (Maintenance task 19) a sender name for game mail that holds a
 * line break or other control character or is longer than RESURRECTION_MAIL_FROM_NAME_LENGTH characters. The form then
 * shows the values sent, the refused setting marked (Maintenance task 14; until then the settings as they are stored).
 * Any other value the declaration refuses (a choice not offered, a word where a number goes) is refused as a malformed
 * save is, with the plain 400 configuration.php gives.
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $changes
 */
function resurrection_game_settings_refusal(array $schema, array $changes): ?string {
    require_once __DIR__ . '/server_url.php';
    foreach ($changes as $key => $value) {
        $descriptor = $schema[$key];
        // Maintenance task 19: the sender name for game mail is one line (no control character, invalid UTF-8 neither) of
        // at most RESURRECTION_MAIL_FROM_NAME_LENGTH characters; checked first, so that every such name is refused here.
        if (!empty($descriptor['oneline'])) {
            if (preg_match('/\p{Cc}/u', $value) !== 0) {
                return 'Not saved: "' . $descriptor['label'] . '" must be one line of text, with no line break or other control character. Nothing was changed.';
            }
            if (mb_strlen($value, 'UTF-8') > $descriptor['chars']) {
                return 'Not saved: "' . $descriptor['label'] . '" can be at most ' . $descriptor['chars'] . ' characters long, and "' . $value . '" has ' . mb_strlen($value, 'UTF-8') . '. Nothing was changed.';
            }
        }
        try {
            \Resurrection\Http\SettingDescriptor::value($descriptor, $value);
        } catch (InvalidArgumentException $error) {
            if ($error->getCode() === \Resurrection\Http\SettingDescriptor::OUT_OF_BOUNDS) return $error->getMessage();
            throw new InvalidArgumentException('Invalid declared field: ' . $key, $error->getCode(), $error);
        }
        if (isset($descriptor['chars']) && mb_strlen($value, 'UTF-8') > $descriptor['chars']) {
            return 'Not saved: "' . $descriptor['label'] . '" can be at most ' . $descriptor['chars'] . ' characters long, all a stored location holds, and "'
                . $value . '" has ' . mb_strlen($value, 'UTF-8') . '. Nothing was changed.';
        }
        if ($key === 'serverurl' && resurrection_valid_server_url($value) === null) {
            return 'Not saved: "' . $descriptor['label'] . '" must be an address the game can build the links in its mail from: the full address players use, starting with https:// or http://, such as https://game.example.org/. Nothing was changed.';
        }
    }
    return null;
}

/**
 * A smallest value that a save would put above its largest, named in one line with both values, or null (Maintenance
 * task 12; until then the plain 400 page). Only a pair one of whose settings changes is checked, so a reversed pair nobody
 * touched never stops a save. The form then shows the values sent, as Cancel does.
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $values what the changes are made against: what the form showed, or what is stored now
 * @param array<string, string> $changes
 */
function resurrection_game_settings_reversed(array $schema, array $values, array $changes): ?string {
    $state = array_replace($values, $changes);
    foreach (resurrection_settings_pairs('core') as [$low, $high]) {
        if (!isset($schema[$low], $schema[$high], $state[$low], $state[$high])) continue;
        if (!array_key_exists($low, $changes) && !array_key_exists($high, $changes)) continue;
        if ((float)$state[$low] > (float)$state[$high]) {
            return 'Not saved: "' . $schema[$low]['label'] . '" (' . $state[$low] . ') must not be above "' . $schema[$high]['label'] . '" (' . $state[$high] . '). Nothing was changed.';
        }
    }
    return null;
}

/**
 * The settings a refused save is refused for (Maintenance task 14), to mark on the form: the first change
 * resurrection_game_settings_refusal() refuses, or else both settings of the pair resurrection_game_settings_reversed()
 * names. [] when neither refuses the save.
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $values what the changes are made against
 * @param array<string, string> $changes
 * @return list<string>
 */
function resurrection_game_settings_refused_keys(array $schema, array $values, array $changes): array {
    foreach ($changes as $key => $value) {
        if (resurrection_game_settings_refusal($schema, [$key => $value]) !== null) return [$key];
    }
    $state = array_replace($values, $changes);
    foreach (resurrection_settings_pairs('core') as [$low, $high]) {
        if (!isset($schema[$low], $schema[$high], $state[$low], $state[$high])) continue;
        if (!array_key_exists($low, $changes) && !array_key_exists($high, $changes)) continue;
        if ((float)$state[$low] > (float)$state[$high]) return [$low, $high];
    }
    return [];
}

/**
 * The settings marked Asks first that a save changes, in RESURRECTION_CONFIRM_SETTINGS' order.
 * @param array<string, string> $changes
 * @return list<string>
 */
function resurrection_game_settings_asks(array $changes): array {
    return array_values(array_filter(RESURRECTION_CONFIRM_SETTINGS, static fn (string $key): bool => array_key_exists($key, $changes)));
}

/** The intent a confirmation is bound to: the form the save was made from, and exactly the changes it makes. */
function resurrection_game_settings_confirm_context(string $context, array $changes): string {
    ksort($changes, SORT_STRING);
    return hash('sha256', json_encode(['game-settings-confirm', $context, $changes], JSON_THROW_ON_ERROR));
}

/** A count from the database (read only). */
function resurrection_game_settings_count(string $sql, array $parameters = []): int {
    $rows = db_query($sql, true, $parameters);
    return (int)($rows[0]['n'] ?? 0);
}

/**
 * What each dangerous change will do, in plain words, with counts where they are cheap and read only.
 * @param array<string, string> $before the values the form showed
 * @param array<string, string> $after those values with the save's changes
 * @param list<string> $asks the dangerous settings that change
 * @return array<string, list<string>> key => its lines
 */
function resurrection_game_settings_effects(array $schema, array $before, array $after, array $asks, ?int $now = null): array {
    $now ??= time();
    $value = static fn (array $state, string $key): string => (string)($state[$key] ?? $schema[$key]['default'] ?? '');
    $plural = static fn (int $n, string $one, string $many): string => number_format($n) . ' ' . ($n === 1 ? $one : $many);
    $effects = [];
    foreach ($asks as $key) {
        $old = $value($before, $key); $new = $value($after, $key);
        $lines = [];
        switch ($key) {
            case 'csp_mode':
                $lines[] = match (\Resurrection\Http\SecurityHeaders::mode($new)) {
                    'enforce' => 'Every page will send the Content Security Policy: browsers run only the game\'s own script and style files. A third-party module that prints inline script or inline style stops working on its pages.',
                    'report-only' => 'Every page will send the policy as Content-Security-Policy-Report-Only: browsers block nothing and only report in their console what Enforce would block. Script slipped into a page is no longer stopped.',
                    default => 'Pages will send no Content Security Policy, so nothing stops script slipped into a page. The frame and content-type protection and the Referrer-Policy are still sent.',
                };
                $lines[] = 'It takes effect on the next page anyone loads.';
                break;
            case 'villagename':
                $accounts = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE location=?', [$old]);
                $companions = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('companions') . ' WHERE companionlocation=?', [$old]);
                $mounts = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('mounts') . ' WHERE mountlocation=?', [$old]);
                $lines[] = 'The main village will be called ' . $new . ' everywhere the game names it.';
                $lines[] = 'Everything stored at ' . $old . ' moves to the new name: ' . $plural($accounts, 'account', 'accounts') . ', '
                    . $plural($companions, 'companion', 'companions') . ' and ' . $plural($mounts, 'mount', 'mounts') . '.';
                $lines[] = 'Modules are told through the changesetting hook, so that they can move what they store. The bundled modules store no name of the main village.';
                break;
            case 'daysperday':
            case 'gameoffsetseconds':
                if ($key === 'gameoffsetseconds' && in_array('daysperday', $asks, true)) {
                    $lines[] = 'What this does together with the change to Game days per real day is described there.';
                    break;
                }
                $was = resurrection_game_settings_day((int)$value($before, 'daysperday'), (int)$value($before, 'gameoffsetseconds'), $now);
                $will = resurrection_game_settings_day((int)$value($after, 'daysperday'), (int)$value($after, 'gameoffsetseconds'), $now);
                if ($was['date'] !== $will['date']) {
                    $lines[] = 'The game\'s date changes from ' . $was['date'] . ' to ' . $will['date'] . ' as soon as this is saved: every player gets a new day at their next page, and daily maintenance can run again at once.';
                } else {
                    $lines[] = 'The game\'s date stays ' . $was['date'] . '.';
                }
                $lines[] = 'A game day will last ' . resurrection_game_settings_duration($will['length']) . ' (now ' . resurrection_game_settings_duration($was['length']) . ').';
                $lines[] = 'The next new day will begin at ' . gmdate('Y-m-d H:i', $will['next']) . ' UTC, in ' . resurrection_game_settings_duration($will['next'] - $now)
                    . ' (now ' . gmdate('Y-m-d H:i', $was['next']) . ' UTC, in ' . resurrection_game_settings_duration($was['next'] - $now) . ').';
                break;
            case 'ironmanmode':
                // Maintenance task 151 (issue #41): Everyone makes every existing character an Ironman for good, so the page counts them.
                $ironmen = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE ironman=1');
                $others = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE ironman=0');
                $wait = (int)\Resurrection\Game\IronmanState::returnDays($value($after, 'ironmanreturndays'));
                $stays = $wait === 0 ? 'for good: no way back, and the player must start a new character' : ($wait === 1 ? 'until the next new day' : 'until ' . $wait . ' new days have begun');
                $lines[] = match (\Resurrection\Game\IronmanState::mode($new)) {
                    \Resurrection\Game\IronmanState::EVERYONE => 'Every character becomes an Ironman as soon as this is saved: ' . $plural($others, 'character that is not one yet', 'characters that are not one yet')
                        . ' (' . $plural($ironmen, 'is one already', 'are already') . '). An Ironman cannot switch it off; the only way out is to start a new character. A dead Ironman stays dead ' . $stays . '.',
                    \Resurrection\Game\IronmanState::CHOICE => 'Players can make their character an Ironman when they sign up or in Preferences, and cannot switch it off. A dead Ironman stays dead ' . $stays . '. '
                        . $plural($ironmen, 'character is', 'characters are') . ' Ironman now.',
                    default => 'Nobody is held to Ironman rules: a dead Ironman comes back at the next new day like anyone else. The ' . $plural($ironmen, 'Ironman character', 'Ironman characters')
                        . ' keep their flag and mark, and are held again if the mode is turned back on.',
                };
                break;
            case 'oldmail':
                // Maintenance task 12: from 1 to 3650 days; a stored value outside the range is used as its nearest end, as
                // daily maintenance reads it (getsetting()).
                $days = static fn (string $value): int => (int)resurrection_bounded_setting('oldmail', $value);
                $cutoff = static fn (string $value): string => date('Y-m-d H:i:s', (int)strtotime('-' . $days($value) . ' days', $now));
                $total = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('mail'));
                $count = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('mail') . ' WHERE sent<?', [$cutoff($new)]);
                $current = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('mail') . ' WHERE sent<?', [$cutoff($old)]);
                $lines[] = 'Daily maintenance will delete player mail, read or unread, older than ' . $days($new) . ' days.';
                // Maintenance task 14: the sentence read "that is 0 messages of the 0 players have now".
                $lines[] = 'At its next run that is ' . number_format($count) . ' of the ' . $plural($total, 'message', 'messages') . ' players have now (' . number_format($current) . ' at the current setting).';
                break;
            case 'expirecontent':
                $days = (int)$new;
                $older = static function (int $days) use ($now): array {
                    if ($days <= 0) return [0, 0];
                    $cutoff = date('Y-m-d H:i:s', (int)strtotime('-' . $days . ' days', $now));
                    return [resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('commentary') . ' WHERE postdate<?', [$cutoff]),
                        resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('news') . ' WHERE newsdate<?', [$cutoff])];
                };
                if ($days <= 0) {
                    $lines[] = 'Daily maintenance will stop deleting comments, news and logs by age: they are kept for good. Referrer records still go when not seen for a month.';
                } else {
                    [$comments, $news] = $older($days);
                    [$commentsNow, $newsNow] = $older((int)$old);
                    $lines[] = 'Daily maintenance will delete comments, moderated comments and news older than ' . $days . ' days, debug log lines older than '
                        . (int)round($days / 10) . ' days, game log lines older than a month, and referrer records not seen for ' . $days . ' days or a month, whichever is shorter.';
                    $lines[] = 'At its next run that is ' . $plural($comments, 'comment', 'comments') . ' and ' . $plural($news, 'news line', 'news lines')
                        . ((int)$old > 0 ? ' (' . number_format($commentsNow) . ' and ' . number_format($newsNow) . ' at the current setting).' : ' (the current setting keeps them all).');
                }
                break;
            case 'expiretrashacct':
            case 'expirenewacct':
            case 'expireoldacct':
                // Each rule as lib/char_expiration.php's resurrection_expire_rules() writes it.
                $rule = static function (string $key, int $days) use ($now): int {
                    if ($days <= 0) return 0;
                    $parameters = [NO_ACCOUNT_EXPIRATION, date('Y-m-d H:i:s', (int)strtotime('-' . $days . ' days', $now))];
                    return match ($key) {
                        'expiretrashacct' => resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE (superuser&?)=0 AND regdate<? AND laston<=regdate', $parameters),
                        'expirenewacct' => resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE (superuser&?)=0 AND laston<? AND level=1 AND dragonkills=0', $parameters),
                        default => resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE (superuser&?)=0 AND laston<?', $parameters),
                    };
                };
                if ((int)$new <= 0) {
                    $lines[] = match ($key) {
                        'expiretrashacct' => 'Account expiry will no longer delete accounts that have never signed in.',
                        'expirenewacct' => 'Account expiry will no longer delete level 1 accounts for being idle.',
                        default => 'Account expiry will no longer delete accounts for being idle, and sends no warning mail.',
                    };
                } else {
                    $what = match ($key) {
                        'expiretrashacct' => 'accounts made more than %d days ago that have never signed in',
                        'expirenewacct' => 'level 1 accounts with no dragon kills that have not signed in for %d days',
                        default => 'accounts that have not signed in for %d days',
                    };
                    $lines[] = 'Account expiry will delete ' . sprintf($what, (int)$new) . ': ' . $plural($rule($key, (int)$new), 'account', 'accounts') . ' now ('
                        . number_format($rule($key, (int)$old)) . ' at the current setting).';
                }
                if ($key === 'expireoldacct' && (int)$new > 0 && ((int)$old <= 0 || (int)$new < (int)$old)) {
                    $lines[] = 'The warning mail goes out five days before this rule, so an account already past it at the next run is deleted then, warned or not.';
                }
                break;
        }
        $effects[$key] = $lines;
    }
    if (array_intersect($asks, ['expiretrashacct', 'expirenewacct', 'expireoldacct']) !== []) {
        require_once __DIR__ . '/char_expiration.php';
        $total = static function (array $state) use ($value, $now): int {
            [$rules, $parameters] = resurrection_expire_rules((int)$value($state, 'expireoldacct'), (int)$value($state, 'expirenewacct'), (int)$value($state, 'expiretrashacct'), $now);
            return resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE ' . $rules, $parameters);
        };
        $effects['accounts'] = ['In all, the next account expiry (during daily maintenance, at most once every 23 hours) would delete '
            . $plural($total($after), 'account', 'accounts') . ' at these settings, ' . number_format($total($before)) . ' at the current ones. Accounts marked never to expire are kept.'];
    }
    return $effects;
}

/**
 * The confirmation page (Maintenance task 11, DO 9): nothing is saved yet. Each change marked Asks first, old to new,
 * what it will do and its counts; the other changes in the same save; then Confirm, which saves them, or Cancel, which
 * saves nothing and shows the form again with them. Maintenance task 12: the page lists, and sends back, only the save's
 * changes (the values that differ from what the form showed), so Confirm saves nothing else. Both buttons are one POST
 * with the CSRF token and a one-use intent bound to the form the save was made from and exactly these changes.
 *
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $shown the values the form showed
 * @param array<string, string> $changes
 */
function resurrection_game_settings_confirm_render(string $url, array $schema, array $shown, array $changes, string $context): void {
    $h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $asks = resurrection_game_settings_asks($changes);
    $effects = resurrection_game_settings_effects($schema, $shown, array_replace($shown, $changes), $asks);
    addnav('', $url);
    rawoutput('<div class="rz-settings rz-settings-confirm"><section aria-labelledby="rz-settings-confirm-title">'
        . '<h2 id="rz-settings-confirm-title">Confirm these changes</h2>'
        . '<p class="rz-settings-notice" role="status">Nothing has been saved yet. ' . (count($asks) === 1 ? 'One change in this save is marked Asks first: check what it will do below, then confirm or cancel.'
            : count($asks) . ' changes in this save are marked Asks first: check what each will do below, then confirm or cancel.') . '</p><ol class="rz-confirm-list">');
    foreach ($asks as $key) {
        rawoutput('<li class="rz-confirm-item"><h3>' . $h($schema[$key]['label']) . ' <code>' . $h($key) . '</code></h3>'
            . '<p class="rz-confirm-change">From <span class="rz-confirm-old">' . $h(resurrection_game_settings_display($schema[$key], $shown[$key])) . '</span> to <strong class="rz-confirm-new">'
            . $h(resurrection_game_settings_display($schema[$key], $changes[$key])) . '</strong>.</p>');
        foreach ($effects[$key] ?? [] as $line) rawoutput('<p>' . $h($line) . '</p>');
        rawoutput('</li>');
    }
    rawoutput('</ol>');
    foreach ($effects['accounts'] ?? [] as $line) rawoutput('<p class="rz-confirm-total">' . $h($line) . '</p>');
    $others = array_diff_key($changes, array_flip($asks));
    if ($others !== []) {
        rawoutput('<h3>Also in this save</h3><ul class="rz-confirm-others">');
        foreach ($others as $key => $new) {
            rawoutput('<li>' . $h($schema[$key]['label']) . ' <code>' . $h($key) . '</code>: from ' . $h(resurrection_game_settings_display($schema[$key], $shown[$key]))
                . ' to ' . $h(resurrection_game_settings_display($schema[$key], $new)) . '.</li>');
        }
        rawoutput('</ul>');
    }
    rawoutput('<form method="POST" action="' . $h($url) . '">' . resurrection_action_fields('settings-core-confirm', resurrection_game_settings_confirm_context($context, $changes)));
    foreach ($changes as $key => $value) {
        // Each change goes back as it came, its line breaks kept as character references.
        rawoutput('<input type="hidden" name="' . $h($key) . '" value="' . str_replace(["\r", "\n"], ['&#13;', '&#10;'], $h($value)) . '">');
    }
    rawoutput('<p class="rz-confirm-actions"><button class="button" name="decision" value="confirm">Confirm and save</button>'
        . '<button class="button" name="decision" value="cancel">Cancel</button></p></form>'
        . '<p class="rz-settings-confirm-note">Confirm saves only the changes listed here and logs each one; every other setting stays as it is. Cancel saves nothing and shows the settings again with the values you sent.</p></section></div>');
}

/**
 * Saves a save's changes in one transaction (Maintenance task 12), against the stored rows, locked. The changes are
 * checked again against the other settings as they are now, as someone else may have changed one of them since the form
 * was drawn. Only the changed settings are stored, logged and told to modules (resurrection_settings_write()), each
 * logged from the value stored now; every other row stays as it is, whoever changed it. A smallest value now above its
 * largest throws a DomainException with RESURRECTION_GAME_SETTINGS_REFUSED and the line to show, and nothing is saved.
 *
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $changes
 */
function resurrection_game_settings_save(array $schema, array $changes): void {
    try {
        resurrection_player_mutation(function () use ($schema, $changes): void {
            check_su_access(SU_EDIT_CONFIG);
            $stored = resurrection_settings_values('core', true);
            $current = resurrection_game_settings_shown($schema, $stored);
            $line = resurrection_game_settings_reversed($schema, $current, $changes);
            if ($line !== null) throw new DomainException($line, RESURRECTION_GAME_SETTINGS_REFUSED);
            resurrection_settings_rules('core', $schema, array_replace($current, $changes), array_keys($changes));
            resurrection_settings_write('core', $stored, $changes);
            // Maintenance task 151 (issue #41): in Everyone mode every character is an Ironman, the ones that exist now too, and a
            // character keeps the flag if the mode is changed back.
            if (array_key_exists('ironmanmode', $changes) && \Resurrection\Game\IronmanState::mode($changes['ironmanmode']) === \Resurrection\Game\IronmanState::EVERYONE) {
                db_query('UPDATE ' . db_prefix('accounts') . ' SET ironman=1 WHERE ironman=0');
            }
        });
    } catch (Throwable $error) {
        $GLOBALS['settings'] = null;
        invalidatedatacache('game-settings');
        throw $error;
    }
}

/**
 * Game Settings for the core settings: shows the page, saves it (op=save), and answers a confirmation (op=confirm).
 * Maintenance task 12: a save compares what was sent with what the form showed (kept in the session with the form's
 * token) and goes on only with what changed. Nothing changed saves nothing; a change marked Asks first answers with the
 * confirmation page; any other change is saved. A change the game cannot take is refused on the form itself, with one
 * line saying why and the status 400, and nothing is saved: a bounded number outside its range (Phase 6 task 8), a
 * village or inn name longer than a stored location holds, a game address mail links cannot be built from, or a smallest
 * value above its largest. Since Maintenance task 14 the form then shows every value sent, as Cancel does, with the
 * refused setting marked (resurrection_game_settings_refused_keys()); until then it showed the settings as stored for all
 * but the reversed pair, and the operator's other edits were lost.
 * Every other refusal is the plain 400 or 409 configuration.php and resurrection_consume_action() give.
 */
function resurrection_game_settings_page(string $op): void {
    $layout = resurrection_core_layout();
    $schema = resurrection_game_settings_schema($layout);
    $notice = ''; $refused = null; $pending = []; $marked = []; $status = 200; $retry = 0;
    if ($op === 'updatecheck_now' || $op === 'modlist_now') {
        // Maintenance task 124: Check for an update now and Download the list now (lib/check_now.php). One POST with the
        // CSRF token and the button's own one-use token runs the check; the page below shows its result.
        require_once __DIR__ . '/check_now.php';
        ['notice' => $notice, 'refused' => $refused, 'status' => $status, 'retry' => $retry] = resurrection_check_now_handle($op);
    }
    if ($op === 'save' || $op === 'confirm') {
        $shown = resurrection_game_settings_snapshot();
        // Without the form it was made from, a save cannot tell what changed: it is refused as an expired action.
        if ($shown === []) resurrection_refuse_action(409, 'Expired or repeated action.');
        $context = resurrection_game_settings_context($schema, $shown);
        $decision = 'confirm';
        if ($op === 'save') {
            resurrection_consume_action('settings-core', $context);
            $changes = resurrection_game_settings_submitted($schema, $shown, $_POST);
        } else {
            $decision = \Resurrection\Http\Input::choice($_POST, 'decision', ['confirm', 'cancel'], '');
            $submitted = $_POST;
            unset($submitted['decision']);
            $changes = resurrection_game_settings_submitted($schema, $shown, $submitted);
            resurrection_consume_action('settings-core-confirm', resurrection_game_settings_confirm_context($context, $changes));
        }
        if ($decision === 'cancel') {
            $pending = $changes;
            $notice = 'Nothing was saved. The settings show the values you sent: change them, or press Save to be asked again.';
        } elseif ($changes === []) {
            $notice = 'No setting was changed, so nothing was saved.';
        } elseif (($refused = resurrection_game_settings_refusal($schema, $changes) ?? resurrection_game_settings_reversed($schema, $shown, $changes)) !== null) {
            // Maintenance task 14: the form keeps every value sent, the refused setting marked, and saves nothing.
            $pending = $changes;
            $marked = resurrection_game_settings_refused_keys($schema, $shown, $changes);
            $status = 400;
        } else {
            resurrection_settings_rules('core', $schema, array_replace($shown, $changes), array_keys($changes));
            if ($op === 'save' && resurrection_game_settings_asks($changes) !== []) {
                header('Cache-Control: no-store');
                resurrection_game_settings_frame();
                resurrection_game_settings_confirm_render('staff/configuration.php?op=confirm', $schema, $shown, $changes, $context);
                page_footer();
            }
            try {
                resurrection_game_settings_save($schema, $changes);
                $notice = 'Settings saved.';
                // A saved change can change the form: the game day's length bounds its offset, and the language list is
                // the default language's choices.
                $schema = resurrection_game_settings_schema($layout = resurrection_core_layout());
            } catch (DomainException $error) {
                if ($error->getCode() !== RESURRECTION_GAME_SETTINGS_REFUSED) throw $error;
                $refused = $error->getMessage();
                $pending = $changes;
                $marked = resurrection_game_settings_refused_keys($schema, resurrection_game_settings_shown($schema, resurrection_settings_values('core')), $changes);
                $status = 400;
            }
        }
    }
    $shown = resurrection_game_settings_shown($schema, resurrection_settings_values('core'));
    $context = resurrection_game_settings_remember($schema, $shown);
    if ($status !== 200) http_response_code($status);
    if ($retry > 0) header('Retry-After: ' . $retry);
    if ($op !== '') header('Cache-Control: no-store');
    resurrection_game_settings_frame();
    resurrection_game_settings_render('staff/configuration.php?op=save', $layout, $schema, $shown, $context, $notice, $refused, $pending, $marked);
    page_footer();
}

/**
 * The page frame Game Settings shares with its other pages: the header (the page is titled Settings, as its entry in
 * the staff shell's navigation, Maintenance task 13), the shell and the settings pages.
 */
function resurrection_game_settings_frame(): void {
    page_header('Settings');
    require_once __DIR__ . '/superusernav.php';
    superusernav();
    resurrection_settings_pages_navs();
}

/**
 * The links every settings page shares in This page (Settings, Web maintenance, Account mail and each module's
 * settings page): the three pages, then the modules' settings links, a section a category, in one disclosure, "Module
 * settings (N)", closed, so the page's own content comes first (lib/output.php, resurrection_nav_disclose()). Maintenance
 * task 14 closed it on Settings; maintenance task 17 gave the other settings pages the same one.
 */
function resurrection_settings_pages_navs(): void {
    addnav('Standard settings', 'staff/configuration.php');
    addnav('Web maintenance', 'staff/configuration.php?op=webcron');
    addnav('Account mail', 'staff/configuration.php?op=accountmail');
    global $navbysection;
    $before = array_map('strval', array_keys(is_array($navbysection) ? $navbysection : []));
    module_editor_navs('settings', 'staff/configuration.php?op=modulesettings&module=');
    $added = array_values(array_filter(array_keys($navbysection), static fn ($section): bool => !in_array((string)$section, $before, true)));
    $links = array_sum(array_map(static fn ($section): int => count($navbysection[$section]), $added));
    if ($added !== []) resurrection_nav_disclose(array_map('strval', $added), translate_inline('Module settings') . ' (' . $links . ')');
}
