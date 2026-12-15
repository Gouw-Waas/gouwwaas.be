# Wie-is-wie bijwerken vanuit de Groepsadmin â€” Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An admin logged in through the Groepsadmin clicks "Bijwerken vanuit Groepsadmin" on /wie-is-wie, the site fetches the gouw and district staff with a fresh token, proposes additions/removals per team-linked entry, and applies what the admin ticks.

**Architecture:** A new `StaffDirectory` (Groepsadmin HTTP: stateless filter + one `/lid/{id}` per member, in parallel) feeds a pure `RoleSyncProposal` builder. `RoleSyncController` starts a Keycloak round trip with a session flag; the existing scouts callback hands the token to it, the proposal (names and ids only â€” never the token) is stored in the session, and the admin reviews and applies it.

**Tech Stack:** Laravel 13, Socialite Keycloak, `Http` client + `Http::pool`, Blade, PHPUnit, Larastan, Pint.

**Spec:** `docs/superpowers/specs/2026-12-13-groepsadmin-sync-design.md`

**Deviation from the spec (decided while planning, to be confirmed with the user):** the spec renders the review page straight from the callback and carries additions through the form. A refresh of `/login/scouts/callback` would then hit Socialite's spent state and `refuse()` would log the admin out. Instead the callback stores the *proposal* in the session (names, role ids, member ids â€” never the token) and redirects to a review URL; Apply takes only items that are in that stored proposal. The token anti-goal is unchanged.

## Global Constraints

- The Groepsadmin access token is never stored: not in DB, session, cache or queue. Only in local variables of the callback request.
- No Groepsadmin member id stored on `role_members`. Match people by `AccountFunction::matchKey(first.' '.last)`.
- A failed or partial fetch changes nothing; the admin sees `Groepsadmin kon niet gelezen worden, probeer opnieuw.` on /wie-is-wie.
- Button and routes: admin (`can('admin')`) **and** `MemberSession::isMember()`; anyone else gets 403 and never sees the button.
- Filter body `kolommen` exactly: `be.vvksm.groepsadmin.model.column.VoornaamColumn`, `â€¦AchternaamColumn`, `â€¦EmailColumn`, `â€¦VVKSMFunktiesColumn`, `â€¦VVKSMTakkenColumn`, `â€¦VVKSMLeeftijdsTakkenColumn`; `sortering: []`; `criteria.functies: []`.
- Never read functions from the list's `waarden`; only `id` is used from the list.
- Groups fetched: `Organisation::current()->code` plus every `District` code.
- 10 s timeout per call (as `GroepsadminMemberDirectory`); profile calls in batches of 10.
- Dutch UI texts. `composer check` (Pint, Larastan, tests) must pass.

## Review Focus

1. **Refreshing or bookmarking the review / callback URL** â€” must not log the admin out or re-run anything; a missing proposal sends them back to /wie-is-wie with a message. (Task 4 test.)
2. **A different person comes back from Keycloak** than the one in the member session (shared computer, other Keycloak session) â€” refuse the sync, keep the current login. (Task 4 test.)
3. **A tampered Apply form** â€” ids not in the stored proposal, or a member of another role, are ignored, never deleted. (Task 5 test.)
4. **Paging that never ends** â€” a page with zero `leden` stops the loop even if `totaal` isn't reached, and that counts as an incomplete (failed) fetch. (Task 2 test.)
5. **A person with two entries' functions, or an existing duplicate name on an entry** â€” appears on both entries; the duplicate is a "stays", never a removal + addition. (Task 3 test.)

---

### Task 1: Share the active-function rule and the team match

**Files:**
- Create: `app/Auth/MemberFunctions.php`
- Modify: `app/Auth/GroepsadminMemberDirectory.php` (move `activeFunctions` + `instant` out), `app/Auth/MemberAccess.php` (use `holdsTeamFunction`)
- Test: `tests/Feature/MemberAccessTest.php` (existing tests must keep passing), new `tests/Feature/MemberFunctionsTest.php`

**Interfaces:**
- Produces:
  - `MemberFunctions::active(mixed $functies): list<MemberFunction>` â€” static; takes a `functies` array as in `Lid`/`FunctieInstantie`, applies today's rule unchanged (begin passed, einde absent or future, non-empty `omschrijving`, string `groep`; unreadable = skipped).
  - `MemberFunctions::holdsTeamFunction(array $functions, User $team): bool` â€” static; `$functions` is `list<MemberFunction>`; true when one function's group equals `strtoupper($team->group_number)` and its `matchKey` equals one of `$team->functionLinks`' `matchKey`. Expects `functionLinks` loaded.

- [ ] **Step 1:** Write `tests/Feature/MemberFunctionsTest.php`: `test_active_keeps_only_current_named_functions` (inputs: one active, one ended yesterday, one starting tomorrow, one with blank `omschrijving`, one with unparsable `begin` â†’ only the active one) and `test_holds_team_function_matches_group_and_name_loosely` (team `o3100d`/`  districtscommissaris ` matches `new MemberFunction('O3100D', 'Districtscommissaris')`; same name in `O3200D` doesn't). Use `RefreshDatabase` + `User::factory()` for the team.
- [ ] **Step 2:** Run `php artisan test --filter=MemberFunctionsTest` â†’ FAIL (class missing).
- [ ] **Step 3:** Create `MemberFunctions`, move the logic, make `GroepsadminMemberDirectory` and `MemberAccess::accountsFor` use it (`accountsFor` keeps its query by group numbers, then `->filter(fn ($team) => MemberFunctions::holdsTeamFunction($functions, $team))`).
- [ ] **Step 4:** Run `php artisan test --filter="MemberFunctionsTest|MemberAccessTest|ScoutsLoginTest|TeamAccessTest"` â†’ PASS.
- [ ] **Step 5:** Commit `Share the active-function rule and the team match`.

### Task 2: Fetch the gouw and district staff from the Groepsadmin

**Files:**
- Create: `app/Auth/StaffDirectory.php` (interface), `app/Auth/StaffMember.php`, `app/Auth/GroepsadminStaffDirectory.php`
- Modify: `app/Providers/AppServiceProvider.php` (bind with `config('gouw.member_api.base_url')`)
- Test: `tests/Feature/StaffDirectoryTest.php`, fixture `tests/Fakes/groepsadmin-lid.json` (a `Lid` with `vgagegevens` and `functies`, using `__YESTERDAY__` like `groepsadmin-profiel.json`)

**Interfaces:**
- Consumes: `MemberFunctions::active()`, `MemberDirectoryUnavailable`.
- Produces:
  - `final readonly class StaffMember { __construct(public string $firstName, public string $lastName, /** @var list<MemberFunction> */ public array $functions) }`
  - `interface StaffDirectory { /** @param list<string> $groups @return list<StaffMember> @throws MemberDirectoryUnavailable */ public function staff(string $accessToken, array $groups): array; }`

- [ ] **Step 1:** Write tests with `Http::fake` (sequence for the list, per-URL responses for `/lid/*`):
  - `test_it_posts_the_stateless_filter_with_the_groups_and_columns`: asserts one `POST {base}/ledenlijst/filter/stateless?offset=0` with bearer token and JSON `groepen == ['O3000P','O3100D']`, `criteria.groepen` same, `criteria.functies == []`, `sortering == []`, `kolommen ==` the six values from Global Constraints.
  - `test_it_pages_until_totaal_and_fetches_every_profile`: page 1 `{leden:[{id:'a'},{id:'b'}], aantal:2, offset:0, totaal:3}`, page 2 `{leden:[{id:'c'}], aantal:1, offset:2, totaal:3}` â†’ second call has `offset=2`; three `GET /lid/{id}`; returns 3 `StaffMember`s with names from `vgagegevens` and only active functions.
  - `test_an_empty_page_before_totaal_fails`: page 1 `{leden:[], totaal:5}` â†’ `MemberDirectoryUnavailable`.
  - `test_one_failing_profile_fails_everything`: one `/lid/b` answers 403 â†’ throws.
  - `test_list_errors_and_unreadable_bodies_fail`: list 500, list `ConnectionException` (`Http::failedConnection()`), list body not JSON â†’ each throws.
  - `test_a_profile_without_names_fails` (missing `vgagegevens.voornaam`) â†’ throws.
- [ ] **Step 2:** Run `php artisan test --filter=StaffDirectoryTest` â†’ FAIL.
- [ ] **Step 3:** Implement `GroepsadminStaffDirectory::staff()`: loop `offset` (start 0, `+= count(leden)`) until collected â‰¥ `totaal`; then ids in chunks of 10 via `Http::pool`, each `timeout(10)->withToken()->acceptJson()->get('/lid/'.rawurlencode($id))`; any non-success / exception / non-array â†’ throw `MemberDirectoryUnavailable`. Map `vgagegevens.voornaam|achternaam` (trimmed, non-empty) and `MemberFunctions::active($lid['functies'] ?? [])`. Bind in `AppServiceProvider` next to `MemberDirectory`.
- [ ] **Step 4:** Run the test â†’ PASS.
- [ ] **Step 5:** Commit `Fetch the gouw and district staff from the Groepsadmin`.

### Task 3: Build the proposal

**Files:**
- Create: `app/Support/RoleSyncProposal.php`
- Test: `tests/Feature/RoleSyncProposalTest.php`

**Interfaces:**
- Consumes: `StaffMember`, `MemberFunctions::holdsTeamFunction()`, `AccountFunction::matchKey()`.
- Produces: `RoleSyncProposal::build(Collection $roles, array $staff, array $fetchedGroups): array` â€” `$roles` all listed `Role`s with `members` and `user.functionLinks` loaded, in page order (`isListed()` only); returns the session-safe shape:
  ```php
  /** @return array{entries: list<array{role_id: int, title: string, team: string,
   *   add: list<array{first_name: string, last_name: string}>,
   *   remove: list<array{id: int, name: string}>, unchanged: int}>,
   *   skipped: list<array{title: string, reason: string}>} */
  ```
  Skip reasons, exact: `gekoppeld aan een gebruiker`, `niet gekoppeld`, `groep niet opgehaald` (team `group_number` empty or not in `$fetchedGroups`, compared upper-case). Entries with no changes stay in `entries` with empty `add`/`remove` (the view collapses them).

- [ ] **Step 1:** Tests (DB-backed, roles + members + team users created directly):
  - `test_adds_and_removes_by_function_and_name`: team `O3100D` / `Districtscommissaris`; entry has "An Janssens" and "Piet Peeters"; staff: "Jan Peeters" (DC in O3100D), "piet  peeters" (DC in O3100D), "Mia Maes" (DC in O3200D) â†’ add Jan, remove An (with her id), `unchanged` 1.
  - `test_person_with_two_entries_functions_is_on_both`.
  - `test_duplicate_existing_name_is_unchanged_not_replaced`: entry has two "Jan Peeters" rows, staff has Jan â†’ no add, no remove.
  - `test_skips_with_reason`: entry linked to a `KIND_USER` â†’ `gekoppeld aan een gebruiker`; unlinked â†’ `niet gekoppeld`; team with group `O3999G` (not fetched) and team with null group â†’ `groep niet opgehaald`; none of them in `entries`.
- [ ] **Step 2:** Run `php artisan test --filter=RoleSyncProposalTest` â†’ FAIL.
- [ ] **Step 3:** Implement `RoleSyncProposal::build`.
- [ ] **Step 4:** Run â†’ PASS.
- [ ] **Step 5:** Commit `Propose wie-is-wie changes from the Groepsadmin staff`.

### Task 4: Button, Keycloak round trip and review page

**Files:**
- Create: `app/Http/Controllers/RoleSyncController.php`, `resources/views/wie-is-wie/sync.blade.php`
- Modify: `routes/web.php` (inside the `auth` group), `app/Http/Controllers/Auth/ScoutsLoginController.php` (branch at the top of `callback`), `resources/views/wie-is-wie/index.blade.php` (button beside "Adjunct toevoegen")
- Test: `tests/Feature/RoleSyncTest.php`

**Interfaces:**
- Consumes: `StaffDirectory::staff()`, `RoleSyncProposal::build()`, `MemberSession`.
- Produces:
  - Routes: `GET /wie-is-wie/groepsadmin` â†’ `start` (name `wie-is-wie.sync`), `GET /wie-is-wie/groepsadmin/voorstel` â†’ `review` (`wie-is-wie.sync.review`), `POST /wie-is-wie/groepsadmin` â†’ `apply` (`wie-is-wie.sync.apply`, Task 5).
  - `RoleSyncController::allowed(Request): bool` â€” admin gate + `MemberSession::isMember`; each action aborts 403 otherwise.
  - Session keys: `wie_is_wie_sync` (flag, value = the member name from `MemberSession::name`), `wie_is_wie_sync_proposal` (the Task 3 array).
  - `RoleSyncController::callback(Request, SocialiteUser $member, StaffDirectory): RedirectResponse` â€” called by `ScoutsLoginController::callback` when the flag is pulled.

Callback branch in `ScoutsLoginController::callback`: `$sync = $request->session()->pull('wie_is_wie_sync')` first. When set: on `error` query or `InvalidStateException` / other Socialite failure â†’ redirect to `wie-is-wie` with status `Bijwerken vanuit de Groepsadmin is niet gelukt. Probeer het opnieuw.` **without** `refuse()` (no logout); otherwise delegate to `RoleSyncController::callback`. That method: if not `allowed()` â†’ 403; if `$member->getName() !== $sync` â†’ redirect `wie-is-wie` with `Je kwam terug als een ander Groepsadmin-account; er is niets bijgewerkt.`; fetch (groups per Global Constraints), on `MemberDirectoryUnavailable` â†’ redirect `wie-is-wie` with `Groepsadmin kon niet gelezen worden, probeer opnieuw.`; else store proposal, redirect to review.

Review page (`sync.blade.php`, sketch in the spec Â§5): one form, per entry with changes a heading `title` + `(team: name)`, checkboxes `add[]` value `"{role_id}:{index}"` and `remove[]` value member id, **all checked**; unchanged entries as one line `geen wijzigingen`; "Overgeslagen" list; buttons Toepassen / Annuleren (link to /wie-is-wie). Nothing to change â†’ `Alles is al up-to-date.` and only a Terug link. No proposal in session â†’ redirect `wie-is-wie` with `Er is geen voorstel meer; klik opnieuw op Bijwerken vanuit Groepsadmin.`

- [ ] **Step 1:** Tests (fake `StaffDirectory` bound like `ScoutsLoginTest::fakeKeycloak`; Socialite mocked; member session via `withSession(['member' => [...]])` as in `GuestMemberTest`):
  - `test_button_only_for_admin_members`: admin team + member session sees `Bijwerken vanuit Groepsadmin`; fallback admin (`KIND_LOCAL`, no member session) and non-admin team member don't; `GET /wie-is-wie/groepsadmin` â†’ 403 for both.
  - `test_start_sets_the_flag_and_goes_to_keycloak`: asserts redirect from mocked `Socialite::driver('keycloak')->redirect()` and `session('wie_is_wie_sync') === 'Sam Scout'`.
  - `test_callback_stores_the_proposal_and_shows_it`: follows to review, sees `+ Jan Peeters` and `âˆ’ An Janssens`, both checkboxes `checked`; asserts no session value contains `access-token`, and the user is still logged in as the same account.
  - `test_fetch_failure_changes_nothing_and_keeps_the_login`: directory throws â†’ redirect /wie-is-wie with the message; still authenticated; members unchanged.
  - `test_other_person_coming_back_is_refused`: Socialite returns "Other Person" â†’ message, still authenticated as before, no proposal stored.
  - `test_cancelled_or_spent_callback_keeps_the_login`: flag set, `InvalidStateException` â†’ /wie-is-wie with message, still authenticated.
  - `test_review_without_proposal_redirects`: GET review with no proposal â†’ message.
  - `test_existing_scouts_login_is_untouched`: no flag â†’ `ScoutsLoginTest` behaviour (run the existing suite in Step 4).
- [ ] **Step 2:** Run `php artisan test --filter=RoleSyncTest` â†’ FAIL.
- [ ] **Step 3:** Implement routes, controller (`start`, `callback`, `review`), callback branch, view, button.
- [ ] **Step 4:** Run `php artisan test --filter="RoleSyncTest|ScoutsLoginTest|WhoIsWhoTest"` â†’ PASS.
- [ ] **Step 5:** Commit `Bijwerken vanuit Groepsadmin: fetch and review`.

### Task 5: Apply the ticked changes

**Files:**
- Modify: `app/Http/Controllers/RoleSyncController.php` (`apply`)
- Test: `tests/Feature/RoleSyncTest.php`

**Interfaces:**
- Consumes: session `wie_is_wie_sync_proposal`, `RoleMember` (delete through the model so photos go).
- Produces: `POST /wie-is-wie/groepsadmin` with `add[]` (`"{role_id}:{index}"`) and `remove[]` (member ids).

`apply`: 403 unless `allowed()`; `pull` the proposal (missing â†’ same message as review); keep only `add` keys and `remove` ids that occur in it; in one `DB::transaction`: for each remove, delete the `RoleMember` only if its `role_id` is still the proposal entry's role; for each add, `create` with `position` = current max + 1 for that role (appending in proposal order), totem/title/photo null; skip a role that no longer exists or is no longer linked to a team. Redirect `wie-is-wie` with `{X} personen toegevoegd, {Y} verwijderd.` (count what actually happened).

- [ ] **Step 1:** Tests:
  - `test_apply_adds_at_the_end_and_removes_with_photo`: existing members keep photo/totem/title/position; new member's position is last; removed member's photo is gone from the fake disk; message `1 personen toegevoegd, 1 verwijderd.`
  - `test_unticked_items_are_left_alone`: submit only the add â†’ the removal candidate stays.
  - `test_ids_outside_the_proposal_are_ignored`: `remove[]` with a member of another role and `add[]` with `999:0` â†’ nothing extra deleted or created.
  - `test_apply_twice_does_nothing_the_second_time`: second POST â†’ "geen voorstel" message, no duplicates.
  - `test_apply_forbidden_without_member_session`.
- [ ] **Step 2:** Run `php artisan test --filter=RoleSyncTest` â†’ FAIL on the new tests.
- [ ] **Step 3:** Implement `apply`.
- [ ] **Step 4:** Run â†’ PASS.
- [ ] **Step 5:** Commit `Bijwerken vanuit Groepsadmin: apply the ticked changes`.

### Task 6: Docs and full check

**Files:**
- Modify: `README.md` (wie-is-wie / access section), `docs/superpowers/specs/2026-12-13-groepsadmin-sync-design.md` (record the session-stored proposal deviation)

- [ ] **Step 1:** README paragraph: who sees the button, what it fetches (organisation + district codes, one profile per member), which entries it touches and skips, that the token is never stored and a failure changes nothing.
- [ ] **Step 2:** Run `composer check` â†’ Pint, Larastan and all tests pass.
- [ ] **Step 3:** Commit `Document Bijwerken vanuit Groepsadmin`.
- [ ] **Step 4:** Manual: with a real admin Groepsadmin account on a dev/staging environment, click the button once; confirm the district staff come back and the `kolommen` are accepted. Report the outcome to the user; if district members are missing, stop and report (spec "Open").
