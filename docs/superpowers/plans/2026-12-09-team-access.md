# Team Access to Wie-is-wie and Districts Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let a linked account (team or password account) edit its own wie-is-wie entry, and let a district's team (or the account linked to the district entry) edit that district and its groups, instead of admins only.

**Architecture:** A nullable `roles.user_id` links an entry to an account. `User` gains one helper that lists the district keys an account looks after (derived from its group number, plus explicit links to district entries). Three auto-discovered policies (`RolePolicy`, `DistrictPolicy`, `ScoutGroupPolicy`) use it; the edit routes move out of the `can:admin` block and the controllers call `Gate::authorize`, like `ActivityController`. Groepsadmin codes of districts and the organisation become read-only.

**Tech Stack:** Laravel 13, Blade, PHPUnit feature tests (`php artisan test`), Pint.

**Spec:** `docs/superpowers/specs/2026-12-09-team-access-design.md`

## Global Constraints

- Linkable account kinds: `User::KIND_TEAM` and `User::KIND_USER`; never `KIND_LOCAL` (admins already have full access).
- Only admins may: set an entry's linked account, create or delete adjuncten, move a group to a district outside the account's own districts.
- District and organisation codes are not changeable on the website by anyone (submitting `code` is refused with `prohibited`).
- Group numbers stay editable by whoever may edit the group, but may never equal a district code or the organisation code.
- All user-facing text is Dutch, in the tone of existing messages.
- Run `php vendor/bin/pint` on changed PHP files before each commit; `php artisan test` must pass.

## Review Focus

- A team whose `group_number` is lower case or has stray case differences (`o3100d`) must still be recognised as district Klaas's team → test in Task 1.
- An account linked to an entry that is later converted to kind `local` or deleted must not keep access through the link → tests in Task 1 (deleted: `nullOnDelete`) and Task 1 (`local` not counted).
- A district team posting `district=durme` on create or update of a group in Klaas must be refused, and an admin must still be able to move groups → tests in Task 4.
- A non-admin posting `user_id` on an entry update (trying to link itself elsewhere or unlink) must be refused → test in Task 3.
- The "Groep toevoegen" button at the top of /districten must show for a district team but not for a team without any district → test in Task 4.

---

### Task 1: Link column and district helper

**Files:**
- Create: `database/migrations/2026_12_09_150000_add_user_id_to_roles.php`
- Modify: `app/Models/Role.php` (fillable stays as is; add relation)
- Modify: `app/Models/User.php`
- Test: `tests/Feature/TeamAccessTest.php` (new; later tasks add to it)

**Interfaces:**
- Produces:
  - `roles.user_id` nullable FK to `users`, `nullOnDelete`.
  - `Role::LINKABLE_KINDS = [User::KIND_TEAM, User::KIND_USER]`
  - `Role::user(): BelongsTo<User, Role>`
  - `User::districtKeys(): list<string>` — keys of districts this account looks after: districts whose `code` equals the account's `group_number` (upper case compare) when kind is `team`, plus `key` of every `Role` with category `district` and `user_id` = this account when kind is in `Role::LINKABLE_KINDS`. Unique, no admin shortcut (admins are handled by `managesDistrict`).
  - `User::managesDistrict(string $key): bool` — `is_admin` or `$key` in `districtKeys()`.
  - `User::isLinkedTo(Role $role): bool` — `$role->user_id === $this->id` and kind in `Role::LINKABLE_KINDS`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/TeamAccessTest.php` (`RefreshDatabase`; call `$this->get('/wie-is-wie')` first to create the fixed roles, as `WhoIsWhoTest::role()` does):
  - `test_a_team_with_a_district_code_looks_after_that_district`: team with `group_number` `O3100D` → `districtKeys() === ['klaas']`, `managesDistrict('klaas')` true, `managesDistrict('durme')` false.
  - `test_the_group_number_is_compared_case_insensitively`: stored `o3100d` (forceFill) → `['klaas']`.
  - `test_a_password_account_linked_to_a_district_entry_looks_after_it`: `passwordUser()`, district role `durme` with `user_id` set → `['durme']`; `isLinkedTo($role)` true.
  - `test_a_local_account_gets_nothing_from_a_link`: `local()` linked to role `durme` with `is_admin` forced false → `districtKeys() === []`, `isLinkedTo` false.
  - `test_deleting_an_account_unlinks_its_entries`: delete linked user → role's `user_id` is null.
  - `test_a_gouw_team_looks_after_no_district`: team `O3000P` → `[]`.

- [ ] **Step 2: Run** `php artisan test --filter=TeamAccessTest` — Expected: FAIL (column / methods missing).

- [ ] **Step 3: Implement** the migration (`foreignId('user_id')->nullable()->after('position')->constrained()->nullOnDelete()`; `down` drops FK and column), `Role::user()`, `Role::LINKABLE_KINDS`, and the three `User` methods. `user_id` is not fillable: it's set with `forceFill` by admins only (Task 3).

- [ ] **Step 4: Run** `php artisan test --filter=TeamAccessTest` — Expected: PASS.

- [ ] **Step 5: Commit** `git commit -m "Link wie-is-wie entries to accounts and derive district access"`

---

### Task 2: Groepsadmin codes read-only, group numbers not a code

**Files:**
- Modify: `app/Http/Controllers/DistrictController.php:72-108` (drop `code` from validation and fill; `'code' => ['prohibited']`)
- Modify: `resources/views/districten/district-form.blade.php` (code input → plain text "Groepsnummer: O3100D", with a hint that it's fixed)
- Modify: `app/Http/Controllers/Admin/OrganisationController.php:28-55` (same for `code`)
- Modify: `resources/views/organisatie/gegevens.blade.php` (remove `code` from the editable fields; show it as text)
- Modify: `app/Http/Controllers/ScoutGroupController.php` validation of `number`
- Test: `tests/Feature/DistrictMapTest.php`, `tests/Feature/OrganisationTest.php`

**Interfaces:** none new.

- [ ] **Step 1: Update tests**
  - `DistrictMapTest::test_admin_edits_a_districts_name_colour_and_code` → rename to `test_admin_edits_a_districts_name_and_colour`; post without `code`; assert code still `O3100D`; edit page `assertSee('O3100D')` and `assertDontSee('name="code"', false)`.
  - Replace `test_a_district_code_must_be_valid_and_unique` with `test_a_district_code_cannot_be_changed`: admin posts `klaas(['code' => 'O3199D'])` → `assertSessionHasErrors('code')`, code unchanged; name/colour validation assertions kept (post without code).
  - `klaas()` helper drops `code`.
  - `OrganisationTest`: replace `test_admin_saves_the_code_upper_case` and `test_the_code_is_required_valid_and_not_a_district_code` with `test_the_code_cannot_be_changed` (posting `code` → error, value stays `O3000P`) and `test_saving_without_a_row_keeps_the_default_code` (no row, post details without code → row saved with `O3000P`). Remove `code` from the `details()` helper. Keep `test_the_code_defaults_to_the_gouw_code`, adjusting the label assertion to the read-only display.
  - `DistrictMapTest::test_validation`: add `number` `O3100D` and `o3000p` each → `assertSessionHasErrors('number')`.

- [ ] **Step 2: Run** `php artisan test --filter="DistrictMapTest|OrganisationTest"` — Expected: the changed tests FAIL.

- [ ] **Step 3: Implement.** District/organisation: `'code' => ['prohibited']`, nothing fills `code`. Group `number`: add `Rule::notIn([...District::pluck('code'), Organisation::current()->code])` with message `'number.not_in' => 'Dit groepsnummer is van een district of de organisatie.'`.

- [ ] **Step 4: Run** `php artisan test` — Expected: PASS (also `GroupCodesTest`, `AdminUsersTest`).

- [ ] **Step 5: Commit** `git commit -m "Make district and organisation codes read-only"`

---

### Task 3: Linked accounts edit their wie-is-wie entry

**Files:**
- Create: `app/Policies/RolePolicy.php`
- Modify: `routes/web.php:166-170` (move `wie-is-wie.edit` and `wie-is-wie.update` into the plain `auth` group at line 118; `create`, `store`, `destroy` stay under `can:admin`)
- Modify: `app/Http/Controllers/RoleController.php` (`Gate::authorize` in `edit`/`update`; link field)
- Modify: `resources/views/wie-is-wie/form.blade.php` (account select, admins only)
- Modify: `resources/views/wie-is-wie/_role.blade.php:9` (`@can('update', $role)`)
- Test: `tests/Feature/TeamAccessTest.php`

**Interfaces:**
- Consumes: `User::isLinkedTo`, `User::districtKeys`, `Role::LINKABLE_KINDS` (Task 1).
- Produces: `RolePolicy::update(User, Role): bool` (admin, or `isLinkedTo`, or category `district` and `key` in `districtKeys()`), `RolePolicy::link(User): bool` (admin).
- Form field: `user_id` (select; value `""` = geen). Options: users with kind in `Role::LINKABLE_KINDS`, ordered by name, label `"{name} (team)"` / `"{name} (gebruiker)"`.

- [ ] **Step 1: Write the failing tests** (reuse a `roleUpdate(array $overrides)` helper returning a valid payload: description, empty members):
  - `test_a_linked_team_edits_its_adjunct_including_the_title`: link team to Technieken via `forceFill`; `GET edit` 200; `PUT` with `title` "Technieken & pionieren" → redirect, title saved.
  - `test_a_linked_password_account_edits_its_entry`: same with `passwordUser()` on a bureau role (no title).
  - `test_an_unlinked_team_is_refused`: other team → `GET edit` 403, `PUT` 403.
  - `test_a_district_team_edits_its_district_entry_but_not_another`: team `O3100D` → klaas role 200, durme role 403.
  - `test_only_admins_link_accounts`: linked team `PUT` with `user_id` = its own id or `''` → `assertSessionHasErrors('user_id')`, link unchanged; admin `PUT` with `user_id` = team id → linked; with `''` → `user_id` null; with a `local()` account id → error.
  - `test_teams_cannot_create_or_delete_adjuncten`: linked team → `GET /wie-is-wie/adjuncten/nieuw` 403, `DELETE` its adjunct 403.
  - `test_the_edit_button_shows_only_for_entries_the_account_may_edit`: linked team on Technieken; `/wie-is-wie` shows `aria-label="Technieken bewerken"`, not `aria-label="Integriteit bewerken"`, and not "Adjunct toevoegen". (Give both roles a member so they render in their section.)
  - `test_the_account_field_is_only_for_admins`: admin edit page `assertSee('name="user_id"', false)`; linked team's edit page `assertDontSee`.

- [ ] **Step 2: Run** `php artisan test --filter=TeamAccessTest` — Expected: new tests FAIL.

- [ ] **Step 3: Implement.** Policy auto-discovered. In `RoleController::validated`, add `'user_id' => Gate::allows('link', Role::class) ? ['nullable', Rule::exists('users', 'id')->whereIn('kind', Role::LINKABLE_KINDS)] : ['prohibited']`; in `update`/`store`, for admins `forceFill(['user_id' => $validated['user_id'] ?? null])`. The select's hint on district entries: "Het team van dit district kan altijd bewerken. Een gekoppeld account kan ook het district en zijn groepen bewerken."

- [ ] **Step 4: Run** `php artisan test` — Expected: PASS (existing `WhoIsWhoTest` admin tests unchanged; their payloads have no `user_id`, which keeps a null link).

- [ ] **Step 5: Commit** `git commit -m "Let a linked account edit its wie-is-wie entry"`

---

### Task 4: District teams edit their district and its groups

**Files:**
- Create: `app/Policies/DistrictPolicy.php`, `app/Policies/ScoutGroupPolicy.php`
- Modify: `routes/web.php:146-152` (move the district and group routes into the plain `auth` group)
- Modify: `app/Http/Controllers/DistrictController.php` (`edit`, `update`: `Gate::authorize('update', $district)`)
- Modify: `app/Http/Controllers/ScoutGroupController.php` (authorize every action; restrict `district`)
- Modify: `resources/views/districten/form.blade.php:60-67` (only the allowed districts as options)
- Modify: `resources/views/districten/index.blade.php:19`, `_district-panel.blade.php:42`, `_group-panel.blade.php:56`
- Test: `tests/Feature/TeamAccessTest.php`, `tests/Feature/DistrictMapTest.php` (`test_only_admins_manage_groups` → expectation for a team without a district stays 403)

**Interfaces:**
- Consumes: `User::managesDistrict`, `User::districtKeys` (Task 1).
- Produces:
  - `DistrictPolicy::update(User, District): bool` = `managesDistrict($district->key)`.
  - `ScoutGroupPolicy::create(User, ?string $district = null): bool` = admin, or `districtKeys()` non-empty when `$district` is null, or `managesDistrict($district)`.
  - `ScoutGroupPolicy::update(User, ScoutGroup)` and `delete` = `managesDistrict($group->district)`.
  - `ScoutGroupController::allowedDistricts(Request): list<string>` (private) = all district keys for admins, else `districtKeys()`; used for both the `district` rule (`Rule::in(...)`) and the form options. On update by a non-admin the rule is `Rule::in([$group->district])` — a district team can't move a group, even between two districts it looks after.
  - Views: `@can('update', $districtModel)` needs a `District`; pass the models from `DistrictController::index` (e.g. add `'model' => $district` to each district array) rather than querying in the view.

- [ ] **Step 1: Write the failing tests:**
  - `test_a_district_team_edits_its_district_but_not_another`: team `O3100D` → `PUT /districten/klaas` name/colour → saved; `PUT /districten/durme` → 403; `GET /districten/durme/bewerken` 403.
  - `test_a_district_team_adds_edits_and_deletes_groups_in_its_district`: create with `district=klaas` → created; update its own group (number change allowed) → saved; delete → gone.
  - `test_a_district_team_cannot_touch_other_districts_groups`: create with `district=durme` → `assertSessionHasErrors('district')`; `PUT`/`DELETE` a durme group → 403; `PUT` own group with `district=durme` → `assertSessionHasErrors('district')`, district unchanged.
  - `test_an_admin_still_moves_groups_between_districts`.
  - `test_an_account_linked_to_a_district_entry_manages_that_district`: `passwordUser()` linked to the `lelie` role → can `PUT /districten/lelie` and create a group in lelie.
  - `test_district_buttons_follow_access`: team `O3100D` on `/districten` sees "Groep toevoegen", the `route('districten.edit', 'klaas')` link, and not the `route('districten.edit', 'durme')` link; a gouw team (`O3000P`) sees no "Groep toevoegen".
  - `test_the_group_form_offers_only_the_teams_district`: team `O3100D` `GET /districten/groepen/nieuw` → `assertSee('<option value="klaas"', false)`, `assertDontSee('<option value="durme"', false)`.

- [ ] **Step 2: Run** `php artisan test --filter=TeamAccessTest` — Expected: new tests FAIL.

- [ ] **Step 3: Implement** policies, route move, controller checks (`store` authorizes `create` with the submitted district after validation, or validates with `allowedDistricts` — the `Rule::in` already refuses other districts; `create` page authorizes `create` without a district), form options, view checks.

- [ ] **Step 4: Run** `php artisan test` and `php vendor/bin/phpstan analyse` — Expected: PASS, no new phpstan errors.

- [ ] **Step 5: Commit** `git commit -m "Let a district's team manage its district and groups"`
