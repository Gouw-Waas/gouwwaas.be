<?php

namespace Tests\Feature;

use App\Auth\MemberDirectory;
use App\Auth\MemberDirectoryUnavailable;
use App\Auth\MemberFunction;
use App\Auth\StaffDirectory;
use App\Auth\StaffMember;
use App\Http\Controllers\RoleSyncController;
use App\Models\District;
use App\Models\Organisation;
use App\Models\Role;
use App\Models\RoleMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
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

    /** The Keycloak return of a sync: parks the token and opens the proposal page. */
    private function returnFromKeycloak(): void
    {
        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])
            ->get('/login/scouts/callback')
            ->assertRedirect(route('wie-is-wie.sync.review'))
            ->assertSessionMissing('status');
    }

    /** Runs the round trip and the fetch; returns the sealed proposal from the page's form. */
    private function fetchProposal(): string
    {
        $this->fakeStaff([$this->dc('Jan', 'Peeters'), $this->dc('Piet', 'Peeters')]);
        $this->fakeKeycloakReturn();
        $this->beAdminMember();
        $this->returnFromKeycloak();
        $html = $this->post('/wie-is-wie/groepsadmin/voorstel')->assertOk()->getContent();

        $this->assertSame(1, preg_match('/name="proposal" value="([^"]+)"/', (string) $html, $match));

        return html_entity_decode($match[1]);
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

    public function test_the_callback_opens_the_proposal_page_at_once_with_a_spinner(): void
    {
        $this->fakeStaff([$this->dc('Jan', 'Peeters')]);
        $this->fakeKeycloakReturn();
        $this->beAdminMember();

        $this->returnFromKeycloak();

        $this->assertCount(0, $this->staffCalls); // not fetched yet
        $this->assertAuthenticatedAs($this->admin);
        $this->assertNull(session('wie_is_wie_sync'));
        $this->get('/wie-is-wie/groepsadmin/voorstel')
            ->assertOk()
            ->assertSee('Bezig met ophalen uit de Groepsadmin')
            ->assertSee('action="'.route('wie-is-wie.sync.fetch').'"', false)
            ->assertDontSee('access-token');
    }

    public function test_the_fetch_uses_the_token_once_and_shows_the_proposal_without_storing_it(): void
    {
        $this->fakeStaff([$this->dc('Jan', 'Peeters'), $this->dc('Piet', 'Peeters')]);
        $this->fakeKeycloakReturn();
        $this->beAdminMember();
        $an = $this->role->members()->where('first_name', 'An')->value('id');
        Role::create(['category' => Role::ADJUNCT, 'key' => 'jin', 'title' => 'Jin', 'position' => 1]);
        Role::create(['category' => Role::ADJUNCT, 'key' => 'akabe', 'title' => 'Akabe', 'position' => 2]);
        $this->returnFromKeycloak();

        $response = $this->post('/wie-is-wie/groepsadmin/voorstel');

        $organisation = Organisation::current()->code;
        $this->assertSame([['token' => 'access-token', 'groups' => [$organisation, ...District::ordered()->pluck('code')->all()]]], $this->staffCalls->getArrayCopy());
        $this->assertAuthenticatedAs($this->admin);
        $this->assertNull(session('wie_is_wie_sync'));
        $this->assertStringNotContainsString('access-token', serialize(session()->all()));
        $this->assertStringNotContainsString('Peeters', serialize(session()->all()));

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee('access-token')
            ->assertSee("history.replaceState(null, '', '".str_replace('/', '\\/', route('wie-is-wie.sync.review'))."')", false)
            ->assertSee('District Noord')
            ->assertSee('DC Noord')
            ->assertSee('Jan Peeters')
            ->assertSee('An Janssens')
            ->assertSee('name="add[]" value="'.$this->role->id.':0" checked', false)
            ->assertSee('name="remove[]" value="'.$an.'" checked', false)
            ->assertSee('<strong>Niet gekoppeld:</strong> Jin, Akabe', false)
            ->assertDontSee('Overgeslagen');
    }

    public function test_review_says_when_everything_is_up_to_date(): void
    {
        $this->fakeStaff([$this->dc('An', 'Janssens'), $this->dc('Piet', 'Peeters')]);
        $this->fakeKeycloakReturn();
        $this->beAdminMember();
        $this->returnFromKeycloak();

        $this->post('/wie-is-wie/groepsadmin/voorstel')
            ->assertSee('Alles is al up-to-date.')->assertDontSee('Toepassen');
    }

    public function test_the_token_cannot_be_used_twice_or_late(): void
    {
        $this->fakeStaff([$this->dc('Jan', 'Peeters')]);
        $this->fakeKeycloakReturn();
        $this->beAdminMember();
        $this->returnFromKeycloak();
        $this->post('/wie-is-wie/groepsadmin/voorstel')->assertOk();

        $this->post('/wie-is-wie/groepsadmin/voorstel')
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', RoleSyncController::NO_PROPOSAL);
        $this->get('/wie-is-wie/groepsadmin/voorstel')->assertRedirect(route('wie-is-wie'));

        $this->returnFromKeycloak();
        $this->travel(3)->minutes();
        $this->post('/wie-is-wie/groepsadmin/voorstel')
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', RoleSyncController::NO_PROPOSAL);
        $this->assertCount(1, $this->staffCalls);
        $this->assertStringNotContainsString('access-token', serialize(session()->all()));
    }

    public function test_fetch_failure_changes_nothing_and_keeps_the_login(): void
    {
        $this->fakeStaff(new MemberDirectoryUnavailable('down'));
        $this->fakeKeycloakReturn();
        $this->beAdminMember();

        $this->returnFromKeycloak();

        $this->post('/wie-is-wie/groepsadmin/voorstel')
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', 'Groepsadmin kon niet gelezen worden, probeer opnieuw.');
        $this->assertAuthenticatedAs($this->admin);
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
        $this->post('/wie-is-wie/groepsadmin/voorstel')->assertRedirect(route('wie-is-wie'));
        $this->assertCount(0, $this->staffCalls);
    }

    public function test_cancelled_or_spent_callback_keeps_the_login(): void
    {
        $this->fakeKeycloakReturn(failure: new InvalidStateException);
        $this->beAdminMember();
        $log = Log::spy();

        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])
            ->get('/login/scouts/callback')
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', 'Bijwerken vanuit de Groepsadmin is niet gelukt. Probeer het opnieuw.');
        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame('Sam Scout', session('member.name'));
        $log->shouldHaveReceived('warning')->once()->with('Groepsadmin sync: invalid OAuth state.');
    }

    public function test_keycloak_error_keeps_the_login(): void
    {
        $this->beAdminMember();
        $log = Log::spy();

        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])
            ->get('/login/scouts/callback?error=access_denied')
            ->assertRedirect(route('wie-is-wie'));
        $this->assertAuthenticatedAs($this->admin);
        $log->shouldHaveReceived('warning')->once()->with('Groepsadmin sync: Keycloak returned an error.', ['error' => 'access_denied', 'description' => null]);
    }

    public function test_flag_without_admin_member_session_is_treated_as_a_login(): void
    {
        $this->fakeStaff([$this->dc('Jan', 'Peeters')]);
        $this->fakeKeycloakReturn();
        $this->app->bind(MemberDirectory::class, fn () => new class implements MemberDirectory
        {
            public function functionsFor(string $accessToken): array
            {
                return [];
            }
        });
        $this->actingAs(User::factory()->create(['kind' => User::KIND_LOCAL, 'is_admin' => true]));

        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])
            ->get('/login/scouts/callback')
            ->assertRedirect(route('home'))
            ->assertSessionHas('status', 'Je hebt geen functie in de gouw of een district die toegang geeft tot deze website.');
        $this->assertCount(0, $this->staffCalls);
    }

    public function test_reloading_the_proposal_page_goes_back_to_wie_is_wie(): void
    {
        $this->beAdminMember();

        $this->get('/wie-is-wie/groepsadmin/voorstel')
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', 'Er is geen voorstel meer; klik opnieuw op Bijwerken vanuit Groepsadmin.');
    }

    public function test_apply_adds_at_the_end_and_removes_with_photo(): void
    {
        $sealed = $this->fetchProposal();
        $an = $this->role->members()->where('first_name', 'An')->firstOrFail();

        $this->post('/wie-is-wie/groepsadmin', ['proposal' => $sealed, 'add' => [$this->role->id.':0'], 'remove' => [$an->id]])
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', '1 personen toegevoegd, 1 verwijderd.');

        $members = $this->role->members()->get();
        $this->assertSame(['Piet Peeters', 'Jan Peeters'], $members->map->fullName()->all());
        $this->assertSame(['Bever', 'DC', 1], [$members[0]->totem, $members[0]->title, $members[0]->position]);
        $this->assertSame([null, null, null, 2], [$members[1]->totem, $members[1]->title, $members[1]->photo_path, $members[1]->position]);
        Storage::disk('public')->assertMissing('wie-is-wie/an.png');
    }

    public function test_unticked_items_are_left_alone(): void
    {
        $sealed = $this->fetchProposal();

        $this->post('/wie-is-wie/groepsadmin', ['proposal' => $sealed, 'add' => [$this->role->id.':0']])
            ->assertSessionHas('status', '1 personen toegevoegd, 0 verwijderd.');

        $this->assertSame(['An Janssens', 'Piet Peeters', 'Jan Peeters'], $this->role->members()->get()->map->fullName()->all());
    }

    public function test_ids_outside_the_proposal_are_ignored(): void
    {
        $other = Role::create(['category' => Role::ADJUNCT, 'key' => 'jin', 'title' => 'Jin', 'position' => 1]);
        $stranger = $other->members()->create(['first_name' => 'Mia', 'last_name' => 'Maes', 'position' => 0]);
        $piet = $this->role->members()->where('first_name', 'Piet')->value('id');
        $sealed = $this->fetchProposal();

        $this->post('/wie-is-wie/groepsadmin', ['proposal' => $sealed, 'add' => ['999:0', $this->role->id.':5', 'junk'], 'remove' => [$stranger->id, $piet, 'x']])
            ->assertSessionHas('status', '0 personen toegevoegd, 0 verwijderd.');

        $this->assertModelExists($stranger);
        $this->assertSame(2, $this->role->members()->count());
        $this->assertSame(3, RoleMember::count());
    }

    public function test_a_member_moved_to_another_role_meanwhile_is_not_removed(): void
    {
        $sealed = $this->fetchProposal();
        $an = $this->role->members()->where('first_name', 'An')->firstOrFail();
        $other = Role::create(['category' => Role::ADJUNCT, 'key' => 'jin', 'title' => 'Jin', 'position' => 1]);
        $an->forceFill(['role_id' => $other->id])->save();

        $this->post('/wie-is-wie/groepsadmin', ['proposal' => $sealed, 'remove' => [$an->id]])
            ->assertSessionHas('status', '0 personen toegevoegd, 0 verwijderd.');
        $this->assertModelExists($an);
    }

    public function test_apply_twice_does_nothing_the_second_time(): void
    {
        $sealed = $this->fetchProposal();
        $an = $this->role->members()->where('first_name', 'An')->value('id');
        $this->post('/wie-is-wie/groepsadmin', ['proposal' => $sealed, 'add' => [$this->role->id.':0'], 'remove' => [$an]]);

        $this->post('/wie-is-wie/groepsadmin', ['proposal' => $sealed, 'add' => [$this->role->id.':0'], 'remove' => [$an]])
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', '0 personen toegevoegd, 0 verwijderd.');
        $this->assertSame(1, $this->role->members()->where('first_name', 'Jan')->count());
    }

    public function test_someone_added_by_hand_meanwhile_is_not_added_twice(): void
    {
        $sealed = $this->fetchProposal();
        $this->role->members()->create(['first_name' => 'jan ', 'last_name' => 'PEETERS', 'position' => 9]);

        $this->post('/wie-is-wie/groepsadmin', ['proposal' => $sealed, 'add' => [$this->role->id.':0']])
            ->assertSessionHas('status', '0 personen toegevoegd, 0 verwijderd.');
        $this->assertSame(1, $this->role->members()->where('last_name', 'like', 'peeters')->where('first_name', 'like', 'jan%')->count());
    }

    public function test_a_missing_tampered_foreign_or_old_proposal_is_refused(): void
    {
        $sealed = $this->fetchProposal();
        $refused = fn (array $data) => $this->post('/wie-is-wie/groepsadmin', [...$data, 'add' => [$this->role->id.':0']])
            ->assertRedirect(route('wie-is-wie'))
            ->assertSessionHas('status', RoleSyncController::NO_PROPOSAL);

        $refused([]);
        $refused(['proposal' => 'junk']);
        $refused(['proposal' => substr($sealed, 0, -4).'AAAA']);
        $refused(['proposal' => ['array']]);

        $other = User::factory()->create(['is_admin' => true, 'kind' => User::KIND_TEAM, 'group_number' => 'O3000P']);
        $this->beAdminMember($other);
        $refused(['proposal' => $sealed]);

        $this->beAdminMember();
        $this->travel(RoleSyncController::MAX_AGE_MINUTES + 1)->minutes();
        $refused(['proposal' => $sealed]);

        $this->assertSame(0, $this->role->members()->where('first_name', 'Jan')->count());
    }

    public function test_apply_forbidden_without_member_session(): void
    {
        $this->actingAs($this->admin)
            ->post('/wie-is-wie/groepsadmin')
            ->assertForbidden();
    }

    public function test_a_leftover_flag_does_not_hijack_a_normal_login(): void
    {
        $this->fakeStaff([$this->dc('Jan', 'Peeters')]);
        $this->fakeKeycloakReturn();
        $this->app->bind(MemberDirectory::class, fn () => new class implements MemberDirectory
        {
            public function functionsFor(string $accessToken): array
            {
                return [new MemberFunction('O3000P', 'Gouwcommissaris')];
            }
        });

        // Logged out (e.g. by the stale-access refresh) with the flag of an abandoned round trip.
        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])
            ->get('/login/scouts/callback')
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($this->admin);
        $this->assertCount(0, $this->staffCalls);
        $this->assertNull(session('wie_is_wie_sync'));
    }

    public function test_starting_a_normal_login_drops_a_leftover_flag(): void
    {
        $provider = Mockery::mock();
        $provider->shouldReceive('redirect')->andReturn(new RedirectResponse('https://keycloak.test/auth'));
        Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

        $this->withSession(['wie_is_wie_sync' => 'Sam Scout'])->get('/login/scouts');

        $this->assertNull(session('wie_is_wie_sync'));
    }
}
