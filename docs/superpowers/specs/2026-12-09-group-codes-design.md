# Group codes for districts and the organisation — design

## Intent

A team (a Groepsadmin login account) belongs to one Groepsadmin group code: a scouting
group (O3101G), a district or the gouw (O3000P). Today that code is free text with no help.
The app should be as white-label as possible, so the district and organisation codes live
in the database and an admin configures them, not the code. The team form then suggests the
known codes and warns when a code matches none of them.

## Goals

- Districts get a **name, colour and code** that an admin edits on the existing district form
  on /districten (next to the logo). They move from `config/gouw.php` into the `districts` table.
- The organisation gets a **code**, edited on /organisatie → Gegevens.
- The team's "Groepsadmin-groep" field stays free text, but suggests the known codes
  (organisation, districts, scouting groups) while typing.
- When the entered code matches no known code, a **warning** is shown, but saving is still
  allowed (a team for a group outside the gouw must stay possible).
- The team list marks a team whose code matches no known code.

## Non-goals

- Adding or removing districts on the website. The set of districts stays fixed: seeded from
  the current four in a migration. (The user's decision: "keep it on edit for now".)
- Changing how login matches teams (`MemberAccess` keeps matching `users.group_number`).
- Rewriting teams when a code changes. Teams store the code string. Changing a district's or
  the organisation's code doesn't touch teams; they get the "unknown code" marker instead.
- Making other gouw-specific config (bureau functions, certificate organisation, "Gouw"
  wording) editable.

## Approaches considered

- **A. A dropdown, and teams follow code changes.** Pick from known codes only; editing a code
  updates the teams that use it. Rejected: it rules out groups outside the gouw.
- **B. Link the team to the record itself** (polymorphic link to organisation, district or group).
  Rejected: needs a data migration and a three-way join at login, for little gain.
- **C. Free text with suggestions and a warning (chosen).** The fewest moving parts, keeps the
  flexibility for other groups, and the warning catches typos.

## Design

### Data

- Migration on `districts`: add `name` (string), `color` (string, `#rrggbb`), `code`
  (string 10, required, unique), `position` (unsigned int). Insert or fill the four districts
  from the current config values (keys `klaas`, `lelie`, `durme`, `land-van-aymon`) with
  their name, colour, order and Groepsadmin code: klaas O3100D, durme O3200D,
  lelie O3300D, land-van-aymon O3400D.
- Migration on `organisation`: add `code` (string 10, required); an existing row gets O3000P.
  `config('gouw.organisation')` gets `'code' => 'O3000P'` as the default until an admin saves
  the page.
- `config('gouw.districts')` is removed. Every place that reads it reads the `District` model
  instead: `Role::fixedDefinitions` / `syncFixed`, `ScoutGroup::districts` / `districtName` /
  `byDistrict`, `DistrictBoundaries`, `RoleController`, `District::forKey`, and the
  /districten views and map JS (colours).
- `scout_groups.district` keeps storing the district key (no foreign key change).

### District outlines

`DistrictBoundaries` matches the GeoJSON feature on the district's **name** today; once names
can be edited, it would lose the outline. It matches on the **key** from now on: the GeoJSON
features get a `key` property (one-time edit of `resources/geo/district-borders.geojson`).
*(My call.)*

### Editing

- District form (/districten/{key}/bewerken): fields name (required), colour (required, colour
  input), code (required, 6 letters/digits, stored upper-case, unique among districts and different
  from the organisation's code).
  The page title "District X bewerken" uses the stored name.
- /organisatie → Gegevens: a required code field, same format rule, not equal to a district code.
- Codes use the same format as teams today: `^[A-Za-z0-9]{6}$`, stored upper-case.

### Team form

- The group field gets a `<datalist>` of known codes: the organisation code, the district
  codes, the scouting group numbers. Each option shows the code with its name (e.g.
  "O3000P — Gouw Waas", "O3100D — District Klaas", "O3101G — Kristus Koning").
- A small script compares the field with the known codes as the admin types (case-insensitive)
  and shows a non-blocking warning under the field: "Deze code hoort niet bij de gouw, een
  district of een groep op de website. Klopt hij?" Without JavaScript the server-side marker
  in the list still catches it.
- The server validation stays as it is (format only).

### Team list

The chip "Team voor <code>: <functions>" shows the name of the known group when there is one
("Team voor District Klaas (O3100D): …"), and an "onbekende code" warning badge when the code
matches nothing. *(My call: showing the name makes the list easier to read and needs the same
lookup as the marker.)*

### One place for known codes

A small helper (e.g. `App\Support\GroupCodes`) builds the code → label map from the
organisation, districts and scouting groups, used by the form datalist, the form warning
(passed to the script) and the list. *(My call.)*

## Left to the builder

- Exact wording and styling of the warning and badge, following the existing flash/hint styles.
- Whether the district colour uses `<input type="color">` or a text field with a swatch.
- Test coverage: migrations seeding the districts, the code validation and uniqueness, the
  datalist contents, the list marker, and outlines matching on key.
