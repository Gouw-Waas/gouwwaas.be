# Wie-is-wie bijwerken vanuit de Groepsadmin — design

## Why

The people on /wie-is-wie are typed in by hand and drift from reality: someone stops as
districtscommissaris, a new adjunct starts, and the page only follows when someone remembers.
The Groepsadmin already knows who holds which function. Since PR #21 an entry (`roles`) can be
linked to a team account (`roles.user_id`), and a team lists the Groepsadmin function names
(`account_functions`) within its group (`users.group_number`). So the site can work out who
*should* fill each linked entry, and propose that to an admin.

## Goals

- A button on /wie-is-wie, "Bijwerken vanuit Groepsadmin", for an admin who is logged in through
  the Groepsadmin.
- It fetches every member of the organisation and the districts from the Groepsadmin with that
  admin's own token, and builds a proposal: per team-linked entry, who to add and who to remove.
- The admin reviews the proposal (ticks) and applies it. Nothing changes before that.

## Non-goals

- No automatic or scheduled sync. Always a human click and review.
- No sync for entries linked to a password account (`kind = user`) or not linked at all: they are
  skipped and listed as skipped.
- No photos, totems or titles from the Groepsadmin. No e-mail addresses on the page.
- No change to how team access or login works.

## Anti-goals

- **The token is never stored**: not in the database, the session, the cache or a queue. It lives
  in memory for the one request that fetches.
- **No Groepsadmin member id is stored** on `role_members` (decided by the user). People are matched
  by name.
- **A failed or partial fetch changes nothing.** If any call fails, the admin sees an error and the
  page stays as it was; there is no half proposal.
- People who stay keep their photo, totem, title and order.

## Who sees the button

An admin (`can('admin')` as the rest of beheer uses it) **and** a Groepsadmin member session
(`MemberSession::isMember`). A fallback admin or password account never sees it, and the routes
refuse them (403), because they have no Groepsadmin token to use.

## Approaches considered

- **A. Fetch while the admin waits, profile calls in parallel batches** (chosen). Token stays in
  memory for one request; `Http::pool` runs the per-member calls ~10 at a time. Costs a wait of
  roughly 5–20 s behind a spinner; any failure fails the whole run.
- **B. Queue job, review list ready when done.** No long request, but the job needs the token, so it
  would have to be stored until the job runs (against the anti-goal), and there is no queue worker
  yet.
- **C. Sequential calls while waiting.** Same as A, simpler, but likely a minute or more.

The user picked A.

## Flow

1. **Click.** `GET /wie-is-wie/groepsadmin` (admin + member session). It marks the intent in the
   session and redirects to Keycloak, like `/login/scouts`. Keycloak's own SSO session normally
   sends the admin straight back without a password prompt.
2. **Callback.** Keycloak returns to the existing callback `/login/scouts/callback`; seeing the
   intent flag, it hands the token to the sync instead of logging in (no new redirect URI to
   register at the Keycloak client). *Builder's call:* if a separate callback route turns out
   cleaner and the redirect URI can be registered, that's fine too; the point is a fresh token.
   The callback must check that the person coming back is still an admin member session.
3. **Fetch** (in that same request, token in a local variable only):
   1. `POST {groepsadmin}/ledenlijst/filter/stateless?offset=N` with a `Filter`:
      ```json
      {
        "groepen": ["<organisation code>", "<every district code>"],
        "criteria": { "groepen": ["<same codes>"], "functies": [] },
        "kolommen": [
          "be.vvksm.groepsadmin.model.column.VoornaamColumn",
          "be.vvksm.groepsadmin.model.column.AchternaamColumn",
          "be.vvksm.groepsadmin.model.column.EmailColumn",
          "be.vvksm.groepsadmin.model.column.VVKSMFunktiesColumn",
          "be.vvksm.groepsadmin.model.column.VVKSMTakkenColumn",
          "be.vvksm.groepsadmin.model.column.VVKSMLeeftijdsTakkenColumn"
        ],
        "sortering": []
      }
      ```
      The `kolommen` values are not in the spec; this list is known to work (from the user). The
      page size is decided by the server ("op basis van response-tijd en belasting"): keep calling
      with `offset` += `aantal` until `totaal` members are collected (stop on an empty page too,
      so it cannot loop forever). The codes come from `Organisation::current()->code` and
      `District::ordered()`'s codes.
      The filter returns only gouw and district staff, not the members of the groups below:
      20–40 people at most (from the user), so one profile call each is fine.
   2. The list (`LijstLid`: `id` + `waarden`) does not carry the full functions, and its
      functions column is a mix of codes and names: **do not use it to match or to narrow**; only
      `id` is used from the list. For each member
      `GET {groepsadmin}/lid/{id}` (schema `Lid`), in parallel batches of ~10 with `Http::pool`.
      Take `vgagegevens.voornaam` / `vgagegevens.achternaam` and `functies[]`
      (`FunctieInstantie`: groep, omschrijving, begin, einde).
   3. Active functions only, with the same rule as `GroepsadminMemberDirectory` (begin passed, einde
      absent or still to come, unreadable = not active). That rule should be shared, not copied.
   4. Any connection error, non-2xx or unreadable body (list or any profile) fails the whole
      fetch. A 403 on one `/lid/{id}` counts as a failure too: the result is meant to be complete.
4. **Proposal.** For every entry with `user_id` pointing at a **team**:
   - *Wanted* = members holding an active function whose group equals the team's `group_number`
     (case-insensitive) and whose `omschrijving` matches one of the team's function names by
     `AccountFunction::matchKey`. The same matching as `MemberAccess`; share it.
   - People are compared by `AccountFunction::matchKey("first last")`.
   - *Add* = wanted, not on the entry. *Remove* = on the entry, not wanted. *Stays* = both.
   - Someone holding functions for two entries appears on both; that is right.
   - A wanted person matching two existing people with the same name: treat as staying (no-op).
   - Entries not linked to a team are listed under "Overgeslagen" with the reason
     ("gekoppeld aan een gebruiker" / "niet gekoppeld").
   - An entry whose team's `group_number` is empty or is not one of the fetched codes (the
     organisation's or a district's) is skipped too, reason "groep niet opgehaald": nobody could
     match, so it would otherwise propose removing everyone. *My call.*
5. **Review page.** *Changed while planning:* the callback stores the proposal (names, role ids,
   member ids; never the token) in the session and redirects to `/wie-is-wie/groepsadmin/voorstel`,
   because a refresh of the callback URL would otherwise log the admin out. Per entry, only those with changes, in page order:
   ```
   District Noord                                   (team: DC Noord)
     [x] + Jan Peeters
     [x] − An Janssens
   Adjunct Jin
     geen wijzigingen
   Overgeslagen: Gouwcommissaris (gekoppeld aan een gebruiker)
                                      [Toepassen]  [Annuleren]
   ```
   Additions and removals are **both ticked by default** (my call: the list is complete now, so
   the old reason for leaving removals unticked is gone). Unchanged entries collapse to a line.
   If nothing changes at all, say so and offer only "Terug".
6. **Apply.** `POST /wie-is-wie/groepsadmin` with the ticked items as keys into the stored
   proposal (`role_id:index` for additions, member ids for removals); anything not in it is ignored. Admin + member session again.
   The server checks every `role_id` is a team-linked entry and every `role_member_id` belongs to the
   given role, then in one transaction: deletes removed members (through the model, so photos go),
   appends added members at the end of the entry's order. It does not re-fetch. Redirect to
   /wie-is-wie with "X personen toegevoegd, Y verwijderd".

## Where things live (builder's call, suggested)

- A `GroepsadminMemberList` (or an extension of the `MemberDirectory` interface) that, given a
  token and group codes, returns `list<{first_name, last_name, functions: list<MemberFunction>}>`
  and throws `MemberDirectoryUnavailable` on failure. Bound in the container so tests use a fake,
  like `MemberDirectory` today; HTTP-level tests with `Http::fake`.
- A plain class that turns (roles with members and team links, members) into the proposal, unit
  tested without HTTP.
- Controller `RoleSyncController` with `start`, `apply`; the callback branch in
  `ScoutsLoginController` stays small and delegates.

## Constraints

- Laravel, Socialite Keycloak driver, as today. Base URL as for `GroepsadminMemberDirectory`.
- Timeouts: 10 s per call as today; the whole run should stay well under PHP's
  `max_execution_time` (check the server's setting).
- Dutch UI texts, in the tone of the existing pages.
- Tests and PHPStan as the rest of the repo; README's wie-is-wie / access section gets a paragraph.

## Open, to check while building

- Whether a filter on the organisation code plus the district codes really returns the district
  members (the user expects so). If not, report back rather than working around it.
- The real `kolommen` / response quirks against the live API: try it once with a real admin
  account before calling it done.
