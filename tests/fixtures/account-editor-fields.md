# The account editor's fields

The account editor's field table, read by `tests/tooling/test_account_editor_http.py`: each field's tab, its name, its
old label in 1.1.2, its label and help today, its input type and whether staff can edit it. It was first recorded in
maintenance task 21 and changed in task 22 (six small fixes); those records were removed in maintenance task 39 and are
in the repository's history. Task 151 added the three Ironman rows on the While dead tab, and task 156 changed the help
of the favor row so that it names the price a realm can set. Task 171 added the two Mystical Powers rows on the Stats tab, when
the game took over the numbers 1.1.2 kept as that module's preferences.

## The account editor

| Tab | Field | 1.1.2 label | New label | Help | Type | Editable |
| --- | --- | --- | --- | --- | --- | --- |
| Account | `acctid` | User id | Account ID |  | Read-only | No |
| Account | `login` | Login | Login name | The name the player signs in with. | Text | Yes |
| Account | `newpassword` | New Password | New password | Leave it empty to keep the password. A new password signs the account out of every session. | Password | Yes |
| Account | `emailaddress` | Email Address | Email address | A new address here starts unconfirmed. | Text | Yes |
| Account | `emailconfirmed` | (new) | Address confirmed |  | Read-only | No |
| Account | `locked` | Account Locked | Locked | Yes: the account cannot sign in, is signed out on its next page, and is left out of the player lists, mail, bank transfers and player fights. | Yes or No | Yes |
| Account | `banoverride` | Override Bans for this account | Never stopped by a ban | Yes: a ban on the address or computer the account uses does not stop it. An account with a staff flag (other than the New Day link, debug output or never expires) is never stopped either. | Yes or No | Yes |
| Account | `referer` | ID of player who referred this player | Referred by | The account ID of the player who referred this one; 0 for nobody. Only staff with the Contributor points flag can change it. | Number | With the Contributor points flag; read-only without it |
| Account | `refererawarded` | Has the referring player been awarded points | Referral reward given | Yes once the referring player has had their referral points: when this character first reached the referral level or killed the dragon. | Read-only | No |
| Character | `name` | Character Name (Do NOT include ANY title information) | Character name | The name alone. Its title is added in front of it. | Text | Yes |
| Character | `title` | Dragonkill Title (prepended to name if Custom Title unset) | Dragon kill title | Given at each dragon kill. It stands in front of the name while there is no custom title. | Text | Yes (a hidden field while titles cannot be edited, `edittitles`) |
| Character | `ctitle` | Custom Title (prepended to name if set) | Custom title | When set, it stands in front of the name instead of the dragon kill title. | Text | Yes |
| Character | `sex` | Sex | Sex |  | Choice | Yes |
| Character | `age` | Days since level 1 | Age in days | One more each new day; back to 0 at each dragon kill. | Number | Yes |
| Character | `dragonkills` | How many times has slain the dragon | Dragon kills |  | Number | Yes |
| Character | `dragonage` | How old when last killed dragon | Age at the last dragon kill | The age in days the character had when it last killed the dragon. The Hall of Fame shows it. | Number | Yes |
| Character | `bestdragonage` | Youngest days when killed dragon | Fewest days to a dragon kill | The lowest age at any dragon kill; the Hall of Fame ranks by it. 0 until the first kill. | Number | Yes |
| Character | `pk` | Has user attacked in pvp? | Has attacked another player | A new character is safe from other players for its first days and its first experience (the PvP immunity settings), but only while this is No. | Yes or No | Yes |
| Character | `bio` | Bio | Bio | The text on the character's bio page. | Text | Yes |
| Stats | `level` | Level | Level |  | Number | Yes |
| Stats | `race` | Race | Race | Human, Elf, Dwarf or Troll. Empty makes the player choose one at their next new day. | Text | Yes |
| Stats | `specialty` | Specialty | Specialty | Undecided makes the player choose one at their next new day. | Choice | Yes |
| Stats | `mysticskill` | (new, maintenance task 171; 1.1.2's Skill points in Mystical Powers, a module preference) | Mystical Powers skill points | Up to 999999999. Each dragon kill sets them back to 0. | Number | Yes |
| Stats | `mysticuses` | (new, maintenance task 171; 1.1.2's Uses of Mystical Powers allowed, a module preference) | Mystical Powers uses left today | Up to 999999999. Each new day sets them again from the skill points. | Number | Yes |
| Stats | `experience` | Experience | Experience |  | Number | Yes |
| Stats | `hitpoints` | Current Hitpoints | Hitpoints | The character's hitpoints now. | Number | Yes |
| Stats | `maxhitpoints` | Max Hitpoints | Maximum hitpoints |  | Number | Yes |
| Stats | `turns` | Turns left | Turns left today | Forest fights the character can still take today. Each new day sets them again. | Number | Yes |
| Stats | `playerfights` | Playerfights left | Player fights left today | Each new day sets them again. | Number | Yes |
| Stats | `attack` | Attack (includes weapon damage) | Attack | Includes the damage of the weapon. | Number | Yes |
| Stats | `defense` | Defense (includes armor defense) | Defense | Includes the defense of the armor. | Number | Yes |
| Stats | `spirits` | Spirits (display only) | Spirits | Shown on the stats panel only. Each new day draws it again and adds it to that day's turns; a resurrection sets Resurrected. | Choice | Yes |
| Stats | `resurrections` | Resurrections | Resurrections | How many times the character has been resurrected. | Number | Yes |
| Stats | `location` | Where is the user currently | Location | The name of the place the character is in. | Text | Yes |
| While dead | `deathpower` | Favor with (the overlord of death) | Favor with Ramius | Earned in graveyard fights. A resurrection costs the favor price set in Game Settings (100 unless it was changed), a haunting 25, and restoring soul points costs some. | Number | Yes |
| While dead | `gravefights` | Grave fights left | Torments left today | Graveyard fights left today. Each new day sets them again. | Number | Yes |
| While dead | `soulpoints` | Soulpoints (HP while dead) | Soul points | Hitpoints while dead, for graveyard fights. Each new day sets them to 50 + 5 × level. | Number | Yes |
| While dead | `ironman` | (new, maintenance task 151) | Ironman | Yes: the character is an Ironman. Players turn it on themselves and cannot turn it off; the only way out is a new character. | Yes or No | Yes |
| While dead | `ironmandead` | (new, maintenance task 151) | Held among the dead | Yes while an Ironman's death is holding it: the new day and Ramius do not bring it back, and its hitpoints stay 0. Raising the hitpoints of a dead character lifts the hold. | Yes or No | Yes |
| While dead | `ironmandays` | (new, maintenance task 151) | New days spent dead | The new days the held Ironman has spent dead. It returns when they reach the realm's number of days. | Number | Yes |
| Gold and gear | `gems` | Gems | Gems |  | Number | Yes |
| Gold and gear | `gold` | Gold in hand | Gold in hand |  | Number | Yes |
| Gold and gear | `goldinbank` | Gold in bank | Gold in the bank | Below 0 is a debt to the bank. | Number | Yes |
| Gold and gear | `transferredtoday` | Number of transfers today | Transfers received today | Bank transfers this character has received today. At the daily limit it can receive no more; back to 0 each new day. | Number | Yes |
| Gold and gear | `amountouttoday` | Total value of transfers from player today | Gold sent today | Gold this character has sent by bank transfer today, against its daily limit (level × the transfer setting). Back to 0 each new day. | Number | Yes |
| Gold and gear | `weapon` | Weapon Name | Weapon |  | Text | Yes |
| Gold and gear | `weapondmg` | Damage of weapon | Weapon damage |  | Number | Yes |
| Gold and gear | `weaponvalue` | Purchase cost of weapon | Weapon price | What the character paid; the trade-in at the shop is based on it. | Number | Yes |
| Gold and gear | `armor` | Armor Name | Armor |  | Text | Yes |
| Gold and gear | `armordef` | Armor defense | Armor defense |  | Number | Yes |
| Gold and gear | `armorvalue` | Purchase cost of armor | Armor price | What the character paid; the trade-in at the shop is based on it. | Number | Yes |
| Daily and personal | `charm` | Charm | Charm |  | Number | Yes |
| Daily and personal | `seendragon` | Saw dragon today | Has sought the dragon today | Yes once the character (at level 15) has gone to seek the Green Dragon today; it cannot go again until the next new day. | Yes or No | Yes |
| Daily and personal | `seenmaster` | Seen master | Has challenged the master today | Yes once the character has challenged its master at the training ground today; a win sets it back to No. While it is Yes, the character cannot challenge again until the next new day. | Yes or No | Yes |
| Daily and personal | `hashorse` | Mount | Mount |  | Choice | Yes |
| Daily and personal | `fedmount` | Fed mount today | Mount fed today | Yes once the mount has been fed at the stables today. | Yes or No | Yes |
| Daily and personal | `boughtroomtoday` | Bought a room today | Paid for an inn room today | Yes once the character has paid for a room today; another room that day costs nothing. | Yes or No | Yes |
| Daily and personal | `marriedto` | Is married to the player with AcctID | Married to | 0: not married. 4294967295: the inn's barmaid (for a male character) or bard. Any other number: the account ID of the player character they married. Only a megauser can change it. | Number | Megauser only; read-only for others |
| Clan | `clanid` | Clan | Clan |  | Choice | Yes |
| Clan | `clanrank` | Clan Rank | Rank |  | Choice | Yes |
| Clan | `clanjoindate` | Clan Join Date | Joined on | The date and time, as YYYY-MM-DD HH:MM:SS; empty when not in a clan. | Text | Yes |
| Staff flags | `superuser` | Superuser Permissions | Staff flags | You can turn a flag on or off only if you hold it yourself, or if it is one that anyone with this page may set (the New Day link, debug output and the staff warning in mail). A megauser can set every flag. The others are greyed out, and a save leaves them as they are. * An account that holds a flag marked * is left out of the Hall of Fame and never expires. | Boxes | The flags the editor may set |
| Records and stored values | `regdate` | Registered on | Signed up on |  | Read-only | No |
| Records and stored values | `laston` | Last On (local time) | Last on (server time) |  | Read-only | No |
| Records and stored values | `lasthit` | Last New Day (time is in GMT not local) | Last new day (UTC) |  | Read-only | No |
| Records and stored values | `lastmotd` | Last MOTD date (local time) | Last message of the day read | The date of the newest message of the day the player has seen. | Read-only | No |
| Records and stored values | `lastip` | Last IP | Last IP address |  | Read-only | No |
| Records and stored values | `uniqueid` | Unique ID | Computer ID | The ID the game's cookie gave the player's browser; a ban can match it. | Read-only | No |
| Records and stored values | `gentime` | Sum of page gen times | Page build time | How long the server has spent building this account's pages in all. | Read-only | No |
| Records and stored values | `gentimecount` | Page hits | Pages viewed |  | Read-only | No |
| Records and stored values | `allowednavs` | Allowed Navs | Allowed links | The links the player may follow from the page they are on. | Read-only, decoded | No |
| Records and stored values | `dragonpoints` | Dragon points spent | Dragon points spent |  | Read-only, decoded | No |
| Records and stored values | `bufflist` | Buff List | Buffs |  | Read-only, decoded | No |
| Records and stored values | `prefs` | Preferences | Preferences |  | Read-only, decoded | No |
| Records and stored values | `donationconfig` | Donation buys | Contributor point purchases | Kept for modules; nothing in the shipped game writes it. | Read-only, decoded | No |
| Companions and fight | `companions` | List of companions | Companions |  | Read-only, decoded | No |
| Companions and fight | `badguy` | Last Badguy | Fight in progress |  | Read-only, decoded | No |
| (gone) | `beta` | Willing to participate in beta | (removed) |  | (none) | No |
