<?php

namespace Tests\Feature;

use App\Auth\GroepsadminMemberDirectory;
use App\Auth\MemberAccess;
use App\Auth\MemberDirectory;
use App\Auth\MemberDirectoryUnavailable;
use App\Auth\MemberFunction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MemberAccessTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function profile(): array
    {
        $json = str_replace('__YESTERDAY__', now()->subDay()->toIso8601String(), file_get_contents(base_path('tests/Fakes/groepsadmin-profiel.json')));

        return json_decode($json, true);
    }

    private function link(User $user, string $group, string $function): void
    {
        $user->forceFill(['group_number' => $group])->save();
        $user->functionLinks()->create(['function_name' => $function]);
    }

    public function test_it_returns_only_active_functions(): void
    {
        Http::fake(['*' => Http::response($this->profile())]);

        $functions = (new GroepsadminMemberDirectory('https://ga.test/rest-ga'))->functionsFor('token');

        $this->assertEquals([
            new MemberFunction('O3000P', 'Groepsleiding'),
            new MemberFunction('O3001G', 'Districtscommissaris'),
        ], $functions);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://ga.test/rest-ga/lid/profiel'
            && $request->hasHeader('Authorization', 'Bearer token'));
    }

    public function test_it_is_bound_to_the_configured_base_url(): void
    {
        config(['gouw.member_api.base_url' => 'https://ga.test/rest-ga']);
        Http::fake(['*' => Http::response($this->profile())]);

        $this->assertInstanceOf(GroepsadminMemberDirectory::class, app(MemberDirectory::class));
        app(MemberDirectory::class)->functionsFor('t');

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://ga.test/rest-ga/'));
    }

    public function test_it_throws_when_the_api_answers_with_an_error(): void
    {
        Http::fake(['*' => Http::response('', 503)]);

        $this->expectException(MemberDirectoryUnavailable::class);
        (new GroepsadminMemberDirectory('https://ga.test/rest-ga'))->functionsFor('token');
    }

    public function test_it_throws_when_the_connection_fails(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->expectException(MemberDirectoryUnavailable::class);
        (new GroepsadminMemberDirectory('https://ga.test/rest-ga'))->functionsFor('token');
    }

    public function test_only_functions_that_have_begun_and_not_ended_are_active(): void
    {
        $entry = fn (string $function, array $dates) => ['groep' => 'O3000P', 'functie' => 'uuid-'.$function, 'omschrijving' => $function] + $dates;
        Http::fake(['*' => Http::response(['functies' => [
            $entry('OPEN', ['begin' => now()->subYear()->toIso8601String()]),
            $entry('ENDS_LATER', ['begin' => now()->subYear()->toIso8601String(), 'einde' => now()->addHour()->toIso8601String()]),
            $entry('ENDED_AN_HOUR_AGO', ['begin' => now()->subYear()->toIso8601String(), 'einde' => now()->subHour()->toIso8601String()]),
            $entry('NOT_BEGUN', ['begin' => now()->addDay()->toIso8601String()]),
            $entry('NO_BEGIN', []),
            $entry('BAD_BEGIN', ['begin' => 'not a date']),
            $entry('BAD_END', ['begin' => now()->subYear()->toIso8601String(), 'einde' => 'not a date']),
        ]])]);

        $functions = (new GroepsadminMemberDirectory('https://ga.test/rest-ga'))->functionsFor('token');

        $this->assertEquals([
            new MemberFunction('O3000P', 'OPEN'),
            new MemberFunction('O3000P', 'ENDS_LATER'),
        ], $functions);
    }

    public function test_a_function_without_a_usable_name_is_skipped(): void
    {
        $begin = now()->subYear()->toIso8601String();
        Http::fake(['*' => Http::response(['functies' => [
            ['groep' => 'O3000P', 'functie' => 'uuid-1', 'code' => 'GRL', 'begin' => $begin],
            ['groep' => 'O3000P', 'functie' => 'uuid-2', 'omschrijving' => '', 'begin' => $begin],
            ['groep' => 'O3000P', 'functie' => 'uuid-3', 'omschrijving' => '  ', 'begin' => $begin],
            ['groep' => 'O3000P', 'functie' => 'uuid-4', 'omschrijving' => 5, 'begin' => $begin],
            ['groep' => 'O3000P', 'functie' => 'uuid-5', 'code' => 'GRL', 'omschrijving' => 'Groepsleiding', 'begin' => $begin],
        ]])]);

        $functions = (new GroepsadminMemberDirectory('https://ga.test/rest-ga'))->functionsFor('token');

        $this->assertEquals([new MemberFunction('O3000P', 'Groepsleiding')], $functions);
    }

    public function test_it_matches_team_accounts_by_group_and_function(): void
    {
        $a = User::factory()->create(['name' => 'A']);
        $this->link($a, 'O3000P', 'GROEPSLEIDER');
        $b = User::factory()->create(['name' => 'B']);
        $this->link($b, 'O3999X', 'GROEPSLEIDER');
        $local = User::factory()->create(['name' => 'C']);
        $this->link($local, 'O3000P', 'GROEPSLEIDER');
        DB::table('users')->where('id', $local->id)->update(['kind' => User::KIND_LOCAL]);

        $accounts = (new MemberAccess)->accountsFor([new MemberFunction('O3000P', 'GROEPSLEIDER')]);

        $this->assertSame([$a->id], $accounts->pluck('id')->all());
    }

    public function test_an_account_matched_by_two_functions_is_returned_once(): void
    {
        $a = User::factory()->create(['name' => 'B']);
        $this->link($a, 'O3000P', 'GRL');
        $a->functionLinks()->create(['function_name' => 'DC']);
        $other = User::factory()->create(['name' => 'A']);
        $this->link($other, 'O3000P', 'GRL');

        $accounts = (new MemberAccess)->accountsFor([
            new MemberFunction('O3000P', 'GRL'),
            new MemberFunction('O3000P', 'DC'),
        ]);

        $this->assertSame([$other->id, $a->id], $accounts->pluck('id')->all());
        $this->assertSame(0, (new MemberAccess)->accountsFor([])->count());
    }

    public function test_a_team_only_matches_functions_in_its_own_group(): void
    {
        $klaas = User::factory()->create(['name' => 'District Klaas']);
        $this->link($klaas, 'O3100D', 'DC');

        $this->assertCount(0, (new MemberAccess)->accountsFor([
            new MemberFunction('O3000P', 'DC'),
            new MemberFunction('O3100D', 'GRL'),
        ]));
    }

    public function test_names_from_the_member_api_match_regardless_of_case_and_spacing(): void
    {
        $team = User::factory()->create(['name' => 'Team']);
        $this->link($team, 'O3000P', 'Vrijwillig groepsadministrator');

        $accounts = (new MemberAccess)->accountsFor([new MemberFunction('o3000p', ' vrijwillig  GROEPSADMINISTRATOR ')]);

        $this->assertSame([$team->id], $accounts->pluck('id')->all());
    }

    public function test_a_function_code_no_longer_matches(): void
    {
        $team = User::factory()->create(['name' => 'Team']);
        $this->link($team, 'O3000P', 'Groepsleiding');

        $this->assertCount(0, (new MemberAccess)->accountsFor([new MemberFunction('O3000P', 'GRL')]));
    }
}
