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
        $user->functionLinks()->create(['group_number' => $group, 'function_code' => $function]);
    }

    public function test_it_returns_only_active_functions(): void
    {
        Http::fake(['*' => Http::response($this->profile())]);

        $functions = (new GroepsadminMemberDirectory('https://ga.test/rest-ga'))->functionsFor('token');

        $this->assertEquals([
            new MemberFunction('O3000P', 'GROEPSLEIDER'),
            new MemberFunction('O3001G', 'DISTRICTSCOMMISSARIS'),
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

    public function test_a_function_with_an_unreadable_end_date_grants_no_access(): void
    {
        Http::fake(['*' => Http::response(['functies' => [
            ['groep' => 'O3000P', 'functie' => 'GROEPSLEIDER', 'begin' => '2020-01-01', 'einde' => 'not a date'],
            ['groep' => 'O3001G', 'functie' => 'VGA', 'begin' => '2020-01-01'],
        ]])]);

        $functions = (new GroepsadminMemberDirectory('https://ga.test/rest-ga'))->functionsFor('token');

        $this->assertEquals([new MemberFunction('O3001G', 'VGA')], $functions);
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
        $this->link($a, 'O3000P', 'GROEPSLEIDER');
        $this->link($a, 'O3001G', 'DISTRICTSCOMMISSARIS');
        $other = User::factory()->create(['name' => 'A']);
        $this->link($other, 'O3000P', 'GROEPSLEIDER');

        $accounts = (new MemberAccess)->accountsFor([
            new MemberFunction('O3000P', 'GROEPSLEIDER'),
            new MemberFunction('O3001G', 'DISTRICTSCOMMISSARIS'),
        ]);

        $this->assertSame([$other->id, $a->id], $accounts->pluck('id')->all());
        $this->assertSame(0, (new MemberAccess)->accountsFor([])->count());
    }
}
