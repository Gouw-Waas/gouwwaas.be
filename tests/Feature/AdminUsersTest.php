<?php

namespace Tests\Feature;

use App\Models\AccountFunction;
use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private const NAME_MESSAGE = 'Een functienaam is hoogstens 100 tekens lang, bv. Groepsleiding.';

    private const GROUP_MESSAGE = 'Een groepsnummer bestaat uit 6 letters en cijfers, bv. O3100D.';

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function team(array $overrides = []): array
    {
        return [
            'name' => 'District Klaas',
            'email' => 'klaas@example.com',
            'login' => 'groepsadmin',
            'group_number' => 'O3100D',
            'functions' => "Districtscommissaris\nAdjunct districtscommissaris",
            ...$overrides,
        ];
    }

    public function test_the_team_form_suggests_known_codes(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/organisatie/gebruikers/create')
            ->assertOk()
            ->assertSee('list="group-codes"', false)
            ->assertSee('<datalist id="group-codes">', false)
            ->assertSee('<option value="O3100D">District Klaas</option>', false)
            ->assertSee('<option value="O3000P">Gouw Waas</option>', false)
            ->assertSee('Dit groepsnummer hoort niet bij de gouw, een district of een groep op de website. Klopt het?')
            ->assertSee('js/group-code-check.js', false);
    }

    private function teamAccount(string $group = 'O3000P', string ...$names): User
    {
        $user = User::factory()->create(['group_number' => $group]);
        foreach ($names as $name) {
            $user->functionLinks()->create(['function_name' => $name]);
        }

        return $user;
    }

    public function test_non_admins_cannot_manage_users(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->get('/organisatie/gebruikers')->assertForbidden();
        $this->actingAs($user)->post('/organisatie/gebruikers', $this->team())->assertForbidden();
        $this->actingAs($user)->delete("/organisatie/gebruikers/{$other->id}")->assertForbidden();

        $this->assertModelExists($other);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/organisatie/gebruikers')->assertRedirect('/login');
    }

    public function test_only_admins_see_the_organisation_link(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertDontSee('>Organisatie<', false);
        $this->actingAs(User::factory()->admin()->create())->get('/')->assertSee('>Organisatie<', false);
    }

    public function test_the_tab_is_called_gebruikers_en_teams(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/organisatie/gebruikers')
            ->assertOk()->assertSee('>Gebruikers &amp; teams<', false)
            ->assertSee('Gebruiker of team toevoegen');
    }

    public function test_admin_creates_a_team_with_one_group_and_its_function_names(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->team())
            ->assertRedirect('/organisatie/gebruikers');

        $user = User::where('email', 'klaas@example.com')->firstOrFail();
        $this->assertSame(User::KIND_TEAM, $user->kind);
        $this->assertFalse($user->is_admin);
        $this->assertSame('O3100D', $user->group_number);
        $this->assertEqualsCanonicalizing(['Districtscommissaris', 'Adjunct districtscommissaris'], $user->functionLinks->pluck('function_name')->all());
        Notification::assertNothingSent();
    }

    public function test_a_team_needs_a_valid_group_number(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->team(['group_number' => '']))
            ->assertSessionHasErrors(['group_number' => 'Vul het groepsnummer van dit team in.']);

        foreach (['O3100', 'O3100D extra', 'O3-00D'] as $group) {
            $this->actingAs($admin)->post('/organisatie/gebruikers', $this->team(['group_number' => $group]))
                ->assertSessionHasErrors(['group_number' => self::GROUP_MESSAGE]);
        }

        $this->assertDatabaseMissing('users', ['email' => 'klaas@example.com']);
    }

    public function test_group_number_is_capitalised_and_function_names_tidied_and_deduplicated(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->team([
            'group_number' => 'o3100d',
            'functions' => "Districtscommissaris\ndistrictscommissaris ,  Adjunct   districtscommissaris\r\n\n, ,",
        ]))->assertSessionHasNoErrors();

        $user = User::where('email', 'klaas@example.com')->firstOrFail();
        $this->assertSame('O3100D', $user->group_number);
        $this->assertEqualsCanonicalizing(['Districtscommissaris', 'Adjunct districtscommissaris'], $user->functionLinks->pluck('function_name')->all());
    }

    public function test_a_team_may_start_without_functions(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->team(['functions' => '']))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, User::where('email', 'klaas@example.com')->firstOrFail()->functionLinks()->count());
    }

    public function test_an_overlong_function_name_is_a_validation_error(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->team(['functions' => str_repeat('X', 101)]))
            ->assertSessionHasErrors(['functions' => self::NAME_MESSAGE]);

        $this->assertDatabaseMissing('users', ['email' => 'klaas@example.com']);
    }

    public function test_an_array_for_functions_is_a_validation_error_not_a_crash(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->team(['functions' => ['DC']]))
            ->assertSessionHasErrors('functions');

        $this->assertDatabaseMissing('users', ['email' => 'klaas@example.com']);
    }

    public function test_email_must_be_unique(): void
    {
        $admin = User::factory()->admin()->create();
        $existing = User::factory()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->team(['email' => $existing->email]))
            ->assertSessionHasErrors('email');
    }

    public function test_admin_can_update_a_team_and_replace_its_group_and_functions(): void
    {
        $admin = User::factory()->admin()->create();
        $user = $this->teamAccount('O3000P', 'Groepsleiding');

        $this->actingAs($admin)->put("/organisatie/gebruikers/{$user->id}", $this->team([
            'name' => 'Andere Naam',
            'email' => $user->email,
        ]))->assertRedirect('/organisatie/gebruikers');

        $user->refresh();
        $this->assertSame('Andere Naam', $user->name);
        $this->assertSame('O3100D', $user->group_number);
        $this->assertEqualsCanonicalizing(['Districtscommissaris', 'Adjunct districtscommissaris'], $user->functionLinks()->pluck('function_name')->all());
    }

    public function test_admin_can_delete_a_team_account_but_not_themselves(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)->delete("/organisatie/gebruikers/{$user->id}")->assertRedirect('/organisatie/gebruikers');
        $this->assertModelMissing($user);

        $this->actingAs($admin)->delete("/organisatie/gebruikers/{$admin->id}")->assertSessionHasErrors('user');
        $this->assertModelExists($admin);
    }

    public function test_team_admin_cannot_mark_accounts_as_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->team(['is_admin' => '1']))->assertRedirect();
        $this->assertFalse(User::where('email', 'klaas@example.com')->firstOrFail()->is_admin);

        $this->actingAs($admin)->put("/organisatie/gebruikers/{$user->id}", $this->team([
            'email' => $user->email, 'is_admin' => '1',
        ]))->assertRedirect();
        $this->assertFalse($user->fresh()->is_admin);

        $this->actingAs($admin)->get("/organisatie/gebruikers/{$user->id}/edit")
            ->assertOk()->assertDontSee('name="is_admin"', false);
    }

    public function test_team_admin_cannot_change_or_delete_admin_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $targets = [User::factory()->admin()->create(), User::factory()->local()->create()];

        foreach ($targets as $target) {
            $this->actingAs($admin)->get("/organisatie/gebruikers/{$target->id}/edit")->assertForbidden();
            $this->actingAs($admin)->put("/organisatie/gebruikers/{$target->id}", $this->team([
                'name' => 'Gekaapt', 'email' => $target->email,
            ]))->assertForbidden();
            $this->actingAs($admin)->delete("/organisatie/gebruikers/{$target->id}")->assertForbidden();

            $this->assertNotSame('Gekaapt', $target->fresh()->name);
            $this->assertSame(0, $target->functionLinks()->count());
        }
    }

    public function test_fallback_admin_marks_and_edits_admin_team_accounts(): void
    {
        $local = User::factory()->local()->create();
        $target = User::factory()->admin()->create(['group_number' => 'O3000P']);
        $target->functionLinks()->create(['function_name' => 'GRL']);

        $this->actingAs($local)->get("/organisatie/gebruikers/{$target->id}/edit")
            ->assertOk()->assertSee('name="is_admin"', false);

        $this->actingAs($local)->put("/organisatie/gebruikers/{$target->id}", $this->team([
            'name' => $target->name, 'email' => $target->email,
        ]))->assertRedirect();
        $target->refresh();
        $this->assertFalse($target->is_admin, 'an unchecked box removes the mark');
        $this->assertSame('O3100D', $target->group_number);

        $this->actingAs($local)->put("/organisatie/gebruikers/{$target->id}", $this->team([
            'name' => $target->name, 'email' => $target->email, 'is_admin' => '1',
        ]))->assertRedirect();
        $this->assertTrue($target->fresh()->is_admin);

        $this->actingAs($local)->delete("/organisatie/gebruikers/{$target->id}")->assertRedirect('/organisatie/gebruikers');
        $this->assertModelMissing($target);
    }

    public function test_nobody_edits_local_accounts_here(): void
    {
        $local = User::factory()->local()->create();
        $other = User::factory()->local()->create();

        $this->actingAs($local)->get("/organisatie/gebruikers/{$other->id}/edit")->assertForbidden();
        $this->actingAs($local)->put("/organisatie/gebruikers/{$other->id}", $this->team(['email' => $other->email]))->assertForbidden();
        $this->actingAs($local)->delete("/organisatie/gebruikers/{$other->id}")->assertForbidden();
        $this->assertModelExists($other);
    }

    public function test_a_team_for_a_known_group_shows_its_name(): void
    {
        $this->teamAccount('O3100D', 'GRL');

        $this->actingAs(User::factory()->admin()->create(['group_number' => 'O3000P']))
            ->get('/organisatie/gebruikers')
            ->assertOk()
            ->assertSee('Team voor District Klaas (O3100D)</span>', false)
            ->assertDontSee('aria-label="Onbekend groepsnummer"', false);
    }

    public function test_a_team_for_an_unknown_code_is_flagged(): void
    {
        $this->teamAccount('O9999X', 'GRL');

        $this->actingAs(User::factory()->admin()->create(['group_number' => 'O3000P']))
            ->get('/organisatie/gebruikers')
            ->assertOk()
            ->assertSee('Team voor O9999X</span>', false)
            ->assertSee('aria-label="Onbekend groepsnummer"', false);
    }

    public function test_a_team_without_a_group_number_is_flagged(): void
    {
        User::factory()->create(['name' => 'Zonder Groep', 'group_number' => null]);

        $this->actingAs(User::factory()->admin()->create(['group_number' => 'O3000P']))
            ->get('/organisatie/gebruikers')
            ->assertOk()
            ->assertSee('Zonder Groep')
            ->assertSee('aria-label="Onbekend groepsnummer"', false);
    }

    public function test_index_lists_teams_with_their_group_only(): void
    {
        $actor = User::factory()->admin()->create(['name' => 'Actor Admin']);
        $plain = User::factory()->create(['name' => 'Gewone Leiding', 'group_number' => 'O3100D']);
        $plain->functionLinks()->createMany([['function_name' => 'Districtscommissaris'], ['function_name' => 'adjunct districtscommissaris']]);
        $protected = User::factory()->admin()->create(['name' => 'Andere Beheerder']);
        $unlinked = User::factory()->create(['name' => 'Nog Niet Gekoppeld']);
        $local = User::factory()->local()->create(['name' => 'Noodbeheerder']);

        $response = $this->actingAs($actor)->get('/organisatie/gebruikers')->assertOk();
        $response->assertSee('Gewone Leiding')->assertSee('<span class="chip chip-static">Team voor District Klaas (O3100D)</span>', false)
            ->assertDontSee('Districtscommissaris')
            ->assertSee('Andere Beheerder')->assertSee('Beheerder')
            ->assertDontSee('Noodbeheerder')
            ->assertSee("/organisatie/gebruikers/{$plain->id}/edit", false)
            ->assertSee('action="'.route('gebruikers.destroy', $plain).'"', false)
            ->assertDontSee("/organisatie/gebruikers/{$protected->id}/edit", false)
            ->assertDontSee('action="'.route('gebruikers.destroy', $protected).'"', false)
            ->assertDontSee("/organisatie/gebruikers/{$local->id}", false)
            ->assertDontSee('wachtwoord-reset', false);
    }

    public function test_the_form_has_a_group_number_and_a_chip_input_for_function_names(): void
    {
        $admin = User::factory()->admin()->create();
        $team = $this->teamAccount('O3100D', 'Districtscommissaris', 'Vrijwillig groepsadministrator');

        $this->actingAs($admin)->get("/organisatie/gebruikers/{$team->id}/edit")
            ->assertOk()
            ->assertSee('name="group_number" value="O3100D"', false)
            ->assertSee('name="functions" value="Districtscommissaris, Vrijwillig groepsadministrator"', false)
            ->assertSee('data-chip-input', false)
            ->assertSee('js/chip-input.js', false)
            ->assertSee('Typ de naam van de functie zoals in de Groepsadmin, bv. Groepsleiding, en druk op Enter.');
    }

    public function test_function_links_cascade_when_the_account_is_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $user = $this->teamAccount('O3000P', 'Groepsleiding');

        $this->actingAs($admin)->delete("/organisatie/gebruikers/{$user->id}");

        $this->assertSame(0, AccountFunction::count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function gebruiker(array $overrides = []): array
    {
        return ['name' => 'Externe Trainer', 'email' => 'trainer@example.com', 'login' => 'password', ...$overrides];
    }

    public function test_admin_creates_a_gebruiker_who_gets_a_password_invitation(): void
    {
        Notification::fake();
        $admin = User::factory()->local()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->gebruiker([
            'group_number' => 'O3100D', 'functions' => 'DC', 'is_admin' => '1',
        ]))->assertRedirect('/organisatie/gebruikers');

        $user = User::where('email', 'trainer@example.com')->firstOrFail();
        $this->assertSame(User::KIND_USER, $user->kind);
        $this->assertFalse($user->is_admin, 'a password account is never an admin');
        $this->assertNull($user->group_number);
        $this->assertSame(0, $user->functionLinks()->count());
        Notification::assertSentTo($user, ResetPassword::class, fn (ResetPassword $mail) => $mail->newAccount);
    }

    public function test_the_login_choice_is_required_and_the_group_only_for_groepsadmin(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->gebruiker(['login' => '']))
            ->assertSessionHasErrors(['login' => 'Kies hoe dit account inlogt.']);
        $this->actingAs($admin)->post('/organisatie/gebruikers', $this->gebruiker(['group_number' => 'nonsense']))
            ->assertSessionHasNoErrors();
    }

    public function test_converting_a_gebruiker_to_a_team_drops_the_password(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $user = User::factory()->passwordUser()->create();
        $token = $user->remember_token;

        $this->actingAs($admin)->put("/organisatie/gebruikers/{$user->id}", $this->team(['email' => $user->email]))
            ->assertRedirect('/organisatie/gebruikers')
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'het wachtwoord werkt niet meer'));

        $user->refresh();
        $this->assertSame(User::KIND_TEAM, $user->kind);
        $this->assertSame('O3100D', $user->group_number);
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertNotSame($token, $user->remember_token);
        Notification::assertNothingSent();
    }

    public function test_converting_a_team_back_to_a_gebruiker_strips_functions_and_admin_and_invites(): void
    {
        Notification::fake();
        $local = User::factory()->local()->create();
        $team = User::factory()->admin()->create(['group_number' => 'O3000P']);
        $team->functionLinks()->create(['function_name' => 'GRL']);

        $this->actingAs($local)->put("/organisatie/gebruikers/{$team->id}", $this->gebruiker([
            'name' => $team->name, 'email' => $team->email, 'is_admin' => '1',
        ]))->assertRedirect('/organisatie/gebruikers');

        $team->refresh();
        $this->assertSame(User::KIND_USER, $team->kind);
        $this->assertFalse($team->is_admin);
        $this->assertNull($team->group_number);
        $this->assertSame(0, $team->functionLinks()->count());
        Notification::assertSentTo($team, ResetPassword::class, fn (ResetPassword $mail) => $mail->newAccount);
    }

    public function test_a_team_admin_cannot_strip_an_admin_team(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->admin()->create(['group_number' => 'O3000P']);

        $this->actingAs($admin)->put("/organisatie/gebruikers/{$other->id}", $this->gebruiker(['email' => $other->email]))
            ->assertForbidden();
        $this->assertTrue($other->fresh()->is_admin);
        $this->assertSame(User::KIND_TEAM, $other->fresh()->kind);
    }

    public function test_the_list_shows_gebruikers_and_teams_but_not_fallback_admins(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Gouw Admin', 'group_number' => 'O3000P']);
        User::factory()->passwordUser()->create(['name' => 'Externe Trainer']);
        User::factory()->local()->create(['name' => 'Noodbeheerder']);

        $this->actingAs($admin)->get('/organisatie/gebruikers')->assertOk()
            ->assertSee('Externe Trainer')
            ->assertSee('<span class="chip chip-static">Team voor Gouw Waas (O3000P)</span>', false)
            ->assertDontSee('Gebruiker, logt in')->assertDontSee('Team via de Groepsadmin')
            ->assertDontSee('Noodbeheerder');
    }

    public function test_the_form_offers_the_login_choice_with_the_right_warning(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->passwordUser()->create();
        $team = $this->teamAccount('O3100D', 'DC');

        $this->actingAs($admin)->get("/organisatie/gebruikers/{$user->id}/edit")->assertOk()
            ->assertSee('name="login" value="password" checked', false)
            ->assertSee('Het huidige wachtwoord werkt dan niet meer.')
            ->assertSee('js/account-form.js', false);

        $this->actingAs($admin)->get("/organisatie/gebruikers/{$team->id}/edit")->assertOk()
            ->assertSee('name="login" value="groepsadmin" checked', false)
            ->assertSee("Groep, functies en beheerdersrechten vallen weg, en er gaat een e-mail naar {$team->email} om een wachtwoord te kiezen.");
    }

    public function test_admin_resets_a_gebruikers_password(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $user = User::factory()->passwordUser()->create();
        $token = $user->remember_token;

        $this->actingAs($admin)->get('/organisatie/gebruikers')
            ->assertSee('action="'.route('gebruikers.wachtwoord-reset', $user).'"', false);

        $this->actingAs($admin)->from('/organisatie/gebruikers')
            ->post("/organisatie/gebruikers/{$user->id}/wachtwoord-reset")
            ->assertRedirect('/organisatie/gebruikers')
            ->assertSessionHas('status');

        $user->refresh();
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertNotSame($token, $user->remember_token);
        Notification::assertSentTo($user, ResetPassword::class, fn (ResetPassword $mail) => ! $mail->newAccount);
    }

    public function test_teams_and_fallback_admins_have_no_password_reset(): void
    {
        Notification::fake();
        $local = User::factory()->local()->create();
        $team = $this->teamAccount('O3100D', 'DC');
        $other = User::factory()->local()->create();

        $this->actingAs($local)->get('/organisatie/gebruikers')
            ->assertDontSee('action="'.route('gebruikers.wachtwoord-reset', $team).'"', false);
        $this->actingAs($local)->post("/organisatie/gebruikers/{$team->id}/wachtwoord-reset")->assertForbidden();
        $this->actingAs($local)->post("/organisatie/gebruikers/{$other->id}/wachtwoord-reset")->assertForbidden();
        $this->actingAs($team)->post("/organisatie/gebruikers/{$team->id}/wachtwoord-reset")->assertForbidden();
        Notification::assertNothingSent();
    }
}
