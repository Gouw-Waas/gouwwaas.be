<?php

namespace App\Auth;

use App\Models\AccountFunction;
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
        $namesByGroup = [];
        foreach ($functions as $function) {
            $namesByGroup[strtoupper($function->group)][AccountFunction::matchKey($function->function)] = true;
        }

        if ($namesByGroup === []) {
            return new Collection;
        }

        // Names are compared in PHP, so the match is the same on every database collation.
        return User::query()
            ->where('kind', User::KIND_TEAM)
            ->whereIn('group_number', array_keys($namesByGroup))
            ->with('functionLinks')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $team) => $team->functionLinks->contains(
                fn (AccountFunction $link) => isset($namesByGroup[strtoupper((string) $team->group_number)][AccountFunction::matchKey($link->function_name)])
            ))
            ->values();
    }
}
