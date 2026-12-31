# Serialized-state audit

Date: 2026-09-14. Scope: tracked shipped PHP, excluding tests and tooling. Token-based inventory ignores comments. No archive modules were imported.

**Object-restoration boundary: constrained. Full business-schema closure: BLOCKED.**

The inventory contains **87 sites in 42 files: 31 `serialize()` writers/checks, 55 `ScalarState::read()` calls, and one actual `unserialize()` implementation**. `ScalarState::read()` disables classes, limits input to 1 MiB, depth to 32 and visited nodes to 10,000, accepts only null/boolean/integer/string/finite-float/array values, rejects incomplete objects and cycles, and requires canonical complete serialization. Errors return `false`; callers still need their own exact schema and invalid-state response. PHP session encoding itself is server-owned and is not a call site in this inventory.

`game_stones` no longer restores PHP serialization. `StonesState` accepts bounded JSON only (512 bytes, depth 4), checks keys/types/ranges, side/bet values, even piles and conservation of all 16 stones. Malicious serialized objects and malformed JSON receive rejection. An in-progress pre-conversion Stones blob is rejected instead of migrated; no production runtime was deployed. The second continuation closes the shared Dark Horse contract using an account-owned wager envelope with a unique game ID and committed stake; see the added business schemas below.

## Exact call-site inventory

Each remaining site is listed below. A writer never instantiates an object by itself. Every listed read is now routed through the same constrained implementation; this prevents object construction but does not prove that the contained values are safe business state.

| Site | Operation | Trust source | Expected schema | Remediation / residual risk | Test evidence |
|---|---|---|---|---|---|
| `battle.php:22` | `ScalarState::read` | Account badguy blob populated by combat/core routes | Creature/attack stack arrays with finite combat vocabulary | Object construction removed; complete creature schema and action authority not certified | ScalarStateTest + ExpressionTest; combat/training HTTP BLOCKED |
| `bio.php:123` | `ScalarState::read` | Persisted news/mail translation arguments, including player names | Translation format plus scalar/nested translation arguments | Readers cannot instantiate objects; addnews INSERT now bound; clan writes remain open | ScalarStateTest; news/debug exercised by module routes; clan and translation schemas incomplete |
| `common.php:256` | `ScalarState::read` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `common.php:346` | `ScalarState::read` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `companions.php:56` | `ScalarState::read` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `companions.php:94` | `serialize` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `companions.php:217` | `ScalarState::read` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `healer.php:13` | `ScalarState::read` | Persisted legacy donation/payment configuration or administrative log | Donation preference map / payment metadata array | Constrained read; payments stay disabled, no payment capability restored | ScalarStateTest; legacy schema and readers not fully certified |
| `lib/accounts.php:27` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/accounts.php:27` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/accounts.php:27` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/accounts.php:28` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/accounts.php:28` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/addnews.php:75` | `serialize` | Persisted news/mail translation arguments, including player names | Translation format plus scalar/nested translation arguments | Readers cannot instantiate objects; addnews INSERT now bound; clan writes remain open | ScalarStateTest; news/debug exercised by module routes; clan and translation schemas incomplete |
| `lib/arrayutil.php:32` | `serialize` | Trusted helper arguments or diagnostic display of persisted bytes | Scalar/array debug or conversion value | Constrained restore; writer alone does not instantiate objects | ScalarStateTest; helper is not an authorization boundary |
| `lib/buffs.php:96` | `ScalarState::read` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `lib/clan/applicant.php:26` | `serialize` | Persisted news/mail translation arguments, including player names | Translation format plus scalar/nested translation arguments | Readers cannot instantiate objects; addnews INSERT now bound; clan writes remain open | ScalarStateTest; news/debug exercised by module routes; clan and translation schemas incomplete |
| `lib/clan/applicant_apply.php:14` | `serialize` | Persisted news/mail translation arguments, including player names | Translation format plus scalar/nested translation arguments | Readers cannot instantiate objects; addnews INSERT now bound; clan writes remain open | ScalarStateTest; news/debug exercised by module routes; clan and translation schemas incomplete |
| `lib/clan/clan_membership.php:35` | `serialize` | Persisted news/mail translation arguments, including player names | Translation format plus scalar/nested translation arguments | Readers cannot instantiate objects; addnews INSERT now bound; clan writes remain open | ScalarStateTest; news/debug exercised by module routes; clan and translation schemas incomplete |
| `lib/clan/clan_withdraw.php:44` | `serialize` | Persisted news/mail translation arguments, including player names | Translation format plus scalar/nested translation arguments | Readers cannot instantiate objects; addnews INSERT now bound; clan writes remain open | ScalarStateTest; news/debug exercised by module routes; clan and translation schemas incomplete |
| `lib/commentary_security.php:28` | `serialize` | Persisted moderated comments containing user text and actor metadata | Comment metadata array / scalar text | Object construction removed; commentary service has existing ownership/CSRF handling | ScalarStateTest + existing commentary HTTP; general moderator editor matrix not certified |
| `lib/commentary_security.php:71` | `ScalarState::read` | Persisted moderated comments containing user text and actor metadata | Comment metadata array / scalar text | Object construction removed; commentary service has existing ownership/CSRF handling | ScalarStateTest + existing commentary HTTP; general moderator editor matrix not certified |
| `lib/datacache.php:35` | `ScalarState::read` | Application-generated local cache bytes | Arbitrary bounded scalar/array cache payload | Object construction removed; cache directory must remain application-controlled | ScalarStateTest; filesystem isolation is a separate hosting gate |
| `lib/datacache.php:56` | `serialize` | Application-generated local cache bytes | Arbitrary bounded scalar/array cache payload | Object construction removed; cache directory must remain application-controlled | ScalarStateTest; filesystem isolation is a separate hosting gate |
| `lib/dump_item.php:10` | `ScalarState::read` | Trusted helper arguments or diagnostic display of persisted bytes | Scalar/array debug or conversion value | Constrained restore; writer alone does not instantiate objects | ScalarStateTest; helper is not an authorization boundary |
| `lib/dump_item.php:26` | `ScalarState::read` | Trusted helper arguments or diagnostic display of persisted bytes | Scalar/array debug or conversion value | Constrained restore; writer alone does not instantiate objects | ScalarStateTest; helper is not an authorization boundary |
| `lib/forcednavigation.php:22` | `ScalarState::read` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/forcednavigation.php:24` | `ScalarState::read` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/forcednavigation.php:25` | `ScalarState::read` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/forcednavigation.php:27` | `ScalarState::read` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/forcednavigation.php:28` | `ScalarState::read` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/http.php:44` | `serialize` | Request-derived form values or server-rendered oldvalues hidden field | Form map or nested field array | Serialization alone does not instantiate objects; hidden values are untrusted on return | ScalarStateTest for downstream restores; preference/editor field allowlists remain BLOCKED |
| `lib/inn/inn_room.php:3` | `ScalarState::read` | Persisted legacy donation/payment configuration or administrative log | Donation preference map / payment metadata array | Constrained read; payments stay disabled, no payment capability restored | ScalarStateTest; legacy schema and readers not fully certified |
| `lib/mail.php:137` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail.php:138` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail.php:179` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail.php:180` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail.php:185` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail.php:186` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail.php:289` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail.php:290` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail.php:296` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail.php:297` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail/case_default.php:30` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail/case_read.php:16` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail/case_read.php:21` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail/case_write.php:37` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/mail/case_write.php:42` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/motd.php:48` | `ScalarState::read` | Translation keys, language preferences or admin-authored MOTD persisted in database | Translation argument arrays / language preference map / MOTD poll array | Object construction removed; translation and MOTD field schemas remain incomplete | ScalarStateTest; output remains context-dependent, editor routes BLOCKED |
| `lib/motd.php:222` | `serialize` | Translation keys, language preferences or admin-authored MOTD persisted in database | Translation argument arrays / language preference map / MOTD poll array | Object construction removed; translation and MOTD field schemas remain incomplete | ScalarStateTest; output remains context-dependent, editor routes BLOCKED |
| `lib/output.php:429` | `serialize` | Translation keys, language preferences or admin-authored MOTD persisted in database | Translation argument arrays / language preference map / MOTD poll array | Object construction removed; translation and MOTD field schemas remain incomplete | ScalarStateTest; output remains context-dependent, editor routes BLOCKED |
| `lib/output.php:620` | `ScalarState::read` | Translation keys, language preferences or admin-authored MOTD persisted in database | Translation argument arrays / language preference map / MOTD poll array | Object construction removed; translation and MOTD field schemas remain incomplete | ScalarStateTest; output remains context-dependent, editor routes BLOCKED |
| `lib/output.php:709` | `serialize` | Translation keys, language preferences or admin-authored MOTD persisted in database | Translation argument arrays / language preference map / MOTD poll array | Object construction removed; translation and MOTD field schemas remain incomplete | ScalarStateTest; output remains context-dependent, editor routes BLOCKED |
| `lib/player_mutation.php:59` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/player_mutation.php:60` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/player_mutation.php:64` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/player_mutation.php:77` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/saveuser.php:16` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/saveuser.php:17` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/saveuser.php:18` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/saveuser.php:23` | `serialize` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `lib/systemmail.php:16` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/systemmail.php:20` | `serialize` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/systemmail.php:24` | `serialize` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/systemmail.php:67` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/systemmail.php:71` | `ScalarState::read` | Mail database content, internal translated messages, recipient preferences; player text reaches mailbox readers | Plain string or translation argument array; preference map | Constrained scalar restoration; send/reply identity, bounds and SQL remain open | ScalarStateTest + existing mailbox ownership/rendering HTTP; full mail family BLOCKED |
| `lib/translator.php:134` | `ScalarState::read` | Translation keys, language preferences or admin-authored MOTD persisted in database | Translation argument arrays / language preference map / MOTD poll array | Object construction removed; translation and MOTD field schemas remain incomplete | ScalarStateTest; output remains context-dependent, editor routes BLOCKED |
| `lib/user/user_edit.php:55` | `serialize` | Request-derived form values or server-rendered oldvalues hidden field | Form map or nested field array | Serialization alone does not instantiate objects; hidden values are untrusted on return | ScalarStateTest for downstream restores; preference/editor field allowlists remain BLOCKED |
| `login.php:54` | `ScalarState::read` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `login.php:57` | `ScalarState::read` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `login.php:58` | `ScalarState::read` | Database account state and server session; hydrated preferences, buffs, companions, navigation | Named account maps/lists; allowednavs URL-to-boolean map | Readers reject objects; writers remain PHP encoding for compatibility; exact schemas incomplete | ScalarStateTest, auth HTTP and PlayerMutationTest; account/editor/combat closure remains open |
| `mercenarycamp.php:216` | `ScalarState::read` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `moderate.php:137` | `ScalarState::read` | Persisted moderated comments containing user text and actor metadata | Comment metadata array / scalar text | Object construction removed; commentary service has existing ownership/CSRF handling | ScalarStateTest + existing commentary HTTP; general moderator editor matrix not certified |
| `mounts.php:92` | `ScalarState::read` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `mounts.php:273` | `ScalarState::read` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `newday.php:182` | `ScalarState::read` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `news.php:73` | `ScalarState::read` | Persisted news/mail translation arguments, including player names | Translation format plus scalar/nested translation arguments | Readers cannot instantiate objects; addnews INSERT now bound; clan writes remain open | ScalarStateTest; news/debug exercised by module routes; clan and translation schemas incomplete |
| `paylog.php:37` | `ScalarState::read` | Persisted legacy donation/payment configuration or administrative log | Donation preference map / payment metadata array | Constrained read; payments stay disabled, no payment capability restored | ScalarStateTest; legacy schema and readers not fully certified |
| `paylog.php:65` | `ScalarState::read` | Persisted legacy donation/payment configuration or administrative log | Donation preference map / payment metadata array | Constrained read; payments stay disabled, no payment capability restored | ScalarStateTest; legacy schema and readers not fully certified |
| `prefs.php:298` | `serialize` | Request-derived form values or server-rendered oldvalues hidden field | Form map or nested field array | Serialization alone does not instantiate objects; hidden values are untrusted on return | ScalarStateTest for downstream restores; preference/editor field allowlists remain BLOCKED |
| `src/Security/PvpState.php:11` | `ScalarState::read` | Actor account badguy, produced by locked PvP entry | Owned encounter, one target, bounded finite required fields, live opponent | Minimum PvP schema added; general combat and optional fields remain open | PvpStateTest; funded PvP HTTP/rollback matrix |
| `src/Security/ScalarState.php:17` | `unserialize` | Compatibility bytes from callers below | Bounded scalar/array tree; canonical PHP encoding | Classes disabled; recursively rejects objects; malformed input returns false | ScalarStateTest; global parser only, not business-schema validation |
| `src/Security/ScalarState.php:19` | `serialize` | Compatibility bytes from callers below | Bounded scalar/array tree; canonical PHP encoding | Classes disabled; recursively rejects objects; malformed input returns false | ScalarStateTest; global parser only, not business-schema validation |
| `stables.php:174` | `ScalarState::read` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `stables.php:176` | `ScalarState::read` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `stables.php:196` | `ScalarState::read` | Persisted mount, buff or companion definitions and account state | Buff maps / companion lists / scalar ability maps | Object construction removed; per-field schema and editor authority incomplete | ScalarStateTest + existing buff/race/specialty fixtures; mount/editor routes BLOCKED |
| `train.php:116` | `ScalarState::read` | Account badguy blob populated by combat/core routes | Creature/attack stack arrays with finite combat vocabulary | Object construction removed; complete creature schema and action authority not certified | ScalarStateTest + ExpressionTest; combat/training HTTP BLOCKED |

## Test and residual-risk interpretation

- `ScalarStateTest`: scalar/nested-array compatibility; malformed, trailing, oversized, deep, cyclic and malicious object payloads; wakeup probes do not execute.
- `StonesGameTest`: deterministic completed win, loss/tie, finite draw progression, invalid actions/bets, settlement replay and scope/context/CSRF intent validation.
- `test_create_login_rotate_render_logout`: real Stones choose/bet/draw/settle forms, duplicate submissions, malformed serialized state and normal return navigation.
- `PlayerMutationTest`: account and related DML rollback together, successful retry and rejection of stale account hydration. This is not a guarantee for DDL or external effects.
- Compatibility reads returning `false` do not confer exact field-level validation. Buff/companion, combat, mount, translated mail/MOTD, preferences and administrative schemas remain merge work. User/editor-controlled values still require typed inputs, bound SQL and context-specific output.
- `lib/http.php::postparse()` still serializes array fields while building escaped SQL. It must not be treated as the approved boundary for an unreviewed editor.
- Disabled payments remain disabled. This audit does not authorize payment restoration, external recovery, public serving of internals, or deployment.

Workflow results and the merge decision are recorded in the continuation checkpoint.

## Dark Horse JSON envelope continuation

The PHP serialization inventory remains 87 sites / 41 files, 31 writers/checks, 55 ScalarState readers and one centralized actual unserialize. No compatibility parser was loosened.

`DarkHorseState` (since maintenance task 170 in `modules/darkhorse/`, as are the games' state classes and `TransmutationState` in their modules' folders) adds a bounded 2 KiB/depth-6 JSON envelope to `specialmisc`, with exact keys, a random 128-bit game ID, and owner/game/stage/wager/active/result/settled consistency. Stones retains its bounded conservation schema inside the envelope. Dice data is exactly roll (1..6), tries (1..3), opponent (0..6). Five/Six data is exactly five integers (1..6). Unknown envelope keys, invalid types, foreign ownership, conflicting active games, serialized objects and malformed JSON fail closed. No external request can supply the envelope or result data. Mutation writers execute within the locked account transaction. Combat, mount, buff, companion, translated mail/MOTD and editor schemas remain unclosed.

A record that fails this is refused by the old man and the games (fail closed). Since maintenance task 110 (issue #95)
leaving the tavern clears one that cannot be read. The player can also clear it from the refusal with `op=record`, a
POST with an action token that works only while the record still cannot be read, and nothing is paid back or taken. A
record that can be read is resolved with the old man, and only an active one holds the exit.

Recounted with PHP token_get_all on tracked shipped PHP (excluding tests/tooling/comments): exactly 87 sites / 41 files, 31 serialize, 55 ScalarState::read, one actual unserialize, zero active eval. The new wager ID makes identical Five/Six rolls distinct action contexts. The full existing ScalarState parser limits remain unchanged. Both-target tests now include actual final-write rollback for each game and two-server shared jackpot execution.


## 2026-09-14 PvP schema continuation

Token recount: **88 sites / 42 files; 31 serialize; 56 ScalarState::read; one actual unserialize**. The added read is `src/Security/PvpState.php`. The existing centralized reader and all class/depth/node/canonical/cycle limits remain unchanged. The full inventory above includes this extra read and refreshed line locations; systemmail notification extraction moves its two existing reads without adding restores.

`PvpState` adds a minimum schema for the shipped single-target PvP route: options type, owner, random encounter ID, target and reservation; one opponent; bounded finite health/attack/defense/level/experience/gold/start fields; bounded name/weapon/location; target consistency; no dead/completed opponent. HTTP entry creates this state from the locked account. Continued actions read the actor's stored state, consume its intent and recheck the target reservation. Terminal results clear the state in the combat transaction.

This does **not** certify the general Forest/training combat schema, all optional combat fields, mount/companion/buff schemas, translated mail arrays, preferences, editor oldvalues or navigation schemas. PvP inn/bodyguard and other unexecuted result branches remain separately classified in the route record.

## Cedrik persistence continuation (2026-09-14)

Exact token recount: **87 sites / 42 files / 31 serialize / 55 ScalarState reads / one centralized unserialize**. The only removed call is the second buff restoration in newday.php. New Day now carries the already validated, restored buff list with an explicit cursor reset. No new deserializer or relaxed ScalarState limit was introduced.

TransmutationState defines exact names/text/schema, positive bounded rounds, finite attack/defense modifiers from 0.1 through 2, the 0/1 New Day carry flag and the small existing runtime flag vocabulary. Malformed, stale-zero/negative/oversized, nested or unexpected state fails closed before gameplay. The normal buff container and centralized scalar reader remain in use. Vitality extra-HP bookkeeping is a bounded integer. Other combat, buff, mount, companion, mail and editor business schemas remain open.


## Remaining effects continuation (2026-09-14)

Exact token recount remains **87 sites / 42 files / 31 serialize writers / 55 ScalarState reads / one centralized unserialize**. No serialization is removed or added by these module changes, and all ScalarState class/size/depth/node/cycle/incomplete-object/canonical-completeness limits remain intact.

Fairy accumulated extra HP now uses a bounded nonnegative integer (0..4294967295, missing/empty means zero) before awards and hprecalc; increment overflow fails closed. Declared Fairy carry/award settings are validated before effects. Audrey paidvisit/played and Outhouse used/stage are finite preference values; Seth visit count is a bounded nonnegative integer. These are narrow business-state validators, not certification of the entire preferences serialization envelope. Audrey configured buff names are escaped before entering the legacy trusted buff-name display. General combat, mounts, companions, remaining buffs, translated mail, core preferences, editor oldvalues and navigation business schemas remain BLOCKED.

## Specialty onboarding continuation

No serialization sites changed: **87 sites / 42 files / 31 writers/checks / 55 ScalarState reads / one centralized unserialize**. Onboarding preferences are scalar database values, validated by a business check without changing ScalarState. No combat or companion schema has been added. Both remain BLOCKED; `SPECIALTY-AUTHORITY.md` records the actual consumers and persistence boundaries to close next.


## Dark Arts companion business-state implementation, 2026-09-14 continuation

Starting SHA: `e70429e22d7c0c47570db998e609677c5dcfa2a2`. `SkeletonCompanionState` validates the named skeleton above unchanged ScalarState: exact required fields/text/abilities/ignorelimit, only optional boolean used/suspended, finite positive bounded statistics, current HP at most max HP, and attack/defense/max HP consistent with the historical creation formula. Creation level is recovered from max HP, preserving companions across later player training. No lifetime counter, death immunity, extra modifier, arbitrary ability or nested extension is accepted. Half-point combat statistics remain unchanged. Other named companion arrays are NOT thereby business-certified.

Common hydration rejects malformed encoded maps and skeleton state with a controlled 409 before route gameplay. It preserves the stored blob for explicit repair, with no silent deletion or normalization. The apply_companion producer/fallback also validates skeleton state. Runtime death/removal, combat victory retention, New Day retention and Dragon clearing retain their historical implementation; complete HTTP lifecycle/rollback/replay authority is still pending.

Added SkeletonCompanionStateTest and test_darkarts_companion_business_state_http. The HTTP fixture creates a real skeleton through the existing historical Forest action and checks exact cost 1 (5 to 4), formula statistics, used flag, subsequent login/read, injured/suspended states, malformed stored matrices and unchanged game state on rejected GET/POST. This does NOT certify the historical GET action, stale-form protection, general combat state, or transactional specialty use. CI acceptance pending at this implementation checkpoint. All three specialties remain BLOCKED; **21 PASS / 0 PASS WITH DOCUMENTED LIMITATION / 3 BLOCKED**. Phase 3 incomplete, merge NO, hosting NO.


## Forest specialty transaction implementation

The next implementation adds `forest.php?op=specialty`, shared by DA/MP/TS. GET renders forms, while legacy Forest `skill`/`l` URLs reject before a round. POST requires CSRF and the existing one-use intent bound to player/combat/buff/companion/specialty preference state. The transaction rechecks installed active bundled module, selected identity, strict stored skill/uses, supported level 1/2/3/5 and live Forest state; the request supplies only the level. Existing effect hooks receive the server-resolved identity. Forest round and victory/defeat processing share the existing player transaction. Defeat gains an optional non-flushing mode so the callback can commit before page_footer. Terminal state is cleared inside this specialty transaction. Failed consumed intents require a new form.

`SpecialtyCombatState` is a narrow Forest specialty validator, NOT the general combat schema. It checks exact root/options/enemy key vocabularies, creature identity/name/weapon, bounded HP/attack/defense/level/rewards/player-start HP, finite flags, supported target and reward-map structure. It currently rejects encounters containing dead enemies, rather than claiming multi-target progression certification. Other core combat routes still need their real consumer schemas. No new field/formula/reward value is introduced.

HTTP tests added for all twelve Forest specialty actions: exact use cost and persisted combat/account read, duplicate/replay, late account-write failure after uses and fresh retry; plus stored preference, selected/inactive specialty, level, injected effects, CSRF, combat/target/stale state, anonymous and GET matrices. Exact effect/companion lifecycle/New Day after use and Dragon/other eligible route closure remain incomplete. No specialty promotion. CI pending for this implementation; retained earlier evidence is not represented as acceptance of this new tree. Phase 3 INCOMPLETE, module counts 21/0/3, merge NO, hosting NO.

Inventory delta for this Forest implementation: one new ScalarState read in SpecialtyCombatState and one new buff serializer in specialty_combat. Current source totals: **89 sites / 44 files / 32 writers/checks / 56 ScalarState reads / one centralized unserialize**. Prior dated inventory tables remain historical evidence.


Accepted Forest component at 353ba60ee0fad71fdc46669009c8a349dc4f0ecc: both supported targets, 80 PHPUnit tests / 2,350 assertions / 35 Python-HTTP tests / 315 lint files, zero failures/skips. Modern core 34892412719 and Baseline integrity 34892412674 SUCCESS. The detailed appended Phase 3 checkpoint separates verified Forest authority/cost/effect-parameter/replay/rollback/New Day evidence from remaining module and general-core gates. Final additional tests cover direct battle include rejection, seeded companion death/removal and actual Dragon win/reset clearing; exact-head acceptance is recorded in PR #1. Module counts remain 21/0/3, with 24 lifecycle PASS; Phase 3 incomplete, merge NO, hosting NO.


## 2026-09-14: consumed-effect evidence, schema boundaries unchanged

No serialization writer, reader or validator changed. Inventory remains **89 sites / 44 files / 32 writers-checks / 56 ScalarState::read calls / one centralized unserialize**. ScalarState, SkeletonCompanionState and SpecialtyCombatState are unchanged.

Actual HTTP consumption covers specialty gameplay, regeneration/aura expiration, two-live-target Earth Fist and stale selected-target rejection. This is not a buff business schema. Malformed specialty modifier structures, broader combat families, dead-target progression and general recovery remain BLOCKED. The narrow validator still rejects dead enemies anywhere in the envelope and preserves malformed state for explicit repair. Evidence and limits.


## 2026-09-15: adverse specialty accounting and buff business schema

Continuation from `37bc7d2af907d8ae3b512d51fc0d583e17d627a3`.
`SpecialtyBuffState` validates the finite DA/MP/TS identifiers, exact producer
messages/modifiers/schema, numeric creation fields, positive remaining duration,
and actual engine flags. Authoritative hydration rejects malformed collections
with HTTP 409 before route gameplay, preserving the stored blob for explicit
repair. Buff application and field calculation validate specialty shapes too.
Other named array buffs remain uncertified; this is not the general buff schema.
`ScalarState::read()`, `SkeletonCompanionState` and `SpecialtyCombatState` are unchanged.
No new serialization reader or writer: 89 sites / 44 files / 32 writers-checks /
56 ScalarState reads / one centralized unserialize remains the inventory.

New deterministic HTTP tests cover lethal riposte/retaliation, exact Forest
defeat settlement, shield simultaneous-lethal victory and mushroom recovery,
failed Lifetap, all persistent five-round specialty effects, terminal activation
phase boundaries, and malformed-buff rejection before specialty/ordinary rounds.
Historical costs, formulas, messages and death/victory behavior are unchanged.
See adverse accounting and limits.

All three specialties remain BLOCKED: **21 PASS / 0 limitation / 3 BLOCKED**.
Dragon/prologue GET authority, dead-target progression, full multi-target terminal
semantics and remaining companion/area interactions are not closed. Ordinary
Forest mutation authority, general combat/rewards/defeat/recovery and the other
Phase 3 core gates remain BLOCKED. No 24/24 milestone, merge, hosting or Phase 4.
Exact-head CI acceptance is recorded in PR #1 after publication.

### Retained Transmutation error contract

Full run 34961216418 completed all 46 tests on both targets but failed the
existing Transmutation malformed-state assertion (expected 400, got 409).
All five new specialty HTTP tests passed. Hydration now calls the existing
TransmutationState validator before the shared collection check, preserving
its controlled 400 response for null/malformed potion entries. Specialty
corruption remains 409. Neither validator nor the retained test is weakened.
Local recheck passes 83 PHPUnit tests/2398 assertions and authentication,
Transmutation persistence/failure, and the specialty corruption matrix.
New final-head acceptance is required and recorded in PR #1.


## 2026-09-26: Dragon state and outcome schemas

Token-based recount of tracked shipped PHP (excluding tests, scripts and lab; comments ignored): **93 sites / 46 files / 34 serialize writers/checks / 58 ScalarState::read calls / one centralized unserialize implementation**. Relative to 89/44/32/56/1, Dragon adds two writer sites in `lib/dragon_combat.php` and two compatibility reads in `src/Game/DragonCombatState.php`.

`DragonCombatState::read` checks the actual flat legacy Dragon or one-enemy envelope, type/identity/flags and finite statistics; new persisted envelopes receive an opaque server-owned encounter identity. `DragonCombatState::victory` checks a three-field pending outcome (typed flawless boolean, exact kill count and encounter identity). Neither schema trusts a request outcome or restores objects. `SpecialtyCombatState` now permits consistent nonpositive-HP, dead, untargeted enemy history only with an eligible live target remaining. Contradictions and terminal encounters reject. `SkeletonCompanionState`, `SpecialtyBuffState` and `ScalarState::read()` retain their existing protections. Malformed state is rejected and preserved for explicit repair. Broader arbitrary enemy/buff/editor schemas are still uncertified. Exact test and acceptance limits are in DRAGON-AUTHORITY-20260926.md and PR #1.


## 2026-09-26: Recovery: stable Transmutation contexts, unchanged business schemas

At recovered SHA `4bd0569e43567f29908434826c9d5dc23ad47460`, canonical Transmutation hydration and meaningful-change context rejection pass with the retained Dragon-reset HTTP regression on both supported targets (Modern core 36271747607). New progression/combined-buff tests consume existing schemas and add no serialized writer, reader or validator. Inventory remains 93 sites / 46 files / 34 serialize writers-checks / 58 ScalarState reads / one centralized unserialize. Final acceptance of the added tests is separate and recorded in PR #1; malformed-state recovery and broader business schemas remain open.


## 2026-09-27: recovery verified from published history

See the recovery record. Exact SHA `72ab600fdc8c959ec3240bdc5abaa72f39bd178e` is ACCEPTED by Modern core 36273713605 and Baseline integrity 36273713736. Both supported targets passed 88 PHPUnit tests / 2,462 assertions, 52 Python/tooling and HTTP tests, 321 PHP lint files, both PHPStan and all Composer gates, with no runtime-matrix failures or skips. The baseline-only job separately skips the database-dependent HTTP class. The Transmutation and authversion regressions remain accepted; Dwarf documentation agrees with JSON. All six recovered commits are retained. New specialty test candidate acceptance is recorded separately; no parent result is substituted for it.


### Accepted specialty continuation and independent decision

Exact candidate `2bfe8fc3c7cee4a8a8ac0c3647571a318d243634` passes Modern core **36285456622** and Baseline integrity **36285456697**. Both supported targets: 88 PHPUnit tests / 2,462 assertions, **55** Python/tooling and HTTP tests, 321 lint files, zero runtime-matrix failures/skips, all Composer and both PHPStan gates. All three new regression matrices pass. **Thieving Skills is PASS; totals are 22 PASS / 0 limitation / 2 BLOCKED, with 24 lifecycle PASS.** Dark Arts retains companion combat/fallback transition gaps; Mystical Powers retains area-effect progression and aura/companion gaps. Full independent reasoning and exact boundaries are in the recovery record. Application source, workflows and serialized readers/writers are unchanged. The 24/24 gate remains open; general combat development has not begun. Phase 3 incomplete, merge NO, hosting NO, PR #1 draft. The final documentation commit requires its own terminal exact-head acceptance recorded in PR #1.

## 2026-09-27: Ordinary Forest consumer schemas

Token-based recount: **94 sites / 47 files / 34 serialize writers-checks /
59 ScalarState reads / one centralized unserialize**. The sole new read is
`ForestCombatState::read`; `ScalarState::read` is unchanged. The Forest encounter
producer moved to its caller-owned library without adding serialization authority.

`ForestCombatState` checks the ordinary ordered enemy envelope, live/defeated target
consistency, options, finite statistics, reward-ledger correspondence and new
server-generated encounter identity. `ForestBuffState` and `ForestCompanionState`
check battle-consumer types and delegate exact specialty, Transmutation and Skeleton
Warrior producer invariants to the existing validators. These do not certify every
configured producer or alternate combat family. Specialty state gains only optional
validated encounter metadata, not permission for unrelated ordinary shapes.

Malformed data rejects and remains stored for explicit repair. No normalization,
implicit combat clearing or object restoration. Canonical action contexts ignore
record-field ordering but retain meaningful enemy/buff/companion collection order.
Ordinary GET never calls the mutation engine. Local evidence PASS; exact-head CI
acceptance PENDING, recorded in PR #1. Broader general combat and serialized-state
closure remain BLOCKED. See the exact tests and limits.

## Training/master state candidate, 2026-09-27

`src/Game/TrainingCombatState.php` adds a family-owned ScalarState business read:
one server-selected live master, nearest-level identity, historical Dragon-scaled
statistics/HP bounds, single live target, training level and encounter identity.
Forest rewards/options and terminal continuation are rejected. `train.php` no
longer reads a request-created victory encounter; `lib/training_combat.php`
validates the raw persisted buff root before normalized data can conceal it,
selects the stored master only from authoritative nearest-level rows, and writes
the validated server-created encounter. `ScalarState::read()` and the ordinary
Forest schema are unchanged. No raw unserialize or dynamic execution is added.

Malformed combat/buff/companion state is preserved for operator repair, without
advancement, automatic defeat or clearing. Context canonicalizes record fields
while preserving effect/companion order. Local HTTP matrices cover corrupt roots,
objects, serialization, identities, levels, HP/stats, targets, effects, repair,
stale state, settlement and rollback. See training evidence.
Training acceptance remains BLOCKED pending exact candidate CI; broader serialized
state closure is not claimed.


## PvP consumer schema candidate, 2026-09-27

`PvpState` now allowlists the single-opponent root/options/enemy vocabulary, binds actor/victim/reservation/generation and immutable snapshots, bounds live HP to the recorded maximum, rejects terminal/wrong-family/duplicate/current-target corruption, and checks room-tier metadata. PvP also consumes the existing strict buff/companion validators and validates the historical bodyguard buff. `ScalarState::read()` is unchanged. Invalid/old state is preserved and rejected, requiring explicit repair rather than automatic reset. See exact scope and HTTP evidence. Supported-matrix acceptance remains pending; unrelated serialized producers are not promoted.

## Graveyard torment consumer candidate, 2026-09-27

`GraveyardCombatState` validates a single catalog-backed Graveyard target,
server encounter identity, historically scaled HP/attack/defense/level, favor
reward, starting soul state, live flags and allowed options. It rejects Forest
reward semantics and terminal continuation. Raw companion/buff roots and existing
business validators are checked before transition. Soulpoints/favor/gravefights
retain unsigned database bounds. Corruption is preserved for explicit repair,
never silently cleared or rewarded. `ScalarState::read()` is unchanged.
Full boundary and deterministic proof.
Acceptance awaits exact supported-matrix CI; broader serialized consumers remain
BLOCKED.

## Dragon Point history consumer candidate, 2026-10-03

`DragonPointState` validates raw persisted history before allocation or onboarding.
It requires a scalar-safe, zero-indexed identifier list bounded by persisted kills,
TEXT capacity and the unchanged ScalarState ceiling. Removed-module identifiers
remain displayable/countable without implicit buyability. Malformed roots,
entries and over-allocation preserve state for explicit administrator repair.
The existing `ff` vocabulary and downstream count are retained. See
the narrow trust contract and proofs.
Exact supported CI remains the acceptance gate; broader state closure is not claimed.

## Normal daily-reset consumer candidate, 2026-10-03

The daily reset reads raw persisted Dragon Point history through `DragonPointState`,
buffs through existing specialty/Transmutation/Forest business validators, and
companions through existing skeleton/Forest schemas. Owned mount rows and raw
mount effects are refreshed and validated before use. Malformed state fails closed
without repair/normalization; GET retains stored buff bytes. Equivalent record
field order is canonicalized for the one-use context. The low-level `ScalarState`
reader remains unchanged. Scope and evidence.
Broader serialized consumers and explicit early resurrection remain BLOCKED.

## Mail translation business schema candidate, 2026-10-04

`MailContent` validates the translated system-mail business envelope in addition
to unchanged ScalarState parser protections: nonempty list, string format, at
most 32 scalar arguments, no nested/associative/object/null payloads, bounded
format conversions/counts and encoded/expanded sizes, valid UTF-8 and actual
VARCHAR(255)/TEXT capacity. LoGD color-percent behavior is retained. Only exact
system sender `'0'` permits this interpretation in the active inbox/read UI;
player and GM display mail remain literal, including serialization-looking text.
Replies are owned plain-player sources and cannot originate from system mail.
Invalid stored envelopes remain literal, never `sprintf` argument arrays.

Recomputed token inventory over tracked shipped PHP (excluding tests, lab and
scripts): predecessor **114 sites / 55 files / 41 serialize writers-checks /
72 ScalarState reads / one centralized unserialize**; candidate **112 sites /
53 files / 42 writers-checks / 69 ScalarState reads / one centralized unserialize**.
Five direct active mail display/reply reads were replaced/removed; two reads and
one serialization check live in MailContent. This is a current recount, not a
rewrite of earlier dated totals. No parser limits or historical sources changed.

Mail contract, caller inventory and tests.
The helper/player scope awaits exact CI; caller-specific clan, bank, admin,
haunt and legacy trust work remains open. Accepted predecessor Ramius and broader
New Day are PASS at Modern 37210214161 / Baseline 37210214168 SUCCESS.

## Inventory recount and stables candidate, 2026-10-16

Recounted with the same token method (PHP tokenizer over tracked shipped PHP,
excluding `tests/`, `scripts/` and `lab/`; comments ignored; `serialize(`,
`ScalarState::read(` and `unserialize(` calls). The method reproduces the recorded
**112 / 53 / 42 / 69 / 1** exactly at `4478c06`. Two later accepted commits changed it
without a recorded recount:

- `9c2f458` (clan membership): the notice-subject `serialize()` calls in
  `lib/clan/applicant.php`, `applicant_apply.php`, `clan_membership.php` and
  `clan_withdraw.php` moved into one bound helper in `lib/clan_authority.php`:
  **109 / 50 / 39 / 69 / 1**.
- `cbc0cf4` (clan text): `resurrection_clan_text_context()` serializes its state
  array as hash input for the one-use intent (never stored or read back):
  **110 / 50 / 40 / 69 / 1**.

Accepted at `639b8c5`: **110 sites / 50 files / 40 serialize writers-checks / 69
ScalarState reads / one centralized unserialize**. This is a recount, not a rewrite
of earlier dated totals.

Stables candidate: `stables.php` read `mounts.mountbuff` three times through
ScalarState and used the result unchecked (a malformed buff was fatal after the
purchase was logged). It now reads it once in `resurrection_stables_buff()`
(`lib/stables_authority.php`), which requires an array and fails before any change.
Candidate inventory: **108 / 50 / 40 / 67 / 1**. ScalarState limits are unchanged;
the mount buff business schema beyond "is an array" stays on the roadmap. See
stables authority.

## Stables acceptance and haunting candidate, 2026-10-16

Stables `8257aed` is accepted (Modern core 38831947335, Baseline integrity
38831947372), so the accepted inventory is **108 / 50 / 40 / 67 / 1** at `8257aed`.
The haunting candidate adds no `serialize()`, `ScalarState::read()` or `unserialize()`
call: recounted with the same token method (which again reproduces 112 / 53 / 42 /
69 / 1 at `4478c06`), it stays **108 / 50 / 40 / 67 / 1**. See
haunting authority.

## User editor candidate, 2026-10-16

Bio moderation and donation administration (`c166e2e`) and soul restoration (`6a9a12b`)
added no call: recounted with the same token method (which again reproduces 112 / 53 /
42 / 69 / 1 at `4478c06` and 108 / 50 / 40 / 67 / 1 at `8257aed`), `6a9a12b` is
**108 / 50 / 40 / 67 / 1**.

The user editor candidate removes one writer: `lib/user/user_edit.php` no longer
serializes the form into the `oldvalues` hidden field (the inventory row above,
`lib/user/user_edit.php:55`). The save compares with a server-side snapshot in the
editor's session instead and refuses a posted `oldvalues`. Its intent context is a
SHA-256 of a JSON encoding, not a PHP serialization. Candidate inventory: **107 sites /
49 files / 39 serialize writers-checks / 67 ScalarState reads / one centralized
unserialize**. ScalarState limits are unchanged. See
user editor authority.

## Content editors part 3 candidate, 2026-10-17

Content editors part 1 (`6820b80`) and part 2 (`82a48fb`) added no call: recounted with the
same token method (which again reproduces 112 / 53 / 42 / 69 / 1 at `4478c06` and 108 /
50 / 40 / 67 / 1 at `8257aed`), `82a48fb` is **107 / 49 / 39 / 67 / 1**.

The mount and companion editors (`mounts.php`, `companions.php`, new
`lib/mount_companion_editor.php`) change it:

- `mounts.php` give no longer reads `mounts.mountbuff` itself (ScalarState read removed);
  it uses the stables' checked reader `resurrection_stables_buff()`. The edit form's read
  stays.
- `companions.php` save no longer serializes every posted array (writer removed), and
  take no longer reads `companions.abilities` there (read removed). The edit form's read
  stays.
- `lib/mount_companion_editor.php` adds two writers, the mount buff
  (`resurrection_mount_buff()`, which 1.1.2 serialized through the shared `postparse()`
  in `lib/http.php`) and the companion abilities, both built from the declared fields
  only and checked against their consumers before they are stored, and one read, take's
  abilities, which must be an array and pass combat's companion check.

Candidate inventory: **107 sites / 50 files / 40 serialize writers-checks / 66
ScalarState reads / one centralized unserialize**. ScalarState limits are unchanged. See
content editors part 3.

## Business-schema inventory, 2026-10-17

Recounted at `05485ec` with the same token method, which again reproduces 112 / 53 / 42 /
69 / 1 at `4478c06` and 108 / 50 / 40 / 67 / 1 at `8257aed`: **107 sites / 50 files / 40
serialize writers-checks / 66 ScalarState reads / one centralized unserialize**, unchanged
since content editors part 3 (the account deletion, expiration and completion reporting
tasks added no call).

Each site below has a category from the `ROADMAP.md` list (or "other") and its status after
the serialized business schemas part 1 candidate, against the definition of done in
serialized schemas part 1. "This commit" marks a
closure in that candidate. Line numbers are those at `05485ec`. Statuses other than the
navigation, preference and editor old value closures come from reading the code at
`05485ec`; that document marks which findings were verified by a probe.

| Site | Kind | Category | Status after this commit | Evidence or gap |
|---|---|---|---|---|
| `battle.php:28` | read | general combat | OPEN | Each caller runs its route schema first, but the Forest-specialty caller's `SpecialtyCombatState` is looser than `ForestCombatState`; the post-round value is not re-read before commit on the Dragon and Forest-specialty routes |
| `bio.php:128` | read | translation arrays (news) | OPEN | No shape check before `sprintf_translate`; a non-array gives a TypeError page; no malformed test |
| `common.php:256` | read | buffs | OPEN | Second read after hydration; a non-array silently becomes `[]`; only transmute is checked |
| `common.php:342` | read | companions | OPEN | `SkeletonCompanionState::companions`, 409; exact only for the skeleton warrior, other companions only need to be arrays |
| `companions.php:159` | read | companions | OPEN | Editor display; abilities with wrong types are rendered unchecked; no malformed test |
| `healer.php:13` | read | other: donation config | n/a | Value never used (dead read, as in 1.1.2) |
| `lib/accounts.php:27` | ser | buffs | CLOSED | Constant `[]`, which every buff schema accepts |
| `lib/accounts.php:27` | ser | other: dragon points | CLOSED | Constant `[]`, accepted by `DragonPointState::read` |
| `lib/accounts.php:27` | ser | preferences | CLOSED | Constant `[]`, accepted by `PreferenceState` (`NavigationPreferenceStateTest`) |
| `lib/accounts.php:28` | ser | companions | CLOSED | Constant `[]` |
| `lib/accounts.php:28` | ser | navigation | CLOSED | Constant `[village.php => true]`, accepted by `NavigationState` |
| `lib/addnews.php:75` | ser | translation arrays (news) | OPEN | Writer serializes any arguments with no schema |
| `lib/arrayutil.php:32` | ser | other: shared encoder | n/a | `createstring()`; its callers write badguy and companions, covered under those categories |
| `lib/buffs.php:101` | read | companions | OPEN | Skeleton check only, then `apply_companion` writes without the full schema |
| `lib/clan_authority.php:73` | ser | translation arrays (mail) | CLOSED | Not stored: a bound `WHERE subject=?` comparison |
| `lib/clan_authority.php:157` | ser | other: clan context hash | CLOSED | Not stored: hash input |
| `lib/commentary_security.php:28` | ser | other: commentary snapshot | OPEN | Writer stores `SELECT *` plus author fields with no schema |
| `lib/commentary_security.php:71` | read | other: commentary snapshot | OPEN | `is_array` then 409; keys and types unchecked before the restore INSERT; no malformed test |
| `lib/datacache.php:35` | read | other: data cache | n/a | Not business state; an invalid file reads as a miss and is recomputed |
| `lib/datacache.php:56` | ser | other: data cache | n/a | Not business state |
| `lib/dragon_combat.php:69` | ser | general combat | CLOSED | Serializes what `DragonCombatState::read` returned; `DragonCombatStateTest`, the `test_dragon_specialty_authority_*` tests (split from `test_dragon_specialty_authority_matrix` in Phase 6 task 30) |
| `lib/dragon_combat.php:87` | ser | general combat | CLOSED | `DragonCombatState::victory` exact shape; `test_dragon_transitions_rewards_and_rollback` |
| `lib/dump_item.php:12` | read | other: admin dump display | n/a | Escaped display of a stored value; a failed read shows the literal |
| `lib/dump_item.php:28` | read | other: admin dump display | n/a | `dump_item_ascode()` has no callers |
| `lib/forcednavigation.php:23` | read | buffs | OPEN | Transmute 400 and `SpecialtyBuffState::collection` 409, but only specialty and transmute entries are exact; other buffs only need to be arrays |
| `lib/forcednavigation.php:36` | read | other: dragon points | OPEN | A non-array becomes `[]` without `DragonPointState::read`; `saveuser()` can then overwrite a corrupt history (from code reading) |
| `lib/forcednavigation.php:37` | read | preferences | CLOSED | **This commit**: `PreferenceState::read`, 409 before any write; `NavigationPreferenceStateTest`, `test_navigation_and_preference_state_http` |
| `lib/forcednavigation.php:39` | read | navigation | CLOSED | **This commit**: `NavigationState::read` (with `restorePage`), 409 before any write; same tests |
| `lib/forcednavigation.php:40` | read | navigation | CLOSED | **This commit**: same read as :39 |
| `lib/graveyard_combat.php:13` | read | buffs | OPEN | `ForestBuffState::validate`, 409, nothing written; criterion 4 fails: it rejects buffs 1.1.2 and shipped modules write (the installer Pony mount buff, verified) |
| `lib/graveyard_combat.php:15` | read | companions | CLOSED | `ForestCompanionState`, 409; `test_graveyard_malformed_state_and_explicit_repair` |
| `lib/graveyard_combat.php:91` | ser | general combat | OPEN | Re-read after the round (`GraveyardCombatStateTest`); criterion 4: a 1.1.2 in-flight torment is rejected and no exception is recorded (from code reading) |
| `lib/http.php:44` | ser | other: form helper | n/a | `postparse()` has no callers |
| `lib/inn/inn_room.php:4` | read | other: donation config | n/a | Value never used (dead read, as in 1.1.2) |
| `lib/mail.php:137` | read | translation arrays (mail) | OPEN | Inert: no tracked file includes `lib/mail.php`; the live readers use `MailContent::stored`. Switch or record as excluded |
| `lib/mail.php:138` | read | translation arrays (mail) | OPEN | Inert: no tracked file includes `lib/mail.php`; the live readers use `MailContent::stored`. Switch or record as excluded |
| `lib/mail.php:179` | read | translation arrays (mail) | OPEN | Inert: no tracked file includes `lib/mail.php`; the live readers use `MailContent::stored`. Switch or record as excluded |
| `lib/mail.php:180` | read | translation arrays (mail) | OPEN | Inert: no tracked file includes `lib/mail.php`; the live readers use `MailContent::stored`. Switch or record as excluded |
| `lib/mail.php:185` | read | translation arrays (mail) | OPEN | Inert: no tracked file includes `lib/mail.php`; the live readers use `MailContent::stored`. Switch or record as excluded |
| `lib/mail.php:186` | read | translation arrays (mail) | OPEN | Inert: no tracked file includes `lib/mail.php`; the live readers use `MailContent::stored`. Switch or record as excluded |
| `lib/mail.php:289` | read | translation arrays (mail) | OPEN | Inert: no tracked file includes `lib/mail.php`; the live readers use `MailContent::stored`. Switch or record as excluded |
| `lib/mail.php:290` | read | translation arrays (mail) | OPEN | Inert: no tracked file includes `lib/mail.php`; the live readers use `MailContent::stored`. Switch or record as excluded |
| `lib/mail.php:296` | read | translation arrays (mail) | OPEN | Inert: no tracked file includes `lib/mail.php`; the live readers use `MailContent::stored`. Switch or record as excluded |
| `lib/mail.php:297` | read | translation arrays (mail) | OPEN | Inert: no tracked file includes `lib/mail.php`; the live readers use `MailContent::stored`. Switch or record as excluded |
| `lib/motd.php:48` | read | other: motd poll | OPEN | `body`/`opt` used unchecked |
| `lib/motd.php:222` | ser | other: motd poll | OPEN | Stores posted values unchecked; motd.php is still 1.1.2 SQL |
| `lib/mount_companion_editor.php:134` | ser | mounts | OPEN | Checks `is_array` plus `NewDayState::buffs`, not the combat consumers' check; refuses text `minioncount` |
| `lib/mount_companion_editor.php:158` | ser | companions | CLOSED | Built from typed fields only; `test_mount_and_companion_editor_authority_http` |
| `lib/mount_companion_editor.php:385` | read | companions | OPEN | `ForestCompanionState`, 500 and rollback, but no malformed stored-abilities test (criterion 5) |
| `lib/newday_daily.php:60` | read | mounts | CLOSED | `NewDayState::buffs`, 409; `test_normal_newday_canonical_context_races_and_specialties` |
| `lib/newday_daily.php:64` | read | mounts | CLOSED | Same bytes as :60; hash input |
| `lib/newday_daily.php:89` | read | buffs | CLOSED | `NewDayState::buffs`, 409; `test_normal_newday_stale_replay_transport_and_corruption`, `NewDayStateTest` |
| `lib/newday_daily.php:98` | read | buffs | CLOSED | Hash input; the values are validated at :89 and :90 |
| `lib/newday_daily_outcomes.php:76` | read | mounts | CLOSED | Checked at newday_daily.php:61 in the same transaction (the New Day result buff list is not re-checked: buffs writer gap) |
| `lib/output.php:432` | ser | translation arrays (labels) | CLOSED | Not stored: in-request nav key |
| `lib/output.php:623` | read | translation arrays (labels) | CLOSED | Not stored: decodes the in-request key made at :432 |
| `lib/output.php:712` | ser | translation arrays (labels) | CLOSED | Not stored: lookup key |
| `lib/player_mutation.php:66` | ser | buffs | OPEN | Serializes the session buff list with no schema |
| `lib/player_mutation.php:67` | ser | companions | OPEN | Serializes companions with no schema |
| `lib/player_mutation.php:71` | ser | other: generic save | OPEN | Serializes any array field; prefs are now encoded by `PreferenceState::encode` first (**this commit**), dragon points still fall through (closes with dragon points) |
| `lib/player_mutation.php:84` | ser | other: generic save | CLOSED | Not stored: in-memory `$baseaccount` bookkeeping |
| `lib/pvp_combat.php:26` | ser | general combat | CLOSED | Not stored: hash input |
| `lib/pvp_combat.php:39` | ser | general combat | CLOSED | Not stored: hash input; the badguy it uses is read through `PvpState` |
| `lib/pvp_combat.php:46` | read | buffs | OPEN | `ForestBuffState::validate`, 409; criterion 4 fails as at graveyard_combat.php:13 |
| `lib/ramius_outcomes.php:76` | read | mounts | CLOSED | Checked under lock; result checked by `NewDayState::buffs`; `test_ramius_hooks_canonical_state_and_stale_mount` |
| `lib/ramius_resurrection.php:48` | read | companions | CLOSED | `ForestCompanionState`; `test_ramius_stale_state_settings_and_malformed_authority` |
| `lib/saveuser.php:16` | ser | navigation | CLOSED | **This commit**: stores only `NavigationState::map()` output; `restorepage` and `prefs` are checked in the same place |
| `lib/saveuser.php:19` | ser | buffs | OPEN | Serializes the session buff list with no schema |
| `lib/saveuser.php:20` | ser | companions | OPEN | Serializes companions with no schema |
| `lib/saveuser.php:26` | ser | other: generic save | OPEN | As player_mutation.php:71 |
| `lib/specialty_combat.php:39` | ser | buffs | OPEN | Serializes the buff list after only the transmute step; the specialty route runs no full buff schema |
| `lib/stables_authority.php:34` | read | mounts | OPEN | `is_array` only; a wrongly shaped array is stored through `apply_buff` |
| `lib/systemmail.php:37` | read | preferences | CLOSED | **This commit**: `PreferenceState::read`; a malformed recipient rejects the mail, nothing inserted (`SystemMailTest::testRecipientWithMalformedPreferencesNeverInserts`) |
| `lib/systemmail.php:41` | ser | translation arrays (mail) | CLOSED | `MailContent::translated`; `SystemMailTest` |
| `lib/systemmail.php:42` | ser | translation arrays (mail) | CLOSED | `MailContent::translated`; `SystemMailTest` |
| `lib/systemmail.php:98` | read | translation arrays (mail) | CLOSED | Re-reads its own value through `translated()`; post-commit, best effort |
| `lib/systemmail.php:102` | read | translation arrays (mail) | CLOSED | As :98 |
| `lib/training_combat.php:37` | read | buffs | OPEN | `ForestBuffState::validate`, 409; criterion 4 fails as at graveyard_combat.php:13 |
| `lib/training_combat.php:52` | read | general combat | OPEN | Pre-read for the master id, then `TrainingCombatState::read`; criterion 4: the 1.1.2 `{type:train}` state is rejected and no exception is recorded (from code reading) |
| `lib/training_combat.php:139` | ser | general combat | OPEN | Re-read after the round (`TrainingCombatStateTest`); criterion 4 as :52 |
| `lib/translator.php:137` | read | preferences | CLOSED | **This commit**: `PreferenceState::read` (post-commit mail delivery; a failure skips the email) |
| `login.php:54` | read | other: dragon points | OPEN | Reads prefs and dragon points; prefs now go through `PreferenceState` before the login is recorded (**this commit**); dragon points still fall back to `[]` |
| `login.php:57` | read | buffs | OPEN | No check; the value is unused and never saved by login.php |
| `login.php:58` | read | navigation | CLOSED | **This commit**: `NavigationState::read` and `restorePage` before the login is recorded, 409; `test_navigation_and_preference_state_http` |
| `mercenarycamp.php:216` | read | companions | OPEN | No check; a bad value reaches `apply_companion` and is saved |
| `moderate.php:137` | read | other: commentary snapshot | OPEN | No check; a `false` value is indexed |
| `mounts.php:234` | read | mounts | OPEN | Editor display; a non-array becomes `[]`; non-string fields unchecked |
| `news.php:73` | read | translation arrays (news) | OPEN | As bio.php:128; `test_news_and_bio_format_stored_stray_percent_http` covers valid rows only |
| `paylog.php:37` | read | other: payment log | OPEN | GET loop writes `processdate` from an unchecked value |
| `paylog.php:65` | read | other: payment log | OPEN | Display fields unchecked |
| `prefs.php:310` | ser | editor old values | CLOSED | **This commit**: the hidden `oldvalues` field is no longer written; nothing reads a posted or stored `oldvalues` (posted copies are discarded unread) |
| `src/Game/DragonCombatState.php:13` | read | general combat | CLOSED | `DragonCombatStateTest` (legacy flat format, malformed), the `test_dragon_specialty_authority_*` tests (split from `test_dragon_specialty_authority_matrix` in Phase 6 task 30) |
| `src/Game/DragonCombatState.php:52` | read | general combat | CLOSED | `victory()`; `test_dragon_transitions_rewards_and_rollback` |
| `src/Game/DragonPointState.php:26` | read | other: dragon points | CLOSED | `DragonPointStateTest`, `test_dragon_points_invalid_requests_stale_and_corruption` |
| `src/Game/DragonPointState.php:108` | ser | other: dragon points | CLOSED | Not stored: validation round trip |
| `src/Game/DragonPointState.php:125` | ser | other: dragon points | CLOSED | Not stored: validation round trip |
| `src/Game/ForestCombatState.php:13` | read | general combat | CLOSED | `ForestCombatStateTest`, `test_ordinary_forest_malformed_preserved_and_repair` (1.1.2 shape accepted) |
| `src/Game/GraveyardCombatState.php:24` | read | general combat | OPEN | As graveyard_combat.php:91 |
| `src/Game/SpecialtyCombatState.php:13` | read | general combat | OPEN | Looser than `ForestCombatState` for the same value (no reward-ledger, AI or flag checks) and stricter in two 1.1.2 cases (no `creatureid`, `spellpoints`) |
| `src/Game/TrainingCombatState.php:46` | read | general combat | OPEN | As training_combat.php:52 |
| `src/Security/MailContent.php:53` | ser | translation arrays (mail) | CLOSED | Not stored: size and canonical check inside `translated()` |
| `src/Security/MailContent.php:54` | read | translation arrays (mail) | CLOSED | As :53; `MailContentTest` |
| `src/Security/MailContent.php:72` | read | translation arrays (mail) | CLOSED | `stored()`; `MailContentTest`, `test_player_mail_notifications_commit_failure_preferences_and_display` |
| `src/Security/PvpState.php:11` | read | general combat | CLOSED | `PvpStateTest`, `test_pvp_malformed_state_preserved_and_repaired`; old encounters fail closed by design (`PVP-COMBAT-AUTHORITY-20260927.md`) |
| `src/Security/PvpState.php:69` | ser | general combat | CLOSED | Not stored: hash input |
| `src/Security/ScalarState.php:17` | unser | other: central reader | CLOSED | The primitive; `ScalarStateTest` |
| `src/Security/ScalarState.php:19` | ser | other: central reader | CLOSED | Canonical check; `ScalarStateTest` |

Summary: 49 CLOSED, 50 OPEN, 8 n/a. By category: navigation 5/5 closed, preferences 4/4,
editor old values 1/1, general combat 9 of 16, buffs 3 of 12, companions 4 of 11, mounts 4 of
7, news arguments 0 of 3, mail 8 of 18 (the 10 open sites are the inert `lib/mail.php`),
navigation labels 3/3, other 8 closed, 11 open, 8 n/a of 27.

After the candidate (working-tree recount, same method, new files included): **103 sites / 50
files / 40 serialize writers-checks / 62 ScalarState reads / one centralized unserialize**.
`lib/forcednavigation.php` drops from five reads to two (bufflist, dragonpoints), `login.php`
from three to two (dragonpoints, bufflist), `lib/systemmail.php:37` and `lib/translator.php:137`
are gone, and `prefs.php` no longer serializes `oldvalues`; `src/Security/NavigationState.php`
adds one read and `src/Security/PreferenceState.php` one read and one serialize. ScalarState
limits are unchanged.

## Buffs and mount buffs, part 2 candidate, 2026-10-18

Status of the 12 buff and 7 mount sites of the 2026-10-17 inventory after the serialized
business schemas part 2 candidate (`SERIALIZED-SCHEMAS-PART2-20261018.md`), against the same
definition of done. The first column is the site at `05485ec`, as in the table above; the
second gives where it is now.

| Site at `05485ec` | Now | Category | Status | Evidence |
|---|---|---|---|---|
| `common.php:256` | `common.php:262` read, `:268` `BuffState::read` | buffs | CLOSED | Page load: one schema read after the transmute check; NULL or `''` is no buffs (1.1.2's empty column), anything else that fails gives 409 with nothing written; `test_shipped_buff_shapes_fight_and_malformed_buff_list_http` (12 malformed lists) |
| `lib/accounts.php:27` | unchanged | buffs | CLOSED | Constant `[]` |
| `lib/forcednavigation.php:23` | `:27` read (transmute 400), `:34` `BuffState::read` | buffs | CLOSED | Session start: the full schema replaces the specialty-only collection, 409 |
| `lib/graveyard_combat.php:13` | removed, `BuffState::read` | buffs | CLOSED | The 1.1.2 and shipped shapes pass (criterion 4, `BuffStateTest`); the route's 409 is unchanged |
| `lib/player_mutation.php:66` | removed, `BuffState::encode` | buffs | CLOSED | Only a valid list is stored; a failure throws inside the transaction |
| `lib/pvp_combat.php:46` | removed, `BuffState::read` | buffs | CLOSED | As graveyard |
| `lib/saveuser.php:19` | removed, `BuffState::encode` | buffs | CLOSED | Only a valid list is stored; the graveyard read-only branch keeps the stored value |
| `lib/specialty_combat.php:39` | removed, `BuffState::encode` | buffs | CLOSED | The specialty route's stored list goes through the full schema |
| `lib/training_combat.php:37` | removed, `BuffState::read` | buffs | CLOSED | As graveyard |
| `login.php:57` | removed, `BuffState::read` | buffs | CLOSED | Checked before the login is recorded, 409; the HTTP test's login case |
| `lib/newday_daily.php:89` | removed, `BuffState::read` | buffs | CLOSED | One rule for combat and New Day (`NewDayState::buffs()` is gone); `test_normal_newday_keeps_installer_mount_buff_http`, `NewDayStateTest` |
| `lib/newday_daily.php:98` | `:97` | buffs | CLOSED | Hash input; the value is checked at the `BuffState::read` above |
| `lib/mount_companion_editor.php:134` | `:131` | mounts | CLOSED | The built buff must pass `BuffState::mount()` (through `resurrection_stables_buff()`), 400 and nothing saved; the editor's text fields pass |
| `lib/newday_daily.php:60` | `:60` | mounts | CLOSED | `BuffState::mount()`, New Day's 409 |
| `lib/newday_daily.php:64` | `:63` | mounts | CLOSED | Hash input, same bytes as `:60` |
| `lib/newday_daily_outcomes.php:76` | `:76` | mounts | CLOSED | Checked at `newday_daily.php:60` in the same transaction; applied through `apply_buff()`, which runs the buff schema |
| `lib/ramius_outcomes.php:76` | `:76` | mounts | CLOSED | Checked under lock as before; applied through `apply_buff()` |
| `lib/stables_authority.php:34` | `:38` | mounts | CLOSED | `BuffState::mount()`; a refused buff stops the purchase or feed with 500 before anything is charged (HTTP test) |
| `mounts.php:234` | `:237` | mounts | CLOSED | Editor display: a buff `BuffState::mount()` refuses is shown empty for repair; display only |

New sites: `src/Game/BuffState.php:60` (read, the schema itself) and `:147` (serialize, the
writer's encoder), both CLOSED by `BuffStateTest`.

Summary after this candidate: buffs 12 of 12 closed, mounts 7 of 7. The remaining categories
are unchanged.

Recount (working tree, same token method; it reproduces 103 / 50 / 40 / 62 / 1 at `fd548a3`):
**97 sites / 50 files / 38 serialize writers-checks / 58 ScalarState reads / one centralized
unserialize**. Removed: the second raw buff read in `lib/graveyard_combat.php`,
`lib/pvp_combat.php`, `lib/training_combat.php`, `lib/newday_daily.php` and `login.php`
(each now inside `BuffState::read`), and the buff serializes in `lib/saveuser.php`,
`lib/player_mutation.php` and `lib/specialty_combat.php` (now `BuffState::encode`). Added: one
read and one serialize in `src/Game/BuffState.php`. `lib/specialty_combat.php` leaves the file
count and `src/Game/BuffState.php` joins it. ScalarState limits are unchanged.

## Companions and companion abilities, part 3 candidate, 2026-10-22

Status of the 11 companion sites of the 2026-10-17 inventory after the serialized business
schemas part 3 candidate (`SERIALIZED-SCHEMAS-PART3-20261022.md`), against the same definition
of done. The first column is the site at `05485ec`, as in the table above; the second gives
where it is now. `src/Game/CompanionState.php` is the one schema for the list, each companion
and the abilities; `ForestCompanionState` is removed.

| Site at `05485ec` | Now | Category | Status | Evidence |
|---|---|---|---|---|
| `common.php:342` | removed, `common.php:349` `CompanionState::read` | companions | CLOSED | Page load: NULL or `''` is no companions (1.1.2's empty column), any other value that fails gives 409 with nothing written; `test_mercenary_companions_fight_and_malformed_companions_http` (18 malformed lists on village, forest and the camp, account row and output unchanged) |
| `companions.php:159` | `:161` | companions | CLOSED | Editor display: stored abilities go through `CompanionState::abilities()`; a refused value is shown empty for repair; display only (the editor test's malformed Take cases render the edit page) |
| `lib/accounts.php:28` | unchanged | companions | CLOSED | Constant `[]` |
| `lib/buffs.php:101` | removed, `CompanionState::read` | companions | CLOSED | `apply_companion()` checks the new companion and the whole resulting list and stores only `CompanionState::encode()`; a refused companion throws before anything changes |
| `lib/graveyard_combat.php:15` | removed, `CompanionState::read` | companions | CLOSED | Full schema on the stored row and the hydrated list, 409 as before; `test_graveyard_malformed_state_and_explicit_repair` |
| `lib/mount_companion_editor.php:158` | `:157` | companions | CLOSED | Built from typed fields only, and the built abilities must pass `CompanionState::abilities()` (400, nothing saved); the stored shape stays 1.1.2's |
| `lib/mount_companion_editor.php:385` | `:388` | companions | CLOSED | Take: `CompanionState::abilities()`, then `apply_companion()`; refused gives 500 and rollback; 4 malformed stored-abilities cases in `test_mount_and_companion_editor_authority_http` |
| `lib/player_mutation.php:67` | removed, `CompanionState::encode` | companions | CLOSED | Only a valid list is stored; a failure throws inside the transaction |
| `lib/ramius_resurrection.php:48` | removed, `CompanionState::read` | companions | CLOSED | As graveyard; `test_ramius_stale_state_settings_and_malformed_authority` |
| `lib/saveuser.php:20` | removed, `CompanionState::encode` | companions | CLOSED | Only a valid list is stored |
| `mercenarycamp.php:216` | `:220` | companions | CLOSED | Hire: `CompanionState::abilities()` and `apply_companion()`; refused gives 500 "This companion cannot be hired. Nothing was changed."; 8 malformed abilities cases, gold, gems and list unchanged |

Also changed, outside the counted sites: the battle round's companion writer (`battle.php:523`,
which used the shared `createstring()` encoder) stores `CompanionState::encode()`, so
`lib/arrayutil.php:32` now writes only the badguy; session start (`lib/forcednavigation.php:41`)
checks the stored list (409); every combat route (forest, training, PvP, graveyard, Ramius,
Dragon, the specialty routes) and New Day check the hydrated list with
`CompanionState::collection()`.

New sites: `src/Game/CompanionState.php:58` (read, the schema itself) and `:134` (serialize,
the writer's encoder), both CLOSED by `CompanionStateTest`.

Summary after this candidate: companions 11 of 11 closed. The remaining categories are
unchanged (general combat, news arguments, mail, other).

Recount (working tree, same token method; it reproduces 97 / 50 / 38 / 58 / 1 at `1dfb7c5`):
**93 sites / 49 files / 37 serialize writers-checks / 55 ScalarState reads / one centralized
unserialize**. Removed: the companion reads in `common.php`, `lib/buffs.php`,
`lib/graveyard_combat.php` and `lib/ramius_resurrection.php` (each now inside
`CompanionState::read`), and the companion serializes in `lib/saveuser.php` and
`lib/player_mutation.php` (now `CompanionState::encode`). Added: one read and one serialize in
`src/Game/CompanionState.php`. `lib/buffs.php` and `lib/ramius_resurrection.php` leave the file
count and `src/Game/CompanionState.php` joins it. ScalarState limits are unchanged.

## General combat state, part 4 candidate, 2026-10-22

Status of the 7 general combat sites still OPEN in the 2026-10-17 inventory after the
serialized business schemas part 4 candidate (`SERIALIZED-SCHEMAS-PART4-20261022.md`), against
the same definition of done. The first column is the site at `05485ec`, as in the table above;
the second gives where it is now.

| Site at `05485ec` | Now | Category | Status | Evidence |
|---|---|---|---|---|
| `battle.php:28` | unchanged | general combat | CLOSED | Every caller (`lib/forest_combat.php`, `lib/specialty_combat.php`, `lib/dragon_combat.php`, `lib/training_combat.php`, `lib/graveyard_combat.php`, `pvp.php`) runs its route schema on the stored fight before the round and on the value the round wrote before the commit; the Forest-specialty route now uses `ForestCombatState`, and Dragon and Forest specialty gained the post-round check (409, nothing written); `test_forest_specialty_reads_forest_contract_and_rechecks_round`, `test_dragon_rounds_recheck_stored_state` |
| `lib/graveyard_combat.php:91` | unchanged | general combat | CLOSED | Writes the encounter the search built, which `GraveyardCombatState::read` checks after the round; a 1.1.2 in-flight torment is now upgraded on read (no exception needed); `GraveyardCombatStateTest`, `test_graveyard_112_inflight_torment_is_upgraded_and_continues` |
| `lib/training_combat.php:52` | `:51` | general combat | CLOSED | Pre-read for the master id only, then `TrainingCombatState::read`, which upgrades the 1.1.2 `{type:train}` fight; `TrainingCombatStateTest`, `test_training_112_inflight_fight_is_upgraded_and_continues` |
| `lib/training_combat.php:139` | `:138` | general combat | CLOSED | Writes the new master fight, re-read after the round; as `:51` |
| `src/Game/GraveyardCombatState.php:24` | unchanged | general combat | CLOSED | As `lib/graveyard_combat.php:91` |
| `src/Game/SpecialtyCombatState.php:13` | removed, `ForestCombatState::read` | general combat | CLOSED | The Forest-specialty route reads the one Forest contract; 1.1.2's doppleganger and the Gypsy Bandit's `spellpoints` pass; `SpecialtyCombatStateTest` (now against the Forest contract) |
| `src/Game/TrainingCombatState.php:46` | unchanged | general combat | CLOSED | As `lib/training_combat.php:51` |

New sites: `lib/training_combat.php:142` and `lib/graveyard_combat.php:101` (serialize, the
round writes the state it read, so a 1.1.2 fight is upgraded once inside the round's
transaction), both CLOSED by the two HTTP tests above.

Summary after this candidate: general combat 16 of 16 closed (PvP's old encounters still fail
closed by design). The remaining categories are unchanged (news arguments, mail, other).

Recount (working tree, same token method; it reproduces 93 / 49 / 37 / 55 / 1 at `49baab9`):
**94 sites / 48 files / 39 serialize writers-checks / 54 ScalarState reads / one centralized
unserialize**. Removed: the read in `src/Game/SpecialtyCombatState.php` (file removed). Added:
the two write-backs above. ScalarState limits are unchanged.

## News arguments, mail and other business state, part 5 candidate, 2026-10-22

Status of the 24 sites still OPEN in the 2026-10-17 inventory after the serialized business
schemas part 5 candidate (`SERIALIZED-SCHEMAS-PART5-20261022.md`), against the same definition
of done: 3 news arguments, 10 mail (all in `lib/mail.php`) and 11 other. The first column is
the site at `05485ec`, as in the table above; the second gives where it is now.

| Site at `05485ec` | Now | Category | Status | Evidence |
|---|---|---|---|---|
| `bio.php:128` | removed, `NewsArguments::read` at `:126` | news arguments | CLOSED | A line whose arguments fail is skipped; `NewsArgumentsTest`, `test_news_and_bio_skip_malformed_arguments_http`; the stray-% taunt still renders (`test_news_and_bio_format_stored_stray_percent_http`) |
| `lib/addnews.php:75` | removed, `NewsArguments::encode` at `:77` | news arguments | CLOSED | Refused arguments throw and the caller's transaction rolls back; `SecurityIntegrationTest::testNewsWriterRefusesUnrenderableArgumentsAndTheTransactionRollsBack` |
| `news.php:73` | removed, `NewsArguments::read` at `:65` | news arguments | CLOSED | As `bio.php`; a comment moderator keeps the line's Del link |
| `lib/mail.php:137`, `:138`, `:179`, `:180`, `:185`, `:186`, `:289`, `:290`, `:296`, `:297` | `:139`, `:140`, `:181`, `:182`, `:187`, `:188`, `:291`, `:292`, `:298`, `:299` | mail | EXCLUDED | Inert duplicate of the pre-split mail page: no tracked PHP file includes it at this head or at `historical-source-1.1.2` (`git grep "lib/mail\.php"`); the live mail readers use `MailContent::stored()`. Kept as a historical file, now with the direct-request guard (404 "Not an application endpoint.") |
| `lib/commentary_security.php:28` | removed, `CommentSnapshot::encode` at `:45` | other: commentary snapshot | CLOSED | The one snapshot writer (`resurrection_archive_comment()`); `CommentSnapshotTest` |
| `lib/commentary_security.php:71` | removed, `CommentSnapshot::read` at `:127` | other: commentary snapshot | CLOSED | A refused snapshot is 400 and nothing is restored; `CommentSnapshotTest` |
| `lib/forcednavigation.php:36` | removed, `DragonPointState::history` at `:48` | other: dragon points | CLOSED | 409, nothing written; `DragonPointStateTest::testSessionLoadHistory`, `test_dragon_point_history_checked_at_load_http` |
| `lib/motd.php:48` | removed, `MotdPoll::read` at `:117` and `:180` | other: motd poll | CLOSED | A refused poll shows its subject and author only and refuses votes (409); `MotdPollTest`, `test_motd_route_authority_http` |
| `lib/motd.php:222` | removed, `MotdPoll::encode` at `:383` | other: motd poll | CLOSED | Bound INSERT of the encoded poll; `MotdPollTest`, `test_motd_route_authority_http` |
| `lib/player_mutation.php:71` | removed, `DragonPointState::encode` at `:74` | other: generic save | CLOSED | Dragon points are encoded by their schema; any other array field is refused (`Unencoded stored collection.`), never serialized unchecked |
| `lib/saveuser.php:26` | removed, `DragonPointState::encode` at `:36` | other: generic save | CLOSED | As `lib/player_mutation.php` |
| `login.php:54` | removed, `DragonPointState::history` at `:60` | other: dragon points | CLOSED | 409 before the login is recorded; `test_dragon_point_history_checked_at_load_http` |
| `moderate.php:137` | removed, `CommentSnapshot::read` at `:120` | other: commentary snapshot | CLOSED | A refused snapshot is listed with its moderator and date only, without a checkbox |
| `paylog.php:37` | removed, `PaymentInfo::read` at `:43` | other: payment log | CLOSED | The GET write is gone; `op=process` is a protected POST, and a record that fails stays pending; `PaymentInfoTest`, `test_paylog_process_dates_post_only_http` |
| `paylog.php:65` | removed, `PaymentInfo::read` at `:108` | other: payment log | CLOSED | A record that fails is listed with blank payment fields; `PaymentInfoTest`, `test_paylog_process_dates_post_only_http` |

The sites that stay in place and were already CLOSED: `lib/saveuser.php:22` (navigation, was
`:16`) and `lib/player_mutation.php:92` (in-memory `$baseaccount` bookkeeping, was `:84`; arrays
can no longer reach it, since the loop above refuses them).

New sites, all CLOSED by their PHPUnit tests: `src/Security/NewsArguments.php:27`, `:34` (read)
and `:33` (serialize); `src/Security/CommentSnapshot.php:23`, `:33` (read) and `:22`
(serialize); `src/Security/MotdPoll.php:21`, `:28` (read) and `:27` (serialize);
`src/Security/PaymentInfo.php:21` (read, no writer: payment intake stays disabled); and
`src/Game/DragonPointState.php:61` (serialize, the save encoder). `DragonPointState`'s read
moves into `history()` (`:41`).

Closing status when this candidate is accepted: navigation 5/5, preferences 4/4, editor old
values 1/1, general combat 16/16, buffs 12/12, companions 11/11, mounts 7/7, news arguments
3/3, navigation labels 3/3 closed; mail 8 closed and 10 excluded with evidence; other every
site closed or n/a. **No site of the 2026-10-17 inventory is OPEN.** The gaps found while
closing them are on the `ROADMAP.md` Final rescan list.

Recount (working tree, same token method; it reproduces 94 / 48 / 39 / 54 / 1 at `5bdba80`):
**91 sites / 44 files / 38 serialize writers-checks / 52 ScalarState reads / one centralized
unserialize**. Removed: the reads in `bio.php`, `news.php`, `login.php`, `moderate.php`,
`lib/commentary_security.php`, `lib/motd.php`, the dragon point read in
`lib/forcednavigation.php` and both in `paylog.php`; the serializes in `lib/addnews.php`,
`lib/commentary_security.php`, `lib/motd.php`, and the generic save in `lib/saveuser.php` and
`lib/player_mutation.php`. Added: the eleven schema sites above. `bio.php`, `news.php`,
`login.php`, `moderate.php`, `paylog.php`, `lib/addnews.php`, `lib/commentary_security.php` and
`lib/motd.php` leave the file count; the four new schema files join it. ScalarState limits are
unchanged.

## Recount at the merge gate, 2026-10-23

The merge gate verification (`PHASE3-MERGE-GATE-20261023.md`, finding 3) found that the recorded count, 91 / 44 /
38 / 52 / 1 from the part 5 candidate, no longer matched the source. The same token recount (`serialize(`,
`ScalarState::read(`, `unserialize(` in tracked PHP outside `tests/`, `scripts/` and `lab/`) at each commit since
`c00f2d1`:

| Commit | Count | Change |
|---|---|---|
| `c00f2d1` part 5 | 91 / 44 / 38 / 52 / 1 | the recorded recount |
| `593578e` rescan task 1 | 91 / 44 / 38 / 52 / 1 | the companion hire check moves from `mercenarycamp.php:216` to `lib/service_authority.php:146`; same count, one file out and one in |
| `aea4608`, `623ca49`, `107ce87` | 91 / 44 / 38 / 52 / 1 | none |
| `54e22e6` rescan task 3 | 94 / 45 / 38 / 55 / 1 | three reads in the new admin repair path, `lib/stored_state_repair.php` (one new file) |
| `d3082f2` and this task | 94 / 45 / 38 / 55 / 1 | none |

Neither commit recorded a recount. The four sites:

| Site | Now | Category | Status | Evidence |
|---|---|---|---|---|
| `mercenarycamp.php:216` | `lib/service_authority.php:146` | companions | CLOSED | Unchanged check, moved: `CompanionState::abilities()` and `apply_companion()` before anything is charged; a refusal changes nothing (`ROUTE-INVENTORY-20261022.md`, `test_mercenary_camp_hire_and_heal_authority_http`) |
| new | `lib/stored_state_repair.php:82` | buffs | CLOSED | The repair page's check of the buff list: the session-load potion check, then `BuffState::read()`; it only judges the value, the repair writes the fixed empty list (`RESCAN-TASK3-20261023.md`, `test_user_editor_stored_state_repair_http`) |
| new | `lib/stored_state_repair.php:96` | general combat | CLOSED | The stored fight read once to find the route that continues it, then that route's schema (`ForestCombatState`, `DragonCombatState`, `PvpState`, the Graveyard and Training checks); the repair clears the fight |
| new | `lib/stored_state_repair.php:137` | other: dragon points | CLOSED | Rebuilding a failing history: each entry kept only as a lower-case identifier, otherwise `hp`, then stored through `DragonPointState::encode()`; a history that is not a list becomes one `hp` per Dragon kill |

Recount: **94 sites / 45 files / 38 serialize writers-checks / 55 ScalarState reads / one centralized
unserialize**. **No site is OPEN.** ScalarState limits are unchanged. `CLAUDE.md`'s inventory line now gives this
count.

## Recount after removing unused files, 2026-10-24

`lib/mail.php`, the inert duplicate of the pre-split mail page recorded EXCLUDED above, was removed from `main`
(`UNNECESSARY-FILES-20261024.md`). The same token recount (`serialize(`, `ScalarState::read(`, `unserialize(` in
tracked PHP outside `tests/`, `scripts/` and `lab/`; it reproduces 94 / 45 / 38 / 55 / 1 at `d0e17ab`):

**84 sites / 44 files / 38 serialize writers-checks / 45 ScalarState reads / one centralized unserialize**.

Removed: the ten EXCLUDED reads in `lib/mail.php` (`:139`, `:140`, `:181`, `:182`, `:187`, `:188`, `:291`, `:292`,
`:298`, `:299`), and the file leaves the file count. No other file removed in that commit held a site. Mail is now 8
of 8 closed. **No site is OPEN.** ScalarState limits are unchanged.

## Recount after the license and dead weight task, 2026-10-24

`paylog.php` and its only helper `src/Security/PaymentInfo.php` were removed from `main` with the dead weight Jim named
(`UNNECESSARY-FILES-20261024.md`, "License and dead weight"). The same token recount (`serialize(`,
`ScalarState::read(`, `unserialize(` in tracked PHP outside `tests/`, `scripts/` and `lab/`, comments excluded; it
reproduces 84 / 44 / 38 / 45 / 1 at `acb31f6`):

**83 sites / 43 files / 38 serialize writers-checks / 44 ScalarState reads / one centralized unserialize**.

Removed: the one read in `src/Security/PaymentInfo.php` (`:21`, recorded CLOSED above as a read with no writer), and
the file leaves the file count. `paylog.php` held no site of its own since part 5 (its two reads went through
`PaymentInfo::read`). `PaymentInfoTest` is removed with the class. The `paylog` table stays in the installer and
schema, unread. **No site is OPEN.** ScalarState limits are unchanged.

## Recount after the battle screen, 2026-10-31

Phase 5 task 10 (`PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md`) records each forest foe's and the Green Dragon's
starting hitpoints as `creaturemaxhealth` in the stored fight (`lib/forest_encounter.php`, `lib/dragon_outcomes.php`),
and `ForestCombatState` and `DragonCombatState` accept it as an optional number from 1 to 2147483647. It is one more
key in an array an existing writer serializes; no serialize, `ScalarState::read` or unserialize call was added or
removed. The same token recount (tracked PHP outside `tests/`, `scripts/` and `lab/`, comments excluded) gives the
same numbers at `cf13929` and after the task:

**83 sites / 43 files / 38 serialize writers-checks / 44 ScalarState reads / one centralized unserialize**.

A fight stored before the task has no `creaturemaxhealth` and still passes both schemas. **No site is OPEN.**
ScalarState limits are unchanged.

## Recount at maintenance task 18, 2026-12-04

Phase 6 task 26 (`8ab8888`, 2026-11-18) added one `ScalarState::read` in `lib/newday_daily.php` without a recount here
(recorded in `MAINT5-20261201.md`, "Found, not changed"). Recounted with the same token method (PHP's tokenizer over
tracked PHP outside `tests/`, `scripts/`, `lab/` and `vendor/`, comments excluded; the script is in
`MAINT18-20261204.md`), which reproduces 83 / 43 / 38 / 44 / 1 just before `8ab8888`, 84 / 43 / 38 / 45 / 1 at
`8ab8888` and at `4cce385`, and gives at `09a380e` and with maintenance task 18's change alike:

**84 sites / 43 files / 38 serialize writers-checks / 45 ScalarState reads / one centralized unserialize**.

The added read is the new day's read of the player's stored fight (`badguy`) in `lib/newday_daily.php`, through the
same centralized reader, with its class, size, depth, node, cycle, incomplete-object and canonical-completeness limits unchanged.
Maintenance tasks 1 to 18 added and removed no other site. **No site is OPEN.**

## Recount at maintenance task 21, 2026-12-04

Maintenance task 21 (`MAINT21-20261204.md`, section 9) shows an account's stored values in the account editor as
read-only text. The values with a reader of their own are read by it (`NavigationState`, `PreferenceState`,
`BuffState`, `CompanionState`, `DragonPointState`); the two without one, `donationconfig` (which nothing shipped writes)
and `badguy` (whose schema depends on the fight), are read by one new `ScalarState::read()` in
`lib/account_stored_values.php` (`resurrection_account_stored_decode()`). The value is only shown, never written back,
and a value the reader refuses is shown as "Unreadable" with its size. The same token method (`MAINT18-20261204.md`,
section 9) gives 84 / 43 / 38 / 45 / 1 at `cc15216` and, with this change:

**85 sites / 44 files / 38 serialize writers-checks / 46 ScalarState reads / one centralized unserialize**.

The two site lists differ by that one line. ScalarState's limits are unchanged. **No site is OPEN.**

## Recount at maintenance task 22e, 2026-12-05

Maintenance task 22e (`MAINT22E-20261205.md`, sections 4 and 5) writes an array passed to `debug()` with each key and
value closed inside itself (`resurrection_debug_dump()`, `lib/output.php`). 1.1.2's path, `dump_item()`, reads a value
that is a stored array's serialized text as that array; the new function reads it the same way, by one new
`ScalarState::read()` in `lib/output.php`, so the list shows as before. The value is only shown to staff with the
Debug output flag, never written back, and an object is never made. `dump_item()` and its two reads are unchanged, for
its other callers. The same token method (`MAINT18-20261204.md`, section 9) gives 85 / 44 / 38 / 46 / 1 at `73df037`
and, with this change:

**86 sites / 44 files / 38 serialize writers-checks / 47 ScalarState reads / one centralized unserialize**.

The two site lists differ by that one line (`lib/output.php` already held sites, so the file count is unchanged).
ScalarState's limits are unchanged. **No site is OPEN.**

Maintenance task 112 (`MAINT112-20261218.md`, section 2) adds one optional entry to `ForestCombatState`'s options
vocabulary. It is `search`, one of `''`, `slum`, `thrill` and `suicide`, the kind of forest search that began the fight,
and the win reads it to choose the gem chance. Any other value is refused like any unknown option, and a fight stored
without it is the ordinary search. No read or write site is added, so the counts above are unchanged.
**No site is OPEN.**

Recount at `1.8.0` (maintenance task 135, 2026-12-21). The count uses PHP `token_get_all` on tracked shipped PHP,
skipping tests, scripts, docs, lab and comments. It finds 92 sites in 47 files: 42 `serialize()` calls, 49
`ScalarState::read()` calls and the one `unserialize()` (inside `ScalarState`), and no `eval`. The same count on the
`1.7.0` tree is 87 sites in 45 files, so five sites are new. Four are `serialize()` calls in `lib/game_reset.php`
(maintenance task 117), which write an empty buff list, empty dragon points and companions and the allowed navs of a
reset account. The fifth is a `ScalarState::read()` in `lib/module_fights.php` (maintenance task 106), which reads the
stored fight to clear a module's fight that was left. Both kinds are constrained: a writer never builds an object, and
the read goes through `ScalarState`. This count's method is the one written here. The method of the older counts above
is not recorded, so they do not reproduce it exactly, and the file and line numbers of the inventory table are those of
the day each row was written and have moved since. **No site is OPEN.**

Recount at `1.9.0` (release docs review, 2026-12-26, tree `fa16a9d`). The same count as at `1.8.0`: PHP `token_get_all`
on tracked shipped PHP, skipping tests, scripts, docs, lab and comments, and counting a call to `serialize()` or
`unserialize()` (not a method or a declaration), a call to `ScalarState::read()` and any `eval`. Run on the `v1.8.0` tree
it gives the 92 sites in 47 files recorded above, so the method is the same, and on this tree it finds 94 sites in 49
files: 43 `serialize()` calls, 50 `ScalarState::read()` calls and the one `unserialize()` (inside `ScalarState`), and no
`eval`. Two sites are new, in two new files. One is a `serialize()` call in `lib/ironman.php` (maintenance task 151),
which writes the allowed navs of an account that starts over as a new character (the village and the start page), as
`lib/game_reset.php` does for a reset account; it builds a fixed array of two strings and never an object. The other is
a `ScalarState::read()` in `modules/villages/functions.php` (maintenance task 154), `villages_stored_fight()`, which
reads the player's stored fight only to say whose it is (the Travel module's ambush, a fight of the game's own, or
another module's) so that Travel can hand the player to the right page; the value is only read, never written back, and
a value the reader refuses is "unknown". Both kinds are constrained as before: a writer never builds an object, and the
read goes through `ScalarState`, whose limits are unchanged. The staff-uploaded pictures (maintenance task 153) store
no PHP serialization. **No site is OPEN.**
