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
     * The one place that knows the shape of the profile: GET /lid/profiel, schema Lid, whose
     * functies[] are FunctieInstantie (groepsadmin.yaml): groep, functie and begin are
     * required, einde, code and omschrijving optional, all dates are ISO 8601 date-times. A
     * function is active when begin has passed and einde is absent or still to come, compared as
     * exact instants. Links match on omschrijving, the function's name (e.g. "Groepsleiding";
     * functie is a UUID), so an entry without a usable name is skipped. Anything unreadable is
     * not active: no access is granted on a guess.
     *
     * @param  array<string, mixed>  $profile
     * @return list<MemberFunction>
     */
    private function activeFunctions(array $profile): array
    {
        $functions = [];
        $now = now();

        foreach ($profile['functies'] ?? [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['groep'] ?? null) || ! is_string($entry['omschrijving'] ?? null) || trim($entry['omschrijving']) === '') {
                continue;
            }

            $begin = $this->instant($entry['begin'] ?? null);
            if ($begin === null || $begin->isAfter($now)) {
                continue;
            }

            $endValue = $entry['einde'] ?? null;
            if ($endValue !== null && $endValue !== '') {
                $end = $this->instant($endValue);
                if ($end === null || ! $end->isAfter($now)) {
                    continue;
                }
            }

            $functions[] = new MemberFunction($entry['groep'], $entry['omschrijving']);
        }

        return $functions;
    }

    private function instant(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
