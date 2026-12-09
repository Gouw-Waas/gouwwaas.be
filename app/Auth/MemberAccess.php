<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Translates a member's functions into the team accounts they may log into: a team account
 * belongs to one group and matches anyone holding one of its function codes in that group.
 */
class MemberAccess
{
    /**
     * @param  list<MemberFunction>  $functions
     * @return Collection<int, User>
     */
    public function accountsFor(array $functions): Collection
    {
        $codesByGroup = [];
        foreach ($functions as $function) {
            $codesByGroup[strtoupper($function->group)][] = strtoupper($function->function);
        }

        if ($codesByGroup === []) {
            return new Collection;
        }

        return User::query()
            ->where('kind', User::KIND_TEAM)
            ->where(function (Builder $any) use ($codesByGroup) {
                foreach ($codesByGroup as $group => $codes) {
                    $any->orWhere(fn (Builder $team) => $team
                        ->where('group_number', $group)
                        ->whereHas('functionLinks', fn (Builder $links) => $links->whereIn('function_code', array_unique($codes))));
                }
            })
            ->orderBy('name')
            ->get();
    }
}
