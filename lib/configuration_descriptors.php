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
 * pvptimeout, which code read but the form never offered.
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
		"emailpetitions"=>"Mail each new petition to the sender address,bool",
		"sourceurl"=>"Source code address|https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection",
		"impressum"=>"About the operator,textarea",
		// Maintenance task 7: the daily update check (lib/update_check.php), on by default; its status is shown beside the
		// setup checklist.
		"update_check"=>"Check for new releases once a day,bool",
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
		"mailsizelimit"=>"Longest player mail in bytes,int",
		"inboxlimit"=>"Most messages in an inbox,int",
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
		"resurrectionturns"=>"Change to forest fights after a resurrection,amount",
		"gravefightsperday"=>"Graveyard fights per day,".$bounded('gravefightsperday').'|10',
		"Random events,subtitle",
		"forestchance"=>"Chance of a special event in the forest (percent),range,0,100,1",
		"villagechance"=>"Chance of a special event in a village (percent),range,0,100,1",
		"gravechance"=>"Chance of a special event in the graveyard (percent),range,0,100,1",
		"gardenchance"=>"Chance of a special event in the gardens (percent),range,0,100,1",
		"The inn,subtitle",
		"innchance"=>"Chance of a special event in the inn (percent),range,0,100,1",
		"innfee"=>"Fee for paying for a room from the bank,amount",
		"allowspecialswitch"=>"The barkeep can change a player's specialty,bool",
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
		"oldmail"=>"Delete player mail older than this many days,int",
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
		"permacollect"=>"Always collect untranslated texts,bool",
		"collecttexts"=>"Collecting untranslated texts now,viewonly",
		"tl_maxallowed"=>"Collect untranslated texts while fewer players than this are online,int",
	);
 // requirevalidemail is held off only while account mail is not on (Phase 6 task 13c, S11 decision 5); while it is on,
 // it saves as any other yes/no setting, in the same place.
 if (!array_key_exists('requirevalidemail', resurrection_locked_settings())) $setup['requirevalidemail']="Sign-ups confirm their address by mail,bool";
 return $setup;
}
