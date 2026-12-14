<?php

namespace App\Auth;

interface StaffDirectory
{
    /**
     * Every member of these groups, with their active functions, read with this access token.
     * All or nothing: any failure throws.
     *
     * @param  list<string>  $groups
     * @return list<StaffMember>
     *
     * @throws MemberDirectoryUnavailable
     */
    public function staff(string $accessToken, array $groups): array;
}
