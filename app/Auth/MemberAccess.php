<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Translates a member's functions into the team accounts they may log into.
 */
class MemberAccess
{
    /**
     * @param  list<MemberFunction>  $functions
     * @return Collection<int, User>
     */
    public function accountsFor(array $functions): Collection
    {
        if ($functions === []) {
            return new Collection;
        }

        return User::query()
            ->where('kind', User::KIND_TEAM)
            ->whereHas('functionLinks', function ($links) use ($functions) {
                $links->where(function ($any) use ($functions) {
                    foreach ($functions as $function) {
                        $any->orWhere(fn ($pair) => $pair
                            ->where('group_number', $function->group)
                            ->where('function_code', $function->function));
                    }
                });
            })
            ->orderBy('name')
            ->get();
    }
}
