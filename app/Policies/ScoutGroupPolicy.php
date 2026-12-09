<?php

namespace App\Policies;

use App\Models\ScoutGroup;
use App\Models\User;

/**
 * The scouting groups on /districten: admins manage every group; whoever looks after a
 * district (User::districtKeys) manages the groups in that district.
 */
class ScoutGroupPolicy
{
    /** Without a district: whether the account may add a group to any district at all. */
    public function create(User $user, ?string $district = null): bool
    {
        if ($user->is_admin) {
            return true;
        }

        return $district === null ? $user->districtKeys() !== [] : $user->managesDistrict($district);
    }

    public function update(User $user, ScoutGroup $group): bool
    {
        return $user->managesDistrict((string) $group->district);
    }

    public function delete(User $user, ScoutGroup $group): bool
    {
        return $this->update($user, $group);
    }
}
