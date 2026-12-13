# Groepsadmin Guest Login Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Groepsadmin member whose functions match no team account stays on the site as a guest ("Jan (Gast)", Uitloggen) instead of being refused, and the public registration form is prefilled with the member's name and e-mail.

**Architecture:** The guest is a `MemberSession` with an empty account list and no `Auth::login()`: to Laravel an ordinary visitor, so every `auth` route and `@auth` block stays closed. Only the views that greet, the logout route and the account choice learn about the guest state.

**Tech Stack:** Laravel, Blade, Socialite (Keycloak), PHPUnit feature tests (`php artisan test`).

**Spec:** `docs/superpowers/specs/2026-12-10-groepsadmin-guest-design.md`

## Global Constraints

- Nothing about a member is stored in the database: session only.
- A guest must never pass `auth` middleware or see an `@auth` block.
- Greeting copy: `{first name} (Gast)`; with no usable name: `Gast`.
- Logout ends only this site's session (no Keycloak end-session call).
- Prefill only on the public form (`activiteiten/show.blade.php`, also used by the minimal page), never on `inschrijving-toevoegen.blade.php`.
- No silent SSO check.

## Review Focus

- A guest who came to `/login` via an `auth` page (url.intended set) must land on home, not loop back to `/login` → test in Task 1.
- A team member still logged in (stale check via `/account-kiezen` while authenticated) whose functions no longer match must be logged out of the team account and become a guest → test in Task 1.
- Keycloak returning no e-mail (null) must not break login or the form; prefill stays empty → test in Task 3.
- A guest posting `/account-kiezen` with some account id must not be logged in → test in Task 2.
- A guest who logs in again and now matches a team must become that team (no leftover guest state) → test in Task 1.

---

### Task 1: Guest member session from the Keycloak callback

**Files:**
- Modify: `app/Auth/MemberSession.php`
- Modify: `app/Http/Controllers/Auth/ScoutsLoginController.php:57-61`
- Test: `tests/Feature/ScoutsLoginTest.php`

**Interfaces:**
- Produces:
  - `MemberSession::start(Session $session, string $name, array $accountIds, ?string $email = null): void` — stores `email` next to `name`.
  - `MemberSession::email(Session $session): ?string`
  - `MemberSession::isGuest(Session $session): bool` — `isMember()` and `accountIds()` empty.

- [ ] **Step 1: Write the failing tests**

Extend `fakeKeycloak()` with `?string $email = 'sam@example.com'`, mapped into the Socialite user (`map(['name' => $name, 'email' => $email])`).

Replace `test_member_without_matching_functions_is_refused` with:

```php
public function test_member_without_matching_functions_becomes_a_guest(): void
{
    $this->teamAccount('Account A');
    $this->fakeKeycloak([new MemberFunction('X9999Z', 'LID')], 'Sam Scout', 'sam@example.com');

    $this->get('/login/scouts/callback')->assertRedirect(route('home'));

    $this->assertGuest();
    $this->assertTrue(MemberSession::isGuest(session()->driver()));
    $this->assertSame('Sam Scout', MemberSession::name(session()->driver()));
    $this->assertSame('sam@example.com', MemberSession::email(session()->driver()));
}
```

Add:
- `test_a_guest_is_sent_home_even_when_an_admin_page_was_intended`: `get('/activiteiten/nieuw')` (sets url.intended), then fake no match, callback `assertRedirect(route('home'))`.
- `test_a_logged_in_team_member_who_lost_their_function_becomes_a_guest`: log in as team A via callback, delete A's `functionLinks`, callback again → `assertRedirect(route('home'))`, `assertGuest()`, `isGuest()` true.
- `test_a_guest_who_now_matches_a_team_is_logged_in_as_it`: become guest, then `teamAccount('Account A')` matching the faked function, callback again → `assertAuthenticatedAs($a)`, `isGuest()` false.

Rewrite `test_a_refused_relogin_leaves_no_member_state_and_logs_out` to refuse through `new MemberDirectoryUnavailable('down')` instead of removing the links (a no-match is no longer a refusal); keep its assertions except the redirect, which stays `/login`.

Keep `test_a_refused_login_by_a_logged_in_password_admin_keeps_the_message_on_the_home_page` unchanged, and add `test_a_logged_in_password_admin_without_matching_functions_keeps_their_account`: `actingAs($admin)`, fake no match, callback → `assertRedirect(route('home'))`, `assertSessionHas('status')`, `assertAuthenticatedAs($admin)`, `isMember()` false.

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php artisan test --filter=ScoutsLoginTest`
Expected: the new and rewritten tests FAIL (redirect to `/login`, `MemberSession::email` undefined).

- [ ] **Step 3: Implement**

`MemberSession`: add the `email` parameter and key, `email()`, `isGuest()`.

`ScoutsLoginController::callback`, when `$accounts->isEmpty()`:
- If `Auth::check()` and not `MemberSession::isMember()` (a password user): `refuse()` with the existing message, unchanged.
- Otherwise: `Auth::logout()` if authenticated, `$session->regenerate()`, `MemberSession::start($session, (string) $member->getName(), [], $member->getEmail())`, `$session->forget('url.intended')`, redirect to `route('home')` with status `Je bent ingelogd als gast: je functies geven geen toegang tot het beheer van deze website.`

Also pass `$member->getEmail()` to the existing `MemberSession::start()` for team members.

- [ ] **Step 4: Run the tests to verify they pass**

Run: `php artisan test --filter="ScoutsLoginTest|RefreshMemberAccessTest|MemberAccessTest"`
Expected: all PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Auth/MemberSession.php app/Http/Controllers/Auth/ScoutsLoginController.php tests/Feature/ScoutsLoginTest.php
git commit -m "A Groepsadmin member without a team becomes a guest instead of being refused"
```

### Task 2: Guest greeting, logout and access boundaries

**Files:**
- Create: `resources/views/layouts/_guest-label.blade.php`
- Modify: `resources/views/layouts/app.blade.php:42-61`
- Modify: `resources/views/layouts/_sidenav.blade.php:23-44`
- Modify: `routes/web.php:126` (logout out of the `auth` group)
- Modify: `app/Http/Controllers/Auth/AccountChoiceController.php` (show and store)
- Test: `tests/Feature/GuestMemberTest.php` (new)

**Interfaces:**
- Consumes: `MemberSession::isGuest()`, `MemberSession::name()` from Task 1.

- [ ] **Step 1: Write the failing tests**

In `GuestMemberTest`, a helper `beGuest(string $name = 'Sam Scout')` that calls `MemberSession::start(session()->driver(), $name, [], 'sam@example.com')` after a first request (or with `withSession(['member' => [...]])` using the same shape as `start()` with a fresh `checked_at`).

- `test_a_guest_is_greeted_with_the_gast_suffix`: `get('/')` → `assertSee('Sam (Gast)')`, `assertSee('Uitloggen')`, `assertDontSee('>Inloggen<', false)`.
- `test_a_guest_without_a_name_is_greeted_as_gast`: name `''` → `assertSee('Gast')`, `assertDontSee('(Gast)')`.
- `test_a_guest_can_log_out`: `post('/logout')` → `assertRedirect(route('home'))`; afterwards `session('member')` is null and `get('/')` shows `Inloggen`.
- `test_a_guest_cannot_reach_certificates_or_admin_pages`: each of these `assertRedirect('/login')`, and `assertGuest()` at the end:
  `get('/activiteiten/extern-attest')`, `post('/activiteiten/extern-attest')`,
  `get("/activiteiten/{$activity->slug}/inschrijvingen/{$registration->id}/attest.pdf")`,
  `post("/activiteiten/{$activity->slug}/attesten")`, `get('/activiteiten/nieuw')`, `get(route('organisatie.edit'))`.
  (Activity from `Activity::factory()`, registration via `$activity->registrations()->create(['name' => 'Zoë', 'email' => 'zoe@example.com', 'answers' => []])`; use the route key the existing tests use.)
- `test_a_guest_does_not_see_the_extern_attest_button`: `get('/activiteiten')` → `assertDontSee('Extern attest')`.
- `test_a_guest_is_sent_home_from_the_account_choice`: `get('/account-kiezen')` → `assertRedirect(route('home'))`; `post('/account-kiezen', ['account' => $team->id])` → `assertRedirect(route('home'))`, `assertGuest()`.

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php artisan test --filter=GuestMemberTest`
Expected: greeting, logout and account-choice tests FAIL; the certificate/admin test already PASSES (it pins today's behaviour).

- [ ] **Step 3: Implement**

- `_guest-label.blade.php`: single line like `_account-label`: first name (`Str::before(trim(name), ' ')`) + ` (Gast)`, or `Gast` when empty.
- `app.blade.php` and `_sidenav.blade.php`: between `@auth` and `@else`, an `@elseif (\App\Auth\MemberSession::isGuest(session()->driver()))` branch showing the label (no profile link: `/profiel` is `auth`) and the existing logout form. Use `@if (auth()->check()) … @elseif … @else … @endif` instead of `@auth`/`@endauth` for these two blocks.
- `routes/web.php`: move `Route::post('/logout', …)->name('logout')` out of the `auth` group, keep it POST.
- `AccountChoiceController::show` and `store`: after the `isMember` check, `if (MemberSession::isGuest($session)) return redirect()->route('home');`

- [ ] **Step 4: Run the tests to verify they pass**

Run: `php artisan test --filter="GuestMemberTest|NavigationTest|PasswordLoginTest|ScoutsLoginTest"`
Expected: all PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/views/layouts routes/web.php app/Http/Controllers/Auth/AccountChoiceController.php tests/Feature/GuestMemberTest.php
git commit -m "Greet a Groepsadmin guest as 'Jan (Gast)' with a logout; keep them out of beheer"
```

### Task 3: Prefill the public registration form; privacy text

**Files:**
- Modify: `resources/views/activiteiten/show.blade.php:86,94`
- Modify: `resources/views/privacy.blade.php:98-104`
- Test: `tests/Feature/RegistrationTest.php`, `tests/Feature/ManualRegistrationTest.php`, `tests/Feature/PrivacyAndErrorPagesTest.php`

**Interfaces:**
- Consumes: `MemberSession::name()`, `MemberSession::email()` from Task 1.

- [ ] **Step 1: Write the failing tests**

In `RegistrationTest`:
- `test_the_form_is_prefilled_for_a_groepsadmin_member`: member session (guest) with `Sam Scout` / `sam@example.com` → `get` the activity page → `assertSee('value="Sam Scout"', false)` and `assertSee('value="sam@example.com"', false)`. Same for the minimal page URL.
- `test_the_form_is_prefilled_for_a_team_member`: member session with one account id and `actingAs($team)` → same assertions.
- `test_the_form_is_empty_for_a_visitor`: no session → `assertDontSee('value="Sam Scout"', false)`.
- `test_a_member_without_an_email_gets_only_the_name`: email null → name prefilled, e-mail input has `value=""`.
- `test_old_input_wins_over_the_prefill`: `withSession(['_old_input' => ['name' => 'Iemand Anders']])` plus member session → `assertSee('value="Iemand Anders"', false)`.

In `ManualRegistrationTest`: `test_the_manual_form_is_never_prefilled`: team member session + `actingAs($team)` → manual registration page `assertDontSee('value="Sam Scout"', false)`.

In `PrivacyAndErrorPagesTest`: `get('/privacy')` → `assertSee('e-mailadres')` and `assertSee('als gast')`.

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php artisan test --filter="RegistrationTest|ManualRegistrationTest|PrivacyAndErrorPagesTest"`
Expected: prefill and privacy tests FAIL; the visitor and manual tests PASS.

- [ ] **Step 3: Implement**

- `show.blade.php`: `value="{{ old('name', \App\Auth\MemberSession::name(session()->driver())) }}"`, same for `email` with `MemberSession::email()`.
- `privacy.blade.php`, the "Als je inlogt via de Groepsadmin" paragraph: name, e-mailadres and functions are read; a member without a function that gives access is logged in **als gast**; name and e-mailadres are used to prefill the registration form; everything stays in the session only, as today.

- [ ] **Step 4: Run the full suite**

Run: `php artisan test`
Expected: all PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/views/activiteiten/show.blade.php resources/views/privacy.blade.php tests/Feature
git commit -m "Prefill the registration form with the Groepsadmin name and e-mail"
```
