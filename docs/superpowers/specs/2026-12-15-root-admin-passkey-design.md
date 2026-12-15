# Passkey for the fallback admin

## Why

The fallback (local) admin is the one account that logs in with only a password and is
admin everywhere. If that password leaks, the whole site is open. A passkey (WebAuthn)
replaces the password for that account: phishing-resistant, nothing to type, synced by
Google/iCloud if wanted.

## Scope

- Only `kind = local` accounts can have passkeys. Gebruikers keep their password,
  teams keep the Groepsadmin login.
- Library: `laravel/passkeys` (the official package; `laragear/webauthn` is superseded by
  it). We use its actions (options, verify, store) behind our own routes
  (`Passkeys::ignoreRoutes()`), so messages are Dutch and the rules below hold.

## Rules

1. **Once a local account has a passkey, its password no longer works.**
   - Registering the first passkey scrambles the password and logs out every other
     session (the current one stays).
   - The password login refuses an account with passkeys, with the same message as a wrong
     password (nothing is revealed).
   - "Wachtwoord vergeten" sends nothing to an account with passkeys (same message as
     always), and a reset token can't be used for it.
   - The profile hides "Wachtwoord wijzigen" for it.
2. **The last passkey can't be deleted** on the website. Losing every device is handled by
   the recovery command.
3. **Managing passkeys needs a recent confirmation**: logging in (password or passkey)
   counts, for 15 minutes; after that the profile first asks to confirm with an existing
   passkey (or to log in again when there is none yet).
4. **Recovery**: `php artisan passkeys:reset {email}` (over SSH) deletes the account's
   passkeys and prints a one-time link to choose a new password. Works locally too.

## Screens

- **Login**: no third button. The e-mail field has `autocomplete="username webauthn"`, so
  the browser offers a saved passkey in its suggestions (conditional mediation). A small
  link "Gebruik passkey" next to "Wachtwoord vergeten?" opens the browser's
  passkey dialog (also for the QR code from a phone). "Ingelogd blijven" applies to both.
- **Profiel** (local accounts only): a "Passkeys" card listing name, when added and when
  last used, with a delete button (not on the last one), and an "Add passkey" form with a
  name field.

## Locally

- Browsers allow WebAuthn on `http://localhost`, so `dev:local` works. A passkey is bound
  to APP_URL's host without `www.` (`config/passkeys.php`): production answers on both
  gouwwaas.be and www.gouwwaas.be, and one passkey works on both. Local and production
  passkeys never mix.
- `db:pull-production` doesn't copy the `passkeys` table, and the `LocalAdminSeeder`
  deletes the local admin's passkeys, so `admin@gouwwaas.be` / `password` always works
  after `dev:local`.
- `dev:prod` (:8001 on the production database): the production admin's passkey belongs to
  the production host, so that admin can't log in there; log in via the Groepsadmin.

## Not in scope

Passkeys for gebruikers or teams; 2FA.
