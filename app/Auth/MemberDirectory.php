<?php

namespace App\Auth;

interface MemberDirectory
{
    /**
     * The functions the member behind this access token currently holds.
     *
     * @return list<MemberFunction>
     *
     * @throws MemberDirectoryUnavailable
     */
    public function functionsFor(string $accessToken): array;
}
