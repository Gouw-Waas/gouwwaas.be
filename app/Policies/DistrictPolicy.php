<?php

namespace App\Policies;

use App\Models\District;
use App\Models\User;

/**
 * A district's name, colour and logo: admins, the district's team and the account linked to
 * the district's function (User::districtKeys).
 */
class DistrictPolicy
{
    public function update(User $user, District $district): bool
    {
        return $user->managesDistrict($district->key);
    }
}
