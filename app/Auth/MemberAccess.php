<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Translates a member's functions into the team accounts they may log into: a team account
 * belongs to one group and matches anyone holding one of its functions (by name, ignoring
 * case and extra spaces) in that group.
 */
class MemberAccess
{
    /**
     * @param  list<MemberFunction>  $functions
     * @return Collection<int, User>
     */
    public function accountsFor(array $functions): Collection
    {
        $groups = array_values(array_unique(array_map(fn (MemberFunction $function) => strtoupper($function->group), $functions)));

        if ($groups === []) {
            return new Collection;
        }

        // Names are compared in PHP, so the match is the same on every database collation.
        return User::query()
            ->where('kind', User::KIND_TEAM)
            ->whereIn('group_number', $groups)
            ->with('functionLinks')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $team) => MemberFunctions::holdsTeamFunction($functions, $team))
            ->values();
    }
}
