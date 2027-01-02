# Route inventory, 2026-10-22

The backbone of the final rescan: every request entry point the shipped code serves, who can reach it, whether it
changes state, and its status. Built at `c00f2d1` and updated by the candidate that adds this file (final rescan task 1);
final rescan task 2 updated the admin rows and `bio.php` (`RESCAN-TASK2-20261022.md`).

Several route families (the mercenary camp, the MOTD, the news delete link) turned up only by accident late in Phase 3.
A sweep for unbound SQL alone would not have found all of them, so this list starts from the routes, not from the SQL.

## How the list is built and kept

- Every page: each top-level `*.php` file and, since 2026-12-29, each page in `staff/` (named in the tables by its bare
  file name, its page key; 66 pages since 2026-12-29), every `op` and `subop` a page compares, chooses, switches on or links to (in any
  shipped file), the `lib/about` and `lib/petition` files a page includes by op, and every `op` and `subop` of the 24
  bundled modules (their run function, their events, and every `runmodule.php?module=` link).
- `tests/tooling/test_route_inventory.py` scans the source the same way and fails unless the tables below list exactly
  those pages, ops, subops and modules: a new page, op or module cannot appear without an entry, and a removed one cannot
  stay listed. It also checks every row's status and the counts.
- Other request parameters (for example `act`, `what`, `type`, `id`) are covered by the row of the op that reads them.
  The exception is a key that opens a separate entry point while `op` is empty: `pvp.php`'s `act=attack` has its own
  row, and the test lists such keys (`ENTRY_KEYS`) and checks their values the same way.

## Statuses

- **CLOSED**: the state change is authenticated and authorized by the server, a POST with CSRF and, where it can be
  repeated, a one-use intent bound to the state it was shown for; checked under lock in one transaction; SQL bound;
  output escaped. The evidence names the authority document and the HTTP test.
- **DISABLED**: refused before the game starts (410 for disabled features; 404 or 403 where noted). Never re-enabled.
  The 410 endpoints themselves were removed on 2026-10-24 (see the last section).
- **READ-ONLY**: changes no game state; its queries that take request input are bound and its output escaped.
- **OPEN**: something is missing, as stated. Every OPEN entry is a line on the `ROADMAP.md` Final rescan list.

"Player" means a signed-in, living or dead character as the page allows; "admin" names the superuser flag the page checks
with `check_su_access()`. Short names in the evidence column: `CRS` is `CORE-ROUTE-SECURITY.md`, `BMC` is
`BUNDLED-MODULE-CERTIFICATION.md`, tests are in `tests/tooling/test_web_application.py` unless named otherwise.

## Counts

| Status | Entries |
|---|---|
| CLOSED | 121 |
| DISABLED | 2 |
| READ-ONLY | 82 |
| OPEN | 0 |
| Total | 205 |

## Top-level pages

| Entry | Who | Changes state | Status | Evidence or gap |
|---|---|---|---|---|
| `about.php` | anyone | no | READ-ONLY | No query takes request input. |
| `about.php?op=license\|listmodules\|setup` | anyone | no | READ-ONLY | One file per op (`lib/about/about_<op>.php`); the module list query takes no request input. |
| `account.php` | anyone | no | READ-ONLY | Account mail's page (`PHASE6-TASK13A-20261112.md`). With no op or any op but `forgot`, `open`, `reset`, `resend` and `confirm`, and for every refused token or missing grant, one fixed page, status 400 ("This link has expired or was already used"); every response `Referrer-Policy: no-referrer`, `Cache-Control: no-store`, `X-Robots-Tag: noindex`; no referer record, no kept page; `tests/tooling/test_account_mail_http.py::test_every_unusable_link_gets_the_same_page`. |
| `account.php?op=forgot` | anyone | the requester's `account_mail_log` count; for an eligible account, a recovery token (replacing a live one) and one mail | CLOSED | Task 13b (`PHASE6-TASK13B-20261112.md`). GET: the form (one field, login or email address) while account mail is on, one line while it is off. POST with CSRF (else 403): the same page, status, headers and cookies whatever it matched, held to 1.5 seconds where the server cannot finish a response early; the work after the page: counted for the requester (10 an hour), then the lookup (a login, or an address verified for up to 5 accounts), eligibility (verified, not locked, banned or pending, staff only while `account_mail_staff` is on), the per-account, per-address and global limits, the 5-minute rule; `test_account_recovery_http.py::test_recovery_request_answers_the_same_for_every_account_state`, `MailRecoveryTest`. |
| `account.php?op=open` | anyone with a link from an account mail | the token's open count, a session grant (in a new session id), `account_mail_log` | CLOSED | GET only. The token (query `t`) is taken out of the request before `common.php`; counted for the requester (30 an hour), then the shape, the hash, unused, unexpired, opened fewer than 5 times and the account's authversion unchanged; exchanged for a 15-minute grant holding its hash, and a 303 to `account.php?op=confirm` with no body (`PHASE6-TASK13A-20261112.md`); since task 13b a recovery link too, only while account mail is on, with a 303 to `account.php?op=reset`; opening never uses the token up (`PHASE6-TASK13B-20261112.md`); since task 13c a verify or email change link too, only while account mail is on, with a 303 to `account.php?op=confirm` (`PHASE6-TASK13C-20261113.md`); `test_test_mail_round_trip_turns_account_mail_on`, `test_every_unusable_link_gets_the_same_page`, `test_recovery_link_opens_resets_and_leaves_no_secret`. |
| `account.php?op=confirm` | the session holding the grant | test mail confirmed: `account_mail_proof`, the account's `emailverified`, the token used; since 13c an address verified or changed | CLOSED | GET shows what Confirm does; POST with CSRF acts on the token in one transaction (locked, rechecked: live, the account's address the one mailed, the pending test mail, the serverurl and sender unchanged) and rotates the session. Only the `mailtest` purpose in 13a (`PHASE6-TASK13A-20261112.md`); `test_test_mail_round_trip_turns_account_mail_on`.. Task 13c (`PHASE6-TASK13C-20261113.md`): a verify grant sets `emailverified` to the address and clears the pending sign-up marker, in one transaction on the address and authversion conditions; an email change grant also needs its companion row live and the account still at the old address, rechecks blockdupeemail and changes the address on the same conditions (one row or nothing); then the notice to the old verified address after the page. A visitor signed in as another account gets "Sign out first"; `test_account_verification_http.py::test_signup_verification_and_resend`, `test_email_change_needs_password_and_confirmation`, `MailVerificationTest`, `MailEmailChangeTest`. |
| `account.php?op=resend` | the session holding a resend grant from a correct sign-in of a pending sign-up | `account_mail_log`; a verify token (replacing a live one) and one mail | CLOSED | Task 13c (`PHASE6-TASK13C-20261113.md`). `login.php` grants it (10 minutes, in a new session id) only after the correct password of an account whose address is not yet confirmed while account mail is on. GET: "Confirm your email address first" and the button; without a live grant, the expired page. POST with CSRF: the verify mail within the per-account, per-address and global limits; `test_account_verification_http.py::test_signup_verification_and_resend`, `MailVerificationTest::testPendingSignupCannotSignInWhileAccountMailIsOn`. |
| `account.php?op=reset` | the session holding a recovery grant | the account's password, `authversion` and `loggedin`; every recovery token of the account used | CLOSED | Task 13b (`PHASE6-TASK13B-20261112.md`). GET: with a live grant whose token is still live, the form (two password fields); else the expired page. A visitor signed in as another account gets "Sign out first" and nothing changes. POST with CSRF, in one transaction: the token and the account locked and rechecked (live, unlocked, the address the mail went to, staff only while allowed), the update on the authversion condition, every live recovery token used; then the session rotated, a game log line, the notice mail after the page, and after a staff reset a game mail to every other megauser. The player is not signed in; `test_recovery_link_opens_resets_and_leaves_no_secret`, `test_two_resets_at_once_one_wins`, `test_a_visitor_signed_in_as_another_account_must_sign_out_first`, `test_staff_recovery_sends_notices_and_the_switch_excludes_staff`. |
| `armor.php` | player | no | READ-ONLY | Listing bound (`EQUIPMENT-PURCHASE-AUTHORITY-20261015.md`). |
| `armor.php?op=buy` | player | gold, armor | CLOSED | `EQUIPMENT-PURCHASE-AUTHORITY-20261015.md`; `test_weapon_and_armor_purchase_authority_http`. |
| `armoreditor.php` | admin SU_EDIT_EQUIPMENT | no | READ-ONLY | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; the dragon kill links are its filter, at the same `level=` addresses; `test_world_admin_http.py::test_the_weapon_and_armor_filters_by_dragon_kills_keep_their_addresses`. |
| `armoreditor.php?op=add\|edit\|save\|del` | admin SU_EDIT_EQUIPMENT | armor rows | CLOSED | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`; `test_weapon_and_armor_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. |
| `badnav.php` | player | navigation only | READ-ONLY | Rebuilds the allowed navigation from the stored page; the query takes no request input. |
| `badword.php` | admin SU_EDIT_COMMENTS | no | READ-ONLY | The word lists; no request input in SQL. Maintenance task 16 (`MAINT16-20261203.md`): titled Nasty words; each list closed, naming its count, and opens without script; the note names the setting by its Settings label and links to it for SU_EDIT_CONFIG; `test_world_admin_http.py::test_nasty_words_keeps_its_lists_closed_and_finds_a_word_without_script`. |
| `badword.php?op=test` | admin SU_EDIT_COMMENTS | no | READ-ONLY | Shows the censor's result for a posted word; writes nothing; a POST with CSRF since rescan task 2 (`RESCAN-TASK2-20261022.md`). |
| `badword.php?op=find` | admin SU_EDIT_COMMENTS | no | READ-ONLY | Maintenance task 16 (`MAINT16-20261203.md`): Find a word in the lists: shows the words of both lists that hold a posted text (at most 255 characters), the lists open; writes nothing; a POST with CSRF, as Test is; `test_world_admin_http.py::test_nasty_words_keeps_its_lists_closed_and_finds_a_word_without_script`. |
| `badword.php?op=add\|remove\|addgood\|removegood` | admin SU_EDIT_COMMENTS | nastywords | CLOSED | `RESCAN-TASK2-20261022.md`: POST with CSRF and a one-use intent bound to the list as shown; locked, checked and rewritten in one transaction, bound; 1.1.2's stored word format; `test_badword_editor_authority_http`. |
| `bank.php` | player | no | READ-ONLY | `BANK-AUTHORITY-20261015.md`. |
| `bank.php?op=deposit\|depositfinish\|withdraw\|withdrawfinish\|borrow\|transfer\|transfer2\|transfer3` | player | gold, bank, transfers | CLOSED | `BANK-AUTHORITY-20261015.md`; `test_bank_deposit_withdraw_and_borrow_authority_http`, `test_bank_transfer_authority_http`. |
| `bio.php` | anyone | no | READ-ONLY | Queries bound (`CONTENT-EDITORS-PART3-AUTHORITY-20261017.md`); `ret` returns only to a known on-site page, else the warrior list (`RESCAN-TASK2-20261022.md`); `RescanTask2Test` (PHPUnit), `test_bio_return_link_stays_on_known_pages_http`. |
| `bios.php` | admin SU_EDIT_COMMENTS | no | READ-ONLY | `BIO-DONATION-ADMIN-AUTHORITY-20261016.md`. Maintenance task 15 (`MAINT15-20261203.md`): plain headings, each list a list, a line in words when a list is empty; Block and Unblock are named buttons; `test_players_admin_http.py::test_bios_say_when_a_list_is_empty`. |
| `bios.php?op=block\|unblock` | admin SU_EDIT_COMMENTS | bio | CLOSED | `BIO-DONATION-ADMIN-AUTHORITY-20261016.md`; `test_bio_moderation_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Block: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; Unblock asks nothing; `test_staff_questions_http.py::test_the_moderation_blocks_ask_on_a_page_from_the_server`. |
| `clan.php` | player | clan housekeeping | CLOSED | `CLAN-MEMBERSHIP-AUTHORITY-20261015.md`, `CLAN-TEXT-MODERATION-AUTHORITY-20261015.md`; `test_clan_housekeeping_on_view_http`, `test_clan_detail_rename_and_block_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): a staff member's Save & Block public description on a clan's page (`clan.php?detail=N`): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_the_moderation_blocks_ask_on_a_page_from_the_server`. Maintenance task 21 (`MAINT21-20261204.md`): the clan page's title shows the short name as text ("Clan Membership for Name <Short>"), and "Updating clan names" only when a name changed; `test_player_questions_http.py::test_the_clan_page_title_shows_the_short_name_and_says_updating_only_on_a_change`. |
| `clan.php?op=list\|waiting\|apply\|new\|withdraw\|withdrawconfirm\|membership\|motd` | player | clan membership and text | CLOSED | Same documents; `test_clan_creation_application_and_withdrawal_http`, `test_clan_rank_and_removal_authority_http`, `test_clan_motd_description_and_say_authority_http`. Maintenance task 21 (`MAINT21-20261204.md`): `membership` with `clanaction=remove`: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), naming the member, which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; Promote, Demote and Step down act on the press, as before; `test_player_questions_http.py::test_removing_a_member_from_your_clan_asks_on_a_page_from_the_server`. |
| `companions.php` | admin SU_EDIT_MOUNTS | no | READ-ONLY | `CONTENT-EDITORS-PART3-AUTHORITY-20261017.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; Availability offers only the places the game has, and a stored place it lacks shows as available nowhere and is kept by a save; the active row says to deactivate first; `test_world_admin_http.py::test_no_editor_offers_a_place_the_game_lacks_and_a_stored_one_shows_as_available_nowhere`. |
| `companions.php?op=add\|edit\|save\|del\|take\|activate\|deactivate&subop=module` | admin SU_EDIT_MOUNTS | companion rows, players' companions, module preferences | CLOSED | `CONTENT-EDITORS-PART3-AUTHORITY-20261017.md`; `test_mount_and_companion_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. |
| `configuration.php` | admin SU_EDIT_CONFIG | no | READ-ONLY | Typed editor (`CRS`, configuration row). |
| `configuration.php?op=accountmail` | admin SU_EDIT_CONFIG | no | READ-ONLY | Account mail's status: the switch and whether it is in effect, the transport, serverurl and the sender with whether each is usable, the administrator's own address, the last and the confirmed test mail, the last 24 hours' counts and the hourly limit; the conditions that are not met (`PHASE6-TASK13A-20261112.md`); `test_test_mail_round_trip_turns_account_mail_on`. |
| `configuration.php?op=accountmail_test\|accountmail_on\|accountmail_off` | admin SU_EDIT_CONFIG | a test mail to the signed-in administrator's own address (a token, `account_mail_pending`, `account_mail_log`), the `account_mail` switch | CLOSED | POST with CSRF and a one-use action token bound to the account and the switch's state; the test mail at most 5 an hour; on only while every condition holds, off always; each change in the game log (`PHASE6-TASK13A-20261112.md`); `test_test_mail_round_trip_turns_account_mail_on`, `test_forged_host_never_reaches_a_mail`. |
| `configuration.php?op=accountmail_staff_on\|accountmail_staff_off` | admin SU_EDIT_CONFIG | the `account_mail_staff` setting | CLOSED | Task 13b, decision 3 (`PHASE6-TASK13B-20261112.md`). POST with CSRF and a one-use action token bound to the account, the switch and the staff switch's state; whether staff accounts may recover their password by mail; each change in the game log; `test_staff_recovery_sends_notices_and_the_switch_excludes_staff`. |
| `configuration.php?op=confirm` | admin SU_EDIT_CONFIG | settings | CLOSED | Maintenance task 11 (`MAINT11-20261202.md`): the answer to Game Settings' confirmation page, shown when a save changes a setting marked Asks first. POST with CSRF and a one-use action token (`settings-core-confirm`) bound to the form the save was made from and exactly the changes the page carries; Cancel saves nothing and shows the form with those values, Confirm saves them and logs each change as a save does; a changed or replayed confirmation is refused with 409 and changes nothing; `test_game_settings_http.py::test_each_dangerous_setting_asks_first`. Since maintenance task 12 (`MAINT12-20261202.md`) the form is what it showed, kept in the session, and the page carries only the save's changes, so Confirm saves nothing else; `test_game_settings_http.py::test_the_confirmation_lists_and_saves_only_the_changes`. |
| `configuration.php?op=updatecheck_now\|modlist_now` | admin SU_EDIT_CONFIG | `update_check_last` or `modlist_update_last` (and the kept list in `compatible_list`), the game log | CLOSED | Maintenance task 124 (`MAINT124-20261220.md`): Game Settings' "Check for an update now" and "Download the list now". POST with CSRF and a button's own one-use action token (`update-check-now`, `compatible-list-now`), run under a lock of its own, refused with 429 while daily maintenance runs or the same check ran under a minute ago (manual or automatic); a GET, a reload or a replayed token runs nothing; `test_update_check_http.py::test_check_now_runs_the_update_check_at_once`, `test_update_check_http.py::test_download_now_runs_the_list_download_at_once`. |
| `configuration.php?op=save\|modulesettings` | admin SU_EDIT_CONFIG | settings | CLOSED | `CRS`; `test_shared_typed_settings_http`. Since maintenance task 11 a save of Game Settings that changes a setting marked Asks first saves nothing and answers with the confirmation page (`op=confirm`); `test_game_settings_http.py::test_an_ordinary_change_saves_and_logs_as_before`, `test_game_settings_http.py::test_each_dangerous_setting_asks_first`. Since maintenance task 12 (`MAINT12-20261202.md`) a save of Game Settings stores and logs only the settings changed from what the form showed, which the session keeps with the form's one-use action token, and one the game cannot take is refused on the form with 400 and changes nothing; `test_game_settings_http.py::test_a_save_stores_and_logs_only_what_changed`. |
| `configuration.php?op=privacy` | admin SU_EDIT_CONFIG | no | READ-ONLY | Maintenance task 67 (`MAINT67-20261211.md`): the Privacy Policy's editor, the text in use in a box, the format and the placeholders; `test_privacy_policy_http`. |
| `configuration.php?op=privacy_save\|privacy_default` | admin SU_EDIT_CONFIG | the `game_texts` row `privacy` | CLOSED | Maintenance task 67 (`MAINT67-20261211.md`). POST with CSRF and a one-use action token bound to the text the page showed; save a checked text (refused with 400 when empty, not text or too long) or remove the row; each change in the game log; `test_privacy_policy_http`. |
| `configuration.php?op=gamelist` | admin SU_EDIT_CONFIG | no | READ-ONLY | Maintenance task 137 (`MAINT137-20261221.md`): the Game List's status, the last request to the list, the form, the Join and Leave links and, while listed, the listing as published; `test_game_list_http.py::test_the_page_lists_the_game_and_the_listing_follows_it`. |
| `configuration.php?op=gamelist_save` | admin SU_EDIT_CONFIG | the `game_list_*` settings, the `game_texts` row `game_list_text`, `game_list_result`, the game log; one POST to the list's `/register` or `/unregister` | CLOSED | Maintenance task 137. POST with CSRF and a one-use action token bound to the choices as shown (403 bad token, 409 stale or repeated); every value checked and the listing validated before anything is stored, a refusal is 400 and stores nothing; the request to the list goes after the save and never undoes it; `test_game_list_http.py::test_every_change_is_a_post_with_both_tokens_and_a_refusal_changes_nothing`, `test_game_list_http.py::test_a_bad_value_is_refused_with_its_reason_and_nothing_is_stored`, `test_game_list_http.py::test_a_refusal_or_a_list_that_does_not_answer_never_blocks_the_save`. |
| `configuration.php?op=gamelist_register` | admin SU_EDIT_CONFIG | `game_list_result`; one POST to the list's `/register` | CLOSED | Maintenance task 137: Register again. POST with CSRF and a one-use action token bound to the choices as shown; sends nothing while the listing is off or the game has no public address; `test_game_list_http.py::test_register_again_sends_once_more_with_both_tokens_and_only_while_the_listing_is_on`. |
| `configuration.php?op=maintenance` | admin SU_EDIT_CONFIG | no | READ-ONLY | Maintenance task 148 (`MAINT148-20261223.md`): whether the game is open or closed for maintenance, what closing does, and the form with the message and the Close the game or Open the game button; `test_maintenance_http.py::test_the_form_closes_the_game_logs_it_and_opens_it_again`. |
| `configuration.php?op=maintenance_save` | admin SU_EDIT_CONFIG | the `maintenance_closed` setting, the `game_texts` row `maintenance_text`, the game log | CLOSED | Maintenance task 148. POST with CSRF and a one-use action token bound to the state shown (403 bad token, 409 stale or repeated); the button pressed is the action (close, open, message), an unknown one is refused with 400; a message that is not plain text or over 200 characters is refused with 400 and nothing is stored; closing is refused for an account the closed game would shut out; each change in the game log; `test_maintenance_http.py::test_a_refused_request_changes_nothing`, `test_maintenance_http.py::test_a_repeated_or_stale_form_is_refused`, `test_maintenance_http.py::test_a_staff_member_the_closed_game_would_shut_out_may_not_close_it`. |
| `configuration.php?op=webcron` | admin SU_EDIT_CONFIG | no | READ-ONLY | Web maintenance's status: whether it is on, when the address was made and last used, and the last maintenance result; never the address (`PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md`); `test_webcron_rotation_stops_the_old_address`. |
| `configuration.php?op=webcron_on\|webcron_off\|webcron_new` | admin SU_EDIT_CONFIG | web maintenance settings (a new secret's hash, or none) | CLOSED | POST with CSRF; the new address is shown once, on the page that made it; a new address or off stops the old one at once; each change in the game log (`PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md`); `test_webcron_rotation_stops_the_old_address`. Maintenance task 20 (`MAINT20-20261204.md`): `webcron_new` and `webcron_off`: the first press (the same POST, its CSRF checked) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), with a fresh CSRF token; only its answer (`confirmed=1`, any other value 400) acts; `webcron_on` asks nothing; `test_staff_questions_http.py::test_web_maintenance_new_address_and_turn_off_ask`. |
| `create.php` | anonymous | no | READ-ONLY | The account form. |
| `create.php?op=create` | anonymous | account | CLOSED | POST + CSRF, bound (`MODERN-CORE-CHECKPOINT-20260913-PHASE2.md`); `test_create_login_rotate_render_logout`. Since task 13c, while `requirevalidemail` is effectively on (only while account mail is on): the address is required and valid, sign-ups are counted per requester (5 an hour), the account is made pending and the verify mail goes after the page; `test_account_verification_http.py::test_signup_verification_and_resend`. |
| `create.php?op=val` | anonymous | no | DISABLED | 410: 1.1.2's email validation link stays disabled (since task 13c addresses are confirmed through `account.php`). `op=forgot` (legacy recovery) is removed since 2026-10-24 and is refused as an unknown op (400); `test_create_login_rotate_render_logout`. |
| `creatures.php` | admin SU_EDIT_CREATURES | no | READ-ONLY | `CONTENT-EDITORS-PART2-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; the levels are its filter, each with its count, at the same `level=` addresses; `test_world_admin_http.py::test_the_creature_level_filter_counts_and_filters_and_keeps_its_addresses`. |
| `creatures.php?op=search\|add\|edit\|save\|del\|picture\|picturedel&subop=module` | admin SU_EDIT_CREATURES | creature rows, module preferences | CLOSED | `CONTENT-EDITORS-PART2-AUTHORITY-20261016.md`; `test_creature_and_master_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. Maintenance task 153 (`MAINT153-20261225.md`, issue #223): `op=picture` uploads a picture for the creature and `op=picturedel` removes it (`lib/image_upload.php`): each is a POST with the CSRF token and a one-use token bound to the creature and the picture in use now, so a GET is a 405; the upload is a multipart form whose file is judged by its contents and written as a fresh WebP under a name the game makes (`assets/uploads/creature/<number>.webp`); a replacement and a removal ask on a page from the server and change nothing until answered; a delete of the creature deletes its picture; staff without the editor's own flag are refused (`UploadedImageTest.php`, `ArtUploadTest.php`, `test_uploaded_pictures_http.py`). |
| `cron.php` | CLI only | maintenance | DISABLED | A web request gets 404 (`COMPLETION-REPORTING-20261017.md`); `test_disabled_endpoints.py::test_web_cron_rejected_on_repeated_requests`. |
| `donators.php` | admin SU_EDIT_DONATIONS | no | READ-ONLY | `BIO-DONATION-ADMIN-AUTHORITY-20261016.md`. |
| `donators.php?op=add1\|add2` | admin SU_EDIT_DONATIONS | donation points | CLOSED | `BIO-DONATION-ADMIN-AUTHORITY-20261016.md`; `test_donation_admin_authority_http`. |
| `dragon.php` | player | combat, rewards | CLOSED | `DRAGON-AUTHORITY-20260926.md`; `test_dragon_transitions_rewards_and_rollback`. |
| `dragon.php?op=prologue1` | player | Dragon kill outcome | CLOSED | `DRAGON-AUTHORITY-20260926.md`; `test_dragon_transitions_rewards_and_rollback`. |
| `forest.php` | player | events | CLOSED | `ORDINARY-FOREST-COMBAT-20260927.md`; `test_ordinary_forest_search_escape_and_event_handoff`. |
| `forest.php?op=search\|fight\|run\|newtarget\|dragon\|specialty` | player | combat | CLOSED | `ORDINARY-FOREST-COMBAT-20260927.md`, `SERIALIZED-SCHEMAS-PART4-20261022.md`; `test_ordinary_forest_http_authority_and_context`, `test_forest_specialty_post_authority_and_rollback`. |
| `game_listing.php` | anyone (the list) | no | READ-ONLY | Maintenance task 137 (`MAINT137-20261221.md`): the Game List's listing, reached as `/.well-known/game-listing.json` by the sample server rules. GET and HEAD only; answers before the session starts with no cookie, 200 and the listing while the game is listed, otherwise the same plain 404; makes no outgoing request; `test_game_list_http.py::test_the_listing_is_a_plain_404_unless_the_game_is_listed`. |
| `gamereset.php` | admin SU_MEGAUSER | no | READ-ONLY | Maintenance task 117 (`MAINT117-20261218.md`): the Reset game page (what goes and what stays for each kind, a form for each); a request from any account without the flag is refused (403); `test_game_reset_http`. |
| `gamereset.php?op=run` | admin SU_MEGAUSER | every account's character columns, the clans, the news, module data and, for a new game, every player account with its mail, comments, petitions and module data; the `seasons` row; the game log | CLOSED | Maintenance task 117 (`MAINT117-20261218.md`). POST with CSRF and a one-use action token bound to the account and the season number; the administrator's own password (five wrong ones lock the page for fifteen minutes) and the typed word RESET; the closed sign and the maintenance and reset locks; all changes in one transaction, a failure rolls back; every value bound; `test_game_reset_http`, `GameResetTest`. |
| `gamelog.php` | admin SU_EDIT_CONFIG | no | READ-ONLY | `RESCAN-TASK2-20261022.md`: `cat` and `start` checked and bound; the category links encoded and escaped; `test_gamelog_and_referers_authority_http`. Maintenance task 17 (`MAINT17-20261203.md`): the categories are a filter on the page, with a find (`q`) and a date range (`from`, `to`), all GET and checked (400 otherwise), bound, paged; outside forced navigation as `untranslated.php` is, so any address of it can be linked or bookmarked; `test_records_admin_http.py`. |
| `gardens.php` | player | commentary | CLOSED | Commentary through the shared helper (`MODERN-CORE-CHECKPOINT-20260913-PHASE2.md`); `SecurityIntegrationTest::testCommentaryAuthorizationAndRawStorage`. No bundled gardens event. |
| `getready.php` | player (alive) | gold, hit points, bank | CLOSED | Maintenance task 95 (`MAINT95-20261215.md`): the village's "Get Ready for the Forest": a GET shows the healer's price, the bank balance and the shops' better items and changes nothing; the POST (CSRF, a one-use intent bound to the purse, hit points, level, companions, bank balance and the healer's price) heals to full (`resurrection_healer_potion(100)`) and then deposits what is left less the gold to keep (`resurrection_bank_deposit()`), in one locked transaction; `test_get_ready_http`. |

| `graveyard.php` | player (dead) | no | READ-ONLY | `GRAVEYARD-COMBAT-AUTHORITY-20260927.md`. With a pending event (no bundled module has a Graveyard event) or a developer's `eventhandler`, the page renders the header and the Drinks reset below. |
| `graveyard.php?op=search\|fight\|run` | player (dead) | torment combat | CLOSED | `GRAVEYARD-COMBAT-AUTHORITY-20260927.md`; `test_graveyard_search_round_authority_and_replay`, `test_graveyard_victory_defeat_and_late_rollback`. |
| `graveyard.php?op=enter` | player (dead) | drunkenness reset on view (1.1.2, kept) | READ-ONLY | The mausoleum; no query takes request input. The page header runs the bundled Drinks `header-graveyard` hook, which sets `drunkeness` to 0 as 1.1.2 did on every Graveyard page: one bound write of a fixed value, kept as 1.1.2 behavior (`PHASE3-MERGE-GATE-20261023.md`, merge gate findings). Reached only through an issued link; a living player is sent to `badnav.php` first. |
| `graveyard.php?op=question` | player (dead) | no | READ-ONLY | Ramius's question; no query takes request input. The header hook runs only inside the ritual's settlement (`RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md`). |
| `graveyard.php?op=haunt\|haunt2\|haunt3` | player (dead) | favor, haunt; drunkenness reset on view (1.1.2, kept) | CLOSED | `HAUNT-AUTHORITY-20261016.md`; `test_graveyard_haunt_authority_http`. The view's Drinks reset is kept 1.1.2 behavior, as on `op=enter`. |
| `graveyard.php?op=restore` | player (dead) | favor, soul; drunkenness reset on view (1.1.2, kept) | CLOSED | `RESTORE-PREFS-AUTHORITY-20261016.md`; `test_graveyard_restore_authority_http`. The view's Drinks reset is kept 1.1.2 behavior, as on `op=enter`. |
| `graveyard.php?op=resurrection` | player (dead) | resurrection | CLOSED | `RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md`; `test_ramius_strict_transport_replay_and_multiple_forms`. |
| `gypsy.php` | player | no | READ-ONLY | The price; closes a paid seance (this task). |
| `gypsy.php?op=pay` | player | gold | CLOSED | This task: GET asks; POST + CSRF + intent bound to the price and purse; server price; locked transaction (`CRS`, 2026-10-22 paid services); `test_gypsy_seance_authority_http`. |
| `gypsy.php?op=talk` | player who paid, or SU_EDIT_COMMENTS | commentary | CLOSED | This task: open only after a paid seance in this session, until the player snaps out of it, or to comment moderators; `test_gypsy_seance_authority_http`. |
| `healer.php` | player | hit points clamp | CLOSED | This task. As in 1.1.2, hit points above the maximum are set back to it for free (no request input). The return target is `''` or `village.php`; `test_healer_potion_and_companion_authority_http`. |
| `healer.php?op=buy\|companion` | player | gold, hit points, companion | CLOSED | This task: GET asks; POST + CSRF + intent; potion size from a fixed list; server price (the URL's `compcost` is ignored); locked transaction; `test_healer_potion_and_companion_authority_http`. |
| `hof.php` | player | no | READ-ONLY | This task: `op`, `subop` and `page` checked; the page LIMIT bound; `test_list_hall_of_fame_and_news_bound_requests_http`. |
| `hof.php?op=seasons` | player | no | READ-ONLY | Maintenance task 117 (`MAINT117-20261218.md`): Past seasons, the record of each season a staff reset ended, newest first; no request value reaches SQL (a fixed `LIMIT`, bound) and every name is escaped; `test_game_reset_http`. |
| `hof.php?op=kills\|money\|gems\|charm\|tough\|resurrects\|days\|chronicle&subop=most\|least` | player | no | READ-ONLY | Same; the order and comparison come from the fixed `subop`. |
| `hof.php?op=ironman&subop=most\|least` | player | no | READ-ONLY | Maintenance task 151 (`MAINT151-20261224.md`): the Ironman characters of the realm and the runs that ended; the order comes from the fixed `subop`, the page size is fixed, every name is escaped; `test_ironman_http`. |
| `home.php` | anonymous | no | READ-ONLY | The online count is cached from server values. Until Phase 5 task 15 a skin choice (POST + CSRF) set the visitor's own `template` cookie; the chooser is removed and a posted `template` field is ignored (`PHASE5-TASK15-REMOVE-SKINS-20261105.md`). Since maintenance task 148, while the game is closed for maintenance it keeps its layout, shows the maintenance text in place of the welcome, leaves out the way to create a character and answers 503 with Retry-After; `test_maintenance_http.py::test_a_visitor_sees_the_closed_home_page_and_the_plain_page_everywhere_else`. |
| `home.php?op=privacy` | anonymous | no | READ-ONLY | Maintenance task 67 (`MAINT67-20261211.md`): the Privacy Policy in place of the welcome, the sign-in card beside it; `test_privacy_policy_http`. |
| `home.php?op=timeout` | anonymous | no | READ-ONLY | The timeout notice. |
| `index.php` | anyone | no | READ-ONLY | Redirects to `home.php` with the same query. |
| `index.php?op=timeout` | anyone | no | READ-ONLY | Same. |
| `inn.php` | player | commentary, events | CLOSED | `INN-ECONOMY-AUTHORITY-20261015.md`; commentary through the shared helper; `test_inn_room_and_dragon_flee_authority_http`. |
| `inn.php?op=bartender` | player | gold, gems, specialty | CLOSED | `INN-ECONOMY-AUTHORITY-20261015.md`; `test_inn_bartender_bribe_and_specialty_authority_http`. |
| `inn.php?op=room\|fleedragon` | player | gold, logout, Dragon flee | CLOSED | `INN-ECONOMY-AUTHORITY-20261015.md`; `test_inn_room_and_dragon_flee_authority_http`. |
| `inn.php?op=converse\|strolldown` | player | commentary | CLOSED | Commentary through the shared helper. |
| `inn.php?op=bard` | player | song effects, daily count | CLOSED | Maintenance task 168 (issue #281): Seth's song, once the module `sethsong` (`runmodule.php?module=sethsong&op=strolldown\|fleedragon`), now the inn's own page; the form is a POST with CSRF and a one-use action token (`inn-bard`); `test_sethsong_all_configured_effects_http`. |
| `inn.php?op=flirt` | player | charm, turns, daily flag | CLOSED | Maintenance task 168 (issue #281): the flirt with the barmaid or the bard and the day's visit, once the module `lovers` (`runmodule.php?module=lovers&op=flirt`); POST with CSRF and a one-use action token (`inn-lovers`); `test_lovers_alternative_choices_daily_authority_http`. |
| `inn.php?op=chat` | player | no | READ-ONLY | Maintenance task 168 (issue #281): the chat and the gossip, once `runmodule.php?module=lovers&op=chat`; no form, no write. |
| `list.php` | anyone | no | READ-ONLY | This task: `op` and `page` checked, paging bound; `test_list_hall_of_fame_and_news_bound_requests_http`. |
| `list.php?op=search\|clan` | anyone / player | no | READ-ONLY | This task: the search is bound (1.1.2 pasted it with `addslashes()`), split by character so the pattern stays UTF-8, at most 255 bytes; the clan list bound. |
| `lodge.php` | player | commentary | CLOSED | Core spends no points: the `lodge` hook has no bundled consumer. Commentary through the shared helper, for members only. |
| `lodge.php?op=points` | player | no | READ-ONLY | The points text; no query. |
| `login.php` | anonymous | session | CLOSED | POST + CSRF, rotation (`MODERN-CORE-CHECKPOINT-20260913-PHASE2.md`); `test_create_login_rotate_render_logout`. Since task 13c a pending sign-up is refused after its correct password while account mail is on (303 to `account.php?op=resend`), and signs in while it is off; `test_account_verification_http.py`. Since maintenance task 148, while the game is closed for maintenance it still takes a sign-in (and a sign-out for a signed-in player), and sends every account but the staff who manage modules and the top administrators back to the home page with a plain message, after the password is checked and before anything is signed in; `test_maintenance_http.py::test_nobody_else_signs_in_while_the_game_is_closed`. |
| `login.php?op=logout` | player | session | CLOSED | Same. |
| `mail.php` | player | no | READ-ONLY | The inbox (`MAIL-AUTHORITY-20261004.md`). Maintenance task 99 (`MAINT99-20261215.md`): a page of the game, no longer a pop-up window; `test_inline_pages_http.py`. |
| `mail.php?op=address\|write\|send\|read\|del\|unread\|process` | player | mail | CLOSED | `MAIL-AUTHORITY-20261004.md`; `test_player_mail_send_transport_search_and_bounds`, `test_player_mail_reply_ownership_staleness_and_rendering`. This task binds the read page's previous/next lookups. |
| `masters.php` | admin SU_EDIT_CREATURES | no | READ-ONLY | `CONTENT-EDITORS-PART2-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; the speech help names each pronoun code by what `lib/substitute.php` gives; `test_world_admin_http.py::test_the_pronoun_help_names_each_code_by_what_substitute_gives`. |
| `masters.php?op=edit\|save\|del\|picture\|picturedel` | admin SU_EDIT_CREATURES | master rows | CLOSED | `CONTENT-EDITORS-PART2-AUTHORITY-20261016.md`; `test_creature_and_master_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. Maintenance task 153 (`MAINT153-20261225.md`, issue #223): `op=picture` uploads a picture for the master and `op=picturedel` removes it (`lib/image_upload.php`): each is a POST with the CSRF token and a one-use token bound to the master and the picture in use now, so a GET is a 405; the upload is a multipart form whose file is judged by its contents and written as a fresh WebP under a name the game makes (`assets/uploads/master/<number>.webp`); a replacement and a removal ask on a page from the server and change nothing until answered; a delete of the master deletes its picture; staff without the editor's own flag are refused (`UploadedImageTest.php`, `ArtUploadTest.php`, `test_uploaded_pictures_http.py`). |
| `mercenarycamp.php` | player | no | READ-ONLY | This task: the listing query is bound (1.1.2 pasted the location and dragon kills); `test_mercenary_camp_hire_and_heal_authority_http`. |
| `mercenarycamp.php?op=buy\|heal` | player | gold, gems, companions | CLOSED | This task: GET asks; POST + CSRF + intent bound to the offer, the price and the player; the offer and price re-checked under lock; healing priced by the server (the URL's `cost` is never read); `test_mercenary_camp_hire_and_heal_authority_http`. |
| `moderate.php` | admin SU_EDIT_COMMENTS | comment removal | CLOSED | Removal through the shared helper (POST + CSRF); `SecurityIntegrationTest::testCommentaryAuthorizationAndRawStorage`. Maintenance task 15 (`MAINT15-20261203.md`): the overview shows 25 comments a page with paging and the staff post form after them; a comment's Ban link carries it into the ban form's reason as plain text, escaped once; Delete checked and ban (3 days) gives Jim's reason by default and asks first; the `area=` addresses are unchanged; `test_players_admin_http.py::test_the_overview_pages_with_its_post_form_after_the_comments`, `test_players_admin_http.py::test_the_ban_link_carries_the_comment_as_plain_text_escaped_once`, `test_players_admin_http.py::test_the_quick_ban_gives_jims_reason_and_asks_a_plain_question`. Maintenance task 16 (`MAINT16-20261203.md`): a quick ban whose reason was emptied is refused with 400 and deletes nothing; a section's own page (`area=`) shows 25 a page; each comment names its section as the place names it; the audit's button is Restore; `test_world_admin_http.py::test_a_quick_ban_with_its_reason_emptied_is_refused`, `test_world_admin_http.py::test_moderation_pages_and_names`. Maintenance task 20 (`MAINT20-20261204.md`): a clan hall's comments are named "Clan hall: " and the clan's name, escaped, or "Clan hall of a clan that no longer exists (clan N)"; Delete checked and ban asks nothing (its browser question is gone); `test_staff_questions_http.py::test_moderation_names_each_clan_hall_by_its_clan`. Maintenance task 21 (`MAINT21-20261204.md`): the overview's query leaves out the clan halls' and the petitions' comments, as its list always did, so a page lists its full 25, and a line says where they are; `test_player_questions_http.py::test_the_moderation_overview_lists_a_full_page_and_says_where_clan_comments_are`. |
| `moderate.php?op=commentdelete\|audit&subop=undelete` | admin SU_EDIT_COMMENTS / SU_AUDIT_MODERATION | comments, bans | CLOSED | `SERIALIZED-SCHEMAS-PART5-20261022.md` (E); `test_comment_ban_respects_longer_existing_ban_http`. Maintenance task 15: the audit is a table with header cells and a caption, the same Restore forms. |
| `modules.php` | admin SU_MANAGE_MODULES | no | READ-ONLY | `MODULE-MANAGER-AUTHORITY-20261017.md`. Maintenance task 17 (`MAINT17-20261203.md`): opens on the installed modules; a category (`cat`) and the modules not installed (`show=uninstalled`) are a filter on the page; `test_records_admin_http.py`. |
| `modules.php?op=uninstall` | admin SU_MANAGE_MODULES | module lifecycle | CLOSED | `MODULE-MANAGER-AUTHORITY-20261017.md`: as each single-module op (`install`, `activate`, `deactivate`, `reinstall`), GET shows only the question and the POST carries CSRF and a one-use intent bound to the module's state. Maintenance task 17 (`MAINT17-20261203.md`): the question says what uninstalling deletes, with counts, and what the module's own uninstall step does; `test_module_manager_authority_http`, `test_records_admin_http.py`. |
| `modules.php?op=mass` | admin SU_MANAGE_MODULES | module lifecycle | CLOSED | `MODULE-MANAGER-AUTHORITY-20261017.md`; `test_module_manager_authority_http`. |
| `modules.php?op=download` | admin SU_MANAGE_MODULES | module download | CLOSED | Maintenance task 161 (`MAINT161-20261227.md`): with the `module_download` setting on, fetches an enhanced module's zip from GitHub and unpacks it, running nothing; the module's update (`op=update`) goes through the same form and handler. GET shows only the question, and the POST carries CSRF and a one-use intent bound to the module; a refusal changes nothing; `ModuleDownloadTest.php`, `test_module_download_http.py`. |
| `motd.php` | anyone | no | READ-ONLY | `SERIALIZED-SCHEMAS-PART5-20261022.md` (C). Maintenance task 16 (`MAINT16-20261203.md`): titled "Message of the day"; Add a message and Add a poll are named buttons at the same addresses; `test_world_admin_http.py::test_the_message_of_the_day_has_a_plain_title_and_named_buttons`. Maintenance task 99 (`MAINT99-20261215.md`): a page of the game with its way back, no longer a pop-up window; `test_inline_pages_http.py`. |
| `motd.php?op=vote\|add\|addpoll\|del` | player / admin SU_POST_MOTD | votes, MOTD | CLOSED | `SERIALIZED-SCHEMAS-PART5-20261022.md` (C); `test_motd_route_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Del, in the window: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_the_message_of_the_day_and_news_deletes_ask`. |
| `mounts.php` | admin SU_EDIT_MOUNTS | no | READ-ONLY | `CONTENT-EDITORS-PART3-AUTHORITY-20261017.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list naming each mount's first five owners (a link to the account for SU_EDIT_USERS), then how many more; `op=xml` still answers; the active row says to deactivate first; `test_world_admin_http.py::test_the_mount_list_names_its_owners_and_says_deactivate_first`. |
| `mounts.php?op=add\|edit\|save\|del\|give\|activate\|deactivate\|xml\|picture\|picturedel&subop=module` | admin SU_EDIT_MOUNTS | mount rows, owners, module preferences | CLOSED | `CONTENT-EDITORS-PART3-AUTHORITY-20261017.md`; `test_mount_and_companion_editor_authority_http`, `test_mount_owner_lookup_and_bio_page_http`, `test_shared_mount_preferences_http`. Maintenance task 16 (`MAINT16-20261203.md`): the form is grouped under headings; "Player is invulnerable" is a Yes or No choice posting the stored values, so an unchanged save stores the same; Availability as the companions'; `test_world_admin_http.py::test_yes_or_no_fields_are_choices_and_an_unchanged_save_stores_the_same`. Maintenance task 153 (`MAINT153-20261225.md`, issue #223): `op=picture` uploads a picture for the mount and `op=picturedel` removes it (`lib/image_upload.php`): each is a POST with the CSRF token and a one-use token bound to the mount and the picture in use now, so a GET is a 405; the upload is a multipart form whose file is judged by its contents and written as a fresh WebP under a name the game makes (`assets/uploads/mount/<number>.webp`); a replacement and a removal ask on a page from the server and change nothing until answered; a delete of the mount deletes its picture; staff without the editor's own flag are refused (`UploadedImageTest.php`, `ArtUploadTest.php`, `test_uploaded_pictures_http.py`). |
| `newday.php` | player | New Day, race, specialty, Dragon Points, resurrection | CLOSED | `NEWDAY-DAILY-RESET-AUTHORITY-20261003.md`, `DRAGON-POINT-AUTHORITY-20261003.md`, `RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md`; `test_normal_newday_stale_replay_transport_and_corruption`, `test_race_onboarding_http_authority`, `test_specialty_onboarding_http_authority`, `test_dragon_points_single_bulk_replay_and_handoffs`. |
| `news.php` | anyone | expired news | READ-ONLY | This task binds the day and paging and treats a page below 1 as page 1; the 1.1.2 expiry of old news on view uses server values only; `test_list_hall_of_fame_and_news_bound_requests_http`. Maintenance task 44: the day is one issue of the newspaper (bound times and date); the `page` parameter is gone (`tests/unit/NewsPaperTest.php`). |
| `news.php?op=ledger` | anyone | expired news | READ-ONLY | Maintenance task 43: The Reaper's Ledger, counted from the stored news lines (texts bound, arguments read through their schema); `tests/unit/NewsLedgerTest.php`. |
| `petition.php` | anyone | petition | CLOSED | Intake (`CRS`, petition intake; `COMPLETION-REPORTING-20261017.md`); `test_petition_notice_email_and_server_url_http`. Maintenance task 99 (`MAINT99-20261215.md`): a page of the game (the login page's link too), no longer a pop-up window; `test_inline_pages_http.py`. |
| `petition.php?op=submit` | anyone | petition | CLOSED | The intake form's target, handled by the default file; same evidence. |
| `petition.php?op=faq\|faq1\|faq2\|faq3\|faqmodules\|primer` | anyone | no | READ-ONLY | Help text, one file per op. `faqmodules` (maintenance task 121): the questions the active modules add, `tests/tooling/test_faq_entries_http.py`; with `&module=<name>` (task 125) the page of its own that an active module asked for, "no such page" for any other name. |
| `prefs.php` | player | no | READ-ONLY | `RESTORE-PREFS-AUTHORITY-20261016.md`. |
| `prefs.php?op=save` | player | preferences, password | CLOSED | `CRS` (player preference namespace), `RESTORE-PREFS-AUTHORITY-20261016.md`; `test_navigation_and_preference_state_http`. Since task 13c it never changes the address (`saveuser()` never writes it; `MailVerificationTest::testAnyAddressChangeLeavesTheAccountUnverified`). |
| `prefs.php?op=verifyemail` | player | `account_mail_log`; a verify token and one mail | CLOSED | Task 13c (`PHASE6-TASK13C-20261113.md`). POST, CSRF and an action token bound to the account and address; only while account mail is on, within the limits; `test_account_verification_http.py::test_preferences_verify_and_the_prompt`. |
| `prefs.php?op=changeemail` | player | the address (account mail off) or an email change token, its companion and mails (on) | CLOSED | Task 13c, F2. POST, CSRF and an action token bound to the account and its login generation; the current password, the anchored validator and blockdupeemail. Off: in one transaction, the address changes and is unverified. On: nothing changes until the link to the new address is confirmed; a notice to the old verified address; `test_account_verification_http.py::test_email_change_needs_password_and_confirmation`, `MailEmailChangeTest`. |
| `prefs.php?op=dismissverify` | player | the player's `verifyprompt` preference | CLOSED | Task 13c. POST with CSRF (GET gets 403); hides the verify prompt until the address changes; `test_account_verification_http.py::test_preferences_verify_and_the_prompt`, `MailVerificationTest::testDismissHidesThePromptForThatAddressOnly`. |
| `prefs.php?op=ironman` | player | the character's `ironman` flag | CLOSED | Maintenance task 151 (`MAINT151-20261224.md`): turns Ironman on, only where the realm lets players choose. POST with CSRF and an action token bound to the character; the first press changes nothing and shows the question on a page from the server; the flag is written inside the player mutation; `test_ironman_http`. |
| `prefs.php?op=newcharacter` | player | the account's character (all its game columns), `ironman_runs`, the clan, `module_userprefs`, `dragon_chronicle`, `accounts_output`, the news | CLOSED | Maintenance task 151: lays the character to rest and starts a new one on the account, for an Ironman only. POST with CSRF and an action token bound to the character; the first press changes nothing and shows the question (with the choice of Ironman where players choose); the answer runs in one transaction under the account row's lock and ends with a redirect; `IronmanModeTest`, `test_ironman_http`. |
| `prefs.php?op=started` | player | no | READ-ONLY | Maintenance task 151: the page the redirect after a new character lands on; it only says what happened. |
| `prefs.php?op=suicide` | player | account deletion | CLOSED | `DELETION-EXPIRATION-AUTHORITY-20261017.md`; `test_self_deletion_authority_http`. Maintenance task 21 (`MAINT21-20261204.md`): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), saying what is deleted and kept, which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) deletes; the button asks nothing in the browser; `test_player_questions_http.py::test_deleting_your_own_character_asks_on_a_page_from_the_server`. |
| `privacy.php` | anyone | no | READ-ONLY | Maintenance task 67 (`MAINT67-20261211.md`): the Privacy Policy, outside forced navigation (no restore page, the allowed navigation unchanged); a game page with Return to the game (`badnav.php`) for a signed-in player, the allowed navigation and kept page of the page they came from unchanged; a visitor is sent to `home.php?op=privacy`; `test_privacy_policy_http`. |
| `pvp.php` | player | no | READ-ONLY | The target list (`PVP-COMBAT-AUTHORITY-20260927.md`). It takes `recent`, `purse`, `only` and `sort` (issue #38, `MAINT155-20261225.md`), each checked, and asks modules for columns through `pvplistcolumns`; the inn's upstairs list shares it. |
| `pvp.php?act=attack` | player | PvP entry: fights, reservation, the first round | CLOSED | `PVP-COMBAT-AUTHORITY-20260927.md`: GET asks; POST with CSRF and a one-use intent bound to the target; eligibility checked under lock, participants locked in ID order, one transaction; `test_pvp_eligibility_and_entry_rollback`, `test_pvp_cross_player_reservation_and_tokens`. |
| `pvp.php?op=fight\|run` | player | PvP combat | CLOSED | `PVP-COMBAT-AUTHORITY-20260927.md`; `test_pvp_eligibility_and_entry_rollback`, `test_pvp_round_stale_reservation_and_victim_authority`. |
| `referers.php` | admin SU_EDIT_CONFIG | expired referers | READ-ONLY | `RESCAN-TASK2-20261022.md`: the 1.1.2 expiry on view kept, from server values only, bound; `sort` from an allow-list (400 otherwise); output escaped, only http(s) links; `test_gamelog_and_referers_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): the order (`sort`, the same allow-list and addresses, each switching its direction as its link did) is a filter on the page, "Order of the referring sites"; `test_staff_questions_http.py::test_referring_sites_order_is_a_control_at_the_old_addresses`. |
| `referers.php?op=rebuild` | admin SU_EDIT_CONFIG | referers | CLOSED | `RESCAN-TASK2-20261022.md`: GET asks; POST with CSRF and a one-use intent; every row locked and rewritten in one transaction, bound; `test_gamelog_and_referers_authority_http`. |
| `referral.php` | anyone | no | READ-ONLY | The referral link and list; the query takes no request input; `serverurl` never saved (`COMPLETION-REPORTING-20261017.md`). |
| `rock.php` | player (veteran) | commentary | CLOSED | Commentary through the shared helper. |
| `runmodule.php` | player | dispatch | CLOSED | Active install and dependency checks (`CRS`, runmodule row); `test_dispatcher_enforces_module_state`. Module routes are below. |
| `setup.php` | anyone with file access to the site (the token file) and, for an upgrade, an `SU_MEGAUSER` login and password | a fresh install (the configuration file, the database), an upgrade, and web maintenance on the install's last screen | CLOSED | Answers only while the game is not installed (no configuration file, or one whose database is empty) or its database is behind; every other state is the empty 404 with no cookie. Every change is a POST with CSRF in its own session (`rzsetup`), after the token file `resurrection-setup.php` (guard line, 60 minutes, single use, `hash_equals()`, 10 failures in 15 minutes) and HTTPS (plain HTTP only from this machine; `X-Forwarded-Proto` only with the file's third line). The install and upgrade are the services the commands run (`PHASE6-TASK5B-SETUP-PAGE-20261106.md`); `tests/tooling/test_web_ops_http.py`. |
| `shades.php` | player (dead) | commentary | CLOSED | Commentary through the shared helper. |
| `stables.php` | player | no | READ-ONLY | Listing bound (`STABLES-AUTHORITY-20261016.md`). |
| `stables.php?op=examine\|buymount\|confirmbuy\|feed\|sellmount\|confirmsell` | player | gold, gems, mount | CLOSED | `STABLES-AUTHORITY-20261016.md`; `test_stables_buy_feed_and_sell_authority_http`. |
| `stats.php` | admin SU_EDIT_CONFIG | no | READ-ONLY | No query takes request input. Maintenance task 17 (`MAINT17-20261203.md`): the three views (`op=referers`, `op=graph`, the totals at `stats.php` and `op=stats`) are a filter on the page; the referers' players are read with the referrer's id bound; `test_records_admin_http.py`. |
| `stats.php?op=stats\|referers\|graph` | admin SU_EDIT_CONFIG | no | READ-ONLY | Same. |
| `superuser.php` | admin (any grotto flag) | no | READ-ONLY | The grotto menu. Since maintenance task 14 (`MAINT14-20261203.md`) Staff home, a dashboard: health tiles, counts waiting for staff and the last game log lines, each shown only to staff whose flags open the page it comes from; its queries only read and take no request input; `test_staff_home_http.py::test_every_flag_sees_each_tile_count_and_line`, `test_staff_home_http.py::test_each_account_sees_only_its_own_items`. |
| `superuser.php?op=chat` | admin (any grotto flag) | commentary | CLOSED | Maintenance task 14 (`MAINT14-20261203.md`): the Grotto's flavour text and the staff chat, moved from Staff home to their own page; the same `superuser` section, posted through the shared helper as before; `test_staff_home_http.py::test_the_staff_chat_has_its_own_page`. |
| `superuser.php?op=keepalive` | admin (any grotto flag) | own `laston` | READ-ONLY | `RESCAN-TASK2-20261022.md`: stays a GET (it writes only the admin's own `laston`, as every page view does); bound; the raw request URI no longer echoed; `test_news_delete_and_keepalive_authority_http`. |
| `superuser.php?op=newsdelete` | admin SU_EDIT_COMMENTS | news | CLOSED | `RESCAN-TASK2-20261022.md`: comment moderators only; POST with CSRF and a one-use intent bound to the news line; locked and rechecked in one transaction, bound; returns only to the news page; `test_news_delete_and_keepalive_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_the_message_of_the_day_and_news_deletes_ask`. |
| `superuser.php?op=tlinks` | admin SU_IS_TRANSLATOR | own session (T links) | CLOSED | Maintenance task 17 (`MAINT17-20261203.md`): the translator's T links switch (`lib/translator_switch.php`), on a translator's Staff home; POST only, with CSRF and a one-use intent, `links` on or off (400 otherwise); it sets only the session's switch and shows Staff home again; `test_records_admin_http.py`. |
| `taunt.php` | admin SU_EDIT_CREATURES | no | READ-ONLY | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; the help names each pronoun code by what `lib/substitute.php` gives; `test_world_admin_http.py::test_the_pronoun_help_names_each_code_by_what_substitute_gives`. |
| `taunt.php?op=edit\|save\|del` | admin SU_EDIT_CREATURES | taunts | CLOSED | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`; `test_taunt_and_title_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. |
| `titleedit.php` | admin SU_EDIT_USERS | no | READ-ONLY | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list titled Titles; `test_world_admin_http.py::test_every_world_page_is_a_staff_list_titled_as_its_entry`. |
| `titleedit.php?op=add\|edit\|save\|delete\|reset` | admin SU_EDIT_USERS | titles, players' titles | CLOSED | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`; `test_taunt_and_title_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. |
| `train.php` | player | no | READ-ONLY | `TRAINING-MASTER-AUTHORITY-20260927.md`. |
| `train.php?op=challenge\|autochallenge\|question` | player | training combat, levels | CLOSED | `TRAINING-MASTER-AUTHORITY-20260927.md`; `test_training_entry_authority_and_stale_round`, `test_training_victory_zero_negative_replay_and_next_level`. |
| `train.php?op=fight` | player | training combat, levels | CLOSED | `TRAINING-MASTER-AUTHORITY-20260927.md`: the master fight's round (POST, its form built from the op; a GET shows the stored fight). Listed in Phase 6 task 26, when a refused training page's one way out, back to a stored master fight, became a literal link to it (`resurrection_training_way()`, `docs/PHASE6-TASK26-20261118.md`); `test_training_entry_authority_and_stale_round`, `test_every_training_refusal_answers_in_the_game_frame_with_one_way_out_http`. |
| `translatortool.php` | admin SU_IS_TRANSLATOR | no | READ-ONLY | `RESCAN-TASK2-20261022.md`: `u` and `t` checked text, read once, escaped; the namespace lookup bound; `test_translator_tools_authority_http`. Maintenance task 99 (`MAINT99-20261215.md`): a page in the staff frame, no longer a pop-up window; `test_inline_pages_http.py`. |
| `translatortool.php?op=save` | admin SU_IS_TRANSLATOR | translations | CLOSED | `RESCAN-TASK2-20261022.md`: POST with CSRF and a one-use intent bound to the namespace, text and rows shown; one transaction, bound; Save No Close goes only to this tool's list; `test_translator_tools_authority_http`. |
| `translatortool.php?op=list` | admin SU_IS_TRANSLATOR | no | READ-ONLY | `RESCAN-TASK2-20261022.md`: `u` bound; output escaped; `test_translator_tools_authority_http`. |
| `untranslated.php` | admin SU_IS_TRANSLATOR | no | READ-ONLY | `RESCAN-TASK2-20261022.md`: the language preference and the random pick bound; the text escaped and read-only; `test_translator_tools_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): the page names the language it lists, as players choose it in Preferences, and an account that never chose one reads "English (the game's default)"; `test_staff_questions_http.py::test_untranslated_texts_names_the_language`. Maintenance task 21 (`MAINT21-20261204.md`): an account that never chose a language lists the texts waiting in the game's default language (`defaultlanguage`); `test_player_questions_http.py::test_untranslated_texts_reads_the_default_language_for_an_account_without_one`. |
| `untranslated.php?op=list\|step2` | admin SU_IS_TRANSLATOR | translations | CLOSED | `RESCAN-TASK2-20261022.md`: POST with CSRF and a one-use intent bound to the collected text; the insert and delete in one transaction, only while the text is untranslated; bound; `test_translator_tools_authority_http`. |
| `untranslated.php?op=tlinks` | admin SU_IS_TRANSLATOR | own session (T links) | CLOSED | Maintenance task 17 (`MAINT17-20261203.md`): the same switch as `superuser.php?op=tlinks`, shown on Untranslated texts; it shows Untranslated texts again; `test_records_admin_http.py`. |
| `user.php` | admin SU_EDIT_USERS | no | READ-ONLY | `USER-EDITOR-AUTHORITY-20261016.md`. Maintenance task 15 (`MAINT15-20261203.md`): the list opens on every account, most recently on first, 50 to a page (`page=`, bounded; a page that is not a number is refused in the game's frame); a search (`q=`) pages through every match; `sort=` keeps the search and the page; `test_players_admin_http.py::test_the_account_list_opens_on_every_account_most_recently_on_first`, `test_players_admin_http.py::test_a_search_pages_through_every_match`, `test_players_admin_http.py::test_sort_links_keep_the_search_and_the_page`. |
| `user.php?op=search\|edit\|save\|special\|savemodule\|lasthit\|lastpage\|debuglog&subop=module\|xml` | admin SU_EDIT_USERS | accounts, module preferences | CLOSED | `USER-EDITOR-AUTHORITY-20261016.md`; `test_user_editor_account_save_authority_http`, `test_user_editor_special_module_and_log_authority_http`. Maintenance task 15: the flag editor offers only the flags something checks, and a save keeps every other bit as stored (`test_players_admin_http.py::test_a_save_leaves_a_flag_the_editor_does_not_offer_as_stored`); the grant rule is unchanged; Mark Email As Valid asks first (since maintenance task 16 named Allow sign-in without confirmation, `MAINT16-20261203.md`). `subop=xml` (the accounts a ban matches, as XML, on `op=removeban`) still answers from the list, which registers each ban's address; since task 15 no link shows it, as the list names the accounts. Maintenance task 20 (`MAINT20-20261204.md`): `special` (Grant New Day, Fix Broken Navs, Allow sign-in without confirmation): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_the_account_actions_ask_on_a_page_from_the_server`. Maintenance task 21 (`MAINT21-20261204.md`): `edit` shows ten tabs in plain words, each label with a line of help where needed, yes or no fields as two choices posting the same 1 or 0, and the stored values decoded as read-only text (a new `ScalarState::read()` site, `lib/account_stored_values.php`); `save` takes the same names but `beta`, which it refuses (400) and never writes; `test_account_editor_http.py`. Maintenance task 99 (`MAINT99-20261215.md`): `lastpage` is View last page hit as a page of the staff area (it was a pop-up window of the raw page); it only reads, and shows `lasthit` in a sandboxed frame; `test_inline_pages_http.py::test_view_last_page_hit_is_a_page_of_the_staff_area`. |
| `user.php?op=setupban\|saveban\|delban\|removeban` | admin SU_EDIT_USERS | bans | CLOSED | `BAN-ADMIN-AUTHORITY-20261016.md`; `test_user_editor_ban_authority_http`. Maintenance task 15 (`MAINT15-20261203.md`): `removeban` opens on every ban in force by sign-in's rule, permanent last; `duration=` still chooses a span, and `forever` is All; Lift ban asks first; `saveban` refuses a blank reason with the values kept, and 0 days asks first; `test_players_admin_http.py::test_the_bans_list_opens_on_every_ban_in_force`, `test_players_admin_http.py::test_each_span_filters_and_keeps_its_old_address`, `test_players_admin_http.py::test_add_a_ban_needs_a_reason_and_keeps_fourteen_days`. Maintenance task 20 (`MAINT20-20261204.md`): `delban` (Lift ban): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; a ban of any length asks nothing (its browser question for a permanent ban is gone); `test_staff_questions_http.py::test_the_account_actions_ask_on_a_page_from_the_server`. |
| `user.php?op=del` | admin SU_EDIT_USERS | account deletion | CLOSED | `DELETION-EXPIRATION-AUTHORITY-20261017.md`; `test_account_deletion_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; the question says what deleting a character removes and keeps (`HOST-GUIDE.md`, section 7); `test_staff_questions_http.py::test_the_account_actions_ask_on_a_page_from_the_server`. |
| `user.php?op=repair` | admin SU_EDIT_USERS | the failing stored value of one account | CLOSED | `RESCAN-TASK3-20261023.md`: shows only the stored values that fail their schema; one fixed repair each, a POST with CSRF and a one-use intent bound to the account and the failing value, locked and re-checked in one transaction (a value that passes is refused), with a debug log line; `test_user_editor_stored_state_repair_http`. |
| `viewpetition.php` | admin SU_EDIT_PETITIONS | cleanup | CLOSED | `PETITION-ADMIN-AUTHORITY-20261015.md`; `test_petition_admin_cleanup_and_commentary_http`. |
| `viewpetition.php?op=view\|setstat\|del` | admin SU_EDIT_PETITIONS | petition status | CLOSED | `PETITION-ADMIN-AUTHORITY-20261015.md`; `test_petition_admin_status_authority_http` (`del` is the 1.1.2 commented-out branch; its link is not served). Maintenance task 15 (`MAINT15-20261203.md`): every status, named in words, can be set from the list and from a petition's page, by the same POST bound to the status shown; Close asks first; a petition's fields are labelled and escaped; `test_players_admin_http.py::test_every_status_can_be_set_from_the_list_by_name`, `test_players_admin_http.py::test_a_petition_holding_markup_shows_it_as_text_in_labelled_values`. Maintenance task 20 (`MAINT20-20261204.md`): Close asks nothing (its browser question is gone; Set status opens a closed petition again); `test_players_admin_http.py::test_every_status_can_be_set_from_the_list_by_name`. |
| `village.php` | player | location, commentary | CLOSED | `MODERN-CORE-CHECKPOINT-20260913-PHASE2.md`: the 1.1.2 location write on view uses server values; commentary through the shared helper. No bundled village event. |
| `weaponeditor.php` | admin SU_EDIT_EQUIPMENT | no | READ-ONLY | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; the dragon kill links are its filter, at the same `level=` addresses; `test_world_admin_http.py::test_the_weapon_and_armor_filters_by_dragon_kills_keep_their_addresses`. |
| `weaponeditor.php?op=add\|edit\|save\|del` | admin SU_EDIT_EQUIPMENT | weapon rows | CLOSED | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`; `test_weapon_and_armor_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. |
| `weapons.php` | player | no | READ-ONLY | Listing bound (`EQUIPMENT-PURCHASE-AUTHORITY-20261015.md`). |
| `weapons.php?op=buy` | player | gold, weapon | CLOSED | `EQUIPMENT-PURCHASE-AUTHORITY-20261015.md`; `test_weapon_and_armor_purchase_authority_http`. |
| `webcron.php` | anyone presenting the secret (off by default) | the daily maintenance, once per game day | CLOSED | Off, a wrong or missing secret, or a configuration or database problem: the empty 404. The secret (header, POST field `key` or query `key`) is compared with `hash_equals()` on its SHA-256 hash; a 60-second gap, the maintenance lock without waiting and the day marker; the constant answer 200 `OK`; no session, cookie or job output (`PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md`); `test_webcron_off_wrong_or_missing_secret_is_the_same_404`, `test_webcron_flood_runs_once` and the other `test_webcron_*` tests. |

## Bundled module routes

A module's run function answers `runmodule.php?module=<name>`; a Forest event answers on `forest.php` while the event is
the player's current one (`specialinc`). All 24 bundled modules are certified in `BMC` (24 PASS, lifecycle 24 PASS).

| Entry | Who | Changes state | Status | Evidence or gap |
|---|---|---|---|---|
| `runmodule.php?module=cedrikspotions&op=bartender\|gems` | player | gems, potion effects | CLOSED | `CRS` (Cedrik rows), `BMC`; `test_potions_configured_prices_and_random_bounds`, `test_potions_dragon_reset_persistence_http`. |
| `runmodule.php?module=crazyaudrey&op=pet\|play\|baskets` | player | gold, Audrey's daily state | CLOSED | `CRS` (Crazy Audrey row), `BMC`; `test_module_audrey_village_authority`. |
| `forest.php?module=crazyaudrey&op=search\|baskets\|play\|run` | player (Forest event) | basket outcomes | CLOSED | `CRS` (Crazy Audrey row), `BMC`; `test_module_audrey_village_authority`. |
| `runmodule.php?module=dag&op=list\|addbounty\|finalize\|viewbounties\|bounties\|closebounty\|cleanup\|owed\|collect\|board` | player / admin SU_EDIT_USERS | bounties, gold collected | CLOSED | `CRS` (Dag rows), `BMC`; `test_dag_administrator_http_matrix`, `test_dag_funded_pvp_and_failure_rollback`. Maintenance task 16 (`MAINT16-20261203.md`): the staff lists are staff lists, and Close and Clean up closed bounties ask first (the same POSTs and tokens); `test_world_admin_http.py::test_every_world_page_is_a_staff_list_titled_as_its_entry`. Maintenance task 20 (`MAINT20-20261204.md`): `closebounty` and `cleanup`: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; the lists (`type`) and their order (`sort`, `dir`) are filters on the page at the same addresses; `test_staff_questions_http.py::test_dags_close_and_clean_up_ask`, `test_staff_questions_http.py::test_dags_lists_view_and_order_are_controls_at_the_old_addresses`. Maintenance task 21 (`MAINT21-20261204.md`): `closebounty` on a list carries that list (`type`, `sort`, `dir`), so its question's Cancel goes back to it; 1.1.2's address, without them, still asks and acts, and its Cancel goes to Open bounties; `test_player_questions_http.py::test_dags_close_question_goes_back_to_its_list_and_the_old_address_still_works`. Maintenance task 113 (`MAINT113-20261218.md`, issue #40): `owed` lists what the player has won, `collect` is a POST with a one-use token (`dag-collect`) that pays the won bounties once in one transaction and fires `bountyclaimed`, `board` is the read-only bounty board; `test_dag_bounty_board_http.py`. |
| `runmodule.php?module=contracts&op=collect` | player | gold, experience and gems paid for a daily contract | CLOSED | `test_contracts_http.py`, `ModuleContractsTest`, `test_spend_guards.py`: the board (`runmodule.php?module=contracts`) is a GET that only shows; collecting is a POST with a one-use token for each contract, in one locked transaction; the dead are refused in the frame (maintenance task 115, `MAINT115-20261218.md`) |
| `runmodule.php?module=villages&op=travel` | player (and `su=1` for staff who edit users) | gold and forest fights of a journey, the player's location, a stored ambush | CLOSED | `test_villages_core_http.py`, `test_villages_bundled_http.py`, `ModuleVillagesTest`, `test_spend_guards.py`: a GET with no `city` lists the roads, a GET with a `city` only shows the journey and its form; the journey is a POST with the page's CSRF token and a one-use token bound to the road, the server decides the danger and who may go (`su=1` only for staff who edit users, with no cost and no ambush), and the payment, the ambush's roll and the move are one transaction (maintenance task 118, `MAINT118-20261219.md`). |
| `runmodule.php?module=villages&op=fight\|flee\|specialty` | player (stored ambush) | the ambush's rounds (automatic rounds as an exact `rounds` choice, a special ability as an exact `level` choice), a forest death, a flight's cost, a specialty's uses | CLOSED | Same: each round is a POST with a one-use token bound to the fight as the page showed it (an ability's also to the player's specialty state, and re-checked under the player's lock with its handler, skill and uses); a request with no ambush stored, a field or query parameter no form has, or a choice the server did not offer is refused. |
| `runmodule.php?module=villages&op=continue` | player (stored journey) | the player's location | CLOSED | Same: a POST with a one-use token that only finishes the journey that was paid for, with no new cost and no new roll; with no journey stored it is refused. |
| `runmodule.php?module=villages&op=home` | player | gold and gems of a change of home, the player's home village | CLOSED | `test_villages_core_http.py`, `ModuleVillagesHomeTest`, `test_spend_guards.py`: a GET only asks (a page from the server that names the village and the price, with the form that confirms it); the change is a POST with the page's CSRF token, a one-use token bound to the village and to what the change costs, and `confirmed=1`, and the server decides again who may choose which village, what it costs and whether the player can pay, in one locked transaction; a player who is dead, in a fight, in an event or on a journey is refused (maintenance task 147, `MAINT147-20261223.md`). |
| `runmodule.php?module=villages&op=editor` | admin SU_EDIT_USERS (reached from the Grotto with `admin=true`) | the villages, their texts, hiding and roads, and the road monsters (`sub=monsters\|monster-add\|monster-edit\|monster-save\|monster-delete`) | CLOSED | `test_villages_bundled_http.py`: every change is a POST with CSRF and a one-use token, a delete asks on a page from the server and only works for a switched-off village, every change is in the debug log. Maintenance task 150 (`MAINT150-20261224.md`): the road monsters follow the same rules (`test_villages_core_http.py`: a save and a delete are POSTs with a one-use token and a delete asks first; a GET is a 405). Maintenance task 153 (`MAINT153-20261225.md`, issue #223): the same editor takes a picture for a road monster (`sub=monster-picture\|monster-picture-remove`) and a banner for a village (`sub=picture\|picture-remove`), by the rules of the creature editor's above, with the Village Editor's own permission (`test_uploaded_pictures_http.py`, `ModuleVillagesUploadTest.php`). |
| `runmodule.php?module=darkhorse&op=enter\|tavern\|bartender\|oldman\|tables\|record\|leave\|leaveleave&subop=search` | player (mounted, or the Forest event) | gold, wagers, mount entry | CLOSED | `CRS` (Dark Horse rows), `BMC`; `test_darkhorse_mounted_entry_and_exit_http`, `test_darkhorse_wagers_abandonment_and_information`. |
| `forest.php?module=darkhorse&op=search` | player (Forest event) | event | CLOSED | Same; the travel event needs the Villages module (`runmodule.php?module=villages`, below), which is bundled and off until a host switches it on (maintenance task 118; it was issue #71's work with the Cities module before). |
| `runmodule.php?module=drinks&op=add\|edit\|save\|del\|activate\|deactivate&subop=module` | player (editor delegation) / admin SU_EDIT_USERS | drinks, purchases | CLOSED | `CRS` (Drinks rows), `BMC`; `test_drinks_editor_delegation_create_activation_delete`, `test_module_purchases_post_csrf_replay_and_effects`. Maintenance task 16 (`MAINT16-20261203.md`): the editor is a staff list headed Hard alcohol, and Delete asks first (the same POST and token); `test_world_admin_http.py::test_the_drink_editor_says_hard_alcohol_and_asks_before_a_delete`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. |
| `forest.php?module=fairy&op=search\|give` | player (Forest event) | gems, hit points, turns | CLOSED | `CRS` (Fairy row), `BMC`; `test_fairy_settings_and_dragon_carry_http`. |
| `forest.php?module=findgem` | player (Forest event) | gems | CLOSED | `CRS` (Forest findgem row), `BMC`; `test_module_purchases_post_csrf_replay_and_effects`. |
| `forest.php?module=findgold` | player (Forest event) | gold | CLOSED | Same. |
| `forest.php?module=foilwench&op=give\|dont` | player (Forest event) | gems, skill | CLOSED | Same. |
| `runmodule.php?module=game_dice` | player (Dark Horse) | wagers | CLOSED | `CRS` (Dark Horse continuation), `BMC`; `test_darkhorse_wagers_abandonment_and_information`. |
| `runmodule.php?module=game_fivesix` | player (Dark Horse) | wagers, jackpot | CLOSED | Same; `test_darkhorse_shared_jackpot_concurrency`. |
| `runmodule.php?module=game_stones` | player (Dark Horse) | wagers | CLOSED | Same. |
| `forest.php?module=glowingstream&op=search\|drink` | player (Forest event) | hit points, turns, death | CLOSED | `CRS` (Fairy and Glowing Stream row), `BMC`; `ModuleCertificationTest` (PHPUnit). |
| `forest.php?module=goldmine&op=search\|mine\|no` | player (Forest event) | gold, gems, death, mount | CLOSED | `CRS` (Goldmine closure), `BMC`; `test_goldmine_deterministic_http_authority`. |
| `runmodule.php?module=outhouse&op=pay\|free\|washpay\|washfree\|nowash` | player | gold, outcomes | CLOSED | `CRS` (outhouse row), `BMC`; `test_outhouse_configured_outcomes_http`. |
| `runmodule.php?module=racedwarf&op=ale` | player | no | READ-ONLY | The dwarven ale room: navigation and the `ale` hook (drink forms are the drinks module's). |
| `runmodule.php?module=raceelf` | player | no | READ-ONLY | Empty run function; race choice is `newday.php` (`test_race_onboarding_http_authority`). |
| `runmodule.php?module=racetroll` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=specialtydarkarts` | player | no | READ-ONLY | Empty run function; choice and combat use are `newday.php` and the combat routes (`SPECIALTY-AUTHORITY.md`). |
| `runmodule.php?module=specialtythiefskills` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=fairy` | player | no | READ-ONLY | Empty run function; the module is a Forest event. |
| `runmodule.php?module=findgem` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=findgold` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=foilwench` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=glowingstream` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=goldmine` | player | no | READ-ONLY | Same. |

## Closed in this task

- `mercenarycamp.php?op=buy|heal` (hire and heal), with the listing query bound.
- `healer.php?op=buy|companion` (potions and companion healing), with the return target checked.
- `gypsy.php?op=pay|talk` (the paid seance).
- Read-only player pages bound: `list.php` (search, paging, clan list), `hof.php` (paging; `op`, `subop`, `page`
  checked), `news.php` (day and paging), and `mail.php?op=read` (previous and next message lookups).
- `lodge.php`: confirmed it spends nothing in core.

## Handed to final rescan task 2 (OPEN, admin)

`badword.php` writes, `gamelog.php`, `referers.php` (view and rebuild), `superuser.php?op=keepalive`,
`superuser.php?op=newsdelete`, `translatortool.php` (form, save, list) and `untranslated.php` (view, list, step2). Each
is a line on the `ROADMAP.md` Final rescan list.

## Player-facing OPEN entries left

- `bio.php`: the unchecked `ret` link (already on the Final rescan list). It changes no state; it is left for the
  return-link fix with the rest of that line.

## Recorded, not changed (1.1.2 behavior)

- The healer sets hit points above the maximum back to it on view, for free.
- `village.php` sets the player's location to the village on view; `news.php` expires old news on view; `home.php`
  caches the online count in a setting. All use server values only.
- The gypsy's seance commentary section, once shown, stays usable for the rest of the session through the shared
  commentary helper, as any shown section does.
- The Graveyard's view pages (`op=enter`, `haunt`, `haunt2`, `haunt3`, `restore`) reset the player's `drunkeness` to 0
  through the bundled Drinks `header-graveyard` hook, as 1.1.2 did (merge gate findings, 2026-10-23).

## Tests

- `tests/tooling/test_route_inventory.py` (static): the source scan must match this inventory exactly, every row has
  a status and evidence, and the counts table adds up. Shown failing for a new page (`zz_newpage.php`), a new op
  (`gypsy.php?op=newop`) and a dropped row (`stats.php?op=referers`), each restored after.
- `test_mercenary_camp_hire_and_heal_authority_http`: GET confirm changes nothing; CSRF 403; repeat and stale forms
  409; short gold and gems; a URL `cost` ignored (the form shows and charges the server price); repricing between
  the form and the POST 409; quotes, a backslash and UTF-8 in the location and the companion name; a late write
  failure rolls back, and a fresh form then succeeds.
- `test_healer_potion_and_companion_authority_http`: the same for potions (sizes 100% to 10% only; others 400) and
  the companion heal (a URL `compcost` ignored), plus the return target.
- `test_gypsy_seance_authority_http`: the same for the paid seance; `op=talk` without payment is 403; a superuser
  with commentary moderation enters without paying, as in 1.1.2.
- `test_list_hall_of_fame_and_news_bound_requests_http`: quotes, a backslash, SQL text and UTF-8 in the list search
  find exactly the right warrior; an over-long or invalid UTF-8 name, an unknown `op` or `subop` and a malformed `page`
  answer 400; paging on the list, the HoF and the news still answers 200; nothing changes.
- `test_mercenary_companions_fight_and_malformed_companions_http` (existing): its hire step now confirms with the
  GET and posts the form. No assertion was removed or weakened.

## Before the fix

The new HTTP tests against the `c00f2d1` pages (with only the tests changed):

| Test | Failure |
| --- | --- |
| camp | `Fatal error` (database operation failed) for a quote in the location, in the unbound listing |
| healer | `healer.php?op=buy&pct=55` answered 200, not 400 |
| gypsy | `op=talk` answered 200 without payment, not 403 |
| list, HoF, news | the UTF-8 and quoted searches did not find the warrior; malformed requests answered 200, not 400 |

Guard reverts on the fixed code, one at a time:

| Revert | Result |
| --- | --- |
| R1: 1.1.2 camp (GET hire), only the listing bound | FAIL: no hire form, the GET acted |
| R2: camp heal price taken from the URL | FAIL: the form showed `(1 Gold)`, not `(159 Gold)` |
| R3: healer companion price taken from the URL | FAIL: the form showed `(1 Gold)`, not `(159 Gold)` |
| R4: healer potion size unchecked | FAIL: `pct=55` answered 200, not 400 |
| R5: gypsy payment not checked on `op=talk` | FAIL: 200 without payment, not 403 |
| R6: camp price recheck under lock removed | OK: the form context already binds the price; the lock recheck is defense in depth |
| R7: camp price bound neither in the context nor under lock | FAIL: a repriced companion was hired at the new price |

## Local verification

Supporting evidence only; CI is the acceptance. PHP 8.4 (the setup-php build) with a disposable MySQL 8.4 per shard:

- All four shards through `scripts/tooling-shards.py --shards 4`, each after a clean `composer test`: shard 1 OK (48
  tests, 1084 s), shard 2 OK (44, 1141 s), shard 3 OK (54, 1096 s), shard 4 OK (46, 1208 s); 189 of 189 discovered
  tests assigned. PHPUnit OK (205 tests, 139387 assertions) on each.
- PHP lint of every changed file; PHPStan `phpstan.neon` and `phpstan-new.neon`: no errors.
- `composer validate --strict`, `composer audit`: valid, no advisories.
- Historical verifier PASS (417 files, 11 commits); project validator PASS; `git diff --check` clean.

## CI failure on `593578e`, 2026-10-22 (kept on record)

Modern core 39822309470 on `593578e`: every job passed except engineering (8.5, mysql:8.4) / http (4), which ran 15
tests in 318 s and failed `test_forest_specialty_post_authority_and_rollback` (spec `TS`, level `5`) at
`self.assertEqual(200,request('village.php')[0])`: `AssertionError: 200 != 302`. Baseline integrity 39822309107
passed. The run (17:24 to 17:30Z) was not near a game-day boundary. This run is not acceptance for rescan task 1.

Reproduction on PHP 8.5 / MySQL 8.4 (supporting evidence only):

- Shard 4 through `scripts/tooling-shards.py` twice, and the shard 4 order up to the failing test three times: all
  passed. The player entered the test at level 1, experience 0, `seenmaster` 0, alive, with the day current.
- A probe that repeats the test's own `prepare()`, specialty POST and `village.php` visit hit the failure: 3 of 800
  Backstab (TS 5) rounds, none of 300 rounds at DA 1, MP 5 and TS 3. The 302's `Location` was `shades.php`. At that
  moment WebPlayer had `alive` 0, `hitpoints` 0, level 10, experience 0, `seenmaster` 0, `badguy` empty, and the round's
  page read: "Thieving Kender hits you for 15425 points of damage! ... You may begin fighting again tomorrow."

Root cause: a fixture gap, not a product defect and not MySQL-specific. `rolldamage()` takes the player's defense roll
from `bell_rand(0, defense x defmod)`, whose 1.1.2 curve runs from -0.716599 to 1.712549 of the range, and the
creature's hit is its attack roll minus that defense roll. A negative defense roll therefore becomes a hit of up to
0.716599 x defense x defmod. The fixture gave the player defense 10000 and 10000 hit points; Backstab sets defmod 3,
so a round can deal up to about 21500 (roughly 3 rounds in 1000 deal 10000 or more). The player dies, the round is
an ordinary forest defeat, and `village.php` correctly redirects a dead player to `shades.php`. Only TS 5 raises
defmod in this test, which is why its earlier subtests passed. The failure is random: it is not tied to the shard
order, the experience, `seenmaster` or the database; the commit's new tests only changed which run drew it.
`lib/bell_rand.php` and `rolldamage()` match the historical tag except for the PHP 8 iterator and the PvP loop cap.

Fix: the test's `prepare()` now pins defense 1000, which keeps the largest possible inverted hit at about 2150, far
under the 10000 hit points, with the reason in a comment. The assertion is unchanged: `village.php` must answer 200
and the state must not change. No product code changed; the 1.1.2 combat math is kept.

Other fixtures that visit `village.php` after combat were checked against the same bound. The skeleton companion
case (`test_darkarts_companion_business_state_http`: defense 10000, 10000 hit points, Dark Arts level 1, defmod 1)
can lose at most about 7170 in its one round and stays alive. The other high-defense fixtures (the dragon, Fairy
and PvP bounty cases) do not visit `village.php` after the fight, use a seeded roll, or expect a defeat. None
shares the gap.

Local result with the fix (supporting evidence only): the probe ran 1000 Backstab rounds with no death; shard 4
passed on MySQL 8.4 (46 tests, 878 s) and on MariaDB 11.4 (46 tests, 864 s), each after PHPUnit OK (205 tests).
Static: `test_route_inventory`, `test_tooling_shards`, the historical verifier, the project validator and
`git diff --check` pass.

## Rescan task 1 accepted through `aea4608`, 2026-10-22

Rescan task 1 (`593578e`) is accepted through `aea4608`, its first accepted descendant, which changes only the forest
specialty fixture described above. `593578e`'s own run, Modern core 39822309470, failed (engineering (8.5, mysql:8.4) /
http (4)) and stays on record as a failure; it is not acceptance.

On `aea4608` (`aea46084430feb92d432cc99b3ccc8bbf0b1ac03`), checked through the GitHub API job by job:

| Run | Job | Conclusion |
| --- | --- | --- |
| Modern core 39841362118 | engineering (8.4, mariadb:11.4) / checks | success |
| | engineering (8.4, mariadb:11.4) / http (1) | success |
| | engineering (8.4, mariadb:11.4) / http (2) | success |
| | engineering (8.4, mariadb:11.4) / http (3) | success |
| | engineering (8.4, mariadb:11.4) / http (4) | success |
| | engineering (8.4, mariadb:11.4) / result | success |
| | engineering (8.5, mysql:8.4) / checks | success |
| | engineering (8.5, mysql:8.4) / http (1) | success |
| | engineering (8.5, mysql:8.4) / http (2) | success |
| | engineering (8.5, mysql:8.4) / http (3) | success |
| | engineering (8.5, mysql:8.4) / http (4) | success |
| | engineering (8.5, mysql:8.4) / result | success |
| Baseline integrity 39841362038 | provenance | success |

This closes what task 1 closed: the mercenary camp hire and heal (its Final rescan line), the healer's potions and
companion healing, the gypsy's paid seance, and the bound read-only pages (`list.php`, `hof.php`, `news.php`, the mail
read page).

## Final rescan task 2, 2026-10-22 (candidate)

The twelve OPEN entries handed over above are closed in `RESCAN-TASK2-20261022.md`: five state-changing routes are
CLOSED (`badword.php` writes, `referers.php?op=rebuild`, `superuser.php?op=newsdelete`, `translatortool.php?op=save`,
`untranslated.php?op=list|step2`) and seven are READ-ONLY with their request values bound and output escaped (`bio.php`,
`gamelog.php`, `referers.php`, `superuser.php?op=keepalive`, `translatortool.php` and its list, `untranslated.php`). The
keepalive stays a GET and the referer expiry stays on view; both write server values only (decisions in the evidence
document). Counts: CLOSED 87, DISABLED 9, READ-ONLY 69, OPEN 0, total 165.

`test_rescan_task2_entries_have_their_evidence` (static) checks that each of the twelve has its status, cites the
evidence document and names an HTTP test that exists. Against the task 1 inventory it fails: every entry is OPEN.

New gap found (on the Final rescan list): `common.php`'s referer tracking writes the visitor's `Referer` host and the
request path into `referers.site` (50 characters) and `referers.dest` (255) unchecked; under strict SQL a longer value
fails the page. Not a route of its own; it runs on every page.

## Final rescan task 2 accepted, 2026-10-23

Task 2 is accepted through `107ce87`, the first accepted descendant of its candidate `623ca49`: Modern core
39929029453 and Baseline integrity 39929029457 succeeded. `623ca49`'s own run, Modern core 39868186035, failed on
MariaDB (the referer list's 1.1.2 loop counter) and stays on record. The twelve entries above stand as recorded.

## Final rescan task 3, 2026-10-23 (candidate)

One new entry: `user.php?op=repair`, the user editor's repair path for an account locked out by stored state
(`RESCAN-TASK3-20261023.md`), CLOSED. Counts: CLOSED 88, DISABLED 9, READ-ONLY 69, OPEN 0, total 166.

The SQL sweep in the same document ties each value it bound to its routes: `village.php` and every other page that shows
commentary (`comscroll`), `motd.php` (`newcount`), `hof.php` (the translated "Unknown"), and the shared libraries behind
many routes (the game log, the module API, the PvP list, the title lookup). Each of those entries keeps its status; their
request values are now bound. `common.php`'s referer tracking (not a route of its own) fits its values to the columns.

## Merge gate findings, 2026-10-23

The merge gate verification (`PHASE3-MERGE-GATE-20261023.md`) found two wrong rows; both are corrected above.

- `pvp.php` covered `act=attack`, the PvP entry, under a READ-ONLY row. The entry now has its own CLOSED row, and
  `tests/tooling/test_route_inventory.py` checks the `act` values `pvp.php` reads (`ENTRY_KEYS`): without the row the
  test fails (`pvp.php act: ['attack'] != []`).
- `graveyard.php?op=enter|question` said "no" change, and the haunt and restore rows named only their protected
  actions, but those five views reset `drunkeness` through the Drinks header hook. Decided: kept as 1.1.2 behavior,
  like the referer expiry and the keepalive (one bound write of a fixed value, repeating it gains nothing, it only
  lowers a value, changing it would change gameplay). `op=enter` and `op=question` are now separate rows.

Counts: CLOSED 89, DISABLED 9, READ-ONLY 70, OPEN 0, total 168.

## License and dead weight, 2026-10-24

Maintenance named by Jim (`UNNECESSARY-FILES-20261024.md`, "License and dead weight"). Seven rows are removed with their
files; the features stay disabled and stay at `historical-source-1.1.2`. A request for any of these files now finds no
file (404 from the web server), and `tests/tooling/test_disabled_endpoints.py::test_removed_disabled_features_are_not_found`
checks GET and POST against a plain file server. No shipped file links them
(`test_no_shipped_file_links_a_removed_file`).

Removed entries (status before, and why):

- `logdnet.php` and `logdnet.php?op=list` (DISABLED, 410): LoGDnet stays disabled; `home.php`'s "LoGD Net" link to
  `op=list` is removed with them.
- `payment.php` (DISABLED, 410): PayPal intake stays disabled.
- `rawsql.php` (DISABLED, 410): the SQL/PHP console stays disabled; `superuser.php`'s "Run Raw SQL" link is removed
  with it.
- `source.php` (DISABLED, 410): the source viewer stays disabled; the "View PHP Source" link now opens the configured
  public source (`sourceurl`).
- `paylog.php` (READ-ONLY) and `paylog.php?op=process` (CLOSED): the payment log can never show a new payment while
  payments are disabled; its links in `superuser.php` and `donators.php` are removed.

`images/logdnet.php` (410) is removed too; it was not a top-level page, so it had no row. `donators.php?op=add1|add2`
keeps its row: a transaction credit now returns to `donators.php` instead of the removed payment log.

Counts: CLOSED 88, DISABLED 4, READ-ONLY 69, OPEN 0, total 161.

## Dead weight, round 2, 2026-10-24

Maintenance named by Jim (`UNNECESSARY-FILES-20261024.md`, "Dead weight, round 2"). The 62 top-level pages are
unchanged.

- `create.php?op=forgot|val` is now `create.php?op=val`: 1.1.2's password recovery (`op=forgot`, 410) is removed with
  `home.php`'s "Forgotten Password" link, and `create.php` refuses it as an unknown op (400). Password resets stay an
  admin action in the user editor. `op=val`, the old email validation link, still answers 410 and keeps its row.
- `installer.php?op=trycreate|confirm_overwrite` (DISABLED, 403) is removed: the historical installer stages that linked
  those ops are removed. `installer.php` keeps its row and still answers 403 to any request.
- `common.php`'s "Game Installer" and "Installer (Admins only!)" links to `installer.php` are removed; the two pages
  name the command-line installer in plain text instead.

`test_route_inventory.py::test_no_page_links_a_missing_or_disabled_page` is new: no nav entry, link, form action or
redirect in a shipped file (or a skin) points at a page that does not exist, or at an entry this inventory lists as
DISABLED (each of which says 403, 404 or 410). Before this change it found 19 such links: `common.php` (4, to
`installer.php`), `home.php` (1, to `create.php?op=forgot`) and the removed installer stages (14, to `installer.php`).
Three 1.1.2 links to optional pages 1.1.2 never shipped are recorded in the test and listed for Jim, not removed
(`superuser.php`'s Loot Editor and `village.php`'s Pavilion, shown only if their file exists, and `village.php`'s
hidden `retitle.php` nav).

Counts: CLOSED 88, DISABLED 3, READ-ONLY 69, OPEN 0, total 160.

## The 1.1.2 skins removed, 2026-11-05

Phase 5 task 15 (`PHASE5-TASK15-REMOVE-SKINS-20261105.md`). No entry point is added or removed. `home.php` no longer
changes anything (its skin chooser and the `template` cookie it set are removed; its row above says so), and
`prefs.php?op=save` no longer sets the cookie. `test_route_inventory.py`'s dead-link scan reads the one template,
`templates/resurrection.htm`, in place of the 18 skins (`test_the_link_scan_reads_the_one_template`).

## Web maintenance, 2026-11-06

Phase 6 task 5a (`PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md`). One top-level page is added, `webcron.php` (63 here, with
`common.php` and `battle.php`; `EntryGuardTest` now counts 63 entry points, the two commands included), and Game Settings
gains its web maintenance section: `configuration.php?op=webcron` (READ-ONLY, the status) and
`configuration.php?op=webcron_on|webcron_off|webcron_new` (CLOSED, POST with CSRF). `cron.php` keeps its row: a web
request still gets 404. `installer.php` still answers 403.

Counts: CLOSED 90, DISABLED 3, READ-ONLY 70, OPEN 0, total 163.

## Web setup page, 2026-11-06

Phase 6 task 5b (`PHASE6-TASK5B-SETUP-PAGE-20261106.md`). One top-level page is added, `setup.php` (64 here, with
`common.php` and `battle.php`; `EntryGuardTest` now counts 64 entry points, the two commands included). It has no `op`:
its steps are a POST field `step` (token, verify, install, maintenance, upgrade, continue), each checked against the
mode, the session's grant and the CSRF token, and its row covers them. The host's token file `resurrection-setup.php`
and failure counter `resurrection-setup-failures.php` are not pages: each starts with a line that answers an empty 404,
and both are in `.gitignore`. `installer.php` still answers 403 and `cron.php` 404.

Counts: CLOSED 91, DISABLED 3, READ-ONLY 70, OPEN 0, total 164.

## Account mail, 2026-11-12

Phase 6 task 13a (`PHASE6-TASK13A-20261112.md`). One top-level page is added, `account.php` (65 here, with `common.php`
and `battle.php`; `EntryGuardTest` now counts 65 entry points, the two commands included): its bare row (the fixed 400
page for every other request), `op=open` and `op=confirm` (CLOSED). Game Settings gains its Account mail section:
`configuration.php?op=accountmail` (READ-ONLY, the status) and
`configuration.php?op=accountmail_test|accountmail_on|accountmail_off` (CLOSED, POST with CSRF and an action token).

Counts: CLOSED 94, DISABLED 3, READ-ONLY 72, OPEN 0, total 169.

## Password recovery, 2026-11-12

Phase 6 task 13b (`PHASE6-TASK13B-20261112.md`). `account.php` gains `op=forgot` and `op=reset` (CLOSED), and
`op=open` accepts a recovery link while account mail is on. Game Settings' Account mail section gains the staff switch:
`configuration.php?op=accountmail_staff_on|accountmail_staff_off` (CLOSED, POST with CSRF and an action token). The
sign-in page (`home.php`) links to `account.php?op=forgot` only while account mail is on; no page is added.

Counts: CLOSED 97, DISABLED 3, READ-ONLY 72, OPEN 0, total 172.

## Email verification and address change, 2026-11-13

Phase 6 task 13c (`PHASE6-TASK13C-20261113.md`). `account.php` gains `op=resend` (CLOSED), and `op=open` and
`op=confirm` take a verify or email change link while account mail is on. Preferences gains
`prefs.php?op=verifyemail|changeemail|dismissverify` (CLOSED, POST with CSRF; the first two with an action token), and
`prefs.php?op=save` no longer carries the address. `create.php?op=create` and `login.php` gain the pending sign-up
rules; no page is added.

Counts: CLOSED 101, DISABLED 3, READ-ONLY 72, OPEN 0, total 176.

## Game Settings confirmation, 2026-12-02

Maintenance task 11 (`MAINT11-20261202.md`). Game Settings gains its confirmation page: a save that changes one of the
ten settings marked Asks first saves nothing and shows each change and what it will do, and the page's Confirm and
Cancel post to `configuration.php?op=confirm` (CLOSED, POST with CSRF and a one-use action token bound to the stored
settings and the values sent). No page is added.

Counts: CLOSED 103, DISABLED 3, READ-ONLY 72, OPEN 0, total 178.

## Game Settings saves only what changed, 2026-12-02

Maintenance task 12 (`MAINT12-20261202.md`). `configuration.php?op=save` and `op=confirm` keep their status: a save of
Game Settings compares what was sent with what the form showed, kept in the session with the form's one-use action
token, and stores and logs only what changed; the confirmation carries only those changes. No page or op is added.

Counts: CLOSED 103, DISABLED 3, READ-ONLY 72, OPEN 0, total 178.

## Staff home dashboard and Staff chat, 2026-12-03

Maintenance task 14 (`MAINT14-20261203.md`). Staff home (`superuser.php`) becomes a dashboard and stays READ-ONLY: its
health tiles, counts and game log lines only read what the game already stores. The Grotto's flavour text and the staff
chat move to their own page, `superuser.php?op=chat` (CLOSED: commentary through the shared helper, the same section
and posting rules as before).

Counts: CLOSED 104, DISABLED 3, READ-ONLY 72, OPEN 0, total 179.

## World, the content editors, 2026-12-03

Maintenance task 16 (`MAINT16-20261203.md`). The World pages become staff lists and keep their statuses, addresses,
ops, fields and checks; the creature levels and the weapon and armor dragon kills become filters on the page at the same
addresses. Nasty words gains `badword.php?op=find` (READ-ONLY: a POST with CSRF that writes nothing, as `op=test`). A
quick ban whose reason was emptied is refused on `moderate.php`. No other page or op is added.

Counts: CLOSED 104, DISABLED 3, READ-ONLY 73, OPEN 0, total 180.

## Game and Records, 2026-12-03

Maintenance task 17 (`MAINT17-20261203.md`). Modules, the Game log, Stats, Referring sites and Untranslated texts become
staff lists and keep their statuses, addresses, ops, fields and checks; Modules opens on the installed modules, its
categories and its modules not installed a filter on the page; the Game log's categories, find and date range, and
Stats' three views, are filters on the page at the addresses they had. The Game log runs outside forced navigation, as
`untranslated.php` does: it only reads, and its filters are a GET form and GET links. `modules.php?op=uninstall` is
listed on its own (its question page names what is lost; the op was always there, handled with the other single-module
ops). The translator's T links switch adds `superuser.php?op=tlinks` and `untranslated.php?op=tlinks` (CLOSED: a POST
that sets only the session's switch).

Counts: CLOSED 107, DISABLED 3, READ-ONLY 73, OPEN 0, total 183.

## The Reaper's Ledger, 2026-12-08

Maintenance task 43 (`MAINT43-20261208.md`). `news.php?op=ledger` (READ-ONLY) counts the realm's deaths and victories
from the stored news lines; no other page or op is added.

Counts: CLOSED 107, DISABLED 3, READ-ONLY 74, OPEN 0, total 184.

## The newspaper, 2026-12-08

Maintenance task 44 (`MAINT44-20261208.md`). `news.php` shows the day as a newspaper, with one edition for each game day. It
reads the same news, now by its stored time, and drops its `page` parameter. No page or op is added.

Counts: CLOSED 107, DISABLED 3, READ-ONLY 74, OPEN 0, total 184.

## Fewer clicks in the forest, 2026-12-09

Maintenance task 45 (`MAINT45-20261209.md`). The forest's searches and a secured event's choices show as forms on their
pages too. A search that draws an event shows it, and a secured event's entrance runs from the search's own POST. The
event actions' token scope is `forest-event-<action>`. No page or op is added.

Counts: CLOSED 107, DISABLED 3, READ-ONLY 74, OPEN 0, total 184.

## The Villages help page is gone, 2026-12-20

Maintenance task 123 (`MAINT123-20261220.md`). `runmodule.php?module=villages&op=faq` (CLOSED, a GET that only showed help
text) is removed. The module's help is its questions on `petition.php?op=faqmodules`, which is listed with the F.A.Q.'s
other ops. The op is refused like any unknown one (400).

Counts: CLOSED 115, DISABLED 3, READ-ONLY 79, OPEN 0, total 197.

## The module download, 2026-12-27

Maintenance task 161 (`MAINT161-20261227.md`). `modules.php?op=download` is added (CLOSED: a POST of staff who manage
modules, with the CSRF token and a one-use intent, that fetches a module's zip, checks it against the compatible list and
unpacks it, and never runs it). Updating an installed module is the same handler with the module's state the other way
round. Both are refused while the `module_download` setting is off.

Counts: CLOSED 123, DISABLED 3, READ-ONLY 84, OPEN 0, total 210.

## The root tidy, 2026-12-29

Maintenance task 164 (`MAINT164-20261229.md`, issue #102). The 23 staff pages moved into `staff/` and answer only
there, so the tables name each by its page key (`user.php` is `staff/user.php` on the web). `common.php` and
`battle.php` moved into `lib/` and `installer.php` is deleted, so their three rows (`battle.php` and its ops, `common.php`
and `installer.php`) are gone: none of them was a page a request could use.

Counts: CLOSED 121, DISABLED 2, READ-ONLY 83, OPEN 0, total 206.

## The bard and the lovers are the inn's, 2026-12-30

Maintenance task 168 (`MAINT168-20261230.md`, issue #281). The modules `sethsong` and `lovers` are gone. Their pages are the
inn's: `inn.php?op=bard` (CLOSED, Seth's song), `inn.php?op=flirt` (CLOSED, the flirt and the day's visit) and
`inn.php?op=chat` (READ-ONLY, the chat and the gossip). The two module rows, `runmodule.php?module=sethsong` and
`runmodule.php?module=lovers`, are removed. Both closed pages keep their CSRF token and one-use action token.

Counts: CLOSED 121, DISABLED 2, READ-ONLY 84, OPEN 0, total 207.

## Human is the game's own race, 2027-01-01

Maintenance task 174 (`MAINT174-20270101.md`, issue #281). The module `racehuman` is gone: Human needs no module, and the
newday page's race choice is the game's own. Its row, `runmodule.php?module=racehuman`, is removed.

Counts: CLOSED 121, DISABLED 2, READ-ONLY 82, OPEN 0, total 205.
