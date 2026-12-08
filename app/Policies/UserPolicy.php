<?php

namespace App\Policies;

use App\Models\User;

/**
 * Admins manage team accounts. Admin team accounts are only touched by a fallback
 * (local) admin, and local accounts are never managed through the website.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_admin;
    }

    public function create(User $actor): bool
    {
        return $actor->is_admin;
    }

    public function update(User $actor, User $account): bool
    {
        return ! $account->isLocal()
            && $actor->is_admin
            && (! $account->is_admin || $actor->isLocal());
    }

    public function delete(User $actor, User $account): bool
    {
        return $this->update($actor, $account) && ! $actor->is($account);
    }

    public function markAdmin(User $actor): bool
    {
        return $actor->isLocal() && $actor->is_admin;
    }
}
