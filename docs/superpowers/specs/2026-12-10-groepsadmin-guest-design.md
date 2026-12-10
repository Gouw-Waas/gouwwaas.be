# Groepsadmin guest login

## Intent

Today a scouts member who logs in through the Groepsadmin but whose functions match no team
account is sent back to `/login` with "Je hebt geen functie … die toegang geeft". They are still
signed in at Keycloak, so every retry ends the same way, and the login gave them nothing.

Instead, such a member stays on the site as a **guest**: they are greeted by name, can log out,
and the public registration form of an activity is prefilled with their name and e-mail. Nothing
about them is stored in the database.

## Goals

- A member without a matching team becomes a guest: greeting "Jan (Gast)" and "Uitloggen" in the
  header and the side nav.
- Name and e-mail from the Keycloak token prefill the public registration form
  (`activiteiten/show.blade.php`) for any member session, guest or team. The fields stay editable.
- A guest has no access to anything behind `auth`: beheer, activity management, and every
  certificate route (extern attest, attest PDF, attesten versturen).

## Non-goals

- No silent SSO check (`prompt=none` / `silent-check-sso`): login stays a click. Hidden-iframe
  checks fail in browsers that block third-party cookies, and the Keycloak client is not ours to
  configure. Possible later as its own change.
- Logout does not end the Keycloak session: only the session on this site. Clicking
  "Inloggen via de Groepsadmin" afterwards logs the member back in without a password, which is
  accepted.
- No prefill on the manual registration form (`inschrijving-toevoegen.blade.php`): an organiser
  enters someone else there.
- No user record, no guest flag on `users`.

## Anti-goals

- A guest reaching any `auth` route or `@auth` block, certificates in particular.

## Approaches

- **A. Session only, never logged in (chosen).** The guest is a `MemberSession` with an empty
  account list and no `Auth::login()`. To Laravel they are an ordinary visitor, so every `auth`
  route and `@auth` block stays closed without changes; only the views that greet learn a third
  state.
- **B. A separate "member" guard with an unsaved user.** Convenient in views, but every `@auth`
  and `auth` check would have to name its guard; one missed spot leaks admin or certificate access.
- **C. A guest flag on a real user record.** Ruled out: no users are created for members.

## Design

- **`MemberSession`** also keeps the e-mail (`Socialite` `getEmail()`, may be null). A member
  session with no account ids is a guest (`isGuest()`).
- **Callback** (`ScoutsLoginController`): when `accountsFor()` is empty, start a member session
  with no accounts, regenerate the session id, forget `url.intended` and redirect to home (an
  intended admin page would only send the guest back to `/login`). (A logged-in
  password user can only get here by URL, bookmark or an old tab; that edge case keeps today's
  refusal on the home page, unchanged.) A failed Keycloak or member-API call still refuses as today and clears any member state.
- **Re-check of a team member** whose functions no longer match: `RefreshMemberAccess` already logs
  them out before the callback; the callback now makes them a guest instead of refusing.
- **Header and side nav** (`layouts/app.blade.php`, `layouts/_sidenav.blade.php`): `@auth` as
  today; otherwise, for a guest, "{first name} (Gast)" and an "Uitloggen" button; otherwise
  "Inloggen".
- **Logout**: `POST /logout` moves out of the `auth` group so a guest can use it;
  `LoginController::destroy` already invalidates the whole session.
- **Account choice** (`/account-kiezen`, show and store): a guest is redirected home.
- **Prefill**: `value="{{ old('name', $memberName) }}"` and the same for e-mail, on the public
  form only.
- **Privacy page**: say that the e-mail is also kept in the session, and that a member without a
  team function is logged in as a guest.

## Tests

- No matching team → guest: not authenticated, greeting with "(Gast)", no `Inloggen`.
- Guest is redirected away from the extern-attest form and send, an attest PDF, attesten
  versturen, and an admin page.
- Guest can log out; the member session is gone afterwards.
- Guest on `/account-kiezen` is sent home.
- Public registration form is prefilled for a guest and a team member; empty for a visitor; the
  manual registration form is never prefilled.
- A logged-in password user whose scouts login matches nothing keeps their account and sees the
  refusal on the home page.

## Left to the builder

- Exact wording of the greeting markup and the flash message after becoming a guest.
- Whether the guest greeting reuses `_account-label.blade.php` or gets its own partial.
