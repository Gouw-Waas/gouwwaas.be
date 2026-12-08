<?php

/*
|--------------------------------------------------------------------------
| Gouw Waas: gouwbureau and districts
|--------------------------------------------------------------------------
*/

return [

    /*
    | The organisation's details as they were before admins could edit them on /organisatie
    | (App\Models\Organisation): used until an admin saves that page the first time.
    */
    'organisation' => [
        'name' => 'Gouw Waas',
        'building' => 'Gouwhuis Karree',
        'street' => 'Apostelstraat 5',
        'city' => '9100 Sint-Niklaas',
        'email' => 'gouwbureau@gouwwaas.be',
    ],

    /*
    | The default logo on participation certificates, until an admin uploads one on
    | /organisatie: relative to public/, a PNG (the PDF library can't read webp).
    */
    'logo' => 'images/logo-600.png',

    /*
    | The "Inrichtende organisatie" on participation certificates (the "Bewijs van deelname aan
    | vorming in het jeugdwerk"): the national organisation, not the gouw.
    */
    'certificate' => [
        'organisation' => 'Scouts en Gidsen Vlaanderen VZW',
        'address' => 'Wilrijkstraat 45 – 2140 Antwerpen',
    ],

    /*
    | The three fixed functions of the gouwbureau: key => [title, default description].
    | Admins edit the description, people and contact details on /wie-is-wie;
    | the titles and the order come from here.
    */
    'bureau' => [
        'voorzitter' => ['Gouwvoorzitter', 'Verantwoordelijk voor de coördinatie binnen de gouw.'],
        'commissaris' => ['Gouwcommissaris', 'De pedagogisch verantwoordelijke.'],
        'beheerder' => ['Gouwbeheerder', "Verantwoordelijk voor de financiën en andere beheersmatige thema's."],
    ],

    /*
    | Past activities are archived automatically this many months after they ended:
    | the activity and all its registrations are deleted permanently (no refunds, no
    | e-mails). Runs every night: php artisan activities:archive, from a cron job in the
    | hosting control panel (see README). Also mentioned in the privacy statement.
    */
    'archive_after_months' => 24,

    /*
    | The four districts. Each gets a fixed "District <name>" function (its
    | districtsploeg) on /wie-is-wie and a colour on the map on /districten.
    |
    | The scouting groups themselves are in the database (scout_groups table),
    | managed by admins on /districten.
    |
    | The district outlines come from the file under 'boundaries' below.
    */
    'districts' => [
        'klaas' => ['name' => 'Klaas', 'color' => '#e0761a'],
        'lelie' => ['name' => 'Lelie', 'color' => '#5c6a12'],
        'durme' => ['name' => 'Durme', 'color' => '#1f7a8c'],
        'land-van-aymon' => ['name' => 'Land van Aymon', 'color' => '#b23a48'],
    ],

    /*
    | The district outlines on the map: GeoJSON in WGS84 (longitude, latitude), one
    | feature per district with the district's name in the "District" property
    | (App\Support\DistrictBoundaries). A district without a feature gets no outline;
    | it is then only reachable through the legend and list.
    */
    'boundaries' => resource_path('geo/district-borders.geojson'),

    /*
    | The Scouts en Gidsen Vlaanderen member API (Groepsadmin): a logged-in member's own
    | functions are read from {base_url}/lid/profiel with their access token.
    */
    'member_api' => [
        'base_url' => env('MEMBER_API_URL', 'https://groepsadmin.scoutsengidsenvlaanderen.be/groepsadmin/rest-ga'),
    ],

    /*
    | Minutes after which a Keycloak login's functions are read again: a member who lost
    | a function loses access to the team account within this time.
    */
    'member_access_max_age' => (int) env('MEMBER_ACCESS_MAX_AGE', 480),

];
