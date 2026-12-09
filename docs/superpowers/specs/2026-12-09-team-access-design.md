# Team access to wie-is-wie entries and districts

## Intent

Teams (accounts of kind `team`, reached by members through the Groepsadmin login) exist now,
but everything on /wie-is-wie and /districten is still admin-only. Teams should look after
their own part of the site: the people behind an adjunct or a districtsploeg keep their own
entry up to date, and a district keeps its own groups up to date, without going through an
admin.

This is also the groundwork for a later "Bijwerken vanuit Groepsadmin" sync (separate design):
the sync uses the entry → team link from here to find each entry's people in the Groepsadmin.

## Goals

- A wie-is-wie entry (a `Role`) can be linked to one team. That team can change everything an
  admin can change on that entry: for an adjunct its title, and for every entry the
  description, contact details (e-mail, Instagram, Facebook, website) and the people (names,
  totem, title, photo). The title rule stays tied to the category (adjuncten only), not to who
  submits.
- The team of a district can edit that district's entry, the district itself (name, colour,
  logo) and the scouting groups in that district, including adding and deleting groups.
- Admins keep full access to everything, as today.
- Groepsadmin codes (district codes and the organisation's code) can no longer be changed on the
  website by anyone.

## Non-goals

- The Groepsadmin sync of the people (next design).
- Several teams per entry.
- Linking fallback admins (kind `local`): they're admins and can do everything already.
- Any change to who may log into which team (`MemberAccess`).

## Anti-goals

- A team must never be able to widen its own access: it can't change which team an entry is
  linked to, can't change a Groepsadmin code, and can't move a group into another district.
- A team must never be able to delete an entry (only adjuncten can be deleted at all, and only
  by admins).

## Approaches

- **A. Link on the entry, permission rules per item (picked).** A nullable `roles.user_id`. One
  team can be linked to several entries (e.g. one gouwbureau team for the three bureau
  functions). District entries need no stored link: a team whose `group_number` equals the
  district's `code` is that district's team. Policies for Role, District and ScoutGroup decide
  access; the routes move out of the admin-only block.
- **B. Many-to-many between teams and entries.** Rejected: several teams per entry isn't wanted
  and costs extra UI.
- **C. Explicit links for district entries too.** Rejected: it stores the district link twice
  (the team's group number already says which district it is) and would go stale.

## Decisions

### Data

- Migration: `roles.user_id`, nullable foreign key to `users`, `nullOnDelete` (deleting a team
  unlinks its entries).
- Accounts of kind `team` and of kind `user` (password accounts) can be linked. Password
  accounts are the fallback for when Keycloak or the Groepsadmin is down: an admin links a
  password account to an entry and its people keep editing. The later sync only works for
  entries linked to a team (it needs a group number and function names); entries linked to a
  password account are skipped by it. Converting an account between `team` and `user` keeps
  its links.
- **District access through a link:** an account explicitly linked to a district entry gets the
  same rights as the district's team (the district and its groups), so the fallback covers
  districts too.
- **District team:** a user of kind `team` whose `group_number` equals a district's `code`
  (compared in upper case, as group numbers are stored upper case). Put this in one place, e.g.
  `District::forTeam(User)` / `User::district()`, used by all three policies.

### Groepsadmin codes become read-only

- District codes and the organisation code are removed from their edit forms and from
  validation. They're shown as plain text where useful. A code changes only through a migration.
  Reason: teams store a group number, and district access now depends on the district's code;
  changing a code on the website would silently cut teams off.
- `GroupCodes` (the suggestions on the team form) and the uniqueness rules between district and
  organisation codes stay as they are or are simplified; nothing writes codes any more.
- Scouting group numbers stay editable (by admins and by whoever may edit the group): they rarely
  change, groups rarely get a team, and a team cut off that way is fixed on the team form.
- (Call made in the design) A scouting group's number may not equal a district or organisation
  code: add that check to the group validation.

### Who may do what

| Action | Admin | Linked account | District team |
|---|---|---|---|
| Edit a bureau/adjunct entry | yes | yes (its own) | no |
| Edit a district entry | yes | yes, if linked | yes (its district) |
| Set/change an entry's linked team | yes | no | no |
| Create or delete an adjunct entry | yes | no | no |
| Edit a district (name, colour, logo) | yes | yes, if linked to the district entry | yes (its district) |
| Add a group | yes, any district | yes, if linked to the district entry: only in that district | yes, only in its district |
| Edit/delete a group | yes | yes, if linked to the group's district entry | yes, if the group is in its district |
| Move a group to another district | yes | no | no |

- Policies: `RolePolicy` (`update`, `create`, `delete`, `link`), `DistrictPolicy` (`update`),
  `ScoutGroupPolicy` (`create` with a district, `update`, `delete`), in the style of
  `ActivityPolicy`.
- Routes for editing entries, districts and groups move from the `can:admin` block to the
  `auth` block, each checked by its policy (`can:` middleware or `$this->authorize`). Creating
  and deleting adjuncten stays admin-only.
- Non-admins submitting a field they can't change (linked team; a group's district other than
  their own) are refused by validation (`prohibited` / forced value), not silently ignored where
  that would hide a bug. The builder picks per field; the district field on the group form for a
  district team is simplest as fixed to their district (shown, not editable).
- "Add a group" for a district team: the create form opens with their district fixed.

### Views

- Edit buttons on /wie-is-wie (`_role.blade.php`, `index.blade.php`) and /districten
  (`index.blade.php`, `_district-panel.blade.php`, `_group-panel.blade.php`) switch from
  `@can('admin')` to the matching policy check, so a team sees exactly the buttons it may use.
- The wie-is-wie edit form gets an "Account" select (team and password accounts by name, plus
  "geen"), shown to admins only. On district entries it explains that the district's team always
  has access, and that a linked account also gets the district and its groups.

### Tests

- Feature tests per row of the table above: allowed and refused, including a team trying to
  link itself, to move a group out of or into another district, and to delete an entry.
- District team derived from `group_number`; a team in another district is refused.
- The district and organisation forms no longer accept a code.

## Left to the builder

- Exact names of policy methods and helpers.
- Whether the "Team" select lives on the entry form or also as a read-only mention on the team's
  own form (a nice-to-have).
- Error messages (Dutch, in the tone of the existing ones).
