<?php

namespace App\Auth;

use App\Models\AccountFunction;
use App\Models\User;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;

/**
 * The rules shared by logging in and by updating wie-is-wie: which Groepsadmin functions count,
 * and which team account they match.
 */
class MemberFunctions
{
    /**
     * The active functions in a Groepsadmin functies[] list (schema FunctieInstantie in
     * groepsadmin.yaml): groep, functie and begin are required, einde, code and omschrijving
     * optional, all dates are ISO 8601 date-times. A function is active when begin has passed
     * and einde is absent or still to come, compared as exact instants. Links match on
     * omschrijving, the function's name (e.g. "Groepsleiding"; functie is a UUID), so an entry
     * without a usable name is skipped. Anything unreadable is not active: no access is granted
     * on a guess.
     *
     * @return list<MemberFunction>
     */
    public static function active(mixed $functies): array
    {
        $functions = [];
        $now = now();

        foreach (is_array($functies) ? $functies : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['groep'] ?? null) || ! is_string($entry['omschrijving'] ?? null) || trim($entry['omschrijving']) === '') {
                continue;
            }

            $begin = self::instant($entry['begin'] ?? null);
            if ($begin === null || $begin->isAfter($now)) {
                continue;
            }

            $endValue = $entry['einde'] ?? null;
            if ($endValue !== null && $endValue !== '') {
                $end = self::instant($endValue);
                if ($end === null || ! $end->isAfter($now)) {
                    continue;
                }
            }

            $functions[] = new MemberFunction($entry['groep'], $entry['omschrijving']);
        }

        return $functions;
    }

    /**
     * Whether one of these functions is one of the team's function names in the team's group
     * (group case-insensitive, names compared by AccountFunction::matchKey). Expects the team's
     * functionLinks to be loaded.
     *
     * @param  list<MemberFunction>  $functions
     */
    public static function holdsTeamFunction(array $functions, User $team): bool
    {
        $group = strtoupper((string) $team->group_number);
        $names = $team->functionLinks
            ->mapWithKeys(fn (AccountFunction $link) => [AccountFunction::matchKey($link->function_name) => true]);

        foreach ($functions as $function) {
            if (strtoupper($function->group) === $group && $names->has(AccountFunction::matchKey($function->function))) {
                return true;
            }
        }

        return false;
    }

    private static function instant(mixed $value): ?Carbon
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
