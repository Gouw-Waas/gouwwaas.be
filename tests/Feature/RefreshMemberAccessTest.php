<?php

namespace Tests\Feature;

use App\Auth\MemberDirectory;
use App\Auth\MemberFunction;
use App\Auth\MemberSession;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class RefreshMemberAccessTest extends TestCase
{
    use RefreshDatabase;

    private function teamAccount(string $name, string $function, string $group): User
    {
        $user = User::factory()->create(['name' => $name, 'group_number' => $group]);
        $user->functionLinks()->create(['function_name' => $function]);

        return $user;
    }

    /** @param list<MemberFunction> $functions */
    private function fakeKeycloak(array $functions): void
    {
        $member = (new SocialiteUser)->map(['name' => 'Sam Scout']);
        $member->token = 'access-token';
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($member);
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

        $this->app->bind(MemberDirectory::class, fn () => new class($functions) implements MemberDirectory
        {
            /** @param list<MemberFunction> $functions */
            public function __construct(private array $functions) {}

            public function functionsFor(string $accessToken): array
            {
                return $this->functions;
            }
        });
    }

    /**
     * Logs in as B, a member with accounts A and B, then lets the check go stale.
     *
     * @return array{User, User}
     */
    private function staleMemberOnB(): array
    {
        $a = $this->teamAccount('Account A', 'GROEPSLEIDER', 'O3000P');
        $b = $this->teamAccount('Account B', 'DISTRICTSCOMMISSARIS', 'O3001G');
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER'), new MemberFunction('O3001G', 'DISTRICTSCOMMISSARIS')]);
        $this->get('/login/scouts/callback');
        $this->post('/account-kiezen', ['account' => $b->id]);
        $this->assertAuthenticatedAs($b);
        $this->travel(config('gouw.member_access_max_age') + 1)->minutes();

        return [$a, $b];
    }

    public function test_a_stale_member_session_is_sent_back_through_keycloak_on_a_page_visit(): void
    {
        $this->staleMemberOnB();

        $this->get('/profiel')->assertRedirect(route('login.scouts'));

        $this->assertGuest();
        $this->assertSame(url('/profiel'), session('url.intended'));
    }

    public function test_after_the_recheck_the_member_returns_to_the_same_account(): void
    {
        [, $b] = $this->staleMemberOnB();

        $this->get('/profiel')->assertRedirect(route('login.scouts'));
        $this->get('/login/scouts/callback')->assertRedirect(url('/profiel'));

        $this->assertAuthenticatedAs($b);
    }

    public function test_a_recheck_that_no_longer_matches_the_account_offers_the_others(): void
    {
        $this->staleMemberOnB();
        $c = $this->teamAccount('Account C', 'GROEPSLEIDER', 'O3002P');
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER'), new MemberFunction('O3002P', 'GROEPSLEIDER')]);

        $this->get('/profiel')->assertRedirect(route('login.scouts'));
        $this->get('/login/scouts/callback')->assertRedirect(route('profiel'));
        $this->assertAuthenticatedAs(User::where('name', 'Account A')->firstOrFail());
        $this->get('/profiel')->assertOk()->assertSee($c->name)->assertDontSee('Account B');
    }

    public function test_a_recheck_that_matches_nothing_leaves_a_guest(): void
    {
        $this->staleMemberOnB();
        $this->fakeKeycloak([new MemberFunction('X9999Z', 'LID')]);

        $this->get('/profiel')->assertRedirect(route('login.scouts'));
        $this->get('/login/scouts/callback')->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertTrue(MemberSession::isGuest(session()->driver()));
    }

    public function test_form_submissions_are_not_interrupted(): void
    {
        [, $b] = $this->staleMemberOnB();
        $activity = Activity::factory()->create(['user_id' => $b->id]);

        $this->put("/activiteiten/{$activity->slug}", [
            'title' => 'Herfstontmoeting',
            'description' => 'Eerste alinea.',
            'location' => 'Gouwhuis Karree',
            'starts_at' => now()->addMonth()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addMonth()->addHours(4)->format('Y-m-d\TH:i'),
            'registration_deadline' => now()->addWeeks(3)->format('Y-m-d\TH:i'),
            'price' => '12,50',
            'fields' => [['label' => 'Groep', 'type' => 'text', 'required' => '1']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Herfstontmoeting', $activity->fresh()->title);
        $this->assertAuthenticatedAs($b);
    }

    public function test_fresh_sessions_and_password_logins_are_left_alone(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->travel(config('gouw.member_access_max_age') + 1)->minutes();

        $this->get('/profiel')->assertOk();

        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_password_login_after_a_stale_member_session_is_left_alone(): void
    {
        [$a] = $this->staleMemberOnB();
        $this->get('/profiel')->assertRedirect(route('login.scouts'));
        $admin = User::factory()->local()->create(['email' => 'admin@example.test']);

        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'password']);

        $this->assertAuthenticatedAs($admin);
        $this->assertNull(session('member'));
        $this->get('/profiel')->assertOk();
        $this->assertAuthenticatedAs($admin);
        $this->post('/account-kiezen', ['account' => $a->id])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_the_stale_check_only_applies_to_accounts_from_the_member_list(): void
    {
        $this->staleMemberOnB();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/profiel')->assertOk();

        $this->assertAuthenticatedAs($admin);
    }
}
