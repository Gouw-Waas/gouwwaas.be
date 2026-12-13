<?php

namespace Tests\Feature;

use App\Auth\MemberDirectoryUnavailable;
use App\Auth\MemberFunction;
use App\Auth\StaffDirectory;
use App\Auth\StaffMember;
use App\Models\District;
use App\Models\Organisation;
use App\Models\Role;
use App\Models\RoleMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Tests\TestCase;

class RoleSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Role $role;

    /** @var \ArrayObject<int, array{token: string, groups: list<string>}> */
    private \ArrayObject $staffCalls;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->staffCalls = new \ArrayObject;
        Role::query()->delete(); // the migrations seed some adjuncten

        $this->admin = User::factory()->create(['name' => 'Gouwbureau', 'kind' => User::KIND_TEAM, 'group_number' => 'O3000P', 'is_admin' => true]);
        $this->admin->functionLinks()->create(['function_name' => 'Gouwcommissaris']);

        $dc = User::factory()->create(['name' => 'DC Noord', 'kind' => User::KIND_TEAM, 'group_number' => District::query()->value('code')]);
        $dc->functionLinks()->create(['function_name' => 'Districtscommissaris']);

        $this->role = Role::create(['category' => Role::ADJUNCT, 'key' => 'noord', 'title' => 'District Noord', 'position' => 0]);
        $this->role->forceFill(['user_id' => $dc->id])->save();
        $this->role->members()->create(['first_name' => 'An', 'last_name' => 'Janssens', 'position' => 0, 'photo_path' => 'wie-is-wie/an.png']);
        $this->role->members()->create(['first_name' => 'Piet', 'last_name' => 'Peeters', 'totem' => 'Bever', 'title' => 'DC', 'position' => 1]);
        Storage::disk('public')->put('wie-is-wie/an.png', 'png');
    }

    private function beAdminMember(?User $account = null, string $name = 'Sam Scout'): void
    {
        $account ??= $this->admin;
        $this->actingAs($account)->withSession(['member' => [
            'name' => $name,
            'email' => 'sam@example.com',
            'accounts' => [$account->id],
            'checked_at' => now()->timestamp,
        ]]);
    }

    /** @param list<StaffMember>|MemberDirectoryUnavailable $staff */
    private function fakeStaff(array|MemberDirectoryUnavailable $staff): void
    {
        $calls = $this->staffCalls;
        $this->app->bind(StaffDirectory::class, fn () => new class($staff, $calls) implements StaffDirectory
        {
            /**
             * @param  list<StaffMember>|MemberDirectoryUnavailable  $staff
             * @param  \ArrayObject<int, array{token: string, groups: list<string>}>  $calls
             */
            public function __construct(private array|MemberDirectoryUnavailable $staff, private \ArrayObject $calls) {}

            public function staff(string $accessToken, array $groups): array
            {
                $this->calls[] = ['token' => $accessToken, 'groups' => $groups];
                if ($this->staff instanceof MemberDirectoryUnavailable) {
                    throw $this->staff;
                }

                return $this->staff;
            }
        });
    }

    private function fakeKeycloakReturn(string $name = 'Sam Scout', ?\Throwable $failure = null): void
    {
        $member = (new SocialiteUser)->map(['name' => $name, 'email' => 'sam@example.com']);
        $member->token = 'access-token';
        $provider = Mockery::mock();
        $failure
            ? $provider->shouldReceive('user')->andThrow($failure)
            : $provider->shouldReceive('user')->andReturn($member);
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);
    }

    private function dc(string $first, string $last): StaffMember
    {
        return new StaffMember($first, $last, [new MemberFunction((string) District::query()->value('code'), 'Districtscommissaris')]);
    }

    private function fetchProposal(): void
    {
        $this->fakeStaff([$this->dc('Jan', 'Peeters'), $this->dc('Piet', 'Peeters')]);
        $this->fakeKeycloakReturn();
        $this->beAdminMember();
        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])
            ->get('/login/scouts/callback')
            ->assertRedirect(route('wie-is-wie.sync.review'));
    }

    public function test_button_only_for_admin_members(): void
    {
        $this->beAdminMember();
        $this->get('/wie-is-wie')->assertSee('Bijwerken vanuit Groepsadmin');
    }

    public function test_no_button_or_access_for_a_fallback_admin(): void
    {
        $this->actingAs(User::factory()->create(['kind' => User::KIND_LOCAL, 'is_admin' => true]));

        $this->get('/wie-is-wie')->assertDontSee('Bijwerken vanuit Groepsadmin');
        $this->get('/wie-is-wie/groepsadmin')->assertForbidden();
    }

    public function test_no_button_or_access_for_a_member_who_is_not_admin(): void
    {
        $this->beAdminMember(User::factory()->create(['kind' => User::KIND_TEAM, 'group_number' => 'O3000P']));

        $this->get('/wie-is-wie')->assertDontSee('Bijwerken vanuit Groepsadmin');
        $this->get('/wie-is-wie/groepsadmin')->assertForbidden();
    }

    public function test_start_sets_the_flag_and_goes_to_keycloak(): void
    {
        $provider = Mockery::mock();
        $provider->shouldReceive('redirect')->andReturn(new RedirectResponse('https://keycloak.test/auth'));
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);
        $this->beAdminMember();

        $this->get('/wie-is-wie/groepsadmin')->assertRedirect('https://keycloak.test/auth');
        $this->assertSame('Sam Scout', session('wie_is_wie_sync'));
    }

    public function test_callback_stores_the_proposal_and_shows_it(): void
    {
        $this->fetchProposal();

        $organisation = Organisation::current()->code;
        $this->assertSame([['token' => 'access-token', 'groups' => [$organisation, ...District::ordered()->pluck('code')->all()]]], $this->staffCalls->getArrayCopy());
        $this->assertAuthenticatedAs($this->admin);
        $this->assertNull(session('wie_is_wie_sync'));
        $this->assertStringNotContainsString('access-token', serialize(session()->all()));

        $an = $this->role->members()->where('first_name', 'An')->value('id');
        $this->get('/wie-is-wie/groepsadmin/voorstel')
            ->assertOk()
            ->assertSee('District Noord')
            ->assertSee('DC Noord')
            ->assertSee('Jan Peeters')
            ->assertSee('An Janssens')
            ->assertSee('name="add[]" value="'.$this->role->id.':0" checked', false)
            ->assertSee('name="remove[]" value="'.$an.'" checked', false);
    }

    public function test_review_says_when_everything_is_up_to_date(): void
    {
        $this->fakeStaff([$this->dc('An', 'Janssens'), $this->dc('Piet', 'Peeters')]);
        $this->fakeKeycloakReturn();
        $this->beAdminMember();
        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])->get('/login/scouts/callback');

        $this->get('/wie-is-wie/groepsadmin/voorstel')->assertSee('Alles is al up-to-date.')->assertDontSee('Toepassen');
    }

    public function test_fetch_failure_changes_nothing_and_keeps_the_login(): void
    {
        $this->fakeStaff(new MemberDirectoryUnavailable('down'));
        $this->fakeKeycloakReturn();
        $this->beAdminMember();

        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])
            ->get('/login/scouts/callback')
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', 'Groepsadmin kon niet gelezen worden, probeer opnieuw.');
        $this->assertAuthenticatedAs($this->admin);
        $this->assertNull(session('wie_is_wie_sync_proposal'));
        $this->assertSame(2, $this->role->members()->count());
    }

    public function test_other_person_coming_back_is_refused(): void
    {
        $this->fakeStaff([$this->dc('Jan', 'Peeters')]);
        $this->fakeKeycloakReturn('Other Person');
        $this->beAdminMember();

        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])
            ->get('/login/scouts/callback')
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', 'Je kwam terug als een ander Groepsadmin-account; er is niets bijgewerkt.');
        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame('Sam Scout', session('member.name'));
        $this->assertCount(0, $this->staffCalls);
        $this->assertNull(session('wie_is_wie_sync_proposal'));
    }

    public function test_cancelled_or_spent_callback_keeps_the_login(): void
    {
        $this->fakeKeycloakReturn(failure: new InvalidStateException);
        $this->beAdminMember();

        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])
            ->get('/login/scouts/callback')
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', 'Bijwerken vanuit de Groepsadmin is niet gelukt. Probeer het opnieuw.');
        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame('Sam Scout', session('member.name'));
    }

    public function test_keycloak_error_keeps_the_login(): void
    {
        $this->beAdminMember();

        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])
            ->get('/login/scouts/callback?error=access_denied')
            ->assertRedirect(route('wie-is-wie'));
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_flag_without_admin_member_session_is_forbidden(): void
    {
        $this->fakeStaff([$this->dc('Jan', 'Peeters')]);
        $this->fakeKeycloakReturn();
        $this->actingAs(User::factory()->create(['kind' => User::KIND_LOCAL, 'is_admin' => true]));

        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])->get('/login/scouts/callback')->assertForbidden();
        $this->assertCount(0, $this->staffCalls);
    }

    public function test_review_without_proposal_redirects(): void
    {
        $this->beAdminMember();

        $this->get('/wie-is-wie/groepsadmin/voorstel')
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', 'Er is geen voorstel meer; klik opnieuw op Bijwerken vanuit Groepsadmin.');
    }
}
