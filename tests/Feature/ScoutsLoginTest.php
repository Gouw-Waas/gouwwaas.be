<?php

namespace Tests\Feature;

use App\Auth\MemberDirectory;
use App\Auth\MemberDirectoryUnavailable;
use App\Auth\MemberFunction;
use App\Auth\MemberSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class ScoutsLoginTest extends TestCase
{
    use RefreshDatabase;

    private function teamAccount(string $name, string $function = 'GROEPSLEIDER', string $group = 'O3000P'): User
    {
        $user = User::factory()->create(['name' => $name, 'group_number' => $group]);
        $user->functionLinks()->create(['function_name' => $function]);

        return $user;
    }

    /** @param list<MemberFunction>|MemberDirectoryUnavailable $functions */
    private function fakeKeycloak(array|MemberDirectoryUnavailable $functions, string $name = 'Sam Scout', ?string $email = 'sam@example.com'): void
    {
        $member = (new SocialiteUser)->map(['name' => $name, 'email' => $email]);
        $member->token = 'access-token';
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($member);
        $provider->shouldReceive('redirect')->andReturn(redirect()->away('https://keycloak.test/auth'));
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

        $this->app->bind(MemberDirectory::class, fn () => new class($functions) implements MemberDirectory
        {
            /** @param list<MemberFunction>|MemberDirectoryUnavailable $functions */
            public function __construct(private array|MemberDirectoryUnavailable $functions) {}

            public function functionsFor(string $accessToken): array
            {
                if ($this->functions instanceof MemberDirectoryUnavailable) {
                    throw $this->functions;
                }

                return $this->functions;
            }
        });
    }

    public function test_login_page_offers_the_scouts_login(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Inloggen via de Groepsadmin')
            ->assertSee('images/groepsadmin-logo.jpg', false)
            ->assertSee(route('login.scouts'), false);
    }

    public function test_member_with_one_matching_account_is_logged_in_as_it(): void
    {
        $team = $this->teamAccount('Groepsleiding Waas');
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER')]);
        $users = User::count();

        $response = $this->get('/login/scouts/callback');

        $response->assertRedirect(route('home'));
        $response->assertCookieMissing(auth()->getRecallerName());
        $this->assertAuthenticatedAs($team);
        $this->assertSame('Sam Scout', session('member.name'));
        $this->assertSame($users, User::count());
    }

    public function test_member_with_several_accounts_starts_on_the_first_by_name_and_can_switch(): void
    {
        $b = $this->teamAccount('Account B', 'DISTRICTSCOMMISSARIS', 'O3001G');
        $a = $this->teamAccount('Account A');
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER'), new MemberFunction('O3001G', 'DISTRICTSCOMMISSARIS')]);

        $this->get('/login/scouts/callback')->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($a);

        $this->get('/')->assertOk()->assertSee('Account B');
        $this->post('/account-kiezen', ['account' => $b->id])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($b);
    }

    public function test_the_account_choice_page_is_gone(): void
    {
        $this->get('/account-kiezen')->assertStatus(405);
    }

    public function test_member_can_switch_between_their_accounts(): void
    {
        $a = $this->teamAccount('Account A');
        $b = $this->teamAccount('Account B', 'DISTRICTSCOMMISSARIS', 'O3001G');
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER'), new MemberFunction('O3001G', 'DISTRICTSCOMMISSARIS')]);
        $this->get('/login/scouts/callback');
        $this->post('/account-kiezen', ['account' => $a->id]);
        $sessionId = session()->getId();

        $this->post('/account-kiezen', ['account' => $b->id]);

        $this->assertAuthenticatedAs($b);
        $this->assertNotSame($sessionId, session()->getId());
    }

    public function test_switching_to_an_account_outside_the_list_is_refused(): void
    {
        $a = $this->teamAccount('Account A');
        $admin = User::factory()->admin()->create();
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER')]);
        $this->get('/login/scouts/callback');

        $this->post('/account-kiezen', ['account' => $admin->id])->assertForbidden();

        $this->assertAuthenticatedAs($a);
    }

    public function test_member_without_matching_functions_becomes_a_guest(): void
    {
        $this->teamAccount('Account A');
        $this->fakeKeycloak([new MemberFunction('X9999Z', 'LID')], 'Sam Scout', 'sam@example.com');

        $this->get('/login/scouts/callback')->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertTrue(MemberSession::isGuest(session()->driver()));
        $this->assertSame('Sam Scout', MemberSession::name(session()->driver()));
        $this->assertSame('sam@example.com', MemberSession::email(session()->driver()));
    }

    public function test_a_guest_is_sent_home_even_when_an_admin_page_was_intended(): void
    {
        $this->get('/activiteiten/nieuw')->assertRedirect('/login');
        $this->fakeKeycloak([new MemberFunction('X9999Z', 'LID')]);

        $this->get('/login/scouts/callback')->assertRedirect(route('home'));
        $this->assertNull(session('url.intended'));
    }

    public function test_logging_in_from_the_header_returns_to_the_page_you_were_on(): void
    {
        $team = $this->teamAccount('Groepsleiding Waas');
        $this->get('/districten')->assertOk();
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER')]);

        $this->get('/login/scouts')->assertRedirect();
        $this->get('/login/scouts/callback')->assertRedirect(url('/districten'));

        $this->assertAuthenticatedAs($team);
    }

    public function test_logging_in_through_the_login_page_returns_to_the_page_before_it(): void
    {
        $this->teamAccount('Groepsleiding Waas');
        $this->get('/wie-is-wie')->assertOk();
        $this->get('/login')->assertOk();
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER')]);

        $this->get('/login/scouts')->assertRedirect();
        $this->get('/login/scouts/callback')->assertRedirect(url('/wie-is-wie'));
    }

    public function test_a_password_login_returns_to_the_page_before_the_login_page(): void
    {
        $user = User::factory()->local()->create();
        $this->get('/activiteiten')->assertOk();
        $this->get('/login')->assertOk();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(url('/activiteiten'));
    }

    public function test_a_guest_returns_to_the_public_page_they_were_on(): void
    {
        $this->get('/districten')->assertOk();
        $this->fakeKeycloak([new MemberFunction('X9999Z', 'LID')]);

        $this->get('/login/scouts')->assertRedirect();
        $this->get('/login/scouts/callback')->assertRedirect(url('/districten'));

        $this->assertTrue(MemberSession::isGuest(session()->driver()));
        $this->assertNull(session('url.intended'));
    }

    public function test_a_logged_in_team_member_who_lost_their_function_becomes_a_guest(): void
    {
        $a = $this->teamAccount('Account A');
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER')]);
        $this->get('/login/scouts/callback');
        $this->assertAuthenticatedAs($a);

        $a->functionLinks()->delete();
        $this->get('/login/scouts/callback')->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertTrue(MemberSession::isGuest(session()->driver()));
    }

    public function test_a_guest_who_now_matches_a_team_is_logged_in_as_it(): void
    {
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER')]);
        $this->get('/login/scouts/callback');
        $this->assertTrue(MemberSession::isGuest(session()->driver()));

        $a = $this->teamAccount('Account A');
        $this->get('/login/scouts/callback');

        $this->assertAuthenticatedAs($a);
        $this->assertFalse(MemberSession::isGuest(session()->driver()));
    }

    public function test_a_logged_in_password_admin_without_matching_functions_keeps_their_account(): void
    {
        $admin = User::factory()->local()->create();
        $this->fakeKeycloak([new MemberFunction('X9999Z', 'LID')]);

        $this->actingAs($admin)->get('/login/scouts/callback')
            ->assertRedirect(route('home'))
            ->assertSessionHas('status');

        $this->assertAuthenticatedAs($admin);
        $this->assertFalse(MemberSession::isMember(session()->driver()));
    }

    public function test_member_api_failure_refuses_login(): void
    {
        $this->fakeKeycloak(new MemberDirectoryUnavailable('down'));

        $this->get('/login/scouts/callback')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['scouts' => 'We konden je functies niet ophalen bij de Groepsadmin. Probeer het later opnieuw.']);

        $this->assertGuest();
    }

    public function test_cancelled_or_invalid_keycloak_login_returns_to_login(): void
    {
        $message = 'Inloggen via de Groepsadmin is niet gelukt. Probeer het opnieuw.';

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);
        $this->get('/login/scouts/callback?state=x&code=y')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['scouts' => $message]);

        $this->get('/login/scouts/callback?error=access_denied')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['scouts' => $message]);

        $this->assertGuest();
    }

    public function test_password_users_cannot_switch_accounts(): void
    {
        $user = User::factory()->local()->create();
        $other = User::factory()->create();

        $this->actingAs($user)
            ->post('/account-kiezen', ['account' => $other->id])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_member_session_keeps_the_preferred_account_apart_and_knows_when_it_is_stale(): void
    {
        $session = app('session.store');

        MemberSession::rememberCurrentAccount($session, 7);
        MemberSession::start($session, 'Sam', [7, 8]);
        $this->assertFalse(MemberSession::isStale($session));
        $this->assertSame(7, MemberSession::pullPreferredAccount($session));
        $this->assertNull(MemberSession::pullPreferredAccount($session));

        $this->travel(config('gouw.member_access_max_age') + 1)->minutes();
        $this->assertTrue(MemberSession::isStale($session));
    }

    public function test_an_unexpected_keycloak_failure_is_reported_and_refused(): void
    {
        Exceptions::fake();
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andThrow(new \RuntimeException('invalid_client'));
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

        $this->get('/login/scouts/callback?state=x&code=y')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['scouts' => 'Inloggen via de Groepsadmin is niet gelukt. Probeer het opnieuw.']);

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'invalid_client');
    }

    public function test_a_stale_member_session_cannot_choose_an_account(): void
    {
        $a = $this->teamAccount('Account A');
        $b = $this->teamAccount('Account B', 'DISTRICTSCOMMISSARIS', 'O3001G');
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER'), new MemberFunction('O3001G', 'DISTRICTSCOMMISSARIS')]);
        $this->get('/login/scouts/callback');
        $this->travel(config('gouw.member_access_max_age') + 1)->minutes();

        $this->post('/account-kiezen', ['account' => $b->id])->assertRedirect(route('login.scouts'));

        $this->assertAuthenticatedAs($a);
    }

    public function test_a_refused_login_by_a_logged_in_password_admin_keeps_the_message_on_the_home_page(): void
    {
        $admin = User::factory()->local()->create();

        $this->actingAs($admin)->get('/login/scouts/callback?error=access_denied')
            ->assertRedirect(route('home'))
            ->assertSessionHas('status', 'Inloggen via de Groepsadmin is niet gelukt. Probeer het opnieuw.');

        $this->assertAuthenticatedAs($admin);
        $this->followingRedirects()->actingAs($admin)->get('/login/scouts/callback?error=access_denied')
            ->assertSee('Inloggen via de Groepsadmin is niet gelukt.');
    }

    public function test_a_refused_relogin_leaves_no_member_state_and_logs_out(): void
    {
        $a = $this->teamAccount('Account A');
        $this->fakeKeycloak([new MemberFunction('O3000P', 'GROEPSLEIDER')]);
        $this->get('/login/scouts/callback');
        $this->assertAuthenticatedAs($a);

        $this->fakeKeycloak(new MemberDirectoryUnavailable('down'));
        $this->get('/login/scouts/callback')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertNull(session('member'));
        $this->post('/account-kiezen', ['account' => $a->id])->assertRedirect(route('home'));
        $this->assertGuest();
    }
}
