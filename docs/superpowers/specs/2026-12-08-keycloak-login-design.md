# Login through the Scouts en Gidsen Vlaanderen Keycloak

Date: 2026-12-08
Status: draft, awaiting approval

## Why

Accounts are now made by hand by the admin: one shared local account per district
(O3X00D), whose team members share the password to manage the district's activities.
We now have a client id on the parent organisation's Keycloak. Logging in there means
no shared passwords and access that follows the member administration: someone who
leaves a team loses access without anyone acting.

Keycloak itself holds no useful roles. It gives a user id; the member API
(Groepsadmin) gives that user's functions, each tied to a group (O3000P for the gouw,
O3X00D for a district). Access is derived from those functions.

## Goals

- Log in with the parent organisation's Keycloak (OpenID Connect).
- The existing shared accounts become **team accounts**: an admin links functions
  (group + function code) to them; anyone currently holding a linked function logs in
  *as* that account. Activities keep belonging to the account (`activities.user_id`),
  so nothing about activities changes.
- Store no personal data of members: no row per person; their Keycloak id, name and
  last access check live in their session only.
- Admin rights on team accounts are given in the site, but only by a **fallback admin**:
  a local password account, created on the server only (seeder / command line). That is
  the only hard-coded part.

## Non-goals

- Syncing or storing member data.
- Background re-checks or stored refresh tokens (see Approaches, option B).
- Single logout towards Keycloak (logging out of this site only ends the session here).
- Recording which person did what: everything happens as the team account, as today.
- Creating or changing fallback admins through the site.

## Anti-goals (would make this a failure even if it works)

- The parent organisation's group numbers or function codes spread through policies,
  controllers or views. They are stored as function links on accounts and read by one
  translator only.
- The site becomes unusable when their member API is down for people already logged in.
- A team account usable with a password (it would survive the loss of a function).
- Someone logged in through Keycloak being able to make new admins, change an admin
  account, or take over a fallback admin.

## Approaches

### How fresh access must be

- **A. Check at login; bounded by a re-check age (picked by Robin).** Resolve functions
  at login, keep the result in the session, no "remember me" for Keycloak logins. Once the
  check is older than a configured age, the person goes back through Keycloak (usually one
  click) and access is resolved again. No tokens stored, no jobs.
- **B. Background re-checks with stored refresh tokens.** Fresher, but tokens that can
  call the member API on a member's behalf must be stored. Too much for activity organisers.
- **C. Ask the member API on every request.** Every page then depends on their API.
  Dropped.

### Where access lives

- **Separate teams table, a row per person, activities moved to teams.** Worked out
  first; dropped for the next option.
- **Team accounts: the existing users are the teams (picked by Robin).** Functions are
  linked to existing accounts; a person logs in as the account. No migration of
  activities, no rows for people, the account email is the team email.

## Design

### Accounts

*(Revised 2026-12-09: Robin wants to keep password accounts next to Groepsadmin teams, so the
site keeps working if Keycloak goes down and districts can convert one at a time.)*

Three kinds of user, by the `kind` column. An account logs in **either** with a password
**or** through the Groepsadmin, never both:

| Kind | Logs in with | Admin | Managed |
|---|---|---|---|
| **`local`** (fallback admin) | password | always | on the server only (`php artisan user:create`); not listed on the screen |
| **`user`** (gebruiker) | password | never | Gebruikers & teams |
| **`team`** | Groepsadmin: one group (`users.group_number`) + function codes | only when a fallback admin marks it | Gebruikers & teams |

Admin rights through the website therefore only exist on teams, handed out by a fallback
admin. The password form and password reset accept `local` and `user` accounts.

**Switching** (the edit form's "Inloggen met: Wachtwoord / Groepsadmin"):
- **Gebruiker → team:** group and codes are set; the password is made unusable and the
  account's sessions end.
- **Team → gebruiker:** group and codes are removed, the admin mark is cleared, the
  password is made unusable, sessions end, and the account's email gets a "choose your
  password" link (the account email must be a mailbox the team reads).

### Function links

Table `account_functions`: `user_id`, `function_code` (unique together). The team's group is
`users.group_number`; a member matches when they hold one of the codes **in that group**.
Codes are stored and compared in capitals.

### The translator

One class (e.g. `App\Auth\MemberAccess`) takes the member API's response for a person
and returns their active `(group_number, function_code)` pairs (no end date, or an end
date in the future), then the team accounts linked to any of them. Nothing else reads the
API's response.

### Login flow

1. "Inloggen met je scoutsaccount" on `/login` → Keycloak (Socialite with the
   SocialiteProviders Keycloak driver). The password form stays below it, for fallback
   admins.
2. On return: call the member API, translate to matching team accounts.
3. None: not logged in; short message that the site is for members of the gouw and
   district teams. One: logged in as it. Several: a page to choose; the header gets a
   switch to change account later without logging in again.
4. The session holds the Keycloak id, the person's name (for the greeting), the matching
   account ids and the time of the check. Nothing about the person is written to the
   database.
5. Middleware: for Keycloak sessions whose check is older than the configured age (config,
   e.g. 8 hours), log out and send them back through Keycloak, returning to the page they
   were on. Runs on GET requests only, so a form being saved is never lost.
   *(Claude's call.)* If the current account no longer matches after a re-check, they
   choose again or are refused.
6. If the member API fails at login, login fails with a clear message. People already
   logged in are unaffected until their re-check.

### Rights

- The `admin` gate stays `is_admin`: a team account marked admin (e.g. "Gouw admin")
  manages the site's content like today.
- `ActivityPolicy` is unchanged: the account owning the activity, or an admin.
- New `UserPolicy` for the user screen, the one place this lives:
  - **Any admin** can create, edit, convert and delete **gebruikers and non-admin
    teams**.
  - **Only a fallback admin** (logged in as a `local` account) can mark a team account
    as admin or unmark it, and edit, convert, change the links of, or delete a team
    account that is admin. Otherwise a gouw admin could make new admins by adding a link.
  - **Nobody** changes `local` accounts through the site, other than their own password
    on the profile page.
- Ending sessions or deleting a team account logs all its members out; that is fine.

### Screens

- **User screen** (Organisatie → Gebruikers): lists team accounts with their links and
  admin mark, and the fallback admins read-only. Creating or editing a team account sets
  name, team email and its function links (a free-text list of group number + function
  code to start). The admin checkbox only shows for a fallback admin. The "reset password"
  action goes away for team accounts.
- **Login page**: the scouts button first, the password form below for fallback admins.
- **Header**: greets the person by name from the session and shows the account (team)
  name; an account switch when they match several.
- **Profile page**: for a Keycloak session, the person's name, the account and its email;
  no password section. Fallback admins keep it as today.
- **Privacy page**: login goes through the Scouts en Gidsen Vlaanderen account; nothing
  about the person is stored beyond the session.

Participant mails keep using the account's email as reply-to and copy address, which is
now the team's address.

### Existing data

Migration: add `kind` and `group_number`; existing `is_admin` users become `local`, all
others become `user` and **keep their password**. Nobody is locked out at deploy; an admin
converts each district to a team when ready.

### Development and tests

- Fallback login keeps working for development; Keycloak settings come from `.env`
  (`KEYCLOAK_BASE_URL`, `KEYCLOAK_REALM`, `KEYCLOAK_CLIENT_ID`, `KEYCLOAK_CLIENT_SECRET`,
  member API base URL).
- Tests fake Socialite's user and the member API with `Http::fake()`.

## Left to the builder

- Exact member API endpoint and response shape (expected: the logged-in member's own
  profile with the user's access token, listing functions with group, function id and
  dates). Verify against their documentation before building the translator.
- Whether the member API accepts the user's access token from the Keycloak login (the
  plan assumes it does, so no service credential is needed).
- Redirect URIs registered on their client for production (and staging, if any).
