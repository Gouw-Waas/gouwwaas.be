<?php

namespace App\Support;

use App\Auth\MemberFunctions;
use App\Auth\StaffMember;
use App\Models\AccountFunction;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What "Bijwerken vanuit Groepsadmin" proposes: for every wie-is-wie entry linked to a team, the
 * staff holding one of the team's functions in its group should be its people. People are matched
 * by name only (AccountFunction::matchKey), so photos, totems and titles of people who stay are
 * kept. The result holds names and ids only, so it can wait in the session for the admin.
 *
 * @phpstan-type Entry array{role_id: int, title: string, team: string, add: list<array{first_name: string, last_name: string}>, remove: list<array{id: int, name: string}>, unchanged: int}
 * @phpstan-type Proposal array{entries: list<Entry>, skipped: list<array{title: string, reason: string}>}
 */
class RoleSyncProposal
{
    /**
     * @param  Collection<int, Role>  $roles  in page order, with members and user.functionLinks loaded
     * @param  list<StaffMember>  $staff
     * @param  list<string>  $fetchedGroups  the group numbers the staff was fetched for
     * @return Proposal
     */
    public static function build(Collection $roles, array $staff, array $fetchedGroups): array
    {
        $fetched = array_map('strtoupper', $fetchedGroups);
        // A group nobody came back for was not visible to the token (or not covered by the
        // filter): proposing to empty its entries would be a guess.
        $seen = [];
        foreach ($staff as $person) {
            foreach ($person->functions as $function) {
                $seen[strtoupper($function->group)] = true;
            }
        }
        $entries = [];
        $skipped = [];

        foreach ($roles->filter->isListed() as $role) {
            $team = $role->user;
            $reason = match (true) {
                $team === null => 'niet gekoppeld',
                ! $team->isTeam() => 'gekoppeld aan een gebruiker',
                ! in_array(strtoupper((string) $team->group_number), $fetched, true) => 'groep niet opgehaald',
                ! isset($seen[strtoupper((string) $team->group_number)]) => 'niemand gevonden in deze groep',
                default => null,
            };

            if ($team === null || $reason !== null) {
                $skipped[] = ['title' => $role->title, 'reason' => $reason];

                continue;
            }

            $entries[] = self::entry($role, $team, $staff);
        }

        return ['entries' => $entries, 'skipped' => $skipped];
    }

    /**
     * @param  list<StaffMember>  $staff
     * @return Entry
     */
    private static function entry(Role $role, User $team, array $staff): array
    {
        $wanted = [];
        foreach ($staff as $person) {
            if (MemberFunctions::holdsTeamFunction($person->functions, $team)) {
                $wanted[self::key($person->firstName, $person->lastName)] ??= $person;
            }
        }

        $present = [];
        $remove = [];
        $unchanged = 0;
        foreach ($role->members as $member) {
            $key = self::key($member->first_name, $member->last_name);
            $present[$key] = true;

            if (isset($wanted[$key])) {
                $unchanged++;
            } else {
                $remove[] = ['id' => $member->id, 'name' => $member->fullName()];
            }
        }

        $add = [];
        foreach ($wanted as $key => $person) {
            if (! isset($present[$key])) {
                $add[] = ['first_name' => AccountFunction::tidy($person->firstName), 'last_name' => AccountFunction::tidy($person->lastName)];
            }
        }

        return ['role_id' => $role->id, 'title' => $role->title, 'team' => $team->name, 'add' => $add, 'remove' => $remove, 'unchanged' => $unchanged];
    }

    /** What a person is matched on: first and last name, tidied and in lower case. */
    public static function key(string $first, string $last): string
    {
        return AccountFunction::matchKey($first.' '.$last);
    }
}
