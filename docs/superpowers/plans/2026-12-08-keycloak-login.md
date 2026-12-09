# Login through the Scouts en Gidsen Vlaanderen Keycloak: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Members log in with their scouts account and land in the team account whose linked functions they hold; only fallback admins (local accounts) still use a password.

**Architecture:** Users get a `kind` (`local` / `team`) and team accounts get function links (`account_functions`). A Keycloak login (Socialite) fetches the member's functions from the member API through one interface (`MemberDirectory`), one translator (`MemberAccess`) turns them into matching team accounts, and the person's details live only in the session (`MemberSession`). A middleware re-runs the login when the check gets old. A `UserPolicy` keeps admin accounts out of reach of Keycloak sessions.

**Tech Stack:** Laravel 13, PHP 8.4, PHPUnit 12 (`php artisan test`), `socialiteproviders/keycloak` (pulls in `laravel/socialite`), Blade.

**Spec:** `docs/superpowers/specs/2026-12-08-keycloak-login-design.md`

## Global Constraints

- All user-facing copy in Dutch, matching the site's tone.
- No personal data of members in the database: their Keycloak id, name, matching accounts and check time live in the session only.
- Group numbers and function codes are only read in `App\Auth\MemberAccess`, `App\Auth\GroepsadminMemberDirectory` and the user screen; nowhere else.
- `is_admin` is never mass-assignable; it is set with `forceFill` only.
- Re-check age: config `gouw.member_access_max_age` = `480` minutes (8 hours), env `MEMBER_ACCESS_MAX_AGE`.
- Keycloak logins never use "remember me".
- Run `vendor/bin/pint`, `vendor/bin/phpstan analyse` and `php artisan test` before each commit; all green.
- Branch `feature/keycloak-login` in worktree `C:\Users\robin\PhpstormProjects\gouwwaas.be-keycloak`; never push to main, finish with a PR.

## Review Focus

1. A function with an end date in the past must not match (someone who stepped down keeps a historical function in the API).
2. A Keycloak user who cancels at Keycloak, or comes back with a stale/invalid state, must land on `/login` with a message, not a 500.
3. Posting an account id to the account switch that isn't in the session's list must be refused (403), also for admin accounts.
4. Function links typed with lowercase group numbers, extra spaces or duplicates must be normalised (uppercase group, trimmed, unique), not create a second link or fail on the unique index.
5. Asking a password reset for a team account's email must send nothing (and still show the generic message), since team emails are shared mailboxes.

Each is pinned by a test in the task that owns the code (marked "Review Focus").

## Setup (before Task 1)

The worktree has no `vendor/` and no env secrets.

- [ ] Run `composer install` in the worktree.
- [ ] Copy `C:\Users\robin\PhpstormProjects\gouwwaas.be\.env.local.secrets` into the worktree (it is git-ignored).
- [ ] Run `php artisan test`. Expected: all tests pass on a clean `main`.

---

### Task 1: Account kinds and function links

**Files:**
- Create: `database/migrations/2026_12_08_130000_add_kind_and_account_functions.php`
- Create: `app/Models/AccountFunction.php`
- Modify: `app/Models/User.php`, `database/factories/UserFactory.php`, `database/seeders/LocalAdminSeeder.php`
- Test: `tests/Feature/AccountKindsTest.php`, `tests/Feature/LocalAdminSeederTest.php`

**Interfaces:**
- Produces: `User::KIND_LOCAL = 'local'`, `User::KIND_TEAM = 'team'`; `User::isLocal(): bool`; `User::functionLinks(): HasMany<AccountFunction, $this>`; `AccountFunction` with `user_id`, `group_number`, `function_code`; factory states `UserFactory::local()` (kind local + `is_admin` true) and default kind `team`.

- [ ] **Step 1: Write the failing tests**

`AccountKindsTest`:
- `test_migration_makes_admins_local_and_other_accounts_teams`: insert two users with `DB::table` before running the migration is awkward, so test through the migration class directly: create users with `kind` overwritten, then call the migration's `convertExistingUsers()` (public static, see Step 3) and assert the admin is `local`, the other is `team`, and the team user's `Hash::check('password', $user->password)` is now `false`.
- `test_function_links_are_unique_per_account`: creating the same `(user_id, group_number, function_code)` twice throws `QueryException`.
- `test_deleting_an_account_deletes_its_links`.

`LocalAdminSeederTest`: add `assertSame(User::KIND_LOCAL, $admin->kind)`.

- [ ] **Step 2: Run them to see them fail**

Run: `php artisan test --filter "AccountKindsTest|LocalAdminSeederTest"`
Expected: FAIL (no `kind` column).

- [ ] **Step 3: Implement**

Migration `up()`: `users.kind` string(10) default `'team'`; table `account_functions` (`id`, `user_id` foreign cascadeOnDelete, `group_number` string(10), `function_code` string(100), timestamps, unique on the three columns); then `self::convertExistingUsers()`, which sets `kind = 'local'` where `is_admin`, and for every other user `forceFill(['password' => Str::random(64), 'remember_token' => Str::random(60)])` and `endSessions()`. `down()` drops both.

`User`: constants, `kind` not fillable, `isLocal()`, `functionLinks()`. `LocalAdminSeeder` force-fills `kind => User::KIND_LOCAL`.

- [ ] **Step 4: Run the tests**

Run: `php artisan test`
Expected: all PASS (other suites still use default `team` users through `actingAs`).

- [ ] **Step 5: Commit** `Add account kinds and function links`

---

### Task 2: Passwords only for local accounts

**Files:**
- Modify: `app/Http/Controllers/Auth/LoginController.php`, `app/Http/Controllers/Auth/PasswordResetController.php`, `app/Http/Controllers/ProfileController.php`
- Test: `tests/Feature/PasswordLoginTest.php` (new), `tests/Feature/ProfileTest.php`

**Interfaces:**
- Consumes: `User::KIND_LOCAL`, `UserFactory::local()` (Task 1).

- [ ] **Step 1: Write the failing tests**

- `test_local_account_logs_in_with_password`
- `test_team_account_cannot_log_in_with_password`: team user with a known password hash → POST `/login` fails with the existing "niet correct" message, `assertGuest()`.
- `test_password_reset_is_not_sent_to_team_accounts` (**Review Focus 5**): `Notification::fake()`, POST `/wachtwoord-vergeten` with a team email → `Notification::assertNothingSent()`, session has the generic `status`.
- `test_password_reset_cannot_be_completed_for_team_accounts`: create a broker token for a team user, POST `/wachtwoord-herstellen` → error, password unchanged.
- `ProfileTest`: existing password tests use `User::factory()->local()`; add `test_team_accounts_cannot_change_a_password` → PUT `/profiel/wachtwoord` is 403.

- [ ] **Step 2: Run them to see them fail**

Run: `php artisan test --filter "PasswordLoginTest|ProfileTest"`

- [ ] **Step 3: Implement**

Add `'kind' => User::KIND_LOCAL` to the credentials passed to `Auth::attempt`, `Password::sendResetLink` and `Password::reset` (the Eloquent provider turns non-password keys into `where` clauses). `ProfileController::updatePassword` aborts 403 unless `$request->user()->isLocal()`.

- [ ] **Step 4: Run** `php artisan test`. Expected: all PASS.

- [ ] **Step 5: Commit** `Only local accounts use a password`

---

### Task 3: Member directory and translator

**Files:**
- Create: `app/Auth/MemberFunction.php`, `app/Auth/MemberDirectory.php`, `app/Auth/MemberDirectoryUnavailable.php`, `app/Auth/GroepsadminMemberDirectory.php`, `app/Auth/MemberAccess.php`
- Modify: `app/Providers/AppServiceProvider.php` (bind the interface), `config/gouw.php`, `.env.local`, `.env.prod.example`
- Test: `tests/Feature/MemberAccessTest.php`, `tests/Fakes/groepsadmin-profiel.json`

**Interfaces:**
- Produces:
  - `final readonly class MemberFunction { __construct(public string $group, public string $function) }`
  - `interface MemberDirectory { /** @return list<MemberFunction> */ public function functionsFor(string $accessToken): array; }`, throws `MemberDirectoryUnavailable` (extends `RuntimeException`) on connection errors or non-2xx.
  - `GroepsadminMemberDirectory(string $baseUrl)`, bound from `config('gouw.member_api.base_url')`.
  - `MemberAccess::accountsFor(array $functions): Collection<int, User>`: team accounts with a link matching any `(group, function)`, ordered by name, no duplicates.

**Before Step 1:** check the member API's documentation for the logged-in member's own profile. The plan assumes `GET {base_url}/lid/profiel` with `Authorization: Bearer <access token>`, returning `functies: [{groep, functie, begin, einde?}]`, base URL `https://groepsadmin.scoutsengidsenvlaanderen.be/groepsadmin/rest-ga`. If it differs, adjust the fixture and parsing; nothing outside this task changes. If it needs a service credential instead of the user's token, stop and report: that changes the spec.

- [ ] **Step 1: Write the failing tests** (fixture holds three functions: an active one in O3000P, an active one in a district, one in O3000P with `einde` yesterday)

- `test_it_returns_only_active_functions` (**Review Focus 1**): `Http::fake([... => Http::response(fixture)])`; `functionsFor('token')` equals two `MemberFunction`s; `Http::assertSent` with the bearer token.
- `test_it_throws_when_the_api_fails`: `Http::response('', 503)` → `MemberDirectoryUnavailable`; and `Http::failedConnection()` → same.
- `test_it_matches_team_accounts_by_group_and_function`: a link on account A matches; same function code in another group on account B doesn't; a `local` account with the same link (forced in the DB) is never returned.
- `test_an_account_matched_by_two_functions_is_returned_once`.

- [ ] **Step 2: Run** `php artisan test --filter MemberAccessTest`. Expected: FAIL.

- [ ] **Step 3: Implement** the classes above. `config/gouw.php` gets `'member_api' => ['base_url' => env('MEMBER_API_URL', 'https://groepsadmin.scoutsengidsenvlaanderen.be/groepsadmin/rest-ga')]` and `'member_access_max_age' => (int) env('MEMBER_ACCESS_MAX_AGE', 480)`. Use `Http::timeout(10)`.

- [ ] **Step 4: Run** `php artisan test`. Expected: all PASS.

- [ ] **Step 5: Commit** `Read members' functions and match them to team accounts`

---

### Task 4: Logging in with the scouts account

**Files:**
- Create: `app/Auth/MemberSession.php`, `app/Http/Controllers/Auth/ScoutsLoginController.php`, `app/Http/Controllers/Auth/AccountChoiceController.php`, `resources/views/auth/account-kiezen.blade.php`
- Modify: `composer.json` (`composer require socialiteproviders/keycloak`), `config/services.php`, `app/Providers/AppServiceProvider.php`, `routes/web.php`, `resources/views/auth/login.blade.php`, `.env.local`, `.env.prod.example`
- Test: `tests/Feature/ScoutsLoginTest.php`

**Interfaces:**
- Consumes: `MemberDirectory`, `MemberAccess`, `MemberDirectoryUnavailable` (Task 3).
- Produces:
  - `MemberSession` (all static, take `Illuminate\Contracts\Session\Session`): `start(Session, string $name, array $accountIds): void` (stores name, ids and `now()->timestamp` under key `member`), `isMember(Session): bool`, `name(Session): ?string`, `accountIds(Session): list<int>`, `isStale(Session): bool` (older than `gouw.member_access_max_age` minutes), `rememberCurrentAccount(Session, int $id): void` / `pullPreferredAccount(Session): ?int` (used by Task 5).
  - Routes: `GET /login/scouts` → `login.scouts`, `GET /login/scouts/callback` → `login.scouts.callback` (both outside `guest`, throttled `10,1`); `GET /account-kiezen` → `account.choose`, `POST /account-kiezen` → `account.switch` (both `auth`).

`config/services.php` gets the `keycloak` block SocialiteProviders documents (`client_id`, `client_secret`, `redirect` = `/login/scouts/callback`, `base_url`, `realms`) from env `KEYCLOAK_CLIENT_ID`, `KEYCLOAK_CLIENT_SECRET`, `KEYCLOAK_BASE_URL`, `KEYCLOAK_REALM`. Register the provider with `Event::listen(SocialiteWasCalled::class, [KeycloakExtendSocialite::class, 'handle'])`. Fill in `.env.local` / `.env.prod.example` with placeholders; secrets go in `.env.*.secrets`.

- [ ] **Step 1: Write the failing tests**

Mock Socialite: `Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider)`, where `$provider->user()` returns a `Laravel\Socialite\Two\User` with `token`, `name`; bind a fake `MemberDirectory` returning given functions.

- `test_login_page_offers_the_scouts_login`: `/login` shows "Inloggen met je scoutsaccount" linking to `/login/scouts`.
- `test_member_with_one_matching_account_is_logged_in_as_it`: `assertAuthenticatedAs($team)`, `session('member.name')` is the token's name, redirected to `intended` (home by default), no remember cookie, and `User::count()` unchanged (no row for the person).
- `test_member_with_several_accounts_chooses_one`: callback redirects to `/account-kiezen`, which lists both names; POST picks one → authenticated as it.
- `test_member_can_switch_between_their_accounts`: logged in as A, POST `account=B` → authenticated as B, session id regenerated.
- `test_switching_to_an_account_outside_the_list_is_refused` (**Review Focus 3**): POST with an admin team account's id not in the list → 403, still A.
- `test_member_without_matching_functions_is_refused`: redirected to `/login` with error "Je hebt geen functie in de gouw of een district die toegang geeft tot deze website.", `assertGuest()`.
- `test_member_api_failure_refuses_login`: fake throws `MemberDirectoryUnavailable` → `/login` with "We konden je functies niet ophalen bij Scouts en Gidsen Vlaanderen. Probeer het later opnieuw."
- `test_cancelled_or_invalid_keycloak_login_returns_to_login` (**Review Focus 2**): `$provider->user()` throws `InvalidStateException`, and separately the callback is hit with `?error=access_denied` → `/login` with "Inloggen met je scoutsaccount is niet gelukt. Probeer het opnieuw.", no 500.
- `test_password_users_are_not_offered_the_account_choice`: a local admin GET `/account-kiezen` → redirect home.

- [ ] **Step 2: Run** `php artisan test --filter ScoutsLoginTest`. Expected: FAIL.

- [ ] **Step 3: Implement**

`ScoutsLoginController::redirect()` returns `Socialite::driver('keycloak')->redirect()`. `callback(Request, MemberDirectory, MemberAccess)`: on `error` query or Socialite exception → the cancelled message; fetch functions with the token; resolve accounts; none → refused; otherwise `$request->session()->regenerate()`, `MemberSession::start(...)`, then: if `MemberSession::pullPreferredAccount()` is in the list, or the list has one, `Auth::login($account)` (no remember) and `redirect()->intended(route('home'))`; else redirect to `account.choose`. The access token is used once and not stored.

`AccountChoiceController::show` lists `User::whereIn('id', MemberSession::accountIds())->orderBy('name')`; `store` validates `account` is in that list (403 otherwise), `Auth::login`, regenerates the session id, redirects home. Both redirect home when `! MemberSession::isMember()`.

Logout already invalidates the session, which drops `member`.

- [ ] **Step 4: Run** `php artisan test`. Expected: all PASS.

- [ ] **Step 5: Commit** `Log in with the scouts account`

---

### Task 5: Re-checking access

**Files:**
- Create: `app/Http/Middleware/RefreshMemberAccess.php`
- Modify: `bootstrap/app.php` (append to the `web` group)
- Test: `tests/Feature/RefreshMemberAccessTest.php`

**Interfaces:**
- Consumes: `MemberSession::isMember`, `isStale`, `rememberCurrentAccount` (Task 4), route `login.scouts`.

- [ ] **Step 1: Write the failing tests** (use `$this->travel(481)->minutes()`)

- `test_a_stale_member_session_is_sent_back_through_keycloak_on_a_page_visit`: GET `/profiel` → `assertGuest()`, redirect to `/login/scouts`, `session('url.intended')` is `/profiel`.
- `test_after_the_recheck_the_member_returns_to_the_same_account`: member on accounts A and B, logged in as B; stale; GET then the callback (functions still match both) → authenticated as B without the choice page.
- `test_a_recheck_that_no_longer_matches_the_account_offers_the_others`: was on B, now only matches A and C → choice page; matches nothing → refused message.
- `test_form_submissions_are_not_interrupted`: stale session, PUT a valid activity update → saved, still authenticated.
- `test_fresh_sessions_and_password_logins_are_left_alone`: a local admin after 481 minutes keeps access.

- [ ] **Step 2: Run** `php artisan test --filter RefreshMemberAccessTest`. Expected: FAIL.

- [ ] **Step 3: Implement** `handle()`: only for `GET`/`HEAD`, an authenticated user and `MemberSession::isMember()` and `isStale()`. Then `rememberCurrentAccount(auth id)`, `Auth::logout()`, `session()->regenerate()`, `redirect()->guest(route('login.scouts'))` (sets `url.intended`). Don't invalidate the session, so the preferred account survives.

- [ ] **Step 4: Run** `php artisan test`. Expected: all PASS.

- [ ] **Step 5: Commit** `Re-check members' functions after 8 hours`

---

### Task 6: User screen with function links and protected admin accounts

**Files:**
- Create: `app/Policies/UserPolicy.php`
- Modify: `app/Http/Controllers/Admin/UserController.php`, `routes/web.php` (drop `gebruikers.wachtwoord-reset`), `resources/views/organisatie/gebruikers/index.blade.php`, `resources/views/organisatie/gebruikers/form.blade.php`
- Test: `tests/Feature/AdminUsersTest.php` (rewrite)

**Interfaces:**
- Consumes: `User::isLocal()`, `functionLinks()` (Task 1).
- Produces: `UserPolicy` methods `viewAny(User)`, `create(User)`, `update(User $actor, User $account)`, `delete(User $actor, User $account)`, `markAdmin(User $actor)`.

Rules (from the spec, exact):
- `viewAny`, `create`: `$actor->is_admin`.
- `update`, `delete`: `$account` is a team account, and `$actor->is_admin`, and (`! $account->is_admin` or `$actor->isLocal()`). `delete` also refuses the actor's own account.
- `markAdmin`: `$actor->isLocal() && $actor->is_admin`.
- Local accounts: never editable or deletable here.

Form fields: `name`, `email` (required, unique, as now), `functions` (textarea, one link per line as `GROUPNUMBER functiecode`), `is_admin` checkbox shown and read only when `can('markAdmin')`. Creating sets `kind = team` and a random password; no invitation mail anymore. Saving replaces the account's links with the parsed set.

- [ ] **Step 1: Write the failing tests** (replace the invitation and reset tests)

- `test_non_admins_cannot_manage_users` (keep, minus the reset route).
- `test_admin_creates_a_team_account_with_function_links`: lines `"O3000P abc123\nO3101D def456"` → two links, `kind` team, no notification sent.
- `test_function_links_are_normalised` (**Review Focus 4**): `"o3000p  abc123\nO3000P abc123\n\n"` → one link, group `O3000P`.
- `test_invalid_function_lines_are_rejected`: `"O3000P"` and `"not a group abc"` → validation error on `functions`, message "Elke regel is een groepsnummer en een functiecode, bv. O3000P abc123."
- `test_team_admin_cannot_mark_accounts_as_admin`: team admin posts `is_admin=1` → stays false, checkbox not shown.
- `test_team_admin_cannot_change_or_delete_admin_accounts`: team admin → 403 on edit, update (including links) and delete of an admin team account, and of a local account.
- `test_fallback_admin_marks_and_edits_admin_team_accounts`: local admin sets `is_admin`, changes links, deletes → all work.
- `test_nobody_edits_local_accounts_here`: local admin → 403 on edit of another local account.
- `test_index_lists_links_and_admin_marks_and_hides_actions_it_may_not_use`.

- [ ] **Step 2: Run** `php artisan test --filter AdminUsersTest`. Expected: FAIL.

- [ ] **Step 3: Implement** the policy (auto-discovered), `$this->authorize(...)` in each controller action, the parsing in a private `functionLinks(string $text): list<array{group_number: string, function_code: string}>` on the controller (regex per non-empty line: `^([A-Za-z0-9]{6})\s+(\S+)$`, uppercase the group, unique), links replaced in a transaction. Remove `forcePasswordReset` from the controller and the button from the index. Keep the "can't delete yourself" message.

- [ ] **Step 4: Run** `php artisan test`. Expected: all PASS.

- [ ] **Step 5: Commit** `Manage team accounts and their function links`

---

### Task 7: Header, profile, privacy and login copy

**Files:**
- Modify: `resources/views/layouts/app.blade.php`, `resources/views/layouts/_sidenav.blade.php`, `resources/views/profiel.blade.php`, `resources/views/privacy.blade.php`, `resources/views/auth/login.blade.php`
- Test: `tests/Feature/ProfileTest.php`, `tests/Feature/NavigationTest.php`, `tests/Feature/PrivacyAndErrorPagesTest.php`

**Interfaces:**
- Consumes: `MemberSession::isMember`, `name`, `accountIds` (Task 4).

- [ ] **Step 1: Write the failing tests**

- Header for a member session: shows the person's name and the account name ("Jan · District Klaas"); with two accounts, a link "Ander account" to `/account-kiezen`; none with one account. Password users: as today.
- Profile for a member session: shows name, account name and account email; no password form. Local admin: password form as today.
- Login page: the scouts button comes first; the password form sits under a heading "Beheerder zonder scoutsaccount", and "Ingelogd blijven" stays only there.
- Privacy page mentions "scoutsaccount" and that nothing about you is stored beyond your session.

- [ ] **Step 2: Run** `php artisan test --filter "ProfileTest|NavigationTest|PrivacyAndErrorPagesTest"`. Expected: FAIL.

- [ ] **Step 3: Implement** the view changes (read `MemberSession` through the `session()` helper in Blade).

- [ ] **Step 4: Run** `vendor/bin/pint`, `vendor/bin/phpstan analyse`, `php artisan test`. Expected: all clean and PASS.

- [ ] **Step 5: Commit** `Show the member and their team in the header and profile`

---

### Finish

- [ ] Push `feature/keycloak-login` and open a PR to `main` (main requires a PR). In the PR description, list what must be done on production after deploy: Keycloak and member API env values, redirect URI `https://<site>/login/scouts/callback` registered on the client, and linking functions to the district accounts.
