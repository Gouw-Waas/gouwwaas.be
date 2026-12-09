<?php

namespace App\Support;

use App\Models\District;
use App\Models\Organisation;
use App\Models\ScoutGroup;

/**
 * The Groepsadmin codes the website knows: the organisation, its districts and its scouting
 * groups. A team can belong to any code (also a group outside the gouw); these are suggested
 * on the team form, and a team whose code is not among them is marked.
 */
class GroupCodes
{
    /**
     * Code => label ("Gouw Waas", "District Klaas", "Kristus Koning"): the organisation, the
     * districts in their order, then the groups by number.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        $organisation = Organisation::current();
        $codes = [strtoupper($organisation->code) => $organisation->name];

        foreach (District::ordered() as $district) {
            $codes[strtoupper($district->code)] ??= 'District '.$district->name;
        }

        foreach (ScoutGroup::orderBy('number')->get(['number', 'name']) as $group) {
            $codes[strtoupper($group->number)] ??= $group->name;
        }

        return $codes;
    }

    public static function label(?string $code): ?string
    {
        return $code === null ? null : (self::all()[strtoupper(trim($code))] ?? null);
    }
}
