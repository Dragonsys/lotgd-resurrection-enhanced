<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The core settings' declarations, shared by Game Settings (lib/game_settings.php) and the save's validation
 * (lib/typed_editor.php). Maintenance task 11 (docs/MAINT11-20261202.md) put them in ten groups by what an operator is
 * trying to do, in place of 1.1.2's 28 tabs: each "title" is a group, each "subtitle" a heading inside one, and each
 * setting has a plain label (no comma: the label ends at the first one) and a help line (lib/game_settings.php,
 * resurrection_game_settings_help()). A "note" is shown where it stands; its text is everything before ",note", so it may
 * hold commas. "viewonly" lines show a value the game works out (lib/game_settings.php). Retired from the form in task
 * 11: beta, betaperplayer and charset (their rows stay, because code still reads them). Added: gravefightsperday and
 * pvptimeout, which code read but the form never offered. Maintenance task 12 (docs/MAINT12-20261202.md): permacollect and
 * tl_maxallowed leave the form with the "Collecting untranslated texts now" line, because nothing applies them in this
 * version (their rows stay); mailsizelimit, inboxlimit and oldmail are bounded. What the form shows for a setting with no
 * stored row is resurrection_core_defaults(), below.
 */
function resurrection_core_layout(): array {
    $days=filter_var(getsetting('daysperday',4),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>6]]);
    if ($days===false) throw new DomainException('Invalid game-day configuration.');
    $enum='range,0,'.(int)(86400/$days).',300';
    $bounded=static fn (string $key): string => 'int,'.implode(',', resurrection_bounded_settings()[$key]);
    // The default language's choices are the stored list, read as stored: getsetting() would write a missing row.
    global $settings;
    if (!is_array($settings)) loadsettings();
    $languages=(string)($settings['serverlanguages'] ?? 'en,English');
	$setup = array(
		"Server and mail,title",
		// 1.1.2 listed the server URL under LoGDnet Setup, which is removed with LoGDnet. Mail and links still use it.
		"serverurl"=>"Game address",
		"gameadminemail"=>"Sender address for game mail",
		// Maintenance task 19: the name mail programs show beside that address (lib/systemmail.php,
		// resurrection_mail_from_name()); at most 64 characters on one line (lib/game_settings.php).
		"mailfromname"=>"Sender name for game mail",
		"emailpetitions"=>"Mail each new petition to the sender address,bool",
		"sourceurl"=>"Source code address|https://github.com/Dragonsys/lotgd-resurrection-enhanced",
		"impressum"=>"About the operator,textarea",
		// Maintenance task 7: the daily update check (lib/update_check.php), on by default; its status is shown beside the
		// setup checklist.
		"update_check"=>"Check for new releases once a day,bool",
		// Maintenance task 57 (issue #20): the compatible module list's signed download (lib/compatible_list_update.php),
		// off by default; its status is shown under the update check's.
		"modlist_update"=>"Update the compatible module list from GitHub,bool",
		// Maintenance task 161 (issue #21): the Modules page's Download and Update buttons for enhanced modules
		// (lib/module_download.php), off by default; with it off the page offers and fetches nothing.
		"module_download"=>"Download enhanced modules from GitHub on the Modules page,bool",
		// Phase 6 task 13a (S11): account mail's limits. The switch, the test mail and the status are on the Account mail page.
		"Password recovery and email verification by mail are turned on on the Account mail page, once a test mail has been confirmed. The two settings below apply while it is on.,note",
		"account_mail_hourly"=>"Most account mail sent per hour,".$bounded('account_mail_hourly'),
		"account_mail_staff"=>"Staff may recover their password by mail,bool",
		// 1.1.2's High Load Optimization tab held only this note (its two settings moved to the configuration file).
		"Data caching (1.1.2's High Load Optimization) is set in the configuration file, not here: DB_USEDATACACHE turns it on and DB_DATACACHEPATH names its folder.,note",

		"Sign-in and security,title",
		// Phase 6 task 3 (S1): the Content Security Policy (src/Http/SecurityHeaders.php). Its note and choices hold no comma.
		"Every page sends a Content Security Policy that lets the browser run only the game's own script and style files. Every page the game ships passes it. Choose Report only or Off on purpose: only for a third-party module that still prints inline script or inline style (its pages break under Enforce). Report only sends the policy as Content-Security-Policy-Report-Only: the browser blocks nothing and reports what it would block in its console. Off sends no policy. The frame and content-type protection and the Referrer-Policy are sent whatever this says.,note",
		"csp_mode"=>"Content Security Policy,enum,enforce,Enforce (the default),report-only,Report only,off,Off",
		// Phase 6 task 18 (F4): sign-in throttling (lib/signin_throttle.php); bounded (lib/settings.php).
		"signin_fail_pair"=>"Failed sign-ins for one name from one address per 15 minutes,".$bounded('signin_fail_pair'),
		"signin_fail_address"=>"Failed sign-ins from one address per 15 minutes,".$bounded('signin_fail_address'),
		"signin_fail_account"=>"Failed sign-ins for one name from all addresses per hour,".$bounded('signin_fail_account'),
		// Phase 6 task 8: bounded (lib/settings.php, resurrection_bounded_settings()); a stored value outside is clamped.
		"LOGINTIMEOUT"=>"Sign players out after this many idle seconds,int,".implode(',', resurrection_bounded_settings()['LOGINTIMEOUT']),
		"maxonline"=>"Most players online at once,int",

		"Sign-ups and accounts,title",
		"allowcreation"=>"Allow new sign-ups,bool",
		// Maintenance task 4 (J3): sign-ups per address, in every mode (lib/abuse_limits.php); bounded (lib/settings.php).
		"signup_hourly"=>"Sign-ups one address can make per hour,".$bounded('signup_hourly'),
		"requireemail"=>"Ask for an email address at sign-up,bool",
		// Phase 6 task 7: held off (lib/settings.php, resurrection_locked_settings()); shown locked, never saved. Since
		// task 13c only while account mail is not on; while it is on, a plain setting (below).
		"requirevalidemail"=>"Sign-ups confirm their address by mail,locked",
		"blockdupeemail"=>"One account per email address,bool",
		"selfdelete"=>"Players may delete their own character,bool",
		"Staff and the user editor,subtitle",
		"edittitles"=>"Staff may edit dragon kill titles in the user editor,bool",
		"spaceinname"=>"Keep spaces in names given in the user editor,bool",
		"allowoddadminrenames"=>"Staff may save names the name check refuses,bool",

		"Chat and player mail,title",
		"Comments,subtitle",
		"soap"=>"Filter bad words,bool",
		"maxcolors"=>"Color codes allowed in one comment,range,5,40,1",
		"Two limits keep one player from flooding the comments, and a comment must pass both: the first counts a player's share of the comments a section shows from today, the second counts their comments in every section over time.,note",
		"postinglimit"=>"Limit a player to half of a section's comments today,bool",
		// Maintenance task 4 (J3): comments per account over time, in every section (lib/abuse_limits.php); bounded.
		"comment_post_limit"=>"Comments one player can post in the time below,".$bounded('comment_post_limit'),
		"comment_post_window"=>"Seconds the comment limit counts back,".$bounded('comment_post_window'),
		"officermoderate"=>"Clan officers who moderate may moderate their own clan's hall,bool",
		"Player mail,subtitle",
		// Maintenance task 12: bounded (lib/settings.php) to the values player mail works with.
		"mailsizelimit"=>"Longest player mail in bytes,".$bounded('mailsizelimit'),
		"inboxlimit"=>"Most messages in an inbox,".$bounded('inboxlimit'),
		"onlyunreadmails"=>"Only unread messages count toward the inbox limit,bool",
		// Maintenance task 4 (J3): mail per sender over time (lib/abuse_limits.php); bounded. The game's own mail is never limited.
		"mail_send_limit"=>"Messages one player can send in the time below,".$bounded('mail_send_limit'),
		"mail_send_window"=>"Seconds the mail limit counts back,".$bounded('mail_send_window'),
		"superuseryommessage"=>"Warning shown when a player writes to staff",

		"Home page and names,title",
		"Home page,subtitle",
		"loginbanner"=>"Text under the sign-in form",
		"homecurtime"=>"Show the game time on the home page,bool",
		"homenewdaytime"=>"Show the time to the next new day on the home page,bool",
		"homenewestplayer"=>"Show the newest player on the home page,bool",
		"motditems"=>"Messages of the day listed at once,int",
		"maxlistsize"=>"Most names a Warrior List search shows,int",
		"Names of places and people,subtitle",
		"villagename"=>"Name of the main village",
		"innname"=>"Name of the inn",
		"barkeep"=>"Name of the barkeep",
		"barmaid"=>"Name of the barmaid",
		"bard"=>"Name of the bard",
		"clanregistrar"=>"Name of the clan registrar",
		"deathoverlord"=>"Name of the lord of the dead",
		// Maintenance task 44: the news page's newspaper (lib/news_paper.php); one line of at most 64 characters (lib/game_settings.php).
		"newspapername"=>"Name of the newspaper",
		"Help pages,subtitle",
		// Maintenance task 121 (issue #176): the questions modules add to the F.A.Q. (lib/faq_entries.php), shown unless this is off.
		"faqmodules"=>"Show the questions modules add to the F.A.Q.,bool",

		"Game day,title",
		"dayduration"=>"Length of a game day,viewonly",
		"curgametime"=>"Game time now,viewonly",
		"curservertime"=>"Server time now,viewonly",
		"lastnewday"=>"Last new day began,viewonly",
		"nextnewday"=>"Next new day begins,viewonly",
		"daysperday"=>"Game days per real day,range,1,6,1",
		"gameoffsetseconds"=>"Move the start of each game day by this many seconds,$enum",

		"Gameplay,title",
		"Forest,subtitle",
		"turns"=>"Forest fights per day,range,5,30,1",
		"dropmingold"=>"Forest creatures always drop some gold,bool",
		"suicide"=>"Allow seeking suicidally,bool",
		"suicidedk"=>"Dragon kills needed to seek suicidally,int",
		"forestgemchance"=>"One forest win in this many finds a gem,range,10,100,1",
		"Each way of searching has its own gold and experience bonus, gem chance and event chance. A gem chance of 0 uses the one above.,note",
		"Slumming,subtitle",
		"forestslumbonus"=>"Slumming: gold and experience bonus (percent),range,-50,200,1",
		"forestslumgem"=>"Slumming: one win in this many finds a gem (0 = use the gem chance above),range,0,1000,1",
		"forestslumevent"=>"Slumming: points added to the forest event chance,range,-100,100,1",
		"Looking for Something to Kill,subtitle",
		"forestnormalbonus"=>"Normal search: gold and experience bonus (percent),range,-50,200,1",
		"forestnormalgem"=>"Normal search: one win in this many finds a gem (0 = use the gem chance above),range,0,1000,1",
		"forestnormalevent"=>"Normal search: points added to the forest event chance,range,-100,100,1",
		"Thrillseeking,subtitle",
		"forestthrillbonus"=>"Thrillseeking: gold and experience bonus (percent),range,-50,200,1",
		"forestthrillgem"=>"Thrillseeking: one win in this many finds a gem (0 = use the gem chance above),range,0,1000,1",
		"forestthrillevent"=>"Thrillseeking: points added to the forest event chance,range,-100,100,1",
		"Searching Suicidally,subtitle",
		"forestsuicidebonus"=>"Suicidal search: gold and experience bonus (percent),range,-50,200,1",
		"forestsuicidegem"=>"Suicidal search: one win in this many finds a gem (0 = use the gem chance above),range,0,1000,1",
		"forestsuicideevent"=>"Suicidal search: points added to the forest event chance,range,-100,100,1",
		"disablebonuses"=>"Strengthened creatures give more gold and experience,bool",
		"forestexploss"=>"Experience lost on death in the forest (percent),range,10,100,1",
		"Combat,subtitle",
		"autofight"=>"Offer fighting 5 or 10 rounds at once,bool",
		"autofightfull"=>"Offer fighting until the end,enum,0,Never,1,Always,2,Only when the player cannot run",
		"Groups of foes,subtitle",
		"multifightdk"=>"Dragon kills before groups of foes appear,range,8,50,1",
		"multichance"=>"Chance of a group of foes (percent),range,0,100,1",
		"addexp"=>"Extra experience for each extra foe (percent),range,0,15",
		"instantexp"=>"Give each foe's experience as it falls,bool",
		"maxattacks"=>"Most foes that attack in one round,range,1,10",
		"allowpackofmonsters"=>"A group may be several of one creature,bool",
		"A group's size is a random number from the smallest to the largest group below. Slumming takes away a random number between its two settings, and thrill seeking or seeking suicidally adds one; the result is then cut to the player's level.,note",
		"multibasemin"=>"Smallest group,range,1,100,2",
		"multibasemax"=>"Largest group,range,1,100,3",
		"multislummin"=>"Fewer foes when slumming: at least,range,0,100,0",
		"multislummax"=>"Fewer foes when slumming: at most,range,0,100,1",
		"multithrillmin"=>"More foes when thrill seeking: at least,range,0,100,1",
		"multithrillmax"=>"More foes when thrill seeking: at most,range,0,100,2",
		"multisuimin"=>"More foes when seeking suicidally: at least,range,0,100,2",
		"multisuimax"=>"More foes when seeking suicidally: at most,range,0,100,4",
		"Training,subtitle",
		"automaster"=>"Masters come for players who skip training,bool",
		"multimaster"=>"Players may train more than once per game day,bool",
		"displaymasternews"=>"Add a news line when a player fights their master,bool",
		"New days and the dead,subtitle",
		"specialtybonus"=>"Extra uses of a specialty each day,range,0,5,1",
		// Maintenance task 174 (issue #281): Human is the game's own race, and these are what its module set (lib/race_human.php).
		"humanforestbonus"=>"How many extra forest fights for humans?,range,1,3,1",
		"humanminedeathchance"=>"Chance for Humans to die in the mine,range,0,100,1",
		"resurrectionturns"=>"Change to forest fights after a resurrection,amount",
		"gravefightsperday"=>"Graveyard fights per day,".$bounded('gravefightsperday').'|10',
		// Maintenance task 156 (issue #42): what Ramius charges for a resurrection (resurrection_resurrection_cost()).
		"resurrectionfavor"=>"Favor a resurrection costs,".$bounded('resurrectionfavor').'|100',
		// Maintenance task 151 (issue #41): Ironman mode (lib/ironman.php); the return days apply only while the mode is on.
		"ironmanmode"=>"Ironman mode,enum,0,Off,1,Players choose,2,Everyone",
		"ironmanreturndays"=>"New days a dead Ironman stays dead,range,0,30,1",
		"Random events,subtitle",
		"forestchance"=>"Chance of a special event in the forest (percent),range,0,100,1",
		// Maintenance task 88 (issue #36): the chance rises for a player who searches the forest many times with no event
		// (lib/forest_event_streak.php); a step of 0 turns the rise off.
		"foreststreakstart"=>"Forest searches with no event before the chance starts to rise,range,0,100,1",
		"foreststreakstep"=>"Percentage points the chance rises by for each further search,range,0,100,1",
		"villagechance"=>"Chance of a special event in a village (percent),range,0,100,1",
		"gravechance"=>"Chance of a special event in the graveyard (percent),range,0,100,1",
		"gardenchance"=>"Chance of a special event in the gardens (percent),range,0,100,1",
		"The inn,subtitle",
		"innchance"=>"Chance of a special event in the inn (percent),range,0,100,1",
		"innfee"=>"Fee for paying for a room from the bank,amount",
		"allowspecialswitch"=>"The barkeep can change a player's specialty,bool",
		// Maintenance task 168 (issue #281): the bard's songs, once the settings of the sethsong module (lib/inn_bard.php).
		"The bard's songs,subtitle",
		"bardvisits"=>"Songs a player can hear from the bard each day,int|1",
		"bardhpgain"=>"Percent of maximum hitpoints a song can heal beyond full,range,2,100,2|20",
		"bardburphploss"=>"Percent of hitpoints a player loses when the bard burps,range,2,100,2|10",
		"bardstringhploss"=>"Percent of hitpoints a player loses when a lute string snaps,range,2,100,2|20",
		"bardmingold"=>"Least gold a player can find near the bard,int|10",
		"bardmaxgold"=>"Most gold a player can find near the bard,int|50",
		"Set the least and the most equal for a fixed amount.,note",
		"bardgoldloss"=>"Gold the bard can take for a fee,int|5",
		"A player who carries less than this loses nothing.,note",
		"bardmingems"=>"Fewest gems a player can find,int|1",
		"bardmaxgems"=>"Most gems a player can find,int|1",
		"Set the fewest and the most equal for a fixed amount.,note",
		"Player fights,subtitle",
		"pvp"=>"Allow players to attack each other,bool",
		"pvpday"=>"Player fights per day,range,1,10,1",
		"pvpimmunity"=>"Days a new player is safe from attack,range,1,5,1",
		"pvpminexp"=>"Experience below which a new player is safe,int",
		"pvpattgain"=>"Attacker's gain on a win (percent of the victim's experience),floatrange,.25,20,.25",
		"pvpattlose"=>"Attacker's loss on a defeat (percent of their experience),floatrange,.25,20,.25",
		"pvpdefgain"=>"Defender's gain on a win (percent of the attacker's experience),floatrange,.25,20,.25",
		"pvpdeflose"=>"Defender's loss on a defeat (percent of their experience),floatrange,.25,20,.25",
		"pvptimeout"=>"Seconds a player is safe after being attacked,".$bounded('pvptimeout').'|600',
		"pvpminpurse"=>"Gold on hand below which the target list hides a player,".$bounded('pvpminpurse').'|25',
		"Companions,subtitle",
		"enablecompanions"=>"Allow companions,bool",
		"companionsallowed"=>"Companions per player,int",
		"Modules may alter this value on a per player basis.,note",
		"companionslevelup"=>"Companions level up with their player,bool",
		"Stables and clans,subtitle",
		"allowfeed"=>"The stables sell feed for mounts,bool",
		"allowclans"=>"Allow clans,bool",

		"Economy,title",
		"New characters and dragon kills,subtitle",
		"newplayerstartgold"=>"Gold a new character starts with,int",
		"maxrestartgold"=>"Most gold kept after a dragon kill,int",
		"maxrestartgems"=>"Most gems kept after a dragon kill,int",
		"Bank,subtitle",
		// Maintenance task 156 (issue #42): with this on the bank pays and charges nothing at a new day (resurrection_no_interest()).
		"nointerest"=>"The bank pays no interest and charges none on debt,bool",
		"fightsforinterest"=>"Interest only with at most this many forest fights left,range,0,10,1",
		"maxinterest"=>"Highest interest rate (percent),range,5,10,1",
		"mininterest"=>"Lowest interest rate (percent),range,0,5,1",
		"maxgoldforinterest"=>"No interest on balances above this much gold,int",
		"borrowperlevel"=>"Gold a player can borrow per level,range,5,200,5",
		"Gold transfers,subtitle",
		"allowgoldtransfer"=>"Allow gold transfers between players,bool",
		"transferperlevel"=>"Most gold one transfer can give per level of the recipient,range,5,100,5",
		"mintransferlev"=>"Level needed to send gold,range,1,5,1",
		"transferreceive"=>"Transfers a player can receive per day,range,0,5,1",
		"maxtransferout"=>"Most gold a player can send per day per level,range,5,100,5",
		"Clans and referrals,subtitle",
		"goldtostartclan"=>"Gold to found a clan,int",
		"gemstostartclan"=>"Gems to found a clan,int",
		"refereraward"=>"Points for a referral,int",
		"referminlevel"=>"Level a referred player must reach,int",

		"Housekeeping (deletes data),title",
		"Daily maintenance deletes what these allow, at its next run after a change. A lower number deletes more. A save that changes one of them asks first and says how much it would delete.,note",
		"expirecontent"=>"Delete comments and news older than this many days,int",
		// Maintenance task 12: bounded (lib/settings.php), so mail is always kept at least a day; 0 deleted all of it.
		"oldmail"=>"Delete player mail older than this many days,".$bounded('oldmail'),
		"expiretrashacct"=>"Delete accounts never signed in to after this many days,int",
		"expirenewacct"=>"Delete level 1 accounts idle for this many days,int",
		"expireoldacct"=>"Delete any account idle for this many days,int",

		"Languages and translation (advanced),title",
		"The game ships in English only. Enter each language as its two-letter code and its name, separated by commas, one pair after another: en,English for English alone, or en,English,de,Deutsch to offer German as well. List a language only once its translations are installed.,note",
		"serverlanguages"=>"Languages players can choose|en,English",
		"defaultlanguage"=>"Language for players who have not chosen one,enum,".$languages,
		"enabletranslation"=>"Use the translation engine,bool",
		"It is strongly recommended to leave this feature turned on.,note",
		"cachetranslations"=>"Keep translations in the data cache,bool",
		// Maintenance task 12: permacollect and tl_maxallowed, and the "Collecting untranslated texts now" line
		// (collecttexts), are off the form: nothing calls translator_check_collect_texts() in this version, so they have
		// no effect. Their rows stay (lib/translator.php still reads them).
	);
 // requirevalidemail is held off only while account mail is not on (Phase 6 task 13c, S11 decision 5); while it is on,
 // it saves as any other yes/no setting, in the same place.
 if (!array_key_exists('requirevalidemail', resurrection_locked_settings())) $setup['requirevalidemail']="Sign-ups confirm their address by mail,bool";
 return $setup;
}

/**
 * What Game Settings shows for each of its settings when no row is stored (Maintenance task 12): the default the game's
 * own code reads it with, so the form shows the value the game uses. SettingDescriptor::declare() would give a declared
 * default, the first choice, or the smallest allowed number (LOGINTIMEOUT showed 300 where the game reads 900). Where
 * the readers disagree, the fresh install's value (lib/installer/installer_default_settings.php), which the help calls
 * the default: gameadminemail (lib/systemmail.php reads postmaster@localhost), allowclans (bio.php reads false),
 * daysperday (the petition primer and FAQ read 2) and barkeep (the drinks module's settings label reads `)Cedrik).
 * serverlanguages keeps the fresh install's English only, though prefs.php reads 1.1.2's six-language list (a fresh
 * install and step 0008 store the row). pvpattlose and allowgoldtransfer are read as 15 and yes, while a fresh install
 * stores 10 and no, and superuseryommessage as lib/player_mail.php reads it, without the quotes a fresh install stores
 * around 'Petition for Help'. GameSettingsDefaultsTest checks each against the code that reads it.
 *
 * @return array<string, string> setting => the value shown when no row is stored
 */
function resurrection_core_defaults(): array {
	return [
		// Server and mail. No row for serverurl reads as no address (lib/server_url.php); none for update_check as on;
		// none for modlist_update and module_download as off (lib/compatible_list_update.php, lib/module_download.php); none for mailfromname as the game's
		// name (lib/systemmail.php, resurrection_mail_from_name()).
		'serverurl' => '', 'gameadminemail' => 'postmaster@localhost.com', 'mailfromname' => 'Legend of the Green Dragon', 'emailpetitions' => '0',
		'sourceurl' => 'https://github.com/Dragonsys/lotgd-resurrection-enhanced', 'impressum' => '', 'update_check' => '1', 'modlist_update' => '0', 'module_download' => '0',
		'account_mail_hourly' => '100', 'account_mail_staff' => '1',
		// Sign-in and security
		'csp_mode' => 'enforce', 'signin_fail_pair' => '5', 'signin_fail_address' => '20', 'signin_fail_account' => '50',
		'LOGINTIMEOUT' => '900', 'maxonline' => '0',
		// Sign-ups and accounts
		'allowcreation' => '1', 'signup_hourly' => '5', 'requireemail' => '0', 'requirevalidemail' => '0', 'blockdupeemail' => '0',
		'selfdelete' => '0', 'edittitles' => '1', 'spaceinname' => '0', 'allowoddadminrenames' => '0',
		// Chat and player mail
		'soap' => '1', 'maxcolors' => '10', 'postinglimit' => '1', 'comment_post_limit' => '6', 'comment_post_window' => '60',
		'officermoderate' => '0', 'mailsizelimit' => '1024', 'inboxlimit' => '50', 'onlyunreadmails' => '1', 'mail_send_limit' => '10',
		'mail_send_window' => '600',
		'superuseryommessage' => 'Asking an admin for gems, gold, weapons, armor, or anything else which you have not earned will not be honored.  If you are experiencing problems with the game, please use the Petition for Help link instead of contacting an admin directly.',
		// Home page and names
		'loginbanner' => 'Welcome to the realm. Sign in to continue your adventure, or create a character to begin one.',
		'homecurtime' => '1', 'homenewdaytime' => '1', 'homenewestplayer' => '1', 'motditems' => '5', 'maxlistsize' => '100',
		'villagename' => LOCATION_FIELDS, 'innname' => LOCATION_INN, 'barkeep' => '`tCedrik', 'barmaid' => '`%Violet', 'bard' => '`^Seth',
		'clanregistrar' => '`%Karissa', 'deathoverlord' => '`$Ramius', 'newspapername' => 'The Degolburg Herald', 'faqmodules' => '1',
		// Game day
		'daysperday' => '4', 'gameoffsetseconds' => '0',
		// Gameplay
		'turns' => '10', 'dropmingold' => '0', 'suicide' => '0', 'suicidedk' => '10', 'forestgemchance' => '25',
		'forestslumbonus' => '0', 'forestslumgem' => '0', 'forestslumevent' => '0',
		'forestnormalbonus' => '0', 'forestnormalgem' => '0', 'forestnormalevent' => '0',
		'forestthrillbonus' => '10', 'forestthrillgem' => '0', 'forestthrillevent' => '0',
		'forestsuicidebonus' => '25', 'forestsuicidegem' => '0', 'forestsuicideevent' => '0', 'disablebonuses' => '1',
		'forestexploss' => '10', 'autofight' => '0', 'autofightfull' => '0', 'multifightdk' => '10', 'multichance' => '25', 'addexp' => '5',
		'instantexp' => '0', 'maxattacks' => '4', 'allowpackofmonsters' => '1', 'multibasemin' => '2', 'multibasemax' => '3',
		'multislummin' => '0', 'multislummax' => '1', 'multithrillmin' => '1', 'multithrillmax' => '2', 'multisuimin' => '2',
		'multisuimax' => '4', 'automaster' => '1', 'multimaster' => '1', 'displaymasternews' => '1', 'specialtybonus' => '1',
		'humanforestbonus' => '2', 'humanminedeathchance' => '90',
		'resurrectionturns' => '-6', 'gravefightsperday' => '10', 'resurrectionfavor' => '100', 'ironmanmode' => '0', 'ironmanreturndays' => '1', 'forestchance' => '15', 'foreststreakstart' => '10', 'foreststreakstep' => '3', 'villagechance' => '0', 'gravechance' => '0',
		'gardenchance' => '0', 'innchance' => '0', 'innfee' => '5%', 'allowspecialswitch' => '1', 'bardvisits' => '1', 'bardhpgain' => '20',
		'bardburphploss' => '10', 'bardstringhploss' => '20', 'bardmingold' => '10', 'bardmaxgold' => '50', 'bardgoldloss' => '5',
		'bardmingems' => '1', 'bardmaxgems' => '1', 'pvp' => '1', 'pvpday' => '3',
		'pvpimmunity' => '5', 'pvpminexp' => '1500', 'pvpattgain' => '10', 'pvpattlose' => '15', 'pvpdefgain' => '10', 'pvpdeflose' => '5',
		'pvptimeout' => '600', 'pvpminpurse' => '25', 'enablecompanions' => '1', 'companionsallowed' => '1', 'companionslevelup' => '1', 'allowfeed' => '0',
		'allowclans' => '1',
		// Economy
		'newplayerstartgold' => '50', 'maxrestartgold' => '300', 'maxrestartgems' => '10', 'nointerest' => '0', 'fightsforinterest' => '4', 'maxinterest' => '10',
		'mininterest' => '1', 'maxgoldforinterest' => '100000', 'borrowperlevel' => '20', 'allowgoldtransfer' => '1', 'transferperlevel' => '25',
		'mintransferlev' => '3', 'transferreceive' => '3', 'maxtransferout' => '25', 'goldtostartclan' => '10000', 'gemstostartclan' => '15',
		'refereraward' => '25', 'referminlevel' => '4',
		// Housekeeping (deletes data)
		'expirecontent' => '180', 'oldmail' => '14', 'expiretrashacct' => '1', 'expirenewacct' => '10', 'expireoldacct' => '45',
		// Languages and translation (advanced)
		'serverlanguages' => 'en,English', 'defaultlanguage' => 'en', 'enabletranslation' => '1', 'cachetranslations' => '0',
	];
}
