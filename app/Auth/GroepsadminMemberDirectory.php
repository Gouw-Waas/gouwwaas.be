<?php

namespace App\Auth;

use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Reads a member's functions from the Groepsadmin member API with the member's own token.
 */
class GroepsadminMemberDirectory implements MemberDirectory
{
    public function __construct(private readonly string $baseUrl) {}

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

        return $this->activeFunctions(is_array($profile) ? $profile : []);
    }

    /**
     * The one place that knows the shape of the profile: functies[] with groep, functie,
     * begin and an optional einde. A function without einde, or ending today or later, is active.
     *
     * @param  array<string, mixed>  $profile
     * @return list<MemberFunction>
     */
    private function activeFunctions(array $profile): array
    {
        $functions = [];

        foreach ($profile['functies'] ?? [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['groep'] ?? null) || ! is_string($entry['functie'] ?? null)) {
                continue;
            }

            $end = $entry['einde'] ?? null;
            if (is_string($end) && $end !== '' && $this->hasEnded($end)) {
                continue;
            }

            $functions[] = new MemberFunction($entry['groep'], $entry['functie']);
        }

        return $functions;
    }

    /** An end date we cannot read counts as ended: no access is granted on a guess. */
    private function hasEnded(string $end): bool
    {
        try {
            return Carbon::parse($end)->endOfDay()->isPast();
        } catch (InvalidFormatException) {
            return true;
        }
    }
}
