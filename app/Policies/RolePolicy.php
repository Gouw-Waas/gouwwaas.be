<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

/**
 * A function on /wie-is-wie: admins edit every function; the account linked to a function
 * edits that one, and a district's team edits its district's function. Only admins create
 * or delete adjuncten and choose the linked account.
 */
class RolePolicy
{
    public function update(User $user, Role $role): bool
    {
        return (bool) $user->is_admin
            || $user->isLinkedTo($role)
            || ($role->category === Role::DISTRICT && in_array($role->key, $user->districtKeys(), true));
    }

    public function link(User $user): bool
    {
        return (bool) $user->is_admin;
    }
}
