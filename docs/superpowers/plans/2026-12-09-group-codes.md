# Group codes for districts and the organisation — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Districts (name, colour, code) move from `config/gouw.php` into the database, the organisation gets a code, and the team form suggests the known codes and warns about unknown ones.

**Architecture:** The existing `districts` table gains `name`, `color`, `code`, `position`, seeded with the four current districts; every reader of `config('gouw.districts')` reads the `District` model instead. `organisation` gains `code`. A small `App\Support\GroupCodes` builds code → label from organisation, districts and scouting groups, used by the team form (datalist + non-blocking JS warning) and the team list.

**Tech Stack:** Laravel 13, PHP 8.4, Blade, plain JS in `public/js`, PHPUnit feature tests (sqlite in memory).

**Spec:** `docs/superpowers/specs/2026-12-09-group-codes-design.md`

## Global Constraints

- Work on a new branch `feature/group-codes` off `feature/groepsadmin-login-default` (teams live there). Never push to main; open a PR.
- Codes: `^[A-Za-z0-9]{6}$`, stored upper-case. District and organisation codes are **required**.
- Seed codes: klaas `O3100D`, durme `O3200D`, lelie `O3300D`, land-van-aymon `O3400D`; organisation default `O3000P`.
- Seed names/colours/order exactly as the current config: Klaas `#e0761a`, Lelie `#5c6a12`, Durme `#1f7a8c`, Land van Aymon `#b23a48` (positions 0–3 in that order).
- Districts can't be added or removed on the website. `scout_groups.district` keeps storing the district key.
- The team's group field stays free text; the server validation stays format-only. The warning never blocks saving.
- UI copy is Dutch. Warning text: "Deze code hoort niet bij de gouw, een district of een groep op de website. Klopt hij?" List marker for an unknown code: an exclamation mark ("!") with `title` and `aria-label` "Onbekende code".
- Run the whole suite with `php artisan test` before each commit; `vendor/bin/phpstan analyse` must stay clean.

## Review Focus

- **A district renamed on the form** keeps its outline, its "District X" function on /wie-is-wie gets the new title, and the training-lead label on certificates follows. (Tasks 1–3)
- **Lower-case input** (`o3100d`) is stored upper-case and recognised as known in both the JS warning and the list. (Tasks 3–6)
- **A district code equal to the organisation's code or another district's code** is refused with a clear message; saving a district with its own unchanged code is allowed. (Tasks 3–4)
- **The organisation page before anyone saved it** (no row) shows code O3000P, and the team suggestions include it. (Tasks 4–5)
- **A team with an empty or legacy group number** (created before this change) renders in the list without errors and gets the badge. (Task 6)

---

### Task 1: Districts in the database

**Files:**
- Create: `database/migrations/2026_12_09_120000_add_details_to_districts.php`
- Modify: `app/Models/District.php`, `app/Models/ScoutGroup.php:41-69`, `app/Models/Role.php:16,79-80`, `app/Models/Activity.php:285-293`, `app/Http/Controllers/RoleController.php:38`, `app/Http/Controllers/DistrictController.php:24-31`, `resources/views/districten/_akabe-panel.blade.php:28`, `config/gouw.php` (remove `districts`, update comments), `tests/Feature/SiteTest.php:27`, `tests/Feature/WhoIsWhoTest.php:54-59`
- Test: `tests/Feature/DistrictRecordsTest.php`

**Interfaces:**
- Produces: `districts` columns `name` string, `color` string(7), `code` string(10) unique, `position` unsigned int (all non-null after migration). `District` fillable `['key','name','color','code','position']`; `District::ordered(): Collection<int, District>` (by position); `District::forKey(string $key): District` (404 when missing, no longer creates); `$district->name()` returns `$this->name`. `ScoutGroup::districts(): array<string, array{name: string, color: string, code: string}>` keyed by key, ordered, read from the DB in one query.

- [ ] **Step 1: Write the failing tests** in `DistrictRecordsTest` (RefreshDatabase):
  - `test_the_four_districts_are_seeded_with_name_colour_code_and_order`: `District::ordered()->map->only(['key','name','color','code'])->all()` equals the four rows from Global Constraints in order klaas, lelie, durme, land-van-aymon.
  - `test_renaming_a_district_renames_its_function_and_training_lead`: `District::where('key','klaas')->update(['name' => 'Klaasland'])`; GET `/wie-is-wie` sees "District Klaasland"; `Role::where('category', Role::DISTRICT)->where('key','klaas')->value('title')` is "District Klaasland"; `Activity::trainingLeads()['klaas']` is "District Klaasland".
  - `test_an_unknown_district_key_is_404`: as admin, GET `/districten/nergens/bewerken` → 404.
- [ ] **Step 2: Run** `php artisan test --filter=DistrictRecordsTest` — expect FAIL (no `name` column).
- [ ] **Step 3: Migration.** Add the four columns nullable, `updateOrInsert` the four districts by key (existing rows keep `logo_path`), then make `name`, `color`, `code` non-null with `->change()` and add `unique('code')`. `down()` drops the four columns.
- [ ] **Step 4: Replace every `config('gouw.districts')` reader** with the model: `Role::fixedDefinitions` loops `District::ordered()` (title `'District '.$district->name`, position from `position`); `ScoutGroup::districts()` from the DB; `byDistrict()` calls `districts()` once instead of `districtName()` per group; `districtName()` looks up via `districts()`; `RoleController` passes `ScoutGroup::districts()`; `_akabe-panel` uses `$districts[$group->district]['color']` (the controller collection is keyed by district key). Remove `districts` from `config/gouw.php`; fix the doc comments that point at it. `SiteTest` / `WhoIsWhoTest` loop `District::ordered()` instead of the config.
- [ ] **Step 5: Run** `php artisan test` — expect all PASS.
- [ ] **Step 6: Commit** — "Move the districts' name, colour and code into the database"

### Task 2: Outlines match on the district key

**Files:**
- Modify: `resources/geo/district-borders.geojson` (each feature's properties get `"key"`), `app/Support/DistrictBoundaries.php:9-12,52-66`
- Test: `tests/Feature/DistrictBoundariesTest.php`

**Interfaces:**
- Consumes: `District::ordered()` from Task 1 (only to know valid keys).
- Produces: `DistrictBoundaries::all()` keyed by district key, matched on feature property `key`.

- [ ] **Step 1: Change the tests.** `feature(string $key, ...)` writes `'properties' => ['key' => $key]`. Rename `test_it_matches_districts_by_name_and_flips_coordinates` → `test_it_matches_districts_by_key_and_flips_coordinates`, using keys `land-van-aymon` and `nergens`; same expected result. Use keys `lelie`/`durme` in the multipolygon test. Add `test_a_renamed_district_keeps_its_outline`: rename klaas to "Klaasland" in the DB, `Cache::flush()`, assert `DistrictBoundaries::all()` has key `klaas`.
- [ ] **Step 2: Run** `php artisan test --filter=DistrictBoundariesTest` — expect FAIL.
- [ ] **Step 3: Implement.** In the GeoJSON add `"key": "klaas"` / `"durme"` / `"lelie"` / `"land-van-aymon"` before `"District"` in each feature's properties (a text replace on the four `"District": "<name>"` occurrences). `read()` takes `$feature['properties']['key']` and keeps it only if it is in `array_keys(ScoutGroup::districts())`. Update the class comment.
- [ ] **Step 4: Run** `php artisan test` — expect all PASS (including `test_every_district_gets_its_outline_on_the_map`).
- [ ] **Step 5: Commit** — "Match district outlines on the key, so renaming keeps the outline"

### Task 3: The organisation's code

**Files:**
- Create: `database/migrations/2026_12_09_130000_add_code_to_organisation.php`
- Modify: `app/Models/Organisation.php` (fillable + `@property string $code`), `config/gouw.php` (`'code' => 'O3000P'` under `organisation`), `app/Http/Controllers/Admin/OrganisationController.php:28-37`, `resources/views/organisatie/gegevens.blade.php`
- Test: `tests/Feature/OrganisationTest.php`

**Interfaces:**
- Produces: `Organisation::current()->code` (string, upper-case; `O3000P` when there is no row).

- [ ] **Step 1: Write the failing tests:**
  - `test_the_code_defaults_to_the_gouw_code`: no row → `Organisation::current()->code === 'O3000P'`; GET organisation edit page sees `value="O3000P"`.
  - `test_admin_saves_the_code_upper_case`: PUT with valid fields and `code=o3000x` → DB `O3000X`.
  - `test_the_code_is_required_valid_and_not_a_district_code`: empty, `abc`, and `O3100D` each give an error on `code`.
- [ ] **Step 2: Run** `php artisan test --filter=OrganisationTest` — expect FAIL.
- [ ] **Step 3: Implement.** Migration: add `code` string(10) nullable, set existing rows to `O3000P`, `->change()` to non-null. Validation `required`, format regex, `not_in` the district codes (after upper-casing). Field on Gegevens after the name, hint "De code van de gouw in de Groepsadmin, bv. O3000P.".
- [ ] **Step 4: Run** `php artisan test` — expect all PASS.
- [ ] **Step 5: Commit** — "Give the organisation a Groepsadmin code"

### Task 4: Edit a district's name, colour and code

**Files:**
- Modify: `app/Http/Controllers/DistrictController.php:63-89`, `resources/views/districten/district-form.blade.php`
- Test: `tests/Feature/DistrictMapTest.php`

**Interfaces:**
- Consumes: `District` fillable from Task 1; `Organisation::current()->code` from Task 3.
- Produces: PUT `/districten/{key}` accepts `name`, `color`, `code` (+ existing logo fields).

- [ ] **Step 1: Write the failing tests** in `DistrictMapTest`:
  - `test_admin_edits_a_districts_name_colour_and_code`: PUT `name=Klaasland, color=#123456, code=o3199d` → redirect with status "District Klaasland is bijgewerkt."; DB has `Klaasland`, `#123456`, `O3199D`; GET `/districten` sees "District Klaasland" and `#123456`.
  - `test_a_district_code_must_be_valid_and_unique`: PUT with `code=O3200D` (durme's) → error on `code`; `code=O3000P` (organisation) → error on `code`; `code=abc` → error on `code`; empty `name` / `color=red` → errors on `name` / `color`. PUT klaas with its own `O3100D` → no error.
- [ ] **Step 2: Run** `php artisan test --filter=DistrictMapTest` — expect FAIL.
- [ ] **Step 3: Implement.** Validation: `name` required string max:100; `color` required `regex:/^#[0-9a-fA-F]{6}$/`; `code` required `regex:/^[A-Za-z0-9]{6}$/`, unique in `districts.code` ignoring this district (compare upper-cased: upper-case the input before validating via `$request->merge`), and not equal to `Organisation::current()->code`. Dutch messages in the style of `UserController::messages()` ("Een code bestaat uit 6 letters en cijfers, bv. O3100D.", "Deze code is al in gebruik."). Form: a new card "Gegevens" above "Logo" with name (text), colour (`<input type="color">`), code (`class="input-code"`, maxlength 6, hint "De code van het district in de Groepsadmin, bv. O3100D.").
- [ ] **Step 4: Run** `php artisan test` — expect all PASS.
- [ ] **Step 5: Commit** — "Let admins edit a district's name, colour and Groepsadmin code"

### Task 5: Known codes on the team form

**Files:**
- Create: `app/Support/GroupCodes.php`, `public/js/group-code-check.js`
- Modify: `app/Http/Controllers/Admin/UserController.php` (`create`, `edit` pass `'groupCodes' => GroupCodes::all()`), `resources/views/organisatie/gebruikers/form.blade.php:76-84,111-112`
- Test: `tests/Feature/GroupCodesTest.php`, `tests/Feature/AdminUsersTest.php`

**Interfaces:**
- Produces: `GroupCodes::all(): array<string, string>` code → label, ordered organisation, districts (by position), scouting groups (by number); labels "Gouw Waas" (organisation name), "District Klaas", group name. `GroupCodes::label(?string $code): ?string` (case-insensitive; null for unknown/empty).

- [ ] **Step 1: Write the failing tests:**
  - `GroupCodesTest::test_it_lists_the_organisation_districts_and_groups`: first three keys `O3000P`, `O3100D`, `O3300D` (Klaas then Lelie by position); `all()['O3101G'] === 'Kristus Koning'`; count is 1 + 4 + `ScoutGroup::count()`.
  - `GroupCodesTest::test_label_is_case_insensitive_and_null_when_unknown`: `label('o3100d') === 'District Klaas'`; `label('X1234Y')` and `label(null)` are null.
  - `AdminUsersTest::test_the_team_form_suggests_known_codes`: GET create page sees `<datalist id="group-codes">`, `<option value="O3100D">District Klaas</option>` (unescaped), and `js/group-code-check.js`.
- [ ] **Step 2: Run** `php artisan test --filter="GroupCodesTest|AdminUsersTest"` — expect FAIL.
- [ ] **Step 3: Implement `GroupCodes`** (static, no caching), then the form: `list="group-codes"` on the input, a `<datalist>` from `$groupCodes`, the label "Groepsadmin-groep" stays "Groepsnummer", the hint gains "Kies uit de lijst of typ een code.", and a hidden `<p class="flash flash-warning small" id="group_number-warning" data-group-code-warning hidden>` with the warning text from Global Constraints. `group-code-check.js`: reads the option values from the datalist, on `input` shows the warning when the trimmed, upper-cased value has 6 characters and isn't among them; hides it otherwise; runs once on load. Same IIFE style and header comment as `account-form.js`; included with the `?v=filemtime` pattern.
- [ ] **Step 4: Run** `php artisan test` — expect all PASS. Then open the form in the browser (`/run` skill or `php artisan serve`) and check: typing `o3100d` shows no warning, `O3999X` shows it, saving with it works.
- [ ] **Step 5: Commit** — "Suggest known group codes on the team form and warn about unknown ones"

### Task 6: Team list shows the group's name or a warning

**Files:**
- Modify: `app/Http/Controllers/Admin/UserController.php:29-40` (pass `'groupCodes' => GroupCodes::all()`), `resources/views/organisatie/gebruikers/index.blade.php:30-32`
- Test: `tests/Feature/AdminUsersTest.php`

**Interfaces:**
- Consumes: `GroupCodes::all()` from Task 5 (look up with `strtoupper`, so one query set per page, not per row).

- [ ] **Step 1: Write the failing tests:**
  - `test_a_team_for_a_known_group_shows_its_name`: team with `group_number=O3100D` and function GRL → index sees "Team voor District Klaas (O3100D): GRL" and not `aria-label="Onbekende code"`.
  - `test_a_team_for_an_unknown_code_is_flagged`: team with `group_number=O9999X` → sees "Team voor O9999X" and the marker `aria-label="Onbekende code"`. A team with `group_number=null` renders (200) and is flagged too.
- [ ] **Step 2: Run** `php artisan test --filter=AdminUsersTest` — expect FAIL.
- [ ] **Step 3: Implement.** Chip text "Team voor {label} ({code})" when known, "Team voor {code}" otherwise, then `<span class="code-warning" title="Onbekende code" aria-label="Onbekende code">!</span>` when unknown: a small round orange marker (`var(--orange)` background, white bold "!"), added to `public/css/app.css` next to the badges.
- [ ] **Step 4: Run** `php artisan test` and `vendor/bin/phpstan analyse` — expect all PASS / no errors.
- [ ] **Step 5: Commit** — "Show the group's name in the team list and mark unknown codes"

### Finish

- [ ] Commit the spec and this plan with Task 1 (or first commit on the branch).
- [ ] Push `feature/group-codes` and open a PR against the base branch named in Global Constraints (main if that branch was merged by then).
