<?php

namespace App\Auth;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Reads the members of the gouw and district groups from the Groepsadmin with an admin's token:
 * a stateless filter on the groups (POST /ledenlijst/filter/stateless, paged), then each member's
 * full record (GET /lid/{id}), because the list's functions column mixes codes and names and
 * carries no dates. Only the list's ids are used.
 */
class GroepsadminStaffDirectory implements StaffDirectory
{
    /** Required by the API but not in its spec; these are known to work. */
    private const COLUMNS = [
        'be.vvksm.groepsadmin.model.column.VoornaamColumn',
        'be.vvksm.groepsadmin.model.column.AchternaamColumn',
        'be.vvksm.groepsadmin.model.column.EmailColumn',
        'be.vvksm.groepsadmin.model.column.VVKSMFunktiesColumn',
        'be.vvksm.groepsadmin.model.column.VVKSMTakkenColumn',
        'be.vvksm.groepsadmin.model.column.VVKSMLeeftijdsTakkenColumn',
    ];

    private const BATCH = 10;

    public function __construct(private readonly string $baseUrl) {}

    public function staff(string $accessToken, array $groups): array
    {
        try {
            $staff = [];
            foreach (array_chunk($this->memberIds($accessToken, $groups), self::BATCH) as $ids) {
                $responses = Http::pool(fn (Pool $pool) => array_map(
                    fn (string $id) => $pool->as($id)->timeout(10)->withToken($accessToken)->acceptJson()->get($this->url('/lid/'.rawurlencode($id))),
                    $ids,
                ));

                foreach ($ids as $id) {
                    $staff[] = $this->member($responses[$id] ?? null);
                }
            }

            return $staff;
        } catch (MemberDirectoryUnavailable $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new MemberDirectoryUnavailable('The member list could not be read.', 0, $e);
        }
    }

    /**
     * The ids of every member the filter returns. The server picks the page size, so this pages
     * until totaal ids are in; an empty page before that means the list is incomplete.
     *
     * @param  list<string>  $groups
     * @return list<string>
     */
    private function memberIds(string $accessToken, array $groups): array
    {
        $filter = [
            'groepen' => $groups,
            'criteria' => ['groepen' => $groups, 'functies' => []],
            'kolommen' => self::COLUMNS,
            'sortering' => [],
        ];
        $ids = [];

        do {
            $page = Http::timeout(10)
                ->withToken($accessToken)
                ->acceptJson()
                ->post($this->url('/ledenlijst/filter/stateless?offset='.count($ids)), $filter)
                ->throw()
                ->json();

            if (! is_array($page) || ! is_array($page['leden'] ?? null) || ! is_int($page['totaal'] ?? null)) {
                throw new MemberDirectoryUnavailable('The member list is unreadable.');
            }

            if (($page['offset'] ?? count($ids)) !== count($ids)) {
                throw new MemberDirectoryUnavailable('The member list answered for another offset.');
            }

            foreach ($page['leden'] as $lid) {
                if (! is_array($lid) || ! is_string($lid['id'] ?? null) || $lid['id'] === '') {
                    throw new MemberDirectoryUnavailable('A member in the list has no id.');
                }
                $ids[] = $lid['id'];
            }

            if ($page['leden'] === [] && count($ids) < $page['totaal']) {
                throw new MemberDirectoryUnavailable('The member list ended before its total.');
            }
        } while (count($ids) < $page['totaal']);

        // Without a sort order pages may overlap; then someone else was never listed.
        $unique = array_values(array_unique($ids));
        if (count($unique) < $page['totaal']) {
            throw new MemberDirectoryUnavailable('The member list repeated members and missed others.');
        }

        return $unique;
    }

    private function member(mixed $response): StaffMember
    {
        if (! $response instanceof Response || ! $response->successful()) {
            throw new MemberDirectoryUnavailable('A member could not be read.');
        }

        $lid = $response->json();
        $first = is_array($lid) ? trim((string) ($lid['vgagegevens']['voornaam'] ?? '')) : '';
        $last = is_array($lid) ? trim((string) ($lid['vgagegevens']['achternaam'] ?? '')) : '';

        if ($first === '' || $last === '') {
            throw new MemberDirectoryUnavailable('A member has no name.');
        }

        return new StaffMember($first, $last, MemberFunctions::active($lid['functies'] ?? []));
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').$path;
    }
}
