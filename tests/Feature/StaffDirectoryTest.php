<?php

namespace Tests\Feature;

use App\Auth\GroepsadminStaffDirectory;
use App\Auth\MemberDirectoryUnavailable;
use App\Auth\MemberFunction;
use App\Auth\StaffDirectory;
use App\Auth\StaffMember;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StaffDirectoryTest extends TestCase
{
    private const BASE = 'https://ga.test/rest-ga';

    private const COLUMNS = [
        'be.vvksm.groepsadmin.model.column.VoornaamColumn',
        'be.vvksm.groepsadmin.model.column.AchternaamColumn',
        'be.vvksm.groepsadmin.model.column.EmailColumn',
        'be.vvksm.groepsadmin.model.column.VVKSMFunktiesColumn',
        'be.vvksm.groepsadmin.model.column.VVKSMTakkenColumn',
        'be.vvksm.groepsadmin.model.column.VVKSMLeeftijdsTakkenColumn',
    ];

    /** @return array<string, mixed> */
    private function lid(string $id, string $first, string $last): array
    {
        $json = str_replace(
            ['__ID__', '__FIRST__', '__LAST__', '__YESTERDAY__'],
            [$id, $first, $last, now()->subDay()->toIso8601String()],
            file_get_contents(base_path('tests/Fakes/groepsadmin-lid.json')),
        );

        return json_decode($json, true);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, mixed>
     */
    private function page(array $ids, int $offset, int $total): array
    {
        return ['leden' => array_map(fn ($id) => ['id' => $id, 'waarden' => ['x' => 'DC, GRL']], $ids), 'aantal' => count($ids), 'offset' => $offset, 'totaal' => $total];
    }

    /** @return list<StaffMember> */
    private function staff(): array
    {
        return (new GroepsadminStaffDirectory(self::BASE))->staff('token', ['O3000P', 'O3100D']);
    }

    public function test_it_posts_the_stateless_filter_with_the_groups_and_columns(): void
    {
        Http::fake([
            self::BASE.'/ledenlijst/*' => Http::response($this->page(['a'], 0, 1)),
            self::BASE.'/lid/a' => Http::response($this->lid('a', 'Jan', 'Peeters')),
        ]);

        $this->staff();

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && $request->url() === self::BASE.'/ledenlijst/filter/stateless?offset=0'
                && $request->hasHeader('Authorization', 'Bearer token')
                && $request['groepen'] === ['O3000P', 'O3100D']
                && $request['criteria']['groepen'] === ['O3000P', 'O3100D']
                && $request['criteria']['functies'] === []
                && $request['sortering'] === []
                && $request['kolommen'] === self::COLUMNS;
        });
    }

    public function test_it_pages_until_totaal_and_fetches_every_profile(): void
    {
        Http::fake([
            self::BASE.'/ledenlijst/filter/stateless?offset=0' => Http::response($this->page(['a', 'b'], 0, 3)),
            self::BASE.'/ledenlijst/filter/stateless?offset=2' => Http::response($this->page(['c'], 2, 3)),
            self::BASE.'/lid/a' => Http::response($this->lid('a', 'Jan', 'Peeters')),
            self::BASE.'/lid/b' => Http::response($this->lid('b', ' An ', 'Janssens')),
            self::BASE.'/lid/c' => Http::response($this->lid('c', 'Mia', 'Maes')),
        ]);

        $staff = $this->staff();

        $dc = [new MemberFunction('O3100D', 'Districtscommissaris')];
        $this->assertEquals([
            new StaffMember('Jan', 'Peeters', $dc),
            new StaffMember('An', 'Janssens', $dc),
            new StaffMember('Mia', 'Maes', $dc),
        ], $staff);
        Http::assertSentCount(5);
        Http::assertSent(fn (Request $request) => $request->url() === self::BASE.'/lid/b' && $request->hasHeader('Authorization', 'Bearer token'));
    }

    public function test_an_empty_page_before_totaal_fails(): void
    {
        Http::fake([self::BASE.'/ledenlijst/*' => Http::response($this->page([], 0, 5))]);

        $this->expectException(MemberDirectoryUnavailable::class);
        $this->staff();
    }

    public function test_one_failing_profile_fails_everything(): void
    {
        Http::fake([
            self::BASE.'/ledenlijst/*' => Http::response($this->page(['a', 'b'], 0, 2)),
            self::BASE.'/lid/a' => Http::response($this->lid('a', 'Jan', 'Peeters')),
            self::BASE.'/lid/b' => Http::response(['boodschap' => 'Geen leesrechten'], 403),
        ]);

        $this->expectException(MemberDirectoryUnavailable::class);
        $this->staff();
    }

    public function test_a_list_error_fails(): void
    {
        Http::fake([self::BASE.'/*' => Http::response('oops', 500)]);

        $this->expectException(MemberDirectoryUnavailable::class);
        $this->staff();
    }

    public function test_a_connection_failure_fails(): void
    {
        Http::fake([self::BASE.'/*' => Http::failedConnection()]);

        $this->expectException(MemberDirectoryUnavailable::class);
        $this->staff();
    }

    public function test_an_unreadable_list_fails(): void
    {
        Http::fake([self::BASE.'/*' => Http::response('<html>login</html>', 200)]);

        $this->expectException(MemberDirectoryUnavailable::class);
        $this->staff();
    }

    public function test_a_profile_without_names_fails(): void
    {
        $lid = $this->lid('a', '', 'Peeters');
        Http::fake([
            self::BASE.'/ledenlijst/*' => Http::response($this->page(['a'], 0, 1)),
            self::BASE.'/lid/a' => Http::response($lid),
        ]);

        $this->expectException(MemberDirectoryUnavailable::class);
        $this->staff();
    }

    public function test_it_is_bound_to_the_configured_base_url(): void
    {
        config(['gouw.member_api.base_url' => self::BASE]);
        Http::fake([self::BASE.'/ledenlijst/*' => Http::response($this->page([], 0, 0))]);

        $this->assertInstanceOf(GroepsadminStaffDirectory::class, app(StaffDirectory::class));
        $this->assertSame([], app(StaffDirectory::class)->staff('t', ['O3000P']));
    }

    public function test_overlapping_pages_that_miss_members_fail(): void
    {
        Http::fake([
            self::BASE.'/ledenlijst/filter/stateless?offset=0' => Http::response($this->page(['a', 'b'], 0, 3)),
            self::BASE.'/ledenlijst/filter/stateless?offset=2' => Http::response($this->page(['b'], 2, 3)),
            self::BASE.'/lid/*' => Http::response($this->lid('a', 'Jan', 'Peeters')),
        ]);

        $this->expectException(MemberDirectoryUnavailable::class);
        $this->staff();
    }

    public function test_a_page_at_another_offset_fails(): void
    {
        Http::fake([
            self::BASE.'/ledenlijst/filter/stateless?offset=0' => Http::response($this->page(['a'], 0, 2)),
            self::BASE.'/ledenlijst/filter/stateless?offset=1' => Http::response($this->page(['b'], 0, 2)),
            self::BASE.'/lid/*' => Http::response($this->lid('a', 'Jan', 'Peeters')),
        ]);

        $this->expectException(MemberDirectoryUnavailable::class);
        $this->staff();
    }
}
