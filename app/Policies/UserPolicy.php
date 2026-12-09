<?php

namespace App\Policies;

use App\Models\User;

/**
 * Admins manage gebruikers (password accounts) and teams. Admin teams are only touched by a
 * fallback (local) admin, and local accounts are never managed through the website.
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

    /** Only gebruikers have a password an admin can reset (teams log in through the Groepsadmin). */
    public function resetPassword(User $actor, User $account): bool
    {
        return $account->kind === User::KIND_USER && $this->update($actor, $account);
    }

    /** Only a fallback admin hands out admin rights, and only to teams. */
    public function markAdmin(User $actor): bool
    {
        return $actor->isLocal() && $actor->is_admin;
    }
}
