# Bundled module certification

**Accepted counts: 24 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 0 BLOCKED (Mystical Powers accepted at descendant `cf6a349`, Modern core 36317455788; see the 2026-10-15 reconciliation below). Lifecycle/metadata: 24 PASS. Modern-core merge: NOT READY. Public hosting: NO.**

This 2026-09-14 continuation updates the original all-BLOCKED checkpoint using new mutation evidence. The earlier Phase 3 history remains in [the original checkpoint](MODERN-CORE-CHECKPOINT-20260913-PHASE3.md). Only the 24 shipped entrypoints are in scope. No archive module was imported. No module is promoted merely because a route renders.

PASS covers the named module in supported bundled use, not arbitrary core/editor routes or public hosting. Find Gold reads server settings, and the shared configuration boundary is now secured; broader administrator editors remain core merge blockers. Optional Cities integration, legacy-column migration and destructive uninstall recovery are outside this fresh-install bundled milestone. A nonsecurity limitation is not invented to disguise a security blocker.

| Module | Version | Lifecycle | Final certification |
|---|---|---|---|
| `cedrikspotions` | 2.6 | PASS | PASS |
| `crazyaudrey` | 1.1 | PASS | PASS |
| `dag` | 1.3 | PASS | PASS |
| `darkhorse` | 1.1 | PASS | PASS |
| `drinks` | 1.1 | PASS | PASS |
| `fairy` | 1.1 | PASS | PASS |
| `findgem` | 1.1 | PASS | PASS |
| `findgold` | 1.1 | PASS | PASS |
| `foilwench` | 1.1 | PASS | PASS |
| `game_dice` | 1.1 | PASS | PASS |
| `game_fivesix` | 1.7 | PASS | PASS |
| `game_stones` | 1.1 | PASS | PASS |
| `glowingstream` | 1.1 | PASS | PASS |
| `goldmine` | 1.0 | PASS | PASS |
| `lovers` | 1.0 | PASS | PASS |
| `outhouse` | 2.0 | PASS | PASS |
| `racedwarf` | 1.1 | PASS | PASS |
| `raceelf` | 1.0 | PASS | PASS |
| `racehuman` | 1.0 | PASS | PASS |
| `racetroll` | 1.0 | PASS | PASS |
| `sethsong` | 1.1 | PASS | PASS |
| `specialtydarkarts` | 1.1 | PASS | PASS |
| `specialtymysticpower` | 1.0 | PASS | PASS |
| `specialtythiefskills` | 1.0 | PASS | PASS |

## Shared evidence

All 24 install, activate, deactivate, reactivate, reinstall and round-trip named setting/preference values using the real API; registrations, dependency enforcement and cache invalidation are tested. All 24 run together. Race/specialty hooks and active daily-hook failure/retry/concurrency tests remain passing. These facts do not certify their untested HTTP mutation boundaries.

The shared player transaction locks/rechecks the actor, binds changed fields, includes related DML, rolls back invalid currency and restores in-memory state on failure. The current-event contract adds POST/CSRF, a session event generation, consumed intent and persisted completion to seven Forest modules. Outhouse additionally persists the paid/free visit stage. Stories, reward ranges, price formulas and probabilities remain historical except documented invalid-state corrections in the continuation checkpoint.

Real HTTP evidence covers Dag placement, Drinks purchase/editor save, all five Cedrik effects, full Stones choose/bet/draw/settle, seven Forest event routes, Outhouse paid/free/wash, Seth song consumption and forged player-preference namespace rejection. See [route security](CORE-ROUTE-SECURITY.md), [serialized state](SERIALIZED-STATE-AUDIT.md) and [continuation results](MODERN-CORE-CHECKPOINT-20260913-PHASE3-CLOSURE.md).

## Per-module evidence and remaining gates

### cedrikspotions (2.6): PASS

PASS in supported bundled scope: real HTTP purchases, exact configured charges, typed effect values and Transmutation business schema; account reload/fresh login; cumulative rounds retain original modifiers/carry flag; actual New Day carry/reset; actual Forest combat consumes one round and expires; actual Dragon victory/reset strips sickness and retains/removes Vitality HP according to carrydk. Malformed/missing/stale state and duplicate purchase coverage; final-account-write failure rolls back the preceding debug log and exact player snapshot, then a fresh intent retries. Shared settings role/CSRF/replay/bounds/ranges and stored configuration behavior are covered. Core onboarding/combat/Dragon reset authorization remains a separate BLOCKED family.

- Previous certification: BLOCKED. Current route component: PASS in the named scope.
- Prior checkpoint evidence remains in the appended Phase 3 record.

### crazyaudrey (1.1): PASS

Village pet/play uses authenticated active-module state, a locked player transaction, typed locked server settings, nonnegative affordable cost/profit, a paidvisit preference, daily played state, POST/CSRF and day/action-bound one-use intents. Historical repeat petting is retained; free or repeated daily basket play is rejected. Configured UTF-8/apostrophe/backslash/markup and escaped buff names pass. Actual HTTP tests cover insufficient funds, forged values, GET/no mutation, CSRF, replay, inactive/anonymous access, final-account-write rollback of account/preferences/profit/debug log, fresh retry and New Day reset. Fixed seeds exercise all basket rewards and both loss/lower-bound paths through Forest and Village callbacks; retained Forest HTTP proves current-event completion/replay. Evidence: test_module_audrey_village_authority and testAudreyDeterministicBasketsAndDailyReset.

- Previous certification: BLOCKED. Current supported bundled scope: PASS.

### dag (1.3): PASS

PASS: real funded PvP win derives actor, target and payout from locked server state; mature open bounties pay once, own/delayed/closed rows do not pay. Four actual CHECK-constraint failures at bounty close, bounty news, in-game mail and final winner credit roll back account/victim/bounty/news/debug/mail state. Fresh intent retries preserved combat safely. Anonymous/ordinary/insufficient/authorized administrator place/close/cleanup/list HTTP matrix, malformed/deleted IDs, invalid targets/amounts, GET/CSRF/replay and literal UTF-8/apostrophe/backslash/LIKE-symbol searches pass. General core settings, account deletion and remaining PvP defeat/inn/combat gates remain separate core blockers.

- Component route result: PASS.

- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### darkhorse (1.1): PASS

PASS in supported bundled scope: mounted entry derives the account mount and declared findtavern preference from server state and uses POST/CSRF/one-use intents; GET does not enter. No mount, invalid/disabled preference, stale/removed mount and replay are tested. Actual Forest discovery and persisted event dispatch are exercised without a mount; forged developer event-handler input cannot select an event for a normal user. Exit confirms on GET and requires POST; replay cannot re-enter or pay. Existing wager/abandonment/information tests remain passing. Shared typed tavern settings and declared mount preferences, including cross-object/module attempts, bounds, stale/deleted objects, output and transaction rollback, are covered.

- Previous certification: BLOCKED. Current route component: PASS in the named scope.
- Prior checkpoint evidence remains in the appended Phase 3 record.

### drinks (1.1): PASS

PASS: protected active purchase, server price, configured hardlimit/maxdrunk boundaries, bounded drunkenness and actual New Day reset pass. Real editor create/save/activate/deactivate/delete passes for SU_EDIT_USERS and legitimately stored canedit; anonymous/ordinary/insufficient/forged/revoked editors are denied. Typed extreme values round-trip; out-of-range, arrays, unknown fields, invalid IDs, GET, missing CSRF and duplicates are rejected. UTF-8/apostrophe/backslash and markup storage/rendering pass. General configuration and administrator preference assignment remain separately tracked core gates.

- Component route result: PASS.

- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### fairy (1.1): PASS

All seven historical outcomes are deterministic: configured turns, net gem reward, max/current HP and specialty skill/use increments. Award boundaries 1 and 5 and both carry flags pass. No-gem give and decline paths complete without reward. Declared settings and bounded accumulated HP fail closed before rewards or recalculation. Real shared-editor invalid/boundary/replay cases and actual Dragon processing prove extra-HP carry/removal. Temporary means maximum HP that does not survive Dragon Kill; Fairy has no separate temporary-HP-only reward. Retained Forest HTTP covers current event, POST/CSRF, completion and replay. Evidence: testFairyConfiguredOutcomesCarryAndInvalidState, test_fairy_settings_and_dragon_carry_http, test_module_purchases_post_csrf_replay_and_effects.

- Previous certification: BLOCKED. Current supported bundled scope: PASS.

### findgem (1.1): PASS

Simple supported Forest reward passes actual GET/no-effect, POST/CSRF, exactly one gem, persisted completion and replay rejection. Active-module/current-event authorization, bound transactional writes and currency bounds apply. No direct mutation, user setting, object preference or serialized state. Optional Cities travel integration is outside this bundled scope.

- Component route result: PASS.
- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### findgold (1.1): PASS

Supported Forest reward passes actual GET/no-effect, POST/CSRF, level-scaled historical reward range, persisted completion and no repeat reward. Server settings supply amounts; bound transactional writes reject invalid resulting currency. No player amount authority or serialized state. Optional Cities integration is outside scope; general administrator settings editor remains a separate core blocker.

- Component route result: PASS.
- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### foilwench (1.1): PASS

Current Forest event requires POST/CSRF and consumed intent. Real HTTP proves exactly one gem spent and one Dark Arts skill increment, no replay increment, no reward without a gem and malformed operation rejection. Existing specialty hook fixtures cover the bundled skill handlers. Bound player/pref transaction and safe LoGD output; no serialized state.

- Component route result: PASS.
- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### game_dice (1.1): PASS

PASS: server-owned wager, roll, attempts and result; positive affordable committed stake; finite bet/pass/keep with at most three player rolls; historical opponent stopping rules and payouts; POST/CSRF, one-use state intent, abandonment, wrong-game and forged-field rejection; real HTTP progression/settlement/rollback/replay and deterministic opponent branches on both targets.

- Component route result: PASS.
- Exact metadata and lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### game_fivesix (1.7): PASS

PASS: server-configured bounded cost/daily quota/jackpot, committed stake, server dice/result, unique wager generation, one-use POST/CSRF, locked shared jackpot and atomic player/pref/settings writes; exact payout/cap/reset unit branches, actual HTTP rollback and replay, two actors on two loopback servers with serial-equivalent jackpot/account results, plus actual New Day hook counter reset on both targets. General administrator settings editor remains a separate core merge blocker.

- Component route result: PASS.
- Exact metadata and lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### game_stones (1.1): PASS

PASS: account-owned, unique-generation JSON wager envelope; stake debited atomically on bet; exact Stones conservation schema; finite choose/bet/draw/settle; loss/tie/win return 0/1/2 stakes; explicit no-refund abandonment and conflicting-game rejection; full HTTP game, replay, malformed state, all-in unit branch and database settlement-failure rollback on both targets.

- Component route result: PASS.
- Exact metadata and lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### glowingstream (1.1): PASS

All ten historical rolls are forced with fixed seeds: death retaining gold/experience, near-death HP/turn loss, full healing plus a turn, gem, turn-only and healing-only results. HP/turn lower bounds and decline are asserted. Retained real Forest HTTP proves current-event authority, POST/CSRF, completion and replay. This module declares no configurable effect values, gold gain/loss or other tunable settings; those generic checklist branches are not applicable. Optional travel remains outside bundled scope. Evidence: testGlowingStreamEveryShippedOutcome and test_module_purchases_post_csrf_replay_and_effects.

- Previous certification: BLOCKED. Current supported bundled scope: PASS.

### goldmine (1.0): PASS

PASS in supported bundled scope: actual Forest HTTP forces all 20 historical mining rolls, no reward, gold, gems, combined rewards, cave-in death, exact configured gold/gem loss (0/25/50/100 percent across HTTP and retained unit evidence), no mount, tether, auto-tether, mount survival/death/player save, and rescue via all four shipped race hooks. Validated declared settings and mount preferences, current mount record and race rescue settings bind the one-use event intent and are rechecked under transaction locks. GET preserves gameplay state; anonymous/inactive, malformed action, missing/stale mount, malformed preferences/settings, stale form and replay checks pass. Final-account-write failure rolls back account/news/debug writes; failed intent remains consumed and fresh retry succeeds. Story output retains color formatting and escapes HTML. No random distribution test or gameplay rebalance.

- `test_goldmine_deterministic_http_authority`, retained `testGoldmineDeathWithoutMountHasDefinedOutcome`, shared mount/settings editor HTTP tests, and all 24 lifecycle checks.
- Both supported targets: Modern core [34837310102](https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/actions/runs/34837310102), baseline [34837310095](https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/actions/runs/34837310095).

### lovers (1.0): PASS

PASS: actual Inn-to-form HTTP preserves seven alternative flirt choices on both NPC paths; married +/- charm/buff, unmarried success/no-effect/loss, bounded choices and forged effect/path rejection, living/current daily eligibility, active/authenticated module, read-only GET, POST/CSRF/state intent, stale/replay rejection, database persistence and subsequent login, actual New Day reset plus marriage attrition/divorce, final-account news/debug/preference rollback and fresh retry, escaped configured text with LoGD formatting. Evidence: test_lovers_alternative_choices_daily_authority_http.

- Both supported targets: Modern core 34841113158, baseline 34841112989 at `72a43cc0cfd4e6e653a943a5377d7adbfc4139db`.
- Previous certification: BLOCKED. No sequential dialogue stages were introduced.

### outhouse (2.0): PASS

Real HTTP deterministically covers paid/free entry, configured cost, paid gold/gem/turn rewards, no reward, free gold reward/no reward, no-wash penalty and currency floor, exhausted daily visits, fresh-form stage bypass, GET/no mutation, CSRF, duplicate/replay, invalid settings/preferences and actual New Day reset/fresh entry. Locked declared settings and strict used/stage values reject malformed state; intents include account/game-day context. The historical nowash comparison (roll >= badmusthit) is retained. Evidence: test_outhouse_configured_outcomes_http and retained paid/free/wash HTTP.

- Previous certification: BLOCKED. Current supported bundled scope: PASS.

### racedwarf (1.1): PASS

PASS: test_race_onboarding_http_authority follows real rendered POST forms and independently proves active choice display, authenticated/CSRF authority, exact race/main-village persistence, forged race/module/filename/location/stat rejection, stale/inactive/anonymous denial, no selection GET, no automatic inactive fallback, duplicate/reselection/replay rejection, final-account rollback and fresh retry. Cities remains absent. Both supported targets pass at 77c58792f87afad71c0db5fc77042cd39ab418b8, Modern core 34842503298 and Baseline integrity 34842503326. Dwarf creature-gold modifier and no-Cities location semantics remain unchanged.

- Recovery correction: the Markdown row and subsection were stale; JSON and the accepted race-onboarding matrix already recorded PASS. This is reconciliation, not a new promotion.
- Exact metadata and lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### raceelf (1.0): PASS

PASS: test_race_onboarding_http_authority follows real rendered POST forms and independently proves active choice display, authenticated/CSRF authority, exact race/main-village persistence, forged race/module/filename/location/stat rejection, stale/inactive/anonymous denial, no selection GET, no automatic inactive fallback, duplicate/reselection/replay rejection, final-account rollback and fresh retry. Cities remains absent. Both supported targets pass at 77c58792f87afad71c0db5fc77042cd39ab418b8, Modern core 34842503298 and Baseline integrity 34842503326. Elf defense, PvP/adjuststats and New Day buff formulas remain unchanged.

- Previous certification: BLOCKED. Existing runtime, lifecycle and combined-hook evidence retained.

### racehuman (1.0): PASS

PASS: test_race_onboarding_http_authority follows real rendered POST forms and independently proves active choice display, authenticated/CSRF authority, exact race/main-village persistence, forged race/module/filename/location/stat rejection, stale/inactive/anonymous denial, no selection GET, no automatic inactive fallback, duplicate/reselection/replay rejection, final-account rollback and fresh retry. Cities remains absent. Both supported targets pass at 77c58792f87afad71c0db5fc77042cd39ab418b8, Modern core 34842503298 and Baseline integrity 34842503326. Human daily Forest-fight bonus remains +2 at its historical default.

- Previous certification: BLOCKED. Existing runtime, lifecycle and combined-hook evidence retained.

### racetroll (1.0): PASS

PASS: test_race_onboarding_http_authority follows real rendered POST forms and independently proves active choice display, authenticated/CSRF authority, exact race/main-village persistence, forged race/module/filename/location/stat rejection, stale/inactive/anonymous denial, no selection GET, no automatic inactive fallback, duplicate/reselection/replay rejection, final-account rollback and fresh retry. Cities remains absent. Both supported targets pass at 77c58792f87afad71c0db5fc77042cd39ab418b8, Modern core 34842503298 and Baseline integrity 34842503326. Troll attack, PvP/adjuststats and New Day buff formulas remain unchanged.

- Previous certification: BLOCKED. Existing runtime, lifecycle and combined-hook evidence retained.

### sethsong (1.1): PASS

Actual HTTP forces every one of the 19 song results, plus female charm, HP floor, insufficient gold, zero gems and overfull HP. Configured fixed rewards/losses and visit limits, no-effect result, GET/no mutation, CSRF, replay, exhaustion, a second fresh valid visit and New Day reset pass. Declared ranges, paired reward bounds, nonnegative effect/counter values and locked current settings are checked before mutation. One-use intent includes account/game-day context. Historical song content, odds and effect formulas are retained. Evidence: test_sethsong_all_configured_effects_http and retained Seth HTTP/newday hook fixtures.

- Previous certification: BLOCKED. Current supported bundled scope: PASS.

### specialtydarkarts (1.1): PASS

PASS in supported bundled Dark Arts scope: retained onboarding; levels 1/2/3/5 and exact costs; Forest/Dragon authority; adverse/defeat accounting and duration; SkeletonCompanionState, SpecialtyCombatState and SpecialtyBuffState; New Day after actual use; malformed/stale state and module/file/handler rejection; encounter identity, stored Dragon victory and forged flawless rejection. Accepted companion evidence closes injury/death/removal ordering, healthy/injured carry on player defeat, zero/negative Forest target progression, stale-target rejection, final victory, Dragon exact-zero companion death versus overkill, pending victory/continuation/cleanup, fallback producer and existing-warrior coexistence, real combined casts and natural expiration, terminal ordering, replay, rollback and fresh-form retry. No supported Dark Arts behavior gap remains identified. Evidence: be545112cd8dd7471a3d70e66bc884f211f549b6, Modern core 36306254008 SUCCESS and Baseline integrity 36306254020 SUCCESS; see DARK-ARTS-COMPANION-20260927.md. Earlier continuation fields retain historical checkpoint limits, superseded by this acceptance.

- Final supported bundled module result: PASS; certification 23/0/1.
- Mystical Powers remains BLOCKED; all 24 lifecycle checks remain PASS.

### specialtymysticpower (1.0): PASS

Candidate promotion: retained onboarding, Forest/Dragon authority, exact costs,
malformed/stale rejection, POST/CSRF, replay, rollback, New Day, schema and Dragon
outcome evidence is complemented by six exact HTTP tests closing Earth Fist,
Lifetap and shield progression; regeneration/aura transitions and expiration;
companion ordering, injury and terminal outcomes; all-four-effect natural
expiration; late-write rollback and fresh retry. See the independent
[Mystical Powers evidence](MYSTICAL-POWERS-20260927.md).

- Final supported bundled candidate result: PASS. Exact-head CI acceptance PENDING.
- 2026-10-15: accepted at descendant `cf6a349` (Modern core 36317455788, Baseline integrity 36317455823), not at the exact candidate. See the reconciliation below.
- The 24/24 candidate milestone does not complete Phase 3 or permit merge/hosting.
- Exact metadata and retained lifecycle evidence remain in the JSON record.

### specialtythiefskills (1.0): PASS

Shared onboarding, Forest and Dragon specialty authority, exact costs, invalid level/use/state rejection, POST/CSRF, replay, persistence, rollback, New Day restoration, buff schemas and retained Dragon-reset hooks have accepted component evidence through `72ab600`. PASS in supported bundled scope. Accepted TS1/TS2/TS3/TS5 target progression and all-four-effect expiration are complemented by exact combined target-transition, final-active-round, terminal rollback and fresh-retry evidence at `2bfe8fc`. See [the independent decision and exact CI evidence](PHASE3-RECOVERY-20260927.md). Ordinary Forest/general core authority remains a separate merge blocker.

- Final supported bundled module result: PASS.
- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

## Second Phase 3 continuation evidence

Stones, Dice and Five/Six are promoted after both supported jobs pass the full expanded HTTP, deterministic payout, replay and rollback tests. Modern core 34783935347 and Baseline integrity 34783935406 pass at implementation `1a6cd7340978e68fa43e7b2d015f4ca513d130ec`. Totals: 65 PHPUnit tests / 1612 assertions / 16 Python tests / 300 linted PHP files, zero skips. General settings, object-preference, combat and other core route gates remain independent merge blockers. No other module was promoted or silently declared complete.

## Dag/Drinks continuation evidence (2026-09-14)

Dag and Drinks are individually promoted after their named remaining gates passed on both targets at `d575acfcf7631201b0f195f0fe10be11fe0d63ec`. Counts are **8 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 16 BLOCKED; 24 lifecycle PASS**. The six previously certified modules remain PASS. The JSON includes a concrete next required gate for each BLOCKED module.

Modern core [34792299180](https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/actions/runs/34792299180) and Baseline integrity [34792299186](https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/actions/runs/34792299186) pass. Each supported target runs 67 PHPUnit tests, 1,692 assertions and 20 Python tests with zero skips; 302 PHP files lint with zero failures; both PHPStan policies and Composer gates pass. The final documentation commit is rerun and its exact-head result is recorded in PR #1.

Neither promotion certifies the shared administrator configuration/preference editor, all systemmail callers, full PvP core or character deletion. Cedrik's configured prices are closed; its Transmutation persistence and settings-editor gates are still BLOCKED. No other module is promoted by inference from this test count.

## Cedrik / shared editor / Dark Horse continuation

All eight previously certified modules remain PASS. Cedrik and Dark Horse are added only after both supported targets pass. Lifecycle remains 24 PASS. Goldmine gains tested shared preference infrastructure but stays BLOCKED for its configured gameplay outcomes. Other consumers are not automatically certified by a secure shared primitive. See the latest appended checkpoint for all 24 previous/final decisions and remaining gates.


## Remaining effects continuation (2026-09-14)

Five modules promoted individually: Crazy Audrey, Fairy, Glowing Stream, Outhouse and Seth. Goldmine and Lovers remain BLOCKED; all four race and all three specialty onboarding/combat gates remain BLOCKED. The original ten certifications remain intact. Test-only random fixtures are installed solely in disposable test databases and removed afterwards; production random APIs, outcomes and probabilities are unchanged. Current implementation evidence is in the appended closure checkpoint.

Latest supported implementation `77c58792f87afad71c0db5fc77042cd39ab418b8`: 74 PHPUnit tests / 2,231 assertions / 32 Python and HTTP tests / 309 PHP files linted; zero failures or skips on either supported target. Modern core 34842503298 and Baseline integrity 34842503326 SUCCESS. Three specialty certifications remain BLOCKED; this is not Phase 3 completion.

## Specialty onboarding continuation

The shared onboarding implementation and actual HTTP evidence are described in [SPECIALTY-AUTHORITY.md](SPECIALTY-AUTHORITY.md). All three specialties remain BLOCKED until their actual combat boundary is proven. Counts remain **21 PASS / 0 PASS WITH DOCUMENTED LIMITATION / 3 BLOCKED**. Both supported targets PASS at 82bb591d5355ccd0e5a071f1d4fd3efd7033c7ba: 74 PHPUnit tests / 2231 assertions / 33 Python and HTTP tests / 310 PHP files linted; zero failures/skips. Modern core 34886260212 and Baseline integrity 34886260167 SUCCESS. Hook/formula tests do not substitute for HTTP combat certification.


## Dark Arts companion business-state implementation, 2026-09-14 continuation

Starting SHA: `e70429e22d7c0c47570db998e609677c5dcfa2a2`. `SkeletonCompanionState` validates the named skeleton above unchanged ScalarState: exact required fields/text/abilities/ignorelimit, only optional boolean used/suspended, finite positive bounded statistics, current HP at most max HP, and attack/defense/max HP consistent with the historical creation formula. Creation level is recovered from max HP, preserving companions across later player training. No lifetime counter, death immunity, extra modifier, arbitrary ability or nested extension is accepted. Half-point combat statistics remain unchanged. Other named companion arrays are NOT thereby business-certified.

Common hydration rejects malformed encoded maps and skeleton state with a controlled 409 before route gameplay. It preserves the stored blob for explicit repair, with no silent deletion or normalization. The apply_companion producer/fallback also validates skeleton state. Runtime death/removal, combat victory retention, New Day retention and Dragon clearing retain their historical implementation; complete HTTP lifecycle/rollback/replay authority is still pending.

Added SkeletonCompanionStateTest and test_darkarts_companion_business_state_http. The HTTP fixture creates a real skeleton through the existing historical Forest action and checks exact cost 1 (5 to 4), formula statistics, used flag, subsequent login/read, injured/suspended states, malformed stored matrices and unchanged game state on rejected GET/POST. This does NOT certify the historical GET action, stale-form protection, general combat state, or transactional specialty use. CI acceptance pending at this implementation checkpoint. All three specialties remain BLOCKED; **21 PASS / 0 PASS WITH DOCUMENTED LIMITATION / 3 BLOCKED**. Phase 3 incomplete, merge NO, hosting NO.


## Forest specialty transaction implementation

The next implementation adds `forest.php?op=specialty`, shared by DA/MP/TS. GET renders forms, while legacy Forest `skill`/`l` URLs reject before a round. POST requires CSRF and the existing one-use intent bound to player/combat/buff/companion/specialty preference state. The transaction rechecks installed active bundled module, selected identity, strict stored skill/uses, supported level 1/2/3/5 and live Forest state; the request supplies only the level. Existing effect hooks receive the server-resolved identity. Forest round and victory/defeat processing share the existing player transaction. Defeat gains an optional non-flushing mode so the callback can commit before page_footer. Terminal state is cleared inside this specialty transaction. Failed consumed intents require a new form.

`SpecialtyCombatState` is a narrow Forest specialty validator, NOT the general combat schema. It checks exact root/options/enemy key vocabularies, creature identity/name/weapon, bounded HP/attack/defense/level/rewards/player-start HP, finite flags, supported target and reward-map structure. It currently rejects encounters containing dead enemies, rather than claiming multi-target progression certification. Other core combat routes still need their real consumer schemas. No new field/formula/reward value is introduced.

HTTP tests added for all twelve Forest specialty actions: exact use cost and persisted combat/account read, duplicate/replay, late account-write failure after uses and fresh retry; plus stored preference, selected/inactive specialty, level, injected effects, CSRF, combat/target/stale state, anonymous and GET matrices. Exact effect/companion lifecycle/New Day after use and Dragon/other eligible route closure remain incomplete. No specialty promotion. CI pending for this implementation; retained earlier evidence is not represented as acceptance of this new tree. Phase 3 INCOMPLETE, module counts 21/0/3, merge NO, hosting NO.


Accepted Forest component at 353ba60ee0fad71fdc46669009c8a349dc4f0ecc: both supported targets, 80 PHPUnit tests / 2,350 assertions / 35 Python-HTTP tests / 315 lint files, zero failures/skips. Modern core 34892412719 and Baseline integrity 34892412674 SUCCESS. The detailed appended Phase 3 checkpoint separates verified Forest authority/cost/effect-parameter/replay/rollback/New Day evidence from remaining module and general-core gates. Final additional tests cover direct battle include rejection, seeded companion death/removal and actual Dragon win/reset clearing; exact-head acceptance is recorded in PR #1. Module counts remain 21/0/3, with 24 lifecycle PASS; Phase 3 incomplete, merge NO, hosting NO.


## 2026-09-14: consumed effects and independent authority continuation

Implementation `426a36deaaebfb6c4f1c8a59f02ae4d92ac7202d` adds six actual HTTP tests and retains onboarding, twelve Forest actions, rollback/New Day, direct battle entry and companion lifecycle regression. [Specialty combat accounting](SPECIALTY-COMBAT-ACCOUNTING.md) records exact gameplay results, authority matrices, active callers and limits.

All twelve paths independently reject wrong/no/inactive specialty, skill/use failures, malformed/stale/terminal combat and invalid CSRF/levels. All twelve reject uninstalled/inactive modules, missing files and invalid/missing/conditional handlers, including forms issued before availability changed. The dispatcher requires and locks the exact unconditional selected handler. Training and graveyard never expose specialties and now reject forged GET/POST skill/l before bootstrap.

New evidence includes actual modifiers, Lifetap hit/riposte healing, shield reflection, Voodoo zero/below-zero victory, skeleton contribution/death, fallback minions, regeneration/aura/caps/expiration, two-live-target Earth Fist, stale target selection and exact terminal rewards/replay. Remaining adverse-effect/lifetime combinations, Dragon authority, dead-target progression, defeat and specialty buff schemas remain open.

**21 PASS / 0 PASS WITH DOCUMENTED LIMITATION / 3 BLOCKED; 24 lifecycle PASS.** No promotion. General combat BLOCKED; Phase 3 incomplete; merge NO; hosting NO.

Implementation CI: Modern core 34898989358 hit the 15-minute job deadline on both targets (cancelled, no assertion failure in completed tests); full HTTP acceptance was not reached. Both passed 80 PHPUnit tests / 2,350 assertions / 315 lint files, Composer and both PHPStan gates. Baseline integrity 34898989352 SUCCESS. Final publication raises the job limit to 25 minutes without dropping checks; new exact-head acceptance is required. Final publication acceptance uses new exact-head runs recorded in PR #1.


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
See [adverse accounting and limits](SPECIALTY-ADVERSE-ACCOUNTING-20260915.md).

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


## 2026-09-26: Dragon authority and initial defeated-target closure

See [the Dragon execution record](DRAGON-AUTHORITY-20260926.md) for the route inventory, tests, state contracts and independent certification decisions. Dragon now owns POST/CSRF/state-bound transactional combat and stored-outcome continuation; the historical reset preserves modern login generations. The narrow Forest validator accepts consistent dead-A/live-B history, with focused TS2 progression/settlement tests. Remaining Dark Arts companion/fallback, Mystical Powers aura/area/combined ordering, and TS1/3/5 progression/combined-modifier cases prevent promotion. Counts remain **21 PASS / 0 limitation / 3 BLOCKED**. Final exact-head CI evidence is recorded in PR #1; earlier accepted workflow IDs do not validate this new tree.


## 2026-09-26 recovery and Thieving Skills continuation

Recovered exact SHA `4bd0569e43567f29908434826c9d5dc23ad47460` is accepted by Modern core **36271747607** and Baseline integrity **36271747672**, both completed SUCCESS. Both supported targets passed PHPUnit **88 tests / 2,462 assertions**, Python/HTTP **50 tests**, lint **321 PHP files**, both PHPStan gates and all Composer gates, with zero failures/skips. All 24 lifecycle checks and the retained potion Dragon-reset test pass. The earlier cancelled/failed candidates remain history.

The continuation adds twelve TS1/TS3/TS5 zero/negative-target and victory/defeat scenarios, plus the naturally combined Insult, Backstab, Poison Attack and Hidden Attack sequence through expiration in both Forest and Dragon. These are test obligations until the separate ending-SHA acceptance in PR #1; the recovered parent result does not accept new tests. Defense-only activation, exact use budgets, dead-A immutability, B arithmetic, stale/replay rejection and settlement are asserted. Application source and formulas are unchanged.

Counts remain **21 PASS / 0 limitation / 3 BLOCKED**. Thieving Skills still requires the combined-effects-across-targets and final-active-round/terminal/rollback boundary. Dark Arts and Mystical Powers retain their independently listed companion, area, progression and combination gaps. No 24/24 claim or general-combat closure.


## 2026-09-27: recovery verified from published history

See [the recovery record](PHASE3-RECOVERY-20260927.md). Exact SHA `72ab600fdc8c959ec3240bdc5abaa72f39bd178e` is ACCEPTED by Modern core 36273713605 and Baseline integrity 36273713736. Both supported targets passed 88 PHPUnit tests / 2,462 assertions, 52 Python/tooling and HTTP tests, 321 PHP lint files, both PHPStan and all Composer gates, with no runtime-matrix failures or skips. The baseline-only job separately skips the database-dependent HTTP class. The Transmutation and authversion regressions remain accepted; Dwarf documentation agrees with JSON. All six recovered commits are retained. New specialty test candidate acceptance is recorded separately; no parent result is substituted for it.


### Accepted specialty continuation and independent decision

Exact candidate `2bfe8fc3c7cee4a8a8ac0c3647571a318d243634` passes Modern core **36285456622** and Baseline integrity **36285456697**. Both supported targets: 88 PHPUnit tests / 2,462 assertions, **55** Python/tooling and HTTP tests, 321 lint files, zero runtime-matrix failures/skips, all Composer and both PHPStan gates. All three new regression matrices pass. **Thieving Skills is PASS; totals are 22 PASS / 0 limitation / 2 BLOCKED, with 24 lifecycle PASS.** Dark Arts retains companion combat/fallback transition gaps; Mystical Powers retains area-effect progression and aura/companion gaps. Full independent reasoning and exact boundaries are in [the recovery record](PHASE3-RECOVERY-20260927.md). Application source, workflows and serialized readers/writers are unchanged. The 24/24 gate remains open; general combat development has not begun. Phase 3 incomplete, merge NO, hosting NO, PR #1 draft. The final documentation commit requires its own terminal exact-head acceptance recorded in PR #1.


## Accepted Dark Arts certification, 2026-09-27

Engineering candidate `be545112cd8dd7471a3d70e66bc884f211f549b6` is accepted.
Modern core **36306254008** and Baseline integrity **36306254020** are terminal
**SUCCESS**, inspected once without redispatch. Actual matrix job logs establish:

| Job | PHP | Database | PHPUnit | Assertions | Python/tooling/HTTP | PHP lint |
|---|---|---|---|---|---|---|
| 108583392551 | 8.4.26 | MariaDB 11.4.13 | 88 | 2,462 | 60 | 321 |
| 108583392420 | 8.5.11 | MySQL 8.4.11 | 88 | 2,462 | 60 | 321 |

Each target has zero failures and zero skips. Both legacy and infrastructure
PHPStan pass. Composer strict validation, locked install and security audit pass
with no vulnerability advisories. All 24 bundled lifecycle checks remain PASS.
The 60 Python tests comprise 51 HTTP and nine tooling tests.

**specialtydarkarts: PASS. Certification: 23 PASS / 0 PASS WITH DOCUMENTED
LIMITATION / 1 BLOCKED. specialtymysticpower is the sole blocked bundled module.**
The retained onboarding, all four levels/costs, Forest/Dragon authority, schemas,
adverse/defeat accounting, duration, New Day, malformed/stale state, unavailable
module/file/handler, encounter identity, stored victory and forged flawless
rejection evidence remains accepted. The five companion methods and retained
injured-carry/business-state cases pass on both targets, closing injury/death,
healthy/injured companion player-defeat carry, target progression/stale target,
final settlement, exact-zero Dragon companion death versus overkill, pending
victory/continuation/cleanup, fallback producer/coexistence, real combined effects,
natural expiration, terminal ordering, replay, rollback and fresh retry.
No supported Dark Arts behavior gap remains identified. See
[DARK-ARTS-COMPANION-20260927.md](DARK-ARTS-COMPANION-20260927.md) for exact tests and
historical ordering. This acceptance supersedes its pending-CI decision and the
earlier Dark Arts blocked checkpoint entries; prior checkpoint history is retained.

This closeout changes documentation only. Serialization inventory and trust-boundary
implementation are unchanged, so SERIALIZED-STATE-AUDIT.md requires no update.
Historical integrity PASS: annotated tag `historical-source-1.1.2` object
`51cab4fbe58a234651a3177a56289b18bc152b4d`, source
`bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`, tree
`4013a0ccc5227e87cd7a22de00b7c322d7aa237c`, 417 files, 11 preservation commits.
Historical repositories are unchanged. Main remains
`999cec6f9c655a840320d982d673bb863c68c2b2`.

Phase 3 **INCOMPLETE**; modern-core merge **NO**; public hosting **NO**.
PR #1 stays OPEN, DRAFT, NOT READY, NOT MERGED. No Mystical Powers development,
general combat, other subsystem, Phase 4, VPS, deployment, release or tag work.
Documentation-head SHA and its one-time workflow inspection are recorded in PR #1;
engineering acceptance stays tied to the candidate above. Stop after publication.
Next engineering task, in a separate execution: close Mystical Powers' remaining
Earth Fist/Lifetap/shield target progression and expiration, and aura/companion
ordering, then independently reassess its bundled certification.

## Mystical Powers candidate milestone, 2026-09-27

24 PASS / 0 limitations / 0 BLOCKED in this candidate; all 24 lifecycle PASS.
Exact-candidate CI acceptance is pending, so last accepted counts remain 23/0/1.
The [new evidence](MYSTICAL-POWERS-20260927.md) supersedes earlier MP blockers
without rewriting their history. Phase 3 INCOMPLETE; merge NO; hosting NO.

## Mystical Powers acceptance reconciliation, 2026-10-15

The candidate milestone above was never accepted at its own head. Candidate
`0944188301c588ff7d0ff447983b63e6b7f58049` (parent `816e709`) ran Modern core
36313854531, which ended **cancelled** on both engineering jobs during the Python
step when `bc94205` superseded it; its Baseline integrity 36313854438 succeeded.
`bc94205` was cancelled the same way (36315549242).

The first accepted descendant is `cf6a349a0e3b8f7260f5dce1f5f0bb04255af567`: Modern
core **36317455788 SUCCESS** on PHP 8.4 / MariaDB 11.4 and PHP 8.5 / MySQL 8.4, and
Baseline integrity **36317455823 SUCCESS**. The six Mystical Powers HTTP tests are
present and byte-identical at `0944188`, `cf6a349`, `4478c06` and `ef97952`, and
`modules/specialtymysticpower.php` is unchanged from the candidate through
`ef97952`. Shared combat code did change between the candidate and `cf6a349`, so
**acceptance is recorded at the descendant `cf6a349`, not at the original
candidate.** Later accepted heads `4478c06` (Modern core 38712609964) and `ef97952`
(38722109813) run the same tests.

**specialtymysticpower: PASS. Accepted counts: 24 PASS / 0 limitations / 0
BLOCKED; all 24 lifecycle PASS.** Totals are not restated here because CI job logs
were not readable; conclusions come from the GitHub Actions run and job API. Phase
3 INCOMPLETE; merge NO; hosting NO.

## Maintenance task 16: the race modules' place hooks, 2026-12-03

`racehuman` answers `stablelocs` and `racedwarf` answers `camplocs` only while the Cities module is active, as both
already answered `validlocation` and `moderate`; without Cities (the supported scope: Cities is not imported) their
villages are not places, and the mount and companion editors no longer offer them under Availability. The hooks each
module registers, its settings, its onboarding and its other location semantics are unchanged, and a mount or
companion already stored with such a place keeps it (shown in the editors as available nowhere). Record:
`MAINT16-20261203.md`; evidence: `test_world_admin_http.py::test_no_editor_offers_a_place_the_game_lacks_and_a_stored_one_shows_as_available_nowhere`.
The certification status of both modules is unchanged (PASS).
