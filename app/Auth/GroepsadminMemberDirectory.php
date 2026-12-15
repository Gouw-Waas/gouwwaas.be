<?php

namespace App\Auth;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Reads a member's functions from the Groepsadmin member API with the member's own token.
 */
class GroepsadminMemberDirectory implements MemberDirectory
{
    public function __construct(private readonly string $baseUrl) {}

    /**
     * GET /lid/profiel, schema Lid; its functies[] are read by MemberFunctions::active().
     */
    public function functionsFor(string $accessToken): array
    {
        try {
            $profile = Http::timeout(10)
                ->withToken($accessToken)
                ->acceptJson()
                ->get(rtrim($this->baseUrl, '/').'/lid/profiel')
                ->throw()
                ->json();
        } catch (ConnectionException|RequestException $e) {
            throw new MemberDirectoryUnavailable('The member API could not be read.', 0, $e);
        }

        return MemberFunctions::active(is_array($profile) ? ($profile['functies'] ?? []) : []);
    }
}
